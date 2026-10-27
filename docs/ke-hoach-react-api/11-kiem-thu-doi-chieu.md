# 11. Kiểm thử và đối chiếu

Mỗi mục dưới đây phải được kiểm trên **môi trường staging**: tgs-ketoan với DB riêng (`ketoan_test`), nguồn nhóm A ở môi trường test, và shop1 local có tồn test. Kiểm xong rồi mới tính giai đoạn tương ứng là hoàn thành.

Mục nào có thể thì viết thành test tự động: Vitest cho `@tgs/pos-core`, Playwright cho luồng. Playwright chạy được cả trên fake API, nên phần giao diện kiểm được trước khi có API thật.

## A. Màn bán hàng: tương đương tính năng (giai đoạn 2-3)

### A1. Tìm, quét, giỏ
- [ ] Gõ ≥2 ký tự thì ra dropdown 7 cột. ↑↓ Enter Esc hoạt động. Chọn / Chọn và thoát / Thoát. Chọn nhiều, double-click.
- [ ] Đúng 1 kết quả còn tồn thì tự thêm vào giỏ. Hết tồn thì toast "Sản phẩm đã hết hàng…".
- [ ] `htsoft_type=5` thì chặn, hiện ghi chú "Không được bán — chỉ xuất điều chỉnh".
- [ ] Máy quét HID trong ô tìm và khi không focus ô nào: không mất ký tự, không thêm đôi.
- [ ] Quét mã lô / mã HSD con thì thêm đúng lô, chặn mã đang nằm ở hoá đơn khác.
- [ ] Quét bằng camera (zxing-wasm qua `barcode-detector`) trên Chrome, Safari iOS, Android; bật / tắt theo cấu hình.
- [ ] SP tracking: modal chọn mã định danh, số mã = SL.
- [ ] SP cha có HSD: modal chọn HSD con, màu <30 / <90 ngày.
- [ ] Đổi ĐVT trên dòng thì giá và tồn quy đổi đúng.
- [ ] Tồn đang bị giữ ở tab khác hiện "(−n)", không vượt được.
- [ ] Dòng chưa khai thuế suất: vẫn thêm được, có cảnh báo, chặn khi ra đơn.
- [ ] Nhiều tab hoá đơn: F4, đóng tab có xác nhận, số phiếu không hỏi lại khi đổi tab, giỏ còn nguyên sau khi tải lại trang (8 giờ).

### A2. Khách
- [ ] Tìm theo tên / SĐT (debounce), "Khách lẻ", "+ Tạo khách". Gợi ý toàn quốc khi gõ đủ SĐT.
- [ ] Tạo khách: SĐT* / Tên* / ngày sinh bé hợp lệ. SĐT trùng thì có "Chọn khách này / Sửa thông tin".
- [ ] Sửa tại chỗ tên / địa chỉ / MST / email, kiểm định dạng email.
- [ ] Ba nút: Khách mua hôm nay, Lịch sử tại shop, Lịch sử toàn quốc. "Bán tiếp" từ trang tra cứu.

### A3. Khuyến mãi
- [ ] Engine TS (`@tgs/pos-core`, D14): đủ 12 loại chương trình cho cùng kết quả với engine PHP trên bộ test vàng (≥ 200 đơn thật cho mỗi loại có phát sinh). Bộ test chạy ở CI của cả hai repo.
- [ ] Cùng giỏ hàng, client và server tính ra cùng kết quả (cùng `core_version`).
- [ ] Tắt mạng: modal Khuyến mãi vẫn mở và tính đúng theo định nghĩa đã lưu trong IndexedDB.
- [ ] Modal: chip đếm, lọc, tick cả dòng, dải kết quả applied / removed / blocked, "Tiến hành thanh toán" bằng Enter.
- [ ] Trần quà (theo chính sách và tồn), quà HSD / lô phải chọn đủ N.
- [ ] Quà ngoài: thêm, chốt gửi log, chặn thanh toán khi chưa duyệt, tự duyệt.
- [ ] Mã coupon.

