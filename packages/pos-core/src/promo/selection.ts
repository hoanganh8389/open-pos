import type { PromotionResult } from './types'

// Màn chọn khuyến mãi: port luật chọn của POS cũ (tgs_pos/assets/js/pos-promotion.js — buildPromotionSelectionRows,
// sortPromotionSelectionRows, getPromotionSelectionRowDisabledReason, normalizeSelectedPromotionRowKeys,
// autoSelectSinglePricePromotionRows, togglePromotionSelectionRow, _buildAppliedPromotionsFromSelections,
// getEffectiveAppliedPromotions). Mỗi chương trình đủ điều kiện sinh ra các DÒNG CHỌN:
//   - "discount": một dòng cho mỗi mã được giảm (chỉ giá cố định / giảm % / giá theo lô — như POS cũ);
//   - "gift": một dòng cho mỗi quà (quà cố định, hoặc từng lựa chọn của nhóm "chọn 1 trong");
//   - "lowest_gift_bundle": mua đủ tặng món rẻ nhất.
// Khác POS cũ (Q23, chốt 02/11): combo nhóm (13) và tuỳ chỉnh (12) CÓ dòng chọn (POS cũ không có → không bao giờ áp
// được); giá theo lô (4) giảm tiền thật (compute.ts withBatchDiscount). Giữ như POS cũ: voucher / VIP chỉ qua nhập mã;
// một mã có nhiều chương trình đổi giá thì tự tick chương trình MỚI NHẤT.

export type SelectionRowType = 'discount' | 'gift' | 'lowest_gift_bundle'

export type SelectionRow = {
  rowKey: string
  promoId: number
  promoOrder: number
  promoType: string
  promoCode: string
  promoName: string
  allowStack: boolean
  /** 'order' = quà cấp đơn (theo tổng tiền), xung đột với mọi chương trình khác trừ khi cả hai cho cộng dồn. */
  giftScope: string
  scopeSkus: string[]
  stockQty: number | null
  displayStock: number
  groupId: string
  groupIndex: number
  /** Có = dòng thuộc nhóm "chọn 1 trong". */
  optionIndex: number | null
  rowType: SelectionRowType
  giftPoolMode: string
  giftPoolKey: string
  giftPoolMax: number
  giftEntitlement: number
  productId: number
  sku: string
  productName: string
  unitName: string
  unitRatio: number
  giftQty: number
  /** Giá niêm yết của 1 ĐVT (dòng quà: giá trị quà). */
  listPrice: number
  /** Giá sau khuyến mãi để hiển thị; '' = không tính được. */
  promoPrice: number | ''
  buySku: string
  buyQtyRequired: number
  lowestGiftAllocations: Record<string, unknown>[]
}

/** Thông tin hiển thị lấy từ giỏ / danh mục (POS cũ đọc thẳng state). */
export type SelectionDisplay = {
  productName: (sku: string, productId: number) => string
  /** Giá 1 ĐVT (theo tên ĐVT nếu có). */
  retailPrice: (sku: string, unitName: string, unitRatio: number | null) => number
  unitName: (sku: string, preferred: string, ratio: number | null) => string
  /** Tổng số lượng bán của mã trong giỏ. */
  skuQty: (sku: string) => number
  productId: (sku: string) => number
}

type Calc = Record<string, unknown>

/** Chương trình giảm giá theo mã (có dòng chọn "discount", tự tick khi mã chỉ có một chương trình). */
export const PRICE_TYPES: readonly string[] = ['fixed_price', 'percent_discount', 'batch_price', 'pool_combo_discount', 'discount']
const num = (v: unknown) => (Number.isFinite(Number(v)) ? Number(v) : 0)
const s = (v: unknown) => (v === null || v === undefined ? '' : String(v))
const lowerSkus = (v: unknown): string[] => (Array.isArray(v) ? v : [v]).map((x) => s(x).trim().toLowerCase()).filter(Boolean)

