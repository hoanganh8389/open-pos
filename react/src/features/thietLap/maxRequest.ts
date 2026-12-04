// [2026-11-25 Võ Hoàng] Hàm thuần của 2 màn Đăng ký max trên phiếu MH17 kế toán: dòng soạn, kiểm, thân gửi, quyền nút, Excel (đóng góp)
// [2026-12-04 kiennt] NT-MH-049 — thêm Min đề nghị: trống = giữ min đang có, min không lớn hơn max; đổi min thì kế toán không duyệt tự động (đóng góp)
import type { MaxRequest, MaxRequestInput, MaxRequestItem, MaxRequestKind, MaxRequestStatus, MaxSuggestRow } from '@/api/maxRequests'
import type { SheetCell, SheetSpec } from '@/shared/excel'
import { fold, numberValue, qty } from './thietLap'

export const STATUS_LABEL: Record<MaxRequestStatus, string> = { draft: 'Nháp', submitted: 'Chờ duyệt', approved: 'Đã duyệt', cancelled: 'Đã huỷ' }
export const statusLabel = (s: string) => STATUS_LABEL[s as MaxRequestStatus] ?? s
export const KIND_LABEL: Record<MaxRequestKind, string> = { existing: 'Hàng có sẵn', new_item: 'Hàng mới' }

/** Ngày giờ ISO → "25/11/2026 09:00" (giờ máy). */
export function when(iso: string | null | undefined): string {
  if (!iso) return ''
  const d = new Date(iso)
  if (Number.isNaN(d.getTime())) return iso
  const p = (n: number) => String(n).padStart(2, '0')
  return `${p(d.getDate())}/${p(d.getMonth() + 1)}/${d.getFullYear()} ${p(d.getHours())}:${p(d.getMinutes())}`
}

/* ── Quyền nút trên máy bán (duyệt ở MH17 của kế toán, không ở đây) ───────────────────────────────────────────────────── */

/** Phiếu nháp do chính người này lập từ máy bán: được sửa, gửi duyệt, huỷ. Phiếu đã gửi / đã duyệt / đã huỷ: chỉ xem. */
export function isOwnDraft(r: Pick<MaxRequest, 'status' | 'source' | 'createdBy'>, userName: string | null | undefined): boolean {
  return r.status === 'draft' && r.source === 'pos' && (!userName || r.createdBy === userName)
}

/* ── Dòng soạn: hàng có sẵn ───────────────────────────────────────────────────────────────────────────────────────────── */

export type ExistingRow = {
  key: string
  sku: string
  name: string
  unit: string
  currentMax?: number
  suggestedMax?: number
  avgPerDay?: number
  windowDays?: number
  currentMin?: number
  /** Ô "Max đề nghị" người gõ (giữ cả chữ sai để báo). */
  raw: string
  /** Ô "Min đề nghị" người gõ — trống = giữ min đang có. */
  rawMin?: string
  note: string
}

export const rowFromSuggest = (s: MaxSuggestRow): ExistingRow => ({
  key: s.sku, sku: s.sku, name: s.name, unit: s.unit ?? '', currentMax: s.currentMax, ...(s.currentMin !== undefined ? { currentMin: s.currentMin } : {}), suggestedMax: s.suggestedMax, avgPerDay: s.avgPerDay, windowDays: s.windowDays, raw: '', note: '',
})

export const rowFromItem = (i: MaxRequestItem): ExistingRow => ({
  key: i.sku || i.key, sku: i.sku, name: i.name, unit: i.unit ?? '', currentMax: i.currentMax, suggestedMax: i.suggestedMax, avgPerDay: i.avgPerDay, windowDays: i.windowDays,
  raw: i.proposedMax === undefined ? '' : String(i.proposedMax), note: i.note ?? '',
  ...(i.currentMin !== undefined ? { currentMin: i.currentMin } : {}), ...(i.proposedMin !== undefined ? { rawMin: String(i.proposedMin) } : {}),
})

