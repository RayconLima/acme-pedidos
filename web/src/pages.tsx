import { useCallback, useEffect, useState, type FormEvent, type ReactNode } from 'react'
import { Link, useNavigate, useSearchParams } from 'react-router-dom'
import type {
  Client,
  NewClientInput,
  NewOrderInput,
  NewProductInput,
  Order,
  OrderNotification,
  Product,
} from './types'
import {
  dispatchShipment,
  getOrderById,
  getOrderTracking,
  getOrders,
  getShipments,
  type OrderTracking,
  type OverallOrderStatus,
  type Shipment,
  type ShipmentStatus,
  type ServiceName,
  type ServiceStatus,
} from './api'

export type { NewClientInput, NewOrderInput, NewProductInput } from './types'

const TRACKING_STEPS: { key: ServiceName; name: string; detail: string }[] = [
  { key: 'inventory', name: 'Estoque', detail: 'Reserva dos itens' },
  { key: 'invoicing', name: 'Faturamento', detail: 'Emissão da fatura' },
  { key: 'shipping', name: 'Expedição', detail: 'Preparação do envio' },
  { key: 'notification', name: 'Notificações', detail: 'Aviso ao cliente' },
] as const

const money = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' })

function formatMoney(cents: number): string {
  return money.format(cents / 100)
}

function formatDate(value: string): string {
  return new Intl.DateTimeFormat('pt-BR', { day: '2-digit', month: 'short', year: 'numeric' }).format(new Date(value))
}

function formatDateTime(value: string): string {
  return new Intl.DateTimeFormat('pt-BR', {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  }).format(new Date(value))
}

function orderStatusLabel(status: string): string {
  const labels: Record<string, string> = {
    CREATED: 'Aguardando eventos',
    PROCESSING: 'Em processamento',
    COMPLETED: 'Concluído',
    FAILED: 'Falhou',
    CANCELLING: 'Cancelando',
    CANCELLED: 'Cancelado',
    CANCELLATION_FAILED: 'Cancelamento requer revisão',
    UNAVAILABLE: 'Status indisponível',
  }

  return labels[status] ?? status
}

function orderStatusClass(status: string): string {
  if (status === 'COMPLETED') return 'status-completed'
  if (status === 'FAILED' || status === 'CANCELLATION_FAILED') return 'status-empty'
  if (status === 'CANCELLED') return 'status-neutral'
  if (status === 'UNAVAILABLE') return 'status-neutral'

  return 'status-waiting'
}

function OrderStatusChip({ status }: { status: string }) {
  return (
    <span className={`status-chip ${orderStatusClass(status)}`}>
      {orderStatusLabel(status)}
    </span>
  )
}

function LiveOrderStatus({ order }: { order: Order }) {
  const [status, setStatus] = useState<string>(order.status)

  useEffect(() => {
    const controller = new AbortController()
    let timeout: number | undefined

    async function refreshStatus() {
      try {
        const tracking = await getOrderTracking(order.id, controller.signal)
        setStatus(tracking.overallStatus)
      } catch {
        if (!controller.signal.aborted) {
          setStatus('UNAVAILABLE')
        }
      } finally {
        if (!controller.signal.aborted) {
          timeout = window.setTimeout(refreshStatus, 15_000)
        }
      }
    }

    void refreshStatus()
    return () => {
      controller.abort()
      if (timeout !== undefined) {
        window.clearTimeout(timeout)
      }
    }
  }, [order.id])

  return <OrderStatusChip status={status} />
}

function orderTotal(order: Order): number {
  return order.items.reduce((total, item) => total + item.quantity * item.unitPriceCents, 0)
}

function PageHeading({
  eyebrow,
  title,
  description,
  action,
}: {
  eyebrow: string
  title: string
  description: string
  action?: ReactNode
}) {
  return (
    <div className="page-heading">
      <div>
        <p className="page-eyebrow">{eyebrow}</p>
        <h1>{title}</h1>
        <p className="page-description">{description}</p>
      </div>
      {action}
    </div>
  )
}

function EmptyState({ title, detail, action }: { title: string; detail: string; action?: ReactNode }) {
  return (
    <div className="empty-state">
      <span className="empty-state-mark" aria-hidden="true">+</span>
      <h2>{title}</h2>
      <p>{detail}</p>
      {action}
    </div>
  )
}

function MetricCard({ label, value, detail, icon }: { label: string; value: string | number; detail: string; icon: string }) {
  return (
    <article className="metric-card">
      <span className={`metric-icon ${icon}`} aria-hidden="true">{icon === 'metric-orders' ? '↗' : icon === 'metric-clients' ? '◎' : '▤'}</span>
      <p>{label}</p>
      <strong>{value}</strong>
      <small>{detail}</small>
    </article>
  )
}

export function DashboardPage({
  clients,
  orders,
  orderCount,
  products,
}: {
  clients: Client[]
  orders: Order[]
  orderCount: number
  products: Product[]
}) {
  return (
    <>
      <PageHeading
        eyebrow="RESUMO DA OPERAÇÃO"
        title="Visão geral"
        description="Acompanhe os pedidos e mantenha seus cadastros em ordem."
      />
      <section className="metric-grid" aria-label="Resumo">
        <MetricCard detail="registrados" icon="metric-orders" label="Pedidos" value={orderCount} />
        <MetricCard detail="disponíveis para selecionar" icon="metric-clients" label="Clientes" value={clients.length} />
        <MetricCard detail="no catálogo" icon="metric-products" label="Produtos" value={products.length} />
      </section>

      <div className="dashboard-grid">
        <section className="content-card recent-orders-card">
          <div className="card-heading">
            <div><h2>Pedidos recentes</h2><p>Os passos aguardam confirmação dos serviços.</p></div>
            <Link className="text-link" to="/pedidos">Ver pedidos</Link>
          </div>
          {orders.length === 0 ? (
            <EmptyState title="Nenhum pedido ainda" detail="Crie um pedido para começar a acompanhar a operação." />
          ) : (
            <div className="recent-order-list">
              {orders.slice(0, 4).map((order) => {
                const client = clients.find((entry) => entry.id === order.clientId)
                return (
                  <Link className="recent-order-row" key={order.id} to={`/pedidos?pedido=${encodeURIComponent(order.reference)}`}>
                    <span className="order-avatar">{(client?.name ?? 'C').slice(0, 1)}</span>
                    <span className="recent-order-main">
                      <strong>{client?.name ?? 'Cliente não cadastrado'}</strong>
                      <small>{order.reference} · {order.items.map((item) => item.productName).join(', ')}</small>
                    </span>
                    <LiveOrderStatus order={order} />
                    <strong className="recent-order-total">{formatMoney(orderTotal(order))}</strong>
                  </Link>
                )
              })}
            </div>
          )}
        </section>

        <section className="content-card integrations-card">
          <div className="card-heading">
            <div><h2>Serviços</h2><p>Acompanhamento por pedido.</p></div>
            <span className="connection-badge">API integrada</span>
          </div>
          {TRACKING_STEPS.map((step) => (
            <div className="integration-row" key={step.key}>
              <span className="integration-mark" aria-hidden="true">·</span>
              <span><strong>{step.name}</strong><small>{step.detail}</small></span>
              <span className="integration-state">Consultar pedidos</span>
            </div>
          ))}
        </section>
      </div>
    </>
  )
}

