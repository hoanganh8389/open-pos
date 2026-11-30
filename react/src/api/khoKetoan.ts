// [2026-11-28 Võ Hoàng] Báo cáo tồn kho / Thẻ kho chi tiết đọc sổ kho kế toán, chỉ số lượng + giá bán (phiếu NT-BH-053) (đóng góp)
import { api, ApiError, CORE_BASE, request } from './client'
import { useSession } from './session'
import { maxRequests, type MaxSuggestRow } from './maxRequests'
import type { CatalogSnapshot, ItemGroup, Product } from './types'
import type { Mh24Report, Mh24Row } from './soKhoKetoan'
import type { MovedSkus, Range, SkuSearch, StockCard, StockReport, StockRow } from './khoTonXuat'

// Shop chạy POS React: kho thật ở kế toán. Máy bán chỉ thấy SỐ LƯỢNG và GIÁ BÁN — không giá vốn (quy định POS).
//   Báo cáo tồn kho : tồn = tồn cuối MH24 tới hôm nay (GET {Core}/purchase/stock-ledger, vé POS mang mua-hang:so-kho-xem);
//                     giá bán + ĐVT bán = danh mục bán của chi nhánh (GET /pos/catalog/snapshot — bảng giá đang áp);
//                     tồn max = max hiện tại MH17 (GET {Core}/stock/max-requests/suggest); SL cần nhập = max − tồn.
//   Kiểm đặc biệt   : mã có phát sinh trong khoảng ngày theo MH24 cùng khoảng.
//   Thẻ kho         : GET /pos/reports/stock-card (module pos, action pos.report.stock-card — khung nhìn đọc 0187, không cột tiền).
// "SL đi đường" và "nhóm hàng chiến lược" của trang cũ không có ở kế toán: bỏ đi đường, lọc nhóm theo nhóm hàng của danh mục kế toán.
// [2026-11-30 Võ Hoàng] Danh mục bán chỉ mang MÃ nhóm (groupCode, vd "26") — bộ lọc hiện số. Tên nhóm lấy cây nhóm hàng kế toán
//   (meta.groups của GET /pos/reports/by-category, như bộ chọn nhóm của báo cáo bán hàng); không tải được thì vẫn hiện mã (đóng góp)

