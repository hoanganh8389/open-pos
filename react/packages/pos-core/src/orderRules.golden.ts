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
/** [2026-12-24 Võ Hoàng] Giỏ thêm cho quyền giảm tay / quà tay theo vai trò + lý do + hạ quà (chốt 24/12 ý 3), sinh từ hạt giống riêng (đóng góp). */
export const GOLDEN_MANUAL_COUNT = 200
/** [2026-12-25 Võ Hoàng] G8: giỏ hình thức thu của shop `local` — QR chờ tiền, chia tiền TM / CK / thẻ / QR, hình thức lạ (đóng góp). */
export const GOLDEN_PAY_COUNT = 200
/** [2026-12-25 Võ Hoàng] G8: giỏ ghi nợ của shop `local` — công tắc BH17 bật / tắt, khách đủ / thiếu, nợ lệch (đóng góp). */
export const GOLDEN_DEBT_COUNT = 200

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
  carts.push(...manualCarts(catalog, seed))
  carts.push(...payCarts(catalog, seed))
  carts.push(...debtCarts(catalog, seed))
  return {
    version: 1,
    seed,
    note: 'Giỏ mẫu sinh tự động (orderRules.golden.ts) — mã hàng / tên giả, không có dữ liệu khách thật. Sửa luật thì chạy lại: UPDATE_GOLDEN=1 npx vitest run packages/pos-core/src/orderRules.golden.test.ts',
    catalog,
    carts,
  }
}

// [2026-12-24 Võ Hoàng] G5 — giỏ quyền giảm tay / quà tay (chốt anh Hoàng 24/12 ý 3, theo chốt 04/12 NT-BH-087): có / không quyền, lý do thiếu /
// toàn khoảng trắng / quá 200 ký tự, giảm 0đ (không phải giảm tay), quà `tay:` mà có chương trình (không phải quà tay), hạ quà chương trình
// dưới mức có / không lý do. Hạt giống riêng: 1.000 giỏ đầu giữ nguyên (đóng góp)
const LONG_REASON = 'Lý do rất dài '.repeat(15).slice(0, 201)

function manualCarts(catalog: Record<string, RuleItem>, seed: number): GoldenCart[] {
  const r = rng(seed + 7)
  const skus = Object.keys(catalog).filter((k) => catalog[k]!.sellable && catalog[k]!.taxRate !== null && catalog[k]!.units[0]!.price !== null)
  const reasons = ['Khách quen', 'Hàng móp', '', '   ', LONG_REASON, ' Cận date ']
  const out: GoldenCart[] = []
  for (let i = 1; i <= GOLDEN_MANUAL_COUNT; i++) {
    const lines: RuleLine[] = []
    const n = r.int(1, 3)
    for (let k = 1; k <= n; k++) {
      const sku = r.pick(skus)
      const unit = catalog[sku]!.units[0]!
      const qty = r.int(1, 3)
      const line: RuleLine = { lineId: `M${k}`, sku, unitName: unit.unit, unitQty: qty, clientUnitPrice: unit.price ?? 0 }
      const kind = r.next()
      const reason = r.pick(reasons)
      if (kind < 0.3) {
        line.manualDiscount = r.chance(0.15) ? { kind: 'amount', value: 0 } : r.chance(0.5) ? { kind: 'percent', value: r.pick([5, 10, 50]) } : { kind: 'amount', value: Math.floor((unit.price ?? 0) * qty * 0.1) }
        if (reason !== '' || r.chance(0.5)) line.manualReason = reason
      } else if (kind < 0.6) {
        line.isGift = true
        line.clientUnitPrice = 0
        line.giftKey = `tay:M${k}`
        if (r.chance(0.2)) line.policyRef = { key: `CT${r.int(1, 9)}`, version: 1, line: 'gift' }
        else if (r.chance(0.1)) line.promotionId = r.int(1, 99)
        if (reason !== '' || r.chance(0.5)) line.manualReason = reason
      } else if (kind < 0.7) {
        // Dòng thường mang lý do quá dài (khuôn kế toán chặn mọi dòng lý do > 200 ký tự).
        line.manualReason = r.chance(0.5) ? LONG_REASON : 'Ghi chú'
      }
      lines.push(line)
    }
    const due = expectedClientTotal(lines, catalog)
    const draft: RuleDraft = {
      lines,
      payment: { mode: 'cash', cashGiven: due + r.pick([0, 1000]) },
      clientTotal: due,
      ...(r.chance(0.35)
        ? {
            giftEntitlements: Array.from({ length: r.int(1, 2) }, (_, k) => {
              const entitled = r.int(1, 3)
              const given = r.chance(0.6) ? r.int(0, entitled - 1) : entitled
              const reason = r.pick(reasons)
              return { policyKey: `CT${k + 1}`, sku: r.pick(skus), entitled, given, ...(reason !== '' || r.chance(0.5) ? { reason } : {}) }
            }),
          }
        : {}),
    }
    const ctx: GoldenCart['ctx'] = { allowManual: r.chance(0.5), cashMethods: ['TM'], minTotal: 0 }
    out.push({ id: `Q${String(i).padStart(4, '0')}`, ctx, draft, expected: checkOrderDraft(draft, { ...ctx, catalog }) })
  }
  return out
}

