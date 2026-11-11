# 15. Đối chiếu dữ liệu POS ↔ phần mềm kế toán (khảo sát 29/10/2026)

Khảo sát repo `tgs-ketoan` (bản ở `D:\tgs-ketoan-main`, commit `06b91f5`) và DB đang chạy trong Docker (`ketoan-db-1`, chỉ đọc). Mục đích: biết POS lấy được gì từ kế toán ngay bây giờ, còn thiếu gì, để chốt D13 ([10](10-cau-hoi-mo.md)) trên số liệu thật.

Số liệu ở đây là của tenant `tgs` (id 1). 15 tenant còn lại là tenant test (vài sản phẩm mỗi tenant).

## 1. Kế toán đã có sẵn cho POS

Module `catalog` ghi rõ vai trò: *"Danh mục hàng chuẩn — khai ở phần mềm kế toán, hệ thống bán hàng kéo về"*.

| Có sẵn | Chi tiết |
|---|---|
| `GET /api/v1/catalog/feed/products?after=&limit=` | Luồng thay đổi mặt hàng theo con trỏ, kèm thuế suất bán ra và **đơn vị tính quy đổi** (`units: unit, ratio, isDefault`) |
| `GET /api/v1/catalog/feed/prices?after=&limit=` | Luồng thay đổi giá theo (bảng giá, SKU, ĐVT) |
| `GET /api/v1/catalog/feed/meta?since=` | Nhóm hàng, bảng giá, bảng giá gán cho chi nhánh nào, mục đã xoá (tombstone) |
| Báo đổi danh mục (`catalog-notify.ts`) | Mỗi lần ghi danh mục / giá thành công, kế toán gọi `…/catalog-changed` sang hệ thống bán hàng (gom 1 lần trong khoảng debounce). Bên bán hàng vẫn tự kéo 5 phút / lần phòng khi lỡ. Hợp với sự kiện SSE `catalog.version` của POS ([04](04-kien-truc-dich.md) §6) |
| Cờ nghiệp vụ trên mặt hàng | `is_main` (giá công ty, không lấy giá chi nhánh), `is_under_24m` (cấm khuyến mãi), `no_sale`, `export_adjust` (BIT1), `is_kct`, `track_identifier` (theo lô / mã định danh), `parent_sku` |

## 2. Từng trường POS cần ([06](06-hop-dong-api.md) §2.2, [14](14-phu-luc-cho-nguon-nhom-a.md) §1)

| POS cần | Cột kế toán | Dữ liệu thật hiện có | Đánh giá |
|---|---|---|---|
| SKU, tên | `products.sku`, `name` | 20.988 mã | ✅ |
| ĐVT chính | `products.unit` | 20.988 / 20.988 | ✅ |
| ĐVT quy đổi (thùng / lon…) | `product_units` | **13 dòng** | ❌ Bảng có, chưa nạp |
| Thuế suất bán ra | `tax_out_code` → `tax_codes.rate` | 20.485 mã (8%: 17.116, 5%: 2.636, 10%: 722, 0%: 6, KCT: 5); **503 chưa khai** | ✅ 503 mã trống → POS chặn bán `TAX_NOT_DECLARED` |
| Nhóm hàng (cây danh mục) | `group_code` → `item_classes` | 20.988 / 20.988 | ✅ |
| Barcode nhà sản xuất | `products.barcode` (nhiều mã cách `/`) | **0** | ❌ Phải nạp từ WP |
| Giá bán theo chi nhánh | `price_lists`, `price_list_branches`, `product_prices` | **0 / 0 / 0** | ❌ Bảng có, chưa nạp. Giá hiện chỉ ở WP |
| Ảnh | `image_url` | chưa kiểm | |
| Hàng không bán / chỉ xuất điều chỉnh | `no_sale`, `export_adjust` | `no_sale`: 0 | ✅ cột có. Thay `htsoft_type = 5` ở WP |
| Dưới 24 tháng (cấm KM) | `is_under_24m` | **0** | ⚠ Cột có nhưng chưa đánh dấu mã nào; WP đang có bảng `global_milk_under24m` |
| Lô / HSD / mã định danh | — (chỉ có cờ `track_identifier`) | — | ❌ Kế toán không giữ lô / HSD |
| Tồn tức thời theo kho | — (xem §3) | — | ❌ |
| Định nghĩa khuyến mãi | — | — | ❌ Vẫn ở `tgs_selling_policy` (WP) |
| Chi nhánh, kho | `branches`, `warehouses` | 751 chi nhánh, 858 kho | ✅ |

**Kiểm chéo giá:** 19.055 / 20.988 mã kế toán có trong dump WP cũ; 7.386 mã có giá. Giá WP (`global_product_price`) × thuế suất kế toán ra đúng giá niêm yết (ví dụ Biomil Plus 1 400g: 300.926 × 1,08 = 325.000đ) → giá WP là **giá chưa thuế** và thuế suất ở kế toán đúng. Fixture của fake API dùng đúng ghép này (`tgs_pos_react/scripts/export-fixtures.mjs`).

## 3. Tồn kho ở kế toán: chưa dùng được cho bán hàng

- Kế toán **không có bảng tồn**. Tồn = cộng `inventory_movements` (qty có dấu: vào dương, ra âm).
- `inventory_movements` chỉ được ghi khi chứng từ **đã định khoản** (`document.service.ts`, sau `postingService.post`). Chứng từ còn chờ ở ACC14 chưa làm đổi tồn; bỏ định khoản thì gỡ.
- Hiện tenant `tgs` có **49 dòng** (phiếu mua / điều chỉnh / trả NCC test tháng 10, 3–4 chi nhánh). Chưa có phiếu bán, chưa có tồn đầu kỳ.
- Bảng `stock_levels` (242.048 dòng) là **tồn max / min** để đặt hàng, không phải tồn thực tế.

