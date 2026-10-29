# 05. Mô hình dữ liệu PostgreSQL (bảng `pos_*`)

Bản phác thảo để review. Tên cột và kiểu sẽ chốt khi viết migration (thư mục `db/migrations/` của tgs-ketoan, nối sau file mới nhất lúc làm; ngày 29/10 là `0027`, vì 23/10 bên kế toán đã gộp 67 migration lịch sử thành `0001`…`0027`).

**Phạm vi:** chỉ gồm các bảng của **module `pos`**: đơn, hoàn, thanh toán, quỹ, ca, số phiếu, cấu hình, nhật ký và bảng ánh xạ cho bản sao `local_ledger` (D2, D16, D17). Những thứ sau **không** nằm ở đây:
- tồn, sổ kho, lô, danh mục, giá, khuyến mãi, phiếu kho thuộc nguồn nhóm A (D10, D16). Gợi ý thiết kế cho bên đó, gồm các bảng `pos_stock_*`, `pos_transfers`, `pos_products`… của bản trước, đã chuyển sang [14](14-phu-luc-cho-nguon-nhom-a.md) và đổi tên thành `stock_*`, `catalog_*` (vì không thuộc module `pos`);
- POS chỉ đọc nhóm A qua API ([06](06-hop-dong-api.md) nhóm A) và nhận lỗi `OUT_OF_STOCK` / `PRICE_CHANGED` khi tạo đơn.

Trước khi có API thật, toàn bộ dữ liệu là 🧪 **FAKE** ([13](13-fake-api.md)).

## Quy ước

Theo đúng quy ước sẵn có của tgs-ketoan (`docs/co-so-du-lieu.md`):

- Mọi bảng có `tenant_id`.
- Tiền dùng `numeric(18,2)`, số lượng `numeric(18,3)`.
- Mã nghiệp vụ `UNIQUE(tenant_id, code)`.
- Thời gian dùng `timestamptz`; ngày nghiệp vụ dùng `date` theo giờ Asia/Ho_Chi_Minh.

Riêng các bảng `pos_*`:

- **PK của đơn, phiếu, dòng là `uuid` (v7, client sinh được)**, để chuẩn bị offline. Bảng cấu hình dùng `bigint identity` giống phần còn lại.
- Tham chiếu tới hệ kế toán sẵn có:
  - `branch_id` → `branches`
  - `warehouse_id` → `warehouses`
  - `user_id` → `users`
  - `accounting_event_id` → `accounting_events`
- `product_id` / `sku` là **mã của nguồn nhóm A**, không có khoá ngoại: [K] trỏ `products` của kế toán, [W] là id global của WP. Dòng đơn luôn lưu kèm snapshot (tên, ĐVT, thuế), nên đọc đơn cũ không cần gọi nhóm A.
- **Các bảng giao dịch ở dạng append-only** (`pos_payments`, `pos_audit_log`). Muốn sửa thì thêm dòng đảo, không UPDATE số liệu cũ.
- Cột `legacy_ref jsonb` chỉ dùng cho dữ liệu **nhập từ lịch sử** `local_ledger`. Liên kết với bản sao đang chạy nằm ở `pos_ledger_map` (§10).

## 1. Đơn bán

### `pos_orders`
| Cột | Kiểu | Ghi chú |
|---|---|---|
| id | uuid PK | client sinh, **cố định theo tab** |
| tenant_id, branch_id, warehouse_id | bigint | |
| code | text | số phiếu, ví dụ `26001BT10000`, `UNIQUE(tenant_id, code)`. Chỉ cấp ở PG (D17) |
| kind | text | `sale`, `sale_z` (bill Z). Bán nợ dùng `payment_mode = credit` |
| parent_id | uuid | bill Z → đơn chính; đơn đổi trả → phiếu hoàn |
| status | text | `awaiting_payment`, `completed`, `cancelled` |
| stock_status | text | `reserved` (QR chờ hoặc [W] đã giữ chỗ), `committed`, `released`, `oversold` (đơn offline thiếu tồn) |
| stock_ref | text null | [W] mã phiếu giữ / trừ tồn bên giữ tồn |
| business_date | date | ngày xuất |
| shift_id | uuid | → `pos_shifts`; kèm `shift` (`morning` / `afternoon`) như hiện tại |
| cashier_user_id, cashier_nv_code | | NV phụ trách, mã NV in bill |
| partner_id | bigint null | null = khách lẻ (bảng khách: §3) |
| buyer_snapshot | jsonb | tên / SĐT / địa chỉ / MST / email lúc bán (như `person_meta`) |
| export_reason_code | text | XBA, XCN… → `posting_reasons` |
| sale_source | text | Gần shop, Online… |
| payment_mode | text | `cash`, `qr`, `split`, `credit` |
| subtotal_before_tax, discount_total, tax_total, total | numeric | **server tự tính** |
| paid_total, debt_total | numeric | cập nhật khi thu thêm |
| cash_given, cash_change | numeric | |
| note | text | |
| applied_promotions | jsonb | snapshot các KM đã áp dụng (mã, phiên bản định nghĩa) |
| promo_mismatch | jsonb null | đơn offline mà server tính ra khác client (D14, [04](04-kien-truc-dich.md) §8) |
| core_version | text | phiên bản `@tgs/pos-core` client đã dùng |
| gift_approval | jsonb | trạng thái quà ngoài (composing / pending / approved…) |
| einvoice_status | text | `none`, `pending`, `issued`, `failed`, `skipped` |
| printed_at, print_count | | |
| accounting_event_id | bigint | chứng từ `sale` tương ứng |
| device_id | uuid null | |
| offline_created_at | timestamptz null | giờ tạo trên máy, nếu đơn đến từ hàng đợi offline |
| legacy_ref | jsonb | chỉ cho đơn nhập lịch sử |
| created_at, updated_at, created_by, version | | `version` tăng mỗi lần sửa sau bán → mỗi lần sinh một `ledger.mirror` |

