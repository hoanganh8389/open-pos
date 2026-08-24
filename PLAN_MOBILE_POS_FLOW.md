# Kế hoạch: Luồng bán hàng mới cho ĐIỆN THOẠI / MÁY TÍNH BẢNG

> Trạng thái: **P0–P4 đã dựng xong, chờ chạy thử trên server test**
> Ngày lập: 24/08/2026
> Phạm vi: plugin `tgs_pos`

---

## 1. Vì sao làm

Bản màn chạm hiện tại (`templates/front/partials/shop-theme/theme-dien-thoai.php`,
77KB CSS) **không phải một luồng riêng** — nó là bộ CSS phủ lên đúng cái DOM của
máy bàn. Hệ quả:

- Mọi thứ của màn PC bị nhét vào một màn 390px: menu chức năng, thông tin phiếu,
  ô tìm hàng, tab hoá đơn, giỏ, ghi chú, khuyến mãi, ô khách, dải tiền, nút thanh
  toán — **cùng lúc**. Nhân viên phải đọc quá nhiều để làm một việc.
- Sửa cách bày cho điện thoại luôn có nguy cơ chạm vào màn PC, và ngược lại.
- Không có màn tổng quan: mở máy lên là rơi thẳng vào màn bán, không biết hôm nay
  bán được bao nhiêu, không kiểm được hàng đã bán trong ngày.

Cái cần: **một luồng đi từng bước, mỗi màn một việc**, gọn và dễ nhìn — nhưng đơn
tạo ra phải **giống hệt** đơn tạo từ máy bàn.

---

## 2. Nguyên tắc bất di bất dịch

Đây là phần quan trọng nhất của kế hoạch. Vi phạm một dòng là hỏng cả hướng đi.

1. **KHÔNG fork logic bán hàng.** Không viết lại `submitOrder()`, không viết lại
   engine khuyến mãi, không viết lại tính thuế, không viết lại chọn lô.
   Màn mới chỉ là **lớp hiển thị khác** trên cùng một khối trạng thái.
2. **Một component Alpine duy nhất.** Toàn bộ màn mới vẫn nằm trong
   `x-data="initPosApp()"` như hiện tại. Không dựng component thứ hai, không
   dựng store song song.
3. **Một điểm gửi đơn duy nhất.** Vẫn là `tgs_pos_save_order` với đúng payload
   dựng ở `assets/js/pos-order.js` (~dòng 700–900). Màn mới không được tự lắp
   mảng `products[]`.
4. **Cổng chặn nghiệp vụ giữ nguyên.** Kiểm giỏ trước khi thu tiền
   (`showCartVerifyModal`), chặn dòng thiếu thuế suất (`ensureCartTaxDeclared`),
   cổng hàng dưới 24 tháng trước khi gửi thuế — **không màn nào được đi vòng**.
5. **Bật/tắt được bằng một công tắc.** Luồng mới chạy song song bản cũ; rollback
   là đổi một option, không phải revert code.

Kiểm chứng nguyên tắc 1–3 bằng một phép thử bắt buộc trước khi phát hành:
**cùng một giỏ hàng, tạo đơn ở PC và ở điện thoại, so từng cột trong DB phải
trùng** (xem mục 8).

---

## 3. Kiến trúc

### 3.1 Vẫn là một trang, không phải nhiều trang

Màn mới đi theo kiểu **SPA trong một trang** — vẫn là trang `Pos`
(`templates/front/pos-layout-tailwind.php`), không tách thành nhiều trang WP.

Lý do: trạng thái bán hàng (giỏ, khách, khuyến mãi, lô đã chọn, tab hoá đơn,
token checkout) là một khối lớn và ràng buộc chặt. Mỗi lần chuyển trang là một
lần phải cắt khối đó ra rồi ráp lại — đó chính là chỗ đơn sẽ lệch so với PC.
Ở trong một trang thì **không có gì để ráp lại cả**: cùng một object.

```
Trang Pos  ─┬─ khổ > 1024px ────────→ màn PC hiện tại (không đụng tới)
            └─ khổ ≤ 1024px ────────→ vỏ màn chạm mới
                                        └─ router theo state `mobileScreen`
                                             man-tong-quan
                                             man-ban-hang
                                             man-chon-san-pham
                                             man-gio-hang
                                             man-chon-khach
                                             man-khuyen-mai
                                             man-thanh-toan
                             (cổng thuế dùng lại hộp thoại có sẵn, xem mục 5)
```

Khổ màn vẫn đo bằng cơ chế sẵn có: JS ghi cookie `tgs_pos_ux`, PHP đọc
(`TGS_POS_Shop_Theme::device_band()`, ngưỡng `MAX_MOBILE=650`,
`MAX_TABLET=1024`). **Không thêm cách đo thứ hai.**

### 3.2 Router màn

Thêm đúng một nhóm state vào component (khai trong file mixin riêng, không sửa
`pos-tailwind.js` quá vài dòng):

```js
mobileScreen: 'tong_quan',      // màn đang mở
mobileStack: [],                // ngăn xếp để nút ← quay lại đúng chỗ
mobilePickerDraft: [],          // sản phẩm đang tích ở màn chọn, chưa bấm Chọn
```

Mỗi màn là một `<template x-if="mobileScreen === '...'">`. Dùng `x-if` chứ không
`x-show`: màn không mở thì **không nằm trong DOM**, không có ô input ẩn ăn phím,
không có hai ô tìm hàng cùng nghe máy quét.

### 3.3 localStorage — dùng cái đã có, không đẻ khoá mới cho giỏ

Giỏ hàng **đã** được lưu sẵn: `assets/js/pos-persistence.js`, khoá
`tgs_pos_cart_state`, hạn 8 giờ, lưu cả `orderTabs`, `customer`,
`promotionState`, `meta`. Màn mới **dùng lại nguyên cái này** — mất mạng, khoá
máy, tải lại trang đều khôi phục đúng như PC.

Chỉ thêm **một** khoá mới, và chỉ cho trạng thái hiển thị:

```
tgs_pos_mobile_ui = { "screen": "man_gio_hang", "stack": [...], "savedAt": 0 }
```

Khoá này **không được chứa dữ liệu bán hàng**. Nếu một ngày nó chứa giá, số
lượng, hay khuyến mãi thì tức là đã có logic bị fork — sai nguyên tắc 1.

### 3.4 Dùng luồng này ngay trên MÁY BÀN

Mặc định luồng màn chạm chỉ tự bật theo khổ màn (< 1024px). Shop nào muốn dùng
nó ngay trên máy quầy thì bật ở menu: **Thiết lập → Chế độ bán hàng có hình
ảnh**. Lưu vào option `tgs_pos_touch_on_pc`, **theo từng site** — cả cửa hàng
bày giống nhau, để người này chỉ việc cho người kia mà không phải hỏi "máy anh
hiện gì".

