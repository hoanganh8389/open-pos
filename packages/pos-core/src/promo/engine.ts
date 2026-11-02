import { floatval, formatMoneyText, formatNumberText, intval, isRecord, list, phpRound, rec, sanitizeKey, str, strcmp, trim, truthy } from './php'
import type { PromoCartItem, PromoContext, PromoLookups, PromoMeta, PromoPolicy, PromoRule, PromoUnitConfig, PromotionResult } from './types'

// Engine khuyến mãi: port TỪNG HÀM của TGS_Selling_Policy_Engine (tgs_selling_policy/includes/
// class-selling-policy-engine.php, bản 02/11/2026). Giữ nguyên thứ tự xét, cách ép kiểu và cả các điểm "lạ" của bản
// PHP (vd tổng tiền sau lọc lô nhân giá ĐVT bán với số lô) — đối chiếu bằng scripts/doi-chieu-khuyen-mai.
// Chỗ PHP đọc DB thì ở đây hỏi qua PromoLookups. Kết quả giữ khuôn snake_case của PHP.

type Obj = Record<string, unknown>
type SkuInfo = { sku: string; name: string; is_tracking: number; parent_sku: string }
type SkuMap = Map<number, SkuInfo>
type CartLine = { qty: number; sale_qty: number; price: number; line_total: number; product_id: number }
type CartBySku = Map<string, CartLine>
type LotMap = Map<string, number>

/* ------------------------------------------------------------------ */
/* 1. Chương trình tự áp dụng cho giỏ                                  */
/* ------------------------------------------------------------------ */

/** get_applicable_promotions: chương trình auto_apply đang chạy (trừ voucher 10, VIP cũ 7), đã sắp theo ưu tiên. */
export function getApplicablePromotions(policies: readonly PromoPolicy[], ctx: PromoContext, lk: PromoLookups): PromotionResult[] {
  if (ctx.items.length === 0) return []
  const active = queryActivePolicies(policies, ctx, true, [10, 7])
  if (active.length === 0) return []
  const skuMap = buildSkuMap(ctx.items, lk)
  const lotMap = buildLotBatchMap(ctx.items, lk)
  const out: PromotionResult[] = []
  for (const p of active) {
    const r = evaluatePolicy(p, ctx, skuMap, lotMap, lk)
    if (r) out.push(r)
  }
  // usort theo priority (PHP 8 usort ổn định).
  return out.sort((a, b) => a.priority - b.priority)
}

/** apply_coupon: mã nhập tay (gồm cả voucher type 10). Trả chuỗi lỗi nếu không áp được. */
export function applyCoupon(policies: readonly PromoPolicy[], code: string, ctx: PromoContext, lk: PromoLookups): PromotionResult | string {
  const c = code.trim()
  if (c === '') return 'Mã giảm giá trống'
  const policy = policies.find((p) => p.code === c && !p.isDeleted && p.status === 1 && inDateRange(p, ctx.now.unix))
  if (!policy) return 'Mã giảm giá không tồn tại hoặc đã hết hạn'
  if (!isStoreInScope(policy, ctx.storeId)) return 'Mã giảm giá không áp dụng cho cửa hàng này'
  if (!isPolicyScheduleActive(policy, ctx)) return 'Mã giảm giá hiện không nằm trong lịch áp dụng'
  if (policy.type === 10) {
    const err = checkVoucherLimit(policy, ctx)
    if (err) return err
  }
  const r = evaluatePolicy(policy, ctx, buildSkuMap(ctx.items, lk), buildLotBatchMap(ctx.items, lk), lk)
  return r ?? 'Đơn hàng chưa đủ điều kiện áp dụng mã này'
}

function inDateRange(p: PromoPolicy, now: number): boolean {
  return (p.startDate === null || p.startDate <= now) && (p.endDate === null || p.endDate >= now)
}

function queryActivePolicies(policies: readonly PromoPolicy[], ctx: PromoContext, autoApplyOnly: boolean, excludeTypes: number[]): PromoPolicy[] {
  const rows = policies.filter(
    (p) => !p.isDeleted && p.status === 1 && inDateRange(p, ctx.now.unix) && (!autoApplyOnly || p.autoApply) && !excludeTypes.includes(p.type),
  )
  const filtered = rows.filter((p) => isStoreInScope(p, ctx.storeId) && isPolicyScheduleActive(p, ctx))
  return filtered.sort((a, b) => (a.priority !== b.priority ? a.priority - b.priority : b.id - a.id))
}

function isStoreInScope(p: PromoPolicy, storeId: number): boolean {
  if (!p.applyToBlogIds.length) return true
  return p.applyToBlogIds.map(intval).includes(storeId)
}

function policyAllowsStacking(meta: PromoMeta): boolean {
  return truthy(rec(meta.stacking).allow_with_other_policies)
}

function isPolicyScheduleActive(p: PromoPolicy, ctx: PromoContext): boolean {
  const schedule = rec(p.meta.schedule)
  if (truthy(schedule.weekdays_enabled)) {
    const allowed = [...new Set(list(schedule.weekdays).map(intval).filter((d) => d >= 1 && d <= 7))]
    if (allowed.length && !allowed.includes(ctx.now.weekday)) return false
  }
  if (truthy(schedule.time_range_enabled)) {
    const start = trim(schedule.time_start)
    const end = trim(schedule.time_end)
    if (start !== '' && end !== '') {
      const t = ctx.now.time
      if (start <= end) {
        if (t < start || t > end) return false
      } else if (t < start && t > end) {
        return false
      }
    }
  }
  return true
}

function matchesHeaderConditions(meta: PromoMeta, ctx: PromoContext, cartTotal: number, customerId: number): boolean {
  const conditions = rec(meta.conditions)
  const min = floatval(conditions.min_order_total)
  if (min > 0 && cartTotal < min) return false
  const ot = rec(conditions.order_types)
  const enabled = [truthy(ot.retail) ? 'retail' : '', truthy(ot.wholesale) ? 'wholesale' : '', truthy(ot.so) ? 'so' : ''].filter(Boolean)
  const orderType = sanitizeKey(ctx.orderType ?? '')
  if (enabled.length && orderType !== '' && !enabled.includes(orderType)) return false
  const mode = sanitizeKey(rec(meta.customer_scope).birthday_mode ?? 'all') || ''
  if (mode !== 'all' && !isBirthdayInScope(ctx, customerId, mode)) return false
  return true
}

function isBirthdayInScope(ctx: PromoContext, customerId: number, mode: string): boolean {
  if (mode === 'all') return true
  if (customerId <= 0) return false
  const b = parseDate(ctx.customer?.birthday)
  if (!b) return false
  const [y, m, d] = ctx.now.date.split('-').map(Number) as [number, number, number]
  if (mode === 'day') return m === b.m && d === b.d
  if (mode === 'month') return m === b.m
  if (mode === 'week') {
    // Ngày sinh năm nay (29/02 năm không nhuận: PHP createFromFormat tràn sang 01/03).
    const thisYear = new Date(Date.UTC(y, b.m - 1, b.d))
    return isoWeekKey(new Date(Date.UTC(y, m - 1, d))) === isoWeekKey(thisYear)
  }
  return true
}

function parseDate(v: string | null | undefined): { y: number; m: number; d: number } | null {
  const m = /^(\d{4})-(\d{1,2})-(\d{1,2})/.exec(str(v).trim())
  return m ? { y: Number(m[1]), m: Number(m[2]), d: Number(m[3]) } : null
}

/** format('o-W'): năm ISO + tuần ISO. */
function isoWeekKey(date: Date): string {
  const d = new Date(date)
  const day = d.getUTCDay() || 7
  d.setUTCDate(d.getUTCDate() + 4 - day)
  const yearStart = new Date(Date.UTC(d.getUTCFullYear(), 0, 1))
  const week = Math.ceil(((d.getTime() - yearStart.getTime()) / 86400000 + 1) / 7)
  return `${d.getUTCFullYear()}-${String(week).padStart(2, '0')}`
}

