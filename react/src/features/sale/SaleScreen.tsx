import { useEffect, useEffectEvent, useMemo, useRef, useState } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { toast } from 'sonner'
import { api } from '@/api/client'
import { hasEinvoice } from '@/api/einvoice'
import { useReceiptStore } from '@/features/receipt/receiptStore'
import { useBootstrap, useFeatures } from '@/api/hooks'
import type { Order, Product, StockLevel } from '@/api/types'
import { BOOT } from '@/app/boot'
import { ORDERS_ARE_FAKE } from '@/app/env'
import { buildReceipt, buildZReceipt } from '@/core/receipt'
import { activeTab, isLocked, shipCollectAmount, toCartProduct } from '@/features/cart/cartLogic'
import { hydrateCart, useActiveTab, useCart } from '@/features/cart/store'
import { addBlockReason } from '@/features/cart/stockGuard'
import { useCatalog } from '@/features/catalog/useCatalog'
import { checkPromoQuota, type PromoQuota } from '@/features/checkout/promoQuota'
import { useCheckout } from '@/features/checkout/useCheckout'
import { useQrUnavailable, usesQrGateway } from '@/features/checkout/useQrReady'
import { verifyCart, type CartIssue } from '@/features/checkout/verifyCart'
import { afterPayEinvoiceOrder } from '@/features/einvoice/autoOpen'
import { useTabLoyalty } from '@/features/loyalty/useTabLoyalty'
import { addRewardGifts } from '@/features/promotions/pricing'
import { PromotionDialog } from '@/features/promotions/PromotionDialog'
import { needsPromoReview, rowsSignature } from '@/features/promotions/promoTable'
import { usePromoTableRows } from '@/features/promotions/usePromoTableRows'
import { useTabPromotions } from '@/features/promotions/usePromotions'
import { printReceipt } from '@/features/receipt/printReceipt'
import { useBillQr } from '@/features/receipt/useBillQr'
import { useAutoPrint } from '@/features/checkout/autoPrint'
import { PAY_METHOD_REQUIRED, chosenPayOption, isPayKey, payModeOf, payOptionForKey, type PayKey, type PayMode } from './payMethod'
import { applyShopVouchers, voucherCodes } from '@/features/voucher/shopVoucher'
import { LegacyCartTable } from './legacy/LegacyCartTable'
import { LegacyPageTabs } from './legacy/LegacyHeader'
import { headerData, withoutTaxMenu } from './header/headerData'
import { PosHeader } from './header/PosHeader'
import { ShiftDialog } from '@/features/shift/ShiftDialog'
import { LegacyInvoiceTabs } from './legacy/LegacyInvoiceTabs'
import { DipLeHieuUng } from './DipLeHieuUng'
import { mauHieuUng, useHieuUng } from './hieuUng'
import { PageTabHost } from './legacy/PageTabHost'
import { ExchangeBanner, PendingOrderBanner } from './parts/SaleBanners'
import { SaleFooterCompact } from './parts/SaleFooterCompact'
import { CheckoutDialogs, NoteDialog, PromoQuickDialog } from './parts/SaleDialogs'
import { ClockSkewWarning, ConnectionWarning, SaleToolbar } from './parts/SaleToolbar'
// [2026-11-30 09:55 AM Võ Hoàng] NT-BH-073: đơn giao trả trước — nút Giao hàng, phí ship cộng vào tổng phải trả (đóng góp)
import { localBusinessDate, missingReason } from '@/features/checkout/checkout'
import { useCodePoolKeeper } from '@/features/fallback/codePool'
import { khachThieuCtkm, khachThieuMessage } from '@/features/promotions/khachBatBuoc'
import { useFallback } from '@/features/fallback/store'

