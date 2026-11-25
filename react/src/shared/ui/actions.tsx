import type { ReactNode } from 'react'
import { FileSpreadsheet, Loader2, RefreshCw } from 'lucide-react'
import { Button } from '@/components/ui/button'
import { cn } from '@/lib/utils'

// Nút thao tác chung ở đầu các màn phụ: Làm mới (xoay khi đang tải), Xuất Excel.

export function RefreshButton({ onClick, fetching }: { onClick: () => void; fetching?: boolean }) {
  return (
    <Button size="sm" variant="outline" onClick={onClick} disabled={fetching}>
      <RefreshCw className={cn(fetching && 'animate-spin')} /> Làm mới
    </Button>
  )
}

/** Xuất Excel; `busy` thì quay vòng và khoá nút; `children` đổi chữ trên nút (mặc định "Xuất Excel"). */
export function ExportButton({
  onClick,
  busy,
  size = 'sm',
  children = 'Xuất Excel',
}: {
  onClick: () => void
  busy?: boolean
  size?: 'sm' | 'default'
  children?: ReactNode
}) {
  return (
    <Button size={size} variant="outline" onClick={onClick} disabled={busy}>
      {busy ? <Loader2 className="animate-spin" /> : <FileSpreadsheet />} {children}
    </Button>
  )
}
