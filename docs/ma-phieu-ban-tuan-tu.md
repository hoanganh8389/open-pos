# MÃ PHIẾU BÁN — DẠNG TUẦN TỰ & KẾ THỪA TỪ PHẦN MỀM CŨ

> **09/10/2026:** dạng mã và tên option trong tài liệu này đã cũ. Dạng mã hiện hành (hai chế độ theo shop, bill Z = mã cha + Z) xem **`ma-phieu-hai-che-do.md`**. Phần nguyên tắc chốt số bên dưới vẫn đúng.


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
- Tăng bằng **MỘT câu UPDATE tự tham chiếu** trên `wp_options`, không qua cache:
  `SET option_value = CAST(option_value AS UNSIGNED) + 1`. Câu này khoá dòng và
  luôn cộng trên giá trị mới nhất, nên hai máy bán cùng lúc không thể lấy trùng
  số — kể cả khi lệnh nằm trong transaction (mã phiếu hoàn được cấp bên trong
  transaction của phiếu hoàn). Xem `advance_seq_option()`; `next_sale_sequence()`
  và các bộ đếm hoàn/thu/chi đều đi qua đây.
  > Trước đây dùng vòng "đọc rồi compare-and-swap". Trong transaction
  > (REPEATABLE READ) mọi lần đọc lại trả về cùng một ảnh chụp, nên hễ thua
  > tranh chấp một lần là thua mãi tới hết 50 vòng → mã hoàn rơi về dạng ngẫu
  > nhiên `PHH-########`. Đã bỏ.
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
2. Bấm **Thanh toán**: backend chốt mã ở `claim_or_issue_sale_code()` (gọi từ
   `save_order()`, trước mọi transaction). Mã tab gửi lên chỉ được nhận khi thoả
   **CẢ HAI**:
   - **chưa có** trong `local_ledger`, **và**
   - **đúng là số kế tiếp NGAY LÚC NÀY** —
     `TGS_POS_Sale_Code::claim_sale_sequence($seq)` chỉ thắng khi bộ đếm đang là
     `$seq - 1`, và chốt luôn bộ đếm lên `$seq` ngay tại đó (không đợi lưu sổ).
     Kèm kiểm tra mã đúng shop của site, không phải mã bill Z.
   Trượt bất kỳ vế nào → xin mã sạch kế tiếp bằng `TGS_POS_Sale_Code::generate()`
   và trả `code_reassigned` = mã cũ. JS hiện toast *"Số phiếu … không còn là số
   kế tiếp — hệ thống chuyển sang …"*.
3. Lưu phiếu bán OK → `TGS_POS_Sale_Code::mark_used($seq)` (lưới an toàn; sau
   bước 2 bộ đếm thường đã đúng rồi).

> ### ⚠ Vế thứ hai sinh ra sau sự cố số phiếu chạy lùi (09/2026)
> Bản đầu chỉ hỏi *"mã này đã có trong sổ chưa?"*. Một tab mở lúc 8h00 (peek ra
> số 14) mà 8h38 mới bấm thanh toán vẫn được nhận số 14, trong khi các tab khác
> đã bán tới 18 → sổ chứng từ nhảy **18 → 14**, và số 13 mất hẳn. Cùng lỗi đó có
> ở màn "Tạo phiếu bán" của `tgs_shop_management` (xem mục 4b). **Điều kiện
> "chưa có trong sổ" KHÔNG BAO GIỜ đủ để nhận một số phiếu** — phải chốt được
> lượt của nó.

> ### Thủng số là chấp nhận được, chạy lùi thì không
> Một số bị **tiêu mà không thành phiếu** (khách bỏ ngang màn QR ngân hàng, lưu
> phiếu lỗi) sẽ để lại lỗ hổng trong dãy số — giống chứng từ huỷ, chấp nhận
> được. Điều tuyệt đối không được phép là số phiếu **nhỏ hơn** số đã phát trước
> đó về mặt thời gian.

Đường AJAX liên quan (`functions/ajax/class-tgs-pos-ajax-order.php`):
`tgs_pos_get_next_sale_code` → `peek()`; `claim_or_issue_sale_code()` →
`requested_sale_code_holds_its_turn()` → `claim_sale_sequence()`, hoặc
`issue_reserved_sale_code()` → `generate()`; response mang `sale_code`,
`next_sale_code` (peek), `code_reassigned`.

