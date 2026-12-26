import { useSession } from '@/api/session'
import { posBranchScope } from '@/infrastructure/posBranchScope'
import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ApiError, KETOAN_MODULE, LOCAL_SOURCE, api } from '../client'
import { findFrequent, rememberCustomers } from '@/infrastructure/frequentCustomers'
import { submitOrder } from '../orders'
import { normalizeLimits, type PromoLimit } from '@/api/promoLimits'
import type { Customer, CustomerLoyalty, LoyaltyProgramDto, LoyaltyVoucherDto, OrderDraft, Product, PromotionCatalog, StockLevel } from '../types'

// Màn hình chỉ lấy dữ liệu qua các hook này, không import JSON hay gọi fetch trực tiếp (docs 07).


// Danh mục đầy đủ (lưu trên máy): features/catalog/useCatalog.ts.

/**
 * Chương trình điểm thành viên; tải lại khi bootstrap báo phiên bản mới. Nối kế toán: module pos không báo phiên bản (chính sách ở
 * module loyalty, website đẩy sang mỗi giờ / khi lưu) → luôn tải, làm mới sau một giờ.
 */
export function useLoyaltyProgram(version: string | undefined) {
  return useQuery({
    queryKey: ['loyalty', 'program', version ?? (KETOAN_MODULE ? 'module' : undefined)],
    queryFn: ({ signal }) => api.get<LoyaltyProgramDto>('/pos/loyalty/program', undefined, signal),
    enabled: version !== undefined || KETOAN_MODULE,
    staleTime: version !== undefined ? Infinity : 3_600_000,
  })
}

/** Điểm của khách (sổ điểm ở kế toán). Tải lại sau mỗi đơn của khách đó (useSubmitOrder xoá cache). */
export function useCustomerLoyalty(customerId: string | undefined) {
  return useQuery({
    queryKey: ['loyalty', 'customer', customerId],
    queryFn: ({ signal }) => api.get<CustomerLoyalty>(`/pos/customers/${customerId}/loyalty`, undefined, signal),
    enabled: !!customerId,
    staleTime: 30_000,
  })
}

/** Tra voucher đổi điểm theo mã; không có thì null (mã đó là mã của chương trình khuyến mãi). */
export async function fetchLoyaltyVoucher(code: string): Promise<LoyaltyVoucherDto | null> {
  try {
    return await api.get<LoyaltyVoucherDto>(`/pos/loyalty/vouchers/${encodeURIComponent(code)}`)
  } catch (e) {
    if (e instanceof ApiError && e.status === 404) return null
    throw e
  }
}

/**
 * Chương trình khuyến mãi (định nghĩa, luật chép của website); tải lại khi bootstrap báo phiên bản mới.
 * `enabled = false` khi máy nối module kế toán: khuyến mãi do Core tính (POST /policies/evaluate), không tải danh mục cũ
 * (trước đây vẫn tải — đường /pos/promotions chưa có ở module nên đi dữ liệu giả).
 */
export function usePromotionCatalog(version: string | undefined, enabled = true) {
  return useQuery({
    queryKey: ['promotions', version],
    queryFn: ({ signal }) => api.get<PromotionCatalog>('/pos/promotions', undefined, signal),
    enabled: enabled && version !== undefined,
    staleTime: Infinity,
  })
}

// [2026-12-04 02:51 PM Võ Hoàng] NT-BH-088 (D5 / D8, đóng góp): phần còn lại của hạn mức SL quà / hàng được giảm theo chương trình ở cửa hàng.
const LIMITS_STORE = 'tgs-pos:promo-limits:'

function saveLimits(branch: string, items: PromoLimit[]) {
  try {
    localStorage.setItem(LIMITS_STORE + branch, JSON.stringify(items))
  } catch {
    // nuot-loi: máy không cho ghi bộ nhớ — vẫn dùng số vừa tải, chỉ mất bản lưu dùng lúc mất mạng
  }
}

function loadLimits(branch: string): PromoLimit[] | null {
  try {
    const raw = localStorage.getItem(LIMITS_STORE + branch)
    return raw ? normalizeLimits(JSON.parse(raw)) : null
  } catch {
    return null // nuot-loi: bản lưu hỏng — coi như chưa có
  }
}

