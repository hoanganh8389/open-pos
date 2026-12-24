// [2026-11-25 Võ Hoàng] Hộp thao tác của màn "Kiểm tra gửi thuế": tra số Viettel, đền bù, HĐ thay thế, ngày HĐ, nhật ký CQT (đóng góp)
import { useState, type FormEvent, type ReactNode } from 'react'
import { RefreshCw } from 'lucide-react'
import { toast } from 'sonner'
import { ApiError } from '@/api/client'
import type { EinvoiceStatusRow } from '@/api/backofficeWp'
import { einvoiceThaoTac } from '@/api/einvoiceThaoTac'
import { useEinvoiceAction, useEinvoiceLogs } from '@/api/hooks/einvoiceThaoTac'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { cn } from '@/lib/utils'
import { ErrorState, LoadingState } from '@/shared/ui/states'
import { stateLabel, stateTone, TONE_CLASS } from './taxStatus'
import { DateInput } from '@/shared/ui/date'
import { useSubmitGuard } from '@/shared/ui/useSubmitGuard'

// Cùng luồng với trang cũ (pos-viettel-tax.js), thay window.prompt bằng hộp nhập:
//   • Tra số Viettel: tra theo mã giao dịch cũ (KHÔNG tạo hoá đơn mới). Tra hụt mà máy chủ cho nhập tay (allow_manual) → hiện ô
//     nhập số hoá đơn, gửi lại kèm số.
//   • Tra Viettel đền bù: bắt buộc nhập số hoá đơn; máy chủ tra số đó trên Viettel, có thật mới gắn vào đơn. KHÔNG gửi lại.
//   • Nhập HĐ thay thế / Cập nhật ngày HĐ: số / ngày + mật khẩu xác nhận — máy chủ kiểm mật khẩu như trang cũ.
//   • Nhật ký CQT ("Kiểm tra tính năng"): trạng thái gần nhất + nhật ký kỹ thuật (20 dòng).

const msg = (e: unknown, fallback: string) => (e instanceof ApiError ? e.message : fallback)

function ActionDialog({
  title,
  description,
  busy: pending,
  error,
  submitLabel,
  onSubmit,
  onClose,
  children,
}: {
  title: string
  description: ReactNode
  busy: boolean
  error: string
  submitLabel: string
  onSubmit: () => Promise<void> | void
  onClose: () => void
  children?: ReactNode
}) {
  // Khoá đồng bộ: Enter + bấm nút cùng lượt vẽ chỉ gửi một lần (trạng thái của mutation chỉ khoá sau khi vẽ lại).
  const guard = useSubmitGuard()
  const busy = pending || guard.busy
  function submit(e: FormEvent) {
    e.preventDefault()
    if (pending || guard.isPending()) return
    void guard.run(async () => {
      await onSubmit()
    })
  }
  return (
    <Dialog open onOpenChange={(o) => !o && !busy && !guard.isPending() && onClose()}>
      <DialogContent restoreFocus className="sm:max-w-md">
        <form onSubmit={submit} className="grid gap-3">
          <DialogHeader>
            <DialogTitle>{title}</DialogTitle>
            <DialogDescription>{description}</DialogDescription>
          </DialogHeader>
          {children}
          {error && (
            <p role="alert" className="rounded-md bg-destructive/10 px-3 py-2 text-sm text-destructive">
              {error}
            </p>
          )}
          <DialogFooter>
            <Button type="button" size="sm" variant="ghost" onClick={onClose} disabled={busy}>
              Huỷ
            </Button>
            <Button type="submit" size="sm" disabled={busy}>
              {busy ? 'Đang xử lý…' : submitLabel}
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  )
}

function TextField({ label, value, onChange, type = 'text', placeholder }: { label: string; value: string; onChange: (v: string) => void; type?: string; placeholder?: string }) {
  return (
    <label className="grid gap-1 text-sm">
      <span className="text-muted-foreground">{label}</span>
      <Input aria-label={label} type={type} value={value} placeholder={placeholder} autoComplete={type === 'password' ? 'off' : undefined} onChange={(e) => onChange(e.target.value)} />
    </label>
  )
}

type Props = { item: EinvoiceStatusRow; onClose: () => void; onDone: () => void }
const ledgerOf = (i: EinvoiceStatusRow) => Number(i.sale_ledger_id ?? 0)

