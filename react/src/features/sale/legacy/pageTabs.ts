import { createContext, useContext, useSyncExternalStore } from 'react'

// Thanh tab trang con trên màn bán (16/11/2026, câu H1 — làm theo đề xuất): như màn POS cũ (pos-layout-tailwind.php, "THANH
// TAB"), nhân viên ở MỘT màn — mở trang con từ menu thành tab ngay trong lưới màn bán, giỏ hàng nằm sẵn phía sau không dỡ.
// "Bán hàng" là tab gốc, luôn có, không phải khung. Tab ghim (Quản lý giao dịch thanh toán) đứng đầu, không đóng được. Tối đa
// 10 tab; chạm trần thì bỏ tab cũ nhất không ghim và không đang xem. Trang đã có màn React mở thẳng component (route); trang
// chưa làm lại mở trang cũ trong iframe (?compact_embed=1). Tab đã mở giữ nguyên (ẩn / hiện), bộ lọc đang đặt không mất.

export const SALES_TAB = '__sales__'
export const TAB_MAX = 10

/** Màn React thay trang cũ — khớp TGS_POS_React_Shell::LEGACY_ROUTES ở tgs_pos (theo slug trang cũ). */
export const REACT_ROUTE_BY_SLUG: Record<string, ReactRoute> = {
  'pos-orders': 'orders',
  'pos-customers': 'customers',
  'pos-return-history': 'returns',
  'pos-customer-lookup': 'customer-lookup',
  'pos-dashboard': 'overview',
  'pos-sales-report': 'sales-report',
  'pos-sales-summary': 'sales-summary',
  'pos-sales-collection-report': 'sales-collection',
  'pos-category-sales-report': 'category-sales',
  'pos-daily-sales-report': 'daily-sales',
  // [2026-11-25 Võ Hoàng] chính sách bán hàng (Core), sổ CSKH, nhật ký, cài đặt, giao diện bán hàng, đào tạo
  'pos-selling-policies': 'selling-policies',
  'pos-cskh-log': 'cskh-log',
  'pos-activity-log': 'activity-log',
  'pos-settings': 'settings',
  'pos-shop-theme': 'shop-theme',
  'pos-training': 'training',
  'pos-vietinbank-transactions': 'payments', // [2026-11-25 Võ Hoàng] tab ghim Quản lý giao dịch thanh toán
  'pos-viettel-tax': 'einvoice-status', // [2026-11-25 Võ Hoàng] Kiểm tra gửi thuế
  // [2026-11-25 Võ Hoàng] kho: phiếu chuyển kho, đề nghị chuyển kho, báo cáo chuyển kho nội bộ
  'pos-internal-transfers': 'internal-transfers',
  'pos-transfer-request': 'internal-transfers', // [2026-12-02 Võ Hoàng] gộp vào màn "Chuyển kho" — cùng một tab với pos-internal-transfers
  'pos-internal-transfer-report': 'internal-transfer-report',
  // [2026-11-25 Võ Hoàng] quỹ: sổ quỹ két, phiếu chuyển tiền (danh sách + tạo / sửa)
  'pos-cash-fund': 'cash-fund',
  'pos-money-transfer': 'money-transfer',
  'pos-money-transfer-create': 'money-transfer-create',
  // [2026-11-25 Võ Hoàng] kho: báo cáo tồn kho, sổ kho theo mặt hàng, thẻ kho chi tiết, phiếu xuất điều chỉnh
  'pos-stock-report': 'stock-report',
  'pos-stock-ledger': 'stock-ledger',
  'pos-stock-card': 'stock-card',
  'pos-adjustment-export': 'adjustment-export',
  'pos-adjustment-export-create': 'adjustment-export',
  // [2026-11-25 Võ Hoàng] thiết lập: đăng ký max hàng có sẵn / hàng mới, sắp xếp kệ kiểm kho
  'pos-stock-max-existing': 'stock-max-existing',
  'pos-stock-max-new': 'stock-max-new',
  'pos-shelf-layout': 'shelf-layout',
  'pos-transfer-request-create': 'transfer-request-form', // [2026-11-25 Võ Hoàng] tạo / sửa đề nghị chuyển kho
  // [2026-12-31 Võ Hoàng] Màn React không có trang cũ: mục menu trỏ thẳng /pos/local-sync (slug cuối = route) — hộp thư + đối soát shop local
  'local-sync': 'local-sync',
}
export type ReactRoute = 'orders' | 'customers' | 'returns' | 'customer-lookup' | 'overview' | 'shift'
  | 'sales-report' | 'sales-summary' | 'sales-collection' | 'category-sales' | 'daily-sales'
  | 'selling-policies' | 'cskh-log' | 'activity-log' | 'settings' | 'shop-theme' | 'training'
  | 'payments' | 'einvoice-status' | 'qr-config'
  | 'internal-transfers' | 'transfer-log' | 'transfer-requests' | 'internal-transfer-report' // [2026-11-25 Võ Hoàng] kho
  | 'cash-fund' | 'money-transfer' | 'money-transfer-create' // [2026-11-25 Võ Hoàng] quỹ
  | 'stock-report' | 'stock-ledger' | 'stock-card' | 'adjustment-export'
  | 'stock-max-existing' | 'stock-max-new' | 'shelf-layout' // [2026-11-25 Võ Hoàng] thiết lập
  | 'transfer-request-form' // [2026-11-25 Võ Hoàng] tạo / sửa đề nghị chuyển kho
  | 'online-orders' // [2026-12-10 Võ Hoàng] NT-BH-109 đơn online chờ (tab ghim)
  | 'local-sync' // [2026-12-31 Võ Hoàng] hộp thư + đối soát shop local

