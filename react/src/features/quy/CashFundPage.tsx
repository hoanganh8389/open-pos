// [2026-11-25 Võ Hoàng] Màn "Quản lý quỹ két" thay trang pos-cash-fund (sổ quỹ tiền mặt của shop) (đóng góp)
import { useState, type ReactNode } from 'react'
import { ExternalLink, Loader2, Lock, Plus, Settings, Trash2 } from 'lucide-react'
import { toast } from 'sonner'
import { ApiError } from '@/api/client'
import { useAddCashFundEntry, useCashFund, useDeleteCashFundEntry, useSaveCashFundSettings } from '@/api/hooks/wpQuy'
import {
  AlertDialog,
  AlertDialogAction,
  AlertDialogCancel,
  AlertDialogContent,
  AlertDialogDescription,
  AlertDialogFooter,
  AlertDialogHeader,
  AlertDialogTitle,
} from '@/components/ui/alert-dialog'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { Textarea } from '@/components/ui/textarea'
import { cn } from '@/lib/utils'
import { downloadXlsx, fileStamp } from '@/shared/excel'
import { RefreshButton } from '@/shared/ui/actions'
import { ExcelExportButton } from '@/shared/ui/ExcelExportButton'
import { DataTable, DateRange, EmptyRow, PageShell, Section, Stat } from '@/shared/ui/page'
import { useSubmitGuard } from '@/shared/ui/useSubmitGuard'
import { useDirtyGuard } from '@/shared/overlay/useDirtyGuard'
import { PageState } from '@/shared/ui/states'
import type { CashFundEntry, CashFundState, FundRange } from './api'
import { quyReady } from './ketoanQuy'
import { openQuyScreen } from './nav'
import { AMOUNT_PRESETS, entryHint, entryProblem, fixRange, fmtMoney, formatAmountInput, fundSheetRows, isOut, parseAmount, quickRange, vnDate } from './quy'
import { DateInput } from '@/shared/ui/date'

// Như trang cũ (templates/front/pos-cash-fund.php): một con số lớn "tiền mặt đang giữ trong két" + tình trạng quỹ; bốn ô số của kỳ;
// sổ theo ngày (đầu ngày → phát sinh → cuối ngày); lịch sử khoản ghi tay (xoá được) và phiếu chuyển quỹ đi ngân hàng (tự động, chỉ xem);
// ghi sổ, cài đặt, xuất Excel. Đổi ngày là tự lấy lại số liệu (không có nút Xem); tự làm mới mỗi phút. Sổ quỹ đang tắt thì khoá màn.
// Mọi số liệu và mọi lần ghi đi qua REST tgs-pos/v1/cash-fund — đúng lõi TGS_POS_Cash_Fund_Service của AJAX cũ.

const BOOK_COLS = 8

