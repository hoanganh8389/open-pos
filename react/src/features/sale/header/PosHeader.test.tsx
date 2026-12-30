// [2026-11-25 Võ Hoàng] Kiểm khối đầu trang React (PosHeader) dựng từ BOOT.header + các nút trên màn bán mở trang thành tab (đóng góp)
import type { ReactNode } from 'react'
import { fireEvent, render, screen, within } from '@testing-library/react'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { MemoryRouter, Route, Routes, useLocation } from 'react-router-dom'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import type { Bootstrap } from '@/api/types'
import { SaleCustomerBlock } from '../parts/SaleCustomerBlock'
import { SaleToolbar } from '../parts/SaleToolbar'
import { SALES_TAB, pageTabs } from '../legacy/pageTabs'
import type { PosHeaderData } from '@/infrastructure/posHeader'
import { PosHeader } from './PosHeader'
import { useBackToSale } from './openPage'
import { promptOpenShiftOnce, useShiftDialog } from '@/features/shift/shiftDialogStore'

vi.mock('../legacy/LegacyProductSearch', () => ({ LegacyProductSearch: () => null }))

const item = (key: string, label: string, url: string, index: number, extra: Partial<PosHeaderData['promoted'][number]> = {}) =>
  ({ key, label, url, icon: 'chart', highlight: false, navigate: false, index, ...extra })

// Cắt từ TGS_POS_Header_Menu::to_json() của blog 2 (người quản trị): nhóm phẳng có header tên nhóm, nhóm mega chia cột.
const HEADER: PosHeaderData = {
  logoUrl: '/logo.webp',
  storeName: 'Shop thử',
  cashierName: 'Thu ngân A',
  profileUrl: '/wp-admin/profile.php',
  logoutUrl: '/wp-login.php?action=logout&redirect_to=%2Fpos',
  groups: [
    {
      key: 'overview', label: 'Tổng quan', icon: 'chart', highlight: false, mega: false, cols: 0,
      sections: [{ title: 'Tổng quan', items: [
        item('dashboard', 'Tổng quan', 'http://localhost/pos-dashboard', 1),
        item('orders', 'Đơn hàng', 'http://localhost/pos-orders', 2),
      ] }],
    },
    {
      key: 'reports', label: 'Báo cáo', icon: 'chart', highlight: true, mega: true, cols: 2,
      sections: [
        { title: 'Kho', items: [item('stock_report', 'Báo cáo tồn kho', 'http://localhost/pos-stock-report', 1, { highlight: true })] },
        { title: 'Bán hàng', items: [item('sales_report', 'Báo cáo bán hàng', 'http://localhost/pos-sales-report', 3)] },
      ],
    },
    {
      key: 'settings', label: 'Thiết lập', icon: 'settings', highlight: false, mega: false, cols: 0,
      sections: [{ title: 'Thiết lập', items: [
        item('trang_chua_lam', 'Trang chưa làm lại', 'http://localhost/pos-trang-chua-lam', 1),
        item('qr_config', 'Cấu hình QR và bill bán hàng', '#tgs-qr-config', 2),
        item('touch_mode', 'Bật bán có hình ảnh', 'http://localhost/pos?touch=1', 3, { navigate: true }),
      ] }],
    },
  ],
  promoted: [],
}

beforeEach(() => pageTabs.reset())
afterEach(() => {
  window.__POS_BOOT__ = undefined
})

const groupEl = (key: string) => document.querySelector<HTMLElement>(`[data-compact-menu-group="${key}"]`)!
const toggleOf = (key: string) => within(groupEl(key)).getAllByRole('button')[0]!