export function OrdersPage({
  clients,
  orders,
  currentPage,
  lastPage,
  total,
  isLoading,
  error,
  onRetry,
}: {
  clients: Client[]
  orders: Order[]
  currentPage: number
  lastPage: number
  total: number
  isLoading: boolean
  error: string
  onRetry: () => void
}) {
  const [searchParams, setSearchParams] = useSearchParams()
  const search = searchParams.get('busca') ?? ''
  const selectedReference = searchParams.get('pedido')
  const [searchInput, setSearchInput] = useState(search)
  const [unlistedOrder, setUnlistedOrder] = useState<Order | null>(null)
  const [selectedOrderError, setSelectedOrderError] = useState<{ reference: string; message: string } | null>(null)
  const [orderStatuses, setOrderStatuses] = useState<Record<string, OverallOrderStatus>>({})
  const listedOrder = orders.find((order) => order.reference === selectedReference)
  const selectedOrder = listedOrder
    ?? (unlistedOrder?.reference === selectedReference ? unlistedOrder : null)

  const updateOrderStatus = useCallback((orderId: string, status: OverallOrderStatus) => {
    setOrderStatuses((current) => current[orderId] === status
      ? current
      : { ...current, [orderId]: status })
  }, [])

  useEffect(() => {
    if (!selectedReference || listedOrder) {
      return
    }

    const controller = new AbortController()
    void getOrders(selectedReference, 1, controller.signal)
      .then((result) => setUnlistedOrder(result.data.find((order) => order.reference === selectedReference) ?? null))
      .catch((error: unknown) => {
        if (!controller.signal.aborted) {
          setSelectedOrderError({
            reference: selectedReference,
            message: error instanceof Error ? error.message : 'Não foi possível carregar o pedido selecionado.',
          })
        }
      })
    return () => controller.abort()
  }, [listedOrder, selectedReference])
  const selectedOrderErrorMessage = selectedOrderError?.reference === selectedReference
    ? selectedOrderError.message
    : ''

  function selectOrder(order: Order) {
    const next = new URLSearchParams(searchParams)
    next.set('pedido', order.reference)
    setSearchParams(next)
  }

  function submitSearch(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    const query = new URLSearchParams()
    if (searchInput.trim()) {
      query.set('busca', searchInput.trim())
    }
    setSearchParams(query)
  }

  return (
    <>
      <PageHeading
        eyebrow="OPERAÇÃO"
        title="Pedidos"
        description="Consulte os pedidos e acompanhe as etapas confirmadas pelos serviços."
      />
      <section className="orders-workspace">
        <div className="content-card order-list-card">
          <div className="order-list-toolbar">
            <div><h2>Todos os pedidos</h2><span>{total} registros</span></div>
            <form className="table-search" onSubmit={submitSearch}>
              <span aria-hidden="true">⌕</span>
              <input
                aria-label="Filtrar pedidos"
                onChange={(event) => setSearchInput(event.target.value)}
                placeholder="Filtrar por cliente ou produto"
                value={searchInput}
              />
            </form>
          </div>
          {error && <div className="error-banner" role="alert">{error} <button className="row-action" onClick={onRetry} type="button">Tentar novamente</button></div>}
          {isLoading ? (
            <p className="client-loading" role="status">Carregando pedidos…</p>
          ) : orders.length === 0 ? (
            <EmptyState title="Nenhum pedido encontrado" detail="Ajuste a busca ou crie um pedido novo." />
          ) : (
            <div className="order-table-wrap">
              <table className="order-table">
                <thead>
                  <tr><th>Pedido</th><th>Cliente</th><th>Itens</th><th>Data</th><th>Total</th><th>Status</th></tr>
                </thead>
                <tbody>
                  {orders.map((order) => {
                    const clientName = clients.find((entry) => entry.id === order.clientId)?.name ?? order.clientName
                    return (
                      <tr
                        className={selectedReference === order.reference ? 'selected' : ''}
                        key={order.id}
                      >
                        <td><button className="table-order-link" onClick={() => selectOrder(order)} type="button">{order.reference}</button></td>
                        <td>{clientName}</td>
                        <td className="table-items">{order.items.map((item) => item.productName).join(', ')}</td>
                        <td>{formatDate(order.createdAt)}</td>
                        <td className="table-total">{formatMoney(orderTotal(order))}</td>
                        <td>
                          <OrderStatusChip status={orderStatuses[order.id] ?? order.status} />
                        </td>
                      </tr>
                    )
                  })}
                </tbody>
              </table>
            </div>
          )}
          {!isLoading && lastPage > 1 && (
            <div className="pagination-controls">
              <button
                className="button button-light"
                disabled={currentPage <= 1}
                onClick={() => {
                  const next = new URLSearchParams(searchParams)
                  next.set('page', String(currentPage - 1))
                  setSearchParams(next)
                }}
                type="button"
              >Anterior</button>
              <span>Página {currentPage} de {lastPage}</span>
              <button
                className="button button-light"
                disabled={currentPage >= lastPage}
                onClick={() => {
                  const next = new URLSearchParams(searchParams)
                  next.set('page', String(currentPage + 1))
                  setSearchParams(next)
                }}
                type="button"
              >Próxima</button>
            </div>
          )}
        </div>

        <aside className="content-card order-detail-card" aria-label="Detalhes e acompanhamento do pedido">
          {selectedOrder ? (
            <OrderDetails clients={clients} onStatusChange={updateOrderStatus} order={selectedOrder} />
          ) : (
            selectedOrderErrorMessage
              ? <p className="error-banner" role="alert">{selectedOrderErrorMessage}</p>
              : <EmptyState title="Selecione um pedido" detail="Os dados do pedido e a timeline aparecerão aqui." />
          )}
        </aside>
      </section>
    </>
  )
}

