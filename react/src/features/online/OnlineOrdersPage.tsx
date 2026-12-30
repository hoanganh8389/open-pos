// [2026-12-10 Võ Hoàng] NGHIEM-THU — NT-BH-109: màn "Đơn online" (tab ghim) — vòng đời Mới → Đã xác nhận → Đang giao → Hoàn tất | Huỷ theo loại; chi tiết: hội thoại, nhật ký, khiếu nại, yêu cầu của bot; lập tay; khách bom (đóng góp)
// [2026-12-25 10:25 AM Võ Hoàng] NGHIEM-THU — NT-BH-145 / 146 / 147: nút Sửa đơn (Mới / Đã xác nhận), dấu "Khách vừa …" + bộ lọc phản hồi chưa xem, mở chi tiết = đã xem;
//   cột Nguồn kèm fanpage / nhân viên trực page; nhật ký chia đơn (đóng góp)
import { useEffect, useMemo, useRef, useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { toast } from 'sonner'
import { formatVnd } from '@tgs/pos-core'
import { ApiError, api } from '@/api/client'
import { useBootstrap } from '@/application/useBootstrap'
import {
  useCancelOnline, useCreateOnline, useOnlineComplaint, useOnlineDetail, useOnlineFile, useOnlineNotice, useOnlineOrders, useOnlineRequest, useOnlineSeen,
  useOnlineStatus, useRescheduleOnline, useUpdateOnline, type CancelKind, type OnlineComplaint, type OnlineDetail, type OnlineFilter, type OnlineOrder, type OnlinePatch,
  type OnlineStatus,
} from '@/api/hooks/online'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { useCatalog } from '@/features/catalog/useCatalog'
import { useCart } from '@/features/cart/store'
import { activeTab, initialCart, openOnline } from '@/features/cart/cartLogic'
import { useTabPromotions } from '@/features/promotions/usePromotions'
import { SALES_TAB, pageTabs } from '@/features/sale/legacy/pageTabs'
import { RefreshButton } from '@/shared/ui/actions'
import { DataTable, EmptyRow, PageShell, Select } from '@/shared/ui/page'
import { PageState } from '@/shared/ui/states'
import { cn } from '@/lib/utils'
import {
  CANCEL_KIND_LABEL, COMPLAINT_KIND_LABEL, COMPLAINT_STATUS_LABEL, ONLINE_STATUS_LABEL, SENDER_LABEL, cancelKinds, eventText, onlineFill, onlineSubtotal,
  appointmentIso, appointmentText, canEdit, canReschedule, feedbackText, onlineStep, requestText, sourceText, STEP_LABELS, type OnlineStep, type StepAction,
} from './online'
import { onlineFocus, useOnlineFocus } from './onlineFocus'

const FILTERS: { value: OnlineFilter; label: string }[] = [
  { value: 'open', label: 'Đang mở (Mới / Đã xác nhận / Đang giao)' },
  { value: 'attention', label: 'Cần xử lý (yêu cầu / khiếu nại)' },
  { value: 'feedback', label: 'Khách phản hồi (chưa xem)' },
  { value: 'new', label: 'Mới' },
  { value: 'confirmed', label: 'Đã xác nhận' },
  { value: 'shipping', label: 'Đang giao' },
  { value: 'done', label: 'Hoàn tất' },
  { value: 'cancelled', label: 'Đã huỷ' },
  { value: 'any', label: 'Tất cả' },
]
const STATUS_TONE: Record<OnlineStatus, string> = {
  new: 'bg-amber-100 text-amber-800', confirmed: 'bg-sky-100 text-sky-800', shipping: 'bg-indigo-100 text-indigo-800',
  done: 'bg-emerald-100 text-emerald-800', cancelled: 'bg-red-100 text-red-800',
}
const hm = (iso: string) => new Date(iso).toLocaleString('vi-VN', { hour: '2-digit', minute: '2-digit', day: '2-digit', month: '2-digit' })
const errText = (e: unknown, fallback: string) => (e instanceof ApiError ? e.message : fallback)

export function BomTag({ count }: { count: number }) {
  if (count <= 0) return null
  return (
    <span className="ml-1 rounded bg-red-600 px-1.5 py-0.5 text-xs font-semibold text-white" title="Số lần khách (theo SĐT) không nhận đơn online đang giao — bom hàng">
      Đã bom {count} lần
    </span>
  )
}

/** Dấu đỏ "Khách vừa …" khi có phản hồi của khách chưa xem (mở chi tiết thì tắt). */
function FeedbackTag({ o }: { o: OnlineOrder }) {
  const text = feedbackText(o)
  if (!text) return null
  return <div className="mt-0.5 inline-block rounded bg-red-600 px-1.5 py-0.5 text-xs font-semibold text-white" title="Mở chi tiết để xem — dấu tự tắt">🔔 {text}</div>
}

function StatusTag({ o }: { o: OnlineOrder }) {
  return (
    <>
      <span className={cn('rounded px-1.5 py-0.5 text-xs', STATUS_TONE[o.status])}>
        {ONLINE_STATUS_LABEL[o.status]}{o.status === 'cancelled' && o.cancelKind ? ` · ${CANCEL_KIND_LABEL[o.cancelKind]}` : ''}
      </span>
      {o.orderCode && <div className="text-xs text-muted-foreground">{o.orderCode}</div>}
      {(o.openRequests ?? 0) > 0 && <div className="text-xs font-semibold text-amber-700">{o.openRequests} yêu cầu chờ duyệt</div>}
      {(o.openComplaints ?? 0) > 0 && <div className="text-xs font-semibold text-red-700">{o.openComplaints} khiếu nại</div>}
    </>
  )
}

/** Hoàn tất = mở hoá đơn điền sẵn trên màn bán; thanh toán xong mới ghi sổ và đơn online thành Hoàn tất. */
function useComplete() {
  const boot = useBootstrap().data
  const catalog = useCatalog()
  const openOnline = useCart((s) => s.openOnline)
  return {
    pending: catalog.isPending,
    run(o: OnlineOrder) {
      const r = onlineFill(o, catalog.data?.items ?? [], boot)
      if (!r.fill.lines.length) {
        toast.error(`Đơn ${o.code}: không mã hàng nào có trong danh mục máy bán (${r.missing.join(', ')}).`)
        return false
      }
      if (!openOnline(r.fill)) {
        toast.error('Đã mở đủ 10 hoá đơn — đóng bớt hoá đơn rồi Hoàn tất.')
        return false
      }
      pageTabs.activate(SALES_TAB)
      if (r.missing.length) toast.warning(`Không có trong danh mục máy bán, chưa đưa vào hoá đơn: ${r.missing.join(', ')}.`)
      if (o.paymentNotice?.amount) toast.info(`Khách báo đã chuyển khoản ${formatVnd(o.paymentNotice.amount)}${o.paymentNotice.transactionRef ? ` (mã ${o.paymentNotice.transactionRef})` : ''} — đối chiếu trước khi thu.`)
      toast.success(`Đã đưa đơn ${o.code} ra màn bán — kiểm hàng, khuyến mại rồi thanh toán để hoàn tất.`)
      return true
    },
  }
}

export default function OnlineOrdersPage() {
  const [filter, setFilter] = useState<OnlineFilter>('open')
  const [q, setQ] = useState('')
  const [openId, setOpenId] = useState<string | null>(null)
  const [cancelling, setCancelling] = useState<OnlineOrder | null>(null)
  const [rescheduling, setRescheduling] = useState<OnlineOrder | null>(null) // [2026-12-11 02:38 PM Võ Hoàng] NGHIEM-THU — NT-BH-114: Hẹn lại (đóng góp)
  const [creating, setCreating] = useState(false)
  const [bomOpen, setBomOpen] = useState(false)
  const list = useOnlineOrders(filter, q)
  const boot = useBootstrap().data
  const complete = useComplete()
  const status = useOnlineStatus()
  const rows = list.data?.rows ?? []
  const c = list.data?.counts
  // NT-BH-145: bấm "Xem" ở thông báo khách phản hồi → lọc "Khách phản hồi (chưa xem)".
  const focus = useOnlineFocus()
  useEffect(() => {
    // eslint-disable-next-line react-hooks/set-state-in-effect -- lệnh từ thông báo (kho ngoài React), nhận một lần mỗi cú bấm (cùng khuôn transferFocus)
    if (onlineFocus.take()) setFilter('feedback')
  }, [focus])

  async function step(o: OnlineOrder, to: 'confirmed' | 'shipping') {
    try {
      await status.mutateAsync({ id: o.id, to })
      toast.success(`Đơn ${o.code}: ${ONLINE_STATUS_LABEL[to]}.`)
    } catch (e) {
      toast.error(errText(e, 'Không đổi được trạng thái.'))
    }
  }

  return (
    <PageShell
      title="Đơn online"
      actions={
        <>
          <Button variant="outline" onClick={() => setBomOpen(true)}>Khách bom hàng</Button>
          <Button onClick={() => setCreating(true)}>Lập đơn tay</Button>
          <RefreshButton fetching={list.isFetching} onClick={() => void list.refetch()} />
        </>
      }
      filters={
        <>
          <Select aria-label="Trạng thái đơn online" value={filter} onChange={(e) => setFilter(e.target.value as OnlineFilter)}>
            {FILTERS.map((f) => (
              <option key={f.value} value={f.value}>{f.label}</option>
            ))}
          </Select>
          <Input aria-label="Tìm" className="w-64" placeholder="Mã đơn, SĐT, tên khách, tên sản phẩm" value={q} onChange={(e) => setQ(e.target.value)} />
          {c && (
            <span className="text-sm text-muted-foreground">
              Mới {c.new} · Đã xác nhận {c.confirmed} · Đang giao {c.shipping}
              {c.requests > 0 && <b className="text-amber-700"> · {c.requests} yêu cầu</b>}
              {c.complaints > 0 && <b className="text-red-700"> · {c.complaints} khiếu nại</b>}
              {c.feedback > 0 && (
                <button type="button" className="ml-1 font-semibold text-red-700 underline-offset-2 hover:underline" onClick={() => setFilter('feedback')}>
                  · {c.feedback} đơn khách phản hồi
                </button>
              )}
            </span>
          )}
        </>
      }
    >
      <PageState ready={!!list.data} error={list.error} errorTitle="Không tải được đơn online" onRetry={() => void list.refetch()} loadingText="Đang tải đơn online…" empty={false}>
        <DataTable>
          <TableHeader>
            <TableRow>
              <TableHead>Mã đơn</TableHead>
              <TableHead>Lúc đặt</TableHead>
              <TableHead>Nguồn</TableHead>
              <TableHead>Khách</TableHead>
              <TableHead>Địa chỉ giao</TableHead>
              <TableHead>Hàng</TableHead>
              <TableHead className="text-right" title="Giá cửa hàng − khuyến mại + phí ship (như chi tiết đơn)">Tạm tính</TableHead>
              <TableHead>Trạng thái</TableHead>
              <TableHead className="text-center">Thao tác</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {rows.length === 0 && <EmptyRow colSpan={9}>Không có đơn online nào.</EmptyRow>}
            {rows.map((o) => {
              const st = onlineStep(o)
              return (
                // [2026-12-24 09:14 AM Võ Hoàng] Góp ý 24/12: bấm đúp dòng mở Chi tiết, rê chuột thành bàn tay; bỏ dòng hướng dẫn đầu trang; ô tìm ghi thêm "tên sản phẩm" (đóng góp)
                <TableRow key={o.id} data-testid={`online-${o.code}`} className="cursor-pointer" title="Bấm đúp để xem chi tiết"
                  onDoubleClick={(e) => { if (!(e.target as HTMLElement).closest('button, a, input, select')) setOpenId(o.id) }}>
                  <TableCell className="font-medium">
                    <button type="button" className="text-primary underline-offset-2 hover:underline" onClick={() => setOpenId(o.id)}>{o.code}</button>
                  </TableCell>
                  <TableCell>{hm(o.createdAt)}</TableCell>
                  <TableCell className="max-w-40 whitespace-normal text-sm">{sourceText(o)}</TableCell>
                  <TableCell>
                    {o.customerName || '—'}<BomTag count={o.bomCount} />
                    <div className="text-xs text-muted-foreground">{o.phone}</div>
                  </TableCell>
                  <TableCell className="max-w-56 whitespace-normal" title={o.note ? `Ghi chú: ${o.note}` : undefined}>{o.address || 'Khách đến lấy'}</TableCell>
                  <TableCell className="max-w-72 whitespace-normal text-sm">
                    {o.lines.map((l) => `${l.name || l.sku} × ${l.qty}${l.unitName ? ` ${l.unitName}` : ''}`).join('; ')}
                  </TableCell>
                  <TableCell className="text-right"><EstimateCell o={o} /></TableCell>
                  <TableCell title={o.cancelReason ? `Lý do: ${o.cancelReason}` : undefined}>
                    <StatusTag o={o} />
                    <FeedbackTag o={o} />
                    {o.appointmentAt && canReschedule(o.status) && <div className="text-xs text-amber-700">{appointmentText(o.appointmentAt, o.appointmentNote)}</div>}
                  </TableCell>
                  <TableCell className="whitespace-nowrap text-center">
                    {/* [2026-12-17 Võ Hoàng] từng bước: chỉ nút bước tiếp theo; Hẹn lại / Huỷ ở trong Chi tiết (đóng góp) */}
                    {st.primary && (
                      <Button size="sm" className="mr-1" disabled={status.isPending || complete.pending}
                        onClick={() => { const a = st.primary!.action; if (a === 'complete') complete.run(o); else void step(o, a === 'confirm' ? 'confirmed' : 'shipping') }}>
                        {st.primary.label}
                      </Button>
                    )}
                    <Button size="sm" variant="outline" onClick={() => setOpenId(o.id)}>Chi tiết</Button>
                  </TableCell>
                </TableRow>
              )
            })}
          </TableBody>
        </DataTable>
      </PageState>
      {openId && <DetailDialog id={openId} onClose={() => setOpenId(null)} onCancel={(o) => setCancelling(o)} onReschedule={(o) => setRescheduling(o)} onComplete={(o) => { if (complete.run(o)) setOpenId(null) }} />}
      {cancelling && <CancelDialog order={cancelling} onClose={() => setCancelling(null)} />}
      {rescheduling && <RescheduleDialog order={rescheduling} onClose={() => setRescheduling(null)} />}
      {creating && <CreateDialog branch={boot?.branch.code ?? ''} onClose={() => setCreating(false)} />}
      {bomOpen && <BomDialog onClose={() => setBomOpen(false)} />}
    </PageShell>
  )
}

// ── Chi tiết ─────────────────────────────────────────────────────────────────────────────────────────────────────────────

function FileView({ onlineId, fileId, label }: { onlineId: string; fileId: string; label?: string }) {
  const [show, setShow] = useState(false)
  const f = useOnlineFile(onlineId, show ? fileId : null)
  if (!show) return <Button size="sm" variant="link" className="h-auto p-0" onClick={() => setShow(true)}>{label ?? 'Xem tệp'}</Button>
  if (!f.data) return <span className="text-xs text-muted-foreground">{f.error ? 'Không tải được tệp' : 'Đang tải…'}</span>
  if (!f.data.dataBase64) return f.data.sourceUrl ? <a className="text-primary underline" href={f.data.sourceUrl} target="_blank" rel="noreferrer">{f.data.fileName || 'Mở tệp'}</a> : <span>—</span>
  const src = `data:${f.data.contentType};base64,${f.data.dataBase64}`
  return f.data.contentType.startsWith('image/')
    ? <a href={src} target="_blank" rel="noreferrer"><img src={src} alt={f.data.fileName} className="max-h-48 max-w-full rounded border" /></a>
    : <a className="text-primary underline" href={src} download={f.data.fileName}>{f.data.fileName}</a>
}

/** Thanh bước Mới → Đã xác nhận → Đang giao → Hoàn tất + câu việc cần làm (đơn huỷ: chỉ dòng báo). */
function StepBar({ st }: { st: OnlineStep }) {
  if (st.index < 0) return <div className="rounded-lg bg-red-50 px-3 py-2 text-sm font-medium text-red-800">{st.hint}</div>
  return (
    <div className="grid gap-2 rounded-lg bg-muted/50 p-3">
      <ol className="flex items-center gap-1 text-xs sm:text-sm">
        {STEP_LABELS.map((label, i) => (
          <li key={label} className="flex flex-1 items-center gap-1">
            <span className={cn('flex size-6 shrink-0 items-center justify-center rounded-full border text-xs font-semibold',
              i < st.index ? 'border-emerald-600 bg-emerald-600 text-white' : i === st.index ? 'border-primary bg-primary text-primary-foreground' : 'bg-background text-muted-foreground')}>
              {i < st.index ? '✓' : i + 1}
            </span>
            <span className={cn('truncate', i === st.index ? 'font-semibold' : 'text-muted-foreground')}>{label}</span>
            {i < STEP_LABELS.length - 1 && <span className={cn('h-px flex-1', i < st.index ? 'bg-emerald-600' : 'bg-border')} />}
          </li>
        ))}
      </ol>
      {st.primary && <div className="text-sm"><span className="font-semibold">Việc cần làm: </span>{st.hint}</div>}
    </div>
  )
}

function DetailDialog({ id, onClose, onCancel, onReschedule, onComplete }: {
  id: string; onClose: () => void; onCancel: (o: OnlineOrder) => void; onReschedule: (o: OnlineOrder) => void; onComplete: (o: OnlineOrder) => void
}) {
  const d = useOnlineDetail(id)
  const status = useOnlineStatus()
  const o = d.data
  const [editing, setEditing] = useState(false)
  // NT-BH-145: mở chi tiết (và mỗi lần có phản hồi mới khi đang mở) → đánh dấu đã xem.
  const seen = useOnlineSeen()
  const marked = useRef(-1)
  const unseen = o?.unseen ?? 0
  useEffect(() => {
    if (!o || unseen <= 0 || marked.current === o.events.length) return
    marked.current = o.events.length
    seen.mutate({ id: o.id })
  }, [o, unseen, seen])
  async function step(to: 'confirmed' | 'shipping') {
    if (!o) return
    try { await status.mutateAsync({ id: o.id, to }); toast.success(`Đơn ${o.code}: ${ONLINE_STATUS_LABEL[to]}.`) } catch (e) { toast.error(errText(e, 'Không đổi được trạng thái.')) }
  }
  const st = o ? onlineStep(o) : null
  const run = (a: StepAction) => { if (!o) return; if (a === 'complete') onComplete(o); else void step(a === 'confirm' ? 'confirmed' : 'shipping') }
  return (
    <Dialog open onOpenChange={(v) => { if (!v) onClose() }}>
      <DialogContent className="max-h-[92vh] overflow-y-auto sm:max-w-5xl [&>*]:min-w-0">
        <DialogHeader>
          <DialogTitle className="flex flex-wrap items-center gap-2">Đơn online {o?.code ?? ''}{o && <StatusTag o={o} />}</DialogTitle>
          {o && (
            <DialogDescription>
              {sourceText(o)}{o.externalRef ? ` · mã bot ${o.externalRef}` : ''} · đặt {hm(o.createdAt)}
            </DialogDescription>
          )}
        </DialogHeader>
        {o && st && <StepBar st={st} />}
        <PageState ready={!!o} error={d.error} errorTitle="Không tải được đơn" onRetry={() => void d.refetch()} loadingText="Đang tải…" empty={false}>
          {o && <DetailBody o={o} />}
        </PageState>
        {/* [2026-12-17 Võ Hoàng] từng bước: việc phụ (Hẹn lại, Huỷ) chữ nhỏ bên trái; bên phải MỘT nút chính của bước tiếp theo (đóng góp) */}
        {o && st && (st.primary || st.cancelLabel) && (
          <DialogFooter className="items-center gap-2 border-t pt-3 sm:justify-between">
            <div className="flex flex-wrap gap-1">
              {canEdit(o.status) && <Button variant="outline" size="sm" onClick={() => setEditing(true)}>Sửa đơn</Button>}
              {st.canReschedule && <Button variant="ghost" size="sm" className="text-muted-foreground" onClick={() => onReschedule(o)}>Hẹn lại</Button>}
              {st.cancelLabel && <Button variant="ghost" size="sm" className="text-destructive" onClick={() => onCancel(o)}>{st.cancelLabel}</Button>}
            </div>
            <div className="flex flex-wrap justify-end gap-2">
              {st.alt && <Button variant="outline" size="lg" disabled={status.isPending} onClick={() => run(st.alt!.action)}>{st.alt.label}</Button>}
              {st.primary && <Button size="lg" className="min-w-44" disabled={status.isPending} onClick={() => run(st.primary!.action)}>{st.primary.label}</Button>}
            </div>
          </DialogFooter>
        )}
        {editing && o && <EditDialog order={o} onClose={() => setEditing(false)} />}
      </DialogContent>
    </Dialog>
  )
}

// ── Sửa đơn (NT-BH-145) ──────────────────────────────────────────────────────────────────────────────────────────────────
type EditLine = { sku: string; qty: number; name: string; unitName: string; price: number }

/** Shop sửa đơn Mới / Đã xác nhận: thông tin khách, giao, phí ship, dòng hàng — chỉ gửi trường đã đổi; bot được báo để nhắn khách. */
function EditDialog({ order, onClose }: { order: OnlineOrder; onClose: () => void }) {
  const catalog = useCatalog()
  const update = useUpdateOnline()
  const [name, setName] = useState(order.customerName)
  const [phone, setPhone] = useState(order.phone)
  const [address, setAddress] = useState(order.address)
  const [note, setNote] = useState(order.note)
  const [ship, setShip] = useState(String(Math.round(order.shipFee || 0)))
  const [lines, setLines] = useState<EditLine[]>(() => order.lines.map((l) => ({ ...l })))
  const bySku = useMemo(() => new Map((catalog.data?.items ?? []).map((p) => [p.sku, p])), [catalog.data])
  const cleanPhone = phone.replace(/[\s.-]/g, '')
  const shipFee = Number(ship.replace(/\D/g, '')) || 0
  const filled = lines.filter((l) => l.sku.trim())
  const unknown = filled.find((l) => !order.lines.some((x) => x.sku === l.sku.trim()) && !bySku.has(l.sku.trim()))
  const block = !/^0\d{9,10}$/.test(cleanPhone) ? 'SĐT 10–11 số, bắt đầu bằng 0.'
    : !filled.length ? 'Đơn phải còn ít nhất một mã hàng.'
      : unknown ? `Mã ${unknown.sku} không có trong danh mục máy bán.`
        : filled.some((l) => !(l.qty > 0)) ? 'Số lượng phải lớn hơn 0.' : null
  const nextLines = filled.map((l) => {
    const sku = l.sku.trim()
    const old = order.lines.find((x) => x.sku === sku)
    const p = bySku.get(sku)
    return { sku, name: old?.name || p?.name || l.name, unitName: old?.unitName || p?.unitName || l.unitName, qty: l.qty, price: old ? old.price : p?.price ?? 0 }
  })
  const patch: OnlinePatch = {}
  if (name.trim() !== order.customerName) patch.customerName = name.trim()
  if (cleanPhone !== order.phone) patch.phone = cleanPhone
  if (address.trim() !== order.address) patch.address = address.trim()
  if (note.trim() !== order.note) patch.note = note.trim()
  if (shipFee !== Math.round(order.shipFee || 0)) patch.shipFee = shipFee
  if (JSON.stringify(nextLines.map((l) => [l.sku, l.qty])) !== JSON.stringify(order.lines.map((l) => [l.sku, l.qty]))) patch.lines = nextLines
  const changed = Object.keys(patch).length > 0
  async function submit() {
    if (block || !changed) return
    try {
      await update.mutateAsync({ id: order.id, patch })
      toast.success(`Đã sửa đơn ${order.code} — bot sẽ báo khách.`)
      onClose()
    } catch (e) {
      toast.error(errText(e, 'Không sửa được đơn.'))
    }
  }
  const setLine = (i: number, p: Partial<EditLine>) => setLines((ls) => ls.map((l, k) => (k === i ? { ...l, ...p } : l)))
  return (
    <Dialog open onOpenChange={(v) => { if (!v) onClose() }}>
      <DialogContent className="sm:max-w-xl [&>*]:min-w-0">
        <DialogHeader>
          <DialogTitle>Sửa đơn {order.code}</DialogTitle>
          <DialogDescription>Sửa theo điện thoại với khách. Bot nhận nội dung sửa để nhắn khách. Đơn đang giao thì không sửa ở đây.</DialogDescription>
        </DialogHeader>
        <div className="grid gap-3">
          <div className="grid grid-cols-2 gap-3">
            <div className="grid gap-1"><Label htmlFor="ole-name">Tên khách</Label><Input id="ole-name" value={name} onChange={(e) => setName(e.target.value)} /></div>
            <div className="grid gap-1"><Label htmlFor="ole-phone">SĐT</Label><Input id="ole-phone" inputMode="tel" value={phone} onChange={(e) => setPhone(e.target.value)} /></div>
          </div>
          <div className="grid gap-1"><Label htmlFor="ole-address">Địa chỉ giao (trống = khách đến lấy)</Label><Input id="ole-address" value={address} onChange={(e) => setAddress(e.target.value)} /></div>
          <div className="grid grid-cols-[1fr_8rem] gap-3">
            <div className="grid gap-1"><Label htmlFor="ole-note">Ghi chú</Label><Input id="ole-note" value={note} onChange={(e) => setNote(e.target.value)} /></div>
            <div className="grid gap-1"><Label htmlFor="ole-ship">Phí ship</Label><Input id="ole-ship" inputMode="numeric" value={ship} onChange={(e) => setShip(e.target.value)} /></div>
          </div>
          <div className="grid gap-1">
            <Label>Hàng</Label>
            <datalist id="ole-skus">
              {(catalog.data?.items ?? []).slice(0, 2000).map((p) => <option key={p.sku} value={p.sku}>{p.name}</option>)}
            </datalist>
            {lines.map((l, i) => (
              <div key={i} className="grid grid-cols-[1fr_5rem_auto] items-center gap-2">
                <Input aria-label={`Mã hàng ${i + 1}`} list="ole-skus" placeholder="Mã hàng" value={l.sku} onChange={(e) => setLine(i, { sku: e.target.value })}
                  title={bySku.get(l.sku.trim())?.name ?? l.name} />
                <Input aria-label={`Số lượng ${i + 1}`} inputMode="numeric" value={String(l.qty)} onChange={(e) => setLine(i, { qty: Number(e.target.value.replace(/\D/g, '')) || 0 })} />
                <Button type="button" size="sm" variant="ghost" disabled={lines.length === 1} onClick={() => setLines((ls) => ls.filter((_, k) => k !== i))}>×</Button>
              </div>
            ))}
            <Button type="button" size="sm" variant="secondary" className="justify-self-start" onClick={() => setLines((ls) => [...ls, { sku: '', qty: 1, name: '', unitName: '', price: 0 }])}>+ Thêm dòng</Button>
          </div>
          {block && <p className="text-sm text-destructive" role="alert">{block}</p>}
        </div>
        <DialogFooter className="sm:flex-wrap">
          <Button variant="outline" onClick={onClose}>Đóng</Button>
          <Button disabled={update.isPending || !!block || !changed} onClick={() => void submit()}>Lưu sửa</Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}

// [2026-12-17 Võ Hoàng] NGHIEM-THU — đơn online: tạm tính bằng chính bảng giá + khuyến mại của màn bán (kênh như lúc Hoàn tất, cộng phí ship);
//   giá bot báo chỉ để đối chiếu, lệch thì tô vàng. Trước đây chỉ cộng SL × giá bot gửi, không có khuyến mại (đóng góp)
// [2026-12-17 Võ Hoàng] modal đơn online gọn lại (khách góp ý nhiều chữ, khó nhìn): việc cần chú ý lên đầu; trái = khách / giao / hàng / tiền,
//   phải = hội thoại + báo bot; nhật ký thu gọn (đóng góp)
/** Tạm tính của một đơn online — dùng chung cho cột danh sách và chi tiết (cùng số): giá cửa hàng + khuyến mại máy bán + phí ship. */
function useOnlineEstimate(o: OnlineOrder) {
  const boot = useBootstrap().data
  const catalog = useCatalog()
  const products = catalog.data?.items
  const built = useMemo(() => {
    const r = onlineFill(o, products ?? [], boot)
    return { tab: activeTab(openOnline(initialCart(0), r.fill, 0)), missing: products ? r.missing : [] }
  }, [o, products, boot])
  const promo = useTabPromotions(built.tab, products)
  const sale = promo.priced.lines.filter((l) => !l.gift)
  const gifts = promo.priced.lines.filter((l) => l.gift && l.qty > 0)
  const gross = built.tab.lines.reduce((s, l) => s + l.unitPrice * l.qty, 0)
  const total = promo.priced.totals.total
  const ship = Math.max(0, Math.round(o.shipFee || 0))
  return { ready: !!products && !promo.loading, tab: built.tab, missing: built.missing, sale, gifts, gross, discount: gross - total, total, ship, botTotal: onlineSubtotal(o) }
}

/** Cột Tạm tính ở danh sách: đúng số của chi tiết đơn. */
function EstimateCell({ o }: { o: OnlineOrder }) {
  const e = useOnlineEstimate(o)
  if (!e.ready) return <span className="text-muted-foreground">…</span>
  return (
    <span title={e.discount > 0 ? `Tiền hàng ${formatVnd(e.gross)} − khuyến mại ${formatVnd(e.discount)}${e.ship ? ` + ship ${formatVnd(e.ship)}` : ''}` : undefined}>
      {formatVnd(e.total + e.ship)}
    </span>
  )
}

function OnlineItems({ o }: { o: OnlineDetail }) {
  const e = useOnlineEstimate(o)
  const differs = e.ready && e.botTotal !== e.total
  const wait = (v: string) => (e.ready ? v : '…')
  return (
    <Card title={`Hàng (${e.tab.lines.length || o.lines.length})`}>
      {e.tab.lines.length > 0
        ? e.tab.lines.map((l) => <ItemRow key={l.lineId} name={l.product.name || l.product.sku} qty={l.qty} unit={l.unit} amount={l.unitPrice * l.qty} />)
        : o.lines.map((l, i) => <ItemRow key={i} name={l.name || l.sku} qty={l.qty} unit={l.unitName} amount={l.qty * l.price} />)}
      {e.gifts.map((g) => (
        <div key={g.lineId} className="flex items-baseline gap-2 text-sm text-emerald-700">
          <span className="min-w-0 flex-1 truncate" title={g.gift?.promoName}>🎁 Tặng: {g.name}</span>
          <span className="shrink-0">{g.qty}{g.unitName ? ` ${g.unitName}` : ''}</span>
          <span className="w-24 shrink-0 text-right">0</span>
        </div>
      ))}
      {e.missing.length > 0 && <div className="rounded bg-red-50 px-2 py-1 text-xs text-red-700">Không có trong danh mục máy bán: {e.missing.join(', ')}</div>}
      <div className="mt-1 grid gap-0.5 border-t pt-2">
        <MoneyRow label="Tiền hàng" value={formatVnd(e.gross)} />
        {(!e.ready || e.discount > 0) && <MoneyRow label="Khuyến mại" value={wait(`−${formatVnd(e.discount)}`)} tone="good" />}
        {e.ship > 0 && <MoneyRow label="Phí ship" value={formatVnd(e.ship)} />}
        <MoneyRow label="Tạm tính" value={wait(formatVnd(e.total + e.ship))} strong />
        <div className={cn('mt-1 flex justify-between rounded px-2 py-1 text-xs', differs ? 'bg-amber-100 text-amber-900' : 'bg-muted/60 text-muted-foreground')}>
          <span>{differs ? 'Bot báo khách khác giá cửa hàng' : 'Bot báo khách'} (tiền hàng)</span><span>{formatVnd(e.botTotal)}</span>
        </div>
      </div>
    </Card>
  )
}

function Card({ title, children, className }: { title: string; children: React.ReactNode; className?: string }) {
  return (
    <section className={cn('grid gap-1.5 rounded-lg border p-3', className)}>
      <h3 className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">{title}</h3>
      {children}
    </section>
  )
}

function ItemRow({ name, qty, unit, amount }: { name: string; qty: number; unit?: string; amount: number }) {
  return (
    <div className="flex items-baseline gap-2 text-sm">
      <span className="min-w-0 flex-1 truncate" title={name}>{name}</span>
      <span className="shrink-0 text-muted-foreground">{qty}{unit ? ` ${unit}` : ''}</span>
      <span className="w-24 shrink-0 text-right tabular-nums">{formatVnd(amount)}</span>
    </div>
  )
}

function MoneyRow({ label, value, strong, tone }: { label: string; value: string; strong?: boolean; tone?: 'good' }) {
  return (
    <div className={cn('flex justify-between tabular-nums', strong ? 'text-base font-semibold' : 'text-sm', tone === 'good' && 'text-emerald-700')}>
      <span className={strong ? '' : 'text-muted-foreground'}>{label}</span><span>{value}</span>
    </div>
  )
}

function DetailBody({ o }: { o: OnlineDetail }) {
  const pay = o.paymentNotice
  const openReq = o.requests.filter((r) => r.status === 'open')
  const openComplaints = o.complaints.filter((c) => c.status !== 'resolved')
  const doneComplaints = o.complaints.filter((c) => c.status === 'resolved')
  return (
    <div className="grid gap-3">
      {/* Việc cần chú ý */}
      {o.cancelReason && <div className="rounded-lg border border-red-300 bg-red-50 px-3 py-2 text-sm text-red-800">Lý do huỷ: {o.cancelReason}</div>}
      {o.appointmentAt && <div className="rounded-lg border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900">{appointmentText(o.appointmentAt, o.appointmentNote)}</div>}
      {openReq.length > 0 && (
        <Card title="Khách xin sửa / huỷ — chờ duyệt" className="border-amber-300">
          {openReq.map((r) => <RequestRow key={r.id} id={r.id} text={requestText(r)} at={r.createdAt} />)}
        </Card>
      )}
      {openComplaints.length > 0 && (
        <Card title="Khiếu nại" className="border-red-300">
          {openComplaints.map((c) => <ComplaintRow key={c.id} onlineId={o.id} c={c} />)}
        </Card>
      )}

      <div className="grid gap-3 md:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
        <div className="grid content-start gap-3">
          <Card title="Khách">
            <div className="text-base font-semibold">{o.customerName || 'Khách online'}<BomTag count={o.bomCount} /></div>
            <div className="text-sm tabular-nums">{o.phone}</div>
            <div className="text-sm"><span className="text-muted-foreground">Giao: </span>{o.address || 'Khách đến lấy'}</div>
            {o.note && <div className="whitespace-pre-wrap rounded bg-muted/60 px-2 py-1 text-sm">{o.note}</div>}
          </Card>
          <OnlineItems o={o} />
          {pay && (
            <Card title="Khách báo đã chuyển khoản" className="border-sky-300">
              <div className="text-sm">
                <b>{pay.amount ? formatVnd(pay.amount) : ''}</b>{pay.transactionRef ? ` · mã GD ${pay.transactionRef}` : ''}{pay.note ? ` · ${pay.note}` : ''}
              </div>
              <div className="text-xs text-muted-foreground">Đối chiếu trước khi thu lúc Hoàn tất.</div>
              {pay.fileId && <FileView onlineId={o.id} fileId={pay.fileId} label="Xem ảnh chuyển khoản" />}
            </Card>
          )}
        </div>

        <div className="grid content-start gap-3">
          <Card title={`Hội thoại (${o.messages.length})`}>
            {o.messages.length === 0 && <p className="text-sm text-muted-foreground">Bot chưa gửi đoạn hội thoại.</p>}
            {o.messages.length > 0 && (
              <div className="grid max-h-72 gap-1.5 overflow-y-auto">
                {o.messages.map((m) => (
                  <div key={m.id} className={cn('max-w-[90%] rounded-lg px-2 py-1 text-sm', m.sender === 'customer' ? 'justify-self-start bg-muted' : 'justify-self-end bg-sky-50')}>
                    <div className="text-xs text-muted-foreground">{SENDER_LABEL[m.sender] ?? m.sender} · {hm(m.at)}</div>
                    {m.text && <div className="whitespace-pre-wrap">{m.text}</div>}
                    {m.file && <FileView onlineId={o.id} fileId={m.file.id} label={`Xem ${m.file.fileName ?? 'ảnh'}`} />}
                  </div>
                ))}
              </div>
            )}
          </Card>
          {o.status !== 'done' && o.status !== 'cancelled' && <NoticeBox o={o} />}
          {doneComplaints.length > 0 && (
            <Card title="Khiếu nại đã xử lý">{doneComplaints.map((c) => <ComplaintRow key={c.id} onlineId={o.id} c={c} />)}</Card>
          )}
          <details className="rounded-lg border px-3 py-2 text-xs text-muted-foreground">
            <summary className="cursor-pointer select-none font-semibold uppercase tracking-wide">Nhật ký ({o.events.length})</summary>
            <ul className="mt-1 grid gap-0.5">{o.events.map((e) => <li key={e.id}>{hm(e.at)} · {eventText(e)}</li>)}</ul>
          </details>
        </div>
      </div>
    </div>
  )
}

function RequestRow({ id, text, at }: { id: string; text: string; at: string }) {
  const resolve = useOnlineRequest()
  async function act(accept: boolean) {
    try { await resolve.mutateAsync({ requestId: id, accept }); toast.success(accept ? 'Đã duyệt yêu cầu.' : 'Đã từ chối yêu cầu.') } catch (e) { toast.error(errText(e, 'Không xử lý được yêu cầu.')) }
  }
  return (
    <div className="flex flex-wrap items-center gap-2 rounded border border-amber-300 bg-amber-50 p-2 text-sm">
      <span className="flex-1">{hm(at)} · {text}</span>
      <Button size="sm" disabled={resolve.isPending} onClick={() => void act(true)}>Duyệt</Button>
      <Button size="sm" variant="outline" disabled={resolve.isPending} onClick={() => void act(false)}>Từ chối</Button>
    </div>
  )
}

function ComplaintRow({ onlineId, c }: { onlineId: string; c: OnlineComplaint }) {
  const [result, setResult] = useState(c.result ?? '')
  const upd = useOnlineComplaint()
  async function set(status: OnlineComplaint['status']) {
    if (status === 'resolved' && result.trim().length < 3) { toast.error('Ghi kết quả xử lý trước khi chốt xong.'); return }
    try { await upd.mutateAsync({ complaintId: c.id, status, result: result.trim() || undefined }); toast.success('Đã cập nhật khiếu nại.') } catch (e) { toast.error(errText(e, 'Không cập nhật được khiếu nại.')) }
  }
  return (
    <div className={cn('grid gap-1 rounded border p-2 text-sm', c.status === 'resolved' ? 'bg-muted/40' : 'border-red-300 bg-red-50')}>
      <div><b>{COMPLAINT_KIND_LABEL[c.kind] ?? c.kind}</b> · {hm(c.createdAt)} · {COMPLAINT_STATUS_LABEL[c.status]}</div>
      <div className="whitespace-pre-wrap">{c.content}</div>
      <div className="flex flex-wrap gap-2">{c.fileIds.map((f, i) => <FileView key={f} onlineId={onlineId} fileId={f} label={`Ảnh ${i + 1}`} />)}</div>
      {c.status === 'resolved' ? <div className="text-emerald-700">Kết quả: {c.result}</div> : (
        <div className="flex flex-wrap items-center gap-2">
          <Input aria-label="Kết quả xử lý" className="min-w-56 flex-1" placeholder="Kết quả (đổi / trả hàng làm ở màn Trả hàng)" value={result} onChange={(e) => setResult(e.target.value)} />
          {c.status === 'new' && <Button size="sm" variant="secondary" disabled={upd.isPending} onClick={() => void set('processing')}>Đang xử lý</Button>}
          <Button size="sm" disabled={upd.isPending} onClick={() => void set('resolved')}>Xong</Button>
        </div>
      )}
    </div>
  )
}

// [2026-12-17 Võ Hoàng] nhắn khách qua bot: CHỈ chọn câu mẫu có sẵn (không gõ tự do — tránh nhân viên nhắn bừa); câu hết hàng chọn mặt hàng
//   từ chính đơn; bấm Gửi thì xem lại đúng câu khách nhận rồi mới gửi. Tin ghi tên người gửi trong nhật ký đơn (đóng góp)
type NoticeTopic = 'info' | 'out_of_stock' | 'delay'
const NOTICE_TEMPLATES: { key: string; topic: NoticeTopic; label: string; text: (item: string) => string; needsItem?: boolean }[] = [
  { key: 'prep', topic: 'info', label: 'Đang chuẩn bị hàng', text: () => 'Dạ shop đã nhận đơn và đang chuẩn bị hàng cho anh/chị ạ.' },
  { key: 'call', topic: 'info', label: 'Gọi khách chưa được', text: () => 'Dạ shop gọi anh/chị chưa được, shop sẽ gọi lại sau ít phút ạ.' },
  { key: 'oos', topic: 'out_of_stock', label: 'Hết một mặt hàng', needsItem: true, text: (item) => `Dạ shop xin lỗi, sản phẩm ${item} hiện tạm hết hàng. Anh/chị có muốn đổi sang sản phẩm khác hoặc bỏ sản phẩm này không ạ?` },
  { key: 'late', topic: 'delay', label: 'Giao trễ', text: () => 'Dạ đơn của anh/chị sẽ giao chậm hơn dự kiến, shop xin lỗi và sẽ giao sớm nhất có thể ạ.' },
]

/** Shop nhắn khách qua bot: chọn câu mẫu (hết hàng thì chọn mặt hàng trong đơn) → xem lại → gửi. */
function NoticeBox({ o }: { o: OnlineDetail }) {
  const [key, setKey] = useState<string | null>(null)
  const [item, setItem] = useState('')
  const notice = useOnlineNotice()
  const tpl = NOTICE_TEMPLATES.find((t) => t.key === key) ?? null
  const items = [...new Set(o.lines.map((l) => l.name || l.sku))]
  const ready = !!tpl && (!tpl.needsItem || !!item)
  const text = tpl && ready ? tpl.text(item) : ''
  async function send() {
    if (!tpl || !text) return
    try { await notice.mutateAsync({ id: o.id, text, topic: tpl.topic }); setKey(null); setItem(''); toast.success('Đã gửi — bot sẽ nhắn khách.') } catch (e) { toast.error(errText(e, 'Không gửi được.')) }
  }
  return (
    <Card title="Nhắn khách qua bot">
      <div className="flex flex-wrap gap-1.5">
        {NOTICE_TEMPLATES.map((t) => (
          <Button key={t.key} size="sm" variant={key === t.key ? 'default' : 'outline'} onClick={() => { setKey(key === t.key ? null : t.key); setItem('') }}>{t.label}</Button>
        ))}
      </div>
      {tpl?.needsItem && (
        <Select aria-label="Mặt hàng hết" value={item} onChange={(e) => setItem(e.target.value)}>
          <option value="">— Chọn mặt hàng hết —</option>
          {items.map((x) => <option key={x} value={x}>{x}</option>)}
        </Select>
      )}
      {ready && (
        <div className="grid gap-2 rounded-lg border border-sky-300 bg-sky-50 p-2 text-sm">
          <div>Khách sẽ nhận được đúng câu này:</div>
          <div className="rounded bg-background px-2 py-1 italic">“{text}”</div>
          <div className="flex justify-end gap-2">
            <Button size="sm" variant="outline" onClick={() => { setKey(null); setItem('') }}>Thôi</Button>
            <Button size="sm" disabled={notice.isPending} onClick={() => void send()}>Gửi cho khách</Button>
          </div>
        </div>
      )}
    </Card>
  )
}

// ── Huỷ ──────────────────────────────────────────────────────────────────────────────────────────────────────────────────

const QUICK_REASONS: Record<CancelKind, string[]> = {
  customer: ['Khách đổi ý', 'Khách đặt nhầm', 'Khách mua chỗ khác'],
  bom: ['Khách không nghe máy', 'Khách từ chối nhận hàng', 'Sai địa chỉ, không liên lạc được'],
  shop: ['Hết hàng', 'Không giao được khu vực này'],
}
const KIND_NOTE: Record<CancelKind, string> = {
  customer: 'Khách huỷ trước khi giao — không tính bom.',
  bom: 'Khách không nhận hàng — SĐT này bị tính thêm 1 lần bom.',
  shop: 'Shop không bán được đơn này — không tính bom.',
}

// [2026-12-11 02:38 PM Võ Hoàng] NGHIEM-THU — NT-BH-114: Hẹn lại — giờ hẹn (sau lúc này) + ghi chú; đơn giữ trạng thái, bot nhận sự kiện để nhắn khách; không tính bom (đóng góp)
const pad = (n: number) => String(n).padStart(2, '0')
/** Date → giá trị ô datetime-local theo giờ máy. */
const localInput = (d: Date) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`

function RescheduleDialog({ order, onClose }: { order: OnlineOrder; onClose: () => void }) {
  const prev = order.appointmentAt ? new Date(order.appointmentAt) : null
  const [at, setAt] = useState(() => localInput(prev && prev.getTime() > Date.now() ? prev : new Date(Date.now() + 60 * 60_000)))
  const [note, setNote] = useState(order.appointmentNote ?? '')
  const reschedule = useRescheduleOnline()
  const parsed = appointmentIso(at)
  const block = 'error' in parsed ? parsed.error : null
  async function submit() {
    if ('error' in parsed) return
    try {
      await reschedule.mutateAsync({ id: order.id, at: parsed.iso, note: note.trim() })
      toast.success(`Đơn ${order.code}: ${appointmentText(parsed.iso)} — bot sẽ báo khách.`)
      onClose()
    } catch (e) {
      toast.error(errText(e, 'Không hẹn lại được đơn online.'))
    }
  }
  return (
    <Dialog open onOpenChange={(o) => { if (!o) onClose() }}>
      <DialogContent className="sm:max-w-md [&>*]:min-w-0">
        <DialogHeader>
          <DialogTitle>Hẹn lại đơn {order.code}</DialogTitle>
          <DialogDescription>
            {order.customerName || 'Khách'} · {order.phone} · {ONLINE_STATUS_LABEL[order.status]}. Đơn giữ trạng thái; bot nhận giờ hẹn để nhắn khách.
            {prev && <> Hẹn trước: {appointmentText(order.appointmentAt, order.appointmentNote)}.</>}
          </DialogDescription>
        </DialogHeader>
        <div className="grid gap-2">
          <Label htmlFor="online-reschedule-at">Giờ hẹn</Label>
          <Input id="online-reschedule-at" type="datetime-local" autoFocus value={at} onChange={(e) => setAt(e.target.value)} />
          <Label htmlFor="online-reschedule-note">Ghi chú</Label>
          <Input id="online-reschedule-note" maxLength={500} placeholder="Vd: khách bận, gọi lại chiều" value={note} onChange={(e) => setNote(e.target.value)} />
          {block && <p className="text-sm text-destructive" role="alert">{block}</p>}
        </div>
        <DialogFooter className="sm:flex-wrap">
          <Button variant="outline" onClick={onClose}>Đóng</Button>
          <Button disabled={reschedule.isPending || !!block} onClick={() => void submit()}>Hẹn lại</Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}

function CancelDialog({ order, onClose }: { order: OnlineOrder; onClose: () => void }) {
  const kinds = cancelKinds(order.status)
  const [kind, setKind] = useState<CancelKind>(kinds[0] ?? 'shop')
  const [reason, setReason] = useState('')
  const cancel = useCancelOnline()
  const block = reason.trim().length < 3 ? 'Nhập lý do huỷ (ít nhất 3 ký tự).' : null
  async function submit() {
    if (block) return
    try {
      await cancel.mutateAsync({ id: order.id, kind, reason: reason.trim() })
      toast.success(`Đã huỷ đơn online ${order.code} (${CANCEL_KIND_LABEL[kind]}).`)
      onClose()
    } catch (e) {
      toast.error(errText(e, 'Không huỷ được đơn online.'))
    }
  }
  return (
    <Dialog open onOpenChange={(o) => { if (!o) onClose() }}>
      <DialogContent className="sm:max-w-md [&>*]:min-w-0">
        <DialogHeader>
          <DialogTitle>Huỷ đơn {order.code}</DialogTitle>
          <DialogDescription>{order.customerName || 'Khách'} · {order.phone} · {ONLINE_STATUS_LABEL[order.status]}. Không lên sổ.</DialogDescription>
        </DialogHeader>
        <div className="grid gap-2">
          <div className="flex flex-wrap gap-1" role="radiogroup" aria-label="Loại huỷ">
            {kinds.map((k) => (
              <Button key={k} type="button" size="sm" role="radio" aria-checked={kind === k} variant={kind === k ? 'default' : 'outline'} onClick={() => setKind(k)}>
                {CANCEL_KIND_LABEL[k]}
              </Button>
            ))}
          </div>
          <p className={cn('text-sm', kind === 'bom' ? 'text-destructive' : 'text-muted-foreground')}>{KIND_NOTE[kind]}</p>
          <Label htmlFor="online-cancel-reason">Lý do huỷ</Label>
          <Input id="online-cancel-reason" autoFocus value={reason} onChange={(e) => setReason(e.target.value)} />
          <div className="flex flex-wrap gap-1">
            {QUICK_REASONS[kind].map((r) => (
              <Button key={r} type="button" size="sm" variant="secondary" onClick={() => setReason(r)}>{r}</Button>
            ))}
          </div>
          {block && reason && <p className="text-sm text-destructive" role="alert">{block}</p>}
        </div>
        <DialogFooter className="sm:flex-wrap">
          <Button variant="outline" onClick={onClose}>Đóng</Button>
          <Button variant="destructive" disabled={cancel.isPending || !!block} onClick={() => void submit()}>Huỷ đơn</Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}

// ── Lập tay ──────────────────────────────────────────────────────────────────────────────────────────────────────────────

type DraftLine = { sku: string; qty: number }

function CreateDialog({ branch, onClose }: { branch: string; onClose: () => void }) {
  const catalog = useCatalog()
  const create = useCreateOnline()
  const [name, setName] = useState('')
  const [phone, setPhone] = useState('')
  const [address, setAddress] = useState('')
  const [note, setNote] = useState('')
  const [lines, setLines] = useState<DraftLine[]>([{ sku: '', qty: 1 }])
  const bySku = useMemo(() => new Map((catalog.data?.items ?? []).map((p) => [p.sku, p])), [catalog.data])
  const cleanPhone = phone.replace(/[\s.-]/g, '')
  const filled = lines.filter((l) => l.sku.trim())
  const block = !/^0\d{9,10}$/.test(cleanPhone) ? 'SĐT 10–11 số, bắt đầu bằng 0.'
    : !filled.length ? 'Thêm ít nhất một mã hàng.'
      : filled.find((l) => !bySku.has(l.sku.trim())) ? `Mã ${filled.find((l) => !bySku.has(l.sku.trim()))!.sku} không có trong danh mục máy bán.`
        : filled.some((l) => !(l.qty > 0)) ? 'Số lượng phải lớn hơn 0.'
          : !branch ? 'Máy bán chưa có chi nhánh.' : null
  async function submit() {
    if (block) return
    try {
      const o = await create.mutateAsync({
        branch, customerName: name.trim(), phone: cleanPhone, address: address.trim(), note: note.trim(), shipFee: 0,
        lines: filled.map((l) => { const p = bySku.get(l.sku.trim())!; return { sku: p.sku, name: p.name, unitName: p.unitName, qty: l.qty, price: p.price } }),
      })
      toast.success(`Đã lập đơn online ${o.code}.`)
      if (o.bomCount > 0) toast.warning(`SĐT ${o.phone} đã bom hàng ${o.bomCount} lần.`)
      onClose()
    } catch (e) {
      toast.error(errText(e, 'Không lập được đơn.'))
    }
  }
  const setLine = (i: number, patch: Partial<DraftLine>) => setLines((ls) => ls.map((l, k) => (k === i ? { ...l, ...patch } : l)))
  return (
    <Dialog open onOpenChange={(o) => { if (!o) onClose() }}>
      <DialogContent className="sm:max-w-lg [&>*]:min-w-0">
        <DialogHeader>
          <DialogTitle>Lập đơn online tay</DialogTitle>
          <DialogDescription>Nhập tay đơn khách đặt (dùng khi bot chưa nối). Không giữ tồn, không ghi sổ — ghi sổ lúc Hoàn tất.</DialogDescription>
        </DialogHeader>
        <div className="grid gap-3">
          <div className="grid grid-cols-2 gap-3">
            <div className="grid gap-1"><Label htmlFor="ol-name">Tên khách</Label><Input id="ol-name" autoFocus value={name} onChange={(e) => setName(e.target.value)} /></div>
            <div className="grid gap-1"><Label htmlFor="ol-phone">SĐT</Label><Input id="ol-phone" inputMode="tel" value={phone} onChange={(e) => setPhone(e.target.value)} /></div>
          </div>
          <div className="grid gap-1"><Label htmlFor="ol-address">Địa chỉ giao (trống = khách đến lấy)</Label><Input id="ol-address" value={address} onChange={(e) => setAddress(e.target.value)} /></div>
          <div className="grid gap-1"><Label htmlFor="ol-note">Ghi chú</Label><Input id="ol-note" value={note} onChange={(e) => setNote(e.target.value)} /></div>
          <div className="grid gap-1">
            <Label>Hàng</Label>
            <datalist id="ol-skus">
              {(catalog.data?.items ?? []).slice(0, 2000).map((p) => <option key={p.sku} value={p.sku}>{p.name}</option>)}
            </datalist>
            {lines.map((l, i) => (
              <div key={i} className="grid grid-cols-[1fr_5rem_auto] items-center gap-2">
                <Input aria-label={`Mã hàng ${i + 1}`} list="ol-skus" placeholder="Mã hàng" value={l.sku} onChange={(e) => setLine(i, { sku: e.target.value })}
                  title={bySku.get(l.sku.trim())?.name} />
                <Input aria-label={`Số lượng ${i + 1}`} inputMode="numeric" value={String(l.qty)} onChange={(e) => setLine(i, { qty: Number(e.target.value.replace(/\D/g, '')) || 0 })} />
                <Button type="button" size="sm" variant="ghost" disabled={lines.length === 1} onClick={() => setLines((ls) => ls.filter((_, k) => k !== i))}>×</Button>
              </div>
            ))}
            <Button type="button" size="sm" variant="secondary" className="justify-self-start" onClick={() => setLines((ls) => [...ls, { sku: '', qty: 1 }])}>+ Thêm dòng</Button>
          </div>
          {block && (phone || filled.length > 0) && <p className="text-sm text-destructive" role="alert">{block}</p>}
        </div>
        <DialogFooter className="sm:flex-wrap">
          <Button variant="outline" onClick={onClose}>Đóng</Button>
          <Button disabled={create.isPending || !!block} onClick={() => void submit()}>Lập đơn</Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}

// ── Khách bom ────────────────────────────────────────────────────────────────────────────────────────────────────────────

type BomRow = { phone: string; customerName: string; count: number; lastAt: string; lastReason: string; lastCode: string }

function BomDialog({ onClose }: { onClose: () => void }) {
  const bom = useQuery({ queryKey: ['online', 'bom'], queryFn: ({ signal }) => api.get<BomRow[]>('/pos/online-orders/bom', undefined, signal) })
  return (
    <Dialog open onOpenChange={(o) => { if (!o) onClose() }}>
      <DialogContent className="sm:max-w-2xl [&>*]:min-w-0">
        <DialogHeader>
          <DialogTitle>Khách bom hàng</DialogTitle>
          <DialogDescription>Đơn online huỷ loại "khách bom hàng" (đang giao mà không nhận), gom theo SĐT — nhiều lần trước.</DialogDescription>
        </DialogHeader>
        <PageState ready={!!bom.data} error={bom.error} errorTitle="Không tải được" onRetry={() => void bom.refetch()} loadingText="Đang tải…" empty={false}>
          <DataTable>
            <TableHeader>
              <TableRow>
                <TableHead>SĐT</TableHead>
                <TableHead>Khách</TableHead>
                <TableHead className="text-right">Số lần</TableHead>
                <TableHead>Lần gần nhất</TableHead>
                <TableHead>Lý do gần nhất</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {(bom.data ?? []).length === 0 && <EmptyRow colSpan={5}>Chưa có khách bom hàng.</EmptyRow>}
              {(bom.data ?? []).map((r) => (
                <TableRow key={r.phone}>
                  <TableCell className="font-medium">{r.phone}</TableCell>
                  <TableCell>{r.customerName || '—'}</TableCell>
                  <TableCell className="text-right font-semibold text-destructive">{r.count}</TableCell>
                  <TableCell>{hm(r.lastAt)} · {r.lastCode}</TableCell>
                  <TableCell className="max-w-56 whitespace-normal">{r.lastReason}</TableCell>
                </TableRow>
              ))}
            </TableBody>
          </DataTable>
        </PageState>
        <DialogFooter><Button variant="outline" onClick={onClose}>Đóng</Button></DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
