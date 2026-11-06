# 10. Câu hỏi còn mở

Các quyết định D1-D20 ở [00-README](00-README.md) đã chốt (D13 chốt 30/10). D13 giữ ở đầu file để tham khảo. Mọi câu dưới đây cần trả lời **trong giai đoạn 0**.

**Cách trả lời:** đánh `[x]` vào phương án chọn, hoặc ghi phương án khác vào dòng "Khác". Phương án ghi **(đề xuất)** là phương án mà các file kế hoạch đang giả định.

---

### D13. Ai cung cấp API nhóm A (danh mục, giá, tồn, lô, khuyến mãi, phiếu kho)? *(câu chính; gộp Q15, Q16 cũ)* — **ĐÃ CHỐT 30/10: nhánh K**, WP giữ bản sao dự phòng ([16](16-che-do-du-phong.md))

So sánh chi tiết hai nhánh: [00](00-README.md) "Hệ quả của D13".

- [x] **K (đã chọn 30/10).** tgs-ketoan (PG). Chốt đơn, trừ tồn và sinh chứng từ chạy trong một transaction. Danh mục / giá / KM chuyển hẳn vào PG, hoặc vẫn quản lý ở WP rồi đồng bộ sang ([14](14-phu-luc-cho-nguon-nhom-a.md) §3).
- [ ] W. `tgs_shop_management` (MySQL multisite). Không phải chuyển tồn. Chốt đơn hai bước: giữ chỗ tồn → ghi đơn PG → bản sao ghi phiếu xuất và nhả giữ chỗ ([08](08-tich-hop-wordpress-va-cache.md) §3.6). Bên WP phải làm thêm REST API.
- Khác: …

Kèm theo:
- **Ai làm và mốc dự kiến** của API nhóm A (Q15 cũ): …
- **Tồn tính theo kho nào?** Mỗi chi nhánh một kho, hay có kho khuyến mãi riêng (`warehouses.is_promo`)?
- **Hiện trạng kế toán (khảo sát 29/10, [15](15-doi-chieu-du-lieu-ke-toan.md)):** đã có danh mục, thuế, nhóm hàng và luồng đồng bộ `catalog/feed/*`, nhưng **chưa có giá, barcode, lô / HSD**. Tồn ở kế toán chỉ thay đổi khi chứng từ **đã định khoản**, nên chưa dùng được để trừ tồn lúc bán. Chọn K thì bên kế toán phải có tồn tức thời tách khỏi định khoản.
- Cách trừ tồn (Q16 cũ) đã được D13 quyết định: [K] trừ đồng bộ trong transaction, thiếu tồn thì `409 OUT_OF_STOCK`; [W] giữ chỗ trước, thiếu tồn cũng trả `409`. Hai nhánh giống nhau ở chỗ: không trừ tồn khi đưa hàng vào giỏ, chỉ giữ chỗ cho đơn QR đang chờ trả tiền.

### Q18. Ai viết module `pos` trong tgs-ketoan? — **ĐÃ CHỐT 30/10:** người khác (chưa phân) viết module `pos` theo hợp đồng `tgs_pos_react/openapi/pos.yaml`; nếu sau này phân cho người phụ trách POS thì người đó làm. Đội POS giữ hợp đồng API + fake API + contract test để bàn giao.

Hợp đồng API do đội POS viết, nhưng module nằm trong repo kế toán và dùng chung DB / transaction với `documents`.

- [ ] **A (đề xuất).** Đội POS viết, bên kế toán review mọi PR vào `modules/pos` và phần gọi `documents`.
- [ ] B. Bên kế toán viết theo hợp đồng [06](06-hop-dong-api.md); đội POS chỉ làm `tgs_pos_react`.
- [ ] C. Chia: bên kế toán làm phần chứng từ (`accounting/`), đội POS làm phần còn lại.
- Khác: …

---

### Q1. Quản lý chương trình khuyến mãi ở đâu? *(D14 đã chốt engine TS)*

Engine đã chốt (D14): port sang TypeScript trong `@tgs/pos-core`, chạy cả client lẫn server, khớp 100% với PHP trước khi thí điểm. Phần còn hỏi là chuyện quản lý chương trình.

Hiện trạng:
- **Server:** `tgs_selling_policy/includes/class-selling-policy-engine.php`, 3.350 dòng PHP, khoảng 12 loại chương trình. Chương trình được tạo / sửa ở WP (`global_selling_policy`).
- **Client:** `pos-promotion.js` 224KB lo phần chọn quà, trần quà, HSD.

