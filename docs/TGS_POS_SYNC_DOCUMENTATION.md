# TGS POS SYNC - DOCUMENTATION

> Hệ thống đồng bộ POS Local-First  
> Phiên bản: 1.0 | 2026-07-01

---

## KIẾN TRÚC

**Local-First (Offline-First):**
- POS hoạt động offline hoàn toàn
- Đồng bộ khi có mạng
- Hub = WordPress Multisite (650 blogs, 1 blog = 1 shop)
- Local = Docker POS terminal

**Sync Pattern:**
- **Pull:** Hub → Local (GLOBAL data: products, categories, policies)
- **Push:** Local → Hub (LOCAL data: orders, customers)
- **Incremental:** Chỉ sync thay đổi mới (dựa vào `updated_at`, `deleted_at`)
- **Cursor pagination:** 500 records/batch

---

## CÀI ĐẶT

### 1. Quét QR Code
- Hub tạo QR Code chứa: `hub_url`, `setup_token`, `blog_id`, `store_id`
- Local quét QR → đăng ký với Hub → nhận `client_token`

### 2. Tạo bảng (Schema)
- Trang **"Cấu trúc Schema"** → Check/tạo tables
- Bảng GLOBAL: `wp_global_product_name`, `wp_global_product_cat`, `wp_global_selling_policy`, `wp_global_product_lots`, `wp_global_supplier`
- Bảng LOCAL: `wp_local_ledger`, `wp_local_ledger_item`, `wp_local_ledger_meta`, `wp_local_ledger_person`

### 3. Pull data lần đầu
- Trang **"Pull Full Sync"** → Pull toàn bộ products/categories từ Hub
- Có progress bar: "Batch 1/10... 50%... Done!"

---

## SỬ DỤNG HÀNG NGÀY

### Trang "Trạng thái Sync"

**3 buttons:**
1. **Push lên Hub** - Push orders/customers từ outbox
2. **Pull từ Hub** - Pull products/categories mới (incremental)
3. **Push + Pull** - Chạy cả 2 liên tiếp

**Thống kê:**
- Outbox (Local→Hub): Events chờ push
- Data Hub (GLOBAL): Products, Categories đã pull về
- Data Shop: Orders, Customers (kể cả offline và online)

**Cron tự động:**
- Push: Mỗi 5 phút (khi có người dùng website)
- Pull: Mỗi 10 phút

---

## PUSH (Local → Hub)

**Khi nào push:**
- Plugin `tgs_pos` tạo đơn hàng → hook `do_action('tgs_after_order_create')` → log vào `wp_tgs_sync_outbox`
- Cron hoặc manual push → gửi lên Hub

**Outbox table:**
```sql
wp_tgs_sync_outbox:
  - event_id, transaction_id, table_name, operation, data
  - status: pending → sent → acked
```

**Flow:**
1. Tạo order → 3-4 events (ledger, items, meta) vào outbox
2. Push → gửi lên Hub `/wp-json/tgs-hub/v1/sync/push`
3. Hub ACK → Local đổi status = `acked`

---

## PULL (Hub → Local)

**Khi nào pull:**
- Manual: Button "Pull từ Hub"
- Auto: Cron mỗi 10 phút

**Flow:**
1. Local gửi `since=last_pull_time`
2. Hub trả products có `updated_at` > `since`
3. Local UPSERT trực tiếp vào `wp_global_product_name` (không qua inbox)
4. Update watermark = max(`updated_at`) từ data vừa pull

**Incremental sync:**
- Chỉ pull thay đổi mới
- Watermark lưu ở: `wp_options: tgs_pos_last_pull_global_data_at`

---

## CONFIG

**Lưu trong `wp_options`:**
- `tgs_pos_hub_url` - Hub URL
- `tgs_pos_client_token` - Token xác thực
- `tgs_pos_blog_id` - Blog ID trên Hub
- `tgs_pos_store_id` - Store ID
- `tgs_pos_is_registered` - Đã kết nối (1/0)
- `tgs_pos_last_pull_global_data_at` - Watermark pull
- `tgs_pos_last_push_at` - Timestamp push cuối

---

## TROUBLESHOOTING

**Pull không có data mới:**
- Check Hub có data không: `SELECT * FROM wp_global_product_name WHERE updated_at > 'xxx'`
- Reset watermark: `DELETE FROM wp_options WHERE option_name = 'tgs_pos_last_pull_global_data_at'`

**Push không lên Hub:**
- Check outbox: `SELECT * FROM wp_tgs_sync_outbox WHERE status = 'pending'`
- Check config: `SELECT * FROM wp_options WHERE option_name LIKE 'tgs_pos_%'`

**Cron không chạy:**
- Cần có traffic (page load) để WordPress cron kích hoạt
- Hoặc dùng real Linux cron: `*/5 * * * * curl http://localhost/wp-cron.php`

---

**End of Documentation**
