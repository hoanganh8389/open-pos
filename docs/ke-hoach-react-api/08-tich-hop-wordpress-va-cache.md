# 08. Tích hợp WordPress, đồng bộ danh mục và cache

## 1. Sau khi chuyển, WordPress còn làm gì

| WP vẫn giữ | Ghi chú |
|---|---|
| Đăng nhập, user, multisite (92 site) | Cấp vé SSO cho SPA ([04](04-kien-truc-dich.md) §3) |
| **Nguồn gốc danh mục**: `global_product_*`, bảng giá HTsoft, chính sách bán hàng, cây danh mục, nhóm chiến lược, vật tư, dưới 24 tháng, tồn max | Đẩy sang PG qua `/pos/sync/*` (§2) |
| Sinh lô / mã định danh (`global_product_lots`) | PG nắm trạng thái lô sau khi bán |
| Nội dung đào tạo, trang hướng dẫn | |
| Đăng ký tồn max (`stock-max`) | Đến giai đoạn 7 |
| Cache các số liệu đọc từ API cho plugin WP khác | §4 |

| WP **thôi** làm | Thay bằng |
|---|---|
| Ghi `local_ledger*` cho shop đã chuyển | API `pos` |
| Bộ đếm số phiếu trong options | `pos_sequences` |
| `wp_global_transfer`, `global_po_adjustment`, `global_cash_transfer`, `local_cash_fund_entry` (shop đã chuyển) | `pos_transfers`, `pos_stock_requests`, `pos_stock_adjustments`, `cash_transfer`, `pos_cash_entries` |
| ~150 action `admin-ajax` của tgs_pos | REST `/api/v1/pos/*` |
| `TTCK_API` lưu payload đơn chờ QR | `pos_payment_intents` |
| `wp_tgs_pos_site_permissions` | `user_branches` |

## 2. Đồng bộ danh mục WP → PG (⚠ ngoài phạm vi POS từ D10)

> **Cập nhật 23/10/2026:**
> - Giá, tồn, danh mục, khuyến mãi do **API kế toán cung cấp** (D10); kế toán tự trừ tồn (D11). Đội POS **không** làm phần đồng bộ dưới đây.
> - Bên kế toán quyết định lấy nguồn ở đâu: tự quản lý, hoặc dùng lại cơ chế mô tả ở mục này. Mục này giữ lại làm tài liệu tham khảo cho họ.
> - Trong lúc chờ, POS dùng 🧪 FAKE API ([13](13-fake-api.md)).
> - Các engine ở §3 (khuyến mãi, giá, Material Policy) cũng thuộc bên cung cấp `/pos/pricing/quote`, tức bên kế toán.

**Cơ chế** (đặt trong `tgs_accounting_bridge`, vốn đã có client API, cấu hình, khoá API và cron):

1. **Theo sự kiện.**
   - Đã có action `tgs_cache_table_changed` / `tgs_cache_invalidate`, bắn ra khi bảng global đổi.
   - Thêm listener: ghi id thay đổi vào bảng hàng đợi `wp_tgs_acc_catalog_queue`.
   - Cron mỗi phút gom lô (≤ 2.000) rồi gọi `PUT /pos/sync/<entity>`.
2. **Đối chiếu định kỳ.**
   - Hằng đêm: lấy `GET /pos/sync/state` (row_count + checksum theo entity, theo khoảng id).
   - So với WP, khoảng nào lệch thì đẩy lại khoảng đó.
   - Đây là lưới an toàn khi có chỗ ghi thẳng SQL mà không bắn hook.
3. **Đẩy lần đầu:** công cụ dòng lệnh `tools/day-danh-muc-pos.php`, theo mẫu `tools/day-ke-toan.php`.

**API phía nhận:**
- Upsert theo khoá tự nhiên: `product_id` / sku, `(price_list, product, unit)`, `policy_id`…
- Tăng `catalog.version`, phát SSE `catalog.version` / `price.changed`.
- Cập nhật luôn `products` của kế toán (sku, tên, thuế, nhóm hạch toán) để chứng từ không phải `ensureProducts`.

**Độ trễ chấp nhận được:** giá và khuyến mãi ≤ 1-2 phút sau khi sửa ở WP.

**Cổng chặn:** khi chốt đơn, API luôn tính lại theo bản PG. Nếu WP vừa đổi giá mà chưa sang PG thì bán theo giá cũ, giống cách cache `global.price` đang làm hiện nay.

## 3. Engine phụ thuộc PHP

