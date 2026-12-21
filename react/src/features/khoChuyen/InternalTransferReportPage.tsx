// [2026-11-25 Võ Hoàng] Màn "Báo cáo chuyển kho nội bộ" thay trang pos-internal-transfer-report (đóng góp)
import { useState } from 'react'
import { Filter } from 'lucide-react'
import type { TransferDirection, TransferStatus } from '@/api/khoChuyen'
import { useTransferReport } from '@/api/hooks/khoChuyen'
import { Button } from '@/components/ui/button'
import { TableBody, TableCell, TableFooter, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { cn } from '@/lib/utils'
import { localBusinessDate } from '@/features/checkout/checkout'
import { downloadXlsx, fileStamp } from '@/shared/excel'
import { RefreshButton } from '@/shared/ui/actions'
import { ExcelExportButton } from '@/shared/ui/ExcelExportButton'
import { DataTable, DateRange, EmptyRow, PageShell, Select } from '@/shared/ui/page'
import { useLinkedSearchParams } from '@/shared/ui/useLinkedSearchParams'
import { PageState } from '@/shared/ui/states'
import { money, num, reportLot, reportNote, reportSheetRows } from './khoChuyen'
import { StateBadge } from './parts'
import { Pagination } from '@/shared/table/Pagination'

// Như trang cũ: báo cáo DÒNG HÀNG chuyển kho (chỉ đọc dữ liệu BTSoft đã có ở POS), lọc khoảng ngày (mặc định hôm nay), hướng
// (xuất / nhập), trạng thái; máy chủ phân trang 50 phiếu / trang (mỗi phiếu nhiều dòng hàng); chân bảng cộng dòng, số lượng,
// thành tiền của trang; Xuất Excel đúng các dòng đang xem.

const COLS = 15
const STATE_TONE: Record<string, string> = { approved: 'success', pending: 'warning', half: 'warning', rejected: 'danger' }

type Filters = { from: string; to: string; direction: TransferDirection; status: TransferStatus }

function linkedFilters(params: URLSearchParams, today: string): Filters {
  const date = (key: string) => {
    const value = params.get(key)
    return value && /^\d{4}-\d{2}-\d{2}$/.test(value) ? value : today
  }
  const from = date('from')
  const to = date('to')
  const direction = params.get('direction')
  const status = params.get('status')
  return {
    from: from <= to ? from : today,
    to: from <= to ? to : today,
    direction: direction === 'in' || direction === 'out' ? direction : 'all',
    status: status === 'pending' || status === 'approved' || status === 'rejected' ? status : 'all',
  }
}

export default function InternalTransferReportPage() {
  const today = localBusinessDate()
  const params = useLinkedSearchParams()
  const [draft, setDraft] = useState(() => linkedFilters(params, today))
  const [q, setQ] = useState({ ...draft, page: 1 })
  const report = useTransferReport({ direction: q.direction, status: q.status, date_from: q.from, date_to: q.to, page: q.page })
  const rows = report.data?.rows ?? []
  const totals = report.data?.totals
  const pager = report.data?.pagination
  const badRange = !!draft.from && !!draft.to && draft.from > draft.to
  const first = pager?.from || 1

  function apply() {
    if (badRange) return
    setQ({ ...draft, page: 1 })
  }

  async function exportExcel() {
    await downloadXlsx(`bao-cao-chuyen-kho-noi-bo-${q.from}-${q.to}-${fileStamp()}.xlsx`, 'Chuyển kho', reportSheetRows(rows, first), [6, 12, 16, 10, 28, 14, 36, 8, 10, 12, 14, 16, 16, 30, 14])
  }

  return (
    <PageShell
      title="Báo cáo chuyển kho nội bộ"
      note="Dòng hàng của phiếu chuyển kho nội bộ (dữ liệu BTSoft đã có ở POS, chỉ đọc)."
      actions={
        <>
          <RefreshButton fetching={report.isFetching} onClick={() => void report.refetch()} />
          <ExcelExportButton hasRows={rows.length > 0} emptyMessage="Không có dòng nào để xuất." download={exportExcel} />
        </>
      }
      filters={
        <>
          <DateRange from={draft.from} to={draft.to} today={today} onChange={(from, to) => setDraft((x) => ({ ...x, from, to }))} />
          <Select aria-label="Hướng" value={draft.direction} onChange={(e) => setDraft((x) => ({ ...x, direction: e.target.value as TransferDirection }))}>
            <option value="all">Tất cả hướng</option>
            <option value="out">Xuất kho</option>
            <option value="in">Nhập kho</option>
          </Select>
          <Select aria-label="Trạng thái" value={draft.status} onChange={(e) => setDraft((x) => ({ ...x, status: e.target.value as TransferStatus }))}>
            <option value="all">Tất cả trạng thái</option>
            <option value="pending">Chờ duyệt</option>
            <option value="approved">Đã duyệt</option>
            <option value="rejected">Đã hủy/từ chối</option>
          </Select>
          <Button size="sm" onClick={apply} disabled={badRange}>
            <Filter /> Lọc
          </Button>
          {badRange && <span className="text-sm text-destructive">"Từ ngày" phải nhỏ hơn hoặc bằng "Đến ngày".</span>}
        </>
      }
    >
      <PageState
        ready={!!report.data}
        error={report.error}
        errorTitle="Không tải được báo cáo"
        onRetry={() => void report.refetch()}
        loadingText="Đang tải dữ liệu BTSoft…"
      >
        <DataTable className={cn(report.isFetching && 'opacity-60')}>
          <TableHeader>
            <TableRow>
              <TableHead className="w-12 text-center">STT</TableHead>
              <TableHead>Ngày chứng từ</TableHead>
              <TableHead>Số phiếu</TableHead>
              <TableHead>Hướng</TableHead>
              <TableHead>Nơi đối ứng</TableHead>
              <TableHead>Mã hàng</TableHead>
              <TableHead>Tên hàng</TableHead>
              <TableHead>ĐVT CB</TableHead>
              <TableHead className="text-right">SL ĐVT CB</TableHead>
              <TableHead className="text-right">Đơn giá</TableHead>
              <TableHead className="text-right">Thành tiền</TableHead>
              <TableHead>Chứng từ</TableHead>
              <TableHead>Lô / HSD</TableHead>
              <TableHead>Ghi chú</TableHead>
              <TableHead>Trạng thái</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {rows.length === 0 && <EmptyRow colSpan={COLS}>Không có dữ liệu chuyển kho BTSoft trong khoảng đã chọn.</EmptyRow>}
            {rows.map((r, i) => {
              const note = reportNote(r)
              return (
                <TableRow key={`${r.code}-${r.sku}-${i}`}>
                  <TableCell className="text-center">{first + i}</TableCell>
                  <TableCell className="whitespace-nowrap">{r.ticket_date}</TableCell>
                  <TableCell className="font-mono text-xs">{r.code}</TableCell>
                  <TableCell>{r.direction_label}</TableCell>
                  <TableCell>{r.partner}</TableCell>
                  <TableCell>{r.sku}</TableCell>
                  <TableCell>{r.name}</TableCell>
                  <TableCell>{r.unit}</TableCell>
                  <TableCell className="text-right">{num(r.quantity)}</TableCell>
                  <TableCell className="text-right">{money(r.price)}</TableCell>
                  <TableCell className="text-right">{money(r.amount)}</TableCell>
                  <TableCell>{r.document_code || '—'}</TableCell>
                  <TableCell>{reportLot(r) || '—'}</TableCell>
                  <TableCell className="max-w-56 truncate" title={note}>
                    {note || '—'}
                  </TableCell>
                  <TableCell>
                    <StateBadge tone={STATE_TONE[r.state ?? '']}>{r.state_label}</StateBadge>
                  </TableCell>
                </TableRow>
              )
            })}
          </TableBody>
          <TableFooter>
            <TableRow>
              <TableCell className="text-center">{num(totals?.lines)}</TableCell>
              <TableCell colSpan={7}>Tổng trang này</TableCell>
              <TableCell className="text-right">{num(totals?.quantity)}</TableCell>
              <TableCell />
              <TableCell className="text-right">{money(totals?.amount)}</TableCell>
              <TableCell colSpan={4} />
            </TableRow>
          </TableFooter>
        </DataTable>
        <div className="flex flex-wrap items-center gap-2 text-sm text-muted-foreground">
          {pager && (
            <span>
              Hiển thị {num(pager.from)}–{num(pager.to)} / {num(pager.total)} phiếu
            </span>
          )}
          <Pagination page={pager?.page ?? 1} pages={pager?.pages ?? 1} disabled={report.isFetching} onPage={(page) => setQ((x) => ({ ...x, page }))} />
        </div>
      </PageState>
    </PageShell>
  )
}
