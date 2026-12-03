// [2026-11-25 Võ Hoàng] Hook dữ liệu cho các màn thay trang phụ: chính sách (Core), Sổ CSKH, nhật ký, cài đặt, giao diện, đào tạo (đóng góp)
import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { CORE_BASE, request } from '../client'
import type {
  ActivityLogReport, CorePolicyList, CskhReport, ShopThemeList, ShopThemeSaved, StoreSettings, StoreSettingsDraft, TrainingList,
} from '../types'
import { wpRest } from '../wpRest'

/**
 * Chính sách bán hàng đang hiệu lực tại ngày `at` ở chi nhánh `branch`, kênh POS (Core kế toán, GET /api/v1/policies — cùng đường
 * hộp trả hàng đọc nội dung chương trình). Chưa có mã chi nhánh thì không lọc chi nhánh.
 */
export function useCorePolicies(at: string, branch: string | null | undefined) {
  return useQuery({
    queryKey: ['policies', 'active', at, branch ?? ''],
    staleTime: 60_000,
    queryFn: async ({ signal }) =>
      (await request<CorePolicyList>('/policies', { base: CORE_BASE, signal, query: { at, branch: branch || undefined, channel: 'pos', domain: 'sale' } })).data,
  })
}

/**
 * [2026-12-03 Võ Hoàng] Tên + mô tả chương trình (BH18 "Thông tin chung" — lý do phát hành của từng bản) theo `policyId@version`: Core
 * GET /api/v1/policy-registry (cùng quyền catalog:read với /policies). Không đọc được thì bảng để trống hai cột, vẫn hiện chương trình (đóng góp)
 */
export type CoreRegistryPolicy = { policyId: string; policyKey: string; versions: { version: number; reason: string | null }[] }

export function usePolicyRegistry() {
  return useQuery({
    queryKey: ['policies', 'registry'],
    staleTime: 60_000,
    queryFn: async ({ signal }) => (await request<{ items: CoreRegistryPolicy[] }>('/policy-registry', { base: CORE_BASE, signal, query: { status: 'published' } })).data.items,
  })
}

/** Sổ chăm sóc khách hàng (website, GET tgs-pos/v1/cskh). */
export function useCskhLog(f: { from: string; to: string }) {
  return useQuery({
    queryKey: ['cskh', f],
    queryFn: ({ signal }) => wpRest.get<CskhReport>('/cskh', f, signal),
    placeholderData: keepPreviousData,
  })
}

/** Nhật ký hoạt động của shop (website, GET tgs-pos/v1/activity-log). Ngày trống: máy chủ tự chọn khoảng gần nhất. */
export function useActivityLog(f: { from?: string; to?: string; act?: string }) {
  return useQuery({
    queryKey: ['activity-log', f],
    queryFn: ({ signal }) => wpRest.get<ActivityLogReport>('/activity-log', f, signal),
    placeholderData: keepPreviousData,
  })
}

/** Thông tin cửa hàng in lên phiếu (website, GET / POST tgs-pos/v1/settings). */
export function useStoreSettings() {
  return useQuery({ queryKey: ['store-settings'], queryFn: ({ signal }) => wpRest.get<StoreSettings>('/settings', undefined, signal) })
}

export function useSaveStoreSettings() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: (draft: StoreSettingsDraft) => wpRest.post<StoreSettings>('/settings', draft),
    onSuccess: (data) => qc.setQueryData(['store-settings'], data),
  })
}

/** Giao diện màn bán của site (website, GET / POST tgs-pos/v1/shop-theme). */
export function useShopThemes() {
  return useQuery({ queryKey: ['shop-theme'], queryFn: ({ signal }) => wpRest.get<ShopThemeList>('/shop-theme', undefined, signal) })
}

export function useSaveShopTheme() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: (theme: string) => wpRest.post<ShopThemeSaved>('/shop-theme', { theme }),
    onSuccess: (data) => qc.setQueryData(['shop-theme'], data),
  })
}

/** Bài đào tạo nhân viên (website, GET tgs-pos/v1/training). */
export function useTraining() {
  return useQuery({ queryKey: ['training'], staleTime: 5 * 60_000, queryFn: ({ signal }) => wpRest.get<TrainingList>('/training', undefined, signal) })
}
