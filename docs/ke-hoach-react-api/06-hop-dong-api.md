# 06. Hợp đồng API `/api/v1/pos/*`

> **🧪 Tình trạng 27/10/2026: CHƯA có endpoint nào.** Tất cả chạy bằng fake API (MSW) trong `tgs_pos_react`, theo đúng hợp đồng dưới đây ([13](13-fake-api.md)). Bảng theo dõi endpoint nào đã có bản thật: [13](13-fake-api.md) §3.

Endpoint chia hai nhóm:
- **Nhóm A**: dữ liệu nguồn (D10): danh mục, giá, tồn, lô / HSD, định nghĩa khuyến mãi, phiếu kho (D16). Bên cung cấp chưa chốt (D13). Các mục §2.2, §2.3 (phần định nghĩa KM), §2.9, §2.10 và `reports/policies` thuộc nhóm này. Mục nào có ký hiệu **Ⓐ** là nhóm A.
- **Nhóm B**: nghiệp vụ POS do module `pos` làm. Là phần còn lại.

**Client chỉ gọi một gốc `/api/v1/pos/*`**, kể cả với endpoint nhóm A. Module `pos` chuyển tiếp nhóm A qua adapter `source-a/` ([04](04-kien-truc-dich.md) §2.1):
- [K] gọi hàm nội bộ;
- [W] gọi HTTP sang WP.

Nhờ vậy, chốt D13 kiểu nào thì client và hợp đồng dưới đây cũng không đổi; chỉ đổi adapter. Các lệnh **giữa** module `pos` và bên giữ tồn (reserve / release / confirm tồn) không lộ ra cho client và được mô tả ở [14](14-phu-luc-cho-nguon-nhom-a.md).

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
| `OUT_OF_STOCK` | 409 | Tồn không đủ (do bên giữ tồn trả về) |
| `PRICE_CHANGED` | 409 | Giá / KM server tính lệch so với client gửi, kể cả khi lệch do `core_version` khác |
| `TAX_NOT_DECLARED` | 422 | Có dòng chưa khai thuế suất |
| `NOT_SELLABLE` | 422 | Mặt hàng chỉ dùng xuất điều chỉnh |
| `PROMOTION_INCOMPLETE` | 422 | Còn khuyến mãi chưa chọn đủ |
| `GIFT_NOT_APPROVED` | 409 | Quà ngoài chưa được duyệt |
| `DUPLICATE_SALE_SUSPECTED` | 409 | Nghi trùng đơn |
| `BELOW_MIN_TOTAL` | 422 | Tổng dưới mức tối thiểu |
| `CASH_INSUFFICIENT` | 422 | Khách đưa ít hơn phải thu |
| `SALE_WINDOW_CLOSED` | 403 | Ngoài khung giờ bán |
| `RETURN_EXPIRED` | 422 | Quá hạn hoàn |
| `QR_EXPIRED` | 409 | Mã QR đã hết hạn |
| `PAYMENT_MISMATCH` | 409 | Số tiền ngân hàng báo về lệch |
| `APPROVAL_REQUIRED` | 403 | Cần quản lý xác nhận |
| `IN_PROGRESS` | 409 | Cùng `Idempotency-Key` đang được xử lý; client chờ rồi gửi lại đúng request đó |
| `IDEMPOTENCY_MISMATCH` | 422 | Cùng `Idempotency-Key` nhưng nội dung request khác |
| `SOURCE_A_UNAVAILABLE` | 503 | Không gọi được nguồn nhóm A (client cho bán tiếp bằng cache, đánh dấu chờ kiểm) |

Gửi lại đúng request đã thành công thì **không phải lỗi**: server trả lại đúng response cũ (HTTP như lần đầu), kèm header `Idempotent-Replayed: true`.

Mỗi mã lỗi ứng với một câu trong `src/core/messages/vi.ts` của `tgs_pos_react` ([02](02-khao-sat-man-ban-hang.md) §3). Gặp mã client chưa biết thì hiện `message` của server.

