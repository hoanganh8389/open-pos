import type { RequestHandler } from 'msw'
import { catalogHandlers } from './group-a/catalog'
import { authHandlers } from './group-b/auth'
import { backofficeHandlers } from './group-b/backoffice'
import { bootstrapHandlers } from './group-b/bootstrap'
import { customerHandlers } from './group-b/customers'
import { orderHandlers } from './group-b/orders'
import { qrGatewayHandlers } from './group-b/qrGateway'
import { einvoiceHandlers } from './group-b/einvoice'

// Nhóm endpoint giả. Chế độ hybrid: nhóm nào có tên trong VITE_API_REAL thì không giả,
// request đi thẳng API thật (docs 13 §1, §5).
const groups = {
  catalog: catalogHandlers,
  auth: authHandlers,
  bootstrap: bootstrapHandlers,
  customers: customerHandlers,
  orders: orderHandlers,
  backoffice: backofficeHandlers,
  /** Cổng QR của WP (không phải module pos): chạy WP thật thì để `qrGateway` trong VITE_API_REAL. */
  qrGateway: qrGatewayHandlers,
  /** Hoá đơn điện tử: tra phiếu ở tgs_pos + AJAX của plugin Viettel (WP), invoice-buyer (PG). */
  einvoice: einvoiceHandlers,
} satisfies Record<string, RequestHandler[]>

export type HandlerGroup = keyof typeof groups

export function handlersExcept(real: readonly string[] = []): RequestHandler[] {
  return Object.entries(groups)
    .filter(([name]) => !real.includes(name))
    .flatMap(([, handlers]) => handlers)
}

export const handlers = handlersExcept()
