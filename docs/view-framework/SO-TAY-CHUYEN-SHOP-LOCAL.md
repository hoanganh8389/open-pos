# Sổ tay chuyển shop sang chế độ "local" (website ghi đơn gốc)

Dành cho: **quản trị mạng** (người có quyền trang mạng WordPress) và **quản lý cửa hàng**.
Viết từ buổi diễn tập 30/12/2026 trên máy local (WP tạm + kế toán giả), sau bản sửa PR open-pos #316 và open-ketoan-bridge #74.

> Nói ngắn: shop "ketoan" thì máy bán gửi đơn thẳng cho kế toán. Shop "local" thì **website ghi đơn trước**, rồi website
> gửi dần sang kế toán qua **hộp thư đi**. Kế toán sập vẫn bán; máy mất mạng vẫn bán tiền mặt bằng số bill website cấp sẵn.

---

## 1. Kiểm trước khi chuyển (quản trị mạng)

Làm hết các dòng dưới, dòng nào chưa đạt thì **chưa chuyển**.

| # | Kiểm gì | Lệnh / chỗ xem | Đạt khi |
|---|---|---|---|
| 1 | Shop có mã chi nhánh ở cầu nối | `wp tgs-acc status --shop=<id blog>` | dòng "chi nhánh" ra mã (vd `CN01`), **không** phải "(chưa có)". Thiếu thì quét BH10 lỗi `tgs_ketoan_no_shop`. Sửa: điền mã chi nhánh của site (option `tgs_acc_branch_code` hoặc hằng `TGS_ACC_BRANCH_CODES`). |
| 2 | Nối được kế toán | `wp tgs-acc connection --shop=<id blog>` | xanh |
| 3 | Đã kéo danh mục (cron cầu nối), khuyến mãi, **hình thức thanh toán** | `wp tgs-acc masterdata --shop=<id blog>` (khuyến mãi, hạn mức, hình thức thanh toán…) | có hàng, có CTKM, có hình thức (TM/CK/QR…). Thiếu hình thức thì máy chỉ bán được tiền mặt (lỗi `PAYMENT_METHOD_NOT_ALLOWED`). |
| 4 | Shop nhiều kho đã đặt kho mặc định | màn kho của shop | có kho mặc định |
| 5 | Bật tài khoản quét BH10 | `wp tgs-pos sweep-account enable --shop=<id blog>` | báo bật, ra tên tài khoản quét |
| 6 | Không còn ca mở | màn ca trên POS | mọi ca đã chốt (còn ca mở thì trang mạng từ chối đổi) |
| 7 | Đã giao quyền giảm tay / quà tay (nếu cần) | trang mạng "POS React" → mục vai trò được giảm tay / quà tay | đúng danh sách vai trò (mặc định rỗng = không ai) |
<!-- [2026-12-31 Võ Hoàng] mục 8–11 rút từ diễn tập với kế toán thật 31/12 (đóng góp) -->
| 8 | **Mã shop website = mã chi nhánh kế toán** | mã site của shop (`wp_blogs.tgs_site_code`, màn quản trị mạng) so với mã chi nhánh ở kế toán | trùng từng ký tự (vd cùng `CN01`). Lệch thì đơn / phiếu gửi sang sai chi nhánh hoặc bị từ chối. |
| 9 | **Kho quà đã khai ở BH17** | kế toán → BH17 (cài đặt POS) → kho quà của chi nhánh | có kho quà. Chưa khai thì đơn có quà gửi sang kế toán bị lệch kho. |
| 10 | **Tồn đầu kỳ đã nhập tay ở website** | so tồn từng mã ở website với tồn ở kế toán cùng ngày | khớp. Tồn đầu kỳ của kế toán **không** chép về website; phải nhập tay trước khi chuyển, nếu không máy chặn bán quá tồn hoặc tồn website lệch. |
| 11 | **Phiếu mua hàng lập đúng màn MH** | phiếu mua của shop ở kế toán | phiếu mua lập ở màn mua hàng (số có tiền tố `mh:`) mới kéo về website. Phiếu lập qua màn chứng từ chung `/documents` (không có `mh:`) **không** kéo về — tồn website thiếu phần đó, phải lập lại đúng màn hoặc nhập tay. |