function OrderDetails({
  clients,
  onStatusChange,
  order,
}: {
  clients: Client[]
  onStatusChange: (orderId: string, status: OverallOrderStatus) => void
  order: Order
}) {
  const clientName = clients.find((entry) => entry.id === order.clientId)?.name ?? order.clientName
  const [trackingState, setTrackingState] = useState<{
    orderId: string
    tracking: OrderTracking | null
    error: string
  }>({ orderId: order.id, tracking: null, error: '' })
  const tracking = trackingState.orderId === order.id ? trackingState.tracking : null
  const trackingError = trackingState.orderId === order.id ? trackingState.error : ''

  useEffect(() => {
    const controller = new AbortController()
    let timeout: number | undefined

    async function refreshTracking() {
      try {
        const result = await getOrderTracking(order.id, controller.signal)
        setTrackingState({ orderId: order.id, tracking: result, error: '' })
        onStatusChange(order.id, result.overallStatus)
      } catch (error) {
        if (!controller.signal.aborted) {
          setTrackingState({
            orderId: order.id,
            tracking: null,
            error: error instanceof Error ? error.message : 'Não foi possível consultar o acompanhamento.',
          })
        }
      } finally {
        if (!controller.signal.aborted) {
          timeout = window.setTimeout(refreshTracking, 15_000)
        }
      }
    }

    void refreshTracking()
    return () => {
      controller.abort()
      if (timeout !== undefined) {
        window.clearTimeout(timeout)
      }
    }
  }, [onStatusChange, order.id])

  return (
    <div className="order-details">
      <div className="detail-heading">
        <div><p className="page-eyebrow">DETALHES</p><h2>{order.reference}</h2></div>
        <OrderStatusChip status={tracking?.overallStatus ?? order.status} />
      </div>
      <div className="detail-client">
        <span className="order-avatar">{clientName.slice(0, 1)}</span>
        <span><strong>{clientName}</strong><small>Cliente</small></span>
        <span className="detail-order-date">{formatDate(order.createdAt)}</span>
      </div>
      <h3 className="detail-section-title">Itens do pedido</h3>
      <div className="detail-items">
        {order.items.map((item, index) => (
          <div className="detail-item" key={`${item.productId}-${index}`}>
            <span className="product-thumbnail" aria-hidden="true">▤</span>
            <span className="detail-item-copy"><strong>{item.productName}</strong><small>Quantidade: {item.quantity}</small></span>
            <strong>{formatMoney(item.quantity * item.unitPriceCents)}</strong>
          </div>
        ))}
      </div>
      <div className="detail-total"><span>Total do pedido</span><strong>{formatMoney(orderTotal(order))}</strong></div>

      <div className="timeline-heading"><h3>Etapas do pedido</h3><span>4 etapas</span></div>
      {trackingError && <p className="error-banner" role="alert">{trackingError}</p>}
      <ol className="order-timeline">
        {TRACKING_STEPS.map((step, index) => (
          <li key={step.key}>
            <span className="timeline-node" aria-hidden="true">{String(index + 1).padStart(2, '0')}</span>
            <span className="timeline-copy"><strong>{step.name}</strong><small>{step.detail}</small></span>
            <TimelineStatus status={tracking?.services[step.key]} />
          </li>
        ))}
      </ol>
      <p className="timeline-note" aria-live="polite">
        {tracking ? `Atualizado em ${formatDate(tracking.checked_at)}.` : 'Consultando os serviços…'}
      </p>
    </div>
  )
}

function TimelineStatus({ status }: { status?: ServiceStatus }) {
  if (!status) {
    return <span className="timeline-state">Consultando…</span>
  }

  const labels = {
    pending: 'Pendente',
    completed: 'Concluído',
    failed: 'Falhou',
    cancelled: 'Cancelado',
    unavailable: 'Indisponível',
  } as const

  return (
    <span className="timeline-state" aria-label={`${labels[status.state]}: ${status.message}`} title={status.message}>
      {labels[status.state]}{status.state === 'unavailable' ? '' : ` · ${status.status}`}
    </span>
  )
}

