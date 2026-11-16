import { describe, expect, it } from 'vitest'
import type { Dashboard, PaymentMethod } from '@/api/types'
import { filterByColumns } from '@/shared/table/columnFilter'
import { PRODUCT_FILTER_COLUMNS, hourLabel, hours24, paymentRows, peakHour, productRows, productSheetRows, salesRows } from './overview'

const methods: PaymentMethod[] = [
  { code: 'cash', name: 'Tiền mặt', kind: 'cash', accountingCode: 'TM' },
  { code: 'qr', name: 'QR VTB CT', kind: 'qr', accountingCode: 'QR' },
  { code: 'ghi', name: 'Ghi (thu sau)', kind: 'credit', accountingCode: 'CONGNO' },
]
const d: Dashboard = {
  from: '2026-11-16',
  to: '2026-11-16',
  orderCount: 4,
  total: 1000000,
  taxTotal: 74000,
  promoDiscount: 0,
  returnCount: 1,
  returnTotal: 100000,
  net: 900000,
  byPayment: [
    { method: 'cash', name: 'Tiền mặt', amount: 600000 },
    { method: 'qr', name: 'QR VTB CT', amount: 300000 },
    { method: 'ghi', name: 'Ghi (thu sau)', amount: 100000 },
  ],
  bySaleSource: [],
  byPromotion: [],
  topProducts: [
    { sku: 'BIO400', name: 'Biomil 400g', qty: 3, total: 975000 },
    { sku: 'KUN', name: 'Sữa Kun', qty: 2, total: 25000 },
  ],
  byHour: [
    { hour: 9, orders: 2, total: 400000 },
    { hour: 15, orders: 2, total: 600000 },
  ],
}

describe('Thống kê bán hàng như POS cũ', () => {
  it('kết quả bán hàng: tổng bán − hàng trả = tổng doanh thu', () => {
    expect(salesRows(d).map((r) => [r.label, r.value])).toEqual([
      ['Tổng tiền bán hàng', 1000000],
      ['Trừ hàng trả lại (1 phiếu)', 100000],
      ['Tổng doanh thu', 900000],
    ])
  })

  it('tiền thanh toán: ghi nợ không cộng vào tiền thực nhận; trừ tiền trả khách', () => {
    const rows = paymentRows(d, methods)
    expect(rows.map((r) => r.label)).toEqual(['Tiền mặt đã thu', 'QR VTB CT đã thu', 'Ghi (thu sau) (chưa thu)', 'Trừ tiền đã trả khách', 'Tiền thực nhận'])
    expect(rows.at(-1)!.value).toBe(800000)
  })

  it('biểu đồ giờ: đủ 24 cột; giờ cao điểm nhiều đơn nhất, hoà thì nhiều tiền hơn; không đơn → null', () => {
    const bars = hours24(d.byHour)
    expect(bars).toHaveLength(24)
    expect(bars[0]).toEqual({ hour: 0, orders: 0, total: 0 })
    expect(peakHour(bars)?.hour).toBe(15)
    expect(peakHour(hours24([]))).toBeNull()
    expect(hourLabel(9)).toBe('09:00–10:00')
  })

  it('thống kê sản phẩm: lọc cột, Excel có dòng tổng', () => {
    const rows = productRows(d)
    expect(filterByColumns(rows, PRODUCT_FILTER_COLUMNS, { name: 'kun' }).map((r) => r.sku)).toEqual(['KUN'])
    expect(productSheetRows(rows).at(-1)).toEqual(['', 'Tổng 2 mặt hàng', '', 5, 1000000])
  })
})
