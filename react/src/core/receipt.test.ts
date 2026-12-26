import { formatVnd } from '@tgs/pos-core'
import { describe, expect, it } from 'vitest'
import type { Order } from '@/api/types'
import { buildReceipt, buildZReceipt, maskPhone, renderReceiptHtml, taxRows } from './receipt'
import { einvoiceLookupCode, einvoiceLookupLink } from './receiptQr'

const order: Order = {
  id: 'o1',
  code: '26001BT10000',
  status: 'completed',
  businessDate: '2026-10-30',
  createdAt: new Date(2026, 9, 30, 14, 5, 9).toISOString(),
  customer: { id: 'kh-0001', name: 'Nguyễn Văn <A>', phone: '0909123456' },
  lines: [
    // Biomil 2 lon × 325.000, giảm tay 2.000 → 648.000 (600.000 + thuế 48.000)
    { lineId: 'l1', productId: '237', sku: '100021001', unitName: 'Lon', unitQty: 2, clientUnitPrice: 325000, name: 'Biomil Plus 1 400g', unitRatio: 1, unitPrice: 325000, taxRate: 8, amount: 600000, taxAmount: 48000, promoDiscount: 0, promotions: [] },
    { lineId: 'l2', productId: '9', sku: '160219002', unitName: 'Hộp', unitQty: 1, clientUnitPrice: 14000, name: 'Kun XX', unitRatio: 1, unitPrice: 14000, taxRate: 8, amount: 12963, taxAmount: 1037, promoDiscount: 0, promotions: [] },
  ],
  subtotal: 612963,
  taxTotal: 49037,
  total: 662000,
  payment: { mode: 'cash', cashGiven: 700000, change: 38000 },
  flags: { oversold: false, promoMismatch: false },
  promotions: [],
  mirror: { status: 'pending' },
}

describe('bill bán hàng', () => {
  const m = buildReceipt(order, { store: { name: 'Shop 1' }, cashier: 'Thu ngân A', test: true })

  it('che SĐT khách, chỉ hiện 4 số cuối', () => {
    expect(maskPhone('0909123456')).toBe('******3456')
    expect(m.meta).toContainEqual({ label: 'Số điện thoại', value: '******3456' })
  })

  it('dòng hàng: đơn giá gồm thuế, CK = tiền giảm, thành tiền sau giảm', () => {
    expect(m.items[0]).toMatchObject({ unit: 'Lon', qty: '2', price: '325.000', discount: '2.000', total: '648.000' })
    expect(m.items[1]).toMatchObject({ discount: '0', total: '14.000' })
  })

  // NT-BH-113: bỏ "Số lượng mặt hàng"; "Thuế GTGT" đứng trên TỔNG THANH TOÁN
  it('tổng: tiền hàng, giảm giá, thuế GTGT, tổng thanh toán; tiền mặt + tiền thối', () => {
    expect(m.summary.map((r) => [r.label, r.value])).toEqual([
      ['Tổng tiền hàng', '664.000'],
      ['Tổng giảm giá', '-2.000'],
      ['Thuế GTGT 8%', '49.037'],
      ['TỔNG THANH TOÁN', '662.000'],
    ])
    expect(m.payment.map((r) => r.value)).toEqual(['662.000', '700.000', '38.000'])
  })

  it('khách lẻ không in dòng khách; shop chưa khai SĐT / website thì không in số cố định', () => {
    const r = buildReceipt({ ...order, customer: { id: '', name: 'Khách lẻ', phone: '' } }, { store: { name: 'Shop 1' }, cashier: 'A' })
    expect(r.meta.map((x) => x.label)).toEqual(['Số HĐ', 'Ngày', 'Thu ngân'])
    expect(r.store.lines).toEqual([])
    expect(r.footer.flat().join(' ')).not.toMatch(/Hotline|Đặt hàng trực tuyến|1900/)
    expect(r.testMark).toBeUndefined()
  })

  // [2026-12-10 Võ Hoàng] NGHIEM-THU — NT-BH-113: logo + website (BH17), tên shop + SĐT (màn Cài đặt máy bán) trên đầu bill
  it('đầu bill: logo trên cùng, tên shop, "SĐT | website", không lặp ở cuối bill', () => {
    const r = buildReceipt(order, { store: { name: 'Ớt Chuông Q1', phone: '0281234567', website: 'fb.com/otchuong', logoUrl: 'https://cdn.example.vn/logo.png' }, cashier: 'A' })
    expect(r.store).toMatchObject({ name: 'Ớt Chuông Q1', lines: ['0281234567  |  fb.com/otchuong'], logoUrl: 'https://cdn.example.vn/logo.png' })
    expect(r.footer.flat().join(' ')).not.toContain('fb.com/otchuong')
    const html = renderReceiptHtml(r)
    expect(html.indexOf('class="r-logo"')).toBeLessThan(html.indexOf('Ớt Chuông Q1'))
    expect(buildReceipt(order, { store: { name: 'S', phone: '0281234567' }, cashier: 'A' }).store.lines).toEqual(['0281234567'])
  })

  it('HTML: có dấu BẢN THỬ, thoát ký tự đặc biệt', () => {
    const html = renderReceiptHtml(m)
    expect(html).toContain('BẢN THỬ')
    expect(html).toContain('Nguyễn Văn &lt;A&gt;')
    expect(html).not.toContain('<A>')
    expect(html).toContain('30/10/2026 14:05:09')
    expect(html).toContain('100021001 · Lon') // SL / đơn giá theo ĐVT lúc bán
  })

  it('chia tiền: mỗi hình thức một dòng theo tên, voucher kèm số tờ', () => {
    const split = buildReceipt(
      { ...order, payment: { mode: 'split', parts: [{ method: 'cash', amount: 22000 }, { method: 'voucher_20k', amount: 640000, voucherCount: 32 }] } },
      { store: { name: 'Shop 1' }, cashier: 'Thu ngân', methodName: (c) => ({ cash: 'Tiền mặt', voucher_20k: 'Voucher 20K' })[c] ?? c },
    )
    expect(split.payment).toEqual([
      { label: 'Tiền mặt', value: '22.000' },
      { label: 'Voucher 20K (32 tờ)', value: '640.000' },
      { label: 'Khách thanh toán', value: '662.000' },
    ])
  })
})