export default function CashFundPage() {
  const write = useSubmitGuard()
  // Khoảng rỗng = để máy chủ chọn (30 ngày tới hôm nay) như lần mở trang cũ; ô ngày hiện khoảng máy chủ trả về.
  const [range, setRange] = useState<FundRange>({ from: '', to: '' })
  const q = useCashFund(range)
  const s = q.data
  const shown: FundRange = s ? { from: s.from, to: s.to } : range
  const [entryOpen, setEntryOpen] = useState(false)
  const [settingsOpen, setSettingsOpen] = useState(false)

  if (q.error instanceof ApiError && q.error.code === 'cash_fund_disabled') return <FundDisabled />

  function changeRange(from: string, to: string) {
    setRange(fixRange(from, to))
  }

  // Xuất Excel qua ExcelExportButton: khoá bấm lặp trong lúc tạo tệp, báo khi không có dòng, báo lỗi chung khi hỏng.
  async function exportExcel() {
    if (!s) return
    await downloadXlsx(
      `so-quy-${s.from.replace(/-/g, '')}-${s.to.replace(/-/g, '')}-${fileStamp()}.xlsx`,
      'Sổ quỹ',
      fundSheetRows(s, s.shop_name ?? ''),
      [14, 16, 18, 16, 16, 18, 16, 16],
    )
  }

  return (
    <PageShell
      title="Quản lý quỹ két"
      note={
        <>
          Sổ tiền mặt của {s?.shop_name || 'cửa hàng'} — không quản tiền chuyển khoản.{' '}
          {quyReady() ? (
            <>Số liệu lấy từ sổ cái kế toán (TK 111 của cửa hàng); thu / chi tiền mặt khác lập phiếu ở kế toán.</>
          ) : (
            <>Mở sổ từ <strong>{s ? vnDate(s.open_date) : '—'}</strong>.</>
          )}
        </>
      }
      actions={
        <>
          <RefreshButton fetching={q.isFetching} onClick={() => void q.refetch()} />
          {/* [2026-11-28 Võ Hoàng] NT-BH-054: nối kế toán thì sổ quỹ chỉ xem (thu / chi khác lập phiếu ở kế toán) — ẩn Ghi sổ / Cài đặt / Xoá (đóng góp) */}
          {!quyReady() && (
            <Button size="sm" onClick={() => setEntryOpen(true)} disabled={!s}>
              <Plus /> Ghi sổ quỹ
            </Button>
          )}
          <ExcelExportButton hasRows={!!s} emptyMessage="Chưa có số liệu sổ quỹ để xuất." download={exportExcel} />
          {!quyReady() && (
            <Button size="sm" variant="outline" onClick={() => setSettingsOpen(true)} disabled={!s}>
              <Settings /> Cài đặt
            </Button>
          )}
        </>
      }
      filters={
        <>
          <DateRange from={shown.from} to={shown.to} onChange={changeRange} />
          {(['today', '7', '30'] as const).map((k) => (
            <Button key={k} size="sm" variant="outline" disabled={!s} onClick={() => s && setRange(quickRange(k, s.today))}>
              {k === 'today' ? 'Hôm nay' : `${k} ngày`}
            </Button>
          ))}
          {q.isFetching && (
            <span role="status" className="flex items-center gap-1 text-xs text-muted-foreground">
              <Loader2 className="size-3.5 animate-spin" /> Đang lấy dữ liệu…
            </span>
          )}
        </>
      }
    >
      <PageState ready={!!s} error={q.error} errorTitle="Không tải được sổ quỹ" onRetry={() => void q.refetch()} loadingText="Đang tải sổ quỹ…">
        {s && (
          <div className={cn('flex flex-col gap-3', q.isFetching && q.isPlaceholderData && 'opacity-60')}>
            <FundHero s={s} />
            <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
              <Stat label="Công ty cấp quỹ" value={s.summary.company_float} hint="Trong kỳ đang xem" />
              <Stat label="Tiền mặt bán được" value={s.summary.cash_sale_range} tone="good" hint="Cộng tự động từ phiếu thu" />
              <Stat label="Đã nộp ngân hàng" value={s.summary.deposit_range} hint="Gồm cả phiếu chuyển quỹ" />
              <Stat label="Hoàn tiền khách" value={s.summary.refund_range} tone="bad" hint="Phiếu chi của phiếu hoàn" />
            </div>
            <BookSection s={s} />
            <div className="grid grid-cols-1 gap-3 lg:grid-cols-2">
              <EntriesSection s={s} range={range} shown={shown} write={write} />
              <VouchersSection s={s} />
            </div>
          </div>
        )}
      </PageState>
      {s && <EntryDialog key={entryOpen ? 'open' : 'closed'} open={entryOpen} onOpenChange={setEntryOpen} s={s} range={range} shown={shown} write={write} />}
      {s && <SettingsDialog key={settingsOpen ? 'open' : 'closed'} open={settingsOpen} onOpenChange={setSettingsOpen} s={s} range={range} shown={shown} write={write} />}
    </PageShell>
  )
}

