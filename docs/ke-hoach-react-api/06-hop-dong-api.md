# 06. Hợp đồng API `/api/v1/pos/*`

> **🧪 Tình trạng 23/10/2026: CHƯA có endpoint nào.** Tất cả chạy bằng fake API (MSW) trong `tgs-pos-react` theo đúng hợp đồng dưới đây ([13](13-fake-api.md)).
> - **Nhóm A, dữ liệu nguồn do kế toán cung cấp** (D10): §2.1 `bootstrap`, §2.2 danh mục + **tồn**, §2.3 **giá / khuyến mãi**, phần đọc của §2.4 khách hàng, `tax-lookup`, `reports/policies`.
> - **Nhóm B, nghiệp vụ POS ghi:** phần còn lại.
> - **§2.14 "Đồng bộ từ WordPress" không còn thuộc phạm vi POS** (D10): bên kế toán tự quyết nguồn danh mục.
> - **Trừ tồn** khi tạo đơn, hoàn, chuyển kho, xuất điều chỉnh do **bên kế toán** làm bên trong các endpoint ghi (D11).
> - Bảng theo dõi endpoint nào đã có bản thật: [13](13-fake-api.md) §3.

## 1. Quy ước

Kế thừa nguyên quy ước của tgs-ketoan (`KT\docs\api\01-quy-uoc.md`, `apps/api/src/core/http.ts`).

**Khuôn phản hồi:**
- Thành công: `{ ok: true, data, meta? }`.
- Lỗi: `{ ok: false, error: { code, message, details } }`. `message` viết bằng tiếng Việt và hiển thị được ngay cho người dùng.

**Mã lỗi:**
- Có sẵn: `VALIDATION_ERROR`, `UNAUTHORIZED`, `FORBIDDEN`, `NOT_FOUND`, `CONFLICT`, `PERIOD_LOCKED`.
- Thêm cho POS:

| Mã | HTTP | Khi nào |
|---|---|---|
| `OUT_OF_STOCK` | 409 | Tồn không đủ |
| `PRICE_CHANGED` | 409 | Giá server tính lệch giá client gửi |
| `TAX_NOT_DECLARED` | 422 | Có dòng chưa khai thuế suất |
| `NOT_SELLABLE` | 422 | Mặt hàng chỉ dùng xuất điều chỉnh |
| `PROMOTION_INCOMPLETE` | 422 | Còn khuyến mãi chưa chọn đủ |
| `GIFT_NOT_APPROVED` | 409 | Quà ngoài chưa được duyệt |
| `DUPLICATE_SALE_SUSPECTED` | 409 | Nghi trùng đơn |
| `BELOW_MIN_TOTAL` | 422 | Tổng dưới mức tối thiểu |
| `SALE_WINDOW_CLOSED` | 403 | Ngoài khung giờ bán |
| `RETURN_EXPIRED` | 422 | Quá hạn hoàn |
| `QR_EXPIRED` | 409 | Mã QR đã hết hạn |
| `PAYMENT_MISMATCH` | 409 | Số tiền ngân hàng báo về lệch |
| `APPROVAL_REQUIRED` | 403 | Cần quản lý xác nhận |
| `IDEMPOTENCY_REPLAY` | 200 | Trả lại kết quả cũ, kèm header `Idempotent-Replayed: true` |

Mỗi mã lỗi ứng với một câu trong `pos-core/messages/vi.ts` ([02](02-khao-sat-man-ban-hang.md) §3).

**Header:**
- `Authorization: Bearer <JWT>`.
- `X-Branch: <code>`: chi nhánh đang thao tác. Phải nằm trong `user_branches`.
- `X-Device-Id`.
- `Idempotency-Key: <uuid>`: **bắt buộc với mọi POST / PUT ghi nghiệp vụ.**

**Phân trang:**
- Danh sách thường: `page`, `pageSize` (≤ 200). `meta = {page, pageSize, total, sums?}`; `sums` là tổng cho footer bảng.
- Đồng bộ: `cursor`.

**Lọc theo cột của smart-grid:** query `filter[col]=op:value` với op ∈ `contains, eq, ne, lt, lte, gt, gte, ncontains, starts, ends, like, regex, empty, notempty, in`. Server áp vào whitelist cột của từng báo cáo, giữ đúng tính năng lọc hiện có.

