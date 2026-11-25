import type { ReactNode } from 'react'
import { CircleAlert, Loader2, RotateCcw } from 'lucide-react'
import { Button } from '@/components/ui/button'
import { Empty } from './page'

// Trạng thái chung của các màn phụ: đang tải, lỗi (kèm câu máy chủ trả — vd 503 "Chưa cấu hình VietinBank."), không có dữ liệu.

export function LoadingState({ children = 'Đang tải…' }: { children?: ReactNode }) {
  return (
    <div role="status" className="flex items-center justify-center gap-2 rounded-lg border bg-card p-6 text-sm text-muted-foreground">
      <Loader2 className="size-4 animate-spin" />
      {children}
    </div>
  )
}

/** Câu lỗi của máy chủ / website (ApiError mang sẵn câu tiếng Việt); không có thì để trống. */
function errorDetail(error: unknown): string {
  return error instanceof Error ? error.message : ''
}

/** Khung lỗi: dòng tóm tắt + câu lỗi chi tiết, nút "Thử lại" nếu có. */
export function ErrorState({ title, error, onRetry }: { title: string; error?: unknown; onRetry?: () => void }) {
  const detail = errorDetail(error)
  return (
    <div role="alert" className="flex flex-wrap items-start gap-2 rounded-lg border border-destructive/40 bg-destructive/10 p-3 text-sm text-destructive">
      <CircleAlert className="mt-0.5 size-4 shrink-0" />
      <div className="min-w-0 flex-1">
        <p className="font-medium">{title}</p>
        {detail && detail !== title && <p>{detail}</p>}
      </div>
      {onRetry && (
        <Button size="sm" variant="outline" onClick={onRetry}>
          <RotateCcw /> Thử lại
        </Button>
      )}
    </div>
  )
}

/**
 * Bọc nội dung chính của màn theo trạng thái truy vấn: chưa có số liệu → lỗi (nếu có) hoặc đang tải; có số liệu mà trống → câu trống;
 * còn lại hiện nội dung (lần tải lại sau hỏng thì báo lỗi phía trên, vẫn giữ số liệu cũ).
 */
export function PageState({
  ready,
  error,
  errorTitle,
  onRetry,
  loadingText,
  empty,
  emptyText,
  children,
}: {
  /** Đã có số liệu để hiện. */
  ready: boolean
  error?: unknown
  /** Dòng tóm tắt khi lỗi, vd "Không tải được danh sách đơn". */
  errorTitle: string
  onRetry?: () => void
  loadingText?: ReactNode
  empty?: boolean
  emptyText?: ReactNode
  children: ReactNode
}) {
  if (!ready) return error ? <ErrorState title={errorTitle} error={error} onRetry={onRetry} /> : <LoadingState>{loadingText}</LoadingState>
  return (
    <>
      {!!error && <ErrorState title={errorTitle} error={error} onRetry={onRetry} />}
      {empty ? <Empty>{emptyText ?? 'Không có dữ liệu.'}</Empty> : children}
    </>
  )
}
