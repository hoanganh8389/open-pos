# Phiếu nội bộ trong POS

Màn hình `POS → Kho vận → Phiếu nội bộ` (`/pos-internal-transfers`).

Nơi nhân viên shop xem và duyệt hàng kho/shop khác gửi về, cũng như hàng shop
mình xuất đi. Tài liệu này ghi lại luồng dữ liệu để người sau sửa không phải đọc
ngược cả tgs_shop_management lẫn tgs-transfer-management.

---

## 1. Nhìn từ phía nhân viên shop

Chỉ có hai việc:

| Việc | Ý nghĩa | Sau khi duyệt |
|---|---|---|
| **Nhận về** (mũi tên xuống, vạch xanh ngọc bên trái thẻ) | Kho hoặc shop khác gửi hàng tới shop mình | Hàng **cộng** vào tồn kho shop |
| **Xuất đi** (mũi tên lên, vạch cam bên trái thẻ) | Shop mình trả hàng về kho / chuyển sang shop khác | Hàng **trừ** khỏi tồn kho shop |

Câu mô tả trên thẻ phiếu được sinh từ vai trò của nơi đối ứng (kho / cửa hàng /
chi nhánh / tổng công ty), nên nhân viên đọc thẳng ra việc chứ không phải suy
luận từ mã phiếu:

- `Kho gửi hàng về: Thế Giới Sữa BT (Kho)`
- `Shop khác gửi hàng về: Yên Lạc (Cửa hàng)`
- `Trả hàng về kho: Thế Giới Sữa BT (Kho)`
- `Chuyển hàng sang shop khác: Tam Dương (Cửa hàng)`

Vai trò lấy từ cấu hình phân cấp của plugin `tgs-multisite-hierarchy` (xem mục
4). Không có cấu hình thì rơi về câu chung chung "Hàng gửi về shop" / "Xuất hàng
đi", màn hình vẫn chạy.

Mỗi đơn vị còn có **mã riêng** (`2001`, `2002`…) lấy từ `wp_blogs.tgs_site_code`,
hiện ngay cạnh tên ở cả danh sách lẫn chi tiết. Đơn vị chưa đặt mã thì chỉ hiện
tên, không hiện ô trống.

### Bộ lọc

- **Hướng phiếu** có cả ở ô chọn lẫn ba ô tổng hợp phía trên. Bấm ô tổng hợp
  đang sáng lần nữa là bỏ lọc, quay về xem tất cả — không phải xóa cả bộ lọc.
- **Ngày**: bấm lịch chọn được, mà gõ tay cũng được. Cố ý không dùng
  `<input type="date">` vì khung POS tự bind flatpickr cho thẻ đó với
  `allowInput:false` — gõ không được. Ở đây tự bind flatpickr với
  `allowInput:true`. Định dạng hiển thị lấy từ **Cài đặt → Chung** của
  WordPress (`get_option('date_format')`), không tự chế trong JavaScript.
  Nếu flatpickr không tải được (CDN bị chặn) thì ô vẫn là ô chữ gõ tay bình
  thường, JS tự đọc `14/08/2026`, `14-8-2026`, `14082026`, `14/08`.
- **Ô tìm kiếm** khớp mã phiếu, mã chứng từ, tiêu đề, ghi chú, **và tên + mã kho
  / shop đối ứng** — không dấu cũng ra ("vinh tuong" → "Vĩnh Tường", "2001" →
  Vĩnh Tường). Tên đơn vị nằm ở database của blog khác nên không LIKE thẳng
  trong SQL được; cách làm là đối chiếu từ khóa với tên/mã các đơn vị đã từng
  luân chuyển với shop này (chỉ vài đơn vị) rồi lọc theo blog id.

### Không có "trạng thái hàng"

Màn hình **không đọc cột nào của `transfer_ledger`** để hiển thị. Mọi trạng thái
đều tính từ `local_ledger_approver_status`. Lý do: dữ liệu ở `transfer_ledger`
đã đi qua quá nhiều nhánh code qua nhiều đợt nên không đáng tin, mà nhìn phiếu
đã duyệt hay chưa là đủ biết hàng đã vào/ra kho hay chưa.

