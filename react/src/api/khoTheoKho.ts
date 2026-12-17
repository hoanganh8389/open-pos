// [2026-12-17 Võ Hoàng] Tồn / sổ kho TÁCH THEO KHO của cửa hàng (đóng góp)
// Màn bán chỉ hiện tồn KHO BÁN (kho mặc định); Sổ kho / Báo cáo tồn kho / Thẻ kho trước đây cộng MỌI kho của chi nhánh (kho bán +
// kho khuyến mại …) nên hai số lệch, nhân viên tưởng lỗi. Chốt 17/12 (cách A): màn kho hiện đủ từng kho cho mỗi mã.
// Không thêm gì ở kế toán — dùng năng lực có sẵn:
//   GET {Core}/warehouses?branchCodes=<chi nhánh>                          danh sách kho (quyền catalog:read, vé POS mang)
//   GET {Core}/purchase/stock-ledger?from&to&branchCodes&warehouseCodes     MH24 lọc theo một kho (dòng không ghi kho = kho mặc định)
// Không đọc được danh sách kho (quyền / mạng) → trả null, màn đọc theo cả chi nhánh như trước.
import { CORE_BASE, request } from './client'
import { useSession } from './session'
import type { Mh24Report, Mh24Row } from './soKhoKetoan'
import type { Range } from './khoTonXuat'

/** Một kho của cửa hàng (rút gọn từ WarehouseDto của kế toán). */
export type ShopWarehouse = { code: string; name: string; isDefault: boolean; isPromo: boolean; isActive: boolean }
/** Nhãn kho gắn lên dòng báo cáo. */
export type KhoTag = { kho?: string; kho_ten?: string }

type WarehouseDto = ShopWarehouse & { branchCode: string }

/** Thứ tự hiện: kho bán (mặc định) → kho thường → kho khuyến mại → theo mã. */
export function sortWarehouses<T extends ShopWarehouse>(ws: readonly T[]): T[] {
  const rank = (w: ShopWarehouse) => (w.isDefault ? 0 : w.isPromo ? 2 : 1)
  return [...ws].sort((a, b) => rank(a) - rank(b) || a.code.localeCompare(b.code))
}

/** Tên ngắn của kho trên báo cáo: "Kho bán" / "Kho khuyến mại" / tên kho. */
export function warehouseKind(w: ShopWarehouse | undefined): string {
  if (!w) return ''
  if (w.isDefault) return 'Kho bán'
  if (w.isPromo) return 'Kho khuyến mại'
  return w.name || w.code
}

export async function shopWarehouses(branch: string, signal?: AbortSignal): Promise<ShopWarehouse[]> {
  const res = await request<WarehouseDto[]>('/warehouses', { base: CORE_BASE, signal, query: { branchCodes: branch } })
  return sortWarehouses(
    (res.data ?? [])
      .filter((w) => !w.branchCode || w.branchCode === branch)
      .map((w) => ({ code: w.code, name: w.name, isDefault: !!w.isDefault, isPromo: !!w.isPromo, isActive: w.isActive !== false })),
  )
}

export type Mh24ByKho = { warehouses: ShopWarehouse[]; rows: (Mh24Row & { kho: string })[] }

/**
 * MH24 từng kho của cửa hàng, ghép lại (mỗi mã × kho một dòng). `sku` = chỉ một mã (Thẻ kho). null = không đọc được danh sách kho
 * hoặc cửa hàng chưa khai kho nào — người gọi đọc theo cả chi nhánh.
 */
export async function mh24ByWarehouse(r: Range, signal?: AbortSignal, sku?: string): Promise<Mh24ByKho | null> {
  const branch = useSession.getState().branchCode ?? ''
  if (!branch) return null
  let warehouses: ShopWarehouse[]
  try {
    warehouses = await shopWarehouses(branch, signal)
  } catch (e) {
    if (signal?.aborted) throw e
    return null
  }
  if (!warehouses.length) return null
  const parts = await Promise.all(
    warehouses.map(async (w) => {
      const res = await request<Mh24Report>('/purchase/stock-ledger', {
        base: CORE_BASE,
        signal,
        query: { from: r.from, to: r.to, branchCodes: branch, warehouseCodes: w.code, ...(sku ? { search: sku } : {}) },
      })
      return (res.data.rows ?? []).filter((m) => !sku || m.sku === sku).map((m) => ({ ...m, kho: w.code }))
    }),
  )
  return { warehouses, rows: parts.flat() }
}

/** Tên hiện của một mã kho trong danh sách kho. */
export function khoLabel(warehouses: readonly ShopWarehouse[], code: string | undefined): string {
  const w = warehouses.find((x) => x.code === code)
  return w ? warehouseKind(w) : code ?? ''
}

/** Sắp dòng theo mã hàng rồi theo thứ tự kho (kho bán trước). */
export function sortBySkuKho<T extends { sku: string } & KhoTag>(rows: readonly T[], warehouses: readonly ShopWarehouse[] = []): T[] {
  const order = new Map(warehouses.map((w, i) => [w.code, i]))
  const coll = new Intl.Collator('vi', { numeric: false, sensitivity: 'base' })
  return [...rows].sort((a, b) => coll.compare(String(a.sku), String(b.sku)) || (order.get(a.kho ?? '') ?? 99) - (order.get(b.kho ?? '') ?? 99))
}
