# 14. Phụ lục: gợi ý cho bên cung cấp nhóm A

File này dành cho bên sẽ cung cấp **danh mục, giá, tồn, lô / HSD, định nghĩa khuyến mãi và phiếu kho** (D10, D16). Bên đó là tgs-ketoan (nhánh **[K]**) hay `tgs_shop_management` (nhánh **[W]**) thì chưa chốt (D13).

Đây chỉ là **gợi ý**. POS chỉ ràng buộc ở hai chỗ:
- §1: dữ liệu POS cần đọc, đúng hợp đồng [06](06-hop-dong-api.md);
- §2: các lệnh về tồn mà module `pos` cần gọi.

Phần còn lại (§3-§6) gom từ bản trước của 05 §4-§5-§8, 06 §2.14, 08 §2 và 09 §1 (bước 3, 8, 9), để bên cung cấp tham khảo.

## 1. POS cần đọc gì

Endpoint client gọi nằm ở [06](06-hop-dong-api.md), các mục có ký hiệu Ⓐ. Module `pos` chuyển tiếp sang bên cung cấp qua adapter `source-a`, nên bên cung cấp có thể đặt tên endpoint của mình khác đi, miễn là đủ dữ liệu:

| Dữ liệu | Trường tối thiểu | Ghi chú |
|---|---|---|
| Sản phẩm | `product_id, sku, name, alias, barcode_main, barcodes[], base_unit, category_path, htsoft_type, is_tracking, has_hsd_children, parent_product_id, tax_code, is_kct, is_under24, image_url, is_active, updated_at` | Có delta theo `updated_at` + tombstone, để client chỉ tải phần đổi |
| ĐVT | `product_id, unit_name, ratio, is_default_sale` | |
| Giá | giá theo ĐVT theo bảng giá của chi nhánh, `pricing_rules_version` | |
| Danh mục, nhóm chiến lược | cây | |
| Lô / mã định danh / HSD con | `lot_ref, lot_code, product_id, exp_date, status, warehouse` | |
| Tồn | `sku, available, reserved, updated_at` theo kho của chi nhánh | |
| Định nghĩa khuyến mãi | loại, điều kiện, lịch (ngày / giờ / thứ), chi nhánh, nhóm quà, trần quà, áp dụng đồng thời, `version` | **Định nghĩa**, không phải kết quả tính (D14). Engine ở `@tgs/pos-core` |
| Material Policy, SKU dưới 24 tháng, tồn max | danh sách | Dùng cho kiểm giỏ và báo cáo |
| Sự kiện | `stock.changed {skus}`, `price.changed`, `catalog.version`, `promotions.version` | Webhook vào module `pos` hoặc để module `pos` poll |

**Độ trễ chấp nhận được:** giá và khuyến mãi ≤ 1-2 phút sau khi sửa. Khi chốt đơn, module `pos` luôn lấy bản mới nhất mà nguồn trả về.

## 2. Lệnh về tồn mà module `pos` cần

Mọi lệnh **idempotent theo `ref`** (id đơn / phiếu hoàn của PG). Gọi lại cùng `ref` thì trả kết quả cũ.

| Lệnh | Khi nào | Hành vi |
|---|---|---|
| `reserve {ref, warehouse, lines[{sku, qty_base, lot_refs?}], ttl}` | [W] lúc chốt đơn; cả hai nhánh: đơn QR `awaiting_payment` | Đủ tồn thì giữ chỗ, trả `reservation_id`. Thiếu thì trả danh sách `{sku, available}` (module `pos` đổi thành `409 OUT_OF_STOCK`) |
| `extend {ref, ttl}` | QR tạo mã mới; mirror trễ | Gia hạn giữ chỗ |
| `release {ref}` | Huỷ đơn QR, QR hết hạn, lỗi khi ghi đơn | Nhả giữ chỗ |
| `commit {ref, lines}` | [K] trong transaction chốt đơn; [W] do bản sao làm (§5) | Trừ tồn thật, ghi sổ kho, cập nhật trạng thái lô |
| `return_in {ref, original_ref, lines}` | Hoàn hàng | Cộng lại tồn |
| `commit_offline {ref, lines}` | Đơn offline đồng bộ lên (GĐ8) | Trừ kể cả khi âm, đánh dấu `oversold` (Q19) |

