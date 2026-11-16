import { Suspense, lazy, useState, type ComponentType } from 'react'
import { SALES_TAB, usePageTabs, type PageTab, type ReactRoute } from './pageTabs'

// Khung nội dung tab (ô lưới của màn bán, như #pos-page-tab-host màn cũ): khi xem một tab, CSS .pos-tab-viewing ẩn bảng hàng +
// chân và hiện khung này. Mỗi tab dựng lần đầu khi được xem rồi GIỮ (chỉ ẩn / hiện) để bộ lọc, trang đang xem dở không mất.
// Màn React mở thẳng component; trang cũ mở trong iframe (trang cũ nhận ?compact_embed=1, vỏ WP không chuyển nó sang React).

const PAGES: Record<ReactRoute, ComponentType> = {
  orders: lazy(() => import('@/features/orders/OrdersPage')),
  returns: lazy(() => import('@/features/returns/ReturnsPage')),
  customers: lazy(() => import('@/features/customers/CustomersPage')),
  'customer-lookup': lazy(() => import('@/features/customers/CustomerLookupPage')),
  overview: lazy(() => import('@/features/overview/OverviewPage')),
  shift: lazy(() => import('@/features/shift/ShiftPage')),
}

function TabBody({ tab, visible }: { tab: PageTab; visible: boolean }) {
  const [loaded, setLoaded] = useState(false)
  if (tab.route) {
    const Page = PAGES[tab.route]
    return (
      <div className="pos-page-tab-host__react" style={{ display: visible ? 'block' : 'none', height: '100%', overflow: 'auto' }}>
        <Suspense fallback={<div className="pos-page-tab-host__loading" style={{ display: 'flex' }}>Đang tải...</div>}>
          <Page />
        </Suspense>
      </div>
    )
  }
  return (
    <>
      {visible && !loaded && <div className="pos-page-tab-host__loading" style={{ display: 'flex' }}>Đang tải...</div>}
      <iframe title={tab.label} src={tab.url} onLoad={() => setLoaded(true)}
        className={`pos-page-tab-host__frame${visible ? ' is-active' : ''}`} />
    </>
  )
}

export function PageTabHost() {
  const { tabs, active } = usePageTabs()
  // Tab đã từng xem mới dựng (tab ghim không nạp trang ngay lúc mở máy bán).
  const [seen, setSeen] = useState<ReadonlySet<string>>(new Set())
  if (active !== SALES_TAB && !seen.has(active)) setSeen(new Set(seen).add(active))
  return (
    <section id="pos-page-tab-host" className="pos-compact-panel pos-page-tab-host">
      {tabs.filter((t) => seen.has(t.id) || t.id === active).map((t) => <TabBody key={t.id} tab={t} visible={t.id === active} />)}
    </section>
  )
}
