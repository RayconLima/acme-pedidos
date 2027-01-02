export interface Client {
  id: string
  name: string
  email: string
  is_active: boolean
  created_at: string
}

export interface Product {
  id: string
  name: string
  priceCents: number
  stock: number
}

export interface OrderItem {
  productId: string
  productName: string
  quantity: number
  unitPriceCents: number
}

export interface Order {
  id: string
  reference: string
  clientId: string | null
  clientName: string
  createdAt: string
  items: OrderItem[]
  status: string
}

export interface OrderNotification {
  id: string
  orderId: string
  type: 'order_created' | 'order_cancelled'
  title: string
  message: string
  status: string
  itemsCount: number
  readAt: string | null
  createdAt: string
}

export interface NotificationPage {
  data: OrderNotification[]
  currentPage: number
  lastPage: number
  total: number
  unreadCount: number
}

export type NewClientInput = Pick<Client, 'name' | 'email'>
export type NewProductInput = Omit<Product, 'id'>
export interface NewOrderInput {
  clientId: string
  items: OrderItem[]
}
