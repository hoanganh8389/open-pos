// [2026-11-25 Võ Hoàng] Hàm thuần của form tạo / sửa đề nghị chuyển kho: chọn hàng, giới hạn theo tồn, kiểm trước khi lưu, nhập Excel (đóng góp)
import { ROUTER_BASENAME } from '@/infrastructure/posBoot'
import type { RequestBranch, RequestInput, RequestLine, RequestProduct } from '@/api/deNghi'
import type { TransferRequestDetail } from '@/api/khoChuyen'
import { requestFormPath } from './khoChuyen'
import { pageTabs } from '@/features/sale/legacy/pageTabs'
import { lineUnits, unitPrice, unitRatio, type LineUnit } from '@/shared/ui/lineUnits'

// Giữ đúng hành vi trang cũ templates/front/pos-transfer-request.php (poaPickProduct, poaValidateQty, poaCollectItems, poaSubmit,
// poaReadImportSheet, poaImportRowsToGrid). Máy chủ (AJAX tgs_pos_poa_*) vẫn kiểm lại mọi thứ, kể cả tồn.

// ── Mở form trong tab ───────────────────────────────────────────────────────────────────────────────────────────────────
// [2026-11-25 Võ Hoàng] Mỗi phiếu một tab: tab "react:transfer-request-form:<po_id | new>", tham số của tab là phiếu cần sửa
// (PageTabContext). Mỗi tab giữ phần đang soạn của riêng nó khi chuyển tab. Ngoài máy bán: lấy ?edit_po_id= trên URL.

export const FORM_ROUTE = 'transfer-request-form' as const

const inTabHost = () => typeof document !== 'undefined' && !!document.getElementById('pos-page-tab-host')

export function editIdFromUrl(): number {
  if (typeof location === 'undefined') return 0
  const n = Number(new URLSearchParams(location.search).get('edit_po_id'))
  return Number.isFinite(n) && n > 0 ? Math.floor(n) : 0
}

/** Phiếu cần sửa theo tham số tab ('new' / trống = phiếu mới). */
export function editIdFromParam(param: string | undefined): number {
  const n = Number(param)
  return param && param !== 'new' && Number.isFinite(n) && n > 0 ? Math.floor(n) : 0
}

