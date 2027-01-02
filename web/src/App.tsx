import { useEffect, useRef, useState, type FormEvent } from 'react'
import {
  BrowserRouter,
  Navigate,
  NavLink,
  Outlet,
  Route,
  Routes,
  useLocation,
  useNavigate,
} from 'react-router-dom'
import {
  ClientPage,
  DashboardPage,
  NewOrderPage,
  NotificationPage,
  OrdersPage,
  ProductPage,
  ServicePage,
  type NewClientInput,
  type NewOrderInput,
  type NewProductInput,
} from './pages'
import {
  archiveClient as archiveClientRequest,
  createClient as createClientRequest,
  createOrder as createOrderRequest,
  createProduct as createProductRequest,
  getClients,
  getNotifications,
  getOrders,
  getProducts,
  markNotificationAsRead as markNotificationAsReadRequest,
  restoreClient as restoreClientRequest,
  updateClient as updateClientRequest,
} from './api'
import type { Client, Order, OrderNotification, Product } from './types'
import './App.css'

const NAVIGATION = [
  { label: 'Visão geral', path: '/visao-geral', icon: 'overview' },
  { label: 'Pedidos', path: '/pedidos', icon: 'orders' },
  { label: 'Clientes', path: '/clientes', icon: 'clients' },
  { label: 'Produtos', path: '/produtos', icon: 'products' },
] as const

const OPERATIONS = [
  { label: 'Expedição', path: '/expedicao', icon: 'shipping' },
  { label: 'Notificações', path: '/notificacoes', icon: 'notifications' },
] as const

const PAGE_TITLES: Record<string, string> = {
  '/visao-geral': 'Visão geral',
  '/pedidos': 'Pedidos',
  '/pedidos/novo': 'Novo pedido',
  '/clientes': 'Clientes',
  '/produtos': 'Produtos',
  '/expedicao': 'Expedição',
  '/notificacoes': 'Notificações',
}

function NavigationIcon({ name }: { name: string }) {
  const paths: Record<string, string> = {
    overview: 'M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3zM14 14h7v7h-7z',
    orders: 'M6 3h12l3 3v15H3V3h3zm0 0v4h12V3M7 12h10M7 16h7',
    clients: 'M16 20v-1.5a4.5 4.5 0 0 0-4.5-4.5h-3A4.5 4.5 0 0 0 4 18.5V20m6-9a4 4 0 1 0 0-8 4 4 0 0 0 0 8zm6-6h5m-2.5-2.5v5',
    products: 'M4 7h16v14H4zM2 3h20v4H2zm6 8h8m-8 4h5',
    shipping: 'M3 6h11v12H3zM14 10h4l3 3v5h-7zM7 18a2 2 0 1 0 4 0m5 0a2 2 0 1 0 4 0',
    notifications: 'M18 9a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9m-8 12h4',
  }

  return (
    <svg aria-hidden="true" viewBox="0 0 24 24" fill="none">
      <path d={paths[name]} stroke="currentColor" strokeWidth="1.7" strokeLinecap="round" strokeLinejoin="round" />
    </svg>
  )
}

