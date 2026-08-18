# Phương án khuyến mại thủ công tạm thời tại POS

## 1. Bối cảnh

Trong giai đoạn chạy thử, dữ liệu chính sách có thể chưa đầy đủ hoặc thay đổi từ phần mềm bên ngoài mà POS chưa kịp nhận được. Nhân viên cần một phương án dự phòng ngay tại modal `showCompactPromotionModal` để:

- Bấm nút “Thêm quà thủ công” để mở modal riêng và tìm sản phẩm làm quà khi hệ thống không trả về đúng chính sách.
- Chọn sản phẩm quà, sau đó chọn chính xác dòng hàng bán được nhận quà.
- Số lượng và ĐVT của quà được chỉnh trực tiếp tại dòng quà trong giỏ.
- Nhập chiết khấu cho từng dòng hàng trong giỏ theo phần trăm hoặc số tiền.
- Lưu được quà tặng, chiết khấu và người thao tác theo từng phiếu để đối soát, thống kê.
- Có thể tắt hoàn toàn từ trang `admin.php?page=tgs-shop-management&view=admin-settings`.
- Có thể tháo bỏ sau giai đoạn tạm thời mà không làm ảnh hưởng luồng chính sách tự động đang chạy.

## 2. Quyết định lưu dữ liệu

### Không tạo bảng nghiệp vụ mới

Luồng lưu đơn hiện tại đã có đủ các cột cần thiết trong bảng chi tiết phiếu `{$wpdb->prefix}local_ledger_item`:

- `local_ledger_item_gift_type`: đánh dấu dòng quà tặng.
- `local_ledger_item_discount_amount`: số tiền chiết khấu của cả dòng, trước thuế.
- `local_ledger_item_meta`: lưu thông tin bổ sung dưới dạng JSON.
- `user_id`: người tạo dòng hàng.
- `local_ledger_id`: liên kết dòng hàng với phiếu xuất và từ đó truy được phiếu bán.

Vì đây là chức năng tạm thời, tạo thêm bảng sẽ làm tăng chi phí cài đặt, migration, đồng bộ multisite và dọn dữ liệu sau này. Dữ liệu tiền và tồn kho vẫn phải nằm trong bảng chuẩn của POS để báo cáo, trả hàng và hóa đơn không bị lệch.

### Dữ liệu dòng chiết khấu thủ công

- Giữ nguyên `price` là đơn giá gốc trước chiết khấu.
- Quy đổi giá trị nhân viên nhập bằng `TGS_POS_Money::discount_to_amount()`.
- Luôn lưu kết quả cuối cùng vào `local_ledger_item_discount_amount` dưới dạng **tiền chiết khấu cả dòng, trước thuế**.
- Lưu dấu vết trong `local_ledger_item_meta.manual_promotion`.

Ví dụ:

```json
{
  "manual_promotion": {
    "version": 1,
    "source": "pos_manual_fallback",
    "kind": "discount",
    "input_type": "percent",
    "input_value": 10,
    "discount_amount": 45000,
    "reason": "Chính sách ngoài chưa đồng bộ",
    "operator_id": 12,
    "created_at": "2026-08-18 10:30:00"
  }
}
```

`input_type` chỉ nhận:

- `percent`: phần trăm trên tổng tiền dòng trước thuế.
- `vnd`: số tiền giảm cho một đơn vị hàng.
- Giao diện ban đầu chỉ cần hiển thị `%` và `Tiền/ĐVT`. Không dùng `vnd_line` để tránh nhân viên nhầm tiền một đơn vị với tiền cả dòng.

### Dữ liệu dòng quà tặng thủ công

- Quà được thêm như một dòng hàng thật để vẫn trừ tồn kho, theo dõi lô/HSD và trả hàng đúng luồng.
- `local_ledger_item_gift_type = 1`.
- Chiết khấu 100%: `local_ledger_item_discount_amount = price * quantity` trước thuế.
- `local_ledger_item_meta.manual_promotion.kind = "gift"`.
- Meta phải lưu thêm SKU, số lượng, ĐVT, lý do, người thao tác và thông tin dòng hàng bán tương ứng (`parent_cart_key`, `parent_product_id`, `parent_sku`, `parent_name`).

Không tạo mã chính sách giả và không ghi ID giả vào `local_ledger_applied_policies`. Đây là ưu đãi thủ công, không phải một chính sách đã được duyệt trong `tgs_selling_policy`.

## 3. Truy vết và thống kê

Một phiếu được xác định có ưu đãi thủ công khi có ít nhất một dòng mà:

```text
JSON_EXTRACT(local_ledger_item_meta, '$.manual_promotion.source') = 'pos_manual_fallback'
```

Các chỉ tiêu có thể thống kê mà không cần bảng mới:

- Số phiếu có chiết khấu thủ công.
- Tổng tiền chiết khấu thủ công.
- Số phiếu và số lượng quà tặng thủ công.
- Danh sách SKU được tặng thủ công.
- Thống kê theo chi nhánh, nhân viên, ngày bán và mã phiếu.
- Chi tiết giá trị nhập ban đầu, số tiền đã quy đổi và lý do thao tác.

Nếu chức năng tồn tại lâu dài hoặc dữ liệu tăng đến mức truy vấn JSON gây chậm báo cáo, khi đó mới tạo bảng audit riêng. Không cần làm việc này trong phiên bản tạm thời.

## 4. Giao diện POS

Trong modal `showCompactPromotionModal` chỉ thêm duy nhất nút “Thêm quà thủ công” trên cùng hàng với các chip thống kê và căn về bên phải. Nút này mở modal con chuyên chọn quà và hàng bán tương ứng. Không hiển thị sẵn form lý do hoặc bảng nhập chiết khấu.

### Chiết khấu theo dòng hàng

Không tạo form chiết khấu riêng. Nhân viên thao tác trực tiếp trên bảng cart dạng Excel:

- Nhấn đúp cột `CK(%)` để nhập phần trăm chiết khấu từ `0-100`; phím mũi tên tăng/giảm theo bước `1%`.
- Nhấn đúp cột `CK(VNĐ)` để nhập tổng tiền chiết khấu của dòng.
- Nhấn `Enter` hoặc rời ô để áp dụng; nhập `0` để xóa chiết khấu thủ công.
- Thành tiền và tổng thanh toán phải cập nhật ngay.
- Không cho nhập trên dòng quà hoặc cộng chồng lên dòng đã có chiết khấu tự động/HTSoft.
- Tiền nhập ở cột `CK(VNĐ)` được quy đổi về tiền trên một ĐVT trước khi gửi server, nhưng số hiển thị trong bảng vẫn là tổng chiết khấu của dòng.

### Quà tặng thủ công

Thêm một nút “Thêm quà thủ công” trong modal chính. Không hiển thị sẵn ô tìm kiếm quà. Khi bấm nút, modal quà thực hiện hai bước:

1. Tìm và chọn sản phẩm quà theo SKU, barcode hoặc tên.
2. Chọn một dòng hàng bán đang có trong giỏ để xác định quà thuộc về hàng nào.
3. Thêm dòng quà vào giỏ với số lượng mặc định `1` và ĐVT bán mặc định.
4. Nhân viên chỉnh số lượng và ĐVT trực tiếp tại dòng quà trong giỏ bằng các điều khiển có sẵn.
5. Chọn lô/HSD tại dòng giỏ nếu sản phẩm có theo dõi lô.
6. Kiểm tra tồn thực tế tại chi nhánh sau mỗi lần đổi số lượng/ĐVT và trước khi thanh toán.
7. Hiển thị nhãn “QUÀ THỦ CÔNG” và hàng bán tương ứng tại dòng quà.

Nếu hàng bán tương ứng bị xóa khỏi giỏ trước khi thanh toán, server từ chối lưu đơn và yêu cầu nhân viên chọn lại quà. Cùng một SKU quà có thể được thêm cho nhiều dòng hàng bán khác nhau, nhưng không được thêm trùng cho cùng một dòng bán.

Không cho sửa trực tiếp giá gốc, thuế suất hoặc tỷ lệ quy đổi ĐVT.

### Lý do thao tác

Không hiển thị input lý do trên POS. Metadata vẫn giữ trường `reason` rỗng để tương thích dữ liệu và có thể mở rộng sau này.

## 5. Công tắc bật/tắt trong admin

Sử dụng option hiện có `tgs_admin_feature_settings` với khóa mới:

```text
pos_manual_promotion_fallback
```

Quy tắc:

- Mặc định là `false` trên mọi site.
- Chỉ người có quyền `manage_options` được bật/tắt.
- Cấu hình lưu theo từng site để tránh tự bật đồng loạt toàn hệ thống.
- Khi tắt, POS không enqueue JS/CSS, không hiển thị giao diện và server từ chối payload có `manual_promotion`.
- Tắt chức năng không xóa dữ liệu lịch sử đã lưu trên các phiếu cũ.

Trang cài đặt thêm một card riêng:

```text
Khuyến mại thủ công tạm thời
[Bật/Tắt] Cho phép nhân viên tự thêm quà và chiết khấu theo dòng tại POS
```

### 5.1. Ghi đè toàn mạng (multisite)

Ngoài công tắc per-site ở trên, card cấu hình có thêm khối **"Áp dụng toàn site (ghi đè)"**, chỉ hiển thị khi `is_multisite()`. Mục đích: cho phép admin ép cùng một trạng thái BẬT/TẮT cho toàn bộ site trong multisite mà không cần bật/tắt tay từng site, và có thể tắt ghi đè để quay lại đúng cấu hình riêng của từng site mà không mất dữ liệu.

Lưu ở option riêng cấp mạng, tách biệt hoàn toàn với `tgs_admin_feature_settings` (option per-site):

```text
Site option: tgs_pos_manual_promotion_network_override
Giá trị: ['enabled' => bool, 'value' => bool]
```

Quy tắc:

- `enabled = false` (mặc định): bỏ qua override, `is_enabled()` đọc lại đúng `tgs_admin_feature_settings[pos_manual_promotion_fallback]` của từng site như trước đây.
- `enabled = true`: `is_enabled()` trả về thẳng `value`, bất kể site đó đang bật hay tắt trong cấu hình riêng.
- Vì thao tác bật/tắt override **không hề ghi đè** lên option per-site của từng site, nên tắt override đi thì mỗi site tự động dùng lại đúng công tắc riêng nó đã cấu hình trước đó — khác với kiểu "bulk action" quét và ghi giá trị vào từng site (như card HSD sữa nước ở `tgs_shop_management`), vốn ghi đè vĩnh viễn lên option per-site.
- Chỉ Super Admin hoặc user có quyền `manage_network_options` mới được lưu override (`check_ajax_referer` + kiểm tra quyền trong `ajax_save_network_override`).
- Đổi override sẽ hỏi xác nhận (`confirm()`) trước khi bật, vì ảnh hưởng toàn bộ website trong mạng.
- Giao diện hiển thị banner cảnh báo tại card per-site khi override đang bật, để tránh nhầm lẫn khi công tắc riêng tạm thời không có tác dụng.

Cài đặt trong `class-manual-promotion-fallback.php`:

- `get_network_override()`: đọc `get_site_option(NETWORK_OPTION_KEY)`, trả về mặc định `['enabled' => false, 'value' => true]` khi không phải multisite hoặc chưa cấu hình.
- `is_enabled()`: ưu tiên đọc override trước, sau đó mới rơi về option per-site.
- AJAX `wp_ajax_tgs_pos_manual_promotion_network_get` / `wp_ajax_tgs_pos_manual_promotion_network_save`: dùng chung nonce `tgs_admin_settings_nonce` với trang cài đặt của `tgs_shop_management`.

## 6. Tách module để có thể tháo bỏ

Tạo toàn bộ chức năng trong thư mục riêng:

```text
tgs_pos/features/manual-promotion-fallback/
├── bootstrap.php
├── class-manual-promotion-fallback.php
├── class-manual-promotion-validator.php
├── views/
│   ├── admin-setting.php
│   └── promotion-modal-extension.php
└── assets/
    ├── manual-promotion-fallback.js
    └── manual-promotion-fallback.css
```

Chức năng trong từng file:

- `bootstrap.php`: kiểm tra option, đăng ký hook và enqueue tài nguyên.
- `class-manual-promotion-fallback.php`: đọc setting, chuẩn hóa payload và gắn metadata.
- `class-manual-promotion-validator.php`: kiểm tra quyền, SKU, tồn, ĐVT, lô, số lượng, mức chiết khấu và tính lại tiền ở server.
- `admin-setting.php`: card bật/tắt trên trang cài đặt.
- `promotion-modal-extension.php`: phần HTML mở rộng modal hiện tại.
- JS/CSS: chỉ quản lý trạng thái giao diện của chức năng tạm thời, không chèn logic vào `pos-ui.js` hoặc `pos-promotion.js`.

Các file lõi chỉ thêm các điểm móc trung tính:

1. Một dòng nạp `features/manual-promotion-fallback/bootstrap.php` trong bootstrap của POS.
2. Một action để module chèn giao diện vào modal khuyến mại.
3. Một action trên trang admin settings để module chèn card cài đặt.
4. Một filter trước khi lưu đơn để module kiểm tra và chuẩn hóa dữ liệu thủ công.

