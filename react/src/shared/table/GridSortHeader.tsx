import { ArrowDown, ArrowUp, ArrowUpDown } from 'lucide-react'
import type { ComponentProps } from 'react'
import { TableHead } from '@/components/ui/table'
import type { GridSort } from './grid'

type Props = Omit<ComponentProps<typeof TableHead>, 'aria-sort'> & {
  column: string
  sort: GridSort
  onSort: (key: string) => void
}

export function GridSortHeader({ column, sort, onSort, children, ...props }: Props) {
  const direction = sort?.key === column ? sort.direction : undefined
  const Icon = direction === 'ascending' ? ArrowUp : direction === 'descending' ? ArrowDown : ArrowUpDown
  return (
    <TableHead scope="col" aria-sort={direction} {...props}>
      <button type="button" className="inline-flex items-center gap-1 rounded hover:underline focus-visible:ring-2" onClick={() => onSort(column)}>
        {children}
        <Icon className="size-3.5" aria-hidden="true" />
      </button>
    </TableHead>
  )
}
