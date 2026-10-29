# Tiến độ chuyển POS sang React

Ghi theo thứ tự thời gian, mục mới ở cuối. Mỗi mục: làm được gì, kiểm được gì, còn gì dở.
Kế hoạch gốc: `tgs_pos/docs/ke-hoach-react-api/` (bắt đầu từ `00-README.md`).

## Tồn đọng hiện tại

Cập nhật mỗi lần ghi tiến độ. Xong việc nào thì gạch khỏi đây và ghi vào nhật ký bên dưới.

| # | Việc | Ghi chú |
|---|---|---|
| 1 | Push 2 commit `5aaae7e`, `8b8717f` của `tgs_pos_react` lên `origin/main` | Đang ở máy local (`ahead 2`) |
| 2 | Commit 3 file docs đã sửa trong `tgs_pos` (04, 07, 13: MSW 3, vị trí token) | Chưa commit |
| 3 | Sửa docs 04 / 05 / 14: repo kế toán đã gộp migration thành `0001`…`0027`, docs còn ghi "mới nhất 0066" | Phát hiện 28/10 |
| 4 | Ghi vào D13 (docs 10, 14): tồn kế toán chỉ đổi khi chứng từ đã định khoản → chưa dùng được cho bán realtime | Phát hiện 28/10 |
| 5 | Nguồn giá / barcode thật cho fixture | DB LocalWP hiện chỉ có 48 bảng WP cơ bản, không có bảng sản phẩm / `local_ledger` (29/10). Tạm lấy giá từ dump cũ; barcode tạm = SKU. Cần nạp lại DB shop vào LocalWP hoặc chờ kế toán có bảng giá |
| 6 | 64 lỗi lint có sẵn trong code JS cũ của prototype (`npm run lint:all`) | Sửa dần khi làm lại từng màn |
| 7 | Gửi bên kế toán / kho các câu D13 (nguồn danh mục / giá / tồn), Q18 (ai viết module `pos`) | |

## Nhật ký

### 26/10 08:54 — Lập kế hoạch
- Khảo sát POS hiện tại (màn bán hàng, các màn quản lý, ~150 AJAX), repo kế toán, prototype `tgs_pos_react`.
- Viết bộ kế hoạch 00–13: kiến trúc, mô hình dữ liệu PG, hợp đồng API, frontend, tích hợp WP, migration, câu hỏi mở, kiểm thử, fake API.
- Commit `31b40ef` (repo `tgs_pos`).

### 27/10 14:21 — Dọn dump DB khỏi git
- Xoá `duanpos.sql`, `duanpos.csv` (dump DB thật, có `wp_users`) khỏi toàn bộ lịch sử `tgs_pos_react`, thêm `*.sql` vào `.gitignore`. Commit `2d9d0d9`, đã force push.
- **Kiểm:** `git rev-list --objects origin/main` không còn file dump.

### 27/10 14:35 — Sửa lại toàn bộ kế hoạch
- Cập nhật 02–13, thêm 14 (phụ lục cho bên cung cấp danh mục / tồn). Chốt thêm D17 (bản sao `local_ledger`), D18 (Tailwind 4 + shadcn/ui).
- Commit `8156376` (repo `tgs_pos`).

### 28/10 10:02 — Khung GĐ0'
- Nâng Tailwind 3 → 4 bằng công cụ chính thức (commit `5aaae7e`, chỉ đổi tên class trong code cũ).
- Commit `8b8717f`:
  - TypeScript (chạy chung với JS cũ), Vite `base /pos/`, router basename `/pos`.
  - shadcn/ui (Radix): button, input, label, dialog, badge, card, sonner, table, skeleton. Token màu / cỡ chữ ở `src/index.css`; ESLint chặn mã hex và `[..px]` trong code mới.
  - `packages/pos-core`: tiền VND, tổng giỏ, UUID v7, hash idempotency, mã lỗi, tìm không dấu.
  - `src/api`: client fetch (JWT, refresh khi 401, `X-Branch`, `X-Device-Id`, `Idempotency-Key`), `submitOrder` tự gửi lại cùng key, hooks TanStack Query.
  - `src/mocks` (MSW 3): auth, bootstrap + dải số phiếu, danh mục, tồn, tạo đơn có idempotency, giữ tồn QR, đơn offline, 9 kịch bản lỗi.
  - Trang thử `/pos/dev/api`; màn cũ giữ ở `/pos/`.
- **Kiểm:**
  - `npm run check` (typecheck + lint + test): 26/26 test qua (pos-core 13, hợp đồng tạo đơn 13).
  - Chạy trên Edge: chốt đơn ra `26001BT10000`, gửi lại cùng key → replay, `lost_response` → tự gửi lại lần 2, màn cũ hiện đủ, không lỗi console.
  - Bản build `VITE_API_MODE=real` không chứa MSW.

### 28/10 — Khảo sát dữ liệu kế toán (Docker `ketoan-db-1`, chỉ đọc)
- Tenant `tgs`: 20.988 sản phẩm (SKU, tên, ĐVT, nhóm hàng đủ; 20.485 mã có thuế, 503 mã chưa khai), 751 chi nhánh, 858 kho.
- **Chưa có:** bảng giá / giá (0 dòng), barcode (0), ĐVT quy đổi (13 dòng).
- **Tồn:** kế toán tính từ `inventory_movements`, chỉ ghi khi chứng từ đã định khoản; tenant `tgs` mới có 49 dòng (phiếu mua / điều chỉnh test), chưa có phiếu bán, chưa có tồn đầu. Tồn thật vẫn ở WP `local_ledger`.
- Module `catalog` kế toán đã có `feed/products`, `feed/prices`, bảng giá theo chi nhánh: hợp với hướng K của D13 cho danh mục / giá.

### 29/10 09:12 — Dữ liệu thật từ kế toán + thuế
- `scripts/export-fixtures.mjs`: lấy SKU, tên, ĐVT, nhóm hàng, thuế suất từ PG kế toán (tenant `tgs`, chỉ đọc qua `docker exec psql`); giá chưa thuế từ dump WP. Fixture: 7.486 mã (7.386 có giá, 100 quà), 727 mã hết hàng.
- Đối chiếu hai nguồn: 19.055 / 20.988 mã kế toán có trong dump WP. Giá WP × thuế kế toán ra đúng giá niêm yết (300.926 × 8% = 325.000đ) → **xác nhận giá WP là giá chưa thuế**, thuế suất kế toán đúng.
- `pos-core/tax.ts`: thuế tạm tính theo dòng, tổng giỏ gồm thuế, giá niêm yết. Luật làm tròn vẫn chờ spike 1.
- Fake tạo đơn trả tiền hàng / thuế / tổng; mã chưa khai thuế → `TAX_NOT_DECLARED`.
- Sửa lỗi: `resetDb()` dùng chung object fixture, test sửa sản phẩm làm bẩn test sau → sao chép mỗi lần reset.
- Commit `2b7d8c5`.
- **Kiểm:** `npm run check` 31/31 test qua (+3 thuế, +2 đơn: tổng gồm thuế, `TAX_NOT_DECLARED`).
- **Ghi chú:** 32 mã chưa khai thuế trong fixture đều là quà 0đ; mã có giá đều đã khai thuế.
