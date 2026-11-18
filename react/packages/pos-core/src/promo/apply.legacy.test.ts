import fs from 'node:fs'
import path from 'node:path'
import { describe, expect, it } from 'vitest'
import { buildGifts, type GiftSaleLine } from './apply'
import type { AppliedPromotion } from './selection'

// Chia kho quà chung + số quà sửa tay so với CHÍNH code POS cũ (_calculateSharedGiftPoolAllocation, chạy bằng
// scripts/doi-chieu-kho-qua/run-legacy.mjs): 400 giỏ ngẫu nhiên. Sửa code cũ thì chạy lại script để cập nhật số kỳ vọng.

type Case = { id: number; lines: GiftSaleLine[]; applied: AppliedPromotion[]; manualQty: Record<string, number> }
const dir = path.resolve('scripts/doi-chieu-kho-qua')
const cases = JSON.parse(fs.readFileSync(path.join(dir, 'cases.json'), 'utf8')) as Case[]
const legacy = new Map((JSON.parse(fs.readFileSync(path.join(dir, 'legacy-results.json'), 'utf8')) as { id: number; qty: Record<string, number> }[]).map((r) => [r.id, r.qty]))

describe('kho quà chung khớp POS cũ', () => {
  it.each(cases.map((c) => [c.id, c] as const))('giỏ %i', (_id, c) => {
    const gifts = buildGifts(c.applied, { lines: c.lines, manualQty: c.manualQty })
    expect(Object.fromEntries(gifts.map((g) => [g.key, g.qty]))).toEqual(legacy.get(c.id))
  })
})

describe('kho quà chung', () => {
  const lines: GiftSaleLine[] = [{ key: 'L1', sku: 'BIOMIL', unitPrice: 940000, qty: 3, unitRatio: 1 }]
  const promo = (id: number, result: Record<string, unknown>): AppliedPromotion => ({
    id,
    name: `KM ${id}`,
    code: '',
    type: 'buy_x_get_y',
    priority: 1,
    allow_with_other_policies: true,
    rule_summary: '',
    rule_badges: [],
    calculated_result: result,
  })
  // Ví dụ trong code cũ: 3 lon 940.000đ = ngân sách 2.820.000đ. Quà dòng (mua 1 tặng 1) tiêu 940.000đ mỗi suất; quà
  // đơn từ 800.000đ tiêu 800.000đ mỗi suất.
  const lineGift = promo(1, { free_items: 3, gift_qty_per_time: 1, free_product_id: 11, free_product_sku: 'QUA_DONG', buy_sku: 'BIOMIL', buy_qty_required: 1, gift_pool_mode: 'shared', gift_pool_key: 'order_total_gift' })
  const orderGift = promo(2, { free_items: 3, gift_qty_per_time: 1, free_product_id: 12, free_product_sku: 'QUA_DON', gift_scope: 'order', gift_threshold: 800000, gift_pool_mode: 'shared', gift_pool_key: 'order_total_gift' })

  it('mỗi suất tiêu một phần quyền lợi bán hàng; chia xoay vòng giữa các chương trình', () => {
    const gifts = buildGifts([lineGift, orderGift], { lines })
    expect(gifts.map((g) => [g.sku, g.qty, g.cut ?? ''])).toEqual([
      ['QUA_DONG', 2, 'pool'], // 940k + 940k
      ['QUA_DON', 1, 'pool'], // 800k; còn 140k không đủ suất nào nữa
    ])
  })

  it('thu ngân hạ một suất thì suất đó được ưu tiên, phần ngân sách dư chuyển cho suất kia', () => {
    const gifts = buildGifts([lineGift, orderGift], { lines, manualQty: { '1_fixed': 1 } })
    // Quà dòng 1 suất (940k) → còn 1.880.000đ = 2 suất quà đơn (như chú thích code cũ).
    expect(gifts.map((g) => [g.sku, g.qty, g.manual ?? null])).toEqual([
      ['QUA_DONG', 1, 1],
      ['QUA_DON', 2, null],
    ])
  })

  it('sửa tay không vượt mức chương trình; 0 = không tặng; kẹp tồn sau khi chia kho', () => {
    const solo = promo(3, { free_items: 2, gift_qty_per_time: 1, free_product_id: 13, free_product_sku: 'QUA', buy_sku: 'BIOMIL', buy_qty_required: 1 })
    expect(buildGifts([solo], { lines, manualQty: { '3_fixed': 9 } })[0]!.qty).toBe(2)
    expect(buildGifts([solo], { lines, manualQty: { '3_fixed': 0 } })[0]!.qty).toBe(0)
    const g = buildGifts([solo], { lines, stock: () => 1 })[0]!
    expect([g.qty, g.cut]).toEqual([1, 'stock'])
  })

  // [2026-11-18 Võ Hoàng] NGHIEM-THU — NT-BH-028: quà cùng mã hàng bán, tồn quà ở kho quà riêng — không trừ số đang bán (đóng góp)
  it('NT-BH-028: quà cùng mã hàng bán — tồn chung trừ số đang bán; tồn kho quà riêng thì không trừ', () => {
    const same = promo(4, { free_items: 1, gift_qty_per_time: 1, free_product_id: 14, free_product_sku: 'BIOMIL', buy_sku: 'BIOMIL', buy_qty_required: 2 })
    // Tồn chung 3, giỏ đang bán 3 lon → hết chỗ cho quà.
    expect(buildGifts([same], { lines, stock: () => 3 })[0]!.qty).toBe(0)
    // Kho quà KKM có 1 lon, tách khỏi kho bán → tặng được 1.
    const g = buildGifts([same], { lines, stock: () => 1, giftStockSeparate: true })[0]!
    expect([g.qty, g.cut ?? '']).toEqual([1, ''])
    expect(buildGifts([same], { lines, stock: () => 0, giftStockSeparate: true })[0]!.cut).toBe('stock')
  })
})
