// [2026-11-28 09:00 PM Võ Hoàng] Điểm dự kiến trên máy bán khớp máy chủ: làm tròn xuống TỪNG chương trình rồi cộng (thử giao diện 28/11: +58 ≠ 57) (đóng góp)
import { describe, expect, it } from 'vitest'
import { calculateEarnPoints, type LoyaltyPolicy } from './engine'

const pol = (id: number, rules: Record<string, unknown>): LoyaltyPolicy => ({
  id, code: `P${id}`, title: `CT ${id}`, type: 1, priority: id, status: 1, autoApply: true, startDate: 0, endDate: 0, applyToBlogIds: [], rules,
})
const settings = { enablePosEarn: true, enablePosRedeem: true, enableTierMultiplier: true, minRedeemPoints: 0, pointLabel: 'điểm' }
const tiers = [{ key: 'gold', name: 'Vàng', minPoints: 0, multiplier: 1.5 }]

describe('calculateEarnPoints — làm tròn xuống từng chương trình', () => {
  it('hai chương trình 43,5 + 13,5 → 56 (không phải 57)', () => {
    // 29.000đ: CT1 29 × 1,5 = 43,5 → 43 ; CT2 9 × 1,5 = 13,5 → 13 ; cộng số lẻ trước rồi mới làm tròn sẽ ra 57
    const r = calculateEarnPoints(
      { settings, tiers, policies: [pol(1, { earn_rate: 1, earn_unit: 1000 }), pol(2, { earn_rate: 1, earn_unit: 3000 })] },
      { storeId: 2, now: 1_800_000_000, orderTotal: 29_000, tierKey: 'gold', items: [] },
    )
    expect(r.details.map((d) => d.points)).toEqual([43, 13])
    expect(r.totalPoints).toBe(56)
  })

  it('chương trình chỉ ra dưới 1 điểm thì không tích', () => {
    const r = calculateEarnPoints(
      { settings, tiers: [], policies: [pol(1, { earn_rate: 0.5, earn_unit: 1000 })] },
      { storeId: 2, now: 1_800_000_000, orderTotal: 1_000, tierKey: undefined, items: [] },
    )
    expect(r.totalPoints).toBe(0)
    expect(r.details).toEqual([])
  })
})
