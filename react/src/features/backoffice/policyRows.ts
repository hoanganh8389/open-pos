// [2026-11-25 Võ Hoàng] Màn Chính sách bán hàng đọc Core kế toán: bản chính sách → dòng bảng (đóng góp)
import { foldVietnamese, formatVnd } from '@tgs/pos-core'
import type { CorePolicy } from '@/api/types'

// Trang cũ (pos-selling-policies.php) đọc bảng chính sách của website; nay chương trình bán do Core kế toán phát hành (BH12 / khuyến
// mại, PHASE-031) nên màn React đọc GET /api/v1/policies (bản đang hiệu lực, chi nhánh của máy, kênh pos, miền sale). Giữ các cột có
// ý nghĩa của trang cũ, suy từ tham số của khuôn luật: áp đồng thời (không "áp riêng"), theo ngày, theo giờ, theo thứ, hoá đơn từ,
// giới hạn chi nhánh. Cột "Huỷ / dừng" bỏ: Core chỉ trả bản đang hiệu lực.
// [2026-12-03 Võ Hoàng] Chốt 03/12 (đóng góp): bỏ cột Khuôn luật / Nội dung, thêm Tên chương trình + Mô tả (hai ô "Thông tin chung" của
// BH18 — kế toán lưu ở lý do phát hành của bản, nối "tên — mô tả"; đọc ở GET /api/v1/policy-registry); chỉ hiện chương trình ĐANG CHẠY tại
// ngày chọn (như "Đang chạy" của BH18: đã tới ngày bắt đầu, chưa hết hạn, chưa ngừng). Câu tả nội dung (ở hộp chi tiết) đọc thêm khuôn
// bản 2 (Mua X tặng Y nhiều mã / nhiều combo, giá riêng từng mã, combo bộ sản phẩm) — trước đây đọc theo bản 1 nên ra "Mua null tặng null".

// [2026-12-23 10:59 PM Võ Hoàng] NGHIEM-THU — chốt 23/12 mục 2: màn dạng thẻ cho thu ngân — nhãn loại ngắn, câu nội dung bỏ chữ kỹ thuật
// ("sp", "đv", "bậc"), hạn còn N ngày / sắp hết hạn, khung giờ / thứ, điều kiện khách, tên sản phẩm từ danh mục máy bán; tìm cả theo tên
// sản phẩm (đóng góp)

/** Tên khuôn luật (Core: GET /api/v1/rule-contracts) — viết sẵn để không tốn thêm một lượt gọi. */
export const CONTRACT_TITLES: Record<string, string> = {
  'sale.program.gift': 'Chương trình bán — tặng hàng',
  'sale.program.discount': 'Chương trình bán — giảm giá',
  'sale.promo.buy_x_get_y': 'Mua X tặng Y',
  'sale.promo.tiered': 'Giảm theo bậc (mua nhiều giảm nhiều)',
  'sale.promo.order_discount': 'Giảm theo tổng đơn / mã giảm giá',
  'sale.promo.order_gift': 'Quà theo tổng đơn',
  'sale.promo.combo': 'Combo',
  'sale.promo.cheapest_free': 'Mua bất kỳ tặng món rẻ nhất',
  'sale.promo.discount': 'Giảm giá',
  'sale.promo.price_lines': 'Giá riêng từng mã',
  'sale.promo.pool_combo': 'Combo bộ sản phẩm',
}

export const contractTitle = (ruleContract: string) => CONTRACT_TITLES[ruleContract.split('@')[0] ?? ''] ?? ruleContract

type Obj = Record<string, unknown>
const obj = (v: unknown): Obj => (v && typeof v === 'object' && !Array.isArray(v) ? (v as Obj) : {})
const num = (v: unknown): number | null => (typeof v === 'number' && Number.isFinite(v) ? v : null)
const str = (v: unknown): string => (typeof v === 'string' ? v : '')
const arr = (v: unknown): unknown[] => (Array.isArray(v) ? v : [])
const WEEKDAY = ['', 'T2', 'T3', 'T4', 'T5', 'T6', 'T7', 'CN']

/** dd/mm/yyyy từ YYYY-MM-DD. */
export const viDate = (d: string | null | undefined) => (d && /^\d{4}-\d{2}-\d{2}/.test(d) ? `${d.slice(8, 10)}/${d.slice(5, 7)}/${d.slice(0, 4)}` : '')

