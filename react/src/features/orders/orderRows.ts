import type { CodeName, Order, PaymentMethod } from '@/api/types'
import { isKetoanOrder } from '@/api/ketoanOrders'
import type { FilterColumn } from '@/shared/table/columnFilter'
import type { SheetCell } from '@/shared/excel'
import { dateTime } from '@/shared/ui/time'

// Dòng bảng màn Đơn hàng giống POS cũ (pos-orders.php): STT, Mã đơn, Khách hàng, SĐT, Thanh toán, Tổng tiền, Đã thu, Nợ,
// Số món, Ngày tạo, Nhân viên, Nguồn bán. Module pos của kế toán không trả "đã thu / nợ" riêng nên tính từ hình thức thanh toán của đơn:
// Ghi (thu sau) = chưa thu; phần QR còn chờ báo có = chưa thu; đơn huỷ = 0. Cột "Ghi chú" của POS cũ bỏ: đơn không có ghi chú.

export type OrderRow = {
  id: string
  code: string
  hasZ: boolean
  customerName: string
  phone: string
  payment: string
  total: number
  paid: number
  debt: number
  items: number
  created: string
  /** [2026-12-08 08:28 PM Võ Hoàng] NGHIEM-THU — NT-BH-105 (Ớt Chuông mục 11): thu ngân lập đơn; phiếu kế toán / đơn cũ trống (đóng góp) */
  staff: string
  source: string
  /** [2026-12-07 05:30 PM Võ Hoàng] Phiếu BH10 kế toán lập: chỉ xem, không cộng chân bảng / Excel (đóng góp) */
  ketoan: boolean
  order: Order
}

type Ctx = { methods: readonly PaymentMethod[]; sources: readonly CodeName[] }

/** Nhãn của loại thanh toán khi danh mục hình thức không có dòng cùng loại. */
const MODE_LABEL: Record<string, string> = { cash: 'Tiền mặt', qr: 'Quét mã QR', card: 'Quẹt thẻ', transfer: 'Chuyển khoản', credit: 'Ghi nợ', voucher: 'Voucher', doi_tru: 'Đối trừ (đổi hàng)' }

// [2026-11-28 09:15 PM Võ Hoàng] Dùng chung cho hộp xem lại đơn (trước đây hiện "cash" thay "Tiền mặt" — thử giao diện 28/11) (đóng góp)
/** Tên hình thức thanh toán: `payment.mode` là loại (cash, qr…), `parts[].method` là mã (TM, CK…) — tra theo mã, rồi theo loại, rồi nhãn sẵn. */
export function methodLabel(code: string, methods: readonly PaymentMethod[]): string {
  return methods.find((m) => m.code === code)?.name ?? methods.find((m) => m.kind === code)?.name ?? MODE_LABEL[code] ?? code
}

export function paymentText(o: Order, methods: readonly PaymentMethod[]): string {
  const name = (code: string) => methodLabel(code, methods)
  const p = o.payment
  if (p.mode === 'split') return p.parts.map((x) => name(x.method)).join(' + ')
  return name(p.mode)
}

export function paidAmount(o: Order, methods: readonly PaymentMethod[]): number {
  if (o.status === 'cancelled') return 0
  const p = o.payment
  const isCredit = (code: string) => code === 'credit' || methods.find((m) => m.code === code)?.kind === 'credit'
  let unpaid = 0
  if (p.mode === 'credit') unpaid = o.total
  else if (p.mode === 'split') unpaid = p.parts.filter((x) => isCredit(x.method)).reduce((s, x) => s + x.amount, 0)
  if (o.status === 'awaiting_payment') unpaid += o.qr && o.qr.status !== 'paid' ? o.qr.amount : p.mode === 'qr' ? o.total : 0
  // [2026-12-10 Võ Hoàng] NT-BH-108 (chốt 10/12 mục 5): đơn ghi nợ — máy chủ trả nợ còn lại của đơn (nợ lúc bán − thu nợ tại quầy đã đối trừ).
  if (o.debt) unpaid += o.debt.remaining ?? o.debt.amount
  return Math.max(0, o.total - unpaid)
}

