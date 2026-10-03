# TGS Cron — bộ hẹn giờ chạy việc tự động (đặt trên hosting riêng)

> Dựng ngày 03/10/2026. Phía hosting đã chạy; việc đầu tiên: **kiểm tra gửi thuế → báo Zalo** (mục 7).

## 1. Nó là gì

Một app PHP nhỏ đặt trên **hosting BKNS** (tách khỏi server chính). Mỗi phút nó xem việc nào đến giờ thì
**gọi một địa chỉ (URL) trên server chính**, ghi lại kết quả. Việc thật (kiểm tra gửi thuế, đồng bộ…) vẫn do
code trên server chính làm — hosting chỉ là cái đồng hồ + sổ nhật ký.

```
Hosting BKNS (dientuchinhhang.com)                 Server chính (multisite tgs)
  cron cPanel mỗi phút → runner.php   ──HTTPS + khoá──▶  đầu nhận của từng việc
  giao diện: lịch, nhật ký, chạy tay  ◀──── JSON ─────   (tự chia lô, tự giới hạn thời gian)
```

Vì sao đặt ngoài: không phụ thuộc WP-Cron (WP-Cron chỉ chạy khi có người vào web), có giao diện xem lịch và
nhật ký, và server chính chậm/sập thì nhìn nhật ký là biết.

## 2. Ở đâu

