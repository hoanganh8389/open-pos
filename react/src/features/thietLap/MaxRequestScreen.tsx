// [2026-11-25 Võ Hoàng] Khung chung 2 màn Đăng ký max trên POS React: phiếu MH17 của kế toán (lập, sửa nháp, gửi, huỷ nháp, xem) (đóng góp)
import { useMemo, useState, type ReactNode } from 'react'
import { ChevronLeft, ChevronRight, Eye, FileUp, Pencil, Plus, Search, Send, Sparkles, Trash2, X } from 'lucide-react'
import { toast } from 'sonner'
import { useCatalogSearch } from '@/api/hooks'
import { useMaxRequest, useMaxRequestList, useParentBranch, useRefreshMaxRequests } from '@/api/hooks/maxRequests'
import { maxRequests, type MaxRequest, type MaxRequestInput, type MaxRequestKind } from '@/api/maxRequests'
import { useSession } from '@/api/session'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { cn } from '@/lib/utils'
import { ConfirmDialog } from '@/shared/overlay/ConfirmDialog'
import { downloadXlsxBook, fileStamp } from '@/shared/excel'
import { ExportButton, RefreshButton } from '@/shared/ui/actions'
import { DataTable, Empty, EmptyRow, FilterBar, PageShell, Section, Select } from '@/shared/ui/page'
import { ErrorState, LoadingState, PageState } from '@/shared/ui/states'
import { useDebounced } from '@/features/khoTonXuat/useDebounced'
import { StatusBadge, TabBar } from './parts'
import { StockMaxImportDialog } from './StockMaxImportDialog'
import {
  emptyNewRow, existingHint, existingPayload, existingRowsFromImport, existingTemplate, isOwnDraft, matchesRequest, mergeRows, mh17DetailSheet, mh17ListSheet,
  newPayload, newRowErrors, newRowFromItem, newRowsFromImport, newTemplate, parseExistingSheet, parseNewSheet, rowFromItem, rowFromSuggest, statusLabel, touchesShop, when,
  type ExistingRow, type NewRow,
} from './maxRequest'
import { qty } from './thietLap'

// Shop chạy POS React gửi phiếu đăng ký max thẳng vào MH17 "Phiếu đăng ký tồn max (shop)" của kế toán — một nơi sự thật; kế toán / mua
// hàng duyệt ở MH17 (duyệt = ghi Tồn max MH16). Máy bán (mọi nhân viên, kể cả thu ngân): lập, sửa nháp, gửi duyệt, huỷ nháp của mình,
// xem trạng thái — không có nút duyệt. Phiếu cũ ở bảng website giữ nguyên, chỉ xem ở tab "Phiếu cũ (website)".

type Tab = 'list' | 'edit' | 'detail' | 'legacy'
const PAGE = 100

const errText = (e: unknown) => (e instanceof Error && e.message ? e.message : 'Có lỗi xảy ra.')
const firstError = (errors: string[]) => (errors.length > 1 ? `${errors[0]} (và ${errors.length - 1} lỗi khác)` : errors[0]!)

