# Mã phiếu bán / phiếu hoàn — hai chế độ theo từng shop

> Áp dụng từ 09/10/2026. Thay cho phần "dạng mã" của `ma-phieu-ban-tuan-tu.md`
> (tài liệu đó vẫn đúng về lịch sử sự cố số chạy lùi và nguyên tắc chốt số).
> Lớp thực hiện: `tgs_pos/includes/class-tgs-pos-sale-code.php` (`TGS_POS_Sale_Code`).

## 1. Dạng mã

`{mã shop}` = cột `tgs_site_code` của bảng `wp_blogs` (cột "Kho" ở màn Cấu hình
đẩy phiếu). Shop chưa khai → `CNTES`. Mã shop tối đa **5 ký tự**: dài hơn thì lấy 5 ký tự đầu (`CNTEST` → `CNTES`); số 0 đứng đầu giữ nguyên (`02011`).

| | Chế độ `htsoft` — "Tuân theo lệ mã HTsoft" | Chế độ `bt` — mã BTsoft (**mặc định**) |
|---|---|---|
| Phiếu bán | `26001AA20505` | `26001BT10000` |
| Bill Z (phiếu tách) | `26001AA20505Z` | `26001BT10000Z` |
| Phiếu hoàn (bill chính) | `26001.A00269` | `26001.B00001` |
| Hoàn của bill Z | như phiếu hoàn thường: `26001.A00270` | `26001.B00002` |
| Số đầu tiên | số kế thừa + 1 (admin đặt) | bán `10000`, hoàn `00001` |

- Phần số đệm **5 chữ số**.
- **Phiếu bán tràn 99999 → sang dải chữ kế tiếp**, số in lại từ 00001:
  `26001AA99999 → 26001AB00001 → … → 26001AB99999 → 26001AC00001`;
  chế độ `bt`: `26001BT99999 → 26001BU00001 → …`.
  Bộ đếm vẫn là MỘT số nguyên tăng dần; chỉ cách viết mã chia dải 99999 số:
  `dải = (số-1) div 99999`, `số in = (số-1) mod 99999 + 1`
  (`build_sale_code()` ↔ `own_series_seq()`).
  Hai chế độ dùng hai khoảng dải không giao nhau: `htsoft` = `AA…BS`
  (45 dải ≈ 4,5 triệu phiếu), `bt` = `BT…ZZ` — nhìn cặp chữ là biết chế độ.
  "Đặt số bắt đầu" ở trang cấu hình nhập theo số của bộ đếm (dải `AB` số 123
  = 99999 + 123).
- Phiếu **hoàn** không chia dải: vượt 99999 thì số tự dài thêm.
- **Bill Z luôn = mã phiếu cha + `Z`**, không tiêu số của bộ đếm. Áp dụng cho cả
  tách tự động lúc thanh toán lẫn chuyển tay ở Báo cáo → Kiểm tra gửi thuế.
- **Chỉ PHIẾU BÁN mới có bill Z** (mã cha + `Z`, 13 ký tự với mã shop 5 ký tự —
  chấp nhận). **Phiếu hoàn của bill Z KHÔNG có đuôi Z và không có bộ đếm
  riêng**: mọi phiếu hoàn (của bill chính lẫn bill Z) chạy chung một trình tự.
  Mã cũ `{shop}.Z{số}Z` vẫn đọc được; option `tgs_pos_return_z_seq` không còn dùng.
- Phiếu **thu / chi** KHÔNG đổi: vẫn `BTT…` / `BTC…`.
- Mã cũ trước 09/10/2026 (`BTAA00012340`, `BTZ00012340Z`, `BT.A00000064`,
  `{shop}B01K23`, `HD1_ABCDE`…) vẫn đọc được ở mọi chỗ; không đổi dữ liệu cũ.

## 2. Công tắc và số kế thừa

Màn **Cài đặt → Cấu hình mã phiếu kế thừa từ phần mềm cũ**
(`tgs_shop_management`: `admin-views/pages/sale-code-inheritance.php`,
`functions/ajax/class-tgs-ajax-sale-code-inheritance.php`).

- Cột **"Tuân theo lệ mã HTsoft"**: công tắc theo từng shop. BẬT = `htsoft`,
  TẮT = `bt`. AJAX `tgs_sale_code_mode_save`.
