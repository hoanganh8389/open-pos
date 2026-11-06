import { useState } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { toast } from 'sonner'
import { uuidv7 } from '@tgs/pos-core'
import { useBootstrap } from '@/api/hooks'
import { submitOrder, type SubmitOrderResult } from '@/api/orders'
import type { Bootstrap, Order, OrderDraft, PaymentDraft } from '@/api/types'
import type { InvoiceTab } from '@/features/cart/cartLogic'
import { flushCart, useCart } from '@/features/cart/store'
import { markCatalogOutdated } from '@/features/catalog/useCatalog'
import type { PricedTab } from '@/features/promotions/pricing'
import { buildDraft, classifyFailure, localBusinessDate, precheck, type CheckoutFailure } from './checkout'

// Điều phối chốt đơn trên màn bán hàng:
//   pay()    : lần bấm mới → key mới, lưu key + đơn vào tab (khoá tab) rồi gửi.
//   resend() : gửi lại ĐÚNG key + đơn đã lưu (sau lỗi chưa rõ kết quả, hoặc mở lại trình duyệt giữa chừng).
// Thành công: làm trống tab (id đơn mới), trừ số phiếu đã dùng, bù số mới, tải lại tồn.

export function useCheckout(nameOf: (sku: string) => string) {
  const queryClient = useQueryClient()
  const boot = useBootstrap()
  const { startCheckout, endCheckoutAttempt, resetTab } = useCart()
  const [sending, setSending] = useState(false)
  const [failure, setFailure] = useState<CheckoutFailure | null>(null)
  const [result, setResult] = useState<SubmitOrderResult | null>(null)
  /** Đơn vừa tạo đang chờ chuyển khoản QR (hộp QR mở); tiền về thì thành `result`. */
  const [qrPending, setQrPending] = useState<SubmitOrderResult | null>(null)

  function check(tab: InvoiceTab, priced?: PricedTab): string | null {
    // Đọc thẳng cache, không theo lần vẽ gần nhất: bootstrap vừa tải lại (mở / chốt ca) thì dùng ngay bản mới.
    const data = queryClient.getQueryData<Bootstrap>(['bootstrap']) ?? boot.data
    if (!data) return 'Chưa tải xong thông tin ca bán.'
    if (!data.openShift) return 'Chưa mở ca bán hàng.'
    return precheck(tab, { minTotal: data.minTotal }, priced)
  }

  async function send(tabId: string, key: string, draft: OrderDraft) {
    setSending(true)
    setFailure(null)
    // Key + đơn phải nằm trong IndexedDB TRƯỚC khi request rời máy: tắt trình duyệt lúc đang gửi thì lần mở sau
    // vẫn có đúng key để hỏi lại server, không sinh đơn thứ hai.
    await flushCart()
    try {
      const res = await submitOrder(draft, key, {
        onRetry: (attempt) => toast.message(`Mạng chập chờn, đang gửi lại lần ${attempt + 1}…`),
      })
      resetTab(tabId)
      queryClient.setQueryData<Bootstrap>(['bootstrap'], (b) =>
        b && { ...b, reservedCodes: { sale: [...b.reservedCodes.sale.filter((c) => c !== res.order.code), ...res.nextReservedCodes] } },
      )
      void queryClient.invalidateQueries({ queryKey: ['stock'] })
      // Điểm của khách vừa đổi (tích / đổi điểm) → tải lại.
      void queryClient.invalidateQueries({ queryKey: ['loyalty', 'customer'] })
      // Đơn có mã giảm giá: lượt đã dùng của chương trình đổi → tải lại để quầy này cũng thấy mã hết lượt.
      if (res.order.promotions.some((x) => x.viaCoupon)) void queryClient.invalidateQueries({ queryKey: ['promotions'] })
      if (res.order.status === 'awaiting_payment' && res.order.qr) setQrPending(res)
      else setResult(res)
    } catch (err) {
      const f = classifyFailure(err, nameOf)
      if (f.kind === 'rejected') {
        endCheckoutAttempt(tabId)
        if (f.code === 'PRICE_CHANGED') void markCatalogOutdated().then(() => queryClient.invalidateQueries({ queryKey: ['catalog'] }))
      }
      setFailure(f)
    } finally {
      // Ghi ngay kết quả (tab đã làm trống / đã mở khoá): tải lại trang ngay sau đó không thấy lại tab đang khoá.
      await flushCart()
      setSending(false)
    }
  }

  function pay(tab: InvoiceTab, payment: PaymentDraft, priced?: PricedTab) {
    const reason = check(tab, priced)
    const data = queryClient.getQueryData<Bootstrap>(['bootstrap']) ?? boot.data
    if (reason || !data?.openShift) return toast.error(reason)
    const key = uuidv7()
    const draft = buildDraft(
      tab,
      {
        shiftId: data.openShift.id,
        reservedCode: data.reservedCodes.sale[0],
        promotionsVersion: data.promotionsVersion,
        minTotal: data.minTotal,
        businessDate: localBusinessDate(),
      },
      payment,
      priced,
    )
    startCheckout(tab.id, key, draft)
    void send(tab.id, key, draft)
  }

  function resend(tab: InvoiceTab) {
    const attempt = tab.checkoutAttempt
    if (attempt) void send(tab.id, attempt.idempotencyKey, attempt.draft)
  }

  return {
    check,
    pay,
    resend,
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