[K] Các lệnh là hàm nội bộ, chạy trong cùng transaction với đơn. [W] Các lệnh là REST trên WP, ký HMAC như endpoint mirror ([08](08-tich-hop-wordpress-va-cache.md) §3.2).

## 3. [K] Đồng bộ danh mục WP → PG (nếu danh mục vẫn quản lý ở WP)

Chỉ cần nếu chọn nhánh K mà việc tạo / sửa SP, giá, chính sách bán hàng vẫn làm ở WP.

**Cơ chế** (đặt trong `tgs_accounting_bridge`, vốn đã có client API, cấu hình, khoá API và cron):

1. **Theo sự kiện.**
   - Đã có action `tgs_cache_table_changed` / `tgs_cache_invalidate`, bắn ra khi bảng global đổi.
   - Thêm listener: ghi id thay đổi vào bảng hàng đợi `wp_tgs_acc_catalog_queue`.
   - Cron mỗi phút gom lô (≤ 2.000) rồi gọi API nhận đồng bộ.
2. **Đối chiếu định kỳ.**
   - Hằng đêm: lấy row_count + checksum theo entity, theo khoảng id.
   - So với WP, khoảng nào lệch thì đẩy lại khoảng đó.
   - Đây là lưới an toàn khi có chỗ ghi thẳng SQL mà không bắn hook.
3. **Đẩy lần đầu:** công cụ dòng lệnh `tools/day-danh-muc-pos.php`, theo mẫu `tools/day-ke-toan.php`.

**API nhận** (khoá API scope `catalog:sync`):

| Method | Path | Mô tả |
|---|---|---|
| PUT | `/catalog/sync/products` (≤ 2.000 / lô) | upsert SP + ĐVT + barcode |
| PUT | `/catalog/sync/price-lists` | |
| PUT | `/catalog/sync/promotions` | snapshot chính sách bán hàng |
| PUT | `/catalog/sync/lots` | |
| PUT | `/catalog/sync/categories`, `/strategic-groups`, `/material-policy`, `/stock-max`, `/under24` | |
| GET | `/catalog/sync/state` | cursor và checksum từng entity, để WP biết cần đẩy lại gì |

Phía nhận upsert theo khoá tự nhiên (`product_id` / sku, `(price_list, product, unit)`, `policy_id`…), tăng `catalog.version`, phát sự kiện, và cập nhật luôn `products` của kế toán (sku, tên, thuế, nhóm hạch toán) để chứng từ không phải `ensureProducts`.

## 4. [K] Gợi ý bảng PG

### 4.1 Danh mục

| Bảng | Nguồn WP | Cột chính |
|---|---|---|
| `catalog_products` | `global_product_name` | như §1 |
| `catalog_product_units` | `global_htsoft_stock_convert` / `unit_base` | `product_id, unit_name, ratio, is_default_sale` |
| `catalog_price_lists`, `…_items`, `…_branches` | `global_htsoft_price_list(_blog)` | Giá theo ĐVT, kèm `PRICING_RULES_VERSION` |
| `catalog_categories` | `global_product_cat` | cây |
| `catalog_promotions` | `global_selling_policy` | Snapshot JSON từng chương trình |
| `catalog_material_policy` | `tgs_pos_material_*` | danh mục vật tư, SKU được bán lẻ, kế thừa theo cây site |
| `catalog_strategic_groups` | `global_sci`, `global_product_sci_mapping` | lọc báo cáo / dashboard |
| `catalog_stock_max` | `global_sku_stock_config` | tồn max |
| `catalog_under24_skus` | `global_milk_under24m` | |
| `catalog_sync_state` | — | `entity, last_cursor, last_full_sync_at, row_count, checksum` |

