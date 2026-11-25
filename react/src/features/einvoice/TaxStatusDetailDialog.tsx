// [2026-11-25 Võ Hoàng] Chi tiết chứng từ của màn "Kiểm tra gửi thuế": bill / phiếu hoàn, PDF, email và mọi thao tác của trang cũ (đóng góp)
import { useEffect, useState } from 'react'
import { CalendarClock, Download, FileText, History, Mail, Plus, Replace, RotateCcw, Search, Send, ShieldCheck, X } from 'lucide-react'
import { toast } from 'sonner'
import { formatVnd } from '@tgs/pos-core'
import { ApiError } from '@/api/client'
import { backofficeWp, type EinvoicePdf, type EinvoiceStatusRow } from '@/api/backofficeWp'
import { einvoiceThaoTac } from '@/api/einvoiceThaoTac'
import { useEinvoiceEmailPortal } from '@/api/hooks/wpBackoffice'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { cn } from '@/lib/utils'
import { LedgerBillView } from './LedgerBillView'
import { ResendReviewDialog } from './ResendReviewDialog'
import { ReturnAdjustmentDialog } from './ReturnAdjustmentDialog'
import { CqtLogDialog, InvoiceDateDialog, RecoverNoDialog, ReplacementDialog } from './TaxActionDialogs'
import { cleanEmails, detailActions, friendlyError, isPromoOnlyRow, promoBlockMessage, returnActionLabel, rowNote, rowTime, stateLabel, stateTone, TONE_CLASS } from './taxStatus'

// Như hộp "Chi tiết chứng từ" của trang cũ (pos-viettel-tax.php): bấm dòng → tải bill phiếu bán / chi tiết phiếu hoàn, nút theo
// trạng thái (detailActions — cùng điều kiện x-show của trang cũ): PDF xem nhanh · Gửi email · Nhập HĐ thay thế · Cập nhật ngày HĐ
// (đã có số) · Gửi lại · Tra số Viettel · Tra Viettel đền bù (chưa xong) · Nhật ký CQT · điều chỉnh hoàn hàng · PDF điều chỉnh.
// Mỗi thao tác mở hộp riêng; xong thì đóng chi tiết, danh sách tự tải lại.

type Action = '' | 'email' | 'resend' | 'recover' | 'compensate' | 'replacement' | 'date' | 'logs' | 'adjust'

/** PDF base64 của plugin → Blob URL (thu hồi khi đóng). */
function pdfBlobUrl(pdf: Pick<EinvoicePdf, 'file_bytes_base64' | 'mime_type'>): string {
  const bin = atob(pdf.file_bytes_base64)
  const bytes = new Uint8Array(bin.length)
  for (let i = 0; i < bin.length; i++) bytes[i] = bin.charCodeAt(i)
  return URL.createObjectURL(new Blob([bytes], { type: pdf.mime_type || 'application/pdf' }))
}

