# Phase 0 · 15/12/2026

Mốc đánh giá origin/main bdbb5f0f4f839371629b68193061d1946c77da9c từ git ls-remote và git fetch origin main. Workspace detached HEAD 12fc158a034ecab611d52d231ff8d8ca31a9da42. Không đổi nhánh. Xem INVENTORY.md (git ls-tree -r --name-only và các đường dẫn trong react/openapi/pos.yaml). Danh sách tĩnh gồm cả test, vendor và tệp build, chưa dùng làm mẫu số legacy.

## Bản đồ và cơ sở chấm điểm

Điểm chuyên gia sơ bộ theo trọng số, không phải kết quả nghiệm thu. Mỗi dòng nêu bằng chứng, rủi ro và điều kiện để đạt tối đa.

1. 5/10 · bizgpt-pos.php → includes/class-tgs-pos-react-shell.php → react/dist (Vite) → react/src/main.tsx → app/router.tsx → features → api và packages/pos-core. Cần kiểm tra ranh giới import và vòng phụ thuộc trước khi hợp nhất.
2. 7/15 · react/src/components/ui/table.tsx, dialog.tsx và shared/ui/pos/PosTable.tsx, DocFormLayout, shared/overlay/ConfirmDialog, shared/table/ColumnFilterInput. Đối chiếu hành vi lọc, tổng, focus và đóng form ở từng màn trước khi dùng chung. Tham khảo ../bizcity-open-ketoan tại f8705405f, apps/web/src/components/DataGrid.tsx có lọc số, sort và tổng cố định.
3. 5/10 · react/package.json dùng tsc, ESLint, Vitest. Cần qua cả lint và build.
4. 0/10 điểm loại bỏ đã chứng minh. PHP bootstrap, cache, phân quyền và REST cần giữ. assets/js/pos-cart.js và react/src/features/cart có khả năng chồng lấn. pos-sw.js là service worker, alpine.min.js là thư viện, react/dist là đầu ra. Truy enqueue, consumer và kiểm thử tương đương trước khi xóa.
5. 6/15 · react/src/api/client.ts → /api/v1 hoặc /m, auth.ts và session.ts xử lý phiên, refresh 401. contract.test.ts dùng Ajv và mocks/node. Đối chiếu schema, quyền, lỗi và retry với máy chủ. Open-Kế Toán apps/api/src/modules/connections/pos-installation.routes.ts có /api/v1/pos-installation/ping, chưa chứng minh hợp đồng bán hàng.
6. 4/10 · api/orders.ts nhận idempotencyKey. Kiểm tra timeout sau ghi, gửi lại, đổi trả, thuế và tồn kho. Theo docs/canon/README.md, đối soát doc_ref qua bridge, không ghi sổ trực tiếp.
7. 2/5 · app/providers.tsx, api/session.ts và React Query. Thử đổi blog, chi nhánh và đăng xuất để phát hiện cache lẫn dữ liệu.
8. 3/10 · main.tsx gọi exchangeTicket, includes/class-tgs-pos-site.php chọn site. Cần thử từ chối sai quyền, nonce và tenant trên môi trường cô lập.
9. 4/10 · react/.github/workflows/ci.yml khai báo check và hai bộ Playwright. Workflow nằm dưới react/, chưa xác nhận chạy trên GitHub ở gốc repo. build-release.ps1 đóng ZIP giữ react/dist. Cần chạy E2E, kiểm tra ZIP, loại HTML cục bộ khi đóng gói và thử rollback.
10. 2/5 · ApiError trong api/client.ts và functions/class-tgs-pos-jsonl-log.php. Cần liên kết trace từ POS tới bridge và đo độ trễ.

## Kiểm thử và sổ hồi quy

Giải nén git archive bdbb5f0f react vào thư mục tạm, dùng node_modules cục bộ qua junction, Node 24.20.0. Trong react chạy npm run check. tsc đạt. ESLint lỗi react-refresh/only-export-components tại src/features/einvoice/EinvoicePdfDialog.tsx dòng 11 và TaxButtons.tsx dòng 22, 43. Chạy npm test riêng, Vitest 5.0.5 đạt 137/137 tệp, 1225/1225 ca, có cảnh báo điều hướng jsdom. Chưa chạy npm ci sạch, E2E, build hay triển khai. Khi sửa cần chạy lại check và kiểm thử mở PDF, nút thuế. Chưa có bằng chứng đây là lỗi mới.

## Lộ trình đề xuất

