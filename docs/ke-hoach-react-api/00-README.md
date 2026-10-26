# Kế hoạch viết lại POS: React + API, dữ liệu bán hàng chỉ lưu ở DB kế toán

Bộ tài liệu này lên kế hoạch cho đợt refactor lớn của plugin `tgs_pos`. **Chưa có dòng code nào được viết.** Các file ở đây là đầu vào để cả team review, chốt nốt các câu hỏi còn mở rồi mới bắt tay làm.

Khảo sát ngày 23/10/2026 trên:

- Giao diện thật ở `https://shop1.thegioisua.local/pos/` và 31 trang con: chụp màn hình, ghi lại nút, bộ lọc, cột bảng và các AJAX mà mỗi trang gọi. Ảnh nằm trong `anh/`.
- Code `tgs_pos`, đọc hết `templates/front/pos-layout-tailwind.php` (13.649 dòng, 726KB), các template khác, JS và PHP backend.
- Code kế toán `D:\tgs-ketoan-main\tgs-ketoan-main`: Fastify + Kysely + PostgreSQL 16, monorepo `apps/api`, `apps/web`, `packages/contracts`.
- Các plugin liên quan: `tgs_accounting_bridge`, `tgs_shop_management`, `tgs-viettel-invoice`, `thanh-toan-chuyen-khoan`, `tgs_selling_policy`, `tgs_loyalty_points`.

## Mục tiêu

1. Viết lại toàn bộ giao diện POS (màn bán hàng và 34 trang con) bằng **React**. Mọi thao tác đi qua **API có kiểu dữ liệu**, không còn `admin-ajax.php`.
2. Dữ liệu nghiệp vụ POS **chỉ lưu một nơi**: PostgreSQL của tgs-ketoan. WordPress multisite không còn ghi `local_ledger*`, chỉ giữ **cache** để đọc.
3. Cùng một codebase React sau này đóng gói thành **app mobile** (Capacitor).

## Các quyết định đã chốt (23/10/2026)

| # | Câu hỏi | Đã chọn |
|---|---|---|
| D1 | API đặt ở đâu | **Module `pos` trong `tgs-ketoan/apps/api`**, các bảng `pos_*` nằm chung DB PostgreSQL. Chốt đơn và sinh chứng từ kế toán chạy trong cùng một transaction |
| D2 | Phạm vi dữ liệu chuyển sang PG | **Toàn bộ nghiệp vụ POS**: đơn bán, hoàn, thu/chi, tồn kho, chuyển kho, đề nghị, xuất điều chỉnh, quỹ, khách hàng POS. Danh mục sản phẩm, giá, khuyến mãi vẫn quản lý gốc ở WP và được **đồng bộ sang PG làm bản đọc** cho API |
| D3 | Chạy React và đăng nhập | **SPA nhúng ở `/pos/` của WP.** WP render vỏ trang và cấp vé SSO HMAC (đã có `wp-sso`); React đổi vé lấy JWT của API. Sau này app mobile đăng nhập thẳng vào API |
| D4 | Mobile | **Capacitor bọc chính web React**: một codebase, giao diện cảm ứng responsive |
| D5 | Offline | **Online-first nhưng chuẩn bị sẵn cho offline**: id đơn do client sinh (UUID v7), `Idempotency-Key`, cache danh mục trong IndexedDB, dải số phiếu cấp trước |
| D6 | Xử lý chứng từ kế toán | **Sinh `accounting_event` ở trạng thái `pending` trong cùng transaction**, kế toán duyệt ở ACC14 như hiện nay. Tồn kho tức thời tính từ bảng POS, không chờ định khoản |
| D7 | Dữ liệu cũ trong `local_ledger` | **Migrate toàn bộ sang PG**, đối chiếu số liệu, sau đó `local_ledger` chỉ còn để đọc rồi bỏ hẳn |
| D8 | Triển khai | **Thí điểm từng shop bằng cờ theo site**: shop1 → vài shop → toàn bộ 92 site |

### Quyết định bổ sung (23/10/2026, lần 2): đổi luồng dữ liệu nguồn

| # | Câu hỏi | Đã chọn | Thay đổi so với trước |
|---|---|---|---|
| D9 | Code React đặt ở đâu | **Repo `tgs-pos-react`**, đẩy lên git riêng của người dùng. Tận dụng prototype của đồng nghiệp ([12](12-tan-dung-tgs-pos-react.md)) | Thay cho `apps/pos` trong monorepo kế toán (D1 vẫn giữ cho phần API) |
| D10 | Giá bán, tồn, danh mục, khuyến mãi lấy từ đâu | **API kế toán (tgs-ketoan) cung cấp.** POS chỉ đọc | Sửa D2: POS **không** tự đồng bộ danh mục WP → PG; việc dựng nguồn dữ liệu này thuộc bên kế toán |
| D11 | Ai trừ tồn khi bán | **Bên kế toán tự trừ tồn** khi nhận đơn hoặc phiếu | POS không thiết kế bảng tồn riêng; `pos_stock_*` ở [05](05-mo-hinh-du-lieu-pg.md) chỉ còn là gợi ý cho bên kế toán |
| D12 | API chưa có thì làm sao | **Fake API (MSW) trong `tgs-pos-react`**, đúng hợp đồng ở [06](06-hop-dong-api.md), bật dần sang API thật theo từng nhóm ([13](13-fake-api.md)) | Các chỗ dùng dữ liệu giả được đánh dấu 🧪 **FAKE** trong docs |

