import type { Order } from '@/api/types'

/**
 * NT-BH-034 (như POS cũ openPaidReceiptWithViettelReview): đơn vừa thanh toán xong cần tự mở màn "Khách xuất hoá đơn" không.
 * Chỉ khi shop có plugin Viettel, đơn đã hoàn tất (đơn chờ QR mở sau khi tiền về) và đơn chưa qua màn này (đã gửi / huỷ gửi thuế).
 */
export function afterPayEinvoiceOrder(paid: Order | null | undefined, einvoiceEnabled: boolean, handledOrderId: string | null): Order | null {
  if (!paid || !einvoiceEnabled || paid.status !== 'completed' || handledOrderId === paid.id) return null
  // [2026-12-11 06:30 PM Võ Hoàng] NGHIEM-THU — NT-BH-110: đơn chờ kế toán phát hành hoá đơn — máy bán không mở màn phát hành (đóng góp)
  if (paid.einvoiceHold) return null
  return paid
}
