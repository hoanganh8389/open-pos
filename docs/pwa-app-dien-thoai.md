# App bán hàng trên điện thoại (PWA)

Cho phép các chị thêm màn bán hàng vào **màn hình chính điện thoại** như một app:
icon riêng, mở toàn màn hình, không thanh địa chỉ. **Không phải cài file .apk /
.ipa.** Mỗi shop một link nên không cần cấu hình gì — thêm icon ngay tại trang
shop mình là nó tự ghim đúng link đó.

## Cách hoạt động

| Thành phần | File |
|---|---|
| Sinh `manifest` + `service worker` theo từng site | `includes/class-tgs-pos-pwa.php` |
| Nạp module | `bizgpt-pos.php` (`TGS_POS_PWA::register()`) |
| Chèn thẻ `<head>` | `templates/front/pos-layout-tailwind.php` (gọi `TGS_POS_PWA::print_head_tags()`) |
| Icon | `assets/pwa/icon-{192,512,maskable,apple}.png` |

Hai đường phục vụ (không dùng rewrite rule → **không phải flush 650 site**):

- `<link-shop>/?tgs_pos_pwa=manifest` → `application/manifest+json`
  - `name` / `short_name` lấy theo tên site (`get_bloginfo('name')`)
  - `start_url` = `<link-shop>/pos/`
- `<link-shop>/?tgs_pos_pwa=sw` → service worker

### Service worker cố tình "nhẹ"

- **Không cache HTML, không cache AJAX** → app luôn tải bản mới nhất từ server.
  Không bao giờ có chuyện "app kẹt bản cũ" ở 650 site.
- Chỉ cache file tĩnh trong `assets/` (URL đã có `?ver=` nên an toàn).
- Mất mạng khi mở app → hiện trang "Mất kết nối", không trả HTML cũ.
- Ép cập nhật service worker cho toàn bộ máy: tăng hằng `TGS_POS_PWA::SW_VER`.

## Hướng dẫn cho nhân viên shop

### iPhone (Safari)

1. Mở link shop, **đăng nhập** tài khoản.
2. Bấm nút **Chia sẻ** (ô vuông mũi tên ↑) ở thanh dưới.
3. Kéo xuống chọn **Thêm vào MH chính** → **Thêm**.
4. Từ nay bấm icon trên màn hình chính là vào thẳng màn bán hàng.

### Android (Chrome)

1. Mở link shop, **đăng nhập**.
2. Chrome tự hiện thanh **"Cài đặt ứng dụng"** → bấm **Cài đặt**.
   (Không thấy thì: menu ⋮ → **Cài đặt ứng dụng** / **Thêm vào MH chính**.)
3. Bấm icon vừa tạo để mở.

## Kiểm thử nhanh (kỹ thuật)

- Mở `<link-shop>/?tgs_pos_pwa=manifest` → phải ra JSON, `Content-Type:
  application/manifest+json`.
- Chrome DevTools → **Application → Manifest**: không có lỗi đỏ, đủ 3 icon.
- **Application → Service Workers**: `activated and is running`.
- Chrome → **Lighthouse → PWA**: "Installable" đạt.
- iPhone: sau khi thêm, mở app phải **không có thanh địa chỉ Safari**.

## Đổi icon

Thay 4 file trong `assets/pwa/` bằng ảnh vuông thật (giữ nguyên tên, giữ
`icon-apple.png` nền đặc không trong suốt). Sinh lại bằng script GD nếu cần —
xem lịch sử commit thêm tính năng này.