/** Mã hàng nêu trong tham số (sku, skus, items, buy / get, quà theo bậc, khuôn bản 2). */
export function policySkus(params: unknown): string[] {
  const p = obj(params)
  const out: string[] = []
  const add = (v: unknown) => {
    const s = str(v).trim()
    if (s && !out.includes(s)) out.push(s)
  }
  const addBuyGet = (c: Obj) => {
    add(obj(c.buy).sku)
    add(obj(c.get).sku)
    for (const i of arr(obj(c.buy).items)) add(obj(i).sku)
    for (const o of arr(obj(c.get).options)) add(obj(o).sku)
  }
  add(p.sku)
  add(p.giftSku)
  for (const s of arr(p.skus)) add(s)
  for (const i of arr(p.items)) add(obj(i).sku)
  for (const l of arr(p.lines)) add(obj(l).sku)
  addBuyGet(p)
  for (const c of arr(p.combos)) addBuyGet(obj(c))
  for (const t of arr(p.tiers)) for (const g of arr(obj(t).gifts)) add(obj(g).sku)
  // [2026-12-24 05:20 PM Võ Hoàng] NGHIEM-THU — NT-BH-144: mã hàng của các bộ Combo giá cố định (combo@2) (đóng góp)
  for (const b of arr(p.bundles)) for (const i of arr(obj(b).items)) add(obj(i).sku)
  return out
}

/** "2 R1B" / "R1B" (thiếu số lượng thì chỉ mã). */
const qtySku = (q: unknown, sku: unknown) => [num(q), str(sku)].filter((x) => x !== null && x !== '').join(' ')

/** Một combo Mua X tặng Y — bản 1 (buy.sku / get.sku) hoặc bản 2 (buy.items[] + mode, get.options[] + choose). */
function buyGetText(c: Obj): string {
  const b = obj(c.buy)
  const g = obj(c.get)
  const items = arr(b.items).map(obj)
  const options = arr(g.options).map(obj)
  const buy = items.length
    ? b.mode === 'any' && num(b.qty) !== null
      ? `${num(b.qty)} sản phẩm bất kỳ trong ${items.map((i) => str(i.sku)).join(', ')}`
      : items.map((i) => qtySku(i.qty, i.sku)).join(' + ')
    : str(b.sku)
      ? qtySku(b.qty, b.sku)
      : num(b.qty) !== null
        ? `${num(b.qty)} sản phẩm`
        : ''
  const choose = num(g.choose) ?? 1
  const get = options.length
    ? options.length > 1
      ? `chọn ${choose} trong ${options.map((o) => qtySku(o.qty, o.sku)).join(' / ')}`
      : qtySku(options[0]!.qty, options[0]!.sku)
    : qtySku(g.qty, g.sku)
  return buy || get ? `Mua ${buy || '…'} tặng ${get || '…'}` : ''
}

