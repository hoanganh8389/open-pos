// [2026-12-09 Võ Hoàng] Ớt Chuông (chốt 09/12 mục 6, kiểu A, thấp): chân màn bán một dải 4 ô — Khách | Ghi chú | Khuyến mãi + Giao hàng |
// Tổng + Thanh toán. Bỏ 5 ô Mã KH / Tên / Địa chỉ / MST / Email và nút Mở rộng / Thu gọn; khách đã chọn hiện một dòng tên · SĐT · hạng · điểm,
// nút Sửa (BH17 bật sửa khách) / Lịch sử. Thay cho SaleCustomerBlock + SalePaymentSummary (đóng góp)
import { useState, type Ref } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { toast } from 'sonner'
import { formatVnd } from '@tgs/pos-core'
import { useFeatures } from '@/api/hooks'
import { toCartCustomer } from '@/api/customerGateway'
import type { CartCustomer, TabInvoiceDraft, TabShip } from '@/features/cart/cartLogic'
import { useCart } from '@/features/cart/store'
import { useCustomerDebt } from '@/api/hooks/debt'
import { CollectDebtDialog } from '@/features/customer/CollectDebtDialog'
import { EditCustomerDialog } from '@/features/customer/EditCustomerDialog'
import { InvoiceDraftDialog } from '@/features/einvoice/InvoiceDraftDialog'
import { INVOICE_DRAFT_HINT, invoiceDraftSummary } from '@/features/einvoice/invoiceDraft'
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
  /** [2026-12-11 06:30 PM Võ Hoàng] NGHIEM-THU — NT-BH-111: ô Tiền ship + ai trả (công tắc shipCollect); null = ô chờ như cũ (đóng góp). */
  ship?: (TabShip & { disabled: boolean; onChange: (ship: TabShip | undefined) => void }) | null
  /** [2026-12-11 Võ Hoàng] NGHIEM-THU — NT-BH-118: hoá đơn nháp (công tắc invoiceHold); null = không có nút (đóng góp). */
  invoiceDraft?: { value: TabInvoiceDraft | undefined; onChange: (draft: TabInvoiceDraft | undefined) => void } | null
}

/** Ô số tiền: chỉ giữ chữ số (gõ "30.000" hay "30000" đều ra 30000). */
const digits = (v: string) => Number(v.replace(/\D/g, '').slice(0, 10)) || 0

