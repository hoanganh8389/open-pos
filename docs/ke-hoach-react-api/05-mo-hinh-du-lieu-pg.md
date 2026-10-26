# 05. Mô hình dữ liệu PostgreSQL (bảng `pos_*`)

> **Cập nhật 23/10/2026 (D10, D11):**
> - **§4 Tồn kho** và **§8 Danh mục / giá / khuyến mãi** nay thuộc trách nhiệm **bên kế toán**: họ cung cấp dữ liệu và tự trừ tồn. Hai mục này chỉ còn là **gợi ý** (những trường POS cần đọc được), không phải bảng POS tự thiết kế.
> - POS chỉ cần các endpoint đọc ở [06](06-hop-dong-api.md) §2.2-2.3 và nhận lỗi `OUT_OF_STOCK` / `PRICE_CHANGED` khi tạo đơn.
> - Các bảng nghiệp vụ còn lại (đơn, dòng, thanh toán, hoàn, chuyển kho, quỹ, số phiếu, phiên…) vẫn đúng như dưới đây.
> - Trước khi có API thật, toàn bộ dữ liệu là 🧪 **FAKE** ([13](13-fake-api.md)).

Bản phác thảo để review. Tên cột và kiểu sẽ chốt khi viết migration (`apps/api/migrations/0067_pos_*.sql` trở đi).

## Quy ước

Theo đúng quy ước sẵn có của tgs-ketoan (`docs/co-so-du-lieu.md`):

- Mọi bảng có `tenant_id`.
- Tiền dùng `numeric(18,2)`, số lượng `numeric(18,3)`.
- Mã nghiệp vụ `UNIQUE(tenant_id, code)`.
- Thời gian dùng `timestamptz`; ngày nghiệp vụ dùng `date` theo giờ Asia/Ho_Chi_Minh.

Riêng các bảng `pos_*`:

- **PK của đơn, phiếu, dòng là `uuid` (v7, client sinh được)**, để chuẩn bị offline. Bảng danh mục dùng `bigint identity` giống phần còn lại.
- Tham chiếu tới hệ kế toán sẵn có:
  - `branch_id` → `branches`
  - `warehouse_id` → `warehouses`
  - `partner_id` → `partners`
  - `user_id` → `users`
  - `accounting_event_id` → `accounting_events`
- **Các bảng giao dịch ở dạng append-only** (`pos_stock_moves`, `pos_payments`, `pos_audit_log`). Muốn sửa thì thêm dòng đảo, không UPDATE số liệu cũ.
- Cột `legacy_ref jsonb` (ví dụ `{blog_id, local_ledger_id, code}`) dùng cho dữ liệu migrate và đối chiếu.

## 1. Đơn bán

### `pos_orders`
| Cột | Kiểu | Ghi chú |
|---|---|---|
| id | uuid PK | do client sinh (Idempotency) |
| tenant_id, branch_id, warehouse_id | bigint | |
| code | text | số phiếu, ví dụ `26001BT10000`, `UNIQUE(tenant_id, code)` |
| kind | text | `sale`, `sale_z` (bill Z), `credit_sale`? (hoặc dùng cờ) |
| parent_id | uuid | bill Z → đơn chính; đơn đổi trả → phiếu hoàn |
| status | text | `awaiting_payment`, `completed`, `cancelled` |
| business_date | date | ngày xuất |
| shift | text | `morning` / `afternoon` |
| cashier_user_id, cashier_nv_code | | NV phụ trách, mã NV in bill |
| partner_id | bigint null | null = khách lẻ |
| buyer_snapshot | jsonb | tên / SĐT / địa chỉ / MST / email lúc bán (như `person_meta`) |
| export_reason_code | text | XBA, XCN… → `posting_reasons` |
| sale_source | text | Gần shop, Online… |
| payment_mode | text | `cash`, `qr`, `split`, `credit` |
| subtotal_before_tax, discount_total, tax_total, total | numeric | **server tự tính** |
| paid_total, debt_total | numeric | cập nhật khi thu thêm |
| cash_given, cash_change | numeric | |
| note | text | |
| applied_promotions | jsonb | snapshot các KM đã áp dụng |
| gift_approval | jsonb | trạng thái quà ngoài (composing / pending / approved…) |
| einvoice_status | text | `none`, `pending`, `issued`, `failed`, `skipped` |
| printed_at, print_count | | |
| accounting_event_id | bigint | chứng từ `sale` tương ứng |
| idempotency_key | uuid | |
| device_id | uuid null | |
| legacy_ref | jsonb | |
| created_at, updated_at, created_by | | |

