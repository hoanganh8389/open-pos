// [2026-12-25 Võ Hoàng] G7 — bộ ca khuyến mãi (vectors của Core + ca BH18 sinh từ hạt giống) cho cổng TS == PHP (đóng góp)
/**
 * Hai tệp đóng băng, PHP chạy cùng tệp (tests/test-km-mau.php — lệch 1 đồng / 1 mã / 1 lý do là đỏ):
 *   - tests/golden-carts/km-vectors.json : mọi `describe().vectors` của 12 khuôn Core (tham số thô → tham số sau khuôn, đầu vào → đầu ra,
 *     giải thích, cách ghi nhận) + ca khuôn (tham số sai / thiếu / thừa → khuôn nhận hay từ chối, giá trị mặc định);
 *   - tests/golden-carts/km-mau.json     : ~1.000 giỏ BH18 — mỗi giỏ một bộ chương trình (lấy từ tham số vectors, đổi mã / ưu tiên / áp riêng /
 *     trần NĐ81 / phạm vi chi nhánh, kênh / hiệu lực / nhiều bản), một giỏ (mã, số lượng lẻ / âm, giá thiếu, nhóm / nhãn / lô), ngữ cảnh
 *     (ngày, giờ, thứ, kênh, khách, mã giảm giá, quà đã chọn, chương trình còn tick) và bảng "còn áp được" (hạn mức) → kết quả evaluate.
 * Mã hàng / mã chương trình là mã mẫu (A, B, SUA330, KM-…), không có dữ liệu khách hay đơn thật.
 */
import { SALE_RULE_CONTRACTS } from './registry'
import { evaluateLocalPolicies, type LocalEvaluateRequest, type LocalEvaluateResult, type LocalEvalLine, type LocalPolicyDef } from './evaluate'
import { classLookup, fillClasses, fillLots, type LotRow } from './context'

export const KM_SEED = 20261225
export const KM_COUNT = 1000

/** mulberry32 (như orderRules.golden.ts). */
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
type R = ReturnType<typeof rng>

const clone = <T>(x: T): T => JSON.parse(JSON.stringify(x)) as T

export type VectorCase = { contract: string; name: string; params: unknown; parsed: unknown; input: unknown; output: unknown; explain: string; treatment: unknown; window: unknown }
export type SchemaCase = { contract: string; name: string; params: unknown; ok: boolean; data?: unknown; publishIssues?: unknown }
export type VectorFile = { version: 1; note: string; vectors: VectorCase[]; schema: SchemaCase[] }

/** JSON hoá như khi gửi qua mạng (bỏ undefined). */
const j = <T>(x: T): T => (x === undefined ? x : (JSON.parse(JSON.stringify(x)) as T))

export function vectorFile(seed = KM_SEED): VectorFile {
  const vectors: VectorCase[] = []
  const schema: SchemaCase[] = []
  const r = rng(seed + 7)
  for (const c of SALE_RULE_CONTRACTS) {
    const d = c.describe()
    for (const v of d.vectors) {
      const parsed = c.params.parse(v.params)
      const out = c.evaluate(parsed, v.input)
      vectors.push({ contract: c.id, name: v.name, params: j(v.params), parsed: j(parsed), input: j(v.input), output: j(out), explain: c.explain(parsed, out), treatment: j(c.treatment(out)), window: j(c.window(parsed)) })
      schema.push({ contract: c.id, name: `vector: ${v.name}`, params: j(v.params), ok: true, data: j(parsed), publishIssues: j(c.publishChecks(parsed)) })
      for (const [n, p] of mutations(r, v.params)) {
        const s = c.params.safeParse(p)
        schema.push({ contract: c.id, name: `${v.name} — ${n}`, params: j(p), ok: s.success, ...(s.success ? { data: j(s.data), publishIssues: j(c.publishChecks(s.data)) } : {}) })
      }
    }
  }
  return { version: 1, note: 'Sinh bởi react/packages/pos-core/src/promo-core/golden.ts (UPDATE_GOLDEN=1). Đầu ra do bản TS (chép Core) tính.', vectors, schema }
}

