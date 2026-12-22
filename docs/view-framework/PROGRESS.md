# Theo dõi POS

- Ngày: 2026-12-22
- Mốc: c70593b77972a0baa5651404f1a29700ff76dc9c
- Pha: 9
- Bản kiểm tra: hybrid · kiểm thử cục bộ
- View dùng chung: ?
- Bảng báo cáo dùng chung: 5/5
- Legacy đã bỏ: 64/91
- API đã xác minh: ?
- Vitest: 1309/1309
- REST multisite: 268/268
- E2E React: 68/68
- E2E WP giả lập: 2/2
- CI/CD: Cục bộ đạt · GitHub Actions bị chặn do billing
- Tiếp theo: Chủ thử local nhánh feat/pos-dong-bo-main-vao-dev rồi PR vào dev; gỡ 14 JS hết loader; đối chiếu Accounting local-staging (localhost:8088) cho POS-18 / PH-6 / trace bridge.

Đầu phiên đọc docs/canon/README.md, AUDIT.md, PROGRESS.md, SCOREBOARD.md, ACCEPTANCE-CHECKLIST.md, FRAMEWORK.md, REGRESSIONS.md, VALIDATION.md và CHANGELOG.md. Kiểm tra git status -sb, git rev-parse HEAD và SHA main. Chạy lại ca bị ảnh hưởng trước khi tiếp tục.

Sau mỗi việc cập nhật checklist và các tỷ lệ trên dạng đạt/tổng. Chỉ dùng số màn đã kiểm tra hành vi, danh sách legacy đã xác nhận và hợp đồng có chứng cứ. Dùng ? khi chưa biết mẫu số. Ghi lý do N/A vào cột còn thiếu. Nếu lỗi tái hiện chuyển REGRESSION, hạ điểm, giữ SHA đạt gần nhất. Ghi bằng chứng và rủi ro trong AUDIT.md, biên bản nghiệp vụ theo docs/nghiem-thu.

Chạy node docs/view-framework/report.mjs để tính lại và mở dashboard.html. Ghi thêm một dòng CHANGELOG.md với chênh lệch trước/sau, chạy lại báo cáo và đưa Markdown vào PR. Không sửa điểm gốc hoặc lịch sử. HTML chỉ là ảnh chụp cục bộ.

## Chủ chốt 22/12

- Gộp main vào dev trước khi làm tiếp framework (đã gộp ở mốc trên; tệp đường bán giữ logic main).
- POS-18, PH-6 và trace qua bridge dùng Docker kế toán local (localhost:8088), ghi là local-staging, thay staging được phép ghi.
- Legacy: gỡ 14 JS MIGRATE đã hết loader; giữ 4 JS UNKNOWN. shop-theme/* (13 tệp) và 3 admin-views qr-config-overview, qr-config-shop, site-pos-permissions chuyển KEEP vì đang phục vụ, ra khỏi mẫu số. Mẫu số tính cả UNKNOWN: 64/91, còn 27 (23 MIGRATE + 4 UNKNOWN).
- Không refactor tệp đường bán (I-0); mọi thay đổi đi PR vào dev, chủ thử local rồi mới đẩy.
