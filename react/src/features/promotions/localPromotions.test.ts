// [2026-12-25 Võ Hoàng] G7 — khuyến mãi tại chỗ của shop nguồn `local`: tính bằng luật Core chép, cùng khuôn kết quả Core (đóng góp)
import { beforeEach, describe, expect, it, vi } from 'vitest'
import type { Product } from '@/api/types'
import type { InvoiceTab } from '@/features/cart/cartLogic'

const requestMock = vi.fn()
vi.mock('@/api/client', async (importOriginal) => ({ ...(await importOriginal<typeof import('@/api/client')>()), request: (...a: unknown[]) => requestMock(...a) }))

import { coreEvaluateBody, coreOutcome } from './corePromotions'
import { evaluateLocal, fetchLocalPromo, loadLocalPromo, normalizeLocalPromo, type LocalPromoData } from './localPromotions'
import { applyPromoLimits } from './promoLimits'
import { priceTab } from './pricing'

const product = (sku: string) => ({ id: sku, sku, name: sku, unitName: 'Hộp', taxRate: 8, price: 0 }) as unknown as Product
const bySku = new Map(['SUA400', 'BINH01', 'SUA900'].map((s) => [s, product(s)]))
const tab = (lines: { sku: string; qty: number; price: number; ratio?: number }[]) => ({
  id: 't1', no: 1, note: '',
  lines: lines.map((l, i) => ({ lineId: `l${i + 1}`, product: bySku.get(l.sku), unit: 'Hộp', ratio: l.ratio ?? 1, unitPrice: l.price, qty: l.qty })),
}) as unknown as InvoiceTab

const def = (policyKey: string, ruleContract: string, params: unknown, over: Record<string, unknown> = {}) => ({
  policyKey, policyId: `ban-hang:${policyKey}`, version: 1, ruleContract, ownerModule: 'ban-hang', store: 'inline', scope: {},
  effectiveFrom: '2026-12-01', effectiveTo: null, contentHash: `h-${policyKey}`, params, ...over,
})
const MUA2 = def('KM-SUA400', 'sale.promo.buy_x_get_y@2', { buy: { items: [{ sku: 'SUA400', qty: 2 }], mode: 'each' }, get: { options: [{ sku: 'BINH01', qty: 1 }], choose: 1 }, repeat: true })
const GIAM = def('KM-SUA900', 'sale.promo.price_lines@2', { lines: [{ sku: 'SUA900', pct: 10 }] })
const data: LocalPromoData = { items: [MUA2, GIAM], availability: {}, version: 'g7-abc' }
const at = { time: '10:00', weekday: 5 }

beforeEach(() => {
  requestMock.mockReset()
  localStorage.clear()
})