**Hệ quả cho D13 nhánh K:** muốn POS trừ tồn ngay trong transaction chốt đơn, kế toán phải có tồn tức thời **tách khỏi bước định khoản**: ghi biến động kho ngay khi nhận chứng từ (kể cả chờ duyệt), hoặc bảng tồn riêng (`stock_balances`, [14](14-phu-luc-cho-nguon-nhom-a.md) §4). Đây là việc của bên kế toán, cần đưa vào câu D13.

## 4. Gợi ý

1. **Danh mục, thuế, nhóm hàng, ĐVT:** POS lấy từ kế toán qua `feed/products` (adapter `source-a`). Không cần làm lại phía WP.
2. **Giá, barcode, ĐVT quy đổi, cờ dưới 24 tháng:** cần một lần nạp từ WP vào kế toán qua `POST /api/v1/catalog/import` (endpoint đã có: mặt hàng, bảng giá, giá, gán chi nhánh). Ai chạy và khi nào: hỏi bên kế toán.
3. **Tồn, lô / HSD, khuyến mãi:** kế toán chưa có. Đây là phần còn mở thật sự của D13.
4. **Lưu ý migration:** repo kế toán đã gộp 67 migration lịch sử thành `0001`…`0027` (ghi chú 23/10). Các chỗ trong docs ghi "migration mới nhất 0066" là số cũ; migration của module `pos` sẽ nối sau số mới nhất lúc làm.

## 5. Lỗi phát hiện ở `feed/products` (29/10) — cần bên kế toán sửa

**Triệu chứng:** kéo theo con trỏ, trang 2, 3… trả lại y hệt trang 1, `more` luôn `true`. Bên nào kéo hết danh mục qua `feed/products` sẽ lặp mãi (script thử của POS hết bộ nhớ sau 4 phút).

**Nguyên nhân** (`apps/api/src/modules/catalog/catalog.service.ts`, `parseCursor` / `cursorOf`): `products.updated_at` là `timestamptz` lưu tới **micro giây** (`…08:15:51.153274+07`), còn con trỏ tạo bằng `new Date(at).toISOString()` chỉ giữ **mili giây** (`…01:15:51.153Z`). Điều kiện `updated_at > '…51.153'` vì vậy luôn đúng với cả lô 18.210 mã nạp cùng thời điểm, nhánh `updated_at = … AND id > …` không bao giờ dùng tới.

**Cách sửa gợi ý** (chọn một): so sánh và sắp xếp theo `date_trunc('milliseconds', updated_at)`; hoặc đưa con trỏ về dạng chuỗi lấy thẳng từ PG (`updated_at::text` / số micro giây epoch). `feed/prices` dùng cùng cách tạo con trỏ nên cũng dính khi có nhiều dòng giá cùng thời điểm.

Trong lúc chờ sửa, script fixture của POS phát hiện con trỏ đứng yên rồi đọc thẳng DB (chỉ đọc).

## 6. Đối chiếu kế toán ↔ WP trên 7.526 mã có giá (29/10)

Nguồn WP: bảng `wp_global_product_name` trong dump cũ (chỉ trích cột sản phẩm, không lấy giá vốn). Chi tiết từng mã: `tgs_pos_react/scripts/data/doi-chieu-ketoan-wp.json`.

| Hạng mục | Kết quả |
|---|---|
| Barcode | WP có 7.001 mã có barcode (375 mã nhiều barcode, ngăn bằng `/` như quy ước kế toán); kế toán: 0. Fixture POS dùng barcode WP cho 6.044 mã |
| **Thuế suất** | WP ghi **8% cho mọi mã có giá** (7.532 / 7.532). Kế toán khai khác ở **1.021 mã**: 5% (962), 10% (58), 0% (1). Ví dụ Thảm đàn Honper HP-820: kế toán 5%, WP 8% |
| ĐVT | 231 mã khác, đa số chỉ khác hoa / thường (`chiếc` ↔ `Chiếc`); một số khác hẳn (`Bộ` ↔ `cái` 38 mã, `Lốc` ↔ `Hộp` 31 mã) |
| Có giá ở WP, không có ở kế toán | 6 mã (`106412144`, `131868082`, `138961406`, `160219008`, `160219009`, `190422021`) |

**Giá bán là giá đã gồm thuế.** POS hiện tại lấy giá từ bảng giá website (đã gồm thuế) và *không* dùng `global_product_price` nữa (`class-tgs-pos-global-products.php` ~dòng 1150); giá chưa thuế tính ngược `giá / (1 + thuế suất)`. Hợp đồng POS mới theo đúng cách này (`Product.price` = giá niêm yết gồm thuế). Đo trên dữ liệu thật: nếu lưu giá chưa thuế (số nguyên) rồi cộng thuế làm tròn theo dòng thì 374 / 7.532 giá niêm yết **không thể** ra đúng.

**Hệ quả của lệch thuế suất:** cùng giá niêm yết, tiền thuế trên hoá đơn đổi theo thuế suất (330.000đ: 5% → thuế 15.714; 8% → thuế 24.444). Cần chốt thuế suất chuẩn nằm ở đâu ([10](10-cau-hoi-mo.md) Q22).
