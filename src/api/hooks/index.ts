import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { api } from '../client'
import { submitOrder } from '../orders'
import type { Bootstrap, CatalogSnapshot, OrderDraft, Product, StockLevel } from '../types'

// Màn hình chỉ lấy dữ liệu qua các hook này, không import JSON hay gọi fetch trực tiếp (docs 07).

export function useBootstrap() {
  return useQuery({
    queryKey: ['bootstrap'],
    queryFn: ({ signal }) => api.get<Bootstrap>('/pos/bootstrap', undefined, signal),
    staleTime: Infinity,
  })
}

/** Toàn bộ catalog của chi nhánh, tải một lần (docs 06 §2.2). TODO: lưu Dexie + kéo delta `/changes`. */
export function useCatalogSnapshot() {
  return useQuery({
    queryKey: ['catalog', 'snapshot'],
    queryFn: ({ signal }) => api.get<CatalogSnapshot>('/pos/catalog/snapshot', undefined, signal),
    staleTime: Infinity,
  })
}

export function useCatalogSearch(q: string) {
  const term = q.trim()
  return useQuery({
    queryKey: ['catalog', 'search', term],
    queryFn: ({ signal }) => api.get<Product[]>('/pos/catalog/search', { q: term }, signal),
    enabled: term.length > 0,
    placeholderData: keepPreviousData,
    staleTime: 60_000,
  })
}

export function useStock(skus: readonly string[]) {
  const key = [...skus].sort().join(',')
  return useQuery({
    queryKey: ['stock', key],
    queryFn: ({ signal }) => api.get<StockLevel[]>('/pos/stock', { skus: key }, signal),
    enabled: skus.length > 0,
    refetchInterval: 30_000,
  })
}

export function useSubmitOrder() {
  const queryClient = useQueryClient()
  return useMutation({
    mutationFn: ({ draft, idempotencyKey }: { draft: OrderDraft; idempotencyKey: string }) =>
      submitOrder(draft, idempotencyKey),
    // Bên giữ tồn đã trừ tồn: tải lại tồn đang hiển thị. Khi có SSE `stock.changed` thì thay bằng sự kiện.
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['stock'] }),
  })
}
