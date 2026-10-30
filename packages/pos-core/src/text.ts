// Tìm kiếm bỏ dấu: "Sữa Bột" và "sua bot" phải khớp nhau.

export function foldVietnamese(text: string): string {
  return text
    .normalize('NFD')
    .replace(/[̀-ͯ]/g, '')
    .replace(/đ/g, 'd')
    .replace(/Đ/g, 'D')
    .toLowerCase()
    .replace(/\s+/g, ' ')
    .trim()
}

/** Mọi từ trong `query` đều có trong `text` (đã bỏ dấu), không cần đúng thứ tự. */
export function matchesAllWords(text: string, query: string): boolean {
  const haystack = foldVietnamese(text)
  return foldVietnamese(query)
    .split(' ')
    .filter(Boolean)
    .every((word) => haystack.includes(word))
}

/**
 * SĐT chuẩn hoá để tìm / so trùng: bỏ khoảng trắng, dấu chấm, gạch; +84 / 84 → 0.
 * "0909 123.456" → "0909123456", "+84909123456" → "0909123456".
 */
export function normalizePhone(raw: string): string {
  const digits = raw.replace(/[^\d+]/g, '').replace(/(?!^)\+/g, '')
  if (digits.startsWith('+84')) return `0${digits.slice(3)}`
  if (digits.startsWith('84') && digits.length === 11) return `0${digits.slice(2)}`
  return digits.replace(/^\+/, '')
}

/** Đủ dạng SĐT di động / cố định Việt Nam sau chuẩn hoá: 0 + 9 chữ số. */
export function isFullPhone(phone: string): boolean {
  return /^0\d{9}$/.test(phone)
}