/** Sổ quỹ đang tắt (tgs_pos_cash_fund_enabled): như cửa chặn của trang cũ — số liệu vẫn còn, bật lại là xem tiếp. */
function FundDisabled() {
  return (
    <PageShell title="Quản lý quỹ két">
      <div className="mx-auto mt-10 flex max-w-xl flex-col items-center gap-3 rounded-lg border bg-card p-6 text-center">
        <Lock className="size-8 text-muted-foreground" />
        <h2 className="text-base font-semibold">Tính năng quản lý quỹ đang tạm tắt</h2>
        <p className="text-sm text-muted-foreground">
          Phiên bản này chưa dùng đến sổ quỹ. Số liệu cũ <strong>vẫn còn nguyên</strong>, bật lại lúc nào cũng xem tiếp được.
        </p>
        <p className="text-sm text-muted-foreground">
          Nghiệp vụ nộp tiền cuối ngày vẫn dùng menu <strong>Chuyển quỹ</strong>.
        </p>
        <Button onClick={() => openQuyScreen('Phiếu chuyển tiền', 'money-transfer')}>Sang Chuyển quỹ</Button>
      </div>
    </PageShell>
  )
}

function FundHero({ s }: { s: CashFundState }) {
  const tone = s.status.tone
  return (
    <div className="flex flex-wrap items-end justify-between gap-4 rounded-lg bg-primary p-4 text-primary-foreground">
      <div className="min-w-0">
        <p className="text-xs font-semibold tracking-wider uppercase opacity-80">Tiền mặt đang giữ trong két</p>
        <p className="text-4xl font-extrabold tabular-nums" data-testid="quy-balance">
          {fmtMoney(s.balance)}đ
        </p>
        <Badge
          className={cn(
            'mt-2',
            tone === 'good' && 'bg-primary-foreground/20 text-primary-foreground',
            tone === 'warning' && 'bg-warning text-warning-foreground',
            tone === 'danger' && 'bg-destructive text-white',
          )}
        >
          {s.status.label}
        </Badge>
        {s.status.note && <p className="mt-2 max-w-xl text-xs opacity-80">{s.status.note}</p>}
      </div>
      <div className="text-right">
        <p className="text-xs opacity-80">Tiền mặt bán được hôm nay</p>
        <p className="text-2xl font-extrabold tabular-nums">{fmtMoney(s.summary.cash_sale_today)}đ</p>
        <p className="text-xs opacity-70">Tự cập nhật theo từng đơn bán</p>
        <Button size="sm" variant="secondary" className="mt-2" onClick={() => openQuyScreen('Chuyển quỹ', 'money-transfer-create')}>
          Tạo phiếu nộp ngân hàng <ExternalLink />
        </Button>
      </div>
    </div>
  )
}

function Num({ value, className }: { value: number; className?: string }) {
  return value > 0 ? (
    <TableCell className={cn('text-right font-semibold tabular-nums', className)}>{fmtMoney(value)}</TableCell>
  ) : (
    <TableCell className="text-right text-muted-foreground">—</TableCell>
  )
}

