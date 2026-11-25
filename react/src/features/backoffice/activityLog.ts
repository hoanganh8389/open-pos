// [2026-11-25 Võ Hoàng] Màn Nhật ký hoạt động (thay pos-activity-log.php): định dạng số liệu, thanh tỉ lệ (đóng góp)
import type { ActivityHour, ActivityLogReport } from '@/api/types'

// Thanh tỉ lệ không dùng style nội tuyến: làm tròn về bậc 5 % và lấy lớp Tailwind viết sẵn (JIT chỉ sinh lớp có trong mã nguồn).
const W = ['w-0', 'w-[5%]', 'w-[10%]', 'w-[15%]', 'w-[20%]', 'w-[25%]', 'w-[30%]', 'w-[35%]', 'w-[40%]', 'w-[45%]', 'w-[50%]', 'w-[55%]', 'w-[60%]', 'w-[65%]', 'w-[70%]', 'w-[75%]', 'w-[80%]', 'w-[85%]', 'w-[90%]', 'w-[95%]', 'w-full'] as const
const H = ['h-0', 'h-[5%]', 'h-[10%]', 'h-[15%]', 'h-[20%]', 'h-[25%]', 'h-[30%]', 'h-[35%]', 'h-[40%]', 'h-[45%]', 'h-[50%]', 'h-[55%]', 'h-[60%]', 'h-[65%]', 'h-[70%]', 'h-[75%]', 'h-[80%]', 'h-[85%]', 'h-[90%]', 'h-[95%]', 'h-full'] as const

/** Bậc 0…20 (mỗi bậc 5 %); có giá trị > 0 thì ít nhất bậc 1 để còn thấy vạch. */
export function step(percent: number): number {
  if (!Number.isFinite(percent) || percent <= 0) return 0
  return Math.max(1, Math.min(20, Math.round(percent / 5)))
}
export const widthClass = (percent: number) => W[step(percent)]!
export const heightClass = (percent: number) => H[step(percent)]!

/** Màu theo tỉ lệ phủ ca: ≥ 80 % xanh, ≥ 50 % vàng, dưới thì đỏ (như trang cũ). */
export const coverTone = (percent: number) => (percent >= 80 ? 'bg-success' : percent >= 50 ? 'bg-warning' : 'bg-destructive')

/** Phút → "1h05" / "45 phút" / "—". */
export function minutesText(m: number): string {
  if (!(m > 0)) return '—'
  return m >= 60 ? `${Math.floor(m / 60)}h${String(m % 60).padStart(2, '0')}` : `${m} phút`
}

/** "2026-11-24" → "24/11 T3". */
export function dayLabel(ymd: string): string {
  const d = new Date(`${ymd}T00:00:00Z`)
  if (Number.isNaN(d.getTime())) return ymd
  return `${ymd.slice(8, 10)}/${ymd.slice(5, 7)} ${['CN', 'T2', 'T3', 'T4', 'T5', 'T6', 'T7'][d.getUTCDay()]}`
}

/** "2026-11-24 15:30:00" → "24/11 15:30"; rỗng → "Chưa có". */
export function lastOrderText(s: string): string {
  const m = /^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/.exec(s)
  return m ? `${m[3]}/${m[2]} ${m[4]}:${m[5]}` : 'Chưa có'
}

/** Cột khung giờ trang cũ vẽ: 6h…23h (giờ cửa hàng mở), chiều cao theo thao tác của giờ đông nhất. */
export function hourBars(byHour: readonly ActivityHour[], first = 6, last = 23) {
  const hours = byHour.filter((h) => h.hour >= first && h.hour <= last)
  const max = Math.max(1, ...hours.map((h) => h.events))
  return hours.map((h) => ({ ...h, eventsPct: (h.events / max) * 100, ordersPct: h.events > 0 ? (h.orders / max) * 100 : 0 }))
}

/** Bảng "các shop khác": 15 dòng đầu (bấm xem đủ), ghim dòng shop mình nếu nằm ngoài. Thanh dài theo giờ dùng. */
export function boardView(board: ActivityLogReport['board'], showAll: boolean, limit = 15) {
  const rows = showAll ? board.rows : board.rows.slice(0, limit)
  const maxMinutes = Math.max(1, board.rows[0]?.minutes ?? 1)
  const pinned = board.me && !rows.some((r) => r.mine) ? board.me : null
  return { rows, pinned, hidden: board.rows.length - rows.length, pct: (minutes: number) => (minutes / maxMinutes) * 100 }
}

/** Lớp màu của thẻ "Mức tương tác" theo bậc. */
export const BAND_TONE: Record<string, string> = {
  none: 'border-border bg-muted text-muted-foreground',
  low: 'border-warning/50 bg-warning/10 text-warning-foreground',
  mid: 'border-primary/40 bg-primary/10 text-primary',
  high: 'border-success/50 bg-success/10 text-success',
}
