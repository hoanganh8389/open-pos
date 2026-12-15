/** Ngày bán theo giờ máy (yyyy-mm-dd), không theo UTC: bán 23h30 vẫn là ngày hôm đó. */
export function localBusinessDate(now = new Date()): string {
  const pad = (n: number) => String(n).padStart(2, '0')
  return `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}`
}
