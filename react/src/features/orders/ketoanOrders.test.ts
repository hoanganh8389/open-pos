// [2026-12-07 05:30 PM Võ Hoàng] NGHIEM-THU — phiếu BH10 Bán lẻ kế toán lập trên màn Đơn hàng: gộp, lọc, không cộng chân bảng, chỉ xem (đóng góp)
import { afterAll, afterEach, beforeAll, describe, expect, it } from 'vitest'
import { HttpResponse, http } from 'msw'
import { KETOAN_SOURCE, fetchKetoanOrders, isKetoanOrder, ketoanToOrder, mergeOrders, wantsKetoan, wantsPos } from '@/api/ketoanOrders'
import type { Order, PaymentMethod, WpKetoanOrder } from '@/api/types'
import { wpRestUrl } from '@/api/wpRest'
import { server } from '@/mocks/node'
import { orderActions, orderRow, orderSheetRows, orderSums, sumsLabel } from './orderRows'

const methods: PaymentMethod[] = [
  { code: 'TM', name: 'Tiền mặt', kind: 'cash', accountingCode: 'TM' },
  { code: 'CK', name: 'Chuyển khoản', kind: 'transfer', accountingCode: 'CK' },
  { code: 'credit', name: 'Ghi (thu sau)', kind: 'credit', accountingCode: 'CONGNO' },
]
const ctx = { methods, sources: [{ code: 'GAN_SHOP', name: 'Gần shop' }] }

const kt: WpKetoanOrder = {
  id: 'kt:doc-1', docId: 'doc-1', code: 'BH2612000003', businessDate: '2026-12-07', createdAt: '2026-12-07T08:48:23+07:00',
  customer: { name: 'Trà', phone: '0325899288' },
  lines: [
    { lineId: 'kt492', productId: '1', sku: '100021001', name: 'Biomil Plus 1 400g', unitName: 'Lon', unitQty: 1, unitRatio: 1, unitPrice: 325000, taxRate: 8, amount: 300926, taxAmount: 24074, isGift: false },
    { lineId: 'kt493', productId: '1668', sku: '160219002', name: 'Kun', unitName: 'Hộp', unitQty: 1, unitRatio: 1, unitPrice: 14000, taxRate: 8, amount: 12963, taxAmount: 1037, isGift: false },
  ],
  subtotal: 313889, taxTotal: 25111, total: 339000, paid: 339000, payments: [{ method: 'cash', label: 'Tiền mặt', amount: 339000 }],
  note: '', source: 'ke-toan', sourceName: 'Kế toán',
}

const pos: Order = {
  id: 'o1', code: 'HD2612000001', status: 'completed', businessDate: '2026-12-07', createdAt: '2026-12-07T09:00:00+07:00',
  customer: { id: '', name: '', phone: '' },
  lines: [{ lineId: 'l1', productId: '1', sku: 'A', unitName: 'Lon', unitQty: 2, clientUnitPrice: 100000, name: 'Sữa A', unitRatio: 1, unitPrice: 100000, taxRate: 8, amount: 185185, taxAmount: 14815, promoDiscount: 0, promotions: [] }],
  subtotal: 185185, taxTotal: 14815, total: 200000, payment: { mode: 'cash', cashGiven: 200000 },
  flags: { oversold: false, promoMismatch: false }, saleSource: 'GAN_SHOP', promotions: [], mirror: { status: 'done' },
}

describe('phiếu kế toán → dòng đơn máy bán', () => {
  it('nguồn "Kế toán", hoàn tất, khách theo SĐT (có nút Bán tiếp), dòng / tiền / đã thu', () => {
    const o = ketoanToOrder(kt)
    expect(isKetoanOrder(o)).toBe(true)
    expect(o).toMatchObject({ id: 'kt:doc-1', code: 'BH2612000003', status: 'completed', saleSource: KETOAN_SOURCE, saleSourceName: 'Kế toán', total: 339000 })
    const r = orderRow(o, ctx)
    expect(r).toMatchObject({ ketoan: true, source: 'Kế toán', customerName: 'Trà', phone: '0325899288', payment: 'Tiền mặt', paid: 339000, debt: 0, items: 2 })
  })

  it('phiếu ghi nợ ở kế toán: phần chưa thu thành "Ghi nợ", đã thu đúng tiền phiếu thu', () => {
    const r = orderRow(ketoanToOrder({ ...kt, paid: 300000, payments: [{ method: 'transfer', label: 'Chuyển khoản', amount: 300000 }] }), ctx)
    expect(r).toMatchObject({ payment: 'Chuyển khoản + Ghi (thu sau)', paid: 300000, debt: 39000 })
  })

  it('khách lẻ: không SĐT → không Bán tiếp', () => {
    expect(orderRow(ketoanToOrder({ ...kt, customer: { name: 'Khách lẻ', phone: '' } }), ctx)).toMatchObject({ customerName: 'Khách lẻ', phone: '' })
  })
})

