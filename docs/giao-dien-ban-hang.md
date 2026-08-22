# Giao diện màn bán hàng

Màn bán hàng có nhiều bộ giao diện. Mỗi bộ chỉ là **một file CSS + một class gắn
ở khung ngoài cùng** — không bộ nào được sửa luồng bán, tính tiền hay tồn kho.

- Danh mục: `includes/class-tgs-pos-shop-theme.php` (hàm `themes()`)
- File CSS: `templates/front/partials/shop-theme/theme-*.php`
- Trang chọn: `templates/front/pos-shop-theme.php`
- Lưu ở: option `tgs_pos_shop_theme` — **mỗi site một giá trị riêng**

---

## Hai loại giao diện

| Loại | Ai quyết định | Ví dụ |
|---|---|---|
| Chọn tay | Nhân viên chọn ở menu, lưu vào option | Mặc định, Trung Thu, Quốc Khánh, Xanh lá, Cổ điển |
| Tự bật theo khổ màn | Không ai chọn, hệ thống tự đổi | Điện thoại, Máy tính bảng |

Hai bản màn chạm đánh dấu `'auto_only' => true`. Chúng:

- **không hiện** trong menu chọn (`selectable()` lọc ra),
- **không lưu được** vào option (`save()` trả về `mac_dinh`),
- **không ảnh hưởng** máy quầy: option còn sót `dien_thoai` từ trước thì
  `saved_key()` vẫn trả `mac_dinh`.

Lý do: option là giao diện của **máy bán hàng ở quầy**. Nhân viên mở màn bán hàng
bằng điện thoại một lần mà ghi đè mất cấu hình của máy quầy là hỏng việc.

---

## Ngưỡng khổ màn

Khai một chỗ duy nhất, trong `TGS_POS_Shop_Theme`:

```
MAX_MOBILE = 650      < 650px          → Điện thoại  (dien_thoai)
MAX_TABLET = 1024     650px … 1024px   → Máy tính bảng (may_tinh_bang)
                      > 1024px         → đúng giao diện đã lưu trong option
```

Đoạn JS đo khổ (`partials/shop-theme/do-kho-man.php`) đọc lại chính hai hằng số
này, không chép tay con số.

---

## Đo khổ màn kiểu gì

```
JS đo window.innerWidth  →  ghi cookie tgs_pos_ux  →  lần dựng sau PHP đọc
                                                       cookie, sinh đúng markup
```

Lần đầu một máy mở màn bán hàng mà đoán sai khổ thì **tải lại đúng một lần** rồi
thôi; các lần sau đã có cookie nên dựng đúng ngay. Chưa có cookie thì coi như máy
bàn — máy quầy là số đông, đoán sai theo hướng đó chỉ tốn một lần tải lại.

Hai chốt chặn chống nhấp nháy vô tận, **đừng gỡ**:

1. Ghi cookie xong phải đọc lại xem có vào không. Cookie bị chặn mà vẫn tải lại
   thì thành vòng lặp: ghi hụt → tải lại → máy chủ vẫn khổ cũ → ghi hụt → …
2. `sessionStorage` nhớ đã tải lại cho khổ này rồi, mỗi phiên một lần.

Chỉ **màn bán hàng** mới truyền `$reload = true` — đó là màn duy nhất có markup
đổi theo khổ.

### Vì sao không làm hết bằng `@media`

Hai bản màn chạm không chỉ đổi màu, chúng đổi cả **markup** do PHP sinh: khối gập
`<details>`, ảnh sản phẩm trong bảng gợi ý, thẻ nhân viên đưa lên hàng logo, ô
Hình thức TT nhảy xuống dải tiền. Làm bằng CSS thì phải in cả ba bộ markup rồi ẩn
bớt, kéo theo hai cái giá:

- giao diện PC đang chạy bị chèn thêm thẻ vào giữa các khối lưới — đúng thứ không
  được phép đụng;
- bảng gợi ý nằm trong `x-show` nên Alpine **vẫn dựng DOM** lúc đang ẩn: in ảnh
  rồi ẩn bằng CSS là mỗi phím gõ trình duyệt vẫn tải ảnh cho toàn bộ kết quả.

### Vì sao không đoán bằng User-Agent

Cách bày phụ thuộc **bề ngang cửa sổ**, không phụ thuộc máy là máy gì. Kéo hẹp cửa
sổ trên máy tính cũng cần bản điện thoại — mà User-Agent vẫn báo là máy tính.

---

## Xem thử / debug trên máy tính

Thêm `?shop_theme=` vào địa chỉ màn bán hàng:

```
?shop_theme=dien_thoai      xem bản điện thoại ngay trên máy tính
?shop_theme=may_tinh_bang   xem bản máy tính bảng
?shop_theme=trung_thu       xem thử một giao diện mùa
```

Tham số này **ưu tiên trên cả khổ màn**, chỉ mình người mở thấy, và **không ghi
vào option**. Cả hai bản màn chạm đều tự bó khung (480px / 1024px) và canh giữa
nên trên màn rộng vẫn ra đúng dáng máy thật.

---

## Thêm một giao diện mùa mới

1. Copy `theme-trung-thu.php` thành file mới trong `partials/shop-theme/`.
2. Khai thêm một khối vào `themes()` — nhớ `shell_class` và `file`.
3. Xong. Menu tự hiện thêm lựa chọn.

Mọi CSS **phải** nằm dưới `shell_class` của chính nó, để tắt giao diện là sạch
hoàn toàn. Hộp thoại (tìm sản phẩm, chọn khuyến mãi) in ở gốc trang, ngoài khung
POS — muốn tô chúng thì neo vào class `pos-theme-<slug>` ở `<body>`, với `<slug>`
lấy từ **shell_class** chứ không phải từ khoá giao diện.
