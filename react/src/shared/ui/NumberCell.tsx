import { useRef, useState, type KeyboardEvent } from 'react'
import { formatVnd, parseVnd } from '@tgs/pos-core'
import { Input } from '@/components/ui/input'
import { cn } from '@/lib/utils'

// Ô số sửa tại chỗ trong bảng: focus thì bôi đen để gõ đè, Enter / rời ô thì lưu, Esc thì trả lại số cũ.
// Số lẻ không cho phép (POS bán theo đơn vị nguyên); tiền hiển thị kiểu 1.234.567.
// [2026-12-23 11:00 PM Võ Hoàng] NGHIEM-THU — chốt 23/12 mục 8: ô số lượng đọc "0,3" / "0.3" là số lẻ — trước đây bỏ dấu thành 3.
// `decimals` = số chữ số lẻ cho phép (mặc định 0): gõ số lẻ ở ô không cho lẻ thì giữ số cũ, không đổi thành số nguyên khác (đóng góp)

type Props = {
  value: number | undefined
  onCommit: (value: number | undefined) => void
  /** money: hiển thị có dấu chấm ngăn cách. */
  format?: 'qty' | 'money' | 'percent'
  placeholder?: string
  disabled?: boolean
  className?: string
  /** Ô nhập trơn (không kiểu shadcn) — màn bán giống POS cũ dùng lớp CSS của màn cũ. */
  plain?: boolean
  'aria-label': string
  /** Ô số lượng: số chữ số lẻ cho phép (0 = chỉ số nguyên). Tiền / % không dùng. */
  decimals?: number
}

/** Số lượng gõ tay: dấu phẩy hoặc chấm là phần lẻ. Sai dạng hoặc lẻ quá `decimals` chữ số → null (giữ số cũ). */
export function parseQty(text: string, decimals = 0): number | null {
  const t = text.trim().replace(/\s/g, '')
  if (!/^-?\d+([.,]\d+)?$/.test(t)) return null
  const [, frac = ''] = t.split(/[.,]/)
  const significant = frac.replace(/0+$/, '')
  if (significant.length > decimals) return null
  return Number(t.replace(',', '.'))
}

const show = (v: number | undefined, format: Props['format']) =>
  v === undefined ? '' : format === 'money' ? formatVnd(v) : String(v).replace('.', ',')

export function NumberCell({ value, onCommit, format = 'qty', placeholder, disabled, className, plain, decimals = 0, ...rest }: Props) {
  const [draft, setDraft] = useState<string | null>(null)
  const skipCommit = useRef(false)
  const text = draft ?? show(value, format)

  function commit() {
    if (skipCommit.current) {
      skipCommit.current = false
      setDraft(null)
      return
    }
    if (draft === null) return
    const trimmed = draft.trim()
    const parsed = trimmed === '' ? undefined : format === 'qty' ? parseQty(trimmed, decimals) : parseVnd(trimmed)
    setDraft(null)
    if (parsed !== null && parsed !== value) onCommit(parsed)
  }

  function onKeyDown(e: KeyboardEvent<HTMLInputElement>) {
    // Enter chỉ rời ô, việc lưu để onBlur làm (gọi cả hai thì lưu hai lần vì state chưa kịp cập nhật).
    if (e.key === 'Enter') e.currentTarget.blur()
    else if (e.key === 'Escape') {
      skipCommit.current = true
      e.currentTarget.blur()
    }
  }

  if (plain)
    return (
      <input
        type="text"
        inputMode={decimals > 0 ? 'decimal' : 'numeric'}
        className={className}
        value={text}
        placeholder={placeholder}
        disabled={disabled}
        onFocus={(e) => e.currentTarget.select()}
        onChange={(e) => setDraft(e.target.value)}
        onBlur={commit}
        onKeyDown={onKeyDown}
        aria-label={rest['aria-label']}
      />
    )
  return (
    <Input
      inputMode={decimals > 0 ? 'decimal' : 'numeric'}
      className={cn('h-8 text-right', className)}
      value={text}
      placeholder={placeholder}
      disabled={disabled}
      onFocus={(e) => e.currentTarget.select()}
      onChange={(e) => setDraft(e.target.value)}
      onBlur={commit}
      onKeyDown={onKeyDown}
      aria-label={rest['aria-label']}
    />
  )
}
