import type { ReactNode } from 'react'
import { ExportButton, RefreshButton } from '@/shared/ui/actions'
import { PageState } from '@/shared/ui/states'

/** Nút Làm mới + Xuất Excel ở đầu màn báo cáo. */
export function ReportActions({ onRefresh, onExport, fetching, exporting }: { onRefresh: () => void; onExport: () => void; fetching?: boolean; exporting?: boolean }) {
  return (
    <>
      <RefreshButton fetching={fetching} onClick={onRefresh} />
      <ExportButton onClick={onExport} busy={exporting} />
    </>
  )
}

/** Trạng thái: khoảng ngày sai (báo, không gọi máy chủ) / đang tải / lỗi; có số liệu thì hiện nội dung. */
export function ReportBody({
  ready,
  error,
  rangeError,
  onRetry,
  children,
}: {
  ready: boolean
  error: unknown
  /** Câu báo khoảng ngày sai (vd quá 92 ngày) — có thì không hiện bảng. */
  rangeError?: string | null
  onRetry?: () => void
  children: ReactNode
}) {
  if (rangeError) {
    return (
      <p role="alert" className="rounded-lg border border-destructive/40 bg-destructive/5 px-3 py-2 text-sm text-destructive">
        {rangeError}
      </p>
    )
  }
  return (
    <PageState ready={ready} error={error} errorTitle="Không tải được số liệu báo cáo" onRetry={onRetry} loadingText="Đang tải số liệu…">
      {children}
    </PageState>
  )
}
