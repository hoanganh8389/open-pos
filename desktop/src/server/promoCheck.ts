// [2027-01-02 Võ Hoàng] G11 — máy kiểm lại khuyến mại của đơn bằng luật Core bản TS (pos-core) — cùng các bước TGS_POS_Promo_Check (đóng góp)
/**
 * KIỂM LẠI KHUYẾN MẠI KHI GHI ĐƠN Ở MÁY — bản TS của includes/promo-core/class-tgs-pos-promo-check.php (hàm thuần, không CSDL, không giờ).
 * Tính lại bằng evaluateLocalPolicies của pos-core (giỏ mẫu km-mau.json: TS == PHP), nên máy và WP ra cùng kết luận:
 *  1. bản chương trình trên đơn phải còn trong bộ đã kéo về (khác → PROMO_CHANGED);
 *  2. quà theo chương trình ≤ Core tính lại (giftOverOf), quà của chương trình không áp được cũng chặn (PROMO_INVALID);
 *  3. tiền giảm từng dòng ≤ tiền giảm tính lại (PROMO_INVALID);
 *  4. khách bắt buộc của chương trình (PROMO_CUSTOMER_REQUIRED).
 * Chưa làm ở bản thử: nhóm / nhãn / lô (withClasses / withLots), hạn mức lượt / số lượng (TGS_POS_Promo_Store), bill Z.
 */
import { evaluateLocalPolicies, jsLocaleCompare, type LocalEvaluateRequest, type LocalPolicyDef, isManualGiftLine } from '@tgs/pos-core'
import { isRecord } from './http'

type Line = Record<string, unknown> & { lineId: string; sku: string; unitQty: number }
export type PromoFail = { code: string; message: string; status: number; details: unknown }
export type PromoCtx = {
  branch: string; docDate: string; channel: string; channelKind: string; at: { time?: string; weekday?: number }
  /** Chương trình còn áp được (mã → { skip?, info? }) như availability_for của WP; vắng = áp được. */
  availability?: Record<string, { skip?: string; info?: Record<string, unknown> }>
}

const CUSTOMER_FIELDS = ['phone', 'name', 'address', 'taxCode', 'email', 'birthday'] as const
const CUSTOMER_LABEL: Record<string, string> = { phone: 'SĐT', name: 'Tên khách', address: 'Địa chỉ', taxCode: 'MST', email: 'Email', birthday: 'Ngày sinh' }
const r4 = (n: number) => Math.round(n * 10_000) / 10_000
const refOf = (l: Record<string, unknown>) => (isRecord(l.policyRef) ? l.policyRef : null)
const keyOf = (l: Record<string, unknown>) => {
  const r = refOf(l)
  return r && typeof r.key === 'string' ? r.key : ''
}
const vndText = (n: number) => Math.round(n).toLocaleString('vi-VN')

/** Dòng quà theo chương trình Core (không quà tay / quà đổi điểm) — is_program_gift. */
export function isProgramGift(l: Record<string, unknown>): boolean {
  if (!l.isGift || !keyOf(l)) return false
  const gk = String(l.giftKey ?? '')
  if (gk.startsWith('tay:') || gk.startsWith('lp:')) return false
  return !isManualGiftLine(l as Parameters<typeof isManualGiftLine>[0])
}

/** Dòng giảm theo chương trình (promoDiscount > 0, không giảm tay) — is_program_discount. */
export function isProgramDiscount(l: Record<string, unknown>): boolean {
  return !l.isGift && l.manualDiscount === undefined && Number(l.promoDiscount ?? 0) > 0
}

const failOf = (code: string, message: string, details: unknown): PromoFail => ({ code, message, status: 422, details })

/**
 * @param ratio lineId → tỉ lệ ĐVT (kết quả luật kiểm đơn)
 * @returns null = đạt
 */
