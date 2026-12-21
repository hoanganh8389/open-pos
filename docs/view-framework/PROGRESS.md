# Theo dõi POS

- Ngày: 2026-12-21
- Mốc: 814f8593793a99451d61b91f4ec4239aecece4d3
- Pha: 1
- Bản kiểm tra: hybrid · kiểm thử cục bộ
- View dùng chung: ?
- Bảng báo cáo dùng chung: 5/5
- Legacy đã bỏ: ?
- API đã xác minh: ?
- Vitest: 1273/1273
- REST multisite: 268/268
- E2E React: 67/67
- E2E WP giả lập: 2/2
- CI/CD: Cục bộ đạt · GitHub Actions bị chặn do billing
- Tiếp theo: Kiểm thử bộ lọc và thanh công cụ báo cáo điều chuyển nội bộ trên dữ liệu chứng từ, chi nhánh nhận và trạng thái.

Đầu phiên đọc docs/canon/README.md, AUDIT.md, PROGRESS.md, SCOREBOARD.md, ACCEPTANCE-CHECKLIST.md, FRAMEWORK.md, REGRESSIONS.md, VALIDATION.md và CHANGELOG.md. Kiểm tra git status -sb, git rev-parse HEAD và SHA main. Chạy lại ca bị ảnh hưởng trước khi tiếp tục.

Sau mỗi việc cập nhật checklist và các tỷ lệ trên dạng đạt/tổng. Chỉ dùng số màn đã kiểm tra hành vi, danh sách legacy đã xác nhận và hợp đồng có chứng cứ. Dùng ? khi chưa biết mẫu số. Ghi lý do N/A vào cột còn thiếu. Nếu lỗi tái hiện chuyển REGRESSION, hạ điểm, giữ SHA đạt gần nhất. Ghi bằng chứng và rủi ro trong AUDIT.md, biên bản nghiệp vụ theo docs/nghiem-thu.

Chạy node docs/view-framework/report.mjs để tính lại và mở dashboard.html. Ghi thêm một dòng CHANGELOG.md với chênh lệch trước/sau, chạy lại báo cáo và đưa Markdown vào PR. Không sửa điểm gốc hoặc lịch sử. HTML chỉ là ảnh chụp cục bộ.
