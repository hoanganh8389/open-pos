# Ma trận PHP và JS · 1f5a077ebde980fe537ba39856f3c7be05db01fc

KEEP giữ nguyên tích hợp, công cụ hoặc thư viện. MIGRATE là ứng viên cần kiểm tra tương đương. GENERATED là đầu ra build. UNKNOWN cần truy vết. REMOVE đã chứng minh tương đương và loại khỏi bản phát hành. Mẫu số legacy = REMOVE + MIGRATE + UNKNOWN. Trước 22/12 bảng ghi 103 (64 REMOVE + 39 MIGRATE) nhưng bỏ sót 4 UNKNOWN vẫn còn trong bản phát hành, nên PROGRESS báo còn 39 trong khi bảng còn 43. Chủ chốt 22/12: toàn bộ templates/front/partials/shop-theme/* (yêu cầu ghi 15 tệp, cây nguồn và bảng thực có 13) và 3 admin-views (qr-config-overview, qr-config-shop, site-pos-permissions) chuyển MIGRATE → KEEP vì đang phục vụ, ra khỏi mẫu số. Tổng 16 tệp ra khỏi mẫu số. Mẫu số mới 64 + 23 + 4 = 91; đã bỏ 64/91, còn 27 (23 MIGRATE + 4 UNKNOWN). Sau lô 22/12 (gỡ pos-order-recon.js, pos-shift-close.js): 66 + 21 + 4 = 91, còn 25. Sau Theo dõi sản phẩm sang React (22/12, gỡ 16 tệp trong mẫu số): 82 + 5 + 4 = 91, còn 9.
WordPress multisite thử nghiệm đã nạp 100 tệp PHP khớp SHA-256 sau chuẩn hóa CRLF. Xem trace.php và runtime.json. Nguồn nạp tĩnh chỉ chứng minh có đường dẫn trong mã.
Dấu vết theo tên tệp có thể trùng tên, bao gồm cả test và chú thích. Cần kiểm tra loader động, hook, lịch chạy, người dùng bên ngoài và rollback trước khi xóa.

| Tệp | Phân loại tạm | Hook hoặc lý do | Tham chiếu theo tên |
|---|---|---|---|
| assets/js/ajax.js | UNKNOWN | Chưa xác định | — |
| assets/js/alpine.min.js | KEEP | Thư viện nén hoặc service worker | 1 · templates/front/partials/pos-layout-common.php:69 |
| assets/js/autocomplete.min.js | KEEP | Thư viện nén hoặc service worker | — |
| assets/js/data-table.min.js | KEEP | Thư viện nén hoặc service worker | 1 · include/class-tmdpos-init.php:411 |
| assets/js/datatable-button.min.js | KEEP | Thư viện nén hoặc service worker | — |
| assets/js/datatable-datetime.js | KEEP | Đường nạp tĩnh include/class-tmdpos-init.php:412 | 1 · include/class-tmdpos-init.php:412 |
| assets/js/datatable-html5.js | KEEP | Thư viện DataTables, chưa xác định consumer | — |
| assets/js/datatable-moment.js | KEEP | Đường nạp tĩnh include/class-tmdpos-init.php:413 | 1 · include/class-tmdpos-init.php:413 |
| assets/js/datatable-print.min.js | KEEP | Thư viện nén hoặc service worker | — |
| assets/js/front-script.js | KEEP | Đường nạp tĩnh include/class-tmdpos-init.php:414 | 1 · include/class-tmdpos-init.php:414 |
| assets/js/gift-product-functions.js | UNKNOWN | Chưa xác định | 1 · assets/js/pos-mobile-flow.js:484 |
| assets/js/graph-canvas.min.js | KEEP | Thư viện nén hoặc service worker | 1 · include/class-tmdpos-init.php:410 |
| assets/js/jsbarcode.min.js | KEEP | Thư viện nén hoặc service worker | 1 · include/class-tmdpos-init.php:415 |
| assets/js/owl.carousel.min.js | KEEP | Thư viện nén hoặc service worker | — |
| assets/js/pos-activity-beacon.js | KEEP | wp_ajax_ | 3 · includes/class-tgs-pos-activity-hook.php:66, includes/class-tgs-pos-activity-logger.php:239, templates/front/partials/pos-layout-common.php:106 |
| assets/js/pos-auto-reload.js | REMOVE | Đã gỡ 22/12: Theo dõi sản phẩm sang React (route expiring-products), hết loader | trước khi gỡ: 2 · include/class-tmdpos-init.php:484, include/class-tmdpos-init.php:486 |
| assets/js/pos-barcode.js | REMOVE | React checkout supersedes the removed PHP checkout renderer | The last in-repo runtime loader was pos-layout-tailwind.php (removed in 8c358923). |
| assets/js/pos-bctk-reports.js | REMOVE | React backoffice screen retained | Legacy enqueue and views verified |
| assets/js/pos-cart-verify.js | REMOVE | Orphaned checkout script | Checkout renderer and bundle removed; fixture generators read pinned Git source when applicable. |
| assets/js/pos-cart.js | REMOVE | Orphaned checkout script | Checkout renderer and bundle removed; fixture generators read pinned Git source when applicable. |
| assets/js/pos-category-sales-report.js | REMOVE | React thay thế và route parity đạt | 88026e7025d10073d7774019a3ce40ad0fa0b679 |
| assets/js/pos-category.js | REMOVE | React checkout supersedes the removed PHP checkout renderer | The last in-repo runtime loader was pos-layout-tailwind.php (removed in 8c358923). |
| assets/js/pos-column-resizer.js | REMOVE | Đã gỡ 22/12: Theo dõi sản phẩm sang React (route expiring-products), hết loader | trước khi gỡ: 1 · templates/front/partials/pos-layout-common.php:77 |
| assets/js/pos-customer-lookup.js | REMOVE | React backoffice screen retained | Legacy enqueue and views verified |
| assets/js/pos-customer.js | REMOVE | React checkout supersedes the removed PHP checkout renderer | The last in-repo runtime loader was pos-layout-tailwind.php (removed in 8c358923). |
| assets/js/pos-daily-sales-report.js | REMOVE | React thay thế và route parity đạt | 88026e7025d10073d7774019a3ce40ad0fa0b679 |
| assets/js/pos-dashboard.js | REMOVE | React checkout supersedes the removed PHP checkout renderer | The last in-repo runtime loader was pos-layout-tailwind.php (removed in 8c358923). |
| assets/js/pos-exchange-return.js | REMOVE | React checkout supersedes the removed PHP checkout renderer | The last in-repo runtime loader was pos-layout-tailwind.php (removed in 8c358923). |
| assets/js/pos-fake-stock.js | REMOVE | React checkout supersedes the removed PHP checkout renderer | The last in-repo runtime loader was pos-layout-tailwind.php (removed in 8c358923). |
| assets/js/pos-font-scale.js | REMOVE | Đã gỡ 22/12: Theo dõi sản phẩm sang React (route expiring-products), hết loader | trước khi gỡ: 3 · include/class-tmdpos-init.php:478, include/class-tmdpos-init.php:480, react/src/features/backoffice/SettingsPage.tsx:16 |
| assets/js/pos-gift-approval.js | REMOVE | React checkout supersedes the removed PHP checkout renderer | The last in-repo runtime loader was pos-layout-tailwind.php (removed in 8c358923). |
| assets/js/pos-gift-lots.js | REMOVE | Orphaned checkout script | Checkout renderer and bundle removed; fixture generators read pinned Git source when applicable. |
| assets/js/pos-global-customer.js | REMOVE | React checkout supersedes the removed PHP checkout renderer | The last in-repo runtime loader was pos-layout-tailwind.php (removed in 8c358923). |
| assets/js/pos-htsoft-import.js | REMOVE | React checkout supersedes the removed PHP checkout renderer | The last in-repo runtime loader was pos-layout-tailwind.php (removed in 8c358923). |
| assets/js/pos-internal-transfers.js | REMOVE | React warehouse screen retained | Legacy loader and route verified |
| assets/js/pos-keyboard.js | REMOVE | React checkout supersedes the removed PHP checkout renderer | The last in-repo runtime loader was pos-layout-tailwind.php (removed in 8c358923). |
| assets/js/pos-mobile-flow.js | REMOVE | React checkout supersedes the removed PHP checkout renderer | The last in-repo runtime loader was pos-layout-tailwind.php (removed in 8c358923). |
| assets/js/pos-mobile-stock-check.js | REMOVE | React checkout supersedes the removed PHP checkout renderer | The last in-repo runtime loader was pos-layout-tailwind.php (removed in 8c358923). |
| assets/js/pos-mobile-subpage.js | REMOVE | Đã gỡ 22/12: Theo dõi sản phẩm sang React (route expiring-products), hết loader | trước khi gỡ: 1 · templates/front/partials/pos-layout-common.php:91 |
| assets/js/pos-notes.js | REMOVE | React checkout supersedes the removed PHP checkout renderer | The last in-repo runtime loader was pos-layout-tailwind.php (removed in 8c358923). |
| assets/js/pos-order-detail-modal.js | REMOVE | Đã gỡ 22/12: Theo dõi sản phẩm sang React (route expiring-products), hết loader | trước khi gỡ: 1 · templates/front/partials/pos-layout-common.php:72 |
| assets/js/pos-order-recon.js | REMOVE | Loader cuối là pos-orders.php (xoá ở 8c358923); React OrdersPage giữ màn Đơn hàng | Không còn tham chiếu trong nguồn phát hành, plugin anh em, theme; test-legacy-route-parity, test-legacy-script-loader, e2e:wp (22/12) |
| assets/js/pos-order.js | REMOVE | React checkout supersedes the removed PHP checkout renderer | The last in-repo runtime loader was pos-layout-tailwind.php (removed in 8c358923). |
| assets/js/pos-pagination.js | REMOVE | Đã gỡ 22/12: Theo dõi sản phẩm sang React (route expiring-products), hết loader | trước khi gỡ: 1 · templates/front/partials/pos-layout-common.php:71 |
| assets/js/pos-payment.js | REMOVE | React checkout supersedes the removed PHP checkout renderer | The last in-repo runtime loader was pos-layout-tailwind.php (removed in 8c358923). |
| assets/js/pos-persistence.js | REMOVE | React checkout supersedes the removed PHP checkout renderer | The last in-repo runtime loader was pos-layout-tailwind.php (removed in 8c358923). |
| assets/js/pos-product-simple-search.js | REMOVE | React checkout supersedes the removed PHP checkout renderer | The last in-repo runtime loader was pos-layout-tailwind.php (removed in 8c358923). |
| assets/js/pos-promotion.js | REMOVE | Orphaned checkout script | Checkout renderer and bundle removed; fixture generators read pinned Git source when applicable. |
| assets/js/pos-receipt-template.js | REMOVE | Orphaned checkout script | Checkout renderer and bundle removed; fixture generators read pinned Git source when applicable. |
| assets/js/pos-return-modal.js | REMOVE | Đã gỡ 22/12: Theo dõi sản phẩm sang React (route expiring-products), hết loader | trước khi gỡ: 4 · assets/js/pos-bctk-reports.js:293, assets/js/pos-bctk-reports.js:296, assets/js/pos-bctk-reports.js:1119 |
| assets/js/pos-return-payment-modal.js | REMOVE | React backoffice screen retained | Legacy enqueue and views verified |
| assets/js/pos-return-tax-preview.js | REMOVE | Đã gỡ 22/12: Theo dõi sản phẩm sang React (route expiring-products), hết loader | trước khi gỡ: 2 · includes/class-tgs-pos-einvoice-thao-tac-rest.php:5, templates/front/partials/pos-layout-common.php:107 |
| assets/js/pos-sales-collection-report.js | REMOVE | React thay thế và route parity đạt | 88026e7025d10073d7774019a3ce40ad0fa0b679 |
| assets/js/pos-shelf-layout.js | REMOVE | React backoffice screen retained | Legacy enqueue and views verified |
| assets/js/pos-shift-close.js | REMOVE | Loader cuối là pos-layout-tailwind.php (xoá ở 8c358923); partial pos-compact-account.php không còn được nạp; React mở route shift | Không còn tham chiếu trong nguồn phát hành, plugin anh em, theme; test-legacy-route-parity, test-legacy-script-loader, e2e:wp (22/12) |
| assets/js/pos-smart-grid.js | REMOVE | Đã gỡ 22/12: Theo dõi sản phẩm sang React (route expiring-products), hết loader | trước khi gỡ: 2 · templates/front/partials/pos-layout-common.php:78, templates/front/partials/pos-layout-common.php:84 |
| assets/js/pos-split-payment.js | REMOVE | Orphaned checkout script | Checkout renderer and bundle removed; fixture generators read pinned Git source when applicable. |
| assets/js/pos-stats-dashboard.js | REMOVE | React backoffice screen retained | Legacy enqueue and views verified |
| assets/js/pos-stock-max-new.js | REMOVE | React warehouse screen retained | Legacy loader and route verified |
| assets/js/pos-stock-max.js | REMOVE | React warehouse screen retained | Legacy loader and route verified |
| assets/js/pos-stock-report.js | REMOVE | React warehouse screen retained | Legacy loader and route verified |
| assets/js/pos-tab-sync.js | REMOVE | Đã gỡ 22/12: Theo dõi sản phẩm sang React (route expiring-products), hết loader | trước khi gỡ: 1 · templates/front/partials/pos-layout-common.php:79 |
| assets/js/pos-table-excel-tools.js | REMOVE | Đã gỡ 22/12: Theo dõi sản phẩm sang React (route expiring-products), hết loader | trước khi gỡ: 1 · templates/front/partials/pos-layout-common.php:76 |
| assets/js/pos-tailwind.js | REMOVE | React checkout supersedes the removed PHP checkout renderer | The last in-repo runtime loader was pos-layout-tailwind.php (removed in 8c358923). |
| assets/js/pos-tax-lookup.js | REMOVE | Orphaned checkout script | Checkout renderer and bundle removed; fixture generators read pinned Git source when applicable. |
| assets/js/pos-ui-system.js | REMOVE | Đã gỡ 22/12: Theo dõi sản phẩm sang React (route expiring-products), hết loader | trước khi gỡ: 1 · templates/front/partials/pos-layout-common.php:70 |
| assets/js/pos-ui.js | REMOVE | Orphaned checkout script | Checkout renderer and bundle removed; fixture generators read pinned Git source when applicable. |
| assets/js/pos-vietinbank-check.js | REMOVE | React checkout supersedes the removed PHP checkout renderer | The last in-repo runtime loader was pos-layout-tailwind.php (removed in 8c358923). |
| assets/js/pos-vietinbank-transactions.js | REMOVE | React backoffice screen retained | Legacy enqueue and views verified |
| assets/js/pos-viettel-tax.js | REMOVE | React backoffice screen retained | Legacy enqueue and views verified |
| assets/js/tgs-barcode-scanner.js | UNKNOWN | Chưa xác định | — |
| assets/js/tgs-pos-lot-handler.js | UNKNOWN | Chưa xác định | — |
| assets/js/tgs-pos-qr-config.js | KEEP | Đường nạp tĩnh includes/class-tgs-pos-qr-config.php:506 | 2 · includes/class-tgs-pos-qr-config.php:503, includes/class-tgs-pos-qr-config.php:506 |
| assets/js/tgs-pos-qr-modal.js | KEEP | Đường nạp tĩnh includes/class-tgs-pos-qr-frontend.php:90 | 2 · includes/class-tgs-pos-qr-frontend.php:79, includes/class-tgs-pos-qr-frontend.php:90 |
| assets/js/tgs-pos-qr-overview.js | KEEP | Đường nạp tĩnh includes/class-tgs-pos-qr-config.php:527 | 2 · includes/class-tgs-pos-qr-config.php:524, includes/class-tgs-pos-qr-config.php:527 |
| assets/js/tgs-pos-realtime-inventory.js | KEEP | Đường nạp tĩnh bizgpt-pos.php:370 | 1 · bizgpt-pos.php:370 |
| assets/js/tgs-pos-search-cache.js | KEEP | Đường nạp tĩnh bizgpt-pos.php:361 | 1 · bizgpt-pos.php:361 |
| assets/js/tgs-retail-buyer.js | KEEP | Đường nạp tĩnh templates/front/partials/pos-layout-common.php:308 | 7 · assets/js/pos-order.js:2022, assets/js/pos-order.js:2049, assets/js/pos-receipt-template.js:344 |
| assets/pwa/pos-sw.js | KEEP | Thư viện nén hoặc service worker | 2 · includes/class-tgs-pos-pwa.php:23, includes/class-tgs-pos-pwa.php:51 |
| bizgpt-pos.php | KEEP | Đã nạp khi khởi động WordPress | 9 · includes/class-tgs-pos-pwa.php:35, tests/setup-lat-doc.php:68, tests/setup-localwp.php:20 |
| docs/view-framework/audit.mjs | KEEP | Công cụ, cấu hình hoặc kiểm thử | — |
| docs/view-framework/registry.mjs | KEEP | Công cụ, cấu hình hoặc kiểm thử | — |
| docs/view-framework/report.mjs | KEEP | Công cụ, cấu hình hoặc kiểm thử | — |
| docs/view-framework/trace.php | KEEP | Công cụ, cấu hình hoặc kiểm thử | — |
| functions/ajax/class-tgs-pos-ajax-adjustment-export.php | KEEP | Đã nạp khi khởi động WordPress | 2 · include/class-tmdpos-init.php:176, include/class-tmdpos-init.php:177 |
| functions/ajax/class-tgs-pos-ajax-bctk-sales.php | KEEP | Đã nạp khi khởi động WordPress | 2 · include/class-tmdpos-init.php:113, include/class-tmdpos-init.php:114 |
| functions/ajax/class-tgs-pos-ajax-cash-fund.php | KEEP | Đã nạp khi khởi động WordPress | 5 · include/class-tmdpos-init.php:192, include/class-tmdpos-init.php:193, includes/class-tgs-pos-quy-rest.php:123 |
| functions/ajax/class-tgs-pos-ajax-cash-transfer.php | KEEP | Đã nạp khi khởi động WordPress | 5 · include/class-tmdpos-init.php:184, include/class-tmdpos-init.php:185, includes/class-tgs-pos-quy-rest.php:192 |
| functions/ajax/class-tgs-pos-ajax-internal-transfer.php | KEEP | Đã nạp khi khởi động WordPress | 2 · include/class-tmdpos-init.php:236, include/class-tmdpos-init.php:237 |
| functions/ajax/class-tgs-pos-ajax-order.php | KEEP | Đã nạp khi khởi động WordPress | 4 · assets/js/pos-exchange-return.js:356, functions/class-tgs-pos-qr-manual-confirm.php:11, include/class-tmdpos-init.php:125 |
| functions/ajax/class-tgs-pos-ajax-po-request.php | KEEP | Đã nạp khi khởi động WordPress | 3 · include/class-tmdpos-init.php:173, include/class-tmdpos-init.php:174, tests/test-de-nghi-uu-tien-ton.php:13 |
| functions/ajax/class-tgs-pos-ajax-product.php | KEEP | Đã nạp khi khởi động WordPress | 4 · assets/js/pos-mobile-flow.js:502, functions/ajax/class-tgs-pos-ajax-order.php:1953, include/class-tmdpos-init.php:121 |
| functions/ajax/class-tgs-pos-ajax-receipt-method.php | KEEP | Đã nạp khi khởi động WordPress | 3 · include/class-tmdpos-init.php:204, include/class-tmdpos-init.php:205, tools/fix-nhan-httt-don.php:41 |
| functions/ajax/class-tgs-pos-ajax-return.php | KEEP | Đã nạp khi khởi động WordPress | 3 · assets/js/pos-return-modal.js:112, include/class-tmdpos-init.php:232, include/class-tmdpos-init.php:233 |
| functions/ajax/class-tgs-pos-ajax-sale-bill-zalo.php | KEEP | Đã nạp khi khởi động WordPress | 2 · include/class-tmdpos-init.php:146, include/class-tmdpos-init.php:147 |
| functions/ajax/class-tgs-pos-ajax-shelf-layout.php | KEEP | Đã nạp khi khởi động WordPress | 2 · include/class-tmdpos-init.php:213, include/class-tmdpos-init.php:214 |
| functions/ajax/class-tgs-pos-ajax-tax-lookup.php | KEEP | Đã nạp khi khởi động WordPress | 3 · assets/js/pos-tax-lookup.js:35, include/class-tmdpos-init.php:163, include/class-tmdpos-init.php:164 |
| functions/ajax/class-tgs-pos-vietinbank-check.php | KEEP | Đã nạp khi khởi động WordPress | 3 · include/class-tmdpos-init.php:133, include/class-tmdpos-init.php:134, includes/class-tgs-pos-qr-gateway.php:246 |
| functions/ajax/class-tgs-pos-vietinbank-transactions.php | KEEP | Đã nạp khi khởi động WordPress | 3 · include/class-tmdpos-init.php:140, include/class-tmdpos-init.php:141, tests/test-react-backoffice-rest.php:90 |
| functions/class-tgs-pos-bctk-sales-service.php | KEEP | Đã nạp khi khởi động WordPress | 3 · include/class-tmdpos-init.php:110, include/class-tmdpos-init.php:111, react/src/features/reports/salesFacts.ts:5 |
| functions/class-tgs-pos-cash-fund-service.php | KEEP | Đã nạp khi khởi động WordPress | 4 · include/class-tmdpos-init.php:189, include/class-tmdpos-init.php:190, includes/class-tgs-pos-quy-rest.php:122 |
| functions/class-tgs-pos-cash-transfer-service.php | KEEP | Đã nạp khi khởi động WordPress | 6 · functions/ajax/class-tgs-pos-ajax-cash-transfer.php:14, include/class-tmdpos-init.php:181, include/class-tmdpos-init.php:182 |
| functions/class-tgs-pos-cron-api.php | KEEP | Đã nạp khi khởi động WordPress | 2 · include/class-tmdpos-init.php:210, include/class-tmdpos-init.php:211 |
| functions/class-tgs-pos-data-migration.php | KEEP | Đã nạp khi khởi động WordPress | 1 · bizgpt-pos.php:65 |
| functions/class-tgs-pos-gift-tax-guard.php | KEEP | Đã nạp khi khởi động WordPress | 2 · include/class-tmdpos-init.php:218, include/class-tmdpos-init.php:219 |
| functions/class-tgs-pos-global-products.php | KEEP | Đã nạp khi khởi động WordPress | 13 · functions/ajax/class-tgs-pos-ajax-adjustment-export.php:8, functions/ajax/class-tgs-pos-ajax-order.php:17, functions/ajax/class-tgs-pos-ajax-po-request.php:8 |
| functions/class-tgs-pos-htsoft-data.php | KEEP | Đã nạp khi khởi động WordPress | 1 · bizgpt-pos.php:81 |
| functions/class-tgs-pos-htsoft-sale-code.php | KEEP | Đã nạp khi khởi động WordPress | 1 · bizgpt-pos.php:80 |
| functions/class-tgs-pos-index-helper.php | KEEP | Đã nạp khi khởi động WordPress | 1 · bizgpt-pos.php:261 |
| functions/class-tgs-pos-internal-transfer-service.php | KEEP | Đã nạp khi khởi động WordPress | 1 · bizgpt-pos.php:77 |
| functions/class-tgs-pos-jsonl-log.php | KEEP | Đã nạp khi khởi động WordPress | 2 · bizgpt-pos.php:69, bizgpt-pos.php:70 |
| functions/class-tgs-pos-material-policy.php | KEEP | Đã nạp khi khởi động WordPress | 1 · functions/class-tgs-pos-global-products.php:7 |
| functions/class-tgs-pos-money.php | KEEP | Đã nạp khi khởi động WordPress | 6 · bizgpt-pos.php:52, functions/ajax/class-tgs-pos-ajax-return.php:705, functions/class-tgs-pos-return-service.php:172 |
| functions/class-tgs-pos-order-handler.php | KEEP | Đã nạp khi khởi động WordPress | 2 · assets/js/pos-order.js:1163, functions/ajax/class-tgs-pos-ajax-order.php:24 |
| functions/class-tgs-pos-price-list.php | KEEP | Đã nạp khi khởi động WordPress | 4 · include/class-tmdpos-init.php:96, include/class-tmdpos-init.php:97, tests/test-d002-7-ten-bang-wp.php:4 |
| functions/class-tgs-pos-promo-split-service.php | KEEP | Đã nạp khi khởi động WordPress | 2 · include/class-tmdpos-init.php:224, include/class-tmdpos-init.php:225 |
| functions/class-tgs-pos-qr-manual-confirm.php | KEEP | Đã nạp khi khởi động WordPress | 2 · include/class-tmdpos-init.php:158, include/class-tmdpos-init.php:159 |
| functions/class-tgs-pos-return-payment.php | KEEP | Đã nạp khi khởi động WordPress | 2 · include/class-tmdpos-init.php:117, include/class-tmdpos-init.php:118 |
| functions/class-tgs-pos-return-service.php | KEEP | Đã nạp khi khởi động WordPress | 4 · functions/ajax/class-tgs-pos-ajax-order.php:1300, functions/ajax/class-tgs-pos-ajax-return.php:804, include/class-tmdpos-init.php:229 |
| functions/class-tgs-pos-stock-report-service.php | KEEP | Đã nạp khi khởi động WordPress | 2 · include/class-tmdpos-init.php:104, include/class-tmdpos-init.php:105 |
| functions/class-tgs-pos-transfer-so-config.php | KEEP | Đã nạp khi khởi động WordPress | 1 · bizgpt-pos.php:84 |
| functions/class-tgs-pos-unit-normalizer.php | KEEP | Đã nạp khi khởi động WordPress | 1 · bizgpt-pos.php:83 |
| include/class-tgs-pos-expiring-products.php | KEEP | Đã nạp khi khởi động WordPress | 2 · include/class-tmdpos-init.php:241, include/class-tmdpos-init.php:242 |
| include/class-tmdpos-init.php | KEEP | Đã nạp khi khởi động WordPress | 2 · bizgpt-pos.php:115, functions/ajax/class-tgs-pos-ajax-receipt-method.php:9 |
| includes/admin-views/qr-config-overview.php | KEEP | Đang phục vụ (in active service) · chủ chốt 22/12 · Đường nạp tĩnh includes/class-tgs-pos-qr-config.php:479 | 1 · includes/class-tgs-pos-qr-config.php:479 |
| includes/admin-views/qr-config-shop.php | KEEP | Đang phục vụ (in active service) · chủ chốt 22/12 · Đường nạp tĩnh includes/class-tgs-pos-qr-config.php:470 | 1 · includes/class-tgs-pos-qr-config.php:470 |
| includes/admin-views/network-pos-permissions.php | KEEP | Mới 22/12 (đợt 2, RULE-7-F2): trang quản trị mạng chỉ đọc, kiểm manage_network_options, 403 khi thiếu quyền · Đường nạp tĩnh includes/class-tgs-pos-site-permission.php:364 | 2 · includes/class-tgs-pos-site-permission.php:364, tests/test-network-pos-permissions.php |
| includes/admin-views/site-pos-permissions.php | KEEP | Đang phục vụ (in active service) · chủ chốt 22/12 · Đường nạp tĩnh includes/class-tgs-pos-site-permission.php:357 | 1 · includes/class-tgs-pos-site-permission.php:357 |
| includes/cache/bootstrap.php | KEEP | Đã nạp khi khởi động WordPress | 2 · bizgpt-pos.php:57, bizgpt-pos.php:59 |
| includes/cache/class-tgs-pos-cache.php | KEEP | Đã nạp khi khởi động WordPress | 1 · includes/cache/bootstrap.php:16 |
| includes/cache/readers/class-tgs-pos-htsoft-reader.php | KEEP | Đã nạp khi khởi động WordPress | 1 · includes/cache/bootstrap.php:20 |
| includes/cache/readers/class-tgs-pos-site-reader.php | KEEP | Đã nạp khi khởi động WordPress | 1 · includes/cache/bootstrap.php:19 |
| includes/class-tgs-pos-activity-hook.php | KEEP | Đã nạp khi khởi động WordPress | 1 · bizgpt-pos.php:243 |
| includes/class-tgs-pos-activity-logger.php | KEEP | Đã nạp khi khởi động WordPress | 1 · bizgpt-pos.php:237 |
| includes/class-tgs-pos-activity-stats.php | KEEP | Đã nạp khi khởi động WordPress | 2 · include/class-tmdpos-init.php:168, include/class-tmdpos-init.php:169 |
| includes/class-tgs-pos-ajax-bridge.php | KEEP | Đã nạp khi khởi động WordPress | 9 · bizgpt-pos.php:326, tests/test-de-nghi-rest.php:68, tests/test-einvoice-thao-tac-rest.php:31 |
| includes/class-tgs-pos-backoffice-rest.php | KEEP | Đã nạp khi khởi động WordPress | 2 · bizgpt-pos.php:322, tests/test-backoffice-rest.php:22 |
| includes/class-tgs-pos-catalog-table.php | KEEP | Đã nạp khi khởi động WordPress | 3 · bizgpt-pos.php:43, includes/class-tgs-pos-tsm-fallback.php:16, tests/test-catalog-table-wp.php:34 |
| includes/class-tgs-pos-customer-gateway.php | KEEP | Đã nạp khi khởi động WordPress | 2 · bizgpt-pos.php:320, includes/class-tgs-pos-order-mapper.php:188 |
| includes/class-tgs-pos-de-nghi-ketoan.php | KEEP | Đã nạp khi khởi động WordPress | 1 · bizgpt-pos.php:343 |
| includes/class-tgs-pos-de-nghi-rest.php | KEEP | Đã nạp khi khởi động WordPress | 2 · bizgpt-pos.php:341, tests/test-de-nghi-rest.php:69 |
| includes/class-tgs-pos-einvoice-gateway.php | KEEP | Đã nạp khi khởi động WordPress | 1 · bizgpt-pos.php:315 |
| includes/class-tgs-pos-einvoice-rest.php | KEEP | Đã nạp khi khởi động WordPress | 5 · bizgpt-pos.php:328, react/src/api/einvoice.ts:8, tests/test-einvoice-thao-tac-rest.php:32 |
| includes/class-tgs-pos-einvoice-thao-tac-rest.php | KEEP | Đã nạp khi khởi động WordPress | 3 · bizgpt-pos.php:330, tests/test-einvoice-thao-tac-rest.php:33, tests/test-viettel-dich-vu.php:165 |
| includes/class-tgs-pos-export-reason.php | KEEP | Đã nạp khi khởi động WordPress | 2 · bizgpt-pos.php:184, bizgpt-pos.php:185 |
| includes/class-tgs-pos-fallback.php | KEEP | Đã nạp khi khởi động WordPress | 3 · bizgpt-pos.php:318, includes/class-tgs-pos-ledger-mirror.php:44, includes/class-tgs-pos-order-mapper.php:7 |
| includes/class-tgs-pos-header-menu.php | KEEP | Đã nạp khi khởi động WordPress | 4 · bizgpt-pos.php:302, includes/class-tgs-pos-react-shell.php:371, templates/front/partials/pos-compact-menu.php:35 |
| includes/class-tgs-pos-ketoan-events.php | KEEP | Đã nạp khi khởi động WordPress | 2 · bizgpt-pos.php:345, tests/ms0-census-test.php:19 |
| includes/class-tgs-pos-ketoan-orders-rest.php | KEEP | Đã nạp khi khởi động WordPress | 2 · bizgpt-pos.php:324, tests/test-ketoan-orders-rest.php:22 |
| includes/class-tgs-pos-kho-chuyen-rest.php | KEEP | Đã nạp khi khởi động WordPress | 2 · bizgpt-pos.php:333, tests/test-kho-chuyen-rest.php:37 |
| includes/class-tgs-pos-kho-ton-xuat-rest.php | KEEP | Đã nạp khi khởi động WordPress | 2 · bizgpt-pos.php:337, tests/test-kho-ton-xuat-rest.php:33 |
| includes/class-tgs-pos-ledger-mirror.php | KEEP | Đã nạp khi khởi động WordPress | 2 · bizgpt-pos.php:309, tests/ms0-census-test.php:19 |
| includes/class-tgs-pos-mirror-tax-adjust.php | KEEP | Đã nạp khi khởi động WordPress | 1 · bizgpt-pos.php:310 |
| includes/class-tgs-pos-mobile-v2.php | KEEP | Đã nạp khi khởi động WordPress | 2 · bizgpt-pos.php:149, bizgpt-pos.php:151 |
| includes/class-tgs-pos-order-mapper.php | KEEP | Đã nạp khi khởi động WordPress | 1 · bizgpt-pos.php:317 |
| includes/class-tgs-pos-payment-method.php | KEEP | Đã nạp khi khởi động WordPress | 5 · assets/js/pos-receipt-template.js:138, bizgpt-pos.php:122, bizgpt-pos.php:124 |
| includes/class-tgs-pos-payment-transactions-gateway.php | KEEP | Đã nạp khi khởi động WordPress | 3 · bizgpt-pos.php:327, functions/ajax/class-tgs-pos-vietinbank-transactions.php:49, tests/test-react-backoffice-rest.php:33 |
| includes/class-tgs-pos-pc-ux-choice.php | KEEP | Đã nạp khi khởi động WordPress | 1 · bizgpt-pos.php:164 |
| includes/class-tgs-pos-permission.php | KEEP | Đã nạp khi khởi động WordPress | 1 · bizgpt-pos.php:191 |
| includes/class-tgs-pos-promo-migrate.php | KEEP | Đã nạp khi khởi động WordPress | 2 · bizgpt-pos.php:348, tests/test-promo-migrate.php:12 |
| includes/class-tgs-pos-pwa.php | KEEP | Đã nạp khi khởi động WordPress | 2 · bizgpt-pos.php:289, bizgpt-pos.php:291 |
| includes/class-tgs-pos-qr-config-gateway.php | KEEP | Đã nạp khi khởi động WordPress | 2 · bizgpt-pos.php:331, tests/test-react-backoffice-rest.php:35 |
| includes/class-tgs-pos-qr-config.php | KEEP | Đã nạp khi khởi động WordPress | 1 · bizgpt-pos.php:223 |
| includes/class-tgs-pos-qr-frontend.php | KEEP | Đã nạp khi khởi động WordPress | 1 · bizgpt-pos.php:229 |
| includes/class-tgs-pos-qr-gateway.php | KEEP | Đã nạp khi khởi động WordPress | 2 · bizgpt-pos.php:313, tests/test-qr-relay.php:18 |
| includes/class-tgs-pos-quy-rest.php | KEEP | Đã nạp khi khởi động WordPress | 2 · bizgpt-pos.php:335, tests/test-quy-rest.php:58 |
| includes/class-tgs-pos-react-shell.php | KEEP | Đã nạp khi khởi động WordPress | 6 · bizgpt-pos.php:303, react/e2e-wp/wp-shell.spec.ts:8, react/src/api/auth.test.ts:11 |
| includes/class-tgs-pos-realtime-inventory-ajax.php | KEEP | Đã nạp khi khởi động WordPress | 1 · bizgpt-pos.php:255 |
| includes/class-tgs-pos-realtime-inventory.php | KEEP | Đã nạp khi khởi động WordPress | 2 · bizgpt-pos.php:249, includes/class-tgs-pos-realtime-inventory-ajax.php:12 |
| includes/class-tgs-pos-recon-adjustment.php | KEEP | Đường nạp tĩnh includes/class-tgs-pos-recon-gate.php:731 | 1 · includes/class-tgs-pos-recon-gate.php:731 |
| includes/class-tgs-pos-recon-gate.php | KEEP | Đã nạp khi khởi động WordPress | 1 · bizgpt-pos.php:216 |
| includes/class-tgs-pos-return-permission.php | KEEP | Đã nạp khi khởi động WordPress | 4 · assets/js/pos-return-modal.js:330, functions/ajax/class-tgs-pos-ajax-return.php:304, include/class-tmdpos-init.php:154 |
| includes/class-tgs-pos-sale-code.php | KEEP | Đã nạp khi khởi động WordPress | 1 · bizgpt-pos.php:171 |
| includes/class-tgs-pos-sale-guard.php | KEEP | Đã nạp khi khởi động WordPress | 5 · functions/ajax/class-tgs-pos-ajax-order.php:264, include/class-tmdpos-init.php:150, include/class-tmdpos-init.php:151 |
| includes/class-tgs-pos-sale-source.php | KEEP | Đã nạp khi khởi động WordPress | 2 · bizgpt-pos.php:177, bizgpt-pos.php:178 |
| includes/class-tgs-pos-schema-guard.php | KEEP | Đã nạp khi khởi động WordPress | 1 · bizgpt-pos.php:209 |
| includes/class-tgs-pos-shop-theme-report.php | KEEP | add_action | 1 · bizgpt-pos.php:137 |
| includes/class-tgs-pos-shop-theme.php | KEEP | Đã nạp khi khởi động WordPress | 2 · bizgpt-pos.php:130, templates/front/partials/shop-theme/theme-meo-than-tai.php:8 |
| includes/class-tgs-pos-site-permission.php | KEEP | Đã nạp khi khởi động WordPress | 1 · bizgpt-pos.php:202 |
| includes/class-tgs-pos-site.php | KEEP | Đã nạp khi khởi động WordPress | 4 · bizgpt-pos.php:41, tests/ms0-census-test.php:4, tests/ms0-census-test.php:19 |
| includes/class-tgs-pos-thiet-lap-rest.php | KEEP | Đã nạp khi khởi động WordPress | 2 · bizgpt-pos.php:339, tests/test-thiet-lap-rest.php:32 |
| includes/class-tgs-pos-tsm-fallback.php | KEEP | Đã nạp khi khởi động WordPress | 1 · bizgpt-pos.php:45 |
| includes/class-tgs-pos-write-fence.php | KEEP | Đã nạp khi khởi động WordPress | 1 · bizgpt-pos.php:311 |
| includes/stock-max/class-tgs-pos-stock-max-ajax.php | KEEP | Đã nạp khi khởi động WordPress | 2 · include/class-tmdpos-init.php:258, include/class-tmdpos-init.php:259 |
| includes/stock-max/class-tgs-pos-stock-max-helper.php | KEEP | Đã nạp khi khởi động WordPress | 3 · include/class-tmdpos-init.php:246, include/class-tmdpos-init.php:247, tests/test-real-target-sites.php:19 |
| includes/stock-max/class-tgs-pos-stock-max-new-repository.php | KEEP | Đã nạp khi khởi động WordPress | 2 · include/class-tmdpos-init.php:252, include/class-tmdpos-init.php:253 |
| includes/stock-max/class-tgs-pos-stock-max-repository.php | KEEP | Đã nạp khi khởi động WordPress | 2 · include/class-tmdpos-init.php:249, include/class-tmdpos-init.php:250 |
| includes/stock-max/class-tgs-pos-stock-max-sell-speed.php | KEEP | Đã nạp khi khởi động WordPress | 2 · include/class-tmdpos-init.php:262, include/class-tmdpos-init.php:263 |
| includes/stock-max/class-tgs-pos-stock-max-xlsx-writer.php | KEEP | Đã nạp khi khởi động WordPress | 3 · include/class-tmdpos-init.php:255, include/class-tmdpos-init.php:256, react/src/features/thietLap/stockMaxExcel.ts:2 |
| includes/tgs-catalog-table-fallback.php | KEEP | Đường nạp tĩnh includes/class-tgs-pos-catalog-table.php:47 | 1 · includes/class-tgs-pos-catalog-table.php:47 |
| includes/tsm-fallback/class-tgs-item-variant.php | KEEP | Đường nạp tĩnh includes/class-tgs-pos-tsm-fallback.php:38 | 3 · includes/class-tgs-pos-tsm-fallback.php:13, includes/class-tgs-pos-tsm-fallback.php:38, tests/test-tat-tsm-wp.php:82 |
| index.php | KEEP | WordPress | 3 · includes/class-tgs-pos-activity-logger.php:137, includes/class-tgs-pos-activity-logger.php:138, includes/class-tgs-pos-react-shell.php:99 |
| pos-sw.js | KEEP | Thư viện nén hoặc service worker | 2 · includes/class-tgs-pos-pwa.php:23, includes/class-tgs-pos-pwa.php:51 |
| react/dist/assets/ActivityLogPage-BRGIK63T.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/AdjustmentExportPage-mla1a7tW.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/ApiCheckPage-KBdSGsiv.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/CashFundPage-DGfSKz2E.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/CategorySalesPage-CjK3wW8o.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/ChuyenKhoPage-Cd81jOjW.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/ColumnFilterInput-CXjDWghN.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/ConfirmDialog-Db8UHNyb.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/CskhLogPage-B5sXUsGk.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/CustomerLookupPage-BJjSpBHT.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/CustomersPage-BKiL2HKr.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/DailySalesPage-D6yND9sb.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/DocFormLayout-DLycRVuK.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/EditCustomerDialog-EKrOacNR.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/InternalTransferReportPage-CKYFeTJo.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/MaxRequestScreen-at2tLxOq.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/MoneyTransferCreatePage-C9O5Tr1m.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/MoneyTransferPage-DY7tlS7j.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/NumberCell-lu1lpe5e.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/OnlineOrdersPage-DrGt0eFy.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/OrderDetailDialog-D_-bgxSW.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/OrdersPage-Ce12BB3O.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/OverviewPage-Cr8RpdYb.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/PaymentTransactionsPage-mxd2CoZM.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/QrConfigPage-CE_j9cT-.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/ReturnAdjustmentDialog-BgU6Ma8C.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/ReturnsPage-Cr0FamWg.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/SaleScreen-Dai0-fRO.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/SalesCollectionPage-DXLYE-9d.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/SalesReportPage-BSR4ESUb.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/SalesSummaryPage-eJdeMw0R.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/SellingPoliciesPage-BUEej8HM.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/SettingsPage-CZrnihXz.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/ShelfLayoutPage-CehLq2cp.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/ShiftPage-DjZeT_n_.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/ShopThemePage-IBhDpDYE.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/StockCardPage-BvXDmiYd.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/StockLedgerPage-BIqYqsGL.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/StockMaxExistingPage-4Wby3FFs.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/StockMaxNewPage-DN1Zoux6.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/StockReportPage-xp9V-ORy.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/TaxStatusRoute-DXY2Gua0.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/TrainingPage-xHwTSZq3.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/TransferForm-BMzKQLtX.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/TransferLogPage-DmDdNCPy.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/TransferRequestFormPage-Dr6II47Q.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/actions-CpeEPDHX.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/alert-dialog-CymTsl_o.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/backoffice-Czr34ee4.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/backofficeWp-bPy81Frh.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/badge-QsIWZy4H.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/bars-30HBEnlZ.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/book-open-CRf_MyJ_.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/browser-DgFmgujP.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/businessDate-ChrvV5I7.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/button-Dl2cHYTd.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/card-CnvEoGaR.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/cartLogic-B2hPu7dP.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/check-D4Z-d2kr.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/checkbox-BSFM_A9v.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/checkout-C6HYxTsp.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/chevron-down-BzRa9oYR.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/chevron-right-B5MKqzzx.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/chevron-up-Ft7S9dv0.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/client-DFdMbiQB.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/columnFilter-C7ZGyIW9.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/customerGateway-snpp5H59.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/dialog-C7N9Hej5.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/dist-BColczj2.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/dist-CToC_zUT.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/dist-CmuKK4Eg.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/download-D4OJ0rH7.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/einvoice-u4z9iWmb.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/env-C9AZRNna.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/excel-DrD291LM.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/external-link-CsZueuK1.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/fakeUsage-JohuWCss.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/file-up-7iCxTr4x.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/giftTax-CUaOKSce.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/index-B9jY0Gct.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/input-C5ct32Qj.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/ketoanOrders-w1f7Egxd.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/khoChuyen-C61rDF0Z.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/khoChuyen-CqB8SHlP.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/khoChuyen-DPYwWcT4.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/khoRows-Dy1m2MPm.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/khoTonXuat-BIxHOt4s.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/label-Cf7UOfmU.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/list-DRGLoaZ1.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/loader-circle-CcnSPImB.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/lock-D2VyYKWq.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/maxRequests-XhJww1Sn.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/nav-DqwH5P62.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/pageTabs-Cpg7sZoa.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/parts-CuML05go.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/payMethod-B21AG7zF.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/pencil-B6siuscP.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/plus-CptZKCrK.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/policyRows-C1CabCfv.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/preload-helper-HclGiUj8.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/promoLimits-a6NK_9yd.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/refresh-cw-QP2XPtL8.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/refund-UuY3GsTb.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/reportLayout-B3tcin2T.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/returnErrors-B1oVvSEL.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/rolldown-runtime-QTnfLwEv.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/salesFacts-Cdqz4FeX.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/save-B0XSWkdr.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/scenarios-BuZbLPgT.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/search-CMSowiYR.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/send-FnSDiIYF.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/shopVoucher-DOfWRRey.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/states-BI-abb6s.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/stockCardTarget-DUDmNPpU.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/store-tl8hKXg2.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/text-D3VAwpRZ.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/textarea-DAbB6Val.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/thietLap-D9oNFZ8Z.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/time-Dn2Nspis.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/trash-2-DpBpIN_v.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/useCatalog-DILIGu9-.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/useDebounced-CK7nkfcI.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/useReportCtx-C83qlAH9.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/useSellNext-Bj_cIujI.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/useSubmitGuard--wxGyAkU.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/version-Da9u0LSQ.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/wpBackoffice-C1xe6mMW.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/wpPages-oFgdZAPP.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/wpQuy-CNBZ8-NF.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/wpRest-CSrgaYNQ.js | GENERATED | Vite hoặc MSW | — |
| react/dist/assets/xlsx-C8WN43MN.js | GENERATED | Vite hoặc MSW | — |
| react/dist/mockServiceWorker.js | GENERATED | Vite hoặc MSW | 5 · includes/class-tgs-pos-react-shell.php:497, react/e2e-wp/wp-shell.spec.ts:46, react/eslint.config.js:23 |
| react/eslint.config.js | KEEP | Công cụ, cấu hình hoặc kiểm thử | — |
| react/public/mockServiceWorker.js | GENERATED | Vite hoặc MSW | 5 · includes/class-tgs-pos-react-shell.php:497, react/e2e-wp/wp-shell.spec.ts:46, react/eslint.config.js:23 |
| react/scripts/calc-stock.js | KEEP | Công cụ, cấu hình hoặc kiểm thử | — |
| react/scripts/check-architecture.mjs | KEEP | Công cụ, cấu hình hoặc kiểm thử | — |
| react/scripts/check-error.js | KEEP | Công cụ, cấu hình hoặc kiểm thử | — |
| react/scripts/debug-csv.js | KEEP | Công cụ, cấu hình hoặc kiểm thử | — |
| react/scripts/debug-ledger.js | KEEP | Công cụ, cấu hình hoặc kiểm thử | — |
| react/scripts/debug-promotions.js | KEEP | Công cụ, cấu hình hoặc kiểm thử | — |
| react/scripts/debug-sql.js | KEEP | Công cụ, cấu hình hoặc kiểm thử | — |
| react/scripts/doi-chieu-diem/gen-cases.mjs | KEEP | Công cụ, cấu hình hoặc kiểm thử | 3 · react/packages/pos-core/src/tax.legacy.test.ts:7, react/scripts/doi-chieu-diem/run-php.php:4, react/scripts/doi-chieu-khuyen-mai/run-php.php:4 |
| react/scripts/doi-chieu-diem/run-php.php | KEEP | Công cụ, cấu hình hoặc kiểm thử | 1 · react/packages/pos-core/src/tax.legacy.test.ts:8 |
| react/scripts/doi-chieu-don-vi/gen-legacy.mjs | KEEP | Công cụ, cấu hình hoặc kiểm thử | — |
| react/scripts/doi-chieu-don-vi/sale-window.php | KEEP | Công cụ, cấu hình hoặc kiểm thử | — |
| react/scripts/doi-chieu-kho-qua/run-legacy.mjs | KEEP | Công cụ, cấu hình hoặc kiểm thử | 1 · react/packages/pos-core/src/promo/apply.legacy.test.ts:8 |
| react/scripts/doi-chieu-khuyen-mai/gen-cases.mjs | KEEP | Công cụ, cấu hình hoặc kiểm thử | 3 · react/packages/pos-core/src/tax.legacy.test.ts:7, react/scripts/doi-chieu-diem/run-php.php:4, react/scripts/doi-chieu-khuyen-mai/run-php.php:4 |
| react/scripts/doi-chieu-khuyen-mai/run-php.php | KEEP | Công cụ, cấu hình hoặc kiểm thử | 1 · react/packages/pos-core/src/tax.legacy.test.ts:8 |
| react/scripts/export-fixtures.mjs | KEEP | Công cụ, cấu hình hoặc kiểm thử | — |
| react/scripts/extract-wp-products.mjs | KEEP | Công cụ, cấu hình hoặc kiểm thử | — |
| react/scripts/parse-all-products.js | KEEP | Công cụ, cấu hình hoặc kiểm thử | — |
| react/scripts/parse-csv.js | KEEP | Công cụ, cấu hình hoặc kiểm thử | — |
| react/scripts/parse-products-sql.js | KEEP | Công cụ, cấu hình hoặc kiểm thử | — |
| react/scripts/spike-thue/gen-cases.mjs | KEEP | Công cụ, cấu hình hoặc kiểm thử | 3 · react/packages/pos-core/src/tax.legacy.test.ts:7, react/scripts/doi-chieu-diem/run-php.php:4, react/scripts/doi-chieu-khuyen-mai/run-php.php:4 |
| react/scripts/spike-thue/run-php.php | KEEP | Công cụ, cấu hình hoặc kiểm thử | 1 · react/packages/pos-core/src/tax.legacy.test.ts:8 |
| templates/front/partials/dat-ti-le-man.php | REMOVE | Đã gỡ 22/12: Theo dõi sản phẩm sang React (route expiring-products), hết loader | trước khi gỡ: 1 · templates/front/partials/pos-layout-common.php:48 |
| templates/front/partials/mobile-v2/css.php | REMOVE | Obsolete PHP touch checkout renderer | Sole renderer caller removed in 8c358923, React shell retained. |
| templates/front/partials/mobile-v2/hop-hoi-kiem-hom-qua.php | REMOVE | Obsolete PHP touch checkout renderer | Sole renderer caller removed in 8c358923, React shell retained. |
| templates/front/partials/mobile-v2/man-ban-hang-pc.php | REMOVE | Obsolete PHP touch checkout renderer | Sole renderer caller removed in 8c358923, React shell retained. |
| templates/front/partials/mobile-v2/man-ban-hang.php | REMOVE | Obsolete PHP touch checkout renderer | Sole renderer caller removed in 8c358923, React shell retained. |
| templates/front/partials/mobile-v2/man-chon-khach.php | REMOVE | Obsolete PHP touch checkout renderer | Sole renderer caller removed in 8c358923, React shell retained. |
| templates/front/partials/mobile-v2/man-chon-san-pham.php | REMOVE | Obsolete PHP touch checkout renderer | Sole renderer caller removed in 8c358923, React shell retained. |
| templates/front/partials/mobile-v2/man-gio-hang.php | REMOVE | Obsolete PHP touch checkout renderer | Sole renderer caller removed in 8c358923, React shell retained. |
| templates/front/partials/mobile-v2/man-huong-dan-kiem-hang.php | REMOVE | Obsolete PHP touch checkout renderer | Sole renderer caller removed in 8c358923, React shell retained. |
| templates/front/partials/mobile-v2/man-khuyen-mai.php | REMOVE | Obsolete PHP touch checkout renderer | Sole renderer caller removed in 8c358923, React shell retained. |
| templates/front/partials/mobile-v2/man-kiem-hang-css.php | REMOVE | Obsolete PHP touch checkout renderer | Sole renderer caller removed in 8c358923, React shell retained. |
| templates/front/partials/mobile-v2/man-kiem-hang.php | REMOVE | Obsolete PHP touch checkout renderer | Sole renderer caller removed in 8c358923, React shell retained. |
| templates/front/partials/mobile-v2/man-menu-tac-vu.php | REMOVE | Obsolete PHP touch checkout renderer | Sole renderer caller removed in 8c358923, React shell retained. |
| templates/front/partials/mobile-v2/man-thanh-toan.php | REMOVE | Obsolete PHP touch checkout renderer | Sole renderer caller removed in 8c358923, React shell retained. |
| templates/front/partials/mobile-v2/man-tong-quan.php | REMOVE | Obsolete PHP touch checkout renderer | Sole renderer caller removed in 8c358923, React shell retained. |
| templates/front/partials/mobile-v2/modal-chia-thanh-toan.php | REMOVE | Obsolete PHP touch checkout renderer | Sole renderer caller removed in 8c358923, React shell retained. |
| templates/front/partials/mobile-v2/modal-khach-hang.php | REMOVE | Obsolete PHP touch checkout renderer | Sole renderer caller removed in 8c358923, React shell retained. |
| templates/front/partials/mobile-v2/thanh-phan/dai-tien.php | REMOVE | Obsolete PHP touch checkout renderer | Sole renderer caller removed in 8c358923, React shell retained. |
| templates/front/partials/mobile-v2/thanh-phan/dong-gio.php | REMOVE | Obsolete PHP touch checkout renderer | Sole renderer caller removed in 8c358923, React shell retained. |
| templates/front/partials/mobile-v2/theme-meo-than-tai.php | REMOVE | Obsolete PHP touch checkout renderer | Sole renderer caller removed in 8c358923, React shell retained. |
| templates/front/partials/mobile-v2/vo-man.php | REMOVE | Obsolete PHP touch checkout renderer | Sole renderer caller removed in 8c358923, React shell retained. |
| templates/front/partials/pos-change-password-modal.php | REMOVE | Đã gỡ 22/12: Theo dõi sản phẩm sang React (route expiring-products), hết loader | trước khi gỡ: 1 · templates/front/partials/pos-layout-common.php:330 |
| templates/front/partials/pos-compact-account.php | MIGRATE | Ứng viên giao diện | 6 · assets/js/pos-shift-close.js:5, includes/class-tgs-pos-react-shell.php:391, react/src/features/sale/header/MenuIcon.tsx:23 |
| templates/front/partials/pos-compact-menu.php | MIGRATE | Ứng viên giao diện | 10 · includes/class-tgs-pos-header-menu.php:7, includes/class-tgs-pos-header-menu.php:121, includes/class-tgs-pos-react-shell.php:360 |
| templates/front/partials/pos-layout-common.php | GỠ (ngoài mẫu số) | Trước là KEEP; gỡ 22/12 cùng pos-expiring.php (template cuối dùng nó) | trước khi gỡ: 1 · templates/front/pos-expiring.php:17 |
| templates/front/partials/pos-qr-modal.php | MIGRATE | Ứng viên giao diện | 2 · includes/class-tgs-pos-qr-frontend.php:138, react/src/features/qrConfig/QrConfigPage.tsx:19 |
| templates/front/partials/pos-sidebar.php | KEEP | add_filter | 7 · includes/class-tgs-pos-header-menu.php:6, includes/class-tgs-pos-header-menu.php:32, includes/class-tgs-pos-react-shell.php:369 |
| templates/front/partials/pos-theme-accent.php | MIGRATE | Ứng viên giao diện | 2 · includes/class-tgs-pos-react-shell.php:368, templates/front/partials/pos-layout-common.php:5 |
| templates/front/partials/pos-ui-components.php | REMOVE | Đã gỡ 22/12: Theo dõi sản phẩm sang React (route expiring-products), hết loader | trước khi gỡ: 1 · templates/front/partials/pos-layout-common.php:6 |
| templates/front/partials/shop-theme/dip-le-chung.php | KEEP | Đang phục vụ (in active service) · chủ chốt 22/12 · Ứng viên giao diện | 8 · includes/class-tgs-pos-shop-theme.php:286, templates/front/partials/shop-theme/hieu-ung-dip-le.php:6, templates/front/partials/shop-theme/theme-noel.php:7 |
| templates/front/partials/shop-theme/do-kho-man.php | KEEP | Đang phục vụ (in active service) · chủ chốt 22/12 · Ứng viên giao diện | 2 · includes/class-tgs-pos-shop-theme.php:396, includes/class-tgs-pos-shop-theme.php:626 |
| templates/front/partials/shop-theme/hieu-ung-dip-le.php | KEEP | Đang phục vụ (in active service) · chủ chốt 22/12 · Ứng viên giao diện | 7 · react/src/features/sale/DipLeHieuUng.tsx:5, react/src/features/sale/hieuUng.ts:3, templates/front/partials/shop-theme/dip-le-chung.php:39 |
| templates/front/partials/shop-theme/theme-co-dien.php | KEEP | Đang phục vụ (in active service) · chủ chốt 22/12 · Ứng viên giao diện | 1 · includes/class-tgs-pos-shop-theme.php:348 |
| templates/front/partials/shop-theme/theme-dien-thoai.php | KEEP | Đang phục vụ (in active service) · chủ chốt 22/12 · Ứng viên giao diện | 4 · includes/class-tgs-pos-mobile-v2.php:7, includes/class-tgs-pos-shop-theme.php:246, templates/front/partials/shop-theme/theme-may-tinh-bang.php:16 |
| templates/front/partials/shop-theme/theme-may-tinh-bang.php | KEEP | Đang phục vụ (in active service) · chủ chốt 22/12 · Ứng viên giao diện | 2 · includes/class-tgs-pos-shop-theme.php:62, includes/class-tgs-pos-shop-theme.php:236 |
| templates/front/partials/shop-theme/theme-meo-than-tai.php | KEEP | Đang phục vụ (in active service) · chủ chốt 22/12 · Ứng viên giao diện | 1 · includes/class-tgs-pos-shop-theme.php:183 |
| templates/front/partials/shop-theme/theme-noel.php | KEEP | Đang phục vụ (in active service) · chủ chốt 22/12 · Ứng viên giao diện | 2 · includes/class-tgs-pos-shop-theme.php:311, tests/test-hieu-ung-dip-le.php:22 |
| templates/front/partials/shop-theme/theme-quoc-khanh.php | KEEP | Đang phục vụ (in active service) · chủ chốt 22/12 · Ứng viên giao diện | 3 · includes/class-tgs-pos-shop-theme.php:154, templates/front/partials/mobile-v2/css.php:5167, templates/front/partials/splash/splash-config.php:125 |
| templates/front/partials/shop-theme/theme-tet.php | KEEP | Đang phục vụ (in active service) · chủ chốt 22/12 · Ứng viên giao diện | 2 · includes/class-tgs-pos-shop-theme.php:329, tests/test-hieu-ung-dip-le.php:24 |
| templates/front/partials/shop-theme/theme-trung-thu.php | KEEP | Đang phục vụ (in active service) · chủ chốt 22/12 · Ứng viên giao diện | 6 · includes/class-tgs-pos-shop-theme.php:18, includes/class-tgs-pos-shop-theme.php:118, templates/front/partials/shop-theme/theme-meo-than-tai.php:10 |
| templates/front/partials/shop-theme/theme-van-hoa.php | KEEP | Đang phục vụ (in active service) · chủ chốt 22/12 · Ứng viên giao diện | 2 · includes/class-tgs-pos-shop-theme.php:293, tests/test-hieu-ung-dip-le.php:23 |
| templates/front/partials/shop-theme/theme-xanh-la.php | KEEP | Đang phục vụ (in active service) · chủ chốt 22/12 · Ứng viên giao diện | 1 · includes/class-tgs-pos-shop-theme.php:256 |
| templates/front/partials/splash/splash-config.php | REMOVE | Orphaned legacy checkout splash | Sole loader pos-layout-tailwind.php removed in 8c358923; independent shop themes retained |
| templates/front/partials/splash/theme-quoc-khanh.php | REMOVE | Orphaned legacy checkout splash | Sole loader pos-layout-tailwind.php removed in 8c358923; independent shop themes retained |
| templates/front/partials/splash/theme-trung-thu.php | REMOVE | Orphaned legacy checkout splash | Sole loader pos-layout-tailwind.php removed in 8c358923; independent shop themes retained |
| templates/front/pos-expiring.php | REMOVE | Đã gỡ 22/12: Theo dõi sản phẩm sang React (route expiring-products), hết loader | trước khi gỡ: 2 · include/class-tmdpos-init.php:1247, tests/test-mac-dinh-react.php:56 |
| templates/front/pos-recon-gate.php | MIGRATE | Ứng viên giao diện | 1 · includes/class-tgs-pos-recon-gate.php:623 |
| tests/ms0-census-test.php | KEEP | Công cụ, cấu hình hoặc kiểm thử | 2 · bizgpt-pos.php:40, includes/class-tgs-pos-site.php:7 |
| tests/pos-site-test.php | KEEP | Công cụ, cấu hình hoặc kiểm thử | — |
| tests/setup-lat-doc.php | KEEP | Công cụ, cấu hình hoặc kiểm thử | — |
| tests/setup-localwp.php | KEEP | Công cụ, cấu hình hoặc kiểm thử | 1 · tests/test-fallback-mapper.php:7 |
| tests/test-backoffice-rest.php | KEEP | Công cụ, cấu hình hoặc kiểm thử | — |
| tests/test-bridge-moi.php | KEEP | Công cụ, cấu hình hoặc kiểm thử | — |
| tests/test-cache-gia-theo-blog-wp.php | KEEP | Công cụ, cấu hình hoặc kiểm thử | — |
| tests/test-catalog-table-wp.php | KEEP | Công cụ, cấu hình hoặc kiểm thử | — |
| tests/test-d002-7-ten-bang-wp.php | KEEP | Công cụ, cấu hình hoặc kiểm thử | — |
| tests/test-de-nghi-rest.php | KEEP | Công cụ, cấu hình hoặc kiểm thử | — |
| tests/test-de-nghi-uu-tien-ton.php | KEEP | Công cụ, cấu hình hoặc kiểm thử | — |
| tests/test-einvoice-thao-tac-rest.php | KEEP | Công cụ, cấu hình hoặc kiểm thử | — |
| tests/test-fallback-mapper.php | KEEP | Công cụ, cấu hình hoặc kiểm thử | — |
| tests/test-hang-rao-co-dong.php | KEEP | Công cụ, cấu hình hoặc kiểm thử | — |
| tests/test-header-menu.php | KEEP | Công cụ, cấu hình hoặc kiểm thử | — |
| tests/test-hieu-ung-dip-le.php | KEEP | Công cụ, cấu hình hoặc kiểm thử | — |
| tests/test-ketoan-orders-rest.php | KEEP | Công cụ, cấu hình hoặc kiểm thử | — |
| tests/test-kho-chuyen-rest.php | KEEP | Công cụ, cấu hình hoặc kiểm thử | — |
| tests/test-kho-qua-ticket.php | KEEP | Công cụ, cấu hình hoặc kiểm thử | — |
| tests/test-kho-ton-xuat-rest.php | KEEP | Công cụ, cấu hình hoặc kiểm thử | — |
| tests/test-khop-item-id.php | KEEP | Công cụ, cấu hình hoặc kiểm thử | — |
| tests/test-ledger-mirror.php | KEEP | Công cụ, cấu hình hoặc kiểm thử | — |
| tests/test-mac-dinh-react.php | KEEP | Công cụ, cấu hình hoặc kiểm thử | — |
| tests/test-max-mh17-ticket.php | KEEP | Công cụ, cấu hình hoặc kiểm thử | — |
| tests/test-mirror-giu-dong.php | KEEP | Công cụ, cấu hình hoặc kiểm thử | — |
| tests/test-mirror-loi-giua-chung.php | KEEP | Công cụ, cấu hình hoặc kiểm thử | — |
| tests/test-mirror-tax-adjust.php | KEEP | Công cụ, cấu hình hoặc kiểm thử | — |
| tests/test-price-rules.php | KEEP | Công cụ, cấu hình hoặc kiểm thử | — |
| tests/test-promo-migrate.php | KEEP | Công cụ, cấu hình hoặc kiểm thử | 1 · includes/class-tgs-pos-promo-migrate.php:13 |
| tests/test-qr-gateway.php | KEEP | Công cụ, cấu hình hoặc kiểm thử | — |
| tests/test-qr-relay.php | KEEP | Công cụ, cấu hình hoặc kiểm thử | — |
| tests/test-quy-rest.php | KEEP | Công cụ, cấu hình hoặc kiểm thử | — |
| tests/test-react-backoffice-rest.php | KEEP | Công cụ, cấu hình hoặc kiểm thử | — |
| tests/test-real-target-sites.php | KEEP | Công cụ, cấu hình hoặc kiểm thử | — |
| tests/test-sale-code-bt.php | KEEP | Công cụ, cấu hình hoặc kiểm thử | — |
| tests/test-tat-tsm-wp.php | KEEP | Công cụ, cấu hình hoặc kiểm thử | — |
| tests/test-thiet-lap-rest.php | KEEP | Công cụ, cấu hình hoặc kiểm thử | — |
| tests/test-viettel-dich-vu.php | KEEP | Công cụ, cấu hình hoặc kiểm thử | 2 · tests/test-einvoice-thao-tac-rest.php:39, tests/test-react-backoffice-rest.php:117 |
| tools/audit-doc.js | KEEP | Công cụ, cấu hình hoặc kiểm thử | — |
| tools/check-inline-js.js | KEEP | Công cụ, cấu hình hoặc kiểm thử | — |
| tools/doi-ma-phieu-ban.php | KEEP | Công cụ, cấu hình hoặc kiểm thử | — |
| tools/fix-nhan-httt-don.php | KEEP | Công cụ, cấu hình hoặc kiểm thử | 1 · functions/ajax/class-tgs-pos-ajax-receipt-method.php:285 |
| tools/kiem-tra-ma-phieu.php | KEEP | Công cụ, cấu hình hoặc kiểm thử | — |
| tools/lap-so-khuyet.php | KEEP | Công cụ, cấu hình hoặc kiểm thử | 1 · includes/class-tgs-pos-sale-code.php:632 |
| uninstall.php | KEEP | WordPress | — |

## Retired report assets · 2026-12-21

The sales collection, category sales, and daily sales PHP templates were removed in 8c358923. At 996e697d the only tracked consumers of their three dedicated JavaScript files and the shared category/daily CSS file were report-specific WordPress enqueue registrations. The retirement removes those four files and the registrations together. Existing WordPress page templates and the React redirect map still resolve old bookmarks, including embedded links and date parameters.

Verification covers PHP route parity and retired asset absence (32 cases), report component and route tests (14 cases), and Playwright (five cases) for date filters, requests, sorting, totals, and Excel output. The four UNKNOWN assets in LEGACY-TRACE.md need separate evidence. Roll back the registrations and files together if release verification finds a consumer.

## Removed PHP touch checkout renderer

Git history identifies the old POS PHP layout as the sole caller of TGS_POS_Mobile_V2::render. That layout was removed by 8c358923. All remaining screen calls are inside the retired 20-template subtree. The local sibling plugin and theme PHP search found no calls to the render or screen methods. The remaining mobile class still registers themes, serves the PC touch preference toggle, and provides device detection for existing consumers. The React entry point and assets remain in place. Roll back the template subtree and renderer together if a downstream consumer is found.

## Retired PHP checkout JavaScript

Nineteen checkout scripts were removed. The former PHP checkout was their only tracked script loader. Surviving references in backend code, template comments, and local sibling-plugin diagnostic scripts document old behavior. React feature and API code, shared assets still loaded by the PHP shell, and executable legacy-fixture files were kept. The four UNKNOWN paths still need external consumer and device evidence.

## Retired warehouse assets

The removed assets served PHP stock report, stock max and internal-transfer views replaced by React. The remaining React routes and WordPress handlers are preserved. The PHP script loader tracks the shared stock-max resources and the route test verifies internal-transfer links.

## Retired backoffice assets

Removed seven scripts and the VietinBank transaction stylesheet after tracing historical PHP loaders. The React ledger, payment and backoffice screens and existing WordPress handlers remain. The loader tests retain coverage for shared resources.

### Legacy checkout splash

The old checkout layout was the only runtime caller of the splash configuration and renderer before 8c358923. The three templates are removed as a unit. The active shop themes under the separate shop-theme directory and React entry point remain in service. Roll back all three templates together if an external consumer is identified.

### Retired checkout fixture assets

Eight checkout scripts have no remaining runtime loader after b1147284. The POS differential fixture generators read cart, cart verification and promotion sources at 09305fb6 from Git history. Fetch the historical commit before generating fixtures in a shallow clone. No active PHP subpage or theme dependencies are removed in this batch.

## Chủ chốt 22/12 · phân loại lại và phạm vi legacy

- 13 tệp templates/front/partials/shop-theme/* (yêu cầu ghi 15; git ls-files chỉ có 13; giao diện cửa hàng theo mùa, hiệu ứng dịp lễ) và 3 trang quản trị includes/admin-views/qr-config-overview.php, qr-config-shop.php, site-pos-permissions.php chuyển MIGRATE → KEEP với lý do "in active service": còn loader tĩnh trong includes/class-tgs-pos-shop-theme.php, class-tgs-pos-qr-config.php, class-tgs-pos-site-permission.php và màn React DipLeHieuUng đọc cùng dữ liệu. Không xoá tệp nào.
- 16 tệp ra khỏi mẫu số. Mẫu số legacy tính cả UNKNOWN: 64 REMOVE + 23 MIGRATE + 4 UNKNOWN = 91. Đã bỏ 64/91, còn 27.
- 14 JS MIGRATE trong assets/js (pos-auto-reload … pos-ui-system) được chủ đồng ý gỡ khi đã chứng minh hết loader; việc gỡ làm ở lượt riêng, chưa thực hiện trong lần gộp main → dev này.
- 4 JS UNKNOWN (ajax.js, gift-product-functions.js, tgs-barcode-scanner.js, tgs-pos-lot-handler.js) giữ nguyên tới khi có bằng chứng HAR/thiết bị (LEGACY-TRACE.md).
- Tệp đường bán (LUAT-TOI-THUONG I-0) không refactor; mọi thay đổi framework đi qua PR vào dev.

## Lô 14 JS MIGRATE · 22/12 · gỡ 2, giữ 12

Chủ đồng ý gỡ 14 JS "hết loader" nhưng chỉ khi chứng minh từng tệp. Kết quả rà (nguồn phát hành, nạp động, plugin anh em và theme trong wp-content, bản phát hành) cho thấy tiền đề "hết loader" chỉ đúng với 2 tệp:

- Gỡ assets/js/pos-order-recon.js (loader cuối: templates/front/pos-orders.php, xoá ở 8c358923) và assets/js/pos-shift-close.js (loader cuối: templates/front/pos-layout-tailwind.php, xoá ở 8c358923; partial pos-compact-account.php còn nút gọi window.TGSShiftClose có kiểm tồn tại nhưng partial không được include ở đâu; React mở route shift).
- Giữ 12 tệp vì còn loader sống: trang "Pos Expiring" (tạo khi kích hoạt plugin, không có trong LEGACY_ROUTES, test-mac-dinh-react chốt "trang phụ chưa có màn React giữ nguyên") render templates/front/pos-expiring.php → partials/pos-layout-common.php nạp pos-ui-system, pos-pagination, pos-order-detail-modal, pos-return-modal, pos-table-excel-tools, pos-column-resizer, pos-smart-grid, pos-tab-sync, pos-mobile-subpage, pos-return-tax-preview; layout gọi wp_head() nên Tmdpos_Init::front_style_script enqueue thêm pos-font-scale và pos-auto-reload (slug pos-expiring nằm trong danh sách trang POS).
- 3 CSS dùng chung (pos-ui-system.css, pos-column-resizer.css, pos-mobile-subpage.css) vẫn do pos-layout-common nạp nên giữ. Không có CSS riêng nào của 2 tệp đã gỡ (CSS của chúng nằm inline).
- 4 UNKNOWN (ajax.js, gift-product-functions.js, tgs-barcode-scanner.js, tgs-pos-lot-handler.js) giữ nguyên.

Đếm mới: mẫu số 91 = 66 REMOVE + 21 MIGRATE + 4 UNKNOWN; đã bỏ 66/91, còn 25.

Kiểm: test-legacy-route-parity 56/56 (quét nguồn phát hành không còn tên 2 tệp, chốt 12 tệp + 3 CSS còn loader), test-legacy-script-loader 6/6 trên WP tạm (thêm 2 tệp vào danh sách retired, thêm kịch bản pos-expiring), e2e:wp 3/3 (route shift và orders không tải tệp nào trong lô 14). ZIP phát hành không còn 2 tệp, còn đủ 12 tệp và 4 UNKNOWN. Rollback: khôi phục 2 tệp từ 733c68b3 (git checkout 733c68b3 -- assets/js/pos-order-recon.js assets/js/pos-shift-close.js); không có loader nào cần khôi phục cùng.

Muốn gỡ 12 tệp còn lại cần làm màn React cho "Theo dõi sản phẩm" (TGS_POS_Expiring_Products, wp_ajax tgs_pos_get_expiring_products), thêm pos-expiring.php vào LEGACY_ROUTES, rồi gỡ cả cụm pos-expiring.php + pos-layout-common.php + 3 partial + 12 JS + 3 CSS trong một PR. Chi tiết ở VALIDATION.md (mục "Bằng chứng nhánh · Lô JS legacy và PH-3"). Chủ duyệt làm màn này ngày 22/12 (đợt 2). Kiểm lại trên bản tích hợp b830d719: test-legacy-route-parity 56/56, test-legacy-script-loader 6/6 trên WP tạm, RULE-8 hết 2 mục baseline của 2 tệp đã gỡ.

## Đợt 2 sửa nhỏ · 22/12 · nhánh feat/pos-sua-nho-dot2

- includes/admin-views/network-pos-permissions.php: view chưa từng có trong lịch sử git (menu hỏng từ 05f59b20, không phải "xoá ở 8c358923" như ghi trước). Làm mới bản chỉ đọc: mỗi site tên, tên miền, BẬT/TẮT, số người được cấp, liên kết "Quản lý" sang trang phân quyền của site. Menu và trang đổi sang manage_network_options.
- include/class-tmdpos-init.php: 20 nhánh if + vòng 14 báo cáo trong bộ lọc page_template thay bằng bảng `tmdpos_legacy_pages()` (35 mục, giữ thứ tự cũ). Trang cũ khớp bảng không còn trả đường dẫn template đã xoá; bộ lọc gọi `TGS_POS_React_Shell::mark_retired_page()` để `redirect_legacy_page` (template_include:99) chuyển về /pos/<route>/ như trước. Riêng pos-expiring.php vẫn trả template thật (màn chưa có React).
- includes/class-tgs-pos-activity-hook.php: gỡ 9 hook log mồ côi (save/update return, transfer, po_request, internal_transfer, stock_max_export).
- uploads/tgs-pos-logout.log (nhật ký công khai) bị xoá một lần mỗi site ở admin_init; log đăng xuất ghi qua TGS_POS_Jsonl_Log.
- react/dist: bản hybrid không còn chunk ApiCheckPage (route dev/api chỉ có ở chế độ mock). Các dòng react/dist/assets/* ở bảng trên là ảnh chụp lúc lập bảng (1f5a077e), tên băm đổi sau mỗi lần build.
- Gói phát hành: build-release.ps1 bỏ cả docs/ (trước chỉ bỏ docs/view-framework); runtime không đọc docs/.

## Theo dõi sản phẩm (pos-expiring) · đặc tả hành vi trước khi chuyển · 22/12

Đọc toàn bộ templates/front/pos-expiring.php (1.237 dòng, JS inline), include/class-tgs-pos-expiring-products.php, partials/pos-layout-common.php, pos-ui-components.php và các JS bảng chung mà layout nạp. Chạy thật trang cũ: render template bằng PHP CLI với hàm WP giả (docs/view-framework/evidence/pos-expiring/render.php), mở bằng Edge qua Playwright với JS cũ thật, AJAX trả tệp mẫu react/src/mocks/fixtures/expiring-products.json (capture.mjs). Kết quả lưu ở evidence/pos-expiring/legacy-capture.json và chép sang react/src/mocks/fixtures/expiring-products.legacy.json làm chuẩn so cho Vitest. Ảnh 1366 / 768 / 390 và tệp Excel của trang cũ để ngoài Git.

Nguồn dữ liệu và quyền

- Trang tạo khi kích hoạt plugin: tiêu đề "Pos Expiring", slug pos-expiring. Tmdpos_Init::tmdpos_screen_template chọn template theo tiêu đề. Chưa đăng nhập thì chuyển sang trang đăng nhập. Không có trong menu đầu máy bán React (TGS_POS_Header_Menu bỏ khoá expiring). pos-sidebar.php ghi nhãn "Tồn kho".
- Một lời gọi AJAX POST admin-ajax.php: action=tgs_pos_get_expiring_products, days=0, hsd_filter=all|has_hsd, nonce=tgs_pos_nonce. Handler chỉ kiểm nonce (không kiểm quyền POS; gates baseline ajax-no-capability). days luôn 0 nên không giới hạn ngày.
- Trả { days_filter, hsd_filter, summary{total_products, tracking_products, non_tracking_products, total_entries, total_qty}, products[] }. Mỗi sản phẩm cha (bảng global product, không xoá, có SKU) có tồn: hàng theo dõi lô = mỗi lô một dòng số lượng 1; hàng không theo dõi = mỗi SKU con HSD có tồn > 0 một dòng, không có con thì một dòng "Không HSD" bằng tồn cha (chỉ khi hsd_filter=all). has_hsd bỏ dòng không HSD; sản phẩm không còn dòng nào thì bỏ. days_remaining tính theo wp_timezone ở máy chủ; ngày hiển thị d/m/Y. Nhóm hàng chiến lược từ global_product_sci_mapping + global_sci (nhãn "MÃ - Tên", thứ tự theo đường dẫn). Tồn max từ global_sku_stock_config của blog.

Màn hình

| Mục | Hành vi trang cũ |
|---|---|
| Đầu trang | Tiêu đề "Theo dõi sản phẩm", nút "Làm mới" (tải lại cả trang). |
| Bộ lọc HSD | Ô chọn Tất cả / Có HSD → gọi lại máy chủ với hsd_filter. |
| Làm mới ngay | Gọi lại máy chủ, giữ bộ lọc cột. |
| Xóa bộ lọc cột | Xoá 6 ô lọc cột và mọi nhóm chiến lược đang chọn. |
| Nhóm chiến lược | Nút chip "nhãn + số sản phẩm", chọn nhiều (khớp một trong các nhóm), xếp theo thứ tự nhóm rồi tên (vi). |
| Dòng thông tin | "Cập nhật lúc HH:MM - dd/mm/yyyy"; chip Tổng SKU, Có theo dõi, Không theo dõi, Tổng hàng (tính trên dòng đang hiện); "N sản phẩm" hoặc "0 / Không có sản phẩm phù hợp". |
| Bảng | 7 cột: #, SKU, Sản phẩm, Giá ("250.000 đ"), SL (tổng số lượng các dòng HSD + nút kính lúp mở chi tiết), Tồn max, HSD. |
| Thứ tự mặc định | Có nhóm chiến lược trước, rồi thứ tự nhóm, rồi tên localeCompare 'vi' (trình duyệt xếp lại, không theo thứ tự strcasecmp của máy chủ). |
| Ô HSD | Hiện ngày HSD sớm nhất; không có ngày thì chữ theo số ngày ("Chưa có date"). Màu: quá hạn hoặc ≤ 7 ngày đỏ, ≤ 15 ngày vàng, còn lại và không HSD xanh (lớp tgs-days-normal, đã kiểm trên bản chạy thật). |
| Lọc cột | 6 ô, gõ là lọc sau 120 ms, chứa chuỗi, không phân biệt hoa thường, CÓ phân biệt dấu ("bot" không khớp "Bột"). Giá / SL / Tồn max khớp trên chữ đã định dạng ("45.000", "7,5"). HSD khớp trên "dd/mm/yyyy Còn N ngày" (cả khi quá hạn ghi "Còn -3"); sản phẩm không ngày khớp "Không HSD". |
| Sắp xếp | pos-smart-grid: bấm tiêu đề tăng → giảm → bỏ; Giá theo số; HSD theo ngày (dòng không ngày lên đầu khi tăng). |
| Chân bảng | pos-smart-grid tự cộng: # = số dòng, Giá cộng đơn giá (không có nghĩa nghiệp vụ), SL, Tồn max. |
| Xuất Excel | pos-table-excel-tools: các dòng đang hiện, cột như bảng, chân bảng như trên; tệp thong-ke-san-pham-han-dung-dd-mm-yyyy.xlsx, sheet "Dữ liệu"; SKU giữ dạng chữ (giữ số 0 đầu), số thành số. |
| Chi tiết | Hộp: loại (Có / Không theo dõi), tên, "X sản phẩm trên Y mốc HSD", mỗi mốc HSD cộng số lượng các lô cùng ngày, nhãn số ngày. Xếp theo số ngày nhưng ngày 0 bị coi là 99999 (lỗi `0 || 99999`). Đóng: nút Đóng, nền, Esc. |
| Trạng thái | Đang tải: dòng "Đang tổng hợp dữ liệu sản phẩm..."; AJAX lỗi: dòng đỏ "Lỗi khi tải dữ liệu sản phẩm..."; success=false: "Không có sản phẩm phù hợp bộ lọc đang chọn." Không có trạng thái 403 riêng. |
| Chung của layout | pos-column-resizer / smart-grid (kéo rộng cột, đặt lại cột), pos-mobile-subpage (bảng thành thẻ dưới 700px), pos-font-scale (cỡ chữ theo máy), pos-auto-reload (tải lại sau 120 phút), pos-tab-sync, modal đổi mật khẩu, Esc trong iframe đóng tab ngoài. Không có thao tác ghi. |

Hàm PHP không thấy dùng: renderTypeCell, các hàm khai trùng hai lần trong JS inline (bản sau đè bản trước).

## Theo dõi sản phẩm sang React và gỡ cụm Pos Expiring · 22/12

Route React expiring-products (features/khoTonXuat/ExpiringProductsPage.tsx) thay trang PHP "Pos Expiring". Dữ liệu qua REST mới GET /tgs-pos/v1/expiring-products (cùng hàm TGS_POS_Expiring_Products::build_date_monitor_payload với AJAX cũ, days=0), quyền can_use như các route kho. LEGACY_ROUTES thêm pos-expiring.php → expiring-products; Tmdpos_Init chọn trang theo tiêu đề "Pos Expiring" nay gọi TGS_POS_React_Shell::redirect_retired('pos-expiring.php') thay vì trả đường dẫn template.

Đối chiếu từng chức năng (so trên cùng tệp mẫu, trang cũ chạy thật bằng Edge):

| Chức năng | Trang PHP | React | Kết quả |
|---|---|---|---|
| Thứ tự mặc định, chữ từng ô 7 cột | nhóm chiến lược trước, thứ tự nhóm, tên 'vi' | displayOrder, cùng định dạng | Khớp (Vitest so legacy-capture) |
| Màu số ngày | ≤ 7 đỏ, ≤ 15 vàng, còn lại / không HSD xanh | DaysBadge data-tone | Khớp |
| Chip tổng + chân bảng | Tổng SKU / Có / Không theo dõi / Tổng hàng; chân cộng # , Giá, SL, Tồn max | cùng chip; chân # , SL, Tồn max | Khác có chủ đích: bỏ tổng đơn giá (không có nghĩa) |
| Bộ lọc HSD Tất cả / Có HSD | gọi lại máy chủ | gọi lại REST hsd_filter | Khớp (Vitest đếm request all → has_hsd) |
| Làm mới | tải lại trang / gọi lại | RefreshButton, giữ lọc cột | Khớp |
| Lọc 6 cột | chứa chuỗi, không phân biệt hoa thường, phân biệt dấu | ColumnFilterInput, bỏ dấu; số so trên chữ số | Khớp trừ khác có chủ đích: "bot" nay ra "Bột" |
| Nhóm chiến lược chọn nhiều | chip | GroupSidebar (checkbox "Chọn nhóm …") | Khớp số và kết quả lọc |
| Xóa bộ lọc cột | xoá 6 ô + nhóm | như cũ | Khớp |
| Sắp xếp tiêu đề | tăng → giảm → bỏ; HSD không ngày lên đầu khi tăng | GridSortHeader; không ngày luôn cuối | Khác có chủ đích ở HSD |
| Xuất Excel | dòng đang hiện, SKU dạng chữ, thong-ke-san-pham-han-dung-dd-mm-yyyy.xlsx, sheet "Dữ liệu" | ExcelExportButton (khoá bấm đôi), cùng tên, sheet, kiểu ô | Khớp (e2e đọc tệp thật: B2 kiểu chữ giữ số 0 đầu); chân bỏ tổng đơn giá |
| Hộp chi tiết HSD | cộng theo mốc ngày; mốc 0 ngày bị đẩy cuối (lỗi `0 \|\| 99999`) | Dialog restoreFocus, mốc 0 đúng chỗ | Sửa lỗi cũ |
| Trạng thái | đang tải, lỗi AJAX, rỗng; không có 403 | PageState: đang tải, rỗng, lỗi máy chủ có Thử lại, 403, dữ liệu cũ khi làm mới lỗi | Hơn cũ |
| Khổ màn | bảng thành thẻ dưới 700px (pos-mobile-subpage) | bảng cuộn ngang trong khung; 390 / 768 / 1366 không tràn trang | Khác có chủ đích |
| Chung của layout | kéo rộng / đặt lại cột, cỡ chữ theo máy, tự tải lại 120 phút, đồng bộ tab, hộp đổi mật khẩu | vỏ React (cỡ chữ, tải bản mới, tài khoản) | Không mang kéo rộng cột (khung bảng chung không có) |
| Quyền | AJAX chỉ kiểm nonce | REST can_use; AJAX thêm kiểm quyền POS (403) | Chặt hơn |

Tệp đã gỡ (git rm, 20 tệp): templates/front/pos-expiring.php; templates/front/partials/pos-layout-common.php, pos-ui-components.php, dat-ti-le-man.php, pos-change-password-modal.php; assets/js/pos-ui-system.js, pos-pagination.js, pos-order-detail-modal.js, pos-return-modal.js, pos-table-excel-tools.js, pos-column-resizer.js, pos-smart-grid.js, pos-tab-sync.js, pos-mobile-subpage.js, pos-return-tax-preview.js, pos-font-scale.js, pos-auto-reload.js; assets/css/pos-ui-system.css, pos-column-resizer.css, pos-mobile-subpage.css. Bỏ luôn khối nạp pos-font-scale / pos-auto-reload ở Tmdpos_Init::front_style_script (vỏ React không gọi wp_head nên hai tệp không còn chỗ chạy).

Chứng minh hết người dùng:

- Trong plugin: 3 partial, 12 JS, 3 CSS chỉ được nạp bởi pos-layout-common.php (hoặc khối enqueue font-scale / auto-reload); pos-layout-common chỉ được include bởi pos-expiring.php. pos-theme-accent.php và pos-sidebar.php GIỮ vì vỏ React include. test-legacy-route-parity quét mọi nguồn phát hành (PHP, JS, CSS, JSON, HTML, ps1, react/dist; trừ docs, tests, react/src, react/e2e*, react/scripts) không còn tên 19 tệp; pos-expiring.php chỉ còn ở LEGACY_ROUTES, lời gọi redirect_retired và chú thích REST.
- Ngoài plugin: quét themes/* và mọi plugin anh em trong wp-content (bỏ node_modules, .git, vendor) theo tên tệp, tên handle, global JS và tgs_pos_get_expiring_products: chỉ có một tệp tài liệu trong tgs_shop_management/docs nhắc include/class-tgs-pos-expiring-products.php (lớp này giữ nguyên).
- Cổng: RULE-7 không có missing-template mới (init không còn chuỗi đường dẫn template đã xoá); RULE-8 gỡ 12 mục baseline legacy-js, GATE-4 gỡ ajax-no-capability:tgs_pos_get_expiring_products (đã kiểm quyền); GATE-7 chỉ thêm route REST.

Rollback: git checkout 52973b95 -- templates/front/pos-expiring.php templates/front/partials/{pos-layout-common,pos-ui-components,dat-ti-le-man,pos-change-password-modal}.php assets/js/pos-{ui-system,pagination,order-detail-modal,return-modal,table-excel-tools,column-resizer,smart-grid,tab-sync,mobile-subpage,return-tax-preview,font-scale,auto-reload}.js assets/css/pos-{ui-system,column-resizer,mobile-subpage}.css include/class-tmdpos-init.php includes/class-tgs-pos-react-shell.php, rồi bỏ 'pos-expiring.php' khỏi LEGACY_ROUTES. Route React và REST có thể để lại vì chỉ đọc.

Đếm mới, mẫu số 91: 82 REMOVE + 5 MIGRATE (pos-compact-account.php, pos-compact-menu.php, pos-qr-modal.php, pos-theme-accent.php, pos-recon-gate.php) + 4 UNKNOWN = 91; đã bỏ 82/91 (90,1 %), còn 9. pos-layout-common.php là KEEP ngoài mẫu số nên ghi riêng.

Việc tiếp theo (ngoài phạm vi lượt này, chưa gỡ): sau khi pos-layout-common đi, các tệp KEEP sau không còn loader trong plugin nhưng chưa được chứng minh riêng: assets/js/alpine.min.js, assets/css/tailwind.min.css, assets/css/pos-tailwind.css, assets/css/pos-tailwind-utilities.css (React có bản riêng), assets/js/tgs-retail-buyer.js, assets/js/pos-activity-beacon.js (chỉ còn chú thích), assets/css/pos-internal-transfers.css (đã không có loader từ trước). Cần rà như lô này trước khi gỡ.


## Bỏ MSW khỏi bản hybrid và gỡ check_payment_status · 23/12 · nhánh feat/pos-ban-bo-msw-sec09 (PR đường bán riêng)

- Bản hybrid (react/dist commit, gói phát hành) không còn MSW: không chunk browser / fixture fake API, không react/dist/mockServiceWorker.js. Mọi yêu cầu đi gốc API của vỏ WP (kế toán …/api/v1/m, Core …/api/v1, /wp-json, admin-ajax). Bản mock (npm run dev, npm run build, e2e, e2e:wp) giữ MSW như cũ.
- GET /pos/customers/check (nút "+ Tạo khách" màn bán) đi action pos.customer.check của module pos kế toán (đã có từ NT-BH-029). Hành vi thu ngân giữ nguyên: cùng câu báo, cùng luồng (khách mới chọn ngay, SĐT đã có mở khách cũ, lỗi / 403 hiện câu máy chủ, không chọn khách).
- Shop chưa từng nối kế toán (không TGS_POS_API_BASE …/m, hoặc cầu nối chưa có địa chỉ + khoá cho shop): trước đây /pos/ mở máy bán bằng dữ liệu giả của MSW (khi không có gốc …/m). Nay qua cổng sale_gate và tuỳ chọn site mới `tgs_pos_require_accounting` "Bắt buộc nối kế toán mới cho bán" (Q1, Hoàng chốt 23/12; không có option = BẬT):
  - BẬT: màn "Cửa hàng chưa nối phần mềm kế toán" (503).
  - TẮT: không chặn, nhưng đường bán độc lập (dữ liệu nhập tay, luật P-0; sau này app máy tính) chưa có → màn "Chế độ bán độc lập chưa sẵn sàng (giai đoạn G3+G5)" (503). Giai đoạn G3+G5 bật bằng filter `tgs_pos_standalone_sale_ready`. Không bao giờ mở lại API giả.
  - Shop đã nối mà kế toán sập / mất mạng: cổng chỉ đọc cấu hình, không gọi kế toán → luôn mở màn bán (React vào bán dự phòng bằng bản khởi động đã lưu), bất kể công tắc.
  - Đổi công tắc: Quản trị → POS → Nối kế toán (quản trị của đúng shop, manage_options) hoặc cột mới ở màn mạng Cài đặt → POS React (quản trị mạng). admin-post `tgs_pos_require_accounting_save`, nonce theo shop, không có bản nopriv.
  - [23/12, P-0] Dấu "đã từng nối kế toán" `tgs_pos_ketoan_linked_at` (tuỳ chọn site, autoload, giờ unix): cổng thấy shop đã nối lần đầu thì ghi một lần (add_option, không ghi đè), không bao giờ tự xoá, kích hoạt plugin không tạo. Có dấu → luôn mở màn bán (React bán dự phòng) kể cả khi plugin cầu nối tắt hoặc mất cấu hình. Quản trị mạng xoá tay ở màn mạng POS React ("Xoá dấu đã nối", admin-post `tgs_pos_ketoan_linked_clear`, nonce theo shop) cho shop nối nhầm. Shop đã chạy trước bản này có dấu ngay lần đầu mở /pos/ sau khi cập nhật (nếu lúc đó còn nối).
  - Bỏ đường "vỏ thấy dist/mockServiceWorker.js thì mở" (bundle_has_mock_api): dữ liệu giả chỉ chạy ở npm run dev / e2e, không qua vỏ WP.
- Gỡ action AJAX tgs_pos_check_payment_status (TGS_POS_Ajax_Order::check_payment_status, nhánh force_commit). Không còn nơi gọi (nơi gọi cuối assets/js/pos-payment.js gỡ ở b1147284). Gọi thẳng action → WordPress trả 400 `0`. Xác nhận QR ở máy bán React: module pos kế toán (POST /pos/orders/:id/qr/confirm) và cổng QR REST của WP (không đổi).
- Không đổi bảng, REST WP hay hợp đồng OpenAPI (fingerprint không đổi). Thêm một tuỳ chọn site (`tgs_pos_require_accounting`, chỉ ghi khi quản trị đổi; gỡ plugin không cần dọn vì vắng = mặc định). Rollback: cài lại ZIP bản trước (Test-PosRelease -PreviousArchive đã diễn tập).
