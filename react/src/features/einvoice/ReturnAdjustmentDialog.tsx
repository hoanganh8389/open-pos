// [2026-11-25 Võ Hoàng] Phiếu điều chỉnh hoàn hàng của màn "Kiểm tra gửi thuế": xem trước rồi mới phát hành (như trang cũ) (đóng góp)
import { useEffect, useState } from 'react'
import { Loader2, Send } from 'lucide-react'
import { ApiError } from '@/api/client'
import type { EinvoiceStatusRow } from '@/api/backofficeWp'
import { einvoiceThaoTac, type ReturnAdjustment } from '@/api/einvoiceThaoTac'
import { useEinvoiceAction } from '@/api/hooks/einvoiceThaoTac'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { cn } from '@/lib/utils'
import { DataTable } from '@/shared/ui/page'
import { ErrorState, LoadingState } from '@/shared/ui/states'
import { useSubmitGuard } from '@/shared/ui/useSubmitGuard'

// Trang cũ: openReturnAdjustment (tgs_viettel_preview_return_adjustment — chỉ dựng xem trước, KHÔNG phát hành) rồi
// TGSReturnTaxPreview.open: tờ hoá đơn điều chỉnh giảm (khối hoá đơn gốc, bên bán / bên mua, dòng hàng số âm, cộng tiền).
// Nút "Gửi hóa đơn điều chỉnh →" chỉ có khi status = preview_required và có id — bấm mới gọi
// tgs_viettel_confirm_return_adjustment (phát hành + gửi CQT). Lỗi: báo đỏ, nút đổi thành "Gửi lại Viettel/CQT".

type Rec = Record<string, unknown>
const s = (v: unknown) => String(v ?? '').trim()
const n = (v: unknown) => Number(v ?? 0) || 0
const plain = (v: unknown) => n(v).toLocaleString('vi-VN', { maximumFractionDigits: 2 })
/** Số điều chỉnh GIẢM hiện kèm dấu trừ như tờ Viettel thật (payload vẫn gửi số dương). */
const neg = (v: unknown) => (n(v) === 0 ? '0' : `−${plain(Math.abs(n(v)))}`)
/** Mã thuế suất âm của Viettel: -2 KCT, -1 KKKNT. */
function taxLabel(pct: unknown): string {
  const x = Number(pct)
  if (x === -2) return 'KCT'
  if (x === -1) return 'KKKNT'
  return Number.isFinite(x) ? `${x}%` : s(pct)
}

