import { toVnd } from '@tgs/pos-core'
import type { Dashboard, PaymentMethod } from '@/api/types'
import type { SheetCell } from '@/shared/excel'
import type { FilterColumn } from '@/shared/table/columnFilter'

// Số liệu màn Thống kê bán hàng giống POS cũ (pos-dashboard.php + assets/js/pos-stats-dashboard.js): hai bảng tiền "Kết quả bán
// hàng" / "Tiền thanh toán", bảng "Thống kê sản phẩm" lọc theo cột, biểu đồ "Khung giờ đông khách" 24 cột.

export type MoneyRow = { key: string; label: string; value: number; tone?: 'minus' | 'total' | 'muted' }

/** Kết quả bán hàng: Tổng tiền bán hàng − Trừ hàng trả lại = Tổng doanh thu. */
export function salesRows(d: Dashboard): MoneyRow[] {
  return [
    { key: 'orders', label: 'Tổng tiền bán hàng', value: d.total },
    { key: 'returns', label: `Trừ hàng trả lại (${d.returnCount} phiếu)`, value: d.returnTotal, tone: 'minus' },
    { key: 'net', label: 'Tổng doanh thu', value: d.net, tone: 'total' },
  ]
}

/**
 * Tiền thanh toán: từng hình thức đã thu (tiền mặt, QR, thẻ, voucher…); bán ghi nợ (thu sau) hiện riêng, không cộng vào tiền
 * thực nhận; trừ tiền đã trả khách khi hoàn = Tiền thực nhận.
 */
export function paymentRows(d: Dashboard, methods: readonly PaymentMethod[]): MoneyRow[] {
  const isCredit = (code: string) => code === 'credit' || methods.find((m) => m.code === code)?.kind === 'credit'
  const paid = d.byPayment.filter((p) => !isCredit(p.method))
  const credit = d.byPayment.filter((p) => isCredit(p.method))
  const received = paid.reduce((s, p) => s + p.amount, 0)
  return [
    ...paid.map((p) => ({ key: p.method, label: `${p.name} đã thu`, value: p.amount })),
    ...credit.map((p): MoneyRow => ({ key: p.method, label: `${p.name} (chưa thu)`, value: p.amount, tone: 'muted' })),
    { key: 'refund', label: 'Trừ tiền đã trả khách', value: d.returnTotal, tone: 'minus' },
    { key: 'received', label: 'Tiền thực nhận', value: received - d.returnTotal, tone: 'total' },
  ]
}

export type HourBar = { hour: number; orders: number; total: number }

/** Đủ 24 giờ (giờ không có đơn = 0) cho biểu đồ cột như POS cũ. */
export function hours24(byHour: Dashboard['byHour']): HourBar[] {
  return Array.from({ length: 24 }, (_, hour) => {
    const h = byHour.find((x) => x.hour === hour)
    return { hour, orders: h?.orders ?? 0, total: h?.total ?? 0 }
  })
}

/** Giờ cao điểm: nhiều đơn nhất, bằng nhau thì nhiều tiền hơn; không có đơn → null. */
export function peakHour(bars: readonly HourBar[]): HourBar | null {
  let best: HourBar | null = null
  for (const b of bars) if (b.orders > 0 && (!best || b.orders > best.orders || (b.orders === best.orders && b.total > best.total))) best = b
  return best
}

export const hourLabel = (h: number) => `${String(h).padStart(2, '0')}:00–${String(h + 1).padStart(2, '0')}:00`

export type ProductRow = { index: number; sku: string; name: string; qty: number; total: number }

export const productRows = (d: Dashboard): ProductRow[] => d.topProducts.map((p, i) => ({ index: i + 1, sku: p.sku, name: p.name, qty: p.qty, total: p.total }))

export const PRODUCT_FILTER_COLUMNS: FilterColumn<ProductRow>[] = [
  { key: 'index', value: (r) => r.index, kind: 'number' },
  { key: 'name', value: (r) => r.name },
  { key: 'sku', value: (r) => r.sku },
  { key: 'qty', value: (r) => r.qty, kind: 'number' },
  { key: 'total', value: (r) => r.total, kind: 'number' },
]

export function productSheetRows(rows: readonly ProductRow[]): SheetCell[][] {
  return [
    ['#', 'Sản phẩm', 'SKU', 'Số lượng', 'Doanh thu'],
    ...rows.map((r) => [r.index, r.name, r.sku, r.qty, r.total]),
    ['', `Tổng ${rows.length} mặt hàng`, '', rows.reduce((s, r) => s + r.qty, 0), rows.reduce((s, r) => s + r.total, 0)],
  ]
}

// [2026-11-30 03:07 PM Võ Hoàng] NT-BH-075: khối "Theo kênh" — doanh thu, số đơn, đơn TB, tỷ trọng theo kênh của shop + so kỳ (cùng kỳ tháng trước mặc định / kỳ liền trước / cùng kỳ năm trước); không giá vốn (đóng góp)

