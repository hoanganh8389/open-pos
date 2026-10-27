# 04. Kiến trúc đích

Viết theo các quyết định D1-D17 ([00](00-README.md)). Có ba bên:
- **Repo `tgs_pos_react`**: giao diện React (đội POS).
- **Module `pos`** trong `tgs-ketoan/apps/api`: đơn, hoàn, thanh toán, quỹ, ca, số phiếu. Ghi gốc ở PG (D1, D2).
- **Nguồn nhóm A**: danh mục, giá, tồn, lô / HSD, định nghĩa khuyến mãi, phiếu kho (D10, D16). Là `tgs_shop_management` hay tgs-ketoan thì chưa chốt (D13). Những chỗ khác nhau giữa hai nhánh được ghi rõ **[K]** (kế toán giữ tồn) / **[W]** (WP kho giữ tồn).

Trong lúc chưa có API, mọi endpoint chạy bằng **🧪 FAKE API (MSW)** trong trình duyệt ([13](13-fake-api.md)).

## 1. Sơ đồ tổng

```
┌──────────────────────── Trình duyệt / App Capacitor ─────────────────────────┐
│ repo tgs_pos_react (React 19 + Vite + TanStack Query + Zustand)              │
│   ├─ IndexedDB: catalog, định nghĩa KM, giỏ nháp, hàng đợi offline           │
│   ├─ @tgs/pos-core: tiền, thuế, giỏ, engine khuyến mãi (chung với server)    │
│   └─ 🧪 MSW fake API khi dev                                                 │
└───────┬──────────────────────────────────────────────▲───────────────────────┘
        │ HTTPS JSON, Authorization: Bearer <JWT>      │ SSE /pos/events
        ▼                                              │
┌──────────────────────── tgs-ketoan (Docker) ─────────────────────────────────┐
│ apps/api (Fastify)                                                           │
│   modules/pos/*        MỚI: bán, hoàn, thanh toán, quỹ, ca, số phiếu, BC bán │
│   modules/documents    có sẵn: accounting_events pending → ACC14             │
│   modules/auth         wp-sso (mở rộng: vai trò POS, chi nhánh, refresh)     │
│   [K] catalog / stock  nhóm A nằm luôn ở đây                                 │
│ worker (MỚI): outbox → ledger.mirror, einvoice, zalo, đối soát đêm           │
│ PostgreSQL 16: bảng kế toán + pos_* (NGUỒN GỐC dữ liệu bán)                  │
│ nginx: /api → api, /pos-app → bundle tgs_pos_react, / → apps/web             │
└───────┬─────────────────────────────▲──────────────────────┬─────────────────┘
        │ [W] reserve / confirm tồn   │ [W] báo đổi tồn/giá   │ ledger.mirror (HMAC)
        ▼                             │                       ▼
┌──────────────────────── WordPress multisite ─────────────────────────────────┐
│ /pos/*  → vỏ HTML: kiểm đăng nhập WP, cấp vé SSO, nạp bundle /pos-app        │
│ [W] tgs_shop_management: danh mục, giá, tồn, lô, KM, phiếu kho (nhóm A)      │
│ wp_{n}_local_ledger*: BẢN SAO do endpoint ledger-mirror ghi (D17)            │
│   → tgs-bc-tk, tgs-shop-report, công thức tồn cũ… đọc tiếp như cũ            │
│ Hàng rào ghi: không plugin nào khác được ghi phiếu bán / thu / hoàn          │
└──────────────────────────────────────────────────────────────────────────────┘
```

## 2. Bố trí code

### 2.1 Module `pos` (tgs-ketoan)

