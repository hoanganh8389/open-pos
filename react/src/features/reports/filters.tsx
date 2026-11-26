import { useMemo, useState } from 'react'
import { foldVietnamese } from '@tgs/pos-core'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import type { ItemGroup } from '@/api/types'
import { cn } from '@/lib/utils'
import { Section, Select } from '@/shared/ui/page'
import { KIND_LABEL, flattenGroups, withDescendants, type ReportKind } from './salesFacts'

// Ô lọc riêng của các báo cáo bán hàng: Loại báo cáo, chi nhánh đang xem, chọn danh mục (nhóm hàng), chọn tháng / năm.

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
 */
export function GroupPicker({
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
    <Section
      title="Danh mục"
      description={selected.size ? `${selected.size.toLocaleString('vi-VN')} nhóm đã chọn (gồm cả nhóm con: ${covered.size.toLocaleString('vi-VN')})` : 'Chưa chọn (tất cả)'}
      actions={
        <>
          <Input aria-label="Tìm danh mục" placeholder="Tìm tên danh mục..." className="h-7 w-48 text-xs" value={q} onChange={(e) => setQ(e.target.value)} />
          <Button size="xs" variant="outline" aria-pressed={allOn} onClick={() => onChange(allOn ? new Set() : new Set(roots))}>
            {allOn ? 'Bỏ chọn tất cả' : 'Chọn tất cả'}
          </Button>
        </>
      }
    >
      <ul aria-label="Cây danh mục" className="flex max-h-48 flex-col overflow-auto text-sm">
        {shown.length === 0 && (
          <li className="text-muted-foreground">{loading ? 'Đang tải danh mục...' : nodes.length ? 'Không có danh mục khớp.' : 'Chưa có nhóm hàng.'}</li>
        )}
        {shown.map((n) => {
          const on = selected.has(n.group.code)
          const implied = !on && covered.has(n.group.code)
          return (
            <li key={n.group.code} style={{ paddingLeft: `${n.depth * 1.25}rem` }}>
              <label className={cn('flex cursor-pointer items-center gap-2 rounded px-1 py-0.5 hover:bg-muted', implied && 'text-muted-foreground')}>
                <input type="checkbox" checked={on || implied} disabled={implied} onChange={() => toggle(n.group.code)} aria-label={n.path} />
                <span>{n.group.name}</span>
                <span className="font-mono text-xs text-muted-foreground">{n.group.code}</span>
                {implied && <span className="text-xs">(đã gồm theo nhóm cha)</span>}
              </label>
            </li>
          )
        })}
      </ul>
    </Section>
  )
}

/** Câu báo khoảng ngày sai, đặt cạnh ô ngày. */
export function RangeHint({ message }: { message: string | null }) {
  if (!message) return null
  return <span className="text-xs text-destructive">{message}</span>
}

/** Chọn tháng + năm (năm nay và hai năm trước, như POS cũ). */
export function MonthYearSelect({
  month,
  year,
  thisYear,
  onChange,
}: {
  month: number
  year: number
  thisYear: number
  onChange: (month: number, year: number) => void
}) {
  return (
    <>
      <Select aria-label="Chọn tháng" value={month} onChange={(e) => onChange(Number(e.target.value), year)}>
        {Array.from({ length: 12 }, (_, i) => i + 1).map((m) => (
          <option key={m} value={m}>
            Tháng {m}
          </option>
        ))}
      </Select>
      <Select aria-label="Chọn năm" value={year} onChange={(e) => onChange(month, Number(e.target.value))}>
        {[thisYear - 2, thisYear - 1, thisYear].map((y) => (
          <option key={y} value={y}>
            {y}
          </option>
        ))}
      </Select>
    </>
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
