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

---

## 1. NGUYÊN TẮC BẤT DI BẤT DỊCH

1. **Giá bán CHỈ lấy từ bảng giá của website.** Tuyệt đối không đọc
   `global_product_price` / `global_product_price_after_tax` của bảng sản phẩm
   global nữa. Hai cột đó vẫn còn trong DB nhưng POS coi như không tồn tại.
2. **Không có cấu hình ⇒ giá = 0 (để trống).** Không suy, không mượn, không
   fallback sang bất kỳ nguồn nào khác. Giá trống là tín hiệu "chưa khai bảng giá".
3. **Mỗi website áp đúng 1 bảng giá.** Ràng buộc bằng `UNIQUE(blog_id)`.
4. **Luôn ưu tiên ĐVT bán chính** (`is_default_unit = 1`) khi tìm kiếm và khi
   thêm vào giỏ.
5. **tgs_pos KHÔNG phụ thuộc plugin `tgs_htsoft_stock_converter`.** Plugin kia chỉ
   là màn hình cấu hình (chạy ở hub, ghi thẳng vào DB). POS tự truy vấn bằng
   `TGS_POS_Price_List` — shop không cài plugin đó vẫn bán bình thường.

---

## 2. MÔ HÌNH DỮ LIỆU

```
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
```

Cả 3 bảng đều là **global** (tiền tố `wp_`, không theo blog) và được đồng bộ
Hub → Shop qua `tgs-hub-api` / `tgs-pos-sync`.

Schema gốc khai ở `tgs_shop_management/database/class-tgs-database.php`;
migration: `2026_08_13_000100_*` (cột `is_default_unit`) và
`2026_08_13_000200_*` (2 bảng giá + cột `price_list_id`).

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
Nút *"Thống nhất ĐVT bán chính"* (màn hình *Quản lý đơn vị tính và giá theo ĐVT*)
quét toàn bộ bảng giá theo quy tắc:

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
