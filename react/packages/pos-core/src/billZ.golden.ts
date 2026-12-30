import { applyBillZ, noVatOfParams, type BillZInput, type BillZResult, type NoVatPolicy } from './billZ'

// [2026-12-30 Võ Hoàng] G7 — bộ sinh GIỎ MẪU cho luật bill Z (TS ↔ PHP) (đóng góp)
//
// Sinh từ hạt giống cố định: dòng hàng mua (thu tiền / 0đ / mã không gửi thuế / không khai thuế), quà theo chương trình, quà tay `tay:`, quà
// đổi điểm `lp:`, cờ zBill / xuatVat máy gửi, khoá quà Z Core tính lại (có / rỗng / null), ô Xuất VAT của chương trình, chế độ bill Z, đơn mất
// mạng. Mã hàng SP…/Q…, không có dữ liệu khách hay đơn thật. Kết quả mong đợi do bản TS tính rồi đóng băng ở tests/golden-carts/z-mau.json.

export const BILLZ_GOLDEN_SEED = 20261230
export const BILLZ_GOLDEN_COUNT = 800

export type BillZGoldenCart = { id: string; input: BillZInput; expected: BillZResult }
export type BillZGoldenFile = { version: 1; seed: number; note: string; carts: BillZGoldenCart[] }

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
    int: (lo: number, hi: number) => lo + Math.floor(next() * (hi - lo + 1)),
    pick: <T>(xs: readonly T[]): T => xs[Math.floor(next() * xs.length)]!,
    chance: (p: number) => next() < p,
  }
}

const KEYS = ['KM-A', 'KM-B', 'KM-C'] as const
const BUY = ['SP001', 'SP002', 'SP003', 'SP004'] as const
const GIFTS = ['Q1', 'Q2', 'Q3', 'SP004'] as const
const PRICES = [0, 6500, 15000, 23500, 108000, 216000] as const

function cart(r: ReturnType<typeof rng>): BillZInput {
  const lines: BillZInput['lines'] = []
  const nBuy = r.int(0, 3)
  for (let b = 0; b < nBuy; b++) {
    const gross = r.chance(0.12) ? 0 : r.pick(PRICES.slice(1))
    const tax = gross === 0 ? 0 : Math.round(gross - gross / 1.08)
    lines.push({
      lineId: `L${b + 1}`, sku: r.pick(BUY), itemSendTax: !r.chance(0.12), ...(r.chance(0.08) ? { itemDeclareTax: false } : {}),
      gross, net: gross - tax, tax,
      ...(r.chance(0.25) ? { policyRef: { key: r.pick(KEYS), version: 1, line: 'discount' } } : {}),
      ...(r.chance(0.06) ? { zBill: true } : {}),
      ...(r.chance(0.1) ? { xuatVat: r.pick([false, true, 'x'] as const) } : {}),
    })
  }
  const nGift = r.int(0, 3)
  for (let g = 0; g < nGift; g++) {
    const kind = r.pick(['program', 'program', 'program', 'tay', 'lp', 'nopolicy'] as const)
    const key = r.pick(KEYS)
    const paid = r.chance(0.06) ? 5000 : 0
    lines.push({
      lineId: `G${g + 1}`, sku: r.pick(GIFTS), isGift: true, itemSendTax: !r.chance(0.1),
      gross: paid, net: paid, tax: 0,
      ...(kind === 'program' ? { policyRef: { key, version: 1, line: 'gift' }, giftKey: `${key}|${g}` } : {}),
      ...(kind === 'tay' ? { giftKey: `tay:${g}`, ...(r.chance(0.5) ? { policyRef: { key, version: 1, line: 'gift' } } : {}) } : {}),
      ...(kind === 'lp' ? { giftKey: `lp:${g}`, policyRef: { key, version: 1, line: 'gift' } } : {}),
      ...(r.chance(0.15) ? { zBill: true } : {}),
      ...(r.chance(0.05) ? { xuatVat: false } : {}),
    })
  }
  const zKeys = r.chance(0.15) ? null : r.chance(0.2) ? [] : [...new Set(Array.from({ length: r.int(1, 4) }, () => `${r.pick(KEYS)}|${r.pick(GIFTS)}`))].sort()
  const policies: Record<string, NoVatPolicy> = {}
  for (const k of KEYS) {
    if (!r.chance(0.6)) continue
    const p: Record<string, string[]> = {}
    if (r.chance(0.4)) p.noVatGifts = [r.pick(GIFTS)]
    if (r.chance(0.2)) p.zGifts = [r.pick(GIFTS), ' ', r.pick(GIFTS)]
    if (r.chance(0.4)) p.noVatItems = [r.pick(BUY), r.pick(BUY)]
    policies[k] = noVatOfParams(p)
  }
  const orderKeys = r.chance(0.2) ? [] : [...new Set(Array.from({ length: r.int(1, 3) }, () => r.pick(KEYS)))]
  return { lines, zKeys, policies, orderKeys, billZMode: r.chance(0.2) ? 'any' : 'gift_only', ...(r.chance(0.1) ? { offline: true } : {}) }
}

