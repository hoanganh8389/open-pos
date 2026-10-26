# 11. Kiểm thử và đối chiếu

Mỗi mục dưới đây phải được kiểm trên **môi trường staging**: tgs-ketoan với DB riêng (`ketoan_test`) và shop1 local có tồn test. Kiểm xong rồi mới tính giai đoạn tương ứng là hoàn thành. Mục nào có thể thì viết thành test tự động (Vitest cho `pos-core`, Playwright cho luồng).

## A. Màn bán hàng: tương đương tính năng (giai đoạn 2-3)

### A1. Tìm, quét, giỏ
- [ ] Gõ ≥2 ký tự thì ra dropdown 7 cột. ↑↓ Enter Esc hoạt động. Chọn / Chọn và thoát / Thoát. Chọn nhiều, double-click.
- [ ] Đúng 1 kết quả còn tồn thì tự thêm vào giỏ. Hết tồn thì toast "Sản phẩm đã hết hàng…".
- [ ] `htsoft_type=5` thì chặn, hiện ghi chú "Không được bán — chỉ xuất điều chỉnh".
- [ ] Máy quét HID trong ô tìm và khi không focus ô nào: không mất ký tự, không thêm đôi.
- [ ] Quét mã lô / mã HSD con thì thêm đúng lô, chặn mã đang nằm ở hoá đơn khác.
- [ ] Quét bằng camera, bật / tắt theo cấu hình.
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
- [ ] Đủ 12 loại chương trình cho cùng kết quả với engine PHP trên bộ đơn mẫu (≥ 200 đơn thật).
- [ ] Modal: chip đếm, lọc, tick cả dòng, dải kết quả applied / removed / blocked, "Tiến hành thanh toán" bằng Enter.
- [ ] Trần quà (theo chính sách và tồn), quà HSD / lô phải chọn đủ N.
- [ ] Quà ngoài: thêm, chốt gửi log, chặn thanh toán khi chưa duyệt, tự duyệt.
- [ ] Mã coupon.

### A4. Thanh toán và ra đơn
- [ ] Kiểm giỏ trước khi thanh toán: báo thay đổi tồn / giá / ĐVT / tên / thuế, "Bỏ hàng hết tồn", lỗi mạng thì cho qua kèm cảnh báo.
- [ ] Đơn dưới mức tối thiểu thì hiện overlay. Nghi trùng đơn thì bắt giải phép cộng, nhớ 120 giây.
- [ ] Tiền mặt: khách đưa điền sẵn, tính tiền thối, chặn khi khách đưa thiếu.
- [ ] Chia tiền: các luật ở [02](02-khao-sat-man-ban-hang.md) §4 (voucher bội số, khớp ±1đ, không trùng HTTT, confirm "Chuyển khoản").
- [ ] QR: tạo mã, đếm ngược 5 phút, tạo mã mới, nhận "đã thanh toán" qua SSE, xác nhận tay (chặn Enter, cần quyền), báo lệch tiền.
- [ ] Ghi (thu sau): confirm bán nợ, không có phiếu thu, đơn có công nợ.
- [ ] Gửi trùng `Idempotency-Key` (bấm 2 lần, mạng chập chờn) không sinh 2 đơn.
- [ ] Hai máy bán cùng SKU còn 1: chỉ một đơn thành công, máy kia nhận `OUT_OF_STOCK` rồi mở modal Kiểm giỏ.
- [ ] Bill: nội dung giống bản cũ (logo, SĐT che, lô / HSD, thanh toán, khách đưa / thối), In / In lại, F8, tự in nếu bật, không đóng bằng Esc.
- [ ] Đối trừ (đổi trả): hoàn + bán mới trong một transaction, phần chênh, chặn khi hàng mới thiếu tiền, không cho "Ghi thu sau".
- [ ] Bill Z: tự tách (SKU đuôi Z / quà 0đ sữa dưới 24 tháng), chuyển dòng sang Z, không chuyển ngược.

### A5. Hoá đơn điện tử
- [ ] Review: form người mua (tra MST, luật MST 10 / 12 / 13 số, email bắt buộc với CCCD), cảnh báo dưới 24 tháng xác nhận 2 lần, preview hoá đơn **khớp từng đồng** với hoá đơn Viettel phát hành.
- [ ] Phát hành chạy nền, toast thành công / thất bại, "Cứ bán tiếp".
- [ ] Gửi lại, email, xem log CQT, PDF.
- [ ] Điều chỉnh giảm cho phiếu hoàn.

