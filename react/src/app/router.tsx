import { lazy } from 'react'
import { Navigate, createBrowserRouter } from 'react-router-dom'
import { ROUTER_BASENAME as basename } from './boot'
import { API_MODE } from './env'
import { NotFound, RootLayout } from './shell/RootLayout'

// Màn prototype cũ, giữ nguyên tới khi làm lại theo lộ trình (docs 12).
const LegacyPos = lazy(() => import('./legacy/LegacyPos'))
const ApiCheckPage = lazy(() => import('@/features/dev/ApiCheckPage'))
// Màn bán hàng (nối kế toán) — trang chính /pos/.
const SaleScreen = lazy(() => import('@/features/sale/SaleScreen'))
// Màn sau bán. Đường dẫn khớp bảng chuyển trang cũ → React ở tgs_pos (TGS_POS_React_Shell::LEGACY_ROUTES).
const OrdersPage = lazy(() => import('@/features/orders/OrdersPage'))
const ReturnsPage = lazy(() => import('@/features/returns/ReturnsPage'))
const CustomersPage = lazy(() => import('@/features/customers/CustomersPage'))
const CustomerLookupPage = lazy(() => import('@/features/customers/CustomerLookupPage'))
const OverviewPage = lazy(() => import('@/features/overview/OverviewPage'))
const ShiftPage = lazy(() => import('@/features/shift/ShiftPage'))
// Báo cáo bán hàng (thay 5 trang báo cáo cũ ở menu, số liệu từ module pos kế toán).
const SalesReportPage = lazy(() => import('@/features/reports/SalesReportPage'))
const SalesSummaryPage = lazy(() => import('@/features/reports/SalesSummaryPage'))
const SalesCollectionPage = lazy(() => import('@/features/reports/SalesCollectionPage'))
const CategorySalesPage = lazy(() => import('@/features/reports/CategorySalesPage'))
const DailySalesPage = lazy(() => import('@/features/reports/DailySalesPage'))
// [2026-11-25 Võ Hoàng] trang phụ: chính sách bán hàng (Core), sổ CSKH, nhật ký, cài đặt, giao diện bán hàng, đào tạo
const SellingPoliciesPage = lazy(() => import('@/features/backoffice/SellingPoliciesPage'))
const CskhLogPage = lazy(() => import('@/features/backoffice/CskhLogPage'))
const ActivityLogPage = lazy(() => import('@/features/backoffice/ActivityLogPage'))
const SettingsPage = lazy(() => import('@/features/backoffice/SettingsPage'))
const ShopThemePage = lazy(() => import('@/features/backoffice/ShopThemePage'))
const TrainingPage = lazy(() => import('@/features/backoffice/TrainingPage'))
// [2026-11-25 Võ Hoàng] Giao dịch thanh toán (tab ghim), kiểm tra gửi thuế, cấu hình QR và bill (đóng góp)
const PaymentTransactionsPage = lazy(() => import('@/features/payments/PaymentTransactionsPage'))
const TaxStatusPage = lazy(() => import('@/features/einvoice/TaxStatusPage'))
const QrConfigPage = lazy(() => import('@/features/qrConfig/QrConfigPage'))

export const router = createBrowserRouter(
  [
    {
      element: <RootLayout />,
      children: [
        // Màn bán ở trang chính /pos/ của shop (15/11/2026). /pos/sale (đường cũ) chuyển về /pos/ để liên kết cũ vẫn chạy.
        // Prototype cũ đọc tệp JSON đóng sẵn (sellingPolicies.json, realProducts.json — bản chụp dữ liệu website), không nối WP lẫn
        // kế toán: chỉ còn ở bản dữ liệu giả (mock), đường /pos/prototype.
        { index: true, element: <SaleScreen /> },
        { path: 'sale', element: <Navigate to={{ pathname: '/', search: typeof location === 'undefined' ? '' : location.search }} replace /> },
        ...(API_MODE === 'mock' ? [{ path: 'prototype', element: <LegacyPos /> }] : []),
        { path: 'orders', element: <OrdersPage /> },
        { path: 'returns', element: <ReturnsPage /> },
        { path: 'customers', element: <CustomersPage /> },
        { path: 'customer-lookup', element: <CustomerLookupPage /> },
        { path: 'overview', element: <OverviewPage /> },
        { path: 'shift', element: <ShiftPage /> },
        { path: 'sales-report', element: <SalesReportPage /> },
        { path: 'sales-summary', element: <SalesSummaryPage /> },
        { path: 'sales-collection', element: <SalesCollectionPage /> },
        { path: 'category-sales', element: <CategorySalesPage /> },
        { path: 'daily-sales', element: <DailySalesPage /> },
        { path: 'selling-policies', element: <SellingPoliciesPage /> },
        { path: 'cskh-log', element: <CskhLogPage /> },
        { path: 'activity-log', element: <ActivityLogPage /> },
        { path: 'settings', element: <SettingsPage /> },
        { path: 'shop-theme', element: <ShopThemePage /> },
        { path: 'training', element: <TrainingPage /> },
        { path: 'payments', element: <PaymentTransactionsPage /> },
        { path: 'einvoice-status', element: <TaxStatusPage /> },
        { path: 'qr-config', element: <QrConfigPage /> },
        { path: 'dev/api', element: <ApiCheckPage /> },
        { path: '*', element: <NotFound /> },
      ],
    },
  ],
  { basename },
)
