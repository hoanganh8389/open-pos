// [2026-11-25 Võ Hoàng] Màn Đăng ký max hàng mới (thay pos-stock-max-new.php; mọi thao tác chạy đúng handler AJAX cũ) (đóng góp)
import { useEffect, useMemo, useRef, useState } from 'react'
import { CheckCircle2, Download, Eye, FileUp, ImageIcon, Plus, RotateCcw, Trash2, X } from 'lucide-react'
import { toast } from 'sonner'
import { thietLap, type GlobalProduct, type NwDetail, type NwProduct, type SmrStatus } from '@/api/thietLap'
import { useGlobalProducts, useNwDetail, useNwList, useNwShops, useRefreshThietLap, useSmrContext } from '@/api/hooks/thietLap'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { Textarea } from '@/components/ui/textarea'
import { cn } from '@/lib/utils'
import { ConfirmDialog } from '@/shared/overlay/ConfirmDialog'
import { downloadXlsxBook, fileStamp } from '@/shared/excel'
import { ExportButton, RefreshButton } from '@/shared/ui/actions'
import { DataTable, EmptyRow, FilterBar, PageShell, Section, Select } from '@/shared/ui/page'
import { ErrorState, LoadingState, PageState } from '@/shared/ui/states'
import { useDebounced } from '@/features/khoTonXuat/useDebounced'
import { LogList, StatusBadge, TabBar } from './parts'
import { StockMaxImportDialog, type NwImported } from './StockMaxImportDialog'
import { nwDetailSheets, nwListSheet, nwTemplateSheets } from './stockMaxExcel'
import { logActionLabel, money, qty, shopMatches, skuStatus } from './thietLap'

// Như trang cũ (pos-stock-max-new.php + assets/js/pos-stock-max-new.js, AJAX tgs_pos_smr_*):
//  • Kho tạo phiếu: tìm sản phẩm global (≥ 2 ký tự) hoặc nhập sản phẩm mới (tên, ảnh bắt buộc, giá đề xuất, barcode NCC, mô tả) →
//    "Thêm vào phiếu"; chọn shop con (tìm, chọn tất cả); "Tạo phiếu".
//  • Rà soát: ma trận sản phẩm × shop; mỗi ô (max + ghi chú) tự lưu sau 450 ms; kho sửa SKU (Lưu SKU — kiểm khớp sản phẩm global),
//    tên hàng (tự lưu), xoá dòng; Duyệt / Hủy / Áp dụng max (chặn khi còn dòng chưa có SKU khớp global). Shop chỉ thấy / sửa cột mình.
// Excel (trang cũ trỏ tới lớp TGS_SMR_Xlsx_Importer / admin-post tgs_pos_smr_download_import_template / tgs_pos_smr_export_request —
// website không có, bấm là lỗi): màn React dựng tệp trong trình duyệt (stockMaxExcel.ts). "Xuất Excel" danh sách phiếu đang lọc và
// phiếu đang rà soát (ma trận max theo shop + ghi chú + lịch sử); "Tải mẫu Excel" / "Nhập Excel" chỉ điền form tạo phiếu (ảnh là URL —
// không tải ảnh nhúng lên máy chủ), lưu vẫn qua REST tạo phiếu sẵn có. Bỏ nút chọn ảnh từ thư viện WP (wp.media chỉ có ở trang cũ) —
// vẫn dán URL ảnh hoặc lấy ảnh của sản phẩm global. Handler cũ payload_shops / create_request gọi
// TGS_POS_Stock_Max_Helper::real_target_sites() — hàm này chưa có trong mã nên trang cũ lẫn màn này đều báo lỗi ở đó (REST trả 500 gọn).

type Tab = 'requests' | 'create' | 'review'

export default function StockMaxNewPage() {
  const ctx = useSmrContext()
  const isWarehouse = !!ctx.data?.is_warehouse
  const [tab, setTab] = useState<Tab>('requests')
  const [openId, setOpenId] = useState<number | null>(null)
  const refresh = useRefreshThietLap()
  const open = (id: number) => {
    setOpenId(id)
    setTab('review')
  }
  return (
    <PageShell
      title="Đăng ký tồn max cho sản phẩm mới"
      note={ctx.data ? `${ctx.data.blog_name} · Blog ID ${ctx.data.blog_id}` : undefined}
      actions={
        <>
          {isWarehouse && (
            <Button size="sm" onClick={() => setTab('create')}>
              <Plus /> Tạo phiếu
            </Button>
          )}
          <RefreshButton
            onClick={() => {
              void refresh('nw-list')
              void refresh('nw-shops')
            }}
          />
        </>
      }
    >
      <PageState ready={!!ctx.data} error={ctx.error} errorTitle="Không tải được thông tin cửa hàng" onRetry={() => void ctx.refetch()}>
        <TabBar<Tab>
          value={tab}
          onChange={setTab}
          tabs={[
            { key: 'requests', label: 'Danh sách phiếu' },
            { key: 'create', label: 'Tạo phiếu đăng ký', hidden: !isWarehouse },
            { key: 'review', label: 'Rà soát phiếu', hidden: !openId },
          ]}
        />
        {tab === 'requests' && <RequestList isWarehouse={isWarehouse} onOpen={open} />}
        {isWarehouse && (
          <div hidden={tab !== 'create'}>
            <CreatePanel onCreated={open} />
          </div>
        )}
        {tab === 'review' && openId && ctx.data && <ReviewPanel id={openId} blogId={ctx.data.blog_id} />}
      </PageState>
    </PageShell>
  )
}

