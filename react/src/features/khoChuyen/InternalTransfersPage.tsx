// [2026-11-25 Võ Hoàng] Màn "Phiếu chuyển kho" thay trang pos-internal-transfers (đóng góp)
import { useState, type ReactNode } from 'react'
import { ArrowDownToLine, ArrowLeft, ArrowUpFromLine, BookOpen, Filter } from 'lucide-react'
import { toast } from 'sonner'
import type { TransferItem, TransferOp, TransferQuery, TransferTicket } from '@/api/khoChuyen'
import { useTransferAction, useTransferDetail, useTransfers } from '@/api/hooks/khoChuyen'
import { transferReady } from '@/api/khoChuyenKetoan'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { TableBody, TableCell, TableFooter, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { Textarea } from '@/components/ui/textarea'
import { cn } from '@/lib/utils'
import { localBusinessDate } from '@/features/checkout/checkout'
import { RefreshButton } from '@/shared/ui/actions'
import { DataTable, DateRange, EmptyRow, PageShell, Section } from '@/shared/ui/page'
import { ErrorState, LoadingState, PageState } from '@/shared/ui/states'
import { dmy, isoOffset, money, num, pageTotals, partnerText } from './khoChuyen'
import { AskDialog, Pager, StateBadge, type AskAnswer, type AskOptions } from './parts'
import { TransferLogPanel } from './TransferLogPage'

// Như trang cũ: ba ô tổng hợp (Hàng về shop / Hàng xuất đi / Chờ duyệt — bấm để lọc, bấm lại để bỏ), lọc khoảng ngày (mặc định ±3
// ngày quanh hôm nay, nút Hôm nay), máy chủ phân trang 50 phiếu; bấm phiếu → màn chi tiết thay danh sách: thông tin phiếu, ghi
// chú chung + ghi chú từng dòng (Lưu ghi chú), nút Duyệt xuất / Duyệt nhận, Hủy phiếu, Khôi phục, Quay lại chờ duyệt theo quyền
// máy chủ trả (can_*). Hủy / khôi phục / quay lại cần mật khẩu (máy chủ kiểm). Nút "Nhật ký thay đổi" mở nhật ký 10 ngày.
// [2026-11-28 Võ Hoàng] Nối kế toán (api/khoChuyenKetoan.ts): phiếu là KHO01 — phiếu về shop đang chuyển thì nhập số thực nhận từng dòng rồi
// Duyệt nhận hàng, hoặc Từ chối (lý do, không mật khẩu — kế toán gác bằng quyền); không có nhật ký website, không có giá trị (đóng góp)

const PER_PAGE = 50
const COLS = 10

type Quick = { direction: TransferQuery['direction']; status: TransferQuery['status'] }

export default function InternalTransfersPage() {
  const today = localBusinessDate()
  const [draft, setDraft] = useState({ from: isoOffset(-3), to: isoOffset(3) })
  const [q, setQ] = useState<TransferQuery>({ direction: 'all', status: 'all', date_from: draft.from, date_to: draft.to, page: 1, per_page: PER_PAGE })
  const [openId, setOpenId] = useState<number | null>(null)
  const kt = transferReady()
  const [logOpen, setLogOpen] = useState(() => !kt && typeof location !== 'undefined' && location.hash === '#nhat-ky')
  const list = useTransfers(q)
  const items = list.data?.items ?? []
  const summary = list.data?.summary
  const pager = list.data?.pagination
  const badRange = !!draft.from && !!draft.to && draft.from > draft.to
  const totals = pageTotals(items)
  const pending = (summary?.in_pending ?? 0) + (summary?.out_pending ?? 0)

  function apply(from = draft.from, to = draft.to) {
    if (from && to && from > to) return
    setQ((x) => ({ ...x, date_from: from, date_to: to, page: 1 }))
  }

  function quick(next: Quick) {
    const on = q.direction === next.direction && q.status === next.status
    setQ((x) => ({ ...x, ...(on ? { direction: 'all', status: 'all' } : next), page: 1 }))
  }

  const logDialog = (
    <Dialog open={logOpen} onOpenChange={setLogOpen}>
      <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-5xl">
        <DialogHeader>
          <DialogTitle>Nhật ký thay đổi chuyển kho</DialogTitle>
          <DialogDescription>Ghi lại việc đồng bộ & can thiệp từ HTsoft và thao tác của shop. Tự lưu tối đa 10 ngày gần nhất.</DialogDescription>
        </DialogHeader>
        <TransferLogPanel />
      </DialogContent>
    </Dialog>
  )

  if (openId !== null) {
    return (
      <>
        <TransferDetailView id={openId} onBack={() => setOpenId(null)} />
        {logDialog}
      </>
    )
  }

  return (
    <PageShell
      title="Phiếu chuyển kho"
      note={
        kt
          ? 'Phiếu chuyển kho (KHO01) của kế toán: đề nghị được duyệt thì hàng xuất đi, shop nhận kiểm hàng rồi bấm Duyệt nhận hàng để cộng tồn.'
          : 'Phiếu chuyển kho nội bộ giữa các shop: duyệt xuất trừ tồn bên đi, duyệt nhận cộng tồn bên đến.'
      }
      actions={
        <>
          <RefreshButton fetching={list.isFetching} onClick={() => void list.refetch()} />
          {!kt && (
            <Button size="sm" variant="outline" onClick={() => setLogOpen(true)} title="Xem nhật ký đồng bộ & thay đổi (10 ngày gần nhất)">
              <BookOpen /> Nhật ký thay đổi
            </Button>
          )}
        </>
      }
      filters={
        <>
          <DateRange from={draft.from} to={draft.to} today={today} onChange={(from, to) => {
            setDraft({ from, to })
            if (from === today && to === today) apply(from, to)
          }} />
          <Button size="sm" onClick={() => apply()} disabled={badRange}>
            <Filter /> Lọc theo ngày
          </Button>
          {badRange && <span className="text-sm text-destructive">"Từ ngày" phải nhỏ hơn hoặc bằng "Đến ngày".</span>}
        </>
      }
    >
      <div role="group" aria-label="Lọc nhanh phiếu" className="grid grid-cols-1 gap-2 sm:grid-cols-3">
        <QuickCard label="Hàng về shop" value={summary?.in_total} active={q.direction === 'in' && q.status === 'all'} onClick={() => quick({ direction: 'in', status: 'all' })} />
        <QuickCard label="Hàng xuất đi" value={summary?.out_total} active={q.direction === 'out' && q.status === 'all'} onClick={() => quick({ direction: 'out', status: 'all' })} />
        <QuickCard label="Chờ duyệt" value={summary ? pending : undefined} alert={pending > 0} active={q.direction === 'all' && q.status === 'pending'} onClick={() => quick({ direction: 'all', status: 'pending' })} />
      </div>

      <PageState
        ready={!!list.data}
        error={list.error}
        errorTitle="Không tải được danh sách phiếu"
        onRetry={() => void list.refetch()}
        loadingText="Đang tải phiếu…"
      >
        <DataTable className={cn(list.isFetching && 'opacity-60')}>
          <TableHeader>
            <TableRow>
              <TableHead className="w-12 text-center">STT</TableHead>
              <TableHead>Hướng</TableHead>
              <TableHead>Mã phiếu</TableHead>
              <TableHead>Nơi đối ứng</TableHead>
              <TableHead>Ngày</TableHead>
              <TableHead className="text-right">Mặt hàng</TableHead>
              <TableHead className="text-right">Tổng SL</TableHead>
              <TableHead>Chứng từ</TableHead>
              <TableHead>Trạng thái</TableHead>
              <TableHead>Ghi chú</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {items.length === 0 && <EmptyRow colSpan={COLS}>Không có phiếu phù hợp bộ lọc.</EmptyRow>}
            {items.map((t, i) => (
              <TableRow
                key={t.ledger_id}
                tabIndex={0}
                className="cursor-pointer"
                title="Bấm để xem chi tiết phiếu"
                onClick={() => setOpenId(t.ledger_id)}
                onKeyDown={(e) => e.key === 'Enter' && setOpenId(t.ledger_id)}
              >
                <TableCell className="text-center">{((pager?.page ?? 1) - 1) * (pager?.per_page ?? PER_PAGE) + i + 1}</TableCell>
                <TableCell>
                  <Direction dir={t.direction} />
                </TableCell>
                <TableCell className="font-mono text-xs font-semibold">{t.code}</TableCell>
                <TableCell title={`${t.flow ?? ''}: ${t.partner_name ?? ''}`}>
                  <div>
                    {t.partner_name}
                    {t.partner_code && <Badge variant="outline" className="ml-1">{t.partner_code}</Badge>}
                  </div>
                  {t.partner_role && <div className="text-xs text-muted-foreground">{t.partner_role}</div>}
                </TableCell>
                <TableCell className="whitespace-nowrap">{t.ticket_date || '—'}</TableCell>
                <TableCell className="text-right">{num(t.line_count)}</TableCell>
                <TableCell className="text-right">{num(t.total_quantity)}</TableCell>
                <TableCell title={t.code_source}>{t.code_source || '—'}</TableCell>
                <TableCell>
                  <StateBadge tone={t.state_tone} title={t.state_hint}>
                    {t.state_label}
                  </StateBadge>
                </TableCell>
                <TableCell className="max-w-48 truncate" title={t.note}>
                  {t.note || '—'}
                </TableCell>
              </TableRow>
            ))}
          </TableBody>
          <TableFooter>
            <TableRow>
              <TableCell colSpan={5}>Tổng trang: {num(items.length)} phiếu</TableCell>
              <TableCell className="text-right">{num(totals.lines)}</TableCell>
              <TableCell className="text-right">{num(totals.quantity)}</TableCell>
              <TableCell colSpan={3} />
            </TableRow>
          </TableFooter>
        </DataTable>
        <div className="flex flex-wrap items-center gap-2 text-sm text-muted-foreground">
          {pager && pager.total > 0 && (
            <span>
              Hiển thị {num(pager.from)}–{num(pager.to)} / {num(pager.total)} phiếu
            </span>
          )}
          <Pager page={pager?.page ?? 1} pages={pager?.pages ?? 1} disabled={list.isFetching} onPage={(page) => setQ((x) => ({ ...x, page }))} />
        </div>
      </PageState>
      {logDialog}
    </PageShell>
  )
}

function QuickCard({ label, value, active, alert, onClick }: { label: string; value?: number; active: boolean; alert?: boolean; onClick: () => void }) {
  return (
    <Button
      variant={active ? 'secondary' : 'outline'}
      aria-pressed={active}
      className={cn('h-auto flex-col items-start gap-0 px-3 py-2', alert && 'border-warning/60')}
      onClick={onClick}
    >
      <span className="text-xs font-normal text-muted-foreground">{label}</span>
      <span className={cn('text-xl font-semibold', alert && 'text-warning')}>{value === undefined ? '–' : num(value)}</span>
    </Button>
  )
}

function Direction({ dir }: { dir: string }) {
  const isIn = dir === 'in'
  return (
    <span className={cn('inline-flex items-center gap-1 text-xs font-medium whitespace-nowrap', isIn ? 'text-success' : 'text-primary')}>
      {isIn ? <ArrowDownToLine className="size-3.5" /> : <ArrowUpFromLine className="size-3.5" />}
      {isIn ? 'Nhận về' : 'Xuất đi'}
    </span>
  )
}

// ── Chi tiết phiếu ────────────────────────────────────────────────────────────────────────────────────────────────────

type Pending = { options: AskOptions; run: (a: AskAnswer) => TransferOp }

function TransferDetailView({ id, onBack }: { id: number; onBack: () => void }) {
  const detail = useTransferDetail(id)
  const t = detail.data?.ticket
  return (
    <PageShell
      title={t ? `${t.direction === 'in' ? 'Phiếu nhận hàng' : 'Phiếu xuất hàng'} ${t.code}` : detail.error ? 'Không mở được phiếu' : 'Đang mở phiếu…'}
      note={t ? `${t.flow ?? ''}: ${partnerText(t)}` : undefined}
      actions={
        <Button size="sm" variant="outline" onClick={onBack}>
          <ArrowLeft /> Danh sách phiếu
        </Button>
      }
    >
      {detail.error ? (
        <ErrorState title="Không mở được phiếu" error={detail.error} onRetry={() => void detail.refetch()} />
      ) : !detail.data || !t ? (
        <LoadingState>Đang tải chi tiết…</LoadingState>
      ) : (
        <DetailBody key={`${t.ledger_id}-${t.note ?? ''}`} ticket={t} items={detail.data.items} onDone={onBack} />
      )}
    </PageShell>
  )
}

function DetailBody({ ticket: t, items, onDone }: { ticket: TransferTicket; items: TransferItem[]; onDone: () => void }) {
  const action = useTransferAction()
  const [note, setNote] = useState(t.note ?? '')
  const [lineNotes, setLineNotes] = useState<Record<string, string>>(() => Object.fromEntries(items.map((it) => [String(it.item_id), it.note ?? ''])))
  const [ask, setAsk] = useState<Pending | null>(null)
  const kt = t.code_source === 'KHO01' && transferReady()
  // Số thực nhận (chỉ phiếu kế toán đang chờ shop nhận): mặc định nhận đủ.
  const receiving = kt && !!t.can_approve
  const [got, setGot] = useState<Record<string, string>>(() => Object.fromEntries(items.map((it) => [String(it.item_id), String(it.quantity)])))
  const gotOf = (it: TransferItem) => Number(got[String(it.item_id)])
  const badGot = receiving
    ? items.filter((it) => (got[String(it.item_id)] ?? '') === '' || !Number.isFinite(gotOf(it)) || gotOf(it) < 0 || gotOf(it) > it.quantity)
    : []
  const canEdit = !!t.can_edit_note
  const isOut = t.direction === 'out'
  const line = `${t.code} · ${t.flow ?? ''}: ${t.partner_name ?? ''}`

  const saveNotes = () => action.mutateAsync({ id: t.ledger_id, action: { op: 'notes', note, item_notes: lineNotes } })

  async function onSaveNotes() {
    try {
      const r = await saveNotes()
      toast.success(r.message || 'Đã lưu ghi chú.')
    } catch (e) {
      toast.error(e instanceof Error ? e.message : 'Không lưu được ghi chú.')
    }
  }

  async function confirm(p: Pending, answer: AskAnswer) {
    const op = p.run(answer)
    // Ghi chú đang gõ dở phải xuống máy chủ trước khi duyệt, không thì mất (lỗi lưu ghi chú không chặn duyệt) — như trang cũ.
    if (op.op === 'approve' && canEdit) await saveNotes().catch(() => undefined)
    const r = await action.mutateAsync({ id: t.ledger_id, action: op })
    const warn = r.warnings?.length ? `\n\n${r.warnings.join('\n')}` : ''
    if (warn) toast.warning(`${r.message}${warn}`)
    else toast.success(r.message || 'Đã thực hiện.')
    onDone()
  }

  const buttons: { key: string; label: string; variant: 'default' | 'outline' | 'destructive'; pending: Pending }[] = []
  if (t.can_reject && kt)
    buttons.push({
      key: 'reject',
      label: 'Từ chối nhận',
      variant: 'destructive',
      pending: {
        options: {
          title: 'Từ chối nhận phiếu này?',
          message: `${line}\n\nHàng không vào tồn shop, trả về tồn shop gửi. Ghi lý do để kế toán và shop gửi biết.`,
          confirmLabel: 'Từ chối nhận',
          danger: true,
          reasonLabel: 'Lý do từ chối',
        },
        run: (a) => ({ op: 'reject', password: '', reason: a.reason }),
      },
    })
  else if (t.can_reject)
    buttons.push({
      key: 'reject',
      label: 'Hủy phiếu',
      variant: 'destructive',
      pending: {
        options: {
          title: 'Hủy phiếu này?',
          message: `${line}\n\nPhiếu xuất: hủy phiếu, hàng trả lại tồn kho shop. Phiếu nhận: từ chối nhận, hàng không vào tồn kho shop (kể cả phiếu đã duyệt). Nhập mật khẩu để xác nhận.`,
          confirmLabel: 'Hủy phiếu',
          danger: true,
          passwordLabel: 'Mật khẩu hủy phiếu',
        },
        run: (a) => ({ op: 'reject', password: a.password, reason: a.reason }),
      },
    })
  if (t.can_restore)
    buttons.push({
      key: 'restore',
      label: 'Khôi phục',
      variant: 'default',
      pending: {
        options: {
          title: 'Khôi phục phiếu này?',
          message: `${line}\n\nKhôi phục sẽ nhận lại phiếu (về ĐÃ NHẬN) và cộng tồn kho shop. Nhập mật khẩu để xác nhận.`,
          confirmLabel: 'Khôi phục',
          passwordLabel: 'Mật khẩu khôi phục',
        },
        run: (a) => ({ op: 'restore', password: a.password }),
      },
    })
  if (t.can_unapprove)
    buttons.push({
      key: 'unapprove',
      label: 'Quay lại chờ duyệt',
      variant: 'outline',
      pending: {
        options: {
          title: 'Quay lại chờ duyệt?',
          message: `${line}\n\nPhiếu sẽ về CHỜ DUYỆT: phiếu xuất thì hàng trả lại tồn kho shop, phiếu nhận thì hàng tạm ra khỏi tồn kho shop. Nhập mật khẩu để xác nhận.`,
          confirmLabel: 'Quay lại chờ duyệt',
          passwordLabel: 'Mật khẩu',
        },
        run: (a) => ({ op: 'unapprove', password: a.password }),
      },
    })
  const short = receiving ? items.filter((it) => gotOf(it) < it.quantity) : []
  if (t.can_approve && kt)
    buttons.push({
      key: 'approve',
      label: 'Duyệt nhận hàng',
      variant: 'default',
      pending: {
        options: {
          title: 'Duyệt nhận hàng?',
          message: `${line}\n\n${
            short.length
              ? `Nhận THIẾU ${short.length} dòng: ${short.map((it) => `${it.sku} ${num(gotOf(it))}/${num(it.quantity)}`).join(', ')}. Phần thiếu kế toán xử lý.`
              : 'Nhận đủ số lượng trên phiếu.'
          } Sau khi duyệt, hàng được cộng vào tồn kho của shop.`,
          confirmLabel: 'Duyệt nhận hàng',
          reasonLabel: 'Ghi chú nhận hàng',
        },
        run: (a) => ({ op: 'approve', note: a.reason, received: Object.fromEntries(items.map((it) => [String(it.item_id), gotOf(it)])) }),
      },
    })
  else if (t.can_approve)
    buttons.push({
      key: 'approve',
      label: t.action_label || (isOut ? 'Duyệt xuất hàng' : 'Duyệt nhận hàng'),
      variant: 'default',
      pending: {
        options: {
          title: isOut ? 'Duyệt xuất hàng?' : 'Duyệt nhận hàng?',
          message: `${line}\n\n${isOut ? 'Sau khi duyệt, hàng bị trừ khỏi tồn kho của shop.' : 'Sau khi duyệt, hàng được cộng vào tồn kho của shop.'}`,
          confirmLabel: isOut ? 'Duyệt xuất hàng' : 'Duyệt nhận hàng',
        },
        run: () => ({ op: 'approve', note: '' }),
      },
    })

  return (
    <>
      <div className="flex flex-wrap items-center gap-2">
        {canEdit && (
          <Button size="sm" variant="outline" onClick={() => void onSaveNotes()} disabled={action.isPending}>
            Lưu ghi chú
          </Button>
        )}
        {buttons.map((b) => (
          <Button
            key={b.key}
            size="sm"
            variant={b.variant}
            onClick={() => setAsk(b.pending)}
            disabled={action.isPending || (b.key === 'approve' && badGot.length > 0)}
            title={b.key === 'approve' && badGot.length > 0 ? 'Số thực nhận phải từ 0 đến số trên phiếu' : undefined}
          >
            {b.label}
          </Button>
        ))}
        {buttons.length === 0 && !canEdit && <span className="text-sm text-muted-foreground">Phiếu này không cần thao tác thêm.</span>}
      </div>

      <Section title="Thông tin phiếu">
        <dl className="grid grid-cols-2 gap-x-4 gap-y-2 text-sm md:grid-cols-4">
          <Info label="Nơi đối ứng" wide>
            {partnerText(t)}
          </Info>
          <Info label="Ngày phiếu">{dmy(t.ticket_date)}</Info>
          <Info label="Trạng thái">
            <StateBadge tone={t.state_tone} title={t.state_hint}>
              {t.state_label}
            </StateBadge>
          </Info>
          <Info label="Số dòng hàng">{num(t.line_count)}</Info>
          <Info label="Tổng số lượng">{num(t.total_quantity)}</Info>
          {t.total_amount != null && <Info label="Giá trị">{money(t.total_amount)}</Info>}
          <Info label="Chứng từ">{t.code_source || '—'}</Info>
        </dl>
        {t.state_hint && <p className="text-xs text-muted-foreground">{t.state_hint}</p>}
        {(canEdit || (t.note ?? '').trim() !== '') && (
          <div className="flex flex-col gap-1">
            <Label htmlFor="kho-transfer-note">Ghi chú chung</Label>
            {canEdit ? (
              <Textarea id="kho-transfer-note" rows={2} placeholder="Ví dụ: thiếu 1 thùng sữa, đã báo kho" value={note} onChange={(e) => setNote(e.target.value)} />
            ) : (
              <p id="kho-transfer-note" className="text-sm">
                {t.note}
              </p>
            )}
          </div>
        )}
      </Section>

      <Section title={`Danh sách hàng hóa · ${num(items.length)} dòng`} label="Danh sách hàng hóa">
        <DataTable framed={false}>
          <TableHeader>
            <TableRow>
              <TableHead className="w-10 text-center">#</TableHead>
              <TableHead>Mã hàng</TableHead>
              <TableHead>Tên hàng</TableHead>
              <TableHead>ĐVT</TableHead>
              <TableHead className="text-right">Số lượng</TableHead>
              {kt && <TableHead className="w-28 text-right">Thực nhận</TableHead>}
              <TableHead>HSD</TableHead>
              <TableHead className="w-60">Ghi chú dòng</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {items.length === 0 && <EmptyRow colSpan={kt ? 8 : 7}>Phiếu chưa có dòng hàng nào.</EmptyRow>}
            {items.map((it, i) => (
              <TableRow key={it.item_id}>
                <TableCell className="text-center">{i + 1}</TableCell>
                <TableCell>{it.sku}</TableCell>
                <TableCell title={it.name}>
                  {it.name}
                  {it.is_gift && (
                    <Badge variant="secondary" className="ml-1">
                      Tặng
                    </Badge>
                  )}
                </TableCell>
                <TableCell>{it.unit}</TableCell>
                <TableCell className="text-right">{num(it.quantity)}</TableCell>
                {kt && (
                  <TableCell className="text-right">
                    {receiving ? (
                      <Input
                        type="number"
                        inputMode="decimal"
                        min={0}
                        max={it.quantity}
                        aria-label={`Thực nhận dòng ${i + 1}`}
                        aria-invalid={badGot.includes(it) || undefined}
                        className="h-7 text-right"
                        value={got[String(it.item_id)] ?? ''}
                        onChange={(e) => setGot((x) => ({ ...x, [String(it.item_id)]: e.target.value }))}
                      />
                    ) : it.received_qty == null ? (
                      '—'
                    ) : (
                      <span className={cn(it.received_qty < it.quantity && 'font-semibold text-warning')}>{num(it.received_qty)}</span>
                    )}
                  </TableCell>
                )}
                <TableCell>{it.exp_date ? `HSD ${it.exp_date}` : '—'}</TableCell>
                <TableCell>
                  {canEdit ? (
                    <Input
                      aria-label={`Ghi chú dòng ${i + 1}`}
                      className="h-7"
                      value={lineNotes[String(it.item_id)] ?? ''}
                      onChange={(e) => setLineNotes((x) => ({ ...x, [String(it.item_id)]: e.target.value }))}
                    />
                  ) : (
                    it.note
                  )}
                </TableCell>
              </TableRow>
            ))}
          </TableBody>
          <TableFooter>
            <TableRow>
              <TableCell className="text-center">{num(items.length)}</TableCell>
              <TableCell colSpan={3} />
              <TableCell className="text-right">{num(t.total_quantity)}</TableCell>
              <TableCell colSpan={kt ? 3 : 2} />
            </TableRow>
          </TableFooter>
        </DataTable>
      </Section>

      <AskDialog options={ask?.options ?? null} onClose={() => setAsk(null)} onConfirm={(a) => (ask ? confirm(ask, a) : Promise.resolve())} />
    </>
  )
}

function Info({ label, wide, children }: { label: string; wide?: boolean; children: ReactNode }) {
  return (
    <div className={cn('flex flex-col', wide && 'col-span-2')}>
      <dt className="text-xs text-muted-foreground">{label}</dt>
      <dd className="font-medium">{children}</dd>
    </div>
  )
}