function AppShell({
  orderCount,
  clientsLoading,
  clientsError,
  onRetryClients,
  productsLoading,
  productsError,
  onRetryProducts,
  ordersLoading,
  ordersError,
  onRetryOrders,
  notificationUnreadCount,
  notifications,
  notificationsLoading,
  notificationsError,
  markingNotificationId,
  onOpenNotifications,
  onRetryNotifications,
  onMarkNotificationRead,
}: {
  orderCount: number
  clientsLoading: boolean
  clientsError: string
  onRetryClients: () => void
  productsLoading: boolean
  productsError: string
  onRetryProducts: () => void
  ordersLoading: boolean
  ordersError: string
  onRetryOrders: () => void
  notificationUnreadCount: number
  notifications: OrderNotification[]
  notificationsLoading: boolean
  notificationsError: string
  markingNotificationId: string | null
  onOpenNotifications: () => void
  onRetryNotifications: () => void
  onMarkNotificationRead: (notificationId: string) => Promise<void>
}) {
  const location = useLocation()
  const navigate = useNavigate()
  const [search, setSearch] = useState('')
  const [notificationsOpen, setNotificationsOpen] = useState(false)
  const notificationMenuRef = useRef<HTMLDivElement>(null)
  const notificationButtonRef = useRef<HTMLButtonElement>(null)
  const pageTitle = PAGE_TITLES[location.pathname] ?? 'Acme Pedidos'

  useEffect(() => {
    if (!notificationsOpen) {
      return
    }

    function closeOnOutsideClick(event: PointerEvent) {
      if (event.target instanceof Node && !notificationMenuRef.current?.contains(event.target)) {
        setNotificationsOpen(false)
      }
    }

    function closeOnEscape(event: KeyboardEvent) {
      if (event.key === 'Escape') {
        setNotificationsOpen(false)
        notificationButtonRef.current?.focus()
      }
    }

    document.addEventListener('pointerdown', closeOnOutsideClick)
    document.addEventListener('keydown', closeOnEscape)

    return () => {
      document.removeEventListener('pointerdown', closeOnOutsideClick)
      document.removeEventListener('keydown', closeOnEscape)
    }
  }, [notificationsOpen])

  function handleSearch(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    navigate(`/pedidos?busca=${encodeURIComponent(search.trim())}`)
  }

  function toggleNotifications() {
    const shouldOpen = !notificationsOpen
    setNotificationsOpen(shouldOpen)
    if (shouldOpen) {
      onOpenNotifications()
    }
  }

  return (
    <div className="app-shell">
      <aside className="sidebar">
        <NavLink className="brand" to="/visao-geral" aria-label="Acme Pedidos, visão geral">
          <span className="brand-mark">A</span>
          <span className="brand-name">acme<span>/pedidos</span></span>
        </NavLink>

        <div className="workspace-switcher">
          <span className="workspace-avatar">A</span>
          <span><strong>Acme Store</strong><small>Operação</small></span>
          <span className="switcher-chevron" aria-hidden="true">⌄</span>
        </div>

        <nav className="side-navigation" aria-label="Navegação principal">
          <p className="nav-caption">WORKSPACE</p>
          {NAVIGATION.map((item) => (
            <NavLink
              className={({ isActive }) => `nav-link${isActive ? ' active' : ''}`}
              aria-label={item.label}
              key={item.path}
              to={item.path}
            >
              <NavigationIcon name={item.icon} />
              <span>{item.label}</span>
              {item.path === '/pedidos' && <span className="nav-count">{orderCount}</span>}
            </NavLink>
          ))}
          <p className="nav-caption operations-caption">OPERAÇÃO</p>
          {OPERATIONS.map((item) => (
            <NavLink
              className={({ isActive }) => `nav-link${isActive ? ' active' : ''}`}
              aria-label={item.label}
              key={item.path}
              to={item.path}
            >
              <NavigationIcon name={item.icon} />
              <span>{item.label}</span>
            </NavLink>
          ))}
        </nav>

        <section className="service-status" aria-label="Integrações dos serviços">
          <p className="nav-caption">SERVIÇOS</p>
          {['Estoque', 'Expedição', 'Faturamento', 'Notificações'].map((service) => (
            <div className="service-status-row" key={service}>
              <span className="service-status-dot" />
              <span>{service}</span>
              <small>API</small>
            </div>
          ))}
          <p className="service-status-note">Status disponíveis nos pedidos</p>
        </section>

        <div className="sidebar-bottom">
          <span className="help-mark">?</span>
          <span><strong>Precisa de ajuda?</strong><small>Consulte a documentação</small></span>
        </div>
      </aside>

      <div className="main-column">
        <header className="topbar">
          <div className="breadcrumb">
            <span>Acme Store</span><span className="breadcrumb-separator">/</span><strong>{pageTitle}</strong>
          </div>
          <div className="topbar-actions">
            <form className="global-search" role="search" onSubmit={handleSearch}>
              <span aria-hidden="true" className="search-icon">⌕</span>
              <input
                aria-label="Buscar pedidos"
                onChange={(event) => setSearch(event.target.value)}
                placeholder="Buscar pedido..."
                value={search}
              />
              <kbd>⌘ K</kbd>
            </form>
            <NavLink className="topbar-create-button" to="/pedidos/novo">
              <span aria-hidden="true">+</span> Novo pedido
            </NavLink>
            <div className="notification-menu" ref={notificationMenuRef}>
              <button
                aria-label={`Notificações${notificationUnreadCount > 0
                  ? `, ${notificationUnreadCount} ${notificationUnreadCount === 1 ? 'não lida' : 'não lidas'}`
                  : ''}`}
                aria-expanded={notificationsOpen}
                aria-haspopup="dialog"
                aria-controls="notification-dropdown"
                className={`notification-button${notificationsOpen || location.pathname === '/notificacoes' ? ' active' : ''}`}
                onClick={toggleNotifications}
                ref={notificationButtonRef}
                type="button"
              >
                <NavigationIcon name="notifications" />
                {notificationUnreadCount > 0 && <span aria-hidden="true">{notificationUnreadCount > 99 ? '99+' : notificationUnreadCount}</span>}
              </button>
              {notificationsOpen && (
                <section
                  aria-label="Notificações recentes"
                  className="notification-dropdown"
                  id="notification-dropdown"
                  role="dialog"
                >
                  <div className="notification-dropdown-heading">
                    <div>
                      <h2>Notificações</h2>
                      <p>{notificationUnreadCount} {notificationUnreadCount === 1 ? 'não lida' : 'não lidas'}</p>
                    </div>
                    <NavLink onClick={() => setNotificationsOpen(false)} to="/notificacoes">Ver todas</NavLink>
                  </div>
                  {notificationsLoading ? (
                    <p className="notification-dropdown-state" role="status">Carregando notificações…</p>
                  ) : notificationsError ? (
                    <div className="notification-dropdown-state" role="alert">
                      <p>{notificationsError}</p>
                      <button onClick={onRetryNotifications} type="button">Tentar novamente</button>
                    </div>
                  ) : notifications.length === 0 ? (
                    <p className="notification-dropdown-state">Nenhuma notificação por enquanto.</p>
                  ) : (
                    <ul className="notification-dropdown-list">
                      {notifications.slice(0, 5).map((notification) => (
                        <li className={notification.readAt === null ? 'unread' : ''} key={notification.id}>
                          <div>
                            <strong>{notification.title}</strong>
                            <p>{notification.message}</p>
                            <small>Pedido {notification.orderId.slice(0, 8)}</small>
                          </div>
                          {notification.readAt === null && (
                            <button
                              aria-label={`Marcar ${notification.title.toLocaleLowerCase('pt-BR')} como lida`}
                              disabled={markingNotificationId === notification.id}
                              onClick={() => { void onMarkNotificationRead(notification.id) }}
                              type="button"
                            >
                              {markingNotificationId === notification.id ? '…' : 'Lida'}
                            </button>
                          )}
                        </li>
                      ))}
                    </ul>
                  )}
                </section>
              )}
            </div>
            <button className="profile-button" type="button" aria-label="Perfil de demonstração">
              <span className="profile-avatar">MC</span>
              <span className="profile-copy"><strong>Marina Costa</strong><small>Administradora</small></span>
              <span aria-hidden="true" className="profile-chevron">⌄</span>
            </button>
          </div>
        </header>

        <main className="page-content">
          <div className="preview-notice" role="note">
            <span className="preview-notice-icon" aria-hidden="true">i</span>
            <p>
              <strong>{clientsLoading ? 'Carregando clientes.' : clientsError ? 'Cadastro de clientes indisponível.' : 'Clientes conectados à API.'}</strong>{' '}
              <strong>{productsLoading ? 'Carregando produtos.' : productsError ? 'Catálogo indisponível.' : 'Produtos conectados à API.'}</strong>{' '}
              <strong>{ordersLoading ? 'Carregando pedidos.' : ordersError ? 'Pedidos indisponíveis.' : 'Pedidos persistidos via API.'}</strong>{' '}
              A timeline só avança após confirmação dos serviços.
            </p>
          </div>
          {clientsError && location.pathname !== '/clientes' && (
            <div className="client-load-error" role="alert">
              <span>{clientsError}</span>
              <button className="button button-light" onClick={onRetryClients} type="button">Tentar novamente</button>
            </div>
          )}
          {productsError && location.pathname !== '/produtos' && (
            <div className="client-load-error" role="alert">
              <span>{productsError}</span>
              <button className="button button-light" onClick={onRetryProducts} type="button">Tentar novamente</button>
            </div>
          )}
          {ordersError && location.pathname !== '/pedidos' && (
            <div className="client-load-error" role="alert">
              <span>{ordersError}</span>
              <button className="button button-light" onClick={onRetryOrders} type="button">Tentar novamente</button>
            </div>
          )}
          <Outlet />
        </main>
      </div>
    </div>
  )
}

