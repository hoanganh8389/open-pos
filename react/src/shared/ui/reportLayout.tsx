// [2026-12-02 Võ Hoàng] Bố cục báo cáo 2 cột dùng chung: nhóm hàng / danh mục ở cột trái, bảng ở cột phải (đóng góp)
// Trước nằm ở features/reports/filters.tsx (Doanh số theo ngày, Bán hàng theo danh mục); nay chuyển ra đây để Báo cáo tồn kho dùng lại —
// một component, sửa một chỗ là mọi màn báo cáo đổi theo.
import { useMemo, useState, type ReactNode } from 'react'
import { foldVietnamese } from '@tgs/pos-core'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { cn } from '@/lib/utils'

/**
 * Bố cục báo cáo có lọc nhóm: cột trái rộng cố định (GroupSidebar), bảng ở cột phải chiếm phần còn lại. Màn hẹp (< 1024px) thì cột
 * trái nằm trên bảng.
 */
export function ReportSplitLayout({ sidebar, children }: { sidebar: ReactNode; children: ReactNode }) {
  return (
    <div data-testid="report-split" className="grid items-start gap-3 lg:grid-cols-[17rem_minmax(0,1fr)] 2xl:grid-cols-[19rem_minmax(0,1fr)]">
      {sidebar}
      <div className="min-w-0 space-y-3">{children}</div>
    </div>
  )
}

/** Một dòng của cột nhóm: `key` là giá trị chọn; `depth` thụt lề theo cây; `code` (mã, chữ đơn cách) / `count` (số mã) hiện kèm tên. */
export type GroupSidebarItem = {
  key: string
  label: string
  depth?: number
  code?: string
  count?: number
  /** Đường dẫn nhóm (hiện khi rê chuột, dùng để tìm). */
  path?: string
  /** Tên ô chọn cho trình đọc màn hình / test; mặc định = path hoặc label. */
  ariaLabel?: string
}

/**
 * Cột trái chọn nhóm (chọn nhiều, tìm tên, chọn tất cả). Chưa chọn nhóm nào = mọi nhóm. `implied` = nhóm được gồm theo nhóm cha (hiện
 * "đã gồm", không bấm được). Cây cuộn riêng, bảng bên phải không bị đẩy xuống.
 */
export function GroupSidebar({
  title,
  items,
  selected,
  onChange,
  allKeys,
  implied,
  summary,
  searchLabel,
  searchPlaceholder,
  listLabel,
  emptyText,
  loading,
}: {
  title: string
  items: readonly GroupSidebarItem[]
  selected: ReadonlySet<string>
  onChange: (next: Set<string>) => void
  /** Các khoá "Chọn tất cả" bật lên (vd chỉ nhóm gốc của cây). Mặc định mọi dòng. */
  allKeys?: readonly string[]
  implied?: ReadonlySet<string>
  summary: ReactNode
  searchLabel: string
  searchPlaceholder: string
  listLabel: string
  emptyText: string
  loading?: boolean
}) {
  const [q, setQ] = useState('')
  const shown = useMemo(() => {
    const needle = foldVietnamese(q.trim())
    return needle ? items.filter((n) => foldVietnamese(`${n.code ?? ''} ${n.path || n.label} ${n.label}`).includes(needle)) : items
  }, [items, q])
  const all = useMemo(() => allKeys ?? items.map((n) => n.key), [allKeys, items])
  const allOn = all.length > 0 && all.every((c) => selected.has(c))
  const toggle = (key: string) => {
    const next = new Set(selected)
    if (next.has(key)) next.delete(key)
    else next.add(key)
    onChange(next)
  }
  return (
    <aside aria-label={title} className="flex min-h-0 flex-col gap-2 rounded-lg border bg-card p-3 lg:sticky lg:top-3 lg:max-h-[calc(100vh-7rem)]">
      <div className="flex items-center gap-2">
        <h2 className="text-base font-semibold">{title}</h2>
        <Button size="xs" variant="outline" className="ml-auto" aria-pressed={allOn} disabled={!all.length}
          onClick={() => onChange(allOn ? new Set() : new Set(all))}>
          {allOn ? 'Bỏ chọn tất cả' : 'Chọn tất cả'}
        </Button>
      </div>
      <p className="text-xs text-muted-foreground">{summary}</p>
      <Input aria-label={searchLabel} placeholder={searchPlaceholder} className="h-8 text-xs" value={q} onChange={(e) => setQ(e.target.value)} />
      <ul aria-label={listLabel} className="flex max-h-72 min-h-0 flex-1 flex-col overflow-auto text-sm lg:max-h-none">
        {shown.length === 0 && (
          <li className="text-muted-foreground">{loading ? 'Đang tải...' : items.length ? 'Không có nhóm khớp.' : emptyText}</li>
        )}
        {shown.map((n) => {
          const on = selected.has(n.key)
          const inherited = !on && !!implied?.has(n.key)
          const path = n.path || n.label
          return (
            <li key={n.key} style={{ paddingLeft: `${(n.depth ?? 0) * 1}rem` }}>
              <label
                title={inherited ? `${path} (đã gồm theo nhóm cha)` : path}
                className={cn('flex cursor-pointer items-start gap-2 rounded px-1 py-0.5 hover:bg-muted', inherited && 'text-muted-foreground')}
              >
                <input type="checkbox" className="mt-1" checked={on || inherited} disabled={inherited} onChange={() => toggle(n.key)}
                  aria-label={n.ariaLabel ?? path} />
                <span className="min-w-0 break-words">
                  {n.label}
                  {n.code && <span className="font-mono text-xs text-muted-foreground"> {n.code}</span>}
                  {n.count !== undefined && <span className="text-xs text-muted-foreground"> ({n.count.toLocaleString('vi-VN')})</span>}
                  {inherited && <span className="text-xs"> (đã gồm)</span>}
                </span>
              </label>
            </li>
          )
        })}
      </ul>
    </aside>
  )
}
