# Theo dõi POS

- Ngày: 2026-12-15
- Mốc: bdbb5f0f4f839371629b68193061d1946c77da9c
- Pha: 0
- Bản kiểm tra: thay đổi cục bộ chưa commit
- View dùng chung: ?
- Legacy đã bỏ: ?
- API đã xác minh: ?
- Vitest: 1226/1226
- E2E React: 51/51
- E2E WP giả lập: 1/1
- CI/CD: Check và E2E đạt · CI từ xa chưa xác nhận
- Tiếp theo: Phase 1 · Truy vết từng điểm nạp PHP và JS, lập danh sách consumer trước khi đề xuất loại bỏ.

Đầu phiên đọc docs/canon/README.md, AUDIT.md, PROGRESS.md, SCOREBOARD.md, ACCEPTANCE-CHECKLIST.md, phần hồi quy trong AUDIT.md và CHANGELOG.md. Kiểm tra git status -sb, git rev-parse HEAD và SHA main. Chạy lại ca bị ảnh hưởng trước khi tiếp tục.

Sau mỗi việc cập nhật checklist và các tỷ lệ trên dạng đạt/tổng. Chỉ dùng số màn đã kiểm tra hành vi, danh sách legacy đã xác nhận và hợp đồng có chứng cứ. Dùng ? khi chưa biết mẫu số. Ghi lý do N/A vào cột còn thiếu. Nếu lỗi tái hiện chuyển REGRESSION, hạ điểm, giữ SHA đạt gần nhất. Ghi bằng chứng và rủi ro trong AUDIT.md, biên bản nghiệp vụ theo docs/nghiem-thu.

Chạy node docs/view-framework/report.mjs để tính lại và mở dashboard.html. Ghi thêm một dòng CHANGELOG.md với chênh lệch trước/sau, chạy lại báo cáo và đưa Markdown vào PR. Không sửa điểm gốc hoặc lịch sử. HTML chỉ là ảnh chụp cục bộ.