Vì sao có người muốn: bảng mười ba cột đọc nhanh nhưng **phải biết đọc**. Thẻ có
ảnh hàng, chữ to, đi từng bước thì nhân viên mới vào làm được ngay. Đây là lựa
chọn của từng shop, không phải chuẩn mới — máy bàn vẫn mặc định dùng bảng.

Mấy điểm trong cách dựng:

- Công tắc đi bằng **liên kết có tham số** (`?tgs_pos_touch_pc=1` + nonce), xử ở
  `template_redirect` rồi quay về màn bán hàng. Không dựng thêm lời gọi AJAX cho
  một công tắc bấm vài lần trong đời một shop.
- Mục menu khai `'navigate' => true` để **không** mở trong hộp thoại như các mục
  khác — mở trong hộp thoại thì thành màn bán hàng lồng trong màn bán hàng.
- **Thêm mục vào `pos-sidebar.php` là CHƯA ĐỦ.** Menu gọn của màn bán hàng lọc
  qua một danh sách trắng `$compact_menu_group_keys` trong
  `pos-layout-tailwind.php`; khoá nào không có ở đó thì mục **bị bỏ im lặng**,
  không lỗi, không dấu vết. Thêm mục mới thì phải khai ở cả hai chỗ.
- Nhãn đổi theo trạng thái ("Chế độ bán hàng có hình ảnh" / "Tắt chế độ…"), để
  bấm vào biết trước sẽ ra gì.
- **Bố cục hai cột** (`man-ban-hang-pc.php`): giỏ trái, lưới hàng có ảnh phải,
  bấm một ô là thêm thẳng vào giỏ. Ba màn `bán hàng` / `chọn hàng` / `giỏ hàng`
  trỏ chung file này ở khổ máy bàn — nhờ vậy vẫn chỉ có MỘT ô mang
  `id="barcode-search-input"`. Mọi khối đều là partial dùng chung, không có
  luồng bán thứ hai.
- **Phím Enter**: `handleCompactCheckout()` bị đè trong `pos-mobile-flow.js` để
  đi tới **màn thu tiền** thay vì gọi thẳng `submitOrder()`. Bản của máy bàn gọi
  thẳng được vì hình thức thanh toán đã chọn sẵn trong dãy thông tin phiếu; luồng
  này thì hình thức và số tiền khách đưa nằm ở bước 2/2. Đi thẳng còn hỏng nặng
  hơn với đơn tiền mặt: `submitOrder()` bật hộp thu tiền của máy bàn, mà hộp đó
  đã bị CSS luồng này ẩn — bấm Enter xong thấy không có gì xảy ra.
  Đè ở một chỗ thì mọi lối vào đều đúng (phím Enter, nút trong hộp khuyến mãi,
  và lối nào thêm sau này). Đang đứng sẵn ở màn thu tiền thì Enter = chốt đơn.
- Bày riêng ở `.pos-mobile-v2--pc`: cột giữa 1040px, thẻ hàng ba cột, ảnh hàng
  to hơn, nút thấp lại (chuột bấm chính xác hơn ngón tay), có trạng thái di
  chuột. **Không kéo dài cả màn** — một cột quá rộng thì mắt mỏi và hay lạc dòng.

### 3.5 Công tắc bật/tắt

- Khai giao diện mới vào `TGS_POS_Shop_Theme::themes()` với khoá
  `dien_thoai_v2` / `may_tinh_bang_v2`, đánh dấu `auto_only`.
- Option `tgs_pos_mobile_v2` — **mặc định BẬT**; lưu `0` để tắt riêng một shop.
- Xem thử không cần bật: thêm `?shop_theme=dien_thoai_v2` vào URL màn POS.
- Rollback: tắt option → quay về `theme-dien-thoai.php` cũ ngay, không cần deploy.

---

## 4. Danh sách màn

Mã màn khớp tên ảnh thiết kế đã gửi.

| Mã | Tên màn | Ảnh | Nội dung chính | Thiết kế |
|---|---|---|---|---|
| `0a` | Tổng quan | ❌ | Doanh thu/đơn/hoàn/chênh thực thu, hàng đã bán hôm nay, tác vụ | **Đã dựng tạm** — chờ ảnh để chỉnh |
| `0b` | Menu tác vụ | ❌ | Danh sách chức năng, lấy từ `tgs_pos_get_sidebar_items()` | **Đã dựng tạm** — chờ ảnh để chỉnh |
| `1a` | Bán hàng — giỏ trống | ✅ | Đầu phiếu, ô tìm/quét, trạng thái rỗng, nút + Thêm sản phẩm | **Đã dựng** |
| `1b` | Chọn sản phẩm | ✅ | Tìm, danh sách kèm tồn/giá/ĐVT, tích chọn nhiều, Chọn / Chọn & thoát / Thoát | **Đã dựng** |
| `1c` | Giỏ hàng | ✅ | Dòng hàng, ghi chú dòng, +/− SL, xoá, ô khách, dải tổng ghim đáy | **Đã dựng** |
| `1d` | Chọn khách hàng | ✅ | Tìm theo tên/SĐT, gần đây, hạng/điểm/công nợ, Tạo mới, Khách lẻ | **Đã dựng** |
| `1e` | Khuyến mãi & chiết khấu | ✅ | KM áp dụng được, tích chọn, tổng giảm, Áp dụng | **Đã dựng** |
| `1f` | Thanh toán & xác nhận | ✅ | Tiền hàng / KM / phải trả, Tiền mặt \| Chuyển khoản \| Đa HTTT, khách đưa, tiền thối | **Đã dựng** |
| `1g` | Kiểm hàng trước khi gửi thuế | ✅ | Cảnh báo dưới 24 tháng, bill tách, dòng bị khoá, preview hoá đơn | **Đã dựng** — xem mục 18 |
| `1h` | Chuyển khoản / QR | ❌ | QR ngân hàng, chờ đối soát, xác nhận đã nhận | **Cần ảnh** |
| `1i` | Đa hình thức thanh toán | ❌ | Chia tiền nhiều HTTT | **Cần ảnh** |
| `1j` | Hoàn tất đơn | ❌ | Kết quả, số phiếu, in bill, bán tiếp | **Cần ảnh** |
| `1k` | Lỗi / hết tồn / mất mạng | ❌ | Các trạng thái hỏng — cần bày thống nhất | **Cần ảnh** |

**Ảnh cần bạn gửi thêm: `0a`, `0b`, `1h`, `1i`, `1j`, `1k`.** Cứ gửi tới đâu làm
tới đó, không cần đủ mới bắt đầu — thứ tự ở mục 7 đã xếp sao cho `1a`–`1g` chạy
được trước.

---

## 5. Cấu trúc file mới

Toàn bộ nằm trong thư mục riêng; file của màn PC chỉ bị chạm ở mấy điểm nối liệt kê bên dưới.