`transfer_ledger` vẫn **được ghi** khi duyệt/hủy (xem mục 3) để wp-admin và các
plugin cũ đọc ra đúng — chỉ là POS không đọc lại.

---

## 2. Dữ liệu thật nằm ở đâu

### 2.1 Một lần chuyển hàng = 4 phiếu + 2 dòng luân chuyển

Mỗi lần chuyển hàng giữa hai đơn vị sinh ra **hai cặp phiếu**, mỗi bên một cặp:

```
       NƠI XUẤT (blog A)                        NƠI NHẬN (blog B)
┌──────────────────────────────┐        ┌──────────────────────────────┐
│ BNB-xxxx  type = 12          │        │ MNB-xxxx  type = 13          │
│ "phiếu xuất nội bộ"  (CHA)   │        │ "phiếu nhận nội bộ"  (CHA)   │
│  └ ABN-xxxx  type = 2 (CON)  │        │  └ AMN-xxxx  type = 1 (CON)  │
│     "xuất kho tự động"       │        │     "nhập kho tự động"       │
└──────────────────────────────┘        └──────────────────────────────┘
   wp_A_transfer_ledger                    wp_B_transfer_ledger
   source_blog_id      = A                 source_blog_id      = A
   source_ledger_id    = BNB               source_ledger_id    = BNB
   destination_blog_id = B                 destination_blog_id = B
   destination_ledger_id = MNB             destination_ledger_id = MNB
```

Điểm dễ sai: **hai blog giữ hai dòng `transfer_ledger` khác nhau**,
`transfer_ledger_id` không giống nhau. Nối hai bên bằng cặp
`(source_blog_id, source_ledger_id)`, đừng nối bằng id.

### 2.2 Bảng và cột

| Bảng | Vai trò |
|---|---|
| `wp_{N}_local_ledger` | Phiếu. `local_ledger_type` 12 = xuất nội bộ, 13 = nhận nội bộ, 2 = xuất kho, 1 = nhập kho |
| `wp_{N}_local_ledger_item` | Dòng hàng. `local_ledger_id` trỏ tới **phiếu CON**, không phải phiếu cha |
| `wp_{N}_transfer_ledger` | Nối hai blog với nhau. POS chỉ dùng để biết phiếu thuộc shop nào và nơi đối ứng là ai |
| `wp_global_product_lots` | Lô hàng, dùng chung toàn hệ thống (không có prefix site) |
| `wp_global_product_name` | Danh mục sản phẩm, dùng chung toàn hệ thống |
| `wp_blogs.tgs_site_code` | Mã shop/kho (2001, 2002…) hiện cạnh tên đơn vị |

Cột `local_ledger.local_ledger_item_id` là **mảng JSON id dòng hàng**, ví dụ
`[1239,1240,1241]`. Phiếu cha và phiếu con tự động cùng trỏ tới một danh sách.

Vì vậy màn hình này luôn đọc dòng hàng bằng
`WHERE local_ledger_item_id IN (...)` lấy từ JSON của phiếu cha — chạy trên khóa
chính, không phụ thuộc dòng hàng gắn vào phiếu cha hay phiếu con.

### 2.3 Trạng thái

`local_ledger_approver_status`: `0` **hoặc NULL** chờ duyệt · `1` đã duyệt · `2`
từ chối/hủy.

⚠ Phiếu cũ để `NULL` chứ không phải `0`. Mọi câu truy vấn ở đây đều bọc
`COALESCE(local_ledger_approver_status, 0)`; thiếu nó là phiếu `NULL` biến mất
khỏi bộ lọc "Chờ duyệt" và nhân viên không bao giờ thấy để duyệt.

`transfer_ledger.transfer_status`: `0` chờ nhận · `1` đã nhận đủ · `2` từ chối
nhận. POS chỉ GHI cột này cho plugin khác đọc, bản thân nó không đọc — xem mục 1.

