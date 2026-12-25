// [2026-12-10 Võ Hoàng] NGHIEM-THU — NT-BH-109: Ra đơn từ đơn online chờ — điền hàng / khách / kênh vào hoá đơn (đóng góp)
import { describe, expect, it } from 'vitest'
import type { Bootstrap, Product } from '@/api/types'
import type { OnlineOrder } from '@/api/hooks/online'
import * as cart from '@/features/cart/cartLogic'
import { buildDraft } from '@/features/checkout/checkout'
import { appointmentIso, appointmentText, canEdit, canReschedule, cancelKinds, eventText, feedbackText, sourceText, onlineFill, onlineSaleSource, onlineStep, onlineSubtotal, requestText, shopActions } from './online'

const sua = { id: 'SUA400', sku: 'SUA400', name: 'Sữa bột 400g', unitName: 'Hộp', price: 324_000, taxRate: 8, groupCode: '', barcode: '', variant: 'normal', sendTax: true,
  units: [{ unit: 'Hộp', ratio: 1, price: 324_000, isDefault: true }, { unit: 'Thùng', ratio: 12, price: 3_800_000, isDefault: false }] } as unknown as Product
const boot = (feeSku: string | null) => ({ saleSources: [{ code: 'GAN', name: 'Gần shop' }, { code: 'FB', name: 'Facebook' }], delivery: { feeSku, feeName: 'Phí ship', feeUnit: 'Lần', staleDays: 5 } }) as unknown as Bootstrap
const order = (over: Partial<OnlineOrder> = {}): OnlineOrder => ({
  id: 'ol-1', code: 'OL2612100001', branchCode: 'CN01', source: 'fb', externalRef: 'FB-1', customerName: 'Chị Hoa', phone: '0912345678', address: '5 Trần Phú',
  note: 'Giờ hành chính', shipFee: 25_000, lines: [{ sku: 'SUA400', name: 'Sữa', unitName: 'Thùng', qty: 1, price: 3_800_000 }, { sku: 'KHONGCO', name: 'Lạ', unitName: '', qty: 2, price: 10_000 }],
  status: 'new', orderId: null, orderCode: null, cancelReason: null, cancelledAt: null, createdBy: 'k', createdByName: null, createdAt: '2026-12-10T03:00:00Z', bomCount: 0, ...over,
})

describe('onlineFill', () => {
  it('hàng theo danh mục máy bán (mã lạ → missing), khách, kênh theo nguồn', () => {
    const r = onlineFill(order(), [sua], boot('PHISHIP'))
    expect(r.missing).toEqual(['KHONGCO'])
    expect(r.fill).toMatchObject({
      onlineOrderId: 'ol-1', customer: { name: 'Chị Hoa', phone: '0912345678' }, saleSource: 'FB',
      note: 'Đơn online OL2612100001 · Giao: 5 Trần Phú · Giờ hành chính',
    })
    expect(r.fill.lines).toEqual([expect.objectContaining({ unitName: 'Thùng', qty: 1 })])
    expect(onlineSubtotal(order())).toBe(3_820_000)
  })

  it('nguồn tay → kênh mặc định; khách không tên → Khách online', () => {
    const r = onlineFill(order({ address: '', source: 'tay', customerName: '' }), [sua], boot('PHISHIP'))
    expect(r.fill.saleSource).toBeUndefined()
    expect(r.fill.customer).toEqual({ name: 'Khách online', phone: '0912345678' })
  })
})

