// [2026-12-10 Võ Hoàng] NGHIEM-THU — NT-BH-108: công nợ khách ở máy bán — xem nợ (số dư 131 trên sổ kế toán), thu nợ tại quầy (đóng góp)
import { useQuery } from '@tanstack/react-query'
import { api } from '../client'
import type { components } from '../schema'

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

// [2026-12-11 Võ Hoàng] Ớt Chuông: bỏ hộp "Thu nợ khách" ở máy bán (thu gộp, không chọn đơn) — chip nợ mở màn Khách hàng. (đóng góp)