function BookSection({ s }: { s: CashFundState }) {
  return (
    <Section
      title="Sổ quỹ theo ngày"
      actions={s.book.length > 0 && <span className="text-xs text-muted-foreground">{s.book.length} ngày có phát sinh</span>}
      description={
        <span className="text-xs">
          <strong>Tồn đầu ngày</strong> là tiền còn lại từ hôm trước chuyển sang (chưa tính phát sinh trong ngày). Tồn đầu ngày + thu − chi = tồn
          cuối ngày. Ngày không có giao dịch được bỏ qua.
        </span>
      }
    >
      {Number(s.before_open) > 0 && (
        <p className="rounded-md border border-warning/50 bg-warning/10 px-3 py-2 text-xs">
          Kỳ đang xem có những ngày <strong>trước ngày mở sổ</strong> — các ngày đó chỉ hiện các khoản ghi tay. Doanh thu tiền mặt của chúng không
          được cộng vào quỹ (tiền đó đã nộp ngân hàng từ trước khi mở sổ).
        </p>
      )}
      <DataTable framed={false} className="max-h-96">
        <TableHeader>
          <TableRow>
            <TableHead>Ngày</TableHead>
            <TableHead className="text-right">Tồn đầu ngày</TableHead>
            <TableHead className="text-right">Bán tiền mặt</TableHead>
            <TableHead className="text-right">Thu tiền mặt</TableHead>
            <TableHead className="text-right">Hoàn tiền mặt</TableHead>
            <TableHead className="text-right">Nộp tiền ngân hàng</TableHead>
            <TableHead className="text-right">Chi tiền mặt</TableHead>
            <TableHead className="text-right">Tồn cuối ngày</TableHead>
          </TableRow>
        </TableHeader>
        <TableBody>
          {s.book.length === 0 && <EmptyRow colSpan={BOOK_COLS}>Kỳ này chưa có giao dịch tiền mặt nào.</EmptyRow>}
          {s.book.map((r) => {
            const today = r.date === s.today
            return (
              <TableRow key={r.date} className={cn(today && 'bg-primary/5')}>
                <TableCell className="font-semibold">
                  {vnDate(r.date)}
                  {today && <span className="ml-1 text-xs font-bold text-primary">HÔM NAY</span>}
                </TableCell>
                <TableCell className="text-right text-muted-foreground tabular-nums">{fmtMoney(r.opening)}</TableCell>
                <Num value={r.cash_sale} className="text-success" />
                <Num value={r.manual_in} className="text-success" />
                <Num value={r.cash_refund} className="text-destructive" />
                <Num value={r.deposit} className="text-primary" />
                <Num value={r.manual_out} className="text-destructive" />
                <TableCell className="text-right font-semibold tabular-nums">{fmtMoney(r.closing)}</TableCell>
              </TableRow>
            )
          })}
        </TableBody>
      </DataTable>
    </Section>
  )
}

function Row({ children }: { children: ReactNode }) {
  return <li className="flex items-start justify-between gap-3 rounded-md border px-3 py-2">{children}</li>
}

function EntriesSection({ s, range, shown, write }: { s: CashFundState; range: FundRange; shown: FundRange; write: ReturnType<typeof useSubmitGuard> }) {
  const del = useDeleteCashFundEntry(range, shown)
  const [pending, setPending] = useState<CashFundEntry | null>(null)

  function confirmDelete() {
    if (!pending) return
    void write.run(async () => {
      try {
        await del.mutateAsync(pending.entry_id)
        setPending(null)
      } catch (e) {
        toast.error(e instanceof Error ? e.message : 'Không thực hiện được thao tác.')
      }
    })
  }

  const rows = (list: CashFundEntry[]) => (
    <ul className="flex flex-col gap-2">
      {list.map((e) => (
        <Row key={e.entry_id}>
          <div className="min-w-0">
            <div className="text-sm font-semibold">{e.type_label}</div>
            <div className="text-xs text-muted-foreground">
              {vnDate(e.entry_date)} · {e.entry_code}
              {e.user_name ? ` · ${e.user_name}` : ''}
            </div>
            {e.note && <div className="mt-1 text-xs">{e.note}</div>}
          </div>
          <div className="flex shrink-0 items-center gap-2">
            <span className={cn('text-sm font-bold tabular-nums', isOut(e.direction) ? 'text-destructive' : 'text-success')}>
              {isOut(e.direction) ? '-' : '+'}
              {fmtMoney(e.amount)}đ
            </span>
            {!quyReady() && (
              <Button size="icon-xs" variant="ghost" aria-label={`Xoá khoản ${e.entry_code}`} title="Xoá khoản này" onClick={() => setPending(e)}>
                <Trash2 />
              </Button>
            )}
          </div>
        </Row>
      ))}
    </ul>
  )

  return (
    <Section title="Lịch sử quỹ" description={<span className="text-xs">Khoản shop tự nhập: công ty cấp quỹ, tiền tồn trong két, thu chi khác.</span>}>
      <div className="max-h-80 overflow-y-auto">
        {!s.entries.length && !s.entries_before.length ? (
          <p className="py-6 text-center text-sm text-muted-foreground">
            Chưa có khoản nào. Bấm "Ghi sổ quỹ" để nhập quỹ công ty cấp hoặc tiền đang tồn trong két.
          </p>
        ) : (
          <>
            {s.entries.length ? rows(s.entries) : <p className="py-4 text-center text-sm text-muted-foreground">Kỳ này chưa có khoản nào.</p>}
            {/* Bút toán ghi cho ngày trước kỳ không nằm trong sổ theo ngày nhưng đã gộp vào "Tồn đầu ngày" của dòng đầu tiên. */}
            {s.entries_before.length > 0 && (
              <div className="mt-4 border-t border-dashed pt-3">
                <p className="mb-2 text-xs font-bold tracking-wide text-muted-foreground uppercase">
                  Ghi cho ngày trước kỳ đang xem — đã nằm trong "Tồn đầu ngày" ({fmtMoney(s.opening_balance)}đ)
                </p>
                {rows(s.entries_before)}
              </div>
            )}
          </>
        )}
      </div>
      <AlertDialog open={pending !== null} onOpenChange={(o) => !o && !write.isPending() && setPending(null)}>
        <AlertDialogContent restoreFocus>
          <AlertDialogHeader>
            <AlertDialogTitle>Xoá khoản {pending?.entry_code}?</AlertDialogTitle>
            <AlertDialogDescription>Số dư quỹ sẽ được tính lại.</AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel disabled={write.busy}>Hủy</AlertDialogCancel>
            <AlertDialogAction
              variant="destructive"
              disabled={write.busy}
              onClick={(ev) => {
                ev.preventDefault()
                confirmDelete()
              }}
            >
              {write.busy ? 'Đang xoá…' : 'Xoá'}
            </AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>
    </Section>
  )
}

