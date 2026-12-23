# Phiếu kiểm tra cục bộ · 15/12/2026

Mốc mã nguồn a7ff57bc7b743e8763930c32e57675a164b1f2ca, artifact hybrid 00bf994b5c5cb3447c64c27d738fc408bdf4cecf. Các lệnh chạy trong bản sao ngoài thư mục plugin. Đối chiếu 502 tệp React, package và test với mã đã commit, không có chênh lệch nội dung sau chuẩn hóa xuống dòng. Bản ZIP lấy từ workspace, không gồm workbook Excel đã thiếu từ đầu phiên. Không triển khai sản xuất.

## React, kiến trúc và gói

| Lệnh | Kết quả |
|---|---|
| npm ci --no-audit --no-fund --prefer-offline | Node 24.20.0, 545 gói, cùng lockfile Phase 0 |
| npm run check | TypeScript, ESLint, architecture và Vitest đều đạt. 140 tệp và 1236 ca. jsdom cảnh báo điều hướng |
| npm run architecture | 302 module, 0 đường vòng phát hiện, 124 thao tác API baseline vẫn có. Không xác nhận schema máy chủ |
| npm run e2e -- --workers=4 | Edge, mock API, 51/51 |
| npm run e2e:wp | Vite và vỏ WP giả, 1/1 |
| npm run build:hybrid | Đạt, Vite cảnh báo dung lượng chunk. 143 tệp, 4.673.702 byte so với 137 tệp và 4.668.265 byte trước. Tất cả tham chiếu file và CSS của 130 mục manifest tồn tại |
| ./build-release.ps1 và tar -tf tgs_pos-release.zip | 679 mục, có bootstrap và manifest, không có dashboard, docs/view-framework, node_modules, .git, .github hay react/src |
| node docs/view-framework/audit.mjs 00bf994b và node docs/view-framework/registry.mjs 00bf994b | 202 PHP và 235 JS, 124 thao tác, 533 tham chiếu schema nội bộ phân giải được |
| php -n tests/test-price-rules.php | Tất cả ca giá theo đơn vị đạt |

SHA-256 ZIP hybrid thử nghiệm B09B5F4F73170ABA04AA6B063DC0E3B718FEB3A1C6E011CFBA7657DFBDE9F673. Đây là hash của bản thử tại thời điểm đóng gói, không bảo đảm ZIP tạo lại có cùng dấu thời gian.

Lần chạy check đầu sau khi chuyển hàm ngày đạt 1234/1236. Hai ca điều chuyển giả lập ngày sai module. Sửa mock và chạy lại toàn bộ, giữ nguyên kỳ vọng. Không tính lại các lần chạy trùng vào tỷ lệ.

## WordPress thật trong môi trường tách biệt

PHP 8.2.29, MariaDB 10.11.18 trên loopback với cơ sở dữ liệu riêng, WP_HTTP_BLOCK_EXTERNAL bật, cron tắt. Cài WordPress trống, kích hoạt POS, chạy tests/test-thiet-lap-rest.php ở single site đạt 31 kiểm tra sau khi sửa get_site và get_sites. Bản single site ban đầu không đủ bảng điều chuyển, kho và plugin quản lý. Chuyển bản thử sang multisite gồm ba site, kích hoạt tgs_shop_management b68b588d và tgs_pos toàn mạng. Chạy installer trong ngữ cảnh riêng từng site. Tạo mã TEST02/TEST03 và ba SKU giả, 50 đơn vị TEST002 trong sổ shop 2. Đặt TGS_POS_API_BASE thành https://accounting.invalid/api/v1/m để test pre_http_request tự trả dữ liệu SSO, chi nhánh và tồn. Không đổi cài đặt máy bán.

Giải nén ZIP hybrid vào bản thử. Chạy từ thư mục plugin bằng php với mysqli, mbstring, openssl, WP_HOST=localhost. Không chạy các test ghi này trên dữ liệu thật.

| Lệnh | Đạt |
|---|---:|
| php tests/test-react-backoffice-rest.php | 18 |
| php tests/test-ketoan-orders-rest.php | 21 |
| php tests/test-backoffice-rest.php | 23 |
| php tests/test-de-nghi-rest.php | 51 |
| php tests/test-einvoice-thao-tac-rest.php | 2 |
| php tests/test-kho-chuyen-rest.php | 34 |
| php tests/test-quy-rest.php | 46 |
| php tests/test-kho-ton-xuat-rest.php | 32 |
| php tests/test-thiet-lap-rest.php | 41 |
| Tổng các kiểm tra multisite | 268 |

Không còn FAIL hoặc SKIP trong chín bản ghi cuối. Đã gọi deactivate_plugins và activate_plugin toàn mạng trên ZIP. Xác nhận is_plugin_active_for_network, mã TEST02 và TEST03, số dòng tồn tương ứng 1 và 0. Chỉ thử 401 và 503 khi thiếu Viettel, chưa phát hành hóa đơn thật. Môi trường WP tối giản có notice thiếu theme khi cài. Lần dựng mạng đầu thiếu khởi tạo ms_global. Sau khi khởi tạo theo wp-admin/network.php đã kiểm tra đủ ba site.

## Giới hạn tích hợp

GET http://127.0.0.1:8088/api/v1/system/health và /health/ready cùng trả HTTP 200 với ok=true. Đối chiếu ../bizcity-open-ketoan tại f8705405f, modules/pos/api/actions/order-create.ts khai báo quyền pos:sell, POST /orders, idempotency required, documents và ledger. domain/order.ts giữ draft.id. Chưa ghi giao dịch vào hệ thống đó. Các test WordPress dùng DB thử và phản hồi kế toán mô phỏng. Không suy ra tỷ lệ tương thích từ trạng thái health.

## Rollback

1. Ghi lại SHA và ZIP đang chạy, cấu hình, dữ liệu và hàng đợi chưa xác nhận. Ngừng nhận giao dịch mới trong cửa sổ thay đổi. Đối soát đơn có trạng thái bất định trước khi gửi lại.
2. Đổi nguyên thư mục plugin sang bản đã kiểm tra, giữ cùng phiên bản manifest và assets. Nếu có lỗi, khôi phục nguyên thư mục trước đó. Không phục hồi đè sổ bán hàng. Đợt này không thay đổi schema.
3. Xác nhận kích hoạt trên mạng, thử mở máy bán, chạy test đọc REST và đối chiếu số dư, tồn, khóa đơn ở từng chi nhánh trước mở lại. Nếu chưa xác định trạng thái giao dịch, giữ nguyên hàng đợi để đối soát.
4. Đã diễn tập trong WordPress tạm. Đổi về thư mục nguồn bdbb5f0f kèm bản vá single-site và kiểm thử PHP, chạy php tests/test-react-backoffice-rest.php đạt 18/18, trả về ZIP hybrid và đạt lại 18/18. Chưa diễn tập khôi phục trên sản xuất.

## Nội dung PR đề xuất

Nhánh codex/pos-view-framework dựa trên bdbb5f0f. Xem lần lượt 75922eeb (kiểm thử và hóa đơn), 44f0697d (hợp đồng và đơn hàng), 3a994804 (biểu mẫu), ec25a1c8 (WP), a7ff57bc (CI và kiểm kê), 00bf994b (artifact). Chỉ merge sau khi kiểm tra CI từ xa, quyền staging, đồng bộ sổ, gói cài và điều kiện nghiệm thu. Chưa mở PR hoặc push.