/* ------------------------------------------------------------------ */
/* Giỏ theo SKU, lô                                                    */
/* ------------------------------------------------------------------ */

function buildSkuMap(items: readonly PromoCartItem[], lk: PromoLookups): SkuMap {
  const map: SkuMap = new Map()
  for (const it of items) {
    if (it.productId <= 0 || map.has(it.productId)) continue
    const p = lk.productById(it.productId)
    if (!p) continue
    map.set(p.id, { sku: p.sku, name: p.name, is_tracking: p.isTracking ? 1 : 0, parent_sku: p.parentSku })
  }
  return map
}

const itemSku = (it: PromoCartItem, m: SkuMap) => m.get(it.productId)?.sku ?? ''

/** qty của dòng giỏ POS cũ: số mã lô (hàng không theo lô cũng mang mã NO_TRACK_ cho từng đơn vị nhỏ nhất). */
function legacyQty(it: PromoCartItem): number {
  return it.lotBarcodes?.length ? it.lotBarcodes.length : it.saleQty * it.unitRatio
}

function saleQtyOf(it: PromoCartItem): number {
  if (it.saleQty > 0) return it.saleQty
  const q = legacyQty(it)
  if (q > 0) return q
  if (it.lotBarcodes?.length) return it.lotBarcodes.length
  return 1
}

function cartItemUnitRatio(it: PromoCartItem, sku: string, lk: PromoLookups): number {
  const ratio = it.unitRatio
  const unitName = it.unitName.trim()
  if (sku.trim() !== '' && unitName !== '') {
    const c = resolveUnit(lk.units(sku.trim()), unitName, ratio)
    if (c) return c.ratio
  }
  return ratio > 0 ? ratio : 1
}

function cartItemQty(it: PromoCartItem, sku: string, lk: PromoLookups): number {
  if (it.lotBarcodes?.length) return it.lotBarcodes.length
  return saleQtyOf(it) * cartItemUnitRatio(it, sku, lk)
}

function buildCartBySku(items: readonly PromoCartItem[], m: SkuMap, lk: PromoLookups): CartBySku {
  const cart: CartBySku = new Map()
  for (const it of items) {
    let sku = itemSku(it, m)
    if (sku === '') continue
    const raw = sku
    const parent = m.get(it.productId)?.parent_sku ?? ''
    if (parent !== '') sku = parent
    const price = it.price
    const saleQty = saleQtyOf(it)
    const qty = cartItemQty(it, raw, lk)
    const cur = cart.get(sku)
    if (cur) {
      cur.qty += qty
      cur.sale_qty += saleQty
      cur.line_total += price * saleQty
    } else {
      cart.set(sku, { qty, sale_qty: saleQty, price, line_total: price * saleQty, product_id: it.productId })
    }
  }
  return cart
}

function buildLotBatchMap(items: readonly PromoCartItem[], lk: PromoLookups): LotMap {
  const map: LotMap = new Map()
  for (const it of items) {
    for (const b of it.lotBarcodes ?? []) {
      const code = b.trim()
      const batch = code ? lk.lotBatch(code) : undefined
      if (code && batch && batch > 0) map.set(code, batch)
    }
  }
  return map
}

function filterItemsByBatchScope(items: readonly PromoCartItem[], lots: LotMap, batchIds: number[]): PromoCartItem[] {
  const allowed = new Set(batchIds)
  const out: PromoCartItem[] = []
  for (const it of items) {
    if (!it.lotBarcodes?.length) continue
    const keep = it.lotBarcodes.map((b) => b.trim()).filter((b) => b !== '' && allowed.has(lots.get(b) ?? 0))
    if (!keep.length) continue
    const set = new Set(keep)
    out.push({ ...it, lotBarcodes: keep, ...(it.lotDetails ? { lotDetails: it.lotDetails.filter((d) => set.has(d.barcode.trim())) } : {}) })
  }
  return out
}

/** Sau lọc lô: giá ĐVT bán × số lô (giữ đúng bản PHP). */
function cartTotalFromItems(items: readonly PromoCartItem[]): number {
  return items.reduce((t, it) => t + it.price * (it.lotBarcodes ? it.lotBarcodes.length : Math.max(1, intval(legacyQty(it)))), 0)
}

/* ------------------------------------------------------------------ */
/* Đánh giá một chương trình                                           */
/* ------------------------------------------------------------------ */

function evaluatePolicy(policy: PromoPolicy, ctx: PromoContext, skuMap: SkuMap, lotMap: LotMap, lk: PromoLookups): PromotionResult | null {
  const rules = policy.rules
  if (!Array.isArray(rules) || rules.length === 0) return null
  const meta = isRecord(policy.meta) ? policy.meta : {}
  const scope = extractScope(meta)
  const type = policy.type
  let items = ctx.items
  let cartTotal = ctx.cartTotal
  const customerId = ctx.customer?.id ?? 0

  const batchIds = [...new Set(policy.applyToBatchIds.map(intval).filter(Boolean))]
  if (batchIds.length) {
    items = filterItemsByBatchScope(items, lotMap, batchIds)
    if (!items.length) return null
    cartTotal = cartTotalFromItems(items)
  }

  const cart = buildCartBySku(items, skuMap, lk)
  if (!matchesHeaderConditions(meta, ctx, cartTotal, customerId)) return null

  const hclSkus = scope.hcl_id > 0 ? lk.hclSkus(scope.hcl_id) : []
  const activeScope = buildActiveScopeSkus(scope, hclSkus)
  if (activeScope.length && !activeScope.some((s) => cart.has(s))) return null

  const policySkus = policy.productSkus
  if (policySkus.length && !policySkus.some((s) => cart.has(trim(s)))) return null

  let result: { type: string; calculated_result: Obj } | null
  switch (type) {
    case 1:
      result = evaluateFixedPrice(rules, cart, lk)
      break
    case 2:
      result = evaluateBuyXGetY(rules, cart, items, skuMap, lk)
      break
    case 4:
      result = evaluateBatchPrice(rules, items, lotMap, skuMap)
      break
    case 5:
      result = evaluatePercentDiscount(rules, cart, lk)
      break
    case 7:
      result = evaluateLoyalty(rules, ctx, customerId, cartTotal, cart)
      break
    case 10:
      result = evaluateVoucher(rules, cartTotal, cart)
      break
    case 13:
      result = evaluatePoolCombo(rules, cart)
      break
    case 14:
      result = evaluateOrderTotalGift(rules, cartTotal, meta, lk)
      break
    case 15:
      result = evaluateBuyAnyLowestGift(rules, items, skuMap, lk)
      break
    default:
      result = evaluateGeneric(rules, cart, lk)
  }
  if (!result) return null

  result = appendGiftCombination(result, meta)
  const display = policyDisplayMeta(policy)
  return {
    id: policy.id,
    name: policy.title,
    code: policy.code,
    type: result.type,
    priority: policy.priority,
    allow_with_other_policies: policyAllowsStacking(meta),
    rule_summary: display.summary,
    rule_badges: display.badges,
    calculated_result: result.calculated_result,
  }
}

type Scope = { mode: string; hcl_id: number; selected_skus: string[]; lock_to_selected_skus: boolean }

function extractScope(meta: PromoMeta): Scope {
  const s = rec(meta.scope)
  const mode = sanitizeKey(s.mode ?? 'all_products') === 'hcl_group' ? 'hcl_group' : 'all_products'
  const selected = [...new Set(list(s.selected_skus).map(trim).filter(Boolean))]
  return { mode, hcl_id: intval(s.hcl_id), selected_skus: selected, lock_to_selected_skus: truthy(s.lock_to_selected_skus) }
}

function buildActiveScopeSkus(scope: Scope, hclSkus: string[]): string[] {
  const selected = [...new Set(scope.selected_skus.map((x) => x.trim()).filter(Boolean))]
  if (scope.lock_to_selected_skus && selected.length) return selected
  if (scope.mode === 'hcl_group' && hclSkus.length) return selected.length ? hclSkus.filter((s) => selected.includes(s)) : hclSkus
  return selected
}

