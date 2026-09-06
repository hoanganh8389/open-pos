# MÃ PHIẾU BÁN — DẠNG TUẦN TỰ & KẾ THỪA TỪ PHẦN MỀM CŨ

> Đọc trước khi đụng vào `includes/class-tgs-pos-sale-code.php`, luồng cấp "SỐ
> PHIẾU XUẤT" ở màn bán hàng, hay bất cứ chỗ nào parse mã phiếu bán.
>
> Thay cho dạng cũ `{shop}B{số}{chữ chen}{số}` (vd `2001B01A641`). Áp dụng từ
> 09/2026. Xem thêm `bill-z-va-hang-tang.md`.

---

## 1. Vì sao đổi

- Số phiếu bán là **số phiếu hạch toán thuế theo năm**. Chuyển từ phần mềm cũ
  sang thì phải **nối tiếp số cũ**, không được quay về 1.
- Dạng cũ có chữ mốc `B` + một **chữ chen ngẫu nhiên** giữa phần số → khó đọc,
  khó dò, và mã sinh ra không "chạy lần lượt" theo đúng nghĩa kế toán.
- Bill Z (phiếu tách khuyến mãi) cũ = `mã cha + "Z"` → dài thêm 1 ký tự, có ca
  chạm/vượt trần 12 ký tự khi đồng bộ ngược phần mềm cũ.

## 2. Dạng mã mới

| Loại | Dạng | Ví dụ (`2001` / `02011`) | Ví dụ (`CNTEST`) |
|---|---|---|---|
| Phiếu bán | `{shop}AA{số}` | `2001AA000641` | `CNTESTAA0005` |
| Bill Z (tách KM) | `{shop}Z{số}Z` | `2001Z000641Z` | `CNTESTZ0005Z` |
| Phiếu hoàn | `{shop}.A{số}` | `02011.A00107` | `CNTEST.A0005` |
| Hoàn của bill Z | `{shop}.Z{số}Z` | `02011.Z0107Z` | `CNTEST.Z005Z` |

- Mã shop lấy từ `wp_blogs.tgs_site_code`; không khai thì dùng `CNTEST`.
- **Phiếu hoàn giữ dấu `.` ngay sau mã shop** (phân biệt với phiếu bán), đổi mốc
  `B` → `A`, bỏ chữ chen. `digits = 12 - len(shop) - 2` (`.` + `A`); hoàn của bill
  Z là `12 - len(shop) - 3` (`.` + `Z` + đuôi `Z`).
- **HAI bộ đếm phiếu hoàn tách biệt:**
  | Loại hoàn | Bộ đếm | Seed | Kế thừa admin |
  |---|---|---|---|
  | Hoàn bill CHÍNH (đi thuế — chứng từ chuẩn) | `tgs_pos_return_seq` | max(mã `.A` cao nhất + `.B` cũ, cấu hình kế thừa) | `tgs_pos_return_seq_inherit_start` |
  | Hoàn bill Z (NỘI BỘ — không đi thuế) | `tgs_pos_return_z_seq` | mã `.Z…Z` cao nhất | **không có** |
  Hoàn bill Z chạy theo THỨ TỰ RIÊNG của các phiếu hoàn bill Z trước đó, không
  giẫm lên số chứng từ thuế. Xem `generate_return_code()` /
  `next_return_z_sequence()` / `highest_existing_return_z_seq()`.
- Số chữ số co giãn để **thân mã phiếu bán tròn 12 ký tự**:
  `digits = 12 - len(shop) - 2`. Shop 4 ký tự → 6 chữ số; 5 → 5; `CNTEST` → 4.
- Số chạy vượt sức chứa chữ số → `build_sale_code()` trả `WP_Error`, KHÔNG cho
  tràn (6 chữ số = ~1 triệu phiếu, thừa cho vòng đời một shop).
- Bill Z **dùng lại số của phiếu cha** (không tiêu thêm số của bộ đếm): đổi mốc
  `AA` → `Z` và nối `Z` ở cuối. Độ dài = độ dài mã cha ≤ 12.
