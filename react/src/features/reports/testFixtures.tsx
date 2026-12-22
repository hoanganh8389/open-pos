import type { ReactNode } from 'react'
import { render } from '@testing-library/react'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { MemoryRouter } from 'react-router-dom'
import type { Order, OrderLine, ReturnOrder } from '@/api/types'
import { db } from '@/mocks/db'

// 🧪 Đơn / phiếu hoàn mẫu cho test các báo cáo bán hàng (ghi thẳng vào kho giả của MSW — API giả 5 báo cáo ở
// mocks/handlers/group-b/reports.ts gom từ kho này như máy chủ). Mã hàng lấy từ danh mục giả: 100021001 (nhóm 184, Lon, thuế 8%),
// 100031001 (nhóm 185, Lon, thuế 8%); cây nhóm giả: "Ngành 1xx (giả)" là cha của "Nhóm 184", "Nhóm 185".

export const SKU_A = '100021001'
export const SKU_B = '100031001'
export const GROUP_PARENT = 'Ngành 1xx (giả)'
export const GROUP_A = `${GROUP_PARENT} / Nhóm 184`
export const GROUP_B = `${GROUP_PARENT} / Nhóm 185`

type LineSeed = { sku: string; name?: string; qty: number; price: number; unit?: string; ratio?: number; discount?: number; taxRate?: number }

export function line(id: string, s: LineSeed): OrderLine {
  const rate = s.taxRate ?? 8
  const gross = s.price * s.qty - (s.discount ?? 0)
  const amount = Math.round(gross / (1 + rate / 100))
  return {
    lineId: id, productId: s.sku, sku: s.sku, name: s.name ?? `Hàng ${s.sku}`, unitName: s.unit ?? 'Lon', unitQty: s.qty, clientUnitPrice: s.price,
    unitRatio: s.ratio ?? 1, unitPrice: s.price, taxRate: rate, amount, taxAmount: gross - amount, promoDiscount: s.discount ?? 0, promotions: [],
  }
}

export function order(id: string, o: { code: string; date: string; lines: OrderLine[]; payment?: Order['payment']; customer?: Partial<Order['customer']>; saleSourceName?: string; createdAt?: string }): Order {
  const total = o.lines.reduce((s, l) => s + l.amount + l.taxAmount, 0)
  const taxTotal = o.lines.reduce((s, l) => s + l.taxAmount, 0)
  return {
    id, code: o.code, status: 'completed', businessDate: o.date, createdAt: o.createdAt ?? `${o.date}T02:00:00.000Z`,
    customer: { id: '', name: '', phone: '', ...o.customer }, lines: o.lines, subtotal: total - taxTotal, taxTotal, total,
    payment: o.payment ?? { mode: 'cash', cashGiven: total }, flags: { oversold: false, promoMismatch: false }, promotions: [], mirror: { status: 'done' },
    saleSourceName: o.saleSourceName ?? 'Gần shop',
  }
}

export function ret(id: string, r: { code: string; date: string; orderId: string; orderCode: string; lines: { lineId: string; sku: string; qty: number; refund: number }[] }): ReturnOrder {
  const refundTotal = r.lines.reduce((s, l) => s + l.refund, 0)
  return {
    id, code: r.code, orderId: r.orderId, orderCode: r.orderCode, createdAt: `${r.date}T03:00:00.000Z`, businessDate: r.date,
    customer: { id: '', name: '', phone: '' },
    lines: r.lines.map((l) => ({ ...l, name: `Hàng ${l.sku}`, unitName: 'Lon', unitRatio: 1, isGift: false })),
    refundTotal, refundMethod: 'cash', reason: 'Khách đổi ý', flags: { promoReview: false, loyaltyReview: false }, warnings: [],
  }
}

/**
 * Thu danh mục giả (~7.600 mã, ~577 nhóm) về các mã test dùng: cây nhóm còn 3 nút (Ngành 1xx → Nhóm 184, Nhóm 185).
 * Cột trái "Danh mục" vẽ mỗi nhóm một ô chọn; để nguyên danh mục thì mỗi lần render / tìm ô chọn theo tên phải duyệt ~600 phần tử,
 * cả bộ test chạy song song có lúc chạm mốc 5 giây. Kết quả các báo cáo không đổi vì đơn mẫu chỉ có các mã này.
 */
export function trimCatalog(skus: readonly string[] = [SKU_A, SKU_B]) {
  const keep = new Set(skus)
  db.products = db.products.filter((p) => keep.has(p.sku))
  db.productsBySku = new Map(db.products.map((p) => [p.sku, p]))
}

export function seed(orders: Order[], returns: ReturnOrder[] = []) {
  for (const o of orders) db.orders.set(o.id, o)
  for (const r of returns) db.returns.set(r.id, r)
}

export function renderPage(node: ReactNode, path = '/') {
  return render(
    <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
      <MemoryRouter initialEntries={[path]}>{node}</MemoryRouter>
    </QueryClientProvider>,
  )
}