export function rowKeyOf(r: Pick<SelectionRow, 'promoId' | 'groupId' | 'optionIndex' | 'productId' | 'rowType'>): string {
  return [s(r.promoId), s(r.groupId), r.optionIndex === null ? '' : String(r.optionIndex), r.productId ? String(r.productId) : '', r.rowType].join('|')
}

function stockOf(v: unknown): number | null {
  if (v === null || v === undefined || v === '') return null
  const n = Number(v)
  return Number.isFinite(n) ? n : null
}

function scopeFromResult(result: Calc): string[] {
  const set = new Set<string>([...lowerSkus(result.buy_skus ?? []), ...lowerSkus(result.matched_skus ?? []), ...lowerSkus(result.buy_sku ?? [])])
  for (const it of Array.isArray(result.buy_items) ? result.buy_items : []) for (const x of lowerSkus((it as Calc)?.sku)) set.add(x)
  return [...set]
}

function scopeSkusFor(promo: PromotionResult, result: Calc, rowSku: string): string[] {
  const own = rowSku.trim().toLowerCase()
  if (promo.type === 'percent_discount' || promo.type === 'batch_price') return own ? [own] : []
  const scope = scopeFromResult(result)
  return scope.length ? scope : own ? [own] : []
}

function promoPriceFor(result: Calc, sku: string, retail: number, qty: number): number | '' {
  if (num(result.batch_price) > 0) return Math.max(0, num(result.batch_price))
  if (!(retail > 0) || !(qty > 0)) return ''
  const details = Array.isArray((result.discount_line_details as Calc | undefined)?.[sku]) ? ((result.discount_line_details as Calc)[sku] as Calc[]) : []
  const fixed = details.find((d) => d.kind === 'fixed_price')
  if (fixed && num(fixed.fixed_price) > 0) return Math.max(0, num(fixed.fixed_price))
  const bundle = details.find((d) => d.kind === 'fixed_bundle')
  if (bundle && num(bundle.fixed_discount_amount) > 0) return Math.max(0, retail - num(bundle.fixed_discount_amount))
  const line = Math.max(0, num((result.discount_lines as Calc | undefined)?.[sku]))
  if (line > 0) return Math.max(0, retail - line / qty)
  const matched = Array.isArray(result.matched_skus) ? result.matched_skus : []
  const total = Math.max(0, num(result.discount_amount))
  if (total > 0 && matched.length) return Math.max(0, retail - total / matched.length / qty)
  return ''
}

