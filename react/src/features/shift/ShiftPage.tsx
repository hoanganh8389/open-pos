import { useSubmitGuard } from '@/shared/ui/useSubmitGuard'
import { useState } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { Loader2, Printer } from 'lucide-react'
import { toast } from 'sonner'
import { formatVnd, uuidv7 } from '@tgs/pos-core'
import { ApiError, request } from '@/api/client'
import { useBootstrap } from '@/application/useBootstrap'
import { useCurrentShift } from '@/api/hooks/backoffice'
import type { ShiftCloseDraft, ShiftReport, ShiftSummary, ShiftWarning } from '@/api/types'
import { ORDERS_ARE_FAKE } from '@/app/env'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { TableBody, TableCell, TableFooter, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { NumberCell } from '@/shared/ui/NumberCell'
import { ExportButton } from '@/shared/ui/actions'
import { DataTable, PageShell, Stat } from '@/shared/ui/page'
import { ErrorState, LoadingState } from '@/shared/ui/states'
import { shortTime } from '@/shared/ui/time'
import { printReceipt } from '@/features/receipt/printReceipt'
import { useCart } from '@/features/cart/store'
import { fallbackCloseNote, pendingFallback, useFallback } from '@/application/fallbackStore'
import { DENOMS, cashCountOf, denomLabel, shiftCloseError } from './cashCount'
import { buildShiftReceipt, type ShiftCounted } from './shiftReceipt'
import { exportShiftStock } from './stockExport'

// Chốt ca (POS cũ: menu tài khoản → Chốt ca, shift_close_forced): xem số liệu ca, đếm két, chốt; còn việc dở (đơn
// chờ QR, hoá đơn chưa gửi thuế…) thì chặn, muốn chốt vẫn được nhưng phải ghi lý do. Chốt xong in phiếu chốt ca,
// mở ca mới với tiền đầu ca.

// [2026-12-23 10:58 PM Võ Hoàng] NGHIEM-THU — chốt 23/12 mục 6: nội dung mở ca / chốt ca tách khỏi khung trang để dùng trong
// hộp thoại trên màn bán (ShiftDialog); route /shift và tab cũ vẫn trỏ về cùng nội dung (PageShell) để không gãy. (đóng góp)
export default function ShiftPage() {
  return (
    <PageShell title="Chốt ca">
      <ShiftPanel />
    </PageShell>
  )
}

export type ShiftPanelProps = {
  /** Mở ca xong (hộp thoại đóng lại để bán luôn). */
  onOpened?: () => void
  /** true = vừa chốt ca, đang xem kết quả / in phiếu; false = bấm Mở ca mới. */
  onReport?: (showing: boolean) => void
}

/** Chưa mở ca → form Mở ca; có ca → số liệu + đếm két + Chốt ca; chốt xong → kết quả, in phiếu, Mở ca mới. */
export function ShiftPanel({ onOpened, onReport }: ShiftPanelProps) {
  const shift = useCurrentShift()
  const [closed, setClosed] = useState<{ report: ShiftReport; counted: ShiftCounted } | null>(null)
  return (
    <>
      {/* Làm mới hỏng khi đã có số ca: vẫn cho xem / chốt trên số cũ nhưng báo rõ số có thể chưa mới (tiền két dự kiến). */}
      {!closed && shift.data !== undefined && !!shift.error && (
        <ErrorState title="Không làm mới được thông tin ca — số đang hiện có thể chưa mới" error={shift.error} onRetry={() => void shift.refetch()} />
      )}
      {closed ? (
        <ReportView report={closed.report} counted={closed.counted} onDone={() => {
          setClosed(null)
          onReport?.(false)
        }} />
      ) : shift.isPending ? (
        <LoadingState>Đang tải ca…</LoadingState>
      ) : shift.data === undefined ? (
        <ErrorState title="Không tải được thông tin ca" error={shift.error} onRetry={() => void shift.refetch()} />
      ) : shift.data ? (
        <CloseForm key={shift.data.id} s={shift.data} onClosed={(report, counted) => {
          setClosed({ report, counted })
          onReport?.(true)
        }} />
      ) : (
        <OpenForm {...(onOpened ? { onOpened } : {})} />
      )}
    </>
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

// [2026-12-23 10:58 PM Võ Hoàng] NGHIEM-THU — chốt 23/12 mục 6 (6c-A): đếm két theo mệnh giá, bắt buộc — tổng tự tính thành
// "Tiền mặt đếm được" (không gõ tay tổng), gửi kèm cashCount (dòng có số tờ) + cashOther khi chốt. (đóng góp)
function CashCountTable({ qty, other, onQty, onOther, total }: {
  qty: Partial<Record<number, number>>
  other: number | undefined
  onQty: (denom: number, v: number | undefined) => void
  onOther: (v: number | undefined) => void
  total: number
}) {
  return (
    <DataTable className="max-h-none">
      <TableHeader>
        <TableRow>
          <TableHead>Mệnh giá</TableHead>
          <TableHead className="w-28 text-right">Số tờ</TableHead>
          <TableHead className="text-right">Thành tiền</TableHead>
        </TableRow>
      </TableHeader>
      <TableBody>
        {DENOMS.map((d) => (
          <TableRow key={d}>
            <TableCell>{denomLabel(d)}</TableCell>
            <TableCell className="py-0.5">
              <NumberCell aria-label={`Số tờ ${denomLabel(d)}`} className="w-24 text-right" value={qty[d]} onCommit={(v) => onQty(d, v)} />
            </TableCell>
            <TableCell className="text-right tabular-nums">{qty[d] ? formatVnd(d * qty[d]) : ''}</TableCell>
          </TableRow>
        ))}
        <TableRow>
          <TableCell>Tiền lẻ khác</TableCell>
          <TableCell colSpan={2} className="py-0.5 text-right">
            <NumberCell aria-label="Tiền lẻ khác" format="money" className="ml-auto w-36 text-right" value={other} onCommit={onOther} />
          </TableCell>
        </TableRow>
      </TableBody>
      <TableFooter>
        <TableRow>
          <TableCell colSpan={2} className="font-medium">Tiền mặt đếm được</TableCell>
          <TableCell className="text-right font-semibold tabular-nums" data-testid="shift-counted">{formatVnd(total)}</TableCell>
        </TableRow>
      </TableFooter>
    </DataTable>
  )
}

/** Việc chuyển ca sau (vàng, không chặn): cảnh báo máy chủ + hoá đơn đang giữ trên máy bán. */
function useShiftWarnings(s: ShiftSummary): ShiftWarning[] {
  const held = useCart((x) => x.tabs.filter((t) => t.lines.length > 0).length)
  return [
    ...(s.warnings ?? []),
    ...(held > 0 ? [{ kind: 'held_tabs_local', count: held, message: `Còn ${held} hoá đơn đang giữ trên máy này (chưa thanh toán)` }] : []),
  ]
}

function WarningList({ warnings }: { warnings: ShiftWarning[] }) {
  if (!warnings.length) return null
  return (
    <div className="rounded-lg border border-warning/50 bg-warning/10 p-3 text-sm" data-testid="shift-warnings">
      <p className="font-medium">Việc chuyển ca sau (không chặn chốt ca):</p>
      <ul className="list-disc pl-5">
        {warnings.map((w) => (
          <li key={w.kind}>{w.message}</li>
        ))}
      </ul>
    </div>
  )
}

function CloseForm({ s, onClosed }: { s: ShiftSummary; onClosed: (r: ShiftReport, counted: ShiftCounted) => void }) {
  const [qty, setQty] = useState<Partial<Record<number, number>>>({})
  const [other, setOther] = useState<number | undefined>()
  const [note, setNote] = useState('')
  const warnings = useShiftWarnings(s)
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
  const count = cashCountOf(qty, other)
  const diff = count.filled ? count.total - s.expectedCash : undefined

  async function sendPending() {
    const r = await useFallback.getState().replay()
    if (r.sent) toast.success(`Đã gửi ${r.sent} đơn mất mạng về kế toán${r.left ? `, còn ${r.left}` : ''}.`)
    else if (r.left) toast.error(useFallback.getState().authExpired ? 'Phiên đăng nhập hết hạn — tải lại trang (F5) rồi gửi lại.' : 'Chưa gửi được, kế toán vẫn chưa phản hồi.')
    // Đơn vừa gửi vào ca đang mở (máy chủ xếp theo giờ nhận) → tải lại số liệu ca.
    if (r.sent) await refresh()
  }

  async function close() {
    if (!count.filled) return void toast.error('Đếm tiền trong két theo mệnh giá (két trống thì ghi 0 ở Tiền lẻ khác).')
    if (mustReason && !note.trim()) return void toast.error(force ? 'Còn việc dở trong ca: ghi lý do vẫn chốt.' : 'Còn đơn mất mạng chưa gửi: gửi bù trước, hoặc ghi lý do vẫn chốt.')
    try {
      const text = pending.count ? fallbackCloseNote(pending, note, formatVnd) : note.trim()
      const body: ShiftCloseDraft = {
        shiftId: s.id, countedCash: count.total, cashCount: count.cashCount, cashOther: count.cashOther,
        ...(force ? { force: true } : {}), ...(text ? { note: text } : {}),
      }
      const { data } = await request<ShiftReport>('/pos/shifts/close', { method: 'POST', body, idempotencyKey: key })
      await refresh()
      onClosed(data, { cashCount: count.cashCount, cashOther: count.cashOther, warnings })
    } catch (e) {
      toast.error(shiftCloseError(e))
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
      <WarningList warnings={warnings} />
      <div className="grid gap-3 md:grid-cols-[minmax(0,22rem)_1fr]">
        <CashCountTable qty={qty} other={other} total={count.total} onOther={setOther}
          onQty={(d, v) => setQty((cur) => ({ ...cur, [d]: v }))} />
        <div className="flex flex-col gap-3 rounded-lg border bg-card p-3">
          {/* Két phải có ở dãy số liệu bên trên, tổng đếm ở chân bảng mệnh giá; ở đây chỉ báo khớp / thiếu / thừa. */}
          <p className={`text-base font-semibold ${diff === undefined ? 'text-muted-foreground' : diff < 0 ? 'text-destructive' : diff > 0 ? 'text-warning' : 'text-success'}`}>
            {diff === undefined ? 'Chưa đếm két' : diff === 0 ? 'Khớp két' : diff < 0 ? `Thiếu ${formatVnd(-diff)}` : `Thừa ${formatVnd(diff)}`}
          </p>
          <label className="text-sm">
            {mustReason ? 'Lý do vẫn chốt (bắt buộc)' : 'Ghi chú'}
            <Input aria-label="Ghi chú chốt ca" className="mt-1" value={note} onChange={(e) => setNote(e.target.value)} />
          </label>
          <div className="mt-auto flex flex-wrap gap-2">
            <Button variant={mustReason ? 'destructive' : 'default'} disabled={busy} onClick={() => void submit(async () => { await close() })}>
              {busy && <Loader2 className="animate-spin" />} {mustReason ? 'Vẫn chốt ca' : 'Chốt ca'}
            </Button>
            <StockExportButton by={s.cashier} />
          </div>
        </div>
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

function ReportView({ report, counted, onDone }: { report: ShiftReport; counted: ShiftCounted; onDone: () => void }) {
  const boot = useBootstrap()
  const print = () => boot.data && void printReceipt(buildShiftReceipt(report, { store: { name: boot.data.branch.name }, test: ORDERS_ARE_FAKE, counted }))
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

function OpenForm({ onOpened }: { onOpened?: () => void }) {
  const [cash, setCash] = useState<number | undefined>(0)
  const [key] = useState(uuidv7)
  const { busy, run: submit } = useSubmitGuard()
  const refresh = useRefreshAfterShift()
  async function open() {
    try {
      await request('/pos/shifts/open', { method: 'POST', body: { openingCash: cash ?? 0 }, idempotencyKey: key })
      await refresh()
      toast.success('Đã mở ca mới.')
      onOpened?.()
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