- [ ] **A (đề xuất).** Giữ nguyên mô hình chương trình và màn quản lý hiện tại. Nhóm A chỉ xuất định nghĩa chương trình qua API ([06](06-hop-dong-api.md) §2.3).
- [ ] B. Vừa port vừa đổi mô hình chương trình KM. Quản lý KM chuyển sang PG / `apps/web`. Rủi ro cao vì phải đổi hai thứ cùng lúc.
- Khác: …

Kèm theo: chương trình sinh nhật / đổi điểm cần dữ liệu khách (Q17) và điểm (Q5). Khi offline, client chỉ tính được nếu có sẵn các dữ liệu này cho khách đã chọn.

### Q2. Thanh toán QR VietinBank — **ĐÃ CHỐT 04/11: B, giữ nguyên logic hiện tại** (chi tiết cuối mục)

Hiện trạng:
- Plugin `thanh-toan-chuyen-khoan` (`TTCK_API`, `TTCK_VietinBank_API`) tạo QR động và lưu payload đơn chờ.
- POS poll `vtb_check_payment` 3 giây một lần.
- Màn "Quản lý giao dịch thanh toán" gọi API VietinBank.

- [ ] **A (đề xuất).** Port sang `pos/payments`: tạo QR, tra giao dịch, nhận webhook báo có (nếu VietinBank hỗ trợ). Phát SSE `payment.confirmed`.
- [ ] B. Giữ plugin WP làm "cổng thanh toán". API gọi WP để tạo QR và hỏi trạng thái.
- [ ] C. Đổi sang cổng thanh toán khác (VietQR / PayOS…).
- Cần cung cấp thêm: tài liệu API VietinBank đang dùng (có webhook / IPN không), thông tin môi trường test.

**Chốt 04/11 (người dùng):**
- Không có API VietinBank chính thức. QR là **VietQR động**, tài khoản nhận từng shop do admin nhập tay. Kiểm tiền bằng API của **trang merchant** VietinBank (mỗi shop một tài khoản; khoá lấy từ F12), so mã phiếu trong nội dung + số tiền — **giữ nguyên logic** `class-tgs-pos-vietinbank-check.php` + plugin `thanh-toan-chuyen-khoan`. WP vẫn là "cổng thanh toán" (B).
- **Báo PG đơn đã trả:** WP gọi thẳng API module `pos` (server ↔ server, ký HMAC như `ledger-mirror`), không để máy bán tự báo.
- **Tải lên trang merchant:** chưa thử đủ nhiều shop nên chưa biết có bị chặn → WP gom: mỗi shop tối đa một lần hỏi ngân hàng / 3 giây, dùng chung cho mọi máy đang chờ QR của shop đó.
- **Khách trả sau khi QR hết hạn:** ghi nhận tay.
- **Chia nhiều hình thức có phần QR:** cho phép (như POS cũ).
- **"Đã thanh toán" bằng tay:** thu ngân tự xem tài khoản merchant rồi bấm (không cần quyền quản lý).

**Chốt thêm 05/11 (người dùng duyệt thiết kế C2):** (a) giữ tồn 5 phút lúc chờ QR (khác POS cũ); (b) mã hết hạn vẫn bấm "Đã thanh toán" được trong ngày bán nếu còn đủ hàng; ngân hàng báo có sau hạn thì luôn nhận (thiếu hàng gắn cờ bán âm); (c) lưu người bấm, giờ, số giây đã chờ, ngân hàng đã thấy tiền chưa, ghi chú.
**Đã làm 05/11:** cổng WP `includes/class-tgs-pos-qr-gateway.php` (REST `tgs-pos/v1/qr…`, mỗi shop hỏi ngân hàng tối đa 1 lần / 3 giây dùng chung, WP báo module pos qua `POST /pos/payments/qr/notify` ký HMAC, lỗi mạng thì hàng đợi + cron); hợp đồng `OrderQr`, `/pos/orders/{id}/qr/renew`, `/pos/payments/qr/notify` trong `tgs_pos_react/openapi/pos.yaml`; hộp QR React. Cần đặt `TGS_POS_API_URL` (gốc API module pos, tuyệt đối) trên WP thật.

### Q3. Hoá đơn điện tử Viettel — **ĐÃ CHỐT 04/11: A sửa lại** (chi tiết cuối mục)

