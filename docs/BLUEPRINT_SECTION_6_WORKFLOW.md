## 6. SYNC WORKFLOW

### 6.1. Luồng kết nối ban đầu (Setup)

```
┌─────────────────────────────────────────────────────────────────┐
│  BƯỚC 1: Tạo client trên Hub                                    │
│  [Admin Hub] → Tạo blog_id mới → Sinh QR Code                  │
│  QR chứa: setup_token + hub_url + branch_name                   │
└─────────────────────────────────────────────────────────────────┘
                            ↓
┌─────────────────────────────────────────────────────────────────┐
│  BƯỚC 2: Cài đặt Local POS                                      │
│  [Cửa hàng] → Cài Docker + WordPress + Plugin tgs-pos-sync     │
└─────────────────────────────────────────────────────────────────┘
                            ↓
┌─────────────────────────────────────────────────────────────────┐
│  BƯỚC 3: Quét QR Code                                           │
│  [Local] Setup Wizard → Quét QR → POST /auth/register          │
│  Gửi: setup_token + store_name + device_info                    │
└─────────────────────────────────────────────────────────────────┘
                            ↓
┌─────────────────────────────────────────────────────────────────┐
│  BƯỚC 4: Hub xác thực & trả về config                          │
│  [Hub] Validate token → Tạo client_token                        │
│  Response: client_token, blog_id, store_id, hub_url             │
└─────────────────────────────────────────────────────────────────┘
                            ↓
┌─────────────────────────────────────────────────────────────────┐
│  BƯỚC 5: Local lưu config & khởi tạo                           │
│  [Local] Lưu vào wp_tgs_hub_connection                          │
│  [Local] Kích hoạt class-database-schema.php → Tạo bảng        │
└─────────────────────────────────────────────────────────────────┘
                            ↓
┌─────────────────────────────────────────────────────────────────┐
│  BƯỚC 6: Pull dữ liệu ban đầu                                   │
│  [Local] GET /sync/pull (lần đầu)                               │
│  Pull: Products, Customers, Categories, Price List              │
└─────────────────────────────────────────────────────────────────┘
                            ↓
┌─────────────────────────────────────────────────────────────────┐
│  HOÀN TẤT: Sẵn sàng bán hàng                                    │
│  [Local] Hiển thị: "✓ Đã kết nối Hub - Sẵn sàng bán hàng"     │
└─────────────────────────────────────────────────────────────────┘
```

### 6.2. Luồng PUSH (Local → Hub)

**Trigger:** Mỗi khi INSERT/UPDATE/DELETE bảng TGS

```php
// Hook WordPress (ví dụ)
add_action('tgs_after_order_create', function($order_id, $order_data) {
    TGS_Event_Logger::log([
        'table_name' => 'wp_tgs_orders',
        'record_id' => $order_id,
        'action' => 'insert',
        'payload' => $order_data
    ]);
}, 10, 2);
```

**Flow:**

```
1. [Local] Nhân viên tạo đơn hàng
     ↓
2. [Local] Ghi vào wp_tgs_orders (local DB)
     ↓
3. [Local] Hook trigger → TGS_Event_Logger::log()
     ↓
4. [Local] Ghi vào wp_tgs_sync_outbox:
   {
     "event_id": "evt_01J2K3L4M5N6",
     "table_name": "wp_tgs_orders",
     "record_id": 123,
     "action": "insert",
     "payload": {...},
     "created_at": "2026-07-01T10:30:00"
   }
     ↓
5. [Sync Worker] Kiểm tra kết nối internet
   - CÓ MẠNG → Tiếp tục bước 6
   - MẤT MẠNG → Dừng, queue trong outbox
     ↓
6. [Local] Lấy batch 50 events từ outbox
     ↓
7. [Local] POST /sync/push với batch events
     ↓
8. [Hub] Nhận request → Xác thực token
     ↓
9. [Hub] Kiểm tra idempotency (event_id đã tồn tại?)
   - Đã tồn tại → Trả ACK, không tạo lại
   - Chưa tồn tại → Tiếp tục bước 10
     ↓
10. [Hub] Apply changes vào blog tương ứng (blog_id)
    - switch_to_blog($blog_id)
    - Insert/Update/Delete vào wp_{blog_id}_tgs_orders
    - restore_current_blog()
     ↓
11. [Hub] Ghi log vào wp_tgs_sync_log
     ↓
12. [Hub] Response: {"success": true, "accepted": ["evt_xxx"]}
     ↓
13. [Local] Nhận ACK → Xóa event khỏi wp_tgs_sync_outbox
     ↓
14. [Local] Cập nhật wp_tgs_sync_state (last_push_at, last_push_id)
```

