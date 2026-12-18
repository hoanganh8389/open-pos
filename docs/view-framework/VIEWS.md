# Kiểm kê route của giao diện POS

Nguồn react/src/app/router.tsx. Bảng theo dõi màn cấp route. Dialog, Sheet và màn trong tab cần được kiểm kê riêng trước khi tính mức sử dụng toàn POS. Dấu — là chưa có bằng chứng hoặc chưa áp dụng.

| Route | Màn | Tệp | Thành phần đã kiểm tra | Trạng thái |
|---|---|---|---|---|
| / | SaleScreen | react/src/features/sale/SaleScreen.tsx | — | Đang kiểm kê |
| sale | Navigate | react/src/app/router.tsx | — | Chuyển hướng |
| orders | OrdersPage | react/src/features/orders/OrdersPage.tsx | GridSortHeader, lọc và tổng theo màn, ExcelExportButton | Tệp Excel đã đối chiếu qua Playwright |
| returns | ReturnsPage | react/src/features/returns/ReturnsPage.tsx | — | Đang kiểm kê |
| customers | CustomersPage | react/src/features/customers/CustomersPage.tsx | GridSortHeader và lọc từng cột, ExcelExportButton | Tệp Excel đã đối chiếu qua Playwright |
| customer-lookup | CustomerLookupPage | react/src/features/customers/CustomerLookupPage.tsx | — | Đang kiểm kê |
| overview | OverviewPage | react/src/features/overview/OverviewPage.tsx | — | Đang kiểm kê |
| shift | ShiftPage | react/src/features/shift/ShiftPage.tsx | — | Đang kiểm kê |
| sales-report | SalesReportPage | react/src/features/reports/SalesReportPage.tsx | DataGrid, lọc, sắp xếp, tổng, Pagination | Đã có bằng chứng |
| sales-summary | SalesSummaryPage | react/src/features/reports/SalesSummaryPage.tsx | DataGrid, lọc, sắp xếp, tổng, Pagination | Đã có bằng chứng |
| sales-collection | SalesCollectionPage | react/src/features/reports/SalesCollectionPage.tsx | DataGrid, lọc, sắp xếp, tổng, Pagination | Đã có bằng chứng |
| category-sales | CategorySalesPage | react/src/features/reports/CategorySalesPage.tsx | DataGrid, lọc, sắp xếp, tổng | Đã có bằng chứng |
| daily-sales | DailySalesPage | react/src/features/reports/DailySalesPage.tsx | DataGrid, lọc, sắp xếp, tổng | Đã có bằng chứng |
| selling-policies | SellingPoliciesPage | react/src/features/backoffice/SellingPoliciesPage.tsx | — | Đang kiểm kê |
| cskh-log | CskhLogPage | react/src/features/backoffice/CskhLogPage.tsx | — | Đang kiểm kê |
| activity-log | ActivityLogPage | react/src/features/backoffice/ActivityLogPage.tsx | — | Đang kiểm kê |
| settings | SettingsPage | react/src/features/backoffice/SettingsPage.tsx | — | Đang kiểm kê |
| shop-theme | ShopThemePage | react/src/features/backoffice/ShopThemePage.tsx | — | Đang kiểm kê |
| training | TrainingPage | react/src/features/backoffice/TrainingPage.tsx | — | Đang kiểm kê |
| payments | PaymentTransactionsPage | react/src/features/payments/PaymentTransactionsPage.tsx | Pagination, ExcelExportButton | Tệp Excel đã đối chiếu qua Playwright |
| einvoice-status | TaxStatusPage | react/src/features/einvoice/TaxStatusRoute.tsx | — | Đang kiểm kê |
| qr-config | QrConfigPage | react/src/features/qrConfig/QrConfigPage.tsx | — | Đang kiểm kê |
| internal-transfers | ChuyenKhoPage | react/src/features/khoChuyen/ChuyenKhoPage.tsx | Pagination | Đang kiểm kê |
| transfer-log | TransferLogPage | react/src/features/khoChuyen/TransferLogPage.tsx | — | Đang kiểm kê |
| transfer-requests | ChuyenKhoPage | react/src/features/khoChuyen/ChuyenKhoPage.tsx | Pagination | Đang kiểm kê |
| internal-transfer-report | InternalTransferReportPage | react/src/features/khoChuyen/InternalTransferReportPage.tsx | Pagination, ExcelExportButton | Tệp Excel đã đối chiếu qua Playwright |
| cash-fund | CashFundPage | react/src/features/quy/CashFundPage.tsx | useSubmitGuard | Ghi thu chi, xóa, cài đặt và đối chiếu số dư đã kiểm thử |
| money-transfer | MoneyTransferPage | react/src/features/quy/MoneyTransferPage.tsx | useSubmitGuard | Form dùng chung. Luồng hộp thoại và làm mới sổ quỹ đã kiểm thử |
| money-transfer-create | MoneyTransferCreatePage | react/src/features/quy/MoneyTransferCreatePage.tsx | useSubmitGuard | Form dùng chung. Luồng hộp thoại và làm mới sổ quỹ đã kiểm thử |
| stock-report | StockReportPage | react/src/features/khoTonXuat/StockReportPage.tsx | GridSortHeader, lọc và tổng theo màn | Đang kiểm kê |
| stock-ledger | StockLedgerPage | react/src/features/khoTonXuat/StockLedgerPage.tsx | —, ExcelExportButton | Tệp Excel đã đối chiếu qua Playwright |
| stock-card | StockCardPage | react/src/features/khoTonXuat/StockCardPage.tsx | —, ExcelExportButton | Tệp Excel đã đối chiếu qua Playwright |
| adjustment-export | AdjustmentExportPage | react/src/features/khoTonXuat/AdjustmentExportPage.tsx | useSubmitGuard | Khóa lưu, giữ phiếu khi lỗi và tải lại danh sách đã kiểm thử |
| stock-max-existing | StockMaxExistingPage | react/src/features/thietLap/StockMaxExistingPage.tsx | — | Đang kiểm kê |
| stock-max-new | StockMaxNewPage | react/src/features/thietLap/StockMaxNewPage.tsx | — | Đang kiểm kê |
| shelf-layout | ShelfLayoutPage | react/src/features/thietLap/ShelfLayoutPage.tsx | — | Đang kiểm kê |
| transfer-request-form | TransferRequestFormPage | react/src/features/khoChuyen/TransferRequestFormPage.tsx | useSubmitGuard | Khóa lưu, giữ phiếu khi lỗi và tải lại danh sách đã kiểm thử |
| dev/api | ApiCheckPage | react/src/features/dev/ApiCheckPage.tsx | — | Đang kiểm kê |
| * | NotFound | — | — | Đang kiểm kê |