## 2. Các bước chuyển (quản trị mạng)

1. Vào **Quản trị mạng → Cài đặt → POS React** (`settings.php?page=tgs-pos-engine`).
2. Ở dòng của shop, chọn nguồn ghi đơn **local** → **Lưu**. Thấy "Đã lưu" và nhật ký ghi `ketoan → local` (người, giờ).
3. Báo thu ngân: mở `/pos/` của shop **khi có mạng**, rồi **F5 một lần** (để trình duyệt lưu sẵn trang bán dùng khi mất mạng).
4. Mở ca như thường. Bán thử 1 đơn tiền mặt nhỏ, kiểm số bill nối tiếp số cũ của shop (cùng dãy `…BT…`).

**Không chuyển nhiều shop một lúc.** Làm từng shop, theo dõi 1–2 ngày rồi mới làm shop tiếp theo.

## 3. Thu ngân thấy gì

- Bán, in bill, khuyến mãi, quà bill Z, tạo khách, hoàn / đổi, QR: **như cũ**.
- Ghi nợ: bị chặn (luật TGS: thu đủ, không nợ, không dư) — báo "không cho ghi nợ".
- Voucher và điểm (G10, 02/01/2027): **dùng được khi website gọi được kế toán**. Lúc bấm thanh toán, website gửi ngay đơn sang kế toán
  (phiên của thu ngân); kế toán kiểm + trừ voucher / điểm như hôm nay. Kế toán không trả lời / lỗi → báo "Voucher / điểm cần kết nối kế
  toán…", bỏ voucher / điểm thì vẫn bán. Kế toán từ chối (voucher đã dùng, không đủ điểm…) → hiện đúng câu của kế toán. Đơn voucher / điểm
  chỉ thu tiền mặt / chuyển khoản / thẻ (không QR chờ tiền, không ghi nợ), không kèm đổi hàng. Xem mục 5.6.
- Máy mất mạng: hiện dải vàng **"Đang bán mất mạng"** và "Còn N số phiếu dự trữ". Chỉ thu **tiền mặt**. Có mạng lại máy tự gửi bù.
- Hết số dự trữ khi đang mất mạng: báo "máy đã hết số bill website cấp sẵn: không bán tiếp được". Không in số giả.
- Hoàn / đổi vượt quyền: chờ người duyệt ở màn **"Duyệt trả / đổi"** của shop.

Lưu ý cho thu ngân:
- **Không xoá dữ liệu trình duyệt** khi máy còn đơn chưa gửi (dải vàng "Còn đơn mất mạng chưa gửi").
- Mỗi trình duyệt / hồ sơ trình duyệt mới = một "máy" mới = website giữ thêm 200 số bill cho máy đó. Dùng cố định một trình duyệt.
- Trả hàng có quà kèm: phải trả cả quà theo tỷ lệ (luật như kế toán). Ví dụ mua 3 hộp được 1 quà, trả 1 hộp thì vẫn phải trả quà
  (giữ 2 hộp không còn đủ điều kiện quà). Máy báo `POS_GIFT_REQUIRED` nếu thiếu quà.
- Lượt khuyến mãi khi trả hàng (chốt anh Hoàng 31/12: **giữ đúng như kế toán**, là thiết kế, không phải lỗi): trả **một phần** đơn
  (kể cả trả cả quà) thì **không** thu lại lượt / suất đã dùng; trả **hết** hàng mua của đơn thì trả lại lượt của đơn đó.
  Kế toán (Core) làm y như vậy, nên hạn mức ở website và kế toán không lệch.

## 4. Kiểm hằng ngày (quản lý cửa hàng / quản trị mạng)

### 4.1 Hộp thư đi (đơn website gửi sang kế toán)

Xem: màn bán → menu **Thiết lập → Hộp thư và đối soát** (`/pos/local-sync`; chỉ quản trị shop / quản trị mạng, chỉ hiện ở shop local hoặc shop đã có hộp thư). Đường REST vẫn dùng được: `GET /wp-json/tgs-pos/v1/local-outbox`.

