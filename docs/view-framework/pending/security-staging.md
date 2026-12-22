# Bảo mật WordPress và đối soát local-staging · 22/12/2026

Tài liệu chờ duyệt. Chưa cập nhật ACCEPTANCE-CHECKLIST, PROGRESS, CHANGELOG hay VALIDATION. Trạng thái ở mục 6 chỉ là đề xuất.

Nhánh `feat/pos-security-local-staging`, gốc 733c68b3 (`feat/pos-dong-bo-main-vao-dev`). Thử trên máy local:

- WordPress 7.1.5 multisite tạm, 3 site (/, /shop2, /shop3), MariaDB 10.11 tạm, cài từ ZIP phát hành của nhánh.
- Kế toán: một stack docker riêng (`possec`, Postgres 16 và API `ketoan-api:latest`, cổng 8188), CSDL riêng, tenant mẫu `mau`.
- Không đụng CSDL site thật, cũng không đụng CSDL kế toán docker đang chạy.

| ZIP | Commit | SHA-256 | Số mục |
|---|---|---|---|
| Bản trước (để kiểm cập nhật) | 733c68b3 | `B7678075…6EBB` | 595 |
| Bản nhánh | b821434e | `D1889D8A1BD48AE147C57133255FD8FFB3C8EC6D5B351BDB879469C092011F2D` | 599 |

## 1. Ma trận vai trò × site × endpoint

Test: `tests/test-security-matrix.php`. Router cho `php -S`: `tests/security-matrix-router.php`.

Cách chạy:

- Test liệt kê route `tgs-pos/v1` và action AJAX ngay lúc chạy, nên route mới tự vào ma trận.
- ID đường dẫn là 999999999, tham số bắt buộc điền giá trị giả. Lệnh ghi vì vậy không sửa dữ liệu có thật.
- Test chỉ chạy khi có `POS_SECURITY_DISPOSABLE=1`.

Liệt kê lúc chạy được 109 thao tác REST, 139 action AJAX của POS và 3 action nopriv: `tgs_pos_vtb_list_transactions`, `tgs_pos_check_session`, `tgs_pos_log_logout_reason`.

Vai trò thử:

| Vai trò | Ai |
|---|---|
| anonymous | ẩn danh |
| subscriber2 | subscriber của site 2 |
| staff2 | `tmd_pos_user` của site 2 |
| staff3_on_site2 | `tmd_pos_user` của site 3, gọi vào site 2 |
| admin2 | administrator site 2 |
| admin2_on_site3 | admin2 gọi vào site 3 |
| nobody | có tài khoản mạng, không có vai trò ở site nào |
| network_admin | quản trị mạng |

### REST · chế độ phân quyền site tắt (mặc định)

Kết quả từ `matrix-final.json`, đếm theo route:

| Vai trò | 401/403 | 2xx | 4xx khác | 503 | Bỏ qua |
|---|---|---|---|---|---|
| anonymous | 108 | 0 | 0 | 1 | 0 |
| subscriber2 | 5 | 42 | 33 | 25 | 0 |
| nobody | 5 | 42 | 33 | 25 | 0 |
| staff3_on_site2 | 5 | 42 | 33 | 25 | 0 |
| admin2_on_site3 | 5 | 42 | 33 | 25 | 0 |
| staff2 | 4 | 37 | 24 | 24 | 16 |
| admin2 | 4 | 37 | 24 | 24 | 16 |
| network_admin | 4 | 37 | 24 | 24 | 16 |

Ghi chú về các con số:

- **anonymous 503**: `POST /ketoan-events` là route ký HMAC, chưa khai khoá thì trả 503. Đây là hành vi đúng.
- **503 của người đã đăng nhập**: QR, `/payments/transactions` và `/einvoice/*` gọi tiếp ra kế toán (`accounting.invalid`) hoặc cần plugin Viettel chưa cài. Các lệnh này đã qua bước kiểm quyền.
- **4xx khác**: 400 do kiểm tham số, hoặc 404 vì ID giả. Các lệnh này đã qua bước kiểm quyền.
- **Bỏ qua**: lệnh tạo mới trên tập hợp, không chạy bằng tài khoản có quyền để khỏi tạo dữ liệu.