```
tgs-ketoan/
├─ apps/api/src/modules/pos/
│   ├─ pos.routes.ts            mount mọi route con dưới /api/v1/pos
│   ├─ bootstrap/               GET /pos/bootstrap (shop, user, menu, cấu hình, dải số phiếu)
│   ├─ source-a/                adapter gọi nguồn nhóm A: [K] gọi hàm nội bộ, [W] gọi HTTP sang WP
│   ├─ customers/               khách POS + lịch sử toàn quốc (phạm vi: Q17)
│   ├─ orders/                  tạo đơn, chi tiết, ghi chú, in, bill Z, chống trùng
│   ├─ payments/                phiếu thu, thu thêm, đổi HTTT, QR động (VietinBank)
│   ├─ returns/                 hoàn, đổi trả (đối trừ), trả tiền hoàn
│   ├─ cash/                    quỹ két, chuyển tiền (gom cash_transfer có sẵn, D16)
│   ├─ shifts/                  mở / chốt ca
│   ├─ einvoice/                hoá đơn điện tử (Q3)
│   ├─ reports/                 dashboard, đơn hàng, BC bán, thu tiền, theo danh mục / ngày
│   ├─ sequences/               cấp số phiếu theo chi nhánh
│   ├─ settings/                cấu hình shop (theme, bill, QR, kệ…)
│   ├─ activity/                nhật ký thao tác
│   ├─ mirror/                  dựng snapshot local_ledger cho job ledger.mirror (D17)
│   └─ accounting/              đơn POS → IngestDocument → accounting_events (pending)
├─ apps/api/src/worker.ts       MỚI: chạy job outbox
├─ apps/web/                    có sẵn: SPA kế toán (+ màn quản trị POS: QR các shop, phân quyền…)
└─ packages/
   ├─ contracts/src/pos/*.ts    MỚI: schema zod của API POS → sinh OpenAPI
   └─ pos-core/                 MỚI: logic thuần TS, publish thành @tgs/pos-core
       ├─ money.ts, tax.ts      làm tròn, thuế theo dòng (thay tgsCalcInvoicePreview + PHP)
       ├─ cart.ts               tổng giỏ, CK, quy đổi ĐVT
       ├─ payment.ts            chia tiền, voucher theo mệnh giá, tiền thối
       ├─ promotions/           engine khuyến mãi (D14), chạy trên định nghĩa từ nhóm A
       └─ validators/           SĐT, MST, email, ngày sinh, người mua hoá đơn
```

[K] Danh mục, giá, tồn, phiếu kho cũng nằm trong tgs-ketoan, nhưng là **module riêng** (`catalog`, `stock`…), không thuộc module `pos`. `pos` chỉ gọi chúng qua `source-a/`. Nhờ vậy code `pos` giống nhau ở cả hai nhánh. Gợi ý thiết kế cho các module này: [14](14-phu-luc-cho-nguon-nhom-a.md).

### 2.2 Repo `tgs_pos_react`

Cấu trúc thư mục chi tiết ở [07](07-frontend-react.md). Hai thư mục có liên quan tới kiến trúc:
- `src/core/`: phần chỉ client dùng: câu thông báo `messages/vi.ts`, dựng nội dung bill, store giỏ. Re-export `@tgs/pos-core`.
- `src/api/`: kiểu dữ liệu **sinh từ OpenAPI** của module `pos` ([12](12-tan-dung-tgs-pos-react.md) §4) và handler MSW.

### 2.3 Chia sẻ `@tgs/pos-core` giữa hai repo (D14)

- Gói nằm ở `tgs-ketoan/packages/pos-core`, vì server là bên quyết định cuối. Test vàng (đối chiếu kết quả với engine PHP, [11](11-kiem-thu-doi-chieu.md)) chạy ở CI của repo này.
- Publish lên GitHub Packages (private). `tgs_pos_react` cài **đúng phiên bản**, không dùng `^`.
- `GET /pos/bootstrap` trả `core_version`. Client có `core_version` khác server thì vẫn bán được, nhưng hiện cảnh báo "cần tải lại". Khi chốt đơn, server luôn tính lại bằng bản của mình. Lệch thì trả `PRICE_CHANGED` như mọi trường hợp lệch giá khác.
- Lúc mới làm, trước khi có repo / registry chung, đội POS viết gói trong `tgs_pos_react/packages/pos-core` (workspace). Khi module `pos` bắt đầu viết thì chuyển sang tgs-ketoan, giữ nguyên tên gói.

**Nguyên tắc:** mọi luật trong `pos-core` thì **server chạy lại trước khi ghi**. Như vậy hết cảnh "viết hai lần JS / PHP rồi phải giữ khớp".

## 3. Vỏ WordPress và cách nạp SPA (D3)

