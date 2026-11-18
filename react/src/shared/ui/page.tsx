import type { ReactNode, SelectHTMLAttributes } from 'react'
import { formatVnd } from '@tgs/pos-core'
import { Input } from '@/components/ui/input'
import { cn } from '@/lib/utils'

// Khung chung của các màn tra cứu: tiêu đề + thanh lọc, ô chọn ngày, ô chọn, ô số liệu.

export function PageShell({ title, actions, children }: { title: string; actions?: ReactNode; children: ReactNode }) {
  return (
    <div className="flex min-h-full flex-col gap-3 bg-muted/40 p-3">
      <header className="flex flex-wrap items-center gap-3">
        <h1 className="text-lg font-semibold">{title}</h1>
        <div className="ml-auto flex flex-wrap items-center gap-2">{actions}</div>
      </header>
      {children}
    </div>
  )
}

export function DateRange({ from, to, onChange }: { from: string; to: string; onChange: (from: string, to: string) => void }) {
  return (
    <div className="flex items-center gap-1 text-sm">
      <Input type="date" aria-label="Từ ngày" className="w-36" value={from} max={to} onChange={(e) => onChange(e.target.value, to)} />
      <span>–</span>
      <Input type="date" aria-label="Đến ngày" className="w-36" value={to} min={from} onChange={(e) => onChange(from, e.target.value)} />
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

export function Stat({ label, value, money = true, tone }: { label: string; value: number; money?: boolean; tone?: 'good' | 'bad' }) {
  return (
    <div className="rounded-lg border bg-card p-3">
      <div className="text-sm text-muted-foreground">{label}</div>
      <div className={cn('text-xl font-semibold', tone === 'good' && 'text-success', tone === 'bad' && 'text-destructive')}>
        {money ? formatVnd(value) : value.toLocaleString('vi-VN')}
      </div>
    </div>
  )
}

export function Empty({ children }: { children: ReactNode }) {
  return <div className="rounded-lg border bg-card p-6 text-center text-sm text-muted-foreground">{children}</div>
}
