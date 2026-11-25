// [2026-11-25 Võ Hoàng] Chi tiết chứng từ của màn "Kiểm tra gửi thuế": xem PDF hoá đơn, gửi email qua portal Viettel (đóng góp)
import { useEffect, useState } from 'react'
import { Download, FileText, Mail, Plus, SquareArrowOutUpRight, X } from 'lucide-react'
import { toast } from 'sonner'
import { formatVnd } from '@tgs/pos-core'
import { ApiError } from '@/api/client'
import { backofficeWp, type EinvoicePdf, type EinvoiceStatusRow } from '@/api/backofficeWp'
import { useEinvoiceEmailPortal } from '@/api/hooks/wpBackoffice'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { cn } from '@/lib/utils'
import { canViewPdf, cleanEmails, friendlyError, isPromoOnlyRow, promoBlockMessage, rowNote, rowTime, stateLabel, stateTone, TONE_CLASS } from './taxStatus'
import { openLegacyTaxPage } from './legacyTaxPage'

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
  const [emailOpen, setEmailOpen] = useState(false)
  useEffect(() => () => { if (pdf) URL.revokeObjectURL(pdf.url) }, [pdf])

  if (!item) return null
  const i = item
  const isReturn = i.document_type === 'return_adjustment'
  const promo = isPromoOnlyRow(i)
  const note = rowNote(i)
  const ledgerId = Number(i.sale_ledger_id ?? 0)

  async function viewPdf() {
    setLoadingPdf(true)
    try {
      const res = await backofficeWp.einvoicePdf(ledgerId)
      setPdf({ url: pdfBlobUrl(res), name: res.file_name || `hoa-don-${i.invoice_no ?? ledgerId}.pdf` })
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

  return (
    <>
      <Dialog open onOpenChange={(o) => !o && onClose()}>
        <DialogContent className="sm:max-w-2xl">
          <DialogHeader>
            <DialogTitle>
              {isReturn ? 'Phiếu điều chỉnh' : 'Hóa đơn bán'} · {i.local_ledger_code || '-'}
            </DialogTitle>
            <DialogDescription>{note || 'Chi tiết chứng từ gửi thuế'}</DialogDescription>
          </DialogHeader>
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
          {pdf && <iframe title={`PDF ${i.invoice_no ?? ''}`} src={pdf.url} className="h-[60vh] w-full rounded-lg border" />}
          <DialogFooter className="flex-wrap gap-2">
            {canViewPdf(i) && (
              <>
                {pdf ? (
                  <Button size="sm" variant="outline" onClick={download}>
                    <Download /> Tải PDF
                  </Button>
                ) : (
                  <Button size="sm" variant="outline" onClick={() => void viewPdf()} disabled={loadingPdf}>
                    <FileText /> {loadingPdf ? 'Đang tải PDF…' : 'PDF xem nhanh'}
                  </Button>
                )}
                <Button size="sm" variant="outline" onClick={() => setEmailOpen(true)}>
                  <Mail /> Gửi email
                </Button>
              </>
            )}
            <Button
              size="sm"
              variant="outline"
              title="Gửi lại, tra số Viettel, đền bù, nhập HĐ thay thế, đổi ngày HĐ, điều chỉnh hoàn hàng, nhật ký CQT — làm ở màn cũ"
              onClick={() => {
                onClose()
                openLegacyTaxPage()
              }}
            >
              <SquareArrowOutUpRight /> {i.invoice_state === 'done' || isReturn ? 'Thao tác khác (màn cũ)' : 'Gửi lại (màn cũ)'}
            </Button>
            <Button size="sm" variant="ghost" onClick={onClose}>
              Đóng
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
      {emailOpen && <EmailPortalDialog item={i} onClose={() => setEmailOpen(false)} />}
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