/** Câu tả ngắn nội dung chương trình (giảm / tặng gì) theo tham số khuôn luật. */
export function describePolicy(ruleContract: string, params: unknown): string {
  if (params === null || params === undefined) return ''
  const p = obj(params)
  const id = ruleContract.split('@')[0]
  const pct = (v: unknown) => `${num(v)}%`
  const money = (v: unknown) => formatVnd(num(v) ?? 0)
  const way = (o: Obj) =>
    num(o.pct) !== null ? `giảm ${pct(o.pct)}` : num(o.amountPerUnit) !== null ? `giảm ${money(o.amountPerUnit)} / sản phẩm` : num(o.unitPrice) !== null ? `giá ${money(o.unitPrice)}` : ''
  const parts: string[] = []
  if (id === 'sale.program.gift') {
    parts.push(`Mua ${num(p.buyQty) ?? 1} ${str(p.sku)} tặng ${num(p.giftQty) ?? 1} ${str(p.giftSku) || str(p.sku)}`)
    if (num(p.maxGiftQty) !== null) parts.push(`tối đa ${num(p.maxGiftQty)} quà / đơn`)
  } else if (id === 'sale.program.discount') {
    const how = num(p.discountPct) !== null ? `giảm ${pct(p.discountPct)}` : num(p.discountAmount) !== null ? `giảm ${money(p.discountAmount)} / đơn vị` : `giá chương trình ${money(p.salePrice)}`
    parts.push(`${str(p.sku)}: ${how}`)
  } else if (id === 'sale.promo.buy_x_get_y') {
    const combos = arr(p.combos).map(obj)
    parts.push((combos.length ? combos : [p]).map(buyGetText).filter(Boolean).join('; '))
    if (num(p.maxGiftQty) !== null) parts.push(`tối đa ${num(p.maxGiftQty)} quà / đơn`)
  } else if (id === 'sale.promo.price_lines') {
    const lines = arr(p.lines).map(obj)
    const text = (l: Obj) => {
      const tiers = arr(l.tiers).map(obj)
      const how = tiers.length ? tiers.map((t) => `từ ${num(t.min)} ${way(t)}`).join(', ') : way(l)
      return `${str(l.sku)}${obj(l.unit).name ? ` (${str(obj(l.unit).name)})` : ''}: ${how}`
    }
    parts.push(lines.slice(0, 3).map(text).join('; ') + (lines.length > 3 ? `; … (${lines.length} mã)` : ''))
  } else if (id === 'sale.promo.pool_combo') {
    // [2026-12-24 05:20 PM Võ Hoàng] NGHIEM-THU — NT-BH-143: pool @3 — nhiều mức combo (comboTiers), giảm % hoặc tiền mỗi sản phẩm (đóng góp)
    const cts = arr(p.comboTiers).map(obj)
    const c = cts.length ? cts[0]! : obj(p.combo)
    const off = way(c) || (num(c.amount) !== null ? `giảm ${money(c.amount)}` : '')
    parts.push(num(c.minDistinct) !== null ? `Mua đủ ${num(c.minDistinct)} mã khác nhau trong bộ ${arr(p.skus).length} mã: ${off}${cts.length > 1 ? ` (${cts.length} mức)` : ''}` : `Bộ ${arr(p.skus).length} mã`)
  } else if (id === 'sale.promo.tiered') {
    const tiers = arr(p.tiers).map(obj)
    const from = (t: Obj) => (p.basis === 'amount' ? money(t.min) : `${num(t.min)} sản phẩm`)
    parts.push(tiers.map((t, i) => `${i === 0 ? 'Mua từ' : 'từ'} ${from(t)} ${way(t)}`).join('; '))
  } else if (id === 'sale.promo.order_discount') {
    parts.push(arr(p.tiers).map(obj).map((t) => `đơn từ ${money(t.minOrder)} giảm ${num(t.pct) !== null ? pct(t.pct) : money(t.amount)}${num(t.maxDiscount) !== null ? ` (tối đa ${money(t.maxDiscount)})` : ''}`).join('; '))
  } else if (id === 'sale.promo.order_gift') {
    parts.push(arr(p.tiers).map(obj).map((t) => `đơn từ ${money(t.minOrder)} tặng ${arr(t.gifts).map(obj).map((g) => qtySku(g.qty, g.sku)).join(' + ')}`).join('; '))
  } else if (id === 'sale.promo.combo' && arr(p.bundles).length) {
    // NT-BH-144: combo@2 — mỗi bộ một giá trọn bộ.
    const bs = arr(p.bundles).map(obj)
    parts.push(bs.slice(0, 3).map((b) => `${str(b.name) || str(b.code)}: ${money(b.price)}`).join('; ') + (bs.length > 3 ? `; … (${bs.length} bộ)` : ''))
  } else if (id === 'sale.promo.combo') {
    const items = arr(p.items).map(obj).map((i) => qtySku(i.qty, i.sku)).join(' + ')
    const how = num(p.comboPrice) !== null ? `giá combo ${money(p.comboPrice)}` : num(p.discountPct) !== null ? `giảm ${pct(p.discountPct)}` : `giảm ${money(p.discountAmount)}`
    parts.push(`${items}: ${how}`)
  } else if (id === 'sale.promo.cheapest_free') {
    parts.push(`Mua ${num(p.buyQty)} món bất kỳ trong ${arr(p.skus).length} mã, tặng món rẻ nhất`)
  }
  return parts.filter(Boolean).join(' · ')
}

// ── Tên + mô tả (BH18 "Thông tin chung") ────────────────────────────────────────────────────────────────────────────────
/** Lý do phát hành của bản "ngừng" (BH18 model.ts STOP_REASON) — không phải tên chương trình. */
export const STOP_REASON = 'Ngừng khuyến mại'