/** Nhãn tab: "Phiếu mới" / "Sửa phiếu <mã>". */
export const formTabLabel = (editId: number, code?: string | null) => (editId > 0 ? `Sửa phiếu ${code || `#${editId}`}` : 'Phiếu mới')

/**
 * Mở form tạo / sửa: trong máy bán thì mở (hoặc chuyển sang) tab của đúng phiếu đó; ngoài máy bán thì chuyển trang
 * /pos/transfer-request-form?edit_po_id=…. Trả false khi không ở trong máy bán (người gọi tự chuyển trang).
 */
export function openFormTab(editId: number, code?: string | null): boolean {
  if (!inTabHost()) return false
  return pageTabs.open(formTabLabel(editId, code), { route: FORM_ROUTE, param: editId > 0 ? String(editId) : 'new' })
}

/** [2026-12-02 Võ Hoàng] (chuyển từ màn Đề nghị chuyển kho cũ sang đây — màn Chuyển kho gộp và chi tiết đề nghị cùng dùng) */
/**
 * Mở form tạo / sửa phiếu: trong máy bán thì mỗi phiếu một tab ("Phiếu mới" / "Sửa phiếu <mã>", mở lại thì chuyển sang tab đã
 * có — phần đang soạn còn nguyên), ngoài máy bán thì chuyển trang /pos/transfer-request-form?edit_po_id=….
 */
export function openRequestForm(editId?: number | string, code?: string | null) {
  if (openFormTab(Number(editId) || 0, code)) return
  window.location.assign(requestFormPath(ROUTER_BASENAME, editId))
}

/** Nút "Danh sách phiếu": trong máy bán chỉ chuyển sang tab danh sách (form vẫn giữ); ngoài máy bán thì chuyển trang. */
export function openList() {
  if (inTabHost()) {
    // [2026-12-02 Võ Hoàng] danh sách là màn "Phiếu chuyển kho" (gộp) — cùng tên với mục menu (đóng góp)
    pageTabs.open('Phiếu chuyển kho', { route: 'internal-transfers' })
    return
  }
  window.location.assign(`${ROUTER_BASENAME.replace(/\/$/, '')}/internal-transfers/`)
}

/** Lưu xong: trong máy bán thì đóng ĐÚNG tab form này rồi mở (hoặc chuyển sang, đã làm mới) tab danh sách. */
export function backToList(tabId?: string) {
  if (inTabHost() && tabId) {
    pageTabs.setDirty(tabId, false)
    pageTabs.close(tabId)
  }
  openList()
}

// ── Dòng hàng ───────────────────────────────────────────────────────────────────────────────────────────────────────────
// [2026-12-03 Võ Hoàng] Chọn ĐVT như bảng bán (chốt 03/12): dòng giữ danh sách ĐVT + ĐVT đang chọn; SL nhập theo ĐVT đó; tồn, đơn giá
// lưu theo đơn vị nhỏ nhất. Gửi máy chủ vẫn theo đơn vị nhỏ nhất (SL × tỉ lệ) — đề nghị KHO04 / sổ website không đổi khuôn (đóng góp)
export type FormLine = {
  key: number
  sku: string
  name: string
  /** ĐVT đang chọn. */
  unit: string
  /** 1 ĐVT đang chọn = ratio × đơn vị nhỏ nhất. */
  ratio: number
  /** Đơn vị nhỏ nhất (gửi máy chủ). */
  baseUnit: string
  /** Các ĐVT chọn được (đơn vị nhỏ nhất đứng đầu). */
  units: LineUnit[]
  /** Đơn giá theo đơn vị nhỏ nhất. */
  unit_price: number
  /** Tồn hiện tại theo đơn vị nhỏ nhất (giới hạn số lượng). */
  stock: number
  /** Chuỗi ô nhập theo ĐVT đang chọn ('' = chưa nhập). */
  quantity: string
  note: string
  lot_no: string
  exp_date: string
}

let lineSeq = 0
export const stockOf = (p: { qty?: unknown }) => Math.max(0, Number(p.qty ?? 0) || 0)

export function newLine(p: Partial<RequestProduct> & { quantity?: number | string; note?: string; lot_no?: string; exp_date?: string; stock?: number }): FormLine {
  const baseUnit = String(p.unit ?? '')
  const units = lineUnits(baseUnit, p.units)
  return {
    key: ++lineSeq,
    sku: String(p.sku ?? ''),
    name: String(p.name ?? ''),
    unit: units[0]!.unit,
    ratio: 1,
    baseUnit: units[0]!.unit,
    units,
    unit_price: Number(p.unit_price ?? 0) || 0,
    stock: p.stock ?? stockOf(p),
    quantity: p.quantity == null ? '' : String(p.quantity),
    note: p.note ?? '',
    lot_no: p.lot_no ?? '',
    exp_date: p.exp_date ?? '',
  }
}

export const qtyOf = (l: Pick<FormLine, 'quantity'>) => Number(l.quantity || 0) || 0
/** Số lượng theo đơn vị nhỏ nhất (SL × tỉ lệ ĐVT đang chọn). */
export const baseQtyOf = (l: Pick<FormLine, 'quantity' | 'ratio'>) => qtyOf(l) * (l.ratio || 1)
/** Đơn giá 1 ĐVT đang chọn (giá khai của ĐVT, thiếu thì giá đơn vị nhỏ nhất × tỉ lệ). */
export const linePrice = (l: Pick<FormLine, 'units' | 'unit' | 'unit_price'>) => unitPrice(l.units.find((u) => u.unit === l.unit), l.unit_price)

/** Số lượng tối đa của một dòng (theo ĐVT đang chọn) = (tồn − tổng các dòng khác cùng mã) / tỉ lệ, làm tròn xuống (trang cũ poaValidateQty). */
export function maxQty(lines: readonly FormLine[], line: FormLine): number {
  const others = lines.filter((l) => l.key !== line.key && l.sku.trim() === line.sku.trim()).reduce((s, l) => s + baseQtyOf(l), 0)
  return Math.max(0, Math.floor((line.stock - others) / (line.ratio || 1)))
}

/** Đổi ĐVT của dòng: giữ số đã gõ, kéo về mức tối đa theo ĐVT mới nếu vượt tồn. */
export function setUnit(lines: readonly FormLine[], key: number, unit: string): FormLine[] {
  const next = lines.map((l) => (l.key === key ? { ...l, unit, ratio: unitRatio(l.units, unit) } : l))
  const line = next.find((l) => l.key === key)
  return line ? setQty(next, key, line.quantity) : next
}

/** Gõ số lượng: vượt mức tối đa thì kéo về mức tối đa (như trang cũ), không thì giữ nguyên chữ đã gõ. */
export function setQty(lines: readonly FormLine[], key: number, value: string): FormLine[] {
  return lines.map((l) => {
    if (l.key !== key) return l
    const max = maxQty(lines, l)
    const v = Math.max(0, Number(value || 0) || 0)
    return { ...l, quantity: v > max ? String(max) : value }
  })
}

export const isExactCode = (row: Pick<RequestProduct, 'sku' | 'barcode_main'>, keyword: string) => {
  const q = keyword.trim().toUpperCase()
  return !!q && [row.sku, row.barcode_main].some((c) => String(c ?? '').trim().toUpperCase() === q)
}

/** Kết quả tìm hàng xếp tồn giảm dần (như trang cũ). */
export const sortByStock = (rows: readonly RequestProduct[]) => [...rows].sort((a, b) => stockOf(b) - stockOf(a))

/**
 * Chọn một hàng (bấm kết quả / quét mã khớp duy nhất): hết tồn → báo lỗi; tổng các dòng cùng mã đã bằng tồn → báo lỗi; đã có
 * dòng cùng mã và KHÔNG cho trùng mã → cộng 1 vào dòng đầu; còn lại thêm dòng mới SL 1.
 */
export function pickProduct(lines: readonly FormLine[], row: RequestProduct, allowDuplicate: boolean): { lines: FormLine[]; focus?: number } | { error: string } | null {
  const sku = String(row.sku ?? '').trim()
  const stock = stockOf(row)
  if (!sku) return null
  if (stock <= 0) return { error: 'Sản phẩm này hiện đã hết tồn, không thể điều chuyển.' }
  const same = lines.filter((l) => l.sku.trim() === sku)
  const used = same.reduce((s, l) => s + baseQtyOf(l), 0)
  // Cộng vào dòng đã có thì thêm 1 ĐVT của dòng đó; dòng mới thêm 1 đơn vị nhỏ nhất.
  const step = same.length && !allowDuplicate ? same[0]!.ratio || 1 : 1
  if (used + step > stock) return { error: 'Tổng số lượng của các dòng cùng mã hàng đã đạt mức tồn hiện tại.' }
  if (same.length && !allowDuplicate) {
    const first = same[0]!
    const updated = { ...first, name: String(row.name ?? ''), unit_price: Number(row.unit_price ?? 0) || 0, stock, quantity: String(qtyOf(first) + 1) }
    const next = lines.map((l) => (l.key === first.key ? updated : l))
    return { lines: setQty(next, first.key, updated.quantity), focus: first.key }
  }
  return { lines: [...lines, newLine({ ...row, sku, quantity: 1 })] }
}

/** Dòng gửi máy chủ: có mã và SL > 0 (trang cũ poaCollectItems). */
export function collectItems(lines: readonly FormLine[]): RequestLine[] {
  return lines
    .filter((l) => l.sku.trim() && qtyOf(l) > 0)
    .map((l) => ({
      sku: l.sku.trim(),
      name: l.name.trim(),
      unit: l.baseUnit.trim(),
      unit_price: l.unit_price,
      amount: baseQtyOf(l) * l.unit_price,
      quantity: baseQtyOf(l),
      note: l.note.trim(),
      lot_no: l.lot_no.trim(),
      exp_date: l.exp_date.trim(),
    }))
}

// ── Chi nhánh nhận ──────────────────────────────────────────────────────────────────────────────────────────────────────
// [2026-11-26 Võ Hoàng] Ô "Gửi tới chi nhánh" là hộp chọn có tìm (gõ lọc theo tên / mã, không phân biệt dấu). Danh sách do máy chủ
// trả: shop POS React = các chi nhánh cùng cha với shop + chi nhánh cha (cơ cấu kế toán MH15); còn lại = danh mục chi nhánh website.
export const branchLabel = (b: RequestBranch) => b.code + (b.name ? ` - ${b.name}` : '')

/** Chữ thường, bỏ dấu (đ → d) để lọc. */
export const fold = (v: unknown) => String(v ?? '').normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/đ/gi, 'd').toLowerCase().trim()

