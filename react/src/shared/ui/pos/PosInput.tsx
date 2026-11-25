import type { ComponentProps } from 'react'
import { joinClasses } from './classes'

// Ô nhập / ô chọn / ô ghi chú của màn bán giống màn POS cũ: đúng thẻ gốc + lớp CSS màn cũ, nhận mọi thuộc tính gốc (ref, id,
// aria-*, onKeyDown…). Không tự thêm type hay thuộc tính nào khác.

const INPUT_CLASSES = {
  default: 'pos-compact-input',
  /** Ô chỉ đọc có nút "Sửa" nằm trong (thông tin khách). */
  'inline-edit': 'pos-compact-input pos-compact-input--inline-edit',
  /** Ô tìm khách (F4). */
  'customer-search': 'pos-compact-input pos-compact-customer-search__input',
  /** Ô tìm sản phẩm lớn ở đầu màn (F2). */
  searchbox: 'pos-compact-searchbox__input',
} as const

export function PosInput({ variant = 'default', className, ...props }: ComponentProps<'input'> & { variant?: keyof typeof INPUT_CLASSES }) {
  return <input className={joinClasses(INPUT_CLASSES[variant], className)} {...props} />
}

const SELECT_CLASSES = {
  default: 'pos-compact-input',
  /** Ô chọn trong ô bảng hàng (ĐVT), trông như chữ. */
  cell: 'pos-compact-editable-select',
} as const

export function PosSelect({ variant = 'default', className, ...props }: ComponentProps<'select'> & { variant?: keyof typeof SELECT_CLASSES }) {
  return <select className={joinClasses(SELECT_CLASSES[variant], className)} {...props} />
}

const TEXTAREA_CLASSES = {
  default: 'pos-compact-textarea',
  /** Ô ghi chú mở rộng trong hộp thoại: cao 40% màn (pos-react-legacy.css). */
  expanded: 'pos-compact-textarea pos-compact-textarea--expanded',
} as const

export function PosTextarea({ variant = 'default', className, ...props }: ComponentProps<'textarea'> & { variant?: keyof typeof TEXTAREA_CLASSES }) {
  return <textarea className={joinClasses(TEXTAREA_CLASSES[variant], className)} {...props} />
}
