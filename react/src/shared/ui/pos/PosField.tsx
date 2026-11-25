import type { ComponentProps, ReactNode } from 'react'
import { joinClasses } from './classes'

// Ô có nhãn của màn bán giống màn POS cũ: <div class="pos-compact-field"> + <label class="pos-compact-field__label"> + ô.
// Nhãn chỉ gắn `htmlFor` khi truyền vào (giữ đúng tên đọc được của ô như trước — kiểm thử tìm ô theo nhãn).

const FIELD_MODIFIERS = {
  'export-reason': 'pos-compact-field--export-reason',
  search: 'pos-compact-field--search',
  payment: 'pos-compact-field--payment',
  'sale-source': 'pos-compact-field--sale-source',
  /** Ô rộng hai cột trong lưới thông tin khách (Email) — pos-react-legacy.css. */
  wide: 'pos-compact-field--wide',
} as const

export type PosFieldModifier = keyof typeof FIELD_MODIFIERS

type PosFieldProps = ComponentProps<'div'> & {
  /** Nhãn đặt trên ô. Bỏ trống khi phần nhãn có cấu trúc riêng (dựng bằng PosLabel trong children). */
  label?: ReactNode
  htmlFor?: string
  modifier?: PosFieldModifier
}

export function PosField({ label, htmlFor, modifier, className, children, ...props }: PosFieldProps) {
  return (
    <div className={joinClasses('pos-compact-field', modifier && FIELD_MODIFIERS[modifier], className)} {...props}>
      {label !== undefined && <PosLabel htmlFor={htmlFor}>{label}</PosLabel>}
      {children}
    </div>
  )
}

export function PosLabel({ className, ...props }: ComponentProps<'label'>) {
  return <label className={joinClasses('pos-compact-field__label', className)} {...props} />
}
