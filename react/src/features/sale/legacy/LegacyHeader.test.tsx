// [2026-12-10 Võ Hoàng] chốt 09/12 đợt 2 mục 3: tab ghim "Phiếu chuyển kho" — số phiếu chờ nhận + đề nghị chờ duyệt, nhấp nháy khi có việc (đóng góp)
import { act, render, screen } from '@testing-library/react'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { LegacyPageTabs } from './LegacyHeader'
import { pageTabs } from './pageTabs'

const badge = { receipts: 0, approvals: 0, total: 0 }
vi.mock('@/api/hooks/khoChuyen', () => ({ useTransferBadge: () => badge }))

afterEach(() => act(() => pageTabs.reset()))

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
