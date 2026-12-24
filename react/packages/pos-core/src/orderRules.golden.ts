import { checkOrderDraft, type RuleContext, type RuleDraft, type RuleItem, type RuleLine, type RuleResult } from './orderRules'
import { lineNet } from './cart'
import { toVnd } from './money'

// [2026-12-24 Võ Hoàng] G5 — bộ sinh ~1.000 GIỎ MẪU cho luật kiểm đơn (chốt Q8 + quyết định 24/12 ý 6) (đóng góp)
//
// Dữ liệu SINH TỪ HẠT GIỐNG CỐ ĐỊNH theo mẫu giỏ hay gặp ở quầy (một mã nhiều ĐVT, giảm %, giảm tiền, quà chương trình, quà tay,
// chia tiền, thiếu tiền, giá đổi, thuế chưa khai…). Mã hàng SP001…, tên "Mặt hàng mẫu N", không có khách / SĐT / mã thật nào:
// KHÔNG chép dữ liệu khách hay đơn thật vào repo.
//
// Kết quả mong đợi do bản TS tính (orderRules.ts) rồi đóng băng vào tests/golden-carts/gio-mau.json; PHP phải ra đúng như vậy.

export const GOLDEN_SEED = 20261224
export const GOLDEN_COUNT = 1000

export type GoldenCart = { id: string; ctx: Omit<RuleContext, 'catalog'>; draft: RuleDraft; expected: RuleResult }
export type GoldenFile = { version: 1; seed: number; note: string; catalog: Record<string, RuleItem>; carts: GoldenCart[] }

/** mulberry32: số giả ngẫu nhiên tái lập được theo hạt giống. */
function rng(seed: number) {
  let a = seed >>> 0
  const next = () => {
    a = (a + 0x6d2b79f5) >>> 0
    let t = a
    t = Math.imul(t ^ (t >>> 15), t | 1)
    t ^= t + Math.imul(t ^ (t >>> 7), t | 61)
    return ((t ^ (t >>> 14)) >>> 0) / 4294967296
  }
  return {
    next,
    int: (lo: number, hi: number) => lo + Math.floor(next() * (hi - lo + 1)),
    pick: <T>(xs: readonly T[]): T => xs[Math.floor(next() * xs.length)]!,
    chance: (p: number) => next() < p,
  }
}

const UNIT_SETS: readonly (readonly [string, number][])[] = [
  [['Hộp', 1]],
  [['Hộp', 1], ['Lốc', 4], ['Thùng', 48]],
  [['Lon', 1], ['Thùng', 24]],
  [['Gói', 1], ['Bịch', 10]],
  [['Chai', 1], ['Lốc', 6], ['Thùng', 24]],
  [['Hũ', 1]],
  [['Hộp', 1], ['Thùng', 12]],
  [['Cái', 1], ['Vỉ', 4]],
]
const TAX = [0, 5, 8, 8, 10, 10, 10] as const
const BASE_PRICES = [6500, 7000, 12500, 15000, 23500, 32000, 45000, 99000, 216000, 333333, 415000, 648000, 1199000] as const

export function goldenCatalog(seed = GOLDEN_SEED): Record<string, RuleItem> {
  const r = rng(seed)
  const out: Record<string, RuleItem> = {}
  for (let i = 1; i <= 40; i++) {
    const sku = `SP${String(i).padStart(3, '0')}`
    const set = r.pick(UNIT_SETS)
    const base = r.pick(BASE_PRICES) + (r.chance(0.2) ? r.int(1, 999) : 0)
    const units = set.map(([unit, ratio], k) => ({
      unit,
      ratio,
      // Giá ĐVT lớn có khi rẻ hơn tỉ lệ (giá thùng), có khi chưa khai.
      price: k > 0 && r.chance(0.1) ? null : ratio === 1 ? base : Math.round((base * ratio * (r.chance(0.5) ? 0.95 : 1)) / 100) * 100,
    }))
    out[sku] = {
      sku,
      taxRate: i % 17 === 0 ? null : r.pick(TAX),
      sellable: i % 19 !== 0,
      units,
    }
  }
  return out
}

/** Biến tên ĐVT kiểu thu ngân gõ (hoa / thường, khoảng trắng hai đầu) — luật so không phân biệt. */
function unitVariant(r: ReturnType<typeof rng>, name: string): string {
  if (r.chance(0.85)) return name
  return r.pick([name.toUpperCase(), name.toLowerCase(), ` ${name} `])
}