/** buildPromotionSelectionRows + sortPromotionSelectionRows. */
export function buildSelectionRows(promotions: readonly PromotionResult[], d: SelectionDisplay): SelectionRow[] {
  const rows: SelectionRow[] = []
  const push = (r: Omit<SelectionRow, 'rowKey' | 'displayStock' | 'listPrice'> & { retail: number }) => {
    const { retail, ...rest } = r
    const ratio = r.unitRatio > 0 ? r.unitRatio : 1
    const row: SelectionRow = {
      ...rest,
      listPrice: retail,
      // Như POS cũ: tồn không phải số hữu hạn (dòng "món rẻ nhất" là vô hạn) thì hiển thị 0.
      displayStock: r.stockQty !== null && Number.isFinite(r.stockQty) ? Math.max(0, Math.floor(r.stockQty / ratio)) : 0,
      rowKey: '',
    }
    row.rowKey = rowKeyOf(row)
    rows.push(row)
  }

  promotions.forEach((promo, promoOrder) => {
    const result = promo.calculated_result
    if (!result || typeof result !== 'object') return
    const code = s(promo.code)
    const display = (name: string) => (code ? `${name.trim()} (${code})` : name.trim())
    const base = { promoId: promo.id, promoOrder, promoType: promo.type, promoCode: code, promoName: promo.name, allowStack: promo.allow_with_other_policies }
    const pool = (src: Calc) => ({
      giftPoolMode: s(src.gift_pool_mode ?? result.gift_pool_mode).toLowerCase(),
      giftPoolKey: s(src.gift_pool_key ?? result.gift_pool_key),
      giftPoolMax: num(src.gift_pool_max ?? result.gift_pool_max),
      giftEntitlement: num(src.gift_entitlement ?? result.gift_entitlement),
    })

    if (promo.type === 'buy_any_lowest_gift') {
      const allocations = (Array.isArray(result.lowest_gift_allocations) ? result.lowest_gift_allocations : []) as Calc[]
      const first = allocations[0]
      if (first && num(first.product_id)) {
        push({
          ...base,
          ...pool(result),
          giftScope: '',
          scopeSkus: allocations.map((a) => s(a.sku)).filter(Boolean),
          stockQty: Number.POSITIVE_INFINITY,
          groupId: String(promo.id),
          groupIndex: 0,
          optionIndex: null,
          rowType: 'lowest_gift_bundle',
          productId: num(first.product_id),
          sku: '',
          productName: promo.name.trim() || display('Mua đủ - tặng hàng giá thấp nhất'),
          unitName: s(first.unit_name),
          unitRatio: num(first.unit_ratio) || 1,
          giftQty: num(result.gift_quantity) || allocations.reduce((t, a) => t + num(a.gift_quantity), 0),
          retail: num(first.retail_price),
          promoPrice: '',
          buySku: '',
          buyQtyRequired: 0,
          lowestGiftAllocations: allocations,
        })
      }
    } else if (promo.type === 'buy_x_get_y') {
      const giftRow = (groupId: string, groupIndex: number, opt: Calc, qty: number, src: Calc, optionIndex: number | null) => {
        const productId = num(opt.product_id ?? opt.free_product_id)
        const sku = s(opt.sku ?? opt.free_product_sku ?? opt.gift_product_sku ?? opt.gift_sku)
        const ratio = opt.unit_ratio === undefined || opt.unit_ratio === null ? null : num(opt.unit_ratio)
        const unitName = d.unitName(sku, s(opt.unit_name), ratio)
        push({
          ...base,
          ...pool(src),
          giftScope: s(src.gift_scope ?? result.gift_scope).toLowerCase(),
          scopeSkus: scopeSkusFor(promo, src, sku),
          stockQty: stockOf(opt.stock_qty),
          groupId,
          groupIndex,
          optionIndex,
          rowType: 'gift',
          productId,
          sku,
          productName: display(s(opt.product_name ?? opt.free_product_name) || 'Quà tặng'),
          unitName,
          unitRatio: ratio || 1,
          giftQty: qty,
          retail: d.retailPrice(sku, unitName, ratio),
          promoPrice: '',
          buySku: s(src.buy_sku),
          buyQtyRequired: num(src.buy_qty_required),
          lowestGiftAllocations: [],
        })
      }
      const groupRows = (src: Calc, groupId: string, groupIndex: number) => {
        if (num(src.free_items) > 0 && num(src.free_product_id)) giftRow(groupId, groupIndex, src, num(src.free_items), src, null)
        if (Array.isArray(src.gift_options)) {
          const times = Math.trunc(num(src.times)) || 1
          ;(src.gift_options as Calc[]).forEach((opt, i) => giftRow(groupId, groupIndex, opt, times * (num(opt.qty) || 1), src, i))
        }
      }
      groupRows(result, String(promo.id), 0)
      if (Array.isArray(result.extra_gifts)) (result.extra_gifts as Calc[]).forEach((g, i) => groupRows(g, `${promo.id}_eg${i}`, i + 1))
    }

    // Mã được giảm: matched_skus; combo nhóm / tuỳ chỉnh không có matched_skus → lấy theo discount_lines.
    const discountSkus = PRICE_TYPES.includes(promo.type)
      ? Array.isArray(result.matched_skus) && result.matched_skus.length
        ? (result.matched_skus as unknown[]).map(s)
        : Object.keys((result.discount_lines as Calc | undefined) ?? {})
      : []
    if (discountSkus.length) {
      discountSkus.forEach((sku, index) => {
        const details = Array.isArray((result.discount_line_details as Calc | undefined)?.[sku]) ? ((result.discount_line_details as Calc)[sku] as Calc[]) : []
        const withUnit = details.find((x) => s(x.unit_name).trim() !== '' || num(x.unit_ratio) > 0)
        const named = details.find((x) => s(x.unit_name).trim() !== '')
        const ratio = withUnit ? num(withUnit.unit_ratio) || null : null
        const unitName = named ? s(named.unit_name).trim() : d.unitName(sku, '', ratio)
        const retail = d.retailPrice(sku, unitName, ratio)
        push({
          ...base,
          giftPoolMode: '',
          giftPoolKey: '',
          giftPoolMax: 0,
          giftEntitlement: 0,
          giftScope: '',
          scopeSkus: scopeSkusFor(promo, result, sku),
          stockQty: null,
          groupId: `${promo.id}_discount_${index}`,
          groupIndex: index,
          optionIndex: null,
          rowType: 'discount',
          productId: d.productId(sku),
          sku,
          productName: display(d.productName(sku, 0)),
          unitName,
          unitRatio: ratio || 1,
          giftQty: 0,
          retail,
          promoPrice: promoPriceFor(result, sku, retail, d.skuQty(sku)),
          buySku: '',
          buyQtyRequired: 0,
          lowestGiftAllocations: [],
        })
      })
    }
  })
  return sortRows(rows)
}

