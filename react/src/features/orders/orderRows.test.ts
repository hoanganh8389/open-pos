import { describe, expect, it } from 'vitest'
import type { Order, PaymentMethod } from '@/api/types'
import { filterByColumns, distinctValues } from '@/shared/table/columnFilter'
import { ORDER_FILTER_COLUMNS, orderRow, orderSheetRows, paymentText, type OrderRow } from './orderRows'

const methods: PaymentMethod[] = [
  { code: 'cash', name: 'Tiền mặt', kind: 'cash', accountingCode: 'TM' },
  { code: 'qr', name: 'QR VTB CT', kind: 'qr', accountingCode: 'QR' },
  { code: 'credit', name: 'Ghi (thu sau)', kind: 'credit', accountingCode: 'CONGNO' },
]
const sources = [
  { code: 'counter', name: 'Tại quầy' },
  { code: 'shopee', name: 'Shopee' },
]

const base: Order = {
  id: 'o1',
  code: '26001BT10000',
  status: 'completed',
  businessDate: '2026-11-16',
  createdAt: new Date(2026, 10, 16, 9, 5).toISOString(),
  customer: { id: 'kh-1', name: 'Nguyễn Thị Hoà', phone: '0909123456' },
  lines: [
    { lineId: 'l1', productId: '1', sku: 'A', unitName: 'Lon', unitQty: 2, clientUnitPrice: 100000, name: 'Sữa A', unitRatio: 1, unitPrice: 100000, taxRate: 8, amount: 185185, taxAmount: 14815, promoDiscount: 0, promotions: [] },
    { lineId: 'l2', productId: '2', sku: 'B', unitName: 'Hộp', unitQty: 1, clientUnitPrice: 50000, name: 'Sữa B', unitRatio: 1, unitPrice: 50000, taxRate: 8, amount: 46296, taxAmount: 3704, promoDiscount: 0, promotions: [] },
  ],
  subtotal: 231481,
  taxTotal: 18519,
  total: 250000,
  payment: { mode: 'cash', cashGiven: 300000 },
  flags: { oversold: false, promoMismatch: false },
  promotions: [],
  mirror: { status: 'done' },
}
const row = (o: Partial<Order>) => orderRow({ ...base, ...o }, { methods, sources })

describe('dòng bảng Đơn hàng như POS cũ', () => {
  it('tiền mặt: thu đủ, nợ 0; số món = tổng số lượng; ngày tạo dd/mm/yyyy hh:mm; nguồn trống = nguồn đầu (tại quầy)', () => {
    const r = row({})
    expect(r).toMatchObject({ payment: 'Tiền mặt', paid: 250000, debt: 0, items: 3, created: '16/11/2026 09:05', source: 'Tại quầy', customerName: 'Nguyễn Thị Hoà' })
    expect(row({ saleSource: 'shopee' }).source).toBe('Shopee')
    // NT-BH-031: kênh đã ngừng không còn trong bootstrap — đơn cũ vẫn hiện tên kênh lúc bán.
    expect(row({ saleSource: 'HOTLINE', saleSourceName: 'Hotline' }).source).toBe('Hotline')
  })

  it('Ghi (thu sau) = nợ cả đơn; chia tiền ghép tên "Tiền mặt + Ghi (thu sau)", phần ghi là nợ; QR chờ báo có chưa thu; đơn huỷ 0', () => {
    expect(row({ payment: { mode: 'credit' } })).toMatchObject({ paid: 0, debt: 250000, payment: 'Ghi (thu sau)' })
    const split = row({ payment: { mode: 'split', parts: [{ method: 'cash', amount: 100000 }, { method: 'credit', amount: 150000 }] } })
    expect(split).toMatchObject({ payment: 'Tiền mặt + Ghi (thu sau)', paid: 100000, debt: 150000 })
    const qr = row({ status: 'awaiting_payment', payment: { mode: 'qr' }, qr: { amount: 250000, status: 'waiting', expiresAt: '' } as Order['qr'] })
    expect(qr).toMatchObject({ paid: 0, debt: 250000 })
    expect(row({ status: 'cancelled' })).toMatchObject({ paid: 0, debt: 0 })
  })

  it('khách lẻ: tên "Khách lẻ", SĐT trống (không có nút Bán tiếp)', () => {
    expect(row({ customer: { id: '', name: '', phone: '' } })).toMatchObject({ customerName: 'Khách lẻ', phone: '' })
  })

  // [2026-12-08 08:28 PM Võ Hoàng] NGHIEM-THU — NT-BH-105 (Ớt Chuông mục 11): cột Nhân viên = thu ngân lập đơn (đóng góp)
  it('Nhân viên: tên thu ngân máy chủ trả; đơn cũ không có thì trống; lọc được, có trong Excel', () => {
    expect(row({ cashier: 'Nguyễn Thu Ngân', cashierId: 'user:7' }).staff).toBe('Nguyễn Thu Ngân')
    expect(row({}).staff).toBe('')
    const rows = [row({ cashier: 'Nguyễn Thu Ngân' }), row({ id: 'o2', cashier: 'Lê Bán' })]
    expect(filterByColumns(rows, ORDER_FILTER_COLUMNS, { staff: 'thu ngan' }).map((r) => r.id)).toEqual(['o1'])
    expect(orderSheetRows(rows)[2]![10]).toBe('Lê Bán')
  })

  it('xuất Excel: tiêu đề + từng dòng + dòng tổng', () => {
    const sheet = orderSheetRows([row({}), row({ id: 'o2', payment: { mode: 'credit' } })])
    expect(sheet[0]).toEqual(['STT', 'Mã đơn', 'Khách hàng', 'SĐT', 'Thanh toán', 'Tổng tiền', 'Đã thu', 'Nợ', 'Số món', 'Ngày tạo', 'Nhân viên', 'Nguồn bán'])
    expect(sheet[2]![0]).toBe(2)
    expect(sheet[3]).toEqual(['', 'Tổng 2 đơn', '', '', '', 500000, 250000, 250000, 6, '', '', ''])
  })
})

