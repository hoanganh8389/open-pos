import { useRef, useState, type KeyboardEvent } from 'react'
import { formatVnd, parseVnd } from '@tgs/pos-core'
import { Input } from '@/components/ui/input'
import { cn } from '@/lib/utils'

// Ô số sửa tại chỗ trong bảng: focus thì bôi đen để gõ đè, Enter / rời ô thì lưu, Esc thì trả lại số cũ.
// Số lẻ không cho phép (POS bán theo đơn vị nguyên); tiền hiển thị kiểu 1.234.567.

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
}

const show = (v: number | undefined, format: Props['format']) =>
  v === undefined ? '' : format === 'money' ? formatVnd(v) : String(v)

export function NumberCell({ value, onCommit, format = 'qty', placeholder, disabled, className, plain, ...rest }: Props) {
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
    const parsed = trimmed === '' ? undefined : parseVnd(trimmed)
    setDraft(null)
    if (parsed !== null && parsed !== value) onCommit(parsed)
  }

  function onKeyDown(e: KeyboardEvent<HTMLInputElement>) {
    // Enter chỉ rời ô, việc lưu để onBlur làm (gọi cả hai thì lưu hai lần vì state chưa kịp cập nhật).
    if (e.key === 'Enter') {
      // Blur can focus a dialog textarea before the browser inserts the newline.
      e.preventDefault()
      e.currentTarget.blur()
    }
    else if (e.key === 'Escape') {
      skipCommit.current = true
      e.currentTarget.blur()
    }
  }

  if (plain)
    return (
      <input
        type="text"
        inputMode="numeric"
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
      inputMode="numeric"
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
