# Checklist · bdbb5f0f4f839371629b68193061d1946c77da9c

Dấu ? là chưa đánh giá. Cột SHA chỉ ghi lần xác minh thành công.

| ID | Pha | Tiêu chí | Ưu tiên | Gốc | Hiện tại | Đích | Trạng thái | Nguồn | Bằng chứng | SHA | Còn thiếu | Tiếp theo |
|---|---|---|---|---|---|---|---|---|---|---|---|---|
| POS-01 | 9 | Plugin installation and activation | P0 | ? | 5 | 5 | VERIFIED | bizgpt-pos.php | VALIDATION.md · cài, tắt và bật lại plugin toàn mạng | 00bf994b5c5cb3447c64c27d738fc408bdf4cecf | Đã kiểm tra single site và multisite | Thử lại khi nâng WP |
| POS-02 | 3 | Application mounting and initialization | P0 | ? | 4 | 5 | IMPLEMENTED | react/src/main.tsx | e2e-wp/wp-shell.spec.ts | — | Chưa nghiệm thu thực tế | Mở từ WordPress thật |
| POS-03 | 7 | Authentication and session handling | P0 | ? | 3 | 5 | IN_PROGRESS | react/src/api/auth.ts | src/api/auth.test.ts | — | Chưa đủ bằng chứng toàn luồng | Kiểm tra SSO và hết hạn phiên thật |
| POS-04 | 7 | Role and capability enforcement | P0 | ? | 2 | 5 | IN_PROGRESS | includes | e2e/cart.spec.ts và manualPromoUi.test.tsx | — | Chưa đủ bằng chứng toàn luồng | Đối chiếu quyền phía server |
| POS-05 | 7 | Branch and warehouse isolation | P0 | ? | 3 | 5 | IN_PROGRESS | react/src/api/orders.ts | VALIDATION.md · TEST02/TEST03 và orders.test.ts | — | Chưa thử đầy đủ quyền chéo | Đối chiếu ma trận quyền |
| POS-06 | 4 | Product search | P1 | ? | 4 | 5 | IMPLEMENTED | react/src/features/catalog | e2e/sale.spec.ts | — | Chưa nghiệm thu thực tế | Đo trên danh mục thực |
| POS-07 | 4 | Barcode scanning | P1 | ? | 4 | 5 | IMPLEMENTED | assets/js/pos-barcode.js | e2e/sale.spec.ts | — | Chưa nghiệm thu thực tế | Thử máy quét vật lý |
| POS-08 | 6 | Cart add/remove/update | P0 | ? | 4 | 5 | IMPLEMENTED | react/src/features/cart | e2e/cart.spec.ts | — | Chưa nghiệm thu thực tế | Đối chiếu thao tác xóa và đa tab |
| POS-09 | 6 | Quantity and unit conversion | P0 | ? | 4 | 5 | IMPLEMENTED | react/src/shared/ui/LineUnitCells.tsx | e2e/units.spec.ts | — | Chưa nghiệm thu thực tế | Đối chiếu quy đổi ở API thật |
| POS-10 | 6 | Pricing consistency | P0 | ? | 4 | 5 | IMPLEMENTED | functions/class-tgs-pos-money.php | tests/test-price-rules.php và src/api/orders.test.ts | — | Chưa nghiệm thu thực tế | So sánh giá trên staging |
| POS-11 | 6 | Discount and promotion consistency | P0 | ? | 4 | 5 | IMPLEMENTED | react/src/api/promotions.test.ts | e2e/promotions.spec.ts | — | Chưa nghiệm thu thực tế | Đối chiếu quà và chiết khấu trên máy chủ |
| POS-12 | 6 | Tax and rounding consistency | P0 | ? | 3 | 5 | IN_PROGRESS | react/src/features/einvoice | src/api/orders.test.ts và fallback.test.ts | — | Chưa đủ bằng chứng toàn luồng | So sánh làm tròn hóa đơn thật |
| POS-13 | 4 | Customer selection | P1 | ? | 4 | 5 | IMPLEMENTED | react/src/features/customer | e2e/loyalty.spec.ts và customer-receipt.spec.ts | — | Chưa nghiệm thu thực tế | Thử đổi khách với sổ điểm thực |
| POS-14 | 6 | Inventory validation | P0 | ? | 4 | 5 | IMPLEMENTED | react/src/features/stock | e2e/units.spec.ts và checkout.spec.ts | — | Chưa nghiệm thu thực tế | Thử tranh chấp tồn giữa hai máy |
| POS-15 | 6 | Payment processing | P0 | ? | 4 | 5 | IMPLEMENTED | react/src/features/payments | e2e/qr.spec.ts và split.spec.ts | — | Chưa nghiệm thu thực tế | Đối soát thanh toán sandbox |
| POS-16 | 6 | Duplicate transaction prevention | P0 | ? | 4 | 5 | IMPLEMENTED | react/src/api/orders.ts | src/api/orders.test.ts:91,195 | — | Chưa nghiệm thu thực tế | Thử replay trên bridge |
| POS-17 | 2 | API timeout and network failure recovery | P0 | ? | 4 | 5 | IMPLEMENTED | react/src/api/client.ts | e2e/checkout.spec.ts và fallback.test.ts | — | Chưa nghiệm thu thực tế | Thử ngắt mạng thực và phát lại |
| POS-18 | 2 | Accounting synchronization | P0 | ? | 3 | 5 | BLOCKED | react/src/api/ketoanOrders.ts | VALIDATION.md · Reconcile independent accounting exports offline | — | Thiếu giao dịch staging được phép ghi | Đối chiếu doc_ref và idempotency |
| POS-19 | 6 | Receipt generation and printing | P1 | ? | 4 | 5 | IMPLEMENTED | react/src/features/receipt | e2e/customer-receipt.spec.ts | — | Chưa nghiệm thu thực tế | In thử khổ 80 mm trên máy thật |
| POS-20 | 4 | Transaction history | P1 | ? | 4 | 5 | IMPLEMENTED | react/src/features/orders | e2e/backoffice.spec.ts | — | Chưa nghiệm thu thực tế | Đối chiếu lịch sử server |
| POS-21 | 6 | Return/refund/cancellation | P0 | ? | 3 | 5 | IN_PROGRESS | react/src/features/returns | e2e/after-sale.spec.ts và backoffice.spec.ts | — | Chưa đủ bằng chứng toàn luồng | Kiểm tra hủy và hoàn tiền |
| POS-22 | 6 | Shift lifecycle | P0 | ? | 4 | 5 | IMPLEMENTED | react/src/features/shift | VALIDATION.md · Guard repeated shift submissions | — | Chưa nghiệm thu thực tế | Đối chiếu số dư két |
| POS-23 | 4 | DataGrid filtering, sorting and totals | P1 | ? | 5 | 5 | VERIFIED | react/src/shared/table | VALIDATION.md · Reuse sort controls in the customer list | 1f5a077ebde980fe537ba39856f3c7be05db01fc | Năm báo cáo dùng DataGrid. Đơn hàng và tồn kho dùng tiêu đề sắp xếp chung | Giữ test hồi quy khi thêm bảng |
| POS-24 | 5 | Form, Dialog and Sheet lifecycle | P1 | ? | 3 | 5 | IN_PROGRESS | react/src/shared/ui/DocFormLayout.tsx | VALIDATION.md · Guard pending warehouse transfer confirmations | — | Chưa đủ bằng chứng toàn luồng | Thử vòng đời Sheet và focus |
| POS-25 | 5 | Loading, empty and error states | P1 | ? | 3 | 5 | IN_PROGRESS | react/src/shared/ui/states.tsx | src/shared/ui/states.tsx và e2e/customer-receipt.spec.ts | — | Chưa đủ bằng chứng toàn luồng | Lập ma trận theo màn hình |
| POS-26 | 5 | Responsive and keyboard interactions | P1 | ? | 3 | 5 | IN_PROGRESS | react/src/shared/ui/pos | src/shared/ui/NumberCell.test.tsx và e2e/sale.spec.ts | — | Chưa đủ bằng chứng toàn luồng | Thử màn hình nhỏ |
| POS-27 | 8 | Error codes and trace correlation | P1 | ? | 3 | 5 | IN_PROGRESS | react/src/api/client.ts | VALIDATION.md · Keep the request ID on mismatched checkout responses | — | Chưa có trace suốt bridge | Kiểm tra requestId phía kế toán |
| POS-28 | 1 | Legacy PHP replacement compatibility | P0 | ? | 2 | 5 | IN_PROGRESS | includes/class-tgs-pos-react-shell.php | e2e-wp/wp-shell.spec.ts | — | Chưa đủ bằng chứng toàn luồng | So sánh kết quả với màn PHP |
| POS-29 | 9 | Production build and plugin packaging | P0 | ? | 5 | 5 | VERIFIED | build-release.ps1 | VALIDATION.md · ZIP hybrid và manifest | 00bf994b5c5cb3447c64c27d738fc408bdf4cecf | Đã thử cục bộ | Lặp lại khi đổi phiên bản |
| POS-30 | 9 | CI/CD and complete regression suite | P0 | 0 | 4 | 5 | BLOCKED | .github/workflows/ci.yml | VALIDATION.md · Wait for cart persistence before reload | — | GitHub chặn runner do billing | Chủ tài khoản xử lý billing rồi chạy lại CI |
| ARCH-1 | 3 | Architecture and layer separation | P0 | 5 | 9 | 10 | IN_PROGRESS | AUDIT.md #1 | check-architecture.mjs · API, Infrastructure và Application State | 563eb8d16ebb931cfe430911a648b867c518fdb9 | Tiếp tục kiểm kê ranh giới core và persistence | Kiểm kê phụ thuộc còn lại |
| ARCH-2 | 4 | Shared View Framework | P0 | 7 | 14 | 15 | IN_PROGRESS | AUDIT.md #2 | Pagination.tsx · ExcelExportButton.tsx · useSubmitGuard.ts · VALIDATION.md | a40f60f7602efa5b159258e5742db81e7bd3caac | Chưa kiểm kê đầy đủ toolbar, dialog và sheet | Kiểm kê dialog, sheet và toolbar theo từng màn |
| ARCH-3 | 3 | TypeScript and code quality | P0 | 5 | 7 | 10 | IN_PROGRESS | AUDIT.md #3 | ESLint Application State · cổng import TypeScript · VALIDATION.md | 563eb8d16ebb931cfe430911a648b867c518fdb9 | Còn kiểm kê chất lượng module theo pha | Mở rộng kiểm tra tại ranh giới core |
| ARCH-4 | 1 | Legacy PHP/JS elimination | P0 | 0 | 0 | 10 | IN_PROGRESS | AUDIT.md #4 | VALIDATION.md · MIGRATION.md | — | 4 JS UNKNOWN, 103 ứng viên | Đối chiếu loader ngoài plugin |
| ARCH-5 | 2 | API contracts and integration | P0 | 6 | 9 | 15 | IN_PROGRESS | AUDIT.md #5 | OpenAPI fingerprint và 3 ca kiểm schema | — | Chưa xác minh hợp đồng chạy thật trên staging | So sánh quyền, schema và side effect |
| ARCH-6 | 6 | POS business integrity | P0 | 4 | 9 | 10 | IN_PROGRESS | AUDIT.md #6 | checkout.spec.ts · CashFundPage.test.tsx · VALIDATION.md | 7e6323b0befbf1c7f3b74c4aab00a3f1ccb594df | Chưa đối soát chứng từ kế toán trên staging | Đối soát tiền, tồn và sổ trên sandbox |
| ARCH-7 | 3 | State management and data flow | P0 | 2 | 3 | 5 | IN_PROGRESS | AUDIT.md #7 | useBootstrap.test.tsx · loại dữ liệu từ phiên cũ | — | Chưa tách phạm vi mọi cache đọc | Tách cổng fallback và promotion |
| ARCH-8 | 7 | Security and WordPress integration | P0 | 3 | 5 | 10 | IN_PROGRESS | AUDIT.md #8 | VALIDATION.md · VALIDATION.md | — | Chưa đủ ma trận tenant và vai trò | Kiểm tra quyền trên staging |
| ARCH-9 | 9 | Testing, CI/CD and regression safety | P0 | 4 | 8 | 10 | IN_PROGRESS | AUDIT.md #9 | 10 ca Node trong CI và local regression pass | — | Runner GitHub chưa thể chạy do billing | Chủ tài khoản xử lý billing rồi chạy lại CI |
| ARCH-10 | 8 | Observability, performance and documentation | P0 | 2 | 3 | 5 | IN_PROGRESS | AUDIT.md #10 | VALIDATION.md · REGRESSIONS.md | — | Chưa kiểm trace qua bridge | Đối chiếu mã yêu cầu và trace |
| RULE-1 | 9 | One canonical source for each business rule. | P0 | ? | ? | 1 | NOT_STARTED | AUDIT.md · INVENTORY.md | — | — | Chưa chạy nghiệm thu | Lập ca thử và đối chiếu kết quả |
| RULE-2 | 9 | One canonical public API client. | P0 | ? | ? | 1 | NOT_STARTED | AUDIT.md · INVENTORY.md | — | — | Chưa chạy nghiệm thu | Lập ca thử và đối chiếu kết quả |
| RULE-3 | 9 | One canonical shared component for each reusable interaction. | P0 | ? | ? | 1 | NOT_STARTED | AUDIT.md · INVENTORY.md | — | — | Chưa chạy nghiệm thu | Lập ca thử và đối chiếu kết quả |
| RULE-4 | 9 | No unapproved private imports. | P0 | ? | ? | 1 | NOT_STARTED | AUDIT.md · INVENTORY.md | — | — | Chưa chạy nghiệm thu | Lập ca thử và đối chiếu kết quả |
| RULE-5 | 9 | No duplicated UI frameworks. | P0 | ? | ? | 1 | NOT_STARTED | AUDIT.md · INVENTORY.md | — | — | Chưa chạy nghiệm thu | Lập ca thử và đối chiếu kết quả |
| RULE-6 | 9 | No circular dependencies. | P0 | ? | ? | 1 | IN_PROGRESS | AUDIT.md · INVENTORY.md | react/scripts/check-architecture.mjs · 302 module | — | Chưa bao phủ toàn plugin | Phân tích import động và PHP |
| RULE-7 | 9 | No obsolete PHP execution paths. | P0 | ? | ? | 1 | NOT_STARTED | AUDIT.md · INVENTORY.md | — | — | Chưa chạy nghiệm thu | Lập ca thử và đối chiếu kết quả |
| RULE-8 | 9 | No duplicate handwritten JavaScript equivalents of TypeScript source. | P0 | ? | ? | 1 | NOT_STARTED | AUDIT.md · INVENTORY.md | — | — | Chưa chạy nghiệm thu | Lập ca thử và đối chiếu kết quả |
| RULE-9 | 9 | No direct privileged API access from untrusted frontend code. | P0 | ? | ? | 1 | NOT_STARTED | AUDIT.md · INVENTORY.md | — | — | Chưa chạy nghiệm thu | Lập ca thử và đối chiếu kết quả |
| RULE-10 | 9 | No untested financial mutation. | P0 | ? | ? | 1 | NOT_STARTED | AUDIT.md · INVENTORY.md | — | — | Chưa chạy nghiệm thu | Lập ca thử và đối chiếu kết quả |
| RULE-11 | 9 | No unexplained CI failures. | P0 | ? | ? | 1 | NOT_STARTED | AUDIT.md · INVENTORY.md | — | — | Chưa chạy nghiệm thu | Lập ca thử và đối chiếu kết quả |
| GATE-1 | 9 | No known critical financial regression. | P0 | ? | ? | 1 | NOT_STARTED | AUDIT.md · INVENTORY.md | — | — | Chưa chạy nghiệm thu | Lập ca thử và đối chiếu kết quả |
| GATE-2 | 9 | No duplicate financial transaction caused by frontend behavior. | P0 | ? | ? | 1 | NOT_STARTED | AUDIT.md · INVENTORY.md | — | — | Chưa chạy nghiệm thu | Lập ca thử và đối chiếu kết quả |
| GATE-3 | 9 | No broken required API contract. | P0 | ? | ? | 1 | NOT_STARTED | AUDIT.md · INVENTORY.md | — | — | Chưa chạy nghiệm thu | Lập ca thử và đối chiếu kết quả |
| GATE-4 | 9 | No authorization bypass. | P0 | ? | ? | 1 | NOT_STARTED | AUDIT.md · INVENTORY.md | — | — | Chưa chạy nghiệm thu | Lập ca thử và đối chiếu kết quả |
| GATE-5 | 9 | No exposed secrets. | P0 | ? | ? | 1 | NOT_STARTED | AUDIT.md · INVENTORY.md | — | — | Chưa chạy nghiệm thu | Lập ca thử và đối chiếu kết quả |
| GATE-6 | 9 | No unexplained CI failure. | P0 | ? | ? | 1 | NOT_STARTED | AUDIT.md · INVENTORY.md | — | — | Chưa chạy nghiệm thu | Lập ca thử và đối chiếu kết quả |
| GATE-7 | 9 | No required WordPress functionality removed. | P0 | ? | ? | 1 | NOT_STARTED | AUDIT.md · INVENTORY.md | — | — | Chưa chạy nghiệm thu | Lập ca thử và đối chiếu kết quả |
| GATE-8 | 9 | All applicable critical acceptance tests pass. | P0 | ? | ? | 1 | NOT_STARTED | AUDIT.md · INVENTORY.md | — | — | Chưa chạy nghiệm thu | Lập ca thử và đối chiếu kết quả |
| GATE-9 | 9 | Production plugin package builds successfully. | P0 | ? | 1 | 1 | VERIFIED | AUDIT.md · INVENTORY.md | VALIDATION.md · Publish verified bootstrap and customer-grid hybrid bundle | 00bf994b5c5cb3447c64c27d738fc408bdf4cecf | Đạt cục bộ | Lặp lại trên Windows CI |
| GATE-10 | 9 | Rollback is documented. | P0 | ? | 1 | 1 | VERIFIED | AUDIT.md · INVENTORY.md | VALIDATION.md · Rollback 18/18 hai lượt | 3fa5702fcb49e91d0ac9de67481fe122e3f0e3f1 | Diễn tập tạm | Đối soát khi phát hành |
| GATE-11 | 9 | Final score is supported by reproducible evidence. | P0 | ? | ? | 1 | NOT_STARTED | AUDIT.md · INVENTORY.md | — | — | Chưa chạy nghiệm thu | Lập ca thử và đối chiếu kết quả |
| PH-0 | 0 | REPOSITORY AUDIT | P0 | 0 | 1 | 1 | VERIFIED | AUDIT.md | VALIDATION.md · AUDIT.md | 3fa5702fcb49e91d0ac9de67481fe122e3f0e3f1 | Kiểm kê tĩnh và baseline | Cập nhật khi đổi kiến trúc |
| PH-1 | 1 | PHP AND JAVASCRIPT CLASSIFICATION | P1 | ? | ? | 1 | IN_PROGRESS | MIGRATION.md | VALIDATION.md · Trace unresolved legacy scripts from local HAR captures | — | 4 JS UNKNOWN, 103 ứng viên | Đối chiếu loader ngoài plugin |
| PH-2 | 2 | PROTECT EXISTING API CONTRACTS | P1 | ? | ? | 1 | IN_PROGRESS | API-CONTRACTS.md | VALIDATION.md · API-CONTRACTS.md | — | Chưa thử giao dịch thật trong sandbox | So sánh quyền, schema và side effect |
| PH-3 | 3 | TARGET ARCHITECTURE | P1 | ? | ? | 1 | IN_PROGRESS | FRAMEWORK.md | VALIDATION.md · FRAMEWORK.md | — | API hooks còn phụ thuộc feature | Tách cổng fallback và promotion |
| PH-4 | 4 | SHARED VIEW FRAMEWORK | P1 | ? | ? | 1 | IN_PROGRESS | FRAMEWORK.md | VALIDATION.md · FRAMEWORK.md | — | Chưa có mẫu số toàn bộ màn | Kiểm hành vi grid và form từng màn |
| PH-5 | 5 | CRUD AND INTERACTION LIFECYCLE | P1 | ? | ? | 1 | IN_PROGRESS | FRAMEWORK.md | TransferRequestFormPage.test.tsx · khoTonXuat.test.tsx · MoneyTransferPage.test.tsx · CashFundPage.test.tsx · VALIDATION.md | 7e6323b0befbf1c7f3b74c4aab00a3f1ccb594df | Chưa kiểm xung đột phiên bản và đóng form bẩn | Thử cancel, focus, sheet lồng |
| PH-6 | 6 | POS BUSINESS INTEGRITY | P1 | ? | ? | 1 | BLOCKED | VALIDATION.md | VALIDATION.md · VALIDATION.md | — | Thiếu môi trường kế toán được phép ghi giao dịch thử | Đối soát tiền, tồn và sổ trên sandbox |
| PH-7 | 7 | WORDPRESS SECURITY | P1 | ? | ? | 1 | IN_PROGRESS | VALIDATION.md | VALIDATION.md · VALIDATION.md | — | Chưa đủ ma trận tenant và vai trò | Kiểm tra quyền trên staging |
| PH-8 | 8 | ERROR REGISTRY, OBSERVABILITY AND REGRESSION MEMORY | P1 | ? | ? | 1 | IN_PROGRESS | REGRESSIONS.md | VALIDATION.md · REGRESSIONS.md | — | Chưa kiểm trace qua bridge | Đối chiếu mã yêu cầu và trace |
| PH-9 | 9 | TESTING AND CI/CD | P1 | ? | ? | 1 | BLOCKED | .github/workflows/ci.yml | VALIDATION.md · Actions 49501246451 | — | GitHub chặn runner do billing | Chủ tài khoản xử lý billing rồi chạy lại CI |
