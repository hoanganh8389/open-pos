// [2026-11-25 Võ Hoàng] Chi tiết đề nghị chuyển kho (trước là màn "Đề nghị chuyển kho" thay trang pos-transfer-request) (đóng góp)
// [2026-12-02 Võ Hoàng] Gộp 2 màn thành màn "Chuyển kho" (ChuyenKhoPage, theo luồng): danh sách ở màn gộp, tệp này giữ phần chi tiết
// đề nghị (thông tin phiếu, dòng hàng, Xuất Excel, Sửa phiếu khi còn sửa được) (đóng góp)
import type { ReactNode } from 'react'
import { Pencil } from 'lucide-react'
import { toast } from 'sonner'
import { useTransferRequestDetail } from '@/api/hooks/khoChuyen'
import { Button } from '@/components/ui/button'
import { TableBody, TableCell, TableFooter, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { cn } from '@/lib/utils'
import { downloadXlsx } from '@/shared/excel'
import { ExportButton } from '@/shared/ui/actions'
import { DataTable, EmptyRow, Section } from '@/shared/ui/page'
import { ErrorState, LoadingState } from '@/shared/ui/states'
import { dmy, dmyTime, num, receiveLabel, requestItemSheetRows, requestStatus, senderLabel } from './khoChuyen'
import { StateBadge } from './parts'
import { openRequestForm } from './requestForm'

/** Phần "Đề nghị" trong chi tiết một lần chuyển của màn Chuyển kho: thông tin đề nghị, Sửa phiếu (khi còn sửa được), Xuất Excel, dòng hàng. */
// [2026-12-02 Võ Hoàng] onEdit: màn Phiếu chuyển kho mở form sửa trong modal; không truyền thì mở tab form như cũ (đóng góp)
export function RequestPart({ id, onEdit }: { id: number; onEdit?: (editId: number, code?: string | null) => void }) {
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
    <Section title={`Đề nghị điều chuyển ${h?.po_code ?? ''}`.trim()} label="Đề nghị điều chuyển" description={h ? `PO ID: ${String(h.po_id)}` : undefined}>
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
                onClick={() => (onEdit ? onEdit(Number(h.po_id) || 0, h.po_code) : openRequestForm(h.po_id, h.po_code))}
              >
                <Pencil /> Sửa phiếu
              </Button>
              <ExportButton onClick={() => void exportItems()} />
            </div>
            <DataTable framed={false}>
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
    </Section>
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
