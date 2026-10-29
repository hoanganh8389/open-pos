# 13. Fake API: hiển thị dữ liệu khi chưa có API thật

Hiện **chưa có endpoint nào** ở [06](06-hop-dong-api.md):
- nhóm A (danh mục, giá, tồn, khuyến mãi, phiếu kho) chờ D13 chốt bên cung cấp;
- nhóm B (module `pos`) chờ người viết (Q18).

Vì vậy toàn bộ API được giả lập ngay trong `tgs_pos_react` (D12). Giao diện làm được độc lập; đến khi API thật xong thì bật từng nhóm sang thật. Chốt D13 kiểu nào thì fake cũng không đổi, vì client chỉ gọi `/api/v1/pos/*` ([06](06-hop-dong-api.md) đầu file).

> **Ký hiệu trong các file docs:** 🧪 **FAKE** = phần đang chạy bằng dữ liệu giả, cần API thật thay thế. Danh sách đầy đủ ở §3.

## 1. Cách làm

| Thành phần | Chọn | Ghi chú |
|---|---|---|
| Chặn request | **MSW 3** (Mock Service Worker; lưu ý v3 đổi `onUnhandledRequest` thành `onUnhandledFrame`) | Chặn `fetch` ở tầng network. Code gọi API viết **y như gọi API thật**, nên khi chuyển sang API thật không phải sửa màn hình. Chạy được cả trong trình duyệt (dev / demo Vercel) lẫn Vitest / Node |
| Kho dữ liệu giả | Store trong bộ nhớ (`src/mocks/db.ts`), lưu xuống IndexedDB | Tạo đơn xong thì Đơn hàng, Báo cáo, Tồn đều thấy thay đổi. Có nút "Reset dữ liệu giả" |
| Logic tính | Handler gọi **chính `@tgs/pos-core`** để tính giá / thuế / KM khi chốt đơn | Fake hành xử giống server thật: client và "server" dùng cùng engine, lệch thì là lỗi thật |
| Dữ liệu mẫu | `src/mocks/fixtures/*.json`, sinh bằng `scripts/export-fixtures.ts` (§4) | Đã làm sạch, không có thông tin cá nhân thật |
| Bật / tắt | `.env`: `VITE_API_MODE=mock` (mặc định khi dev), `real`, hoặc `hybrid` + `VITE_API_REAL=orders,payments` (nhóm nào đã có API thật thì đi thật) | Chuyển dần theo từng nhóm endpoint |
| Nhận biết | Chế độ `mock` / `hybrid` hiện dải **"DỮ LIỆU GIẢ — chưa nối API"** ở đầu màn và in chữ "BẢN THỬ" trên bill | Tránh nhầm với bán thật |
| Độ trễ | Ngẫu nhiên 150-400ms; `?mockLatency=2000` để thử mạng chậm | Để thấy được trạng thái loading và skeleton |
| Kiểu dữ liệu | Handler trả về đúng type trong `src/api/schema.d.ts` (sinh từ `openapi/pos.yaml`); validate response bằng zod khi dev | Khi có OpenAPI thật thì sinh lại type. Handler nào lệch hợp đồng sẽ báo lỗi khi build |
| SSE | Handler `sse()` của MSW 3 cho `/pos/events` | Client vẫn có đường poll dự phòng khi SSE đứt |

**Cấu trúc:**

```
src/mocks/
├─ browser.ts              setupWorker(...handlers), chỉ start khi VITE_API_MODE != real
├─ node.ts                 setupServer cho Vitest
├─ db.ts                   store giả: products, prices, stock, reservations, promotions, customers,
│                          orders, payments, returns, idempotency, sequences…
├─ scenarios.ts            kịch bản lỗi bật bằng ?scenario= hoặc bảng điều khiển dev
├─ fixtures/               products.json, units.json, prices.json, lots.json, categories.json,
│                          promotions.json, customers.json, branches.json, payment-methods.json, reasons.json…
└─ handlers/
   ├─ group-a/   catalog.ts  stock.ts  promotions.ts  stock-docs.ts  transfers.ts
   └─ group-b/   auth.ts  bootstrap.ts  pricing.ts  customers.ts  orders.ts  payments.ts  returns.ts
                 einvoice.ts  cash.ts  reports.ts  settings.ts  events.ts
```

