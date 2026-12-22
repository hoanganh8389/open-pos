// Đối chiếu chia KHO QUÀ CHUNG với chính code POS cũ (tgs_pos/assets/js/pos-promotion.js,
// _calculateSharedGiftPoolAllocation). Sinh giỏ + chương trình đã chọn ngẫu nhiên (cases.json), dựng danh sách quà đúng
// khuôn getGiftProducts() rồi chạy hàm cũ với `this` giả → legacy-results.json. Test: packages/pos-core/src/promo/apply.legacy.test.ts.
//
//   node scripts/doi-chieu-kho-qua/run-legacy.mjs [đường dẫn pos-promotion.js]

import fs from 'node:fs'
import path from 'node:path'
import { fileURLToPath } from 'node:url'

import { readLegacyCheckout } from '../read-legacy-checkout.mjs'

const dir = path.dirname(fileURLToPath(import.meta.url))
const legacyPath = process.argv[2]
const legacySource = legacyPath ? fs.readFileSync(legacyPath, 'utf8') : readLegacyCheckout('pos-promotion.js')
const src = legacySource.replaceAll('\r', '')

// Cắt nguyên thân hàm cũ ra để chạy, không chép tay.
const start = src.indexOf('  _calculateSharedGiftPoolAllocation(gifts = []) {')
const end = src.indexOf('\n  /**\n   * Chốt mỗi chương trình', start)
if (start < 0 || end < 0) throw new Error('Không tìm thấy _calculateSharedGiftPoolAllocation trong ' + (legacyPath ?? 'pinned Git source'))
const body = src.slice(start, end).trim().replace(/^_calculateSharedGiftPoolAllocation\(gifts = \[\]\) \{/, '').replace(/\},\s*$/, '')
const legacyAllocate = new Function('gifts = []', body)

// Bộ sinh số giả ngẫu nhiên cố định (chạy lại ra đúng bộ cũ).
let seed = 20261102
const rnd = () => ((seed = (seed * 1103515245 + 12345) % 2147483648) / 2147483648)
const pick = (a) => a[Math.floor(rnd() * a.length)]
const int = (lo, hi) => lo + Math.floor(rnd() * (hi - lo + 1))

const SKUS = ['S1', 'S2', 'S3', 'S4']
let productSeq = 1000