- **Đặt số bắt đầu** (AJAX `tgs_sale_code_inherit_save`): áp cho chế độ ĐANG
  BẬT của shop. Đặt "chạy từ N" → mã kế tiếp là N+1. Không cho đặt thấp hơn số
  cao nhất đang có trong sổ của dãy đó (chế độ `bt`: thấp nhất 9999).
- Ví dụ chuyển từ phần mềm cũ: phần mềm cũ đang ở `26001AA20504` và
  `26001.A00268` → bật công tắc, đặt phiếu bán = `20504`, phiếu hoàn = `268`.

### Option (mỗi blog một bộ)

| Option | Ý nghĩa |
|---|---|
| `tgs_pos_code_mode` | `htsoft` \| `bt` (không có = `bt`) |
| `tgs_pos_sale_seq_ht` / `tgs_pos_sale_seq_bt` | bộ đếm phiếu bán = **số vừa cấp gần nhất** |
| `tgs_pos_sale_inherit_ht` / `tgs_pos_sale_inherit_bt` | số kế thừa phiếu bán admin đặt |
| `tgs_pos_return_seq_ht` / `tgs_pos_return_seq_bt` | bộ đếm phiếu hoàn (bill chính) |
| `tgs_pos_return_inherit_ht` / `tgs_pos_return_inherit_bt` | số kế thừa phiếu hoàn |

Mỗi chế độ một bộ đếm riêng → bật/tắt công tắc qua lại không làm số của chế độ
kia chạy lùi hay trùng; bật lại là chạy tiếp từ số cũ của chế độ đó.

Các option cũ (`tgs_pos_sale_seq`, `tgs_pos_sale_seq_inherit_start`,
`tgs_pos_return_seq`, `tgs_pos_return_seq_inherit_start`) KHÔNG còn được đọc.

Chưa có dòng bộ đếm thì seed = `max(số cao nhất đang có trong sổ của đúng dãy
{shop}{mốc}, số kế thừa)` — xem `sale_seed()` / `return_seed()`.

## 3. Luật chốt số — không trùng, không chạy lùi, hạn chế sót

Số hiện trên tab POS chỉ để THAM KHẢO. Số thật được chốt ở bước lưu đơn.

1. **Mở tab / sau khi lưu**: `peek()` = bộ đếm + 1, đọc thẳng DB, không tăng bộ
   đếm. Nhiều máy cùng thấy một số là bình thường.
2. **Bấm thanh toán** (`TGS_POS_Ajax_Order::claim_or_issue_sale_code`):
   - Mã tab gửi lên thuộc đúng dãy của shop (`own_series_seq()`) và đúng là số
     kế tiếp ngay lúc này → `claim_sale_sequence()` (compare-and-swap) giữ số đó.
   - Không thì (máy khác vừa lấy mất, tab để lâu, mã kiểu cũ, mã chế độ kia,
     không gửi mã) → `issue_sale()` cấp số kế tiếp; phản hồi kèm
     `code_reassigned` để màn hình báo nhân viên.
3. **Trước khi ghi sổ** (`TGS_POS_Order_Handler`): kiểm lại mã chưa có trong
   `local_ledger`; trùng thì xin số kế tiếp.
4. **Lưu lỗi** (hết tồn, lỗi DB…): `release_sale_sequence()` trả lại số nếu
   chưa máy nào lấy số sau đó → dãy không thủng.
5. **Phiếu hoàn**: mã sinh ở máy chủ ngay trong transaction ghi phiếu hoàn
   (`generate_return_code()`), trình duyệt không gửi mã.

Cộng bộ đếm bằng `UPDATE … SET option_value = LAST_INSERT_ID(option_value + 1)`
rồi `SELECT LAST_INSERT_ID()` (`advance_seq_option()`): nguyên tử cả trong lẫn
ngoài transaction. **Đừng đổi lại thành "UPDATE rồi SELECT option_value"** — đo
09/10/2026: 6 tiến trình × 15 mã ra 32 mã trùng.

### Trùng mã chỉ xét trong CÙNG LOẠI phiếu

