/** Các tháng (năm, tháng) mà khoảng ngày đi qua — Doanh số theo ngày gọi máy chủ theo từng tháng (pos.report.daily nhận year / month). */
export function monthsOf(from: string, to: string): { year: number; month: number }[] {
  const out: { year: number; month: number }[] = []
  let y = Number(from.slice(0, 4))
  let m = Number(from.slice(5, 7))
  const endY = Number(to.slice(0, 4))
  const endM = Number(to.slice(5, 7))
  while (y < endY || (y === endY && m <= endM)) {
    out.push({ year: y, month: m })
    if (++m > 12) {
      m = 1
      y++
    }
  }
  return out
}

/**
 * Doanh số theo ngày của khoảng Từ – Đến ghép từ các tháng máy chủ trả: giữ ngày trong khoảng, xếp theo ngày, tính lại tỉ trọng trên
 * tổng doanh thu CẢ khoảng (như máy chủ tính trên cả tháng) và tổng chân bảng.
 */
export function dailyInRange(
  rows: readonly { date: string; qty: number; revenue: number }[],
  from: string,
  to: string,
): { items: { key: string; date: string; qty: number; revenue: number; ratio: number }[]; sums: { qty: number; revenue: number } } {
  const picked = rows.filter((r) => r.date >= from && r.date <= to).sort((a, b) => a.date.localeCompare(b.date))
  const qty = picked.reduce((s, r) => s + r.qty, 0)
  const revenue = picked.reduce((s, r) => s + r.revenue, 0)
  const items = picked.map((r) => ({ key: r.date, date: r.date, qty: r.qty, revenue: r.revenue, ratio: revenue ? (r.revenue * 100) / revenue : 0 }))
  return { items, sums: { qty, revenue } }
}