describe('PosHeader — dựng từ JSON', () => {
  it('logo, tên shop, nhóm, tiêu đề khối, mục theo thứ tự; mega chia cột', () => {
    render(<PosHeader data={HEADER} />)
    expect(screen.getByRole('heading', { name: 'Shop thử' })).toBeInTheDocument()
    expect(screen.getByAltText('Logo')).toHaveAttribute('src', '/logo.webp')
    const groups = [...document.querySelectorAll('.pos-compact-menu__group')].map((g) => g.getAttribute('data-compact-menu-group'))
    expect(groups).toEqual(['overview', 'reports', 'settings', 'account'])

    const overview = groupEl('overview')
    expect(within(overview).getByText('Tổng quan', { selector: '.pos-compact-menu__subhead' })).toBeInTheDocument()
    const titles = [...overview.querySelectorAll('[data-compact-page-trigger]')].map((b) => b.getAttribute('data-modal-title'))
    expect(titles).toEqual(['Tổng quan', 'Đơn hàng'])
    expect(overview.querySelector('[data-modal-title="Đơn hàng"]')).toHaveStyle('--pos-menu-item-index: 2')

    const reports = groupEl('reports')
    const panel = reports.querySelector<HTMLElement>('.pos-compact-menu__group-items--mega')!
    expect(panel).toHaveStyle('--mega-cols: 2')
    expect([...panel.querySelectorAll('.pos-compact-menu__col .pos-compact-menu__subhead')].map((n) => n.textContent)).toEqual(['Kho', 'Bán hàng'])
    expect(toggleOf('reports')).toHaveClass('has-highlight')
    expect(reports.querySelector('[data-modal-title="Báo cáo tồn kho"]')).toHaveClass('is-highlight')

    // Mục 'navigate' là liên kết thật, không mở tab.
    expect(screen.getByRole('link', { name: 'Bật bán có hình ảnh' })).toHaveAttribute('href', 'http://localhost/pos?touch=1')
    // Thẻ nhân viên.
    expect(screen.getByText('Thu ngân A')).toBeInTheDocument()
    expect(screen.getByRole('link', { name: 'Đăng xuất' })).toHaveAttribute('href', HEADER.logoutUrl)
    // [2026-12-23 10:58 PM Võ Hoàng] NGHIEM-THU — chốt 23/12 mục 7: Đổi mật khẩu mở hộp thoại trên POS, không còn link hồ sơ WP (đóng góp)
    expect(screen.queryByRole('link', { name: 'Đổi mật khẩu' })).toBeNull()
    fireEvent.click(screen.getByRole('button', { name: 'Đổi mật khẩu' }))
    expect(screen.getByRole('dialog', { name: 'Đổi mật khẩu' })).toBeInTheDocument()
    expect(screen.getByLabelText('Nhập lại mật khẩu mới')).toBeInTheDocument()
  })

  it('mục không có trong JSON (lọc theo quyền / công tắc ở PHP) thì không hiện', () => {
    render(<PosHeader data={HEADER} />)
    expect(groupEl('fund')).toBeNull()
    expect(screen.queryByText('Tồn kho')).toBeNull()
    expect(screen.queryByText('Bán hàng', { selector: '[data-compact-page-trigger] span' })).toBeNull()
    expect(document.querySelector('.pos-compact-menu__btn--tester')).toBeNull()
  })

  it('bấm nhóm mở, bấm nhóm khác thì nhóm trước đóng, bấm ra ngoài / Esc thì đóng', () => {
    render(<div><PosHeader data={HEADER} /><p>ngoài</p></div>)
    fireEvent.click(toggleOf('overview'))
    expect(groupEl('overview')).toHaveClass('is-open')
    expect(toggleOf('overview')).toHaveAttribute('aria-expanded', 'true')
    fireEvent.click(toggleOf('reports'))
    expect(groupEl('overview')).not.toHaveClass('is-open')
    expect(groupEl('reports')).toHaveClass('is-open')
    fireEvent.click(screen.getByText('ngoài'))
    expect(groupEl('reports')).not.toHaveClass('is-open')

    fireEvent.click(toggleOf('settings'))
    expect(groupEl('settings')).toHaveClass('is-open')
    fireEvent.keyDown(document, { key: 'Escape' })
    expect(groupEl('settings')).not.toHaveClass('is-open')
    expect(toggleOf('settings')).toHaveFocus()
    // Bấm lại chính nút nhóm thì đóng.
    fireEvent.click(toggleOf('settings'))
    fireEvent.click(toggleOf('settings'))
    expect(groupEl('settings')).not.toHaveClass('is-open')
  })

  it('bấm mục → mở tab: trang có màn React → route; trang chưa làm → khung trang cũ; #tgs-qr-config → màn QR', () => {
    render(<PosHeader data={HEADER} />)
    fireEvent.click(toggleOf('overview'))
    fireEvent.click(screen.getByText('Đơn hàng'))
    expect(groupEl('overview')).not.toHaveClass('is-open')
    let s = pageTabs.get()
    expect(s.tabs.at(-1)).toMatchObject({ label: 'Đơn hàng', route: 'orders' })
    expect(s.active).toBe(s.tabs.at(-1)!.id)

    fireEvent.click(screen.getByText('Trang chưa làm lại'))
    s = pageTabs.get()
    expect(s.tabs.at(-1)).toMatchObject({ label: 'Trang chưa làm lại', url: expect.stringContaining('/pos-trang-chua-lam?compact_embed=1') })

    fireEvent.click(screen.getByText('Cấu hình QR và bill bán hàng'))
    expect(pageTabs.get().tabs.at(-1)).toMatchObject({ route: 'qr-config' })
  })

  // [2026-12-23 10:58 PM Võ Hoàng] NGHIEM-THU — chốt 23/12 mục 6: nút Mở ca / Chốt ca luôn hiện dưới thẻ nhân viên, bấm mở hộp thoại (đóng góp)
  it('thẻ nhân viên: nút "Chốt ca" luôn hiện (không cần mở menu), bấm → hộp thoại ca, không mở tab', () => {
    useShiftDialog.setState({ open: false, prompted: true })
    render(<PosHeader data={HEADER} shiftOpen />)
    expect(groupEl('account')).not.toHaveClass('is-open')
    const btn = within(groupEl('account')).getByRole('button', { name: 'Chốt ca' })
    expect(screen.queryByText('Chốt ca cuối ngày')).toBeNull()
    fireEvent.click(btn)
    expect(useShiftDialog.getState().open).toBe(true)
    expect(pageTabs.get().tabs).toHaveLength(0)
  })

  it('chi nhánh chưa có ca → nút ghi "Mở ca"', () => {
    render(<PosHeader data={HEADER} shiftOpen={false} />)
    expect(within(groupEl('account')).getByRole('button', { name: 'Mở ca' })).toBeInTheDocument()
  })

  it('menu thả của thẻ nhân viên chỉ còn Đổi mật khẩu, Đăng xuất', () => {
    render(<PosHeader data={HEADER} shiftOpen />)
    fireEvent.click(toggleOf('account'))
    expect(groupEl('account')).toHaveClass('is-open')
    const panel = groupEl('account').querySelector('#pos-menu-account')!
    // Đổi mật khẩu là nút mở hộp thoại (chốt 23/12 mục 7), Đăng xuất là liên kết.
    expect([...panel.querySelectorAll('button, a')].map((a) => a.textContent)).toEqual(['Đổi mật khẩu', 'Đăng xuất'])
    expect([...panel.querySelectorAll('a')].map((a) => a.textContent)).toEqual(['Đăng xuất'])
  })
})

