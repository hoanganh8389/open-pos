// [2026-11-25 Võ Hoàng] Hook của ba màn thay trang cũ: giao dịch thanh toán, kiểm tra gửi thuế, cấu hình QR và bill (đóng góp)
import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { backofficeWp, type EinvoiceStatusQuery, type PaymentQuery } from '../backofficeWp'

/** Giao dịch VietinBank một trang (máy chủ phân trang như màn cũ). Mở lại tab thì làm mới (khoá 'payments'). */
export function usePaymentTransactions(q: PaymentQuery) {
  return useQuery({
    queryKey: ['payments', 'transactions', q],
    queryFn: ({ signal }) => backofficeWp.paymentTransactions(q, signal),
    enabled: !!q.from && !!q.to && q.from <= q.to,
    placeholderData: keepPreviousData,
    staleTime: 15_000,
    retry: false,
  })
}

/** Danh sách gửi hoá đơn điện tử theo khoảng ngày (máy chủ trả tối đa 500 chứng từ, lọc thêm trên máy). */
export function useEinvoiceStatuses(q: EinvoiceStatusQuery) {
  return useQuery({
    queryKey: ['einvoiceStatus', q],
    queryFn: ({ signal }) => backofficeWp.einvoiceStatuses(q, signal),
    enabled: !!q.from && !!q.to && q.from <= q.to,
    placeholderData: keepPreviousData,
    staleTime: 15_000,
    retry: false,
  })
}

export function useEinvoiceEmailPortal() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: ({ saleLedgerId, emails }: { saleLedgerId: number; emails: string[] }) => backofficeWp.einvoiceEmailPortal(saleLedgerId, emails),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['einvoiceStatus'] }),
  })
}

export function useQrConfig() {
  return useQuery({ queryKey: ['qrConfig'], queryFn: ({ signal }) => backofficeWp.qrConfig(signal), staleTime: 60_000, retry: false })
}

export function useSaveQrConfig() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: (form: FormData) => backofficeWp.saveQrConfig(form),
    onSuccess: (res) => qc.setQueryData(['qrConfig'], { config: res.config, missing: res.missing, configured: res.configured, canEdit: res.canEdit, banks: res.banks, shopName: res.shopName }),
  })
}