```
includes/class-tgs-pos-mobile-v2.php   ← công tắc bật/tắt, khổ màn, nạp màn

templates/front/partials/mobile-v2/
    vo-man.php                  ← khung ngoài + bộ icon + router x-if
    css.php                     ← toàn bộ CSS + font Inter, gói dưới .pos-mobile-v2
    man-tong-quan.php           ← 0a
    man-menu-tac-vu.php         ← 0b
    man-ban-hang.php            ← 1a
    man-chon-san-pham.php       ← 1b
    man-gio-hang.php            ← 1c
    man-chon-khach.php          ← 1d
    man-khuyen-mai.php          ← 1e
    man-thanh-toan.php          ← 1f
    thanh-phan/
        dong-gio.php            ← một dòng hàng trong giỏ (1a và 1c dùng chung)
        dai-tien.php            ← dải tiền ghim đáy + nút chốt

assets/js/pos-mobile-flow.js    ← mixin: router màn, nhãn hiển thị, số liệu 0a
```

**Màn `1g` KHÔNG có file riêng — có chủ ý.** Cổng thuế là hộp thoại
`viettelItemReview` đã có sẵn ở gốc trang, chiếm trọn màn. Luồng này chỉ **bày
lại nó cho khổ hẹp** bằng CSS (hai khung trái/phải xếp thành một cột). Dựng bản
thứ hai là có ngày hai bản chặn khác nhau — mà đây là cổng chặn thuế.

**Điểm nối vào code cũ — đúng bốn chỗ, tất cả đều nhỏ:**

1. `bizgpt-pos.php` — nạp class, sau class giao diện.
2. `templates/front/pos-layout-tailwind.php` — ba chỗ: nạp `pos-mobile-flow.js`
   (chỉ khi giao diện đang bật), thêm class ở `<body>`, và **ngã rẽ** dựng vỏ
   màn mới **thay cho** thân màn PC. Thay chứ không cộng thêm — để cả hai cùng
   nằm trong DOM thì hai ô `id="barcode-search-input"` cùng sống, và máy quét
   bắn vào ô đang ẩn.
3. Thêm một tên class `pos-tax-review__panes` làm mốc neo CSS cho màn `1g`.
4. `assets/js/pos-tailwind.js` — thêm `...mobileFlowMethods` vào danh sách mixin
   trong `initPosApp()`. Đúng một dòng.

Mọi hộp thoại dùng chung (chọn lô, chọn HSD, kiểm giỏ, chia tiền, hoá đơn, cổng
thuế) **nằm ngoài ngã rẽ** — cả hai luồng dùng chung đúng một bản.

---

## 6. Bộ màu, chữ, khoảng cách

Đã chốt. Khai đúng một chỗ: đầu file
`templates/front/partials/mobile-v2/css.php`. Đổi màu chủ đạo cho cả luồng là
sửa một dòng `--m-primary`.

| Token | Giá trị | Dùng cho |
|---|---|---|
| `--m-primary` | **`#0B63CE`** | Nút chính, số tiền tổng, đầu dải |
| `--m-primary-weak` | `#EAF1FE` | Nền ô đang chọn, viền chọn |
| `--m-success` | `#12A150` | Chọn & thoát, "Tồn & giá đã cập nhật" |
| `--m-danger` | `#E5484D` | Thoát, cảnh báo dưới 24 tháng |
| `--m-text` | `#111827` | Chữ chính |
| `--m-text-weak` | `#6B7280` | SKU, ĐVT, chú thích |
| `--m-bg` | `#F2F4F7` | Nền màn |
| `--m-card` | `#FFFFFF` | Nền thẻ |
| `--m-line` | `#E5E7EB` | Đường kẻ |
| `--m-radius` | `12px` thẻ / `10px` nút | Bo góc |
| `--m-tap` | `48px` | Chiều cao chạm tối thiểu |
| Font | **Inter** (400/500/600/700/800) | Toàn bộ luồng, kể cả các hộp thoại dùng chung |

Quy ước bày cố định cho mọi màn:

- **Đầu màn**: nút ← quay lại, tên màn, tối đa 1 hành động bên phải.
- **Thân**: cuộn được, một việc duy nhất.
- **Đáy ghim**: hành động chính, luôn thấy, không phải cuộn đi tìm.
- Chỉ **một** nút màu đặc trên mỗi màn.

---

## 7. Các giai đoạn

Mỗi giai đoạn phải chạy được và bán được thật trước khi sang giai đoạn sau.

### P0 — Bộ khung ✅

- Khai theme `dien_thoai_v2`, option `tgs_pos_mobile_v2`, `?shop_theme=` xem thử.
- Dựng `vo-man.php` + router + mixin `pos-mobile-flow.js` + token CSS.
- Nối vào `pos-layout-tailwind.php` và `pos-tailwind.js`.
- **Xong khi**: bật option trên điện thoại thấy vỏ mới, tắt thì về bản cũ, màn PC
  không đổi một pixel nào.

### P1 — Xương sống bán hàng: `1a` → `1b` → `1c` ✅
- Ba màn, dùng lại `addToCart`, `productQuickSearch`, chọn lô, HSD sẵn có.
- Máy quét: chỉ màn `1a` và `1b` nghe, các màn khác nhả.
- **Xong khi**: quét/tìm → thêm được vào giỏ → sửa SL → giỏ khớp y hệt PC.

### P2 — Khách & khuyến mãi: `1d` → `1e` ✅
- Dùng lại `pos-customer.js`, `pos-promotion.js` — không tính lại giảm giá.
- **Xong khi**: chọn khách + áp KM ra đúng con số PC ra.

### P3 — Thu tiền & gửi đơn: `1f` ✅
- Dùng lại cổng kiểm giỏ, `submitOrder()`, `tgs_pos_save_order`.
- **Xong khi**: đơn tạo từ điện thoại và từ PC **trùng từng cột** (mục 8).

### P4 — Cổng thuế: `1g` ✅
- Dùng lại `tgs_viettel_pos_get_items_for_review`, cờ dưới 24 tháng, tách bill.
- **Xong khi**: đơn có hàng dưới 24 tháng bị chặn đúng như PC, và không có đường
  vòng nào bỏ qua được màn này.

### P5 — Màn tổng quan & tác vụ: `0a`, `0b` — *đã dựng tạm, chờ ảnh*
- Dùng lại `tgs_pos_get_dashboard_stats`; kiểm hàng bán trong ngày đọc lại đơn đã
  lưu, **không** dựng nguồn số liệu thứ hai.

### P6 — Máy tính bảng
- Cùng bộ màn, nới bề ngang: thẻ hàng 2 cột, giỏ và danh sách hàng cạnh nhau ở
  màn `1b`. **Một bộ CSS, không nuôi hai bản** — đúng cách bản tablet hiện tại
  đang dựng trên bản điện thoại.

### P7 — Trạng thái hỏng & hoàn tất: `1h`, `1i`, `1j`, `1k` *(cần ảnh)*

---

## 8. Phép thử bắt buộc trước khi phát hành

Chạy trên **server test**, không kết luận bằng log máy local.