| Trạng thái | Nghĩa | Làm gì |
|---|---|---|
| `pending` (màn ghi "Chờ gửi") | vừa ghi, chờ gửi | không cần làm gì, thường hết trong vài phút |
| "Chờ kế toán" | vẫn là `pending` ở máy chủ nhưng đang chờ kế toán (sập / khoá kỳ / quá giờ / chưa bật cầu nối): `waits` > 0 hoặc lỗi `UNREACHABLE:` / `PERIOD_LOCKED:`; **không tính lần thử** | chờ kế toán lên lại; tự gửi |
| `sent` | kế toán đã nhận | xong |
| `dead` ("Hỏng") | kế toán từ chối hẳn (dữ liệu sai) | gọi quản trị: xem lý do, sửa rồi bấm **Gửi lại** trên màn (`POST /local-outbox/{id}/replay`) |

Cuối ngày mong muốn: **không còn dòng Chờ gửi / Chờ kế toán cũ, Hỏng = 0**.
Muốn gửi ngay: nút **Gửi ngay** trên màn (`POST /wp-json/tgs-pos/v1/local-outbox/run`).

### 4.2 Đối soát đêm (tự chạy 02:00 cho ngày hôm trước)

Xem: cùng màn **Hộp thư và đối soát** (khối "Đối soát đêm": mã nhóm theo mức Lỗi / Cảnh báo / Chỉ báo cáo, có câu giải thích; nút **Chạy đối soát** theo ngày). REST: `GET /wp-json/tgs-pos/v1/local-reconcile`; chạy tay: `POST /wp-json/tgs-pos/v1/local-reconcile/run`.
Đối soát cũng tự gọi quét BH10 (phiếu bán lập ở kế toán lúc website sập) — **quét trước rồi mới kiểm**, nên phiếu BH10 quá tồn vừa kéo về có
ngay trong báo cáo đêm đó. Hàng chờ xem quá tồn: `GET /wp-json/tgs-pos/v1/local-reconcile/reviews` (`?status=seen` xem dòng đã xem).