const r4 = (v: number) => Math.round(v * 10000) / 10000
const branchOf = () => useSession.getState().branchCode ?? ''
/** Ngày theo giờ máy (như localBusinessDate của màn bán). */
const localDay = (d = new Date()) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`

async function mh24(r: Range, signal?: AbortSignal): Promise<Mh24Row[]> {
  const res = await request<Mh24Report>('/purchase/stock-ledger', { base: CORE_BASE, signal, query: { from: r.from, to: r.to, branchCodes: branchOf() } })
  return res.data.rows
}

/** Giá bán / ĐVT bán của một mã từ danh mục bán: giá theo ĐVT nhỏ nhất (tỉ lệ 1) và ĐVT bán chính (mặc định, tỉ lệ > 1 nếu có). */
export function pricing(p: Product | undefined): { price: number; base: string; saleUnit: string; ratio: number } | null {
  if (!p) return null
  const units = p.units ?? []
  const base = units.find((u) => u.ratio === 1)
  const sale = units.find((u) => u.isDefault && u.ratio > 1) ?? units.filter((u) => u.ratio > 1).sort((a, b) => b.ratio - a.ratio)[0]
  const basePrice = base?.price ?? (units.length ? null : p.price)
  const price = basePrice ?? (sale?.price != null ? Math.round(Number(sale.price) / sale.ratio) : Number(p.price) || 0)
  return { price: Number(price) || 0, base: base?.unit ?? p.unitName, saleUnit: sale?.unit ?? '', ratio: sale?.ratio ?? 1 }
}

/** Tồn quy ra ĐVT bán: 25 hộp, thùng 24 → "1 Thùng (+1 Hộp lẻ)" — như ô "SL theo ĐVT bán" của trang cũ. */
export function saleQty(qty: number, ratio: number, saleUnit: string, baseUnit: string): Pick<StockRow, 'sale_qty_parts' | 'sale_qty_text'> {
  if (!(ratio > 1) || !saleUnit) return { sale_qty_text: `${r4(qty).toLocaleString('vi-VN')} ${baseUnit}`.trim() }
  const neg = qty < 0
  const abs = Math.abs(qty)
  const whole = Math.floor(abs / ratio)
  const rest = r4(abs - whole * ratio)
  const n = `${neg ? '-' : ''}${whole.toLocaleString('vi-VN')}`
  const r = rest ? rest.toLocaleString('vi-VN') : ''
  return {
    sale_qty_parts: { n, u: saleUnit, ...(r ? { r, ru: baseUnit } : {}), neg },
    sale_qty_text: `${n} ${saleUnit}${r ? ` (+${r} ${baseUnit} lẻ)` : ''}`,
  }
}

/** Mã nhóm → nhãn hiện ở bộ lọc: tên nhóm; hai nhóm trùng tên thì kèm mã cho khỏi gộp nhầm; mã không có trong cây → giữ mã. */
export function groupLabels(groups: readonly ItemGroup[]): Map<string, { name: string; path: string }> {
  const count = new Map<string, number>()
  for (const g of groups) if (g.name) count.set(g.name, (count.get(g.name) ?? 0) + 1)
  return new Map(groups.filter((g) => g.name).map((g) => [g.code, { name: (count.get(g.name) ?? 0) > 1 ? `${g.name} (${g.code})` : g.name, path: g.fullName || g.name }]))
}

/** Dựng dòng Báo cáo tồn kho từ MH24 + danh mục bán + max MH17 (+ cây nhóm hàng để ra tên nhóm) — hàm thuần, có test. */
export function buildStockRows(ledger: readonly Mh24Row[], products: readonly Product[], suggest: readonly MaxSuggestRow[], groups: readonly ItemGroup[] = []): StockRow[] {
  const bySku = new Map(products.map((p) => [p.sku, p]))
  const label = groupLabels(groups)
  const maxOf = new Map(suggest.map((s) => [s.sku, s.currentMax]))
  return ledger
    .filter((m) => r4(m.closeQty) !== 0 || (maxOf.get(m.sku) ?? 0) > 0)
    .map((m) => {
      const p = bySku.get(m.sku)
      const pr = pricing(p)
      const qty = r4(m.closeQty)
      const unit = m.unit || pr?.base || ''
      const max = maxOf.has(m.sku) ? Number(maxOf.get(m.sku)) : null
      return {
        sku: m.sku,
        name: m.name || p?.name || '',
        alias: '',
        qty,
        price: pr?.price ?? 0,
        max,
        need: max === null ? null : r4(max - qty),
        unit,
        sale_unit: pr?.saleUnit || unit,
        sale_unit_ratio: pr?.ratio ?? 1,
        ...saleQty(qty, pr?.ratio ?? 1, pr?.saleUnit ?? '', unit),
        strategic_groups: p?.groupCode ? [label.get(p.groupCode)?.name ?? p.groupCode] : [],
        ...(p?.groupCode && label.has(p.groupCode) ? { strategic_group_path: label.get(p.groupCode)!.path } : {}),
      }
    })
}

/** Cây nhóm hàng kế toán (module pos chưa có đường riêng: meta.groups của Bán hàng theo danh mục một ngày). Lỗi → rỗng. */
async function itemGroups(day: string, signal?: AbortSignal): Promise<ItemGroup[]> {
  try {
    const r = await request<unknown[]>('/pos/reports/by-category', { signal, query: { from: day, to: day } })
    return ((r.meta ?? {}) as { groups?: ItemGroup[] }).groups ?? []
  } catch {
    return []
  }
}

export async function ketoanStockReport(signal?: AbortSignal): Promise<StockReport> {
  const today = localDay()
  const branch = branchOf()
  const [ledger, snap, suggest, groups] = await Promise.all([
    mh24({ from: today, to: today }, signal),
    api.get<CatalogSnapshot>('/pos/catalog/snapshot', undefined, signal).catch(() => ({ items: [] as Product[] }) as unknown as CatalogSnapshot),
    maxRequests.suggest(branch, signal).catch(() => [] as MaxSuggestRow[]),
    itemGroups(today, signal),
  ])
  return { shop: branch, rows: buildStockRows(ledger, snap.items ?? [], suggest, groups) }
}

const MOVE_COLS: [keyof Mh24Row, string][] = [
  ['inQty', 'Nhập'], ['inReturnQty', 'Khách trả'], ['inTransferQty', 'Nhập NB'], ['outTransferQty', 'Xuất NB'], ['saleQty', 'Xuất bán'],
  ['returnQty', 'Xuất trả'], ['outAdjustQty', 'Xuất ĐC'], ['adjustQty', 'ĐC ±'], ['otherQty', 'Khác'],
]

/** Mã có phát sinh trong kỳ (Kiểm đặc biệt) từ MH24 cùng khoảng ngày. */
export function movedFromMh24(rows: readonly Mh24Row[], r: Range): MovedSkus {
  const items: MovedSkus['items'] = {}
  for (const m of rows) {
    const parts = MOVE_COLS.filter(([k]) => r4(Number(m[k]) || 0) !== 0).map(([k, label]) => `${label} ${r4(Number(m[k])).toLocaleString('vi-VN')}`)
    if (!parts.length) continue
    items[m.sku] = { lines: parts.length, summary: parts.join(' · '), ton_dau: r4(m.openQty), ton_cuoi: r4(m.closeQty) }
  }
  return { from: r.from, to: r.to, items }
}

export async function ketoanMovedSkus(r: Range, signal?: AbortSignal): Promise<MovedSkus> {
  return movedFromMh24(await mh24(r, signal), r)
}

type CardDto = {
  from: string
  to: string
  branch: string
  product: { sku: string; ten: string; dvt: string } | null
  ton_dau: number
  ton_cuoi: number
  rows: { ngay: string; phieu: string; docKey: string; docType: string; loai: string; dien_giai: string; nhap: number; xuat: number; ton_luy_ke: number }[]
}

/** Thẻ kho kế toán → dạng màn cũ (không đơn giá; phieu_id 0 = không mở phiếu website). */
export function cardFromKetoan(d: CardDto): StockCard {
  return {
    from: d.from,
    to: d.to,
    ton_dau: d.ton_dau,
    ton_cuoi: d.ton_cuoi,
    product: d.product,
    rows: d.rows.map((x) => ({
      ngay: x.ngay, phieu: x.phieu, phieu_id: 0, code_source: x.docKey, dien_giai: x.dien_giai, nhap: x.nhap, xuat: x.xuat, don_gia: 0, ton_luy_ke: x.ton_luy_ke,
    })),
  }
}

/** null = kế toán chưa có thẻ kho (bản trước NT-BH-053, 404) — người gọi đọc sổ website. */
export async function ketoanStockCard(q: Range & { sku: string }, signal?: AbortSignal): Promise<StockCard | null> {
  try {
    return cardFromKetoan(await api.get<CardDto>('/pos/reports/stock-card', { sku: q.sku, from: q.from, to: q.to }, signal))
  } catch (e) {
    if (e instanceof ApiError && e.status === 404) return null
    throw e
  }
}

/** Tìm mã cho Thẻ kho: danh mục bán của chi nhánh ở kế toán (không còn đọc tồn website). */
export async function ketoanSearchSku(query: string, signal?: AbortSignal): Promise<SkuSearch> {
  const rows = await api.get<Product[]>('/pos/catalog/search', { q: query }, signal)
  return { rows: rows.map((p) => ({ sku: p.sku, name: p.name, unit: p.unitName })) }
}