describe('bill Z', () => {
  const ctx = { store: { name: 'Shop 1' }, cashier: 'Thu ngân A' }
  it('không có bill Z → null; có → in hàng tặng, ghi kèm phiếu bán, không thu tiền', () => {
    expect(buildZReceipt(order, ctx)).toBeNull()
    const gift = { ...order.lines[1]!, lineId: 'z1', sku: '100045001Z', name: 'Me n Mil', unitPrice: 0, amount: 0, taxAmount: 0, isGift: true }
    const z = buildZReceipt({ ...order, zBill: { code: '26001BT10000Z', lines: [gift] } }, ctx)!
    expect(z.title).toBe('PHIẾU HÀNG TẶNG (BILL Z)')
    expect(z.meta.slice(0, 2)).toEqual([{ label: 'Số HĐ', value: '26001BT10000Z' }, { label: 'Kèm phiếu bán', value: '26001BT10000' }])
    expect(z.items).toEqual([expect.objectContaining({ sku: '100045001Z', total: '0' })])
    expect(z.payment).toEqual([{ label: 'Hàng tặng kèm', value: 'Không thu tiền' }])
  })
})

// [2026-12-01 Võ Hoàng] NT-BH-078 — mã tra hoá đơn (link vẫn dùng ở màn hoá đơn). NT-BH-113 (10/12): bill không in QR hoá đơn nữa.
describe('mã tra hoá đơn (NT-BH-078) — bill không in QR (NT-BH-113)', () => {
  const id = '01a22f84-64e9-7eae-8a14-c8c1795daf18'
  const page = 'https://shop2.example.vn/hoa-don/'

  it('mã tra = mã đơn bỏ gạch (32 ký tự); mã không phải UUID → không có link', () => {
    expect(einvoiceLookupCode(id)).toBe('01a22f8464e97eae8a14c8c1795daf18')
    expect(einvoiceLookupLink(page, id)).toBe(`${page}?d=01a22f8464e97eae8a14c8c1795daf18`)
    expect(einvoiceLookupLink(`${page}?lang=vi`, id)).toBe(`${page}?lang=vi&d=01a22f8464e97eae8a14c8c1795daf18`)
    expect(einvoiceLookupLink(page, 'o1')).toBeNull()
    expect(einvoiceLookupLink(undefined, id)).toBeNull()
  })

  it('bill chính và bill Z không in QR / câu hướng dẫn tra hoá đơn', () => {
    const html = renderReceiptHtml(buildReceipt({ ...order, id }, { store: { name: 'Shop 1' }, cashier: 'A' }))
    expect(html).not.toContain('r-qr')
    expect(html).not.toContain('Quét mã')
  })
})

