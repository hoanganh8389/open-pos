# Theo dõi POS

- Ngày: 2026-12-22
- Mốc: b830d719ca642efd8d7a09334b0c8d2a7941291b
- Pha: 9
- Bản kiểm tra: hybrid · tích hợp đợt 1 (feat/pos-tich-hop-framework-dot1) · kiểm thử cục bộ
- View dùng chung: 34/36
- Bảng báo cáo dùng chung: 5/5
- Legacy đã bỏ: 82/91
- API đã xác minh: ?
- Vitest: 1513/1513
- REST multisite: 268/268
- E2E React: 189/189
- E2E WP giả lập: 3/3
- CI/CD: Cục bộ đạt · GitHub Actions bị chặn do billing
- Tiếp theo: Chủ thử local nhánh tích hợp feat/pos-tich-hop-framework-dot1 rồi PR vào dev; PR đường bán sửa SEC-01/02/03/07; màn React Theo dõi sản phẩm; sửa trang phân quyền mạng; dọn ZIP phát hành; đóng SEC-04/05.

Đầu phiên đọc docs/canon/README.md, AUDIT.md, PROGRESS.md, SCOREBOARD.md, ACCEPTANCE-CHECKLIST.md, FRAMEWORK.md, REGRESSIONS.md, VALIDATION.md và CHANGELOG.md. Kiểm tra git status -sb, git rev-parse HEAD và SHA main. Chạy lại ca bị ảnh hưởng trước khi tiếp tục.

Sau mỗi việc cập nhật checklist và các tỷ lệ trên dạng đạt/tổng. Chỉ dùng số màn đã kiểm tra hành vi, danh sách legacy đã xác nhận và hợp đồng có chứng cứ. Dùng ? khi chưa biết mẫu số. Ghi lý do N/A vào cột còn thiếu. Nếu lỗi tái hiện chuyển REGRESSION, hạ điểm, giữ SHA đạt gần nhất. Ghi bằng chứng và rủi ro trong AUDIT.md, biên bản nghiệp vụ theo docs/nghiem-thu.

Chạy node docs/view-framework/report.mjs để tính lại và mở dashboard.html. Ghi thêm một dòng CHANGELOG.md với chênh lệch trước/sau, chạy lại báo cáo và đưa Markdown vào PR. Không sửa điểm gốc hoặc lịch sử. HTML chỉ là ảnh chụp cục bộ.

## Chủ chốt 22/12