/** Các biến thể tham số: thiếu / thừa trường, sai kiểu, sai biên, mặc định. Khuôn có thể nhận hoặc từ chối — PHP phải giống TS. */
function mutations(r: R, params: unknown): [string, unknown][] {
  const out: [string, unknown][] = []
  if (!params || typeof params !== 'object') return out
  const p = params as Record<string, unknown>
  const keys = Object.keys(p)
  const set = (k: string, v: unknown) => { const q = clone(p); q[k] = v; return q }
  const del = (k: string) => { const q = clone(p); delete q[k]; return q }
  out.push(['thừa trường lạ', set('khongCo', 1)])
  for (const k of keys) {
    const v = p[k]
    out.push([`bỏ ${k}`, del(k)])
    if (typeof v === 'number') {
      out.push([`${k} = 0`, set(k, 0)], [`${k} âm`, set(k, -v)], [`${k} chuỗi`, set(k, String(v))], [`${k} lẻ`, set(k, v + 0.5)], [`${k} lớn`, set(k, v * 1000)])
    } else if (typeof v === 'string') {
      out.push([`${k} rỗng`, set(k, '')], [`${k} khoảng trắng`, set(k, `  ${v}  `)], [`${k} số`, set(k, 5)], [`${k} dài`, set(k, 'X'.repeat(70))])
    } else if (typeof v === 'boolean') {
      out.push([`${k} chuỗi`, set(k, v ? 'true' : 'false')], [`${k} null`, set(k, null)])
    } else if (Array.isArray(v)) {
      out.push([`${k} rỗng`, set(k, [])], [`${k} null`, set(k, null)])
      if (v.length && v[0] && typeof v[0] === 'object') {
        const first = v[0] as Record<string, unknown>
        for (const kk of Object.keys(first)) {
          const q = clone(v) as Record<string, unknown>[]
          const fv = first[kk]
          q[0] = { ...q[0], [kk]: typeof fv === 'number' ? -1 : typeof fv === 'string' ? '' : null }
          out.push([`${k}[0].${kk} sai`, set(k, q)])
        }
        out.push([`${k}[0] thừa trường`, set(k, [{ ...first, la: 1 }, ...v.slice(1)])])
      }
    } else if (v && typeof v === 'object') {
      const o = v as Record<string, unknown>
      out.push([`${k} thừa trường`, set(k, { ...o, la: 1 })], [`${k} rỗng`, set(k, {})], [`${k} mảng`, set(k, [])])
      for (const kk of Object.keys(o)) out.push([`${k}.${kk} bỏ`, set(k, Object.fromEntries(Object.entries(o).filter(([x]) => x !== kk)))])
    } else if (v === null) {
      out.push([`${k} 1`, set(k, 1)])
    }
  }
  // Trường chung (khuôn có thì nhận, khuôn strict không có thì từ chối).
  out.push(['ưu tiên 5', set('priority', 5)], ['ưu tiên lẻ', set('priority', 1.5)], ['áp riêng', set('exclusive', true)], ['trần null', set('legalCapPct', null)], ['trần 120', set('legalCapPct', 120)])
  out.push(['validFrom sai khuôn', set('validFrom', '2026/12/01')], ['validTo trước validFrom', { ...clone(p), validFrom: '2026-12-10', validTo: '2026-12-01' }])
  out.push(['zGifts', set('zGifts', ['Q1'])], ['noVatItems', set('noVatItems', ['A'])], ['requireCustomer sai', set('requireCustomer', ['cccd'])], ['requireCustomer', set('requireCustomer', ['phone', 'name'])])
  out.push(['điều kiện thứ 0', set('conditions', { weekdays: [0] })], ['điều kiện giờ sai', set('conditions', { timeFrom: '25:00' })], ['điều kiện kênh', set('conditions', { channelKinds: ['online'], channels: ['ZALO'] })])
  out.push(['tài khoản rỗng', set('accounts', {})], ['tài khoản', set('accounts', { discount: '5211' })])
  if (r.chance(0.5)) out.push(['null cả', null])
  return out
}

// ── Ca BH18 ───────────────────────────────────────────────────────────────────────────────────────────────────────────

export type KmCart = {
  id: string
  defs: LocalPolicyDef[]
  /** Bộ kiểm "còn áp được" (hạn mức chương trình bán / sổ hạn mức) theo mã chương trình. */
  availability: Record<string, { skip?: string; info?: Record<string, unknown> }>
  request: LocalEvaluateRequest
  expected: LocalEvaluateResult
}
export type KmFile = { version: 1; seed: number; note: string; carts: KmCart[] }