Hiện trạng:
- Plugin `tgs-viettel-invoice` lo phát hành, gửi lại, email, điều chỉnh hoàn, nhập HĐ thay thế, sửa ngày.
- Plugin đọc `local_ledger*` và nghe `tgs_sale_completed`. Hook này không còn được bắn cho shop đã chuyển ([08](08-tich-hop-wordpress-va-cache.md) §3.4).
- Có màn POS phức tạp nhất (L+).

- [ ] **A (đề xuất).** Trước mắt **giữ plugin**: thêm một endpoint REST để job `einvoice.issue` gọi **sau khi** bản sao của đơn đã ghi xong. Plugin vẫn đọc `local_ledger` như cũ. API `/pos/einvoices/*` chuyển tiếp sang plugin. Port sang `pos/einvoice` ở GĐ7.
- [ ] B. Port ngay sang module `pos/einvoice` + worker, trước khi thí điểm.
- [ ] C. Đổi nhà cung cấp HĐĐT trong đợt này.
- Kèm theo: ký hiệu hoá đơn đang viết cứng `1C26MPT` (T:9823). Ký hiệu có khác nhau theo shop / MST không?

**Chốt 04/11 (người dùng): A, sửa lại như sau** (không phụ thuộc job của module `pos`):
1. **Phát hành bằng tay** là cách đang dùng (thu ngân xem lại rồi gửi, có thể "Huỷ gửi thuế" để gửi sau) → màn C5 của React gọi thẳng REST của plugin trên WP. Không bật phát hành tự động cho shop React. (Nếu sau này bật: kích bằng hook `tgs_pos_ledger_mirrored`, không dùng `einvoice.issue`.)
2. Thông tin người mua (MST, tên công ty…) và cờ "quà sữa < 24 tháng" của dòng **nhập ở React, lưu trong đơn PG**, đi theo bản sao sang WP. Plugin chỉ đọc `local_ledger*` và ghi bảng hoá đơn của nó — không ghi phiếu bán (hàng rào D2 chặn, bản sao lần sau cũng ghi đè).
3. Hoá đơn điều chỉnh khi hoàn: kích khi nhận bản sao phiếu hoàn (thay hook `tgs_pos_return_committed`).
4. Trạng thái gửi thuế (màn kiểm tra, chặn chốt ca) đọc thẳng từ WP, không đồng bộ về PG.
- **Ký hiệu hoá đơn:** cài template ở admin plugin, gom nhiều shop thành một cụm dùng chung — giữ nguyên.

### Q4. Khối lượng chứng từ chờ duyệt ở ACC14

Theo D6, mỗi đơn sinh một `accounting_event` pending, tức khoảng 30k chứng từ / ngày cho 92 shop. Thêm vào đó là phiếu thu và phiếu hoàn.

- [ ] **A (đề xuất).** Vẫn sinh từng phiếu ở trạng thái pending. Thêm job định khoản tự động theo lịch (ví dụ 23h hằng ngày) cho các loại an toàn (bán lẻ, thu TM / QR). Kế toán chỉ phải xử lý chứng từ lỗi hoặc ngoại lệ.
- [ ] B. Từng phiếu, kế toán bấm duyệt tay theo lô như hiện nay.
- [ ] C. Gộp theo shop × ngày × thuế suất × HTTT cho khách lẻ, từng phiếu cho khách có tên / bán nợ / hoàn. Đây là đề xuất mở trong `KT\docs\nghiep-vu\02` §3.2.
- Khác: …

### Q5. Điểm loyalty: ai cộng điểm thật? — **ĐÃ CHỐT 02/11:** chưa dùng, nhưng phòng kế toán yêu cầu 4 mục (liên kết CRM, hạch toán / định khoản, quy đổi điểm ra quà, báo cáo tuỳ chỉnh). Điểm lưu ở phần mềm kế toán dạng sổ điểm; chính sách + danh mục quà khai ở `tgs_loyalty_points`. Chi tiết: docs 19

Hiện trạng:
- POS chỉ xem trước điểm (`tgs_loyalty_calculate_earn_points`) và đọc số dư `TGS_Loyalty_DB` / `wp_wallet`.
- Không tìm thấy listener cộng điểm khi bán.
- Modal "Đổi điểm lấy quà" có trong code nhưng không có nút nào mở.

- [ ] A. Đang không dùng loyalty. Bỏ khỏi phạm vi đợt này.
- [ ] B. Có dùng, cộng ở chỗ khác (ghi rõ: …). Nếu chỗ đó đọc `local_ledger` thì bản sao giữ nguyên hành vi. Nếu chỗ đó nghe hook thì API bắn job `loyalty.earn` sang.
- [ ] C. Chuyển ví / điểm sang PG (`pos_loyalty_ledger`), API tự cộng / trừ.

