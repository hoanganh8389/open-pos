// [2026-12-09 Võ Hoàng] Ớt Chuông (chốt 09/12 mục 6, kiểu A, thấp): chân màn bán một dải 4 ô — Khách | Ghi chú | Khuyến mãi + Giao hàng |
// Tổng + Thanh toán. Bỏ 5 ô Mã KH / Tên / Địa chỉ / MST / Email và nút Mở rộng / Thu gọn; khách đã chọn hiện một dòng tên · SĐT · hạng · điểm,
// nút Sửa (BH17 bật sửa khách) / Lịch sử. Thay cho SaleCustomerBlock + SalePaymentSummary (đóng góp)
import { useState, type Ref } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { toast } from 'sonner'
import { formatVnd } from '@tgs/pos-core'
import { useFeatures } from '@/api/hooks'
import { toCartCustomer } from '@/api/customerGateway'
import type { CartCustomer } from '@/features/cart/cartLogic'
import { useCart } from '@/features/cart/store'
import { EditCustomerDialog } from '@/features/customer/EditCustomerDialog'
import { formatPoints } from '@/features/loyalty/formatPoints'
import { voucherLabel, type VoucherUse } from '@/features/voucher/shopVoucher'
import { PosButton, PosTextarea } from '@/shared/ui/pos'
import { useOpenPage } from '../header/openPage'
import { LegacyCustomerSearch } from '../legacy/LegacyCustomerSearch'
import type { CustomerPoints } from './SaleCustomerBlock'

type Props = {
  customerRef: Ref<HTMLInputElement>
  customer: CartCustomer | undefined
  points?: CustomerPoints | null
  note: string
  locked: boolean
  onNoteChange: (note: string) => void
  onExpandNote: () => void
  grossTotal: number
  discountTotal: number
  customerPays: boolean
  payAmount: number
  delivery?: { fee: number; summary: string } | undefined
  onDelivery?: () => void
  voucherUses: readonly VoucherUse[]
  exchange: { orderCode: string; credit: number } | undefined
  saleTotal: number
  untaxedCount: number
  promoCount: number
  hasLines: boolean
  canPay: boolean
  payBlocked: string
  verifying: boolean
  onOpenPromo: () => void
  onPay: () => void
}