describe('nhắc mở ca lúc vào POS (6d-B)', () => {
  it('chưa có ca → bật hộp một lần; đóng rồi thì không bật lại', () => {
    useShiftDialog.setState({ open: false, prompted: false })
    promptOpenShiftOnce(false)
    expect(useShiftDialog.getState().open).toBe(true)
    useShiftDialog.setState({ open: false })
    promptOpenShiftOnce(false)
    expect(useShiftDialog.getState().open).toBe(false)
  })
  it('đã có ca → không bật, về sau chốt ca cũng không tự bật', () => {
    useShiftDialog.setState({ open: false, prompted: false })
    promptOpenShiftOnce(true)
    promptOpenShiftOnce(false)
    expect(useShiftDialog.getState().open).toBe(false)
  })
})

// ── Nút trên màn bán: trong vỏ WP mở tab (không rời màn bán); ngoài vỏ WP thì chuyển route như trước ──

function Where() {
  const { pathname } = useLocation()
  return <output data-testid="path">{pathname}</output>
}

const inSale = (el: ReactNode) =>
  render(
    <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
      <MemoryRouter initialEntries={['/']}>
        <Routes>
          <Route path="/" element={<>{el}<Where /></>} />
          <Route path="*" element={<Where />} />
        </Routes>
      </MemoryRouter>
    </QueryClientProvider>,
  )

const customer = { name: 'Chị Lan', phone: '0912345678' }

