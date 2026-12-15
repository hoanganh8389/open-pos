# Checklist · bdbb5f0f4f839371629b68193061d1946c77da9c

Dấu ? là chưa đánh giá. Cột SHA chỉ ghi lần xác minh thành công.

| ID | Pha | Tiêu chí | Ưu tiên | Gốc | Hiện tại | Đích | Trạng thái | Nguồn | Bằng chứng | SHA | Còn thiếu | Tiếp theo |
|---|---|---|---|---|---|---|---|---|---|---|---|---|
| POS-01 | 9 | Plugin installation and activation | P0 | ? | 2 | 5 | IN_PROGRESS | bizgpt-pos.php | bizgpt-pos.php:112 | — | Chưa đủ bằng chứng toàn luồng | Cài sạch và kích hoạt multisite |
| POS-02 | 3 | Application mounting and initialization | P0 | ? | 4 | 5 | IMPLEMENTED | react/src/main.tsx | e2e-wp/wp-shell.spec.ts | — | Chưa nghiệm thu thực tế | Mở từ WordPress thật |
| POS-03 | 7 | Authentication and session handling | P0 | ? | 3 | 5 | IN_PROGRESS | react/src/api/auth.ts | src/api/auth.test.ts | — | Chưa đủ bằng chứng toàn luồng | Kiểm tra SSO và hết hạn phiên thật |
| POS-04 | 7 | Role and capability enforcement | P0 | ? | 2 | 5 | IN_PROGRESS | includes | e2e/cart.spec.ts và manualPromoUi.test.tsx | — | Chưa đủ bằng chứng toàn luồng | Đối chiếu quyền phía server |
| POS-05 | 7 | Branch and warehouse isolation | P0 | ? | 2 | 5 | IN_PROGRESS | react/src/api/orders.ts | src/api/orders.ts:15 | — | Chưa đủ bằng chứng toàn luồng | Kiểm tra cách ly hai blog |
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
| POS-18 | 2 | Accounting synchronization | P0 | ? | 2 | 5 | IN_PROGRESS | react/src/api/ketoanOrders.ts | src/features/fallback/fallback.test.ts:66 | — | Chưa đủ bằng chứng toàn luồng | Đối soát doc_ref với sổ kế toán |
| POS-19 | 6 | Receipt generation and printing | P1 | ? | 4 | 5 | IMPLEMENTED | react/src/features/receipt | e2e/customer-receipt.spec.ts | — | Chưa nghiệm thu thực tế | In thử khổ 80 mm trên máy thật |
| POS-20 | 4 | Transaction history | P1 | ? | 4 | 5 | IMPLEMENTED | react/src/features/orders | e2e/backoffice.spec.ts | — | Chưa nghiệm thu thực tế | Đối chiếu lịch sử server |
| POS-21 | 6 | Return/refund/cancellation | P0 | ? | 3 | 5 | IN_PROGRESS | react/src/features/returns | e2e/after-sale.spec.ts và backoffice.spec.ts | — | Chưa đủ bằng chứng toàn luồng | Kiểm tra hủy và hoàn tiền |
| POS-22 | 6 | Shift lifecycle | P0 | ? | 4 | 5 | IMPLEMENTED | react/src/features/shift | e2e/backoffice.spec.ts | — | Chưa nghiệm thu thực tế | Đối chiếu số dư két |
| POS-23 | 4 | DataGrid filtering, sorting and totals | P1 | ? | 3 | 5 | IN_PROGRESS | react/src/shared/table | src/features/reports/DailySalesPage.test.tsx | — | Chưa đủ bằng chứng toàn luồng | Thử sort và tổng khi lọc |
| POS-24 | 5 | Form, Dialog and Sheet lifecycle | P1 | ? | 3 | 5 | IN_PROGRESS | react/src/shared/ui/DocFormLayout.tsx | src/features/checkout/CashDialog.test.tsx | — | Chưa đủ bằng chứng toàn luồng | Thử vòng đời Sheet và focus |
| POS-25 | 5 | Loading, empty and error states | P1 | ? | 3 | 5 | IN_PROGRESS | react/src/shared/ui/states.tsx | src/shared/ui/states.tsx và e2e/customer-receipt.spec.ts | — | Chưa đủ bằng chứng toàn luồng | Lập ma trận theo màn hình |
| POS-26 | 5 | Responsive and keyboard interactions | P1 | ? | 3 | 5 | IN_PROGRESS | react/src/shared/ui/pos | src/shared/ui/NumberCell.test.tsx và e2e/sale.spec.ts | — | Chưa đủ bằng chứng toàn luồng | Thử màn hình nhỏ |
| POS-27 | 8 | Error codes and trace correlation | P1 | ? | 2 | 5 | IN_PROGRESS | react/src/api/client.ts | src/api/client.ts ApiError | — | Chưa đủ bằng chứng toàn luồng | Kiểm tra trace qua bridge |
| POS-28 | 1 | Legacy PHP replacement compatibility | P0 | ? | 2 | 5 | IN_PROGRESS | includes/class-tgs-pos-react-shell.php | e2e-wp/wp-shell.spec.ts | — | Chưa đủ bằng chứng toàn luồng | So sánh kết quả với màn PHP |
| POS-29 | 9 | Production build and plugin packaging | P0 | ? | 4 | 5 | IMPLEMENTED | build-release.ps1 | AUDIT.md ZIP | — | Chưa nghiệm thu thực tế | Cài ZIP trên môi trường cô lập |
| POS-30 | 9 | CI/CD and complete regression suite | P0 | 0 | 3 | 5 | IN_PROGRESS | react/.github/workflows/ci.yml | AUDIT.md Phase 0 | — | Chưa đủ bằng chứng toàn luồng | Xác nhận workflow ở gốc repo và CI từ xa |
| ARCH-1 | 3 | Architecture and layer separation | P0 | 5 | 5 | 10 | IN_PROGRESS | AUDIT.md #1 | AUDIT.md #1 | — | Ranh giới WP/React | Kiểm tra theo mục 1 |
| ARCH-2 | 4 | Shared View Framework | P0 | 7 | 7 | 15 | IN_PROGRESS | AUDIT.md #2 | AUDIT.md #2 | — | Độ phủ view | Kiểm tra theo mục 2 |
| ARCH-3 | 3 | TypeScript and code quality | P0 | 5 | 6 | 10 | IN_PROGRESS | AUDIT.md #3 | AUDIT.md Phase 0 | — | Chưa xác nhận CI từ xa | Kiểm tra workflow từ gốc repo |
| ARCH-4 | 1 | Legacy PHP/JS elimination | P0 | 0 | 0 | 10 | IN_PROGRESS | AUDIT.md #4 | AUDIT.md #4 | — | Chưa truy vết enqueue | Kiểm tra theo mục 4 |
| ARCH-5 | 2 | API contracts and integration | P0 | 6 | 6 | 15 | IN_PROGRESS | AUDIT.md #5 | AUDIT.md #5 | — | Chưa đối chiếu máy chủ | Kiểm tra theo mục 5 |
| ARCH-6 | 6 | POS business integrity | P0 | 4 | 4 | 10 | IN_PROGRESS | AUDIT.md #6 | AUDIT.md replay | — | Thiếu đối soát thực | Kiểm tra bridge |
| ARCH-7 | 3 | State management and data flow | P0 | 2 | 2 | 5 | IN_PROGRESS | AUDIT.md #7 | AUDIT.md #7 | — | Chưa thử đổi chi nhánh | Kiểm tra theo mục 7 |
| ARCH-8 | 7 | Security and WordPress integration | P0 | 3 | 3 | 10 | IN_PROGRESS | AUDIT.md #8 | AUDIT.md #8 | — | Chưa thử quyền | Kiểm tra theo mục 8 |
| ARCH-9 | 9 | Testing, CI/CD and regression safety | P0 | 4 | 6 | 10 | IN_PROGRESS | AUDIT.md #9 | AUDIT.md Phase 0 | — | Chưa xác nhận CI từ xa | Kiểm tra workflow từ gốc repo |
| ARCH-10 | 8 | Observability, performance and documentation | P0 | 2 | 2 | 5 | IN_PROGRESS | AUDIT.md #10 | AUDIT.md #10 | — | Chưa đo trace | Kiểm tra theo mục 10 |
| RULE-1 | 9 | One canonical source for each business rule. | P0 | ? | ? | 1 | NOT_STARTED | AUDIT.md · INVENTORY.md | — | — | Chưa chạy nghiệm thu | Lập ca thử và đối chiếu kết quả |
| RULE-2 | 9 | One canonical public API client. | P0 | ? | ? | 1 | NOT_STARTED | AUDIT.md · INVENTORY.md | — | — | Chưa chạy nghiệm thu | Lập ca thử và đối chiếu kết quả |
| RULE-3 | 9 | One canonical shared component for each reusable interaction. | P0 | ? | ? | 1 | NOT_STARTED | AUDIT.md · INVENTORY.md | — | — | Chưa chạy nghiệm thu | Lập ca thử và đối chiếu kết quả |
| RULE-4 | 9 | No unapproved private imports. | P0 | ? | ? | 1 | NOT_STARTED | AUDIT.md · INVENTORY.md | — | — | Chưa chạy nghiệm thu | Lập ca thử và đối chiếu kết quả |
| RULE-5 | 9 | No duplicated UI frameworks. | P0 | ? | ? | 1 | NOT_STARTED | AUDIT.md · INVENTORY.md | — | — | Chưa chạy nghiệm thu | Lập ca thử và đối chiếu kết quả |
| RULE-6 | 9 | No circular dependencies. | P0 | ? | ? | 1 | NOT_STARTED | AUDIT.md · INVENTORY.md | — | — | Chưa chạy nghiệm thu | Lập ca thử và đối chiếu kết quả |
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
| GATE-9 | 9 | Production plugin package builds successfully. | P0 | ? | ? | 1 | IMPLEMENTED | AUDIT.md · INVENTORY.md | AUDIT.md ZIP | — | Thiếu SHA bản sửa | Xác minh lại từ commit |
| GATE-10 | 9 | Rollback is documented. | P0 | ? | ? | 1 | NOT_STARTED | AUDIT.md · INVENTORY.md | — | — | Chưa chạy nghiệm thu | Lập ca thử và đối chiếu kết quả |
| GATE-11 | 9 | Final score is supported by reproducible evidence. | P0 | ? | ? | 1 | NOT_STARTED | AUDIT.md · INVENTORY.md | — | — | Chưa chạy nghiệm thu | Lập ca thử và đối chiếu kết quả |
| PH-0 | 0 | REPOSITORY AUDIT | P0 | 0 | 1 | 1 | IMPLEMENTED | AUDIT.md | AUDIT.md Phase 0 và INVENTORY.md | — | Chưa có SHA bản sửa | Phase 1 · truy vết enqueue và consumer |
| PH-1 | 1 | PHP AND JAVASCRIPT CLASSIFICATION | P1 | ? | ? | 1 | NOT_STARTED | AUDIT.md | — | — | Chờ duyệt | Theo lộ trình |
| PH-2 | 2 | PROTECT EXISTING API CONTRACTS | P1 | ? | ? | 1 | NOT_STARTED | AUDIT.md | — | — | Chờ duyệt | Theo lộ trình |
| PH-3 | 3 | TARGET ARCHITECTURE | P1 | ? | ? | 1 | NOT_STARTED | AUDIT.md | — | — | Chờ duyệt | Theo lộ trình |
| PH-4 | 4 | SHARED VIEW FRAMEWORK | P1 | ? | ? | 1 | NOT_STARTED | AUDIT.md | — | — | Chờ duyệt | Theo lộ trình |
| PH-5 | 5 | CRUD AND INTERACTION LIFECYCLE | P1 | ? | ? | 1 | NOT_STARTED | AUDIT.md | — | — | Chờ duyệt | Theo lộ trình |
| PH-6 | 6 | POS BUSINESS INTEGRITY | P1 | ? | ? | 1 | NOT_STARTED | AUDIT.md | — | — | Chờ duyệt | Theo lộ trình |
| PH-7 | 7 | WORDPRESS SECURITY | P1 | ? | ? | 1 | NOT_STARTED | AUDIT.md | — | — | Chờ duyệt | Theo lộ trình |
| PH-8 | 8 | ERROR REGISTRY, OBSERVABILITY AND REGRESSION MEMORY | P1 | ? | ? | 1 | NOT_STARTED | AUDIT.md | — | — | Chờ duyệt | Theo lộ trình |
| PH-9 | 9 | TESTING AND CI/CD | P1 | ? | ? | 1 | NOT_STARTED | AUDIT.md | — | — | Chờ duyệt | Theo lộ trình |