/** Khớp chữ đã gõ với một chi nhánh: đúng nhãn "mã - tên", hoặc đúng mã (không phân biệt hoa thường). */
export function resolveBranch(branches: readonly RequestBranch[], raw: string): RequestBranch | null {
  const t = raw.trim()
  if (!t) return null
  const byLabel = branches.find((b) => branchLabel(b) === t)
  if (byLabel) return byLabel
  const byCode = branches.filter((b) => b.code.trim().toUpperCase() === t.toUpperCase())
  return byCode.length === 1 ? byCode[0]! : null
}

/** Lọc danh sách theo chữ gõ (mỗi từ phải có trong tên hoặc mã); trống = cả danh sách. */
export function filterBranches(branches: readonly RequestBranch[], text: string): RequestBranch[] {
  const words = fold(text).split(/\s+/).filter(Boolean)
  if (!words.length) return [...branches]
  return branches.filter((b) => {
    const hay = fold(`${b.code} ${b.name}`)
    return words.every((w) => hay.includes(w))
  })
}

// ── Lưu ─────────────────────────────────────────────────────────────────────────────────────────────────────────────────
export type FormHeader = {
  branchText: string
  branch: RequestBranch | null
  khCode: string
  khName: string
  reason: string
  note: string
}

/** Câu chặn trước khi gửi (đúng thứ tự + câu của trang cũ poaSubmit); null = gửi được. */
export function submitProblem(h: FormHeader, lines: readonly FormLine[]): string | null {
  if (lines.some((l) => qtyOf(l) > maxQty(lines, l))) return 'Số lượng điều chuyển không được vượt quá tồn hiện tại.'
  if (h.branchText.trim() && !h.branch) return 'Chi nhánh không hợp lệ — chọn lại từ gợi ý.'
  if (!h.branch?.srid) return 'Vui lòng chọn chi nhánh nhận.'
  // [2026-11-26 Võ Hoàng] Khách hàng không bắt buộc (chốt 26/11).
  if (!collectItems(lines).length) return 'Vui lòng thêm ít nhất 1 sản phẩm hợp lệ.'
  return null
}