1. Trang `/pos/` vẫn là WP Page. Template mới `templates/front/pos-react-shell.php` chỉ khoảng 50 dòng. Template cũ `pos-layout-tailwind.php` được giữ cho shop chưa bật cờ.
2. **Router:** React dùng `createBrowserRouter` (react-router 7) với `basename: '/pos'`, URL dạng `/pos/orders`, không dùng `#`. Vì vậy WP phải trả cùng một shell cho mọi đường `/pos/*`. Cách làm: `add_rewrite_rule('^pos/(.+)$', 'index.php?pagename=pos', 'top')`, rồi flush rewrite một lần khi kích hoạt.
3. Template mới làm 4 việc:
   - kiểm `is_user_logged_in()`; chưa đăng nhập thì chuyển về `wp_login_url`;
   - xác định chi nhánh từ `wp_blogs.tgs_site_code` của blog hiện tại;
   - ký **vé SSO** HMAC-SHA256 sống 60 giây: `{email, wp_user_id, name, blog_id, branch_code, perms, iat, exp, nonce}`. Đây là mở rộng của vé `tgs_accounting_bridge` đang dùng (`includes/class-tgs-acc-embed.php`);
   - in `<div id="pos-root">` và `window.__POS_BOOT__ = {apiBase, ticket, branchCode}`, rồi nạp `https://<ketoan>/pos-app/assets/index-<hash>.js` qua `manifest.json`. Bundle deploy riêng, không cần cập nhật plugin WP.
4. React gọi `POST /api/v1/pos/auth/exchange` để đổi vé lấy:
   - **access token JWT 15 phút**, claims: `sub, tid, branch, roles, perms, sid`;
   - **refresh token** (chuỗi ngẫu nhiên, lưu hash trong `pos_sessions`, sống tới hết ca hoặc 12 giờ).