function appendGiftCombination(result: { type: string; calculated_result: Obj }, meta: PromoMeta) {
  const type = sanitizeKey(result.type)
  if (type !== 'buy_x_get_y' && type !== 'buy_any_lowest_gift') return result
  const combo = rec(meta.gift_combination)
  let mode = sanitizeKey(combo.mode ?? 'legacy')
  if (!['legacy', 'additive', 'shared'].includes(mode)) mode = 'legacy'
  if (mode !== 'shared') return result
  const poolKey = sanitizeKey(combo.pool_key ?? '')
  if (poolKey === '') return result

  const calc = { ...result.calculated_result }
  let entitlement = Math.max(0, intval(calc.gift_entitlement))
  if (entitlement <= 0) {
    if (type === 'buy_any_lowest_gift') {
      entitlement = Math.max(0, intval(calc.times)) * Math.max(0, intval(calc.gift_quantity))
      if (entitlement <= 0) for (const a of list(calc.lowest_gift_allocations)) if (isRecord(a)) entitlement += Math.max(0, intval(a.gift_quantity))
    }
    entitlement += Math.max(0, intval(calc.free_items))
    if (Array.isArray(calc.gift_options) && calc.gift_options.length) {
      const times = Math.max(1, intval(calc.times ?? 1))
      let optMax = 0
      for (const o of calc.gift_options) if (isRecord(o)) optMax = Math.max(optMax, intval(o.qty ?? 1))
      entitlement += times * Math.max(1, optMax)
    }
    for (const extra of list(calc.extra_gifts)) {
      if (!isRecord(extra)) continue
      let e = Math.max(0, intval(extra.free_items))
      if (Array.isArray(extra.gift_options) && extra.gift_options.length) {
        const t = Math.max(1, intval(extra.times ?? 1))
        let om = 0
        for (const o of extra.gift_options) if (isRecord(o)) om = Math.max(om, intval(o.qty ?? 1))
        e = Math.max(e, t * Math.max(1, om))
      }
      entitlement += e
    }
  }
  const poolMax = Math.max(0, entitlement)
  if (poolMax <= 0) return result
  calc.gift_pool_mode = 'shared'
  calc.gift_pool_key = poolKey
  calc.gift_pool_max = poolMax
  calc.gift_entitlement = entitlement
  return { ...result, calculated_result: calc }
}

/* ------------------------------------------------------------------ */
/* ĐVT trong luật                                                      */
/* ------------------------------------------------------------------ */

const unitKey = (u: unknown) => trim(u).toLowerCase()

/** TGS_Selling_Policy_Price_Units::resolve_unit trên danh sách ĐVT của mã. */
export function resolveUnit(configs: readonly PromoUnitConfig[], unitName: string, legacyRatio: number): PromoUnitConfig | null {
  if (!configs.length) return null
  const name = unitName.trim()
  if (name !== '') return configs.find((c) => unitKey(c.unit) === unitKey(name)) ?? null
  const def = configs.find((c) => c.isDefault)
  if (def) return def
  if (legacyRatio > 0) {
    const matches = configs.filter((c) => Math.abs(c.ratio - legacyRatio) < 0.000001)
    if (matches.length === 1) return matches[0]!
    const d = matches.find((c) => c.isDefault)
    if (d) return d
    if (matches.length) return matches[0]!
  }
  return configs[0] ?? null
}

function ruleUnitRatio(rule: Obj, lk: PromoLookups): number {
  const ratio = floatval(rule.unit_ratio ?? rule.qty_ratio ?? 0)
  const sku = trim(rule.sku)
  const unitName = trim(rule.unit_name)
  if (sku !== '') {
    const configs = lk.units(sku)
    if (configs.length) {
      const c = resolveUnit(configs, unitName, ratio)
      return c === null ? 0 : c.ratio
    }
  }
  return ratio > 0 ? ratio : 1
}

function ruleBaseQty(rule: Obj, key: string, lk: PromoLookups): number {
  if (key in rule) {
    let q = floatval(rule[key])
    if (q <= 0) q = 1
    return q * ruleUnitRatio(rule, lk)
  }
  return Math.max(0, floatval(rule[`${key}_base`]))
}

function bundleCount(item: CartLine, ratio: number): number {
  if (ratio <= 0) return 0
  if (item.qty <= 0) return 0
  return Math.floor(item.qty / ratio)
}

/* ------------------------------------------------------------------ */
/* Lọc theo HSD                                                        */
/* ------------------------------------------------------------------ */

type HsdFilter = { mode: 'year'; year: number } | { mode: 'month_year'; year: number; month: number }

function normalizeHsdFilter(raw: unknown): HsdFilter | null {
  if (!isRecord(raw)) return null
  const mode = sanitizeKey(raw.mode ?? '')
  const year = intval(raw.year)
  if (year < 1900 || year > 2100) return null
  if (mode === 'year') return { mode: 'year', year }
  if (mode === 'month_year') {
    const month = intval(raw.month)
    if (month < 1 || month > 12) return null
    return { mode: 'month_year', year, month }
  }
  return null
}

function normalizeDateParts(raw: unknown): { year: number; month: number } | null {
  const s = trim(raw)
  if (s === '') return null
  let m = /^(\d{4})$/.exec(s)
  if (m) return { year: Number(m[1]), month: 0 }
  const ok = (year: number, month: number) => year >= 1900 && year <= 2100 && month >= 1 && month <= 12
  m = /^(\d{4})[-/](\d{1,2})(?:[-/](\d{1,2}))?$/.exec(s)
  if (m && ok(Number(m[1]), Number(m[2]))) return { year: Number(m[1]), month: Number(m[2]) }
  m = /^(\d{1,2})[-/](\d{1,2})[-/](\d{4})$/.exec(s)
  if (m && ok(Number(m[3]), Number(m[2]))) return { year: Number(m[3]), month: Number(m[2]) }
  m = /^(\d{1,2})[-/](\d{4})$/.exec(s)
  if (m && ok(Number(m[2]), Number(m[1]))) return { year: Number(m[2]), month: Number(m[1]) }
  // strtotime(): chỉ nhận dạng ngày giờ ISO có giờ phía sau.
  m = /^(\d{4})-(\d{2})-(\d{2})[ T]/.exec(s)
  if (m) return { year: Number(m[1]), month: Number(m[2]) }
  return null
}

function dateMatchesHsd(raw: unknown, filter: HsdFilter | null): boolean {
  if (filter === null) return true
  const p = normalizeDateParts(raw)
  if (!p || !p.year) return false
  if (p.year !== filter.year) return false
  if (filter.mode === 'month_year') return p.month === filter.month
  return true
}

function itemQtyByHsd(it: PromoCartItem, filter: HsdFilter | null, lk: PromoLookups): number {
  const qty = cartItemQty(it, '', lk)
  if (qty <= 0) return 0
  if (filter === null) return qty
  if (it.lotDetails?.length) {
    const matched = it.lotDetails.filter((l) => dateMatchesHsd(l.expDate ?? '', filter)).length
    if (matched > 0) return Math.min(qty, matched)
  }
  return dateMatchesHsd(it.hsd ?? '', filter) ? qty : 0
}

function skuQtyForBuyFilter(sku: string, filter: HsdFilter | null, cart: CartBySku, items: readonly PromoCartItem[], m: SkuMap, lk: PromoLookups): number {
  const s = sku.trim()
  if (s === '') return 0
  if (filter === null || !items.length || !m.size) return cart.get(s)?.qty ?? 0
  let total = 0
  for (const it of items) {
    let isku = itemSku(it, m)
    if (isku === '') continue
    const parent = m.get(it.productId)?.parent_sku ?? ''
    if (parent !== '') isku = parent
    if (isku !== s) continue
    total += itemQtyByHsd(it, filter, lk)
  }
  return total
}

