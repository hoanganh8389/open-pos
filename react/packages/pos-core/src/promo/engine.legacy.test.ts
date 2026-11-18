import fs from 'node:fs'
import path from 'node:path'
import { describe, expect, it } from 'vitest'
import { applyCoupon, getApplicablePromotions } from './engine'
import type { PromoCartItem, PromoContext, PromoLookups, PromoPolicy, PromoProduct, PromoUnitConfig } from './types'

// Engine TS so với CHÍNH engine PHP (scripts/doi-chieu-khuyen-mai): 35 chương trình mẫu × 400 giỏ ngẫu nhiên +
// 103 lần nhập mã. Sửa engine PHP thì chạy lại hai script để cập nhật số kỳ vọng.

type Data = {
  now: PromoContext['now']
  products: PromoProduct[]
  units: Record<string, PromoUnitConfig[]>
  lots: Record<string, number>
  customers: { id: number; birthday: string | null; memberLevel: string | null }[]
  policies: PromoPolicy[]
  cases: { id: number; storeId: number; orderType: string; customer?: Data['customers'][number]; items: PromoCartItem[]; cartTotal: number; coupon?: string }[]
}
type PhpRow = { id: number; promotions: unknown[]; coupon?: unknown }

const dir = path.resolve('scripts/doi-chieu-khuyen-mai')
const data = JSON.parse(fs.readFileSync(path.join(dir, 'cases.json'), 'utf8')) as Data
const php = new Map((JSON.parse(fs.readFileSync(path.join(dir, 'php-results.json'), 'utf8')) as PhpRow[]).map((r) => [r.id, r]))

const lookups: PromoLookups = {
  productById: (id) => data.products.find((p) => p.id === id),
  productBySku: (sku) => data.products.find((p) => p.sku === sku),
  units: (sku) => data.units[sku] ?? [],
  lotBatch: (code) => data.lots[code],
  // Bộ giả PHP không có bảng nhóm hàng (HCL) → engine PHP coi như không giới hạn nhóm. Nhóm hàng kiểm ở engine.test.ts.
  hclSkus: () => [],
}

/**
 * So như JSON của PHP: thứ tự khoá không quan trọng; số gần bằng (dấu phẩy động); PHP đổi SKU dạng số thành số
 * (`[120052010]`) và mảng rỗng in ra `[]` dù là danh sách theo SKU.
 */
function same(a: unknown, b: unknown, at = '$'): string | null {
  if (typeof a === 'number' || typeof b === 'number') {
    const x = Number(a)
    const y = Number(b)
    return Number.isFinite(x) && Number.isFinite(y) && Math.abs(x - y) <= 1e-6 * Math.max(1, Math.abs(y)) ? null : `${at}: ${JSON.stringify(a)} ≠ ${JSON.stringify(b)}`
  }
  const empty = (v: unknown) => (Array.isArray(v) && v.length === 0) || (v !== null && typeof v === 'object' && !Array.isArray(v) && Object.keys(v).length === 0)
  if (empty(a) && empty(b)) return null
  if (Array.isArray(a) && Array.isArray(b)) {
    if (a.length !== b.length) return `${at}: độ dài ${a.length} ≠ ${b.length}`
    for (let i = 0; i < a.length; i++) {
      const d = same(a[i], b[i], `${at}[${i}]`)
      if (d) return d
    }
    return null
  }
  if (a && b && typeof a === 'object' && typeof b === 'object') {
    const ka = Object.keys(a).sort()
    const kb = Object.keys(b).sort()
    if (ka.join() !== kb.join()) return `${at}: khoá ${ka.join(',')} ≠ ${kb.join(',')}`
    for (const k of ka) {
      const d = same((a as Record<string, unknown>)[k], (b as Record<string, unknown>)[k], `${at}.${k}`)
      if (d) return d
    }
    return null
  }
  return a === b ? null : `${at}: ${JSON.stringify(a)} ≠ ${JSON.stringify(b)}`
}

function contextOf(c: Data['cases'][number]): PromoContext {
  return {
    storeId: c.storeId,
    now: data.now,
    cartTotal: c.cartTotal,
    orderType: c.orderType,
    ...(c.customer ? { customer: c.customer } : {}),
    items: c.items,
  }
}

describe('engine khuyến mãi khớp engine PHP', () => {
  it('chương trình tự áp: 400 giỏ', () => {
    const diffs: string[] = []
    for (const c of data.cases) {
      const d = same(getApplicablePromotions(data.policies, contextOf(c), lookups), php.get(c.id)!.promotions, `giỏ ${c.id}`)
      if (d) diffs.push(d)
    }
    expect(diffs.slice(0, 5)).toEqual([])
  })

  it('nhập mã (voucher, VIP, mã tay, mã sai)', () => {
    const diffs: string[] = []
    let n = 0
    for (const c of data.cases.filter((x) => x.coupon)) {
      n++
      const r = applyCoupon(data.policies, c.coupon!, contextOf(c), lookups)
      const d = same(typeof r === 'string' ? { error: r } : r, php.get(c.id)!.coupon, `mã ${c.coupon} giỏ ${c.id}`)
      if (d) diffs.push(d)
    }
    expect(n).toBeGreaterThan(50)
    expect(diffs.slice(0, 5)).toEqual([])
  })
})