export function requestInput(h: FormHeader, lines: readonly FormLine[]): RequestInput {
  return {
    htsoft_srid_to: h.branch?.srid ?? '',
    htsoft_branch_to_code: h.branch?.code ?? '',
    htsoft_branch_to_name: h.branch?.name ?? '',
    // Website của chi nhánh nhận (0 = chi nhánh không phải website): shop nhận thấy phiếu trong danh sách của mình.
    receive_blog_id: Number(h.branch?.blog_id ?? 0) || 0,
    htsoft_kh_code: h.khCode.trim(),
    htsoft_kh_name: h.khName.trim(),
    htsoft_reason_code: h.reason.trim() || 'XCKho',
    note: h.note.trim(),
    items: collectItems(lines),
  }
}

/**
 * Phiếu đang sửa → đầu form. Như trang cũ: ô chi nhánh nhận điền "mã - tên" đã lưu rồi khớp lại với danh mục (khớp nhãn, hoặc khớp
 * mã khi tên đổi; không còn trong danh mục thì báo chưa khớp, phải chọn lại).
 */
export function headerFromDetail(d: TransferRequestDetail, branches: readonly RequestBranch[]): FormHeader {
  const h = d.header
  const saved = [h.htsoft_branch_to_code, h.htsoft_branch_to_name].map((v) => String(v ?? '')).filter(Boolean).join(' - ')
  const branch = resolveBranch(branches, saved) ?? resolveBranch(branches, String(h.htsoft_branch_to_code ?? ''))
  return {
    branchText: branch ? branchLabel(branch) : saved,
    branch,
    khCode: String(h.htsoft_kh_code ?? ''),
    khName: String(h.htsoft_kh_name ?? ''),
    reason: String(h.htsoft_reason_code ?? '') || 'XCKho',
    note: String(h.note ?? ''),
  }
}