Mọi cách xác thực sai đều bị chặn trên 105 route cần đăng nhập:

- cookie không kèm nonce;
- nonce của người khác;
- cookie hết hạn;
- phiên đã huỷ.

### REST · chế độ phân quyền site bật

Bật `tgs_pos_permission_enabled` ở site 2, chỉ cấp quyền cho staff2. Kiểm 20 GET của màn sau bán, cùng `POST /cash-fund/entries`, `POST /settings` và `POST /cash-transfers`:

- staff3 và subscriber2: **bị chặn 403 ở mọi lệnh** (sau khi sửa SEC-06);
- staff2: qua.

Kết thúc ca, test trả chế độ và quyền về như cũ.

### AJAX (`admin-ajax.php`)

Mỗi vai trò gọi 139 action, có và không có nonce:

| Vai trò | Không nonce | Có nonce |
|---|---|---|
| anonymous | 120 lỗi 400 `0`, 16 lỗi 409 `moved_to_api`, 1 lỗi 401, 1 lỗi 403, 1 trả 200 (`check_session`) | — |
| subscriber2, staff3_on_site2, nobody | 113 bị chặn, 16 đã chuyển sang API, 10 cho qua (SEC-04) | 24 bị chặn, 16 đã chuyển sang API, 99 cho qua (81×200, 13×400, 5×404) |

12 action chỉ dành cho quản trị mạng trả 403 với admin2, staff2 và subscriber2.

### Thăm dò SQLi, XSS và SLEEP

- 19 route REST đọc × 4 mẫu (`'`, `UNION`, `SLEEP(3)`, `<svg onload>`): không 500, không lộ lỗi SQL, không trễ, không phản chiếu HTML.
- 11 action AJAX tìm kiếm × 4 mẫu: cũng không 500, không lộ lỗi SQL, không trễ.

Rà mã thấy câu `IN()` chỉ ghép số đã `intval` hoặc placeholder của `$wpdb->prepare`.

## 2. Phát hiện

| ID | Mức | Vị trí | Bằng chứng | Xử lý |
|---|---|---|---|---|
| SEC-01 | Cao | `includes/class-tgs-pos-permission.php:154` | Chế độ phân quyền site tắt là mặc định. Khi đó `current_user_can_use_pos()` trả true cho mọi người đã đăng nhập. Subscriber gọi được 199 endpoint (REST và AJAX có nonce). Trong đó có lệnh ghi: `POST /settings` (tên shop và logo in trên hoá đơn), `shop-theme`, cài đặt sổ quỹ, `stock-max` và `cash-transfers`. | Chỉ báo cáo. Hàm này nằm trên đường bán (ajax-order, ajax-return), luật I-0. Cần chủ sản phẩm chốt: bật mặc định chế độ phân quyền, hoặc đòi capability riêng cho lệnh ghi. |
| SEC-02 | Cao | như SEC-01 | Nhân viên site 3 gọi site 2 được 199 endpoint, tức đọc và ghi dữ liệu shop khác. | Như SEC-01. |
| SEC-03 | Cao | như SEC-01 | Tài khoản mạng không có vai trò ở site nào vẫn gọi được 199 endpoint. | Như SEC-01. |
| SEC-06 | Cao | `includes/class-tgs-pos-permission.php:175-185` (dự phòng theo `read` của mọi blog) | Bật chế độ phân quyền nhưng REST màn sau bán vẫn cho người chưa được cấp quyền qua. Trên ZIP gốc, staff3 `POST /settings` site 2 → 200. Ma trận ZIP gốc có 43 lỗi thuộc nhóm này. | **Đã sửa** ở 78466ef2 cho REST màn sau bán. Lớp mới `TGS_POS_Rest_Guard::site_denied()` được gọi trong `can_use()` của 10 lớp REST. Hồi quy nằm ở mục 3 của ma trận. Phần chưa sửa: 71 action AJAX có nonce vẫn mở, và REST đường bán (QR, fallback, customer, einvoice-gateway) không sửa theo I-0. |
| SEC-07 | Cao, đường bán | `includes/class-tgs-pos-fallback.php:32-46` (`/ticket`), `includes/class-tgs-pos-react-shell.php:680` | Mọi người đã đăng nhập xin được vé SSO mang `pos:sell`. Kế toán tự tạo tài khoản `viewer` với các quyền trong vé. **Chạy local-staging thấy subscriber site 2 bán được đơn MAU01BT10009, đã ghi sổ.** | Chỉ báo cáo (I-0). Đề xuất: chỉ cấp vé khi `current_user_can_use_pos()` đúng, hoặc khi người dùng được cấp quyền site. |
| SEC-08 | Cao, phía kế toán | module `pos` của open-ketoan | Vé của nhân viên shop 3 (`branch_code` MAU02) đọc được đơn MAU01 (200) và **bán được trên MAU01** (201, ghi sổ). Tài khoản này chưa mở ca, chưa bán, chưa được gán MAU01. | Ngoài phạm vi tgs_pos. Báo chủ repo kế toán. |
| SEC-04 | Thấp | `includes/class-tgs-pos-activity-hook.php:28-43` | Hook ghi nhật ký ưu tiên 1 nhận yêu cầu không nonce, không capability (ví dụ `tgs_pos_save_transfer`, `save_po_request`, `save_internal_transfer`, `update_*`, `stock_max_export`). Có thể giả dòng nhật ký hoặc bị CSRF. `check_payment_status` không có nonce (đường bán). | Chỉ báo cáo. |
| SEC-05 | Trung bình | `include/class-tmdpos-init.php:57-58, 622` | Action nopriv `tgs_pos_log_logout_reason` cho người ẩn danh ghi vào tệp công khai `uploads/.../tgs-pos-logout.log`. Tệp có trần 1 MB, quá trần thì bị xoá. `check_session` đúng thiết kế, `vtb_list` có nonce. | Chỉ báo cáo. Đề xuất: bỏ nopriv hoặc ghi ra ngoài thư mục công khai. |

