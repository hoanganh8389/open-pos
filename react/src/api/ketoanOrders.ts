// [2026-12-07 05:30 PM Võ Hoàng] NGHIEM-THU — phiếu BH10 Bán lẻ kế toán lập hiện ở màn Đơn hàng: chỉ xem, không cộng chân bảng (đóng góp)
import type { Order, WpKetoanOrder } from './types'
import { wpRest } from './wpRest'

// Phiếu bán kế toán lập (BH10 Bán lẻ, đã duyệt) của shop: REST website tgs-pos/v1/ketoan-orders đọc bản sao cầu nối ghi ở local_ledger
// (TGS_POS_Ketoan_Orders_Rest). Máy bán gộp vào danh sách Đơn hàng với nguồn "Kế toán":
//   - không vào ca, sổ ca, két, báo cáo (các số đó ở module pos của kế toán, không biết phiếu này); chân bảng không cộng;
//   - chỉ xem (không in lại, hoá đơn, hoàn, huỷ, sang bill Z) — trả hàng làm ở kế toán (BH11); "Bán tiếp" vẫn dùng khi có SĐT.
// Website / cầu nối / kế toán tắt hoặc lỗi → không có dòng kế toán, không báo lỗi (máy bán vẫn bán, màn vẫn hiện đơn máy bán).

/** Mã nguồn bán của dòng kế toán (ô lọc Nguồn bán, Order.saleSource). */
export const KETOAN_SOURCE = 'ke-toan'
export const KETOAN_SOURCE_NAME = 'Kế toán'

export const isKetoanOrder = (o: Pick<Order, 'saleSource'>): boolean => o.saleSource === KETOAN_SOURCE

/** Phiếu kế toán → khuôn đơn của máy bán (hàm thuần). Phần chưa thu (phiếu ghi nợ ở kế toán) là một phần "credit". */
export function ketoanToOrder(k: WpKetoanOrder): Order {
  const parts = k.payments.filter((p) => p.amount > 0).map((p) => ({ method: p.method, amount: p.amount }))
  const unpaid = Math.max(0, k.total - k.paid)
  if (unpaid > 0) parts.push({ method: 'credit', amount: unpaid })
  return {
    id: k.id,
    code: k.code,
    status: 'completed',
    businessDate: k.businessDate,
    createdAt: k.createdAt,
    customer: { id: '', name: k.customer.name, phone: k.customer.phone },
    lines: k.lines.map((l) => ({
      lineId: l.lineId, productId: l.productId, sku: l.sku, name: l.name, unitName: l.unitName, unitQty: l.unitQty, unitRatio: l.unitRatio,
      clientUnitPrice: l.unitPrice, unitPrice: l.unitPrice, taxRate: l.taxRate, amount: l.amount, taxAmount: l.taxAmount,
      promoDiscount: 0, promotions: [], ...(l.isGift ? { isGift: true } : {}),
    })),
    subtotal: k.subtotal,
    taxTotal: k.taxTotal,
    total: k.total,
    payment: parts.length ? { mode: 'split', parts } : { mode: 'cash', cashGiven: 0 },
    flags: { oversold: false, promoMismatch: false },
    saleSource: KETOAN_SOURCE,
    saleSourceName: k.sourceName || KETOAN_SOURCE_NAME,
    promotions: [],
    mirror: { status: 'done' },
  }
}

export type OrderListFilter = { status?: string; saleSource?: string }

/** Lọc Nguồn bán / trạng thái có lấy phiếu kế toán không (phiếu kế toán luôn Hoàn tất). */
export function wantsKetoan(f: OrderListFilter): boolean {
  if (f.status && f.status !== 'completed') return false
  return !f.saleSource || f.saleSource === KETOAN_SOURCE
}

/** Lọc chỉ "Kế toán" thì không hỏi module pos. */
export const wantsPos = (f: OrderListFilter): boolean => f.saleSource !== KETOAN_SOURCE

/** Gộp đơn máy bán + phiếu kế toán theo lọc, mới nhất trước (hàm thuần). */
export function mergeOrders(pos: readonly Order[], ketoan: readonly Order[], f: OrderListFilter): Order[] {
  const a = wantsPos(f) ? [...pos] : []
  const b = wantsKetoan(f) ? [...ketoan] : []
  if (!b.length) return a
  return [...a, ...b].sort((x, y) => (x.createdAt < y.createdAt ? 1 : x.createdAt > y.createdAt ? -1 : 0))
}

/** Phiếu kế toán của shop trong khoảng ngày; lỗi gì cũng trả [] (không chặn màn Đơn hàng). */
export async function fetchKetoanOrders(q: { from?: string; to?: string }, signal?: AbortSignal): Promise<Order[]> {
  try {
    const rows = await wpRest<WpKetoanOrder[]>('/ketoan-orders', { query: { from: q.from, to: q.to }, signal })
    return Array.isArray(rows) ? rows.map(ketoanToOrder) : []
  } catch (e) {
    if (e instanceof DOMException && e.name === 'AbortError') throw e
    return []
  }
}
