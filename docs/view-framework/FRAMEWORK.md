# Kiến trúc và thư viện giao diện

## ADR 01 · Phụ thuộc và điểm vào

WordPress nạp bizgpt-pos.php. Giữ installer, phân quyền, cấu hình bí mật, nonce, hook, proxy, lịch chạy và dữ liệu ở server. Shell đọc manifest Vite. Trong react/src, main.tsx khởi tạo phiên và app/router.tsx chọn tính năng. Các màn gọi hook, api/client.ts hoặc adapter WP tương ứng. Domain nằm trong packages/pos-core và các module nghiệp vụ. Không đưa luật tính tiền vào component dùng chung.

Đặt hàm ngày bán trong core/businessDate.ts, giữ đường xuất cũ ở features/checkout/checkout.ts. Dùng ngày theo đồng hồ cửa hàng, không cắt chuỗi UTC. hooks/index.ts, deNghiKetoan.ts và xdcKetoan.ts dùng thẳng core. Hàng đợi dự phòng nằm ở application/fallbackStore.ts, IndexedDB ở infrastructure/posDb.ts và bootSnapshot.ts, cổng hạn mức khuyến mãi ở api/promoLimits.ts (đường cũ features/promotions/promoLimits.ts chỉ re-export). Từ 22/12 check-architecture.mjs cấm api, application, infrastructure, core, shared, components và lib import bất kỳ thứ gì dưới features (kể cả import type và import động); canary check-architecture.test.mjs chạy trong npm run architecture.

Chạy npm run architecture trong react. Trình kiểm tra dùng trình phân giải TypeScript để kiểm tra import tĩnh, re-export và import động có chuỗi cố định trong src. Chặn shared và components/ui phụ thuộc features, mocks, api, app. Chặn api phụ thuộc trực tiếp module checkout cũ. Đồ thị bỏ qua import type. Phạm vi không bao gồm PHP, JS nạp động theo cấu hình, thư viện hoặc mã tạo khi chạy.

## ADR 02 · Dùng lại thành phần hiện có

| Nhu cầu | Tệp trong react/src | Hợp đồng và bằng chứng |
|---|---|---|
| Nút, input, thông báo và dialog | components/ui, index.css | Dùng primitive sẵn có, giữ nhãn và focus. Không chép DataGrid từ Open-Kế Toán |
| Danh sách và trạng thái | shared/ui/page.tsx, states.tsx | PageShell, FilterBar, DataTable, EmptyRow, PageState. Khi có dữ liệu cũ và refresh lỗi, vẫn cho đọc và thử lại |
| Lọc và báo cáo | shared/table/ColumnFilterInput.tsx, columnFilter.ts, shared/ui/reportLayout.tsx | Tách giá trị lọc khỏi render. Cần kiểm chứng tổng sau lọc và cấu hình cột từng màn |
| Biểu mẫu chứng từ | shared/ui/DocFormLayout.tsx, LineUnitCells.tsx, NumberCell.tsx | Enter chỉ commit một lần, không chuyển ký tự xuống dòng sang dialog. Esc khôi phục giá trị cũ |
| Tạo và sửa khách | shared/ui/FormActions.tsx, useSubmitGuard.ts | AddCustomerDialog và EditCustomerDialog đã dùng chung. Hai màn đã kiểm tra trong phạm vi này, chưa có mẫu số toàn hệ thống |
| Xác nhận | shared/overlay/ConfirmDialog.tsx | Xác nhận trước thao tác nghiệp vụ cần phê duyệt, giữ logic quyền tại server |
| Đóng hộp khi còn nháp | shared/overlay/useDirtyGuard.tsx | Esc, X, Huỷ và rời trang đi qua một hàm. Còn nháp thì hỏi "Bỏ thay đổi chưa lưu?", đang gửi thì không đóng. Kiểm bằng useDirtyGuard.test.tsx |
| Trả focus khi đóng hộp | components/ui/restore-focus.tsx, prop restoreFocus của DialogContent và AlertDialogContent | Mặc định tắt. Bật ở hộp ngoài luồng bán. Màn bán tự quản focus (I-0). Kiểm bằng restore-focus.test.tsx |
| Ma trận trạng thái | app/stateMatrix/stateMatrix.test.tsx, excelLock.test.tsx | Mỗi route ngoài luồng bán chạy đang tải, 500, 403, dữ liệu cũ. Thêm route mới thì thêm một dòng vào bảng của test |
| POS | shared/ui/pos, features/sale, features/customer, features/checkout | Dùng PosButton, PosInput, PosTable. Barcode, giỏ, thanh toán, in và chọn khách giữ trong feature tới khi chứng minh hành vi giống nhau |
| Hóa đơn | features/einvoice/pdfBlobUrl.ts, taxView.ts | Hai dialog dùng cùng bộ giải mã PDF. Trạng thái thuế có kiểm thử độc lập |