/** Gộp dòng mới vào bảng: mã đã có thì giữ dòng đang soạn (không mất số đã gõ), chỉ bổ sung số gợi ý còn thiếu. */
export function mergeRows(cur: ExistingRow[], add: ExistingRow[]): ExistingRow[] {
  const at = new Map(cur.map((r, i) => [r.sku, i]))
  const out = [...cur]
  for (const r of add) {
    const i = at.get(r.sku)
    if (i === undefined) {
      at.set(r.sku, out.length)
      out.push(r)
    } else {
      const c = out[i]!
      out[i] = { ...c, name: c.name || r.name, unit: c.unit || r.unit, currentMax: c.currentMax ?? r.currentMax, suggestedMax: c.suggestedMax ?? r.suggestedMax, avgPerDay: c.avgPerDay ?? r.avgPerDay, windowDays: c.windowDays ?? r.windowDays, raw: c.raw || r.raw, note: c.note || r.note,
        ...((c.currentMin ?? r.currentMin) !== undefined ? { currentMin: c.currentMin ?? r.currentMin } : {}), ...((c.rawMin || r.rawMin) ? { rawMin: c.rawMin || r.rawMin } : {}) }
    }
  }
  return out
}

/* ── Bảng xổ xuống khi tìm mã (như màn POS cũ) ───────────────────────────────────────────────────────────────────────── */

/** Số ngày đo mặc định khi mã chưa có trong gợi ý (POS cũ: 7). */
export const DEFAULT_WINDOW_DAYS = 7

/**
 * Dòng của bảng xổ xuống: thông tin tìm được (mã, tên, ĐVT) + gợi ý của shop (max hiện tại, bán / ngày, số ngày đo) + số đang gõ.
 * Mã không có trong gợi ý = chưa có max, chưa bán (max hiện tại 0, như POS cũ). Thứ tự như POS cũ: dòng đã gõ trước, rồi mã có bán
 * (bán / ngày nhiều trước), rồi mã chưa bán theo thứ tự tìm.
 */
export function dropdownRows(
  found: readonly { sku: string; name: string; unitName?: string | null }[],
  suggest: readonly MaxSuggestRow[] | undefined,
  typed: readonly ExistingRow[],
): ExistingRow[] {
  const bySku = new Map((suggest ?? []).map((s) => [s.sku, s]))
  const typedBy = new Map(typed.map((r) => [r.sku, r]))
  const window = suggest?.find((s) => s.windowDays)?.windowDays ?? DEFAULT_WINDOW_DAYS
  const seen = new Set<string>()
  const rows: { r: ExistingRow; i: number }[] = []
  found.forEach((p, i) => {
    if (!p.sku || seen.has(p.sku)) return
    seen.add(p.sku)
    const t = typedBy.get(p.sku)
    const s = bySku.get(p.sku)
    const base: ExistingRow = s ? rowFromSuggest(s) : { key: p.sku, sku: p.sku, name: p.name, unit: p.unitName ?? '', currentMax: 0, avgPerDay: 0, windowDays: window, raw: '', note: '' }
    rows.push({ r: t ? { ...base, ...t, name: t.name || base.name, currentMax: t.currentMax ?? base.currentMax, avgPerDay: t.avgPerDay ?? base.avgPerDay, windowDays: t.windowDays ?? base.windowDays } : base, i })
  })
  const rank = (x: ExistingRow) => (x.raw.trim() || x.note.trim() ? 0 : (x.avgPerDay ?? 0) > 0 ? 1 : 2)
  return rows.sort((a, b) => rank(a.r) - rank(b.r) || (rank(a.r) === 1 ? (b.r.avgPerDay ?? 0) - (a.r.avgPerDay ?? 0) : 0) || a.i - b.i).map((x) => x.r)
}