| Mã | Nghĩa dễ hiểu | Mức | Làm gì |
|---|---|---|---|
| `missing_ledger` | đơn có trong website nhưng thiếu sổ đơn | lỗi | báo kỹ thuật |
| `orphan_ledger` | sổ đơn có mà website không có đơn | lỗi | báo kỹ thuật |
| `duplicate_code` | một số bill dùng cho 2 đơn | lỗi nặng | dừng, báo kỹ thuật ngay |
| `ketoan_code` | đơn website mang số kiểu kế toán (BH/TL…) | lỗi | báo kỹ thuật |
| `missing_outbox` | đơn chưa có dòng hộp thư → kế toán sẽ không nhận | lỗi | báo kỹ thuật |
| `outbox_stale` | dòng hộp thư chờ quá lâu | cảnh báo | xem kế toán có sống không, chạy gửi ngay |
| `outbox_dead` | kế toán từ chối hẳn | lỗi | xem lý do, sửa, gửi lại |
| `outbox_forbidden` | kế toán trả **403 — thiếu quyền** (tài khoản gửi đơn của cầu nối không có quyền / chi nhánh ngoài phạm vi). Từ 31/12 website **không thử lại mãi** nữa: dòng hỏng ngay, lý do "Thiếu quyền — …" | lỗi | quản trị kế toán cấp quyền cho tài khoản cầu nối, rồi bấm **Gửi lại**. Lỗi 401 / 5xx / mất kết nối vẫn tự chờ và thử lại như cũ |
| `outbox_period_locked` | kỳ kế toán đã khoá, đơn không vào được | cảnh báo | kế toán mở kỳ hoặc quyết hướng xử lý |
| `unused_codes` | số bill đã giữ cho máy nhưng chưa dùng | **chỉ báo cáo** | không phải lỗi; nhiều quá là do nhiều trình duyệt mới |
| `code_no_order` | số bill đã ghi dùng nhưng không có đơn (đơn bị từ chối ở bước cuối, máy không gửi lại) | **chỉ báo cáo** | không phải lỗi; cùng loại "Số bill bị thiếu" |
| `code_mismatch` | số bill trên đơn khác số đã giữ | lỗi | báo kỹ thuật |
| `promo_limit_gap` / `promo_limit_over` | số lượt khuyến mãi lệch / vượt hạn mức | cảnh báo / lỗi | báo người lập CTKM |
| `promo_use_missing` | đơn có khuyến mãi mà thiếu phiếu đếm lượt | lỗi | báo kỹ thuật |
| `promo_quota_gap` / `promo_quota_over` | hạn mức số lượng quà / hàng giảm lệch / vượt | cảnh báo / lỗi | báo người lập CTKM |
| `promo_customer_over` / `promo_customer_unchecked` | vượt lượt theo khách / chưa kiểm được lượt theo khách | lỗi / cảnh báo | báo người lập CTKM |
| `fallback_missing_outbox` | đơn mất mạng gửi bù mà thiếu dòng hộp thư | lỗi | báo kỹ thuật |
| `offline_flag_rejected` | đơn gắn "bán mất mạng" nhưng máy lại có gọi website trong ±2 phút quanh giờ bán → website kiểm chặt như đơn có mạng và **từ chối** đơn (lệch giá / KM) | cảnh báo | xem có phải thu ngân giả mất mạng không |
| `offline_flag_ignored` | như trên nhưng đơn khớp nên website **vẫn nhận** như đơn có mạng (thường là mất mạng thật dưới 2 phút) | **chỉ báo cáo** | không phải lỗi, đối soát vẫn "ok" |
| `offline_review` | đơn mất mạng cần người xem lại | cảnh báo | quản lý xem |
| `qr_waiting` | đơn QR còn chờ tiền về | cảnh báo | kiểm tiền về, chốt hoặc huỷ đơn |
| `qr_manual` | đơn QR xác nhận tay, chưa đối chiếu sao kê | cảnh báo | đối chiếu sao kê ngân hàng |
| `bh10_oversold` | phiếu BH10 kế toán lập (lúc website sập) kéo về mà **bán quá tồn website** — website vẫn ghi, tồn ra âm. Mỗi dòng: số phiếu, mã hàng, kho, số bán, số còn lúc kéo về | cảnh báo (chờ xem) | quản lý soát lại tồn thực tế của mã đó (kiểm kê / phiếu nhập còn thiếu), xong bấm **Đã xem** (`POST /local-reconcile/reviews/{id}/seen`). Dòng còn chờ thì đêm nào cũng báo |

**Đối soát "ok" = báo cáo không có mã nào ngoài 3 mã chỉ báo cáo.** Máy chủ tính `ok = true` chỉ khi mọi mã có dòng đều thuộc danh sách
`TGS_POS_Local_Reconcile::INFO_KINDS`: `unused_codes`, `code_no_order`, `offline_flag_ignored`. **Mã mức cảnh báo cũng làm `ok = false`**
(cùng như mã mức lỗi) — cột "Mức" chỉ để xếp thứ tự và chọn chữ trên màn, không quyết định "ok".

Mã chặn "ok" (có từ một dòng là `ok = false`):

- Mức lỗi: `missing_ledger`, `orphan_ledger`, `duplicate_code`, `ketoan_code`, `missing_outbox`, `fallback_missing_outbox`, `outbox_dead`,
  `outbox_forbidden`, `code_mismatch`, `promo_use_missing`, `promo_limit_over`, `promo_quota_over`, `promo_customer_over`.
- Mức cảnh báo: `outbox_stale`, `outbox_period_locked`, `promo_limit_gap`, `promo_quota_gap`, `promo_customer_unchecked`, `offline_flag_rejected`,
  `offline_review`, `bh10_oversold`, `qr_waiting`, `qr_manual`.
- Mã lạ (chưa có trong sổ tay này) cũng chặn "ok"; màn hiện là cảnh báo "mã mới chưa có trong sổ tay — báo kỹ thuật".

Mã không chặn "ok" (chỉ báo cáo): `unused_codes`, `code_no_order` (số bỏ trống), `offline_flag_ignored` (đơn mất mạng ngắn website vẫn nhận, từ 31/12).

