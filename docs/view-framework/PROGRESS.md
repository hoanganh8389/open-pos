# Theo dõi POS

- Ngày: 2026-12-22
- Mốc: 9a3d56895199fbe4698af1b9c73d94485685e888
- Pha: 9
- Bản kiểm tra: hybrid · tích hợp đợt 2 (feat/pos-tich-hop-framework-dot2) · kiểm thử cục bộ
- View dùng chung: 36/36
- Bảng báo cáo dùng chung: 5/5
- Legacy đã bỏ: 82/91
- API đã xác minh: ?
- Vitest: 1535/1535 (nhánh feat/pos-test-branch-changed-trang-trang)
- REST multisite: 268/268
- E2E React: 965/965 (5 lượt liền sau sửa POS-TEST-05 (1)(2), nhánh test); trước đó 767/768
- E2E WP giả lập: 3/3
- CI/CD: Cục bộ đạt · GitHub Actions bị chặn do billing
- Tiếp theo: Chủ thử local nhánh tích hợp feat/pos-tich-hop-framework-dot2 (đã dựng vào thư mục tgs_pos của site local), rồi PR vào dev theo thứ tự: sửa nhỏ đợt 2, Theo dõi sản phẩm, PR đường bán vá quyền (riêng, I-0); gộp nhánh feat/pos-test-branch-changed-trang-trang (test BRANCH_CHANGED, sửa POS-TEST-05 (1)(2), ngoại lệ 3 action AJAX); tìm nguyên nhân kết nối bị từ chối của POS-TEST-05 (3).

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

Nhóm C · được phép còn IN_PROGRESS (không chặn gộp, đã có cổng chặn tăng thêm): RULE-1/2/4 phần đường bán (I-0), RULE-10 (5 điểm ghi chưa có test tham chiếu), GATE-2 (9 POST màn sau bán chưa có Idempotency-Key), (12 JS + cụm Pos Expiring và MaxRequestScreen đã xong ở tích hợp đợt 2.)

Hiện tại (b830d719): nhóm A còn thiếu mục 1 (độ ổn định Playwright), 3, 4, 5, 6, 7. Chưa đủ điều kiện lên main.

Hiện tại (tích hợp đợt 2, mã 9a3d5689, đo 22/12) — từng mục nhóm A:

1. 23/12 (nhánh feat/pos-test-branch-changed-trang-trang, chưa gộp): npm run check 3/3 lượt xanh (169 tệp, 1535/1535); gates 18/18, gates:test 25/25; php -l 190/190; build:hybrid hai lần trùng byte; Playwright sau khi sửa POS-TEST-05 (1) và (2): 5 lượt đầy đủ liền --workers=3 193 × 5 = 965/965. Phần Playwright và check của mục 1 ĐẠT trên nhánh này; còn lưu ý POS-TEST-05 (3) trang trắng mới có cơ chế, chưa có nguyên nhân kết nối bị từ chối (1 lần / 11 lượt trước sửa). Chưa chạy lại e2e:wp, Test-PosRelease, check-wp-rest-contract trên nhánh này.
   Trước đó (9a3d5689) CHƯA ĐẠT (chỉ còn độ ổn định Playwright và số lượt check): npm run check 2/2 lượt xanh (1523/1523, không timeout; tiêu chí cần 3); gates 18/18, gates:test 25/25; check-wp-rest-contract 89 khớp 93; php -l 190/190; e2e:wp 3/3; build:hybrid hai lần trùng byte; Test-PosRelease 7/7 + rollback 556 tệp đạt. Playwright 4 lượt đầy đủ 192, 191, 192, 192 = 767/768: POS-TEST-05 gặp lại 1 lần (trang trắng, excel-export stock-ledger), nên chưa có 3 lượt liền sạch.