/** Gõ ở bảng xổ xuống: thêm / sửa dòng của phiếu; xoá trắng cả max lẫn ghi chú thì bỏ dòng (trừ dòng tải từ gợi ý của shop). */
export function upsertTyped(cur: ExistingRow[], row: ExistingRow, keepEmpty: boolean): ExistingRow[] {
  const empty = !row.raw.trim() && !row.note.trim() && !(row.rawMin ?? '').trim()
  const i = cur.findIndex((r) => r.sku === row.sku)
  if (i < 0) return empty ? cur : [...cur, row]
  if (empty && !keepEmpty) return cur.filter((_, j) => j !== i)
  return cur.map((r, j) => (j === i ? { ...r, raw: row.raw, note: row.note } : r))
}

export type RowHint = { text: string; tone: 'muted' | 'danger' | 'success'; send: boolean }

const same = (a: number, b: number | undefined) => b !== undefined && Math.abs(a - b) <= 0.0001
const change = (v: number, cur: number | undefined) => (cur === undefined ? `${qty(v)}` : `${qty(cur)} → ${qty(v)}`)

/** Gợi ý một dòng: trống → bỏ qua; sai → lỗi; bằng max / min hiện tại → bỏ qua; còn lại → sẽ gửi. Min trống = giữ min đang có. */
export function existingHint(r: ExistingRow): RowHint {
  const v = numberValue(r.raw)
  const m = numberValue(r.rawMin ?? '')
  if (v === null && m === null) return { text: '-', tone: 'muted', send: false }
  if (v === false || (v !== null && v < 0)) return { text: 'Max đề nghị không hợp lệ', tone: 'danger', send: false }
  if (m === false || (m !== null && m < 0)) return { text: 'Min đề nghị không hợp lệ', tone: 'danger', send: false }
  const max = v ?? r.currentMax ?? 0
  if (m !== null && max > 0 && m > max) return { text: `Min ${qty(m)} lớn hơn max ${qty(max)}`, tone: 'danger', send: false }
  const doiMax = v !== null && !same(v, r.currentMax)
  const doiMin = m !== null && !same(m, r.currentMin ?? 0)
  if (!doiMax && !doiMin) return { text: 'Không đổi, sẽ bỏ qua', tone: 'muted', send: false }
  if (!doiMin) return { text: r.currentMax === undefined ? `Sẽ đề nghị ${qty(v as number)}` : `Sẽ đề nghị: ${change(v as number, r.currentMax)}`, tone: 'success', send: true }
  return { text: `Sẽ đề nghị: ${doiMax ? `max ${change(v as number, r.currentMax)}, ` : ''}min ${change(m as number, r.currentMin ?? 0)}`, tone: 'success', send: true }
}

/** Thân phiếu hàng có sẵn + lỗi chặn gửi (câu tiếng Việt). Dòng trống / không đổi tự bỏ qua như trang cũ. */
export function existingPayload(rows: ExistingRow[], head: { branchCode: string; title: string; note: string }, submit: boolean): { body?: MaxRequestInput; errors: string[] } {
  const errors: string[] = []
  const items: MaxRequestItem[] = []
  for (const r of rows) {
    const h = existingHint(r)
    if (h.tone === 'danger') errors.push(`Mã ${r.sku}: ${h.text.toLowerCase()}.`)
    if (!h.send) continue
    items.push({
      key: r.sku, sku: r.sku, name: r.name, ...(r.unit ? { unit: r.unit } : {}),
      ...(r.suggestedMax !== undefined ? { suggestedMax: r.suggestedMax } : {}), ...(r.avgPerDay !== undefined ? { avgPerDay: r.avgPerDay } : {}),
      ...(r.windowDays !== undefined ? { windowDays: r.windowDays } : {}),
      // Chỉ gõ min: không gửi max — kế toán giữ max hiện tại.
      ...(r.raw.trim() ? { proposedMax: numberValue(r.raw) as number } : {}), ...(r.note.trim() ? { note: r.note.trim() } : {}),
      ...((r.rawMin ?? '').trim() ? { proposedMin: numberValue(r.rawMin!) as number } : {}),
    })
  }
  if (!errors.length && !items.length) errors.push('Chưa có dòng nào có Max / Min đề nghị khác hiện tại.')
  if (errors.length) return { errors }
  return { errors, body: { kind: 'existing', branchCode: head.branchCode, title: head.title.trim(), note: head.note.trim(), items, submit, source: 'pos' } }
}