**Header:**
- `Authorization: Bearer <JWT>`.
- `X-Branch: <code>`: chi nhánh đang thao tác. Phải nằm trong `user_branches`.
- `X-Device-Id`.
- `Idempotency-Key: <uuid>`: **bắt buộc với mọi POST / PUT ghi nghiệp vụ.** Sinh mới cho **mỗi lần người dùng bấm** (mỗi lần thử thanh toán), và giữ nguyên khi tự gửi lại do lỗi mạng. Không dùng id của tab hay id của đơn làm key: id đơn đã nằm trong body và tự chống tạo trùng ([04](04-kien-truc-dich.md) §5).

**Phân trang:**
- Danh sách thường: `page`, `pageSize` (≤ 200). `meta = {page, pageSize, total, sums?}`; `sums` là tổng cho footer bảng.
- Đồng bộ: `cursor`.

**Lọc theo cột của smart-grid:** query `filter[col]=op:value` với op ∈ `contains, eq, ne, lt, lte, gt, gte, ncontains, starts, ends, like, regex, empty, notempty, in`. Server áp vào whitelist cột của từng báo cáo, giữ đúng tính năng lọc hiện có.

**Xuất Excel:** client dựng file từ `?pageSize=all&format=json` (giới hạn 50k dòng). Báo cáo lớn hơn thì gọi `POST /pos/exports` → job → link tải.

**Kiểu dữ liệu:** toàn bộ schema zod nằm ở `tgs-ketoan/packages/contracts/src/pos/`. Swagger tự sinh tại `/api/docs`. `tgs_pos_react` sinh kiểu TS từ file OpenAPI này ([12](12-tan-dung-tgs-pos-react.md) §4). Trước khi có API thật, file OpenAPI viết tay trong `tgs_pos_react` và là nguồn để làm handler MSW.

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
| GET | `/pos/bootstrap` | shop, user, menu theo quyền, HTTT, lý do xuất, nguồn bán, cấu hình bill / QR / theme, ký hiệu HĐ, min total, dải số phiếu, ca đang mở, `core_version`, phiên bản catalog và KM. **Không** chứa danh mục, giá (tải riêng, §2.2) | `posTailwindConfig`, `get_payment_gateways`, `get_next_sale_code` |
| GET | `/pos/events` | SSE: `payment.confirmed`, `order.created`, `session.revoked`; Ⓐ `stock.changed`, `price.changed`, `catalog.version`, `promotions.version`, `transfer.incoming` ([04](04-kien-truc-dich.md) §6) | các vòng polling |
| POST | `/pos/sequences/reserve` | `{kind, count}` → dải số phiếu cho máy ([05](05-mo-hinh-du-lieu-pg.md) §5) | `prefetchedSaleCodes` |

### 2.2 Danh mục, tồn Ⓐ

| Method | Path | Mô tả | Thay cho |
|---|---|---|---|
| GET | `/pos/catalog/snapshot` | toàn bộ catalog của chi nhánh (gzip, kèm `cursor`) | `get_all_products` |
| GET | `/pos/catalog/changes?since=` | delta + tombstone | — |
| GET | `/pos/catalog/search?q=` | tìm trên server khi cache không thấy | `search_products` |
| GET | `/pos/catalog/barcode/:code` | mã chính / mã lô / mã HSD con | `search_by_lot_barcode` |
| GET | `/pos/catalog/products/:id/lots?qty&search` | | `get_product_lots` |
| GET | `/pos/catalog/products/:id/hsd-children` | | `get_hsd_children` |
| GET | `/pos/catalog/categories` | | `get_categories` |
| GET | `/pos/stock?skus=` | tồn tức thời + đang giữ + giá / ĐVT mới nhất | `get_stock_for_skus`, `get_products_by_category` (polling) |
| GET | `/pos/catalog/top-sellers?period=` | mobile, màn tổng quan. Số liệu bán lấy từ module `pos` | `get_products_by_category period` |

### 2.3 Khuyến mãi, tính giá, kiểm giỏ