Ví dụ trong diễn tập: đối soát báo `offline_flag_rejected` (do mất mạng thử < 2 phút) và `qr_waiting` → **`ok = false`**. Đó là đúng thiết kế,
không phải lỗi hệ thống: quản lý xem từng dòng. `qr_waiting` hết khi đơn QR được chốt hoặc huỷ; `offline_flag_rejected` là việc đã xảy ra
trong ngày (không có nút "đã xem"), nên chạy lại đối soát cho ngày đó vẫn `ok = false`.

## 5. Xử lý sự cố

### 5.1 Kế toán sập
- Shop local **vẫn bán bình thường** (đã thử: bán qua giao diện, đơn 201).
- Dòng hộp thư hiện "Chờ kế toán" (vẫn `pending`, đếm `waits`), không tính lần thử. Kế toán lên lại thì tự gửi (giãn chờ dần; muốn nhanh thì chạy gửi ngay).
- Sau khi kế toán lên: kiểm hộp thư về 0 Chờ gửi / Chờ kế toán, Hỏng = 0; chạy đối soát.

### 5.2 Website (WP) sập
1. Shop bán ở kế toán: lập **phiếu bán BH10** trên kế toán như quy trình dự phòng.
2. Website lên lại: đối soát đêm tự quét BH10 về; muốn ngay thì chạy `wp tgs-acc bh10-sweep --shop=<id blog>`.
3. Kiểm: lần quét đầu `applied = số phiếu`; quét lại `applied = 0` (không ghi trùng). Tồn kho website trừ theo phiếu.
   Phiếu bán quá tồn website vẫn ghi (tồn âm), cột `oversold` của lệnh quét đếm số mã hàng quá tồn; đối soát báo `bh10_oversold` để quản lý xem.
4. BH10 **không** vào hộp thư (kế toán đã có) và **không** tính vào ca POS.
5. Quét lỗi `tgs_ketoan_no_shop` = shop chưa có mã chi nhánh (xem mục 1 dòng 1).

### 5.3 Máy mất mạng
- Máy bán tiền mặt bằng số bill website cấp sẵn (mỗi máy giữ 200 số, hạn 7 ngày; máy giữ sẵn khoảng 50 số trong trình duyệt và tự xin thêm khi còn dưới 20).
- Tải lại trang hay mở tab mới vẫn bán được (nếu đã F5 một lần khi có mạng — mục 2 bước 3).
- Có mạng lại: máy tự gửi bù; mỗi đơn vào website đúng một lần, giữ đúng giờ bán.
- Đơn mất mạng không dùng được QR / chuyển khoản / voucher / điểm.

### 5.4 Đơn đổi có quà nằm ở "Đơn mất mạng chờ duyệt"
Đơn đổi hàng có quà có thể bị kế toán ghi sổ rồi đưa vào chờ duyệt vì lệch kho (quà xuất kho quà, kế toán so kho khác).
Chốt anh Hoàng 31/12: **chấp nhận, quản lý duyệt tay**. Cách duyệt:
1. Người có quyền "Duyệt đơn bán lúc mất mạng bị lệch" (chủ đơn vị, kế toán trưởng) vào kế toán → **Bán hàng → Đơn bán máy POS (BH13)**.
2. Chọn thẻ **Đơn mất mạng chờ duyệt (n)**; lọc kỳ / chi nhánh nếu cần.
3. Bấm dòng đơn để xem cột **Lý do**; đúng là đơn đổi có quà lệch kho thì tích dòng → **Duyệt**, ghi chú (vd "đổi có quà, lệch kho quà") → xác nhận.
4. Đơn đã ghi sổ theo tiền đã thu; duyệt chỉ đóng việc, không sửa đơn. Cần điều chỉnh kho thì lập chứng từ khác (phiếu chuyển / phiếu kế toán).

### 5.5 Hết dải số
- Có mạng: máy tự xin dải mới, thu ngân không thấy gì.
- Đang mất mạng mà hết số: **không bán tiếp được** (không in số giả). Nối mạng lại hoặc dùng máy khác còn số.
- Báo cáo "Số bill bị thiếu" trong dãy là do số giữ cho máy chưa dùng hết (`unused_codes`), không phải mất đơn.

