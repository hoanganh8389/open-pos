// NT-BH-122 (chốt 13/12/2026): hàng bán trừ tồn CÓ HOÁ ĐƠN (`available`); phần không hoá đơn (Z) hiện nhỏ cạnh số tồn: "4 (+6 Z)".
import type { StockLevel } from '@/api/types'

/** Phần Z quy về ĐVT của dòng (làm tròn xuống); 0 khi không có / máy chủ cũ. */
export function zUnits(level: Pick<StockLevel, 'z'> | undefined, ratio = 1): number {
  const z = level?.z ?? 0
  return z > 0 ? Math.floor(z / Math.max(ratio, 1)) : 0
}

/** Chữ phụ cạnh số tồn: " (+6 Z)" hoặc "". */
export function zSuffix(level: Pick<StockLevel, 'z'> | undefined, ratio = 1): string {
  const n = zUnits(level, ratio)
  return n > 0 ? ` (+${n} Z)` : ''
}