`wp_global_product_lots.local_product_lot_is_active`: `1` trong kho · `2` đang
trên đường · `3` hỏng/hủy · `5` chờ trả về nơi xuất.

---

## 3. Duyệt phiếu: vì sao phải duyệt cả phiếu con

**Duyệt phiếu cha (12/13) một mình thì tồn kho không nhúc nhích.** Phiếu cha chỉ
là thông tin điều chuyển; phiếu con (1/2) mới là phiếu kho thật sự làm đổi tồn.

Luồng wp-admin bắt duyệt hai bước, hai màn hình khác nhau. Ở shop thì gộp lại:
**một nút duyệt, service ghi cả hai phiếu trong cùng một transaction.**

Nút "Duyệt nhận hàng" / "Duyệt xuất hàng" làm đúng những việc sau:

1. Lô hàng (`wp_global_product_lots`)
   - Xuất đi → `is_active = 2`, ghi `source_blog_id`, `to_blog_id`, `local_exported_date`
   - Nhận về → `is_active = 1` (hoặc `3` nếu `global_product_lot_condition = 3`), ghi `local_imported_date`
2. Phiếu cha → `approver_status = 1`, `local_ledger_status = 4`
3. Phiếu con → `approver_status = 1`, `local_ledger_status = 2`
4. `transfer_ledger` của mình → nhận về: `1` (đã nhận đủ) + `accepted_at`; xuất đi: giữ `0` chờ nơi nhận xác nhận. Ghi cho các plugin cũ đọc, POS không đọc lại
5. Ngoài transaction (vì phải `switch_to_blog`):
   - Nhận về → cập nhật `transfer_status` sang blog của nơi xuất
   - Xuất đi → sinh phiếu `MNB` + `AMN` bên nơi nhận nếu chưa có

Bước 1–4 nằm trong `START TRANSACTION`. Bước 5 **cố ý** nằm ngoài: transaction
MySQL chỉ bao được kết nối hiện tại, không bao chéo blog. Hỏng bước 5 cũng không
lật lại việc duyệt — hàng đã ra/vào kho rồi — mà trả về `warnings` cho người
dùng đọc.

### Trạng thái gộp hiển thị trên thẻ

| Trạng thái | Điều kiện | Làm được gì |
|---|---|---|
| **Chờ duyệt** | cha = 0 | Duyệt / Hủy |
| **Đã duyệt** | cha = 1, con = 1 | Chỉ xem |
| **Duyệt chưa xong** | cha = 1, con = 0 | "Duyệt nốt phiếu kho" |
| **Lệch phiếu kho** | cha = 1, con = 2 | Chỉ xem, phải báo quản lý |
| **Đã hủy** | cha = 2 | Chỉ xem |

Trạng thái "Duyệt chưa xong" tồn tại để lộ ra phiếu cũ đã duyệt bằng luồng
wp-admin nhưng bỏ sót phiếu con — nhìn báo cáo thì thấy đã duyệt, mà tồn kho lại
không có hàng.

### Hủy phiếu

Chỉ hủy được khi **chưa duyệt**. Đã duyệt rồi thì hàng đã vào/ra tồn kho, muốn
sửa phải dùng phiếu điều chỉnh — POS chặn để nhân viên không tự ý đảo tồn.

Hủy sẽ: cha + con → `approver_status = 2`, `transfer_status = 2` ở cả hai blog,
lô hàng về `1` (hủy phiếu xuất) hoặc `5` (hủy phiếu nhận, chờ trả lại nơi xuất).

---

## 4. Vai trò đơn vị lấy từ đâu

Đọc thẳng site option `tgs_multisite_hierarchy_data` (bảng `wp_sitemeta`), nội
dung là chuỗi JSON:

```json
{
  "hierarchy": { "1": null, "3": 1, "4": 1 },
  "sites": {
    "1": { "name": "Thế Giới Sữa BT", "type": "warehouse" },
    "3": { "name": "Vĩnh Tường", "type": "shop" }
  }
}
```

