// [2026-11-25 Võ Hoàng] Màn Báo cáo tồn kho (thay pos-stock-report.php, số liệu sổ kho website như trang cũ) (đóng góp)
// [2026-12-17 Võ Hoàng] Tách theo kho (chốt 17/12, cách A): mỗi mã × kho một dòng, cột Kho + ô chọn kho; tồn max / SL cần nhập chỉ ở
//   dòng kho bán. Không đọc được danh sách kho thì như cũ (cả chi nhánh, không cột Kho) (đóng góp)
import { useMemo, useState } from 'react'
import { ClipboardCheck, ListChecks } from 'lucide-react'
import { toast } from 'sonner'
import { khoTonXuat, type MovedItem, type StockRow } from '@/api/khoTonXuat'
import { useStockReport } from '@/api/hooks/khoTonXuat'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { TableBody, TableCell, TableFooter, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { localBusinessDate } from '@/features/checkout/checkout'
import { downloadXlsx, fileStamp } from '@/shared/excel'
import { filterByColumns, type ColumnFilters } from '@/shared/table/columnFilter'
import { GridSortHeader } from '@/shared/table/GridSortHeader'
import { sortRows, useGridSort } from '@/shared/table/grid'
import { ColumnFilterInput } from '@/shared/table/ColumnFilterInput'
import { ExportButton, RefreshButton } from '@/shared/ui/actions'
import { DataTable, DateRange, EmptyRow, PageShell, Select } from '@/shared/ui/page'
import { GroupSidebar, ReportSplitLayout } from '@/shared/ui/reportLayout'
import { PageState } from '@/shared/ui/states'
import { cn } from '@/lib/utils'
import { ketoanLedgerReady } from '@/api/soKhoKetoan'
import { sortBySkuKho } from '@/api/khoTheoKho'
import {
  STOCK_FILTER_COLUMNS, filterStock, groupOptions, hasKho, khoText, money, num, optNum, rangeLabel, specialFileName, specialSheetRows,
  stockSheetRows, stockTotals,
} from './khoRows'

// Như trang cũ (pos-stock-report.php + assets/js/pos-stock-report.js): tồn từng mã theo sổ kho của website (12 cột, chân bảng
// cộng), lọc theo nhóm hàng chiến lược (chọn nhiều, tìm tên nhóm, chọn tất cả), "Kiểm tổng cửa hàng" (lấy tồn mới nhất toàn bộ mã),
// "Kiểm đặc biệt" (khoảng ngày, mặc định hôm nay: LẤY LẠI tồn mới nhất + chỉ giữ mã có phát sinh ở sổ kho, tự tải Excel danh sách
// kiểm), "Xuất đầy đủ" (mọi cột). Thêm: lọc từng cột ngay trên máy (như các màn React khác). Cây nhóm nhiều cấp của trang cũ hiện
// thành danh sách phẳng (đường dẫn nhóm ghi kèm), ô "SL theo ĐVT bán" giữ cách tách số / ĐVT / phần lẻ.

const sortColumns = [
  { key: 'sku', value: (r: StockRow) => r.sku },
  { key: 'name', value: (r: StockRow) => r.name },
  { key: 'kho', value: (r: StockRow) => `${r.kho ?? ''} ${r.kho_ten ?? ''}` },
  { key: 'alias', value: (r: StockRow) => r.alias ?? '' },
  { key: 'qty', value: (r: StockRow) => Number(r.qty) },
  { key: 'price', value: (r: StockRow) => r.price ?? '' },
  { key: 'transit', value: (r: StockRow) => r.in_transit ?? '' },
  { key: 'max', value: (r: StockRow) => r.max ?? '' },
  { key: 'need', value: (r: StockRow) => r.need ?? '' },
  { key: 'unit', value: (r: StockRow) => r.unit },
]

type Special = { items: Record<string, MovedItem>; from: string; to: string }

export default function StockReportPage() {
  const today = localBusinessDate()
  const report = useStockReport()
  const [groups, setGroups] = useState<string[]>([])
  const [range, setRange] = useState({ from: today, to: today })
  const [special, setSpecial] = useState<Special | null>(null)
  const [busy, setBusy] = useState<'special' | 'stocktake' | null>(null)
  const [cols, setCols] = useState<ColumnFilters>({})
  const [kho, setKho] = useState('')

  const { sort, onSort } = useGridSort()
  const khos = report.data?.khos ?? []
  const all = useMemo(() => {
    const r = report.data?.rows ?? []
    return hasKho(r) ? sortBySkuKho(r, report.data?.khos) : r
  }, [report.data])
  const byKho = hasKho(all)
  const extra = byKho ? 1 : 0
  const options = useMemo(() => groupOptions(all), [all])
  const chosen = useMemo(() => groups.filter((g) => options.some((o) => o.name === g)), [groups, options])
  const rows = useMemo(
    () => sortRows(filterByColumns(filterStock(kho ? all.filter((r) => r.kho === kho) : all, chosen, special?.items ?? null), STOCK_FILTER_COLUMNS, cols), sortColumns, sort),
    [all, kho, chosen, special, cols, sort],
  )
  const totals = useMemo(() => stockTotals(rows), [rows])
  const setCol = (key: string) => (value: string) => setCols((c) => ({ ...c, [key]: value }))
  const chosenSet = useMemo(() => new Set(chosen), [chosen])
  const groupItems = useMemo(
    () => options.map((o) => ({ key: o.name, label: o.name, count: o.count, path: o.path || o.name, ariaLabel: `Chọn nhóm ${o.name}` })),
    [options],
  )

  /** Kiểm tổng: tải lại đầy đủ tồn mới nhất, bỏ chế độ Kiểm đặc biệt (không tạo Excel — như trang cũ). */
  async function stocktake() {
    setSpecial(null)
    setBusy('stocktake')
    const res = await report.refetch()
    setBusy(null)
    if (res.isError) toast.error('Không tải được tồn kho mới nhất.')
  }

  /** Kiểm đặc biệt: LUÔN lấy mới cả tồn kho lẫn mã phát sinh (song song), rồi lọc bảng + tải Excel danh sách kiểm. */
  async function runSpecial() {
    const from = range.from || today
    const to = range.to || from
    setSpecial(null)
    setBusy('special')
    try {
      const [fresh, moved] = await Promise.all([report.refetch(), khoTonXuat.movedSkus({ from, to })])
      if (fresh.isError || !fresh.data) throw new Error('Không tải được tồn kho mới nhất — chưa xuất danh sách kiểm.')
      const items = moved.items ?? {}
      const label = rangeLabel(moved.from || from, moved.to || to)
      if (!Object.keys(items).length) {
        toast.info(`Không có mã hàng nào phát sinh ở sổ kho ${label} — không cần kiểm đặc biệt.`)
        return
      }
      const next = { items, from: moved.from || from, to: moved.to || to }
      setSpecial(next)
      const freshRows = hasKho(fresh.data.rows) ? sortBySkuKho(fresh.data.rows, fresh.data.khos) : fresh.data.rows
      const shown = filterStock(kho ? freshRows.filter((r) => r.kho === kho) : freshRows, chosen, items)
      if (!shown.length) {
        toast.info('Không có mã nào để xuất (kiểm tra lại bộ lọc nhóm hàng).')
        return
      }
      await downloadXlsx(specialFileName(next.from, next.to), 'Kiểm đặc biệt', specialSheetRows(shown, items, next.from, next.to), [6, 14, 44, ...(hasKho(shown) ? [24] : []), 16, 26, 36, 16])
    } catch (e) {
      toast.error(e instanceof Error ? e.message : 'Không lấy được mã phát sinh.')
    } finally {
      setBusy(null)
    }
  }

  async function exportFull() {
    if (!rows.length) return void toast.info('Không có dòng nào để xuất.')
    try {
      await downloadXlsx(`bao-cao-ton-kho-${fileStamp()}.xlsx`, 'Tồn kho', stockSheetRows(rows), [6, 14, 40, ...(byKho ? [24] : []), 16, 12, 24, 12, 14, 10, 10, 10, 8])
    } catch {
      toast.error('Không xuất được Excel.')
    }
  }

  return (
    <PageShell
      title="Báo cáo tồn kho"
      // [2026-11-28 Võ Hoàng] NT-BH-053: nối kế toán — tồn theo sổ kho kế toán (MH24), giá bán theo bảng giá đang áp (đóng góp)
      note={ketoanLedgerReady()
        ? `Tồn theo sổ kho kế toán tới hôm nay (như MH24)${report.data?.shop ? ` — chi nhánh ${report.data.shop}` : ''}; giá bán theo bảng giá cửa hàng.`
        : report.data?.shop ? `Kho đang xem: ${report.data.shop}` : 'Tồn theo sổ kho của cửa hàng (phiếu đã duyệt).'}
      actions={
        <>
          <Button size="sm" onClick={() => void stocktake()} disabled={busy !== null}
            title="Danh sách kiểm TOÀN BỘ mã của cửa hàng: lấy tồn mới nhất">
            <ListChecks /> {busy === 'stocktake' ? 'Đang lấy tồn mới nhất…' : 'Kiểm tổng cửa hàng'}
          </Button>
          <ExportButton onClick={() => void exportFull()}>Xuất đầy đủ</ExportButton>
          <RefreshButton fetching={report.isFetching} onClick={() => void report.refetch()} />
        </>
      }
      filters={
        <>
          <span className="text-sm font-medium">Kiểm đặc biệt</span>
          <DateRange from={range.from} to={range.to} today={today} onChange={(from, to) => setRange({ from, to })} />
          <Button size="sm" variant="outline" onClick={() => void runSpecial()} disabled={busy !== null}
            title="Lọc bảng + xuất Excel danh sách kiểm: chỉ các mã có nhập / xuất / điều chỉnh trong kỳ">
            <ClipboardCheck /> {busy === 'special' ? 'Đang lấy tồn mới nhất…' : 'Kiểm đặc biệt'}
          </Button>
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
          <Badge variant="secondary" className="ml-auto">
            {report.isError && !report.data ? 'Lỗi tải dữ liệu' : `${new Set(rows.map((r) => r.sku)).size.toLocaleString('vi-VN')} mặt hàng`}
          </Badge>
        </>
      }
    >
      {/* [2026-12-02 Võ Hoàng] Nhóm hàng ở cột trái, bảng bên phải — cùng bố cục / component với các báo cáo bán hàng (đóng góp) */}
      <ReportSplitLayout
        sidebar={
          <GroupSidebar
            title="Nhóm hàng"
            items={groupItems}
            selected={chosenSet}
            onChange={(next) => setGroups([...next])}
            summary={chosen.length ? `${num(chosen.length)} mục đã chọn` : 'Chưa chọn (tất cả)'}
            searchLabel="Tìm tên nhóm hàng"
            searchPlaceholder="Tìm tên nhóm hàng..."
            listLabel="Danh sách nhóm hàng"
            emptyText="Chưa có dữ liệu nhóm hàng."
            loading={!report.data}
          />
        }
      >
        {special && (
          <div role="status" className="flex flex-wrap items-center gap-2 rounded-lg border border-primary/40 bg-primary/5 px-3 py-2 text-sm">
            <span className="min-w-0 flex-1">
              <b>Kiểm đặc biệt</b> — {num(rows.length)} mã có phát sinh ở sổ kho {rangeLabel(special.from, special.to)}
              {chosen.length ? ' (trong nhóm hàng đang chọn)' : ''}. Mã không có trong danh sách: kỳ này không cần kiểm.
            </span>
            <Button size="xs" variant="outline" disabled={busy !== null} onClick={() => void runSpecial()}>Lấy mới &amp; tải lại Excel</Button>
            <Button size="xs" variant="outline" onClick={() => setSpecial(null)}>Xem tất cả mã</Button>
          </div>
        )}

        <PageState
          ready={!!report.data}
          error={report.error}
          errorTitle="Không thể tải báo cáo"
          onRetry={() => void report.refetch()}
          loadingText="Đang tải dữ liệu..."
          empty={all.length === 0}
          emptyText="Không có dữ liệu tồn kho."
        >
          <DataTable>
            <TableHeader>
              <TableRow>
                <TableHead className="w-12 text-right">STT</TableHead>
                <GridSortHeader column="sku" sort={sort} onSort={onSort}>Mã hàng</GridSortHeader>
                <GridSortHeader column="name" sort={sort} onSort={onSort}>Tên hàng</GridSortHeader>
                {byKho && <GridSortHeader column="kho" sort={sort} onSort={onSort} title="Kho bán = kho màn bán hàng trừ tồn; kho khuyến mại = hàng quà tặng">Kho</GridSortHeader>}
                <GridSortHeader column="alias" sort={sort} onSort={onSort}>Alias</GridSortHeader>
                <GridSortHeader column="qty" sort={sort} onSort={onSort} className="text-right" title="Tồn tính theo đơn vị NHỎ NHẤT (hộp, lon, gói…) — cùng đơn vị với cột ĐVT CB">Số lượng (ĐVT nhỏ nhất)</GridSortHeader>
                <TableHead title="Tồn quy ra đơn vị BÁN chính — phần không đủ 1 đơn vị bán ghi là lẻ theo đơn vị nhỏ nhất">SL theo ĐVT bán</TableHead>
                {/* [2026-11-28 Võ Hoàng] POS chỉ hiện tồn và giá bán — bỏ Thành tiền (tồn × giá) và mọi đơn giá giao dịch (có thể là giá nhập) (đóng góp) */}
                <GridSortHeader column="price" sort={sort} onSort={onSort} className="text-right" title="Giá bán theo bảng giá của cửa hàng, tính cho 1 ĐVT nhỏ nhất">Giá bán</GridSortHeader>
                <GridSortHeader column="transit" sort={sort} onSort={onSort} className="text-right">SL đi đường</GridSortHeader>
                <GridSortHeader column="max" sort={sort} onSort={onSort} className="text-right">Tồn max</GridSortHeader>
                <GridSortHeader column="need" sort={sort} onSort={onSort} className="text-right">SL cần nhập</GridSortHeader>
                <GridSortHeader column="unit" sort={sort} onSort={onSort}>ĐVT CB</GridSortHeader>
              </TableRow>
              <TableRow className="hover:bg-transparent">
                <TableHead />
                <TableHead><ColumnFilterInput label="Lọc mã hàng" value={cols.sku} onChange={setCol('sku')} /></TableHead>
                <TableHead><ColumnFilterInput label="Lọc tên hàng" value={cols.name} onChange={setCol('name')} /></TableHead>
                {byKho && <TableHead><ColumnFilterInput label="Lọc kho" value={cols.kho} onChange={setCol('kho')} /></TableHead>}
                <TableHead><ColumnFilterInput label="Lọc alias" value={cols.alias} onChange={setCol('alias')} /></TableHead>
                <TableHead colSpan={6} />
                <TableHead><ColumnFilterInput label="Lọc ĐVT" value={cols.unit} onChange={setCol('unit')} /></TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {rows.length === 0 && <EmptyRow colSpan={11 + extra}>Không có dữ liệu tồn kho.</EmptyRow>}
              {rows.map((r, i) => (
                <TableRow key={`${r.sku}|${r.kho ?? ''}`}>
                  <TableCell className="text-right text-muted-foreground">{i + 1}</TableCell>
                  <TableCell className="font-medium">{r.sku}</TableCell>
                  <TableCell>{r.name}</TableCell>
                  {byKho && <TableCell className="whitespace-nowrap">{khoText(r)}</TableCell>}
                  <TableCell className="text-muted-foreground">{r.alias}</TableCell>
                  <TableCell className="text-right font-semibold">{num(r.qty)}</TableCell>
                  <TableCell title={r.sale_qty_text}><SaleQty row={r} /></TableCell>
                  <TableCell className="text-right">{money(r.price)}</TableCell>
                  <TableCell className="text-right">{r.in_transit === undefined ? '-' : num(r.in_transit)}</TableCell>
                  <TableCell className="text-right">{optNum(r.max)}</TableCell>
                  <TableCell className={cn('text-right', (Number(r.need) || 0) < 0 && 'text-destructive')}>{optNum(r.need)}</TableCell>
                  <TableCell>{r.unit}</TableCell>
                </TableRow>
              ))}
            </TableBody>
            {rows.length > 0 && (
              <TableFooter>
                <TableRow>
                  <TableCell colSpan={4 + extra}>{kho ? 'Tổng cộng (kho đang chọn)' : 'Tổng cộng'}</TableCell>
                  <TableCell className="text-right">{num(totals.qty)}</TableCell>
                  <TableCell colSpan={2} />
                  <TableCell className="text-right">{num(totals.transit)}</TableCell>
                  <TableCell className="text-right">{num(totals.max)}</TableCell>
                  <TableCell className="text-right">{num(totals.need)}</TableCell>
                  <TableCell />
                </TableRow>
              </TableFooter>
            )}
          </DataTable>
        </PageState>
      </ReportSplitLayout>
    </PageShell>
  )
}

/** Ô "SL theo ĐVT bán": tách SỐ / ĐƠN VỊ / PHẦN LẺ bằng màu + dấu "-" để đi kiểm không đọc nhầm (vd "16 - Lốc_6 (+4 Hộp lẻ)"). */
function SaleQty({ row }: { row: { sale_qty_parts?: { n?: string; u?: string; r?: string; ru?: string; neg?: boolean }; sale_qty_text?: string } }) {
  const p = row.sale_qty_parts
  if (!p || p.n === undefined) return <>{row.sale_qty_text}</>
  return (
    <span className="whitespace-nowrap">
      <span className={cn('font-semibold', p.neg && 'text-destructive')}>{p.n}</span>
      {p.u && (
        <>
          <span className="text-muted-foreground">{p.neg ? ' ' : ' - '}</span>
          <span className="text-primary">{p.u}</span>
        </>
      )}
      {p.r && <span className="text-xs text-muted-foreground"> (+{p.r}{p.ru ? ` ${p.ru}` : ''} lẻ)</span>}
    </span>
  )
}