Index:
- `(tenant_id, branch_id, business_date)`
- `(partner_id, created_at)`
- `(tenant_id, branch_id, total, created_at)` cho kiểm chống trùng đơn
- `(buyer_snapshot->>'phone')` cho tra cứu toàn quốc (nếu Q17 không đưa khách vào `partners`)

### `pos_order_lines`
| Cột | Ghi chú |
|---|---|
| id uuid, order_id, line_no | |
| product_id, sku, name_snapshot | mã của nhóm A + tên lúc bán |
| unit_name, unit_qty, unit_ratio | ĐVT bán |
| qty_base | số lượng theo **ĐVT nhỏ nhất** (như `local_ledger_item.quantity`) |
| unit_price_before_tax, discount_amount, discount_type, discount_value | |
| tax_code (KCT / R00 / R05 / R08 / R10), tax_percent, tax_amount | thuế lấy từ danh mục nhóm A lúc bán |
| amount_before_tax, amount_after_tax | |
| is_gift, gift_scope, gift_parent_line_id, promotion_id, promotion_type | |
| is_under24, is_under24_promo_danger | cờ sữa dưới 24 tháng |
| is_manual_gift | quà ngoài |
| exp_date, lot_code | tóm tắt; chi tiết ở `pos_order_line_lots` |
| einvoice_excluded | bị đưa sang bill Z hoặc bỏ khai |
| note, meta jsonb | |

### `pos_order_line_lots`
`(line_id, lot_code, lot_ref, qty_base)`: các mã định danh / lô đã bán, thay cho JSON `list_product_lots`. `lot_ref` là id lô bên nhóm A.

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

Khi intent `expired` / `cancelled`, job `qr.expire` nhả tồn của đơn (`stock_status` → `released`).

## 2. Hoàn hàng và đổi trả

### `pos_returns`
- `id uuid, code (26001.B00001), branch_id, original_order_id, kind (plain / exchange), reason, status, total_refund, refund_method, refund_paid, partner_id, buyer_snapshot`
- `stock_status, stock_ref`: nhập lại tồn do bên giữ tồn làm, giống đơn bán
- `einvoice_adjust_status`, `accounting_event_id (sale_return)`, `exchange_order_id`, `version`, `legacy_ref`

### `pos_return_lines`
- `id, return_id, original_line_id, sku, qty_base, unit_*`
- tiền và thuế **tính theo dòng gốc**
- `lots`

Ràng buộc nghiệp vụ, kiểm ở service:
- `Σ qty hoàn ≤ qty bán` của mỗi dòng gốc;
- hạn hoàn 3 ngày (cấu hình theo tenant);
- hoàn kiểu "plain" cần quyền `pos:return-plain`.

## 3. Khách hàng (đề xuất, chờ Q17)

Ai giữ hồ sơ khách là câu hỏi mở ([10](10-cau-hoi-mo.md) Q17). Đề xuất nếu khách về PG:

**Dùng lại `partners`** của kế toán (kind = customer, `code` = SĐT, đã có index theo mobile / phone / tax_code). Phần riêng của POS:

### `pos_customer_profiles`
- `partner_id PK, baby_birthdate, note, first_branch_id, first_purchase_at, last_purchase_at, order_count, total_spent`
- `wp_user_id` (nếu còn cần), `htsoft_khid`, `legacy_refs jsonb` (danh sách `{blog_id, person_id}` đã gộp)

