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

Bài kiểm PHP cần host `.local`, plugin bên cạnh, tham số, hằng wp-config hoặc phiếu mẫu (11 bài ghi "đỏ có từ trước" ở #332): điều kiện và lệnh ở [TEST-CAN-MOI-TRUONG.md](TEST-CAN-MOI-TRUONG.md).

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

## Tích hợp đợt 1 · 22/12/2026 · feat/pos-tich-hop-framework-dot1

Mã đã kiểm b830d719ca642efd8d7a09334b0c8d2a7941291b (worktree riêng, chưa đẩy). Gốc 733c68b3 (feat/pos-dong-bo-main-vao-dev). origin/main 46412c83 và origin/dev e3e28c51 không đổi sau git fetch nên không gộp thêm. Gộp --no-ff 4 nhánh theo thứ tự, không có xung đột (dist chỉ nhánh giao diện đổi; package.json, ci.yml, Invoke-PosLocalChecks.ps1, check-architecture.mjs gộp tự động):

| Nhánh | Đầu nhánh | Commit gộp |
|---|---|---|
| feat/pos-legacy-js-retire | 3f811900 | ab6fb8e4 |
| feat/pos-rule-gate-checks | 02504bf3 | 546d3ab8 |
| feat/pos-security-local-staging | 63a1ceba | 66cab1a1 |
| feat/pos-ui-lifecycle-views | 21a24796 | 77d0af32 |

Sửa sau gộp:
- 7731babb · Vitest: 4 test (PaymentTransactionsPage, CategorySalesPage, DailySalesPage) chạm mốc 5 s khi cả bộ chạy song song. Nguyên nhân đo được: cột "Danh mục" vẽ ~577 nhóm của danh mục giả 7.626 mã; getAllByRole trên ~700 ô. Thêm `trimCatalog()` ở testFixtures (danh mục giả còn 2 mã test dùng, cây 3 nút), đếm dòng / liên kết trong bảng bằng truy vấn DOM và thêm assert đủ 50 liên kết. Không nâng testTimeout; bỏ timeout 15 s riêng của CategorySalesPage. Ca nặng nhất 4.104 ms → 182 ms (chạy riêng), PaymentTransactions 1.770 ms → 508 ms.
- f3032faf · Cổng trên bản tích hợp: GATE-4 phát hiện MỚI `tests/security-matrix-router.php` vào ZIP và chạy được khi gọi thẳng qua web → thêm `if (PHP_SAPI !== 'cli-server') exit;`. RULE-8 báo 2 mục baseline đã hết (pos-order-recon.js, pos-shift-close.js đã gỡ) → gỡ 2 mục khỏi baseline.json. Không thêm mục baseline nào.
- b830d719 · FRAMEWORK.md bỏ câu cũ "hooks vẫn phụ thuộc features" (PH-3).

| Lệnh | Kết quả |
|---|---|
| npm ci (worktree D:\wt-pos-integration) | đạt |
| npm run check ×3 liên tiếp trên 7731babb | 3/3 xanh: tsc, ESLint, architecture (326 module, 0 vòng, canary 5/5), contract (43 call site), Vitest 165 tệp 1490/1490, không timeout. Lần 3 chạy cùng lúc với npm run gates và gates:test |
| npm run check trong Invoke-PosLocalChecks (b830d719, 3 lượt) | 3/3 xanh, 1490/1490 |
| npm run gates (PHP 8.2.29) | trước sửa 16/18 (RULE-8 2 mục hết hạn, GATE-4 1 mới); sau f3032faf 18/18 |
| npm run gates:test | 24/24 |
| node --test (check-api-contract, reconcile-pos, reconcile-fallback, trace-legacy-scripts, gates, check-architecture) | 46/46 |
| node scripts/check-wp-rest-contract.mjs php | 88 thao tác có tài liệu khớp 92 đăng ký |
| php -l toàn bộ PHP tracked | 191/191 không lỗi |
| php -n test-price-rules.php · test-legacy-route-parity.php | 11 PASS 0 FAIL · 56/56 |
| E2E_PORT=5291 playwright --workers=3 (Edge) lần 1 | 178/180: /qr-config và /internal-transfers khổ 390 trang trắng, không có h1 sau 30 s (chạy lúc MariaDB tạm khởi động và gates chạy song song). Chạy lại riêng 2 test × 3: 6/6 |
| E2E_PORT=5293 lần 2 | 180/180 |
| Invoke-PosLocalChecks lượt 1 (733c68b3 làm bản trước) | dừng ở Playwright 179/180: /stock-max-existing khổ 1366 trang trắng. Ghi POS-TEST-05 |
| Invoke-PosLocalChecks lượt 2 | Playwright 180/180, e2e:wp 3/3, build:hybrid đạt; dừng ở build-release.ps1 vì đường dẫn thư mục ra quá dài (MAX_PATH khi xoá thư mục tạm), không phải lỗi mã |
| Invoke-PosLocalChecks lượt 3 (thư mục ra C:\…\Temp\pli-b830) | ĐẠT TOÀN BỘ: check 1490/1490, node --test 5 + 41, gates 18/18, wp-rest-contract, giá, parity 56/56, Playwright 180/180, e2e:wp 3/3, build:hybrid, Test-PosRelease.Tests 3/3, Archive verified 142 Vite entries, Rollback verified 553 tệp, GATE-5 trên ZIP (556 mục) 1/1. SHA-256 ZIP 8D785377944793174F8620230B6105AA10920610889ECB45CB823EAE17FB54EA |
| npm run e2e:wp (worktree) | 3/3 |
| npm run build:hybrid (worktree) | đạt; git status sạch, dist trùng byte với dist đã commit; manifest 142 mục, 143 tham chiếu tệp, 0 thiếu |
| WP multisite tạm (pos-ci-f4e5f9c7, MariaDB 10.11.18 tạm cổng 33987, 3 site, chặn HTTP ngoài, tắt cron) · cài ZIP 733c68b3, `test-plugin-lifecycle.php snapshot`, cài đè ZIP tích hợp, `compare` | 7/7 (139 bảng, giữ số dòng, 0 tuỳ chọn mới) |
| `test-plugin-lifecycle.php cycle` | 17/17 |
| 9 bộ REST trên ZIP tích hợp | 268/268: thiết lập 41, quỹ 46, backoffice 23, đề nghị 51, einvoice-thao-tác 2, ketoan-orders 21, kho-chuyển 34, kho-tồn-xuất 32, react-backoffice 18 |
| bridge-trace-rest · legacy-script-loader · hiệu-ứng-dịp-lễ · phiếu-chuyển-tiền-theo-shop · hàng-rào-cầu-join · header-menu | 8/8 · 6/6 · 20/20 · 10/10 · 14/14 · 9/9 |
| `POS_SECURITY_DISPOSABLE=1 test-security-matrix.php` qua 6 máy `php -S` + router | 1142 đạt, 0 lỗi. KNOWN SEC-01/02/03 mỗi mục 199 endpoint, SEC-04 10, SEC-05 3 (như nhánh bảo mật) |

Sau khi chạy: tắt 6 máy php -S, trả thư mục plugin và CSDL phase_test của WP tạm về bản sao trước lượt (177 bảng, 0 người dùng sec_*), tắt MariaDB tạm. Không đụng CSDL site thật, không đụng kế toán docker 8088. Không chạy lại local-staging kế toán trên bản tích hợp: bằng chứng đối soát vẫn là của nhánh bảo mật (b821434e), không dùng để nâng trạng thái. GitHub Actions vẫn bị khoá do billing.

Phát hiện mới trên bản tích hợp:
- GATE-4 router ma trận bảo mật (đã sửa ở f3032faf).
- POS-TEST-05: Playwright khổ màn thỉnh thoảng ra trang trắng 1 route / lượt khi máy tải (3 lần trong 5 lượt đầy đủ, route khác nhau, chạy lại riêng đều đạt). Chưa rõ nguyên nhân (MSW service worker hay tải chunk Vite dev). Không nới chờ.
- GATE-1: khi ghi POS-SEC-08 (lỗi bán chéo chi nhánh của module pos kế toán) vào bảng P0 của REGRESSIONS.md, cổng báo phát hiện mới vì chưa có test tái hiện trong repo này. Không thêm vào baseline; chờ chủ quyết (test ở repo kế toán, hoặc chủ duyệt ghi baseline).


### Bằng chứng nhánh · Cổng RULE / GATE tự động (nhánh feat/pos-rule-gate-checks)

Chép nguyên từ pending/rule-gate.md lúc tích hợp. Số liệu dưới là của nhánh trước khi gộp; trạng thái "đề xuất" đã được xét lại trên bản tích hợp (ACCEPTANCE-CHECKLIST.md).

Nhánh `feat/pos-rule-gate-checks` (gốc `feat/pos-dong-bo-main-vao-dev` 733c68b3). Mã cổng ở commit **56a758f10c97474fc6926f7c70277ce70729e410**.
Tệp này chỉ đề xuất. ACCEPTANCE-CHECKLIST / PROGRESS / CHANGELOG / VALIDATION do bước tích hợp cập nhật.

#### Cách chạy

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

#### Kết quả chạy thật (22/12, máy local, PHP 8.2.29, Node 24.20)

- `npm run gates`: **18/18 PASS** so với baseline (221 mục ban đầu, còn 215 sau khi test hoá đơn phủ 6 điểm gọi).
- `npm run gates:test`: **24/24 pass**.
- `npm run gates -- --suite`: 19/20. GATE-8 đỏ vì Vitest timeout 5 s ở 1 đến 4 test báo cáo (`DailySalesPage`, `CategorySalesPage`, `PaymentTransactionsPage`) khi máy đang tải (10 tiến trình node của agent khác). Chạy riêng 3 tệp đó: 10/10 pass. Chạy đủ với `--testTimeout=20000`: **154 tệp, 1312/1312 pass**.
- `npm run check`: typecheck, lint, architecture (324 module, 0 vòng), contract (43 call site) đều đạt. Bước test dính cùng timeout trên.
- `node --test` bộ công cụ + canary: 41/41. `check-wp-rest-contract.mjs`: 88 thao tác khớp 92 đăng ký. `test-price-rules.php`: tất cả PASS. `test-legacy-route-parity.php`: 38 PASS 0 FAIL. `php -l` các tệp PHP đã sửa: sạch.
- GATE-5 trên ZIP dựng bằng `build-release.ps1` (555 mục): chỉ thấy lại JWT hết hạn của GATE-5-F1.
- CI GitHub: 5 lần chạy gần nhất đều `failure` với 0 bước, chú thích "The job was not started because your account is locked due to a billing issue". Chưa chạy được cổng mới trên runner.
- Không chạy Playwright (không đổi UI) và không chạy bộ REST multisite (agent khác đang dùng).

#### Từng mục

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

#### Phát hiện

Mức độ: critical > high > medium > low. Mọi phát hiện có trong `react/scripts/gates/baseline.json` cùng mã và lý do. Thêm mới hoặc tăng số thì cổng đỏ.

| Mã | Mức | Vị trí | Mô tả | Hành động |
|---|---|---|---|---|
| RULE-1-F1 | low | react/packages/pos-core/src/promo/engine.ts:381 | `unitKey` riêng, cùng logic `units.ts` | Dùng chung khi sửa engine |
| RULE-1-F2 | medium | 11 tệp (cartLogic.ts:156, pricing.ts:196, promoTable.ts:148, QrDialog.tsx:163, khoKetoan.ts:20…) | `Math.round` ở module tiền ngoài core | Rà từng chỗ. Đường bán thì PR riêng (I-0) |
| RULE-1-F3 | medium | functions/class-tgs-pos-price-list.php ↔ pos-core/src/units.ts | Giá theo ĐVT có ở PHP và TS, chưa có fixture đối chiếu chéo | Sinh kết quả từ PHP như `scripts/spike-thue`, assert trong Vitest |
| RULE-2-F1 | medium | api/auth.ts:36, customerGateway.ts:70 (2), einvoice.ts:82 (4), qrGateway.ts:36, application/fallbackStore.ts:86 | `fetch` trực tiếp, bỏ qua client chuẩn | Đường bán, không sửa ở đây. Gom về `wpRest()` bằng PR riêng |
| RULE-3-F1 | low | features/online/OnlineOrdersPage.tsx:358 | `Card` cục bộ trùng components/ui/card | Dùng card chung |
| RULE-3-F2 | low | features/stock/StockOthersDialog.tsx:33 | `<table>` thô | Dùng bảng chung |
| RULE-4-F1 | high | app/router.tsx:7 (`/dev/api`), main.tsx:24 (MSW) | Bản hybrid đóng gói MSW và trang dev | **Đã đóng 23/12** (feat/pos-ban-bo-msw-sec09): hai mục baseline gỡ, chuyển sang config.approvedPrivateImports kiểu `clean-dist` (chỉ hiệu lực khi react/dist và ZIP sạch MSW — RULE-4 tự quét). Xem mục "Bỏ MSW khỏi bản hybrid và gỡ check_payment_status · 23/12" |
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

#### Giới hạn của các cổng

- Phân tích tĩnh. Include PHP động được khai tay ở `config.json` (`dynamicIncludes`). RULE-7 đối chiếu thêm với `runtime.json`.
- RULE-10 ghép theo tham chiếu (import + tên hàm, hoặc route bị chặn trong e2e), chưa phải coverage. Test chỉ mock module vẫn có thể được tính.
- GATE-4 đi theo chuỗi gọi hàm tới độ sâu 4 trong plugin. Lớp ngoài plugin (TGS_POS_Permission nằm trong plugin nên được tính) không theo được.
- GATE-7 chỉ phát hiện việc gỡ kể từ ảnh chụp 22/12.
- Khi chạy từ `git archive` (Invoke-PosLocalChecks) không có `.git`: cổng duyệt cây thư mục và GATE-11 bỏ kiểm tổ tiên SHA.

### Bằng chứng nhánh · Lô JS legacy và PH-3 (nhánh feat/pos-legacy-js-retire)

Chép nguyên từ pending/legacy.md lúc tích hợp. Số liệu dưới là của nhánh trước khi gộp; trạng thái "đề xuất" đã được xét lại trên bản tích hợp (ACCEPTANCE-CHECKLIST.md).

Branch feat/pos-legacy-js-retire, based on feat/pos-dong-bo-main-vao-dev at 733c68b3. Not pushed. Owner decision 22/12: remove the 14 MIGRATE scripts that have no loader left, keep the 4 UNKNOWN files. Each file needs its own proof.

#### Result

The premise that all 14 scripts have no loader holds for only 2 files. The other 12 are still loaded by a live PHP page, so they are kept.

- Removed: assets/js/pos-order-recon.js and assets/js/pos-shift-close.js.
- Kept: 12 scripts, because the "Pos Expiring" page (templates/front/pos-expiring.php) has no React route and still renders partials/pos-layout-common.php.
- Untouched: the 4 UNKNOWN files.
- Comment edit: one stale comment in templates/front/partials/pos-compact-account.php, which no code includes, no longer names the removed script.

Legacy count, denominator 91:
- Before: 64 REMOVE + 23 MIGRATE + 4 UNKNOWN, with 27 remaining.
- After: 66 REMOVE + 21 MIGRATE + 4 UNKNOWN, with 25 remaining (72.5% removed).

#### Method per file

- Static: git grep over the repo except docs, covering PHP enqueue/register, wp_add_inline_script, templates, other JS, CSS, JSON and react/dist.
- Dynamic: searched for the global each file exports (TGSOrderRecon, TGSShiftClose, TGSReturnModal and others) and for its handle (tmdpos-*).
- Sibling plugins and themes: ripgrep over wp-content/plugins/* except the tgs_pos and open-ketoan worktrees, plus themes/*. The only hits are documentation in tgs_shop_management/docs. bizcity-platform, open-silk and bizcity-open-ketoan have no hits. In open-ketoan, modules/pos/api/actions/shift-close.js is an unrelated server file.
- Release: build-release.ps1 copies assets/ whole. Test-PosRelease.ps1 verifies the ZIP.
- Git history: 8c358923 removed the last loaders of both retired files: pos-orders.php for order-recon, and pos-layout-tailwind.php plus the shift-close AJAX handler for shift-close.

#### Evidence matrix

| File | Classification | Runtime consumer | Replacement | Test evidence | Decision |
|---|---|---|---|---|---|
| assets/js/pos-order-recon.js | REMOVE | None. Its last loader, pos-orders.php, was removed in 8c358923. TGSOrderRecon has no caller. | React OrdersPage (route orders). The HTsoft reconciliation tool was not carried over. | route-parity: no file, no shipped reference. loader test lists it as retired (6/6). e2e:wp: /pos/orders does not request it. | Removed |
| assets/js/pos-shift-close.js | REMOVE | None. Its last loader, pos-layout-tailwind.php, was removed in 8c358923. The only caller is a guarded onclick in pos-compact-account.php, and no code includes that partial. | React ShiftPage (route shift), opened from the PosHeader "Chốt ca cuối ngày" button | route-parity: no file, no shipped reference. loader test lists it as retired. e2e:wp: /pos/shift renders "Két phải có" and does not request it. | Removed |
| assets/js/pos-ui-system.js | MIGRATE | pos-layout-common.php:70, loaded by pos-expiring.php | None for Pos Expiring | route-parity: still loaded by the layout | Keep |
| assets/js/pos-pagination.js | MIGRATE | pos-layout-common.php:71. Pos Expiring does not call TGSPosPagination (it uses its own #tgs-pagination-summary). | None | route-parity | Keep (proposal P2) |
| assets/js/pos-order-detail-modal.js | MIGRATE | pos-layout-common.php:72. Pos Expiring does not call TGSOrderDetailModal. | React orders detail | route-parity | Keep (proposal P2) |
| assets/js/pos-return-modal.js | MIGRATE | pos-layout-common.php:75. Pos Expiring does not call TGSReturnModal. | React returns | route-parity | Keep (proposal P2) |
| assets/js/pos-return-tax-preview.js | MIGRATE | pos-layout-common.php:107. Only pos-return-modal.js calls it. | React einvoice | route-parity | Keep (proposal P2) |
| assets/js/pos-tab-sync.js | MIGRATE | pos-layout-common.php:79. Pos Expiring does not call TGSPosTabSync. Side effects at load time are not yet checked in a browser. | React page tabs | route-parity | Keep (proposal P2) |
| assets/js/pos-table-excel-tools.js | MIGRATE | pos-layout-common.php:76. It auto-enhances tables on the page. | ExcelExportButton (React) | route-parity | Keep |
| assets/js/pos-column-resizer.js | MIGRATE | pos-layout-common.php:77. It auto-enhances tables. | React DataGrid | route-parity | Keep |
| assets/js/pos-smart-grid.js | MIGRATE | pos-layout-common.php:78. pos-ui-components.php marks tables data-pos-smart-grid. | shared/table/DataGrid | route-parity | Keep |
| assets/js/pos-mobile-subpage.js | MIGRATE | pos-layout-common.php:91. It labels cells for the phone layout. | React responsive views | route-parity | Keep |
| assets/js/pos-font-scale.js | MIGRATE | Tmdpos_Init::front_style_script enqueues it on POS slugs, including pos-expiring, whose layout calls wp_head(). /pos/ exits before wp_head, so the React shell never loads it. | None for Pos Expiring | loader test: pos and pos-expiring enqueue it (6/6). route-parity. | Keep |
| assets/js/pos-auto-reload.js | MIGRATE | Same enqueue. Filter tgs_pos_auto_reload_minutes. | None for Pos Expiring (React shell has its own stale-chunk reload, app/staleChunk.ts) | loader test: stock-card, stock-max-existing, vietinbank (6/6) | Keep |
| assets/js/ajax.js | UNKNOWN | See LEGACY-TRACE.md | — | loader test: not enqueued. e2e:wp: not requested. | Keep, untouched |
| assets/js/gift-product-functions.js | UNKNOWN | See LEGACY-TRACE.md | — | same | Keep, untouched |
| assets/js/tgs-barcode-scanner.js | UNKNOWN | See LEGACY-TRACE.md. The sibling plugin enqueues its own copy. | — | same | Keep, untouched |
| assets/js/tgs-pos-lot-handler.js | UNKNOWN | See LEGACY-TRACE.md | — | same | Keep, untouched |
| assets/css/pos-ui-system.css, pos-column-resizer.css, pos-mobile-subpage.css | (shared CSS) | Loaded by pos-layout-common.php | — | route-parity | Keep. No CSS of their own belonged to the 2 removed scripts. |

#### Review of the 9 MIGRATE templates (proposals only, nothing deleted)

| File | Runtime consumer | Proposal |
|---|---|---|
| templates/front/pos-expiring.php | The live "Pos Expiring" page, with no React route | P1: build a React "Theo dõi sản phẩm" route on wp_ajax tgs_pos_get_expiring_products and add pos-expiring.php to LEGACY_ROUTES. Then retire the whole cluster in one PR: this file, pos-layout-common.php, dat-ti-le-man.php, pos-ui-components.php, pos-change-password-modal.php, the 12 JS and the 3 CSS. This is the only route to zero for this batch. It is not on the sale path. |
| templates/front/partials/pos-compact-account.php | No include anywhere; only comments mention it. React PosHeader renders from BOOT.header. | P3: REMOVE candidate. It is trivially unused and not on the sale path. Shop-theme CSS uses only its class names. |
| templates/front/partials/pos-compact-menu.php | No runtime include. tests/test-header-menu.php uses it as the golden source for menu parity. | P4: remove after rewriting the test's golden source to a fixture. |
| templates/front/partials/pos-theme-accent.php | include_once in TGS_POS_React_Shell::legacy_chrome and pos-layout-common | Reclassify to KEEP: it is in active service in the React shell. |
| templates/front/partials/pos-qr-modal.php | Required by TGS_POS_Qr_Frontend on PHP POS pages, including pos-expiring | Keep until P1 |
| templates/front/partials/pos-ui-components.php, dat-ti-le-man.php, pos-change-password-modal.php | Included by pos-layout-common (Pos Expiring) | Keep until P1 |
| templates/front/pos-recon-gate.php | Included by TGS_POS_Recon_Gate::render_gate_page (live gate) | Keep, or reclassify to KEEP |

P2: five scripts (pagination, order-detail-modal, return-modal, return-tax-preview, tab-sync) have no caller on Pos Expiring, the only page that loads them. Removing their script tags from pos-layout-common.php would also mean editing a live template. That needs a browser check of load-time side effects and owner approval, so it was not done here.

#### PH-3: separating the fallback and promotion ports from features

The hooks no longer import features/fallback or features/promotions. Earlier commits 8fa2f8dc, debe748f, 563eb8d1 and b1f9ba83 did this work:

- The fallback queue lives in application/fallbackStore.ts.
- IndexedDB lives in infrastructure/posDb.ts and bootSnapshot.ts.
- The promotion limit port lives in api/promoLimits.ts.
- The old path features/promotions/promoLimits.ts still re-exports normalizeLimits and PromoLimit.
- IndexedDB keys and scope are unchanged (fallbackQueue:v2:<scope>, legacy key fallbackQueue).

At 733c68b3, src/api, src/application, src/infrastructure and src/core contain no runtime or type import of src/features. FRAMEWORK.md line 7 ("Hiện hooks vẫn phụ thuộc features/fallback và features/promotions") is out of date. That file is outside this agent's area, so it was not edited.

This branch makes no source move and changes no sale-path file. It locks the boundary in place:

- scripts/check-architecture.mjs now forbids api, application, infrastructure, core, shared, components and lib from importing anything under src/features. This includes type-only and dynamic imports. src/lib and the non-ui part of src/components were not covered before.
- scripts/check-architecture.test.mjs is a new canary that runs 5 cases. First, the clean tree must pass. Then it plants 4 forbidden imports one at a time, each in a temporary file removed afterwards: api/hooks → features/fallback/localOrder, application type-only → features/promotions/pricing, lib dynamic → features/fallback/FallbackBanner, and infrastructure → features/promotions/promoLimits. The gate must reject each one.
- npm run architecture runs the gate followed by the canary.

#### Test results (worktree D:\wt-pos-legacy, HEAD after commits)

| Gate | Result |
|---|---|
| npm ci | ok |
| npm run check | tsc, ESLint pass. Architecture: 324 modules, 0 cycles, 124 API operations. Canary 5/5. Contract fingerprint matches (43 call sites). Vitest 1309/1309 in 153 files. |
| node --test (contract, reconcile-pos, reconcile-fallback, trace-legacy) | 17/17 |
| check-wp-rest-contract.mjs (PHP 8.2.29) | 88 documented operations match 92 registrations |
| E2E_PORT=5282 npx playwright test --workers=3 (Edge) | 68/68 |
| E2E_WP_PORT=5283 npm run e2e:wp | 3/3 (new: shift + orders routes, no batch scripts requested) |
| npm run build:hybrid | pass, 142 manifest entries. dist byte-identical to the committed dist (git status clean). |
| php -l (PHP 8.2.29), all tracked PHP | 186/186 |
| php -n tests/test-price-rules.php · test-legacy-route-parity.php | all pass · 56/56 (was 38) |
| test-legacy-script-loader.php on disposable WP (read-only, temporary copy at WP root, removed afterwards; installed class-tmdpos-init.php identical to branch) | 6/6 |
| build-release.ps1 from git archive + Test-PosRelease.Tests.ps1 + Test-PosRelease.ps1 -PreviousArchive (733c68b3) | 3/3. 142 Vite entries. Rollback restored 553 files. ZIP 593 entries (base 595), 35 JS in assets/js (base 37). Both retired files absent; all 12 kept and 4 UNKNOWN present. SHA-256 1CD1C721DCA3470903678EE3AEFAB4E0B4C78A359693AD104F2BFDC5CF9D7A8D |
| Disposable multisite REST suite | not run (out of scope) |
| test-header-menu.php, test-mac-dinh-react.php | not run. They need a WP install of this branch, and test-mac-dinh-react writes a blog option. The code they cover is unchanged. |

#### Proposed scores (no change to ACCEPTANCE-CHECKLIST, PROGRESS, CHANGELOG or VALIDATION)

| Item | Current | Proposed | Evidence |
|---|---|---|---|
| ARCH-4 Legacy PHP/JS elimination | 6.2/10 | 6.4/10 | 66/91 removed (was 64/91). Keep decisions for 12 files are now executable tests. The remaining batch is blocked by one live PHP page, with a concrete path in P1. |
| PH-1 Classification | ?/1 | 0.8/1 | All 14 batch scripts and 9 templates have per-file evidence. The 4 UNKNOWN still lack HAR and device evidence. |
| PH-3 Target architecture | ?/1 | 1/1 | No lower layer imports any feature. The gate is extended to lib and components, with a canary in npm run check. Old paths still re-export. FRAMEWORK.md line 7 needs a text update by its owner. |

### Bằng chứng nhánh · Bảo mật WordPress và local-staging (nhánh feat/pos-security-local-staging)

Chép nguyên từ pending/security-staging.md lúc tích hợp. Số liệu dưới là của nhánh trước khi gộp; trạng thái "đề xuất" đã được xét lại trên bản tích hợp (ACCEPTANCE-CHECKLIST.md).

Tài liệu chờ duyệt. Chưa cập nhật ACCEPTANCE-CHECKLIST, PROGRESS, CHANGELOG hay VALIDATION. Trạng thái ở mục 6 chỉ là đề xuất.

Nhánh `feat/pos-security-local-staging`, gốc 733c68b3 (`feat/pos-dong-bo-main-vao-dev`). Thử trên máy local:

- WordPress 7.1.5 multisite tạm, 3 site (/, /shop2, /shop3), MariaDB 10.11 tạm, cài từ ZIP phát hành của nhánh.
- Kế toán: một stack docker riêng (`possec`, Postgres 16 và API `ketoan-api:latest`, cổng 8188), CSDL riêng, tenant mẫu `mau`.
- Không đụng CSDL site thật, cũng không đụng CSDL kế toán docker đang chạy.

| ZIP | Commit | SHA-256 | Số mục |
|---|---|---|---|
| Bản trước (để kiểm cập nhật) | 733c68b3 | `B7678075…6EBB` | 595 |
| Bản nhánh | b821434e | `D1889D8A1BD48AE147C57133255FD8FFB3C8EC6D5B351BDB879469C092011F2D` | 599 |

#### 1. Ma trận vai trò × site × endpoint

Test: `tests/test-security-matrix.php`. Router cho `php -S`: `tests/security-matrix-router.php`.

Cách chạy:

- Test liệt kê route `tgs-pos/v1` và action AJAX ngay lúc chạy, nên route mới tự vào ma trận.
- ID đường dẫn là 999999999, tham số bắt buộc điền giá trị giả. Lệnh ghi vì vậy không sửa dữ liệu có thật.
- Test chỉ chạy khi có `POS_SECURITY_DISPOSABLE=1`.

Liệt kê lúc chạy được 109 thao tác REST, 139 action AJAX của POS và 3 action nopriv: `tgs_pos_vtb_list_transactions`, `tgs_pos_check_session`, `tgs_pos_log_logout_reason`.

Vai trò thử:

| Vai trò | Ai |
|---|---|
| anonymous | ẩn danh |
| subscriber2 | subscriber của site 2 |
| staff2 | `tmd_pos_user` của site 2 |
| staff3_on_site2 | `tmd_pos_user` của site 3, gọi vào site 2 |
| admin2 | administrator site 2 |
| admin2_on_site3 | admin2 gọi vào site 3 |
| nobody | có tài khoản mạng, không có vai trò ở site nào |
| network_admin | quản trị mạng |

##### REST · chế độ phân quyền site tắt (mặc định)

Kết quả từ `matrix-final.json`, đếm theo route:

| Vai trò | 401/403 | 2xx | 4xx khác | 503 | Bỏ qua |
|---|---|---|---|---|---|
| anonymous | 108 | 0 | 0 | 1 | 0 |
| subscriber2 | 5 | 42 | 33 | 25 | 0 |
| nobody | 5 | 42 | 33 | 25 | 0 |
| staff3_on_site2 | 5 | 42 | 33 | 25 | 0 |
| admin2_on_site3 | 5 | 42 | 33 | 25 | 0 |
| staff2 | 4 | 37 | 24 | 24 | 16 |
| admin2 | 4 | 37 | 24 | 24 | 16 |
| network_admin | 4 | 37 | 24 | 24 | 16 |

Ghi chú về các con số:

- **anonymous 503**: `POST /ketoan-events` là route ký HMAC, chưa khai khoá thì trả 503. Đây là hành vi đúng.
- **503 của người đã đăng nhập**: QR, `/payments/transactions` và `/einvoice/*` gọi tiếp ra kế toán (`accounting.invalid`) hoặc cần plugin Viettel chưa cài. Các lệnh này đã qua bước kiểm quyền.
- **4xx khác**: 400 do kiểm tham số, hoặc 404 vì ID giả. Các lệnh này đã qua bước kiểm quyền.
- **Bỏ qua**: lệnh tạo mới trên tập hợp, không chạy bằng tài khoản có quyền để khỏi tạo dữ liệu.

Mọi cách xác thực sai đều bị chặn trên 105 route cần đăng nhập:

- cookie không kèm nonce;
- nonce của người khác;
- cookie hết hạn;
- phiên đã huỷ.

##### REST · chế độ phân quyền site bật

Bật `tgs_pos_permission_enabled` ở site 2, chỉ cấp quyền cho staff2. Kiểm 20 GET của màn sau bán, cùng `POST /cash-fund/entries`, `POST /settings` và `POST /cash-transfers`:

- staff3 và subscriber2: **bị chặn 403 ở mọi lệnh** (sau khi sửa SEC-06);
- staff2: qua.

Kết thúc ca, test trả chế độ và quyền về như cũ.

##### AJAX (`admin-ajax.php`)

Mỗi vai trò gọi 139 action, có và không có nonce:

| Vai trò | Không nonce | Có nonce |
|---|---|---|
| anonymous | 120 lỗi 400 `0`, 16 lỗi 409 `moved_to_api`, 1 lỗi 401, 1 lỗi 403, 1 trả 200 (`check_session`) | — |
| subscriber2, staff3_on_site2, nobody | 113 bị chặn, 16 đã chuyển sang API, 10 cho qua (SEC-04) | 24 bị chặn, 16 đã chuyển sang API, 99 cho qua (81×200, 13×400, 5×404) |

12 action chỉ dành cho quản trị mạng trả 403 với admin2, staff2 và subscriber2.

##### Thăm dò SQLi, XSS và SLEEP

- 19 route REST đọc × 4 mẫu (`'`, `UNION`, `SLEEP(3)`, `<svg onload>`): không 500, không lộ lỗi SQL, không trễ, không phản chiếu HTML.
- 11 action AJAX tìm kiếm × 4 mẫu: cũng không 500, không lộ lỗi SQL, không trễ.

Rà mã thấy câu `IN()` chỉ ghép số đã `intval` hoặc placeholder của `$wpdb->prepare`.

#### 2. Phát hiện

| ID | Mức | Vị trí | Bằng chứng | Xử lý |
|---|---|---|---|---|
| SEC-01 | Cao | `includes/class-tgs-pos-permission.php:154` | Chế độ phân quyền site tắt là mặc định. Khi đó `current_user_can_use_pos()` trả true cho mọi người đã đăng nhập. Subscriber gọi được 199 endpoint (REST và AJAX có nonce). Trong đó có lệnh ghi: `POST /settings` (tên shop và logo in trên hoá đơn), `shop-theme`, cài đặt sổ quỹ, `stock-max` và `cash-transfers`. | **Đã sửa** ở nhánh `feat/pos-va-quyen-ban-hang` (mục "Vá quyền bán hàng" bên dưới). |
| SEC-02 | Cao | như SEC-01 | Nhân viên site 3 gọi site 2 được 199 endpoint, tức đọc và ghi dữ liệu shop khác. | **Đã sửa** ở nhánh `feat/pos-va-quyen-ban-hang` (mục "Vá quyền bán hàng" bên dưới). |
| SEC-03 | Cao | như SEC-01 | Tài khoản mạng không có vai trò ở site nào vẫn gọi được 199 endpoint. | **Đã sửa** ở nhánh `feat/pos-va-quyen-ban-hang` (mục "Vá quyền bán hàng" bên dưới). |
| SEC-06 | Cao | `includes/class-tgs-pos-permission.php:175-185` (dự phòng theo `read` của mọi blog) | Bật chế độ phân quyền nhưng REST màn sau bán vẫn cho người chưa được cấp quyền qua. Trên ZIP gốc, staff3 `POST /settings` site 2 → 200. Ma trận ZIP gốc có 43 lỗi thuộc nhóm này. | **Đã sửa** ở 78466ef2 cho REST màn sau bán. Lớp mới `TGS_POS_Rest_Guard::site_denied()` được gọi trong `can_use()` của 10 lớp REST. Hồi quy nằm ở mục 3 của ma trận. Phần chưa sửa: 71 action AJAX có nonce vẫn mở, và REST đường bán (QR, fallback, customer, einvoice-gateway) không sửa theo I-0. |
| SEC-07 | Cao, đường bán | `includes/class-tgs-pos-fallback.php:32-46` (`/ticket`), `includes/class-tgs-pos-react-shell.php:680` | Mọi người đã đăng nhập xin được vé SSO mang `pos:sell`. Kế toán tự tạo tài khoản `viewer` với các quyền trong vé. **Chạy local-staging thấy subscriber site 2 bán được đơn MAU01BT10009, đã ghi sổ.** | **Đã sửa** ở nhánh `feat/pos-va-quyen-ban-hang` (mục "Vá quyền bán hàng" bên dưới). |
| SEC-08 | Cao, phía kế toán | module `pos` của open-ketoan | Vé của nhân viên shop 3 (`branch_code` MAU02) đọc được đơn MAU01 (200) và **bán được trên MAU01** (201, ghi sổ). Tài khoản này chưa mở ca, chưa bán, chưa được gán MAU01. | Ngoài phạm vi tgs_pos. Báo chủ repo kế toán. |
| SEC-04 | Thấp | `includes/class-tgs-pos-activity-hook.php:28-43` | Hook ghi nhật ký ưu tiên 1 nhận yêu cầu không nonce, không capability (ví dụ `tgs_pos_save_transfer`, `save_po_request`, `save_internal_transfer`, `update_*`, `stock_max_export`). Có thể giả dòng nhật ký hoặc bị CSRF. `check_payment_status` không có nonce (đường bán). | Chỉ báo cáo. |
| SEC-05 | Trung bình | `include/class-tmdpos-init.php:57-58, 622` | Action nopriv `tgs_pos_log_logout_reason` cho người ẩn danh ghi vào tệp công khai `uploads/.../tgs-pos-logout.log`. Tệp có trần 1 MB, quá trần thì bị xoá. `check_session` đúng thiết kế, `vtb_list` có nonce. | Chỉ báo cáo. Đề xuất: bỏ nopriv hoặc ghi ra ngoài thư mục công khai. |

Không thấy SQLi hay XSS phản chiếu.

##### Đề xuất ghi REGRESSIONS.md

| Mã | Thao tác và mức độ | Thông báo an toàn | Nguyên nhân, cách xử lý và kiểm thử |
|---|---|---|---|
| POS-SEC-06 | REST màn sau bán, phân quyền site, P0 | Tài khoản chưa được cấp quyền POS ở cửa hàng này. | `TGS_POS_Permission` dự phòng theo `read` của mọi blog nên vượt bảng cấp quyền site. `TGS_POS_Rest_Guard::site_denied()` chặn 403 trong `can_use()` khi chế độ bật. Test: `tests/test-security-matrix.php` mục 3. |
| POS-SEC-07 | Vé SSO, P0, đường bán | — | `/ticket` và `/pos/` cấp `pos:sell` cho mọi người đã đăng nhập. Chờ chốt (I-0). Tái hiện: `staging.mjs` bước 10. |

#### 3. Kết quả kiểm thử

Mọi test chạy trên WordPress tạm cài ZIP b821434e, `WP_HOST=localhost`.

| Lệnh | Kết quả |
|---|---|
| `POS_SECURITY_DISPOSABLE=1 POS_HTTP_BASE=http://127.0.0.1:8765,…,8770 php tests/test-security-matrix.php` (ZIP gốc 733c68b3) | 1069 đạt, 73 lỗi: 43 thuộc SEC-06, còn lại là lỗi của chính test, đã sửa |
| như trên, ZIP b821434e | **1142 đạt, 0 lỗi**. KNOWN: SEC-01/02/03 mỗi mục 199 endpoint, SEC-04 10, SEC-05 3 |
| `php tests/test-plugin-lifecycle.php snapshot` (ZIP 733c68b3), cài đè ZIP b821434e, rồi chạy `compare` | 7/7. 139 bảng, giữ số dòng, không đổi cột, 0 tuỳ chọn mới |
| `php tests/test-plugin-lifecycle.php cycle` (tắt toàn mạng, kiểm, bật toàn mạng) | 17/17 |
| `Test-PosRelease.ps1 -Archive <nhánh> -PreviousArchive <gốc>` | Archive verified: 142 Vite entries. Rollback verified: 553 restored files |
| `Test-PosRelease.Tests.ps1` | 3/3 |
| 9 bộ REST: thiết lập 41, quỹ 46, backoffice 23, đề nghị 51, einvoice-thao-tác 2, ketoan-orders 21, kho-chuyển 34, kho-tồn-xuất 32, react-backoffice 18 | **268/268** |
| bridge-trace-rest 8, legacy-script-loader 5, hiệu-ứng-dịp-lễ 20, phiếu-chuyển-tiền-theo-shop 10, hàng-rào-cầu-join 14 | 57/57 |
| `node scripts/check-wp-rest-contract.mjs <php>` (trong react/) | 88 thao tác có tài liệu khớp 92 lần đăng ký |
| `node scripts/check-api-contract.mjs` | OpenAPI khớp, 43 lời gọi POS trực tiếp có tài liệu |
| `npm run build:hybrid` | dist trùng từng byte với dist đã commit |

#### 4. Local-staging: WordPress → kế toán cô lập

Môi trường:

- WordPress tạm trỏ `TGS_POS_API_BASE=http://127.0.0.1:8188/api/v1/m`, dùng khoá SSO riêng của stack possec.
- `tgs_pos_branch_code`: site 2 = MAU01, site 3 = MAU02.
- Không cài cầu nối open-ketoan-bridge, nên **chưa có trace qua bridge**.
- Đã tự thêm vào CSDL cô lập: bảng giá `POSSEC` cho 5 SKU mẫu, gán cho MAU01 và MAU02, kèm `product_units`.

`staging.mjs` và `acc-export.mjs` là tập lệnh tạm, nằm ngoài repo vì gắn với đường dẫn của máy thử. Lệnh: `node staging.mjs`, rồi `node acc-export.mjs`, rồi `node tools/reconcile-pos.mjs out/pos-export.json out/acc-export.json`. Lần chạy cuối có mã `possec-mxyhm985`: **19 đạt, 0 lỗi**.

| Ca | Kết quả |
|---|---|
| WP cấp vé SSO (cookie và nonce `wp_rest`) | 200, X-Request-Id được trả lại |
| Xin vé thiếu nonce | 401 |
| Kế toán nhận vé | 200, X-Request-Id được trả lại |
| Dùng lại vé | 401 (vé chỉ dùng một lần) |
| Bootstrap MAU01 | 200 |
| Đơn A (2 SKU, 96.000 đ, có VAT 5% và 8%) | 201, completed, ghi sổ |
| Gửi lại A cùng khoá | trả đúng đơn A, không có sự kiện thứ hai |
| Cùng khoá, nội dung khác | 409 |
| Hai lần gửi song song cùng khoá (B) | đều trả cùng đơn B, sổ chỉ có 1 sự kiện |
| Mất phản hồi (C): đóng socket ngay sau khi gửi, tra đơn rồi gửi lại cùng khoá | đúng một đơn C, completed |
| Trả hàng 1 chai từ A, gửi trùng | 1 phiếu trả, refundTotal 21.000 |
| Huỷ đơn đã hoàn tất | bị từ chối, `POS_CANCEL_COMPLETED` |
| Nhân viên shop 3 (MAU02) đọc và bán trên MAU01 | 200 / 201 (SEC-08) |
| Subscriber site 2 xin vé và bán | 200 / 201 (SEC-07) |

Tồn kho MAU01, đọc qua API trước và sau lần chạy:

| SKU | Trước | Sau | Giải thích |
|---|---|---|---|
| MAU-SP-06 | 86 | 84 | −2 bán, +1 trả, −1 bán liên chi nhánh |
| MAU-SP-16 | 148 | 147 | −1 |
| MAU-SP-31 | 138 | 137 | −1, gửi song song chỉ trừ một lần |

Sổ, mỗi chứng từ có 3 bút toán:

- **Đơn bán**:
  - Nợ 1111 / Có 1311 theo tổng tiền.
  - Nợ 1311 / Có 51111 doanh thu chưa thuế, Nợ 1311 / Có 33311 thuế. Ghi theo từng SKU.
  - Nợ 6321 / Có 1561 giá vốn.
- **Phiếu trả**: Nợ 52131 và 33311, Có 1111. Hoàn giá vốn: Nợ 1561 / Có 6321.

##### Đối soát

Hai bản xuất lấy độc lập:

- **POS**: thân đơn đã gửi và biên nhận của máy bán.
- **Kế toán**: `ledger_lines` và `inventory_movements` của CSDL cô lập, chỉ đọc.

Cả hai chuẩn hoá `docRef` về `pos.<loại>:<chi nhánh>:<id>`. Kho rỗng ở kế toán lấy theo mã chi nhánh. `gross` là doanh thu chưa thuế.

| Đầu vào | Mã thoát | Báo cáo |
|---|---|---|
| Thật: 6 chứng từ (5 bán, 1 trả) | **0** | `issues: []` |
| Thêm một dòng trùng (phát lại) | 2 | `duplicate document version` |
| Sửa `paid` và một dòng tồn | 1 | `mismatch paid`, `inventory-mismatch` |
| Bỏ một chứng từ | 1 | `missing-document` |
| `node --test tools/reconcile-pos.test.mjs` | 0 | 5/5 |

Trace:

- 25/25 lời gọi được trả lại đúng X-Request-Id.
- Log API kế toán ghi `reqId` của bên gọi và `traceId` lấy từ `traceparent`. Ví dụ: `possec-mxyhm985.sale-A`, trace `016028bc…`, route `/api/v1/m/pos/orders`, 201.
- `event_outbox` mang mã yêu cầu (12 dòng). `accounting_events` không lưu mã này.

Chưa kiểm:

- trace qua open-ketoan-bridge (chưa cài);
- huỷ đơn chưa hoàn tất (đơn POS hoàn tất ngay khi tạo);
- nhiều kho trong một chứng từ;
- thanh toán không phải tiền mặt.

#### 5. Dọn dẹp

- `docker compose -p possec down -v`: chỉ xoá stack và volume do lần chạy này tạo.
- Trả lại thư mục plugin và dump CSDL của WordPress tạm như trước lần chạy, tắt các máy chủ `php -S` và MariaDB tạm.
- Stack kế toán docker đang chạy (cổng 8088) và CSDL của nó: không kết nối, không ghi.

#### 6. Đề xuất trạng thái

| Mục | Đề xuất | Lý do |
|---|---|---|
| POS-03 | IN_PROGRESS → IMPLEMENTED | Đã kiểm thật: thiếu nonce, nonce người khác, cookie hết hạn, phiên huỷ, vé dùng một lần. Còn SEC-07. |
| POS-04 | giữ IN_PROGRESS | Ma trận đã chạy. SEC-01/02/03/07 chờ chủ sản phẩm chốt. |
| POS-05 | giữ IN_PROGRESS | WordPress chặn được khi bật phân quyền (SEC-06 đã sửa), nhưng SEC-08 phía kế toán cho bán chéo chi nhánh. |
| POS-17 | giữ IMPLEMENTED | Mất phản hồi và gửi lại cùng khoá đúng trên local-staging. Chưa phải staging thật. |
| POS-18 | BLOCKED → IN_PROGRESS (**không VERIFIED**) | Đối soát local-staging khớp 6/6, idempotency đúng. Vẫn thiếu staging thật được phép ghi và bridge. |
| POS-27 | giữ IN_PROGRESS | X-Request-Id và traceparent xuyên WP → kế toán đã thấy trong log. Chưa có bridge. |
| ARCH-8 | giữ IN_PROGRESS | Có ma trận tenant × vai trò. Còn các phát hiện mở. |
| PH-6 | BLOCKED → IN_PROGRESS | Đã đối soát tiền, thuế và tồn trên local-staging. |
| PH-7 | giữ IN_PROGRESS | Ma trận và kiểm vòng đời xong. SEC-01/02/03/07 chưa đóng. |
| PH-8 | giữ IN_PROGRESS | Chưa kiểm trace qua bridge. |
| GATE-4 | NOT_STARTED → FAILED (đã chạy, chưa đạt) | Còn vượt quyền: SEC-01/02/03/07/08. |

### Bằng chứng nhánh · Vòng đời giao diện, trạng thái, khổ màn (nhánh feat/pos-ui-lifecycle-views)

Chép nguyên từ pending/ui-lifecycle.md lúc tích hợp. Số liệu dưới là của nhánh trước khi gộp; trạng thái "đề xuất" đã được xét lại trên bản tích hợp (ACCEPTANCE-CHECKLIST.md).

Nhánh feat/pos-ui-lifecycle-views, gốc feat/pos-dong-bo-main-vao-dev (733c68b3). Chưa đẩy, chưa mở PR. Tài liệu này đề xuất trạng thái. ACCEPTANCE-CHECKLIST, PROGRESS, CHANGELOG và VALIDATION chưa sửa.

#### 1. Mức dùng chung theo route (ARCH-2 / PH-4)

Đo bằng cách đọc mã từng màn và chạy test, không đếm import. Tiêu chí và bảng đầy đủ ở VIEWS.md.

- Route áp dụng: 35 route ngoài luồng bán. Không tính /, sale, dev/api, *.
- Route đạt: 33.
- **Mức dùng chung: 33 / 35 = 94,3 %.**
- Chưa đạt: stock-max-existing và stock-max-new (cùng MaxRequestScreen).
  - Chuyển tab khi đang sửa phiếu làm editor unmount, mất nháp mà không hỏi.
  - Tab "Phiếu cũ (website)" (LegacyStockMax) còn dùng ExportButton với cờ state, không qua ExcelExportButton.
- Màn bán (/) không tính, theo luật I-0. Chỉ thêm test Playwright ở đây, không sửa mã.

#### 2. Thay đổi

##### Thành phần dùng chung (mở rộng tối thiểu, không thêm khung mới)

| Tệp | Thay đổi |
|---|---|
| components/ui/restore-focus.tsx (mới) | FocusOrigin và useRestoreFocus. Trả focus về nút mở khi hộp điều khiển bằng state đóng |
| components/ui/dialog.tsx, alert-dialog.tsx | Prop restoreFocus, mặc định tắt |
| shared/overlay/useDirtyGuard.tsx (mới) | Esc, X, Huỷ và rời trang đi qua một hàm. Còn nháp thì hỏi lại, đang gửi thì chặn đóng. beforeunload chỉ gắn khi còn nháp |
| shared/overlay/ConfirmDialog.tsx | Prop cancelLabel và restoreFocus |
| shared/ui/ExcelExportButton.tsx | Prop children để đổi chữ nút |

##### Màn ngoài luồng bán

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

##### Lỗi thật đã sửa (có test đỏ trên mã cũ)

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

#### 3. Hộp thoại (POS-24 / PH-5)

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

#### 4. Ma trận trạng thái (POS-25)

app/stateMatrix/stateMatrix.test.tsx chạy 34 trang route (component). transfer-requests dùng chung phần tử với internal-transfers.

| Trạng thái | Phủ |
|---|---|
| Đang tải | 34 / 34 |
| Lỗi 500 | 34 / 34 |
| Không có quyền 403 | 34 / 34 |
| Dữ liệu cũ khi làm mới lỗi | 34 / 34 |
| Rỗng | 5 màn: money-transfer, payments, stock-report, stock-ledger, cskh-log. Các màn khác có test rỗng riêng trong file test của màn, hoặc rỗng qua PageState |

Tổng cộng 141 test. excelLock.test.tsx có thêm 8 test (8 màn): bấm đôi chỉ tải một tệp, màn rỗng thì báo.

#### 5. Khổ màn và bàn phím (POS-26)

- **e2e/responsive.spec.ts:** 3 khổ (390×844, 768×1024, 1366×768) × (màn bán + 35 route) = 108 test.
  - Kiểm không tràn ngang cả trang.
  - Mọi nút, ô nhập, liên kết đang hiện đều nằm trong khổ hoặc trong khung cuộn ngang của riêng nó.
- **e2e/keyboard.spec.ts** (4 test ở 1366):
  - Màn bán: Tab có vòng focus, Shift+Tab lùi.
  - Sổ quỹ: giữ focus trong hộp, Esc hỏi lại, Enter = Tiếp tục sửa, Tab tới Bỏ thay đổi, focus về nút mở.
  - Xuất điều chỉnh: Enter trên dòng mở chi tiết, Esc trả focus về dòng, Esc trong ô tìm chỉ xoá chữ.
  - Cài đặt: Enter gửi đúng 1 POST.

#### 6. Kết quả cổng (máy local, 22/12/2026)

| Cổng | Kết quả |
|---|---|
| npm run check: typecheck, lint, architecture, contract:check | Xanh. 326 module, 0 vòng lặp. 124 thao tác API. Fingerprint OpenAPI khớp |
| npm run check: vitest | 164 file / 1487 test. Chạy 4 lần trên HEAD: 2 lần xanh hết, 2 lần có 4 test hết giờ 5 giây (PaymentTransactionsPage, CategorySalesPage, DailySalesPage). Chạy riêng các file đó thì xanh (1,2–1,4 giây mỗi test, giống gốc). Xem mục 7 |
| E2E_PORT=5281 playwright test --workers=3 | 180 / 180 qua: 68 cũ + 108 khổ màn + 4 bàn phím |
| npm run e2e:wp | 2 / 2 qua |
| npm run build:hybrid | Xanh, dist dựng lại và commit cuối |

Gốc 733c68b3 trước khi sửa: check xanh với 153 file / 1309 test. E2E 68 / 68.

#### 7. Phát hiện còn mở

1. Bốn test màn báo cáo và thanh toán (không sửa trong nhánh này) chạy khoảng 1,1–1,4 giây khi chạy riêng, nhưng lên 2,5–3,8 giây khi cả bộ chạy song song. Lúc máy bận, chúng chạm mốc 5 giây. Gốc 733c68b3 chạy 2 lần đều xanh. Nhánh thêm 11 file test (thời gian bộ 33 → 40 giây), nên dễ chạm mốc hơn. Đã thử cho ma trận chạy sau (Vitest projects, groupOrder) nhưng vẫn còn hết giờ trong nhóm thường, nên đã bỏ cách đó. Đề xuất một việc riêng: làm nhẹ dữ liệu giả của ba màn, hoặc nâng testTimeout có chủ đích. Việc này cần chủ repo chốt, vì không được làm yếu test.
2. MaxRequestScreen: chuyển tab làm mất nháp mà không hỏi lại. Tab phiếu cũ chưa dùng ExcelExportButton.
3. OnlineOrdersPage có mã nhưng chưa có route. Không đo.
4. ApiCheckPage là màn dev. Không đo.
5. StockOthersDialog (features/stock, luồng bán) còn `<table>` thô. MaxSearchDropdown và OnlineOrders còn `<button>` thô làm tuỳ chọn combobox. Không sửa (I-0, và đây là tuỳ chọn danh sách).
6. Không có xung đột phiên bản ở API (mục 3).

#### 8. Đề xuất trạng thái

| Mục | Đề xuất | Lý do |
|---|---|---|
| ARCH-2 | Tăng, chưa đủ | 33 / 35 route đạt, có test. Còn MaxRequestScreen và màn bán (I-0) |
| PH-4 | Đạt phần đo | Đã có bảng đo theo route, có bằng chứng |
| PH-5 | Đạt ngoài luồng bán | Esc, giữ focus, trả focus, hỏi lại khi còn nháp, hộp lồng, khoá gửi, lỗi giữ nháp đều có test. 409 phiên bản ghi là không hỗ trợ |
| POS-24 | Đạt có ngoại lệ | Ngoại lệ: hộp thu nợ, hộp luồng bán, không có xung đột phiên bản |
| POS-25 | Đạt | Ma trận 4 trạng thái × 34 trang. Rỗng phủ 5 màn trong ma trận |
| POS-26 | Đạt | 108 test khổ màn + 4 test bàn phím xanh |

### Bằng chứng nhánh · Sửa nhỏ đợt 2 (feat/pos-sua-nho-dot2, từ 52973b95)

Chủ duyệt 22/12 (đợt 2). Mỗi việc một commit: 56afc9ab (RULE-7-F2/F3), d1027ca0 (SEC-04/05), 3813d489 (gói phát hành, /dev/api), 922bd0cc (MaxRequestScreen), f947e3e1 (baseline GATE-1 POS-SEC-08, ngoại lệ duy nhất chủ duyệt), ad00a5a4 (Test-PosRelease đọc bản rollback cũ chỉ theo cấu trúc; gỡ mục baseline GATE-5 jwt:zip đã hết khớp). dist build:hybrid commit cuối.

| Lệnh | Kết quả |
|---|---|
| npm run check | xanh: tsc, ESLint, architecture 326 module 0 vòng, contract 43 call site, Vitest 165 tệp 1497/1497 |
| npm run gates (PHP 8.2.29) · gates:test | 18/18 · 24/24. RULE-7 bỏ 21 mục baseline F2/F3; GATE-4 bỏ 10 mục (ajax-no-nonce log đăng xuất + 9 hook mồ côi); GATE-1 thêm đúng 1 mục p0-without-test:POS-SEC-08 |
| run-gates --only GATE-5 --zip (ZIP mới) | PASS, 473 mục quét, 0 mới, 0 baseline cũ |
| node --test check-api-contract, reconcile-pos, reconcile-fallback, trace-legacy-scripts · check-architecture | 17/17 · 5/5 |
| check-wp-rest-contract.mjs | 88 thao tác có tài liệu khớp 92 đăng ký |
| php -l toàn bộ PHP tracked | 194/194 không lỗi |
| PHP chạy độc lập | test-legacy-route-parity 129 PASS (thêm 73 ca: trang cũ khớp bảng được đánh dấu chuyển về React, trang khác giữ template) · test-network-pos-permissions 17 · test-sec-log-hooks 102 · test-price-rules, test-promo-migrate, test-de-nghi-uu-tien-ton đạt · test-qr-relay 3/3 |
| Vitest thietLap (maxRequest vòng đời 7 ca) | 29/29 nhiều lượt liền |
| Playwright đầy đủ E2E_PORT=5282 --workers=3, 5 lượt liền (lượt 1 xoá node_modules/.vite) | 183/183 × 5 = 915/915, 0 trang trắng (gồm stock-max-lifecycle 3 test mới) |
| npm run e2e:wp | 3/3 |
| build:hybrid hai lần | trùng byte (băm cả cây dist de4e5456…), 149 tệp, manifest 136 mục, 137 tham chiếu, 0 thiếu; không còn chunk ApiCheckPage, 0 tệp chứa "dev/api" |
| git archive (cây có dist mới) → thư mục tgs_pos → build-release.ps1 | ZIP 506 mục (bản trước 598), 0 mục docs/, SHA-256 EF4CDF1AC792E10D801B1153FE6C0B7A27B095688B29E15A65DD3F3772CE6BFE |
| Test-PosRelease.Tests.ps1 · Test-PosRelease.ps1 -PreviousArchive (ZIP của 52973b95) | 7/7 · Archive verified 136 Vite entries (không JWT, không docs/, không màn dev) · Rollback verified 556 tệp |

Chưa chạy (cần WordPress, không dùng WP multisite tạm vì agent khác đang dùng) — chạy lúc tích hợp: tests/test-security-matrix.php (xác nhận KNOWN SEC-04/05 về 0), mở trang quản trị mạng "Phân quyền POS" trên multisite thật, test-legacy-script-loader, test-mac-dinh-react, test-header-menu, test-plugin-lifecycle, các bộ REST (*-rest.php), test-*-wp.php.

Phát hiện, chưa sửa (cần chủ quyết):
- MSW còn trong bản hybrid: GET /pos/customers/check (nút "Tạo khách" ở LegacyCustomerSearch, màn bán) không có trong POS_MODULE_ROUTES nên bản hybrid đang trả bằng MSW. Gỡ MSW sẽ đổi hành vi màn bán (I-0). Giữ baseline RULE-4-F1.
- check_payment_status (đường bán D002-6): nhận nonce cũ khi đã đăng nhập, có nhánh force_commit, không thấy nơi gọi. Ghi POS-SEC-09.
- Nhật ký jsonl dựa vào .htaccess + index.html; nginx không đọc .htaccess. Dữ liệu ghi đã bỏ PII ngoài user id.
- POS-TEST-05: không tái hiện được, chưa có nguyên nhân (xem REGRESSIONS.md).

## Theo dõi sản phẩm sang React và gỡ cụm Pos Expiring · 22/12/2026 · feat/pos-react-theo-doi-san-pham

Nhánh từ feat/pos-tich-hop-framework-dot1 @52973b95, worktree riêng. Không đụng tệp đường bán, logic bán hay sổ (I-0); không gọi tsm; REST mới dùng permission_callback can_use (TGS_POS_Rest_Guard + TGS_POS_Permission).

Đặc tả trước khi chuyển: chạy thật trang PHP cũ (render PHP CLI + Edge với JS cũ, AJAX trả tệp mẫu) → docs/view-framework/evidence/pos-expiring/legacy-capture.json, dùng làm chuẩn so cho Vitest. Bảng đối chiếu và khác có chủ đích ở MIGRATION.md (mục "Theo dõi sản phẩm sang React và gỡ cụm Pos Expiring").

| Kiểm | Kết quả |
|---|---|
| php -l mọi tệp PHP theo dõi bởi Git | 187 tệp, 0 lỗi |
| tests/test-legacy-route-parity.php (PHP CLI) | 71/71: pos-expiring.php 302 về /pos/expiring-products/?hsd_filter=has_hsd, iframe và compact_embed trả 410 kèm link _top; 19 tệp đã gỡ không còn tệp và không còn tên trong nguồn phát hành; init gọi redirect_retired, không còn chuỗi template; loader front không còn nạp font-scale / auto-reload; giữ pos-theme-accent, pos-sidebar; 4 UNKNOWN còn nguyên |
| npm run check | đạt: tsc, eslint, architecture, contract:check ("OpenAPI fingerprint matches and 43 direct POS call sites are documented"), Vitest 166 tệp / 1513 test |
| expiringProducts.test.tsx | 18/18 (so trang cũ: thứ tự + chữ từng ô, màu, chip, lọc cột, nhóm, chi tiết, sắp xếp, Excel; màn: tải, lọc + nhóm + xoá, sắp xếp 3 trạng thái, has_hsd gọi lại máy chủ, hộp chi tiết Esc + trả focus, Excel khoá bấm đôi, rỗng, 503, 403) |
| stateMatrix | thêm expiring-products (đang tải, 500, 403, dữ liệu cũ, rỗng) |
| check-wp-rest-contract.mjs với PHP 8.2 | "89 documented WordPress operations match 93 concrete registrations" |
| npm run gates | 17/18; FAIL duy nhất GATE-1 p0-without-test:POS-SEC-08 có sẵn trên 52973b95 (chạy cổng trên worktree tạm của 52973b95 cho cùng kết quả 17/18), không do lượt này |
| npm run gates:test | 23/24; ca hỏng là "all static gates pass against baseline.json" vì cùng GATE-1 POS-SEC-08 có sẵn |
| Playwright React (E2E_PORT=5283) | 189/189 với 4 worker (thêm 6 test expiring-products + 3 khổ màn). Lượt đầu với số worker mặc định 183/189: 6 test hết giờ (excel-export stock ledger, keyboard điều chỉnh xuất, 2 legacy-report-period, 2 legacy-transfer-links); chạy lại riêng 4 tệp đó 16/16 đạt |
| Baseline cổng | gỡ 13 mục đã hết thật: 12 legacy-js của lô JS + ajax-no-capability:tgs_pos_get_expiring_products |

Chưa chạy ở lượt này (cần WP, để chạy lúc tích hợp): tests/test-mac-dinh-react.php (đã đổi kỳ vọng: pos-expiring.php → /pos/expiring-products/), tests/test-legacy-script-loader.php (thêm 12 tệp vào danh sách retired, dấu hiệu dương nay là chỉ có jquery), react/e2e-wp/wp-shell.spec.ts (thêm mở /pos/expiring-products, cả 14 tệp lô không được tải), bộ REST multisite tạm. Chưa thử trên WordPress thật route REST mới với dữ liệu global thật.

## Vá quyền bán hàng SEC-01/02/03/07 · 22/12/2026 · feat/pos-va-quyen-ban-hang

PR đường bán riêng (I-0), chủ chốt 22/12 đợt 2: "chỉ thành viên site có vai trò trên subscriber, hoặc được cấp quyền POS; quản trị mạng vẫn qua". Gốc `feat/pos-tich-hop-framework-dot1` 52973b95. Mã kiểm thử 638d40e1. Thử trên máy local.

### Rủi ro khoá ngoài (đọc CSDL site local, chỉ SELECT)

| Site | Bật phân quyền | Dòng cấp quyền | Phiếu local_ledger | Người tạo phiếu | Bị chặn bởi luật mới |
|---|---|---|---|---|---|
| 1 (mạng) | không | 0 | 0 | — | — |
| 2 | không | 0 | 692 | admin (538, quản trị mạng), user_id 0/NULL 154 (phiếu hệ thống / bản sao) | 0 |
| 3 | không | 0 | 18 | admin (4, quản trị mạng, không là thành viên site 3), user_id 0 14 | 0 |
| 6, 7 | không | 0 | 0 | — | — |

3 tài khoản: admin (quản trị mạng → qua mọi site), shop3 (administrator site 3 → qua ở site 3, bị chặn ở site khác), 0912345678 (vai trò customer site 2, không có phiếu POS nào → bị chặn, đúng chủ đích). Không thu ngân nào đang bán bị khoá. Chỉ là số của máy local; site thật chưa đo.

### Thiết kế

- Luật nằm một chỗ: `TGS_POS_Permission::site_access_error()`. Chưa đăng nhập → 401 `POS-AUTH-NOT_LOGGED_IN`. Site bật phân quyền → chỉ bảng cấp quyền (như trang POS từ trước, không ngoại lệ). Site tắt (mặc định) → quản trị mạng, hoặc có dòng cấp quyền POS ở site, hoặc `is_user_member_of_blog` + vai trò ở site có quyền ngoài `read` / `level_0` (subscriber và customer không đạt; `tmd_pos_user`, contributor trở lên đạt). Bộ lọc `tgs_pos_user_can_use_pos_site`. Còn lại → 403 `POS-AUTH-FORBIDDEN_SITE`, câu tiếng Việt. Bỏ dự phòng "quyền `read` ở bất kỳ blog nào" (gốc SEC-06). `current_user_can_use_pos()` gọi luật này, nên các chỗ dùng cũ (ajax-order, ajax-return, shop-theme, mobile, plugin hoá đơn) theo cùng luật.
- `TGS_POS_Rest_Guard`: `rest_request_before_callbacks` cho mọi route `tgs-pos/v1` trừ 3 route ký (cron, ledger-mirror, ketoan-events); `admin_init` ưu tiên 0 cho action `wp_ajax_*` do plugin đăng ký (trừ `AJAX_OPEN`: check_session, log_logout_reason, 4 action quản trị mạng tự kiểm is_super_admin, cron_info). Nonce của từng handler giữ nguyên. Ẩn danh để route tự trả 401 như cũ.
- Vé: `TGS_POS_React_Shell::ticket()` trả null khi không được dùng POS; trang `/pos/` và trang POS cũ trả 403 kèm mã. REST login-only (fallback, ticket, qr, qr/ready, einvoice/sale, einvoice/return-status) gọi thêm `site_denied()` trong permission_callback.
- Máy bán: `messageFor('POS-AUTH-FORBIDDEN_SITE')` dùng câu máy chủ, thiếu thì câu cố định. Không đổi cách tính, payload hay luồng bán.

### Kết quả

| Lệnh | Kết quả |
|---|---|
| ZIP `git archive` 638d40e1 → thư mục tgs_pos → build-release.ps1 | 598 mục |
| `POS_SECURITY_DISPOSABLE=1 test-security-matrix.php` qua 6 máy `php -S` + router (WP multisite tạm, MariaDB 10.11.18 cổng 33987) | **2631 đạt, 0 lỗi**. REST: subscriber2, customer2, nobody, staff3_on_site2, admin2_on_site3 bị 403 `POS-AUTH-FORBIDDEN_SITE` ở cả 105 route (525 kiểm); staff2, granted, admin2, network_admin không bị cổng chặn (356 kiểm). AJAX: 132 action × 4 vai trò có nonce bị cổng chặn (528 kiểm). Vé: 20 kiểm POS-SEC-07 (403, không vé, câu tiếng Việt, `/pos/` 403 có mã); 4 vai trò được phép nhận vé `pos:sell` đúng `blog_id`; thu hồi cấp quyền → chặn ngay. KNOWN SEC-01/02/03 = 0 (trước 199 mỗi mục), SEC-04 còn 2 (2 action mở có chủ đích), SEC-05 còn 3 |
| Lượt 1 (trước sửa trang POS cũ) | 2626/5: trang `/pos/` của người bị chặn trả trang cũ với 200 → sửa `render_access_denied()` trả 403 + mã |
| 9 bộ REST | 268/268: thiết lập 41, quỹ 46, backoffice 23, đề nghị 51, einvoice-thao-tác 2, ketoan-orders 21, kho-chuyển 34, kho-tồn-xuất 32, react-backoffice 18 |
| bridge-trace-rest · legacy-script-loader · hiệu-ứng-dịp-lễ · phiếu-chuyển-tiền-theo-shop · hàng-rào-cầu-join · header-menu · mặc-định-react | 8/8 · 6/6 · 20/20 · 10/10 · 14/14 · 9/9 · 14/14 |
| `test-plugin-lifecycle.php` snapshot (ZIP 52973b95) → compare (ZIP 638d40e1) → cycle | 7/7 (139 bảng, 33 tuỳ chọn site, 9 mạng) · 17/17 |
| `php -n test-legacy-route-parity.php` · `test-price-rules.php` · `php -l` | 56/56 · tất cả đạt · 191/191 |
| npm run gates | 17/18: GATE-4 đạt; GATE-1 đỏ vì POS-SEC-08 chưa có test trong repo (có từ trước, chờ chủ quyết) |
| npm run gates:test | 24/25: canary mới cho cổng AJAX trung tâm đạt; ca "repo thật" đỏ cùng lý do GATE-1 |
| npm run check | tsc, ESLint, 326 module 0 vòng, Vitest 166 tệp 1493/1493 |
| E2E_PORT=5281 npx playwright test --workers=3 | 180/180 |
| E2E_WP_PORT=5291 npm run e2e:wp | 3/3 |
| npm run build:hybrid | đạt (còn cảnh báo chunk lớn); dist commit sau cùng |

Sau khi chạy: tắt 6 máy php -S, nạp lại dump phase_test trước lượt (177 bảng, 0 người dùng sec_*), trả thư mục plugin thử từ bản tar trước lượt, tắt MariaDB tạm. Không ghi CSDL site thật (chỉ SELECT để đo rủi ro), không đụng kế toán docker 8088. Không chạy lại local-staging kế toán: WP đã từ chối cấp vé trước khi gọi kế toán (mục 2b).

Còn mở: SEC-05 (nopriv ghi log), SEC-08 (kế toán bán chéo chi nhánh, ngoài repo); site bật phân quyền vẫn chặn cả quản trị mạng chưa được cấp (giữ luật cũ của trang POS); số rủi ro khoá ngoài chỉ đo trên máy local.

## Tích hợp đợt 2 · 22/12/2026 · feat/pos-tich-hop-framework-dot2

Nhánh từ feat/pos-tich-hop-framework-dot1 (52973b95), worktree riêng. Gộp --no-ff theo thứ tự: feat/pos-sua-nho-dot2 (03640bf1) → 3e5f14b1, feat/pos-react-theo-doi-san-pham (b18b06f8) → 0a41451c, feat/pos-va-quyen-ban-hang (33e72ea3, đường bán, một commit gộp riêng để vẫn PR riêng theo I-0) → 9af7a340; dist build:hybrid 9a3d5689 (mã đã kiểm). origin/main 46412c83 và origin/dev e3e28c51 không đổi khi fetch nên không gộp thêm.

Xung đột và cách giải:

| Tệp | Cách giải |
|---|---|
| include/class-tmdpos-init.php | Giữ bảng tmdpos_legacy_pages() (sửa nhỏ), bỏ nhánh riêng "Pos Expiring còn template thật". Pos Expiring đi chung đường mark_retired_page → redirect_legacy_page → redirect_retired: 302 /pos/expiring-products/ giữ query, trong khung 410 kèm link _top (hành vi nhánh Theo dõi sản phẩm). |
| tests/test-legacy-route-parity.php (gộp tự động, sửa kỳ vọng) | 0 trang cũ còn template thật; Pos Expiring được kiểm 302 / 410 như mọi trang cũ; loader không còn redirect_retired('pos-expiring.php') riêng: 146 PASS. |
| react/scripts/gates/baseline.json | Gốc 52973b95 trừ hợp mọi mục các nhánh đã gỡ: GATE-4 −119 (sửa nhỏ 10, Theo dõi 1, vá quyền 108), RULE-7 −21, RULE-8 −12, GATE-5 −1; ghi chú GATE-5 docs/tailieuviettel.text lấy bản sửa nhỏ. Chỉ thêm p0-without-test:POS-SEC-08 (chủ đã duyệt). Kết quả chỉ là dòng xoá so với bản sửa nhỏ. |
| include/class-tgs-pos-expiring-products.php, includes/class-tgs-pos-kho-ton-xuat-rest.php | AJAX và REST Theo dõi sản phẩm hỏi luật quyền chung (site_denied → TGS_POS_Permission::site_access_error) đúng một lần ở mỗi lớp, thay vì site_denied rồi current_user_can_use_pos (cùng luật, hỏi hai lần). Hành vi không đổi. Cổng trung tâm (rest_request_before_callbacks, admin_init ưu tiên 0) vẫn chặn trước handler; hook nhật ký request_passes chỉ quyết có ghi hay không, chạy sau cổng. |
| docs (VALIDATION, MIGRATION, CHANGELOG, FRAMEWORK, VIEWS, ACCEPTANCE-CHECKLIST, REGRESSIONS) | Giữ bằng chứng cả hai phía; VIEWS 36/36; POS-SEC-08 giữ ghi chú baseline đã duyệt; GATE-5 lấy bản sửa nhỏ. |
| react/dist | Không giải từng tệp: giữ tạm một phía, cuối cùng dựng lại bằng build:hybrid và commit sau cùng. |

Cổng tự động trên 9a3d5689 (PHP 8.2.29):

| Lệnh | Kết quả |
|---|---|
| npm ci | đạt |
| npm run check × 2 | cả hai xanh, không timeout: tsc, ESLint, architecture 329 module 0 vòng + 5/5, contract 43 call site, Vitest 167 tệp 1523/1523 |
| npm run gates · gates:test | 18/18 · 25/25. GATE-4: 75 endpoint REST, 0 public, 0 login-only, 110 action AJAX qua TGS_POS_Rest_Guard::ajax_gate, 2 nopriv, baseline 2. GATE-1: 10 dòng P0, 8 có test, 2 mục baseline (BRANCH_CHANGED, POS-SEC-08 đã duyệt). GATE-7: 298 đăng ký, 0 mất, 2 mới |
| node --test tools/{reconcile-pos,reconcile-fallback,trace-legacy-scripts}.test.mjs react/scripts/check-api-contract.test.mjs · check-architecture.test.mjs | 17/17 · 5/5 |
| check-wp-rest-contract.mjs | 89 thao tác có tài liệu khớp 93 đăng ký |
| php -l mọi tệp PHP tracked | 190/190, 0 lỗi |
| PHP độc lập | route parity 146 PASS · network-pos-permissions 17 · sec-log-hooks 102 · price-rules 11 PASS · promo-migrate tất cả PASS · de-nghi-uu-tien-ton 5/5 · qr-relay 3/3 |
| Playwright đầy đủ E2E_PORT=5284 --workers=3, 4 lượt | 192/192 · 191/192 · 192/192 · 192/192 (lượt 3, 4 có --trace retain-on-failure) = 767/768. Lỗi duy nhất: POS-TEST-05 trang trắng ở excel-export.spec.ts:81 (stock-ledger) lượt 2; chưa bắt được trace; chạy riêng 3/3 đạt |
| npm run e2e:wp (E2E_WP_PORT=5294) | 3/3 (build thường; sau đó dựng lại hybrid) |
| npm run build:hybrid × 2 | trùng byte (băm cây 19f1c830…), 150 tệp, manifest 137 mục, 138 tham chiếu, 0 thiếu, 0 tệp chứa dev/api, có chunk ExpiringProductsPage |
| git archive 9a3d5689 → thư mục tgs_pos → build-release.ps1 | ZIP 487 mục, 0 mục docs/, SHA-256 6CEB97C4EF3089A985BDC25349E03AC26387B3BAFFEE877E80AD8F03E5B226BF |
| ZIP bản trước: git archive 52973b95 → build-release.ps1 của chính 52973b95 | 598 mục, SHA-256 82D3E7E2508C744D3A5CC0CF873E1C658904D4099F33D183D93F0C5AB101BE22 |
| tools/Test-PosRelease.Tests.ps1 · Test-PosRelease.ps1 -PreviousArchive (ZIP 52973b95) | 7/7 · Archive verified 137 Vite entries · Rollback verified 556 tệp |
| run-gates --only GATE-5 --zip (ZIP mới) | PASS, 454 mục ZIP quét, 0 mới, 0 baseline cũ |

WordPress multisite tạm (pos-ci-f4e5f9c7, MariaDB 10.11.18 tạm cổng 33987, CSDL phase_test, 3 site, chặn HTTP ngoài, tắt cron). Trước lượt: dump phase_test (177 bảng, 0 người dùng sec_*) và tar thư mục plugin thử.

| Lệnh | Kết quả |
|---|---|
| Cài ZIP 52973b95 → test-plugin-lifecycle.php snapshot | 139 bảng, 27 tuỳ chọn site, 9 tuỳ chọn mạng |
| Cài đè ZIP 9a3d5689 → compare · cycle | 7/7 (cùng bảng, giữ số dòng, 0 đổi cột, 0 tuỳ chọn mới) · 17/17 (tắt / bật toàn mạng) |
| 9 bộ REST (WP_HOST=localhost, WP_BLOG=2) | 268/268: thiết lập 41, quỹ 46, backoffice 23, đề nghị 51, einvoice-thao-tác 2, ketoan-orders 21, kho-chuyển 34, kho-tồn-xuất 32, react-backoffice 18 |
| POS_SECURITY_DISPOSABLE=1 test-security-matrix.php qua 6 máy php -S (8765–8770) + router | 2602 đạt, 0 lỗi; liệt kê 110 thao tác REST, 130 action AJAX, nopriv: tgs_pos_vtb_list_transactions, tgs_pos_check_session. KNOWN: SEC-01 0, SEC-02 0, SEC-03 0, SEC-04 1 (check_session không nonce → 200), SEC-05 2 (nopriv check_session → 401, vtb_list_transactions → 403 -1), AJAX-OPEN 8 (check_session, log_logout_reason × 4 vai trò) |
| test-legacy-script-loader · test-mac-dinh-react · test-header-menu · test-bridge-trace-rest · test-hieu-ung-dip-le · test-phieu-chuyen-tien-theo-shop · test-hang-rao-cau-join | 6/6 · 14/14 · 9/9 · 8/8 · 20/20 · 10/10 · 14/14 |
| REST GET /tgs-pos/v1/expiring-products trên dữ liệu WP tạm (kịch bản tạm, không commit) | 8/8: route có đăng ký; ẩn danh 401; quản trị mạng all / has_hsd 200, dữ liệu trùng TGS_POS_Expiring_Products::payload (all: 1 sản phẩm, 50 đơn vị; has_hsd: 0); hsd_filter sai 400; người không vai trò 403 POS-AUTH-FORBIDDEN_SITE |
| HTTP trang cũ Pos Expiring (php -S, quản trị mạng) | /shop2/pos-expiring/ → 302 /shop2/pos/expiring-products/; ?hsd_filter=has_hsd giữ query; ?compact_embed=1 → 410 kèm link _top; ẩn danh → 302 trang đăng nhập |
| Trang mạng "POS Site Permissions" (settings.php?page=tgs-pos-site-permissions) | Quản trị mạng 200, liệt kê đủ site 1/2/3; quản trị site 3 (không phải quản trị mạng) 403 ở cổng lõi manage_network; gọi thẳng callback plugin cũng 403 (7/7). Chạy trong tiến trình với cổng của wp-admin/network/admin.php: WP tạm thiếu wp-admin/network/*.php và wp-includes/class-wp-admin-bar.php nên không mở được qua HTTP. |

Sau khi chạy: tắt 6 máy php -S; xoá hết bảng phase_test rồi nạp lại dump trước lượt (DROP DATABASE lỗi vì datadir tạm thiếu mysql.proc), dump lại so với dump trước: 0 dòng khác; trả thư mục plugin thử từ tar (danh sách tệp trùng); tắt MariaDB tạm. Không đụng CSDL site thật, không đụng kế toán docker.

## Test BRANCH_CHANGED và trace trang trắng · 22–23/12/2026 · feat/pos-test-branch-changed-trang-trang

Gốc 2311b0ec (feat/pos-tich-hop-framework-dot2). Không đổi logic bán (I-0): chỉ thêm test cho đường bán; sửa mã app chỉ ở hai màn kho (không thuộc đường bán).

GATE-1-F1 · BRANCH_CHANGED (P0):

| Test | Kết quả |
|---|---|
| src/api/branchChanged.test.ts (MSW) | 9/9: 401 → làm mới phiên sang chi nhánh khác → 409 BRANCH_CHANGED, đúng 1 POST ở chi nhánh gốc, 0 POST mang X-Branch mới, 0 đơn, classifyFailure = uncertain; quay về chi nhánh gốc gửi lại cùng khoá → 1 đơn; đối chứng cùng chi nhánh gửi lại 1 lần đúng khoá; lệnh đọc không khoá vẫn đi; đổi chi nhánh lúc POST đang bay (mất phản hồi) → không gửi lại, đơn ở chi nhánh gốc, gửi lại ở chi nhánh gốc = replay; đổi giữa hai lần thử IN_PROGRESS → 1 POST; thân đơn giữ chi nhánh lúc bấm; gửi bù dự phòng bị ngắt → đơn còn lại ở hàng đợi IndexedDB của chi nhánh gốc, chi nhánh mới không thấy / không gửi; khoá bootstrap và bản lưu bootstrap theo chi nhánh |
| src/features/checkout/branchChanged.checkout.test.tsx (useCheckout) | 2/2: tab giữ khoá + đơn, failure uncertain BRANCH_CHANGED; Gửi lại và Bán dự phòng bị chặn ở chi nhánh khác (0 POST); về chi nhánh gốc Gửi lại cùng khoá → 1 đơn, tab trống; ca mất phản hồi khi đổi chi nhánh → replay |
| e2e/branch-changed.spec.ts (màn bán, API giả) | 1/1: hai cửa hàng chung IndexedDB; đơn "chưa rõ" của cửa hàng gốc hiện ở cửa hàng khác, Gửi lại / Bán dự phòng bị chặn, 0 POST sang chi nhánh mới; về cửa hàng gốc Gửi lại cùng khoá, chốt được |
| Gỡ thử chốt chặn (không commit) | bỏ kiểm chi nhánh ở client.ts → 2 ca đỏ; ở orders.ts → 2 ca đỏ; ở useCheckout.send → ca hook và Playwright đỏ |
| npm run gates GATE-1 | PASS: 32 dòng, 10 P0, 9 có test; baseline chỉ còn POS-SEC-08 (chủ đã duyệt) |

POS-TEST-05 (E2E_PORT=5282, cấu hình tạm `--trace retain-on-failure` + ảnh khi hỏng + log máy chủ Vite; video không bật được vì thiếu ffmpeg của Playwright; cấu hình tạm không commit). Trước sửa 11 lượt đầy đủ 193 test: --workers=3 193 · 193 · 191 · 192; --workers=6 192 · 193 · 193.

| Lỗi | Bằng chứng | Nguyên nhân | Xử lý |
|---|---|---|---|
| keyboard.spec.ts:72 Xuất điều chỉnh (2/4 lượt --workers=3) | trace: dialog có ở snapshot 83974 ms, mất ở 83986 ms; yêu cầu chi tiết huỷ sau 5 ms; bản gắn log: keyup Enter trên nút Đóng rồi dialog bị gỡ; chạy riêng 5/30 hỏng (--workers=6) | Lỗi app: dòng bảng mở hộp ở keydown Enter không chặn mặc định, focus vào nút Đóng trước keypress nên Enter bấm luôn nút Đóng | preventDefault ở AdjustmentExportPage.tsx và ChuyenKhoPage.tsx; test khoTonXuat.test.tsx (đỏ khi gỡ sửa); sau sửa 60/60 và 30/30 |
| pay-method.spec.ts:24 (--workers=6) | trace: Esc 94249 ms, hộp tiền mặt xuất hiện 94614 ms | Đua trong test: hộp chỉ mở sau bước kiểm giỏ (GET /pos/stock) | Chờ hộp mở rồi Esc, kiểm hộp đóng |
| Trang trắng responsive.spec.ts /adjustment-export khổ 1366 (lượt --workers=3 thứ 3) | trace: /pos/@react-refresh net::ERR_CONNECTION_REFUSED 17 ms sau tài liệu, không IP; log Vite: "@vitejs/plugin-react can't detect preamble" ở src/components/ui/sonner.tsx:58; không có h1 sau 30 s | Cơ chế: preamble React Refresh không tải được → module đầu tiên ném lỗi → main.tsx không tới createRoot. Vì sao kết nối bị từ chối: CHƯA XÁC ĐỊNH | Không sửa mã. Đã loại trừ: net-log Edge 3 lượt --workers=6 (mọi kết nối [::1]:5282, 0 lần -102); 1000 kết nối cùng lúc vào Vite 0 từ chối; Windows chỉ từ chối khi >~232 kết nối chờ lúc vòng lặp Node bị chặn; nối lại cổng TIME_WAIT phía máy chủ được nhận |

Sau sửa (1)(2), 5 lượt đầy đủ liền --workers=3 có net-log: 193 · 193 · 193 · 193 · 193 = 965/965, 0 trang trắng.

Cổng trên nhánh:

| Lệnh | Kết quả |
|---|---|
| npm ci | đạt |
| npm run check × 3 | cả ba xanh: Vitest 169 tệp 1535/1535 |
| npm run gates · gates:test (PHP 8.2.29) | 18/18 · 25/25 |
| php -l mọi tệp PHP tracked | 190/190 |
| npm run build:hybrid × 2 | trùng byte, 150 tệp, 0 tệp chứa dev/api; dist đổi vì AdjustmentExportPage / ChuyenKhoPage |
| Chưa chạy trên nhánh này | e2e:wp, check-wp-rest-contract, Test-PosRelease, ma trận bảo mật trên WP (tests/test-security-matrix.php chỉ thêm nhãn ngoại lệ cho dòng KNOWN, php -l đạt, chưa chạy vì không dùng WP tạm) |

Ngoại lệ 3 action AJAX mở (chủ repo duyệt 23/12): tgs_pos_check_session (đã đăng nhập, không nonce, 200), check_session nopriv (401), vtb_list_transactions (403 ở nonce); lý do không ghi dữ liệu, không lộ thông tin. Ghi ở REGRESSIONS POS-SEC-04/05, nhãn KNOWN trong ma trận, ghi chú baseline GATE-4 của tgs_pos_check_session, PROGRESS tiêu chí 3.

## G1 · Máy bán không tin mù dữ liệu kế toán · 23/12/2026 · feat/pos-g1-kiem-du-lieu-ke-toan

Nhánh từ feat/pos-tich-hop-framework-dot2 (2311b0ec), worktree riêng. PR đường bán riêng (LUẬT I-0, chủ đã duyệt), pha G1 của kế hoạch độc lập kế toán. Tệp kế hoạch KE-HOACH-DOC-LAP-KE-TOAN.md nằm ở nhánh docs/pos-ke-hoach-doc-lap-ke-toan, không có trên nhánh này, nên kết quả G1 ghi ở đây. Không đổi cách tính tiền, payload gửi đi hay luồng bán; chỉ thêm kiểm ở chiều nhận.

### Thiết kế

| Hạng mục | Cách làm |
|---|---|
| Một lớp kiểm chung | `react/src/api/inbound/{rules,schemas,guard}.ts`. `request()` trong `api/client.ts` gọi `guardInbound()` sau khi đọc `body.data`, trước khi trả cho nơi gọi. Dùng zod 4.6.7 (đã có trong dependencies, trước đây src chưa dùng). Chỉ kiểm, trả nguyên dữ liệu gốc (không biến đổi), nên phản hồi hợp lệ đi đúng đường cũ. |
| Phạm vi | 27 endpoint đường bán: pos.bootstrap, catalog snapshot / search / barcode, stock, customers search / lookup / check, sequences.reserve, orders create / lookup / get / qr.confirm / qr.renew / cancel, returns, exchanges, shifts current / open / close, core.policies.evaluate, promo limits / quota, loyalty program / customer / voucher, vouchers.customer. Mọi phản hồi khác qua `request()` vẫn qua kiểm cấu trúc chung (khoá `__proto__` / `constructor` / `prototype`, số không hữu hạn, lồng > 32). |
| Luật hợp lý | Tiền nguyên 0…10 tỷ (giảm tiền Core cho phép số lẻ); thuế ∈ {0, 5, 8, 10, null} (đối chiếu CSDL kế toán local: chỉ 4 mức này); số lượng / tỉ lệ ĐVT ≤ 6 số lẻ (thang numeric của kế toán), tỉ lệ > 0; giới hạn mảng (danh mục 100.000 mã); trùng mã hàng; chi nhánh bootstrap / đơn khác chi nhánh máy; tồn trả mã không hỏi; dải số trùng, giảm dần, khác dãy `{shop}BT…` / `{shop}.B…` của chi nhánh (luật cấp số port từ modules/pos/api/domain/codes.ts), nhiều hơn số xin; tạo đơn trả id khác id gửi hoặc tổng khác `clientTotal` (trừ đơn gửi bù offline vì kế toán căn theo tiền đã thu); tổng tiền hàng / thuế khác cộng dòng, tổng vượt tiền hàng + thuế; khuyến mãi giảm ở dòng không có trong giỏ hoặc vượt tiền dòng. Bỏ sau rà soát vì dễ báo nhầm: so SĐT khách trả về (kế toán trả `mobile || phone`), so mã hàng dòng khuyến mãi. |
| Khi vi phạm | ApiError 502, mã `POS-API-BAD_RESPONSE` (sai kiểu / thiếu trường) hoặc `POS-API-IMPLAUSIBLE` (đúng kiểu, sai miền), giữ X-Request-Id, `retryable` để đường lùi sẵn có chạy: bootstrap → ảnh chụp cùng ngày + chế độ dự phòng; danh mục → bản IndexedDB cũ + cảnh báo `connection-warning`; khuyến mãi → kết quả đã nhớ; gửi bù → dừng, giữ hàng đợi; tạo đơn → không tự gửi lại (`orders.ts`), `classifyFailure` → “Chưa rõ đơn đã tạo”, không hiện màn thành công. Không ghi IndexedDB / state. Danh mục rỗng khi máy đang có hàng cũng bị bỏ. Lời nhắn tiếng Việt trong `core/messages/vi.ts`. |
| Nhật ký | `console.warn('[POS-API] inbound rejected', {code, endpoint, enforced, requestId, issues})`, issues chỉ `đường dẫn:luật` (tối đa 20), không giá trị, không SĐT, không token (có test). |
| Công tắc | wp-config `TGS_POS_STRICT_INBOUND=false` → BOOT.strictInbound=false → chỉ ghi nhật ký (khoá nguy hiểm vẫn chặn). Mặc định bật. Lùi nhanh không cần build lại. |

### Kết quả (máy local, i9-13900HX, Node 24, PHP 8.2.29)

| Lệnh | Kết quả |
|---|---|
| npm run check | đạt: tsc, ESLint, architecture 333 module 0 vòng, contract:check, Vitest 169 tệp 1600/1600 (trước nhánh 167 tệp 1523) |
| Vitest mới | `src/api/inbound/inbound.test.ts` 71 (34 phản hồi hợp lệ đi qua nguyên vẹn, gồm danh mục giả 7.626 mã và 346 mã lấy từ kế toán docker local chi nhánh CN01 qua port `toProducts`; test phủ: mọi endpoint có fixture hợp lệ; ca hỏng / độc từng endpoint: sai kiểu, giá âm, thuế 99%, chi nhánh lạ, tổng lệch dòng, dải số chi nhánh khác / giảm dần, gửi lại khác tổng / khác id, mảng quá lớn, `__proto__`; cấp client: 502 + requestId + lời Việt + nhật ký không PII, tắt công tắc, đơn không gửi lại + uncertain) · `src/application/bootstrapInbound.test.tsx` 2 · `catalogCache.test.ts` +4 |
| Test cũ phải sửa (chỉ dữ liệu giả, không nới kỳ vọng) | websiteLast / deviceId / ketoanModule.test.ts: stub bootstrap `{}` và `expiresAt: ''` thay bằng stub hợp lệ (`src/test/inboundFixtures.ts`); response.test.ts: mã mong đợi `BAD_RESPONSE` → `POS-API-BAD_RESPONSE` (vẫn requestId trace-123, 1 lần gọi). API giả: số phiếu theo mã shop của phiên (mặc định shop1 không đổi) để dải số khớp chi nhánh |
| Quét nhật ký toàn bộ Vitest sau khi bật lớp kiểm (trước khi thêm test mới) | 0 lần từ chối trên 1523 ca có sẵn |
| npm run gates · gates:test (PHP_BIN) | 18/18 · 25/25. GATE-1 thêm 2 dòng P0 có test; bỏ mục baseline RULE-10 cũ (evaluate nay có test) |
| check-wp-rest-contract.mjs · check-pos-call-sites.mjs · node --test check-api-contract.test.mjs | 89 thao tác khớp 93 đăng ký · đạt · 4/4 |
| Playwright đầy đủ E2E_PORT=5281 --workers=3 (API giả) | 194/194 trong 3,2 phút, gồm `e2e/inbound-guard.spec.ts` 2: danh mục hỏng → IndexedDB giữ fake-1, cảnh báo, giá 650.000; đơn bị sửa tổng → “Chưa rõ đơn đã tạo” kèm lời IMPLAUSIBLE, không màn thành công, đúng 1 POST, gửi lại sau khi hết lỗi → thành công cùng khoá |
| npm run build:hybrid | đạt, 150 tệp (bằng trước); tổng 4.736.607 → 4.840.478 byte (+103.871); chunk client 22.959 → 126.121 byte (9.384 → 38.600 gzip, +29 KB gzip do zod); JS gzip cộng dồn 1.037.525 → 1.124.928 |

Hiệu năng `inspectInbound` (Vitest, trung vị 15 lượt): danh mục 7.626 mã (417 mã nhiều ĐVT, JSON 1,76 MB) 15,7 ms (max 21,2; quét cấu trúc 3,9 + zod 9,0; so với JSON.parse 5,0). 76.260 mã (17,8 MB) 159,9 ms (max 178,4) → tuyến tính, không O(n²).

### Còn mở

- Giá 0 hoặc ×100 hợp kiểu chưa bắt được ở máy bán (cần so biên độ với bản lưu) — để G4 (cổng kiểm ở bridge).
- Nếu kế toán thật có giá lẻ đồng hoặc mã thuế ngoài {0, 5, 8, 10}, danh mục sẽ đứng ở bản cũ: lùi bằng `TGS_POS_STRICT_INBOUND=false`, đọc nhật ký `[POS-API]`. Chưa thử trên kế toán staging (docker local chỉ đọc để lấy mẫu, không tính VERIFIED).
- Băng “Chưa rõ đơn” vẫn cho “Bán dự phòng” như cũ (không đổi luồng theo I-0).
- Chunk client +29 KB gzip; nếu cần nhẹ hơn có thể chuyển zod/mini sau.



## Bỏ MSW khỏi bản hybrid và gỡ check_payment_status · 23/12/2026 · feat/pos-ban-bo-msw-sec09

PR đường bán riêng theo chủ chốt 23/12 (I-0): (A) bản hybrid không còn MSW, GET /pos/customers/check đi kế toán thật; (B) POS-SEC-09 gỡ action AJAX check_payment_status sau khi chứng minh không còn nơi gọi. Nhánh từ feat/pos-tich-hop-framework-dot2 @2311b0ec, worktree riêng. Commit: 2e382efd (A mã), af9f0817 (Vitest), 9bfa62da (B + RULE-4 quét dist + GATE-7), 21afb6f0 (vỏ /pos/ báo chưa nối), 5e19b947 (e2e bản mock), 5aec1b07 (e2e:hybrid), f3c9fae4 (.env.hybrid), da21790b (dist build:hybrid), tài liệu sau dist.

### A. Nút "+ Tạo khách" và MSW

- Nút: LegacyCustomerSearch.tsx (màn bán) → checkNewCustomer (api/hooks/backoffice.ts) → GET /pos/customers/check?phone&name. `exists` → chọn khách cũ + hiện câu máy chủ; `new` → chọn khách (tên + SĐT, chưa có mã), khách vào danh mục cùng đơn đầu; lỗi → hiện câu ApiError, không chọn khách.
- MSW trả (src/mocks/handlers/group-b/customers.ts): kiểm SĐT 10 số / tên, tra db giả theo SĐT, cùng câu chữ với kế toán. Bên sở hữu thật: kế toán, module pos, action `pos.customer.check` (open-ketoan modules/pos/api/actions/customer-check.ts, có trên main 9ac3abeda và dev), permission `pos:sell`, câu báo trùng từng chữ. Không cần route WP mới, không gọi tsm; openapi/pos.yaml đã có /pos/customers/check (fingerprint không đổi).
- Nguyên nhân: route không có trong POS_MODULE_ROUTES nên ở bản hybrid MSW trả lời dù gốc API là kế toán.
- Rà mọi yêu cầu còn đi MSW ở bản hybrid cũ (Vite SSR nạp handler, lọc theo VITE_API_REAL của .env.hybrid): 157 handler, còn 6 handler MSW trả lời: GET /pos/customers/check (màn bán — đã nối), GET /pos/promotions (tắt khi KETOAN_MODULE — khuyến mãi do Core tính), POST /pos/auth/exchange và /pos/auth/refresh (khi KETOAN_MODULE đăng nhập qua Core /auth/wp-sso và xin vé mới ở WP), POST /pos/customers và POST /pos/payments/qr/notify (không còn nơi gọi trong src). Chỉ customers/check có nơi gọi thật ở bản hybrid. Không còn route nào cần nối thêm.
- Sửa: POS_MODULE_ROUTES thêm GET /pos/customers/check; main.tsx nạp MSW chỉ khi VITE_API_MODE không phải hybrid / real (cùng điều kiện route /dev/api, Vite bỏ nhánh lúc build); vite.config `dropMockWorker` xoá dist/mockServiceWorker.js ở bản hybrid / real (bản mock giữ: e2e:wp vẫn có tệp); vỏ /pos/ (class-tgs-pos-react-shell.php) thiếu gốc kế toán mà bản dựng không mang API giả thì báo "Cửa hàng chưa nối phần mềm kế toán" thay vì mở màn bán hỏng (trước: bán bằng dữ liệu giả). __mockApi.override chỉ có ở bản mock cho e2e.
- RULE-4: quét react/dist (tệp tracked) và ZIP (khi --zip) tìm mockServiceWorker / setupWorker / __mockApi / msw / INTEGRITY_CHECKSUM / ApiCheckPage; hai import mock (main.tsx → @/mocks/browser, router.tsx → @/features/dev/ApiCheckPage) chuyển từ baseline RULE-4-F1 sang config.approvedPrivateImports kiểu `clean-dist`, tự huỷ khi bản dựng còn dấu vết. Chạy thử với ZIP 2311b0ec: FAIL (mockServiceWorker.js + 2 chunk + 2 import hiện lại).

### B. POS-SEC-09

- Rà nơi gọi `check_payment_status` / `tgs_pos_check_payment_status` / `force_commit`: rg -uu toàn bộ wp-content/plugins, themes, mu-plugins của site local (trừ node_modules, .git, docs): chỉ còn đăng ký + hàm ở class-tgs-pos-ajax-order.php, chú thích ở class-tgs-pos-qr-manual-confirm.php / class-tgs-pos-sale-guard.php, snapshot GATE-7. 0 nơi gọi trong assets, templates, react/src, react/dist, e2e, pos-sw.js, wp_localize / inline. Nơi gọi cuối (assets/js/pos-payment.js: `formData.append("action", "tgs_pos_check_payment_status")`) gỡ ở b1147284 (21/12). Không tìm trong CSDL site thật (không đụng).
- Gỡ add_action + hàm (193 dòng); giữ regenerate_payment_qr (cùng mẫu nonce cũ + đăng nhập — chỉ báo, chưa sửa), save_order, commit_pos_sale. Hàm phụ hết nơi gọi (get_committed_sale_id, acquire_runtime_lock, sync_pending_online_payment) để nguyên (I-0, gỡ sau nếu chủ muốn).

### Kiểm (PHP 8.2.29)

| Lệnh | Kết quả |
|---|---|
| npm ci | đạt |
| npm run check | xanh: tsc, ESLint, architecture 329 module 0 vòng + 5/5, contract "OpenAPI fingerprint matches and 43 direct POS call sites", Vitest 169 tệp 1534/1534 (+2 tệp, +11 test) |
| Vitest mới | LegacyCustomerSearch.test.tsx 5/5 (mới, đã có, 503, 403, 422; câu hiện = câu ApiError như cũ) · customerCheckHybrid.test.ts 6/6 (gốc kế toán …/api/v1/m/pos/customers/check, query phone + name + branch, Bearer phiên Core, 403 / 422 → ApiError, main.tsx không nạp MSW ở hybrid / real, route trong POS_MODULE_ROUTES) |
| npm run gates · gates:test | 18/18 · 27/27 (thêm 2 canary RULE-4 clean-dist). RULE-4: 2043 import, 2 import mock được duyệt, mockLeaksInBuild 0, dist quét 137 tệp. GATE-4: 109 action AJAX (trước 110). GATE-7: 297 đăng ký (trước 298), snapshot bỏ đúng action:wp_ajax_tgs_pos_check_payment_status |
| run-gates --only GATE-5,RULE-4 --zip (ZIP mới) · --only RULE-4 --zip (ZIP 2311b0ec) | PASS, 449 mục ZIP quét · FAIL như mong đợi (mock-in-dist ×3 + 2 import) |
| node --test tools/{reconcile-pos,reconcile-fallback,trace-legacy-scripts}.test.mjs + check-api-contract.test.mjs | 17/17 |
| check-wp-rest-contract.mjs | 89 thao tác có tài liệu khớp 93 đăng ký (không đổi: không thêm route WP) |
| php -l mọi tệp PHP tracked | 191/191, 0 lỗi |
| PHP độc lập | test-sec09-check-payment-status 15/15 (trên 2311b0ec: 2 FAIL đúng chỗ) · route parity 146 · network-pos-permissions 17 · sec-log-hooks 102 · price-rules, promo-migrate, de-nghi-uu-tien-ton đạt · qr-relay 3/3 |
| Playwright đầy đủ E2E_PORT=5281 --workers=3 | 196/196 (192 + 4 customer-check.spec.ts: mới, đã có, 403, lỗi máy chủ) |
| npm run e2e:wp (E2E_WP_PORT=5291, bản mock) | 3/3; dist bản mock vẫn có mockServiceWorker.js |
| npm run build:hybrid × 2 | trùng byte (băm cây cb10fbeb25838a18), 144 tệp, manifest 132 mục, 133 tham chiếu, 0 thiếu (trước 150 / 137). 0 tệp chứa mockServiceWorker, setupWorker, __mockApi, msw, INTEGRITY_CHECKSUM, ApiCheckPage, dev/api; không có dist/mockServiceWorker.js |
| npm run e2e:hybrid (E2E_HYBRID_PORT=5293, bản hybrid đã dựng) | 1/1: 0 service worker, không `__mockApi`, 0 yêu cầu mockServiceWorker / mock-sw; "+ Tạo khách" → GET {kế toán}/pos/customers/check?phone=0911444555&name=Khách Hybrid&branch=… 200, chọn khách; bán trọn đơn POST {kế toán}/pos/orders 201; 403 → câu máy chủ, không chọn khách. Bản hybrid gọi 22 yêu cầu / 14 đường, tất cả tới gốc vỏ (kế toán …/m, Core …/api/v1, /wp-json): auth/wp-sso, pos/bootstrap, catalog/snapshot, customers, customers/check, promo/limits, stock, sequences/reserve, orders, loyalty/program, policies, policies/evaluate (404 ở máy chủ giả: fake API không có), wp-json tgs-pos/v1/qr/ready |
| git archive HEAD → thư mục tgs_pos → build-release.ps1 | ZIP 482 mục, 0 docs/, 0 mockServiceWorker.js, 0 tệp dist có dấu vết MSW; SHA-256 655B78EA8105A418DCEC445F37F0943C2E7AD9CE2F3BE58F6D12DBE4BE0BFE39 |
| ZIP bản trước: git archive 2311b0ec → build-release.ps1 của chính 2311b0ec | 487 mục, có react/dist/mockServiceWorker.js, 3 tệp dist có dấu vết MSW; SHA-256 DDAE00A5556018B119E7CCE16C5A0631A9BFC8DB28597F245D9A3B6211F22EC4 |
| Test-PosRelease.Tests.ps1 · Test-PosRelease.ps1 -PreviousArchive (ZIP 2311b0ec) | 7/7 · Archive verified 132 Vite entries · Rollback verified 454 tệp |

### WP multisite tạm (MariaDB 10.11.18, cổng 33987; ZIP mới cài thay plugin; sao lưu CSDL + thư mục plugin trước lượt)

| Lệnh | Kết quả |
|---|---|
| Vòng đời: snapshot ZIP 2311b0ec → cài ZIP mới · chu trình kích hoạt / tắt / bật lại | 139 bảng, 27 tuỳ chọn site, 9 tuỳ chọn mạng; so sánh 7/7 · 17/17 |
| 9 bộ REST (thiet-lap 41, quy 46, backoffice 23, de-nghi 51, einvoice-thao-tac 2, ketoan-orders 21, kho-chuyen 34, kho-ton-xuat 32, react-backoffice 18) | 268/268 |
| tests/test-security-matrix.php (6 máy php -S) | lượt 1: 2600/1 — FAIL là thăm dò SLEEP trên tgs_pos_poa_list_requests 2713 ms (< 3000 ms: máy bận, không phải SQLi; action không đổi ở nhánh này) · lượt 2: 2601/0. 110 thao tác REST, 129 action AJAX (trước 130); nopriv: vtb_list_transactions, check_session; KNOWN SEC-05 2, SEC-04 1, AJAX-OPEN 8. Phần 5b mới: action không còn đăng ký; nhân viên shop khác có nonce + force_commit=1 → 400 "0"; ẩn danh → 400 "0"; regenerate_payment_qr vẫn đăng ký |
| test-mac-dinh-react · test-legacy-script-loader · test-header-menu · test-bridge-trace-rest · test-hieu-ung-dip-le · test-phieu-chuyen-tien-theo-shop · test-hang-rao-cau-join | 15/15 (thêm kiểm bundle_has_mock_api khớp dist/mockServiceWorker.js) · 6/6 · 9/9 · 8/8 · 20/20 · 10/10 · 14/14 |
| Vỏ /pos/ trong tiến trình (kịch bản tạm, không commit; quản trị mạng, site 2) | không TGS_POS_API_BASE + dist hybrid → "Cửa hàng chưa nối phần mềm kế toán"; không TGS_POS_API_BASE + chép mockServiceWorker.js vào dist → mở vỏ (__POS_BOOT__); có gốc …/m → nhánh accounting_ready như cũ (site tạm chưa nối kế toán nên báo chưa nối). wp-config và dist trả lại sau thử |
| GET /pos/customers/check với kế toán thật | **chưa chạy**: kế toán docker không chạy, không bật; không có route WP mới để thử trên WP tạm. Bằng chứng gọi đúng gốc: Vitest customerCheckHybrid + e2e:hybrid |

Sau khi chạy: tắt 6 máy php -S (chỉ tiến trình của WP tạm); xoá hết bảng phase_test rồi nạp lại dump trước lượt, dump lại so với dump trước: 0 dòng khác (480419 byte cả hai, 177 bảng, 0 người dùng sec_*); trả thư mục plugin thử từ tar (355 tệp, trùng danh sách); wp-config trùng bản trước; tắt MariaDB tạm. Không đụng CSDL site thật, không đụng kế toán docker.

## Công tắc "Bắt buộc nối kế toán mới cho bán" (Q1) · 23/12/2026 · feat/pos-ban-bo-msw-sec09

Hoàng chốt Q1 23/12: shop CHƯA TỪNG nối kế toán thì không cho bán, nhưng qua công tắc theo site để luật P-0 còn đường bán độc lập (dữ liệu nhập tay ở tsm, sau này app máy tính). Cùng nhánh, sau các commit ở mục trên. Commit: da6186f3 (cổng sale_gate + công tắc + test), 6f97d00a (route parity + GATE-7 snapshot), tài liệu sau. Không đổi React, không dựng lại dist (build:hybrid lại trùng byte bản đã commit da21790b).

- Cổng `TGS_POS_React_Shell::sale_gate($blog)` thay kiểm "bản dựng có API giả" (bỏ `bundle_has_mock_api`), dùng cho /pos/ (maybe_render) và màn bán cũ trong khung (redirect_legacy_page):
  - **đã nối** = TGS_POS_API_BASE …/m VÀ cầu nối có địa chỉ + khoá cho shop (`TGS_Acc_Api_Client::for_blog()->ready()` — chỉ đọc cấu hình, không gọi mạng) → mở vỏ React. Kế toán sập / mất mạng vẫn là "đã nối": vỏ mở, React vào bán dự phòng bằng bản khởi động + giỏ đã lưu (e2e checkout "mở trang khi đã mất mạng…", "đang bán thì rớt mạng…").
  - **chưa từng nối + công tắc BẬT** (mặc định, không có option = bật) → "Cửa hàng chưa nối phần mềm kế toán" (503).
  - **chưa từng nối + công tắc TẮT** → không chặn nhưng **chưa có đường bán độc lập** → "Chế độ bán độc lập chưa sẵn sàng (giai đoạn G3+G5)" (503), không vỏ React, không API giả. Giai đoạn G3+G5 bật bằng filter `tgs_pos_standalone_sale_ready` (mặc định false).
- Tuỳ chọn site `tgs_pos_require_accounting` ('0' = tắt; giá trị khác / vắng = bật). Đổi ở Quản trị → POS → Nối kế toán (manage_options của đúng shop) hoặc cột mới ở màn mạng Cài đặt → POS React (quản trị mạng). Lưu qua admin-post `tgs_pos_require_accounting_save` (không có nopriv), nonce theo shop `tgs_pos_require_accounting_save_<blog>`, kiểm quyền trước nonce; shop không tồn tại bị từ chối.

| Lệnh | Kết quả |
|---|---|
| tests/test-cong-tac-noi-ke-toan.php (WP tạm, ZIP mới; TGS_BRIDGE_DIR = mã cầu nối open-ketoan-bridge của máy local, chỉ nạp 3 lớp đọc cấu hình) | 38/38, 0 SKIP. Mặc định bật / '0' tắt / giá trị lạ vẫn bật; bảng quyết định sale_gate 4 ca + filter độc lập (bật thì vẫn chặn); **chạy maybe_render thật trong tiến trình con**: 1a bật + không TGS_POS_API_BASE → trang chưa nối 503; 1b bật + gốc …/m, cầu nối chưa có → trang chưa nối 503; 2 tắt + chưa nối → "Chế độ bán độc lập chưa sẵn sàng (giai đoạn G3+G5)" 503, không vỏ, không dấu vết API giả, 0 yêu cầu mạng; 2b tắt + filter → mở vỏ; 3 đã nối (cầu nối trỏ localhost:9, kết nối bị từ chối) với công tắc bật và tắt → mở vỏ React, không trang chưa nối, 0 yêu cầu tới kế toán. Quyền: ẩn danh, biên tập viên shop, nonce sai, nonce của shop khác, quản trị shop A đổi shop B, quản trị shop B đổi shop A, shop không tồn tại → bị từ chối, không đổi; quản trị shop tắt / bật shop mình → lưu; back=network của quản trị shop vẫn về trang shop; quản trị mạng đổi shop B từ màn mạng → lưu, về màn mạng; trang "Nối kế toán" từ chối biên tập viên, có công tắc + nonce đúng shop cho quản trị shop; màn mạng 3 shop / 3 công tắc. Sau chạy: trả tuỳ chọn, xoá người dùng thử (0 cttest_* còn lại) |
| tests/test-legacy-route-parity.php (độc lập) | 148/148 (146 + 2: màn bán cũ trong khung khi chưa từng nối: bật → trang chưa nối 503, tắt → bán độc lập chưa sẵn sàng 503). Mặc định mô phỏng shop đã nối nên đường 302 / 410 giữ như cũ |
| tests/test-mac-dinh-react.php (WP tạm, ZIP mới) | 15/15 (thay kiểm bundle_has_mock_api bằng "bỏ đường mở màn bán bằng API giả") |
| npm run check · gates · gates:test | xanh (Vitest 169 tệp 1534/1534, 329 module 0 vòng, fingerprint khớp, 43 nơi gọi) · 18/18 (GATE-4: 109 action AJAX, 186 tệp PHP phát hành, 0 thiếu chặn; GATE-7: 300 đăng ký, snapshot thêm action:admin_post_tgs_pos_require_accounting_save + submenu bizgpt-tmd-pos>self::REQUIRE_ACCOUNTING_PAGE) · 27/27 |
| php -l · PHP độc lập | 192/192 · sec09 15/15, network-pos-permissions 17, sec-log-hooks 102, price-rules / promo-migrate / de-nghi-uu-tien-ton đạt, qr-relay 3/3 |
| node --test tools (3) + check-api-contract.test · check-wp-rest-contract | 17/17 · 89 ↔ 93 (không thêm route WP) |
| Playwright E2E_PORT=5282 --workers=3 · e2e:wp E2E_WP_PORT=5292 · e2e:hybrid E2E_HYBRID_PORT=5293 | 196/196 · 3/3 · 1/1 |
| build:hybrid | trùng byte react/dist đã commit (0 tệp đổi), 0 dấu vết API giả, không mockServiceWorker.js |
| git archive HEAD → build-release.ps1 · Test-PosRelease -PreviousArchive (ZIP 2311b0ec) · Tests.ps1 · run-gates --only GATE-5,RULE-4 --zip | ZIP 483 mục (thêm test-cong-tac-noi-ke-toan.php), 0 docs/, 0 mockServiceWorker; SHA-256 00C4186CB2FFECB358F3690F85773DD1FDEB55BAC3022E377E19DE82CC612E0A · Archive 132 Vite entries, Rollback 454 tệp · 7/7 · PASS (450 mục quét) |
| WP tạm: vòng đời (ảnh chụp ZIP 2311b0ec → ZIP mới) · chu trình | 7/7 · 17/17 (139 bảng, 27 tuỳ chọn site, 9 tuỳ chọn mạng — tuỳ chọn mới không tự ghi khi kích hoạt) |
| WP tạm: 9 bộ REST | 268/268 (41 + 46 + 23 + 51 + 2 + 21 + 34 + 32 + 18) |
| WP tạm: tests/test-security-matrix.php (6 máy php -S) | 2601/0 ngay lượt đầu; 110 thao tác REST, 129 action AJAX, nopriv: vtb_list_transactions, check_session; KNOWN SEC-05 2, SEC-04 1, AJAX-OPEN 8 (admin-post không phải AJAX nên không vào ma trận — quyền đổi công tắc kiểm ở test-cong-tac) |
| WP tạm: legacy-script-loader · header-menu · bridge-trace-rest · hieu-ung-dip-le · phieu-chuyen-tien-theo-shop · hang-rao-cau-join | 6/6 · 9/9 · 8/8 · 20/20 · 10/10 · 14/14 |
| POST admin-post.php qua HTTP (php -S) | **không chạy được**: WP tạm thiếu wp-includes/class-wp-admin-bar.php nên mọi trang wp-admin trả 500 (như lần trước với trang mạng); quyền đổi công tắc chỉ có bằng chứng trong tiến trình (test-cong-tac) |

Sau khi chạy: lượt gỡ lỗi tay để lại tuỳ chọn `tgs_pos_require_accounting = 1` ở blog 2 (tiến trình con chạy riêng không trả) — đã xoá trước vòng đời ảnh chụp mới và trước bộ test chính; tắt 6 máy php -S của WP tạm; xoá hết bảng phase_test, nạp lại dump trước lượt, dump lại so: 0 dòng khác (480419 byte, 177 bảng, 0 người dùng sec_* / cttest_*); trả thư mục plugin từ tar (355 tệp); wp-config trùng bản trước (tạm thêm điều kiện TGS_TEST_NO_API_BASE trong lúc chạy); tắt MariaDB tạm. Không đụng CSDL site thật, không đụng kế toán docker; mã cầu nối của site local chỉ được đọc (require 3 lớp trong tiến trình test của WP tạm), không sửa.

**Còn thiếu / giới hạn:** chưa có đường bán độc lập (G3+G5) nên tắt công tắc chỉ đổi lời báo; "đã nối" dựa vào cấu hình cầu nối — tắt plugin cầu nối ở shop đã nối thì shop bị coi là chưa nối (lời báo chưa nối / bán độc lập chưa sẵn sàng), không vào bán dự phòng.

## Dấu "đã từng nối kế toán" (P-0) · 23/12/2026 · feat/pos-ban-bo-msw-sec09

Hoàng duyệt 23/12: sửa giới hạn ghi ở mục Q1 (shop đã nối mà plugin cầu nối tắt / mất cấu hình bị coi là chưa nối và chặn bán — trái P-0). Commit 881dd3d3 (mã + test + GATE-7), tài liệu sau. Không đổi React; dist không dựng lại (build:hybrid trùng byte bản đã commit).

- Tuỳ chọn site `tgs_pos_ketoan_linked_at` (giờ unix, autoload — đọc trong alloptions, không thêm truy vấn khi mở trang). Nơi ghi: `sale_gate` khi thấy shop đã nối (TGS_POS_API_BASE …/m + `TGS_Acc_Api_Client::for_blog()->ready()`, vẫn bọc class_exists) — chỉ đọc cấu hình, không gọi kế toán. Ghi bằng `add_option` (không ghi đè), không có đường tự xoá; kích hoạt plugin không tạo dấu.
- `sale_gate`: đã nối → ghi dấu (nếu chưa có) + mở; có dấu → mở (cầu nối tắt / mất cấu hình / ready() sai → React bán dự phòng); không dấu + công tắc bật → trang chưa nối; không dấu + tắt → như cũ (bán độc lập chưa sẵn sàng).
- Màn mạng POS React: cột "Đã từng nối kế toán" (ngày giờ hoặc "chưa") + nút "Xoá dấu đã nối" (xác nhận trên trình duyệt) → admin-post `tgs_pos_ketoan_linked_clear`: chỉ quản trị mạng, nonce theo shop, shop phải tồn tại, không có nopriv.

| Lệnh | Kết quả |
|---|---|
| tests/test-cong-tac-noi-ke-toan.php (WP tạm, ZIP mới, POS_SECURITY_DISPOSABLE=1) | 64/64, 0 SKIP. Bảng quyết định: đã nối → ghi dấu (giờ hiện tại), chưa nối → không ghi; có dấu + cầu nối chưa sẵn sàng (bật / tắt) → shell; đã nối lại khi có dấu → giữ giá trị cũ. Tiến trình con chạy maybe_render thật: lần đầu đã nối (kế toán sập, localhost:9) → ghi dấu; có dấu + không có lớp cầu nối (plugin tắt) → mở vỏ, 0 yêu cầu kế toán; có dấu + có lớp cầu nối nhưng mất cấu hình (ready() sai), công tắc bật và tắt → mở vỏ, 0 yêu cầu; đã nối lại → dấu giữ 12345; không dấu + bật + mất cấu hình → trang chưa nối 503, không ghi dấu. Vòng đời: tắt rồi kích hoạt plugin toàn mạng → không shop nào có dấu. Xoá dấu: ẩn danh, quản trị shop, nonce sai, nonce shop khác, shop không tồn tại → bị từ chối, dấu còn; quản trị mạng + nonce đúng → xoá, về màn mạng. Màn mạng: nút xoá đúng số shop có dấu. Sau chạy: trả tuỳ chọn gốc (0 dòng tgs_pos_ketoan_linked_at / tgs_pos_require_accounting còn lại, 0 cttest_*) |
| tests/test-legacy-route-parity.php | 149/149 (+1: màn bán cũ trong khung, có dấu mà cầu nối tắt → 410 dẫn về màn bán React như shop đã nối) |
| npm run check · gates · gates:test | Vitest 1534/1534, 329 module 0 vòng · 18/18 (GATE-7 301 đăng ký, snapshot thêm action:admin_post_tgs_pos_ketoan_linked_clear) · 27/27 |
| php -l · PHP độc lập · node tools · WP REST contract | 192/192 · sec09 15, network-perms 17, sec-log 102, qr-relay 3, price-rules / promo-migrate / de-nghi đạt · 17/17 · 89 ↔ 93 |
| build:hybrid · ZIP (git archive HEAD → build-release.ps1) · Test-PosRelease -PreviousArchive (2311b0ec) · Tests.ps1 · GATE-5 + RULE-4 --zip | trùng byte dist (0 tệp đổi, 0 dấu vết API giả) · 483 mục, 0 docs/, 0 mockServiceWorker; SHA-256 B917AD0146203CF715BCD521149D8A4C5CA661EFC56E3918BC4F68D4DD9DE8A4 · Archive 132 Vite entries, Rollback 454 tệp · 7/7 · PASS |
| WP tạm: vòng đời (ảnh chụp ZIP 2311b0ec → ZIP mới) · chu trình · 9 bộ REST | 7/7 · 17/17 (139 bảng, 27 tuỳ chọn site, 9 mạng) · 268/268 |
| WP tạm: tests/test-security-matrix.php (6 máy php -S) · legacy-script-loader · header-menu · bridge-trace-rest · hieu-ung-dip-le · phieu-chuyen-tien-theo-shop · hang-rao-cau-join · mac-dinh-react | 2601/0 ngay lượt đầu (110 thao tác REST, 129 action AJAX, nopriv như cũ; admin-post không thuộc ma trận) · 6/6 · 9/9 · 8/8 · 20/20 · 10/10 · 14/14 · 15/15 |
| Playwright / e2e:wp / e2e:hybrid | không chạy lại lượt này (React và dist không đổi; lượt Q1 ngay trước: 196/196, 3/3, 1/1) |

Sau khi chạy: tắt 6 máy php -S của WP tạm; nạp lại dump CSDL trước lượt, so dump: 0 dòng khác (480419 byte, 177 bảng, 0 người dùng sec_* / cttest_*, 0 dấu đã nối trước khi nạp lại); thư mục plugin 355 tệp; trả thư mục plugin từ tar; wp-config trùng bản trước (tạm thêm điều kiện TGS_TEST_NO_API_BASE lúc chạy); tắt MariaDB tạm. Không đụng CSDL site thật, không bật Docker kế toán; mã cầu nối của site local chỉ được đọc.

**Còn mở:** nút "Xoá dấu đã nối" chỉ thử trong tiến trình PHP (WP tạm không mở được wp-admin qua HTTP). Shop có dấu mà mất luôn TGS_POS_API_BASE (hằng của mạng) vẫn mở vỏ theo yêu cầu "có dấu luôn mở", nhưng React khi đó không có gốc kế toán — hành vi bán dự phòng trong trường hợp này chưa được kiểm. Đường bán độc lập G3+G5 vẫn chưa có.

## Tích hợp đợt 3 · 23/12/2026 · feat/pos-tich-hop-framework-dot3

Gốc feat/pos-tich-hop-framework-dot2 (2311b0ec); origin/dev không đổi kể từ đợt 2 (0 commit mới, đã nằm trong 2311b0ec). Chỉ commit trên máy, chưa đẩy. Bốn lần gộp --no-ff: 2a3b8306 (feat/pos-test-branch-changed-trang-trang, không xung đột), d5d34428 (feat/pos-g1-kiem-du-lieu-ke-toan), 5d35124d (feat/pos-ban-bo-msw-sec09), a0e7e393 (docs/pos-ke-hoach-doc-lap-ke-toan, không xung đột); dist dựng lại 7c7996e2.

| Xung đột | Cách gỡ |
|---|---|
| react/dist (đổi tên tài sản, manifest, index.html) ở lần gộp G1 và MSW | Không sửa tay: tạm giữ dist của HEAD trong commit gộp, sau cùng `npm run build:hybrid` trên bản gộp và commit 7c7996e2 |
| CHANGELOG.md, VALIDATION.md | Hợp: giữ đủ dòng / mục của mọi nhánh theo thứ tự gộp |
| REGRESSIONS.md | Hợp theo khoá dòng: POS-SEC-04/05 lấy bản có ngoại lệ chủ repo duyệt 23/12; POS-SEC-09 lấy bản đã gỡ action của nhánh MSW; thêm POS-API-BAD_RESPONSE / POS-API-IMPLAUSIBLE (G1) và POS-BUILD-02 (MSW) |
| Mã nguồn | Không xung đột chữ. includes/class-tgs-pos-react-shell.php có cả `strictInbound` (G1) và `sale_gate` Q1 / dấu đã nối P-0; baseline.json tự gộp (gates xanh, 0 mục cũ thừa) |

| Lệnh | Kết quả |
|---|---|
| npm ci · npm run check | đạt: tsc, ESLint, 333 module 0 vòng, contract:check, Vitest 173 tệp 1623/1623 |
| npm run gates · gates:test (PHP 8.2.29) | 18/18 · 27/27 |
| php -l mọi tệp PHP tracked | 192/192 |
| check-wp-rest-contract.mjs · node --test tools (3) + check-api-contract.test | 89 ↔ 93 · 17/17 |
| PHP độc lập | sec09 15/15 · route parity 149/149 · network-pos-permissions 17 · sec-log-hooks 102 · qr-relay 3/3 · price-rules, promo-migrate, de-nghi-uu-tien-ton đạt |
| Playwright E2E_PORT=5283 --workers=3 | 199/199 (3,4 phút) |
| e2e:wp E2E_WP_PORT=5294 → build:hybrid lại | 3/3 · dist trùng byte bản đã commit (0 tệp đổi) |
| e2e:hybrid | 1/1 |
| dist hybrid | 144 tệp, 0 mockServiceWorker / msw / setupWorker, 0 dev/api; có lớp kiểm G1 (POS-API-BAD_RESPONSE / POS-API-IMPLAUSIBLE, "inbound rejected") |
| git archive → build-release.ps1 | ZIP 483 mục, 0 docs/, 0 mockServiceWorker; SHA-256 4E13E0699C362A681802DBB52FF169C646374E32BF792219CD0C1E4B10797663. ZIP đợt 2 dựng lại từ 2311b0ec: 487 mục |
| Test-PosRelease.Tests.ps1 · Test-PosRelease -PreviousArchive (ZIP 2311b0ec) · GATE-5 --zip | 7/7 · Archive 132 Vite entries, Rollback 454 tệp · PASS (450 mục) |
| WP tạm: vòng đời (ảnh chụp ZIP 2311b0ec → ZIP đợt 3) · chu trình | 7/7 · 17/17 (139 bảng, 27 tuỳ chọn site, 9 mạng) |
| WP tạm: 9 bộ REST | 268/268 (41 + 46 + 23 + 51 + 2 + 21 + 34 + 32 + 18) |
| WP tạm: test-security-matrix.php (6 máy php -S) | 2601/0 (110 thao tác REST, 129 action AJAX; KNOWN SEC-05 2, SEC-04 1, AJAX-OPEN 8 — ngoại lệ đã duyệt). Lượt đầu hỏng do 5/6 máy php -S không khởi động (lỗi cách chạy, kết quả mã 0 kết nối), lượt hai bị ngắt giữa chừng; nạp lại CSDL rồi chạy lại đủ 6 máy |
| WP tạm: test-cong-tac-noi-ke-toan · mac-dinh-react · legacy-script-loader · header-menu · bridge-trace-rest · hieu-ung-dip-le · phieu-chuyen-tien-theo-shop · hang-rao-cau-join | 64/64 (0 SKIP) · 15/15 · 6/6 · 9/9 · 8/8 · 20/20 · 10/10 · 14/14 |

Sau khi chạy: tắt 6 máy php -S của WP tạm; trả thư mục plugin từ tar (355 tệp, trùng danh sách); wp-config trùng bản trước (tạm thêm điều kiện TGS_TEST_NO_API_BASE lúc chạy); xoá bảng phase_test, nạp lại dump trước lượt, dump lại so: 0 dòng khác (480419 byte, 177 bảng, 0 người dùng sec_* / cttest_*); tắt MariaDB tạm. Không đụng CSDL site thật, không bật Docker.

## G3 · API đọc ở WP cùng hợp đồng kế toán · 23/12/2026 · feat/pos-g3-api-doc-wp

Gốc feat/pos-tich-hop-framework-dot3 (0242761f); origin/dev không có commit mới (e3e28c51 đã nằm trong gốc). Chỉ commit trên máy, chưa đẩy. Chưa nối vào màn bán (đường bán không đổi, React và dist không đổi).

Năm route chỉ đọc `GET /wp-json/tgs-pos/v1/pos/{bootstrap, catalog/snapshot, catalog/search, stock, customers}` (includes/class-tgs-pos-doc-lap-rest.php) trả cùng khuôn `{ ok:true, data }` như `/pos/*` của kế toán; lỗi giữ khuôn WP và thêm `{ ok:false, error:{ code, message } }` khi qua HTTP. Quyền: cookie + nonce như mọi route POS, cổng site TGS_POS_Rest_Guard / TGS_POS_Permission::site_access_error (403 POS-AUTH-FORBIDDEN_SITE), chưa đăng nhập 401, `branch` khác chi nhánh của shop 403 POS-AUTH-FORBIDDEN_BRANCH, shop chưa có mã chi nhánh 503 POS-WP-BRANCH_MISSING. Nguồn: bảng mạng (tgs_catalog_table → TGS_POS_Catalog_Table → base_prefix), Bảng gốc / bảng giá qua TGS_POS_Price_List, sổ local_ledger của shop, khách local_ledger_person + global_customer_directory. tsm / cầu nối chỉ gọi sau class_exists / function_exists. Mã con (HSD, clip, chương trình, chia) bị loại; mã Z (biến thể internal) giữ dù có mã cha, như kế toán.

| Lệnh | Kết quả |
|---|---|
| npm run check | tsc, ESLint, contract:check (43 lời gọi), Vitest 174 tệp 1630/1630 (wpG3.test.ts 7: 5 phản hồi WP qua inspectInbound = null; guard vẫn chặn thuế 37, giá âm, trùng mã, chi nhánh lạ, mã không hỏi) |
| npm run gates · gates:test (PHP 8.2.29) | 18/18 (GATE-7 snapshot +7 đăng ký: 5 route G3, rest_post_dispatch thứ hai, rest_api_init +2; kèm 2 đăng ký có sẵn của đợt 3 chưa vào snapshot) · 27/27 |
| php -l mọi tệp PHP tracked | 194/194 |
| check-wp-rest-contract.mjs · check-api-contract (fingerprint mới) · node --test tools/*.test.mjs + check-api-contract.test | 94 ↔ 98 · khớp · 19 + 4 |
| PHP độc lập | route parity 149/149 · network-pos-permissions 17 · price-rules đạt |
| WP tạm: tests/test-doc-lap-rest.php tsm bật · tsm TẮT (P-0) | 75/75 · 77/77; snapshot trùng byte hai chế độ; 6 mã chép từ phản hồi kế toán local-staging: giá, thuế, ĐVT, tỉ lệ, ĐVT mặc định, biến thể, gửi thuế, itemId, mã vạch trùng 100%; tồn duyệt / chưa duyệt / âm / shop khác; khách shop khác không lộ; SQLi trong q trả rỗng |
| WP tạm: test-security-matrix.php (6 máy php -S) | 2731/0 (115 thao tác REST, 129 action AJAX; +130 ca G3: mỗi route nhân viên đúng shop 200, nhân viên / quản trị shop khác 403 POS-AUTH-FORBIDDEN_SITE kèm { ok:false }, ẩn danh 401, branch shop khác 403 POS-AUTH-FORBIDDEN_BRANCH, nonce người khác / cookie hết hạn / phiên huỷ, thăm dò sqli / union / SLEEP / xss); KNOWN SEC-05 2, SEC-04 1, AJAX-OPEN 8 như cũ |
| WP tạm: 9 bộ REST | 268/268 |
| WP tạm: vòng đời (plugin gốc của bản WP tạm → nhánh G3) · chu trình | 7/7 · 17/17 (139 bảng, 27 tuỳ chọn site, 9 mạng; 0 tuỳ chọn mới) |
| Hiệu năng: danh mục thật (bản chép 6 bảng mạng của site local bằng SELECT / mysqldump, nạp vào WP tạm) | snapshot 7.584 mã, 2,5 MB JSON (300 KB gzip), 195–400 ms trong tiến trình PHP (5 lần), đỉnh bộ nhớ 82 MB; search 20–48 ms (50 kết quả); stock 200 mã 7–13 ms; bootstrap 13–23 ms; customers 4–8 ms |
| So WP ↔ kế toán (tools/so-sanh-doc-lap.mjs, mẫu kế toán local-staging 346 mã vì kế toán thật đang tắt) | 344/346 mã có ở WP; 16 dòng lệch trường chính ở 13 mã: thuế chưa kéo 9 (WP null, kế toán 8 — SYNC_TAX tắt, G4 xử lý), giá ĐVT 3 + giá cơ bản 2 (100021001 325.000 ↔ 293.000, 160219002 14.000 ↔ 13.000, R1A Lốc 400.000 ↔ chưa đặt), thiếu ở WP 2 (11005100103Z, SHIPNOUNIT chưa kéo); 7.238 mã chỉ có ở WP (hàng HTSoft cũ, mẫu kế toán nhỏ). So trên UAT với kế toán thật còn mở |

Sau khi chạy: tắt 6 máy php -S và MariaDB tạm của lượt này; nạp lại dump trước lượt (177 bảng); trả thư mục plugin từ tar; xoá bản WP tạm. Không ghi CSDL site thật (chỉ SELECT / mysqldump đọc 6 bảng danh mục), không bật Docker.

**Còn mở:** so trên UAT với kế toán thật; payment chỉ có Tiền mặt khi chưa có bảng hình thức TT của G4b (đánh dấu `X-TGS-POS-Fallback: payment=cash-only`); tồn Z chưa tách (z = 0), held = 0; WP chưa có cột khai thuế riêng (declareTax = sendTax); returnPolicy / features / kho quà lấy mặc định; ca và dải số (reservedCodes rỗng) thuộc G5.

### G3 · sửa theo chốt anh Hoàng 23/12/2026 (cùng nhánh)

| Chốt | Đã làm | Căn cứ |
|---|---|---|
| 1. Hình thức TT | bảng G4b `{base}tgs_acc_md_payment_method` (có dòng đang dùng) → bảng cũ `{base}global_payment_method` → chỉ Tiền mặt. Nguồn ở header `X-TGS-POS-Sources: payment=g4b\|legacy\|cash-only` và `bootstrap.sources.payment` (trường riêng WP). Bảng cũ → khuôn kế toán: Tiền mặt → `TM`; còn lại code `WP-PM-<pm_id>`, `accountingCode` rỗng (bảng cũ không có mã kế toán); kind QR / thẻ (POS…) / voucher (VOUCHER, PMH) / chuyển khoản; bỏ Công nợ, Đối trừ công nợ (như kế toán), Đa HTTT (kế toán không có — UNKNOWN). Không map: discount_rate, bank_id / bank_label, payment_unit, show_shortcut, is_default, note | kế toán modules/pos/api/actions/bootstrap-get.ts:97-99, read.ts:23-25; cầu nối G4b class-tgs-acc-masterdata-sync.php:76-86 |
| 2. Mã HTSoft cũ | mặc định ẩn: danh mục / tìm / phiên bản chỉ gồm `global_product_status = '1'` (cầu nối ghi '1' / '0', hàng cũ 'publish'). Hiện lại: hằng `TGS_POS_DOC_LAP_SHOW_LEGACY` (wp-config) hoặc tuỳ chọn mạng `tgs_pos_doc_lap_show_legacy` (chỉ quản trị mạng đổi được, vd `wp site option update`); nguồn `catalog=bridge\|bridge+legacy` | open-ketoan-bridge class-tgs-acc-catalog-sync.php product_row() (`global_product_status` '1' / '0') |
| 3. Mã con | như kế toán: KHÔNG lọc mã cha / biến thể (HSD, clip, chương trình, chia, Z đều qua nếu đang dùng và bán được). Không có loại UNKNOWN | kế toán modules/pos/api/catalog.ts:33 (`is_active IS NOT FALSE AND no_sale IS NOT TRUE`), khung nhìn db/migrations/0246_khai_thue_mat_hang.sql:40-46, toProducts domain/catalog.ts:22-50 |
| 4. returnPolicy / features / kho quà | đọc bảng G4b `{base}tgs_acc_md_sale_setting` nếu có (khoá `bizcity.pos.*` / snake / camel, payload JSON hoặc `{value}`, dòng gộp nhiều khoá); cùng luật kế toán: hạn trả công ty + hạn riêng shop, trả khác shop (danh sách shop không nhận), bắt buộc ca → openShift null, kho quà theo shop, tính năng, sửa KM tay, logo / website bill. Không có bảng → mặc định cũ; nguồn `setting=g4b\|default` | kế toán modules/pos/api/settings.ts:110-160, 197-221; domain/returns.ts:202-249, 284-295; bootstrap-get.ts:105-122 |

Tồn âm giữ nguyên; tồn Z và held = 0 (như cũ).

| Lệnh | Kết quả |
|---|---|
| npm run check | Vitest 174 tệp 1631/1631 (wpG3.test.ts 8: thêm ca hình thức TT bảng cũ + bootstrap bắt buộc ca qua G1) |
| npm run gates · gates:test · php -l | 18/18 · 27/27 · 194/194 |
| WP REST contract · OpenAPI fingerprint · route parity · node tools | 94 ↔ 98 · khớp (openapi không đổi) · 149/149 · 19/19 |
| WP tạm: test-doc-lap-rest.php tsm bật · tsm TẮT | 93/93 · 95/95 (thêm: ánh xạ bảng cũ, đọc cài đặt, bootstrap theo cài đặt, công tắc mã cũ bật / tắt, G4b → bảng cũ → Tiền mặt bằng bảng tạm, bảng cài đặt có / không) |
| WP tạm: test-security-matrix.php (sau lần sửa mã Z và lần sửa này) | 2731/0 (115 thao tác REST, 129 action AJAX; KNOWN SEC-05 2, SEC-04 1, AJAX-OPEN 8 như cũ) · 9 bộ REST 268/268 |
| So WP ↔ kế toán (danh mục thật chép bằng mysqldump đọc, mẫu kế toán local-staging 346 mã) | mặc định (chỉ mã cầu nối): WP 344 mã, 0 mã chỉ có ở WP; 16 dòng lệch trường chính ở 13 mã như lượt trước (thuế chưa kéo 9, giá 3 + 2, thiếu ở WP 2). Bật công tắc mã cũ: 7.967 mã (7.623 chỉ ở WP), trường chính không đổi. So trên UAT còn mở |
| Hiệu năng (trong tiến trình PHP) | mặc định: snapshot 344 mã 133 KB (19 KB gzip) 26–64 ms; tìm 5–9 ms; tồn 200 mã 5 ms; bootstrap 24 ms. Bật mã cũ: 7.967 mã 2,6 MB (313 KB gzip) 157–234 ms |

Sau khi chạy: tắt 6 máy php -S và MariaDB tạm của lượt; nạp lại dump trước lượt và so khớp; xoá bản WP tạm. CSDL thật chỉ đọc, không bật Docker.

### G3 · đọc bảng cài đặt bán hàng theo khuôn thật của G4b (c3e3ddd) · 23/12/2026

Bỏ cách đọc đoán khoá. Bảng `{base}tgs_acc_md_sale_setting` đọc đúng khuôn cầu nối c3e3ddd (open-ketoan-bridge includes/class-tgs-acc-masterdata-sync.php KINDS['sale_setting'], docs/G4B-KEO-DINH-NGHIA-KM.md §3.5): dòng `<tenant>|pos` (scope_type tenant, setting_group pos: return_days, return_cross_shop, features JSON, payload.values) và `<tenant>|gift:<chi nhánh>` (scope_type branch, setting_group gift_warehouse: sale_warehouse, gift_warehouse, gift_issue).

- Bảng phải đủ 15 cột (source, source_code, version, tenant_ref, scope_type, branch_code, setting_group, return_days, return_cross_shop, features, sale_warehouse, gift_warehouse, gift_issue, payload, is_deleted); thiếu → mặc định + dấu `setting=bad-shape`.
- Bỏ dòng is_deleted. Dòng kho quà chọn theo mã chi nhánh của shop; dòng tenant là dòng cùng tenant_ref với dòng kho quà đó; shop chưa có dòng kho quà thì chỉ nhận khi mạng có đúng một tenant (nhiều tenant → không đoán, mặc định).
- Hạn trả / trả khác shop: `TGS_Acc_Masterdata_Sync::return_policy($branch, $tenant)` nếu có (class_exists + method_exists, trả null → tính từ bảng), không thì tính từ return_days / return_cross_shop / payload.values (returnDaysByShop, returnCrossShopOffShops). Tính năng + sửa KM tay từ cột features; bắt buộc ca, logo / website bill từ payload.values; kho bán / kho quà / lý do từ dòng kho quà.
- Nguồn: `sources.setting` (g4b | default), `sources.returnPolicy` (helper | table | default), `sources.gift` (g4b | default). Mặc định khi không có dữ liệu giữ như cũ (3 câu chờ anh Hoàng chốt không đổi).

| Lệnh | Kết quả |
|---|---|
| WP tạm (cổng 33990): test-doc-lap-rest.php tsm bật · tsm TẮT | 99/99 · 101/101 (bảng tạm tạo theo đúng dbDelta c3e3ddd; chọn tenant / kho quà, dòng xoá, nhiều tenant, thiếu cột, không bảng; đường hàm return_policy() bằng lớp giả khi cầu nối không nạp) |
| npm run check · gates · gates:test · php -l | 1631/1631 · 18/18 · 27/27 · 194/194 |
| WP REST contract · node tools | 94 ↔ 98 · 19/19 |

Sau khi chạy: nạp lại dump trước lượt và so khớp, trả thư mục plugin, tắt MariaDB tạm của lượt, xoá bản WP tạm. CSDL thật không đụng, không bật Docker.

### G3 · chốt 3 câu còn lại · 23/12/2026

| Chốt | Đã làm | Căn cứ |
|---|---|---|
| Mặc định trả khác shop khi chưa có cài đặt | Giống kế toán: `same_tax_code` (cho trả ở shop khác cùng MST). Dòng tenant thiếu `returnCrossShop` cũng mặc định true | kế toán modules/pos/api/settings.ts:77 (`returnCrossShop: true`), :148 (giá trị lạ → mặc định), bootstrap-get.ts:107, domain/returns.ts:221-222 |
| Hình thức thanh toán | Chờ bảng G4b: chuỗi chỉ còn `tgs_acc_md_payment_method` → Tiền mặt. Bỏ mức lùi bảng cũ `global_payment_method` và phần map `WP-PM-<id>` (bảng cũ không có mã kế toán, đơn gửi về kế toán ở G5 sẽ không khớp). Header `payment=g4b\|cash-only`. **Bán độc lập chỉ có tiền mặt cho tới khi G4b kéo được bảng hình thức thanh toán** | — |
| Công tắc hiện mã HTSoft cũ | Không làm màn; giữ hằng `TGS_POS_DOC_LAP_SHOW_LEGACY` / tuỳ chọn mạng `tgs_pos_doc_lap_show_legacy` | — |

| Lệnh | Kết quả |
|---|---|
| WP tạm (cổng 33990): test-doc-lap-rest.php tsm bật · tsm TẮT | 93/93 · 95/95 (site thử có 18 dòng ở bảng cũ global_payment_method → vẫn chỉ Tiền mặt TM, nguồn payment=cash-only; mặc định same_tax_code; dòng tenant thiếu returnCrossShop → same_tax_code) |
| npm run check · gates · gates:test · php -l | 1631/1631 · 18/18 · 27/27 · 194/194 (WP REST contract 94 ↔ 98, node tools 19/19). Hai lượt check trước đó (17:05, 17:15) có 2–3 ca hết giờ 5 s ở khoChuyen / PaymentTransactionsPage / maxRequest; chạy riêng đạt, và cùng các ca đó cũng hết giờ trên commit trước (306c398e) — không do thay đổi này |

Sự cố: máy tắt giữa lượt (17:19) làm hỏng index của worktree và ghi đè CHANGELOG.md / VALIDATION.md bằng byte 0 (chưa commit). Đã dựng lại index từ HEAD (`git reset`, tệp làm việc giữ nguyên), lấy lại hai tệp tài liệu từ HEAD rồi ghi lại phần mới; `git fsck --connectivity-only` sạch.