### Q6. Kho tổng và phiếu nhập mua

Site **kho.thegioisua** (blog 4) và các màn nhập mua / trả NCC / kiểm kê của `tgs_shop_management`, `tgs_purchase_management` hiện ghi `local_ledger` ở WP. Theo D16, phiếu kho đi theo bên giữ tồn, nên câu này **phụ thuộc D13**:
- [W] Không đổi gì: các màn này ở lại WP.
- [K] Cần chọn:

- [ ] **A (đề xuất cho K).** Kho tổng cũng là một chi nhánh trong PG. Giai đoạn 5 làm màn React cho kho: duyệt xuất chuyển kho, nhập mua, trả NCC, kiểm kê. Trước đó dùng cơ chế chuyển tiếp ([09](09-migration-va-lo-trinh.md) §3).
- [ ] B. Kho tổng giữ ở WP. Phiếu kho tổng đi qua bridge → API ghi tồn cho shop nhận. Chỉ shop là chuyển.
- [ ] C. Nhập mua / kho là một dự án riêng sau POS.

### Q7. Sổ thuế (`BOOK_MODE=tax`)

Sổ thuế là một bản cài riêng, có DB riêng, hiện kéo chứng từ từ WP qua `tgs-acc/v1/pending?consumer=tax`. Bridge bỏ qua dòng mirror (D17), nên đơn của shop đã chuyển sẽ **không** đến sổ thuế theo đường cũ.

- [ ] **A (đề xuất).** Sổ nội bộ thêm endpoint pending tương tự (`/api/v1/pos/feed?consumer=tax`) để sổ thuế kéo theo cursor. Giữ nguyên mô hình kéo.
- [ ] B. Worker của sổ nội bộ đẩy sang sổ thuế (`POST /documents/batch` với key của sổ thuế).
- [ ] C. Sổ thuế và sổ nội bộ dùng chung DB (khác tenant). Cần xem lại lý do tách hai bản cài.

### Q8. Các công cụ còn dính HTsoft

HTsoft đã ngừng nhận dữ liệu từ 20/10/2026. Còn các phần sau:
- Cổng chặn bán khi lệch tồn với HTsoft (recon gate, 06:30-20:00);
- "Công cụ đối soát lệch tiền nhanh" (Đơn hàng);
- "Trợ giúp đối soát BTsoft ↔ HTsoft" (BC bán hàng);
- modal "Import hoá đơn HTSoft" (không có nút mở);
- các cột "Mã HTsoft".

- [ ] **A (đề xuất).** Bỏ tất cả. Recon gate thay bằng chức năng kiểm kê / cân hàng của bên giữ tồn.
- [ ] B. Giữ recon gate (đổi nguồn so sánh thành kiểm kê thực tế), bỏ các công cụ khác.
- [ ] C. Giữ nguyên tất cả trong giai đoạn chuyển tiếp.

### Q9. Thư viện giao diện React — **đã chốt 27/10, thành D18** ([00](00-README.md))

- [x] **A.** Tailwind (nâng lên 4) + Radix / shadcn. Tailwind là thứ repo `tgs_pos_react` và POS cũ đang dùng; Radix cho modal / focus chuẩn; theme bằng CSS variables.
- [ ] B. CSS thuần + lucide, giống `apps/web` kế toán. Đồng bộ phong cách, nhưng phải tự làm modal / combobox.
- [ ] C. Thư viện component đầy đủ (Ant Design / Mantine). Nhanh có bảng / form, nhưng bundle nặng và khó giữ theme Tết / Mèo Thần Tài.

### Q10. Cách SPA trên domain shop gọi API

- [ ] **A (đề xuất).** CORS với regex `*.thegioisua.vn`, gọi thẳng domain API. Bearer token, không dùng cookie.
- [ ] B. Proxy `https://shopN.thegioisua.vn/pos-api/*` → API qua nginx máy WP. Cùng origin, không CORS, che domain API, nhưng thêm một chặng mạng.
- Cần biết: domain production của tgs-ketoan là gì? API có mở ra Internet không, hay chỉ nằm trong mạng nội bộ / Tailscale (xem `docs/KE_HOACH_GATEWAY_HTSOFT_TAILSCALE.md`)? Endpoint mirror đi chiều ngược lại (API → WP), nên cũng cần đường mạng từ API tới các domain shop.

### Q11. Tenant và pháp nhân