function sortRows(rows: SelectionRow[]): SelectionRow[] {
  const entries = rows.map((row, index) => {
    const isLowest = row.promoType === 'buy_any_lowest_gift' || row.rowType === 'lowest_gift_bundle'
    const isDiscount = row.rowType === 'discount' || PRICE_TYPES.includes(row.promoType)
    const isGift = row.rowType === 'gift' || row.rowType === 'lowest_gift_bundle'
    const bucket = isLowest ? -1 : isDiscount ? 0 : isGift && row.displayStock > 0 ? 1 : isGift ? 2 : 3
    return { row, index, bucket, option: row.optionIndex === null ? Number.MAX_SAFE_INTEGER : row.optionIndex }
  })
  entries.sort((a, b) => {
    if (a.bucket !== b.bucket) return a.bucket - b.bucket
    if (a.bucket !== 0 && a.row.displayStock !== b.row.displayStock) return b.row.displayStock - a.row.displayStock
    if (a.row.promoOrder !== b.row.promoOrder) return a.row.promoOrder - b.row.promoOrder
    if (a.row.promoId !== b.row.promoId) return String(a.row.promoId).localeCompare(String(b.row.promoId), 'vi')
    if (a.row.groupIndex !== b.row.groupIndex) return a.row.groupIndex - b.row.groupIndex
    if (a.option !== b.option) return a.option - b.option
    return a.index - b.index
  })
  return entries.map((e) => e.row)
}

/* ------------------------------------------------------------------ */
/* Tick / bỏ tick                                                      */
/* ------------------------------------------------------------------ */

export type Selected = Readonly<Record<string, true>>
export type DisabledReason = '' | 'out_of_stock' | 'conflict'

const isGiftRow = (r: SelectionRow) => r.rowType === 'gift' || r.rowType === 'lowest_gift_bundle'
const isChoiceRow = (r: SelectionRow) => r.rowType === 'gift' && r.optionIndex !== null

export function isOutOfStock(r: SelectionRow): boolean {
  return r.rowType === 'gift' && r.displayStock <= 0
}

function productKey(r: SelectionRow): string {
  const scope = r.scopeSkus.map((x) => x.trim().toLowerCase()).filter(Boolean)
  if (scope.length) return `scope:${[...scope].sort().join(',')}`
  const sku = r.sku.trim().toLowerCase()
  if (sku) return `sku:${sku}`
  return r.productId ? `product:${r.productId}` : ''
}