1. Dựng cùng một giỏ (≥3 dòng, có hàng theo lô, có hàng dưới 24 tháng, có KM, có
   khách thành viên) trên PC và trên điện thoại.
2. Tạo đơn cả hai bên.
3. So trong DB: `price`, `tax_percent`, `tax_amount`, `subtotal_no_vat`,
   `discount_type`, `discount_value`, `discount_amount`, `lot_barcodes`,
   `is_gift`, `is_under24_promo_danger`, `unit_ratio`, tổng đơn, phiếu thu,
   nguồn bán.
4. **Lệch một cột là dừng, không phát hành.**
5. Thử thêm: tải lại giữa chừng (giỏ phải còn), mất mạng lúc bấm Thanh toán, quét
   trùng mã, hai tab hoá đơn.

---

## 9. Rủi ro và cách chặn

| Rủi ro | Chặn bằng |
|---|---|
| Đơn từ điện thoại lệch đơn từ PC | Nguyên tắc 1–3 + phép thử mục 8 |
| Máy quét bị hai ô cùng nghe | Router dùng `x-if`, mỗi lúc chỉ một ô tồn tại |
| Sửa màn mới làm hỏng màn PC | Toàn bộ CSS gói dưới `.pos-mobile-v2`; chỉ 2 điểm nối |
| Cổng thuế bị đi vòng | P4 có test riêng: cố tình tìm đường tắt, phải không có |
| Nhân viên không quen | Bản cũ vẫn còn, bật/tắt theo từng site |
| Trang nặng thêm vì gánh cả hai bộ DOM | Vỏ mới **thay** thân màn PC, không cộng thêm |

---

## 10. Việc cần bạn quyết / gửi

- [ ] Ảnh thiết kế: `0a` tổng quan, `0b` menu tác vụ, `1h` QR chuyển khoản,
      `1i` đa HTTT, `1j` hoàn tất đơn, `1k` trạng thái lỗi.
- [ ] File Figma (hoặc mã màu + tên font chính xác) để chốt bảng token mục 6.
- [ ] Màn tổng quan cần những số nào? (doanh thu ca, số đơn, tiền mặt trong két,
      hàng bán chạy…) — liệt kê giúp để xếp đúng thứ tự ưu tiên.
- [ ] "Kiểm hàng bán trong ngày" ở màn tổng quan là **xem lại danh sách đơn**, hay
      là **đối chiếu tồn thực tế**? Hai việc khác nhau hẳn.
- [ ] Bật cho site nào trước để chạy thật?

---

## 11. Nhật ký

| Ngày | Giai đoạn | Việc đã làm | Ghi chú |
|---|---|---|---|
| 24/08/2026 | — | Lập kế hoạch, khảo sát code hiện có | |
| 24/08/2026 | P0 | Class `TGS_POS_Mobile_V2`, option `tgs_pos_mobile_v2`, hai khoá xem thử, vỏ màn + router `x-if`, mixin `pos-mobile-flow.js`, bộ token CSS | Ngã rẽ đặt ở `pos-layout-tailwind.php`: THAY thân màn PC, không cộng thêm |
| 24/08/2026 | P1–P3 | Sáu màn `1a`–`1f` | Dùng lại `addSelectedCompactSearchProducts`, `selectCustomer`, `togglePromotionSelectionRow`, `submitOrder` |
| 24/08/2026 | P4 | Bày lại hộp cổng thuế cho khổ hẹp (hai khung trái/phải → một cột) | Vẫn là hộp thoại cũ, một bộ luật chặn |
| 24/08/2026 | P5 | Màn `0a` + `0b` dựng tạm bằng số liệu thật | Chờ ảnh thiết kế để chỉnh lại cách bày |
| 24/08/2026 | Sửa | Bật mặc định; gọi `mobileFlowInit()` từ `x-init` của thẻ gốc | Xem mục 13 |
| 24/08/2026 | Sửa | Bỏ kéo con trỏ về ô tìm sau mỗi lần chạm dòng; nút đáy màn chọn hàng bày lại | |
| 24/08/2026 | Sửa | Nút bị luật CSS cũ ép xuống 20px | Xem mục 14 |
| 24/08/2026 | Sửa | `color: inherit` ở tầng thẻ ăn mất chữ trắng của nút xanh | Cùng loại bẫy với mục 14, lần này do chính file của luồng |
| 24/08/2026 | Sửa | `.m-foot .m-btn--primary { margin-top }` đá vào hàng ba nút → lệch chiều cao | Đổi sang chọn con trực tiếp |
| 24/08/2026 | Sửa | `:first-child` không trúng vì `<template x-for>` là con đầu | Đổi sang `:first-of-type` |
| 24/08/2026 | Bám bản vẽ | Ô tìm nền trắng; thẻ phiếu bỏ icon xanh; nút "+ Thêm" dạng viên; hàng khuyến mãi thêm mũi tên | |
| 24/08/2026 | Dễ đọc | Tên hàng xuống dòng đủ, bỏ cắt chữ ở mọi chỗ có dữ liệu; tồn thành thẻ màu | Còn cắt ở đúng 2 chỗ, có ghi lý do trong css.php |
| 24/08/2026 | Bổ sung | Đổi ĐVT ngay trên dòng hàng trong giỏ | Dùng lại `changeSaleUnit()` của máy bàn |
| 24/08/2026 | Bám bản vẽ | Gom Khách hàng + Ghi chú + Xóa giỏ thành khối hàng | Bỏ mấy dòng chữ trôi trên nền xám |
| 24/08/2026 | Sửa | Hộp thoại dùng chung lạc tông: trỏ `--pos-accent` về `--m-primary` | Xem mục 15 |
| 24/08/2026 | Sửa | Bấm Hủy ở hộp QR / chia tiền bị đá về màn bán hàng | Điều kiện rời màn đổi thành "giỏ đã rỗng" |
| 24/08/2026 | Sửa | Bàn phím ảo che mất ô đang gõ | Xem mục 16 |
| 24/08/2026 | Sửa | Dải báo "Đã thêm…" đè lên nút ← của đầu màn | Đẩy xuống dưới đầu màn |
| 24/08/2026 | Sửa | Cuộn màn không đóng bàn phím | Ba chốt để không đóng nhầm, xem mục 16 |
| 24/08/2026 | Bám bản vẽ | Cổng thuế `1g`: đầu hộp trắng, bỏ nhắc phím tắt, tờ hoá đơn gấp được | Xem mục 18 |
| 24/08/2026 | Sửa | Ra đơn xong vẫn đứng ở màn thu tiền — watcher `orderTabs` chưa từng chạy | Xem mục 13 |
| 24/08/2026 | Sửa | Khối kiểm hàng của cổng thuế không cuộn được khi đơn nhiều dòng | Bẫy `min-height: auto` của flex — xem mục 19 |

---

## 15. Hộp thoại dùng chung: đổi tông bằng `--pos-accent`

