# TGS POS SYNC - TECHNICAL REFERENCE

> Chi tiết kỹ thuật  
> Phiên bản: 1.0 | 2026-07-01

---

## DATABASE

### Hub Tables

**wp_tgs_hub_clients** - Shops đã kết nối
```sql
CREATE TABLE wp_tgs_hub_clients (
  id, blog_id, store_name, client_token, status, created_at, updated_at
);
```

**wp_tgs_sync_log** - Log sync
```sql
CREATE TABLE wp_tgs_sync_log (
  id, blog_id, event_id, table_name, action, payload, direction, created_at
);
```

### Local Tables

**wp_tgs_sync_outbox** - Events chờ push
```sql
CREATE TABLE wp_tgs_sync_outbox (
  id, event_id, transaction_id, table_name, operation, data, 
  status (pending/sent/acked), created_at
);
```

**Config lưu trong wp_options:**
- `tgs_pos_hub_url`
- `tgs_pos_client_token`
- `tgs_pos_blog_id`
- `tgs_pos_is_registered`
- `tgs_pos_last_pull_global_data_at`

---

## API ENDPOINTS

### Hub API

**POST /wp-json/tgs-hub/v1/auth/register**
```json
Request: {"setup_token": "abc", "store_name": "Shop 1"}
Response: {"client_token": "xyz", "blog_id": 5}
```

**POST /wp-json/tgs-hub/v1/sync/push**
```json
Headers: Authorization: Bearer {client_token}
Request: {"events": [{event_id, table_name, operation, data}]}
Response: {"accepted": ["evt_1"], "rejected": []}
```

**GET /wp-json/tgs-hub/v1/sync/pull-schema?since=2026-07-01**
```json
Headers: Authorization: Bearer {client_token}, X-Blog-ID: 5
Response: {
  "sql_statements": {...},
  "global_data": {
    "categories": [...],
    "products": [...]
  }
}
```

---

## CODE EXAMPLES

### Push order từ tgs_pos

```php
// Sau khi tạo order
do_action('tgs_after_order_create', $ledger_id, $order_data, $items, $metas);

// Hook sẽ log vào outbox
TGS_POS_Event_Logger::log_order_transaction($order_data, $items, $metas);

// Cron push lên Hub
TGS_POS_Push_Collector::push();
```

### Pull incremental

```php
// Pull data mới từ Hub
$result = TGS_POS_Schema_Manager::pull_and_apply();

// Kết quả
$result['data']['global_data_upserted']['products']['inserted']; // 10
$result['data']['batch_count']; // 1
```

---

## TROUBLESHOOTING

**Check outbox:**
```sql
SELECT * FROM wp_tgs_sync_outbox WHERE status = 'pending';
```

**Check config:**
```sql
SELECT * FROM wp_options WHERE option_name LIKE 'tgs_pos_%';
```

**Reset watermark:**
```sql
DELETE FROM wp_options WHERE option_name = 'tgs_pos_last_pull_global_data_at';
```

**Check Hub log:**
```sql
SELECT * FROM wp_tgs_sync_log 
WHERE blog_id = 5 
ORDER BY created_at DESC LIMIT 20;
```

---

**End of Technical Reference**