## Vòng đời

Form chịu trách nhiệm kiểm tra dữ liệu trước khi ghi, giữ lỗi cạnh trường nhập và chỉ gọi onDone sau khi server trả về. useSubmitGuard dùng ref chặn hai lần submit trong cùng lượt render. Trong khi ghi, khóa Huỷ, đóng qua Escape và các nút lưu. Khi thất bại cho sửa và thử lại. Đối chiếu bằng AddCustomerDialog.test.tsx, EditCustomerDialog.test.tsx và useSubmitGuard.test.tsx.

Giữ riêng xóa dòng nháp, hoàn hàng, hủy giao dịch và đảo sổ. Nếu thiếu xác nhận bán, giữ trạng thái cần đối soát. Không tự tạo khóa mới để gửi lại giao dịch chưa rõ kết quả. Cần kiểm tra mất phiên trên nhiều máy, cảnh báo đóng khi còn thay đổi, xung đột phiên bản, Sheet lồng nhau, giao diện nhỏ và máy in thật.

## Đo mức dùng chung

Mỗi dòng kiểm kê cần màn, thao tác, component, hành vi bàn phím, lỗi, quyền, test và ngoại lệ đã duyệt. Đối chiếu với video hoặc ca chạy thực tế. Đếm các màn đã xác minh trên tổng màn áp dụng. Không dùng số import, số tệp trong shared hoặc số module thay cho số màn.

## DataGrid dùng chung · 15/12/2026

Tách từ ReportGrid đang có. Năm màn DailySalesPage, CategorySalesPage, SalesCollectionPage, SalesReportPage và SalesSummaryPage dùng shared/table/DataGrid.tsx và grid.ts. Phạm vi 5/5 chỉ tính năm bảng bán hàng thuộc features/reports. Chưa tính độ phủ mọi màn POS.

GridColumn.value cung cấp giá trị hiển thị, sortValue tùy chọn dùng cho ngày nguồn. Nút tiêu đề cho phép nhấn Enter hoặc click để tăng, giảm rồi về thứ tự ban đầu. aria-sort biểu thị hướng. Giá trị số xếp theo số, chữ theo tiếng Việt. Các hàng đồng hạng giữ thứ tự. Khi máy chủ phân trang, chỉ sắp xếp trang đang xem. Tổng toàn kỳ lấy từ máy chủ, lọc theo cột thì tính lại trên các hàng khớp của trang. Excel tải các trang theo giới hạn cũ, dùng chung gridRows rồi xuất. useSubmitGuard ngăn gửi yêu cầu xuất lần nữa trong lúc chạy.

ARCH-2 tăng 8 lên 9 vì đã tách bảng khỏi module báo cáo và kiểm tra lại cả năm màn. Chưa tăng điểm loại bỏ legacy.

### Đơn hàng và tồn kho · 16/12/2026

OrdersPage và StockReportPage dùng chung GridSortHeader, useGridSort và sortRows với DataGrid. Phần thân, dữ liệu lọc và tổng nghiệp vụ vẫn thuộc từng màn. Đơn hàng giữ thanh toán dạng chọn chính xác, cột Bán tiếp, mở chi tiết và quy tắc loại đơn kế toán khỏi tổng. Tồn kho giữ tách đơn vị bán và phần lẻ. Cột này không hỗ trợ sắp xếp vì các hàng có thể khác quy cách. Bảng và Excel đầy đủ dùng cùng thứ tự đang xem. Danh sách route đầu tiên nằm trong VIEWS.md.

## Tách phụ thuộc API · 17/12/2026

Ba luồng báo cáo ngày, hạn mức khuyến mãi và quỹ đã chuyển phần logic dùng chung xuống core hoặc adapter lên lớp API. Các re-export giữ đường import cũ. Gate kiến trúc kiểm 310 module, 0 vòng lặp và 124 thao tác API. Điểm ARCH-1 tăng một.

### Ranh giới bootstrap và danh sách khách · 17/12/2026