Chia thư mục theo nhóm A / B, vì hai nhóm sẽ có API thật vào hai thời điểm khác nhau.

## 2. Hành vi giả lập cần đúng nghiệp vụ

Fake API không chỉ trả JSON tĩnh. Nó phải giả lập đủ luật để giao diện được kiểm thử thật:

| Luật | Fake API làm gì |
|---|---|
| **Bên giữ tồn trừ tồn** (D11) | `POST /pos/orders` trừ `stock` trong `db.ts`; hoàn hàng thì cộng lại. Thiếu tồn thì trả `409 OUT_OF_STOCK` kèm `details: [{sku, available}]`. **Client không tự trừ tồn** |
| Giữ tồn cho QR | Đơn `qr` tạo ở `awaiting_payment` và giữ tồn trong `reservations`. Huỷ hoặc hết 5 phút thì nhả |
| Khuyến mãi (D14) | `GET /pos/promotions/definitions` trả `promotions.json`. Client tính bằng `@tgs/pos-core`. Loại nào engine chưa port xong thì cả client lẫn fake đều báo "chưa hỗ trợ" |
| Server tự tính lại | `POST /pos/orders` chạy lại engine. Nếu `clientTotal` lệch thì trả `409 PRICE_CHANGED` |
| Idempotency | Theo [04](04-kien-truc-dich.md) §5: lưu `key → {request_hash, status, response}`. Cùng key cùng nội dung thì trả lại response cũ kèm `Idempotent-Replayed: true`; khác nội dung thì `422`; trùng `id` đơn thì trả đơn cũ |
| Số phiếu | Cấp theo dải cho từng máy (`/pos/sequences/reserve`), đúng định dạng `26001BT10000`. Bill Z = mã + `Z` |
| QR | Tạo `payment-intent` sống 5 phút; mặc định tự "đã thanh toán" sau 8 giây (phát SSE `payment.confirmed`) |
| Hoá đơn điện tử | Phát hành giả, trả số hoá đơn giả; kịch bản `einvoice_fail` trả lỗi CQT |
| Chống trùng đơn | `dup-check` trả đơn gần nhất cùng tổng tiền trong 10 phút |
| Phiên | Access token giả hết hạn sau 15 phút, refresh được; kịch bản `session_expired` trả 401 |
| Đơn offline | Đơn có `offlineCreatedAt` thì luôn được nhận; thiếu tồn thì cho âm và gắn `oversold` |
| Báo cáo | Tính từ các đơn / hoàn / thu trong `db.ts` cộng một bộ đơn lịch sử sinh sẵn (30 ngày) để bảng không trống |

Bản sao `local_ledger` (D17) là việc phía server, **không** giả lập trong `tgs_pos_react`. Fake chỉ trả thêm trường `mirror: {status}` trong chi tiết đơn, để màn hình có chỗ hiển thị.

**Kịch bản lỗi** (`scenarios.ts`, bật bằng `?scenario=a,b` hoặc bảng dev):

| Kịch bản | Hiệu ứng |
|---|---|
| `out_of_stock` | Mọi mã hết tồn |
| `price_changed` | Giá đổi giữa lúc kiểm giỏ và lúc chốt |
| `tax_missing` | Một số SKU chưa khai thuế |
| `not_sellable` | `htsoft_type=5` |
| `qr_paid_fast`, `qr_never_paid`, `qr_mismatch` | Các nhánh của thanh toán QR |
| `einvoice_fail` | Phát hành hoá đơn lỗi |
| `dup_sale` | Luôn có đơn nghi trùng |
| `session_expired` | API trả 401 |
| `network_flaky` | 20% request lỗi 503 |
| `lost_response` | Đơn được tạo nhưng response bị "mất": dùng để thử gửi lại cùng `Idempotency-Key` |
| `in_progress` | Lần gửi đầu trả `409 IN_PROGRESS` |
| `source_a_down` | Mọi endpoint nhóm A trả `503 SOURCE_A_UNAVAILABLE` |
| `offline` | Mọi request lỗi mạng (thử hàng đợi offline) |
| `slow` | Mọi request chậm 2 giây |