- Gộp main vào dev trước khi làm tiếp framework (đã gộp ở mốc trên; tệp đường bán giữ logic main).
- POS-18, PH-6 và trace qua bridge dùng Docker kế toán local (localhost:8088), ghi là local-staging, thay staging được phép ghi.
- Legacy: gỡ 14 JS MIGRATE đã hết loader; giữ 4 JS UNKNOWN. shop-theme/* (13 tệp) và 3 admin-views qr-config-overview, qr-config-shop, site-pos-permissions chuyển KEEP vì đang phục vụ, ra khỏi mẫu số. Mẫu số tính cả UNKNOWN: 64/91, còn 27 (23 MIGRATE + 4 UNKNOWN).
- Không refactor tệp đường bán (I-0); mọi thay đổi đi PR vào dev, chủ thử local rồi mới đẩy.

## Tích hợp đợt 1 · 22/12

Nhánh feat/pos-tich-hop-framework-dot1 = feat/pos-dong-bo-main-vao-dev (733c68b3) + 4 nhánh gộp --no-ff, không xung đột: feat/pos-legacy-js-retire, feat/pos-rule-gate-checks, feat/pos-security-local-staging, feat/pos-ui-lifecycle-views. origin/main (46412c83) và origin/dev (e3e28c51) không đổi từ lần gộp trước. Chi tiết lệnh và số đếm ở VALIDATION.md mục "Tích hợp đợt 1".

- Legacy — gỡ assets/js/pos-order-recon.js và pos-shift-close.js (chỉ 2/14 tệp thật sự hết loader; 12 tệp còn nạp qua trang PHP Pos Expiring). Mẫu số 91: 66 REMOVE + 21 MIGRATE + 4 UNKNOWN, còn 25.
- Cổng RULE/GATE tự động (react/scripts/gates, npm run gates, npm run gates:test, baseline.json). Trên bản tích hợp: gỡ 2 mục baseline RULE-8 đã hết (2 JS đã gỡ); phát hiện mới GATE-4 (router ma trận bảo mật vào ZIP, chạy được qua web) đã sửa bằng chặn PHP_SAPI cli-server.
- Bảo mật: ma trận vai trò × site × endpoint, SEC-06 đã sửa (TGS_POS_Rest_Guard), vòng đời plugin (snapshot/compare/cycle).
- Giao diện: restoreFocus, useDirtyGuard, khoá gửi, ExcelExportButton, ma trận 4 trạng thái × 34 trang, 108 test khổ màn + 4 test bàn phím. Dùng chung 33/35 route ngoài luồng bán.
- Vitest — 4 test báo cáo / thanh toán chạm mốc 5 giây khi cả bộ chạy song song. Làm nhẹ dữ liệu giả (cây nhóm 3 nút thay ~577, đếm dòng trong bảng), không nâng timeout, bỏ timeout 15 s riêng. npm run check 3 lần liền trên 7731babb đều 1490/1490, cộng 3 lần nữa trong Invoke-PosLocalChecks.

## Chủ chốt 22/12 · đợt 2

- Sửa SEC-01/02/03/07: chỉ thành viên site có vai trò trên subscriber (hoặc được cấp quyền POS) mới nhận vé bán pos:sell và quyền ghi. Đây là đường bán (I-0) nên làm PR riêng.
- Việc thêm được duyệt trong đợt này: sửa trang phân quyền POS của quản trị mạng đang hỏng (RULE-7-F2); dọn ZIP phát hành (bỏ docs/ có JWT mẫu Viettel, bỏ MSW mocks và route /dev/api khỏi bản hybrid); đóng SEC-04/05 (hook log AJAX không nonce, nopriv ghi log công khai); làm màn React "Theo dõi sản phẩm" để gỡ cả cụm PHP Pos Expiring.
- Đưa dev lên main: CHƯA duyệt. Chủ muốn biết dev đã đủ điều kiện chưa (xem mục dưới).
- Dựng bản tích hợp vào site local: chuyển thư mục tgs_pos sang nhánh tích hợp để chủ thử.

## Tiêu chí đủ điều kiện lên main (đề xuất, chờ chủ duyệt)

Đề xuất đưa dev lên main khi đủ cả ba nhóm dưới, đo trên đúng SHA sẽ gộp, bằng Invoke-PosLocalChecks từ git archive sạch.

Nhóm A · phải VERIFIED hoặc DONE trên máy local:

1. Cổng tự động xanh: npm run check 3 lần liền không timeout; npm run gates 18/18 và gates:test đạt; check-wp-rest-contract khớp; php -l toàn bộ PHP; Playwright đủ bộ 3 lần liền không lỗi (hiện còn POS-TEST-05 trang trắng 1–2/180 khi máy tải); e2e:wp; build:hybrid trùng byte với dist đã commit; Test-PosRelease và rollback đạt.
2. WP tạm multisite cài từ ZIP: 9 bộ REST 268/268, ma trận bảo mật 0 lỗi, vòng đời plugin (cập nhật đè giữ dữ liệu, tắt / bật toàn mạng) đạt.
3. Bảo mật: SEC-01/02/03/07 đã sửa bằng PR đường bán và ma trận chạy lại không còn KNOWN SEC-01/02/03; SEC-04/05 đóng. GATE-4 hết phát hiện mức high trở lên hoặc từng mục còn lại có chủ duyệt bằng văn bản.
4. GATE-5: ZIP phát hành không còn JWT mẫu Viettel (bỏ docs/ khỏi gói).
5. GATE-7 / RULE-7-F2: trang phân quyền POS của quản trị mạng chạy được.
6. GATE-1: mọi dòng P0 trong REGRESSIONS.md có test tái hiện (còn BRANCH_CHANGED và POS-SEC-08 phía kế toán).
7. Chủ thử local nhánh tích hợp các màn chính (bán, trả, ca, báo cáo, kho, quỹ) và ghi biên bản trong docs/nghiem-thu; tính năng main sau gộp (NT-BH-129, 131, 133, QR, ô ngày dd/mm/yyyy) không đổi hành vi.

Nhóm B · được phép còn BLOCKED vì lý do bên ngoài, vì main hiện tại cũng y như vậy (gộp không làm xấu đi):

- POS-18, PH-6 (đồng bộ và đối soát kế toán): thiếu staging kế toán thật được phép ghi. Main cũng chưa có bằng chứng này; local-staging chỉ là bằng chứng phụ.
- POS-30, PH-9, RULE-11, GATE-6 (CI GitHub): runner bị khoá do billing, áp dụng cho mọi nhánh kể cả main. Bù bằng Invoke-PosLocalChecks đối chiếu đủ 9 bước CI.
- PH-8 / POS-27 trace qua open-ketoan-bridge: cần cài bridge vào staging; main cũng chưa kiểm.
- SEC-08 (bán chéo chi nhánh ở module pos của kế toán): lỗi phía open-ketoan, có trên main, theo dõi ở repo kế toán.

Nhóm C · được phép còn IN_PROGRESS (không chặn gộp, đã có cổng chặn tăng thêm): RULE-1/2/4 phần đường bán (I-0), RULE-10 (5 điểm ghi chưa có test tham chiếu), GATE-2 (9 POST màn sau bán chưa có Idempotency-Key), 12 JS + cụm Pos Expiring (sau màn React Theo dõi sản phẩm), MaxRequestScreen (2/35 route).

Hiện tại (b830d719): nhóm A còn thiếu mục 1 (độ ổn định Playwright), 3, 4, 5, 6, 7. Chưa đủ điều kiện lên main.

## Theo dõi sản phẩm · 22/12 · feat/pos-react-theo-doi-san-pham

- Màn React expiring-products thay trang PHP Pos Expiring; REST GET /tgs-pos/v1/expiring-products (can_use); AJAX cũ thêm kiểm quyền POS.
- Gỡ 20 tệp: pos-expiring.php, pos-layout-common.php + 3 partial, 12 JS, 3 CSS. Mẫu số 91: 82 REMOVE + 5 MIGRATE + 4 UNKNOWN, còn 9.
- Kiểm cục bộ: route parity 71/71, Vitest 1513, Playwright 189/189, gates 17/18 (GATE-1 POS-SEC-08 có sẵn). Test cần WP chưa chạy (mặc định React, loader script, e2e:wp, REST multisite).