Các hộp thoại dùng chung với màn máy bàn (chia tiền, QR, kiểm giỏ, hoá đơn) tô
nút bằng class `.bg-cyan-500`, mà đầu `pos-layout-tailwind.php` có luật:

```css
.bg-cyan-500, .bg-cyan-600 { background-color: var(--pos-accent) !important; }
```

`--pos-accent` mặc định `#2B5BA8` — xanh navy, lệch hẳn `#0B63CE` của luồng này,
nên nút trong hộp thoại nhìn như của một phần mềm khác.

Không đi đè từng nút. Trỏ đúng **một** biến:

```css
body.pos-theme-mobile-v2 { --pos-accent: var(--m-primary); }
```

Kéo theo: **bộ token phải khai ở `<body>`, không phải ở khung**. Hộp thoại dùng
chung được in ở gốc trang, nằm ngoài `.pos-mobile-v2` — token khai trong khung
thì chúng không với tới.

---

## 16. Bàn phím ảo che mất ô đang gõ

Khung của luồng này là `position: fixed; inset: 0`, nên nó bám theo **khung
trang** — mà khung trang KHÔNG co lại khi bàn phím bật lên. Nửa dưới ứng dụng
nằm dưới bàn phím, ô đang gõ khuất hẳn.

Xử lý ở `mobileBindKeyboard()` trong `pos-mobile-flow.js`, ba việc:

1. **Co khung theo `visualViewport`** — phần màn thật sự còn nhìn thấy. Bù cả
   `offsetTop`: trên iOS khung nhìn trượt lên còn khung trang đứng yên.
2. **Kéo ô đang gõ vào giữa tầm nhìn** (`focusin` → `scrollIntoView`), chờ 300ms
   cho bàn phím trượt xong. Chỉ co khung là chưa đủ — ô có thể đang nằm ngoài
   vùng cuộn.
3. **Thu gọn dải tiền** khi bàn phím mở (class `is-keyboard`): giấu phần chi
   tiết, GIỮ số tổng và nút chốt. Giấu nút chốt thì gõ xong lại phải tắt bàn
   phím mới bấm được.
4. **Cuộn màn là đóng bàn phím.** Gõ xong, muốn xem lại giỏ thì phản xạ là vuốt
   màn — không đóng thì nửa dưới vẫn bị che và phải mò chạm vào khoảng trống nào
   đó mới thoát ra. Ba chốt để không đóng nhầm: ngón bắt đầu trong chính ô đang
   gõ (đang bôi đen chữ), vừa focus chưa quá 600ms (chính `scrollIntoView` ở
   bước 2 đang chạy), và ngón phải đi hơn 24px. Chỉ đóng `INPUT`/`TEXTAREA` —
   `SELECT` mở bảng chọn của hệ điều hành, đóng nó là huỷ luôn lựa chọn.

---

## 17. Dải báo không được che điều hướng

Dải báo ("Đã thêm …") là toast của Bootstrap, ghim ở **góc trên bên phải**. Trên
máy bàn góc đó trống; trên điện thoại nó đè đúng lên nút ← và nút hành động của
đầu màn — thêm một món xong là mất đường quay lại trong 3 giây.

Đẩy xuống ngay dưới đầu màn: nó che **nội dung** — thứ đọc lại được — thay vì
che **điều hướng**.

Chỗ này phải dùng `!important`: Bootstrap sinh các lớp tiện ích (`.top-0`,
`.end-0`, `.p-3`) **kèm sẵn `!important`**, không có cách nào thắng bằng độ ưu
tiên.

### `!important` trong `css.php` — bốn chỗ, và lý do từng chỗ

| Chỗ | Vì sao không thể tránh |
|---|---|
| `.m-btn[disabled]` | Phải thắng các biến thể `--primary/--success/--danger` khai sau nó |
| Dải báo (toast) | Lớp tiện ích Bootstrap đã mang sẵn `!important` |
| Khung trái của cổng thuế | Đè `style="width:420px"` viết thẳng trên thẻ — style nội tuyến chỉ `!important` mới thắng |
| Ẩn hộp thu tiền cũ | Alpine đặt `display` bằng style nội tuyến |

Ba chỗ dưới đều là **đè style nội tuyến hoặc đè `!important` có sẵn** — đúng hai
trường hợp mà độ ưu tiên không giải quyết được. Ngoài bốn chỗ đó, luật ở mục 14
vẫn giữ: tìm luật đang thắng rồi loại trừ tại gốc, đừng thêm `!important`.

---

## 13. Cạm bẫy: trang này chạy Alpine **2.8.2**, không phải Alpine 3

Đây là thứ phải biết trước khi sửa bất cứ gì trong luồng này.

**`x-init` trên thẻ con KHÔNG chạy.** Alpine 2 chỉ đọc `x-init` từ đúng thẻ mang
`x-data`; `init` không nằm trong danh sách chỉ thị mà nó quét trên các thẻ khác
(`on|bind|data|text|html|model|if|for|show|cloak|transition|ref|spread`). Viết
`x-init` trên một thẻ con là **chết lặng**: không chạy, không lỗi, không dấu vết.

Bản đầu của luồng này đặt `x-init="mobileFlowInit()"` trên thẻ vỏ — nên không có
gì khởi động: không nhớ màn đang đứng, màn tổng quan toàn số 0, và ra đơn xong
không tự về màn bán hàng. Nay gọi từ `x-init` của thẻ gốc.

*(Trong `pos-layout-tailwind.php` còn vài lời gọi `x-init` trên thẻ con —
`initCompactSearchColumns()`, `initCompactExcelColumns()`, `initPaymentCardPrefs()`
— chúng cũng đang chết lặng như vậy. Chưa đụng tới trong đợt này.)*

**Một biểu thức ném lỗi làm ĐỨNG CẢ LƯỢT cập nhật DOM.** Alpine 2 duyệt cây một
lượt cho mỗi lần dữ liệu đổi; gặp lỗi ở giữa là dừng, mọi thẻ phía sau giữ
nguyên giá trị cũ. Nhìn ra ngoài đúng như "màn bị treo, bấm gì cũng không đổi".
Nên biểu thức trong template phải **ngắn và không thể ném lỗi** — dài hơn một
lời gọi hàm thì đưa vào `pos-mobile-flow.js`.

**`$watch` chỉ nổ khi khoá ĐƯỢC GÁN Ở GỐC dữ liệu.** Đây là bẫy đắt nhất trong
mục này, vì nó im lặng hoàn toàn.

Alpine 2 tra `watchers[<khoá vừa gán>]` trên **object vừa bị gán**, không lần
theo đường dẫn. Nên:

```js
this.$watch('orderTabs', cb)   // KHÔNG chạy khi clearCart() gán tab.cart = []
```

`clearCart()` gán khoá `cart` trên object *tab*, chứ không gán `orderTabs` ở
gốc → Alpine tra `watchers['cart']`, không thấy, bỏ qua. Không lỗi, không log.
Bản đầu của luồng này dùng đúng cách đó để biết "đơn đã xong" — và nó chưa từng
chạy một lần nào.

