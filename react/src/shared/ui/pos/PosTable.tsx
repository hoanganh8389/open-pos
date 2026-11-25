import type { ComponentProps } from 'react'
import { joinClasses } from './classes'

// Bảng của màn bán giống màn POS cũ (bảng hàng, dòng Tổng hợp, bảng gợi ý sản phẩm): đúng <table> + lớp CSS màn cũ.
// Hàng / ô (thead, tr, th, td) vẫn là thẻ gốc: chúng không mang lớp kiểu dáng chung, chỉ có data-* riêng của từng cột.

const TABLE_CLASSES = {
  default: 'pos-compact-table',
  /** Bảng một dòng Tổng hợp dưới bảng hàng. */
  footer: 'pos-compact-table pos-compact-table--footer',
  /** Bảng gợi ý của ô tìm sản phẩm. */
  search: 'pos-compact-table pos-compact-table--search',
} as const

export function PosTable({ variant = 'default', className, ...props }: ComponentProps<'table'> & { variant?: keyof typeof TABLE_CLASSES }) {
  return <table className={joinClasses(TABLE_CLASSES[variant], className)} {...props} />
}

const WRAP_CLASSES = {
  default: 'pos-compact-table-wrap',
  footer: 'pos-compact-table-footer-wrap',
} as const

/** Khung cuộn bọc bảng. */
export function PosTableWrap({ variant = 'default', className, ...props }: ComponentProps<'div'> & { variant?: keyof typeof WRAP_CLASSES }) {
  return <div className={joinClasses(WRAP_CLASSES[variant], className)} {...props} />
}

/** Ô báo "chưa có / không thấy" chiếm cả dòng. */
export function PosTableEmptyCell({ className, ...props }: ComponentProps<'td'>) {
  return <td className={joinClasses('pos-compact-table__empty', className)} {...props} />
}