function buyFilterSignatures(buyItems: unknown[]): string[] {
  const parts: string[] = []
  for (const raw of buyItems) {
    const it = rec(raw)
    const sku = trim(it.sku)
    if (sku === '') continue
    const f = normalizeHsdFilter(it.hsd_filter)
    if (f === null) parts.push(`${sku}|all`)
    else if (f.mode === 'month_year') parts.push(`${sku}|m${String(f.year).padStart(4, '0')}-${String(f.month).padStart(2, '0')}`)
    else parts.push(`${sku}|y${String(f.year).padStart(4, '0')}`)
  }
  return [...new Set(parts)].sort()
}

/* ------------------------------------------------------------------ */
/* Từng loại chương trình                                              */
/* ------------------------------------------------------------------ */

type Res = { type: string; calculated_result: Obj } | null

function evaluateFixedPrice(rules: PromoRule[], cart: CartBySku, lk: PromoLookups): Res {
  let total = 0
  const matched: string[] = []
  const lines: Obj = {}
  const details: Record<string, Obj[]> = {}
  for (const rule of rules) {
    if (rule.type !== 'fixed_price') continue
    const sku = str(rule.sku ?? '')
    const newPrice = floatval(rule.price)
    const minQty = Math.max(1, intval(rule.min_qty ?? 1))
    if (sku === '' || newPrice <= 0) continue
    const item = cart.get(sku)
    if (!item) continue
    const ratio = ruleUnitRatio(rule, lk)
    if (ratio <= 0) continue
    const units = bundleCount(item, ratio)
    if (units <= 0 || units < minQty) continue
    const baseQty = Math.max(1, item.qty)
    const oldPrice = (item.line_total / baseQty) * ratio
    if (oldPrice > newPrice) {
      const disc = (oldPrice - newPrice) * units
      total += disc
      matched.push(sku)
      lines[sku] = floatval(lines[sku]) + disc
      ;(details[sku] ??= []).push({
        kind: 'fixed_price',
        discount_amount: disc,
        fixed_price: newPrice,
        old_price: oldPrice,
        matched_units: units,
        threshold_qty: minQty,
        unit_name: trim(rule.unit_name),
        unit_ratio: ratio,
      })
    }
  }
  if (total <= 0) return null
  return { type: 'fixed_price', calculated_result: { discount_amount: total, matched_skus: [...new Set(matched)], discount_lines: lines, discount_line_details: details } }
}

type ResolvedGift = Obj & { sku: string; product_id: number; product_name: string; qty: number; unit_ratio: number; unit_name: string }

function resolveGiftOptions(options: unknown[], lk: PromoLookups): ResolvedGift[] {
  const out: ResolvedGift[] = []
  for (const raw of options) {
    const go = rec(raw)
    const sku = trim(go.sku)
    const qty = Math.max(1, intval(go.qty ?? 1))
    if (!sku) continue
    const p = lk.productBySku(sku)
    const tracking = p ? p.isTracking : false
    const ratio = ruleUnitRatio(go, lk)
    if (ratio <= 0) continue
    out.push({
      sku,
      product_id: p ? p.id : 0,
      product_name: p && p.name ? p.name : sku,
      qty,
      qty_base: ruleBaseQty(go, 'qty', lk),
      unit_ratio: ratio,
      unit_name: str(go.unit_name ?? ''),
      is_tracking: tracking,
      has_children_hsd: !tracking ? (p?.hasHsdChildren ?? false) : false,
      stock_qty: p && p.id > 0 ? p.stockQty : 0,
      hsd_filter: normalizeHsdFilter(go.hsd_filter),
    })
  }
  return out
}

function evaluateOrderTotalGift(rules: PromoRule[], cartTotal: number, meta: PromoMeta, lk: PromoLookups): Res {
  for (const rule of rules) {
    if (!isRecord(rule) || rule.type !== 'order_total_gift') continue
    const resolved = resolveGiftOptions(list(rule.gift_options), lk)
    if (!resolved.length) continue
    const threshold = Math.max(0, floatval(rec(meta.conditions).min_order_total))
    const total = Math.max(0, cartTotal)
    const times = threshold > 0 ? Math.max(1, Math.floor(total / threshold)) : 1
    const combo = rec(meta.gift_combination)
    let poolMode = sanitizeKey(combo.mode ?? 'shared')
    if (!['legacy', 'additive', 'shared'].includes(poolMode)) poolMode = 'shared'
    let poolKey = sanitizeKey(combo.pool_key ?? 'order_total_gift')
    if (poolKey === '') poolKey = 'order_total_gift'
    let maxOpt = 1
    for (const g of resolved) maxOpt = Math.max(maxOpt, g.qty)
    const poolMax = times * maxOpt
    if (resolved.length > 1) {
      return {
        type: 'buy_x_get_y',
        calculated_result: {
          discount_amount: 0,
          times,
          gift_qty_per_time: 0,
          source_sale_quantity: 0,
          gift_options: resolved,
          pending_gift_choice: true,
          gift_scope: 'order',
          gift_threshold: threshold,
          gift_pool_mode: poolMode,
          gift_pool_key: poolKey,
          gift_pool_max: poolMax,
          gift_entitlement: times * maxOpt,
        },
      }
    }
    const g = resolved[0]!
    return {
      type: 'buy_x_get_y',
      calculated_result: {
        discount_amount: 0,
        free_items: times * g.qty,
        buy_times: times,
        gift_qty_per_time: g.qty,
        source_sale_quantity: 0,
        free_product_id: g.product_id,
        free_product_sku: g.sku,
        free_product_name: g.product_name,
        unit_name: g.unit_name,
        unit_ratio: g.unit_ratio,
        is_tracking: g.is_tracking,
        stock_qty: g.stock_qty,
        has_children_hsd: g.has_children_hsd,
        hsd_filter: g.hsd_filter,
        gift_scope: 'order',
        gift_threshold: threshold,
        gift_pool_mode: poolMode,
        gift_pool_key: poolKey,
        gift_pool_max: poolMax,
        gift_entitlement: times * g.qty,
      },
    }
  }
  return null
}

function evaluateBuyAnyLowestGift(rules: PromoRule[], items: readonly PromoCartItem[], m: SkuMap, lk: PromoLookups): Res {
  for (const rule of rules) {
    if (!isRecord(rule) || rule.type !== 'buy_any_lowest_gift') continue
    const required = Math.max(1, intval(rule.required_quantity))
    const giftPerTime = Math.max(1, intval(rule.gift_quantity))
    const eligible = new Map<string, Obj>()
    for (const e of list(rule.eligible_skus)) {
      const sku = isRecord(e) ? trim(e.sku) : trim(e)
      if (sku !== '') eligible.set(sku, isRecord(e) ? e : { sku })
    }
    if (!eligible.size) continue
    const candidates: Obj[] = []
    let totalBase = 0
    items.forEach((it, index) => {
      if (it.isGiftShadow) return
      let sku = it.sku.trim() || (m.get(it.productId)?.sku ?? '')
      const parent = (m.get(it.productId)?.parent_sku ?? '').trim()
      if (parent !== '') sku = parent
      if (sku === '' || !eligible.has(sku)) return
      const saleQty = saleQtyOf(it)
      const ratio = Math.max(1, cartItemUnitRatio(it, sku, lk))
      const base = cartItemQty(it, sku, lk)
      if (saleQty <= 0 || base <= 0) return
      candidates.push({
        source_cart_key: it.key || `cart_${index}`,
        source_sale_quantity: saleQty,
        product_id: it.productId,
        sku,
        product_name: it.name || (m.get(it.productId)?.name ?? sku),
        retail_price: ratio > 0 ? it.price / ratio : it.price,
        unit_name: it.unitName || str(eligible.get(sku)?.unit_name ?? ''),
        unit_ratio: ratio,
      })
      totalBase += base
    })
    const times = Math.floor(totalBase / required)
    if (times <= 0 || !candidates.length) continue
    candidates.sort((a, b) => {
      const c = (a.retail_price as number) - (b.retail_price as number)
      return c !== 0 ? Math.sign(c) : strcmp(a.sku as string, b.sku as string)
    })
    let remaining = times * giftPerTime
    const alloc = new Map<string, Obj>()
    for (const c of candidates) {
      if (remaining <= 0) break
      const n = Math.min(remaining, c.source_sale_quantity as number)
      if (n <= 0) continue
      const key = c.source_cart_key as string
      if (!alloc.has(key)) alloc.set(key, { ...c, gift_quantity: 0 })
      const a = alloc.get(key)!
      a.gift_quantity = (a.gift_quantity as number) + n
      remaining -= n
    }
    if (remaining > 0 || !alloc.size) continue
    return {
      type: 'buy_any_lowest_gift',
      calculated_result: { required_quantity: required, gift_quantity: giftPerTime, times, selection_mode: 'lowest_price', lowest_gift_allocations: [...alloc.values()] },
    }
  }
  return null
}

