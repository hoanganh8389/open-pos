// [2026-11-25 Võ Hoàng] Màn Đăng ký max hàng có sẵn (thay pos-stock-max-existing.php; mọi thao tác chạy đúng handler AJAX cũ) (đóng góp)
import { useMemo, useRef, useState } from 'react'
import { ChevronLeft, ChevronRight, Eye, Grid2x2, Plus, Search, Send } from 'lucide-react'
import { toast } from 'sonner'
import { thietLap, type ExDetail, type SmrStatus } from '@/api/thietLap'
import { useExDetail, useExList, useRefreshThietLap, useSellSpeedDetail, useSmrContext } from '@/api/hooks/thietLap'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { Textarea } from '@/components/ui/textarea'
import { cn } from '@/lib/utils'
import { downloadXlsxBook, fileStamp } from '@/shared/excel'
import { ExportButton, RefreshButton } from '@/shared/ui/actions'
import { DataTable, EmptyRow, FilterBar, PageShell, Section, Select, Stat } from '@/shared/ui/page'
import { ErrorState, LoadingState, PageState } from '@/shared/ui/states'
import { useDebounced } from '@/features/khoTonXuat/useDebounced'
import { LogList, StatusBadge, TabBar } from './parts'
import { exDetailSheets, exListSheet } from './stockMaxExcel'
import {
  applySellSpeed, collectCreateItems, currentMax, detailWarnings, mergeLoaded, numberValue, qty, warningFor,
  type Change, type ProductRow,
} from './thietLap'

// Như trang cũ (pos-stock-max-existing.php + assets/js/pos-stock-max.js, AJAX tgs_pos_smr_existing_*):
//  • Danh sách phiếu: tìm (mã phiếu, SKU, tên hàng, ghi chú) + lọc trạng thái; kho thấy phiếu shop con gửi, shop thấy phiếu của mình.
//  • Tạo phiếu (chỉ shop): "Tham khảo toàn bộ sản phẩm" hoặc tìm SKU; mỗi dòng: Max hiện tại, số ngày đang đo, tốc bán/ngày (bấm xem
//    bán theo ngày), Max mới, ghi chú, cảnh báo. Dòng trống / không đổi tự bỏ qua. Gõ rồi tìm tiếp vẫn giữ dòng đã gõ.
//  • Rà soát phiếu: shop sửa phiếu chờ duyệt; kho nhập Max kho chốt + ghi chú, Duyệt (lưu rà soát rồi duyệt), Hủy, Cập nhật max cho
//    shop (lưu rà soát rồi áp dụng — ghi max vào cấu hình shop). Quyền từng nút do máy chủ trả (can_shop_edit / can_warehouse_review…).
// Khác trang cũ: bảng 19.500 mã chia trang 100 dòng thay cho cuộn ảo (giữ DOM nhẹ, không dùng style nội dòng); "Xuất Excel" (trang cũ
// trỏ tới admin-post tgs_smr_existing_export_request không có handler) dựng tệp trong trình duyệt: danh sách phiếu đang lọc, và phiếu
// đang rà soát (cột như build_existing_sheet_xml() + sheet "Lịch sử").

type Tab = 'requests' | 'create' | 'detail'
const PAGE = 100

export default function StockMaxExistingPage() {
  const ctx = useSmrContext()
  const isWarehouse = !!ctx.data?.is_warehouse
  const [tab, setTab] = useState<Tab>('requests')
  const [openId, setOpenId] = useState<number | null>(null)
  const refresh = useRefreshThietLap()
  const open = (id: number) => {
    setOpenId(id)
    setTab('detail')
  }

  return (
    <PageShell
      title="Đăng ký Max cho sản phẩm đã có mã hàng"
      note={ctx.data ? `${ctx.data.blog_name} · Blog ID ${ctx.data.blog_id}` : undefined}
      actions={
        <>
          {ctx.data && !isWarehouse && (
            <Button size="sm" onClick={() => setTab('create')}>
              <Plus /> Tạo phiếu đăng ký
            </Button>
          )}
          <RefreshButton onClick={() => void refresh('ex-list')} />
        </>
      }
    >
      <PageState ready={!!ctx.data} error={ctx.error} errorTitle="Không tải được thông tin cửa hàng" onRetry={() => void ctx.refetch()}>
        <TabBar<Tab>
          value={tab}
          onChange={setTab}
          tabs={[
            { key: 'requests', label: 'Danh sách phiếu' },
            { key: 'create', label: 'Tạo phiếu', hidden: isWarehouse },
            { key: 'detail', label: 'Rà soát phiếu', hidden: !openId },
          ]}
        />
        {tab === 'requests' && <RequestList isWarehouse={isWarehouse} onOpen={open} />}
        {!isWarehouse && (
          <div hidden={tab !== 'create'}>
            <CreatePanel onCreated={open} />
          </div>
        )}
        {tab === 'detail' && openId && <DetailPanel id={openId} isWarehouse={isWarehouse} />}
      </PageState>
    </PageShell>
  )
}