export function NewOrderPage({
  clients,
  products,
  onCreateClient,
  onCreateProduct,
  onCreateOrder,
  productsError,
  productsLoading,
  onRetryProducts,
}: {
  clients: Client[]
  products: Product[]
  onCreateClient: (input: NewClientInput) => Promise<Client>
  onCreateProduct: (input: NewProductInput) => Promise<Product>
  onCreateOrder: (input: NewOrderInput) => Promise<Order>
  productsError: string
  productsLoading: boolean
  onRetryProducts: () => void
}) {
  const navigate = useNavigate()
  const [clientId, setClientId] = useState('')
  const [lines, setLines] = useState([{ key: 'line-1', productId: '', quantity: 1 }])
  const [nextLine, setNextLine] = useState(2)
  const [clientDialogOpen, setClientDialogOpen] = useState(false)
  const [productDialogLine, setProductDialogLine] = useState<string | null>(null)
  const [orderError, setOrderError] = useState('')
  const [isSavingOrder, setIsSavingOrder] = useState(false)
  const selectedProducts = lines.map((line) => products.find((product) => product.id === line.productId))
  const total = lines.reduce((sum, line, index) => sum + (selectedProducts[index]?.priceCents ?? 0) * line.quantity, 0)

  function updateLine(key: string, changes: Partial<(typeof lines)[number]>) {
    setLines((current) => current.map((line) => line.key === key ? { ...line, ...changes } : line))
  }

  function addLine() {
    setLines((current) => [...current, { key: `line-${nextLine}`, productId: '', quantity: 1 }])
    setNextLine((current) => current + 1)
  }

  async function submitOrder(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    const items = lines.flatMap((line) => {
      const product = products.find((entry) => entry.id === line.productId)
      return product ? [{
        productId: product.id,
        productName: product.name,
        quantity: line.quantity,
        unitPriceCents: product.priceCents,
      }] : []
    })

    if (!clientId || items.length !== lines.length) {
      return
    }

    setOrderError('')
    setIsSavingOrder(true)
    try {
      const order = await onCreateOrder({ clientId, items })
      navigate(`/pedidos?pedido=${encodeURIComponent(order.reference)}`)
    } catch (error) {
      setOrderError(error instanceof Error ? error.message : 'Não foi possível criar o pedido.')
    } finally {
      setIsSavingOrder(false)
    }
  }

  async function saveClient(input: NewClientInput) {
    const client = await onCreateClient(input)
    setClientId(client.id)
    setClientDialogOpen(false)
  }

  async function saveProduct(input: NewProductInput): Promise<Product> {
    const product = await onCreateProduct(input)
    if (productDialogLine) {
      updateLine(productDialogLine, { productId: product.id })
    }
    setProductDialogLine(null)
    return product
  }

  return (
    <>
      <PageHeading
        eyebrow="NOVO PEDIDO"
        title="Criar pedido"
        description="Escolha o cliente e os produtos para montar um novo pedido."
      />
      <div className="create-order-layout">
        <form className="content-card create-order-form" onSubmit={submitOrder}>
          <section className="form-section">
            <div className="form-section-heading"><span>01</span><div><h2>Cliente</h2><p>Selecione quem está fazendo o pedido.</p></div></div>
            <div className="select-with-action">
              <label className="field-label" htmlFor="order-client">Cliente</label>
              <select id="order-client" onChange={(event) => setClientId(event.target.value)} required value={clientId}>
                <option value="">Selecione um cliente</option>
                {clients.map((client) => <option key={client.id} value={client.id}>{client.name} · {client.email}</option>)}
              </select>
              <button className="button button-light" onClick={() => setClientDialogOpen(true)} type="button">+ Cadastrar cliente</button>
            </div>
          </section>

          <section className="form-section">
            <div className="form-section-heading"><span>02</span><div><h2>Produtos</h2><p>Escolha pelo nome; preço vem do catálogo.</p></div></div>
            {productsLoading && <p className="client-loading" role="status">Carregando produtos…</p>}
            {productsError && (
              <p className="error-banner" role="alert">
                {productsError} <button className="row-action" onClick={onRetryProducts} type="button">Tentar novamente</button>
              </p>
            )}
            <div className="order-line-editor">
              {lines.map((line, index) => {
                const product = products.find((entry) => entry.id === line.productId)
                return (
                  <fieldset className="order-line-row" key={line.key}>
                    <legend>Item {index + 1}</legend>
                    <div className="order-product-select">
                      <label className="field-label" htmlFor={`line-product-${line.key}`}>Produto</label>
                      <select
                        id={`line-product-${line.key}`}
                        onChange={(event) => updateLine(line.key, { productId: event.target.value })}
                        required
                        value={line.productId}
                      >
                        <option value="">Selecione um produto</option>
                        {products.map((entry) => (
                          <option key={entry.id} value={entry.id}>{entry.name} · {formatMoney(entry.priceCents)}</option>
                        ))}
                      </select>
                      {product && <small className="stock-hint">{product.stock} unidades disponíveis</small>}
                    </div>
                    <div className="quantity-field">
                      <label className="field-label" htmlFor={`line-quantity-${line.key}`}>Quantidade</label>
                      <input
                        id={`line-quantity-${line.key}`}
                        min="1"
                        onChange={(event) => updateLine(line.key, { quantity: Number(event.target.value) })}
                        required
                        type="number"
                        value={line.quantity}
                      />
                    </div>
                    <div className="line-price">
                      <span className="field-label">Preço unitário</span>
                      <strong>{product ? formatMoney(product.priceCents) : '—'}</strong>
                    </div>
                    {lines.length > 1 && (
                      <button
                        aria-label={`Remover item ${index + 1}`}
                        className="icon-button remove-line"
                        onClick={() => setLines((current) => current.filter((entry) => entry.key !== line.key))}
                        type="button"
                      >×</button>
                    )}
                    <button className="inline-create-link" onClick={() => setProductDialogLine(line.key)} type="button">
                      Produto não encontrado? <strong>Cadastre aqui</strong>
                    </button>
                  </fieldset>
                )
              })}
            </div>
            <button className="button button-light add-order-line" onClick={addLine} type="button">+ Adicionar produto</button>
          </section>
          <div className="create-order-footer">
            <Link className="button button-ghost" to="/pedidos">Cancelar</Link>
            <div className="create-order-submit">
              <span>Total estimado <strong>{formatMoney(total)}</strong></span>
              <div>
                {orderError && <p className="error-banner" role="alert">{orderError}</p>}
                <button className="button button-primary" disabled={isSavingOrder} type="submit">
                  {isSavingOrder ? 'Salvando…' : 'Criar pedido'} <span aria-hidden="true">→</span>
                </button>
              </div>
            </div>
          </div>
        </form>
        <aside className="content-card order-help-card">
          <span className="help-card-icon" aria-hidden="true">✓</span>
          <h2>Pedido, passo a passo</h2>
          <p>O nome e o preço são guardados nos itens do pedido no momento da criação.</p>
          <ul>
            <li>Selecione o cliente pelo nome.</li>
            <li>O preço vem do produto selecionado.</li>
            <li>Acompanhe eventos confirmados na lista de pedidos.</li>
          </ul>
          <p className="help-card-footnote">O pedido será salvo e publicado para os serviços da operação.</p>
        </aside>
      </div>
      {clientDialogOpen && (
        <ClientDialog onClose={() => setClientDialogOpen(false)} onSave={saveClient} />
      )}
      {productDialogLine && (
        <ProductDialog onClose={() => setProductDialogLine(null)} onSave={saveProduct} />
      )}
    </>
  )
}

function DialogFrame({ title, children, onClose }: { title: string; children: ReactNode; onClose: () => void }) {
  return (
    <div className="dialog-backdrop">
      <section aria-labelledby="dialog-title" aria-modal="true" className="dialog-card" role="dialog">
        <div className="dialog-heading">
          <div><p className="page-eyebrow">CADASTRO RÁPIDO</p><h2 id="dialog-title">{title}</h2></div>
          <button aria-label="Fechar" className="icon-button" onClick={onClose} type="button">×</button>
        </div>
        {children}
      </section>
    </div>
  )
}

