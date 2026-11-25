// [2026-11-25 Võ Hoàng] Màn "Nhật ký thay đổi" chuyển kho — thay modal #nhat-ky của trang pos-internal-transfers (đóng góp)
import { useState } from 'react'
import { ChevronDown, ChevronUp, Copy } from 'lucide-react'
import { toast } from 'sonner'
import type { TransferLogRow } from '@/api/khoChuyen'
import { useTransferLog } from '@/api/hooks/khoChuyen'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { cn } from '@/lib/utils'
import { RefreshButton } from '@/shared/ui/actions'
import { DataTable, PageShell } from '@/shared/ui/page'
import { PageState } from '@/shared/ui/states'
import { DIFF_LABEL, LOG_FILTERS, diffValues, logMatches, num, traceRows, type LogFilter } from './khoChuyen'

// Như modal cũ: nhật ký JSONL 10 ngày gần nhất (máy chủ định dạng sẵn: biểu tượng, tông màu, tiêu đề, chi tiết), lọc Tất cả / Từ
// HTsoft / Từ Shop / Cần chú ý (tông đỏ, hổ phách), mỗi dòng mở "Chi tiết": thay đổi trước → sau, dòng hàng, dấu vết HTsoft, bản
// ghi gốc (sao chép được).

const TONE: Record<string, string> = {
  red: 'bg-destructive/5 [&_h3]:text-destructive',
  green: '[&_h3]:text-success',
  amber: '[&_h3]:text-warning',
}

/** Thân nhật ký (dùng ở màn riêng và trong hộp "Nhật ký thay đổi" của màn phiếu chuyển kho). */
export function TransferLogPanel() {
  const log = useTransferLog()
  const [filter, setFilter] = useState<LogFilter>('all')
  const rows = (log.data?.rows ?? []).filter((r) => logMatches(r, filter))
  const days = log.data?.retention_days ?? 10
  return (
    <div className="flex min-w-0 flex-col gap-2">
      <div className="flex flex-wrap items-center gap-2">
        <div role="group" aria-label="Lọc nhật ký" className="flex flex-wrap gap-1">
          {LOG_FILTERS.map((f) => (
            <Button key={f.value} size="sm" variant={filter === f.value ? 'default' : 'outline'} aria-pressed={filter === f.value} onClick={() => setFilter(f.value)}>
              {f.label}
            </Button>
          ))}
        </div>
        <div className="ml-auto">
          <RefreshButton fetching={log.isFetching} onClick={() => void log.refetch()} />
        </div>
      </div>
      <PageState
        ready={!!log.data}
        error={log.error}
        errorTitle="Không tải được nhật ký"
        onRetry={() => void log.refetch()}
        loadingText="Đang tải nhật ký…"
        empty={rows.length === 0}
        emptyText={`Chưa có nhật ký nào${filter !== 'all' ? ' ở bộ lọc này' : ` trong ${days} ngày gần đây`}.`}
      >
        <ol className="flex flex-col divide-y rounded-lg border bg-card">
          {rows.map((r, i) => (
            <LogItem key={`${r.when_full ?? ''}-${r.code ?? ''}-${i}`} row={r} />
          ))}
        </ol>
      </PageState>
    </div>
  )
}

function LogItem({ row: r }: { row: TransferLogRow }) {
  const [open, setOpen] = useState(false)
  const meta = [
    r.pckcode ? ['Phiếu HTsoft', r.pckcode] : null,
    r.code ? ['Mã BT', r.code] : null,
    r.partner ? ['Nơi đối ứng', r.partner] : null,
  ].filter((x): x is string[] => !!x)
  return (
    <li className={cn('flex gap-3 p-3', TONE[r.tone ?? ''])}>
      <span aria-hidden className="w-6 shrink-0 text-center text-xl leading-tight">
        {r.icon}
      </span>
      <div className="min-w-0 flex-1">
        <h3 className="text-sm font-semibold">
          {r.title}{' '}
          {r.actor && (
            <Badge variant={r.actor === 'shop' ? 'secondary' : 'outline'} className={r.actor === 'shop' ? undefined : 'border-warning/40 text-warning'}>
              {r.actor_label}
            </Badge>
          )}
        </h3>
        <div className="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-muted-foreground">
          {r.direction_label && <Badge variant="outline">{r.direction_label}</Badge>}
          {meta.map(([k, v]) => (
            <span key={k}>
              {k} <strong className="text-foreground">{v}</strong>
            </span>
          ))}
        </div>
        {r.detail && <p className="mt-1 text-xs text-muted-foreground">{r.detail}</p>}
        <Button size="xs" variant="outline" className="mt-1" aria-expanded={open} onClick={() => setOpen(!open)}>
          {open ? <ChevronUp /> : <ChevronDown />} {open ? 'Thu gọn' : 'Chi tiết'}
        </Button>
        {open && <LogDetail row={r} />}
      </div>
      <time className="shrink-0 text-right text-xs whitespace-nowrap text-muted-foreground" title={r.when_full}>
        {r.when}
      </time>
    </li>
  )
}

