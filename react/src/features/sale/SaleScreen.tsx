import { useEffect, useEffectEvent, useMemo, useRef, useState } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { Link, useNavigate } from 'react-router-dom'
import { toast } from 'sonner'
import { formatVnd } from '@tgs/pos-core'
import { KETOAN_MODULE, api } from '@/api/client'
import { useBootstrap } from '@/api/hooks'
import type { Order, StockLevel } from '@/api/types'
import { BOOT } from '@/app/boot'
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { activeTab, isLocked, toCartProduct } from '@/features/cart/cartLogic'
import { hydrateCart, useActiveTab, useCart } from '@/features/cart/store'
import { addBlockReason } from '@/features/cart/stockGuard'
import { useCatalog } from '@/features/catalog/useCatalog'
import { LoyaltyPanel } from '@/features/loyalty/LoyaltyPanel'
import { useTabLoyalty } from '@/features/loyalty/useTabLoyalty'
import { addRewardGifts } from '@/features/promotions/pricing'
import { PromotionPanel } from '@/features/promotions/PromotionPanel'
import { PromotionDialog } from '@/features/promotions/PromotionDialog'
import { usePromoTableRows } from '@/features/promotions/usePromoTableRows'
import { needsPromoReview, rowsSignature } from '@/features/promotions/promoTable'
import { useTabPromotions } from '@/features/promotions/usePromotions'
import { CashDialog } from '@/features/checkout/CashDialog'
import { QrDialog } from '@/features/checkout/QrDialog'
import { EinvoiceDialog } from '@/features/einvoice/EinvoiceDialog'
import { afterPayEinvoiceOrder } from '@/features/einvoice/autoOpen'
import { hasEinvoice } from '@/api/einvoice'
import { SplitDialog } from '@/features/checkout/SplitDialog'
import { ResultDialog } from '@/features/checkout/ResultDialog'
import { VerifyDialog } from '@/features/checkout/VerifyDialog'
import { verifyCart, type CartIssue } from '@/features/checkout/verifyCart'
import { useCheckout } from '@/features/checkout/useCheckout'
import { useQrUnavailable, usesQrGateway } from '@/features/checkout/useQrReady'
import { checkPromoQuota, type PromoQuota } from '@/features/checkout/promoQuota'
import { applyShopVouchers, voucherCodes, voucherLabel } from '@/features/voucher/shopVoucher'
import { VoucherPanel } from '@/features/voucher/VoucherPanel'
import { printReceipt } from '@/features/receipt/printReceipt'
import { buildReceipt, buildZReceipt } from '@/core/receipt'
import { ORDERS_ARE_FAKE } from '@/app/env'
import { LegacyCartTable } from './legacy/LegacyCartTable'
import { LegacyCustomerSearch } from './legacy/LegacyCustomerSearch'
import { LegacyHeader, LegacyPageTabs } from './legacy/LegacyHeader'
import { PageTabHost } from './legacy/PageTabHost'
import { legacyHeaderHtml } from './legacy/legacyHeaderHtml'
import { LegacyInvoiceTabs } from './legacy/LegacyInvoiceTabs'
import { LegacyProductSearch } from './legacy/LegacyProductSearch'

// Màn bán hàng — GIAO DIỆN GIỐNG MÀN POS CŨ (15/11/2026, tgs_pos templates/front/pos-layout-tailwind.php, bố cục "compact"):
//   đầu  = logo · tên shop · menu chức năng · thẻ nhân viên (vỏ WP dựng bằng partial cũ) + thanh tab "Bán hàng | Quản lý giao dịch
//          thanh toán" + hàng Lý do xuất · Tìm sản phẩm · Số phiếu xuất · Ngày xuất · Ca làm việc · Hình thức TT · Nguồn bán;
//   giữa = tab hoá đơn (Toàn cảnh, Thêm quà ghi log kế toán, Xóa giỏ) + bảng 13 cột + dòng Tổng hợp;
//   chân = khách hàng (3 nút tra cứu, Mã KH / Tên KH / Địa chỉ / MST / Email) + ghi chú tổng + khung thanh toán (Khuyến mãi,
//          Thanh toán, Ghi (thu sau)). CSS là CSS của màn cũ (src/assets/css/pos-*.css), giao diện shop (Mèo Thần Tài…) theo vỏ WP.
// Logic giữ nguyên màn mới (nối module pos của kế toán): kiểm giỏ, khuyến mại Core, điểm, đổi hàng, QR, bán dự phòng.
// Phím: F2 về ô tìm hàng, F4 tìm khách, F7 QR chuyển khoản, F8 nhiều hình thức, F9 tiền mặt (như màn mới).

type PayMode = 'cash' | 'split' | 'qr' | 'credit'
// Như màn cũ (pos-tailwind.js getCurrentInvoiceMeta): trước 12 giờ là ca Sáng, từ 12 giờ là ca Chiều.
const shiftOfHour = (h: number) => (h < 12 ? 'Sáng' : 'Chiều')
const dateLabel = (d: Date) =>
  `${String(d.getDate()).padStart(2, '0')}/${String(d.getMonth() + 1).padStart(2, '0')}/${d.getFullYear()} ${String(d.getHours()).padStart(2, '0')}:${String(d.getMinutes()).padStart(2, '0')}`

