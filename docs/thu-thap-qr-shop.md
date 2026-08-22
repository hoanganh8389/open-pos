# THU THẬP QR NHẬN TIỀN CỦA SHOP

> **Mã nguồn:** `includes/class-tgs-pos-qr-config.php`
> **Mục đích:** gom đủ mã QR + số tài khoản của các shop để nhập vào phần mềm kết nối VietQR.

---

## 1. BA LỐI VÀO

| Lối vào | Ai dùng | Ở đâu |
|---|---|---|
| **Modal trên giao diện POS** ⭐ | Nhân viên / quản lý shop | `/pos` → menu **Thiết lập → Cấu hình QR** |
| Trang trong wp-admin | Quản lý shop, hoặc admin sửa hộ | Website shop → **POS → Cấu hình QR** |
| **QR các shop** (tổng hợp) | Bộ phận triển khai (super admin) | **Network Admin → Cài đặt → QR các shop**, hoặc site gốc → **POS → QR các shop** |

Lối chính là **modal trên giao diện POS**, vì nhân viên shop làm việc cả ngày ở đó và gần như
không vào wp-admin. Trang wp-admin giữ lại cho admin thao tác hộ.

Super admin có toàn quyền nên vào website shop nào cũng dùng được cả hai lối.
Shop đổi QR về sau vẫn vào đúng chỗ cũ, chọn ảnh mới rồi bấm Gửi lại — không có luồng riêng.

### Bắt buộc những gì

| Bắt buộc | Không bắt buộc |
|---|---|
| **Ảnh mã QR** đang dán tại quầy | Ngân hàng, số tài khoản, tên chủ TK |
| **Ảnh phiếu bán hàng** (chụp nét phần đầu phiếu) | Tên shop / địa chỉ / SĐT in trên phiếu |
| Họ tên người điền | Ghi chú, mong muốn thêm |
| Số điện thoại người điền | |
| Chức vụ tại cửa hàng | |
| **Tích ô cam kết** thông tin là đúng | |

Ảnh phiếu bán hàng dùng để đọc **tên cửa hàng, địa chỉ, số điện thoại in ở đầu bill** — ba thứ này
cần cho phần mềm mới. Shop nào tự gõ được thì điền giúp vào các ô "trên phiếu" cho nhanh, không thì
bộ phận triển khai tự đọc từ ảnh.

Ô cam kết là bắt buộc ở **cả JS lẫn PHP** — không tích thì máy chủ trả lỗi, không chỉ chặn ở giao
diện. Lúc lưu ghi mốc `confirmed_at` để sau còn biết ai đã xác nhận, vào lúc nào.

Không hỏi shop loại QR động hay tĩnh: hỏi thì nhân viên đoán bừa, mà QR dán tại quầy thực tế đều là
QR tĩnh. Hệ thống tự ghi `qr_type = 'static'`.

**Nộp thiếu thì lần sau chỉ bắt bổ sung đúng phần thiếu.** `missing_items()` trả về danh sách những
thứ còn thiếu; modal in thẳng ra thành các nhãn đỏ. Ảnh đã gửi lần trước được giữ nguyên, shop không
phải chụp lại từ đầu.

### Modal nhắc nhở tự bật

Mở trang `/pos` mà shop **chưa gửi ảnh QR** thì modal tự hiện sau ~0.7 giây, nhắc tải ảnh QR đang dán
tại quầy cho khách quét. Đóng được bằng nút X, nút "Để sau", phím Esc hoặc bấm ra nền.

> **Chưa gửi ảnh vẫn bán hàng được.** Đã có giai đoạn modal khoá cứng cho tới khi gửi đủ ảnh QR và
> ảnh phiếu. Bỏ vì cái giá quá lớn: shop chưa kịp chụp ảnh là cả cửa hàng dừng bán, trong khi việc
> thu ảnh chậm vài hôm không ảnh hưởng gì tới doanh thu. Nay chỉ còn là lời nhắc.

- **Hỏi lại MỖI LẦN mở trang**, kể cả vừa bấm "Để sau" xong. Cố ý làm lời nhắc lì như vậy để mọi
  nhân viên trong ca đều biết có việc này. Bấm đóng chỉ để làm tiếp việc đang dở, không phải để tắt
  hẳn lời nhắc. **Không lưu trạng thái "đã đóng" ở bất kỳ đâu** — đừng thêm lại `sessionStorage`.