export function ReturnAdjustmentDialog({ item, onClose, onDone }: { item: EinvoiceStatusRow; onClose: () => void; onDone: () => void }) {
  const queueId = Number(item.queue_id ?? 0)
  const [adj, setAdj] = useState<ReturnAdjustment | null>(null)
  const [loadError, setLoadError] = useState<unknown>(queueId ? null : new Error('Không xác định được yêu cầu điều chỉnh.'))
  // [2026-11-28 10:30 PM Võ Hoàng] Thử lại 28/11: mở lại phiếu đã gửi lỗi thì hiện ngay lỗi lần trước + nút "Gửi lại"; khung báo đặt trên
  // bản xem trước (trước nằm dưới, phải cuộn mới thấy) (đóng góp)
  const lastError = item.invoice_state === 'error' ? s(item.error_message) : ''
  const [feedback, setFeedback] = useState<{ ok: boolean; text: string } | null>(lastError ? { ok: false, text: `Lần gửi trước lỗi: ${lastError}` } : null)
  const [sent, setSent] = useState(false)
  const confirm = useEinvoiceAction(() => einvoiceThaoTac.adjustmentConfirm(queueId))

  useEffect(() => {
    if (!queueId) return
    let alive = true
    einvoiceThaoTac.adjustmentPreview(queueId).then(
      (r) => alive && setAdj(r),
      (e) => alive && setLoadError(e),
    )
    return () => {
      alive = false
    }
  }, [queueId])

  // Khoá đồng bộ: bấm "Gửi hóa đơn điều chỉnh" hai lần liền chỉ phát hành một lần.
  const lock = useSubmitGuard()

  async function send() {
    if (lock.isPending()) return
    setFeedback(null)
    await lock.run(async () => {
      try {
        const r = await confirm.mutateAsync(undefined)
        setFeedback({ ok: true, text: r.message || 'Đã gửi hóa đơn điều chỉnh lên CQT thành công.' })
        setAdj((a) => (a ? { ...a, status: 'done', invoice_no: r.invoice_no || a.invoice_no } : a))
        setSent(true)
      } catch (e) {
        setFeedback({ ok: false, text: e instanceof ApiError ? e.message : 'Gửi hóa đơn điều chỉnh thất bại.' })
      }
    })
  }

  function close() {
    if (confirm.isPending || lock.isPending()) return
    if (sent) onDone()
    else onClose()
  }

  const canConfirm = !sent && adj?.status === 'preview_required' && n(adj.id) > 0
  const preview = (adj?.preview ?? null) as Rec | null
  const hasPreview = !!preview && Array.isArray(preview.items)
  const nothing = !!adj && (!adj.status || adj.status === 'not_required')

  return (
    <Dialog open onOpenChange={(o) => !o && close()}>
      <DialogContent restoreFocus className="sm:max-w-5xl">
        <DialogHeader>
          <DialogTitle>Kiểm tra hóa đơn điều chỉnh trước khi gửi thuế · {item.local_ledger_code || '-'}</DialogTitle>
          <DialogDescription>
            {preview ? `Phiếu hoàn ${s(preview.return_code) || '--'} · ${s(preview.return_scope_label) || 'Hoàn một phần hóa đơn'} · ` : ''}
            {adj?.status === 'done' ? 'Đã gửi Viettel/CQT' : 'Chưa phát hành'}
          </DialogDescription>
        </DialogHeader>
        <div className="max-h-[70vh] overflow-y-auto">
          {feedback && (
            <p role={feedback.ok ? 'status' : 'alert'} className={cn('mb-3 rounded-md p-2 text-sm', feedback.ok ? 'bg-success/10 text-success' : 'bg-destructive/10 text-destructive')}>
              {feedback.text}
            </p>
          )}
          {loadError ? (
            <ErrorState title="Không xem được hóa đơn điều chỉnh" error={loadError} />
          ) : !adj ? (
            <LoadingState>Đang dựng xem trước hóa đơn điều chỉnh…</LoadingState>
          ) : nothing ? (
            <p className="text-sm text-muted-foreground">Không có gì để điều chỉnh cho phiếu hoàn này.</p>
          ) : hasPreview ? (
            <AdjustmentPaper adj={adj} preview={preview} />
          ) : (
            <StatusBox adj={adj} />
          )}
          {confirm.isPending && <p className="mt-3 rounded-md bg-primary/10 p-2 text-sm text-primary">Không đóng cửa sổ cho tới khi nhận được kết quả từ Viettel.</p>}
        </div>
        <DialogFooter>
          <Button size="sm" variant={sent ? 'default' : 'outline'} onClick={close} disabled={confirm.isPending}>
            {sent ? 'Xong' : 'Đóng'}
          </Button>
          {canConfirm && (
            <Button size="sm" onClick={() => void send()} disabled={confirm.isPending}>
              {confirm.isPending ? <Loader2 className="animate-spin" /> : <Send />}
              {confirm.isPending ? 'Đang phát hành và gửi CQT…' : feedback && !feedback.ok ? 'Gửi lại Viettel/CQT' : 'Gửi hóa đơn điều chỉnh →'}
            </Button>
          )}
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}

function StatusBox({ adj }: { adj: ReturnAdjustment }) {
  const isError = adj.status === 'error' || adj.status === 'blocked'
  const title = adj.status === 'blocked' ? 'Chưa thể điều chỉnh thuế' : adj.status === 'done' ? 'Đã gửi điều chỉnh thuế' : 'Trạng thái điều chỉnh thuế'
  return (
    <div className="space-y-2 text-sm">
      <h3 className={cn('text-lg font-semibold', isError ? 'text-destructive' : 'text-success')}>{title}</h3>
      <p>{adj.message || 'Không có thông tin trạng thái.'}</p>
      {adj.invoice_no && (
        <p>
          <b>Số hóa đơn:</b> {adj.invoice_no}
        </p>
      )}
    </div>
  )
}

function Info({ label, value }: { label: string; value: unknown }) {
  return (
    <div>
      {label}: <b>{s(value) || '--'}</b>
    </div>
  )
}

function AdjustmentPaper({ adj, preview: p }: { adj: ReturnAdjustment; preview: Rec }) {
  // Chỉ dòng hàng thật (có tên) — dòng tổng rỗng tên trong payload không in trên tờ hoá đơn.
  const rows = ((p.items as Rec[]) ?? []).filter((it) => s(it.itemName) !== '')
  const totals = (p.totals ?? {}) as Rec
  const buyer = (p.buyer ?? {}) as Rec
  const seller = (p.seller ?? {}) as Rec
  return (
    <div className="space-y-2 rounded-lg border bg-card p-4 text-xs">
      <div className="text-center">
        <div className="text-base font-bold uppercase">Hóa đơn giá trị gia tăng</div>
        <div className="text-muted-foreground italic">(Điều chỉnh giảm cho hóa đơn đã lập)</div>
        <div className="text-warning">Mã CQT: [PREVIEW — chưa phát hành]</div>
      </div>
      <div className="rounded-md border border-warning/50 bg-warning/10 p-2">
        <div className="mb-1 font-semibold">Hóa đơn gốc bị điều chỉnh</div>
        <div className="grid grid-cols-2 gap-x-4 gap-y-1 sm:grid-cols-4">
          <Info label="Mẫu số" value={p.original_template_code} />
          <Info label="Ký hiệu" value={p.original_invoice_series} />
          <Info label="Số hóa đơn" value={p.original_invoice_no} />
          <Info label="Ngày hóa đơn" value={p.original_issue_date} />
        </div>
      </div>
      <div className="rounded-md border p-2">
        <div className="font-semibold uppercase">Đơn vị bán hàng: {s(seller.name)}</div>
        <div>Mã số thuế: {s(seller.tax_code)}</div>
        <div>Địa chỉ: {s(seller.address)}</div>
        <div>Điện thoại: {s(seller.phone)}</div>
      </div>
      {/* Đúng giá trị payload gửi đi (chép người mua của hoá đơn GỐC), không tự đổi nhãn. */}
      <div className="grid gap-x-4 rounded-md border p-2 sm:grid-cols-2">
        <div>
          Họ tên người mua: <b>{s(buyer.name)}</b>
        </div>
        <div>Tên đơn vị: {s(buyer.company_name)}</div>
        <div>Mã số thuế: {s(buyer.tax_code)}</div>
        <div>Địa chỉ: {s(buyer.address)}</div>
        <div>Điện thoại: {s(buyer.phone)}</div>
        <div>
          Hình thức TT: <b>{s(p.payment_method_name) || 'TM/CK'}</b>
        </div>
      </div>
      <DataTable>
        <TableHeader>
          <TableRow>
            <TableHead className="w-8 text-center">STT</TableHead>
            <TableHead>Tên hàng hóa, dịch vụ</TableHead>
            <TableHead className="text-center">ĐVT</TableHead>
            <TableHead className="text-center">SL hoàn</TableHead>
            <TableHead className="text-right">Đơn giá</TableHead>
            <TableHead className="text-right">Thành tiền</TableHead>
            <TableHead className="text-center">Thuế suất</TableHead>
            <TableHead className="text-right">Tiền thuế</TableHead>
            <TableHead className="text-right">TT sau thuế</TableHead>
          </TableRow>
        </TableHeader>
        <TableBody>
          {rows.length === 0 ? (
            <TableRow>
              <TableCell colSpan={9} className="text-center text-muted-foreground">Không có dòng hàng nào để điều chỉnh.</TableCell>
            </TableRow>
          ) : (
            rows.map((it, i) => {
              const note = s(it.itemNote)
              return (
                <TableRow key={i}>
                  <TableCell className="text-center">{i + 1}</TableCell>
                  <TableCell className="whitespace-normal">
                    {note ? `${note} của hàng hóa dịch vụ: ${s(it.itemName)}` : s(it.itemName)}
                    {s(it.itemCode) && <div className="text-muted-foreground">{s(it.itemCode)}</div>}
                  </TableCell>
                  <TableCell className="text-center">{s(it.unitName)}</TableCell>
                  <TableCell className="text-center">{n(it.quantity)}</TableCell>
                  <TableCell className="text-right">{plain(it.unitPrice)}</TableCell>
                  <TableCell className="text-right">{neg(it.itemTotalAmountWithoutTax)}</TableCell>
                  <TableCell className="text-center">{taxLabel(it.taxPercentage)}</TableCell>
                  <TableCell className="text-right">{neg(it.taxAmount)}</TableCell>
                  <TableCell className="text-right">{neg(it.itemTotalAmountWithTax)}</TableCell>
                </TableRow>
              )
            })
          )}
          {rows.length > 0 && s(p.invoice_note) && (
            <TableRow>
              <TableCell />
              <TableCell colSpan={8} className="whitespace-normal italic">
                {s(p.invoice_note)}
              </TableCell>
            </TableRow>
          )}
        </TableBody>
      </DataTable>
      <dl className="ml-auto grid max-w-sm grid-cols-[1fr_auto] gap-x-4 gap-y-0.5 text-sm">
        <dt>Cộng tiền hàng giảm:</dt>
        <dd className="text-right font-semibold">−{plain(totals.total_before_tax)}</dd>
        <dt>Cộng tiền thuế giảm:</dt>
        <dd className="text-right font-semibold">−{plain(totals.total_tax)}</dd>
        <dt className="font-semibold text-destructive">Tổng điều chỉnh giảm:</dt>
        <dd className="text-right font-semibold text-destructive">−{plain(totals.total_after_tax)}đ</dd>
      </dl>
      {s(p.adjusted_note) && (
        <p className="rounded-md border border-dashed p-2">
          Lý do sai sót: <b>{s(p.adjusted_note)}</b>
        </p>
      )}
      {adj.invoice_no && (
        <p className="text-success">
          Số hóa đơn điều chỉnh: <b>{adj.invoice_no}</b>
        </p>
      )}
    </div>
  )
}
