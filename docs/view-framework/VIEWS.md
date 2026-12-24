# Kiểm kê route của giao diện POS

Nguồn react/src/app/router.tsx. Đo lại 22/12/2026 trên nhánh feat/pos-ui-lifecycle-views bằng cách đọc mã từng màn và chạy test (không đếm import). Chi tiết thay đổi và số test ở VALIDATION.md (mục "Bằng chứng nhánh · Vòng đời giao diện").

## Cách tính

Một route **Đạt** khi đủ cả năm điều, mỗi điều có test:

1. Khung và bảng dùng chung: PageShell; danh sách qua DataTable / DataGrid; rỗng qua EmptyRow hoặc PageState.
2. Trạng thái đọc qua ma trận app/stateMatrix/stateMatrix.test.tsx: đang tải, lỗi 500, không có quyền 403, dữ liệu cũ khi làm mới lỗi.
3. Mọi nút ghi khoá đồng bộ bằng useSubmitGuard (hoặc cờ state đặt ngay trong sự kiện bấm), không dựa vào isPending của mutation.
4. Hộp form: Esc / X / Huỷ đi qua useDirtyGuard khi có nháp; focus trả về nút mở (restoreFocus); trang form có cảnh báo rời trang khi còn thay đổi.
5. Xuất Excel qua ExcelExportButton; ba khổ màn 390×844, 768×1024, 1366×768 qua e2e/responsive.spec.ts.

Mức dùng chung = route Đạt / route áp dụng. Route áp dụng là 36 route ngoài luồng bán (thêm expiring-products ngày 22/12). Không tính /, sale, dev/api, *.

**Kết quả: 36 / 36 = 100 %** (tích hợp đợt 2, feat/pos-tich-hop-framework-dot2: MaxRequestScreen đã đạt ở nhánh sửa nhỏ + route mới expiring-products đạt ở nhánh Theo dõi sản phẩm; trước 33 / 35).

Nhánh sửa nhỏ (35 / 35, trước khi có expiring-products): Đo lại 22/12/2026 trên nhánh feat/pos-sua-nho-dot2 sau khi sửa MaxRequestScreen (stock-max-existing, stock-max-new): bản đang soạn giữ khi chuyển tab, hỏi trước khi bỏ nháp, cảnh báo rời trang; tab Phiếu cũ xuất Excel qua ExcelExportButton.