- Phiếu bán thường **luôn kết thúc bằng chữ số**; bill Z **luôn kết thúc bằng
  `Z`**.
- Mã phiếu HOÀN / THU / CHI **giữ nguyên** dạng cũ (mốc `B` / `.` / `T` / `C` +
  chữ chen). Không đụng tới trong đợt này.

## 3. Bộ đếm & chống trùng

- Mỗi blog một option **`tgs_pos_sale_seq`** (autoload = no) giữ số chạy.
- Tăng bằng **compare-and-swap trực tiếp trên `wp_options`** (không qua cache) —
  hai máy bán cùng lúc không thể lấy trùng số. Xem `next_sale_sequence()`.
- **Seed lần đầu** (khi chưa có dòng đếm) =
  `max( highest_existing_sale_seq(shop), inherited_start(blog) )`:
  - `highest_existing_sale_seq()` quét `local_ledger` mọi dạng mã bán của shop
    (mới `…AA{số}`, cũ `…B…`, `…{2 chữ}{5 số}`), lấy số lớn nhất.
  - `inherited_start()` = option `tgs_pos_sale_seq_inherit_start` (mục 5).
- `issue_sale()` (dùng bởi `generate()`): tăng số → dựng mã → **kiểm tra lại
  `local_ledger`**; đã có thì lặp lấy số kế tiếp (tối đa 50 vòng). Hết 50 vòng
  → `WP_Error` (dấu hiệu bộ đếm lệch), `generate()` trả `''`.

## 4. Luồng nhiều tab ở màn bán hàng

1. Mỗi tab hiển thị **`peek()`** — số kế tiếp từ DB, **KHÔNG tăng bộ đếm**. Vì
   vậy nhiều tab có thể thấy **cùng một số**. Đúng như thiết kế.
2. Bấm **Thanh toán**: backend chốt mã ở `TGS_POS_Order_Handler::create_order()`
   — điểm chốt DUY NHẤT tạo phiếu bán:
   - Nếu `sale_code` khách gửi lên **chưa có** trong `local_ledger` → nhận.
   - Nếu **đã có** (tab khác vừa dùng, hoặc phần mềm cũ chiếm) → xin mã sạch kế
     tiếp bằng `TGS_POS_Sale_Code::generate()`, và trả `code_reassigned` =
     mã cũ. JS hiện toast *"Số phiếu … đã được dùng — hệ thống chuyển sang …"*.
3. Lưu phiếu bán OK → `TGS_POS_Sale_Code::mark_used($seq)` đẩy bộ đếm lên số vừa
   dùng → lần bán / tab sau `peek()` ra số kế tiếp đúng.

Đường AJAX liên quan (`functions/ajax/class-tgs-pos-ajax-order.php`):
`tgs_pos_get_next_sale_code` → `peek()`; `claim_or_issue_sale_code()` /
`issue_reserved_sale_code()` → `issue_sale()` / `generate()`; response mang
`sale_code`, `next_sale_code` (peek), `code_reassigned`.

## 5. Cấu hình kế thừa từ phần mềm cũ

**Trang quản trị → Cài đặt → "Cấu hình mã phiếu kế thừa từ phần mềm cũ"**
(`tgs_shop_management`, route `sale-code-inheritance`).

- Chọn **shop** + **loại phiếu** (Phiếu bán / Phiếu hoàn) → nhập "số bắt đầu
  chạy từ **N**".
- **Không cho** đặt `N` thấp hơn số cao nhất đang có của shop đó **theo đúng
  loại** (`highest_existing_sale_seq` / `highest_existing_return_seq`). Cao hơn
  thì tuỳ ý.
- Lưu (theo loại):
  | Loại | Bảng kế thừa | Bộ đếm reset |
  |---|---|---|
  | Phiếu bán | `tgs_pos_sale_seq_inherit_start` | `tgs_pos_sale_seq` = N |
  | Phiếu hoàn | `tgs_pos_return_seq_inherit_start` | `tgs_pos_return_seq` = N |
  → mã kế tiếp = `N+1`.
