# PLAN — Gắn quà với đúng dòng hàng bán khi lọc thuế dưới 24 tháng

> Đọc trước khi sửa `gift_products`, màn `viettelItemReview`/`itemReview`,
> hoặc bộ lọc payload gửi Viettel.

## 1. Mục tiêu

- Mỗi dòng quà phải biết chính xác dòng hàng bán mà nó đi kèm.
- Quà đi kèm hàng chính dưới 24 tháng tự động bị loại khỏi payload hóa đơn.
- Quà đi kèm hàng bình thường vẫn được gửi thuế như hiện tại.
- Không dùng điều kiện toàn đơn để loại quà-hàng: chỉ quà có parent là hàng
  dưới 24 tháng mới bị loại. Riêng quà-bill không có parent thì dùng quy tắc
  riêng: nếu bill có hàng đặc biệt dưới 24 tháng, quà-bill bị loại khỏi payload.
- Không suy diễn quan hệ từ SKU quà khi đã có quan hệ dòng cha.
- Phân biệt quà gắn theo dòng hàng và quà gắn theo cấp đơn hàng. Quà
  "Thêm quà chờ kế toán duyệt" và quà tặng theo tổng giá trị đơn không có
  parent line, nên chỉ áp dụng điều kiện có hàng đặc biệt ở cấp bill; không
  suy diễn quà-bill là quà của một dòng hàng cụ thể.

Plan này chỉ tách quà khỏi danh sách dòng gửi thuế. Không tự tạo bill Z cho SKU
thường; bill Z vẫn dành cho SKU kết thúc bằng `Z` theo luồng hiện tại.

## 2. Hiện trạng cần sửa

1. Quà promotion shadow bị loại khỏi `products_data`. Backend thêm lại quà từ
   `gift_products` nhưng hiện chỉ giữ `product_id`, `quantity`, `price`, `sku`,
   đơn vị và lot.
2. `sourceCartKey`, `buySku`, `parentProductId` chưa được chuẩn hóa và lưu vào
   `local_ledger_item_meta`.
3. Flow thuế đã đọc `gift_parent_sku`, nhưng nhiều dòng quà không có metadata
   cha nên fallback theo SKU của chính quà.
4. Hai màn review đang dùng logic tương đương `it.is_gift && hasUnder24Main`,
   làm quà của hàng thường bị loại nhầm.
5. Quà chờ kế toán duyệt đang là một của dòng cart nhưng chưa có
   `gift_scope=order`; type tặng theo tổng giá trị cũng đang chuyển thành
   `buy_x_get_y` để POS hiển quà nhưng chưa mang theo ngữ nghĩa "không có parent".

## 3. Hợp đồng dữ liệu mới

Mỗi phần tử `gift_products` cần được chuẩn hóa:

```json
{
  "promoId": "300_lowest_0",
  "productId": 4730,
  "sku": "100861008",
  "quantity": 1,
  "sourceCartKey": "4730_1788659523404",
  "parentCartKey": "4730_1788659523404",
  "parentProductId": 4730,
  "parentSku": "100861008",
  "parentResolution": "source_cart_key",
  "giftScope": "line"
}
```

Với quà cấp đơn hàng, contract không có parent:

```json
{
  "promoId": "300",
  "productId": 4730,
  "sku": "100861008",
  "quantity": 1,
  "giftScope": "order",
  "parentResolution": "order"
}
```

Metadata lưu trên dòng quà:

```json
{
  "is_gift": 1,
  "gift_parent_cart_key": "...",
  "gift_parent_product_id": 4730,
  "gift_parent_sku": "100861008",
  "gift_parent_item_id": 0,
  "gift_parent_resolution": "source_cart_key",
  "gift_scope": "line",
  "promotion_id": "300_lowest_0",
  "promotion_type": "buy_any_lowest_gift"
}
```

Quà cấp đơn hàng lưu `gift_scope=order`, `gift_parent_resolution=order` và
không lưu parent SKU/product ID. Hai nguồn hiện tại là quà chờ kế toán
duyệt và policy type 14 `order_total_gift` (tặng khi đơn đủ giá trị).

Quy tắc xác định cha:

1. Ưu tiên `sourceCartKey`/`parentCartKey`.
2. Nếu không có cart key, dùng `parentProductId` + `parentSku`.
3. Với `buy_x_get_y`, dùng `buySku` chỉ khi SKU đó ánh xạ duy nhất tới một dòng
   bán trong cart.
4. Nếu có nhiều dòng cùng SKU và không xác định được duy nhất, đánh dấu
   `parentResolution = ambiguous`; không tự loại quà theo suy đoán.
5. Đơn cũ thiếu metadata dùng fallback tương thích và phải ghi nhận đó là
   `legacy_fallback`.

## 4. Quy tắc lọc thuế

### 4.1. Xác định hàng chính dưới 24 tháng

Flow thuế vẫn tạo `under24_lookup` từ catalog, nhưng chỉ đưa các dòng không phải
quà vào tập `under24_main_skus`.

### 4.2. Xử lý từng dòng quà

Với từng dòng `is_gift`:

- Cha thuộc `under24_lookup` → loại dòng quà khỏi payload và khóa với
  `lockReason = under24`.
- Cha không thuộc nhóm dưới 24 tháng → giữ quà trong payload với giá 0đ.
- Không xác định được cha:
  - Đơn mới: không tự động loại; hiển thị cảnh báo dữ liệu thiếu.
  - Đơn cũ: dùng fallback legacy hiện có.
- `gift_scope=order`: không tìm parent. Quà vẫn gửi thuế nếu bill chỉ có hàng
  thường; nếu cùng bill có hàng đặc biệt dưới 24 tháng thì tự động loại quà-bill
  khỏi payload thuế. Nếu SKU quà kết thúc bằng `Z` thì luồng tách bill Z vẫn ưu tiên theo quy ước SKU.

Không dùng `has_under24_main` để loại toàn bộ danh sách quà.

### 4.3. Cờ danger

`is_under24_promo_danger` phải là kết quả theo từng dòng:

- Quà có cha dưới 24 tháng: `1`.
- Quà có cha bình thường: `0`.
- Quà cấp đơn hàng: không gắn nguy cơ vào một dòng cha cụ thể, mặc định `0`;
  việc loại khỏi payload được quyết định riêng bởi `gift_scope=order` và
  sự hiện diện của hàng đặc biệt trong cùng bill.
- Quà thủ công đã có cơ chế duyệt/override: giữ nguyên quyết định đã lưu.

## 5. Các bước triển khai

### Bước 1 — Chuẩn hóa quan hệ tại POS

Sửa `tgs_pos/assets/js/pos-promotion.js` để mọi gift object có parent fields:

- type 15 `buy_any_lowest_gift`;
- `buy_x_get_y` quà cố định;
- quà chọn trong nhiều option;
- extra gift;
- quà thủ công, giữ parent hiện có.

Mỗi allocation của type 15 phải giữ đúng `sourceCartKey`, không ghép chỉ theo
SKU khi các dòng hàng trùng SKU.

### Bước 2 — Gửi và lưu metadata

Sửa `pos-order.js`, `class-tgs-pos-ajax-order.php` và
`class-tgs-pos-order-handler.php` để:

- truyền parent fields trong `gift_products`;
- copy chúng khi backend thêm quà vào `products_data`;
- ghi metadata chuẩn vào `local_ledger_item_meta`;
- không gộp hai quà khác parent chỉ vì cùng `product_id`.

### Bước 3 — Sửa flow Viettel

Sửa `tgs-viettel-invoice/includes/class-tgs-viettel-invoice-flow-service.php`:

- chuẩn hóa hàm đọc parent metadata;
- lọc theo parent SKU/product ID;
- giữ quà của hàng thường trong payload;
- chỉ dùng fallback SKU quà cho đơn cũ;
- bổ sung thông tin nguồn quyết định khi cần debug.

### Bước 4 — Đồng bộ hai màn review

Sửa cả `tgs_pos/assets/js/pos-payment.js` và
`tgs_pos/assets/js/pos-viettel-tax.js`:

- bỏ điều kiện loại quà theo `hasUnder24Main` toàn cục;
- dùng cùng một hàm phân loại theo parent SKU/product ID;
- đồng bộ `excluded`, `lockedOff`, `lockReason` và nội dung cảnh báo.

### Bước 5 — Giữ nguyên SKU Z