Các chỉ số tích luỹ do job cập nhật.

Hệ quả:
- **"Tra cứu lịch sử toàn quốc" chỉ còn là một query** trên `pos_orders` theo `partner_id`. Không cần `global_customer_directory` và snapshot đơn chép sang nữa. Phía WP, `TGS_Global_Customer_History` vẫn được endpoint mirror gọi (D17), để màn cũ chạy tiếp.
- Khách lẻ = `partner_id` null, map sang `KHACH-LE` khi sinh chứng từ (giống `document.service.ts` L48).
- Mirror cần `local_ledger_person_id` của từng blog. Id này lưu ở `pos_ledger_map` (entity `person`).

## 4. Tiền và ca

| Bảng | Ghi chú |
|---|---|
| `pos_cash_entries` | Thay `local_cash_fund_entry`: `type (fund_in, leftover, other_in, bank_deposit, other_out), amount (bội số 1.000), business_date, note, ref`. Sổ quỹ theo ngày = TM bán + thu + chi + hoàn + nộp NH + bút toán tay (view). Có mirror sang `local_cash_fund_entry` (D17) |
| Chuyển tiền | **Đã có** trong kế toán (`cash_transfer` + `cash_transfer_confirmations`). Module `pos/cash` thêm endpoint lập phiếu trực tiếp, không qua `wp_global_cash_transfer` (D16) |
| `pos_shifts` | Ca: `id, branch_id, user_id, opened_at, closed_at, close_mode (normal / forced), unsent_einvoices jsonb, stock_export_file`. Thay hành động "Chốt ca" chỉ ghi sự kiện như hiện nay. File Excel tồn cuối ca lấy từ nhóm A |

## 5. Số phiếu

### `pos_sequences`
- `(tenant_id, branch_id, kind, period) PK, next_value, format, updated_at`
- `kind` gồm: `sale`, `sale_z`, `return`, `return_z`, `receipt`, `payment`. Số phiếu kho (`transfer`, `adjust`) do bên giữ tồn cấp.
- Cấp số bằng `UPDATE … SET next_value = next_value + n RETURNING`.

### `pos_sequence_reservations`
- `(branch_id, kind, code_from, code_to, device_id, reserved_at, expires_at, used_count, abandoned_at)`
- Thay `prefetchedSaleCodes` và option `resv_option`.
- **Chấp nhận nhảy số** ([04](04-kien-truc-dich.md) §5): số trong dải đã hết hạn mà chưa dùng thì bỏ, ghi `abandoned_at` để giải trình. Không có job trả số về.

**Định dạng mã:** giữ nguyên hai chế độ `bt` / `htsoft` theo chi nhánh (`docs/ma-phieu-hai-che-do.md`), tối đa 12 ký tự, bill Z = mã + `Z`.

**Lúc chuyển shop sang bản mới:** khởi tạo `next_value` từ option `tgs_pos_sale_seq` của blog đó. Từ lúc ấy, WP **không được cấp số nữa** (hàng rào ghi, D17).

## 6. Cấu hình, phiên, hàng đợi, nhật ký

| Bảng | Ghi chú |
|---|---|
| `pos_branch_settings` | `branch_id PK`, jsonb: thông tin in bill (tên, SĐT, giờ, logo), theme, QR shop (ảnh, ngân hàng, STK, trạng thái duyệt), ký hiệu hoá đơn (thay `1C26MPT` viết cứng), min sale total, khung giờ bán, mã shop, chế độ mã phiếu, kệ kiểm kho |
| `pos_devices` | `id, branch_id, name, platform, registered_by, last_seen_at, revoked_at` |
| `pos_sessions` | refresh token hash, `user_id, branch_id, device_id, expires_at, revoked_at` |
| `pos_idempotency` | `key PK, user_id, route, request_hash, status (in_progress / done), response jsonb, created_at`. Chỉ lưu `response` khi đã `done` với kết quả thành công hoặc lỗi nghiệp vụ cuối cùng. Lỗi tạm (5xx, timeout) thì xoá dòng để client thử lại. TTL 48 giờ. Quy tắc trả lời: [04](04-kien-truc-dich.md) §5 |
| `pos_outbox` | `id, topic, aggregate_id, seq, payload, status, attempts, next_run_at, last_error`. Job cùng `aggregate_id` (cùng đơn) chạy theo `seq`, để `ledger.mirror` luôn đi trước `einvoice.issue` |
| `pos_audit_log` | Nhật ký thay đổi chứng từ của module `pos`: ai, lúc nào, trước / sau |
| `pos_activity_events` | thay JSONL `activities_log`: `ts, branch_id, user_id, action, device, detail jsonb`. Partition theo tháng |
| `pos_einvoices` | thay `local_viettel_invoice` nếu port HĐĐT (Q3): `order_id / return_id, kind (issue / adjust / replace), provider, serial, form, invoice_no, status, transaction_uuid, request / response log, buyer jsonb, issued_at`. Khi phát hành xong thì cập nhật `accounting_events.payload.invoice` (version mới) để kế toán có số hoá đơn |

