# 04. Kiến trúc đích

> **Cập nhật 23/10/2026 (D9-D12)**, áp dụng đè lên phần bên dưới:
> - **Code React** nằm ở repo **`tgs-pos-react`** (không phải `apps/pos` trong monorepo kế toán). `packages/pos-core` thành thư mục `src/core/` trong repo đó. Kiểu dữ liệu sinh từ OpenAPI của kế toán ([12](12-tan-dung-tgs-pos-react.md) §4).
> - **Giá, tồn, danh mục, khuyến mãi do API kế toán cung cấp.** Mũi tên "WP → PUT /pos/sync/*" trong sơ đồ không còn thuộc phạm vi POS: bên kế toán tự quyết lấy nguồn ở đâu. Module `catalog`, `pricing`, `stock` trong §2 là phần **bên kế toán** làm; POS chỉ gọi.
> - **Trừ tồn do bên kế toán làm** khi nhận đơn hoặc phiếu. Bước 4 và bước 6 (phần tồn) ở §5 là việc của bên kế toán. POS chỉ cần nhận `OUT_OF_STOCK` / `PRICE_CHANGED`.
> - Trong lúc chưa có API, mọi endpoint chạy bằng **🧪 FAKE API (MSW)** trong trình duyệt ([13](13-fake-api.md)).

## 1. Sơ đồ tổng

```
┌────────────────────────────── Trình duyệt / App Capacitor ──────────────────────────────┐
│  repo tgs-pos-react (React 19 + Vite + TanStack Query + Zustand) — 🧪 MSW fake API khi dev │
│   ├─ IndexedDB (Dexie): catalog snapshot, giỏ nháp, hàng đợi offline (sau này)            │
│   └─ packages/pos-core: tính tiền / thuế / validate / câu thông báo (dùng chung với API)  │
└──────────────┬───────────────────────────────────────────────▲──────────────────────────┘
               │ HTTPS JSON  Authorization: Bearer <JWT>        │ SSE /pos/events (tồn, giá, QR đã trả)
               ▼                                                │
┌──────────────────────────── tgs-ketoan (Docker) ─────────────────────────────────────────┐
│ apps/api (Fastify)                                                                        │
│   modules/pos/*  ◀── MỚI: bán, hoàn, thanh toán, chuyển kho, quỹ, báo cáo POS            │
│   danh mục / giá / tồn / KM ◀── bên kế toán cung cấp + tự trừ tồn (D10, D11) — 🧪 FAKE     │
│   modules/documents (có sẵn): accounting_events pending → ACC14 định khoản               │
│   modules/auth: wp-sso (mở rộng: vai trò POS, chi nhánh, refresh token)                   │
│ worker (MỚI, hàng đợi trên Postgres): hoá đơn điện tử, Zalo, webhook về WP, dọn dẹp       │
│ PostgreSQL 16: bảng kế toán hiện có + pos_* (dữ liệu bán DUY NHẤT ở đây)                  │
│ nginx: /api → api, /pos-app → bản build apps/pos, / → apps/web (kế toán)                  │
└──────────────▲───────────────────────────────────────────────┬──────────────────────────┘
               │ (ngoài phạm vi POS: bên kế toán tự lấy nguồn)  │ webhook POST (đơn mới, đổi tồn…)
┌──────────────┴─────────────────── WordPress multisite ─────────▼──────────────────────────┐
│ /pos/  → vỏ HTML: kiểm đăng nhập WP, cấp vé SSO, nạp bundle /pos-app                       │
│ Nguồn GỐC danh mục: global_product_*, bảng giá, selling_policy, lô (giai đoạn đầu)         │
│ Cache (Redis / transient) các số liệu đọc từ API cho plugin WP khác (dashboard admin…)     │
│ KHÔNG còn ghi local_ledger* cho shop đã chuyển                                            │
└───────────────────────────────────────────────────────────────────────────────────────────┘
```

## 2. Bố trí code (monorepo tgs-ketoan)

