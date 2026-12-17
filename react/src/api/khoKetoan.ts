// [2026-11-28 Võ Hoàng] Báo cáo tồn kho / Thẻ kho chi tiết đọc sổ kho kế toán, chỉ số lượng + giá bán (phiếu NT-BH-053) (đóng góp)
import { api, ApiError, CORE_BASE, request } from './client'
import { useSession } from './session'
import { maxRequests, type MaxSuggestRow } from './maxRequests'
import type { CatalogSnapshot, ItemGroup, Product } from './types'
import type { Mh24Report, Mh24Row } from './soKhoKetoan'
import { khoLabel, mh24ByWarehouse, type ShopWarehouse } from './khoTheoKho'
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

/**
 * Dựng dòng Báo cáo tồn kho từ MH24 + danh mục bán + max MH17 (+ cây nhóm hàng để ra tên nhóm) — hàm thuần, có test.
 * [2026-12-17 Võ Hoàng] Dòng MH24 có `kho` (tách theo kho): tồn max / SL cần nhập (MH17 — max của kho bán) chỉ gắn dòng kho bán
 * `saleKho`; dòng kho khác để trống hai cột đó (đóng góp)
 */
export function buildStockRows(ledger: readonly (Mh24Row & { kho?: string })[], products: readonly Product[], suggest: readonly MaxSuggestRow[], groups: readonly ItemGroup[] = [], saleKho?: string): StockRow[] {
  const bySku = new Map(products.map((p) => [p.sku, p]))
  const label = groupLabels(groups)
  const maxOf = new Map(suggest.map((s) => [s.sku, s.currentMax]))
  const hasMax = (m: { sku: string; kho?: string }) => (!m.kho || m.kho === saleKho) && maxOf.has(m.sku)
  return ledger
    .filter((m) => r4(m.closeQty) !== 0 || (hasMax(m) && (maxOf.get(m.sku) ?? 0) > 0))
    .map((m) => {
      const p = bySku.get(m.sku)
      const pr = pricing(p)
      const qty = r4(m.closeQty)
      const unit = m.unit || pr?.base || ''
      const max = hasMax(m) ? Number(maxOf.get(m.sku)) : null
      return {
        ...(m.kho ? { kho: m.kho } : {}),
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
  // [2026-12-17 Võ Hoàng] Tách theo kho của cửa hàng; không đọc được danh sách kho → cả chi nhánh như trước (đóng góp)
  const [byKho, snap, suggest, groups] = await Promise.all([
    mh24ByWarehouse({ from: today, to: today }, signal),
    api.get<CatalogSnapshot>('/pos/catalog/snapshot', undefined, signal).catch(() => ({ items: [] as Product[] }) as unknown as CatalogSnapshot),
    maxRequests.suggest(branch, signal).catch(() => [] as MaxSuggestRow[]),
    itemGroups(today, signal),
  ])
  const ledger = byKho?.rows ?? (await mh24({ from: today, to: today }, signal))
  const khos: ShopWarehouse[] | undefined = byKho?.warehouses
  const saleKho = khos?.find((w) => w.isDefault)?.code
  const rows = buildStockRows(ledger, snap.items ?? [], suggest, groups, saleKho)
  return { shop: branch, rows: khos ? rows.map((r) => ({ ...r, kho_ten: khoLabel(khos, r.kho) })) : rows, ...(khos ? { khos } : {}) }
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

// [2026-12-17 Võ Hoàng] Thẻ kho: tồn đầu / cuối kỳ của MỘT mã tách theo từng kho của cửa hàng (bảng phát sinh vẫn gộp mọi kho) (đóng góp)
export type CardByKho = { kho: string; ten: string; ton_dau: number; ton_cuoi: number }

/** null = không tách được theo kho (không đọc được danh sách kho) — màn chỉ hiện số gộp. Kho không có phát sinh / tồn → 0. */
export async function ketoanCardByWarehouse(q: Range & { sku: string }, signal?: AbortSignal): Promise<{ khos: ShopWarehouse[]; rows: CardByKho[] } | null> {
  const byKho = await mh24ByWarehouse({ from: q.from, to: q.to }, signal, q.sku)
  if (!byKho) return null
  const rows = byKho.warehouses.map((w) => {
    const m = byKho.rows.filter((x) => x.kho === w.code)
    return { kho: w.code, ten: w.name, ton_dau: r4(m.reduce((s, x) => s + (Number(x.openQty) || 0), 0)), ton_cuoi: r4(m.reduce((s, x) => s + (Number(x.closeQty) || 0), 0)) }
  })
  return { khos: byKho.warehouses, rows }
}