export default function SaleScreen() {
  const boot = useBootstrap()
  const navigate = useNavigate()
  const searchRef = useRef<HTMLInputElement>(null)
  const customerRef = useRef<HTMLInputElement>(null)
  const ready = useCart((s) => s.ready)
  const addProduct = useCart((s) => s.addProduct)
  const setSaleSource = useCart((s) => s.setSaleSource)
  const setExportReason = useCart((s) => s.setExportReason)
  const setNote = useCart((s) => s.setNote)
  const queryClient = useQueryClient()
  // Tồn mới nhất máy đã biết (ô tìm / bảng hàng tải về, làm mới 30 giây): kiểm thêm vượt tồn không phải hỏi mạng.
  const cachedAvailable = (sku: string) => {
    let best: { at: number; available: number } | undefined
    for (const q of queryClient.getQueryCache().findAll({ queryKey: ['stock'] })) {
      const hit = (q.state.data as StockLevel[] | undefined)?.find((x) => x.sku === sku)
      if (hit && (!best || q.state.dataUpdatedAt > best.at)) best = { at: q.state.dataUpdatedAt, available: hit.available }
    }
    return best?.available
  }
  const tab = useActiveTab()
  const locked = isLocked(tab)
  const nameOf = (sku: string) => tab.lines.find((l) => l.product.sku === sku)?.product.name ?? sku
  const checkout = useCheckout(nameOf)
  const [payOpen, setPayOpen] = useState<'cash' | 'split' | null>(null)
  // Hoá đơn VAT mở tay (nút ở màn kết quả) hoặc mở lại để sửa người mua khi Viettel từ chối (NT-BH-034).
  const [einvoiceOrder, setEinvoiceOrder] = useState<{ order: Order; message?: string } | null>(null)
  // NT-BH-034: đơn đã qua màn "Khách xuất hoá đơn" tự mở sau thanh toán (gửi thuế hoặc huỷ gửi thuế).
  const [einvoiceHandled, setEinvoiceHandled] = useState<string | null>(null)
  const [verifying, setVerifying] = useState(false)
  const [issues, setIssues] = useState<{ changes: CartIssue[]; blockers: CartIssue[] }>({ changes: [], blockers: [] })
  // Khung màn cũ: Toàn cảnh, hộp Khuyến mãi, menu Lý do xuất, thu gọn khung thanh toán, hình thức TT của nút Thanh toán.
  const [focus, setFocus] = useState(false)
  const [promoOpen, setPromoOpen] = useState(false)
  const [reasonOpen, setReasonOpen] = useState(false)
  const [payMini, setPayMini] = useState(false)
  const [noteOpen, setNoteOpen] = useState(false)
  const [payMethod, setPayMethod] = useState<string>('')
  // Cổng QR chưa dùng được (shop chưa khai tài khoản nhận): bỏ dòng QR khỏi chia tiền, khoá Chuyển khoản / QR ở ô Hình thức TT.
  const qrOff = useQrUnavailable()
  const [now, setNow] = useState(() => new Date())

  useEffect(() => {
    void hydrateCart(() => toast.warning('Trình duyệt không cho lưu giỏ hàng: tải lại trang sẽ mất giỏ.'))
    const t = setInterval(() => setNow(new Date()), 30_000)
    return () => clearInterval(t)
  }, [])

  // Danh mục mới (phiên bản đổi / sau PRICE_CHANGED): áp giá mới vào giỏ để lần thanh toán sau khớp server.
  const catalog = useCatalog()
  const catalogBySku = useMemo(() => new Map((catalog.data?.items ?? []).map((p) => [p.sku, p])), [catalog.data])
  const syncCatalog = useCart((s) => s.syncCatalog)
  // Khuyến mãi tính ngay trên máy (D14); tổng tiền, dựng đơn đều đọc hoá đơn đã áp khuyến mãi.
  const promos = useTabPromotions(tab, catalog.data?.items)
  // Điểm thành viên: quà đổi điểm là dòng quà giá 0, không đổi tổng tiền.
  const loyalty = useTabLoyalty(tab, promos.priced)
  // Hộp "Chọn quà tặng / giá khuyến mãi" (POS cũ): bấm Thanh toán lần đầu mà chưa xem khuyến mãi thì tự mở; Enter trong hộp = đi tiếp.
  const promoRows = usePromoTableRows(tab, promos, catalog.data?.items)
  const promoSeen = useRef(new Map<string, string>())
  const promoNext = useRef<PayMode>('cash')
  // Bản mới nhất cho openPayment đọc sau bước kiểm giỏ (await): lúc đó khuyến mãi của giỏ vừa quét đã tính xong.
  const promoNow = useRef({ rows: promoRows, loading: promos.loading })
  useEffect(() => {
    promoNow.current = { rows: promoRows, loading: promos.loading }
  })
  const [promoTableOpen, setPromoTableOpen] = useState(false)
  const openPromoTable = () => {
    promoSeen.current.set(tab.id, rowsSignature(promoNow.current.rows))
    setPromoOpen(false)
    setPromoTableOpen(true)
  }
  const rewardPriced = useMemo(
    () =>
      addRewardGifts(
        promos.priced,
        tab.id,
        loyalty.selected.filter((r) => r.rewardType === 'product').map((r) => ({ index: r.index, sku: r.sku, name: r.productName, qty: r.quantity })),
        (sku) => catalogBySku.get(sku),
      ),
    [promos.priced, tab.id, loyalty.selected, catalogBySku],
  )
  // Voucher TGS / hãng của khách (kế toán NT-BH-026): TGS = chiết khấu vào dòng (đổi tổng), hãng = dòng thanh toán (khách trả phần còn lại).
  const vouchersApplied = useMemo(() => applyShopVouchers(rewardPriced, tab.shopVouchers ?? []), [rewardPriced, tab.shopVouchers])
  const priced = vouchersApplied.priced
  const usedVoucherCodes = voucherCodes(vouchersApplied)
  const brandPaid = vouchersApplied.payments.reduce((t, p) => t + p.amount, 0)
  const totals = priced.totals
  // Đổi hàng (#22): tiền hàng trả trừ vào đơn; khách trả phần chênh.
  const credit = tab.exchange?.credit ?? 0
  const payTotal = Math.max(0, totals.total - credit - brandPaid)
  useEffect(() => {
    if (!ready || !catalog.data) return
    const repriced = syncCatalog(catalogBySku)
    if (repriced.length) toast.info(`Đã cập nhật giá mới cho ${repriced.length} mã trong giỏ: ${repriced.join(', ')}`)
  }, [ready, catalog.data, catalogBySku, syncCatalog])

  // Lỗi nghiệp vụ: báo một lần rồi thôi (giỏ đã mở khoá để sửa). Lỗi chưa rõ kết quả: hiện ở thanh "Gửi lại".
  useEffect(() => {
    if (checkout.failure?.kind === 'rejected') {
      toast.error(checkout.failure.message, { description: checkout.failure.code })
      checkout.clearFailure()
    }
  }, [checkout])

  async function openPayment(mode: PayMode = 'cash') {
    // Đọc giỏ ngay trong store, không lấy theo lần vẽ gần nhất: quét mã rồi bấm F9 liền thì React có thể
    // chưa kịp vẽ lại, giỏ "cũ" còn trống → báo nhầm "Giỏ hàng trống" (bắt được khi chạy e2e 30/10).
    const current = activeTab(useCart.getState())
    if (isLocked(current) || checkout.sending || verifying) return
    // Khung khuyến mãi nhanh đang mở = thu ngân đang xem khuyến mãi: coi như đã xem.
    if (promoOpen) promoSeen.current.set(tab.id, rowsSignature(promoRows))
    setPromoOpen(false)
    const reason = checkout.check(current)
    if (reason) return toast.error(reason)
    // Không tạo đơn chờ chuyển khoản khi cổng QR chưa dùng được (đơn sẽ treo).
    if (mode === 'qr' && qrOff) return toast.error(`${qrOff} Chọn hình thức khác hoặc vào "Cấu hình QR và bill bán hàng".`)
    if (mode === 'credit' && !current.customer) return toast.error('Ghi (thu sau) là bán nợ: chọn khách hàng trước.')

    // Cổng kiểm giỏ: tồn mới nhất + ĐVT / giá / thuế theo danh mục. Có gì đổi thì tự sửa, báo, chờ bấm lại.
    setVerifying(true)
    try {
      const report = await verifyCart(useCart.getState(), current, catalogBySku, (skus) =>
        api.get<StockLevel[]>('/pos/stock', { skus: skus.join(',') }),
      )
      if (report.offline) {
        toast.warning('Không kiểm được tồn & giá mới nhất (mất mạng). Vẫn cho thanh toán; máy chủ kiểm lại khi chốt đơn.')
      } else {
        useCart.getState().applyVerify(current.id, report.results)
        if (report.changes.length || report.blockers.length) {
          setIssues({ changes: report.changes, blockers: report.blockers })
          return
        }
      }
    } finally {
      setVerifying(false)
    }
    const after = checkout.check(activeTab(useCart.getState()))
    if (after) return toast.error(after)
    // Như POS cũ (openPromoReminderOnCheckout): giỏ có khuyến mãi mà chưa mở xem / còn quà chưa chọn → mở hộp chọn khuyến mãi trước.
    if (activeTab(useCart.getState()).id === tab.id) {
      // Khuyến mãi của giỏ vừa đổi đang tính: chờ tối đa 3 giây; quá thì cho đi tiếp (mất mạng không được chặn bán — máy chủ tính lại).
      for (let i = 0; i < 30 && promoNow.current.loading; i++) await new Promise((r) => setTimeout(r, 100))
      if (!promoNow.current.loading && needsPromoReview(promoNow.current.rows, promoSeen.current.get(tab.id))) {
        promoNext.current = mode
        openPromoTable()
        return toast.info('Kiểm tra khuyến mãi trước khi thanh toán')
      }
    }
    // Chương trình khuyến mại có hạn mức lượt ở cửa hàng (kế toán NT-BH-025): hết lượt thì báo trước, không mở thanh toán.
    // Mất mạng / không hỏi được thì cho đi tiếp — máy chủ kiểm lần cuối lúc nhận đơn.
    const quotaBlock = await checkPromoQuota((priced?.policyRefs ?? []).map((r) => r.key), (keys) =>
      api.get<{ items: PromoQuota[] }>('/pos/promo/quota', { keys: keys.join(',') }),
    )
    if (quotaBlock) return toast.error(quotaBlock)
    // QR: tạo đơn chờ chuyển khoản ngay (giữ tồn 5 phút), hộp QR mở khi máy chủ trả đơn.
    if (mode === 'qr') {
      if (activeTab(useCart.getState()).exchange) return toast.error('Đổi hàng: thanh toán phần chênh bằng tiền mặt hoặc nhiều hình thức.')
      return checkout.pay(activeTab(useCart.getState()), { mode: 'qr' }, priced, usedVoucherCodes)
    }
    // Ghi (thu sau): bán nợ, không phiếu thu — thu sau ở lịch sử thanh toán (như nút cũ).
    if (mode === 'credit') return checkout.pay(activeTab(useCart.getState()), { mode: 'credit' }, priced, usedVoucherCodes)
    const ex = activeTab(useCart.getState()).exchange
    if (ex && totals.total < ex.credit) return toast.error('Đổi hàng phải bằng hoặc cao hơn giá trị hàng trả.')
    setPayOpen(mode)
  }

  function removeBlocked() {
    const remove = useCart.getState().removeLine
    for (const b of issues.blockers) if (b.lineId) remove(b.lineId)
    setIssues({ changes: [], blockers: [] })
  }

  // Phím tắt luôn dùng bản mới nhất của openPayment (tab, trạng thái gửi đổi liên tục) mà không phải gắn lại listener.
  const onPayKey = useEffectEvent(openPayment)
  useEffect(() => {
    const onKey = (e: globalThis.KeyboardEvent) => {
      if (e.key === 'F2') {
        e.preventDefault()
        searchRef.current?.focus()
      } else if (e.key === 'F4') {
        e.preventDefault()
        customerRef.current?.focus()
      } else if (e.key === 'F9' || e.key === 'F8' || e.key === 'F7') {
        e.preventDefault()
        void onPayKey(e.key === 'F8' ? 'split' : e.key === 'F7' ? 'qr' : 'cash')
      }
    }
    window.addEventListener('keydown', onKey)
    return () => window.removeEventListener('keydown', onKey)
  }, [])

  // Chia tiền dùng mọi hình thức của chi nhánh trừ ghi thu sau (công nợ, không phải tiền thu). Có phần QR thì đơn chờ
  // chuyển khoản, hộp QR mở cho phần đó (như POS cũ).
  const splitMethods = useMemo(
    () => (boot.data?.paymentMethods ?? []).filter((m) => m.kind !== 'credit' && m.kind !== 'offset' && !(qrOff && m.kind === 'qr')),
    [boot.data, qrOff],
  )
  // Ô "Hình thức TT" như màn cũ: các hình thức thu tiền của chi nhánh + "Nhiều hình thức". Nút Thanh toán đi theo ô này.
  const payOptions = useMemo(
    () => [
      ...(boot.data?.paymentMethods ?? [])
        .filter((m) => m.kind !== 'credit' && m.kind !== 'offset')
        .map((m) => ({ value: m.code, label: m.name, kind: m.kind, off: !!qrOff && usesQrGateway(m.kind) })),
      { value: '__split', label: 'Nhiều hình thức', kind: 'split', off: false },
    ],
    [boot.data, qrOff],
  )
  // Mặc định Tiền mặt như màn cũ (danh sách của kế toán có thể xếp Chuyển khoản lên đầu).
  const defaultPay = payOptions.find((o) => o.kind === 'cash')?.value ?? payOptions.find((o) => !o.off)?.value ?? ''
  // Hình thức đã chọn bị khoá (cổng QR vừa báo chưa dùng được) → về mặc định.
  const chosenPay = payOptions.find((o) => o.value === payMethod && !o.off) ? payMethod : defaultPay
  const payKind = payOptions.find((o) => o.value === chosenPay)?.kind ?? 'cash'
  const payByMethod = () => void openPayment(payKind === 'cash' ? 'cash' : payKind === 'qr' || payKind === 'transfer' ? 'qr' : 'split')

  const nextCode = boot.data?.reservedCodes.sale[0]
  const receiptCtx = boot.data && {
    store: { name: boot.data.branch.name, address: boot.data.branch.address },
    cashier: boot.data.user.name,
    test: ORDERS_ARE_FAKE,
    methodName: (code: string) => boot.data?.paymentMethods.find((m) => m.code === code)?.name ?? code,
  }
  const receipt = checkout.result && receiptCtx ? buildReceipt(checkout.result.order, receiptCtx) : null
  // Bill Z in liền sau bill chính, cùng một lượt in (POS cũ).
  const zReceipt = checkout.result && receiptCtx ? buildZReceipt(checkout.result.order, receiptCtx) : null
  const printBill = () => receipt && void printReceipt(zReceipt ? [receipt, zReceipt] : receipt)
  // NT-BH-034 (như POS cũ openPaidReceiptWithViettelReview): shop có plugin Viettel → thanh toán xong tự mở màn "Khách xuất hoá đơn".
  const afterPayEinvoice = afterPayEinvoiceOrder(checkout.result?.order, hasEinvoice(), einvoiceHandled)

  const reasons = BOOT?.exportReasons?.length ? BOOT.exportReasons : [{ code: 'XBA', label: 'Xuất bán tại Cửa hàng' }]
  const reasonCode = tab.exportReason ?? reasons[0]!.code
  // Khung tiền như màn cũ: Tiền hàng = giá gồm thuế × SL (trước giảm), Chiết khấu = khuyến mại + chiết khấu tay, Tổng = phải trả.
  const grossTotal = Math.round(tab.lines.reduce((s, l) => s + l.unitPrice * l.qty, 0))
  const discountTotal = Math.max(0, grossTotal - totals.total)
  const promoCount = (promos.coreApplied?.length ?? 0) || (promos.outcome?.rows.length ?? 0)
  const canPay = ready && !locked && tab.lines.length > 0 && !verifying
  const payBlocked = !ready ? 'Đang tải giỏ hàng' : locked ? 'Hoá đơn đang chờ máy chủ xác nhận' : tab.lines.length === 0 ? 'Giỏ hàng trống' : verifying ? 'Đang kiểm tra tồn…' : ''
  const c = tab.customer
  const hasLegacyHeader = legacyHeaderHtml() !== null

  return (
    <div id="pos-tailwind-app" className="hide-print flex h-full antialiased text-blue-gray-800">
      <div className={`pos-compact-shell flex-1 min-w-0 h-full${BOOT?.shellClass ? ` ${BOOT.shellClass}` : ''}${focus ? ' is-focus-mode' : ''}`}>
        <div className="pos-compact-shell__grid">
          <section className="pos-compact-panel pos-compact-panel--header">
            {hasLegacyHeader ? (
              <>
                <LegacyHeader />
                <LegacyPageTabs />
              </>
            ) : (
              // Ngoài vỏ WP (dev, e2e) không có khối đầu trang màn cũ: vẫn ghi shop và thu ngân như dòng tiêu đề màn cũ.
              boot.data && (
                <div className="pos-compact-top-row">
                  <div className="pos-compact-brand">
                    <span className="pos-compact-brand__title">{boot.data.branch.name}</span>
                  </div>
                  <span className="pos-compact-brand__cashier">{boot.data.user.name}</span>
                </div>
              )
            )}
            <div className="pos-compact-header-main">
              <div className="pos-compact-toolbar-row">
                <div className="pos-compact-toolbar">
                  <div className="pos-compact-field pos-compact-field--export-reason">
                    <label className="pos-compact-field__label">Lý do xuất</label>
                    <div className="pos-export-reason">
                      <button
                        type="button"
                        className="pos-compact-input pos-export-reason__trigger"
                        aria-label="Lý do xuất"
                        aria-expanded={reasonOpen}
                        disabled={locked}
                        title={reasons.find((r) => r.code === reasonCode)?.label}
                        onClick={() => setReasonOpen((o) => !o)}
                        onBlur={() => setReasonOpen(false)}
                      >
                        {reasonCode}
                      </button>
                      {reasonOpen && (
                        <div className="pos-export-reason__list" onMouseDown={(e) => e.preventDefault()}>
                          {reasons.map((r) => (
                            <button
                              key={r.code}
                              type="button"
                              className={`pos-export-reason__item${r.code === reasonCode ? ' is-highlighted' : ''}`}
                              onClick={() => {
                                setExportReason(tab.id, r.code === reasons[0]!.code ? undefined : r.code)
                                setReasonOpen(false)
                              }}
                            >
                              <span className="pos-export-reason__item-code">{r.code}</span>
                              <span className="pos-export-reason__item-label">{r.label}</span>
                            </button>
                          ))}
                        </div>
                      )}
                    </div>
                  </div>
                  <div className="pos-compact-field pos-compact-field--search">
                    <label className="pos-compact-field__label">Tìm sản phẩm</label>
                    <LegacyProductSearch
                      ref={searchRef}
                      onSelect={(p) => {
                        if (locked) return toast.warning('Hoá đơn đang chờ máy chủ xác nhận, chưa thêm hàng được. Mở hoá đơn khác (+).')
                        const product = toCartProduct(p)
                        const blocked = addBlockReason(useCart.getState(), product, cachedAvailable(p.sku))
                        if (blocked) toast.error(blocked)
                        else addProduct(product)
                      }}
                      onNotFound={(code) => toast.error(`Không tìm thấy mã ${code}`)}
                    />
                  </div>
                </div>
                <div className="pos-compact-meta-grid">
                  <div className="pos-compact-field">
                    <label className="pos-compact-field__label">Số phiếu xuất</label>
                    <input
                      type="text"
                      readOnly
                      className="pos-compact-input"
                      data-testid="invoice-code"
                      title={KETOAN_MODULE ? 'Kế toán cấp số phiếu khi lưu đơn' : undefined}
                      value={boot.data ? (nextCode ?? (KETOAN_MODULE ? 'Cấp khi lưu' : 'Hết dải số')) : boot.isError ? '—' : 'Đang tải…'}
                    />
                  </div>
                  <div className="pos-compact-field">
                    <label className="pos-compact-field__label">Ngày xuất</label>
                    <input type="text" readOnly className="pos-compact-input" value={dateLabel(now)} />
                  </div>
                  <div className="pos-compact-field">
                    <label className="pos-compact-field__label">Ca làm việc</label>
                    {boot.data && !boot.data.openShift ? (
                      <Link to="/shift" className="pos-compact-input pos-compact-input--attention" title="Bấm để mở ca">
                        Chưa mở ca — bấm để mở ca
                      </Link>
                    ) : (
                      <input
                        type="text"
                        readOnly
                        className="pos-compact-input"
                        title={boot.data?.openShift ? `Ca mở lúc ${new Date(boot.data.openShift.openedAt).toLocaleTimeString('vi-VN', { hour: '2-digit', minute: '2-digit' })}` : undefined}
                        value={shiftOfHour(now.getHours())}
                      />
                    )}
                  </div>
                  <div className="pos-compact-field pos-compact-field--payment">
                    <label className="pos-compact-field__label" htmlFor="pos-legacy-pay-method">
                      Hình thức TT
                    </label>
                    <select id="pos-legacy-pay-method" className="pos-compact-input" value={chosenPay} onChange={(e) => setPayMethod(e.target.value)} title={qrOff ?? undefined}>
                      {payOptions.map((o) => (
                        <option key={o.value} value={o.value} disabled={o.off}>
                          {o.off ? `${o.label} (chưa khai tài khoản QR)` : o.label}
                        </option>
                      ))}
                    </select>
                  </div>
                  {boot.data && boot.data.saleSources.length > 0 && (
                    <div className="pos-compact-field pos-compact-field--sale-source">
                      <label className="pos-compact-field__label" htmlFor="sale-source">
                        Nguồn bán
                      </label>
                      <select
                        id="sale-source"
                        className="pos-compact-input"
                        disabled={locked}
                        value={tab.saleSource ?? boot.data.saleSources[0]!.code}
                        onChange={(e) => setSaleSource(tab.id, e.target.value === boot.data?.saleSources[0]?.code ? undefined : e.target.value)}
                      >
                        {boot.data.saleSources.map((x) => (
                          <option key={x.code} value={x.code}>
                            {x.name}
                          </option>
                        ))}
                      </select>
                    </div>
                  )}
                </div>
              </div>
              {(boot.isError || catalog.data?.source === 'stale') && (
                <div role="alert" className="pos-gift-approval-banner is-warning">
                  {boot.isError
                    ? catalog.data
                      ? `Không kết nối được máy chủ — đang dùng danh mục lưu trên máy (lưu lúc ${new Date(catalog.data.savedAt).toLocaleString('vi-VN')})`
                      : 'Không kết nối được máy chủ — máy chưa có danh mục, cần có mạng ở lần mở đầu tiên'
                    : `Không tải được danh mục mới — đang bán theo bản lưu lúc ${new Date(catalog.data!.savedAt).toLocaleString('vi-VN')}`}
                </div>
              )}
            </div>
          </section>

          {/* Trang con mở thành tab trên màn bán (H1): khung nội dung tab — chỉ hiện khi đang xem một tab khác Bán hàng. */}
          {hasLegacyHeader && <PageTabHost />}

          <main className="pos-compact-panel pos-compact-panel--table">
            {ready ? (
              <>
                <LegacyInvoiceTabs focus={focus} onToggleFocus={() => setFocus((f) => !f)} />
                {tab.exchange && (
                  <div className="pos-exchange-banner" data-testid="exchange-banner">
                    <span className="pos-exchange-banner__tag">Đổi trả</span>
                    <span>
                      Đang <strong>đổi hàng</strong> cho phiếu <strong>{tab.exchange.orderCode}</strong> · trừ <strong>{formatVnd(credit)}</strong>
                    </span>
                    <button type="button" className="pos-exchange-banner__drop" title="Bỏ phần hoàn, quay lại bán hàng bình thường" onClick={() => useCart.getState().cancelExchange(tab.id)}>
                      Bỏ phần hoàn
                    </button>
                  </div>
                )}
                {locked && (
                  <div role="alert" className="pos-gift-approval-banner is-warning">
                    {checkout.sending ? (
                      <span>Đang gửi đơn…</span>
                    ) : (
                      <>
                        <span>
                          <strong>Chưa rõ đơn đã tạo hay chưa</strong>
                          {checkout.failure ? ` (${checkout.failure.message})` : ''}. Bấm Gửi lại: nếu đã tạo, máy chủ trả lại đúng đơn đó, không tạo trùng.
                        </span>
                        <button type="button" className="pos-gift-approval-banner__cta" onClick={() => checkout.sellAttemptInFallback(tab, priced)}>
                          Bán dự phòng
                        </button>
                        <button type="button" className="pos-gift-approval-banner__cta" onClick={() => checkout.resend(tab)}>
                          Gửi lại
                        </button>
                      </>
                    )}
                  </div>
                )}
                <LegacyCartTable priced={priced} />
              </>
            ) : (
              <div className="pos-compact-table__empty">Đang tải giỏ hàng…</div>
            )}
          </main>

          <section className="pos-compact-panel pos-compact-panel--footer">
            <div className="pos-compact-customer">
              <div className="pos-compact-customer__grid">
                <div className="pos-compact-customer__main">
                  <LegacyCustomerSearch ref={customerRef} />
                  <div className="pos-compact-customer__actions pos-compact-customer__actions--inline">
                    <button type="button" className="pos-compact-menu__btn pos-compact-customer-action w-full" onClick={() => void navigate('/orders')}>
                      Khách mua hôm nay
                    </button>
                    <button
                      type="button"
                      className="pos-compact-menu__btn pos-compact-customer-action"
                      title={c?.phone ? 'Lịch sử mua của khách đang chọn — chỉ tại shop này' : 'Mở sổ khách hàng của shop này'}
                      onClick={() => void navigate(c?.phone ? `/customers?q=${encodeURIComponent(c.phone)}` : '/customers')}
                    >
                      Lịch sử khách tại shop
                    </button>
                    <button type="button" className="pos-compact-menu__btn pos-compact-customer-action" title="Tra lịch sử mua của khách trên toàn hệ thống, gồm cả shop này" onClick={() => void navigate('/customer-lookup')}>
                      Lịch sử toàn quốc
                    </button>
                  </div>
                </div>
                <div className="pos-compact-customer__details" style={{ gap: '8px 10px' }}>
                  {(
                    [
                      ['Mã KH', c ? (c.id ? c.phone || c.id : 'Khách mới') : 'KL'],
                      ['Tên KH', c?.name ?? 'Bán cho người tiêu dùng'],
                      ['Địa chỉ', ''],
                      ['MST', c?.taxCode ?? ''],
                      ['Email', ''],
                    ] as const
                  ).map(([label, value]) => (
                    <div key={label} className="pos-compact-field" style={label === 'Email' ? { gridColumn: 'span 2' } : undefined}>
                      <label className="pos-compact-field__label">{label}</label>
                      <div className="pos-compact-field__input-wrap">
                        <input type="text" readOnly className="pos-compact-input pos-compact-input--inline-edit" value={value} />
                        {label !== 'Mã KH' && (
                          <button type="button" className="pos-compact-field__edit-btn" disabled title="Sửa thông tin khách ở màn Khách hàng (máy bán nối kế toán chưa sửa tại chỗ)">
                            Sửa
                          </button>
                        )}
                      </div>
                    </div>
                  ))}
                </div>
              </div>
            </div>
            <aside className="pos-compact-summary" aria-label="Thanh toán">
              <div className="pos-compact-field">
                <div className="pos-compact-note-head">
                  <label className="pos-compact-field__label" htmlFor="pos-legacy-note">
                    Ghi chú tổng
                  </label>
                  <button type="button" className="pos-compact-note-expand" title="Mở rộng để nhập ghi chú dài" onClick={() => setNoteOpen(true)}>
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={2} strokeLinecap="round" strokeLinejoin="round">
                      <path d="M15 3h6v6M9 21H3v-6M21 3l-7 7M3 21l7-7" />
                    </svg>
                    <span>Mở rộng</span>
                  </button>
                </div>
                <textarea id="pos-legacy-note" className="pos-compact-textarea" placeholder="Ghi chú hóa đơn..." readOnly={locked} value={tab.note} onChange={(e) => setNote(tab.id, e.target.value)} />
              </div>
              <div className={`pos-compact-summary__totals${payMini ? ' is-mini' : ''}`}>
                <div className="pos-pay-tools">
                  <button type="button" className="pos-pay-tool" onClick={() => setPayMini((m) => !m)}>
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={2} strokeLinecap="round" strokeLinejoin="round">
                      <path d={payMini ? 'M15 3h6v6M9 21H3v-6M21 3l-7 7M3 21l7-7' : 'M4 14h6v6M20 10h-6V4M14 10l7-7M3 21l7-7'} />
                    </svg>
                    <span>{payMini ? 'Mở rộng' : 'Thu gọn'}</span>
                  </button>
                </div>
                <div className="pos-compact-summary__line pos-pay-detail">
                  <span>Tiền hàng</span>
                  <strong>{formatVnd(grossTotal)}</strong>
                </div>
                <div className="pos-compact-summary__line pos-pay-detail">
                  <span>Chiết khấu</span>
                  <strong>{formatVnd(discountTotal)}</strong>
                </div>
                <div className="pos-compact-summary__line pos-compact-summary__line--grand">
                  <span>{tab.exchange || brandPaid ? 'Khách phải trả' : 'Tổng thanh toán'}</span>
                  <strong data-testid="pay-total">{formatVnd(tab.exchange || brandPaid ? payTotal : totals.total)} đ</strong>
                </div>
                {vouchersApplied.uses.length > 0 && (
                  <div className="pos-offset-strip" data-testid="voucher-lines">
                    {vouchersApplied.uses.map((u) => (
                      <div key={u.code} className="pos-offset-strip__line">
                        <span>{voucherLabel(u)}</span>
                      </div>
                    ))}
                  </div>
                )}
                {tab.exchange && (
                  <div className="pos-offset-strip">
                    <div className="pos-offset-strip__line">
                      <span>
                        Phiếu hoàn <strong>{tab.exchange.orderCode}</strong>
                      </span>
                      <strong>−{formatVnd(credit)}</strong>
                    </div>
                    <div className="pos-offset-strip__line">
                      <span>Hàng bán mới</span>
                      <strong>{formatVnd(totals.total)}</strong>
                    </div>
                    {totals.total < credit && <p className="pos-offset-strip__warning">Hàng bán mới chưa đủ bù phiếu hoàn. Chọn thêm hàng cho đủ, hoặc bấm "Bỏ phần hoàn".</p>}
                  </div>
                )}
                {totals.untaxedSkus.length > 0 && <p className="pos-offset-strip__warning">Có {totals.untaxedSkus.length} mã chưa khai thuế, chưa bán được.</p>}
                <button
                  type="button"
                  className={`pos-compact-menu__btn pos-compact-menu__btn--light${promoCount > 0 ? ' pos-compact-promo-trigger' : ''}`}
                  disabled={tab.lines.length === 0}
                  title={tab.lines.length === 0 ? 'Thêm hàng vào giỏ trước' : 'Xem khuyến mãi, quà, điểm thành viên của hoá đơn'}
                  onClick={() => {
                    promoSeen.current.set(tab.id, rowsSignature(promoRows))
                    setPromoOpen(true)
                  }}
                >
                  <span className="inline-flex items-center gap-1.5">Khuyến mãi</span>
                  {promoCount > 0 && <span className="ml-1 rounded-full bg-white/80 px-1.5 py-0.5 text-xs">{promoCount}</span>}
                </button>
                <button type="button" className="pos-compact-submit" disabled={!canPay} title={payBlocked || undefined} onClick={payByMethod}>
                  {verifying ? 'Đang kiểm tra tồn…' : 'Thanh toán'}
                </button>
                <button
                  type="button"
                  className="pos-compact-menu__btn pos-compact-menu__btn--light"
                  disabled={!canPay || !!tab.exchange}
                  title={payBlocked || (tab.exchange ? 'Đổi hàng không ghi nợ' : 'Ghi phiếu bán nợ — thu tiền của khách sau (không sinh phiếu thu)')}
                  onClick={() => void openPayment('credit')}
                >
                  Ghi (thu sau)
                </button>
              </div>
            </aside>
          </section>
        </div>
      </div>

      {/* Hộp khuyến mãi không chặn màn (như popup màn cũ): thu ngân vừa chọn quà vừa sửa giỏ, bấm ngoài không đóng hộp. */}
      <Dialog open={promoOpen} onOpenChange={setPromoOpen} modal={false}>
        <DialogContent
          className="top-24 right-4 left-auto max-h-[calc(100dvh-8rem)] translate-x-0 translate-y-0 overflow-y-auto sm:max-w-xl"
          onInteractOutside={(e) => e.preventDefault()}
        >
          <DialogHeader>
            <DialogTitle>Khuyến mãi</DialogTitle>
            <DialogDescription>Chọn quà tặng / giá khuyến mãi trước khi thanh toán</DialogDescription>
          </DialogHeader>
          <div className="space-y-3">
            <LoyaltyPanel tab={tab} loyalty={loyalty} />
            <VoucherPanel tab={tab} applied={vouchersApplied} />
            <PromotionPanel tab={tab} outcome={promos.outcome} loading={promos.loading} coreApplied={promos.coreApplied} onOpenTable={openPromoTable} />
          </div>
        </DialogContent>
      </Dialog>
      <PromotionDialog
        open={promoTableOpen}
        onOpenChange={setPromoTableOpen}
        tab={tab}
        promos={promos}
        products={catalog.data?.items}
        onOpenExtras={() => {
          setPromoTableOpen(false)
          setPromoOpen(true)
        }}
        onProceed={() => {
          promoSeen.current.set(tab.id, rowsSignature(promoNow.current.rows))
          void openPayment(promoNext.current)
        }}
      />
      <Dialog open={noteOpen} onOpenChange={setNoteOpen}>
        <DialogContent className="sm:max-w-2xl">
          <DialogHeader>
            <DialogTitle>Ghi chú tổng</DialogTitle>
            <DialogDescription>Ghi chú của hoá đơn, in trên bill và gửi kèm đơn</DialogDescription>
          </DialogHeader>
          <textarea className="pos-compact-textarea" style={{ minHeight: '40vh' }} aria-label="Ghi chú tổng (mở rộng)" autoFocus readOnly={locked} value={tab.note} onChange={(e) => setNote(tab.id, e.target.value)} />
        </DialogContent>
      </Dialog>
      <VerifyDialog
        changes={issues.changes}
        blockers={issues.blockers}
        onClose={() => setIssues({ changes: [], blockers: [] })}
        onRemoveBlocked={removeBlocked}
      />
      <CashDialog
        open={payOpen === 'cash'}
        onOpenChange={(o) => setPayOpen(o ? 'cash' : null)}
        total={payTotal}
        onSwitchToSplit={() => setPayOpen('split')}
        onConfirm={(cashGiven) => {
          setPayOpen(null)
          checkout.pay(tab, { mode: 'cash', cashGiven }, priced, usedVoucherCodes)
        }}
      />
      <SplitDialog
        open={payOpen === 'split'}
        onOpenChange={(o) => setPayOpen(o ? 'split' : null)}
        total={payTotal}
        methods={splitMethods}
        onConfirm={(parts) => {
          setPayOpen(null)
          checkout.pay(tab, { mode: 'split', parts }, priced, usedVoucherCodes)
        }}
      />
      {afterPayEinvoice && !einvoiceOrder ? (
        <EinvoiceDialog
          order={afterPayEinvoice}
          onPrint={printBill}
          onClose={() => setEinvoiceHandled(afterPayEinvoice.id)}
          onBuyerError={(order, message) => setEinvoiceOrder({ order, message })}
        />
      ) : (
        <EinvoiceDialog
          order={einvoiceOrder?.order ?? null}
          {...(einvoiceOrder?.message ? { message: einvoiceOrder.message } : {})}
          onClose={() => setEinvoiceOrder(null)}
          onBuyerError={(order, message) => setEinvoiceOrder({ order, message })}
        />
      )}
      <QrDialog
        order={checkout.qrPending?.order ?? null}
        onPaid={checkout.qrPaid}
        onCancelled={(o) => {
          checkout.closeQr()
          toast.message(`Đã huỷ đơn ${o.code}`)
        }}
        onClose={() => {
          const code = checkout.qrPending?.order.code
          checkout.closeQr()
          toast.message(`Đơn ${code} vẫn chờ chuyển khoản. Mở lại ở màn Đơn hàng.`)
        }}
      />
      <ResultDialog
        result={afterPayEinvoice ? null : checkout.result}
        receipt={receipt}
        zReceipt={zReceipt}
        onPrint={printBill}
        onEinvoice={() => {
          const o = checkout.result?.order
          checkout.clearResult()
          if (o) setEinvoiceOrder({ order: o })
        }}
        onClose={() => {
          checkout.clearResult()
          searchRef.current?.focus()
        }}
      />
    </div>
  )
}
