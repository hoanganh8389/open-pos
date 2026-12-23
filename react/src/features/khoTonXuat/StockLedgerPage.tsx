// [2026-11-25 Võ Hoàng] Màn Sổ kho theo mặt hàng (thay pos-stock-ledger.php, số liệu sổ kho website như trang cũ) (đóng góp)
// [2026-11-28 Võ Hoàng] Nối kế toán: số liệu lấy MH24 của kế toán (api/soKhoKetoan.ts), không lấy sổ kho website nữa (đóng góp)
// [2026-12-17 Võ Hoàng] Tách theo kho (chốt 17/12, cách A): mỗi mã × kho một dòng, cột Kho + ô chọn kho (mặc định tất cả kho) — số
//   dòng "Kho bán" khớp tồn màn bán; không đọc được danh sách kho thì như cũ (cả chi nhánh, không cột Kho) (đóng góp)
import { useLinkedDateRange } from '@/shared/ui/useLinkedDateRange'
import { useMemo, useState } from 'react'
import { useMatch, useNavigate } from 'react-router-dom'
import type { LedgerRow } from '@/api/khoTonXuat'
import { useLedger } from '@/api/hooks/khoTonXuat'
import { ketoanLedgerReady } from '@/api/soKhoKetoan'
import { sortBySkuKho } from '@/api/khoTheoKho'
import { Badge } from '@/components/ui/badge'
import { TableBody, TableCell, TableFooter, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { localBusinessDate } from '@/features/checkout/checkout'
import { pageTabs } from '@/features/sale/legacy/pageTabs'
import { downloadXlsx, fileStamp } from '@/shared/excel'
import { filterByColumns, type ColumnFilters } from '@/shared/table/columnFilter'
import { GridSortHeader } from '@/shared/table/GridSortHeader'
import { sortRows, useGridSort } from '@/shared/table/grid'
import { ColumnFilterInput } from '@/shared/table/ColumnFilterInput'
import { RefreshButton } from '@/shared/ui/actions'
import { ExcelExportButton } from '@/shared/ui/ExcelExportButton'
import { DataTable, DateRange, EmptyRow, PageShell, Select } from '@/shared/ui/page'
import { PageState } from '@/shared/ui/states'
import { hasKho, khoText, LEDGER_COLUMNS, LEDGER_FILTER_COLUMNS, ledgerSheetRows, ledgerTotals, num } from './khoRows'
import { stockCardTarget } from './stockCardTarget'

// Như trang cũ (partials/pos-bctk-sales-report.php loại ledger + pos-bctk-reports.js): khoảng ngày (mặc định hôm nay, nút Hôm nay),
// mỗi mã một dòng — tồn đầu, nhập / nhập khách trả / nhập nội bộ, xuất nội bộ / bán / trả / điều chỉnh, SL điều chỉnh ±, khác, tồn cuối,
// chân bảng cộng, "Kho đang xem", xếp theo mã hàng, Xuất Excel. Bấm một dòng → mở Thẻ kho chi tiết đã chọn sẵn mã (tab mới trong
// máy bán, như trang cũ). Ô tìm của trang cũ (mã, tên, ĐVT) thay bằng lọc từng cột ngay trên máy.

const sortColumns = [
  ...LEDGER_FILTER_COLUMNS,
  ...LEDGER_COLUMNS.map(({ key }) => ({ key, value: (row: LedgerRow) => Number(row[key]) || 0 })),
]

export default function StockLedgerPage() {
  const today = localBusinessDate()
  const [range, setRange] = useLinkedDateRange({ from: today, to: today })
  const [cols, setCols] = useState<ColumnFilters>({})
  const [kho, setKho] = useState('')
  const ledger = useLedger(range)
  const navigate = useNavigate()
  // Trong máy bán (trang chính /pos/) các màn mở thành tab; mở thẳng /pos/stock-ledger thì chuyển trang.
  const inSaleScreen = useMatch({ path: '/', end: true }) !== null
  const khos = ledger.data?.khos ?? []
  const all = useMemo(() => sortBySkuKho(ledger.data?.rows ?? [], ledger.data?.khos), [ledger.data])
  const byKho = hasKho(all)
  const { sort, onSort } = useGridSort()
  const rows = useMemo(
    () => sortRows(filterByColumns(kho ? all.filter((r) => r.kho === kho) : all, LEDGER_FILTER_COLUMNS, cols), sortColumns, sort),
    [all, kho, cols, sort],
  )
  const extra = byKho ? 1 : 0
  const totals = useMemo(() => ledgerTotals(rows), [rows])
  const setCol = (key: string) => (value: string) => setCols((c) => ({ ...c, [key]: value }))

  function openCard(sku: string) {
    if (inSaleScreen) {
      stockCardTarget.set(sku, range)
      pageTabs.open('Thẻ kho chi tiết', { route: 'stock-card' })
    } else {
      navigate('/stock-card?' + new URLSearchParams({ sku, ...range }))
    }
  }

  async function exportExcel() {
    // Rỗng / lỗi: ExcelExportButton báo (như main: "Không có dòng nào để xuất." / "Không xuất được Excel.").
    await downloadXlsx(`so-kho-theo-mat-hang-${range.from}-${range.to}-${fileStamp()}.xlsx`, 'Sổ kho', ledgerSheetRows(rows),
      [6, 14, 40, ...(byKho ? [24] : []), ...LEDGER_COLUMNS.map(() => 11), 8])
  }

  return (
    <PageShell
      title="Sổ kho theo mặt hàng"
      note={ketoanLedgerReady() ? 'Số liệu sổ kho của kế toán (như MH24). Bấm một dòng để xem thẻ kho chi tiết của mã hàng.' : 'Bấm một dòng để xem thẻ kho chi tiết của mã hàng.'}
      actions={
        <>
          <RefreshButton fetching={ledger.isFetching} onClick={() => void ledger.refetch()} />
          <ExcelExportButton hasRows={rows.length > 0} emptyMessage="Không có dòng nào để xuất." download={exportExcel} />
        </>
      }
      filters={
        <>
          <DateRange from={range.from} to={range.to} today={today} onChange={(from, to) => setRange({ from, to })} />
          {ledger.data?.shop && (
            <span className="text-sm">
              {byKho ? 'Cửa hàng' : 'Kho đang xem'} <b>{ledger.data.shop}</b>
            </span>
          )}
          {byKho && (
            <label className="flex items-center gap-2 text-sm">
              Kho
              <Select aria-label="Chọn kho" value={kho} onChange={(e) => setKho(e.target.value)}>
                <option value="">Tất cả kho</option>
                {khos.map((w) => (
                  <option key={w.code} value={w.code}>{khoText({ kho: w.code, kho_ten: all.find((r) => r.kho === w.code)?.kho_ten ?? w.name })}</option>
                ))}
              </Select>
            </label>
          )}
          <Badge variant="secondary" className="ml-auto">{new Set(rows.map((r) => r.sku)).size.toLocaleString('vi-VN')} mặt hàng</Badge>
        </>
      }
    >
      <PageState
        ready={!!ledger.data}
        error={ledger.error}
        errorTitle="Không tải được sổ kho"
        onRetry={() => void ledger.refetch()}
        loadingText="Đang tải dữ liệu…"
        empty={all.length === 0}
        emptyText="Không có dữ liệu."
      >
        <DataTable>
          <TableHeader>
            <TableRow>
              <TableHead className="w-12 text-right">STT</TableHead>
              <GridSortHeader column="sku" sort={sort} onSort={onSort}>Mã hàng</GridSortHeader>
              <GridSortHeader column="ten" sort={sort} onSort={onSort}>Tên hàng</GridSortHeader>
              {byKho && <GridSortHeader column="kho" sort={sort} onSort={onSort} title="Kho bán = kho màn bán hàng trừ tồn; kho khuyến mại = hàng quà tặng">Kho</GridSortHeader>}
              {LEDGER_COLUMNS.map((c) => (
                <GridSortHeader key={c.key} column={c.key} sort={sort} onSort={onSort} className="text-right" title={'hint' in c ? c.hint : undefined}>{c.label}</GridSortHeader>
              ))}
              <GridSortHeader column="dvt" sort={sort} onSort={onSort}>ĐVT CB</GridSortHeader>
            </TableRow>
            <TableRow className="hover:bg-transparent">
              <TableHead />
              <TableHead><ColumnFilterInput label="Lọc mã hàng" value={cols.sku} onChange={setCol('sku')} /></TableHead>
              <TableHead><ColumnFilterInput label="Lọc tên hàng" value={cols.ten} onChange={setCol('ten')} /></TableHead>
              {byKho && <TableHead><ColumnFilterInput label="Lọc kho" value={cols.kho} onChange={setCol('kho')} /></TableHead>}
              <TableHead colSpan={LEDGER_COLUMNS.length} />
              <TableHead><ColumnFilterInput label="Lọc ĐVT" value={cols.dvt} onChange={setCol('dvt')} /></TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {rows.length === 0 && <EmptyRow colSpan={LEDGER_COLUMNS.length + 4 + extra}>Không có dòng khớp bộ lọc cột.</EmptyRow>}
            {rows.map((r, i) => (
              <TableRow key={`${r.sku}|${r.kho ?? ''}`} className="cursor-pointer" tabIndex={0} title="Bấm để xem thẻ kho chi tiết"
                onClick={() => openCard(r.sku)}
                onKeyDown={(e) => {
                  if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault()
                    openCard(r.sku)
                  }
                }}>
                <TableCell className="text-right text-muted-foreground">{i + 1}</TableCell>
                <TableCell className="font-medium">{r.sku}</TableCell>
                <TableCell>{r.ten}</TableCell>
                {byKho && <TableCell className="whitespace-nowrap">{khoText(r)}</TableCell>}
                {LEDGER_COLUMNS.map((c) => (
                  <TableCell key={c.key} className="text-right">{num(r[c.key])}</TableCell>
                ))}
                <TableCell>{r.dvt}</TableCell>
              </TableRow>
            ))}
          </TableBody>
          {rows.length > 0 && (
            <TableFooter>
              <TableRow>
                <TableCell colSpan={3 + extra}>{kho ? 'Tổng cộng (kho đang chọn)' : 'Tổng cộng'}</TableCell>
                {LEDGER_COLUMNS.map((c) => (
                  <TableCell key={c.key} className="text-right">{num(totals[c.key])}</TableCell>
                ))}
                <TableCell />
              </TableRow>
            </TableFooter>
          )}
        </DataTable>
      </PageState>
    </PageShell>
  )
}
