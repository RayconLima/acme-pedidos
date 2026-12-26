import type { Client, NewClientInput, NewProductInput, Product } from './types'

export type ServiceState = 'pending' | 'completed' | 'failed' | 'unavailable'
export type ServiceName = 'inventory' | 'shipping' | 'invoicing' | 'notification'

export interface OrderItemInput {
  product_id: string
  quantity: number
  unit_price: string
}

export interface CreateOrderInput {
  client_id: string
  items: OrderItemInput[]
}

export interface OrderItem {
  product_id: string
  quantity: number
  unit_price: string
}

export interface Order {
  id: string
  client_id: string
  status: string
  total_amount: string
  items: OrderItem[]
  created_at: string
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
  checked_at: string
}

const API_BASE_URL = (import.meta.env.VITE_API_BASE_URL || '/api').replace(/\/+$/, '')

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

export async function createOrder(input: CreateOrderInput): Promise<Order> {
  const response = await fetch(`${API_BASE_URL}/orders`, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
    body: JSON.stringify(input),
  })
  const body = await readJson(response)

  if (!response.ok) {
    throw new ApiError(getResponseMessage(body), response.status)
  }

  if (!isRecord(body) || !isOrder(body.data)) {
    throw new ApiError('A API retornou um pedido em formato inválido.', response.status)
  }

  return body.data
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

  return body.data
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

function isOrder(value: unknown): value is Order {
  if (!isRecord(value)) {
    return false
  }

  return typeof value.id === 'string'
    && typeof value.client_id === 'string'
    && typeof value.status === 'string'
    && typeof value.total_amount === 'string'
    && typeof value.created_at === 'string'
    && Array.isArray(value.items)
    && value.items.every(isOrderItem)
}

function isOrderItem(value: unknown): value is OrderItem {
  return isRecord(value)
    && typeof value.product_id === 'string'
    && typeof value.quantity === 'number'
    && typeof value.unit_price === 'string'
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
      || value.state === 'unavailable')
    && typeof value.status === 'string'
    && typeof value.message === 'string'
    && (typeof value.updated_at === 'string' || value.updated_at === null)
}

function isOrderTracking(value: unknown): value is OrderTracking {
  if (!isRecord(value) || !isOrder(value.order) || !isRecord(value.services)) {
    return false
  }

  const services: ServiceName[] = ['inventory', 'shipping', 'invoicing', 'notification']
  const serviceStatuses = value.services

  return services.every((service) => isServiceStatus(serviceStatuses[service], service))
    && typeof value.checked_at === 'string'
}
