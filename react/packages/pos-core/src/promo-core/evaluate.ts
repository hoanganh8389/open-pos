// [2026-12-25 Võ Hoàng] G7 — bộ tính theo chính sách (evaluatePolicies của Core) chạy tại chỗ trên định nghĩa đã kéo về WP (đóng góp)
/**
 * Bản chép hàm THUẦN của Core: bizcity-open-ketoan apps/api/src/modules/system/rule-contracts/policy-service.ts @ 87b8bc1b2
 * (`listPolicies` phần lọc + `evaluatePolicies`). Khác Core đúng ba chỗ, đều là chỗ Core đọc CSDL:
 *   1. danh sách chính sách: Core đọc sổ đăng ký tại ngày chứng từ; ở đây nhận `defs` (bản đã kéo về bảng mạng WP — G7 ý 2) rồi lọc y như
 *      Core: bản phủ ngày chứng từ (hiệu lực sổ) + cửa sổ chiến dịch trong nội dung; mỗi mã một bản (bản lớn nhất phủ ngày đó);
 *   2. bộ kiểm "còn áp được" của module chủ (hạn mức chương trình bán BH12) → `opts.availability(def)` do người gọi dựng từ dữ liệu đã kéo
 *      + sổ hạn mức WP (G7 ý 4);
 *   3. điền nhóm / nhãn và dự phân lô của dòng → `opts.withClasses` / `opts.withLots` (máy bán / WP điền từ danh mục của mình; không có thì để
 *      nguyên — khuôn @2 tự báo "chưa biết", không đoán).
 * Thứ tự, lý do bỏ qua, áp riêng, trần NĐ81, quà Z / Xuất VAT, khách bắt buộc: y nguyên Core. Bản PHP: TGS_POS_Promo_Core::evaluate_policies.
 */
import { getSaleRuleContract } from './registry'
import type { Treatment } from './types'

const DAY = /^\d{4}-\d{2}-\d{2}$/

export interface LocalPolicyScope { branchCodes?: string[]; channels?: string[] }

/** Một bản chính sách như GET /api/v1/policies (core.policy.list) trả — đã kéo về bảng mạng WP. */
export interface LocalPolicyDef {
  policyKey: string; policyId: string; version: number; ruleContract: string; ownerModule?: string; store?: string;
  scope?: unknown; effectiveFrom: string | null; effectiveTo: string | null; contentHash: string;
  params: unknown;
  problem?: string;
}

export interface LocalPolicyView {
  policyKey: string; policyId: string; version: number; ruleContract: string; ownerModule: string; store: string;
  scope: LocalPolicyScope; effectiveFrom: string | null; effectiveTo: string | null; contentHash: string;
  params: unknown;
  problem?: string;
  def: LocalPolicyDef;
}

export interface LocalEvalLine {
  lineKey: string; sku: string; qty: number; itemId?: string; price?: number; groupCodes?: string[]; brandCode?: string | null;
  lots?: { lotNo: string; expDate: string | null; qty: number }[];
}

export interface LocalEvaluateRequest {
  docDate: string; branchCode?: string; channel?: string; lines: LocalEvalLine[]; policies?: { key: string; version?: number }[];
  at?: { time?: string; weekday?: number }; customer?: { birthday?: string; memberLevel?: string }; coupons?: string[];
  giftChoice?: Record<string, string[]>;
  orderType?: string;
  channelKind?: 'online' | 'offline';
}

export type LocalAvailability = (def: LocalPolicyDef, at: { branchCode?: string; docDate: string }) => { skip?: string; info?: Record<string, unknown> }

export interface LocalEvaluateOptions {
  availability?: LocalAvailability;
  withClasses?: (lines: LocalEvalLine[]) => LocalEvalLine[];
  withLots?: (lines: LocalEvalLine[]) => LocalEvalLine[];
}

const scopeOf = (s0: unknown): LocalPolicyScope => {
  const s = (s0 ?? {}) as Record<string, unknown>
  const arr = (v: unknown) => (Array.isArray(v) ? v.filter((x): x is string => typeof x === 'string' && x.length > 0) : undefined)
  return { branchCodes: arr(s.branchCodes), channels: arr(s.channels) }
}
const coversWindow = (w: { from?: string; to?: string }, at: string) => (!w.from || w.from <= at) && (!w.to || w.to >= at)
const coversEffective = (d: LocalPolicyDef, at: string) => (!d.effectiveFrom || d.effectiveFrom <= at) && (!d.effectiveTo || d.effectiveTo >= at)