function evaluateBuyXGetY(rules: PromoRule[], cart: CartBySku, items: readonly PromoCartItem[], m: SkuMap, lk: PromoLookups): Res {
  const groups: Obj[] = []
  const singleGift = (g: { times: number; required: number; sku: string; filters?: string[] }, opt: ResolvedGift): Obj => ({
    free_items: g.times * opt.qty,
    buy_times: g.times,
    gift_qty_per_time: opt.qty,
    source_sale_quantity: g.times * g.required,
    free_product_id: opt.product_id,
    free_product_sku: opt.sku,
    free_product_name: opt.product_name,
    unit_name: opt.unit_name,
    unit_ratio: opt.unit_ratio,
    is_tracking: opt.is_tracking,
    stock_qty: opt.stock_qty,
    has_children_hsd: opt.has_children_hsd,
    hsd_filter: opt.hsd_filter,
    buy_skus: [g.sku],
    buy_sku: g.sku,
    buy_qty_required: g.required,
    ...(g.filters ? { buy_item_filters: g.filters } : {}),
  })
  const choiceGift = (g: { times: number; required: number; sku: string; filters?: string[] }, resolved: ResolvedGift[]): Obj => ({
    times: g.times,
    gift_qty_per_time: 0,
    source_sale_quantity: g.times * g.required,
    gift_options: resolved,
    pending_gift_choice: true,
    buy_skus: [g.sku],
    buy_sku: g.sku,
    buy_qty_required: g.required,
    ...(g.filters ? { buy_item_filters: g.filters } : {}),
  })

  for (const rule of rules) {
    if (rule.type !== 'buy_x_get_y') continue

    // Định dạng mới v2: buy_items [{sku, qty}] — mỗi mã một số lượng riêng.
    if (truthy(rule.buy_items)) {
      const buyItems = list(rule.buy_items)
      const giftOptions = list(rule.gift_options)
      if (!buyItems.length || !truthy(rule.gift_options)) continue
      const matched: { times: number; required: number; sku: string; filters: string[] }[] = []
      const seen = new Set<string>()
      for (const raw of buyItems) {
        const bi = rec(raw)
        const sku = trim(bi.sku)
        if (!sku) continue
        // Mã khai trùng chỉ tính một lần (vụ TGS_0726_57: 100861007 nằm hai dòng → hai suất quà).
        if (seen.has(sku)) continue
        seen.add(sku)
        const filter = normalizeHsdFilter(bi.hsd_filter)
        const available = skuQtyForBuyFilter(sku, filter, cart, items, m, lk)
        if (available <= 0) continue
        const required = ruleBaseQty(bi, 'qty', lk)
        if (required <= 0) continue
        if (available >= required) {
          const times = Math.floor(available / required)
          if (times > 0) matched.push({ sku, required, times, filters: buyFilterSignatures(buyItems.filter((x) => trim(rec(x).sku) === sku)) })
        }
      }
      if (!matched.length) continue
      const resolved = resolveGiftOptions(giftOptions, lk)
      if (!resolved.length) continue
      for (const g of matched) groups.push(resolved.length === 1 ? singleGift(g, resolved[0]!) : choiceGift(g, resolved))
      continue
    }

    // Định dạng v1: buy_skus (hoặc) + buy_qty + gift_options.
    if (truthy(rule.buy_skus)) {
      const buySkus = list(rule.buy_skus).map(trim).filter(Boolean)
      const buyQty = ruleBaseQty(rule, 'buy_qty', lk)
      const giftOptions = list(rule.gift_options)
      if (!buySkus.length || !truthy(rule.gift_options) || buyQty <= 0) continue
      const matched: { times: number; required: number; sku: string }[] = []
      for (const sku of buySkus) {
        const c = cart.get(sku)
        if (c && c.qty >= buyQty) {
          const times = Math.floor(c.qty / buyQty)
          if (times > 0) matched.push({ sku, required: buyQty, times })
        }
      }
      if (!matched.length) continue
      const resolved = resolveGiftOptions(giftOptions, lk)
      if (!resolved.length) continue
      for (const g of matched) groups.push(resolved.length === 1 ? singleGift(g, resolved[0]!) : choiceGift(g, resolved))
      continue
    }

    // Định dạng cũ: buy.sku + get.sku.
    const buy = rec(rule.buy)
    const get = rec(rule.get)
    const buySku = str(buy.sku ?? '')
    const buyQty = ruleBaseQty(buy, 'qty', lk)
    const getSku = str(get.sku ?? '')
    const getQty = intval(get.qty ?? 1)
    const getRatio = ruleUnitRatio(get, lk)
    if (!buySku || !buyQty || !getSku || getRatio <= 0) continue
    const c = cart.get(buySku)
    if (!c || c.qty < buyQty) continue
    const times = Math.floor(c.qty / buyQty)
    const p = lk.productBySku(getSku.trim())
    const tracking = p ? p.isTracking : false
    groups.push({
      free_items: times * getQty,
      buy_times: times,
      gift_qty_per_time: getQty,
      source_sale_quantity: times * buyQty,
      free_product_id: p ? p.id : 0,
      free_product_sku: getSku,
      free_product_name: p ? p.name : getSku,
      unit_name: trim(get.unit_name),
      unit_ratio: getRatio,
      is_tracking: tracking,
      stock_qty: p && p.id > 0 ? p.stockQty : 0,
      has_children_hsd: !tracking ? (p?.hasHsdChildren ?? false) : false,
      buy_sku: buySku,
      buy_qty_required: buyQty,
    })
  }
  if (!groups.length) return null
  const [first, ...extra] = groups
  return { type: 'buy_x_get_y', calculated_result: { discount_amount: 0, ...first, ...(extra.length ? { extra_gifts: extra } : {}) } }
}

function evaluateBatchPrice(rules: PromoRule[], items: readonly PromoCartItem[], lots: LotMap, m: SkuMap): Res {
  for (const rule of rules) {
    if (rule.type !== 'batch_price') continue
    const batchIds = Array.isArray(rule.batch_ids) ? [...new Set(rule.batch_ids.map(intval).filter(Boolean))] : []
    const price = floatval(rule.price)
    if (!batchIds.length || price <= 0) continue
    const allowed = new Set(batchIds)
    const matchedSkus: string[] = []
    let count = 0
    for (const it of items) {
      let sku = (itemSku(it, m) || it.sku).trim()
      const parent = (m.get(it.productId)?.parent_sku ?? '').trim()
      if (parent !== '') sku = parent
      if (it.lotBarcodes?.length) {
        let hit = false
        for (const b of it.lotBarcodes) {
          const batch = lots.get(b.trim()) ?? 0
          if (batch > 0 && allowed.has(batch)) {
            count++
            hit = true
          }
        }
        if (hit && sku !== '') matchedSkus.push(sku)
      }
    }
    if (count <= 0) continue
    return { type: 'batch_price', calculated_result: { discount_amount: 0, batch_price: price, matched_lots: count, matched_skus: [...new Set(matchedSkus.filter(Boolean))] } }
  }
  return null
}