function ClientDialog({
  client,
  onSave,
  onClose,
}: {
  client?: Client
  onSave: (input: NewClientInput) => Promise<void>
  onClose: () => void
}) {
  const [name, setName] = useState(client?.name ?? '')
  const [email, setEmail] = useState(client?.email ?? '')
  const [error, setError] = useState('')
  const [isSaving, setIsSaving] = useState(false)

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    setError('')
    setIsSaving(true)
    try {
      await onSave({ name: name.trim(), email: email.trim() })
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : 'Não foi possível salvar o cliente.')
    } finally {
      setIsSaving(false)
    }
  }

  return (
    <DialogFrame onClose={onClose} title={client ? 'Editar cliente' : 'Novo cliente'}>
      <form className="dialog-form" onSubmit={submit}>
        <label className="field-label" htmlFor="new-client-name">Nome completo</label>
        <input autoFocus id="new-client-name" onChange={(event) => setName(event.target.value)} placeholder="Ex.: Marina Costa" required value={name} />
        <label className="field-label" htmlFor="new-client-email">E-mail</label>
        <input id="new-client-email" onChange={(event) => setEmail(event.target.value)} placeholder="nome@exemplo.com" required type="email" value={email} />
        {error && <p className="error-banner" role="alert">{error}</p>}
        <div className="dialog-actions"><button className="button button-ghost" disabled={isSaving} onClick={onClose} type="button">Cancelar</button><button className="button button-primary" disabled={isSaving} type="submit">{isSaving ? 'Salvando…' : 'Salvar cliente'}</button></div>
      </form>
    </DialogFrame>
  )
}

function ProductDialog({ onSave, onClose }: { onSave: (input: NewProductInput) => Promise<Product>; onClose: () => void }) {
  const [name, setName] = useState('')
  const [price, setPrice] = useState('')
  const [stock, setStock] = useState('1')
  const [error, setError] = useState('')
  const [isSaving, setIsSaving] = useState(false)

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    setError('')
    setIsSaving(true)
    try {
      await onSave({
        name: name.trim(),
        priceCents: Math.round(Number(price) * 100),
        stock: Number(stock),
      })
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : 'Não foi possível salvar o produto.')
    } finally {
      setIsSaving(false)
    }
  }

  return (
    <DialogFrame onClose={onClose} title="Novo produto">
      <form className="dialog-form" onSubmit={submit}>
        <label className="field-label" htmlFor="new-product-name">Nome do produto</label>
        <input autoFocus id="new-product-name" onChange={(event) => setName(event.target.value)} placeholder="Ex.: Suporte para notebook" required value={name} />
        <label className="field-label" htmlFor="new-product-price">Preço (R$)</label>
        <input id="new-product-price" min="0.01" onChange={(event) => setPrice(event.target.value)} required step="0.01" type="number" value={price} />
        <label className="field-label" htmlFor="new-product-stock">Estoque inicial</label>
        <input id="new-product-stock" min="0" onChange={(event) => setStock(event.target.value)} required step="1" type="number" value={stock} />
        {error && <p className="error-banner" role="alert">{error}</p>}
        <div className="dialog-actions"><button className="button button-ghost" disabled={isSaving} onClick={onClose} type="button">Cancelar</button><button className="button button-primary" disabled={isSaving} type="submit">{isSaving ? 'Salvando…' : 'Salvar produto'}</button></div>
      </form>
    </DialogFrame>
  )
}

