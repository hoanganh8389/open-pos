// [2026-11-25 Võ Hoàng] Màn "Đề nghị chuyển kho" thay trang pos-transfer-request (danh sách phiếu đề nghị điều chuyển) (đóng góp)
import { useState, type ReactNode } from 'react'
import { ConfirmDialog } from '@/shared/overlay/ConfirmDialog'
import { Eraser, Filter, Pencil, Plus, Trash2 } from 'lucide-react'
import { toast } from 'sonner'
import { khoChuyen, type TransferRequestRow } from '@/api/khoChuyen'
import { useDeleteAllTransferRequests, useTransferRequestDetail, useTransferRequests } from '@/api/hooks/khoChuyen'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { TableBody, TableCell, TableFooter, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { cn } from '@/lib/utils'
import { localBusinessDate } from '@/features/checkout/checkout'
import { pageTabs } from '@/features/sale/legacy/pageTabs'
import { ROUTER_BASENAME } from '@/app/boot'
import { downloadXlsx, fileStamp } from '@/shared/excel'
import { ExportButton, RefreshButton } from '@/shared/ui/actions'
import { DataTable, DateRange, EmptyRow, PageShell, Select } from '@/shared/ui/page'
import { ErrorState, LoadingState, PageState } from '@/shared/ui/states'
import {
  REQUEST_STATUSES, dmy, dmyTime, num, receiveLabel, requestFormPath, requestItemSheetRows, requestSheetRows, requestStatus, senderLabel,
} from './khoChuyen'
import { AskDialog, Pager, StateBadge } from './parts'
import { requestFormTarget } from './requestForm'

// Như trang cũ: lọc ngày tạo (mặc định hôm nay) + trạng thái + mã phiếu / shop gửi / shop nhận (lọc cột của lưới cũ), máy chủ
// phân trang 50 phiếu; bấm phiếu → hộp chi tiết (thông tin phiếu, dòng hàng, Xuất Excel, Sửa phiếu khi còn sửa được); Xuất Excel
// toàn bộ phiếu khớp lọc; "Xóa toàn bộ (làm sạch)" cần mật khẩu (máy chủ kiểm). Tạo / sửa phiếu: màn React
// TransferRequestFormPage (thay trang cũ pos-transfer-request-create) — mở thành tab của máy bán.

const COLS = 8

/**
 * Mở form tạo / sửa phiếu: trong máy bán thì thành tab (một tab form; phiếu cần sửa đi qua requestFormTarget vì tab khoá theo
 * route), ngoài máy bán thì chuyển trang /pos/transfer-request-form?edit_po_id=….
 */
function openForm(editId?: number | string) {
  requestFormTarget.set(Number(editId) || 0)
  if (typeof document !== 'undefined' && document.getElementById('pos-page-tab-host') && pageTabs.open('Tạo / sửa đề nghị chuyển kho', { route: 'transfer-request-form' })) return
  window.location.assign(requestFormPath(ROUTER_BASENAME, editId))
}

export default function TransferRequestsPage() {
  const today = localBusinessDate()
  const empty = { from: today, to: today, status: '', code: '', from_shop: '', to_shop: '' }
  // Form tạo / sửa đang có thay đổi chưa lưu: hỏi lại trước khi thay bằng phiếu khác (một tab form dùng chung).
  const [pendingOpen, setPendingOpen] = useState<{ editId?: number | string } | null>(null)
  const askOpenForm = (editId?: number | string) => (requestFormTarget.isDirty() ? setPendingOpen({ editId }) : openForm(editId))
  const [draft, setDraft] = useState(empty)
  const [q, setQ] = useState({ ...empty, page: 1 })
  const [openId, setOpenId] = useState<number | null>(null)
  const [cleanup, setCleanup] = useState(false)
  const [exporting, setExporting] = useState(false)
  const query = { page: q.page, created_from: q.from, created_to: q.to, status: q.status, code: q.code, from_shop: q.from_shop, to_shop: q.to_shop }
  const list = useTransferRequests(query)
  const del = useDeleteAllTransferRequests()
  const rows = list.data?.rows ?? []
  const pager = list.data?.pagination
  const badRange = !!draft.from && !!draft.to && draft.from > draft.to
  const set = (k: keyof typeof empty) => (e: { target: { value: string } }) => setDraft((x) => ({ ...x, [k]: e.target.value }))

  function apply() {
    if (badRange) return
    setQ({ ...draft, page: 1 })
  }

  function resetDates() {
    const next = { ...draft, from: '', to: '', status: '' }
    setDraft(next)
    setQ({ ...next, page: 1 })
  }

  async function exportAll() {
    setExporting(true)
    try {
      const all: TransferRequestRow[] = []
      for (let page = 1, pages = 1; page <= pages && page <= 200; page++) {
        const r = await khoChuyen.requests({ ...query, page })
        all.push(...r.rows)
        pages = r.pagination.total_pages ?? 1
      }
      if (!all.length) return toast.info('Không có phiếu nào để xuất.')
      await downloadXlsx(`danh-sach-phieu-chuyen-hang-${fileStamp()}.xlsx`, 'Phiếu chuyển hàng', requestSheetRows(all), [6, 20, 14, 28, 28, 10, 10, 22])
    } catch (e) {
      toast.error(e instanceof Error ? e.message : 'Không lấy được danh sách phiếu chuyển hàng.')
    } finally {
      setExporting(false)
    }
  }

  return (
    <PageShell
      title="Đề nghị chuyển kho"
      note="Theo dõi và tạo đề nghị điều chuyển hàng giữa các shop."
      actions={
        <>
          <Button size="sm" onClick={() => askOpenForm()}>
            <Plus /> Tạo phiếu mới
          </Button>
          <RefreshButton fetching={list.isFetching} onClick={() => void list.refetch()} />
          <ExportButton busy={exporting} onClick={() => void exportAll()} />
          <Button size="sm" variant="destructive" title="Xóa vĩnh viễn toàn bộ phiếu đề nghị của shop này" onClick={() => setCleanup(true)}>
            <Trash2 /> Xóa toàn bộ (làm sạch)
          </Button>
        </>
      }
      filters={
        <>
          <DateRange from={draft.from} to={draft.to} today={today} onChange={(from, to) => setDraft((x) => ({ ...x, from, to }))} />
          <Select aria-label="Trạng thái" value={draft.status} onChange={set('status')}>
            <option value="">Tất cả trạng thái</option>
            {REQUEST_STATUSES.filter((s) => s.value !== 'converted').map((s) => (
              <option key={s.value} value={s.value}>
                {s.label}
              </option>
            ))}
          </Select>
          <Input aria-label="Mã phiếu" placeholder="Mã phiếu" className="w-32" value={draft.code} onChange={set('code')} onKeyDown={(e) => e.key === 'Enter' && apply()} />
          <Input aria-label="Shop gửi" placeholder="Shop gửi" className="w-32" value={draft.from_shop} onChange={set('from_shop')} onKeyDown={(e) => e.key === 'Enter' && apply()} />
          <Input aria-label="Shop nhận" placeholder="Shop nhận" className="w-32" value={draft.to_shop} onChange={set('to_shop')} onKeyDown={(e) => e.key === 'Enter' && apply()} />
          <Button size="sm" onClick={apply} disabled={badRange}>
            <Filter /> Lọc
          </Button>
          <Button size="sm" variant="outline" onClick={resetDates}>
            <Eraser /> Xóa lọc ngày
          </Button>
          {badRange && <span className="text-sm text-destructive">Từ ngày tạo không được lớn hơn đến ngày tạo.</span>}
        </>
      }
    >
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
              <TableHead>Mã phiếu</TableHead>
              <TableHead>Trạng thái</TableHead>
              <TableHead>Shop gửi</TableHead>
              <TableHead>Shop nhận</TableHead>
              <TableHead className="text-right">SL dòng</TableHead>
              <TableHead className="text-right">Tổng SL</TableHead>
              <TableHead>Ngày tạo</TableHead>
              <TableHead className="w-20 text-center">Sửa</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {rows.length === 0 && <EmptyRow colSpan={COLS}>Chưa có phiếu chuyển hàng.</EmptyRow>}
            {rows.map((r) => {
              const st = requestStatus(r.status)
              return (
                <TableRow key={String(r.po_id)} tabIndex={0} className="cursor-pointer" onClick={() => setOpenId(Number(r.po_id))} onKeyDown={(e) => e.key === 'Enter' && setOpenId(Number(r.po_id))}>
                  <TableCell className="font-medium">{r.po_code}</TableCell>
                  <TableCell>
                    <StateBadge tone={st.tone}>{st.label}</StateBadge>
                  </TableCell>
                  <TableCell>{senderLabel(r)}</TableCell>
                  <TableCell>{receiveLabel(r)}</TableCell>
                  <TableCell className="text-right">{num(r.total_items)}</TableCell>
                  <TableCell className="text-right">{num(r.total_quantity)}</TableCell>
                  <TableCell className="whitespace-nowrap">{dmyTime(r.created_at)}</TableCell>
                  <TableCell className="text-center">
                    {r.editable && (
                      <Button
                        size="xs"
                        variant="outline"
                        onClick={(e) => {
                          e.stopPropagation()
                          askOpenForm(r.po_id)
                        }}
                      >
                        <Pencil /> Sửa
                      </Button>
                    )}
                  </TableCell>
                </TableRow>
              )
            })}
          </TableBody>
        </DataTable>
        <div className="flex flex-wrap items-center gap-2 text-sm text-muted-foreground">
          {pager && <span>Tổng: {num(pager.total)} phiếu</span>}
          <Pager page={pager?.page ?? 1} pages={pager?.total_pages ?? 1} disabled={list.isFetching} onPage={(page) => setQ((x) => ({ ...x, page }))} />
        </div>
      </PageState>

      <RequestDetailDialog id={openId} onClose={() => setOpenId(null)} onEdit={askOpenForm} />

      <AskDialog
        options={
          cleanup
            ? {
                title: 'Xóa toàn bộ phiếu đề nghị?',
                message: 'Thao tác này XÓA VĨNH VIỄN toàn bộ phiếu đề nghị điều chuyển do shop này khởi tạo, không thể khôi phục. Phiếu shop khác gửi đến không bị xóa.',
                confirmLabel: 'Xóa vĩnh viễn',
                danger: true,
                passwordLabel: 'Mật khẩu làm sạch',
              }
            : null
        }
        onClose={() => setCleanup(false)}
        onConfirm={async ({ password }) => {
          const r = await del.mutateAsync(password)
          toast.success(r.message || 'Đã xóa dữ liệu.')
        }}
      />
      <ConfirmDialog
        open={pendingOpen !== null}
        onOpenChange={(o) => !o && setPendingOpen(null)}
        title="Bỏ phiếu đang soạn?"
        description="Form tạo / sửa đề nghị đang có thay đổi chưa lưu. Mở phiếu khác sẽ bỏ các thay đổi đó."
        confirmLabel="Bỏ và mở phiếu khác"
        destructive
        onConfirm={() => {
          const next = pendingOpen
          setPendingOpen(null)
          requestFormTarget.setDirty(false)
          openForm(next?.editId)
        }}
      />
    </PageShell>
  )
}

function RequestDetailDialog({ id, onClose, onEdit }: { id: number | null; onClose: () => void; onEdit: (editId: number | string) => void }) {
  const detail = useTransferRequestDetail(id)
  const h = detail.data?.header
  const items = detail.data?.items ?? []
  const totalQty = items.reduce((s, it) => s + (Number(it.quantity) || 0), 0)
  const totalStock = items.reduce((s, it) => s + (Number(it.current_stock) || 0), 0)
  const staffName = String(h?.htsoft_staff_name || h?.created_by_name || '').trim()
  const staffId = String(h?.htsoft_staff_id || '').trim()
  const st = requestStatus(h?.status)

  async function exportItems() {
    if (!h) return
    try {
      await downloadXlsx(`${h.po_code || 'chi-tiet-phieu-chuyen-hang'}.xlsx`, 'Chi tiết', requestItemSheetRows(items), [5, 14, 36, 8, 10, 10, 24, 12, 12])
    } catch {
      toast.error('Không xuất được Excel.')
    }
  }

  return (
    <Dialog open={id !== null} onOpenChange={(open) => !open && onClose()}>
      <DialogContent className="max-h-[92vh] overflow-y-auto sm:max-w-6xl">
        <DialogHeader>
          <DialogTitle>Chi tiết phiếu {h?.po_code ?? ''}</DialogTitle>
          <DialogDescription>{h ? `PO ID: ${String(h.po_id)}` : ' '}</DialogDescription>
        </DialogHeader>
        {detail.error ? (
          <ErrorState title="Không tải được chi tiết phiếu." error={detail.error} onRetry={() => void detail.refetch()} />
        ) : !h ? (
          <LoadingState>Đang tải…</LoadingState>
        ) : (
          <div className="flex flex-col gap-3">
            <dl className="grid grid-cols-1 gap-x-4 gap-y-1 rounded-lg border p-3 text-sm sm:grid-cols-2">
              <Info label="Mã phiếu">{h.po_code || '—'}</Info>
              <Info label="Ngày tạo">{dmyTime(h.created_at)}</Info>
              <Info label="Chi nhánh gửi">{senderLabel(h) || '—'}</Info>
              <Info label="Nơi nhận">{receiveLabel(h) || '—'}</Info>
              <Info label="Nhân viên">{[staffName, staffId ? `(${staffId})` : ''].filter(Boolean).join(' ') || '—'}</Info>
              <Info label="Khách hàng">{[h.htsoft_kh_code, h.htsoft_kh_name].map((v) => String(v ?? '').trim()).filter(Boolean).join(' — ') || '—'}</Info>
              <Info label="Trạng thái">
                <StateBadge tone={st.tone}>{st.label}</StateBadge>
              </Info>
              <Info label="Lý do xuất">{[h.htsoft_reason_code, h.htsoft_reason_label].map((v) => String(v ?? '').trim()).filter(Boolean).join(' — ') || '—'}</Info>
              <Info label="Ghi chú phiếu" wide>
                {h.note || '-'}
              </Info>
            </dl>
            <div className="flex justify-end gap-2">
              <Button
                size="sm"
                variant="outline"
                disabled={!h.editable}
                title={h.editable ? 'Sửa phiếu' : 'Phiếu đã hết thời hạn hoặc không còn ở trạng thái cho phép sửa.'}
                onClick={() => {
                  onClose()
                  onEdit(h.po_id)
                }}
              >
                <Pencil /> Sửa phiếu
              </Button>
              <ExportButton onClick={() => void exportItems()} />
            </div>
            <DataTable>
              <TableHeader>
                <TableRow>
                  <TableHead className="w-10">#</TableHead>
                  <TableHead>SKU</TableHead>
                  <TableHead>Tên sản phẩm</TableHead>
                  <TableHead>ĐVT CB</TableHead>
                  <TableHead className="text-right">SL ĐVT CB</TableHead>
                  <TableHead className="text-right">Tồn lúc tạo</TableHead>
                  <TableHead>Ghi chú</TableHead>
                  <TableHead>Số lô</TableHead>
                  <TableHead>Hạn dùng</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                {items.length === 0 && <EmptyRow colSpan={9}>Không có dòng sản phẩm.</EmptyRow>}
                {items.map((it, i) => (
                  <TableRow key={String(it.item_id ?? i)}>
                    <TableCell className="text-muted-foreground">{i + 1}</TableCell>
                    <TableCell>{it.product_sku}</TableCell>
                    <TableCell>{it.product_name}</TableCell>
                    <TableCell>{it.unit}</TableCell>
                    <TableCell className="text-right">{num(it.quantity)}</TableCell>
                    <TableCell className="text-right">{num(it.current_stock)}</TableCell>
                    <TableCell>{it.note}</TableCell>
                    <TableCell>{it.lot_no}</TableCell>
                    <TableCell>{it.exp_date ? dmy(it.exp_date) : ''}</TableCell>
                  </TableRow>
                ))}
              </TableBody>
              <TableFooter>
                <TableRow>
                  <TableCell>{items.length}</TableCell>
                  <TableCell colSpan={3} />
                  <TableCell className="text-right">{num(totalQty)}</TableCell>
                  <TableCell className="text-right">{num(totalStock)}</TableCell>
                  <TableCell colSpan={3} />
                </TableRow>
              </TableFooter>
            </DataTable>
          </div>
        )}
      </DialogContent>
    </Dialog>
  )
}

function Info({ label, wide, children }: { label: string; wide?: boolean; children: ReactNode }) {
  return (
    <div className={cn('flex gap-2 py-0.5', wide && 'sm:col-span-2')}>
      <dt className="w-32 shrink-0 text-xs font-semibold text-muted-foreground">{label}</dt>
      <dd className="min-w-0 font-medium break-words">{children}</dd>
    </div>
  )
}