`tenants` = công ty. `branches` có `tax_code` / `company_name` riêng.

- [ ] **A (đề xuất).** Một tenant cho toàn hệ thống, 92 shop là 92 chi nhánh. Shop khác MST thì khai ở `branches.tax_code`, dùng `accounting_units` để nhóm.
- [ ] B. Mỗi pháp nhân một tenant. Khi đó tra cứu khách toàn quốc và chuyển kho giữa các tenant phải xử lý riêng.

### Q12. Hạ tầng production cho PG / API

API sẽ gánh việc bán hàng realtime của 92 shop. Đây không còn chỉ là phần mềm kế toán dùng nội bộ.

- [ ] **A (đề xuất).** Máy riêng cho tgs-ketoan, PG có streaming replica + sao lưu PITR (WAL-G / pgBackRest), giám sát (uptime, độ trễ, hàng đợi, độ trễ mirror), cảnh báo Zalo / Telegram.
- [ ] B. Chạy chung máy với WP hiện tại (.106 / .129), sao lưu `pg_dump` hằng đêm (`scripts/sao-luu.sh`).
- Cần biết: tgs-ketoan đã lên production chưa? (Bridge ghi "chưa lên production".) Dự kiến khi nào?

### Q13. Quy tắc gộp khách khi nhập dữ liệu (phụ thuộc Q17)

Khách đang nằm ở `local_ledger_person` của từng blog. Cùng một SĐT có thể có tên / địa chỉ khác nhau giữa các shop.

- [ ] **A (đề xuất).** Gộp theo SĐT chuẩn hoá. Tên / địa chỉ lấy theo lần mua gần nhất. Giữ toàn bộ biến thể trong `legacy_refs`. Bản sao vẫn ghi `local_ledger_person` riêng theo từng blog như cũ.
- [ ] B. Không gộp. Mỗi shop một hồ sơ khách (giống hiện tại); tra cứu toàn quốc gom theo SĐT lúc đọc.

### Q14. Luật nghiệp vụ đang viết cứng: chuyển thành cấu hình?

Các luật: hạn hoàn 3 ngày (tính cả Chủ nhật), tổng đơn tối thiểu 1.000đ, QR sống 5 phút, khung giờ bán, tự tải lại sau 120 phút, mệnh giá voucher 20K / 37K, "Cố chốt" ca bằng gõ "ok", ngưỡng nhắc quỹ.

- [ ] **A (đề xuất).** Đưa tất cả vào `pos_branch_settings` (mặc định ở cấp tenant, có thể ghi đè theo chi nhánh), sửa ở `apps/web`.
- [ ] B. Giữ hằng số trong code như hiện tại.

### Q15, Q16. *(đã gộp vào D13 ở đầu file)*

### Q17. Ai giữ hồ sơ khách hàng?

> **Đã chốt 02/11/2026: kế toán giữ khách** (phương án A). Khuyến mãi theo khách (sinh nhật, điểm) đọc dữ liệu khách từ kế toán qua API; fake API trả dữ liệu mẫu tới khi có API thật.

- [ ] **A (đề xuất).** Module `pos` / kế toán (PG): `partners` + `pos_customer_profiles` ([05](05-mo-hinh-du-lieu-pg.md) §3). POS tạo / sửa khách qua `POST/PATCH /pos/customers`. Bản sao ghi `local_ledger_person` cho từng blog.
- [ ] B. Nhóm A giữ khách (cùng chỗ với danh mục). Module `pos` đọc / ghi khách qua adapter `source-a`.
- [ ] C. Giữ khách ở WP (`local_ledger_person` + `TGS_Global_Customer_History`) như hiện tại. PG chỉ lưu `buyer_snapshot` trên đơn.
- Khác: …

### Q19. Đơn offline mà lúc đồng bộ thiếu tồn

Khi bật offline (GĐ8), khách đã trả tiền và cầm hàng về. Lúc đồng bộ, bên giữ tồn có thể thấy không đủ tồn.

- [ ] **A (đề xuất).** Vẫn ghi đơn, cho tồn âm, đánh dấu `oversold`, đưa vào màn giải trình của quản lý shop. [W] cần `tgs_shop_management` chấp nhận phiếu xuất làm tồn âm.
- [ ] B. Trả đơn về máy cho thu ngân xử lý (huỷ / sửa). Không hợp lý vì hàng đã đi.
- Khác: …

### Q20. Số phiếu được phép nhảy số không?