/**
 * Bản phủ ngày `at` của từng mã (Core: listPublishedPolicies — một bản / mã), chỉ miền `domain` (mặc định sale). Thứ tự ra như Core trả
 * (sổ đăng ký sắp theo mã) — evaluate tự sắp lại theo ưu tiên + mã.
 */
function publishedAt(defs: readonly LocalPolicyDef[], at: string, prefix: string): LocalPolicyDef[] {
  const best = new Map<string, LocalPolicyDef>()
  for (const d of defs) {
    if (!d || typeof d.policyKey !== 'string' || typeof d.ruleContract !== 'string' || !d.ruleContract.startsWith(prefix)) continue
    if (!Number.isInteger(d.version) || !coversEffective(d, at)) continue
    const cur = best.get(d.policyKey)
    if (!cur || d.version > cur.version) best.set(d.policyKey, d)
  }
  return [...best.values()].sort((a, b) => (a.policyKey < b.policyKey ? -1 : a.policyKey > b.policyKey ? 1 : 0))
}

/** listPolicies của Core (không `key`): bản phủ ngày + cửa sổ chiến dịch trong nội dung; lọc chi nhánh / kênh khi người gọi nêu. */
export function listLocalPolicies(defs: readonly LocalPolicyDef[], q: { at: string; domain?: string; branch?: string; channel?: string }): LocalPolicyView[] {
  const items: LocalPolicyView[] = []
  for (const e of publishedAt(defs, q.at, q.domain ? `${q.domain}.` : '')) {
    const scope = scopeOf(e.scope)
    if (q.branch && scope.branchCodes?.length && !scope.branchCodes.includes(q.branch)) continue
    if (q.channel && scope.channels?.length && !scope.channels.includes(q.channel)) continue
    const store = e.store ?? 'inline'
    const view: LocalPolicyView = {
      policyKey: e.policyKey, policyId: e.policyId, version: e.version, ruleContract: e.ruleContract, ownerModule: e.ownerModule ?? '', store,
      scope, effectiveFrom: e.effectiveFrom, effectiveTo: e.effectiveTo, contentHash: e.contentHash, params: null, def: e,
    }
    const contract = getSaleRuleContract(e.ruleContract)
    if (contract) {
      const content = e.params ?? null
      if (content === null) {
        if (store === 'inline') view.problem = 'bản không có nội dung'
      } else {
        const parsed = contract.params.safeParse(content)
        if (!parsed.success) view.problem = 'nội dung không đúng khuôn của Rule Contract'
        else {
          if (!coversWindow(contract.window(parsed.data), q.at)) continue
          view.params = parsed.data
        }
      }
    } else if (store === 'inline') view.problem = `chưa có Rule Contract ${e.ruleContract}`
    items.push(view)
  }
  return items
}

const hasLotFilter = (params: unknown): boolean => {
  if (!params || typeof params !== 'object') return false
  if (Array.isArray(params)) return params.some(hasLotFilter)
  return Object.entries(params as Record<string, unknown>).some(([k, v]) => (k === 'lotFilter' ? Boolean(v) : hasLotFilter(v)))
}

export interface PolicyRefOut { key: string; version: number; hash: string; policyId: string }
type LotPart = { lotNo: string; expDate: string | null; qty: number }

export interface LocalEvaluateResult {
  docDate: string
  applied: { policyRef: PolicyRefOut; ruleContract: string; result: unknown; explain: string; treatment: Treatment[]; quota?: unknown; requireCustomer?: string[] }[]
  skipped: { key: string; version?: number; reason: string }[]
  policyRefs: PolicyRefOut[]
  gifts: { sku: string; itemId?: string; qty: number; isGift: true; z?: true; xuatVat?: false; policyRef: { key: string; version: number; line: 'gift' } }[]
  discounts: { lineKey: string; sku: string; qty: number; amount: number; xuatVat?: false; lots?: LotPart[]; plan?: LotPart[]; policyRef: { key: string; version: number; line: 'discount' } }[]
  capped?: { lineKey: string; key: string; before: number; after: number; capPct: number }[]
  pendingChoices?: { key: string; version: number; choose: number; times: number; options: { sku: string; qty: number }[]; problem?: string }[]
}