5. Hết access token thì gọi `POST /pos/auth/refresh`. Refresh hết hạn hoặc bị thu hồi thì hiện modal "Phiên đăng nhập đã hết hạn" (thay cho modal #24). Bấm vào là tải lại `/pos/` để WP cấp vé mới.
6. **Cross-origin:** shop chạy `shopN.thegioisua.vn`, API chạy domain kế toán. Dùng Bearer, không dùng cookie, nên chỉ cần CORS. `env.CORS_ORIGINS` phải hỗ trợ regex `^https://[a-z0-9-]+\.thegioisua\.vn$`. Phương án proxy `/pos-api` qua nginx của WP: xem [10](10-cau-hoi-mo.md) Q10.
7. **Cờ thí điểm** (D8): site option `tgs_pos_engine = legacy|react`, đặt ở màn quản trị mạng. Template router chọn shell tương ứng. Shop đã ở `react` thì mọi trang `pos-*` cũ chuyển hướng 302 về route React tương ứng, ví dụ `/pos-orders` → `/pos/orders`.

**App mobile** (giai đoạn 8) không đi qua WP:
- `POST /pos/auth/login` bằng `{username, password}` hoặc `{device_token, PIN}`, sau đó chọn chi nhánh trong số được gán.
- Mỗi máy có `pos_devices` (đăng ký bằng mã do quản lý cấp).

## 4. Người dùng, vai trò, chi nhánh

Hệ kế toán hiện chỉ có 4 vai trò kế toán và không giới hạn theo chi nhánh. Cần bổ sung:

| Thành phần | Thiết kế |
|---|---|
| `users` | Thêm `kind` (`staff` / `accountant`), `wp_user_id`, `htsoft_nv_code` (mã NV in trên bill), `pin_hash` |
| `user_branches` (MỚI) | `(user_id, branch_id, role)`. Thay `wp_tgs_pos_site_permissions` và lớp `TGS_POS_Site_Permission` |
| Vai trò POS | `cashier` (bán, hoàn có đổi trả, thu thêm), `store_manager` (+ huỷ phiếu, sửa HTTT, chốt ca cưỡng bức, quà ngoài), `area_manager` (nhiều chi nhánh, báo cáo), `accountant` (hoàn "không đổi trả", nhập HĐ thay thế, sửa ngày HĐ). Quyền duyệt chuyển kho / xuất điều chỉnh thuộc bên giữ tồn (D16); module `pos` chỉ chuyển `perms` trong vé sang |
| Quyền | Mở rộng `PERMISSIONS` ở `core/auth.ts`: `pos:sell`, `pos:return`, `pos:return-plain`, `pos:payment-edit`, `pos:cash`, `pos:reports`, `pos:settings`, `pos:einvoice-admin`… |
| Thao tác cần cấp trên duyệt | Thay mọi **mật khẩu viết cứng** (`***`, `***`) bằng hộp "**Quản lý xác nhận**": nhập PIN của user có quyền, server cấp `approval_token` dùng một lần, ghi audit |
| Ánh xạ từ WP | Vé SSO mang `perms` (từ `tgs_permission`) và chức vụ (`TGS_Staff_Data`). Lần đầu thì tự tạo user + `user_branches`; các lần sau đồng bộ lại theo vé |

## 5. Giao dịch chốt đơn trong API

```
POST /api/v1/pos/orders
  Header Idempotency-Key: <uuid, sinh mới mỗi lần bấm thanh toán>
  Body   OrderDraft { id: <UUID v7, cố định theo tab>, … }

 1. pos_idempotency: key đã có
      - cùng request_hash, đã xong  → trả lại response cũ
      - cùng request_hash, đang chạy → 409 IN_PROGRESS
      - khác request_hash            → 422 IDEMPOTENCY_MISMATCH
    Đơn có id đã tồn tại (gửi lại bằng key khác) → trả đơn đó, không tạo mới.
 2. lấy định nghĩa giá / KM / thuế từ nguồn nhóm A, tính lại toàn bộ bằng @tgs/pos-core.
    Lệch so với client (> 1đ) → 409 PRICE_CHANGED + dữ liệu mới (client hiện modal Kiểm giỏ)
 3. kiểm luật: thuế đã khai, tổng ≥ min, quà ngoài đã duyệt, khung giờ bán,
    khoá sổ (period_locks), tiền khách đưa, chia tiền
 4. tồn:
    [K] trong cùng transaction: SELECT … FOR UPDATE số dư theo thứ tự sku, kiểm tồn,
        htsoft_type=5, Material Policy, lô (chỉ khoá đúng mã hàng, không khoá cả shop)
    [W] TRƯỚC transaction: POST reserve sang bên giữ tồn (giữ chỗ có hạn 10 phút,
        khoá theo order_id) → hết tồn thì trả 409 OUT_OF_STOCK, không mở transaction
BEGIN
 5. cấp số phiếu từ dải của chi nhánh (pos_sequences)
 6. INSERT pos_orders, pos_order_lines, pos_order_line_lots, pos_payments (thu ngay)
    [K] + ghi sổ kho, cập nhật số dư, trạng thái lô
 7. tách bill Z nếu có (pos_orders con, parent_id)
 8. accounting: dựng IngestDocument (docType sale, docKey pos:{branch}:sale:{order_id}, v1)
    + customer_payment cho từng phiếu thu → gọi hàm nội bộ của documents (lưu pending)
 9. pos_outbox: ledger.mirror, einvoice.issue, zalo.bill, loyalty.earn
    [W] + stock.confirm (xác nhận phiếu giữ chỗ thành trừ thật)
COMMIT → trả {order, receipt, next_sale_codes, einvoice_review_required}
```

- **[W] Bù trừ khi lỗi:** commit thất bại thì gọi `release` ngay. Nếu không gọi được, phiếu giữ chỗ tự hết hạn. `stock.confirm` gửi lại tới khi bên giữ tồn trả thành công (nó idempotent theo `order_id`). Mỗi đêm đối soát: đơn trong PG ↔ phiếu đã trừ bên giữ tồn.
- **QR động:** đơn được ghi ở trạng thái `awaiting_payment`, chưa sinh chứng từ, nhưng **phải giữ tồn**: [K] tăng `reserved_qty`, [W] giữ chỗ như bước 4. Nếu không giữ, quầy khác có thể bán mất hàng trong lúc khách đang quét QR. Có ba đường ra:
  - webhook / poll VietinBank xác nhận, hoặc `POST /pos/orders/:id/confirm-payment` (xác nhận tay, cần quyền): chạy bước 5-9;
  - huỷ: nhả tồn;
  - quá hạn: job `qr.expire` nhả tồn.

  Đây đúng là hành vi của `TTCK_API::set_payload('pending')` hiện tại, nhưng nay nằm trong DB của API. Tích hợp VietinBank: [10](10-cau-hoi-mo.md) Q2.
- **Sau khi bán** (thu thêm, đổi HTTT, chuyển dòng bill Z, ghi chú): mỗi thao tác ghi bảng POS, rồi tăng `version` của chứng từ `sale` hoặc thêm chứng từ `customer_payment` mới, theo đúng quy tắc của bridge hiện tại (`tgs_accounting_bridge/includes/class-tgs-acc-mapper.php`). Mỗi thao tác cũng sinh thêm một `ledger.mirror` mới mang snapshot đầy đủ.
- **Số phiếu (`pos_sequences`):** mỗi `(branch, kind, period)` là một bộ đếm `UPDATE … RETURNING`. Máy bán xin trước một dải (§8). Số đã cấp mà không dùng (máy hỏng, dải hết hạn) thì **bỏ, chấp nhận nhảy số**. Không có job "trả số về". Lý do:
  - Số phiếu bán là mã nội bộ. Số hoá đơn GTGT do Viettel cấp riêng và không bị ảnh hưởng.
  - Trả số về sẽ cần bảng pool và khoá phức tạp, mà không đem lại lợi ích nghiệp vụ.

  Các dải bỏ dở được ghi ở `pos_sequence_reservations` để giải trình. Nếu kế toán yêu cầu số liền mạch: [10](10-cau-hoi-mo.md) Q20.

## 6. Hàng đợi, sự kiện, realtime

- **Không thêm Redis ở giai đoạn đầu.** Hàng đợi chạy trên chính PostgreSQL: bảng `pos_outbox` + `SELECT … FOR UPDATE SKIP LOCKED` (hoặc pg-boss), do service `worker` mới trong docker-compose chạy.
- **Job:**

  | Job | Việc |
  |---|---|
  | `ledger.mirror` | Gửi snapshot chứng từ sang `POST /wp-json/tgs-pos/v1/ledger-mirror` (HMAC) để WP upsert `local_ledger*` theo `legacy_ref` (D17, [08](08-tich-hop-wordpress-va-cache.md)). Các job khác của **cùng đơn** chạy theo thứ tự sau job này |
  | `ledger.reconcile` | Đêm: so PG ↔ `local_ledger` từng chi nhánh (số phiếu, tổng tiền, số dòng). Thiếu hoặc lệch thì đẩy lại mirror |
  | `einvoice.issue` / `retry` / `email` | Phát hành, gửi lại, gửi email HĐĐT. Nếu còn dùng plugin Viettel cũ (Q3) thì chỉ chạy **sau** khi mirror của đơn đã ghi xong |
  | `zalo.bill` | Gửi bill qua Zalo |
  | `loyalty.earn` | Cộng điểm (Q5) |
  | `qr.expire` | Nhả tồn của đơn QR quá hạn |
  | `stock.confirm` | [W] Xác nhận phiếu giữ tồn. Nếu `tgs_shop_management` tính tồn từ `local_ledger`, chính lần mirror ghi phiếu xuất là lần trừ tồn thật, nên job này gộp vào `ledger.mirror` ([08](08-tich-hop-wordpress-va-cache.md) §3) |

  Lịch sử khách toàn quốc không còn là job riêng: endpoint mirror gọi thẳng `TGS_Global_Customer_History` ([01](01-hien-trang.md) §5).
- **SSE** `GET /pos/events?branch=` (một kết nối mỗi máy), thay cho polling tồn 30 giây, dashboard 10 giây, VietinBank 3 giây.
  - Sự kiện của module `pos` phát từ `LISTEN/NOTIFY`: `payment.confirmed {order_id}`, `order.created`, `session.revoked`.
  - Sự kiện của nhóm A: `stock.changed {skus}`, `price.changed`, `catalog.version`, `promotions.version`, `transfer.incoming`.
    - [K] phát nội bộ;
    - [W] bên giữ tồn gọi webhook vào API, API phát lại qua SSE. Nếu chưa làm webhook thì client tự poll `stock` 30 giây như hiện tại.
  - Khi dev: MSW 2 có handler `sse()` (từ 2.9) để fake luồng sự kiện. Nếu bản MSW đang dùng chưa có thì fake bằng polling.

## 7. Cache (dữ liệu bán gốc chỉ ở PG; phần còn lại là cache hoặc bản sao)

| Lớp | Cache gì | Cách làm mới |
|---|---|---|
| Client (IndexedDB) | Catalog: SP, ĐVT, barcode, giá theo bảng giá của chi nhánh, lô, danh mục; **định nghĩa khuyến mãi** (D14); cấu hình bootstrap. 🧪 FAKE cho tới khi có API nhóm A | `GET …/catalog/changes?since=<cursor>` (delta theo `updated_at` + tombstone). Mở app thì đọc IndexedDB ngay, delta chạy nền; có SSE `catalog.version` thì kéo delta. **Bỏ được việc tải 20k SP mỗi lần mở trang** |
| Client (TanStack Query) | Tồn tức thời các mã đang hiện, danh sách đơn, báo cáo | `staleTime` ngắn; xoá cache khi có SSE `stock.changed` |
| API (bộ nhớ tiến trình) | Bảng giá đã giải, định nghĩa KM, cấu hình chi nhánh | LRU, TTL ngắn, xoá khi có sự kiện `price.changed` / `promotions.version` |
| WP `local_ledger*` | **Bản sao** chứng từ bán (D17), không phải cache: các plugin WP đọc thẳng như trước | Do `ledger.mirror` ghi; `ledger.reconcile` sửa lệch. Chỉ endpoint mirror được ghi |
| WP (Redis / transient) | Số liệu không có trong bản sao mà plugin WP cần (nếu có) | Hết hạn theo TTL |

**Không cache:** số phiếu, tồn lúc chốt, tiền, trạng thái hoá đơn. Giữ nguyên nguyên tắc ở `docs/MOI_TRUONG_REDIS_CACHE.md` §4.2.

## 8. Offline (D5, D14)

Thiết kế ngay từ đầu để bật offline mà không phải đổi schema hay API:

- `pos_orders.id` là **UUID v7 do client sinh**. Mọi lệnh ghi đều kèm `Idempotency-Key`.
- **Dải số phiếu:** `POST /pos/sequences/reserve {count}` trả các số đã khoá cho thiết bị, có hạn dùng. Bản hiện tại đã có `prefetchedSaleCodes` (10 mã). Số không dùng thì bỏ (§5).
- **Khuyến mãi đủ khi offline:** client có định nghĩa chương trình trong IndexedDB và chạy `@tgs/pos-core`. Khi đồng bộ, server tính lại. Nếu kết quả khác (chương trình đã hết hạn, đổi điều kiện), server **vẫn ghi đơn theo kết quả đã bán cho khách** và gắn cờ `promo_mismatch` để giải trình.
- **Tồn khi offline:** đơn offline vào hàng đợi IndexedDB. Lúc đồng bộ, nếu thiếu tồn thì ghi nhận hay trả về cho thu ngân: [10](10-cau-hoi-mo.md) Q19. Đề xuất: vẫn ghi, đánh dấu `oversold`, đưa vào màn giải trình. [W] cần bên giữ tồn cho phép trừ âm có đánh dấu.

## 9. Hiệu năng, triển khai

- **Tải ước tính:** 92 shop × ~300 đơn / ngày ≈ 30k đơn, ~150k dòng / ngày, đỉnh vài chục đơn / giây. PostgreSQL chịu thoải mái. Cần:
  - tăng `pool max` (hiện 10);
  - index `(branch_id, created_at)`;
  - partition theo tháng cho `pos_activity_events` và `pos_outbox` (bản ghi đã xử lý) khi vượt chục triệu dòng.
- **Bản sao `local_ledger`:** mỗi đơn có khoảng 1-3 lần gọi mirror. 30k đơn / ngày nghĩa là đỉnh vài chục request / giây vào WP. Gom theo chi nhánh (một request nhiều chứng từ) nếu WP chậm.
- **ACC14:** mỗi đơn sinh một chứng từ pending, tức khoảng 30k chứng từ / ngày chờ kế toán. Cần định khoản theo lô tự động theo lịch (job), hoặc gộp. Xem [10](10-cau-hoi-mo.md) Q4.
- **Triển khai:**
  - docker-compose kế toán thêm service `worker` (cùng image `api`, lệnh `node dist/worker.js`) và healthcheck cho worker.
  - `tgs_pos_react` build trong CI của repo đó, rồi copy vào image `web` dưới `/pos-app/`. `index.html` / `manifest.json` không cache, asset có hash thì cache dài.
- **Quan sát:**
  - mỗi request gắn `x-request-id`;
  - log có cấu trúc (pino, đã có trong Fastify);
  - `/api/v1/pos/health` gồm độ trễ DB, độ dài outbox, **độ trễ mirror** (đơn cũ nhất chưa sang WP).

## 10. Mobile bằng Capacitor (D4)

- `tgs_pos_react` viết **responsive từ đầu**. Một bộ component có hai mật độ: `desktop` (bàn phím, máy quét HID, bảng nhiều cột) và `touch` (thẻ, sheet đáy, nút lớn). Thay cho nhánh Mobile V2 riêng hiện tại.
- Các điểm cắm phần cứng nằm sau interface trong `src/platform/`. Bản web dùng cài đặt web; bản Capacitor thay bằng plugin native:

  | Interface | Web | Capacitor |
  |---|---|---|
  | `Scanner` | zxing-wasm qua `barcode-detector` (D15) / máy quét HID | ML Kit barcode |
  | `Printer` | `window.print` | ESC/POS Bluetooth hoặc LAN |
  | `SecureStore` | memory + sessionStorage | Keychain / Keystore |
  | `Share` / `Zalo` | link | share sheet |

- **Đăng nhập trên app:** username + mật khẩu một lần, sau đó PIN trên thiết bị đã đăng ký (`pos_devices`).
