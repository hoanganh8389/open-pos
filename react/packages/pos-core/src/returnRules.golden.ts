// [2026-12-25 Võ Hoàng] G8 — bộ sinh giỏ mẫu hoàn / đổi (TS == PHP, lệch 1 đồng là đỏ) cho shop nguồn `local` (đóng góp)
// Mã hàng / chi nhánh / MST giả; không có dữ liệu khách thật. Sửa luật thì chạy lại:
//   UPDATE_GOLDEN=1 npx vitest run packages/pos-core/src/returnRules.golden.test.ts
import { netFromGross } from './tax'
import { computeReturnRules, type ReturnDone, type ReturnProblem, type ReturnRuleInput, type ReturnRuleResult, type ReturnSoldLine } from './returnRules'

export const RETURN_GOLDEN_COUNT = 800
export const RETURN_GOLDEN_SEED = 20261225

export type ReturnGoldenCase = { id: string; input: ReturnRuleInput; expected: ReturnRuleResult | { problem: ReturnProblem } }
export type ReturnGoldenFile = { version: 1; seed: number; note: string; cases: ReturnGoldenCase[] }

function rng(seed: number) {
  let s = seed >>> 0
  const next = () => {
    s = (s + 0x6d2b79f5) >>> 0
    let t = s
    t = Math.imul(t ^ (t >>> 15), t | 1)
    t ^= t + Math.imul(t ^ (t >>> 7), t | 61)
    return ((t ^ (t >>> 14)) >>> 0) / 4294967296
  }
  return {
    next,
    int: (a: number, b: number) => a + Math.floor(next() * (b - a + 1)),
    chance: (p: number) => next() < p,
    pick: <T,>(xs: readonly T[]): T => xs[Math.floor(next() * xs.length)]!,
  }
}

const METHODS = [{ code: 'TM', name: 'Tiền mặt' }, { code: 'CK', name: 'Chuyển khoản' }, { code: 'QR', name: 'QR' }, { code: 'POS', name: 'Thẻ' }]

