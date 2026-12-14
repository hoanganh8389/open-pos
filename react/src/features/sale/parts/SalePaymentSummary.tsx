import { useState } from 'react'
import { formatVnd } from '@tgs/pos-core'
import type { CartCustomer, TabInvoiceDraft, TabShip } from '@/features/cart/cartLogic'
import { InvoiceDraftDialog } from '@/features/einvoice/InvoiceDraftDialog'
import { INVOICE_DRAFT_HINT, invoiceDraftSummary } from '@/features/einvoice/invoiceDraft'
import { voucherLabel, type VoucherUse } from '@/features/voucher/shopVoucher'
import { PosButton, PosLabel, PosTextarea } from '@/shared/ui/pos'

// Khung thanh toán bên phải chân màn bán (như màn cũ): ghi chú tổng, Tiền hàng / Chiết khấu / Tổng, dòng voucher, phiếu hoàn khi
// đổi hàng, nút Khuyến mãi · Thanh toán. Số tiền và điều kiện bấm do màn bán tính sẵn và truyền vào.
// [2026-11-30 09:50 AM Võ Hoàng] NGHIEM-THU — NT-BH-072: bỏ nút "Ghi (thu sau)" — POS không bán nợ, thu đủ tiền mỗi đơn (chốt 29/11); công nợ ở kế toán CN01 / BT03 (đóng góp)

const EXPAND_ICON = 'M15 3h6v6M9 21H3v-6M21 3l-7 7M3 21l7-7'
const COLLAPSE_ICON = 'M4 14h6v6M20 10h-6V4M14 10l7-7M3 21l7-7'

type Props = {
  note: string
  locked: boolean
  onNoteChange: (note: string) => void
  onExpandNote: () => void
  /** Tiền hàng = giá gồm thuế × SL (trước giảm). */
  grossTotal: number
  /** Chiết khấu = khuyến mại + chiết khấu tay. */
  discountTotal: number
  /** Đổi hàng hoặc có voucher hãng: dòng tổng ghi "Khách phải trả" thay cho "Tổng thanh toán". */
  customerPays: boolean
  payAmount: number
  voucherUses: readonly VoucherUse[]
  exchange: { orderCode: string; credit: number } | undefined
  /** Tổng hàng bán mới (sau khuyến mãi). */
  saleTotal: number
  untaxedCount: number
  promoCount: number
  hasLines: boolean
  canPay: boolean
  /** Lý do chưa thanh toán được (chú thích nút), rỗng khi bấm được. */
  payBlocked: string
  verifying: boolean
  onOpenPromo: () => void
  onPay: () => void
  /** [2026-12-14 Võ Hoàng] NT-BH-111: ô Tiền ship + ai trả (công tắc BH17 shipCollect); null / không truyền = không có ô (TGS mặc định) (đóng góp). */
  ship?: (TabShip & { disabled: boolean; onChange: (ship: TabShip | undefined) => void }) | null
  /** [2026-12-14 Võ Hoàng] NT-BH-118: hoá đơn nháp (công tắc BH17 invoiceHold); null / không truyền = không có nút (TGS mặc định) (đóng góp). */
  invoiceDraft?: { value: TabInvoiceDraft | undefined; customer: CartCustomer | undefined; onChange: (draft: TabInvoiceDraft | undefined) => void } | null
}

/** Ô số tiền: chỉ giữ chữ số (gõ "30.000" hay "30000" đều ra 30000). */
const digits = (v: string) => Number(v.replace(/\D/g, '').slice(0, 10)) || 0