### A4. Thanh toán và ra đơn
- [ ] Kiểm giỏ trước khi thanh toán: báo thay đổi tồn / giá / ĐVT / tên / thuế, "Bỏ hàng hết tồn", lỗi mạng hoặc `SOURCE_A_UNAVAILABLE` thì cho qua kèm cảnh báo.
- [ ] Đơn dưới mức tối thiểu thì hiện overlay. Nghi trùng đơn thì bắt giải phép cộng, nhớ 120 giây.
- [ ] Tiền mặt: khách đưa điền sẵn, tính tiền thối, chặn khi khách đưa thiếu (cả server: `CASH_INSUFFICIENT`).
- [ ] Chia tiền: các luật ở [02](02-khao-sat-man-ban-hang.md) §4 (voucher bội số, khớp ±1đ, không trùng HTTT, confirm "Chuyển khoản").
- [ ] QR: tạo mã, đếm ngược 5 phút, tạo mã mới, nhận "đã thanh toán" qua SSE, xác nhận tay (chặn Enter, cần quyền), báo lệch tiền.
- [ ] QR giữ tồn: trong lúc đơn `awaiting_payment`, máy khác không bán được phần tồn đó; huỷ hoặc quá hạn thì tồn được nhả.
- [ ] Ghi (thu sau): confirm bán nợ, không có phiếu thu, đơn có công nợ.
- [ ] Idempotency ([04](04-kien-truc-dich.md) §5):
  - gửi lại cùng key, cùng nội dung → nhận lại đúng response cũ, header `Idempotent-Replayed: true`, không sinh đơn thứ hai;
  - cùng key, nội dung khác → `422 IDEMPOTENCY_MISMATCH`;
  - cùng key khi lần đầu còn đang chạy → `409 IN_PROGRESS`;
  - key mới nhưng cùng `id` đơn đã tạo (bấm thanh toán lần hai sau khi lần đầu đã thành công) → trả đơn cũ, không tạo mới;
  - lần đầu lỗi 5xx → gửi lại cùng key thì được xử lý lại từ đầu;
  - tắt trình duyệt giữa lúc lưu đơn, mở lại → biết được đơn đã tạo hay chưa.
- [ ] Hai máy bán cùng SKU còn 1: chỉ một đơn thành công, máy kia nhận `OUT_OF_STOCK` rồi mở modal Kiểm giỏ.
- [ ] Bill: nội dung giống bản cũ (logo, SĐT che, lô / HSD, thanh toán, khách đưa / thối), In / In lại, F8, tự in nếu bật, không đóng bằng Esc.
- [ ] Đối trừ (đổi trả): hoàn + bán mới trong một transaction, phần chênh, chặn khi hàng mới thiếu tiền, không cho "Ghi thu sau".
- [ ] Bill Z: tự tách (SKU đuôi Z / quà 0đ sữa dưới 24 tháng), chuyển dòng sang Z, không chuyển ngược.

### A5. Hoá đơn điện tử
- [ ] Review: form người mua (tra MST, luật MST 10 / 12 / 13 số, email bắt buộc với CCCD), cảnh báo dưới 24 tháng xác nhận 2 lần, preview hoá đơn **khớp từng đồng** với hoá đơn Viettel phát hành.
- [ ] Phát hành chạy nền, toast thành công / thất bại, "Cứ bán tiếp".
- [ ] Gửi lại, email, xem log CQT, PDF.
- [ ] Điều chỉnh giảm cho phiếu hoàn.
- [ ] Mỗi đơn chỉ phát hành **một** hoá đơn: plugin Viettel không tự phát hành thêm khi bản sao ghi đơn vào `local_ledger` (Q3).

### A6. Khác
- [ ] Phím tắt F1-F4, F8-F10, Enter / Esc theo modal trên cùng.
- [ ] Chốt ca: chặn khi còn HĐ chưa gửi, "Cố chốt" + "ok", xuất Excel tồn.
- [ ] Phiên hết hạn thì có modal đăng nhập lại; refresh token xoay vòng; thu hồi phiên từ quản trị thì máy bị đẩy ra.
- [ ] Đổi mật khẩu.
- [ ] Theme của shop, cỡ chữ, chế độ `touch` trên tablet / điện thoại.
- [ ] URL `/pos/orders` mở thẳng được (WP rewrite), trang `pos-orders` cũ chuyển hướng đúng.
- [ ] Mọi câu thông báo trong [02](02-khao-sat-man-ban-hang.md) §3 có trong `src/core/messages/vi.ts`.