export function MaxRequestScreen({ kind, title, legacy }: { kind: MaxRequestKind; title: string; legacy: ReactNode }) {
  const shop = useSession((s) => s.branchCode)
  const userName = useSession((s) => s.user?.name ?? null)
  const parent = useParentBranch(kind === 'new_item' ? shop : null)
  const refresh = useRefreshMaxRequests()
  const [tab, setTab] = useState<Tab>('list')
  const [openId, setOpenId] = useState<string | null>(null)
  /** Phiếu đang soạn: 'new' = phiếu mới, còn lại = nháp đang sửa. */
  const [editing, setEditing] = useState<MaxRequest | 'new' | null>(null)
  const parentCode = kind === 'new_item' ? (parent.data ?? null) : null
  const blocked =
    kind !== 'new_item' || parent.isLoading
      ? null
      : parent.error
        ? 'Phiên máy bán chưa đọc được phân cấp chi nhánh ở kế toán (MH15) nên chưa lập được phiếu hàng mới — nhờ kế toán / mua hàng lập ở MH17.'
        : !parentCode
          ? `Shop ${shop ?? ''} chưa xếp vào chi nhánh cha ở kế toán (MH15) — phiếu hàng mới lập ở chi nhánh cha.`
          : null
  const canCreate = !!shop && (kind === 'existing' || !!parentCode)

  const open = (id: string) => {
    setOpenId(id)
    setTab('detail')
  }
  const startEdit = (r: MaxRequest | 'new') => {
    setEditing(r)
    setTab('edit')
  }
  const saved = (id: string) => {
    setEditing(null)
    refresh()
    open(id)
  }

  return (
    <PageShell
      title={title}
      note={shop ? `Chi nhánh ${shop}${userName ? ` · ${userName}` : ''} · phiếu gửi phần mềm kế toán (MH17), kế toán / mua hàng duyệt` : undefined}
      actions={
        <>
          {canCreate && (
            <Button size="sm" onClick={() => startEdit('new')}>
              <Plus /> Tạo phiếu
            </Button>
          )}
          <RefreshButton onClick={refresh} />
        </>
      }
    >
      {!shop ? (
        <ErrorState title="Phiên máy bán chưa có chi nhánh — mở lại máy bán từ website." />
      ) : (
        <>
          <TabBar<Tab>
            value={tab}
            onChange={setTab}
            tabs={[
              { key: 'list', label: 'Phiếu đăng ký' },
              { key: 'edit', label: editing && editing !== 'new' ? `Sửa nháp ${editing.code}` : 'Tạo phiếu', hidden: !editing },
              { key: 'detail', label: 'Chi tiết phiếu', hidden: !openId },
              { key: 'legacy', label: 'Phiếu cũ (website)' },
            ]}
          />
          {blocked && tab !== 'legacy' && <p className="text-sm text-warning">{blocked}</p>}
          {tab === 'list' && <RequestList kind={kind} shop={shop} parentCode={parentCode} ready={kind === 'existing' || !parent.isLoading} onOpen={open} />}
          {tab === 'edit' && editing && (
            <div>
              {kind === 'existing' ? (
                <ExistingEditor key={editing === 'new' ? 'new' : editing.id} shop={shop} initial={editing === 'new' ? null : editing} onSaved={saved} />
              ) : parentCode || editing !== 'new' ? (
                <NewEditor
                  key={editing === 'new' ? 'new' : editing.id}
                  shop={shop}
                  parentCode={editing === 'new' ? parentCode! : editing.branchCode}
                  initial={editing === 'new' ? null : editing}
                  onSaved={saved}
                />
              ) : null}
            </div>
          )}
          {tab === 'detail' && openId && <RequestDetail id={openId} shop={shop} userName={userName} onEdit={startEdit} onChanged={refresh} />}
          {tab === 'legacy' && legacy}
        </>
      )}
    </PageShell>
  )
}

/* ── Danh sách phiếu MH17 ─────────────────────────────────────────────────────────────────────────────────────────────── */

