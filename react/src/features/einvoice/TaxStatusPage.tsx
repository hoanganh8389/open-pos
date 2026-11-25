// [2026-11-25 Võ Hoàng] Màn "Kiểm tra gửi thuế" thay trang pos-viettel-tax (danh sách gửi hoá đơn điện tử Viettel) (đóng góp)
import { useMemo, useState, type ReactNode } from 'react'
import { CalendarCheck, FileSpreadsheet, RefreshCw, SquareArrowOutUpRight } from 'lucide-react'
import { toast } from 'sonner'
import { ApiError } from '@/api/client'
import type { EinvoiceStatusRow } from '@/api/backofficeWp'
import { useEinvoiceStatuses } from '@/api/hooks/wpBackoffice'
import { Button } from '@/components/ui/button'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { localBusinessDate } from '@/features/checkout/checkout'
import { downloadXlsx, fileStamp } from '@/shared/excel'
import { DateRange, Empty, PageShell } from '@/shared/ui/page'
import { cn } from '@/lib/utils'
import { openLegacyTaxPage } from './legacyTaxPage'
import { TaxStatusDetailDialog } from './TaxStatusDetailDialog'
import { ageText, errorText, isPromoOnlyRow, matchSummary, promoBlockMessage, friendlyError, rowNote, rowTime, stateLabel, stateTone, taxSheetRows, taxSummary, TONE_CLASS, type SummaryFilter } from './taxStatus'

// Giống trang cũ: lọc theo khoảng ngày (mặc định hôm nay, nút "Hôm nay"), dải tổng hợp ba con số (bấm để lọc nhanh), bảng 7 cột;
// bấm dòng mở chi tiết chứng từ (xem PDF, gửi email). Các thao tác sửa / gửi lại (gửi lại có review dòng hàng, tra số Viettel,
// đền bù, nhập HĐ thay thế, đổi ngày HĐ, phiếu điều chỉnh hoàn hàng, nhật ký CQT) vẫn ở màn cũ — nút "Mở màn cũ" mở trang cũ
// thành tab ngay trên máy bán. Bill Z / đơn không còn dòng gửi thuế máy chủ đã loại khỏi danh sách (như màn cũ).

export default function TaxStatusPage() {
  const today = localBusinessDate()
  const [range, setRange] = useState({ from: today, to: today })
  const [chip, setChip] = useState<SummaryFilter>('')
  const [open, setOpen] = useState<EinvoiceStatusRow | null>(null)
  const list = useEinvoiceStatuses(range)
  const items = useMemo(() => list.data?.items ?? [], [list.data])
  const rows = useMemo(() => items.filter((i) => matchSummary(i, chip)), [items, chip])
  const sum = taxSummary(items)
  const isToday = range.from === today && range.to === today
  const error = list.error instanceof ApiError ? list.error.message : list.error ? 'Không tải được danh sách.' : ''

  async function exportExcel() {
    if (!rows.length) return toast.info('Không có chứng từ nào để xuất.')
    try {
      await downloadXlsx(`danh-sach-gui-thue-${range.from}-${range.to}-${fileStamp()}.xlsx`, 'Gửi thuế', taxSheetRows(rows), [6, 16, 20, 18, 14, 14, 30, 20, 40])
    } catch {
      toast.error('Không xuất được Excel.')
    }
  }

  return (
    <PageShell
      title="Danh sách gửi hóa đơn thuế"
      actions={
        <>
          <DateRange from={range.from} to={range.to} onChange={(from, to) => setRange({ from, to })} />
          <Button size="sm" variant={isToday ? 'default' : 'outline'} aria-pressed={isToday} onClick={() => setRange({ from: today, to: today })}>
            <CalendarCheck /> Hôm nay
          </Button>
          <Button size="sm" variant="outline" onClick={() => void list.refetch()} disabled={list.isFetching}>
            <RefreshCw /> {list.isFetching ? 'Đang tải…' : 'Làm mới'}
          </Button>
          <Button size="sm" variant="outline" onClick={() => void exportExcel()}>
            <FileSpreadsheet /> Xuất Excel
          </Button>
          <Button size="sm" variant="ghost" onClick={openLegacyTaxPage} title="Gửi lại, tra số Viettel, nhập HĐ thay thế, đổi ngày HĐ, điều chỉnh hoàn hàng…">
            <SquareArrowOutUpRight /> Mở màn cũ
          </Button>
        </>
      }
    >
      {items.length > 0 && (
        <div className="flex flex-wrap items-center gap-2 text-sm" aria-label="Tổng hợp">
          <SummaryChip active={chip === 'ok'} className="text-success" onClick={() => setChip(chip === 'ok' ? '' : 'ok')}>
            <b>{sum.thanhCong}</b> đã gửi thành công
          </SummaryChip>
          <SummaryChip active={chip === 'todo'} onClick={() => setChip(chip === 'todo' ? '' : 'todo')} title="Chưa gửi lên cơ quan thuế — gồm cả phiếu điều chỉnh đang chờ.">
            <b>{sum.chuaGui}</b> chưa gửi
          </SummaryChip>
          {sum.thatBai > 0 && (
            <SummaryChip active={chip === 'failed'} className="text-destructive" onClick={() => setChip(chip === 'failed' ? '' : 'failed')} title="Gửi hỏng, cần kiểm tra rồi gửi lại">
              <b>{sum.thatBai}</b> gửi thất bại
            </SummaryChip>
          )}
        </div>
      )}
      {error && <p className="rounded-lg border border-destructive/40 bg-destructive/10 p-3 text-sm text-destructive">{error}</p>}

      {list.isPending && !error ? (
        <Empty>Đang tải danh sách hóa đơn…</Empty>
      ) : list.data && rows.length === 0 ? (
        <Empty>Không có hóa đơn nào theo bộ lọc hiện tại.</Empty>
      ) : list.data ? (
        <div className="overflow-auto rounded-lg border bg-card">
          <Table className="text-dense">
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
          </Table>
        </div>
      ) : null}
      <TaxStatusDetailDialog key={open?.row_key ?? ''} item={open} onClose={() => setOpen(null)} />
    </PageShell>
  )
}

function SummaryChip({ active, className, title, onClick, children }: { active: boolean; className?: string; title?: string; onClick: () => void; children: ReactNode }) {
  return (
    <Button size="xs" variant={active ? 'secondary' : 'outline'} aria-pressed={active} title={title} className={cn('rounded-full', className)} onClick={onClick}>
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
