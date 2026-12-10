// [2026-12-10 Võ Hoàng] NGHIEM-THU — NT-BH-108: công nợ khách ở máy bán — xem nợ (số dư 131 trên sổ kế toán), thu nợ tại quầy (đóng góp)
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { uuidv7 } from '@tgs/pos-core'
import { api } from '../client'
import type { components } from '../schema'

export type CustomerDebt = components['schemas']['CustomerDebt']
export type DebtCollectResult = { id: string; amount: number; balance: number; replayed?: boolean }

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

export function useCollectDebt() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: (v: { id: string; name?: string; branchCode: string; amount: number; method: string; collectionId?: string }) =>
      api.post<DebtCollectResult>(
        `/pos/customers/${encodeURIComponent(v.id)}/debt/collect`,
        { collectionId: v.collectionId ?? uuidv7(), branchCode: v.branchCode, ...(v.name ? { name: v.name } : {}), amount: v.amount, method: v.method },
        { idempotencyKey: uuidv7() },
      ).then((r) => r.data),
    onSuccess: (_r, v) => {
      void qc.invalidateQueries({ queryKey: ['customers', 'debt', v.id] })
      void qc.invalidateQueries({ queryKey: ['shift'] })
    },
  })
}