export function TaxStatusDetailDialog({ item, onClose }: { item: EinvoiceStatusRow | null; onClose: () => void }) {
  const [pdf, setPdf] = useState<{ url: string; name: string } | null>(null)
  const [loadingPdf, setLoadingPdf] = useState(false)
  const [action, setAction] = useState<Action>('')
  useEffect(() => () => { if (pdf) URL.revokeObjectURL(pdf.url) }, [pdf])

  if (!item) return null
  const i = item
  const isReturn = i.document_type === 'return_adjustment'
  const promo = isPromoOnlyRow(i)
  const note = rowNote(i)
  const ledgerId = Number(i.sale_ledger_id ?? 0)
  const returnLedgerId = Number(i.return_ledger_id ?? 0)
  const can = detailActions(i)

  async function viewPdf() {
    setLoadingPdf(true)
    try {
      // Phiếu điều chỉnh: PDF hoá đơn điều chỉnh theo phiếu hoàn (trang cũ previewAdjustmentPdf); phiếu bán: PDF hoá đơn bán.
      const res = isReturn ? await einvoiceThaoTac.adjustmentPdf(returnLedgerId || ledgerId) : await backofficeWp.einvoicePdf(ledgerId)
      if (!res.file_bytes_base64) throw new ApiError(502, { code: 'EMPTY_PDF', message: 'Server không trả về dữ liệu PDF.' })
      setPdf({ url: pdfBlobUrl(res), name: res.file_name || `${isReturn ? 'hoa-don-dieu-chinh' : 'hoa-don'}-${i.invoice_no ?? ledgerId}.pdf` })
    } catch (e) {
      toast.error(e instanceof ApiError ? e.message : 'Không lấy được file PDF hóa đơn.')
    } finally {
      setLoadingPdf(false)
    }
  }

  function download() {
    if (!pdf) return
    const a = document.createElement('a')
    a.href = pdf.url
    a.download = pdf.name
    a.click()
  }

  /** Gửi lại: đơn có mã Z thì chặn ngay, không mở màn gửi (hoá đơn phát hành rồi không thu hồi được). */
  function resend() {
    if (promo) {
      toast.warning(`Đơn ${i.local_ledger_code || ''}: ${promoBlockMessage(i)}`)
      return
    }
    setAction('resend')
  }

  /** Thao tác xong: đóng hộp con + chi tiết (danh sách đã tự tải lại). */
  const done = () => {
    setAction('')
    onClose()
  }
  const back = () => setAction('')

  return (
    <>
      <Dialog open onOpenChange={(o) => !o && onClose()}>
        <DialogContent className="sm:max-w-3xl">
          <DialogHeader>
            <DialogTitle>
              {isReturn ? 'Chi tiết phiếu hoàn' : 'Chi tiết phiếu bán hàng'} · {i.local_ledger_code || '-'}
            </DialogTitle>
            <DialogDescription>{note || 'Chi tiết chứng từ gửi thuế'}</DialogDescription>
          </DialogHeader>
          <div className="grid max-h-[65vh] gap-3 overflow-y-auto">
            <dl className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1.5 text-sm">
              <dt className="text-muted-foreground">Trạng thái</dt>
              <dd className={cn('font-medium', TONE_CLASS[stateTone(i.invoice_state)])}>{stateLabel(i.invoice_state)}</dd>
              <dt className="text-muted-foreground">Số hóa đơn</dt>
              <dd className="font-mono">{i.invoice_no || '-'}</dd>
              <dt className="text-muted-foreground">Thời gian</dt>
              <dd>{rowTime(i)}</dd>
              {Number(i.total_after_tax ?? 0) > 0 && (
                <>
                  <dt className="text-muted-foreground">Tiền hàng / thuế</dt>
                  <dd>
                    {formatVnd(Number(i.total_before_tax ?? 0))} + {formatVnd(Number(i.total_tax_amount ?? 0))} = <b>{formatVnd(Number(i.total_after_tax ?? 0))}</b>
                  </dd>
                </>
              )}
              <dt className="text-muted-foreground">Lỗi</dt>
              <dd className={promo || i.error_message ? 'text-destructive' : 'text-muted-foreground'}>{promo ? promoBlockMessage(i) : friendlyError(i)}</dd>
              {i.error_message && !promo && friendlyError(i) !== i.error_message && (
                <>
                  <dt className="text-muted-foreground">Chi tiết lỗi</dt>
                  <dd className="text-xs break-all text-muted-foreground">{i.error_message}</dd>
                </>
              )}
            </dl>
            {i.replaced_from_no && (
              <p className="rounded-lg border border-warning/50 bg-warning/10 px-3 py-2 text-sm">
                Hóa đơn này đã <b>thay thế</b> cho hóa đơn <b>{i.replaced_from_no}</b>.
              </p>
            )}
            {pdf && <iframe title={`PDF ${i.invoice_no ?? ''}`} src={pdf.url} className="h-[60vh] w-full shrink-0 rounded-lg border" />}
            <LedgerBillView kind={isReturn ? 'return' : 'sale'} ledgerId={isReturn ? returnLedgerId : ledgerId} />
          </div>
          <DialogFooter className="flex-wrap gap-2">
            {(can.pdf || can.adjustmentPdf) &&
              (pdf ? (
                <Button size="sm" variant="outline" onClick={download}>
                  <Download /> Tải PDF
                </Button>
              ) : (
                <Button size="sm" variant="outline" onClick={() => void viewPdf()} disabled={loadingPdf}>
                  <FileText /> {loadingPdf ? 'Đang tải PDF…' : can.adjustmentPdf ? 'Xem PDF điều chỉnh' : 'PDF xem nhanh'}
                </Button>
              ))}
            {can.email && (
              <Button size="sm" variant="outline" onClick={() => setAction('email')}>
                <Mail /> Gửi email
              </Button>
            )}
            {can.replacement && (
              <Button size="sm" variant="outline" onClick={() => setAction('replacement')} title="Kế toán đã lập hóa đơn thay thế trên Viettel — nhập số hóa đơn mới để gắn vào phiếu.">
                <Replace /> Nhập HĐ thay thế
              </Button>
            )}
            {can.invoiceDate && (
              <Button size="sm" variant="outline" onClick={() => setAction('date')} title="Đổi NGÀY hóa đơn (chỉ ngày hiển thị) — dùng khi HĐ thay thế lập sang ngày khác.">
                <CalendarClock /> Cập nhật ngày HĐ
              </Button>
            )}
            {can.resend && (
              <Button size="sm" variant={promo ? 'outline' : 'default'} onClick={resend} title={promo ? promoBlockMessage(i) : 'Gửi lại hóa đơn lên cơ quan thuế'}>
                <Send /> {promo ? 'Không gửi được' : 'Gửi lại'}
              </Button>
            )}
            {can.recover && (
              <Button size="sm" variant="outline" onClick={() => setAction('recover')} title="Đơn chưa được cấp số: tra số hóa đơn theo mã giao dịch cũ rồi gửi cơ quan thuế (KHÔNG tạo hóa đơn mới).">
                <Search /> Tra số Viettel
              </Button>
            )}
            {can.compensate && (
              <Button size="sm" variant="outline" onClick={() => setAction('compensate')} title="Hóa đơn đã lập bù trên Viettel: nhập số hóa đơn, máy tra trên Viettel rồi gắn vào đơn. KHÔNG gửi lại hóa đơn.">
                <ShieldCheck /> Tra Viettel đền bù
              </Button>
            )}
            {can.logs && (
              <Button size="sm" variant="outline" onClick={() => setAction('logs')}>
                <History /> Nhật ký CQT
              </Button>
            )}
            {can.adjust && (
              <Button size="sm" variant="outline" onClick={() => setAction('adjust')}>
                <RotateCcw /> {returnActionLabel(i)}
              </Button>
            )}
            <Button size="sm" variant="ghost" onClick={onClose}>
              Đóng
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
      {action === 'email' && <EmailPortalDialog item={i} onClose={back} />}
      {action === 'resend' && <ResendReviewDialog item={i} onClose={back} onDone={done} />}
      {(action === 'recover' || action === 'compensate') && <RecoverNoDialog item={i} mode={action} onClose={back} onDone={done} />}
      {action === 'replacement' && <ReplacementDialog item={i} onClose={back} onDone={done} />}
      {action === 'date' && <InvoiceDateDialog item={i} onClose={back} onDone={done} />}
      {action === 'logs' && <CqtLogDialog item={i} onClose={back} />}
      {action === 'adjust' && <ReturnAdjustmentDialog item={i} onClose={back} onDone={done} />}
    </>
  )
}

