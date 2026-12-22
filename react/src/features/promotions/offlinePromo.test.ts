import 'fake-indexeddb/auto'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { posDb } from '@/infrastructure/posDb'
import type { CoreEvaluate } from './corePromotions'
import {
  PROMO_CACHE_MAX_AGE_MS, cartPromoKey, noPromo, offlinePromoNote, recallPromo, refreshPolicySnapshot, rememberPromo, resetOfflinePromoMemory, usableEntry, type PolicySnapshot,
} from './offlinePromo'

// [2026-12-01 02:15 PM Võ Hoàng] NT-BH-077 (L3): khuyến mại khi mất mạng — kết quả Core lưu theo giỏ, bản chiếu chính sách có phiên bản (đóng góp)

const { fakeBoot, policyRequest } = vi.hoisted(() => ({ fakeBoot: { blogId: 2 }, policyRequest: vi.fn() }))
vi.mock('@/infrastructure/posBoot', async importOriginal => ({
  ...await importOriginal<typeof import('@/infrastructure/posBoot')>(), BOOT: fakeBoot,
}))
vi.mock('@/api/client', async importOriginal => ({
  ...await importOriginal<typeof import('@/api/client')>(), request: policyRequest,
}))

const DAY = '2026-12-01'
const body = (time: string, qty = 2) => ({ docDate: DAY, branchCode: 'CN02', channel: 'GAN_SHOP', at: { time, weekday: 2 }, orderType: 'retail', lines: [{ lineKey: 'l1', sku: 'KUN', qty, price: 50_000 }] })
const result: CoreEvaluate = {
  applied: [{ policyRef: { key: 'KM1', version: 3, hash: 'h3' }, explain: 'giảm 10.000' }], skipped: [],
  policyRefs: [{ key: 'KM1', version: 3, hash: 'h3', policyId: 'p1' }], gifts: [{ sku: 'R1Q', qty: 1, policyRef: { key: 'KM1', version: 3, line: 'gift' } }],
  discounts: [{ lineKey: 'l1', sku: 'KUN', qty: 2, amount: 10_000, policyRef: { key: 'KM1', version: 3, line: 'discount' } }],
}
const snap = (version: number): PolicySnapshot => ({ branch: 'CN02', day: DAY, etag: `e${version}`, fetchedAt: 0, items: [{ key: 'KM1', version, hash: `h${version}`, effectiveFrom: DAY, effectiveTo: null }] })

beforeEach(async () => {
  resetOfflinePromoMemory()
  await posDb.kv.clear()
})

describe('NT-BH-077 L3 — khuyến mại khi mất mạng', () => {
  it('khoá giỏ không gồm giờ:phút (sang phút mới vẫn đúng giỏ); khác số lượng là giỏ khác', () => {
    expect(cartPromoKey(body('10:05'))).toBe(cartPromoKey(body('10:06')))
    expect(cartPromoKey(body('10:05'))).not.toBe(cartPromoKey(body('10:05', 3)))
  })

  it('kết quả lưu dùng được: cùng ngày, ≤ 60 phút, chương trình còn cùng bản trong bản chiếu', () => {
    const e = { day: DAY, savedAt: 1_000_000, result }
    expect(usableEntry(e, DAY, 1_000_000 + 59 * 60_000, snap(3))).toBe(true)
    expect(usableEntry(e, DAY, 1_000_000 + PROMO_CACHE_MAX_AGE_MS + 1, snap(3))).toBe(false)
    expect(usableEntry(e, '2026-12-02', 1_000_001, snap(3))).toBe(false)
    expect(usableEntry(e, DAY, 1_000_001, snap(4))).toBe(false)
    expect(usableEntry(e, DAY, 1_000_001, null)).toBe(true)
  })

  it('lưu rồi gọi lại khi mất mạng (kể cả sau khi tải lại trang — đọc IndexedDB): đúng giỏ → kết quả + nguồn cache; giỏ khác → không có', async () => {
    const t = Date.now()
    await rememberPromo(body('10:05'), result, t)
    resetOfflinePromoMemory()
    const hit = await recallPromo(body('10:07'), t + 120_000)
    expect(hit?.discounts.map((d) => d.amount)).toEqual([10_000])
    expect(hit?.gifts.map((g) => g.sku)).toEqual(['R1Q'])
    expect(hit?.offline).toMatchObject({ source: 'cache', evaluatedAt: new Date(t).toISOString() })
    expect(await recallPromo(body('10:07', 3), t + 120_000)).toBeNull()
    expect(await recallPromo(body('11:30'), t + PROMO_CACHE_MAX_AGE_MS + 1)).toBeNull()
  })

  it('không tính được → không áp gì, giỏ báo rõ; kết quả lưu → báo giờ tính', () => {
    expect(noPromo()).toMatchObject({ discounts: [], gifts: [], offline: { source: 'none' } })
    expect(offlinePromoNote({ source: 'none' })).toContain('chưa tính được khuyến mại')
    expect(offlinePromoNote({ source: 'cache', evaluatedAt: new Date(2026, 11, 1, 10, 5).toISOString() })).toContain('lúc 10:05 (mất mạng)')
    expect(offlinePromoNote({ source: 'core' })).toBeNull()
    expect(offlinePromoNote(undefined)).toBeNull()
  })
  it('isolates results and snapshots by WordPress site and branch after reload', async () => {
    const t = Date.now()
    const cn02 = body('10:05')
    const cn03 = { ...cn02, branchCode: 'CN03' }
    const policy = (version: number) => ({
      data: { etag: 'e' + version, items: [{ policyKey: 'KM1', version, contentHash: 'h' + version, effectiveFrom: DAY, effectiveTo: null }] },
    })
    policyRequest.mockResolvedValueOnce(policy(3)).mockResolvedValueOnce(policy(4)).mockRejectedValue(new Error('offline'))
    await refreshPolicySnapshot('CN02', DAY, t)
    await rememberPromo(cn02, result, t)
    await refreshPolicySnapshot('CN03', DAY, t)
    resetOfflinePromoMemory()
    await expect(recallPromo(cn02, t + 1)).resolves.toMatchObject({ offline: { policiesEtag: 'e3' } })
    await expect(recallPromo(cn03, t + 1)).resolves.toBeNull()
    await expect(refreshPolicySnapshot('CN03', DAY, t + 1)).resolves.toMatchObject({ etag: 'e4' })
    await expect(refreshPolicySnapshot('CN03', '2026-12-02', t + 1)).resolves.toBeNull()

    fakeBoot.blogId = 3
    await expect(recallPromo(cn02, t + 1)).resolves.toBeNull()
    await expect(refreshPolicySnapshot('CN02', DAY, t + 1)).resolves.toBeNull()
    fakeBoot.blogId = 2
    await expect(recallPromo(cn02, t + 1)).resolves.toMatchObject({ offline: { policiesEtag: 'e3' } })
  })

})