function genCase(id) {
  const lines = []
  const nLines = int(1, 4)
  for (let i = 0; i < nLines; i++) {
    const ratio = pick([1, 1, 1, 4])
    // Có ca hai dòng cùng mã (buy_sku không đoán được dòng nguồn → không tính chi phí theo dòng, như POS cũ).
    lines.push({ key: `L${i}`, sku: i > 0 && rnd() < 0.2 ? lines[0].sku : pick(SKUS), unitPrice: pick([90000, 150000, 325000, 640000]) * ratio, qty: int(1, 6), unitRatio: ratio })
  }
  const pools = ['order_total_gift', 'kho_b']
  const applied = []
  const nPromos = int(1, 4)
  for (let p = 0; p < nPromos; p++) {
    const pid = 100 + p
    const poolMode = pick(['shared', 'shared', 'legacy', ''])
    const poolKey = poolMode === '' ? '' : pick(pools)
    const poolMeta = poolMode ? { gift_pool_mode: poolMode, gift_pool_key: poolKey, gift_pool_max: int(1, 6), gift_entitlement: int(1, 6) } : {}
    if (rnd() < 0.2) {
      const allocs = []
      const n = int(1, 2)
      for (let i = 0; i < n; i++) {
        const l = pick(lines)
        allocs.push({ product_id: productSeq++, sku: l.sku, product_name: l.sku, unit_name: '', unit_ratio: l.unitRatio, gift_quantity: int(1, 3), source_cart_key: l.key, source_sale_quantity: int(1, 6) })
      }
      applied.push({ id: pid, name: `KM ${pid}`, code: '', type: 'buy_any_lowest_gift', priority: 1, allow_with_other_policies: true, rule_summary: '', rule_badges: [], calculated_result: { required_quantity: int(2, 4), lowest_gift_allocations: allocs, ...poolMeta } })
      continue
    }
    const giftQtyOptions = {}
    const group = (groupId) => {
      const order = rnd() < 0.3
      const g = {
        buy_sku: order ? '' : pick(lines).sku,
        buy_qty_required: order ? 0 : int(1, 8),
        gift_threshold: order ? pick([300000, 500000, 1000000]) : 0,
        source_sale_quantity: int(0, 6),
        ...(order ? { gift_scope: 'order' } : {}),
      }
      if (rnd() < 0.6) {
        Object.assign(g, { free_items: int(1, 5), gift_qty_per_time: int(1, 2), free_product_id: productSeq++, free_product_sku: `G${productSeq}`, free_product_name: 'Quà', unit_ratio: 1 })
      } else {
        const n = int(2, 3)
        g.pending_gift_choice = true
        g.times = int(1, 4)
        g.gift_qty_per_time = int(0, 2)
        g.gift_options = Array.from({ length: n }, () => ({ product_id: productSeq++, sku: `G${productSeq}`, product_name: 'Quà', qty: int(1, 2), unit_ratio: 1 }))
        giftQtyOptions[groupId] = g.gift_options.map(() => int(0, 2))
      }
      return g
    }
    const main = group(String(pid))
    const extra = rnd() < 0.35 ? Array.from({ length: int(1, 2) }, (_, i) => group(`${pid}_eg${i}`)) : []
    applied.push({
      id: pid,
      name: `KM ${pid}`,
      code: '',
      type: 'buy_x_get_y',
      priority: 1,
      allow_with_other_policies: true,
      rule_summary: '',
      rule_badges: [],
      calculated_result: { discount_amount: 0, ...main, ...poolMeta, ...(extra.length ? { extra_gifts: extra } : {}) },
      giftOptionQtys: giftQtyOptions,
    })
  }
  return { id, lines, applied, manualQty: {} }
}

/** Danh sách quà đúng khuôn getGiftProducts() của POS cũ (các trường dùng khi chia kho). */
function legacyGifts(c) {
  const gifts = []
  for (const promo of c.applied) {
    const r = promo.calculated_result
    if (promo.type === 'buy_any_lowest_gift') {
      r.lowest_gift_allocations.forEach((a, i) => {
        gifts.push({
          myKey: `${promo.id}_lowest_${i}`,
          buySku: '', buyQtyRequired: Number(r.required_quantity || 4) || 4, promoId: `${promo.id}_lowest_${i}`, parentPromoId: promo.id,
          productId: a.product_id, quantity: a.gift_quantity, suggestedQty: a.gift_quantity, sourceCartKey: a.source_cart_key,
          sourceSaleQty: Number(a.source_sale_quantity || a.gift_quantity) || a.gift_quantity, isGift: true, isManualGift: false, lowestGift: true,
          giftPoolMode: r.gift_pool_mode || '', giftPoolKey: r.gift_pool_key || '',
        })
      })
      continue
    }
    const push = (myKey, g, isMain, fields) => gifts.push({
      myKey,
      buySku: g.buy_sku || '',
      giftScope: isMain ? (r.gift_scope === 'order' ? 'order' : 'line') : (g.gift_scope === 'order' || r.gift_scope === 'order' ? 'order' : 'line'),
      giftThreshold: isMain ? Number(r.gift_threshold || 0) || 0 : Number(g.gift_threshold || r.gift_threshold || 0) || 0,
      buyQtyRequired: Number(g.buy_qty_required || 0) || 0,
      sourceSaleQty: isMain ? Number(r.source_sale_quantity || 0) || 0 : Number(g.source_sale_quantity || r.source_sale_quantity || 0) || 0,
      isGift: true, isManualGift: true,
      ...(isMain ? { giftPoolMode: r.gift_pool_mode || '', giftPoolKey: r.gift_pool_key || '' } : {}),
      ...fields,
    })
    const group = (g, gid, isMain) => {
      if (g.free_items > 0 && !g.pending_gift_choice) {
        push(`${gid}_fixed`, g, isMain, { promoId: isMain ? promo.id : gid, giftQtyPerTime: Number(g.gift_qty_per_time || 1) || 1, productId: g.free_product_id, quantity: g.free_items, suggestedQty: g.free_items })
      }
      if (g.pending_gift_choice && Array.isArray(g.gift_options)) {
        const qtys = promo.giftOptionQtys?.[gid] || []
        g.gift_options.forEach((opt, i) => {
          if (!(qtys[i] > 0)) return
          push(`${gid}_opt${i}`, g, isMain, { promoId: `${gid}_opt${i}`, giftQtyPerTime: Number(opt.qty || g.gift_qty_per_time || 1) || 1, productId: opt.product_id, quantity: qtys[i] * (opt.qty || 1), suggestedQty: qtys[i] * (opt.qty || 1) })
        })
      }
    }
    group(r, String(promo.id), true)
    ;(r.extra_gifts || []).forEach((eg, i) => group(eg, `${promo.id}_eg${i}`, false))
  }
  return gifts
}