### 4.2 Tồn

| Bảng | Vai trò |
|---|---|
| `stock_moves` | **Sổ kho vận hành, append-only.** `id, tenant_id, warehouse_id, product_id, sku, lot_id null, qty_base (±), kind (sale, sale_return, transfer_out, transfer_in, adjust_out, adjust_in, stock_count, opening, migration), source_type, source_id, source_line_id, business_date, created_at`. Partition theo tháng |
| `stock_balances` | Số dư hiện tại `(warehouse_id, product_id) PK, qty_base, reserved_qty, updated_at, version`. Cập nhật trong cùng transaction với move. `SELECT … FOR UPDATE` theo thứ tự sku khi chốt đơn |
| `stock_reservations` | `ref, warehouse_id, product_id, qty_base, expires_at, status` (giữ chỗ cho đơn QR) |
| `stock_daily` | Ảnh chụp cuối ngày `(warehouse_id, product_id, date, qty_base)`, dùng cho "tồn đầu / tồn cuối" mà không phải cộng dồn từ đầu |
| `stock_lots` | Lô / mã định danh: `status` (available / sold / returned), `warehouse_id` hiện tại |

**Quan hệ với `inventory_movements` của kế toán:**
- `stock_moves` là **sổ vận hành tức thời**, ghi ngay khi chốt.
- `inventory_movements` vẫn chỉ ghi khi chứng từ được định khoản, phục vụ giá vốn và sổ kho kế toán.
- Có job đối chiếu hai sổ theo ngày / chi nhánh / SKU. Chênh lệch chỉ có thể là chứng từ chưa định khoản.

### 4.3 Phiếu kho (D16)

| Bảng | Thay cho | Ghi chú |
|---|---|---|
| `stock_transfers` + lines | `wp_global_transfer` | Một phiếu cho cả hai đầu: `from_warehouse, to_warehouse, status (draft, export_approved, in_transit, received, rejected, cancelled)`, ai duyệt và lúc nào. Duyệt xuất thì ghi move `transfer_out`; duyệt nhận thì ghi `transfer_in`. "Hàng đi đường" = đã xuất mà chưa nhận. Sinh chứng từ `transfer` |
| `stock_requests` + lines | `wp_global_po_adjustment` (intent `shop_transfer_to_shop`) | Đề nghị điều chuyển: pending / approved / rejected / cancelled / draft, `stock_at_create` |
| `stock_adjustments` + lines | `global_po_adjustment` (xuất ĐC) + phiếu xuất local | Lý do XSD1 / XMKT1…; tạo xong thì duyệt và trừ tồn ngay; kiểm Material Policy; sinh `stock_adjustment` |
| `stock_counts` + lines | phiếu cân hàng (recon) | Kiểm kê, cân hàng, kèm giải trình |
| `stock_audit_log` | JSONL `transfer` log | Nhật ký thay đổi chứng từ |

Phiếu kho cũng nên được **mirror sang `local_ledger`** cùng cơ chế với phiếu bán ([08](08-tich-hop-wordpress-va-cache.md) §3), để công thức tồn cũ và báo cáo WP vẫn đúng.

### 4.4 Giai đoạn chuyển tiếp

