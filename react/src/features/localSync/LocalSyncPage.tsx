// [2026-12-31 Võ Hoàng] Màn "Hộp thư và đối soát" của shop chế độ local (website ghi đơn gốc) — thay việc xem đường dẫn REST ở sổ tay
// SO-TAY-CHUYEN-SHOP-LOCAL.md §4: hộp thư đi gửi kế toán (gửi ngay, gửi lại dòng hỏng), đối soát đêm (mã + giải thích), hàng chờ xem phiếu
// BH10 bán quá tồn (đánh dấu đã xem). Quyền: quản trị shop / quản trị mạng — máy chủ chặn 403, màn hiện đúng câu của máy chủ (đóng góp)
import { useState } from 'react'
import { toast } from 'sonner'
import { Eye, Play, RotateCcw, Send } from 'lucide-react'
import type { OutboxItem, OutboxStatus, ReviewStatusFilter, StockReview } from '@/api/localSync'
import {
  useLocalSyncRefresh, useMarkReviewSeen, useOutbox, useReconcile, useReplayOutbox, useRunOutbox, useRunReconcile, useStockReviews,
} from '@/api/hooks/localSync'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { localBusinessDate } from '@/core/businessDate'
import { cn } from '@/lib/utils'
import { ConfirmDialog } from '@/shared/overlay/ConfirmDialog'
import { RefreshButton } from '@/shared/ui/actions'
import { DateInput } from '@/shared/ui/date'
import { DataTable, Empty, EmptyRow, PageShell, Section, Select } from '@/shared/ui/page'
import { PageState } from '@/shared/ui/states'
import {
  LEVEL_LABEL, OUTBOX_HINT, OUTBOX_LABEL, OUTBOX_TONE, issueGroups, issueSummary, outboxCounts, outboxReason, outboxView, qty, shortDate,
  shortTime, type IssueGroup, type Level, type OutboxView, type Tone,
} from './localSyncRows'

const TONE: Record<Tone, string> = {
  bad: 'border-transparent bg-destructive/10 text-destructive',
  warn: 'border-transparent bg-warning/20 text-foreground',
  good: 'border-transparent bg-success/15 text-foreground',
  muted: '',
}
const LEVEL_TONE: Record<Level, Tone> = { error: 'bad', warning: 'warn', info: 'muted' }
const VIEWS: OutboxView[] = ['pending', 'waiting', 'sending', 'sent', 'dead']

function ToneBadge({ tone, children }: { tone: Tone; children: string }) {
  return <Badge variant="outline" data-tone={tone} className={cn(TONE[tone])}>{children}</Badge>
}

const errText = (e: unknown) => (e instanceof Error && e.message ? e.message : 'Website từ chối, thử lại sau.')

/* ── Hộp thư đi ─────────────────────────────────────────────────────────────────────────────────────────────────────────── */

