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

---

## 4. Auto-Polling VietinBank khi QR hiện (1.0.0+)

> Chi tiết đầy đủ: xem `docs/vietinbank-polling.md`.

Khi nhân viên POS bán QR VietinBank và thanh toán chuyển khoản, POS tự gọi API VietinBank mỗi **3 giây** trong cửa sổ 5 phút của QR để:
- Match giao dịch thật với payment đang chờ.
- Tự settle + commit ledger khi match.
- Báo warning để staff kiểm tra khi có GD gần amount.

### 4.1 Phụ thuộc

- **Bắt buộc**: plugin `thanh-toan-chuyen-khoan` cài + active.
- **Bắt buộc**: tab **Thanh toán QR → VietinBank API** đã điền đủ 5 key bắt buộc (`vietinbank_client_id`, `vietinbank_username`, `vietinbank_password_hash`, `vietinbank_signature`, `vietinbank_merchant_id`).

### 4.2 Flow ngắn

```
QR hiện (5 phút) → startVtbPolling()
   │
   ▼ mỗi 3s
POST tgs_pos_vtb_check_payment
   │
   ├─ Server: login VietinBank (token cache 50')
   ├─ Server: search GD hôm nay
   ├─ So khớp 4 case:
   │   1. bill_code + amount match → settle + toast success
   │   2. bill_code + amount lệch  → toast warning (KHÔNG settle)
   │   3. chỉ amount khớp          → toast warning (KHÔNG settle)
   │   4. không match               → tiếp tục polling
   │
   ▼ Stop khi match / timeout 5' / staff bấm Huỷ
```

### 4.3 File liên quan

```
tgs_pos/
├── functions/ajax/class-tgs-pos-vietinbank-check.php   ← AJAX endpoint
├── assets/js/pos-vietinbank-check.js                   ← VTBPoller class
├── assets/css/pos-vietinbank-check.css                 ← toast UI
├── assets/js/pos-payment.js                            ← startVtbPolling()
└── assets/js/pos-order.js                              ← trigger sau QR
```

### 4.4 Hook do POS bắn ra (cho plugin khác lắng nghe)

POS không bắn hook ra ngoài — toàn bộ logic polling chỉ có trong scope POS. Nếu plugin khác (vd Woo, donation) muốn dùng cùng cơ chế, **tách sang plugin `tgs_bank_api`** là phương án đúng — xem `tgs_bank_api/docs/README.md`.

---

**End of Integration Guide**
