import type {
  Client,
  NewClientInput,
  NewProductInput,
  NewOrderInput,
  NotificationPage,
  Order,
  OrderNotification,
  Product,
} from './types'

export type ServiceState = 'pending' | 'completed' | 'failed' | 'cancelled' | 'unavailable'
export type ServiceName = 'inventory' | 'shipping' | 'invoicing' | 'notification'
export type OverallOrderStatus =
  | 'CREATED'
  | 'PROCESSING'
  | 'COMPLETED'
  | 'FAILED'
  | 'CANCELLING'
  | 'CANCELLED'
  | 'CANCELLATION_FAILED'
  | 'UNAVAILABLE'

interface ApiOrderItem {
  product_id: string
  product_name: string | null
  quantity: number
  unit_price: string
}

interface ApiOrder {
  id: string
  reference: string
  client_id: string | null
  status: string
  total_amount: string
  client: { id: string; name: string; email: string } | null
  items: ApiOrderItem[]
  created_at: string
}

export interface OrderPage {
  data: Order[]
  currentPage: number
  lastPage: number
  total: number
}

export interface ServiceStatus {
  service: ServiceName
  state: ServiceState
  status: string
  message: string
  updated_at: string | null
}

export interface OrderTracking {
  order: Order
  services: Record<ServiceName, ServiceStatus>
  overallStatus: OverallOrderStatus
  checked_at: string
}

export type ShipmentStatus = 'awaiting_dispatch' | 'shipped' | 'delivered' | 'cancelled' | 'failed'

export interface Shipment {
  id: string
  orderId: string
  reference: string | null
  status: ShipmentStatus
  createdAt: string
  updatedAt: string
}

export interface ShipmentPage {
  data: Shipment[]
  currentPage: number
  lastPage: number
  total: number
}

const API_BASE_URL = (import.meta.env.VITE_API_BASE_URL || '/api').replace(/\/+$/, '')
const NOTIFICATION_API_BASE_URL = (import.meta.env.VITE_NOTIFICATION_API_BASE_URL || '/api').replace(/\/+$/, '')
const SHIPPING_API_BASE_URL = (import.meta.env.VITE_SHIPPING_API_BASE_URL || '/api/shipping').replace(/\/+$/, '')

interface ApiNotification {
  id: string
  order_id: string
  type: OrderNotification['type']
  title: string
  message: string
  status: string
  items_count: number
  read_at: string | null
  created_at: string
}

export async function getNotifications(page: number, signal?: AbortSignal): Promise<NotificationPage> {
  const params = new URLSearchParams({ page: String(page), per_page: '20' })
  const response = await fetch(`${NOTIFICATION_API_BASE_URL}/notifications?${params}`, {
    headers: { Accept: 'application/json' },
    signal,
  })
  const body = await readJson(response)

  if (!response.ok) {
    throw new ApiError(getResponseMessage(body), response.status)
  }

  if (
    !isRecord(body)
    || !Array.isArray(body.data)
    || !body.data.every(isApiNotification)
    || !isRecord(body.meta)
    || typeof body.meta.current_page !== 'number'
    || typeof body.meta.last_page !== 'number'
    || typeof body.meta.total !== 'number'
    || typeof body.meta.unread_count !== 'number'
  ) {
    throw new ApiError('A API retornou notificações em formato inválido.', response.status)
  }

  return {
    data: body.data.map(toNotification),
    currentPage: body.meta.current_page,
    lastPage: body.meta.last_page,
    total: body.meta.total,
    unreadCount: body.meta.unread_count,
  }
}

export async function markNotificationAsRead(notificationId: string): Promise<OrderNotification> {
  const response = await fetch(
    `${NOTIFICATION_API_BASE_URL}/notifications/${encodeURIComponent(notificationId)}/read`,
    {
      method: 'PATCH',
      headers: { Accept: 'application/json' },
    },
  )
  const body = await readJson(response)

  if (!response.ok) {
    throw new ApiError(getResponseMessage(body), response.status)
  }

  if (!isRecord(body) || !isApiNotification(body.data)) {
    throw new ApiError('A API retornou uma notificação em formato inválido.', response.status)
  }

  return toNotification(body.data)
}

export async function getClients(includeArchived = false, signal?: AbortSignal): Promise<Client[]> {
  const query = includeArchived ? '?include_archived=1' : ''
  const response = await fetch(`${API_BASE_URL}/clients${query}`, {
    headers: { Accept: 'application/json' },
    signal,
  })
  const body = await readJson(response)

  if (!response.ok) {
    throw new ApiError(getResponseMessage(body), response.status)
  }

  if (!isRecord(body) || !Array.isArray(body.data) || !body.data.every(isClient)) {
    throw new ApiError('A API retornou clientes em formato inválido.', response.status)
  }

  return body.data
}