`issue_reserved_sale_code()` gọi `generate()` **đúng một lần**. Bản cũ còn vòng
lặp hỏi transient "mã này có ai đặt trước chưa" rồi quay lại `generate()` — mà
`generate()` tăng bộ đếm thật, nên mỗi vòng lặp là một số phiếu bị đốt oan.

## 4b. Màn "Tạo phiếu bán" của `tgs_shop_management`

Cùng luật, cùng bộ đếm (gọi sang chính `TGS_POS_Sale_Code`):

1. Mở form → AJAX `ticket_generate_code` với `prefix=PB` → **`peek()`** qua
   `tgs_shop_peek_sale_invoice_code()`, **không tiêu số**.
   (Trước đây đường này gọi `generate()` — mở form rồi bỏ ngang là thủng một số.)
2. Bấm **Lưu** → `TGS_Shop_Ajax_Ticket_Base::save_ticket_base('sale')` chốt mã:
   dò trùng `local_ledger` **và** `sale_ticket_code_holds_its_turn()` →
   `claim_sale_sequence()`. Trượt → cấp mã mới + `code_reassigned` trong
   response → `ticket-create-base.js` hiện cảnh báo.
3. Đường API đồng bộ (`TGS_API_Sales::normalize_sale_code`) **giữ nguyên** mã hệ
   ngoài đẩy vào (không chốt lượt — đổi mã là mất dấu chứng từ), nhưng gọi
   `mark_used()` để bộ đếm của site đi theo, và chỉ khi mã đúng prefix của site.

## 4c. Phiếu hoàn — không dính lỗi này

Mã phiếu hoàn **không bao giờ do client gửi lên**: `TGS_POS_Return_Service` sinh
mã ngay bên trong transaction, sát trước lệnh `INSERT` phiếu hoàn
(`generate_return_code()`). Không có `peek` phía POS, không có ô nhập tay, nên
không có khoảng trống thời gian để số chạy lùi. `peek_return_code()` chỉ phục vụ
màn cấu hình kế thừa ở trang quản trị.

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
| **Chốt lượt số phiếu** `claim_sale_sequence()`, `current_sale_seq()` | `tgs_pos/includes/class-tgs-pos-sale-code.php` |
| Cấp & chốt mã lúc bán, `requested_sale_code_holds_its_turn()`, cờ `code_reassigned` | `tgs_pos/functions/ajax/class-tgs-pos-ajax-order.php` |
| Điểm chốt tạo phiếu bán + guard trùng + `mark_used` | `tgs_pos/functions/class-tgs-pos-order-handler.php` |
| Mã bill Z (`to_split_code`), `code_is_promo` | `tgs_pos/functions/class-tgs-pos-promo-split-service.php` |
| Sinh mã phiếu hoàn (trong transaction) | `tgs_pos/functions/class-tgs-pos-return-service.php` |
| Toast báo đổi mã | `tgs_pos/assets/js/pos-order.js`, `pos-payment.js` |
| Peek mã cho form tạo phiếu bán | `tgs_shop_management/functions/tgs-barcode-helpers.php` (`tgs_shop_peek_sale_invoice_code`) |
| Chốt mã lúc Lưu phiếu bán ở trang quản trị | `tgs_shop_management/functions/ajax/class-tgs-ajax-ticket-base.php` (`generate_code`, `save_ticket_base`, `sale_ticket_code_holds_its_turn`) |
| Cảnh báo đổi mã ở trang quản trị | `tgs_shop_management/assets/js/ticket/ticket-create-base.js` |
| Giữ mã hệ ngoài + `mark_used` | `tgs_shop_management/functions/api/class-tgs-api-sales.php` |
| Trang + AJAX cấu hình kế thừa | `tgs_shop_management/admin-views/pages/sale-code-inheritance.php`, `functions/ajax/class-tgs-ajax-sale-code-inheritance.php` |
| Guard trùng mã phiếu bán tạo ở màn phiếu | `tgs_shop_management/functions/ajax/class-tgs-ajax-ticket-base.php` |
| Suy mã shop từ mã | `tra-cuu-hoa-don-dien-tu/includes/class-tgs-invoice-lookup-resolver.php` |
| Lọc bill Z ở báo cáo VAT | `tgs-bc-tk/includes/class-bctk-report.php`, `class-bctk-ajax.php` |
| Nhận diện bill Z lúc gửi hoá đơn / điều chỉnh | `tgs-viettel-invoice/tgs-viettel-invoice.php`, `includes/class-tgs-viettel-invoice-return-adjustment.php` |