| Tình huống | Xử lý |
|---|---|
| **Chuyển kho** giữa shop đã chuyển và shop / kho chưa chuyển | Phiếu vẫn nằm ở `wp_global_transfer`. Hook `tgs_global_transfer_changed` (bridge đang nghe) đẩy phiếu sang PG → ghi `stock_moves` cho phía shop đã chuyển. **Chiều ngược lại:** shop đã chuyển duyệt nhận / xuất trên React → API gọi lại WP `TGS_Global_Transfer::approve_*` qua REST nội bộ |
| Chuyển kho khi cả hai đầu đã chuyển | `stock_transfers` là nguồn gốc |
| **Nhập mua, trả NCC, kiểm kê** do `tgs_shop_management` / `tgs_purchase_management` ghi | Q6. Tạm thời vẫn ghi ở WP; bridge đẩy chứng từ `purchase` / `purchase_return` / `stock_adjustment` → PG ghi `stock_moves` cho chi nhánh đã chuyển. Hàng rào ghi cho phép riêng các loại phiếu này cho tới khi chúng được chuyển |

### 4.5 Nhập dữ liệu ban đầu

| Bước | Nguồn | Đích |
|---|---|---|
| Danh mục | các bảng global | §4.1, chính là lần đẩy đầu của §3 |
| Kho | mọi item ảnh hưởng tồn (1, 2, 3, 5, 6, 21, cân hàng, fake) + `wp_global_transfer` | `stock_moves` (theo ngày gốc), `stock_transfers`; sau đó tính `stock_balances`, `stock_daily` |
| Lô | `global_product_lots` | `stock_lots` |
| Đề nghị / xuất ĐC | `global_po_adjustment*` | bảng tương ứng |

Đối chiếu: tồn theo SKU tại T phải bằng công thức cũ (`stock-report-service::local_qty_for_skus`) ([11](11-kiem-thu-doi-chieu.md) C6).

## 5. [W] Gợi ý cho `tgs_shop_management`

Tồn, danh mục, phiếu kho ở nguyên chỗ cũ. Việc phải làm thêm:

1. **REST API đọc** cho các mục §1, trên chính các bảng global và công thức tồn hiện có. Thêm cache Redis cho snapshot / delta catalog, vì 92 shop sẽ cùng tải.
2. **Bảng giữ chỗ** `wp_{n}_tgs_stock_reservations (ref, sku, qty_base, expires_at, status)`. Công thức "tồn có thể bán" = tồn hiện tại − tổng giữ chỗ còn hạn. Công thức này phải dùng ở **mọi** màn đang bán / xuất (kể cả màn WP cũ) để không bán vượt.
3. **REST lệnh** `reserve / extend / release / return_in / commit_offline` (§2), ký HMAC.
4. **Trừ tồn thật = bản sao ghi phiếu xuất.** Khi endpoint mirror ghi phiếu xuất (loại 2) của đơn, nó nhả giữ chỗ cùng `ref` **trong cùng transaction MySQL**. Như vậy không có lệnh `commit` riêng, và tồn không bị trừ hai lần ([08](08-tich-hop-wordpress-va-cache.md) §3.6).
5. **Sự kiện:** khi tồn / giá / KM đổi, gọi webhook vào module `pos` (`stock.changed`, …). Chưa làm được thì module `pos` poll.
6. **Khoá:** `reserve` khoá theo `(blog, sku)` (ví dụ `GET_LOCK` theo từng mã, không khoá cả shop) để hai máy không cùng giữ một đơn vị cuối cùng.

## 6. Việc của bên cung cấp, xếp theo mốc POS cần

| Mốc POS | Bên cung cấp cần có |
|---|---|
| GĐ1 (nền tảng) | §1 đọc: catalog snapshot / delta, danh mục, giá, tồn |
| GĐ2 (bán MVP) | §2 `reserve / release / commit / return_in`; định nghĩa KM loại đơn giản; lô / HSD |
| GĐ3 (bán đầy đủ) | Định nghĩa KM đủ 12 loại; sự kiện đổi tồn / giá |
| GĐ4 (thí điểm shop1) | Mọi thứ trên ở môi trường thật; báo cáo tồn / sổ kho / thẻ kho |
| GĐ5 (kho) | Phiếu kho (§4.3 hoặc REST trên màn cũ), chuyển tiếp (§4.4) |
| GĐ8 (offline) | `commit_offline`, cho phép tồn âm có đánh dấu |