| Method | Path | Mô tả | Thay cho |
|---|---|---|---|
| GET | Ⓐ `/pos/promotions/definitions` (+ `/changes?since=`) | **định nghĩa** các chương trình đang / sắp chạy của chi nhánh: loại, điều kiện, lịch, chi nhánh, nhóm quà, phiên bản. Client lưu IndexedDB và chạy engine `@tgs/pos-core` (D14) | `check_promotions` (phần tải luật) |
| POST | `/pos/pricing/quote` | giỏ nháp → server tính bằng **cùng engine**, cộng tồn / giá live: lỗi chặn, cảnh báo đổi tồn / giá / ĐVT. Dùng ở bước Kiểm giỏ trước khi thanh toán (khi online) | `ensureCartReady` |
| POST | `/pos/pricing/coupon` | kiểm mã coupon | `apply_coupon` |
| GET | `/pos/customers/:id/points` | | `get_customer_points` |

Client tính khuyến mãi tại chỗ, kể cả khi online, nên modal Khuyến mãi không phải chờ mạng. `quote` không ghi gì; `POST /pos/orders` chạy lại đúng logic này.

### 2.4 Khách hàng (bên giữ khách: Q17)

| Method | Path | Thay cho |
|---|---|---|
| GET | `/pos/customers?q=&scope=branch\|all` | `search_customer`, `customer_search_all` |
| GET | `/pos/customers/lookup?phone=` | `customer_resolve`, `global_customer_lookup` |
| POST | `/pos/customers` | `customer_create` / `save_customer`. Trùng SĐT thì trả 409 kèm `existing` |
| PATCH | `/pos/customers/:id` | sửa tại chỗ (tên / địa chỉ / MST / email) |
| GET | `/pos/customers/:id/orders?branch=&page=` | `get_customer_orders`, `global_customer_shop_orders` |
| GET | `/pos/customers/today` | `get_today_customers` |
| GET | `/pos/tax-lookup/:taxCode` | `lookup_tax_code` (+ cache phía server) |

Hợp đồng không đổi dù Q17 chốt kiểu nào; chỉ đổi nơi module `pos` lấy dữ liệu.

### 2.5 Đơn bán

| Method | Path | Mô tả | Thay cho |
|---|---|---|---|
| POST | `/pos/orders/dup-check` | `{total, partnerId}` → đơn gần nhất trùng tiền | `check_dup_sale` |
| POST | `/pos/orders` | **tạo đơn** ([04](04-kien-truc-dich.md) §5). Body `OrderDraft`, xem §3 | `save_order` |
| GET | `/pos/orders/:id` | chi tiết + dòng + lô + thanh toán + HĐĐT + dữ liệu bill | `get_order_detail` |
| PATCH | `/pos/orders/:id/note` | | `update_order_note` |
| POST | `/pos/orders/:id/printed` | | `mark_order_printed` |
| POST | `/pos/orders/:id/lines/:lineId/move-to-z` | chuyển dòng 0đ sang bill Z | `move_line_to_promo_bill` |
| POST | `/pos/orders/:id/cancel` | huỷ đơn `awaiting_payment` (nhả tồn) | đóng modal QR |
| POST | `/pos/orders/:id/notify-zalo` | | `sale_bill_zalo_notify` |
| POST | `/pos/gift-approvals` | gửi duyệt quà ngoài | `gift_submit_for_approval` |
| GET | `/pos/gift-approvals/:saleCode` | | `gift_check_approval` |

### 2.6 Thanh toán

| Method | Path | Thay cho |
|---|---|---|
| GET | `/pos/orders/:id/payments` | `get_order_payments` |
| POST | `/pos/orders/:id/payments` | `add_order_payment(_multi)`: thu thêm, một hoặc nhiều dòng |
| POST | `/pos/orders/:id/payment-intents` | `create_order_payment_qr`, `regenerate_payment_qr`: QR mới 5 phút, gia hạn giữ tồn |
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

### 2.8 Hoá đơn điện tử (phía sau: Q3)

Hợp đồng giữ nguyên dù chọn hướng nào: chạy qua plugin Viettel cũ (job gọi sang WP sau khi mirror xong) hay port sang module `pos`.