/** Một bản trong sổ đăng ký (GET /api/v1/policy-registry) — chỉ các trường màn dùng. */
export type RegistryVersion = { version: number; reason: string | null }
export type RegistryPolicy = { policyId: string; policyKey: string; versions: RegistryVersion[] }
export type PolicyName = { name: string; note: string }

/** "tên — mô tả" (BH18 reasonOf) → hai ô. Không có " — " thì cả chuỗi là tên. */
export function splitReason(r: string): PolicyName {
  const i = r.indexOf(' — ')
  return i < 0 ? { name: r.trim(), note: '' } : { name: r.slice(0, i).trim(), note: r.slice(i + 3).trim() }
}

/**
 * Tên + mô tả của từng bản (khoá `policyId@version`): lý do phát hành của bản đó; bản "ngừng" (lý do "Ngừng khuyến mại …") hoặc bản
 * không ghi lý do thì lấy của bản trước gần nhất có lý do.
 */
export function policyNames(items: readonly RegistryPolicy[]): Map<string, PolicyName> {
  const out = new Map<string, PolicyName>()
  for (const p of items) {
    let last: PolicyName | null = null
    for (const v of [...p.versions].sort((a, b) => a.version - b.version)) {
      const r = (v.reason ?? '').trim()
      if (r && !r.startsWith(STOP_REASON)) last = splitReason(r)
      if (last) out.set(`${p.policyId}@${v.version}`, last)
    }
  }
  return out
}

/**
 * Đang chạy tại ngày `at` (như "Đang chạy" của BH18): bản đã có hiệu lực, cửa sổ chiến dịch trong nội dung (validFrom / validTo) phủ
 * ngày đó. Bản "ngừng" của BH18 kết thúc chiến dịch hôm trước ngày ngừng (validTo) nên tự rơi ra.
 */
export function runningAt(p: CorePolicy, at: string): boolean {
  const params = obj(p.params)
  const from = str(params.validFrom)
  const to = str(params.validTo)
  if (p.effectiveFrom && p.effectiveFrom > at) return false
  if (p.effectiveTo && p.effectiveTo < at) return false
  if (from && from > at) return false
  if (to && to < at) return false
  return true
}

export type PolicyRow = {
  key: string
  policy: CorePolicy
  /** Tên chương trình (BH18); trống = kế toán chưa đặt tên. */
  name: string
  /** Mô tả (BH18). */
  note: string
  contract: string
  description: string
  /** Áp đồng thời được với chương trình khác (khuôn khuyến mại không bật "áp riêng"). */
  stackable: boolean
  dateLimited: boolean
  timeLimited: boolean
  weekdayLimited: boolean
  minOrder: number
  branchLimited: boolean
  validity: string
  scope: string
  conditions: string
  skus: string[]
  /** Nhãn loại ngắn trên thẻ (Giảm % / Giá đặc biệt / Mua X tặng Y…). */
  kind: string
  /** Ngày bắt đầu / kết thúc chiến dịch (YYYY-MM-DD; trống = không giới hạn). */
  from: string
  to: string
  /** "08:00–11:00" (trống = cả ngày). */
  timeText: string
  /** "T2, T4, CN" (trống = mọi ngày). */
  weekdayText: string
  /** Điều kiện về khách: hạng thành viên, tháng sinh nhật, cần mã giảm giá (trống = mọi khách). */
  customerText: string
}

/** Nhãn loại ngắn cho thẻ — suy từ khuôn luật + tham số (giảm % / giảm tiền / giá cố định). */
export function kindLabel(ruleContract: string, params: unknown): string {
  const p = obj(params)
  const id = ruleContract.split('@')[0]
  const off = (o: Obj) => (num(o.pct) !== null || num(o.discountPct) !== null ? 'Giảm %' : num(o.unitPrice) !== null || num(o.salePrice) !== null ? 'Giá đặc biệt' : 'Giảm tiền')
  switch (id) {
    case 'sale.program.gift':
    case 'sale.promo.buy_x_get_y':
      return 'Mua X tặng Y'
    case 'sale.program.discount':
      return off(p)
    case 'sale.promo.price_lines': {
      const kinds = new Set(arr(p.lines).map(obj).map((l) => off(arr(l.tiers).length ? obj(arr(l.tiers)[0]) : l)))
      return kinds.size === 1 ? [...kinds][0]! : 'Giá đặc biệt'
    }
    case 'sale.promo.tiered':
      return 'Mua nhiều giảm nhiều'
    case 'sale.promo.order_discount':
      return 'Giảm theo đơn'
    case 'sale.promo.order_gift':
      return 'Tặng quà theo đơn'
    case 'sale.promo.combo':
      return num(p.comboPrice) !== null || arr(p.bundles).length ? 'Combo giá cố định' : 'Combo'
    case 'sale.promo.pool_combo':
      return 'Combo bộ sản phẩm'
    case 'sale.promo.cheapest_free':
      return 'Tặng món rẻ nhất'
    case 'sale.promo.discount':
      return 'Giảm giá'
    default:
      return contractTitle(ruleContract)
  }
}