function VouchersSection({ s }: { s: CashFundState }) {
  return (
    <Section
      title="Phiếu chuyển quỹ đi ngân hàng"
      description={<span className="text-xs">Lấy thẳng từ màn Chuyển quỹ — quỹ tự trừ, không cần ghi lại.</span>}
      actions={
        <Button size="xs" variant="link" onClick={() => openQuyScreen('Phiếu chuyển tiền', 'money-transfer')}>
          Xem tất cả
        </Button>
      }
    >
      <div className="max-h-80 overflow-y-auto">
        {!s.vouchers.length ? (
          <p className="py-6 text-center text-sm text-muted-foreground">Kỳ này chưa có phiếu chuyển quỹ nào.</p>
        ) : (
          <ul className="flex flex-col gap-2">
            {s.vouchers.map((v) => (
              <Row key={v.voucher_id}>
                <div className="min-w-0">
                  <div className="text-sm font-semibold">{v.code}</div>
                  <div className="text-xs text-muted-foreground">{vnDate(v.date)} · Tự động trừ quỹ</div>
                  {v.note && <div className="mt-1 text-xs">{v.note}</div>}
                </div>
                <span className="shrink-0 text-sm font-bold text-primary tabular-nums">-{fmtMoney(v.amount)}đ</span>
              </Row>
            ))}
          </ul>
        )}
      </div>
    </Section>
  )
}

type DialogProps = { open: boolean; onOpenChange: (o: boolean) => void; s: CashFundState; range: FundRange; shown: FundRange; write: ReturnType<typeof useSubmitGuard> }