### A7. Offline (giai đoạn 8)
- [ ] Rút mạng: bán tiền mặt / chia tiền không QR / bán nợ vẫn được, bill in số trong dải của máy, đơn nằm trong hàng đợi.
- [ ] Có mạng lại: hàng đợi tự gửi, không trùng đơn; đơn thiếu tồn được đánh dấu `oversold` (Q19), đơn lệch KM được đánh dấu `promo_mismatch`.
- [ ] Dải số hết khi đang offline: báo rõ cho thu ngân.

## B. Trang con (giai đoạn 4-6)

Mỗi màn ở [03](03-khao-sat-cac-man-khac.md) phải đạt các điểm sau:
- [ ] Đủ cột như bản cũ, đúng thứ tự mặc định, lọc theo cột (16 toán tử), footer tổng, đặt lại cột.
- [ ] Đủ bộ lọc (ngày, trạng thái, chi nhánh, nhóm hàng…) và giá trị mặc định (hôm nay).
- [ ] Xuất Excel ra cùng cột và cùng số liệu với bản cũ.
- [ ] Modal và hành động giống bản cũ. Hành động cần "mật khẩu" nay thành "quản lý xác nhận".
- [ ] **Số liệu trùng khớp với bản cũ** cùng khoảng ngày (xem C). Nhờ bản sao, màn WP cũ vẫn chạy được, nên so trực tiếp hai màn cạnh nhau.
- [ ] Phân quyền: user không có quyền thì không thấy menu, API trả 403.

## C. Đối chiếu số liệu

**Sau khi nhập dữ liệu cũ** (giai đoạn 4, chạy lại ở mỗi lần cắt chuyển; theo từng shop, từng ngày, trong 90 ngày gần nhất):

| # | Chỉ số | Bản cũ | Bản mới | Ngưỡng |
|---|---|---|---|---|
| C1 | Số đơn bán, số bill Z | `local_ledger` loại 10 | `pos_orders` | = |
| C2 | Doanh thu trước thuế, thuế, tổng | `tgs-bc-tk` / BC bán hàng cũ | `/pos/reports/sales-summary` | ±0đ |
| C3 | Tiền theo hình thức thanh toán | Dashboard cũ "Tiền thanh toán" | `/pos/reports/dashboard` | ±0đ |
| C4 | Số phiếu hoàn, tiền hoàn | `local_ledger` loại 11 | `pos_returns` | = |
| C5 | Công nợ còn lại theo đơn | Đơn hàng cũ cột "Nợ" | `pos_orders.debt_total` | ±0đ |
| C6 | Tồn theo SKU tại T | `local_qty_for_skus` | `GET /pos/stock` (nhóm A) | = |
| C7 | Sổ kho theo mặt hàng (nhập / xuất theo loại) | `/pos-stock-ledger` cũ | `/pos/stock/ledger` (nhóm A) | = |
| C8 | Tổng theo `docKey` | `accounting_events.total` | `pos_orders.total` qua `accounting_event_id` | ±0đ |
| C9 | Số khách / số SĐT khác nhau | `local_ledger_person` (gộp) | nơi giữ khách theo Q17 | = |
| C10 | Trạng thái HĐĐT | `local_viettel_invoice` | `pos_einvoices` (chỉ khi Q3 chọn port) | = |

C6, C7 do bên giữ tồn chịu trách nhiệm; đội POS chạy để xác nhận.

**Sau khi cắt chuyển** (mỗi đêm, qua `ledger.reconcile`):