## 3. Danh sách endpoint đang FAKE và bên chịu trách nhiệm làm thật

Cả hai nhóm đều **chưa có**.

### Nhóm A: dữ liệu nguồn (bên cung cấp theo D13; POS chỉ đọc)

| Endpoint ([06](06-hop-dong-api.md)) | Dữ liệu | Ghi chú cho bên cung cấp |
|---|---|---|
| 🧪 `GET /pos/catalog/snapshot`, `/changes` | SP, ĐVT + tỉ lệ, barcode, danh mục, ảnh, thuế, `htsoft_type`, tracking / HSD | [K] phải bổ sung các trường mà bảng `products` của kế toán chưa có ([01](01-hien-trang.md) §4) |
| 🧪 `GET /pos/catalog/search`, `/barcode/:code` | tìm SP, mã lô / HSD con | |
| 🧪 `GET /pos/catalog/products/:id/lots`, `/hsd-children` | lô, mã định danh, HSD | |
| 🧪 `GET /pos/catalog/categories` | cây danh mục | |
| 🧪 `GET /pos/stock?skus=` | **tồn tức thời** theo kho chi nhánh | Bên giữ tồn trừ tồn (D11); thêm reserve / release cho module `pos` ([14](14-phu-luc-cho-nguon-nhom-a.md)) |
| 🧪 `GET /pos/promotions/definitions`, `/changes` | **định nghĩa** chương trình KM (D14) | Trả định nghĩa, không trả kết quả tính |
| 🧪 `/pos/stock/*`, `/pos/transfers/*`, `/pos/stock-requests/*` | báo cáo tồn, sổ kho, thẻ kho, phiếu kho (D16) | |
| 🧪 `GET /pos/reports/policies` | chính sách bán hàng (chỉ xem) | |
| 🧪 SSE `stock.changed`, `price.changed`, `catalog.version`, `promotions.version` | đẩy thay đổi | Không có thì POS poll `GET /pos/stock` mỗi 30 giây như hiện nay |

### Nhóm B: nghiệp vụ POS (module `pos`, D1)

| Endpoint | Ghi chú |
|---|---|
| 🧪 `POST /pos/auth/exchange`, `/refresh`, `/approve` | Fake chấp nhận mọi vé; user và quyền lấy từ fixture |
| 🧪 `GET /pos/bootstrap`, `/pos/sequences/reserve` | Một phần lấy từ danh mục kế toán sẵn có (`branches`, `payment_methods`, `posting_reasons`) |
| 🧪 `POST /pos/pricing/quote`, `/coupon` | Module `pos` tính bằng `@tgs/pos-core` trên dữ liệu nhóm A |
| 🧪 `/pos/customers…`, `/customers/:id/points`, `/pos/tax-lookup/:mst` | Bên giữ khách: Q17 |
| 🧪 `POST /pos/orders`, `GET /pos/orders/:id`, `dup-check`, ghi chú, bill Z, huỷ | Gọi bên giữ tồn trong lệnh này (D13) |
| 🧪 thanh toán, payment-intents (QR), thu thêm, đổi HTTT | |
| 🧪 hoàn, đổi trả | Bên giữ tồn cộng lại tồn |
| 🧪 hoá đơn điện tử | Phía sau theo Q3 |
| 🧪 quỹ, chuyển tiền, ca | `cash_transfer` **đã có thật** ở kế toán → có thể nối thật sớm (`hybrid`) |
| 🧪 tất cả `/pos/reports/*` (trừ `policies`) | |
| 🧪 cấu hình shop, nhật ký hoạt động | |

**Theo dõi tiến độ:** khi một endpoint có bản thật, đánh dấu ✅ ở bảng này, ghi kèm ngày và commit bên repo làm thật, rồi thêm nhóm đó vào `VITE_API_REAL`.