Kho snapshot thuộc infrastructure. Application quản lý tải bootstrap và chế độ fallback. Đường import cũ qua re-export giữ một instance store. Architecture gate cấm API import bất kỳ feature nào, kể cả đường dẫn tương đối. Mở rộng sắp xếp dùng chung ở danh sách khách, bảo toàn lọc, chọn khách và Excel.

### Bảo vệ lần chốt đơn và lịch sử hoàn

useCheckout dùng khóa submit chung cho xác nhận, gửi lại và bán dự phòng. Đơn đang có checkoutAttempt giữ dữ liệu và khóa hiện tại. ReturnsPage dùng GridSortHeader với đúng giá trị ngày nguồn, giữ các bộ lọc và tổng theo dòng hiện. Xuất Excel theo thứ tự đang xem.

## Phân trang dùng chung · 17/12/2026

Pagination nhận số trang đếm từ 1. Giao dịch thanh toán giữ API đếm từ 0 và đổi chỉ số ở biên màn. Cửa sổ nút số của ngân hàng giữ nguyên. Báo cáo giữ số dòng và tổng kỳ. Chuyển kho giữ nút lùi và tiến. Có sáu component màn thực tế và bảy route, vì hai route chuyển kho cùng dùng một màn. Số này mô tả phạm vi phân trang.

## Nút xuất Excel · 17/12/2026

ExcelExportButton nhận điều kiện có dữ liệu, câu báo khi rỗng và thao tác tạo tệp của màn. Nút dùng useSubmitGuard để khóa đồng bộ và mở lại khi lỗi. Đơn hàng và Khách hàng dùng các dòng sau lọc cột và sắp xếp. Giao dịch thanh toán dùng trang hiện tại và tổng tiền của trang.

## Xuất Excel màn kho · 17/12/2026

Thẻ kho xuất mã hàng đã chọn, kỳ và tồn lũy kế. Sổ kho xuất các dòng sau lọc và sắp xếp. Báo cáo chuyển kho xuất các dòng của trang hiện tại theo bộ lọc đã áp dụng. Cả ba dùng ExcelExportButton để khóa xuất lặp và báo lỗi.

## Vòng đời lưu phiếu kho · 17/12/2026

Xuất điều chỉnh và Đề nghị chuyển kho dùng useSubmitGuard để khóa lưu đồng bộ và chặn đóng hộp trong lúc yêu cầu còn xử lý. Kiểm tra dữ liệu chạy trước khóa lưu. Mutation tiếp tục làm mới danh sách và chi tiết qua React Query. Lỗi giữ bản nháp để thử lại.

## Vòng đời lưu phiếu chuyển tiền · 17/12/2026

Phiếu chuyển tiền trên danh sách và trang tạo dùng chung TransferForm và useSubmitGuard. Hộp thoại chặn đóng trong lúc lưu. Lỗi giữ bản nháp. Lưu thành công làm mới danh sách và sổ quỹ.

## Ghi Sổ quỹ · 18/12/2026

Sổ quỹ dùng một useSubmitGuard cho ghi thu chi, xóa bút toán và lưu cài đặt. Hộp thoại giữ bản nháp khi lỗi. Hộp xác nhận xóa giữ bút toán đã chọn để thử lại. React Query dùng dữ liệu trả về để cập nhật số dư của kỳ đang xem.

## Bootstrap, cấu hình WordPress và bán dự phòng · 18/12/2026

Application State chứa useBootstrap, các quyền đọc từ bootstrap và trạng thái bán dự phòng. Infrastructure sở hữu hợp đồng cấu hình và menu từ vỏ WordPress. API dùng cấu hình trực tiếp từ Infrastructure. Cổng kiểm từ chối đường import ngược từ API và Infrastructure tới Application State, app hoặc feature.

## Chạy cổng phát hành local từ commit Git

Trên Windows, dùng Node 24, PHP và trình duyệt Playwright đã cài. Truyền ZIP của bản đã xác minh trước đó để diễn tập rollback.

```powershell
.\tools\Invoke-PosLocalChecks.ps1 -Php C:\path\to\php.exe -PreviousArchive C:\path\to\tgs_pos-release.zip
```

Runner lấy HEAD qua Git archive, cài dependency sạch và xây bản hybrid trong thư mục riêng. Kết quả in SHA nguồn, đường dẫn ZIP và SHA-256. Dùng bộ REST multisite trên WordPress dùng riêng để bổ sung kiểm thử server.

