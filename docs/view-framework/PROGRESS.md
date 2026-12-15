# Theo dõi POS

- Ngày: 2026-12-15
- Mốc: 00bf994b5c5cb3447c64c27d738fc408bdf4cecf
- Pha: 9
- Bản kiểm tra: hybrid · kiểm thử cục bộ
- View dùng chung: ?
- Legacy đã bỏ: ?
- API đã xác minh: ?
- Vitest: 1236/1236
- REST multisite: 268/268
- E2E React: 51/51
- E2E WP giả lập: 1/1
- CI/CD: Check và E2E đạt · CI từ xa chưa xác nhận
- Tiếp theo: Ưu tiên kiểm chứng giao dịch staging và CI trên PR. Song song truy vết 58 tệp UNKNOWN và đo tái sử dụng theo màn.

Đầu phiên đọc docs/canon/README.md, AUDIT.md, PROGRESS.md, SCOREBOARD.md, ACCEPTANCE-CHECKLIST.md, FRAMEWORK.md, REGRESSIONS.md, VALIDATION.md và CHANGELOG.md. Kiểm tra git status -sb, git rev-parse HEAD và SHA main. Chạy lại ca bị ảnh hưởng trước khi tiếp tục.

Sau mỗi việc cập nhật checklist và các tỷ lệ trên dạng đạt/tổng. Chỉ dùng số màn đã kiểm tra hành vi, danh sách legacy đã xác nhận và hợp đồng có chứng cứ. Dùng ? khi chưa biết mẫu số. Ghi lý do N/A vào cột còn thiếu. Nếu lỗi tái hiện chuyển REGRESSION, hạ điểm, giữ SHA đạt gần nhất. Ghi bằng chứng và rủi ro trong AUDIT.md, biên bản nghiệp vụ theo docs/nghiem-thu.

Chạy node docs/view-framework/report.mjs để tính lại và mở dashboard.html. Ghi thêm một dòng CHANGELOG.md với chênh lệch trước/sau, chạy lại báo cáo và đưa Markdown vào PR. Không sửa điểm gốc hoặc lịch sử. HTML chỉ là ảnh chụp cục bộ.
