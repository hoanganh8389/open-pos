import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { ApiError, api, request, type Query } from '../client'
import type { Customer, Dashboard, Order, PageMeta, Returnable, ReturnOrder, ShiftSummary } from '../types'
import { KETOAN_SOURCE, fetchKetoanOrders, mergeOrders, wantsKetoan, wantsPos } from '../ketoanOrders'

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
 * Gom mọi trang của một danh sách (POS cũ tải hết các trang rồi lọc theo cột ngay trên máy, TGSPosPagination.collectAll): từng
 * trang 200 dòng, tối đa 25 trang; `truncated` = còn dòng chưa tải (khoảng ngày quá rộng).
 */
async function fetchAllPages<T>(path: string, q: Query, signal: AbortSignal) {
  const items: T[] = []
  let meta: PageMeta | undefined
  for (let page = 1; page <= 25; page++) {
    const r = await request<T[]>(path, { query: { ...q, page }, signal })
    items.push(...r.data)
    meta = r.meta
    if (!r.data.length || items.length >= (meta?.total ?? 0)) break
  }
  return { items, meta, truncated: items.length < (meta?.total ?? 0) }
}

/**
 * Mọi đơn trong khoảng lọc (màn Đơn hàng lọc theo cột trên máy). [2026-12-07 05:30 PM Võ Hoàng] Gộp thêm phiếu BH10 Bán lẻ kế toán lập
 * của shop (REST website, nguồn "Kế toán", chỉ xem, không cộng chân bảng); website lỗi → chỉ đơn máy bán (đóng góp)
 */
export function useAllOrders(f: Omit<OrderFilters, 'page' | 'q'>) {
  const q = clean({ ...f, pageSize: 200 })
  return useQuery({
    queryKey: ['orders', 'all', q],
    queryFn: async ({ signal }) => {
      const posQ = clean({ ...q, saleSource: f.saleSource === KETOAN_SOURCE ? undefined : f.saleSource })
      const [pos, ketoan] = await Promise.all([
        wantsPos(f) ? fetchAllPages<Order>('/pos/reports/orders', posQ, signal) : Promise.resolve({ items: [] as Order[], meta: undefined as PageMeta | undefined, truncated: false }),
        wantsKetoan(f) ? fetchKetoanOrders({ from: f.from, to: f.to }, signal) : Promise.resolve([] as Order[]),
      ])
      return { orders: mergeOrders(pos.items, ketoan, f), meta: pos.meta, truncated: pos.truncated }
    },
    placeholderData: keepPreviousData,
  })
}

/** Mọi phiếu hoàn trong khoảng ngày (màn Hoàn hàng lọc theo cột trên máy như pos-return-history.php). */
export function useAllReturns(f: { from?: string; to?: string }) {
  const q = clean({ ...f, pageSize: 200 })
  return useQuery({
    queryKey: ['returns', 'all', q],
    queryFn: ({ signal }) => fetchAllPages<ReturnOrder>('/pos/returns', q, signal),
    placeholderData: keepPreviousData,
  })
}

/** Mọi đơn của một khách ở mọi shop (màn Tra cứu lịch sử toàn quốc chia theo shop trên máy). */
export function useAllCustomerOrders(id: string | undefined) {
  return useQuery({
    queryKey: ['orders', 'customer-all', id],
    queryFn: ({ signal }) => fetchAllPages<Order>(`/pos/customers/${id}/orders`, { pageSize: 200 }, signal),
    enabled: !!id,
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

// [2026-11-18 Võ Hoàng] NGHIEM-THU — NT-BH-029: nút "Tạo khách" đi module thật (GET /pos/customers/check) thay POST /pos/customers giả (đóng góp)
/** Kết quả kiểm khách mới: `exists` = SĐT đã thuộc khách cũ (mở khách đó); `new` = khách mới, vào danh mục cùng đơn đầu tiên. */
export type CustomerCheck = { status: 'exists' | 'new'; customer: Customer; message: string }

/** Kiểm SĐT dạng Việt Nam + tên trước khi tạo khách; SĐT sai / thiếu tên → ApiError (VALIDATION_ERROR). */
export function checkNewCustomer(phone: string, name: string): Promise<CustomerCheck> {
  return api.get<CustomerCheck>('/pos/customers/check', { phone, name })
}