Index:
- `(tenant_id, branch_id, business_date)`
- `(partner_id, created_at)`
- `(tenant_id, total, created_at)` cho kiểm chống trùng đơn
- GIN `buyer_snapshot->>'phone'` cho tra cứu toàn quốc

### `pos_order_lines`
| Cột | Ghi chú |
|---|---|
| id uuid, order_id, line_no | |
| product_id, sku, name_snapshot | |
| unit_name, unit_qty, unit_ratio | ĐVT bán |
| qty_base | số lượng theo **ĐVT nhỏ nhất** (như `local_ledger_item.quantity`) |
| unit_price_before_tax, discount_amount, discount_type, discount_value | |
| tax_code (KCT / R00 / R05 / R08 / R10), tax_percent, tax_amount | thuế lấy từ catalog lúc bán |
| amount_before_tax, amount_after_tax | |
| is_gift, gift_scope, gift_parent_line_id, promotion_id, promotion_type | |
| is_under24, is_under24_promo_danger | cờ sữa dưới 24 tháng |
| is_manual_gift | quà ngoài |
| exp_date, lot_code | tóm tắt; chi tiết ở `pos_order_line_lots` |
| einvoice_excluded | bị đưa sang bill Z hoặc bỏ khai |
| note, meta jsonb | |

### `pos_order_line_lots`
`(line_id, lot_id, qty_base)`: các mã định danh / lô đã bán. Thay cho JSON `list_product_lots`.

### `pos_payments` (phiếu thu / chi gắn đơn)
| Cột | Ghi chú |
|---|---|
| id uuid, code | mã phiếu thu `{shop}T…` |
| order_id / return_id | |
| direction | `in` / `out` (hoàn tiền) |
| method_code | TM / CK / QR / POS / VOUCHER / VOUCHER20K / VOUCHER37K / CONGNO / DOI_TRU (khớp `payment_methods` của kế toán) |
| method_source | mã gốc (ví dụ `ttck_up_*`) |
| amount, voucher_count | |
| status | `pending` (QR chờ), `confirmed`, `cancelled` |
| confirmed_by, confirm_mode | `auto_bank` / `manual` |
| bank_txn_ref | mã GD VietinBank |
| accounting_event_id | chứng từ `customer_payment` |
| business_date, created_at | |

### `pos_payment_intents` (thay payload chờ của plugin TTCK)
`id, order_id, provider (vietinbank), amount, qr_payload, qr_image_url, expires_at, status (pending / paid / expired / cancelled / mismatched), provider_ref, raw_callback jsonb`.

## 2. Hoàn hàng và đổi trả

### `pos_returns`
- `id uuid, code (26001.B00001), branch_id, original_order_id, kind (plain / exchange), reason, status, total_refund, refund_method, refund_paid, partner_id, buyer_snapshot`
- `einvoice_adjust_status`, `accounting_event_id (sale_return)`, `exchange_order_id`, `legacy_ref`

### `pos_return_lines`
- `id, return_id, original_line_id, sku, qty_base, unit_*`
- tiền và thuế **tính theo dòng gốc**
- `lots`

Ràng buộc nghiệp vụ, kiểm ở service:
- `Σ qty hoàn ≤ qty bán` của mỗi dòng gốc;
- hạn hoàn 3 ngày (cấu hình theo tenant);
- hoàn kiểu "plain" cần quyền `pos:return-plain`.