Sổ `local_ledger` chứa mọi loại phiếu. Phiếu THU đẩy HTsoft ngày trước mang mã
HTsoft cấp cùng dạng với phiếu bán (`Phiếu thu 26001AA20500 (Thu tiền từ
26001AA20128)`); HTsoft đánh số hoá đơn và phiếu thu ở hai bảng riêng nên bên đó
không đụng nhau. Vì vậy mọi chỗ hỏi "mã đã có chưa" / "số cao nhất đang có" đều
lọc loại phiếu: phiếu bán chỉ so với loại 10, phiếu hoàn chỉ so với loại 11
(`sale_code_exists()`, `highest_existing_sale_seq()`, `highest_existing_return_seq()`,
chốt trùng ở `TGS_POS_Order_Handler`). **Không lọc loại là lặp lại vụ Bảo Hà
09/10/2026**: đặt kế thừa 20505 mà đơn nhảy lên 20578 vì 78 phiếu thu chiếm chỗ.

Bảng sổ luôn lấy theo `$wpdb->prefix` của blog đang đứng (`ledger_table()`), không
dùng hằng `TGS_TABLE_LOCAL_LEDGER` — hằng đó chốt theo site lúc nạp trang nên ở
trang cấu hình (switch_to_blog) mọi shop đều đọc nhầm sổ của site quản trị.

### Công cụ dòng lệnh (`tgs_pos/tools/`)

- `kiem-tra-ma-phieu.php --blog=<id> [--from=<số>]` — CHỈ ĐỌC: chế độ, bộ đếm, số
  kế thừa, mã kế tiếp, và mọi mã cùng dãy đang nằm trong sổ (phiếu gì, loại gì).
- `doi-ma-phieu-ban.php --blog=<id> --map=CŨ:MỚI,… [--counter=N] [--inherit=N] [--apply]`
  — đổi mã phiếu bán đã lưu (kèm bill Z + tiêu đề phiếu con + bảng hoá đơn Viettel
  của shop). Mặc định chạy thử; từ chối đơn đã lên HTsoft / mã đích đã có.

### Còn có thể sót số ở đâu

- Đơn QR động: số được chốt lúc tạo mã QR; khách bỏ không chuyển khoản thì số
  đó bỏ trống (giống chứng từ huỷ).
- Đơn lưu lỗi nhưng máy khác đã lấy số kế tiếp trước khi kịp trả lại.

Số nhỏ hơn số đã phát trước đó theo thời gian thì KHÔNG bao giờ xảy ra.

## 4. Liên quan HTsoft

**BTsoft là nơi cấp mã phiếu, HTsoft KHÔNG cấp số nữa** (chốt 09/10/2026) — cho
cả phiếu bán lẫn phiếu hoàn, ở cả hai chế độ mã. "Chế độ mã" và "Cho đẩy HTsoft"
là hai công tắc độc lập; đẩy hay không thì mã phiếu vẫn là mã của mình.

- **Đẩy phiếu bán** (`push_order`): gửi mã phiếu bán làm `payload['so_phieu']`;
  connector (`TGS_HTsoft_Invoice::createRetail` → `resolveSoPhieu`) ghi đúng mã đó.
- **Đẩy phiếu hoàn** (`push_return`): gửi mã phiếu hoàn làm `payload['so_phieu']`;
  connector (`createReturn`) ghi đúng mã đó vào `BANHOANTRA.BHTCODE`.
- **Bill Z**: connector tự lấy mã phiếu chính + `Z` (như trước).
- Chỉ gửi mã thuộc dãy của shop và dài ≤ 12 ký tự (mã shop tối đa 5 ký tự nên
  mã bán / hoàn luôn vừa 12). Mã cũ kiểu `BTAA…` → HTsoft tự cấp như trước.
- **Đường lui khi mã đã tồn tại bên HTsoft**: connector lấy số kế tiếp của
  HTsoft, mã local được ghi đè theo (`reconcile_local_codes` /
  `reconcile_return_codes`) và `sync_from_external_code()` đẩy bộ đếm lên theo
  (không bao giờ kéo lùi). Bình thường không xảy ra.
- Số hiển thị trên tab luôn lấy từ bộ đếm của mình, không hỏi `sp_GetMaxCode2`.

### "Phiếu đã lên HTsoft chưa"

Trước đây mọi chỗ hỏi "mã có bắt đầu bằng `BT` không" (vì HTsoft cấp mã đè
lên). Nay mã local và mã trên HTsoft LÀ MỘT nên nhìn mã không biết được — nguồn
sự thật là **meta đẩy** (`advance_meta.htsoft.bhdcode` / `bhtcode`, ghi khi đẩy
thành công). Dùng:

- `TGS_POS_HTsoft_Invoice_Push::ledger_on_htsoft($ledger_id, $code)` — đọc sổ.
- `TGS_POS_HTsoft_Invoice_Push::on_htsoft_by_facts($code, $has_push_meta, $blog_id)`
  — không truy vấn, dùng khi đã có sẵn cột meta (báo cáo nhiều dòng).

Luật, theo thứ tự:

1. Có meta đẩy → rồi.
2. Mã dạng BTsoft (`code_looks_local()`: `BT…`, `{shop}BT{số}[Z]`, `{shop}.B{số}`) → chưa.
3. Chế độ `htsoft` + mã thuộc dãy của shop + số LỚN HƠN số kế thừa → chưa.
4. Còn lại (mã của phần mềm cũ / HTsoft cấp ngày trước) → rồi.

Bill Z xét theo phiếu cha.

Đã thay ở: đẩy VAT bán/hoàn, DB VAT, `return_bhtcode()`, cron đẩy lại
(`class-tgs-pos-cron-api.php` — lọc SQL theo meta đẩy), `tgs-bc-tk` (nút "Đẩy
lại vào HTsoft" đọc cờ `chua_len_htsoft` của dòng, tính từ cột
`htsoft_push_code`). **Viết code mới: không so tiền tố `BT`, gọi các hàm trên.**

## 5. Mã phiếu đi đâu

- **Hoá đơn Viettel**: ghi chú + mã chứng từ (`invoiceNote`, `maChungTu`,
  `documentCode`, `docNo`) = mã phiếu bán; hoá đơn điều chỉnh = mã phiếu hoàn
  (`TGS_Viettel_Invoice_Flow_Service::build_invoice_metadata`). Không sửa gì ở
  plugin đó — nó đọc `local_ledger_code`.
- **Bill in**: in `local_ledger_code`.
- **QR chuyển khoản**: nội dung dùng mã ĐÃ CHỐT.
- **Tra cứu hoá đơn** (`tra-cuu-hoa-don-dien-tu`): cắt mã shop tại `AA` / `BT`.

## 6. Hàm chính của `TGS_POS_Sale_Code`

| Hàm | Việc |
|---|---|
| `mode()`, `set_mode()` | chế độ của shop |
| `site_prefix()` | mã shop |
| `sale_marker()`, `return_marker()` | `AA`/`BT`, `A`/`B` |
| `peek()`, `peek_return_code()` | mã kế tiếp, không tăng bộ đếm |
| `issue_sale()`, `generate()` | cấp mã bán mới (tăng bộ đếm) |
| `claim_sale_sequence()` | giữ đúng số tab gửi lên nếu còn là số kế tiếp |
| `release_sale_sequence()` | trả lại số khi lưu lỗi |
| `mark_used()`, `mark_return_used()`, `sync_from_external_code()` | đẩy bộ đếm lên theo mã từ nguồn ngoài |
| `own_series_seq()`, `own_return_seq()` | số chạy nếu mã thuộc đúng dãy đang dùng của shop, khác thì 0 |
| `parse_sale_code()`, `parse_return_code()` | bóc mã (cả dạng cũ) |
| `to_split_code()`, `split_code_candidates()` | mã bill Z; mọi dạng bill Z có thể có của một phiếu cha |
| `generate_return_code($mã_bán_gốc)` | mã hoàn (mã gốc đuôi Z → hoàn của bill Z) |

## 7. Đã thử (máy dev, 09/10/2026)

- 6 tiến trình cùng cấp 15 mã: 90 mã, 0 trùng, 0 sót.
- Bán thật qua `tgs_pos_save_order` ở cả hai chế độ: hai máy gửi cùng số, tab
  giữ mã kiểu cũ, không gửi mã, đơn lỗi tồn trả lại số, đơn có hàng mã Z, chuyển
  tay xuống bill Z, mã hoàn, mã chứng từ Viettel.
- CHƯA thử: đẩy thật lên HTsoft (phiếu bán và phiếu hoàn mang mã của BTsoft).

## 8. Triển khai

