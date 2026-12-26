// [2026-12-26 Võ Hoàng] G9a — vỏ máy bán mở được khi mất mạng (chỉ shop nguồn `local`) (đóng góp)
import type { PosBoot } from './posBoot'

/**
 * Đăng ký service worker giữ vỏ (react/public/pos-offline-sw.js, trang vỏ WP phục vụ ở BOOT.offlineWorker) khi shop ở nguồn `local`
 * và bản dựng không dùng MSW (MSW cũng là service worker cùng phạm vi /pos/). Không đủ điều kiện → gỡ service worker giữ vỏ còn sót
 * (shop vừa đổi về ketoan) và xoá bộ nhớ đệm của nó. Lỗi không chặn máy bán.
 */
export const OFFLINE_SW_FILE = 'offline-sw.js'
export const OFFLINE_CACHE_PREFIX = 'tgs-pos-offline-'

type SwApi = Pick<ServiceWorkerContainer, 'register' | 'getRegistrations' | 'ready'>
type CacheApi = Pick<CacheStorage, 'keys' | 'delete'>

export function wantsOfflineShell(boot: Pick<PosBoot, 'sourceMode' | 'offlineWorker'> | undefined, mockBuild: boolean): boolean {
  return !mockBuild && boot?.sourceMode === 'local' && typeof boot.offlineWorker === 'string' && boot.offlineWorker.endsWith('/' + OFFLINE_SW_FILE)
}

export async function syncOfflineShell(
  boot: PosBoot | undefined,
  mockBuild: boolean,
  sw: SwApi | undefined = globalThis.navigator?.serviceWorker,
  cacheApi: CacheApi | undefined = globalThis.caches,
): Promise<'registered' | 'removed' | 'skipped'> {
  if (!sw) return 'skipped'
  try {
    if (wantsOfflineShell(boot, mockBuild)) {
      const scope = boot!.offlineWorker!.slice(0, -OFFLINE_SW_FILE.length)
      await sw.register(boot!.offlineWorker!, { scope })
      const ready = await sw.ready
      if (boot?.offlineAssets?.length) ready.active?.postMessage({ type: 'precache', assets: boot.offlineAssets })
      return 'registered'
    }
    let removed = false
    for (const reg of await sw.getRegistrations()) {
      const url = reg.active?.scriptURL ?? reg.installing?.scriptURL ?? reg.waiting?.scriptURL ?? ''
      if (url.endsWith('/' + OFFLINE_SW_FILE)) removed = (await reg.unregister()) || removed
    }
    if (cacheApi) for (const name of await cacheApi.keys()) if (name.startsWith(OFFLINE_CACHE_PREFIX)) removed = (await cacheApi.delete(name)) || removed
    return removed ? 'removed' : 'skipped'
  } catch {
    return 'skipped' // nuot-loi: trình duyệt chặn service worker (http không an toàn, chế độ ẩn danh…) — máy bán vẫn chạy khi có mạng
  }
}