## Vòng đời hộp, trạng thái và khổ màn · 22/12/2026

Thêm hai phần nhỏ vào thư viện có sẵn, không thêm khung giao diện mới.

- restoreFocus trên DialogContent và AlertDialogContent. Radix không trả focus cho hộp điều khiển bằng state vì không có Trigger. FocusOrigin ghi phần tử đang có focus ngay lúc hộp render, trước khi ô autoFocus lấy focus. Khi đóng, nếu focus rơi về body hoặc còn trong hộp đã đóng thì trả về nút mở. Màn tự xử lý onCloseAutoFocus và gọi preventDefault thì màn đó thắng.
- useDirtyGuard({ dirty, onClose, isBusy, beforeUnload }) trả onOpenChange, requestClose và dialog. Hộp hỏi là ConfirmDialog lồng, Esc chỉ đóng hộp hỏi và giữ nháp. ConfirmDialog có thêm cancelLabel. ExcelExportButton nhận children để đổi chữ nút.

Esc của Radix nghe ở document pha capture nên ô nhập không chặn được bằng onKeyDown. Muốn Esc trong ô tìm chỉ xoá chữ thì xử lý ở onEscapeKeyDown của DialogContent, như hộp tạo phiếu Xuất điều chỉnh.

Không có kiểm phiên bản lạc quan: API ghi không nhận If-Match hay số phiên bản. 409 hiện có là xung đột nghiệp vụ (đổi chi nhánh, trùng số điện thoại, ca đã mở). Màn hiện thông báo máy chủ và giữ nháp. Không tự dựng xung đột phiên bản ở giao diện.

Trình soạn nằm trong tab của trang (không phải hộp), như Đăng ký max: giữ trình soạn luôn gắn và chỉ ẩn khi sang tab khác (`hidden`), để chuyển tab không xoá nháp; Đóng / mở phiếu khác đi qua useDirtyGuard với beforeUnload (MaxRequestScreen.tsx).

Màn chỉ dành cho nhà phát triển (dev/api) chỉ đăng ký route khi chạy dữ liệu giả; bản hybrid và real không có route lẫn chunk.

Bằng chứng: VIEWS.md (36/36 route đạt ở tích hợp đợt 2; 35/35 ở nhánh sửa nhỏ) và VALIDATION.md (mục "Bằng chứng nhánh · Vòng đời giao diện", "Sửa nhỏ đợt 2").

## Theo dõi sản phẩm sang React · 22/12/2026

Màn expiring-products chỉ ghép thành phần sẵn có, không thêm thành phần chung mới: PageShell (FilterBar qua filters), ReportSplitLayout + GroupSidebar (thay chip nhóm chiến lược), DataTable + GridSortHeader + ColumnFilterInput (thay pos-smart-grid), PageState (đang tải / rỗng / lỗi có Thử lại), ExcelExportButton + downloadXlsx (thay pos-table-excel-tools), Dialog với restoreFocus (hộp chi tiết HSD). Dữ liệu qua wpRest.get('/expiring-products') trong api/expiringProducts.ts và hook useExpiringProducts ở api/hooks/khoTonXuat.ts; logic thuần ở features/khoTonXuat/expiringRows.ts. Ngày tên tệp Excel lấy từ core/businessDate (localBusinessDate), hiển thị dd/mm/yyyy.

REST mới GET /tgs-pos/v1/expiring-products (hsd_filter all|has_hsd) dùng cùng permission_callback can_use như các route kho khác (đăng nhập → TGS_POS_Rest_Guard::site_denied → TGS_POS_Permission::current_user_can_use_pos), nên bản vá SEC-01 tập trung sẽ áp luôn cho route này. Không gọi tsm. Handler AJAX cũ tgs_pos_get_expiring_products giữ lại và nay kiểm thêm quyền POS (403).

Gỡ theo: trang PHP Pos Expiring đổi hướng qua TGS_POS_React_Shell::redirect_retired (302 về /pos/expiring-products/ giữ query; trong iframe hoặc compact_embed trả 410 kèm link mở ở cửa sổ trên). Lớp layout PHP chung (pos-layout-common + 3 partial, 12 JS, 3 CSS) hết chỗ dùng và đã gỡ; các hành vi chung của layout cũ (cỡ chữ, tự tải lại, đồng bộ tab, đổi mật khẩu, bảng thẻ trên điện thoại) do vỏ React đảm nhận.