**Xuất Excel:** client dựng file từ `?pageSize=all&format=json` (giới hạn 50k dòng). Báo cáo lớn hơn thì gọi `POST /pos/exports` → job → link tải.

**Kiểu dữ liệu:** toàn bộ schema zod nằm ở `packages/contracts/src/pos/`. Swagger tự sinh tại `/api/docs`.

## 2. Danh sách endpoint

### 2.1 Phiên, khởi động

| Method | Path | Mô tả | Thay cho |
|---|---|---|---|
| POST | `/pos/auth/exchange` | vé SSO WP → `{accessToken, refreshToken, user, branches}` | nonce + cookie WP |
| POST | `/pos/auth/refresh` | | `check_session` (60 giây) |
| POST | `/pos/auth/logout` | thu hồi phiên, ghi lý do | `log_logout_reason` |
| POST | `/pos/auth/login` | (mobile) username / mật khẩu / PIN + device | — |
| POST | `/pos/auth/approve` | PIN quản lý → `approvalToken` dùng một lần | mật khẩu viết cứng |
| POST | `/pos/auth/change-password` | | `tgs_landing_change_password` |
| GET | `/pos/bootstrap` | shop, user, menu theo quyền, HTTT, lý do xuất, nguồn bán, cấu hình bill / QR / theme, ký hiệu HĐ, min total, số phiếu dự phòng, phiên bản catalog | `posTailwindConfig`, `get_payment_gateways`, `get_next_sale_code` |
| GET | `/pos/events` | SSE: `stock.changed`, `price.changed`, `catalog.version`, `payment.confirmed`, `transfer.incoming`, `session.revoked` | các vòng polling |

### 2.2 Danh mục

| Method | Path | Mô tả | Thay cho |
|---|---|---|---|
| GET | `/pos/catalog/snapshot` | toàn bộ catalog của chi nhánh (gzip, kèm `cursor`) | `get_all_products` |
| GET | `/pos/catalog/changes?since=` | delta + tombstone | — |
| GET | `/pos/catalog/search?q=` | tìm trên server khi RAM không thấy | `search_products` |
| GET | `/pos/catalog/barcode/:code` | mã chính / mã lô / mã HSD con | `search_by_lot_barcode` |
| GET | `/pos/catalog/products/:id/lots?qty&search` | | `get_product_lots` |
| GET | `/pos/catalog/products/:id/hsd-children` | | `get_hsd_children` |
| GET | `/pos/catalog/categories` | | `get_categories` |
| GET | `/pos/stock?skus=` | tồn tức thời + đang giữ + giá / ĐVT mới nhất | `get_stock_for_skus`, `get_products_by_category` (polling) |
| GET | `/pos/catalog/top-sellers?period=` | mobile, màn tổng quan | `get_products_by_category period` |

### 2.3 Tính giá, khuyến mãi, kiểm giỏ

| Method | Path | Mô tả | Thay cho |
|---|---|---|---|
| POST | `/pos/pricing/quote` | giỏ nháp → giá, thuế, KM có thể áp dụng (danh sách lựa chọn quà / giá), lỗi chặn, cảnh báo đổi tồn / giá / ĐVT | `check_promotions` + `ensureCartReady` |
| POST | `/pos/pricing/coupon` | áp mã | `apply_coupon` |
| GET | `/pos/customers/:id/points` | | `get_customer_points` |

`quote` không ghi gì, nên client gọi thoải mái (debounce). `POST /pos/orders` chạy lại đúng logic này.

### 2.4 Khách hàng

| Method | Path | Thay cho |
|---|---|---|
| GET | `/pos/customers?q=&scope=branch\|all` | `search_customer`, `customer_search_all` |
| GET | `/pos/customers/lookup?phone=` | `customer_resolve`, `global_customer_lookup` |
| POST | `/pos/customers` | `customer_create` / `save_customer`. Trùng SĐT thì trả 409 kèm `existing` |
| PATCH | `/pos/customers/:id` | sửa tại chỗ (tên / địa chỉ / MST / email) |
| GET | `/pos/customers/:id/orders?branch=&page=` | `get_customer_orders`, `global_customer_shop_orders` |
| GET | `/pos/customers/today` | `get_today_customers` |
| GET | `/pos/tax-lookup/:taxCode` | `lookup_tax_code` (+ cache phía server) |

