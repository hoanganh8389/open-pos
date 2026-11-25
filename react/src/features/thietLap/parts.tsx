// [2026-11-25 Võ Hoàng] Mảnh giao diện dùng chung của 2 màn đăng ký max: thanh tab, nhãn trạng thái (đóng góp)
import type { ReactNode } from 'react'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { statusTone } from './thietLap'

export type TabDef<T extends string> = { key: T; label: ReactNode; hidden?: boolean }

/** Thanh tab (Danh sách phiếu / Tạo phiếu / Rà soát phiếu) — như .pos-tabs trang cũ. */
export function TabBar<T extends string>({ tabs, value, onChange }: { tabs: TabDef<T>[]; value: T; onChange: (t: T) => void }) {
  return (
    <div role="tablist" aria-label="Phần của màn" className="flex flex-wrap gap-1 border-b">
      {tabs
        .filter((t) => !t.hidden)
        .map((t) => (
          <Button
            key={t.key}
            role="tab"
            aria-selected={value === t.key}
            size="sm"
            variant={value === t.key ? 'secondary' : 'ghost'}
            className="rounded-b-none"
            onClick={() => onChange(t.key)}
          >
            {t.label}
          </Button>
        ))}
    </div>
  )
}

export function StatusBadge({ status, label }: { status: string; label?: string | null }) {
  return <Badge variant={statusTone(status)}>{label || status}</Badge>
}