function RequestList({ isWarehouse, onOpen }: { isWarehouse: boolean; onOpen: (id: number) => void }) {
  const [search, setSearch] = useState('')
  const [status, setStatus] = useState('')
  const q = useDebounced(search, 250)
  const list = useExList({ status, search: q })
  const rows = list.data?.items ?? []
  const [exporting, setExporting] = useState(false)
  async function exportList() {
    setExporting(true)
    try {
      await downloadXlsxBook(`dang-ky-max-hang-co-san-${fileStamp()}.xlsx`, [exListSheet(rows)])
    } catch {
      toast.error('Không xuất được Excel.')
    } finally {
      setExporting(false)
    }
  }
  return (
    <Section
      title="Phiếu cập nhật Max"
      description={isWarehouse ? 'Kho xem phiếu shop con gửi lên, ưu tiên phiếu chờ duyệt ở đầu danh sách.' : 'Shop tạo và theo dõi trạng thái cập nhật Max của chính shop hiện tại.'}
      actions={<ExportButton busy={exporting || !list.data} onClick={() => void exportList()} />}
    >
      <FilterBar>
        <Input type="search" aria-label="Tìm phiếu" className="w-72" placeholder="Tìm mã phiếu, SKU, tên hàng, ghi chú..." value={search} onChange={(e) => setSearch(e.target.value)} />
        <Select aria-label="Trạng thái" value={status} onChange={(e) => setStatus(e.target.value)}>
          <option value="">Tất cả trạng thái</option>
          <option value="submitted">Chờ kho duyệt</option>
          <option value="approved">Đã duyệt</option>
          <option value="applied">Đã cập nhật max</option>
          <option value="cancelled">Đã hủy</option>
        </Select>
      </FilterBar>
      <PageState ready={!!list.data} error={list.error} errorTitle="Không tải được danh sách phiếu" onRetry={() => void list.refetch()}>
        <DataTable framed={false}>
          <TableHeader>
            <TableRow>
              <TableHead>Phiếu</TableHead>
              <TableHead>Trạng thái</TableHead>
              <TableHead>Tóm tắt</TableHead>
              <TableHead>Thời gian</TableHead>
              <TableHead />
            </TableRow>
          </TableHeader>
          <TableBody>
            {rows.length === 0 && <EmptyRow colSpan={5}>Chưa có phiếu đăng ký max nào.</EmptyRow>}
            {rows.map((r) => (
              <TableRow key={String(r.request_id)}>
                <TableCell>
                  <div className="font-medium">{r.request_title || r.request_code}</div>
                  <div className="text-xs text-muted-foreground">
                    {r.request_code} · {r.shop_blog_name_cache ?? ''} · {String(r.changed_count || r.item_count || 0)} SKU
                  </div>
                </TableCell>
                <TableCell><StatusBadge status={r.status} label={r.status_label} /></TableCell>
                <TableCell className="max-w-md whitespace-normal text-muted-foreground">{r.summary || r.note || '-'}</TableCell>
                <TableCell className="text-xs whitespace-nowrap text-muted-foreground">
                  <div>Tạo: {r.created_at || '-'}</div>
                  <div>Cập nhật: {r.updated_at || '-'}</div>
                </TableCell>
                <TableCell className="text-right">
                  <Button size="sm" onClick={() => onOpen(Number(r.request_id))}>
                    <Eye /> Mở rà soát
                  </Button>
                </TableCell>
              </TableRow>
            ))}
          </TableBody>
        </DataTable>
      </PageState>
    </Section>
  )
}