### 2.5 Đơn bán

| Method | Path | Mô tả | Thay cho |
|---|---|---|---|
| POST | `/pos/orders/dup-check` | `{total, partnerId}` → đơn gần nhất trùng tiền | `check_dup_sale` |
| POST | `/pos/orders` | **tạo đơn** ([04](04-kien-truc-dich.md) §5). Body `OrderDraft`, xem §3 | `save_order` |
| GET | `/pos/orders/:id` | chi tiết + dòng + lô + thanh toán + HĐĐT + dữ liệu bill | `get_order_detail` |
| PATCH | `/pos/orders/:id/note` | | `update_order_note` |
| POST | `/pos/orders/:id/printed` | | `mark_order_printed` |
| POST | `/pos/orders/:id/lines/:lineId/move-to-z` | chuyển dòng 0đ sang bill Z | `move_line_to_promo_bill` |
| POST | `/pos/orders/:id/notify-zalo` | | `sale_bill_zalo_notify` |
| POST | `/pos/gift-approvals` | gửi duyệt quà ngoài | `gift_submit_for_approval` |
| GET | `/pos/gift-approvals/:saleCode` | | `gift_check_approval` |

### 2.6 Thanh toán

| Method | Path | Thay cho |
|---|---|---|
| GET | `/pos/orders/:id/payments` | `get_order_payments` |
| POST | `/pos/orders/:id/payments` | `add_order_payment(_multi)`: thu thêm, một hoặc nhiều dòng |
| POST | `/pos/orders/:id/payment-intents` | `create_order_payment_qr`, `regenerate_payment_qr`: QR mới 5 phút |
| GET | `/pos/payment-intents/:id` | `check_payment_status`, `vtb_check_payment` (dự phòng khi SSE rớt) |
| POST | `/pos/payment-intents/:id/confirm` | xác nhận tay (cần `approvalToken` hoặc quyền) → commit đơn |
| PATCH | `/pos/payments/:id/method` | `update_receipt_method`, `split_receipt_method` |
| POST | `/pos/webhooks/vietinbank` | (public, có chữ ký) ngân hàng báo có |
| GET | `/pos/bank-transactions?from&to&page` | `vtb_list_transactions` |

### 2.7 Hoàn và đổi trả

| Method | Path | Thay cho |
|---|---|---|
| GET | `/pos/orders/:id/returnable` | `prepare_return_order`, `exchange_prepare_sale` |
| POST | `/pos/returns` | `commit_return_order`. `kind=plain` cần quyền `pos:return-plain` |
| POST | `/pos/orders` với `exchange: {returnLines…}` | `exchange_commit`, `pending_exchange`: hoàn + bán mới trong một transaction |
| GET | `/pos/returns?…` , `/pos/returns/:id` | `list_return_orders`, `get_return_detail` |
| POST | `/pos/returns/:id/refund` | `return_payment_save` |

### 2.8 Hoá đơn điện tử

| Method | Path | Thay cho |
|---|---|---|
| GET | `/pos/einvoices/review/:orderId` | `viettel_pos_get_items_for_review` |
| POST | `/pos/einvoices/issue` | `{orderId, buyer, excludedLineIds, forceUnder24}` → job (`viettel_send_from_sale`) |
| PATCH | `/pos/orders/:id/lines/danger-flags` | `viettel_pos_update_danger_flags` |
| GET | `/pos/einvoices?from&to&status` | `viettel_pos_list_statuses` (màn Kiểm tra gửi thuế, chốt ca) |
| GET | `/pos/einvoices/:id` (+ `/log`, `/pdf`) | `viettel_get_sale_debug_log`, `preview_invoice_pdf` |
| POST | `/pos/einvoices/:id/retry`, `/email`, `/recover-number`, `/replacement`, `/date` | `retry_invoice`, `send_invoice_email(_portal)`, `recover_invoice_no`, `import_replacement`, `update_invoice_date` (2 cái cuối cần `approvalToken`) |
| POST | `/pos/einvoices/return-adjustment/:returnId` (+ preview) | `viettel_confirm_return_adjustment`, `preview_return_adjustment` |

