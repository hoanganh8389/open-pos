import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ApiError, KETOAN_MODULE, api } from '../client'
import { submitOrder } from '../orders'
import { useSession } from '../session'
import { BOOT } from '@/app/boot'
import { noteServerTime } from '@/core/clockSkew'
import { localBusinessDate } from '@/features/checkout/checkout'
import { loadBootSnapshot, saveBootSnapshot } from '@/features/fallback/bootSnapshot'
import { useFallback } from '@/features/fallback/store'
import { normalizeLimits, type PromoLimit } from '@/features/promotions/promoLimits'
import type { Bootstrap, Customer, CustomerLoyalty, LoyaltyProgramDto, LoyaltyVoucherDto, OrderDraft, Product, PromotionCatalog, StockLevel } from '../types'

// Màn hình chỉ lấy dữ liệu qua các hook này, không import JSON hay gọi fetch trực tiếp (docs 07).

export function useBootstrap() {
  return useQuery({
    queryKey: ['bootstrap'],
    // branch: module pos của kế toán chưa đọc được header X-Branch (D-MP-8) nên gửi thêm ở query; API giả bỏ qua.
    // [2026-12-01 01:25 PM Võ Hoàng] NT-BH-077 (L1): tải được thì lưu bản xuống máy; lỗi mạng / hết phiên → bản cùng ngày + bật dự phòng.
    queryFn: async ({ signal }) => {
      const branch = useSession.getState().branchCode ?? BOOT?.branchCode ?? null
      const day = localBusinessDate()
      try {
        const sentAt = Date.now()
        const data = await api.get<Bootstrap>('/pos/bootstrap', { branch: branch ?? undefined }, signal)
        // [2026-12-23 10:59 PM Võ Hoàng] NGHIEM-THU — chốt 23/12 mục 4: đo lệch giờ máy chủ kế toán (chỉ bản vừa tải, không đo bản lưu) (đóng góp)
        noteServerTime(data?.serverNow, sentAt, Date.now(), 'serverNow')
        void saveBootSnapshot(data, day)
        // [2026-12-12 Võ Hoàng] Nối lại được máy chủ → tắt chế độ dự phòng tự bật (bật tay thì giữ; còn đơn chờ gửi thì vòng gửi bù tắt) (đóng góp)
        useFallback.getState().noteSuccess()
        return data
      } catch (e) {
        if (signal.aborted || (e instanceof ApiError && !e.retryable && e.status !== 401)) throw e
        const saved = await loadBootSnapshot(branch, day)
        if (!saved) throw e
        useFallback.getState().setActive(true)
        return saved
      }
    },
    staleTime: Infinity,
    // [2026-12-12 Võ Hoàng] Không nối được máy chủ: tự thử lại định kỳ và ngay khi có mạng lại → nối được là dòng báo
    // "Không kết nối được máy chủ" tự tắt, danh mục kiểm lại phiên bản (trước đây thử 2 lần rồi thôi, treo tới khi tải lại trang) (đóng góp)
    refetchInterval: (q) => (q.state.status === 'error' || useFallback.getState().active ? BOOT_RETRY_MS : false),
    refetchOnReconnect: 'always',
  })
}

const BOOT_RETRY_MS = 15_000

/**
 * [2026-12-04 01:35 PM Võ Hoàng] NT-BH-087 (C3 / C10, đóng góp): người đang đăng nhập được tặng quà / giảm ngoài CTKM (danh sách nhân viên
 * kế toán chọn ở BH18 thẻ Kiểm soát). Máy chủ cũ không gửi → false (ẩn / xám nút, ô). Mất mạng: bootstrap lấy từ bản lưu cùng ngày, cùng
 * cửa hàng (bootSnapshot) nên quyền đã nhớ lúc còn mạng vẫn dùng được. Máy chủ kiểm lại khi nhận đơn.
 */
export function useManualPromo(): boolean {
  return useBootstrap().data?.manualPromo === true
}

// [2026-12-08 09:40 PM Võ Hoàng] NGHIEM-THU — NT-BH-106: tính năng máy bán bật ở BH17 (bootstrap không có = tắt hết) (đóng góp)
export function useFeatures(): { customerEdit: boolean; stockOthers: boolean; sellOnCredit: boolean; onlineOrders: boolean; invoiceHold: boolean; shipCollect: boolean; decimalQty: boolean } {
  const f = useBootstrap().data?.features
  // [2026-12-10 Võ Hoàng] NT-BH-109: công tắc BH17 "Đơn online" — tắt thì ẩn tab Đơn online (open-ketoan một nhánh cho mọi đơn vị)
  // [2026-12-11 06:30 PM Võ Hoàng] NGHIEM-THU — NT-BH-110 hoá đơn kế toán phát hành sau, NT-BH-111 tiền ship thu hộ (đóng góp)
  return {
    customerEdit: f?.customerEdit === true,
    // [2026-12-30 Võ Hoàng] Bản TGS (main) không cho xem tồn cửa hàng khác ở cột Tồn kho bán, kể cả khi BH17 bật (góp ý 30/12) (đóng góp)
    stockOthers: false,
    sellOnCredit: f?.sellOnCredit === true,
    onlineOrders: f?.onlineOrders === true,
    invoiceHold: f?.invoiceHold === true,
    shipCollect: f?.shipCollect === true,
    // [2026-12-24 Võ Hoàng] NGHIEM-THU — NT-DM-033: BH17 ⑦ Bán số lượng lẻ — ĐVT có allowDecimal gõ tới 3 chữ số lẻ (máy chủ cũ không gửi = tắt) (đóng góp)
    decimalQty: f?.decimalQty === true,
  }
}

// [2026-12-12 Võ Hoàng] NT-BH-121: công tắc BH17 "Tách quà Z theo chương trình" (bootstrap features.giftZ; máy chủ cũ không gửi = tắt) (đóng góp)
export function useGiftZ(): boolean {
  return (useBootstrap().data as { features?: { giftZ?: boolean } } | undefined)?.features?.giftZ === true
}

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
  const term = q.trim()
  return useQuery({
    queryKey: ['catalog', 'search', term],
    queryFn: ({ signal }) => api.get<Product[]>('/pos/catalog/search', { q: term }, signal),
    enabled: term.length > 0,
    placeholderData: keepPreviousData,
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
    queryFn: ({ signal }) => api.get<Customer[]>('/pos/customers', { q: term }, signal),
    enabled,
    placeholderData: keepPreviousData,
    staleTime: 30_000,
  })
}

// [2026-11-18 Võ Hoàng] NGHIEM-THU — NT-BH-028: scope 'gift' = tồn ở kho quà (KKM) của cửa hàng (máy chủ trả tồn kho bán khi chưa khai kho quà) (đóng góp)
export function useStock(skus: readonly string[], scope: 'sale' | 'gift' = 'sale') {
  const key = [...skus].sort().join(',')
  return useQuery({
    queryKey: ['stock', key, scope],
    queryFn: ({ signal }) => api.get<StockLevel[]>('/pos/stock', { skus: key, ...(scope === 'gift' ? { scope } : {}) }, signal),
    enabled: skus.length > 0,
    // Giỏ đổi → danh sách mã đổi → khoá query mới: giữ số cũ trong lúc tải, không nhảy về "chưa biết tồn".
    placeholderData: keepPreviousData,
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
