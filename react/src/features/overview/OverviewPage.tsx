import { useMemo, useState, type ReactNode } from 'react'
import { FileSpreadsheet } from 'lucide-react'
import { toast } from 'sonner'
import { formatVnd } from '@tgs/pos-core'
import { useBootstrap } from '@/api/hooks'
import { useDashboard } from '@/api/hooks/backoffice'
import { Button } from '@/components/ui/button'
import { Table, TableBody, TableCell, TableFooter, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { localBusinessDate } from '@/features/checkout/checkout'
import { cn } from '@/lib/utils'
import { downloadXlsx, fileStamp } from '@/shared/excel'
import { filterByColumns, type ColumnFilters } from '@/shared/table/columnFilter'
import { ColumnFilterInput } from '@/shared/table/ColumnFilterInput'
import { DateRange, Empty, PageShell, Stat } from '@/shared/ui/page'
import { PRODUCT_FILTER_COLUMNS, hourLabel, hours24, paymentRows, peakHour, productRows, productSheetRows, salesRows, type HourBar, type MoneyRow } from './overview'

// Thống kê bán hàng của chi nhánh giống POS cũ (pos-dashboard.php): lọc ngày; hai bảng tiền "Kết quả bán hàng" và "Tiền thanh
// toán"; biểu đồ "Khung giờ đông khách" (24 cột: số đơn, doanh thu từng giờ, giờ cao điểm); "Thống kê sản phẩm" lọc theo cột,
// Xuất Excel. Thêm ô số (số đơn, khuyến mãi, thuế), theo nguồn bán và CTKM vì module có sẵn.

function Block({ title, children, className, actions }: { title: string; children: ReactNode; className?: string; actions?: ReactNode }) {
  return (
    <section aria-label={title} className={cn('rounded-lg border bg-card p-3', className)}>
      <div className="mb-2 flex items-center gap-2">
        <h2 className="text-base font-semibold">{title}</h2>
        <div className="ml-auto flex items-center gap-2">{actions}</div>
      </div>
      {children}
    </section>
  )
}

function MoneyTable({ rows }: { rows: MoneyRow[] }) {
  return (
    <div className="divide-y text-sm">
      {rows.map((r) => (
        <div key={r.key} className={cn('flex items-baseline justify-between gap-3 py-1.5', r.tone === 'total' && 'text-base font-semibold')}>
          <span className={cn(r.tone === 'muted' && 'text-muted-foreground')}>{r.label}</span>
          <strong className={cn('whitespace-nowrap', r.tone === 'minus' && 'text-destructive', r.tone === 'total' && 'text-success', r.tone === 'muted' && 'font-normal text-muted-foreground')}>
            {r.tone === 'minus' && r.value ? '−' : ''}
            {formatVnd(r.value)}
          </strong>
        </div>
      ))}
    </div>
  )
}

/** Biểu đồ cột theo giờ (POS cũ .dashboard-hourly-chart): cao theo số đơn; trỏ / chọn cột xem số đơn, doanh thu. */
function HourlyChart({ bars }: { bars: HourBar[] }) {
  const [hover, setHover] = useState<number | null>(null)
  const max = Math.max(1, ...bars.map((b) => b.orders))
  const shown = hover === null ? null : bars[hover]
  return (
    <div>
      <p className="mb-2 h-5 text-sm text-muted-foreground" aria-live="polite">
        {shown ? `${hourLabel(shown.hour)} · ${shown.orders} đơn · ${formatVnd(shown.total)}` : 'Trỏ vào cột để xem số đơn, doanh thu của giờ đó.'}
      </p>
      <div className="overflow-x-auto">
        <div role="list" aria-label="Số đơn theo giờ" className="grid min-w-[40rem] grid-cols-[repeat(24,minmax(0,1fr))] items-end gap-1">
          {bars.map((b) => (
            <div
              key={b.hour}
              role="listitem"
              tabIndex={0}
              aria-label={`${hourLabel(b.hour)}: ${b.orders} đơn, ${formatVnd(b.total)}`}
              className="group flex min-w-0 cursor-default flex-col items-center gap-1 outline-none"
              onMouseEnter={() => setHover(b.hour)}
              onMouseLeave={() => setHover(null)}
              onFocus={() => setHover(b.hour)}
              onBlur={() => setHover(null)}
            >
              <span className="h-4 text-[0.7rem] font-semibold text-muted-foreground">{b.orders || ''}</span>
              <div className="flex h-40 w-full items-end rounded-t bg-muted/60">
                <div
                  className={cn('w-full rounded-t bg-primary transition-opacity', hover !== null && hover !== b.hour && 'opacity-50', b.orders === 0 && 'bg-transparent')}
                  style={{ height: `${(b.orders / max) * 100}%` }}
                />
              </div>
              <span className="text-[0.7rem] font-semibold group-focus-visible:underline">{b.hour}h</span>
            </div>
          ))}
        </div>
      </div>
    </div>
  )
}

export default function OverviewPage() {
  const today = localBusinessDate()
  const [range, setRange] = useState({ from: today, to: today })
  const [cols, setCols] = useState<ColumnFilters>({})
  const d = useDashboard(range.from, range.to).data
  const boot = useBootstrap()
  const methods = useMemo(() => boot.data?.paymentMethods ?? [], [boot.data])
  const bars = useMemo(() => (d ? hours24(d.byHour) : []), [d])
  const peak = peakHour(bars)
  const products = useMemo(() => (d ? productRows(d) : []), [d])
  const shownProducts = useMemo(() => filterByColumns(products, PRODUCT_FILTER_COLUMNS, cols), [products, cols])
  const setCol = (key: string) => (value: string) => setCols((c) => ({ ...c, [key]: value }))

  async function exportExcel() {
    if (!shownProducts.length) return toast.info('Không có mặt hàng nào để xuất.')
    try {
      await downloadXlsx(`thong-ke-san-pham-${range.from}-${range.to}-${fileStamp()}.xlsx`, 'Sản phẩm', productSheetRows(shownProducts), [5, 36, 16, 10, 14])
    } catch {
      toast.error('Không xuất được Excel.')
    }
  }

  return (
    <PageShell title="Thống kê bán hàng" actions={<DateRange from={range.from} to={range.to} onChange={(from, to) => setRange({ from, to })} />}>
      {!d ? (
        <Empty>Đang tải…</Empty>
      ) : (
        <>
          <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <Stat label="Số đơn" value={d.orderCount} money={false} />
            <Stat label="Khuyến mãi" value={d.promoDiscount} />
            <Stat label="Thuế GTGT" value={d.taxTotal} />
            <Stat label="Phiếu hoàn" value={d.returnCount} money={false} tone={d.returnCount ? 'bad' : undefined} />
          </div>
          <div className="grid gap-3 lg:grid-cols-2">
            <Block title="Kết quả bán hàng">
              <MoneyTable rows={salesRows(d)} />
            </Block>
            <Block title="Tiền thanh toán">
              <MoneyTable rows={paymentRows(d, methods)} />
            </Block>
          </div>
          <Block
            title="Khung giờ đông khách"
            actions={
              <span className="rounded-md border bg-muted/50 px-2 py-0.5 text-sm">
                Giờ cao điểm: <strong>{peak ? `${hourLabel(peak.hour)} (${peak.orders} đơn)` : 'Chưa có dữ liệu'}</strong>
              </span>
            }
          >
            {peak ? <HourlyChart bars={bars} /> : <p className="text-sm text-muted-foreground">Chưa có đơn hàng trong khoảng thời gian đã chọn.</p>}
          </Block>
          <div className="grid gap-3 xl:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
            <Block
              title="Thống kê sản phẩm"
              actions={
                <Button size="sm" variant="outline" onClick={() => void exportExcel()}>
                  <FileSpreadsheet /> Xuất Excel
                </Button>
              }
            >
              <p className="mb-2 text-xs text-muted-foreground">Mặt hàng bán chạy nhất theo doanh thu (số lượng theo đơn vị nhỏ nhất).</p>
              <div className="overflow-auto">
                <Table className="text-dense">
                  <TableHeader>
                    <TableRow>
                      <TableHead className="w-12">#</TableHead>
                      <TableHead>Sản phẩm</TableHead>
                      <TableHead>SKU</TableHead>
                      <TableHead className="text-right">Số lượng</TableHead>
                      <TableHead className="text-right">Doanh thu</TableHead>
                    </TableRow>
                    <TableRow className="hover:bg-transparent">
                      <TableHead>
                        <ColumnFilterInput label="Lọc #" value={cols.index} onChange={setCol('index')} />
                      </TableHead>
                      <TableHead>
                        <ColumnFilterInput label="Lọc sản phẩm" value={cols.name} onChange={setCol('name')} />
                      </TableHead>
                      <TableHead>
                        <ColumnFilterInput label="Lọc SKU" value={cols.sku} onChange={setCol('sku')} />
                      </TableHead>
                      <TableHead>
                        <ColumnFilterInput label="Lọc số lượng" value={cols.qty} onChange={setCol('qty')} />
                      </TableHead>
                      <TableHead>
                        <ColumnFilterInput label="Lọc doanh thu" value={cols.total} onChange={setCol('total')} />
                      </TableHead>
                    </TableRow>
                  </TableHeader>
                  <TableBody>
                    {shownProducts.length === 0 && (
                      <TableRow>
                        <TableCell colSpan={5} className="py-6 text-center text-muted-foreground">
                          {products.length ? 'Không có mặt hàng khớp bộ lọc cột.' : 'Chưa có số liệu.'}
                        </TableCell>
                      </TableRow>
                    )}
                    {shownProducts.map((p) => (
                      <TableRow key={p.sku}>
                        <TableCell>{p.index}</TableCell>
                        <TableCell className="max-w-80 truncate" title={p.name}>
                          {p.name}
                        </TableCell>
                        <TableCell className="font-mono">{p.sku}</TableCell>
                        <TableCell className="text-right">{p.qty.toLocaleString('vi-VN')}</TableCell>
                        <TableCell className="text-right">{formatVnd(p.total)}</TableCell>
                      </TableRow>
                    ))}
                  </TableBody>
                  <TableFooter>
                    <TableRow>
                      <TableCell colSpan={3}>{shownProducts.length} mặt hàng</TableCell>
                      <TableCell className="text-right">{shownProducts.reduce((s, p) => s + p.qty, 0).toLocaleString('vi-VN')}</TableCell>
                      <TableCell className="text-right">{formatVnd(shownProducts.reduce((s, p) => s + p.total, 0))}</TableCell>
                    </TableRow>
                  </TableFooter>
                </Table>
              </div>
            </Block>
            <div className="flex flex-col gap-3">
              <Block title="Theo nguồn bán">
                {d.bySaleSource.length ? (
                  <div className="divide-y text-sm">
                    {d.bySaleSource.map((x) => (
                      <div key={x.code} className="flex justify-between gap-2 py-1.5">
                        <span>{x.name}</span>
                        <span className="whitespace-nowrap">
                          {formatVnd(x.total)} <span className="text-muted-foreground">· {x.orders} đơn</span>
                        </span>
                      </div>
                    ))}
                  </div>
                ) : (
                  <p className="text-sm text-muted-foreground">Chưa có số liệu.</p>
                )}
              </Block>
              <Block title="Chương trình khuyến mãi">
                {d.byPromotion.length ? (
                  <Table className="text-dense">
                    <TableHeader>
                      <TableRow>
                        <TableHead>Chương trình</TableHead>
                        <TableHead className="text-right">Đơn</TableHead>
                        <TableHead className="text-right">Tiền giảm</TableHead>
                        <TableHead className="text-right">Quà</TableHead>
                      </TableRow>
                    </TableHeader>
                    <TableBody>
                      {d.byPromotion.map((p) => (
                        <TableRow key={p.promotionId}>
                          <TableCell className="max-w-56 truncate" title={p.name}>
                            <span className="font-mono">{p.code}</span> {p.name}
                          </TableCell>
                          <TableCell className="text-right">{p.orders}</TableCell>
                          <TableCell className="text-right">{formatVnd(p.discount)}</TableCell>
                          <TableCell className="text-right">{p.giftQty || ''}</TableCell>
                        </TableRow>
                      ))}
                    </TableBody>
                  </Table>
                ) : (
                  <p className="text-sm text-muted-foreground">Chưa có đơn áp khuyến mãi.</p>
                )}
              </Block>
            </div>
          </div>
        </>
      )}
    </PageShell>
  )
}