### 6.3. Luồng PULL (Hub → Local)

**Trigger:** 
- WP-Cron mỗi 5 phút
- Hoặc click "Đồng bộ ngay"

**Flow:**

```
1. [Local] Sync Worker chạy (mỗi 5 phút)
     ↓
2. [Local] Đọc wp_tgs_sync_state → Lấy last_pull_id
     ↓
3. [Local] GET /sync/pull?last_pull_id=12345&limit=100
     ↓
4. [Hub] Nhận request → Xác thực token
     ↓
5. [Hub] Query wp_{blog_id}_tgs_sync_log
   WHERE id > 12345 AND direction = 'pull'
   ORDER BY id ASC LIMIT 100
     ↓
6. [Hub] Response: {"changes": [...], "next_pull_id": 12445}
     ↓
7. [Local] Nhận response → Ghi vào wp_tgs_sync_inbox
     ↓
8. [Local] Apply từng change:
   
   FOR EACH change IN inbox:
     IF change.action == 'insert':
       - Kiểm tra record đã tồn tại? (theo hub_id)
       - Chưa có → INSERT
       - Đã có → Skip (hoặc log conflict)
     
     ELSE IF change.action == 'update':
       - Kiểm tra timestamp conflict
       - hub_updated_at > local_updated_at → UPDATE
       - Ngược lại → Log conflict, giữ local
     
     ELSE IF change.action == 'delete':
       - Soft delete hoặc hard delete
     ↓
9. [Local] Lưu ID mapping vào wp_tgs_id_map
   (local_id ↔ hub_id)
     ↓
10. [Local] Cập nhật inbox.status = 'applied'
     ↓
11. [Local] POST /sync/ack {applied_change_ids: [...]}
     ↓
12. [Hub] Nhận ACK → Đánh dấu đã sync
     ↓
13. [Local] Cập nhật wp_tgs_sync_state.last_pull_id = 12445
```

### 6.4. Xử lý xung đột (Conflict Resolution)

**Quy tắc theo loại dữ liệu:**

| Loại dữ liệu | Quy tắc | Lý do |
|--------------|---------|-------|
| **Đơn hàng (Orders)** | LOCAL thắng | Có bill thực tế, thanh toán thực |
| **Khách hàng (Customers)** | MERGE theo SĐT/Email | Merge thông minh, không ghi đè |
| **Sản phẩm (Products)** | HUB thắng | Master data quản lý tập trung |
| **Giá bán (Prices)** | HUB thắng | Chuỗi quản lý tập trung |
| **Tồn kho (Inventory)** | MOVEMENT-based | Sync theo lịch sử nhập/xuất, KHÔNG ghi đè số lượng |

**Logic xử lý:**

```php
// Ví dụ: Conflict khi pull product từ Hub
if ($change['action'] === 'update' && $change['table_name'] === 'wp_tgs_products') {
    $hub_updated_at = strtotime($change['hub_updated_at']);
    $local_updated_at = strtotime($local_product['updated_at']);
    
    if ($hub_updated_at > $local_updated_at) {
        // Hub mới hơn → Apply change
        $this->apply_update($change);
    } else {
        // Local mới hơn → Log conflict, giữ local
        $this->log_conflict([
            'type' => 'timestamp_conflict',
            'table' => 'wp_tgs_products',
            'local_updated_at' => $local_updated_at,
            'hub_updated_at' => $hub_updated_at,
            'resolution' => 'keep_local'
        ]);
    }
}
```

### 6.5. Retry Logic

**Khi Push thất bại:**

```
1. Event vẫn nằm trong wp_tgs_sync_outbox
2. Tăng attempts += 1
3. Retry theo exponential backoff:
   - Lần 1: Chờ 30 giây
   - Lần 2: Chờ 1 phút
   - Lần 3: Chờ 5 phút
   - Lần 4: Chờ 15 phút
   - Lần 5+: Chờ 30 phút
4. Sau 10 lần thất bại → Đánh dấu error, gửi alert admin
```