function RequestList({ isWarehouse, onOpen }: { isWarehouse: boolean; onOpen: (id: number) => void }) {
  const [search, setSearch] = useState('')
  const [status, setStatus] = useState('')
  const q = useDebounced(search, 300)
  const list = useNwList({ status, search: q })
  const rows = list.data?.items ?? []
  const [exporting, setExporting] = useState(false)
  async function exportList() {
    setExporting(true)
    try {
      await downloadXlsxBook(`dang-ky-max-hang-moi-${fileStamp()}.xlsx`, [nwListSheet(rows)])
    } catch {
      toast.error('Không xuất được Excel.')
    } finally {
      setExporting(false)
    }
  }
  return (
    <Section
      title="Phiếu đăng ký"
      description={isWarehouse ? 'Kho xem toàn bộ phiếu đã tạo cho shop con.' : 'Shop chỉ thấy phiếu được kho giao cho site hiện tại.'}
      actions={<ExportButton busy={exporting || !list.data} onClick={() => void exportList()} />}
    >
      <FilterBar>
        <Input type="search" aria-label="Tìm phiếu" className="w-64" placeholder="Tìm mã phiếu, tiêu đề..." value={search} onChange={(e) => setSearch(e.target.value)} />
        <Select aria-label="Trạng thái" value={status} onChange={(e) => setStatus(e.target.value)}>
          <option value="">Tất cả trạng thái</option>
          <option value="open">Đang đăng ký</option>
          <option value="approved">Đã duyệt</option>
          <option value="cancelled">Đã hủy</option>
          <option value="applied">Đã áp dụng</option>
        </Select>
      </FilterBar>
      <PageState ready={!!list.data} error={list.error} errorTitle="Không tải được danh sách phiếu" onRetry={() => void list.refetch()}>
        <DataTable framed={false}>
          <TableHeader>
            <TableRow>
              <TableHead>Phiếu</TableHead>
              <TableHead>Trạng thái</TableHead>
              <TableHead />
            </TableRow>
          </TableHeader>
          <TableBody>
            {rows.length === 0 && <EmptyRow colSpan={3}>Chưa có phiếu nào.</EmptyRow>}
            {rows.map((r) => (
              <TableRow key={String(r.request_id)}>
                <TableCell>
                  <div className="font-medium">{r.request_title || r.request_code}</div>
                  <div className="text-xs text-muted-foreground">
                    {r.request_code} · {String(r.item_count ?? 0)} sản phẩm · {String(r.real_shop_count || r.shop_count || 0)} shop thật · đã điền {String(r.filled_cells || 0)} ô
                  </div>
                </TableCell>
                <TableCell><StatusBadge status={r.status} label={r.status_label} /></TableCell>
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

type Draft = { global_product_name_id: string; product_sku: string; product_name: string; thumbnail_url: string; suggested_price: string; supplier_barcode: string; product_description: string }
const EMPTY: Draft = { global_product_name_id: '', product_sku: '', product_name: '', thumbnail_url: '', suggested_price: '', supplier_barcode: '', product_description: '' }
type Picked = Draft & { key: string }

function CreatePanel({ onCreated }: { onCreated: (id: number) => void }) {
  const refresh = useRefreshThietLap()
  const shops = useNwShops(true)
  const [title, setTitle] = useState('')
  const [note, setNote] = useState('')
  const [draft, setDraft] = useState<Draft>(EMPTY)
  const [picked, setPicked] = useState<Picked[]>([])
  const [selected, setSelected] = useState<Set<string>>(new Set())
  const [shopSearch, setShopSearch] = useState('')
  const [lookup, setLookup] = useState('')
  const [imgError, setImgError] = useState(false)
  const [busy, setBusy] = useState(false)
  const [importOpen, setImportOpen] = useState(false)
  const seq = useRef(0)
  const kw = useDebounced(lookup.trim(), 250)
  const found = useGlobalProducts(kw)
  const allShops = useMemo(() => shops.data?.real_shops ?? [], [shops.data])
  const shownShops = useMemo(() => allShops.filter((s) => shopMatches(s, shopSearch.trim())), [allShops, shopSearch])
  const selectedCount = allShops.filter((s) => selected.has(String(s.blog_id))).length
  const set = (p: Partial<Draft>) => setDraft((d) => ({ ...d, ...p }))

  function applyGlobal(p: GlobalProduct) {
    setDraft({
      ...draft,
      global_product_name_id: String(p.global_product_name_id || ''),
      product_sku: p.global_product_sku || '',
      product_name: p.global_product_name || '',
      thumbnail_url: p.global_product_thumbnail || '',
      suggested_price: p.global_product_price_after_tax ? String(p.global_product_price_after_tax) : '',
      supplier_barcode: p.global_product_barcode_main || '',
    })
    setLookup('')
    toast.success('Đã lấy thông tin sản phẩm đã có')
  }

  function addProduct() {
    const name = draft.product_name.trim()
    if (!name) return void toast.error('Vui lòng nhập tên hàng.')
    if (!draft.thumbnail_url.trim()) {
      setImgError(true)
      return void toast.error('Vui lòng chọn hoặc dán URL ảnh sản phẩm.')
    }
    seq.current += 1
    setPicked((ps) => [...ps, { ...draft, product_name: name, thumbnail_url: draft.thumbnail_url.trim(), key: `p_${seq.current}` }])
    setDraft(EMPTY)
    setImgError(false)
    toast.success('Đã thêm sản phẩm vào phiếu')
  }

  /** Nhập Excel: thêm sản phẩm vào phiếu đang soạn; file có sheet "Shop" thì chọn đúng các shop đó. */
  function applyImport({ rows, shopIds }: NwImported) {
    setPicked((ps) => [
      ...ps,
      ...rows.map((r) => {
        seq.current += 1
        return {
          key: `p_${seq.current}`,
          global_product_name_id: r.global_product_name_id,
          product_sku: r.product_sku,
          product_name: r.product_name,
          thumbnail_url: r.thumbnail_url,
          suggested_price: r.suggested_price,
          supplier_barcode: r.supplier_barcode,
          product_description: r.product_description,
        }
      }),
    ])
    if (shopIds) setSelected(new Set(shopIds.map(String)))
  }

  async function template() {
    try {
      await downloadXlsxBook('mau-nhap-san-pham-dang-ky-max.xlsx', nwTemplateSheets(allShops))
    } catch {
      toast.error('Thư viện Excel chưa sẵn sàng, vui lòng tải lại trang.')
    }
  }

  async function submit() {
    if (!picked.length) return void toast.error('Vui lòng thêm ít nhất 1 sản phẩm vào phiếu.')
    const products: NwProduct[] = picked.map((p) => ({
      global_product_name_id: p.global_product_name_id || '',
      product_name: p.product_name,
      thumbnail_url: p.thumbnail_url,
      suggested_price: p.suggested_price || '',
      supplier_barcode: p.supplier_barcode || '',
      product_description: p.product_description || '',
    }))
    setBusy(true)
    try {
      const res = await thietLap.nwCreate({ request_title: title, note, products, shop_ids: [...selected].map(Number) })
      toast.success('Đã tạo phiếu')
      setPicked([])
      setSelected(new Set())
      setDraft(EMPTY)
      void refresh('nw-list')
      onCreated(res.request_id)
    } catch (e) {
      toast.error(e instanceof Error ? e.message : 'Có lỗi xảy ra.')
    } finally {
      setBusy(false)
    }
  }

  return (
    <Section title="Tạo phiếu đăng ký" description="Tìm sản phẩm global hoặc nhập sản phẩm mới, sau đó chọn shop con theo phân cấp multisite.">
      <div className="grid grid-cols-1 gap-3 md:grid-cols-2">
        <div className="flex flex-col gap-1">
          <Label htmlFor="smr-title">Tiêu đề phiếu</Label>
          <Input id="smr-title" placeholder="VD: Đăng ký max hàng Meiji tháng này" value={title} onChange={(e) => setTitle(e.target.value)} />
        </div>
        <div className="flex flex-col gap-1">
          <Label htmlFor="smr-note">Ghi chú</Label>
          <Input id="smr-note" placeholder="Nội dung shop cần lưu ý" value={note} onChange={(e) => setNote(e.target.value)} />
        </div>
      </div>
      <div className="grid grid-cols-1 gap-4 xl:grid-cols-2">
        <div className="flex flex-col gap-3">
          <div className="flex items-center justify-between">
            <b>Sản phẩm trong phiếu</b>
            <div className="flex flex-wrap gap-1">
              <Button size="sm" variant="outline" onClick={() => void template()}>
                <Download /> Tải mẫu Excel
              </Button>
              <Button size="sm" variant="outline" onClick={() => setImportOpen(true)}>
                <FileUp /> Nhập Excel
              </Button>
              <Button size="sm" variant="outline" onClick={() => setDraft(EMPTY)}>
                <RotateCcw /> Nhập sản phẩm mới
              </Button>
            </div>
          </div>
          <div className="relative flex flex-col gap-1">
            <Label htmlFor="smr-global">Tìm sản phẩm global</Label>
            <Input id="smr-global" type="search" autoComplete="off" placeholder="Gõ SKU, tên hàng hoặc barcode" value={lookup}
              onChange={(e) => {
                setLookup(e.target.value)
                if (draft.global_product_name_id) set({ global_product_name_id: '', product_sku: '' })
              }} />
            {kw.length >= 2 && (
              <div role="listbox" aria-label="Kết quả tìm sản phẩm global" className="absolute top-full z-30 mt-1 max-h-72 w-full overflow-auto rounded-lg border bg-popover shadow-lg">
                {found.isLoading && <p role="status" className="px-3 py-2 text-sm text-muted-foreground">Đang tìm...</p>}
                {found.error && <p className="px-3 py-2 text-sm text-destructive">{found.error instanceof Error ? found.error.message : 'Có lỗi xảy ra.'}</p>}
                {found.data && found.data.items.length === 0 && <p className="px-3 py-2 text-sm text-muted-foreground">Không tìm thấy sản phẩm phù hợp.</p>}
                {found.data?.items.map((p) => (
                  <Button key={p.global_product_name_id} role="option" aria-selected={false} variant="ghost"
                    className="h-auto w-full justify-start gap-2 rounded-none border-b px-2 py-1 text-left last:border-0" onClick={() => applyGlobal(p)}>
                    {p.global_product_thumbnail ? <img src={p.global_product_thumbnail} alt="" className="size-10 rounded object-cover" /> : <ImageIcon className="size-10 text-muted-foreground" />}
                    <span className="flex min-w-0 flex-col">
                      <span className="truncate text-sm font-medium">{p.global_product_name || '(Chưa có tên)'}</span>
                      <span className="truncate text-xs text-muted-foreground">
                        SKU: {p.global_product_sku || '-'} · Barcode: {p.global_product_barcode_main || '-'} · Giá: {money(p.global_product_price_after_tax) || '-'}
                      </span>
                    </span>
                  </Button>
                ))}
              </div>
            )}
            <p className={cn('rounded-lg border p-2 text-sm', draft.global_product_name_id ? 'border-success/40 bg-success/10' : 'bg-muted/50 text-muted-foreground')}>
              {draft.global_product_name_id ? (
                <>
                  <b>Đã chọn sản phẩm global</b>
                  <br />
                  SKU: {draft.product_sku || '-'} · {draft.product_name}
                </>
              ) : (
                'Sản phẩm mới chưa có SKU. Nếu cần SKU, hãy liên hệ quản trị admin để tạo sản phẩm global trước.'
              )}
            </p>
          </div>
          <div className="grid grid-cols-1 gap-3 md:grid-cols-[180px_1fr]">
            <div className="flex flex-col gap-2">
              <Label htmlFor="smr-thumb">Ảnh sản phẩm *</Label>
              <div className={cn('flex aspect-square items-center justify-center overflow-hidden rounded-lg border bg-muted/40', imgError && 'border-destructive')}>
                {draft.thumbnail_url.trim() ? (
                  <img src={draft.thumbnail_url.trim()} alt="Ảnh sản phẩm" className="size-full object-contain" />
                ) : (
                  <span className="flex flex-col items-center gap-1 text-xs text-muted-foreground"><ImageIcon /> Dán URL ảnh</span>
                )}
              </div>
              <Input id="smr-thumb" type="url" placeholder="Dán URL ảnh" value={draft.thumbnail_url}
                onChange={(e) => {
                  set({ thumbnail_url: e.target.value })
                  setImgError(false)
                }} />
              <Button size="sm" variant="outline" onClick={() => set({ thumbnail_url: '' })}>
                <X /> Xóa ảnh
              </Button>
            </div>
            <div className="flex flex-col gap-2">
              <div className="flex flex-col gap-1">
                <Label htmlFor="smr-name">Tên hàng</Label>
                <Textarea id="smr-name" rows={3} value={draft.product_name} onChange={(e) => set({ product_name: e.target.value })} />
              </div>
              <div className="grid grid-cols-2 gap-2">
                <div className="flex flex-col gap-1">
                  <Label htmlFor="smr-price">Giá đề xuất</Label>
                  <Input id="smr-price" type="number" min={0} step={1} value={draft.suggested_price} onChange={(e) => set({ suggested_price: e.target.value })} />
                </div>
                <div className="flex flex-col gap-1">
                  <Label htmlFor="smr-barcode">Barcode NCC</Label>
                  <Input id="smr-barcode" value={draft.supplier_barcode} onChange={(e) => set({ supplier_barcode: e.target.value })} />
                </div>
              </div>
              <div className="flex flex-col gap-1">
                <Label htmlFor="smr-desc">Mô tả</Label>
                <Input id="smr-desc" value={draft.product_description} onChange={(e) => set({ product_description: e.target.value })} />
              </div>
              <Button size="sm" className="self-end" onClick={addProduct}>
                <Plus /> Thêm vào phiếu
              </Button>
            </div>
          </div>
          <ul aria-label="Sản phẩm đã thêm" className="flex flex-col gap-2">
            {picked.length === 0 && (
              <li className="rounded-lg border p-3 text-sm text-muted-foreground">
                Chưa có sản phẩm nào trong phiếu. Tìm sản phẩm global hoặc nhập sản phẩm mới rồi bấm "Thêm vào phiếu".
              </li>
            )}
            {picked.map((p) => (
              <li key={p.key} className="flex items-center gap-2 rounded-lg border p-2">
                {p.thumbnail_url ? <img src={p.thumbnail_url} alt="" className="size-12 rounded object-cover" /> : <ImageIcon className="size-12 text-muted-foreground" />}
                <span className="flex min-w-0 flex-1 flex-col">
                  <b className="truncate">{p.product_name}</b>
                  <span className="text-xs text-muted-foreground">
                    {p.product_sku ? `SKU: ${p.product_sku}` : 'Sản phẩm mới chưa có SKU'} · Barcode NCC: {p.supplier_barcode || '-'}
                  </span>
                </span>
                <Button size="icon-xs" variant="destructive" aria-label={`Bỏ ${p.product_name}`} onClick={() => setPicked((ps) => ps.filter((x) => x.key !== p.key))}>
                  <Trash2 />
                </Button>
              </li>
            ))}
          </ul>
        </div>
        <div className="flex flex-col gap-2">
          <div className="flex items-center justify-between">
            <b>Chọn shop</b>
            <Label className="flex items-center gap-2 font-normal">
              <Checkbox
                aria-label="Chọn tất cả shop"
                checked={allShops.length > 0 && selectedCount === allShops.length ? true : selectedCount > 0 ? 'indeterminate' : false}
                onCheckedChange={(v) => setSelected(v === true ? new Set(allShops.map((s) => String(s.blog_id))) : new Set())}
              />
              Chọn tất cả
            </Label>
          </div>
          <div className="flex items-center gap-2">
            <Input type="search" aria-label="Tìm shop" placeholder="Tìm tên shop, website hoặc mã shop" value={shopSearch} onChange={(e) => setShopSearch(e.target.value)} />
            <small className="whitespace-nowrap text-muted-foreground">
              {allShops.length ? `${shownShops.length}/${allShops.length} shop` : ''}
              {selectedCount ? ` · đã chọn ${selectedCount}` : ''}
            </small>
          </div>
          {shops.error ? (
            <ErrorState title="Không tải được danh sách shop con" error={shops.error} onRetry={() => void shops.refetch()} />
          ) : shops.isLoading ? (
            <LoadingState />
          ) : (
            <ul aria-label="Shop con" className="flex max-h-[28rem] flex-col gap-1 overflow-auto">
              {shownShops.length === 0 && (
                <li className="rounded-lg border p-3 text-sm text-muted-foreground">
                  {allShops.length && shopSearch.trim() ? 'Không tìm thấy shop phù hợp.' : 'Chưa có shop con thật trong hierarchy.'}
                </li>
              )}
              {shownShops.map((s) => {
                const sid = String(s.blog_id)
                const on = selected.has(sid)
                return (
                  <li key={sid}>
                    <Label className={cn('flex items-start gap-2 rounded-lg border p-2 font-normal', on && 'border-primary bg-primary/5')}>
                      <Checkbox
                        aria-label={`Chọn ${s.name}`}
                        checked={on}
                        onCheckedChange={(v) =>
                          setSelected((cur) => {
                            const next = new Set(cur)
                            if (v === true) next.add(sid)
                            else next.delete(sid)
                            return next
                          })
                        }
                      />
                      <span className="flex flex-col">
                        <b>{s.name}</b>
                        <small className="text-muted-foreground">Mã: {s.code || '-'} · ID: {sid}</small>
                        {s.site_url && <small className="text-muted-foreground">Website: {s.site_url}</small>}
                      </span>
                    </Label>
                  </li>
                )
              })}
            </ul>
          )}
        </div>
      </div>
      <div className="flex justify-end">
        <Button onClick={() => void submit()} disabled={busy}>
          <CheckCircle2 /> {busy ? 'Đang tạo…' : 'Tạo phiếu'}
        </Button>
      </div>
      <StockMaxImportDialog
        open={importOpen}
        onOpenChange={setImportOpen}
        shops={allShops}
        search={(sku) => thietLap.nwGlobalProducts(sku).then((r) => r.items)}
        onImport={applyImport}
      />
    </Section>
  )
}

function ReviewPanel({ id, blogId }: { id: number; blogId: number }) {
  const detail = useNwDetail(id)
  if (detail.isLoading) return <LoadingState />
  if (detail.error) return <ErrorState title="Không mở được phiếu" error={detail.error} onRetry={() => void detail.refetch()} />
  if (!detail.data) return null
  return <ReviewBody key={id} data={detail.data} blogId={blogId} />
}

type SkuEdit = { value: string; saved: string; globalId: string; error: string; checking: boolean }
type NameEdit = { value: string; saved: string; status: string; error: boolean }

function ReviewBody({ data, blogId }: { data: NwDetail; blogId: number }) {
  const refresh = useRefreshThietLap()
  const req = data.request
  const id = Number(req.request_id)
  const isOwner = Number(req.source_blog_id) === blogId
  const locked = ['approved', 'cancelled', 'applied'].includes(req.status)
  const itemInfoLocked = ['cancelled', 'applied'].includes(req.status)
  const values = Array.isArray(data.values) ? {} : (data.values as Record<string, Record<string, { max_qty?: unknown; note?: string | null }>>)
  const [skus, setSkus] = useState<Record<string, SkuEdit>>({})
  const [names, setNames] = useState<Record<string, NameEdit>>({})
  const [confirm, setConfirm] = useState<null | { kind: 'cancel' } | { kind: 'delete'; itemId: number }>(null)
  const [busy, setBusy] = useState(false)
  const [exporting, setExporting] = useState(false)
  const timers = useRef<Record<string, ReturnType<typeof setTimeout>>>({})
  useEffect(() => () => Object.values(timers.current).forEach(clearTimeout), [])

  // Giá trị đang sửa của ô SKU / tên; chưa gõ thì lấy theo máy chủ.
  const skuOf = (it: NwDetail['items'][number]): SkuEdit =>
    skus[String(it.request_item_id)] ?? { value: it.product_sku ?? '', saved: it.product_sku ?? '', globalId: it.product_sku && it.global_product_name_id ? String(it.global_product_name_id) : '', error: '', checking: false }
  const nameOf = (it: NwDetail['items'][number]): NameEdit =>
    names[String(it.request_item_id)] ?? { value: it.product_name ?? '', saved: it.product_name ?? '', status: '', error: false }

  async function saveSku(it: NwDetail['items'][number], silent = false) {
    const key = String(it.request_item_id)
    const cur = skuOf(it)
    const v = cur.value.trim()
    if (!v) {
      setSkus((m) => ({ ...m, [key]: { ...cur, error: 'Vui lòng nhập SKU' } }))
      throw new Error('Vui lòng nhập SKU.')
    }
    setSkus((m) => ({ ...m, [key]: { ...cur, error: '', checking: true } }))
    try {
      const res = await thietLap.nwItemSku(id, Number(it.request_item_id), v)
      setSkus((m) => ({ ...m, [key]: { value: res.product_sku ?? '', saved: res.product_sku ?? '', globalId: String(res.global_product_name_id ?? ''), error: '', checking: false } }))
      if (!silent) toast.success('Đã lưu SKU')
    } catch (e) {
      const msg = e instanceof Error ? e.message : 'Có lỗi xảy ra.'
      setSkus((m) => ({ ...m, [key]: { ...cur, globalId: '', error: msg, checking: false } }))
      throw e
    }
  }

  async function saveName(itemId: number, ne: NameEdit) {
    const key = String(itemId)
    const v = ne.value.trim()
    if (!v) {
      setNames((m) => ({ ...m, [key]: { ...ne, status: 'Vui lòng nhập tên hàng', error: true } }))
      throw new Error('Vui lòng nhập tên hàng.')
    }
    setNames((m) => ({ ...m, [key]: { ...ne, status: 'Đang lưu...', error: false } }))
    try {
      const res = await thietLap.nwItemName(id, itemId, v)
      setNames((m) => ({ ...m, [key]: { value: m[key]?.value === ne.value ? (res.product_name ?? v) : (m[key]?.value ?? v), saved: res.product_name ?? v, status: 'Đã lưu tên', error: false } }))
    } catch (e) {
      setNames((m) => ({ ...m, [key]: { ...ne, status: e instanceof Error ? e.message : 'Có lỗi xảy ra.', error: true } }))
      throw e
    }
  }

  function typeName(it: NwDetail['items'][number], value: string) {
    const key = String(it.request_item_id)
    const ne = { ...nameOf(it), value, status: '', error: false }
    setNames((m) => ({ ...m, [key]: ne }))
    clearTimeout(timers.current[`name:${key}`])
    timers.current[`name:${key}`] = setTimeout(() => {
      saveName(Number(it.request_item_id), ne).catch((e: unknown) => toast.error(e instanceof Error ? e.message : 'Có lỗi xảy ra.'))
    }, 450)
  }

  /** Lưu mọi tên đang sửa dở trước khi duyệt / áp dụng (saveVisibleNames() cũ). */
  async function flushNames() {
    const pending = data.items.filter((it) => nameOf(it).value.trim() !== nameOf(it).saved.trim())
    for (const it of pending) clearTimeout(timers.current[`name:${String(it.request_item_id)}`])
    await Promise.all(pending.map((it) => saveName(Number(it.request_item_id), nameOf(it))))
  }

  async function run(fn: () => Promise<string>) {
    setBusy(true)
    try {
      toast.success(await fn())
      void refresh('nw-list')
      void refresh('nw-detail')
    } catch (e) {
      toast.error(e instanceof Error ? e.message : 'Có lỗi xảy ra.')
    } finally {
      setBusy(false)
    }
  }
  const setStatus = (s: SmrStatus) =>
    run(async () => {
      if (s === 'approved') await flushNames()
      await thietLap.nwStatus(id, s)
      return s === 'approved' ? 'Đã duyệt phiếu' : 'Đã hủy phiếu'
    })

  async function exportDetail() {
    setExporting(true)
    try {
      await downloadXlsxBook(`${req.request_code || `dang-ky-max-${id}`}.xlsx`, nwDetailSheets(data))
    } catch {
      toast.error('Không xuất được Excel.')
    } finally {
      setExporting(false)
    }
  }

  function apply() {
    const missing: string[] = []
    const invalid: string[] = []
    for (const it of data.items) {
      const editor = isOwner && !itemInfoLocked
      const s = skuOf(it)
      const v = (editor ? s.value : (it.product_sku ?? '')).trim()
      const name = nameOf(it).value || 'Dòng sản phẩm chưa có tên'
      if (!v) missing.push(name)
      else if (editor && !s.globalId) invalid.push(`${name} (${v})`)
    }
    if (missing.length || invalid.length) {
      let msg = ''
      if (missing.length) msg += `Còn dòng chưa có SKU: ${missing.slice(0, 5).join(', ')}. `
      if (invalid.length) msg += `Còn SKU chưa lưu/không khớp global: ${invalid.slice(0, 5).join(', ')}. `
      toast.error(`${msg}Vui lòng lưu SKU hợp lệ trước khi áp dụng max.`)
      return
    }
    void run(async () => {
      await flushNames()
      const res = await thietLap.nwApply(id)
      return `Đã áp dụng max cho ${res.applied_count || 0} dòng cấu hình`
    })
  }

  return (
    <Section
      label="Rà soát phiếu"
      title={`${req.request_title || req.request_code || 'Phiếu đăng ký'} · ${req.status_label || req.status}`}
      description={`${req.request_code ?? ''} · Kho tạo: ${req.source_blog_name_cache || String(req.source_blog_id)}`}
      actions={
        <>
          <ExportButton busy={exporting} onClick={() => void exportDetail()} />
          {isOwner && (
            <>
              {!locked && <Button size="sm" disabled={busy} onClick={() => void setStatus('approved')}>Duyệt</Button>}
              {req.status === 'approved' && <Button size="sm" disabled={busy} onClick={apply}>Áp dụng max</Button>}
              {!locked && <Button size="sm" variant="destructive" disabled={busy} onClick={() => setConfirm({ kind: 'cancel' })}>Hủy</Button>}
            </>
          )}
        </>
      }
    >
      <DataTable className="max-h-[70vh]">
        <TableHeader>
          <TableRow>
            <TableHead rowSpan={2}>Mã SKU</TableHead>
            <TableHead rowSpan={2}>Tên hàng</TableHead>
            <TableHead rowSpan={2}>Hình ảnh</TableHead>
            <TableHead rowSpan={2} className="text-right">Giá bán lẻ đề xuất</TableHead>
            <TableHead rowSpan={2} className="text-right">Tổng cộng</TableHead>
            {data.shops.map((s) => <TableHead key={String(s.request_shop_id)}>{s.target_blog_code_cache || String(s.target_blog_id)}</TableHead>)}
          </TableRow>
          <TableRow>
            {data.shops.map((s) => <TableHead key={String(s.request_shop_id)} className="font-normal">{s.target_blog_name_cache}</TableHead>)}
          </TableRow>
        </TableHeader>
        <TableBody>
          {data.items.length === 0 && <EmptyRow colSpan={5 + data.shops.length}>Phiếu chưa có sản phẩm.</EmptyRow>}
          {data.items.map((it) => {
            const key = String(it.request_item_id)
            const rowVals = values[key] ?? {}
            const total = data.shops.reduce((s, sh) => {
              const v = rowVals[String(sh.request_shop_id)]
              return v && v.max_qty !== null && v.max_qty !== '' && v.max_qty !== undefined ? s + Number(v.max_qty || 0) : s
            }, 0)
            const sk = skuOf(it)
            const st = sk.error ? { text: sk.error, tone: 'invalid' } : sk.checking ? { text: 'Đang kiểm tra SKU global...', tone: 'warning' } : skuStatus(sk.value, sk.saved, sk.globalId)
            const nm = nameOf(it)
            return (
              <TableRow key={key} className="align-top">
                <TableCell className="min-w-40">
                  {isOwner && !itemInfoLocked ? (
                    <div className="flex flex-col gap-1">
                      <Input aria-label={`SKU dòng ${key}`} className="h-7" placeholder="Nhập SKU" value={sk.value} aria-invalid={!!sk.error}
                        onChange={(e) => setSkus((m) => ({ ...m, [key]: { ...sk, value: e.target.value, error: '', globalId: e.target.value.trim() === sk.saved.trim() ? sk.globalId : '' } }))} />
                      <Button size="xs" variant="outline" disabled={sk.checking} onClick={() => void saveSku(it).catch((e: unknown) => toast.error(e instanceof Error ? e.message : 'Có lỗi xảy ra.'))}>
                        Lưu SKU
                      </Button>
                      <small className={cn(st.tone === 'valid' ? 'text-success' : st.tone === 'invalid' ? 'text-destructive' : 'text-warning')}>{st.text}</small>
                    </div>
                  ) : (
                    <span className={cn(!it.product_sku && 'text-destructive')}>{it.product_sku || 'Chưa có SKU'}</span>
                  )}
                </TableCell>
                <TableCell className="min-w-56 whitespace-normal">
                  {isOwner && !itemInfoLocked ? (
                    <>
                      <Textarea aria-label={`Tên hàng dòng ${key}`} rows={3} value={nm.value} aria-invalid={nm.error} onChange={(e) => typeName(it, e.target.value)} />
                      {nm.status && <small className={cn(nm.error ? 'text-destructive' : 'text-muted-foreground')}>{nm.status}</small>}
                    </>
                  ) : (
                    <div>{it.product_name}</div>
                  )}
                  {isOwner && !locked && (
                    <Button size="xs" variant="destructive" className="mt-2" onClick={() => setConfirm({ kind: 'delete', itemId: Number(it.request_item_id) })}>
                      Xóa dòng
                    </Button>
                  )}
                </TableCell>
                <TableCell>{it.thumbnail_url ? <img src={it.thumbnail_url} alt="" className="size-16 rounded object-cover" /> : null}</TableCell>
                <TableCell className="text-right whitespace-nowrap">{money(it.suggested_price)}</TableCell>
                <TableCell className="text-right font-semibold">{qty(total)}</TableCell>
                {data.shops.map((sh) => {
                  const v = rowVals[String(sh.request_shop_id)] ?? {}
                  const canEdit = !locked && (isOwner || Number(sh.target_blog_id) === blogId)
                  return (
                    <TableCell key={String(sh.request_shop_id)} className="min-w-28">
                      {canEdit ? (
                        <CellEditor
                          requestId={id}
                          itemId={Number(it.request_item_id)}
                          shopId={Number(sh.request_shop_id)}
                          source={isOwner ? 'warehouse' : 'shop'}
                          maxQty={qty(v.max_qty)}
                          note={v.note ?? ''}
                          label={`${it.product_name ?? key} — ${sh.target_blog_name_cache ?? ''}`}
                        />
                      ) : (
                        <>
                          <div>{qty(v.max_qty)}</div>
                          {v.note && <small className="text-muted-foreground">{v.note}</small>}
                        </>
                      )}
                    </TableCell>
                  )
                })}
              </TableRow>
            )
          })}
        </TableBody>
      </DataTable>
      {data.logs.length > 0 && <h3 className="text-sm font-semibold">Nhật ký thay đổi gần đây</h3>}
      <LogList
        logs={data.logs}
        render={(i) => {
          const log = data.logs[i]!
          return (
            <>
              <b>{logActionLabel(log.action)}</b> · {log.note || ''}
              <br />
              <small className="text-muted-foreground">{log.created_at || ''}</small>
            </>
          )
        }}
      />
      <ConfirmDialog
        open={confirm !== null}
        onOpenChange={(o) => !o && setConfirm(null)}
        title={confirm?.kind === 'delete' ? 'Xóa dòng sản phẩm này khỏi phiếu?' : 'Hủy phiếu này?'}
        destructive
        confirmLabel={confirm?.kind === 'delete' ? 'Xóa dòng' : 'Hủy phiếu'}
        onConfirm={() => {
          const c = confirm
          setConfirm(null)
          if (c?.kind === 'delete')
            void run(async () => {
              await thietLap.nwDeleteItem(id, c.itemId)
              return 'Đã xóa dòng'
            })
          else if (c?.kind === 'cancel') void setStatus('cancelled')
        }}
      />
    </Section>
  )
}

/** Một ô max của shop: gõ số hoặc ghi chú → 450 ms sau tự lưu (saveCell() cũ), lưu xong tải lại phiếu. */
function CellEditor(p: { requestId: number; itemId: number; shopId: number; source: 'warehouse' | 'shop'; maxQty: string; note: string; label: string }) {
  const refresh = useRefreshThietLap()
  const [max, setMax] = useState(p.maxQty)
  const [note, setNote] = useState(p.note)
  const timer = useRef<ReturnType<typeof setTimeout> | undefined>(undefined)
  useEffect(() => () => clearTimeout(timer.current), [])
  function schedule(nextMax: string, nextNote: string) {
    clearTimeout(timer.current)
    timer.current = setTimeout(() => {
      thietLap
        .nwCell(p.requestId, { request_item_id: p.itemId, request_shop_id: p.shopId, max_qty: nextMax, note: nextNote, source: p.source })
        .then(() => {
          toast.success('Đã lưu ô đăng ký')
          void refresh('nw-detail')
          void refresh('nw-list')
        })
        .catch((e: unknown) => toast.error(e instanceof Error ? e.message : 'Có lỗi xảy ra.'))
    }, 450)
  }
  return (
    <div className="flex flex-col gap-1">
      <Input type="number" min={0} step={1} aria-label={`Max ${p.label}`} className="h-7 w-24 text-right" value={max}
        onChange={(e) => {
          setMax(e.target.value)
          schedule(e.target.value, note)
        }} />
      <Input aria-label={`Ghi chú ${p.label}`} className="h-7 w-24 text-xs" placeholder="Ghi chú" value={note}
        onChange={(e) => {
          setNote(e.target.value)
          schedule(max, e.target.value)
        }} />
    </div>
  )
}