```
tgs-ketoan/
├─ apps/
│  ├─ api/src/modules/pos/                 MỚI
│  │   ├─ pos.routes.ts                    gom và mount tất cả route con dưới /api/v1/pos
│  │   ├─ bootstrap/                       GET /pos/bootstrap (cấu hình shop, user, menu, số phiếu dự phòng)
│  │   ├─ catalog/                         sản phẩm, ĐVT, giá, lô/HSD, danh mục: đọc + nhận đồng bộ từ WP
│  │   ├─ pricing/                         tính giá, thuế, khuyến mãi (xem 10-cau-hoi-mo Q1)
│  │   ├─ customers/                       khách POS (dựa trên partners) + lịch sử toàn quốc
│  │   ├─ orders/                          tạo đơn, chi tiết, ghi chú, in, bill Z, chống trùng
│  │   ├─ payments/                        phiếu thu, thu thêm, đổi HTTT, QR động (VietinBank)
│  │   ├─ returns/                         hoàn, đổi trả (đối trừ), trả tiền hoàn
│  │   ├─ stock/                           tồn tức thời, sổ kho, thẻ kho, kiểm kho, xuất ĐC
│  │   ├─ transfers/                       chuyển kho nội bộ, đề nghị điều chuyển
│  │   ├─ cash/                            quỹ két, chuyển tiền (đã có cash_transfer → gom về đây)
│  │   ├─ einvoice/                        hoá đơn điện tử (Q3)
│  │   ├─ reports/                         dashboard, đơn hàng, BC bán, thu tiền, danh mục, ngày…
│  │   ├─ sequences/                       cấp số phiếu theo chi nhánh
│  │   ├─ settings/                        cấu hình shop (theme, bill, QR, kệ…)
│  │   ├─ activity/                        nhật ký thao tác
│  │   ├─ sync/                            endpoint nhận đồng bộ từ WP, phát webhook ra WP
│  │   └─ accounting/                      đổi đơn POS → IngestDocument → accounting_events (pending)
│  ├─ api/src/worker.ts                    MỚI: chạy job hàng đợi (pg-boss / graphile-worker)
│  ├─ pos/                                 MỚI: React SPA bán hàng (xem 07-frontend-react)
│  ├─ pos-mobile/                          SAU NÀY: cấu hình Capacitor (android/, ios/) trỏ vào build apps/pos
│  └─ web/                                 có sẵn: SPA kế toán (+ màn quản trị POS: QR các shop, phân quyền…)
└─ packages/
   ├─ contracts/src/pos/*.ts               MỚI: schema zod request/response của API POS
   └─ pos-core/                            MỚI: logic thuần TS dùng chung client + server
       ├─ money.ts, tax.ts                 làm tròn, tính thuế theo dòng (thay tgsCalcInvoicePreview + PHP)
       ├─ cart.ts                          tổng giỏ, CK, quy đổi ĐVT, kiểm SL / tồn
       ├─ payment.ts                       kiểm chia tiền, voucher theo mệnh giá, tiền thối
       ├─ validators/                      SĐT, MST, email, ngày sinh, người mua hoá đơn
       ├─ receipt.ts                       dựng nội dung bill (một nguồn duy nhất cho in / preview)
       └─ messages/vi.ts                   mọi câu thông báo theo mã lỗi
```

**Nguyên tắc:** mọi luật có trong `pos-core` thì **server chạy lại trước khi ghi**. Như vậy hết cảnh "viết hai lần JS / PHP rồi phải giữ khớp".

## 3. Vỏ WordPress và cách nạp SPA (quyết định D3)

1. Trang `/pos/` vẫn là WP Page. Template mới `templates/front/pos-react-shell.php` chỉ khoảng 50 dòng. Template cũ `pos-layout-tailwind.php` được giữ cho shop chưa bật cờ.
2. Template mới làm 4 việc:
   - kiểm `is_user_logged_in()`; chưa đăng nhập thì chuyển về `wp_login_url`;
   - xác định chi nhánh từ `wp_blogs.tgs_site_code` của blog hiện tại;
   - ký **vé SSO** HMAC-SHA256 sống 60 giây: `{email, wp_user_id, name, blog_id, branch_code, perms, iat, exp, nonce}`. Đây là mở rộng của vé `tgs_accounting_bridge` đang dùng (`includes/class-tgs-acc-embed.php`);
   - in `<div id="pos-root">`, `window.__POS_BOOT__ = {apiBase, ticket, branchCode}`, rồi nạp `https://<ketoan>/pos-app/assets/index-<hash>.js` qua `manifest.json`. Bundle deploy riêng, không cần cập nhật plugin WP.