const DATES = ['2026-11-15', '2026-11-27', '2026-11-29', '2026-12-05', '2026-12-25', '2027-01-02'] as const
const BRANCHES = ['CN01', 'CN02', 'CN03'] as const

function pool(): { contract: string; params: Record<string, unknown> }[] {
  const out: { contract: string; params: Record<string, unknown> }[] = []
  for (const c of SALE_RULE_CONTRACTS) for (const v of c.describe().vectors) out.push({ contract: c.id, params: clone(v.params) as Record<string, unknown> })
  return out
}

function skusOf(x: unknown, acc: Set<string>) {
  if (!x || typeof x !== 'object') return
  if (Array.isArray(x)) { for (const y of x) skusOf(y, acc); return }
  for (const [k, v] of Object.entries(x as Record<string, unknown>)) {
    if ((k === 'sku' || k === 'giftSku') && typeof v === 'string') acc.add(v)
    else if (k === 'skus' && Array.isArray(v)) for (const s of v) if (typeof s === 'string') acc.add(s)
    else skusOf(v, acc)
  }
}

function varyParams(r: R, contract: string, p0: Record<string, unknown>): Record<string, unknown> {
  const p = clone(p0)
  const promo = contract.startsWith('sale.promo.') && contract !== 'sale.promo.buy_x_get_y@1'
  if (promo) {
    if (r.chance(0.4)) p.priority = r.pick([-5, 0, 1, 3, 10])
    if (r.chance(0.3)) p.exclusive = true
    if (r.chance(0.25)) p.legalCapPct = r.pick([null, 10, 20, 50, 100])
    if (r.chance(0.15)) p.requireCustomer = r.pick([['phone'], ['phone', 'name']])
    if (r.chance(0.12)) p.conditions = r.pick([{ weekdays: [1, 2, 3] }, { timeFrom: '08:00', timeTo: '12:00' }, { minOrderAmount: 300_000 }, { couponCodes: ['KM50K'] }, { birthdayMonth: true }, { memberLevels: ['VIP'] }, { channelKinds: ['offline'] }, { orderTypes: ['retail'] }])
  }
  if (r.chance(0.2)) p.zGifts = ['Q1', 'QUA01', 'B']
  if (r.chance(0.15)) p.noVatGifts = ['Q2', 'QA']
  if (r.chance(0.15)) p.noVatItems = ['A', 'SUA900']
  if (r.chance(0.15)) { p.validFrom = r.pick(['2026-11-01', '2026-12-01']); p.validTo = r.pick(['2026-11-30', '2026-12-31', '2027-12-31']) }
  if (r.chance(0.03)) p.khongCo = 1 // khuôn strict từ chối → "nội dung không đúng khuôn"
  return p
}

function makeDefs(r: R, all: ReturnType<typeof pool>): LocalPolicyDef[] {
  const n = r.int(1, 7)
  const defs: LocalPolicyDef[] = []
  for (let i = 0; i < n; i++) {
    const src = r.pick(all)
    const key = `KM-${r.pick(['A', 'B', 'C', 'Q', 'X'])}${r.int(1, 30)}${r.pick(['', '-', '_', '.'])}${r.pick(['', 'a', 'Z'])}`.toUpperCase()
    const version = r.int(1, 3)
    const scope: Record<string, unknown> = {}
    if (r.chance(0.25)) scope.branchCodes = r.chance(0.5) ? ['CN01'] : ['CN01', 'CN02']
    if (r.chance(0.1)) scope.channels = ['GAN_SHOP']
    const from = r.pick(['2026-11-01', '2026-11-20', '2026-12-01', '2026-12-20'])
    const to = r.chance(0.6) ? null : r.pick(['2026-11-30', '2026-12-24', '2026-12-31'])
    const store = src.contract.startsWith('sale.program.') ? 'module' : 'inline'
    const params = r.chance(0.03) ? null : varyParams(r, src.contract, src.params)
    defs.push({
      policyKey: key, policyId: `ban-hang:${key}`, version, ruleContract: src.contract, ownerModule: 'ban-hang', store, scope,
      effectiveFrom: from, effectiveTo: to !== null && to < from ? null : to, contentHash: `h${r.int(1000, 9999)}`, params,
      ...(r.chance(0.02) ? { problem: 'bản không có nội dung' } : {}),
    })
    // Bản khác của cùng mã (đổi hiệu lực) — chỉ một bản phủ ngày chứng từ được dùng.
    if (r.chance(0.15)) defs.push({ ...clone(defs[defs.length - 1]!), version: version + 1, effectiveFrom: '2026-12-21', effectiveTo: null, contentHash: `h${r.int(1000, 9999)}`, params: varyParams(r, src.contract, src.params) })
  }
  if (r.chance(0.03)) defs.push({ policyKey: 'KM-LA', policyId: 'x', version: 1, ruleContract: 'sale.promo.khong_co@1', store: 'inline', scope: {}, effectiveFrom: '2026-01-01', effectiveTo: null, contentHash: 'h', params: {} })
  return defs
}

