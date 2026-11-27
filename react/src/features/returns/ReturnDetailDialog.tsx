import { useState } from 'react'
import { Loader2, ReceiptText } from 'lucide-react'
import { toast } from 'sonner'
import { formatVnd } from '@tgs/pos-core'
import { ApiError } from '@/api/client'
import { backofficeWp, type EinvoiceStatusRow } from '@/api/backofficeWp'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import type { ReturnRow } from './returnRows'
import { CONDITION_LABEL } from './returnErrors'
import { localBusinessDate } from '@/features/checkout/checkout'
import { TaxStatusDetailDialog } from '@/features/einvoice/TaxStatusDetailDialog'

// Chi tiết phiếu hoàn (POS cũ #return-detail-modal ở pos-return-history.php): mã + giờ, đơn gốc, khách, SĐT, hàng hoàn
// (mã, số lượng, tiền), số món, tổng tiền, lý do. Dữ liệu có sẵn trên dòng danh sách nên không gọi API. Thu ngân: phiếu
// của module không ghi nên bỏ; thay bằng "Hoàn bằng" và shop bán đơn gốc (đơn shop khác cùng MST, #22).
// [2026-11-27 04:30 PM Võ Hoàng] Nút "Hoá đơn điều chỉnh" như nút "Hoá đơn điện tử" của phiếu bán: tìm dòng điều chỉnh của phiếu
// hoàn ở danh sách gửi thuế (từ ngày hoàn đến hôm nay) rồi mở đúng hộp chi tiết của màn Gửi thuế (xem trước, gửi, PDF) (đóng góp)

/** Dòng "Điều chỉnh giảm" của phiếu hoàn trong danh sách gửi thuế; null nếu website chưa lập phiếu điều chỉnh. */
export async function findAdjustmentRow(code: string, createdAt: string): Promise<EinvoiceStatusRow | null> {
  const d = new Date(createdAt)
  const today = localBusinessDate()
  // Danh sách lọc theo ngày lập phiếu điều chỉnh (luôn từ ngày hoàn trở đi; máy chủ có thể lưu giờ UTC nên lùi thêm một ngày).
  const from = Number.isNaN(d.getTime()) ? today : localBusinessDate(new Date(d.getTime() - 86_400_000))
  const list = await backofficeWp.einvoiceStatuses({ from: from > today ? today : from, to: today })
  return list.items.find((i) => i.document_type === 'return_adjustment' && i.local_ledger_code === code) ?? null
}

export function ReturnDetailDialog({ row, onClose, onOpenOrder }: { row: ReturnRow | null; onClose: () => void; onOpenOrder: (orderId: string) => void }) {
  const r = row?.ret
  const [tax, setTax] = useState<EinvoiceStatusRow | null>(null)
  const [finding, setFinding] = useState(false)

  async function openTax() {
    if (!row || !r) return
    setFinding(true)
    try {
      const found = await findAdjustmentRow(row.code, r.createdAt)
      if (found) setTax(found)
      else
        toast.info(
          `Phiếu hoàn ${row.code} chưa có phiếu điều chỉnh hoá đơn: website chưa nhận phiếu hoàn từ kế toán, hoặc đơn gốc không xuất hoá đơn thuế.`,
        )
    } catch (e) {
      toast.error(e instanceof ApiError ? e.message : 'Không tải được trạng thái gửi thuế.')
    } finally {
      setFinding(false)
    }
  }

  return (
    <>
    <Dialog open={!!row && !tax} onOpenChange={(o) => !o && onClose()}>
      <DialogContent className="max-w-lg">
        {row && r && (
          <>
            <DialogHeader>
              <DialogTitle>Phiếu hoàn {row.code}</DialogTitle>
              <DialogDescription>{row.created}</DialogDescription>
            </DialogHeader>
            <dl className="grid grid-cols-2 gap-x-4 gap-y-2 border-y py-3 text-sm">
              <Field label="Đơn gốc" value={row.orderCode} mono />
              <Field label="Hoàn bằng" value={row.refundMethod} />
              <Field label="Khách hàng" value={row.customerName} />
              <Field label="SĐT" value={row.phone || '-'} mono />
              {r.sourceBranch && <Field label="Shop bán đơn gốc" value={r.sourceBranch.name || r.sourceBranch.code} />}
            </dl>
            <section aria-label="Sản phẩm hoàn" className="text-sm">
              <h3 className="mb-1 font-medium">Sản phẩm hoàn</h3>
              <ul className="divide-y">
                {r.lines.map((l) => (
                  <li key={l.lineId} className="flex items-start justify-between gap-3 py-2">
                    <div className="min-w-0">
                      <div className="font-medium">
                        {l.name}
                        {l.isGift && <span className="ml-1 text-xs text-muted-foreground">(quà)</span>}
                      </div>
                      <div className="text-muted-foreground">{l.sku}</div>
                      <div className="text-muted-foreground">
                        ×{l.qty.toLocaleString('vi-VN')} {l.unitName}
                        {l.condition === 'bad' && ` · ${CONDITION_LABEL.bad}${l.warehouseCode ? ` → ${l.warehouseCode}` : ''}`}
                      </div>
                    </div>
                    <div className="shrink-0 text-right font-medium">{formatVnd(l.refund)}</div>
                  </li>
                ))}
              </ul>
            </section>
            <div className="space-y-1 border-t pt-3 text-sm">
              <div className="flex justify-between">
                <span className="font-medium">Số món:</span>
                <span>{row.items.toLocaleString('vi-VN')}</span>
              </div>
              <div className="flex justify-between">
                <span className="font-medium">Tổng tiền:</span>
                <span className="text-lg font-bold">{formatVnd(row.total)}</span>
              </div>
              <div className="flex justify-between gap-4">
                <span className="font-medium">Lý do:</span>
                <span className="text-right">{row.reason || 'Không có lý do hoàn hàng.'}</span>
              </div>
              {(r.flags.promoReview || r.flags.loyaltyReview) && (
                <div className="flex flex-wrap justify-end gap-1">
                  {r.flags.promoReview && <Badge variant="secondary">Chờ KT xem KM</Badge>}
                  {r.flags.loyaltyReview && <Badge variant="secondary">Điểm chưa trừ</Badge>}
                </div>
              )}
            </div>
            <DialogFooter>
              <Button variant="outline" onClick={() => onOpenOrder(row.orderId)}>
                Xem đơn gốc
              </Button>
              <Button variant="outline" disabled={finding} onClick={() => void openTax()}>
                {finding ? <Loader2 className="animate-spin" /> : <ReceiptText />} Hoá đơn điều chỉnh
              </Button>
              <Button onClick={onClose}>Đóng</Button>
            </DialogFooter>
          </>
        )}
      </DialogContent>
    </Dialog>
    <TaxStatusDetailDialog item={tax} onClose={() => setTax(null)} />
    </>
  )
}

function Field({ label, value, mono }: { label: string; value: string; mono?: boolean }) {
  return (
    <div>
      <dt className="text-xs text-muted-foreground">{label}</dt>
      <dd className={mono ? 'font-mono' : undefined}>{value}</dd>
    </div>
  )
}