describe('Khuyến mãi tại chỗ (G7)', () => {
  it('Mua 2 SUA400 tặng 1 BINH01: tính ngay trên máy, không gọi kế toán; quà mang chương trình + bản + băm', () => {
    const body = coreEvaluateBody(tab([{ sku: 'SUA400', qty: 4, price: 216_000 }]), 'CN01', '2026-12-25', at)
    const r = evaluateLocal(data, body)
    expect(requestMock).not.toHaveBeenCalled()
    expect(r.gifts).toEqual([{ sku: 'BINH01', qty: 2, isGift: true, policyRef: { key: 'KM-SUA400', version: 1, line: 'gift' } }])
    expect(r.policyRefs).toEqual([{ key: 'KM-SUA400', version: 1, hash: 'h-KM-SUA400', policyId: 'ban-hang:KM-SUA400' }])
    const c = coreOutcome(r, (s) => bySku.get(s))
    expect(c.outcome.gifts[0]).toMatchObject({ sku: 'BINH01', qty: 2, key: 'core:KM-SUA400:BINH01' })
    expect(c.refs.gifts['core:KM-SUA400:BINH01']).toEqual({ key: 'KM-SUA400', version: 1, line: 'gift' })
  })

  it('giảm % theo ĐVT lớn: quy về đơn vị nhỏ nhất như thân gửi Core; tiền giảm chảy vào giá đơn', () => {
    const t = tab([{ sku: 'SUA900', qty: 1, price: 1_800_000, ratio: 2 }])
    const r = evaluateLocal(data, coreEvaluateBody(t, 'CN01', '2026-12-25', at))
    expect(r.discounts).toEqual([expect.objectContaining({ lineKey: 'l1', sku: 'SUA900', qty: 2, amount: 180_000 })])
    const c = coreOutcome(r, (s) => bySku.get(s))
    const priced = priceTab(t, c.outcome, (s) => bySku.get(s), c.refs)
    expect(priced.promoDiscount).toBe(180_000)
    expect(priced.totals.total).toBe(1_620_000)
  })

  it('hạn mức còn 1 quà: máy kẹp tặng tới phần còn lại (chốt 04/12) trước khi gửi', () => {
    const t = tab([{ sku: 'SUA400', qty: 4, price: 216_000 }])
    const c = coreOutcome(evaluateLocal(data, coreEvaluateBody(t, 'CN01', '2026-12-25', at)), (s) => bySku.get(s))
    const priced = priceTab(t, c.outcome, (s) => bySku.get(s), c.refs)
    const lim = applyPromoLimits(priced, [{ policyKey: 'KM-SUA400', gift: { remaining: 1 }, discountQty: { remaining: null } }])
    const gifts = lim.priced.lines.filter((l) => l.gift)
    expect(gifts.reduce((s, g) => s + g.qty, 0)).toBe(1)
    expect(lim.notes.length).toBeGreaterThan(0)
  })

  it('chương trình bán BH12 hết hạn mức shop (availability từ WP) → bỏ qua kèm lý do như Core', () => {
    const ct = def('CT-QUA', 'sale.program.gift@1', { sku: 'SUA400', buyQty: 2, giftSku: 'BINH01', giftQty: 1 }, { store: 'module' })
    const r = evaluateLocal({ ...data, items: [ct], availability: { 'CT-QUA': { skip: 'cửa hàng CN01 đã hết hạn mức chương trình CT-QUA (đã dùng 3 / 3)' } } },
      coreEvaluateBody(tab([{ sku: 'SUA400', qty: 2, price: 216_000 }]), 'CN01', '2026-12-25', at))
    expect(r.gifts).toEqual([])
    expect(r.skipped).toEqual([expect.objectContaining({ key: 'CT-QUA', reason: 'cửa hàng CN01 đã hết hạn mức chương trình CT-QUA (đã dùng 3 / 3)' })])
  })

  it('thu ngân bỏ tick: chỉ tính chương trình còn tick (policies) như Core', () => {
    const body = coreEvaluateBody(tab([{ sku: 'SUA400', qty: 2, price: 216_000 }, { sku: 'SUA900', qty: 1, price: 900_000 }]), 'CN01', '2026-12-25', at, ['KM-SUA900'])
    const r = evaluateLocal(data, body)
    expect(r.gifts).toEqual([])
    expect(r.discounts.map((d) => d.policyRef.key)).toEqual(['KM-SUA900'])
  })

  it('tải bộ chương trình từ WP rồi lưu máy; WP lỗi → dùng bản đã lưu; chưa lưu thì báo lỗi', async () => {
    requestMock.mockResolvedValueOnce({ data: { items: [MUA2], availability: {}, version: 'g7-1', syncedAt: '2026-12-25T01:00:00Z' } })
    expect((await fetchLocalPromo('CN01')).version).toBe('g7-1')
    expect(requestMock).toHaveBeenCalledWith('/pos/promotions', expect.objectContaining({ query: { branch: 'CN01' } }))
    expect(loadLocalPromo('CN01')?.items).toHaveLength(1)
    requestMock.mockRejectedValueOnce(new Error('mất mạng'))
    expect((await fetchLocalPromo('CN01')).version).toBe('g7-1')
    requestMock.mockRejectedValueOnce(new Error('mất mạng'))
    await expect(fetchLocalPromo('CN02')).rejects.toThrow('mất mạng')
  })

  it('khuôn trả về sai → không nhận', () => {
    expect(normalizeLocalPromo({ items: 'x' })).toBeNull()
    expect(normalizeLocalPromo(null)).toBeNull()
    expect(normalizeLocalPromo({ items: [], availability: [] })).toEqual({ items: [], availability: {}, version: '', syncedAt: null })
  })
})

// [2026-12-30 Võ Hoàng] G7 — chương trình phạm vi nhóm / lọc HSD: máy điền nhóm / lô từ dữ liệu website như Core (đóng góp)
describe('Khuyến mãi tại chỗ — nhóm / nhãn / lô (G7, 30/12)', () => {
  const NHOM = def('KM-NHOM', 'sale.promo.price_lines@2', { priority: 0, exclusive: false, legalCapPct: 50, basis: 'qty', scope: { groupCodes: ['SUA-BOT'] }, lines: [{ sku: 'SUA900', pct: 10 }] })
  const body = () => coreEvaluateBody(tab([{ sku: 'SUA900', qty: 1, price: 100_000 }]), 'CN01', '2026-12-25', at)
  it('chưa có nhóm (website chưa kéo) → bỏ qua chương trình nhóm như trước', () => {
    const r = evaluateLocal({ items: [NHOM], availability: {}, version: 'v' }, body())
    expect(r.discounts).toEqual([])
  })
  it('có nhóm: mã thuộc nhóm con của SUA-BOT → áp; mã ngoài bảng tra → không áp', () => {
    const d = normalizeLocalPromo({ items: [NHOM], availability: {}, version: 'v', classes: { SUA900: { g: ['SUA-BOT-1', 'SUA-BOT'], b: 'VNM' } }, lots: null })!
    expect(d.classes).toEqual({ SUA900: { g: ['SUA-BOT-1', 'SUA-BOT'], b: 'VNM' } })
    expect(evaluateLocal(d, body()).discounts.map((x) => x.amount)).toEqual([10_000])
    expect(evaluateLocal({ ...d, classes: {} }, body()).discounts).toEqual([])
  })
  it('khuôn lạ của classes / lots → coi như chưa kéo', () => {
    const d = normalizeLocalPromo({ items: [], availability: {}, version: 'v', classes: [1], lots: 'x' })!
    expect(d.classes).toBeNull()
    expect(d.lots).toBeNull()
    expect(normalizeLocalPromo({ items: [], availability: {}, version: 'v', lots: [{ sku: 'A', lotNo: 'L1', expDate: '2027-01-01', qty: '3' }, { sku: 1 }] })!.lots)
      .toEqual([{ sku: 'A', lotNo: 'L1', expDate: '2027-01-01', qty: 3 }])
  })
})