**Khi Pull thất bại:**

```
1. Change vẫn nằm trong wp_tgs_sync_inbox
2. Ghi error_message
3. Admin có thể xem log và manual apply hoặc skip
```

### 6.6. Luồng bán hàng một ngày

```
08:00 - MỞ CA
  [Local] Nhân viên mở POS
  [Local] Kiểm tra tồn đầu ca
  [Sync] Pull cấu hình mới (nếu có mạng)

08:30-17:00 - BÁN HÀNG
  [Local] Quét sản phẩm → Tạo đơn → Thanh toán → In bill
  [Local] Ghi order local
  [Local] Ghi inventory movement
  [Local] Event → sync_outbox
  
  [Sync Worker] Mỗi 5 phút:
    - Có mạng → Push batch events
    - Mất mạng → Queue tiếp
    - Giao diện hiện: "Chưa đồng bộ (23 đơn)"

17:00 - MẤT MẠNG
  [Local] POS VẪN BÁN BÌNH THƯỜNG
  [Sync] Tất cả events queue trong outbox
  [UI] Hiển thị: "⚠ Mất mạng - Đơn hàng sẽ đồng bộ khi có mạng"

18:00 - CÓ MẠNG LẠI
  [Sync Worker] Phát hiện internet
  [Sync] Push toàn bộ queue (50 events/batch)
  [Hub] Nhận và ACK
  [UI] Hiển thị: "✓ Đã đồng bộ 87 đơn hàng"

20:00 - CHỐT CA
  [Local] Tổng hợp doanh thu, tiền mặt, tồn
  [Local] Push báo cáo cuối ngày lên Hub
  [Hub] Lưu báo cáo
```

---

## 7. SECURITY (Bảo mật)

### 7.1. HTTPS bắt buộc