### 2.9 Kho

| Method | Path | Thay cho |
|---|---|---|
| GET | `/pos/stock/report?groups=&special_from&special_to` | `stock_report`, `stock_moved_skus` |
| GET | `/pos/stock/ledger?from&to&q` | `stock_ledger_report` |
| GET | `/pos/stock/card?sku&from&to` (+ `/docs/:ref`) | `stock_card_report`, `stock_card_doc`, `stock_card_search` |
| GET | `/pos/stock/expiring?hsd=&groups=` | `get_expiring_products` |
| GET / PUT | `/pos/stock/check-marks` | `stock_check_mark(s)`, `stock_lookup_code` (kiểm hàng trên mobile) |
| GET / POST | `/pos/stock/adjustments` (+ `/:id`, `/context`) | `adj_export_*` |
| POST | `/pos/stock/counts` | phiếu cân / kiểm kê (recon settle, fake stock ở môi trường test) |
| GET / PUT | `/pos/stock/shelf-layout` (+ `/sources`) | `shelf_layout_*` |

### 2.10 Chuyển kho, đề nghị

| Method | Path | Thay cho |
|---|---|---|
| GET | `/pos/transfers?direction=&status=&from&to` | `internal_transfer_list` |
| GET | `/pos/transfers/report` | `internal_transfer_report` |
| GET | `/pos/transfers/:id` (+ `/log`) | `internal_transfer_detail`, `transfer_log` |
| POST | `/pos/transfers/:id/approve-export` / `approve-receive` / `reject` / `cancel` / `restore` / `unapprove` | các action `internal_transfer_*` (3 cái cuối cần `approvalToken`) |
| PATCH | `/pos/transfers/:id/notes` | `internal_transfer_save_notes` |
| GET / POST / PUT | `/pos/stock-requests` (+ `/:id`, `/destinations`) | `poa_*` |

### 2.11 Tiền

| Method | Path | Thay cho |
|---|---|---|
| GET | `/pos/cash-fund?from&to` | `cash_fund_state` |
| POST / DELETE | `/pos/cash-fund/entries` | `cash_fund_add_entry`, `cash_fund_delete_entry` |
| PUT | `/pos/cash-fund/settings` | `cash_fund_save_settings` |
| GET / POST / PUT | `/pos/cash-transfers` (+ `/bootstrap`) | `ct_list`, `ct_save`, `ct_update` (dùng lại logic `documents/cash-transfers`) |
| POST | `/pos/shifts/close` | `shift_close_forced` + chốt ca thường (trả về file tồn) |

### 2.12 Báo cáo

| Method | Path | Màn |
|---|---|---|
| GET | `/pos/reports/dashboard?from&to&groups&tab` (+ `/hourly`) | Tổng quan, Giờ đông khách |
| GET | `/pos/reports/orders` | Đơn hàng |
| GET | `/pos/reports/sales-lines?kind=sale\|return\|all` | Báo cáo bán hàng |
| GET | `/pos/reports/sales-summary` | Tổng hợp bán hàng |
| GET | `/pos/reports/collections` | BC thu tiền |
| GET | `/pos/reports/by-category`, `/daily` | Theo danh mục, Doanh số ngày |
| GET | `/pos/reports/cskh` | Sổ CSKH |
| GET | `/pos/reports/customers` | Khách hàng |
| GET | `/pos/reports/policies` (+ `/stats`, `/orders`) | Chính sách bán hàng |
| GET | `/pos/reports/activity?from&to&act` (+ `/leaderboard`, `/me`) | Nhật ký hoạt động |
| POST | `/pos/activity` (batch) | `log_activity_batch` |
| POST | `/pos/exports` | xuất Excel lớn chạy nền |

### 2.13 Cấu hình

| Method | Path | Thay cho |
|---|---|---|
| GET / PUT | `/pos/settings/receipt` | `save_receipt_settings` |
| GET / PUT | `/pos/settings/theme` | `save_shop_theme`, `save_theme_color` |
| GET / PUT | `/pos/settings/qr` | `qr_front_save` (+ upload ảnh) |
| GET / PUT | `/pos/admin/qr-review` | `qr_review`, `qr_rescan` (màn quản trị) |
| GET / PUT | `/pos/admin/user-branches` | `site_permission_*` |

