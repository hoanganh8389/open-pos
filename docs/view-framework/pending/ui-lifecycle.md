# Vòng đời giao diện, trạng thái và khổ màn (chờ duyệt)

Nhánh feat/pos-ui-lifecycle-views, gốc feat/pos-dong-bo-main-vao-dev (733c68b3). Chưa đẩy, chưa mở PR. Tài liệu này đề xuất trạng thái. ACCEPTANCE-CHECKLIST, PROGRESS, CHANGELOG và VALIDATION chưa sửa.

## 1. Mức dùng chung theo route (ARCH-2 / PH-4)

Đo bằng cách đọc mã từng màn và chạy test, không đếm import. Tiêu chí và bảng đầy đủ ở VIEWS.md.

- Route áp dụng: 35 route ngoài luồng bán. Không tính /, sale, dev/api, *.
- Route đạt: 33.
- **Mức dùng chung: 33 / 35 = 94,3 %.**
- Chưa đạt: stock-max-existing và stock-max-new (cùng MaxRequestScreen).
  - Chuyển tab khi đang sửa phiếu làm editor unmount, mất nháp mà không hỏi.
  - Tab "Phiếu cũ (website)" (LegacyStockMax) còn dùng ExportButton với cờ state, không qua ExcelExportButton.
- Màn bán (/) không tính, theo luật I-0. Chỉ thêm test Playwright ở đây, không sửa mã.

## 2. Thay đổi

### Thành phần dùng chung (mở rộng tối thiểu, không thêm khung mới)

| Tệp | Thay đổi |
|---|---|
| components/ui/restore-focus.tsx (mới) | FocusOrigin và useRestoreFocus. Trả focus về nút mở khi hộp điều khiển bằng state đóng |
| components/ui/dialog.tsx, alert-dialog.tsx | Prop restoreFocus, mặc định tắt |
| shared/overlay/useDirtyGuard.tsx (mới) | Esc, X, Huỷ và rời trang đi qua một hàm. Còn nháp thì hỏi lại, đang gửi thì chặn đóng. beforeunload chỉ gắn khi còn nháp |
| shared/overlay/ConfirmDialog.tsx | Prop cancelLabel và restoreFocus |
| shared/ui/ExcelExportButton.tsx | Prop children để đổi chữ nút |

### Màn ngoài luồng bán

- **restoreFocus** bật ở 30 hộp trong backoffice, einvoice, khoChuyen, khoTonXuat, orders, quy, returns và thietLap.
- **useDirtyGuard** dùng ở:
  - Sổ quỹ: hộp ghi thu chi và hộp cài đặt.
  - Phiếu chuyển tiền: hộp, và trang tạo (beforeunload).
  - Xuất điều chỉnh: hộp tạo phiếu.
  - Đề nghị chuyển kho: hộp.
  - Cài đặt và Cấu hình QR: beforeunload.
- **useSubmitGuard thay isPending hoặc thêm khoá mới** ở:
  - Cài đặt, Cấu hình QR, Tra cứu khách.
  - Hộp thao tác thuế, gửi email, gửi lại, điều chỉnh hoá đơn.
  - Đăng ký max, Sắp kệ.
  - Đổi giao diện bán, Lưu ghi chú phiếu chuyển kho.
- **ExcelExportButton thay nút tự viết** ở 10 nút: CskhLog, SellingPolicies, TaxStatus, ChuyenKho, Overview, CashFund, StockReport ("Xuất đầy đủ"), AdjustmentExport (danh sách và chi tiết), và MaxRequestScreen (danh sách và chi tiết).
- **Trạng thái:**
  - CustomerLookup hiện ErrorState kèm câu của máy chủ và nút thử lại, thay vì nuốt lỗi thành "Không tra được".
  - ShiftPage báo khi làm mới lỗi mà số ca cũ vẫn đang hiện.

### Lỗi thật đã sửa (có test đỏ trên mã cũ)