function makeLines(r: R, skus: string[]): LocalEvalLine[] {
  const n = r.int(1, 6)
  const lines: LocalEvalLine[] = []
  for (let i = 0; i < n; i++) {
    const sku = r.chance(0.85) ? r.pick(skus) : r.pick(['KHAC', 'X'])
    const qty = r.chance(0.05) ? r.pick([0, -1]) : r.chance(0.1) ? r.pick([0.2, 0.5, 1.5, 2.25]) : r.int(1, 8)
    const l: LocalEvalLine = { lineKey: r.chance(0.5) ? String(i + 1) : `l${r.pick(['a', 'B', '_', '-'])}${i}`, sku, qty }
    if (r.chance(0.92)) l.price = r.pick([10_000, 30_000, 33_333, 50_000, 100_000, 200_000, 333_333, 500_000, 900_000]) + (r.chance(0.1) ? r.int(1, 999) : 0)
    if (r.chance(0.3)) { l.groupCodes = r.pick([[], ['SUA-BOT'], ['SUA-BOT-1', 'SUA-BOT'], ['TA']]); l.brandCode = r.pick([null, 'VNM', 'TH']) }
    if (r.chance(0.12)) {
      const a = Math.max(0, Math.floor(qty / 2))
      l.lots = [{ lotNo: 'L1', expDate: '2026-12-05', qty: a }, { lotNo: r.pick(['L2', '']), expDate: r.pick(['2027-06-01', null]), qty: Math.max(0, qty - a) }]
    }
    lines.push(l)
  }
  return lines
}

function makeRequest(r: R, defs: LocalPolicyDef[], lines: LocalEvalLine[]): LocalEvaluateRequest {
  const req: LocalEvaluateRequest = { docDate: r.pick(DATES), lines }
  if (r.chance(0.9)) req.branchCode = r.pick(BRANCHES)
  if (r.chance(0.7)) { req.channel = r.pick(['GAN_SHOP', 'ZALO', 'pos']); if (r.chance(0.8)) req.channelKind = req.channel === 'ZALO' ? 'online' : 'offline' }
  if (r.chance(0.7)) req.at = { time: r.pick(['07:30', '09:15', '12:00', '23:30']), weekday: r.int(1, 7) }
  if (r.chance(0.3)) req.customer = { ...(r.chance(0.7) ? { birthday: r.pick(['1990-11-27', '1990-11-25', '1985-12-25', '2000-02-29']) } : {}), ...(r.chance(0.5) ? { memberLevel: r.pick(['VIP', 'THUONG']) } : {}) }
  if (r.chance(0.2)) req.coupons = r.pick([['km50k'], ['KHAC'], [' KM50K ']])
  req.orderType = r.pick(['retail', 'retail', 'wholesale'])
  if (r.chance(0.35)) {
    const gc: Record<string, string[]> = {}
    for (const d of defs) if (r.chance(0.6)) gc[d.policyKey] = r.pick([['Q1'], ['Q2'], ['Q3', 'Q2'], ['Q9'], ['QB2'], ['Q1', 'Q2'], [' Q2 ']])
    req.giftChoice = gc
  }
  if (r.chance(0.2)) req.policies = defs.filter(() => r.chance(0.6)).map((d) => (r.chance(0.3) ? { key: d.policyKey, version: r.int(1, 3) } : { key: d.policyKey }))
  return req
}