export async function getProducts(signal?: AbortSignal): Promise<Product[]> {
  const response = await fetch(`${API_BASE_URL}/products`, {
    headers: { Accept: 'application/json' },
    signal,
  })
  const body = await readJson(response)

  if (!response.ok) {
    throw new ApiError(getResponseMessage(body), response.status)
  }

  if (!isRecord(body) || !Array.isArray(body.data) || !body.data.every(isApiProduct)) {
    throw new ApiError('A API retornou produtos em formato inválido.', response.status)
  }

  return body.data.map(toProduct)
}

export function createProduct(input: NewProductInput): Promise<Product> {
  return requestProduct('/products', 'POST', {
    name: input.name,
    price: (input.priceCents / 100).toFixed(2),
    stock: input.stock,
  })
}

export function createClient(input: NewClientInput): Promise<Client> {
  return requestClient('/clients', 'POST', input)
}

export function updateClient(clientId: string, input: NewClientInput): Promise<Client> {
  return requestClient(`/clients/${encodeURIComponent(clientId)}`, 'PATCH', input)
}

export function archiveClient(clientId: string): Promise<Client> {
  return requestClient(`/clients/${encodeURIComponent(clientId)}`, 'DELETE')
}

export function restoreClient(clientId: string): Promise<Client> {
  return requestClient(`/clients/${encodeURIComponent(clientId)}/restore`, 'PATCH')
}

export class ApiError extends Error {
  readonly status: number

  constructor(message: string, status: number) {
    super(message)
    this.name = 'ApiError'
    this.status = status
  }
}

interface ProductInput {
  name: string
  price: string
  stock: number
}

async function requestProduct(path: string, method: string, product: ProductInput): Promise<Product> {
  const response = await fetch(`${API_BASE_URL}${path}`, {
    method,
    headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
    body: JSON.stringify(product),
  })
  const body = await readJson(response)

  if (!response.ok) {
    throw new ApiError(getResponseMessage(body), response.status)
  }

  if (!isRecord(body) || !isApiProduct(body.data)) {
    throw new ApiError('A API retornou um produto em formato inválido.', response.status)
  }

  return toProduct(body.data)
}

async function requestClient(path: string, method: string, input?: NewClientInput): Promise<Client> {
  const response = await fetch(`${API_BASE_URL}${path}`, {
    method,
    headers: {
      Accept: 'application/json',
      ...(input ? { 'Content-Type': 'application/json' } : {}),
    },
    ...(input ? { body: JSON.stringify(input) } : {}),
  })
  const body = await readJson(response)

  if (!response.ok) {
    throw new ApiError(getResponseMessage(body), response.status)
  }

  if (!isRecord(body) || !isClient(body.data)) {
    throw new ApiError('A API retornou um cliente em formato inválido.', response.status)
  }

  return body.data
}

export async function getOrders(search: string, page: number, signal?: AbortSignal): Promise<OrderPage> {
  const params = new URLSearchParams()
  if (search.trim()) {
    params.set('busca', search.trim())
  }
  params.set('page', String(page))

  const response = await fetch(`${API_BASE_URL}/orders?${params.toString()}`, {
    headers: { Accept: 'application/json' },
    signal,
  })
  const body = await readJson(response)

  if (!response.ok) {
    throw new ApiError(getResponseMessage(body), response.status)
  }

  if (
    !isRecord(body)
    || !Array.isArray(body.data)
    || !body.data.every(isApiOrder)
    || !isRecord(body.meta)
    || typeof body.meta.current_page !== 'number'
    || typeof body.meta.last_page !== 'number'
    || typeof body.meta.total !== 'number'
  ) {
    throw new ApiError('A API retornou pedidos em formato inválido.', response.status)
  }

  return {
    data: body.data.map(toOrder),
    currentPage: body.meta.current_page,
    lastPage: body.meta.last_page,
    total: body.meta.total,
  }
}

export async function createOrder(input: NewOrderInput): Promise<Order> {
  const response = await fetch(`${API_BASE_URL}/orders`, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
    body: JSON.stringify({
      client_id: input.clientId,
      items: input.items.map((item) => ({
        product_id: item.productId,
        product_name: item.productName,
        quantity: item.quantity,
        unit_price: (item.unitPriceCents / 100).toFixed(2),
      })),
    }),
  })
  const body = await readJson(response)

  if (!response.ok) {
    throw new ApiError(getResponseMessage(body), response.status)
  }

  if (!isRecord(body) || !isApiOrder(body.data)) {
    throw new ApiError('A API retornou um pedido em formato inválido.', response.status)
  }

  return toOrder(body.data)
}

