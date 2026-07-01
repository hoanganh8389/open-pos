# HƯỚNG DẪN TÍCH HỢP TGS_POS

> Hook vào tgs-pos-sync để push orders lên Hub  
> Phiên bản: 1.0 | 2026-07-01

---

## MỤC ĐÍCH

Plugin `tgs_pos` cần gọi hook để log events vào outbox khi:
- Tạo/sửa/hủy đơn hàng
- Tạo/sửa khách hàng

→ Events tự động push lên Hub (mỗi 5 phút) hoặc manual

---

## HOOK POINTS

### 1. Sau khi tạo order

```php
// File: tgs_pos/includes/class-order-handler.php

// Sau khi INSERT wp_local_ledger, wp_local_ledger_item, wp_local_ledger_meta
do_action('tgs_after_order_create', $ledger_id, $order_data, $items, $metas);
```

### 2. Sau khi sửa order

```php
do_action('tgs_after_order_update', $ledger_id, $order_data, $items, $metas);
```

### 3. Sau khi hủy order

```php
do_action('tgs_after_order_cancel', $ledger_id);
```

---

## CODE MẪU

**File:** `tgs_pos/includes/class-sync-integration.php`

```php
<?php
class TGS_POS_Sync_Integration {
    
    public static function init() {
        // Hook vào tgs-pos-sync
        add_action('tgs_after_order_create', [__CLASS__, 'log_order_create'], 10, 4);
        add_action('tgs_after_order_update', [__CLASS__, 'log_order_update'], 10, 4);
        add_action('tgs_after_order_cancel', [__CLASS__, 'log_order_cancel'], 10, 1);
    }
    
    public static function log_order_create($ledger_id, $order_data, $items, $metas) {
        if (!class_exists('TGS_POS_Event_Logger')) {
            return; // Plugin chưa active
        }
        
        TGS_POS_Event_Logger::log_order_transaction($order_data, $items, $metas);
    }
    
    public static function log_order_update($ledger_id, $order_data, $items, $metas) {
        if (!class_exists('TGS_POS_Event_Logger')) {
            return;
        }
        
        TGS_POS_Event_Logger::log_order_transaction($order_data, $items, $metas, 'UPDATE');
    }
    
    public static function log_order_cancel($ledger_id) {
        if (!class_exists('TGS_POS_Event_Logger')) {
            return;
        }
        
        // Soft delete
        global $wpdb;
        $wpdb->update(
            $wpdb->prefix . 'local_ledger',
            ['deleted_at' => current_time('mysql', true)],
            ['ledger_id' => $ledger_id]
        );
        
        TGS_POS_Event_Logger::log_single_event(
            'wp_local_ledger',
            'DELETE',
            ['ledger_id' => $ledger_id]
        );
    }
}

// Initialize
TGS_POS_Sync_Integration::init();
```

**Load trong main plugin:**

```php
// tgs_pos.php
require_once plugin_dir_path(__FILE__) . 'includes/class-sync-integration.php';
```

---

## TESTING

### 1. Tạo order test

```php
// Tạo order mới
$order_id = create_test_order();

// Check outbox
SELECT * FROM wp_tgs_sync_outbox 
WHERE status = 'pending' 
ORDER BY created_at DESC LIMIT 5;

// Kết quả: 3-4 events (ledger, items, meta)
```

### 2. Push manual

- Vào **"Trạng thái Sync"**
- Click **"Push lên Hub"**
- Check outbox: status = `acked`

### 3. Check Hub

```sql
-- Trên Hub
SELECT * FROM wp_tgs_sync_log 
WHERE blog_id = 5 AND direction = 'push' 
ORDER BY created_at DESC LIMIT 10;
```

---

## CONFIG KEYS

**Check config:**
```sql
SELECT * FROM wp_options WHERE option_name LIKE 'tgs_pos_%';
```

**Keys:**
- `tgs_pos_hub_url` - Hub URL
- `tgs_pos_client_token` - Token
- `tgs_pos_blog_id` - Blog ID
- `tgs_pos_is_registered` - 1 = đã kết nối

---

**End of Integration Guide**
