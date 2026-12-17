// [2026-11-25 Võ Hoàng] Hook dữ liệu form tạo / sửa đề nghị chuyển kho (đóng góp)
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { deNghi, type RequestInput } from '../deNghi'

/** Chi nhánh nguồn, nhân viên, chi nhánh nhận, lý do xuất — tải một lần khi mở form. */
export function useRequestFormOptions() {
  return useQuery({
    queryKey: ['deNghi', 'options'],
    queryFn: ({ signal }) => deNghi.options(signal),
    staleTime: 5 * 60_000,
    retry: false,
  })
}

/** Tìm khách từ 2 ký tự (như trang cũ). */
export function useRequestCustomers(q: string) {
  return useQuery({
    queryKey: ['deNghi', 'customers', q],
    queryFn: ({ signal }) => deNghi.customers(q, signal),
    enabled: q.length >= 2,
    retry: false,
  })
}

/** Lưu phiếu (tạo / sửa) xong làm mới danh sách + chi tiết đề nghị. */

export function useSaveTransferRequest(editId: number) {
  const qc = useQueryClient()
  return useMutation({
    mutationKey: ['deNghi', 'save'],
    mutationFn: (body: RequestInput) => deNghi.save(editId, body),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['khoChuyen'] }),
  })
}
