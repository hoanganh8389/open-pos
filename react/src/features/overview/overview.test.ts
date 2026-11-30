import { describe, expect, it } from 'vitest'
import type { Dashboard, PaymentMethod } from '@/api/types'
import { filterByColumns } from '@/shared/table/columnFilter'
import { PRODUCT_FILTER_COLUMNS, channelRows, compareRange, hourLabel, hours24, paymentRows, peakHour, pctChange, productRows, productSheetRows, salesRows } from './overview'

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

// [2026-11-30 03:07 PM Võ Hoàng] NT-BH-075: khối "Theo kênh" — kỳ so, % thay đổi, dòng theo kênh (đóng góp)
describe('NT-BH-075 — Tổng quan shop: theo kênh + so kỳ', () => {
  it('kỳ so: cùng kỳ tháng trước (cuối tháng → cuối tháng), kỳ liền trước cùng số ngày, cùng kỳ năm trước', () => {
    expect(compareRange('2026-11-01', '2026-11-28', 'month')).toEqual({ from: '2026-10-01', to: '2026-10-28' })
    expect(compareRange('2026-11-01', '2026-11-30', 'month')).toEqual({ from: '2026-10-01', to: '2026-10-31' })
    expect(compareRange('2026-03-31', '2026-03-31', 'month')).toEqual({ from: '2026-02-28', to: '2026-02-28' })
    expect(compareRange('2026-01-10', '2026-01-10', 'month')).toEqual({ from: '2025-12-10', to: '2025-12-10' })
    expect(compareRange('2026-11-01', '2026-11-28', 'prev')).toEqual({ from: '2026-10-04', to: '2026-10-31' })
    expect(compareRange('2026-11-30', '2026-11-30', 'year')).toEqual({ from: '2025-11-30', to: '2025-11-30' })
    expect(pctChange(820, 760)).toBe(7.9)
    expect(pctChange(5, 0)).toBeNull()
  })

  // [2026-11-30 03:50 PM Võ Hoàng] NT-BH-075 T6: thuần theo kênh = doanh thu − trả hàng (đóng góp)
  it('dòng theo kênh: Zalo bán 650.000 trả 325.000 → thuần 325.000; tỷ trọng + so kỳ theo thuần; kênh chỉ có ở kỳ so ↓ 100 %; xếp thuần giảm dần', () => {
    const cur: Dashboard = {
      ...d,
      bySaleSource: [
        { code: 'GAN_SHOP', name: 'Gần shop', orders: 1, total: 432000, returns: 216000, net: 216000 },
        { code: 'TMDT_SHOPEE', name: 'TMĐT-Shopee', orders: 2, total: 432000, returns: 0, net: 432000 },
        { code: 'ZALO', name: 'Zalo', orders: 2, total: 650000, returns: 325000, net: 325000 },
      ],
    }
    const prev: Dashboard = {
      ...d,
      bySaleSource: [
        { code: 'GAN_SHOP', name: 'Gần shop', orders: 1, total: 216000 },
        { code: 'HOTLINE', name: 'Hotline', orders: 1, total: 100000, returns: 0, net: 100000 },
      ],
    }
    expect(channelRows(cur, prev)).toEqual([
      { code: 'TMDT_SHOPEE', name: 'TMĐT-Shopee', orders: 2, total: 432000, returns: 0, net: 432000, avg: 216000, share: 44.4, prevOrders: 0, prevNet: 0, change: null },
      { code: 'ZALO', name: 'Zalo', orders: 2, total: 650000, returns: 325000, net: 325000, avg: 325000, share: 33.4, prevOrders: 0, prevNet: 0, change: null },
      { code: 'GAN_SHOP', name: 'Gần shop', orders: 1, total: 432000, returns: 216000, net: 216000, avg: 432000, share: 22.2, prevOrders: 1, prevNet: 216000, change: 0 },
      { code: 'HOTLINE', name: 'Hotline', orders: 0, total: 0, returns: 0, net: 0, avg: null, share: 0, prevOrders: 1, prevNet: 100000, change: -100 },
    ])
    expect(channelRows({ ...d, bySaleSource: [] }, null)).toEqual([])
  })
})