describe('lọc theo cột', () => {
  const rows: OrderRow[] = [
    row({}),
    row({ id: 'o2', code: '26001BT10001', customer: { id: 'kh-2', name: 'Trần Văn Đức', phone: '0912000111' }, total: 1500000, payment: { mode: 'qr' } }),
    row({ id: 'o3', code: '26001BT10002', customer: { id: '', name: '', phone: '' } }),
  ]
  const ids = (f: Record<string, string>) => filterByColumns(rows, ORDER_FILTER_COLUMNS, f).map((r) => r.id)

  it('chữ bỏ dấu, không phân biệt hoa thường; mọi ô cùng khớp; ô trống không lọc', () => {
    expect(ids({})).toEqual(['o1', 'o2', 'o3'])
    expect(ids({ customer: 'hoa' })).toEqual(['o1'])
    expect(ids({ customer: 'DUC' })).toEqual(['o2'])
    expect(ids({ customer: 'khach le' })).toEqual(['o3'])
    expect(ids({ code: '1000', phone: '0912000' })).toEqual(['o2'])
    expect(ids({ customer: '  ' })).toEqual(['o1', 'o2', 'o3'])
  })

  it('số chỉ so chữ số ("1.500.000" khớp 1500000); thanh toán khớp đúng giá trị ô chọn', () => {
    expect(ids({ total: '1.500.000' })).toEqual(['o2'])
    expect(ids({ total: 'abc' })).toEqual([])
    expect(ids({ payment: 'QR VTB CT' })).toEqual(['o2'])
    expect(ids({ payment: 'QR' })).toEqual([])
    expect(distinctValues(rows, (r) => r.payment)).toEqual(['QR VTB CT', 'Tiền mặt'])
  })
})

// Rà thao tác 25/11: payment.mode là loại (cash, qr), danh mục hình thức có mã khác (TM, CK) → hiện tên, không hiện mã thô.
describe('paymentText theo loại', () => {
  const methods = [{ code: 'TM', name: 'Tiền mặt', kind: 'cash' }, { code: 'CK', name: 'Chuyển khoản', kind: 'qr' }] as unknown as Parameters<typeof paymentText>[1]
  it('mode cash / qr → tên hình thức cùng loại; loại không có trong danh mục → nhãn sẵn', () => {
    expect(paymentText({ payment: { mode: 'cash', cashGiven: 1 } } as unknown as Parameters<typeof paymentText>[0], methods)).toBe('Tiền mặt')
    expect(paymentText({ payment: { mode: 'qr' } } as unknown as Parameters<typeof paymentText>[0], methods)).toBe('Chuyển khoản')
    expect(paymentText({ payment: { mode: 'credit' } } as unknown as Parameters<typeof paymentText>[0], methods)).toBe('Ghi nợ')
    expect(paymentText({ payment: { mode: 'split', parts: [{ method: 'doi_tru', amount: 1 }] } } as unknown as Parameters<typeof paymentText>[0], methods)).toBe('Đối trừ (đổi hàng)')
  })
})

// [2026-12-10 Võ Hoàng] NT-BH-108 (chốt 10/12 mục 5): Đã thu / Nợ của đơn ghi nợ đọc nợ còn lại máy chủ trả, không suy từ hình thức
describe('đơn ghi nợ (NT-BH-108)', () => {
  it('bán 250k trả 90k nợ 160k: đã thu 90k, nợ 160k; thu nợ 100k → đã thu 190k, nợ 60k', () => {
    expect(row({ payment: { mode: 'cash', cashGiven: 90000, debt: 160000 }, debt: { amount: 160000, collected: 0, remaining: 160000 } })).toMatchObject({ paid: 90000, debt: 160000 })
    expect(row({ payment: { mode: 'cash', cashGiven: 90000, debt: 160000 }, debt: { amount: 160000, collected: 100000, remaining: 60000 } })).toMatchObject({ paid: 190000, debt: 60000 })
  })
})
