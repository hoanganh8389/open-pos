import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { ApiError, api, request, type Query } from '../client'
import type { Customer, Dashboard, Order, PageMeta, Returnable, ReturnOrder, ShiftSummary } from '../types'

// Hook dữ liệu của các màn sau bán (Đơn hàng, Hoàn hàng, Khách hàng, Tổng quan, Chốt ca).

const clean = (q: Query): Query => Object.fromEntries(Object.entries(q).filter(([, v]) => v !== undefined && v !== ''))

/** Danh sách có phân trang: trả cả meta (tổng số dòng, tổng tiền). */
function useList<T>(key: string, path: string, query: Query, enabled = true) {
  const q = clean(query)
  return useQuery({
    queryKey: [key, path, q],
    queryFn: ({ signal }) => request<T[]>(path, { query: q, signal }),
    placeholderData: keepPreviousData,
    enabled,
  })
}

export type OrderFilters = { from?: string; to?: string; q?: string; status?: string; saleSource?: string; page?: number }

export const useOrderList = (f: OrderFilters) => useList<Order>('orders', '/pos/reports/orders', { ...f, pageSize: 50 })
/**
 * Mọi đơn trong khoảng lọc (POS cũ tải hết các trang rồi lọc theo cột ngay trên máy, TGSPosPagination.collectAll): gom từng
 * trang 200 đơn, tối đa 25 trang; `truncated` = còn đơn chưa tải (khoảng ngày quá rộng).
 */
export function useAllOrders(f: Omit<OrderFilters, 'page' | 'q'>) {
  const q = clean({ ...f, pageSize: 200 })
  return useQuery({
    queryKey: ['orders', 'all', q],
    queryFn: async ({ signal }) => {
      const orders: Order[] = []
      let meta: PageMeta | undefined
      for (let page = 1; page <= 25; page++) {
        const r = await request<Order[]>('/pos/reports/orders', { query: { ...q, page }, signal })
        orders.push(...r.data)
        meta = r.meta
        if (!r.data.length || orders.length >= (meta?.total ?? 0)) break
      }
      return { orders, meta, truncated: orders.length < (meta?.total ?? 0) }
    },
    placeholderData: keepPreviousData,
  })
}
export const useReturnList = (f: { from?: string; to?: string; q?: string; page?: number }) => useList<ReturnOrder>('returns', '/pos/returns', { ...f, pageSize: 50 })
export const useCustomerOrders = (id: string | undefined) => useList<Order>('orders', `/pos/customers/${id}/orders`, { pageSize: 50 }, !!id)

export function useCustomerList(q: string) {
  return useQuery({
    queryKey: ['customers', 'list', q.trim()],
    queryFn: ({ signal }) => api.get<Customer[]>('/pos/customers', clean({ q: q.trim() }), signal),
    placeholderData: keepPreviousData,
  })
}

export function useOrder(id: string | undefined) {
  return useQuery({
    queryKey: ['orders', 'detail', id],
    queryFn: ({ signal }) => api.get<Order>(`/pos/orders/${id}`, undefined, signal),
    enabled: !!id,
  })
}

export function useReturnable(orderId: string | undefined) {
  return useQuery({
    queryKey: ['orders', 'returnable', orderId],
    queryFn: ({ signal }) => api.get<Returnable>(`/pos/orders/${orderId}/returnable`, undefined, signal),
    enabled: !!orderId,
    staleTime: 0,
  })
}

export function useDashboard(from: string, to: string) {
  return useQuery({
    queryKey: ['dashboard', from, to],
    queryFn: ({ signal }) => api.get<Dashboard>('/pos/reports/dashboard', { from, to }, signal),
    placeholderData: keepPreviousData,
  })
}

/** Ca đang mở; null = chưa mở ca (404). */
export function useCurrentShift() {
  return useQuery({
    queryKey: ['shift', 'current'],
    queryFn: async ({ signal }) => {
      try {
        return await api.get<ShiftSummary>('/pos/shifts/current', undefined, signal)
      } catch (e) {
        if (e instanceof ApiError && e.status === 404) return null
        throw e
      }
    },
    staleTime: 0,
  })
}

/** Tra đúng một khách theo SĐT; null = không có. */
export async function lookupCustomer(phone: string): Promise<Customer | null> {
  try {
    return await api.get<Customer>('/pos/customers/lookup', { phone })
  } catch (e) {
    if (e instanceof ApiError && e.status === 404) return null
    throw e
  }
}