function makeAvailability(r: R, defs: LocalPolicyDef[]): KmCart['availability'] {
  const out: KmCart['availability'] = {}
  for (const d of defs) {
    if (d.store !== 'module' || !r.chance(0.5)) continue
    out[d.policyKey] = r.chance(0.4) ? { skip: r.pick(['cửa hàng CN01 đã hết hạn mức chương trình ' + d.policyKey + ' (đã dùng 5 / 5)', `chương trình ${d.policyKey} đã ngừng`]) } : { info: { quota: { branchCode: 'CN01', quotaQty: 10, usedQty: 3, remaining: 7 } } }
  }
  return out
}


/** Ca BH18 viết tay (tình huống thật ở quầy, mã mẫu) — đứng đầu tệp km-mau.json, trước các giỏ sinh ngẫu nhiên. */
function fixedCarts(): Omit<KmCart, 'expected'>[] {
  const base = { policyId: '', ownerModule: 'ban-hang', store: 'inline', scope: {}, effectiveFrom: '2026-12-01', effectiveTo: null, contentHash: 'h1' }
  const d = (policyKey: string, ruleContract: string, params: unknown, over: Partial<LocalPolicyDef> = {}): LocalPolicyDef => ({ ...base, policyKey, policyId: `ban-hang:${policyKey}`, version: 1, ruleContract, params, ...over })
  const mua2tang1 = d('KM-SUA400', 'sale.promo.buy_x_get_y@2', { buy: { items: [{ sku: 'SUA400', qty: 2 }], mode: 'each' }, get: { options: [{ sku: 'BINH01', qty: 1 }], choose: 1 }, repeat: true })
  const L = (lineKey: string, sku: string, qty: number, price?: number): LocalEvalLine => ({ lineKey, sku, qty, ...(price !== undefined ? { price } : {}) })
  const req = (lines: LocalEvalLine[], over: Partial<LocalEvaluateRequest> = {}): LocalEvaluateRequest => ({ docDate: '2026-12-25', branchCode: 'CN01', channel: 'GAN_SHOP', channelKind: 'offline', orderType: 'retail', lines, ...over })
  return [
    { id: 'bh18-01 mua 2 SUA400 tặng 1 BINH01 — 2 hộp', defs: [mua2tang1], availability: {}, request: req([L('l1', 'SUA400', 2, 216_000)]) },
    { id: 'bh18-02 mua 2 SUA400 tặng 1 BINH01 — 5 hộp hai dòng (lặp lại → 2 bình)', defs: [mua2tang1], availability: {}, request: req([L('l1', 'SUA400', 3, 216_000), L('l2', 'SUA400', 2, 216_000)]) },
    { id: 'bh18-03 mua 2 SUA400 — 1 hộp chưa đủ', defs: [mua2tang1], availability: {}, request: req([L('l1', 'SUA400', 1, 216_000)]) },
    { id: 'bh18-04 quà Z / bỏ Xuất VAT của quà', defs: [d('KM-Z', 'sale.promo.buy_x_get_y@2', { buy: { items: [{ sku: 'SUA400', qty: 2 }], mode: 'each' }, get: { options: [{ sku: 'BINH01', qty: 1 }], choose: 1 }, repeat: true, noVatGifts: ['BINH01'] })], availability: {}, request: req([L('l1', 'SUA400', 2, 216_000)]) },
    { id: 'bh18-05 giá riêng từng mã + trần NĐ81 khi chồng chương trình', defs: [d('KM-GIA', 'sale.promo.price_lines@2', { lines: [{ sku: 'SUA900', pct: 40 }] }), d('KM-TONG', 'sale.promo.order_discount@1', { tiers: [{ minOrder: 500_000, pct: 20 }] })], availability: {}, request: req([L('l1', 'SUA900', 2, 900_000)]) },
    { id: 'bh18-06 áp riêng: chương trình ưu tiên cao giữ dòng', defs: [d('KM-RIENG', 'sale.promo.price_lines@2', { priority: 10, exclusive: true, lines: [{ sku: 'SUA900', amountPerUnit: 50_000 }] }), d('KM-SAU', 'sale.promo.price_lines@2', { lines: [{ sku: 'SUA900', pct: 10 }] })], availability: {}, request: req([L('l1', 'SUA900', 1, 900_000)]) },
    { id: 'bh18-07 quà lựa chọn: chưa chọn → chờ chọn', defs: [d('KM-CHON', 'sale.promo.buy_x_get_y@2', { buy: { items: [{ sku: 'SUA400' }], mode: 'any', qty: 2 }, get: { options: [{ sku: 'BINH01', qty: 1 }, { sku: 'KHAN01', qty: 1 }], choose: 1 }, repeat: true })], availability: {}, request: req([L('l1', 'SUA400', 2, 216_000)]) },
    { id: 'bh18-08 quà lựa chọn: đã chọn KHAN01', defs: [d('KM-CHON', 'sale.promo.buy_x_get_y@2', { buy: { items: [{ sku: 'SUA400' }], mode: 'any', qty: 2 }, get: { options: [{ sku: 'BINH01', qty: 1 }, { sku: 'KHAN01', qty: 1 }], choose: 1 }, repeat: true })], availability: {}, request: req([L('l1', 'SUA400', 2, 216_000)], { giftChoice: { 'KM-CHON': ['KHAN01'] } }) },
    { id: 'bh18-09 chương trình bán BH12 hết hạn mức cửa hàng → bỏ qua', defs: [d('CT-QUA', 'sale.program.gift@1', { sku: 'SUA400', buyQty: 2, giftSku: 'BINH01', giftQty: 1 }, { store: 'module' })], availability: { 'CT-QUA': { skip: 'cửa hàng CN01 đã hết hạn mức chương trình CT-QUA (đã dùng 10 / 10)' } }, request: req([L('l1', 'SUA400', 2, 216_000)]) },
    { id: 'bh18-10 chỉ online — đơn tại quầy không áp', defs: [d('KM-ONL', 'sale.promo.price_lines@2', { conditions: { channelKinds: ['online'] }, lines: [{ sku: 'SUA400', pct: 10 }] })], availability: {}, request: req([L('l1', 'SUA400', 1, 216_000)]) },
    { id: 'bh18-11 quà tổng đơn nhân bội số', defs: [d('KM-TD', 'sale.promo.order_gift@2', { multiply: true, maxTimes: 3, tiers: [{ minOrder: 500_000, gifts: [{ sku: 'BINH01', qty: 1 }] }] })], availability: {}, request: req([L('l1', 'SUA400', 7, 216_000)]) },
    { id: 'bh18-12 hết hiệu lực hôm qua → không áp', defs: [d('KM-HET', 'sale.promo.buy_x_get_y@2', (mua2tang1.params as object), { effectiveTo: '2026-12-24' })], availability: {}, request: req([L('l1', 'SUA400', 2, 216_000)]) },
  ]
}

