// [2026-11-25 Võ Hoàng] Màn "Phiếu chuyển tiền" thay trang pos-money-transfer (danh sách + xem chi tiết + tạo / sửa) (đóng góp)
import { useState, type ReactNode } from 'react'
import { Pencil, Plus } from 'lucide-react'
import { toast } from 'sonner'
import { useCashTransfers } from '@/api/hooks/wpQuy'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { cn } from '@/lib/utils'
import { RefreshButton } from '@/shared/ui/actions'
import { DataTable, EmptyRow, PageShell } from '@/shared/ui/page'
import { useSubmitGuard } from '@/shared/ui/useSubmitGuard'
import { useDirtyGuard } from '@/shared/overlay/useDirtyGuard'
import { PageState } from '@/shared/ui/states'
import type { CashTransferRow } from './api'
import { TransferForm } from './TransferForm'
import { transferDone, transferPending } from './quy'

// Như trang cũ (templates/front/pos-money-transfer-list.php): 500 phiếu mới nhất liên quan chi nhánh của site (gửi hoặc nhận); bấm dòng
// xem chi tiết (chỉ đọc); phiếu lập hôm nay, đang chờ, kế toán chưa xác nhận có nút Sửa; "+ Tạo phiếu mới". Kế toán xác nhận đã nhận
// tiền ở phần mềm kế toán (không có nút duyệt ở POS) — đã xác nhận thì khoá sửa. Tạo / sửa mở form trong hộp thoại thay vì sang trang.

const COLS = 9

export default function MoneyTransferPage() {
  const q = useCashTransfers()
  const submitGuard = useSubmitGuard()
  const rows = q.data?.rows ?? []
  const [view, setView] = useState<CashTransferRow | null>(null)
  // null = đóng; 0 = tạo mới; > 0 = sửa phiếu.
  const [formId, setFormId] = useState<number | string | null>(null)
  const [formDirty, setFormDirty] = useState(false)
  const closeForm = () => {
    setFormId(null)
    setFormDirty(false)
  }
  const guard = useDirtyGuard({ dirty: formDirty, onClose: closeForm, isBusy: submitGuard.isPending })

  return (
    <PageShell
      title="Phiếu chuyển tiền"
      note="Chỉ hiện phiếu của chi nhánh hiện tại (gửi hoặc nhận). Kế toán kiểm tra rồi xác nhận đã nhận tiền ở phần mềm kế toán; đã xác nhận thì không sửa được."
      actions={
        <>
          <RefreshButton fetching={q.isFetching} onClick={() => void q.refetch()} />
          <Button size="sm" onClick={() => setFormId(0)}>
            <Plus /> Tạo phiếu mới
          </Button>
        </>
      }
    >
      {q.data && !q.data.branch_code && (
        <Warn>
          Site này chưa có mã chi nhánh (<b>wp_blogs.tgs_site_code</b>) nên đang hiện phiếu của mọi chi nhánh. Gán mã trùng mã chi nhánh bên phần
          mềm kế toán.
        </Warn>
      )}
      {q.data && !q.data.accounting_ready && (
        <Warn>
          Chưa nối phần mềm kế toán (Quản trị → Kế toán → Cổng kế toán → Cài đặt): chưa có danh mục chi nhánh, ngân hàng, lý do và chưa đọc được
          xác nhận của kế toán.
        </Warn>
      )}
      <PageState ready={!!q.data} error={q.error} errorTitle="Không tải được phiếu chuyển tiền" onRetry={() => void q.refetch()}>
        <DataTable>
          <TableHeader>
            <TableRow>
              <TableHead>Mã phiếu</TableHead>
              <TableHead>Chi nhánh gửi</TableHead>
              <TableHead>Chi nhánh nhận</TableHead>
              <TableHead>NH gửi</TableHead>
              <TableHead>NH nhận</TableHead>
              <TableHead className="text-right">Số tiền</TableHead>
              <TableHead>Trạng thái</TableHead>
              <TableHead>Ngày chuyển</TableHead>
              <TableHead className="w-16 text-right">Thao tác</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {rows.length === 0 && <EmptyRow colSpan={COLS}>Chưa có phiếu chuyển tiền.</EmptyRow>}
            {rows.map((r) => (
              <TableRow key={String(r.ct_id)} className="cursor-pointer" onClick={() => setView(r)}>
                <TableCell className="font-medium">{r.ct_code}</TableCell>
                <TableCell>{r.from_label}</TableCell>
                <TableCell>{r.to_label}</TableCell>
                <TableCell className="text-muted-foreground">{r.from_bank_label}</TableCell>
                <TableCell className="text-muted-foreground">{r.to_bank_label}</TableCell>
                <TableCell className="text-right font-semibold">{r.amount_fmt}</TableCell>
                <TableCell>
                  <StatusBadge row={r} />
                </TableCell>
                <TableCell className="text-muted-foreground">{r.transfer_date}</TableCell>
                <TableCell className="text-right">
                  {r.can_edit && (
                    <Button
                      size="xs"
                      variant="outline"
                      onClick={(e) => {
                        e.stopPropagation()
                        setFormId(typeof r.ct_id === 'number' || /^\d+$/.test(String(r.ct_id)) ? Number(r.ct_id) : String(r.ct_id))
                      }}
                    >
                      <Pencil /> Sửa
                    </Button>
                  )}
                </TableCell>
              </TableRow>
            ))}
          </TableBody>
        </DataTable>
        <p className="text-xs text-muted-foreground">Hiện {rows.length} phiếu.</p>
      </PageState>

      <Dialog open={view !== null} onOpenChange={(o) => !o && setView(null)}>
        <DialogContent restoreFocus className="max-h-[90vh] overflow-y-auto sm:max-w-3xl">
          <DialogHeader>
            <DialogTitle>Chi tiết phiếu chuyển tiền</DialogTitle>
          </DialogHeader>
          {view && <TransferDetail r={view} />}
        </DialogContent>
      </Dialog>

      <Dialog open={formId !== null} onOpenChange={guard.onOpenChange}>
        <DialogContent restoreFocus className="max-h-[92vh] overflow-y-auto sm:max-w-4xl">
          <DialogHeader>
            <DialogTitle>{formId ? 'Sửa phiếu chuyển tiền' : 'Tạo phiếu chuyển tiền'}</DialogTitle>
          </DialogHeader>
          {formId !== null && (
            <TransferForm
              editId={formId}
              submitGuard={submitGuard}
              onDirtyChange={setFormDirty}
              onSaved={(res) => {
                toast.success(res.message || 'Đã lưu.')
                closeForm()
              }}
            />
          )}
          {guard.dialog}
        </DialogContent>
      </Dialog>
    </PageShell>
  )
}