export function checkPromo(draft: Record<string, unknown>, ratio: Record<string, number>, defs: readonly LocalPolicyDef[], ctx: PromoCtx): PromoFail | null {
  const lines = (Array.isArray(draft.lines) ? draft.lines : []).filter(isRecord) as Line[]
  const gifts: Line[] = []
  const disc: Line[] = []
  const used = new Map<string, number>()
  for (const l of lines) {
    const g = isProgramGift(l)
    const d = isProgramDiscount(l)
    if (!g && !d) continue
    const ref = refOf(l)
    if (!ref || typeof ref.key !== 'string' || ref.key === '') {
      return failOf('PROMO_INVALID', `Dòng ${String(l.sku ?? '')} có tiền giảm mà không gắn chương trình khuyến mại.`, { kind: 'discount', items: [{ lineId: String(l.lineId ?? ''), sku: String(l.sku ?? '') }] })
    }
    used.set(ref.key, Math.trunc(Number(ref.version ?? 0)))
    if (g) gifts.push(l)
    if (d) disc.push(l)
  }
  if (!used.size) return null

  // 1. Bản chương trình.
  const sent = new Map<string, { version: number; hash: string }>()
  for (const p of Array.isArray(draft.policyRefs) ? draft.policyRefs : []) {
    if (isRecord(p) && typeof p.key === 'string') sent.set(p.key, { version: Math.trunc(Number(p.version ?? 0)), hash: String(p.hash ?? '') })
  }
  const have = new Map(defs.map((d) => [`${d.policyKey}@${Math.trunc(Number(d.version))}`, String(d.contentHash)]))
  const changed: { key: string; version: number }[] = []
  for (const key of [...used.keys()].sort()) {
    const ver = used.get(key)!
    const s = sent.get(key)
    const h = have.get(`${key}@${ver}`)
    if (!s || s.version !== ver || h === undefined || s.hash !== h) changed.push({ key, version: ver })
  }
  if (changed.length) {
    return failOf('PROMO_CHANGED', `Chương trình khuyến mại đã đổi bản hoặc không còn: ${changed.map((c) => c.key).join(', ')} — máy tải lại chương trình, tính lại khuyến mại rồi thanh toán lại.`, { items: changed })
  }

  // 2. Tính lại.
  const choice = new Map<string, Set<string>>()
  for (const l of gifts) {
    if (Number(l.unitQty) <= 0) continue
    const k = keyOf(l)
    if (!choice.has(k)) choice.set(k, new Set())
    choice.get(k)!.add(String(l.sku))
  }
  const c = isRecord(draft.customer) ? draft.customer : {}
  const req: LocalEvaluateRequest = { docDate: ctx.docDate, branchCode: ctx.branch, at: ctx.at, orderType: 'retail', lines: [] }
  if (ctx.channel) {
    req.channel = ctx.channel
    if (ctx.channelKind === 'online' || ctx.channelKind === 'offline') req.channelKind = ctx.channelKind
  } else req.channel = 'pos'
  const cust: { birthday?: string; memberLevel?: string } = {}
  if (typeof c.birthday === 'string' && c.birthday) cust.birthday = c.birthday
  if (typeof c.memberLevel === 'string' && c.memberLevel) cust.memberLevel = c.memberLevel
  if (Object.keys(cust).length) req.customer = cust
  if (choice.size) req.giftChoice = Object.fromEntries([...choice].map(([k, s]) => [k, [...s].sort()]))
  req.policies = [...used].map(([key, version]) => ({ key, version }))
  for (const l of lines) {
    if (l.isGift || l.manualDiscount !== undefined || Number(l.unitQty ?? 0) <= 0) continue
    const r = ratio[l.lineId] ?? 1
    req.lines.push({ lineKey: l.lineId, sku: l.sku, qty: Number(l.unitQty) * r, price: Math.round(Number(l.clientUnitPrice) / r) })
  }
  const av = ctx.availability ?? {}
  const ev = evaluateLocalPolicies(defs, req, { availability: (def) => av[def.policyKey] ?? {} })

  // 3. Quà (giftOverOf của Core) — chặt hơn Core: quà của chương trình không áp được cũng là sai.
  const over = giftOver(gifts, ratio, ev)
  const applied = new Set([...ev.applied.map((a) => a.policyRef.key), ...(ev.pendingChoices ?? []).map((p) => p.key)])
  for (const l of gifts) {
    const k = keyOf(l)
    if (applied.has(k) || Number(l.unitQty) <= 0) continue
    const sk = ev.skipped.find((s) => s.key === k)
    over.push({ key: k, sku: l.sku, sent: r4(Number(l.unitQty) * (ratio[l.lineId] ?? 1)), entitled: 0, why: sk ? `chương trình không áp được: ${sk.reason}` : 'chương trình không áp được cho giỏ này' })
  }
  if (over.length) {
    return failOf('PROMO_INVALID', `Quà khuyến mại không khớp chương trình: ${over.map((o) => `${o.key} — ${o.sku}: ${o.why}`).join('; ')}. Máy tính lại khuyến mại rồi thanh toán lại.`, { kind: 'gift', items: over })
  }

  // 4. Tiền giảm từng dòng ≤ tiền giảm tính lại.
  const calc = new Map<string, number>()
  for (const d of ev.discounts) calc.set(d.lineKey, (calc.get(d.lineKey) ?? 0) + d.amount)
  const bad = disc.flatMap((l) => {
    const sentAmt = Math.trunc(Number(l.promoDiscount))
    const max = Math.round(calc.get(l.lineId) ?? 0)
    return sentAmt > max ? [{ lineId: l.lineId, sku: l.sku, sent: sentAmt, entitled: max, key: keyOf(l) }] : []
  })
  if (bad.length) {
    return failOf('PROMO_INVALID', `Tiền giảm khuyến mại không khớp chương trình: ${bad.map((b) => `${b.sku} giảm ${vndText(b.sent)}đ, chương trình chỉ cho ${vndText(b.entitled)}đ`).join('; ')}. Máy tính lại khuyến mại rồi thanh toán lại.`, { kind: 'discount', items: bad })
  }

  // 5. Khách bắt buộc của chương trình có dòng trên đơn.
  const miss: { key: string; missing: string[] }[] = []
  for (const a of ev.applied) {
    const k = a.policyRef.key
    if (!used.has(k) || !a.requireCustomer?.length) continue
    const m = [...new Set(a.requireCustomer)].filter((f) => (CUSTOMER_FIELDS as readonly string[]).includes(f) && String(c[f] ?? '').trim() === '')
    if (m.length) miss.push({ key: k, missing: m })
  }
  if (miss.length) {
    return failOf('PROMO_CUSTOMER_REQUIRED', `Chương trình yêu cầu đủ thông tin khách: ${miss.map((x) => `${x.key} cần ${x.missing.map((f) => CUSTOMER_LABEL[f]).join(', ')}`).join('; ')}. Chọn hoặc bổ sung khách rồi thanh toán lại.`, { items: miss })
  }
  return null
}

