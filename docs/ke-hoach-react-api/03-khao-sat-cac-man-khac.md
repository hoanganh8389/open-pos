# 03. Khảo sát các trang con và màn admin

Nguồn gồm hai phần:
- quét giao diện thật 31 trang trên shop1: tiêu đề, nút, ô lọc, cột bảng, modal có trong DOM, AJAX gọi lúc mở trang;
- đọc toàn bộ template trong `templates/` (trừ màn bán hàng).

Ảnh minh hoạ: `anh/05-tong-quan.png`, `06-don-hang.png`, `07-bao-cao-ban-hang.png`, `08-kiem-tra-gui-thue.png`.

## 0. Khung chung của trang con

- **Định tuyến:** mỗi trang là một WP Page slug `pos-xxx`, gán template trong `include/class-tmdpos-init.php` L1312-1507 (hàm `tmdpos_screen_template`). Khung dùng chung ở `partials/pos-layout-common.php`, nạp Tailwind tĩnh, Alpine, flatpickr, SheetJS, smart-grid, excel-tools, return-modal.
- **Thành phần lặp lại ở gần như mọi trang:**
  - Card lọc **Từ / Đến ngày**, kèm "Lọc theo ngày" và "Hôm nay".
  - **Smart-grid**: bảng có hàng lọc theo từng cột. Mỗi ô lọc có 16 toán tử (∋ chứa, =, ≠, <, ≤, >, ≥, ∌, ^, $, *, biểu thức, rỗng, có dữ liệu, nhiều giá trị), cùng nút "Đặt lại cột", cột kéo giãn và footer tổng.
  - **Xuất Excel** phía client: gom mọi trang bằng `TGSPosPagination.collectAll`.
  - Phân trang 50 dòng.
- **Modal dùng chung** (partials):
  - `#order-detail-modal`: hai khung, hoá đơn và chi tiết phiếu. Có In lại, Lịch sử thanh toán, Ghi chú, Hoàn hàng, Hoàn kết hợp đổi trả.
  - `#return-modal`: chọn dòng hoàn, hạn 3 ngày, phương thức Tiền mặt.
  - `#tgs-payment-history-modal` (1.420 dòng): 3 ô Tiền hàng / Đã thu / Còn nợ, danh sách phiếu thu. "Thu thêm" bằng Tiền mặt / QR / Đa HTTT, voucher phải là bội số mệnh giá, không được vượt công nợ. Kèm QR thu thêm và sửa hình thức thanh toán.
  - Đổi mật khẩu.
- **Giao tiếp với màn bán hàng** qua postMessage:
  - `tgs_pos_sell_next`: "Bán tiếp" cho khách;
  - `tgs_pos_open_page`;
  - `tgs_pos_settings_saved`;
  - `tgs_pos_close_page_modal`.

  Trong React, các message này thành lời gọi điều hướng / store nội bộ.
- **Phân quyền:**
  - AJAX chỉ kiểm nonce + đăng nhập.
  - Phân quyền site (bảng `wp_tgs_pos_site_permissions`) chỉ áp cho 15 tiêu đề cũ.
  - Quyền nghiệp vụ rải rác: hoàn hàng "không đổi trả" chỉ cho kế toán (`class-tgs-pos-return-permission.php`); stock-max đi qua `TGS_Permission`; mật khẩu viết cứng cho huỷ phiếu nội bộ và xoá đề nghị.
  - Recon gate chặn mọi trang POS trong 06:30-20:00 nếu tồn lệch HTsoft.

## 1. Danh sách màn hình

> 🧪 Mọi cột "Nguồn mới" dưới đây chạy bằng **fake API** cho tới khi có API thật ([13](13-fake-api.md)).

