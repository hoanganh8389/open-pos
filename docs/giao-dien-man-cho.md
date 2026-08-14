# Giao diện màn chờ POS

Màn hình hiện ra trong lúc POS tải sản phẩm, tồn kho, giá — trước khi vào màn
bán hàng.

Có nhiều mẫu giao diện, đổi qua lại bằng **một hằng số**. Chỉ màn chờ bị ảnh
hưởng; code bán hàng, tính tiền, tồn kho phía sau không liên quan gì.

---

## 1. Đổi giao diện

Mở `templates/front/partials/splash/splash-config.php`, sửa đúng dòng này:

```php
define('TGS_POS_SPLASH_THEME', 'tu_dong');
```

| Giá trị | Kết quả |
|---|---|
| `'mac_dinh'` | Giao diện xanh dương nguyên bản |
| `'trung_thu'` | Giao diện Trung Thu (trăng, đèn lồng, thỏ ngọc) |
| `'tu_dong'` | Tự đổi theo lịch trong năm, hết mùa tự quay về mặc định |

**Xem thử không cần sửa file:** thêm `?splash_theme=trung_thu` vào URL trang POS.
Chỉ ảnh hưởng trình duyệt đang mở, không đụng tới ai khác — tiện để xem trước
rồi mới quyết định bật cho cả hệ thống.

**Đổi bằng code** (ví dụ bật theo shop, theo quyền):

```php
add_filter('tgs_pos_splash_theme', function ($key) {
    return get_current_blog_id() === 3 ? 'trung_thu' : 'mac_dinh';
});
```

---

## 2. Lịch tự đổi

Khi để `'tu_dong'`, giao diện chọn theo bảng trong `tgs_pos_splash_seasons()`:

```php
['2026-09-10', '2026-09-28', 'trung_thu'],
```

Trung Thu là rằm tháng 8 âm lịch nên ngày dương lệch nhau mỗi năm — vì vậy ghi
thẳng khoảng ngày dương cho từng năm, chắc chắn đúng và ai đọc cũng kiểm tra
được, thay vì đi tính lịch âm trong code.

⚠ Hiện đang có một mốc **chạy thử** `['2026-08-01', '2026-08-31', 'trung_thu']`
để xem trước. Xoá dòng đó khi không cần nữa.

---

## 3. Thêm giao diện mới (Tết, Noel, sinh nhật công ty…)

1. Copy `theme-trung-thu.php` thành `theme-ten-moi.php` trong cùng thư mục
2. Khai thêm một khối vào mảng của `tgs_pos_splash_themes()`:

```php
'tet' => [
    'label'        => 'Tết Nguyên Đán',
    'wrap_class'   => 'giao_dien_tet',   // phải khác các theme còn lại
    'file'         => 'theme-tet.php',
    'title'        => 'POS Bán Hàng',
    'subtitle'     => 'Chúc mừng năm mới!',
    'subtitle_sm'  => 'Hệ thống sẽ sẵn sàng trong giây lát 🧧',
    'thanks_emoji' => '🧧',
    'thanks_title' => 'Năm mới an khang thịnh vượng',
    'thanks_text'  => 'Chúc cửa hàng một năm buôn may bán đắt!',
],
```

3. Trong file theme mới, **mọi selector phải bắt đầu bằng**
   `#pos-startup-splash.giao_dien_tet`

Bước 3 là bắt buộc, vì hai lý do:

- **Không rò ra ngoài** — CSS màn chờ không được chạm vào bất kỳ phần nào khác
  của POS.
- **Không phụ thuộc thứ tự nạp** — CSS gốc của màn chờ nằm ở cuối
  `pos-layout-tailwind.php`, tức là SAU file theme. Nhờ độ đặc hiệu cao hơn
  (id + class), theme vẫn thắng dù nằm trước.

---

## 4. Giao diện Trung Thu có gì

Ảnh nền tranh + các lớp chuyển động chồng lên:

| Thành phần | Chuyển động |
|---|---|
| Quầng sáng quanh mặt trăng | phồng nhẹ theo nhịp thở, 6s |
| 5 đèn trời | bay lên, lệch giờ và lệch tốc độ nhau |
| 10 ngôi sao | nhấp nháy, vị trí cố định |
| 3 cánh hoa | rơi xoay từ nhành hoa góc trên trái |
| Tấm kính giữa màn hình | nhấp nhô rất nhẹ, 7s |
| Dòng chữ chúc | màu chuyển động chạy ngang |
| Thanh tiến trình | vệt sáng chạy — báo máy vẫn đang chạy, không treo |
| Đèn lồng ở hộp lời chúc | đung đưa |

### Vì sao chỉ dùng `transform` và `opacity`

Màn chờ chạy đúng lúc máy đang bận tải hàng nghìn sản phẩm. Hai thuộc tính này
trình duyệt xử lý trên GPU, không bắt tính lại bố cục — nghĩa là hoạt hình không
giành CPU với việc tải dữ liệu. Đổi sang `width`, `top`, `margin`… là màn chờ
đẹp hơn nhưng hàng về chậm hơn.

Máy nào bật "giảm chuyển động" (`prefers-reduced-motion`) thì mọi thứ đứng yên.
Màn hình hẹp dưới 640px tự bớt cánh hoa và 2 đèn trời — máy tính bảng ở shop
thường yếu, mà màn nhỏ thì mấy thứ đó cũng chen vào chữ chứ không đẹp thêm.

---

## 5. Ảnh nền

| File | Dung lượng | Vai trò |
|---|---|---|
| `anh_nen_trung_thu.png` | 1.651 KB | **Bản gốc, để dành sửa lại ảnh**. Không dùng để hiển thị |
| `anh_nen_trung_thu.jpg` | 145 KB | Bản dùng thật, chạy trên mọi trình duyệt |
| `anh_nen_trung_thu.webp` | 66 KB | Bản dùng thật, trình duyệt mới lấy bản này |

Đây là màn chờ trong lúc máy đang tải sản phẩm — nhét thêm 1,6 MB vào đúng lúc
đó là làm chậm chính cái mình đang bảo người ta chờ. Ảnh chỉ là tranh nền mờ nên
nén xuống nhìn không khác gì.

CSS khai `.jpg` trước rồi đè `image-set()` phía sau: trình duyệt mới lấy `.webp`,
trình duyệt cũ không hiểu `image-set()` thì bỏ qua dòng đó và vẫn còn `.jpg`.

Nền còn có một lớp chuyển sắc tím vẽ **ngay lập tức** phía dưới, ảnh tải xong
mới hiện đè lên — nhờ vậy không bao giờ có khoảnh khắc trắng xoá.

### Tạo lại hai bản nén sau khi thay ảnh gốc

```bash
cd wp-content/plugins/tgs_pos/assets/images
php -r '
$im = imagecreatefrompng("anh_nen_trung_thu.png");
imageinterlace($im, true);
imagejpeg($im, "anh_nen_trung_thu.jpg", 86);
imagewebp($im, "anh_nen_trung_thu.webp", 82);
imagedestroy($im);
'
```

---

## 6. File liên quan

| File | Việc |
|---|---|
| `templates/front/partials/splash/splash-config.php` | **Chỗ đổi giao diện** + danh mục + lịch mùa |
| `templates/front/partials/splash/theme-trung-thu.php` | CSS + trang trí động của Trung Thu |
| `templates/front/pos-layout-tailwind.php` | Khung markup chung (dùng lại cho mọi theme) |
| `assets/images/anh_nen_trung_thu.*` | Ảnh nền |

Trong `pos-layout-tailwind.php` chỉ có 4 chỗ dính tới hệ thống này: nạp config,
gắn `wrap_class` vào `#pos-startup-splash`, gọi
`tgs_pos_splash_render_theme_assets()`, và lấy chữ từ mảng theme. Toàn bộ markup
(logo, 4 thẻ trạng thái, thanh tiến trình, chân trang) và JavaScript chạy tiến
trình **giữ nguyên, dùng chung cho mọi giao diện** — thêm theme mới không phải
đụng vào file đó nữa.