Phải đưa lên CÙNG LÚC: `tgs_pos`, `tgs_shop_management`, `tgs-bc-tk`,
`tra-cuu-hoa-don-dien-tu`, `tgs_htsoft_connector` (chỉ file
`includes/class-tgs-htsoft-invoice.php` — KHÔNG đè `config.php` của máy chủ). Sau khi lên, mọi shop ở chế độ `bt`: đơn kế tiếp là
`{mã shop}BT10000`, hoàn `{mã shop}.B00001`. Shop nào cần nối số phần mềm cũ thì
bật công tắc và đặt số kế thừa TRƯỚC khi bán đơn đầu tiên.

## Số đã giữ mà đơn không lưu: cấp lại, không để thủng (09/10/2026)

Số phiếu bị tiêu ngay lúc bấm Thanh toán, trước khi đơn nằm trong sổ. Đơn không
thành (khách quét QR rồi bỏ, QR hết hạn, bấm Huỷ ở màn QR để chia lại tiền, lỗi
giữa chừng) thì số đó từng mất hẳn — Bảo Hà 09/10: 20514 → 20516, mất 20515.

Nay mỗi số đã giữ được ghi vào option `<bộ đếm>_resv` (ví dụ
`tgs_pos_sale_seq_ht_resv`): `số => {t: lúc giữ, o: checkout_token}`.

| Tình huống | Số đó đi đâu |
|---|---|
| Đơn lưu xong | Dòng giữ tự bị dọn (mã đã có trong sổ phiếu bán) |
| Đơn hỏng, có gọi `release_sale_sequence()` | Cấp lại ngay cho đơn kế tiếp |
| Bỏ ngang, không ai báo | Quá 15 phút (`RESV_TTL`, filter `tgs_pos_sale_code_reservation_ttl`) thì cấp lại |
| Chính giỏ hàng đó bấm lại | Lấy lại đúng số của mình, không tốn số mới |

`peek()`, `issue_sale()`, `claim_sale_sequence()` đều ưu tiên số bỏ dở nhỏ nhất
trước khi đụng bộ đếm. Mọi thay đổi đi trong `GET_LOCK` theo shop.

Cái giá: số được lấp có thể lập SAU vài số lớn hơn nó (20515 lập sau 20517).
TTL phải dài hơn đời mã QR (5 phút). Đơn QR xác nhận muộn hơn TTL mà số đã bị
đơn khác lấy thì chốt chặn ở `create_order` tự đổi sang mã mới.

Đã thử: 8 tiến trình × 20 lượt, 1/4 bỏ ngang → 146 phiếu, không trùng, không sót.
Xem các số đang giữ: `tools/kiem-tra-ma-phieu.php --blog=<id>`.

## Chốt số ở bước cuối, lúc đơn ghi vào sổ (09/10/2026 — cách đang chạy)

Phần "sổ giữ số" ở trên là lưới đỡ; đường chính của POS nay KHÔNG giữ số trước:

- `save_order` chỉ lấy mã DỰ KIẾN bằng `peek()` (không tăng bộ đếm) để in vào
  nội dung QR. Không còn gọi `claim_sale_sequence()` ở đó.
- `TGS_POS_Order_Handler::create_order()` — đã cầm `GET_LOCK` theo shop và đã mở
  transaction — gọi `TGS_POS_Sale_Code::final_sale_code()` ngay trước khi ghi
  phiếu bán, với MỌI hình thức thanh toán. Số thật = số bỏ dở nhỏ nhất (nếu có),
  không thì bộ đếm + 1.
- Đơn hỏng ở bước cuối → ROLLBACK → bộ đếm lùi theo (wp_options phải là InnoDB).
  Khách bỏ QR / QR hết hạn / lỗi kiểm tra trước đó → chưa tới bước này, không tốn số.

Hệ quả: dãy mã liền và tăng đúng theo thứ tự ghi sổ. Đơn QR có thể mang mã khác
mã in trong nội dung chuyển khoản nếu máy khác ra đơn trước trong lúc khách quét.

Đã thử: bán thật qua `save_order` (đơn lỗi không tốn số; tab gửi mã cũ / mã nhảy
cóc vẫn nhận đúng số tới lượt) và 8 tiến trình cùng lúc, 1/6 bỏ ngang, 1/5
ROLLBACK ở bước cuối → 82 phiếu, không trùng, không sót, không chạy lùi.