2. ĐẠT trên ZIP tích hợp: 9 bộ REST 268/268; ma trận bảo mật 2602/0; vòng đời 7/7 (cài đè ZIP 52973b95) + 17/17 (tắt / bật toàn mạng).
3. GẦN ĐẠT: KNOWN SEC-01/02/03 = 0; SEC-07 (vé, /pos/) đóng; hook log và nopriv log đăng xuất (SEC-04/05 gốc) đã gỡ. Ma trận vẫn in KNOWN SEC-04 1 và SEC-05 2 cho các action mở có chủ đích không ghi dữ liệu (check_session không nonce; nopriv check_session → 401, vtb_list_transactions → 403). GATE-4 đạt, baseline còn 2 mục ajax-no-capability (check_session, log_logout_reason). Còn: PR đường bán chưa gộp vào dev. 23/12: chủ repo đã duyệt bằng văn bản các action mở (tgs_pos_check_session đã đăng nhập → 200; check_session nopriv → 401; vtb_list_transactions → 403 ở nonce) là ngoại lệ có lý do: không ghi dữ liệu, không lộ thông tin (REGRESSIONS.md POS-SEC-04/05; KNOWN SEC-04 = 1, SEC-05 = 2 là ngoại lệ đã duyệt).
4. ĐẠT: ZIP 487 mục, 0 docs/, GATE-5 --zip PASS (454 mục quét).
5. ĐẠT (trong tiến trình): trang mạng "POS Site Permissions" 200 cho quản trị mạng, 403 cho quản trị site 3; chưa mở qua HTTP vì WP tạm thiếu wp-admin/network. Chủ xem lại trên site local.
6. CHƯA ĐẠT: GATE-1 xanh nhờ baseline; BRANCH_CHANGED vẫn chưa có test tái hiện; POS-SEC-08 là ngoại lệ chủ đã duyệt (test ở open-ketoan).
   23/12 (nhánh feat/pos-test-branch-changed-trang-trang, chưa gộp): ĐẠT phía repo này khi gộp — BRANCH_CHANGED có test tái hiện (Vitest src/api/branchChanged.test.ts 9 ca, src/features/checkout/branchChanged.checkout.test.tsx 2 ca, Playwright e2e/branch-changed.spec.ts), gỡ mục baseline GATE-1-F1; gỡ thử từng chốt chặn (client.ts, orders.ts, useCheckout.send) thì test đỏ; không phát hiện lỗi thật. GATE-1: 10 dòng P0, 9 có test, baseline chỉ còn POS-SEC-08 (ngoại lệ chủ đã duyệt).
7. CHƯA LÀM: chủ chưa thử local. Bản tích hợp đợt 2 đã dựng vào thư mục tgs_pos của site local.

Kết luận: chưa đủ điều kiện lên main. Còn mục 1 (Playwright 3 lượt liền sạch, check 3 lượt), 3 (gộp PR đường bán + chủ duyệt 2 action mở), 6 (test BRANCH_CHANGED), 7 (chủ thử local).

## Tích hợp đợt 2 · 22/12 · feat/pos-tich-hop-framework-dot2

Nhánh = feat/pos-tich-hop-framework-dot1 (52973b95) + 3 nhánh gộp --no-ff theo thứ tự: feat/pos-sua-nho-dot2, feat/pos-react-theo-doi-san-pham, feat/pos-va-quyen-ban-hang (đường bán, giữ riêng một commit gộp để PR riêng theo I-0). origin/main 46412c83 và origin/dev e3e28c51 không đổi. Chi tiết lệnh, số đếm, xung đột ở VALIDATION.md mục "Tích hợp đợt 2".

- Pos Expiring: dùng cách chuyển của nhánh Theo dõi sản phẩm (302 /pos/expiring-products/, 410 trong khung), đi chung bảng tmdpos_legacy_pages() của nhánh sửa nhỏ, không còn trang cũ nào có template thật.
- Quyền: REST và AJAX Theo dõi sản phẩm hỏi luật quyền chung (TGS_POS_Permission::site_access_error) một lần ở mỗi lớp; cổng trung tâm REST + AJAX chặn trước handler.
- baseline.json: chỉ gỡ mục đã hết thật (GATE-4 −119, RULE-7 −21, RULE-8 −12, GATE-5 −1); chỉ thêm POS-SEC-08 đã duyệt.

## Theo dõi sản phẩm · 22/12 · feat/pos-react-theo-doi-san-pham

- Màn React expiring-products thay trang PHP Pos Expiring; REST GET /tgs-pos/v1/expiring-products (can_use); AJAX cũ thêm kiểm quyền POS.
- Gỡ 20 tệp: pos-expiring.php, pos-layout-common.php + 3 partial, 12 JS, 3 CSS. Mẫu số 91: 82 REMOVE + 5 MIGRATE + 4 UNKNOWN, còn 9.
- Kiểm cục bộ: route parity 71/71, Vitest 1513, Playwright 189/189, gates 17/18 (GATE-1 POS-SEC-08 có sẵn). Test cần WP chưa chạy (mặc định React, loader script, e2e:wp, REST multisite).