/* ── Dòng soạn: hàng mới ──────────────────────────────────────────────────────────────────────────────────────────────── */

export type NewRow = {
  key: string
  name: string
  nccSku: string
  unit: string
  /** Quy cách (số đơn vị / thùng) người gõ. */
  pack: string
  /** Max của shop này người gõ. */
  raw: string
  /** Min của shop này người gõ — trống = giữ min đang có. */
  rawMin?: string
  note: string
  /** Dòng của phiếu đang sửa: giữ mã kế toán đã gắn, max của shop khác. */
  base?: MaxRequestItem
}

let seq = 0
export const newKey = () => `pos-${Date.now().toString(36)}-${(seq++).toString(36)}`
export const emptyNewRow = (): NewRow => ({ key: newKey(), name: '', nccSku: '', unit: '', pack: '', raw: '', note: '' })

export const newRowFromItem = (i: MaxRequestItem, shop: string): NewRow => ({
  key: i.key, name: i.name, nccSku: i.nccSku ?? '', unit: i.unit ?? '', pack: i.pack === undefined ? '' : String(i.pack),
  raw: i.maxByShop?.[shop] === undefined ? '' : String(i.maxByShop[shop]), note: i.note ?? '', base: i,
  ...(i.minByShop?.[shop] !== undefined ? { rawMin: String(i.minByShop[shop]) } : {}),
})

const blankNew = (r: NewRow) => !r.name.trim() && !r.nccSku.trim() && !r.unit.trim() && !r.pack.trim() && !r.raw.trim() && !r.note.trim() && !(r.rawMin ?? '').trim()

/** Lỗi của một dòng hàng mới (rỗng = hợp lệ). */
export function newRowErrors(r: NewRow): string[] {
  if (blankNew(r)) return []
  const e: string[] = []
  if (!r.name.trim()) e.push('thiếu tên hàng')
  const v = numberValue(r.raw)
  if (v === null) e.push('thiếu max của shop')
  else if (v === false || v < 0) e.push('max không hợp lệ')
  const m = numberValue(r.rawMin ?? '')
  if (m === false || (m !== null && m < 0)) e.push('min không hợp lệ')
  else if (m !== null && typeof v === 'number' && v > 0 && m > v) e.push('min lớn hơn max')
  const p = numberValue(r.pack)
  if (p === false || (p !== null && p <= 0)) e.push('quy cách phải là số > 0')
  return e
}

/**
 * Thân phiếu hàng mới gửi từ máy bán: `branchCode` = shop, kế toán tự chuyển phiếu lên chi nhánh cha (MH17, 25/11). Phiếu từ shop
 * chỉ mang max của chính shop (`maxByShop[shop]`) — kế toán từ chối max shop khác. Dòng trống bỏ qua; dòng đang sửa giữ mã kế toán đã gắn.
 */
export function newPayload(rows: NewRow[], head: { shop: string; title: string; note: string }, submit: boolean): { body?: MaxRequestInput; errors: string[] } {
  const errors: string[] = []
  const items: MaxRequestItem[] = []
  rows.forEach((r, i) => {
    if (blankNew(r)) return
    const e = newRowErrors(r)
    if (e.length) return void errors.push(`Dòng ${i + 1}${r.name.trim() ? ` (${r.name.trim()})` : ''}: ${e.join(', ')}.`)
    const max = numberValue(r.raw) as number
    const pack = numberValue(r.pack)
    items.push({
      ...(r.base ?? {}), key: r.key, sku: r.base?.sku ?? '', name: r.name.trim(),
      ...(r.unit.trim() ? { unit: r.unit.trim() } : {}), ...(typeof pack === 'number' ? { pack } : {}), ...(r.nccSku.trim() ? { nccSku: r.nccSku.trim() } : {}),
      maxByShop: { [head.shop]: max }, proposedMax: max, ...(r.note.trim() ? { note: r.note.trim() } : {}),
      minByShop: (r.rawMin ?? '').trim() ? { [head.shop]: numberValue(r.rawMin!) as number } : undefined,
    })
    if (!items[items.length - 1]!.minByShop) delete items[items.length - 1]!.minByShop
  })
  if (!errors.length && !items.length) errors.push('Phiếu phải có ít nhất một mặt hàng.')
  if (errors.length) return { errors }
  return { errors, body: { kind: 'new_item', branchCode: head.shop, title: head.title.trim(), note: head.note.trim(), items, submit, source: 'pos' } }
}