Cột **Nguồn mới** nêu nơi màn này đọc / ghi sau khi chuyển. Có ba loại nguồn:
- **Module `pos`**: bảng `pos_*` trong PG ([05](05-mo-hinh-du-lieu-pg.md)). Gồm đơn, hoàn, thanh toán, quỹ két, chuyển tiền, ca, nhật ký (D2, D16).
- **Nhóm A**: danh mục, giá, tồn, sổ kho, lô / HSD, chính sách bán hàng (D10). Các phiếu làm đổi tồn (đề nghị, chuyển kho, xuất điều chỉnh, kiểm kê) đi theo bên giữ tồn (D16). Nhóm A là kho hay kế toán chưa chốt (D13). Gợi ý thiết kế bảng cho bên này nằm ở [14](14-phu-luc-cho-nguon-nhom-a.md).
- **Hệ kế toán sẵn có**: `accounting_events`, `cash_transfer_confirmations`, giá vốn.

Cột **GĐ** là giai đoạn dự kiến làm ([09](09-migration-va-lo-trinh.md)).

**Thời gian chuyển tiếp (D17):** `local_ledger*` luôn có bản sao đủ dữ liệu. Vì vậy:
- Các màn báo cáo WP cũ (nhóm 1.4) vẫn xem được đúng số liệu. Đây là lý do có thể làm báo cáo React sau màn bán hàng.
- Nếu nhóm A là `tgs_shop_management` (nhánh W), các màn phiếu kho ở nhóm 1.2 có thể giữ bản WP cũ lâu hơn, không gấp làm lại.
- Màn nào ghi phiếu bán / thu / hoàn thẳng vào `local_ledger` sẽ bị hàng rào ghi chặn. Màn đó phải chuyển sang gọi API trước, hoặc phải tắt.

### 1.1 Nhóm Tổng quan

| Màn | URL | Nội dung chính | AJAX hiện tại | Nguồn mới | Độ khó | GĐ |
|---|---|---|---|---|---|---|
| **Tổng quan / Thống kê bán hàng** | /pos-dashboard | **Kết quả bán hàng:** Tổng tiền bán, Trừ trả lại, Doanh thu, chip đối chiếu.<br>**Tiền thanh toán:** TM, QR / Thẻ / CK, Voucher theo mệnh giá, Đối trừ, Hoàn tiền, Thực nhận.<br>**Bảng SP:** #, Sản phẩm, SKU, Tồn đầu, Số lượng, Doanh thu, Tồn cuối, cộng tab Tất cả / Hàng bán / Hàng tặng và lọc theo nhóm chiến lược.<br>**Modal "Giờ đông khách":** 24 cột.<br>Hỏi version mỗi 10 giây | `get_dashboard_stats` (transient 60 giây), `get_dashboard_version` | Module `pos` (`pos_orders`, `pos_payments`) + tồn đầu / cuối từ nhóm A | L | 4 |
| Đào tạo | /pos-training | Sidebar khoá học, tabs → bài học, YouTube | render server từ `global_training_content` | Giữ ở WP (nội dung tĩnh) | S | 6 |
| **Đơn hàng** | /pos-orders | **Bảng:** STT, Mã đơn, Khách, SĐT, Thanh toán, Tổng tiền, Đã thu, Nợ, Số món, Ngày tạo, Nguồn bán, Ghi chú, cột dính "Bán tiếp"; lọc theo cột phía server.<br>"Công cụ đối soát lệch tiền nhanh": so với Excel HTsoft.<br>Modal chi tiết, ghi chú, hoàn, lịch sử thanh toán.<br>Deep-link `?open_code=`.<br>**Validate:** bắt buộc từ / đến ngày; kiểm hạn hoàn | `list_orders`, `get_order_detail`, `update_order_note` + modal hoàn / thanh toán | `pos_orders` + lines + payments | L | 4 |
| **Khách hàng** | /pos-customers | **Bảng:** STT, Khách, SĐT, Tổng chi, Số đơn, Ngày mua lần đầu, Email, Địa chỉ.<br>**Modal "Lịch sử đơn hàng":** Số đơn, Tổng chi, Điểm.<br>Modal hoàn **riêng** (TM / QR / Thẻ, nhập SL ≤ còn lại); cần gộp với modal hoàn chung | `search_customer` (include_stats), `get_customer_orders`, hoàn | Hồ sơ khách: bên giữ khách ([10](10-cau-hoi-mo.md) Q17). Thống kê mua: module `pos` | M-L | 4 |
| **Hoàn hàng** | /pos-return-history | **Bảng:** STT, Mã hoàn, Đơn gốc, Khách, SĐT, Tổng tiền, Số món, Ngày, Lý do.<br>Modal chi tiết phiếu hoàn | `list_return_orders`, `get_return_detail` | `pos_returns` | S-M | 4 |