| Pha | Độ khó | Tệp trọng tâm và tiêu chí |
|---|---|---|
|0|Vừa|Duyệt baseline và lộ trình, kiểm tra CI sạch|
|1|Cao|bizgpt-pos.php, assets/js/pos-cart.js, lập ma trận consumer|
|2|Cao|react/src/api/contract.test.ts, orders.test.ts cùng thư mục, thử replay và kiểm tra bridge|
|3|Vừa|react/src/api/client.ts và react/src/app/providers.tsx, thống nhất truy cập API|
|4|Cao|react/src/shared/ui/pos/PosTable.tsx và shared/table/ColumnFilterInput.tsx, đo theo màn|
|5|Cao|react/src/shared/ui/DocFormLayout.tsx và shared/overlay/ConfirmDialog.tsx, thử hủy và gửi lặp|
|6|Cao|react/src/api/orders.ts, đối soát tiền và tồn|
|7|Cao|includes/class-tgs-pos-react-shell.php, xác minh quyền phía server|
|8|Vừa|functions/class-tgs-pos-jsonl-log.php, kiểm tra trace và che dữ liệu|
|9|Cao|react/.github/workflows/ci.yml, build-release.ps1, chạy E2E và thử khôi phục ZIP trước|

Chỉ đề xuất thay đổi sau duyệt. Trước mỗi chuyển đổi lưu hành vi và artifact cũ, chạy characterization test, chuyển từng consumer, so sánh kết quả và hoàn nguyên PR nếu sai lệch. Chưa có số đo runtime, bundle, tốc độ hay mã chết đã xác nhận.

## 2026-12-15 · Check, replay, E2E và ZIP

HEAD 12fc158a và origin/main bdbb5f0f cùng Git tree 4b4edd5e41845602a9a15bf384765b2796ddd653. Thử trên bản trích xuất main cộng thay đổi cục bộ, Node 24, dùng lại node_modules. Chưa có SHA bản sửa. Không triển khai.

- Tái hiện 3 lỗi lint trước sửa. Tách taxView.ts và dùng chung pdfBlobUrl.ts ở hai dialog. Trong react, npm run check đạt tsc, ESLint và 1226/1226 Vitest. EinvoicePdfDialog.test.tsx kiểm tra URL và thu hồi khi unmount, TaxButtons.test.ts kiểm tra trạng thái. orders.test.ts xác nhận replay không trừ tồn hai lần và mất phản hồi chỉ tạo một đơn trong mock.
- npm run e2e:wp đạt 1/1 với Edge và WP giả lập. Build cảnh báo kích thước chunk. Trên bản sao tạm có react/dist mới và dashboard, chạy build-release.ps1 và tar -tf tgs_pos-release.zip. 640 mục gồm bizgpt-pos.php và react/dist/.vite/manifest.json, không có react/src hay docs/view-framework/dashboard.html. Chưa cài ZIP hoặc kiểm thử máy chủ thật.
- npm run e2e -- --workers=4 đạt 46/51. Trên main nguyên bản, npm run e2e -- --workers=3 cart.spec.ts:6 checkout.spec.ts:70 loyalty.spec.ts:52 promotions.spec.ts:53 promotions.spec.ts:76 tái hiện cả 5 lỗi. Chưa có mốc đạt để kết luận hồi quy.
- cart dự kiến ẩn chiết khấu nhưng manualPromoUi.test.tsx có kiểm thử nhập giảm giá. loyalty còn vùng điểm khi chọn khách lẻ. promotions thiếu chữ Đã hạ 0/3 và không tìm được ô quà 100045001Z. Giữ nguyên kỳ vọng đến khi xác minh nghiệp vụ.
- checkout lúc chạy chung không có dòng giỏ. Khi chạy riêng npm run e2e -- checkout.spec.ts:70 --workers=1 và trên main, giỏ phục hồi nhưng thiếu cảnh báo dùng danh mục lưu sau 20 giây. Xem src/features/sale/parts/SaleToolbar.tsx và kiểm tra thời điểm ghi cache trước reload.

## Phase 0 · Chốt kiểm kê và kiểm tra lại ngày 15/12/2026

Cùng mốc nguồn bdbb5f0f, gồm thay đổi chưa commit. Bản kiểm tra nằm ngoài thư mục plugin. Tạo bằng git archive HEAD react rồi chép các tệp React đã sửa và thêm mới, không dùng node_modules hay dist của máy bán. Node 24.20.0, Edge, PHP 8.2.29. Chạy tuần tự trong react để tái hiện.