function RequestList({ kind, shop, parentCode, ready, onOpen }: { kind: MaxRequestKind; shop: string; parentCode: string | null; ready: boolean; onOpen: (id: string) => void }) {
  const [search, setSearch] = useState('')
  const [status, setStatus] = useState('')
  const q = useDebounced(search, 250)
  // Hàng có sẵn: phiếu của chính shop. Hàng mới: phiếu lập ở chi nhánh cha (chưa biết cha thì lấy hết) có dòng mang max của shop.
  const list = useMaxRequestList({ kind, status, branchCode: kind === 'existing' ? shop : (parentCode ?? undefined) }, ready)
  const rows = useMemo(
    () => (list.data ?? []).filter((r) => (kind === 'existing' ? r.branchCode === shop : r.branchCode === shop || touchesShop(r, shop))).filter((r) => matchesRequest(r, q)),
    [list.data, kind, shop, q],
  )
  const [exporting, setExporting] = useState(false)
  async function exportList() {
    setExporting(true)
    try {
      await downloadXlsxBook(`dang-ky-max-${kind === 'existing' ? 'hang-co-san' : 'hang-moi'}-${fileStamp()}.xlsx`, [mh17ListSheet(rows)])
    } catch {
      toast.error('Không xuất được Excel.')
    } finally {
      setExporting(false)
    }
  }
  return (
    <Section
      title="Phiếu đăng ký tồn max"
      description="Phiếu của chi nhánh này ở phần mềm kế toán. Nháp: còn sửa được; gửi duyệt xong chờ kế toán / mua hàng duyệt ở MH17."
      actions={<ExportButton busy={exporting || !list.data} onClick={() => void exportList()} />}
    >
      <FilterBar>
        <Input type="search" aria-label="Tìm phiếu" className="w-72" placeholder="Tìm mã phiếu, tiêu đề, mã / tên hàng..." value={search} onChange={(e) => setSearch(e.target.value)} />
        <Select aria-label="Trạng thái" value={status} onChange={(e) => setStatus(e.target.value)}>
          <option value="">Tất cả trạng thái</option>
          <option value="draft">Nháp</option>
          <option value="submitted">Chờ duyệt</option>
          <option value="approved">Đã duyệt</option>
          <option value="cancelled">Đã huỷ</option>
        </Select>
      </FilterBar>
      <PageState ready={!!list.data} error={list.error} errorTitle="Không tải được phiếu đăng ký từ kế toán" onRetry={() => void list.refetch()}>
        <DataTable framed={false}>
          <TableHeader>
            <TableRow>
              <TableHead>Phiếu</TableHead>
              <TableHead>Trạng thái</TableHead>
              <TableHead>Người lập</TableHead>
              <TableHead>Thời gian</TableHead>
              <TableHead />
            </TableRow>
          </TableHeader>
          <TableBody>
            {rows.length === 0 && <EmptyRow colSpan={5}>Chưa có phiếu đăng ký max nào.</EmptyRow>}
            {rows.map((r) => (
              <TableRow key={r.id}>
                <TableCell>
                  <div className="font-medium">{r.title || r.code}</div>
                  <div className="text-xs text-muted-foreground">
                    {r.code} · {r.itemCount} dòng{r.kind === 'new_item' && r.unlinked ? ` · ${r.unlinked} dòng chờ gắn mã` : ''}
                  </div>
                </TableCell>
                <TableCell><StatusBadge status={r.status} label={statusLabel(r.status)} /></TableCell>
                <TableCell>{r.createdBy || '-'}</TableCell>
                <TableCell className="text-xs whitespace-nowrap text-muted-foreground">
                  <div>Lập: {when(r.createdAt)}</div>
                  <div>Cập nhật: {when(r.updatedAt)}</div>
                </TableCell>
                <TableCell className="text-right">
                  <Button size="sm" onClick={() => onOpen(r.id)} aria-label={`Mở phiếu ${r.code}`}>
                    <Eye /> Mở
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

/* ── Chi tiết phiếu ───────────────────────────────────────────────────────────────────────────────────────────────────── */

function RequestDetail({ id, shop, userName, onEdit, onChanged }: { id: string; shop: string; userName: string | null; onEdit: (r: MaxRequest) => void; onChanged: () => void }) {
  const d = useMaxRequest(id)
  const [busy, setBusy] = useState(false)
  const [confirmCancel, setConfirmCancel] = useState(false)
  const [exporting, setExporting] = useState(false)
  if (d.isLoading) return <LoadingState />
  if (d.error) return <ErrorState title="Không mở được phiếu" error={d.error} onRetry={() => void d.refetch()} />
  const r = d.data
  if (!r) return null
  const own = isOwnDraft(r, userName)

  async function run(fn: () => Promise<MaxRequest>, done: (x: MaxRequest) => string) {
    setBusy(true)
    try {
      const x = await fn()
      toast.success(done(x))
      onChanged()
    } catch (e) {
      toast.error(errText(e))
    } finally {
      setBusy(false)
    }
  }
  const submit = (x: MaxRequest) =>
    run(
      () => maxRequests.update(x.id, { kind: x.kind, branchCode: x.branchCode, title: x.title, note: x.note, items: x.items, submit: true, source: 'pos' }),
      (res) => (res.status === 'approved' ? 'Đã gửi — phiếu được duyệt tự động.' : 'Đã gửi phiếu cho kế toán duyệt.'),
    )
  async function exportDetail(x: MaxRequest) {
    setExporting(true)
    try {
      await downloadXlsxBook(`${x.code || `dang-ky-max-${x.id}`}.xlsx`, [mh17DetailSheet(x, shop)])
    } catch {
      toast.error('Không xuất được Excel.')
    } finally {
      setExporting(false)
    }
  }

  return (
    <Section
      label="Chi tiết phiếu"
      title={`${r.title || 'Phiếu đăng ký tồn max'} · ${statusLabel(r.status)}`}
      description={`${r.code} · ${r.branchCode}${r.branchName ? ` — ${r.branchName}` : ''} · lập bởi ${r.createdBy || '-'} lúc ${when(r.createdAt)}${r.approvedBy ? ` · duyệt bởi ${r.approvedBy} lúc ${when(r.approvedAt)}` : ''}`}
      actions={
        <>
          <ExportButton busy={exporting} onClick={() => void exportDetail(r)} />
          {own && (
            <>
              <Button size="sm" variant="outline" disabled={busy} onClick={() => onEdit(r)}>
                <Pencil /> Sửa nháp
              </Button>
              <Button size="sm" disabled={busy} onClick={() => void submit(r)}>
                <Send /> Gửi duyệt
              </Button>
              <Button size="sm" variant="destructive" disabled={busy} onClick={() => setConfirmCancel(true)}>
                <X /> Huỷ nháp
              </Button>
            </>
          )}
        </>
      }
    >
      <div className="flex flex-wrap items-center gap-3 text-sm">
        <StatusBadge status={r.status} label={statusLabel(r.status)} />
        <span><b className="text-base">{r.itemCount}</b> dòng</span>
        {r.status === 'submitted' && <span className="text-muted-foreground">Chờ kế toán / mua hàng duyệt ở MH17.</span>}
        {r.status === 'approved' && <span className="text-success">Đã ghi tồn max{r.pendingApply ? ` (còn ${r.pendingApply} dòng chờ gắn mã)` : ''}.</span>}
        {r.status === 'draft' && !own && <span className="text-muted-foreground">Nháp của người khác — chỉ xem.</span>}
      </div>
      {r.note && <p className="text-sm">Ghi chú: {r.note}</p>}
      {r.kind === 'existing' ? (
        <DataTable>
          <TableHeader>
            <TableRow>
              <TableHead>Mã hàng</TableHead>
              <TableHead>Tên hàng</TableHead>
              <TableHead className="text-right">Max hiện tại</TableHead>
              <TableHead className="text-right">Max gợi ý</TableHead>
              <TableHead className="text-right">Bán / ngày</TableHead>
              <TableHead className="text-right">Max đề nghị</TableHead>
              <TableHead>Ghi chú</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {r.items.length === 0 && <EmptyRow colSpan={7}>Phiếu chưa có dòng.</EmptyRow>}
            {r.items.map((i) => (
              <TableRow key={i.key}>
                <TableCell className="font-semibold whitespace-nowrap">{i.sku}</TableCell>
                <TableCell className="max-w-xs whitespace-normal">{i.name}</TableCell>
                <TableCell className="text-right text-muted-foreground">{qty(i.currentMax) || '-'}</TableCell>
                <TableCell className="text-right text-muted-foreground">{qty(i.suggestedMax) || '-'}</TableCell>
                <TableCell className="text-right text-muted-foreground">{qty(i.avgPerDay) || '-'}</TableCell>
                <TableCell className="text-right font-semibold text-primary">{qty(i.proposedMax)}</TableCell>
                <TableCell className="text-muted-foreground">{i.note || '-'}</TableCell>
              </TableRow>
            ))}
          </TableBody>
        </DataTable>
      ) : (
        <DataTable>
          <TableHeader>
            <TableRow>
              <TableHead>Tên hàng</TableHead>
              <TableHead>Mã NCC / barcode</TableHead>
              <TableHead>ĐVT</TableHead>
              <TableHead className="text-right">Quy cách</TableHead>
              <TableHead className="text-right">Max {shop}</TableHead>
              <TableHead>Mã hàng (kế toán gắn)</TableHead>
              <TableHead>Ghi chú</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {r.items.length === 0 && <EmptyRow colSpan={7}>Phiếu chưa có dòng.</EmptyRow>}
            {r.items.map((i) => (
              <TableRow key={i.key}>
                <TableCell className="max-w-xs font-medium whitespace-normal">{i.name}</TableCell>
                <TableCell>{i.nccSku || '-'}</TableCell>
                <TableCell>{i.unit || '-'}</TableCell>
                <TableCell className="text-right">{qty(i.pack) || '-'}</TableCell>
                <TableCell className="text-right font-semibold text-primary">{qty(i.maxByShop?.[shop]) || '-'}</TableCell>
                <TableCell className={cn(!i.sku && 'text-muted-foreground italic')}>{i.sku || 'Chờ gắn mã'}</TableCell>
                <TableCell className="text-muted-foreground">{i.note || '-'}</TableCell>
              </TableRow>
            ))}
          </TableBody>
        </DataTable>
      )}
      <ConfirmDialog
        open={confirmCancel}
        onOpenChange={setConfirmCancel}
        title={`Huỷ phiếu nháp ${r.code}?`}
        description="Phiếu chuyển sang Đã huỷ ở kế toán, không sửa lại được."
        confirmLabel="Huỷ phiếu"
        destructive
        onConfirm={() => void run(() => maxRequests.cancel(r.id), () => 'Đã huỷ phiếu nháp.')}
      />
    </Section>
  )
}

/* ── Lưu (lập mới / sửa nháp) ─────────────────────────────────────────────────────────────────────────────────────────── */

function useSave(initial: MaxRequest | null, onSaved: (id: string) => void) {
  const [busy, setBusy] = useState(false)
  async function save(build: (submit: boolean) => { body?: MaxRequestInput; errors: string[] }, submit: boolean) {
    const { body, errors } = build(submit)
    if (!body) return void toast.error(firstError(errors))
    setBusy(true)
    try {
      const res = initial ? await maxRequests.update(initial.id, body) : await maxRequests.create(body)
      toast.success(!submit ? 'Đã lưu nháp phiếu đăng ký max.' : res.status === 'approved' ? 'Đã gửi — phiếu được duyệt tự động.' : 'Đã gửi phiếu cho kế toán duyệt.')
      onSaved(res.id)
    } catch (e) {
      toast.error(errText(e))
    } finally {
      setBusy(false)
    }
  }
  return { busy, save }
}

function HeadFields({ title, note, onTitle, onNote }: { title: string; note: string; onTitle: (v: string) => void; onNote: (v: string) => void }) {
  return (
    <div className="grid grid-cols-1 gap-3 md:grid-cols-2">
      <div className="flex flex-col gap-1">
        <Label htmlFor="mh17-title">Tiêu đề phiếu</Label>
        <Input id="mh17-title" maxLength={200} placeholder="VD: Đăng ký max tháng này" value={title} onChange={(e) => onTitle(e.target.value)} />
      </div>
      <div className="flex flex-col gap-1">
        <Label htmlFor="mh17-note">Ghi chú phiếu</Label>
        <Input id="mh17-note" maxLength={1000} placeholder="Ghi chú cho kế toán / mua hàng" value={note} onChange={(e) => onNote(e.target.value)} />
      </div>
    </div>
  )
}

function SaveButtons({ busy, onSave }: { busy: boolean; onSave: (submit: boolean) => void }) {
  return (
    <>
      <Button size="sm" variant="outline" disabled={busy} onClick={() => onSave(false)}>
        Lưu nháp
      </Button>
      <Button size="sm" disabled={busy} onClick={() => onSave(true)}>
        <Send /> {busy ? 'Đang gửi…' : 'Gửi duyệt'}
      </Button>
    </>
  )
}

/* ── Soạn phiếu hàng có sẵn ───────────────────────────────────────────────────────────────────────────────────────────── */

function ExistingEditor({ shop, initial, onSaved }: { shop: string; initial: MaxRequest | null; onSaved: (id: string) => void }) {
  const [title, setTitle] = useState(initial?.title ?? '')
  const [note, setNote] = useState(initial?.note ?? '')
  const [rows, setRows] = useState<ExistingRow[]>(() => (initial?.items ?? []).map(rowFromItem))
  const [page, setPage] = useState(1)
  const [suggesting, setSuggesting] = useState(false)
  const [suggestError, setSuggestError] = useState<unknown>(null)
  const [search, setSearch] = useState('')
  const term = useDebounced(search, 300)
  const found = useCatalogSearch(term)
  const [importOpen, setImportOpen] = useState(false)
  const { busy, save } = useSave(initial, onSaved)
  const willSend = rows.filter((r) => existingHint(r).send).length

  async function loadSuggest() {
    setSuggesting(true)
    setSuggestError(null)
    try {
      const s = await maxRequests.suggest(shop)
      setRows((cur) => mergeRows(cur, s.map(rowFromSuggest)))
      if (!s.length) toast.info('Kế toán chưa có dòng gợi ý cho chi nhánh này.')
    } catch (e) {
      setSuggestError(e)
    } finally {
      setSuggesting(false)
    }
  }
  const patch = (sku: string, p: Partial<ExistingRow>) => setRows((all) => all.map((r) => (r.sku === sku ? { ...r, ...p } : r)))
  const total = rows.length
  const pages = Math.max(1, Math.ceil(total / PAGE))
  const view = rows.slice((page - 1) * PAGE, page * PAGE)

  return (
    <Section
      label="Soạn phiếu"
      title={initial ? `Sửa nháp ${initial.code}` : 'Tạo phiếu đăng ký max hàng có sẵn'}
      description="Tải gợi ý của kế toán (bán / ngày, max gợi ý, max hiện tại) hoặc tìm mã hàng để thêm. Dòng trống hoặc Max đề nghị bằng Max hiện tại tự bỏ qua."
      actions={
        <>
          <Button size="sm" variant="outline" onClick={() => setImportOpen(true)}>
            <FileUp /> Nhập Excel
          </Button>
          <Button size="sm" variant="outline" disabled={suggesting} onClick={() => void loadSuggest()}>
            <Sparkles /> {suggesting ? 'Đang tải gợi ý…' : 'Tải gợi ý của shop'}
          </Button>
          <SaveButtons busy={busy} onSave={(submit) => void save((s) => existingPayload(rows, { branchCode: shop, title, note }, s), submit)} />
        </>
      }
    >
      <HeadFields title={title} note={note} onTitle={setTitle} onNote={setNote} />
      {suggestError ? <ErrorState title="Không tải được gợi ý của kế toán — vẫn thêm mã bằng ô tìm hoặc Excel" error={suggestError} /> : null}
      <div className="flex flex-col gap-2">
        <div className="flex flex-wrap items-center gap-2">
          <Search className="size-4 text-muted-foreground" />
          <Input type="search" aria-label="Tìm mã hàng để thêm" className="max-w-md flex-1" placeholder="Tìm mã, tên hàng, barcode để thêm dòng..." value={search} onChange={(e) => setSearch(e.target.value)} />
          <span className="text-sm text-muted-foreground">{total} mã{willSend > 0 ? ` · sẽ gửi ${willSend}` : ''}</span>
        </div>
        {term.trim() && (
          <ul aria-label="Kết quả tìm mã hàng" className="flex flex-wrap gap-1">
            {found.isFetching && !found.data && <li className="text-sm text-muted-foreground">Đang tìm…</li>}
            {found.data?.length === 0 && <li className="text-sm text-muted-foreground">Không thấy mã hàng.</li>}
            {found.data?.slice(0, 12).map((p) => (
              <li key={p.sku}>
                <Button
                  size="xs"
                  variant="outline"
                  aria-label={`Thêm ${p.sku}`}
                  onClick={() => {
                    setRows((cur) => mergeRows(cur, [{ key: p.sku, sku: p.sku, name: p.name, unit: p.unitName, raw: '', note: '' }]))
                    setSearch('')
                  }}
                >
                  <Plus /> {p.sku} · {p.name}
                </Button>
              </li>
            ))}
          </ul>
        )}
      </div>
      <DataTable framed className="max-h-[60vh]">
        <TableHeader>
          <TableRow>
            <TableHead>Mã hàng</TableHead>
            <TableHead>Tên hàng</TableHead>
            <TableHead className="text-right">Max hiện tại</TableHead>
            <TableHead className="text-right">Max gợi ý</TableHead>
            <TableHead className="text-center">Bán / ngày</TableHead>
            <TableHead>Max đề nghị</TableHead>
            <TableHead>Ghi chú dòng</TableHead>
            <TableHead>Cảnh báo</TableHead>
            <TableHead />
          </TableRow>
        </TableHeader>
        <TableBody>
          {total === 0 && <EmptyRow colSpan={9}>Bấm "Tải gợi ý của shop", tìm mã hàng hoặc nhập Excel để bắt đầu.</EmptyRow>}
          {view.map((r) => {
            const h = existingHint(r)
            return (
              <TableRow key={r.sku} className={cn(h.send && 'bg-success/10', h.tone === 'danger' && 'bg-destructive/10')}>
                <TableCell className="font-semibold">{r.sku}</TableCell>
                <TableCell className="max-w-xs whitespace-normal">{r.name}</TableCell>
                <TableCell className="text-right">{r.currentMax === undefined ? '-' : qty(r.currentMax)}</TableCell>
                <TableCell className="text-right text-muted-foreground">{r.suggestedMax === undefined ? '-' : qty(r.suggestedMax)}</TableCell>
                <TableCell className="text-center text-muted-foreground">{r.avgPerDay ? `${qty(r.avgPerDay)}${r.windowDays ? ` (${r.windowDays} ngày)` : ''}` : '-'}</TableCell>
                <TableCell>
                  <Input type="number" min={0} step={1} className="h-7 w-24" placeholder={r.suggestedMax ? qty(r.suggestedMax) : 'Max'} aria-label={`Max đề nghị ${r.sku}`}
                    value={r.raw} onChange={(e) => patch(r.sku, { raw: e.target.value })} />
                </TableCell>
                <TableCell>
                  <Input className="h-7 w-40" maxLength={300} placeholder="Ghi chú dòng" aria-label={`Ghi chú ${r.sku}`} value={r.note} onChange={(e) => patch(r.sku, { note: e.target.value })} />
                </TableCell>
                <TableCell className={cn('text-xs', h.tone === 'danger' && 'text-destructive', h.tone === 'success' && 'text-success', h.tone === 'muted' && 'text-muted-foreground')}>{h.text}</TableCell>
                <TableCell>
                  <Button size="icon-xs" variant="ghost" aria-label={`Bỏ dòng ${r.sku}`} onClick={() => setRows((all) => all.filter((x) => x.sku !== r.sku))}>
                    <Trash2 />
                  </Button>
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
      <StockMaxImportDialog
        open={importOpen}
        onOpenChange={setImportOpen}
        description='Cột "Mã hàng" và "Max đề nghị" bắt buộc; "Tên hàng", "Ghi chú" không bắt buộc. Mã đã có trên bảng thì giữ số đang gõ. Kế toán kiểm mã khi lưu phiếu.'
        templateName="mau-dang-ky-max-hang-co-san.xlsx"
        template={existingTemplate}
        parse={parseExistingSheet}
        onImport={(imported) => setRows((cur) => mergeRows(cur, existingRowsFromImport(imported)))}
      />
    </Section>
  )
}

/* ── Soạn phiếu hàng mới ──────────────────────────────────────────────────────────────────────────────────────────────── */

function NewEditor({ shop, parentCode, initial, onSaved }: { shop: string; parentCode: string; initial: MaxRequest | null; onSaved: (id: string) => void }) {
  const [title, setTitle] = useState(initial?.title ?? '')
  const [note, setNote] = useState(initial?.note ?? '')
  const [rows, setRows] = useState<NewRow[]>(() => (initial?.items.length ? initial.items.map((i) => newRowFromItem(i, shop)) : [emptyNewRow()]))
  const [importOpen, setImportOpen] = useState(false)
  const { busy, save } = useSave(initial, onSaved)
  const patch = (key: string, p: Partial<NewRow>) => setRows((all) => all.map((r) => (r.key === key ? { ...r, ...p } : r)))

  return (
    <Section
      label="Soạn phiếu"
      title={initial ? `Sửa nháp ${initial.code}` : 'Tạo phiếu đăng ký max hàng mới'}
      description={`Hàng chưa có mã: ghi tên, mã NCC / barcode, ĐVT, quy cách và max cho shop ${shop}. Phiếu lập ở chi nhánh cha ${parentCode}; kế toán gắn mã hàng khi duyệt.`}
      actions={
        <>
          <Button size="sm" variant="outline" onClick={() => setImportOpen(true)}>
            <FileUp /> Nhập Excel
          </Button>
          <Button size="sm" variant="outline" onClick={() => setRows((all) => [...all, emptyNewRow()])}>
            <Plus /> Thêm dòng
          </Button>
          <SaveButtons busy={busy} onSave={(submit) => void save((s) => newPayload(rows, { parentCode, shop, title, note }, s), submit)} />
        </>
      }
    >
      <HeadFields title={title} note={note} onTitle={setTitle} onNote={setNote} />
      {rows.length === 0 ? (
        <Empty>Bấm "Thêm dòng" hoặc nhập Excel để bắt đầu.</Empty>
      ) : (
        <DataTable>
          <TableHeader>
            <TableRow>
              <TableHead>#</TableHead>
              <TableHead>Tên hàng *</TableHead>
              <TableHead>Mã NCC / barcode</TableHead>
              <TableHead>ĐVT</TableHead>
              <TableHead>Quy cách</TableHead>
              <TableHead>Max {shop} *</TableHead>
              <TableHead>Ghi chú</TableHead>
              <TableHead>Kiểm tra</TableHead>
              <TableHead />
            </TableRow>
          </TableHeader>
          <TableBody>
            {rows.map((r, i) => {
              const e = newRowErrors(r)
              const n = i + 1
              return (
                <TableRow key={r.key} className={cn(e.length > 0 && 'bg-destructive/10')}>
                  <TableCell className="text-muted-foreground">{n}</TableCell>
                  <TableCell>
                    <Input className="h-7 min-w-48" maxLength={500} aria-label={`Tên hàng dòng ${n}`} value={r.name} onChange={(ev) => patch(r.key, { name: ev.target.value })} />
                  </TableCell>
                  <TableCell>
                    <Input className="h-7 w-36" maxLength={64} aria-label={`Mã NCC dòng ${n}`} value={r.nccSku} onChange={(ev) => patch(r.key, { nccSku: ev.target.value })} />
                  </TableCell>
                  <TableCell>
                    <Input className="h-7 w-20" maxLength={32} aria-label={`ĐVT dòng ${n}`} value={r.unit} onChange={(ev) => patch(r.key, { unit: ev.target.value })} />
                  </TableCell>
                  <TableCell>
                    <Input type="number" min={0} className="h-7 w-20" aria-label={`Quy cách dòng ${n}`} value={r.pack} onChange={(ev) => patch(r.key, { pack: ev.target.value })} />
                  </TableCell>
                  <TableCell>
                    <Input type="number" min={0} step={1} className="h-7 w-20" aria-label={`Max dòng ${n}`} value={r.raw} onChange={(ev) => patch(r.key, { raw: ev.target.value })} />
                  </TableCell>
                  <TableCell>
                    <Input className="h-7 w-40" maxLength={300} aria-label={`Ghi chú dòng ${n}`} value={r.note} onChange={(ev) => patch(r.key, { note: ev.target.value })} />
                  </TableCell>
                  <TableCell className={cn('text-xs', e.length ? 'text-destructive' : 'text-muted-foreground')}>{e.length ? e.join(', ') : r.base?.sku ? `Mã ${r.base.sku}` : '-'}</TableCell>
                  <TableCell>
                    <Button size="icon-xs" variant="ghost" aria-label={`Bỏ dòng ${n}`} onClick={() => setRows((all) => all.filter((x) => x.key !== r.key))}>
                      <Trash2 />
                    </Button>
                  </TableCell>
                </TableRow>
              )
            })}
          </TableBody>
        </DataTable>
      )}
      <StockMaxImportDialog
        open={importOpen}
        onOpenChange={setImportOpen}
        description={`Cột "Tên hàng" và "Max shop" bắt buộc; "Mã hàng NCC / barcode", "ĐVT", "Quy cách", "Ghi chú" không bắt buộc. Max là của shop ${shop}.`}
        templateName="mau-dang-ky-max-hang-moi.xlsx"
        template={newTemplate}
        parse={parseNewSheet}
        onImport={(imported) => setRows((cur) => [...cur.filter((r) => r.name.trim() || r.raw.trim()), ...newRowsFromImport(imported)])}
      />
    </Section>
  )
}
