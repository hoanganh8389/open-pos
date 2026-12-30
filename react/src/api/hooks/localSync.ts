// [2026-12-31 Võ Hoàng] Hook màn "Hộp thư và đối soát" (shop chế độ local) (đóng góp)
import { useIsFetching, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { localSync, type OutboxStatus, type ReviewStatusFilter } from '../localSync'

// Khoá truy vấn bắt đầu bằng 'localSync' — mở lại tab thì PageTabHost làm mới (TAB_DATA). Số liệu đổi theo phút (máy gửi nền), nên
// không giữ cache: Làm mới / thao tác xong là đọc lại.

export function useOutbox(status: OutboxStatus | '') {
  return useQuery({ queryKey: ['localSync', 'outbox', status], queryFn: ({ signal }) => localSync.outbox(status, signal), staleTime: 0, retry: false })
}

export function useReconcile() {
  return useQuery({ queryKey: ['localSync', 'reconcile'], queryFn: ({ signal }) => localSync.reconcile(signal), staleTime: 0, retry: false })
}

export function useStockReviews(status: ReviewStatusFilter) {
  return useQuery({ queryKey: ['localSync', 'reviews', status], queryFn: ({ signal }) => localSync.reviews(status, signal), staleTime: 0, retry: false })
}

/** Thao tác của màn: xong (được hay hỏng) thì đọc lại cả ba khối — gửi ngay / đối soát đổi số ở cả hộp thư lẫn báo cáo. */
function useLocalSyncAction<A, R>(fn: (arg: A) => Promise<R>) {
  const qc = useQueryClient()
  return useMutation({ mutationFn: fn, onSettled: () => qc.invalidateQueries({ queryKey: ['localSync'] }) })
}

export const useRunOutbox = () => useLocalSyncAction(() => localSync.runOutbox())
export const useReplayOutbox = () => useLocalSyncAction((id: number) => localSync.replay(id))
export const useRunReconcile = () => useLocalSyncAction((date: string) => localSync.runReconcile(date))
export const useMarkReviewSeen = () => useLocalSyncAction((id: number) => localSync.markSeen(id))

/** Nút Làm mới của màn: đọc lại mọi khối đang mở (theo bộ lọc đang chọn của từng khối). */
export function useLocalSyncRefresh() {
  const qc = useQueryClient()
  const fetching = useIsFetching({ queryKey: ['localSync'] }) > 0
  return { fetching, refresh: () => qc.refetchQueries({ queryKey: ['localSync'], type: 'active' }) }
}
