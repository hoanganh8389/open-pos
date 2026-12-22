# Cổng RULE / GATE tự động — chờ tích hợp

Nhánh `feat/pos-rule-gate-checks` (gốc `feat/pos-dong-bo-main-vao-dev` 733c68b3). Mã cổng ở commit **56a758f10c97474fc6926f7c70277ce70729e410**.
Tệp này chỉ đề xuất. ACCEPTANCE-CHECKLIST / PROGRESS / CHANGELOG / VALIDATION do bước tích hợp cập nhật.

## Cách chạy

| Lệnh (trong `react/`) | Làm gì |
|---|---|
| `npm run gates` | 17 cổng tĩnh + GATE-6 (bí danh RULE-11). Đỏ khi có phát hiện mới, số lần tăng hoặc mục baseline đã hết khớp |
| `npm run gates -- --suite` | Thêm cổng ghép: RULE-6 (`check-architecture.mjs`), GATE-3 (3 lệnh hợp đồng API), GATE-8 (Vitest, node --test, 2 test PHP) |
| `node scripts/gates/run-gates.mjs --only GATE-5 --zip <release.zip>` | Quét bí mật trong gói phát hành |
| `npm run gates:test` | 24 ca canary: mỗi cổng xanh trên mẫu sạch và đỏ trên mẫu cài lỗi, cộng một ca chạy cổng trên repo thật |
| `--verbose` / `--json out.json` | In từng phát hiện đã biết / ghi kết quả máy đọc |
| `--write-baseline` | Ghi lại baseline. Chỉ nhận phát hiện thuộc nhóm có mã ở `scripts/gates/findings.mjs` |
| `--update-snapshot` | Làm mới ảnh chụp GATE-7 sau khi đã duyệt việc gỡ |

PHP lấy từ `--php`, rồi `PHP_BIN`, rồi `php`. Đã nối vào `.github/workflows/ci.yml` (job check: canary + `npm run gates`; job package: GATE-5 trên ZIP) và `tools/Invoke-PosLocalChecks.ps1` (cùng các bước, đặt `PHP_BIN`).

Tệp: `react/scripts/gates/` (lib, php, php-gates, ts-gates, ts-graph, repo-gates, run-gates, findings, config.json, baseline.json, wp-surface.snapshot.json, gates.test.mjs) và `tests/wp-surface-scan.php` (đọc PHP bằng `token_get_all`, không nạp mã).

## Kết quả chạy thật (22/12, máy local, PHP 8.2.29, Node 24.20)

- `npm run gates`: **18/18 PASS** so với baseline (221 mục ban đầu, còn 215 sau khi test hoá đơn phủ 6 điểm gọi).
- `npm run gates:test`: **24/24 pass**.
- `npm run gates -- --suite`: 19/20. GATE-8 đỏ vì Vitest timeout 5 s ở 1 đến 4 test báo cáo (`DailySalesPage`, `CategorySalesPage`, `PaymentTransactionsPage`) khi máy đang tải (10 tiến trình node của agent khác). Chạy riêng 3 tệp đó: 10/10 pass. Chạy đủ với `--testTimeout=20000`: **154 tệp, 1312/1312 pass**.
- `npm run check`: typecheck, lint, architecture (324 module, 0 vòng), contract (43 call site) đều đạt. Bước test dính cùng timeout trên.
- `node --test` bộ công cụ + canary: 41/41. `check-wp-rest-contract.mjs`: 88 thao tác khớp 92 đăng ký. `test-price-rules.php`: tất cả PASS. `test-legacy-route-parity.php`: 38 PASS 0 FAIL. `php -l` các tệp PHP đã sửa: sạch.
- GATE-5 trên ZIP dựng bằng `build-release.ps1` (555 mục): chỉ thấy lại JWT hết hạn của GATE-5-F1.
- CI GitHub: 5 lần chạy gần nhất đều `failure` với 0 bước, chú thích "The job was not started because your account is locked due to a billing issue". Chưa chạy được cổng mới trên runner.
- Không chạy Playwright (không đổi UI) và không chạy bộ REST multisite (agent khác đang dùng).

## Từng mục

Điểm theo cột checklist (Đích = 1). Chỉ đề xuất VERIFIED khi bằng chứng đủ.