function Warn({ children }: { children: ReactNode }) {
  return <p className="rounded-lg border border-warning/50 bg-warning/10 p-3 text-sm">{children}</p>
}

function StatusBadge({ row }: { row: CashTransferRow }) {
  return (
    <Badge variant="outline" className={cn(transferPending(row) ? 'border-warning/60 bg-warning/15' : 'border-success/40 bg-success/10 text-success')}>
      {row.status_label}
    </Badge>
  )
}

function Fld({ label, value, tone }: { label: string; value: unknown; tone?: 'money' | 'ok' | 'wait' }) {
  const v = value === null || value === undefined || value === '' ? '—' : String(value)
  return (
    <div>
      <div className="text-xs tracking-wide text-muted-foreground uppercase">{label}</div>
      <div className={cn('text-sm font-medium', tone === 'money' && 'text-destructive', tone === 'ok' && 'text-success', tone === 'wait' && 'text-warning-foreground')}>
        {v}
      </div>
    </div>
  )
}

/** Chi tiết phiếu (chỉ đọc), cùng các ô như modal của trang cũ. */
function TransferDetail({ r }: { r: CashTransferRow }) {
  const done = transferDone(r)
  return (
    <div className="flex flex-col gap-4">
      <div className="grid gap-4 md:grid-cols-2">
        <div className="flex flex-col gap-2 rounded-lg border p-3">
          <div className="text-xs font-bold tracking-wide text-primary uppercase">Chuyển từ (chi nhánh gửi)</div>
          <Fld label="Chi nhánh gửi" value={r.from_label} />
          <Fld label="Ngân hàng gửi (rút)" value={r.from_bank_label} />
        </div>
        <div className="flex flex-col gap-2 rounded-lg border p-3">
          <div className="text-xs font-bold tracking-wide text-success uppercase">Chuyển đến (chi nhánh nhận)</div>
          <Fld label="Chi nhánh nhận" value={r.to_label} />
          <Fld label="Ngân hàng nhận (nộp)" value={r.to_bank_label} />
        </div>
      </div>
      <div className="grid grid-cols-2 gap-4 md:grid-cols-3">
        <Fld label="Số tiền (VND)" value={r.amount_fmt} tone="money" />
        <Fld label="Ngày chuyển" value={r.transfer_date} />
        <Fld label="Ca làm việc" value={r.shift_code} />
        <Fld label="Lý do (chi)" value={r.reason_code} />
        <Fld label="Lý do thu" value={r.recv_reason_code} />
        <Fld label="Số phiếu" value={r.ct_code} />
        <Fld label="Trạng thái" value={r.status_label} tone={done ? 'ok' : 'wait'} />
        <Fld label="Nhân viên" value={r.nv_name} />
      </div>
      <Fld label="Diễn giải" value={r.description} />
      {done && (
        <div className="grid grid-cols-2 gap-4">
          <Fld label="Kế toán xác nhận" value={r.approved_by} />
          <Fld label="Ngày xác nhận" value={r.approved_date} />
        </div>
      )}
    </div>
  )
}