export function ClientPage({
  clients,
  error,
  isLoading,
  onArchiveClient,
  onCreateClient,
  onReload,
  onRestoreClient,
  onUpdateClient,
}: {
  clients: Client[]
  error: string
  isLoading: boolean
  onArchiveClient: (clientId: string) => Promise<Client>
  onCreateClient: (input: NewClientInput) => Promise<Client>
  onReload: () => void
  onRestoreClient: (clientId: string) => Promise<Client>
  onUpdateClient: (clientId: string, input: NewClientInput) => Promise<Client>
}) {
  const [dialogClient, setDialogClient] = useState<Client | null | undefined>(undefined)
  const [clientToArchive, setClientToArchive] = useState<Client | null>(null)
  const [operationError, setOperationError] = useState('')
  const [busyClientId, setBusyClientId] = useState('')
  const [showArchived, setShowArchived] = useState(false)
  const [search, setSearch] = useState('')
  const activeClients = clients.filter((client) => client.is_active)
  const archivedClients = clients.filter((client) => !client.is_active)
  const currentClients = showArchived ? archivedClients : activeClients
  const filteredClients = currentClients.filter((client) => `${client.name} ${client.email}`.toLocaleLowerCase('pt-BR').includes(search.toLocaleLowerCase('pt-BR')))

  async function saveClient(input: NewClientInput) {
    if (dialogClient) {
      await onUpdateClient(dialogClient.id, input)
    } else {
      await onCreateClient(input)
    }
    setDialogClient(undefined)
  }

  async function archiveSelectedClient() {
    if (!clientToArchive) {
      return
    }

    setBusyClientId(clientToArchive.id)
    setOperationError('')
    try {
      await onArchiveClient(clientToArchive.id)
      setClientToArchive(null)
    } catch (requestError) {
      setOperationError(requestError instanceof Error ? requestError.message : 'Não foi possível arquivar o cliente.')
    } finally {
      setBusyClientId('')
    }
  }

  async function restoreSelectedClient(client: Client) {
    setBusyClientId(client.id)
    setOperationError('')
    try {
      await onRestoreClient(client.id)
    } catch (requestError) {
      setOperationError(requestError instanceof Error ? requestError.message : 'Não foi possível reativar o cliente.')
    } finally {
      setBusyClientId('')
    }
  }

  return (
    <>
      <PageHeading
        eyebrow="CADASTROS"
        title="Clientes"
        description="Gerencie os clientes vinculados aos pedidos."
        action={<button className="button button-primary" onClick={() => setDialogClient(null)} type="button"><span aria-hidden="true">+</span> Novo cliente</button>}
      />
      <section className="content-card catalog-card">
        <div className="catalog-toolbar">
          <div><h2>{showArchived ? 'Clientes arquivados' : 'Clientes ativos'}</h2><span>{filteredClients.length} de {showArchived ? archivedClients.length : activeClients.length}</span></div>
          <div className="table-search"><span aria-hidden="true">⌕</span><input aria-label="Buscar clientes" onChange={(event) => setSearch(event.target.value)} placeholder="Buscar cliente" value={search} /></div>
        </div>
        <div className="client-list-tabs" role="tablist" aria-label="Filtrar clientes">
          <button aria-selected={!showArchived} className={!showArchived ? 'selected' : ''} onClick={() => setShowArchived(false)} role="tab" type="button">Ativos <span>{activeClients.length}</span></button>
          <button aria-selected={showArchived} className={showArchived ? 'selected' : ''} onClick={() => setShowArchived(true)} role="tab" type="button">Arquivados <span>{archivedClients.length}</span></button>
        </div>
        {(error || operationError) && <p className="error-banner" role="alert">{operationError || error}</p>}
        {error && clients.length === 0 && (
          <div className="client-load-error"><button className="button button-light" onClick={onReload} type="button">Tentar novamente</button></div>
        )}
        {isLoading ? (
          <p className="client-loading" role="status">Carregando clientes…</p>
        ) : error && clients.length === 0 ? null : filteredClients.length === 0 ? (
          <EmptyState
            title={showArchived ? 'Nenhum cliente arquivado' : 'Nenhum cliente encontrado'}
            detail={showArchived ? 'Clientes arquivados aparecem aqui e podem ser reativados.' : 'Cadastre um cliente ou altere os termos da busca.'}
          />
        ) : (
          <div className="catalog-table-wrap"><table className="catalog-table">
            <thead><tr><th>Cliente</th><th>E-mail</th><th>Cadastro</th><th>Ações</th></tr></thead>
            <tbody>{filteredClients.map((client) => (
              <tr key={client.id}>
                <td><span className="customer-cell"><span className="order-avatar">{client.name.slice(0, 1)}</span><strong>{client.name}</strong></span></td>
                <td>{client.email}</td>
                <td><span className={`status-chip ${client.is_active ? 'status-neutral' : 'status-waiting'}`}>{client.is_active ? 'Ativo' : 'Arquivado'}</span></td>
                <td><div className="client-row-actions">
                  {client.is_active ? (
                    <>
                      <button className="row-action" onClick={() => setDialogClient(client)} type="button">Editar</button>
                      <button className="row-action archive-action" onClick={() => { setOperationError(''); setClientToArchive(client) }} type="button">Arquivar</button>
                    </>
                  ) : (
                    <button className="row-action" disabled={busyClientId === client.id} onClick={() => void restoreSelectedClient(client)} type="button">
                      {busyClientId === client.id ? 'Reativando…' : 'Reativar'}
                    </button>
                  )}
                </div></td>
              </tr>
            ))}</tbody>
          </table></div>
        )}
      </section>
      {dialogClient !== undefined && (
        <ClientDialog
          client={dialogClient ?? undefined}
          onClose={() => setDialogClient(undefined)}
          onSave={saveClient}
        />
      )}
      {clientToArchive && (
        <DialogFrame onClose={() => setClientToArchive(null)} title="Arquivar cliente">
          <p className="archive-confirm-copy">
            {clientToArchive.name} não poderá ser selecionado em novos pedidos. O histórico e os pedidos existentes serão mantidos.
          </p>
          {operationError && <p className="error-banner" role="alert">{operationError}</p>}
          <div className="dialog-actions">
            <button className="button button-ghost" disabled={busyClientId === clientToArchive.id} onClick={() => setClientToArchive(null)} type="button">Cancelar</button>
            <button className="button button-danger" disabled={busyClientId === clientToArchive.id} onClick={() => void archiveSelectedClient()} type="button">
              {busyClientId === clientToArchive.id ? 'Arquivando…' : 'Arquivar cliente'}
            </button>
          </div>
        </DialogFrame>
      )}
    </>
  )
}

export function ProductPage({
  products,
  onCreateProduct,
  error,
  isLoading,
  onReload,
}: {
  products: Product[]
  onCreateProduct: (input: NewProductInput) => Promise<Product>
  error: string
  isLoading: boolean
  onReload: () => void
}) {
  const [dialogOpen, setDialogOpen] = useState(false)
  const [search, setSearch] = useState('')
  const filteredProducts = products.filter((product) => product.name.toLocaleLowerCase('pt-BR').includes(search.toLocaleLowerCase('pt-BR')))

  return (
    <>
      <PageHeading
        eyebrow="CATÁLOGO"
        title="Produtos"
        description="Mantenha o catálogo e os preços usados nos pedidos."
        action={<button className="button button-primary" onClick={() => setDialogOpen(true)} type="button"><span aria-hidden="true">+</span> Novo produto</button>}
      />
      <section className="content-card catalog-card">
        <div className="catalog-toolbar">
          <div><h2>Todos os produtos</h2><span>{filteredProducts.length} produtos</span></div>
          <div className="table-search"><span aria-hidden="true">⌕</span><input aria-label="Buscar produtos" onChange={(event) => setSearch(event.target.value)} placeholder="Buscar produto" value={search} /></div>
        </div>
        {error && <p className="error-banner" role="alert">{error}</p>}
        {error && products.length === 0 && (
          <div className="client-load-error"><button className="button button-light" onClick={onReload} type="button">Tentar novamente</button></div>
        )}
        {isLoading ? (
          <p className="client-loading" role="status">Carregando produtos…</p>
        ) : error && products.length === 0 ? null : filteredProducts.length === 0 ? (
          <EmptyState title="Nenhum produto encontrado" detail="Cadastre um produto ou altere os termos da busca." />
        ) : (
          <div className="catalog-table-wrap"><table className="catalog-table">
            <thead><tr><th>Produto</th><th>Preço</th><th>Estoque</th><th>Status</th></tr></thead>
            <tbody>{filteredProducts.map((product) => (
              <tr key={product.id}><td><span className="product-cell"><span className="product-thumbnail" aria-hidden="true">▤</span><strong>{product.name}</strong></span></td><td className="table-total">{formatMoney(product.priceCents)}</td><td>{product.stock} un.</td><td><span className={`status-chip ${product.stock > 0 ? 'status-neutral' : 'status-empty'}`}>{product.stock > 0 ? 'Disponível' : 'Sem estoque'}</span></td></tr>
            ))}</tbody>
          </table></div>
        )}
      </section>
      {dialogOpen && (
        <ProductDialog
          onClose={() => setDialogOpen(false)}
          onSave={async (input) => {
            const product = await onCreateProduct(input)
            setDialogOpen(false)
            return product
          }}
        />
      )}
    </>
  )
}