Muốn biết giỏ đổi thì **bắt một khoá thật sự được gán ở gốc** (`lastOrderInfo`,
`showReceiptModal`) rồi tự kiểm tra lại tình trạng giỏ.

Tham số thứ ba `{ deep: true }` cũng bị **bỏ qua** — Alpine 2 chỉ nhận hai tham
số. `pos-persistence.js` có một `$watch('orderTabs', cb, { deep: true })` như
vậy; giỏ vẫn được lưu vì mọi chỗ đổi giỏ đều gọi thẳng `queueCartStateSave()`,
nhưng đừng tin vào cái watcher đó.

---

## 14. Cạm bẫy: CSS cũ nhắm thẳng vào thẻ, không qua class

`assets/css/pos-tailwind.css` có một luật dưới `@media (max-width: 1024px)`:

```css
button:not(.w-6):not(.w-5), .btn { min-height: 20px; }
```

Nó nhắm vào **thẻ** `button` nên độ ưu tiên (0,2,1) — cao hơn mọi class đơn.
`.m-btn { min-height: 52px }` viết sau vẫn bị gạch, và mọi nút của luồng này
tụt xuống bằng đúng chiều cao chữ. Nhìn ra ngoài là "nút bé tí, sửa CSS không
ăn"; mở DevTools mới thấy dòng bị gạch ngang.

Đã loại trừ bằng class ở `<body>`:

```css
body:not(.pos-theme-mobile-v2) button:not(.w-6):not(.w-5), … { min-height: 20px; }
```

**Bài học cho lần sau:** sửa CSS của luồng này mà "không ăn" thì đừng thêm
`!important` — mở DevTools xem luật nào đang thắng, rồi loại trừ nó tại gốc
bằng `body:not(.pos-theme-mobile-v2)`. Cách đó giữ nguyên màn cũ, và không để
lại một chuỗi `!important` mà đời sau không ai dám gỡ.

---

## 12. Bật lên xem

**Mặc định đã BẬT.** Mở màn POS bằng điện thoại hoặc máy tính bảng
(bề ngang < 1024px) là vào thẳng luồng mới; máy bàn không đổi gì.

```
Xem thử trên máy tính:
    <URL màn POS>?shop_theme=dien_thoai_v2

Tắt cho một shop, quay về bản cũ ngay (không cần deploy):
    update_option('tgs_pos_mobile_v2', 0);

Tắt cho tất cả:
    add_filter('tgs_pos_mobile_v2_enabled', '__return_false');
```

Lần đầu một máy mở màn POS, cookie `tgs_pos_ux` chưa có nên PHP coi như máy bàn
và dựng màn PC, rồi JS đo bề ngang, ghi cookie và **tải lại**. Nên lần mở đầu
tiên thấy màn cũ loé một nhịp là đúng — từ lần sau vào thẳng.

---

## 18. Cổng thuế trên khổ hẹp

Vẫn là hộp thoại `viettelItemReview` dùng chung với máy bàn — **một bộ luật
chặn duy nhất**, không dựng bản thứ hai. Chỉ bày lại:

**Đầu hộp dựng RIÊNG, không bày lại cái của máy bàn.** Đầu hộp máy bàn nhét bốn
thứ vào một hàng ngang — icon, tiêu đề, mã đơn, nhắc phím tắt, chip "thời gian
thực" — rồi tô trắng hết trên nền xanh chuyển sắc. Bóp xuống 390px thì phải vừa
đổi nền, vừa đổi màu từng lớp chữ, vừa giấu bớt hai khối.

Đã thử làm đúng như vậy bằng CSS, và kết quả là **mã đơn trắng trên nền trắng**
— biến mất mà nhìn thì không hiểu vì sao. Bảy dòng markup riêng
(`.pos-tax-review__head-m`, chỉ in cho luồng này) đổi lấy việc không phải đoán
nữa; đầu hộp máy bàn ẩn hẳn bằng CSS.

**Bài học:** bày lại một khối bằng CSS chỉ đáng làm khi khối đó có cấu trúc đơn
giản. Khối càng nhiều lớp chữ chồng nhau thì càng nên dựng riêng — chi phí bằng
nhau mà một bên thì chắc chắn.

**Tờ hoá đơn mở thành TẤM PHỦ TOÀN MÀN.** Nó dựng theo khổ giấy A4 — rộng hơn
màn, và dài hơn phần màn còn lại sau khi trừ đầu hộp với dải nút. Mở tại chỗ thì
phải cuộn nó trong một khung cao chừng ba dòng, vừa cuộn vừa đoán mình đang ở
đâu trong tờ hoá đơn.

Bấm "Xem chi tiết" → phủ kín màn, cuộn được **cả dọc lẫn ngang**, đọc xong bấm
Đóng. Cùng **một thẻ** đóng hai vai (`.is-collapsed` / `.is-sheet`), không dựng
bản thứ hai để rồi hai bản lệch nhau; dải bấm dùng `position: sticky` nên lúc
gấp là một hàng trong luồng, lúc mở là thanh tiêu đề của tấm phủ.

Tấm phủ đặt `z-index: 1080`, cao hơn `1075` của chính hộp cổng thuế — cố ý: đang
đọc hoá đơn thì không bấm "Gửi thuế & in bill" được.

Bỏ cách cũ "ít dòng thì mở sẵn tại chỗ": tờ hoá đơn một dòng vẫn là khổ A4, mở
sẵn cũng không đọc nổi. Một cách bày cho mọi đơn thì người dùng chỉ phải học một
lần.

**Vùng cuộn là chính khối kiểm hàng**, không phải cả trang: đầu hộp và dải nút
đáy đứng yên, người bán cuộn ở giữa. Khối đó phải khai `background` — hai khung
con chỉ cao bằng nội dung, phần cột còn thừa không có nền nào và lớp phủ đen của
hộp thoại lộ ra thành một mảng đen. Hộp này cũng không bo góc: nó chiếm trọn
màn, bo góc là cắt bốn góc để lộ lớp phủ.

**Cờ mở/gấp chỉ in ra cho luồng màn chạm.** In `mobileTaxSheetOpen` ra cả màn
máy bàn — nơi `pos-mobile-flow.js` không được nạp — là mỗi lần dữ liệu đổi lại
ném lỗi, và Alpine 2 dừng cả lượt cập nhật DOM (mục 13).

**Không đặt `<template x-if>` bên trong `<svg>`.** Alpine dựng x-if bằng
`document.importNode` rồi chèn thẻ sinh ra làm anh em của `<template>`; trong
không gian tên SVG thì `<template>` không hợp lệ — trình duyệt nuốt luôn, không
vẽ gì và cũng không báo lỗi. Đổi icon thì dùng hai thẻ `<svg>` riêng với
`x-show`.

---