describe('kênh và phí ship khi Hoàn tất', () => {
  const kenh = [
    { code: 'GAN_SHOP', name: 'Gần shop', kind: 'offline' as const }, { code: 'ZALO', name: 'Zalo', kind: 'online' as const },
    { code: 'FACEBOOK_CT', name: 'Facebook CT', kind: 'online' as const }, { code: 'WEBSITE', name: 'Website', kind: 'online' as const },
  ]
  it('nguồn bot không trùng mã kênh → kênh online gần nhất, không về Gần shop (khuyến mại online mới áp)', () => {
    expect(onlineSaleSource('FB', kenh)).toBe('FACEBOOK_CT')
    expect(onlineSaleSource('zalo', kenh)).toBe('ZALO')
    expect(onlineSaleSource('Website', kenh)).toBe('WEBSITE')
    expect(onlineSaleSource('BOT', kenh)).toBe('ZALO')
    expect(onlineSaleSource('tay', kenh)).toBeUndefined()
    expect(onlineSaleSource('FB', [kenh[0]!])).toBeUndefined()
  })
  it('phí ship của đơn → Tiền ship khách trả trên hoá đơn', () => {
    const fill = onlineFill(order(), [sua], boot('PHISHIP')).fill
    expect(fill.ship).toEqual({ payer: 'customer', amount: 25_000 })
    const t = cart.activeTab(cart.openOnline(cart.initialCart(1), fill, 2))
    expect(t.ship).toEqual({ payer: 'customer', amount: 25_000 })
    expect(cart.shipCollectAmount(t, true)).toBe(25_000)
    expect(onlineFill(order({ shipFee: 0 }), [sua], boot('PHISHIP')).fill.ship).toBeUndefined()
  })
})

describe('từng bước', () => {
  const st = (status: OnlineOrder['status'], address = '5 Trần Phú') => onlineStep({ status, address })
  it('đơn Mới chỉ có Xác nhận; sau xác nhận mới tới Giao đi / Khách lấy tại shop; đang giao chỉ còn Hoàn tất', () => {
    expect(st('new')).toMatchObject({ index: 0, primary: { action: 'confirm' }, alt: null, canReschedule: true })
    expect(st('confirmed')).toMatchObject({ index: 1, primary: { action: 'ship' }, alt: { action: 'complete' } })
    expect(st('confirmed', '')).toMatchObject({ primary: { action: 'complete' }, alt: null })
    expect(st('shipping')).toMatchObject({ index: 2, primary: { action: 'complete' }, canReschedule: false, cancelLabel: 'Khách không nhận / Huỷ' })
    expect(st('done')).toMatchObject({ index: 3, primary: null, cancelLabel: null })
    expect(st('cancelled')).toMatchObject({ index: -1, primary: null, cancelLabel: null })
  })
})

describe('vòng đời', () => {
  it('nút theo trạng thái; loại huỷ: Mới không ghi bom, Đang giao không ghi khách huỷ', () => {
    expect(shopActions('new')).toEqual(['confirm', 'ship', 'complete', 'cancel'])
    expect(shopActions('shipping')).toEqual(['complete', 'cancel'])
    expect(shopActions('done')).toEqual([])
    expect(cancelKinds('new')).toEqual(['customer', 'shop'])
    expect(cancelKinds('confirmed')).toEqual(['customer', 'bom', 'shop'])
    expect(cancelKinds('shipping')).toEqual(['bom', 'shop'])
  })
  it('mô tả yêu cầu và nhật ký', () => {
    expect(requestText({ kind: 'update', payload: { address: '9 Hàng Bài' } })).toBe('Sửa địa chỉ: 9 Hàng Bài')
    expect(requestText({ kind: 'cancel', payload: { reason: 'Không nhận' } })).toBe('Huỷ đơn — Không nhận (duyệt = khách bom)')
    expect(eventText({ kind: 'cancelled', side: 'shop', actorName: 'Lan', data: { kindLabel: 'Khách bom hàng', reason: 'Không nghe máy' } })).toBe('Lan: Huỷ (Khách bom hàng) — Không nghe máy')
    expect(eventText({ kind: 'request_resolved', side: 'shop', actorName: null, data: { accepted: false } })).toBe('Shop: Từ chối yêu cầu')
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
    const draft = buildDraft(t, { businessDate: '2026-12-10', shiftId: 's' } as never, { mode: 'cash', cashGiven: 4_000_000 } as never)
    expect(draft).toMatchObject({ onlineOrderId: 'ol-1', saleSource: 'FB' })
  })
})

