import type { PaymentMethod, ReturnOrder } from '@/api/types'
import type { SheetCell } from '@/shared/excel'
import type { FilterColumn } from '@/shared/table/columnFilter'
import { dateTime } from '@/shared/ui/time'

// Dòng bảng màn Lịch sử hoàn hàng giống POS cũ (pos-return-history.php): STT, Mã hoàn, Đơn gốc, Khách hàng, SĐT, Tổng tiền,
// Số món, Ngày tạo, Lý do; lọc từng cột; chân bảng cộng số phiếu, tổng tiền, số món của các dòng đang lọc. Thêm "Hoàn bằng"
// (hình thức trả tiền khách) vì phiếu của module có, không có thì người đối két phải mở từng phiếu.
// Số món = cộng số lượng các dòng hoàn theo đơn vị trên phiếu (POS cũ item_count).

export type ReturnRow = {
  id: string
  code: string
  orderId: string
  orderCode: string
  customerName: string
  phone: string
  total: number
  items: number
  created: string
  reason: string
  refundMethod: string
  goods: string
  ret: ReturnOrder
}

export function returnRow(r: ReturnOrder, methods: readonly PaymentMethod[]): ReturnRow {
  return {
    id: r.id,
    code: r.code,
    orderId: r.orderId,
    orderCode: r.orderCode,
    customerName: r.customer.id || r.customer.phone ? r.customer.name || r.customer.phone : 'Khách lẻ',
    phone: r.customer.phone ?? '',
    total: r.refundTotal,
    items: r.lines.reduce((s, l) => s + l.qty, 0),
    created: dateTime(r.createdAt),
    reason: r.reason,
    refundMethod: methods.find((m) => m.code === r.refundMethod)?.name ?? r.refundMethod,
    goods: r.lines.map((l) => `${l.qty} ${l.unitName} ${l.name}`).join('; '),
    ret: r,
  }
}

export const RETURN_FILTER_COLUMNS: FilterColumn<ReturnRow>[] = [
  { key: 'code', value: (r) => r.code },
  { key: 'orderCode', value: (r) => r.orderCode },
  { key: 'customer', value: (r) => r.customerName },
  { key: 'phone', value: (r) => r.phone },
  { key: 'total', value: (r) => r.total, kind: 'number' },
  { key: 'items', value: (r) => r.items, kind: 'number' },
  { key: 'created', value: (r) => r.created },
  { key: 'reason', value: (r) => r.reason },
  { key: 'method', value: (r) => r.refundMethod, kind: 'exact' },
]

export function returnSums(rows: readonly ReturnRow[]) {
  return rows.reduce((a, r) => ({ total: a.total + r.total, items: a.items + r.items }), { total: 0, items: 0 })
}

export function returnSheetRows(rows: readonly ReturnRow[]): SheetCell[][] {
  const s = returnSums(rows)
  return [
    ['STT', 'Mã hoàn', 'Đơn gốc', 'Khách hàng', 'SĐT', 'Tổng tiền', 'Số món', 'Ngày tạo', 'Lý do', 'Hoàn bằng', 'Hàng hoàn'],
    ...rows.map((r, i) => [i + 1, r.code, r.orderCode, r.customerName, r.phone, r.total, r.items, r.created, r.reason, r.refundMethod, r.goods]),
    ['', `Tổng ${rows.length} phiếu`, '', '', '', s.total, s.items, '', '', '', ''],
  ]
}
