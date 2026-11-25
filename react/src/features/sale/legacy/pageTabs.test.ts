import { describe, expect, it } from 'vitest'
import { SALES_TAB, TAB_MAX, addPinned, closeAll, closeTab, moveTab, openTab, tabTarget, type TabsState } from './pageTabs'

const empty: TabsState = { tabs: [], active: SALES_TAB }
const O = 'https://shop2.test'

describe('thanh tab trang con trên màn bán (H1)', () => {
  it('trang cũ có màn React → mở component; trang chưa làm lại → iframe ?compact_embed=1; "#..." không mở', () => {
    expect(tabTarget(`${O}/pos-orders/`, O)).toEqual({ route: 'orders' })
    expect(tabTarget('/pos-dashboard', O)).toEqual({ route: 'overview' })
    expect(tabTarget(`${O}/pos-internal-transfers#nhat-ky`, O)).toEqual({ route: 'transfer-log' })
    expect(tabTarget(`${O}/pos-trang-chua-lam#ke-1`, O)).toEqual({ url: '/pos-trang-chua-lam?compact_embed=1#ke-1' })
    // [2026-11-25 Võ Hoàng] Báo cáo tồn kho, Sắp xếp kệ kiểm kho đã có màn React; ví dụ trang chưa làm lại đổi sang Tạo đề nghị chuyển kho.
    expect(tabTarget(`${O}/pos-stock-report`, O)).toEqual({ route: 'stock-report' })
    expect(tabTarget(`${O}/pos-shelf-layout`, O)).toEqual({ route: 'shelf-layout' })
    expect(tabTarget(`${O}/pos-transfer-request-create`, O)).toEqual({ route: 'transfer-request-form' })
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
})
