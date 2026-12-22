// [2026-11-25 Võ Hoàng] Màn Phiếu xuất điều chỉnh (thay pos-adjustment-export-list.php; tạo phiếu chạy đúng handler AJAX cũ) (đóng góp)
import { useMemo, useState } from 'react'
import { ChevronLeft, ChevronRight, Plus, Trash2 } from 'lucide-react'
import { toast } from 'sonner'
import { khoTonXuat, type AdjListQuery, type AdjRow, type AdjUnit } from '@/api/khoTonXuat'
import { useAdjContext, useAdjCreate, useAdjDetail, useAdjList, useAdjProducts } from '@/api/hooks/khoTonXuat'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { TableBody, TableCell, TableFooter, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { Textarea } from '@/components/ui/textarea'
import { downloadXlsx, fileStamp } from '@/shared/excel'
import { LineHeadCells, UnitCell } from '@/shared/ui/LineUnitCells'
// [2026-12-03 Võ Hoàng] form chung với Tạo phiếu đề nghị điều chuyển (đóng góp)
import { DocField, DocFormFooter, DocFormLayout, DocLinesTable, ReadOnlyInput } from '@/shared/ui/DocFormLayout'
import { useSubmitGuard } from '@/shared/ui/useSubmitGuard'
import { useDirtyGuard } from '@/shared/overlay/useDirtyGuard'
import { keepDialogFocus } from '@/shared/ui/docForm'
import { lineUnits, stockInUnit, unitRatio, type LineUnit } from '@/shared/ui/lineUnits'
import { ColumnFilterInput } from '@/shared/table/ColumnFilterInput'
import { RefreshButton } from '@/shared/ui/actions'
import { ExcelExportButton } from '@/shared/ui/ExcelExportButton'
import { DataTable, EmptyRow, PageShell, Select } from '@/shared/ui/page'
import { ErrorState, LoadingState, PageState } from '@/shared/ui/states'
import { adjDateTime, adjDetailSheetRows, adjListSheetRows, adjStatus, num } from './khoRows'
import { useDebounced } from './useDebounced'

// Như trang cũ (pos-adjustment-export-list.php + AJAX tgs_pos_adj_export_*): danh sách phiếu của cửa hàng (mã, lý do, trạng thái,
// SL dòng, tổng SL, ngày tạo; lọc từng cột ở máy chủ; 50 phiếu / trang; Xuất Excel lấy MỌI trang), bấm phiếu → chi tiết (Xuất
// Excel), "+ Tạo phiếu mới": mã phiếu xem trước, lý do xuất (danh sách của máy chủ, mặc định XSD1), ghi chú, tìm mã được xuất điều
// chỉnh, SL + ĐVT (nhiều ĐVT thì chọn), xoá dòng, tổng. Tạo phiếu = ĐÚNG handler AJAX cũ (phiếu đã duyệt, trừ tồn ngay, máy chủ
// tự quy đổi ĐVT và kiểm tồn) — trang cũ không có duyệt / huỷ phiếu nên màn này cũng không có.

type FilterKey = 'code' | 'reason' | 'status' | 'items' | 'quantity' | 'created'

export default function AdjustmentExportPage() {
  const [page, setPage] = useState(1)
  const [filters, setFilters] = useState<Partial<Record<FilterKey, string>>>({})
  const debounced = useDebounced(filters, 300)
  const query: AdjListQuery = useMemo(() => ({ page, ...debounced }), [page, debounced])
  const list = useAdjList(query)
  const [detailId, setDetailId] = useState<number | string | null>(null)
  const [createOpen, setCreateOpen] = useState(false)
  const pag = list.data?.pagination
  const rows = list.data?.rows ?? []
  const setFilter = (key: FilterKey) => (value: string) => {
    setFilters((f) => ({ ...f, [key]: value }))
    setPage(1)
  }

  // Khoá bấm lặp bằng ExcelExportButton; lỗi tải trang danh sách vẫn báo đúng câu của máy chủ.
  async function exportAll() {
    try {
      const all: AdjRow[] = []
      for (let p = 1, last = 1; p <= last; p++) {
        const res = await khoTonXuat.adjList({ ...debounced, page: p })
        all.push(...res.rows)
        last = Math.max(1, res.pagination.total_pages)
      }
      if (!all.length) return void toast.info('Không có phiếu nào để xuất.')
      await downloadXlsx(`danh-sach-xuat-dieu-chinh-${fileStamp()}.xlsx`, 'Xuất điều chỉnh', adjListSheetRows(all), [6, 26, 40, 14, 10, 10, 22])
    } catch (e) {
      toast.error(e instanceof Error ? e.message : 'Không lấy được danh sách xuất điều chỉnh.')
    }
  }

  return (
    <PageShell
      title="Phiếu xuất điều chỉnh"
      note="Theo dõi hàng xuất sử dụng, marketing và các lý do điều chỉnh khác."
      actions={
        <>
          <Button size="sm" onClick={() => setCreateOpen(true)}>
            <Plus /> Tạo phiếu mới
          </Button>
          <ExcelExportButton hasRows emptyMessage="Không có phiếu nào để xuất." download={exportAll} />
          <RefreshButton fetching={list.isFetching} onClick={() => void list.refetch()} />
        </>
      }
    >
      <PageState ready={!!list.data} error={list.error} errorTitle="Không tải được danh sách phiếu" onRetry={() => void list.refetch()}>
        <DataTable>
          <TableHeader>
            <TableRow>
              <TableHead>Mã phiếu</TableHead>
              <TableHead>Lý do xuất</TableHead>
              <TableHead>Trạng thái</TableHead>
              <TableHead className="text-right">SL dòng</TableHead>
              <TableHead className="text-right">Tổng SL</TableHead>
              <TableHead>Ngày tạo</TableHead>
            </TableRow>
            <TableRow className="hover:bg-transparent">
              <TableHead><ColumnFilterInput label="Lọc mã phiếu" value={filters.code} onChange={setFilter('code')} /></TableHead>
              <TableHead><ColumnFilterInput label="Lọc lý do xuất" value={filters.reason} onChange={setFilter('reason')} /></TableHead>
              <TableHead><ColumnFilterInput label="Lọc trạng thái" value={filters.status} onChange={setFilter('status')} /></TableHead>
              <TableHead><ColumnFilterInput label="Lọc SL dòng" value={filters.items} onChange={setFilter('items')} /></TableHead>
              <TableHead><ColumnFilterInput label="Lọc tổng SL" value={filters.quantity} onChange={setFilter('quantity')} /></TableHead>
              <TableHead><ColumnFilterInput label="Lọc ngày tạo" placeholder="dd/mm/yyyy" value={filters.created} onChange={setFilter('created')} /></TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {rows.length === 0 && <EmptyRow colSpan={6}>Chưa có phiếu xuất điều chỉnh.</EmptyRow>}
            {rows.map((r) => {
              const st = adjStatus(r.status)
              return (
                <TableRow key={String(r.po_id)} className="cursor-pointer" tabIndex={0} title="Bấm để xem chi tiết phiếu"
                  onClick={() => setDetailId(r.po_id)}
                  onKeyDown={(e) => {
                    // POS-TEST-05: chặn mặc định để cùng phím Enter không kích hoạt nút Đóng vừa nhận focus trong hộp chi tiết.
                    if (e.key === 'Enter') {
                      e.preventDefault()
                      setDetailId(r.po_id)
                    }
                  }}>
                  <TableCell className="font-medium">{r.po_code}</TableCell>
                  <TableCell>{r.export_reason_label}</TableCell>
                  <TableCell><Badge variant={st.tone}>{st.label}</Badge></TableCell>
                  <TableCell className="text-right">{num(r.total_items)}</TableCell>
                  <TableCell className="text-right">{num(r.total_quantity)}</TableCell>
                  <TableCell className="whitespace-nowrap">{adjDateTime(r.created_at)}</TableCell>
                </TableRow>
              )
            })}
          </TableBody>
        </DataTable>
        {pag && (
          <nav aria-label="Phân trang" className="flex items-center justify-end gap-2 text-sm">
            <span className="text-muted-foreground">{num(pag.total)} phiếu · Trang {pag.page} / {pag.total_pages}</span>
            <Button size="icon-xs" variant="outline" aria-label="Trang trước" disabled={page <= 1} onClick={() => setPage((p) => p - 1)}>
              <ChevronLeft />
            </Button>
            <Button size="icon-xs" variant="outline" aria-label="Trang sau" disabled={page >= pag.total_pages} onClick={() => setPage((p) => p + 1)}>
              <ChevronRight />
            </Button>
          </nav>
        )}
      </PageState>

      <DetailDialog poId={detailId} onClose={() => setDetailId(null)} />
      {createOpen && <CreateDialog onClose={() => setCreateOpen(false)} />}
    </PageShell>
  )
}

function DetailDialog({ poId, onClose }: { poId: number | string | null; onClose: () => void }) {
  const detail = useAdjDetail(poId)
  const d = detail.data
  const totalQty = d ? d.items.reduce((s, it) => s + (Number(it.quantity) || 0), 0) : 0

  async function exportExcel() {
    if (!d) return
    await downloadXlsx(`${d.header.po_code || 'chi-tiet-xuat-dieu-chinh'}.xlsx`, 'Chi tiết', adjDetailSheetRows(d), [10, 16, 44, 10, 10])
  }

  return (
    <Dialog open={poId !== null} onOpenChange={(o) => !o && onClose()}>
      <DialogContent restoreFocus className="max-h-[90vh] overflow-auto sm:max-w-4xl">
        <DialogHeader>
          <DialogTitle>{d ? `Chi tiết phiếu ${d.header.po_code}` : 'Chi tiết phiếu'}</DialogTitle>
          <DialogDescription>{d ? `PO ID: ${d.header.po_id}` : ''}</DialogDescription>
        </DialogHeader>
        {detail.isLoading && <LoadingState>Đang tải...</LoadingState>}
        {detail.error && <ErrorState title="Không tải được chi tiết phiếu." error={detail.error} />}
        {d && (
          <div className="flex flex-col gap-3">
            <div className="grid grid-cols-1 gap-1 text-sm md:grid-cols-2">
              <div><span className="font-semibold">Mã phiếu:</span> {d.header.po_code}</div>
              <div><span className="font-semibold">Trạng thái:</span> <Badge variant={adjStatus(d.header.status).tone}>{adjStatus(d.header.status).label}</Badge></div>
              <div><span className="font-semibold">Lý do xuất:</span> {d.header.export_reason_label}</div>
              <div><span className="font-semibold">Ngày tạo:</span> {adjDateTime(d.header.created_at)}</div>
              <div className="md:col-span-2"><span className="font-semibold">Ghi chú:</span> {d.header.note || '-'}</div>
            </div>
            <div className="flex justify-end">
              <ExcelExportButton hasRows={!!d} emptyMessage="Chưa tải xong chi tiết phiếu." download={exportExcel} />
            </div>
            <DataTable>
              <TableHeader>
                <TableRow>
                  <TableHead>STT</TableHead>
                  <TableHead>Mã hàng</TableHead>
                  <TableHead>Tên hàng</TableHead>
                  <TableHead className="text-right">SL</TableHead>
                  <TableHead>ĐVT</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                {d.items.length === 0 && <EmptyRow colSpan={5}>Không có dòng sản phẩm.</EmptyRow>}
                {d.items.map((it, i) => (
                  <TableRow key={`${String(it.item_id)}-${i}`}>
                    <TableCell className="text-muted-foreground">{i + 1}</TableCell>
                    <TableCell>{it.product_sku}</TableCell>
                    <TableCell>{it.product_name}</TableCell>
                    <TableCell className="text-right">{num(it.quantity)}</TableCell>
                    <TableCell>{it.unit}</TableCell>
                  </TableRow>
                ))}
              </TableBody>
              <TableFooter>
                <TableRow>
                  <TableCell colSpan={3}>Tổng: {d.items.length} dòng</TableCell>
                  <TableCell className="text-right">{num(totalQty)}</TableCell>
                  <TableCell />
                </TableRow>
              </TableFooter>
            </DataTable>
          </div>
        )}
      </DialogContent>
    </Dialog>
  )
}

// [2026-12-03 Võ Hoàng] Bảng dòng cùng khuôn màn Tạo đề nghị điều chuyển (chốt 03/12): STT · SKU · Tên sản phẩm · SL · ĐVT · Tồn; tồn theo
// ĐVT đang chọn. Bỏ dòng mô tả, địa chỉ shop dưới ô tìm, dòng tổng (SL nhiều ĐVT cộng lẫn không có nghĩa) (đóng góp)
type DraftLine = { sku: string; name: string; units: LineUnit[]; unit: string; qty: string; /** Tồn theo đơn vị nhỏ nhất. */ stock: number }

/** Ratio của ĐVT đang chọn (máy chủ vẫn tự tra lại theo bảng ĐVT — không tin số gửi lên). */
const ratioOf = (l: DraftLine) => unitRatio(l.units, l.unit)

/** ĐVT của hàng tìm được: đơn vị nhỏ nhất đứng đầu; chọn sẵn ĐVT mặc định của máy chủ (không có thì đơn vị nhỏ nhất). */
function draftUnits(p: { unit: string; units: AdjUnit[] }): { units: LineUnit[]; unit: string } {
  const units = lineUnits(p.unit, p.units.map((u) => ({ unit: u.unit, ratio: Number(u.ratio) || 1 })))
  const def = p.units.find((u) => Number(u.is_default) === 1)?.unit
  return { units, unit: units.find((u) => u.unit === def)?.unit ?? units[0]!.unit }
}

function CreateDialog({ onClose }: { onClose: () => void }) {
  const ctx = useAdjContext()
  const create = useAdjCreate()
  const { busy, run, isPending } = useSubmitGuard()
  const reasons = useMemo(() => Object.entries(ctx.data?.reason_options ?? {}), [ctx.data])
  const [reason, setReason] = useState('')
  const [note, setNote] = useState('')
  const [lines, setLines] = useState<DraftLine[]>([])
  const [text, setText] = useState('')
  const query = useDebounced(text.trim(), 220)
  const products = useAdjProducts(query)
  // Lý do mặc định: XSD1 (xuất sử dụng) nếu có, không thì dòng đầu — như trang cũ.
  const reasonKey = reason || (ctx.data?.reason_options?.XSD1 !== undefined ? 'XSD1' : (reasons[0]?.[0] ?? 'XSD1'))
  // Đã chọn lý do / gõ ghi chú / thêm dòng hàng → đóng hộp (Esc, X, bấm ra ngoài) phải hỏi lại; đang tạo phiếu thì không đóng.
  const guard = useDirtyGuard({ dirty: reason !== '' || note.trim() !== '' || lines.length > 0, onClose, isBusy: isPending })

  function addProduct(p: { sku: string; name: string; unit: string; units: AdjUnit[]; qty?: number }) {
    setLines((ls) => {
      const i = ls.findIndex((l) => l.sku === p.sku)
      if (i >= 0) return ls.map((l, j) => (j === i ? { ...l, qty: String((parseFloat(l.qty) || 0) + 1) } : l))
      return [...ls, { sku: p.sku, name: p.name, ...draftUnits(p), qty: '1', stock: Number(p.qty) || 0 }]
    })
    setText('')
  }
  const patch = (i: number, p: Partial<DraftLine>) => setLines((ls) => ls.map((l, j) => (j === i ? { ...l, ...p } : l)))

  function submit() {
    const items = lines
      .map((l) => ({ sku: l.sku, name: l.name, unit: l.unit, unit_ratio: ratioOf(l), quantity: parseFloat(l.qty) || 0 }))
      .filter((it) => it.sku && it.quantity > 0)
    if (!items.length) {
      toast.error('Vui lòng thêm ít nhất 1 sản phẩm hợp lệ.')
      return
    }
    void run(async () => {
      try {
        const res = await create.mutateAsync({ reason_key: reasonKey, note: note.trim(), items })
        toast.success(`Đã tạo phiếu ${res.po_code ?? ''}`.trim())
        onClose()
      } catch (e) {
        toast.error(e instanceof Error && e.message ? e.message : 'Không thể tạo phiếu xuất điều chỉnh.')
      }
    })
  }

  return (
    <Dialog open onOpenChange={guard.onOpenChange}>
      {/* [2026-12-03 Võ Hoàng] mở hộp không tự đặt con trỏ vào ô đầu (ô Mã phiếu chỉ đọc) — như form đề nghị điều chuyển (đóng góp) */}
      <DialogContent restoreFocus className="max-h-[90vh] grid-cols-[minmax(0,1fr)] overflow-auto sm:max-w-6xl" aria-describedby={undefined} onOpenAutoFocus={keepDialogFocus}
        // Esc khi ô tìm đang có chữ: chỉ xoá chữ / đóng gợi ý, không đóng hộp.
        onEscapeKeyDown={(e) => {
          if (text && e.target instanceof HTMLElement && e.target.id === 'adj-search') {
            e.preventDefault()
            setText('')
          }
        }}>
        <DialogHeader>
          <DialogTitle>Tạo phiếu xuất điều chỉnh mới</DialogTitle>
        </DialogHeader>
        {ctx.error && <ErrorState title="Không thể tải thông tin shop." error={ctx.error} />}
        {/* [2026-12-03 Võ Hoàng] cùng bố cục form Tạo phiếu đề nghị điều chuyển (DocFormLayout): block "Thông tin phiếu" | block
            "Tìm sản phẩm"; ô Mã phiếu chỉ đọc nền xám (đóng góp) */}
        <DocFormLayout
          info={
            <>
              <DocField id="adj-code" label="Mã phiếu">
                <ReadOnlyInput id="adj-code" value={ctx.data?.code_preview ?? ''} placeholder="—" />
              </DocField>
              <DocField id="adj-reason" label="Lý do xuất">
                <Select id="adj-reason" className="w-full" value={reasonKey} onChange={(e) => setReason(e.target.value)}>
                  {reasons.map(([code, label]) => (
                    <option key={code} value={code}>{label ? `${code} - ${label}` : code}</option>
                  ))}
                </Select>
              </DocField>
              <DocField id="adj-note" label="Ghi chú" className="md:col-span-2">
                <Textarea id="adj-note" rows={2} placeholder="Diễn giải lý do xuất..." value={note} onChange={(e) => setNote(e.target.value)} />
              </DocField>
            </>
          }
          search={
            <div className="relative">
              <Input id="adj-search" type="search" autoComplete="off" aria-label="Ô tìm sản phẩm" placeholder="Nhập SKU hoặc tên sản phẩm..." value={text}
                onChange={(e) => setText(e.target.value)} />
              {query && (
                <div role="listbox" aria-label="Kết quả tìm sản phẩm" className="absolute top-full z-30 mt-1 max-h-72 w-full overflow-auto rounded-lg border bg-popover shadow-lg">
                  {products.isLoading && <p role="status" className="px-3 py-2 text-sm text-muted-foreground">Đang tìm...</p>}
                  {products.error && <p className="px-3 py-2 text-sm text-destructive">Không thể tìm kiếm, vui lòng thử lại</p>}
                  {products.data && products.data.rows.length === 0 && <p className="px-3 py-2 text-sm text-muted-foreground">Không tìm thấy sản phẩm phù hợp</p>}
                  {products.data?.rows.map((p) => (
                    <Button key={p.sku} role="option" aria-selected={false} variant="ghost"
                      className="h-auto w-full flex-col items-start rounded-none border-b px-2 py-1 text-left last:border-0 active:not-aria-[haspopup]:translate-y-0"
                      onClick={() => addProduct(p)}>
                      <span className="text-sm font-medium">{p.name}</span>
                      <span className="text-xs text-muted-foreground">Mã hàng: {p.sku} | ĐVT: {p.unit || '-'} | Tồn: {num(p.qty)}</span>
                    </Button>
                  ))}
                </div>
              )}
            </div>
          }
        />

        {/* [2026-12-17 Võ Hoàng] bảng dòng hàng + chân form dùng chung với Tạo phiếu đề nghị điều chuyển (đóng góp) */}
        <DocLinesTable>
          <TableHeader>
            <TableRow>
              <LineHeadCells />
              <TableHead className="w-12" />
            </TableRow>
          </TableHeader>
          <TableBody>
            {lines.length === 0 && <EmptyRow colSpan={7}>Chưa có sản phẩm. Hãy tìm sản phẩm ở ô tìm kiếm phía trên.</EmptyRow>}
            {lines.map((l, i) => (
              <TableRow key={l.sku}>
                <TableCell className="text-muted-foreground">{i + 1}</TableCell>
                <TableCell>{l.sku}</TableCell>
                <TableCell>{l.name}</TableCell>
                <TableCell>
                  <Input type="number" min={0} step={1} aria-label={`Số lượng ${l.sku}`} className="w-28 min-w-28 pr-1 text-right" value={l.qty} placeholder="0"
                    onChange={(e) => patch(i, { qty: e.target.value })} />
                </TableCell>
                <TableCell>
                  <UnitCell units={l.units} value={l.unit} label={`ĐVT ${l.sku}`} onChange={(unit) => patch(i, { unit })} />
                </TableCell>
                <TableCell className={`text-right font-bold ${stockInUnit(l.stock, ratioOf(l)) <= 0 ? 'text-destructive' : ''}`}>{num(stockInUnit(l.stock, ratioOf(l)))}</TableCell>
                <TableCell>
                  <Button size="icon-xs" variant="ghost" aria-label={`Xóa ${l.sku}`} onClick={() => setLines((ls) => ls.filter((_, j) => j !== i))}>
                    <Trash2 />
                  </Button>
                </TableCell>
              </TableRow>
            ))}
          </TableBody>
        </DocLinesTable>

        <DocFormFooter inDialog>
          <Button variant="outline" onClick={guard.requestClose} disabled={busy}>Huỷ</Button>
          <Button onClick={submit} disabled={busy}>{busy ? 'Đang tạo phiếu…' : 'Tạo phiếu xuất điều chỉnh'}</Button>
        </DocFormFooter>
        {guard.dialog}
      </DialogContent>
    </Dialog>
  )
}
