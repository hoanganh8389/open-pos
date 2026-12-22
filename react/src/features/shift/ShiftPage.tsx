import { useSubmitGuard } from '@/shared/ui/useSubmitGuard'
import { useState } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { Loader2, Printer } from 'lucide-react'
import { toast } from 'sonner'
import { formatVnd, uuidv7 } from '@tgs/pos-core'
import { ApiError, request } from '@/api/client'
import { useBootstrap } from '@/application/useBootstrap'
import { useCurrentShift } from '@/api/hooks/backoffice'
import type { ShiftReport, ShiftSummary } from '@/api/types'
import { ORDERS_ARE_FAKE } from '@/app/env'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { NumberCell } from '@/shared/ui/NumberCell'
import { ExportButton } from '@/shared/ui/actions'
import { PageShell, Stat } from '@/shared/ui/page'
import { ErrorState, LoadingState } from '@/shared/ui/states'
import { shortTime } from '@/shared/ui/time'
import { printReceipt } from '@/features/receipt/printReceipt'
import { fallbackCloseNote, pendingFallback, useFallback } from '@/application/fallbackStore'
import { buildShiftReceipt } from './shiftReceipt'
import { exportShiftStock } from './stockExport'

// Chốt ca (POS cũ: menu tài khoản → Chốt ca, shift_close_forced): xem số liệu ca, đếm két, chốt; còn việc dở (đơn
// chờ QR, hoá đơn chưa gửi thuế…) thì chặn, muốn chốt vẫn được nhưng phải ghi lý do. Chốt xong in phiếu chốt ca,
// mở ca mới với tiền đầu ca.

export default function ShiftPage() {
  const shift = useCurrentShift()
  const [report, setReport] = useState<ShiftReport | null>(null)
  return (
    <PageShell title="Chốt ca">
      {/* Làm mới hỏng khi đã có số ca: vẫn cho xem / chốt trên số cũ nhưng báo rõ số có thể chưa mới (tiền két dự kiến). */}
      {!report && shift.data !== undefined && !!shift.error && (
        <ErrorState title="Không làm mới được thông tin ca — số đang hiện có thể chưa mới" error={shift.error} onRetry={() => void shift.refetch()} />
      )}
      {report ? (
        <ReportView report={report} onDone={() => setReport(null)} />
      ) : shift.isPending ? (
        <LoadingState>Đang tải ca…</LoadingState>
      ) : shift.data === undefined ? (
        <ErrorState title="Không tải được thông tin ca" error={shift.error} onRetry={() => void shift.refetch()} />
      ) : shift.data ? (
        <CloseForm key={shift.data.id} s={shift.data} onClosed={setReport} />
      ) : (
        <OpenForm />
      )}
    </PageShell>
  )
}

function useRefreshAfterShift() {
  const queryClient = useQueryClient()
  // Thông tin ca của màn bán (bootstrap) tải lại NGAY, kể cả khi màn bán chưa mở: sang màn bán bấm F7 liền thì đã
  // thấy ca mới (chỉ đánh dấu cũ thì màn bán còn đọc bản "chưa mở ca" tới khi tải xong).
  return async () => {
    for (const key of [['shift'], ['dashboard']]) void queryClient.invalidateQueries({ queryKey: key })
    await queryClient.refetchQueries({ queryKey: ['bootstrap'], type: 'active' })
  }
}

/** NT-BH-123: tiền mặt vào két − ra khỏi két bằng phiếu chuyển tiền trong ca (0 khi kế toán chưa trả số này). */
const transferNet = (s: Pick<ShiftSummary, 'cashTransferIn' | 'cashTransferOut'>) => (s.cashTransferIn ?? 0) - (s.cashTransferOut ?? 0)

