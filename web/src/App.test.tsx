import { cleanup, render, screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import App from './App'
import { DEMO_CLIENTS, DEMO_ORDERS, DEMO_PRODUCTS } from './demoData'
import type { Client, Order } from './types'

interface ApiOrderFixture {
  id: string
  reference: string
  client_id: string
  client: { id: string; name: string; email: string } | null
  status: string
  total_amount: string
  items: { product_id: string; product_name: string; quantity: number; unit_price: string }[]
  created_at: string
}

interface ApiNotificationFixture {
  id: string
  order_id: string
  type: 'order_created' | 'order_cancelled'
  title: string
  message: string
  status: string
  items_count: number
  read_at: string | null
  created_at: string
}

interface ApiShipmentFixture {
  id: string
  order_id: string
  reference: string | null
  status: 'awaiting_dispatch' | 'shipped' | 'delivered' | 'cancelled' | 'failed'
  created_at: string
  updated_at: string
}

function jsonResponse(body: unknown, status = 200): Response {
  return new Response(JSON.stringify(body), {
    status,
    headers: { 'Content-Type': 'application/json' },
  })
}

function apiOrder(order: Order, clients: Client[]): ApiOrderFixture {
  const client = clients.find((entry) => entry.id === order.clientId)
  const total = order.items.reduce((sum, item) => sum + item.quantity * item.unitPriceCents, 0)
  return {
    id: order.id,
    reference: order.reference,
    client_id: order.clientId ?? '',
    client: client ? { id: client.id, name: client.name, email: client.email } : null,
    status: order.status,
    total_amount: (total / 100).toFixed(2),
    items: order.items.map((item) => ({
      product_id: item.productId,
      product_name: item.productName,
      quantity: item.quantity,
      unit_price: (item.unitPriceCents / 100).toFixed(2),
    })),
    created_at: order.createdAt,
  }
}

describe('Acme Pedidos interface', () => {
  let nextId: number
  let fetchMock: ReturnType<typeof vi.fn>
  let mockClients: typeof DEMO_CLIENTS
  let mockProducts: typeof DEMO_PRODUCTS
  let mockOrders: ApiOrderFixture[]
  let mockNotifications: ApiNotificationFixture[]
  let mockShipments: ApiShipmentFixture[]
  let rejectClientCreate: boolean
  let rejectNotifications: boolean

  beforeEach(() => {
    nextId = 0
    mockClients = DEMO_CLIENTS.map((client) => ({ ...client }))
    mockProducts = DEMO_PRODUCTS.map((product) => ({ ...product }))
    mockOrders = DEMO_ORDERS.map((order) => apiOrder(order, mockClients))
    mockNotifications = []
    mockShipments = [{
      id: 'shipment-1',
      order_id: DEMO_ORDERS[0].id,
      reference: DEMO_ORDERS[0].reference,
      status: 'awaiting_dispatch',
      created_at: '2027-01-01T11:00:00.000Z',
      updated_at: '2027-01-01T11:00:00.000Z',
    }]
    rejectClientCreate = false
    rejectNotifications = false
    window.history.replaceState({}, '', '/visao-geral')
    vi.stubGlobal('crypto', { randomUUID: () => `local-id-${++nextId}` })
    fetchMock = vi.fn(async (input: RequestInfo | URL, init?: RequestInit) => {
      const path = String(input)
      const method = init?.method ?? 'GET'

      if (method === 'GET' && path.startsWith('/api/clients')) {
        return jsonResponse({ data: mockClients })
      }

      if (method === 'GET' && path === '/api/products') {
        return jsonResponse({
          data: mockProducts.map((product) => ({
            id: product.id,
            name: product.name,
            price: (product.priceCents / 100).toFixed(2),
            stock: product.stock,
          })),
        })
      }

      if (method === 'GET' && path.startsWith('/api/orders?')) {
        const url = new URL(path, 'http://localhost')
        const query = (url.searchParams.get('busca') ?? '').toLocaleLowerCase('pt-BR')
        const filtered = mockOrders.filter((order) => {
          const searchText = [
            order.reference,
            order.client?.name ?? '',
            ...order.items.map((item) => item.product_name),
          ].join(' ').toLocaleLowerCase('pt-BR')
          return searchText.includes(query)
        })
        const page = Number(url.searchParams.get('page') ?? '1')
        const pageItems = filtered.slice((page - 1) * 20, page * 20)
        return jsonResponse({
          data: pageItems,
          meta: { current_page: page, last_page: Math.max(1, Math.ceil(filtered.length / 20)), total: filtered.length },
        })
      }

      if (method === 'GET' && path.startsWith('/api/notifications?')) {
        if (rejectNotifications) {
          return jsonResponse({ message: 'Notificações indisponíveis.' }, 503)
        }

        const url = new URL(path, 'http://localhost')
        const page = Number(url.searchParams.get('page') ?? '1')
        const perPage = Number(url.searchParams.get('per_page') ?? '20')
        const start = (page - 1) * perPage
        return jsonResponse({
          data: mockNotifications.slice(start, start + perPage),
          meta: {
            current_page: page,
            last_page: Math.max(1, Math.ceil(mockNotifications.length / perPage)),
            total: mockNotifications.length,
            unread_count: mockNotifications.filter((notification) => notification.read_at === null).length,
          },
        })
      }

      if (method === 'GET' && path.startsWith('/api/shipping/shipments?')) {
        const url = new URL(path, 'http://localhost')
        const search = (url.searchParams.get('busca') ?? '').toLocaleLowerCase('pt-BR')
        const status = url.searchParams.get('status')
        const filtered = mockShipments.filter((shipment) => (
          (!search || (shipment.reference?.toLocaleLowerCase('pt-BR').includes(search) ?? false))
          && (!status || shipment.status === status)
        ))
        const page = Number(url.searchParams.get('page') ?? '1')
        const start = (page - 1) * 20
        return jsonResponse({
          data: filtered.slice(start, start + 20),
          meta: { current_page: page, last_page: Math.max(1, Math.ceil(filtered.length / 20)), total: filtered.length },
        })
      }

      if (method === 'POST' && path.startsWith('/api/shipping/orders/') && path.endsWith('/dispatch')) {
        const orderId = path.split('/').at(-2)
        const shipment = mockShipments.find((entry) => entry.order_id === orderId)
        if (!shipment) {
          return jsonResponse({ message: 'Envio não encontrado.' }, 404)
        }
        shipment.status = 'shipped'
        shipment.updated_at = '2027-01-01T12:00:00.000Z'
        return jsonResponse({ data: { order_id: shipment.order_id, service: 'shipping', state: 'completed', status: shipment.status } })
      }

      if (method === 'GET' && path.startsWith('/api/orders/') && !path.endsWith('/tracking')) {
        const orderId = path.split('/').at(-1)
        const order = mockOrders.find((entry) => entry.id === orderId)
        return order ? jsonResponse({ data: order }) : jsonResponse({ message: 'Not found' }, 404)
      }

      if (method === 'PATCH' && path.startsWith('/api/notifications/') && path.endsWith('/read')) {
        const notificationId = path.split('/').at(-2)
        const notification = mockNotifications.find((entry) => entry.id === notificationId)
        if (!notification) {
          return jsonResponse({ message: 'Not found' }, 404)
        }

        notification.read_at ??= '2027-01-01T12:00:00.000Z'
        return jsonResponse({ data: notification })
      }

      if (method === 'GET' && path.endsWith('/tracking')) {
        const orderId = path.split('/').at(-2)
        const order = mockOrders.find((entry) => entry.id === orderId)
        if (!order) {
          return jsonResponse({ message: 'Not found' }, 404)
        }
        const status = (service: string) => ({
          service,
          state: service === 'inventory' || service === 'invoicing' ? 'completed' : 'pending',
          status: service === 'inventory'
            ? 'reserved'
            : service === 'invoicing'
              ? 'issued'
              : service === 'shipping'
                ? 'awaiting_dispatch'
                : 'queued',
          message: 'Aguardando processamento.',
          updated_at: null,
        })
        return jsonResponse({
          data: {
            order,
            overall_status: 'PROCESSING',
            services: {
              inventory: status('inventory'),
              shipping: status('shipping'),
              invoicing: status('invoicing'),
              notification: status('notification'),
            },
            checked_at: '2026-12-26T13:20:00.000Z',
          },
        })
      }

      if (method === 'POST' && path === '/api/orders') {
        const payload = JSON.parse(String(init?.body)) as {
          client_id: string
          items: { product_id: string; product_name: string; quantity: number; unit_price: string }[]
        }
        const client = mockClients.find((entry) => entry.id === payload.client_id)
        const highest = mockOrders.reduce((value, order) => Math.max(value, Number(order.reference.slice(3)) || 0), 0)
        const order: ApiOrderFixture = {
          id: `order-id-${++nextId}`,
          reference: `AC-${highest + 1}`,
          client_id: payload.client_id,
          client: client ? { id: client.id, name: client.name, email: client.email } : null,
          status: 'CREATED',
          total_amount: payload.items.reduce((total, item) => total + Number(item.unit_price) * item.quantity, 0).toFixed(2),
          items: payload.items,
          created_at: '2026-12-27T12:00:00.000Z',
        }
        mockOrders = [order, ...mockOrders]
        return jsonResponse({ data: order }, 201)
      }

      if (method === 'POST' && path === '/api/clients') {
        if (rejectClientCreate) {
          return jsonResponse({
            message: 'The given data was invalid.',
            errors: { email: ['Este e-mail já está cadastrado.'] },
          }, 422)
        }

        const inputClient = JSON.parse(String(init?.body)) as { name: string; email: string }
        const client = {
          ...inputClient,
          id: 'client-joana',
          is_active: true,
          created_at: '2026-12-26T12:00:00.000Z',
        }
        mockClients.push(client)
        return jsonResponse({ data: client }, 201)
      }

      if (method === 'POST' && path === '/api/products') {
        const inputProduct = JSON.parse(String(init?.body)) as { name: string; price: string; stock: number }
        const product = {
          id: `product-id-${mockProducts.length + 1}`,
          name: inputProduct.name,
          price: inputProduct.price,
          stock: inputProduct.stock,
        }
        mockProducts.push({
          id: product.id,
          name: product.name,
          priceCents: Math.round(Number(product.price) * 100),
          stock: product.stock,
        })
        return jsonResponse({ data: product }, 201)
      }

      if (method === 'PATCH' && path.endsWith('/restore')) {
        const clientId = path.split('/').at(-2)
        const clientIndex = mockClients.findIndex((entry) => entry.id === clientId)
        const client = { ...mockClients[clientIndex], is_active: true }
        mockClients[clientIndex] = client
        return jsonResponse({ data: { ...client, is_active: true } })
      }

      if (method === 'PATCH' || method === 'DELETE') {
        const clientId = path.split('/').at(-1)
        const clientIndex = mockClients.findIndex((entry) => entry.id === clientId)
        const inputClient = init?.body ? JSON.parse(String(init.body)) as { name: string; email: string } : {}
        const client = {
          ...mockClients[clientIndex],
          ...inputClient,
          is_active: method === 'DELETE' ? false : true,
        }
        mockClients[clientIndex] = client
        return jsonResponse({ data: client })
      }

      return jsonResponse({ message: 'Not found' }, 404)
    })
    vi.stubGlobal('fetch', fetchMock)
  })

  afterEach(() => {
    cleanup()
    vi.unstubAllGlobals()
  })

  it('renders the application shell and navigates between sections', async () => {
    const user = userEvent.setup()
    render(<App />)

    expect(screen.getByRole('heading', { name: 'Visão geral' })).toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Perfil de demonstração' })).toBeInTheDocument()

    const navigation = within(screen.getByRole('navigation', { name: 'Navegação principal' }))
    await user.click(navigation.getByRole('link', { name: /Pedidos/ }))

    expect(screen.getByRole('heading', { name: 'Pedidos' })).toBeInTheDocument()
    expect(screen.getByRole('columnheader', { name: 'Cliente' })).toBeInTheDocument()
  })

  it('lists live shipments and dispatches an order from the sidebar page', async () => {
    const user = userEvent.setup()
    render(<App />)
    const navigation = within(screen.getByRole('navigation', { name: 'Navegação principal' }))
    await user.click(navigation.getByRole('link', { name: /Expedição/ }))

    expect(await screen.findByRole('link', { name: DEMO_ORDERS[0].reference })).toBeInTheDocument()
    const shipmentRow = screen.getByRole('row', { name: new RegExp(DEMO_ORDERS[0].reference) })
    expect(within(shipmentRow).getByText('Aguardando despacho')).toBeInTheDocument()
    await user.click(screen.getByRole('button', { name: 'Despachar' }))

    expect(await within(shipmentRow).findByText('Despachado')).toBeInTheDocument()
    expect(fetchMock).toHaveBeenCalledWith(`/api/shipping/orders/${DEMO_ORDERS[0].id}/dispatch`, expect.objectContaining({
      method: 'POST',
    }))
  })

  it('recovers public references for shipments created before references were added to events', async () => {
    const user = userEvent.setup()
    mockShipments[0].reference = null
    render(<App />)
    const navigation = within(screen.getByRole('navigation', { name: 'Navegação principal' }))
    await user.click(navigation.getByRole('link', { name: /Expedição/ }))

    expect(await screen.findByRole('link', { name: DEMO_ORDERS[0].reference })).toBeInTheDocument()
    expect(screen.queryByText('Referência indisponível')).not.toBeInTheDocument()
  })

  it('opens the notification inbox from the topbar and marks notifications as read', async () => {
    const user = userEvent.setup()
    mockNotifications = [{
      id: 'notification-1',
      order_id: 'c0a80101-0000-4000-8000-000000000012',
      type: 'order_created',
      title: 'Novo pedido recebido',
      message: 'O pedido foi registrado e aguarda processamento.',
      status: 'pending',
      items_count: 1,
      read_at: null,
      created_at: '2027-01-01T11:00:00.000Z',
    }]
    render(<App />)

    await user.click(await screen.findByRole('button', { name: 'Notificações, 1 não lida' }))

    expect(await screen.findByRole('dialog', { name: 'Notificações recentes' })).toBeInTheDocument()
    expect(await screen.findByText('Novo pedido recebido')).toBeInTheDocument()
    await user.click(screen.getByRole('button', { name: 'Marcar novo pedido recebido como lida' }))
    await user.click(screen.getByRole('link', { name: 'Ver todas' }))

    expect(await screen.findByText('Lida')).toBeInTheDocument()
    expect(within(screen.getByRole('banner')).getByRole('button', { name: 'Notificações' })).toBeInTheDocument()
    expect(fetchMock).toHaveBeenCalledWith('/api/notifications/notification-1/read', expect.objectContaining({
      method: 'PATCH',
    }))
  })

  it('shows an empty state and retries when the notification API is unavailable', async () => {
    const user = userEvent.setup()
    rejectNotifications = true
    window.history.replaceState({}, '', '/notificacoes')
    render(<App />)

    expect(await screen.findByRole('alert')).toHaveTextContent('Notificações indisponíveis.')
    rejectNotifications = false
    await user.click(screen.getByRole('button', { name: 'Tentar novamente' }))

    expect(await screen.findByText('Tudo em dia')).toBeInTheDocument()
  })

  it('closes the notification dropdown with Escape and restores focus to the bell', async () => {
    const user = userEvent.setup()
    render(<App />)

    const bell = await screen.findByRole('button', { name: 'Notificações' })
    await user.click(bell)
    expect(await screen.findByRole('dialog', { name: 'Notificações recentes' })).toBeInTheDocument()

    await user.keyboard('{Escape}')

    expect(screen.queryByRole('dialog', { name: 'Notificações recentes' })).not.toBeInTheDocument()
    expect(bell).toHaveFocus()
  })

  it('shows names and only unconfirmed tracking steps in the order details', async () => {
    const user = userEvent.setup()
    window.history.replaceState({}, '', '/pedidos')
    render(<App />)

    await user.click(await screen.findByRole('button', { name: 'AC-1048' }))

    expect(screen.getByRole('heading', { name: 'AC-1048' })).toBeInTheDocument()
    expect(await screen.findAllByText('Em processamento')).toHaveLength(2)
    expect(screen.getByText('Concluído · reserved')).toBeInTheDocument()
    expect(screen.getByText('Pendente · awaiting_dispatch')).toBeInTheDocument()
    expect(screen.getAllByText('Maria Silva').length).toBeGreaterThan(0)
    expect(screen.getAllByText('Teclado mecânico').length).toBeGreaterThan(0)
    expect(document.body.textContent).not.toMatch(/[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}/i)
  })

  it('creates a persisted order by selecting a client and product by name', async () => {
    const user = userEvent.setup()
    window.history.replaceState({}, '', '/pedidos/novo')
    render(<App />)

    await screen.findByRole('option', { name: /Maria Silva/ })
    await user.selectOptions(screen.getByLabelText('Cliente'), '9f67a0f3-76fc-46b7-a47d-21b7346ee103')
    await user.selectOptions(screen.getByLabelText('Produto'), 'product-keyboard')
    await user.click(screen.getByRole('button', { name: 'Criar pedido' }))

    expect(await screen.findByRole('button', { name: 'AC-1049' })).toBeInTheDocument()
    expect(screen.getAllByText('Maria Silva').length).toBeGreaterThan(0)
    expect(screen.getAllByText('Teclado mecânico').length).toBeGreaterThan(0)
    expect(screen.getAllByText(/289,90/).length).toBeGreaterThan(0)
    expect(fetchMock).toHaveBeenCalledWith('/api/orders', expect.objectContaining({
      method: 'POST',
      body: JSON.stringify({
        client_id: '9f67a0f3-76fc-46b7-a47d-21b7346ee103',
        items: [{
          product_id: 'product-keyboard',
          product_name: 'Teclado mecânico',
          quantity: 1,
          unit_price: '289.90',
        }],
      }),
    }))
    expect(document.body.textContent).not.toMatch(/[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}/i)
  })

  it('quick-registers a product from the order form and selects it by name', async () => {
    const user = userEvent.setup()
    window.history.replaceState({}, '', '/pedidos/novo')
    render(<App />)

    await user.click(screen.getByRole('button', { name: /Produto não encontrado/ }))
    const dialog = screen.getByRole('dialog')
    await user.type(within(dialog).getByLabelText('Nome do produto'), 'Suporte para notebook')
    await user.type(within(dialog).getByLabelText('Preço (R$)'), '49.90')
    const stockField = within(dialog).getByLabelText('Estoque inicial')
    await user.clear(stockField)
    await user.type(stockField, '7')
    await user.click(within(dialog).getByRole('button', { name: 'Salvar produto' }))

    expect(screen.getByRole('option', { name: /Suporte para notebook/ })).toBeInTheDocument()
    expect(screen.getByLabelText('Produto')).toHaveValue('product-id-4')
    expect(screen.getAllByText(/49,90/).length).toBeGreaterThan(0)
    expect(fetchMock).toHaveBeenCalledWith('/api/products', expect.objectContaining({
      method: 'POST',
      body: JSON.stringify({ name: 'Suporte para notebook', price: '49.90', stock: 7 }),
    }))
  })

  it('loads persistent products in the product catalog', async () => {
    window.history.replaceState({}, '', '/produtos')
    render(<App />)

    expect(await screen.findByText('Teclado mecânico')).toBeInTheDocument()
    expect(screen.getByText('18 un.')).toBeInTheDocument()
    expect(fetchMock).toHaveBeenCalledWith('/api/products', expect.objectContaining({
      headers: { Accept: 'application/json' },
    }))
  })

  it('adds a client from the client registry using name and email', async () => {
    const user = userEvent.setup()
    window.history.replaceState({}, '', '/clientes')
    render(<App />)

    await user.click(screen.getByRole('button', { name: 'Novo cliente' }))
    const dialog = screen.getByRole('dialog')
    await user.type(within(dialog).getByLabelText('Nome completo'), 'Joana Lima')
    await user.type(within(dialog).getByLabelText('E-mail'), 'joana@example.com')
    await user.click(within(dialog).getByRole('button', { name: 'Salvar cliente' }))

    expect(screen.getByText('Joana Lima')).toBeInTheDocument()
    expect(screen.getByText('joana@example.com')).toBeInTheDocument()
    expect(fetchMock).toHaveBeenCalledWith('/api/clients', expect.objectContaining({ method: 'POST' }))
  })

  it('shows API validation errors when a client cannot be created', async () => {
    const user = userEvent.setup()
    rejectClientCreate = true
    window.history.replaceState({}, '', '/clientes')
    render(<App />)

    await user.click(screen.getByRole('button', { name: 'Novo cliente' }))
    const dialog = screen.getByRole('dialog')
    await user.type(within(dialog).getByLabelText('Nome completo'), 'Joana Lima')
    await user.type(within(dialog).getByLabelText('E-mail'), 'maria@example.com')
    await user.click(within(dialog).getByRole('button', { name: 'Salvar cliente' }))

    expect(await within(dialog).findByRole('alert')).toHaveTextContent('Este e-mail já está cadastrado.')
    expect(screen.queryByText('Joana Lima')).not.toBeInTheDocument()
  })

  it('edits, archives, and restores a client without exposing its UUID', async () => {
    const user = userEvent.setup()
    window.history.replaceState({}, '', '/clientes')
    render(<App />)

    const clientRow = await screen.findByRole('row', { name: /Maria Silva/ })
    await user.click(within(clientRow).getByRole('button', { name: 'Editar' }))

    const dialog = screen.getByRole('dialog')
    const nameField = within(dialog).getByLabelText('Nome completo')
    await user.clear(nameField)
    await user.type(nameField, 'Maria Souza')
    await user.click(within(dialog).getByRole('button', { name: 'Salvar cliente' }))

    const updatedRow = await screen.findByRole('row', { name: /Maria Souza/ })
    await user.click(within(updatedRow).getByRole('button', { name: 'Arquivar' }))
    await user.click(screen.getByRole('button', { name: 'Arquivar cliente' }))
    await user.click(screen.getByRole('tab', { name: /Arquivados/ }))

    const archivedRow = await screen.findByRole('row', { name: /Maria Souza/ })
    await user.click(within(archivedRow).getByRole('button', { name: 'Reativar' }))
    await user.click(screen.getByRole('tab', { name: /Ativos/ }))

    expect(await screen.findByRole('row', { name: /Maria Souza/ })).toBeInTheDocument()
    expect(document.body.textContent).not.toMatch(/[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}/i)
  })
})
