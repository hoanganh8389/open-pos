import { toast } from 'sonner'
import { isBuyerError, uuidv7 } from '@tgs/pos-core'
import { api, ApiError } from '@/api/client'
import { einvoice, einvoiceQueueOn, notifySaleBillZalo, sendInvoiceEmail, type EinvoiceCustomerOverride, type EinvoiceIssueResult } from '@/api/einvoice'
import type { InvoiceBuyer, Order } from '@/api/types'
import { queueOnDevice } from './deviceQueue'

// NT-BH-034 — "Gửi thuế & in bill" như POS cũ (_sendTaxAndPrintBills / _sendTaxInBackground): bill đã in, màn đã đóng; phần
// này chạy ngầm, không chặn thu ngân bán đơn kế: lưu người mua ở đơn PG → phát hành Viettel + gửi CQT (lần trước dở dang thì
// gửi lại) → xong thì tự gửi email PDF (email trống bỏ qua) → báo Zalo kế toán. Kết quả báo bằng thông báo; Viettel từ chối
// người mua / MST → gọi onBuyerError để mở lại form sửa.

export type BackgroundSend = {
  order: Order
  saleLedgerId: number
  buyer: InvoiceBuyer
  customer: EinvoiceCustomerOverride
  excludedItemIds: number[]
  onBuyerError?: (order: Order, message: string) => void
}

export async function sendTaxInBackground(s: BackgroundSend): Promise<EinvoiceIssueResult> {
  const label = `Đơn ${s.order.code}`
  // [2026-12-16 02:40 PM Võ Hoàng] NGHIEM-THU — NT-BH-129 (chốt 16/12): đơn chờ kế toán phát hành (công tắc BH17) — máy bán KHÔNG phát hành, chỉ lưu ngầm người mua + dòng bỏ
  //   vào đơn; máy chủ chép sang hoá đơn chờ BH27 để kế toán phát hành đúng thông tin thu ngân đã điền (đóng góp)
  if (s.order.einvoiceHold) {
    try {
      await api.post<Order>(`/pos/orders/${s.order.id}/invoice-buyer`, s.buyer, { idempotencyKey: uuidv7() })
      const message = 'Đã lưu thông tin hoá đơn — kế toán phát hành sau.'
      toast.info(`${label}: ${message}`)
      return { ok: true, message, nothingToSend: true }
    } catch (e) {
      const message = `chưa lưu được thông tin hoá đơn — ${e instanceof ApiError ? e.message : 'lỗi mạng'}. Kế toán sửa người mua ở BH27 trước khi phát hành.`
      toast.warning(`${label}: ${message}`)
      return { ok: false, message }
    }
  }
  // Người mua + dòng không gửi thuế lưu ở đơn PG (đi theo bản sao). Lỗi lưu không chặn phát hành (máy đã kiểm cùng luật).
  // Mở lại form khi Viettel từ chối: dùng đơn KÈM người mua vừa gõ (thử thật 19/11: đơn cũ trong tay → form mở lại trống trơn).
  let reopen: Order = { ...s.order, invoiceBuyer: s.buyer }
  try {
    const { data } = await api.post<Order>(`/pos/orders/${s.order.id}/invoice-buyer`, s.buyer, { idempotencyKey: uuidv7() })
    if (data?.id === s.order.id) reopen = { ...data, invoiceBuyer: data.invoiceBuyer ?? s.buyer }
  } catch (e) {
    toast.warning(`${label}: chưa lưu được người mua vào đơn — ${e instanceof ApiError ? e.message : 'lỗi mạng'}`)
  }
  let r: EinvoiceIssueResult
  try {
    r = await einvoice.issue({ saleLedgerId: s.saleLedgerId, customer: s.customer, excludedItemIds: s.excludedItemIds, forceUnder24: true })
    // [2026-12-05 08:40 AM Võ Hoàng] Gửi lại kèm dòng đã bỏ chọn — hoá đơn chỉ gồm đúng các dòng thu ngân tích (lỗi 1, kiểm 04/12) (đóng góp)
    if (!r.ok && r.requiresRetry) r = await einvoice.retry(s.saleLedgerId, s.customer, s.excludedItemIds)
  } catch (e) {
    // [2027-01-02 Võ Hoàng] G9c: máy mất kết nối tới website giữa chừng + shop bật hàng chờ → xếp hàng chờ trên máy (kèm dòng đã bỏ), có mạng
    //   lại tự gửi về website; không báo lỗi gửi thuế, không báo Zalo (đóng góp)
    if (e instanceof ApiError && e.status === 0 && einvoiceQueueOn()) {
      queueOnDevice({ orderId: s.order.id, code: s.order.code, customer: s.customer, excludedItemIds: s.excludedItemIds, excludedSkus: s.buyer.excludedSkus ?? [] })
      const message = 'hoá đơn điện tử sẽ được phát hành sau (mất kết nối — máy tự gửi khi có mạng).'
      toast.info(`${label}: ${message}`)
      return { ok: true, message, queued: true }
    }
    r = { ok: false, message: e instanceof ApiError ? e.message : 'Không thể gửi dữ liệu lên cục thuế.' }
  }
  // G9c: website không tới được Viettel → hoá đơn đã vào hàng chờ của website (tự phát hành trong ngày bán, quá mốc → kế toán).
  if (r.ok && r.queued) {
    toast.info(`${label}: ${r.message}`)
    return r
  }
  if (r.ok) {
    toast.success(r.nothingToSend ? `${label}: ${r.message}` : `${label}: đã phát hành hoá đơn & gửi CQT thành công${r.invoiceNo ? ` (số ${r.invoiceNo})` : ''}.`)
    if (!r.nothingToSend) {
      void sendInvoiceEmail(s.saleLedgerId, s.buyer.email ?? '').then((m) => {
        if (!m) return
        if (m.ok) toast.success(m.message)
        else toast.warning(`Hoá đơn đã phát hành nhưng CHƯA gửi được email: ${m.message}. Gửi lại ở màn Danh sách gửi thuế.`)
      })
    }
  } else if (isBuyerError(r.message) && s.onBuyerError) {
    toast.error(`${label}: cơ quan thuế từ chối thông tin người mua — ${r.message}`)
    s.onBuyerError(reopen, `Cơ quan thuế từ chối thông tin người mua: ${r.message} Sửa lại rồi gửi tiếp.`)
  } else {
    toast.error(`${label}: gửi thuế CHƯA thành công — ${r.message} Cứ bán tiếp, gửi lại ở màn Danh sách gửi hóa đơn thuế hoặc màn Đơn hàng (mở đơn → nút Hoá đơn điện tử).`)
  }
  await notifySaleBillZalo(s.saleLedgerId, 'sent', r.ok ? '' : r.message)
  return r
}