| Route | Màn | Tệp (react/src) | Thành phần dùng chung đã đọc mã | Bằng chứng | Kết quả |
|---|---|---|---|---|---|
| / | SaleScreen | features/sale/SaleScreen.tsx | PosButton, PosInput, PosTable (shared/ui/pos) | Ngoại lệ I-0: chỉ thêm test. Ba khổ màn + Tab/Shift+Tab đã chạy Playwright | Không tính |
| sale | Navigate | app/router.tsx | — | Chuyển hướng | Không tính |
| orders | OrdersPage | features/orders/OrdersPage.tsx | PageShell, DataTable, GridSortHeader, EmptyRow, PageState, ExcelExportButton; OrderDetailDialog, CollectOrderDebtDialog (useSubmitGuard, restoreFocus) | Ma trận, Excel khoá, ba khổ màn | Đạt (ngoại lệ đề xuất: hộp thu nợ không hỏi lại khi đóng) |
| returns | ReturnsPage | features/returns/ReturnsPage.tsx | PageShell, DataTable, GridSortHeader, EmptyRow, PageState, useSubmitGuard; ReturnDialog, ReturnDetail (restoreFocus) | Ma trận, ba khổ màn | Đạt |
| customers | CustomersPage | features/customers/CustomersPage.tsx | PageShell, DataTable, GridSortHeader, EmptyRow, PageState, ExcelExportButton; Add/EditCustomerDialog (FormActions, useSubmitGuard) | Ma trận, ba khổ màn | Đạt |
| customer-lookup | CustomerLookupPage | features/customers/CustomerLookupPage.tsx | PageShell, DataTable, EmptyRow, PageState, LoadingState, ErrorState, useSubmitGuard | Ma trận (bước tra trước), test khoá tra cứu, ba khổ màn | Đạt (sửa: lỗi máy chủ trước bị nuốt thành "Không tra được") |
| overview | OverviewPage | features/overview/OverviewPage.tsx | PageShell, DataTable, EmptyRow, PageState, ExcelExportButton | Ma trận, Excel khoá, ba khổ màn | Đạt |
| shift | ShiftPage | features/shift/ShiftPage.tsx | PageShell, LoadingState, ErrorState, useSubmitGuard | Ma trận, ba khổ màn | Đạt (sửa: làm mới lỗi khi đang có số ca trước bị im lặng) |
| sales-report | SalesReportPage | features/reports/SalesReportPage.tsx | PageShell, DataGrid, Pagination, ReportActions | Ma trận, ba khổ màn | Đạt |
| sales-summary | SalesSummaryPage | features/reports/SalesSummaryPage.tsx | PageShell, DataGrid, Pagination | Ma trận, ba khổ màn | Đạt |
| sales-collection | SalesCollectionPage | features/reports/SalesCollectionPage.tsx | PageShell, DataGrid, Pagination | Ma trận, ba khổ màn | Đạt |
| category-sales | CategorySalesPage | features/reports/CategorySalesPage.tsx | PageShell, DataGrid | Ma trận, ba khổ màn | Đạt |
| daily-sales | DailySalesPage | features/reports/DailySalesPage.tsx | PageShell, DataGrid | Ma trận, ba khổ màn | Đạt |
| selling-policies | SellingPoliciesPage | features/backoffice/SellingPoliciesPage.tsx | PageShell, DataTable, PageState (rỗng), ExcelExportButton, Dialog restoreFocus | Ma trận, Excel khoá, ba khổ màn | Đạt |
| cskh-log | CskhLogPage | features/backoffice/CskhLogPage.tsx | PageShell, DataTable, EmptyRow, PageState, ExcelExportButton | Ma trận + rỗng, Excel khoá, ba khổ màn | Đạt |
| activity-log | ActivityLogPage | features/backoffice/ActivityLogPage.tsx | PageShell, DataTable, EmptyRow, PageState | Ma trận, ba khổ màn | Đạt |
| settings | SettingsPage | features/backoffice/SettingsPage.tsx | PageShell, PageState, useSubmitGuard, useDirtyGuard (beforeunload) | Ma trận, 3 test vòng đời, Enter gửi 1 POST (Playwright), ba khổ màn | Đạt |
| shop-theme | ShopThemePage | features/backoffice/ShopThemePage.tsx | PageShell, PageState, AlertDialog restoreFocus, useSubmitGuard | Ma trận, test bấm đôi (đỏ trên mã cũ: 2 POST), ba khổ màn | Đạt (sửa) |
| training | TrainingPage | features/backoffice/TrainingPage.tsx | PageShell, PageState (rỗng) | Ma trận, ba khổ màn | Đạt (chỉ đọc) |
| payments | PaymentTransactionsPage | features/payments/PaymentTransactionsPage.tsx | PageShell, DataTable, Pagination, PageState, ExcelExportButton | Ma trận + rỗng, ba khổ màn | Đạt |
| einvoice-status | TaxStatusPage | features/einvoice/TaxStatusRoute.tsx | PageShell, DataTable, PageState, ExcelExportButton; hộp thao tác thuế, gửi email, gửi lại, điều chỉnh (useSubmitGuard, restoreFocus) | Ma trận, 2 test bấm đôi (đỏ trên mã cũ), ba khổ màn | Đạt (sửa) |
| qr-config | QrConfigPage | features/qrConfig/QrConfigPage.tsx | PageShell, PageState, useSubmitGuard, useDirtyGuard (beforeunload) | Ma trận, test bấm đôi, ba khổ màn | Đạt |
| internal-transfers | ChuyenKhoPage | features/khoChuyen/ChuyenKhoPage.tsx | PageShell, DataTable, Pagination, EmptyRow, PageState, ExcelExportButton; TransferDetail (useSubmitGuard lưu ghi chú), AskDialog (useSubmitGuard, restoreFocus) | Ma trận, test lưu ghi chú bấm đôi, ba khổ màn | Đạt (sửa) |
| transfer-log | TransferLogPage | features/khoChuyen/TransferLogPage.tsx | PageShell, DataTable, PageState (rỗng) | Ma trận, ba khổ màn | Đạt |
| transfer-requests | ChuyenKhoPage | features/khoChuyen/ChuyenKhoPage.tsx | Cùng phần tử với internal-transfers (router không truyền tham số) | Ma trận qua component, ba khổ màn riêng route | Đạt |
| internal-transfer-report | InternalTransferReportPage | features/khoChuyen/InternalTransferReportPage.tsx | PageShell, DataTable, Pagination, EmptyRow, PageState, ExcelExportButton | Ma trận, ba khổ màn | Đạt |
| cash-fund | CashFundPage | features/quy/CashFundPage.tsx | PageShell, DataTable, EmptyRow, PageState, ExcelExportButton, useSubmitGuard, useDirtyGuard (hộp ghi + cài đặt), ConfirmDialog | Ma trận, 5 test vòng đời quỹ, bàn phím Playwright, ba khổ màn | Đạt |
| money-transfer | MoneyTransferPage | features/quy/MoneyTransferPage.tsx | PageShell, DataTable, EmptyRow, PageState, TransferForm, useSubmitGuard, useDirtyGuard | Ma trận + rỗng, ba khổ màn | Đạt |
| money-transfer-create | MoneyTransferCreatePage | features/quy/MoneyTransferCreatePage.tsx | PageShell, ErrorState, TransferForm, useSubmitGuard, useDirtyGuard (beforeunload) | Ma trận, ba khổ màn | Đạt |
| stock-report | StockReportPage | features/khoTonXuat/StockReportPage.tsx | PageShell, DataTable, GridSortHeader, EmptyRow, PageState, ExcelExportButton ("Xuất đầy đủ") | Ma trận + rỗng, ba khổ màn | Đạt |
| stock-ledger | StockLedgerPage | features/khoTonXuat/StockLedgerPage.tsx | PageShell, DataTable, GridSortHeader, EmptyRow, PageState, ExcelExportButton | Ma trận + rỗng, ba khổ màn | Đạt |
| stock-card | StockCardPage | features/khoTonXuat/StockCardPage.tsx | PageShell, DataTable, EmptyRow, PageState, LoadingState, ErrorState, ExcelExportButton, Dialog restoreFocus | Ma trận (?sku), ba khổ màn | Đạt |
| expiring-products | ExpiringProductsPage | features/khoTonXuat/ExpiringProductsPage.tsx | PageShell (thanh lọc FilterBar qua filters), ReportSplitLayout + GroupSidebar, DataTable, GridSortHeader, ColumnFilterInput, PageState, ExcelExportButton (useSubmitGuard bên trong), RefreshButton, Dialog restoreFocus | Ma trận (rỗng, 500, 403, dữ liệu cũ), so khớp bản chạy thật trang PHP cũ (expiringProducts.test.tsx 18 test), e2e expiring-products 6 test (bàn phím, Excel thật, has_hsd + nhóm + xoá lọc, hộp chi tiết 3 khổ), ba khổ màn responsive | Đạt (22/12, thay trang PHP Pos Expiring) |
| adjustment-export | AdjustmentExportPage | features/khoTonXuat/AdjustmentExportPage.tsx | PageShell, DataTable, EmptyRow, PageState, ExcelExportButton, useSubmitGuard, useDirtyGuard | Ma trận, 2 test vòng đời, bàn phím Playwright, ba khổ màn | Đạt (sửa: Esc ở ô tìm đóng cả hộp, mất phiếu) |
| stock-max-existing | StockMaxExistingPage | features/thietLap/MaxRequestScreen.tsx | PageShell, DataTable, EmptyRow, PageState, ExcelExportButton, useSubmitGuard, ConfirmDialog | Ma trận, ba khổ màn, maxRequest.test.tsx (vòng đời phiếu đang soạn 7 ca), e2e/stock-max-lifecycle.spec.ts | Đạt: trình soạn luôn gắn (ẩn khi khác tab) nên chuyển tab không mất nháp; Đóng / mở phiếu khác hỏi qua useDirtyGuard (beforeUnload); tab Phiếu cũ dùng ExcelExportButton |
| stock-max-new | StockMaxNewPage | features/thietLap/MaxRequestScreen.tsx | Như stock-max-existing | Ma trận, ba khổ màn, maxRequest.test.tsx, e2e/stock-max-lifecycle.spec.ts | Đạt: như trên |
| shelf-layout | ShelfLayoutPage | features/thietLap/ShelfLayoutPage.tsx | PageShell, DataTable, PageState, useSubmitGuard, beforeunload khi còn thay đổi, Dialog + ConfirmDialog restoreFocus | Ma trận, ba khổ màn | Đạt |
| transfer-request-form | TransferRequestFormPage | features/khoChuyen/TransferRequestFormPage.tsx | PageShell, EmptyRow, PageState, LoadingState, ErrorState, useSubmitGuard, useDirtyGuard (hộp) | Ma trận, 2 test vòng đời, ba khổ màn | Đạt |
| dev/api | ApiCheckPage | features/dev/ApiCheckPage.tsx | — | Màn dev, không vào menu | Không tính (ngoại lệ dev) |
| * | NotFound | — | — | — | Không tính |

Bàn phím có kịch bản Playwright riêng (e2e/keyboard.spec.ts) ở màn bán, Sổ quỹ, Xuất điều chỉnh và Cài đặt. Các route còn lại dựa vào hành vi bàn phím của Radix trong components/ui và test Vitest của từng hộp.