/** Mục menu không phải trang (url là `#…`) nhưng có màn React — vd "Cấu hình QR và bill bán hàng" (#tgs-qr-config, modal màn cũ). */
export const REACT_ROUTE_BY_HASH: Record<string, ReactRoute> = {
  '#tgs-qr-config': 'qr-config', // [2026-11-25 Võ Hoàng]
  // [2026-11-25 Võ Hoàng] Trang + `#…` (khoá `<slug>#<hash>`): mục menu "Nhật ký thay đổi" = pos-internal-transfers#nhat-ky.
  'pos-internal-transfers#nhat-ky': 'transfer-log',
}

export type PageTab = {
  id: string
  label: string
  /** Khoá chống mở trùng: route React (`react:orders`, có tham số thì `react:<route>:<tham số>`) hoặc URL trang cũ. */
  key: string
  route?: ReactRoute
  /** [2026-11-25 Võ Hoàng] Tham số riêng của tab màn React (vd phiếu đang sửa) — mỗi tham số một tab. */
  param?: string
  search?: string
  url?: string
  pinned: boolean
}
export type TabsState = { tabs: PageTab[]; active: string }
export type TabTarget = { route: ReactRoute; param?: string; search?: string } | { url: string }

const tabKey = (t: TabTarget) => ('route' in t ? `react:${t.route}${t.param ? `:${t.param}` : ''}${t.search ? `?${t.search}` : ''}` : t.url)

/**
 * [2026-11-25 Võ Hoàng] Màn React mở nhiều tab theo tham số lấy từ URL trang cũ. Form đề nghị chuyển kho: mỗi phiếu sửa một tab
 * (?edit_po_id=…), phiếu mới chung một tab "new".
 */
const ROUTE_PARAM: Partial<Record<ReactRoute, (u: URL) => string>> = {
  'money-transfer-create': (u) => u.searchParams.get('edit_ct_id') ?? '',
  'transfer-request-form': (u) => {
    const id = u.searchParams.get('edit_po_id')
    if (!id || id === '0') return 'new'
    return id === 'new' ? 'invalid' : id
  },
}

const DATE_FILTERS = ['from', 'to']
const LINK_FILTERS: Partial<Record<ReactRoute, readonly string[]>> = {
  'sales-report': [...DATE_FILTERS, 'phone'],
  'sales-summary': DATE_FILTERS,
  'sales-collection': DATE_FILTERS,
  'category-sales': DATE_FILTERS,
  'daily-sales': DATE_FILTERS,
  'internal-transfer-report': [...DATE_FILTERS, 'direction', 'status'],
  'stock-ledger': DATE_FILTERS,
  'stock-card': [...DATE_FILTERS, 'sku'],
}

