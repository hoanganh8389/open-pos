// [2026-11-25 Võ Hoàng] Hook phiếu đăng ký tồn max MH17 (kế toán) cho 2 màn Đăng ký max của POS React (đóng góp)
import { keepPreviousData, useQuery, useQueryClient } from '@tanstack/react-query'
import { useCallback } from 'react'
import { maxRequests, type MaxListQuery } from '../maxRequests'

// Khoá bắt đầu bằng 'thietLap' như các màn Thiết lập khác: mở lại tab thì PageTabHost làm mới.

export function useMaxRequestList(q: MaxListQuery, enabled = true) {
  return useQuery({
    queryKey: ['thietLap', 'mh17-list', q],
    queryFn: ({ signal }) => maxRequests.list(q, signal),
    enabled,
    placeholderData: keepPreviousData,
    retry: false,
  })
}

export function useMaxRequest(id: string | null) {
  return useQuery({ queryKey: ['thietLap', 'mh17-detail', id], queryFn: ({ signal }) => maxRequests.get(id!, signal), enabled: !!id, retry: false })
}

// [2026-11-27 Võ Hoàng] Gợi ý max của shop (max hiện tại, bán / ngày, số ngày đo) cho bảng xổ xuống khi tìm mã — tải một lần khi mở (đóng góp)
export function useMaxSuggest(branchCode: string, enabled: boolean) {
  return useQuery({
    queryKey: ['thietLap', 'mh17-suggest', branchCode],
    queryFn: ({ signal }) => maxRequests.suggest(branchCode, signal),
    enabled: enabled && !!branchCode,
    staleTime: 5 * 60_000,
    retry: false,
  })
}

/** Chi nhánh cha của shop (phiếu hàng mới lập ở chi nhánh cha). null = chưa xếp; lỗi = phiên không đọc được phân cấp. */
export function useRefreshMaxRequests() {
  const qc = useQueryClient()
  return useCallback(() => {
    void qc.invalidateQueries({ queryKey: ['thietLap', 'mh17-list'] })
    void qc.invalidateQueries({ queryKey: ['thietLap', 'mh17-detail'] })
  }, [qc])
}
