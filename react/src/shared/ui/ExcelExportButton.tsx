import type { ReactNode } from 'react'
import { toast } from 'sonner'
import { ExportButton } from './actions'
import { useSubmitGuard } from './useSubmitGuard'

type ExcelExportButtonProps = {
  hasRows: boolean
  emptyMessage: string
  download: () => Promise<void>
  /** Chữ trên nút (mặc định "Xuất Excel"), vd "Xuất đầy đủ". */
  children?: ReactNode
}

export function ExcelExportButton({ hasRows, emptyMessage, download, children }: ExcelExportButtonProps) {
  const { busy, run } = useSubmitGuard()

  function exportExcel() {
    if (!hasRows) {
      toast.info(emptyMessage)
      return
    }
    void run(async () => {
      try {
        await download()
      } catch {
        toast.error('Không xuất được Excel.')
      }
    })
  }

  return (
    <ExportButton busy={busy} onClick={exportExcel}>
      {children}
    </ExportButton>
  )
}