### 5.6 Voucher / điểm (G10)
- Kế toán sập hoặc máy mất mạng: voucher / đổi điểm **bị chặn** (có câu báo), đơn thường vẫn bán. Điểm của đơn bán lúc kế toán sập được
  cộng khi đơn tới kế toán (gửi lại không cộng hai lần).
- Đơn voucher / điểm kế toán đã nhận thì hộp thư ghi luôn `sent` (không gửi lại). Gửi lại cùng đơn không trừ voucher hai lần.
- Đơn voucher đã tới kế toán mà website ghi lỗi (hiếm) hoặc kế toán nhận nhưng máy không nhận được trả lời (quá giờ): xem đối soát đêm —
  đơn có ở kế toán mà không có ở website, hoặc hộp thư `dead` do trùng id. **Không tự hoàn voucher**; quản lý xử lý tay theo đối soát.
- Tắt riêng một shop (về chặn như trước G10): `wp tgs-pos local-voucher disable --shop=<id blog>` (bật lại: `enable`; xem: `status`).
  Tắt cả mạng: `define('TGS_POS_LOCAL_VOUCHER', false);` trong wp-config. Thu ngân F5 `/pos/` sau khi đổi.
- Kế toán không tự phát voucher "lần mua sau" cho đơn của shop local (đơn mang `offlineCreatedAt`).

## 6. Quay về chế độ "ketoan"

1. Chốt mọi ca của shop.
2. Kiểm hộp thư: không còn Chờ gửi / Chờ kế toán / Hỏng (gửi hết hoặc xử lý xong dòng Hỏng). Các máy không còn đơn mất mạng chưa gửi.
3. Chạy đối soát, không còn mã mức lỗi (còn mã cảnh báo thì báo cáo vẫn `ok = false` — xem §4.2; quản lý xem hết từng dòng).
4. Trang mạng **POS React** → chọn nguồn **ketoan** → **Lưu**. Nhật ký ghi `local → ketoan`.
5. Thu ngân F5 `/pos/`: máy gọi kế toán như trước (trình duyệt tự gỡ trang lưu sẵn của chế độ local).
6. Đơn đã ghi ở website vẫn còn nguyên; đối soát đêm vẫn chạy cho tới khi hết việc của bảng đơn website.

## 7. Giới hạn đã biết

- **Voucher và điểm** (G10): chỉ dùng khi kế toán trả lời; không kèm QR chờ tiền / ghi nợ / đổi hàng (mục 5.6).
- **Hàng chờ hoá đơn (G9c)** chưa làm.
- **BH10 bán quá tồn**: quét vẫn ghi và tồn website ra âm (kế toán là gốc của BH10). Từ 31/12/2026 có cờ quá tồn trên phiếu + hàng chờ xem,
  đối soát báo `bh10_oversold` (diễn tập: bán 10 khi tồn 3 → tồn −7, một dòng chờ xem "bán 10 / còn 3"; quét lại không thêm dòng).
- **Kéo khuyến mãi cần khoá chung của mạng**: cầu nối kéo chương trình khuyến mãi về bảng mạng `tgs_pos_promo_*` chỉ từ site chính,
  bằng khoá kế toán dùng chung cho cả mạng. Nếu đổi sang mỗi site một khoá riêng thì việc kéo không chạy được (shop `local` không có
  chương trình mới); bảng mạng cũng dùng chung cho mọi shop trong mạng, không tách theo đơn vị. Hiện mạng dùng khoá chung nên chạy đúng.
  Chốt anh Hoàng 31/12: không sửa mã, ghi nhận là giới hạn — **không đổi sang khoá riêng từng site** khi còn shop `local`.
- **Lượt khuyến mãi khi trả một phần đơn không thu lại** (như kế toán) — xem mục 3.
- **Đơn đổi có quà lệch kho** vào chờ duyệt ở kế toán — quản lý duyệt tay (mục 5.4).
- Đã diễn tập với kế toán thật 31/12 (các mục 8–11 ở bảng 1 rút từ buổi này).