// [2026-12-10 Võ Hoàng] NGHIEM-THU — NT-BH-108: đơn ghi nợ in "Còn nợ", không in tiền thối
describe('bill đơn ghi nợ (NT-BH-108)', () => {
  it('tiền mặt một phần + còn nợ', () => {
    const m = buildReceipt({ ...order, payment: { mode: 'cash', cashGiven: 200000 }, debt: { amount: 462000 } } as typeof order, { store: { name: 'Shop 1' }, cashier: 'A' })
    expect(m.payment).toEqual([
      { label: 'Tiền mặt', value: formatVnd(200000) },
      { label: 'Khách thanh toán', value: formatVnd(200000) },
      { label: 'Còn nợ', value: formatVnd(462000) },
    ])
  })
})

// [2026-12-11 06:30 PM Võ Hoàng] NGHIEM-THU — NT-BH-110 hoá đơn kế toán phát hành sau, NT-BH-111 tiền ship thu hộ (đóng góp)
describe('bill: tiền ship thu hộ + hoá đơn chờ kế toán', () => {
  it('ship in dòng riêng ngoài tổng tiền hàng; tiền mặt + tiền thối tính cả ship', () => {
    const r = buildReceipt(
      { ...order, payment: { mode: 'cash', cashGiven: 700000 }, shipCollect: { amount: 30000, payments: [{ methodCode: 'TM', amount: 30000 }] } },
      { store: { name: 'Shop 1' }, cashier: 'A' },
    )
    expect(r.summary.map((x) => [x.label, x.value])).toEqual([
      ['Tổng tiền hàng', '664.000'],
      ['Tổng giảm giá', '-2.000'],
      ['Thuế GTGT 8%', '49.037'],
      ['TỔNG THANH TOÁN', '662.000'],
      ['Tiền ship thu hộ', '30.000'],
      ['Khách trả (gồm ship)', '692.000'],
    ])
    expect(r.payment.map((x) => x.value)).toEqual(['692.000', '700.000', '8.000'])
  })

  it('chốt 23/12: đơn chờ kế toán phát hành cũng không in dòng "Hoá đơn: kế toán phát hành sau"', () => {
    const r = buildReceipt({ ...order, einvoiceHold: { status: 'waiting' } }, { store: { name: 'Shop 1' }, cashier: 'A' })
    expect(r.footer.flat()).not.toContain('Hoá đơn: kế toán phát hành sau')
    expect(m0().footer.flat()).not.toContain('Hoá đơn: kế toán phát hành sau')
  })
})

function m0() {
  return buildReceipt(order, { store: { name: 'Shop 1' }, cashier: 'A' })
}

// [2026-12-14 10:50 AM Võ Hoàng] Tester 08/12: ghi chú hoá đơn thu ngân gõ phải in trên bill (đóng góp)
describe('ghi chú hoá đơn trên bill', () => {
  const ctx = { store: { name: 'Shop 1' }, cashier: 'A' }
  it('đơn có ghi chú → dòng "Ghi chú" ở phần đầu bill và trong HTML in', () => {
    const r = buildReceipt({ ...order, note: '  Gói quà, hẹn 17h ' } as Order, ctx)
    expect(r.meta).toContainEqual({ label: 'Ghi chú', value: 'Gói quà, hẹn 17h' })
    expect(renderReceiptHtml(r)).toContain('Gói quà, hẹn 17h')
  })
  it('đơn không ghi chú → không có dòng', () => {
    expect(buildReceipt(order, ctx).meta.some((x) => x.label === 'Ghi chú')).toBe(false)
  })
})