export function returnGoldenCases(seed = RETURN_GOLDEN_SEED): ReturnGoldenFile {
  const r = rng(seed)
  const cases: ReturnGoldenCase[] = []
  for (let i = 1; i <= RETURN_GOLDEN_COUNT; i++) {
    const n = r.int(1, 6)
    const lines: ReturnSoldLine[] = []
    const keys = ['KM-A', 'KM-B']
    for (let k = 1; k <= n; k++) {
      const gift = k > 1 && r.chance(0.35)
      const taxRate = r.pick([0, 5, 8, 10])
      const soldQty = r.chance(0.08) ? r.pick([0.5, 1.5, 2.5]) : r.int(1, 7)
      const unit = r.pick([9000, 12500, 33333, 108000, 7777])
      const gross = gift ? 0 : Math.round(unit * soldQty * r.pick([1, 1, 0.9, 0.95]))
      const net = netFromGross(gross, taxRate)
      const kind = gift ? r.pick(['policy', 'policy', 'promo', 'manual', 'loyalty', 'bare']) : ''
      lines.push({
        lineId: `L${k}`, sku: `SP${r.int(1, 4)}`, name: `Hàng thử ${k}`, unitName: r.pick(['Hộp', 'Lon', 'Gói']), unitRatio: r.pick([1, 1, 6, 24]),
        soldQty, net, tax: gross - net, taxRate, taxCode: taxRate ? `VAT${taxRate}` : 'KCT', itemId: r.chance(0.5) ? `it-${k}` : null, isGift: gift,
        ...(kind === 'promo' ? { promotionId: r.int(1, 3) } : {}),
        ...(kind === 'policy' ? { policyKey: r.pick(keys) } : {}),
        ...(kind === 'loyalty' ? { loyaltyGift: true, giftKey: `lp:${k}` } : {}),
        ...(kind === 'manual' ? { manualGift: true, giftKey: `tay:L${k}` } : {}),
        ...(kind === 'policy' && r.chance(0.5) ? { giftKey: `KM:${k}` } : {}),
      })
    }
    const done: Record<string, ReturnDone> = {}
    for (const l of lines) {
      if (!r.chance(0.25)) continue
      const q = Math.min(l.soldQty, r.chance(0.5) ? 1 : r.int(1, Math.max(1, Math.floor(l.soldQty))))
      const refund = Math.round(((l.net + l.tax) * q) / l.soldQty)
      done[l.lineId] = { qty: q, refund, net: netFromGross(refund, l.taxRate) }
    }
    const draftLines: { lineId: string; qty: number; condition?: 'good' | 'bad' }[] = []
    for (const l of lines) {
      if (!r.chance(0.6)) continue
      const left = l.soldQty - (done[l.lineId]?.qty ?? 0)
      const qty = r.chance(0.08) ? left + 1 : r.chance(0.5) ? Math.max(0.5, left) : r.pick([1, 0.5, 2])
      draftLines.push({ lineId: l.lineId, qty, ...(r.chance(0.2) ? { condition: 'bad' as const } : r.chance(0.3) ? { condition: 'good' as const } : {}) })
      if (r.chance(0.04)) draftLines.push({ lineId: l.lineId, qty: 1, condition: r.pick(['good', 'bad'] as const) })
    }
    if (r.chance(0.03)) draftLines.push({ lineId: 'L9', qty: 1 })
    if (!draftLines.length) draftLines.push({ lineId: 'L1', qty: 1 })
    const exchange = r.chance(0.25)
    const here = r.chance(0.8) ? 'CH01' : r.pick(['CH02', 'CH03'])
    const day = r.int(1, 25)
    const input: ReturnRuleInput = {
      draft: { id: `t-${i}`, lines: draftLines, refundMethod: exchange ? r.pick(['doi_tru', 'doi_tru', 'DOI_TRU', 'TM']) : r.pick(['TM', 'TM', 'CK', 'QR', 'POS', 'LA', 'doi_tru']), reason: r.chance(0.03) ? '  ' : 'Khách đổi ý' },
      order: {
        status: r.chance(0.04) ? r.pick(['awaiting_payment', 'cancelled']) : 'completed', branchCode: 'CH01', businessDate: `2026-12-${String(day).padStart(2, '0')}`,
        ...(r.chance(0.04) ? { buyerTaxCode: r.pick(['0101234567', ' ']) } : {}),
        ...(r.chance(0.85) ? { branchTaxCode: '0109999999' } : {}),
        ...(r.chance(0.5) ? { branchName: r.pick(['Cửa hàng 1', 'CH01']) } : {}),
      },
      lines,
      done,
      branchCode: here,
      ...(r.chance(0.85) ? { branchTaxCode: r.chance(0.85) ? '0109999999' : '0108888888' } : {}),
      ...(r.chance(0.6) ? { crossShop: { enabled: r.chance(0.7), offShops: r.chance(0.3) ? [here] : ['CH09'] } } : {}),
      ...(r.chance(0.15) ? { crossApproved: true } : {}),
      today: '2026-12-25',
      days: r.pick([0, 3, 3, 7, 30]),
      ...(r.chance(0.3) ? { approved: true } : {}),
      paymentMethods: r.chance(0.9) ? METHODS : METHODS.slice(1),
      exchange,
      ...(r.chance(0.7) ? { badWarehouse: 'KTL01' } : r.chance(0.3) ? { badWarehouse: null, badWarehouseIssue: 'kho KTL01 đã ngừng dùng' } : {}),
      ...(r.chance(0.6) ? { giftWarehouse: 'KKM01' } : {}),
      ...(r.chance(0.7) ? { policySkus: { 'KM-A': r.chance(0.7) ? ['SP1', 'SP2'] : [], 'KM-B': r.chance(0.5) ? ['SP3'] : null } } : {}),
    }
    cases.push({ id: `R${String(i).padStart(4, '0')}`, input, expected: computeReturnRules(input) })
  }
  return { version: 1, seed, note: 'Giỏ mẫu hoàn / đổi sinh tự động (returnRules.golden.ts) — dữ liệu giả. Sửa luật: UPDATE_GOLDEN=1 npx vitest run packages/pos-core/src/returnRules.golden.test.ts', cases }
}