| ID | Kiểm tra | Chứng minh được gì | Kết quả | Phát hiện | Đề xuất |
|---|---|---|---|---|---|
| RULE-1 | `gates --only RULE-1` | Hàm làm tròn VND, VAT, quy đổi ĐVT, định dạng tiền chỉ định nghĩa ở `@tgs/pos-core`. Không có công thức `x/(1+rate)` ngoài `tax.ts`. Quy tắc có cả PHP và TS phải có test đối chiếu | 317 module, 15 định nghĩa chuẩn, 1 trùng, 0 công thức VAT nội tuyến, 14 `Math.round` ở module tiền ngoài core (11 tệp), 1/2 quy tắc hai ngôn ngữ có test đối chiếu | F1, F2, F3 | IN_PROGRESS · 0 |
| RULE-2 | `--only RULE-2` | Mọi `fetch`/XHR/sendBeacon/EventSource/WebSocket hoặc thư viện HTTP chỉ nằm ở `api/client.ts` (Core) và `api/wpRest.ts` (WP) | 2 client chuẩn. 9 lời gọi trực tiếp ở 5 module khác | F1 | IN_PROGRESS · 0 |
| RULE-3 | `--only RULE-3` | Không `alert/confirm/prompt` gốc, không định nghĩa lại component nền (Button, Dialog, Card…) ngoài shared/components/ui, đếm `<table>` thô | 0 hộp thoại gốc, 537 import shared, 1 Card định nghĩa lại, 1 `<table>` thô. Chưa đo tỉ lệ tái dùng theo màn như §17 yêu cầu | F1, F2 | IN_PROGRESS · 0 |
| RULE-4 | `--only RULE-4` | Không import sâu vào nội bộ package, không import chéo vào `packages/*/src`, mã chạy không import mocks/test/dev, không lấy `legacy/` của feature khác | 1986 import. 0 import sâu, 0 chéo package, 2 import mock/dev, 7 import `sale/legacy/pageTabs` từ feature khác | F1, F2 | IN_PROGRESS · 0 |
| RULE-5 | `--only RULE-5` | Mỗi loại (component lib, toast, store, cache, icon, css, router, runtime) chỉ một gói. Lockfile không có hai bản react/react-dom/radix/zustand/query/router/sonner. Liệt kê framework cũ còn đi kèm trang PHP | React: mỗi loại 1 gói, 0 bản trùng. Còn Alpine.js, DataTables, Owl Carousel cho trang PHP | F1 | IN_PROGRESS · 0 |
| RULE-6 | `--only RULE-6` và `--suite` | Đồ thị include PHP (187 tệp, 175 cạnh, gồm include động đã khai ở config.json) và đồ thị import TS lúc chạy của src + packages, có cạnh `import()` | 0 vòng PHP, 0 vòng TS (317 module, 1429 cạnh, 79 `import()`, 0 `import()` không phải chuỗi). `check-architecture.mjs`: 324 module, 0 vòng. Canary chứng minh vòng đi qua `import()` bị bắt ở cả hai | — | VERIFIED · 1 (bằng chứng tĩnh đầy đủ; bước tích hợp quyết) |
| RULE-7 | `--only RULE-7` | Mọi tệp PHP chạy được phải với tới từ `bizgpt-pos.php` / `uninstall.php` / `index.php` hoặc là KEEP trong MIGRATION.md. Đường include và template trỏ tới tệp đã xoá thì báo. Đối chiếu dấu vết runtime.json | 133 tệp chạy, 131 với tới được, 100/100 tệp trong dấu vết WP đều với tới. 2 tệp mồ côi, 1 include tệp đã xoá, 20 đường template đã xoá | F1, F2, F3 | IN_PROGRESS · 0 |
| RULE-8 | `--only RULE-8` | Không có .js/.jsx trong cây TS. Mọi tệp `react/dist` có trong manifest Vite hoặc chép từ `public/`. JS cũ trong `assets/js` đều đã phân loại; REMOVE thì không còn | 0 JS trong src, 155/155 tệp dist sinh từ build, 37 JS cũ (19 KEEP, 14 MIGRATE, 4 UNKNOWN), 6 hàm trùng tên với TS | F1 | IN_PROGRESS · 0 |
| RULE-9 | `--only RULE-9` | Mã nguồn và 142 tệp JS trong dist không nhắc route webhook (ledger-mirror, ketoan-events, cron), header chữ ký, tên bí mật server, wp-admin, API quản trị Core, không có `Bearer <chuỗi>` cố định. Liệt kê host bên thứ ba | 0 tham chiếu đặc quyền, 0 credential. 3 host công khai. Ghi chú: trình duyệt gọi thẳng Core kế toán bằng JWT của người dùng đổi từ vé SSO (phạm vi người dùng, không đặc quyền) | F1 (thấp) | IMPLEMENTED · 0 |
| RULE-10 | `--only RULE-10` (`--json` để lấy bản đồ) | Mỗi lời gọi POST/PUT/PATCH/DELETE tài chính có ít nhất một test import module và gọi đúng hàm, hoặc e2e chặn đúng route. Đây là bản đồ tham chiếu, chưa phải đo coverage | 45 điểm gọi, 40 có test, 5 chưa. Đã thêm `einvoiceThaoTac.test.ts` (3 ca) phủ 6 thao tác hoá đơn | F1 | IN_PROGRESS · 0 |
| RULE-11 | `--only RULE-11` | Mỗi bước job check của CI có bước tương đương trong `Invoke-PosLocalChecks.ps1`, nên lỗi CI tái hiện được ở máy | 9 bước CI, 10 bước local, 0 thiếu. Lần chạy CI đỏ có lý do rõ (tài khoản khoá do billing, 0 bước chạy) | — | BLOCKED · 0 (chờ mở runner) |
| GATE-1 | `--only GATE-1` | Mỗi dòng P0 trong REGRESSIONS.md có test tái hiện còn tồn tại. Checklist không có dòng REGRESSION | 19 dòng, 4 P0, 3 có test, 0 dòng REGRESSION | F1 | IN_PROGRESS · 0 |
| GATE-2 | `--only GATE-2` | POST tạo chứng từ tài chính có Idempotency-Key | 25 POST tạo chứng từ, 16 có khoá, 9 không (màn sau bán, chỉ dựa `useSubmitGuard`). Bán, trả, thanh toán có khoá và có test `orders.test.ts`, `checkout.spec.ts` | F1 | IN_PROGRESS · 0 |
| GATE-3 | `--suite --only GATE-3` | `check-api-contract.mjs`, `check-wp-rest-contract.mjs`, `check-api-contract.test.mjs` | Cả 3 đạt: dấu vân tay OpenAPI khớp, 43 call site có tài liệu, 88 thao tác WP khớp 92 đăng ký | — | IMPLEMENTED · 0 (payload và quyền trên staging vẫn thiếu, xem ARCH-5) |
| GATE-4 | `--only GATE-4` | Mọi `register_rest_route` có `permission_callback` gọi kiểm tra đăng nhập/quyền/chữ ký (đi theo chuỗi gọi hàm), không `__return_true` thiếu lý do. Mỗi action AJAX có nonce và quyền. `nopriv` phải có lý do. Mọi tệp PHP vào ZIP có chặn truy cập trực tiếp | 64 route / 74 endpoint, 0 công khai, 0 thiếu callback. 21 endpoint chỉ kiểm đăng nhập. 119 action AJAX: 93 chỉ nonce + đăng nhập, 1 không nonce, 3 nopriv có lý do, 9 hook log mồ côi. 182 tệp PHP vào ZIP, 0 thiếu chặn (đã sửa 2) | F1–F4 | IN_PROGRESS · 0 |
| GATE-5 | `--only GATE-5 [--zip]` | Quét 10 mẫu bí mật và tệp bí mật trên tệp git theo dõi, dist và ZIP phát hành | 985 tệp + 148 dist + 555 mục ZIP. 8 JWT nhà cung cấp hết hạn trong `docs/tailieuviettel.text` (vào cả ZIP), 2 báo nhầm | F1, F2, F3 | IN_PROGRESS · 0 |
| GATE-6 | như RULE-11 | Như RULE-11, cộng trạng thái runner | Đối chiếu đạt. Runner chưa chạy | — | BLOCKED · 0 |
| GATE-7 | `--only GATE-7` | Ảnh chụp 304 đăng ký WP (207 action, 20 filter, 64 REST, 1 menu, 7 submenu, 1 kích hoạt, 2 cron đơn, 1 rewrite, 1 role). Giảm số nào cũng đỏ | Ảnh chụp lập 22/12, 0 mất. Không chứng minh được những gì đã mất trước 22/12: trang mạng "phân quyền POS" đang hỏng (RULE-7-F2) | RULE-7-F2 | IN_PROGRESS · 0 |
| GATE-8 | `--suite --only GATE-8` | Vitest, node --test (công cụ + canary), test PHP giá và parity route | Không có trình duyệt: đạt khi timeout 20 s; timeout mặc định 5 s có 1–4 test trượt khi máy tải. Chưa chạy Playwright | F1 | IN_PROGRESS · 0 |
| GATE-11 | `--only GATE-11` | Mỗi dòng VERIFIED có SHA 40 ký tự là commit thuộc lịch sử HEAD. Chạy `report.mjs` trên bản sao tạm ra đúng SCOREBOARD.md đã commit | 6/6 SHA hợp lệ, SCOREBOARD tái tạo khớp | — | IMPLEMENTED · 0 (chỉ 6 dòng VERIFIED, điểm cuối chưa chốt) |