// [2026-12-24 Võ Hoàng] NGHIEM-THU — NT-DM-033 T10: bill in số lượng lẻ đúng (trước đây formatVnd làm 0,3 thành "0") (đóng góp)
describe('NT-DM-033 — bill số lượng lẻ', () => {
  const kg = (lineId: string, unitQty: number, unitPrice: number, total: number) => ({
    lineId, productId: lineId, sku: `RAU-${lineId}`, unitName: 'Kg', unitQty, clientUnitPrice: unitPrice, name: 'Rau', unitRatio: 1000, unitPrice, taxRate: 0, amount: total, taxAmount: 0, promoDiscount: 0, promotions: [],
  })
  const o: Order = { ...order, lines: [kg('v1', 0.3, 25_000, 7_500), kg('v2', 0.155, 120_000, 18_600), kg('v3', 0.333, 33_333, 11_100)], subtotal: 37_200, taxTotal: 0, total: 37_200 }
  const m = buildReceipt(o, { store: { name: 'Shop 1' }, cashier: 'Thu ngân A', test: true })

  it('in 0,3 / 0,155 / 0,333 Kg, không in "0"; tiền dòng như máy chủ (làm tròn đồng)', () => {
    expect(m.items.map((i) => [i.qty, i.unit, i.total, i.discount])).toEqual([['0,3', 'Kg', '7.500', '0'], ['0,155', 'Kg', '18.600', '0'], ['0,333', 'Kg', '11.100', '0']])
    // ot-chuong: bill không có dòng "Số lượng mặt hàng" — kiểm tổng tiền hàng cộng từ tiền dòng đã làm tròn
    expect(m.summary).toContainEqual({ label: 'Tổng tiền hàng', value: '37.200' })
  })
})

// [2026-12-26 Võ Hoàng] NGHIEM-THU — chốt 26/12: thuế in trên Tổng thanh toán, mỗi thuế suất một dòng (tăng dần); cộng lại = tổng thuế (đóng góp)
describe('bill: thuế GTGT theo thuế suất (chốt 26/12)', () => {
  const ctx = { store: { name: 'Shop 1' }, cashier: 'A' }
  const ln = (lineId: string, rate: number, total: number) => {
    const net = Math.round(total / (1 + rate / 100))
    return { lineId, productId: lineId, sku: lineId, unitName: 'Hộp', unitQty: 1, clientUnitPrice: total, name: lineId, unitRatio: 1, unitPrice: total, taxRate: rate, amount: net, taxAmount: total - net, promoDiscount: 0, promotions: [] }
  }
  // Sữa 8 % 108.000 (thuế 8.000) + bánh 5 % 52.500 (thuế 2.500) + rau 0 % 20.000.
  const lines = [ln('SUA8', 8, 108_000), ln('BANH5', 5, 52_500), ln('RAU0', 0, 20_000)]
  const o: Order = { ...order, lines, subtotal: 170_000, taxTotal: 10_500, total: 180_500, payment: { mode: 'cash', cashGiven: 200_000, change: 19_500 } }

  it('5 % rồi 8 % (tăng dần), 0 % không in; TỔNG THANH TOÁN là dòng cuối, ngay dưới thuế', () => {
    const r = buildReceipt(o, ctx)
    expect(r.summary.map((x) => [x.label, x.value])).toEqual([
      ['Tổng tiền hàng', '180.500'],
      ['Thuế GTGT 5%', '2.500'],
      ['Thuế GTGT 8%', '8.000'],
      ['TỔNG THANH TOÁN', '180.500'],
    ])
    expect(r.summary.at(-1)).toMatchObject({ strong: true })
    const html = renderReceiptHtml(r)
    expect(html).not.toContain('Trong đó thuế')
    expect(html.indexOf('Thuế GTGT 8%')).toBeLessThan(html.indexOf('TỔNG THANH TOÁN'))
  })

  it('cộng các dòng thuế = tổng thuế của đơn; lệch (máy chủ làm tròn khác) dồn vào thuế suất lớn tiền nhất', () => {
    expect(taxRows(o).reduce((t, x) => t + Number(x.value.replace(/\./g, '')), 0)).toBe(10_500)
    expect(taxRows({ ...o, taxTotal: 10_501 })).toEqual([{ label: 'Thuế GTGT 5%', value: '2.500' }, { label: 'Thuế GTGT 8%', value: '8.001' }])
  })

  it('đơn chỉ hàng 0 %: không in dòng thuế', () => {
    expect(buildReceipt({ ...o, lines: [lines[2]!], taxTotal: 0, total: 20_000 }, ctx).summary.map((x) => x.label)).toEqual(['Tổng tiền hàng', 'TỔNG THANH TOÁN'])
  })
})