export function SalePaymentSummary(p: Props) {
  // Nút Thu gọn của màn cũ: chỉ giữ tổng và các nút.
  const [mini, setMini] = useState(false)
  const [drafting, setDrafting] = useState(false)
  return (
    <>
      <aside className="pos-compact-summary" aria-label="Thanh toán">
        <div className="pos-compact-field">
          <div className="pos-compact-note-head">
            <PosLabel htmlFor="pos-legacy-note">Ghi chú tổng</PosLabel>
            <PosButton variant="note-expand" title="Mở rộng để nhập ghi chú dài" onClick={p.onExpandNote}>
              <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={2} strokeLinecap="round" strokeLinejoin="round">
                <path d={EXPAND_ICON} />
              </svg>
              <span>Mở rộng</span>
            </PosButton>
          </div>
          <PosTextarea id="pos-legacy-note" placeholder="Ghi chú hóa đơn..." readOnly={p.locked} value={p.note} onChange={(e) => p.onNoteChange(e.target.value)} />
        </div>
        <div className={`pos-compact-summary__totals${mini ? ' is-mini' : ''}`}>
          <div className="pos-pay-tools">
            <PosButton variant="pay-tool" onClick={() => setMini((m) => !m)}>
              <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={2} strokeLinecap="round" strokeLinejoin="round">
                <path d={mini ? EXPAND_ICON : COLLAPSE_ICON} />
              </svg>
              <span>{mini ? 'Mở rộng' : 'Thu gọn'}</span>
            </PosButton>
          </div>
          <div className="pos-compact-summary__line pos-pay-detail">
            <span>Tiền hàng</span>
            <strong>{formatVnd(p.grossTotal)}</strong>
          </div>
          <div className="pos-compact-summary__line pos-pay-detail">
            <span>Chiết khấu</span>
            <strong>{formatVnd(p.discountTotal)}</strong>
          </div>
          {p.ship && (
            // NT-BH-111: khách trả ship → cộng vào số phải thu (tiền thu hộ, không vào tổng đơn / hoá đơn); shop trả ship → không thu, kế toán ghi chi phí.
            <div className="pos-compact-summary__line pos-pay-detail" data-testid="ship-collect">
              <label htmlFor="pos-ship">Tiền ship</label>
              <span className="inline-flex items-center gap-1">
                <select
                  aria-label="Ai trả tiền ship"
                  className="h-6 rounded-md border px-1 text-xs"
                  disabled={p.ship.disabled}
                  value={p.ship.payer}
                  onChange={(e) => p.ship?.onChange({ payer: e.target.value === 'shop' ? 'shop' : 'customer', amount: p.ship.amount })}
                >
                  <option value="customer">Khách trả ship</option>
                  <option value="shop">Shop trả ship</option>
                </select>
                <input
                  id="pos-ship"
                  className="h-6 w-28 rounded-md border px-1.5 text-right font-bold tabular-nums"
                  inputMode="numeric"
                  placeholder="0"
                  disabled={p.ship.disabled || p.ship.payer === 'shop'}
                  title={p.exchange ? 'Đổi hàng không thu tiền ship' : p.ship.payer === 'shop' ? 'Shop trả ship: máy bán không thu, kế toán ghi chi phí' : 'Tiền ship khách trả, thu cùng đơn (không vào tổng đơn / hoá đơn)'}
                  value={p.ship.payer === 'shop' || !p.ship.amount ? '' : formatVnd(p.ship.amount)}
                  onChange={(e) => {
                    const amount = digits(e.target.value)
                    p.ship?.onChange(amount > 0 ? { payer: 'customer', amount } : undefined)
                  }}
                />
              </span>
            </div>
          )}
          <div className="pos-compact-summary__line pos-compact-summary__line--grand">
            <span>{p.customerPays ? 'Khách phải trả' : 'Tổng thanh toán'}</span>
            <strong data-testid="pay-total">{formatVnd(p.payAmount)} đ</strong>
          </div>
          {p.voucherUses.length > 0 && (
            <div className="pos-offset-strip" data-testid="voucher-lines">
              {p.voucherUses.map((u) => (
                <div key={u.code} className="pos-offset-strip__line">
                  <span>{voucherLabel(u)}</span>
                </div>
              ))}
            </div>
          )}
          {p.exchange && (
            <div className="pos-offset-strip">
              <div className="pos-offset-strip__line">
                <span>
                  Phiếu hoàn <strong>{p.exchange.orderCode}</strong>
                </span>
                <strong>−{formatVnd(p.exchange.credit)}</strong>
              </div>
              <div className="pos-offset-strip__line">
                <span>Hàng bán mới</span>
                <strong>{formatVnd(p.saleTotal)}</strong>
              </div>
              {p.saleTotal < p.exchange.credit && <p className="pos-offset-strip__warning">Hàng bán mới chưa đủ bù phiếu hoàn. Chọn thêm hàng cho đủ, hoặc bấm "Bỏ phần hoàn".</p>}
            </div>
          )}
          {p.untaxedCount > 0 && <p className="pos-offset-strip__warning">Có {p.untaxedCount} mã chưa khai thuế, chưa bán được.</p>}
          <PosButton
            variant={p.promoCount > 0 ? 'menu-promo' : 'menu-light'}
            disabled={!p.hasLines}
            title={!p.hasLines ? 'Thêm hàng vào giỏ trước' : 'Xem khuyến mãi, quà, điểm thành viên của hoá đơn'}
            onClick={p.onOpenPromo}
          >
            <span className="inline-flex items-center gap-1.5">Khuyến mãi</span>
            {p.promoCount > 0 && <span className="ml-1 rounded-full bg-white/80 px-1.5 py-0.5 text-xs">{p.promoCount}</span>}
          </PosButton>
          {/* NT-BH-118: thông tin hoá đơn khách muốn nhận — nháp, kế toán phát hành; không bắt buộc */}
          {p.invoiceDraft && (
            <PosButton
              variant={p.invoiceDraft.value ? 'menu-promo' : 'menu-light'}
              data-testid="invoice-draft-btn"
              disabled={p.locked}
              title={p.invoiceDraft.value ? `${INVOICE_DRAFT_HINT}: ${invoiceDraftSummary(p.invoiceDraft.value)}` : INVOICE_DRAFT_HINT}
              onClick={() => setDrafting(true)}
            >
              {p.invoiceDraft.value ? 'Hoá đơn ✓' : 'Hoá đơn'}
            </PosButton>
          )}
          <PosButton variant="submit" disabled={!p.canPay} title={p.payBlocked || undefined} onClick={p.onPay}>
            {p.verifying ? 'Đang kiểm tra tồn…' : 'Thanh toán'}
          </PosButton>
        </div>
      </aside>
      {drafting && p.invoiceDraft && (
        <InvoiceDraftDialog
          draft={p.invoiceDraft.value}
          customer={p.invoiceDraft.customer}
          onClose={() => setDrafting(false)}
          onSave={(d) => {
            p.invoiceDraft?.onChange(d)
            setDrafting(false)
          }}
        />
      )}
    </>
  )
}