### 1.2 Nhóm Đề nghị · Chuyển kho · Xuất điều chỉnh

| Màn | URL | Nội dung chính | AJAX | Nguồn mới | Độ khó | GĐ |
|---|---|---|---|---|---|---|
| **Phiếu nội bộ / chuyển kho** | /pos-internal-transfers (+ `#nhat-ky`) | **Thẻ lọc nhanh:** Hàng về shop / Hàng xuất đi / Chờ duyệt.<br>**Bảng:** STT, Hướng, Mã phiếu, Nơi đối ứng, Ngày, Mặt hàng, Tổng SL, Chứng từ, Trạng thái, Ghi chú.<br>**Màn chi tiết:** hàng, ghi chú dòng. Nút Duyệt xuất / Duyệt nhận / Huỷ / Khôi phục / Bỏ duyệt (**mật khẩu viết cứng**).<br>Modal nhật ký thay đổi (JSONL 10 ngày) | `internal_transfer_list/detail/approve/reject/restore/unapprove/save_notes`, `transfer_log` | Nhóm A, bên giữ tồn (D16) | L | 5 |
| Đề nghị chuyển kho (DS) | /pos-transfer-request | **Lọc:** ngày, trạng thái (Chờ duyệt / Đã duyệt / Từ chối / Đã huỷ / Nháp).<br>**Bảng:** Mã, Trạng thái, Shop gửi, Shop nhận, SL dòng, Tổng SL, Ngày, Sửa.<br>Modal chi tiết: SKU, Tên, ĐVT CB, SL, Tồn lúc tạo, Ghi chú, Lô, HSD.<br>"Xoá toàn bộ" (mật khẩu) | `poa_list_requests`, `poa_get_request_detail`, `poa_delete_all_requests` | Nhóm A, bên giữ tồn (D16) | M | 5 |
| Tạo / sửa đề nghị | /pos-transfer-request-create | **Form:** CN gửi (chỉ đọc), Gửi tới CN*, Khách hàng*, Lý do XCKho, Ghi chú.<br>**Tìm SP:** "Cho phép trùng mã".<br>**Lưới:** SKU, Tên, ĐVT CB, Tồn, SL (max = tồn), ĐG, Thành tiền, Ghi chú, Lô, HSD.<br>**Nhập Excel:** mẫu, chọn sheet, preview, validate.<br>**Validate:** SL ≤ tồn, CN phải chọn từ gợi ý, có ít nhất 1 dòng | `poa_get_destinations`, `poa_search_customer`, `poa_search_products`, `poa_create_request`, `poa_update_request` | như trên | L | 5 |
| **Xuất điều chỉnh** (DS + tạo) | /pos-adjustment-export(-create) | **Bảng:** Mã, Lý do xuất, Trạng thái, SL dòng, Tổng SL, Ngày.<br>**Modal tạo:** Lý do (XSD1 / XMKT1…), Ghi chú, tìm SP, lưới SL + ĐVT (nhiều ĐVT kèm ratio).<br>Server kiểm Material Policy (chỉ mã vật tư) và tồn, rồi **trừ tồn ngay** | `adj_export_get_context/search_products/create_request/list_requests/get_request_detail` | Nhóm A, bên giữ tồn (D16); bên này trừ tồn và báo kế toán (`stock_adjustment`) | M-L | 5 |

