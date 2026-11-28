// [2026-11-27 05:30 PM Võ Hoàng] Nút thuế "thông minh" ở hộp xem lại đơn bán / phiếu hoàn: đã lên thuế thì hiện dấu "Đã lên thuế · số HĐ"
// + nút xem PDF (không còn nút gửi); chưa thì nút gửi / gửi lại; phiếu hoàn chờ HĐ gốc / không cần điều chỉnh thì nói rõ (đóng góp)
import { useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { CheckCircle2, Clock, FileText, Loader2, ReceiptText, Send } from 'lucide-react'
import { backofficeWp, type EinvoiceStatusRow } from '@/api/backofficeWp'
import { einvoice, type EinvoiceReturn, type EinvoiceSale, type SaleInvoice } from '@/api/einvoice'
import { einvoiceThaoTac } from '@/api/einvoiceThaoTac'
import { Button } from '@/components/ui/button'
import { cn } from '@/lib/utils'
import { EinvoicePdfDialog } from './EinvoicePdfDialog'
import { ReturnAdjustmentDialog } from './ReturnAdjustmentDialog'

export type SaleTaxView =
  | { kind: 'loading' }
  | { kind: 'done'; invoiceNo: string }
  | { kind: 'cqt'; invoiceNo: string }
  | { kind: 'retry' }
  | { kind: 'send' }

/** Hoá đơn của phiếu bán → nút hiện ở hộp xem lại đơn. */
export function saleTaxView(sale: EinvoiceSale | undefined, loading: boolean): SaleTaxView {
  if (loading) return { kind: 'loading' }
  const inv: SaleInvoice | null | undefined = sale?.invoice
  if (!inv) return { kind: 'send' }
  if (inv.state === 'done' && inv.issued) return { kind: 'done', invoiceNo: inv.invoiceNo }
  if (inv.issued) return { kind: 'cqt', invoiceNo: inv.invoiceNo } // đã có số, chưa gửi CQT xong
  if (inv.state === 'skipped') return { kind: 'send' }
  return { kind: 'retry' }
}

export type ReturnTaxView =
  | { kind: 'loading' }
  | { kind: 'not_synced' }
  | { kind: 'no_original' }
  | { kind: 'none' }
  | { kind: 'waiting'; message: string }
  | { kind: 'not_required'; message: string }
  | { kind: 'send'; retry: boolean }
  | { kind: 'done'; invoiceNo: string }

/** Phiếu điều chỉnh của phiếu hoàn → nút hiện ở hộp xem lại phiếu hoàn. */
export function returnTaxView(r: EinvoiceReturn | undefined, loading: boolean): ReturnTaxView {
  if (loading) return { kind: 'loading' }
  if (!r || !r.mirrored) return { kind: 'not_synced' }
  const a = r.adjustment
  if (!a) return r.saleInvoice?.issued ? { kind: 'none' } : { kind: 'no_original' }
  switch (a.status) {
    case 'done':
      return { kind: 'done', invoiceNo: a.invoiceNo }
    case 'blocked':
      return { kind: 'waiting', message: a.message }
    case 'skipped':
      return { kind: 'not_required', message: a.message }
    case 'error':
      return { kind: 'send', retry: true }
    default:
      return { kind: 'send', retry: false }
  }
}

function Stamp({ tone, icon, children, title }: { tone: 'ok' | 'warn' | 'muted'; icon: React.ReactNode; children: React.ReactNode; title?: string }) {
  return (
    <span
      title={title}
      className={cn(
        'inline-flex h-9 items-center gap-1.5 rounded-md border px-3 text-sm font-medium [&_svg]:size-4',
        tone === 'ok' && 'border-success/40 bg-success/10 text-success',
        tone === 'warn' && 'border-warning/40 bg-warning/10 text-warning',
        tone === 'muted' && 'text-muted-foreground',
      )}
    >
      {icon}
      {children}
    </span>
  )
}

/** Hộp xem lại đơn bán: đã lên thuế → dấu + PDF; chưa → "Hoá đơn điện tử" / "Gửi lại hoá đơn" (mở EinvoiceDialog qua onSend). */
export function SaleTaxButtons({ orderId, enabled, onSend }: { orderId: string; enabled: boolean; onSend: () => void }) {
  const q = useQuery({ queryKey: ['einvoiceSale', orderId], queryFn: () => einvoice.sale(orderId), enabled, staleTime: 5_000 })
  const [pdfOpen, setPdfOpen] = useState(false)
  if (!enabled) {
    return (
      <Button variant="outline" disabled>
        <ReceiptText /> Hoá đơn điện tử
      </Button>
    )
  }
  const v = saleTaxView(q.data, q.isLoading)
  const ledgerId = q.data?.saleLedgerId ?? 0
  return (
    <>
      {v.kind === 'loading' && (
        <Button variant="outline" disabled>
          <Loader2 className="animate-spin" /> Hoá đơn điện tử
        </Button>
      )}
      {v.kind === 'done' && (
        <Stamp tone="ok" icon={<CheckCircle2 />}>
          Đã lên thuế · {v.invoiceNo}
        </Stamp>
      )}
      {v.kind === 'cqt' && (
        <Button variant="outline" className="text-warning" onClick={onSend} title="Hoá đơn đã có số nhưng chưa gửi cơ quan thuế xong">
          <Send /> Gửi lại CQT · {v.invoiceNo}
        </Button>
      )}
      {(v.kind === 'done' || v.kind === 'cqt') && ledgerId > 0 && (
        <Button variant="outline" onClick={() => setPdfOpen(true)}>
          <FileText /> PDF hoá đơn
        </Button>
      )}
      {v.kind === 'retry' && (
        <Button variant="outline" className="text-destructive" onClick={onSend}>
          <Send /> Gửi lại hoá đơn
        </Button>
      )}
      {v.kind === 'send' && (
        <Button variant="outline" onClick={onSend}>
          <ReceiptText /> Hoá đơn điện tử
        </Button>
      )}
      {pdfOpen && (
        <EinvoicePdfDialog
          title={`Hoá đơn ${v.kind === 'done' || v.kind === 'cqt' ? v.invoiceNo : ''}`}
          fileName={`hoa-don-${v.kind === 'done' || v.kind === 'cqt' ? v.invoiceNo : ledgerId}.pdf`}
          load={() => backofficeWp.einvoicePdf(ledgerId)}
          onClose={() => setPdfOpen(false)}
        />
      )}
    </>
  )
}

/** Hộp xem lại phiếu hoàn: đã lên thuế → dấu + PDF điều chỉnh; chờ gửi → "Gửi HĐ điều chỉnh" (xem trước rồi gửi); còn lại nói rõ lý do. */
export function ReturnTaxButtons({ returnId, returnCode }: { returnId: string; returnCode: string }) {
  const qc = useQueryClient()
  const q = useQuery({ queryKey: ['einvoiceReturn', returnId], queryFn: () => einvoice.returnStatus(returnId), staleTime: 5_000 })
  const [pdfOpen, setPdfOpen] = useState(false)
  const [adjustOpen, setAdjustOpen] = useState(false)
  const v = returnTaxView(q.data, q.isLoading)
  const d = q.data
  const adjItem: EinvoiceStatusRow | null =
    d?.adjustment && d.returnLedgerId
      ? {
          row_key: `return_adjustment:${d.adjustment.queueId}`,
          document_type: 'return_adjustment',
          invoice_state: d.adjustment.status,
          queue_id: d.adjustment.queueId,
          return_ledger_id: d.returnLedgerId,
          sale_ledger_id: d.saleLedgerId ?? 0,
          local_ledger_code: returnCode,
          invoice_no: d.adjustment.invoiceNo,
          error_message: d.adjustment.message,
        }
      : null
  const refresh = () => void qc.invalidateQueries({ queryKey: ['einvoiceReturn', returnId] })

  return (
    <>
      {v.kind === 'loading' && (
        <Button variant="outline" disabled>
          <Loader2 className="animate-spin" /> Hoá đơn điều chỉnh
        </Button>
      )}
      {v.kind === 'not_synced' && (
        <Stamp tone="muted" icon={<Clock />} title="Website chưa nhận phiếu hoàn từ kế toán; thử lại sau ít phút.">
          Chưa đồng bộ thuế
        </Stamp>
      )}
      {v.kind === 'no_original' && (
        <Stamp tone="muted" icon={<Clock />} title="Đơn gốc chưa xuất hoá đơn thuế nên không có gì để điều chỉnh.">
          Đơn gốc chưa xuất HĐ
        </Stamp>
      )}
      {v.kind === 'none' && (
        <Stamp tone="muted" icon={<Clock />} title="Chưa lập phiếu điều chỉnh cho phiếu hoàn này.">
          Chưa có phiếu điều chỉnh
        </Stamp>
      )}
      {v.kind === 'waiting' && (
        <Stamp tone="warn" icon={<Clock />} title={v.message}>
          Chờ HĐ đơn gốc
        </Stamp>
      )}
      {v.kind === 'not_required' && (
        <Stamp tone="muted" icon={<CheckCircle2 />} title={v.message}>
          Không cần điều chỉnh HĐ
        </Stamp>
      )}
      {v.kind === 'send' && (
        <Button variant="outline" className={v.retry ? 'text-destructive' : undefined} disabled={!adjItem} onClick={() => setAdjustOpen(true)}>
          <Send /> {v.retry ? 'Gửi lại HĐ điều chỉnh' : 'Gửi HĐ điều chỉnh'}
        </Button>
      )}
      {v.kind === 'done' && (
        <>
          <Stamp tone="ok" icon={<CheckCircle2 />}>
            Đã lên thuế · {v.invoiceNo}
          </Stamp>
          <Button variant="outline" onClick={() => setPdfOpen(true)}>
            <FileText /> PDF điều chỉnh
          </Button>
        </>
      )}
      {pdfOpen && d?.returnLedgerId && (
        <EinvoicePdfDialog
          title={`Hoá đơn điều chỉnh ${v.kind === 'done' ? v.invoiceNo : ''}`}
          fileName={`hoa-don-dieu-chinh-${v.kind === 'done' ? v.invoiceNo : d.returnLedgerId}.pdf`}
          load={() => einvoiceThaoTac.adjustmentPdf(d.returnLedgerId!)}
          onClose={() => setPdfOpen(false)}
        />
      )}
      {adjustOpen && adjItem && (
        <ReturnAdjustmentDialog
          item={adjItem}
          onClose={() => {
            setAdjustOpen(false)
            refresh()
          }}
          onDone={() => {
            setAdjustOpen(false)
            refresh()
          }}
        />
      )}
    </>
  )
}