describe('Màn bán — nút tra cứu / mở ca mở tab trang', () => {
  it('trong vỏ WP: Khách mua hôm nay, Lịch sử khách tại shop, Lịch sử toàn quốc, quả địa cầu → tab, vẫn ở màn bán', () => {
    window.__POS_BOOT__ = { basename: '/pos', header: HEADER }
    inSale(<SaleCustomerBlock customerRef={null} customer={customer} />)
    fireEvent.click(screen.getByText('Khách mua hôm nay'))
    expect(pageTabs.get().tabs.at(-1)).toMatchObject({ route: 'orders' })
    fireEvent.click(screen.getByText('Lịch sử khách tại shop'))
    expect(pageTabs.get().tabs.at(-1)).toMatchObject({ route: 'customers' })
    fireEvent.click(screen.getByText('Lịch sử toàn quốc'))
    expect(pageTabs.get().tabs.at(-1)).toMatchObject({ route: 'customer-lookup' })
    pageTabs.activate(SALES_TAB)
    fireEvent.click(screen.getByTitle('Tra lịch sử mua toàn quốc'))
    // Tab đã mở → chỉ chuyển sang, không mở trùng.
    expect(pageTabs.get().tabs.filter((t) => t.route === 'customer-lookup')).toHaveLength(1)
    expect(pageTabs.get().active).not.toBe(SALES_TAB)
    expect(screen.getByTestId('path')).toHaveTextContent(/^\/$/)
  })

  it('ngoài vỏ WP (không có thanh tab): chuyển route như trước', () => {
    inSale(<SaleCustomerBlock customerRef={null} customer={customer} />)
    fireEvent.click(screen.getByText('Lịch sử khách tại shop'))
    expect(screen.getByTestId('path')).toHaveTextContent('/customers')
    expect(pageTabs.get().tabs).toHaveLength(0)
  })

  const toolbar = () => (
    <SaleToolbar
      boot={{ reservedCodes: { sale: [] }, openShift: null, saleSources: [] } as unknown as Bootstrap}
      bootError={false} locked={false}
      searchRef={null} onSelectProduct={() => {}} onProductNotFound={() => {}} now={new Date(2026, 10, 25, 9, 0)}
      payOptions={[{ value: 'cash', label: 'Tiền mặt', kind: 'cash', off: false }]} payMethod="cash" onPayMethodChange={() => {}}
      qrOff={null} saleSource={undefined} onSaleSourceChange={() => {}}
    />
  )

  it('"Chưa mở ca" → bật hộp Mở ca, vẫn ở màn bán (trong và ngoài vỏ WP)', () => {
    useShiftDialog.setState({ open: false, prompted: true })
    window.__POS_BOOT__ = { basename: '/pos', header: HEADER }
    const { unmount } = inSale(toolbar())
    fireEvent.click(screen.getByText(/Chưa mở ca/))
    expect(useShiftDialog.getState().open).toBe(true)
    expect(pageTabs.get().tabs).toHaveLength(0)
    expect(screen.getByTestId('path')).toHaveTextContent(/^\/$/)
    unmount()

    window.__POS_BOOT__ = undefined
    useShiftDialog.setState({ open: false })
    inSale(toolbar())
    fireEvent.click(screen.getByText(/Chưa mở ca/))
    expect(useShiftDialog.getState().open).toBe(true)
    expect(screen.getByTestId('path')).toHaveTextContent(/^\/$/)
  })
})

describe('Về bán hàng (Đổi hàng, Bán tiếp)', () => {
  function BackButton() {
    const back = useBackToSale()
    return <button type="button" onClick={back}>Về bán</button>
  }
  it('trang con là tab trên màn bán → sang tab Bán hàng, không đổi route', () => {
    window.__POS_BOOT__ = { basename: '/pos', header: HEADER }
    pageTabs.open('Đơn hàng', { route: 'orders' })
    inSale(<BackButton />)
    fireEvent.click(screen.getByText('Về bán'))
    expect(pageTabs.get().active).toBe(SALES_TAB)
    expect(screen.getByTestId('path')).toHaveTextContent(/^\/$/)
  })
  it('mở riêng /orders → về màn bán "/"', () => {
    render(
      <MemoryRouter initialEntries={['/orders']}>
        <Routes>
          <Route path="/orders" element={<BackButton />} />
          <Route path="/" element={<Where />} />
        </Routes>
      </MemoryRouter>,
    )
    fireEvent.click(screen.getByText('Về bán'))
    expect(screen.getByTestId('path')).toHaveTextContent(/^\/$/)
  })
})
