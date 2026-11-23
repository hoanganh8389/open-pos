<!-- [2026-11-23 11:59 PM Johnny Chu - Chu Hoàng Anh] P-0 ý 4 — bằng chứng: tắt tsm thì POS vẫn bán. -->
# Bằng chứng — tắt tsm thì POS vẫn bán (P-0 ý 4), 2026-11-23

Luật tối thượng P-0 ý 4 (chủ, 23/11 — open-setup `docs/chuong-trinh/OKT/00-ADR-OKT-1.md` §0; `LUAT-TOI-THUONG.md` của repo này):

> "Khi tsm tắt: POS vẫn chạy, đọc bảng mạng như cũ, không lỗi."

## 1. Trước khi sửa (main `0b15b70`), tsm tắt

Thử trên WordPress một site (okt-wp1) bằng `wp plugin deactivate tgs_shop_management`:

| Lối vào | Kết quả |
|---|---|
| Danh sách hàng màn bán (`TGS_POS_Global_Products::get_all_products_for_search`) | **FATAL** `Class "TGS_Item_Variant" not found` @ `class-tgs-pos-global-products.php:1568` |
| Chốt đơn (`TGS_POS_Ajax_Order::save_order`) | **FATAL** `Class "TGS_Item_Variant" not found` @ `class-tgs-pos-ajax-order.php:4509` |
| Phiếu chuyển kho nội bộ | trả lời JSON — `ready()` / `load()` đã kiểm `TGS_Global_Transfer` |
| Lịch sử mua toàn hệ thống | JSON `feature_missing` — `guard()` đã kiểm `TGS_Global_Customer_History` |

Rà tĩnh mọi lời gọi sang lớp của tsm (14 lớp, 66 lời gọi): chỉ `TGS_Item_Variant` gọi thẳng không đường lùi
(12 lời gọi / 8 tệp, có 6 lời gọi trong tệp đường bán D002-6: order-handler 65, 72; ajax-order 4509; global-products 1211, 1568, 1609).
Hằng của tsm (`TGS_LEDGER_*`, `TGS_TABLE_*`, `TGS_PERSON_*`) đều đã có `defined()`.
`stock-max` nạp tệp của tsm từ đĩa khi cần, có `file_exists` → thiếu tsm thì lùi êm (phụ thuộc mềm, ghi lại).

## 2. Cách sửa — không chạm tệp D002-6

- `includes/class-tgs-pos-tsm-fallback.php` — `TGS_POS_Tsm_Fallback`: đăng ký autoloader ở `plugins_loaded` (sau khi mọi plugin nạp).
  Chỉ khi mã gọi tới `TGS_Item_Variant` mà tsm chưa khai thì nạp bản dự phòng. tsm bật → lớp thật có sẵn, autoloader không chạy.
- `includes/tsm-fallback/class-tgs-item-variant.php` — bản dự phòng: `sends_tax`, `is_internal`, `of`, `item_id`, `describe`,
  `prime`, `flush`, `label`; quy tắc giữ đúng lớp thật (mã lạ = gửi thuế; Nội bộ không bao giờ gửi; thiếu cột gửi thuế = 1;
  bỏ dòng đã xoá). Đọc bảng qua `tgs_catalog_table('product')` (tsm tắt → bảng mạng).
- `bizgpt-pos.php` nạp lớp trên ngay sau `class-tgs-pos-catalog-table.php`.

**Vì sao nạp lười, không khai sẵn ở `plugins_loaded`:** bản đầu khai sẵn lớp → lúc bật lại tsm (`wp plugin activate`), tsm nạp
`class-tgs-item-variant.php` sau `plugins_loaded` → **"Cannot declare class TGS_Item_Variant" — tsm không bật được**. Đã thấy thật
trên okt-wp1 và sửa sang autoloader; sau đó tắt / bật tsm nhiều lượt trên cả hai bản cài đều bật được.
(`tgs_catalog_table` của tsm đã bọc `function_exists` nên hàm dự phòng của SW1-8a không gặp chuyện này.)

Còn lại (ngoài phạm vi, đề xuất): một request đã gọi `TGS_Item_Variant` (nạp bản dự phòng) rồi mới bật tsm trong CÙNG request đó
thì vẫn trùng tên. Màn bật plugin không gọi lớp này nên không gặp; chặn hẳn được bằng một dòng ở tsm
(`if (class_exists('TGS_Item_Variant', false)) return;` đầu `functions/class-tgs-item-variant.php`).

## 3. Kiểm — `tests/test-tat-tsm-wp.php`

Chế độ tự nhận theo tsm bật / tắt.

| Bản cài | tsm | Kết quả |
|---|---|---|
| okt-wp1 (một site, blog 1) | bật | **ĐẠT 9/9** — lớp thật là của tsm; bản dự phòng (nạp tên khác) = lớp thật trên 13 mã + 8 dòng thử phủ nhánh (Nội bộ cột 1 / 0, không gửi, clip, biến thể trống, đã xoá, promo, mã lạ); chốt đơn |
| okt-wp1 | **tắt** | **ĐẠT 6/6** — dùng bản dự phòng; `tgs_catalog_table` = bảng mạng; danh sách hàng chạy; chốt đơn tiền mặt qua `save_order` có phiếu bán |
| okt-wp shop-a (multisite, blog 2) | bật | **ĐẠT 9/9** |
| okt-wp shop-a | **tắt** (`--network`) | **ĐẠT 6/6** |

**I-0 — cùng một đơn (1 Cái 900000002 × 11.000 tiền mặt, ghi chú ca L2), tsm bật rồi tsm tắt, chụp sổ bằng
`tgs_shop_management/tools/lat-doc-sale-snapshot.php`, so bằng `PHASE-002-i0-census.selfcheck.mjs --compare`:**

- okt-wp1: phiếu #33 (tsm bật) ↔ #36 (tsm tắt), 3 phiếu mỗi đơn — 🟢 **Dòng sổ giống hệt**.
- okt-wp shop-a: phiếu #288 ↔ #291 — 🟢 **Dòng sổ giống hệt**.

Mã 900000002 seed bằng `lat-doc-seed.php` (`SEED_SKU=900000002`, nhập 10 qua đường nhập thật) vì phiếu nhập seed của 900000001 chỉ
tạo một lần và đã bán hết tồn.

Hồi quy (tsm bật): census `--check=I0` 🟢 (4 tệp đổi, không tệp D002-6); MS0 ĐẠT (211 tệp); `test-catalog-table-wp` 14/14 · 15/15;
`test-d002-7-ten-bang-wp` 10/10 · 10/10; `test-fallback-mapper` 24/24; `test-sale-code-bt` 20/20.
Sau mỗi lượt tsm được bật lại (okt-wp1 `active`, okt-wp `active-network`).
