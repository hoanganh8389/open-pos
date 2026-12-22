import { formatVnd } from '@tgs/pos-core'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import type { ReturnRow } from './returnRows'
import { CONDITION_LABEL } from './returnErrors'
import { ReturnTaxButtons } from '@/features/einvoice/TaxButtons'
import { useFeatures } from '@/application/useBootstrap'

// Chi tiết phiếu hoàn (POS cũ #return-detail-modal ở pos-return-history.php): mã + giờ, đơn gốc, khách, SĐT, hàng hoàn
// (mã, số lượng, tiền), số món, tổng tiền, lý do. Dữ liệu có sẵn trên dòng danh sách nên không gọi API. Thu ngân: phiếu
// của module không ghi nên bỏ; thay bằng "Hoàn bằng" và shop bán đơn gốc (đơn shop khác cùng MST, #22).
// [2026-11-27 05:30 PM Võ Hoàng] Nút thuế theo trạng thái phiếu điều chỉnh (ReturnTaxButtons): đã lên thuế → dấu + PDF, chờ gửi → gửi (đóng góp)

export function ReturnDetailDialog({ row, onClose, onOpenOrder }: { row: ReturnRow | null; onClose: () => void; onOpenOrder: (orderId: string) => void }) {
  const r = row?.ret
  const { invoiceHold } = useFeatures()
  return (
    <Dialog open={!!row} onOpenChange={(o) => !o && onClose()}>
      <DialogContent restoreFocus className="sm:max-w-2xl">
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
            <DialogFooter className="flex-wrap gap-2">
              {/* [2026-12-11 Võ Hoàng] NGHIEM-THU — NT-BH-118: kế toán phát hành hoá đơn (BH17) → không nút điều chỉnh / gửi thuế (đóng góp) */}
              {!invoiceHold && <ReturnTaxButtons returnId={r.id} returnCode={row.code} />}
              <Button variant="outline" onClick={() => onOpenOrder(row.orderId)}>
                Xem đơn gốc
              </Button>
              <Button onClick={onClose}>Đóng</Button>
            </DialogFooter>
          </>
        )}
      </DialogContent>
    </Dialog>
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
