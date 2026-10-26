# 10. Câu hỏi còn mở

Tám quyết định lớn (D1-D8) đã chốt ở [00-README](00-README.md). Các câu dưới đây cần trả lời **trong giai đoạn 0**.

**Cách trả lời:** đánh `[x]` vào phương án chọn, hoặc ghi phương án khác vào dòng "Khác". Phương án ghi **(đề xuất)** là phương án mà các file kế hoạch đang giả định.

---

### Q1. Engine khuyến mãi chạy ở đâu? *(cập nhật theo D10)*

> Từ D10, khuyến mãi do API kế toán tính (`/pos/pricing/quote`), nên câu này giờ là **câu hỏi cho bên kế toán**. Phương án A vẫn là đề xuất, chỉ khác "chủ" là bên kế toán. POS dùng 🧪 FAKE quote (4 loại phổ biến) trong lúc chờ.

Hiện trạng:
- **Server:** `tgs_selling_policy/includes/class-selling-policy-engine.php`, 3.350 dòng PHP, khoảng 12 loại chương trình.
- **Client:** `pos-promotion.js` 224KB lo phần chọn quà, trần quà, HSD.

API cần tính khuyến mãi để kiểm lại lúc chốt đơn. Nếu sau này cho bán offline thì client cũng phải tự tính được.

- [ ] **A (đề xuất).** Port sang TypeScript trong `packages/pos-core/promotion`, chạy cả client lẫn server. Trong lúc port, API gọi WP `POST /wp-json/tgs-pos/v1/promotions/evaluate` (HMAC). Chỉ bỏ proxy khi bộ test so sánh trên đơn thật khớp 100%.
- [ ] B. Giữ engine PHP vĩnh viễn, API luôn gọi WP để tính. Rẻ trước mắt, nhưng phụ thuộc WP khi bán và không offline được.
- [ ] C. Viết lại engine mới, đồng thời đổi luôn mô hình chương trình KM. Quản lý KM chuyển sang PG / `apps/web`.
- Khác: …

### Q2. Thanh toán QR VietinBank

Hiện trạng:
- Plugin `thanh-toan-chuyen-khoan` (`TTCK_API`, `TTCK_VietinBank_API`) tạo QR động và lưu payload đơn chờ.
- POS poll `vtb_check_payment` 3 giây một lần.
- Màn "Quản lý giao dịch thanh toán" gọi API VietinBank.

- [ ] **A (đề xuất).** Port sang `pos/payments`: tạo QR, tra giao dịch, nhận webhook báo có (nếu VietinBank hỗ trợ). Phát SSE `payment.confirmed`.
- [ ] B. Giữ plugin WP làm "cổng thanh toán". API gọi WP để tạo QR và hỏi trạng thái.
- [ ] C. Đổi sang cổng thanh toán khác (VietQR / PayOS…).
- Cần cung cấp thêm: tài liệu API VietinBank đang dùng (có webhook / IPN không), thông tin môi trường test.

### Q3. Hoá đơn điện tử Viettel

Hiện trạng:
- Plugin `tgs-viettel-invoice` lo phát hành, gửi lại, email, điều chỉnh hoàn, nhập HĐ thay thế, sửa ngày.
- Plugin đọc `local_ledger*`, nghe `tgs_sale_completed`.
- Có màn POS phức tạp nhất (L+).

- [ ] **A (đề xuất).** Port sang module `pos/einvoice` + worker. Bỏ plugin khi tất cả shop đã chuyển. Trong lúc chờ, plugin đọc đơn qua API.
- [ ] B. Giữ plugin WP, chỉ sửa phần đọc dữ liệu (từ `local_ledger` sang API) và nhận job qua webhook.
- [ ] C. Đổi nhà cung cấp HĐĐT trong đợt này.
- Kèm theo: ký hiệu hoá đơn đang viết cứng `1C26MPT` (T:9823). Ký hiệu có khác nhau theo shop / MST không?

### Q4. Khối lượng chứng từ chờ duyệt ở ACC14

Theo D6, mỗi đơn sinh một `accounting_event` pending, tức khoảng 30k chứng từ / ngày cho 92 shop. Thêm vào đó là phiếu thu và phiếu hoàn.

- [ ] **A (đề xuất).** Vẫn sinh từng phiếu ở trạng thái pending. Thêm job định khoản tự động theo lịch (ví dụ 23h hằng ngày) cho các loại an toàn (bán lẻ, thu TM / QR). Kế toán chỉ phải xử lý chứng từ lỗi hoặc ngoại lệ.
- [ ] B. Từng phiếu, kế toán bấm duyệt tay theo lô như hiện nay.
- [ ] C. Gộp theo shop × ngày × thuế suất × HTTT cho khách lẻ, từng phiếu cho khách có tên / bán nợ / hoàn. Đây là đề xuất mở trong `KT\docs\nghiep-vu\02` §3.2.
- Khác: …