1. npm ci --no-audit --no-fund --prefer-offline cài 545 gói.
2. npm run check chạy tsc, ESLint và Vitest. Kết quả 138 tệp, 1226/1226. Khi chạy đồng thời Playwright có ba timeout 5000 ms ở DailySalesPage và CategorySalesPage. Chạy lại riêng đạt, không đổi timeout. jsdom vẫn cảnh báo điều hướng.
3. npm run e2e -- --workers=4 dùng MSW. npm run e2e:wp build bằng Vite, thử trong vỏ WP giả.
4. Tại gốc plugin chạy php -n tests/test-price-rules.php. Tất cả ca giá theo đơn vị đạt. PHP token_get_all với TOKEN_PARSE phân tích được 202/202 tệp PHP từ git ls-files. Chưa chạy test nạp wp-load.php trên dữ liệu đang sử dụng.
5. node docs/view-framework/audit.mjs bdbb5f0f tái tạo kiểm kê. 156 tệp PHP plugin và 46 tệp kiểm thử/công cụ. Trong 225 tệp JS có 125 đầu ra Vite, 8 tệp .min.js, 70 tệp assets/js cần phân loại, 2 service worker và 20 tệp công cụ/cấu hình/giả lập. Chưa kết luận tệp nào đủ điều kiện xóa.
6. Kiểm kê 27 module, 34 tệp View/tiện ích, 64 vị trí gọi đăng ký REST trong functions và includes. 112 đường dẫn OpenAPI gồm 124 thao tác có mã phản hồi, 533 tham chiếu nội bộ phân giải được. Contract test hiện dùng MSW. Chưa tính độ phủ tương thích Open-Kế Toán.

### Sổ hồi quy và quyết định

- NT-BH-087 thay đổi quyền giảm tay. Mẫu mặc định có quyền. Kịch bản no_manual_promo trong mocks/scenarios.ts, handlers/group-b/bootstrap.ts và orders.ts tắt cả quyền hiển thị và nhận giảm tay. e2e/cart.spec.ts giữ kiểm tra không có ô nhập. src/features/sale/legacy/manualPromoUi.test.tsx kiểm tra cả hai quyền.
- e2e/promotions.spec.ts kiểm tra lý do bắt buộc, giữ lý do khi sửa, số quà và kết quả chốt. Trước sửa, Enter khi rời NumberCell làm xuống dòng trong textarea vừa được focus. src/shared/ui/NumberCell.tsx ngăn hành vi mặc định, vẫn lưu một lần qua blur. NumberCell.test.tsx kiểm tra cả hai điều kiện.
- e2e/loyalty.spec.ts theo LoyaltyPanel.tsx ngày 14/12. Khách lẻ thấy điểm dự kiến, không có nút đổi điểm hoặc quà cũ.
- NT-BH-077 cho phép dùng ca lưu cùng ngày. e2e/checkout.spec.ts chờ dòng giỏ ghi vào IndexedDB, kiểm tra đúng SKU, banner dự phòng và quét thêm hàng từ cache. e2e/customer-receipt.spec.ts kiểm cả máy mới chưa có cache.
- Không thay đổi quy tắc tài chính, hợp đồng thật hay cấu hình CI. Khi hoàn nguyên cần khôi phục cùng lúc component, mock và các test tương ứng. Không có migration dữ liệu.

### Cách đọc điểm

Đường dẫn bằng chứng e2e, e2e-wp và src trong checklist tính từ react/. Điểm POS là đánh giá sơ bộ riêng từng mục. 0 là thiếu hoặc lỗi, 1 là khung, 2 là có một phần, 3 còn khoảng trống quan trọng, 4 đã có kiểm thử giới hạn, 5 cần nghiệm thu và SHA. Điểm không thay cho tỷ lệ VERIFIED. Điểm gốc chưa đo vẫn giữ dấu ?. Mốc trước và sau được ghi riêng trong CHANGELOG.md.

Kết quả cuối khi chạy tuần tự trên bản sửa cục bộ ngày 15/12/2026 đạt 51/51 E2E React và 1/1 E2E WP giả lập, gồm build. Điểm ARCH-3 từ 5 lên 6 nhờ lint sạch và kiểm thử Enter. ARCH-9 từ 4 lên 6 nhờ tái hiện toàn bộ hai bộ E2E từ npm ci và chạy build. Tổng 41/100, chưa có xác minh CI từ xa. ZIP đã thử ở mốc trước, chưa đóng lại sau thay đổi NumberCell.

## Điểm sau lượt Phase 1–9

Xem VALIDATION.md cho lệnh và kết quả. Các điểm sau là điểm chuyên gia cục bộ, chưa đạt mục tiêu 95. ARCH-1 +1 nhờ tách ngày và cổng kiểm import. ARCH-2 +1 do tái sử dụng FormActions và useSubmitGuard trên hai màn. ARCH-5 +2 cho kiểm tra envelope, request ID và 124 thao tác. ARCH-6 +2 cho kiểm soát replay và thử tồn trước từng phiếu. ARCH-8 +2 nhờ bản vá single site cùng kiểm thử REST thực trên mạng thử. ARCH-9 +1 nhờ đặt CI ở gốc và thử ZIP. ARCH-10 +1 nhờ nối mã yêu cầu vào lỗi có thể đối soát và sổ hồi quy. Giữ điểm chất lượng TypeScript, state và loại bỏ legacy. Không có PHP nào bị xóa. Mốc cũ giữ nguyên trong nhật ký.
