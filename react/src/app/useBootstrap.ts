import { useQuery } from '@tanstack/react-query'
import { ApiError, api } from '@/api/client'
import { useSession } from '@/api/session'
import type { Bootstrap } from '@/api/types'
import { localBusinessDate } from '@/core/businessDate'
import { loadBootSnapshot, saveBootSnapshot } from '@/infrastructure/bootSnapshot'
import { BOOT } from './boot'
import { useFallback } from './fallbackStore'

export function useBootstrap() {
  return useQuery({
    queryKey: ['bootstrap'],
    // branch: module pos của kế toán chưa đọc được header X-Branch (D-MP-8) nên gửi thêm ở query; API giả bỏ qua.
    // [2026-12-01 01:25 PM Võ Hoàng] NT-BH-077 (L1): tải được thì lưu bản xuống máy; lỗi mạng / hết phiên → bản cùng ngày + bật dự phòng.
    queryFn: async ({ signal }) => {
      const branch = useSession.getState().branchCode ?? BOOT?.branchCode ?? null
      const day = localBusinessDate()
      try {
        const data = await api.get<Bootstrap>('/pos/bootstrap', { branch: branch ?? undefined }, signal)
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