export function orderRow(o: Order, { methods, sources }: Ctx): OrderRow {
  const paid = paidAmount(o, methods)
  return {
    id: o.id,
    code: o.code,
    hasZ: !!o.zBill,
    customerName: o.customer.id || o.customer.phone ? o.customer.name || o.customer.phone : 'Khách lẻ',
    phone: o.customer.phone ?? '',
    payment: paymentText(o, methods),
    total: o.total,
    paid,
    debt: o.status === 'cancelled' ? 0 : o.total - paid,
    items: o.lines.reduce((s, l) => s + l.unitQty, 0),
    created: dateTime(o.createdAt),
    staff: o.cashier ?? '',
    // NT-BH-031: tên kênh lúc bán (kênh đã ngừng không còn trong bootstrap).
    source: o.saleSourceName ?? sources.find((s) => s.code === o.saleSource)?.name ?? sources[0]?.name ?? '',
    ketoan: isKetoanOrder(o),
    order: o,
  }
}

export const ORDER_FILTER_COLUMNS: FilterColumn<OrderRow>[] = [
  { key: 'code', value: (r) => r.code },
  { key: 'customer', value: (r) => r.customerName },
  { key: 'phone', value: (r) => r.phone },
  { key: 'payment', value: (r) => r.payment, kind: 'exact' },
  { key: 'total', value: (r) => r.total, kind: 'number' },
  { key: 'items', value: (r) => r.items, kind: 'number' },
  { key: 'created', value: (r) => r.created },
  { key: 'staff', value: (r) => r.staff },
  { key: 'source', value: (r) => r.source },
]

/**
 * Cộng chân bảng: chỉ đơn máy bán. Phiếu kế toán lập (nguồn "Kế toán") không cộng vào Tổng tiền / Đã thu / Nợ / Số món — nhân viên đọc
 * chân bảng là tiền quầy đã thu (chốt 07/12/2026); `orders` = số đơn được cộng, `ketoan` = số phiếu kế toán đang hiện.
 */
export function orderSums(rows: readonly OrderRow[]) {
  return rows.reduce(
    (a, r) => (r.ketoan
      ? { ...a, ketoan: a.ketoan + 1 }
      : { ...a, orders: a.orders + 1, total: a.total + r.total, paid: a.paid + r.paid, debt: a.debt + r.debt, items: a.items + r.items }),
    { orders: 0, ketoan: 0, total: 0, paid: 0, debt: 0, items: 0 },
  )
}

/** Chữ đếm ở chân bảng / dòng tổng Excel. */
export function sumsLabel(s: ReturnType<typeof orderSums>): string {
  return s.ketoan ? `${s.orders} đơn · ${s.ketoan} phiếu kế toán (không cộng)` : `${s.orders} đơn`
}

export function orderSheetRows(rows: readonly OrderRow[]): SheetCell[][] {
  const s = orderSums(rows)
  return [
    ['STT', 'Mã đơn', 'Khách hàng', 'SĐT', 'Thanh toán', 'Tổng tiền', 'Đã thu', 'Nợ', 'Số món', 'Ngày tạo', 'Nhân viên', 'Nguồn bán'],
    ...rows.map((r, i) => [i + 1, r.code, r.customerName, r.phone, r.payment, r.total, r.paid, r.debt, r.items, r.created, r.staff, r.source]),
    ['', `Tổng ${sumsLabel(s)}`, '', '', '', s.total, s.paid, s.debt, s.items, '', '', ''],
  ]
}

/** Thao tác ở hộp chi tiết đơn: phiếu kế toán chỉ xem (không in lại, hoá đơn, QR, hoàn, sang bill Z). */
export function orderActions(o: Order) {
  const kt = isKetoanOrder(o)
  return {
    viewOnly: kt,
    print: !kt,
    qr: !kt && o.status === 'awaiting_payment' && !!o.qr,
    einvoice: !kt,
    returnOrder: !kt && o.status === 'completed',
    moveToZ: !kt && o.status === 'completed',
  }
}
