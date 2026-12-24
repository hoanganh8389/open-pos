// [2026-11-25 Võ Hoàng] Màn "Kiểm tra gửi thuế" thay trang pos-viettel-tax (danh sách gửi hoá đơn điện tử Viettel) (đóng góp)
import { useMemo, useState, type ReactNode } from 'react'
import { Lock } from 'lucide-react'
import type { EinvoiceStatusRow } from '@/api/backofficeWp'
import { useBookClose } from '@/api/hooks/einvoiceThaoTac'
import { useEinvoiceStatuses } from '@/api/hooks/wpBackoffice'
import { Button } from '@/components/ui/button'
import { TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { localBusinessDate } from '@/features/checkout/checkout'
import { downloadXlsx, fileStamp } from '@/shared/excel'
import { RefreshButton } from '@/shared/ui/actions'
import { ExcelExportButton } from '@/shared/ui/ExcelExportButton'
import { DataTable, DateRange, PageShell } from '@/shared/ui/page'
import { PageState } from '@/shared/ui/states'
import { cn } from '@/lib/utils'
import { TaxStatusDetailDialog } from './TaxStatusDetailDialog'
import {
  ageText,
  errorText,
  isPromoOnlyRow,
  matchSummary,
  promoBlockMessage,
  friendlyError,
  rowNote,
  rowTime,
  stateLabel,
  stateTone,
  taxSheetRows,
  taxSummary,
  TONE_CLASS,
  type SummaryFilter,
} from './taxStatus'

// Giống trang cũ: lọc theo khoảng ngày (mặc định hôm nay, nút "Hôm nay"), dải tổng hợp ba con số (bấm để lọc nhanh), bảng 7 cột,
// dải cảnh báo khoá sổ; bấm dòng mở chi tiết chứng từ (bill / phiếu hoàn, PDF, email, gửi lại có xem dòng hàng, tra số Viettel,
// đền bù, nhập HĐ thay thế, đổi ngày HĐ, phiếu điều chỉnh hoàn hàng, nhật ký CQT — TaxStatusDetailDialog). Bill Z / đơn không còn
// dòng gửi thuế máy chủ đã loại khỏi danh sách (như màn cũ).

export default function TaxStatusPage() {
  const today = localBusinessDate()
  const [range, setRange] = useState({ from: today, to: today })
  const [chip, setChip] = useState<SummaryFilter>('')
  const [open, setOpen] = useState<EinvoiceStatusRow | null>(null)
  const list = useEinvoiceStatuses(range)
  const items = useMemo(() => list.data?.items ?? [], [list.data])
  const rows = useMemo(() => items.filter((i) => matchSummary(i, chip)), [items, chip])
  const sum = taxSummary(items)
  const bookClose = useBookClose().data

  // Xuất Excel qua ExcelExportButton: khoá bấm lặp trong lúc tạo tệp, báo khi không có dòng, báo lỗi chung khi hỏng.
  async function exportExcel() {
    await downloadXlsx(
      `danh-sach-gui-thue-${range.from}-${range.to}-${fileStamp()}.xlsx`,
      'Gửi thuế',
      taxSheetRows(rows),
      [6, 16, 20, 18, 14, 14, 30, 20, 40],
    )
  }

  return (
    <PageShell
      title="Danh sách gửi hóa đơn thuế"
      actions={
        <>
          <RefreshButton fetching={list.isFetching} onClick={() => void list.refetch()} />
          <ExcelExportButton hasRows={rows.length > 0} emptyMessage="Không có chứng từ nào để xuất." download={exportExcel} />
        </>
      }
      filters={
        <>
          <DateRange from={range.from} to={range.to} today={today} onChange={(from, to) => setRange({ from, to })} />
          {items.length > 0 && (
            <div className="ml-auto flex flex-wrap items-center gap-2 text-sm" role="group" aria-label="Tổng hợp">
              <SummaryChip active={chip === 'ok'} className="text-success" onClick={() => setChip(chip === 'ok' ? '' : 'ok')}>
                <b>{sum.thanhCong}</b> đã gửi thành công
              </SummaryChip>
              <SummaryChip
                active={chip === 'todo'}
                onClick={() => setChip(chip === 'todo' ? '' : 'todo')}
                title="Chưa gửi lên cơ quan thuế — gồm cả phiếu điều chỉnh đang chờ."
              >
                <b>{sum.chuaGui}</b> chưa gửi
              </SummaryChip>
              {sum.thatBai > 0 && (
                <SummaryChip
                  active={chip === 'failed'}
                  className="text-destructive"
                  onClick={() => setChip(chip === 'failed' ? '' : 'failed')}
                  title="Gửi hỏng, cần kiểm tra rồi gửi lại"
                >
                  <b>{sum.thatBai}</b> gửi thất bại
                </SummaryChip>
              )}
            </div>
          )}
        </>
      }
    >
      {bookClose?.active && (
        <p role="alert" className="flex items-center gap-2 rounded-lg border border-destructive/40 bg-destructive/10 px-3 py-2 text-sm font-medium text-destructive">
          <Lock className="size-4 shrink-0" />
          <span>
            Shop đã KHÓA SỔ đến {bookClose.label}. Phiếu tạo trước-hoặc-bằng thời điểm này KHÔNG gửi/đẩy lại thuế hay HTsoft được nữa (đang chốt dữ liệu đồng bộ).
          </span>
        </p>
      )}
      <PageState
        ready={!!list.data}
        error={list.error}
        errorTitle="Không tải được danh sách gửi thuế"
        onRetry={() => void list.refetch()}
        loadingText="Đang tải danh sách hóa đơn…"
        empty={rows.length === 0}
        emptyText="Không có hóa đơn nào theo bộ lọc hiện tại."
      >
        <DataTable>
          <TableHeader>
            <TableRow>
              <TableHead className="w-12 text-center">STT</TableHead>
              <TableHead>Loại chứng từ</TableHead>
              <TableHead>Mã chứng từ</TableHead>
              <TableHead>Thời gian</TableHead>
              <TableHead>Trạng thái</TableHead>
              <TableHead>Ghi chú</TableHead>
              <TableHead>Nhóm tuổi sữa</TableHead>
              <TableHead>Lỗi</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {rows.map((i, n) => (
              <TaxRow key={i.row_key || `sale:${i.sale_ledger_id}`} item={i} index={n} onOpen={() => setOpen(i)} />
            ))}
          </TableBody>
        </DataTable>
      </PageState>
      <TaxStatusDetailDialog key={open?.row_key ?? ''} item={open} onClose={() => setOpen(null)} />
    </PageShell>
  )
}

function SummaryChip({
  active,
  className,
  title,
  onClick,
  children,
}: {
  active: boolean
  className?: string
  title?: string
  onClick: () => void
  children: ReactNode
}) {
  return (
    <Button
      size="xs"
      variant={active ? 'secondary' : 'outline'}
      aria-pressed={active}
      title={title}
      className={cn('rounded-full', className)}
      onClick={onClick}
    >
      {children}
    </Button>
  )
}

function TaxRow({ item: i, index, onOpen }: { item: EinvoiceStatusRow; index: number; onOpen: () => void }) {
  const promo = isPromoOnlyRow(i)
  const note = rowNote(i)
  const isReturn = i.document_type === 'return_adjustment'
  return (
    <TableRow className="cursor-pointer" onClick={onOpen} title="Bấm để xem chi tiết chứng từ">
      <TableCell className="text-center">{index + 1}</TableCell>
      <TableCell className={cn('font-medium', isReturn ? 'text-destructive' : 'text-primary')}>{i.document_type_label || 'Hóa đơn bán'}</TableCell>
      <TableCell className="font-mono font-medium">{i.local_ledger_code || '-'}</TableCell>
      <TableCell className="whitespace-nowrap text-xs text-muted-foreground">{rowTime(i)}</TableCell>
      <TableCell className={cn('font-medium', TONE_CLASS[stateTone(i.invoice_state)])}>{stateLabel(i.invoice_state)}</TableCell>
      <TableCell className="max-w-56 truncate text-xs" title={note}>
        {note || <span className="text-muted-foreground">-</span>}
      </TableCell>
      <TableCell className={cn('text-xs', ageText(i) === 'Có SP dưới 24 tháng' ? 'font-medium text-warning' : 'text-muted-foreground')}>{ageText(i)}</TableCell>
      <TableCell
        className={cn('max-w-72 truncate text-xs', promo ? 'font-medium text-destructive' : i.error_message ? 'text-destructive' : 'text-muted-foreground')}
        title={promo ? promoBlockMessage(i) : friendlyError(i)}
      >
        {errorText(i)}
      </TableCell>
    </TableRow>
  )
}
