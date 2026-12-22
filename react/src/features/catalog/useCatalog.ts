import { useQuery } from '@tanstack/react-query'
import { api } from '@/api/client'
import { useSession } from '@/api/session'
import { posBranchScope } from '@/infrastructure/posBranchScope'
import { useBootstrap } from '@/application/useBootstrap'
import type { CatalogSnapshot } from '@/api/types'
import { posDb } from '@/infrastructure/posDb'
import { invalidateStoredCatalog, loadCatalog } from './catalogCache'


const STALE_RETRY_MS = 60_000

/** Danh mục cho màn bán hàng: lấy bản lưu trên máy trước, tải lại khi bootstrap báo phiên bản mới. */
export function useCatalog() {
  const branch = useSession(s => s.branchCode)
  const scope = posBranchScope(branch)
  const version = useBootstrap().data?.catalogVersion
  return useQuery({
    queryKey: ['catalog', 'snapshot', scope, version ?? null],
    enabled: scope !== null,
    queryFn: ({ signal }) => {
      if (!scope || scope !== posBranchScope(useSession.getState().branchCode)) throw new DOMException('Catalog branch changed', 'AbortError')
      const assertBranch = () => {
        signal.throwIfAborted()
        if (scope !== posBranchScope(useSession.getState().branchCode)) throw new DOMException('Catalog branch changed', 'AbortError')
      }
      return loadCatalog(posDb, scope, version, async () => {
        assertBranch()
        const data = await api.get<CatalogSnapshot>('/pos/catalog/snapshot', undefined, signal)
        assertBranch()
        return data
      }, Date.now, signal).then(data => {
        assertBranch()
        return data
      })
    },
    staleTime: Infinity,
    placeholderData: (previous, query) => query?.queryKey[2] === scope ? previous : undefined,
    // Đang dùng bản cũ vì không tải được: thử lại định kỳ, có mạng là tự cập nhật.
    refetchInterval: (q) => (q.state.data?.source === 'stale' ? STALE_RETRY_MS : false),
  })
}

/** Bắt lần tải sau phải lấy từ server (ví dụ server báo PRICE_CHANGED mà phiên bản chưa đổi). */
export async function markCatalogOutdated(scope: string | null): Promise<void> {
  if (scope) await invalidateStoredCatalog(posDb, scope)
}