function AppRoutes() {
  const location = useLocation()
  const [clients, setClients] = useState<Client[]>([])
  const [clientsLoading, setClientsLoading] = useState(true)
  const [clientsError, setClientsError] = useState('')
  const [clientsRetry, setClientsRetry] = useState(0)
  const [products, setProducts] = useState<Product[]>([])
  const [productsLoading, setProductsLoading] = useState(true)
  const [productsError, setProductsError] = useState('')
  const [productsRetry, setProductsRetry] = useState(0)
  const [orders, setOrders] = useState<Order[]>([])
  const [ordersError, setOrdersError] = useState('')
  const [ordersRetry, setOrdersRetry] = useState(0)
  const [ordersLoadedRequest, setOrdersLoadedRequest] = useState('')
  const [notifications, setNotifications] = useState<OrderNotification[]>([])
  const [notificationsError, setNotificationsError] = useState('')
  const [notificationActionError, setNotificationActionError] = useState('')
  const [notificationsRetry, setNotificationsRetry] = useState(0)
  const [notificationsLoadedRequest, setNotificationsLoadedRequest] = useState('')
  const [notificationPage, setNotificationPage] = useState(1)
  const [notificationTotal, setNotificationTotal] = useState(0)
  const [notificationLastPage, setNotificationLastPage] = useState(1)
  const [notificationUnreadCount, setNotificationUnreadCount] = useState(0)
  const [markingNotificationId, setMarkingNotificationId] = useState<string | null>(null)
  const [orderTotal, setOrderTotal] = useState(0)
  const [allOrderTotal, setAllOrderTotal] = useState(0)
  const [orderLastPage, setOrderLastPage] = useState(1)
  const orderSearch = new URLSearchParams(location.search).get('busca') ?? ''
  const requestedPage = Number(new URLSearchParams(location.search).get('page') ?? '1')
  const orderPage = Number.isInteger(requestedPage) && requestedPage > 0 ? requestedPage : 1
  const ordersRequestKey = JSON.stringify([orderSearch, orderPage, ordersRetry])
  const ordersLoading = ordersLoadedRequest !== ordersRequestKey
  const notificationsRequestKey = JSON.stringify([notificationPage, notificationsRetry])
  const notificationsLoading = notificationsLoadedRequest !== notificationsRequestKey

  useEffect(() => {
    const controller = new AbortController()

    void getClients(true, controller.signal)
      .then(setClients)
      .catch((error: unknown) => {
        if (!controller.signal.aborted) {
          setClientsError(error instanceof Error ? error.message : 'Não foi possível carregar os clientes.')
        }
      })
      .finally(() => {
        if (!controller.signal.aborted) {
          setClientsLoading(false)
        }
      })

    return () => controller.abort()
  }, [clientsRetry])

  useEffect(() => {
    const controller = new AbortController()

    void getProducts(controller.signal)
      .then(setProducts)
      .catch((error: unknown) => {
        if (!controller.signal.aborted) {
          setProductsError(error instanceof Error ? error.message : 'Não foi possível carregar os produtos.')
        }
      })
      .finally(() => {
        if (!controller.signal.aborted) {
          setProductsLoading(false)
        }
      })

    return () => controller.abort()
  }, [productsRetry])

  useEffect(() => {
    const controller = new AbortController()

    void getOrders(orderSearch, orderPage, controller.signal)
      .then((result) => {
        setOrders(result.data)
        setOrderTotal(result.total)
        if (!orderSearch) {
          setAllOrderTotal(result.total)
        }
        setOrderLastPage(result.lastPage)
        setOrdersError('')
      })
      .catch((error: unknown) => {
        if (!controller.signal.aborted) {
          setOrdersError(error instanceof Error ? error.message : 'Não foi possível carregar os pedidos.')
        }
      })
      .finally(() => {
        if (!controller.signal.aborted) {
          setOrdersLoadedRequest(ordersRequestKey)
        }
      })

    return () => controller.abort()
  }, [orderSearch, orderPage, ordersRequestKey, ordersRetry])

  useEffect(() => {
    const controller = new AbortController()

    void getNotifications(notificationPage, controller.signal)
      .then((result) => {
        setNotifications(result.data)
        setNotificationTotal(result.total)
        setNotificationLastPage(result.lastPage)
        setNotificationUnreadCount(result.unreadCount)
        setNotificationsError('')
        setNotificationActionError('')
      })
      .catch((error: unknown) => {
        if (!controller.signal.aborted) {
          setNotificationsError(error instanceof Error ? error.message : 'Não foi possível carregar as notificações.')
        }
      })
      .finally(() => {
        if (!controller.signal.aborted) {
          setNotificationsLoadedRequest(notificationsRequestKey)
        }
      })

    return () => controller.abort()
  }, [location.pathname, notificationPage, notificationsRequestKey, notificationsRetry])

  function retryClients() {
    setClientsLoading(true)
    setClientsError('')
    setClientsRetry((current) => current + 1)
  }

  function retryProducts() {
    setProductsLoading(true)
    setProductsError('')
    setProductsRetry((current) => current + 1)
  }

  function retryOrders() {
    setOrdersError('')
    setOrdersRetry((current) => current + 1)
  }

  function retryNotifications() {
    setNotificationsError('')
    setNotificationsRetry((current) => current + 1)
  }

  async function markNotificationRead(notificationId: string) {
    setMarkingNotificationId(notificationId)
    setNotificationActionError('')

    try {
      const updated = await markNotificationAsReadRequest(notificationId)
      const wasUnread = notifications.some((notification) => notification.id === notificationId && notification.readAt === null)

      setNotifications((current) => current.map((notification) => (
        notification.id === updated.id ? updated : notification
      )))
      setNotificationActionError('')

      if (wasUnread) {
        setNotificationUnreadCount((current) => Math.max(0, current - 1))
      }
    } catch (error) {
      setNotificationActionError(error instanceof Error ? error.message : 'Não foi possível atualizar a notificação.')
    } finally {
      setMarkingNotificationId(null)
    }
  }

  async function createClient(input: NewClientInput): Promise<Client> {
    const client = await createClientRequest(input)
    setClients((current) => [...current, client].sort((left, right) => left.name.localeCompare(right.name, 'pt-BR')))
    return client
  }

  async function updateClient(clientId: string, input: NewClientInput): Promise<Client> {
    const client = await updateClientRequest(clientId, input)
    setClients((current) => current.map((entry) => entry.id === client.id ? client : entry)
      .sort((left, right) => left.name.localeCompare(right.name, 'pt-BR')))
    return client
  }

  async function archiveClient(clientId: string): Promise<Client> {
    const client = await archiveClientRequest(clientId)
    setClients((current) => current.map((entry) => entry.id === client.id ? client : entry))
    return client
  }

  async function restoreClient(clientId: string): Promise<Client> {
    const client = await restoreClientRequest(clientId)
    setClients((current) => current.map((entry) => entry.id === client.id ? client : entry)
      .sort((left, right) => left.name.localeCompare(right.name, 'pt-BR')))
    return client
  }

  async function createProduct(input: NewProductInput): Promise<Product> {
    const product = await createProductRequest(input)
    setProducts((current) => [...current, product].sort((left, right) => left.name.localeCompare(right.name, 'pt-BR')))
    return product
  }

  async function createOrder(input: NewOrderInput): Promise<Order> {
    const order = await createOrderRequest(input)
    setOrders((current) => [order, ...current].slice(0, 20))
    if (!orderSearch) {
      setOrderTotal((current) => current + 1)
    }
    setAllOrderTotal((current) => current + 1)
    return order
  }

  return (
    <Routes>
      <Route
        element={
          <AppShell
            clientsError={clientsError}
            clientsLoading={clientsLoading}
            onRetryClients={retryClients}
            onRetryProducts={retryProducts}
            onRetryOrders={retryOrders}
            orderCount={allOrderTotal}
            ordersError={ordersError}
            ordersLoading={ordersLoading}
            notificationUnreadCount={notificationUnreadCount}
            notifications={notifications}
            notificationsLoading={notificationsLoading}
            notificationsError={notificationsError}
            markingNotificationId={markingNotificationId}
            onOpenNotifications={retryNotifications}
            onRetryNotifications={retryNotifications}
            onMarkNotificationRead={markNotificationRead}
            productsError={productsError}
            productsLoading={productsLoading}
          />
        }
      >
        <Route index element={<Navigate replace to="/visao-geral" />} />
        <Route
          element={
            <DashboardPage
              clients={clients.filter((client) => client.is_active)}
              orderCount={allOrderTotal}
              orders={orders}
              products={products}
            />
          }
          path="/visao-geral"
        />
        <Route
          element={
            <OrdersPage
              key={orderSearch}
              clients={clients}
              currentPage={orderPage}
              error={ordersError}
              isLoading={ordersLoading}
              lastPage={orderLastPage}
              onRetry={retryOrders}
              orders={orders}
              total={orderTotal}
            />
          }
          path="/pedidos"
        />
        <Route
          element={
            <NewOrderPage
              clients={clients.filter((client) => client.is_active)}
              onCreateClient={createClient}
              onCreateOrder={createOrder}
              onCreateProduct={createProduct}
              onRetryProducts={retryProducts}
              productsError={productsError}
              productsLoading={productsLoading}
              products={products}
            />
          }
          path="/pedidos/novo"
        />
        <Route
          element={
            <ClientPage
              clients={clients}
              error={clientsError}
              isLoading={clientsLoading}
              onArchiveClient={archiveClient}
              onCreateClient={createClient}
              onReload={retryClients}
              onRestoreClient={restoreClient}
              onUpdateClient={updateClient}
            />
          }
          path="/clientes"
        />
        <Route
          element={
            <ProductPage
              error={productsError}
              isLoading={productsLoading}
              onCreateProduct={createProduct}
              onReload={retryProducts}
              products={products}
            />
          }
          path="/produtos"
        />
        <Route element={<ServicePage service="Expedição" />} path="/expedicao" />
        <Route
          element={
            <NotificationPage
              currentPage={notificationPage}
              error={notificationsError}
              actionError={notificationActionError}
              isLoading={notificationsLoading}
              lastPage={notificationLastPage}
              markingNotificationId={markingNotificationId}
              notifications={notifications}
              onMarkRead={markNotificationRead}
              onPageChange={setNotificationPage}
              onRetry={retryNotifications}
              total={notificationTotal}
              unreadCount={notificationUnreadCount}
            />
          }
          path="/notificacoes"
        />
        <Route element={<Navigate replace to="/visao-geral" />} path="*" />
      </Route>
    </Routes>
  )
}

function App() {
  return (
    <BrowserRouter>
      <AppRoutes />
    </BrowserRouter>
  )
}

export default App