| Lỗi | Bằng chứng mã cũ |
|---|---|
| Hộp thao tác hoá đơn thuế (lập lại) bấm đôi gửi hai lần | TaxStatusThaoTac.test.tsx đỏ |
| Gửi email hoá đơn bấm đôi gửi hai lần | TaxStatusThaoTac.test.tsx đỏ |
| Đổi giao diện bán bấm đôi gửi hai lần | ShopThemePage.test.tsx đỏ: 2 POST |
| Lưu ghi chú phiếu chuyển kho không khoá ngay khi bấm | TransferDetail.test.tsx đỏ: nút chưa khoá |
| Hộp điều khiển bằng state không trả focus về nút mở | restore-focus.test.tsx, keyboard.spec.ts |
| Esc trong ô tìm của hộp Xuất điều chỉnh đóng cả hộp, mất phiếu | khoTonXuat/dialogLifecycle.test.tsx, keyboard.spec.ts |
| Tra cứu khách nuốt lỗi máy chủ | CustomerLookupPage.test.tsx, ma trận |
| Ca làm việc im lặng khi làm mới lỗi | ma trận (stale) |

Với Cài đặt và Cấu hình QR, chưa tách được ca bấm đôi đỏ trên mã cũ. Mã cũ chỉ đỏ ở phần beforeunload mới thêm. Chuyển sang useSubmitGuard để đúng chuẩn.

## 3. Hộp thoại (POS-24 / PH-5)

| Hành vi | Cách làm | Test |
|---|---|---|
| Escape | Radix. Có nháp thì đi qua useDirtyGuard | useDirtyGuard.test.tsx, quy/khoTonXuat/khoChuyen dialogLifecycle.test.tsx |
| Giữ focus trong hộp và trả focus khi đóng | Radix FocusScope và restoreFocus | restore-focus.test.tsx, keyboard.spec.ts (Sổ quỹ, Xuất điều chỉnh) |
| Hỏi lại khi đóng còn nháp | useDirtyGuard: "Bỏ thay đổi" hoặc "Tiếp tục sửa" | như trên |
| Hộp lồng | Esc chỉ đóng hộp hỏi, giữ nháp, focus về ô nhập | useDirtyGuard.test.tsx, keyboard.spec.ts |
| Khoá gửi | useSubmitGuard (ref), đang gửi thì chặn đóng | test bấm đôi từng màn |
| Lỗi rồi thử lại | Giữ nháp, hiện câu máy chủ | SettingsPage.test.tsx (403 giữ nháp), test quỹ và kho |
| Xung đột phiên bản 409 | **Không hỗ trợ**: API không có If-Match hay số phiên bản. ShelfLayout trả updated_at nhưng không kiểm điều kiện. 409 hiện có là xung đột nghiệp vụ (đổi chi nhánh, trùng số điện thoại, ca đã mở): hiện câu máy chủ, giữ nháp | Không dựng giả ở giao diện |

Ngoại lệ đề xuất duyệt:

- CollectOrderDebtDialog không hỏi lại khi đóng. Đây là hộp thu nợ nhanh ở quầy, có "Huỷ (Esc)" và chỉ một ô số tiền.
- Hộp ở luồng bán (sale, checkout, customer, stock, EinvoiceDialog) giữ restoreFocus tắt, theo I-0.

## 4. Ma trận trạng thái (POS-25)

app/stateMatrix/stateMatrix.test.tsx chạy 34 trang route (component). transfer-requests dùng chung phần tử với internal-transfers.

| Trạng thái | Phủ |
|---|---|
| Đang tải | 34 / 34 |
| Lỗi 500 | 34 / 34 |
| Không có quyền 403 | 34 / 34 |
| Dữ liệu cũ khi làm mới lỗi | 34 / 34 |
| Rỗng | 5 màn: money-transfer, payments, stock-report, stock-ledger, cskh-log. Các màn khác có test rỗng riêng trong file test của màn, hoặc rỗng qua PageState |

Tổng cộng 141 test. excelLock.test.tsx có thêm 8 test (8 màn): bấm đôi chỉ tải một tệp, màn rỗng thì báo.

## 5. Khổ màn và bàn phím (POS-26)

- **e2e/responsive.spec.ts:** 3 khổ (390×844, 768×1024, 1366×768) × (màn bán + 35 route) = 108 test.
  - Kiểm không tràn ngang cả trang.
  - Mọi nút, ô nhập, liên kết đang hiện đều nằm trong khổ hoặc trong khung cuộn ngang của riêng nó.