export function ServicePage({ service }: { service: string }) {
  return (
    <>
      <PageHeading eyebrow="OPERAÇÃO" title={service} description={`Acompanhe as atualizações de ${service.toLocaleLowerCase('pt-BR')} quando o serviço estiver conectado.`} />
      <section className="content-card service-placeholder">
        <span className="service-placeholder-icon" aria-hidden="true">↗</span>
        <div><h2>Integração em preparação</h2><p>Esta tela está pronta para receber os eventos de {service.toLocaleLowerCase('pt-BR')}. Nenhum status é exibido até a API confirmar o processamento.</p></div>
        <span className="status-chip status-waiting">Aguardando integração</span>
      </section>
    </>
  )
}

const SHIPMENT_STATUS_LABELS: Record<ShipmentStatus, string> = {
  awaiting_dispatch: 'Aguardando despacho',
  shipped: 'Despachado',
  delivered: 'Entregue',
  cancelled: 'Cancelado',
  failed: 'Falha',
}

function shipmentStatusClass(status: ShipmentStatus): string {
  if (status === 'awaiting_dispatch') return 'status-waiting'
  if (status === 'shipped' || status === 'delivered') return 'status-completed'
  if (status === 'failed') return 'status-empty'
  return 'status-neutral'
}

export function ShipmentPage() {
  const [shipments, setShipments] = useState<Shipment[]>([])
  const [searchInput, setSearchInput] = useState('')
  const [search, setSearch] = useState('')
  const [status, setStatus] = useState<ShipmentStatus | ''>('')
  const [currentPage, setCurrentPage] = useState(1)
  const [lastPage, setLastPage] = useState(1)
  const [total, setTotal] = useState(0)
  const [loadedRequest, setLoadedRequest] = useState('')
  const [error, setError] = useState('')
  const [actionError, setActionError] = useState('')
  const [dispatchingOrderId, setDispatchingOrderId] = useState<string | null>(null)
  const [retry, setRetry] = useState(0)
  const requestKey = JSON.stringify([search, status, currentPage, retry])
  const isLoading = loadedRequest !== requestKey

  useEffect(() => {
    const controller = new AbortController()

    void getShipments(search, status, currentPage, controller.signal)
      .then(async (result) => {
        setShipments(result.data)
        setCurrentPage(result.currentPage)
        setLastPage(result.lastPage)
        setTotal(result.total)
        setError('')

        const legacyShipments = result.data.filter((shipment) => shipment.reference === null)
        if (legacyShipments.length > 0) {
          const orderLookups = await Promise.allSettled(
            legacyShipments.map((shipment) => getOrderById(shipment.orderId, controller.signal)),
          )
          if (controller.signal.aborted) {
            return
          }

          const references = new Map(
            orderLookups.flatMap((lookup) => (
              lookup.status === 'fulfilled' ? [[lookup.value.id, lookup.value.reference] as const] : []
            )),
          )
          setShipments((current) => current.map((shipment) => (
            references.has(shipment.orderId)
              ? { ...shipment, reference: references.get(shipment.orderId) ?? null }
              : shipment
          )))

          if (orderLookups.some((lookup) => lookup.status === 'rejected')) {
            setError('Não foi possível recuperar a referência de um ou mais pedidos antigos.')
          }
        }
      })
      .catch((loadError: unknown) => {
        if (!controller.signal.aborted) {
          setError(loadError instanceof Error ? loadError.message : 'Não foi possível carregar as expedições.')
        }
      })
      .finally(() => {
        if (!controller.signal.aborted) {
          setLoadedRequest(requestKey)
        }
      })

    return () => controller.abort()
  }, [search, status, currentPage, requestKey, retry])

  function submitSearch(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    setCurrentPage(1)
    setSearch(searchInput.trim())
  }

  async function dispatch(orderId: string) {
    setDispatchingOrderId(orderId)
    setActionError('')

    try {
      const nextStatus = await dispatchShipment(orderId)
      setShipments((current) => current.map((shipment) => (
        shipment.orderId === orderId ? { ...shipment, status: nextStatus, updatedAt: new Date().toISOString() } : shipment
      )))
      setRetry((current) => current + 1)
    } catch (dispatchError) {
      setActionError(dispatchError instanceof Error ? dispatchError.message : 'Não foi possível despachar o pedido.')
    } finally {
      setDispatchingOrderId(null)
    }
  }

  return (
    <>
      <PageHeading
        eyebrow="OPERAÇÃO"
        title="Expedição"
        description="Acompanhe os envios e confirme o despacho dos pedidos prontos."
      />
      <section aria-busy={isLoading} aria-label="Lista de expedições" className="content-card shipment-card">
        <div className="shipment-toolbar">
          <div className="shipment-toolbar-title">
            <h2>Envios</h2>
            <span>{total} registros</span>
          </div>
          <form className="shipment-filters" onSubmit={submitSearch}>
            <label className="table-search">
              <span aria-hidden="true">⌕</span>
              <input
                aria-label="Buscar expedição"
                onChange={(event) => setSearchInput(event.target.value)}
                placeholder="Referência ou pedido"
                value={searchInput}
              />
            </label>
            <label>
              <select
                aria-label="Filtrar por status"
                onChange={(event) => {
                  setCurrentPage(1)
                  setStatus(event.target.value as ShipmentStatus | '')
                }}
                value={status}
              >
                <option value="">Todos os status</option>
                {Object.entries(SHIPMENT_STATUS_LABELS).map(([key, label]) => (
                  <option key={key} value={key}>{label}</option>
                ))}
              </select>
            </label>
            <button className="button button-light" type="submit">Buscar</button>
          </form>
        </div>

        {error && (
          <div className="shipment-error" role="alert">
            <span>{error}</span>
            <button className="button button-light" onClick={() => setRetry((current) => current + 1)} type="button">
              Tentar novamente
            </button>
          </div>
        )}
        {actionError && <p className="error-banner shipment-action-error" role="alert">{actionError}</p>}
        {isLoading && shipments.length === 0 && <p className="shipment-loading">Carregando expedições…</p>}
        {!isLoading && !error && shipments.length === 0 && (
          <EmptyState title="Nenhuma expedição encontrada" detail="Ajuste a busca ou o status, ou aguarde a chegada de novos pedidos." />
        )}
        {shipments.length > 0 && (
          <div className="order-table-wrap">
            <table className="catalog-table shipment-table">
              <thead>
                <tr>
                  <th>Pedido</th>
                  <th>Recebido em</th>
                  <th>Status</th>
                  <th>Ação</th>
                </tr>
              </thead>
              <tbody>
                {shipments.map((shipment) => (
                  <tr key={shipment.id}>
                    <td>
                      {shipment.reference ? (
                        <Link className="shipment-order-reference" to={`/pedidos?busca=${encodeURIComponent(shipment.reference)}`}>
                          {shipment.reference}
                        </Link>
                      ) : (
                        <span className="shipment-reference-missing">Referência indisponível</span>
                      )}
                    </td>
                    <td>{formatDateTime(shipment.createdAt)}</td>
                    <td><span className={`status-chip ${shipmentStatusClass(shipment.status)}`}>{SHIPMENT_STATUS_LABELS[shipment.status]}</span></td>
                    <td>
                      {shipment.status === 'awaiting_dispatch' ? (
                        <button
                          className="button button-primary shipment-dispatch-button"
                          disabled={dispatchingOrderId !== null}
                          onClick={() => { void dispatch(shipment.orderId) }}
                          type="button"
                        >
                          {dispatchingOrderId === shipment.orderId ? 'Despachando…' : 'Despachar'}
                        </button>
                      ) : (
                        <span className="shipment-no-action">—</span>
                      )}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
        {!isLoading && lastPage > 1 && (
          <div className="pagination-controls shipment-pagination">
            <button
              className="button button-light"
              disabled={currentPage <= 1}
              onClick={() => setCurrentPage((page) => page - 1)}
              type="button"
            >Anterior</button>
            <span>Página {currentPage} de {lastPage}</span>
            <button
              className="button button-light"
              disabled={currentPage >= lastPage}
              onClick={() => setCurrentPage((page) => page + 1)}
              type="button"
            >Próxima</button>
          </div>
        )}
      </section>
    </>
  )
}

export function NotificationPage({
  notifications,
  unreadCount,
  actionError,
  total,
  currentPage,
  lastPage,
  isLoading,
  error,
  markingNotificationId,
  onMarkRead,
  onPageChange,
  onRetry,
}: {
  notifications: OrderNotification[]
  unreadCount: number
  actionError: string
  total: number
  currentPage: number
  lastPage: number
  isLoading: boolean
  error: string
  markingNotificationId: string | null
  onMarkRead: (notificationId: string) => Promise<void>
  onPageChange: (page: number) => void
  onRetry: () => void
}) {
  return (
    <>
      <PageHeading
        eyebrow="CENTRAL DE AVISOS"
        title="Notificações"
        description="Acompanhe os eventos recentes dos pedidos e marque os avisos já revisados."
      />
      <section aria-label="Lista de notificações" className="content-card notifications-card">
        {actionError && (
          <div className="notifications-state notifications-error" role="alert">
            <p>{actionError}</p>
          </div>
        )}
        <div className="notifications-toolbar">
          <div>
            <h2>Atividade recente</h2>
            <p>{total} {total === 1 ? 'notificação' : 'notificações'}</p>
          </div>
          <div className="notifications-toolbar-actions">
            <span className={`notifications-unread-count${unreadCount > 0 ? ' has-unread' : ''}`}>
              {unreadCount} {unreadCount === 1 ? 'não lida' : 'não lidas'}
            </span>
            <button
              aria-label="Atualizar notificações"
              className="button button-light"
              disabled={isLoading}
              onClick={onRetry}
              type="button"
            >Atualizar</button>
          </div>
        </div>

        {isLoading ? (
          <div className="notifications-state" role="status">Carregando notificações…</div>
        ) : error ? (
          <div className="notifications-state notifications-error" role="alert">
            <p>{error}</p>
            <button className="button button-light" onClick={onRetry} type="button">Tentar novamente</button>
          </div>
        ) : notifications.length === 0 ? (
          <EmptyState
            title="Tudo em dia"
            detail="Quando houver atualizações de pedidos, elas aparecerão aqui."
          />
        ) : (
          <ul className="notification-list">
            {notifications.map((notification) => {
              const isUnread = notification.readAt === null
              const statusLabel = notification.status === 'pending'
                ? 'Aguardando processamento'
                : notification.status === 'cancelled'
                  ? 'Cancelada'
                  : notification.status === 'failed'
                    ? 'Falhou'
                    : notification.status

              return (
                <li className={`notification-item${isUnread ? ' unread' : ''}`} key={notification.id}>
                  <span className={`notification-item-icon ${notification.type}`} aria-hidden="true">
                    {notification.type === 'order_cancelled' ? '×' : '↗'}
                  </span>
                  <div className="notification-item-content">
                    <div className="notification-item-meta">
                      <span className={`status-chip ${notification.status === 'cancelled' ? 'status-neutral' : notification.status === 'failed' ? 'status-empty' : 'status-waiting'}`}>
                        {statusLabel}
                      </span>
                      <time dateTime={notification.createdAt}>{formatDateTime(notification.createdAt)}</time>
                    </div>
                    <h3>{notification.title}</h3>
                    <p>{notification.message}</p>
                    <small>
                      Pedido {notification.orderId.slice(0, 8)}
                      {notification.itemsCount > 0 && ` · ${notification.itemsCount} ${notification.itemsCount === 1 ? 'item' : 'itens'}`}
                    </small>
                  </div>
                  {isUnread ? (
                    <button
                      className="notification-read-button"
                      disabled={markingNotificationId === notification.id}
                      onClick={() => { void onMarkRead(notification.id) }}
                      type="button"
                    >
                      {markingNotificationId === notification.id ? 'Salvando…' : 'Marcar como lida'}
                    </button>
                  ) : (
                    <span className="notification-read-label">Lida</span>
                  )}
                </li>
              )
            })}
          </ul>
        )}

        {!isLoading && !error && lastPage > 1 && (
          <div className="pagination-controls notification-pagination">
            <button
              aria-label="Página anterior"
              className="button button-light"
              disabled={currentPage <= 1}
              onClick={() => onPageChange(currentPage - 1)}
              type="button"
            >Anterior</button>
            <span>Página {currentPage} de {lastPage}</span>
            <button
              aria-label="Próxima página"
              className="button button-light"
              disabled={currentPage >= lastPage}
              onClick={() => onPageChange(currentPage + 1)}
              type="button"
            >Próxima</button>
          </div>
        )}
      </section>
    </>
  )
}