export function SaleFooterCompact({ customerRef, ...p }: Props) {
  const c = p.customer
  const openPage = useOpenPage()
  const { customerEdit, sellOnCredit } = useFeatures()
  // [2026-12-10 Võ Hoàng] NT-BH-108: khách đang nợ → chip "Đang nợ" + nút Thu nợ (công tắc bán ghi nợ bật).
  const debt = useCustomerDebt(c?.id, sellOnCredit)
  const owed = debt.data && debt.data.balance > 0 ? debt.data : null
  const [collecting, setCollecting] = useState(false)
  const setCustomer = useCart((s) => s.setCustomer)
  const qc = useQueryClient()
  const [editing, setEditing] = useState(false)
  const [drafting, setDrafting] = useState(false)
  return (
    <>
      {/* [2026-12-09 Võ Hoàng] chốt 09/12 đợt 2 mục 9: nút Sửa / Lịch sử nổi bật; Lịch sử mở thẳng lịch sử khách; điểm nổi bật, bỏ điểm dự kiến (đóng góp) */}
      <div className="pos-oc-foot__cell pos-oc-foot__customer">
        <LegacyCustomerSearch ref={customerRef} />
        <div className="pos-oc-foot__who">
          <span className="pos-oc-foot__who-text" title={c ? [c.name, c.phone, c.taxCode && `MST ${c.taxCode}`].filter(Boolean).join(' · ') : undefined}>
            {c ? (
              <>
                <b>{c.name || 'Khách'}</b>
                {c.phone && <> · {c.phone}</>}
                {!c.id && <> · {c.name ? 'khách mới' : 'ghi theo SĐT'}</>}
              </>
            ) : (
              <span className="text-muted">Khách lẻ · bán cho người tiêu dùng</span>
            )}
          </span>
          {p.points && c?.id && (
            <span className="pos-oc-foot__points" aria-label="Điểm thành viên" title={`Hạng ${p.points.tierName}`}>
              {p.points.tierName} · <b>{formatPoints(p.points.available)}</b> {p.points.label}
            </span>
          )}
          {owed && c?.id && (
            <button type="button" className="pos-oc-foot__btn pos-oc-foot__debt" title="Khách đang nợ — bấm để thu nợ" onClick={() => setCollecting(true)}>
              Đang nợ <b>{formatVnd(owed.balance)}</b> · Thu nợ
            </button>
          )}
          {c?.id && customerEdit && (
            <button type="button" className="pos-oc-foot__btn" disabled={p.locked} onClick={() => setEditing(true)}>
              Sửa
            </button>
          )}
          {/* NT-BH-118: thông tin hoá đơn khách muốn nhận — nháp, kế toán phát hành; không bắt buộc, không hộp nào sau thanh toán */}
          {p.invoiceDraft && (
            <button
              type="button"
              className={`pos-oc-foot__btn${p.invoiceDraft.value ? ' is-active' : ''}`}
              data-testid="invoice-draft-btn"
              disabled={p.locked}
              title={p.invoiceDraft.value ? `${INVOICE_DRAFT_HINT}: ${invoiceDraftSummary(p.invoiceDraft.value)}` : INVOICE_DRAFT_HINT}
              onClick={() => setDrafting(true)}
            >
              {p.invoiceDraft.value ? 'Hoá đơn ✓' : 'Hoá đơn'}
            </button>
          )}
          <button
            type="button"
            className="pos-oc-foot__btn"
            title={c?.phone ? 'Lịch sử mua của khách đang chọn tại shop này' : 'Khách mua hôm nay tại shop này'}
            onClick={() =>
              c?.phone
                ? openPage(`Lịch sử · ${c.name || c.phone}`, 'customers', `/customers?q=${encodeURIComponent(c.phone)}`, c.phone)
                : openPage('Đơn hàng', 'orders')
            }
          >
            Lịch sử
          </button>
        </div>
      </div>

      <div className="pos-oc-foot__cell pos-oc-foot__note">
        <PosTextarea id="pos-legacy-note" aria-label="Ghi chú hoá đơn" placeholder="Ghi chú hoá đơn…" readOnly={p.locked} value={p.note} onChange={(e) => p.onNoteChange(e.target.value)} />
        <button type="button" className="pos-oc-foot__note-expand" title="Mở rộng để nhập ghi chú dài" aria-label="Mở rộng ghi chú" onClick={p.onExpandNote}>
          ⤢
        </button>
      </div>

      {/* [2026-12-09 Võ Hoàng] chốt 09/12 đợt 2 mục 4: cột trái Tiền hàng · Chiết khấu · Tiền ship · Tổng; cột phải Khuyến mãi + Giao hàng, dưới là Thanh toán (đóng góp) */}
      <div className="pos-oc-foot__cell pos-oc-foot__pay" aria-label="Thanh toán">
        <div className="pos-oc-foot__lines">
          <div className="pos-oc-foot__line">
            <span>Tiền hàng</span>
            <b>{formatVnd(p.grossTotal)}</b>
          </div>
          <div className="pos-oc-foot__line">
            <span>Chiết khấu</span>
            <b>{p.discountTotal > 0 ? `−${formatVnd(p.discountTotal)}` : '0'}</b>
          </div>
          {p.ship ? (
            // NT-BH-111: khách trả ship → cộng vào số phải thu (tiền thu hộ, không vào tổng đơn / hoá đơn); shop trả ship → không thu, kế toán ghi chi phí.
            <div className="pos-oc-foot__line" data-testid="ship-collect">
              <label htmlFor="pos-oc-ship">Tiền ship</label>
              <span className="pos-oc-foot__ship-row">
                <select
                  aria-label="Ai trả tiền ship"
                  className="pos-oc-foot__ship-payer"
                  disabled={p.ship.disabled}
                  value={p.ship.payer}
                  onChange={(e) => p.ship?.onChange({ payer: e.target.value === 'shop' ? 'shop' : 'customer', amount: p.ship.amount })}
                >
                  <option value="customer">Khách trả ship</option>
                  <option value="shop">Shop trả ship</option>
                </select>
                <input
                  id="pos-oc-ship"
                  className="pos-oc-foot__ship"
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
          ) : (
            <div className="pos-oc-foot__line">
              <label htmlFor="pos-oc-ship">Tiền ship</label>
              {/* Thu hộ hãng giao hàng (chốt 09/12): hạch toán phải trả hãng, không lên hoá đơn — nối kế toán ở đợt sau */}
              <input id="pos-oc-ship" className="pos-oc-foot__ship" inputMode="numeric" placeholder="0" readOnly value="" title="Đang làm: ô tự điền tiền ship thu hộ hãng giao hàng — nối kế toán ở đợt sau" />
            </div>
          )}
          {p.voucherUses.map((u) => (
            <div key={u.code} className="pos-oc-foot__line is-note" data-testid="voucher-lines">
              <span>{voucherLabel(u)}</span>
            </div>
          ))}
          {p.exchange && (
            <div className="pos-oc-foot__line">
              <span>Hoàn {p.exchange.orderCode}</span>
              <b>−{formatVnd(p.exchange.credit)}</b>
            </div>
          )}
          <div className="pos-oc-foot__line is-total">
            <span>{p.customerPays ? 'Khách phải trả' : 'Tổng thanh toán'}</span>
            <strong data-testid="pay-total">{formatVnd(p.payAmount)} đ</strong>
          </div>
          {p.exchange && p.saleTotal < p.exchange.credit && <p className="pos-oc-foot__warn">Hàng bán mới chưa đủ bù phiếu hoàn.</p>}
          {p.untaxedCount > 0 && <p className="pos-oc-foot__warn">Có {p.untaxedCount} mã chưa khai thuế, chưa bán được.</p>}
        </div>
        <div className="pos-oc-foot__actions">
          <div className="pos-oc-foot__actions-row">
            <PosButton
              variant={p.promoCount > 0 ? 'menu-promo' : 'menu-light'}
              disabled={!p.hasLines}
              title={!p.hasLines ? 'Thêm hàng vào giỏ trước' : 'Xem khuyến mãi, quà, điểm thành viên của hoá đơn'}
              onClick={p.onOpenPromo}
            >
              Khuyến mãi
              {p.promoCount > 0 && <span className="ml-1 rounded-full bg-white/80 px-1.5 py-0.5 text-xs">{p.promoCount}</span>}
            </PosButton>
          </div>
          <PosButton variant="submit" disabled={!p.canPay} title={p.payBlocked || undefined} onClick={p.onPay}>
            {p.verifying ? 'Đang kiểm tra tồn…' : 'Thanh toán'}
          </PosButton>
        </div>
      </div>

      {collecting && owed && c?.id && (
        <CollectDebtDialog customer={{ id: c.id, name: c.name ?? '', phone: c.phone ?? '' }} debt={owed} onClose={() => setCollecting(false)} />
      )}
      {drafting && p.invoiceDraft && (
        <InvoiceDraftDialog
          draft={p.invoiceDraft.value}
          customer={c}
          onClose={() => setDrafting(false)}
          onSave={(d) => {
            p.invoiceDraft?.onChange(d)
            setDrafting(false)
          }}
        />
      )}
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
