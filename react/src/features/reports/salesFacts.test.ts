import { describe, expect, it } from 'vitest'
import type { PaymentMethod } from '@/api/types'
import { gridSheet } from './grid'
import { DAILY_COLUMNS } from './columns'
import { collectedParts, dailyRows, lineRows, monthRange, productMap } from './salesFacts'
import { line, order, ret } from './testFixtures'

const methods: PaymentMethod[] = [
  { code: 'cash', name: 'Tiền mặt', kind: 'cash', accountingCode: 'TM' },
  { code: 'qr', name: 'QR VTB CT', kind: 'qr', accountingCode: 'QR-VTB-CT' },
  { code: 'credit', name: 'Ghi (thu sau)', kind: 'credit', accountingCode: 'CONGNO' },
]
const ctx = { methods, products: productMap([{ sku: 'M1', groupCode: '7', unitName: 'Hộp', taxRate: 10 }]) }

describe('salesFacts', () => {
  it('dòng bán theo ĐVT lớn: SL / đơn giá theo ĐVT cơ bản, chiết khấu = giá × SL − thành tiền', () => {
    const o = order('o', { code: 'X1', date: '2026-11-02', lines: [line('l', { sku: 'M1', qty: 2, price: 40000, unit: 'Lốc_4', ratio: 4, discount: 5000, taxRate: 10 })] })
    const [r] = lineRows([o], [], 'sale', ctx)
    expect(r).toMatchObject({ baseQty: 8, baseUnit: 'Hộp', basePrice: 10000, unitPrice: 40000, saleQty: 2, saleUnit: 'Lốc_4', discount: 5000, amount: 75000, group: 'Nhóm 7' })
    expect(r!.beforeTax + r!.tax).toBe(75000)
  })

  it('dòng trả: thuế suất theo dòng đơn gốc, doanh thu âm; không có đơn gốc thì theo danh mục', () => {
    const o = order('o', { code: 'X1', date: '2026-11-02', lines: [line('l', { sku: 'M1', qty: 1, price: 108000, taxRate: 8 })] })
    const r = ret('r', { code: 'X1.B1', date: '2026-11-03', orderId: 'o', orderCode: 'X1', lines: [{ lineId: 'l', sku: 'M1', qty: 1, refund: 108000 }] })
    expect(lineRows([o], [r], 'return', ctx)[0]).toMatchObject({ reason: 'NTH1', revenue: -108000, beforeTax: 100000, tax: 8000 })
    expect(lineRows([], [r], 'return', ctx)[0]).toMatchObject({ beforeTax: 98182, tax: 9818 })
  })

  it('phần đã thu: chia tiền bỏ phần ghi nợ; ghi nợ cả đơn = không có', () => {
    const base = order('o', { code: 'X', date: '2026-11-02', lines: [line('l', { sku: 'M1', qty: 1, price: 100000 })] })
    expect(collectedParts({ ...base, payment: { mode: 'split', parts: [{ method: 'qr', amount: 70000 }, { method: 'credit', amount: 30000 }] } }, methods)).toEqual([{ method: 'qr', amount: 70000 }])
    expect(collectedParts({ ...base, payment: { mode: 'credit' } }, methods)).toEqual([])
    expect(collectedParts(base, methods)).toEqual([{ method: 'cash', amount: 100000 }])
  })

  it('tháng: tới hôm nay, tháng chưa tới rỗng; mỗi ngày một dòng, Excel có dòng tổng', () => {
    expect(monthRange(2026, 11, '2026-11-25')).toEqual({ from: '2026-11-01', to: '2026-11-25' })
    expect(monthRange(2026, 2, '2026-11-25')).toEqual({ from: '2026-02-01', to: '2026-02-28' })
    expect(monthRange(2026, 12, '2026-11-25')).toBeNull()
    const o = order('o', { code: 'X', date: '2026-11-02', lines: [line('l', { sku: 'M1', qty: 1, price: 100000 })] })
    const rows = dailyRows(lineRows([o], [], 'all', ctx), '2026-11-01', '2026-11-03')
    expect(rows.map((r) => [r.date, r.revenue, r.ratio])).toEqual([['01/11/2026', 0, 0], ['02/11/2026', 100000, 100], ['03/11/2026', 0, 0]])
    const sheet = gridSheet(DAILY_COLUMNS, rows, 'ngày')
    expect(sheet[0]).toEqual(['STT', 'Ngày', 'Số lượng', 'Doanh thu', 'Tỉ trọng'])
    expect(sheet.at(-1)).toEqual(['', 'Tổng 3 ngày', 1, 100000, '100,00%'])
  })
})
