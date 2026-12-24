// [2026-12-24 Võ Hoàng] chốt 23/12 mục 8: tách khỏi NumberCell.tsx vì luật react-refresh/only-export-components (đóng góp)

/** Số lượng gõ tay: dấu phẩy hoặc chấm là phần lẻ. Sai dạng hoặc lẻ quá `decimals` chữ số → null (giữ số cũ). */
export function parseQty(text: string, decimals = 0): number | null {
  const t = text.trim().replace(/\s/g, '')
  if (!/^-?\d+([.,]\d+)?$/.test(t)) return null
  const [, frac = ''] = t.split(/[.,]/)
  const significant = frac.replace(/0+$/, '')
  if (significant.length > decimals) return null
  return Number(t.replace(',', '.'))
}