// Màn bán hàng — GIAO DIỆN GIỐNG MÀN POS CŨ (15/11/2026, tgs_pos templates/front/pos-layout-tailwind.php, bố cục "compact"):
//   đầu  = logo · tên shop · menu chức năng · thẻ nhân viên (vỏ WP dựng bằng partial cũ) + thanh tab "Bán hàng | Quản lý giao dịch
//          thanh toán" + hàng Lý do xuất · Tìm sản phẩm · Số phiếu xuất · Ngày xuất · Ca làm việc · Hình thức TT · Nguồn bán;
//   giữa = tab hoá đơn (Toàn cảnh, Thêm quà ghi log kế toán, Xóa giỏ) + bảng 13 cột + dòng Tổng hợp;
//   chân = khách hàng (3 nút tra cứu, Mã KH / Tên KH / Địa chỉ / MST / Email) + ghi chú tổng + khung thanh toán (Khuyến mãi,
//          Thanh toán). CSS là CSS của màn cũ (src/assets/css/pos-*.css), giao diện shop (Mèo Thần Tài…) theo vỏ WP.
// Logic giữ nguyên màn mới (nối module pos của kế toán): kiểm giỏ, khuyến mại Core, điểm, đổi hàng, QR, bán dự phòng.
// Phím: F2 về ô tìm hàng, F4 tìm khách; F7 tiền mặt, F8 chuyển khoản / QR, F9 nhiều hình thức (theo thứ tự ô Hình thức TT).
// Phần giao diện tách ở parts/ (hàng ô đầu màn, dải báo, khối khách, khung thanh toán, hộp thoại) — chỉ nhận dữ liệu và trả sự kiện;
// trạng thái và logic bán (kiểm giỏ, khuyến mãi, thanh toán) nằm hết ở đây. Nút / ô / bảng dùng khối dựng chung shared/ui/pos.

// [2026-11-30 09:50 AM Võ Hoàng] NGHIEM-THU — NT-BH-072: bỏ hình thức "Ghi (thu sau)" (credit) — POS không có nợ, không giữ tiền dư, thu đủ
// tiền mỗi đơn (chốt 29/11); máy chủ vẫn chặn credit (POS_NOT_SUPPORTED_YET). Công nợ khách xử lý ở kế toán (CN01 / BT03) (đóng góp)

