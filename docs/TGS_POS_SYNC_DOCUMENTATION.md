# TGS POS LOCAL-FIRST SYNC SYSTEM

> **Hệ thống đồng bộ POS Offline cho 650 cửa hàng**  
> Phiên bản: 3.0 | Cập nhật: 2026-07-01

---

## 📖 MỤC LỤC

1. [Tổng quan](#1-tổng-quan)
2. [Kiến trúc hệ thống](#2-kiến-trúc-hệ-thống)
3. [Plugin Hub API](#3-plugin-hub-api)
4. [Plugin POS Sync (Local)](#4-plugin-pos-sync-local)
5. [Luồng hoạt động](#5-luồng-hoạt-động)
6. [Deployment với Docker](#6-deployment-với-docker)
7. [Phát triển tiếp theo](#7-phát-triển-tiếp-theo)

---

## 1. TỔNG QUAN

### 1.1. Bối cảnh

**Hệ thống hiện tại:**
- WordPress Multisite: 650 sites (1 site = 1 cửa hàng)
- Plugin chính: `tgs_shop_management` (quản lý DB schema)
- Plugin POS: `tgs_pos` (bán hàng tại cửa hàng)
- Vấn đề: Tất cả plugin phụ thuộc `tgs_shop_management`

**Yêu cầu triển khai:**
- **Giai đoạn 1:** 70 cửa hàng Chi nhánh Phú Thọ
- Mỗi cửa hàng: 1 máy tính (4GB RAM)
- Runtime: Docker + Linux (không dùng LocalWP)
- **Offline-first:** Bán hàng khi mất mạng, sync khi có mạng

### 1.2. Giải pháp

**Local-First Architecture:**
```
┌─────────────────────────────────────────────────────────┐
│  HUB (Multisite WordPress)                              │
│  - 650 blogs (1 blog = 1 cửa hàng)                      │
│  - Plugin: tgs-hub-api (REST API)                       │
│  - Database: GLOBAL tables (chung) + LOCAL tables       │
└────────────────┬────────────────────────────────────────┘
                 │ HTTPS (REST API)
                 │ ↓ Pull schema & data
                 │ ↑ Push orders & transactions
┌────────────────┴────────────────────────────────────────┐
│  LOCAL POS (Docker + WordPress)                         │
│  - Plugin: tgs-pos-sync                                 │
│  - Database: Snapshot từ Hub + local transactions       │
│  - Bán hàng offline, sync khi có mạng                   │
└─────────────────────────────────────────────────────────┘
```

**Đặc điểm:**
- ✅ **Độc lập:** Không phụ thuộc `tgs_shop_management`
- ✅ **Offline-first:** Bán hàng khi mất mạng
- ✅ **Incremental sync:** Chỉ đồng bộ data mới/thay đổi
- ✅ **QR Code pairing:** Quét QR để kết nối Hub
- ✅ **Transaction safety:** Atomic commit/rollback
- ✅ **Conflict detection:** Timestamp-based, log conflicts

---

## 2. KIẾN TRÚC HỆ THỐNG

### 2.1. Database Structure

**GLOBAL Tables (dùng chung toàn hệ thống):**
```
wp_global_product_name          → Catalog sản phẩm
wp_global_product_cat           → Danh mục sản phẩm
wp_global_product_lots          → Lô hàng & HSD
wp_global_selling_policy        → Chính sách bán hàng
wp_global_selling_policy_items  → Chi tiết chính sách
wp_global_purchase_policy       → Chính sách mua hàng
wp_global_supplier              → Nhà cung cấp
```

**LOCAL Tables (riêng từng shop, có prefix `wp_{blog_id}_`):**
```
wp_2_local_ledger               → Phiếu chứng từ (đơn hàng, nhập/xuất)
wp_2_local_ledger_item          → Chi tiết items
wp_2_local_ledger_meta          → Metadata
wp_2_local_ledger_person        → Khách hàng & NCC
wp_2_local_viettel_invoice      → Hóa đơn Viettel
wp_2_local_viettel_invoice_log  → Log hóa đơn
wp_2_local_zns_log              → Log Zalo notification
wp_2_local_person_loyalty_logs  → Tích điểm
wp_2_local_htsoft_import_log    → Log import HTSoft
wp_2_global_loyalty_log         → Log loyalty (tên có "global" nhưng là LOCAL)
wp_2_global_loyalty_policy      → Policy loyalty
```

**Sync Tables (hỗ trợ đồng bộ):**
```
Hub:
  wp_tgs_hub_clients            → Danh sách 650 cửa hàng kết nối
  wp_tgs_sync_log               → Log mọi thao tác sync
  wp_tgs_sync_conflicts         → Log conflicts cần xử lý
  
Local:
  wp_tgs_sync_outbox            → Queue events chờ push lên Hub
  wp_options                    → Lưu watermark (last_pull_global_data_at, last_push_at)
```

**Lưu ý:** Local KHÔNG CÓ bảng `inbox` - Pull trực tiếp UPSERT vào bảng data (wp_global_product_name, etc.)

### 2.2. Cột bắt buộc cho Sync

**Mọi bảng cần sync phải có:**
```sql
updated_at DATETIME DEFAULT NULL    -- Timestamp cập nhật cuối
deleted_at DATETIME DEFAULT NULL    -- Soft delete timestamp
is_deleted TINYINT DEFAULT 0        -- Flag soft delete
```

**Lý do:**
- `updated_at`: Incremental sync (chỉ pull records thay đổi sau timestamp X)
- `deleted_at`: Soft delete (không hard delete, để Local biết record đã xóa)
- Không có 2 cột này → Chỉ có thể Full Sync (pull toàn bộ)

---

## 3. PLUGIN HUB API

**Location:** `wp-content/plugins/tgs-hub-api/`

### 3.1. Cấu trúc

```
tgs-hub-api/
├── tgs-hub-api.php                      ← Main plugin
├── includes/
│   ├── class-database.php               ← Tạo sync tables
│   ├── class-rest-api.php               ← Register REST endpoints
│   ├── class-auth-handler.php           ← QR Code & token auth
│   ├── class-push-handler.php           ← Xử lý PUSH từ Local
│   ├── class-pull-schema-handler.php    ← Xử lý PULL về Local
│   ├── class-idempotency.php            ← Chống duplicate events
│   └── class-qr-generator.php           ← Sinh QR Code
├── admin/
│   ├── class-schema-config.php          ← UI cấu hình bảng sync
│   ├── class-client-list.php            ← Xem danh sách 650 shops
│   └── class-sync-monitor.php           ← Monitor sync realtime
└── README.md
```

### 3.2. REST API Endpoints

```
POST /wp-json/tgs-hub/v1/auth/register
  → QR Code setup, trả về client_token + blog_id

POST /wp-json/tgs-hub/v1/sync/push
  → Nhận events từ Local (orders, ledger, transactions)
  → Validate, detect conflicts, atomic commit

GET /wp-json/tgs-hub/v1/sync/pull-schema?since=X&cursor_cat=Y
  → Trả về SQL CREATE TABLE + data GLOBAL
  → Incremental sync (chỉ records updated_at > X)
  → Cursor-based pagination (500 records/batch)

POST /wp-json/tgs-hub/v1/sync/ack
  → ACK từ Local (events đã apply thành công)
```

### 3.3. Features

**Schema Config UI:**
- Admin Hub chọn bảng nào cho phép shop PULL về
- Admin Hub chọn bảng nào cho phép shop PUSH lên
- Validate: Bảng thiếu `updated_at`/`deleted_at` → disable checkbox
- **Location:** Admin → TGS Hub → Cấu hình Schema

**Push Handler:**
- Nhận batch events từ Local
- Group by `transaction_id` (atomic commit/rollback)
- Detect conflicts:
  - INSERT duplicate → skip (idempotent)
  - UPDATE outdated → reject, log conflict
  - DELETE missing → skip
- Whitelist: Chỉ apply bảng được config cho phép PUSH

**Pull Handler:**
- Tự động detect primary key thực tế (SHOW KEYS)
- Cursor-based pagination (tránh timeout khi pull nhiều data)
- Incremental sync: `WHERE updated_at > $since OR deleted_at > $since`

---

## 4. PLUGIN POS SYNC (LOCAL)

**Location:** `wp-content/plugins/tgs-pos-sync/`

### 4.1. Cấu trúc

```
tgs-pos-sync/
├── tgs-pos-sync.php                     ← Main plugin
├── includes/
│   ├── class-database.php               ← Tạo sync tables (outbox, inbox, state)
│   ├── class-database-schema.php        ← Execute SQL từ Hub
│   ├── class-schema-manager.php         ← UPSERT data GLOBAL
│   ├── class-config.php                 ← Lưu hub_url, token, blog_id
│   ├── class-http-client.php            ← HTTP wrapper cho REST API
│   ├── class-qr-scanner.php             ← Quét QR Code setup
│   ├── class-event-logger.php           ← Ghi events vào outbox
│   ├── class-push-collector.php         ← Collect & push events lên Hub
│   ├── class-pull-applier.php           ← Apply changes từ Hub
│   └── class-sync-engine.php            ← Điều phối push/pull
├── admin/
│   ├── class-settings-page.php          ← Quét QR, xem config
│   ├── class-sync-status.php            ← Dashboard sync status
│   ├── class-full-sync-page.php         ← Pull Full (TRUNCATE + pull toàn bộ)
│   └── class-full-sync-ajax.php         ← AJAX handlers cho Full Sync
└── README.md
```

### 4.2. Features

**QR Code Setup:**
1. Admin Hub → tạo QR Code (chứa setup_token + hub_url + blog_id)
2. Local → Quét QR → POST `/auth/register`
3. Hub validate → trả về `client_token`
4. Local lưu config, pull schema ban đầu

**Outbox Pattern (Push):**
```php
// Hook khi tạo order
TGS_POS_Event_Logger::log_order_transaction(
    $ledger_data,   // wp_local_ledger
    $items,         // wp_local_ledger_item
    $metas          // wp_local_ledger_meta
);
// → Ghi 3 events vào outbox với cùng transaction_id
// → Sync worker push batch 50 events mỗi 5 phút
// → Hub apply atomic (all-or-nothing)
```

**Incremental Pull:**
- Lưu watermark `last_pull_global_data_at`
- Mỗi lần pull: `since = last_pull_global_data_at`
- Chỉ pull records có `updated_at > since` hoặc `deleted_at > since`
- Cursor-based: Mỗi batch 500 records, loop cho đến `has_more = false`

**Full Pull (Reset):**
- Admin → **POS Sync → Pull Full Sync**
- Chọn bảng cần reset
- TRUNCATE bảng → Pull toàn bộ data từ Hub
- Dùng AJAX batch (tránh PHP timeout)

---

## 5. LUỒNG HOẠT ĐỘNG

### 5.1. Setup ban đầu

```
1. [Hub] Admin → Tạo QR Code cho shop mới
   QR chứa: {setup_token, hub_url, blog_id, store_name}

2. [Local] Cài Docker + WordPress + tgs-pos-sync
   Docker: Apache + MySQL + PHP trong 1 container

3. [Local] Quét QR Code
   POST /auth/register → Nhận client_token

4. [Local] Pull schema ban đầu
   GET /sync/pull-schema (since = null, first time)
   → Execute SQL CREATE TABLE
   → UPSERT data GLOBAL (products, categories, policies)

5. [Local] Sẵn sàng bán hàng
   Dashboard hiển thị: "✓ Đã kết nối Hub"
```

### 5.2. Bán hàng offline

```
1. Nhân viên tạo đơn hàng (offline, không cần mạng)
   → INSERT wp_local_ledger
   → INSERT wp_local_ledger_item (x N items)
   → INSERT wp_local_ledger_meta

2. Hook trigger → TGS_POS_Event_Logger::log_order_transaction()
   → Ghi 3 events vào wp_tgs_sync_outbox
   → Status: pending, transaction_id: txn_order_123

3. Sync worker (WP-Cron mỗi 5 phút)
   → Check internet: CÓ MẠNG → push, MẤT MẠNG → skip
```

### 5.3. Push lên Hub (Local → Hub)

```
1. [Local] TGS_POS_Push_Collector::push()
   → Get 50 pending events từ outbox
   → Group by transaction_id
   → Chỉ push transactions hoàn chỉnh (có parent + children)

2. [Local] POST /sync/push với batch events
   Authorization: Bearer {client_token}

3. [Hub] TGS_Hub_Push_Handler::handle()
   → Validate token → Extract blog_id
   → Check idempotency (event_id đã xử lý chưa?)
   → Switch to blog: switch_to_blog($blog_id)

4. [Hub] Xử lý từng transaction:
   START TRANSACTION
   FOR EACH event IN transaction:
     - Check whitelist (bảng có được phép push không?)
     - Detect conflict (timestamp, duplicate)
     - Apply change: INSERT/UPDATE/DELETE
   IF all success: COMMIT
   ELSE: ROLLBACK + log conflict

5. [Hub] Response: {accepted: [...], rejected: [...], duplicates: [...]}

6. [Local] Nhận ACK
   → Mark events: pending → sent → acked
   → Xóa khỏi outbox
```

### 5.4. Pull từ Hub (Hub → Local)

```
1. [Local] WP-Cron (mỗi 10 phút) hoặc click "Đồng bộ ngay"
   → TGS_POS_Schema_Manager::pull_and_apply()

2. [Local] Lấy watermark: $since = get_option('tgs_pos_last_pull_global_data_at')

3. [Local] GET /sync/pull-schema?since=$since&cursor_cat=0&cursor_product=0...

4. [Hub] Query incremental:
   SELECT * FROM wp_global_product_cat
   WHERE (updated_at > $since OR deleted_at > $since)
     AND global_product_cat_id < $cursor
   ORDER BY global_product_cat_id DESC
   LIMIT 500

5. [Hub] Response: {
     global_data: {categories: [...], products: [...], has_more: true},
     cursor_cat_next: 12345,
     server_time: "2026-07-01 10:30:00"
   }

6. [Local] UPSERT data TRỰC TIẾP vào bảng:
   FOR EACH record IN response.global_data.categories:
     - Check exists (by primary key)
     - EXISTS → UPDATE wp_global_product_cat
     - NOT EXISTS → INSERT wp_global_product_cat
     - deleted_at != NULL → DELETE

7. [Local] Loop nếu has_more = true (pull batch tiếp)

8. [Local] Update watermark: update_option('tgs_pos_last_pull_global_data_at', server_time)
```

**Lưu ý:** Local KHÔNG dùng bảng `inbox` trung gian - Response JSON từ Hub được UPSERT trực tiếp vào bảng data.

### 5.5. Xử lý Conflicts

**Rules:**
| Loại data | Quy tắc | Lý do |
|-----------|---------|-------|
| Orders (đơn hàng) | **LOCAL thắng** | Có bill thực tế, thanh toán thực |
| Customers | Merge theo SĐT/Email | Không ghi đè |
| Products | **HUB thắng** | Master data tập trung |
| Prices | **HUB thắng** | Quản lý giá tập trung |

**Implementation:**
```php
// Hub: class-push-handler.php
if ($action === 'update') {
    $hub_updated_at = $wpdb->get_var("SELECT updated_at FROM {$table} WHERE id = {$id}");
    
    if (strtotime($payload['updated_at']) < strtotime($hub_updated_at)) {
        // Local cũ hơn Hub → Reject, log conflict
        self::log_conflict($blog_id, $event_id, ...);
        return new WP_Error('conflict', 'Hub data is newer. Please pull first.');
    }
}
```

**Conflicts table:**
```sql
wp_tgs_sync_conflicts
  - blog_id, event_id, table_name, record_id
  - conflict_type: insert_duplicate | update_outdated | delete_missing
  - local_data JSON, hub_data JSON
  - local_updated_at, hub_updated_at
  - resolution_status: pending | resolved_use_local | resolved_use_hub
```

---

## 6. DEPLOYMENT VỚI DOCKER

### 6.1. Yêu cầu phần cứng

**Máy tính tại cửa hàng:**
- CPU: 2 cores
- RAM: 4GB
- Disk: 20GB SSD
- OS: Linux (Ubuntu 22.04 hoặc Debian 12)
- Docker: 24.0+

### 6.2. Docker Compose

```yaml
# docker-compose.yml
version: '3.8'

services:
  wordpress:
    image: wordpress:6.9-php8.1-apache
    restart: always
    ports:
      - "80:80"
    environment:
      WORDPRESS_DB_HOST: db
      WORDPRESS_DB_USER: posuser
      WORDPRESS_DB_PASSWORD: pospass123
      WORDPRESS_DB_NAME: posdb
    volumes:
      - ./wp-content:/var/www/html/wp-content
      - ./uploads.ini:/usr/local/etc/php/conf.d/uploads.ini
    depends_on:
      - db

  db:
    image: mysql:8.0
    restart: always
    environment:
      MYSQL_DATABASE: posdb
      MYSQL_USER: posuser
      MYSQL_PASSWORD: pospass123
      MYSQL_ROOT_PASSWORD: rootpass123
    volumes:
      - db_data:/var/lib/mysql

volumes:
  db_data:
```

**uploads.ini:**
```ini
upload_max_filesize = 64M
post_max_size = 64M
memory_limit = 256M
max_execution_time = 300
```

### 6.3. Setup script

```bash
#!/bin/bash
# setup-pos.sh

# 1. Cài Docker
sudo apt update
sudo apt install -y docker.io docker-compose

# 2. Clone project
git clone https://github.com/tgs/pos-local.git /opt/tgs-pos
cd /opt/tgs-pos

# 3. Start Docker
sudo docker-compose up -d

# 4. Chờ WordPress ready
sleep 30

# 5. Cài plugin qua WP-CLI
sudo docker-compose exec wordpress wp plugin install /wp-content/plugins/tgs-pos-sync --activate

# 6. Setup auto-restart
sudo systemctl enable docker
sudo systemctl enable docker-compose@tgs-pos

# 7. Mở browser để quét QR Code
echo "Mở http://localhost/wp-admin để quét QR Code"
```

### 6.4. Auto-restart

**systemd service:**
```ini
# /etc/systemd/system/tgs-pos.service
[Unit]
Description=TGS POS Docker
Requires=docker.service
After=docker.service

[Service]
Type=oneshot
RemainAfterExit=yes
WorkingDirectory=/opt/tgs-pos
ExecStart=/usr/bin/docker-compose up -d
ExecStop=/usr/bin/docker-compose down

[Install]
WantedBy=multi-user.target
```

**Enable:**
```bash
sudo systemctl enable tgs-pos
sudo systemctl start tgs-pos
```

---

## 7. PHÁT TRIỂN TIẾP THEO

### 7.1. Đã hoàn thành ✅

- [x] Plugin Hub API (REST endpoints, auth, push/pull handlers)
- [x] Plugin POS Sync (QR setup, outbox, incremental sync)
- [x] Transaction safety (atomic commit/rollback)
- [x] Conflict detection (timestamp-based, log to DB)
- [x] Schema config UI (admin chọn bảng pull/push)
- [x] Full sync UI (AJAX batch, progress bar)
- [x] Auto-detect primary key (không hardcode)
- [x] Idempotency (chống duplicate events)

### 7.2. Roadmap

**Phase 2: Monitoring & Management**
- [ ] Dashboard Hub: Monitor 650 shops realtime
  - Sync status (last_sync_at, pending_events)
  - Conflicts table UI (xử lý conflicts thủ công)
  - Network status (online/offline)
- [ ] Retry mechanism (auto-retry failed pushes)
- [ ] Alert system (email/Slack khi shop offline > 1 giờ)

**Phase 3: Advanced Features**
- [ ] Conflict auto-resolution (AI-based merge)
- [ ] Backup & restore (snapshot DB mỗi ngày)
- [ ] Multi-device support (1 shop nhiều máy POS)
- [ ] Realtime sync (WebSocket thay vì polling)

**Phase 4: Scale & Performance**
- [ ] Redis cache cho Hub API
- [ ] Queue system (RabbitMQ) cho push/pull
- [ ] Sharding database (650 shops → nhiều DB servers)
- [ ] CDN cho static assets

### 7.3. Known Issues

- [ ] Hard delete ở Hub → Local không biết (phải dùng soft delete)
- [ ] Bảng thiếu `updated_at`/`deleted_at` → Chỉ Full Sync được
- [ ] Conflicts chỉ log, chưa có UI xử lý
- [ ] Chưa test concurrent edit (2 nhân viên sửa cùng 1 record)

---

## 📞 LIÊN HỆ

**Team:** TGS World Development  
**Project:** POS Local-First Sync  
**Version:** 3.0 (2026-07-01)

---

*Document được tạo bởi Claude Code dựa trên implementation thực tế.*