function Summary({ s }: { s: ShiftSummary }) {
  return (
    <>
      <p className="text-sm text-muted-foreground">
        Ca mở lúc {shortTime(s.openedAt)} · {s.cashier}
      </p>
      <div className="grid gap-3 sm:grid-cols-3 lg:grid-cols-6">
        <Stat label="Số đơn" value={s.orderCount} money={false} />
        <Stat label="Doanh thu" value={s.total} />
        <Stat label="Tiền đầu ca" value={s.openingCash} />
        <Stat label="Tiền mặt bán" value={s.cashSales} />
        <Stat label={`Tiền mặt hoàn (${s.returnCount} phiếu)`} value={s.cashRefunds} />
        {/* [2026-12-10 Võ Hoàng] NT-BH-108: bán ghi nợ / thu nợ trong ca (thu nợ tiền mặt đã cộng vào két phải có) */}
        {(s.debtSales ?? 0) > 0 && <Stat label={`Ghi nợ (${s.debtOrderCount ?? 0} đơn)`} value={s.debtSales ?? 0} />}
        {(s.cashDebtCollected ?? 0) > 0 && <Stat label="Thu nợ tiền mặt" value={s.cashDebtCollected ?? 0} />}
        {/* [2026-12-11 06:30 PM Võ Hoàng] NGHIEM-THU — NT-BH-111: tiền ship thu hộ trong ca — dòng riêng, không vào doanh thu (đã tính vào két theo hình thức) (đóng góp) */}
        {(s.shipCollected ?? 0) > 0 && <Stat label="Tiền ship thu hộ" value={s.shipCollected ?? 0} />}
        {/* NT-BH-123: phiếu chuyển tiền lập trong ca (nộp ngân hàng / chuyển chi nhánh) — âm = tiền mặt đã mang ra khỏi két, đã trừ ở Két phải có */}
        {transferNet(s) !== 0 && <Stat label={`Chuyển tiền (${s.cashTransfers?.length ?? 0} phiếu)`} value={transferNet(s)} />}
        <Stat label="Két phải có" value={s.expectedCash} />
      </div>
      {(s.debtCollected?.length ?? 0) > 0 && (
        <ul className="rounded-lg border bg-card p-3 text-sm">
          <li className="font-medium">Thu nợ trong ca</li>
          {s.debtCollected!.map((m) => (
            <li key={m.method} className="flex justify-between">
              <span>{m.name}</span>
              <span>{formatVnd(m.amount)}</span>
            </li>
          ))}
        </ul>
      )}
      <ul className="rounded-lg border bg-card p-3 text-sm">
        {s.byPayment.map((m) => (
          <li key={m.method} className="flex justify-between">
            <span>{m.name}</span>
            <span>{formatVnd(m.amount)}</span>
          </li>
        ))}
        {!s.byPayment.length && <li className="text-muted-foreground">Chưa có đơn trong ca.</li>}
      </ul>
    </>
  )
}

function CloseForm({ s, onClosed }: { s: ShiftSummary; onClosed: (r: ShiftReport) => void }) {
  const [counted, setCounted] = useState<number | undefined>()
  const [note, setNote] = useState('')
  const [key] = useState(uuidv7)
  const { busy, run: submit } = useSubmitGuard()
  const refresh = useRefreshAfterShift()
  const force = s.blockers.length > 0
  // [2026-12-09 11:43 PM Võ Hoàng] NGHIEM-THU — NT-BH-112 (W-11): máy còn đơn bán lúc mất mạng chưa gửi về kế toán → chặn như
  // việc dở: hiện số đơn + tổng tiền, bắt gửi bù trước; vẫn chốt thì phải ghi lý do (ghép vào ghi chú ca). (đóng góp)
  const queue = useFallback((x) => x.queue)
  const replaying = useFallback((x) => x.replaying)
  const authExpired = useFallback((x) => x.authExpired)
  const pending = pendingFallback(queue)
  const mustReason = force || pending.count > 0
  const diff = counted === undefined ? undefined : counted - s.expectedCash

  async function sendPending() {
    const r = await useFallback.getState().replay()
    if (r.sent) toast.success(`Đã gửi ${r.sent} đơn mất mạng về kế toán${r.left ? `, còn ${r.left}` : ''}.`)
    else if (r.left) toast.error(useFallback.getState().authExpired ? 'Phiên đăng nhập hết hạn — tải lại trang (F5) rồi gửi lại.' : 'Chưa gửi được, kế toán vẫn chưa phản hồi.')
    // Đơn vừa gửi vào ca đang mở (máy chủ xếp theo giờ nhận) → tải lại số liệu ca.
    if (r.sent) await refresh()
  }

  async function close() {
    if (counted === undefined) return void toast.error('Nhập số tiền mặt đếm được trong két.')
    if (mustReason && !note.trim()) return void toast.error(force ? 'Còn việc dở trong ca: ghi lý do vẫn chốt.' : 'Còn đơn mất mạng chưa gửi: gửi bù trước, hoặc ghi lý do vẫn chốt.')
    try {
      const text = pending.count ? fallbackCloseNote(pending, note, formatVnd) : note.trim()
      const body = { shiftId: s.id, countedCash: counted, ...(force ? { force: true } : {}), ...(text ? { note: text } : {}) }
      const { data } = await request<ShiftReport>('/pos/shifts/close', { method: 'POST', body, idempotencyKey: key })
      await refresh()
      onClosed(data)
    } catch (e) {
      toast.error(e instanceof ApiError ? e.message : 'Không chốt được ca, thử lại.')
    }
  }

  return (
    <>
      <Summary s={s} />
      {force && (
        <div role="alert" className="rounded-lg border border-destructive bg-destructive/10 p-3 text-sm">
          <p className="font-medium">Còn {s.blockers.length} việc chưa xong trong ca:</p>
          <ul className="list-disc pl-5">
            {s.blockers.map((b) => (
              <li key={b.kind + b.ref}>{b.message}</li>
            ))}
          </ul>
          <p>Nên xử lý xong rồi mới chốt. Vẫn chốt thì ghi lý do bên dưới.</p>
        </div>
      )}
      {pending.count > 0 && (
        <div role="alert" className="flex flex-wrap items-center gap-2 rounded-lg border border-destructive bg-destructive/10 p-3 text-sm" data-testid="shift-fallback-pending">
          <p className="w-full font-medium">
            Còn {pending.count} đơn bán lúc mất mạng chưa gửi về kế toán (tổng {formatVnd(pending.total)}).
          </p>
          <p className="w-full">
            Ca này chưa tính các đơn đó — chốt bây giờ thì két dư đúng số tiền mặt của chúng, đơn sẽ vào ca sau. Gửi bù trước
            rồi mới chốt; vẫn chốt thì ghi lý do bên dưới. Không xoá dữ liệu trình duyệt, không đổi máy cho tới khi gửi xong.
            {authExpired && ' Phiên đăng nhập hết hạn — tải lại trang (F5) rồi gửi lại.'}
          </p>
          <Button size="sm" variant="outline" disabled={replaying} onClick={() => void sendPending()}>
            {replaying ? 'Đang gửi…' : 'Gửi bù ngay'}
          </Button>
        </div>
      )}
      <div className="flex flex-wrap items-end gap-3 rounded-lg border bg-card p-3">
        <label className="text-sm">
          Tiền mặt đếm được
          <NumberCell aria-label="Tiền mặt đếm được" format="money" className="mt-1 w-40" value={counted} onCommit={setCounted} />
        </label>
        {diff !== undefined && (
          <span className={diff < 0 ? 'text-destructive' : diff > 0 ? 'text-warning' : 'text-success'}>
            {diff === 0 ? 'Khớp két' : diff < 0 ? `Thiếu ${formatVnd(-diff)}` : `Thừa ${formatVnd(diff)}`}
          </span>
        )}
        <label className="min-w-64 flex-1 text-sm">
          {mustReason ? 'Lý do vẫn chốt (bắt buộc)' : 'Ghi chú'}
          <Input aria-label="Ghi chú chốt ca" className="mt-1" value={note} onChange={(e) => setNote(e.target.value)} />
        </label>
        <Button variant={mustReason ? 'destructive' : 'default'} disabled={busy} onClick={() => void submit(async () => { await close() })}>
          {busy && <Loader2 className="animate-spin" />} {mustReason ? 'Vẫn chốt ca' : 'Chốt ca'}
        </Button>
        <StockExportButton by={s.cashier} />
      </div>
    </>
  )
}