- **Đã gửi ảnh rồi thì không bao giờ tự bật** (`TGS_POS_QR_Config::is_configured()` — xét riêng
  **ảnh**, không xét số tài khoản: shop mới điền mỗi số TK thì vẫn phải nhắc tiếp).
- Chỉ tự bật ở `/pos`. Các trang POS khác vẫn mở modal được từ menu nhưng không tự bật, để không cắt
  ngang khi nhân viên đang làm việc khác.
- Thêm `?tgs_qr=1` vào địa chỉ để **ép modal hiện ra** kể cả khi shop đã gửi ảnh rồi.
- Chỉ tự bật ở trang bán hàng chính, các trang POS khác vẫn mở được từ menu nhưng không tự bật.

### Vì sao là modal chứ không phải một trang POS riêng

Các trang POS (`pos-settings`, `pos-training`…) là **bài viết WordPress** được tạo trong
`Tmdpos_Init::tmdpos_add_pos_screen()`, chạy ở hook `admin_init`. Shop không vào wp-admin thì trang
đó **không bao giờ được tạo** trên site của họ. Việc này phải chạy được ngay trên toàn bộ shop trong
tuần triển khai, nên modal — không phụ thuộc vào việc tạo trang — là lựa chọn an toàn.

Mục menu dùng `url = '#tgs-qr-config'` (hằng `TGS_POS_QR_Frontend::MENU_SENTINEL`). JS bắt cú bấm ở
tầng document giai đoạn **capture** để chặn trước bộ xử lý mở iframe của menu thu gọn. Nhờ vậy không
phải sửa vòng lặp render menu, và mục này chạy giống nhau ở cả menu trên cùng lẫn sidebar bên trái.

> Modal chỉ được in ra ở các trang trong `TGS_POS_QR_Frontend::is_pos_screen()`. Danh sách này phải
> **giữ khớp** với `$pos_pages` trong `Tmdpos_Init::front_style_script()` — thiếu trang nào thì ở
> trang đó bấm vào mục menu sẽ không ra gì.

---

## 2. DỮ LIỆU NẰM Ở ĐÂU

**Bản gốc — option của từng site:** `tgs_pos_qr_config`

```
qr_image_url, qr_attachment_id, qr_type      ← qr_type luôn 'static', không hỏi shop nữa
bill_image_url, bill_attachment_id           ← ảnh phiếu bán hàng
bill_shop_name, bill_address, bill_phone     ← thông tin in trên phiếu (shop tự gõ, không bắt buộc)
bank_bin, bank_code, bank_name
account_number, account_holder
submitter_name, submitter_role, contact_phone ← người điền phiếu (bắt buộc)
confirmed_at                                  ← lúc tick ô cam kết
shop_note
submitted_by, submitted_by_name, submitted_at, submit_count
```

Cả hai ảnh đi vào **thư viện media của chính site đó**, nên đường dẫn ảnh nằm trên tên miền của shop.

**Bản tổng hợp — bảng global:** `wp_global_shop_qr` (1 dòng = 1 shop, khoá theo `blog_id`)

Vì sao phải có bảng này: option là của từng site, muốn dựng bảng 650 shop mà đọc thẳng option thì
phải `switch_to_blog` 650 lần cho mỗi lần mở trang. Nên mỗi lần shop bấm Lưu, dữ liệu được nhân bản
sang bảng global; trang tổng hợp chỉ đọc bằng **1 câu truy vấn**.

Bảng global giữ thêm phần của quản trị, shop không thấy và không sửa được:

```
admin_status (pending | approved | rejected), admin_note,
reviewed_by, reviewed_by_name, reviewed_at
```

**Option vẫn là bản gốc.** Nút **Quét lại toàn hệ thống** đọc lại option của từng site để dựng lại
bảng global — dùng khi nghi bảng tổng hợp lệch so với thực tế (ví dụ vừa khôi phục dữ liệu).
Quét chạy theo lô 50 site mỗi lượt vì 650 site trong một request là chắc chắn hết giờ chờ.

---

## 3. TRẠNG THÁI TRÊN TRANG TỔNG HỢP

| Trạng thái | Nghĩa |
|---|---|
| **Chưa gửi** (nền đỏ) | Shop chưa nhập gì. Đây là danh sách cần đi đòi. |
| **Thiếu ảnh QR** / **Thiếu ảnh phiếu** | Nộp được một nửa — chưa đủ để duyệt. |
| **Chờ duyệt** | Đã đủ 2 ảnh, quản trị chưa xem. |
| **Đã đồng ý** | Quản trị đã xác nhận dùng được. |
| **Yêu cầu gửi lại** | Ảnh mờ / sai thông tin — ghi lý do vào ô ghi chú quản trị. |