/**
 * Tải hạn mức: máy chủ cũ chưa có đường (404) → không hạn mức. Mất mạng / lỗi máy chủ → số lưu gần nhất của cửa hàng (D8: kẹp theo số
 * đã biết, máy chủ nhận đơn gửi bù vượt mức); chưa lưu lần nào thì báo lỗi (TanStack giữ số đang có).
 */
export async function fetchPromoLimits(branch: string, signal?: AbortSignal): Promise<PromoLimit[]> {
  try {
    const data = await api.get<{ items?: unknown }>('/pos/promo/limits', { branch }, signal)
    const items = normalizeLimits(data?.items)
    saveLimits(branch, items)
    return items
  } catch (e) {
    if (e instanceof ApiError && e.status === 404) return []
    const saved = signal?.aborted ? null : loadLimits(branch)
    if (saved) return saved
    throw e
  }
}

/** Tải cùng khuyến mại; làm mới vài phút một lần, sau mỗi đơn bán / phiếu hoàn và khi máy chủ chặn POS_PROMO_QUOTA (xoá khoá 'promo-limits'). */
export function usePromoLimits(branch: string | undefined, enabled: boolean) {
  return useQuery({
    queryKey: ['promo-limits', branch],
    queryFn: ({ signal }) => fetchPromoLimits(branch as string, signal),
    enabled: enabled && !!branch,
    staleTime: 60_000,
    refetchInterval: 3 * 60_000,
    retry: false,
  })
}

export function useCatalogSearch(q: string) {
  const branch = useSession(s => posBranchScope(s.branchCode))
  const term = q.trim()
  return useQuery({
    queryKey: ['catalog', 'search', branch, term],
    queryFn: ({ signal }) => api.get<Product[]>('/pos/catalog/search', { q: term }, signal),
    enabled: branch !== null && term.length > 0,
    placeholderData: (previous, query) => query?.queryKey[2] === branch ? previous : undefined,
    staleTime: 60_000,
  })
}

/** Tìm khách theo SĐT (từ 3 số) hoặc tên (từ 2 ký tự). */
export function useCustomerSearch(q: string) {
  const term = q.trim()
  const digits = term.replace(/\D/g, '')
  const enabled = /^[\d\s.+-]+$/.test(term) ? digits.length >= 3 : term.length >= 2
  return useQuery({
    queryKey: ['customers', 'search', term],
    queryFn: ({ signal }) => (LOCAL_SOURCE ? searchLocalShop(term, signal) : api.get<Customer[]>('/pos/customers', { q: term }, signal)),
    enabled,
    placeholderData: keepPreviousData,
    staleTime: 30_000,
  })
}

/**
 * [2026-12-26 Võ Hoàng] G9a — shop nguồn `local`: khách tra được thì nhớ trên máy; website không trả lời (mất mạng) → tìm trong khách
 * đã nhớ (đóng góp)
 */
export async function searchLocalShop(term: string, signal?: AbortSignal): Promise<Customer[]> {
  const scope = posBranchScope(useSession.getState().branchCode)
  try {
    const found = await api.get<Customer[]>('/pos/customers', { q: term }, signal)
    void rememberCustomers(scope, found)
    return found
  } catch (err) {
    if (err instanceof ApiError && err.code === 'NETWORK_ERROR') return findFrequent(scope, term)
    throw err
  }
}

// [2026-11-18 Võ Hoàng] NGHIEM-THU — NT-BH-028: scope 'gift' = tồn ở kho quà (KKM) của cửa hàng (máy chủ trả tồn kho bán khi chưa khai kho quà) (đóng góp)
export function useStock(skus: readonly string[], scope: 'sale' | 'gift' = 'sale') {
  const branch = useSession(s => posBranchScope(s.branchCode))
  const key = [...skus].sort().join(',')
  return useQuery({
    queryKey: ['stock', branch, key, scope],
    queryFn: ({ signal }) => api.get<StockLevel[]>('/pos/stock', { skus: key, ...(scope === 'gift' ? { scope } : {}) }, signal),
    enabled: branch !== null && skus.length > 0,
    // Giỏ đổi → danh sách mã đổi → khoá query mới: giữ số cũ trong lúc tải, không nhảy về "chưa biết tồn".
    placeholderData: (previous, query) => query?.queryKey[1] === branch ? previous : undefined,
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
