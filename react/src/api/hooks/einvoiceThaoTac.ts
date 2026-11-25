// [2026-11-25 Võ Hoàng] Hook thao tác của màn "Kiểm tra gửi thuế" (đóng góp)
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { einvoiceThaoTac } from '../einvoiceThaoTac'

/** Mốc khoá sổ (dải cảnh báo đầu màn). Lỗi thì coi như không khoá — máy chủ vẫn tự chặn khi gửi. */
export function useBookClose() {
  return useQuery({ queryKey: ['einvoiceBookClose'], queryFn: ({ signal }) => einvoiceThaoTac.bookClose(signal), staleTime: 60_000, retry: false })
}

export function useEinvoiceLogs(saleLedgerId: number) {
  return useQuery({ queryKey: ['einvoiceLogs', saleLedgerId], queryFn: () => einvoiceThaoTac.logs(saleLedgerId), enabled: saleLedgerId > 0, retry: false })
}

/** Bill phiếu bán (document sale) hoặc chi tiết phiếu hoàn (return_adjustment) để xem lại ngay trong chi tiết chứng từ. */
export function useLedgerBill(kind: 'sale' | 'return', ledgerId: number) {
  return useQuery({
    queryKey: ['einvoiceBill', kind, ledgerId],
    queryFn: () => (kind === 'sale' ? einvoiceThaoTac.bill(ledgerId) : einvoiceThaoTac.returnBill(ledgerId)),
    enabled: ledgerId > 0,
    retry: false,
  })
}

/** Thao tác ghi (gửi lại, tra số, HĐ thay thế, ngày HĐ, điều chỉnh): xong thì tải lại danh sách gửi thuế. */
export function useEinvoiceAction<A, R>(fn: (a: A) => Promise<R>) {
  const qc = useQueryClient()
  return useMutation({ mutationFn: fn, onSuccess: () => qc.invalidateQueries({ queryKey: ['einvoiceStatus'] }) })
}
