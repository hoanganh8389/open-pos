// [2026-12-03 Võ Hoàng] Bảng dòng hàng của các màn tạo phiếu (đề nghị điều chuyển, xuất điều chỉnh): cùng cột đầu + chọn ĐVT như bảng bán (đóng góp)
// Nhân viên chỉ thấy MỘT ô ĐVT (chọn được khi mã có nhiều ĐVT) và số lượng theo ĐVT đó — như bảng bán hàng chính. Không còn cột
// "ĐVT CB / SL ĐVT CB / ĐG CB": màn tự quy về đơn vị nhỏ nhất khi gửi (SL × tỉ lệ). Tồn hiện theo ĐVT đang chọn (làm tròn xuống).

/** Một ĐVT của dòng: 1 ĐVT này = `ratio` × đơn vị nhỏ nhất; `price` = giá trọn 1 ĐVT (null / thiếu = suy từ giá đơn vị nhỏ nhất). */
export type LineUnit = { unit: string; ratio: number; price?: number | null }

/**
 * Danh sách ĐVT của một dòng: luôn có đơn vị nhỏ nhất (tỉ lệ 1) đứng đầu; bỏ ĐVT trùng tên (không phân biệt hoa thường) và tỉ lệ
 * không hợp lệ. Danh mục không có ĐVT nào thì chỉ có đơn vị nhỏ nhất.
 */
export function lineUnits(baseUnit: string, units: readonly LineUnit[] | null | undefined): LineUnit[] {
  const out: LineUnit[] = []
  const seen = new Set<string>()
  const add = (u: LineUnit) => {
    const name = String(u.unit ?? '').trim()
    const ratio = Number(u.ratio)
    if (!name || !(ratio > 0) || seen.has(name.toLowerCase())) return
    seen.add(name.toLowerCase())
    out.push({ unit: name, ratio, price: u.price ?? null })
  }
  const base = (units ?? []).find((u) => Number(u.ratio) === 1 && String(u.unit).trim().toLowerCase() === baseUnit.trim().toLowerCase())
  add(base ?? { unit: baseUnit || 'Cái', ratio: 1 })
  for (const u of [...(units ?? [])].sort((a, b) => Number(a.ratio) - Number(b.ratio))) add(u)
  return out
}

/** Tỉ lệ của ĐVT đang chọn (không thấy = 1). */
export const unitRatio = (units: readonly LineUnit[], unit: string) => units.find((u) => u.unit === unit)?.ratio ?? 1

/** Tồn (đơn vị nhỏ nhất) quy về ĐVT đang chọn, làm tròn xuống — như cột Tồn của bảng bán. */
export const stockInUnit = (baseStock: number, ratio: number) => Math.max(0, Math.floor((Number(baseStock) || 0) / (ratio > 0 ? ratio : 1)))

/** Giá 1 ĐVT: giá khai của ĐVT đó, thiếu thì giá đơn vị nhỏ nhất × tỉ lệ. */
export const unitPrice = (u: LineUnit | undefined, basePrice: number) => (u?.price != null && Number.isFinite(Number(u.price)) ? Number(u.price) : basePrice * (u?.ratio ?? 1))