export function SaleFooterCompact({ customerRef, ...p }: Props) {
  const c = p.customer
  const openPage = useOpenPage()
  const { customerEdit } = useFeatures()
  const setCustomer = useCart((s) => s.setCustomer)
  const qc = useQueryClient()
  const [editing, setEditing] = useState(false)
  const sub = [
    p.grossTotal !== p.payAmount && `Tiền hàng ${formatVnd(p.grossTotal)}`,
    p.discountTotal > 0 && `CK −${formatVnd(p.discountTotal)}`,
    p.delivery && `Ship ${formatVnd(p.delivery.fee)}`,
  ].filter(Boolean)
  return (
    <>
      <div className="pos-oc-foot__cell pos-oc-foot__customer">
        <LegacyCustomerSearch ref={customerRef} />
        <div className="pos-oc-foot__who">
          <span className="pos-oc-foot__who-text" title={c ? [c.name, c.phone, c.taxCode && `MST ${c.taxCode}`].filter(Boolean).join(' · ') : undefined}>
            {c ? (
              <>
                <b>{c.name || 'Khách'}</b>
                {c.phone && <> · {c.phone}</>}
                {p.points && c.id && (
                  <>
                    {' '}· {p.points.tierName} · {formatPoints(p.points.available)} {p.points.label}
                    {p.points.earn > 0 && <> · +{formatPoints(p.points.earn)}</>}
                  </>
                )}
                {!c.id && <> · {c.name ? 'khách mới' : 'ghi theo SĐT'}</>}
              </>
            ) : (
              <span className="text-muted">Khách lẻ · bán cho người tiêu dùng</span>
            )}
          </span>
          {c?.id && customerEdit && (
            <PosButton variant="label-link" disabled={p.locked} onClick={() => setEditing(true)}>
              Sửa
            </PosButton>
          )}
          <PosButton
            variant="label-link"
            title={c?.phone ? 'Lịch sử mua của khách đang chọn tại shop này' : 'Khách mua hôm nay tại shop này'}
            onClick={() => (c?.phone ? openPage('Khách hàng', 'customers', `/customers?q=${encodeURIComponent(c.phone)}`) : openPage('Đơn hàng', 'orders'))}
          >
            Lịch sử
          </PosButton>
        </div>
      </div>

      <div className="pos-oc-foot__cell pos-oc-foot__note">
        <PosTextarea id="pos-legacy-note" aria-label="Ghi chú hoá đơn" placeholder="Ghi chú hoá đơn…" readOnly={p.locked} value={p.note} onChange={(e) => p.onNoteChange(e.target.value)} />
        <button type="button" className="pos-oc-foot__note-expand" title="Mở rộng để nhập ghi chú dài" aria-label="Mở rộng ghi chú" onClick={p.onExpandNote}>
          ⤢
        </button>
      </div>

      <div className="pos-oc-foot__cell pos-oc-foot__tools">
        <PosButton
          variant={p.promoCount > 0 ? 'menu-promo' : 'menu-light'}
          disabled={!p.hasLines}
          title={!p.hasLines ? 'Thêm hàng vào giỏ trước' : 'Xem khuyến mãi, quà, điểm thành viên của hoá đơn'}
          onClick={p.onOpenPromo}
        >
          Khuyến mãi
          {p.promoCount > 0 && <span className="ml-1 rounded-full bg-white/80 px-1.5 py-0.5 text-xs">{p.promoCount}</span>}
        </PosButton>
        {p.onDelivery && (
          <PosButton
            variant={p.delivery ? 'menu-promo' : 'menu-light'}
            disabled={!p.hasLines || !!p.exchange}
            title={p.exchange ? 'Đổi hàng không kèm giao hàng' : p.delivery ? `Đơn giao: ${p.delivery.summary} — bấm để sửa / bỏ` : 'Giao hàng: nhập người nhận, địa chỉ, phí ship'}
            onClick={p.onDelivery}
            data-testid="delivery-button"
          >
            {p.delivery ? 'Đơn giao ✓' : 'Giao hàng'}
          </PosButton>
        )}
      </div>

      <div className="pos-oc-foot__cell pos-oc-foot__pay" aria-label="Thanh toán">
        <div className="pos-oc-foot__total">
          <span>{p.customerPays ? 'Khách phải trả' : 'Tổng thanh toán'}</span>
          <strong data-testid="pay-total">{formatVnd(p.payAmount)} đ</strong>
        </div>
        {(sub.length > 0 || p.voucherUses.length > 0 || p.exchange) && (
          <div className="pos-oc-foot__sub" data-testid={p.voucherUses.length ? 'voucher-lines' : undefined}>
            {sub.join(' · ')}
            {p.voucherUses.map((u) => (
              <span key={u.code}> · {voucherLabel(u)}</span>
            ))}
            {p.exchange && (
              <span>
                {' '}· Hoàn {p.exchange.orderCode} −{formatVnd(p.exchange.credit)}
              </span>
            )}
          </div>
        )}
        {p.exchange && p.saleTotal < p.exchange.credit && <p className="pos-oc-foot__warn">Hàng bán mới chưa đủ bù phiếu hoàn.</p>}
        {p.untaxedCount > 0 && <p className="pos-oc-foot__warn">Có {p.untaxedCount} mã chưa khai thuế, chưa bán được.</p>}
        <PosButton variant="submit" disabled={!p.canPay} title={p.payBlocked || undefined} onClick={p.onPay}>
          {p.verifying ? 'Đang kiểm tra tồn…' : 'Thanh toán'}
        </PosButton>
      </div>

      {editing && c?.id && (
        <EditCustomerDialog
          key={c.id}
          customer={{ id: c.id, name: c.name ?? '', phone: c.phone ?? '', address: c.address ?? '', taxCode: c.taxCode ?? '', email: c.email ?? '', orderCount: 0, lastOrderAt: null }}
          onClose={() => setEditing(false)}
          onDone={(r) => {
            setCustomer(toCartCustomer(r.customer))
            setEditing(false)
            void qc.invalidateQueries({ queryKey: ['customers'] })
            toast.success(r.message)
          }}
        />
      )}
    </>
  )
}