### Q5. Điểm loyalty: ai cộng điểm thật?

Hiện trạng:
- POS chỉ xem trước điểm (`tgs_loyalty_calculate_earn_points`) và đọc số dư `TGS_Loyalty_DB` / `wp_wallet`.
- Không tìm thấy listener cộng điểm khi bán.
- Modal "Đổi điểm lấy quà" có trong code nhưng không có nút nào mở.

- [ ] A. Đang không dùng loyalty. Bỏ khỏi phạm vi đợt này.
- [ ] B. Có dùng, cộng ở chỗ khác (ghi rõ: …). API sẽ bắn job `loyalty.earn` sang chỗ đó.
- [ ] C. Chuyển ví / điểm sang PG (`pos_loyalty_ledger`), API tự cộng / trừ.

### Q6. Kho tổng và phiếu nhập mua

Có hai câu cần chốt:
- Site **kho.thegioisua** (blog 4) và các màn nhập mua / trả NCC / kiểm kê của `tgs_shop_management`, `tgs_purchase_management` hiện ghi `local_ledger` ở WP. Chúng có thuộc "nghiệp vụ POS" phải chuyển không?
- Chuyển kho kho tổng → shop cần một nguồn duy nhất.

- [ ] **A (đề xuất).** Kho tổng cũng là một chi nhánh trong PG. Giai đoạn 5 làm thêm màn React cho kho: duyệt xuất chuyển kho, nhập mua, trả NCC, kiểm kê. Trước đó dùng cơ chế chuyển tiếp ([09](09-migration-va-lo-trinh.md) §3).
- [ ] B. Kho tổng giữ ở WP. Mọi phiếu kho tổng đi qua bridge → API ghi `pos_stock_moves` cho shop nhận. Chỉ shop là chuyển.
- [ ] C. Nhập mua / kho là một dự án riêng sau POS.

### Q7. Sổ thuế (`BOOK_MODE=tax`)

Sổ thuế là một bản cài riêng, có DB riêng, hiện kéo chứng từ từ WP qua `tgs-acc/v1/pending?consumer=tax`. Khi đơn chỉ còn nằm ở PG (sổ nội bộ):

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

- [ ] **A (đề xuất).** Bỏ tất cả. Recon gate thay bằng chức năng kiểm kê / cân hàng trong PG.
- [ ] B. Giữ recon gate (đổi nguồn so sánh thành kiểm kê thực tế), bỏ các công cụ khác.
- [ ] C. Giữ nguyên tất cả trong giai đoạn chuyển tiếp.

### Q9. Thư viện giao diện React

- [ ] **A (đề xuất).** Tailwind + Radix / shadcn. Tailwind vốn là hướng đang dùng; Radix cho modal / focus chuẩn; theme bằng CSS variables.
- [ ] B. CSS thuần + lucide, giống `apps/web` kế toán. Đồng bộ phong cách, nhưng phải tự làm modal / combobox.
- [ ] C. Thư viện component đầy đủ (Ant Design / Mantine). Nhanh có bảng / form, nhưng bundle nặng và khó giữ theme Tết / Mèo Thần Tài.

### Q10. Cách SPA trên domain shop gọi API

- [ ] **A (đề xuất).** CORS với regex `*.thegioisua.vn`, gọi thẳng domain API. Bearer token, không dùng cookie.
- [ ] B. Proxy `https://shopN.thegioisua.vn/pos-api/*` → API qua nginx máy WP. Cùng origin, không CORS, che domain API, nhưng thêm một chặng mạng.
- Cần biết: domain production của tgs-ketoan là gì? API có mở ra Internet không, hay chỉ nằm trong mạng nội bộ / Tailscale (xem `docs/KE_HOACH_GATEWAY_HTSOFT_TAILSCALE.md`)?

### Q11. Tenant và pháp nhân

`tenants` = công ty. `branches` có `tax_code` / `company_name` riêng.

- [ ] **A (đề xuất).** Một tenant cho toàn hệ thống, 92 shop là 92 chi nhánh. Shop khác MST thì khai ở `branches.tax_code`, dùng `accounting_units` để nhóm.
- [ ] B. Mỗi pháp nhân một tenant. Khi đó tra cứu khách toàn quốc và chuyển kho giữa các tenant phải xử lý riêng.

### Q12. Hạ tầng production cho PG / API

