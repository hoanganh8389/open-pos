# TGS POS global product flow

This document is the POS-side guide for product, stock, lot, promotion, return,
and HTSoft flows after the global product migration.

**IMPORTANT UPDATE (2026-07-01):**
- Plugin `tgs_pos` now works INDEPENDENTLY without `tgs_shop_management`
- Reads directly from synced global tables via `tgs-pos-sync` plugin
- No need to install `tgs_shop_management` on local shop

Read this together with:

- `wp-content/plugins/tgs_pos/docs/MIGRATION_INDEPENDENT.md`
- `wp-content/plugins/tgs_pos/functions/class-tgs-pos-global-products.php`

## Core rule

POS reads directly from synced global tables:

- Catalog: `wp_global_product_name`
- Lots: `wp_global_product_lots`
- Stock: approved ledger stock from `{blog_prefix}_local_ledger_item`
- Under-24m: `wp_global_milk_under24m`
- POS wrapper/helper: `TGS_POS_Global_Products` (self-contained, no external dependency)

The old names `local_product_name_id`, `local_product_sku` may still exist in ledger rows
or payload aliases for backward compatibility.

In new POS code:

- Prefer `global_product_name_id` for product id.
- Prefer `global_product_sku` or normalized `sku` for SKU.
- Prefer `actual_stock` for sellable POS stock.
- Do not query or join `wp_local_product_name` / `{blog_prefix}_local_product_name`.
- **DO NOT** require `tgs_shop_management` plugin.

## Data source

All global data is synced from Hub via `tgs-pos-sync` plugin:

```
Hub (WordPress Multisite) --[Pull]--> Local Shop
  - wp_global_product_name
  - wp_global_product_lots  
  - wp_global_product_cat
  - wp_global_selling_policy
```

Stock is calculated locally from approved ledger items.

## Approved stock rule

POS sells from approved stock.

Use `actual_stock`, not `projected_stock`, for available-to-sell quantities.
`actual_stock` is calculated from ledger rows whose ledger header has
`local_ledger_approver_status = 1`.

`projected_stock` is useful for admin/planning screens because it includes
pending ledger deltas. POS sale and promotion checks should not use it as the
sellable limit.

## Main helper

Use `TGS_POS_Global_Products` as the POS entrypoint.

Important methods:

- `query_products($args)`: list products from global source, usually with stock.
- `search_products($query, $limit, $args)`: search name, SKU, barcode.
- `get_product($identifier, $by, $blog_id)`: load one product by `id`, `sku`, or name.
- `find_one($keyword, $args)`: find a product by mixed keyword.
- `find_by_special_barcode($barcode, $children_only, $blog_id)`: child HSD/special barcode lookup.
- `get_products_by_skus($skus, $blog_id)`: hydrate many SKUs.
- `get_children_by_parent_skus($parent_skus, $blog_id)`: load HSD children.
- `has_hsd_children($sku, $blog_id)`: check parent product HSD children.
- `get_current_stock($identifier, $by, $blog_id)`: approved POS stock.
- `get_stock_for_skus($skus, $blog_id)`: approved stock map by SKU.
- `find_lot_by_barcode($barcode, $blog_id)`: scan global lot barcode.
- `product_from_lot($lot, $blog_id)`: hydrate product from a lot row.
- `get_lots_for_product($product, $filters, $blog_id)`: active lots for POS selection.
- `category_product_maps()`: global category/product counts.
- `pos_rows_from_products($products, $blog_id)`: convert global rows to POS payload rows.
- `product_to_pos($product, $options)`: convert one product to POS payload shape.
- `actual_stock($product)`: normalize approved stock.
- `normalize_quantity($qty)`: normalize decimal stock to int/float-friendly output.

## POS payload shape

`product_to_pos()` returns POS-friendly keys:

- `id`
- `tgs_product_id`
- `name`
- `product_name`
- `base_name`
- `sku`
- `unit`
- `barcode_main`
- `price`
- `price_before_tax`
- `tax`
- `image`
- `is_tracking`
- `stock_qty`
- `actual_stock`
- `projected_stock`
- `pending_stock_delta`
- `category_path`
- `has_children_hsd`
- `is_hsd_child`
- `parent_sku`
- `parent_product_id`
- `hsd`
- `hsd_display`
- `hsd_short`
- `special_barcode`

Compatibility aliases may also be present:

- `local_product_name_id` = alias of global product id.
- `local_product_sku` = alias of global SKU.
- `local_product_quantity_no_tracking` = alias for POS stock in older UI code.

New UI code should use `id`, `sku`, and `actual_stock` / `stock_qty`.

## AJAX product flows

File: `functions/ajax/class-tgs-pos-ajax-product.php`

Use cases:

- `tgs_pos_search_by_lot_barcode`
  - Reads `wp_global_product_lots`.
  - Hydrates product through `TGS_POS_Global_Products`.
  - If no lot matches, checks special barcode/global SKU for HSD child products.