const DAY_MS = 86_400_000
const dayNum = (d: string) => Date.UTC(Number(d.slice(0, 4)), Number(d.slice(5, 7)) - 1, Number(d.slice(8, 10))) / DAY_MS

/** Ngưỡng nhãn "Sắp hết hạn" (còn ≤ 3 ngày). */
export const EXPIRING_DAYS = 3

/** Hạn trên thẻ: "đến 31/12 · còn 8 ngày" (tính từ ngày đang xem); hết trong hôm nay → "đến 23/12 · hết hôm nay"; không hạn → "Không thời hạn". */
export function expiryOf(to: string, at: string): { text: string; soon: boolean } {
  if (!/^\d{4}-\d{2}-\d{2}/.test(to)) return { text: 'Không thời hạn', soon: false }
  const left = Math.round(dayNum(to) - dayNum(at))
  const date = `${to.slice(8, 10)}/${to.slice(5, 7)}`
  return { text: `đến ${date} · ${left <= 0 ? 'hết hôm nay' : `còn ${left} ngày`}`, soon: left <= EXPIRING_DAYS }
}

/** Sản phẩm trên thẻ: tên (danh mục máy bán) + mã; không có trong danh mục thì tên trống (hiện mã). */
export type PolicyProduct = { sku: string; name: string }
export const policyProducts = (skus: readonly string[], nameOf?: ReadonlyMap<string, string>): PolicyProduct[] =>
  skus.map((sku) => ({ sku, name: nameOf?.get(sku) ?? '' }))

/** Một bản chính sách của Core → dòng bảng. */
export function policyRow(p: CorePolicy, names?: ReadonlyMap<string, PolicyName>): PolicyRow {
  const params = obj(p.params)
  const c = obj(params.conditions)
  const from = str(params.validFrom) || p.effectiveFrom || ''
  const to = str(params.validTo) || p.effectiveTo || ''
  const weekdays = arr(c.weekdays).map((d) => WEEKDAY[Number(d)] ?? '').filter(Boolean)
  const timeFrom = str(c.timeFrom)
  const timeTo = str(c.timeTo)
  const minOrder = num(c.minOrderAmount) ?? 0
  const branches = p.scope?.branchCodes ?? []
  const channels = p.scope?.channels ?? []
  const cond: string[] = []
  if (timeFrom || timeTo) cond.push(`giờ ${timeFrom || '00:00'}–${timeTo || '23:59'}`)
  if (weekdays.length) cond.push(`thứ ${weekdays.join(', ')}`)
  if (minOrder > 0) cond.push(`hoá đơn từ ${formatVnd(minOrder)}`)
  if (arr(c.couponCodes).length) cond.push(`cần mã giảm giá (${arr(c.couponCodes).length} mã)`)
  if (c.birthdayMonth === true) cond.push('tháng sinh nhật của khách')
  if (arr(c.memberLevels).length) cond.push(`hạng ${arr(c.memberLevels).map(str).join(', ')}`)
  const named = names?.get(`${p.policyId}@${p.version}`)
  const customer: string[] = []
  if (arr(c.memberLevels).length) customer.push(`Khách hạng ${arr(c.memberLevels).map(str).join(', ')}`)
  if (c.birthdayMonth === true) customer.push('Khách trong tháng sinh nhật')
  if (arr(c.couponCodes).length) customer.push('Khách có mã giảm giá')
  return {
    key: `${p.policyKey}@${p.version}`,
    policy: p,
    name: named?.name ?? '',
    note: named?.note ?? '',
    contract: contractTitle(p.ruleContract),
    description: p.problem ? `Không đọc được nội dung: ${p.problem}` : describePolicy(p.ruleContract, p.params),
    stackable: params.exclusive !== true,
    dateLimited: !!(from || to),
    timeLimited: !!(timeFrom || timeTo),
    weekdayLimited: weekdays.length > 0,
    minOrder,
    branchLimited: branches.length > 0,
    validity: from || to ? `${viDate(from) || '…'} – ${viDate(to) || 'không hạn'}` : 'Không hạn',
    scope: [branches.length ? `CN ${branches.join(', ')}` : 'Mọi chi nhánh', channels.length ? `kênh ${channels.join(', ')}` : ''].filter(Boolean).join(' · '),
    conditions: cond.join(' · '),
    skus: policySkus(p.params),
    kind: kindLabel(p.ruleContract, p.params),
    from,
    to,
    timeText: timeFrom || timeTo ? `${timeFrom || '00:00'}–${timeTo || '23:59'}` : '',
    weekdayText: weekdays.join(', '),
    customerText: customer.join(' · '),
  }
}