| # | Chỉ số | Bên PG | Bên WP | Ngưỡng |
|---|---|---|---|---|
| C11 | Số chứng từ, tổng tiền, số dòng theo ngày | `pos_orders`, `pos_payments`, `pos_returns` | `local_ledger` có `local_ledger_source_id LIKE 'pg:%'` | = |
| C12 | Báo cáo WP cũ (BC bán hàng, `tgs-bc-tk`, dashboard) | báo cáo React | màn WP cũ đọc bản sao | ±0đ |
| C13 | Chứng từ kế toán của shop đã chuyển | `docKey pos:…` | không có `docKey btsoft:…` **mới** sinh sau ngày cắt | 0 chứng từ trùng |
| C14 | Tồn: công thức cũ chạy trên bản sao | nhóm A | `local_qty_for_skus` | = ([08](08-tich-hop-wordpress-va-cache.md) §3.6) |

## D. Phi chức năng

- [ ] Tải: 100 đơn / phút trên một chi nhánh, 30 đơn / giây toàn hệ thống trong 10 phút. p95 `POST /pos/orders` dưới 800ms, không có deadlock.
- [ ] Tải bản sao ở cùng mức trên: độ trễ mirror p95 dưới 30 giây, WP không quá tải.
- [ ] Mở POS khi đã có cache ≤ 1,5 giây; lần đầu (snapshot 20k SP) ≤ 6 giây trên mạng shop.
- [ ] Mất kết nối API 30 giây: giỏ không mất, có thông báo, có mạng lại thì tự kết nối lại SSE.
- [ ] Nguồn nhóm A chậm hoặc sập: POS vẫn tìm SP / tính KM từ cache, báo rõ "không kiểm được tồn mới nhất".
- [ ] Bảo mật:
  - không còn mật khẩu viết cứng;
  - mọi endpoint ghi đều kiểm quyền và chi nhánh;
  - vé SSO dùng một lần, hết hạn sau 60 giây;
  - webhook VietinBank và endpoint mirror có chữ ký;
  - mọi thao tác nhạy cảm vào `pos_audit_log`.
- [ ] Sao lưu / khôi phục PG đã diễn tập, đo RPO / RTO.
- [ ] Hàng rào ghi: thử INSERT phiếu bán vào `local_ledger` của shop đã chuyển (không qua mirror) thì bị chặn và có log.

## E. Bản sao `local_ledger` (D17, giai đoạn 1-4)

- [ ] **Khứ hồi:** lấy 1.000 đơn thật đủ loại (tiền mặt, chia tiền, QR, nợ, bill Z, đổi trả, hoàn), nhập vào PG rồi dựng lại snapshot. Kết quả phải giống dòng gốc, chỉ khác id / thời gian.
- [ ] Sửa đơn sau bán (thu thêm nợ, đổi HTTT, chuyển dòng sang Z): bản sao cập nhật **đúng dòng cũ**, không sinh dòng mới. Áp dụng cả với đơn cũ nhập từ lịch sử.
- [ ] Gửi lại cùng snapshot hai lần, hoặc gửi bản `version` cũ sau bản mới: WP không đổi gì.
- [ ] Endpoint mirror từ chối chữ ký sai và timestamp lệch > 5 phút.
- [ ] Không bắn `tgs_sale_completed` / `tgs_after_order_create` / `tgs_pos_return_committed`: plugin Viettel không tự phát hành, bridge không đẩy chứng từ.
- [ ] Có ghi `TGS_Global_Customer_History`: tra cứu toàn quốc trên WP thấy đơn mới.
- [ ] Khoá sổ WP không chặn bản sao; khoá sổ PG chặn đơn ngay từ đầu.
- [ ] HĐĐT (khi Q3 chọn giữ plugin): job chỉ chạy sau khi mirror của đơn đã `ok`.
- [ ] WP sập 1 giờ: bán vẫn chạy, mirror dồn hàng đợi rồi tự đổ hết, `ledger.reconcile` khớp.
- [ ] [W] Một đơn chỉ trừ tồn một lần: giữ chỗ được nhả đúng lúc phiếu xuất được ghi.
- [ ] **Diễn tập quay lui** ([09](09-migration-va-lo-trinh.md) §2) trên staging: chuyển sang `react`, bán, quay về `legacy`, POS cũ bán tiếp không trùng số, rồi chuyển lại `react`.
