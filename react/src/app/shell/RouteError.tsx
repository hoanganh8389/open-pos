// [2026-11-26 Võ Hoàng] Màn lỗi thân thiện thay trang "Unexpected Application Error!" của react-router (đóng góp).
// Lỗi do vừa cập nhật bản POS (tệp màn cũ không còn) → báo "Đã có bản mới, đang tải lại…" và tự tải lại một lần.
// Lỗi khác → câu tiếng Việt dễ hiểu + nút Tải lại / Về màn bán; chi tiết kỹ thuật thu gọn cho người hỗ trợ xem.
import { useRouteError } from 'react-router-dom'
import { ROUTER_BASENAME } from '@/infrastructure/posBoot'
import { isStaleChunkError, reloadForNewVersion } from '@/app/staleChunk'
import { Button } from '@/components/ui/button'

// Mỗi lỗi chỉ quyết định tải lại một lần (vẽ lại / StrictMode gọi hai lần vẫn cùng kết quả, không tải lại hai lần).
const decided = new WeakMap<object, boolean>()
function reloadOnce(error: unknown): boolean {
  if (typeof error !== 'object' || error === null) return reloadForNewVersion()
  if (!decided.has(error)) decided.set(error, reloadForNewVersion())
  return decided.get(error)!
}

export function RouteError() {
  const error = useRouteError()
  const stale = isStaleChunkError(error)
  const reloading = stale && reloadOnce(error)

  if (reloading) {
    return (
      <div role="status" className="flex min-h-screen items-center justify-center p-6 text-center text-muted-foreground">
        Đã có bản POS mới, đang tải lại…
      </div>
    )
  }

  const detail = error instanceof Error ? error.message : String(error ?? '')
  return (
    <div role="alert" className="flex min-h-screen flex-col items-center justify-center gap-3 p-6 text-center">
      <p className="text-lg font-semibold">Không mở được màn này</p>
      <p className="max-w-md text-sm text-muted-foreground">
        {stale ? 'POS vừa được cập nhật. Bấm Tải lại để dùng bản mới.' : 'Có lỗi khi mở màn. Bấm Tải lại để thử lại; vẫn lỗi thì báo người hỗ trợ.'}
      </p>
      <div className="flex gap-2">
        <Button onClick={() => window.location.reload()}>Tải lại</Button>
        <Button variant="outline" onClick={() => window.location.assign(ROUTER_BASENAME || '/')}>
          Về màn bán
        </Button>
      </div>
      {detail && (
        <details className="max-w-xl text-xs text-muted-foreground">
          <summary className="cursor-pointer">Chi tiết cho người hỗ trợ</summary>
          <p className="mt-1 break-all">{detail}</p>
        </details>
      )}
    </div>
  )
}