| Method | Path | Thay cho |
|---|---|---|
| GET | `/pos/einvoices/review/:orderId` | `viettel_pos_get_items_for_review` |
| POST | `/pos/einvoices/issue` | `{orderId, buyer, excludedLineIds, forceUnder24}` → job (`viettel_send_from_sale`) |
| PATCH | `/pos/orders/:id/lines/danger-flags` | `viettel_pos_update_danger_flags` |
| GET | `/pos/einvoices?from&to&status` | `viettel_pos_list_statuses` (màn Kiểm tra gửi thuế, chốt ca) |
| GET | `/pos/einvoices/:id` (+ `/log`, `/pdf`) | `viettel_get_sale_debug_log`, `preview_invoice_pdf` |
| POST | `/pos/einvoices/:id/retry`, `/email`, `/recover-number`, `/replacement`, `/date` | `retry_invoice`, `send_invoice_email(_portal)`, `recover_invoice_no`, `import_replacement`, `update_invoice_date` (2 cái cuối cần `approvalToken`) |
| POST | `/pos/einvoices/return-adjustment/:returnId` (+ preview) | `viettel_confirm_return_adjustment`, `preview_return_adjustment` |

### 2.9 Kho Ⓐ (bên giữ tồn, D16)

| Method | Path | Thay cho |
|---|---|---|
| GET | `/pos/stock/report?groups=&special_from&special_to` | `stock_report`, `stock_moved_skus` |
| GET | `/pos/stock/ledger?from&to&q` | `stock_ledger_report` |
| GET | `/pos/stock/card?sku&from&to` (+ `/docs/:ref`) | `stock_card_report`, `stock_card_doc`, `stock_card_search` |
| GET | `/pos/stock/expiring?hsd=&groups=` | `get_expiring_products` |
| GET / PUT | `/pos/stock/check-marks` | `stock_check_mark(s)`, `stock_lookup_code` (kiểm hàng trên mobile) |
| GET / POST | `/pos/stock/adjustments` (+ `/:id`, `/context`) | `adj_export_*` |
| POST | `/pos/stock/counts` | phiếu cân / kiểm kê (recon settle, fake stock ở môi trường test) |

### 2.10 Chuyển kho, đề nghị Ⓐ (bên giữ tồn, D16)

| Method | Path | Thay cho |
|---|---|---|
| GET | `/pos/transfers?direction=&status=&from&to` | `internal_transfer_list` |
| GET | `/pos/transfers/report` | `internal_transfer_report` |
| GET | `/pos/transfers/:id` (+ `/log`) | `internal_transfer_detail`, `transfer_log` |
| POST | `/pos/transfers/:id/approve-export` / `approve-receive` / `reject` / `cancel` / `restore` / `unapprove` | các action `internal_transfer_*` (3 cái cuối cần `approvalToken`) |
| PATCH | `/pos/transfers/:id/notes` | `internal_transfer_save_notes` |
| GET / POST / PUT | `/pos/stock-requests` (+ `/:id`, `/destinations`) | `poa_*` |

`approvalToken` do module `pos` cấp. Bên giữ tồn kiểm token qua endpoint nội bộ hoặc tin vào việc module `pos` đã kiểm trước khi chuyển tiếp (chọn khi chốt D13).

### 2.11 Tiền, ca

| Method | Path | Thay cho |
|---|---|---|
| GET | `/pos/cash-fund?from&to` | `cash_fund_state` |
| POST / DELETE | `/pos/cash-fund/entries` | `cash_fund_add_entry`, `cash_fund_delete_entry` |
| PUT | `/pos/cash-fund/settings` | `cash_fund_save_settings` |
| GET / POST / PUT | `/pos/cash-transfers` (+ `/bootstrap`) | `ct_list`, `ct_save`, `ct_update` (dùng lại logic `documents/cash-transfers`) |
| POST | `/pos/shifts/open`, `/pos/shifts/close` | `shift_close_forced` + chốt ca thường. File tồn cuối ca lấy từ nhóm A |

### 2.12 Báo cáo