// ── Nhập Excel ──────────────────────────────────────────────────────────────────────────────────────────────────────────
export type ImportRow = { row_number: number; sku: string; name: string; quantity: number; unit: string; unit_price: number; note: string; lot_no: string; exp_date: string; error: string }

export const IMPORT_TEMPLATE: (string | number)[][] = [
  ['Mã hàng', 'Tên hàng', 'Số lượng', 'Đơn vị', 'Đơn giá', 'CK(%)', 'Thuế(%)', 'Ghi chú'],
  ['', '', 1, '', '', '', '', ''],
]

const header = (v: unknown) => String(v ?? '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().replace(/[^a-z0-9]/g, '')

export function importNumber(value: unknown): number {
  const raw = String(value ?? '').trim().replace(/\s/g, '')
  if (!raw) return 0
  const normalized = raw.includes(',') && raw.includes('.') ? raw.replace(/\./g, '').replace(',', '.') : raw.replace(',', '.')
  return Number(normalized) || 0
}

export function importDate(value: unknown): string {
  const raw = String(value ?? '').trim()
  const m = raw.match(/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/)
  if (m) return `${m[3]}-${m[2]!.padStart(2, '0')}-${m[1]!.padStart(2, '0')}`
  return /^\d{4}-\d{2}-\d{2}$/.test(raw) ? raw : ''
}

/** Bảng ô của một sheet (dòng 1 = tiêu đề) → dòng nhập; thiếu cột Mã hàng / Số lượng → lỗi mẫu. */
export function parseImportSheet(matrix: readonly unknown[][]): { rows: ImportRow[]; error?: string } {
  const heads = (matrix[0] ?? []).map(header)
  const col = (names: string[]) => heads.findIndex((h) => names.includes(h))
  const cols = {
    sku: col(['mahang', 'sku', 'mahanghoa', 'barcode']),
    name: col(['tenhang', 'tensanpham', 'tenhh']),
    quantity: col(['soluong', 'sl']),
    unit: col(['donvi', 'dvt', 'dvtcb']),
    unit_price: col(['dongia', 'dg', 'dongiacb']),
    note: col(['ghichu', 'note']),
    lot_no: col(['solo', 'lotno']),
    exp_date: col(['handung', 'hsd', 'expdate']),
  }
  if (cols.sku < 0 || cols.quantity < 0) return { rows: [], error: 'Mẫu phải có hai cột: Mã hàng và Số lượng.' }
  const rows: ImportRow[] = []
  matrix.slice(1).forEach((cells, index) => {
    const get = (k: keyof typeof cols) => (cols[k] >= 0 ? String(cells[cols[k]] ?? '').trim() : '')
    const sku = get('sku')
    const quantity = importNumber(get('quantity'))
    const row: ImportRow = { row_number: index + 2, sku, name: get('name'), quantity, unit: get('unit'), unit_price: importNumber(get('unit_price')), note: get('note'), lot_no: get('lot_no'), exp_date: importDate(get('exp_date')), error: '' }
    if (!sku && !row.name && !quantity) return
    if (!sku) row.error = 'Thiếu Mã hàng'
    else if (quantity <= 0) row.error = 'Số lượng phải lớn hơn 0'
    rows.push(row)
  })
  return { rows }
}

export function importStatus(rows: readonly ImportRow[]): { text: string; tone: 'error' | 'success' } {
  const invalid = rows.filter((r) => r.error).length
  return invalid
    ? { text: `Có ${invalid}/${rows.length} dòng lỗi. Sửa file rồi đọc lại.`, tone: 'error' }
    : { text: `Đã đọc ${rows.length} dòng. Bấm Đồng ý nhập để đối chiếu tồn kho.`, tone: 'success' }
}

const fmt = (n: number) => n.toLocaleString('vi-VN')

/**
 * Đồng ý nhập: mỗi mã tìm MỘT hàng khớp chính xác (SKU / mã vạch), cộng với SL đang có trên lưới không được vượt tồn; lỗi thì ném
 * Error (≤ 5 câu như trang cũ). Không giữ riêng dòng trùng mã thì gộp SL + nối ghi chú. Trả các dòng thêm vào lưới.
 */
export async function resolveImport(
  source: readonly ImportRow[],
  lines: readonly FormLine[],
  allowDuplicates: boolean,
  search: (sku: string) => Promise<RequestProduct[]>,
): Promise<FormLine[]> {
  const cache = new Map<string, RequestProduct | null>()
  const resolved: { item: ImportRow; product: RequestProduct }[] = []
  const failures: string[] = []
  for (const item of source.filter((r) => !r.error)) {
    const key = item.sku.toUpperCase()
    if (!cache.has(key)) {
      const matches = (await search(item.sku)).filter((r) => isExactCode(r, item.sku))
      cache.set(key, matches.length === 1 ? matches[0]! : null)
    }
    const product = cache.get(key)
    if (!product) {
      failures.push(`Dòng ${item.row_number}: không tìm được một sản phẩm khớp chính xác mã ${item.sku}.`)
      continue
    }
    resolved.push({ item: { ...item }, product })
  }
  const requested: Record<string, number> = {}
  for (const l of lines) requested[l.sku.trim()] = (requested[l.sku.trim()] ?? 0) + baseQtyOf(l)
  for (const { item, product } of resolved) requested[product.sku] = (requested[product.sku] ?? 0) + item.quantity
  const stockFailures = [...new Map(resolved.map(({ product }) => [product.sku, product])).values()]
    .filter((p) => (requested[p.sku] ?? 0) > stockOf(p))
    .map((p) => `${p.sku}: yêu cầu ${fmt(requested[p.sku] ?? 0)}, tồn ${fmt(stockOf(p))}.`)
  if (failures.length || stockFailures.length) throw new Error([...failures, ...stockFailures].slice(0, 5).join(' '))
  let picked = resolved
  if (!allowDuplicates) {
    const merged = new Map<string, { item: ImportRow; product: RequestProduct }>()
    for (const cur of resolved) {
      const had = merged.get(cur.product.sku)
      if (!had) merged.set(cur.product.sku, cur)
      else {
        had.item.quantity += cur.item.quantity
        had.item.note = [had.item.note, cur.item.note].filter(Boolean).join('; ')
      }
    }
    picked = [...merged.values()]
  }
  return picked.map(({ item, product }) => newLine({ ...product, quantity: item.quantity, note: item.note, lot_no: item.lot_no, exp_date: item.exp_date }))
}
