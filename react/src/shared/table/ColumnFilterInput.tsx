import { Input } from '@/components/ui/input'
import { Select } from '@/shared/ui/page'

// Ô lọc ở hàng dưới tiêu đề bảng (POS cũ: input.column-filter / select.column-filter).

export function ColumnFilterInput({ label, value, onChange, placeholder }: { label: string; value?: string; onChange: (v: string) => void; placeholder?: string }) {
  return (
    <Input
      aria-label={label}
      placeholder={placeholder ?? 'Lọc…'}
      className="h-7 min-w-16 px-1.5 text-xs font-normal"
      value={value ?? ''}
      onChange={(e) => onChange(e.target.value)}
    />
  )
}

export function ColumnFilterSelect({ label, value, options, onChange }: { label: string; value?: string; options: readonly string[]; onChange: (v: string) => void }) {
  return (
    <Select aria-label={label} className="h-7 w-full min-w-20 px-1 text-xs font-normal" value={value ?? ''} onChange={(e) => onChange(e.target.value)}>
      <option value="">Tất cả</option>
      {options.map((o) => (
        <option key={o} value={o}>
          {o}
        </option>
      ))}
    </Select>
  )
}