Không thay đổi nhận diện/tách bill Z, khóa kéo SKU Z về bill chính, hoặc chặn
SKU Z lọt vào payload thuế.

Quà SKU thường bị loại do cha dưới 24 tháng chỉ bị loại khỏi payload hóa đơn;
không tự biến thành bill Z.

## 6. Ma trận kiểm thử

| Case | Hàng bán | Quà | Kết quả |
|---|---|---|---|
| 1 | 1 hàng thường | 1 quà thường | Hàng bán + quà 0đ được gửi |
| 2 | 1 hàng <24m | 1 quà thường | Hàng bán gửi, quà bị loại |
| 3 | 1 hàng thường | quà có SKU <24m | Vẫn gửi vì cha là hàng thường |
| 4 | 1 hàng thường + 1 hàng <24m | mỗi hàng một quà | Chỉ loại quà của hàng <24m |
| 5 | Type 15 nhiều allocation | quà có cùng SKU | Ghép đúng theo `sourceCartKey` |
| 6 | Hai dòng cha cùng SKU | một quà | `ambiguous`, không loại nhầm |
| 7 | Quà thủ công | parent rõ | Giữ parent và override thủ công |
| 8 | Đơn cũ thiếu metadata | quà cũ | Gửi lại được bằng fallback legacy |
| 9 | SKU quà đuôi Z | bất kỳ cha | Vẫn tách bill Z như hiện tại |
| 10 | Hàng thường + quà chờ kế toán duyệt | quà `gift_scope=order` | Quà vẫn được review/gửi thuế |
| 11 | Hàng <24m + quà chờ kế toán duyệt | quà `gift_scope=order` | Quà tự động ẩn khỏi payload thuế |
| 12 | Đơn đủ giá trị type 14, chỉ hàng thường | quà `gift_scope=order` | Vẫn gửi quà bình thường; không cần parent line |

## 7. Tiêu chí hoàn thành

- Không còn dùng `hasUnder24Main` để loại toàn bộ quà.
- Mọi gift line mới có parent metadata trước khi ghi ledger.
- Quà của hàng <24m tự động không nằm trong payload Viettel.
- Quà của hàng thường vẫn nằm trong payload với giá 0đ.
- Quà cấp đơn hàng chỉ bị loại khi cùng bill có hàng đặc biệt dưới 24 tháng.
- Hai màn review và luồng gửi lại cho cùng một kết quả.
- Type 15, `buy_x_get_y`, extra gift và quà thủ công đều có test.
- Đơn cũ thiếu metadata vẫn gửi lại được.
- Không ảnh hưởng cơ chế SKU `Z`.

## 7. Trạng thái triển khai

Đã triển khai contract `gift_scope` cho POS, backend ghi ledger và flow review thuế:

- `line`: dùng parent SKU/cart key để xác định quà của hàng nào.
- `order`: áp dụng cho quà chờ kế toán duyệt và type 14; chỉ loại quà khi cùng
  bill có hàng đặc biệt dưới 24 tháng.
- Dòng cũ thiếu metadata vẫn đi theo fallback SKU quà.

## 8. Ngoài phạm vi
- Không thay đổi cách tính giá, tồn kho, số lượng quà hoặc phân bổ lot.
- Không tự tạo SKU mới/bỏ hậu tố `Z`.
- Không thay đổi quy định thuế hay nội dung invoice ngoài việc chọn đúng dòng.

## 9. Cập nhật: quà-bill khi bill có hàng đặc biệt

Quà có quan hệ `gift_scope=order` (ví dụ quà thủ công chờ kế toán duyệt hoặc quà
theo giá trị đơn) không có dòng hàng cha cụ thể. Vì vậy chỉ tự động loại quà này
khỏi payload gửi thuế khi đồng thời thỏa cả hai điều kiện:

1. Dòng quà là quà-bill (`gift_scope=order` hoặc `gift_parent_resolution=order`).
2. Cùng bill có ít nhất một dòng hàng bán thuộc nhóm đặc biệt dưới 24 tháng.

Nếu bill chỉ có hàng thường, quà-bill vẫn được gửi thuế như quà 0 đồng thông thường.
Quà-hàng vẫn xác định theo parent line và chỉ loại khi parent là hàng đặc biệt.
