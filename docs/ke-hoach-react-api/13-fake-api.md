# 13. Fake API: hiển thị dữ liệu khi API kế toán chưa có

Theo D10-D11 (chốt 23/10/2026):
- **Giá bán, tồn kho, danh mục, khuyến mãi** do **API kế toán (tgs-ketoan)** cung cấp.
- **Bên kế toán tự trừ tồn** khi nhận đơn.

Hiện **chưa có endpoint nào** trong số này. Toàn bộ API ở [06](06-hop-dong-api.md) vì thế được giả lập ngay trong `tgs-pos-react`. Nhờ vậy giao diện làm được độc lập, đến khi API thật xong thì bật từng nhóm sang API thật.

> **Ký hiệu trong các file docs:** 🧪 **FAKE** = phần đang chạy bằng dữ liệu giả, cần API thật thay thế. Danh sách đầy đủ ở §3.

## 1. Cách làm

| Thành phần | Chọn | Ghi chú |
|---|---|---|
| Chặn request | **MSW 2** (Mock Service Worker) | Chặn `fetch` ở tầng network. Code gọi API viết **y như gọi API thật**, nên khi chuyển sang API thật không phải sửa màn hình. Chạy được cả trong trình duyệt (dev / demo Vercel) lẫn Vitest / Node |
| Kho dữ liệu giả | Store trong bộ nhớ (`src/mocks/db.ts`), lưu xuống `localStorage` / IndexedDB | Tạo đơn xong thì Đơn hàng, Báo cáo, Tồn đều thấy thay đổi. Có nút "Reset dữ liệu giả" |
| Dữ liệu mẫu | `src/mocks/fixtures/*.json`, sinh bằng `scripts/export-fixtures.ts` (§4) | Đã làm sạch, không có thông tin cá nhân thật |
| Bật / tắt | `.env`: `VITE_API_MODE=mock` (mặc định khi dev), `real`, hoặc `hybrid` + `VITE_API_REAL=catalog,stock` (nhóm nào đã có API thật thì đi thật) | Chuyển dần theo từng nhóm endpoint |
| Nhận biết | Chế độ `mock` / `hybrid` hiện dải **"DỮ LIỆU GIẢ — chưa nối API kế toán"** ở đầu màn và in chữ "BẢN THỬ" trên bill | Tránh nhầm với bán thật |
| Độ trễ | Ngẫu nhiên 150-400ms; `?mockLatency=2000` để thử mạng chậm | Để thấy được trạng thái loading và skeleton |
| Kiểu dữ liệu | Handler trả về đúng type trong `src/api/schema.d.ts`; validate response bằng zod khi dev | Khi có OpenAPI thật, sinh lại type. Handler nào lệch hợp đồng sẽ báo lỗi khi build |

**Cấu trúc:**

```
src/mocks/
├─ browser.ts              setupWorker(...handlers), chỉ start khi VITE_API_MODE != real
├─ node.ts                 setupServer cho Vitest
├─ db.ts                   store giả: products, prices, stock, promotions, customers, orders, payments, returns…
├─ scenarios.ts            kịch bản lỗi bật bằng ?scenario= hoặc bảng điều khiển dev
├─ fixtures/               products.json, units.json, prices.json, lots.json, categories.json,
│                          promotions.json, customers.json, branches.json, payment-methods.json, reasons.json…
└─ handlers/
   ├─ auth.ts  bootstrap.ts  catalog.ts  stock.ts  pricing.ts  customers.ts
   ├─ orders.ts  payments.ts  returns.ts  einvoice.ts
   ├─ stock-docs.ts  transfers.ts  cash.ts  reports.ts  settings.ts  events.ts (SSE giả)
```

## 2. Hành vi giả lập cần đúng nghiệp vụ

Fake API không chỉ trả JSON tĩnh. Nó phải giả lập đủ luật để giao diện được kiểm thử thật:

| Luật | Fake API làm gì |
|---|---|
| **Kế toán tự trừ tồn** (D11) | `POST /pos/orders` trừ `stock` trong `db.ts`; hoàn hàng thì cộng lại. Thiếu tồn thì trả `409 OUT_OF_STOCK` kèm `details: [{sku, available}]`. **POS không tự trừ tồn ở client** |
| Giá, thuế, khuyến mãi do kế toán tính (D10) | `POST /pos/pricing/quote` tính giá theo bảng giá + ĐVT, thuế theo `tax_code`, khuyến mãi theo `promotions.json`. Giai đoạn đầu chỉ cần các loại phổ biến: buy_x_get_y, fixed_price, percent_discount, gift_by_amount. Các loại khác trả về "chưa hỗ trợ trong fake" |
| Server tự tính lại | `POST /pos/orders` chạy lại `quote`. Nếu `clientTotal` lệch thì trả `409 PRICE_CHANGED` |
| Idempotency | Lưu `Idempotency-Key` → response. Gửi lại cùng key thì trả kết quả cũ |
| Số phiếu | Cấp tuần tự theo chi nhánh, đúng định dạng `26001BT10000`. Bill Z = mã + `Z` |
| QR | Tạo `payment-intent` sống 5 phút; mặc định tự "đã thanh toán" sau 8 giây (phát SSE `payment.confirmed`) |
| Hoá đơn điện tử | Phát hành giả, trả số hoá đơn giả; kịch bản `einvoice_fail` trả lỗi CQT |
| Chống trùng đơn | `dup-check` trả đơn gần nhất cùng tổng tiền trong 10 phút |
| Phiên | Access token giả hết hạn sau 15 phút, refresh được; kịch bản `session_expired` trả 401 |
| Báo cáo | Tính từ các đơn / hoàn / thu trong `db.ts` cộng một bộ đơn lịch sử sinh sẵn (30 ngày) để bảng không trống |

**Kịch bản lỗi** (`scenarios.ts`, bật bằng `?scenario=a,b` hoặc bảng dev):

| Kịch bản | Hiệu ứng |
|---|---|
| `out_of_stock` | Mọi mã hết tồn |
| `price_changed` | Giá đổi giữa lúc quote và lúc chốt |
| `tax_missing` | Một số SKU chưa khai thuế |
| `not_sellable` | `htsoft_type=5` |
| `qr_paid_fast`, `qr_never_paid`, `qr_mismatch` | Các nhánh của thanh toán QR |
| `einvoice_fail` | Phát hành hoá đơn lỗi |
| `dup_sale` | Luôn có đơn nghi trùng |
| `session_expired` | API trả 401 |
| `network_flaky` | 20% request lỗi 503 |
| `slow` | Mọi request chậm 2 giây |

## 3. Danh sách endpoint đang FAKE và bên chịu trách nhiệm làm thật

Chia làm hai nhóm. Cả hai nhóm đều **chưa có**.

### Nhóm A: dữ liệu nguồn do kế toán cung cấp (POS chỉ đọc)

| Endpoint ([06](06-hop-dong-api.md)) | Dữ liệu | Ghi chú cho bên kế toán |
|---|---|---|
| 🧪 `GET /pos/bootstrap` | chi nhánh, user, menu, HTTT, lý do xuất, nguồn bán, cấu hình bill / QR / theme, số phiếu dự phòng | Một phần lấy từ danh mục kế toán sẵn có (`branches`, `payment_methods`, `posting_reasons`) |
| 🧪 `GET /pos/catalog/snapshot`, `/changes` | SP, ĐVT + tỉ lệ, barcode, danh mục, ảnh, thuế, `htsoft_type`, tracking / HSD | Kế toán phải bổ sung các trường mà bảng `products` chưa có ([01](01-hien-trang.md) §4) |
| 🧪 `GET /pos/catalog/search`, `/barcode/:code` | tìm SP, mã lô / HSD con | |
| 🧪 `GET /pos/catalog/products/:id/lots`, `/hsd-children` | lô, mã định danh, HSD | |
| 🧪 `GET /pos/catalog/categories` | cây danh mục | |
| 🧪 `GET /pos/stock?skus=` | **tồn tức thời** theo kho chi nhánh | **Kế toán quản lý và tự trừ tồn** (D11) |
| 🧪 `POST /pos/pricing/quote`, `/coupon` | **giá bán** theo bảng giá / ĐVT, thuế, **khuyến mãi** | Engine khuyến mãi nằm ở bên kế toán ([10](10-cau-hoi-mo.md) Q1) |
| 🧪 `GET /pos/customers…`, `/customers/:id/points` | khách (partners), điểm | |
| 🧪 `GET /pos/tax-lookup/:mst` | tra MST | |
| 🧪 `GET /pos/reports/policies` | chính sách bán hàng (chỉ xem) | |
| 🧪 SSE `stock.changed`, `price.changed`, `catalog.version` | đẩy thay đổi | Không có SSE thì POS poll `GET /pos/stock` mỗi 30 giây như hiện nay |

### Nhóm B: nghiệp vụ POS ghi vào DB kế toán (module `pos`, D1)

| Endpoint | Ghi chú |
|---|---|
| 🧪 `POST /pos/auth/exchange`, `/refresh`, `/approve` | Fake chấp nhận mọi vé; user và quyền lấy từ fixture |
| 🧪 `POST /pos/orders`, `GET /pos/orders/:id`, `dup-check`, ghi chú, bill Z | Bên kế toán trừ tồn trong cùng lệnh này |
| 🧪 thanh toán, payment-intents (QR), thu thêm, đổi HTTT | |
| 🧪 hoàn, đổi trả | Kế toán cộng lại tồn |
| 🧪 hoá đơn điện tử | |
| 🧪 chuyển kho, đề nghị, xuất điều chỉnh, kiểm kê | Tồn do kế toán cập nhật theo các phiếu này |
| 🧪 quỹ, chuyển tiền, chốt ca | `cash_transfer` **đã có thật** ở kế toán → có thể nối thật sớm (`hybrid`) |
| 🧪 tất cả `/pos/reports/*` | |
| 🧪 cấu hình shop, nhật ký hoạt động | |

