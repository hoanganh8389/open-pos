import type { ComponentProps } from 'react'
import { joinClasses } from './classes'

// Nút của màn bán giống màn POS cũ: vẽ đúng <button> + lớp CSS màn cũ (src/assets/css/pos-*.css). Mỗi kiểu nút là một tổ hợp lớp
// có sẵn của màn cũ; lớp chỉ khai ở đây, màn bán chọn theo tên kiểu. Mặc định type="button" (không gửi form).

const BUTTON_CLASSES = {
  /** Nút menu thường. */
  menu: 'pos-compact-menu__btn',
  'menu-light': 'pos-compact-menu__btn pos-compact-menu__btn--light',
  'menu-danger': 'pos-compact-menu__btn pos-compact-menu__btn--danger',
  /** Nút Khuyến mãi khi hoá đơn có khuyến mãi (nền nổi bật). */
  'menu-promo': 'pos-compact-menu__btn pos-compact-menu__btn--light pos-compact-promo-trigger',
  /** [2026-11-25 Võ Hoàng] Thanh menu đầu trang: nút mở nhóm, mục trong dropdown, mục đẩy ra thanh. */
  'menu-toggle': 'pos-compact-menu__btn pos-compact-menu__group-toggle',
  'menu-child': 'pos-compact-menu__btn pos-compact-menu__btn--child',
  'menu-promoted': 'pos-compact-menu__btn pos-compact-menu__btn--promoted',
  /** Ba nút tra cứu khách dưới ô tìm khách. */
  'customer-action': 'pos-compact-menu__btn pos-compact-customer-action',
  /** Nút Thanh toán lớn ở khung thanh toán. */
  submit: 'pos-compact-submit',
  /** Nút trong dải cảnh báo (Gửi lại, Bán dự phòng). */
  'banner-action': 'pos-gift-approval-banner__cta',
  /** Nút "Bỏ phần hoàn" ở dải đổi hàng. */
  'exchange-drop': 'pos-exchange-banner__drop',
  /** Nút "Sửa" nằm trong ô thông tin khách. */
  'field-edit': 'pos-compact-field__edit-btn',
  /** Nút chữ nhỏ cạnh nhãn (+ Thêm khách). */
  'label-link': 'pos-compact-customer-add',
  /** Nút Thu gọn / Mở rộng khung thanh toán. */
  'pay-tool': 'pos-pay-tool',
  /** Nút Mở rộng ô ghi chú. */
  'note-expand': 'pos-compact-note-expand',
  /** Ba nút dưới bảng gợi ý sản phẩm (Chọn / Chọn và thoát / Thoát). */
  'search-primary': 'pos-compact-search-action-btn pos-compact-search-action-btn--primary',
  'search-success': 'pos-compact-search-action-btn pos-compact-search-action-btn--success',
  'search-danger': 'pos-compact-search-action-btn pos-compact-search-action-btn--danger',
  /** Nút trong danh sách tìm khách (Khách lẻ, + Tạo khách, Dùng khách mới). */
  'dropdown-action': 'pos-compact-customer-dropdown__action',
  'dropdown-action-primary': 'pos-compact-customer-dropdown__action pos-compact-customer-dropdown__action--primary',
  /** Tab hoá đơn (Hóa đơn 1, 2…). `active` → is-active. */
  'invoice-tab': 'pos-compact-tab',
  'invoice-tab-add': 'pos-compact-tab pos-compact-tab--add',
  /** Nút Toàn cảnh. `active` → is-on. */
  focus: 'pos-compact-focus-btn',
  /** Nút "Đóng tất cả" ở thanh tab trang. */
  'page-tabs-action': 'pos-page-tabs__action',
  /** Nút mở danh sách chọn, trông như ô nhập (Lý do xuất). */
  'select-trigger': 'pos-compact-input pos-export-reason__trigger',
  /** Dòng trong danh sách chọn. `active` → is-highlighted. */
  'list-item': 'pos-export-reason__item',
} as const

export type PosButtonVariant = keyof typeof BUTTON_CLASSES

const ACTIVE_CLASS: Partial<Record<PosButtonVariant, string>> = {
  'invoice-tab': 'is-active',
  focus: 'is-on',
  'list-item': 'is-highlighted',
}

type PosButtonProps = ComponentProps<'button'> & {
  variant: PosButtonVariant
  /** Đang chọn / đang bật — lớp trạng thái tuỳ kiểu nút (is-active, is-on, is-highlighted). */
  active?: boolean
}

export function PosButton({ variant, active, className, type = 'button', ...props }: PosButtonProps) {
  return <button type={type} className={joinClasses(BUTTON_CLASSES[variant], active && ACTIVE_CLASS[variant], className)} {...props} />
}

// Nút chỉ có biểu tượng / ký tự (−, +, ×, quả địa cầu): bắt buộc `title` hoặc `aria-label` để có tên đọc được.
const ICON_BUTTON_CLASSES = {
  'qty-step': 'pos-compact-qty-step',
  'row-remove': 'pos-compact-row-remove',
  'search-globe': 'pos-compact-customer-search__globe',
  'search-clear': 'pos-compact-customer-search__clear',
  'page-tab-close': 'pos-page-tab__close',
} as const

export type PosIconButtonVariant = keyof typeof ICON_BUTTON_CLASSES

type PosIconButtonProps = ComponentProps<'button'> & { variant: PosIconButtonVariant } & ({ title: string } | { 'aria-label': string })

export function PosIconButton({ variant, className, type = 'button', ...props }: PosIconButtonProps) {
  return <button type={type} className={joinClasses(ICON_BUTTON_CLASSES[variant], className)} {...props} />
}