| Engine | Hiện trạng | Kế hoạch (chi tiết lựa chọn ở [10](10-cau-hoi-mo.md)) |
|---|---|---|
| **Khuyến mãi** `tgs_selling_policy` | `class-selling-policy-engine.php` 3.350 dòng PHP + `pos-promotion.js` 224KB phía client. Có khoảng 12 loại: buy_x_get_y, buy_any_lowest_gift, buy_product_get_product, gift_by_amount, grand_opening, birthday, points_redemption, order_total_gift, loyalty_points, fixed_price, percent_discount, batch_price. Engine đọc `local_ledger_person` để ra `user_wp_id` (sinh nhật, điểm) | Q1. Đề xuất: **port sang TS trong `pos-core`**, chạy cả client lẫn server. Trong lúc port, API gọi WP `POST /wp-json/tgs-pos/v1/promotions/evaluate` (HMAC) để tính |
| **Hoá đơn điện tử** `tgs-viettel-invoice` | Nghe `tgs_sale_completed` / `tgs_pos_return_committed`, đọc `local_ledger*`, có khoảng 20 AJAX | Q3. Đề xuất: port sang module `pos/einvoice` + worker. Trong lúc port, WP plugin đọc đơn qua `GET /pos/orders/:id` thay cho đọc `local_ledger` |
| **QR VietinBank** `thanh-toan-chuyen-khoan` | `TTCK_API` (tạo / huỷ / thay payment, set / get payload), `TTCK_VietinBank_API` (tra GD) | Q2. Đề xuất: port phần tạo QR + tra GD sang `pos/payments`, nhận webhook ngân hàng nếu có |
| **Loyalty** `tgs_loyalty_points` | POS chỉ xem trước điểm và đọc số dư; **chưa rõ ai cộng điểm thật** | Q5 |
| **Material Policy**, Sale Guard, Unit Normalizer, giá (`class-tgs-pos-price-list.php`) | PHP trong tgs_pos | Port sang TS (logic nhỏ, đã có tài liệu `GIA_VA_DON_VI_TINH.md`) |

## 4. Plugin WP khác đang đọc `local_ledger*`

Kết quả grep ngày 23/10/2026: số file PHP có nhắc `local_ledger`, theo từng plugin.

| Plugin | Số file | Dùng làm gì | Xử lý khi shop đã chuyển |
|---|---|---|---|
| `tgs_shop_management` | 95 | Schema; màn quản trị phiếu nhập / xuất / kiểm kê / mua hàng; chuyển kho global; khoá sổ; lịch sử khách toàn quốc; API sales | **Lớn nhất.** Tách theo màn: màn nào ghi phiếu cho shop thì chặn với shop đã chuyển (§5); phiếu nhập mua / trả NCC xem Q6 |
| `tgs-shop-report` | 42 | Báo cáo shop | Đọc API (+ cache) hoặc bỏ nếu trùng báo cáo POS mới |
| `tgs_purchase_management`, `tgs_purchase_blueprint` | 11 + 3 | Mua hàng, nhập kho | Q6 |
| `tgs-pos-sync`, `tgs-hub-api` | 10 + 6 | Đồng bộ offline / Hub cũ | **Bỏ** |
| `tgs_rollup_analytics`, `tgs_json_rollup` | 7 + 4 | Gộp số liệu | Đọc từ API / view PG (hoặc bỏ) |
| `tgs_selling_policy` | 6 | Engine (tra `user_wp_id`), báo cáo đối soát KM | Engine: Q1. Báo cáo: đọc API |
| `tgs_email_report` | 5 | Email báo cáo | Đọc `/pos/reports/*` qua client PHP có cache |
| `tgs_accounting_bridge` | 5 | Bắt ghi `local_ledger`, đẩy chứng từ | Shop đã chuyển không còn ghi nên không phát sinh. Vẫn giữ cho shop chưa chuyển và cho phiếu WP còn lại |
| `tgs-viettel-invoice` | 5 | Hoá đơn | Q3 |
| `tgs-bc-tk` | 3 | BC thuế, `vat_rows_for_export` | Đọc API |
| `tgs_cache` | 3 | Hook xoá cache | Giữ |
| `tra-cuu-hoa-don-dien-tu` | 2 | Tra cứu HĐĐT công khai | Đọc `pos_einvoices` qua API |
| `tgs_outbound_scan_check` | 2 | Kiểm hàng xuất | Đọc API |
| `tgs_money_voucher` | 2 | Chuyển quỹ cũ | Bỏ (đã thay bằng `cash_transfer`) |
| `tgs_htsoft_agent`, `tgs_htsoft_api`, `tgs_htsoft_danhmuc` | 2 + 1 + 1 | HTsoft (đã ngừng) | Bỏ |
| `tgs_backup_restore` | 2 | Sao lưu | Thêm sao lưu PG (đã có `scripts/sao-luu.sh`) |
| `tgs_loyalty_points`, `tgs_product_identifier` | 1 + 1 | | Q5; đọc API |