## 19. Bẫy flex: `min-height: auto` làm khung phình vượt màn

Triệu chứng: cổng thuế mở ra, đơn **ít dòng thì cuộn bình thường**, đơn **nhiều
dòng thì không vuốt được** và phần cuối bị cắt cụt. Sửa `overflow` bao nhiêu lần
cũng không ăn.

Nguyên nhân không nằm ở khối cuộn mà ở **khung cha**:

```
.fixed.inset-0.flex.flex-col          ← cột, cao bằng màn
   .pos-tax-review__shell (h-full)    ← flex item
      đầu hộp / khối kiểm hàng / dải nút
```

Flex item mặc định mang `min-height: auto` — **không co nhỏ hơn nội dung của
chính nó**. Cái `height: 100%` viết trên thẻ bị luật đó kẹp lại: nội dung dài
hơn màn thì khung **phình to vượt màn**. Khung đã phình thì khối kiểm hàng bên
trong không bao giờ bị bó lại, `overflow-y: auto` của nó chẳng có gì để cuộn, và
phần thừa bị thẻ `position: fixed` bên ngoài cắt cụt.

Chữa bằng `min-height: 0` trên khung cha — **và nếu vẫn phình thì bỏ hẳn khung
đó khỏi dòng flex**:

```css
position: absolute; top: 0; right: 0; bottom: 0; left: 0; height: auto;
```

Chiều cao lúc đó do **bốn cạnh** quyết, không còn luật `min-height: auto` nào áp
vào. Đây đúng là khuôn `.m-screen` của các màn bán hàng — dùng lại khuôn đã chạy
thay vì tự nghĩ khuôn mới.

**Vì sao các màn bán hàng không dính:** khung của chúng là
`position: absolute; inset: 0` — không phải flex item, nên không có luật
`min-height: auto` nào áp vào. Đó cũng là cách phân biệt nhanh: **giỏ hàng cuộn
được mà chỗ kia không** thì lỗi nằm ở chuỗi flex, không phải ở trình duyệt hay
chế độ giả lập.

**Cách kiểm trong 10 giây** (mở DevTools lúc hộp đang hiện):

```js
var e = document.querySelector('.pos-tax-review__panes');
console.log(getComputedStyle(e).overflowY, e.clientHeight, e.scrollHeight);
```

- `overflowY` khác `auto` → CSS không ăn, đi tìm luật nào đang thắng (mục 14).
- `clientHeight` ≈ `scrollHeight` → khối cuộn đang cao bằng nội dung, tức là
  **cha nó phình ra** — đúng ca này.

---

## 20. `touch-action` — lỗi trông y hệt lỗi bố cục

Triệu chứng: một khối có `overflow-y: auto`, chiều cao đúng, nội dung tràn rõ
ràng — **mà vuốt không ăn trên máy thật**. Sửa `overflow`, `min-height`,
`position` bốn lần đều không đổi gì.

Nguyên nhân nằm ở đầu `pos-layout-tailwind.php`:

```css
#pos-tailwind-app { touch-action: pan-y; }          /* siết cả cây con */
.overflow-y-auto, input, textarea { touch-action: auto; }   /* cửa thoát */
```

Luật thứ nhất siết cử chỉ chạm cho **toàn bộ cây con**. Luật thứ hai là cửa
thoát, và nó mở theo **tên class**, không theo thuộc tính CSS thật.

`.pos-tax-review__panes` mang class Tailwind `overflow-hidden`, không phải
`overflow-y-auto` — nên dù CSS của ta đặt `overflow-y: auto` cho nó, nó **không
bao giờ đi qua cửa thoát**. Trình duyệt nhận ngón tay rồi không cho cuộn.

**Cách nhận ra:** bố cục đúng (dải nút ghim đáy, nội dung bị cắt đúng chỗ) mà
vẫn không vuốt được → đừng sửa kích thước nữa, đi kiểm `touch-action`.

**Nhưng `touch-action` chỉ là NỬA câu chuyện.** Nguyên nhân còn lại nặng hơn:

```
.overflow-hidden { overflow: hidden !important; }     ← core.css (bộ tiện ích Bootstrap)
```

Trang nạp CẢ Tailwind lẫn một bộ tiện ích Bootstrap, và bộ sau khai
`.overflow-hidden` **kèm `!important`**. Thẻ `.pos-tax-review__panes` mang class
đó, nên `overflow-y: auto` của ta bị gạch ngang — bố cục đúng, chiều cao đúng,
`touch-action` đúng, mà khối vẫn **không phải là khối cuộn**.

Phải khai `overflow-y: auto !important` rồi dựa vào độ ưu tiên cao hơn
(`body.pos-theme-mobile-v2 .pos-tax-review__panes` = 0,2,0 so với `.overflow-hidden`
= 0,1,0) để phân thắng bại.

**Cách chữa:** khai thẳng `touch-action: auto` trên khối cuộn. Đừng thêm class
`overflow-y-auto` để lách — class là thứ sẽ bị xoá lúc ai đó dọn Tailwind, còn
một dòng CSS có chú thích thì nói rõ vì sao nó tồn tại.

Với tấm phủ tờ hoá đơn thì dùng `auto` thay vì `pan-x pan-y`: nó mở luôn cả
chụm ngón để phóng to — cách đọc tự nhiên nhất cho một tờ A4 trên màn 6 inch.

### Bài học chung: sửa CSS mà "không ăn" thì MỞ DEVTOOLS TRƯỚC

Lỗi này ngốn năm vòng sửa. Bốn vòng đầu tôi đoán bằng cách đọc code, và cả bốn
đều sai — vì cả `touch-action` lẫn `!important` đều **không nhìn thấy được**
trong file mình đang sửa; chúng nằm ở stylesheet khác.

Ảnh chụp bảng **Kiểu** của DevTools (thấy dòng bị gạch ngang và tên file thắng
cuộc) chỉ ra thủ phạm trong mười giây. Lần sau: sửa hai lần không ăn thì dừng
đoán, mở DevTools.

---

## 21. Cuộn khựng khi vuốt LÊN — do chính mình ghi bố cục giữa lúc cuộn

Triệu chứng: trên máy thật, cuộn **xuống** mượt, cuộn **lên** khựng từng nhịp;
máy mạnh cũng bị; trên trình giả lập ở máy tính thì không thấy.

Nguyên nhân: đoạn co khung theo bàn phím (`mobileBindKeyboard`) ghi
`style.height` và `style.top` **mỗi lần `visualViewport` bắn sự kiện** — mà trên
điện thoại nó bắn liên tục trong lúc cuộn, vì thanh địa chỉ của trình duyệt
trượt ra trượt vào theo. Mỗi lần ghi là một lần bắt trình duyệt tính lại bố cục
của một thẻ phủ kín màn, ngay giữa lúc đang cuộn.

Bất đối xứng là vì: cuộn **xuống** thì thanh địa chỉ ẩn một lần rồi thôi; cuộn
**lên** thì nó hiện lại dần, bắn ra một tràng sự kiện.