export async function getOrderTracking(orderId: string, signal?: AbortSignal): Promise<OrderTracking> {
  const response = await fetch(`${API_BASE_URL}/orders/${encodeURIComponent(orderId)}/tracking`, {
    headers: { Accept: 'application/json' },
    signal,
  })
  const body = await readJson(response)

  if (!response.ok) {
    throw new ApiError(getResponseMessage(body), response.status)
  }

  if (!isRecord(body) || !isOrderTracking(body.data)) {
    throw new ApiError('A API retornou o acompanhamento em formato inválido.', response.status)
  }

  return {
    ...body.data,
    order: toOrder(body.data.order),
    overallStatus: body.data.overall_status,
  }
}

export async function getOrderById(orderId: string, signal?: AbortSignal): Promise<Order> {
  const response = await fetch(`${API_BASE_URL}/orders/${encodeURIComponent(orderId)}`, {
    headers: { Accept: 'application/json' },
    signal,
  })
  const body = await readJson(response)

  if (!response.ok) {
    throw new ApiError(getResponseMessage(body), response.status)
  }

  if (!isRecord(body) || !isApiOrder(body.data) || body.data.id !== orderId) {
    throw new ApiError('A API retornou um pedido em formato inválido.', response.status)
  }

  return toOrder(body.data)
}

export async function getShipments(
  search: string,
  status: ShipmentStatus | '',
  page: number,
  signal?: AbortSignal,
): Promise<ShipmentPage> {
  const params = new URLSearchParams({ page: String(page), per_page: '20' })
  if (search.trim()) {
    params.set('busca', search.trim())
  }
  if (status) {
    params.set('status', status)
  }

  const response = await fetch(`${SHIPPING_API_BASE_URL}/shipments?${params}`, {
    headers: { Accept: 'application/json' },
    signal,
  })
  const body = await readJson(response)

  if (!response.ok) {
    throw new ApiError(getResponseMessage(body), response.status)
  }

  if (
    !isRecord(body)
    || !Array.isArray(body.data)
    || !body.data.every(isApiShipment)
    || !isRecord(body.meta)
    || typeof body.meta.current_page !== 'number'
    || typeof body.meta.last_page !== 'number'
    || typeof body.meta.total !== 'number'
  ) {
    throw new ApiError('A API retornou uma lista de expedições em formato inválido.', response.status)
  }

  return {
    data: body.data.map((shipment) => ({
      id: shipment.id,
      orderId: shipment.order_id,
      reference: shipment.reference,
      status: shipment.status,
      createdAt: shipment.created_at,
      updatedAt: shipment.updated_at,
    })),
    currentPage: body.meta.current_page,
    lastPage: body.meta.last_page,
    total: body.meta.total,
  }
}

export async function dispatchShipment(orderId: string): Promise<ShipmentStatus> {
  const response = await fetch(`${SHIPPING_API_BASE_URL}/orders/${encodeURIComponent(orderId)}/dispatch`, {
    method: 'POST',
    headers: { Accept: 'application/json' },
  })
  const body = await readJson(response)

  if (!response.ok) {
    throw new ApiError(getResponseMessage(body), response.status)
  }

  if (
    !isRecord(body)
    || !isRecord(body.data)
    || body.data.order_id !== orderId
    || body.data.service !== 'shipping'
    || body.data.state !== 'completed'
    || !isShipmentStatus(body.data.status)
  ) {
    throw new ApiError('A API retornou a confirmação de despacho em formato inválido.', response.status)
  }

  return body.data.status
}

async function readJson(response: Response): Promise<unknown> {
  try {
    return await response.json()
  } catch (error) {
    if (error instanceof SyntaxError) {
      throw new ApiError('A API retornou uma resposta inválida.', response.status)
    }

    throw error
  }
}

function getResponseMessage(body: unknown): string {
  if (!isRecord(body)) {
    return 'Não foi possível concluir a solicitação.'
  }

  const validationErrors = body.errors
  if (isRecord(validationErrors)) {
    const firstError = Object.values(validationErrors).find(
      (value): value is string[] => Array.isArray(value) && value.every((entry) => typeof entry === 'string'),
    )?.[0]

    if (firstError) {
      return firstError
    }
  }

  return typeof body.message === 'string'
    ? body.message
    : 'Não foi possível concluir a solicitação.'
}

function isRecord(value: unknown): value is Record<string, unknown> {
  return typeof value === 'object' && value !== null && !Array.isArray(value)
}

function isApiOrder(value: unknown): value is ApiOrder {
  if (!isRecord(value)) {
    return false
  }

  return typeof value.id === 'string'
    && typeof value.reference === 'string'
    && (typeof value.client_id === 'string' || value.client_id === null)
    && typeof value.status === 'string'
    && typeof value.total_amount === 'string'
    && typeof value.created_at === 'string'
    && (value.client === null || (
      isRecord(value.client)
      && typeof value.client.id === 'string'
      && typeof value.client.name === 'string'
      && typeof value.client.email === 'string'
    ))
    && Array.isArray(value.items)
    && value.items.every(isApiOrderItem)
}