| Method | Path | Màn |
|---|---|---|
| GET | `/pos/reports/dashboard?from&to&groups&tab` (+ `/hourly`) | Tổng quan, Giờ đông khách (tồn đầu / cuối lấy từ nhóm A) |
| GET | `/pos/reports/orders` | Đơn hàng |
| GET | `/pos/reports/sales-lines?kind=sale\|return\|all` | Báo cáo bán hàng |
| GET | `/pos/reports/sales-summary` | Tổng hợp bán hàng |
| GET | `/pos/reports/collections` | BC thu tiền |
| GET | `/pos/reports/by-category`, `/daily` | Theo danh mục, Doanh số ngày |
| GET | `/pos/reports/cskh` | Sổ CSKH |
| GET | `/pos/reports/customers` | Khách hàng |
| GET | Ⓐ `/pos/reports/policies` (+ `/stats`, `/orders`) | Chính sách bán hàng (định nghĩa từ nhóm A, số đơn / doanh số từ module `pos`) |
| GET | `/pos/reports/activity?from&to&act` (+ `/leaderboard`, `/me`) | Nhật ký hoạt động |
| POST | `/pos/activity` (batch) | `log_activity_batch` |
| POST | `/pos/exports` | xuất Excel lớn chạy nền |

### 2.13 Cấu hình

| Method | Path | Thay cho |
|---|---|---|
| GET / PUT | `/pos/settings/receipt` | `save_receipt_settings` |
| GET / PUT | `/pos/settings/theme` | `save_shop_theme`, `save_theme_color` |
| GET / PUT | `/pos/settings/qr` | `qr_front_save` (+ upload ảnh) |
| GET / PUT | `/pos/settings/shelf-layout` (+ `/sources`) | `shelf_layout_*` |
| GET / PUT | `/pos/admin/qr-review` | `qr_review`, `qr_rescan` (màn quản trị) |
| GET / PUT | `/pos/admin/user-branches` | `site_permission_*` |

Phần "Đồng bộ từ WordPress" (`/pos/sync/*`) của bản trước đã bỏ khỏi hợp đồng POS (D10), chỉ còn là gợi ý cho nhóm A ở [14](14-phu-luc-cho-nguon-nhom-a.md). Endpoint WP nhận bản sao `local_ledger` (`POST /wp-json/tgs-pos/v1/ledger-mirror`) là hợp đồng giữa module `pos` và WP, mô tả ở [08](08-tich-hop-wordpress-va-cache.md).

## 3. `OrderDraft` (body tạo đơn)

```ts
// tgs-ketoan/packages/contracts/src/pos/orders.ts (phác thảo)
const orderDraftSchema = z.object({
  id: z.string().uuid(),                       // client sinh (UUID v7), cố định theo tab
  reservedCode: z.string().max(12).optional(), // số trong dải đã giữ của máy
  businessDate: z.string(),                    // yyyy-mm-dd
  shiftId: z.string().uuid(),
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
    productId: z.string(), sku: z.string(),    // mã của nhóm A
    unitName: z.string(), unitQty: z.number().positive(),
    lotRefs: z.array(z.string()).optional(),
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
    z.object({ mode: z.literal('qr') }),       // → trả về payment intent, đơn ở awaiting_payment
    z.object({ mode: z.literal('split'), parts: z.array(z.object({ method: z.string(), amount: z.number(), voucherCount: z.number().optional() })) }),
    z.object({ mode: z.literal('credit') }),   // Ghi (thu sau)
  ]),
  exchange: z.object({ originalOrderId: z.string(), lines: returnLinesSchema }).optional(),
  dupConfirmed: z.object({ againstOrderId: z.string(), answer: z.number() }).optional(),
  note: z.string().optional(),
  clientTotal: z.number(),
  coreVersion: z.string(),                     // phiên bản @tgs/pos-core đã tính
  promotionsVersion: z.string(),               // phiên bản định nghĩa KM client đang có
  offlineCreatedAt: z.string().datetime().optional(), // có = đơn từ hàng đợi offline
});
```

Với đơn có `offlineCreatedAt`, server không trả `PRICE_CHANGED` / `OUT_OF_STOCK`, vì khách đã trả tiền và cầm hàng về. Server ghi đơn theo đúng những gì client gửi, rồi gắn cờ `promo_mismatch` / `oversold` để giải trình ([04](04-kien-truc-dich.md) §8, [10](10-cau-hoi-mo.md)).

Response:

```ts
{
  order,                    // đầy đủ, đủ để client dựng bill (src/core/receipt)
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
- bỏ `checkout_token`: thay bằng `id` đơn cố định theo tab + `Idempotency-Key` theo từng lần bấm;
- bỏ các cờ `htsoft_*`.
