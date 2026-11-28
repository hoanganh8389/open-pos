import fs from 'node:fs'
import path from 'node:path'
import { describe, expect, it } from 'vitest'
import { calculateEarnPoints, defaultTierKey, rewardsForCustomer, type LoyaltyPolicy, type LoyaltySettings, type LoyaltyTier } from './engine'

// Engine điểm TS so với CHÍNH engine PHP (scripts/doi-chieu-diem): 14 chính sách × 400 đơn. Sửa PHP thì chạy lại hai
// script để cập nhật số kỳ vọng.

type Case = { id: number; storeId: number; orderTotal: number; items: { sku: string; qty: number }[]; tierKey: string | null; points: number; enableTierMultiplier: boolean }
type Data = { nowWall: number; tiers: LoyaltyTier[]; settings: LoyaltySettings; policies: LoyaltyPolicy[]; cases: Case[] }
type PhpRow = {
  id: number
  earn: { total_points: number; multiplier?: number; details: Record<string, unknown>[] }
  rewards?: Record<string, unknown>[]
  tierKey?: string
}

const dir = path.resolve('scripts/doi-chieu-diem')
const data = JSON.parse(fs.readFileSync(path.join(dir, 'cases.json'), 'utf8')) as Data
const php = new Map((JSON.parse(fs.readFileSync(path.join(dir, 'php-results.json'), 'utf8')) as PhpRow[]).map((r) => [r.id, r]))
// Chính sách có ngày dạng unix thật; PHP lọc theo time() lúc chạy (các mốc mẫu cách xa hiện tại).
const NOW = Math.floor(Date.now() / 1000)

describe('engine điểm khớp engine PHP (400 đơn)', () => {
  it('điểm tích: tổng, hệ số hạng, từng chính sách (thứ tự, điểm, mô tả)', () => {
    const diffs: string[] = []
    for (const c of data.cases) {
      const r = calculateEarnPoints(
        { settings: { ...data.settings, enableTierMultiplier: c.enableTierMultiplier }, tiers: data.tiers, policies: data.policies },
        { storeId: c.storeId, now: NOW, orderTotal: c.orderTotal, tierKey: c.tierKey, items: c.items },
      )
      // [2026-11-28 09:00 PM Võ Hoàng] NT-BH-059: điểm từng chương trình làm tròn XUỐNG (PHP cũ giữ số lẻ) — quy kết quả PHP theo
      // quy tắc mới rồi so; chương trình chỉ ra số lẻ < 1 điểm thì không còn trong danh sách (đóng góp)
      const raw = php.get(c.id)!.earn
      const floored = raw.details.map((d) => ({ ...d, points: Math.floor(Number(d.points) + 1e-9) })).filter((d) => d.points > 0)
      const p = { ...raw, total_points: floored.reduce((t, d) => t + d.points, 0), details: floored }
      const mine = {
        total_points: r.totalPoints,
        ...(p.multiplier !== undefined ? { multiplier: r.multiplier } : {}),
        details: r.details.map((d) => ({ policy_id: d.policyId, policy_code: d.policyCode, policy_title: d.policyTitle, policy_type: d.policyType, points: d.points, description: d.description })),
      }
      if (JSON.stringify(mine) !== JSON.stringify(p)) diffs.push(`đơn ${c.id}: ${JSON.stringify(mine)} ≠ ${JSON.stringify(p)}`)
    }
    expect(diffs.slice(0, 3)).toEqual([])
  })

  it('danh mục đổi quà / voucher theo hạng: điểm cần, đủ điểm hay chưa, voucher', () => {
    const diffs: string[] = []
    let n = 0
    for (const c of data.cases.filter((x) => x.tierKey !== null)) {
      const p = php.get(c.id)!
      const tierKey = c.tierKey || defaultTierKey(data.tiers)
      expect(p.tierKey).toBe(tierKey)
      const mine = rewardsForCustomer(
        { tiers: data.tiers, policies: data.policies },
        { storeId: c.storeId, now: data.nowWall, orderTotal: c.orderTotal, tierKey, points: c.points },
      ).map((r) => ({
        index: r.index,
        policy_id: r.policyId,
        program_code: r.programCode,
        program_title: r.programTitle,
        reward_code: r.rewardCode,
        reward_type: r.rewardType,
        sku: r.sku,
        product_name: r.productName,
        quantity: r.quantity,
        points: r.points,
        base_points: r.basePoints,
        can_redeem: r.canRedeem,
        remaining_points_after: r.remainingPointsAfter,
        is_tracking: r.isTracking,
        min_tier: r.minTier,
        ...(r.voucher
          ? {
              voucher_prefix: r.voucher.prefix,
              discount_type: r.voucher.discountType,
              discount_value: r.voucher.discountValue,
              max_discount: r.voucher.maxDiscount,
              min_order_amount: r.voucher.minOrderAmount,
              expires_in_days: r.voucher.expiresInDays,
            }
          : {}),
      }))
      const theirs = (p.rewards ?? []).map((x) => {
        const out: Record<string, unknown> = {}
        for (const k of ['index', 'policy_id', 'program_code', 'program_title', 'reward_code', 'reward_type', 'sku', 'product_name', 'quantity', 'points', 'base_points', 'can_redeem', 'remaining_points_after', 'is_tracking', 'min_tier', 'voucher_prefix', 'discount_type', 'discount_value', 'max_discount', 'min_order_amount', 'expires_in_days'])
          if (k in x) out[k] = x[k]
        return out
      })
      n += theirs.length
      if (JSON.stringify(mine) !== JSON.stringify(theirs)) diffs.push(`đơn ${c.id}: ${JSON.stringify(mine).slice(0, 300)} ≠ ${JSON.stringify(theirs).slice(0, 300)}`)
    }
    expect(n).toBeGreaterThan(300)
    expect(diffs.slice(0, 3)).toEqual([])
  })
})