### 1.3 Nhóm Quỹ - Ngân hàng

| Màn | URL | Nội dung chính | AJAX | Nguồn mới | Độ khó | GĐ |
|---|---|---|---|---|---|---|
| Quản lý quỹ két | /pos-cash-fund | **Đang tắt mặc định.**<br>**Hero:** tiền trong két, badge (tốt / giữ nhiều / quá ngày chưa nộp / âm).<br>**4 thẻ:** cấp quỹ, bán TM, nộp NH, hoàn TM.<br>**Bảng sổ quỹ theo ngày:** Tồn đầu, Bán TM, Thu TM, Hoàn TM, Nộp NH, Chi TM, Tồn cuối.<br>Lịch sử, phiếu chuyển quỹ.<br>**Modal Ghi sổ:** tiền > 0 và chia hết 1.000.<br>**Modal Cài đặt:** ngày mở sổ, ngưỡng, số ngày | `cash_fund_state/add_entry/delete_entry/save_settings/export` | Module `pos` (`pos_cash_entries` + payments TM, D16) | L | 6 |
| Phiếu chuyển tiền (DS) | /pos-money-transfer | **Bảng:** Mã, CN gửi, CN nhận, NH gửi, NH nhận, Số tiền, Trạng thái (Chờ / Kế toán đã xác nhận), Ngày, Sửa (chỉ phiếu pending hôm nay) | render server | **Đã có** `accounting_events` (cash_transfer) + `cash_transfer_confirmations` | S | 5 |
| Tạo / sửa phiếu chuyển tiền | /pos-money-transfer-create | **Form:** CN gửi*, NH gửi, CN nhận*, NH nhận, Số tiền*, Ngày (khoá hôm nay), Ca, Lý do chi (CMH, CNBL, CPCT…), Lý do thu (PTKT, TBHTM, TBNH, TPCT…), Số phiếu, Diễn giải.<br>**Validate:** 2 CN khác nhau, tiền > 0 | `ct_save`, `ct_update` | như trên; danh mục lấy thẳng API kế toán | M | 5 |

### 1.4 Nhóm Báo cáo

