import { TabSearchContext } from '@/shared/ui/useLinkedSearchParams'
import { Suspense, lazy, useEffect, useRef, useState, type ComponentType } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { PageTabContext, SALES_TAB, usePageTabs, type PageTab, type ReactRoute } from './pageTabs'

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
  'sales-report': lazy(() => import('@/features/reports/SalesReportPage')),
  'sales-summary': lazy(() => import('@/features/reports/SalesSummaryPage')),
  'sales-collection': lazy(() => import('@/features/reports/SalesCollectionPage')),
  'category-sales': lazy(() => import('@/features/reports/CategorySalesPage')),
  'daily-sales': lazy(() => import('@/features/reports/DailySalesPage')),
  'selling-policies': lazy(() => import('@/features/backoffice/SellingPoliciesPage')),
  'cskh-log': lazy(() => import('@/features/backoffice/CskhLogPage')),
  'activity-log': lazy(() => import('@/features/backoffice/ActivityLogPage')),
  settings: lazy(() => import('@/features/backoffice/SettingsPage')),
  'shop-theme': lazy(() => import('@/features/backoffice/ShopThemePage')),
  training: lazy(() => import('@/features/backoffice/TrainingPage')),
  // [2026-11-25 Võ Hoàng] giao dịch thanh toán (tab ghim), kiểm tra gửi thuế, cấu hình QR và bill
  payments: lazy(() => import('@/features/payments/PaymentTransactionsPage')),
  'einvoice-status': lazy(() => import('@/features/einvoice/TaxStatusRoute')), // NT-BH-118: tự đóng khi kế toán phát hành
  'qr-config': lazy(() => import('@/features/qrConfig/QrConfigPage')),
  // [2026-11-25 Võ Hoàng] kho: phiếu chuyển kho, nhật ký thay đổi, đề nghị chuyển kho, báo cáo chuyển kho nội bộ
  // [2026-12-02 Võ Hoàng] gộp thành màn "Chuyển kho"; tab 'transfer-requests' đã lưu từ trước vẫn mở màn gộp (đóng góp)
  'internal-transfers': lazy(() => import('@/features/khoChuyen/ChuyenKhoPage')),
  'transfer-log': lazy(() => import('@/features/khoChuyen/TransferLogPage')),
  'transfer-requests': lazy(() => import('@/features/khoChuyen/ChuyenKhoPage')),
  'internal-transfer-report': lazy(() => import('@/features/khoChuyen/InternalTransferReportPage')),
  // [2026-11-25 Võ Hoàng] quỹ: sổ quỹ két, phiếu chuyển tiền
  'cash-fund': lazy(() => import('@/features/quy/CashFundPage')),
  'money-transfer': lazy(() => import('@/features/quy/MoneyTransferPage')),
  'money-transfer-create': lazy(() => import('@/features/quy/MoneyTransferCreatePage')),
  // [2026-11-25 Võ Hoàng] kho: báo cáo tồn kho, sổ kho theo mặt hàng, thẻ kho chi tiết, phiếu xuất điều chỉnh
  'stock-report': lazy(() => import('@/features/khoTonXuat/StockReportPage')),
  'stock-ledger': lazy(() => import('@/features/khoTonXuat/StockLedgerPage')),
  'stock-card': lazy(() => import('@/features/khoTonXuat/StockCardPage')),
  'adjustment-export': lazy(() => import('@/features/khoTonXuat/AdjustmentExportPage')),
  // [2026-11-25 Võ Hoàng] thiết lập: đăng ký max hàng có sẵn / hàng mới, sắp xếp kệ kiểm kho
  'stock-max-existing': lazy(() => import('@/features/thietLap/StockMaxExistingPage')),
  'stock-max-new': lazy(() => import('@/features/thietLap/StockMaxNewPage')),
  'shelf-layout': lazy(() => import('@/features/thietLap/ShelfLayoutPage')),
  'transfer-request-form': lazy(() => import('@/features/khoChuyen/TransferRequestFormPage')), // [2026-11-25 Võ Hoàng] tạo / sửa đề nghị chuyển kho
  'online-orders': lazy(() => import('@/features/online/OnlineOrdersPage')), // [2026-12-10 Võ Hoàng] NT-BH-109 đơn online chờ
  'local-sync': lazy(() => import('@/features/localSync/LocalSyncPage')), // [2026-12-31 Võ Hoàng] hộp thư + đối soát shop local
}

/** Nhóm dữ liệu của trang con — làm mới khi mở lại tab (không đụng danh mục / bảng giá của màn bán). */
const TAB_DATA = new Set(['online', 'orders', 'shift', 'returns', 'customers', 'dashboard', 'loyalty', 'cskh', 'activity-log', 'payments', 'einvoiceStatus', 'khoChuyen', 'cashFund', 'cashTransfers', 'kho', 'thietLap', 'localSync'])

function TabBody({ tab, visible }: { tab: PageTab; visible: boolean }) {
  const [loaded, setLoaded] = useState(false)
  const frame = useRef<HTMLIFrameElement>(null)
  const qc = useQueryClient()
  const wasVisible = useRef(visible)
  // Mở lại tab đã dựng: như màn cũ (requestTabRefresh) — trang con giữ bộ lọc nhưng lấy số mới (ca, đơn vừa bán…).
  useEffect(() => {
    if (visible && !wasVisible.current) {
      if (tab.route) void qc.invalidateQueries({ predicate: (q) => TAB_DATA.has(String(q.queryKey[0])) })
      else if (loaded) frame.current?.contentWindow?.postMessage({ type: 'tgs_pos_tab_refresh', reason: 'tab_activate' }, window.location.origin)
    }
    wasVisible.current = visible
  }, [visible, tab.route, loaded, qc])
  if (tab.route) {
    const Page = PAGES[tab.route]
    return (
      <div className={`pos-page-tab-host__react${visible ? ' is-active' : ''}`}>
        {/* [2026-11-25 Võ Hoàng] trang con đọc tab của mình (tham số, báo thay đổi chưa lưu) qua PageTabContext */}
        <PageTabContext.Provider value={tab}>
          <TabSearchContext.Provider value={tab.search ?? ''}>
            <Suspense fallback={<div className="pos-page-tab-host__loading">Đang tải...</div>}>
              <Page />
            </Suspense>
          </TabSearchContext.Provider>
        </PageTabContext.Provider>
      </div>
    )
  }
  return (
    <>
      {visible && !loaded && <div className="pos-page-tab-host__loading">Đang tải...</div>}
      <iframe ref={frame} title={tab.label} src={tab.url} onLoad={() => setLoaded(true)}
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
