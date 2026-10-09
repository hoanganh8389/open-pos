# TGS Cron — bộ hẹn giờ chạy việc tự động (đặt trên hosting riêng)

> Dựng ngày 03/10/2026. Đang chạy thật 4 việc (mục 7). **Người mới muốn thêm việc cron: đọc mục 4.**

**Đọc nhanh theo nhu cầu**

| Bạn muốn | Đọc |
|---|---|
| Biết nó là gì, nằm ở đâu | Mục 1, 2 |
| Xem / bật tắt / đổi lịch một việc | Mục 3 |
| **Viết thêm một việc cron mới** | **Mục 4** |
| Biết các việc đang chạy làm gì, luật ra sao | Mục 7 |
| Cài lại app trên hosting | Mục 8 |
| Gặp lỗi lạ | Mục 9 |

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

## 4. Viết thêm một việc cron mới (làm theo là chạy)

Khung dùng chung đã có sẵn trong `tgs_pos/functions/class-tgs-pos-cron-api.php`: kiểm khoá, mở đường qua lớp chặn REST,
bắt lỗi, trả JSON. **Bạn chỉ viết một hàm** làm việc của mình rồi đăng ký tên cho nó.

### Bước 1 — Viết hàm và đăng ký (đặt ở plugin nào cũng được)

```php
// Đăng ký việc: tên việc (chữ thường, số, gạch ngang) => hàm xử lý
add_filter('tgs_pos_cron_jobs', function ($jobs) {
    $jobs['ten-viec-moi'] = 'my_cron_ten_viec_moi';
    return $jobs;
});

// Tên + lịch gợi ý: để trang "khoá & địa chỉ" tự hiện dòng của việc này
add_filter('tgs_pos_cron_job_info', function ($info) {
    $info['ten-viec-moi'] = ['label' => 'Mô tả ngắn việc này làm gì', 'schedule' => 'Mỗi 30 phút, 08:00–22:00'];
    return $info;
});

function my_cron_ten_viec_moi(WP_REST_Request $req)
{
    $dry      = (string) $req->get_param('dry') === '1';                 // dry=1: chỉ đếm, KHÔNG ghi gì
    $limit    = max(1, min(300, (int) ($req->get_param('limit') ?: 60)));  // tối đa bao nhiêu mục mỗi lần gọi
    $deadline = microtime(true) + 40;                                    // mỗi lần gọi làm tối đa ~40 giây

    $found = 0; $done = 0; $error = 0; $left = 0; $errs = [];

    foreach (TGS_POS_Cron_Api::vat_shops() as $shop) {                   // danh sách shop đang áp dụng thuế
        $switched = false;
        if (get_current_blog_id() !== (int) $shop['blog_id']) {
            switch_to_blog((int) $shop['blog_id']);                      // vào đúng shop để đọc bảng của shop đó
            $switched = true;
        }
        try {
            foreach (my_tim_muc_can_lam() as $item) {                    // CHỈ lấy mục CHƯA xong (lọc ngay từ SQL)
                $found++;
                if ($dry || $done + $error >= $limit || microtime(true) > $deadline) {
                    $left++;                                             // để lần gọi sau làm tiếp
                    continue;
                }
                $ok = my_lam_mot_muc($item);                             // việc thật; PHẢI gọi lại được mà không sai
                if ($ok) { $done++; } else { $error++; $errs[] = $shop['code'] . ': lý do'; }
            }
        } catch (\Throwable $e) {
            $error++; $errs[] = $shop['code'] . ': ' . $e->getMessage();
        }
        if ($switched) {
            restore_current_blog();                                      // LUÔN trả lại shop cũ
        }
    }

    return [
        'success' => $error === 0,          // false -> app cron hiện ĐỎ + tính vào báo lỗi liên tiếp
        'message' => $dry ? "THỬ: $found mục cần làm" : "Làm $done/$found" . ($left ? " · còn $left" : '')
                     . ($errs ? ' — ' . implode('; ', array_slice($errs, 0, 5)) : ''),
        'totals'  => compact('found', 'done', 'error', 'left'),
    ];
}
```

Địa chỉ của việc tự có ngay: `https://<site>/wp-json/tgs-pos/v1/cron/ten-viec-moi`.

### Bước 2 — Sáu luật bắt buộc

1. **Lọc "chưa xong" ngay từ câu truy vấn.** Không lấy hết rồi làm lại cái đã xong (xem `vat_htsoft_candidates`).
2. **Gọi lặp phải an toàn.** Cron có thể gọi trùng / gọi lại: không được gửi 2 lần, ghi trùng. Dùng lại hàm sẵn có đã an toàn
   (`push_invoice_vat`, `clone_invoice_to_vat`…) thay vì viết mới.
3. **Tự giới hạn mỗi lần gọi** (≤ ~45 giây + `limit`), phần còn lại trả về `left` để lần sau làm. Một lần gọi web không giữ được
   hàng chục phút — việc dài thì đặt lịch "mỗi 1 phút trong khung giờ" (như `vat-db`).