## 7. Bản sao `local_ledger` (D17)

### `pos_ledger_map`
| Cột | Ghi chú |
|---|---|
| entity_type, entity_id | `order`, `order_z`, `payment`, `return`, `cash_entry`, `person` + uuid / id bên PG |
| blog_id | site nhận bản sao |
| ledger_table, ledger_id | ví dụ `local_ledger` / `12345`, do WP trả về sau lần ghi đầu |
| legacy_code | số phiếu trong `local_ledger` (bằng `code` ở PG) |
| mirrored_version | `version` của bản ghi PG đã sang WP |
| status | `pending`, `ok`, `failed` |
| last_error, mirrored_at | |

PK `(entity_type, entity_id, blog_id, ledger_table)`.

- Mỗi lần gửi mang **snapshot đầy đủ** của chứng từ, không gửi phần thay đổi. WP upsert theo `legacy_ref = {source: 'pos', id: <uuid>}`, rồi trả `ledger_id` về.
- Job `ledger.reconcile` so `mirrored_version` với `version` hiện tại. Thấp hơn hoặc `failed` thì đẩy lại.
- **Quay lui** về bản WP cũ: map cho biết từng chứng từ đang nằm ở dòng nào trong `local_ledger`, nên chỉ cần tắt cờ `react` là WP đọc / ghi tiếp như trước ([09](09-migration-va-lo-trinh.md)).

## 8. Ánh xạ hai chiều `local_ledger` ↔ PG

Bảng dưới dùng cho cả hai chiều:
- **PG → WP:** bản sao đang chạy (D17);
- **WP → PG:** nhập lịch sử khi chuyển shop ([09](09-migration-va-lo-trinh.md)).

Hai chiều dùng **chung một bộ code ánh xạ** trong `modules/pos/mirror/` và có test khứ hồi: PG → WP → PG phải ra đúng bản ghi ban đầu.

| Cũ (`wp_{n}_…`) | Mới | Chiều mirror ghi gì |
|---|---|---|
| `local_ledger` loại 10 + meta | `pos_orders` (bill Z → `kind=sale_z`, `parent_id`) | phiếu bán + meta như POS cũ ghi |
| `local_ledger` loại 2 + `local_ledger_item` loại 2 | `pos_order_lines` | phiếu xuất + item, **để công thức tồn cũ vẫn đúng**. Ở [K] thì đây chỉ là bản sao cho báo cáo; ở [W] thì `tgs_shop_management` có thể đang tính tồn từ chính các dòng này. Việc trừ tồn ở [W] phải được thống nhất với bên giữ tồn để không trừ hai lần ([08](08-tich-hop-wordpress-va-cache.md)) |
| loại 7 (cha = bán) | `pos_payments direction=in` | phiếu thu |
| loại 8 (cha = hoàn) | `pos_payments direction=out` | phiếu chi |
| loại 11 + item loại 3 | `pos_returns` + `pos_return_lines` | phiếu hoàn + phiếu nhập lại |
| `local_ledger_person` | `partners` + `pos_customer_profiles` (Q17) | upsert theo SĐT trong từng blog |
| `local_cash_fund_entry` | `pos_cash_entries` | có |
| `local_viettel_invoice` | `pos_einvoices` (nếu port, Q3) | nếu còn dùng plugin Viettel thì plugin tự ghi |
| `wp_global_cash_transfer` | `accounting_events (cash_transfer)` (đã đẩy rồi) + liên kết | không (kế toán đã có) |
| options `tgs_pos_*_seq` | `pos_sequences` | không; WP không cấp số nữa |
| JSONL activities | `pos_activity_events` (chỉ nhập 90 ngày gần nhất) | không |
| `wp_tgs_pos_site_permissions` | `user_branches` | không |
| `global_shop_qr`, `tgs_shop_*`, theme, kệ | `pos_branch_settings` | không |
| loại 1 / 5 / 6 / 12-15 / 21, phiếu cân, `wp_global_transfer` | không thuộc module `pos`: bên giữ tồn (D16, [14](14-phu-luc-cho-nguon-nhom-a.md)) | — |

Tiền khi nhập lịch sử: theo [09](09-migration-va-lo-trinh.md) §1, đối chiếu tổng theo ngày / shop với `tgs-bc-tk` và với `accounting_events` mà bridge đã đẩy.