3. React gọi `POST /api/v1/pos/auth/exchange` để đổi vé lấy:
   - **access token JWT 15 phút**, claims: `sub, tid, branch, roles, perms, sid`;
   - **refresh token** (chuỗi ngẫu nhiên, lưu hash trong `pos_sessions`, sống tới hết ca hoặc 12 giờ).
4. Hết access token thì gọi `POST /pos/auth/refresh`. Refresh hết hạn hoặc bị thu hồi thì hiện modal "Phiên đăng nhập đã hết hạn" (thay cho modal #24), bấm vào là tải lại `/pos/` để WP cấp vé mới.
5. **Cross-origin:** shop chạy `shopN.thegioisua.vn`, API chạy domain kế toán. Dùng Bearer, không dùng cookie, nên chỉ cần CORS. Thêm vào `env.CORS_ORIGINS` hỗ trợ regex `^https://[a-z0-9-]+\.thegioisua\.vn$`. Phương án proxy `/pos-api` qua nginx của WP: xem [10](10-cau-hoi-mo.md) Q10.
6. **Cờ thí điểm** (D8): site option `tgs_pos_engine = legacy|react`, đặt ở màn quản trị mạng. Template router chọn shell tương ứng. Shop ở `react` thì mọi trang `pos-*` cũ chuyển hướng về route React tương ứng (`/pos/#/orders`…).

**App mobile** (giai đoạn 8) không đi qua WP:
- `POST /pos/auth/login` bằng `{username, password}` hoặc `{device_token, PIN}`, sau đó chọn chi nhánh trong số được gán.
- Mỗi máy có `pos_devices` (đăng ký bằng mã do quản lý cấp).

## 4. Người dùng, vai trò, chi nhánh

Hệ kế toán hiện chỉ có 4 vai trò kế toán và không giới hạn theo chi nhánh. Cần bổ sung:

| Thành phần | Thiết kế |
|---|---|
| `users` | Thêm `kind` (`staff` / `accountant`), `wp_user_id`, `htsoft_nv_code` (mã NV in trên bill), `pin_hash` |
| `user_branches` (MỚI) | `(user_id, branch_id, role)`. Thay `wp_tgs_pos_site_permissions` và lớp `TGS_POS_Site_Permission` |
| Vai trò POS | `cashier` (bán, hoàn có đổi trả, thu thêm), `store_manager` (+ duyệt chuyển kho, huỷ phiếu, sửa HTTT, chốt ca cưỡng bức, quà ngoài), `area_manager` (nhiều chi nhánh, báo cáo), `accountant` (hoàn "không đổi trả", nhập HĐ thay thế, sửa ngày HĐ) |
| Quyền | Mở rộng `PERMISSIONS` ở `core/auth.ts`: `pos:sell`, `pos:return`, `pos:return-plain`, `pos:payment-edit`, `pos:transfer-approve`, `pos:transfer-cancel`, `pos:cash`, `pos:reports`, `pos:settings`, `pos:stock-adjust`, `pos:einvoice-admin`… |
| Thao tác cần cấp trên duyệt | Thay mọi **mật khẩu viết cứng** (`Thuy!@#`, `Tgs@1234`) bằng hộp "**Quản lý xác nhận**": nhập PIN của user có quyền, server cấp `approval_token` dùng một lần, ghi audit |
| Ánh xạ từ WP | Vé SSO mang `perms` (từ `tgs_permission`) và chức vụ (`TGS_Staff_Data`). Lần đầu thì tự tạo user + `user_branches`; các lần sau đồng bộ lại theo vé |

## 5. Giao dịch chốt đơn trong API

```
POST /api/v1/pos/orders   (Idempotency-Key: <uuid client>, body: OrderDraft)
BEGIN
  1. pos_idempotency: có key rồi → trả lại kết quả cũ (thay checkout_token)
  2. tính lại toàn bộ: giá theo bảng giá, ĐVT, thuế, khuyến mãi, quà, tổng (pos-core + pricing)
     lệch so với client (> 1đ) → 409 PRICE_CHANGED + dữ liệu mới (client hiện modal Kiểm giỏ)
  3. kiểm luật: htsoft_type=5, thuế đã khai, tổng ≥ min, quà ngoài đã duyệt, Material Policy,
     khung giờ bán, khoá sổ (period_locks)
  4. SELECT … FOR UPDATE pos_stock_balances (warehouse, sku) theo thứ tự sku → kiểm tồn
     (thay GET_LOCK theo blog: chỉ khoá đúng mã hàng, không khoá cả shop)
  5. cấp số phiếu: pos_sequences (branch, kind, period) UPDATE … RETURNING (hoặc lấy số đã giữ chỗ)
  6. INSERT pos_orders, pos_order_lines, pos_order_line_lots, pos_payments (thu ngay),
     pos_stock_moves (−), UPDATE pos_stock_balances, cập nhật pos_lots.status
  7. tách bill Z nếu có (pos_orders con, parent_id)
  8. accounting: dựng IngestDocument (docType sale, docKey pos:{branch}:sale:{order_id}, v1)
     + customer_payment cho từng phiếu thu → gọi hàm nội bộ của documents (lưu pending)
  9. pos_outbox: einvoice.issue, zalo.bill, wp.webhook(order.created), customer.history, loyalty.earn
COMMIT → trả {order, receipt, next_sale_codes, einvoice_review_required}
```

- **QR động:** bước 6 ghi đơn ở trạng thái `awaiting_payment`, chưa trừ tồn, chưa sinh chứng từ. Đơn chỉ commit thật khi webhook / poll VietinBank xác nhận, hoặc khi `POST /pos/orders/:id/confirm-payment` (xác nhận tay, cần quyền). Đây đúng là hành vi của `TTCK_API::set_payload('pending')` hiện tại, nhưng nay nằm trong DB của API. Xem [10](10-cau-hoi-mo.md) Q2 về tích hợp VietinBank.
- **Sau khi bán** (thu thêm, đổi HTTT, chuyển dòng bill Z, ghi chú): mỗi thao tác ghi bảng POS, rồi tăng `version` của chứng từ `sale` hoặc thêm chứng từ `customer_payment` mới, theo đúng quy tắc của bridge hiện tại (`tgs_accounting_bridge/includes/class-tgs-acc-mapper.php`).

## 6. Hàng đợi, sự kiện, realtime

- **Không thêm Redis ở giai đoạn đầu.** Dùng hàng đợi trên chính PostgreSQL (pg-boss hoặc graphile-worker, hoặc bảng `pos_outbox` + `SELECT … FOR UPDATE SKIP LOCKED`), chạy bởi service `worker` mới trong docker-compose.
- **Job:**

  | Job | Việc |
  |---|---|
  | `einvoice.issue` / `retry` / `email` | Phát hành, gửi lại, gửi email hoá đơn điện tử |
  | `zalo.bill` | Gửi bill qua Zalo |
  | `wp.webhook` | Báo WP xoá cache |
  | `customer.history` | Ghi lịch sử khách toàn quốc |
  | `loyalty.earn` | Cộng điểm (Q5) |
  | `stock.snapshot` | Chốt số dư cuối ngày |
  | `sequence.release` | Trả lại số phiếu đã giữ mà không dùng |

- **SSE** `GET /pos/events?branch=` (một kết nối mỗi máy). Thay cho polling tồn 30 giây, dashboard 10 giây, VietinBank 3 giây. Các sự kiện: `stock.changed {skus}`, `price.changed`, `catalog.version`, `payment.confirmed {order_id}`, `transfer.incoming`, `session.revoked`. Nguồn phát là `LISTEN/NOTIFY` của Postgres.

## 7. Cache (dữ liệu bán chỉ ở PG, phần còn lại chỉ là cache)

| Lớp | Cache gì | Cách làm mới |
|---|---|---|
| Client (IndexedDB) | Catalog: SP, ĐVT, barcode, giá theo bảng giá của chi nhánh, lô, danh mục, KM đang chạy; cấu hình bootstrap. 🧪 FAKE cho tới khi kế toán có `/pos/catalog/*` (D10) | `GET /pos/catalog/changes?since=<cursor>` (delta theo `updated_at` + tombstone). Mở app thì đọc IndexedDB ngay, delta chạy nền. Có SSE `catalog.version` thì kéo delta. **Bỏ được việc tải 20k SP mỗi lần mở trang** |
| Client (TanStack Query) | Tồn tức thời các mã đang hiện, danh sách đơn, báo cáo | `staleTime` ngắn; xoá cache khi có SSE `stock.changed` |
| API (bộ nhớ tiến trình) | Bảng giá đã giải, cấu hình chi nhánh, cây danh mục | LRU + xoá khi nhận đồng bộ từ WP |
| WP (Redis / transient) | Số liệu đọc từ API cho các plugin WP còn cần: dashboard network, `tgs-bc-tk` nếu còn dùng… | Xoá khi có webhook `wp.webhook` từ API. **WP không bao giờ là nguồn ghi** |

**Không cache:** số phiếu, tồn lúc chốt, tiền, trạng thái hoá đơn. Giữ nguyên nguyên tắc ở `docs/MOI_TRUONG_REDIS_CACHE.md` §4.2.

## 8. Chuẩn bị cho offline (D5, chưa bật)

Thiết kế ngay từ đầu để sau này bật offline mà không phải đổi schema hay API:

- `pos_orders.id` là **UUID v7 do client sinh**. Mọi lệnh ghi đều kèm `Idempotency-Key`.
- Số phiếu có thể **giữ chỗ theo dải**: `POST /pos/sequences/reserve {count}`, trả về các số đã khoá cho thiết bị và có hạn dùng. Bản hiện tại đã có `prefetchedSaleCodes` (10 mã).
- Khi online, mọi thay đổi tồn đi qua server. Khi bật offline: đơn offline ghi vào hàng đợi IndexedDB, lúc đồng bộ server vẫn ghi nhận dù tồn âm, đánh dấu `oversold` và đưa vào màn giải trình.
- Phần tính giá / khuyến mãi phải chạy được ở client, nên engine khuyến mãi cần nằm trong `pos-core` (Q1).

## 9. Hiệu năng, triển khai

- **Tải ước tính:** 92 shop × ~300 đơn / ngày ≈ 30k đơn, ~150k dòng / ngày, đỉnh vài chục đơn / giây. PostgreSQL chịu thoải mái. Cần:
  - tăng `pool max` (hiện 10);
  - index `(branch_id, created_at)`;
  - partition theo tháng cho `pos_stock_moves`, `pos_activity_events` khi vượt chục triệu dòng.
- **ACC14:** mỗi đơn sinh một chứng từ pending, tức khoảng 30k chứng từ / ngày chờ kế toán. Cần định khoản theo lô tự động theo lịch (job), hoặc gộp. Xem [10](10-cau-hoi-mo.md) Q4.
- **docker-compose:**
  - thêm service `worker` (cùng image `api`, lệnh `node dist/worker.js`);
  - bản build `apps/pos` copy vào image `web` dưới `/pos-app/`, `index.html` không cache, asset có hash thì cache dài;
  - healthcheck cho worker.
- **Quan sát:** mỗi request gắn `x-request-id`; log có cấu trúc (pino, đã có trong Fastify); thêm `/api/v1/pos/health` gồm độ trễ DB, độ dài hàng đợi, độ trễ outbox.

## 10. Mobile bằng Capacitor (D4)

- `apps/pos` viết **responsive từ đầu**. Một bộ component có hai mật độ: `desktop` (bàn phím, máy quét HID, bảng nhiều cột) và `touch` (thẻ, sheet đáy, nút lớn). Thay cho nhánh Mobile V2 riêng hiện tại.
- Các điểm cắm phần cứng nằm sau interface trong `apps/pos/src/platform/`. Bản web dùng bản web; bản Capacitor thay bằng plugin native:

  | Interface | Web | Capacitor |
  |---|---|---|
  | `Scanner` | ZXing (camera) / HID | ML Kit barcode |
  | `Printer` | `window.print` | ESC/POS Bluetooth hoặc LAN |
  | `SecureStore` | memory + sessionStorage | Keychain / Keystore |
  | `Share` / `Zalo` | link | share sheet |

- **Đăng nhập trên app:** username + mật khẩu một lần, sau đó PIN trên thiết bị đã đăng ký (`pos_devices`).