/** Tra số Viettel (mode recover) hoặc Tra Viettel đền bù (mode compensate). */
export function RecoverNoDialog({ item, mode, onClose, onDone }: Props & { mode: 'recover' | 'compensate' }) {
  const [manual, setManual] = useState('')
  const [askManual, setAskManual] = useState(mode === 'compensate')
  const [error, setError] = useState('')
  const run = useEinvoiceAction((o: { manualInvoiceNo?: string; compensate?: boolean }) => einvoiceThaoTac.recoverNo(ledgerOf(item), o))
  const code = item.local_ledger_code || ''

  async function submit() {
    const no = manual.trim()
    if (askManual && !no) return setError('Chưa nhập số hóa đơn.')
    setError('')
    try {
      const r = await run.mutateAsync(mode === 'compensate' ? { manualInvoiceNo: no, compensate: true } : no ? { manualInvoiceNo: no } : {})
      toast.success(r.message || 'Đã tra số hóa đơn.')
      onDone()
    } catch (e) {
      const d = (e instanceof ApiError && e.details && typeof e.details === 'object' ? e.details : {}) as { allow_manual?: boolean }
      // Tự tra không ra: nếu hoá đơn ĐÃ có trên Viettel, cho nhập tay số hoá đơn (như trang cũ).
      if (mode === 'recover' && !no && d.allow_manual) {
        setAskManual(true)
        return setError('Không tự tra được số. Nếu bạn THẤY hóa đơn đã có trên Viettel, nhập SỐ HÓA ĐƠN vào ô trên (vd C26MLY53566) để lưu vào hệ thống.')
      }
      setError(msg(e, 'Không tra được số hóa đơn.'))
    }
  }

  const compensate = mode === 'compensate'
  return (
    <ActionDialog
      title={`${compensate ? 'Tra Viettel đền bù' : 'Tra số Viettel'}${code ? ` — đơn ${code}` : ''}`}
      description={
        compensate
          ? 'Nhập SỐ HÓA ĐƠN đã lập trên Viettel (vd C26MPT12345). Máy sẽ tra số này trên Viettel; có thật thì gắn vào đơn và chuyển đơn thành "đã gửi thuế". KHÔNG gửi lại hóa đơn.'
          : 'Đơn chưa được cấp số: tra số hóa đơn theo mã giao dịch cũ rồi gửi cơ quan thuế (KHÔNG tạo hóa đơn mới).'
      }
      busy={run.isPending}
      error={error}
      submitLabel={compensate ? 'Tra & gắn số' : askManual ? 'Lưu số hóa đơn' : 'Tra số'}
      onSubmit={submit}
      onClose={onClose}
    >
      {askManual && <TextField label="Số hóa đơn Viettel" value={manual} onChange={setManual} placeholder="C26MPT12345" />}
    </ActionDialog>
  )
}

/** Nhập HĐ thay thế: kế toán đã lập hoá đơn thay thế trên portal Viettel → gắn số mới vào phiếu (có mật khẩu). */
export function ReplacementDialog({ item, onClose, onDone }: Props) {
  const [no, setNo] = useState('')
  const [pass, setPass] = useState('')
  const [error, setError] = useState('')
  const run = useEinvoiceAction(() => einvoiceThaoTac.replacement(ledgerOf(item), no.trim(), pass))

  async function submit() {
    if (!no.trim()) return setError('Chưa nhập số hóa đơn thay thế.')
    if (!pass) return setError('Chưa nhập mật khẩu.')
    setError('')
    try {
      const r = await run.mutateAsync(undefined)
      toast.success(r.message || 'Đã gắn hóa đơn thay thế.')
      onDone()
    } catch (e) {
      setError(msg(e, 'Không gắn được hóa đơn thay thế.'))
    }
  }

  return (
    <ActionDialog
      title={`Nhập HĐ thay thế — ${item.local_ledger_code || ''}`}
      description={`Kế toán đã lập hóa đơn thay thế trên Viettel — nhập số hóa đơn mới để gắn vào phiếu (đẩy VAT / data VAT dùng số mới).${item.invoice_no ? ` HĐ hiện tại: ${item.invoice_no}.` : ''}`}
      busy={run.isPending}
      error={error}
      submitLabel="Gắn hóa đơn thay thế"
      onSubmit={submit}
      onClose={onClose}
    >
      <TextField label="Số hóa đơn thay thế" value={no} onChange={setNo} placeholder="Lấy trên Viettel" />
      <TextField label="Mật khẩu xác nhận" type="password" value={pass} onChange={setPass} />
    </ActionDialog>
  )
}

