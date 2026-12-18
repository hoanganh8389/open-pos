import { useQuery } from '@tanstack/react-query'
import { ApiError, api } from '@/api/client'
import { useSession } from '@/api/session'
import type { Bootstrap } from '@/api/types'
import { localBusinessDate } from '@/core/businessDate'
import { loadBootSnapshot, saveBootSnapshot } from '@/infrastructure/bootSnapshot'
import { DEMO_BRANCH_CODE, DEMO_USER_ID } from '@/infrastructure/demoIdentity'
import { BOOT } from '@/infrastructure/posBoot'
import { useFallback } from './fallbackStore'

export function bootstrapKey(session = useSession.getState()) {
  return ['bootstrap', session.branchCode ?? BOOT?.branchCode ?? null, session.user?.id ?? null] as const
}

async function fetchBootstrap([, branch, user]: ReturnType<typeof bootstrapKey>, signal: AbortSignal) {
  const assertScope = () => {
    signal.throwIfAborted()
    const current = useSession.getState()
    if ((current.branchCode ?? BOOT?.branchCode ?? null) !== branch || (current.user?.id ?? null) !== user) {
      throw new DOMException('Bootstrap session changed', 'AbortError')
    }
  }
  assertScope()
  const day = localBusinessDate()
  const wordpress = BOOT?.wpUserId && BOOT.blogId ? String(BOOT.blogId) + ':' + BOOT.wpUserId : null
  const standaloneDemo = !BOOT && (import.meta.env.VITE_API_MODE ?? 'mock') === 'mock'
    && !import.meta.env.VITE_API_REAL && !import.meta.env.VITE_API_BASE
  const scope = {
    branch: branch ?? (standaloneDemo ? DEMO_BRANCH_CODE : null),
    user: user ?? (standaloneDemo ? DEMO_USER_ID : null),
    wordpress,
  }
  let data: Bootstrap
  try {
    data = await api.get<Bootstrap>('/pos/bootstrap', { branch: branch ?? undefined }, signal)
  } catch (error) {
    assertScope()
    if (error instanceof ApiError && !error.retryable && error.status !== 401) throw error
    const saved = await loadBootSnapshot(scope, day)
    assertScope()
    if (!saved) throw error
    useFallback.getState().setActive(true)
    return saved
  }
  assertScope()
  if (user) void saveBootSnapshot(scope, data, day)
  useFallback.getState().noteSuccess()
  return data
}

export function useBootstrap() {
  const branch = useSession((s) => s.branchCode)
  const user = useSession((s) => s.user?.id)
  const queryKey = ['bootstrap', branch ?? BOOT?.branchCode ?? null, user ?? null] as const
  return useQuery({
    queryKey,
    // branch: module pos của kế toán chưa đọc được header X-Branch (D-MP-8) nên gửi thêm ở query; API giả bỏ qua.
    // [2026-12-01 01:25 PM Võ Hoàng] NT-BH-077 (L1): tải được thì lưu bản xuống máy; lỗi mạng / hết phiên → bản cùng ngày + bật dự phòng.
    queryFn: ({ queryKey, signal }) => fetchBootstrap(queryKey, signal),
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
export function useFeatures(): { customerEdit: boolean; stockOthers: boolean; sellOnCredit: boolean; onlineOrders: boolean; invoiceHold: boolean; shipCollect: boolean } {
  const f = useBootstrap().data?.features
  // [2026-12-10 Võ Hoàng] NT-BH-109: công tắc BH17 "Đơn online" — tắt thì ẩn tab Đơn online (open-ketoan một nhánh cho mọi đơn vị)
  // [2026-12-11 06:30 PM Võ Hoàng] NGHIEM-THU — NT-BH-110 hoá đơn kế toán phát hành sau, NT-BH-111 tiền ship thu hộ (đóng góp)
  return {
    customerEdit: f?.customerEdit === true,
    stockOthers: f?.stockOthers === true,
    sellOnCredit: f?.sellOnCredit === true,
    onlineOrders: f?.onlineOrders === true,
    invoiceHold: f?.invoiceHold === true,
    shipCollect: f?.shipCollect === true,
  }
}

// [2026-12-12 Võ Hoàng] NT-BH-121: công tắc BH17 "Tách quà Z theo chương trình" (bootstrap features.giftZ; máy chủ cũ không gửi = tắt) (đóng góp)
export function useGiftZ(): boolean {
  return (useBootstrap().data as { features?: { giftZ?: boolean } } | undefined)?.features?.giftZ === true
}
