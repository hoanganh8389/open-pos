// [2026-12-30 Võ Hoàng] G7 — bill Z của đơn shop nguồn `local`: WP gắn cờ / tách bill Z đúng như module pos kế toán (đóng góp)
//
// Luật chép từ open-ketoan (origin/dev):
//  - modules/pos/api/domain/gift-check.ts — zGiftKeysOf, retagZ (NT-BH-121), khongVatCuaChinhSach + ganKhongVatHang (NT-BH-127: bỏ công tắc BH17,
//    ô Xuất VAT ở BH18 quyết định ở mọi kênh — chốt 16/12/2026).
//  - modules/pos/api/domain/order.ts — lenHoaDon / dongLenHoaDon (cờ sendTax của dòng), isBillZLine / laDongZ, luật "bill Z chỉ quà 0đ" (cài đặt
//    BH17 billZMode 'gift_only' | 'any') và "quà Z phải kèm hàng mua" (NT-BH-019, tài liệu 54), splitBillZ (chỉ tách khi các dòng không lên hoá
//    đơn cộng lại 0đ; mã bill Z = mã đơn + "Z").
// Bản PHP: includes/class-tgs-pos-bill-z.php. Đối chiếu bằng tests/golden-carts/z-mau.json (billZ.golden.test.ts ↔ tests/test-z-mau.php) — lệch
// 1 cờ / 1 dòng là đỏ. Hàm thuần, không đọc CSDL.

export type BillZPolicyRef = { key: string; version?: number; line?: string }

/** Dòng nháp đơn phần luật bill Z đọc. */
export type BillZLine = {
  lineId: string
  sku: string
  isGift?: boolean
  giftKey?: string
  policyRef?: BillZPolicyRef
  zBill?: boolean
  xuatVat?: unknown
}

/** Mã hàng bỏ tích Xuất VAT của một chương trình: `qua` (noVatGifts + zGifts cũ), `hang` (noVatItems). */
export type NoVatPolicy = { qua: string[]; hang: string[] }

export type BillZMode = 'gift_only' | 'any'

/** Câu báo / mã lỗi (kế toán: reason POS_BILLZ_ONLY_GIFT / POS_BILLZ_NEED_MAIN, lỗi kiểm dữ liệu). */
export type BillZProblem = { code: 'BILLZ_ONLY_GIFT' | 'BILLZ_NEED_MAIN'; lineId?: string; message: string }

const skus = (x: unknown): string[] => (Array.isArray(x) ? x.map((s) => String(s).trim()).filter(Boolean) : [])

/** khongVatCuaChinhSach của Core: đọc tham số chương trình. */
export function noVatOfParams(params: unknown): NoVatPolicy {
  const p = (params && typeof params === 'object' ? params : {}) as { noVatGifts?: unknown; noVatItems?: unknown; zGifts?: unknown }
  return { qua: [...new Set([...skus(p.noVatGifts), ...skus(p.zGifts)])], hang: [...new Set(skus(p.noVatItems))] }
}

/** zGiftKeysOf của Core: khoá `<chương trình>|<mã quà>` của quà Core tính ra mà bỏ tích Xuất VAT (`xuatVat: false`, dữ liệu cũ `z`). */
export function zGiftKeysOf(gifts: readonly { sku: string; z?: boolean; xuatVat?: boolean; policyRef: { key: string } }[]): string[] {
  return [...new Set(gifts.filter((g) => g.xuatVat === false || g.z).map((g) => `${g.policyRef.key}|${g.sku}`))].sort()
}

/**
 * retagZ của Core: chỉ THÊM cờ zBill cho dòng quà theo chương trình mà Core đánh dấu Z; không bỏ cờ máy gửi; không đụng quà tay `tay:`, quà đổi
 * điểm `lp:`. `zKeys` null (không tính được) / rỗng → giữ nguyên.
 */
export function retagZ<L extends BillZLine>(lines: readonly L[], zKeys: readonly string[] | null): { lines: L[]; changed: boolean } {
  if (!zKeys?.length) return { lines: [...lines], changed: false }
  const set = new Set(zKeys)
  let changed = false
  const out = lines.map((l) => {
    if (l.zBill || !l.isGift || !l.policyRef || l.giftKey?.startsWith('tay:') || l.giftKey?.startsWith('lp:')) return l
    if (!set.has(`${l.policyRef.key}|${l.sku}`)) return l
    changed = true
    return { ...l, zBill: true }
  })
  return { lines: out, changed }
}

/**
 * ganKhongVatHang của Core: bỏ ô `xuatVat` máy gửi; dòng hàng (không quà) bỏ tích Xuất VAT theo chương trình của dòng (dòng không mang chương
 * trình → các chương trình của đơn) → `xuatVat: false`.
 */
export function tagNoVatItems<L extends BillZLine>(lines: readonly L[], policies: Readonly<Record<string, NoVatPolicy>>, orderKeys: readonly string[]): { lines: L[]; changed: boolean } {
  let changed = false
  const out = lines.map((l) => {
    const { xuatVat: sent, ...rest } = l
    if (sent !== undefined) changed = true
    const keys = l.policyRef?.key ? [l.policyRef.key] : orderKeys
    const off = !l.isGift && keys.some((k) => policies[k]?.hang.includes(l.sku))
    if (off) changed = true
    return (off ? { ...rest, xuatVat: false } : rest) as L
  })
  return { lines: out, changed }
}

