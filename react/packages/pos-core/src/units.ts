import type { Vnd } from './money'

// Đơn vị tính bán + giá theo ĐVT. Port luật của POS cũ (tgs_pos/docs/GIA_VA_DON_VI_TINH.md §1, §4, §10.11–10.13;
// assets/js/pos-cart.js normalizeSaleUnitConfigs / getSaleUnitConfig / getPreferredSaleUnitConfig).
// Nguồn dữ liệu nay là phần mềm kế toán (D13): `product_units` (ĐVT, tỉ lệ, ĐVT bán chính) + bảng giá theo (SKU, ĐVT).
//
// Khác POS cũ: KHÔNG chèn "đơn vị gốc ảo" (tỉ lệ 1, giá null). POS cũ chèn nó cho phép tính rồi phải lọc khỏi ô
// chọn ĐVT và khâu kiểm giỏ (§10.12); ở đây danh sách luôn chỉ gồm ĐVT thật, số lượng gốc tính bằng qty × ratio.

/** Một ĐVT bán được của mặt hàng. `price`: giá trọn 1 ĐVT này (gồm thuế); null = chưa khai giá. */
// [2026-12-24 Võ Hoàng] NGHIEM-THU — NT-DM-033: allowDecimal = cờ "Cho bán số lẻ" của ĐVT ở DM15 (kế toán gửi); chỉ dùng khi bootstrap features.decimalQty bật (đóng góp)
export type SaleUnit = { unit: string; ratio: number; price: Vnd | null; isDefault: boolean; allowDecimal?: boolean }

/** Số chữ số lẻ tối đa khi bán số lẻ (một luật chung, NT-DM-033). */
export const QTY_DECIMALS = 3

// [2026-12-31 Võ Hoàng] I-0 (Hoàng chốt 31/12): làm tròn SL khi chia dòng theo bộ combo — gom một chỗ thay các bản Math.round(n * 10_000) / 10_000 (đóng góp)
/** Số chữ số lẻ khi cộng / trừ / chia SL trong tính toán (khử sai số dấu phẩy động), không phải số lẻ được bán (QTY_DECIMALS). */
export const QTY_CALC_DECIMALS = 4

/** Làm tròn SL tới `decimals` chữ số lẻ (mặc định 4), cùng cách Math.round (nửa lên). */
export function roundQty(qty: number, decimals = QTY_CALC_DECIMALS): number {
  const f = 10 ** decimals
  return Math.round(qty * f) / f
}

/** Số chữ số lẻ được gõ cho ĐVT: công tắc bán số lẻ bật và ĐVT có tích → 3; còn lại 0 (chỉ số nguyên). */
export function qtyDecimalsOf(unit: Pick<SaleUnit, 'allowDecimal'> | null | undefined, decimalQty: boolean): number {
  return decimalQty && unit?.allowDecimal === true ? QTY_DECIMALS : 0
}

/** Làm tròn XUỐNG số lượng tới `decimals` chữ số lẻ (bỏ sai số dấu phẩy động: 0,3 giữ 0,3). */
export function floorQty(qty: number, decimals = 0): number {
  const f = 10 ** decimals
  return Math.floor(Math.round(qty * f * 1e6) / 1e6) / f
}

/** Một dòng cấu trúc ĐVT. `price`: giá đi kèm ngay trên dòng (bảng giá dạng mỗi dòng một ĐVT); null = chưa khai. */
export type UnitRow = { unit: string; ratio: number; isDefault?: boolean; price?: Vnd | null; allowDecimal?: boolean }

/** Giá theo tên ĐVT. Thiếu khoá hoặc null = chưa khai. */
export type UnitPrices = Readonly<Record<string, Vnd | null | undefined>>

/** Tên ĐVT so không phân biệt hoa thường, bỏ khoảng trắng hai đầu (như POS cũ). */
export function unitKey(unit: string): string {
  return unit.trim().toLowerCase()
}

export function sameUnit(a: string, b: string): boolean {
  return unitKey(a) === unitKey(b)
}

function priceOf(prices: UnitPrices | undefined, unit: string): Vnd | null {
  if (!prices) return null
  for (const [name, price] of Object.entries(prices)) {
    if (sameUnit(name, unit) && price !== null && price !== undefined && Number.isFinite(price)) return price
  }
  return null
}