/** Vì sao dòng không tick được: hết quà / trùng sản phẩm với dòng đã tick của chương trình khác (không cùng cho cộng dồn). */
export function disabledReason(rowKey: string, selected: Selected, rows: readonly SelectionRow[]): DisabledReason {
  const target = rows.find((r) => r.rowKey === rowKey)
  if (!target) return ''
  if (isOutOfStock(target)) return 'out_of_stock'
  if (selected[rowKey]) return ''
  const targetScope = target.scopeSkus.map((x) => x.trim().toLowerCase()).filter(Boolean)
  const targetKey = productKey(target)
  const targetOrder = isGiftRow(target) && target.giftScope === 'order'
  if (!targetKey && !targetScope.length && !targetOrder) return ''
  const conflict = rows.some((r) => {
    if (!selected[r.rowKey] || r.rowKey === rowKey || r.promoId === target.promoId) return false
    const rOrder = isGiftRow(r) && r.giftScope === 'order'
    if (targetOrder || rOrder) return !(r.allowStack && target.allowStack)
    const rScope = r.scopeSkus.map((x) => x.trim().toLowerCase()).filter(Boolean)
    const overlap = targetScope.length > 0 && rScope.length > 0 && targetScope.some((x) => rScope.includes(x))
    if (!overlap && productKey(r) !== targetKey) return false
    return !(r.allowStack && target.allowStack)
  })
  return conflict ? 'conflict' : ''
}

/** Giữ các dòng đã tick còn hợp lệ, theo thứ tự hiển thị; mỗi nhóm "chọn 1 trong" một dòng. */
export function normalizeSelection(selected: Selected, rows: readonly SelectionRow[]): Selected {
  const out: Record<string, true> = {}
  const groups = new Set<string>()
  for (const r of rows) {
    if (!selected[r.rowKey] || isOutOfStock(r)) continue
    const g = isChoiceRow(r) ? r.groupId : ''
    if (g && groups.has(g)) continue
    if (disabledReason(r.rowKey, out, rows) === '') {
      out[r.rowKey] = true
      if (g) groups.add(g)
    }
  }
  return out
}

/** Mã chỉ có (các) dòng đổi giá của MỘT chương trình phù hợp → tự tick chương trình mới nhất (id lớn nhất). */
export function autoSelectPriceRows(rows: readonly SelectionRow[], selected: Selected): Selected {
  const current: Record<string, true> = { ...selected }
  const byProduct = new Map<string, SelectionRow[]>()
  for (const r of rows) {
    if (r.rowType !== 'discount' || !PRICE_TYPES.includes(r.promoType)) continue
    const sku = r.sku.trim().toLowerCase()
    const key = sku ? `sku:${sku}` : r.productId ? `product:${r.productId}` : ''
    if (!key) continue
    byProduct.set(key, [...(byProduct.get(key) ?? []), r])
  }
  for (const productRows of byProduct.values()) {
    if (productRows.some((r) => current[r.rowKey])) continue
    const newest = Math.max(...productRows.map((r) => r.promoId))
    for (const r of productRows.filter((x) => x.promoId === newest)) {
      if (current[r.rowKey]) continue
      if (disabledReason(r.rowKey, current, rows) !== '') continue
      current[r.rowKey] = true
    }
  }
  return normalizeSelection(current, rows)
}

/** Bấm vào một dòng. Trả lại lựa chọn mới, hoặc lý do bị chặn (giữ nguyên lựa chọn). */
export function toggleRow(rowKey: string, selected: Selected, rows: readonly SelectionRow[]): { selected: Selected; blocked: DisabledReason } {
  const blocked = disabledReason(rowKey, selected, rows)
  if (blocked) return { selected, blocked }
  const row = rows.find((r) => r.rowKey === rowKey)
  const next: Record<string, true> = { ...selected }
  if (next[rowKey]) {
    delete next[rowKey]
  } else {
    if (row && isChoiceRow(row)) for (const r of rows) if (isChoiceRow(r) && r.groupId === row.groupId) delete next[r.rowKey]
    next[rowKey] = true
  }
  return { selected: normalizeSelection(next, rows), blocked: '' }
}

/** Dựng lại lựa chọn khi giỏ đổi: giữ dòng còn tồn tại, tự tick dòng giá, chuẩn hoá. */
export function refreshSelection(rows: readonly SelectionRow[], previous: Selected): Selected {
  const kept: Record<string, true> = {}
  for (const r of rows) if (previous[r.rowKey]) kept[r.rowKey] = true
  return autoSelectPriceRows(rows, kept)
}

