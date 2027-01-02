import { useState } from 'react'
import { useSubmitGuard } from '@/shared/ui/useSubmitGuard'
import { useQueryClient } from '@tanstack/react-query'
import { toast } from 'sonner'
import { debtorReady, uuidv7 } from '@tgs/pos-core'
import { bootstrapKey, useBootstrap } from '@/application/useBootstrap'
import { ApiError, LOCAL_SOURCE, LOCAL_VOUCHER, api } from '@/api/client'
import { submitOrder, type SubmitOrderResult } from '@/api/orders'
import type { Bootstrap, CatalogSnapshot, CreateOrderResult, Order, OrderDraft, PaymentDraft, ReturnOrder } from '@/api/types'
import { shipCollectAmount, tabTotals, type InvoiceTab } from '@/features/cart/cartLogic'
import { flushCart, useCart } from '@/features/cart/store'
import { posBranchScope } from '@/infrastructure/posBranchScope'
import { markCatalogOutdated } from '@/features/catalog/useCatalog'
import type { PricedTab } from '@/features/promotions/pricing'
import { isPromoLimitError } from '@/features/promotions/promoLimits'
import { buildLocalOrder } from '@/features/fallback/localOrder'
import { canMirrorFallback, currentFallbackScope, saveToWp, useFallback } from '@/application/fallbackStore'
import { POOL_WARN, useCodePool } from '@/features/fallback/codePool'
import { LOCAL_OFFLINE_NO_CODE, browserOffline, localOfflineCode, localOfflinePayBlock } from '@/features/fallback/offlineLocal'
import { offlineExpiredMessage, useOfflineBoot } from '@/application/offlineBoot'
import { buildDraft, classifyFailure, localBusinessDate, localPayBlock, localRuleBlock, precheck, usesVoucherOrPoints, type CheckoutFailure } from './checkout'

// Điều phối chốt đơn trên màn bán hàng:
//   pay()    : lần bấm mới → key mới, lưu key + đơn vào tab (khoá tab) rồi gửi.
//   resend() : gửi lại ĐÚNG key + đơn đã lưu (sau lỗi chưa rõ kết quả, hoặc mở lại trình duyệt giữa chừng).
// Thành công: làm trống tab (id đơn mới), trừ số phiếu đã dùng, bù số mới, tải lại tồn.