| Màn | URL | Cột / nội dung | AJAX | Nguồn mới | Độ khó | GĐ |
|---|---|---|---|---|---|---|
| **Báo cáo tồn kho** | /pos-stock-report | **Cây nhóm hàng** (chọn nhiều).<br>**"Kiểm đặc biệt":** mã có phát sinh trong khoảng ngày.<br>**"Kiểm tổng cửa hàng":** xuất Excel rút gọn.<br>**Bảng:** STT, Mã, Tên, Alias, SL (ĐVT nhỏ nhất), SL theo ĐVT bán, ĐG CB, Thành tiền, SL đi đường, Tồn max, SL cần nhập, ĐVT CB | `stock_report`, `stock_moved_skus`, `stock_lookup_code`, `stock_check_mark(s)` | Nhóm A: số dư tồn + hàng đi đường | M | 4 |
| Sổ kho theo mặt hàng | /pos-stock-ledger | Mã, Tên, Tồn đầu, Nhập, Nhập lại, Nhập NB, Xuất NB, Xuất bán, Xuất trả, Xuất ĐC, SL ĐC (±), Khác, Tồn cuối, ĐVT CB. Bấm dòng → Thẻ kho | `stock_ledger_report` | Nhóm A: sổ kho | M | 4 |
| Thẻ kho chi tiết | /pos-stock-card?sku= | Autocomplete mã.<br>**Dải:** tồn đầu / cuối.<br>**Bảng:** STT, Ngày, Phiếu, Diễn giải, Nhập, Xuất, ĐG CB, Tồn luỹ kế.<br>Modal phiếu cha | `stock_card_search/report/doc` | Nhóm A: sổ kho. Modal phiếu cha mở đơn / hoàn thì gọi module `pos` | S-M | 4 |
| BC chuyển kho nội bộ | /pos-internal-transfer-report | **Lọc:** hướng, trạng thái.<br>**Bảng:** Ngày CT, Số phiếu, Hướng, Nơi đối ứng, Mã, Tên, ĐVT, SL, Đơn giá, Thành tiền, Chứng từ, Lô / HSD, Ghi chú, Trạng thái | `internal_transfer_report` | Nhóm A, bên giữ tồn | S | 5 |
| **Báo cáo bán hàng** | /pos-sales-report | **Loại:** Bán / Trả / Tất cả; chọn chi nhánh.<br>**30 cột:** Mã, Tên, Nhóm, Ngày, Phiếu, Lý do, Trả lại, SL / ĐVT CB, ĐG CB / MR, CK, Thành tiền, Doanh thu, Thuế, Trước thuế, **Giá vốn**, NV, Mã NV, KH, ĐT, ĐVT MR, SL MR, Thanh toán, Lô, HSD, Kênh, Ghi chú.<br>**Modal "Trợ giúp đối soát"** BTsoft ↔ HTsoft từ Excel | `sales_report` | Module `pos` (`pos_order_lines`) + tên / nhóm từ nhóm A + giá vốn từ kế toán (`inventory_costs`). Giá vốn có đủ ở PG hay không còn tuỳ D13 | L | 4 |
| Tổng hợp bán hàng | /pos-sales-summary | Phiếu, Ngày, Lý do, Trả lại, Thêm quà thủ công, KH, ĐT, NV, Mã NV, Thanh toán, Tổng tiền, Doanh thu, Đã trả, Còn nợ, Kênh, Ghi chú | `sales_summary_report` | `pos_orders` | M-L | 4 |
| Báo cáo thu tiền bán hàng | /pos-sales-collection-report | **17 cột:** Số phiếu thu, Ngày thu, Số phiếu bán, Mã HTsoft, Ngày PB, Tổng tiền, Đã TT, Mã KH, Tên KH, CN, Ngân hàng, HTTT, Mã CN PB, Lý do thu, Ghi chú, Loại phiếu, User tạo | `sales_collection_report` | `pos_payments` | S | 4 |
| Bán hàng theo danh mục | /pos-category-sales-report | Cây danh mục, kiểu hiển thị (tất cả / SL / doanh thu).<br>**Bảng:** STT, Mã, Tên, SL, Doanh thu | `category_sales_categories`, `category_sales_report` | Module `pos` (`pos_order_lines`) × cây danh mục nhóm A | S-M | 4 |
| Doanh số theo ngày | /pos-daily-sales-report | Tháng, Năm, cây danh mục.<br>**Bảng:** STT, Ngày, SL, Doanh thu, Tỉ trọng | `category_daily_sales_report` | như trên | S | 4 |
| GD thanh toán VietinBank | /pos-vietinbank-transactions | **Lọc:** ngày, số dòng / trang.<br>**Bảng:** Thời gian, Số tiền, Mã GD, KH, Số TK / thẻ, Mã định danh TK, CN, Điểm bán, Phương thức, Nội dung, Trạng thái, Chi tiết | `vtb_list_transactions` (API VietinBank qua plugin TTCK) | Module `payments` của API | S | 3 |
| Chính sách bán hàng | /pos-selling-policies | Tìm kiếm.<br>**Bảng:** Mã CTKM, Tên, Ghi chú, Áp dụng đồng thời / theo ngày / theo giờ / chỉ vào / HĐ từ / một số CN / Huỷ.<br>Panel chi tiết trượt từ phải | `get_selling_policies` | Nhóm A: định nghĩa khuyến mãi (cùng nguồn mà engine D14 dùng). POS không giữ bản đồng bộ (D10) | M | 6 |
| Sổ chăm sóc khách hàng | /pos-cskh-log | Phiếu, Ngày, Mã hàng, Tên, SL, ĐVT, Tên KH, ĐT, Địa chỉ, Ngày sinh, Ghi chú | `cskh_report` | Module `pos` (`pos_order_lines`) + khách (Q17) | M | 4 |
| Tra cứu lịch sử toàn quốc | /pos-customer-lookup | Ô SĐT / tên.<br>**Hồ sơ:** số shop, số đơn, tổng chi, lần mua cuối, nút "Bán tiếp".<br>**Bảng đơn:** Shop, Số phiếu, Ngày, Số món, Thành tiền.<br>Modal chi tiết | `global_customer_lookup/shop_orders/order_detail` | Module `pos`: `pos_orders` toàn tenant, không cần bảng "directory" riêng nữa. Đơn trước ngày chuyển chỉ có nếu đã nhập lịch sử từ `local_ledger` ([09](09-migration-va-lo-trinh.md)) | M | 4 |
| **Kiểm tra gửi thuế** | /pos-viettel-tax | **Dải tóm tắt:** thành công / chưa gửi / thất bại.<br>**Bảng:** Loại chứng từ, Mã, Thời gian, Trạng thái, Ghi chú, Nhóm tuổi sữa, Lỗi.<br>**Overlay review gửi lại:** giống màn bán.<br>**Modal:** PDF, chi tiết HĐĐT / CQT, bill, chi tiết chứng từ (Gửi lại, Tra số Viettel, Gửi email, Nhập HĐ thay thế (mật khẩu), Cập nhật ngày HĐ (mật khẩu)) | khoảng 15 action `tgs_viettel_*` + `promo_split` + `tax_lookup` | Module `einvoice` (xem [10](10-cau-hoi-mo.md) Q3) | **L+** | 3 |