function tabSearch(route: ReactRoute, params: URLSearchParams) {
  const search = new URLSearchParams()
  for (const key of LINK_FILTERS[route] ?? []) {
    const value = params.get(key)
    if (value !== null) search.set(key, value)
  }
  return search.toString()
}

/** Trang cũ → tab: slug có màn React thì mở màn React, không thì iframe trang cũ (thêm compact_embed=1). */
export function tabTarget(rawUrl: string, origin = 'http://localhost'): TabTarget | null {
  if (!rawUrl || rawUrl === '#' || rawUrl.startsWith('#')) return null
  let u: URL
  try {
    u = new URL(rawUrl, origin)
  } catch {
    return null
  }
  const slug = u.pathname.replace(/\/+$/, '').split('/').pop() ?? ''
  const route = REACT_ROUTE_BY_HASH[`${slug}${u.hash}`] ?? REACT_ROUTE_BY_SLUG[slug]
  if (route) {
    const param = ROUTE_PARAM[route]?.(u)
    const search = tabSearch(route, u.searchParams)
    return { route, ...(param && { param }), ...(search && { search }) }
  }
  u.searchParams.set('compact_embed', '1')
  return { url: u.origin === origin ? `${u.pathname}${u.search}${u.hash}` : u.toString() }
}

let seq = 0
const newId = () => `tab${Date.now().toString(36)}${(++seq).toString(36)}`
const pinnedCount = (tabs: readonly PageTab[]) => tabs.filter((t) => t.pinned).length

export function addPinned(s: TabsState, label: string, target: TabTarget): TabsState {
  const key = tabKey(target)
  if (s.tabs.some((t) => t.key === key)) return s
  const tab: PageTab = { id: newId(), label, key, pinned: true, ...target }
  const tabs = [...s.tabs]
  tabs.splice(pinnedCount(tabs), 0, tab)
  return { ...s, tabs }
}

/** `keep`: tab không được tự bỏ khi chạm trần (vd form còn thay đổi chưa lưu). */
export function openTab(s: TabsState, label: string, target: TabTarget, keep: (id: string) => boolean = () => false): TabsState {
  const key = tabKey(target)
  const found = s.tabs.find((t) => t.key === key)
  if (found) return { ...s, active: found.id }
  let tabs = s.tabs
  if (tabs.length >= TAB_MAX) {
    const victim = tabs.find((t) => !t.pinned && t.id !== s.active && !keep(t.id))
    if (victim) tabs = tabs.filter((t) => t !== victim)
  }
  const tab: PageTab = { id: newId(), label, key, pinned: false, ...target }
  return { tabs: [...tabs, tab], active: tab.id }
}

export function closeTab(s: TabsState, id: string): TabsState {
  const i = s.tabs.findIndex((t) => t.id === id)
  if (i < 0 || s.tabs[i]!.pinned) return s
  const tabs = s.tabs.filter((t) => t.id !== id)
  if (s.active !== id) return { ...s, tabs }
  // Đóng tab đang xem → sang tab liền kề, hết thì về Bán hàng.
  const next = tabs[i - 1] ?? tabs[i]
  return { tabs, active: next ? next.id : SALES_TAB }
}

/** Đóng mọi trang, giữ Bán hàng và tab ghim. */
export function closeAll(s: TabsState): TabsState {
  const tabs = s.tabs.filter((t) => t.pinned)
  return { tabs, active: tabs.some((t) => t.id === s.active) ? s.active : SALES_TAB }
}

/** Kéo thả đổi chỗ: tab ghim đứng yên ở đầu; tab thường không chen vào cụm ghim. */
export function moveTab(s: TabsState, dragId: string, dropId: string): TabsState {
  if (dragId === dropId) return s
  const from = s.tabs.findIndex((t) => t.id === dragId)
  if (from < 0 || s.tabs[from]!.pinned) return s
  const tabs = [...s.tabs]
  const [moved] = tabs.splice(from, 1)
  const min = pinnedCount(tabs)
  let to = dropId === SALES_TAB ? min : tabs.findIndex((t) => t.id === dropId)
  if (to < 0) to = tabs.length
  if (to < min) to = min
  tabs.splice(to, 0, moved!)
  return { ...s, tabs }
}

