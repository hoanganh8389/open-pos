import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { api } from '@/api/client'
import { useBootstrap } from '@/application/useBootstrap'
import type { CatalogSnapshot } from '@/api/types'
import { posDb } from '@/core/db'
import { loadCatalog, readCatalog } from './catalogCache'

const STALE_RETRY_MS = 60_000

/** Danh mục cho màn bán hàng: lấy bản lưu trên máy trước, tải lại khi bootstrap báo phiên bản mới. */
export function useCatalog() {
  const version = useBootstrap().data?.catalogVersion
  return useQuery({
    queryKey: ['catalog', 'snapshot', version ?? 'unknown'],
    queryFn: ({ signal }) =>
      loadCatalog(posDb, version, () => api.get<CatalogSnapshot>('/pos/catalog/snapshot', undefined, signal)),
    staleTime: Infinity,
    placeholderData: keepPreviousData,
    // Đang dùng bản cũ vì không tải được: thử lại định kỳ, có mạng là tự cập nhật.
    refetchInterval: (q) => (q.state.data?.source === 'stale' ? STALE_RETRY_MS : false),
  })
}

/** Bắt lần tải sau phải lấy từ server (ví dụ server báo PRICE_CHANGED mà phiên bản chưa đổi). */
export async function markCatalogOutdated(): Promise<void> {
  const cached = await readCatalog(posDb).catch(() => null)
  if (cached) await posDb.kv.put({ key: 'catalog.snapshot', value: { ...cached, version: '' } })
}