**Theo dõi tiến độ:** khi một endpoint có bản thật, đánh dấu ✅ ở bảng này, ghi kèm ngày và commit bên tgs-ketoan, rồi thêm nhóm đó vào `VITE_API_REAL`.

## 4. Sinh dữ liệu mẫu (fixtures)

`scripts/export-fixtures.ts` (chạy tay trên máy dev):

| Nguồn | Cách lấy | Đích |
|---|---|---|
| Sản phẩm, ĐVT, barcode, danh mục, lô / HSD, dưới 24 tháng | MySQL của Local (chỉ đọc): `wp_global_product_name`, `global_htsoft_stock_convert`, `global_product_cat`, `global_product_lots`, `global_milk_under24m`. Giới hạn khoảng 2.000 SP phổ biến | `products.json`, `units.json`, `categories.json`, `lots.json` |
| Giá | `wp_global_htsoft_price_list(_blog)`; thiếu thì sinh ngẫu nhiên hợp lý | `prices.json` |
| Khuyến mãi | `wp_global_selling_policy` (chỉ cấu hình, không có dữ liệu khách) | `promotions.json` |
| Tồn | **Sinh ngẫu nhiên**: 0-200, khoảng 10% mã = 0, vài mã tồn thấp | `stock.json` |
| Khách | **Sinh giả** (tên Việt ngẫu nhiên, SĐT `09xxxxxxxx` giả). **Không** lấy từ `local_ledger_person` hay `wp_users` | `customers.json` |
| Chi nhánh, HTTT, lý do xuất / thu / chi, ngân hàng | Gọi API kế toán **đã có** (`/branches`, `/posting/payment-methods`, `/posting/reasons`, `/bank-accounts`) trên Docker local, hoặc chép tay | `branches.json`, `payment-methods.json`, `reasons.json`, `banks.json` |
| Đơn lịch sử 30 ngày | Sinh ngẫu nhiên từ các fixture trên | tạo lúc khởi động `db.ts` |

**Quy tắc:**
- Fixture được commit vào repo, nên **không chứa dữ liệu cá nhân thật** và không có giá vốn.
- `duanpos.sql`, `duanpos.csv` và `src/data/*.json` cũ bị xoá ([12](12-tan-dung-tgs-pos-react.md) §2).

## 5. Chuyển từ fake sang thật

1. Bên kế toán làm xong một nhóm endpoint, cập nhật OpenAPI.
2. POS chạy `npm run gen:api`. Nếu type đổi thì sửa handler fake cho khớp, để fake luôn đúng hợp đồng.
3. Chạy **contract test**: cùng một bộ Vitest gọi endpoint ở chế độ `mock` và `real` (môi trường test `ketoan_test`), parse response bằng zod, so cấu trúc.
4. Thêm nhóm đó vào `VITE_API_REAL` (chế độ `hybrid`), chạy Playwright e2e.
5. Khi mọi nhóm đã thật: build production với `VITE_API_MODE=real`. MSW **không** được đóng gói vào bản production (import động, có điều kiện).

## 6. Những chỗ trong docs đã đánh dấu FAKE

| File | Chỗ |
|---|---|
| [00-README](00-README.md) | Quyết định D9-D11, ghi chú luồng mới |
| [04-kien-truc-dich](04-kien-truc-dich.md) | §1 sơ đồ, §2 bố trí code, §7 cache |
| [05-mo-hinh-du-lieu-pg](05-mo-hinh-du-lieu-pg.md) | §4 tồn kho và §8 danh mục chuyển sang trách nhiệm bên kế toán |
| [06-hop-dong-api](06-hop-dong-api.md) | Đầu file: mọi endpoint đang FAKE; nhóm A / B |
| [07-frontend-react](07-frontend-react.md) | Vị trí code chuyển sang `tgs-pos-react`; lớp `mocks/` |
| [08-tich-hop-wordpress-va-cache](08-tich-hop-wordpress-va-cache.md) | §2 đồng bộ danh mục không còn thuộc phạm vi POS |
| [09-migration-va-lo-trinh](09-migration-va-lo-trinh.md) | Lộ trình làm UI trên fake trước |
| [10-cau-hoi-mo](10-cau-hoi-mo.md) | Q1 (cập nhật), Q15-Q17 (mới) |
