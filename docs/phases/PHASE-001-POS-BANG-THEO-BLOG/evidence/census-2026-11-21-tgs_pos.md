# Census: tgs_pos ("open-pos") — per-blog catalog split

Repo: `tgs_pos` @ origin/main `e2e2778` (read-only census, 2026-11-21).
Scope: 208 non-test PHP files (excludes `tests/`, `tools/`, `react/scripts/`). Paths are relative to the repo root; `tests/`, `tools/` and `react/scripts/*/run-php.php` are listed only where they matter.

Legend for "how table is named":
- **LIT** = literal `'wp_global_…'` (ignores `$wpdb->base_prefix` entirely)
- **BP** = `$wpdb->base_prefix . 'global_…'` (network prefix; still network-wide)
- **CONST** = `TGS_TABLE_GLOBAL_*` from tsm with a LIT/BP fallback
- **PFX** = `$wpdb->prefix` / `get_blog_prefix($blog_id)` (per-blog)

---

## 1. Catalog / price read paths

### 1.1 Table-name helpers (the choke points)

| Helper | File:line | Returns | Naming |
|---|---|---|---|
| `TGS_POS_Global_Products::product_table()` | functions/class-tgs-pos-global-products.php:25-29 | `wp_global_product_name` | LIT (comment: "Force wp_ prefix for global tables") |
| `TGS_POS_Global_Products::lot_table()` | :31-35 | `wp_global_product_lots` | LIT |
| `TGS_POS_Global_Products::milk_under24_table()` | :37-41 | `{base}global_milk_under24m` | BP |
| `TGS_POS_Global_Products::category_table()` | :43-47 | `wp_global_product_cat` | LIT |
| `TGS_POS_Global_Products::policy_table()` | :49-53 | `wp_global_selling_policy` | LIT |
| `TGS_POS_Price_List::convert_table()` | functions/class-tgs-pos-price-list.php:44-48 | `{base}global_htsoft_stock_convert` | BP |
| `TGS_POS_Price_List::price_list_table()` | :50-54 | `{base}global_htsoft_price_list` | BP |
| `TGS_POS_Price_List::price_list_blog_table()` | :56-60 | `{base}global_htsoft_price_list_blog` | BP |
| `TGS_POS_Price_List::unit_base_table()` | :432-436 | `{base}global_htsoft_unit_base` | BP |
| `TGS_POS_Material_Policy::product_table()` | functions/class-tgs-pos-material-policy.php:40-44 | `{base}global_product_name` | BP |
| `TGS_POS_Material_Policy::category_table()` | :46-50 | `{base}global_product_cat` | BP |
| `TGS_POS_Stock_Max_Helper::global_product_table()` | includes/stock-max/class-tgs-pos-stock-max-helper.php:49-53 | `TGS_TABLE_GLOBAL_PRODUCT_NAME` else `wp_global_product_name` | CONST; `ensure_global_product_source()` (:19-47) even `require_once`s tsm's `includes/class-tgs-constants.php` + `functions/class-tgs-global-product-source.php` from `WP_PLUGIN_DIR . '/tgs_shop_management/'` |
| `TGS_POS_Stock_Max_Helper::table($suffix)` | :13-17 | `{base}global_stock_max_*` | BP |
| `TGS_POS_Return_Service::table_name($const, $fallback)` | functions/class-tgs-pos-return-service.php:47-50 | const or fallback | CONST |

Call counts (non-test): `::product_table()` 19 calls / 5 files; `::lot_table()` 2/1; `::category_table()` 2/2; `::policy_table()` 2/1; `::milk_under24_table()` 4/1; `::convert_table()` 5/1; `::price_list_table()` 4/1; `::price_list_blog_table()` 1/1; `::unit_base_table()` 3/1.

Constants seen: `TGS_TABLE_GLOBAL_PRODUCT_NAME` 12 refs, `TGS_TABLE_GLOBAL_PRODUCT_LOTS` 8 refs, `TGS_TABLE_LOCAL_LEDGER_ITEM` 5, `TGS_TABLE_LOCAL_LEDGER` 4, `TGS_TABLE_LOCAL_LEDGER_META` 2, `TGS_TABLE_LOCAL_VIETTEL_INVOICE` 2. **`TGS_TABLE_LOCAL_PRODUCT_NAME` / `_CAT` are never referenced by tgs_pos** (0 hits). `{prefix}local_product_name` is read directly in 3 places only (see 1.9).

### 1.2 `TGS_POS_Global_Products` (functions/class-tgs-pos-global-products.php, 1651 lines) — product / category / lot