### 1.5 Nhóm Thiết lập

| Màn | URL | Nội dung | AJAX | Nguồn mới | Độ khó | GĐ |
|---|---|---|---|---|---|---|
| Nhật ký hoạt động | /pos-activity-log | **Render server từ JSONL.**<br>**Thẻ:** mức tương tác, đơn, lượt thao tác, mục tiêu hôm nay, "Mở phần mềm suốt ca" (07-21h), biểu đồ khung giờ, bảng từng ngày, bảng các shop khác (leaderboard), nhật ký chi tiết | — (beacon `log_activity_batch`) | `pos_activity_events` (PG, có partition theo tháng) | M | 6 |
| Đăng ký max hàng có sẵn | /pos-stock-max-existing | **Tab:** Danh sách / Tạo / Rà soát.<br>**Bảng:** Max hiện tại, Đang đo, Tốc bán / ngày, Max mới, cảnh báo.<br>Modal "Chi tiết tốc độ bán" | `smr_existing_*`, `smr_sell_speed(_detail)` | Giữ ở WP giai đoạn đầu (nghiệp vụ mua hàng, không phải bán). Tốc bán tính được từ bản sao `local_ledger` (D17) hoặc đọc API module `pos` | L | 7 |
| Đăng ký max hàng mới | /pos-stock-max-new | **Tab:** Danh sách / Tạo (SP global hoặc nhập tay, ảnh, giá đề xuất, barcode NCC, chọn shop) / Rà soát.<br>Nhập Excel (link tải mẫu đang hỏng) | `smr_*` | như trên | L | 7 |
| Sắp xếp kệ kiểm kho | /pos-shelf-layout | Kéo-thả SP giữa các kệ, tách kệ, nhập Excel, "Tham khảo shop khác" | `shelf_layout_get/save/sources/from` | `pos_shelf_layouts` (JSON theo chi nhánh) | M | 6 |
| Cấu hình QR và bill | modal `#tgs-qr-config` | Ảnh QR, ảnh phiếu, người điền, thông tin in, ngân hàng | `qr_front_save` | `pos_branch_settings` + file lưu S3 / uploads | M | 6 |
| Giao diện bán hàng | /pos-shop-theme | Lưới theme (Nền trắng, Trung Thu, Quốc Khánh, Mèo Thần Tài, Xanh lá, Cổ điển HTsoft…), modal xác nhận | `save_shop_theme` | `pos_branch_settings.theme` | S | 6 |
| Cài đặt | /pos-settings | **Cỡ chữ & phông** (theo máy, localStorage): 90-140%, Roboto / Be Vietnam Pro / Arial / Tahoma, đậm.<br>**Thông tin cửa hàng:** tên, SĐT, giờ mở cửa | `save_receipt_settings` | `pos_branch_settings` | S | 6 |