/** evaluatePolicies của Core trên định nghĩa tại chỗ. Ném lỗi khi docDate sai khuôn (Core: 400 VALIDATION_ERROR). */
export function evaluateLocalPolicies(defs: readonly LocalPolicyDef[], req: LocalEvaluateRequest, opts: LocalEvaluateOptions = {}): LocalEvaluateResult {
  if (!DAY.test(req.docDate)) throw new Error(`docDate "${req.docDate}" sai khuôn YYYY-MM-DD`)
  const items = listLocalPolicies(defs, { at: req.docDate, domain: 'sale' })
  const wanted = req.policies?.length ? req.policies : null
  const applied: LocalEvaluateResult['applied'] = []
  const skipped: LocalEvaluateResult['skipped'] = []
  const gifts: LocalEvaluateResult['gifts'] = []
  const discounts: LocalEvaluateResult['discounts'] = []

  if (wanted) {
    for (const w of wanted) {
      const hit = items.find((i) => i.policyKey === w.key)
      if (!hit) skipped.push({ key: w.key, version: w.version, reason: 'không có chính sách đang hiệu lực mang mã này tại ngày chứng từ' })
      else if (w.version !== undefined && hit.version !== w.version) skipped.push({ key: w.key, version: w.version, reason: `bản ${w.version} không phủ ngày chứng từ; bản hiệu lực là ${hit.version}` })
    }
  }
  const context = { docDate: req.docDate, ...(req.at ? { at: req.at } : {}), ...(req.customer ? { customer: req.customer } : {}), ...(req.coupons ? { coupons: req.coupons } : {}), ...(req.orderType ? { orderType: req.orderType } : {}), ...(req.channel ? { channel: req.channel } : {}), ...(req.channelKind ? { channelKind: req.channelKind } : {}) }
  const needClasses = items.some((i) => i.ruleContract.endsWith('@2') && i.params && typeof i.params === 'object'
    && (((i.params as { scope?: { groupCodes?: unknown[]; brandCodes?: unknown[] } }).scope?.groupCodes?.length ?? 0) + ((i.params as { scope?: { brandCodes?: unknown[] } }).scope?.brandCodes?.length ?? 0)) > 0)
  const classed = needClasses && opts.withClasses ? opts.withClasses(req.lines) : req.lines
  const lines = items.some((i) => i.ruleContract.endsWith('@2') && hasLotFilter(i.params)) && opts.withLots ? opts.withLots(classed) : classed
  const pendingChoices: NonNullable<LocalEvaluateResult['pendingChoices']> = []
  const paramOf = (i: LocalPolicyView) => (i.params && typeof i.params === 'object' ? (i.params as { priority?: number; exclusive?: boolean; legalCapPct?: number | null }) : {})
  const ordered = [...items].sort((a, b) => Number(paramOf(b).priority ?? 0) - Number(paramOf(a).priority ?? 0) || a.policyKey.localeCompare(b.policyKey))
  const taken = new Map<string, string>()
  const capOf = new Map<string, number | null>()
  for (const i of ordered) {
    if (wanted && !wanted.some((w) => w.key === i.policyKey && (w.version === undefined || w.version === i.version))) continue
    const reason = (() => {
      if (i.problem) return i.problem
      if (i.params === null) return 'nội dung không có ở sổ đăng ký (ở module chủ) — chưa tính được'
      if (i.scope.branchCodes?.length && !req.branchCode) return 'chính sách giới hạn chi nhánh — cần branchCode'
      if (i.scope.branchCodes?.length && !i.scope.branchCodes.includes(req.branchCode!)) return 'ngoài phạm vi chi nhánh'
      if (i.scope.channels?.length && !req.channel) return 'chính sách giới hạn kênh — cần channel'
      if (i.scope.channels?.length && !i.scope.channels.includes(req.channel!)) return 'ngoài phạm vi kênh'
      return null
    })()
    if (reason) { skipped.push({ key: i.policyKey, version: i.version, reason }); continue }
    const avail: { skip?: string; info?: Record<string, unknown> } = opts.availability ? opts.availability(i.def, { branchCode: req.branchCode, docDate: req.docDate }) : {}
    if (avail.skip) { skipped.push({ key: i.policyKey, version: i.version, reason: avail.skip }); continue }
    const contract = getSaleRuleContract(i.ruleContract)!
    const free = lines.filter((l) => !taken.has(l.lineKey))
    const choice = req.giftChoice?.[i.policyKey]
    const result = contract.evaluate(i.params, { lines: free, context: choice ? { ...context, giftChoice: choice } : context })
    const pc = (result as { pendingChoice?: { choose: number; times: number; options: { sku: string; qty: number }[]; problem?: string } }).pendingChoice
    if (pc) { pendingChoices.push({ key: i.policyKey, version: i.version, ...pc }); skipped.push({ key: i.policyKey, version: i.version, reason: pc.problem ?? `chờ chọn ${pc.choose} món quà` }); continue }
    if ((result as { indeterminate?: boolean }).indeterminate) { skipped.push({ key: i.policyKey, version: i.version, reason: contract.explain(i.params, result) }); continue }
    const gift = (result as { gifts?: { sku: string; itemId?: string; qty: number }[] }).gifts ?? []
    const disc = (result as { discounts?: { lineKey: string; sku: string; qty: number; amount: number; lots?: LotPart[] }[] }).discounts ?? []
    if (!gift.length && !disc.length) {
      const by = [...new Set(req.lines.filter((l) => taken.has(l.lineKey)).map((l) => taken.get(l.lineKey)!))]
      skipped.push({ key: i.policyKey, version: i.version, reason: contract.explain(i.params, result) + (by.length ? ` (dòng đã được chương trình áp riêng ${by.join(', ')} dùng)` : '') })
      continue
    }
    const pp = paramOf(i)
    if (pp.exclusive) for (const lk of (result as { touched?: string[] }).touched ?? disc.map((d) => d.lineKey)) taken.set(lk, i.policyKey)
    if ('legalCapPct' in pp && !(result as { selfCapped?: boolean }).selfCapped) capOf.set(i.policyKey, pp.legalCapPct ?? null)
    const policyRef = { key: i.policyKey, version: i.version, hash: i.contentHash, policyId: i.policyId }
    const rc = (i.params as { requireCustomer?: unknown }).requireCustomer
    applied.push({ policyRef, ruleContract: i.ruleContract, result, explain: contract.explain(i.params, result), treatment: contract.treatment(result), ...(avail.info?.quota ? { quota: avail.info.quota } : {}),
      ...(Array.isArray(rc) && rc.length ? { requireCustomer: rc.map(String) } : {}) })
    const listOf = (k: 'zGifts' | 'noVatGifts' | 'noVatItems') => { const v = (i.params as Record<string, unknown>)[k]; return Array.isArray(v) ? v.map(String) : [] }
    const noVatGifts = new Set([...listOf('zGifts'), ...listOf('noVatGifts')])
    const noVatItems = new Set(listOf('noVatItems'))
    for (const g of gift) gifts.push({ ...g, isGift: true, ...(noVatGifts.has(g.sku) ? { z: true as const, xuatVat: false as const } : {}), policyRef: { key: i.policyKey, version: i.version, line: 'gift' } })
    const planOf = new Map(lines.map((l) => [l.lineKey, l.lots]))
    for (const x of disc) discounts.push({ ...x, ...(x.lots && planOf.get(x.lineKey) ? { plan: planOf.get(x.lineKey)! } : {}), ...(noVatItems.has(x.sku) ? { xuatVat: false as const } : {}), policyRef: { key: i.policyKey, version: i.version, line: 'discount' } })
  }
  const capped: NonNullable<LocalEvaluateResult['capped']> = []
  const grossOf = new Map(req.lines.map((l) => [l.lineKey, l.price !== undefined ? Math.round(l.qty * l.price) : null]))
  for (const lk of [...new Set(discounts.map((d) => d.lineKey))]) {
    const list = discounts.filter((d) => d.lineKey === lk && capOf.has(d.policyRef.key) && capOf.get(d.policyRef.key) !== null)
    const g = grossOf.get(lk)
    if (!list.length || g == null) continue
    const pct = Math.min(...list.map((d) => capOf.get(d.policyRef.key)!))
    let over = list.reduce((s, d) => s + d.amount, 0) - Math.floor((g * pct) / 100)
    for (const d of [...list].reverse()) {
      if (over <= 0) break
      const cut = Math.min(d.amount, over)
      capped.push({ lineKey: lk, key: d.policyRef.key, before: d.amount, after: d.amount - cut, capPct: pct })
      d.amount -= cut; over -= cut
    }
  }
  const finalDiscounts = discounts.filter((d) => d.amount > 0)
  return {
    docDate: req.docDate, applied, skipped, policyRefs: applied.map((a) => ({ key: a.policyRef.key, version: a.policyRef.version, hash: a.policyRef.hash, policyId: a.policyRef.policyId })),
    gifts, discounts: finalDiscounts, ...(capped.length ? { capped } : {}), ...(pendingChoices.length ? { pendingChoices } : {}),
  }
}
