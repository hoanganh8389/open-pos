import { useMemo, useState, type ReactNode } from 'react'
import { foldVietnamese } from '@tgs/pos-core'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import type { ItemGroup } from '@/api/types'
import { cn } from '@/lib/utils'
import { Select } from '@/shared/ui/page'
import { KIND_LABEL, QUICK_RANGE_LABEL, flattenGroups, quickRange, withDescendants, type QuickRange, type ReportKind } from './salesFacts'

// Ô lọc riêng của các báo cáo bán hàng: Loại báo cáo, chi nhánh đang xem, cột trái danh mục (nhóm hàng), nút chọn nhanh khoảng ngày.

export function KindSelect({ value, onChange }: { value: ReportKind; onChange: (v: ReportKind) => void }) {
  return (
    <Select aria-label="Loại báo cáo" value={value} onChange={(e) => onChange(e.target.value as ReportKind)}>
      {(Object.keys(KIND_LABEL) as ReportKind[]).map((k) => (
        <option key={k} value={k}>
          {KIND_LABEL[k]}
        </option>
      ))}
    </Select>
  )
}

/**
 * POS cũ: chỉ xem được dữ liệu chi nhánh đang mở. React gửi chi nhánh đang mở (client.ts); xem chi nhánh khác cần quyền pos:report
 * (máy chủ trả 403 — phiếu NT-BH-043 Q10).
 */
export function BranchTag({ label }: { label: string }) {
  if (!label) return null
  return (
    <Badge variant="outline" className="ml-auto" title="Chỉ xem được dữ liệu của chi nhánh hiện tại">
      Chi nhánh: {label}
    </Badge>
  )
}

/**
 * Chọn danh mục dạng cây như POS cũ (ô "Danh mục", chọn tất cả, tìm tên): chưa chọn nhóm nào = mọi nhóm. Cây nhóm hàng của kế toán
 * (khung nhìn item_groups, NT-BH-043); chọn nhóm cha lấy cả nhóm con (con hiện "đã gồm", máy chủ cũng mở rộng như vậy).
 * Đặt ở cột trái của ReportSplitLayout: rộng cố định, cây cuộn riêng (bảng bên phải không bị đẩy xuống).
 */
export function CategorySidebar({
  groups,
  selected,
  onChange,
  loading,
}: {
  groups: readonly ItemGroup[]
  selected: ReadonlySet<string>
  onChange: (next: Set<string>) => void
  loading?: boolean
}) {
  const [q, setQ] = useState('')
  const nodes = useMemo(() => flattenGroups(groups), [groups])
  const covered = useMemo(() => withDescendants(selected, groups), [selected, groups])
  const shown = useMemo(() => {
    const needle = foldVietnamese(q.trim())
    return needle ? nodes.filter((n) => foldVietnamese(`${n.group.code} ${n.path}`).includes(needle)) : nodes
  }, [nodes, q])
  const roots = useMemo(() => nodes.filter((n) => n.depth === 0).map((n) => n.group.code), [nodes])
  const allOn = roots.length > 0 && roots.every((c) => selected.has(c))
  const toggle = (code: string) => {
    const next = new Set(selected)
    if (next.has(code)) next.delete(code)
    else next.add(code)
    onChange(next)
  }
  return (
    <aside aria-label="Danh mục" className="flex min-h-0 flex-col gap-2 rounded-lg border bg-card p-3 lg:sticky lg:top-3 lg:max-h-[calc(100vh-7rem)]">
      <div className="flex items-center gap-2">
        <h2 className="text-base font-semibold">Danh mục</h2>
        <Button size="xs" variant="outline" className="ml-auto" aria-pressed={allOn} onClick={() => onChange(allOn ? new Set() : new Set(roots))}>
          {allOn ? 'Bỏ chọn tất cả' : 'Chọn tất cả'}
        </Button>
      </div>
      <p className="text-xs text-muted-foreground">
        {selected.size ? `${selected.size.toLocaleString('vi-VN')} nhóm đã chọn (gồm cả nhóm con: ${covered.size.toLocaleString('vi-VN')})` : 'Chưa chọn (tất cả)'}
      </p>
      <Input aria-label="Tìm danh mục" placeholder="Tìm tên danh mục..." className="h-8 text-xs" value={q} onChange={(e) => setQ(e.target.value)} />
      <ul aria-label="Cây danh mục" className="flex max-h-72 min-h-0 flex-1 flex-col overflow-auto text-sm lg:max-h-none">
        {shown.length === 0 && (
          <li className="text-muted-foreground">{loading ? 'Đang tải danh mục...' : nodes.length ? 'Không có danh mục khớp.' : 'Chưa có nhóm hàng.'}</li>
        )}
        {shown.map((n) => {
          const on = selected.has(n.group.code)
          const implied = !on && covered.has(n.group.code)
          return (
            <li key={n.group.code} style={{ paddingLeft: `${n.depth * 1}rem` }}>
              <label
                title={implied ? `${n.path} (đã gồm theo nhóm cha)` : n.path}
                className={cn('flex cursor-pointer items-start gap-2 rounded px-1 py-0.5 hover:bg-muted', implied && 'text-muted-foreground')}
              >
                <input type="checkbox" className="mt-1" checked={on || implied} disabled={implied} onChange={() => toggle(n.group.code)} aria-label={n.path} />
                <span className="min-w-0 break-words">
                  {n.group.name} <span className="font-mono text-xs text-muted-foreground">{n.group.code}</span>
                  {implied && <span className="text-xs"> (đã gồm)</span>}
                </span>
              </label>
            </li>
          )
        })}
      </ul>
    </aside>
  )
}