## Bảng báo cáo và truy vết WordPress · 15/12/2026

Mã d2eaab33094f4b70a51f86e10e1c9cafe02a7308, bản build 1f5a077ebde980fe537ba39856f3c7be05db01fc. Chạy trong react trên Node 24 và Edge. npm run check qua tsc, lint, architecture (304 module, 0 vòng phát hiện, 124 thao tác API), 1240/1240 Vitest trong 141 tệp. npm run e2e -- --workers=4 qua 51/51 ca đã có. npm run e2e -- report-grid.spec.ts qua thêm 1/1. Ca mới mở /daily-sales, dùng Enter để sắp xếp bảy ngày, lọc còn một ngày, đối chiếu tổng, bỏ lọc, đọc chính tệp XLSX tải xuống, so thứ tự và tổng số lượng, khôi phục thứ tự cũ. npm run e2e:wp đạt 1/1 trên vỏ giả lập. npm run build:hybrid đạt, còn cảnh báo chunk lớn. 268 kiểm tra REST là bằng chứng lượt trước, không chạy lại trong lượt này.

Đặt POS_TRACE_DISPOSABLE=1 và chạy php docs/view-framework/trace.php <thư-mục-WordPress-thử> với PHP 8.2.29, mysqli, mbstring và openssl. Site thử localhost/shop2/ dùng MariaDB tạm, chặn HTTP ngoài và tắt cron trong wp-config. Lưu stdout UTF-8 không BOM vào runtime.json. Chạy node docs/view-framework/registry.mjs 1f5a077ebde980fe537ba39856f3c7be05db01fc. Bộ ghi chỉ lưu đường dẫn tương đối của plugin và SHA-256 chuẩn hóa xuống dòng. Kiểm tra lại blob trong Git trước khi dùng bằng chứng. Đã tắt DB tạm.

100 tệp PHP nạp lúc khởi động, trong đó có 38 mục chưa rõ trước đây. Sáu PHP còn lại có loader theo điều kiện hoặc admin. Phân loại thêm 10 JS theo loader và thư viện. Còn assets/js/ajax.js, gift-product-functions.js, tgs-barcode-scanner.js, tgs-pos-lot-handler.js chưa có bằng chứng runtime. Một chú thích trong pos-mobile-flow.js không chứng minh gift-product-functions.js đang chạy. Không xóa tệp nào.

## CI dev · 245f32c7d352bd183dbc967940f520d03fa1a9e1