## 3. Khách hàng

**Dùng lại `partners`** của kế toán (kind = customer, `code` = SĐT, đã có index theo mobile / phone / tax_code). Phần riêng của POS:

### `pos_customer_profiles`
- `partner_id PK, baby_birthdate, note, first_branch_id, first_purchase_at, last_purchase_at, order_count, total_spent`
- `wp_user_id` (nếu còn cần), `htsoft_khid`, `legacy_refs jsonb` (danh sách `{blog_id, person_id}` đã gộp)

Các chỉ số tích luỹ do trigger hoặc job cập nhật.

Hệ quả:
- **"Tra cứu lịch sử toàn quốc" chỉ còn là một query** trên `pos_orders` theo `partner_id`. Không cần `global_customer_directory` và snapshot đơn chép sang nữa.
- Khách lẻ = `partner_id` null, map sang `KHACH-LE` khi sinh chứng từ (giống `document.service.ts` L48).

## 4. Tồn kho tức thời (🧪 FAKE; bên kế toán quản lý và tự trừ, D11)

| Bảng | Vai trò |
|---|---|
| `pos_stock_moves` | **Sổ kho vận hành, append-only.** `id, tenant_id, warehouse_id, product_id, sku, lot_id null, qty_base (±), kind (sale, sale_return, transfer_out, transfer_in, adjust_out, adjust_in, stock_count, opening, migration), source_type, source_id, source_line_id, business_date, created_at`. Partition theo tháng |
| `pos_stock_balances` | Số dư hiện tại `(warehouse_id, product_id) PK, qty_base, reserved_qty, updated_at, version`. Cập nhật trong cùng transaction với move. `SELECT … FOR UPDATE` khi chốt đơn |
| `pos_stock_daily` | Ảnh chụp cuối ngày `(warehouse_id, product_id, date, qty_base)`, dùng cho "tồn đầu / tồn cuối" của báo cáo mà không phải cộng dồn từ đầu |
| `pos_lots` | Lô / mã định danh. Bản gốc ở `wp_global_product_lots` (đồng bộ sang); POS sở hữu cột `status` (available / sold / returned) và `warehouse_id` hiện tại |

**Quan hệ với `inventory_movements` của kế toán:**
- `pos_stock_moves` là **sổ vận hành tức thời**, ghi ngay khi chốt.
- `inventory_movements` vẫn chỉ ghi khi chứng từ được định khoản, phục vụ giá vốn và sổ kho kế toán.
- Có job đối chiếu hai sổ theo ngày / chi nhánh / SKU. Chênh lệch chỉ có thể là chứng từ chưa định khoản.

**Giữ hàng giữa các tab / máy:**
- Hiện tại client tự trừ "(−n) đang bị tab khác giữ".
- Bản mới có thể dùng `reserved_qty`: giỏ nháp gửi `PUT /pos/carts/:id/reservations`, giữ có hạn 15 phút.
- Đây là nâng cấp tuỳ chọn. Giai đoạn 2 vẫn giữ cách tính ở client.

## 5. Chuyển kho, đề nghị, xuất điều chỉnh, kiểm kho

| Bảng | Thay cho | Ghi chú |
|---|---|---|
| `pos_transfers` + `pos_transfer_lines` | `wp_global_transfer` | Một phiếu cho cả hai đầu: `from_warehouse, to_warehouse, status (draft, export_approved, in_transit, received, rejected, cancelled)`, ai duyệt và lúc nào. Duyệt xuất thì ghi move `transfer_out`; duyệt nhận thì ghi `transfer_in`. "Hàng đi đường" = đã xuất mà chưa nhận. Sinh chứng từ `transfer` |
| `pos_stock_requests` + lines | `wp_global_po_adjustment` (intent `shop_transfer_to_shop`) | Đề nghị điều chuyển: pending / approved / rejected / cancelled / draft, `stock_at_create` |
| `pos_stock_adjustments` + lines | `global_po_adjustment` (xuất ĐC) + phiếu xuất local | Lý do XSD1 / XMKT1…, tạo xong thì duyệt và trừ tồn ngay, sinh `stock_adjustment` |
| `pos_stock_counts` + lines | phiếu cân hàng (recon) | Kiểm kê, cân hàng, kèm giải trình |
| `pos_audit_log` | JSONL `transfer` log | Nhật ký thay đổi chứng từ: ai, lúc nào, trước / sau |

