# TGS POS - INDEPENDENT MODE

> Plugin tgs_pos giờ hoạt động độc lập, không cần tgs_shop_management  
> Phiên bản: 2.0 | 2026-07-01

---

## THAY ĐỔI LỚN

**Trước đây:**
- Plugin `tgs_pos` phụ thuộc hoàn toàn vào `tgs_shop_management`
- Gọi `TGS_Global_Product_Source` để lấy data sản phẩm
- Cần cài đặt cả 2 plugin: `tgs_shop_management` + `tgs_pos`

**Bây giờ:**
- Plugin `tgs_pos` hoạt động độc lập
- Đọc trực tiếp từ bảng global đã sync về: `wp_global_product_name`, `wp_global_product_lots`
- Chỉ cần 2 plugin: `tgs-pos-sync` (sync data) + `tgs_pos` (POS app)
- **KHÔNG CẦN** `tgs_shop_management` nữa

---

## CÁC FILE ĐÃ THAY ĐỔI

### 1. class-tgs-pos-global-products.php

**ĐÃ XÓA:**
- ❌ `ensure_source()` - load `TGS_Global_Product_Source`
- ❌ `TGS_Shop_Constants::init()`
- ❌ Gọi `TGS_Global_Product_Source::query_products()`
- ❌ Gọi `TGS_Global_Product_Source::get_product()`
- ❌ Gọi `TGS_Global_Product_Source::get_stock_for_skus()`

**ĐÃ THÊM:**
- ✅ `calculate_stock()` - tính stock từ `wp_local_ledger_item`
- ✅ `get_stock_for_skus()` - query stock cho nhiều SKU
- ✅ `search_products()` - query trực tiếp từ `wp_global_product_name`
- ✅ `get_product()` - query 1 sản phẩm (by id hoặc sku)
- ✅ `query_products()` - query danh sách sản phẩm với filter
- ✅ Tất cả method đều query trực tiếp DB, không gọi API

---

## DỮ LIỆU NGUỒN

### Bảng Global (đã sync về từ Hub)

```sql
-- Sản phẩm
wp_global_product_name
  - global_product_name_id
  - global_product_sku
  - global_product_name
  - global_product_price
  - global_product_is_tracking
  - deleted_at

-- Lots (cho sản phẩm tracking)
wp_global_product_lots
  - global_product_lot_id
  - global_product_lot_barcode
  - local_product_sku
  - lot_code
  - exp_date, mfg_date
  - to_blog_id
  - deleted_at

-- Sữa <24 tháng
wp_global_milk_under24m
  - global_product_sku
  - deleted_at
```

### Bảng Local (stock calculation)

```sql
-- Tính stock từ ledger
{blog_prefix}_local_ledger_item
  - local_product_sku
  - local_ledger_item_qty (hoặc quantity)
  - local_ledger_item_type (1=nhập, 2=xuất)

{blog_prefix}_local_ledger
  - local_ledger_approver_status (1=approved)
```

---

## LUỒNG HOẠT ĐỘNG

### 1. Sync Data (Plugin tgs-pos-sync)

```
Hub (multisite) --[Pull]--> Local Shop
  - wp_global_product_name
  - wp_global_product_lots
  - wp_global_product_cat
  - wp_global_selling_policy
```

### 2. POS App (Plugin tgs_pos)

```php
// Search products
$products = TGS_POS_Global_Products::search_products('sua', 20, [
    'blog_id' => get_current_blog_id(),
    'parent_only' => true,
]);

// Get stock
$stock = TGS_POS_Global_Products::get_current_stock('SKU001', 'sku');

// Scan lot barcode
$lot = TGS_POS_Global_Products::find_lot_by_barcode('LOT12345');
$product = TGS_POS_Global_Products::product_from_lot($lot);
```

---

## TESTING

### 1. Check bảng đã sync chưa

```sql
SELECT COUNT(*) FROM wp_global_product_name WHERE deleted_at IS NULL;
-- Kết quả > 0 = OK
```

### 2. Test search products

- Vào trang POS: `http://localhost/pos`
- Tìm sản phẩm: gõ "sua" vào ô search
- Kết quả: Hiện danh sách sản phẩm

### 3. Test scan lot

- Quét mã lot barcode
- Kết quả: Sản phẩm + lot info hiện ra

---

## LƯU Ý

### Điều kiện hoạt động

✅ Plugin `tgs-pos-sync` đã active  
✅ Đã kết nối Hub (QR Code)  
✅ Đã tạo bảng schema  
✅ Đã pull data từ Hub (ít nhất 1 lần)

### Khi nào cần pull lại

- Có sản phẩm mới trên Hub
- Giá thay đổi
- Sản phẩm bị xóa/vô hiệu hóa
- Auto pull: Mỗi 10 phút (cron)

---

## TROUBLESHOOTING

**Lỗi: "Nguồn sản phẩm global chưa sẵn sàng"**

```sql
-- Check bảng có tồn tại không
SHOW TABLES LIKE 'wp_global_product_name';

-- Nếu chưa có, vào admin -> Cấu trúc Schema -> Tạo bảng
```

**Lỗi: "Không tìm thấy sản phẩm"**

```sql
-- Check data đã pull chưa
SELECT COUNT(*) FROM wp_global_product_name WHERE deleted_at IS NULL;

-- Nếu = 0, vào admin -> Pull Full Sync
```

**POS không load được**

- Check plugin `tgs_pos` đã active chưa
- Check trang POS: Dashboard -> Pages -> tìm "POS"
- URL đúng: `http://localhost/pos` (không có wordpress-6.9.4)

---

**End of Migration Doc**
