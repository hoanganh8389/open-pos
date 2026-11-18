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