Thiết kế hiện tại ([04](04-kien-truc-dich.md) §5) chấp nhận nhảy số khi dải số cấp cho máy không dùng hết. Số hoá đơn GTGT do Viettel cấp riêng, không bị ảnh hưởng.

- [ ] **A (đề xuất).** Chấp nhận nhảy số; các dải bỏ dở được ghi lại để giải trình.
- [ ] B. Kế toán / thuế yêu cầu số phiếu bán liền mạch. Khi đó phải bỏ dải cấp trước (offline sẽ không cấp được số chính thức) hoặc làm bảng pool trả số.

### Q21. Khi nào tắt bản sao `local_ledger`?

- [ ] **A (đề xuất).** Không đặt hạn. Sau GĐ7, lập danh sách plugin còn đọc `local_ledger`; khi danh sách rỗng thì mới tắt mirror.
- [ ] B. Đặt hạn cố định (ví dụ 6 tháng sau khi chuyển hết), các plugin phải chuyển sang API trước hạn.

### Q22. Thuế suất chuẩn nằm ở đâu? *(phát hiện 29/10, [15](15-doi-chieu-du-lieu-ke-toan.md) §6)* — **ĐÃ CHỐT 30/10: A** (D19)

WP ghi 8% cho mọi mã có giá; kế toán khai 5% / 10% / 0% cho 1.021 mã. Giá bán là giá niêm yết đã gồm thuế, nên thuế suất quyết định tiền thuế trên hoá đơn (330.000đ: 5% → thuế 15.714đ; 8% → 24.444đ), không đổi số tiền khách trả.

- [x] **A (đã chọn 30/10).** Thuế suất theo danh mục kế toán (đã khai từng mã, có `KCT`); rà lại 1.021 mã lệch trước khi thí điểm. POS mới đã tính theo cách này.
- [ ] B. Theo WP hiện tại. Khi đó cần sửa lại danh mục kế toán cho khớp.
- Kèm theo: các mã lệch ĐVT (231, [15](15-doi-chieu-du-lieu-ke-toan.md) §6) và 6 mã có giá ở WP mà kế toán chưa có.

---


### Q23. Ba hành vi khuyến mãi của POS cũ: giữ hay sửa? *(phát hiện 02/11 khi port engine, B3)* — **ĐÃ CHỐT 02/11: sửa điểm 1 và 2, giữ điểm 3** (lấy chương trình mới nhất)

POS React đang **giữ y nguyên** POS cũ (D21: chuyển cả mạng, khách không được thấy khác). Ba điểm dưới đây có vẻ không cố ý:

1. **Combo nhóm (loại 13) và Tuỳ chỉnh (loại 12):** engine tính ra, nhưng màn chọn khuyến mãi không tạo dòng nào để tick → **không bao giờ được áp** (trừ khi nhập mã).
2. **Giá theo lô (loại 4):** có dòng chọn, nhưng engine trả `discount_amount = 0` và POS không đổi giá ở đâu khác → **chọn rồi vẫn không giảm tiền**.
3. **Một mã có hai chương trình đổi giá:** máy tự tick chương trình **mới nhất** (id lớn nhất), không phải chương trình **lợi nhất** cho khách.

- [x] B. Sửa điểm 1 (combo / tuỳ chỉnh có dòng chọn) và điểm 2 (giá theo lô giảm tiền: mỗi mã lô thuộc lô được áp bán với giá lô). Giữ điểm 3.

Sửa kèm (lỗi tiền lộ ra khi làm điểm 1): POS cũ giảm cho MỌI mã của một chương trình dù chỉ tick một dòng → mã đang dùng chương trình khác bị giảm hai lần. POS mới chỉ giảm cho mã có dòng được tick.

Vị trí trong code mới: `tgs_pos_react/packages/pos-core/src/promo/selection.ts` (điểm 1, 3), `engine.ts` (điểm 2).

## Thông tin cần cung cấp thêm (không phải lựa chọn)

1. Tài khoản test có tồn > 0 trên shop1 local, hoặc cho phép dùng "Điều chỉnh tồn kho (test)", để chụp nốt các modal của luồng thanh toán và hoá đơn.
2. Tài liệu API VietinBank và môi trường test (Q2).
3. Tài liệu API Viettel SInvoice đang dùng, kèm tài khoản sandbox (Q3).
4. Domain và hạ tầng production dự kiến của tgs-ketoan (Q10, Q12).
5. Danh sách người chịu trách nhiệm từng plugin ở bảng §5 file 08, để xác nhận "giữ nguyên" là đúng với từng plugin.