// [2026-12-11 02:38 PM Võ Hoàng] NGHIEM-THU — NT-BH-114: Hẹn lại đơn online (đóng góp)
describe('hẹn lại', () => {
  it('chỉ đơn Mới / Đã xác nhận', () => {
    expect(canReschedule('new')).toBe(true)
    expect(canReschedule('confirmed')).toBe(true)
    expect(canReschedule('shipping')).toBe(false)
    expect(canReschedule('done')).toBe(false)
    expect(canReschedule('cancelled')).toBe(false)
  })

  it('giờ hẹn: bắt buộc, hợp lệ, sau lúc này → ISO có múi giờ', () => {
    const now = new Date(2026, 11, 11, 14, 0)
    expect(appointmentIso('', now)).toEqual({ error: 'Chọn giờ hẹn.' })
    expect(appointmentIso('không phải giờ', now)).toEqual({ error: 'Giờ hẹn không hợp lệ.' })
    expect(appointmentIso('2026-12-11T13:59', now)).toEqual({ error: 'Giờ hẹn phải sau lúc này.' })
    expect(appointmentIso('2026-12-11T14:00', now)).toEqual({ error: 'Giờ hẹn phải sau lúc này.' })
    const ok = appointmentIso('2026-12-11T16:30', now)
    expect(ok).toEqual({ iso: new Date(2026, 11, 11, 16, 30).toISOString() })
  })

  it('dòng giờ hẹn + nhật ký "rescheduled"', () => {
    const at = new Date(2026, 11, 12, 9, 5).toISOString()
    expect(appointmentText(null)).toBe('')
    expect(appointmentText(at, '  gọi lại  ')).toMatch(/^Hẹn 09:05 12[/-]12 — gọi lại$/)
    expect(appointmentText(at, '')).toMatch(/^Hẹn 09:05 12[/-]12$/)
    expect(eventText({ kind: 'rescheduled', side: 'shop', actorName: 'Lan', data: { at, note: 'khách bận' } })).toMatch(/^Lan: Hẹn 09:05 12[/-]12 — khách bận$/)
  })
})

// [2026-12-25 10:35 AM Võ Hoàng] NGHIEM-THU — NT-BH-145 / 146 / 147: dấu phản hồi, nguồn kèm fanpage, sửa đơn theo trạng thái, nhật ký chia đơn (đóng góp)
describe('NT-BH-145 / 146 / 147 — phản hồi khách, nguồn, chia đơn', () => {
  it('dấu "Khách vừa …" theo việc mới nhất; nhiều việc ghi (+n); không có thì trống', () => {
    expect(feedbackText({ unseen: 0, lastFeedbackKind: null })).toBe('')
    expect(feedbackText({ unseen: 1, lastFeedbackKind: 'lines_changed' })).toBe('Khách vừa sửa hàng')
    expect(feedbackText({ unseen: 3, lastFeedbackKind: 'cancelled' })).toBe('Khách vừa huỷ đơn (+2)')
    expect(feedbackText({ unseen: 1, lastFeedbackKind: 'la' })).toBe('Khách vừa phản hồi')
  })
  it('nguồn kèm fanpage / nhân viên trực page; lập tay', () => {
    expect(sourceText({ source: 'FB', pageName: 'Sữa Mẹ Bé', agentName: 'Lan' })).toBe('FB · Sữa Mẹ Bé · Lan')
    expect(sourceText({ source: 'FB', pageName: null, agentName: null })).toBe('FB')
    expect(sourceText({ source: 'FB', pageName: 'Page A', agentName: null, assignedAuto: true, assignedByName: 'Hoàng' })).toBe('FB · Page A · tự chia: Hoàng')
    expect(sourceText({ source: 'tay' })).toBe('Lập tay')
  })
  it('sửa đơn chỉ khi Mới / Đã xác nhận', () => {
    expect(['new', 'confirmed', 'shipping', 'done', 'cancelled'].map((s) => canEdit(s as never))).toEqual([true, true, false, false, false])
  })
  it('nhật ký chia / chuyển cửa hàng', () => {
    expect(eventText({ kind: 'assigned', side: 'shop', actorName: 'Điều phối', data: { from: null, to: 'CN01', note: 'Gần khách' } })).toBe('Điều phối: Chia đơn cho cửa hàng CN01 — Gần khách')
    expect(eventText({ kind: 'assigned', side: 'shop', actorName: 'Điều phối', data: { from: 'CN01', to: 'CH02' } })).toBe('Điều phối: Chuyển đơn từ cửa hàng CN01 sang CH02')
  })
})