function isApiShipment(value: unknown): value is {
  id: string
  order_id: string
  reference: string | null
  status: ShipmentStatus
  created_at: string
  updated_at: string
} {
  return isRecord(value)
    && typeof value.id === 'string'
    && typeof value.order_id === 'string'
    && (typeof value.reference === 'string' || value.reference === null)
    && isShipmentStatus(value.status)
    && typeof value.created_at === 'string'
    && typeof value.updated_at === 'string'
}

function isShipmentStatus(value: unknown): value is ShipmentStatus {
  return value === 'awaiting_dispatch'
    || value === 'shipped'
    || value === 'delivered'
    || value === 'cancelled'
    || value === 'failed'
}

function isApiOrderItem(value: unknown): value is ApiOrderItem {
  return isRecord(value)
    && typeof value.product_id === 'string'
    && (typeof value.product_name === 'string' || value.product_name === null)
    && typeof value.quantity === 'number'
    && typeof value.unit_price === 'string'
}

function isApiNotification(value: unknown): value is ApiNotification {
  return isRecord(value)
    && typeof value.id === 'string'
    && typeof value.order_id === 'string'
    && (value.type === 'order_created' || value.type === 'order_cancelled')
    && typeof value.title === 'string'
    && typeof value.message === 'string'
    && typeof value.status === 'string'
    && typeof value.items_count === 'number'
    && (typeof value.read_at === 'string' || value.read_at === null)
    && typeof value.created_at === 'string'
}

function toNotification(value: ApiNotification): OrderNotification {
  return {
    id: value.id,
    orderId: value.order_id,
    type: value.type,
    title: value.title,
    message: value.message,
    status: value.status,
    itemsCount: value.items_count,
    readAt: value.read_at,
    createdAt: value.created_at,
  }
}

function toOrder(value: ApiOrder): Order {
  return {
    id: value.id,
    reference: value.reference,
    clientId: value.client_id,
    clientName: value.client?.name ?? 'Cliente não cadastrado',
    status: value.status,
    createdAt: value.created_at,
    items: value.items.map((item) => ({
      productId: item.product_id,
      productName: item.product_name ?? 'Produto não identificado',
      quantity: item.quantity,
      unitPriceCents: Math.round(Number(item.unit_price) * 100),
    })),
  }
}

function isClient(value: unknown): value is Client {
  return isRecord(value)
    && typeof value.id === 'string'
    && typeof value.name === 'string'
    && typeof value.email === 'string'
    && typeof value.is_active === 'boolean'
    && typeof value.created_at === 'string'
}

function isApiProduct(value: unknown): value is { id: string; name: string; price: string; stock: number } {
  return isRecord(value)
    && typeof value.id === 'string'
    && typeof value.name === 'string'
    && typeof value.price === 'string'
    && typeof value.stock === 'number'
}

function toProduct(value: { id: string; name: string; price: string; stock: number }): Product {
  return {
    id: value.id,
    name: value.name,
    priceCents: Math.round(Number(value.price) * 100),
    stock: value.stock,
  }
}

function isServiceStatus(value: unknown, service: ServiceName): value is ServiceStatus {
  if (!isRecord(value)) {
    return false
  }

  return value.service === service
    && (value.state === 'pending'
      || value.state === 'completed'
      || value.state === 'failed'
      || value.state === 'cancelled'
      || value.state === 'unavailable')
    && typeof value.status === 'string'
    && typeof value.message === 'string'
    && (typeof value.updated_at === 'string' || value.updated_at === null)
}

function isOrderTracking(
  value: unknown,
): value is Omit<OrderTracking, 'order' | 'overallStatus'> & { order: ApiOrder; overall_status: OverallOrderStatus } {
  if (!isRecord(value) || !isApiOrder(value.order) || !isRecord(value.services)) {
    return false
  }

  const services: ServiceName[] = ['inventory', 'shipping', 'invoicing', 'notification']
  const serviceStatuses = value.services

  return isOverallOrderStatus(value.overall_status)
    && services.every((service) => isServiceStatus(serviceStatuses[service], service))
    && typeof value.checked_at === 'string'
}

function isOverallOrderStatus(value: unknown): value is OverallOrderStatus {
  return value === 'CREATED'
    || value === 'PROCESSING'
    || value === 'COMPLETED'
    || value === 'FAILED'
    || value === 'CANCELLING'
    || value === 'CANCELLED'
    || value === 'CANCELLATION_FAILED'
    || value === 'UNAVAILABLE'
}