/** dongLenHoaDon của Core: mặt hàng lên hoá đơn (gửi thuế + khai thuế) và dòng không gắn bill Z, không bỏ tích Xuất VAT. */
export function lineSendTax(item: { sendTax: boolean; declareTax?: boolean }, l: { zBill?: boolean; xuatVat?: unknown }): boolean {
  return item.sendTax && item.declareTax !== false && !l.zBill && l.xuatVat !== false
}

/** Dòng đã tính tiền (gross = khách trả sau giảm, gồm thuế; net = chưa thuế). */
export type BillZPriced = { line: BillZLine; item: { sendTax: boolean; declareTax?: boolean }; gross: number; net: number }

const isZLine = (p: BillZPriced) => (!p.item.sendTax || Boolean(p.line.zBill)) && p.gross === 0

export const BILLZ_MESSAGES = {
  BILLZ_ONLY_GIFT: (sku: string, isGift: boolean) => `Bill Z chỉ được tặng quà 0đ — dòng ${sku} ${isGift ? 'còn thu tiền' : 'không phải quà'}`,
  BILLZ_NEED_MAIN: 'Tặng quà Z phải đi kèm hàng mua ở bill chính — thêm hàng khách mua trước khi tặng quà Z',
} as const

/** Luật bill Z trong computeOrder của Core (đơn mất mạng gửi bù: không chặn). */
export function billZProblem(lines: readonly BillZPriced[], opts: { billZMode: BillZMode; offline?: boolean }): BillZProblem | null {
  if (opts.offline) return null
  for (const p of lines) {
    if (!p.line.zBill || opts.billZMode === 'any') continue
    const gift = Boolean(p.line.isGift || p.line.policyRef?.line === 'gift' || p.line.giftKey)
    if (!gift || p.gross !== 0) return { code: 'BILLZ_ONLY_GIFT', lineId: p.line.lineId, message: BILLZ_MESSAGES.BILLZ_ONLY_GIFT(p.line.sku, gift) }
  }
  if (lines.some(isZLine) && !lines.some((p) => !isZLine(p) && p.net > 0)) return { code: 'BILLZ_NEED_MAIN', message: BILLZ_MESSAGES.BILLZ_NEED_MAIN }
  return null
}

/** splitBillZ của Core: ứng viên = dòng sendTax false; chỉ tách khi tổng tiền + thuế các ứng viên = 0. */
export function splitBillZ<L extends { sendTax: boolean; amount: number; taxAmount: number }>(lines: readonly L[]): { main: L[]; z: L[] } {
  const z = lines.filter((l) => !l.sendTax)
  if (!z.length || z.reduce((t, l) => t + l.amount + l.taxAmount, 0) !== 0) return { main: [...lines], z: [] }
  return { main: lines.filter((l) => l.sendTax), z }
}

/** Đầu vào trọn một đơn (dùng cho WP và bộ giỏ mẫu). */
export type BillZInput = {
  lines: (BillZLine & { itemSendTax: boolean; itemDeclareTax?: boolean; gross: number; net: number; tax: number })[]
  /** Khoá quà Z Core tính lại (zGiftKeysOf); null = không tính được (không có hàng mua / lỗi). */
  zKeys: string[] | null
  /** Ô Xuất VAT của các chương trình trên đơn (bản hiệu lực ở ngày bán). */
  policies: Record<string, NoVatPolicy>
  /** Mã các chương trình của đơn (draft.policyRefs). */
  orderKeys: string[]
  billZMode: BillZMode
  offline?: boolean
}

export type BillZLineOut = { lineId: string; zBill: boolean; xuatVat: boolean; sendTax: boolean }
export type BillZResult = { ok: false; problem: BillZProblem } | { ok: true; lines: BillZLineOut[]; main: string[]; z: string[] }

/**
 * Cả bước bill Z của một đơn, đúng thứ tự Core: kiểm luật bill Z trên cờ máy gửi → gắn quà Z (retagZ) + dòng hàng bỏ tích Xuất VAT
 * (ganKhongVatHang) → kiểm lại → sendTax từng dòng → tách bill Z. Tiền không đổi (chỉ đổi phân bill).
 */
export function applyBillZ(input: BillZInput): BillZResult {
  const priced = (ls: BillZInput['lines']): BillZPriced[] =>
    ls.map((l) => ({ line: l, item: { sendTax: l.itemSendTax, ...(l.itemDeclareTax === false ? { declareTax: false } : {}) }, gross: l.gross, net: l.net }))
  const opts = { billZMode: input.billZMode, ...(input.offline ? { offline: true } : {}) }
  const first = billZProblem(priced(input.lines), opts)
  if (first) return { ok: false, problem: first }
  const z = retagZ(input.lines, input.zKeys)
  const kv = tagNoVatItems(z.lines, input.policies, input.orderKeys)
  const again = billZProblem(priced(kv.lines), opts)
  if (again) return { ok: false, problem: again }
  const out = kv.lines.map((l) => ({
    lineId: l.lineId, zBill: Boolean(l.zBill), xuatVat: l.xuatVat !== false,
    sendTax: lineSendTax({ sendTax: l.itemSendTax, ...(l.itemDeclareTax === false ? { declareTax: false } : {}) }, l), amount: l.net, taxAmount: l.tax,
  }))
  const split = splitBillZ(out)
  return { ok: true, lines: out.map(({ lineId, zBill, xuatVat, sendTax }) => ({ lineId, zBill, xuatVat, sendTax })), main: split.main.map((l) => l.lineId), z: split.z.map((l) => l.lineId) }
}