**Hook POS bắn ra và bên nghe:**

| Hook | Bên nghe | Thay bằng |
|---|---|---|
| `tgs_after_order_create` | `tgs-pos-sync`, `tgs_htsoft_agent` | Bỏ |
| `tgs_sale_completed` | `tgs-viettel-invoice`, `TGS_Global_Customer_History`, `class-tgs-api-sales` | Job `einvoice.issue`; lịch sử khách nằm sẵn trong `pos_orders`; webhook `order.created` |
| `tgs_pos_return_committed` | `TGS_POS_Return_Payment`, `tgs-viettel-invoice` | Xử lý trong transaction hoàn + job `einvoice.adjust` |
| `tgs_pos_credit_sale_written`, `tgs_pos_qr_manual_confirmed`, `tgs_pos_shift_close_forced`, `tgs_pos_sale_blocked`, `tgs_pos_sale_bill_finalized` | `tgs_audit_log` | `pos_audit_log` |
| `tgs_global_transfer_changed` | bridge | `pos_transfers` sinh chứng từ trực tiếp |

**Webhook từ API về WP** (nếu vẫn có plugin WP cần biết):
- Gọi `POST /wp-json/tgs-pos/v1/webhook`, ký HMAC, body `{event, branch, id, at}`.
- Phía WP: xoá cache, rồi `do_action('tgs_pos_api_event', $event, $payload)` cho plugin nào muốn nghe.
- **Không** tái tạo `tgs_sale_completed` với dữ liệu kiểu `local_ledger`: tránh để plugin cũ âm thầm chạy sai.

## 5. Hàng rào "chỉ ghi một nơi"

Với shop có `tgs_pos_engine = react`:
1. **Chặn ghi.**
   - Thêm filter `query` (giống cơ chế của bridge) trong `tgs_pos`: chặn mọi `INSERT / UPDATE` vào `wp_{n}_local_ledger*` của blog đó, trả lỗi và ghi log `tgs_pos_write_fence`.
   - Ngoại lệ: script migrate, có cờ riêng.
   - Đây là cách bảo đảm không còn dữ liệu nằm ở hai nơi.
2. **Đóng AJAX cũ.** Các action AJAX ghi của tgs_pos trả `{success:false, code:'moved_to_api'}` với shop đó.
3. **Chuyển trang.** Trang `pos-*` cũ chuyển hướng 302 sang route React tương ứng.
4. **Bridge.** Thêm điều kiện bỏ qua blog đã chuyển, phòng trường hợp lọt.

## 6. Cache phía WordPress

- Client PHP dùng chung `TGS_POS_Api` (đặt trong `tgs_accounting_bridge`, cạnh `TGS_Acc_Api_Client`):
  - `get($path, $query, $ttl)` dùng `tgs_cache_remember` (Redis 7.4 đang có trên web .106);
  - khoá cache theo `branch + path + hash(query)`;
  - xoá theo nhóm khi nhận webhook.
- **TTL gợi ý:**

  | Dữ liệu | TTL |
  |---|---|
  | Báo cáo trong ngày | 60 giây |
  | Báo cáo ngày đã qua | 1 giờ |
  | Danh mục cấu hình | 10 phút |

- **Không bao giờ** dùng cache phía WP cho quyết định ghi (tồn, tiền, số phiếu).
- Nếu cần, WP lưu bản sao **chỉ đọc** một vài số tổng hợp theo ngày (doanh thu shop / ngày) cho dashboard network. Đây là cache có thể dựng lại, không phải nguồn dữ liệu.

## 7. Số phận `tgs_accounting_bridge`

| Phần | Sau khi chuyển hết |
|---|---|
| Bắt `query` + mapper `sale` / `sale_return` / `customer_payment` | Không còn dùng cho shop. Giữ cho các phiếu WP còn lại (Q6) cho tới khi chuyển hết |
| `cash_transfer` | Chuyển sang `pos/cash` |
| SSO nhúng kế toán vào WP admin | Giữ, mở rộng thêm cho POS |
| Gate kéo `tgs-acc/v1/pending` (sổ thuế `consumer=tax`) | Sổ thuế là bản cài riêng (`BOOK_MODE=tax`). Đơn POS cần sang sổ thuế bằng job API → API (Q7) |
| Cấu hình API URL / key, client | Dùng lại cho đồng bộ danh mục và client `TGS_POS_Api` |