### 2.14 Đồng bộ từ WordPress (khoá API scope `pos:sync`): ⚠ ngoài phạm vi POS từ D10, giữ lại để bên kế toán tham khảo

| Method | Path | Mô tả |
|---|---|---|
| PUT | `/pos/sync/products` (≤ 2.000 / lô) | upsert SP + ĐVT + barcode |
| PUT | `/pos/sync/price-lists` | |
| PUT | `/pos/sync/promotions` | snapshot chính sách bán hàng |
| PUT | `/pos/sync/lots` | |
| PUT | `/pos/sync/categories`, `/strategic-groups`, `/material-policy`, `/stock-max`, `/under24` | |
| POST | `/pos/sync/transfers` | **chỉ trong giai đoạn chuyển tiếp**: phiếu chuyển kho còn ở WP ([09](09-migration-va-lo-trinh.md) §3) |
| GET | `/pos/sync/state` | cursor và checksum từng entity, để WP biết cần đẩy lại gì |

## 3. `OrderDraft` (body tạo đơn)

```ts
// packages/contracts/src/pos/orders.ts (phác thảo)
const orderDraftSchema = z.object({
  id: z.string().uuid(),                       // client sinh (UUID v7)
  reservedCode: z.string().max(12).optional(), // số phiếu đã giữ chỗ (nếu có)
  businessDate: z.string(),                    // yyyy-mm-dd
  shift: z.enum(['morning', 'afternoon']),
  exportReasonCode: z.string().default('XBA'),
  saleSource: z.string().optional(),
  customer: z.union([
    z.object({ partnerId: z.string() }),
    z.object({ retail: z.literal(true) }),
    z.object({ phone: z.string(), name: z.string(), /* … tạo nhanh */ }),
  ]),
  buyer: buyerSchema.optional(),               // thông tin xuất HĐ (MST, tên cty, địa chỉ, email)
  lines: z.array(z.object({
    lineId: z.string().uuid(),
    productId: z.string(), sku: z.string(),
    unitName: z.string(), unitQty: z.number().positive(),
    lotIds: z.array(z.string()).optional(),
    manualDiscount: discountSchema.optional(),
    isManualGift: z.boolean().optional(),
    giftForLineId: z.string().uuid().optional(),
    note: z.string().optional(),
    clientUnitPrice: z.number(),               // để server so lệch giá → PRICE_CHANGED
  })),
  promotionSelections: z.array(promotionSelectionSchema), // quà / giá KM đã tick trong modal
  coupon: z.string().optional(),
  rewardSelections: z.array(z.string()).optional(),
  payment: z.discriminatedUnion('mode', [
    z.object({ mode: z.literal('cash'), cashGiven: z.number() }),
    z.object({ mode: z.literal('qr') }),       // → trả về payment intent
    z.object({ mode: z.literal('split'), parts: z.array(z.object({ method: z.string(), amount: z.number(), voucherCount: z.number().optional() })) }),
    z.object({ mode: z.literal('credit') }),   // Ghi (thu sau)
  ]),
  exchange: z.object({ originalOrderId: z.string(), lines: returnLinesSchema }).optional(),
  dupConfirmed: z.object({ againstOrderId: z.string(), answer: z.number() }).optional(),
  note: z.string().optional(),
  clientTotal: z.number(),
});
```

Response:

```ts
{
  order,                    // đầy đủ, đủ để in bill
  receipt,                  // dữ liệu bill từ pos-core/receipt.ts
  paymentIntent?,           // khi mode = qr / có phần QR
  nextReservedCodes,        // bù dải số phiếu
  einvoiceReview: { required, lines, warnings },
  pointsEarned?,
  issuedVouchers?,
}
```

**So với `save_order` cũ, những gì được bỏ:**
- không gửi giá trước thuế, thuế, tổng tính sẵn của từng dòng: server tự tính;
- không gửi `items` + `products` trùng lặp;
- bỏ `checkout_token` vì đã thay bằng `Idempotency-Key`;
- bỏ các cờ `htsoft_*`.