/** Phiếu hàng mới liên quan tới shop: có dòng mang max của shop. */
export const touchesShop = (r: MaxRequest, shop: string) => r.items.some((i) => i.maxByShop && shop in i.maxByShop)

/** Tìm phiếu theo mã, tiêu đề, ghi chú, mã / tên hàng (bỏ dấu). */
export function matchesRequest(r: MaxRequest, keyword: string): boolean {
  const k = fold(keyword)
  if (!k) return true
  return [r.code, r.title, r.note, r.createdBy, ...r.items.flatMap((i) => [i.sku, i.name, i.nccSku ?? ''])].some((x) => fold(x).includes(k))
}

/* ── Excel ────────────────────────────────────────────────────────────────────────────────────────────────────────────── */

const n = (v: unknown): SheetCell => {
  const x = numberValue(v)
  return x === null || x === false ? '' : x
}

export const MH17_LIST_HEADERS = ['Mã phiếu', 'Loại', 'Tiêu đề', 'Chi nhánh', 'Trạng thái', 'Số dòng', 'Người lập', 'Lập lúc', 'Cập nhật lúc', 'Người duyệt', 'Duyệt lúc']

export function mh17ListSheet(rows: readonly MaxRequest[]): SheetSpec {
  return {
    name: 'Phiếu đăng ký max',
    rows: [
      MH17_LIST_HEADERS,
      ...rows.map((r) => [r.code, KIND_LABEL[r.kind] ?? r.kind, r.title, `${r.branchCode}${r.branchName ? ` — ${r.branchName}` : ''}`, statusLabel(r.status), r.itemCount,
        r.createdBy, when(r.createdAt), when(r.updatedAt), r.approvedBy, when(r.approvedAt)]),
    ],
    widths: [16, 12, 32, 24, 12, 8, 20, 16, 16, 20, 16],
  }
}

export const EXISTING_DETAIL_HEADERS = ['Mã hàng', 'Tên hàng', 'ĐVT', 'Min hiện tại', 'Min đề nghị', 'Max hiện tại', 'Max gợi ý', 'Bán / ngày', 'Số ngày đo', 'Max đề nghị', 'Ghi chú', 'Đã ghi tồn max']
export const NEW_DETAIL_HEADERS = ['Tên hàng', 'Mã hàng NCC / barcode', 'ĐVT', 'Quy cách', 'Min shop', 'Max shop', 'Mã hàng (kế toán gắn)', 'Ghi chú', 'Đã ghi tồn max']

/** Chi tiết một phiếu: 2 dòng đầu phiếu, dòng 4 tiêu đề cột. Phiếu hàng mới: cột "Max shop" là max của `shop`. */
export function mh17DetailSheet(r: MaxRequest, shop: string): SheetSpec {
  const head: SheetCell[][] = [
    ['Mã phiếu', r.code, 'Chi nhánh', `${r.branchCode}${r.branchName ? ` — ${r.branchName}` : ''}`, 'Trạng thái', statusLabel(r.status)],
    ['Tiêu đề', r.title, 'Ghi chú', r.note, 'Người lập', r.createdBy],
    [],
  ]
  if (r.kind === 'existing') {
    return {
      name: 'Chi tiết',
      rows: [...head, EXISTING_DETAIL_HEADERS, ...r.items.map((i) => [i.sku, i.name, i.unit ?? '', n(i.currentMin), n(i.proposedMin), n(i.currentMax), n(i.suggestedMax), n(i.avgPerDay), n(i.windowDays), n(i.proposedMax), i.note ?? '', i.applied ? 'x' : ''])],
      widths: [16, 44, 8, 12, 12, 10, 10, 12, 12, 12, 30, 12],
    }
  }
  return {
    name: 'Chi tiết',
    rows: [...head, NEW_DETAIL_HEADERS, ...r.items.map((i) => [i.name, i.nccSku ?? '', i.unit ?? '', n(i.pack), n(i.minByShop?.[shop]), n(i.maxByShop?.[shop]), i.sku, i.note ?? '', i.applied ? 'x' : ''])],
    widths: [44, 20, 8, 10, 10, 10, 18, 30, 12],
  }
}