export function useCheckout(nameOf: (sku: string) => string) {
  const queryClient = useQueryClient()
  const boot = useBootstrap()
  const scope = bootstrapKey()
  const { startCheckout, endCheckoutAttempt, resetTab } = useCart()
  const { busy: sending, run: runCheckout, isPending } = useSubmitGuard()
  const [failure, setFailure] = useState<CheckoutFailure | null>(null)
  const [result, setResult] = useState<SubmitOrderResult | null>(null)
  /** Đơn vừa tạo đang chờ chuyển khoản QR (hộp QR mở); tiền về thì thành `result`. */
  const [qrPending, setQrPending] = useState<SubmitOrderResult | null>(null)

  function check(tab: InvoiceTab, priced?: PricedTab): string | null {
    // Đọc thẳng cache, không theo lần vẽ gần nhất: bootstrap vừa tải lại (mở / chốt ca) thì dùng ngay bản mới.
    const data = queryClient.getQueryData<Bootstrap>(scope) ?? boot.data
    // [2026-12-26 Võ Hoàng] G9a — shop `local` mất mạng quá LOCAL_OFFLINE_DAYS ngày: báo rõ, không bán bằng dữ liệu quá cũ (đóng góp)
    const expired = LOCAL_SOURCE ? useOfflineBoot.getState().expired : null
    if (expired) return offlineExpiredMessage(expired)
    if (!data) return 'Chưa tải xong thông tin ca bán.'
    if (!data.openShift) return 'Chưa mở ca bán hàng.'
    return precheck(tab, { minTotal: data.minTotal }, priced)
  }

  async function send(tabId: string, key: string, draft: OrderDraft) {
    setFailure(null)
    // Key + đơn phải nằm trong IndexedDB TRƯỚC khi request rời máy: tắt trình duyệt lúc đang gửi thì lần mở sau
    // vẫn có đúng key để hỏi lại server, không sinh đơn thứ hai.
    try {
      await flushCart()
      if (draft.branchCode && posBranchScope(draft.branchCode) !== currentFallbackScope()) {
        toast.error('Đơn đang chờ thuộc chi nhánh khác. Hãy mở đúng chi nhánh để gửi lại.')
        return
      }
      // Đổi hàng (#22): phiếu hoàn + đơn mới cùng một lần gửi; server ghi cả hai hoặc không ghi gì.
      const exchange = useCart.getState().tabs.find((t) => t.id === tabId)?.exchange
      const res: SubmitOrderResult = exchange
        ? await api
            .post<{ return: ReturnOrder; order: CreateOrderResult }>('/pos/exchanges', { id: exchange.returnDraft.id, return: exchange.returnDraft, order: draft }, { idempotencyKey: key })
            .then((r) => {
              toast.success(`Đổi hàng: phiếu hoàn ${r.data.return.code}, trừ ${r.data.return.refundTotal.toLocaleString('vi-VN')}đ`)
              for (const k of [['returns'], ['dashboard'], ['shift']]) void queryClient.invalidateQueries({ queryKey: k })
              return { ...r.data.order, replayed: r.replayed, attempts: 1 }
            })
        : await submitOrder(draft, key, {
            onRetry: (attempt) => toast.message(`Mạng chập chờn, đang gửi lại lần ${attempt + 1}…`),
          })
      useFallback.getState().noteSuccess()
      // NT-BH-077 (L4): số đầu dải đã dùng (máy chủ nhận đúng số máy gửi) → bỏ khỏi dải giữ sẵn.
      void useCodePool.getState().consume(res.order.code)
      resetTab(tabId)
      queryClient.setQueryData<Bootstrap>(scope, (b) =>
        b && { ...b, reservedCodes: { sale: [...b.reservedCodes.sale.filter((c) => c !== res.order.code), ...res.nextReservedCodes] } },
      )
      // [2026-12-10 Võ Hoàng] NT-BH-109: đơn ra từ đơn online → đơn chờ đã đóng, tải lại số ở tab Đơn online.
      void queryClient.invalidateQueries({ queryKey: ['online'] })
      void queryClient.invalidateQueries({ queryKey: ['stock'] })
      // [2026-12-04 02:51 PM Võ Hoàng] NT-BH-088: đơn vừa bán dùng hạn mức số lượng quà / hàng được giảm → tải lại phần còn lại (đóng góp).
      void queryClient.invalidateQueries({ queryKey: ['promo-limits'] })
      // Điểm của khách vừa đổi (tích / đổi điểm) → tải lại.
      void queryClient.invalidateQueries({ queryKey: ['loyalty', 'customer'] })
      // Đơn có mã giảm giá: lượt đã dùng của chương trình đổi → tải lại để quầy này cũng thấy mã hết lượt.
      if (res.order.promotions.some((x) => x.viaCoupon)) void queryClient.invalidateQueries({ queryKey: ['promotions'] })
      if (res.order.status === 'awaiting_payment' && res.order.qr) setQrPending(res)
      else setResult(res)
    } catch (err) {
      const f = classifyFailure(err, nameOf)
      // [2026-12-26 Võ Hoàng] G9a — shop `local`: website không trả lời (mất mạng ở máy) → bật bán mất mạng ngay, không chờ 3 lần (đóng góp)
      const websiteDown = LOCAL_SOURCE && f.kind === 'uncertain' && err instanceof ApiError && err.code === 'NETWORK_ERROR' && !useFallback.getState().active
      if (websiteDown) {
        useFallback.getState().setActive(true)
        toast.warning('Mất kết nối website: chuyển sang bán mất mạng. Bấm "Bán dự phòng" để chốt đơn này (đơn lưu trên máy, có mạng tự gửi).')
      } else if (f.kind === 'uncertain' && useFallback.getState().noteFailure()) {
        // API kế toán không trả lời nhiều lần liên tiếp → bật chế độ dự phòng (docs 16 §3.1).
        toast.warning('API kế toán không phản hồi: chuyển chế độ dự phòng. Bấm "Bán dự phòng" để chốt đơn này.')
      }
      if (f.kind === 'rejected') {
        endCheckoutAttempt(tabId)
        // [2026-12-04 02:51 PM Võ Hoàng] NT-BH-088 (D5): máy chủ chặn vì hết hạn mức → tải lại hạn mức, giỏ tự tính lại khuyến mại (đóng góp).
        if (isPromoLimitError(f.code, err instanceof ApiError ? err.details : undefined)) void queryClient.invalidateQueries({ queryKey: ['promo-limits'] })
        // [2026-12-25 Võ Hoàng] G7: shop local — website báo chương trình đã đổi bản / khuyến mại không khớp → tải lại bộ chương trình, giỏ tự tính lại (đóng góp).
        if (f.code === 'PROMO_CHANGED' || f.code === 'PROMO_INVALID') void queryClient.invalidateQueries({ queryKey: ['local-promotions'] })
        if (f.code === 'PRICE_CHANGED') {
          const catalog = posBranchScope(scope[1])
          void markCatalogOutdated(catalog).then(() => queryClient.invalidateQueries({ queryKey: ['catalog', 'snapshot', catalog] }))
        }
      }
      setFailure(f)
    } finally {
      // Ghi ngay kết quả (tab đã làm trống / đã mở khoá): tải lại trang ngay sau đó không thấy lại tab đang khoá.
      await flushCart()
    }
  }

  /** Danh mục máy đang dùng (bản lưu của useCatalog, đúng phiên bản bootstrap nếu có). */
  function cachedCatalog(data: Bootstrap) {
    const hits = queryClient.getQueriesData<CatalogSnapshot>({ queryKey: ['catalog', 'snapshot', posBranchScope(scope[1])] })
    const exact = hits.find(([k, v]) => v && k[3] === (data.catalogVersion ?? null))
    return (exact ?? hits.find(([, v]) => v))?.[1]?.items
  }

  /** `vouchers`: mã voucher TGS / hãng đã áp (NT-BH-026); `priced` đã trừ voucher TGS, khách trả phần còn lại sau voucher hãng. */
  function pay(tab: InvoiceTab, rawPayment: PaymentDraft, priced?: PricedTab, vouchers: readonly string[] = []) {
    if (isPending() || useCart.getState().tabs.find(current => current.id === tab.id)?.checkoutAttempt) return
    const reason = check(tab, priced)
    const data = queryClient.getQueryData<Bootstrap>(scope) ?? boot.data
    if (reason || !data?.openShift) return void toast.error(reason)
    const due = (priced?.totals ?? tabTotals(tab)).total
    // [2026-12-26 Võ Hoàng] G9a — shop `local`: trình duyệt báo mất mạng → bán mất mạng luôn (không đợi gửi hỏng); chỉ tiền mặt, không đổi / hoàn (đóng góp)
    if (LOCAL_SOURCE && !useFallback.getState().active && browserOffline()) useFallback.getState().setActive(true)
    const fallback = useFallback.getState().active
    const localBlock = LOCAL_SOURCE
      ? ((fallback ? localOfflinePayBlock(tab, rawPayment, vouchers, shipCollectAmount(tab, false)) : null)
        ?? localPayBlock(tab, rawPayment, vouchers, data.features?.sellOnCredit === true, { voucher: LOCAL_VOUCHER, qrMethods: data.paymentMethods.filter((m) => m.kind === 'qr').map((m) => m.code) }))
      : null
    if (localBlock) return void toast.error(localBlock)
    if (fallback && tab.exchange) return void toast.error('Chế độ dự phòng: đổi / hoàn hàng chờ kế toán kết nối lại.')
    if (fallback && rawPayment.mode !== 'cash' && rawPayment.mode !== 'split') return void toast.error('Chế độ dự phòng: thu tiền mặt hoặc nhiều hình thức.')
    // NT-BH-108: mất mạng không ghi nợ (máy chủ phải kiểm công tắc + khách; đơn gửi bù bị từ chối thì hàng đã đưa mà sổ không ghi nợ).
    if (fallback && (rawPayment.mode === 'cash' || rawPayment.mode === 'split') && (rawPayment.debt ?? 0) > 0) return void toast.error('Chế độ dự phòng: không ghi nợ được — khách trả đủ hoặc chờ có mạng.')
    // [2026-12-11 06:30 PM Võ Hoàng] NGHIEM-THU — NT-BH-111: mất mạng không thu ship thu hộ (máy chủ phải kiểm công tắc, tách phiếu thu riêng) (đóng góp)
    if (fallback && shipCollectAmount(tab, false) > 0) return void toast.error('Chế độ dự phòng: không thu tiền ship thu hộ được — chọn "Shop trả ship" hoặc chờ có mạng.')
    if (fallback && vouchers.length) return void toast.error('Chế độ dự phòng: không dùng voucher được (máy chủ phải kiểm mã) — bỏ voucher rồi thanh toán.')
    // [2026-12-01 01:35 PM Võ Hoàng] NT-BH-077 (chốt câu 3): lúc mất mạng không đổi điểm / không dùng voucher đổi điểm.
    if (fallback && (tab.loyaltyRedeem?.length || tab.promo?.vouchers?.some((v) => tab.promo?.coupons.includes(v.code)))) {
      return void toast.error('Chế độ dự phòng: không đổi điểm / dùng voucher được (máy chủ phải kiểm) — bỏ ra rồi thanh toán.')
    }
    const payment = tab.exchange ? exchangePayment(tab.exchange.credit, due, rawPayment, exchangeCodes(data)) : rawPayment
    if (typeof payment === 'string') return void toast.error(payment)
    // G9a — shop `local` mất mạng: số bill chỉ lấy từ dải website đã cấp cho máy; hết dải → không bán (không in số giả, không lấy số bootstrap cũ).
    const offlineCode = LOCAL_SOURCE && fallback ? localOfflineCode(useCodePool.getState().peek()) : undefined
    if (offlineCode === null) return void toast.error(LOCAL_OFFLINE_NO_CODE)
    const key = uuidv7()
    const draft = buildDraft(
      tab,
      {
        shiftId: data.openShift.id,
        // NT-BH-077 (L4): số thật từ dải giữ sẵn trên máy; hết dải → số bootstrap (nếu có); không có → máy chủ cấp / mã DP lúc dự phòng.
        reservedCode: offlineCode ?? useCodePool.getState().peek() ?? data.reservedCodes.sale[0],
        promotionsVersion: data.promotionsVersion,
        minTotal: data.minTotal,
        businessDate: localBusinessDate(),
        giftWarehouse: data.warehouses?.gift ?? null,
        ...(data.saleSources[0] ? { saleSource: data.saleSources[0].code } : {}),
        // [2026-12-16 02:40 PM Võ Hoàng] NGHIEM-THU — NT-BH-129: main không thu ship tại quầy, không còn nút Hoá đơn nháp (người mua điền ở màn Khách xuất hoá đơn sau thanh toán)
        shipCollect: false,
        invoiceHold: false,
      },
      payment,
      priced,
      vouchers,
    )
    const scopedDraft = { ...draft, branchCode: data.branch.code }
    // [2026-12-24 Võ Hoàng] G5 — shop nguồn `local`: cùng luật máy chủ WP chạy trên máy, báo lỗi trước khi gửi (cùng câu báo) (đóng góp)
    // G9a: cả lúc mất mạng (luật chạy trên danh mục lưu máy, cùng câu báo).
    if (LOCAL_SOURCE) {
      const block = localRuleBlock(scopedDraft, cachedCatalog(data), {
        allowManual: data.manualPromo === true,
        cashMethods: data.paymentMethods.filter((m) => m.kind === 'cash').map((m) => m.code),
        payMethods: [...data.paymentMethods.filter((m) => m.kind === 'transfer' || m.kind === 'card').map((m) => m.code), ...(tab.exchange ? [exchangeCodes(data).offset] : [])], // G8 (+ đối trừ của đổi hàng)
        qrMethods: data.paymentMethods.filter((m) => m.kind === 'qr').map((m) => m.code), // G8
        minTotal: data.minTotal,
        allowDebt: data.features?.sellOnCredit === true, // G8: công tắc BH17 đã kéo về
        debtorReady: debtorReady(tab.customer?.name, tab.customer?.phone),
        // [2027-01-02 Võ Hoàng] G10: đơn voucher / điểm — tổng / tiền khách trả do kế toán tính lúc WP gửi ngay đơn (đóng góp)
        ketoanPriced: LOCAL_VOUCHER && usesVoucherOrPoints(tab, vouchers),
      })
      if (block) return void toast.error(block)
    }
    if (fallback && priced) return void runCheckout(() => sellFallback(tab.id, key, scopedDraft, priced, tab.customer))
    startCheckout(tab.id, key, scopedDraft, priced)
    void runCheckout(() => send(tab.id, key, scopedDraft))
  }

  /**
   * Bán ở chế độ dự phòng: dựng đơn trên máy, ghi hàng đợi (IndexedDB) + WP (local_ledger tạm), in bill như thường.
   * Đơn được phát lại lên API kế toán khi sống lại (cùng id, cùng key → không trùng).
   */
  async function sellFallback(tabId: string, key: string, draft: OrderDraft, priced: PricedTab, customer?: { name: string; phone: string }) {
    const data = queryClient.getQueryData<Bootstrap>(scope) ?? boot.data
    // NT-BH-077 (L2): đơn tạm dựng từ đơn đã gửi (đóng băng) — bill / sổ website / hoá đơn = đúng tiền đã thu.
    const order = buildLocalOrder(draft, priced, new Date(), customer)
    await useCodePool.getState().consume(order.code)
    const left = useCodePool.getState().pool?.codes.length ?? 0
    if (order.code.startsWith('DP')) toast.warning(`Hết số phiếu dự trữ: bill in mã tạm ${order.code} (đổi thành số thật khi gửi bù).`)
    else if (left <= POOL_WARN) toast.warning(`Còn ${left} số phiếu dự trữ trên máy.`)
    const queued = { ...draft, offlineCreatedAt: new Date().toISOString() }
    const queueScope = draft.branchCode ? posBranchScope(draft.branchCode) : null
    await useFallback.getState().enqueue({ key, draft: queued, order, wpSaved: false, tries: 0, queuedAt: new Date().toISOString() }, queueScope)
    const saleSourceName = data?.saleSources.find((x) => x.code === draft.saleSource)?.name ?? data?.saleSources[0]?.name
    const paymentNames = Object.fromEntries((data?.paymentMethods ?? []).map((m) => [m.code, m.name]))
    const wpSaved = canMirrorFallback(queueScope) && await saveToWp(order, { ...(saleSourceName ? { saleSourceName } : {}), paymentNames })
    if (wpSaved) await useFallback.getState().markWpSaved(draft.id, queueScope)
    else toast.warning('Không ghi được đơn dự phòng về WP; đơn vẫn nằm ở hàng đợi trên máy.')
    resetTab(tabId)
    queryClient.setQueryData<Bootstrap>(scope, (b) => b && { ...b, reservedCodes: { sale: b.reservedCodes.sale.filter((c) => c !== order.code) } })
    setFailure(null)
    setResult({ order, nextReservedCodes: [], einvoiceReview: { required: false, lines: [], warnings: [] }, replayed: false, attempts: 0, fallback: true })
    await flushCart()
  }

  /** Đơn đang treo (gửi không được) → chốt bằng chế độ dự phòng, giữ nguyên id + key đã gửi. */
  function sellAttemptInFallback(tab: InvoiceTab, priced: PricedTab) {
    const attempt = tab.checkoutAttempt
    if (!attempt) return
    if (!attempt.draft.branchCode || posBranchScope(attempt.draft.branchCode) !== currentFallbackScope()) {
      return void toast.error('Cần đối soát chi nhánh của đơn đang chờ trước khi chuyển sang bán dự phòng.')
    }
    if (isPending()) return
    // [2026-12-26 Võ Hoàng] G9a — shop `local`: đơn đang treo chỉ chốt mất mạng khi có số bill thật + thu tiền mặt đủ (đóng góp)
    if (LOCAL_SOURCE) {
      // G10: đơn voucher / điểm đang treo không chốt mất mạng (kế toán phải kiểm mã) — cùng luật lúc bấm thanh toán.
      const block = localOfflinePayBlock(tab, attempt.draft.payment, ((attempt.draft as { vouchers?: string[] }).vouchers ?? []), shipCollectAmount(tab, false))
      if (block) return void toast.error(block)
      if (!attempt.draft.reservedCode) return void toast.error(LOCAL_OFFLINE_NO_CODE)
    }
    useFallback.getState().setActive(true)
    // NT-BH-077 (L2): bảng tính lưu lúc bấm thanh toán (không phải bảng tính hiện tại — khuyến mại có thể đã mất vì mất mạng).
    void runCheckout(() => sellFallback(tab.id, attempt.idempotencyKey, attempt.draft, attempt.priced ?? priced, tab.customer))
  }

  function resend(tab: InvoiceTab) {
    const attempt = tab.checkoutAttempt
    if (attempt) void runCheckout(() => send(tab.id, attempt.idempotencyKey, attempt.draft))
  }

  return {
    check,
    pay,
    resend,
    sellAttemptInFallback,
    sending,
    failure,
    clearFailure: () => setFailure(null),
    result,
    clearResult: () => setResult(null),
    qrPending,
    /** Hộp QR báo đã nhận tiền: hiện kết quả như đơn thường. */
    qrPaid: (order: Order) => {
      setResult((r) => r ?? (qrPending ? { ...qrPending, order } : null))
      setQrPending(null)
    },
    closeQr: () => setQrPending(null),
  }
}