function evaluatePercentDiscount(rules: PromoRule[], cart: CartBySku, lk: PromoLookups): Res {
  let total = 0
  const bySku = new Map<string, PromoRule[]>()
  const matched: string[] = []
  const lines: Obj = {}
  const details: Record<string, Obj[]> = {}
  for (const rule of rules) {
    if (rule.type !== 'percent_discount') continue
    const sku = str(rule.sku ?? '')
    if (!sku) continue
    const arr = bySku.get(sku) ?? []
    arr.push(rule)
    bySku.set(sku, arr)
  }
  for (const [sku, skuRules] of bySku) {
    const item = cart.get(sku)
    if (!item) continue
    const best = pickBestPercentRule(skuRules, item, lk)
    if (!best) continue
    const r = percentDiscountAmount(item, best, lk)
    total += r.amount
    if (r.amount > 0) {
      matched.push(sku)
      lines[sku] = floatval(lines[sku]) + r.amount
      if (r.detail) (details[sku] ??= []).push(r.detail)
    }
  }
  if (total <= 0) return null
  return { type: 'percent_discount', calculated_result: { discount_amount: total, matched_skus: [...new Set(matched)], discount_lines: lines, discount_line_details: details } }
}

function percentCompareValue(rule: Obj): number {
  const fixed = floatval(rule.fixed_discount_amount)
  return fixed > 0 ? fixed : floatval(rule.discount_percent)
}

function pickBestPercentRule(rules: PromoRule[], item: CartLine, lk: PromoLookups): PromoRule | null {
  let best: PromoRule | null = null
  for (const rule of rules) {
    const pct = floatval(rule.discount_percent)
    const minQty = Math.max(1, intval(rule.min_qty ?? 1))
    const qty = Math.max(0, bundleCount(item, ruleUnitRatio(rule, lk)))
    const fixed = floatval(rule.fixed_discount_amount)
    if ((pct <= 0 && fixed <= 0) || qty < minQty) continue
    if (best === null) {
      best = rule
      continue
    }
    const bestMin = Math.max(1, intval(best.min_qty ?? 1))
    if (minQty > bestMin || (minQty === bestMin && percentCompareValue(rule) > percentCompareValue(best))) best = rule
  }
  return best
}

function percentDiscountAmount(item: CartLine, rule: PromoRule, lk: PromoLookups): { amount: number; detail?: Obj } {
  const pct = floatval(rule.discount_percent)
  const max = floatval(rule.max_discount)
  const mode = sanitizeKey(rule.max_discount_mode ?? 'line')
  const lineTotal = item.line_total
  const qty = Math.max(1, item.sale_qty)
  const fixed = floatval(rule.fixed_discount_amount)
  if (fixed > 0) {
    const unitName = trim(rule.unit_name)
    const minQty = Math.max(1, intval(rule.min_qty ?? 1))
    const applied = Math.max(0, bundleCount(item, ruleUnitRatio(rule, lk)))
    if (applied < minQty || lineTotal <= 0) return { amount: 0 }
    const discount = Math.min(lineTotal, fixed * applied)
    return {
      amount: discount,
      detail: {
        kind: 'fixed_bundle',
        discount_amount: discount,
        fixed_discount_amount: fixed,
        threshold_qty: minQty,
        applied_qty: applied,
        unit_name: unitName,
        unit_ratio: ruleUnitRatio(rule, lk),
        display_label: `Giảm ${formatMoneyText(fixed)} / từ ${unitName !== '' ? `${formatNumberText(minQty)} ${unitName}` : `SL ${formatNumberText(minQty)}`}`,
      },
    }
  }
  const common = { discount_percent: pct, max_discount: max, unit_name: trim(rule.unit_name), unit_ratio: ruleUnitRatio(rule, lk), threshold_qty: Math.max(1, intval(rule.min_qty ?? 1)), applied_qty: qty }
  if (mode === 'unit') {
    const unitTotal = qty > 0 ? lineTotal / qty : 0
    let unitDisc = unitTotal * (pct / 100)
    if (max > 0) unitDisc = Math.min(unitDisc, max)
    return { amount: unitDisc * qty, detail: { kind: 'percent_unit', discount_amount: unitDisc * qty, ...common } }
  }
  let discount = lineTotal * (pct / 100)
  if (max > 0) discount = Math.min(discount, max)
  return { amount: discount, detail: { kind: 'percent_line', discount_amount: discount, ...common } }
}

/** Chia một khoản giảm cả đơn ra từng SKU theo tỉ lệ thành tiền, phần dư chia theo phần lẻ lớn nhất. */
function allocateDiscountLines(cart: CartBySku, target: number, scopeSkus: string[] = []): Obj {
  const t = Math.max(0, Math.trunc(phpRound(target)))
  if (t <= 0 || !cart.size) return {}
  const scope = new Set(scopeSkus.map((s) => s.trim()).filter(Boolean))
  const entries: { sku: string; weight: number; base: number; fraction: number }[] = []
  let totalWeight = 0
  for (const [rawSku, item] of cart) {
    const sku = rawSku.trim()
    if (sku === '' || (scope.size && !scope.has(sku))) continue
    const w = Math.max(0, item.line_total)
    if (w <= 0) continue
    entries.push({ sku, weight: w, base: 0, fraction: 0 })
    totalWeight += w
  }
  if (totalWeight <= 0 || !entries.length) return {}
  let sum = 0
  for (const e of entries) {
    const raw = t * (e.weight / totalWeight)
    e.base = Math.floor(raw)
    e.fraction = raw - e.base
    sum += e.base
  }
  let remainder = Math.max(0, t - sum)
  entries.sort((l, r) => (l.fraction === r.fraction ? (l.weight === r.weight ? strcmp(l.sku, r.sku) : l.weight < r.weight ? 1 : -1) : l.fraction < r.fraction ? 1 : -1))
  for (let i = 0; i < entries.length && remainder > 0; i++, remainder--) entries[i]!.base += 1
  const out: Obj = {}
  for (const e of entries.filter((x) => x.base > 0).sort((a, b) => strcmp(a.sku, b.sku))) out[e.sku] = e.base
  return out
}

function evaluateLoyalty(rules: PromoRule[], ctx: PromoContext, customerId: number, cartTotal: number, cart: CartBySku): Res {
  if (customerId <= 0) return null
  const level = ctx.customer?.memberLevel || null
  if (!level) return null
  let total = 0
  let points = 0
  for (const rule of rules) {
    if (rule.type !== 'loyalty') continue
    if (str(rule.member_level ?? '') !== level) continue
    const pct = floatval(rule.discount_percent)
    const max = floatval(rule.max_discount)
    if (pct > 0) {
      let d = cartTotal * (pct / 100)
      if (max > 0) d = Math.min(d, max)
      total += d
    }
    const mult = floatval(rule.points_multiplier ?? 1)
    points += Math.trunc(Math.floor(cartTotal / 1000) * mult)
  }
  if (total > 0) return { type: 'loyalty_discount', calculated_result: { discount_amount: total, member_level: level, discount_lines: allocateDiscountLines(cart, total) } }
  if (points > 0) {
    return { type: 'loyalty_points', calculated_result: { points_earned: points, point_type: 'standard', multiplier: floatval(rules[0]?.points_multiplier ?? 1), member_level: level } }
  }
  return null
}