**Chữa:** bàn phím đóng thì thoát ngay, không ghi thuộc tính nào, và trả thẻ về
đúng `inset: 0` của CSS. Cuộn bình thường không còn dính một dòng JS nào. Thêm:
gom về một lần mỗi khung hình bằng `requestAnimationFrame`, so giá trị trước khi
gán, và nâng ngưỡng nhận diện bàn phím lên 150px (thanh địa chỉ chỉ 50–120px).

**Bài học:** máy giả lập ở máy tính KHÔNG có thanh địa chỉ trượt, nên loại lỗi
này chỉ lộ trên máy thật. Nghe "khựng khựng" thì đi tìm chỗ nào đang ghi vào bố
cục trong lúc cuộn, đừng nghĩ tới cấu hình máy.

### Nguyên nhân thứ hai, nặng hơn: listener `touchmove` KHÔNG passive

Sửa chỗ trên mới đỡ được một phần. Phần còn lại nằm ở `pos-ui.js`, và nó có từ
trước luồng màn chạm — nên **mọi trang đều dính**:

```js
document.addEventListener("touchmove", preventPullToRefresh, { passive: false });
document.addEventListener("touchmove", chanVuotMepTrai,      { passive: false });
```

`{ passive: false }` nghĩa là **mỗi lần ngón tay nhúc nhích**, trình duyệt phải
chạy hàm JS rồi ĐỢI xem nó có gọi `preventDefault()` không mới được cuộn. Cả
trang mất đường cuộn nhanh trên luồng đồ hoạ. Hai hàm đó lại còn nặng: mỗi sự
kiện gọi `closest()` với sáu bộ chọn cộng `window.getSelection()`.

Chrome đã kêu thẳng trong console — dòng này nằm ngay trong ảnh chụp lúc truy
lỗi mà suýt bị bỏ qua vì tưởng là cảnh báo vặt:

```
[Violation] Handling of 'touchstart' input event was delayed for 214 ms
due to main thread being busy. Consider marking event handler as 'passive'
```

Và nó **lệch một bên**: `preventDefault()` chỉ chạy khi đang ở đỉnh trang và
ngón tay kéo XUỐNG — đúng lúc người dùng cuộn ngược lên.

**Thay bằng một dòng CSS**, trình duyệt tự lo, không tốn sự kiện nào:

```css
body { overscroll-behavior: contain; }   /* -y chặn tải lại, -x chặn vuốt quay lại */
```

**Luật cho về sau:** đừng gắn `touchstart`/`touchmove`/`wheel` lên `document`
với `passive: false`. Muốn chặn một cử chỉ của trình duyệt thì tìm thuộc tính
CSS tương ứng trước (`overscroll-behavior`, `touch-action`).

---

## 22. Các trang con (Đơn hàng, Kiểm tra gửi thuế, Sổ kho, Báo cáo…)

Những trang này **không** thuộc luồng màn chạm bản 2. Chúng là trang WordPress
riêng, mở trong iframe, dùng chung `templates/front/partials/pos-layout-common.php`
và tự phát `<body class="pos-ui-v2">` — nên `body.pos-theme-mobile-v2` không với
tới. Phải bắt bằng `@media`.

### Cơ chế: bảng → thẻ

Đã có sẵn `assets/css/pos-mobile-subpage.css`: dưới 700px, bảng mang class
`.pos-mobile-cards` thì mỗi dòng thành một thẻ, mỗi ô thành một hàng
"NHÃN — giá trị". Nhãn lấy từ `data-col` trên `<td>`.

Vấn đề: `data-col` phải do JS của **từng trang** tự gắn, nên chỉ đúng một trang
(Tổng quan) dùng được. Các trang còn lại vẫn là bảng mười mấy cột bóp vào 390px.

**Cách làm:** `assets/js/pos-mobile-subpage.js` gắn `data-col` **tự động**, lấy
nhãn từ chính hàng tiêu đề của bảng. Một file cho mọi trang, và trang thêm sau
cũng tự có — thay vì sửa JS từng trang rồi trang nào quên thì trang đó hỏng.

Mấy điểm phải cẩn thận, đã xử lý trong file:

- `<thead>` thường có HAI hàng (hàng chữ + hàng ô lọc). Phải lấy đúng hàng chữ;
  vớ phải hàng lọc thì mọi nhãn đều rỗng.
- Nhãn tính theo **chỉ số cột thật**, đã nhân ra theo `colspan`.
- Ô `colspan` (tiêu đề nhóm, dòng "chưa có dữ liệu") **không** gắn nhãn.
- Ô nào trang tự khai `data-col` rồi thì giữ nguyên — nhãn tự đặt sát nghĩa hơn.
- Bảng dựng lại mỗi lần lọc/đổi trang, nên có `MutationObserver` gắn lại, gom về
  một lần mỗi khung hình.
- Tắt cho một bảng: `<table data-mobile-cards="off">`.

### Trang nào tô bảng bằng bộ chọn có ID thì phải tự gỡ

Lớp điện thoại dùng chung có độ ưu tiên `(0,2,1)`. Trang nào tô bảng của mình
bằng bộ chọn có ID — ví dụ `#tgs-pos-viettel-tax-page .pos-viettel-table td` —
là `(1,1,1)`, **CSS chung không đè nổi**. Phải gỡ ngay trong `@media` của chính
trang đó.

Bốn thứ hay phải gỡ, và triệu chứng của từng thứ:

| Luật của trang | Nhìn ra ngoài thành |
|---|---|
| `tbody tr { height: 39px }` | Chữ chồng chữ — hàng không cao lên được để chứa 7 dòng xếp dọc |
| `td { white-space: nowrap }` | Chữ tràn ra khỏi thẻ, không xuống dòng |
| `td:last-child { position: sticky; right: 0 }` | Cột Thao tác ghim mép phải, đè lên mọi hàng |
| `table { width: 1374px }` | Thẻ nào cũng rộng hơn màn, vẫn phải vuốt ngang |

Xem `templates/front/pos-viettel-tax.php` làm mẫu.

### Ô tìm nhanh

Bày thành thẻ thì hàng lọc theo cột bị giấu (bảy ô lọc trên 390px thì mỗi ô rộng
chừng 40px). Mà đây đúng là chỗ người ta mở ra để **tra cứu** — nên
`attachSearch()` chèn một ô tìm chung phía trên bảng, lọc theo **toàn bộ chữ của
dòng**: gõ mã đơn, tên khách hay số tiền đều ra, không cần biết cột nào.

### Cột "Bán tiếp" — bỏ trên điện thoại

Nó mở lại màn bán hàng với khách của đơn cũ. Ở máy quầy thì tiện; trên điện
thoại các trang này mở trong lớp phủ **chồng lên** màn bán hàng — bấm là vừa
đóng lớp phủ vừa đổi giỏ, hai việc cùng lúc mà người bấm không thấy trước được.
