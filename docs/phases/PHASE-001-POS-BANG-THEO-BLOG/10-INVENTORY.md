# PHASE-001 (tgs_pos) · 10 — Hiện trạng mã (tóm từ khảo sát 21/11)

<!-- [2026-11-21 02:20 PM Johnny Chu - Chu Hoàng Anh] PHASE-001 (tgs_pos) W0 — tóm tiếng Việt có file:dòng; bản đầy đủ ở evidence/census-2026-11-21-tgs_pos.md. -->

Repo `e2e2778`, 208 file PHP ngoài test. Ký hiệu: **LIT** = viết cứng `'wp_global_…'` · **BP** = `$wpdb->base_prefix . 'global_…'` · **CONST** = hằng tsm có fallback LIT · **PFX** = `$wpdb->prefix` / `get_blog_prefix()`.

## 1. Đường đọc catalog / giá

### 1.1 Helper tên bảng (điểm thắt)

| Helper | file:dòng | Trả | Kiểu | Số chỗ gọi |
|---|---|---|---|---|
| `TGS_POS_Global_Products::product_table()` | `functions/class-tgs-pos-global-products.php:25-29` | `wp_global_product_name` | LIT | 19 / 5 file |
| `::lot_table()` | :31-35 | `wp_global_product_lots` | LIT | 2 |
| `::milk_under24_table()` | :37-41 | `{base}global_milk_under24m` | BP | 4 |
| `::category_table()` | :43-47 | `wp_global_product_cat` | LIT | 2 |
| `::policy_table()` | :49-53 | `wp_global_selling_policy` | LIT | 2 |
| `TGS_POS_Price_List::convert_table()` / `price_list_table()` / `price_list_blog_table()` / `unit_base_table()` | `functions/class-tgs-pos-price-list.php:44-60, 432-436` | `{base}global_htsoft_*` | BP | 5 / 4 / 1 / 3 |
| `TGS_POS_Material_Policy::product_table()` / `category_table()` | `functions/class-tgs-pos-material-policy.php:40-50` | `{base}global_product_*` | BP | — |
| `TGS_POS_Stock_Max_Helper::global_product_table()` | `includes/stock-max/class-tgs-pos-stock-max-helper.php:49-53` | hằng tsm hoặc LIT; `ensure_global_product_source()` (:19-47) còn `require_once` file của tsm theo đường dẫn | CONST | — |

`TGS_TABLE_LOCAL_PRODUCT_NAME` / `_CAT`: **0 tham chiếu** trong tgs_pos. `{prefix}local_product_name` chỉ đọc ở 3 chỗ (policy-stats :754, recon-adjustment :212, bctk-sales-service :821).

### 1.2 Bốn truy vấn chính

| # | Hàm | file:dòng | Ghi chú |
|---|---|---|---|
| 1 | `search_products()` | global-products :396-572, SQL :538 | tồn theo blog qua `get_stock_for_skus_local()` (:173-348) |
| 2 | `query_products()` | :954-1038 | |
| 3 | `get_all_products_for_search()` | :1458-1650, SQL :1522-1548 | SKU theo blog từ `local_ledger_item` JOIN catalog mạng; **thiếu bảng ledger → dump toàn mạng** (:1541-1548); giá :1564 qua `pricing_for_skus($skus,$blog)`; thuế :1572-1581 NULL → `tax_missing=1` |
| 4 | `TGS_POS_Price_List::configs_for_skus()` / `pricing_for_skus()` | price-list :206-329, :810-896 | `current_id($blog)` (:94-160): hub plugin → `price_list_blog WHERE blog_id` (:136-145) → `is_default` (:150-154); luật "hàng chính không lấy giá chi nhánh" (:330-386); ĐVT `unit_base` "global, không theo bảng giá" (:443-479) |

Cây nhóm POS **sinh từ `global_product_category_path` của sản phẩm** (`category_product_maps()` :1039-1108), không từ bảng nhóm.

### 1.3 Chín chỗ vượt helper (viết cứng lại)

| file:dòng | Bảng | Kiểu |
|---|---|---|
| `functions/class-tgs-pos-order-handler.php:1665-1675` | product_name (sku, unit, is_tracking, tax, is_kct mỗi dòng xuất) | LIT |
| `…order-handler.php:1961`, `:2122`, `:2146` | product_lots (**:2146 là UPDATE `global_product_lot_status`**) | LIT |
| `functions/ajax/class-tgs-pos-ajax-product.php:957`, `:1047` | product_name | LIT |
| `functions/ajax/class-tgs-pos-ajax-order.php:4397` | `FROM wp_global_product_name` **trong chuỗi SQL** | LIT |
| `includes/class-tgs-pos-realtime-inventory-ajax.php:111` | `FROM wp_global_product_name` trong SQL | LIT |
| `functions/class-tgs-pos-index-helper.php:28` | `CREATE INDEX` trên product_name | LIT, DDL |
| `includes/class-tgs-pos-promo-migrate.php:33` | `const TABLE = 'wp_global_selling_policy'` | LIT |
| Fallback `defined(TGS_TABLE_GLOBAL_*) ?: 'wp_global_*'` | order-mapper :372, stock-max-helper :52, ajax-order :6099 / :7527 / :8069, policy-stats :63 / :341 | CONST |