function evaluateVoucher(rules: PromoRule[], cartTotal: number, cart: CartBySku): Res {
  for (const rule of rules) {
    if (rule.type !== 'voucher') continue
    const minOrder = floatval(rule.min_order_amount)
    if (minOrder > 0 && cartTotal < minOrder) continue
    const discType = str(rule.discount_type ?? 'fixed')
    const value = floatval(rule.discount_value)
    const max = floatval(rule.max_discount)
    if (value <= 0) continue
    let d: number
    if (discType === 'percent') {
      d = cartTotal * (value / 100)
      if (max > 0) d = Math.min(d, max)
    } else {
      d = value
    }
    if (d <= 0) continue
    return { type: 'voucher', calculated_result: { discount_amount: d, discount_type: discType, discount_value: value, min_order_amount: minOrder, discount_lines: allocateDiscountLines(cart, d) } }
  }
  return null
}

function evaluatePoolCombo(rules: PromoRule[], cart: CartBySku): Res {
  let total = 0
  let applied = false
  const lines: Obj = {}
  for (const rule of rules) {
    if (rule.type !== 'pool_combo_discount') continue
    const pool = list(rule.pool_skus)
    const tiers = list(rule.qty_tiers)
    const combo = rec(rule.combo_rule)
    if (!pool.length) continue
    const qualifying = new Map<string, CartLine>()
    for (const raw of pool) {
      const sku = trim(raw)
      const c = sku !== '' ? cart.get(sku) : undefined
      if (c) qualifying.set(sku, c)
    }
    if (!qualifying.size) continue
    const minDistinct = Math.max(1, intval(combo.min_distinct_skus ?? 2))
    const comboPct = floatval(combo.pct)
    if (qualifying.size >= minDistinct && comboPct > 0) {
      for (const [sku, it] of qualifying) {
        const d = it.line_total * (comboPct / 100)
        total += d
        lines[sku] = floatval(lines[sku]) + d
      }
    } else {
      for (const [sku, it] of qualifying) {
        const qty = Math.max(1, intval(it.qty))
        let best = 0
        for (const raw of tiers) {
          const tier = rec(raw)
          const min = Math.max(1, intval(tier.min_qty ?? 1))
          const pct = floatval(tier.pct)
          if (qty >= min && pct > best) best = pct
        }
        if (best > 0) {
          const d = it.line_total * (best / 100)
          total += d
          lines[sku] = floatval(lines[sku]) + d
        }
      }
    }
    applied = true
  }
  if (!applied || total <= 0) return null
  return { type: 'pool_combo_discount', calculated_result: { discount_amount: total, discount_lines: lines } }
}

function evaluateGeneric(rules: PromoRule[], cart: CartBySku, lk: PromoLookups): Res {
  let total = 0
  const lines: Obj = {}
  const details: Record<string, Obj[]> = {}
  const fixed = rules.filter((r) => r.type === 'fixed_price')
  const percent = rules.filter((r) => r.type === 'percent_discount')
  for (const r of [fixed.length ? evaluateFixedPrice(fixed, cart, lk) : null, percent.length ? evaluatePercentDiscount(percent, cart, lk) : null]) {
    if (!r) continue
    const c = r.calculated_result
    total += floatval(c.discount_amount)
    for (const [sku, amt] of Object.entries(rec(c.discount_lines))) {
      const a = floatval(amt)
      if (sku.trim() !== '' && a > 0) lines[sku.trim()] = floatval(lines[sku.trim()]) + a
    }
    for (const [sku, ds] of Object.entries(rec(c.discount_line_details))) {
      if (sku.trim() === '' || !Array.isArray(ds)) continue
      for (const d of ds) if (isRecord(d) && Object.keys(d).length) (details[sku.trim()] ??= []).push(d)
    }
  }
  if (total <= 0) return null
  return { type: 'discount', calculated_result: { discount_amount: total, discount_lines: lines, discount_line_details: details } }
}

function checkVoucherLimit(policy: PromoPolicy, ctx: PromoContext): string | null {
  const rule = policy.rules.find((r) => r.type === 'voucher')
  if (!rule) return null
  const totalQty = intval(rule.total_qty)
  const perCustomer = intval(rule.per_customer ?? 1)
  const used = intval(policy.meta.total_used)
  if (totalQty > 0 && used >= totalQty) return 'Mã giảm giá đã hết lượt sử dụng'
  const customerId = ctx.customer?.id ?? 0
  if (perCustomer > 0 && customerId > 0) {
    const uses = intval(rec(policy.meta.customer_uses)[String(customerId)])
    if (uses >= perCustomer) return 'Bạn đã sử dụng hết lượt cho mã này'
  }
  return null
}

/* ------------------------------------------------------------------ */
/* Câu tóm tắt + nhãn hiển thị                                         */
/* ------------------------------------------------------------------ */

type Badge = { text: string; class: string }

export function policyDisplayMeta(policy: Pick<PromoPolicy, 'type' | 'rules' | 'meta'>): { summary: string; badges: Badge[] } {
  const rules = Array.isArray(policy.rules) ? policy.rules : []
  let m: { summary: string; badges: Badge[] } = { summary: '', badges: [] }
  switch (policy.type) {
    case 1:
      m.summary = summarizeFixed(rules)
      break
    case 2:
      m.summary = summarizeBuyXGetY(rules)
      break
    case 4:
      m.summary =
        !rules.length || rules[0]!.type !== 'batch_price'
          ? 'Giá riêng theo batch'
          : `${list(rules[0]!.batch_ids).length} batch, giá ${formatMoneyText(rules[0]!.price)}`
      break
    case 5:
      m = summarizePercent(rules)
      break
    case 7:
      m.summary = summarizeLoyalty(rules)
      break
    case 10:
      m.summary = summarizeVoucher(rules)
      break
    case 12:
      m.summary = 'Quy tắc tùy chỉnh'
      break
    case 13:
      m.summary = summarizePool(rules)
      break
    case 15: {
      const r = rules.find((x) => isRecord(x) && x.type === 'buy_any_lowest_gift')
      m.summary = r ? `Mua đủ ${Math.max(1, intval(r.required_quantity ?? 4))} sản phẩm, tặng sản phẩm giá thấp nhất` : 'Mua đủ sản phẩm, tặng sản phẩm giá thấp nhất'
      break
    }
    case 14:
      m.summary = summarizeOrderTotalGift(rules, policy.meta)
      break
  }
  return appendRuntimeDisplay(m, isRecord(policy.meta) ? policy.meta : {})
}

function appendRuntimeDisplay(m: { summary: string; badges: Badge[] }, meta: PromoMeta) {
  const out = { summary: m.summary.trim(), badges: [...m.badges] }
  if (truthy(rec(meta.stacking).allow_with_other_policies)) out.badges.push({ text: 'Cho phép cộng dồn', class: 'bg-label-primary' })
  const schedule = rec(meta.schedule)
  const parts: string[] = []
  if (truthy(schedule.weekdays_enabled)) {
    const names: Record<number, string> = { 1: 'T2', 2: 'T3', 3: 'T4', 4: 'T5', 5: 'T6', 6: 'T7', 7: 'CN' }
    const labels = [...new Set(list(schedule.weekdays).map(intval).filter((d) => names[d]).map((d) => names[d]!))]
    if (labels.length) {
      out.badges.push({ text: 'Theo thứ', class: 'bg-label-warning' })
      parts.push(`Thứ: ${labels.join(', ')}`)
    }
  }
  if (truthy(schedule.time_range_enabled)) {
    const s = trim(schedule.time_start)
    const e = trim(schedule.time_end)
    if (s !== '' && e !== '') {
      out.badges.push({ text: 'Khung giờ', class: 'bg-label-info' })
      parts.push(`Giờ: ${s} - ${e}`)
    }
  }
  if (parts.length) out.summary = out.summary !== '' ? `${out.summary} · ${parts.join(' | ')}` : parts.join(' | ')
  return out
}

function summarizeFixed(rules: PromoRule[]): string {
  const rs = rules.filter((r) => r.type === 'fixed_price')
  if (!rs.length) return 'Giá cố định theo SKU'
  if (rs.length === 1) {
    const sku = trim(rs[0]!.sku)
    return `${sku ? `SKU ${sku}` : 'Sản phẩm chỉ định'} còn ${formatMoneyText(rs[0]!.price)}`
  }
  return `${rs.length} SKU áp giá cố định`
}