export type CompareMode = 'month' | 'prev' | 'year'
export const COMPARE_LABEL: Record<CompareMode, string> = { month: 'Cùng kỳ tháng trước', prev: 'Kỳ liền trước', year: 'Cùng kỳ năm trước' }

const DAY = 86_400_000
const toMs = (d: string) => Date.parse(`${d}T00:00:00Z`)
const toDay = (ms: number) => new Date(ms).toISOString().slice(0, 10)
const monthLen = (y: number, m: number) => new Date(Date.UTC(y, m, 0)).getUTCDate()

/** Lùi `months` tháng: ngày không có ở tháng đích → ngày cuối tháng; ngày cuối tháng → ngày cuối tháng đích (cùng cách máy chủ BH16). */
function backMonths(date: string, months: number): string {
  const y = Number(date.slice(0, 4))
  const m = Number(date.slice(5, 7))
  const d = Number(date.slice(8, 10))
  const idx = y * 12 + (m - 1) - months
  const ty = Math.floor(idx / 12)
  const tm = (idx % 12) + 1
  const len = monthLen(ty, tm)
  const day = d === monthLen(y, m) ? len : Math.min(d, len)
  return `${ty}-${String(tm).padStart(2, '0')}-${String(day).padStart(2, '0')}`
}

/** Kỳ so sánh: cùng kỳ tháng trước / kỳ liền trước cùng số ngày / cùng kỳ năm trước. */
export function compareRange(from: string, to: string, mode: CompareMode): { from: string; to: string } {
  if (mode === 'prev') {
    const days = Math.round((toMs(to) - toMs(from)) / DAY) + 1
    const prevTo = toMs(from) - DAY
    return { from: toDay(prevTo - (days - 1) * DAY), to: toDay(prevTo) }
  }
  const n = mode === 'year' ? 12 : 1
  return { from: backMonths(from, n), to: backMonths(to, n) }
}

/** % thay đổi so kỳ so, 1 số lẻ; kỳ so = 0 → null (mới). */
export const pctChange = (cur: number, prev: number): number | null => (prev ? Math.round(((cur - prev) / Math.abs(prev)) * 1000) / 10 : null)

// [2026-11-30 03:50 PM Võ Hoàng] NT-BH-075 T6 (Hoàng chốt 30/11): khối "Theo kênh" hiện thuần = doanh thu − trả hàng theo kênh của đơn gốc, khớp BH16 (đóng góp)
export type ChannelRow = {
  code: string
  name: string
  orders: number
  /** Doanh thu (gồm thuế, sau khuyến mại) của đơn hoàn tất trong kỳ. */
  total: number
  /** Tiền hoàn của phiếu trả trong kỳ, theo kênh của đơn gốc. */
  returns: number
  /** Thuần = doanh thu − trả hàng (số hiện chính, như BH16). */
  net: number
  /** Doanh thu ÷ số đơn; không đơn → null. */
  avg: number | null
  /** % thuần của kênh trong tổng thuần kỳ. */
  share: number | null
  prevOrders: number
  /** Thuần của kênh ở kỳ so. */
  prevNet: number
  /** % thay đổi thuần so kỳ so. */
  change: number | null
}

type SourceRow = Dashboard['bySaleSource'][number]
/** Thuần của một dòng kênh; máy chủ cũ chưa trả `net` / `returns` → doanh thu − 0. */
const netOf = (x: SourceRow | undefined) => (x ? (x.net ?? toVnd(x.total - (x.returns ?? 0))) : 0)

/**
 * Dòng theo kênh: số máy chủ trả (`bySaleSource` — doanh thu đơn hoàn tất gồm thuế, trả hàng theo kênh của đơn gốc, thuần) của kỳ xem và
 * kỳ so; kênh chỉ có ở kỳ so vẫn hiện (thuần 0, ↓ 100 %). Xếp thuần giảm dần.
 */
export function channelRows(cur: Dashboard, prev?: Dashboard | null): ChannelRow[] {
  const sum = cur.bySaleSource.reduce((s, x) => s + netOf(x), 0)
  const prevBy = new Map((prev?.bySaleSource ?? []).map((x) => [x.code, x]))
  const codes = [...new Set([...cur.bySaleSource.map((x) => x.code), ...prevBy.keys()])]
  return codes
    .map((code) => {
      const c = cur.bySaleSource.find((x) => x.code === code)
      const p = prevBy.get(code)
      const total = c?.total ?? 0
      const orders = c?.orders ?? 0
      const net = netOf(c)
      const prevNet = netOf(p)
      return {
        code,
        name: c?.name ?? p?.name ?? code,
        orders,
        total,
        returns: c?.returns ?? 0,
        net,
        avg: orders ? toVnd(total / orders) : null,
        share: sum ? Math.round((net / sum) * 1000) / 10 : null,
        prevOrders: p?.orders ?? 0,
        prevNet,
        change: pctChange(net, prevNet),
      }
    })
    .sort((a, b) => b.net - a.net || a.name.localeCompare(b.name, 'vi'))
}
