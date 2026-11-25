// [2026-11-25 Võ Hoàng] Màn Chính sách bán hàng đọc Core kế toán: bản chính sách → dòng bảng (đóng góp)
import { foldVietnamese, formatVnd } from '@tgs/pos-core'
import type { CorePolicy } from '@/api/types'

// Trang cũ (pos-selling-policies.php) đọc bảng chính sách của website; nay chương trình bán do Core kế toán phát hành (BH12 / khuyến
// mại, PHASE-031) nên màn React đọc GET /api/v1/policies (bản đang hiệu lực, chi nhánh của máy, kênh pos, miền sale). Giữ các cột có
// ý nghĩa của trang cũ, suy từ tham số của khuôn luật: áp đồng thời (không "áp riêng"), theo ngày, theo giờ, theo thứ, hoá đơn từ,
// giới hạn chi nhánh. Cột "Huỷ / dừng" bỏ: Core chỉ trả bản đang hiệu lực.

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

/** Mã hàng nêu trong tham số (sku, skus, items, buy / get, quà theo bậc). */
export function policySkus(params: unknown): string[] {
  const p = obj(params)
  const out: string[] = []
  const add = (v: unknown) => {
    const s = str(v).trim()
    if (s && !out.includes(s)) out.push(s)
  }
  add(p.sku)
  add(p.giftSku)
  for (const s of arr(p.skus)) add(s)
  for (const i of arr(p.items)) add(obj(i).sku)
  add(obj(p.buy).sku)
  add(obj(p.get).sku)
  for (const t of arr(p.tiers)) for (const g of arr(obj(t).gifts)) add(obj(g).sku)
  return out
}

/** Câu tả ngắn nội dung chương trình (giảm / tặng gì) theo tham số khuôn luật. */
export function describePolicy(ruleContract: string, params: unknown): string {
  if (params === null || params === undefined) return ''
  const p = obj(params)
  const id = ruleContract.split('@')[0]
  const pct = (v: unknown) => `${num(v)}%`
  const money = (v: unknown) => formatVnd(num(v) ?? 0)
  const parts: string[] = []
  if (id === 'sale.program.gift') {
    parts.push(`Mua ${num(p.buyQty) ?? 1} ${str(p.sku)} tặng ${num(p.giftQty)} ${str(p.giftSku) || str(p.sku)}`)
    if (num(p.maxGiftQty) !== null) parts.push(`tối đa ${num(p.maxGiftQty)} quà / phiếu`)
  } else if (id === 'sale.program.discount') {
    const how = num(p.discountPct) !== null ? `giảm ${pct(p.discountPct)}` : num(p.discountAmount) !== null ? `giảm ${money(p.discountAmount)} / đơn vị` : `giá chương trình ${money(p.salePrice)}`
    parts.push(`${str(p.sku)}: ${how}`)
  } else if (id === 'sale.promo.buy_x_get_y') {
    const b = obj(p.buy)
    const g = obj(p.get)
    parts.push(`Mua ${num(b.qty)} ${str(b.sku)} tặng ${num(g.qty)} ${str(g.sku)}`)
  } else if (id === 'sale.promo.tiered') {
    const tiers = arr(p.tiers).map(obj)
    parts.push(`${tiers.length} bậc theo ${p.basis === 'amount' ? 'tiền' : 'số lượng'}: ` + tiers.map((t) => `từ ${num(t.min)} → ${num(t.pct) !== null ? pct(t.pct) : num(t.amountPerUnit) !== null ? `−${money(t.amountPerUnit)}/đv` : `giá ${money(t.unitPrice)}`}`).join('; '))
  } else if (id === 'sale.promo.order_discount') {
    parts.push(arr(p.tiers).map(obj).map((t) => `đơn từ ${money(t.minOrder)} giảm ${num(t.pct) !== null ? pct(t.pct) : money(t.amount)}${num(t.maxDiscount) !== null ? ` (tối đa ${money(t.maxDiscount)})` : ''}`).join('; '))
  } else if (id === 'sale.promo.order_gift') {
    parts.push(arr(p.tiers).map(obj).map((t) => `đơn từ ${money(t.minOrder)} tặng ${arr(t.gifts).map(obj).map((g) => `${num(g.qty)} ${str(g.sku)}`).join(' + ')}`).join('; '))
  } else if (id === 'sale.promo.combo') {
    const items = arr(p.items).map(obj).map((i) => `${num(i.qty)} ${str(i.sku)}`).join(' + ')
    const how = num(p.comboPrice) !== null ? `giá combo ${money(p.comboPrice)}` : num(p.discountPct) !== null ? `giảm ${pct(p.discountPct)}` : `giảm ${money(p.discountAmount)}`
    parts.push(`${items}: ${how}`)
  } else if (id === 'sale.promo.cheapest_free') {
    parts.push(`Mua ${num(p.buyQty)} món bất kỳ trong ${arr(p.skus).length} mã, tặng món rẻ nhất`)
  }
  return parts.filter(Boolean).join(' · ')
}

export type PolicyRow = {
  key: string
  policy: CorePolicy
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
}

/** Một bản chính sách của Core → dòng bảng. */
export function policyRow(p: CorePolicy): PolicyRow {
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
  return {
    key: `${p.policyKey}@${p.version}`,
    policy: p,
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
  }
}

/** Tìm như ô tìm của trang cũ: mã, tên khuôn, nội dung, điều kiện, SKU, chi nhánh — bỏ dấu, không phân biệt hoa thường. */
export function searchPolicies(rows: readonly PolicyRow[], q: string): PolicyRow[] {
  const needle = foldVietnamese(q.trim())
  if (!needle) return [...rows]
  return rows.filter((r) => foldVietnamese([r.policy.policyKey, r.contract, r.policy.ruleContract, r.description, r.conditions, r.scope, ...r.skus].join(' ')).includes(needle))
}

const tick = (b: boolean) => (b ? 'x' : '')

/** Bảng Excel (đúng các dòng đang lọc). */
export function policySheetRows(rows: readonly PolicyRow[]): (string | number)[][] {
  return [
    ['STT', 'Mã chính sách', 'Bản', 'Khuôn luật', 'Nội dung', 'Điều kiện', 'Áp dụng đồng thời', 'Theo ngày', 'Theo giờ', 'Theo thứ', 'Hoá đơn từ', 'Phạm vi', 'Hiệu lực'],
    ...rows.map((r, i) => [i + 1, r.policy.policyKey, r.policy.version, r.contract, r.description, r.conditions, tick(r.stackable), tick(r.dateLimited), tick(r.timeLimited), tick(r.weekdayLimited), r.minOrder, r.scope, r.validity]),
  ]
}
