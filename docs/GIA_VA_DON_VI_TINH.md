# GIÁ BÁN & ĐƠN VỊ TÍNH TRONG POS

> Nguồn giá duy nhất của tgs_pos: **bảng giá theo website**
> Phiên bản: 1.0 | 2026-08-13

---

## 📋 MỤC LỤC

1. [Nguyên tắc bất di bất dịch](#1-nguyên-tắc-bất-di-bất-dịch)
2. [Mô hình dữ liệu](#2-mô-hình-dữ-liệu)
3. [Ý nghĩa từng cột](#3-ý-nghĩa-từng-cột)
4. [ĐVT bán chính — vì sao có](#4-đvt-bán-chính--vì-sao-có)
5. [API dùng trong tgs_pos](#5-api-dùng-trong-tgs_pos)
6. [Luồng chạy thực tế](#6-luồng-chạy-thực-tế)
7. [Nơi đã đấu nối](#7-nơi-đã-đấu-nối)
8. [Preload sản phẩm đầu phiên](#8-preload-sản-phẩm-đầu-phiên)
9. [Troubleshooting](#9-troubleshooting)
10. [Cổng kiểm tra giỏ trước khi ra đơn](#10-cổng-kiểm-tra-giỏ-trước-khi-ra-đơn)

---

## 1. NGUYÊN TẮC BẤT DI BẤT DỊCH

1. **Giá bán CHỈ lấy từ bảng giá của website.** Tuyệt đối không đọc
   `global_product_price` / `global_product_price_after_tax` của bảng sản phẩm
   global nữa. Hai cột đó vẫn còn trong DB nhưng POS coi như không tồn tại.
2. **ĐVT lấy từ Bảng gốc; giá tra theo TỪNG (mã, ĐVT) có fallback bảng giá công ty.**
   **ĐÃ ĐỔI 13/09/2026** để khớp HTsoft (`configs_for_skus`):
   - **Danh sách ĐVT của mã = Bảng gốc `unit_base`** (cấu trúc), KHÔNG lấy từ bảng giá.
     Giống HTsoft: ĐVT = MATHANGUNITGRID, giá tra riêng. Nhờ vậy mã chưa khai giá vẫn
     hiện đủ ĐVT (vd túi có Cái/Kg_140/Kg dù chưa có giá).
   - **Giá mỗi ĐVT**: bảng giá website → thiếu thì bảng giá công ty
     (`price_list.is_company_default = 1`) → vẫn thiếu = 0. Fallback THEO TỪNG ĐVT (HTsoft
     kho thiếu giá 1 ĐVT thì lấy từ BG cty TGS), không phải cả mã.
   - `stock_convert` giữ **sparse** (chỉ ĐVT có giá thật) — không nhân bản, raw sạch.
   - Chưa có Bảng gốc (chưa đồng bộ HTsoft) ⇒ chạy **đường cũ** (ĐVT+giá lấy thẳng từ bảng giá).
   - Vẫn tuyệt đối không rơi về `global_product_price` của bảng sản phẩm global.
3. **Bước CHỐT CUỐI ở POS đối chiếu GIÁ + TÊN + THUẾ HTsoft THẬT.** Lúc "kiểm tra tồn" trước
   thanh toán (`pos-cart-verify.js` → `fetchSaleUnitConfigsBySkus(skus, true, true)` → AJAX `live=1`):
   - **Giá**: `priceByKho` (KHO.PRICEGROUPID + fallback BG cty TGS) đè config; tự cập nhật + cảnh báo.
   - **Tên + Thuế**: `metaByCodes` (MATHANG.MHTEN, THUE, TAXID) → `htsoft_meta`. **Mã thuế = danh mục
     `MATHANGTAX`** (MATHANG.TAXID → MATHANGTAX.ID → TEN): ID1=R00 ID2=R05 ID3=R08 ID4=R10 **ID5=KCT**.
     ⇒ is_kct=(TEN=='KCT'); tax%=THUE (KCT→0). ⚠️ KHÔNG dùng `TAXABLE` (KHÔNG phải cờ KCT — vd 19100089
     R08 có TAXABLE=0, 161469001 KCT có TAXABLE=1). Server **ghi ngược**
     bảng `wp_global_product_name` (name/tax/is_kct) khi lệch → commit đọc lại is_kct đúng cho hoá đơn.
     Client: tên đổi → sửa+cảnh báo (hiện ở giỏ); thuế đổi → sửa `item.tax`+cảnh báo (KHÔNG hiện ở giỏ).
     **Điểm vào verify (đều qua `ensureCartReady({force})` → `verifyCartAgainstServer` → `live=1`):**
     thanh toán thường (`pos-order.js submitOrder`), **hoàn kết hợp đổi trả** (submitOrder là choke point DUY
     NHẤT — mở modal xác nhận đổi trả trước rồi rơi xuống ensureCartReady; phần BÁN MỚI kiểm HTsoft, phần HOÀN
     dùng giá/thuế khoá ở phiếu gốc), và **mobile** (`pos-mobile-flow.js`). Gift approval + mở khuyến mãi cũng gọi.
   - **LỖI HTsoft / tắt đẩy / ĐVT không có giá → giữ local** (fallback).
4. **GĐ2 — overlay TÌM KIẾM: chỉ TỒN + GIÁ HTsoft** (`class-tgs-pos-realtime-inventory-ajax.php`
   `get_stock_for_skus` param `live=1`; client `pos-barcode.js` `_doMergeRealtimeStock`): sau khi gõ xong
   (debounce 350ms, abort khi gõ tiếp, CHỈ dòng đang hiện ≤50), overlay TỒN realtime + giá ĐVT bán
   (`htsoft_prices`), fallback local. **KHÔNG lấy tên/thuế ở search** (đã cache lúc load GĐ3 + kiểm lại lúc
   chốt) → đỡ 1 truy vấn. **KHÔNG writeback** ở search. List hiện tức thì từ cache local; overlay chạy nền.
   **Search-as-you-type KHÔNG bắn HTsoft** (chỉ overlay sau khi ngừng gõ).
5. **GĐ3 — nạp catalog HTsoft cho mã CÓ GIAO DỊCH** (AJAX `tgs_pos_htsoft_catalog_warm`,
   `class-tgs-pos-ajax-htsoft.php`; client `pos-product-simple-search.js` `warmFromHtsoft`): sau khi list
   local sẵn (splash đóng), NGẦM (không await, không chặn load) lấy `DISTINCT local_product_sku` từ
   `wp_local_ledger_item` (mã shop này đã bán, vd ~485 mã) → enrich **tồn** (`stock_via_registry`) + tên
   (`metaByCodes`) + giá ĐVT bán (`priceByKho`) + thuế theo LÔ 400 (IN của SQL Server ≤ ~2100), **ghi ngược**
   tên/thuế về global, MERGE vào RAM `allProducts` (tồn/giá/tên/thuế; dựng lại field tìm kiếm nếu tên đổi).
   Nhờ cache TỒN sẵn nên lúc tìm kiếm **số đầu đã chuẩn HTsoft** (không hiện local rồi mới sửa). **Chạy mỗi
   lần load** (RAM dựng lại từ local mỗi lần → phải enrich lại; guard `_warming/_warmed` chống double-fire 1
   phiên; KHÔNG throttle vì sẽ để lộ local). LỖI HTsoft / tắt đẩy → giữ local. Kết nối HTsoft dùng chung 1
   lần/request (`htsoft_service`). ⚠️ TỒN vẫn là realtime — overlay lúc tìm kiếm vẫn refresh (bắt thay đổi
   từ lúc load), nhưng vì số đầu đã là HTsoft nên gần như không nhảy số.
3. **Mỗi website áp đúng 1 bảng giá.** Ràng buộc bằng `UNIQUE(blog_id)`.
4. **Luôn ưu tiên ĐVT bán chính** (`is_default_unit = 1`) khi tìm kiếm và khi
   thêm vào giỏ.
5. **tgs_pos KHÔNG phụ thuộc plugin `tgs_htsoft_stock_converter`.** Plugin kia chỉ
   là màn hình cấu hình (chạy ở hub, ghi thẳng vào DB). POS tự truy vấn bằng
   `TGS_POS_Price_List` — shop không cài plugin đó vẫn bán bình thường.
6. **Quà tặng khuyến mãi là ngoại lệ có chủ đích: giá giao dịch luôn = 0.** POS
   vẫn lấy ĐVT và kiểm tra tồn thật để xuất kho, nhưng tuyệt đối không áp lại
   giá bảng vào dòng có cờ quà tặng và không cộng dòng đó vào tổng phải thu.

---

## 2. MÔ HÌNH DỮ LIỆU

```
wp_global_htsoft_unit_base             ← BẢNG GỐC (Base) — khai CẤU TRÚC duy nhất
   1 SKU có N dòng (Hộp, Lốc_4, Thùng_48…): tỉ lệ quy đổi + ĐVT bán chính.
   KHÔNG có giá. Chỉ ở hub, KHÔNG sync xuống shop.
              │
              │  propagation (chiếu cấu trúc xuống MỌI bảng giá,
              │  giữ nguyên unit_price; ghi chú / ĐVT chính chỉ ghi đè
              │  khi bảng giá CHƯA override)
              ▼
wp_global_htsoft_price_list            ← danh sách bảng giá
   (TGS, Phú Thọ, Nguyễn Tất Thành…)
              ▲
              │  global_htsoft_price_list_id
              │
wp_global_htsoft_price_list_blog       ← BẢNG TRUNG GIAN: website ↔ bảng giá
   UNIQUE(blog_id) ⇒ 1 website = 1 bảng giá
              │
              ▼  price_list_id
wp_global_htsoft_stock_convert         ← cấu hình ĐVT + giá của TỪNG bảng giá
   1 SKU có N dòng (Hộp, Lốc_4, Thùng_48…)
   trong đó ĐÚNG 1 dòng is_default_unit = 1
   Thêm 2 cột cờ: note_overridden, default_unit_overridden
```

**POS không biết tới Base.** POS (và mọi consumer khác: `tgs_selling_policy`,
`tgs-viettel-invoice`, `tgs-bc-tk`) vẫn CHỈ đọc `wp_global_htsoft_stock_convert`
theo `price_list_id` như cũ — Base chỉ là màn cấu hình ở hub và đã "chiếu" đầy đủ
cấu trúc xuống bảng này. Không đổi code POS.

`wp_global_htsoft_price_list` / `_blog` / `_stock_convert` là **global** (`wp_`,
không theo blog) và được đồng bộ Hub → Shop qua `tgs-hub-api` / `tgs-pos-sync`.
`wp_global_htsoft_unit_base` KHÔNG sync (shop không cần).

Schema gốc: `tgs_shop_management/database/class-tgs-database.php`. Migration:
`2026_08_13_000100_*` (`is_default_unit`), `2026_08_13_000200_*` (bảng giá +
`price_list_id`), `2026_09_01_000100_*` (Base + 2 cột override + backfill +
propagate). Chi tiết Base: `tgs_htsoft_stock_converter/docs/BANG_GIA_VA_BASE.md`.

---

## 3. Ý NGHĨA TỪNG CỘT

### 3.1. `wp_global_htsoft_price_list` — danh sách bảng giá

| Cột | Ý nghĩa |
|---|---|
| `global_htsoft_price_list_id` | PK, chính là `price_list_id` dùng ở mọi nơi |
| `price_list_code` | Mã ngắn, UNIQUE (VD `TGS`, `PT`) — dùng đối chiếu khi sync |
| `price_list_name` | Tên hiển thị ("Bảng giá công ty TGS") |
| `price_list_note` | Ghi chú phạm vi áp dụng |
| `price_list_status` | 1 = đang dùng, 0 = ngừng |
| `is_default` | 1 = bảng giá mặc định — website **chưa được gán riêng** sẽ dùng bảng này. Chỉ 1 bảng được là mặc định |
| `is_deleted` / `deleted_at` | Xóa mềm (để sync đẩy lệnh xóa xuống shop) |

### 3.2. `wp_global_htsoft_price_list_blog` — website ↔ bảng giá

| Cột | Ý nghĩa |
|---|---|
| `blog_id` | ID website trong multisite. **UNIQUE** ⇒ 1 website chỉ áp 1 bảng giá |
| `global_htsoft_price_list_id` | Bảng giá website đó đang áp |
| `is_deleted` | 1 = đã gỡ áp dụng ⇒ website quay về bảng giá mặc định |

> Gỡ áp dụng là **xóa mềm**, không xóa cứng, vì `blog_id` là UNIQUE — lần gán lại
> sẽ update chính dòng cũ.

### 3.3. `wp_global_htsoft_stock_convert` — cấu hình ĐVT + giá

| Cột | Ý nghĩa |
|---|---|
| `price_list_id` | **Dòng này thuộc bảng giá nào.** Mọi query BẮT BUỘC lọc cột này |
| `global_product_sku` | Mã hàng (collation `utf8mb4_bin` → phân biệt hoa/thường) |
| `convert_unit` | Tên ĐVT bán hiển thị ở POS (`Hộp`, `Lốc_4`, `Thùng_48`). Collation `utf8mb4_unicode_ci` → không phân biệt hoa/thường |
| `convert_to_htsoft` | **Tỷ lệ quy đổi**: 1 ĐVT này = N đơn vị nhỏ nhất. ĐVT nhỏ nhất có tỷ lệ = 1 |
| `convert_from_tgs` | Luôn = 1 (giữ lại cho tương thích cũ) |
| `unit_price` | **Giá bán của trọn 1 ĐVT này** (không phải giá đơn vị nhỏ nhất). NULL = chưa khai giá |
| `unit_weight_kg` | Khối lượng 1 ĐVT (tuỳ chọn, dùng cho vận chuyển) |
| `is_default_unit` | **1 = ĐVT bán chính**, POS ưu tiên. Trong cùng (bảng giá, SKU) chỉ có duy nhất 1 dòng = 1, còn lại 0 |
| `convert_note` | Mô tả hiển thị ("1 Lốc = 4 Hộp") |

**Khóa quan trọng**
- `UNIQUE uk_list_sku_unit (price_list_id, global_product_sku, convert_unit)`
  → 2 bảng giá được phép khai cùng SKU + cùng ĐVT với giá khác nhau.
- `KEY idx_list_default (price_list_id, is_default_unit, global_product_sku)`
  → query "lấy ĐVT chính của các SKU" chạy bằng index.

> ⚠️ Cột tỷ lệ tên là `convert_to_htsoft`, **không phải** `convert_ratio`.
> Viết sai tên cột thì `$wpdb` trả rỗng âm thầm chứ không báo lỗi.

---

## 4. ĐVT BÁN CHÍNH — VÌ SAO CÓ

Trước đây POS **tự đoán** ĐVT nào nên bán mặc định: lấy tỷ lệ lớn nhất, né tên
chứa "thùng", suy giá ngược… Logic đoán nằm rải ở cả SQL (`ROW_NUMBER() OVER`)
lẫn JS, mỗi nơi một kiểu và hay sai.

Nay việc chọn được **chốt một lần ở khâu cấu hình** rồi ghi vào `is_default_unit`.
Từ 01/09/2026 việc chốt này làm ở **Bảng gốc** (nút *"Thống nhất ĐVT bán chính"*
trong màn *Khai báo tỉ lệ quy đổi*) rồi chiếu xuống mọi bảng giá; từng bảng giá
có thể tự đổi ĐVT bán chính riêng (cờ `default_unit_overridden = 1`). Quy tắc quét
ở Bảng gốc (không xét giá vì Base không có giá):

1. Tỷ lệ **> 1 gần nhất** và **có giá** (VD có 1, 3, 6, 8 → chọn 3; nếu 3 chưa
   có giá → xét 6…)
2. Loại mặc định các ĐVT chứa **Thùng / thung** và **kg / kg_** (kể cả có giá)
3. Không có ứng viên → quay về ĐVT **tỷ lệ = 1** (ưu tiên loại có giá)
4. Mỗi SKU trong bảng giá chỉ 1 dòng = 1, còn lại 0

**POS không được đoán lại.** Chỉ đọc cờ. Nếu SKU chưa được đánh dấu (bảng giá
mới, chưa bấm nút thống nhất), POS mới tạm lấy ĐVT nhỏ nhất có giá.

---

## 5. API DÙNG TRONG tgs_pos

Tất cả nằm ở `functions/class-tgs-pos-price-list.php` (class `TGS_POS_Price_List`),
nạp sớm trong `include/class-tmdpos-init.php`. **Không gọi SQL thẳng vào bảng
quy đổi ở bất kỳ đâu khác.**

```php
// Website hiện tại đang áp bảng giá nào (tự rơi về bảng mặc định nếu chưa gán)
$id   = TGS_POS_Price_List::current_id();          // int, 0 = hệ thống chưa có bảng giá
$name = TGS_POS_Price_List::current_name();        // "Bảng giá công ty TGS"

// Gói giá đầy đủ — dùng cho tìm kiếm, preload, thêm giỏ
$map = TGS_POS_Price_List::pricing_for_skus(['100861007', '100021001']);
$one = TGS_POS_Price_List::pricing_for_sku('100861007');
/*
[
  'price'           => 450000.0,   // giá 1 ĐVT NHỎ NHẤT (0 nếu chưa khai)
  'sale_unit'       => 'Lon',      // ĐVT bán chính (is_default_unit = 1)
  'sale_unit_price' => 450000.0,   // giá trọn 1 ĐVT chính
  'sale_unit_ratio' => 1.0,        // tỷ lệ của ĐVT chính
  'base_unit'       => 'Lon',      // tên ĐVT nhỏ nhất
  'has_price'       => true,       // false ⇒ hiển thị trống
  'configs'         => [ … ],      // toàn bộ ĐVT (cho việc đổi ĐVT trong giỏ)
]
*/

// Toàn bộ cấu hình ĐVT (đổi ĐVT trong giỏ)
$configs = TGS_POS_Price_List::configs_for_skus($skus);
// [sku => [ ['unit','ratio','unit_price','unit_weight_kg','is_default_unit'], … ]]

// Ghép vào SQL tự viết (hiếm khi cần)
$where = TGS_POS_Price_List::where_clause('m');    // " AND m.price_list_id = 1 "
```

**Cách tính `price` (giá đơn vị nhỏ nhất):** ưu tiên `unit_price` của dòng tỷ lệ 1;
không có thì suy ngược `unit_price / convert_to_htsoft` từ dòng đầu tiên có giá;
không có gì cả → `0`.

Class có cache trong 1 request và tự bỏ điều kiện `price_list_id` nếu shop chưa
chạy migration (cột chưa tồn tại) để không vỡ query.

---

## 6. LUỒNG CHẠY THỰC TẾ

```
Thu ngân gõ tìm sản phẩm
   → tìm trong RAM (danh sách preload)
   → không thấy → hỏi server tra bảng global (pos-barcode.js: searchProductsFromServer)
   → mỗi kết quả gắn: price (ĐVT nhỏ nhất) + large_unit/large_unit_price/large_unit_ratio
                       = ĐVT BÁN CHÍNH lấy từ bảng giá

Chọn sản phẩm → selectProductFromSearch()
   → addProductWithNearestLot() → enrichProductWithSaleUnits()
        → fetchSaleUnitConfigsBySkus()  (AJAX tgs_pos_get_converter_configs)
        → getPreferredSaleUnitConfig()  → LẤY dòng is_default_unit = 1
        → applySaleUnitPricing()        → giá theo ĐVT đã chọn

Đổi ĐVT trong giỏ → changeSaleUnit()
   → lấy unit_price của đúng dòng cấu hình ĐVT mới, quy đổi lại số lượng
```

Ở JS, cờ `is_default_unit` đi kèm từng config và **phải được giữ nguyên** khi
chạy qua `normalizeSaleUnitConfigs()`.

---

## 6b. BILL IN RA — BA ĐƯỜNG, MỘT NGUỒN

Đơn giá và số lượng in trên bill theo **ĐVT lúc bán**, không quy về ĐVT gốc. Có
ba đường in dùng chung một mẫu:

| Đường in | Nơi dựng HTML | Nơi lấy số |
|---|---|---|
| Lúc bán | `partials/pos-receipt-template.php` | giỏ hàng trên màn |
| In lại (màn Đơn hàng) | `TGSReceiptTemplate.generate()` | `TGS_POS_Ajax_Order::get_order_receipt_data()` |
| **Tra cứu công khai** | `TGSReceiptTemplate.generate()` | cùng hàm trên |

Đường thứ ba là trang `/tra-cuu-hoa-don-dien-tu` (plugin `tra-cuu-hoa-don-dien-tu`)
— khách mở từ nút **TRA CỨU HÓA ĐƠN** trong tin Zalo và **đối chiếu với tờ giấy
đang cầm trong tay**. Nó suy ra shop từ mã đơn (`wp_blogs.tgs_site_code`) rồi
`switch_to_blog()`, và in cả phiếu tách mã Z ngay dưới phiếu cha.

⚠ Sửa cách tính tiền / ĐVT trên bill thì sửa ở `get_order_receipt_data()` — cả
hai đường sau đổi theo. Đừng sửa trong plugin tra cứu: có test chặn việc thêm
công thức tiền vào đó.

Chi tiết: `wp-content/plugins/tra-cuu-hoa-don-dien-tu/docs/bill-va-tra-cuu.md`

---

## 7. NƠI ĐÃ ĐẤU NỐI

| File | Vai trò |
|---|---|
| `functions/class-tgs-pos-price-list.php` | **Nguồn giá duy nhất** |
| `functions/class-tgs-pos-global-products.php` | Preload, `search_products()`, `product_to_pos()` |
| `functions/ajax/class-tgs-pos-ajax-htsoft.php` | `tgs_pos_get_converter_configs` (cấu hình ĐVT cho giỏ) |
| `includes/class-tgs-pos-realtime-inventory-ajax.php` | Tồn + giá realtime theo SKU |
| `functions/ajax/class-tgs-pos-ajax-policy-stats.php` | Giá quà tặng khuyến mãi |
| `functions/class-tgs-pos-stock-report-service.php` | Giá trị tồn kho |
| `functions/class-tgs-pos-bctk-sales-service.php` | ĐVT cơ bản cho báo cáo BCTK |
| `includes/stock-max/class-tgs-pos-stock-max-helper.php` | Giá tham chiếu đặt hàng |
| `assets/js/pos-cart.js` | `getPreferredSaleUnitConfig()` — ưu tiên `is_default_unit` |
| `assets/js/pos-barcode.js` | Tìm kiếm + fallback lên server |

**Thêm chỗ mới cần giá?** Gọi `TGS_POS_Price_List::pricing_for_sku(s)`. Đừng
viết SQL mới vào `wp_global_htsoft_stock_convert`.

### 7.1. Hoá đơn điện tử khai theo ĐVT BÁN

Sổ kho quy mọi thứ về **đơn vị nhỏ nhất** cho dễ cộng tồn: bán 1 `Vỉ_4` thì
`local_ledger_item.quantity = 4` (Hộp). Nhưng **hoá đơn gửi cơ quan thuế phải
khai đúng thứ khách mua** — "1 Vỉ_4", đơn giá của trọn 1 Vỉ_4, chứ không phải
"4 Hộp". Khách cầm hoá đơn đối chiếu với bill mà thấy ĐVT khác là gọi lên shop.

POS đã lưu sẵn ĐVT bán ngay trên dòng sổ (đơn cũ thì nằm trong `..._meta`):

| Cột | Ví dụ | Nghĩa |
|---|---|---|
| `local_ledger_item_unit_name` | `Vỉ_4` | ĐVT lúc bán |
| `local_ledger_item_unit_quantity` | `1` | Số lượng theo ĐVT bán |
| `local_ledger_item_unit_ratio` | `4` | 1 Vỉ_4 = 4 Hộp |

Nơi quy đổi **duy nhất**: `TGS_Viettel_Invoice_Flow_Service::sale_unit_view()`.
Dùng chung cho payload gửi thuế, màn review trước khi gửi, và phiếu điều chỉnh
khi trả hàng — ba chỗ này bắt buộc phải khớp nhau.

**Tiền không đổi.** Đây thuần tuý đổi cách diễn đạt cùng một lượng hàng:

```
đơn giá theo ĐVT bán = tiền hàng sau CK ÷ số lượng theo ĐVT bán
```

Vẫn là công thức (3) của mô hình tiền, chỉ khác mẫu số. ⚠️ **Đừng nhân đơn giá
của đơn vị nhỏ nhất với tỷ lệ** — đơn giá đó hay là số lẻ vô hạn tuần hoàn
(9.259,259…), nhân lên rồi cắt số lẻ là tự chuốc sai lệch. Chia thẳng từ tiền
hàng thì `SL × đơn giá` mới bám sát tiền hàng.

> Việc **làm tròn** ba con số của dòng hoá đơn (đơn giá 2 số lẻ; Thành tiền
> trước thuế và Tiền thuế tròn đồng) không thuộc file này — luật ở
> `tgs_shop_management/docs/mo-hinh-tien-va-bang-local-ledger-item.md` và cài
> đặt ở `TGS_Viettel_Invoice_Flow_Service::api_line_amounts()`. Sau bước đó
> `SL × đơn giá` khớp Thành tiền trong phạm vi nửa đồng, không phải khớp tuyệt
> đối.

**Lùi về đơn vị nhỏ nhất khi dữ liệu mâu thuẫn.** `SL × tỷ lệ ≠ quantity` nghĩa
là ba cột trên đang lệch với sổ kho; khai theo chúng là khai sai lượng hàng với
cơ quan thuế. Khai theo đơn vị nhỏ nhất tuy không đẹp nhưng luôn đúng lượng.

**Trả hàng.** Phiếu hoàn ghi theo đơn vị nhỏ nhất, nên phải chia lại cho tỷ lệ
**lấy từ snapshot của hoá đơn gốc** (`smart_filtered_payload.items[].unit_ratio`),
không tính lại từ bảng giá — bảng giá có thể đã đổi ĐVT sau ngày bán, còn hoá
đơn gốc thì đứng yên. Hoá đơn phát hành trước khi có trường này đọc ra 0 ⇒ coi
như 1, tức vẫn là đơn vị nhỏ nhất, đúng bằng cách hoá đơn đó đã khai.

> Hệ quả: hoàn 1 Hộp trong 1 Vỉ_4 thì phiếu điều chỉnh khai **0,25 Vỉ_4**. Số
> tiền đúng và vẫn neo vào dòng của hoá đơn gốc, nhưng số lượng là số lẻ.

---

## 8. PRELOAD SẢN PHẨM ĐẦU PHIÊN

`get_all_products_for_search()` không nạp cả 20k sản phẩm global nữa. Nó gom mã
hàng **thực sự có phát sinh ở website này**:

```sql
SELECT … FROM (
    SELECT local_product_sku AS sku
    FROM wp_<blog>_local_ledger_item     -- nhập / xuất / điều chỉnh
    WHERE local_product_sku IS NOT NULL AND TRIM(local_product_sku) <> ''
    GROUP BY local_product_sku
) s
INNER JOIN wp_global_product_name p ON p.global_product_sku = s.sku
```

Thực đo: **19.520 → 472 sản phẩm** (blog 1). Giá của từng mã lấy tiếp bằng
`pricing_for_skus()`.

Hệ quả cần nhớ: hàng **chưa từng có phiếu nào** sẽ không nằm trong RAM ⇒
`pos-barcode.js` bắt buộc phải giữ fallback hỏi server, nếu không hàng mới nhập
lần đầu sẽ không bán được.

> Ghi chú collation: `local_product_sku` là `utf8mb4_unicode_520_ci`, còn
> `global_product_sku` là `utf8mb4_bin`. JOIN thẳng vẫn chạy (MySQL lấy `_bin`),
> nhưng khi viết query mới nên nhớ khác biệt này.

---

## 9. TROUBLESHOOTING

| Hiện tượng | Nguyên nhân thường gặp |
|---|---|
| Toàn bộ sản phẩm giá 0 | Website chưa được gán bảng giá **và** hệ thống chưa có bảng giá `is_default = 1` |
| Vài sản phẩm giá 0 | SKU đó chưa được khai trong bảng giá đang áp — đúng thiết kế, vào màn hình cấu hình thêm |
| Sai giá so với shop khác | Đúng — 2 website áp 2 bảng giá khác nhau. Kiểm tra `wp_global_htsoft_price_list_blog` |
| POS lấy nhầm ĐVT (VD ra Thùng) | Bảng giá đó chưa bấm **"Thống nhất ĐVT bán chính"** ⇒ chưa có dòng `is_default_unit = 1` |
| Đổi giá ở hub mà shop chưa thấy | Chờ sync Hub → Shop; kiểm tra `updated_at` của dòng cấu hình có tăng không |
| Query trả rỗng bất thường | Kiểm tra tên cột `convert_to_htsoft` và điều kiện `price_list_id` |

Câu SQL kiểm tra nhanh một mã hàng:

```sql
SELECT c.price_list_id, l.price_list_name, c.convert_unit,
       c.convert_to_htsoft AS ty_le, c.unit_price, c.is_default_unit
FROM wp_global_htsoft_stock_convert c
JOIN wp_global_htsoft_price_list l
  ON l.global_htsoft_price_list_id = c.price_list_id
WHERE c.global_product_sku = '100861007'
  AND (c.is_deleted = 0 OR c.is_deleted IS NULL)
ORDER BY c.price_list_id, c.convert_to_htsoft;
```

Website đang áp bảng giá nào:

```sql
SELECT b.blog_id, l.price_list_name
FROM wp_global_htsoft_price_list_blog b
JOIN wp_global_htsoft_price_list l
  ON l.global_htsoft_price_list_id = b.global_htsoft_price_list_id
WHERE (b.is_deleted = 0 OR b.is_deleted IS NULL);
```

---

## 10. CỔNG KIỂM TRA GIỎ TRƯỚC KHI RA ĐƠN

> Bổ sung 14/08/2026 · `assets/js/pos-cart-verify.js`

### 10.1. Vì sao cần

Màn tìm kiếm cố tình hiện sản phẩm **ngay** từ bộ nhớ nạp sẵn đầu phiên, rồi
mới hỏi server tồn & giá thật (xem mục 8). Đổi lại tốc độ, ta chấp nhận số tồn
và đơn giá lúc thêm vào giỏ **có thể là số cũ**. Nếu cứ thế chốt đơn:

- Bán quá tồn — hàng đã hết ở kho mà giỏ vẫn cho bán
- Sai tiền — bảng giá vừa đổi
- Dòng đang chọn ĐVT lớn (Thùng ×24) nhưng tồn còn 8 lon → **không bán nổi 1
  thùng**, phải hạ về ĐVT nhỏ hơn

### 10.2. Dấu hiệu "dữ liệu cũ" trên màn tìm kiếm

Mỗi dòng kết quả mang cờ `_priceFresh`:

| Nguồn kết quả | `_priceFresh` |
|---|---|
| Bộ nhớ nạp sẵn (preload) / cache cũ | `false` — ô **tồn** và **đơn giá** làm mờ + gạch chân chấm |
| Hỏi thẳng server (fallback tìm kiếm) | `true` |
| Sau khi `mergeRealtimeStockForResults()` patch xong | `true` |

Dưới bảng có dòng trạng thái: *đang cập nhật* (chấm nhấp nháy) → *ô mờ là số
nạp sẵn* → *đã là số mới nhất*. Nhân viên nhìn ra ngay đâu là số tham khảo.

### 10.3. `ensureCartReady()` — gọi ở mọi thao tác chốt đơn

```js
const ready = await this.ensureCartReady({ actionLabel: "thanh toán" });
if (!ready) return;   // modal cảnh báo đã tự mở
```

Đang gắn ở:
- `submitOrder()` (pos-order.js) — **cổng duy nhất** ra đơn, phủ cả nút Thanh
  toán, phím tắt và chia tiền
- `openCompactPromotionModalChecked()` (pos-ui.js) — khuyến mãi tính theo số
  lượng & giá nên cũng phải chốt lại trước

Thêm thao tác chốt đơn mới ⇒ gọi hàm này đầu tiên.

### 10.4. Nó làm gì

2 request song song (tồn realtime + cấu hình ĐVT/giá theo bảng giá, ép bỏ
cache), rồi với từng dòng giỏ:

| Tình huống | Xử lý |
|---|---|
| ĐVT đang chọn không còn trong bảng giá | Chuyển về **ĐVT bán chính** |
| Tồn = 0 | **Chặn** — liệt kê ở modal đỏ, có nút bỏ dòng khỏi giỏ |
| Tỷ lệ ĐVT > tồn (không đủ 1 đơn vị) | Hạ xuống ĐVT lớn nhất mà tồn bán được |
| Số lượng > tồn | Kẹp về số bán được, quy tròn theo ĐVT |
| Giá theo ĐVT đã đổi | Cập nhật + báo giá cũ → giá mới |
| Dòng quà tặng | Kiểm tra tồn + ĐVT, luôn giữ giá 0 và không cộng vào tổng thanh toán |

**Nguyên tắc:** tự sửa hết những gì sửa được rồi báo lại một lượt; chỉ chặn khi
thật sự không bán được. Có thay đổi thì modal hiện ra và nhân viên bấm Thanh
toán lần nữa — để không chốt đơn với con số khác con số vừa nhìn.

Chi tiết giữ trải nghiệm mượt:
- **TTL 4 giây** (`CART_VERIFY_TTL`): bấm 2 lần liên tiếp không phải chờ 2 lần
- **Mất mạng thì không chặn bán** — báo toast rồi cho đi tiếp
- Hàng **tracking** không bị đụng số lượng: lô đã quét là lô đã quét

### 10.5. Kiểm thử

`node verifytest.js` (bộ test mô phỏng 8 tình huống: tồn 0, hạ ĐVT 2 cấp, kẹp
số lượng, đổi giá, ĐVT biến mất, hàng tracking, và trường hợp không có gì đổi).

### 10.6. Tồn dùng chung giữa các hoá đơn đang mở

Nhiều tab hoá đơn cùng ăn **một kho**. Hoá đơn 1 giữ 1 lon thì hoá đơn 2 chỉ còn
bán được 7 dù cột "SL tồn" vẫn hiện 8.

Trước đây `setQtyByUnit()` **kẹp số im lặng** ngay tại chỗ, nên
`setQtyNonTracking()` không bao giờ nhận được giá trị vượt ngưỡng và cảnh báo
sẵn có của nó không bao giờ chạy → thu ngân bấm "+" mà số không nhúc nhích,
không hiểu vì sao.

Nay có 2 lớp báo:

1. **Ngay trên dòng giỏ** — ô SL tồn kèm chú thích xám nhạt `(−1)`, hover ra
   tooltip đầy đủ: *"Tồn dùng chung cho mọi hoá đơn đang mở. Hóa đơn 1 đang giữ
   1 Lốc_4. Hoá đơn này còn bán được 18 Lốc_4."*

   > **Con số này CÙNG ĐVT với cột SL tồn.** Cột hiển thị 19 Lốc_4 thì phần bị
   > giữ cũng phải tính theo Lốc_4. Bản đầu đếm theo đơn vị nhỏ nhất nên cùng
   > một tình huống mà hoá đơn này ghi −4, hoá đơn kia ghi −12 — không đối chiếu
   > được với cột bên cạnh.
   >
   > Công thức lấy hiệu của chính 2 số đang hiển thị nên luôn khớp:
   > `bị giữ = getDisplayStockByUnit() − getMaxSaleQtyByUnit()`.
   > Hoá đơn kia giữ số lẻ không chia chẵn ĐVT thì tooltip mô tả theo đơn vị
   > nhỏ nhất ("đang giữ 3 Lon").
2. **Khi bấm vượt ngưỡng** — toast nêu đích danh:
   *"Chỉ bán được 7 Lon — Hóa đơn 1 đang giữ 1"*.
   Không có tab nào giữ thì báo theo tồn: *"Tồn chỉ còn 8 Lon"*.

Hàm dùng lại (pos-cart.js):

```js
getOtherTabsHoldingProduct(productId)  // [{label: 'Hóa đơn 1', qty: 1}]
describeOtherTabsHolding(productId)    // "Hóa đơn 1 đang giữ 1"
getOtherTabsHoldingQty(item)           // 1  — theo ĐVT đang hiển thị
getOtherTabsHoldingBaseQty(item)       // 4  — theo đơn vị nhỏ nhất
getStockHoldTooltip(item)              // câu đầy đủ cho tooltip
```


### 10.7. Đồng bộ NỀN sau mỗi thao tác giỏ

Bản đầu chỉ kiểm tra lúc bấm Thanh toán → nhân viên thao tác xong mới bị dội
cảnh báo, mà màn POS vốn đã nhiều cảnh báo. Nay đẩy việc kiểm lên **ngay lúc
thao tác giỏ**:

```js
scheduleCartFreshnessCheck()   // debounce 500ms, gọi sau mỗi thay đổi giỏ
refreshAllTabsFreshness()      // đối chiếu TOÀN BỘ hoá đơn đang mở
```

Đang gắn ở: `addToCartWithLot()`, `removeFromCart()`, `changeSaleUnit()`.

**Vì sao quét tất cả các tab:** tồn dùng chung. Bỏ hàng ở hoá đơn 1 là nhả tồn
cho hoá đơn 2, nên phải tính lại cả hai. Các tab xử lý tuần tự và
`getUsedQuantityForProduct()` đọc dữ liệu sống, nên tab kẹp trước sẽ nhả chỗ cho
tab sau — không bị kẹp chồng (tồn 8, hai tab mỗi tab 7 → ra 1 + 7, không phải
1 + 1).

**Cách báo — cố ý nhẹ, không chắn màn hình:**

| Nơi | Hiển thị |
|---|---|
| Nút Thanh toán & Khuyến mãi | Chấm nhỏ nhấp nháy — **KHÔNG khoá nút** |
| Dòng vừa được tự sửa | Dấu `↻` cam cạnh mã hàng, tooltip = nội dung đã sửa |
| Dòng hết tồn | Dấu `✕` đỏ, tooltip = lý do |
| Tổng kết | 1 toast gọn: *"Đã cập nhật N dòng theo tồn & giá mới nhất"* |

Không có gì đổi thì **im lặng hoàn toàn** — không toast, không dấu.

`item._syncNote` / `item._syncBlocked` là 2 field điều khiển dấu trên dòng; hết
lệch thì tự xoá để nhân viên không hiểu nhầm là vẫn đang sai.

Modal `showCartVerifyModal` giờ chỉ còn là lưới an toàn cuối: vì dữ liệu đã được
làm mới ngay lúc thao tác, đến lúc bấm Thanh toán gần như không còn gì để báo.


### 10.8. Tuyệt đối không chặn thao tác

Bản đầu khoá nút Thanh toán / Khuyến mãi trong lúc đồng bộ nền. Sai: quầy đông
quét chục hộp sữa, mạng chậm, thu ngân phải đứng chờ chấm xoay mới bấm được —
không bán được hàng.

Nguyên tắc đã chốt:

1. **`isCartSyncing` chỉ để hiện chấm báo hiệu.** Không bao giờ dùng nó trong
   `:disabled` hay `canStartCompactCheckout()`.
2. **Debounce 1,2 giây.** Quét 10 món liên tiếp chỉ hỏi server 1 lần, sau khi
   thu ngân ngừng tay.
3. **Bấm Thanh toán giữa chừng vẫn mượt.** `ensureCartReady()` thấy có lần đồng
   bộ đang chạy (`_cartSyncPromise`) thì **chờ ké** kết quả đó, không bắn thêm
   request. Đo thực tế: mạng 800ms → bấm giữa chừng chỉ chờ nốt phần còn lại
   rồi chốt đơn.
4. **Mất mạng không chặn bán** — bỏ qua lần đồng bộ đó, lần thao tác sau kiểm lại.

> Bài học: đồng bộ nền là để *an toàn hơn mà không ai cảm thấy*. Hễ nó bắt người
> dùng chờ thì đã hỏng mục đích.

#### Ba lỗi đã sửa sau khi chạy thật

1. **Xoá cache cấu hình ĐVT trước khi gọi server.** Đồng bộ nền cứ 1,2s lại làm
   rỗng cache của mọi SKU trong giỏ (`force: true` xoá trước rồi mới fetch), nên
   lần thêm hàng ngay sau đó `enrichProductWithSaleUnits()` không còn gì để dùng
   và phải **chờ mạng mới thêm được vào giỏ**. Nay `force` chỉ có nghĩa "gọi lại
   server", cache cũ giữ nguyên để dùng ngay, có kết quả mới thì ghi đè.
   → Thêm hàng trong lúc đang đồng bộ: **0ms**.

2. **Cờ `searchStockSyncing` kẹt `true`.** Chỉ tắt khi từ khoá không đổi, nên gõ
   thêm một chữ là request cũ kết thúc mà cờ nằm lì → dòng *"Đang cập nhật tồn &
   giá mới nhất…"* ở lại vĩnh viễn, nhân viên tưởng hệ thống đang bận. Nay
   `finally` luôn tắt cờ.

3. **Bỏ hẳn dòng chữ trạng thái dưới bảng tìm kiếm.** Nó gây hiểu nhầm là đang bị
   khoá. Giữ lại đúng một tín hiệu: ô Tồn/Đơn giá làm mờ khi số chưa được làm
   mới. Ít chữ, không ai tưởng mình phải chờ.

### 10.9. Thêm vào giỏ phải 0 giây

Thủ phạm cuối cùng: luồng thêm hàng `await enrichProductWithSaleUnits()` — một
request lấy cấu hình ĐVT. Lần đầu chạm tới SKU nào là phải chờ mạng xong hàng
mới vào giỏ. Enter, double-click, nút Chọn đều dính.

**Cách sửa:** dòng tìm kiếm ĐÃ mang sẵn `unit` + `price` + `large_unit` /
`large_unit_price` / `large_unit_ratio` — mà `large_unit` chính là **ĐVT bán
chính** server lấy từ bảng giá. Đủ để vào giỏ đúng ĐVT, đúng giá, không cần
hỏi lại.

```js
buildSaleUnitConfigsFromProduct(product)  // dựng configs từ chính dòng tìm kiếm
enrichProductWithSaleUnitsSync(product)   // KHÔNG await, dùng cache nếu có
```

`enrichProductWithSaleUnitsSync()` = cache → nếu chưa có thì dựng tạm từ dòng
tìm kiếm → **vẫn gọi server ở nền** để chỉnh lại. Mọi luồng thêm giỏ trong
`pos-category.js` đã đổi sang bản sync này.

Đo với mạng giả lập **3 giây**: dựng ĐVT 1ms, vào giỏ 1ms, chọn đúng `Lốc_4`,
đủ 2 ĐVT để đổi, giá đơn vị nhỏ nhất đúng 6.500 (26.000/4).

Chặn bán vẫn giữ nguyên: `stock_qty <= 0` lúc chọn thì không cho vào giỏ; đồng
bộ nền phát hiện hết tồn sau đó thì đánh dấu ✕ và chặn ở bước thanh toán.

> Nguyên tắc: **thao tác của thu ngân không bao giờ được chờ mạng.** Dữ liệu
> hiển thị có thể cũ vài giây — đã có đồng bộ nền và cổng kiểm tra lúc chốt đơn
> lo phần đúng sai.

### 10.10. Chặn thêm vượt tồn NGAY, và nút Thanh toán phải nói mình đang làm gì

**Lỗi 1 — thêm vượt tồn rồi mới bị kéo về.** `addProductWithNearestLot()` chỉ
kiểm tra `stockQty > 0`, không trừ phần đã nằm trong giỏ. Tồn 8 mà bấm Enter
liên tục vẫn lên 9, rồi 1,2 giây sau đồng bộ nền mới kéo về 8 — nhìn như hệ
thống "nhận rồi lại nhả".

Nay chặn ngay tại chỗ bằng phép tính **thuần local** (không hỏi mạng nên vẫn
0 giây):

```js
available = stockQty − getUsedQuantityForProduct(id)   // trừ MỌI hoá đơn đang mở
if (available < ratio) → không thêm, báo lý do, trả về false
```

Thông báo nêu đích danh: *"Đã lấy hết tồn vào giỏ — Hóa đơn 1 đang giữ 8"*.
Trả `false` nên danh sách tìm kiếm ở lại để chọn mã khác, và **không** báo
"đã thêm" nữa.

**Lỗi 2 — bấm Thanh toán thì đơ, không biết đang chờ gì.** Hai nguyên nhân:

1. `ensureCartReady()` chạy kiểm tra cuối nhưng `isVerifyingCart` không được
   dùng ở đâu trên giao diện → nút đứng im như treo. Nay `isCompactCheckoutBusy()`
   tính cả cờ này, nút hiện **"Đang kiểm tra tồn…"**.
2. Nếu giỏ vừa đổi mà đồng bộ nền còn đang đếm ngược 1,2s, `ensureCartReady()`
   **huỷ đồng hồ và chạy ngay** thay vì đợi hết giờ rồi mới bắt đầu.
   Đo được: 265ms thay vì 1,2s + thời gian mạng.

> Phân biệt hai loại chờ: chờ **nền** (thu ngân đang làm việc khác) thì chỉ
> chấm nhỏ, không khoá gì; chờ **có chủ đích** (đã bấm Thanh toán) thì phải
> hiện rõ đang làm gì.

### 10.11. Xoá ĐVT ở bảng giá mà POS vẫn bán giá cũ (lỗi tester bắt được)

Kịch bản: quản trị xoá ĐVT `Lon` của một mã, bảng giá chỉ còn `haha` ×3 = 45.000.
POS vẫn hiện dòng cũ `8 Lon × 490.000` và **bấm Thanh toán vẫn qua**.

**Nguyên nhân:** `normalizeSaleUnitConfigs()` tự **CHÈN THÊM một đơn vị gốc ảo**
(tỷ lệ 1, giá `null`) khi bảng giá không có dòng tỷ lệ 1:

```js
if (!normalized.some((cfg) => cfg.ratio === 1)) {
  normalized.unshift({ unit: safeBaseUnit, ratio: 1, unit_price: null });
}
```

`safeBaseUnit` lấy từ chính dòng giỏ = `Lon`. Nên sau khi normalize, `Lon` lại
xuất hiện → khâu kiểm tra tưởng ĐVT còn hợp lệ → giữ nguyên giá cũ.

**Sửa:** đối chiếu ĐVT với **danh sách GỐC server trả về**, không phải danh sách
đã normalize. Ba tình huống, hai trong số đó CHẶN thanh toán:

| Tình huống | Xử lý |
|---|---|
| ĐVT đang chọn không còn trong bảng giá | Tự chuyển sang **ĐVT bán chính**, ghi cảnh báo |
| Bảng giá không còn ĐVT nào cho mã | **Bán giá 0**, ghi chú nhẹ — KHÔNG chặn |
| ĐVT còn nhưng chưa khai giá | **Bán giá 0**, ghi chú nhẹ — KHÔNG chặn |
| ĐVT khớp và có giá | Im lặng, không làm phiền |

> **Chỉ HẾT TỒN mới được chặn thanh toán.** Thiếu giá không phải lý do chặn:
> hàng vẫn có tồn, vẫn xuất kho được, và nhiều vật tư bán kèm (túi, thìa…) cố ý
> để giá 0. Bản đầu chặn ở đây là sai — mặt hàng còn tồn 75 vẫn bị báo "không
> bán được / hết tồn", thu ngân đi tìm hàng trong kho rồi hoang mang.
>
> Thông báo cũng phải nêu **đúng lý do của chính dòng đó**, không gán tất cả
> thành "hết tồn".

> **Nguyên tắc: giá đi theo ĐVT.** ĐVT sai thì giá sai. Không có ĐVT hoặc ĐVT
> chưa có giá thì KHÔNG được đoán từ nguồn khác; bán giá 0 và ghi cảnh báo nhẹ.
> Riêng dòng quà tặng luôn giữ giá giao dịch 0 dù SKU đó có giá trong bảng giá.

### 10.12. Đơn vị gốc ẢO không được lọt ra ô chọn ĐVT

Tiếp theo 10.11: sau khi chặn được ở khâu thanh toán, ô chọn ĐVT ở dòng giỏ VẪN
hiện `Lon` — đơn vị mà quản trị đã xoá khỏi bảng giá.

Vì `normalizeSaleUnitConfigs()` chèn thêm đơn vị gốc ảo (tỷ lệ 1, giá `null`) để
nội bộ luôn có mốc quy đổi. Nó cần cho phép tính, nhưng **không được cho chọn** —
chọn nó là bán ra không có giá.

**Sửa:** đánh dấu `_synthetic: true` khi chèn, rồi:

| Nơi dùng | Xử lý |
|---|---|
| Ô chọn ĐVT ở giỏ (`getCompactSaleUnitOptions`) | Lọc bỏ `_synthetic` khi còn ĐVT thật |
| ĐVT chọn sẵn (`getPreferredSaleUnitConfig`) | Né `_synthetic` ở mọi nhánh fallback |
| Kiểm tra trước chốt đơn (`_verifyLine`) | Đối chiếu danh sách GỐC, không tính đơn vị ảo |
| Phép quy đổi nội bộ | Vẫn giữ — cần mốc tỷ lệ 1 |

Mã **chưa cấu hình bảng giá** thì vẫn hiện đơn vị gốc để dòng dùng được; khâu
kiểm tra trước khi chốt đơn sẽ chặn (`unit_missing`).

### 10.13. Hai ĐVT CÙNG tỷ lệ → lấy nhầm giá của nhau

Bảng giá hoàn toàn có thể khai nhiều ĐVT cùng tỷ lệ:

```
Lon  ×1 = 333.333đ   (ĐVT chính)
mì   ×1 =  33.333đ
```

POS hiện ĐVT `mì` nhưng đơn giá **333.333** — giá của `Lon`. Sai gấp 10 lần mà
vẫn thanh toán được.

**Nguyên nhân:** `getSaleUnitConfig()` khớp bằng `sameUnit || sameRatio` — trả về
dòng ĐẦU TIÊN khớp TÊN **HOẶC** TỶ LỆ. Tra `mì` (tỷ lệ 1) thì `sameRatio` trúng
ngay `Lon` đứng trước.

Khâu kiểm tra trước khi chốt đơn cũng gọi chính hàm này, nên nó "thấy" giá khớp
và cho qua — lỗi tự che chính nó.

**Sửa:** khớp **TÊN ĐVT trước**, không có tên nào khớp mới xét tỷ lệ (dự phòng
cho dữ liệu cũ chỉ lưu tỷ lệ).

> Tên ĐVT là khoá chính, tỷ lệ chỉ là thuộc tính. Đừng bao giờ dùng tỷ lệ để
> nhận dạng ĐVT — nhiều ĐVT trùng tỷ lệ là chuyện bình thường.

### 10.14. Gõ "95" là hàng tự nhảy vào giỏ (ca thật ở cửa hàng)

Thu ngân muốn tìm mã `954004`, gõ tới `95` thì "Túi xe đua mã 3L090-95" tự vào
giỏ, ô tìm kiếm bị dọn → **không gõ thêm được ký tự nào**.

**Hai nguyên nhân cộng lại:**

1. **Tìm kiếm bỏ sót mã hàng.** Token dưới 3 ký tự chỉ được dò trong TÊN, nên
   `95` không khớp mã `170954004`. Còn lại đúng 1 kết quả khớp theo tên.
2. **Tự thêm quá nhạy.** Cứ đúng 1 kết quả là vào giỏ, bất kể khớp bằng gì.

**Sửa:**

| | Luật mới |
|---|---|
| Gõ số 1 cụm (vd `95`) | Dò cả **tên + mã hàng + barcode** (trước chỉ tên) |
| Query nhiều từ (`bim 1`) | Giữ luật cũ — token ngắn chỉ dò tên, tránh lôi nhầm hàng loạt |
| Tự thêm vào giỏ | **CHỈ khi khớp BARCODE** |
| Khớp tên / mã hàng | Chỉ hiện gợi ý, thu ngân tự chọn |

Barcode trùng khít thì nhận ngay. Barcode chỉ *chứa* từ khoá thì phải dài
≥ `AUTO_ADD_BARCODE_MIN_LEN` (mặc định **6**) — để vài ký tự gõ tay không vô
tình khớp trúng một barcode nào đó.

> Máy quét bắn nguyên mã barcode → ra 1 kết quả là đúng món khách đưa, vào giỏ
> luôn. Người gõ tay thì đang dò dần, phải cho họ nhìn danh sách rồi tự chọn.
