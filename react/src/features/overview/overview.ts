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