Không thấy SQLi hay XSS phản chiếu.

### Đề xuất ghi REGRESSIONS.md

| Mã | Thao tác và mức độ | Thông báo an toàn | Nguyên nhân, cách xử lý và kiểm thử |
|---|---|---|---|
| POS-SEC-06 | REST màn sau bán, phân quyền site, P0 | Tài khoản chưa được cấp quyền POS ở cửa hàng này. | `TGS_POS_Permission` dự phòng theo `read` của mọi blog nên vượt bảng cấp quyền site. `TGS_POS_Rest_Guard::site_denied()` chặn 403 trong `can_use()` khi chế độ bật. Test: `tests/test-security-matrix.php` mục 3. |
| POS-SEC-07 | Vé SSO, P0, đường bán | — | `/ticket` và `/pos/` cấp `pos:sell` cho mọi người đã đăng nhập. Chờ chốt (I-0). Tái hiện: `staging.mjs` bước 10. |

## 3. Kết quả kiểm thử

Mọi test chạy trên WordPress tạm cài ZIP b821434e, `WP_HOST=localhost`.

| Lệnh | Kết quả |
|---|---|
| `POS_SECURITY_DISPOSABLE=1 POS_HTTP_BASE=http://127.0.0.1:8765,…,8770 php tests/test-security-matrix.php` (ZIP gốc 733c68b3) | 1069 đạt, 73 lỗi: 43 thuộc SEC-06, còn lại là lỗi của chính test, đã sửa |
| như trên, ZIP b821434e | **1142 đạt, 0 lỗi**. KNOWN: SEC-01/02/03 mỗi mục 199 endpoint, SEC-04 10, SEC-05 3 |
| `php tests/test-plugin-lifecycle.php snapshot` (ZIP 733c68b3), cài đè ZIP b821434e, rồi chạy `compare` | 7/7. 139 bảng, giữ số dòng, không đổi cột, 0 tuỳ chọn mới |
| `php tests/test-plugin-lifecycle.php cycle` (tắt toàn mạng, kiểm, bật toàn mạng) | 17/17 |
| `Test-PosRelease.ps1 -Archive <nhánh> -PreviousArchive <gốc>` | Archive verified: 142 Vite entries. Rollback verified: 553 restored files |
| `Test-PosRelease.Tests.ps1` | 3/3 |
| 9 bộ REST: thiết lập 41, quỹ 46, backoffice 23, đề nghị 51, einvoice-thao-tác 2, ketoan-orders 21, kho-chuyển 34, kho-tồn-xuất 32, react-backoffice 18 | **268/268** |
| bridge-trace-rest 8, legacy-script-loader 5, hiệu-ứng-dịp-lễ 20, phiếu-chuyển-tiền-theo-shop 10, hàng-rào-cầu-join 14 | 57/57 |
| `node scripts/check-wp-rest-contract.mjs <php>` (trong react/) | 88 thao tác có tài liệu khớp 92 lần đăng ký |
| `node scripts/check-api-contract.mjs` | OpenAPI khớp, 43 lời gọi POS trực tiếp có tài liệu |
| `npm run build:hybrid` | dist trùng từng byte với dist đã commit |

