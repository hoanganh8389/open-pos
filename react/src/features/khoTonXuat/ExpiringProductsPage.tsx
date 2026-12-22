// [2026-12-22] Màn "Theo dõi sản phẩm" (thay trang PHP pos-expiring.php + bảng chung pos-smart-grid / pos-table-excel-tools).
// Số liệu: REST tgs-pos/v1/expiring-products — cùng hàm dữ liệu AJAX tgs_pos_get_expiring_products của trang cũ.
// Giữ đủ chức năng trang cũ: Bộ lọc HSD (Tất cả / Có HSD, gọi lại máy chủ), Làm mới, Xóa bộ lọc cột (kể cả nhóm), nhóm hàng chiến lược
// chọn nhiều có số sản phẩm, chip Tổng SKU / Có theo dõi / Không theo dõi / Tổng hàng, "Cập nhật lúc", 7 cột + lọc từng cột, sắp xếp
// theo tiêu đề, chân bảng, Xuất Excel các dòng đang hiện, hộp chi tiết theo mốc HSD. Không có thao tác ghi.
import { useMemo, useState } from 'react'
import { Eraser, Search } from 'lucide-react'
import type { ExpiringProduct, HsdFilter } from '@/api/expiringProducts'
import { useExpiringProducts } from '@/api/hooks/khoTonXuat'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { TableBody, TableCell, TableFooter, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { localBusinessDate } from '@/core/businessDate'
import { cn } from '@/lib/utils'
import { downloadXlsx } from '@/shared/excel'
import { ColumnFilterInput } from '@/shared/table/ColumnFilterInput'
import { filterByColumns, type ColumnFilters } from '@/shared/table/columnFilter'
import { GridSortHeader } from '@/shared/table/GridSortHeader'
import { sortRows, useGridSort } from '@/shared/table/grid'
import { RefreshButton } from '@/shared/ui/actions'
import { ExcelExportButton } from '@/shared/ui/ExcelExportButton'
import { DataTable, EmptyRow, PageShell, Select } from '@/shared/ui/page'
import { GroupSidebar, ReportSplitLayout } from '@/shared/ui/reportLayout'
import { PageState } from '@/shared/ui/states'
import {
  EXPIRING_FILTER_COLUMNS, EXPIRING_SHEET_WIDTHS, EXPIRING_SORT_COLUMNS, daysMeta, detailRows, displayOrder, expiringFileName,
  expiringSheetRows, expiringTotals, filterGroups, groupOptions, hsdCell, num, price, type DaysTone,
} from './expiringRows'

const TONE: Record<DaysTone, string> = {
  critical: 'bg-destructive/10 text-destructive',
  warning: 'bg-warning/20 text-foreground',
  normal: 'bg-success/15 text-foreground',
}

function DaysBadge({ tone, children }: { tone: DaysTone; children: string }) {
  return <Badge variant="outline" data-tone={tone} className={cn('border-transparent', TONE[tone])}>{children}</Badge>
}

/** "Cập nhật lúc HH:MM - dd/mm/yyyy" theo giờ máy, như trang cũ. */
function updatedAt(ms: number): string {
  if (!ms) return ''
  const d = new Date(ms)
  const p = (n: number) => String(n).padStart(2, '0')
  return `Cập nhật lúc ${p(d.getHours())}:${p(d.getMinutes())} - ${p(d.getDate())}/${p(d.getMonth() + 1)}/${d.getFullYear()}`
}

export default function ExpiringProductsPage() {
  const [hsd, setHsd] = useState<HsdFilter>('all')
  const query = useExpiringProducts(hsd)
  const [groups, setGroups] = useState<string[]>([])
  const [cols, setCols] = useState<ColumnFilters>({})
  const [detail, setDetail] = useState<ExpiringProduct | null>(null)
  const { sort, onSort } = useGridSort()

  const all = useMemo(() => displayOrder(query.data?.products ?? []), [query.data])
  const options = useMemo(() => groupOptions(all), [all])
  // Nhóm không còn trong dữ liệu mới (đổi bộ lọc HSD) thì tự bỏ chọn, như trang cũ.
  const chosen = useMemo(() => groups.filter((g) => options.some((o) => o.name === g)), [groups, options])
  const rows = useMemo(
    () => sortRows(filterByColumns(filterGroups(all, chosen), EXPIRING_FILTER_COLUMNS, cols), EXPIRING_SORT_COLUMNS, sort),
    [all, chosen, cols, sort],
  )
  const totals = useMemo(() => expiringTotals(rows), [rows])
  const chosenSet = useMemo(() => new Set(chosen), [chosen])
  const groupItems = useMemo(
    () => options.map((o) => ({ key: o.name, label: o.name, count: o.count, ariaLabel: `Chọn nhóm ${o.name}` })),
    [options],
  )
  const setCol = (key: string) => (value: string) => setCols((c) => ({ ...c, [key]: value }))
  const filtered = chosen.length > 0 || Object.values(cols).some((v) => v.trim() !== '')

  function resetFilters() {
    setCols({})
    setGroups([])
  }

  async function exportExcel() {
    await downloadXlsx(expiringFileName(localBusinessDate()), 'Dữ liệu', expiringSheetRows(rows), EXPIRING_SHEET_WIDTHS)
  }

  return (
    <PageShell
      title="Theo dõi sản phẩm"
      note={query.data ? updatedAt(query.dataUpdatedAt) : 'Thống kê sản phẩm theo hạn dùng: lô / HSD, số ngày còn lại theo giờ cửa hàng.'}
      actions={
        <>
          <ExcelExportButton hasRows={rows.length > 0} emptyMessage="Không có sản phẩm nào để xuất." download={exportExcel} />
          <RefreshButton fetching={query.isFetching} onClick={() => void query.refetch()} />
        </>
      }
      filters={
        <>
          <label className="flex items-center gap-2 text-sm">
            Bộ lọc HSD
            <Select aria-label="Bộ lọc HSD" value={hsd} onChange={(e) => setHsd(e.target.value as HsdFilter)}>
              <option value="all">Tất cả</option>
              <option value="has_hsd">Có HSD</option>
            </Select>
          </label>
          <Button size="sm" variant="outline" onClick={resetFilters} disabled={!filtered}>
            <Eraser /> Xóa bộ lọc cột
          </Button>
          <div role="status" aria-label="Tổng hợp" className="ml-auto flex flex-wrap items-center gap-1.5">
            <Badge variant="secondary">Tổng SKU: {num(totals.products)}</Badge>
            <Badge variant="secondary">Có theo dõi: {num(totals.tracking)}</Badge>
            <Badge variant="secondary">Không theo dõi: {num(totals.nonTracking)}</Badge>
            <Badge variant="secondary">Tổng hàng: {num(totals.qty)}</Badge>
          </div>
        </>
      }
    >
      <ReportSplitLayout
        sidebar={
          <GroupSidebar
            title="Nhóm hàng chiến lược"
            items={groupItems}
            selected={chosenSet}
            onChange={(next) => setGroups([...next])}
            summary={chosen.length ? `${num(chosen.length)} nhóm đã chọn` : 'Chưa chọn (tất cả sản phẩm)'}
            searchLabel="Tìm nhóm hàng chiến lược"
            searchPlaceholder="Tìm nhóm..."
            listLabel="Danh sách nhóm hàng chiến lược"
            emptyText="Không có sản phẩm nào thuộc nhóm hàng chiến lược."
            loading={!query.data}
          />
        }
      >
        <PageState
          ready={!!query.data}
          error={query.error}
          errorTitle="Không tải được dữ liệu sản phẩm"
          onRetry={() => void query.refetch()}
          loadingText="Đang tổng hợp dữ liệu sản phẩm..."
          empty={all.length === 0}
          emptyText="Không có sản phẩm phù hợp bộ lọc đang chọn."
        >
          <DataTable>
            <TableHeader>
              <TableRow>
                <TableHead className="w-12 text-center">#</TableHead>
                <GridSortHeader column="sku" sort={sort} onSort={onSort}>SKU</GridSortHeader>
                <GridSortHeader column="product" sort={sort} onSort={onSort}>Sản phẩm</GridSortHeader>
                <GridSortHeader column="price" sort={sort} onSort={onSort} className="text-right">Giá</GridSortHeader>
                <GridSortHeader column="quantity" sort={sort} onSort={onSort} className="text-right" title="Tổng số lượng các lô / mốc HSD">SL</GridSortHeader>
                <GridSortHeader column="maxqty" sort={sort} onSort={onSort} className="text-right">Tồn max</GridSortHeader>
                <GridSortHeader column="expiry" sort={sort} onSort={onSort} title="HSD sớm nhất; màu theo số ngày còn lại (≤ 7 ngày đỏ, ≤ 15 ngày vàng)">HSD</GridSortHeader>
              </TableRow>
              <TableRow className="hover:bg-transparent">
                <TableHead />
                <TableHead><ColumnFilterInput label="Lọc SKU" placeholder="Lọc SKU" value={cols.sku} onChange={setCol('sku')} /></TableHead>
                <TableHead><ColumnFilterInput label="Lọc tên sản phẩm" placeholder="Lọc tên sản phẩm" value={cols.product} onChange={setCol('product')} /></TableHead>
                <TableHead><ColumnFilterInput label="Lọc giá bán" placeholder="Lọc giá bán" value={cols.price} onChange={setCol('price')} /></TableHead>
                <TableHead><ColumnFilterInput label="Lọc số lượng" placeholder="Lọc số lượng" value={cols.quantity} onChange={setCol('quantity')} /></TableHead>
                <TableHead><ColumnFilterInput label="Lọc tồn max" placeholder="Lọc tồn max" value={cols.maxqty} onChange={setCol('maxqty')} /></TableHead>
                <TableHead><ColumnFilterInput label="Lọc HSD" placeholder="Lọc HSD" value={cols.expiry} onChange={setCol('expiry')} /></TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {rows.length === 0 && <EmptyRow colSpan={7}>Không có sản phẩm phù hợp bộ lọc đang chọn.</EmptyRow>}
              {rows.map((p, i) => {
                const cell = hsdCell(p)
                return (
                  <TableRow key={`${p.product_id}|${p.sku}`}>
                    <TableCell className="text-center text-muted-foreground">{i + 1}</TableCell>
                    <TableCell className="font-medium">{p.sku || '—'}</TableCell>
                    <TableCell>{p.product_name}</TableCell>
                    <TableCell className="text-right whitespace-nowrap">{price(p.sale_price)}</TableCell>
                    <TableCell className="text-right">
                      <span className="inline-flex items-center gap-1.5">
                        <span className="font-semibold">{num(Number(p.total_qty) || 0)}</span>
                        <Button size="icon-xs" variant="outline" aria-label={`Xem chi tiết hạn dùng ${p.product_name}`} title="Xem chi tiết hạn dùng"
                          onClick={() => setDetail(p)}>
                          <Search />
                        </Button>
                      </span>
                    </TableCell>
                    <TableCell className="text-right">{num(Number(p.max_qty) || 0)}</TableCell>
                    <TableCell><DaysBadge tone={cell.tone}>{cell.text}</DaysBadge></TableCell>
                  </TableRow>
                )
              })}
            </TableBody>
            {rows.length > 0 && (
              <TableFooter>
                <TableRow>
                  <TableCell colSpan={4} data-testid="tong-dong">{num(totals.products)} sản phẩm</TableCell>
                  <TableCell className="text-right" data-testid="tong-sl">{num(totals.qty)}</TableCell>
                  <TableCell className="text-right" data-testid="tong-max">{num(totals.max)}</TableCell>
                  <TableCell />
                </TableRow>
              </TableFooter>
            )}
          </DataTable>
        </PageState>
      </ReportSplitLayout>

      <Dialog open={detail !== null} onOpenChange={(open) => !open && setDetail(null)}>
        <DialogContent restoreFocus className="max-h-[85vh] overflow-auto sm:max-w-lg">
          {detail && <ExpiryDetail product={detail} />}
        </DialogContent>
      </Dialog>
    </PageShell>
  )
}

/** Hộp chi tiết hạn dùng (openDetailModal cũ): loại, tên, tổng số lượng trên số mốc HSD, từng mốc cộng số lượng + nhãn số ngày. */
function ExpiryDetail({ product }: { product: ExpiringProduct }) {
  const rows = detailRows(product)
  const total = rows.reduce((s, r) => s + r.quantity, 0)
  return (
    <>
      <DialogHeader>
        <p className="text-xs font-semibold tracking-wider text-muted-foreground uppercase">{product.is_tracking ? 'Có theo dõi' : 'Không theo dõi'}</p>
        <DialogTitle>{product.product_name || 'Chi tiết hạn dùng'}</DialogTitle>
        <DialogDescription>
          <b>{num(total)} sản phẩm</b> trên <b>{num(rows.length)} mốc HSD</b>
        </DialogDescription>
      </DialogHeader>
      {rows.length === 0 ? (
        <p className="text-sm text-muted-foreground">Không có dữ liệu chi tiết.</p>
      ) : (
        <ul aria-label="Các mốc hạn dùng" className="flex flex-col gap-2">
          {rows.map((r) => {
            const meta = daysMeta(r.days)
            return (
              <li key={r.key} className="flex items-start justify-between gap-3 rounded-lg border p-3">
                <div>
                  <p className="text-sm font-semibold">Hạn dùng: {r.exp || 'Không HSD'}</p>
                  <p className="text-sm text-muted-foreground">Số lượng: <b className="text-foreground">{num(r.quantity)}</b></p>
                </div>
                <DaysBadge tone={meta.tone}>{meta.text}</DaysBadge>
              </li>
            )
          })}
        </ul>
      )}
    </>
  )
}