/** Cập nhật ngày HĐ: chỉ đổi ngày hiển thị của hoá đơn (dùng khi HĐ thay thế lập sang ngày khác), KHÔNG đổi ngày tạo phiếu bán. */
export function InvoiceDateDialog({ item, onClose, onDone }: Props) {
  const [date, setDate] = useState('')
  const [pass, setPass] = useState('')
  const [error, setError] = useState('')
  const run = useEinvoiceAction(() => einvoiceThaoTac.invoiceDate(ledgerOf(item), date, pass))

  async function submit() {
    if (!date) return setError('Chưa nhập ngày hóa đơn.')
    if (!pass) return setError('Chưa nhập mật khẩu.')
    setError('')
    try {
      const r = await run.mutateAsync(undefined)
      toast.success(r.message || 'Đã cập nhật ngày hóa đơn.')
      onDone()
    } catch (e) {
      setError(msg(e, 'Không cập nhật được ngày hóa đơn.'))
    }
  }

  return (
    <ActionDialog
      title={`Cập nhật ngày HĐ — ${item.local_ledger_code || ''}`}
      description="Chỉ đổi ngày hiển thị của HĐ, KHÔNG đổi ngày tạo phiếu bán. Dùng khi HĐ thay thế lập sang ngày khác; đẩy lại VAT / DATA VAT sau đó để đồng bộ ngày."
      busy={run.isPending}
      error={error}
      submitLabel="Cập nhật ngày"
      onSubmit={submit}
      onClose={onClose}
    >
      <label className="grid gap-1 text-sm">
        <span className="text-muted-foreground">Ngày hóa đơn mới</span>
        <DateInput label="Ngày hóa đơn mới" className="w-full" value={date} onChange={setDate} />
      </label>
      <TextField label="Mật khẩu xác nhận" type="password" value={pass} onChange={setPass} />
    </ActionDialog>
  )
}

/** Nhật ký gửi Viettel / CQT của phiếu (nút "Kiểm tra tính năng" của trang cũ). */
export function CqtLogDialog({ item, onClose }: { item: EinvoiceStatusRow; onClose: () => void }) {
  const q = useEinvoiceLogs(ledgerOf(item))
  const [dev, setDev] = useState(true)
  const latest = (q.data?.latest_invoice ?? null) as Record<string, unknown> | null
  const logs = q.data?.logs ?? []
  const cell = (label: string, v: unknown, cls = '') => (
    <div className="rounded-md border bg-muted/40 px-3 py-2">
      <span className="text-muted-foreground">{label}:</span> <span className={cn('font-medium break-all', cls)}>{String(v ?? '') || '-'}</span>
    </div>
  )
  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent restoreFocus className="sm:max-w-2xl">
        <DialogHeader>
          <DialogTitle>Nhật ký gửi thuế · {item.local_ledger_code || '-'}</DialogTitle>
          <DialogDescription>Xem trạng thái &amp; lịch sử gửi hóa đơn của đơn hàng này.</DialogDescription>
        </DialogHeader>
        <div className="flex items-center justify-between gap-2">
          <p className="text-sm font-medium">Trạng thái gần nhất</p>
          <Button size="xs" variant="outline" onClick={() => void q.refetch()} disabled={q.isFetching}>
            <RefreshCw className={cn(q.isFetching && 'animate-spin')} /> Làm mới log
          </Button>
        </div>
        {q.error ? (
          <ErrorState title="Không thể tải log gửi thuế" error={q.error} onRetry={() => void q.refetch()} />
        ) : !q.data ? (
          <LoadingState>Đang tải log…</LoadingState>
        ) : (
          <>
            {latest ? (
              <div className="grid gap-2 text-sm sm:grid-cols-2">
                {cell('Trạng thái', stateLabel(latest.invoice_state), TONE_CLASS[stateTone(latest.invoice_state)])}
                {cell('Transaction', latest.issue_transaction_uuid)}
                {cell('Issue HTTP', latest.issue_http_code)}
                {cell('CQT HTTP', latest.cqt_http_code)}
              </div>
            ) : (
              <p className="text-xs text-muted-foreground">Chưa có log trước đó cho đơn này.</p>
            )}
            <Button size="sm" variant="ghost" className="justify-between" onClick={() => setDev((v) => !v)} aria-expanded={dev}>
              Nhật ký kỹ thuật (dev) <span>{dev ? 'Ẩn' : 'Hiện'}</span>
            </Button>
            {dev && (
              <ul className="max-h-72 space-y-2 overflow-y-auto">
                {logs.length === 0 && <li className="text-xs text-muted-foreground">Chưa có bản ghi log.</li>}
                {logs.map((l, n) => (
                  <li key={String(l.local_viettel_invoice_log_id ?? n)} className="rounded-md border p-3 text-sm">
                    <div className="flex items-center justify-between gap-2 text-xs text-muted-foreground">
                      <span>{l.created_at || '-'}</span>
                      <span className={l.error_message ? 'text-destructive' : 'text-success'}>{l.error_message ? 'Lỗi' : 'OK'}</span>
                    </div>
                    <div>
                      <b>{l.step_name || l.action_name || 'step'}</b> · HTTP <b>{String(l.http_code ?? '') || '-'}</b>
                    </div>
                    {l.endpoint && <div className="text-xs break-all text-muted-foreground">{l.endpoint}</div>}
                    {l.error_message && <div className="text-xs text-destructive">{l.error_message}</div>}
                    {l.response_payload && (
                      <pre className="mt-1 max-h-40 overflow-auto rounded border bg-muted/40 p-2 text-xs break-all whitespace-pre-wrap">{l.response_payload}</pre>
                    )}
                  </li>
                ))}
              </ul>
            )}
          </>
        )}
        <DialogFooter>
          <Button size="sm" variant="ghost" onClick={onClose}>
            Đóng
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
