import type { ItemGroup, ReportLot } from '@/api/types'
import type { ReportKind } from '@/api/hooks/reports'

// Hàm định dạng / kiểm lọc của các báo cáo bán hàng. Số liệu do máy chủ gom (module pos của kế toán, phiếu NT-BH-043 — hook ở
// api/hooks/reports.ts); máy bán không còn gom đơn / phiếu hoàn. Quy ước số giữ như POS cũ (class-tgs-pos-bctk-sales-service.php):
// dòng bán lý do XBA, dòng trả NTH1; SL / thành tiền / thuế dòng trả ghi số dương, cột Doanh thu dòng trả ghi âm.

export type { ReportKind }

export const KIND_LABEL: Record<ReportKind, string> = { sale: 'Bán hàng', return: 'Trả hàng', all: 'Tất cả' }
export const NO_GROUP = 'Chưa phân nhóm'

/** Khoảng ngày tối đa của báo cáo dòng / phiếu / thu / danh mục (Q6; máy chủ cũng từ chối). */
export const MAX_RANGE_DAYS = 92

const dayNo = (iso: string) => Date.UTC(Number(iso.slice(0, 4)), Number(iso.slice(5, 7)) - 1, Number(iso.slice(8, 10))) / 86_400_000
const DAY = /^\d{4}-\d{2}-\d{2}$/

/** Câu báo ở ô ngày khi khoảng lọc sai (Q-CHUNG-06) — chặn trước khi gọi máy chủ; null = hợp lệ. Hai đầu tính cả. */
export function rangeProblem(from: string, to: string, max = MAX_RANGE_DAYS): string | null {
  if (!DAY.test(from) || !DAY.test(to)) return 'Chọn đủ Từ ngày và Đến ngày.'
  if (to < from) return 'Đến ngày phải từ Từ ngày trở đi.'
  const days = dayNo(to) - dayNo(from) + 1
  if (days > max) return `Khoảng ngày tối đa ${max} ngày (đang chọn ${days} ngày). Thu hẹp khoảng ngày để xem báo cáo.`
  return null
}

export const viDate = (iso: string | null | undefined) => (iso ? iso.slice(0, 10).split('-').reverse().join('/') : '')

/** Khoảng ngày của tháng; tháng đang chạy thì tới hôm nay, tháng chưa tới thì null (như POS cũ). */
export function monthRange(year: number, month: number, today: string): { from: string; to: string } | null {
  const from = `${year}-${String(month).padStart(2, '0')}-01`
  if (from > today) return null
  const last = new Date(Date.UTC(year, month, 0)).toISOString().slice(0, 10)
  return { from, to: last > today ? today : last }
}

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

const isoOf = (n: number) => new Date(n * 86_400_000).toISOString().slice(0, 10)

export type QuickRange = 'today' | '7d' | 'thisMonth' | 'lastMonth'
export const QUICK_RANGE_LABEL: Record<QuickRange, string> = { today: 'Hôm nay', '7d': '7 ngày', thisMonth: 'Tháng này', lastMonth: 'Tháng trước' }

/** Khoảng ngày của nút chọn nhanh: Hôm nay; 7 ngày (tính cả hôm nay); Tháng này (đầu tháng → hôm nay); Tháng trước (trọn tháng). */
export function quickRange(kind: QuickRange, today: string): { from: string; to: string } {
  const y = Number(today.slice(0, 4))
  const m = Number(today.slice(5, 7))
  if (kind === 'today') return { from: today, to: today }
  if (kind === '7d') return { from: isoOf(dayNo(today) - 6), to: today }
  if (kind === 'thisMonth') return { from: `${today.slice(0, 8)}01`, to: today }
  const py = m === 1 ? y - 1 : y
  const pm = m === 1 ? 12 : m - 1
  return { from: `${py}-${String(pm).padStart(2, '0')}-01`, to: new Date(Date.UTC(py, pm, 0)).toISOString().slice(0, 10) }
}

export const percent = (n: number) => `${n.toLocaleString('vi-VN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}%`

/** Số lô của dòng: "L2511" hoặc "L2511 (2), L2512 (1)" khi dòng xuất nhiều lô. */
export function lotText(lots: readonly ReportLot[]): string {
  if (lots.length <= 1) return lots[0]?.lotNo ?? ''
  return lots.map((l) => `${l.lotNo} (${l.qty.toLocaleString('vi-VN')})`).join(', ')
}

/** Hạn dùng của dòng (dd/mm/yyyy), nhiều lô thì nối theo thứ tự lô. */
export const expText = (lots: readonly ReportLot[]) => [...new Set(lots.map((l) => viDate(l.expDate)).filter(Boolean))].join(', ')

// ── Cây nhóm hàng (bộ chọn danh mục) ───────────────────────────────────────────────────────────────────────────────────────────

export type GroupNode = { group: ItemGroup; depth: number; path: string }

/** Cây nhóm hàng trải phẳng theo thứ tự cây (cha rồi tới con), kèm độ sâu và đường "Sữa / Sữa bột". Chặn vòng lặp. */
export function flattenGroups(groups: readonly ItemGroup[]): GroupNode[] {
  const codes = new Set(groups.map((g) => g.code))
  const children = new Map<string | null, ItemGroup[]>()
  for (const g of groups) {
    const parent = g.parentCode && codes.has(g.parentCode) ? g.parentCode : null
    children.set(parent, [...(children.get(parent) ?? []), g])
  }
  const out: GroupNode[] = []
  const seen = new Set<string>()
  const walk = (parent: string | null, depth: number, prefix: string) => {
    const list = [...(children.get(parent) ?? [])].sort((a, b) => a.name.localeCompare(b.name, 'vi', { numeric: true }))
    for (const g of list) {
      if (seen.has(g.code)) continue
      seen.add(g.code)
      const path = prefix ? `${prefix} / ${g.name}` : g.name
      out.push({ group: g, depth, path })
      walk(g.code, depth + 1, path)
    }
  }
  walk(null, 0, '')
  return out
}

/** Mã nhóm đã chọn + mọi nhóm con cháu (chọn cha lấy cả con — máy chủ cũng mở rộng như vậy). */
export function withDescendants(selected: Iterable<string>, groups: readonly ItemGroup[]): Set<string> {
  const children = new Map<string, string[]>()
  for (const g of groups) if (g.parentCode) children.set(g.parentCode, [...(children.get(g.parentCode) ?? []), g.code])
  const out = new Set<string>()
  const stack = [...selected]
  while (stack.length) {
    const c = stack.pop()!
    if (out.has(c)) continue
    out.add(c)
    stack.push(...(children.get(c) ?? []))
  }
  return out
}

/** Tham số `groups` gửi máy chủ: mã nhóm đã chọn, cách nhau dấu phẩy; chưa chọn = mọi nhóm (không gửi). */
export const groupsParam = (selected: ReadonlySet<string>) => (selected.size ? [...selected].sort().join(',') : undefined)