| Function | Line | Reads | Blog scoping |
|---|---|---|---|
| `search_products()` **[main #1: search]** | 396-572; SQL at 538 `SELECT p.* FROM {product_table} p WHERE …` | product_name | none on product table; stock merged per blog via `normalize_rows_with_stock()` (349) and `get_stock_for_skus_local()` (173-348) which reads `{get_blog_prefix(blog)}local_ledger_item/local_ledger` (220-221, 277-278, 299-300) + `TGS_Global_Transfer::net()` (231, 311, guarded) |
| `summarize_children_by_parent_skus()` | 573-638; SQL 594 | product_name (children by `global_product_parent_sku`) | none |
| `get_product($id|sku)` | 639-669; SQL 652/657 | product_name | none |
| `get_products_by_skus()` | 676-719; SQL 695 | product_name | none |
| `get_products_by_ids()` | 720-754; SQL 739 | product_name by `global_product_name_id` | none |
| `get_children_by_parent_skus()` / `has_hsd_children()` | 755-797; SQL 774 | product_name | none |
| `find_by_special_barcode()` | 798-834 | product_name | none |
| `get_current_stock()` | 835-858 | ledger (per blog) | blog |
| `find_lot_by_barcode()` | 859-888; SQL 877 | `wp_global_product_lots` | filters `to_blog_id = blog` |
| `product_from_lot()` | 889-906 | product_name | — |
| `get_lots_for_product()` | 907-953; SQL 949 | product_lots | `l.to_blog_id = %d` (916) |
| `query_products()` **[main #2: paged list]** | 954-1038; SQL 1020/1023 | product_name | none |
| `category_product_maps()` **[category tree]** | 1039-1108; SQL 1053 | product_name `global_product_category_path` (category tree is *derived from product paths*, not from `global_product_cat`) | none |
| `pos_rows_from_products()` / `product_to_pos()` | 1109-1253 | in-memory; calls `TGS_Item_Variant::sends_tax()` (1211, **unguarded**) | — |
| `hydrate_under24()` / `find_under24_skus()` / `is_under24_sku()` | 1311-1457; SQL 1331/1407/1446 | `{base}global_milk_under24m` + product_name | none |
| `get_all_products_for_search()` **[main #3: full catalog for POS cache]** | 1458-1650; SQL 1522-1548 | `local_ledger_item` (per blog, 1497) → `INNER JOIN wp_global_product_name p` → `LEFT JOIN global_milk_under24m`; UNION `TGS_Global_Transfer::movements_sql($blog_id)` (1522, guarded); if no ledger table → full dump of product_name (1541-1548) | SKU set is per blog (derived from ledger); catalog rows are network |
| price inside #3 | 1564-1566 | `TGS_POS_Price_List::pricing_for_skus($skus, $blog_id)` | per blog list id |
| tax inside #3 | 1572-1581 | `global_product_tax` only; NULL ⇒ `tax_missing=1` (no 8 % default) | network |

Cache keys in this class:
- `tgs_pos_search_rows_v2_<md5(sig)>` (108) — signature includes `blog_id`; stored in `wp_cache` group `tgs_pos` **and** `set_site_transient()` (118/130, network-wide transient, TTL 60 s).
- `tgs_pos_all_products_v9_<blog_id>_<policy_key>` (1477) — only `wp_cache_get/set` group `tgs_pos`, TTL 60 s (1480, 1646). Comment history: v7 HTsoft flags, v8 variant/item_id, v9 `send_tax`.
- **No code in tgs_pos ever deletes/invalidates `tgs_pos_all_products_*` or `tgs_pos_search_rows_*`** (`rg` for `delete_transient|wp_cache_delete` with these prefixes: 0 hits). The string `v3` does not occur in tgs_pos at all — the known "admin-settings clears `v3` while readers use `v9`" mismatch lives in tsm's admin-settings, not here; whichever key it clears, it is a no-op against this plugin (keys are object-cache only, 60 s). Browser side: `assets/js/pos-product-simple-search.js:306-307` clears `localStorage` keys `tgs_pos_all_products_<blogId>` / `_meta` (unversioned).
- Related: `tgs_pos_topsell_v2_<md5>` (functions/ajax/class-tgs-pos-ajax-product.php:1220, transient, 200 rows).

### 1.3 `TGS_POS_Price_List` (functions/class-tgs-pos-price-list.php, 1026 lines) — price list, price-list→blog, units

| Function | Line | Reads | Notes |
|---|---|---|---|
| `current_id($blog_id)` → `resolve_list_id()` | 94-160 | 1) `TGS_HTSoft_Stock_Converter::get_price_list_id_for_blog()` if hub plugin present (119-122); 2) `global_htsoft_price_list_blog b JOIN global_htsoft_price_list l WHERE b.blog_id = %d` (136-145); 3) fallback `is_default = 1` list (150-154) | cached via `TGS_POS_Cache::remember('global.price','list_id:b'.$blog)` (104-109) |
| `current_name()` | 163-190; SQL 179 | price_list name | |
| `where_clause()` | 191-199 | appends `price_list_id = current_id()` | used by bctk-sales-service:889 |
| `configs_for_skus()` **[main #4: unit prices]** | 206-329 | `global_htsoft_stock_convert` filtered by `price_list_id` (via `price_map_for_list` 643-689 SQL 662; `fetch_configs_for_list` 690-744 SQL 716) | needs column `price_list_id` (`has_price_list_column()` 77-92) and `is_default_unit` (745-756) |
| `resolve_unit_prices()` | 330-386 | rule: main items never take branch price (PRICING_RULES_VERSION=2, 27-39) | |
| `legacy_configs_for_skus()` | 387-431 | convert table without list column | |
| `structure_for_skus()` | 443-479; SQL 456 | `global_htsoft_unit_base` | "global, không theo bảng giá" |
| `base_units_for_skus()` / `compute_base_units()` | 501-633; SQL 580, 604 | unit_base + product_name (`TGS_TABLE_GLOBAL_PRODUCT_NAME` ?: BP, 570-572) | |
| `company_default_id()` | 772-795 | price_list `is_company_default = 1` | cache `global.price:company_default` |
| `pricing_for_skus()` / `pricing_for_sku()` | 810-896 | composes the above | cache group `global.pricing` (846) keyed by list id + sku |
| `main_skus()` | 978-1008; SQL 987-989 | product_name `global_product_is_main` | |
| `flush_cache()` | 1019-1025 | request-local only | |

### 1.4 `TGS_POS_Material_Policy` (functions/class-tgs-pos-material-policy.php, 728 lines) — category root, HTsoft flags, retail whitelist

| Function | Line | Reads |
|---|---|---|
| `get_material_root_paths()` | 58-129 (SQL 67) | `{base}global_product_cat` (SHOW TABLES + rows) |
| `get_effective_material_settings()` | 182-262 | **per-blog options** `BLOCK_CATEGORY_OPTION`, `RETAIL_SKUS_OPTION` read up the hierarchy chain with `switch_to_blog()` (203, 228) |
| `get_setting_scope_chain()` / `load_hierarchy()` / `get_parent_blog_id()` | 298-400 | `get_site_option('tgs_multisite_hierarchy_data')` (327); fallback: `get_sites(number=2000)` and pick the longest parent *domain suffix* (361-398) |
| `has_htsoft_columns()`, `htsoft_select_sql()`, `adjustable_sql()`, `htsoft_flags_for_skus()` | 456-515 (SQL 460, 498) | product_name `global_product_htsoft_type`, `_bit1` |
| `validate_adjustment_skus()`, `validate_retail_order_products()` | 607-727 (SQL 619, 691) | product_name; hooked as filter `tgs_pos_validate_order_products` (36) |

### 1.5 Other readers of product / category / lots / tax (outside the three classes)

| File:line | Class::function | Table | Naming |
|---|---|---|---|
| functions/class-tgs-pos-order-handler.php:378-382 | `TGS_POS_Order_Handler` stock check (ids→sku) | product_name | BP |
| functions/class-tgs-pos-order-handler.php:1665-1675 | `create_export_ledger()` per-line lookup (`sku, unit, is_tracking, tax, is_kct`) | product_name | **LIT** |
| functions/class-tgs-pos-order-handler.php:1961 | `resolve_lot_ids()` | product_lots | **LIT** |
| functions/class-tgs-pos-order-handler.php:2122, 2146 | `approve_global_lots()` — **UPDATE** `global_product_lot_status = 0` | product_lots | **LIT** (write!) |
| functions/ajax/class-tgs-pos-ajax-order.php:4374-4400 | `get_catalog_tax_map()` | product_name (`global_product_tax`) | **LIT inside SQL string** (`FROM wp_global_product_name`, :4397) |
| functions/ajax/class-tgs-pos-ajax-order.php:2457 | policy rows for applied promotions | `global_selling_policy` | BP |
| functions/ajax/class-tgs-pos-ajax-order.php:5670-5671 | SCI mapping | `global_product_sci_mapping`, `global_sci` | BP |
| functions/ajax/class-tgs-pos-ajax-order.php:6099, 7527, 8069 | `get_list_order_matching_lot_code_order_ids()`, `get_list_order_lot_code_map()`, `get_order_receipt_data()` | product_lots | CONST→LIT |
| functions/ajax/class-tgs-pos-ajax-product.php:957, 1047 | `query_products_ordered_by_stock()`, `query_all_products()` (joins per-blog ledger) | product_name | **LIT** |
| functions/ajax/class-tgs-pos-ajax-product.php:936, 1077 | under-24m filter | `global_milk_under24m` | BP |
| functions/ajax/class-tgs-pos-ajax-product.php:266-273 | `get_categories()` AJAX | via `category_product_maps()` | — |
| functions/ajax/class-tgs-pos-ajax-product.php:1437 | `get_all_products()` AJAX (`wp_ajax_tgs_pos_get_all_products`) | via main #3 | — |
| functions/ajax/class-tgs-pos-ajax-dup-sale-guard.php:72 | name fill | product_name | BP |
| functions/ajax/class-tgs-pos-ajax-htsoft.php:436 | `load_candidate_products()` | product_name | helper (LIT) |
| functions/ajax/class-tgs-pos-ajax-policy-stats.php:62-63, 340-341, 724 | policy + product | `global_selling_policy`, product_name | helper/LIT |
| functions/ajax/class-tgs-pos-ajax-policy-stats.php:754-761 | product names | `{get_blog_prefix}local_product_name` | PFX |
| functions/ajax/class-tgs-pos-ajax-adjustment-export.php:273, 310 | lots + product | product_lots, product_name | BP |
| functions/ajax/class-tgs-pos-ajax-adjustment-export.php:604-605, 782, 915-916 and functions/ajax/class-tgs-pos-ajax-po-request.php:366-367, 547, 685-686, 790-791, 889-890 | PO / adjustment header+items (**read+write**) | `global_po_adjustment`, `_item` | BP |
| functions/class-tgs-pos-return-service.php:274, 349, 386, 1146 | return lines: product (`pn.global_product_name AS local_product_name`), lots | product_name, product_lots | CONST→BP |
| functions/class-tgs-pos-bctk-sales-service.php:853, 865, 885 | names/groups/base unit for BCTK report | product_name, stock_convert | BP |
| functions/class-tgs-pos-stock-report-service.php:277-278, 361, 373, 415, 455 | stock report | sci mapping, product_name, product_lots, `global_sku_stock_config` | BP |
| functions/class-tgs-pos-category-sales-service.php:13-22 | `categories()` | `global_product_cat` (`is_deleted=0 AND status=1`) | BP |
| include/class-tgs-pos-expiring-products.php:96, 374, 477-478 | expiring products | product_name (helper), `global_sku_stock_config`, sci | helper/BP |
| includes/class-tgs-pos-realtime-inventory-ajax.php:110-111 | tax lookup | product_name | **LIT inside SQL string** |
| includes/class-tgs-pos-realtime-inventory.php:40-42, 151-153 | inventory from ledger | `{get_blog_prefix}local_ledger(_item)` | PFX (header comment about `wp_global_daily_rollup` is stale — no such query) |
| includes/class-tgs-pos-order-mapper.php:367-377 | `catalog()` — SKU→`global_product_name_id,is_tracking,is_kct` | product_name | CONST→LIT |
| includes/class-tgs-pos-recon-adjustment.php:212 | names | `{prefix}local_product_name` | PFX |
| includes/class-tgs-pos-recon-gate.php:246 | recon snapshot | `global_htsoft_recon_snapshot` | BP |
| includes/stock-max/class-tgs-pos-stock-max-repository.php:16-17, -new-repository.php:17, -sell-speed.php:43 | stock-max | `global_sku_stock_config`, product_name, `global_sku_sell_speed_config` | BP |
| features/manual-promotion-fallback/class-manual-promotion-fallback.php:154 | manual gift | product_name | BP |
| functions/class-tgs-pos-index-helper.php:28-55 | `ensure_search_indexes()` — **CREATE INDEX** on product table | product_name | **LIT** |
| functions/class-tgs-pos-gift-tax-guard.php:43-47, functions/class-tgs-pos-promo-split-service.php:214, functions/ajax/class-tgs-pos-ajax-sale-bill-zalo.php:215, functions/ajax/class-tgs-pos-ajax-order.php:4509, functions/ajax/class-tgs-pos-ajax-htsoft.php:118 | "send to tax?" / "internal?" per SKU | via `TGS_Item_Variant` (tsm, **unguarded**) | — |

Tax reads (`global_product_tax`) by file: order-handler 4, global-products 4, ajax-order 3, realtime-inventory-ajax 2, ajax-htsoft 2, manual-promotion-fallback 2. Tax is never read from a per-blog table.

### 1.6 Other network-wide (`base_prefix`) tables tgs_pos reads/writes that are *not* catalog

`global_shop_qr` (includes/class-tgs-pos-qr-config.php:89, created by dbDelta :113), `global_cash_transfer` (functions/class-tgs-pos-cash-transfer-service.php:39), `global_bank`, `global_expense_reason`, `global_money_voucher`, `global_money_allocation`, `global_money_voucher_log` (functions/class-tgs-pos-money-transfer-service.php:36-60; **created by tgs_pos** via dbDelta :369-373), `global_vat_shops` (functions/class-tgs-pos-cron-api.php:168), `global_htsoft_recon_snapshot`, `htsoft_nganhang`, `htsoft_hinhthuctt`, `htsoft_nhanvien`, `htsoft_chinhanh` (functions/class-tgs-pos-htsoft-data.php:144,173,493,507; includes/cache/readers/class-tgs-pos-htsoft-reader.php:32,61,89; templates/front/partials/pos-payment-history-modal.php:197), `global_training_content` (templates/front/pos-training.php:16, templates/pos-user/training-page.php:7 — LIT), `tgs_pos_site_permissions` (includes/class-tgs-pos-site-permission.php:27), `tgs_pos_recon_clearance` (includes/class-tgs-pos-recon-gate.php:79), `tgs_pos_ketoan_inbox` (includes/class-tgs-pos-ketoan-events.php:228).

### 1.7 Per-blog tables used by tgs_pos

`local_ledger`, `local_ledger_item`, `local_ledger_meta`, `local_ledger_person`, `local_product_name` (3 reads), `local_cash_fund_entry` (created by tgs_pos, functions/class-tgs-pos-cash-fund-service.php:122/146), `tgs_pos_mirror` (created by tgs_pos, includes/class-tgs-pos-ledger-mirror.php:379-384), `tmd_pos*` (legacy, uninstall only). `get_blog_prefix(` used 22× (non-test) for cross-blog reads.

### 1.8 Cache layer

`includes/cache/class-tgs-pos-cache.php` (`TGS_POS_Cache::remember/invalidate/column_exists/table_exists`) adapts to the external `tgs_cache` plugin (`tgs_cache_remember`, `tgs_cache_remember_many` guarded by `function_exists`). Groups used: `global.price` (price-list 105,170,784), `global.pricing` (523,846), `global.site`, `global.employee`, `global.reference`, `global.recon`. Invalidation fires `do_action('tgs_cache_invalidate'|'tgs_cache_table_changed')` (:90,97) — all group names say **global**; per-blog catalog would need per-blog keys/groups.

### 1.9 `local_product_name` (per-blog) usage — only 3 readers, 0 writers

- functions/ajax/class-tgs-pos-ajax-policy-stats.php:754-775 (names by SKU, `get_blog_prefix`)
- includes/class-tgs-pos-recon-adjustment.php:212-222
- functions/class-tgs-pos-bctk-sales-service.php:821 (table map entry `local_product`)

---

## 2. Customer read/write paths

- **Per-blog `{prefix}local_ledger_person` is the only customer store tgs_pos writes.** 621 token hits in 24 non-test files; heaviest: functions/ajax/class-tgs-pos-ajax-order.php (177), functions/ajax/class-tgs-pos-ajax-customer.php (65), functions/class-tgs-pos-order-handler.php (57), functions/class-tgs-pos-customer-resolve.php (51).
- Writers (INSERT/UPDATE): functions/class-tgs-pos-customer-resolve.php:66, 97, 152, 239 (phone resolve/create, REST `tgs_pos_customer_resolve/_create`); functions/class-tgs-pos-order-handler.php:1176 (update), 1245, 1280 (insert); functions/ajax/class-tgs-pos-ajax-customer.php:306 (insert, `tgs_pos_save_customer`); functions/ajax/class-tgs-pos-ajax-order.php:4089 (insert); includes/class-tgs-pos-ledger-mirror.php:318 (guest insert), 332 (update), 336 (insert) — mirror from accounting.
- Schema self-healing on person table: functions/ajax/class-tgs-pos-ajax-customer.php:32, 44 and functions/ajax/class-tgs-pos-ajax-order.php:91 (`ALTER TABLE … ADD COLUMN local_ledger_person_tax_code …`), plus includes/class-tgs-pos-schema-guard.php:52-57 (`tax_code`, `baby_birthdate`).
- **Global customer tables: tgs_pos never names `wp_global_customer_directory` / `_purchase` / `global_supplier` in SQL** (0 code hits; only comments at functions/ajax/class-tgs-pos-ajax-global-customer.php:25-27 and functions/ajax/class-tgs-pos-ajax-po-request.php:32). Network-wide customer *reads* go through tsm's `TGS_Global_Customer_History::search_customers / get_shop_orders / get_order_detail / shop_name / table_exists / directory_table` — functions/ajax/class-tgs-pos-ajax-global-customer.php:71-78, 150-154, 355, 380-409 (guarded at 71/150; **unguarded at 355/380/385/409** but those handlers are only reachable after the guarded `init`) and functions/ajax/class-tgs-pos-ajax-po-request.php:45-47 (guarded). The front-end "Bán tiếp" button re-uses `tgs_pos_save_customer` to copy a network customer into the blog's `local_ledger_person` (comment :30-33).
- Loyalty points per customer: `TGS_Loyalty_DB::get_balance($user_wp_id)` — all guarded (ajax-customer:168-169, 388-389, 442-443; ajax-order:1158-1161, 3753-3754, 9961-9962, 10015-10016).
- New (NT-BH-035): `POST /wp-json/tgs-pos/v1/customers` (includes/class-tgs-pos-customer-gateway.php:38-41) creates the customer **in the accounting server** via `TGS_Acc_Api_Client::upsert_partner` (93-103, guarded) and mirrors into `local_ledger_person` (9 hits).

Conclusion: customers are already per-blog in tgs_pos; a per-blog catalog does not touch the customer path except `local_ledger_person.user_wp_id` (WP user ids are network-wide).

---

## 3. Sales ledger

Tables written for a sale / receipt / return (all **`$wpdb->prefix`**, i.e. per blog):

| Table | Writers (file:line of `$wpdb->insert`) |
|---|---|
| `local_ledger_meta` | order-handler 1374, 1451, 1514, 2063; ajax-order 2260, 3230, 6654, 6955, 8841; ajax-receipt-method 486, 721, 766; return-service 886, 1051; return-payment 263; promo-split-service 323; exchange-return-service 200; recon-adjustment 50; ledger-mirror 352 |
| `local_ledger` (types: sale-order 10, sale 2, receipt 7, customer-return 11, payment, transfer-import 13 …; constants `TGS_LEDGER_TYPE_*` guarded with numeric fallbacks, e.g. ajax-order 6100-6102, return-service 52-55) | order-handler 1409, 1459, 1523, 1558; ajax-order 2197, 6668, 6977; ajax-receipt-method 788; return-service 923, 1087; return-payment 268; promo-split-service 344, 379; recon-adjustment 70; ledger-mirror 238 |
| `local_ledger_item` | order-handler 1867; return-service 1018; recon-adjustment 127; ledger-mirror 261; ajax-fake-stock 352 (raw INSERT) |
| `local_ledger_person` | see §2 |
| `tgs_pos_mirror` (pg_id, role, ledger_id, version) | ledger-mirror 175-384 |
| `local_cash_fund_entry` | cash-fund-service |

Per-blog confirmed: every ledger table name is built from `$wpdb->prefix` (e.g. order-handler 2120, ledger-mirror 198-199, 311, 344; return-service 141, 273, 654-655 via `TGS_TABLE_LOCAL_*` constants with `$wpdb->prefix` fallback; fake-stock 68-77). Note tests/setup-localwp.php:50 and includes/class-tgs-pos-sale-code.php:2000 warn that tsm's `TGS_TABLE_LOCAL_LEDGER*` constants are **frozen at load time to the request's blog**, so code using them after `switch_to_blog()` points at the wrong blog — tgs_pos mostly avoids them by using `$wpdb->prefix`.

Columns on `local_ledger_item` that reference the catalog (written at order-handler 1867-1872, return-service 980-985, order-mapper 235-236, recon-adjustment 127):

| Column | Written as | Count (non-test) |
|---|---|---|
| `local_product_name_id` | `= $product_id` (the id the POS UI sent = **`global_product_name_id`**; order-mapper 366: "local_product_name_id = global_product_name_id như POS cũ") | 37 refs / 14 files |
| `global_product_name_id` | `$product_obj->global_product_name_id` | 86 refs / 20 files |
| `local_product_sku` | SKU string — the key actually used for joins back to catalog, stock, transfers, mirror | 105 refs / 21 files |
| `list_product_lots` | JSON array of `global_product_lot_id` | 24 refs / 5 files |
| `local_ledger_item_unit_name/_ratio/_quantity`, `_tax_percent`, `_is_kct`, `_tax_amount` | snapshot of unit/price/tax at sale time | tax 43 refs / 11 files; is_kct 9 / 4 |

So the historic id pairing is `local_product_name_id == global_product_name_id`. A per-blog catalog migration that **preserves `global_product_name_id` as the per-blog id** keeps both columns consistent; all stock/transfer/mirror joins are by `local_product_sku`, lots by `global_product_lot_id`.

---

## 4. Blog context

- `get_current_blog_id()` — 283 calls (non-test); top: ajax-order 28, ajax-product 20, global-products 19, sale-code 16, stock-max-new-repo 13.
- `switch_to_blog()` — **29 occurrences, 14 non-test code sites** in 12 files:
  1. functions/class-tgs-pos-material-policy.php:203, 228 (walk hierarchy for options)
  2. functions/ajax/class-tgs-pos-ajax-exchange-return.php:28, functions/ajax/class-tgs-pos-ajax-return.php:42, functions/ajax/class-tgs-pos-ajax-policy-stats.php:30 — **switch to `$_REQUEST['blog_id']` if the blog exists** (cross-blog AJAX by request parameter)
  3. functions/ajax/class-tgs-pos-ajax-bctk-sales.php:45, 83 (`$_POST['blog_id']`, permission-checked)
  4. functions/ajax/class-tgs-pos-ajax-po-request.php:137 (read `tgs_shop_address` of each shop)
  5. includes/class-tgs-pos-ketoan-events.php:142, 170 (webhook: `blog_for_branch(code)` → switch)
  6. includes/class-tgs-pos-ledger-mirror.php:145 (`doc.blog_id` → switch, after `get_site()` + `is_react()` checks :138-143)
  7. includes/class-tgs-pos-loyalty-push.php:237 (per-shop loyalty program)
  8. functions/ajax/class-tgs-pos-ajax-order.php:8048 (comment only), includes/class-tgs-pos-accountant-gate.php:75 (comment)
  (+ tools/*.php 5, tests 8.)
- `BLOG_ID_CURRENT_SITE`: 0 hits. `is_main_site()`: includes/class-tgs-pos-qr-config.php:437 (network overview page only for super-admin on main site). `blog_id === 1`: includes/class-tgs-pos-activity-stats.php:110 (`if (!is_multisite() || $blog_id === 1)` — treats blog 1 as "not a shop"). No other blog-1 assumption.
- Branch / shop code: `TGS_POS_React_Shell::branch_code($blog_id)` (includes/class-tgs-pos-react-shell.php:340-360): 1) per-blog option **`tgs_pos_branch_code`** (343); 2) `TGS_Acc_Source::shop_code($blog)` from the accounting bridge (347-348, guarded); 3) **`wp_blogs.tgs_site_code`** column (356). The same `tgs_site_code` column (a custom column on `wp_blogs`, checked with `SHOW COLUMNS`) is read in 29 places (`$wpdb->blogs`): sale-code (prefix of sale codes, :67-78, 421), cash-transfer-service:43-51, htsoft-data:24-26, qr-config:342,376,888-907, recon-gate:543-549, activity-logger:200-201, internal-transfer-service:636-639, stock-max-helper:182-206, shop-theme-report:183-192, cron-api:172-177, admin-views/qr-config-shop.php:33, includes/cache/readers/class-tgs-pos-site-reader.php.
- `X-Branch` header: only in the React client (react/src/api/client.ts:159) and openapi; PHP never reads `HTTP_X_BRANCH` (0 hits). The accounting module reads `branchCode` from the order body instead (D-MP-8).
- Hierarchy option `tgs_multisite_hierarchy_data`: functions/class-tgs-pos-material-policy.php:327 (`get_site_option`), functions/class-tgs-pos-internal-transfer-service.php:666, includes/stock-max/class-tgs-pos-stock-max-helper.php:253 (defines `TGS_HIERARCHY_OPTION_KEY` if absent), plus `TGS_Hierarchy_Data::get_sites_info/get_hierarchy/get_all_descendants` (guarded; stock-max-helper 265-289, ajax-po-request 98-99).
- Network options/transients used (would be shared across a fresh multisite): `tgs_pos_engine` (per-site value, edited from network admin, react-shell:27,45), loyalty-push `OPENING_OPTION` (54-106), cron-api key (81, 408), qr-config DB version (98,154), recon-gate DB version/config (93-140), manual-promotion network option (51, 92), internal-transfer (667), money-transfer seed/lock (547-663), gift-tax-guard mode (28), shelf-layout index (95-132), tax-lookup cache (176-268), global-products search rows (118-130), cash-transfer catalog (81-88), activity-stats (245, 330).

---

## 5. Dependencies on other plugins

### 5.1 Guards present
`class_exists` guards (distinct external classes): `TTCK_API` 21, `TGS_Global_Transfer` 13, `TGS_Loyalty_DB` 8, `TGS_Viettel_Invoice_Flow_Service` 7, `TGS_POA_Helper` 5, `TGS_Hierarchy_Data` 5, `TGS_Audit_Log` 5, `TGS_Global_Product_Source` 4, `TGS_Acc_Config` 4, `TGS_Acc_Api_Client` 4, `TGS_WP_User_Helper` 3, `TGS_Global_Customer_History` 3, `TGS_Book_Close` 3, `TGS_Acc_Source` 3, `TGS_Acc_Events` 3, `TTCK_VietinBank_API` 2, `TGS_Staff_Data` 2, `TGS_Shop_Ticket_Helper` 2, `TGS_DM_Site` 2, `TGS_Viettel_Invoice_Plugin` 1, `TGS_Shop_Database` 1, `TGS_Shop_Constants` 1, `TGS_Selling_Policy_Engine` 1, `TGS_Permission` 1, `TGS_Loyalty_React_API` 1, `TGS_HTSoft_Stock_Converter` 1, `TGS_BCTK_Sites` 1, `TGS_Acc_Ledger_Mirror` 1, `TGS_API_Return` 1, `TTCKPayment` 1.
`function_exists` guards: `tgs_shop_generate_ticket_code` 5, `tgs_shop_generate_sale_invoice_code` 2, `tgs_selling_policy_*` 7, `tgs_loyalty_*` 7, `tgs_cache_remember(_many)` 2, `tgs_table_exists`, `tgs_column_exists`, `tgs_pos_cash_fund_enabled` 5 etc.
`defined()` guards: `TGS_LEDGER_TYPE_*`/`TGS_LEDGER_SOURCE_POS`/`TGS_LEDGER_STATUS_*`/`TGS_PERSON_TYPE_*`/`TGS_APPROVER_STATUS_*` (≈90 sites, always with numeric fallback), `TGS_TABLE_GLOBAL_PRODUCT_NAME` 7, `TGS_TABLE_GLOBAL_PRODUCT_LOTS` 3, `TGS_TABLE_LOCAL_*` 4, `TGS_SHOP_PLUGIN_DIR`, `TGS_HIERARCHY_OPTION_KEY` 2, `TGS_KETOAN_WEBHOOK_SECRET`, `TGS_VIETTEL_INVOICE_VERSION`.

### 5.2 Unguarded uses — HARD requirements (fatal `Class not found` on the path)

| External class (plugin) | Unguarded call sites | Path / severity |
|---|---|---|
| **`TGS_Item_Variant` (tsm)** — 0 `class_exists` guards, not defined in tgs_pos | functions/class-tgs-pos-global-products.php:1211, 1568, 1609 (every product list / search row); functions/class-tgs-pos-order-handler.php:65, 72 (every checkout); functions/class-tgs-pos-gift-tax-guard.php:43, 47; functions/class-tgs-pos-promo-split-service.php:214; functions/class-tgs-pos-return-service.php:492; functions/ajax/class-tgs-pos-ajax-sale-bill-zalo.php:215; functions/ajax/class-tgs-pos-ajax-order.php:4509; functions/ajax/class-tgs-pos-ajax-htsoft.php:118 | **Fatal on catalog load and checkout without tsm.** |
| **`TGS_Global_Transfer` (tsm)** — 34 calls, 13 guards | unguarded: functions/class-tgs-pos-bctk-sales-service.php:162, 263-264, 409-410; functions/class-tgs-pos-stock-report-service.php:60, 200; functions/ajax/class-tgs-pos-ajax-product.php:1155 (inside `class_exists` at 1151 — ok); functions/class-tgs-pos-internal-transfer-service.php:120-584 (guarded once at :30 `ready()`); includes/class-tgs-pos-recon-gate.php:366; includes/class-tgs-pos-realtime-inventory.php:221 | Fatal on stock report / BCTK report / recon gate / realtime inventory. Catalog search & #3 are guarded (231, 311, 1522). |
| `TTCK_API` (tgs-thanh-toan / QR plugin) — 59 calls, 21 guards | unguarded in functions/ajax/class-tgs-pos-ajax-order.php (454, 563, 646, 3356-3428, 6395-6427, 6580-6705, 6891-7015, 9017-9283), includes/class-tgs-pos-qr-gateway.php (79-356), functions/ajax/class-tgs-pos-ajax-receipt-method.php:157, functions/ajax/class-tgs-pos-vietinbank-check.php:57, templates/front/pos-layout-tailwind.php:265 | Fatal on QR / bank-transfer checkout paths; cash-only may survive. |
| `TGS_Viettel_Invoice_Flow_Service` (tgs-viettel-invoice) | all 18 call sites guarded; main file even `require_once`s `WP_PLUGIN_DIR.'/tgs-viettel-invoice/tgs-viettel-invoice.php'` if the class is missing (bizgpt-pos.php:199-202) | Optional (soft-loads). |
| `TGS_Acc_Config` / `TGS_Acc_Api_Client` / `TGS_Acc_Source` / `TGS_Acc_Events` (open-ketoan-bridge) | includes/class-tgs-pos-promo-migrate.php:180-188 (guarded at 119); cash-transfer-service:80-83, 288 (guarded at 67); customer-gateway:96-159 (guarded at 93); loyalty-push:94, 181-189 (guarded 74, 178); react-shell 347-373, 404 (guarded) | Optional. |
| `TGS_Global_Customer_History` (tsm) | ajax-global-customer 355, 380, 385, 409 unguarded but only after guarded init | Optional in practice. |
| `TGS_Loyalty_DB`, `TGS_Loyalty_React_API`, `TGS_Book_Close`, `TGS_Hierarchy_Data`, `TGS_Shop_Ticket_Helper`, `TGS_Shop_Constants`, `TGS_Global_Product_Source`, `TGS_Selling_Policy_Engine`, `TGS_Permission` (tsm), `TGS_BCTK_Sites`, `TGS_Acc_Ledger_Mirror` | all guarded | Optional. |
| `TGS_BCTK_Report`, `TGS_Loyalty_Engine`, `TGS_Viettel_Invoice_Return_Adjustment`, `TGS_Cache_Registry`, `TGS_Shop_Database` | comments / tests only | — |
| `TGS_Staff_Data` (functions/class-tgs-pos-htsoft-data.php:33) | `method_exists` only | Fatal if class absent and that branch runs (HTsoft sale code). |

tsm **constants**: tgs_pos never requires them (all `defined()` with fallbacks) — but the fallbacks hard-code `wp_global_*` (order-mapper 372, stock-max-helper 52, ajax-order 6099/7527/8069) or `TGS_LEDGER_TYPE_*` numbers.
tsm **tables**: tgs_pos *assumes* `local_ledger*` exist (schema guard explicitly "bảng chưa tồn tại thì bỏ qua, không tự tạo" — includes/class-tgs-pos-schema-guard.php:25, 104-107) and `wp_global_product_name` exists (main #3 falls back to full dump when ledger is missing, 1541-1548; returns `[]` when product table missing, 1463-1465).

### 5.3 Own `TGS_POS_Permission` vs tsm `TGS_Permission`
tgs_pos ships `includes/class-tgs-pos-permission.php` (`TGS_POS_Permission`, loaded bizgpt-pos.php:193-197) and `includes/class-tgs-pos-site-permission.php` (`TGS_POS_Site_Permission`, network table). tsm's `TGS_Permission` is used once, guarded (stock-max-ajax:52-53).

---

## 6. Activation / table creation / new-site hooks

| Hook | Where | What |
|---|---|---|
| `register_activation_hook` | bizgpt-pos.php:113 → `tmdpos_run_installers()` (:87-110) | creates POS *pages* (`Tmdpos_Init::tmdpos_add_pos_screen`, include/class-tmdpos-init.php:966; versioned by option `tgs_pos_pages_v5` :937) and **network table** `{base}tgs_pos_site_permissions` (`TGS_POS_Site_Permission::create_table`, includes/class-tgs-pos-site-permission.php:56-68, dbDelta). Activation is per blog (not network-activated logic). |
| `admin_init` | include/class-tmdpos-init.php:40 (session), 47 (`add_pos_user_roles` → `add_role`, :728-730), 61 (`tmdpos_add_pos_screen` — pages re-created on any admin load), 77 (redirect); bizgpt-pos.php:290 (`TGS_POS_Index_Helper::ensure_ledger_item_columns` — ALTER `local_ledger_item ADD local_ledger_item_is_kct`, functions/class-tgs-pos-index-helper.php:107; also dashboard indexes 141-167); includes/class-tgs-pos-qr-config.php:64 (`maybe_install` → dbDelta `{base}global_shop_qr` :113, versioned by `get_site_option`); includes/class-tgs-pos-recon-gate.php:64 (dbDelta `{base}tgs_pos_recon_clearance` :108); includes/class-tgs-pos-schema-guard.php:65; functions/class-tgs-pos-data-migration.php:89; includes/class-tgs-pos-write-fence.php:43 | |
| `init` (every request, incl. front POS) | includes/class-tgs-pos-schema-guard.php:64 — `maybe_run` (per-blog option `tgs_pos_schema_guard_ver`): `ALTER TABLE {prefix}local_ledger_person ADD COLUMN tax_code / baby_birthdate` (:52-57, 116) | |
| `template_redirect` (front POS) | bizgpt-pos.php:289 (ledger columns), functions/class-tgs-pos-data-migration.php:88 (`TGS_POS_Data_Migration`, 5 idempotent per-blog data-fix steps :98-102, re-scan daily :57) | |
| `search_products()` runtime | functions/class-tgs-pos-index-helper.php:19-55 — `CREATE INDEX idx_sku_barcode_search / idx_name_search / FULLTEXT` on literal `wp_global_product_name` | DDL on a network table from a read path. |
| lazy `CREATE TABLE IF NOT EXISTS` | includes/class-tgs-pos-ledger-mirror.php:379-384 (`{prefix}tgs_pos_mirror`), includes/class-tgs-pos-ketoan-events.php:228-237 (`{base}tgs_pos_ketoan_inbox`), functions/class-tgs-pos-cash-fund-service.php:122-146 (`{prefix}local_cash_fund_entry`), functions/class-tgs-pos-money-transfer-service.php:369-373 (5 `{base}global_*` money tables) | |
| `wpmu_new_blog` / `wp_initialize_site` / `wp_insert_site` | **0 hooks in tgs_pos** (only a comment in includes/cache/readers/class-tgs-pos-site-reader.php:10 pointing at tgs_cache) | A new blog gets nothing from tgs_pos until an admin visits wp-admin or POS. |
| `uninstall.php` | drops `{prefix}tmd_pos`, `tmd_pos_option`, `tmd_pos_order` (legacy) | |

tgs_pos **does not create** `local_ledger*`, `local_product_name/cat`, or any `global_product*`/`global_htsoft*` table. It depends on tsm (`TGS_Shop_Database::activate/maybe_auto_upgrade`, schema-guard header :8-13) for those. It *does* create the network tables listed above.

---

## 7. REST / AJAX surface

### 7.1 REST — namespace `tgs-pos/v1` (7 classes)

| Route | Method | File:line | Consumer | Notes |
|---|---|---|---|---|
| `/ledger-mirror` | POST | includes/class-tgs-pos-ledger-mirror.php:60-63 (`verify` HMAC, `handle`, `apply` 122) | accounting worker (`pos_outbox` → `ledger.mirror`) | body carries `blog_id`; 404 if no site (138), **409 if `tgs_pos_engine != react`** (141), 422 on shape errors (130, 135, 216, 250, 326); writes per-blog ledger inside a transaction; detaches `TGS_Acc_Events::on_query` bridge filter (410-424) |
| `/ketoan-events` | POST | includes/class-tgs-pos-ketoan-events.php:44-47 | accounting webhook (D17) | resolves blog by **branch code** (`blog_for_branch`, 180-189: scans *all* sites, `is_react` + `branch_code` match), then `TGS_POS_Order_Mapper::to_mirror` (144) → `Ledger_Mirror::apply` (158) |
| `/fallback-orders` | POST / GET | includes/class-tgs-pos-fallback.php:38-40 (`receive` 45, `pending` 68) | POS React when accounting is down (D4/D20) | `blog_id = get_current_blog_id()` (53); `to_mirror` → `apply` |
| `/customers` | POST | includes/class-tgs-pos-customer-gateway.php:38-41 | POS React (NT-BH-035) | → accounting `upsert_partner`, mirror to `local_ledger_person` |
| `/qr`, `/qr/{id}`, `/qr/{id}/confirm`, `/qr/{id}/regenerate` | POST/GET | includes/class-tgs-pos-qr-gateway.php:50-56 | POS React | wraps `TTCK_API` (unguarded) |
| `/einvoice/sale/{orderId}` | GET | includes/class-tgs-pos-einvoice-gateway.php:32-35 | POS React | PG order → mirrored ledger ids for Viettel plugin |
| `/cron/{job}` | POST/GET | functions/class-tgs-pos-cron-api.php:72-75 (`check_key` site option) | external cron | reads `wp_blogs.tgs_site_code` list (168-177) |

### 7.2 Order-mapper (the N3 "unknown SKU" point)
`TGS_POS_Order_Mapper::to_mirror()` (includes/class-tgs-pos-order-mapper.php:25-…): collects SKUs of `lines` + `zBill.lines` (46), `catalog()` (367-377) selects `global_product_name_id, sku, is_tracking, is_kct` from `TGS_TABLE_GLOBAL_PRODUCT_NAME` ?: `'wp_global_product_name'`; any SKU missing → **`WP_Error('tgs_map_unknown_sku', …, ['status'=>422, 'skus'=>[…]])` (48-54)** — "mã lạ không tự tạo mặt hàng". Both `/ketoan-events` and `/fallback-orders` surface this 422. Line rows get `local_product_name_id = global_product_name_id = $cat->global_product_name_id` (235-236). This is the single place to hook "unknown SKU → pull catalog from accounting into the blog's table, then retry" (N3); it currently has no retry/pull and reads the **network** table, so per-blog it must switch to `{prefix}` and respect `switch_to_blog` done by ketoan-events:142.

### 7.3 AJAX
177 `add_action('wp_ajax_…')` registrations, 161 distinct actions (legacy PHP POS + React re-use: `tgs_pos_get_all_products` ajax-product:25, `tgs_pos_get_categories` :23, `tgs_pos_get_realtime_inventory` / `get_sku_stock` / `get_stock_for_skus` / `get_snapshot_info` realtime-inventory-ajax:17-20, tax lookup, Zalo bill, Viettel). React boot (`includes/class-tgs-pos-react-shell.php:233-262`) passes `apiBase` (`TGS_POS_API_BASE` ?: `/api/v1`), `branchCode`, `blogId`, `ajaxUrl`+`posNonce`/`tmdNonce`, `einvoice` flag. Catalog for React comes from the accounting `GET /pos/catalog/snapshot` (react/openapi/pos.yaml:155; react/src/mocks/handlers/group-a/catalog.ts:18) — **not** from any tgs_pos endpoint.

---

## 8. Hard-coded `wp_` prefix in SQL

`\bwp_global_` tokens (PHP, non-test): **54 tokens in 23 files; 27 are code lines (rest are comments)**. Code lines:

| File:line | Token | Kind |
|---|---|---|
| functions/class-tgs-pos-global-products.php:28, 34, 46, 52 | product_name, product_lots, product_cat, selling_policy | helper return values |
| functions/class-tgs-pos-order-handler.php:1665, 1961, 2122 | product_name, product_lots ×2 | direct |
| functions/ajax/class-tgs-pos-ajax-product.php:957, 1047 | product_name | direct |
| functions/ajax/class-tgs-pos-ajax-order.php:4397 | `FROM wp_global_product_name` | **inside SQL text** |
| functions/ajax/class-tgs-pos-ajax-order.php:6099, 7527, 8069 | product_lots | const fallback |
| functions/ajax/class-tgs-pos-ajax-policy-stats.php:63, 341 | selling_policy | fallback |
| includes/class-tgs-pos-realtime-inventory-ajax.php:111 | `FROM wp_global_product_name` | **inside SQL text** |
| includes/class-tgs-pos-order-mapper.php:372 | product_name | const fallback |
| includes/stock-max/class-tgs-pos-stock-max-helper.php:52 | product_name | const fallback |
| functions/class-tgs-pos-index-helper.php:28 | product_name | DDL target |
| includes/class-tgs-pos-promo-migrate.php:33 | `const TABLE = 'wp_global_selling_policy'` | |
| templates/front/pos-training.php:16, templates/pos-user/training-page.php:7 | `wp_global_training_content` | inside SQL |
| (tests/test-fallback-mapper.php:28, 142; tests/setup-localwp.php:70; react/scripts/doi-chieu-khuyen-mai/run-php.php:100, 111) | | tests |

Other literal `wp_`: includes/class-tgs-pos-sync-integration.php:170 (`'wp_local_ledger'` as an event-log label, deprecated class), react/scripts/doi-chieu-diem/run-php.php:42 (`wp_2_` fake prefix). No literal `wp_blogs` in SQL (all use `$wpdb->blogs` / `$wpdb->base_prefix . 'blogs'`, 29 refs). JS: assets/js/pos-global-customer.js, pos-htsoft-import.js mention `wp_global_` in comments/labels only.

`$wpdb->base_prefix . 'global_…'` (network, prefix-aware): **63 lines in 27 files** (full list in §1.5/§1.6).

---

## 9. Docs

`docs/ke-hoach-react-api/`: 00-README.md, 01-hien-trang.md, 02-khao-sat-man-ban-hang.md, 03-khao-sat-cac-man-khac.md, 04-kien-truc-dich.md, 05-mo-hinh-du-lieu-pg.md, 06-hop-dong-api.md, 07-frontend-react.md, 08-tich-hop-wordpress-va-cache.md, 09-migration-va-lo-trinh.md, 10-cau-hoi-mo.md, 11-kiem-thu-doi-chieu.md, 12-tan-dung-tgs-pos-react.md, 13-fake-api.md, 14-phu-luc-cho-nguon-nhom-a.md, 15-doi-chieu-du-lieu-ke-toan.md, 16-che-do-du-phong.md, 17-anh-xa-don-ban-chung-tu-ke-toan.md, 18-viec-can-ben-ke-toan-lam.md, 19-diem-thanh-vien-ke-toan.md, 20-hop-dong-ban-sao-local-ledger.md.

Statements of D13 (accounting = source of truth, WP catalog read-only) that need the per-blog footnote:
- docs/ke-hoach-react-api/00-README.md:17 (principle 3), :47 (D10), :50 (**D13 row, chốt 30/10**), :54 (D17), :82 ("Hệ quả của D13"), :139, :145
- docs/ke-hoach-react-api/10-cau-hoi-mo.md:3, :9 (D13 heading "ĐÃ CHỐT 30/10: nhánh K"), :11, :21
- docs/ke-hoach-react-api/16-che-do-du-phong.md:3 (decision line), :9 ("Danh mục ở WP chỉ đọc"), :19, :28 (catalog feed → "bảng sản phẩm / bảng giá / lô của WP" — currently the *network* tables), :29, :113 (owner `tgs_shop_management`)
- docs/ke-hoach-react-api/08-tich-hop-wordpress-va-cache.md:9, :27 (sync direction kế toán → WP, ghi đè theo SKU)
- docs/ke-hoach-react-api/13-fake-api.md:88, :126 (lists `wp_global_product_name`, `global_htsoft_stock_convert`, `global_product_cat`, `global_product_lots`, `global_milk_under24m` as the read-only source)
- docs/ke-hoach-react-api/01-hien-trang.md:8, :116, :128, :137; 02-khao-sat-man-ban-hang.md:5, :120, :192; 03-khao-sat-cac-man-khac.md:41; 04-kien-truc-dich.md:6; 06-hop-dong-api.md:6, :13; 09-migration-va-lo-trinh.md:7, :53, :103, :114
- Other docs naming the network tables: docs/global-product-flow.md, docs/GIA_VA_DON_VI_TINH.md, docs/DATABASE_ANALYSIS.md, docs/MIGRATION_INDEPENDENT.md (not grepped line-by-line).

---

## Risks for per-blog split (top 10, concrete)

1. **Four literal-string helpers are the real schema** — `TGS_POS_Global_Products::product_table/lot_table/category_table/policy_table` (global-products:25-53) return `'wp_global_*'`; 19 + 2 + 2 + 2 call sites plus `TGS_POS_Material_Policy::product_table/category_table` (BP) and `TGS_POS_Price_List::*_table()` (BP). Changing them to `$wpdb->prefix` is one-line each but **every caller passing `$blog_id` while not switched** (search_products 412, get_stock_for_skus_local, get_all_products_for_search 1467, realtime inventory 40/151, ajax-product 958-1049 using `get_blog_prefix($blog_id)` for ledger but LIT for product) must switch product table to `get_blog_prefix($blog_id)` too, otherwise a cross-blog report joins blog A's ledger with blog B's catalog.
2. **Nine bypasses of the helpers** hard-code the table again: order-handler 1665/1961/2122, ajax-product 957/1047, ajax-order 4397, realtime-inventory-ajax 111, index-helper 28, promo-migrate 33, plus 7 `defined(TGS_TABLE_GLOBAL_*) ?: 'wp_global_*'` fallbacks (order-mapper 372, stock-max-helper 52, ajax-order 6099/7527/8069, policy-stats 63/341) and 63 `base_prefix.'global_*'` lines in 27 files. All must move to `$wpdb->prefix` (or a single per-blog resolver); `TGS_TABLE_GLOBAL_PRODUCT_NAME`/`_LOTS` from tsm would also need to become per-blog or be dropped from tgs_pos.
3. **Id semantics**: `local_ledger_item.local_product_name_id == global_product_name_id` (order-mapper 366, 235-236; order-handler 1869-1870; return-service 981-982). A per-blog table must keep **the same numeric id** per SKU per blog (or all joins must switch to `local_product_sku`, already the case for stock/transfer/mirror). Lots join by `global_product_lot_id` in `list_product_lots` JSON (24 refs) and the POS **writes** `global_product_lot_status=0` (order-handler 2146) — lots must also become per-blog with id preserved.
4. **Price list is resolved by `blog_id` against a network mapping table** (`global_htsoft_price_list_blog`, price-list 136-145) with `is_default`/`is_company_default` fallbacks (150-154, 772-795) and the "main item never takes branch price" rule (330-386) that mixes **two** price lists (company + branch). Per-blog price tables need to decide: one list per blog (drop `price_list_id`), or keep the two-list rule with both lists copied into the blog. `TGS_HTSoft_Stock_Converter::get_price_list_id_for_blog()` (119-122) short-circuits this when the hub plugin is present.
5. **Unit structure is explicitly "global, not per price list"** (`global_htsoft_unit_base`, price-list 432-479, 564-633; bctk-sales 885-890 fallback to stock_convert). Copying per blog is fine, but `base_units_for_skus` caches in `global.price`/`global.pricing` cache groups keyed by list id + SKU, **not** by blog (price-list 523, 846) — with a shared Redis (`tgs_cache`) two blogs with the same list id would share units/prices. Same for `set_site_transient('tgs_pos_search_rows_v2_…')` (global-products 118-130, blog id is inside the md5, so safe) and `TGS_POS_Cache::column_exists/table_exists` metadata cache keyed by table name (fine once names carry the prefix).
6. **Material policy / category root** reads `global_product_cat` (material-policy 67) and inherits options through `tgs_multisite_hierarchy_data` + `switch_to_blog` (203-228) with a **domain-suffix fallback that scans up to 2000 sites** (361-398). On a fresh multisite with no hierarchy option every blog will walk `get_sites()`; category ids in `BLOCK_CATEGORY_OPTION` (`['id'=>…]`, :75) are network category ids that will not match per-blog category ids unless ids are preserved.
7. **Hard dependency on tsm classes `TGS_Item_Variant` (13 unguarded calls incl. every catalog row and every checkout: global-products 1211/1568/1609, order-handler 65/72) and `TGS_Global_Transfer` (unguarded in stock/BCTK/recon/realtime-inventory)**, and `ensure_global_product_source()` `require_once`-ing tsm files by path (stock-max-helper 19-47). "tgs_pos independent per blog" still means tsm must be active on that blog, and `TGS_Item_Variant`'s own table lookups must be per-blog too.
8. **Branch resolution for inbound mirror/webhook is network-scanning**: `TGS_POS_Ketoan_Events::blog_for_branch()` (180-189) loops **all sites** calling `is_react()` + `branch_code()` (each a `get_blog_option` + possible `TGS_Acc_Source::shop_code` + `wp_blogs.tgs_site_code` query). `tgs_site_code` is a custom column on `wp_blogs` (29 refs; `SHOW COLUMNS` checks) that a fresh multisite will not have — then codes fall back to `CNTEST`/`tgs_pos_branch_code` option. The 422 `tgs_map_unknown_sku` (order-mapper 53) fires per blog; the N3 "pull catalog" hook must run **after** `switch_to_blog` (ketoan-events 142) and target `{prefix}` tables.
9. **No new-site hook and no self-created catalog tables**: tgs_pos registers 0 `wp_initialize_site`/`wpmu_new_blog` hooks; it creates only `tgs_pos_site_permissions` (network), `global_shop_qr`, `tgs_pos_recon_clearance`, 5 `global_*` money tables (all `base_prefix`), `tgs_pos_mirror`, `local_cash_fund_entry`. It assumes tsm created `local_ledger*` and the catalog; main #3 silently falls back to **the whole network product dump** when `{blog}local_ledger_item` is missing (global-products 1541-1548) and `search_products()` runs `CREATE INDEX` DDL on the catalog table from a read path (index-helper 19-55). On a fresh blog with empty per-blog catalog the POS shows nothing and the index DDL targets a possibly non-existent table.
10. **Cross-blog AJAX by request parameter**: ajax-return:42, ajax-exchange-return:28, ajax-policy-stats:30 `switch_to_blog($_REQUEST['blog_id'])` if the blog exists (permission check comes *after*), ajax-bctk-sales:45/83 (`$_POST['blog_id']`, checked), plus reports that take `blog_id` and build ledger names with `get_blog_prefix()` (22 sites) while catalog/price helpers use the *current* blog (`current_id()` default `get_current_blog_id()`, price-list 96). After the split these must pass the same `$blog_id` to catalog/price/lot helpers or the report prices one blog's lines with another blog's price list. Secondary: network-wide option/transient state (`tgs_pos_engine` edited from network admin, loyalty opening, cron key, shelf index, tax-lookup cache) and `activity-stats` treating blog 1 as non-shop (110) are acceptable but should be listed in the per-blog contract; the `v9` product cache has **no invalidation at all** in tgs_pos (only 60 s object cache), so a per-blog catalog refresh (N3) needs an explicit `wp_cache_delete('tgs_pos_all_products_v9_<blog>_<policy>', 'tgs_pos')` + `TGS_POS_Cache::invalidate('global.price'|'global.pricing')` + `TGS_POS_Price_List::flush_cache()`.
