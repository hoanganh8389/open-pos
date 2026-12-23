// [2026-12-02 Võ Hoàng] Màn "Chuyển kho" — gộp "Đề nghị chuyển kho" + "Phiếu chuyển kho" thành một danh sách THEO LUỒNG (Hoàng chọn
// 02/12): mỗi dòng là một lần chuyển = đề nghị điều chuyển + phiếu chuyển kho sinh ra từ đề nghị đó; phiếu lập thẳng (không từ đề nghị)
// là dòng riêng (Đề nghị = —), đề nghị chưa có phiếu thì Phiếu CK = —. Đường dẫn cũ pos-internal-transfers / pos-transfer-request mở màn
// này. Mở một dòng: chi tiết đề nghị + chi tiết phiếu, thao tác giữ như hai màn cũ (Sửa đề nghị; nhập thực nhận + Duyệt nhận hàng / Từ
// chối; shop chưa nối kế toán: Duyệt xuất, Hủy phiếu, Khôi phục… như sổ website) (đóng góp)
// [2026-12-02 Võ Hoàng] Đổi tên màn thành "Phiếu chuyển kho"; "Tạo đề nghị" / "Sửa" mở form đề nghị trong MODAL (cùng khuôn "Tạo phiếu
// xuất điều chỉnh mới") thay cho tab form — lưu xong đóng modal, danh sách tự làm mới (đóng góp)
import { useEffect, useMemo, useState } from 'react'
import { ArrowLeft, Filter, Pencil, Plus, Trash2 } from 'lucide-react'
import { toast } from 'sonner'
import { deNghiReady, isReceiveDecidable } from '@/api/deNghiKetoan'
import { useCanApproveReceive, useDeleteAllTransferRequests, useTransferFlow } from '@/api/hooks/khoChuyen'
import { transferReady } from '@/api/khoChuyenKetoan'
import { useSession } from '@/api/session'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { TableBody, TableCell, TableFooter, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { cn } from '@/lib/utils'
import { localBusinessDate } from '@/features/checkout/checkout'
import { downloadXlsx, fileStamp } from '@/shared/excel'
import { RefreshButton } from '@/shared/ui/actions'
import { ExcelExportButton } from '@/shared/ui/ExcelExportButton'
import { DataTable, DateRange, EmptyRow, PageShell, Section } from '@/shared/ui/page'
import { PageState } from '@/shared/ui/states'
import { FLOW_FILTERS, buildFlow, filterFlow, flowCounts, flowSheetRows, needsAction, qtyText, type FlowFilter, type FlowRow } from './flow'
import { transferFocus, useTransferFocus } from './transferFocus'
import { dmy, isoOffset, num } from './khoChuyen'
import { AskDialog, StateBadge } from './parts'
import { Pagination } from '@/shared/table/Pagination'
import { RequestPart } from './RequestDetail'
import { TransferPart } from './TransferDetail'
import { TransferLogButton } from './TransferLogButton'
import { TransferRequestFormDialog } from './TransferRequestFormPage'

const PER_PAGE = 50
const COLS = 7
/** [2026-12-02 Võ Hoàng] Tên màn / tab / mục menu (đóng góp) */
const CHUYEN_KHO_TITLE = 'Phiếu chuyển kho'

/** Đề nghị đang mở trong modal form: editId 0 = tạo mới. */
type FormTarget = { editId: number; code?: string | null }

/** Tên shop đang đăng nhập (chi nhánh kế toán) cho cột Đi → Về của phiếu; sổ website không có thì "Shop này". */
function useMyShop(): string {
  const code = useSession((s) => s.branchCode)
  const name = useSession((s) => s.branches.find((b) => b.code === s.branchCode)?.name)
  return name || code || 'Shop này'
}

export default function ChuyenKhoPage() {
  const today = localBusinessDate()
  const [draft, setDraft] = useState({ from: isoOffset(-3), to: isoOffset(3) })
  const [range, setRange] = useState(draft)
  const [filter, setFilter] = useState<FlowFilter>('all')
  const [search, setSearch] = useState('')
  const [page, setPage] = useState(1)
  const [open, setOpen] = useState<FlowRow | null>(null)
  const [cleanup, setCleanup] = useState(false)
  const [form, setForm] = useState<FormTarget | null>(null)
  const me = useMyShop()
  const kt = transferReady()
  const list = useTransferFlow(range.from, range.to)
  const del = useDeleteAllTransferRequests()
  const all = useMemo(
    () => (list.data ? buildFlow(list.data.requests, list.data.tickets, { from: range.from, to: range.to, me }) : []),
    [list.data, range.from, range.to, me],
  )
  const counts = flowCounts(all)
  // [2026-12-17 Võ Hoàng] Chế độ "Cần xử lý" (bấm tab đang nháy): mọi ngày, chỉ các dòng làm tab nháy — cùng cách đếm số trên tab (đóng góp)
  const [focus, setFocus] = useState(false)
  const focusSeq = useTransferFocus()
  const canDecide = useCanApproveReceive(true).data === true
  useEffect(() => {
    if (!transferFocus.take()) return
    // eslint-disable-next-line react-hooks/set-state-in-effect -- lệnh từ thanh tab (kho ngoài React), nhận một lần mỗi cú bấm
    setFocus(true)
    setDraft({ from: '', to: '' })
    setRange({ from: '', to: '' })
    setFilter('all')
    setSearch('')
    setPage(1)
    setOpen(null)
  }, [focusSeq])
  const focusRows = useMemo(() => all.filter((r) => needsAction(r, (req) => canDecide && isReceiveDecidable(req))), [all, canDecide])
  const rows = filterFlow(focus ? focusRows : all, focus ? 'all' : filter, search)
  const pages = Math.max(1, Math.ceil(rows.length / PER_PAGE))
  const cur = Math.min(page, pages)
  const shown = rows.slice((cur - 1) * PER_PAGE, cur * PER_PAGE)
  const badRange = !!draft.from && !!draft.to && draft.from > draft.to

  function apply(next = draft) {
    if (next.from && next.to && next.from > next.to) return
    setFocus(false)
    setRange(next)
    setPage(1)
  }

  // Xuất Excel qua ExcelExportButton: khoá bấm lặp trong lúc tạo tệp, báo khi không có dòng, báo lỗi chung khi hỏng.
  async function exportAll() {
    await downloadXlsx(`chuyen-kho-${fileStamp()}.xlsx`, 'Chuyển kho', flowSheetRows(rows), [6, 18, 18, 28, 28, 12, 9, 10, 22])
  }

  const formDialog = form && <TransferRequestFormDialog key={form.editId} editId={form.editId} code={form.code} onClose={() => setForm(null)} />

  if (open)
    return (
      <>
        <FlowDetail row={open} onBack={() => setOpen(null)} onEdit={(editId, code) => setForm({ editId, code })} />
        {formDialog}
      </>
    )

  return (
    <PageShell
      title={CHUYEN_KHO_TITLE}
      note={
        kt
          ? 'Mỗi dòng là một lần chuyển: đề nghị điều chuyển → kế toán duyệt thành phiếu chuyển kho (KHO01) → shop nhận kiểm hàng, bấm Duyệt nhận hàng.'
          : 'Đề nghị điều chuyển và phiếu chuyển kho nội bộ giữa các shop: duyệt xuất trừ tồn bên đi, duyệt nhận cộng tồn bên đến.'
      }
      actions={
        <>
          <Button size="sm" onClick={() => setForm({ editId: 0 })}>
            <Plus /> Tạo đề nghị
          </Button>
          <RefreshButton fetching={list.isFetching} onClick={() => void list.refetch()} />
          <ExcelExportButton hasRows={rows.length > 0} emptyMessage="Không có dòng nào để xuất." download={exportAll} />
          {!kt && <TransferLogButton />}
          {/* Đề nghị ở kế toán không xoá hàng loạt — nút chỉ có ở shop chưa nối kế toán, như màn Đề nghị chuyển kho cũ. */}
          {!deNghiReady() && (
            <Button size="sm" variant="destructive" title="Xóa vĩnh viễn toàn bộ phiếu đề nghị của shop này" onClick={() => setCleanup(true)}>
              <Trash2 /> Xóa toàn bộ đề nghị
            </Button>
          )}
        </>
      }
      filters={
        <>
          <DateRange
            allowEmpty
            from={draft.from}
            to={draft.to}
            today={today}
            onChange={(from, to) => {
              setDraft({ from, to })
              if (from === today && to === today) apply({ from, to })
            }}
          />
          <Button size="sm" onClick={() => apply()} disabled={badRange}>
            <Filter /> Lọc theo ngày
          </Button>
          <Input
            aria-label="Tìm số phiếu / shop"
            placeholder="Tìm số phiếu / shop"
            className="w-44"
            value={search}
            onChange={(e) => {
              setSearch(e.target.value)
              setPage(1)
            }}
          />
          {badRange && <span className="text-sm text-destructive">"Từ ngày" phải nhỏ hơn hoặc bằng "Đến ngày".</span>}
        </>
      }
    >
      {focus && (
        <div role="status" className="flex flex-wrap items-center gap-2 rounded-lg border border-warning/60 bg-warning/10 px-3 py-2 text-sm">
          <span className="min-w-0 flex-1">
            <b>Cần xử lý</b> (mọi ngày) — {num(focusRows.length)} dòng làm tab nhấp nháy: phiếu chuyển về shop đang chờ <b>Duyệt nhận hàng</b>
            {canDecide ? <> hoặc đề nghị chuyển về shop đang chờ shop duyệt</> : null}.
          </span>
          <Button size="xs" variant="outline" onClick={() => apply({ from: isoOffset(-3), to: isoOffset(3) })}>Xem tất cả</Button>
        </div>
      )}
      <div role="group" aria-label="Lọc nhanh" className="grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-6">
        {FLOW_FILTERS.map((f) => {
          const alert = f.value === 'cho-nhan' && counts['cho-nhan'] > 0
          const active = !focus && filter === f.value
          return (
            <Button
              key={f.value}
              variant={active ? 'secondary' : 'outline'}
              aria-pressed={active}
              className={cn('h-auto flex-col items-start gap-0 px-3 py-2', alert && 'border-warning/60')}
              title={f.value === 'cho-nhan' ? 'Phiếu chuyển về shop mình đang chờ kiểm hàng, bấm Duyệt nhận hàng' : undefined}
              onClick={() => {
                setFilter(f.value)
                setFocus(false)
                setPage(1)
              }}
            >
              <span className="text-xs font-normal text-muted-foreground">{f.label}</span>
              <span className={cn('text-xl font-semibold', alert && 'text-warning')}>{list.data ? num(counts[f.value]) : '–'}</span>
            </Button>
          )
        })}
      </div>

      <PageState ready={!!list.data} error={list.error} errorTitle="Không tải được danh sách chuyển kho" onRetry={() => void list.refetch()} loadingText="Đang tải…">
        <DataTable className={cn(list.isFetching && 'opacity-60')}>
          <TableHeader>
            <TableRow>
              <TableHead>Đề nghị</TableHead>
              <TableHead>Phiếu CK</TableHead>
              <TableHead>Đi → Về</TableHead>
              <TableHead>Ngày</TableHead>
              <TableHead className="text-right">SL / số dòng</TableHead>
              <TableHead>Trạng thái</TableHead>
              <TableHead className="w-20 text-center">Sửa</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {shown.length === 0 && <EmptyRow colSpan={COLS}>Không có lần chuyển nào khớp bộ lọc.</EmptyRow>}
            {shown.map((r) => (
              <TableRow
                key={r.key}
                tabIndex={0}
                className="cursor-pointer"
                title="Bấm để xem chi tiết đề nghị và phiếu chuyển kho"
                onClick={() => setOpen(r)}
                onKeyDown={(e) => {
                  // POS-TEST-05: chặn mặc định để cùng phím Enter không kích hoạt nút Đóng vừa nhận focus trong hộp chi tiết.
                  if (e.key === 'Enter') {
                    e.preventDefault()
                    setOpen(r)
                  }
                }}
              >
                <TableCell className="font-mono text-xs font-semibold">{r.requestCode || '—'}</TableCell>
                <TableCell className="font-mono text-xs font-semibold">{r.transferCode || '—'}</TableCell>
                <TableCell>
                  <span>{r.from}</span>
                  <span className="px-1 text-muted-foreground">→</span>
                  <span>{r.to}</span>
                </TableCell>
                <TableCell className="whitespace-nowrap">{dmy(r.date)}</TableCell>
                <TableCell className="text-right whitespace-nowrap">{qtyText(r)}</TableCell>
                <TableCell>
                  <StateBadge tone={r.tone} title={r.hint}>
                    {r.label}
                  </StateBadge>
                </TableCell>
                <TableCell className="text-center">
                  {r.editable && r.request && (
                    <Button
                      size="xs"
                      variant="outline"
                      onClick={(e) => {
                        e.stopPropagation()
                        setForm({ editId: Number(r.request!.po_id) || 0, code: r.request!.po_code })
                      }}
                    >
                      <Pencil /> Sửa
                    </Button>
                  )}
                </TableCell>
              </TableRow>
            ))}
          </TableBody>
          <TableFooter>
            <TableRow>
              <TableCell colSpan={4}>Tổng: {num(rows.length)} lần chuyển</TableCell>
              <TableCell className="text-right whitespace-nowrap">{num(rows.reduce((s, r) => s + r.quantity, 0))}</TableCell>
              <TableCell colSpan={2} />
            </TableRow>
          </TableFooter>
        </DataTable>
        <div className="flex flex-wrap items-center gap-2 text-sm text-muted-foreground">
          <Pagination page={cur} pages={pages} disabled={list.isFetching} onPage={setPage} />
        </div>
      </PageState>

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
      {formDialog}
    </PageShell>
  )
}

/** Chi tiết một lần chuyển: phần đề nghị (nếu có) rồi phần phiếu chuyển kho (nếu đã có phiếu). Thao tác phiếu xong → về danh sách. */
function FlowDetail({ row, onBack, onEdit }: { row: FlowRow; onBack: () => void; onEdit: (editId: number, code?: string | null) => void }) {
  const title = [row.requestCode && `Đề nghị ${row.requestCode}`, row.transferCode && `Phiếu ${row.transferCode}`].filter(Boolean).join(' · ')
  return (
    <PageShell
      title={`${CHUYEN_KHO_TITLE} · ${title}`}
      note={
        <>
          {row.from} → {row.to} ·{' '}
          <StateBadge tone={row.tone} title={row.hint}>
            {row.label}
          </StateBadge>
        </>
      }
      actions={
        <Button size="sm" variant="outline" onClick={onBack}>
          <ArrowLeft /> Danh sách phiếu chuyển kho
        </Button>
      }
    >
      {row.request && <RequestPart id={Number(row.request.po_id)} onEdit={onEdit} />}
      {row.transferId > 0 ? (
        <TransferPart id={row.transferId} onDone={onBack} />
      ) : (
        <Section title="Phiếu chuyển kho">
          <p className="text-sm text-muted-foreground">
            {transferReady()
              ? 'Chưa có phiếu chuyển kho — kế toán duyệt đề nghị thì phiếu hiện ở đây, hàng bắt đầu đi.'
              : 'Sổ website không ghi phiếu nào sinh từ đề nghị này — phiếu chuyển kho (HTsoft) hiện thành dòng riêng trong danh sách.'}
          </p>
        </Section>
      )}
    </PageShell>
  )
}
