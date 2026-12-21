# Theo dõi POS

- Ngày: 2026-12-21
- Mốc: 328d55633d7755c50c7207781cfd0e54832aa6b0
- Pha: 1
- Bản kiểm tra: hybrid · kiểm thử cục bộ
- View dùng chung: ?
- Bảng báo cáo dùng chung: 5/5
- Legacy đã bỏ: ?
- API đã xác minh: ?
- Vitest: 1271/1271
- REST multisite: 268/268
- E2E React: 67/67
- E2E WP giả lập: 2/2
- CI/CD: Cục bộ đạt · GitHub Actions bị chặn do billing
- Tiếp theo: Đối chiếu chi nhánh nhận và trạng thái chứng từ ở các link đề nghị điều chuyển còn lại.

Đầu phiên đọc docs/canon/README.md, AUDIT.md, PROGRESS.md, SCOREBOARD.md, ACCEPTANCE-CHECKLIST.md, FRAMEWORK.md, REGRESSIONS.md, VALIDATION.md và CHANGELOG.md. Kiểm tra git status -sb, git rev-parse HEAD và SHA main. Chạy lại ca bị ảnh hưởng trước khi tiếp tục.

Sau mỗi việc cập nhật checklist và các tỷ lệ trên dạng đạt/tổng. Chỉ dùng số màn đã kiểm tra hành vi, danh sách legacy đã xác nhận và hợp đồng có chứng cứ. Dùng ? khi chưa biết mẫu số. Ghi lý do N/A vào cột còn thiếu. Nếu lỗi tái hiện chuyển REGRESSION, hạ điểm, giữ SHA đạt gần nhất. Ghi bằng chứng và rủi ro trong AUDIT.md, biên bản nghiệp vụ theo docs/nghiem-thu.

Chạy node docs/view-framework/report.mjs để tính lại và mở dashboard.html. Ghi thêm một dòng CHANGELOG.md với chênh lệch trước/sau, chạy lại báo cáo và đưa Markdown vào PR. Không sửa điểm gốc hoặc lịch sử. HTML chỉ là ảnh chụp cục bộ.
