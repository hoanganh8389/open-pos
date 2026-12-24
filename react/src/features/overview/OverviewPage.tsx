import { useMemo, useState } from 'react'
import { formatVnd } from '@tgs/pos-core'
import { useBootstrap } from '@/application/useBootstrap'
import { useDashboard } from '@/api/hooks/backoffice'
import { TableBody, TableCell, TableFooter, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { localBusinessDate } from '@/features/checkout/checkout'
import { cn } from '@/lib/utils'
import { downloadXlsx, fileStamp } from '@/shared/excel'
import { filterByColumns, type ColumnFilters } from '@/shared/table/columnFilter'
import { ColumnFilterInput } from '@/shared/table/ColumnFilterInput'
import { RefreshButton } from '@/shared/ui/actions'
import { ExcelExportButton } from '@/shared/ui/ExcelExportButton'
import { heightClass, widthClass } from '@/shared/ui/bars'
import { DataTable, DateRange, EmptyRow, PageShell, Section, Stat } from '@/shared/ui/page'
import { PageState } from '@/shared/ui/states'
import {
  COMPARE_LABEL,
  PRODUCT_FILTER_COLUMNS,
  channelRows,
  compareRange,
  hourLabel,
  hours24,
  paymentRows,
  peakHour,
  productRows,
  productSheetRows,
  salesRows,
  type ChannelRow,
  type CompareMode,
  type HourBar,
  type MoneyRow,
} from './overview'

// Thống kê bán hàng của chi nhánh giống POS cũ (pos-dashboard.php): lọc ngày; hai bảng tiền "Kết quả bán hàng" và "Tiền thanh
// toán"; biểu đồ "Khung giờ đông khách" (24 cột: số đơn, doanh thu từng giờ, giờ cao điểm); "Thống kê sản phẩm" lọc theo cột,
// Xuất Excel. Thêm ô số (số đơn, khuyến mãi, thuế), theo nguồn bán và CTKM vì module có sẵn.

function MoneyTable({ rows }: { rows: MoneyRow[] }) {
  return (
    <div className="divide-y text-sm">
      {rows.map((r) => (
        <div key={r.key} className={cn('flex items-baseline justify-between gap-3 py-1.5', r.tone === 'total' && 'text-base font-semibold')}>
          <span className={cn(r.tone === 'muted' && 'text-muted-foreground')}>{r.label}</span>
          <strong
            className={cn(
              'whitespace-nowrap',
              r.tone === 'minus' && 'text-destructive',
              r.tone === 'total' && 'text-success',
              r.tone === 'muted' && 'font-normal text-muted-foreground',
            )}
          >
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
                  className={cn(
                    'w-full rounded-t bg-primary transition-opacity',
                    heightClass((b.orders / max) * 100),
                    hover !== null && hover !== b.hour && 'opacity-50',
                    b.orders === 0 && 'bg-transparent',
                  )}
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

// [2026-11-30 03:50 PM Võ Hoàng] NT-BH-075 T6: số chính là thuần (đã trừ trả hàng theo kênh) — Hoàng chốt 30/11 (đóng góp)
// [2026-11-30 03:07 PM Võ Hoàng] NT-BH-075: khối "Theo kênh" thay "Theo nguồn bán" — doanh thu, số đơn, đơn TB, tỷ trọng, so kỳ; chỉ shop đang đăng nhập, không giá vốn (đóng góp)
const dm = (d: string) => `${d.slice(8, 10)}/${d.slice(5, 7)}/${d.slice(0, 4)}`

function Change({ row }: { row: ChannelRow }) {
  if (row.change === null) return <span className="text-xs text-muted-foreground">{row.prevNet || !row.net ? '' : 'mới'}</span>
  const up = row.change > 0
  const down = row.change < 0
  return (
    <span className={cn('text-xs font-semibold', up && 'text-success', down && 'text-destructive', !up && !down && 'text-muted-foreground')}>
      {up ? '↑' : down ? '↓' : '→'} {Math.abs(row.change).toLocaleString('vi-VN')} %
    </span>
  )
}

/** Theo kênh của shop: thuần (doanh thu − trả hàng, như BH16) + thanh tỷ trọng, số đơn, đơn TB, trả hàng; dòng dưới = thuần kỳ so + mũi tên. Không giá vốn / lãi gộp (máy bán). */
function ChannelBlock({ rows, mode, onMode, prev }: { rows: ChannelRow[]; mode: CompareMode; onMode: (m: CompareMode) => void; prev: { from: string; to: string } }) {
  const max = Math.max(0, ...rows.map((r) => r.net))
  return (
    <Section
      title="Theo kênh"
      description={`Thuần theo kênh bán = doanh thu (gồm thuế) − trả hàng (theo kênh của đơn gốc), như BH16. So ${COMPARE_LABEL[mode].toLowerCase()} ${dm(prev.from)}–${dm(prev.to)}.`}
      actions={
        <select
          aria-label="So với"
          className="h-8 rounded-md border bg-background px-2 text-sm"
          value={mode}
          onChange={(e) => onMode(e.target.value as CompareMode)}
        >
          {(Object.keys(COMPARE_LABEL) as CompareMode[]).map((m) => (
            <option key={m} value={m}>
              {COMPARE_LABEL[m]}
            </option>
          ))}
        </select>
      }
    >
      {rows.length ? (
        <div className="divide-y text-sm">
          {rows.map((x) => (
            <div key={x.code} className="py-1.5" title={`${x.name}: doanh thu ${formatVnd(x.total)} − trả hàng ${formatVnd(x.returns)} = thuần ${formatVnd(x.net)} · ${x.orders} đơn · thuần kỳ so ${formatVnd(x.prevNet)} (${x.prevOrders} đơn)`}>
              <div className="flex justify-between gap-2">
                <span className="truncate">{x.name}</span>
                <span className="whitespace-nowrap">
                  {formatVnd(x.net)} <span className="text-muted-foreground">· {x.share === null ? '' : `${x.share.toLocaleString('vi-VN')} %`}</span>
                </span>
              </div>
              <div className="my-1 h-2 w-full rounded bg-muted/60">
                <div className={cn('h-2 rounded bg-primary', widthClass(max ? Math.max(0, x.net / max) * 100 : 0))} />
              </div>
              <div className="flex justify-between gap-2 text-xs text-muted-foreground">
                <span>
                  {x.orders} đơn · TB {x.avg === null ? '—' : formatVnd(x.avg)}
                  {x.returns ? ` · trả ${formatVnd(x.returns)}` : ''}
                </span>
                <span className="whitespace-nowrap">
                  kỳ so {formatVnd(x.prevNet)} <Change row={x} />
                </span>
              </div>
            </div>
          ))}
        </div>
      ) : (
        <p className="text-sm text-muted-foreground">Chưa có số liệu.</p>
      )}
    </Section>
  )
}

export default function OverviewPage() {
  const today = localBusinessDate()
  const [range, setRange] = useState({ from: today, to: today })
  const [cols, setCols] = useState<ColumnFilters>({})
  const dash = useDashboard(range.from, range.to)
  const d = dash.data
  const [mode, setMode] = useState<CompareMode>('month')
  const prevRange = useMemo(() => compareRange(range.from, range.to, mode), [range, mode])
  const prevDash = useDashboard(prevRange.from, prevRange.to)
  const channels = useMemo(() => (d ? channelRows(d, prevDash.data) : []), [d, prevDash.data])
  const boot = useBootstrap()
  const methods = useMemo(() => boot.data?.paymentMethods ?? [], [boot.data])
  const bars = useMemo(() => (d ? hours24(d.byHour) : []), [d])
  const peak = peakHour(bars)
  const products = useMemo(() => (d ? productRows(d) : []), [d])
  const shownProducts = useMemo(() => filterByColumns(products, PRODUCT_FILTER_COLUMNS, cols), [products, cols])
  const setCol = (key: string) => (value: string) => setCols((c) => ({ ...c, [key]: value }))

  // Xuất Excel qua ExcelExportButton: khoá bấm lặp trong lúc tạo tệp, báo khi không có dòng, báo lỗi chung khi hỏng.
  async function exportExcel() {
    await downloadXlsx(`thong-ke-san-pham-${range.from}-${range.to}-${fileStamp()}.xlsx`, 'Sản phẩm', productSheetRows(shownProducts), [5, 36, 16, 10, 14])
  }

  return (
    <PageShell
      title="Thống kê bán hàng"
      actions={
        <RefreshButton
          fetching={dash.isFetching}
          onClick={() => {
            void dash.refetch()
            void prevDash.refetch()
          }}
        />
      }
      filters={<DateRange from={range.from} to={range.to} onChange={(from, to) => setRange({ from, to })} />}
    >
      <PageState ready={!!d} error={dash.error} errorTitle="Không tải được số liệu thống kê" onRetry={() => void dash.refetch()}>
        {d && (
          <>
            <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
              <Stat label="Số đơn" value={d.orderCount} money={false} />
              <Stat label="Khuyến mãi" value={d.promoDiscount} />
              <Stat label="Thuế GTGT" value={d.taxTotal} />
              <Stat label="Phiếu hoàn" value={d.returnCount} money={false} tone={d.returnCount ? 'bad' : undefined} />
            </div>
            <div className="grid gap-3 lg:grid-cols-2">
              <Section title="Kết quả bán hàng">
                <MoneyTable rows={salesRows(d)} />
              </Section>
              <Section title="Tiền thanh toán">
                <MoneyTable rows={paymentRows(d, methods)} />
              </Section>
            </div>
            <Section
              title="Khung giờ đông khách"
              actions={
                <span className="rounded-md border bg-muted/50 px-2 py-0.5 text-sm">
                  Giờ cao điểm: <strong>{peak ? `${hourLabel(peak.hour)} (${peak.orders} đơn)` : 'Chưa có dữ liệu'}</strong>
                </span>
              }
            >
              {peak ? <HourlyChart bars={bars} /> : <p className="text-sm text-muted-foreground">Chưa có đơn hàng trong khoảng thời gian đã chọn.</p>}
            </Section>
            <div className="grid gap-3 xl:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
              <Section
                title="Thống kê sản phẩm"
                description="Mặt hàng bán chạy nhất theo doanh thu (số lượng theo đơn vị nhỏ nhất)."
                actions={<ExcelExportButton hasRows={shownProducts.length > 0} emptyMessage="Không có mặt hàng nào để xuất." download={exportExcel} />}
              >
                <DataTable framed={false}>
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
                      <EmptyRow colSpan={5}>{products.length ? 'Không có mặt hàng khớp bộ lọc cột.' : 'Chưa có số liệu.'}</EmptyRow>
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
                </DataTable>
              </Section>
              <div className="flex flex-col gap-3">
                <ChannelBlock rows={channels} mode={mode} onMode={setMode} prev={prevRange} />
                <Section title="Chương trình khuyến mãi">
                  {d.byPromotion.length ? (
                    <DataTable framed={false}>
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
                    </DataTable>
                  ) : (
                    <p className="text-sm text-muted-foreground">Chưa có đơn áp khuyến mãi.</p>
                  )}
                </Section>
              </div>
            </div>
          </>
        )}
      </PageState>
    </PageShell>
  )
}
