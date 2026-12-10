import { useState } from 'react'
import { formatVnd } from '@tgs/pos-core'
import { voucherLabel, type VoucherUse } from '@/features/voucher/shopVoucher'
import { PosButton, PosLabel, PosTextarea } from '@/shared/ui/pos'

// Khung thanh toán bên phải chân màn bán (như màn cũ): ghi chú tổng, Tiền hàng / Chiết khấu / Tổng, dòng voucher, phiếu hoàn khi
// đổi hàng, nút Khuyến mãi · Thanh toán. Số tiền và điều kiện bấm do màn bán tính sẵn và truyền vào.
// [2026-11-30 09:50 AM Võ Hoàng] NGHIEM-THU — NT-BH-072: bỏ nút "Ghi (thu sau)" — POS không bán nợ, thu đủ tiền mỗi đơn (chốt 29/11); công nợ ở kế toán CN01 / BT03 (đóng góp)

const EXPAND_ICON = 'M15 3h6v6M9 21H3v-6M21 3l-7 7M3 21l7-7'
const COLLAPSE_ICON = 'M4 14h6v6M20 10h-6V4M14 10l7-7M3 21l7-7'

type Props = {
  /** NT-BH-108: cho đổi hàng kèm giao (công tắc bán ghi nợ bật). */
  exchangeDelivery?: boolean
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
  /** [2026-11-30 09:55 AM Võ Hoàng] NT-BH-073: đơn giao — phí ship (đã cộng vào payAmount), tóm tắt người nhận; bấm mở hộp Thông tin giao hàng. */
  delivery?: { fee: number; summary: string } | undefined
  onDelivery?: () => void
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
}

export function SalePaymentSummary(p: Props) {
  // NT-BH-108 (chốt 10/12): bật bán ghi nợ thì đổi hàng được kèm giao.
  const sellOnCredit = !!p.exchangeDelivery
  // Nút Thu gọn của màn cũ: chỉ giữ tổng và các nút.
  const [mini, setMini] = useState(false)
  return (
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
        {p.delivery && (
          <div className="pos-compact-summary__line pos-pay-detail" data-testid="delivery-fee">
            <span>Phí ship</span>
            <strong>{formatVnd(p.delivery.fee)}</strong>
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
        {p.onDelivery && (
          <PosButton
            variant={p.delivery ? 'menu-promo' : 'menu-light'}
            disabled={!p.hasLines || (!!p.exchange && !sellOnCredit)}
            title={p.exchange && !sellOnCredit ? 'Đổi hàng không kèm giao hàng' : p.delivery ? `Đơn giao: ${p.delivery.summary} — bấm để sửa / bỏ` : 'Giao hàng: nhập người nhận, địa chỉ, phí ship — khách trả trước đủ tiền'}
            onClick={p.onDelivery}
            data-testid="delivery-button"
          >
            {p.delivery ? 'Đơn giao ✓' : 'Giao hàng'}
          </PosButton>
        )}
        <PosButton variant="submit" disabled={!p.canPay} title={p.payBlocked || undefined} onClick={p.onPay}>
          {p.verifying ? 'Đang kiểm tra tồn…' : 'Thanh toán'}
        </PosButton>
      </div>
    </aside>
  )
}
