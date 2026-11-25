import { useMemo, useState } from 'react'
import { foldVietnamese } from '@tgs/pos-core'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Select } from '@/shared/ui/page'
import { KIND_LABEL, groupLabel, type ReportKind } from './salesFacts'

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

/** POS cũ: chỉ xem được dữ liệu chi nhánh đang mở (chi nhánh khác hiện nhưng không chọn được) — React hiện chi nhánh đang mở. */
export function BranchTag({ label }: { label: string }) {
  if (!label) return null
  return (
    <Badge variant="outline" title="Chỉ xem được dữ liệu của chi nhánh hiện tại">
      Chi nhánh: {label}
    </Badge>
  )
}

/**
 * Chọn danh mục như POS cũ (ô "Danh mục", chọn tất cả, tìm tên): chưa chọn nhóm nào = mọi nhóm. Module pos chỉ trả mã nhóm của mặt
 * hàng (Product.groupCode), chưa có tên / cây danh mục nên chọn theo mã nhóm, không chọn theo nhánh cây.
 */
export function GroupPicker({ groups, selected, onChange }: { groups: readonly string[]; selected: ReadonlySet<string>; onChange: (next: Set<string>) => void }) {
  const [q, setQ] = useState('')
  const shown = useMemo(() => {
    const needle = foldVietnamese(q.trim())
    return needle ? groups.filter((g) => foldVietnamese(groupLabel(g)).includes(needle)) : groups
  }, [groups, q])
  const allOn = groups.length > 0 && groups.every((g) => selected.has(g))
  const toggle = (g: string) => {
    const next = new Set(selected)
    if (next.has(g)) next.delete(g)
    else next.add(g)
    onChange(next)
  }
  return (
    <section aria-label="Danh mục" className="flex flex-col gap-2 rounded-lg border bg-card p-3">
      <div className="flex flex-wrap items-center gap-2">
        <h2 className="text-sm font-semibold">Danh mục</h2>
        <span className="text-sm text-muted-foreground">{selected.size ? `${selected.size.toLocaleString('vi-VN')} mục đã chọn` : 'Chưa chọn (tất cả)'}</span>
        <Input aria-label="Tìm danh mục" placeholder="Tìm tên danh mục..." className="ml-auto h-7 w-48 text-xs" value={q} onChange={(e) => setQ(e.target.value)} />
        <Button size="xs" variant="outline" aria-pressed={allOn} onClick={() => onChange(allOn ? new Set() : new Set(groups))}>
          {allOn ? 'Bỏ chọn tất cả' : 'Chọn tất cả'}
        </Button>
      </div>
      <div className="flex max-h-32 flex-wrap gap-1 overflow-auto">
        {shown.length === 0 && <span className="text-sm text-muted-foreground">{groups.length ? 'Không có danh mục khớp.' : 'Đang tải danh mục...'}</span>}
        {shown.map((g) => (
          <Button key={g || '_'} size="xs" variant={selected.has(g) ? 'default' : 'outline'} aria-pressed={selected.has(g)} onClick={() => toggle(g)}>
            {groupLabel(g)}
          </Button>
        ))}
      </div>
    </section>
  )
}

/** Chọn tháng + năm (năm nay và hai năm trước, như POS cũ). */
export function MonthYearSelect({ month, year, thisYear, onChange }: { month: number; year: number; thisYear: number; onChange: (month: number, year: number) => void }) {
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
