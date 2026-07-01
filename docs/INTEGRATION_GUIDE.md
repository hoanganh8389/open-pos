# HƯỚNG DẪN TÍCH HỢP TGS_POS VỚI TGS_POS_SYNC

> Hướng dẫn thêm hooks để tự động log events vào outbox khi bán hàng  
> Phiên bản: 1.0 | 2026-07-01

---

## 📋 MỤC LỤC

1. [Tổng quan](#1-tổng-quan)
2. [Các điểm hook cần thiết](#2-các-điểm-hook-cần-thiết)
3. [Code mẫu tích hợp](#3-code-mẫu-tích-hợp)
4. [Testing](#4-testing)

---

## 1. TỔNG QUAN

### 1.1. Mục đích

Plugin `tgs_pos` (bán hàng) cần gọi `TGS_POS_Event_Logger` để ghi events vào outbox khi:
- Tạo đơn hàng mới
- Sửa đơn hàng
- Hủy đơn hàng
- Tạo/sửa khách hàng
- Nhập/xuất kho

→ Events sẽ được push lên Hub tự động (mỗi 5 phút) hoặc khi click "Đồng bộ ngay"

### 1.2. Kiến trúc

```
[tgs_pos]                          [tgs-pos-sync]
Bán hàng POS                       Plugin đồng bộ
    │                                     │
    ├─ Tạo đơn hàng                      │
    ├─ INSERT wp_local_ledger            │
    ├─ INSERT wp_local_ledger_item       │
    ├─ INSERT wp_local_ledger_meta       │
    │                                     │
    └─ do_action('tgs_after_order_create')
           │
           └─────────────────────────────> TGS_POS_Event_Logger::log_order_transaction()
                                                  │
                                                  └─> INSERT wp_tgs_sync_outbox
                                                      (status = pending)
                                                      
                                           [Sync Worker - WP-Cron]
                                           Mỗi 5 phút → Push lên Hub
```

---

## 2. CÁC ĐIỂM HOOK CẦN THIẾT

### 2.1. Hook khi tạo đơn hàng

**File cần sửa:** `tgs_pos/includes/class-order-manager.php` (hoặc nơi tạo order)

**Vị trí:** Ngay sau khi INSERT thành công vào `wp_local_ledger`

```php
// Sau khi tạo order thành công
$ledger_id = $wpdb->insert_id;

// THÊM HOOK NÀY
do_action('tgs_after_order_create', $ledger_id, $ledger_data, $items, $metas);
```

### 2.2. Hook khi sửa đơn hàng

**File cần sửa:** `tgs_pos/includes/class-order-manager.php`

```php
// Sau khi UPDATE order thành công
do_action('tgs_after_order_update', $ledger_id, $updated_data);
```

### 2.3. Hook khi hủy đơn hàng

```php
// Sau khi soft delete order
do_action('tgs_after_order_cancel', $ledger_id);
```

### 2.4. Hook khi tạo khách hàng

**File cần sửa:** `tgs_pos/includes/class-customer-manager.php`

```php
// Sau khi tạo customer
$customer_id = $wpdb->insert_id;
do_action('tgs_after_customer_create', $customer_id, $customer_data);
```

---

## 3. CODE MẪU TÍCH HỢP

### 3.1. Thêm vào `tgs_pos/includes/class-sync-integration.php`

**Tạo file mới:**

```php
<?php
/**
 * Sync Integration
 * Tích hợp với plugin tgs-pos-sync để tự động log events
 *
 * @package TGS_POS
 */

if (!defined('ABSPATH')) {
    exit;
}

class TGS_POS_Sync_Integration {

    /**
     * Initialize hooks
     */
    public static function init() {
        // Check plugin tgs-pos-sync có active không
        if (!class_exists('TGS_POS_Event_Logger')) {
            return;
        }

        // Hook order events
        add_action('tgs_after_order_create', array(__CLASS__, 'log_order_create'), 10, 4);
        add_action('tgs_after_order_update', array(__CLASS__, 'log_order_update'), 10, 2);
        add_action('tgs_after_order_cancel', array(__CLASS__, 'log_order_cancel'), 10, 1);

        // Hook customer events
        add_action('tgs_after_customer_create', array(__CLASS__, 'log_customer_create'), 10, 2);
        add_action('tgs_after_customer_update', array(__CLASS__, 'log_customer_update'), 10, 2);
    }

    /**
     * Log order create event
     *
     * @param int $ledger_id Ledger ID
     * @param array $ledger_data Ledger data
     * @param array $items Array of items
     * @param array $metas Array of meta
     */
    public static function log_order_create($ledger_id, $ledger_data, $items, $metas) {
        // Đảm bảo có updated_at
        if (empty($ledger_data['updated_at'])) {
            $ledger_data['updated_at'] = current_time('mysql');
        }

        // Log transaction (atomic)
        TGS_POS_Event_Logger::log_order_transaction(
            $ledger_data,
            $items,
            $metas
        );
    }

    /**
     * Log order update event
     *
     * @param int $ledger_id Ledger ID
     * @param array $updated_data Updated data
     */
    public static function log_order_update($ledger_id, $updated_data) {
        // Ensure updated_at
        if (empty($updated_data['updated_at'])) {
            $updated_data['updated_at'] = current_time('mysql');
        }

        TGS_POS_Event_Logger::log_event(
            'order_updated',
            'wp_local_ledger',
            'UPDATE',
            $updated_data
        );
    }

    /**
     * Log order cancel event
     *
     * @param int $ledger_id Ledger ID
     */
    public static function log_order_cancel($ledger_id) {
        global $wpdb;
        $table = $wpdb->prefix . 'local_ledger';

        // Get current data
        $ledger = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$table} WHERE local_ledger_id = %d",
            $ledger_id
        ), ARRAY_A);

        if ($ledger) {
            $ledger['deleted_at'] = current_time('mysql');
            $ledger['is_deleted'] = 1;

            TGS_POS_Event_Logger::log_event(
                'order_cancelled',
                'wp_local_ledger',
                'DELETE',
                $ledger
            );
        }
    }

    /**
     * Log customer create event
     *
     * @param int $customer_id Customer ID
     * @param array $customer_data Customer data
     */
    public static function log_customer_create($customer_id, $customer_data) {
        if (empty($customer_data['updated_at'])) {
            $customer_data['updated_at'] = current_time('mysql');
        }

        TGS_POS_Event_Logger::log_event(
            'customer_created',
            'wp_local_ledger_person',
            'INSERT',
            $customer_data
        );
    }

    /**
     * Log customer update event
     *
     * @param int $customer_id Customer ID
     * @param array $updated_data Updated data
     */
    public static function log_customer_update($customer_id, $updated_data) {
        if (empty($updated_data['updated_at'])) {
            $updated_data['updated_at'] = current_time('mysql');
        }

        TGS_POS_Event_Logger::log_event(
            'customer_updated',
            'wp_local_ledger_person',
            'UPDATE',
            $updated_data
        );
    }
}

// Initialize
TGS_POS_Sync_Integration::init();
```

### 3.2. Include file mới vào main plugin

**File:** `tgs_pos/tgs_pos.php`

```php
// Thêm vào hàm includes() hoặc __construct()
if (is_plugin_active('tgs-pos-sync/tgs-pos-sync.php')) {
    require_once plugin_dir_path(__FILE__) . 'includes/class-sync-integration.php';
}
```

### 3.3. Ví dụ: Hook trong code tạo đơn

**File:** `tgs_pos/includes/class-order-manager.php`

```php
class TGS_Order_Manager {
    
    public function create_order($order_data, $items, $metas = array()) {
        global $wpdb;
        
        // Start transaction
        $wpdb->query('START TRANSACTION');
        
        try {
            // 1. Insert ledger
            $wpdb->insert(
                $wpdb->prefix . 'local_ledger',
                $order_data
            );
            $ledger_id = $wpdb->insert_id;
            
            // 2. Insert items
            foreach ($items as $item) {
                $item['local_ledger_id'] = $ledger_id;
                $wpdb->insert(
                    $wpdb->prefix . 'local_ledger_item',
                    $item
                );
            }
            
            // 3. Insert metas
            foreach ($metas as $meta) {
                $meta['local_ledger_id'] = $ledger_id;
                $wpdb->insert(
                    $wpdb->prefix . 'local_ledger_meta',
                    $meta
                );
            }
            
            $wpdb->query('COMMIT');
            
            // ✅ THÊM HOOK NÀY - Trigger sync
            do_action('tgs_after_order_create', $ledger_id, $order_data, $items, $metas);
            
            return array('success' => true, 'ledger_id' => $ledger_id);
            
        } catch (Exception $e) {
            $wpdb->query('ROLLBACK');
            return array('success' => false, 'message' => $e->getMessage());
        }
    }
}
```

---

## 4. TESTING

### 4.1. Kiểm tra hook hoạt động

**Bước 1:** Active cả 2 plugin
```bash
wp plugin activate tgs_pos tgs-pos-sync
```

**Bước 2:** Tạo đơn hàng test từ POS UI

**Bước 3:** Check outbox
```php
global $wpdb;
$table = $wpdb->prefix . 'tgs_sync_outbox';

$events = $wpdb->get_results(
    "SELECT * FROM {$table} WHERE status = 'pending' ORDER BY created_at DESC LIMIT 10"
);

foreach ($events as $event) {
    echo "Event: {$event->event_id}\n";
    echo "Table: {$event->table_name}\n";
    echo "Operation: {$event->operation}\n";
    echo "Transaction: {$event->transaction_id}\n";
    echo "---\n";
}

// Kỳ vọng: Thấy 3-4 events với cùng transaction_id
// - 1 event cho wp_local_ledger
// - N events cho wp_local_ledger_item
// - M events cho wp_local_ledger_meta
```

### 4.2. Kiểm tra push

**Manual trigger:**
```php
$result = TGS_POS_Push_Collector::push();
print_r($result);

// Kỳ vọng:
// {
//   success: true,
//   pushed: 4,
//   waiting: 0,
//   applied: 4
// }
```

**Check Hub log:**
```sql
-- Trên Hub
SELECT * FROM wp_tgs_sync_log 
WHERE blog_id = 101 
ORDER BY created_at DESC 
LIMIT 10;

-- Kỳ vọng: Thấy 4 records với sync_status = 'applied'
```

### 4.3. Kiểm tra offline mode

**Bước 1:** Ngắt mạng (tắt WiFi)

**Bước 2:** Tạo 3 đơn hàng từ POS

**Bước 3:** Check outbox
```sql
SELECT COUNT(*) FROM wp_tgs_sync_outbox WHERE status = 'pending';
-- Kỳ vọng: 9-12 events (3 orders x 3-4 events/order)
```

**Bước 4:** Bật mạng lại

**Bước 5:** Đợi 5 phút (hoặc trigger manual)

**Bước 6:** Check outbox
```sql
SELECT COUNT(*) FROM wp_tgs_sync_outbox WHERE status = 'acked';
-- Kỳ vọng: 9-12 events đã acked, outbox gần như trống
```

---

## 5. CHECKLIST TÍCH HỢP

**Trước khi deploy:**

- [ ] Đã thêm `do_action()` vào code tạo order
- [ ] Đã thêm `do_action()` vào code sửa order
- [ ] Đã thêm `do_action()` vào code hủy order
- [ ] Đã tạo file `class-sync-integration.php`
- [ ] Đã include file mới vào main plugin
- [ ] Đã test tạo order → check outbox có events
- [ ] Đã test push manual → check Hub nhận được
- [ ] Đã test offline mode → events queue lại
- [ ] Đã test online lại → events push lên Hub

---

## 6. TROUBLESHOOTING

**Không thấy events trong outbox:**
```php
// Check hook có chạy không
add_action('tgs_after_order_create', function($ledger_id) {
    error_log("Hook fired: ledger_id = {$ledger_id}");
}, 5, 1);

// Check class có tồn tại không
if (class_exists('TGS_POS_Event_Logger')) {
    echo "✓ Plugin tgs-pos-sync đã active";
} else {
    echo "✗ Plugin tgs-pos-sync chưa active";
}
```

**Events push fail:**
```php
// Check config (lưu trong wp_options)
$hub_url = get_option('tgs_pos_hub_url');
$token = get_option('tgs_pos_client_token');
$blog_id = get_option('tgs_pos_blog_id');
$is_registered = get_option('tgs_pos_is_registered');

echo "Hub URL: {$hub_url}\n";
echo "Token: {$token}\n";
echo "Blog ID: {$blog_id}\n";
echo "Registered: {$is_registered}\n";

// Nếu empty → Chưa quét QR Code
```

**Config keys trong wp_options:**
```
tgs_pos_hub_url                    → Hub URL
tgs_pos_client_token               → Client token
tgs_pos_blog_id                    → Blog ID trên Hub
tgs_pos_store_id                   → Store ID
tgs_pos_store_name                 → Tên cửa hàng
tgs_pos_is_registered              → Đã đăng ký (1/0)
tgs_pos_last_pull_global_data_at   → Watermark pull cuối
tgs_pos_last_push_at               → Timestamp push cuối
```

---

**End of Integration Guide**