/* ── Mẫu + đọc file nhập ──────────────────────────────────────────────────────────────────────────────────────────────── */

export const EXISTING_TEMPLATE_HEADERS = ['Mã hàng *', 'Tên hàng', 'Min đề nghị', 'Max đề nghị *', 'Ghi chú']
export const NEW_TEMPLATE_HEADERS = ['Tên hàng *', 'Mã hàng NCC / barcode', 'ĐVT', 'Quy cách', 'Min shop', 'Max shop *', 'Ghi chú']

export const existingTemplate = (): SheetSpec[] => [
  { name: 'Dang ky max', rows: [EXISTING_TEMPLATE_HEADERS, ['100021001', 'Biomil Plus 1 400g (chỉ để đọc, không bắt buộc)', 5, 45, 'Tết']], widths: [16, 44, 14, 14, 30] },
]
export const newTemplate = (): SheetSpec[] => [
  { name: 'Hang moi', rows: [NEW_TEMPLATE_HEADERS, ['Sữa demo A 400g', '8930000000012', 'Hộp', 24, 3, 12, 'Hàng mới về'], ['Sữa demo B 800g', '', 'Hộp', '', '', 6, '']], widths: [40, 20, 8, 10, 10, 10, 30] },
]

export type ImportRow = { row_number: number; cells: string[]; errors: string[] }
export type ImportResult = { headers: string[]; rows: ImportRow[]; error?: string }

const head = (v: unknown) => fold(v).replace(/\s*\*$/, '').trim()

function findCols<K extends string>(m: unknown[][], spec: Record<K, readonly string[]>, required: K[]) {
  for (let r = 0; r < Math.min(m.length, 20); r++) {
    const cols: Partial<Record<K, number>> = {}
    ;(m[r] ?? []).forEach((v, c) => {
      const h = head(v)
      for (const k of Object.keys(spec) as K[]) if (cols[k] === undefined && spec[k].includes(h)) cols[k] = c
    })
    if (required.every((k) => cols[k] !== undefined)) return { row: r, cols }
  }
  return null
}

function readRows<K extends string>(m: unknown[][], spec: Record<K, readonly string[]>, required: K[], label: Partial<Record<K, string>>) {
  const found = findCols(m, spec, required)
  if (!found) return { error: `Thiếu cột bắt buộc: ${required.map((k) => `"${label[k]}"`).join(', ')}. Dùng file mẫu để nhập cho đúng.` }
  const keys = Object.keys(spec) as K[]
  const out: { row_number: number; v: Record<K, string> }[] = []
  for (let i = found.row + 1; i < m.length; i++) {
    const row = m[i] ?? []
    const v = Object.fromEntries(keys.map((k) => [k, found.cols[k] === undefined ? '' : String(row[found.cols[k]!] ?? '').trim()])) as Record<K, string>
    if (keys.every((k) => !v[k])) continue
    out.push({ row_number: i + 1, v })
  }
  return { rows: out }
}

const EX_COLS = { sku: ['ma hang', 'ma sku', 'sku'], name: ['ten hang', 'ten'], max: ['max de nghi', 'max moi', 'max'], note: ['ghi chu'], min: ['min de nghi', 'min moi', 'min'] } as const

