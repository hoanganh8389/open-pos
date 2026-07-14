# Plan Refactor POS Excel Layout

## Mục tiêu

Refactor giao diện POS từ bố cục `3 cột` sang `3 hàng`, ưu tiên:

- Mật độ hiển thị cao cho màn hình HD.
- Font nhỏ gọn `10px - 12px`.
- Bảng sản phẩm/cart dạng `excel`.
- Giảm scroll dọc ở khu vực giỏ hàng.
- Giữ lại logic bán hàng hiện có của Alpine/JS để tránh gãy flow.

## Thư viện / kỹ thuật CSS

- `Tailwind CSS` hiện có trong plugin: dùng cho layout, spacing, màu, responsive.
- `pos-tailwind.css`: bổ sung theme compact, biến CSS và style bảng excel.
- `Vanilla JavaScript`:
  - resize cột bằng kéo chuột,
  - double click auto-fit cột,
  - keyboard navigation cho popup tìm sản phẩm.

Không thêm framework mới để tránh tăng tải và giảm rủi ro phá logic hiện tại.

## Wireframe dự kiến

```text
+------------------------------------------------------------------------------------------------------+
| LOGO + TÊN SHOP | Search SP nổi bật............................ | Menu gọn | Phiếu | Ngày | Ca | TT |
|                 |                                              |          | GH    |      |    |    |
+------------------------------------------------------------------------------------------------------+
| Tab HĐ: [HĐ 1] [HĐ 2] [+]                                                                       Tools |
+------------------------------------------------------------------------------------------------------+
| BẢNG EXCEL SẢN PHẨM / GIFT                                                                             |
| STT | Mã hàng | Tên hàng | ĐVT | Tồn | SL | Đơn giá | Thuế % | CK % | CK VNĐ | Thành tiền | Ghi chú |
|-----+---------+----------+-----+-----+----+---------+---------+------+--------+------------+---------|
|  1  | ...     | ...      | ... | ... | .. | ...     | ...     | ...  | ...    | ...        | ...     |
|                                                                                                        |
| Tổng hợp cuối bảng: Mã hàng | SL | Thành tiền                                                         |
+------------------------------------------------------------------------------------------------------+
| KHÁCH HÀNG                                                                 | GHI CHÚ + TỔNG TIỀN         |
| Mã KH | Tên KH | SĐT | Địa chỉ | MST | Người đại diện | KHCS | NV đăng nhập | Tiền hàng              |
| [Lịch sử khách mua] [Hàng bán trả lại]                                      | Chiết khấu                |
|                                                                              | Thành tiền nổi bật        |
|                                                                              | [ Thanh toán ]            |
+------------------------------------------------------------------------------------------------------+
```

## Phạm vi triển khai đợt này

### 1. Layout shell mới

- Đổi `sidebar + main + cart` thành `header row + excel row + customer/totals row`.
- Sidebar cũ sẽ thu gọn thành menu ngang ở hàng 1.
- Search input thành điểm nhấn chính của hàng đầu.

### 2. Bảng sản phẩm kiểu excel

- Bỏ grid sản phẩm mặc định trong flow tìm kiếm.
- Khi tìm kiếm, mở popup bảng sản phẩm.
- Bảng giỏ hàng chính hiển thị mỗi dòng hàng theo hàng ngang.
- Hỗ trợ:
  - kéo resize cột,
  - double click auto-fit,
  - sticky header,
  - compact cell padding,
  - số format `vi-VN`.

### 3. Header metadata hóa đơn

- Hiển thị:
  - số phiếu xuất,
  - ngày xuất,
  - ca làm việc,
  - hình thức thanh toán,
  - hình thức giao hàng.
- Dùng metadata theo tab hóa đơn để tránh trùng khi multi-tab.

### 4. Khối khách hàng

- SĐT là ô nhập chính.
- Nếu enter và tìm thấy khách: fill thông tin ra form.
- Nếu không thấy: gọi modal khách hàng mới hiện có.
- Mặc định `Tên KH = Khách lẻ`.

### 5. Thanh toán / tổng hợp

- Khối tổng tiền rút gọn về:
  - tiền hàng,
  - chiết khấu,
  - thành tiền cuối.
- Nút `Thanh toán` dùng lại flow submit hiện tại.

## Hạng mục để nối tiếp sau layout

- Popup lịch sử mua theo đúng khách đang chọn và đổ line item xuống bảng chi tiết.
- Hàng bán trả lại ngay trong màn hình POS.
- Logic chọn ĐVT ưu tiên từ `tgs_htsoft_stock_converter`.
- Đồng bộ hiển thị chính xác hơn với `local_ledger_item`.
- Chuẩn hóa số phiếu xuất theo backend nếu cần cơ chế chống đụng tab mạnh hơn.

## Rủi ro kỹ thuật

- Template hiện tại rất lớn, nhiều modal/phần tích hợp đang dùng chung state Alpine.
- Cart hiện render theo card; chuyển sang bảng cần cẩn thận để không mất logic promotion, lot, HSD, HTSoft.
- Số phiếu xuất nếu chỉ render client-side thì không đủ an toàn tuyệt đối; đợt này sẽ dùng mã ổn định theo tab + timestamp, còn chuẩn tuyệt đối nên nối backend ở bước sau.

## Trình tự thực hiện

1. Tạo shell 3 hàng mới trong `pos-layout-tailwind.php`.
2. Thêm state/meta hóa đơn theo tab trong `pos-tailwind.js` và persistence.
3. Thêm popup tìm sản phẩm + keyboard navigation trong `pos-barcode.js`.
4. Thêm bảng excel cart + resize logic.
5. Thêm compact theme trong `pos-tailwind.css`.
6. Rà lại flow thanh toán, khách hàng, tab hóa đơn, restore state.
