// [2026-11-26 Võ Hoàng] Tự tải lại khi vừa cập nhật bản POS (đóng góp).
// Mỗi lần cập nhật plugin, react/dist build lại và tệp từng màn đổi tên (StockReportPage-<mã băm>.js). Tab POS đang mở vẫn giữ tên
// cũ nên bấm sang màn khác báo "Failed to fetch dynamically imported module". Thay vì trang lỗi tiếng Anh, POS tự tải lại một lần
// để lấy bản mới. Giỏ hàng lưu ở IndexedDB nên còn nguyên sau khi tải lại. Chống lặp: đã tải lại trong 30 giây gần đây thì thôi,
// để màn lỗi thân thiện hiện ra (trường hợp tệp thật sự hỏng / mất mạng).

const KEY = 'tgs_pos_stale_reload_at'
const WINDOW_MS = 30_000

const PATTERNS = [
  /Failed to fetch dynamically imported module/i,
  /error loading dynamically imported module/i,
  /Importing a module script failed/i,
  /Unable to preload CSS/i,
  /Loading (CSS )?chunk [\w-]+ failed/i,
  /ChunkLoadError/i,
]

/** Lỗi do tệp màn của bản cũ không còn trên máy chủ (vừa cập nhật bản mới). */
export function isStaleChunkError(err: unknown): boolean {
  const text = err instanceof Error ? `${err.name} ${err.message}` : String(err ?? '')
  return PATTERNS.some((p) => p.test(text))
}

function recentlyReloaded(now: number): boolean {
  try {
    const at = Number(sessionStorage.getItem(KEY) || 0)
    return at > 0 && now - at < WINDOW_MS
  } catch {
    // nuot-loi: trình duyệt chặn sessionStorage — coi như chưa tải lại, vẫn thử một lần
    return false
  }
}

/**
 * Tải lại trang để lấy bản mới. Trả false khi vừa tải lại cách đây chưa tới 30 giây (không tải lại nữa, tránh vòng lặp).
 * `reload` tách ra để test.
 */
export function reloadForNewVersion(reload: () => void = () => window.location.reload(), now = Date.now()): boolean {
  if (recentlyReloaded(now)) return false
  try {
    sessionStorage.setItem(KEY, String(now))
  } catch {
    // nuot-loi: không ghi được dấu chống lặp — vẫn tải lại; lần sau recentlyReloaded() trả false nên tối đa lặp theo nhịp người bấm
  }
  reload()
  return true
}

/** Vite báo không tải trước được tệp màn (vite:preloadError): chặn lỗi lan ra và tải lại lấy bản mới. */
export function installStaleChunkReload(target: Window = window, reload?: () => void) {
  target.addEventListener('vite:preloadError', (event) => {
    if (reloadForNewVersion(reload)) event.preventDefault()
  })
}
