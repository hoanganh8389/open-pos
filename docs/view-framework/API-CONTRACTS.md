# Hợp đồng API · 1f5a077ebde980fe537ba39856f3c7be05db01fc

Nguồn schema và trường bắt buộc nằm trong react/openapi/pos.yaml tại paths → URL → phương thức. Mã phản hồi không thay thế mã lỗi nghiệp vụ. Nhóm /tgs-pos/v1 dùng WordPress REST (cookie và nonce). API POS có URL cơ sở /api/v1, xem moduleRoute trong react/src/api/client.ts khi kết nối module /m.
Riêng API POS dùng Bearer theo security, X-Device-Id và X-Branch khi có. Kiểm tra quyền và tác dụng ghi tại máy chủ theo từng action. Không suy ra quyền từ UI. Lệnh ghi tài chính cần xác minh Idempotency-Key. Chưa có timeout chung, client nhận AbortSignal. 401 thử refresh một lần. Gửi đơn dùng cùng khóa với khoảng chờ 500/1000/2000 ms.
Chưa xác minh end-to-end với Open-Kế Toán. Các tham chiếu là ứng viên theo chuỗi URL trong mã nguồn, có thể gồm chú thích và bỏ sót URL động.

| ID | Phương thức và URL | Xác thực | Tham số và payload | Phản hồi | Vị trí gọi |
|---|---|---|---|---|---|
| POST /pos/auth/exchange | POST /pos/auth/exchange | Không khai báo | inline | 200 AuthTokens, 422 Error | react/src/api/auth.ts:15, react/src/api/auth.ts:21, react/src/infrastructure/posBoot.ts:10 |
| POST /pos/auth/refresh | POST /pos/auth/refresh | Không khai báo | inline | 200 inline, 401 Error | react/src/api/client.ts:253, react/src/mocks/handlers/group-b/auth.ts:49 |
| GET /pos/bootstrap | GET /pos/bootstrap | bearer | branch, lastSale, lastReturn | 200 BootstrapEnvelope, 401 Error | react/src/api/client.ts:127, react/src/api/client.ts:134, react/src/api/hooks/index.ts:23 |
| POST /pos/sequences/reserve | POST /pos/sequences/reserve | bearer | IdempotencyKey, inline | 200 inline, 422 Error | react/src/api/client.ts:127, react/src/api/client.ts:136, react/src/api/client.ts:144 |
| GET /pos/catalog/snapshot | GET /pos/catalog/snapshot | bearer | — | 200 inline, 503 Error | react/src/api/khoKetoan.ts:11, react/src/api/khoKetoan.ts:108, react/src/features/catalog/useCatalog.ts:16 |
| GET /pos/promotions | GET /pos/promotions | bearer | — | 200 inline, 503 Error | react/src/api/hooks/index.ts:113, react/src/api/hooks/index.ts:118, react/src/mocks/handlers/group-a/catalog.ts:24 |
| GET /pos/promo/limits | GET /pos/promo/limits | bearer | branch | 200 inline, 404 Error | react/src/api/hooks/index.ts:150, react/src/features/promotions/promoLimits.ts:6, react/src/mocks/handlers/group-a/catalog.ts:67 |
| GET /pos/catalog/search | GET /pos/catalog/search | bearer | q | 200 ProductList, 503 Error | react/src/api/deNghiKetoan.ts:50, react/src/api/hooks/index.ts:178, react/src/api/khoKetoan.ts:171 |
| GET /pos/catalog/barcode/{code} | GET /pos/catalog/barcode/{code} | bearer | code | 200 inline, 404 Error | Cần truy vết |
| GET /pos/stock | GET /pos/stock | bearer | skus, scope | 200 inline | react/src/api/hooks/index.ts:204, react/src/api/stockOthers.ts:7, react/src/api/stockOthers.ts:19 |
| GET /pos/customers | GET /pos/customers | bearer | q, scope | 200 inline, 422 Error | react/src/api/customerGateway.ts:134, react/src/api/hooks/backoffice.ts:74, react/src/api/hooks/backoffice.ts:79 |
| POST /pos/customers | POST /pos/customers | bearer | IdempotencyKey, CustomerDraft | 201 Customer, 409 Error, 422 Error | react/src/api/customerGateway.ts:134, react/src/api/hooks/backoffice.ts:74, react/src/api/hooks/backoffice.ts:79 |
| GET /pos/customers/check | GET /pos/customers/check | bearer | phone, name | 200 inline, 400 Error | react/src/api/hooks/backoffice.ts:140, react/src/api/hooks/backoffice.ts:146, react/src/mocks/handlers/group-b/customers.ts:89 |
| GET /pos/customers/lookup | GET /pos/customers/lookup | bearer | phone | 200 Customer, 404 Error | react/src/api/hooks/backoffice.ts:133, react/src/mocks/handlers/group-b/customers.ts:81, react/src/mocks/handlers/index.ts:70 |
| GET /pos/loyalty/program | GET /pos/loyalty/program | bearer | — | 200 inline | react/src/api/client.ts:162, react/src/api/hooks/index.ts:84, react/src/mocks/handlers/group-b/customers.ts:48 |
| GET /pos/customers/{id}/loyalty | GET /pos/customers/{id}/loyalty | bearer | id | 200 inline, 404 Error | Cần truy vết |
| GET /pos/loyalty/vouchers/{code} | GET /pos/loyalty/vouchers/{code} | bearer | code | 200 inline, 404 Error | react/src/api/hooks/index.ts:103 |
| POST /pos/orders | POST /pos/orders | bearer | IdempotencyKey, OrderDraft | 200 CreateOrderEnvelope, 201 CreateOrderEnvelope, 409 Error, 422 Error | react/src/api/hooks/backoffice.ts:92, react/src/api/hooks/backoffice.ts:100, react/src/api/orders.ts:29 |
| GET /pos/orders/{id} | GET /pos/orders/{id} | bearer | OrderId | 200 Order, 404 Error | react/src/api/hooks/backoffice.ts:92, react/src/api/hooks/backoffice.ts:100, react/src/features/checkout/QrDialog.tsx:92 |
| POST /pos/orders/{id}/cancel | POST /pos/orders/{id}/cancel | bearer | OrderId, IdempotencyKey | 200 Order, 404 Error, 409 Error | Cần truy vết |
| GET /pos/orders/lookup | GET /pos/orders/lookup | bearer | code | 200 Order, 404 Error | react/src/features/returns/ReturnsPage.tsx:51, react/src/mocks/handlers/group-b/orders.ts:34, react/src/mocks/handlers/index.ts:60 |
| POST /pos/exchanges | POST /pos/exchanges | bearer | IdempotencyKey, inline | 201 inline, 409 Error, 422 Error | react/src/api/client.ts:102, react/src/api/client.ts:104, react/src/features/checkout/useCheckout.ts:53 |
| POST /pos/orders/{id}/invoice-buyer | POST /pos/orders/{id}/invoice-buyer | bearer | OrderId, IdempotencyKey, InvoiceBuyer | 200 Order, 404 Error, 422 Error | Cần truy vết |
| POST /pos/orders/{id}/qr/renew | POST /pos/orders/{id}/qr/renew | bearer | OrderId, IdempotencyKey | 200 Order, 404 Error, 409 Error | Cần truy vết |
| POST /pos/payments/qr/notify | POST /pos/payments/qr/notify | hmac | QrNotify | 200 Order, 401 Error, 404 Error, 409 Error | react/src/mocks/handlers/group-b/orders.ts:165, react/src/mocks/handlers/group-b/qrGateway.ts:60 |
| GET /pos/reports/orders | GET /pos/reports/orders | bearer | from, to, q, status, saleSource, page, pageSize | 200 inline | react/src/api/hooks/backoffice.ts:23, react/src/api/hooks/backoffice.ts:51, react/src/mocks/handlers/group-b/backoffice.ts:355 |
| GET /pos/orders/{id}/returnable | GET /pos/orders/{id}/returnable | bearer | OrderId | 200 inline, 404 Error | Cần truy vết |
| POST /pos/orders/{id}/lines/{lineId}/move-to-z | POST /pos/orders/{id}/lines/{lineId}/move-to-z | bearer | OrderId, lineId, IdempotencyKey | 200 Order, 404 Error, 409 Error | Cần truy vết |
| GET /pos/returns | GET /pos/returns | bearer | from, to, q, page, pageSize | 200 inline | react/src/api/hooks/backoffice.ts:65, react/src/api/hooks/backoffice.ts:78, react/src/features/returns/ReturnDialog.tsx:175 |
| POST /pos/returns | POST /pos/returns | bearer | IdempotencyKey, ReturnDraft | 200 inline, 201 inline, 404 Error, 409 Error, 422 Error | react/src/api/hooks/backoffice.ts:65, react/src/api/hooks/backoffice.ts:78, react/src/features/returns/ReturnDialog.tsx:175 |
| POST /pos/return-approvals | POST /pos/return-approvals | bearer | IdempotencyKey, ReturnApprovalDraft | 201 inline, 404 Error, 409 Error, 422 Error | react/src/features/returns/ReturnDialog.tsx:143, react/src/mocks/handlers/group-b/backoffice.ts:172, react/src/mocks/handlers/group-b/backoffice.ts:401 |
| GET /pos/return-approvals/{id} | GET /pos/return-approvals/{id} | bearer | id | 200 inline, 404 Error | Cần truy vết |
| GET /pos/customers/{id}/orders | GET /pos/customers/{id}/orders | bearer | id, page, pageSize | 200 inline, 404 Error | Cần truy vết |
| GET /pos/customers/{id}/debt | GET /pos/customers/{id}/debt | bearer | id | 200 inline | Cần truy vết |
| POST /pos/customers/{id}/debt/collect | POST /pos/customers/{id}/debt/collect | bearer | id, inline | 200 inline, 400 Error, 409 Error | Cần truy vết |
| GET /pos/reports/dashboard | GET /pos/reports/dashboard | bearer | from, to | 200 inline | react/src/api/hooks/backoffice.ts:109, react/src/mocks/handlers/group-b/backoffice.ts:424, react/src/mocks/handlers/index.ts:82 |
| GET /pos/shifts/current | GET /pos/shifts/current | bearer | — | 200 inline, 404 Error | react/src/api/hooks/backoffice.ts:120, react/src/mocks/handlers/group-b/backoffice.ts:473, react/src/mocks/handlers/index.ts:78 |
| POST /pos/shifts/open | POST /pos/shifts/open | bearer | IdempotencyKey, inline | 201 inline, 409 Error | react/src/features/shift/ShiftPage.tsx:255, react/src/mocks/handlers/group-b/backoffice.ts:480, react/src/mocks/handlers/index.ts:79 |
| POST /pos/shifts/close | POST /pos/shifts/close | bearer | IdempotencyKey, ShiftCloseDraft | 200 inline, 404 Error, 409 Error, 422 Error | react/src/features/shift/ShiftPage.tsx:136, react/src/mocks/handlers/group-b/backoffice.ts:492, react/src/mocks/handlers/index.ts:80 |
| GET /policies | GET /policies | bearer | at, branch, channel, domain | 200 inline | Cần truy vết |
| GET /tgs-pos/v1/pos/bootstrap | GET /tgs-pos/v1/pos/bootstrap | wpCookie | branch | 200 BootstrapEnvelope (+ sources riêng WP; header X-TGS-POS-Sources), 401 WpError, 403 WpError, 503 WpError | Chưa nối màn bán (G3, chỉ đọc; G5 sẽ gọi) |
| GET /tgs-pos/v1/pos/catalog/snapshot | GET /tgs-pos/v1/pos/catalog/snapshot | wpCookie | branch | 200 CatalogSnapshot, 401 WpError, 403 WpError, 503 WpError | Chưa nối màn bán (G3, chỉ đọc; G5 sẽ gọi) |
| GET /tgs-pos/v1/pos/catalog/search | GET /tgs-pos/v1/pos/catalog/search | wpCookie | branch, q | 200 ProductList, 401 WpError, 403 WpError, 503 WpError | Chưa nối màn bán (G3, chỉ đọc; G5 sẽ gọi) |
| GET /tgs-pos/v1/pos/stock | GET /tgs-pos/v1/pos/stock | wpCookie | branch, skus, scope | 200 StockLevel[], 401 WpError, 403 WpError, 503 WpError | Chưa nối màn bán (G3, chỉ đọc; G5 sẽ gọi) |
| GET /tgs-pos/v1/pos/customers | GET /tgs-pos/v1/pos/customers | wpCookie | branch, q | 200 Customer[], 401 WpError, 403 WpError, 503 WpError | Chưa nối màn bán (G3, chỉ đọc; G5 sẽ gọi) |
| GET /tgs-pos/v1/cskh | GET /tgs-pos/v1/cskh | wpCookie | from, to, search | 200 CskhReport, 403 WpError, 503 WpError | Cần truy vết |
| GET /tgs-pos/v1/activity-log | GET /tgs-pos/v1/activity-log | wpCookie | from, to, act | 200 ActivityLogReport, 403 WpError, 503 WpError | Cần truy vết |
| GET /tgs-pos/v1/settings | GET /tgs-pos/v1/settings | wpCookie | — | 200 StoreSettings, 403 WpError | Cần truy vết |
| POST /tgs-pos/v1/settings | POST /tgs-pos/v1/settings | wpCookie | StoreSettingsDraft | 200 StoreSettings, 403 WpError, 422 WpError | Cần truy vết |
| GET /tgs-pos/v1/shop-theme | GET /tgs-pos/v1/shop-theme | wpCookie | — | 200 ShopThemeList, 403 WpError, 503 WpError | Cần truy vết |
| POST /tgs-pos/v1/shop-theme | POST /tgs-pos/v1/shop-theme | wpCookie | inline | 200 ShopThemeSaved, 403 WpError | Cần truy vết |
| GET /tgs-pos/v1/training | GET /tgs-pos/v1/training | wpCookie | — | 200 TrainingList, 403 WpError | Cần truy vết |
| GET /tgs-pos/v1/ketoan-orders | GET /tgs-pos/v1/ketoan-orders | wpCookie | from, to | 200 inline, 401 WpError, 403 WpError, 422 WpError | Cần truy vết |
| GET /tgs-pos/v1/source-mode | GET /tgs-pos/v1/source-mode | wpCookie + X-WP-Nonce bắt buộc, chỉ quản trị mạng | blogId | 200 inline {blogId, mode, canChange, default}, 401 WpError, 403 WpError | Chưa có màn gọi (G2, thêm tay 23/12/2026; includes/class-tgs-pos-source-mode.php:107) |
| POST /tgs-pos/v1/source-mode | POST /tgs-pos/v1/source-mode | wpCookie + X-WP-Nonce bắt buộc, chỉ quản trị mạng | inline {blogId?, mode: ketoan\|local} | 200 inline {blogId, mode, previous}, 401 WpError, 403 WpError, 422 WpError | Chưa có màn gọi (G2; công tắc nguồn chứng từ theo shop, mặc định ketoan) |
| GET /tgs-pos/v1/ketoan-hold | GET /tgs-pos/v1/ketoan-hold | wpCookie + X-WP-Nonce bắt buộc, chỉ quản trị mạng | blogId | 200 inline [{event_id, type, subject, blog_id, error, updated_at}], 401 WpError, 403 WpError | Chưa có màn gọi (G2; includes/class-tgs-pos-ketoan-events.php:51) |
| POST /tgs-pos/v1/ketoan-hold | POST /tgs-pos/v1/ketoan-hold | wpCookie + X-WP-Nonce bắt buộc, chỉ quản trị mạng | inline {eventId, action: approve\|ignore} | 200 inline {status}, 403 WpError, 404 WpError, 422 WpError | Chưa có màn gọi (G2; duyệt / bỏ sự kiện kế toán "chờ xem" của shop local) |
| GET /tgs-pos/v1/payments/transactions | GET /tgs-pos/v1/payments/transactions | wpCookie | from, to, page, size | 200 WpPaymentTransactionsPage, 422 WpError, 503 WpError | Cần truy vết |
| GET /tgs-pos/v1/einvoice/statuses | GET /tgs-pos/v1/einvoice/statuses | wpCookie | from, to, status, age, documentType | 200 WpEinvoiceStatusList, 503 WpError | Cần truy vết |
| GET /tgs-pos/v1/einvoice/{saleLedgerId}/pdf | GET /tgs-pos/v1/einvoice/{saleLedgerId}/pdf | wpCookie | saleLedgerId | 200 WpEinvoicePdf, 404 WpError | Cần truy vết |
| POST /tgs-pos/v1/einvoice/{saleLedgerId}/email-portal | POST /tgs-pos/v1/einvoice/{saleLedgerId}/email-portal | wpCookie | saleLedgerId, inline | 200 inline, 422 WpError | Cần truy vết |
| POST /tgs-pos/v1/einvoice/{saleLedgerId}/resend | POST /tgs-pos/v1/einvoice/{saleLedgerId}/resend | wpCookie | saleLedgerId, inline | 200 WpEinvoiceActionResult, 400 WpError | Cần truy vết |
| POST /tgs-pos/v1/einvoice/{saleLedgerId}/danger-flags | POST /tgs-pos/v1/einvoice/{saleLedgerId}/danger-flags | wpCookie | saleLedgerId, inline | 200 WpEinvoiceActionResult | Cần truy vết |
| POST /tgs-pos/v1/einvoice/{saleLedgerId}/recover-no | POST /tgs-pos/v1/einvoice/{saleLedgerId}/recover-no | wpCookie | saleLedgerId, inline | 200 WpEinvoiceActionResult, 400 WpError | Cần truy vết |
| POST /tgs-pos/v1/einvoice/{saleLedgerId}/replacement | POST /tgs-pos/v1/einvoice/{saleLedgerId}/replacement | wpCookie | saleLedgerId, inline | 200 WpEinvoiceActionResult, 403 WpError | Cần truy vết |
| POST /tgs-pos/v1/einvoice/{saleLedgerId}/invoice-date | POST /tgs-pos/v1/einvoice/{saleLedgerId}/invoice-date | wpCookie | saleLedgerId, inline | 200 WpEinvoiceActionResult, 403 WpError | Cần truy vết |
| GET /tgs-pos/v1/einvoice/{saleLedgerId}/logs | GET /tgs-pos/v1/einvoice/{saleLedgerId}/logs | wpCookie | saleLedgerId | 200 WpEinvoiceLogs | Cần truy vết |
| GET /tgs-pos/v1/einvoice/{saleLedgerId}/bill | GET /tgs-pos/v1/einvoice/{saleLedgerId}/bill | wpCookie | saleLedgerId | 200 WpLedgerBill | Cần truy vết |
| GET /tgs-pos/v1/einvoice/return/{returnLedgerId}/bill | GET /tgs-pos/v1/einvoice/return/{returnLedgerId}/bill | wpCookie | returnLedgerId | 200 WpReturnBill, 404 WpError | Cần truy vết |
| GET /tgs-pos/v1/einvoice/return/{returnLedgerId}/pdf | GET /tgs-pos/v1/einvoice/return/{returnLedgerId}/pdf | wpCookie | returnLedgerId | 200 WpEinvoicePdf, 404 WpError | Cần truy vết |
| GET /tgs-pos/v1/einvoice/return-adjustment/{queueId} | GET /tgs-pos/v1/einvoice/return-adjustment/{queueId} | wpCookie | queueId | 200 WpReturnAdjustment, 404 WpError | Cần truy vết |
| POST /tgs-pos/v1/einvoice/return-adjustment/{queueId}/confirm | POST /tgs-pos/v1/einvoice/return-adjustment/{queueId}/confirm | wpCookie | queueId | 200 WpReturnAdjustment, 400 WpError | Cần truy vết |
| GET /tgs-pos/v1/einvoice/book-close | GET /tgs-pos/v1/einvoice/book-close | wpCookie | — | 200 WpBookClose | Cần truy vết |
| GET /tgs-pos/v1/qr-config | GET /tgs-pos/v1/qr-config | wpCookie | — | 200 WpQrConfigState | Cần truy vết |
| POST /tgs-pos/v1/qr-config | POST /tgs-pos/v1/qr-config | wpCookie | inline | 200 WpQrConfigSaveResult, 422 WpError | Cần truy vết |
| GET /tgs-pos/v1/internal-transfers | GET /tgs-pos/v1/internal-transfers | wpCookie | direction, status, search, date_from, date_to, page, per_page | 200 WpTransferList, 401 WpError | Cần truy vết |
| GET /tgs-pos/v1/internal-transfers/{id} | GET /tgs-pos/v1/internal-transfers/{id} | wpCookie | id | 200 WpTransferDetail, 400 WpError | Cần truy vết |
| POST /tgs-pos/v1/internal-transfers/{id}/{op} | POST /tgs-pos/v1/internal-transfers/{id}/{op} | wpCookie | id, op, WpTransferActionBody | 200 WpTransferActionResult, 400 WpError, 403 WpError | Cần truy vết |
| GET /tgs-pos/v1/internal-transfers/log | GET /tgs-pos/v1/internal-transfers/log | wpCookie | limit | 200 WpTransferLog | Cần truy vết |
| GET /tgs-pos/v1/internal-transfers/report | GET /tgs-pos/v1/internal-transfers/report | wpCookie | direction, status, date_from, date_to, page, per_page | 200 WpTransferReport | Cần truy vết |
| GET /tgs-pos/v1/transfer-requests | GET /tgs-pos/v1/transfer-requests | wpCookie | page, created_from, created_to, status, code, from_shop, to_shop | 200 WpTransferRequestList, 400 WpError | Cần truy vết |
| POST /tgs-pos/v1/transfer-requests | POST /tgs-pos/v1/transfer-requests | wpCookie | WpTransferRequestInput | 200 WpTransferRequestSaved, 422 WpError | Cần truy vết |
| GET /tgs-pos/v1/transfer-requests/{id} | GET /tgs-pos/v1/transfer-requests/{id} | wpCookie | id | 200 WpTransferRequestDetail, 403 WpError, 422 WpError | Cần truy vết |
| POST /tgs-pos/v1/transfer-requests/{id} | POST /tgs-pos/v1/transfer-requests/{id} | wpCookie | id, WpTransferRequestInput | 200 WpTransferRequestSaved, 403 WpError, 422 WpError | Cần truy vết |
| GET /tgs-pos/v1/transfer-requests/form-options | GET /tgs-pos/v1/transfer-requests/form-options | wpCookie | — | 200 WpTransferRequestOptions | Cần truy vết |
| GET /tgs-pos/v1/transfer-requests/products | GET /tgs-pos/v1/transfer-requests/products | wpCookie | query, limit | 200 inline | Cần truy vết |
| GET /tgs-pos/v1/transfer-requests/customers | GET /tgs-pos/v1/transfer-requests/customers | wpCookie | q | 200 inline | Cần truy vết |
| POST /tgs-pos/v1/transfer-requests/delete-all | POST /tgs-pos/v1/transfer-requests/delete-all | wpCookie | inline | 200 inline, 403 WpError | Cần truy vết |
| GET /tgs-pos/v1/cash-fund | GET /tgs-pos/v1/cash-fund | wpCookie | from, to | 200 WpCashFundState, 403 WpError | Cần truy vết |
| POST /tgs-pos/v1/cash-fund/entries | POST /tgs-pos/v1/cash-fund/entries | wpCookie | WpCashFundEntryInput | 200 WpCashFundEntryResult, 422 WpError | Cần truy vết |
| DELETE /tgs-pos/v1/cash-fund/entries/{id} | DELETE /tgs-pos/v1/cash-fund/entries/{id} | wpCookie | id, from, to | 200 WpCashFundStateResult, 422 WpError | Cần truy vết |
| POST /tgs-pos/v1/cash-fund/settings | POST /tgs-pos/v1/cash-fund/settings | wpCookie | WpCashFundSettingsInput | 200 WpCashFundStateResult, 422 WpError | Cần truy vết |
| GET /tgs-pos/v1/cash-transfers | GET /tgs-pos/v1/cash-transfers | wpCookie | — | 200 WpCashTransferList | Cần truy vết |
| POST /tgs-pos/v1/cash-transfers | POST /tgs-pos/v1/cash-transfers | wpCookie | WpCashTransferInput | 200 WpCashTransferSaveResult, 400 WpError | Cần truy vết |
| GET /tgs-pos/v1/cash-transfers/form | GET /tgs-pos/v1/cash-transfers/form | wpCookie | edit_ct_id | 200 WpCashTransferForm | Cần truy vết |
| POST /tgs-pos/v1/cash-transfers/{id} | POST /tgs-pos/v1/cash-transfers/{id} | wpCookie | id, WpCashTransferInput | 200 WpCashTransferSaveResult, 400 WpError | Cần truy vết |
| GET /tgs-pos/v1/stock-report | GET /tgs-pos/v1/stock-report | wpCookie | search | 200 KhoStockReport, 401 WpError, 403 WpError, 503 WpError | Cần truy vết |
| GET /tgs-pos/v1/stock-report/moved | GET /tgs-pos/v1/stock-report/moved | wpCookie | from, to | 200 KhoMovedSkus, 400 WpError, 503 WpError | Cần truy vết |
| GET /tgs-pos/v1/stock-ledger | GET /tgs-pos/v1/stock-ledger | wpCookie | from, to, search | 200 KhoLedgerReport, 400 WpError, 503 WpError | Cần truy vết |
| GET /tgs-pos/v1/stock-card | GET /tgs-pos/v1/stock-card | wpCookie | sku, from, to | 200 KhoStockCard, 422 WpError | Cần truy vết |
| GET /tgs-pos/v1/stock-card/doc/{ledgerId} | GET /tgs-pos/v1/stock-card/doc/{ledgerId} | wpCookie | ledgerId | 200 KhoStockDoc, 404 WpError | Cần truy vết |
| GET /tgs-pos/v1/stock-card/search | GET /tgs-pos/v1/stock-card/search | wpCookie | query | 200 KhoSkuSearch | Cần truy vết |
| GET /tgs-pos/v1/adjustment-export/context | GET /tgs-pos/v1/adjustment-export/context | wpCookie | — | 200 AdjExportContext | Cần truy vết |
| GET /tgs-pos/v1/adjustment-export/products | GET /tgs-pos/v1/adjustment-export/products | wpCookie | query, limit | 200 AdjExportProducts | Cần truy vết |
| GET /tgs-pos/v1/adjustment-export | GET /tgs-pos/v1/adjustment-export | wpCookie | page, code, reason, status, items, quantity, created | 200 AdjExportList | Cần truy vết |
| POST /tgs-pos/v1/adjustment-export | POST /tgs-pos/v1/adjustment-export | wpCookie | AdjExportDraft | 200 AdjExportCreated, 422 WpError | Cần truy vết |
| GET /tgs-pos/v1/adjustment-export/{poId} | GET /tgs-pos/v1/adjustment-export/{poId} | wpCookie | poId | 200 AdjExportDetail, 403 WpError, 422 WpError | Cần truy vết |
| GET /tgs-pos/v1/stock-max/context | GET /tgs-pos/v1/stock-max/context | wpCookie | — | 200 SmrContext | Cần truy vết |
| GET /tgs-pos/v1/stock-max/existing | GET /tgs-pos/v1/stock-max/existing | wpCookie | status, search | 200 SmrExList | Cần truy vết |
| POST /tgs-pos/v1/stock-max/existing | POST /tgs-pos/v1/stock-max/existing | wpCookie | SmrExDraft | 200 SmrCreated, 400 WpError | Cần truy vết |
| GET /tgs-pos/v1/stock-max/existing/products | GET /tgs-pos/v1/stock-max/existing/products | wpCookie | search, all | 200 SmrExProducts | Cần truy vết |
| POST /tgs-pos/v1/stock-max/sell-speed | POST /tgs-pos/v1/stock-max/sell-speed | wpCookie | inline | 200 SmrSellSpeed | Cần truy vết |
| GET /tgs-pos/v1/stock-max/sell-speed/detail | GET /tgs-pos/v1/stock-max/sell-speed/detail | wpCookie | sku | 200 SmrSellSpeedDetail | Cần truy vết |
| GET /tgs-pos/v1/stock-max/existing/{id} | GET /tgs-pos/v1/stock-max/existing/{id} | wpCookie | id | 200 SmrExDetail, 404 WpError | Cần truy vết |
| POST /tgs-pos/v1/stock-max/existing/{id}/save | POST /tgs-pos/v1/stock-max/existing/{id}/save | wpCookie | id, SmrExDraft | 200 SmrSaved, 400 WpError | Cần truy vết |
| POST /tgs-pos/v1/stock-max/existing/{id}/review | POST /tgs-pos/v1/stock-max/existing/{id}/review | wpCookie | id, SmrExReview | 200 SmrSaved, 400 WpError | Cần truy vết |
| POST /tgs-pos/v1/stock-max/existing/{id}/status | POST /tgs-pos/v1/stock-max/existing/{id}/status | wpCookie | id, SmrStatusBody | 200 SmrSaved, 400 WpError | Cần truy vết |
| POST /tgs-pos/v1/stock-max/existing/{id}/apply | POST /tgs-pos/v1/stock-max/existing/{id}/apply | wpCookie | id | 200 SmrApplied, 400 WpError | Cần truy vết |
| GET /tgs-pos/v1/stock-max/new | GET /tgs-pos/v1/stock-max/new | wpCookie | status, search | 200 SmrNwList | Cần truy vết |
| POST /tgs-pos/v1/stock-max/new | POST /tgs-pos/v1/stock-max/new | wpCookie | SmrNwDraft | 200 SmrCreated, 400 WpError, 500 WpError | Cần truy vết |
| GET /tgs-pos/v1/stock-max/new/shops | GET /tgs-pos/v1/stock-max/new/shops | wpCookie | — | 200 SmrShops, 500 WpError | Cần truy vết |
| GET /tgs-pos/v1/stock-max/new/global-products | GET /tgs-pos/v1/stock-max/new/global-products | wpCookie | keyword | 200 SmrGlobalProducts | Cần truy vết |
| GET /tgs-pos/v1/stock-max/new/{id} | GET /tgs-pos/v1/stock-max/new/{id} | wpCookie | id | 200 SmrNwDetail, 404 WpError | Cần truy vết |
| POST /tgs-pos/v1/stock-max/new/{id}/cell | POST /tgs-pos/v1/stock-max/new/{id}/cell | wpCookie | id, SmrNwCell | 200 SmrSaved, 400 WpError | Cần truy vết |
| POST /tgs-pos/v1/stock-max/new/{id}/item-sku | POST /tgs-pos/v1/stock-max/new/{id}/item-sku | wpCookie | id, inline | 200 SmrNwItemSku, 400 WpError | Cần truy vết |
| POST /tgs-pos/v1/stock-max/new/{id}/item-name | POST /tgs-pos/v1/stock-max/new/{id}/item-name | wpCookie | id, inline | 200 SmrNwItemName, 400 WpError | Cần truy vết |
| DELETE /tgs-pos/v1/stock-max/new/{id}/items/{itemId} | DELETE /tgs-pos/v1/stock-max/new/{id}/items/{itemId} | wpCookie | id, itemId | 200 inline, 400 WpError | Cần truy vết |
| POST /tgs-pos/v1/stock-max/new/{id}/status | POST /tgs-pos/v1/stock-max/new/{id}/status | wpCookie | id, SmrStatusBody | 200 inline, 400 WpError | Cần truy vết |
| POST /tgs-pos/v1/stock-max/new/{id}/apply | POST /tgs-pos/v1/stock-max/new/{id}/apply | wpCookie | id | 200 SmrApplied, 400 WpError | Cần truy vết |
| GET /tgs-pos/v1/shelf-layout | GET /tgs-pos/v1/shelf-layout | wpCookie | — | 200 ShelfLayout | Cần truy vết |
| POST /tgs-pos/v1/shelf-layout | POST /tgs-pos/v1/shelf-layout | wpCookie | inline | 200 ShelfLayout | Cần truy vết |
| GET /tgs-pos/v1/shelf-layout/sources | GET /tgs-pos/v1/shelf-layout/sources | wpCookie | — | 200 ShelfSources | Cần truy vết |
| GET /tgs-pos/v1/shelf-layout/from/{blogId} | GET /tgs-pos/v1/shelf-layout/from/{blogId} | wpCookie | blogId | 200 ShelfLayout, 422 WpError | Cần truy vết |

## Kiểm tra thay đổi schema · 17/12/2026

npm run check xác minh fingerprint của OpenAPI sau chuẩn hóa thứ tự khóa. Kiểm tra giữ cả schema tham chiếu và header bắt buộc. Nếu thay đổi hợp đồng có chủ đích, review diff OpenAPI rồi chạy node scripts/check-api-contract.mjs --update trong react và commit tệp khóa cùng thay đổi.