- `tgs_pos_search_products`
  - Uses global product search.
  - Parent products only by default.
  - Includes approved stock for current blog.

- `tgs_pos_get_product_info`
  - Loads one global product by id.

- `tgs_pos_get_product_lots`
  - Loads active global lots for a tracking product.

- `tgs_pos_get_products_by_category`
  - Uses global category path/filtering.
  - `strategic` means tracking products.
  - `under_24m` uses the global under-24m mapping/source.
  - `best_selling` reads ledger item history, then hydrates global products.

- `tgs_pos_get_hsd_children`
  - Loads child HSD products by parent SKU.
  - Child and parent stock use `actual_stock`.

## Sale/order flows

File: `functions/ajax/class-tgs-pos-ajax-order.php`

Important points:

- Saving an order still writes ledger and ledger items through the sale logic.
- Order detail hydrates item display data from global product by SKU/id.
- Dashboard sold-products stats read ledger rows, then hydrate global product rows.
- Promotion gift products resolve through global product source:
  - `find_global_product_by_sku()`
  - `find_global_product_by_id()`
  - `has_global_hsd_children()`
  - `product_to_policy_row()`

Promotion code may still receive legacy fields from older policy payloads.
Resolve gifts by SKU first, then by product id. Do not query local product
catalog.

## Promotion stock checks

Frontend file: `assets/js/pos-promotion.js`

Promotion quantity extraction should prefer:

- `stock_qty`
- `actual_stock`
- `current_stock`
- `stock`

Do not use projected or pending stock as the POS sellable limit.

When adding new promotion features:

1. Resolve product through `TGS_POS_Global_Products`.
2. Use `sku` as the stable product key.
3. Use `actual_stock`/`stock_qty` for stock limits.
4. If a gift references an old `local_product_name_id`, treat it as a global product id alias.

## HTSoft import flow

File: `functions/ajax/class-tgs-pos-ajax-htsoft.php`

`tgs_pos_htsoft_map_skus` maps external HTSoft SKUs to global products.

Mapping order:

1. Exact SKU against global product SKU.
2. Converter config if configured.
3. Fuzzy/base SKU match against global product source.
4. Name fallback when useful.

Returned product rows are global POS payload rows. Stock is approved stock from
`TGS_POS_Global_Products::get_current_stock()`.

## Purchase request flow

File: `functions/ajax/class-tgs-pos-ajax-po-request.php`

Product search and request stock maps use global product source.

For non-tracking parent products with HSD children, stock may be summed from the
children's `actual_stock` so POS can request/compare against the parent SKU
without local catalog joins.

## Return flow

File: `functions/ajax/class-tgs-pos-ajax-return.php`

Return prepare/commit delegates business logic to `tgs_shop_management` hooks.

Return detail reads ledger item rows, then hydrates product name/SKU through
`TGS_POS_Global_Products` by:

1. `local_product_sku` as global SKU.
2. `global_product_name_id`.
3. legacy `local_product_name_id` as global product id alias.

No local product catalog join is allowed.

## Expiring products flow

File: `include/class-tgs-pos-expiring-products.php`

Tracking products:

- Read active global lots.
- Hydrate product from the lot through global product helper.

Non-tracking/HSD products:

- Read global parent/child products.
- Use HSD child rows and `actual_stock`.

## Category flow

Categories should be derived from global product category path and the global
category helper when available.

Relevant methods:

- `TGS_POS_Global_Products::category_product_maps()`
- `TGS_Global_Category_Helper`

The POS category UI should not depend on local product category columns.

## When adding a new POS feature

Use this checklist:

1. Need product list/search? Use `TGS_POS_Global_Products::query_products()` or `search_products()`.
2. Need one product? Use `get_product()` by `sku` first when the input has SKU.
3. Need stock? Use `get_current_stock()`, `get_stock_for_skus()`, or `actual_stock()`.
4. Need lot scan? Use `find_lot_by_barcode()` then `product_from_lot()`.
5. Need lots for a product? Use `get_lots_for_product()`.
6. Need HSD children? Use `get_children_by_parent_skus()` or `has_hsd_children()`.
7. Need promotion gift info? Resolve global SKU/id and convert with `product_to_policy_row()`.
8. Need old payload compatibility? Add aliases at the edge, but keep internal logic on global fields.

## Do not do this

Do not add new code like:

```php
$product_table = $wpdb->prefix . 'local_product_name';
```

Do not join `wp_local_product_name` or `{blog_prefix}_local_product_name` for
POS product display, stock, promotion, return, HTSoft, category, or lot flows.

Do not treat `projected_stock` as sellable POS stock.

## Migration note

If the local product catalog tables are emptied, POS should still work for
catalog, search, stock, lots, promotions, returns, and HTSoft mapping as long as:

- `wp_global_product_name` has product rows and SKUs.
- `wp_global_product_lots` has lot rows for tracking products.
- Ledger items keep `local_product_sku` and/or `global_product_name_id`.
- `tgs_shop_management` global product source/API is loaded.

