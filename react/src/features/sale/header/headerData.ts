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

// [2026-12-11 Võ Hoàng] NGHIEM-THU — NT-BH-118: kế toán phát hành hoá đơn (công tắc BH17) → menu đầu trang (pos-sidebar.php)
// bỏ mục "Kiểm tra gửi thuế" (khoá viettel_tax / trang pos-viettel-tax); khối, nhóm rỗng sau khi bỏ cũng ẩn. (đóng góp)
const isTaxItem = (i: HeaderMenuItem) => i.key === 'viettel_tax' || /pos-viettel-tax/.test(i.url)

export function withoutTaxMenu(d: PosHeaderData): PosHeaderData {
  const groups = d.groups
    .map((g) => ({ ...g, sections: g.sections.map((s) => ({ ...s, items: s.items.filter((i) => !isTaxItem(i)) })).filter((s) => s.items.length > 0) }))
    .filter((g) => g.sections.length > 0)
    // Cột thuế bỏ đi thì số cột mega-menu cũng bớt (bảng thu về đúng các cột còn lại, không chừa khoảng trống bên phải).
    .map((g) => (g.mega ? { ...g, cols: g.sections.length } : g))
  return { ...d, groups, promoted: d.promoted.filter((i) => !isTaxItem(i)) }
}

/**
 * [2026-12-11 Võ Hoàng] Số cột thật của bảng mega-menu (biến CSS --mega-cols quyết định bề rộng bảng): theo số khối đang có — cột bị ẩn
 * (vd Thuế khi kế toán phát hành hoá đơn) không chừa chỗ. Menu đủ cột (công tắc tắt) thì bằng đúng `cols` PHP gửi. (đóng góp)
 */
export function megaCols(g: HeaderMenuGroup): number {
  return Math.max(1, Math.min(g.cols || g.sections.length, g.sections.length))
}
