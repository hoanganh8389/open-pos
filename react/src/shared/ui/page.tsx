import type { ReactNode, SelectHTMLAttributes } from 'react'
import { CalendarCheck } from 'lucide-react'
import { formatVnd } from '@tgs/pos-core'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Table, TableCell, TableRow } from '@/components/ui/table'
import { cn } from '@/lib/utils'

// Khung chung của các màn phụ (mở thành tab từ menu màn bán): đầu trang (tiêu đề, dòng ghi chú, nút thao tác bên phải), thanh lọc
// (khoảng ngày, ô chọn, ô tìm), khối nội dung, bảng có khung, ô số liệu, câu "không có dữ liệu". Trạng thái tải / lỗi ở states.tsx,
// nút Làm mới / Xuất Excel ở actions.tsx.

/**
 * Khung một màn phụ. `actions`: nút thao tác (Làm mới, Xuất Excel…) ở góc phải đầu trang. `filters`: ô lọc, hiện thành một thanh lọc
 * dưới đầu trang. `note`: dòng chú thích nhỏ dưới tiêu đề.
 */
export function PageShell({
  title,
  note,
  actions,
  filters,
  children,
}: {
  title: string
  note?: ReactNode
  actions?: ReactNode
  filters?: ReactNode
  children: ReactNode
}) {
  return (
    <div className="flex min-h-full flex-col gap-3 bg-muted/40 p-3">
      <header className="flex flex-wrap items-center gap-x-3 gap-y-2">
        <div className="min-w-0">
          <h1 className="text-lg font-semibold">{title}</h1>
          {note && <p className="text-xs text-muted-foreground">{note}</p>}
        </div>
        {actions && <div className="ml-auto flex flex-wrap items-center gap-2">{actions}</div>}
      </header>
      {filters && <FilterBar>{filters}</FilterBar>}
      {children}
    </div>
  )
}

/** Thanh lọc: các ô lọc nằm một hàng (xuống dòng khi hẹp). Phần tử nào cần dạt phải thì gắn lớp `ml-auto`. */
export function FilterBar({ children }: { children: ReactNode }) {
  return (
    <div role="group" aria-label="Bộ lọc" className="flex flex-wrap items-center gap-2 rounded-lg border bg-card px-3 py-2">
      {children}
    </div>
  )
}

/** Khoảng ngày Từ – Đến. Có `today` thì thêm nút "Hôm nay" (đang chọn hôm nay thì nút ở trạng thái bấm). */
export function DateRange({ from, to, onChange, today }: { from: string; to: string; onChange: (from: string, to: string) => void; today?: string }) {
  const isToday = !!today && from === today && to === today
  return (
    <div className="flex items-center gap-1 text-sm">
      <Input type="date" aria-label="Từ ngày" className="w-36" value={from} max={to} onChange={(e) => onChange(e.target.value, to)} />
      <span>–</span>
      <Input type="date" aria-label="Đến ngày" className="w-36" value={to} min={from} onChange={(e) => onChange(from, e.target.value)} />
      {today && (
        <Button size="sm" variant={isToday ? 'secondary' : 'outline'} aria-pressed={isToday} className="ml-1" onClick={() => onChange(today, today)}>
          <CalendarCheck /> Hôm nay
        </Button>
      )}
    </div>
  )
}

export function Select({ className, ...props }: SelectHTMLAttributes<HTMLSelectElement>) {
  return (
    <select
      className={cn(
        'h-8 rounded-lg border border-input bg-transparent px-2 text-sm outline-none focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/50 disabled:opacity-50',
        className,
      )}
      {...props}
    />
  )
}

/** Ô số liệu: số thì định dạng (tiền hoặc số đếm), chữ thì hiện nguyên. `hint`: dòng nhỏ bên dưới. */
export function Stat({
  label,
  value,
  money = true,
  tone,
  hint,
  className,
}: {
  label: string
  value: number | string
  money?: boolean
  tone?: 'good' | 'bad'
  hint?: ReactNode
  className?: string
}) {
  return (
    <div className={cn('rounded-lg border bg-card p-3', className)}>
      <div className="text-sm text-muted-foreground">{label}</div>
      <div className={cn('text-xl font-semibold', tone === 'good' && 'text-success', tone === 'bad' && 'text-destructive')}>
        {typeof value === 'number' ? (money ? formatVnd(value) : value.toLocaleString('vi-VN')) : value}
      </div>
      {hint && <div className="text-xs text-muted-foreground">{hint}</div>}
    </div>
  )
}

export function Empty({ children }: { children: ReactNode }) {
  return <div className="rounded-lg border bg-card p-6 text-center text-sm text-muted-foreground">{children}</div>
}

/**
 * Khối nội dung trong màn (vùng có tên cho trình đọc màn hình): tiêu đề, chú thích, nút bên phải. `label` thay tên vùng khi tiêu đề
 * không phải chữ thuần.
 */
export function Section({
  title,
  label,
  description,
  actions,
  className,
  children,
}: {
  title?: ReactNode
  label?: string
  description?: ReactNode
  actions?: ReactNode
  className?: string
  children: ReactNode
}) {
  const name = label ?? (typeof title === 'string' ? title : undefined)
  return (
    <section aria-label={name} className={cn('flex min-w-0 flex-col gap-2 rounded-lg border bg-card p-3', className)}>
      {(title || actions) && (
        <div className="flex flex-wrap items-center gap-2">
          {title && <h2 className="text-base font-semibold">{title}</h2>}
          {actions && <div className="ml-auto flex flex-wrap items-center gap-2">{actions}</div>}
        </div>
      )}
      {description && <div className="text-sm text-muted-foreground">{description}</div>}
      {children}
    </section>
  )
}

/** Bảng dữ liệu có khung (cuộn ngang / dọc trong khung). `framed={false}` khi bảng đã nằm trong một Section. */
export function DataTable({ className, framed = true, children }: { className?: string; framed?: boolean; children: ReactNode }) {
  return (
    <div className={cn('overflow-auto', framed && 'rounded-lg border bg-card', className)}>
      <Table className="text-dense">{children}</Table>
    </div>
  )
}

/** Dòng báo trống trong thân bảng (vd "Không có dòng khớp bộ lọc cột."). */
export function EmptyRow({ colSpan, children }: { colSpan: number; children: ReactNode }) {
  return (
    <TableRow className="hover:bg-transparent">
      <TableCell colSpan={colSpan} className="py-6 text-center text-muted-foreground">
        {children}
      </TableCell>
    </TableRow>
  )
}