describe('gộp vào danh sách theo lọc Nguồn bán / trạng thái', () => {
  const k = ketoanToOrder(kt)
  it('không lọc: cả hai, mới nhất trước', () => {
    expect(mergeOrders([pos], [k], {}).map((o) => o.id)).toEqual(['o1', 'kt:doc-1'])
  })
  it('lọc "Kế toán": chỉ phiếu kế toán, không hỏi module pos', () => {
    expect(wantsPos({ saleSource: KETOAN_SOURCE })).toBe(false)
    expect(mergeOrders([pos], [k], { saleSource: KETOAN_SOURCE }).map((o) => o.id)).toEqual(['kt:doc-1'])
  })
  it('lọc kênh khác / trạng thái Chờ QR, Đã huỷ: không có phiếu kế toán', () => {
    expect(wantsKetoan({ saleSource: 'GAN_SHOP' })).toBe(false)
    expect(wantsKetoan({ status: 'cancelled' })).toBe(false)
    expect(wantsKetoan({ status: 'completed' })).toBe(true)
    expect(mergeOrders([pos], [k], { saleSource: 'GAN_SHOP' }).map((o) => o.id)).toEqual(['o1'])
  })
})

describe('chân bảng không cộng phiếu kế toán (nhân viên đọc là tiền quầy đã thu)', () => {
  const rows = [orderRow(pos, ctx), orderRow(ketoanToOrder(kt), ctx)]
  it('Tổng tiền / Đã thu / Nợ / Số món chỉ đơn máy bán; đếm riêng phiếu kế toán', () => {
    expect(orderSums(rows)).toEqual({ orders: 1, ketoan: 1, total: 200000, paid: 200000, debt: 0, items: 2 })
    expect(sumsLabel(orderSums(rows))).toBe('1 đơn · 1 phiếu kế toán (không cộng)')
    expect(sumsLabel(orderSums([rows[0]!]))).toBe('1 đơn')
  })
  it('Excel liệt kê cả phiếu kế toán nhưng dòng tổng không cộng', () => {
    const sheet = orderSheetRows(rows)
    expect(sheet).toHaveLength(4)
    expect(sheet[2]!.slice(1, 2)).toEqual(['BH2612000003'])
    expect(sheet[2]![11]).toBe('Kế toán')
    expect(sheet[2]![10]).toBe('') // NT-BH-105: phiếu kế toán không có thu ngân
    expect(sheet[3]).toEqual(['', 'Tổng 1 đơn · 1 phiếu kế toán (không cộng)', '', '', '', 200000, 200000, 0, 2, '', '', ''])
  })
})

describe('chỉ xem ở quầy', () => {
  it('phiếu kế toán: không in lại, hoá đơn, QR, hoàn, sang bill Z', () => {
    expect(orderActions(ketoanToOrder(kt))).toEqual({ viewOnly: true, print: false, qr: false, einvoice: false, returnOrder: false, moveToZ: false })
  })
  it('đơn máy bán giữ nguyên thao tác', () => {
    expect(orderActions(pos)).toEqual({ viewOnly: false, print: true, qr: false, einvoice: true, returnOrder: true, moveToZ: true })
  })
})

describe('đọc REST website (đường lùi)', () => {
  beforeAll(() => server.listen({ onUnhandledFrame: 'error' }))
  afterEach(() => server.resetHandlers())
  afterAll(() => server.close())

  it('có phiếu → khuôn đơn máy bán', async () => {
    server.use(http.get(wpRestUrl('/ketoan-orders'), () => HttpResponse.json([kt])))
    const r = await fetchKetoanOrders({ from: '2026-12-07', to: '2026-12-07' })
    expect(r.map((o) => [o.code, o.saleSource])).toEqual([['BH2612000003', KETOAN_SOURCE]])
  })
  it('website lỗi / không có REST (tgs_pos cũ, cầu nối tắt) → [] không báo lỗi', async () => {
    server.use(http.get(wpRestUrl('/ketoan-orders'), () => HttpResponse.json({ code: 'rest_no_route', message: 'x' }, { status: 404 })))
    expect(await fetchKetoanOrders({ from: '2026-12-07' })).toEqual([])
    server.use(http.get(wpRestUrl('/ketoan-orders'), () => HttpResponse.error()))
    expect(await fetchKetoanOrders({ from: '2026-12-07' })).toEqual([])
  })
})