function CreatePanel({ onCreated }: { onCreated: (id: number) => void }) {
  const refresh = useRefreshThietLap()
  const [title, setTitle] = useState('')
  const [note, setNote] = useState('')
  const [search, setSearch] = useState('')
  const [products, setProducts] = useState<ProductRow[] | null>(null)
  const [truncated, setTruncated] = useState(false)
  const [loading, setLoading] = useState(false)
  const [error, setError] = useState<unknown>(null)
  const [changes, setChanges] = useState<Record<string, Change>>({})
  const [defaultWindow, setDefaultWindow] = useState(7)
  const [page, setPage] = useState(1)
  const [busy, setBusy] = useState(false)
  const [speedSku, setSpeedSku] = useState<string | null>(null)
  const willSubmit = useMemo(() => collectCreateItems(changes).length, [changes])

  async function load(all: boolean, keyword = search) {
    setLoading(true)
    setError(null)
    try {
      const data = await thietLap.exProducts({ search: keyword, all })
      let rows = mergeLoaded(data.items, changes)
      setProducts(rows)
      setTruncated(!!data.is_truncated)
      setPage(1)
      const skus = rows.map((p) => p.product_sku).filter(Boolean)
      if (skus.length) {
        try {
          const sp = await thietLap.sellSpeed(skus)
          setDefaultWindow(Number(sp.default_window_days) || 7)
          rows = applySellSpeed(rows, Array.isArray(sp.sell_speed) ? {} : sp.sell_speed, changes)
          setProducts(rows)
        } catch {
          // Trang cũ: lỗi tốc độ bán thì giữ bảng như đã tải.
        }
      }
    } catch (e) {
      setError(e)
    } finally {
      setLoading(false)
    }
  }
  const debouncedLoad = useDebouncedCall((kw: string) => void load(false, kw), 350)

  function edit(p: ProductRow, patch: { raw?: string; note?: string }) {
    setChanges((all) => {
      const prev = all[p.product_sku]
      const raw = patch.raw ?? prev?.raw ?? ''
      const n = patch.note ?? prev?.note ?? ''
      const next = { ...all }
      if (raw !== '' || n !== '') next[p.product_sku] = { product: p, raw, proposed: numberValue(raw), note: n }
      else delete next[p.product_sku]
      return next
    })
  }

  async function submit() {
    const items = collectCreateItems(changes)
    if (!items.length) {
      toast.error('Chưa có dòng nào có Max mới khác Max hiện tại.')
      return
    }
    setBusy(true)
    try {
      const res = await thietLap.exCreate({ request_title: title, note, items })
      toast.success('Đã tạo phiếu đăng ký Max.')
      setTitle('')
      setNote('')
      setProducts(null)
      setChanges({})
      void refresh('ex-list')
      onCreated(res.request_id)
    } catch (e) {
      toast.error(e instanceof Error ? e.message : 'Có lỗi xảy ra.')
    } finally {
      setBusy(false)
    }
  }

  const total = products?.length ?? 0
  const pages = Math.max(1, Math.ceil(total / PAGE))
  const view = products?.slice((page - 1) * PAGE, page * PAGE) ?? []

  return (
    <Section
      title="Tạo phiếu đăng ký Max"
      description="Tham khảo toàn bộ sản phẩm hoặc tìm nhanh theo SKU/tên hàng. Dòng trống hoặc Max mới không đổi sẽ tự bỏ qua khi tạo phiếu."
      actions={
        <>
          <Button size="sm" variant="outline" onClick={() => void load(true)} disabled={loading}>
            <Grid2x2 /> Tham khảo toàn bộ sản phẩm
          </Button>
          <Button size="sm" onClick={() => void submit()} disabled={busy}>
            <Send /> {busy ? 'Đang tạo…' : 'Tạo phiếu'}
          </Button>
        </>
      }
    >
      <div className="grid grid-cols-1 gap-3 md:grid-cols-2">
        <div className="flex flex-col gap-1">
          <Label htmlFor="smre-title">Tiêu đề phiếu</Label>
          <Input id="smre-title" placeholder="VD: Đăng ký cập nhật max tháng này" value={title} onChange={(e) => setTitle(e.target.value)} />
        </div>
        <div className="flex flex-col gap-1">
          <Label htmlFor="smre-note">Ghi chú phiếu</Label>
          <Input id="smre-note" placeholder="Ghi chú tổng quan cho kho" value={note} onChange={(e) => setNote(e.target.value)} />
        </div>
      </div>
      <div className="flex flex-wrap items-center gap-2">
        <Input
          type="search"
          aria-label="Tìm sản phẩm"
          className="max-w-md flex-1"
          placeholder="Tìm SKU, tên hàng, barcode..."
          value={search}
          onChange={(e) => {
            setSearch(e.target.value)
            debouncedLoad(e.target.value)
          }}
        />
        <Button size="sm" variant="outline" onClick={() => void load(false)}>
          <Search /> Tìm
        </Button>
        <span className="text-sm text-muted-foreground">
          {products === null ? 'Chưa tải sản phẩm' : `${total} mã${willSubmit > 0 ? ` · sẽ gửi ${willSubmit}` : ''}${truncated ? ' (giới hạn)' : ''}`}
        </span>
      </div>
      {error ? <ErrorState title="Không tải được sản phẩm" error={error} /> : null}
      <DataTable framed className="max-h-[60vh]">
        <TableHeader>
          <TableRow>
            <TableHead>Mã hàng</TableHead>
            <TableHead>Tên hàng</TableHead>
            <TableHead className="text-right">Max hiện tại</TableHead>
            <TableHead className="text-center">Đang đo (ngày)</TableHead>
            <TableHead className="text-center">Tốc bán/ngày</TableHead>
            <TableHead>Max mới</TableHead>
            <TableHead>Ghi chú dòng</TableHead>
            <TableHead>Cảnh báo</TableHead>
          </TableRow>
        </TableHeader>
        <TableBody>
          {loading && <EmptyRow colSpan={8}>Đang tải sản phẩm...</EmptyRow>}
          {!loading && products === null && <EmptyRow colSpan={8}>Bấm "Tham khảo toàn bộ sản phẩm" hoặc tìm SKU để bắt đầu.</EmptyRow>}
          {!loading && products !== null && total === 0 && <EmptyRow colSpan={8}>Không tìm thấy sản phẩm.</EmptyRow>}
          {!loading &&
            view.map((p) => {
              const c = changes[p.product_sku]
              const cur = currentMax(p)
              const w = warningFor(cur, c ? c.proposed : null)
              const speed = p.sell_speed_avg || 0
              return (
                <TableRow key={p.product_sku} className={cn(w.row === 'changed' && 'bg-success/10', w.row === 'invalid' && 'bg-destructive/10')}>
                  <TableCell className="font-semibold">{p.product_sku}</TableCell>
                  <TableCell className="max-w-xs whitespace-normal">{p.product_name}</TableCell>
                  <TableCell className="text-right">{qty(cur)}</TableCell>
                  <TableCell className="text-center text-muted-foreground">{p.sell_speed_window_days || defaultWindow}</TableCell>
                  <TableCell className="text-center">
                    {speed > 0 ? (
                      <Button size="xs" variant="link" aria-label={`Chi tiết tốc độ bán ${p.product_sku}`} onClick={() => setSpeedSku(p.product_sku)}>
                        {qty(speed)}
                      </Button>
                    ) : (
                      '-'
                    )}
                  </TableCell>
                  <TableCell>
                    <Input type="number" min={0} step={1} className="h-7 w-24" placeholder="Max mới" aria-label={`Max mới ${p.product_sku}`}
                      value={c?.raw ?? ''} onChange={(e) => edit(p, { raw: e.target.value })} />
                  </TableCell>
                  <TableCell>
                    <Input className="h-7 w-40" placeholder="Ghi chú dòng" aria-label={`Ghi chú ${p.product_sku}`}
                      value={c?.note ?? ''} onChange={(e) => edit(p, { note: e.target.value })} />
                  </TableCell>
                  <TableCell className={cn('text-xs', w.tone === 'danger' && 'text-destructive', w.tone === 'success' && 'text-success', w.tone === 'muted' && 'text-muted-foreground')}>
                    {w.text}
                  </TableCell>
                </TableRow>
              )
            })}
        </TableBody>
      </DataTable>
      {pages > 1 && (
        <nav aria-label="Phân trang" className="flex items-center justify-end gap-2 text-sm">
          <span className="text-muted-foreground">Trang {page} / {pages}</span>
          <Button size="icon-xs" variant="outline" aria-label="Trang trước" disabled={page <= 1} onClick={() => setPage((p) => p - 1)}>
            <ChevronLeft />
          </Button>
          <Button size="icon-xs" variant="outline" aria-label="Trang sau" disabled={page >= pages} onClick={() => setPage((p) => p + 1)}>
            <ChevronRight />
          </Button>
        </nav>
      )}
      <SellSpeedDialog sku={speedSku} onClose={() => setSpeedSku(null)} />
    </Section>
  )
}