/** Tìm như ô tìm của trang cũ: mã, tên, mô tả, nội dung, điều kiện, SKU, tên sản phẩm (chốt 23/12), chi nhánh — bỏ dấu, không phân biệt hoa thường. */
export function searchPolicies(rows: readonly PolicyRow[], q: string, nameOf?: ReadonlyMap<string, string>): PolicyRow[] {
  const needle = foldVietnamese(q.trim())
  if (!needle) return [...rows]
  const names = (r: PolicyRow) => (nameOf ? r.skus.map((s) => nameOf.get(s) ?? '') : [])
  return rows.filter((r) =>
    foldVietnamese([r.policy.policyKey, r.name, r.note, r.kind, r.contract, r.description, r.conditions, r.scope, ...r.skus, ...names(r)].join(' ')).includes(needle),
  )
}

const tick = (b: boolean) => (b ? 'x' : '')

/** Bảng Excel (đúng các dòng đang lọc, cùng cột với bảng). */
export function policySheetRows(rows: readonly PolicyRow[]): (string | number)[][] {
  return [
    ['STT', 'Mã chính sách', 'Tên chương trình', 'Mô tả', 'Điều kiện', 'Áp dụng đồng thời', 'Theo ngày', 'Theo giờ', 'Theo thứ', 'Hoá đơn từ', 'Phạm vi', 'Hiệu lực', 'Bản'],
    ...rows.map((r, i) => [i + 1, r.policy.policyKey, r.name, r.note, r.conditions, tick(r.stackable), tick(r.dateLimited), tick(r.timeLimited), tick(r.weekdayLimited), r.minOrder, r.scope, r.validity, r.policy.version]),
  ]
}

// ── Hiển thị theo loại (góp ý 24/12) ────────────────────────────────────────────────────────────────────────────────────
// [2026-12-24 10:02 AM Võ Hoàng] Góp ý 24/12: bỏ câu một dòng dồn mã hàng ("100021001: giảm 10%; 100045001Z: giá 90.000; … (4 mã)"); mỗi
// loại chương trình một kiểu hiển thị — giảm giá: bảng Sản phẩm | Mức giảm; mua X tặng Y: từng combo "Mua 2 × A → Tặng 1 × B"; quà /
// giảm theo đơn: từng mức "Đơn từ 500.000 → …"; loại khác: câu tóm tắt + danh sách sản phẩm. Màn ghép tên sản phẩm từ danh mục (đóng góp)

/** Một món trong combo / quà (số lượng null = không ghi). */
export type ViewItem = { sku: string; qty: number | null; /** NT-BH-144: tên ĐVT của số lượng (vắng = đơn vị nhỏ nhất). */ unit?: string }
/** Một dòng bảng sản phẩm: mã + mức giảm ("−10%", "Giá 90.000", "Từ 3: −5% · Từ 6: −10%"; trống = chỉ liệt kê). */
export type ViewProduct = { sku: string; value: string }
/** Một combo mua tặng: mua các món (hoặc `buyAny` món bất kỳ trong các món) → tặng (chọn `choose` trong các món khi > 1) hoặc `reward` (giá combo…). */
export type ViewCombo = { buy: ViewItem[]; buyAny: number | null; get: ViewItem[]; choose: number; reward: string }
/** Một mức: "Đơn từ 500.000" → "giảm 10% (tối đa 100.000)" / quà. */
export type ViewStep = { when: string; then: string; gifts: ViewItem[] }
export type PolicyView = { headline: string; summary: string[]; products: ViewProduct[]; combos: ViewCombo[]; steps: ViewStep[] }