**Shop sửa lại thông tin thì trạng thái tự quay về Chờ duyệt**, kể cả đã đồng ý trước đó — vì bản
đã duyệt không còn là bản đang lưu nữa.

Sáu thẻ số liệu ở đầu trang bấm được để lọc: *Tổng số / Đã gửi đủ 2 ảnh / Thiếu ảnh QR / Thiếu ảnh
phiếu / Chưa gửi gì / Đã đồng ý*. Bấm vào số tài khoản, SĐT là sao chép luôn — thao tác này lặp lại
hàng trăm lần khi nhập sang phần mềm VietQR.

---

## 4. QUYỀN

| Việc | Điều kiện |
|---|---|
| Gửi ảnh QR / phiếu (phía shop) | **Chỉ cần đăng nhập** — `TGS_POS_QR_Config::can_submit()` |
| Hiện menu trong wp-admin | `read` (chỉ để `add_submenu_page()` có chuỗi capability) |
| Trang tổng hợp QR các shop | `manage_network` |

### ⚠ Đừng thay `can_submit()` bằng `current_user_can()`

Trong multisite này, tài khoản nhân viên shop **hầu như không có vai trò trên site của shop**:
`usermeta wp_<id>_capabilities` trống trơn, quyền vào POS đi theo bảng riêng của
`TGS_POS_Site_Permission` chứ không theo role WordPress.

Mà `current_user_can()` với user không có vai trò trên blog hiện tại thì trả về `false` với **mọi**
capability — **kể cả `read`**. Nên hạ mức quyền xuống thấp đến đâu cũng vô ích; đây chính là lỗi làm
shop 8030 và 18010 chỉ thấy dòng "Tài khoản của bạn chỉ xem được thông tin này". Phải bỏ hẳn phép
thử theo vai trò, chỉ xét đã đăng nhập hay chưa.

Phần chặn thật nằm ở chỗ khác: phải đăng nhập, phải qua nonce, và file bị kiểm theo **nội dung**
(`wp_check_filetype_and_ext`) chứ không tin phần mở rộng — chỉ nhận JPG / PNG / WEBP / GIF, tối đa
8MB mỗi ảnh.

Muốn siết lại sau đợt triển khai thì dùng filter, đừng sửa mã nguồn:

```php
add_filter('tgs_pos_qr_can_submit', function ($ok) {
    return $ok && current_user_can('manage_options');
});
```

> Multisite còn một lớp chặn nữa ở tầng mạng: site option `upload_filetypes`. Hiện đang có
> `jpg jpeg png gif webp ...` nên đủ dùng. **`.heic` của iPhone không nằm trong danh sách** — thông
> báo lỗi đã hướng dẫn shop đổi Cài đặt > Camera > Định dạng sang "Tương thích nhất".

---

## 5. XUẤT EXCEL

Nút **Xuất Excel** trên trang tổng hợp tạo file 3 tab, tô màu theo trạng thái
(cùng tông với file feedback shop bên `tgs_htsoft_reconciliation`):

| Tab | Nội dung |
|---|---|
| **TỔNG HỢP** | Toàn bộ shop |
| **ĐÃ GỬI ĐỦ** | Shop có đủ 2 ảnh — bảng dùng để nhập vào phần mềm VietQR |
| **CÒN THIẾU** | Shop thiếu ảnh QR hoặc ảnh phiếu — danh sách đi nhắc |

File có sẵn cột **Tên shop / Địa chỉ / SĐT trên phiếu**, **Người gửi / Chức vụ / SĐT**, **Đã cam
kết**, và **hai cột link ảnh** (QR + phiếu) bấm mở được thẳng từ Excel.

Cột **BIN** là mã NAPAS của ngân hàng — thứ VietQR định danh ngân hàng, không phải tên ngân hàng.
Danh sách BIN nằm ở `TGS_POS_QR_Config::banks()`. Bảng `wp_global_bank` của `tgs_bank_manager` là
danh mục kế toán, **không có cột BIN** nên không thay thế được danh sách này.

Cột **Link ảnh QR** bấm mở được thẳng từ Excel.

Ghi chú quản trị đang gõ dở (chưa bấm Đồng ý / Gửi lại) vẫn được lấy vào file xuất, để file khớp
với cái người dùng đang nhìn trên màn hình.