/** Ca cố định: đúng các ví dụ của NT-BH-127 §4 + NT-BH-019. */
function fixed(): BillZInput[] {
  const biomil = { lineId: 'L1', sku: 'BIOMIL', itemSendTax: true, gross: 216000, net: 200000, tax: 16000 }
  const binh = { lineId: 'G1', sku: 'BINH', isGift: true, policyRef: { key: 'KM-BIO', version: 1, line: 'gift' }, itemSendTax: true, gross: 0, net: 0, tax: 0 }
  return [
    // Bước 2: quà bỏ tích → bill Z riêng, Biomil lên hoá đơn.
    { lines: [biomil, binh], zKeys: ['KM-BIO|BINH'], policies: { 'KM-BIO': { qua: ['BINH'], hang: [] } }, orderKeys: ['KM-BIO'], billZMode: 'gift_only' },
    // Bước 3: hàng mua bỏ tích, quà để tích → Biomil không lên hoá đơn, không tách (bill Z chỉ khi các dòng không hoá đơn = 0đ).
    { lines: [biomil, binh], zKeys: [], policies: { 'KM-BIO': { qua: [], hang: ['BIOMIL'] } }, orderKeys: ['KM-BIO'], billZMode: 'gift_only' },
    // Cả hai bỏ tích → cả hai không lên hoá đơn, không tách bill Z.
    { lines: [biomil, binh], zKeys: ['KM-BIO|BINH'], policies: { 'KM-BIO': { qua: ['BINH'], hang: ['BIOMIL'] } }, orderKeys: ['KM-BIO'], billZMode: 'gift_only' },
    // Chương trình để tích hết → mọi dòng lên hoá đơn.
    { lines: [biomil, binh], zKeys: [], policies: { 'KM-BIO': { qua: [], hang: [] } }, orderKeys: ['KM-BIO'], billZMode: 'gift_only' },
    // Chỉ quà Z, không hàng mua thu tiền → BILLZ_NEED_MAIN.
    { lines: [binh], zKeys: ['KM-BIO|BINH'], policies: {}, orderKeys: ['KM-BIO'], billZMode: 'gift_only' },
    // Dòng hàng thu tiền gắn zBill (máy gửi) → BILLZ_ONLY_GIFT; chế độ 'any' nhận; mất mạng nhận.
    { lines: [{ ...biomil, zBill: true }, { ...biomil, lineId: 'L2' }], zKeys: [], policies: {}, orderKeys: [], billZMode: 'gift_only' },
    { lines: [{ ...biomil, zBill: true }, { ...biomil, lineId: 'L2' }], zKeys: [], policies: {}, orderKeys: [], billZMode: 'any' },
    { lines: [{ ...biomil, zBill: true }, { ...biomil, lineId: 'L2' }], zKeys: [], policies: {}, orderKeys: [], billZMode: 'gift_only', offline: true },
    // Quà tay / quà đổi điểm không bị gắn Z theo chương trình.
    { lines: [biomil, { ...binh, giftKey: 'tay:1' }, { ...binh, lineId: 'G2', giftKey: 'lp:1' }], zKeys: ['KM-BIO|BINH'], policies: {}, orderKeys: ['KM-BIO'], billZMode: 'gift_only' },
  ]
}

export function billZGolden(seed = BILLZ_GOLDEN_SEED): BillZGoldenFile {
  const r = rng(seed)
  const carts: BillZGoldenCart[] = []
  fixed().forEach((input, i) => carts.push({ id: `fix-${i + 1}`, input, expected: applyBillZ(input) }))
  for (let i = 0; i < BILLZ_GOLDEN_COUNT; i++) {
    const input = cart(r)
    carts.push({ id: `z-${String(i + 1).padStart(4, '0')}`, input, expected: applyBillZ(input) })
  }
  return { version: 1, seed, note: 'Giỏ mẫu luật bill Z (pos-core billZ.ts) — PHP TGS_POS_Bill_Z phải ra đúng. Sinh lại: UPDATE_GOLDEN=1 npx vitest run billZ.golden', carts }
}
