# Tiến độ chuyển POS sang React

Ghi theo thứ tự thời gian, mục mới ở cuối. Mỗi mục: làm được gì, kiểm được gì, còn gì dở.
Kế hoạch gốc: `tgs_pos/docs/ke-hoach-react-api/` (bắt đầu từ `00-README.md`).

## Tồn đọng hiện tại

Cập nhật mỗi lần ghi tiến độ. Xong việc nào thì gạch khỏi đây và ghi vào nhật ký bên dưới.

| # | Việc | Ghi chú |
|---|---|---|
| 1 | Push lên remote: `tgs_pos_react` (từ `5aaae7e` trở đi) và `tgs_pos` (docs, từ `6b70b2d`) | Đang ở máy local, người dùng tự push |
| 5 | Nguồn giá / barcode thật cho fixture | DB LocalWP hiện chỉ có 48 bảng WP cơ bản, không có bảng sản phẩm / `local_ledger` (29/10). Tạm lấy giá từ dump cũ; barcode tạm = SKU. Cần nạp lại DB shop vào LocalWP hoặc kế toán nạp bảng giá (docs 15 §4) |
| 6 | 64 lỗi lint có sẵn trong code JS cũ của prototype (`npm run lint:all`) | Sửa dần khi làm lại từng màn |
| 7 | Gửi bên kế toán / kho các câu D13 (nguồn danh mục / giá / tồn), Q18 (ai viết module `pos`) | Gửi kèm docs 15 |
| 8 | Catalog chưa lưu IndexedDB: mỗi lần mở trang tải lại toàn bộ (~1,4MB fixture) | Làm cùng lưu giỏ (Dexie) |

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

### 29/10 09:16 — Màn bán hàng mới `/pos/sale`: bố cục + tìm sản phẩm
- `features/catalog`: tìm ngay trên catalog đã tải về máy: không dấu, không cần đúng thứ tự từ, theo SKU, barcode (nhiều mã cách `/`). Thứ tự: trùng mã → mã bắt đầu bằng chuỗi gõ → tên bắt đầu bằng từ đầu → tên chứa đủ từ.
- Ô tìm: ↑ ↓ chọn, Enter thêm vào giỏ, máy quét (gõ mã + Enter, không đợi gợi ý), mã không có → báo lỗi và bôi đen để lần quét sau ghi đè. Gợi ý hiện giá gồm thuế và tồn (hết hàng có nhãn đỏ).
- `SaleScreen`: thanh trên (số phiếu, ngày, ca, chi nhánh, thu ngân), bảng hàng (mã, tên, SL, ĐVT, đơn giá, thuế, thành tiền), cột phải (khách lẻ, tiền hàng, thuế GTGT, khách phải trả, nút Thanh toán F9 — chưa bật). F2 về ô tìm.
- Sửa fake: bootstrap trả lại dải số máy đang giữ, trước đây mỗi lần tải trang mất 20 số.
- Commit `bf8c7ad`.
- **Kiểm:**
  - `npm run check`: 38/38 test (+6 tìm kiếm, +1 bootstrap giữ dải số). Tìm trên 7.486 mã thật: dưới 50ms mỗi lần.
  - Edge (`/pos/sale`): danh mục sẵn sàng sau ~2,2 giây; "biomil plus" ra đúng 3 mã Biomil; ↓ + Enter chọn dòng 2; quét `100021001` hai lần → SL 2; mã `999999999` → báo không tìm thấy; F2 quay về ô tìm; tổng 902.778 + thuế 72.222 = **975.000đ** khớp giá niêm yết. Màn cũ `/pos/` vẫn chạy. Không lỗi console.
- **Còn dở:** dòng hàng mới giữ tạm trong state (chưa sửa SL / xoá / nhiều tab / lưu khi tải lại) → làm 30/10. Catalog chưa lưu IndexedDB, mỗi lần mở trang tải lại toàn bộ.