- AJAX: `TGS_Ajax_Sale_Code_Inheritance`
  (`functions/ajax/class-tgs-ajax-sale-code-inheritance.php`), nhận thêm tham số
  `kind` = `sale` | `return`; nonce `tgs_sale_code_inherit_nonce`, cap
  `manage_options`, `switch_to_blog` cho từng shop.
- Bảng "Hiện trạng các shop" hiện song song 2 cụm cột: PHIẾU BÁN | PHIẾU HOÀN
  (cao nhất / bộ đếm / kế thừa / mã kế tiếp). "Phiếu hoàn" ở đây là hoàn của
  BILL CHÍNH.
- **Hoàn của bill Z KHÔNG cấu hình được** (nội bộ, không đi thuế) — bộ đếm
  `tgs_pos_return_z_seq` tự chạy tiếp theo mã `.Z…Z` cao nhất đang có.

## 6. Nhận diện bill Z ở HẠ NGUỒN

> **Bill Z = có `local_ledger_parent_id` + `local_ledger_code` kết thúc bằng
> `Z`.**

- Đúng cho cả dạng cũ (`…B01K23Z`) lẫn mới (`…Z000641Z`).
- **KHÔNG** dùng `mã_con === mã_cha . 'Z'` nữa — dạng mới `2001Z000641Z` KHÁC
  `2001AA000641` + `'Z'`.
- Mã ngẫu nhiên đời cũ tự đuôi Z (`HD113_QFXFZ`) không có `parent_id` nên vẫn bị
  loại đúng.
- Helper dùng chung: `TGS_POS_Sale_Code::code_ends_with_split_suffix($code)`.

## 7. Suy mã shop từ mã (tra cứu bill Zalo)

`tra-cuu-hoa-don-dien-tu` cắt mã ở **mốc** để lấy mã shop rồi `switch_to_blog`:

- `{shop}AA{số}` → cắt tại `AA`.
- `{shop}Z{số}Z` → `parent_code_of()` bỏ 1 `Z` cuối → `{shop}Z{số}` → cắt tại `Z`.
- Dạng cũ `{shop}B…`, `{shop}.B…`, `{shop}{2 chữ}{5 số}`, `HD{blog}_…` giữ nguyên.

## 8. Chỗ code phải nhớ

| Việc | File |
|---|---|
| Dạng mã, bộ đếm, peek/issue/mark_used/to_split_code/parse | `tgs_pos/includes/class-tgs-pos-sale-code.php` |
| Cấp & chốt mã lúc bán, cờ `code_reassigned` | `tgs_pos/functions/ajax/class-tgs-pos-ajax-order.php` |
| Điểm chốt tạo phiếu bán + guard trùng + `mark_used` | `tgs_pos/functions/class-tgs-pos-order-handler.php` |
| Mã bill Z (`to_split_code`), `code_is_promo` | `tgs_pos/functions/class-tgs-pos-promo-split-service.php` |
| Toast báo đổi mã | `tgs_pos/assets/js/pos-order.js`, `pos-payment.js` |
| Trang + AJAX cấu hình kế thừa | `tgs_shop_management/admin-views/pages/sale-code-inheritance.php`, `functions/ajax/class-tgs-ajax-sale-code-inheritance.php` |
| Guard trùng mã phiếu bán tạo ở màn phiếu | `tgs_shop_management/functions/ajax/class-tgs-ajax-ticket-base.php` |
| Suy mã shop từ mã | `tra-cuu-hoa-don-dien-tu/includes/class-tgs-invoice-lookup-resolver.php` |
| Lọc bill Z ở báo cáo VAT | `tgs-bc-tk/includes/class-bctk-report.php`, `class-bctk-ajax.php` |
| Nhận diện bill Z lúc gửi hoá đơn / điều chỉnh | `tgs-viettel-invoice/tgs-viettel-invoice.php`, `includes/class-tgs-viettel-invoice-return-adjustment.php` |
