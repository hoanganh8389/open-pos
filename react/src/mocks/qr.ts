import type { ErrorCode } from '@tgs/pos-core'
import type { Order, QrNotify } from '@/api/types'
import { localBusinessDate } from '@/features/checkout/checkout'
import { QR_TTL_MS, availableQty, db, releaseReservations } from './db'

// 🧪 Phía module `pos` của đơn chờ QR chuyển khoản (docs 10 Q2 = B; pos.yaml OrderQr, /qr/renew, /payments/qr/notify).
// - Tạo đơn có phần QR: giữ tồn 5 phút (đề xuất QRa, người dùng duyệt 05/11), không trừ hẳn.
// - Hết hạn: nhả tồn, qr.status = expired, đơn VẪN chờ (không tự huỷ): thu ngân còn bấm "Đã thanh toán" trong ngày
//   (QRb) hoặc tạo mã mới; không thì huỷ tay.
// - WP báo có (ngân hàng / bấm tay) → hoàn tất đơn, trừ tồn.

export type QrFail = { error: ErrorCode | 'NOT_FOUND'; message: string; details?: unknown }

export function qrPartOf(payment: Order['payment']): number {
  if (payment.mode === 'qr') return -1 // cả đơn
  if (payment.mode !== 'split') return 0
  return payment.parts.filter((p) => p.method === 'qr').reduce((s, p) => s + p.amount, 0)
}

/** Giữ tồn cho đơn chờ QR, hạn mới tính từ bây giờ. */
export function holdQr(order: Order, qty: [string, number][], now = Date.now()): void {
  releaseReservations(order.id)
  db.qrQty.set(order.id, qty)
  const expiresAt = new Date(now + QR_TTL_MS).toISOString()
  const timer = setTimeout(() => expireQr(order.id), QR_TTL_MS)
  for (const [sku, n] of qty) db.reservations.push({ orderId: order.id, sku, qty: n, timer })
  order.qr = { ...order.qr!, status: 'waiting', expiresAt }
}

export function expireQr(orderId: string): void {
  releaseReservations(orderId)
  const order = db.orders.get(orderId)
  if (order?.status === 'awaiting_payment' && order.qr?.status === 'waiting') order.qr.status = 'expired'
}

function shortages(qty: [string, number][]) {
  return qty.filter(([sku, n]) => n > availableQty(sku)).map(([sku]) => ({ sku, available: availableQty(sku) }))
}

function sameDayOrFail(order: Order): QrFail | null {
  return order.businessDate === localBusinessDate()
    ? null
    : { error: 'QR_EXPIRED', message: 'Mã QR đã hết hạn từ ngày bán trước. Huỷ đơn này và bán lại đơn mới.' }
}

/** Nút "Tạo mã mới": dời hạn giữ tồn (hoặc giữ lại nếu đã nhả). */
export function renewQr(order: Order): QrFail | Order {
  if (order.status !== 'awaiting_payment' || !order.qr) return { error: 'CONFLICT', message: 'Đơn không còn chờ chuyển khoản' }
  const day = sameDayOrFail(order)
  if (day) return day
  const qty = db.qrQty.get(order.id) ?? []
  if (order.qr.status === 'expired') {
    const short = shortages(qty)
    if (short.length) return { error: 'OUT_OF_STOCK', message: 'Không còn đủ hàng để giữ lại cho đơn', details: short }
  }
  holdQr(order, qty)
  return order
}

/** Cổng WP báo đã nhận tiền. Gọi lại cùng paymentRef cho đơn đã xong → trả đơn. */
export function settleQr(n: QrNotify): QrFail | Order {
  const order = db.orders.get(n.orderId)
  if (!order?.qr) return { error: 'NOT_FOUND', message: 'Không có đơn chờ QR này' }
  if (order.status === 'completed' && order.qr.paymentRef === n.paymentRef) return order
  if (order.status !== 'awaiting_payment') {
    return { error: 'CONFLICT', message: `Đơn ${order.code} ${order.status === 'cancelled' ? 'đã huỷ' : 'đã hoàn tất'}: tiền nhận được phải xử lý tay`, details: { status: order.status } }
  }
  if (n.amount !== order.qr.amount) {
    return { error: 'PAYMENT_MISMATCH', message: `Số tiền nhận ${n.amount} khác phần QR của đơn ${order.qr.amount}`, details: { expected: order.qr.amount, received: n.amount } }
  }
  const qty = db.qrQty.get(order.id) ?? []
  if (order.qr.status === 'expired') {
    // Ngân hàng đã báo có: khách đã trả tiền, luôn nhận (thiếu tồn → gắn cờ). Bấm tay: chỉ trong ngày và còn đủ hàng.
    if (n.manual) {
      const day = sameDayOrFail(order)
      if (day) return day
      const short = shortages(qty)
      if (short.length) return { error: 'OUT_OF_STOCK', message: 'Không còn đủ hàng để chốt đơn', details: short }
    } else if (shortages(qty).length) {
      order.flags.oversold = true
    }
  }
  releaseReservations(order.id)
  for (const [sku, q] of qty) db.stock.set(sku, (db.stock.get(sku) ?? 0) - q)
  db.qrQty.delete(order.id)
  order.status = 'completed'
  order.qr = { ...order.qr, status: 'paid', paidAt: n.paidAt, paymentRef: n.paymentRef, ...(n.manual ? { manual: n.manual } : {}) }
  return order
}