/**
 * Danh sách ĐVT bán được, xếp tỉ lệ tăng dần.
 * - ĐVT lấy từ cấu trúc (bảng gốc / `product_units`), KHÔNG từ bảng giá: mã chưa khai giá vẫn đủ ĐVT.
 * - Giá từng ĐVT: giá trên chính dòng → bảng giá của chi nhánh → thiếu thì bảng giá công ty → vẫn thiếu = null.
 *   Fallback theo TỪNG ĐVT (HTsoft: kho thiếu giá 1 ĐVT thì lấy từ bảng giá công ty), không phải cả mã.
 * - Tỉ lệ < 1 (dòng quy đổi ngược) đổi thành 1 / tỉ lệ; dòng thiếu tên / tỉ lệ ≤ 0 bị bỏ; trùng (tên, tỉ lệ) giữ dòng đầu.
 */
export function buildSaleUnits(rows: readonly UnitRow[], branchPrices?: UnitPrices, companyPrices?: UnitPrices): SaleUnit[] {
  const seen = new Set<string>()
  const out: SaleUnit[] = []
  for (const row of rows) {
    const unit = (row.unit ?? '').trim()
    const raw = Number(row.ratio)
    const ratio = raw > 0 && raw < 1 ? 1 / raw : raw
    if (!unit || !Number.isFinite(ratio) || ratio <= 0) continue
    const key = `${unitKey(unit)}_${ratio}`
    if (seen.has(key)) continue
    seen.add(key)
    const own = row.price !== undefined && row.price !== null && Number.isFinite(row.price) ? row.price : null
    out.push({ unit, ratio, price: own ?? priceOf(branchPrices, unit) ?? priceOf(companyPrices, unit), isDefault: row.isDefault === true, ...(row.allowDecimal ? { allowDecimal: true } : {}) })
  }
  return out.sort((a, b) => a.ratio - b.ratio)
}

/**
 * Tìm ĐVT: khớp TÊN trước, không tên nào khớp mới xét tỉ lệ (dữ liệu cũ chỉ lưu tỉ lệ).
 * Không bao giờ nhận dạng ĐVT bằng tỉ lệ khi tên có trong danh sách: hai ĐVT cùng tỉ lệ là bình thường
 * (Lon ×1 = 333.333 và mì ×1 = 33.333 — khớp theo tỉ lệ thì "mì" lấy nhầm giá của "Lon", §10.13).
 */
export function findSaleUnit(units: readonly SaleUnit[], unit: string, ratio?: number): SaleUnit | null {
  if (unit.trim() !== '') {
    const byName = units.find((u) => sameUnit(u.unit, unit))
    if (byName) return byName
  }
  if (ratio !== undefined && Number.isFinite(ratio) && ratio > 0) {
    return units.find((u) => u.ratio === ratio) ?? null
  }
  return null
}

/**
 * ĐVT chọn sẵn khi thêm vào giỏ: ĐVT bán chính đã đánh dấu (quản trị chốt, POS không đoán lại) → chưa đánh dấu thì
 * ĐVT nhỏ nhất có giá → không ĐVT nào có giá thì ĐVT nhỏ nhất. Danh sách rỗng: null.
 */
export function preferredSaleUnit(units: readonly SaleUnit[]): SaleUnit | null {
  return units.find((u) => u.isDefault) ?? units.find((u) => u.price !== null && u.price > 0) ?? units[0] ?? null
}

/** ĐVT lớn nhất mà tồn (theo đơn vị nhỏ nhất) còn bán được ít nhất 1. Không có thì ĐVT tỉ lệ 1, rồi ĐVT nhỏ nhất. */
export function pickSellableUnit(units: readonly SaleUnit[], available: number): SaleUnit | null {
  const desc = [...units].filter((u) => u.ratio > 0).sort((a, b) => b.ratio - a.ratio)
  return desc.find((u) => u.ratio <= available) ?? desc.find((u) => u.ratio === 1) ?? desc[desc.length - 1] ?? null
}

/** Số lượng theo đơn vị nhỏ nhất. */
export function toBaseQty(qty: number, ratio: number): number {
  return qty * ratio
}

/** Bán được tối đa bao nhiêu ĐVT này với tồn (đơn vị nhỏ nhất) cho trước. `decimals` > 0 (ĐVT bán số lẻ, NT-DM-033): làm tròn xuống tới số chữ số lẻ đó. */
export function maxSaleQty(availableBase: number, ratio: number, decimals = 0): number {
  return ratio > 0 ? Math.max(0, floorQty(availableBase / ratio, decimals)) : 0
}
