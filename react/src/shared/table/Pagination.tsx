import { ChevronLeft, ChevronRight, ChevronsLeft, ChevronsRight } from 'lucide-react'
import { Button } from '@/components/ui/button'
import { cn } from '@/lib/utils'
import type { ReactNode } from 'react'

type Props = {
  page: number
  pages: number
  disabled?: boolean
  onPage: (page: number) => void
  numberedPages?: readonly (number | 'gap')[]
  className?: string
  children?: ReactNode
}

/** The view uses one-based page numbers. API adapters convert when needed. */
export function Pagination({ page, pages, disabled, onPage, numberedPages, className, children }: Props) {
  if (pages <= 1) return null
  return (
    <nav aria-label="Phân trang" className={cn('ml-auto flex flex-wrap items-center gap-1 text-sm', className)}>
      {children}
      {numberedPages && (
        <Button size="icon-xs" variant="outline" aria-label="Trang đầu" disabled={disabled || page <= 1} onClick={() => onPage(1)}>
          <ChevronsLeft />
        </Button>
      )}
      <Button size="icon-xs" variant="outline" aria-label="Trang trước" disabled={disabled || page <= 1} onClick={() => onPage(page - 1)}>
        <ChevronLeft />
      </Button>
      {numberedPages ? numberedPages.map((item, index) => item === 'gap' ? (
        <span key={'gap-' + index} className="px-1 text-muted-foreground" aria-hidden="true">…</span>
      ) : (
        <Button key={item} size="xs" variant={item === page ? 'default' : 'outline'} aria-current={item === page ? 'page' : undefined}
          disabled={disabled} onClick={() => { if (item !== page) onPage(item) }}>
          {item}
        </Button>
      )) : (
        <span className="px-1">Trang <strong>{page}</strong> / {pages}</span>
      )}
      <Button size="icon-xs" variant="outline" aria-label="Trang sau" disabled={disabled || page >= pages} onClick={() => onPage(page + 1)}>
        <ChevronRight />
      </Button>
      {numberedPages && (
        <Button size="icon-xs" variant="outline" aria-label="Trang cuối" disabled={disabled || page >= pages} onClick={() => onPage(pages)}>
          <ChevronsRight />
        </Button>
      )}
    </nav>
  )
}