function OutboxSection() {
  const [status, setStatus] = useState<OutboxStatus | ''>('')
  const query = useOutbox(status)
  const run = useRunOutbox()
  const replay = useReplayOutbox()
  const [confirm, setConfirm] = useState<OutboxItem | null>(null)
  const items = query.data?.items ?? []
  const counts = outboxCounts(query.data?.stats, items)

  function sendNow() {
    run.mutate(undefined, {
      onSuccess: (r) => toast.success(`Đã chạy gửi: ${r.sent} gửi được, ${r.waiting} chờ kế toán, ${r.retry} thử lại sau, ${r.dead} hỏng.`),
      onError: (e) => toast.error(errText(e)),
    })
  }

  function doReplay(item: OutboxItem) {
    setConfirm(null)
    replay.mutate(item.id, {
      onSuccess: () => toast.success(`Đơn ${item.refCode || item.refId} đã về hàng chờ gửi.`),
      onError: (e) => toast.error(errText(e)),
    })
  }

  return (
    <Section
      title="Hộp thư đi (đơn website gửi kế toán)"
      label="Hộp thư đi"
      actions={
        <>
          <label className="flex items-center gap-2 text-sm">
            Trạng thái
            <Select aria-label="Lọc trạng thái hộp thư" value={status} onChange={(e) => setStatus(e.target.value as OutboxStatus | '')}>
              <option value="">Tất cả</option>
              <option value="pending">Chờ gửi / chờ kế toán</option>
              <option value="sending">Đang gửi</option>
              <option value="sent">Đã gửi</option>
              <option value="dead">Hỏng</option>
            </Select>
          </label>
          <Button size="sm" onClick={sendNow} disabled={run.isPending}>
            <Send /> Gửi ngay
          </Button>
        </>
      }
      description="Cuối ngày mong muốn: không còn dòng chờ cũ, Hỏng = 0."
    >
      <PageState ready={!!query.data} error={query.error} errorTitle="Không tải được hộp thư đi" onRetry={() => void query.refetch()}>
        <div role="status" aria-label="Số dòng hộp thư" className="flex flex-wrap items-center gap-1.5">
          {VIEWS.map((v) => (
            <ToneBadge key={v} tone={counts[v] > 0 ? OUTBOX_TONE[v] : 'muted'}>{`${OUTBOX_LABEL[v]}: ${counts[v]}`}</ToneBadge>
          ))}
          {query.data?.stats.oldestPending && (
            <span className="text-xs text-muted-foreground">Dòng chờ lâu nhất từ {shortTime(query.data.stats.oldestPending)}</span>
          )}
        </div>
        {query.data && !query.data.transport && (
          <p className="text-sm text-destructive">Chưa có đường gửi kế toán (plugin cầu nối chưa bật) — dòng vẫn giữ, bán vẫn chạy; bật cầu nối thì tự gửi.</p>
        )}
        <DataTable framed={false}>
          <TableHeader>
            <TableRow>
              <TableHead>Đơn</TableHead>
              <TableHead>Trạng thái</TableHead>
              <TableHead className="text-right">Lần thử / chờ</TableHead>
              <TableHead>Lý do</TableHead>
              <TableHead>Ghi lúc</TableHead>
              <TableHead>Gửi lúc / hẹn lại</TableHead>
              <TableHead className="w-0" />
            </TableRow>
          </TableHeader>
          <TableBody>
            {items.length === 0 && <EmptyRow colSpan={7}>Không có dòng nào.</EmptyRow>}
            {items.map((item) => {
              const view = outboxView(item)
              return (
                <TableRow key={item.id} data-outbox={view}>
                  <TableCell className="font-medium">{item.refCode || item.refId}</TableCell>
                  <TableCell><ToneBadge tone={OUTBOX_TONE[view]}>{OUTBOX_LABEL[view]}</ToneBadge></TableCell>
                  <TableCell className="text-right tabular-nums">{`${item.attempts} / ${item.waits ?? 0}`}</TableCell>
                  <TableCell className="max-w-96 whitespace-normal break-words text-xs">{outboxReason(item)}</TableCell>
                  <TableCell className="whitespace-nowrap">{shortTime(item.createdAt)}</TableCell>
                  <TableCell className="whitespace-nowrap">{item.status === 'sent' ? shortTime(item.sentAt) : shortTime(item.nextAt)}</TableCell>
                  <TableCell>
                    {item.status === 'dead' && (
                      <Button size="sm" variant="outline" aria-label={`Gửi lại đơn ${item.refCode || item.refId}`} disabled={replay.isPending}
                        onClick={() => setConfirm(item)}>
                        <RotateCcw /> Gửi lại
                      </Button>
                    )}
                  </TableCell>
                </TableRow>
              )
            })}
          </TableBody>
        </DataTable>
        <ul className="grid gap-0.5 text-xs text-muted-foreground sm:grid-cols-2">
          {VIEWS.map((v) => <li key={v}><b>{OUTBOX_LABEL[v]}</b>: {OUTBOX_HINT[v]}</li>)}
        </ul>
      </PageState>
      <ConfirmDialog
        open={!!confirm}
        onOpenChange={(open) => !open && setConfirm(null)}
        title={`Gửi lại đơn ${confirm?.refCode || confirm?.refId || ''}?`}
        description="Dòng về hàng chờ gửi, số lần thử đếm lại từ đầu. Chỉ gửi lại khi đã sửa lý do kế toán từ chối."
        confirmLabel="Gửi lại"
        restoreFocus
        onConfirm={() => confirm && doReplay(confirm)}
      />
    </Section>
  )
}

