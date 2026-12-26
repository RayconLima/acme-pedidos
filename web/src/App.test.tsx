import { cleanup, render, screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import App from './App'
import { DEMO_CLIENTS, DEMO_PRODUCTS } from './demoData'

function jsonResponse(body: unknown, status = 200): Response {
  return new Response(JSON.stringify(body), {
    status,
    headers: { 'Content-Type': 'application/json' },
  })
}

describe('Acme Pedidos interface', () => {
  let nextId: number
  let fetchMock: ReturnType<typeof vi.fn>
  let mockClients: typeof DEMO_CLIENTS
  let mockProducts: typeof DEMO_PRODUCTS
  let rejectClientCreate: boolean

  beforeEach(() => {
    nextId = 0
    mockClients = DEMO_CLIENTS.map((client) => ({ ...client }))
    mockProducts = DEMO_PRODUCTS.map((product) => ({ ...product }))
    rejectClientCreate = false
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

  it('shows names and only unconfirmed tracking steps in the order details', async () => {
    const user = userEvent.setup()
    window.history.replaceState({}, '', '/pedidos')
    render(<App />)

    await user.click(screen.getByRole('button', { name: 'AC-1048' }))

    expect(screen.getByRole('heading', { name: 'AC-1048' })).toBeInTheDocument()
    expect(screen.getAllByText('Aguardando evento')).toHaveLength(4)
    expect(screen.getAllByText('Maria Silva').length).toBeGreaterThan(0)
    expect(screen.getAllByText('Teclado mecânico').length).toBeGreaterThan(0)
    expect(document.body.textContent).not.toMatch(/[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}/i)
  })

  it('creates a local order by selecting a client and product by name', async () => {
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
