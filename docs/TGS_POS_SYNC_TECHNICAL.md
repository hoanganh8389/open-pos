# TGS POS SYNC - TECHNICAL REFERENCE

> Chi tiết kỹ thuật implementation  
> Phiên bản: 3.0 | 2026-07-01

---

## 📋 MỤC LỤC

1. [Database Schema](#1-database-schema)
2. [API Reference](#2-api-reference)
3. [Code Examples](#3-code-examples)
4. [Troubleshooting](#4-troubleshooting)

---

## 1. DATABASE SCHEMA

### 1.1. Sync Tables (Hub)

**wp_tgs_hub_clients** - Danh sách shops kết nối
```sql
CREATE TABLE wp_tgs_hub_clients (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  blog_id INT UNSIGNED NOT NULL,
  store_name VARCHAR(255) NOT NULL,
  client_token VARCHAR(64) NOT NULL UNIQUE,
  setup_token VARCHAR(64) DEFAULT NULL,
  device_info TEXT DEFAULT NULL,
  last_sync_at DATETIME DEFAULT NULL,
  status ENUM('active', 'inactive', 'suspended') DEFAULT 'active',
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  KEY blog_id (blog_id),
  KEY client_token (client_token)
);
```

**wp_tgs_sync_log** - Log mọi thao tác sync
```sql
CREATE TABLE wp_tgs_sync_log (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  blog_id INT UNSIGNED NOT NULL,
  event_id VARCHAR(64) NOT NULL,
  table_name VARCHAR(64) NOT NULL,
  record_id BIGINT UNSIGNED NOT NULL,
  action ENUM('insert', 'update', 'delete') NOT NULL,
  data_hash VARCHAR(32) DEFAULT NULL,
  payload JSON NOT NULL,
  direction ENUM('push', 'pull') NOT NULL,
  sync_status ENUM('pending', 'applied', 'error') DEFAULT 'pending',
  applied_at DATETIME DEFAULT NULL,
  error_message TEXT DEFAULT NULL,
  created_at DATETIME NOT NULL,
  KEY blog_id (blog_id),
  KEY event_id (event_id),
  KEY sync_status (sync_status),
  KEY direction (direction)
);
```

**wp_tgs_sync_conflicts** - Log conflicts
```sql
CREATE TABLE wp_tgs_sync_conflicts (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  blog_id INT UNSIGNED NOT NULL,
  event_id VARCHAR(64) NOT NULL,
  table_name VARCHAR(64) NOT NULL,
  record_id BIGINT UNSIGNED NOT NULL,
  conflict_type ENUM('insert_duplicate', 'update_outdated', 'delete_missing') NOT NULL,
  local_data JSON NOT NULL,
  hub_data JSON DEFAULT NULL,
  local_updated_at DATETIME DEFAULT NULL,
  hub_updated_at DATETIME DEFAULT NULL,
  resolution_status ENUM('pending', 'resolved_use_local', 'resolved_use_hub', 'resolved_manual') DEFAULT 'pending',
  resolved_at DATETIME DEFAULT NULL,
  resolved_by VARCHAR(255) DEFAULT NULL,
  notes TEXT DEFAULT NULL,
  created_at DATETIME NOT NULL,
  KEY blog_id (blog_id),
  KEY resolution_status (resolution_status)
);
```

### 1.2. Sync Tables (Local)

**wp_tgs_sync_outbox** - Queue events chờ push
```sql
CREATE TABLE wp_tgs_sync_outbox (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  event_id VARCHAR(64) NOT NULL UNIQUE,
  transaction_id VARCHAR(64) DEFAULT NULL,
  parent_event_id VARCHAR(64) DEFAULT NULL,
  event_type VARCHAR(64) NOT NULL,
  table_name VARCHAR(64) NOT NULL,
  operation ENUM('INSERT', 'UPDATE', 'DELETE') NOT NULL,
  data JSON NOT NULL,
  status ENUM('pending', 'sent', 'acked', 'error') DEFAULT 'pending',
  sent_at DATETIME DEFAULT NULL,
  acked_at DATETIME DEFAULT NULL,
  error_message TEXT DEFAULT NULL,
  retry_count INT DEFAULT 0,
  created_at DATETIME NOT NULL,
  KEY status (status),
  KEY transaction_id (transaction_id),
  KEY parent_event_id (parent_event_id)
);
```

**wp_options** - Lưu watermark
```
tgs_pos_last_pull_global_data_at  → Timestamp lần pull cuối
tgs_pos_last_push_at              → Timestamp lần push cuối
tgs_pos_hub_url                   → Hub URL
tgs_pos_client_token              → Client token
tgs_pos_blog_id                   → Blog ID trên Hub
```

### 1.3. Cột sync bắt buộc

**Mọi bảng cần sync:**
```sql
updated_at DATETIME DEFAULT NULL,
deleted_at DATETIME DEFAULT NULL,
is_deleted TINYINT DEFAULT 0
```

---

## 2. API REFERENCE

### 2.1. Auth

**POST /wp-json/tgs-hub/v1/auth/register**

Đăng ký Local với Hub (dùng QR Code)

**Request:**
```json
{
  "setup_token": "setup_abc123",
  "store_name": "Cửa hàng Phú Thọ 01",
  "device_info": {
    "hostname": "pos-01",
    "ip": "192.168.1.100",
    "mac": "00:11:22:33:44:55"
  }
}
```

**Response:**
```json
{
  "success": true,
  "data": {
    "client_token": "client_xyz789",
    "blog_id": 101,
    "store_id": 1,
    "hub_url": "https://hub.tgsworld.vn",
    "store_name": "Cửa hàng Phú Thọ 01"
  }
}
```

### 2.2. Push

**POST /wp-json/tgs-hub/v1/sync/push**

Push events từ Local lên Hub

**Headers:**
```
Authorization: Bearer {client_token}
Content-Type: application/json
```

**Request:**
```json
{
  "events": [
    {
      "event_id": "evt_1234567890abc",
      "transaction_id": "txn_order_123",
      "parent_event_id": null,
      "table_name": "wp_local_ledger",
      "record_id": 123,
      "action": "insert",
      "occurred_at": "2026-07-01T10:30:00+07:00",
      "data_hash": "md5_hash_abc123",
      "payload": {
        "local_ledger_id": 123,
        "ledger_type": "sale",
        "customer_id": 456,
        "total_amount": 500000,
        "created_at": "2026-07-01T10:30:00",
        "updated_at": "2026-07-01T10:30:00"
      }
    }
  ]
}
```

**Response:**
```json
{
  "success": true,
  "accepted": ["evt_1234567890abc"],
  "rejected": [],
  "duplicates": [],
  "server_timestamp": "2026-07-01T10:31:00"
}
```

### 2.3. Pull

**GET /wp-json/tgs-hub/v1/sync/pull-schema**

Pull schema & data từ Hub về Local

**Headers:**
```
Authorization: Bearer {client_token}
X-Blog-ID: 101
```

**Query params:**
```
since=2026-07-01 09:00:00       // Incremental sync (optional)
cursor_cat=12345                // Cursor pagination (optional)
cursor_product=67890
cursor_policy=11111
cursor_lot=22222
```

**Response:**
```json
{
  "success": true,
  "data": {
    "schema_version": "1.0.0",
    "sql_statements": {
      "global": [
        {
          "method": "sql_global_product_name",
          "table": "wp_global_product_name",
          "sql": "CREATE TABLE wp_global_product_name (...)"
        }
      ],
      "local": [
        {
          "method": "sql_local_ledger",
          "table": "local_ledger",
          "sql": "CREATE TABLE {{prefix}}local_ledger (...)"
        }
      ]
    },
    "global_data": {
      "categories": [...],
      "products": [...],
      "selling_policies": [...],
      "product_lots": [...],
      "cursor_cat_next": 12000,
      "cursor_product_next": 67500,
      "summary": {
        "batch_categories": 500,
        "batch_products": 500,
        "has_more": true
      }
    },
    "server_time": "2026-07-01T10:30:00"
  }
}
```

---

## 3. CODE EXAMPLES

### 3.1. Log order transaction (Local)

```php
// Khi tạo đơn hàng mới
$ledger_id = 123;

$ledger_data = array(
    'local_ledger_id' => $ledger_id,
    'ledger_type' => 'sale',
    'customer_id' => 456,
    'total_amount' => 500000,
    'created_at' => current_time('mysql'),
    'updated_at' => current_time('mysql'),
);

$items = array(
    array(
        'local_ledger_item_id' => 1,
        'local_ledger_id' => $ledger_id,
        'product_id' => 789,
        'quantity' => 2,
        'price' => 200000,
    ),
    array(
        'local_ledger_item_id' => 2,
        'local_ledger_id' => $ledger_id,
        'product_id' => 790,
        'quantity' => 1,
        'price' => 100000,
    ),
);

$metas = array(
    array(
        'local_ledger_meta_id' => 1,
        'local_ledger_id' => $ledger_id,
        'meta_key' => 'payment_method',
        'meta_value' => 'cash',
    ),
);

// Log transaction (atomic)
$result = TGS_POS_Event_Logger::log_order_transaction(
    $ledger_data,
    $items,
    $metas
);

// Result:
// {
//   success: true,
//   transaction_id: "txn_order_123",
//   event_ids: ["evt_xxx1", "evt_xxx2", "evt_xxx3", "evt_xxx4"],
//   total_events: 4
// }
```

### 3.2. Manual push (Local)

```php
// Trigger manual sync
$result = TGS_POS_Push_Collector::push();

if ($result['success']) {
    echo "Pushed {$result['pushed']} events";
    echo "Waiting: {$result['waiting']} events";
} else {
    echo "Error: {$result['message']}";
}
```

### 3.3. Manual pull (Local)

```php
// Pull schema & data từ Hub
$result = TGS_POS_Schema_Manager::pull_and_apply();

if ($result['success']) {
    $data = $result['data'];
    echo "Categories: {$data['global_data_upserted']['categories']['inserted']} inserted";
    echo "Products: {$data['global_data_upserted']['products']['updated']} updated";
    echo "Batches: {$data['batch_count']}";
} else {
    echo "Error: {$result['message']}";
}
```

### 3.4. Check conflicts (Hub)

```php
global $wpdb;
$table = $wpdb->base_prefix . 'tgs_sync_conflicts';

$conflicts = $wpdb->get_results(
    "SELECT * FROM {$table} 
     WHERE resolution_status = 'pending' 
     ORDER BY created_at DESC 
     LIMIT 20",
    ARRAY_A
);

foreach ($conflicts as $conflict) {
    echo "Conflict #{$conflict['id']}: {$conflict['table_name']}";
    echo "Type: {$conflict['conflict_type']}";
    echo "Local: {$conflict['local_updated_at']}";
    echo "Hub: {$conflict['hub_updated_at']}";
}
```

---

## 4. TROUBLESHOOTING

### 4.1. Local không push được

**Triệu chứng:**
- Events tồn đọng trong outbox
- Status = pending, không chuyển sang sent

**Check:**
```php
// 1. Check kết nối Hub
$hub_url = TGS_POS_Config::get_hub_url();
$token = TGS_POS_Config::get_client_token();

if (!$hub_url || !$token) {
    echo "Chưa kết nối Hub. Quét QR Code.";
}

// 2. Check internet
$result = wp_remote_get($hub_url . '/wp-json/', array('timeout' => 5));
if (is_wp_error($result)) {
    echo "Không có mạng: " . $result->get_error_message();
}

// 3. Check outbox
global $wpdb;
$count = $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}tgs_sync_outbox WHERE status = 'pending'");
echo "Pending events: {$count}";

// 4. Manual trigger
TGS_POS_Push_Collector::push();
```

### 4.2. Hub báo conflict

**Triệu chứng:**
- Push bị reject
- Response: `{"rejected": ["evt_xxx"], "message": "Hub data is newer"}`

**Xử lý:**
```php
// 1. Pull latest data từ Hub
TGS_POS_Schema_Manager::pull_and_apply();

// 2. Check conflicts table
global $wpdb;
$conflicts = $wpdb->get_results(
    "SELECT * FROM wp_tgs_sync_conflicts 
     WHERE blog_id = 101 AND resolution_status = 'pending'"
);

// 3. Resolve manually hoặc re-push
```

### 4.3. Full sync timeout

**Triệu chứng:**
- Trang "Pull Full Sync" loading mãi
- Không có response

**Fix:**
- Đã dùng AJAX batch → không còn timeout
- Nếu vẫn bị: Check PHP `max_execution_time`, `memory_limit`

```bash
# docker-compose.yml
# Thêm vào service wordpress:
environment:
  PHP_MAX_EXECUTION_TIME: 300
  PHP_MEMORY_LIMIT: 256M
```

### 4.4. Primary key không đúng

**Triệu chứng:**
```
WordPress database error Unknown column 'global_selling_policy_id' in 'where clause'
```

**Fix:**
- Đã implement auto-detect primary key
- Code tự động query `SHOW KEYS` để lấy PK thực tế
- Nếu vẫn lỗi: Check bảng có PRIMARY KEY không

```sql
-- Check primary key
SHOW KEYS FROM wp_global_selling_policy WHERE Key_name = 'PRIMARY';
```

### 4.5. Data không đồng bộ

**Check watermark:**
```php
// Local
$last_pull = get_option('tgs_pos_last_pull_global_data_at');
echo "Last pull: {$last_pull}";

// Reset watermark để pull lại toàn bộ
delete_option('tgs_pos_last_pull_global_data_at');
TGS_POS_Schema_Manager::pull_and_apply();
```

**Check Hub log:**
```sql
-- Check sync log của shop
SELECT * FROM wp_tgs_sync_log 
WHERE blog_id = 101 
ORDER BY created_at DESC 
LIMIT 50;
```

---

## 5. PERFORMANCE TUNING

### 5.1. Database Indexes

**Hub:**
```sql
-- Tăng tốc pull query
ALTER TABLE wp_tgs_sync_log ADD INDEX idx_blog_direction_created (blog_id, direction, created_at);

-- Tăng tốc conflict lookup
ALTER TABLE wp_tgs_sync_conflicts ADD INDEX idx_blog_status (blog_id, resolution_status);
```

**Local:**
```sql
-- Tăng tốc push query
ALTER TABLE wp_tgs_sync_outbox ADD INDEX idx_status_created (status, created_at);
```

### 5.2. Batch Size

**Điều chỉnh:**
```php
// class-pull-schema-handler.php (Hub)
private static function fetch_table_batch(...) {
    $limit = 500; // Default
    // Giảm nếu timeout: $limit = 200;
    // Tăng nếu mạnh: $limit = 1000;
}

// class-push-collector.php (Local)
public static function push() {
    $events = TGS_POS_Event_Logger::get_pending_events(50);
    // Điều chỉnh 50 → 20 hoặc 100
}
```

### 5.3. Cron Schedule

**Điều chỉnh tần suất:**
```php
// tgs-pos-sync.php
public function add_cron_schedules($schedules) {
    // Push: Mỗi 5 phút (default)
    $schedules['every_5_minutes'] = array('interval' => 300, ...);
    
    // Pull: Mỗi 10 phút (default)
    $schedules['every_10_minutes'] = array('interval' => 600, ...);
    
    // Điều chỉnh nếu cần:
    // - Mạng tốt: Giảm xuống 2-3 phút
    // - Mạng yếu: Tăng lên 15-30 phút
}
```

---

**End of Technical Reference**