/** Đọc file hàng có sẵn: cột "Mã hàng" + "Max đề nghị" bắt buộc ("Min đề nghị" tuỳ chọn, trống = giữ min); mã trùng / số sai báo lỗi dòng. */
export function parseExistingSheet(m: unknown[][]): ImportResult {
  const headers = ['Mã hàng', 'Tên hàng', 'Min đề nghị', 'Max đề nghị', 'Ghi chú']
  const res = readRows<keyof typeof EX_COLS>(m, EX_COLS, ['sku', 'max'], { sku: 'Mã hàng', max: 'Max đề nghị' })
  if ('error' in res) return { headers, rows: [], error: res.error }
  const seen = new Set<string>()
  const rows = res.rows.map(({ row_number, v }) => {
    const errors: string[] = []
    if (!v.sku) errors.push('Thiếu mã hàng')
    else if (seen.has(v.sku)) errors.push(`Mã ${v.sku} trùng dòng trên`)
    seen.add(v.sku)
    const x = numberValue(v.max)
    const mn = numberValue(v.min)
    if (x === null && mn === null) errors.push('Thiếu max đề nghị')
    else if (x === false || (x !== null && x < 0)) errors.push('Max đề nghị không hợp lệ')
    if (mn === false || (mn !== null && mn < 0)) errors.push('Min đề nghị không hợp lệ')
    else if (mn !== null && typeof x === 'number' && x > 0 && mn > x) errors.push('Min đề nghị lớn hơn max')
    return { row_number, cells: [v.sku, v.name, v.min, v.max, v.note], errors }
  })
  return rows.length ? { headers, rows } : { headers, rows, error: 'File không có dòng nào.' }
}

const NW_COLS = {
  name: ['ten hang', 'ten san pham', 'ten'], ncc: ['ma hang ncc / barcode', 'ma hang ncc', 'barcode ncc', 'barcode'], unit: ['dvt', 'don vi tinh'],
  pack: ['quy cach'], max: ['max shop', 'max'], note: ['ghi chu'], min: ['min shop', 'min'],
} as const

/** Đọc file hàng mới: cột "Tên hàng" + "Max shop" bắt buộc. */
export function parseNewSheet(m: unknown[][]): ImportResult {
  const headers = ['Tên hàng', 'Mã NCC / barcode', 'ĐVT', 'Quy cách', 'Min shop', 'Max shop', 'Ghi chú']
  const res = readRows<keyof typeof NW_COLS>(m, NW_COLS, ['name', 'max'], { name: 'Tên hàng', max: 'Max shop' })
  if ('error' in res) return { headers, rows: [], error: res.error }
  const rows = res.rows.map(({ row_number, v }) => {
    const cells = [v.name, v.ncc, v.unit, v.pack, v.min, v.max, v.note]
    const r: NewRow = { key: '', name: v.name, nccSku: v.ncc, unit: v.unit, pack: v.pack, raw: v.max, rawMin: v.min, note: v.note }
    return { row_number, cells, errors: newRowErrors(r).map((e) => e[0]!.toUpperCase() + e.slice(1)) }
  })
  return rows.length ? { headers, rows } : { headers, rows, error: 'File không có dòng nào.' }
}

/** Dòng file đã kiểm → dòng soạn. */
export const existingRowsFromImport = (rows: ImportRow[]): ExistingRow[] =>
  rows.map((r) => ({ key: r.cells[0]!, sku: r.cells[0]!, name: r.cells[1]!, unit: '', raw: r.cells[3]!, note: r.cells[4]!, ...(r.cells[2] ? { rawMin: r.cells[2] } : {}) }))
export const newRowsFromImport = (rows: ImportRow[]): NewRow[] =>
  rows.map((r) => ({ key: newKey(), name: r.cells[0]!, nccSku: r.cells[1]!, unit: r.cells[2]!, pack: r.cells[3]!, raw: r.cells[5]!, note: r.cells[6]!, ...(r.cells[4] ? { rawMin: r.cells[4] } : {}) }))