## 4. Local-staging: WordPress → kế toán cô lập

Môi trường:

- WordPress tạm trỏ `TGS_POS_API_BASE=http://127.0.0.1:8188/api/v1/m`, dùng khoá SSO riêng của stack possec.
- `tgs_pos_branch_code`: site 2 = MAU01, site 3 = MAU02.
- Không cài cầu nối open-ketoan-bridge, nên **chưa có trace qua bridge**.
- Đã tự thêm vào CSDL cô lập: bảng giá `POSSEC` cho 5 SKU mẫu, gán cho MAU01 và MAU02, kèm `product_units`.

`staging.mjs` và `acc-export.mjs` là tập lệnh tạm, nằm ngoài repo vì gắn với đường dẫn của máy thử. Lệnh: `node staging.mjs`, rồi `node acc-export.mjs`, rồi `node tools/reconcile-pos.mjs out/pos-export.json out/acc-export.json`. Lần chạy cuối có mã `possec-mxyhm985`: **19 đạt, 0 lỗi**.

| Ca | Kết quả |
|---|---|
| WP cấp vé SSO (cookie và nonce `wp_rest`) | 200, X-Request-Id được trả lại |
| Xin vé thiếu nonce | 401 |
| Kế toán nhận vé | 200, X-Request-Id được trả lại |
| Dùng lại vé | 401 (vé chỉ dùng một lần) |
| Bootstrap MAU01 | 200 |
| Đơn A (2 SKU, 96.000 đ, có VAT 5% và 8%) | 201, completed, ghi sổ |
| Gửi lại A cùng khoá | trả đúng đơn A, không có sự kiện thứ hai |
| Cùng khoá, nội dung khác | 409 |
| Hai lần gửi song song cùng khoá (B) | đều trả cùng đơn B, sổ chỉ có 1 sự kiện |
| Mất phản hồi (C): đóng socket ngay sau khi gửi, tra đơn rồi gửi lại cùng khoá | đúng một đơn C, completed |
| Trả hàng 1 chai từ A, gửi trùng | 1 phiếu trả, refundTotal 21.000 |
| Huỷ đơn đã hoàn tất | bị từ chối, `POS_CANCEL_COMPLETED` |
| Nhân viên shop 3 (MAU02) đọc và bán trên MAU01 | 200 / 201 (SEC-08) |
| Subscriber site 2 xin vé và bán | 200 / 201 (SEC-07) |

Tồn kho MAU01, đọc qua API trước và sau lần chạy:

| SKU | Trước | Sau | Giải thích |
|---|---|---|---|
| MAU-SP-06 | 86 | 84 | −2 bán, +1 trả, −1 bán liên chi nhánh |
| MAU-SP-16 | 148 | 147 | −1 |
| MAU-SP-31 | 138 | 137 | −1, gửi song song chỉ trừ một lần |

Sổ, mỗi chứng từ có 3 bút toán:

- **Đơn bán**:
  - Nợ 1111 / Có 1311 theo tổng tiền.
  - Nợ 1311 / Có 51111 doanh thu chưa thuế, Nợ 1311 / Có 33311 thuế. Ghi theo từng SKU.
  - Nợ 6321 / Có 1561 giá vốn.
