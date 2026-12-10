// [2026-12-10 Võ Hoàng] NGHIEM-THU — NT-BH-109: màn "Đơn online" (tab ghim) — đơn bot / lập tay chờ ở shop: Ra đơn, Huỷ (khách bom), lập tay, khách bom (đóng góp)
import { useMemo, useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { toast } from 'sonner'
import { formatVnd } from '@tgs/pos-core'
import { ApiError, api } from '@/api/client'
import { useBootstrap } from '@/api/hooks'
import { ONLINE_MANUAL_SOURCE, useCancelOnline, useCreateOnline, useOnlineOrders, type OnlineFilter, type OnlineOrder } from '@/api/hooks/online'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { useCatalog } from '@/features/catalog/useCatalog'
import { useCart } from '@/features/cart/store'
import { SALES_TAB, pageTabs } from '@/features/sale/legacy/pageTabs'
import { RefreshButton } from '@/shared/ui/actions'
import { DataTable, EmptyRow, PageShell, Select } from '@/shared/ui/page'
import { PageState } from '@/shared/ui/states'
import { cn } from '@/lib/utils'
import { ONLINE_STATUS_LABEL, onlineFill, onlineSubtotal } from './online'

const FILTERS: { value: OnlineFilter; label: string }[] = [
  { value: 'new', label: 'Đang chờ' },
  { value: 'done', label: 'Đã ra đơn' },
  { value: 'cancelled', label: 'Đã huỷ (khách bom)' },
  { value: 'any', label: 'Tất cả' },
]
const STATUS_TONE = { new: 'bg-amber-100 text-amber-800', done: 'bg-emerald-100 text-emerald-800', cancelled: 'bg-red-100 text-red-800' } as const
const hm = (iso: string) => new Date(iso).toLocaleString('vi-VN', { hour: '2-digit', minute: '2-digit', day: '2-digit', month: '2-digit' })
const sourceLabel = (s: string) => (s === ONLINE_MANUAL_SOURCE ? 'Lập tay' : s)

export function BomTag({ count }: { count: number }) {
  if (count <= 0) return null
  return (
    <span className="ml-1 rounded bg-red-600 px-1.5 py-0.5 text-xs font-semibold text-white" title="Số lần khách (theo SĐT) đã huỷ đơn online — bom hàng">
      Đã bom {count} lần
    </span>
  )
}

export default function OnlineOrdersPage() {
  const [filter, setFilter] = useState<OnlineFilter>('new')
  const [q, setQ] = useState('')
  const [cancelling, setCancelling] = useState<OnlineOrder | null>(null)
  const [creating, setCreating] = useState(false)
  const [bomOpen, setBomOpen] = useState(false)
  const list = useOnlineOrders(filter, q)
  const boot = useBootstrap().data
  const catalog = useCatalog()
  const openOnline = useCart((s) => s.openOnline)
  const rows = list.data?.rows ?? []

  function raDon(o: OnlineOrder) {
    const r = onlineFill(o, catalog.data?.items ?? [], boot)
    if (!r.fill.lines.length) {
      toast.error(`Đơn ${o.code}: không mã hàng nào có trong danh mục máy bán (${r.missing.join(', ')}).`)
      return
    }
    if (!openOnline(r.fill)) {
      toast.error('Đã mở đủ 10 hoá đơn — đóng bớt hoá đơn rồi Ra đơn.')
      return
    }
    pageTabs.activate(SALES_TAB)
    if (r.missing.length) toast.warning(`Không có trong danh mục máy bán, chưa đưa vào hoá đơn: ${r.missing.join(', ')}.`)
    if (r.feeDropped) toast.warning(`Kế toán chưa khai mã dịch vụ phí ship (BH17) — phí ship ${formatVnd(o.shipFee)} chưa đưa vào đơn.`)
    if (o.bomCount > 0) toast.warning(`Khách ${o.phone} đã bom hàng ${o.bomCount} lần — xác nhận kỹ trước khi giao.`)
    else toast.success(`Đã đưa đơn ${o.code} ra màn bán — kiểm hàng, khuyến mại rồi thanh toán.`)
  }

  return (
    <PageShell
      title="Đơn online"
      note="Đơn bot Facebook / nhân viên lập chờ ở shop. Ra đơn: đưa hàng, khách, giao ra màn bán (giá theo bảng giá cửa hàng, khuyến mại tính lại). Khách không nhận: Huỷ (khách bom) — không lên sổ."
      actions={
        <>
          <Button variant="outline" onClick={() => setBomOpen(true)}>Khách bom hàng</Button>
          <Button onClick={() => setCreating(true)}>Lập đơn chờ</Button>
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
          <Input aria-label="Tìm" className="w-64" placeholder="Mã đơn, SĐT, tên khách" value={q} onChange={(e) => setQ(e.target.value)} />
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
              <TableHead className="text-right" title="Theo giá bot báo — bán theo bảng giá cửa hàng">Tạm tính</TableHead>
              <TableHead className="text-right">Phí ship</TableHead>
              <TableHead>Trạng thái</TableHead>
              <TableHead className="text-center">Thao tác</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {rows.length === 0 && <EmptyRow colSpan={10}>Không có đơn online nào.</EmptyRow>}
            {rows.map((o) => (
              <TableRow key={o.id} data-testid={`online-${o.code}`}>
                <TableCell className="font-medium">{o.code}</TableCell>
                <TableCell>{hm(o.createdAt)}</TableCell>
                <TableCell>{sourceLabel(o.source)}</TableCell>
                <TableCell>
                  {o.customerName || '—'}<BomTag count={o.bomCount} />
                  <div className="text-xs text-muted-foreground">{o.phone}</div>
                </TableCell>
                <TableCell className="max-w-56 whitespace-normal" title={o.note ? `Ghi chú: ${o.note}` : undefined}>{o.address || 'Khách đến lấy'}</TableCell>
                <TableCell className="max-w-72 whitespace-normal text-sm">
                  {o.lines.map((l) => `${l.name || l.sku} × ${l.qty}${l.unitName ? ` ${l.unitName}` : ''}`).join('; ')}
                </TableCell>
                <TableCell className="text-right">{formatVnd(onlineSubtotal(o))}</TableCell>
                <TableCell className="text-right">{formatVnd(o.shipFee)}</TableCell>
                <TableCell title={o.cancelReason ? `Lý do: ${o.cancelReason}` : undefined}>
                  <span className={cn('rounded px-1.5 py-0.5 text-xs', STATUS_TONE[o.status])}>{ONLINE_STATUS_LABEL[o.status]}</span>
                  {o.orderCode && <div className="text-xs text-muted-foreground">{o.orderCode}</div>}
                </TableCell>
                <TableCell className="whitespace-nowrap text-center">
                  {o.status === 'new' && (
                    <>
                      <Button size="sm" className="mr-1" disabled={catalog.isPending} onClick={() => raDon(o)}>Ra đơn</Button>
                      <Button size="sm" variant="outline" onClick={() => setCancelling(o)}>Huỷ (khách bom)</Button>
                    </>
                  )}
                </TableCell>
              </TableRow>
            ))}
          </TableBody>
        </DataTable>
      </PageState>
      {cancelling && <CancelDialog order={cancelling} onClose={() => setCancelling(null)} />}
      {creating && <CreateDialog branch={boot?.branch.code ?? ''} onClose={() => setCreating(false)} />}
      {bomOpen && <BomDialog onClose={() => setBomOpen(false)} />}
    </PageShell>
  )
}

const QUICK_REASONS = ['Khách không nghe máy', 'Khách từ chối nhận hàng', 'Khách đặt nhầm / đổi ý', 'Sai địa chỉ, không liên lạc được']

function CancelDialog({ order, onClose }: { order: OnlineOrder; onClose: () => void }) {
  const [reason, setReason] = useState('')
  const cancel = useCancelOnline()
  const block = reason.trim().length < 3 ? 'Nhập lý do huỷ (ít nhất 3 ký tự).' : null
  async function submit() {
    if (block) return
    try {
      await cancel.mutateAsync({ id: order.id, reason: reason.trim() })
      toast.success(`Đã huỷ đơn online ${order.code} — tính 1 lần bom cho SĐT ${order.phone}.`)
      onClose()
    } catch (e) {
      toast.error(e instanceof ApiError ? e.message : 'Không huỷ được đơn online.')
    }
  }
  return (
    <Dialog open onOpenChange={(o) => { if (!o) onClose() }}>
      <DialogContent className="sm:max-w-md [&>*]:min-w-0">
        <DialogHeader>
          <DialogTitle>Huỷ đơn {order.code} (khách bom hàng)</DialogTitle>
          <DialogDescription>{order.customerName || 'Khách'} · {order.phone}. Không lên sổ; SĐT này bị tính thêm 1 lần bom.</DialogDescription>
        </DialogHeader>
        <div className="grid gap-2">
          <Label htmlFor="online-cancel-reason">Lý do huỷ</Label>
          <Input id="online-cancel-reason" autoFocus value={reason} onChange={(e) => setReason(e.target.value)} placeholder="Khách không nhận hàng…" />
          <div className="flex flex-wrap gap-1">
            {QUICK_REASONS.map((r) => (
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

type DraftLine = { sku: string; qty: number }

function CreateDialog({ branch, onClose }: { branch: string; onClose: () => void }) {
  const catalog = useCatalog()
  const create = useCreateOnline()
  const [name, setName] = useState('')
  const [phone, setPhone] = useState('')
  const [address, setAddress] = useState('')
  const [note, setNote] = useState('')
  const [fee, setFee] = useState('')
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
        branch, customerName: name.trim(), phone: cleanPhone, address: address.trim(), note: note.trim(), shipFee: Math.max(0, Math.round(Number(fee) || 0)),
        lines: filled.map((l) => { const p = bySku.get(l.sku.trim())!; return { sku: p.sku, name: p.name, unitName: p.unitName, qty: l.qty, price: p.price } }),
      })
      toast.success(`Đã lập đơn chờ ${o.code}.`)
      if (o.bomCount > 0) toast.warning(`SĐT ${o.phone} đã bom hàng ${o.bomCount} lần.`)
      onClose()
    } catch (e) {
      toast.error(e instanceof ApiError ? e.message : 'Không lập được đơn chờ.')
    }
  }
  const setLine = (i: number, patch: Partial<DraftLine>) => setLines((ls) => ls.map((l, k) => (k === i ? { ...l, ...patch } : l)))
  return (
    <Dialog open onOpenChange={(o) => { if (!o) onClose() }}>
      <DialogContent className="sm:max-w-lg [&>*]:min-w-0">
        <DialogHeader>
          <DialogTitle>Lập đơn online chờ</DialogTitle>
          <DialogDescription>Nhập tay đơn khách đặt (dùng thử khi bot chưa nối). Không giữ tồn, không ghi sổ.</DialogDescription>
        </DialogHeader>
        <div className="grid gap-3">
          <div className="grid grid-cols-2 gap-3">
            <div className="grid gap-1"><Label htmlFor="ol-name">Tên khách</Label><Input id="ol-name" autoFocus value={name} onChange={(e) => setName(e.target.value)} /></div>
            <div className="grid gap-1"><Label htmlFor="ol-phone">SĐT</Label><Input id="ol-phone" inputMode="tel" value={phone} onChange={(e) => setPhone(e.target.value)} /></div>
          </div>
          <div className="grid gap-1"><Label htmlFor="ol-address">Địa chỉ giao (trống = khách đến lấy)</Label><Input id="ol-address" value={address} onChange={(e) => setAddress(e.target.value)} /></div>
          <div className="grid grid-cols-[1fr_8rem] gap-3">
            <div className="grid gap-1"><Label htmlFor="ol-note">Ghi chú</Label><Input id="ol-note" value={note} onChange={(e) => setNote(e.target.value)} /></div>
            <div className="grid gap-1"><Label htmlFor="ol-fee">Phí ship</Label><Input id="ol-fee" inputMode="numeric" value={fee} onChange={(e) => setFee(e.target.value.replace(/\D/g, ''))} /></div>
          </div>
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
          <Button disabled={create.isPending || !!block} onClick={() => void submit()}>Lập đơn chờ</Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}

type BomRow = { phone: string; customerName: string; count: number; lastAt: string; lastReason: string; lastCode: string }

function BomDialog({ onClose }: { onClose: () => void }) {
  const bom = useQuery({ queryKey: ['online', 'bom'], queryFn: ({ signal }) => api.get<BomRow[]>('/pos/online-orders/bom', undefined, signal) })
  return (
    <Dialog open onOpenChange={(o) => { if (!o) onClose() }}>
      <DialogContent className="sm:max-w-2xl [&>*]:min-w-0">
        <DialogHeader>
          <DialogTitle>Khách bom hàng</DialogTitle>
          <DialogDescription>Đơn online đã huỷ, gom theo SĐT — nhiều lần trước.</DialogDescription>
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