## Phát hiện

Mức độ: critical > high > medium > low. Mọi phát hiện có trong `react/scripts/gates/baseline.json` cùng mã và lý do. Thêm mới hoặc tăng số thì cổng đỏ.

| Mã | Mức | Vị trí | Mô tả | Hành động |
|---|---|---|---|---|
| RULE-1-F1 | low | react/packages/pos-core/src/promo/engine.ts:381 | `unitKey` riêng, cùng logic `units.ts` | Dùng chung khi sửa engine |
| RULE-1-F2 | medium | 11 tệp (cartLogic.ts:156, pricing.ts:196, promoTable.ts:148, QrDialog.tsx:163, khoKetoan.ts:20…) | `Math.round` ở module tiền ngoài core | Rà từng chỗ. Đường bán thì PR riêng (I-0) |
| RULE-1-F3 | medium | functions/class-tgs-pos-price-list.php ↔ pos-core/src/units.ts | Giá theo ĐVT có ở PHP và TS, chưa có fixture đối chiếu chéo | Sinh kết quả từ PHP như `scripts/spike-thue`, assert trong Vitest |
| RULE-2-F1 | medium | api/auth.ts:36, customerGateway.ts:70 (2), einvoice.ts:82 (4), qrGateway.ts:36, application/fallbackStore.ts:86 | `fetch` trực tiếp, bỏ qua client chuẩn | Đường bán, không sửa ở đây. Gom về `wpRest()` bằng PR riêng |
| RULE-3-F1 | low | features/online/OnlineOrdersPage.tsx:358 | `Card` cục bộ trùng components/ui/card | Dùng card chung |
| RULE-3-F2 | low | features/stock/StockOthersDialog.tsx:33 | `<table>` thô | Dùng bảng chung |
| RULE-4-F1 | high | app/router.tsx:7 (`/dev/api`), main.tsx:24 (MSW) | Bản hybrid đóng gói MSW và trang dev | Chủ quyết: ẩn route dev, bỏ MSW khi đủ nhóm thật |
| RULE-4-F2 | low | 7 tệp ở einvoice, khoChuyen, khoTonXuat, online, quy | Import `features/sale/legacy/pageTabs` | Chuyển pageTabs ra shared |
| RULE-5-F1 | medium | assets/js/alpine.min.js, data-table*.js, owl.carousel.min.js | Framework cũ đi cùng trang PHP | Gỡ cùng các trang MIGRATE |
| RULE-7-F1 | medium | templates/front/partials/pos-compact-account.php, pos-compact-menu.php | Không còn nơi nạp | Chuyển REMOVE sau khi xác nhận |
| RULE-7-F2 | high | includes/class-tgs-pos-site-permission.php:345 | Trang quản trị mạng include `admin-views/network-pos-permissions.php`, tệp đã xoá ở 8c358923 (cảnh báo PHP, trang trống) | Khôi phục view hoặc gỡ menu mạng. Không thuộc đường bán |
| RULE-7-F3 | medium | include/class-tmdpos-init.php:1184–1328 (20 chỗ) | Bộ lọc `page_template` vẫn trả 20 template đã xoá. Vỏ React ở `template_include:99` thường thắng | Gỡ nhánh cũ, giữ test chuyển hướng |
| RULE-8-F1 | low–medium | 18 tệp assets/js (14 MIGRATE, 4 UNKNOWN). `pos-order-detail-modal.js` trùng tên `formatDateTime` với TS | JS viết tay còn phát hành | Gỡ theo MIGRATION.md |
| RULE-9-F1 | low | api/einvoice.ts (api.vietqr.io), payments/transactions.ts (map.vietinbank.vn, liên kết), backoffice/TrainingPage.tsx (youtube) | Host bên thứ ba công khai, không gửi khoá | Giữ, hoặc proxy VietQR qua WP |
| RULE-10-F1 | high | api/einvoice.ts:82 (`ajax`), api/hooks/online.ts:84 (`useCreateOnline`), api/khoChuyen.ts:80 (`deleteAllRequests`), api/thietLap.ts:74 (`nwDeleteItem`), features/promotions/corePromotions.ts:168 (`useCoreEvaluate`) | Thao tác ghi tài chính chưa có test tham chiếu | Thêm Vitest với transport giả (mẫu: einvoiceThaoTac.test.ts) |
| GATE-1-F1 | critical | docs/view-framework/REGRESSIONS.md:8 | BRANCH_CHANGED (P0) chưa có test tái hiện | Thêm test `client.ts` refresh 401 khi đổi chi nhánh với khoá idempotency |
| GATE-2-F1 | medium | backofficeWp.ts:37, cashFund.ts:31/33/43, deNghi.ts:35, einvoiceThaoTac.ts:52, khoChuyen.ts:65/80… | 9 POST tạo chứng từ không gửi Idempotency-Key | Thêm khoá hoặc ràng buộc duy nhất phía server |
| GATE-4-F1 | high | quy-rest.php:41–82 (sổ quỹ, chuyển quỹ), qr-gateway.php:51–60, fallback.php:39/44, einvoice-gateway.php:35/42, qr-config-gateway.php:38 | 21 endpoint chỉ kiểm `is_user_logged_in`. Trên multisite, mọi tài khoản mạng đều qua, kể cả shop khác | Thêm `TGS_POS_Permission::current_user_can_use_pos()` như các route khác. QR/fallback thuộc đường bán thì PR riêng |
| GATE-4-F2 | medium | 93 action AJAX cũ (functions/ajax/*, stock-max, qr-config…) | Có nonce + đăng nhập, không kiểm quyền/shop | Thêm kiểm quyền khi còn giữ, gỡ khi đã có REST |
| GATE-4-F3 | low | include/class-tmdpos-init.php:622 | `tgs_pos_log_logout_reason` công khai, không nonce, log giới hạn 1 MB | Giữ có lý do, theo dõi |
| GATE-4-F4 | low | includes/class-tgs-pos-activity-hook.php:38–54 | 9 hook log cho action không còn handler trong plugin | Gỡ hook mồ côi |
| GATE-4-F5 | low | functions/ajax/class-tgs-pos-vietinbank-transactions.php:23 | Hook `nopriv` thừa (handler đã từ chối khách) | Gỡ hook nopriv |
| GATE-4 (đã sửa) | high | tests/pos-site-test.php, tests/ms0-census-test.php | Hai tệp vào ZIP, chạy khi gọi qua HTTP (một tệp `exec` PHP_BINARY) | Đã thêm chặn CLI ở eb3de322, test vẫn đạt |
| GATE-5-F1 | medium | docs/tailieuviettel.text:274…751 (8 chỗ, có trong ZIP) | Tài liệu mẫu Viettel chứa JWT đã ký, hết hạn 2022–2025, kèm mã số thuế | Che token hoặc bỏ `docs/` khỏi gói. Chủ quyết |
| GATE-5-F2/F3 | — | react/.env.hybrid, backoffice.test.ts:127 | Báo nhầm: tệp chế độ build, token giả của test | Giữ trong baseline |
| GATE-8-F1 | medium | Vitest báo cáo (`DailySalesPage.test.tsx:61`…) | Timeout 5 s khi máy tải | Tăng `testTimeout` cho bộ báo cáo hoặc giảm render nặng |

## Giới hạn của các cổng

- Phân tích tĩnh. Include PHP động được khai tay ở `config.json` (`dynamicIncludes`). RULE-7 đối chiếu thêm với `runtime.json`.
- RULE-10 ghép theo tham chiếu (import + tên hàm, hoặc route bị chặn trong e2e), chưa phải coverage. Test chỉ mock module vẫn có thể được tính.
- GATE-4 đi theo chuỗi gọi hàm tới độ sâu 4 trong plugin. Lớp ngoài plugin (TGS_POS_Permission nằm trong plugin nên được tính) không theo được.
- GATE-7 chỉ phát hiện việc gỡ kể từ ảnh chụp 22/12.
- Khi chạy từ `git archive` (Invoke-PosLocalChecks) không có `.git`: cổng duyệt cây thư mục và GATE-11 bỏ kiểm tổ tiên SHA.
