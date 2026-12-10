// [2026-12-10 Võ Hoàng] NGHIEM-THU — NT-BH-109: Ra đơn từ đơn online chờ — điền hàng / khách / giao / kênh vào hoá đơn (đóng góp)
import { describe, expect, it } from 'vitest'
import type { Bootstrap, Product } from '@/api/types'
import type { OnlineOrder } from '@/api/hooks/online'
import * as cart from '@/features/cart/cartLogic'
import { buildDraft } from '@/features/checkout/checkout'
import { onlineFill, onlineSubtotal } from './online'

const sua = { id: 'SUA400', sku: 'SUA400', name: 'Sữa bột 400g', unitName: 'Hộp', price: 324_000, taxRate: 8, groupCode: '', barcode: '', variant: 'normal', sendTax: true,
  units: [{ unit: 'Hộp', ratio: 1, price: 324_000, isDefault: true }, { unit: 'Thùng', ratio: 12, price: 3_800_000, isDefault: false }] } as unknown as Product
const boot = (feeSku: string | null) => ({ saleSources: [{ code: 'GAN', name: 'Gần shop' }, { code: 'FB', name: 'Facebook' }], delivery: { feeSku, feeName: 'Phí ship', feeUnit: 'Lần', staleDays: 5 } }) as unknown as Bootstrap
const order = (over: Partial<OnlineOrder> = {}): OnlineOrder => ({
  id: 'ol-1', code: 'OL2612100001', branchCode: 'CN01', source: 'fb', externalRef: 'FB-1', customerName: 'Chị Hoa', phone: '0912345678', address: '5 Trần Phú',
  note: 'Giờ hành chính', shipFee: 25_000, lines: [{ sku: 'SUA400', name: 'Sữa', unitName: 'Thùng', qty: 1, price: 3_800_000 }, { sku: 'KHONGCO', name: 'Lạ', unitName: '', qty: 2, price: 10_000 }],
  status: 'new', orderId: null, orderCode: null, cancelReason: null, cancelledAt: null, createdBy: 'k', createdByName: null, createdAt: '2026-12-10T03:00:00Z', bomCount: 0, ...over,
})

describe('onlineFill', () => {
  it('hàng theo danh mục máy bán (mã lạ → missing), khách, giao kèm phí ship, kênh theo nguồn', () => {
    const r = onlineFill(order(), [sua], boot('PHISHIP'))
    expect(r.missing).toEqual(['KHONGCO'])
    expect(r.feeDropped).toBe(false)
    expect(r.fill).toMatchObject({
      onlineOrderId: 'ol-1', customer: { name: 'Chị Hoa', phone: '0912345678' }, saleSource: 'FB',
      delivery: { receiver: 'Chị Hoa', phone: '0912345678', address: '5 Trần Phú', fee: 25_000, note: 'Giờ hành chính' },
      note: 'Đơn online OL2612100001 · Giờ hành chính',
    })
    expect(r.fill.lines).toEqual([expect.objectContaining({ unitName: 'Thùng', qty: 1 })])
    expect(onlineSubtotal(order())).toBe(3_820_000)
  })

  it('chưa khai mã phí ship → phí 0, báo feeDropped; không địa chỉ → không giao; nguồn tay → kênh mặc định', () => {
    expect(onlineFill(order(), [sua], boot(null))).toMatchObject({ feeDropped: true, fill: { delivery: { fee: 0 } } })
    const r = onlineFill(order({ address: '', source: 'tay', customerName: '' }), [sua], boot('PHISHIP'))
    expect(r.fill.delivery).toBeUndefined()
    expect(r.fill.saleSource).toBeUndefined()
    expect(r.fill.customer).toEqual({ name: 'Khách online', phone: '0912345678' })
  })
})

describe('cart.openOnline', () => {
  const fill = onlineFill(order(), [sua], boot('PHISHIP')).fill
  it('hoá đơn đang mở còn trống → điền vào đó; Ra đơn lần nữa → chuyển về đúng hoá đơn đó', () => {
    const s0 = cart.initialCart(1)
    const s1 = cart.openOnline(s0, fill, 2)
    expect(s1.tabs).toHaveLength(1)
    const t = cart.activeTab(s1)
    expect(t).toMatchObject({ onlineOrderId: 'ol-1', saleSource: 'FB', customer: { phone: '0912345678' } })
    expect(t.lines).toEqual([expect.objectContaining({ unit: 'Thùng', qty: 1, unitPrice: 3_800_000 })])
    const s2 = cart.openOnline(cart.newTab(s1, 3), fill, 4)
    expect(s2.activeId).toBe(t.id)
  })

  it('hoá đơn đang mở có hàng → mở hoá đơn mới; đủ 10 hoá đơn → giữ nguyên', () => {
    let s = cart.addProduct(cart.initialCart(1), cart.toCartProduct(sua), 2)
    const s1 = cart.openOnline(s, fill, 3)
    expect(s1.tabs).toHaveLength(2)
    expect(cart.activeTab(s1).onlineOrderId).toBe('ol-1')
    for (let i = 0; i < 9; i++) s = cart.addProduct(cart.newTab(s, 10 + i), cart.toCartProduct(sua), 1)
    expect(s.tabs).toHaveLength(cart.MAX_TABS)
    expect(cart.openOnline(s, fill, 50)).toBe(s)
  })

  it('đơn gửi máy chủ mang onlineOrderId', () => {
    const t = cart.activeTab(cart.openOnline(cart.initialCart(1), fill, 2))
    const draft = buildDraft({ ...t, delivery: undefined }, { businessDate: '2026-12-10', shiftId: 's' } as never, { mode: 'cash', cashGiven: 4_000_000 } as never)
    expect(draft).toMatchObject({ onlineOrderId: 'ol-1', saleSource: 'FB' })
  })
})