/* ------------------------------------------------------------------ */
/* Chương trình được áp                                                */
/* ------------------------------------------------------------------ */

export type AppliedPromotion = PromotionResult & {
  /** Áp qua nhập mã (voucher / mã tay). */
  viaCoupon?: boolean
  /** Nhóm "chọn 1 trong" → số lượng theo từng lựa chọn (khoá nhóm). */
  giftOptionQtys?: Record<string, number[]>
}

/** _buildAppliedPromotionsFromSelections: chương trình có ít nhất một dòng được tick (+ mã đã nhập). */
export function buildAppliedPromotions(available: readonly PromotionResult[], rows: readonly SelectionRow[], selected: Selected, coupons: readonly AppliedPromotion[] = []): AppliedPromotion[] {
  const picked = rows.filter((r) => selected[r.rowKey])
  const ids = [...new Set(picked.map((r) => r.promoId))]
  const out: AppliedPromotion[] = [...coupons]
  for (const id of ids) {
    const src = available.find((p) => p.id === id)
    if (!src) continue
    const promo: AppliedPromotion = JSON.parse(JSON.stringify(src)) as AppliedPromotion
    const result = promo.calculated_result
    if (promo.type === 'buy_any_lowest_gift') result.selection_confirmed = true
    // Chương trình giảm theo mã: chỉ giảm cho mã có dòng được tick. POS cũ giảm cho MỌI mã của chương trình dù chỉ tick
    // một dòng → mã kia đang dùng chương trình khác bị giảm hai lần (phát hiện khi thêm dòng chọn cho combo, 02/11).
    if (PRICE_TYPES.includes(promo.type) && result.discount_lines && typeof result.discount_lines === 'object') {
      const skus = new Set(picked.filter((r) => r.promoId === id && r.rowType === 'discount').map((r) => r.sku))
      const lines = Object.fromEntries(Object.entries(result.discount_lines as Calc).filter(([sku]) => skus.has(sku)))
      result.discount_lines = lines
      result.discount_amount = Object.values(lines).reduce((t: number, v) => t + num(v), 0)
      if (Array.isArray(result.matched_skus)) result.matched_skus = (result.matched_skus as unknown[]).filter((x) => skus.has(s(x)))
      if (result.discount_line_details && typeof result.discount_line_details === 'object') {
        result.discount_line_details = Object.fromEntries(Object.entries(result.discount_line_details as Calc).filter(([sku]) => skus.has(sku)))
      }
    }
    if (promo.type === 'buy_x_get_y') {
      const mine = picked.filter((r) => r.promoId === id)
      result.selected_scope_skus = [...new Set(mine.flatMap((r) => r.scopeSkus).map((x) => x.trim()).filter(Boolean))]
      const byGroup = new Map<string, SelectionRow[]>()
      for (const r of mine) byGroup.set(r.groupId, [...(byGroup.get(r.groupId) ?? []), r])
      promo.giftOptionQtys = {}
      const applyGroup = (g: Calc, groupId: string) => {
        const chosen = byGroup.get(groupId) ?? []
        if (num(g.free_items) > 0 && num(g.free_product_id) && !chosen.some((r) => r.rowType === 'gift' && r.optionIndex === null)) g.free_items = 0
        if (Array.isArray(g.gift_options)) {
          const opt = chosen.find((r) => r.optionIndex !== null)
          const times = Math.max(0, Math.trunc(num(g.times)))
          const qtys = new Array<number>(g.gift_options.length).fill(0)
          if (opt && opt.optionIndex !== null) qtys[opt.optionIndex] = times
          else g.times = 0
          promo.giftOptionQtys![groupId] = qtys
        }
      }
      applyGroup(result, String(id))
      if (Array.isArray(result.extra_gifts)) {
        result.extra_gifts = (result.extra_gifts as Calc[]).map((g, i) => {
          const copy = { ...g }
          applyGroup(copy, `${id}_eg${i}`)
          return copy
        })
      }
    }
    out.push(promo)
  }
  return out
}
