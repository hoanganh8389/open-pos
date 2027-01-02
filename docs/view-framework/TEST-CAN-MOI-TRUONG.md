# Bài kiểm PHP cần môi trường riêng

<!-- [2027-01-01 Võ Hoàng] Rà 11 bài kiểm PHP "đỏ có từ trước" (ghi ở PR #332): cả 11 đỏ do môi trường, không do code. Ghi điều kiện + cách chạy cho xanh trên WP tạm. -->

Có 11 bài kiểm PHP của `tgs_pos` đỏ ở WP tạm chuẩn: multisite `localhost`, đường dẫn `/shop2/`, `/shop3/`, chạy `php tests/<tệp>`. Nguyên nhân không nằm ở code bán. Mỗi bài cần thêm một điều kiện: host `.local`, plugin bên cạnh, tham số dòng lệnh, hằng trong wp-config, hoặc dữ liệu mẫu. Đo lại ngày 01/01/2027 trên `origin/dev` d407f60a: đủ điều kiện thì cả 11 bài xanh.

## Dựng WP tạm `.local` (không sửa tệp hosts)

Các bài `wp eval-file` và các bài chạy bằng PHP CLI không gửi yêu cầu HTTP thật. WordPress chỉ cần nhận ra tên miền trong CSDL, nên không phải khai tên miền trong tệp hosts.

1. Nạp một bản CSDL WP tạm (cùng bản dùng cho các bài G5–G9) vào một CSDL riêng, ví dụ `phase_local`.
2. Đổi sang multisite tên miền con, miền chính `okt.local`:
   ```sql
   UPDATE <tiền_tố>blogs SET domain='okt.local',        path='/' WHERE blog_id=1;
   UPDATE <tiền_tố>blogs SET domain='shop-b.okt.local', path='/' WHERE blog_id=2;
   UPDATE <tiền_tố>blogs SET domain='shop-c.okt.local', path='/' WHERE blog_id=3;
   UPDATE <tiền_tố>site SET domain='okt.local', path='/';
   UPDATE <tiền_tố>sitemeta SET meta_value='http://okt.local/' WHERE meta_key='siteurl';
   UPDATE <tiền_tố>sitemeta SET meta_value='1' WHERE meta_key='subdomain_install';
   UPDATE <tiền_tố>options   SET option_value='http://okt.local'        WHERE option_name IN ('siteurl','home');
   UPDATE <tiền_tố>2_options SET option_value='http://shop-b.okt.local' WHERE option_name IN ('siteurl','home');
   UPDATE <tiền_tố>3_options SET option_value='http://shop-c.okt.local' WHERE option_name IN ('siteurl','home');
   ```
3. Trong wp-config của bản WP đó: `SUBDOMAIN_INSTALL = true`, `DOMAIN_CURRENT_SITE = 'okt.local'`. Thêm dòng đọc hằng từ biến môi trường: `if (getenv('TGS_TEST_API_BASE')) define('TGS_POS_API_BASE', getenv('TGS_TEST_API_BASE'));`.
4. Chép vào `wp-content/plugins`: `tgs_pos` (bản cần thử), `tgs_shop_management`, `open-ketoan-bridge`, cùng ba plugin bên cạnh `tgs-multisite-hierarchy`, `thanh-toan-chuyen-khoan`, `tgs-viettel-invoice`. Chỉ cần chép tệp, không phải bật (trừ plugin Viettel, xem bảng).

## Từng bài

| Bài | Đỏ vì | Điều kiện để chạy | Lệnh (chạy trong thư mục gốc WP tạm) | Kết quả 01/01 |
|---|---|---|---|---|
| `test-cache-gia-theo-blog-wp.php` | chạy bằng `php` nên `ABSPATH` chưa có, thoát 1 mà không in gì; chỉ nhận multisite `.local` | bài `wp eval-file`, multisite `.local` có site `shop-b.<miền>` và `shop-c.<miền>` | `wp --url=okt.local eval-file wp-content/plugins/tgs_pos/tests/test-cache-gia-theo-blog-wp.php` | 9/9 |
| `test-catalog-table-wp.php` | như trên | `wp eval-file`, host `.local` (hoặc WP một site `localhost`) | `wp --url=shop-b.okt.local eval-file …/test-catalog-table-wp.php` (chạy cả ở `--url=okt.local`) | 13/13 |
| `test-d002-7-ten-bang-wp.php` | như trên | như trên | `wp --url=shop-b.okt.local eval-file …/test-d002-7-ten-bang-wp.php` | 10/10 |
| `test-tat-tsm-wp.php` | như trên | như trên. Chế độ tsm tắt và `SALE=1` cần thêm: mã `900000001` đã nạp bằng `lat-doc-seed.php` và chạy trong khung giờ bán của shop (đặt `timezone_string` của site tạm) | tsm bật: `wp --url=shop-b.okt.local eval-file …/test-tat-tsm-wp.php` (thêm `SALE=1` để bán). tsm tắt: `wp --url=shop-b.okt.local --skip-plugins=tgs_shop_management eval-file …/test-tat-tsm-wp.php` | 8/8; `SALE=1` 9/9; tsm tắt 6/6 |
| `test-plugin-lifecycle.php` | thiếu tham số: thoát 2 và in "Dùng: snapshot \| compare \| cycle" | `POS_SECURITY_DISPOSABLE=1`, có tham số; chỉ chạy trên WP tạm (bài này tắt rồi bật plugin toàn mạng) | `POS_SECURITY_DISPOSABLE=1 WP_HOST=localhost php …/test-plugin-lifecycle.php snapshot <tệp.json>`, rồi `… compare <tệp.json>`, rồi `… cycle` | compare 7/7, cycle 17/17 |
| `test-pos-login-wp.php` | chỉ nhận host `.local` | host `.local` của một shop | `WP_HOST=shop-b.okt.local php …/test-pos-login-wp.php` | đạt hết |
| `test-qr-gateway.php` | thiếu plugin `thanh-toan-chuyen-khoan` (bài tự nạp `ttck.php`); thiếu thì WP báo lỗi nghiêm trọng | chép thư mục plugin `thanh-toan-chuyen-khoan`, không cần bật | `WP_HOST=localhost php …/test-qr-gateway.php` | 24/24 |
| `test-real-target-sites.php` | thiếu plugin `tgs-multisite-hierarchy` nên không có `TGS_Hierarchy_Data`, cây kho rỗng | chép thư mục plugin `tgs-multisite-hierarchy`; có blog 2 và 3 | `WP_HOST=localhost php …/test-real-target-sites.php` | 8/8 |
| `test-viettel-dich-vu.php` | plugin Viettel chưa nạp; blog 2 chưa có phiếu bán | bật plugin Viettel toàn mạng (`wp plugin activate --network tgs-viettel-invoice`); cài đặt Viettel giả cho blog 2 (HTTP đã bị bài chặn, không gọi Viettel thật): `wp --url=shop-b.okt.local option update tgs_viettel_invoice_settings '{"company_name":"Cong ty thu","supplier_tax_code":"0000000000-999","username":"0000000000-999","password":"thu-gia"}' --format=json`; blog 2 có ít nhất 2 phiếu bán (type 10) có dòng hàng | `WP_HOST=shop-b.okt.local php …/test-viettel-dich-vu.php` | 110/110 |
| `test-de-nghi-rest.php` | không có `TGS_POS_API_BASE` dạng `…/m`, nên 11 kiểm "kế toán" báo 503 "chưa khai địa chỉ" | đặt hằng `TGS_POS_API_BASE` thành một địa chỉ giả dạng `…/api/v1/m` (bài chặn HTTP bằng `pre_http_request`) | `TGS_TEST_API_BASE=https://accounting.invalid/api/v1/m WP_HOST=localhost php …/test-de-nghi-rest.php` | 51/51 |
| `test-hang-rao-co-dong.php` | dòng 259 mặc định không có trong CSDL tạm, nên hai kiểm "vẫn chặn" đỏ | blog 2 có ít nhất một dòng hàng của phiếu bán (type 10). Từ 01/01, không đặt `TGS_TEST_ITEM_ID` thì bài tự lấy dòng mới nhất của phiếu bán, và báo rõ khi không có | `WP_HOST=okt.local php …/test-hang-rao-co-dong.php` | 7/7 |
| `test-g9c-hang-cho-hoa-don.php` (G9c, 02/01/2027) | bài mới: cần plugin Viettel và WP nạp đúng blog của shop (hằng bảng của plugin Viettel cố định theo blog lúc nạp) | bật plugin Viettel toàn mạng + cài đặt Viettel giả cho blog 2 như dòng trên (bài tự giả lập Viettel bằng `pre_http_request`, chặn mọi HTTP khác); `POS_SECURITY_DISPOSABLE=1`; `WP_PATH=/shop2/` để nạp blog 2. Trên Git Bash thêm `MSYS_NO_PATHCONV=1` kẻo `/shop2/` bị đổi thành đường dẫn Windows | `MSYS_NO_PATHCONV=1 POS_SECURITY_DISPOSABLE=1 WP_HOST=localhost WP_PATH=/shop2/ php …/test-g9c-hang-cho-hoa-don.php` | 53/53 |

Phiếu bán mẫu cho hai bài cuối: CSDL tạm chuẩn chưa có phiếu bán nào. Cách tạo:

1. Nạp một mã hàng bằng `tgs_shop_management/tools/lat-doc-seed.php` (`WP_ENVIRONMENT_TYPE=local WP_HOST=shop-b.okt.local php …`). Công cụ này tạo một phiếu nhập `LATDOC-NK-900000001`.
2. Chép phiếu nhập đó thành hai phiếu type 10 bằng SQL, ngay trên CSDL tạm. Không ghi qua WordPress, vì hàng rào ghi chặn ghi phiếu bán trên shop React.

Không làm việc này trên CSDL thật.

## Đã chốt: bài bán của `test-tat-tsm-wp`

Bài `test-tat-tsm-wp.php` có kiểm "có phiếu bán" ở hai chỗ: chế độ tsm tắt, và chế độ tsm bật khi đặt `SALE=1`. Trước đây kiểm này chốt đơn qua AJAX của POS cũ (`TGS_POS_Ajax_Order::save_order`). Từ chốt 26/11 mọi shop là React, nên hàng rào ghi chặn đường đó và kiểm đỏ ở mọi shop (5/6 khi tsm tắt, 8/9 khi `SALE=1`).

Hoàng chốt ngày 01/01/2027: kiểm bán qua đường bán React / G5 hiện hành, tức REST `POST /tgs-pos/v1/pos/orders`, shop ở nguồn `local`. Ý nghĩa giữ nguyên: tắt tsm vẫn bán được và ra phiếu bán (10).

Bài tự lo trạng thái shop:
- Shop chưa ở nguồn `local` thì bài đặt tạm, bán xong trả lại như cũ.
- Shop chưa có ca thì bài mở ca, bán xong chốt ca.
- Phiếu bán được để lại, như trước.

Các kiểm khác của bài không đổi. Không đổi mã đường bán.