/**
 * Bố cục báo cáo có lọc danh mục (Doanh số theo ngày, Bán hàng theo danh mục): danh mục ở cột trái rộng cố định, bảng ở cột phải
 * chiếm phần còn lại. Màn hẹp (< 1024px) thì danh mục nằm trên bảng.
 */
export function ReportSplitLayout({ sidebar, children }: { sidebar: ReactNode; children: ReactNode }) {
  return (
    <div data-testid="report-split" className="grid items-start gap-3 lg:grid-cols-[17rem_minmax(0,1fr)] 2xl:grid-cols-[19rem_minmax(0,1fr)]">
      {sidebar}
      <div className="min-w-0">{children}</div>
    </div>
  )
}

/** Câu báo khoảng ngày sai, đặt cạnh ô ngày. */
export function RangeHint({ message }: { message: string | null }) {
  if (!message) return null
  return <span className="text-xs text-destructive">{message}</span>
}

/** Nút chọn nhanh khoảng ngày (Hôm nay / 7 ngày / Tháng này / Tháng trước); nút đang khớp khoảng đã chọn ở trạng thái bấm. */
export function QuickRangeButtons({ from, to, today, onChange }: { from: string; to: string; today: string; onChange: (from: string, to: string) => void }) {
  return (
    <div role="group" aria-label="Chọn nhanh khoảng ngày" className="flex flex-wrap items-center gap-1">
      {(Object.keys(QUICK_RANGE_LABEL) as QuickRange[]).map((k) => {
        const r = quickRange(k, today)
        const on = r.from === from && r.to === to
        return (
          <Button key={k} size="sm" variant={on ? 'secondary' : 'outline'} aria-pressed={on} onClick={() => onChange(r.from, r.to)}>
            {QUICK_RANGE_LABEL[k]}
          </Button>
        )
      })}
    </div>
  )
}

/** Ô tìm của báo cáo chia trang (máy chủ tìm trên cả khoảng lọc): gõ rồi Enter hoặc bấm Tìm. */
export function SearchBox({ placeholder, onSearch }: { placeholder: string; onSearch: (q: string) => void }) {
  const [text, setText] = useState('')
  return (
    <form
      role="search"
      className="flex items-center gap-1"
      onSubmit={(e) => {
        e.preventDefault()
        onSearch(text.trim())
      }}
    >
      <Input aria-label="Tìm trong báo cáo" placeholder={placeholder} className="h-8 w-56" value={text} onChange={(e) => setText(e.target.value)} />
      <Button size="sm" variant="outline" type="submit">
        Tìm
      </Button>
    </form>
  )
}