function LogDetail({ row: r }: { row: TransferLogRow }) {
  const diff = r.diff ?? []
  const items = r.items ?? []
  const trace = traceRows(r.ht)
  const raw = JSON.stringify(r.raw ?? {}, null, 2)
  const reason = typeof r.raw?.reason === 'string' ? r.raw.reason : ''
  const totalQty = items.reduce((s, it) => s + (Number(it.qty) || 0), 0)
  return (
    <div className="mt-2 flex flex-col gap-2 rounded-lg border bg-background p-2 text-xs">
      {diff.length > 0 && (
        <section aria-label="Thay đổi">
          <h4 className="mb-1 font-semibold">Thay đổi ({diff.length})</h4>
          <DataTable>
            <TableHeader>
              <TableRow>
                <TableHead>Loại</TableHead>
                <TableHead>Mã hàng</TableHead>
                <TableHead>Tên hàng</TableHead>
                <TableHead className="text-right">Trước</TableHead>
                <TableHead className="text-right">Sau</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {diff.map((d, i) => {
                const [from, to] = diffValues(d)
                return (
                  <TableRow key={i}>
                    <TableCell className={cn('font-semibold', d.k === 'add' ? 'text-success' : d.k === 'remove' ? 'text-destructive' : 'text-warning')}>
                      {DIFF_LABEL[d.k ?? ''] ?? d.k ?? '?'}
                    </TableCell>
                    <TableCell>{d.sku}</TableCell>
                    <TableCell>{d.name}</TableCell>
                    <TableCell className="text-right text-muted-foreground line-through">{from}</TableCell>
                    <TableCell className="text-right font-semibold">{to}</TableCell>
                  </TableRow>
                )
              })}
            </TableBody>
          </DataTable>
        </section>
      )}
      {items.length > 0 && (
        <section aria-label="Dòng hàng">
          <h4 className="mb-1 font-semibold">
            Dòng hàng ({r.items_total || items.length} dòng · tổng SL {num(totalQty)})
          </h4>
          <DataTable>
            <TableHeader>
              <TableRow>
                <TableHead className="w-10">#</TableHead>
                <TableHead>Mã hàng</TableHead>
                <TableHead>Tên hàng</TableHead>
                <TableHead className="text-right">SL</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {items.map((it, i) => (
                <TableRow key={i}>
                  <TableCell>{i + 1}</TableCell>
                  <TableCell>{it.sku}</TableCell>
                  <TableCell>{it.name}</TableCell>
                  <TableCell className="text-right">{num(it.qty)}</TableCell>
                </TableRow>
              ))}
            </TableBody>
          </DataTable>
        </section>
      )}
      {trace.length > 0 && (
        <section aria-label="Dấu vết HTsoft">
          <h4 className="mb-1 font-semibold">Dấu vết HTsoft (nguyên nhân)</h4>
          <dl className="grid grid-cols-[max-content_1fr] gap-x-3 gap-y-0.5">
            {trace.map(([k, v]) => (
              <div key={k} className="contents">
                <dt className="text-muted-foreground">{k}</dt>
                <dd>{v}</dd>
              </div>
            ))}
          </dl>
        </section>
      )}
      {reason && (
        <section aria-label="Lý do">
          <h4 className="font-semibold">Lý do</h4>
          <p>{reason}</p>
        </section>
      )}
      {!diff.length && !items.length && !trace.length && <p className="text-muted-foreground">Bản ghi này chưa có chi tiết (ghi trước khi nâng cấp nhật ký).</p>}
      <section aria-label="Bản ghi gốc">
        <h4 className="flex items-center gap-2 font-semibold">
          Bản ghi gốc (JSONL)
          <Button
            size="xs"
            variant="link"
            onClick={() =>
              void navigator.clipboard
                ?.writeText(raw)
                .then(() => toast.success('Đã sao chép bản ghi.'))
                .catch(() => toast.error('Không sao chép được.'))
            }
          >
            <Copy /> Sao chép
          </Button>
        </h4>
        <pre className="max-h-56 overflow-auto rounded-md bg-muted p-2 text-xs break-all whitespace-pre-wrap">{raw}</pre>
      </section>
    </div>
  )
}

export default function TransferLogPage() {
  return (
    <PageShell title="Nhật ký thay đổi chuyển kho" note="Ghi lại việc đồng bộ & can thiệp từ HTsoft và thao tác của shop. Tự lưu tối đa 10 ngày gần nhất.">
      <TransferLogPanel />
    </PageShell>
  )
}