- Hub PHẢI chạy HTTPS (Let's Encrypt)
- Reject mọi HTTP request

### 7.2. Token Authentication

**Client Token:**
- 64 ký tự random (SHA256)
- Gắn với blog_id + store_id
- Lưu trong wp_tgs_hub_connection (Local)
- Lưu trong wp_tgs_hub_clients (Hub)

**Header bắt buộc:**
```
Authorization: Bearer {client_token}
X-Blog-ID: {blog_id}
X-Store-ID: {store_id}
```

### 7.3. Signature (HMAC)

Với request quan trọng (Push), cần thêm chữ ký:

```php
$payload = json_encode($events);
$signature = hash_hmac('sha256', $payload, $client_token);

// Header
X-Signature: {$signature}
```

Hub verify:
```php
$expected = hash_hmac('sha256', $request_body, $client_token);
if (!hash_equals($expected, $request_signature)) {
    return new WP_Error('invalid_signature');
}
```

### 7.4. Rate Limit

- 60 request/phút/client
- 1000 request/giờ/client
- Vượt quá → HTTP 429

### 7.5. Idempotency Key

- Mỗi event có event_id duy nhất
- Hub kiểm tra duplicate trước khi apply
- Tránh tạo trùng đơn khi retry

### 7.6. Revoke Device

Admin Hub có thể revoke client:
```sql
UPDATE wp_tgs_hub_clients 
SET is_active = 0 
WHERE client_token = 'xxx';
```

→ Request tiếp theo từ Local sẽ nhận HTTP 401

### 7.7. Rotate Token

Sau 90 ngày, tự động rotate token:
- Hub sinh token mới
- Trả về trong response Pull
- Local cập nhật token mới

---

## 8. DEPLOYMENT PLAN

### 8.1. Phase 1: Phát triển Plugin (Sprint 1-2)

**Week 1-2: Plugin Local (`tgs-pos-sync`)**
- [ ] Tạo cấu trúc plugin
- [ ] Di chuyển `class-tgs-database.php`
- [ ] Implement `class-hub-connector.php` (QR scan)
- [ ] Setup Wizard UI
- [ ] Tạo 4 bảng sync (log, state, outbox, inbox)

**Week 3-4: Plugin Hub (`tgs-hub-api`)**
- [ ] Tạo cấu trúc plugin
- [ ] REST API endpoints (auth, push, pull, ack)
- [ ] Token generator + QR Code
- [ ] Client dashboard
- [ ] Sync monitor

### 8.2. Phase 2: Sync Engine (Sprint 3-4)

**Week 5-6: Push/Pull Logic**
- [ ] `class-sync-push.php` (Local → Hub)
- [ ] `class-sync-pull.php` (Hub → Local)
- [ ] `class-sync-ack.php` (ACK/Retry)
- [ ] Event logger (Hook after create/update/delete)
- [ ] Queue manager (Outbox/Inbox)

**Week 7-8: Conflict & Testing**
- [ ] Conflict resolver
- [ ] ID mapping (Local ↔ Hub)
- [ ] Test 2 cửa hàng thật
- [ ] Test offline → online transition

### 8.3. Phase 3: Pilot (Sprint 5)

**Week 9-10: Triển khai 5 cửa hàng thử nghiệm (Phú Thọ)**
- [ ] Cài Docker trên 5 máy
- [ ] Kết nối Hub
- [ ] Monitor sync 7 ngày
- [ ] Thu thập feedback

### 8.4. Phase 4: Rollout (Sprint 6-8)

**Week 11-16: Triển khai 70 cửa hàng Phú Thọ**
- [ ] Batch 1: 20 cửa hàng (tuần 11-12)
- [ ] Batch 2: 25 cửa hàng (tuần 13-14)
- [ ] Batch 3: 25 cửa hàng (tuần 15-16)
- [ ] Monitor & support

### 8.5. Phase 5: Scale (Sprint 9+)

**Week 17+: Mở rộng 650 cửa hàng**
- [ ] Tối ưu database (index, reporting table)
- [ ] Tăng server resource (Hub)
- [ ] Triển khai từng chi nhánh
- [ ] Monitor performance

---

## 9. CÂU HỎI CẦN XÁC NHẬN

### 9.1. Database Schema

**Câu hỏi:** Trong `class-tgs-database.php`, có bao nhiêu bảng? Bảng nào ưu tiên sync trước?

**Gợi ý:** Ưu tiên sync:
1. Products, Categories (Master data)
2. Customers (nếu có CRM)
3. Orders, Order Items (Transaction data - chỉ push)
4. Inventory Movements (push)
5. Payments (push)

### 9.2. Conflict Resolution

**Câu hỏi:** Anh muốn xử lý xung đột tự động (Last Write Wins) hay manual (Admin chọn)?

**Đề xuất:** 
- **Auto:** Last Write Wins (Hub timestamp > Local timestamp)
- **Manual:** Chỉ với Orders (vì có tiền thật)

### 9.3. Soft Delete vs Hard Delete

**Câu hỏi:** Khi xóa dữ liệu, anh muốn soft delete (đánh dấu deleted_at) hay hard delete?

**Đề xuất:** Soft delete cho Orders, Customers (audit trail)

### 9.4. Real-time vs Polling

**Câu hỏi:** Đồng bộ polling 5 phút/lần có đủ, hay cần real-time (WebSocket)?

**Đề xuất:** Polling 5 phút cho MVP, WebSocket cho Phase 5

### 9.5. Bandwidth Limit

**Câu hỏi:** Có giới hạn kích thước payload không? (VD: 10MB/request)

**Đề xuất:** Limit 5MB/request, batch 50 events/request

### 9.6. Docker Image

**Câu hỏi:** Anh có sẵn Dockerfile hay em tạo mới?

**Gợi ý Dockerfile:**
```dockerfile
FROM wordpress:latest
RUN apt-get update && apt-get install -y cron
COPY plugins/tgs-pos-sync /var/www/html/wp-content/plugins/
```

---

## 10. NEXT STEPS

Sau khi anh confirm các câu hỏi trên, em sẽ:

1. ✅ Đọc `class-tgs-database.php` để list ra tất cả bảng
2. ✅ Tạo plugin `tgs-pos-sync` (structure)
3. ✅ Tạo plugin `tgs-hub-api` (structure)
4. ✅ Implement kết nối QR Code
5. ✅ Implement Sync Engine cơ bản

**Anh review Blueprint này và cho feedback em nhé!** 🙏