/* ── Đối soát đêm ───────────────────────────────────────────────────────────────────────────────────────────────────────── */

function IssueBlock({ group }: { group: IssueGroup }) {
  const { code, info, rows, count } = group
  return (
    <article aria-label={info.label} data-code={code} className="rounded-lg border p-2.5">
      <div className="flex flex-wrap items-center gap-2">
        <ToneBadge tone={LEVEL_TONE[info.level]}>{LEVEL_LABEL[info.level]}</ToneBadge>
        <h3 className="font-semibold">{info.label}</h3>
        <code className="text-xs text-muted-foreground">{code}</code>
        <span className="ml-auto text-sm tabular-nums">{count} dòng</span>
      </div>
      <p className="mt-1 text-sm">Nghĩa là: {info.meaning}.</p>
      <p className="text-sm text-muted-foreground">Làm gì: {info.action}</p>
      {code === 'bh10_oversold' ? (
        <p className="mt-1 text-sm">Danh sách mã hàng ở khối "Phiếu BH10 bán quá tồn" bên dưới.</p>
      ) : (
        <ul className="mt-1 space-y-0.5 text-xs">
          {rows.map((row, i) => {
            const s = issueSummary(row)
            return (
              <li key={i}>
                {s.ref && <span className="font-medium">{s.ref}</span>}
                {s.ref && s.detail && ' — '}
                <span className="text-muted-foreground">{s.detail}</span>
              </li>
            )
          })}
          {count > rows.length && <li className="text-muted-foreground">… còn {count - rows.length} dòng nữa.</li>}
        </ul>
      )}
    </article>
  )
}

function ReconcileSection() {
  const query = useReconcile()
  const run = useRunReconcile()
  const [date, setDate] = useState(() => localBusinessDate())
  const last = query.data?.last ?? null
  const groups = issueGroups(last)

  function runNow() {
    run.mutate(date, {
      onSuccess: (r) => (r.ok ? toast.success(`Đối soát ${shortDate(r.date)}: không có lỗi.`) : toast.warning(`Đối soát ${shortDate(r.date)}: có mã mức lỗi — xem danh sách.`)),
      onError: (e) => toast.error(errText(e)),
    })
  }

  return (
    <Section
      title="Đối soát đêm"
      description="Tự chạy 02:00 cho ngày hôm trước (cầu nối quét phiếu BH10 trước khi kiểm). Đối soát ổn = không có mã mức Lỗi."
      actions={
        <>
          <DateInput label="Ngày đối soát" value={date} onChange={setDate} max={localBusinessDate()} className="w-40" />
          <Button size="sm" onClick={runNow} disabled={run.isPending || !date}>
            <Play /> Chạy đối soát
          </Button>
        </>
      }
    >
      <PageState
        ready={!!query.data}
        error={query.error}
        errorTitle="Không tải được kết quả đối soát"
        onRetry={() => void query.refetch()}
        empty={!last}
        emptyText="Chưa có lần đối soát nào."
      >
        {last && (
          <>
            <div role="status" aria-label="Kết quả đối soát" className="flex flex-wrap items-center gap-2 text-sm">
              <span>Ngày bán <b>{shortDate(last.date)}</b>, kiểm lúc {shortTime(last.checkedAt)}</span>
              <ToneBadge tone={last.ok ? 'good' : 'bad'}>{last.ok ? 'Ổn' : 'Có lỗi'}</ToneBadge>
            </div>
            {groups.length === 0 ? (
              <Empty>Không có mã lệch nào.</Empty>
            ) : (
              <div className="grid gap-2">{groups.map((g) => <IssueBlock key={g.code} group={g} />)}</div>
            )}
          </>
        )}
      </PageState>
    </Section>
  )
}

/* ── Phiếu BH10 bán quá tồn ────────────────────────────────────────────────────────────────────────────────────────────── */

