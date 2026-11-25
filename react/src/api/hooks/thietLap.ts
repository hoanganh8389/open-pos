// [2026-11-25 Võ Hoàng] Hook của 3 màn Thiết lập: phiếu cũ (website) của 2 màn đăng ký max — chỉ xem, sắp xếp kệ kiểm kho (đóng góp)
// Phiếu mới của 2 màn đăng ký max đi MH17 kế toán: hooks/maxRequests.ts.
import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { thietLap, type ListQuery } from '../thietLap'

// Khoá truy vấn bắt đầu bằng 'thietLap' — mở lại tab thì PageTabHost làm mới (TAB_DATA), như trang cũ tải lại khi quay về.

export function useExList(q: ListQuery) {
  return useQuery({ queryKey: ['thietLap', 'ex-list', q], queryFn: ({ signal }) => thietLap.exList(q, signal), placeholderData: keepPreviousData, retry: false })
}

export function useExDetail(id: number | null) {
  return useQuery({ queryKey: ['thietLap', 'ex-detail', id], queryFn: ({ signal }) => thietLap.exGet(id!, signal), enabled: !!id, retry: false })
}

export function useNwList(q: ListQuery) {
  return useQuery({ queryKey: ['thietLap', 'nw-list', q], queryFn: ({ signal }) => thietLap.nwList(q, signal), placeholderData: keepPreviousData, retry: false })
}

export function useNwDetail(id: number | null) {
  return useQuery({ queryKey: ['thietLap', 'nw-detail', id], queryFn: ({ signal }) => thietLap.nwGet(id!, signal), enabled: !!id, retry: false })
}

export function useShelfLayout() {
  return useQuery({ queryKey: ['thietLap', 'shelf'], queryFn: ({ signal }) => thietLap.shelfGet(signal), staleTime: 0, retry: false })
}

export function useShelfSources() {
  return useQuery({ queryKey: ['thietLap', 'shelf-sources'], queryFn: ({ signal }) => thietLap.shelfSources(signal), retry: false })
}
