// [2026-12-11 Võ Hoàng] Bảng mega-menu "Báo cáo" thu về đúng số cột đang có khi cột Thuế bị ẩn (kế toán phát hành hoá đơn) (đóng góp)
import { render } from '@testing-library/react'
import { describe, expect, it, vi } from 'vitest'
import { megaCols, withoutTaxMenu, type HeaderMenuItem, type PosHeaderData } from './headerData'
import { PosHeader } from './PosHeader'

vi.mock('../legacy/pageTabs', () => ({ pageTabs: { open: vi.fn() } }))

const item = (key: string, url: string, index: number): HeaderMenuItem => ({ key, label: key, url, icon: 'chart', highlight: false, navigate: false, index })
const HEADER: PosHeaderData = {
  logoUrl: '/logo.webp', storeName: 'Shop', cashierName: 'A', profileUrl: '#', logoutUrl: '#', promoted: [],
  groups: [
    {
      key: 'reports', label: 'Báo cáo', icon: 'chart', highlight: false, mega: true, cols: 4,
      sections: [
        { title: 'Kho', items: [item('stock_report', '/pos-stock-report', 1)] },
        { title: 'Bán hàng', items: [item('sales_report', '/pos-sales-report', 3)] },
        { title: 'Khách hàng', items: [item('cskh_log', '/pos-cskh-log', 5)] },
        { title: 'Thuế', items: [item('viettel_tax', '/pos-viettel-tax', 7)] },
      ],
    },
    {
      key: 'fund', label: 'Quỹ - Ngân hàng', icon: 'cash', highlight: false, mega: true, cols: 2,
      sections: [
        { title: 'Quỹ tiền mặt', items: [item('cash_fund', '/pos-cash-fund', 1)] },
        { title: 'Ngân hàng', items: [item('money_transfer', '/pos-money-transfer', 3)] },
      ],
    },
  ],
}

const panelOf = (key: string) => document.querySelector<HTMLElement>(`[data-compact-menu-group="${key}"] .pos-compact-menu__group-items--mega`)!

describe('mega-menu: số cột theo cột đang có', () => {
  it('công tắc tắt (đủ cột): Báo cáo 4 cột, Quỹ 2 cột — như cũ', () => {
    render(<PosHeader data={HEADER} />)
    expect(panelOf('reports')).toHaveStyle('--mega-cols: 4')
    expect(panelOf('reports').querySelectorAll('.pos-compact-menu__col')).toHaveLength(4)
    expect(panelOf('fund')).toHaveStyle('--mega-cols: 2')
  })
  it('ẩn cột Thuế: Báo cáo còn 3 cột, bề rộng tính theo 3 (không khoảng trống); Quỹ không đổi', () => {
    render(<PosHeader data={withoutTaxMenu(HEADER)} />)
    expect(panelOf('reports')).toHaveStyle('--mega-cols: 3')
    expect([...panelOf('reports').querySelectorAll('.pos-compact-menu__subhead')].map((n) => n.textContent)).toEqual(['Kho', 'Bán hàng', 'Khách hàng'])
    expect(panelOf('fund')).toHaveStyle('--mega-cols: 2')
  })
  it('cols PHP gửi lớn hơn số khối thật (cột bị bỏ ở nơi khác) → theo số khối', () => {
    const g = HEADER.groups[0]!
    expect(megaCols({ ...g, sections: g.sections.slice(0, 2) })).toBe(2)
    expect(megaCols(g)).toBe(4)
  })
})
