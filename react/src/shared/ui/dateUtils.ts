// [2026-12-17 Võ Hoàng] Hàm ngày của ô ngày dùng chung (shared/ui/date.tsx): YYYY-MM-DD ↔ dd/mm/yyyy, tự chèn "/", kỳ nhanh như kế toán
// (PERIOD_PRESETS của apps/web/src/lib/format.ts) tính theo ngày làm việc của máy bán (đóng góp)

/* ── Ngày: YYYY-MM-DD ↔ dd/mm/yyyy ─────────────────────────────────────────────────────────────────────────────────────── */

const pad = (n: number) => String(n).padStart(2, '0')
/** Date (giờ máy) → YYYY-MM-DD. */
export const isoOf = (d: Date) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`
/** YYYY-MM-DD → dd/mm/yyyy ('' giữ ''). */
export const dmyOf = (v: string) => (/^\d{4}-\d{2}-\d{2}/.test(v) ? `${v.slice(8, 10)}/${v.slice(5, 7)}/${v.slice(0, 4)}` : '')
/** dd/mm/yyyy (đủ 10 ký tự, ngày có thật) → YYYY-MM-DD; sai → null. */
export function parseDmy(s: string): string | null {
  const m = s.trim().match(/^(\d{2})\/(\d{2})\/(\d{4})$/)
  if (!m) return null
  const [d, mo, y] = [Number(m[1]), Number(m[2]), Number(m[3])]
  const dt = new Date(y, mo - 1, d)
  return dt.getFullYear() === y && dt.getMonth() === mo - 1 && dt.getDate() === d ? isoOf(dt) : null
}
/** Gõ số → tự chèn "/": "1712" → "17/12", "17122026" → "17/12/2026". Có "/" do người gõ thì giữ nguyên. */
export function maskDmy(raw: string): string {
  if (raw.includes('/')) return raw.slice(0, 10)
  const d = raw.replace(/\D/g, '').slice(0, 8)
  return [d.slice(0, 2), d.slice(2, 4), d.slice(4, 8)].filter(Boolean).join('/')
}

/* ── Kỳ nhanh (như PERIOD_PRESETS của kế toán), tính theo `today` ──────────────────────────────────────────────────────── */

export type DatePreset = { key: string; label: string; range: (today: string) => [string, string] }
const at = (today: string) => new Date(`${today}T00:00:00`)
const monthRange = (y: number, m: number, months = 1): [string, string] => [isoOf(new Date(y, m, 1)), isoOf(new Date(y, m + months, 0))]

export const DATE_PRESETS: DatePreset[] = [
  { key: 'today', label: 'Hôm nay', range: (t) => [t, t] },
  { key: 'yesterday', label: 'Hôm qua', range: (t) => { const d = at(t); d.setDate(d.getDate() - 1); return [isoOf(d), isoOf(d)] } },
  { key: 'this-week', label: 'Tuần này', range: (t) => { const n = at(t); const d = new Date(n); d.setDate(n.getDate() - ((n.getDay() + 6) % 7)); return [isoOf(d), t] } },
  { key: 'this-month', label: 'Đầu tháng đến nay', range: (t) => [`${t.slice(0, 7)}-01`, t] },
  { key: 'full-month', label: 'Cả tháng này', range: (t) => { const n = at(t); return monthRange(n.getFullYear(), n.getMonth()) } },
  { key: 'last-month', label: 'Tháng trước', range: (t) => { const n = at(t); return monthRange(n.getFullYear(), n.getMonth() - 1) } },
  { key: 'this-quarter', label: 'Đầu quý đến nay', range: (t) => { const n = at(t); return [isoOf(new Date(n.getFullYear(), Math.floor(n.getMonth() / 3) * 3, 1)), t] } },
  { key: 'full-quarter', label: 'Cả quý này', range: (t) => { const n = at(t); return monthRange(n.getFullYear(), Math.floor(n.getMonth() / 3) * 3, 3) } },
  { key: 'last-quarter', label: 'Quý trước', range: (t) => { const n = at(t); return monthRange(n.getFullYear(), Math.floor(n.getMonth() / 3) * 3 - 3, 3) } },
  { key: 'this-year', label: 'Đầu năm đến nay', range: (t) => [`${t.slice(0, 4)}-01-01`, t] },
  { key: 'full-year', label: 'Cả năm nay', range: (t) => [`${t.slice(0, 4)}-01-01`, `${t.slice(0, 4)}-12-31`] },
  { key: 'last-year', label: 'Năm trước', range: (t) => { const y = Number(t.slice(0, 4)) - 1; return [`${y}-01-01`, `${y}-12-31`] } },
]
/** Kỳ nhanh khớp đúng khoảng (để tô đậm); không khớp → undefined. */
export const presetOf = (from: string, to: string, today: string) =>
  DATE_PRESETS.find((p) => { const [a, b] = p.range(today); return a === from && b === to })
