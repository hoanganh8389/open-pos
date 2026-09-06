# Bàn giao: Mua đủ sản phẩm, tặng sản phẩm giá thấp nhất

## Bối cảnh

Người dùng cần bổ sung một loại chính sách khuyến mãi mới trong hai plugin:

- `tgs_selling_policy`: cấu hình, validation và engine tính chính sách.
- `tgs_pos`: nhận kết quả, hiển thị trong modal `showCompactPromotionModal`, tách hàng trong giỏ và lưu đơn.

Quy tắc nghiệp vụ:

- Danh sách chính sách có khoảng 1.000 SKU đủ điều kiện.
- Mua đủ `4` sản phẩm bất kỳ trong danh sách thì được tặng `1` sản phẩm.
- Mua `8` sản phẩm thì được tặng `2` sản phẩm.
- Quà có thể cùng mã hoặc khác mã.
- Các quà được chọn là những sản phẩm có giá bán thấp nhất trong chính các sản phẩm đủ điều kiện đang có trong giỏ.
- Quà phải trở thành dòng 0 đồng để xử lý đúng khi gửi thuế.
- Không được cộng thêm số lượng hàng vào giỏ. Ví dụ mua 4 thì vẫn tổng cộng 4 sản phẩm, trong đó 1 sản phẩm được tách thành dòng quà.
- Khi bỏ chọn hoặc giỏ thay đổi, dòng nguồn phải được khôi phục và tính lại.

## Trạng thái POS đã sửa

Các file sau trong `tgs_pos` đã được bổ sung consumer cho type mới:

- `assets/js/pos-promotion.js`
- `assets/js/pos-cart.js`
- `templates/front/pos-layout-tailwind.php`

Các thay đổi hiện có:

- Nhận `promo.type === "buy_any_lowest_gift"` trong `buildPromotionSelectionRows()`.
- Hiển thị một dòng khuyến mãi dạng quà trong modal, với nội dung mua đủ N sản phẩm và tặng sản phẩm giá thấp nhất.
- Lưu `lowestGiftAllocations` trong dòng lựa chọn.
- Khi tick dòng khuyến mãi, gắn `selection_confirmed` vào `calculated_result`.
- `getGiftProducts()` tạo các quà có metadata:
  - `lowestGift: true`
  - `sourceCartKey`
  - `sourceSaleQty`
  - `parentPromoId`
- `syncPromotionGiftCartItems()` tách số lượng từ dòng nguồn, tạo dòng quà 0 đồng, đặt `gift_type = 1`, `promotionGiftShadow = true` và liên kết về dòng nguồn.
- Khi tính lại điều kiện, `getPromotionEligibleCartItems()` cộng lại số lượng đã tách qua `lowestGiftAppliedBaseQty`, tránh hiện tượng 4 sản phẩm bị nhìn thành 3.
- Dòng mới được hiển thị màu quà trong bảng modal.
- Đã chạy `node --check` cho các file JavaScript POS.

## Phần còn thiếu trong `tgs_selling_policy`

Do sandbox hiện tại chỉ cho ghi `tgs_pos`, phần producer chưa thể chỉnh sửa. Khi mở task mới với workspace có quyền ghi plugin policy, cần làm các việc sau.

### 1. Thêm loại chính sách type 15

Thêm option vào các giao diện cấu hình chính sách hiện đang dùng:

- `admin-views/partials/policy-edit-modal.php`
- `admin-views/list.php`
- `admin-views/group-detail.php`
- Nếu màn cũ còn dùng: `admin-views/add.php`

Nhãn đề xuất:

```text
Mua đủ sản phẩm, tặng sản phẩm giá thấp nhất
```

Thêm `15` vào các danh sách active policy type tương ứng.

### 2. Rule JSON đề xuất

Lưu trong `selling_rules`:

```json
[
  {
    "type": "buy_any_lowest_gift",
    "required_quantity": 4,
    "gift_quantity": 1,
    "selection_mode": "lowest_price",
    "eligible_skus": [
      {
        "sku": "SKU001",
        "unit_name": "Hộp",
        "unit_ratio": 1
      }
    ]
  }
]
```

Danh sách SKU phải có giao diện thêm dòng và import Excel để phù hợp danh sách lớn. Không dùng `product_skus` header làm danh sách chính của loại này, vì rule cần lưu rõ danh sách hàng đủ điều kiện.

### 3. Validation và đồng bộ SKU

Trong `includes/class-selling-policy-ajax.php`:

- Cho phép type `15`.
- Kiểm tra `required_quantity >= 1`.
- Kiểm tra `gift_quantity >= 1`.
- Kiểm tra `eligible_skus` không rỗng.
- Chuẩn hóa SKU, loại SKU trùng.
- Kiểm tra từng SKU tồn tại trong catalog hiện tại.
- Bổ sung `eligible_skus` vào phần `sync_policy_items()` để policy vẫn có liên kết hàng và phục vụ báo cáo.
- Nếu plugin có normalize price/unit, phải giữ `unit_name`, `unit_ratio` theo chuẩn hiện tại.

### 4. Engine

Trong `includes/class-selling-policy-engine.php`:

- Thêm case `15` trong `evaluate_policy()`.
- Thêm summary cho type 15.
- Tạo hàm, ví dụ `evaluate_buy_any_lowest_gift($rules, $cart_items, $sku_map)`.

Thuật toán:

1. Đọc `eligible_skus`.
2. Duyệt các dòng hàng bán trong giỏ, bỏ qua dòng quà và dòng chiết khấu không được tính điều kiện.
3. Chuẩn hóa SKU, số lượng theo ĐVT chuẩn và giá bán theo chuẩn POS.
4. Chỉ giữ các dòng có SKU trong `eligible_skus`.
5. Tính `times = floor(total_eligible_quantity / required_quantity)`.
6. Nếu `times <= 0` thì không trả promotion.
7. Số lượng quà cần phân bổ là `times * gift_quantity`.
8. Sắp xếp các dòng đủ điều kiện theo giá bán đơn vị tăng dần; nếu bằng giá thì sắp theo SKU để kết quả ổn định.
9. Phân bổ quà từ các dòng rẻ nhất, không vượt số lượng đang mua ở từng dòng.
10. Trả về allocation có đủ thông tin để POS tách dòng:

```php
[
    'type' => 'buy_any_lowest_gift',
    'calculated_result' => [
        'required_quantity' => 4,
        'gift_quantity' => 1,
        'times' => 1,
        'selection_mode' => 'lowest_price',
        'lowest_gift_allocations' => [
            [
                'source_cart_key' => '...',
                'source_sale_quantity' => 1,
                'product_id' => 123,
                'sku' => 'SKU001',
                'product_name' => '...',
                'retail_price' => 50000,
                'unit_name' => 'Hộp',
                'unit_ratio' => 1,
                'gift_quantity' => 1
            ]
        ]
    ]
]
```

`source_cart_key` phải lấy từ cart item gửi từ POS. Không dùng product ID làm khóa nguồn vì cùng một sản phẩm có thể có nhiều dòng/ĐVT.

### 5. POS backend normalize

Kiểm tra `tgs_pos/functions/ajax/class-tgs-pos-ajax-order.php`:

- Hàm normalize promotion theo shop không được làm mất `lowest_gift_allocations`.
- `gift_products` phải giữ `promoId`, `parentPromoId`, SKU, số lượng và metadata nguồn nếu dùng cho báo cáo.
- Không để logic thêm quà làm tăng lại dòng bán nguồn.
- Kiểm tra luồng `TGS_POS_Order_Handler` và `local_ledger_item_gift_type = 1`.

### 6. Báo cáo và thống kê

Không cần tạo bảng mới nếu các bảng ledger hiện tại đã lưu:

- `applied_promotions` với `calculated_result`.
- dòng quà trong `local_ledger_item`.
- policy ID/type trong metadata đơn.

Đảm bảo báo cáo có thể thống kê:

- Số đơn áp dụng type 15.
- Tổng số lượt quà.
- SKU được tặng nhiều nhất.
- Giá trị hàng đã chuyển thành quà.
- Chính sách và chi nhánh áp dụng.

## Lưu ý quan trọng

- Không dùng cụm “mua 3 tặng 1” trong code mặc định. Yêu cầu chốt là mua đủ 4 tặng 1, mua 8 tặng 2.
- Quà có thể trùng SKU; engine phải cộng allocation thành một allocation nếu cùng `source_cart_key` để POS tạo đúng một dòng quà với số lượng 2.
- Khi giá hoặc ĐVT trong cart thay đổi, phải chạy lại check promotion và tính lại quà.
- Cần kiểm thử tối thiểu: 3 sản phẩm không đủ; 4 sản phẩm tặng 1; 8 sản phẩm tặng 2; 4 SKU khác nhau; cùng SKU số lượng 8; nhiều ĐVT; bỏ chọn; xóa hàng nguồn; checkout và xem lại ledger.