type Over = { key: string; sku: string; sent: number; entitled: number; why: string }

/** giftOverOf của Core: quà gửi theo chương trình × mã (ĐVT nhỏ nhất) so với Core tính lại — gift_over của PHP. */
export function giftOver(gifts: Line[], ratio: Record<string, number>, ev: ReturnType<typeof evaluateLocalPolicies>): Over[] {
  const sent = new Map<string, Map<string, number>>()
  for (const l of gifts) {
    const q = r4(Number(l.unitQty) * (ratio[l.lineId] ?? 1))
    if (q <= 0) continue
    const k = keyOf(l)
    if (!sent.has(k)) sent.set(k, new Map())
    const m = sent.get(k)!
    m.set(l.sku, r4((m.get(l.sku) ?? 0) + q))
  }
  const applied = new Set(ev.applied.map((a) => a.policyRef.key))
  const ent = new Map<string, number>()
  for (const g of ev.gifts) ent.set(`${g.policyRef.key}|${g.sku}`, r4((ent.get(`${g.policyRef.key}|${g.sku}`) ?? 0) + g.qty))
  const out: Over[] = []
  for (const key of [...sent.keys()].sort(jsLocaleCompare)) {
    const by = sent.get(key)!
    const skus = [...by.keys()].sort(jsLocaleCompare)
    const pc = (ev.pendingChoices ?? []).find((p) => p.key === key && p.problem)
    if (pc) {
      const opt = new Map(pc.options.map((o) => [o.sku, o.qty]))
      const inList = skus.filter((s) => opt.has(s))
      const wrong = /không có trong danh sách quà/u.test(String(pc.problem))
      const why = `${pc.problem} (được chọn ${String(pc.choose)} món)`
      for (const sku of skus) {
        const e = opt.get(sku) ?? 0
        const qty = by.get(sku)!
        if ((wrong && !opt.has(sku)) || inList.length > pc.choose) out.push({ key, sku, sent: qty, entitled: e, why })
        else if (opt.has(sku) && qty > e + 1e-9) out.push({ key, sku, sent: qty, entitled: e, why: `tặng ${String(qty)}, chương trình chỉ cho ${String(e)}` })
      }
      continue
    }
    if (!applied.has(key)) continue
    for (const sku of skus) {
      const e = ent.get(`${key}|${sku}`) ?? 0
      const qty = by.get(sku)!
      if (qty > e + 1e-9) out.push({ key, sku, sent: qty, entitled: e, why: e > 0 ? `tặng ${String(qty)}, chương trình chỉ cho ${String(e)}` : 'mã quà không thuộc kết quả chương trình' })
    }
  }
  return out
}
