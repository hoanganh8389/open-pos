// [2026-12-10 Võ Hoàng] NGHIEM-THU — NT-BH-109: đơn online chờ ở máy bán — danh sách (số trong ngoặc ở tab), lập tay, huỷ khách bom (đóng góp)
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { uuidv7 } from '@tgs/pos-core'
import { api, request } from '../client'

export type OnlineLine = { sku: string; name: string; unitName: string; qty: number; price: number }
export type OnlineStatus = 'new' | 'done' | 'cancelled'
export type OnlineOrder = {
  id: string; code: string; branchCode: string; source: string; externalRef: string | null
  customerName: string; phone: string; address: string; note: string; shipFee: number
  lines: OnlineLine[]; status: OnlineStatus
  orderId: string | null; orderCode: string | null; cancelReason: string | null; cancelledAt: string | null
  createdBy: string; createdByName: string | null; createdAt: string
  /** Số lần SĐT này đã bom hàng (đơn khác đã huỷ). */
  bomCount: number
}
export type OnlineFilter = OnlineStatus | 'any'
export type OnlineManual = { branch: string; customerName: string; phone: string; address: string; note: string; shipFee: number; lines: { sku: string; name: string; unitName: string; qty: number; price: number }[] }

export const ONLINE_MANUAL_SOURCE = 'tay'

export function useOnlineOrders(status: OnlineFilter, q = '', enabled = true) {
  return useQuery({
    queryKey: ['online', 'list', status, q],
    queryFn: async ({ signal }) => {
      const r = await request<OnlineOrder[]>('/pos/online-orders', { query: { status, ...(q.trim() ? { q: q.trim() } : {}) }, signal })
      return { rows: r.data, newCount: Number((r.meta as { newCount?: number } | undefined)?.newCount ?? 0) }
    },
    enabled,
    refetchInterval: 30_000,
    retry: false,
  })
}

/** Số đơn online đang chờ của shop — số trong ngoặc ở tab ghim, có số thì tab nhấp nháy. */
export function useOnlineBadge(enabled: boolean) {
  return useOnlineOrders('new', '', enabled).data?.newCount ?? 0
}

export function useCreateOnline() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: (v: OnlineManual) => api.post<OnlineOrder>('/pos/online-orders', { id: uuidv7(), ...v }, { idempotencyKey: uuidv7() }).then((r) => r.data),
    onSuccess: () => void qc.invalidateQueries({ queryKey: ['online'] }),
  })
}

export function useCancelOnline() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: (v: { id: string; reason: string }) =>
      api.post<OnlineOrder>(`/pos/online-orders/${encodeURIComponent(v.id)}/cancel`, { reason: v.reason }, { idempotencyKey: uuidv7() }).then((r) => r.data),
    onSuccess: () => void qc.invalidateQueries({ queryKey: ['online'] }),
  })
}

/** Báo đơn online vừa ra đơn xong (thanh toán) — làm mới số ở tab. */
export const refreshOnline = (qc: ReturnType<typeof useQueryClient>) => void qc.invalidateQueries({ queryKey: ['online'] })