Thêm **63 dòng BP** ở 27 file (danh sách đủ ở evidence §1.5–1.6): order-handler :378, ajax-order :2457 / :5670, return-service :274 / :349 / :386 / :1146, bctk-sales-service :853 / :865 / :885, stock-report-service, category-sales-service :13-22, expiring-products, recon-gate, stock-max, manual-promotion-fallback :154…

Thuế `global_product_tax` đọc ở 6 file (order-handler 4, global-products 4, ajax-order 3, realtime-inventory-ajax 2, ajax-htsoft 2, manual-promotion 2). Không bao giờ đọc từ bảng theo blog.

### 1.4 Cache

- `tgs_pos_all_products_v9_<blog>_<policy>` (:1477): object-cache nhóm `tgs_pos`, 60 giây. **Không chỗ nào huỷ.** Chuỗi `v3` không có trong tgs_pos (chỗ xoá `v3` nằm ở tsm, vô hiệu).
- `tgs_pos_search_rows_v2_<md5>` (:108-130): có `blog_id` trong chữ ký; lưu cả site transient.
- `TGS_POS_Cache` (`includes/cache/class-tgs-pos-cache.php`) nhóm `global.price`, `global.pricing`, `global.site`… khoá theo id bảng giá + SKU, **không theo blog** → Redis dùng chung thì hai blog cùng id bảng giá chia sẻ giá.
- Trình duyệt: `assets/js/pos-product-simple-search.js:306-307` xoá `localStorage` `tgs_pos_all_products_<blogId>`.

## 2. Khách hàng — đã theo blog

POS chỉ ghi `{prefix}local_ledger_person` (writer: customer-resolve :66 / :97 / :152 / :239; order-handler :1176 / :1245 / :1280; ajax-customer :306; ajax-order :4089; ledger-mirror :318-336). **Không** câu SQL nào nêu `wp_global_customer_*`. Tra cứu chéo shop đi qua `TGS_Global_Customer_History` của tsm (có guard ở `ajax-global-customer.php:71, 150`). Route mới `POST tgs-pos/v1/customers` (NT-BH-035) tạo khách ở kế toán rồi mirror về blog.

## 3. Sổ bán hàng — đã theo blog

Mọi bảng `local_ledger*`, `tgs_pos_mirror`, `local_cash_fund_entry` dùng `$wpdb->prefix` (writer liệt kê ở evidence §3). Cột tham chiếu catalog trên `local_ledger_item`:

| Cột | Giá trị | Số chỗ |
|---|---|---|
| `local_product_name_id` | = `global_product_name_id` (order-mapper :366, :235-236; order-handler :1869-1870) | 37 / 14 file |
| `global_product_name_id` | | 86 / 20 file |
| `local_product_sku` | **khoá join thật** cho tồn, chuyển kho, mirror | 105 / 21 file |
| `list_product_lots` | JSON `global_product_lot_id` | 24 / 5 file |

→ Chuyển catalog theo blog **giữ id** thì hai cột id vẫn khớp; join theo SKU không đổi; lô vẫn global.

## 4. Ngữ cảnh blog

- `get_current_blog_id()` 283 chỗ. `switch_to_blog()` 14 chỗ mã (12 file): material-policy :203 / :228 (đi lên cây phân cấp), **ajax-return :42, ajax-exchange-return :28, ajax-policy-stats :30 (switch theo `$_REQUEST['blog_id']` trước khi kiểm quyền)**, ajax-bctk-sales :45 / :83 (có kiểm), po-request :137, ketoan-events :142 / :170, ledger-mirror :145, loyalty-push :237.
- Mã chi nhánh: `TGS_POS_React_Shell::branch_code()` (`includes/class-tgs-pos-react-shell.php:340-360`): option `tgs_pos_branch_code` → `TGS_Acc_Source::shop_code` → cột `wp_blogs.tgs_site_code` (29 chỗ dùng cột này; multisite mới **không có cột**).
- `X-Branch`: chỉ client React gửi; PHP không đọc.
- Phân cấp `tgs_multisite_hierarchy_data`: material-policy :327, có fallback quét `get_sites(2000)` theo hậu tố domain (:361-398).
- Blog 1 đặc biệt chỉ ở activity-stats :110. `BLOG_ID_CURRENT_SITE` không dùng.

## 5. Phụ thuộc plugin