function ReviewSection() {
  const [status, setStatus] = useState<ReviewStatusFilter>('pending')
  const query = useStockReviews(status)
  const seen = useMarkReviewSeen()
  const items = query.data?.items ?? []

  function markSeen(r: StockReview) {
    seen.mutate(r.reviewId, {
      onSuccess: () => toast.success(`Đã xem: ${r.sku} ở phiếu ${r.code}.`),
      onError: (e) => toast.error(errText(e)),
    })
  }

  return (
    <Section
      title="Phiếu BH10 bán quá tồn"
      description="Phiếu bán lập ở kế toán lúc website sập, chép về mà bán nhiều hơn tồn website: website vẫn ghi (tồn ra âm) và đưa vào đây chờ quản lý xem."
      actions={
        <label className="flex items-center gap-2 text-sm">
          Hiện
          <Select aria-label="Lọc dòng chờ xem" value={status} onChange={(e) => setStatus(e.target.value as ReviewStatusFilter)}>
            <option value="pending">Chờ xem</option>
            <option value="seen">Đã xem</option>
            <option value="all">Tất cả</option>
          </Select>
        </label>
      }
    >
      <PageState ready={!!query.data} error={query.error} errorTitle="Không tải được danh sách quá tồn" onRetry={() => void query.refetch()}>
        {query.data && !query.data.available ? (
          <Empty>Chưa có phiếu BH10 nào bán quá tồn (plugin cầu nối chưa ghi dòng nào).</Empty>
        ) : (
          <DataTable framed={false}>
            <TableHeader>
              <TableRow>
                <TableHead>Phiếu</TableHead>
                <TableHead>Mã hàng</TableHead>
                <TableHead>Tên hàng</TableHead>
                <TableHead>Kho</TableHead>
                <TableHead className="text-right">Bán</TableHead>
                <TableHead className="text-right">Tồn có</TableHead>
                <TableHead className="text-right">Tồn sau</TableHead>
                <TableHead>Phát hiện</TableHead>
                <TableHead className="w-0" />
              </TableRow>
            </TableHeader>
            <TableBody>
              {items.length === 0 && <EmptyRow colSpan={9}>{status === 'pending' ? 'Không còn dòng chờ xem.' : 'Không có dòng nào.'}</EmptyRow>}
              {items.map((r) => (
                <TableRow key={r.reviewId} data-review={r.status}>
                  <TableCell className="font-medium">{r.code}</TableCell>
                  <TableCell>{r.sku}</TableCell>
                  <TableCell className="max-w-64 whitespace-normal">{r.productName}</TableCell>
                  <TableCell>{r.warehouse}</TableCell>
                  <TableCell className="text-right tabular-nums">{qty(r.sold)}</TableCell>
                  <TableCell className="text-right tabular-nums">{qty(r.available)}</TableCell>
                  <TableCell className="text-right tabular-nums text-destructive">{qty(r.stockAfter)}</TableCell>
                  <TableCell className="whitespace-nowrap">{shortTime(r.detectedAt)}</TableCell>
                  <TableCell>
                    {r.status === 'pending' ? (
                      <Button size="sm" variant="outline" aria-label={`Đã xem ${r.sku} phiếu ${r.code}`} disabled={seen.isPending} onClick={() => markSeen(r)}>
                        <Eye /> Đã xem
                      </Button>
                    ) : (
                      <span className="whitespace-nowrap text-xs text-muted-foreground">Đã xem {shortTime(r.seenAt)}</span>
                    )}
                  </TableCell>
                </TableRow>
              ))}
            </TableBody>
          </DataTable>
        )}
      </PageState>
    </Section>
  )
}

export default function LocalSyncPage() {
  const { fetching, refresh } = useLocalSyncRefresh()
  return (
    <PageShell
      title="Hộp thư và đối soát"
      note="Shop bán chế độ local: website ghi đơn gốc rồi gửi kế toán qua hộp thư; đối soát đêm soát đơn ↔ sổ ↔ hộp thư ↔ số bill."
      actions={<RefreshButton fetching={fetching} onClick={() => void refresh()} />}
    >
      <OutboxSection />
      <ReconcileSection />
      <ReviewSection />
    </PageShell>
  )
}