[GitHub Actions 49501246451](https://github.com/hoanganh8389/open-pos/actions/runs/49501246451) nhận push lên dev. Job check 152391984826 bị GitHub chặn trước bước đầu tiên vì tài khoản bị khóa do billing, package bị bỏ qua. Xác nhận bằng gh api repos/hoanganh8389/open-pos/check-runs/152391984826/annotations và actions/jobs/152391984826 (steps rỗng). Chờ chủ tài khoản xử lý thanh toán. Chưa nghiệm thu CI từ xa.

Windows cục bộ chạy build-release.ps1 trên bản sao workspace kèm dist hybrid. tar -tf kiểm tra 680 mục, đủ bootstrap và manifest, không có dashboard, docs/view-framework, Git hoặc mã nguồn React. SHA-256 của bản ZIP thử 8FEB6109352F77200CB3189533008CAF26BC4BD49220762C23BF973EFEC1AF1B.

## Đối soát POS-18 và cấu hình dev · 16/12/2026

Ca trong react/src/api/orders.test.ts gửi hai request đồng thời với cùng ID đơn, khóa và payload. Kỳ vọng hai phản hồi cùng đơn, đúng một replay và tồn giảm một lần. Các ca cùng tệp tiếp tục bao phủ đổi payload, mất phản hồi sau ghi, IN_PROGRESS, đổi chi nhánh và hết phiên. Chạy trên MSW.

Để nghiệm thu staging cần tenant thử được phép ghi, hai chi nhánh, một kho cho mỗi chi nhánh, một SKU thử có giá và thuế, người dùng bán hàng và người dùng đối soát chỉ đọc. Ghi lại ID đơn, khóa, mã yêu cầu, doc_ref, chi nhánh, kho, tổng tiền, giảm giá, thuế, đã thu và công nợ. So với chứng từ và ledger theo doc_ref, đối chiếu chênh lệch tồn trước và sau, kiểm tra số chứng từ và số bút toán sau replay. Thử hoàn và hủy trên cùng tập dữ liệu rồi đối chiếu bút toán đảo riêng. Giữ POS-18 BLOCKED đến khi có bằng chứng kết nối thật.

GitHub API báo dev protected=false và không có rule áp dụng vào lúc kiểm tra. Lượt 49501478530 thất bại trước khi runner chạy. Khi billing được xử lý, đề xuất required checks check và package cho PR vào main và xác nhận job trên dev. Chỉ chủ repo quyết định áp dụng branch protection.

## Truy vết bốn JS còn lại · 16/12/2026

| Tệp | Bằng chứng | Việc còn thiếu |
|---|---|---|
| assets/js/ajax.js | Không tìm thấy đường dẫn tệp trong nguồn đã theo dõi | Kiểm tra enqueue ngoài plugin và trình duyệt trên màn cũ |
| assets/js/gift-product-functions.js | Khai báo dạng đoạn phương thức để chèn vào pos-tailwind.js. Tìm thấy một chú thích trong pos-mobile-flow.js | Kiểm tra trình ghép file, bản phân phối và các trình tải bên ngoài |
| assets/js/tgs-barcode-scanner.js | TGSBarcodeScanner chỉ xuất hiện trong chính tệp ở assets/js | Kiểm thử camera iPhone trên các trang WordPress còn dùng |
| assets/js/tgs-pos-lot-handler.js | Không tìm thấy tải trực tiếp theo tên tệp trong mã đã theo dõi | Kiểm tra chọn lô ở trang POS cũ và plugin bên cạnh |

Giữ bốn mục ở UNKNOWN trong khi chưa có bằng chứng ngoài mã nguồn.

## Kiểm thử đợt đơn hàng và tồn kho

Nguồn f625648998da34f2d56aa5b4c5511fa459898e83, build f572004a8adf7fafe16cbf168c58e439ed5d69b3. npm run check đạt 1241/1241 ca và kiểm tra 305 module. npm run e2e -- --workers=3 đạt 52/52, gồm sắp xếp đơn bằng bàn phím trước khi lọc và mở chi tiết hoàn hàng. npm run e2e:wp đạt 1/1. npm run build:hybrid đạt, 132 mục manifest có asset tương ứng. Vite vẫn cảnh báo chunk lớn. WordPress REST 268/268 là mốc trước.

Ca sắp xếp tồn kiểm tra tăng, giảm, khôi phục thứ tự và tổng giữ nguyên. Ca gửi đơn đồng thời xác nhận một replay và trừ tồn một lần trên MSW. Chưa có kết quả staging cho POS-18. Không mở lại mục VERIFIED, không thay đổi điểm nghiệm thu.

Đóng ZIP từ Git archive của f572004a cùng dashboard cục bộ để thử bỏ qua khi đóng gói. tar -tf xác nhận 640 mục, có bootstrap và manifest, loại tài liệu dashboard và mã nguồn React.

## Wait for cart persistence before reload · 17/12/2026

Mốc mã và build 1f11ccfaa7ded07d217879a07f07e3401ebe8d22. Playwright waits for two persisted cart records and the active ID before navigating. Local integration snapshot 95a1e21a: TypeScript, ESLint, 310 modules, 1242 Vitest, 52 Playwright, 1 WP E2E, 268 WP REST, 203 PHP syntax checks, hybrid build and ZIP verified.

## Guard repeated shift submissions · 17/12/2026

Mốc mã và build 2843e72b2db11297e4dfc2366379b269623b590c. Playwright rapidly dispatches duplicate open and close clicks and checks one POST per operation. Local integration snapshot 95a1e21a: TypeScript, ESLint, 310 modules, 1242 Vitest, 52 Playwright, 1 WP E2E, 268 WP REST, 203 PHP syntax checks, hybrid build and ZIP verified.

## Reuse shared sorting in the stock ledger · 17/12/2026

Mốc mã và build 9c4d51bfe9b91c7b3908dcf144db1e374693cb12. Stock ledger tests check keyboard navigation, numeric order and totals. Local integration snapshot 95a1e21a: TypeScript, ESLint, 310 modules, 1242 Vitest, 52 Playwright, 1 WP E2E, 268 WP REST, 203 PHP syntax checks, hybrid build and ZIP verified.

## Separate report and promotion logic from feature UI · 17/12/2026

Mốc mã và build 75a301ee9d4a2f5f5d0ebb9862d0a2f5df18df6f. Architecture gate rejects reintroducing the report and promotion UI imports. Local integration snapshot 95a1e21a: TypeScript, ESLint, 310 modules, 1242 Vitest, 52 Playwright, 1 WP E2E, 268 WP REST, 203 PHP syntax checks, hybrid build and ZIP verified.

## Move cash fund adapters to the API layer · 17/12/2026

Mốc mã và build c65bedcddb9a4768fbba7e9b2ee4e754d6dc077f. Cash fund tests exercise WordPress and accounting adapters with existing contracts. Local integration snapshot 95a1e21a: TypeScript, ESLint, 310 modules, 1242 Vitest, 52 Playwright, 1 WP E2E, 268 WP REST, 203 PHP syntax checks, hybrid build and ZIP verified.

## Guard pending warehouse transfer confirmations · 17/12/2026

Mốc mã và build 0de8a8ac3aebe5a58288b0984d54e6d5b7aaeb12. Transfer tests verify one submit, Escape handling, recoverable errors and retry. Local integration snapshot 95a1e21a: TypeScript, ESLint, 310 modules, 1242 Vitest, 52 Playwright, 1 WP E2E, 268 WP REST, 203 PHP syntax checks, hybrid build and ZIP verified.

## Reconcile independent accounting exports offline · 17/12/2026

Mốc mã và build fed550db9a5cb4ddc0aa9a70e6c15be3e7695e8e. Node test covers duplicate documents and differences in tenant, warehouse, totals and inventory. Staging remains blocked. Local integration snapshot 95a1e21a: TypeScript, ESLint, 310 modules, 1242 Vitest, 52 Playwright, 1 WP E2E, 268 WP REST, 203 PHP syntax checks, hybrid build and ZIP verified.

## Trace unresolved legacy scripts from local HAR captures · 17/12/2026

Mốc mã và build 941453172c1cba70ea5fc881419efe01898480ab. Node test covers exact URLs and excludes unrelated plugin assets. UNKNOWN remains four. Local integration snapshot 95a1e21a: TypeScript, ESLint, 310 modules, 1242 Vitest, 52 Playwright, 1 WP E2E, 268 WP REST, 203 PHP syntax checks, hybrid build and ZIP verified.

## Gói tích hợp · 17/12/2026

Nguồn kiểm thử 95a1e21a khớp phạm vi mã nguồn trên dev sau PR 174–181. npm run check qua 1242/1242 Vitest, npm run e2e qua 52/52, npm run e2e:wp qua 1/1. Công cụ Node qua 7/7. Cú pháp PHP 203/203 và toàn bộ quy tắc giá đạt. ZIP 646 mục, manifest 134 mục. Giải nén ZIP vào WordPress multisite tạm và chạy 9 nhóm REST, tổng 268/268. Khôi phục thư mục plugin thử trước đó và tắt DB tạm. SHA-256 ZIP 6BE9AA71523C5773C923B81D5EC3505C420C30709198D873AABA25350F6692BC. Vite còn cảnh báo chunk lớn. Bundle tự sinh giữ nguyên byte, gồm khoảng trắng do trình build tạo.

## Publish verified POS hybrid distribution · 17/12/2026

Mốc mã và build 98890d2a322a814e7973045556b3bbe5036bd35a. The verified hybrid bundle is copied byte for byte from the local integration snapshot. Source comparison against dev passed. The archive was installed in disposable WordPress multisite for REST checks. Local integration snapshot 95a1e21a: TypeScript, ESLint, 310 modules, 1242 Vitest, 52 Playwright, 1 WP E2E, 268 WP REST, 203 PHP syntax checks, hybrid build and ZIP verified.

## Move offline boot storage into infrastructure · 17/12/2026

Mốc mã và build d018ca73d60addc3be58b57314cd4e208ffeef66. IndexedDB key, scope and fallback behavior are unchanged. Five targeted storage tests passed, and infrastructure can no longer import a feature. Local snapshot d018ca73: check 1242, Playwright 52, WP E2E 1, WP REST 268, hybrid manifest and ZIP passed. Vite produced a byte-identical tracked distribution.

## Move bootstrap and fallback into application state · 17/12/2026

Mốc mã và build bad8cbef58f673cd80097c44d7c630625fe08326. Bootstrap owns fallback state transitions at the application boundary. The architecture gate now rejects all API to feature imports. Local integration snapshot 6810ae08: TypeScript, ESLint, 312 modules, 1243 Vitest, 52 Playwright, WP E2E 1/1, WP REST 268/268, hybrid manifest and a 647-entry release ZIP verified.

## Keep the request ID on mismatched checkout responses · 17/12/2026

Mốc mã và build 212cb9442feb723b497653b0c251004f9fd6e4b1. A sanitized response Request ID survives the BAD_RESPONSE path without an additional submission. Local integration snapshot 6810ae08: TypeScript, ESLint, 312 modules, 1243 Vitest, 52 Playwright, WP E2E 1/1, WP REST 268/268, hybrid manifest and a 647-entry release ZIP verified.

## Reuse sort controls in the customer list · 17/12/2026

Mốc mã và build a1a83e36c92a183a3670ea4a5798d0f1d665401b. Customer list uses the shared sort header and displayed order flows into Excel. Playwright exercises keyboard sorting and customer details. Local integration snapshot 6810ae08: TypeScript, ESLint, 312 modules, 1243 Vitest, 52 Playwright, WP E2E 1/1, WP REST 268/268, hybrid manifest and a 647-entry release ZIP verified.

## Hybrid sau tách bootstrap · 17/12/2026

Bản kiểm thử 6810ae087ffde2ce391a999b0c3fc9bda5338a86 khớp mã dev sau PR 184–186. TypeScript và ESLint đạt. Architecture 312 module, 0 vòng và 124 thao tác API. Vitest 1243/1243, Playwright 52/52, WP E2E 1/1 và REST 268/268. Gói Windows 647 mục đã được cài thử. Kiểm tra manifest và tài sản đạt. SHA bundle e011203bbd05e0c65a0f97f15e55e4734360f68a. SHA-256 ZIP 28A3B115F312078264D57228248E4E7062A326F113D557B4B6F6CA1A2DCBEAC7.

GitHub Actions run 49993491652 báo không bắt đầu runner vì billing. POS-30 và POS-18 tiếp tục BLOCKED. Tỷ lệ nghiệm thu chưa đổi. Không loại bất kỳ tệp UNKNOWN nào theo kết quả kiểm tra tĩnh.

## Publish verified bootstrap and customer-grid hybrid bundle · 17/12/2026

Mốc mã và build 15f291ba40395284386e0e1cbacdb6b0bf7cab45. The hybrid assets are from the verified integration snapshot. Source comparison against dev and ZIP contents passed. Local integration snapshot 6810ae08: TypeScript, ESLint, 312 modules, 1243 Vitest, 52 Playwright, WP E2E 1/1, WP REST 268/268, hybrid manifest and a 647-entry release ZIP verified.

### Đợt kiểm thử chất lượng · 17/12/2026

Nguồn 14a71e52f1afe3f7295490dc8a1624240a1c2006. Old cash register bootstrap data is discarded when the branch or operator changes. Tests cover a late HTTP result, a late IndexedDB result and the current session. Local integration snapshot 047599cb: TypeScript, ESLint, architecture 312 modules, Vitest 1246, E2E React 53, WordPress shell E2E 1, WordPress REST 268, hybrid manifest and release ZIP passed. GitHub Actions runner remains blocked by account billing.

### Đợt kiểm thử chất lượng · 17/12/2026

Nguồn 7d76634b043d547d00d9c3ee870446819e01708d. Returns use shared sort controls and submit locks for lookup and Excel. The browser scenario scopes the assertion to the Returns table and continues through the original business flow. Local integration snapshot 047599cb: TypeScript, ESLint, architecture 312 modules, Vitest 1246, E2E React 53, WordPress shell E2E 1, WordPress REST 268, hybrid manifest and release ZIP passed. GitHub Actions runner remains blocked by account billing.

### Đợt kiểm thử chất lượng · 17/12/2026

Nguồn 0e79ed6fe90f47f6c3691c205120a04e7517db07. The canonical OpenAPI fingerprint catches schema and header drift. Ten standalone Node tests pass and are wired into CI. Local integration snapshot 047599cb: TypeScript, ESLint, architecture 312 modules, Vitest 1246, E2E React 53, WordPress shell E2E 1, WordPress REST 268, hybrid manifest and release ZIP passed. GitHub Actions runner remains blocked by account billing.

### Đợt kiểm thử chất lượng · 17/12/2026

Nguồn c563248cd6c9af7c273526fade2d31aa520a340f. Baseline browser test reproduces two POST requests with distinct keys. The fixed scenario sends one. Includes online payment, resend and fallback in the shared checkout lock. Local integration snapshot 047599cb: TypeScript, ESLint, architecture 312 modules, Vitest 1246, E2E React 53, WordPress shell E2E 1, WordPress REST 268, hybrid manifest and release ZIP passed. GitHub Actions runner remains blocked by account billing.

## Đợt chất lượng · 17/12/2026

Bản kiểm thử 047599cbd0d8c477c858ff3045c0eeeebf0cee22 khớp mã dev sau PR 191–194. Build hybrid 02143c8af83f941fde24273209756b9d5bbb8176. ZIP 647 mục, SHA-256 05B493A41A796463F19A8C5C2C3C2E357C3C83756C11329FE4A7736F0426EF30. npm run check gồm TypeScript, ESLint, 312 module, 124 thao tác API, fingerprint OpenAPI, Vitest 1246/1246. Playwright React 53/53, WP E2E 1/1, REST multisite 268/268 trên ZIP. 10 ca Node của schema, đối soát và truy vết đều đạt. PHP quy tắc giá đạt.

Baseline tái hiện trả bootstrap muộn ở 2 ca và gửi 2 POST chốt đơn với hai khóa riêng. Bản sửa qua các ca tương ứng. Tăng ARCH-2, ARCH-5, ARCH-7, ARCH-9 mỗi mục một điểm. ARCH-6 tăng hai điểm nhờ chặn gửi mua mới khi đã có attempt và áp dụng khóa đồng bộ cho xác nhận, gửi lại và bán dự phòng. Chưa có bằng chứng mới để thay đổi điểm POS hoặc cổng nghiệm thu. Staging và billing còn chặn.

## Phân trang dùng chung · 17/12/2026

Nguồn e85e22c32f294523077a146e40cb1aaa727e0aa6. 61 kiểm thử liên quan trước khi thêm 2 ca riêng cho Pagination. Toàn bộ TypeScript, ESLint, 313 module kiến trúc, kiểm tra 124 thao tác và fingerprint OpenAPI đạt. Vitest 1248/1248, E2E React 53/53, E2E vỏ WP 1/1, REST 268/268. Build hybrid và manifest 136 mục đạt. ZIP Windows 648 mục được cài trên WordPress cô lập và kiểm tra REST. ARCH-2 tăng một điểm cho việc thay ba nhóm điều khiển lặp bằng component chung. Các trạng thái nghiệm thu giữ nguyên.

## Luồng tải Excel · 17/12/2026

Nguồn 7295633dfa0c51d1245b58ef39af92a32d35b50c. Vitest 1250/1250 gồm khóa xuất lặp, thông báo dữ liệu rỗng và mở lại sau lỗi. Playwright React 56/56 gồm ba ca mở XLSX, đối chiếu đơn đã lọc và dòng tổng, số điện thoại ở dạng chữ, mã giao dịch và tổng tiền của trang đã chọn. TypeScript, ESLint, cổng kiến trúc, fingerprint OpenAPI, Playwright WP 1/1 và REST multisite 268/268 đạt. Build hybrid và manifest 137 mục đạt. ZIP 649 mục đã cài trong sandbox REST. ARCH-2 tăng 1 điểm cho luồng tải dùng chung đã kiểm chứng trên ba màn.

## Xuất Excel màn kho · 17/12/2026

Nguồn d8d2386511fe8b83ec09762c087285250bf0af65. Vitest 1250/1250. Playwright React 59/59 gồm ba ca mới mở XLSX, đối chiếu kỳ và tồn lũy kế của thẻ kho, mã hàng và tồn đầu/cuối của sổ kho, số phiếu và số lượng theo hướng và kỳ chuyển kho. TypeScript, ESLint, cổng kiến trúc, fingerprint OpenAPI, Playwright WP 1/1 và REST multisite 268/268 đạt. Build hybrid và manifest 137 mục đạt. ZIP 649 mục đã cài trong sandbox REST. ARCH-2 tăng 1 điểm cho luồng tải dùng chung đã kiểm chứng trên ba màn kho.

## Vòng đời lưu phiếu kho · 17/12/2026

Nguồn 2a061e07ae20e0c2bde233b9a50c48c4708609c4. 39/39 ca kho liên quan và Vitest đầy đủ 1250/1250. Hai ca tích hợp gửi hai sự kiện liên tiếp, chặn nút đóng trong lúc lưu, xử lý 422, giữ bản nháp, thử lại thành công và xác minh danh sách được làm mới. Playwright React 59/59. TypeScript, ESLint, cổng kiến trúc, fingerprint OpenAPI, Playwright WP 1/1 và REST multisite 268/268 đạt. Build hybrid và manifest 137 mục đạt. ZIP 649 mục đã cài trong sandbox REST. ARCH-2 tăng 1 điểm cho khóa lưu dùng chung đã kiểm chứng trên hai luồng ghi phiếu.

## Vòng đời lưu phiếu chuyển tiền · 17/12/2026

Nguồn a40f60f7602efa5b159258e5742db81e7bd3caac. 20/20 ca quỹ liên quan và Vitest đầy đủ 1250/1250. Ca tích hợp kiểm hai sự kiện sinh một POST, chặn đóng, xử lý 422 mà vẫn giữ số tiền, chi nhánh và diễn giải, thử lại thành công và làm mới danh sách cùng sổ quỹ. Playwright React 59/59. TypeScript, ESLint, cổng kiến trúc, fingerprint OpenAPI, Playwright WP 1/1 và REST multisite 268/268 đạt. Build hybrid và manifest 137 mục đạt. ZIP 649 mục đã cài trong sandbox REST. ARCH-2 giữ điểm sau khi mở rộng phạm vi khóa lưu đã kiểm chứng. PH-5 còn các tình huống đóng form bẩn và xung đột phiên bản.

## Ghi Sổ quỹ · 18/12/2026

Nguồn 7e6323b0befbf1c7f3b74c4aab00a3f1ccb594df. Vitest 20/20 ca quỹ liên quan và 1250/1250 đầy đủ. Ba luồng ghi kiểm số yêu cầu khi nhấn liên tiếp. Ghi thu tăng 300.000 đồng, xóa khoản chi tăng 150.000 đồng, đổi ngưỡng cảnh báo giữ nguyên số dư. Ca lỗi giữ dữ liệu để thử lại. TypeScript, ESLint, kiến trúc, fingerprint OpenAPI, Playwright React 59/59, WordPress 1/1, REST multisite 268/268, build hybrid, manifest và ZIP đạt. ARCH-6 tăng một điểm dựa trên kiểm thử khóa ghi và số dư. Đối soát staging còn chờ.

## Ranh giới bootstrap · 18/12/2026

Nguồn 563eb8d16ebb931cfe430911a648b867c518fdb9. 30/30 ca liên quan, 314 module, 0 chu trình, 124 thao tác API gốc và fingerprint OpenAPI. Một import kiểm chứng tạm thời API → Application State bị cổng từ chối. TypeScript, ESLint, Vitest 1250/1250, Playwright React 59/59, WordPress 1/1, REST multisite 268/268, build hybrid, manifest và ZIP đạt. ARCH-1 tăng một điểm cho việc bỏ phụ thuộc API → app. ARCH-3 tăng một điểm cho cổng import được kiểm chứng và lint bao phủ Application State.

## Hàng đợi script legacy · 18/12/2026

Nguồn 7809012d29e9b8c9fddb26567cf7f03a25f04754. Bộ nạp plugin trên WordPress multisite chạy 5/5 ca có đối chứng dương. Không có bốn URL script POS cần truy vết trong hàng đợi của các ca. Hai ca bộ đọc HAR đạt. TypeScript, ESLint, kiến trúc, OpenAPI, Vitest 1250/1250, Playwright 59/59, WordPress E2E 1/1, REST multisite 268/268, hybrid build và ZIP đạt. Bốn tệp vẫn UNKNOWN vì phạm vi này chỉ kiểm callback enqueue của plugin và phụ thuộc WordPress. Không loại bỏ tệp.

## Mạng trình duyệt khung hẹp · 18/12/2026

Nguồn b267b3898f08019f41ecd005010c2a3350793756. Ca WordPress E2E mới chạy ở 390 × 844, chọn quà thành công, có script POS tải được và không yêu cầu bốn URL legacy. Ba ca Node xác minh biên origin, số liệu đối chứng và đầu ra chỉ chứa số đếm. Cổng local đạt TypeScript, ESLint, kiến trúc, OpenAPI, Vitest 1250/1250, Playwright 59/59, WordPress E2E 2/2, loader WordPress 5/5, REST multisite 268/268, build hybrid và ZIP. Trình duyệt dùng vỏ WP giả lập. Không xóa tệp hoặc tăng điểm legacy.

## Xác minh gói phát hành và khôi phục · 18/12/2026

Nguồn e59e84c71732d269b3a2f27592566bbae3d86d8c. Ba ca kiểm tra ZIP đạt, gồm từ chối asset và chunk bị thiếu. Giải nén bản trước, cài bản mới trong thư mục thử nghiệm, khôi phục và đối chiếu từng hàm băm. Vitest 1250/1250, Playwright React 59/59, WordPress E2E 2/2, kiểm tra loader 5/5, REST multisite 268/268, hybrid build, manifest, ZIP và khôi phục bản trước.

## Tương thích route legacy · 18/12/2026

Nguồn 4a1fc0cfdac50713ebb7c0b58d2cb5de5a59a486. 13/13 ca PHP kiểm đủ 33 ánh xạ route và 12 đường chuyển hướng. Màn báo cáo mở đúng kỳ từ URL legacy, dùng bộ lọc đó để lấy đơn cũ trong ca hồi quy. Vitest 1251/1251, Playwright React 59/59, WordPress E2E 2/2, kiểm tra loader 5/5, REST multisite 268/268, hybrid build, manifest, ZIP và khôi phục bản trước.

## Phân vùng dữ liệu bootstrap · 18/12/2026

Nguồn 55fcb9bf52c5509163c27c8ba98b760f08f399d1. Khóa dữ liệu bootstrap trong bộ nhớ theo chi nhánh và người dùng. Checkout ghi dải số về đúng khóa phiên bắt đầu. Shift và Fallback làm mới truy vấn đang dùng. 59 ca liên quan kiểm quyền của người dùng cũ và mới cùng các luồng checkout, ca và bán dự phòng. Vitest 1252/1252, Playwright React 59/59, WordPress E2E 2/2, kiểm tra loader 5/5, REST multisite 268/268, hybrid build, manifest, ZIP và khôi phục bản trước.

## Khớp OpenAPI với điểm gọi POS · 18/12/2026

Nguồn 7f53992f0fcae69de3f1e131a2e3df59399261da. Thêm 10 thao tác theo caller, đồng bộ cấu trúc dự thảo hóa đơn và schema TypeScript. Cổng kiểm 42 điểm gọi trực tiếp, so phương thức và đường dẫn tham số. 4/4 ca Node hợp đồng và 53/53 ca chức năng liên quan đạt. Vitest 1252/1252, Playwright React 59/59, WordPress E2E 2/2, kiểm tra loader 5/5, REST multisite 268/268, hybrid build, manifest, ZIP và khôi phục bản trước.

## Mã yêu cầu xuyên REST WordPress · 18/12/2026

Nguồn 432574d726f81c5036e4189693e1e7284cceee70. 8 ca WordPress kiểm ID hợp lệ, lỗi AJAX, namespace và header đã có. Hai ca client kiểm giữ mã trên lỗi WordPress, kể cả phản hồi không đọc được, và loại ID sai định dạng. Vitest 1254/1254, Playwright React 59/59, WordPress E2E 2/2, kiểm tra loader 5/5, REST multisite 268/268, hybrid build, manifest, ZIP và khôi phục bản trước.

## Phân vùng bootstrap ngoại tuyến · 18/12/2026

Nguồn b4bee9f1069adee80131813abc406aa7f412c89c. Snapshot dùng chi nhánh, tài khoản kế toán và người dùng WordPress theo từng site. Khi tải lại trước lúc kết nối được Core, chỉ dùng bản cùng ngày của người dùng WordPress hiện tại. Snapshot cũ thiếu chủ sở hữu cần được thay bằng lần bootstrap trực tuyến đầu tiên sau nâng cấp. Ca Playwright mở khi mất mạng kiểm cả giỏ và chế độ dự phòng trong bản mock độc lập. Vitest 1255/1255, Playwright React 59/59, WordPress E2E 2/2, kiểm tra loader 5/5, REST multisite 268/268, hybrid build, manifest, ZIP và khôi phục bản trước.

## Phân vùng danh mục và tồn kho · 19/12/2026

Nguồn dc7f580da5c1f5c5d859a4cb42d921cfd0e6590c. Cache danh mục IndexedDB phân vùng theo site và chi nhánh. Tìm hàng và tồn kho cũng có khóa theo phạm vi; màn bán chỉ đọc tồn của chi nhánh hiện tại. Năm ca mới kiểm giá của hai chi nhánh cùng phiên bản, vô hiệu hóa đúng cache, hủy yêu cầu cũ và đổi chi nhánh trong khi tải. Ca Playwright offline có và chưa có cache đều đạt. TypeScript, ESLint, kiến trúc, OpenAPI, Vitest 1260/1260, Playwright React 59/59, E2E WP 2/2, REST multisite 268/268, build hybrid, ZIP và khôi phục đều đạt. ARCH-8 tăng 1 điểm cho việc tách dữ liệu của site và chi nhánh. Các bản lưu danh mục trước đây thiếu phạm vi cần tải mới một lần.

## Hàng đợi bán dự phòng · 19/12/2026

Nguồn 3b70f8f0731b5c4c2426c8edcfd974f099ea1dc0. Hàng đợi theo site và chi nhánh. Đơn mới gắn mã chi nhánh trước khi lưu và gửi. Khi đổi chi nhánh giữa một lượt gửi bù, đơn được xác nhận cập nhật vào hàng đợi gốc và lượt không gửi các đơn tiếp theo. Ca MSW xác minh khóa idempotency gốc, dữ liệu còn lại và hàng đợi cũ chưa có phạm vi được giữ để đối soát. 46 ca liên quan, Vitest 1263/1263, Playwright 59/59, WordPress E2E 2/2, REST multisite 268/268, build hybrid, ZIP và khôi phục đạt. ARCH-8 tăng 1 điểm do kiểm tra phạm vi gửi bù cục bộ.

## Đối soát đơn dự phòng cũ · 19/12/2026

Nguồn 520074222078bcfddf2f04d7de2beab8bd8d28ce. 5/5 ca CLI và hàm thuần kiểm đơn đã ghi sổ, chờ, thiếu, trùng và sai tenant, chi nhánh, ngày hoặc tiền. CLI chỉ đọc và không in thông tin khách, khóa idempotency hoặc ID đơn. Tổng bộ Node 17/17. Vitest 1263/1263, E2E React 59/59, WordPress 2/2, REST 268/268, build, ZIP và khôi phục đạt. Điểm giữ nguyên vì chưa đối soát chứng từ thật trên staging.

## Diễn tập đối soát bán dự phòng · 21/12/2026

Nguồn 91698cfea4dabec8c48b842d8c89418f149c2c7c. Ca after-sale.spec.ts chạy đủ ba nguồn trong sandbox giả lập và so khóa idempotency của yêu cầu gửi bù với hàng đợi. Vitest 1263/1263, E2E React 59/59, WordPress E2E 2/2, REST 268/268, build hybrid, ZIP và khôi phục đạt. POS-18 vẫn BLOCKED do chưa có chứng từ thật. Điểm giữ 78.

## Liên kết báo cáo legacy · 21/12/2026

Nguồn 419e0c30f249df7f0945faf3014a114252631ea7. Năm màn dùng cùng cơ chế đọc kỳ từ URL. Bốn ca Playwright xác minh kỳ trên giao diện và kỳ truy vấn hoặc dòng theo ngày. Ca lịch sử khách xác minh lọc số điện thoại và kỳ mặc định 92 ngày theo hợp đồng API. PHP 25/25 kiểm ánh xạ và chuyển hướng. 36 ca báo cáo, Vitest 1264/1264, E2E React 63/63, WordPress E2E 2/2, REST 268/268, build, ZIP và rollback đạt. ARCH-3 tăng một điểm cho việc dùng chung xử lý route và bằng chứng hồi quy nhiều màn. Không bỏ tệp legacy.

## Liên kết Sổ kho và Thẻ kho · 21/12/2026

Nguồn ce4e9dca137b573c54a8c09af6998b9d8382f49b. Sổ kho và Thẻ kho đọc cùng tham số kỳ như nhóm báo cáo. Mở mã từ Sổ kho giữ kỳ trên trình duyệt và trong tab POS. URL trực tiếp ưu tiên SKU được chỉ định. Hai ca E2E đối chiếu truy vấn chi tiết, phiếu nhập xuất và tồn cuối. PHP 28/28, Vitest 1264/1264, E2E React 65/65, WordPress E2E 2/2, REST 268/268, ZIP và rollback đạt. Không bỏ tệp legacy.

## Liên kết phiếu chuyển tiền và đề nghị điều chuyển · 21/12/2026

Nguồn 328d55633d7755c50c7207781cfd0e54832aa6b0. React đọc tham số mở phiếu qua router, từ chối mã sửa sai định dạng và hỗ trợ UUID ở bộ chuyển đổi Accounting Core. Kiểm thử adapter xác nhận UUID truy vấn đúng chứng từ. E2E trình duyệt mở đúng phiếu từ hai link số legacy. Vitest 1271/1271, E2E React 67/67, WordPress E2E 2/2, REST 268/268, ZIP và rollback đạt.

## Bộ lọc từ liên kết mở trong tab POS · 21/12/2026

Nguồn 814f8593793a99451d61b91f4ec4239aecece4d3. Tab giữ bộ lọc được hỗ trợ khi mở link legacy vào năm báo cáo, Sổ kho và Thẻ kho. Hai kỳ khác nhau mở tab riêng và cùng bộ lọc dùng lại tab. Ca tích hợp vào PageTabHost xác nhận Thẻ kho dùng đúng SKU, kỳ và chứng từ của URL tab ngay cả khi URL màn bán có bộ lọc khác. Vitest 1273/1273, React E2E 67/67, WordPress E2E 2/2, REST 268/268, ZIP và rollback đạt.

## Vòng đời sửa phiếu chuyển tiền trong tab POS · 21/12/2026

Nguồn 2b106dbb9c0dd0802c63bde999d9299edd6b880b. Link có edit_ct_id mở tab đúng chứng từ số hoặc UUID. Ca tích hợp xác nhận UUID trong tab ưu tiên tham số URL màn bán và khi lưu chỉ đóng tab đang sửa, giữ tab tạo mới và chuyển sang danh sách. Vitest 1274/1274, React E2E 67/67, WordPress E2E 2/2, REST 268/268, ZIP và rollback đạt.

## Bộ lọc và tệp Excel báo cáo điều chuyển · 21/12/2026

Nguồn 836392f354bd7ee4fe774cd5b3f2e571fd5d4e9e. Link báo cáo khôi phục kỳ, hướng và trạng thái trong URL màn độc lập và khi mở tab. Hai ca targeted xác nhận đúng phiếu, chi nhánh đối ứng, trạng thái và thành tiền. Playwright mở workbook tải về và kiểm tra dữ liệu khớp bảng. Vitest 1275/1275, React E2E 68/68, WordPress E2E 2/2, REST 268/268, ZIP và rollback đạt.

## Loại tài nguyên báo cáo legacy · 21/12/2026

Nguồn 88026e7025d10073d7774019a3ce40ad0fa0b679. Ba script ứng viên cùng CSS dùng chung được gỡ sau khi xác minh mẫu PHP cũ đã được thay bằng React và các enqueue là consumer duy nhất được theo dõi. Chuyển hướng và tham số vẫn hoạt động. PHP route 32/32, Vitest 1275/1275, React E2E 68/68, WordPress E2E 2/2, REST 268/268, ZIP và rollback đạt. ARCH-4 tăng 0.3/10 theo 3/103 ứng viên đã loại và xác minh, làm tròn một chữ số thập phân.

## Ranh giới core và lớp lưu trữ · 21/12/2026

Nguồn 7fea43bae7b75e144b9d797eefd67fdac623edc5. Bộ trình bày phiếu chuyển sang feature receipt, IndexedDB sang infrastructure giữ nguyên tên, schema và version. Cổng kiến trúc kiểm tra import runtime và type-only, xác nhận 318 module, 0 vòng và 124 thao tác API baseline. Canary import type sai layer thất bại đúng yêu cầu. Targeted 33 ca persistence và 30 ca receipt/voucher đạt. Vitest 1275, Playwright 68, WordPress E2E 2, REST 268, ZIP và rollback đạt. ARCH-1 tăng 9 lên 10 nhờ khép được ranh giới import tĩnh.

## Đăng ký WordPress REST đối chiếu OpenAPI · 21/12/2026

Nguồn c361619029e117878f31825e4324f2f0eb16bedb. Cổng mới chạy trực tiếp các hàm đăng ký PHP, kiểm 84/84 thao tác WordPress và 88 đăng ký cụ thể, gồm năm biến thể điều chuyển. Canary đổi route notes trả lỗi đúng mục bị thiếu. CI khai báo bước kiểm tra mới, runner từ xa còn bị chặn. Full local Vitest 1275, React E2E 68, WordPress E2E 2, REST 268, ZIP và rollback. ARCH-5 tăng 12 lên 13 nhờ kiểm hợp đồng phương thức và đường dẫn qua đăng ký thực.

## Đối chiếu đăng ký WordPress REST · 2026-12-22

Nguồn c361619029e117878f31825e4324f2f0eb16bedb. Chạy các hàm đăng ký PHP với bộ thu CLI, xác minh 84 thao tác WordPress trong OpenAPI tương ứng 88 đăng ký cụ thể. Canary mất route notes thất bại đúng lý do. Full local Vitest 1275, Playwright React 68, WordPress E2E 2, REST multisite 268, trace 8, ZIP và rollback đạt. ARCH-5 tăng 12 lên 13. GitHub Actions còn chặn do billing.

## Retire the unreachable PHP touch checkout renderer · 2026-12-22

Nguồn 675be92753a3373deba77fdd1908a5389936b898. Remove 20 PHP templates after the only root caller was removed. Keep mobile settings, theme hooks and the React checkout. PHP route parity passed 35/35 including direct and embedded checkout navigation. Vitest 1275, React E2E 68, WordPress E2E 2, REST 268, trace 8, ZIP và rollback đạt.

## Enforce stricter checks in the POS TypeScript workspace · 2026-12-22

Nguồn f6435ee2de29cb3030543ca5ed70a82084a87df6. Three TypeScript checks caught 19 diagnostics. Fixes preserve notification and response behavior. Targeted verification covered 245 cases. Vitest 1275, React E2E 68, WordPress E2E 2, REST 268, trace 8, ZIP và rollback đạt.

## Complete the WordPress invoice API contract · 2026-12-22

Nguồn 5102dc991b6ba6d79469f3d690f84a59adc0e6c6. Document review, email, issue and retry. The client uses generated types. The registration gate covered 88 documented operations and 92 concrete registrations. Vitest 1275, React E2E 68, WordPress E2E 2, REST 268, trace 8, ZIP và rollback đạt.

## Retire the obsolete PHP checkout scripts · 2026-12-22

Nguồn 10d93e63ff07ed66e7fe1b9deaaf8de77c586204. Remove 19 scripts whose only loader was the retired checkout PHP. Preserve shared assets and legacy fixtures. Browser checkout, promotions and after-sale passed 19 cases. The WordPress shell asserts the retired scripts are absent. Vitest 1275, React E2E 68, WordPress E2E 2, REST 268, trace 8, ZIP và rollback đạt.

## Isolate offline promotion state by WordPress site and branch · 2026-12-22

Nguồn c334a83484e50e02ea1969271b22b62f283ba6d7. Scope cached results and policy snapshots by site and branch in memory and IndexedDB. Tests cover reload, wrong dates and separate site and branch combinations. Real staging signoff is pending. Vitest 1276, React E2E 68, WordPress E2E 2, REST 268, trace 8, ZIP và rollback đạt.

## Retire assets for migrated warehouse screens · 2026-12-22

Nguồn fbf2d0ea6f6d9270c329142e5442f835e66183a9. Remove four superseded stock and internal transfer scripts and the Stock Max stylesheet. The React views, REST handlers and shared assets remain. PHP route and multisite loader checks cover the old links and the retired scripts. Vitest 1276, React E2E 68, WordPress E2E 2, REST 268, trace 8, ZIP và rollback đạt.

## Retire assets for migrated backoffice screens · 2026-12-22

Nguồn e04497e7aba48cd8239e72f664a1a02abe2f3f79. Remove seven scripts and a payment stylesheet whose historical PHP loaders were retired. React ledger, payment and backoffice routes and WordPress handlers remain. Loader expected shared resources were verified. Vitest 1276, React E2E 68, WordPress E2E 2, REST 268, trace 8, ZIP và rollback đạt.

## Retire the orphaned PHP checkout splash · 2026-12-22

Nguồn f288c4875bdc3562ad738101dcc7fe6159c82252. Remove three PHP splash files after confirming checkout used their only runtime loader. Active shop themes remain in place. Seasonal shop theme integration passed 20 cases in WordPress. Vitest 1276, React E2E 68, WordPress E2E 2, REST 268, trace 8, ZIP và rollback đạt.

## Keep retired checkout fixture inputs in Git history · 2026-12-22

Nguồn db73068f4c9161a3c42a969988322541beeb9045. Retire eight checkout scripts after tracing remaining consumers. The two fixture generators retain the pinned historical source and regenerate 1,000 cases byte-identically. The fixture and split suites passed 417 tests. Vitest 1276, React E2E 68, WordPress E2E 2, REST 268, trace 8, ZIP và rollback đạt.

## Vòng đời thu nợ từng đơn · 2026-12-22

Nguồn a8be5ac8a1a62570f0ae4ed9f81ca805a870d9b0. Khoá đồng bộ ngăn hai lần submit cùng lượt render. Trong khi ghi, hộp không đóng được qua Escape hoặc Huỷ và khoá trường nhập. Sau lỗi, thử lại dùng cùng collectionId. Ca kiểm thử xác nhận gửi đúng đơn, chi nhánh và số tiền. Vitest 1278/1278, React E2E 68/68, WordPress E2E 2/2, REST 268/268, hybrid ZIP và rollback đạt. POS-24 tăng từ 3 lên 4.

## Mã truy vết WordPress REST · 2026-12-22

Nguồn 35385e7098decccfc85802c89f7988875800359b. Các yêu cầu cùng origin mang mã riêng khi trình duyệt hỗ trợ UUID. Client giữ mã đã gửi khi mất phản hồi hoặc header sai và ưu tiên mã hợp lệ từ server. Abort giữ nguyên. Targeted Vitest 13/13, trace PHP 8/8, full Vitest 1281/1281, React E2E 68/68, WordPress E2E 2/2, multisite REST 268/268, ZIP và rollback đạt. Cần trace xuyên bridge và Accounting Core để đóng POS-27.

## Kiểm tra release từ Git archive · 2026-12-22

Nguồn 7cd30476d268cee996058eb32cc060a5b28cd2cf. Runner giải nén commit ra thư mục riêng, cài dependency sạch, chạy 1281 Vitest, 68 React E2E, 2 WordPress E2E, cổng hợp đồng 88 thao tác, kiểm release và rollback với ZIP trước. Bản ZIP từ runner đạt 268 REST multisite và 8 trace WordPress. GitHub Actions tiếp tục chặn do billing.

## Gộp main vào dev · 2026-12-22

Nguồn c70593b77972a0baa5651404f1a29700ff76dc9c (merge origin/main 46412c83 vào dev e3e28c51, nhánh feat/pos-dong-bo-main-vao-dev, worktree riêng, chưa đẩy). Chủ chốt 22/12: gộp main trước, logic bán của main thắng ở tệp đường bán (I-0), kho / quỹ giữ tính năng main + component dùng chung của dev, dist dựng lại bằng build:hybrid.

Xung đột nguồn 8 tệp: useCheckout.ts, SaleScreen.tsx (main thắng: NT-BH-129 ship = 0 / invoiceHold tắt, NT-BH-133 khách bắt buộc; dev giữ useSubmitGuard, bootstrap theo chi nhánh, fallbackStore ở application/; chỉ thêm `void` trước toast, không đổi hành vi), StockLedgerPage, StockReportPage, StockCardPage, TransferRequestFormPage, AdjustmentExportPage, CashFundPage.test (gộp cả hai). react/dist không gộp tay.

Lỗi lần chạy đầu và cách xử lý (không nới kiểm thử):
- tsc 1 lỗi TS7030 ở dòng NT-BH-133 của main (`return toast.error`) — đổi `return void` như mọi dòng khác của dev.
- ESLint 2 lỗi react-refresh ở ChonLo.tsx (NT-BH-131, main) — bỏ export hai hàm chỉ dùng nội bộ.
- contract:check đỏ vì main thêm excludedItemIds tuỳ chọn vào OpenAPI (a839c0b5, NT-BH-129) — cập nhật vân tay sau khi soát diff.
- Vitest 4/1308 đỏ, Playwright 9/68 đỏ: test dev kiểm ô ngày dạng YYYY-MM-DD trong khi main đổi ô ngày dùng chung sang dd/mm/yyyy (9c0e18c3); ô khách chỉ hiện SĐT, tên ở title (33f2b957); màn bán ẩn Chuyển khoản khi có QR (6c4c9c6e). Ba thay đổi là chủ ý của main và chính main chưa sửa e2e tương ứng. Đổi kỳ vọng theo hành vi mới, vẫn kiểm yêu cầu API gửi YYYY-MM-DD; câu hỏi lại của Chuyển khoản chuyển sang SplitDialog.test.tsx (thêm 1 ca).

| Lệnh | Kết quả |
|---|---|
| npm ci (worktree riêng) | 545 gói |
| npm run check | tsc, ESLint đạt; architecture 324 module, 0 vòng, 124 thao tác; OpenAPI khớp, 43 lời gọi có tài liệu; Vitest 1309/1309 trong 153 tệp |
| node scripts/check-wp-rest-contract.mjs php | 88 thao tác có tài liệu khớp 92 đăng ký |
| node --test (4 bộ công cụ CI) | 17/17 |
| php -n tests/test-price-rules.php · test-legacy-route-parity.php | tất cả đạt · 38/38 |
| php -l toàn bộ PHP tracked | 186/186 không lỗi |
| npm run e2e -- --workers=4 (Edge) | 68/68 |
| npm run e2e:wp | 2/2 |
| npm run build:hybrid | đạt, 142 mục manifest; còn cảnh báo chunk lớn. dist tạo lại từ git archive trùng byte với dist đã commit |
| tools/Invoke-PosLocalChecks.ps1 (PreviousArchive = ZIP dựng từ e3e28c51) | toàn bộ cổng trên đạt trên bản git archive c70593b7; Test-PosRelease.Tests 3/3; ZIP 595 mục, 142 mục Vite; rollback khôi phục 550 tệp; SHA-256 91C06EC3A944DBE9C32D7210F99A1138D128712D0BDF7E73B8037B1004D0DD03 |
| REST multisite trên WP tạm + MariaDB 10.11.18 tạm (cổng 33987, DB riêng, chặn HTTP ngoài, tắt cron) | 9 nhóm 268/268 (18, 21, 23, 51, 2, 34, 46, 32, 41) |
| test-bridge-trace-rest · test-legacy-script-loader · test-hieu-ung-dip-le | 8/8 · 5/5 · 20/20 |
| test-phieu-chuyen-tien-theo-shop · test-hang-rao-cau-join (mới của main) | 10/10 · 14/14 |

Tính năng main kiểm lại sau gộp (Vitest theo tệp): NT-BH-129 EinvoiceDialog 16/16, autoOpen 2/2, TaxStatusThaoTac 10/10, SalePaymentSummary 3/3; NT-BH-131 ChonLo 2/2, TransferRequestFormPage 27/27; NT-BH-133 khachBatBuoc 5/5; đơn online online.test 13/13; QR / chuyển khoản payMethod 8/8, SplitDialog 1/1, e2e split 4/4; ô ngày dd/mm/yyyy date.test 8/8, CashFundPage 6/6, báo cáo 4/4 + 3/3 + 8/8; tồn theo kho khoTheoKho 6/6, khoTonXuat 15/15, khoChuyen 15/15, flow 5/5; phiếu chuyển tiền: Vitest quỹ 26/26 + PHP 10/10.

Sau khi chạy: trả thư mục plugin cũ của WP tạm, tắt MariaDB tạm. Không chạy trên CSDL site thật. Chưa gọi lại deactivate / activate toàn mạng với ZIP mới. GitHub Actions vẫn chặn do billing. Accounting local (localhost:8088) chưa dùng trong lượt này.