function EntryDialog({ open, onOpenChange, s, range, shown, write }: DialogProps) {
  const add = useAddCashFundEntry(range, shown)
  const [type, setType] = useState('company_float')
  const [amount, setAmount] = useState('')
  const [date, setDate] = useState(s.today)
  const [note, setNote] = useState('')
  const [error, setError] = useState('')
  const hint = entryHint(type)
  // Đóng khi đã nhập dở (số tiền, ngày, ghi chú, loại) → hỏi lại; đang ghi thì không đóng.
  const guard = useDirtyGuard({
    dirty: type !== 'company_float' || amount !== '' || date !== s.today || note !== '',
    onClose: () => onOpenChange(false),
    isBusy: write.isPending,
  })

  function submit() {
    const n = parseAmount(amount)
    const bad = entryProblem(n)
    if (bad) return setError(bad)
    setError('')
    void write.run(async () => {
      try {
        // Số trơn (không chấm nghìn) như trang cũ gửi — máy chủ lọc ký tự ngoài số / dấu chấm.
        await add.mutateAsync({ entry_type: type, amount: String(n), entry_date: date, note })
        onOpenChange(false)
      } catch (e) {
        setError(e instanceof Error ? e.message : 'Không thực hiện được thao tác.')
      }
    })
  }

  return (
    <Dialog open={open} onOpenChange={guard.onOpenChange}>
      <DialogContent restoreFocus className="max-h-[92vh] overflow-y-auto sm:max-w-lg">
        <DialogHeader>
          <DialogTitle>Ghi sổ quỹ</DialogTitle>
          <DialogDescription>Chỉ ghi tiền mặt thật sự đi vào hoặc ra khỏi két.</DialogDescription>
        </DialogHeader>
        <div className="flex flex-col gap-3">
          <div role="radiogroup" aria-label="Loại khoản ghi" className="flex flex-col gap-2">
            {Object.entries(s.entry_types).map(([key, t]) => (
              <Button
                key={key}
                role="radio"
                aria-checked={key === type}
                variant={key === type ? 'secondary' : 'outline'}
                className={cn('h-auto flex-col items-stretch gap-0.5 py-2 text-left whitespace-normal', key === type && 'ring-2 ring-primary/40')}
                onClick={() => setType(key)}
              >
                <span className="flex items-center justify-between gap-2">
                  <span className="text-sm font-bold">{t.label}</span>
                  <span className={cn('text-xs font-bold', isOut(t.direction) ? 'text-destructive' : 'text-success')}>
                    {isOut(t.direction) ? 'RA QUỸ' : 'VÀO QUỸ'}
                  </span>
                </span>
                {t.hint && <span className="text-xs font-normal text-muted-foreground">{t.hint}</span>}
              </Button>
            ))}
          </div>
          <div className="grid grid-cols-2 gap-3">
            <div className="flex flex-col gap-1.5">
              <Label htmlFor="quy-amount">Số tiền</Label>
              <Input
                id="quy-amount"
                inputMode="numeric"
                autoFocus
                className="h-10 text-right text-lg font-bold"
                placeholder="0"
                value={amount}
                onChange={(e) => setAmount(formatAmountInput(e.target.value))}
              />
            </div>
            <div className="flex flex-col gap-1.5">
              <Label htmlFor="quy-entry-date">Ngày ghi sổ</Label>
              <DateInput id="quy-entry-date" label="Ngày ghi sổ" className="h-10 w-full" value={date} max={s.today} today={s.today} onChange={setDate} />
            </div>
          </div>
          <div className="grid grid-cols-4 gap-1">
            {AMOUNT_PRESETS.map((p) => (
              <Button key={p} size="xs" variant="outline" onClick={() => setAmount((parseAmount(amount) + p).toLocaleString('vi-VN'))}>
                +{(p / 1000).toLocaleString('vi-VN')}k
              </Button>
            ))}
          </div>
          <div className="flex flex-col gap-1.5">
            <Label htmlFor="quy-note">Diễn giải</Label>
            <Textarea id="quy-note" rows={2} placeholder="Ví dụ: Chị Hoa giao quỹ đầu tháng" value={note} onChange={(e) => setNote(e.target.value)} />
          </div>
          {hint && <p className="rounded-md border border-warning/50 bg-warning/10 px-3 py-2 text-xs">{hint}</p>}
          {error && (
            <p role="alert" className="rounded-md border border-destructive/40 bg-destructive/10 px-3 py-2 text-xs font-semibold text-destructive">
              {error}
            </p>
          )}
        </div>
        <DialogFooter>
          <Button variant="outline" onClick={guard.requestClose} disabled={write.busy}>
            Hủy
          </Button>
          <Button onClick={submit} disabled={write.busy}>
            {write.busy ? 'Đang ghi...' : 'Ghi vào sổ'}
          </Button>
        </DialogFooter>
        {guard.dialog}
      </DialogContent>
    </Dialog>
  )
}