/** Gọi hàm sau khi ngừng gõ `ms` (ô tìm sản phẩm tự tìm như trang cũ). */
function useDebouncedCall<A>(fn: (a: A) => void, ms: number) {
  const timer = useRef<ReturnType<typeof setTimeout> | undefined>(undefined)
  return (a: A) => {
    clearTimeout(timer.current)
    timer.current = setTimeout(() => fn(a), ms)
  }
}

function SellSpeedDialog({ sku, onClose }: { sku: string | null; onClose: () => void }) {
  const d = useSellSpeedDetail(sku)
  return (
    <Dialog open={!!sku} onOpenChange={(o) => !o && onClose()}>
      <DialogContent className="max-h-[90vh] overflow-auto sm:max-w-2xl">
        <DialogHeader>
          <DialogTitle>Chi tiết tốc độ bán - {sku}</DialogTitle>
          <DialogDescription>Bán theo ngày trong số ngày đang đo.</DialogDescription>
        </DialogHeader>
        {d.isLoading && <LoadingState>Đang tải...</LoadingState>}
        {d.error && <ErrorState title="Không tải được dữ liệu." error={d.error} />}
        {d.data && (
          <div className="flex flex-col gap-3">
            <div className="grid grid-cols-3 gap-2">
              <Stat label="Tổng bán" value={qty(d.data.total || 0)} />
              <Stat label="Trung bình/ngày" value={qty(d.data.avg || 0)} />
              <Stat label="Đang đo" value={`${d.data.window_days || 7} ngày`} />
            </div>
            <DataTable>
              <TableHeader>
                <TableRow>
                  <TableHead>Ngày</TableHead>
                  <TableHead className="text-right">Số lượng bán</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                {d.data.days.length === 0 && <EmptyRow colSpan={2}>Chưa có dữ liệu bán.</EmptyRow>}
                {d.data.days.map((x) => (
                  <TableRow key={x.date} className={cn(!(x.qty > 0) && 'text-muted-foreground')}>
                    <TableCell>{x.date}</TableCell>
                    <TableCell className="text-right font-semibold">{x.qty > 0 ? qty(x.qty) : '-'}</TableCell>
                  </TableRow>
                ))}
              </TableBody>
            </DataTable>
          </div>
        )}
      </DialogContent>
    </Dialog>
  )
}