| Thứ | Vị trí |
|---|---|
| Trang quản lý | `https://dientuchinhhang.com/public/cron/` (đăng nhập bằng mật khẩu riêng của app) |
| Giao diện trên hosting | `/home/dientuch/public_html/public/cron/index.php` |
| Lõi + bộ chạy (ngoài vùng web) | `/home/dientuch/cron-app/lib.php`, `runner.php` |
| Dữ liệu | `/home/dientuch/cron-app/data/` — `config.json`, `jobs.json`, `logs/Y-m-d.jsonl`, `heartbeat` |
| Mã nguồn gốc (máy dev) | `C:\xampp\htdocs\tgs-cron\` → đóng gói `tgs-cron.zip` |
| cPanel | `cp123007.bkdata.vn:2083`, tài khoản `dientuch`, IP `103.74.123.7` |
| DNS tên miền | Quản lý ở trang khách hàng BKNS (`my.bkns.net` → Quản lý dns), **không** ở cPanel |

Không dùng database: tất cả là file JSON. Nhật ký giữ 30 ngày.

**Dòng cron trong cPanel (Cron Jobs, mỗi phút):**

```
* * * * * /usr/local/bin/php /home/dientuch/cron-app/runner.php >/dev/null 2>&1
```

## 3. Dùng hằng ngày

- **Danh sách việc**: kết quả lần gần nhất (OK / LỖI ×n), lần chạy tới, nút **▶ Chạy ngay**, Sửa, Bật/Tắt, Xoá.
- **Nhật ký**: từng lần chạy, lọc theo ngày / việc / chỉ lần lỗi, bấm "Xem phản hồi" để thấy server trả gì.
- **Cài đặt**: 6 mục kiểm tra hệ thống, dòng lệnh cron, múi giờ, địa chỉ báo lỗi, đổi mật khẩu.
- Góc trên phải **"● Cron đang chạy"** (xanh) = cPanel vẫn gọi đều. Chuyển đỏ = cron cPanel ngừng → vào cPanel xem.

### Thêm một việc

| Ô | Điền |
|---|---|
| Tên việc | Tên dễ hiểu |
| Địa chỉ gọi (URL) | Đầu nhận trên server chính |
| Cách gọi | POST (mặc định) |
| Chờ tối đa | Giây, tối đa 280 |
| Khoá bí mật | Gửi kèm ở header `X-Cron-Key` |
| Lịch chạy | "Mỗi N phút" (+ khung giờ) **hoặc** "các giờ cố định" (vd `08:00, 21:30`); chọn thứ trong tuần |
| Coi là thành công khi… | Bỏ trống = HTTP 2xx và JSON không có `success:false` |

Việc mới tạo chờ đủ một chu kỳ mới chạy lần đầu; muốn thử ngay thì bấm **▶ Chạy ngay**.

## 4. Quy ước viết đầu nhận bên server chính

Mỗi việc = một địa chỉ riêng, làm **đúng một việc**.

1. **Kiểm khoá trước tiên**: so header `X-Cron-Key` với khoá lưu ở server chính bằng `hash_equals`. Sai → trả 403, không làm gì.
   Nên chặn thêm theo IP hosting `103.74.123.7`.
2. **Tự giới hạn**: mỗi lần gọi chỉ làm ~20–30 giây hoặc vài shop rồi dừng, lần sau làm tiếp (lưu con trỏ "đang tới shop nào").
   Không quét 70 shop trong một lần gọi.
3. **Trả JSON**: `{"success": true|false, "message": "tóm tắt ngắn", ...}`. `message` hiện thẳng ở cột kết quả.
4. **Gọi lặp phải an toàn**: lần gọi bị trùng / gọi lại không được gây sai (không gửi 2 lần, không ghi trùng).
5. **Không làm đầu nhận kiểu "chạy lệnh tuỳ ý"**. Việc có hệ quả pháp lý (phát hành hoá đơn Viettel…) mặc định chỉ
   kiểm tra + báo; muốn tự động thật thì phải được chủ hệ thống duyệt riêng.

## 5. Bảo mật

- Hosting **chỉ giữ khoá gọi đầu nhận**. Không để mật khẩu database, tài khoản Viettel, HTsoft ở đây.
- Lộ khoá → đổi khoá ở server chính + sửa lại ở việc tương ứng.
- App: mật khẩu băm, sai 5 lần khoá 10 phút, chống giả mạo form, dữ liệu nằm ngoài vùng web.
- Hosting dùng chung tài khoản với web Laravel ở `dientuchinhhang.com`. Web đó bị xâm nhập thì file app cũng lộ →
  giữ web đó gọn và cập nhật.

## 6. Giới hạn cần nhớ

- Hosting chia sẻ: sập / bảo trì thì việc không chạy và **app không tự báo được**. Chỉ giao việc lỡ một nhịp cũng không sao.
- Các việc chạy **lần lượt**; mỗi vòng tối đa ~4 phút, mỗi lần gọi tối đa 280 giây.
- Gia hạn hosting trước **07/05/2027** — hết hạn là mọi việc ngừng.

## 7. Các việc đang có (đầu nhận bên server chính)

Mã: `tgs_pos/functions/class-tgs-pos-cron-api.php` (kiểm khoá + các việc) và
`tgs_audit_log/includes/integrations/integration-cron-tax-unsent.php` (gửi Zalo).

**Lấy khoá + địa chỉ để dán vào app cron** (chỉ super admin):
`https://<site bất kỳ>/wp-admin/admin-ajax.php?action=tgs_pos_cron_info` — lần đầu mở tự sinh khoá; có link "Đổi khoá mới".

| Việc | Địa chỉ | Làm gì |
|---|---|---|
| `ping` | `/wp-json/tgs-pos/v1/cron/ping` | Thử kết nối + khoá |
| `tax-unsent` | `/wp-json/tgs-pos/v1/cron/tax-unsent` | Quét shop đang áp dụng thuế, báo Zalo shop còn chứng từ chưa có số hoá đơn. **Chỉ đọc**, không gửi gì cho Viettel |
| `vat-htsoft` | `/wp-json/tgs-pos/v1/cron/vat-htsoft` | Phiếu bán / phiếu hoàn **đã có số hoá đơn điện tử mà chưa đẩy VAT lên HTsoft** thì tự đẩy (gọi `push_invoice_vat` / `push_return_vat` như nút "Đẩy VAT hàng loạt lên HTsoft" của tgs-bc-tk). **Có ghi lên HTsoft.** Không đẩy lại phiếu đã xong |
| `vat-db` | `/wp-json/tgs-pos/v1/cron/vat-db` | Phiếu **đã đẩy VAT HTsoft mà chưa vào DB VAT** thì clone sang DB VAT kê khai. **Có ghi sang DB VAT.** Chạy ban đêm theo lô |
| `alert` | `/wp-json/tgs-pos/v1/cron/alert?key=<khoá>` | Nhận báo lỗi từ app cron → Zalo người phụ trách (dán vào app cron → Cài đặt → Địa chỉ báo lỗi) |