const MINUS = '−'
const vnd = (v: unknown) => formatVnd(num(v) ?? 0)
/** Mức giảm của một dòng / bậc: "−10%", "−5.000 / sp", "Giá 90.000". */
function offText(o: Obj): string {
  if (num(o.pct) !== null) return `${MINUS}${num(o.pct)}%`
  if (num(o.discountPct) !== null) return `${MINUS}${num(o.discountPct)}%`
  if (num(o.amountPerUnit) !== null) return `${MINUS}${vnd(o.amountPerUnit)} / sp`
  if (num(o.discountAmount) !== null) return `${MINUS}${vnd(o.discountAmount)} / sp`
  if (num(o.unitPrice) !== null) return `Giá ${vnd(o.unitPrice)}`
  if (num(o.salePrice) !== null) return `Giá ${vnd(o.salePrice)}`
  return ''
}
const item = (o: Obj, qty?: unknown): ViewItem => ({ sku: str(o.sku), qty: num(qty ?? o.qty) })
const items = (v: unknown) => arr(v).map(obj).map((o) => item(o)).filter((i) => i.sku)

function comboOf(c: Obj): ViewCombo {
  const b = obj(c.buy)
  const g = obj(c.get)
  const buyItems = items(b.items)
  const options = items(g.options)
  return {
    buy: buyItems.length ? buyItems : str(b.sku) ? [item(b)] : [],
    buyAny: buyItems.length && b.mode === 'any' ? num(b.qty) : !buyItems.length && !str(b.sku) ? num(b.qty) : null,
    get: options.length ? options : str(g.sku) ? [item(g)] : [],
    choose: options.length > 1 ? (num(g.choose) ?? 1) : 0,
    reward: '',
  }
}

