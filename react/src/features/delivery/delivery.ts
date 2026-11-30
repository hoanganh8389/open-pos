// [2026-11-30 09:55 AM Võ Hoàng] NGHIEM-THU — NT-BH-073: đơn giao trả trước trên máy bán — thông tin giao, dòng phí ship, trạng thái (đóng góp)
//
// Đơn giao = đơn bán lẻ có giao hàng, khách TRẢ TRƯỚC đủ tiền (tiền mặt / QR / nhiều hình thức như đơn thường; máy bán không nợ,
// không COD — COD lập ở BH20). Đơn ghi bán ngay. Phí ship thu khách thành một dòng dịch vụ (mã kế toán khai ở BH17 → bootstrap.delivery).
// Trạng thái giao (Chờ lấy hàng → Đang giao → Đã giao | Không thành) đổi ở màn "Đơn giao"; Không thành → Hoàn hàng không tính hạn trả.
import type { Bootstrap, OrderDraft } from '@/api/types'

export type TabDelivery = { receiver: string; phone: string; address: string; note?: string; fee: number; carrier?: string }
export type BootDelivery = { feeSku: string | null; feeName: string; feeUnit: string; staleDays: number }
export type DeliveryStatus = 'waiting' | 'shipping' | 'delivered' | 'failed'
export type DeliveryFilter = 'open' | 'any' | 'stale' | DeliveryStatus

export const DELIVERY_STATUS_LABEL: Record<DeliveryStatus, string> = { waiting: 'Chờ lấy hàng', shipping: 'Đang giao', delivered: 'Đã giao', failed: 'Không thành' }
/** Bước kế tiếp được bấm trên màn Đơn giao (khớp máy chủ). */
export const DELIVERY_NEXT: Record<DeliveryStatus, readonly DeliveryStatus[]> = { waiting: ['shipping', 'failed'], shipping: ['delivered', 'failed'], delivered: [], failed: [] }
export const SHIP_LINE_ID = 'ship'

/** Cài đặt đơn giao trong bootstrap (máy chủ cũ không có → chỉ giao phí ship 0, N = 5). */
export function bootDelivery(boot: Bootstrap | undefined): BootDelivery {
  const d = (boot as (Bootstrap & { delivery?: Partial<BootDelivery> }) | undefined)?.delivery
  return { feeSku: d?.feeSku ?? null, feeName: d?.feeName ?? 'Phí ship', feeUnit: d?.feeUnit || 'Lần', staleDays: d?.staleDays ?? 5 }
}

const phoneOk = (p: string) => /^0\d{9,10}$/.test(p.replace(/[\s.-]/g, ''))

/** Lý do chưa lưu được thông tin giao (null = được). */
export function deliveryProblem(d: TabDelivery, boot: BootDelivery): string | null {
  if (!d.receiver.trim()) return 'Nhập tên người nhận.'
  if (!phoneOk(d.phone)) return 'SĐT người nhận 10–11 số, bắt đầu bằng 0.'
  if (!d.address.trim()) return 'Nhập địa chỉ giao.'
  if (!Number.isInteger(d.fee) || d.fee < 0) return 'Phí ship là số tiền không âm.'
  if (d.fee > 0 && !boot.feeSku) return 'Kế toán chưa khai mã dịch vụ phí ship (Cài đặt bán hàng BH17) — để phí ship 0 hoặc báo kế toán.'
  return null
}

/** Chuẩn hoá trước khi lưu vào hoá đơn: bỏ khoảng trắng, SĐT chỉ còn số. */
export function cleanDelivery(d: TabDelivery): TabDelivery {
  return {
    receiver: d.receiver.trim(), phone: d.phone.replace(/[\s.-]/g, ''), address: d.address.trim(), fee: Math.round(d.fee),
    ...(d.note?.trim() ? { note: d.note.trim() } : {}), ...(d.carrier?.trim() ? { carrier: d.carrier.trim().toUpperCase() } : {}),
  }
}

/** Phí ship của hoá đơn (0 khi không giao). */
export const deliveryFee = (d: TabDelivery | undefined) => (d ? d.fee : 0)

/**
 * Gắn đơn giao vào đơn gửi máy chủ: thêm `delivery`, dòng dịch vụ phí ship (giá = phí, 1 lần) khi phí > 0, cộng phí vào tổng máy tính.
 * Không có thông tin giao → trả nguyên đơn.
 */
export function withDelivery(draft: OrderDraft, d: TabDelivery | undefined, boot: BootDelivery): OrderDraft {
  if (!d) return draft
  const x = draft as OrderDraft & { lines: Record<string, unknown>[]; clientTotal: number }
  const ship = d.fee > 0 && boot.feeSku
    ? [{ lineId: SHIP_LINE_ID, productId: boot.feeSku, sku: boot.feeSku, unitName: boot.feeUnit, unitQty: 1, clientUnitPrice: d.fee }]
    : []
  return { ...x, lines: [...x.lines, ...ship], clientTotal: x.clientTotal + (ship.length ? d.fee : 0), delivery: d } as unknown as OrderDraft
}

/** Đơn giao trên màn Đơn giao (khuôn máy chủ trả ở GET /pos/deliveries). */
export type DeliveryRow = {
  orderId: string; orderCode: string; branchCode: string; businessDate: string; receiver: string; phone: string; address: string; note: string
  fee: number; carrier: string; trackingNo: string; status: DeliveryStatus; statusName: string; statusAt: string; days: number; stale: boolean
  failReason: string; orderStatus: string; total: number; customerName: string
  log: { at: string; byName: string; from: DeliveryStatus | null; to: DeliveryStatus; note?: string; carrier?: string; trackingNo?: string }[]
}

/** Câu thu tiền của đơn: đơn QR chưa nhận tiền thì chưa giao được. */
export const paidText = (orderStatus: string) => (orderStatus === 'completed' ? 'Đã thu đủ' : orderStatus === 'awaiting_payment' ? 'Chờ tiền QR' : 'Đã huỷ')

/** Lý do chưa bấm được bước `to` (null = được) — báo sớm, máy chủ vẫn kiểm. */
export function stepBlock(row: Pick<DeliveryRow, 'status' | 'orderStatus'>, to: DeliveryStatus, input: { carrier: string; note: string }): string | null {
  if (!DELIVERY_NEXT[row.status].includes(to)) return `Không chuyển được từ "${DELIVERY_STATUS_LABEL[row.status]}" sang "${DELIVERY_STATUS_LABEL[to]}".`
  if (to === 'shipping' && row.orderStatus !== 'completed') return 'Đơn chưa thu đủ tiền — thu đủ rồi mới giao.'
  if (to === 'shipping' && !input.carrier.trim()) return 'Nhập hãng vận chuyển (shop tự giao: SHOP).'
  if (to === 'failed' && !input.note.trim()) return 'Ghi lý do giao không thành.'
  return null
}