### Luật của `tax-unsent`

- Shop quét: bảng `wp_global_vat_shops` (màn "Shop áp dụng thuế" của tgs-bc-tk), đang áp dụng.
- Chứng từ: **chỉ trong ngày**; phiếu bán đã duyệt **bỏ bill Z** + phiếu điều chỉnh giảm (hoàn hàng) — cùng phạm vi
  "Phiếu thường (bỏ nội bộ)" của màn Quản lý phiếu xuất bán (VAT).
- Xong = trạng thái done/issued **và có số hoá đơn**. `skipped` không tính. Trạng thái lỗi → "gửi lỗi". Còn lại → "chưa gửi".
- Phiếu tạo trong 15 phút gần nhất chưa tính (nhân viên còn đang bấm gửi) — filter `tgs_pos_cron_tax_grace_min`.
- Zalo: sự kiện **"Cảnh báo shop chưa gửi thuế xong (quét tự động)"** ở trang *Gửi Zalo theo sự kiện* — mỗi shop bật + chọn
  nhóm (mặc định TẮT). Tin **gom theo nhóm**: 1 nhóm 1 tin liệt kê mã shop – tên – số lỗi / chưa gửi, không ghi mã phiếu;
  dài quá giới hạn thì tách 2–3 tin. Shop đã gửi hết thì không báo.
- Thử mà không gửi Zalo: thêm `notify=0` vào "Dữ liệu gửi kèm" của việc.

### Luật của `vat-htsoft`

- Cùng danh sách shop áp dụng thuế; shop **tắt công tắc đẩy VAT** thì bỏ qua (ghi chú "shop tắt đẩy VAT").
- Chọn phiếu: trong ngày (tham số `days=1..7`), hoá đơn `done` + có số, mã phiếu **không còn là BT** (đã lên HTsoft),
  bỏ bill Z, và `advance_meta.htsoft_vat.state` ≠ `done`. Phiếu đang `error` được thử lại.
- Mỗi lần gọi tối đa 60 phiếu / 40 giây (`limit`), còn lại để lần sau. Khoá sổ → bỏ qua.
- Có phiếu đẩy lỗi → lần chạy tính là LỖI (hiện đỏ, tính vào báo lỗi liên tiếp).
- Thử không đẩy: `dry=1` ở "Dữ liệu gửi kèm" (chỉ đếm).

### Luật của `vat-db` (bước cuối, chạy ban đêm)

- Chọn phiếu: phiếu bán + phiếu hoàn (bỏ bill Z) **đã đẩy VAT HTsoft** (`htsoft_vat.state = done`), mã không còn BT, mà
  nhật ký DB VAT (`TGS_BCTK_VatDb_Log`) chưa ghi thành công. Đẩy bằng `clone_invoice_to_vat` + ghi nhật ký y như nút tay,
  nên kết quả hiện luôn ở cột "Trạng thái DB VAT".
- Ngày xử lý: gọi lúc **00:00–06:59 → phiếu NGÀY HÔM TRƯỚC**; còn lại → hôm nay. Ép ngày: `date=2026-10-03`.
- Mỗi lần gọi làm một lô ~45 giây (`budget`, `limit`), trả `left` = số còn lại. Muốn chạy "tối đa 30 phút" thì đặt lịch
  **mỗi 1 phút trong khung 30 phút**; hết việc thì các lần gọi sau chỉ trả "không còn phiếu".