Khi không còn dùng, xóa thư mục module và dòng `require`. Các action/filter còn lại không có callback nên không làm thay đổi luồng hiện tại; có thể xóa tiếp trong một commit dọn dẹp riêng.

## 7. Kiểm tra bắt buộc ở server

Không tin các số tiền do trình duyệt gửi lên. Trước khi ghi đơn, server phải:

- Kiểm tra công tắc tính năng đang bật.
- Kiểm tra người dùng đang đăng nhập và có quyền bán hàng.
- Nạp lại sản phẩm từ danh mục global theo `global_product_name_id`/SKU.
- Nạp lại giá, thuế, ĐVT và tỷ lệ quy đổi chuẩn.
- Kiểm tra số lượng quà với tồn kho và lô được chọn.
- Kiểm tra dòng hàng bán được liên kết vẫn tồn tại trong giỏ, không phải dòng quà và khớp mã sản phẩm/SKU đã chọn.
- Tính lại chiết khấu bằng `TGS_POS_Money`.
- Chặn chiết khấu âm, vượt 100% hoặc vượt tổng tiền dòng.
- Chặn sửa giá gốc và thuế suất từ payload thủ công.
- Ghi `operator_id` bằng `get_current_user_id()`, không lấy user ID từ client.
- Ghi thời gian bằng `current_time('mysql')`.
- Rollback toàn bộ đơn nếu bất kỳ dòng thủ công nào không hợp lệ.

## 8. Ảnh hưởng đến các luồng hiện tại

- **Tồn kho:** quà tặng vẫn là dòng xuất kho thật nên phải trừ tồn như hàng bán.
- **Hóa đơn điện tử:** tiếp tục dùng cờ quà và quy tắc mã Z hiện tại; không tự giả định mọi quà thủ công đều là mã Z.
- **Trả hàng:** đọc đúng `gift_type` và số tiền chiết khấu đã lưu; meta giúp nhận biết nguồn thủ công.
- **Báo cáo doanh thu:** dùng `local_ledger_item_discount_amount`, không đọc `input_value` để tính tiền.
- **Chính sách tự động:** không sửa hoặc tạo dữ liệu trong plugin `tgs_selling_policy`.
- **Phiếu cũ:** không bị ảnh hưởng vì không có khóa `manual_promotion` trong meta.

## 9. Thứ tự triển khai

1. Thêm feature flag mặc định tắt và card cấu hình admin.
2. Tạo module độc lập, chỉ enqueue khi feature flag bật.
3. Thêm UI chiết khấu thủ công theo dòng hàng.
4. Thêm modal hai bước để chọn quà và dòng hàng bán tương ứng, bao gồm kiểm tra tồn và lô/HSD.
5. Thêm validator server và chuẩn hóa tiền bằng `TGS_POS_Money`.
6. Gắn metadata truy vết vào từng dòng.
7. Bổ sung hiển thị nhãn thủ công trong lịch sử đơn/chi tiết phiếu.
8. Kiểm thử báo cáo truy ra đúng phiếu, nhân viên, quà và tiền chiết khấu.

## 10. Tiêu chí nghiệm thu

- Khi setting tắt, POS hoạt động như hiện tại và không tải tài nguyên của module.
- Khi setting bật, nhân viên bấm nút mở modal, chọn được sản phẩm quà và dòng hàng bán tương ứng, sau đó sửa SL/ĐVT tại dòng quà trong giỏ; đồng thời nhập được chiết khấu theo `%` hoặc `Tiền/ĐVT`.
- Không thể tặng vượt tồn hoặc chiết khấu vượt giá trị dòng.
- Giá trị được tính lại ở server, không phụ thuộc số tiền client gửi.
- Phiếu lưu đúng hàng tặng, số lượng, ĐVT, lô/HSD và chiết khấu.
- Có thể truy ra phiếu nào dùng thao tác thủ công, ai thao tác, thời điểm, lý do, giá trị cụ thể và quà thuộc dòng hàng bán nào.
- Luồng chính sách tự động vẫn hoạt động độc lập.
- Xóa module không làm mất dữ liệu lịch sử và không làm hỏng luồng tạo đơn hiện tại.

## 11. Kết luận

Giải pháp tạm thời nên **tận dụng bảng chi tiết phiếu hiện có, không tạo bảng mới**. Phần phân biệt và truy vết được lưu trong `local_ledger_item_meta`, còn số tiền và cờ hàng tặng vẫn nằm ở các cột chuẩn để toàn bộ luồng tồn kho, thuế, trả hàng và báo cáo tiếp tục đọc đúng dữ liệu.