export default function SaleScreen() {
  const boot = useBootstrap()
  // [2026-12-01 02:05 PM Võ Hoàng] NT-BH-077 (L4): giữ sẵn dải số phiếu thật khi có mạng + ca đang mở (bill dự phòng in số thật).
  const fallbackOn = useFallback((s) => s.active)
  const features = useFeatures()
  useCodePoolKeeper(boot.data?.branch.code, !!boot.data?.openShift, !fallbackOn && !boot.isError, localBusinessDate())
  const searchRef = useRef<HTMLInputElement>(null)
  const customerRef = useRef<HTMLInputElement>(null)
  const ready = useCart((s) => s.ready)
  const addProduct = useCart((s) => s.addProduct)
  const setSaleSource = useCart((s) => s.setSaleSource)
  const setNote = useCart((s) => s.setNote)
  const setShip = useCart((s) => s.setShip)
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
  // Khung màn cũ: Toàn cảnh, hộp Khuyến mãi, ghi chú mở rộng, hình thức TT của nút Thanh toán.
  // Ớt Chuông 09/12 đợt 2 mục 6: bỏ chế độ Toàn cảnh
  const focus = false
  // [2026-12-04 Võ Hoàng] Hiệu ứng động của giao diện theo dịp: lớp nền sau panel, bật / tắt ở thanh tab hoá đơn (đóng góp)
  const [hieuUngHtml] = useState(mauHieuUng)
  const hieuUngBat = useHieuUng((s) => s.bat)
  const coLopDong = hieuUngHtml !== null && hieuUngBat
  const [promoOpen, setPromoOpen] = useState(false)
  const [noteOpen, setNoteOpen] = useState(false)
  // [2026-12-11 Võ Hoàng] Hình thức TT theo từng hoá đơn (tab.payMethod), mặc định trống. Bấm Thanh toán khi chưa chọn → ô nháy đỏ,
  // con trỏ vào ô, báo "Chọn hình thức thanh toán"; chọn rồi thì hết đỏ. (đóng góp)
  const setTabPayMethod = useCart((s) => s.setPayMethod)
  const [payFlag, setPayFlag] = useState<{ tabId: string; n: number } | null>(null)
  const payMethodRef = useRef<HTMLSelectElement>(null)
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
  const promoNow = useRef({ rows: promoRows, loading: promos.loading, coreApplied: promos.coreApplied })
  useEffect(() => {
    promoNow.current = { rows: promoRows, loading: promos.loading, coreApplied: promos.coreApplied }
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
  // NT-BH-073: đơn giao — phí ship (dòng dịch vụ trên đơn) cộng vào số khách phải trả.
  // [2026-12-11 06:30 PM Võ Hoàng] NGHIEM-THU — NT-BH-111: tiền ship thu hộ (khách trả) cộng vào số phải thu — tiền thối, chia tiền tính trên
  // tổng đơn + ship; ship không vào tổng đơn / hoá đơn / khuyến mại / điểm (đóng góp)
  const ship = shipCollectAmount(tab, features.shipCollect)
  const payTotal = Math.max(0, totals.total - credit - brandPaid) + ship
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
    // Đọc giỏ ngay trong store, không lấy theo lần vẽ gần nhất: quét mã rồi bấm F7 liền thì React có thể
    // chưa kịp vẽ lại, giỏ "cũ" còn trống → báo nhầm "Giỏ hàng trống" (bắt được khi chạy e2e 30/10).
    const current = activeTab(useCart.getState())
    if (isLocked(current) || checkout.sending || verifying) return
    // Khung khuyến mãi nhanh đang mở = thu ngân đang xem khuyến mãi: coi như đã xem.
    if (promoOpen) promoSeen.current.set(tab.id, rowsSignature(promoRows))
    setPromoOpen(false)
    const reason = checkout.check(current)
    if (reason) return toast.error(reason)
    // [2026-12-04 01:35 PM Võ Hoàng] NT-BH-087: dòng giảm tay / quà ngoài CTKM / hạ quà chương trình thiếu lý do → không cho thanh toán (đóng góp).
    const why = missingReason(current, priced)
    if (why) return toast.error(why)
    // Không tạo đơn chờ chuyển khoản khi cổng QR chưa dùng được (đơn sẽ treo).
    if (mode === 'qr' && qrOff) return toast.error(`${qrOff} Chọn hình thức khác hoặc vào "Cấu hình QR và bill bán hàng".`)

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
    // [2026-12-18 Võ Hoàng] NT-BH-133: chương trình đang áp bắt buộc thông tin khách mà khách thiếu / Khách lẻ → không mở thanh toán, đưa con trỏ về ô khách (đóng góp).
    const thieuKhach = khachThieuCtkm(activeTab(useCart.getState()).customer, promoNow.current.coreApplied)
    if (thieuKhach.length) {
      customerRef.current?.focus()
      return toast.error(khachThieuMessage(thieuKhach))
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
      // NT-BH-111: QR chờ tiền không thu được ship (ship phải thu ngay) — dùng tiền mặt / Đa hình thức.
      if (shipCollectAmount(activeTab(useCart.getState()), features.shipCollect) > 0) return toast.error('Có tiền ship khách trả: thu bằng Tiền mặt hoặc Đa hình thức (QR chờ tiền không thu được ship).')
      return checkout.pay(activeTab(useCart.getState()), { mode: 'qr' }, priced, usedVoucherCodes)
    }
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
  const onPayKey = useEffectEvent((key: PayKey) => {
    // F7 / F8 / F9 = chọn thẳng hình thức (ô Hình thức TT đổi theo) rồi thanh toán; hình thức đó không dùng được → nhắc chọn.
    const o = payOptionForKey(payOptions, key)
    if (!o) return requirePayMethod()
    setTabPayMethod(activeTab(useCart.getState()).id, o.value)
    setPayFlag(null)
    void openPayment(payModeOf(o.kind))
  })
  useEffect(() => {
    const onKey = (e: globalThis.KeyboardEvent) => {
      if (e.key === 'F2') {
        e.preventDefault()
        searchRef.current?.focus()
      } else if (e.key === 'F4') {
        e.preventDefault()
        customerRef.current?.focus()
      } else if (isPayKey(e.key)) {
        e.preventDefault()
        onPayKey(e.key)
      }
    }
    window.addEventListener('keydown', onKey)
    return () => window.removeEventListener('keydown', onKey)
  }, [])

  // Chia tiền dùng mọi hình thức của chi nhánh trừ ghi nợ (máy bán không bán nợ). Có phần QR thì đơn chờ
  // chuyển khoản, hộp QR mở cho phần đó (như POS cũ).
  const splitMethods = useMemo(
    () => (boot.data?.paymentMethods ?? []).filter((m) => m.kind !== 'credit' && m.kind !== 'offset' && !(qrOff && m.kind === 'qr')),
    [boot.data, qrOff],
  )
  // Ô "Hình thức TT": nút Thanh toán đi theo ô này.
  // [2026-12-09 Võ Hoàng] Ớt Chuông (chốt 09/12 mục 4): chỉ 3 lựa chọn — Tiền mặt · Chuyển khoản (hình thức chuyển khoản của chi nhánh,
  // không có thì QR) · Đa hình thức. Chuyển khoản vẫn bấm "Xác nhận đã nhận tiền" như nay (đóng góp)
  const payOptions = useMemo(() => {
    const methods = boot.data?.paymentMethods ?? []
    const cash = methods.find((m) => m.kind === 'cash')
    const transfer = methods.find((m) => m.kind === 'transfer') ?? methods.find((m) => m.kind === 'qr')
    return [
      ...(cash ? [{ value: cash.code, label: 'Tiền mặt', kind: cash.kind, off: false }] : []),
      ...(transfer ? [{ value: transfer.code, label: 'Chuyển khoản', kind: transfer.kind, off: !!qrOff && usesQrGateway(transfer.kind) }] : []),
      { value: '__split', label: 'Đa hình thức', kind: 'split', off: false },
    ]
  }, [boot.data, qrOff])
  // [2026-12-11 Võ Hoàng] Không mặc định Tiền mặt nữa: hình thức bị khoá (cổng QR vừa báo chưa dùng được) cũng về trống, không tự chọn. (đóng góp)
  const chosen = chosenPayOption(payOptions, tab.payMethod)
  const chosenPay = chosen?.value ?? ''
  const payMissing = payFlag?.tabId === tab.id && !chosen
  function requirePayMethod() {
    setPayFlag((f) => ({ tabId: activeTab(useCart.getState()).id, n: (f?.n ?? 0) + 1 }))
    toast.error(PAY_METHOD_REQUIRED, { id: 'pay-method-required' })
  }
  // Ô vừa dựng lại (để nháy lại) → đưa con trỏ vào sau khi vẽ.
  useEffect(() => {
    if (payFlag) payMethodRef.current?.focus()
  }, [payFlag])
  const payByMethod = () => (chosen ? void openPayment(payModeOf(chosen.kind)) : requirePayMethod())

  // NT-BH-113: tên shop + SĐT (màn Cài đặt máy bán), logo + website (BH17); bill không in QR hoá đơn.
  const receiptShop = useReceiptStore()
  // [2026-12-24 04:40 PM Võ Hoàng] NGHIEM-THU — NT-BH-137: đơn ship ghi nợ — bill in QR chuyển khoản số còn nợ của đơn; tự in chờ có kết quả QR (đóng góp)
  const billQr = useBillQr(checkout.result?.order, ORDERS_ARE_FAKE)
  const receiptCtx = boot.data && receiptShop && {
    store: receiptShop,
    cashier: boot.data.user.name,
    test: ORDERS_ARE_FAKE,
    methodName: (code: string) => boot.data?.paymentMethods.find((m) => m.code === code)?.name ?? code,
    billQr: billQr.qr,
  }
  const receipt = checkout.result && receiptCtx ? buildReceipt(checkout.result.order, receiptCtx) : null
  // Bill Z in liền sau bill chính, cùng một lượt in (POS cũ).
  const zReceipt = checkout.result && receiptCtx ? buildZReceipt(checkout.result.order, receiptCtx) : null
  const printBill = () => (receipt ? printReceipt(zReceipt ? [receipt, zReceipt] : receipt) : null)
  // NT-BH-034 (như POS cũ openPaidReceiptWithViettelReview): shop có plugin Viettel → thanh toán xong tự mở màn "Khách xuất hoá đơn".
  // [2026-12-11 06:30 PM Võ Hoàng] NGHIEM-THU — NT-BH-110: công tắc "kế toán phát hành hoá đơn" bật → không mở màn phát hành sau thanh toán (đóng góp)
  const afterPayEinvoice = afterPayEinvoiceOrder(checkout.result?.order, hasEinvoice(), einvoiceHandled) // NT-BH-129: cả đơn chờ kế toán phát hành
  // [2026-12-11 Võ Hoàng] Ớt Chuông — bán nhanh: tới màn kết quả (không còn bước hoá đơn) thì tự in bill; in xong tự đóng, về đơn mới.
  // In lỗi / quá giờ → màn kết quả ở lại để bấm In bill. (đóng góp)
  const autoPrint = useAutoPrint({
    orderId: checkout.result?.order.id,
    ready: !!checkout.result && !afterPayEinvoice && !!receipt && billQr.settled,
    print: printBill,
    onDone: () => {
      checkout.clearResult()
      searchRef.current?.focus()
    },
  })

  // Khung tiền như màn cũ: Tiền hàng = giá gồm thuế × SL (trước giảm), Chiết khấu = khuyến mại + chiết khấu tay, Tổng = phải trả.
  const grossTotal = Math.round(tab.lines.reduce((s, l) => s + l.unitPrice * l.qty, 0))
  const discountTotal = Math.max(0, grossTotal - totals.total)
  const promoCount = (promos.coreApplied?.length ?? 0) || (promos.outcome?.rows.length ?? 0)
  const canPay = ready && !locked && tab.lines.length > 0 && !verifying
  const payBlocked = !ready ? 'Đang tải giỏ hàng' : locked ? 'Hoá đơn đang chờ máy chủ xác nhận' : tab.lines.length === 0 ? 'Giỏ hàng trống' : verifying ? 'Đang kiểm tra tồn…' : ''
  // [2026-12-11 Võ Hoàng] NGHIEM-THU — NT-BH-118: kế toán phát hành hoá đơn → menu không có "Kiểm tra gửi thuế" (đóng góp)
  const rawHeader = headerData()
  const header = rawHeader && features.invoiceHold ? withoutTaxMenu(rawHeader) : rawHeader
  const hasLegacyHeader = header !== null

  // Chọn hàng ở ô tìm (bấm dòng gợi ý / quét mã): hoá đơn đang chờ máy chủ thì không thêm; vượt tồn thì báo, không thêm.
  function addFromSearch(p: Product) {
    if (locked) return toast.warning('Hoá đơn đang chờ máy chủ xác nhận, chưa thêm hàng được. Mở hoá đơn khác (+).')
    const product = toCartProduct(p)
    const blocked = addBlockReason(useCart.getState(), product, cachedAvailable(p.sku))
    if (blocked) toast.error(blocked)
    else addProduct(product)
  }

  return (
    <div id="pos-tailwind-app" className="hide-print flex h-full antialiased text-blue-gray-800">
      <div className={`pos-compact-shell flex-1 min-w-0 h-full${BOOT?.shellClass ? ` ${BOOT.shellClass}` : ''}${focus ? ' is-focus-mode' : ''}${coLopDong ? ' has-hieu-ung' : ''}`}>
        {coLopDong && <DipLeHieuUng html={hieuUngHtml} />}
        <div className="pos-compact-shell__grid">
          <section className="pos-compact-panel pos-compact-panel--header">
            {header ? (
              <>
                <PosHeader data={header} shiftOpen={boot.data ? !!boot.data.openShift : undefined} />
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
              <SaleToolbar
                boot={boot.data}
                bootError={boot.isError}
                locked={locked}
                searchRef={searchRef}
                onSelectProduct={addFromSearch}
                onProductNotFound={(code) => toast.error(`Không tìm thấy mã ${code}`)}
                now={now}
                payOptions={payOptions}
                payMethod={chosenPay}
                onPayMethodChange={(v) => {
                  setTabPayMethod(tab.id, v || undefined)
                  if (v) setPayFlag(null)
                }}
                payMethodRef={payMethodRef}
                payMissing={payMissing ? payFlag!.n : 0}
                qrOff={qrOff}
                saleSource={tab.saleSource}
                onSaleSourceChange={(code) => setSaleSource(tab.id, code)}
              />
              <ConnectionWarning bootError={boot.isError} catalog={catalog.data} />
              <ClockSkewWarning />
            </div>
          </section>

          {/* Trang con mở thành tab trên màn bán (H1): khung nội dung tab — chỉ hiện khi đang xem một tab khác Bán hàng. */}
          {hasLegacyHeader && <PageTabHost />}

          <main className="pos-compact-panel pos-compact-panel--table">
            {ready ? (
              <>
                <LegacyInvoiceTabs />
                {tab.exchange && <ExchangeBanner orderCode={tab.exchange.orderCode} credit={credit} onDrop={() => useCart.getState().cancelExchange(tab.id)} />}
                {locked && (
                  <PendingOrderBanner
                    sending={checkout.sending}
                    failureNote={checkout.failure ? ` (${checkout.failure.message})` : ''}
                    onFallbackSell={() => checkout.sellAttemptInFallback(tab, priced)}
                    onResend={() => checkout.resend(tab)}
                  />
                )}
                {/* NT-BH-077 (L3): khuyến mại theo kết quả lưu lúc mất mạng / không tính được — báo rõ trên giỏ. */}
                {promos.offlineNote && (
                  <p role="status" className="pos-cart-tax-missing" data-testid="offline-promo-note">
                    {promos.offlineNote}
                  </p>
                )}
                {/* [2026-12-04 02:51 PM Võ Hoàng] NT-BH-088 (D6): chương trình hết hạn mức số lượng — còn tặng / còn giảm bao nhiêu (đóng góp). */}
                {promos.limitNote && (
                  <p role="status" className="pos-cart-tax-missing" data-testid="promo-limit-note">
                    {promos.limitNote}
                  </p>
                )}
                <LegacyCartTable priced={priced} />
              </>
            ) : (
              <div className="pos-compact-table__empty">Đang tải giỏ hàng…</div>
            )}
          </main>

          <section className="pos-compact-panel pos-compact-panel--footer pos-oc-footer">
            <SaleFooterCompact
              customerRef={customerRef}
              customer={tab.customer}
              points={
                loyalty.account
                  ? { tierName: loyalty.account.tierName, available: loyalty.account.available, earn: loyalty.earn?.totalPoints ?? 0, label: loyalty.program?.settings.pointLabel ?? 'điểm' }
                  : null
              }

              note={tab.note}
              locked={locked}
              onNoteChange={(note) => setNote(tab.id, note)}
              onExpandNote={() => setNoteOpen(true)}
              grossTotal={grossTotal}
              discountTotal={discountTotal}
              customerPays={!!(tab.exchange || brandPaid || ship)}
              payAmount={tab.exchange || brandPaid || ship ? payTotal : totals.total}
              ship={
                features.shipCollect
                  ? { value: tab.ship, disabled: locked || !!tab.exchange, onChange: (v) => setShip(tab.id, v) }
                  : null
              }
              // NT-BH-118: kế toán phát hành hoá đơn → nút "Hoá đơn" ghi thông tin nháp, gửi kèm đơn
              voucherUses={vouchersApplied.uses}
              exchange={tab.exchange && { orderCode: tab.exchange.orderCode, credit }}
              saleTotal={totals.total}
              untaxedCount={totals.untaxedSkus.length}
              promoCount={promoCount}
              hasLines={tab.lines.length > 0}
              canPay={canPay}
              payBlocked={payBlocked}
              verifying={verifying}
              onOpenPromo={() => {
                promoSeen.current.set(tab.id, rowsSignature(promoRows))
                setPromoOpen(true)
              }}
              onPay={payByMethod}
            />
          </section>
        </div>
      </div>

      <PromoQuickDialog open={promoOpen} onOpenChange={setPromoOpen} tab={tab} loyalty={loyalty} vouchers={vouchersApplied} promos={promos} onOpenTable={openPromoTable} />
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
      <NoteDialog open={noteOpen} onOpenChange={setNoteOpen} note={tab.note} locked={locked} onNoteChange={(note) => setNote(tab.id, note)} />
      <CheckoutDialogs
        checkout={checkout}
        issues={issues}
        onCloseIssues={() => setIssues({ changes: [], blockers: [] })}
        onRemoveBlocked={removeBlocked}
        payOpen={payOpen}
        onPayOpenChange={setPayOpen}
        payTotal={payTotal}
        splitMethods={splitMethods}
        debtAllowed={features.sellOnCredit && !fallbackOn}
        payCustomer={tab.customer}
        onPayCash={(cashGiven, debt) => {
          setPayOpen(null)
          // NT-BH-108: khách lẻ ghi nợ → gắn tên + SĐT vừa nhập vào hoá đơn (máy chủ tạo / tìm khách theo SĐT).
          const payTab = debt?.customer ? { ...tab, customer: { ...debt.customer } } : tab
          if (debt?.customer) useCart.getState().setCustomer(debt.customer)
          checkout.pay(payTab, { mode: 'cash', cashGiven, ...(debt ? { debt: debt.amount } : {}) }, priced, usedVoucherCodes)
        }}
        onPaySplit={(parts) => {
          setPayOpen(null)
          checkout.pay(tab, { mode: 'split', parts }, priced, usedVoucherCodes)
        }}
        afterPayEinvoice={afterPayEinvoice}
        einvoiceOrder={einvoiceOrder}
        onEinvoiceOrderChange={setEinvoiceOrder}
        onEinvoiceHandled={setEinvoiceHandled}
        receipt={receipt}
        zReceipt={zReceipt}
        onPrint={autoPrint.print}
        printStatus={autoPrint.status}
        onResultClosed={() => searchRef.current?.focus()}
      />
      {/* [2026-12-23 10:58 PM Võ Hoàng] NGHIEM-THU — chốt 23/12 mục 6: hộp Mở ca / Chốt ca (nút dưới thẻ nhân viên, ô Chưa mở ca, nhắc lúc vào POS) (đóng góp) */}
      <ShiftDialog />
    </div>
  )
}