4. **Có `dry=1`.** Việc nào CÓ GHI dữ liệu đều phải có chế độ chỉ đếm để thử trước.
5. **Bên kia từ chối thì dừng, không cố đẩy.** Lỗi liên tiếp → dừng + nghỉ (xem `job_vat_db`: 3 lỗi liên tiếp, nghỉ 45 phút).
6. **Không tự động việc có hệ quả pháp lý** (phát hành hoá đơn Viettel…) khi chủ hệ thống chưa duyệt riêng. Mặc định chỉ kiểm tra + báo.

Trả về luôn có `success` (bool) và `message` (một câu ngắn — hiện thẳng ở cột kết quả của app cron).

### Bước 3 — Báo Zalo (nếu cần)

- **Cho người phụ trách hệ thống:** `apply_filters('tgs_pos_cron_alert_send', null, $text);`
  (tgs_audit_log gửi tới site option `tgs_cron_alert_customer`).
- **Cho nhóm của từng shop:** khai thêm một sự kiện trong `TGS_Audit_Event_Zalo::events()` rồi gom theo nhóm như
  `tgs_audit_log/includes/integrations/integration-cron-tax-unsent.php` (một nhóm một tin, dài thì tách).
- Việc gọi nhiều lần liền nhau thì **báo theo ĐỢT**, không báo mỗi lần gọi (xem `job_vat_db`).

### Bước 4 — Thử trên máy dev (không cần app cron)

```php
// php thu.php  — gọi thẳng đầu nhận qua WordPress, có khoá
$_SERVER['HTTP_HOST'] = 'localhost'; $_SERVER['REQUEST_URI'] = '/tgs_wordpress/wp-json/'; $_SERVER['REQUEST_METHOD'] = 'GET';
require 'C:/xampp/htdocs/tgs_wordpress/wp-load.php';
update_site_option('tgs_pos_cron_key', 'khoa-thu');
$rq = new WP_REST_Request('POST', '/tgs-pos/v1/cron/ten-viec-moi');
$rq->set_header('X-Cron-Key', 'khoa-thu');
$rq->set_param('dry', '1');                       // LUÔN thử dry trước
echo json_encode(rest_get_server()->dispatch($rq)->get_data(), JSON_UNESCAPED_UNICODE);
```

Máy dev nối HTsoft / DB VAT / Zalo THẬT → trên máy dev chỉ chạy `dry=1`. Muốn thử phần gửi Zalo mà không gửi thật:
`remove_all_filters('tgs_pos_cron_alert_send')` rồi gắn một filter ghi lại nội dung.

### Bước 5 — Đưa lên chạy thật (thứ tự này đã dùng cho cả 3 việc hiện có)

1. Up file lên server. Mở `…/wp-admin/admin-ajax.php?action=tgs_pos_cron_info` — bảng tự có dòng việc mới, copy địa chỉ.
2. App cron → **+ Thêm việc**: dán địa chỉ + khoá, "Dữ liệu gửi kèm" gõ `dry=1`, **bỏ tích "Bật việc này"**, Lưu → **▶ Chạy ngay**.
   So con số với màn hình nghiệp vụ tương ứng.
3. Đổi thành `limit=3` (hoặc 5) → Chạy ngay → kiểm tra tận nơi 3 mục đó (HTsoft / DB VAT / Zalo).
4. Chạy ngay lần nữa: phải ra "không còn gì" hoặc làm tiếp mục khác — **không làm lại** 3 mục vừa xong.
5. Xoá "Dữ liệu gửi kèm", đặt lịch, tích "Bật việc này".

### Vì sao đường `/tgs-pos/v1/cron/` gọi được từ ngoài

`mu-plugins/bizgpt-multisite.php` chặn MỌI lệnh POST vào REST của khách (lỗi `REST POST blocked`). `TGS_POS_Cron_Api` tự gỡ
đúng lỗi đó cho đúng tiền tố `/tgs-pos/v1/cron/` (cùng cách `tgs_ecom_stock_sync` làm), sau đó vẫn phải qua kiểm khoá.
**Mọi việc cron mới cứ đăng ký vào cửa này** là chạy, không phải sửa mu-plugins. Mở đường REST khác thì phải tự xử lý lớp chặn.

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
| `price-sync` | `/wp-json/tgs-pos/v1/cron/price-sync` | Đồng bộ **giá + đơn vị tính + tỉ lệ quy đổi + ĐVT bán chính + gán website ↔ bảng giá** từ HTsoft (đúng các bước của trang "Quản lý đơn vị tính và giá theo ĐVT"), làm mới cache giá, ghi **nhật ký thay đổi**. Chỉ ĐỌC HTsoft. Đăng ký ở plugin `tgs_htsoft_stock_converter` |
| `alert` | `/wp-json/tgs-pos/v1/cron/alert?key=<khoá>` | Nhận báo lỗi từ app cron → Zalo người phụ trách (dán vào app cron → Cài đặt → Địa chỉ báo lỗi) |