/** Gửi hoá đơn tới một hoặc nhiều email qua portal Viettel (đúng định dạng hoá đơn chính thức) — như modal "Gửi email" màn cũ. */
function EmailPortalDialog({ item, onClose }: { item: EinvoiceStatusRow; onClose: () => void }) {
  const [emails, setEmails] = useState<string[]>([''])
  const [error, setError] = useState('')
  const send = useEinvoiceEmailPortal()

  async function submit() {
    const c = cleanEmails(emails)
    if (c.error) return setError(c.error)
    setError('')
    try {
      const res = await send.mutateAsync({ saleLedgerId: Number(item.sale_ledger_id ?? 0), emails: c.emails })
      toast.success(res.message || 'Đã gửi email hóa đơn thành công.')
      onClose()
    } catch (e) {
      setError(e instanceof ApiError ? e.message : 'Không thể gửi email.')
    }
  }

  return (
    <Dialog open onOpenChange={(o) => !o && !send.isPending && onClose()}>
      <DialogContent className="sm:max-w-md">
        <DialogHeader>
          <DialogTitle>Gửi email hóa đơn · {item.local_ledger_code}</DialogTitle>
          <DialogDescription>Gửi qua portal Viettel tới một hoặc nhiều địa chỉ.</DialogDescription>
        </DialogHeader>
        <div className="flex flex-col gap-2">
          {emails.map((v, n) => (
            <div key={n} className="flex items-center gap-2">
              <Input
                type="email"
                aria-label={`Email ${n + 1}`}
                placeholder="email@vidu.vn"
                value={v}
                onChange={(e) => setEmails((xs) => xs.map((x, k) => (k === n ? e.target.value : x)))}
              />
              {emails.length > 1 && (
                <Button size="icon-sm" variant="ghost" aria-label={`Bỏ email ${n + 1}`} onClick={() => setEmails((xs) => xs.filter((_, k) => k !== n))}>
                  <X />
                </Button>
              )}
            </div>
          ))}
          <Button size="sm" variant="outline" className="self-start" onClick={() => setEmails((xs) => [...xs, ''])} disabled={send.isPending}>
            <Plus /> Thêm email
          </Button>
          {error && <p className="text-sm text-destructive">{error}</p>}
        </div>
        <DialogFooter>
          <Button size="sm" variant="ghost" onClick={onClose} disabled={send.isPending}>
            Huỷ
          </Button>
          <Button size="sm" onClick={() => void submit()} disabled={send.isPending}>
            <Mail /> {send.isPending ? 'Đang gửi…' : 'Gửi email'}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