export const KM_FIXED = 12

export function kmCarts(seed = KM_SEED, count = KM_COUNT): KmFile {
  const r = rng(seed)
  const all = pool()
  const carts: KmCart[] = []
  for (const c of fixedCarts()) carts.push({ ...j(c), expected: j(evaluateLocalPolicies(c.defs, c.request, { availability: (d) => c.availability[d.policyKey] ?? {} })) })
  for (let n = 1; n <= count; n++) {
    const defs = makeDefs(r, all)
    const skus = new Set<string>()
    for (const d of defs) skusOf(d.params, skus)
    for (const x of ['A', 'B', 'C']) skus.add(x)
    const lines = makeLines(r, [...skus])
    const request = makeRequest(r, defs, lines)
    const availability = makeAvailability(r, defs)
    const expected = evaluateLocalPolicies(defs, request, { availability: (d) => availability[d.policyKey] ?? {} })
    carts.push({ id: `km-${String(n).padStart(4, '0')}`, defs: j(defs), availability: j(availability), request: j(request), expected: j(expected) })
  }
  return { version: 1, seed, note: 'Sinh bởi react/packages/pos-core/src/promo-core/golden.ts (UPDATE_GOLDEN=1). Kết quả do bản TS (chép Core evaluatePolicies) tính; PHP phải ra đúng như vậy.', carts }
}