// [2026-12-25 Võ Hoàng] G8 — giỏ hình thức thu của shop `local` (chốt anh Hoàng 25/12 ý 2): danh mục có / không QR, có / không CK + thẻ; trả hết
// bằng QR; chia tiền TM + CK / thẻ / QR (đủ, thiếu 1đ, lặp hình thức, hình thức lạ, phần 0đ); tiền mặt như cũ. Hạt giống riêng: giỏ cũ giữ
// nguyên (đóng góp)
function payCarts(catalog: Record<string, RuleItem>, seed: number): GoldenCart[] {
  const r = rng(seed + 11)
  const skus = Object.keys(catalog).filter((k) => catalog[k]!.sellable && catalog[k]!.taxRate !== null && catalog[k]!.units[0]!.price !== null)
  const out: GoldenCart[] = []
  for (let i = 1; i <= GOLDEN_PAY_COUNT; i++) {
    const lines: RuleLine[] = []
    const n = r.int(1, 3)
    for (let k = 1; k <= n; k++) {
      const sku = r.pick(skus)
      const unit = catalog[sku]!.units[0]!
      lines.push({ lineId: `P${k}`, sku, unitName: unit.unit, unitQty: r.int(1, 4), clientUnitPrice: unit.price ?? 0 })
    }
    const due = expectedClientTotal(lines, catalog)
    const ctx: GoldenCart['ctx'] = {
      allowManual: false,
      cashMethods: ['TM'],
      ...(r.chance(0.8) ? { payMethods: r.chance(0.5) ? ['CK', 'POS'] : ['CK'] } : {}),
      ...(r.chance(0.85) ? { qrMethods: r.chance(0.2) ? ['QR', 'QR2'] : ['QR'] } : {}),
      minTotal: 0,
    }
    const pk = r.next()
    let payment: RuleDraft['payment']
    if (pk < 0.3) payment = { mode: 'qr' }
    else if (pk < 0.85) {
      const a = r.chance(0.2) ? due : Math.floor(due * r.pick([0.3, 0.5, 0.7]))
      const second = r.pick(['QR', 'QR', 'CK', 'POS', 'TM', 'QR2', 'LA'])
      const first = r.pick(['TM', 'TM', 'CK', 'QR'])
      const parts = a === due ? [{ method: second, amount: due }] : [{ method: first, amount: a }, { method: second, amount: due - a + (r.chance(0.1) ? 1 : 0) }]
      if (r.chance(0.05)) parts.push({ method: 'CK', amount: 0 })
      payment = { mode: 'split', parts }
    } else payment = { mode: 'cash', cashGiven: due + r.pick([0, 1000]) }
    const draft: RuleDraft = { lines, payment, clientTotal: due }
    out.push({ id: `P${String(i).padStart(4, '0')}`, ctx, draft, expected: checkOrderDraft(draft, { ...ctx, catalog }) })
  }
  return out
}

/** G8: giỏ ghi nợ — tiền mặt + nợ, chia tiền + nợ, nợ quá số phải trả, nợ âm, tiền đưa lệch, khách thiếu, công tắc tắt. */
function debtCarts(catalog: Record<string, RuleItem>, seed: number): GoldenCart[] {
  const r = rng(seed + 17)
  const skus = Object.keys(catalog).filter((k) => catalog[k]!.sellable && catalog[k]!.taxRate !== null && catalog[k]!.units[0]!.price !== null)
  const out: GoldenCart[] = []
  for (let i = 1; i <= GOLDEN_DEBT_COUNT; i++) {
    const lines: RuleLine[] = []
    const n = r.int(1, 3)
    for (let k = 1; k <= n; k++) {
      const sku = r.pick(skus)
      const unit = catalog[sku]!.units[0]!
      lines.push({ lineId: `D${k}`, sku, unitName: unit.unit, unitQty: r.int(1, 4), clientUnitPrice: unit.price ?? 0 })
    }
    const due = expectedClientTotal(lines, catalog)
    const ctx: GoldenCart['ctx'] = {
      allowManual: false,
      cashMethods: ['TM'],
      payMethods: ['CK'],
      ...(r.chance(0.7) ? { qrMethods: ['QR'] } : {}),
      ...(r.chance(0.8) ? { allowDebt: true } : r.chance(0.5) ? { allowDebt: false } : {}),
      minTotal: 0,
    }
    const dk = r.next()
    const debt = dk < 0.08 ? due + 1000 : dk < 0.12 ? -1000 : dk < 0.2 ? due : Math.floor(due * r.pick([0.2, 0.5, 0.9]))
    let payment: RuleDraft['payment']
    // Nợ hết đơn: máy bán gửi tiền mặt 0đ + nợ (chia tiền không có phần 0đ).
    if (debt === due || r.chance(0.5)) {
      const pay = Math.max(0, due - debt)
      payment = { mode: 'cash', cashGiven: pay + (r.chance(0.15) ? r.pick([1000, -1000]) : 0), debt }
    } else {
      const rest = Math.max(0, due - debt)
      const a = Math.floor(rest / 2)
      const parts = rest === 0 ? [{ method: 'TM', amount: 0 }] : a > 0 ? [{ method: 'TM', amount: a }, { method: r.pick(['CK', 'QR']), amount: rest - a + (r.chance(0.1) ? 1 : 0) }] : [{ method: 'CK', amount: rest }]
      payment = { mode: 'split', parts, debt }
    }
    const draft: RuleDraft = { lines, payment, clientTotal: due, ...(r.chance(0.8) ? { debtorReady: true } : r.chance(0.5) ? { debtorReady: false } : {}) }
    out.push({ id: `D${String(i).padStart(4, '0')}`, ctx, draft, expected: checkOrderDraft(draft, { ...ctx, catalog }) })
  }
  return out
}