// ── Kho trạng thái dùng chung (thanh tab ở đầu trang + khung nội dung ở lưới màn bán) ──
let state: TabsState = { tabs: [], active: SALES_TAB }
const listeners = new Set<() => void>()
/** [2026-11-25 Võ Hoàng] Tab có thay đổi chưa lưu (trang con tự báo): đóng thì hỏi lại, chạm trần không tự bỏ. */
const dirtyTabs = new Set<string>()
const forgetClosed = () => {
  for (const id of dirtyTabs) if (!state.tabs.some((t) => t.id === id)) dirtyTabs.delete(id)
}

function syncBody() {
  if (typeof document === 'undefined') return
  // CSS màn cũ (pos-inline.css): .pos-tab-viewing ẩn bảng hàng + chân, hiện khung tab.
  document.body.classList.toggle('pos-tab-viewing', state.active !== SALES_TAB)
}

export const pageTabs = {
  get: () => state,
  set(next: TabsState) {
    if (next === state) return
    state = next
    syncBody()
    for (const l of listeners) l()
  },
  subscribe(l: () => void) {
    listeners.add(l)
    return () => listeners.delete(l)
  },
  open: (label: string, rawUrlOrRoute: string | { route: ReactRoute; param?: string; search?: string }) => {
    const target = typeof rawUrlOrRoute === 'string' ? tabTarget(rawUrlOrRoute, typeof location === 'undefined' ? undefined : location.origin) : rawUrlOrRoute
    if (target) pageTabs.set(openTab(state, label, target, (id) => dirtyTabs.has(id)))
    return target !== null
  },
  activate: (id: string) => pageTabs.set({ ...state, active: id }),
  close: (id: string) => {
    pageTabs.set(closeTab(state, id))
    forgetClosed()
  },
  closeAll: () => {
    pageTabs.set(closeAll(state))
    forgetClosed()
  },
  isDirty: (id: string) => dirtyTabs.has(id),
  setDirty: (id: string, dirty: boolean) => void (dirty ? dirtyTabs.add(id) : dirtyTabs.delete(id)),
  move: (dragId: string, dropId: string) => pageTabs.set(moveTab(state, dragId, dropId)),
  /** [2026-12-10 Võ Hoàng] chốt 09/12 đợt 2 mục 3: ghim thẳng một màn React (vd "Phiếu chuyển kho"). */
  pinRoute: (label: string, route: ReactRoute) => pageTabs.set(addPinned(state, label, { route })),
  /** [2026-12-10 Võ Hoàng] NT-BH-109: bỏ tab ghim của một màn React (công tắc BH17 tắt) — đang mở tab đó thì về Bán hàng. */
  unpinRoute: (route: ReactRoute) => {
    const gone = state.tabs.filter((t) => t.pinned && t.route === route)
    if (!gone.length) return
    const ids = new Set(gone.map((t) => t.id))
    pageTabs.set({ tabs: state.tabs.filter((t) => !ids.has(t.id)), active: ids.has(state.active) ? SALES_TAB : state.active })
  },
  pin: (label: string, rawUrl: string) => {
    const target = tabTarget(rawUrl, typeof location === 'undefined' ? undefined : location.origin)
    if (target) pageTabs.set(addPinned(state, label, target))
  },
  /** Chỉ cho test. */
  reset: () => {
    dirtyTabs.clear()
    pageTabs.set({ tabs: [], active: SALES_TAB })
  },
}

/** [2026-11-25 Võ Hoàng] Tab đang chứa trang con (null khi trang mở thẳng ngoài máy bán) — trang đọc `param` của tab mình. */
export const PageTabContext = createContext<PageTab | null>(null)
export const useCurrentPageTab = () => useContext(PageTabContext)

export function usePageTabs(): TabsState {
  return useSyncExternalStore(pageTabs.subscribe, pageTabs.get, pageTabs.get)
}
