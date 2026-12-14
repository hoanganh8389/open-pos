// [2026-12-10 Võ Hoàng] NGHIEM-THU — NT-BH-108: công nợ khách ở máy bán — xem nợ (số dư 131 trên sổ kế toán), thu nợ tại quầy (đóng góp)
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { uuidv7 } from '@tgs/pos-core'
import { api } from '../client'
import type { components, paths } from '../schema'

export type CustomerDebt = components['schemas']['CustomerDebt']

/** Nợ của khách — chỉ hỏi khi công tắc bán ghi nợ bật và có mã khách. */
export function useCustomerDebt(id: string | undefined, enabled: boolean) {
  return useQuery({
    queryKey: ['customers', 'debt', id],
    queryFn: ({ signal }) => api.get<CustomerDebt>(`/pos/customers/${encodeURIComponent(id!)}/debt`, undefined, signal),
    enabled: enabled && !!id,
    staleTime: 15_000,
    retry: false,
  })
}

// [2026-12-11 Võ Hoàng] Bỏ hộp "Thu nợ khách" ở máy bán (thu gộp, không chọn đơn) — chip nợ mở lịch sử khách, thu nợ từng đơn (NT-BH-119). (đóng góp)

// [2026-12-11 Võ Hoàng] NGHIEM-THU — NT-BH-119: thu nợ đúng một đơn (orderId) — máy chủ chỉ đối trừ đơn đó, không quá số đơn còn nợ (đóng góp)
type CollectBody = paths['/pos/customers/{id}/debt/collect']['post']['requestBody']['content']['application/json']
export type DebtCollectResult = paths['/pos/customers/{id}/debt/collect']['post']['responses'][200]['content']['application/json']['data']

export type CollectOrderDebt = Omit<CollectBody, 'orderId'> & { customerId: string; orderId: string }

export function useCollectOrderDebt() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: ({ customerId, ...body }: CollectOrderDebt) =>
      api
        .post<DebtCollectResult>(`/pos/customers/${encodeURIComponent(customerId)}/debt/collect`, body, { idempotencyKey: uuidv7() })
        .then((r) => r.data),
    onSuccess: () => {
      // Chip nợ, lịch sử khách (cột Còn nợ), chi tiết đơn (khối Còn nợ), màn Đơn hàng, chốt ca (Thu nợ).
      void qc.invalidateQueries({ queryKey: ['customers', 'debt'] })
      void qc.invalidateQueries({ queryKey: ['orders'] })
      void qc.invalidateQueries({ queryKey: ['shift'] })
    },
  })
}