`type`: `headquarters` (Tổng công ty) · `branch` (Chi nhánh) · `warehouse` (Kho)
· `shop` (Cửa hàng).

Cố ý đọc option chứ không gọi `TGS_Hierarchy_Data::` — tắt plugin
`tgs-multisite-hierarchy` thì màn hình vẫn chạy, chỉ mất nhãn vai trò.

---

## 5. Vì sao màn hình không hiện phiếu nhập / phiếu xuất tự động

Phiếu `ABN-` / `AMN-` là phiếu kho sinh tự động, không phải thứ nhân viên shop
cần biết. Hiện lên chỉ làm danh sách dài gấp đôi và gây hiểu nhầm là có hai lần
chuyển hàng.

Danh sách **chỉ hiện phiếu cha (12/13)**. Phiếu con vẫn được duyệt/hủy đúng theo
phiếu cha, và mã phiếu con vẫn trả về trong dữ liệu chi tiết (`child_code`) khi
cần đối chiếu.

---

## 6. Vì sao tải nhanh

Một shop chạy vài năm có thể có hàng nghìn phiếu, mỗi phiếu vài trăm mã hàng.

**Bảng gốc là `transfer_ledger`, không phải `local_ledger`.**
`local_ledger` của shop bán lẻ có thể vài chục nghìn dòng và **không có index
trên `local_ledger_type`** — lọc `type IN (12,13)` ở đó là quét bảng.
`transfer_ledger` chỉ chứa các lần chuyển hàng và đã có sẵn `idx_source_blog`,
`idx_destination_blog`. Từ đó join sang `local_ledger` bằng khóa chính.

**Phân trang ở server**, mặc định 20 phiếu/trang, `COUNT(*)` riêng.

**Mỗi trang đúng 4 truy vấn**, không có truy vấn trong vòng lặp:
1. `COUNT(*)` để phân trang
2. Trang phiếu
3. Toàn bộ phiếu con của trang (1 câu `IN (...)`)
4. Số lượng của mọi dòng hàng trong trang (1 câu `IN (...)` theo khóa chính)

cộng 1 câu gom số liệu cho mấy ô tổng hợp trên đầu trang.

**Chi tiết phiếu**: tên và ĐVT sản phẩm lấy một lượt cho cả phiếu từ
`wp_global_product_name`. Bản cũ gọi hàm tra sản phẩm cho từng dòng — phiếu 300
mã là 300 truy vấn.

**Ô tìm kiếm** có debounce 300ms và bỏ qua phản hồi cũ về sau phản hồi mới.

---

## 7. Ghi chú

- **Ghi chú chung** → `local_ledger.local_ledger_note` của phiếu cha
- **Ghi chú từng dòng** → `local_ledger_item.local_ledger_item_note`

Sửa được cho tới khi phiếu bị hủy. Chỉ nhận id dòng thuộc đúng phiếu đang mở.

Bấm duyệt khi đang gõ dở ghi chú thì ghi chú được lưu trước, rồi mới duyệt — gõ
xong mà mất thì nhân viên không gõ lại lần hai.

---

## 8. Bẫy khi sửa giao diện

`assets/js/pos-ui-system.js` tự "chuẩn hóa" mọi trang POS. Nó tìm thẻ `<h1>`,
**leo ngược lên tới con trực tiếp của khung trang**, coi thẻ đó là thanh tiêu đề
rồi **gom mọi anh em còn lại của `<h1>` vào một div flex NGANG**.

Nghĩa là nếu bọc cả trang trong một lớp `<div class="pit-wrap">`:

```html
<div class="flex-1 overflow-y-auto">   ← khung trang
  <div class="pit-wrap">               ← bị coi là thanh tiêu đề
    <h1>…</h1>
    <div class="pit-stats">…           ← bị nhét vào flex ngang
    <div class="pit-list">…            ← bị nhét vào flex ngang
```

→ toàn bộ nội dung xếp thành một hàng ngang, thẻ phiếu bẹp thành cột hẹp.