### 29/10 09:18 — Đối chiếu dữ liệu POS ↔ kế toán, dọn tồn đọng docs
- Viết `tgs_pos/docs/ke-hoach-react-api/15-doi-chieu-du-lieu-ke-toan.md`: từng trường POS cần ↔ cột kế toán ↔ số liệu thật. Kế toán đã có `catalog/feed/products|prices|meta` và cơ chế báo "danh mục vừa đổi" sang hệ thống bán hàng (hợp với SSE `catalog.version`). Thiếu: giá (bảng có, 0 dòng), barcode (0), ĐVT quy đổi (13 dòng), cờ dưới 24 tháng (0), lô / HSD, tồn tức thời, khuyến mãi.
- Ghi vào D13 (docs 10): tồn ở kế toán chỉ đổi khi chứng từ đã định khoản → chọn K thì kế toán phải có tồn tức thời. (Tồn đọng #4 xong.)
- Sửa docs 05: số migration theo repo kế toán mới (`0001`…`0027`). (Tồn đọng #3 xong.)
- Commit docs `6b70b2d` (repo `tgs_pos`), gồm cả 3 file sửa MSW 3 hôm 28/10. (Tồn đọng #2 xong.)

### 29/10 09:25 — Giỏ hàng nhiều tab hoá đơn, tự lưu (việc của 30/10, làm sớm)
- `features/cart/cartLogic.ts`: toàn hàm thuần.
  - Tab: mở / đóng / chuyển, tối đa 10, lấy số nhỏ nhất còn trống. Mỗi tab mang một id đơn (UUID v7) cố định.
  - Dòng hàng: cùng mã thì cộng dồn; SL phải > 0; giảm theo % (≤ 100) hoặc theo tiền; xoá dòng.
  - Xoá giỏ / thanh toán xong: làm trống tab **và đổi id đơn**, để lần bán sau không trùng id đơn cũ trên server.
  - Giữ key của lần thanh toán đang dở; bỏ tab quá 8 giờ, trừ tab đang dở thanh toán.
  - Đếm số lượng mã đang nằm ở các tab khác, để cảnh báo tồn.
- `core/db.ts` (Dexie) + `cartPersistence.ts`: nạp giỏ khi mở màn; gom thay đổi 300ms rồi chỉ ghi tab vừa đổi; xoá tab đã đóng / quá hạn khỏi DB. IndexedDB bị chặn thì vẫn bán được, có cảnh báo.
- Giao diện:
  - `InvoiceTabs`: đóng tab / xoá giỏ còn hàng thì hỏi lại bằng `ConfirmDialog` (shadcn alert-dialog).
  - `CartGrid`: sửa SL, CK %, CK đ ngay trong bảng; xoá dòng; cột tồn báo đỏ khi SL ở tab này + các tab khác vượt tồn.
  - `NumberCell`: ô số sửa tại chỗ (focus thì bôi đen, Enter / rời ô thì lưu, Esc thì huỷ).
- Sửa lỗi:
  - `NumberCell` lưu hai lần khi bấm Enter: giờ chỉ lưu ở `onBlur`.
  - Testing Library không tự dọn DOM giữa các test (Vitest không bật globals): thêm `cleanup` vào `src/test/setup.ts`.
- Commit `cac6fef`; thêm `src/shared` vào `npm run lint`.
- **Kiểm:**
  - `npm run check`: 61/61 test (+14 logic giỏ, +5 lưu IndexedDB chạy trên fake-indexeddb, +4 ô số).
  - Edge `/pos/sale`:
    - HĐ1: quét Biomil, sửa SL = 3 → 975.000; Kun giảm 10% → 12.600 (12.963 − 1.296 = 11.667 + thuế 933). Tổng **987.600đ** khớp.
    - HĐ2: Biomil 800g → 650.000.
    - **Tải lại trang: còn đủ 2 hoá đơn, đúng tab đang mở, đúng số liệu.**
    - Đóng HĐ1 → hộp xác nhận; Huỷ thì giữ, Đóng thì mất. Xoá giỏ → 0 dòng, tổng 0.
    - Không lỗi console.
- **Còn dở:** chọn khách (đang cố định "Khách lẻ"); catalog chưa lưu IndexedDB (tồn đọng #8); ghi chú hoá đơn / ghi chú dòng chưa có ô nhập.

### 29/10 09:29 — Hợp đồng API OpenAPI + contract test (việc của 30/10, làm sớm)
- `openapi/pos.yaml` (OpenAPI 3.1) cho 11 endpoint đã có fake: đổi vé / refresh, bootstrap, cấp dải số phiếu, snapshot / tìm / tra mã danh mục, tồn, tạo / xem / huỷ đơn. Có khuôn phản hồi + lỗi chung, header `Idempotency-Key`, `Idempotent-Replayed`.
- `npm run gen:api` sinh `src/api/schema.d.ts` (739 dòng); `types.ts` bỏ viết tay, chỉ đặt tên lại kiểu sinh ra. Typecheck qua ngay → kiểu cũ và đặc tả khớp nhau.
- Vướng: `openapi-typescript` 7 chỉ khai hỗ trợ TypeScript 5, dự án dùng TS 6 → chạy qua `npx` kèm `typescript@5`, không cài vào dự án.
- `src/api/contract.test.ts`: gọi từng endpoint của fake, kiểm phản hồi khớp đặc tả bằng Ajv (JSON Schema 2020-12), **cả phản hồi lỗi**:
  - Phiên: 200 / 401 / 422.
  - Danh mục: snapshot **toàn bộ 7.486 sản phẩm thật**, tìm, tra mã có / không có, tồn, nguồn A lỗi 503.
  - Đơn: tạo 201, replay, trùng id → 200, `IDEMPOTENCY_MISMATCH`, `PRICE_CHANGED`, xem 200 / 404, đơn QR, huỷ 200 / 409.
  - Kiểm `OrderDraft` client gửi đi; có test ngược bảo đảm dữ liệu sai bị bắt (tiền dạng chuỗi, tiền lẻ, thiếu trường, lỗi thiếu message).
- Commit: xem `git log` ("Hợp đồng API OpenAPI + contract test").
- **Kiểm:** `npm run check` 67/67 test (+6 contract).
- **Còn dở:** đặc tả mới phủ các endpoint đã có fake; endpoint mới (khách hàng, thanh toán QR, hoàn…) thêm vào khi làm.
