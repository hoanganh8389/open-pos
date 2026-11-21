# PHASE-001 (tgs_pos) · 70 — Kế hoạch kiểm thử

<!-- [2026-11-21 02:20 PM Johnny Chu - Chu Hoàng Anh] PHASE-001 (tgs_pos) W0. -->

## Máy

- **Census chéo repo:** `node <tsm>/docs/phases/PHASE-001-DANH-MUC-THEO-SITE-DONG-BO-KETOAN/tools/PHASE-001-catalog-census.selfcheck.mjs --check=G0 --pos=<đường dẫn tgs_pos>` → 0 tham chiếu `wp_global_product_name|_cat|global_htsoft_*` trong tgs_pos (trừ `docs/`, `tests/`). Mốc hiện tại: 27 dòng LIT + 63 dòng BP.
- **`rg -n "'wp_" --type php -g '!tests' -g '!docs'`** → chỉ còn nhãn `sync-integration.php:170` (hoặc đã xoá).
- **Test PHP có sẵn** (`tests/`): `test-fallback-mapper.php`, `setup-localwp.php` hiện viết cứng `wp_global_*` (:28, :142, :70) → đổi sang `tgs_catalog_table()` giả lập.
- **Test mới (php CLI, giả lập `$wpdb` như tsm `tests/`):**
  - `CatalogTableResolveTest`: mọi helper trả `get_blog_prefix($blog) . 'local_product_name'` khi truyền `$blog_id`, kể cả sau `switch_to_blog` giả lập.
  - `PriceListPerBlogTest`: hai blog cùng SKU, giá khác → `pricing_for_skus($skus, $blogA)` ≠ `($skus, $blogB)`; khoá cache khác nhau.
  - `UnknownSkuPullTest`: `catalog()` thiếu SKU → gọi `TGS_Acc_Catalog_Pull::run` đúng một lần (mock) → thử lại; mock vẫn thiếu → `WP_Error 422`; `tgs_okt_connected = false` → không gọi kéo.
  - `CacheInvalidateTest`: `do_action('tgs_catalog_changed', 5, …)` → khoá v9 của blog 5 bị xoá, blog 7 còn.
  - `NoDdlOnReadTest`: `search_products()` không chạy `CREATE INDEX` (mock `$wpdb->query` ghi nhận câu lệnh).

## Người (ca golden thuộc tgs_pos; mã G theo tsm `01-GOLDEN-MUC-TIEU.md`)

| # | Làm | Mong đợi |
|---|---|---|
| G2 | Ở blog A tạo 3 sản phẩm (tsm), một mã trống thuế; mở POS A | POS A thấy 3 mã; mã trống thuế hiện 8 %; POS B, C không thấy |
| G3 | POS A bán 1 đơn tiền mặt, trả 1 dòng | Sổ A ghi; tồn A giảm; báo cáo A có; B, C không |
| G4 | Blog B tạo mã trùng SKU với A, giá khác; POS B bán | Giá ở POS B là giá của B; mã của A không đổi |
| G7 | Kế toán sửa giá mã của tenant A | POS A thấy giá mới ≤ 1 phút (sự kiện) / ≤ 5 phút (cron); B, C không đổi; cache v9 của A đã huỷ (xem log) |
| G9 | Đơn ở A có SKU vừa tạo ở kế toán, WP chưa kéo | N3 kéo một lượt, đơn ghi được, không 422 trong log; lần 2 trong cùng phút không kéo lại |
| G14 | Gỡ bridge | POS A, B, C vẫn bán; không fatal; màn admin không lỗi |
| T-POS-1 | Báo cáo BCTK của blog A chạy từ Network / blog khác bằng `blog_id=A` | Tên hàng, giá là của A (không phải của blog đang đứng) |
| T-POS-2 | Gọi AJAX `tgs_pos_return` với `blog_id` của blog mà user không có quyền | Bị từ chối **trước** khi switch |
| T-POS-3 | Blog mới chưa ai vào admin, mở POS | Không fatal; thông báo "chưa có bảng" hoặc bảng đã được tsm tạo khi tạo site |
| T-POS-4 | Multisite tiền tố `xx_` | Lô, policy, training không lỗi "table doesn't exist" |