| Lớp ngoài | Guard | Mức |
|---|---|---|
| `TGS_Item_Variant` (tsm) | **0 guard**, 13 chỗ: global-products :1211 / :1568 / :1609 (mọi dòng catalog), order-handler :65 / :72 (mọi checkout), gift-tax-guard, promo-split, return-service :492, bill-zalo, ajax-order :4509, ajax-htsoft :118 | **Fatal nếu thiếu tsm** |
| `TGS_Global_Transfer` (tsm) | 34 chỗ, 13 guard; không guard ở bctk-sales-service :162 / :263 / :409, stock-report-service :60 / :200, recon-gate :366, realtime-inventory :221 | Fatal ở báo cáo tồn / BCTK / recon |
| `TTCK_API` (thanh toán) | 59 chỗ, 21 guard; không guard ở ajax-order (QR / chuyển khoản), qr-gateway | Fatal ở thanh toán QR; tiền mặt vẫn chạy |
| Viettel, loyalty, bridge (`TGS_Acc_*`), hierarchy, book-close, `TGS_Global_Customer_History` | có guard | Tuỳ chọn |

Hằng tsm: tgs_pos không bắt buộc (đều `defined()`), nhưng fallback viết cứng `wp_global_*` / số loại ledger.

## 6. Kích hoạt, tạo bảng

- `register_activation_hook` → tạo trang POS + bảng mạng `{base}tgs_pos_site_permissions`. **Không** tạo `local_ledger*`, catalog. Không móc `wp_initialize_site`.
- `admin_init` / `init` / `template_redirect`: ALTER cột trên bảng theo blog (schema-guard, index-helper :107), dbDelta vài bảng global tiền / QR / recon.
- `search_products()` → `TGS_POS_Index_Helper::ensure_search_indexes()` (:19-55) **CREATE INDEX trên catalog từ đường đọc**.

## 7. REST / AJAX

| Route `tgs-pos/v1` | file | Ghi chú |
|---|---|---|
| `POST /ledger-mirror` | ledger-mirror :60-63 | body có `blog_id`; 409 nếu `tgs_pos_engine != react` |
| `POST /ketoan-events` | ketoan-events :44-47 | tìm blog bằng `blog_for_branch` quét mọi site (:180-189) → `to_mirror` → `apply` |
| `POST/GET /fallback-orders` | fallback :38-40 | blog hiện tại |
| `POST /customers` | customer-gateway :38-41 | |
| `/qr*`, `/einvoice/sale/{id}`, `/cron/{job}` | | `/cron` đọc `wp_blogs.tgs_site_code` |

**Điểm N3:** `TGS_POS_Order_Mapper::to_mirror()` → `catalog()` (`includes/class-tgs-pos-order-mapper.php:367-377`, đọc `TGS_TABLE_GLOBAL_PRODUCT_NAME ?: 'wp_global_product_name'`) → thiếu SKU → `WP_Error('tgs_map_unknown_sku', 422)` (:48-54). Cả `/ketoan-events` và `/fallback-orders` trả 422 này. Chưa có kéo / thử lại.

AJAX: 177 `wp_ajax_*`, 161 action. React boot (`react-shell :233-262`) truyền `apiBase`, `branchCode`, `blogId`. Catalog của React đến từ `/pos/catalog/snapshot` của kế toán.

## 8. `wp_` viết cứng

54 token `wp_global_` ở 23 file, **27 dòng mã** (danh sách §1.3). Khác: `includes/class-tgs-pos-sync-integration.php:170` nhãn `'wp_local_ledger'`; template training :16, :7 `wp_global_training_content` trong SQL. Không có `wp_blogs` viết cứng (đều `$wpdb->blogs`).

## 9. Tài liệu cần sửa (phụ chú D13)

`docs/ke-hoach-react-api/`: `00-README.md:17, 47, 50, 54, 82, 139, 145` · `10-cau-hoi-mo.md:3, 9, 11, 21` · `16-che-do-du-phong.md:3, 9, 19, 28, 29, 113` · `08-tich-hop-wordpress-va-cache.md:9, 27` · `13-fake-api.md:88, 126` (nêu tên bảng mạng) · `01-hien-trang.md`, `02-…`, `03-…`, `04-…`, `06-…`, `09-…` (dòng ở evidence §9). Ngoài ra `docs/global-product-flow.md`, `GIA_VA_DON_VI_TINH.md`, `DATABASE_ANALYSIS.md`, `MIGRATION_INDEPENDENT.md`.

## 10. Mười rủi ro (tóm; đủ ở evidence)

1. Helper là lược đồ thật; đổi helper mà không truyền `$blog_id` → báo cáo ghép sai blog.
2. 9 chỗ vượt helper + 7 fallback + 63 dòng BP.
3. Id: `local_product_name_id == global_product_name_id`; lô theo `global_product_lot_id`, POS còn UPDATE lô.
4. Bảng giá gán theo blog ở bảng mạng, luật hai bảng giá (công ty + chi nhánh).
5. Cache giá / ĐVT không khoá theo blog.
6. Material policy: nhóm theo id mạng; fallback quét 2000 site.
7. Phụ thuộc cứng `TGS_Item_Variant`, `TGS_Global_Transfer`.
8. Tìm blog cho sự kiện vào quét mọi site; `tgs_site_code` không có ở multisite mới.
9. Không móc site mới; DDL từ đường đọc; dump toàn mạng khi thiếu bảng.
10. AJAX switch blog theo tham số trước khi kiểm quyền; cache v9 không bao giờ huỷ.