// [2026-12-30 Võ Hoàng] G7 — ca điền nhóm / nhãn / lô như Core (withClasses / withLots) cho shop local: TS == PHP (đóng góp)
export const CTX_SEED = 20261230
export const CTX_COUNT = 400
export type CtxCart = {
  id: string; defs: LocalPolicyDef[]; availability: KmCart['availability']; request: LocalEvaluateRequest
  parent: Record<string, string | null>; groupOf: Record<string, string | null>; brandOf: Record<string, string | null>; lots: LotRow[]
  filled: LocalEvalLine[]; expected: LocalEvaluateResult
}
export type CtxFile = { version: 1; seed: number; note: string; carts: CtxCart[] }

const CTX_PARENT: Record<string, string | null> = { 'SUA-BOT-1': 'SUA-BOT', 'SUA-BOT': 'SUA', SUA: null, 'SUA-NUOC': 'SUA', TA: null, VONG1: 'VONG2', VONG2: 'VONG1', MO: 'KHONG-CO' }
const CTX_GROUPS = [null, 'SUA-BOT-1', 'SUA-BOT-1', 'SUA-BOT', 'SUA-BOT', 'SUA-NUOC', 'SUA', 'TA', 'VONG1', 'MO', 'LA'] as const
const CTX_BRANDS = [null, 'VNM', 'VNM', 'TH', 'NUTI'] as const

/** Ca điền ngữ cảnh: bộ chương trình nghiêng về phạm vi nhóm / nhãn và lọc lô, dòng giỏ KHÔNG mang nhóm / nhãn / lô (bộ tính tự điền). */
export function contextCarts(seed = CTX_SEED, count = CTX_COUNT): CtxFile {
  const r = rng(seed)
  const all = pool()
  const ctx = all.filter((x) => /groupCodes|brandCodes|lotFilter/.test(JSON.stringify(x.params)))
  const carts: CtxCart[] = []
  for (let n = 1; n <= count; n++) {
    const defs = makeDefs(r, r.chance(0.8) ? ctx : all)
    const skus = new Set<string>()
    for (const d of defs) skusOf(d.params, skus)
    for (const x of ['A', 'B', 'C']) skus.add(x)
    const lines = makeLines(r, [...skus]).map((l) => {
      const o = { ...l }
      if (!r.chance(0.1)) { delete o.groupCodes; delete o.brandCode }
      if (!r.chance(0.1)) delete o.lots
      return o
    })
    const request = makeRequest(r, defs, lines)
    if (r.chance(0.1)) delete request.branchCode
    const availability = makeAvailability(r, defs)
    const groupOf: Record<string, string | null> = {}
    const brandOf: Record<string, string | null> = {}
    const lots: LotRow[] = []
    for (const sku of [...skus].sort()) {
      if (r.chance(0.85)) { groupOf[sku] = r.pick(CTX_GROUPS); brandOf[sku] = r.pick(CTX_BRANDS) }
      if (r.chance(0.7)) {
        const k = r.int(1, 3)
        for (let i = 0; i < k; i++) lots.push({ sku, lotNo: `L${i + 1}`, expDate: r.pick(['2026-12-05', '2026-12-20', '2027-01-15', '2027-07-01', null]), qty: r.pick([0.5, 1, 2, 3, 5, 12]) })
      }
    }
    const lookup = classLookup(groupOf, brandOf, CTX_PARENT)
    const withClasses = (ls: LocalEvalLine[]) => fillClasses(ls, lookup)
    const withLots = (ls: LocalEvalLine[]) => fillLots(ls, request.branchCode, lots)
    const filled = withLots(withClasses(request.lines))
    const expected = evaluateLocalPolicies(defs, request, { availability: (d) => availability[d.policyKey] ?? {}, withClasses, withLots })
    carts.push({ id: `ctx-${String(n).padStart(4, '0')}`, defs: j(defs), availability: j(availability), request: j(request), parent: CTX_PARENT, groupOf, brandOf, lots, filled: j(filled), expected: j(expected) })
  }
  return { version: 1, seed, note: 'Sinh bởi react/packages/pos-core/src/promo-core/golden.ts contextCarts (UPDATE_GOLDEN=1). Bản TS điền nhóm / nhãn / lô như Core rồi tính; PHP phải ra đúng như vậy.', carts }
}