- **Không cố đẩy khi bị từ chối**: 3 phiếu lỗi liên tiếp → DỪNG, nghỉ 45 phút (hết khung hiện tại). Phiếu đã thử mà chưa
  được cũng chờ 45 phút mới thử lại (tức khung giờ kế). Trong lúc nghỉ, lần gọi trả LỖI "Đang tạm nghỉ…" → Zalo báo 1 lần.
- **Zalo người phụ trách mỗi ĐỢT** (đợt = các lần gọi liền nhau, cách nhau ≤ 20 phút): lúc bắt đầu (cần đẩy bao nhiêu),
  lúc xong (đẩy được / lỗi / bỏ qua / chờ đợt sau) hoặc lúc phải dừng; đợt trước hết khung mà chưa xong thì báo bù ở đầu
  đợt sau. Không có phiếu nào cũng báo 1 tin "đã đủ". `dry=1` không gửi Zalo.
- 4 việc trong app cron, cùng địa chỉ, chờ tối đa 120 giây: 23:30–23:59 · 04:00–04:30 · 05:00–05:30 · 06:00–06:30.
- Thử không đẩy: `dry=1`. Bỏ qua trạng thái nghỉ: `force=1`.

Còn để sau: tự tra số Viettel cho đơn treo; subdomain `cron.dientuchinhhang.com` không dùng (có thể xoá).

### Khi tăng số shop (10 → 70)

Số đo 03/10/2026 với 10 shop (~350 phiếu/ngày): kiểm tra thuế ~1 giây/lần; đẩy DB VAT ~2,5 giây/phiếu.
Ước cho 70 shop (~2.450 phiếu/ngày): kiểm tra thuế ~7 giây; DB VAT ~2 giờ 15 phút — vẫn trong khung 23:30–05:30.
Việc cần làm khi lên 70 shop: gõ `budget=55` vào "Dữ liệu gửi kèm" của việc DB VAT (mỗi lần gọi làm 55 giây).
Nhật ký DB VAT (tgs-bc-tk `class-bctk-vatdb-log.php`) đã chia file theo tháng + chỉ đọc khoá cần hỏi + tự xoá sau 6 tháng,
nên không phình theo số shop.

## 8. Cập nhật / cài lại app

1. Sửa mã ở `C:\xampp\htdocs\tgs-cron\`, thử tại `http://localhost/tgs-cron/public_html/cron/`.
2. Đóng zip với đường dẫn bên trong là `public_html/public/cron/index.php` và `cron-app/…`.
3. cPanel → File Manager → up zip vào `/home/dientuch` → Extract tại `/home/dientuch` (ghi đè). Thư mục `data/` không nằm
   trong zip nên lịch và nhật ký giữ nguyên.

## 9. Lỗi đã gặp khi dựng (để khỏi mất công lần sau)

| Hiện tượng | Nguyên nhân | Cách xử lý |
|---|---|---|
| Mở `/cron/` bị chuyển sang `/public/cron` rồi 404 | Web gốc là **Laravel**, mọi địa chỉ bị đẩy vào `public_html/public/` | Đặt giao diện ở `public_html/public/cron/` |
| AutoSSL báo "does not resolve" cho subdomain | DNS do BKNS quản lý, subdomain chưa có bản ghi A | Thêm bản ghi A ở `my.bkns.net`; sau đó chờ tới ~2 giờ vì máy chủ còn nhớ kết quả cũ |
| MultiPHP Manager ghi PHP 7.4 nhưng web chạy 8.1 | Cấu hình riêng của hosting | Không cần đổi; app chạy được từ PHP 7.4 |
| Góc phải báo "Cron chưa bật" | Chưa thêm dòng cron ở cPanel | Thêm dòng ở mục 2 |
