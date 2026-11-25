// [2026-11-25 Võ Hoàng] Màn Sổ chăm sóc khách hàng (thay pos-cskh-log.php, dữ liệu website) (đóng góp)
import { useMemo, useState } from 'react'
import { FileSpreadsheet, RefreshCw } from 'lucide-react'
import { toast } from 'sonner'
import { useCskhLog } from '@/api/hooks/wpPages'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Table, TableBody, TableCell, TableFooter, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { localBusinessDate } from '@/features/checkout/checkout'
import { downloadXlsx, fileStamp } from '@/shared/excel'
import { filterByColumns, type ColumnFilters } from '@/shared/table/columnFilter'
import { ColumnFilterInput } from '@/shared/table/ColumnFilterInput'
import { DateRange, Empty, PageShell } from '@/shared/ui/page'
import { CSKH_FILTER_COLUMNS, birthday, cskhSheetRows, customerCount, totalQty, viDateTime } from './cskhRows'

// Như trang cũ (pos-bctk-sales-report.php, loại cskh): khoảng ngày (mặc định hôm nay, nút Hôm nay), các dòng hàng của phiếu bán đã
// duyệt kèm khách (tên, SĐT, địa chỉ, ngày sinh), tổng số lượng, Xuất Excel. Ô tìm của trang cũ thay bằng lọc từng cột ngay trên máy
// (như màn Đơn hàng). Bỏ: mở chi tiết phiếu từ dòng (phiếu là chứng từ website, màn chi tiết đơn React đọc kế toán).

export default function CskhLogPage() {
  const today = localBusinessDate()
  const [range, setRange] = useState({ from: today, to: today })
  const [cols, setCols] = useState<ColumnFilters>({})
  const list = useCskhLog(range)
  const all = useMemo(() => list.data?.rows ?? [], [list.data])
  const rows = useMemo(() => filterByColumns(all, CSKH_FILTER_COLUMNS, cols), [all, cols])
  const setCol = (key: string) => (value: string) => setCols((c) => ({ ...c, [key]: value }))

  async function exportExcel() {
    if (!rows.length) return toast.info('Không có dòng nào để xuất.')
    try {
      await downloadXlsx(`so-cham-soc-khach-hang-${range.from}-${range.to}-${fileStamp()}.xlsx`, 'Sổ CSKH', cskhSheetRows(rows), [5, 16, 16, 12, 32, 8, 8, 22, 12, 30, 11, 24])
    } catch {
      toast.error('Không xuất được Excel.')
    }
  }

  return (
    <PageShell
      title="Sổ chăm sóc khách hàng"
      actions={
        <>
          <DateRange from={range.from} to={range.to} onChange={(from, to) => setRange({ from, to })} />
          <Button size="sm" variant={range.from === today && range.to === today ? 'secondary' : 'outline'} onClick={() => setRange({ from: today, to: today })}>
            Hôm nay
          </Button>
          <Badge variant="secondary">{customerCount(rows).toLocaleString('vi-VN')} khách hàng</Badge>
          <Button size="sm" variant="outline" onClick={() => void list.refetch()} disabled={list.isFetching}>
            <RefreshCw /> Làm mới
          </Button>
          <Button size="sm" variant="outline" onClick={() => void exportExcel()}>
            <FileSpreadsheet /> Xuất Excel
          </Button>
        </>
      }
    >
      {list.isError ? (
        <Empty>Không tải được sổ chăm sóc khách hàng: {(list.error as Error).message}</Empty>
      ) : list.isLoading ? (
        <Empty>Đang tải dữ liệu...</Empty>
      ) : all.length === 0 ? (
        <Empty>Không có phiếu bán nào trong khoảng ngày.</Empty>
      ) : (
        <div className="overflow-auto rounded-lg border bg-card">
          <Table className="text-dense">
            <TableHeader>
              <TableRow>
                <TableHead className="w-12 text-center">STT</TableHead>
                <TableHead>Phiếu bán hàng</TableHead>
                <TableHead>Ngày</TableHead>
                <TableHead>Mã hàng</TableHead>
                <TableHead>Tên hàng</TableHead>
                <TableHead className="text-right">Số lượng</TableHead>
                <TableHead>ĐVT CB</TableHead>
                <TableHead>Tên khách hàng</TableHead>
                <TableHead>Điện thoại</TableHead>
                <TableHead>Địa chỉ</TableHead>
                <TableHead>Ngày sinh</TableHead>
                <TableHead>Ghi chú</TableHead>
              </TableRow>
              <TableRow className="hover:bg-transparent">
                <TableHead />
                <TableHead><ColumnFilterInput label="Lọc phiếu" value={cols.pbh} onChange={setCol('pbh')} /></TableHead>
                <TableHead><ColumnFilterInput label="Lọc ngày" placeholder="dd/mm/yyyy" value={cols.ngay} onChange={setCol('ngay')} /></TableHead>
                <TableHead><ColumnFilterInput label="Lọc mã hàng" value={cols.sku} onChange={setCol('sku')} /></TableHead>
                <TableHead><ColumnFilterInput label="Lọc tên hàng" value={cols.ten} onChange={setCol('ten')} /></TableHead>
                <TableHead />
                <TableHead />
                <TableHead><ColumnFilterInput label="Lọc khách hàng" value={cols.kh_ten} onChange={setCol('kh_ten')} /></TableHead>
                <TableHead><ColumnFilterInput label="Lọc điện thoại" value={cols.kh_dt} onChange={setCol('kh_dt')} /></TableHead>
                <TableHead><ColumnFilterInput label="Lọc địa chỉ" value={cols.kh_dchi} onChange={setCol('kh_dchi')} /></TableHead>
                <TableHead />
                <TableHead><ColumnFilterInput label="Lọc ghi chú" value={cols.ghi_chu} onChange={setCol('ghi_chu')} /></TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {rows.length === 0 && (
                <TableRow>
                  <TableCell colSpan={12} className="py-6 text-center text-muted-foreground">Không có dòng khớp bộ lọc cột.</TableCell>
                </TableRow>
              )}
              {rows.map((r, i) => (
                <TableRow key={`${r.sale_ledger_id}-${r.sku}-${i}`}>
                  <TableCell className="text-center text-muted-foreground">{i + 1}</TableCell>
                  <TableCell className="font-medium">{r.pbh}</TableCell>
                  <TableCell className="whitespace-nowrap">{viDateTime(r.ngay)}</TableCell>
                  <TableCell>{r.sku}</TableCell>
                  <TableCell>{r.ten}</TableCell>
                  <TableCell className="text-right">{(Number(r.qty) || 0).toLocaleString('vi-VN')}</TableCell>
                  <TableCell>{r.dvt}</TableCell>
                  <TableCell>{r.kh_ten}</TableCell>
                  <TableCell>{r.kh_dt}</TableCell>
                  <TableCell>{r.kh_dchi}</TableCell>
                  <TableCell>{birthday(r.kh_ns)}</TableCell>
                  <TableCell>{r.ghi_chu}</TableCell>
                </TableRow>
              ))}
            </TableBody>
            <TableFooter>
              <TableRow>
                <TableCell />
                <TableCell colSpan={4}>{rows.length.toLocaleString('vi-VN')} dòng hàng</TableCell>
                <TableCell className="text-right">{totalQty(rows).toLocaleString('vi-VN')}</TableCell>
                <TableCell colSpan={6} />
              </TableRow>
            </TableFooter>
          </Table>
        </div>
      )}
    </PageShell>
  )
}
