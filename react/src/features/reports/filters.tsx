import { useMemo, useState } from 'react'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import type { ItemGroup } from '@/api/types'
import { Select } from '@/shared/ui/page'
import { GroupSidebar } from '@/shared/ui/reportLayout'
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
 * Vẽ bằng GroupSidebar dùng chung (shared/ui/reportLayout) — đặt ở cột trái của ReportSplitLayout.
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
  const nodes = useMemo(() => flattenGroups(groups), [groups])
  const covered = useMemo(() => withDescendants(selected, groups), [selected, groups])
  const items = useMemo(
    () => nodes.map((n) => ({ key: n.group.code, label: n.group.name, code: n.group.code, depth: n.depth, path: n.path })),
    [nodes],
  )
  const roots = useMemo(() => nodes.filter((n) => n.depth === 0).map((n) => n.group.code), [nodes])
  return (
    <GroupSidebar
      title="Danh mục"
      items={items}
      selected={selected}
      onChange={onChange}
      allKeys={roots}
      implied={covered}
      summary={selected.size ? `${selected.size.toLocaleString('vi-VN')} nhóm đã chọn (gồm cả nhóm con: ${covered.size.toLocaleString('vi-VN')})` : 'Chưa chọn (tất cả)'}
      searchLabel="Tìm danh mục"
      searchPlaceholder="Tìm tên danh mục..."
      listLabel="Cây danh mục"
      emptyText="Chưa có nhóm hàng."
      loading={loading}
    />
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
export function SearchBox({ placeholder, onSearch, initialValue = '' }: { placeholder: string; onSearch: (q: string) => void; initialValue?: string }) {
  const [text, setText] = useState(initialValue)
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
