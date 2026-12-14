// [2026-11-25 Võ Hoàng] Chi tiết đề nghị chuyển kho (trước là màn "Đề nghị chuyển kho" thay trang pos-transfer-request) (đóng góp)
// [2026-12-02 Võ Hoàng] Gộp 2 màn thành màn "Chuyển kho" (ChuyenKhoPage, theo luồng): danh sách ở màn gộp, tệp này giữ phần chi tiết
// đề nghị (thông tin phiếu, dòng hàng, Xuất Excel, Sửa phiếu khi còn sửa được) (đóng góp)
import { useState, type ReactNode } from 'react'
import { Pencil } from 'lucide-react'
import { toast } from 'sonner'
import { isReceiveDecidable } from '@/api/deNghiKetoan'
import { useCanApproveReceive, useRequestReceiveDecision, useTransferRequestDetail } from '@/api/hooks/khoChuyen'
import { Button } from '@/components/ui/button'
import { TableBody, TableCell, TableFooter, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { cn } from '@/lib/utils'
import { downloadXlsx } from '@/shared/excel'
import { ExportButton } from '@/shared/ui/actions'
import { DataTable, EmptyRow, Section } from '@/shared/ui/page'
import { ErrorState, LoadingState } from '@/shared/ui/states'
import { dmy, dmyTime, num, receiveLabel, requestItemSheetRows, requestStatus, senderLabel } from './khoChuyen'
import { AskDialog, StateBadge, type AskAnswer, type AskOptions } from './parts'
import { openRequestForm } from './requestForm'

/** Phần "Đề nghị" trong chi tiết một lần chuyển của màn Chuyển kho: thông tin đề nghị, Sửa phiếu (khi còn sửa được), Xuất Excel, dòng hàng. */
// [2026-12-02 Võ Hoàng] onEdit: màn Phiếu chuyển kho mở form sửa trong modal; không truyền thì mở tab form như cũ (đóng góp)
export function RequestPart({ id, onEdit }: { id: number; onEdit?: (editId: number, code?: string | null) => void }) {
  const detail = useTransferRequestDetail(id)
  const h = detail.data?.header
  const items = detail.data?.items ?? []
  const totalQty = items.reduce((s, it) => s + (Number(it.quantity) || 0), 0)
  const staffName = String(h?.htsoft_staff_name || h?.created_by_name || '').trim()
  const staffId = String(h?.htsoft_staff_id || '').trim()
  const st = requestStatus(h?.status)
  // [2026-12-09 11:45 PM Võ Hoàng] NGHIEM-THU — NT-BH-107: đề nghị Chờ duyệt chuyển về shop này + vé có quyền duyet-nhan → nút Duyệt / Từ chối
  // ngay tại máy bán (trước chỉ kế toán duyệt ở KHO04) (đóng góp)
  const decidable = !!h && isReceiveDecidable(h)
  const canDecide = useCanApproveReceive(decidable).data === true
  const decide = useRequestReceiveDecision()
  const [ask, setAsk] = useState<{ op: 'approve' | 'reject'; options: AskOptions } | null>(null)

  async function onDecide(op: 'approve' | 'reject', a: AskAnswer) {
    if (!h) return
    if (op === 'reject' && a.reason.length < 5) throw new Error('Nhập lý do từ chối (ít nhất 5 ký tự).')
    const msg = await decide.mutateAsync(op === 'approve' ? { id: Number(h.po_id), op, note: a.reason } : { id: Number(h.po_id), op, reason: a.reason })
    toast.success(msg)
  }
  const line = h ? `${h.po_code} · ${senderLabel(h) || ''} → ${receiveLabel(h) || ''}` : ''

  async function exportItems() {
    if (!h) return
    try {
      await downloadXlsx(`${h.po_code || 'chi-tiet-phieu-chuyen-hang'}.xlsx`, 'Chi tiết', requestItemSheetRows(items), [5, 14, 36, 8, 10, 24, 12, 12])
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
              {decidable && canDecide && (
                <>
                  <Button
                    size="sm"
                    disabled={decide.isPending}
                    title="Đồng ý nhận: lập phiếu chuyển kho (shop gửi xuất hàng), hàng tới thì Duyệt nhận hàng ở phiếu chuyển kho"
                    onClick={() =>
                      setAsk({
                        op: 'approve',
                        options: {
                          title: 'Duyệt đề nghị chuyển về shop?',
                          message: `${line}

Duyệt sẽ lập phiếu chuyển kho: trừ tồn shop gửi, hàng đi đường về shop mình. Hàng tới thì kiểm rồi bấm Duyệt nhận hàng.`,
                          confirmLabel: 'Duyệt',
                          reasonLabel: 'Ghi chú (không bắt buộc)',
                        },
                      })
                    }
                  >
                    Duyệt
                  </Button>
                  <Button
                    size="sm"
                    variant="destructive"
                    disabled={decide.isPending}
                    onClick={() =>
                      setAsk({
                        op: 'reject',
                        options: { title: 'Từ chối đề nghị này?', message: `${line}

Ghi lý do (ít nhất 5 ký tự) để shop gửi biết.`, confirmLabel: 'Từ chối', danger: true, reasonLabel: 'Lý do từ chối' },
                      })
                    }
                  >
                    Từ chối
                  </Button>
                </>
              )}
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
                  {/* [2026-12-04 04:56 PM Võ Hoàng] Bỏ cột "Tồn lúc tạo": đó là tồn shop gửi — shop nhận không được thấy tồn shop khác (đóng góp) */}
                  <TableHead>Ghi chú</TableHead>
                  <TableHead>Số lô</TableHead>
                  <TableHead>Hạn dùng</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                {items.length === 0 && <EmptyRow colSpan={8}>Không có dòng sản phẩm.</EmptyRow>}
                {items.map((it, i) => (
                  <TableRow key={String(it.item_id ?? i)}>
                    <TableCell className="text-muted-foreground">{i + 1}</TableCell>
                    <TableCell>{it.product_sku}</TableCell>
                    <TableCell>{it.product_name}</TableCell>
                    <TableCell>{it.unit}</TableCell>
                    <TableCell className="text-right">{num(it.quantity)}</TableCell>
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
                  <TableCell colSpan={3} />
                </TableRow>
              </TableFooter>
            </DataTable>
          </div>
        )}
      <AskDialog options={ask?.options ?? null} onClose={() => setAsk(null)} onConfirm={(a) => (ask ? onDecide(ask.op, a) : Promise.resolve())} />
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