function SettingsDialog({ open, onOpenChange, s, range, shown, write }: DialogProps) {
  const save = useSaveCashFundSettings(range, shown)
  const [openDate, setOpenDate] = useState(s.open_date)
  const [alertAmount, setAlertAmount] = useState(() => Number(s.settings.alert_amount || 0).toLocaleString('vi-VN'))
  const [alertDays, setAlertDays] = useState(String(s.settings.alert_days || 3))
  const [error, setError] = useState('')
  const guard = useDirtyGuard({
    dirty:
      openDate !== s.open_date ||
      alertAmount !== Number(s.settings.alert_amount || 0).toLocaleString('vi-VN') ||
      alertDays !== String(s.settings.alert_days || 3),
    onClose: () => onOpenChange(false),
    isBusy: write.isPending,
  })

  function submit() {
    setError('')
    void write.run(async () => {
      try {
        await save.mutateAsync({ open_date: openDate, alert_amount: String(parseAmount(alertAmount)), alert_days: String(alertDays || 3) })
        onOpenChange(false)
      } catch (e) {
        setError(e instanceof Error ? e.message : 'Không thực hiện được thao tác.')
      }
    })
  }

  return (
    <Dialog open={open} onOpenChange={guard.onOpenChange}>
      <DialogContent restoreFocus className="sm:max-w-md">
        <DialogHeader>
          <DialogTitle>Cài đặt sổ quỹ</DialogTitle>
          <DialogDescription>Những mốc này chỉ dùng để nhắc nhở, không làm thay đổi số dư.</DialogDescription>
        </DialogHeader>
        <div className="flex flex-col gap-3">
          <div className="flex flex-col gap-1.5">
            <Label htmlFor="quy-set-open-date">Ngày mở sổ</Label>
            <DateInput id="quy-set-open-date" label="Ngày mở sổ" className="w-full" value={openDate} onChange={setOpenDate} />
            <p className="text-xs text-muted-foreground">
              Doanh thu tiền mặt chỉ được cộng tự động từ ngày này. Lùi ngày mở sổ về quá khứ sẽ kéo theo doanh thu của những ngày đó — chỉ làm khi
              tiền các ngày đó thật sự còn trong két.
            </p>
          </div>
          <div className="flex flex-col gap-1.5">
            <Label htmlFor="quy-set-alert-amount">Nhắc khi giữ quá</Label>
            <Input
              id="quy-set-alert-amount"
              inputMode="numeric"
              className="text-right font-bold"
              value={alertAmount}
              onChange={(e) => setAlertAmount(formatAmountInput(e.target.value))}
            />
          </div>
          <div className="flex flex-col gap-1.5">
            <Label htmlFor="quy-set-alert-days">Nhắc khi quá số ngày chưa nộp</Label>
            <Input
              id="quy-set-alert-days"
              type="number"
              min={1}
              max={60}
              className="text-right font-bold"
              value={alertDays}
              onChange={(e) => setAlertDays(e.target.value)}
            />
          </div>
          {error && (
            <p role="alert" className="rounded-md border border-destructive/40 bg-destructive/10 px-3 py-2 text-xs font-semibold text-destructive">
              {error}
            </p>
          )}
        </div>
        <DialogFooter>
          <Button variant="outline" onClick={guard.requestClose} disabled={write.busy}>
            Hủy
          </Button>
          <Button onClick={submit} disabled={write.busy}>
            {write.busy ? 'Đang lưu…' : 'Lưu'}
          </Button>
        </DialogFooter>
        {guard.dialog}
      </DialogContent>
    </Dialog>
  )
}