API sẽ gánh việc bán hàng realtime của 92 shop. Đây không còn chỉ là phần mềm kế toán dùng nội bộ.

- [ ] **A (đề xuất).** Máy riêng cho tgs-ketoan, PG có streaming replica + sao lưu PITR (WAL-G / pgBackRest), giám sát (uptime, độ trễ, hàng đợi), cảnh báo Zalo / Telegram.
- [ ] B. Chạy chung máy với WP hiện tại (.106 / .129), sao lưu `pg_dump` hằng đêm (`scripts/sao-luu.sh`).
- Cần biết: tgs-ketoan đã lên production chưa? (Bridge ghi "chưa lên production".) Dự kiến khi nào?

### Q13. Quy tắc gộp khách khi migrate

Khách đang nằm ở `local_ledger_person` của từng blog. Cùng một SĐT có thể có tên / địa chỉ khác nhau giữa các shop.

- [ ] **A (đề xuất).** Gộp theo SĐT chuẩn hoá. Tên / địa chỉ lấy theo lần mua gần nhất. Giữ toàn bộ biến thể trong `legacy_refs`.
- [ ] B. Không gộp. Mỗi shop một hồ sơ khách (giống hiện tại); tra cứu toàn quốc gom theo SĐT lúc đọc.

### Q14. Luật nghiệp vụ đang viết cứng: chuyển thành cấu hình?

Các luật: hạn hoàn 3 ngày (tính cả Chủ nhật), tổng đơn tối thiểu 1.000đ, QR sống 5 phút, khung giờ bán, tự tải lại sau 120 phút, mệnh giá voucher 20K / 37K, "Cố chốt" ca bằng gõ "ok", ngưỡng nhắc quỹ.

- [ ] **A (đề xuất).** Đưa tất cả vào `pos_branch_settings` (mặc định ở cấp tenant, có thể ghi đè theo chi nhánh), sửa ở `apps/web`.
- [ ] B. Giữ hằng số trong code như hiện tại.

### Q15. Ai làm và khi nào có API nhóm A (danh mục, giá, tồn, khuyến mãi)?

Theo D10-D11, nhóm A thuộc bên kế toán. Ngày có API quyết định khi nào thí điểm thật được.

- [ ] A. Bên kế toán (đồng nghiệp khác) làm, theo hợp đồng ở [06](06-hop-dong-api.md). Đội POS review hợp đồng. Ghi mốc dự kiến: …
- [ ] B. Đội POS tự làm luôn trong tgs-ketoan, theo hướng dẫn của bên kế toán.
- [ ] C. Chưa xác định. Làm UI trên FAKE trước, quyết sau.

### Q16. Kế toán trừ tồn theo kiểu nào?

D11 nói bên kế toán tự trừ tồn. POS cần biết cách làm để xử lý giao diện.

- [ ] **A (đề xuất).** Đồng bộ, ngay trong `POST /pos/orders`: thiếu tồn thì trả `409 OUT_OF_STOCK`, đơn không được tạo. Giống cách POS hiện tại khoá và kiểm tồn khi chốt.
- [ ] B. Bất đồng bộ: đơn luôn được tạo, kế toán trừ sau. Thiếu tồn thì đánh dấu "bán âm" và giải trình. POS chỉ kiểm tồn mềm trước khi bán.
- [ ] C. Có giữ hàng (reservation) khi đưa vào giỏ, hết hạn sau N phút.
- Kèm theo: tồn tính theo kho nào? Mỗi chi nhánh một kho, hay có kho khuyến mãi riêng (`warehouses.is_promo`)?

### Q17. Dữ liệu khách hàng thuộc nhóm nào?

- [ ] **A (đề xuất).** Khách (`partners`) do kế toán quản lý, thuộc nhóm A. POS đọc, và được tạo / sửa khách qua `POST/PATCH /pos/customers`.
- [ ] B. POS quản lý khách riêng (`pos_customer_profiles`), chỉ đẩy sang `partners` khi cần chứng từ.

---

## Thông tin cần cung cấp thêm (không phải lựa chọn)

1. Tài khoản test có tồn > 0 trên shop1 local, hoặc cho phép dùng "Điều chỉnh tồn kho (test)", để chụp nốt các modal của luồng thanh toán và hoá đơn.
2. Tài liệu API VietinBank và môi trường test (Q2).
3. Tài liệu API Viettel SInvoice đang dùng, kèm tài khoản sandbox (Q3).
4. Domain và hạ tầng production dự kiến của tgs-ketoan (Q10, Q12).
5. Danh sách người chịu trách nhiệm từng plugin ở bảng §4 file 08, để chốt hướng xử lý cho từng plugin.