function makeLine(r: ReturnType<typeof rng>, catalog: Record<string, RuleItem>, n: number): RuleLine {
  const skus = Object.keys(catalog)
  const sku = r.chance(0.02) ? 'SP999' : r.pick(skus)
  const item = catalog[sku]
  const unit = item ? r.pick(item.units) : { unit: 'Hộp', ratio: 1, price: 10000 }
  const qty = r.chance(0.02) ? r.pick([0, -1, 0.5]) : r.chance(0.08) ? r.int(5, 60) : r.int(1, 4)
  const price = unit.price ?? 0
  const line: RuleLine = {
    lineId: `L${n}`,
    sku,
    unitName: r.chance(0.01) ? 'Kiện' : unitVariant(r, unit.unit),
    unitQty: qty,
    clientUnitPrice: r.chance(0.05) ? price + r.pick([-1000, 1, 500]) : price,
  }
  const kind = r.next()
  if (kind < 0.12) {
    // Quà: chương trình / mã khuyến mãi / quà tay / thiếu căn cứ.
    line.isGift = true
    line.clientUnitPrice = 0
    const g = r.next()
    if (g < 0.5) line.policyRef = { key: `CT${r.int(1, 9)}`, version: r.int(1, 3), line: 'gift' }
    else if (g < 0.7) line.promotionId = r.int(1, 500)
    else if (g < 0.9) {
      line.giftKey = `tay:L${n}`
      if (r.chance(0.8)) line.manualReason = 'Khách quen'
    }
    if (r.chance(0.03)) line.promoDiscount = 1000
  } else if (kind < 0.24) {
    // Giảm tay: tiền / phần trăm (có % ra nửa đồng), đôi khi vượt hoặc thiếu lý do.
    const gross = toVnd(price * Math.max(qty, 0))
    line.manualDiscount = r.chance(0.5)
      ? { kind: 'percent', value: r.pick([5, 7.5, 10, 12.5, 33, 100, 120]) }
      : { kind: 'amount', value: r.chance(0.1) ? gross + 1000 : Math.floor(gross * r.pick([0.05, 0.1, 0.3])) }
    if (r.chance(0.85)) line.manualReason = r.pick(['Hàng móp', 'Khách quen', 'Cận date'])
    if (r.chance(0.04)) line.promoDiscount = 2000
  } else if (kind < 0.4) {
    // Giảm theo chương trình (Core đã tính promoDiscount).
    const gross = toVnd(price * Math.max(qty, 0))
    line.promoDiscount = r.chance(0.05) ? gross + 1 : Math.round(gross * r.pick([0.05, 0.1, 0.15, 0.2]))
    if (r.chance(0.92)) line.policyRef = { key: `CT${r.int(1, 9)}`, version: r.int(1, 3), line: 'discount' }
    if (r.chance(0.15)) line.promoQty = r.chance(0.2) ? qty * unit.ratio + 1 : Math.max(0, qty * unit.ratio - 1)
  }
  return line
}

/** Tổng máy tính được theo cùng cách máy bán (lineNet) — để giỏ "đúng" có clientTotal khớp. */
function expectedClientTotal(lines: readonly RuleLine[], catalog: Record<string, RuleItem>): number {
  let t = 0
  for (const l of lines) {
    if (l.isGift) continue
    const item = catalog[l.sku]
    const unit = item?.units.find((u) => u.unit.toLowerCase() === l.unitName.trim().toLowerCase())
    if (!unit || unit.price === null || !(l.unitQty > 0)) continue
    const d = l.manualDiscount ?? ((l.promoDiscount ?? 0) > 0 ? { kind: 'amount' as const, value: l.promoDiscount! } : undefined)
    t += lineNet({ unitPrice: unit.price, qty: l.unitQty, ...(d ? { manualDiscount: d } : {}) })
  }
  return t
}

export function goldenCarts(seed = GOLDEN_SEED, count = GOLDEN_COUNT): GoldenFile {
  const catalog = goldenCatalog(seed)
  const r = rng(seed + 1)
  const carts: GoldenCart[] = []
  for (let i = 1; i <= count; i++) {
    const n = r.chance(0.03) ? 0 : r.int(1, 6)
    const lines = Array.from({ length: n }, (_, k) => makeLine(r, catalog, k + 1))
    const due = expectedClientTotal(lines, catalog)
    const clientTotal = r.chance(0.06) ? due + r.pick([-1, 1, 1000]) : due
    const pk = r.next()
    let payment: RuleDraft['payment']
    if (pk < 0.62) payment = { mode: 'cash', cashGiven: r.chance(0.08) ? Math.max(0, due - r.int(1, 5000)) : due + r.pick([0, 0, 500, 2000, 50000]) }
    else if (pk < 0.72) payment = { mode: 'cash', cashGiven: due, debt: r.pick([1000, 0]) }
    else if (pk < 0.84) {
      const a = Math.floor(due / 2)
      payment = r.chance(0.7)
        ? { mode: 'split', parts: [{ method: 'TM', amount: a }, { method: r.chance(0.6) ? 'TM2' : 'CK', amount: due - a + (r.chance(0.15) ? 1 : 0) }] }
        : { mode: 'split', parts: [{ method: 'TM', amount: due }] }
    } else if (pk < 0.92) payment = { mode: 'qr' }
    else payment = { mode: 'credit' }
    const draft: RuleDraft = {
      lines,
      payment,
      clientTotal,
      ...(r.chance(0.04) ? { reservedCode: r.pick(['BH2612000001', 'TL2612000007', 'CN01BT10042']) } : {}),
      ...(r.chance(0.03) ? { loyalty: { redeem: ['lp_1_SP001'] } } : {}),
      ...(r.chance(0.03) ? { shipCollect: { amount: 20000 } } : {}),
    }
    const ctx: GoldenCart['ctx'] = {
      allowManual: r.chance(0.7),
      cashMethods: r.chance(0.03) ? [] : r.chance(0.3) ? ['TM', 'TM2'] : ['TM'],
      minTotal: r.chance(0.05) ? 100000 : 0,
    }
    carts.push({ id: `G${String(i).padStart(4, '0')}`, ctx, draft, expected: checkOrderDraft(draft, { ...ctx, catalog }) })
  }
  return {
    version: 1,
    seed,
    note: 'Giỏ mẫu sinh tự động (orderRules.golden.ts) — mã hàng / tên giả, không có dữ liệu khách thật. Sửa luật thì chạy lại: UPDATE_GOLDEN=1 npx vitest run packages/pos-core/src/orderRules.golden.test.ts',
    catalog,
    carts,
  }
}
