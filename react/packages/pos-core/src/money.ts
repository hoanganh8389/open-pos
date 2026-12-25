// Tiền VND luôn là số nguyên đồng. Không dùng số lẻ cho tiền ở bất kỳ đâu.

export type Vnd = number

export function toVnd(value: number): Vnd {
  if (!Number.isFinite(value)) throw new RangeError(`Số tiền không hợp lệ: ${value}`)
  return Math.round(value)
}

const formatter = new Intl.NumberFormat('vi-VN', { maximumFractionDigits: 0 })

/** 1234567 → "1.234.567" */
export function formatVnd(value: Vnd): string {
  return formatter.format(value)
}

/** "1.234.567", "1,234,567", "1234567đ" → 1234567. Trả null nếu không đọc được. */
export function parseVnd(text: string): Vnd | null {
  const digits = text.replace(/[^\d-]/g, '')
  if (!/^-?\d+$/.test(digits)) return null
  return Number(digits)
}

// [2026-12-25 Võ Hoàng] G8 — làm tròn tiền như kế toán (roundMoney của @bizcity/contracts), dùng cho luật hoàn / đổi chép từ kế toán (đóng góp)
/** Làm tròn nửa xa số 0 (roundMoney của @bizcity/contracts, R-MONEY-2). */
export function roundMoneyVnd(amount: number): number {
  const r = Math.floor(Math.abs(amount) + 0.5)
  return amount < 0 ? -r : r
}