## Mục lục

| File | Nội dung |
|---|---|
| [01-hien-trang.md](01-hien-trang.md) | Kiến trúc hiện tại, các bảng dữ liệu, luồng chốt đơn, hệ kế toán đang có gì và thiếu gì, các điểm đau |
| [02-khao-sat-man-ban-hang.md](02-khao-sat-man-ban-hang.md) | Màn `/pos/`: vùng bố cục, 42 modal/overlay, toast, validate, phím tắt, máy quét, AJAX |
| [03-khao-sat-cac-man-khac.md](03-khao-sat-cac-man-khac.md) | 34 trang con, modal dùng chung, màn admin; độ phức tạp từng màn |
| [04-kien-truc-dich.md](04-kien-truc-dich.md) | Kiến trúc đích: module `pos` trong tgs-ketoan, vỏ WP + SSO, app React, cache, Capacitor |
| [05-mo-hinh-du-lieu-pg.md](05-mo-hinh-du-lieu-pg.md) | Các bảng `pos_*`: đơn, dòng, thanh toán, tồn, số phiếu, khách, danh mục đồng bộ; ánh xạ từ `local_ledger` |
| [06-hop-dong-api.md](06-hop-dong-api.md) | Danh sách endpoint `/api/v1/pos/*`, quy ước, idempotency, bảng đổi từ ~150 action AJAX sang REST |
| [07-frontend-react.md](07-frontend-react.md) | Cấu trúc app React, store, hệ modal/toast, bàn phím/máy quét, bảng dữ liệu, chuyển validate |
| [08-tich-hop-wordpress-va-cache.md](08-tich-hop-wordpress-va-cache.md) | WP còn giữ gì, đồng bộ danh mục sang PG, cache, thay các hook (`tgs_sale_completed`…), số phận `tgs_accounting_bridge` |
| [09-migration-va-lo-trinh.md](09-migration-va-lo-trinh.md) | ETL dữ liệu cũ, cờ theo shop, giai đoạn chuyển tiếp, lộ trình 8 giai đoạn |
| [10-cau-hoi-mo.md](10-cau-hoi-mo.md) | Các câu hỏi còn mở, mỗi câu có sẵn phương án để chọn |
| [11-kiem-thu-doi-chieu.md](11-kiem-thu-doi-chieu.md) | Checklist đối chiếu tính năng và số liệu giữa bản cũ và bản mới, tiêu chí cho từng giai đoạn |
| [12-tan-dung-tgs-pos-react.md](12-tan-dung-tgs-pos-react.md) | Đánh giá prototype `tgs-pos-react`: giữ gì, làm lại gì, bỏ gì; **cảnh báo file dump DB đang nằm trong git** |
| [13-fake-api.md](13-fake-api.md) | Fake API bằng MSW: hành vi giả lập, kịch bản lỗi, danh sách endpoint 🧪 FAKE theo nhóm, sinh fixture, cách chuyển sang API thật |
| `anh/` | Ảnh chụp giao diện hiện tại (shop1, 23/10/2026) |

## Đọc nhanh

- **Quy mô:** màn bán hàng có khoảng 42 modal/overlay và hơn 200 câu thông báo. Có 34 trang con: 11 màn khó (L/L+), 11 màn trung bình, 12 màn dễ. Backend có khoảng 150 action AJAX, trong đó khoảng 55 action ghi dữ liệu.
- **Rủi ro lớn nhất không nằm ở giao diện.** Nó nằm ở chỗ các hệ đang đọc ngược `local_ledger`: tính tồn kho, báo cáo `tgs-bc-tk`, hoá đơn Viettel, lịch sử khách toàn quốc, khoá sổ, cùng các engine còn chạy trong PHP (khuyến mãi, QR VietinBank, loyalty). Xem [01](01-hien-trang.md) §5 và [08](08-tich-hop-wordpress-va-cache.md).
- **Hệ kế toán hiện chưa có** bảng đơn POS, tồn tức thời, bảng giá, khuyến mãi, ca, số phiếu bán, phân quyền theo chi nhánh hay refresh token. Toàn bộ phần này phải xây mới trong module `pos`. Xem [05](05-mo-hinh-du-lieu-pg.md).
- **Đường đi đề xuất** (đã sửa theo D9-D12): dọn repo `tgs-pos-react` + dựng fake API → làm toàn bộ giao diện trên dữ liệu giả, song song bên kế toán làm API thật → nối từng nhóm endpoint thật → thí điểm shop1 → migrate dữ liệu → mở rộng shop → mobile. Xem [09](09-migration-va-lo-trinh.md).