function giftText(options: unknown[]): string {
  if (!options.length) return 'tặng quà'
  const one = (g: unknown) => `${str(rec(g).sku ?? 'SP') || 'SP'} x${intval(rec(g).qty ?? 1)}`
  if (options.length === 1) return `tặng ${one(options[0])}`
  return `chọn 1 trong: ${options.map(one).join(' / ')}`
}

function summarizeBuyXGetY(rules: PromoRule[]): string {
  const rs = rules.filter((r) => r.type === 'buy_x_get_y')
  if (!rs.length) return 'Mua X tặng Y'
  const r = rs[0]!
  const more = rs.length > 1 ? ` (+${rs.length - 1} rule khác)` : ''
  if (truthy(r.buy_items)) {
    const items = list(r.buy_items)
    const buy = items.length === 1 ? `Mua ${intval(rec(items[0]).qty ?? 1)} SKU ${str(rec(items[0]).sku ?? '')}` : `${items.length} SP (mỗi SP SL riêng)`
    return `${buy}, ${giftText(list(r.gift_options))}${more}`
  }
  if (truthy(r.buy_skus)) {
    const skus = list(r.buy_skus)
    const buy = `Mua ${Math.max(1, intval(r.buy_qty ?? 1))} ${skus.length === 1 ? `SKU ${str(skus[0])}` : `${skus.length} SP (hoặc)`}`
    return `${buy}, ${giftText(list(r.gift_options))}${more}`
  }
  if (rs.length === 1) {
    const b = rec(r.buy)
    const g = rec(r.get)
    const bs = trim(b.sku)
    const gs = trim(g.sku)
    return `Mua ${bs ? `SKU ${bs}` : 'SP chỉ định'} x${Math.max(1, intval(b.qty ?? 1))}, tặng ${gs ? `SKU ${gs}` : 'SP quà'} x${Math.max(1, intval(g.qty ?? 1))}`
  }
  return `${rs.length} rule mua X tặng Y`
}

function summarizeOrderTotalGift(rules: PromoRule[], meta: PromoMeta): string {
  const labels: string[] = []
  for (const r of rules) {
    if (!isRecord(r) || r.type !== 'order_total_gift') continue
    for (const g of list(r.gift_options)) {
      if (!isRecord(g)) continue
      const sku = trim(g.sku)
      if (sku !== '') labels.push(`SKU ${sku} x${Math.max(1, intval(g.qty ?? 1))}`)
    }
    break
  }
  const min = floatval(rec(meta.conditions).min_order_total)
  let s = labels.length > 1 ? `Chọn 1 trong: ${labels.join(' / ')}` : `Tặng ${labels[0] ?? 'quà'}`
  if (min > 0) s += ` cho đơn từ ${formatMoneyText(min)}`
  return s
}

const modeOf = (m: unknown) => (m === 'unit' ? 'unit' : 'line')
const modePhrase = (m: string) => (m === 'unit' ? 'mỗi sản phẩm' : 'cho cả dòng SKU')
const modeBadge = (m: string) => (m === 'unit' ? 'Trần: mỗi sản phẩm' : 'Trần: cả dòng SKU')

function summarizePercent(rules: PromoRule[]): { summary: string; badges: Badge[] } {
  const rs = rules.filter((r) => r.type === 'percent_discount')
  if (!rs.length) return { summary: 'Giảm theo % theo SKU', badges: [] }
  const modes = [...new Set(rs.map((r) => modeOf(r.max_discount_mode ?? 'line')))]
  const badges: Badge[] = [modes.length === 1 ? { text: modeBadge(modes[0]!), class: 'bg-label-info' } : { text: 'Trần: hỗn hợp', class: 'bg-label-warning' }]
  if (rs.length > 1) badges.push({ text: `${rs.length} dòng SKU`, class: 'bg-label-secondary' })
  if (rs.length === 1) {
    const r = rs[0]!
    const sku = trim(r.sku)
    const name = sku ? `SKU ${sku}` : 'Sản phẩm chỉ định'
    const minQty = Math.max(1, intval(r.min_qty ?? 1))
    let s = minQty > 1 ? `${name} mua từ ${minQty} giảm ${formatNumberText(r.discount_percent)}%` : `${name} giảm ${formatNumberText(r.discount_percent)}%`
    const max = floatval(r.max_discount)
    s += max > 0 ? `, tối đa ${formatMoneyText(max)} ${modePhrase(modeOf(r.max_discount_mode ?? 'line'))}` : ', không đặt trần'
    return { summary: s, badges }
  }
  const grouped = new Map<string, PromoRule[]>()
  for (const r of rs) {
    const k = trim(r.sku) || '__no_sku__'
    grouped.set(k, [...(grouped.get(k) ?? []), r])
  }
  if (grouped.size === 1) {
    const [key, tier] = [...grouped][0]!
    const parts = [...tier]
      .sort((a, b) => intval(a.min_qty ?? 1) - intval(b.min_qty ?? 1))
      .map((r) => {
        const min = Math.max(1, intval(r.min_qty ?? 1))
        return `${min > 1 ? `từ ${min}` : 'từ 1'} giảm ${formatNumberText(r.discount_percent)}%`
      })
    return {
      summary: `${key !== '__no_sku__' ? `SKU ${key}` : 'Nhóm sản phẩm'} giảm theo SL: ${parts.join(', ')}`,
      badges: [...badges, { text: 'Theo SL', class: 'bg-label-warning' }],
    }
  }
  return { summary: `${rs.length} dòng SKU giảm theo %${modes.length === 1 ? `, ${modeBadge(modes[0]!)}` : ', có nhiều kiểu trần'}`, badges }
}

function summarizeLoyalty(rules: PromoRule[]): string {
  const rs = rules.filter((r) => r.type === 'loyalty')
  if (!rs.length) return 'Ưu đãi khách hàng thân thiết'
  if (rs.length === 1) {
    const r = rs[0]!
    let s = `Hạng ${trim(r.member_level ?? 'VIP')} giảm ${formatNumberText(r.discount_percent)}%`
    if (floatval(r.max_discount) > 0) s += `, tối đa ${formatMoneyText(r.max_discount)}`
    return s
  }
  return `${rs.length} hạng thành viên được giảm giá`
}

function summarizeVoucher(rules: PromoRule[]): string {
  if (!rules.length || rules[0]!.type !== 'voucher') return 'Voucher / mã giảm giá'
  const r = rules[0]!
  const type = trim(r.discount_type ?? 'percent')
  const value = floatval(r.discount_value)
  let s = type === 'fixed' ? `Voucher giảm ${formatMoneyText(value)}` : `Voucher giảm ${formatNumberText(value)}%`
  if (floatval(r.max_discount) > 0 && type !== 'fixed') s += `, tối đa ${formatMoneyText(r.max_discount)}`
  if (floatval(r.min_order_amount) > 0) s += `, đơn từ ${formatMoneyText(r.min_order_amount)}`
  return s
}

function summarizePool(rules: PromoRule[]): string {
  if (!rules.length || rules[0]!.type !== 'pool_combo_discount') return 'Combo nhóm sản phẩm'
  const r = rules[0]!
  const parts: string[] = []
  const combo = rec(r.combo_rule)
  if (floatval(combo.pct) > 0) parts.push(`Mua ${intval(combo.min_distinct_skus ?? 2)} SP khác nhau giảm ${formatNumberText(combo.pct)}%`)
  for (const raw of list(r.qty_tiers)) {
    const t = rec(raw)
    if (floatval(t.pct) > 0) parts.push(`Mua ${intval(t.min_qty ?? 1)} giảm ${formatNumberText(t.pct)}%`)
  }
  let s = parts.join('; ')
  const n = list(r.pool_skus).length
  if (n > 0) s += ` (${n} SP trong pool)`
  return s || 'Combo nhóm sản phẩm'
}