**Lịch đang đặt trong app cron (03/10/2026):**

| Việc trong app | Địa chỉ | Lịch |
|---|---|---|
| Thử kết nối | `ping` | Mỗi 10 phút, cả ngày (canh server chính) |
| Kiểm tra gửi thuế | `tax-unsent` | Mỗi 30 phút, 07:00–22:30 |
| Bước 1 - Tự đẩy VAT HTsoft | `vat-htsoft` | Mỗi 30 phút, 08:10–22:40 |
| Bước 2 - Đẩy DB VAT | `vat-db` | Mỗi 1 phút, 23:30–05:30 (vắt qua nửa đêm), chờ tối đa 120 giây |

Quy trình cả ngày: shop gửi thuế xong trước 21:30 → `tax-unsent` nhắc shop còn sót → `vat-htsoft` đưa VAT lên HTsoft →
đêm `vat-db` đưa sang DB VAT kê khai. Phiếu phải qua bước trước mới tới bước sau.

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
- Lịch: **một việc**, mỗi 1 phút, khung 23:30–05:30, chờ tối đa 120 giây. Hết phiếu thì các lần gọi sau không làm gì và
  không kết nối sang DB VAT. Sau khi phải dừng + nghỉ, nó tự chạy tiếp (Zalo "chạy TIẾP…") rồi báo "XONG".
- Tốc độ đo 03/10: ~2,5 giây/phiếu (5 phiếu = 12,7 giây) → ~18 phiếu mỗi lần gọi.
- Thử không đẩy: `dry=1`. Bỏ qua trạng thái nghỉ: `force=1`.

Còn để sau: tự tra số Viettel cho đơn treo; subdomain `cron.dientuchinhhang.com` không dùng (có thể xoá).

### Luật của `price-sync`

- Mã: `tgs_htsoft_stock_converter` — `TGS_HTsoft_Price_Sync::run_all()` (bộ chạy trên máy chủ) + `TGS_HTsoft_Price_Sync_Log` (nhật ký).
- Các bước: bảng giá → ĐVT (Bảng gốc, kèm ĐVT bán chính) + dọn → giá từng bảng giá liên quan + dọn → gán website ↔ bảng giá →
  dọn bảng giá HTsoft đã bỏ. Xong thì ghi mốc "đồng bộ lần cuối" và báo `tgs_cache_table_changed` cho 4 bảng giá/ĐVT.
- Đo 03/10: 35.153 dòng mất ~33–40 giây, xong trong MỘT lần gọi. Chưa xong trong `budget` giây (mặc định 150, tối đa 240) thì trả
  `again: true` → app cron gọi lại ngay phút sau (tối đa 30 lần liền). Trang cấu hình đang tự đồng bộ thì cron nhường.
- **Nhật ký thay đổi** (JSONL theo tháng `uploads/tgs-htsoft-logs/price-sync-YYYY-MM.jsonl`, giữ 6 tháng): so dòng đang có với dữ liệu
  HTsoft TRƯỚC khi ghi đè → ghi đổi giá / đổi tỉ lệ / đổi ĐVT bán chính / dòng mới / HTsoft đã bỏ / bảng giá / website đổi bảng giá +
  một dòng tổng kết mỗi lần chạy. Bấm đồng bộ tay ở trang cấu hình cũng ghi (nguồn = tên người bấm).
- Xem: **Quản trị → Công cụ đối chiếu → Nhật ký đồng bộ giá HTsoft** (chỉ super admin).
- Lịch: mỗi 90 phút, chờ tối đa 280 giây (POS tự tải lại 2 tiếng/lần nên luôn nhận giá mới).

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
| Gọi việc ra `403 REST POST blocked` | `mu-plugins/bizgpt-multisite.php` chặn REST POST của khách | Đã xử lý trong `TGS_POS_Cron_Api` cho `/tgs-pos/v1/cron/` (mục 4). Bản tgs_pos cũ chưa có thì up lại file |
| Gọi việc ra `403 Sai khoá` | Khoá trong việc khác khoá server (vừa bấm "Đổi khoá mới"?) | Mở trang `tgs_pos_cron_info`, dán lại khoá vào từng việc + địa chỉ báo lỗi |
| Việc DB VAT đỏ "Đang tạm nghỉ tới HH:MM" | DB VAT từ chối 3 phiếu liên tiếp → tự nghỉ 45 phút | Chờ nó tự chạy lại; cần chạy ngay thì gõ `force=1` vào "Dữ liệu gửi kèm" rồi Chạy ngay |
| Mỗi phút app cron báo "Vòng trước chưa xong" | Lần gọi trước còn đang chạy (việc dài) | Bình thường — bộ chạy không chồng hai vòng lên nhau |