- **Phiếu trả**: Nợ 52131 và 33311, Có 1111. Hoàn giá vốn: Nợ 1561 / Có 6321.

### Đối soát

Hai bản xuất lấy độc lập:

- **POS**: thân đơn đã gửi và biên nhận của máy bán.
- **Kế toán**: `ledger_lines` và `inventory_movements` của CSDL cô lập, chỉ đọc.

Cả hai chuẩn hoá `docRef` về `pos.<loại>:<chi nhánh>:<id>`. Kho rỗng ở kế toán lấy theo mã chi nhánh. `gross` là doanh thu chưa thuế.

| Đầu vào | Mã thoát | Báo cáo |
|---|---|---|
| Thật: 6 chứng từ (5 bán, 1 trả) | **0** | `issues: []` |
| Thêm một dòng trùng (phát lại) | 2 | `duplicate document version` |
| Sửa `paid` và một dòng tồn | 1 | `mismatch paid`, `inventory-mismatch` |
| Bỏ một chứng từ | 1 | `missing-document` |
| `node --test tools/reconcile-pos.test.mjs` | 0 | 5/5 |

Trace:

- 25/25 lời gọi được trả lại đúng X-Request-Id.
- Log API kế toán ghi `reqId` của bên gọi và `traceId` lấy từ `traceparent`. Ví dụ: `possec-mxyhm985.sale-A`, trace `016028bc…`, route `/api/v1/m/pos/orders`, 201.
- `event_outbox` mang mã yêu cầu (12 dòng). `accounting_events` không lưu mã này.

Chưa kiểm:

- trace qua open-ketoan-bridge (chưa cài);
- huỷ đơn chưa hoàn tất (đơn POS hoàn tất ngay khi tạo);
- nhiều kho trong một chứng từ;
- thanh toán không phải tiền mặt.

## 5. Dọn dẹp

- `docker compose -p possec down -v`: chỉ xoá stack và volume do lần chạy này tạo.
- Trả lại thư mục plugin và dump CSDL của WordPress tạm như trước lần chạy, tắt các máy chủ `php -S` và MariaDB tạm.
- Stack kế toán docker đang chạy (cổng 8088) và CSDL của nó: không kết nối, không ghi.

## 6. Đề xuất trạng thái

| Mục | Đề xuất | Lý do |
|---|---|---|
| POS-03 | IN_PROGRESS → IMPLEMENTED | Đã kiểm thật: thiếu nonce, nonce người khác, cookie hết hạn, phiên huỷ, vé dùng một lần. Còn SEC-07. |
| POS-04 | giữ IN_PROGRESS | Ma trận đã chạy. SEC-01/02/03/07 chờ chủ sản phẩm chốt. |
| POS-05 | giữ IN_PROGRESS | WordPress chặn được khi bật phân quyền (SEC-06 đã sửa), nhưng SEC-08 phía kế toán cho bán chéo chi nhánh. |
| POS-17 | giữ IMPLEMENTED | Mất phản hồi và gửi lại cùng khoá đúng trên local-staging. Chưa phải staging thật. |
| POS-18 | BLOCKED → IN_PROGRESS (**không VERIFIED**) | Đối soát local-staging khớp 6/6, idempotency đúng. Vẫn thiếu staging thật được phép ghi và bridge. |
| POS-27 | giữ IN_PROGRESS | X-Request-Id và traceparent xuyên WP → kế toán đã thấy trong log. Chưa có bridge. |
| ARCH-8 | giữ IN_PROGRESS | Có ma trận tenant × vai trò. Còn các phát hiện mở. |
| PH-6 | BLOCKED → IN_PROGRESS | Đã đối soát tiền, thuế và tồn trên local-staging. |
| PH-7 | giữ IN_PROGRESS | Ma trận và kiểm vòng đời xong. SEC-01/02/03/07 chưa đóng. |
| PH-8 | giữ IN_PROGRESS | Chưa kiểm trace qua bridge. |
| GATE-4 | NOT_STARTED → FAILED (đã chạy, chưa đạt) | Còn vượt quyền: SEC-01/02/03/07/08. |
