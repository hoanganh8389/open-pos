import { lazy } from 'react'
import { Navigate, createBrowserRouter } from 'react-router-dom'
import { ROUTER_BASENAME as basename } from '@/infrastructure/posBoot'
import { NotFound, RootLayout } from './shell/RootLayout'
import { RouteError } from './shell/RouteError'

// [2026-12-22] RULE-4-F1: màn dev /dev/api (chạy thử chuỗi client → API, có chốt đơn) chỉ có ở bản dev / mock. Bản hybrid / real
// (vỏ WP, API thật) không có route lẫn chunk: Vite thay import.meta.env lúc build nên nhánh import bị bỏ hẳn.
const DEV_API_ROUTE = import.meta.env.VITE_API_MODE !== 'hybrid' && import.meta.env.VITE_API_MODE !== 'real'
const ApiCheckPage = DEV_API_ROUTE ? lazy(() => import('@/features/dev/ApiCheckPage')) : null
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
const TaxStatusPage = lazy(() => import('@/features/einvoice/TaxStatusRoute')) // NT-BH-118: ẩn khi kế toán phát hành (công tắc BH17 invoiceHold)
const QrConfigPage = lazy(() => import('@/features/qrConfig/QrConfigPage'))
// [2026-11-25 Võ Hoàng] kho: phiếu chuyển kho, nhật ký thay đổi, đề nghị chuyển kho, báo cáo chuyển kho nội bộ
// [2026-12-02 Võ Hoàng] "Phiếu chuyển kho" + "Đề nghị chuyển kho" gộp thành màn "Chuyển kho" (theo luồng); hai đường cũ mở màn gộp (đóng góp)
const ChuyenKhoPage = lazy(() => import('@/features/khoChuyen/ChuyenKhoPage'))
const TransferLogPage = lazy(() => import('@/features/khoChuyen/TransferLogPage'))
const InternalTransferReportPage = lazy(() => import('@/features/khoChuyen/InternalTransferReportPage'))
// [2026-11-25 Võ Hoàng] quỹ: sổ quỹ két, phiếu chuyển tiền (danh sách + tạo / sửa)
const CashFundPage = lazy(() => import('@/features/quy/CashFundPage'))
const MoneyTransferPage = lazy(() => import('@/features/quy/MoneyTransferPage'))
const MoneyTransferCreatePage = lazy(() => import('@/features/quy/MoneyTransferCreatePage'))
// [2026-11-25 Võ Hoàng] Kho: báo cáo tồn kho, sổ kho theo mặt hàng, thẻ kho chi tiết, phiếu xuất điều chỉnh (đóng góp)
const StockReportPage = lazy(() => import('@/features/khoTonXuat/StockReportPage'))
const StockLedgerPage = lazy(() => import('@/features/khoTonXuat/StockLedgerPage'))
const StockCardPage = lazy(() => import('@/features/khoTonXuat/StockCardPage'))
const AdjustmentExportPage = lazy(() => import('@/features/khoTonXuat/AdjustmentExportPage'))
// [2026-12-22] Theo dõi sản phẩm theo hạn dùng (thay trang PHP "Pos Expiring" — pos-expiring.php)
const ExpiringProductsPage = lazy(() => import('@/features/khoTonXuat/ExpiringProductsPage'))
// [2026-11-25 Võ Hoàng] Thiết lập: đăng ký max hàng có sẵn / hàng mới, sắp xếp kệ kiểm kho (đóng góp)
const StockMaxExistingPage = lazy(() => import('@/features/thietLap/StockMaxExistingPage'))
const StockMaxNewPage = lazy(() => import('@/features/thietLap/StockMaxNewPage'))
const ShelfLayoutPage = lazy(() => import('@/features/thietLap/ShelfLayoutPage'))
// [2026-11-25 Võ Hoàng] Kho: tạo / sửa đề nghị chuyển kho (?edit_po_id=) (đóng góp)
const TransferRequestFormPage = lazy(() => import('@/features/khoChuyen/TransferRequestFormPage'))
// [2026-12-31 Võ Hoàng] Shop chế độ local: hộp thư đi + đối soát đêm + phiếu BH10 bán quá tồn (không có trang cũ) (đóng góp)
const LocalSyncPage = lazy(() => import('@/features/localSync/LocalSyncPage'))

export const router = createBrowserRouter(
  [
    {
      element: <RootLayout />,
      // [2026-11-26 Võ Hoàng] Lỗi khi mở màn (kể cả tệp màn cũ sau khi cập nhật bản) → màn lỗi tiếng Việt / tự tải lại (đóng góp)
      errorElement: <RouteError />,
      children: [
        // Màn bán ở trang chính /pos/ của shop (15/11/2026). /pos/sale (đường cũ) chuyển về /pos/ để liên kết cũ vẫn chạy.
        // [2026-11-25 Võ Hoàng] Bỏ màn prototype cũ /pos/prototype (chỉ có ở bản dữ liệu giả, không nối WP lẫn kế toán).
        { index: true, element: <SaleScreen /> },
        { path: 'sale', element: <Navigate to={{ pathname: '/', search: typeof location === 'undefined' ? '' : location.search }} replace /> },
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
        { path: 'internal-transfers', element: <ChuyenKhoPage /> },
        { path: 'transfer-log', element: <TransferLogPage /> },
        { path: 'transfer-requests', element: <ChuyenKhoPage /> },
        { path: 'internal-transfer-report', element: <InternalTransferReportPage /> },
        { path: 'cash-fund', element: <CashFundPage /> },
        { path: 'money-transfer', element: <MoneyTransferPage /> },
        { path: 'money-transfer-create', element: <MoneyTransferCreatePage /> },
        { path: 'stock-report', element: <StockReportPage /> },
        { path: 'stock-ledger', element: <StockLedgerPage /> },
        { path: 'stock-card', element: <StockCardPage /> },
        { path: 'adjustment-export', element: <AdjustmentExportPage /> },
        { path: 'expiring-products', element: <ExpiringProductsPage /> },
        { path: 'stock-max-existing', element: <StockMaxExistingPage /> },
        { path: 'stock-max-new', element: <StockMaxNewPage /> },
        { path: 'shelf-layout', element: <ShelfLayoutPage /> },
        { path: 'transfer-request-form', element: <TransferRequestFormPage /> },
        { path: 'local-sync', element: <LocalSyncPage /> },
        ...(ApiCheckPage ? [{ path: 'dev/api', element: <ApiCheckPage /> }] : []),
        { path: '*', element: <NotFound /> },
      ],
    },
  ],
  { basename },
)