/** NT-BH-011: Excel tồn kho cửa hàng — bấm lúc chốt ca (trước hoặc sau khi chốt). */
function StockExportButton({ by }: { by: string }) {
  const { busy, run: submit } = useSubmitGuard()
  async function run() {
    try {
      const n = await exportShiftStock(by)
      toast.success(n ? `Đã xuất tồn kho ${n} mặt hàng.` : 'Cửa hàng không còn mặt hàng nào tồn.')
    } catch (e) {
      toast.error(e instanceof ApiError ? e.message : 'Không xuất được tồn kho, thử lại.')
    }
  }
  return (
    <ExportButton size="default" busy={busy} onClick={() => void submit(run)}>
      Xuất tồn kho cuối ca
    </ExportButton>
  )
}

function ReportView({ report, onDone }: { report: ShiftReport; onDone: () => void }) {
  const boot = useBootstrap()
  const print = () => boot.data && void printReceipt(buildShiftReceipt(report, { store: { name: boot.data.branch.name }, test: ORDERS_ARE_FAKE }))
  return (
    <>
      <div role="status" className="rounded-lg border bg-card p-3">
        Đã chốt ca lúc {shortTime(report.closedAt)}.{' '}
        <strong>
          {report.difference === 0
            ? 'Két khớp.'
            : report.difference < 0
              ? `Két thiếu ${formatVnd(-report.difference)}.`
              : `Két thừa ${formatVnd(report.difference)}.`}
        </strong>
        {report.forced ? ` Chốt khi còn việc dở: ${report.note}` : report.note ? ` Ghi chú: ${report.note}` : ''}
      </div>
      <Summary s={report} />
      <div className="flex gap-2">
        <Button variant="outline" onClick={print}>
          <Printer /> In phiếu chốt ca
        </Button>
        <StockExportButton by={report.cashier} />
        <Button onClick={onDone}>Mở ca mới</Button>
      </div>
    </>
  )
}

function OpenForm() {
  const [cash, setCash] = useState<number | undefined>(0)
  const [key] = useState(uuidv7)
  const { busy, run: submit } = useSubmitGuard()
  const refresh = useRefreshAfterShift()
  async function open() {
    try {
      await request('/pos/shifts/open', { method: 'POST', body: { openingCash: cash ?? 0 }, idempotencyKey: key })
      await refresh()
      toast.success('Đã mở ca mới.')
    } catch (e) {
      toast.error(e instanceof ApiError ? e.message : 'Không mở được ca, thử lại.')
    }
  }
  return (
    <div className="flex flex-wrap items-end gap-3 rounded-lg border bg-card p-3">
      <p className="w-full text-sm">Chưa có ca đang mở. Đếm tiền đầu ca trong két rồi mở ca để bán.</p>
      <label className="text-sm">
        Tiền đầu ca
        <NumberCell aria-label="Tiền đầu ca" format="money" className="mt-1 w-40" value={cash} onCommit={setCash} />
      </label>
      <Button disabled={busy} onClick={() => void submit(open)}>
        Mở ca
      </Button>
    </div>
  )
}