export type ExchangeCodes = { cash: string; offset: string }

/**
 * Mã hình thức tiền mặt / đối trừ theo danh mục bootstrap: API giả dùng `cash` / `doi_tru`, module pos của kế toán dùng mã
 * kế toán (TM…) và không đưa hình thức đối trừ ra máy — module nhận `doi_tru` là phần đối trừ của đổi hàng.
 */
export function exchangeCodes(boot: Pick<Bootstrap, 'paymentMethods'> | undefined): ExchangeCodes {
  const by = (kind: string) => boot?.paymentMethods.find((m) => m.kind === kind)?.code
  return { cash: by('cash') ?? 'cash', offset: by('offset') ?? 'doi_tru' }
}

/**
 * Đổi hàng: thêm phần đối trừ (tiền hàng trả) vào thanh toán; khách chỉ trả phần chênh. Hộp tiền mặt / chia tiền đã
 * nhận tổng = phần chênh. QR không dùng cho đổi hàng (đơn QR chờ tiền, phiếu hoàn thì ghi ngay).
 */
export function exchangePayment(credit: number, total: number, p: PaymentDraft, codes: ExchangeCodes = { cash: 'cash', offset: 'doi_tru' }): PaymentDraft | string {
  if (total < credit) return 'Đổi hàng phải bằng hoặc cao hơn giá trị hàng trả. Trường hợp đặc biệt: hoàn tiền rồi bán đơn mới.'
  const offset = { method: codes.offset, amount: credit }
  // [2026-12-10 Võ Hoàng] NT-BH-108 (chốt 10/12): đổi hàng được ghi nợ phần chênh còn thiếu (công tắc bán ghi nợ bật).
  const debt = p.mode === 'cash' || p.mode === 'split' ? (p.debt ?? 0) : 0
  if (p.mode === 'cash') {
    // Tiền khách đưa có thể dư (tiền thối); trên đơn chỉ ghi phần chênh là tiền mặt.
    const cash = total - credit - debt
    if (p.cashGiven < cash) return 'Khách đưa chưa đủ phần chênh.'
    return { mode: 'split', parts: [offset, ...(cash > 0 ? [{ method: codes.cash, amount: cash }] : [])], ...(debt > 0 ? { debt } : {}) }
  }
  if (p.mode === 'split') return { mode: 'split', parts: [offset, ...p.parts], ...(debt > 0 ? { debt } : {}) }
  return 'Đổi hàng: thanh toán phần chênh bằng tiền mặt hoặc nhiều hình thức (không dùng QR / ghi nợ).'
}