/** Nội dung chương trình theo loại — dữ liệu cho thẻ + hộp chi tiết (màn tự ghép tên sản phẩm). */
export function policyView(ruleContract: string, params: unknown): PolicyView {
  const p = obj(params)
  const id = ruleContract.split('@')[0]
  const v: PolicyView = { headline: '', summary: [], products: [], combos: [], steps: [] }
  const maxGift = () => num(p.maxGiftQty) !== null && v.summary.push(`Tối đa ${num(p.maxGiftQty)} quà / đơn`)
  const listSkus = () => (v.products = arr(p.skus).map(str).filter(Boolean).map((sku) => ({ sku, value: '' })))
  if (id === 'sale.program.discount') {
    if (str(p.sku)) v.products = [{ sku: str(p.sku), value: offText(p) }]
    v.headline = `Giảm giá · ${v.products.length} sản phẩm`
  } else if (id === 'sale.promo.price_lines') {
    v.products = arr(p.lines)
      .map(obj)
      .filter((l) => str(l.sku))
      .map((l) => {
        const tiers = arr(l.tiers).map(obj)
        const unit = str(obj(l.unit).name)
        const how = tiers.length ? tiers.map((t) => `Từ ${num(t.min)}: ${offText(t)}`).join(' · ') : offText(l)
        return { sku: str(l.sku), value: unit ? `${how} (${unit})` : how }
      })
    v.headline = `${arr(p.lines).some((l) => arr(obj(l).tiers).length) ? 'Giảm theo số lượng' : 'Giảm giá'} · ${v.products.length} sản phẩm`
  } else if (id === 'sale.program.gift') {
    v.combos = [{ buy: str(p.sku) ? [item(p, p.buyQty ?? 1)] : [], buyAny: null, get: [{ sku: str(p.giftSku) || str(p.sku), qty: num(p.giftQty) ?? 1 }], choose: 0, reward: '' }]
    v.headline = 'Mua tặng · 1 combo'
    maxGift()
  } else if (id === 'sale.promo.buy_x_get_y') {
    const combos = arr(p.combos).map(obj)
    v.combos = (combos.length ? combos : [p]).map(comboOf).filter((c) => c.buy.length || c.get.length || c.buyAny !== null)
    v.headline = `Mua tặng · ${v.combos.length} combo`
    maxGift()
  } else if (id === 'sale.promo.combo' && arr(p.bundles).length) {
    // [2026-12-24 05:20 PM Võ Hoàng] NGHIEM-THU — NT-BH-144: Combo giá cố định — mỗi bộ một dòng "Mua … → <tên bộ>: Giá combo X" (đóng góp)
    v.combos = arr(p.bundles)
      .map(obj)
      .map((b) => ({
        buy: arr(b.items).map(obj).filter((i) => str(i.sku)).map((i) => ({ ...item(i), ...(str(obj(i.unit).name) ? { unit: str(obj(i.unit).name) } : {}) })),
        buyAny: null, get: [], choose: 0,
        reward: `${str(b.name) || str(b.code)}: Giá combo ${vnd(b.price)}${num(b.maxTimes) !== null ? ` (tối đa ${num(b.maxTimes)} bộ / đơn)` : ''}`,
      }))
    v.headline = `Combo giá cố định · ${v.combos.length} bộ`
  } else if (id === 'sale.promo.combo') {
    const reward = num(p.comboPrice) !== null ? `Giá combo ${vnd(p.comboPrice)}` : num(p.discountPct) !== null ? `Giảm ${num(p.discountPct)}%` : `Giảm ${vnd(p.discountAmount)}`
    v.combos = [{ buy: items(p.items), buyAny: null, get: [], choose: 0, reward }]
    v.headline = 'Combo'
  } else if (id === 'sale.promo.order_gift') {
    v.steps = arr(p.tiers).map(obj).map((t) => ({ when: `Đơn từ ${vnd(t.minOrder)}`, then: '', gifts: items(t.gifts) }))
    v.headline = `Quà theo đơn · ${v.steps.length} mức`
  } else if (id === 'sale.promo.order_discount') {
    v.steps = arr(p.tiers)
      .map(obj)
      .map((t) => ({
        when: `Đơn từ ${vnd(t.minOrder)}`,
        then: `giảm ${num(t.pct) !== null ? `${num(t.pct)}%` : vnd(t.amount)}${num(t.maxDiscount) !== null ? ` (tối đa ${vnd(t.maxDiscount)})` : ''}`,
        gifts: [],
      }))
    v.headline = `Giảm theo đơn · ${v.steps.length} mức`
    if (arr(obj(p.conditions).couponCodes).length) v.summary.push('Khách cần đưa mã giảm giá')
  } else if (id === 'sale.promo.tiered') {
    const byAmount = p.basis === 'amount'
    v.steps = arr(p.tiers).map(obj).map((t) => ({ when: byAmount ? `Mua từ ${vnd(t.min)}` : `Mua từ ${num(t.min)} sản phẩm`, then: offText(t).replace(/^Giá/, 'giá') || '', gifts: [] }))
    listSkus()
    v.headline = `Mua nhiều giảm nhiều · ${v.steps.length} mức`
  } else if (id === 'sale.promo.pool_combo') {
    listSkus()
    // NT-BH-143: @3 — mỗi mức một dòng; @2 giữ câu tóm tắt như cũ.
    const off = (t: Obj) => offText(t).replace(/^−/, 'giảm ').replace(' / sp', ' mỗi sản phẩm')
    const cts = arr(p.comboTiers).map(obj)
    const qts = arr(p.qtyTiers).map(obj)
    if (cts.length || ruleContract.endsWith('@3')) {
      if (p.only !== 'qty') for (const t of cts) v.steps.push({ when: `Mua đủ ${num(t.minDistinct)} mã khác nhau trong bộ`, then: off(t), gifts: [] })
      if (p.only !== 'combo') for (const t of qts) v.steps.push({ when: `${cts.length && p.only !== 'qty' ? 'Chưa đủ combo: ' : ''}mỗi mã từ ${num(t.min)}`, then: off(t), gifts: [] })
    } else v.summary.push(describePolicy(ruleContract, params))
    v.headline = `Combo bộ sản phẩm · ${v.products.length} sản phẩm`
  } else if (id === 'sale.promo.cheapest_free') {
    listSkus()
    v.summary.push(`Mua ${num(p.buyQty) ?? '…'} món bất kỳ trong các sản phẩm dưới, món rẻ nhất được tặng`)
    v.headline = `Tặng món rẻ nhất · ${v.products.length} sản phẩm`
  } else {
    const d = describePolicy(ruleContract, params)
    if (d) v.summary.push(d)
    const off = offText(p)
    v.products = policySkus(params).map((sku) => ({ sku, value: off }))
    v.headline = v.products.length ? `${kindLabel(ruleContract, params)} · ${v.products.length} sản phẩm` : kindLabel(ruleContract, params)
  }
  v.summary = v.summary.filter(Boolean)
  return v
}