### 1.6 Màn không nằm trong menu

| Màn | Ghi chú | GĐ |
|---|---|---|
| Theo dõi SP / HSD `/pos-expiring` | Bị lọc khỏi compact menu. **Bảng:** SKU, SP, Giá, SL, Tồn max, HSD (đỏ nếu ≤7 ngày, vàng nếu ≤15 ngày); modal lô. Nguồn mới: lô / HSD của nhóm A | 6 |
| Cổng chặn bán (recon gate) | Thay mọi trang POS từ 06:30 đến 20:00 nếu tồn lệch HTsoft. **Bảng:** Mã, Tên, Phần mềm cũ, Hệ thống, Lệch, Giải trình; "Tạo phiếu cân hàng cho tất cả". **Xem lại có còn cần không** khi HTsoft đã bỏ ([10](10-cau-hoi-mo.md) Q8) | — |

### 1.7 Màn admin (wp-admin)

| Màn | Ghi chú | Hướng |
|---|---|---|
| Nhật ký hoạt động (admin), Đào tạo (admin) | Bản admin của 2 màn trên | Giữ ở WP / bỏ bản trùng |
| Cấu hình QR shop / **QR các shop** (network) | Duyệt ảnh QR của 92 shop, xuất Excel, quét lại | Chuyển sang `apps/web` của kế toán (màn quản trị) |
| Phân quyền POS (site / network) | Bật / tắt phân quyền, cấp user cho site. File `network-pos-permissions.php` **không tồn tại** | Thay bằng `user_branches` trong API ([04](04-kien-truc-dich.md) §4) |
| Giao diện các shop | Báo cáo theme đang dùng của từng shop | Màn quản trị trong `apps/web` |
| Code chết | `templates/pos-report/expiring-products.php`, `templates/pos-user/pos-user.php` | Bỏ |

## 2. Tổng hợp khối lượng

| Độ khó | Số màn | Danh sách |
|---|---|---|
| L+ | 1 | Kiểm tra gửi thuế |
| L | 10 | Tổng quan, Đơn hàng, Phiếu nội bộ, Tạo đề nghị, BC bán hàng, Quỹ két, Max có sẵn, Max mới, (Khách hàng M-L, Xuất ĐC M-L, Tổng hợp BH M-L) |
| M | 11 | DS đề nghị, BC tồn kho, Sổ kho, Sổ CSKH, Tra cứu toàn quốc, Chính sách BH, Nhật ký, Kệ, Tạo chuyển tiền, HSD, QR config |
| S | 12 | Đào tạo, Hoàn hàng, Thẻ kho, BC chuyển kho, Thu tiền, Theo danh mục, Doanh số ngày, VTB, DS chuyển tiền, Theme, Cài đặt, Recon gate |

**Các khuôn React tái sử dụng được:**
1. `ReportPage`: lọc ngày + smart-grid + xuất Excel. Phủ được khoảng 14 màn báo cáo, chỉ cần khai báo cột và endpoint.
2. `DocumentListPage` + `DocumentDetail`: dùng cho đề nghị, xuất ĐC, chuyển kho, chuyển tiền, hoàn.
3. `DocumentEditor`: form đầu phiếu + lưới dòng + tìm SP + nhập Excel. Dùng cho đề nghị, xuất ĐC, tồn max.
4. Modal dùng chung: chi tiết đơn, hoàn, lịch sử thanh toán / thu thêm.

Khi có sẵn bốn khuôn này, phần lớn các màn S / M chỉ còn là việc khai báo cấu hình.