**Quy tắc:** `<h1>` nằm trong `.pit-head`, và `.pit-head` cùng các khối còn lại
đều là **con trực tiếp** của `.pit-page`. Không thêm lớp bọc trung gian.

Cùng lý do đó, mọi `<button>` do trang này dựng ra (kể cả nút sinh bằng
JavaScript) đều mang `data-pos-ui-keep="1"` — không có nó, `pos-ui-system.js`
dán đè class nút của nó lên, nút "Hủy phiếu" mất màu cảnh báo.

Hộp thoại `#pit-modal` và `#pit-ask` cố ý đặt **ngoài** `.pit-page` để không bị
đụng tới.

### Màu

Nền trắng, chữ xám đậm, viền xám nhạt. Màu chỉ dùng đúng hai chỗ: chấm tròn
trong nhãn trạng thái, và mũi tên báo hướng hàng. Nút chính lấy `--pos-accent`
của POS chứ không tự chọn màu. Tô màu cả thẻ thì mọi thứ đều nổi bật như nhau,
tức là không có gì nổi bật.

---

## 9. File liên quan

| File | Việc |
|---|---|
| `functions/class-tgs-pos-internal-transfer-service.php` | Toàn bộ nghiệp vụ: đọc, duyệt, hủy, ghi chú |
| `functions/ajax/class-tgs-pos-ajax-internal-transfer.php` | Nonce + làm sạch tham số, không có nghiệp vụ |
| `templates/front/pos-internal-transfers.php` | Khung HTML |
| `assets/js/pos-internal-transfers.js` | Tải dữ liệu, vẽ thẻ phiếu, hộp thoại chi tiết |
| `assets/css/pos-internal-transfers.css` | Giao diện |

### Điểm tham chiếu ở plugin khác (chỉ để đối chiếu, code không gọi tới)

| Nơi | Nội dung |
|---|---|
| `tgs_shop_management/database/class-tgs-database.php` | Schema toàn hệ thống |
| `tgs_shop_management/includes/class-tgs-constants.php` | Ý nghĩa các mã type/status |
| `tgs-transfer-management/includes/class-tgs-transfer-ajax.php` | Luồng gốc ở wp-admin: `approve_export`, `approve_import`, `reject_export`, `reject_import`, `do_create_import_internal` |

---

## 10. Chỗ cố tình khác luồng wp-admin

Ghi ra đây để lần sau không ai tưởng là quên làm.

1. **Không cập nhật `wp_global_batch` / `batch_movement`.** Luồng wp-admin gọi
   `TGS_Batch_Distribution` để theo dõi lô hàng nằm ở shop nào. Đó là số liệu
   phân tích cho khối văn phòng, không ảnh hưởng tồn kho bán hàng và cần hẳn
   plugin `tgs_shop_management` — nên POS không đụng vào. Nếu sau này bắt buộc
   phải có, gắn vào cuối `approve()` và bọc `class_exists('TGS_Batch_Distribution')`.

2. **Luôn coi là nhận đủ.** Phiếu nhận sinh tự động lấy nguyên số lượng đã
   xuất, và khi duyệt nhận thì ghi `transfer_status = 1` chứ không đi dò xem có
   nhận thiếu không. wp-admin cho nơi nhận chọn nhận lẻ từng lô; shop không có
   nghiệp vụ đó, mà việc dò phải `switch_to_blog` sang nơi xuất thêm 2 truy vấn
   cho một con số POS không hiển thị. Nơi nhận vẫn sửa được bằng wp-admin trước
   khi duyệt.

3. **Không xử lý phiếu trả nội bộ (type 14/15).** Màn hình này chỉ nhận
   `transfer_type = 1` (luân chuyển nội bộ). Phiếu trả nội bộ có luồng riêng.

4. **Không ghi `ticket_log` của `tgs_shop_management`.** Ghi qua
   `TGS_POS_Activity_Logger` của POS. Thiếu logger cũng không chặn việc duyệt.
