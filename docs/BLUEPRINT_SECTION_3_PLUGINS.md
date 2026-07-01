## 3. PLUGIN STRUCTURE

### 3.1. Plugin Local: `tgs-pos-sync` (Cài tại cửa hàng)

```
tgs-pos-sync/
├── tgs-pos-sync.php                    ← Main plugin file
├── includes/
│   ├── class-database-schema.php       ← Di chuyển từ tgs_shop_management
│   ├── class-sync-engine.php           ← Core đồng bộ
│   ├── class-sync-push.php             ← Local → Hub
│   ├── class-sync-pull.php             ← Hub → Local
│   ├── class-sync-ack.php              ← ACK/Retry logic
│   ├── class-hub-connector.php         ← Kết nối Hub (QR scan)
│   ├── class-queue-manager.php         ← Quản lý sync_outbox
│   ├── class-event-logger.php          ← Ghi log thay đổi
│   └── class-conflict-resolver.php     ← Xử lý xung đột
├── admin/
│   ├── class-setup-wizard.php          ← Wizard quét QR, kết nối Hub
│   ├── class-sync-dashboard.php        ← Dashboard trạng thái sync
│   └── views/
│       ├── setup-wizard.php
│       └── sync-dashboard.php
├── assets/
│   ├── css/
│   └── js/
└── README.md
```

### 3.2. Plugin Hub: `tgs-hub-api` (Cài trên Multisite)

```
tgs-hub-api/
├── tgs-hub-api.php                     ← Main plugin file
├── includes/
│   ├── class-rest-api.php              ← Đăng ký REST API endpoints
│   ├── class-auth-handler.php          ← Xác thực token
│   ├── class-push-handler.php          ← Xử lý push từ Local
│   ├── class-pull-handler.php          ← Xử lý pull về Local
│   ├── class-ack-handler.php           ← Xử lý ACK
│   ├── class-client-manager.php        ← Quản lý 70/650 cửa hàng
│   ├── class-token-generator.php       ← Tạo QR Code/Token
│   ├── class-idempotency.php           ← Chống duplicate
│   └── class-sync-coordinator.php      ← Điều phối sync
├── admin/
│   ├── class-client-dashboard.php      ← Xem danh sách cửa hàng
│   ├── class-sync-monitor.php          ← Monitor sync realtime
│   └── views/
│       ├── client-list.php
│       └── sync-monitor.php
├── api/
│   └── endpoints/
│       ├── auth.php                    ← POST /auth/register
│       ├── push.php                    ← POST /sync/push
│       ├── pull.php                    ← GET /sync/pull
│       └── ack.php                     ← POST /sync/ack
└── README.md
```
