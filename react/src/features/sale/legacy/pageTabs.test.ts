import { describe, expect, it } from 'vitest'
import { SALES_TAB, TAB_MAX, addPinned, closeAll, closeTab, isRemovedPage, moveTab, openTab, pageTabs, tabTarget, type TabsState } from './pageTabs'

const empty: TabsState = { tabs: [], active: SALES_TAB }
const O = 'https://shop2.test'

describe('thanh tab trang con trên màn bán (H1)', () => {
  it('trang cũ có màn React → mở component; trang chưa làm lại → iframe ?compact_embed=1; "#..." không mở', () => {
    expect(tabTarget(`${O}/pos-orders/`, O)).toEqual({ route: 'orders' })
    expect(tabTarget('/pos-dashboard', O)).toEqual({ route: 'overview' })
    expect(tabTarget(`${O}/pos-trang-chua-lam#ke-1`, O)).toEqual({ url: '/pos-trang-chua-lam?compact_embed=1#ke-1' })
    // [2026-11-25 Võ Hoàng] Báo cáo tồn kho đã có màn React; ví dụ trang chưa làm lại đổi sang Tạo đề nghị chuyển kho.
    expect(tabTarget(`${O}/pos-stock-report`, O)).toEqual({ route: 'stock-report' })
    expect(tabTarget(`${O}/pos-transfer-request-create`, O)).toEqual({ route: 'transfer-request-form', param: 'new' })
    // Mọi trang trong menu đã có màn React (25/11) — nhánh iframe kiểm bằng đường giả.
    expect(tabTarget(`${O}/pos-trang-chua-lam`, O)).toEqual({ url: '/pos-trang-chua-lam?compact_embed=1' })
    expect(tabTarget('#tgs-qr-config', O)).toBeNull()
  })

  it('mở trùng trang → chuyển sang tab cũ, không thêm; đóng tab đang xem → sang tab liền kề, hết thì về Bán hàng', () => {
    let s = openTab(empty, 'Đơn hàng', { route: 'orders' })
    s = openTab(s, 'Báo cáo tồn kho', { url: '/pos-stock-report?compact_embed=1' })
    const again = openTab(s, 'Đơn hàng', { route: 'orders' })
    expect(again.tabs).toHaveLength(2)
    expect(again.active).toBe(s.tabs[0]!.id)
    s = closeTab(s, s.tabs[1]!.id)
    expect(s.active).toBe(s.tabs[0]!.id)
    s = closeTab(s, s.tabs[0]!.id)
    expect(s).toEqual({ tabs: [], active: SALES_TAB })
  })

  it('tab ghim đứng đầu, không đóng được, "Đóng tất cả" giữ lại; tối đa 10 tab bỏ tab cũ nhất không ghim', () => {
    let s = addPinned(empty, 'Quản lý giao dịch thanh toán', { url: '/pos-vietinbank-transactions?compact_embed=1' })
    s = openTab(s, 'A', { url: '/a' })
    s = addPinned(s, 'Ghim 2', { url: '/g2' })
    expect(s.tabs.map((t) => t.label)).toEqual(['Quản lý giao dịch thanh toán', 'Ghim 2', 'A'])
    expect(closeTab(s, s.tabs[0]!.id)).toBe(s)
    expect(closeAll(s).tabs.map((t) => t.label)).toEqual(['Quản lý giao dịch thanh toán', 'Ghim 2'])
    for (let i = 0; i < TAB_MAX; i++) s = openTab(s, `T${i}`, { url: `/t${i}` })
    expect(s.tabs).toHaveLength(TAB_MAX)
    expect(s.tabs.some((t) => t.label === 'A')).toBe(false)
  })

  it('kéo thả: tab thường không chen vào cụm ghim; tab ghim không kéo được', () => {
    let s = addPinned(empty, 'P', { url: '/p' })
    s = openTab(s, 'A', { url: '/a' })
    s = openTab(s, 'B', { url: '/b' })
    const [p, a, b] = s.tabs
    expect(moveTab(s, b!.id, a!.id).tabs.map((t) => t.label)).toEqual(['P', 'B', 'A'])
    expect(moveTab(s, b!.id, SALES_TAB).tabs.map((t) => t.label)).toEqual(['P', 'B', 'A'])
    expect(moveTab(s, p!.id, b!.id)).toBe(s)
  })

  // [2026-11-25 Võ Hoàng] Tab màn React có tham số: mỗi tham số một tab; tab còn thay đổi chưa lưu không bị tự bỏ khi chạm trần.
  it('tham số tab: khoá riêng theo tham số; chạm trần bỏ tab cũ nhất KHÔNG còn thay đổi chưa lưu', () => {
    let s = openTab(empty, 'Phiếu mới', { route: 'transfer-request-form', param: 'new' })
    s = openTab(s, 'Sửa phiếu A', { route: 'transfer-request-form', param: '71' })
    expect(s.tabs.map((t) => [t.key, t.param])).toEqual([['react:transfer-request-form:new', 'new'], ['react:transfer-request-form:71', '71']])
    expect(openTab(s, 'Sửa phiếu A', { route: 'transfer-request-form', param: '71' }).tabs).toHaveLength(2)
    expect(openTab(s, 'Đơn hàng', { route: 'orders' }).tabs[2]!.key).toBe('react:orders')
    const dirty = s.tabs[0]!.id
    for (let i = 0; i < TAB_MAX - 2; i++) s = openTab(s, `T${i}`, { url: `/t${i}` })
    s = openTab(s, 'Thêm', { url: '/them' }, (id) => id === dirty)
    expect(s.tabs).toHaveLength(TAB_MAX)
    expect(s.tabs.some((t) => t.id === dirty)).toBe(true)
    expect(s.tabs.some((t) => t.label === 'Sửa phiếu A')).toBe(false)
  })
})

// [2026-12-02 Võ Hoàng] ot-chuong: 3 màn đã bỏ không mở thành tab, kể cả tab ghim cũ (đóng góp)
describe('màn đã bỏ ở ot-chuong', () => {
  it('Quản lý giao dịch thanh toán, Nhật ký hoạt động, Sắp xếp kệ kiểm kho → không mở tab, không iframe', () => {
    const S = 'http://shop.local'
    for (const slug of ['pos-vietinbank-transactions', 'pos-activity-log', 'pos-shelf-layout']) {
      expect(tabTarget(`${S}/${slug}/`, S)).toBeNull()
      expect(tabTarget(`/${slug}?compact_embed=1`, S)).toBeNull()
    }
    pageTabs.reset()
    pageTabs.pin('Quản lý giao dịch thanh toán', '/pos-vietinbank-transactions')
    expect(pageTabs.open('Nhật ký hoạt động', '/pos-activity-log')).toBe(false)
    expect(pageTabs.open('Sắp xếp kệ kiểm kho', '/pos-shelf-layout')).toBe(false)
    expect(pageTabs.get().tabs).toEqual([])
    expect(isRemovedPage('/pos-activity-log/', S)).toBe(true)
    expect(isRemovedPage(`${S}/pos-shelf-layout?x=1`, S)).toBe(true)
    expect(isRemovedPage('/pos-orders', S)).toBe(false)
  })
})