const cases = []
const results = []
for (let id = 1; id <= 400; id++) {
  const c = genCase(id)
  const gifts = legacyGifts(c)
  // Một phần ca: thu ngân sửa tay vài suất (hạ xuống, có khi về 0) → suất đó được ưu tiên khi chia.
  const manualQty = {}
  for (const g of gifts) if (g.isManualGift && rnd() < 0.25) manualQty[g.myKey] = int(0, g.suggestedQty)
  c.manualQty = manualQty
  const keyOf = (g) => `${g.promoId}_${g.productId || 'noProduct'}`
  const byLegacyKey = new Map(gifts.map((g) => [keyOf(g), g.myKey]))
  const stub = {
    getCurrentTab: () => ({ cart: c.lines.map((l) => ({ cartKey: l.key, sku: l.sku, qty: l.qty * l.unitRatio, unitPrice: l.unitPrice, ratio: l.unitRatio })) }),
    isPromotionGiftCartItem: () => false,
    getItemBaseQty: (item) => item.qty,
    getSelectedSaleUnitRatio: (item) => item.ratio,
    getDisplayPriceByUnit: (item) => item.unitPrice,
    getTotalPrice: () => c.lines.reduce((t, l) => t + l.unitPrice * l.qty, 0),
    _manualGiftKey: keyOf,
    isManualGiftEnabled: () => true,
    getManualGiftQty: (gift) => manualQty[byLegacyKey.get(keyOf(gift))] ?? (gift.suggestedQty ?? gift.quantity ?? 1),
    manualGiftQtyTouched: Object.fromEntries(gifts.filter((g) => g.myKey in manualQty).map((g) => [keyOf(g), true])),
  }
  const alloc = legacyAllocate.call(stub, gifts)
  // Kết quả cuối mỗi suất = min(số muốn tặng, số kho cấp) — như _allocateGiftQuantities (chưa kẹp tồn).
  const qty = {}
  for (const g of gifts) {
    const max = Math.max(0, Math.floor(Number(g.suggestedQty ?? g.quantity ?? 0)))
    const want = g.myKey in manualQty ? Math.min(max, manualQty[g.myKey]) : max
    const k = keyOf(g)
    qty[g.myKey] = alloc.has(k) ? Math.min(want, alloc.get(k)) : want
  }
  cases.push(c)
  results.push({ id, qty })
}

fs.writeFileSync(path.join(dir, 'cases.json'), JSON.stringify(cases))
fs.writeFileSync(path.join(dir, 'legacy-results.json'), JSON.stringify(results))
const pooled = results.filter((r, i) => legacyGifts(cases[i]).some((g) => g.giftPoolMode === 'shared' && g.giftPoolKey)).length
const trimmed = results.filter((r, i) => legacyGifts(cases[i]).some((g) => r.qty[g.myKey] < Math.floor(g.suggestedQty))).length
console.log(`${cases.length} ca, ${pooled} ca có kho chung, ${trimmed} ca có suất bị cắt/hạ`)
