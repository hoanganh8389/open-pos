// [2026-11-25 Võ Hoàng] Dữ liệu khối đầu trang màn bán (logo, tên shop, menu chức năng, thẻ nhân viên) do vỏ WP gửi trong
// window.__POS_BOOT__.header — tgs_pos/includes/class-tgs-pos-react-shell.php::legacy_chrome, menu dựng bằng
// TGS_POS_Header_Menu::to_json (CHÍNH hàm partial pos-compact-menu.php của POS cũ dùng: cùng mục / thứ tự / nhãn của shop).

/** Một mục menu (trang con). */
export type HeaderMenuItem = {
  /** Khoá mục ở pos-sidebar.php (orders, stock_report…). */
  key: string
  label: string
  /** URL trang cũ, hoặc `#…` (vd #tgs-qr-config — modal màn cũ). */
  url: string
  /** Khoá biểu tượng (tgs_pos_render_sidebar_icon). */
  icon: string
  /** Chấm nháy "mới". */
  highlight: boolean
  /** Điều hướng thật (đổi cấu hình rồi về màn bán) thay vì mở tab. */
  navigate: boolean
  /** Thứ tự trong khối dropdown (biến CSS --pos-menu-item-index: hiệu ứng hiện lần lượt). */
  index: number
}

/** Một khối trong dropdown: tiêu đề (cột mega-menu, hoặc header tên nhóm) + mục. */
export type HeaderMenuSection = { title: string; items: HeaderMenuItem[] }

export type HeaderMenuGroup = {
  key: string
  label: string
  icon: string
  /** Có mục mới bên trong → nhóm đeo chấm báo. */
  highlight: boolean
  /** Chia cột (Báo cáo, Quỹ - Ngân hàng). */
  mega: boolean
  /** Số cột (biến CSS --mega-cols). */
  cols: number
  sections: HeaderMenuSection[]
}

export type PosHeaderData = {
  logoUrl: string
  storeName: string
  cashierName: string
  /** Hồ sơ WP (Đổi mật khẩu). */
  profileUrl: string
  /** Đăng xuất, quay về /pos. */
  logoutUrl: string
  groups: HeaderMenuGroup[]
  /** Mục đẩy thẳng ra thanh menu (hiện không có). */
  promoted: HeaderMenuItem[]
}

/** Khối đầu trang vỏ WP gửi; null khi không chạy trong vỏ WP (dev, e2e) — màn bán dùng thanh menu React (AppNav). */
export function headerData(): PosHeaderData | null {
  if (typeof window === 'undefined') return null
  const h = window.__POS_BOOT__?.header
  return h && Array.isArray(h.groups) ? h : null
}