### A6. Khác
- [ ] Phím tắt F1-F4, F8-F10, Enter / Esc theo modal trên cùng.
- [ ] Chốt ca: chặn khi còn HĐ chưa gửi, "Cố chốt" + "ok", xuất Excel tồn.
- [ ] Phiên hết hạn thì có modal đăng nhập lại; refresh token xoay vòng; thu hồi phiên từ quản trị thì máy bị đẩy ra.
- [ ] Đổi mật khẩu.
- [ ] Theme của shop, cỡ chữ, chế độ `touch` trên tablet / điện thoại.
- [ ] Mọi câu thông báo trong [02](02-khao-sat-man-ban-hang.md) §3 có trong `messages/vi.ts`.

## B. Trang con (giai đoạn 4-6)

Mỗi màn ở [03](03-khao-sat-cac-man-khac.md) phải đạt các điểm sau:
- [ ] Đủ cột như bản cũ, đúng thứ tự mặc định, lọc theo cột (16 toán tử), footer tổng, đặt lại cột.
- [ ] Đủ bộ lọc (ngày, trạng thái, chi nhánh, nhóm hàng…) và giá trị mặc định (hôm nay).
- [ ] Xuất Excel ra cùng cột và cùng số liệu với bản cũ.
- [ ] Modal và hành động giống bản cũ. Hành động cần "mật khẩu" nay thành "quản lý xác nhận".
- [ ] **Số liệu trùng khớp với bản cũ** khi chạy trên dữ liệu đã migrate, cùng khoảng ngày (xem C).
- [ ] Phân quyền: user không có quyền thì không thấy menu, API trả 403.

## C. Đối chiếu số liệu sau migrate (giai đoạn 4, chạy lại ở mỗi lần cắt chuyển)

Chạy theo từng shop, từng ngày, trong 90 ngày gần nhất (và toàn bộ lịch sử cho tồn).

| # | Chỉ số | Bản cũ | Bản mới | Ngưỡng |
|---|---|---|---|---|
| C1 | Số đơn bán, số bill Z | `local_ledger` loại 10 | `pos_orders` | = |
| C2 | Doanh thu trước thuế, thuế, tổng | `tgs-bc-tk` / BC bán hàng cũ | `/pos/reports/sales-summary` | ±0đ |
| C3 | Tiền theo hình thức thanh toán | Dashboard cũ "Tiền thanh toán" | `/pos/reports/dashboard` | ±0đ |
| C4 | Số phiếu hoàn, tiền hoàn | `local_ledger` loại 11 | `pos_returns` | = |
| C5 | Công nợ còn lại theo đơn | Đơn hàng cũ cột "Nợ" | `pos_orders.debt_total` | ±0đ |
| C6 | Tồn theo SKU tại T | `local_qty_for_skus` | `pos_stock_balances` | = |
| C7 | Sổ kho theo mặt hàng (nhập / xuất theo loại) | `/pos-stock-ledger` cũ | `/pos/reports/…ledger` | = |
| C8 | Tổng theo `docKey` | `accounting_events.total` | `pos_orders.total` qua `accounting_event_id` | ±0đ |
| C9 | Số khách / số SĐT khác nhau | `local_ledger_person` (gộp) | `partners` kind customer | = |
| C10 | Trạng thái HĐĐT | `local_viettel_invoice` | `pos_einvoices` | = |

## D. Phi chức năng

- [ ] Tải: 100 đơn / phút trên một chi nhánh, 30 đơn / giây toàn hệ thống trong 10 phút. p95 `POST /pos/orders` dưới 800ms, không có deadlock.
- [ ] Mở POS khi đã có cache ≤ 1,5 giây; lần đầu (snapshot 20k SP) ≤ 6 giây trên mạng shop.
- [ ] Mất kết nối API 30 giây: giỏ không mất, có thông báo, có mạng lại thì tự kết nối lại SSE.
- [ ] Bảo mật:
  - không còn mật khẩu viết cứng;
  - mọi endpoint ghi đều kiểm quyền và chi nhánh;
  - vé SSO dùng một lần, hết hạn sau 60 giây;
  - webhook VietinBank có chữ ký;
  - mọi thao tác nhạy cảm vào `pos_audit_log`.
- [ ] Sao lưu / khôi phục PG đã diễn tập, đo RPO / RTO.
- [ ] Hàng rào ghi: thử INSERT vào `local_ledger` của shop đã chuyển thì bị chặn và có log.
