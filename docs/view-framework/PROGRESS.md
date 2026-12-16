# Theo dõi POS

- Ngày: 2026-12-16
- Mốc: f572004a8adf7fafe16cbf168c58e439ed5d69b3
- Pha: 4
- Bản kiểm tra: hybrid · kiểm thử cục bộ
- View dùng chung: ?
- Bảng báo cáo dùng chung: 5/5
- Legacy đã bỏ: ?
- API đã xác minh: ?
- Vitest: 1241/1241
- REST multisite: 268/268
- E2E React: 52/52
- E2E WP giả lập: 1/1
- CI/CD: Cục bộ đạt · GitHub Actions bị chặn do billing
- Tiếp theo: Hoàn thiện kiểm kê dialog và sheet, chuyển cơ chế sắp xếp sang sổ kho và tiếp tục test đối soát staging khi có tenant thử.

Đầu phiên đọc docs/canon/README.md, AUDIT.md, PROGRESS.md, SCOREBOARD.md, ACCEPTANCE-CHECKLIST.md, FRAMEWORK.md, REGRESSIONS.md, VALIDATION.md và CHANGELOG.md. Kiểm tra git status -sb, git rev-parse HEAD và SHA main. Chạy lại ca bị ảnh hưởng trước khi tiếp tục.

Sau mỗi việc cập nhật checklist và các tỷ lệ trên dạng đạt/tổng. Chỉ dùng số màn đã kiểm tra hành vi, danh sách legacy đã xác nhận và hợp đồng có chứng cứ. Dùng ? khi chưa biết mẫu số. Ghi lý do N/A vào cột còn thiếu. Nếu lỗi tái hiện chuyển REGRESSION, hạ điểm, giữ SHA đạt gần nhất. Ghi bằng chứng và rủi ro trong AUDIT.md, biên bản nghiệp vụ theo docs/nghiem-thu.

Chạy node docs/view-framework/report.mjs để tính lại và mở dashboard.html. Ghi thêm một dòng CHANGELOG.md với chênh lệch trước/sau, chạy lại báo cáo và đưa Markdown vào PR. Không sửa điểm gốc hoặc lịch sử. HTML chỉ là ảnh chụp cục bộ.
