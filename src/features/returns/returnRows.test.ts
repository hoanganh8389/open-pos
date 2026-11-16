import { describe, expect, it } from 'vitest'
import type { PaymentMethod, ReturnOrder } from '@/api/types'
import { filterByColumns } from '@/shared/table/columnFilter'
import { RETURN_FILTER_COLUMNS, returnRow, returnSheetRows, returnSums } from './returnRows'

const methods: PaymentMethod[] = [{ code: 'cash', name: 'Tiền mặt', kind: 'cash', accountingCode: 'TM' }]

const base: ReturnOrder = {
  id: 'r1',
  code: '26001HT00001',
  orderId: 'o1',
  orderCode: '26001BT10000',
  createdAt: new Date(2026, 10, 16, 14, 30).toISOString(),
  businessDate: '2026-11-16',
  customer: { id: 'kh-1', name: 'Nguyễn Thị Hoà', phone: '0909123456' },
  lines: [
    { lineId: 'l1', sku: 'A', name: 'Sữa A', unitName: 'Lon', unitRatio: 1, qty: 2, isGift: false, refund: 200000 },
    { lineId: 'l2', sku: 'B', name: 'Sữa B', unitName: 'Hộp', unitRatio: 1, qty: 1, isGift: false, refund: 50000 },
  ],
  refundTotal: 250000,
  refundMethod: 'cash',
  reason: 'Móp hộp',
  flags: { promoReview: false, loyaltyReview: false },
  warnings: [],
}
const walkIn = returnRow(
  { ...base, id: 'r2', code: '26001HT00002', customer: { id: '', name: '', phone: '' }, lines: [base.lines[0]!], refundTotal: 100000, reason: 'Hết hạn' },
  methods,
)
const rows = [returnRow(base, methods), walkIn]

describe('dòng bảng Lịch sử hoàn hàng như POS cũ', () => {
  it('khách, SĐT, tổng tiền, số món = tổng số lượng hoàn, ngày tạo, hoàn bằng tên hình thức; không khách = Khách lẻ', () => {
    expect(rows[0]).toMatchObject({
      customerName: 'Nguyễn Thị Hoà',
      phone: '0909123456',
      total: 250000,
      items: 3,
      created: '16/11/2026 14:30',
      refundMethod: 'Tiền mặt',
      goods: '2 Lon Sữa A; 1 Hộp Sữa B',
    })
    expect(walkIn).toMatchObject({ customerName: 'Khách lẻ', phone: '', items: 2 })
  })

  it('lọc cột: SĐT, lý do bỏ dấu, tiền theo chữ số, đơn gốc + khách', () => {
    expect(filterByColumns(rows, RETURN_FILTER_COLUMNS, { phone: '0909' }).map((r) => r.id)).toEqual(['r1'])
    expect(filterByColumns(rows, RETURN_FILTER_COLUMNS, { reason: 'het han' }).map((r) => r.id)).toEqual(['r2'])
    expect(filterByColumns(rows, RETURN_FILTER_COLUMNS, { total: '250.000' }).map((r) => r.id)).toEqual(['r1'])
    expect(filterByColumns(rows, RETURN_FILTER_COLUMNS, { orderCode: 'bt10000', customer: 'khach le' }).map((r) => r.id)).toEqual(['r2'])
    expect(filterByColumns(rows, RETURN_FILTER_COLUMNS, { method: 'Tiền' })).toHaveLength(0)
  })

  it('chân bảng và Excel cộng đúng các dòng đang lọc', () => {
    expect(returnSums(rows)).toEqual({ total: 350000, items: 5 })
    const sheet = returnSheetRows([walkIn])
    expect(sheet[0]![1]).toBe('Mã hoàn')
    expect(sheet[1]).toEqual([1, '26001HT00002', '26001BT10000', 'Khách lẻ', '', 100000, 2, walkIn.created, 'Hết hạn', 'Tiền mặt', '2 Lon Sữa A'])
    expect(sheet.at(-1)).toEqual(['', 'Tổng 1 phiếu', '', '', '', 100000, 2, '', '', '', ''])
  })
})