## 6. Tiền

| Bảng | Ghi chú |
|---|---|
| `pos_cash_entries` | Thay `local_cash_fund_entry`: `type (fund_in, leftover, other_in, bank_deposit, other_out), amount (bội số 1.000), business_date, note, ref`. Sổ quỹ theo ngày = TM bán + thu + chi + hoàn + nộp NH + bút toán tay (view) |
| Chuyển tiền | **Đã có** trong kế toán (`cash_transfer` + `cash_transfer_confirmations`). Module `pos/cash` thêm endpoint lập phiếu trực tiếp, không qua `wp_global_cash_transfer` |
| `pos_shifts` | Ca: `branch, user, opened_at, closed_at, close_mode (normal / forced), unsent_einvoices jsonb, stock_export_file`. Thay hành động "Chốt ca" chỉ ghi sự kiện như hiện nay |

## 7. Số phiếu

### `pos_sequences`
- `(tenant_id, branch_id, kind, period) PK, next_value, format, updated_at`
- `kind` gồm: `sale`, `sale_z`, `return`, `return_z`, `receipt`, `payment`, `transfer`, `adjust`.
- Cấp số bằng `UPDATE … SET next_value = next_value + n RETURNING`, trong cùng transaction chốt đơn.

### `pos_sequence_reservations`
- `(branch_id, kind, code, device_id, reserved_at, expires_at, used_order_id)`
- Thay `prefetchedSaleCodes` và option `resv_option`.
- Job trả lại số hết hạn chưa dùng, để dãy số không bị thủng; giống `release_sale_sequence`.

**Định dạng mã:** giữ nguyên hai chế độ `bt` / `htsoft` theo chi nhánh (`docs/ma-phieu-hai-che-do.md`), tối đa 12 ký tự, bill Z = mã + `Z`.

**Lúc migrate:** khởi tạo `next_value` từ option `tgs_pos_sale_seq` của từng blog.

## 8. Danh mục, giá, khuyến mãi (🧪 FAKE; bên kế toán cung cấp, D10, thay cho "đồng bộ từ WP" của D2)

**WP vẫn là nơi quản lý gốc.** PG giữ bản sao để API tính giá, kiểm luật và trả catalog delta.

| Bảng PG | Nguồn WP | Cột chính |
|---|---|---|
| `pos_products` | `global_product_name` | `product_id (= global id), sku, name, alias, barcode_main, barcodes[], base_unit, category_path, htsoft_type, is_tracking, has_hsd_children, parent_product_id, tax_code, is_kct, is_under24, image_url, is_active, updated_at`. Đồng thời upsert vào `products` của kế toán (sku, name, tax, nhóm hạch toán) để chứng từ không phải `ensureProducts` |
| `pos_product_units` | `global_htsoft_stock_convert` / `unit_base` | `product_id, unit_name, ratio, is_default_sale` |
| `pos_price_lists`, `pos_price_list_items`, `pos_price_list_branches` | `global_htsoft_price_list(_blog)` | Giá theo ĐVT, kèm `PRICING_RULES_VERSION` |
| `pos_categories` | `global_product_cat` | cây |
| `pos_lots` | `global_product_lots` | xem §4 |
| `pos_promotions` | `global_selling_policy` | Snapshot JSON từng chương trình (loại, điều kiện, lịch, chi nhánh, nhóm quà) |
| `pos_material_policy` | `tgs_pos_material_*` | danh mục vật tư, SKU được bán lẻ, kế thừa theo cây site |
| `pos_strategic_groups` | `global_sci`, `global_product_sci_mapping` | lọc báo cáo / dashboard |
| `pos_stock_max` | `global_sku_stock_config` | tồn max (đọc cho BC tồn; nơi đăng ký vẫn ở WP tới GĐ7) |
| `pos_under24_skus` | `global_milk_under24m` | |
| `pos_sync_state` | — | `entity, last_cursor, last_full_sync_at, row_count, checksum` |