function DetailPanel({ id, isWarehouse }: { id: number; isWarehouse: boolean }) {
  const detail = useExDetail(id)
  if (detail.isLoading) return <LoadingState />
  if (detail.error) return <ErrorState title="Không mở được phiếu" error={detail.error} onRetry={() => void detail.refetch()} />
  if (!detail.data) return null
  return <DetailBody key={`${id}-${detail.dataUpdatedAt}`} data={detail.data} isWarehouse={isWarehouse} />
}

type RowEdit = { proposed: string; shopNote: string; whMax: string; whNote: string }

function DetailBody({ data, isWarehouse }: { data: ExDetail; isWarehouse: boolean }) {
  const refresh = useRefreshThietLap()
  const r = data.request
  const id = Number(r.request_id)
  const canShop = !!data.can_shop_edit
  const canWh = !!data.can_warehouse_review
  const [shopNote, setShopNote] = useState(r.note ?? '')
  const [whNote, setWhNote] = useState(r.warehouse_note ?? '')
  const [rows, setRows] = useState<Record<string, RowEdit>>(() =>
    Object.fromEntries(
      data.items.map((it) => [
        String(it.item_id),
        { proposed: qty(it.proposed_max_qty), shopNote: it.shop_note ?? '', whMax: qty(it.warehouse_max_qty), whNote: it.warehouse_note ?? '' },
      ]),
    ),
  )
  const [busy, setBusy] = useState(false)
  const [exporting, setExporting] = useState(false)
  async function exportDetail() {
    setExporting(true)
    try {
      await downloadXlsxBook(`${r.request_code || `dang-ky-max-${id}`}.xlsx`, exDetailSheets(data))
    } catch {
      toast.error('Không xuất được Excel.')
    } finally {
      setExporting(false)
    }
  }
  const patch = (key: string, p: Partial<RowEdit>) => setRows((all) => ({ ...all, [key]: { ...all[key]!, ...p } }))

  async function run(fn: () => Promise<string>) {
    setBusy(true)
    try {
      toast.success(await fn())
      void refresh('ex-list')
      void refresh('ex-detail')
    } catch (e) {
      toast.error(e instanceof Error ? e.message : 'Có lỗi xảy ra.')
    } finally {
      setBusy(false)
    }
  }
  const saveReview = () =>
    thietLap.exReview(id, {
      warehouse_note: whNote,
      items: data.items.map((it) => ({ item_id: it.item_id, warehouse_max_qty: rows[String(it.item_id)]?.whMax ?? '', warehouse_note: rows[String(it.item_id)]?.whNote ?? '' })),
    })
  const saveShop = () =>
    run(async () => {
      await thietLap.exSave(id, {
        request_title: r.request_title ?? '',
        note: shopNote,
        items: data.items.map((it) => ({ product_sku: it.product_sku, proposed_max_qty: rows[String(it.item_id)]?.proposed ?? '', shop_note: rows[String(it.item_id)]?.shopNote ?? '' })),
      })
      return 'Đã lưu phiếu.'
    })
  const status = (s: SmrStatus) =>
    run(async () => {
      if (s === 'approved') await saveReview()
      await thietLap.exStatus(id, s)
      return s === 'approved' ? 'Đã duyệt phiếu.' : 'Đã hủy phiếu.'
    })
  const apply = () =>
    run(async () => {
      await saveReview()
      const res = await thietLap.exApply(id)
      return `Đã cập nhật max cho ${res.applied_count || 0} SKU.`
    })
  const stats = data.stats ?? {}

  return (
    <Section
      label="Rà soát phiếu"
      title={`${r.request_title || 'Phiếu đăng ký Max'} · ${r.status_label || r.status}`}
      description={`${r.request_code} · ${r.shop_blog_name_cache ?? ''} · ${String(r.changed_count || data.items.length)} SKU`}
      actions={
        <>
          <ExportButton busy={exporting} onClick={() => void exportDetail()} />
          {canShop && <Button size="sm" disabled={busy} onClick={() => void saveShop()}>Lưu phiếu</Button>}
          {isWarehouse && canWh && r.status === 'submitted' && <Button size="sm" disabled={busy} onClick={() => void status('approved')}>Duyệt phiếu</Button>}
          {r.status === 'submitted' && (canShop || (isWarehouse && canWh)) && (
            <Button size="sm" variant="destructive" disabled={busy} onClick={() => void status('cancelled')}>Hủy</Button>
          )}
          {data.can_apply && r.status === 'approved' && <Button size="sm" disabled={busy} onClick={() => void apply()}>Cập nhật max cho shop</Button>}
        </>
      }
    >
      <div className="flex flex-wrap items-center gap-3 text-sm">
        <span><b className="text-base">{stats.item_count ?? 0}</b> SKU</span>
        <span><b className="text-base text-warning">{stats.snapshot_changed ?? 0}</b> dòng lệch max</span>
        <StatusBadge status={r.status} label={r.status_label} />
      </div>
      <div className="grid grid-cols-1 gap-3 lg:grid-cols-2">
        <div className="flex flex-col gap-1">
          <Label htmlFor="smre-shop-note">Ghi chú shop</Label>
          <Textarea id="smre-shop-note" rows={2} placeholder="Ghi chú của shop" disabled={!canShop} value={shopNote} onChange={(e) => setShopNote(e.target.value)} />
        </div>
        <div className="flex flex-col gap-1">
          <Label htmlFor="smre-wh-note">Ghi chú kho</Label>
          <Textarea id="smre-wh-note" rows={2} placeholder="Kho ghi chú khi rà soát" readOnly={!(isWarehouse && canWh)} disabled={isWarehouse && !canWh}
            className={cn(!(isWarehouse && canWh) && 'bg-muted')} value={whNote} onChange={(e) => setWhNote(e.target.value)} />
        </div>
      </div>
      <h3 className="text-sm font-semibold">Chi tiết sản phẩm</h3>
      <DataTable>
        <TableHeader>
          <TableRow>
            <TableHead>Mã hàng</TableHead>
            <TableHead>Tên hàng</TableHead>
            <TableHead className="text-right">Max lúc tạo</TableHead>
            <TableHead className="text-right">Max hiện tại</TableHead>
            <TableHead className="text-right">Max đề xuất</TableHead>
            {isWarehouse && <TableHead className="text-right">Max kho chốt</TableHead>}
            <TableHead>Ghi chú shop</TableHead>
            <TableHead>Ghi chú kho</TableHead>
            <TableHead>Cảnh báo</TableHead>
          </TableRow>
        </TableHeader>
        <TableBody>
          {data.items.length === 0 && <EmptyRow colSpan={isWarehouse ? 9 : 8}>Phiếu chưa có dòng SKU.</EmptyRow>}
          {data.items.map((it) => {
            const key = String(it.item_id)
            const e = rows[key]!
            const warns = detailWarnings(it)
            return (
              <TableRow key={key} className={cn(it.snapshot_changed && 'bg-warning/10')}>
                <TableCell className="font-semibold whitespace-nowrap">{it.product_sku}</TableCell>
                <TableCell className="max-w-xs whitespace-normal">{it.product_name}</TableCell>
                <TableCell className="text-right text-muted-foreground">{it.current_max_qty_display || qty(it.current_max_qty)}</TableCell>
                <TableCell className={cn('text-right', it.snapshot_changed ? 'font-bold text-warning' : 'text-muted-foreground')}>{it.latest_max_qty || '0'}</TableCell>
                <TableCell className="text-right">
                  {canShop ? (
                    <Input type="number" min={0} step={1} aria-label={`Max đề xuất ${it.product_sku}`} className="ml-auto h-7 w-24 text-right"
                      value={e.proposed} onChange={(ev) => patch(key, { proposed: ev.target.value })} />
                  ) : (
                    <b className="text-primary">{it.proposed_max_qty_display || qty(it.proposed_max_qty)}</b>
                  )}
                </TableCell>
                {isWarehouse && (
                  <TableCell className="text-right">
                    {canWh ? (
                      <Input type="number" min={0} step={1} aria-label={`Max kho chốt ${it.product_sku}`} placeholder="Để trống" className="ml-auto h-7 w-24 text-right"
                        value={e.whMax} onChange={(ev) => patch(key, { whMax: ev.target.value })} />
                    ) : (
                      it.warehouse_max_qty_display || '-'
                    )}
                  </TableCell>
                )}
                <TableCell>
                  {canShop ? (
                    <Input aria-label={`Ghi chú shop ${it.product_sku}`} className="h-7" value={e.shopNote} onChange={(ev) => patch(key, { shopNote: ev.target.value })} />
                  ) : (
                    <span className="text-muted-foreground">{it.shop_note || '-'}</span>
                  )}
                </TableCell>
                <TableCell>
                  {isWarehouse && canWh ? (
                    <Input aria-label={`Ghi chú kho ${it.product_sku}`} className="h-7" value={e.whNote} onChange={(ev) => patch(key, { whNote: ev.target.value })} />
                  ) : (
                    <span className="text-muted-foreground">{it.warehouse_note || '-'}</span>
                  )}
                </TableCell>
                <TableCell className={cn('text-xs', warns.length ? 'font-semibold text-warning' : 'text-muted-foreground')}>{warns.length ? warns.join(' • ') : '-'}</TableCell>
              </TableRow>
            )
          })}
        </TableBody>
      </DataTable>
      <h3 className="text-sm font-semibold">Lịch sử thay đổi</h3>
      <LogList
        logs={data.logs}
        empty="Chưa có log thay đổi."
        render={(i) => {
          const log = data.logs[i]!
          return (
            <>
              <div className="flex items-start justify-between gap-2">
                <b>{log.action ?? ''}</b>
                <span className="text-xs text-muted-foreground">{log.created_at ?? ''}</span>
              </div>
              <div className="text-xs text-muted-foreground">User #{String(log.actor_user_id ?? '')} · Blog #{String(log.actor_blog_id ?? '')}</div>
              <p>{log.note || log.new_value || '-'}</p>
            </>
          )
        }}
      />
    </Section>
  )
}
