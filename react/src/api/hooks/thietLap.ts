// [2026-11-25 Võ Hoàng] Hook của 3 màn Thiết lập: đăng ký max hàng có sẵn / hàng mới, sắp xếp kệ kiểm kho (đóng góp)
import { keepPreviousData, useQuery, useQueryClient } from '@tanstack/react-query'
import { useCallback } from 'react'
import { thietLap, type ListQuery } from '../thietLap'

// Khoá truy vấn bắt đầu bằng 'thietLap' — mở lại tab thì PageTabHost làm mới (TAB_DATA), như trang cũ tải lại khi quay về.

export function useSmrContext() {
  return useQuery({ queryKey: ['thietLap', 'smr-context'], queryFn: ({ signal }) => thietLap.context(signal), staleTime: 60_000, retry: false })
}

export function useExList(q: ListQuery) {
  return useQuery({ queryKey: ['thietLap', 'ex-list', q], queryFn: ({ signal }) => thietLap.exList(q, signal), placeholderData: keepPreviousData, retry: false })
}

export function useExDetail(id: number | null) {
  return useQuery({ queryKey: ['thietLap', 'ex-detail', id], queryFn: ({ signal }) => thietLap.exGet(id!, signal), enabled: !!id, retry: false })
}

export function useSellSpeedDetail(sku: string | null) {
  return useQuery({ queryKey: ['thietLap', 'sell-speed', sku], queryFn: ({ signal }) => thietLap.sellSpeedDetail(sku!, signal), enabled: !!sku, retry: false })
}

export function useNwList(q: ListQuery) {
  return useQuery({ queryKey: ['thietLap', 'nw-list', q], queryFn: ({ signal }) => thietLap.nwList(q, signal), placeholderData: keepPreviousData, retry: false })
}

export function useNwDetail(id: number | null) {
  return useQuery({ queryKey: ['thietLap', 'nw-detail', id], queryFn: ({ signal }) => thietLap.nwGet(id!, signal), enabled: !!id, retry: false })
}

/** Shop con thật để chọn — chỉ kho mới tải (như trang cũ). */
export function useNwShops(enabled: boolean) {
  return useQuery({ queryKey: ['thietLap', 'nw-shops'], queryFn: ({ signal }) => thietLap.nwShops(signal), enabled, retry: false })
}

/** Tìm sản phẩm global — gõ ≥ 2 ký tự (như trang cũ). */
export function useGlobalProducts(keyword: string) {
  return useQuery({
    queryKey: ['thietLap', 'global-products', keyword],
    queryFn: ({ signal }) => thietLap.nwGlobalProducts(keyword, signal),
    enabled: keyword.trim().length >= 2,
    staleTime: 15_000,
    retry: false,
  })
}

export function useShelfLayout() {
  return useQuery({ queryKey: ['thietLap', 'shelf'], queryFn: ({ signal }) => thietLap.shelfGet(signal), staleTime: 0, retry: false })
}

export function useShelfSources() {
  return useQuery({ queryKey: ['thietLap', 'shelf-sources'], queryFn: ({ signal }) => thietLap.shelfSources(signal), retry: false })
}

/** Sau khi ghi: tải lại danh sách + phiếu đang mở (trang cũ gọi loadRequests() + openRequest()). */
export function useRefreshThietLap() {
  const qc = useQueryClient()
  return useCallback((part?: string) => qc.invalidateQueries({ queryKey: part ? ['thietLap', part] : ['thietLap'] }), [qc])
}
