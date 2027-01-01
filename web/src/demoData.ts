import type { Client, Order, Product } from './types'

export const DEMO_CLIENTS: Client[] = [
  { id: '9f67a0f3-76fc-46b7-a47d-21b7346ee103', name: 'Maria Silva', email: 'maria@example.com', is_active: true, created_at: '2026-12-01T12:00:00.000Z' },
  { id: '9f67a0f3-76fc-46b7-a47d-21b7346ee101', name: 'André Oliveira', email: 'andre@example.com', is_active: true, created_at: '2026-12-02T12:00:00.000Z' },
  { id: '9f67a0f3-76fc-46b7-a47d-21b7346ee102', name: 'Luiza Santos', email: 'luiza@example.com', is_active: true, created_at: '2026-12-03T12:00:00.000Z' },
]

export const DEMO_PRODUCTS: Product[] = [
  { id: 'product-keyboard', name: 'Teclado mecânico', priceCents: 28990, stock: 18 },
  { id: 'product-headphones', name: 'Fone sem fio', priceCents: 41990, stock: 12 },
  { id: 'product-mouse', name: 'Mouse ergonômico', priceCents: 17990, stock: 32 },
]

export const DEMO_ORDERS: Order[] = [
  {
    id: 'order-demo-1048',
    reference: 'AC-1048',
    clientId: '9f67a0f3-76fc-46b7-a47d-21b7346ee103',
    clientName: 'Maria Silva',
    createdAt: '2026-12-26T13:20:00.000Z',
    items: [{ productId: 'product-keyboard', productName: 'Teclado mecânico', quantity: 1, unitPriceCents: 28990 }],
    status: 'CREATED',
  },
  {
    id: 'order-demo-1047',
    reference: 'AC-1047',
    clientId: '9f67a0f3-76fc-46b7-a47d-21b7346ee101',
    clientName: 'André Oliveira',
    createdAt: '2026-12-26T11:05:00.000Z',
    items: [
      { productId: 'product-headphones', productName: 'Fone sem fio', quantity: 1, unitPriceCents: 41990 },
      { productId: 'product-mouse', productName: 'Mouse ergonômico', quantity: 2, unitPriceCents: 17990 },
    ],
    status: 'CREATED',
  },
  {
    id: 'order-demo-1046',
    reference: 'AC-1046',
    clientId: '9f67a0f3-76fc-46b7-a47d-21b7346ee102',
    clientName: 'Luiza Santos',
    createdAt: '2026-12-25T17:40:00.000Z',
    items: [{ productId: 'product-mouse', productName: 'Mouse ergonômico', quantity: 1, unitPriceCents: 17990 }],
    status: 'CREATED',
  },
]