- **e2e/keyboard.spec.ts** (4 test ở 1366):
  - Màn bán: Tab có vòng focus, Shift+Tab lùi.
  - Sổ quỹ: giữ focus trong hộp, Esc hỏi lại, Enter = Tiếp tục sửa, Tab tới Bỏ thay đổi, focus về nút mở.
  - Xuất điều chỉnh: Enter trên dòng mở chi tiết, Esc trả focus về dòng, Esc trong ô tìm chỉ xoá chữ.
  - Cài đặt: Enter gửi đúng 1 POST.

## 6. Kết quả cổng (máy local, 22/12/2026)

| Cổng | Kết quả |
|---|---|
| npm run check: typecheck, lint, architecture, contract:check | Xanh. 326 module, 0 vòng lặp. 124 thao tác API. Fingerprint OpenAPI khớp |
| npm run check: vitest | 164 file / 1487 test. Chạy 4 lần trên HEAD: 2 lần xanh hết, 2 lần có 4 test hết giờ 5 giây (PaymentTransactionsPage, CategorySalesPage, DailySalesPage). Chạy riêng các file đó thì xanh (1,2–1,4 giây mỗi test, giống gốc). Xem mục 7 |
| E2E_PORT=5281 playwright test --workers=3 | 180 / 180 qua: 68 cũ + 108 khổ màn + 4 bàn phím |
| npm run e2e:wp | 2 / 2 qua |
| npm run build:hybrid | Xanh, dist dựng lại và commit cuối |

Gốc 733c68b3 trước khi sửa: check xanh với 153 file / 1309 test. E2E 68 / 68.

## 7. Phát hiện còn mở

1. Bốn test màn báo cáo và thanh toán (không sửa trong nhánh này) chạy khoảng 1,1–1,4 giây khi chạy riêng, nhưng lên 2,5–3,8 giây khi cả bộ chạy song song. Lúc máy bận, chúng chạm mốc 5 giây. Gốc 733c68b3 chạy 2 lần đều xanh. Nhánh thêm 11 file test (thời gian bộ 33 → 40 giây), nên dễ chạm mốc hơn. Đã thử cho ma trận chạy sau (Vitest projects, groupOrder) nhưng vẫn còn hết giờ trong nhóm thường, nên đã bỏ cách đó. Đề xuất một việc riêng: làm nhẹ dữ liệu giả của ba màn, hoặc nâng testTimeout có chủ đích. Việc này cần chủ repo chốt, vì không được làm yếu test.
2. MaxRequestScreen: chuyển tab làm mất nháp mà không hỏi lại. Tab phiếu cũ chưa dùng ExcelExportButton.
3. OnlineOrdersPage có mã nhưng chưa có route. Không đo.
4. ApiCheckPage là màn dev. Không đo.
5. StockOthersDialog (features/stock, luồng bán) còn `<table>` thô. MaxSearchDropdown và OnlineOrders còn `<button>` thô làm tuỳ chọn combobox. Không sửa (I-0, và đây là tuỳ chọn danh sách).
6. Không có xung đột phiên bản ở API (mục 3).

## 8. Đề xuất trạng thái

| Mục | Đề xuất | Lý do |
|---|---|---|
| ARCH-2 | Tăng, chưa đủ | 33 / 35 route đạt, có test. Còn MaxRequestScreen và màn bán (I-0) |
| PH-4 | Đạt phần đo | Đã có bảng đo theo route, có bằng chứng |
| PH-5 | Đạt ngoài luồng bán | Esc, giữ focus, trả focus, hỏi lại khi còn nháp, hộp lồng, khoá gửi, lỗi giữ nháp đều có test. 409 phiên bản ghi là không hỏi trợ |
| POS-24 | Đạt có ngoại lệ | Ngoại lệ: hộp thu nợ, hộp luồng bán, không có xung đột phiên bản |
| POS-25 | Đạt | Ma trận 4 trạng thái × 34 trang. Rỗng phủ 5 màn trong ma trận |
| POS-26 | Đạt | 108 test khổ màn + 4 test bàn phím xanh |
