# 02. Khảo sát màn bán hàng `/pos/`

Nguồn: giao diện thật trên shop1 (23/10/2026) và toàn bộ `templates/front/pos-layout-tailwind.php` (viết tắt **T**), các partial (**P/**) và JS (**JS/**). File này là **đặc tả tính năng** mà bản React phải đạt đủ. Mục nào đánh dấu ~~gạch ngang~~ hoặc ghi "dead" là code chết, không cần làm lại.

Phần lớn file mô tả hiện trạng. Những chỗ ghi "bản React" / "bản mới" là hướng làm, viết theo D10, D13, D14, D15, D17 ([00](00-README.md)). "Nhóm A" là nguồn danh mục, giá, tồn, khuyến mãi; nguồn này là kho hay kế toán chưa chốt (D13).

Ảnh: `anh/01-man-ban-hang.png`, `02-dropdown-tim-san-pham.png`, `03-menu-bao-cao.png`, `04-che-do-toan-canh.png`, `09-them-qua-ngoai.png`.

## Quan sát trên giao diện thật

- Khi mở trang, client gọi lần lượt: `tgs_pos_get_all_products` (toàn bộ catalog), `tgs_pos_get_next_sale_code`, `tgs_pos_get_categories`, `tgs_pos_get_products_by_category` (2 lần), `tgs_pos_get_payment_gateways`, `tgs_pos_check_session`. Query Monitor ghi nhận **187 câu SQL** cho riêng lần render trang.
- Console có lỗi service worker: `The path of the provided scope ('/') is not under the max scope allowed ('/wp-content/plugins/tgs_pos/assets/pwa/')`. PWA hiện đăng ký sai.
- Giỏ trống thì nút **Thanh toán** bị disable. Nút **Khuyến mãi** vẫn mở được modal, hiện "Không có lựa chọn khuyến mãi cần xác nhận".
- Shop1 local có tồn = 0 cho mọi mã. Chọn sản phẩm bằng "Chọn và thoát" thì hiện toast cảnh báo `#warningToast` "Sản phẩm đã hết hàng". Vì vậy luồng thanh toán (modal tiền mặt / QR / chia tiền / bill / gửi thuế) **chưa chụp được trên giao diện thật**; phần mô tả bên dưới lấy từ code. Muốn chụp nốt thì cần nâng tồn test (nút "Điều chỉnh tồn kho (test)").
- Góc phải dưới có đồng hồ "Tải lại sau 1:59:52": trang tự tải lại sau 120 phút. Dải "Hoạt động hôm nay của shop" hiện ở đáy màn.
- Chế độ "Toàn cảnh" ẩn header và menu, ô tìm sản phẩm kéo full ngang, nút đổi thành "Thoát toàn cảnh".

## 1. Bố cục

Ở T:5575-5583 có một ngã rẽ: nếu bật `TGS_POS_Mobile_V2` thì render luồng màn cảm ứng (`P/mobile-v2/*`: tổng quan, bán hàng, chọn SP, chọn khách, giỏ, khuyến mãi, thanh toán, kiểm hàng, menu tác vụ); nếu không thì render bố cục "compact" cho PC. Hai luồng dùng **chung** một state.

| Vùng | Chức năng | Ghi chú cho React |
|---|---|---|
| Splash khởi động | 4 thẻ (sản phẩm / tồn / giá / tối ưu) + thanh %, hiện tối thiểu 1,1 giây, tối đa 20 giây | Thay bằng skeleton + tiến trình tải catalog từ IndexedDB |
| Header | Logo, tên shop, menu 5 nhóm (Tổng quan; Đề nghị · Chuyển kho · Xuất điều chỉnh; Quỹ - Ngân hàng; Báo cáo (mega-menu 4 cột); Thiết lập), thẻ nhân viên (Chốt ca, Đổi mật khẩu, Đăng xuất), nút test "Điều chỉnh tồn" (chỉ khi không phải production) | Danh sách mục menu lấy từ API `bootstrap` (theo quyền). Theo D16: Đề nghị / Chuyển kho / Xuất điều chỉnh gọi bên giữ tồn; Quỹ - Ngân hàng gọi module `pos` |
| Thanh tab trang con | Tab "Bán hàng" cố định, tab ghim "Quản lý giao dịch thanh toán", tối đa 10 tab iframe, kéo thả, chuột giữa để đóng, "Đóng hết" | Đổi thành route của React; giữ khái niệm "tab làm việc" bằng router + keep-alive |
| Toolbar | **Lý do xuất** (dropdown mã + nhãn, mặc định XBA), **Tìm sản phẩm** (SKU / barcode / tên + nút camera), **Số phiếu xuất** (chỉ đọc), **Ngày xuất**, **Ca làm việc** (Sáng / Chiều), **Hình thức TT** (Tiền mặt / QR VTB CT / Đa HTTT), **Nguồn bán** | |
| Dropdown kết quả tìm | 7 cột: STT, Mã hàng, Tên SP, Đơn vị, Tồn, Đơn giá, Ghi chú ("Không được bán — chỉ xuất điều chỉnh" khi `htsoft_type==5`). Dải trạng thái "Đang lấy tồn & giá mới nhất… / ✓ Tồn & giá đã cập nhật". Nút Chọn / Chọn và thoát / Thoát. Chọn nhiều dòng, double-click để thêm ngay | Ảnh 02 |
| Tab hoá đơn | "Hóa đơn N" (có ×), nút "+". Bên phải: Toàn cảnh, "Thêm quà ghi log kế toán", "Xóa giỏ" | Mỗi tab là một đơn nháp |
| Dải đối trừ / quà ngoài | Đối trừ: mã phiếu hoàn, tiền hoàn, "Bỏ phần hoàn". Quà ngoài: banner theo trạng thái composing / pending / approved / rejected | |
| **Bảng giỏ** | 13 cột: STT, Mã hàng (↻ đã đồng bộ / ✕ bị chặn), Tên (tag TẶNG / KM -x), SL (−/+, sửa tại chỗ, ↑↓ Enter Esc), ĐVT (select đổi đơn vị), Đơn giá, SL tồn (kèm "(−n)" đang bị tab khác giữ), Thuế (chỉ hiện "chưa khai"), CK%, CK VNĐ, Thành tiền, HSD, Ghi chú (nút xoá). Cột kéo giãn được. Dòng tổng ở đáy | Lưới ảo hoá, sửa tại chỗ bằng bàn phím |
| Panel khách | Ô tìm (debounce 300ms) + nút địa cầu (tra toàn quốc), dropdown (Khách lẻ / + Tạo khách / kết quả / gợi ý Toàn quốc). 3 nút: Khách mua hôm nay, Lịch sử khách tại shop, Lịch sử toàn quốc. Ô sửa tại chỗ: Mã KH (khách lẻ hiện "KL"), Tên KH ("Bán cho người tiêu dùng"), Địa chỉ, MST, Email | |
| Thẻ thanh toán | Ghi chú tổng (+ Mở rộng), Thu gọn / Mở rộng, Tiền hàng, Chiết khấu, **Tổng thanh toán**, nút **Khuyến mãi** (nhấp nháy, badge), **Thanh toán** (hoặc "Xác nhận hoàn kết hợp đổi trả"), **Ghi (thu sau)** | |
| Widget nổi | Dải hoạt động hôm nay (tự tắt sau 15 giây), nút tải lại, đồng hồ auto-reload, `#print-area` | |

## 2. Modal / overlay (42 loại)

| # | Modal | Mục đích, trường | Nút | Mở bởi | AJAX |
|---|---|---|---|---|---|
| 1 | Trang con (iframe) | Trên giao diện cảm ứng, trang con mở toàn màn | Quay lại bán hàng (Esc) | menu | postMessage |
| 2 | **Khuyến mãi** | Chip đếm (số dòng / đã chọn / chưa hoàn tất / đang lọc / đang cập nhật). Dải kết quả tick (applied / removed / blocked + "Chọn lại"). Ô lọc. Bảng 10 cột: Chọn, Loại (TẶNG n / GIẢM x% / HẾT TỒN), Mã, Tên + nhãn nhóm quà, ĐVT, SL tặng, SL tồn, Giá lẻ, Giá KM, Đã chọn | Tiến hành thanh toán (Enter), Đóng | nút Khuyến mãi; tự nhắc khi bấm Thanh toán | `tgs_pos_check_promotions` |
| 3 | ~~Thông tin sản phẩm~~ | dead | | | |
| 4 | Đóng hoá đơn? | Cảnh báo mất dữ liệu | Hủy / Đóng | × trên tab | — |
| 5 | **Thêm quà tặng ngoài** | Tìm trong RAM (debounce 250ms), danh sách kèm tồn; dòng thêm vào là quà 0đ, phải chốt gửi log Zalo trước khi thanh toán | click thêm, × | "Thêm quà ghi log kế toán" | — |
| 6 | Chốt gửi log kế toán? | Ghi chú tổng, "Tên kế toán cần nhắc" | Huỷ / Gửi log & tự động duyệt | banner | `tgs_pos_gift_submit_for_approval` |
| 7 | **Thêm / Sửa khách thành viên** | SĐT* (kiểm trùng, debounce 500ms), Tên*, khối "SĐT này đã có" (Chọn khách này / Sửa thông tin), Ngày sinh bé (dd/mm/yyyy + picker), Địa chỉ, Email, MST, Ghi chú | Khách lẻ/Đóng, Lưu và chọn / Lưu cập nhật | "+ Tạo khách", Enter khi tìm không thấy | `search_customer`, `customer_create` / `save_customer` |
| 8 | ~~Đổi màu giao diện~~ | dead | | | |
| 9 | **QR chuyển khoản** | Trái: tổng đơn, từng dòng thanh toán, kiểm khớp / LỆCH. Phải: ảnh QR / "Mã QR đã hết hạn" / "Đang tạo QR...", Số TK, Chủ TK, Nội dung CK, "Đang chờ thanh toán (n/40)", đếm ngược 5 phút | Hủy, In mã QR, Tạo mã mới, Đã thanh toán | sau `save_order` trả `requires_qr_payment` | `check_payment_status`, `regenerate_payment_qr`, poll `vtb_check_payment` 3 giây |
| 10 | Xác nhận QR thủ công | Cảnh báo, **cố ý chặn Enter** | Hủy / Xác nhận đã thanh toán | "Đã thanh toán" | `check_payment_status` với force_commit=1 |
| 11 | ~~Đổi điểm lấy quà (2 bản trùng)~~ | không có trigger | | | `check_promotions` include_rewards, `get_customer_points` |
| 12 | **Đa hình thức thanh toán** | Tổng cần thu (hoặc phần chênh khi đối trừ). Mỗi hình thức một dòng (checkbox + số tiền): Tiền mặt, QR VTB CT, các HTTT có "Hiện POS", Voucher, Voucher 20K, Voucher 37K. Đếm tờ voucher, lỗi theo dòng, "Đã nhập / Đã khớp / Còn thiếu / Thừa" | Hủy (Esc), Xác nhận & Thanh toán (Enter) | Thanh toán khi HTTT = split | → `save_order` |
| 13 | **Kiểm giỏ** "Có mặt hàng không bán được" / "Tồn kho / giá vừa thay đổi" | Nhóm dòng bị chặn, danh sách thay đổi | Để tôi xem lại giỏ, Bỏ hàng hết tồn khỏi giỏ, Đã hiểu, tiếp tục | `ensureCartReady()` trước khi thanh toán | `get_stock_for_skus` live |
| 14 | **Thu tiền mặt** | Phải thu, **Khách đưa** (điền sẵn, bôi đen), Trả lại khách, lỗi | Hủy (Esc), Xác nhận (Enter) | Thanh toán tiền mặt | → `save_order` |
| 15 | Xác nhận hoàn kết hợp đổi trả | Phiếu đối trừ, phần chênh và HTTT, tiền khách trả thêm | Hủy / Xác nhận | nút đối trừ | `save_order` + `pending_exchange` |
| 16 | **Bill** (`P/pos-receipt-template.php`) | Logo, cửa hàng, "PHIẾU BÁN HÀNG / INVOICE", số HĐ, ngày, NV, khách (SĐT che), bảng Tên / SL / Đơn giá / CK / Thành tiền + lô / HSD, các dòng tổng, thanh toán, khách đưa / thối, chưa thanh toán, điểm, footer. **Không đóng bằng Esc** | In / In lại, Ghi chú, hook "Gửi lên cục thuế" | sau khi lưu đơn | `get_order_detail`, `sale_bill_zalo_notify` |
| 17 | Ghi chú hoá đơn | textarea | Hủy / Lưu | "Mở rộng" | — |
| 18 | Ghi chú đơn đã lưu | Số HĐ, textarea | Hủy / Lưu | nút trong bill | `update_order_note` |
| 19 | **Kiểm tra hàng trước khi gửi thuế** (toàn màn) | Form khách xuất HĐ (MST + Tra cứu, Tên KH, Tên công ty (khoá nếu tra ra), Địa chỉ*, SĐT, Email), cảnh báo SP dưới 24 tháng, Bill 1 "gửi CQT" (✓ / ✗ / 🔒; click dòng 0đ để chuyển sang Z), Bill 2 "mã Z", **xem trước hoá đơn GTGT** | Hủy gửi thuế (Esc), Gửi thuế & in bill (Enter) | tự mở sau khi có bill | `viettel_pos_get_items_for_review`, `lookup_tax_code`, `cache_tax_code`, `viettel_pos_update_danger_flags`, `viettel_send_from_sale`, `viettel_pos_send_invoice_email` |
| 19b | Chuyển dòng sang bill Z / về bill chính | Tên, SKU, SL, giải thích | Huỷ / Chuyển | click dòng | |
| 20 | Đang gửi HĐ lên CQT / Chi tiết HĐĐT | State, Transaction, HTTP, log dev | Làm mới log, Để sau, Sửa người mua, Gửi lại, Xem DS gửi thuế | nút thuế trong bill | `viettel_get_sale_debug_log`, `viettel_pos_retry_invoice` |
| 21 | ~~Import hoá đơn HTSoft~~ | không có trigger (~600 dòng) | | | |
| 22 | **Quét barcode** (camera) | video, khung, trạng thái, mã đã quét. Bản React: zxing-wasm qua `barcode-detector` (D15) | Quét lại, Sử dụng, Đóng | nút camera | — |
| 23 | Xác nhận chung | tiêu đề, nội dung | Hủy (Esc), Xác nhận (Enter) | F9, sau khi lưu cài đặt | — |
| 24 | **Phiên đăng nhập hết hạn** | thông báo | Đăng nhập lại | fetch guard, `check_session` 60 giây | |
| 25 | **Chọn mã định danh / lô** | thông tin SP, ô tìm, lưới lô (Lô, NSX, HSD, còn N ngày, "Đang ở Hóa đơn X" bị khoá) | Hủy / Xác nhận (≥1) | thêm SP có tracking | `get_product_lots` |
| 26-27 | ~~Chọn số lượng (luồng cũ)~~ | | | | |
| 28 | **Chọn HSD** (SP con theo HSD) | SP cha, từng SP con (màu <30 / <90 ngày), SKU, tồn, giá, −/ô/+ | Hủy / Xác nhận (tổng >0) | SP cha có HSD | `get_hsd_children` |
| 29 | Chọn HSD cho quà | như #28, phải chọn đủ N | | quà có HSD | `get_hsd_children` |
| 30 | ~~Chọn danh mục~~ | dead | | | |
| 31 | Chọn mã định danh cho quà | phải đủ N | | quà có tracking | `get_product_lots` |
| 32 | Điều chỉnh tồn kho TEST | tìm mã, "Nâng tồn lên", bảng, **mật khẩu**. Bản React: chỉ có ở môi trường test, gọi bên giữ tồn; lúc chạy fake thì sửa tồn trong fake | Tạo phiếu điều chỉnh | nút tester | `fake_stock_*` |
| 33 | Đổi mật khẩu | cũ / mới / xác nhận | Huỷ / Đổi | menu tài khoản | `tgs_landing_change_password` |
| 34 | Tour lần đầu (2 bước) | mũi tên neo vào mục menu | (không bỏ qua được) | lần đầu | `tour_seen` |
| 35 | Cấu hình QR và bill của shop | ảnh QR, ảnh phiếu, người điền, thông tin in phiếu, ngân hàng | Đóng / Để sau / Gửi | menu Thiết lập | `qr_front_save` |
| 36 | "Không ra được đơn Xđ" | đơn dưới mức tối thiểu (1.000đ) | Đã hiểu | `ensureMinSaleTotal` | |
| 37 | **"⚠ Có thể TRÙNG ĐƠN"** | so với đơn gần nhất cùng tổng tiền (mã, giờ, NV, khách, dòng); **phải gõ đúng phép cộng a+b ngẫu nhiên**; nhớ xác nhận 120 giây | Không ra đơn / Vẫn ra đơn mới | `confirmNotDuplicateSale` | `check_dup_sale` |
| 38 | **Chốt ca** | còn chứng từ chưa gửi / lỗi thuế thì chặn: bảng phiếu, "Mở Kiểm tra gửi thuế", checkbox "Cố chốt" + gõ "ok" | Để gửi lại đã / Vẫn chốt ca | menu tài khoản | `viettel_pos_list_statuses`, `shift_close_forced`, `stock_report` → xuất Excel tồn |
| 39 | HĐ điều chỉnh giảm cho phiếu hoàn | bảng âm kiểu Viettel | gửi / bỏ qua | đối trừ | `viettel_confirm_return_adjustment` |
| 40 | Làm mới trang | đếm ngược | Để sau 15 phút / Tải lại ngay | sau 120 phút rảnh | |
| 41 | Quà thủ công (đang ẩn) | 2 bước: tìm quà → chọn dòng cha | Thêm vào giỏ | | |
| 42 | Sheet mobile v2: khách, chia tiền | thay #7, #12 khi isMobile | | | |

**Bản React cần làm:** khoảng 30 modal (bỏ 8 cái dead). Gom về **4 khuôn chung**: Dialog (xác nhận), Sheet / Drawer (form), FullscreenPanel (review thuế, QR), Picker (chọn lô / HSD / khách / sản phẩm).

Nhóm modal thuế (#16 nút "Gửi lên cục thuế", #19, #19b, #20, #39, phần thuế của #38) phụ thuộc Q3 ([10](10-cau-hoi-mo.md)): giao diện giữ nguyên, nhưng server phía sau là plugin Viettel cũ (job `einvoice.issue` chạy sau khi bản sao `local_ledger` đã ghi, D17) hoặc bản port sang module `pos`.

## 3. Thông báo

Cơ chế hiện tại:
- Bootstrap Toast 4 loại (success / error / info / warning), hiện 3 giây, không xếp hàng;
- `showVtbToast`;
- `window.confirm` / `alert` native (6 chỗ);
- modal xác nhận chung;
- thông báo nội tuyến trong modal.

Bản React dùng **một** hệ toast có hàng đợi và một `confirm()` dạng promise. Danh mục câu thông báo cần giữ nguyên chữ (đã chuẩn hoá chính tả, bỏ bản không dấu bị trùng):

| Nhóm | Câu mẫu (rút gọn) | Nguồn |
|---|---|---|
| Giỏ / tồn | "Chưa khai thuế suất cho {label} — không ra đơn được…"; "Chỉ bán được {n} {unit} — {held}"; "Tồn chỉ còn {n} {unit}"; "Mặt hàng {sku} hệ thống quy định không được bán (chỉ dùng xuất điều chỉnh)."; "Sản phẩm đã hết hàng, không thể thêm vào giỏ."; "Mã này đang ở hóa đơn khác…"; "\"{name}\": cần chọn đủ {need} mã định danh (đang có {have})."; "Sản phẩm theo dõi lô/HSD: tăng SL bằng chọn thêm mã định danh."; "Đã thêm {name}" | pos-cart.js, pos-ui.js, pos-category.js |
| Barcode | "Quét camera đang tắt trong Cấu hình POS"; "Mã này đã có trong giỏ"; "Mã không hợp lệ"; "Đã bỏ qua sản phẩm cần chọn thêm HSD/lô khi thao tác chọn nhiều." | pos-barcode.js |
| Kiểm giỏ | "Đã cập nhật {n} dòng theo tồn & giá mới nhất"; "Không kiểm tra được tồn/giá mới nhất. Vẫn cho tiếp tục."; "Vừa hết hàng (trước đó hiển thị còn X)"; "ĐVT \"a\" không còn trong bảng giá → chuyển sang \"b\""; "Đơn giá a → b"; "Quà vượt mức được tặng: a → b" | pos-cart-verify.js L387-742 |
| Khuyến mãi | "Cần chọn đủ quà tặng hoặc xử lý khuyến mãi trước khi thanh toán"; "Đã áp dụng khuyến mãi. Bấm Thanh toán lần nữa để hoàn tất."; "Hết tồn — không tặng được"; "Trùng khuyến mãi — không chọn được"; "Chương trình chỉ cho tặng tối đa {p}."; "Đã áp dụng mã: {code}" | pos-ui.js, pos-promotion.js |
| Quà ngoài | "Hoá đơn đã chốt gửi kế toán duyệt — không thêm được nữa."; "Mặt hàng quản lý theo lô/HSD — chưa hỗ trợ ở đây…"; "Đã tự động duyệt." / "Đã gửi kế toán duyệt." | pos-gift-approval.js |
| Khách | "Vui lòng nhập số điện thoại" / "…tên khách hàng"; "SĐT đã tồn tại, hãy chọn khách hàng bên dưới"; "Chưa có hồ sơ cho {phone}, đang để tạm tên trên đơn."; "Email không hợp lệ" | pos-customer.js |
| Đơn | "Hoá đơn có quà tặng ngoài chưa được duyệt."; "Đơn đổi trả không dùng 'Ghi (thu sau)'…"; "Lưu đơn thất bại"; "Không thể cấp mã hóa đơn mới"; "Thiếu mẫu in hóa đơn…"; confirm "Ghi phiếu BÁN NỢ (thu tiền sau)?…" | pos-order.js |
| Thanh toán | "Cần có tiền hàng trước khi tạo mã QR."; "Mã QR đã hết hạn. Bấm \"Tạo mã mới\"…"; "Đã nhận {amount} từ {name}"; "Lệch tiền: yêu cầu … — GD thực …"; "Đã thanh toán thành công!"; "Đã xác nhận thanh toán thủ công và lưu đơn."; confirm "⚠ CHUYỂN KHOẢN = TIỀN VÀO TÀI KHOẢN CÔNG TY TỔNG NHCT09…" | pos-payment.js, pos-split-payment.js |
| Thuế | "Đơn còn mã Z chưa tách — không gửi thuế được."; "{Đơn X}: đã phát hành hoá đơn & gửi CQT thành công." / "…CHƯA thành công — Cứ bán tiếp, gửi lại sau ở Báo cáo → Kiểm tra gửi thuế."; "Đã gửi hoá đơn tới {email}" | pos-payment.js L1870-2836 |
| Đối trừ | "Chưa chọn dòng hàng nào để hoàn."; "Đã ghi nhận hoàn {x}đ. Chọn hàng bán mới rồi bấm Thanh toán…"; "Hàng bán mới (…) chưa đủ bù phiếu hoàn (…)" | pos-exchange-return.js |
| Phím tắt | "Đã tạo hóa đơn mới (F4)"; "Đã xóa giỏ hàng (F9)"; "Giỏ hàng trống" | pos-keyboard.js |

> Khi code React, gom toàn bộ câu thông báo vào `src/core/messages/vi.ts` (repo `tgs_pos_react`). API trả `error.code` + `message`; client hiển thị câu theo mã, thiếu mã thì hiện `message` của server.

## 4. Validate

**Nguyên tắc cho bản mới:**
- Luật nào ảnh hưởng tới tiền, tồn hay chứng từ thì **server phải kiểm**. Client chạy lại cùng luật (schema zod / hàm thuần trong `src/core`) chỉ để báo lỗi sớm và để bán được khi offline.
- Server có hai bên, tuỳ luật:
  - **module `pos`** kiểm đơn, tiền, khách, khuyến mãi. Khuyến mãi được tính lại bằng cùng engine TS với client (D14).
  - **bên giữ tồn** (nhóm A, D11) kiểm tồn, lô, HSD, mã cấm bán. Ở nhánh K của D13 việc này nằm trong cùng transaction chốt đơn; ở nhánh W thì là bước giữ tồn (reserve).
- Đơn offline được client chấp nhận dựa trên tồn trong cache. Lúc đồng bộ, bên giữ tồn mới là bên quyết định. Cách xử lý khi thiếu tồn (cho âm rồi xử lý sau, hay trả lỗi về cho thu ngân): [10](10-cau-hoi-mo.md) Q19.

| Khu vực | Luật | Server hiện có kiểm? | Bản mới: ai kiểm |
|---|---|---|---|
| Tìm SP | ≥2 ký tự; query số thì khớp nguyên cụm; đúng 1 kết quả thì tự thêm | — | Chỉ client |
| Thêm vào giỏ | `htsoft_type==5` → chặn; tồn ≤0 → chặn; vượt (tồn − đang giữ ở tab khác) → kẹp | Có (tồn lúc chốt) | Bên giữ tồn |
| Lô / mã định danh | không trùng trong giỏ, không thuộc tab khác; SP tracking thì `số mã == SL` | Có | Bên giữ tồn |
| HSD con | tổng >0; từng con ≤ tồn | Có | Bên giữ tồn |
| Quà lô / HSD | chọn đúng N | Một phần | Module `pos` (đủ N), bên giữ tồn (lô còn) |
| SL quà | ≤ min(chính sách, tồn) | Có (quỹ quà) | Module `pos` (chính sách, D14), bên giữ tồn (tồn) |
| Thuế suất | mọi dòng phải có thuế suất đã khai | **Có** (cổng thuế) | Module `pos`, dùng thuế suất trong danh mục nhóm A |
| Kiểm giỏ trước thanh toán | tải lại tồn / giá live, tự sửa ĐVT / SL / giá; có blocker thì chặn; TTL 4 giây; lỗi mạng thì cho qua kèm cảnh báo | Server tự tính lại tổng | Client gọi nhóm A; module `pos` tự tính lại tổng khi chốt |
| Tổng tối thiểu | ≥ `minSaleTotal` (1.000đ) | Có | Module `pos` |
| Chống trùng đơn | cùng tổng tiền với đơn gần nhất → bắt giải phép cộng | `check_dup_sale` | Module `pos`. Đây là chống thu ngân bấm hai đơn giống nhau; chống gửi lặp do mạng là việc của `Idempotency-Key` |
| Nút Thanh toán | giỏ >0, không bận (đang check KM / lưu / verify / tải bill) | — | Chỉ client |
| Khuyến mãi | còn quà / HSD / mã chưa chọn, hoặc có dòng chọn được mà chưa chọn → bắt mở modal | Một phần | Module `pos` (D14) |
| Quà ngoài | trạng thái phải approved hoặc không có | Có | Module `pos` |
| Đối trừ | hàng mới ≥ tiền hoàn; không được "Ghi thu sau" | Có | Module `pos` |
| Tiền mặt | khách đưa ≥ phải thu (trừ đơn 0đ) — "Khách đưa đang thiếu {x}đ so với hoá đơn." | — | Module `pos` (**mới**) |
| Chia tiền | ≥1 hình thức; dòng tick phải >0; voucher 20K / 37K là bội số mệnh giá; tổng khớp ±1đ; không trùng hình thức | Có (payment plan) | Module `pos` |
| QR | tiền >0; hết hạn thì chặn "Đã thanh toán" | Có | Module `pos` |
| Khách | SĐT* + Tên*; SĐT `^(0\|\+84)[0-9]{8,10}$` hoặc `^[0-9]{9,11}$`; ≥9 số thì kiểm trùng; ngày sinh dd/mm/yyyy có thật, không ở tương lai; email đúng regex | Có | Bên giữ khách ([10](10-cau-hoi-mo.md) Q17) |
| Người mua HĐ | MST 10 / 12 / 13 số; có MST thì bắt buộc Tên (không được là "Khách lẻ"); Địa chỉ bắt buộc; MST 12 số (CCCD) thì Email bắt buộc | Có (Viettel) | Bên phát hành HĐĐT (Q3) |
| Review thuế | còn mã Z chưa tách → chặn; có hàng dưới 24 tháng → xác nhận 2 lần | Có | Bên phát hành HĐĐT (Q3) |
| Chiết khấu tay | % trong 0..100; VNĐ ≤ tổng dòng; không áp cho dòng quà hoặc dòng đã có CK tự động | Một phần | Module `pos` (**kiểm đủ**) |
| Điều tiết Enter | bỏ auto-repeat, cooldown 150ms, khoá Enter ngay sau khi mở màn mới | — | Chỉ client |

## 5. Bàn phím, máy quét, lưu trữ

**Phím tắt:**

| Phím | Tác dụng |
|---|---|
| F1 | Focus ô tìm sản phẩm |
| F2 | Focus ô tìm khách |
| F3 | Thanh toán nhanh |
| F4 | Mở hoá đơn mới |
| F8 | In (khi bill đang mở) |
| F9 | Xoá giỏ (có confirm) |
| F10 | Mở Tổng quan |
| Enter (ngoài ô nhập) | Bấm nút xác nhận của modal trên cùng; không có modal thì bắt đầu thanh toán |
| Enter trong ô tìm đang trống | Thanh toán |
| Esc | Đóng modal theo thứ tự ưu tiên (bill thì không) |
| ↑↓ Enter Esc | Điều hướng trong mọi dropdown và ô SL |

Thêm: Ctrl+C copy chữ thuần.

**Máy quét:**
1. Máy quét HID gõ vào ô tìm: các phím cách nhau <50ms thì coi là scan. Thứ tự tìm: RAM → mã lô / HSD con (`search_by_lot_barcode`) → tìm trên server.
2. Listener toàn cục khi không focus ô nào: phím cách nhau <80ms, ≥4 ký tự, kết thúc bằng Enter hoặc timeout 150ms.
3. Camera: dùng `BarcodeDetector` gốc nếu trình duyệt có, không có thì dùng `@zxing/library` 0.21.3; riêng iOS dùng zxing-wasm 3.0.2 (T:167, T:10953-10956). Chống quét đôi trong 800ms. Bản React gộp lại thành một đường: package `barcode-detector` (D15), vẫn giữ chống quét đôi.

**Lưu trữ phía client:**
- `localStorage.tgs_pos_cart_state`: mọi tab, gồm giỏ, khách, meta, promotionState, exchangeReturnDraft; hết hạn sau 8 giờ.
- Cấu hình máy: theme, camera, âm thanh, cỡ chữ, cột lưới.
- Catalog khoảng 20k SP để trong RAM, tải lại mỗi lần mở trang.
- Không dùng IndexedDB.

Bản React (D5): đưa catalog, định nghĩa khuyến mãi (D14), các giỏ nháp và hàng đợi đơn offline vào IndexedDB. Catalog chỉ tải phần thay đổi. `localStorage` chỉ còn giữ cấu hình máy.

**Polling:**

| Việc | Chu kỳ |
|---|---|
| Tồn | 30 giây |
| Phiên đăng nhập | 60 giây |
| VietinBank | 3 giây |
| Tự tải lại trang | 120 phút |

## 6. AJAX của màn chính (khoảng 60 action)

> 🧪 Trong bản React, dữ liệu thuộc nhóm **Sản phẩm, Khuyến mãi / điểm, tồn** dưới đây lấy từ **nguồn nhóm A** (D10; là kho hay kế toán chưa chốt, D13). Phần này chạy **FAKE** cho tới khi có API thật ([13](13-fake-api.md) §3). Các nhóm còn lại do module `pos` cung cấp, trừ hai chỗ: khách hàng (Q17) và thuế (Q3).

| Nhóm | Action |
|---|---|
| Sản phẩm | `get_all_products`, `search_products`, `search_by_lot_barcode`, `get_product_lots`, `get_hsd_children`, `get_categories`, `get_products_by_category`, `get_stock_for_skus`, `get_converter_configs`, (`htsoft_map_skus`, `tgs_ai_process_pos_file`: dead) |
| Khuyến mãi / điểm | `check_promotions`, `apply_coupon`, `get_customer_points` |
| Khách | `search_customer`, `customer_search_all`, `global_customer_lookup`, `customer_resolve`, `customer_create`, `save_customer`, `lookup_tax_code`, `cache_tax_code` |
| Đơn / thanh toán | `get_next_sale_code`, `check_dup_sale`, **`save_order`**, `get_payment_gateways`, `check_payment_status`, `regenerate_payment_qr`, `vtb_check_payment`, `get_order_detail`, `update_order_note`, `sale_bill_zalo_notify` |
| Quà ngoài | `gift_submit_for_approval`, `gift_check_approval` |
| Thuế (plugin Viettel) | `viettel_pos_get_items_for_review`, `viettel_send_from_sale`, `viettel_pos_update_danger_flags`, `viettel_get_sale_debug_log`, `viettel_pos_retry_invoice`, `viettel_pos_send_invoice_email`, `viettel_confirm_return_adjustment`, `viettel_pos_list_statuses` |
| Kho / ca / test | `stock_report`, `shift_close_forced`, `fake_stock_products / search / create` |
| Hệ thống | `check_session`, `log_logout_reason`, `log_activity_batch`, `tour_seen`, `tgs_landing_change_password`, `qr_front_save`, `get_dashboard_stats` (mobile) |

**Payload `save_order` hiện tại** (`pos-order.js` L1178-1316), là cơ sở cho `POST /pos/orders` ([06](06-hop-dong-api.md)):
- `items` (cart thô) và `products` (đã chuẩn hoá, mỗi dòng gồm): product_id, quantity, price (trước thuế), tax_percent, tax_amount, subtotal_no_vat, price_after_discount, discount_type / value / amount, lot_barcodes, note, is_gift, is_under24_promo_danger, gift_scope / parent_*, promotion_id / type, sku, unit, unit_quantity, unit_ratio, unit_name, promotion_discount_meta, manual_promotion.
- Tiền và khách: total, payment_method, credit_sale, cash, change, customer_cash_given / change, receipt_no, customer_*, tgs_person_id, **checkout_token**, order_note, sale_source, export_reason.
- Chia tiền: is_split_payment, split_payments[{method, amount, label}].
- Khuyến mãi / điểm: discount, applied_promotions, gift_products, gift_product_lots, points_used, selected_rewards.
- Đổi trả: pending_exchange.

Những gì đổi khi chuyển sang `POST /pos/orders`:
- Bỏ `items` thô, chỉ gửi `products` đã chuẩn hoá.
- `checkout_token` được thay bằng hai thứ:
  - id đơn (UUID v7) do client sinh, giữ cố định theo tab;
  - header `Idempotency-Key`, sinh mới cho mỗi lần bấm thanh toán ([06](06-hop-dong-api.md)).
- Server không tin các số tiền client gửi lên (total, discount, tax_amount…). Module `pos` tự tính lại và trả lỗi nếu lệch.

**Response:**
- order_id, sale_code, next_sale_code, prefetched_sale_codes;
- requires_qr_payment, qr_url, gateway_info, qr_expires_at_ts;
- applied_promotions, points_earned, issued_vouchers;
- exchange_tax_adjustment.

## 7. Dữ liệu server chèn vào trang (`window.posTailwindConfig`)

Bản mới gom tất cả vào **một** endpoint `GET /pos/bootstrap` của module `pos`. Riêng danh mục, giá, khuyến mãi không nằm trong bootstrap mà tải riêng từ nhóm A. Nội dung hiện có:
- **Shop / nhân viên:** ajaxUrl, nonce (bản mới bỏ, thay bằng JWT từ SSO); tên / địa chỉ / SĐT / giờ / logo shop; tên thu ngân (NV HTsoft liên kết); mã shop; tài khoản ngân hàng.
- **Danh mục chọn:** danh mục được chọn; nguồn bán và lý do xuất (options + mặc định); HTTT hiện ở POS.
- **Số phiếu:** 10 mã phiếu dự phòng (`prefetchedSaleCodes`). Bản mới: dải số phiếu cấp trước cho từng máy (D5), chỉ cấp ở PG (D17).
- **Cấu hình:** autoPrintBill, qrCountdownSeconds = 300, nội dung CK; số lẻ đơn giá / thành tiền hoá đơn; theme; Mobile V2 bật hay không; manual promotion bật hay không.
- **Thống kê onboarding:** my_summary, today_goal, leaderboard.
- **Thuế:** ký hiệu hoá đơn (hiện đang viết cứng), MST người bán.
- **Cấu hình QR shop.**
