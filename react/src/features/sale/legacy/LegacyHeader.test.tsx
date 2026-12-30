// [2026-12-10 Võ Hoàng] chốt 09/12 đợt 2 mục 3: tab ghim "Phiếu chuyển kho" — số phiếu chờ nhận + đề nghị chờ duyệt, nhấp nháy khi có việc (đóng góp)
import { act, render, screen } from '@testing-library/react'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { LegacyPageTabs } from './LegacyHeader'
import { SALES_TAB, pageTabs } from './pageTabs'

const badge = { receipts: 0, approvals: 0, total: 0 }
vi.mock('@/api/hooks/khoChuyen', () => ({ useTransferBadge: () => badge }))
// [2026-12-10 Võ Hoàng] NT-BH-109: tab ghim Đơn online
const online = { count: 0 }
vi.mock('@/api/hooks/online', () => ({ useOnlineBadge: () => online.count }))
// Công tắc BH17 "Đơn online" (bootstrap features.onlineOrders)
const features = { onlineOrders: true }
vi.mock('@/application/useBootstrap', () => ({ useFeatures: () => features }))

afterEach(() => { act(() => pageTabs.reset()); features.onlineOrders = true })

describe('tab ghim Phiếu chuyển kho', () => {
  it('luôn có, không đóng được, không có số khi không có việc', () => {
    Object.assign(badge, { receipts: 0, approvals: 0, total: 0 })
    render(<LegacyPageTabs />)
    const tab = screen.getByRole('tab', { name: /Phiếu chuyển kho/ })
    expect(tab.className).toContain('pos-page-tab--pinned')
    expect(tab.className).not.toContain('is-alert')
    expect(screen.queryByTitle('Đóng Phiếu chuyển kho')).toBeNull()
    expect(pageTabs.get().tabs[0]).toMatchObject({ route: 'internal-transfers', pinned: true })
  })

  it('2 phiếu chờ nhận + 1 đề nghị chờ duyệt → (3), nhấp nháy', () => {
    Object.assign(badge, { receipts: 2, approvals: 1, total: 3 })
    render(<LegacyPageTabs />)
    const tab = screen.getByRole('tab', { name: /Phiếu chuyển kho/ })
    expect(tab.className).toContain('is-alert')
    expect(screen.getByLabelText('2 phiếu chờ nhận, 1 đề nghị chờ duyệt')).toHaveTextContent('(3)')
  })
})

// [2026-12-10 Võ Hoàng] NGHIEM-THU — NT-BH-109: tab ghim "Đơn online (n)" nhấp nháy khi có đơn chờ (đóng góp)
describe('tab ghim Đơn online', () => {
  it('không có đơn chờ → không số, không nháy; có 2 đơn → (2), nháy', () => {
    Object.assign(badge, { receipts: 0, approvals: 0, total: 0 })
    online.count = 0
    const { rerender } = render(<LegacyPageTabs />)
    const tab = () => screen.getByRole('tab', { name: /Đơn online/ })
    expect(tab().className).toContain('pos-page-tab--pinned')
    expect(tab().className).not.toContain('is-alert')
    expect(screen.queryByTitle('Đóng Đơn online')).toBeNull()
    online.count = 2
    rerender(<LegacyPageTabs />)
    expect(tab().className).toContain('is-alert')
    expect(screen.getByLabelText('2 đơn online đang chờ')).toHaveTextContent('(2)')
    expect(screen.getByRole('tab', { name: /Phiếu chuyển kho/ }).className).not.toContain('is-alert')
  })
})

describe('công tắc BH17 Đơn online', () => {
  it('tắt → không ghim tab Đơn online; Phiếu chuyển kho vẫn có', () => {
    features.onlineOrders = false
    render(<LegacyPageTabs />)
    expect(screen.queryByRole('tab', { name: /Đơn online/ })).toBeNull()
    expect(pageTabs.get().tabs.map((t) => t.route)).toEqual(['internal-transfers', 'selling-policies'])
  })
  // [2026-12-24 Võ Hoàng] Góp ý 24/12: tab ghim Chính sách bán hàng, đứng sau Phiếu chuyển kho / Đơn online, không đóng được (đóng góp)
  it('tab Chính sách bán hàng luôn ghim', () => {
    render(<LegacyPageTabs />)
    expect(pageTabs.get().tabs.map((t) => t.route)).toEqual(['internal-transfers', 'online-orders', 'selling-policies'])
    expect(screen.getByRole('tab', { name: /Chính sách bán hàng/ }).className).toContain('pos-page-tab--pinned')
  })
  it('đang ghim rồi tắt → bỏ tab, đang xem tab đó thì về Bán hàng', () => {
    const r = render(<LegacyPageTabs />)
    const t = pageTabs.get().tabs.find((x) => x.route === 'online-orders')!
    act(() => pageTabs.activate(t.id))
    features.onlineOrders = false
    r.rerender(<LegacyPageTabs />)
    expect(pageTabs.get().tabs.some((x) => x.route === 'online-orders')).toBe(false)
    expect(pageTabs.get().active).toBe(SALES_TAB)
  })
})