## 4. Sinh dữ liệu mẫu (fixtures)

`scripts/export-fixtures.ts` (chạy tay trên máy dev):

| Nguồn | Cách lấy | Đích |
|---|---|---|
| Sản phẩm, ĐVT, barcode, danh mục, lô / HSD, dưới 24 tháng | MySQL của Local (chỉ đọc): `wp_global_product_name`, `global_htsoft_stock_convert`, `global_product_cat`, `global_product_lots`, `global_milk_under24m`. Giới hạn khoảng 2.000 SP phổ biến | `products.json`, `units.json`, `categories.json`, `lots.json` |
| Giá | `wp_global_htsoft_price_list(_blog)`; thiếu thì sinh ngẫu nhiên hợp lý | `prices.json` |
| Khuyến mãi | `wp_global_selling_policy` (chỉ cấu hình, không có dữ liệu khách) | `promotions.json`. Cũng là đầu vào cho bộ test vàng của engine |
| Tồn | **Sinh ngẫu nhiên**: 0-200, khoảng 10% mã = 0, vài mã tồn thấp | `stock.json` |
| Khách | **Sinh giả** (tên Việt ngẫu nhiên, SĐT `09xxxxxxxx` giả). **Không** lấy từ `local_ledger_person` hay `wp_users` | `customers.json` |
| Chi nhánh, HTTT, lý do xuất / thu / chi, ngân hàng | Gọi API kế toán **đã có** (`/branches`, `/posting/payment-methods`, `/posting/reasons`, `/bank-accounts`) trên Docker local, hoặc chép tay | `branches.json`, `payment-methods.json`, `reasons.json`, `banks.json` |
| Đơn lịch sử 30 ngày | Sinh ngẫu nhiên từ các fixture trên | tạo lúc khởi động `db.ts` |

**Quy tắc:**
- Fixture được commit vào repo, nên **không chứa dữ liệu cá nhân thật** và không có giá vốn.
- `duanpos.sql`, `duanpos.csv` và `src/data/*.json` cũ bị xoá ([12](12-tan-dung-tgs-pos-react.md) §2).

## 5. Chuyển từ fake sang thật

1. Bên làm thật xong một nhóm endpoint, cập nhật OpenAPI.
2. POS chạy `npm run gen:api`. Nếu type đổi thì sửa handler fake cho khớp, để fake luôn đúng hợp đồng. Bỏ `openapi/pos.yaml` viết tay khi mọi nhóm đã có OpenAPI thật.
3. Chạy **contract test**: cùng một bộ Vitest gọi endpoint ở chế độ `mock` và `real` (môi trường test `ketoan_test`), parse response bằng zod, so cấu trúc.
4. Thêm nhóm đó vào `VITE_API_REAL` (chế độ `hybrid`), chạy Playwright e2e.
5. Khi mọi nhóm đã thật: build production với `VITE_API_MODE=real`. MSW **không** được đóng gói vào bản production (import động, có điều kiện).

## 6. Những chỗ trong docs đã đánh dấu FAKE

| File | Chỗ |
|---|---|
| [00-README](00-README.md) | D12, ghi chú luồng mới |
| [02-khao-sat-man-ban-hang](02-khao-sat-man-ban-hang.md) | §6 các nhóm AJAX lấy từ nhóm A |
| [03-khao-sat-cac-man-khac](03-khao-sat-cac-man-khac.md) | §1 cột "Nguồn mới" |
| [04-kien-truc-dich](04-kien-truc-dich.md) | đầu file, §1 sơ đồ, §7 cache |
| [05-mo-hinh-du-lieu-pg](05-mo-hinh-du-lieu-pg.md) | đầu file |
| [06-hop-dong-api](06-hop-dong-api.md) | đầu file: mọi endpoint đang FAKE; nhóm A / B |
| [07-frontend-react](07-frontend-react.md) | lớp `mocks/` |
| [09-migration-va-lo-trinh](09-migration-va-lo-trinh.md) | §4 lộ trình làm UI trên fake trước |
