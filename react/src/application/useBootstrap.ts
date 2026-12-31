import { useQuery } from '@tanstack/react-query'
import { ApiError, api } from '@/api/client'
import { useSession } from '@/api/session'
import type { Bootstrap } from '@/api/types'
import { localBusinessDate } from '@/core/businessDate'
import { noteServerTime } from '@/core/clockSkew'
import { loadBootSnapshot, readBootSnapshot, saveBootSnapshot } from '@/infrastructure/bootSnapshot'
import { DEMO_BRANCH_CODE, DEMO_USER_ID, IS_STANDALONE_DEMO } from '@/infrastructure/demoIdentity'
import { BOOT } from '@/infrastructure/posBoot'
import { useFallback } from './fallbackStore'
import { LOCAL_OFFLINE_DAYS, LOCAL_OFFLINE_EXPIRED, offlineExpiredMessage, useOfflineBoot } from './offlineBoot'

/** = LOCAL_SOURCE của api/client (đọc thẳng BOOT để không phụ thuộc thêm vào lớp gọi API). */
const LOCAL_SOURCE = BOOT?.sourceMode === 'local'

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
  const scope = {
    branch: branch ?? (IS_STANDALONE_DEMO ? DEMO_BRANCH_CODE : null),
    user: user ?? (IS_STANDALONE_DEMO ? DEMO_USER_ID : null),
    wordpress,
  }
  let data: Bootstrap
  const sentAt = Date.now()
  try {
    data = await api.get<Bootstrap>('/pos/bootstrap', { branch: branch ?? undefined }, signal)
  } catch (error) {
    assertScope()
    if (error instanceof ApiError && !error.retryable && error.status !== 401) throw error
    // [2026-12-26 Võ Hoàng] G9a — shop nguồn `local`: bản lưu dùng được tới LOCAL_OFFLINE_DAYS ngày (dải báo "dữ liệu cũ từ <ngày>");
    // quá hạn → báo rõ, không bán. Shop nguồn ketoan giữ đường cũ: chỉ bản cùng ngày (đóng góp)
    if (LOCAL_SOURCE) {
      const hit = await readBootSnapshot(scope, day, LOCAL_OFFLINE_DAYS)
      assertScope()
      if (hit && 'tooOld' in hit) {
        useOfflineBoot.setState({ day: null, expired: hit.tooOld })
        throw new ApiError(503, { code: LOCAL_OFFLINE_EXPIRED, message: offlineExpiredMessage(hit.tooOld) })
      }
      if (!hit) throw error
      useOfflineBoot.setState({ day: hit.day, expired: null })
      useFallback.getState().setActive(true)
      return hit.data
    }
    const saved = await loadBootSnapshot(scope, day)
    assertScope()
    if (!saved) throw error
    useFallback.getState().setActive(true)
    return saved
  }
  assertScope()
  // [2026-12-23 10:59 PM Võ Hoàng] NGHIEM-THU — chốt 23/12 mục 4: đo lệch giờ máy chủ kế toán (chỉ bản vừa tải, không đo bản lưu) (đóng góp)
  noteServerTime(data?.serverNow, sentAt, Date.now(), 'serverNow')
  if (user) void saveBootSnapshot(scope, data, day)
  else if (LOCAL_SOURCE) void saveBootSnapshot(scope, data, day, true)
  if (LOCAL_SOURCE) useOfflineBoot.setState({ day: null, expired: null })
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
