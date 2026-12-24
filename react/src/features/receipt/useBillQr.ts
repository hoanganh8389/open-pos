import { useEffect } from 'react'
import { useQuery } from '@tanstack/react-query'
import { toast } from 'sonner'
import { useFeatures } from '@/api/hooks'
import { qrGateway, type BillQr } from '@/api/qrGateway'
import type { Order } from '@/api/types'
import { BILL_QR_MISSING, billQrAmount, needsBillQr } from '@/core/billQr'

// [2026-12-24 04:40 PM Võ Hoàng] NGHIEM-THU — NT-BH-137: lấy QR chuyển khoản cho bill đơn ship ghi nợ (website dựng chuỗi VietQR) (đóng góp)
// Website không trả được (409 shop chưa khai tài khoản QR / plugin tắt / mất mạng) → bill in như cũ, báo một dòng nhẹ.

/** Bill vừa bán: `settled` = đã có kết quả (hoặc không cần QR) — tự in chờ tới lúc này để bill có QR. */
export function useBillQr(order: Order | undefined, test: boolean): { settled: boolean; qr: BillQr | null } {
  const f = useFeatures()
  const need = !!order && needsBillQr(order, f, test)
  const amount = order ? billQrAmount(order) : 0
  const q = useQuery({
    queryKey: ['bill-qr', order?.code ?? '', amount],
    queryFn: () => qrGateway.bill(order!.code, amount),
    enabled: need,
    retry: false,
    staleTime: Infinity,
  })
  useEffect(() => {
    if (need && q.isError) toast.info(BILL_QR_MISSING, { id: 'bill-qr-missing' })
  }, [need, q.isError])
  return { settled: !need || q.isSuccess || q.isError, qr: need && q.data ? q.data : null }
}

/** In lại (màn Đơn hàng): lấy QR theo số còn nợ mới nhất của đơn; không cần / lỗi → null. */
export async function fetchBillQr(order: Order, f: { sellOnCredit: boolean; shipCollect: boolean }, test: boolean): Promise<BillQr | null> {
  if (!needsBillQr(order, f, test)) return null
  try {
    return await qrGateway.bill(order.code, billQrAmount(order))
  } catch {
    toast.info(BILL_QR_MISSING, { id: 'bill-qr-missing' })
    return null
  }
}