Cơ chế đồng bộ chi tiết ở [08](08-tich-hop-wordpress-va-cache.md) §2.

## 9. Cấu hình và nhật ký

| Bảng | Ghi chú |
|---|---|
| `pos_branch_settings` | `branch_id PK`, jsonb: thông tin in bill (tên, SĐT, giờ, logo), theme, QR shop (ảnh, ngân hàng, STK, trạng thái duyệt), ký hiệu hoá đơn (thay `1C26MPT` viết cứng), min sale total, khung giờ bán, mã shop, chế độ mã phiếu, kệ kiểm kho |
| `pos_devices` | `id, branch_id, name, platform, registered_by, last_seen_at, revoked_at` |
| `pos_sessions` | refresh token hash, `user_id, branch_id, device_id, expires_at, revoked_at` |
| `pos_idempotency` | `key, user_id, route, request_hash, response jsonb, created_at` (TTL 48 giờ) |
| `pos_outbox` | `id, topic, payload, status, attempts, next_run_at, last_error` (nếu không dùng pg-boss) |
| `pos_activity_events` | thay JSONL `activities_log`: `ts, branch_id, user_id, action, device, detail jsonb`. Partition theo tháng |
| `pos_einvoices` | thay `local_viettel_invoice`: `order_id / return_id, kind (issue / adjust / replace), provider, serial, form, invoice_no, status, transaction_uuid, request / response log, buyer jsonb, issued_at`. Khi phát hành xong thì cập nhật `accounting_events.payload.invoice` (version mới) để kế toán có số hoá đơn |

## 10. Ánh xạ từ `local_ledger` cũ

| Cũ (`wp_{n}_…`) | Mới |
|---|---|
| `local_ledger` loại 10 + meta | `pos_orders` (bill Z → `kind=sale_z`, `parent_id`) |
| `local_ledger` loại 2 + `local_ledger_item` loại 2 | `pos_order_lines` + `pos_stock_moves (sale)`. Phiếu xuất không còn là thực thể riêng |
| loại 7 (cha = bán) | `pos_payments direction=in` |
| loại 8 (cha = hoàn) | `pos_payments direction=out` |
| loại 11 + item loại 3 | `pos_returns` + `pos_return_lines` + moves `sale_return` |
| loại 1 / 5 / 6 / 21, phiếu cân, fake stock | `pos_stock_counts` / `pos_stock_adjustments` / moves |
| loại 12 / 13 / 14 / 15 (cũ), `wp_global_transfer` | `pos_transfers` |
| `local_ledger_person` | `partners` + `pos_customer_profiles` (gộp theo SĐT toàn tenant) |
| `local_cash_fund_entry` | `pos_cash_entries` |
| `local_viettel_invoice` | `pos_einvoices` |
| `wp_global_cash_transfer` | `accounting_events (cash_transfer)` (đã đẩy rồi) + liên kết |
| options `tgs_pos_*_seq` | `pos_sequences` |
| JSONL activities | `pos_activity_events` (chỉ 90 ngày gần nhất) |
| `wp_tgs_pos_site_permissions` | `user_branches` |
| `global_shop_qr`, `tgs_shop_*`, theme, kệ | `pos_branch_settings` |

Tiền khi migrate: theo [09](09-migration-va-lo-trinh.md) §1, đối chiếu tổng theo ngày / shop với `tgs-bc-tk` và với `accounting_events` mà bridge đã đẩy.
