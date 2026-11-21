# PHASE-001 (tgs_pos) · 00 — Master plan

> ⚠️ **21/11 05:18 PM — đọc [open-pos-backend 28](https://github.com/hoanganh8389/open-pos-backend/blob/docs/phase-001-danh-muc-theo-site/docs/phases/PHASE-001-DANH-MUC-THEO-SITE-DONG-BO-KETOAN/28-QUYET-DINH-BANG-LOCAL-O-GIUA.md) trước.** Admin chọn nguồn danh mục theo blog (`tgs_catalog_source` = `local` hoặc `ketoan`); blog `local` tự quản và bán như standalone, blog `ketoan` theo open-ketoan. **Quầy luôn đọc / ghi bảng local; đơn ghi `local_ledger` trước rồi gửi lên** (D001-20). Vì vậy POS React phải đổi đường ghi đơn (đảo D1; Q001-26 đề xuất làm ở phase riêng) và đọc danh mục từ bảng local cho mọi blog (P001-9 đổi). Repo đổi tên **open-pos** (trước `tgs_pos`; thư mục plugin giữ nguyên). Banner 04:40 PM "bỏ standalone" đã bị thay.

<!-- [2026-11-21 02:20 PM Johnny Chu - Chu Hoàng Anh] PHASE-001 (tgs_pos) W0 — từ khảo sát máy 21/11 (evidence/census-2026-11-21-tgs_pos.md). -->

## 0. Chỉ đạo của chủ (21/11)

> *"Mình up bộ 3 plugin tsm, pos, bridge lên môi trường multisite của bizcity và cần cài đặt xong, 3 plugin này có thể chạy thành công riêng từng blog site con. Setup sản phẩm, bán hàng, độc lập. Và bridge ở site nào cấu hình kết nối api với open-ketoan của site đó thì sẽ tự động sync được với open-ketoan đó."*

Phần của tgs_pos trong câu đó: **bán hàng độc lập theo blog** (G2–G4, G14) và **nhận catalog đã đồng bộ** (G7, G9).

## 1. Hiện trạng (file:dòng ở [10](10-INVENTORY.md))

| Điều | Thực tế |
|---|---|
| Tên bảng catalog | 4 helper trả tên viết cứng `'wp_global_*'` (`functions/class-tgs-pos-global-products.php:25-53`), 4 helper giá / ĐVT dùng `base_prefix` (`class-tgs-pos-price-list.php:44-60, 432`), 2 helper material-policy `base_prefix`. Thêm **9 chỗ vượt helper** viết cứng, 7 fallback `defined(...) ?: 'wp_global_*'`, 63 dòng `base_prefix.'global_*'` ở 27 file |
| Bốn truy vấn chính | `search_products()` (:396), `query_products()` (:954), `get_all_products_for_search()` (:1458 — SKU theo blog từ `local_ledger_item` JOIN catalog mạng; **thiếu bảng ledger thì dump toàn mạng** :1541-1548), giá `TGS_POS_Price_List::pricing_for_skus` (:810) |
| Cache | `tgs_pos_all_products_v9_<blog>_<policy>` chỉ object-cache 60 giây, **không chỗ nào huỷ**; nhóm cache giá `global.price` / `global.pricing` khoá theo id bảng giá + SKU, **không theo blog** |
| Khách hàng | Đã theo blog: POS chỉ ghi `{prefix}local_ledger_person` (621 chỗ, 24 file); không ghi bảng global |
| Sổ bán hàng | Toàn bộ `$wpdb->prefix` (`local_ledger`, `_item`, `_meta`, `_person`, `tgs_pos_mirror`). `local_ledger_item.local_product_name_id == global_product_name_id` (order-mapper :366); khoá join thật là `local_product_sku` (105 chỗ); lô theo `global_product_lot_id` |
| Ngữ cảnh blog | 283 `get_current_blog_id()`, 14 `switch_to_blog()`; 3 chỗ switch theo `$_REQUEST['blog_id']` **trước** khi kiểm quyền (ajax-return:42, ajax-exchange-return:28, ajax-policy-stats:30). Mã chi nhánh: option `tgs_pos_branch_code` → `TGS_Acc_Source::shop_code` → cột tuỳ biến `wp_blogs.tgs_site_code` (29 chỗ) |
| Phụ thuộc cứng | `TGS_Item_Variant` (tsm) 13 chỗ **không guard**, kể cả mọi dòng catalog và mọi checkout; `TGS_Global_Transfer` (tsm) không guard ở báo cáo tồn / BCTK / recon; `TTCK_API` không guard ở thanh toán QR / chuyển khoản. Viettel, loyalty, bridge: có guard |
| Tạo bảng | Không móc `wp_initialize_site`; không tạo bảng catalog / ledger (dựa vào tsm); `search_products()` chạy `CREATE INDEX` trên catalog từ đường đọc (`class-tgs-pos-index-helper.php:19-55`) |
| Mã lạ | `TGS_POS_Order_Mapper::catalog()` (:367-377) thiếu SKU → `WP_Error 422 tgs_map_unknown_sku` (:48-54); không kéo, không thử lại |
| Tìm blog cho sự kiện vào | `/ketoan-events` quét **mọi site** so `branch_code` (`class-tgs-pos-ketoan-events.php:180-189`) |
| POS React | Catalog từ `/pos/catalog/snapshot` của kế toán, không từ tgs_pos |

**Một câu:** tgs_pos đã "theo blog" ở sổ bán hàng và khách hàng; chỉ còn **đường đọc catalog / giá / thuế và cache** là theo mạng. Đổi đích đọc là việc nhỏ về số chỗ (4 helper + 9 chỗ), nhưng mọi chỗ nhận `$blog_id` mà không `switch_to_blog` phải truyền `$blog_id` vào helper, không thì báo cáo của blog A ghép catalog của blog B.

## 2. Quyết định (P001-*)

| # | Quyết định | Vì sao |
|---|---|---|
| P001-1 | tgs_pos **không tự định nghĩa tên bảng catalog**. Mọi đường đọc đi qua `tgs_catalog_table($kind, $blog_id)` của tsm. Không còn helper trả `'wp_global_*'`; không còn fallback viết cứng | Một nguồn tên bảng (bản đồ §2.2). tsm là plugin bắt buộc của bộ (đã phụ thuộc cứng `TGS_Item_Variant`) |
| P001-2 | Mọi helper catalog / giá / ĐVT **nhận `$blog_id`** và dùng `get_blog_prefix($blog_id)`, kể cả khi gọi từ báo cáo chéo blog. Cache giá / ĐVT thêm `blog_id` vào khoá và nhóm | Rủi ro #1, #5, #10 của khảo sát |
| P001-3 | Lô, chính sách bán, PO, stock-max: **giữ bảng global** trong phase, nhưng tên bảng viết cứng `wp_` đổi sang `$wpdb->base_prefix` | Q001-11; multisite tiền tố khác không vỡ |
| P001-4 | Bỏ DDL từ đường đọc (`ensure_search_indexes`) — index là việc của tsm khi tạo bảng. Bỏ fallback dump toàn mạng khi thiếu `local_ledger_item`: thiếu bảng thì trả rỗng và ghi log | Rủi ro #9 |
| P001-5 | Cache: lắng `tgs_catalog_changed($blog)` để huỷ `tgs_pos_all_products_v9_<blog>_*`, `tgs_pos_search_rows_*`, nhóm `global.price` / `global.pricing`, `TGS_POS_Price_List::flush_cache()`. Thêm `tgs_catalog_version` của blog vào khoá cache | Hiện không có huỷ cache nào |
| P001-6 | N3: `catalog()` thiếu SKU và `tgs_okt_connected($blog)` → `TGS_Acc_Catalog_Pull::run($blog, ['reason'=>'unknown_sku'])` (tsm tự chặn 1 lần / phút) → thử lại một lần → vẫn thiếu thì 422 như cũ. Chạy **sau** `switch_to_blog` của ketoan-events | Bản đồ §2.3 |
| P001-7 | Thuế: dòng không có thuế dùng `tgs_default_vat_rate($blog)` của tsm thay cho `tax_missing=1` | Q001-6 |
| P001-8 | Ba AJAX `switch_to_blog($_REQUEST['blog_id'])` phải kiểm quyền trên blog đích **trước** khi switch | Rủi ro #10 |
| P001-9 | POS React: blog `connected` đọc `/pos/catalog/snapshot` của kế toán như nay; blog `standalone` đọc `GET /wp-json/tgs-shop/v1/catalog/snapshot` của tsm. Shell truyền `catalogSource` theo `tgs_okt_connected($blog)` | G14 cho POS React |
| P001-10 | Tìm blog cho sự kiện vào không còn là việc của tgs_pos: bridge tìm theo tenant rồi gọi mirror với `blog_id`. `blog_for_branch()` giữ làm vỏ cho tới khi bridge C5 xong | Bản đồ §2.1 |
| P001-11 | Tài liệu `docs/ke-hoach-react-api/*` ghi D13: thêm phụ chú "áp cho blog đã kết nối; blog standalone thì blog là gốc"; `13-fake-api.md` đổi tên bảng | Khảo sát §9 |

## 3. Bước làm (gắn mốc chương trình)

| Bước | Mốc | Sau bước này | Việc |
|---|---|---|---|
| **T1** | M1 | 4 + 4 + 2 helper trả tên bảng theo blog qua `tgs_catalog_table()`; nhận `$blog_id` | P001-T1 |
| **T2** | M1 | 9 chỗ vượt helper + 7 fallback + `promo-migrate` dùng helper; `wp_` viết cứng ở lô / policy / training → `base_prefix` | P001-T2 |
| **T3** | M1 | Giá, ĐVT, `is_main`, công ty / chi nhánh (`TGS_POS_Price_List`) đọc bảng giá của blog; luật DM14 giữ; cache khoá theo blog | P001-T3 |
| **T4** | M1 | Báo cáo chéo blog (22 chỗ `get_blog_prefix`) truyền `$blog_id` vào helper catalog / giá; 3 AJAX kiểm quyền trước khi switch | P001-T4 |
| **T5** | M1 | Bỏ `CREATE INDEX` từ đường đọc; bỏ dump toàn mạng; thuế mặc định từ tsm | P001-T5 |
| **CACHE** | M1 | Lắng `tgs_catalog_changed`, huỷ đúng khoá | P001-CACHE |
| **N3** | M3 | Mã lạ → kéo → thử lại | P001-N3 |
| **P3** | M5 | POS React chọn nguồn snapshot theo chế độ | P001-P3 |
| **DOC** | M1 | Phụ chú D13, sửa `13-fake-api.md` | P001-DOC |

## 4. Phụ thuộc

- **tsm trước:** S001-C11 (`tgs_catalog_table()`, bảng theo prefix) phải merge trước T1. S001-C5 (hook `tgs_catalog_changed`) trước CACHE. S001-C8 (`TGS_Acc_Catalog_Pull`) trước N3. S001-P3 route snapshot trước P3.
- **bridge:** `tgs_okt_connected()` (B001-C6) trước N3 và P3; khi chưa có, tsm dự phòng trả `false` nên T1–T5 không bị chặn.
- **Cờ lùi:** `tgs_catalog_store = global` của tsm: `tgs_catalog_table()` trả bảng global → tgs_pos bản mới chạy được trên dữ liệu cũ.

## 5. Không làm

- Không đổi sổ bán hàng, khách hàng, mirror.
- Không tách lô / PO / stock-max theo blog.
- Không viết lại POS React; không thêm endpoint catalog ở tgs_pos (snapshot standalone do tsm phục vụ).
- Không deploy: theo [95](95-DEPLOY-LIST.md), hỏi chủ trước.
