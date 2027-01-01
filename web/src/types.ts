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

export type NewClientInput = Pick<Client, 'name' | 'email'>
export type NewProductInput = Omit<Product, 'id'>
export interface NewOrderInput {
  clientId: string
  items: OrderItem[]
}
