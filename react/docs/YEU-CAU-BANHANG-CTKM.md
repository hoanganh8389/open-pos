# Đối chiếu yêu cầu ERP tab "Banhang-CTKM" với code hiện tại

Nguồn yêu cầu: `tgs_pos/TGS_Yeu cau_Danh gia_XD Hethong ERP_20261102.xlsx`, tab đầu **Banhang-CTKM**. Bỏ qua cột Đạt / Chưa đạt trong file (bên đánh giá chấm theo buổi demo); ở đây chấm theo **code đang có**.
Ngày kiểm: 03/11/2026. Plugin đã đọc: `tgs_pos`, `tgs_selling_policy`, `tgs_shop_management`, `tgs_loyalty_points`, cùng các plugin có phần liên quan: `tgs_accounting_bridge`, `tgs-viettel-invoice`, `tgs-bc-tk`, `tgs_rollup_analytics`, `tgs_purchase_management`, `tgs_permission`.
Bổ sung 03/11: chấm thêm **POS React** (`tgs_pos_react`, §1b), và đối chiếu với **danh mục gốc của phần mềm kế toán** (`tgs-ketoan/bizcity-open-ketoan/db/seeds`, lập từ danh mục công ty ngày 14/10/2026) — xem §1c. Câu hỏi gửi phòng kế toán: [CAU-HOI-KE-TOAN-BANHANG-CTKM.md](CAU-HOI-KE-TOAN-BANHANG-CTKM.md).

Cách chấm:
- **Đạt**: code chạy trọn từ khai báo → bán → lưu → xem lại.
- **Một phần**: có phần lõi nhưng thiếu ý trong yêu cầu, hoặc có lỗi làm tính năng không chạy đúng.
- **Chưa đạt**: không có code; hoặc chỉ có trong tài liệu kế hoạch.

Phạm vi: bán hàng, CTKM, tích điểm, voucher, khách hàng và báo cáo liên quan. **Ngoài phạm vi** (bên Quản trị & phân quyền làm): DM-001 cây tổ chức 4 cấp, và dòng "Phân quyền xem dữ liệu theo giai đoạn" — ghi ở §8 để biết, không tính vào tổng.

---

## 1. Tổng hợp

| Nhóm | Số yêu cầu | Đạt | Một phần | Chưa đạt |
|---|---|---|---|---|
| DM — Danh mục (KH, bảng giá, CTKM, tích điểm, voucher, kênh) | 17 | 1 | 9 | 7 |
| POS — Đơn hàng, hoá đơn bán lẻ, hàng trả lại | 19 | 8 | 4 | 7 |
| SO — Bán buôn | 1 | 0 | 1 | 0 |
| Report — Báo cáo kinh doanh | 8 | 0 | 6 | 2 |
| **Cộng** | **45** | **9 (20%)** | **20 (44%)** | **16 (36%)** |

Tính "một phần" = nửa yêu cầu thì mức đáp ứng khoảng **42%**.

Ba điểm lớn nhất còn thiếu, xuyên suốt nhiều dòng:
1. **Hạch toán khuyến mãi / điểm / voucher**: bridge kế toán chỉ đẩy `discount` và cờ quà theo dòng, không có mã CTKM, không có tài khoản chi phí KM, không có bút toán điểm. Kéo theo DM-010a, DM-011b, DM-012b.
2. **Kênh bán hàng**: chỉ là nhãn "Nguồn bán" chọn tay (14 giá trị viết cứng). Không có danh mục kênh, không tích hợp sàn, CTKM không phân kênh, không có báo cáo theo kênh. Kéo theo DM-009b, DM-010d, DM-013, POS-001a, POS-002b, Report c.
3. **Báo cáo**: có báo cáo CTKM khá đủ, nhưng thiếu toàn bộ báo cáo điểm / voucher / nợ quà / quyết toán quà theo khách, và không báo cáo nào tuỳ chỉnh được (chọn cột, lưu mẫu).

## 1b. Trên POS React (03/11/2026)

React mới làm **màn bán hàng** trên fake API (chưa có server thật, module `pos` do người khác viết — Q18). Báo cáo, màn hoàn, chốt ca, HĐĐT chưa làm. Chấm cùng thang Đạt / Một phần / Chưa đạt; "Đạt" ở đây = chạy trọn trên fake + e2e.

| Yêu cầu | React | Đang có / còn thiếu |
|---|---|---|
| DM-007 Khách hàng | Một phần | Chọn khách theo SĐT / tên, khách mới tạo khi chốt đơn, hồ sơ ở kế toán (Q17), có ngày sinh + hạng. Không có nhóm / loại / cha |
| DM-009a Bảng giá | Một phần | Giá theo ĐVT + cổng kiểm giỏ (B2, khớp PHP). Lấy giá từ `feed/prices` của kế toán: bảng giá công ty + bảng gán chi nhánh, **chưa có dòng giá** (docs 18 §2). Không có vùng / kênh |
| DM-009b, POS-002c Tích hợp sàn | Chưa đạt | |
| DM-010a Hạch toán CTKM | Một phần | **04/11:** mỗi dòng bán có `promotions[]` = tiền giảm tách theo từng CTKM (tổng = `promoDiscount`), đơn lưu `promotions[]` (mã, loại, nhập mã hay tự áp, tiền giảm, số quà); quà mang `promotionId`. Còn: định khoản theo câu A1–A3 file câu hỏi |
| DM-010b CTKM theo kho / lô | Một phần | Engine đã port điều kiện lô + HSD, nhưng chưa có dữ liệu lô (#5). Không có điều kiện theo kho |
| DM-010c Đa dạng CTKM | **Đạt** | 9 loại, khớp engine PHP; kho quà chung, sửa tay số quà (đối chiếu 400 giỏ với JS cũ) |
| DM-010d CTKM online / offline | Chưa đạt | Engine có `order_types` nhưng POS không gửi loại đơn (như POS cũ) |
| DM-010e, DM-011d, DM-012c, DM-013b, Report a–h | Một phần | **04/11:** màn Tổng quan (doanh thu, khuyến mãi, hoàn, thực thu; theo HTTT, nguồn bán, CTKM — tiền giảm + số quà, mặt hàng, giờ) và màn Đơn hàng lọc theo ngày / mã / SĐT / trạng thái / nguồn bán. Chưa có 5 mẫu báo cáo kế toán (câu H1) |
| DM-011a Điểm theo SĐT | **Đạt** (phía POS) | Điểm gắn khách của kế toán, không cần tài khoản WP; khung điểm trên màn bán |
| DM-011b, DM-012b Hạch toán điểm / voucher | Chưa đạt | Chờ Q5-KT (docs 19 §7) |
| DM-011c Đổi điểm ra quà | Một phần | Đổi điểm lấy quà / voucher ngay khi bán; dùng voucher như mã giảm giá, chặn dùng lại. Chưa có màn quản lý đổi quà (thuộc kế toán) |
| DM-012a Voucher | Một phần | Voucher đổi điểm có trạng thái + đơn đã dùng; voucher CTKM loại 10: **04/11** server kiểm lại giới hạn lượt lúc lưu đơn và ghi lượt (fake + WP: `claim_voucher_usage` giữ lượt trong khoá trước khi ghi phiếu); voucher giấy là hình thức thanh toán (C1). Chưa có bảng voucher chung, chưa sinh mã theo lô |
| DM-013a, POS-001a Kênh | Một phần | Danh sách nguồn bán do server cấp (`bootstrap.saleSources`, fake = 14 giá trị POS cũ); **04/11** màn bán có ô Nguồn bán, đơn lưu `saleSource`, lọc / tổng hợp theo nguồn. Chưa có danh mục kênh ở kế toán (câu C1) |
| POS-001b, c, d Giao hàng, copy đơn, trạng thái | Chưa đạt | |
| POS-002a Đẩy kế toán ngay | Thiết kế xong | Chứng từ sinh trong cùng transaction chốt đơn (D1, docs 17); chờ module `pos` + 6 câu docs 17 §6 |
| POS-002b Chọn CTKM, nhiều CTKM | **Đạt** | Chọn / bỏ chọn, chồng CTKM, chặn trùng; Q23 đã sửa |
| POS-002d HĐĐT | Chưa đạt | Hợp đồng có `einvoiceReview`; màn C5 chưa làm (Q3) |
| POS-002e QR lấy hoá đơn | Chưa đạt | |
| POS-002f Nhiều hình thức thanh toán | **Đạt** | C1 |
| POS-002g 1 bill nhiều CTKM | **Đạt** | |
| POS-002h Chặn tồn âm | Một phần | Server chặn `OUT_OF_STOCK` khi tạo đơn; **04/11** chặn ngay lúc quét khi tồn trừ hàng ở mọi hoá đơn đang mở không đủ (POS cũ §10.10); màn bán báo đỏ khi sửa SL vượt tồn. Đơn offline được nhận dù âm, gắn cờ `oversold` (Q19). Sửa phiếu cũ: không có ở POS |
| POS-002i Bán khi mất mạng | Một phần | Thiết kế docs 16; hợp đồng có `offlineCreatedAt`, fake nhận đơn offline. Máy bán **chưa có hàng đợi đơn** |
| POS-002j Xuất theo lô | Chưa đạt | Chưa có dữ liệu lô (#5) |
| POS-003 Hàng trả lại | Một phần | **04/11:** hoàn từ đơn cũ (chọn số lượng từng dòng, tiền hoàn theo số khách đã trả, tiền mặt / chuyển khoản, nhập lại tồn, gửi lại không tạo trùng), lịch sử hoàn; đơn có CTKM hoàn một phần gắn cờ chờ kế toán (G1), chưa trừ điểm (Q5-KT câu 3). Chưa có đổi hàng, hoàn ở shop khác (G2) |
| SO-002 Bán buôn | Chưa đạt | |

## 1c. Danh mục gốc bên kế toán đã có — làm thay đổi hướng làm

Đọc từ bộ danh mục gốc (14/10/2026). Những thứ dưới đây **đã có** ở kế toán, nên POS / CTKM phải nối vào, không dựng danh mục mới:

| Danh mục gốc | Có gì | Dùng cho |
|---|---|---|
| Khoản mục (ACC24) | `CPKM` chi phí khuyến trương: `CPKM01` hàng chiến lược / `CPKM02` hàng khác, mỗi nhánh `.01` bằng hàng, `.02` bằng vật phẩm, `.99` khác. `CTCS` chương trình của hãng: chiết khấu, NPP hỗ trợ trên đơn bằng tiền / hàng, trưng bày, thưởng, tích luỹ, Ontop, khách hàng thân thiết… | DM-010a: chi phí CTKM ghi theo khoản mục, phân biệt TGS chịu (`CPKM`) và hãng tài trợ (`CTCS`) |
| Vụ việc (DM06), Dự án (DM07) | **Trống** | Ứng viên để gắn mã từng CTKM (câu A1) |
| Nhóm hạch toán mặt hàng (ACC17) | `NHT01` hàng hoá (6321 / 51111 / CK 52111), `NHT02` hàng KM, quà tặng (6323 / 51113 / CK 52113, 1.697 mã) | Dòng quà: tài khoản theo nhóm của mặt hàng quà |
| Lý do (ACC18) | `XBA` xuất bán tại cửa hàng, cờ `giftCostToPromotion` **đang tắt**; `XTA1.4` xuất tặng KH – 641 (64184, tính theo giá bán) | Câu A3 |
| Hình thức thanh toán (DM05) | `VOUCHER`: Nợ 3387, cuối tháng kết chuyển 64184 hoặc 3341; `PMH-THECAO` 64184; `CPVC-VTPOS` (13881, NC200009) | Câu A4 (voucher đổi điểm), C3 (COD) |
| Kho (DM12) | Chi nhánh `TGSOL` "TGS online" có `TGSSHOPEE` Kho Shopee; 4 chi nhánh có Kho Online (`05-OL`…); kho Khuyến mại của chi nhánh phần lớn ngừng dùng; cờ "kho khuyến mại" bật ở 368 kho cửa hàng (không dùng được làm căn cứ) | Kênh online (câu C1), quà xuất kho nào (câu B1) |
| Phân loại hàng (DM11) | Ngành (31) = nhóm cấp 1, nhãn (455) = cấp 2, cây nhóm 1.703 mã. Có mã rác / trùng ở ngành | Report a (câu H2) |
| Nhóm đối tượng (DM08) | Khách chỉ có `KH-LE`, `KH-BUON`; cột loại đối tượng trống ở mọi bản ghi; đối tượng không có cột cha (chỉ nhóm có cha) | DM-007, Report b (câu D1, D2) |
| Bảng giá | Bảng giá công ty + bảng gán theo chi nhánh (2 cấp) | DM-009a (câu E1) |

---

## 1d. Chốt từ buổi họp kế toán 04/11/2026 — ảnh hưởng tới POS React

Nguồn: `Bien_ban_hop_04-11-2026_BTsoft.pdf` (biên bản viết lại từ ghi âm, có chỗ suy luận) và `Meeting - Hỏi đáp 04.11.docx`. Trạng thái từng câu A–H ở `CAU-HOI-KE-TOAN-GON.md`.

**Đúng với cái React đang làm (không phải sửa):**
- Voucher đổi điểm = chiết khấu trên hoá đơn, giảm doanh thu và thuế (A4).
- Thu ngân không hạch toán: chỉ quét, bán, thu tiền; bút toán tự sinh.
- Một mã hàng nhiều ĐVT, giá riêng từng ĐVT (không nhân từ ĐVT nhỏ): pos-core B2 đã làm.
- Mọi thao tác có phân quyền + lưu vết (khớp đề xuất C2 ghi người bấm "Đã thanh toán").
- Mỗi dòng mang CTKM (`OrderLine.promotions`): cần cho báo cáo đánh giá chương trình rất chi tiết.

**Kiến thức mới, phải tính khi code tiếp:**

| # | Chốt ở họp | Việc cho React / module `pos` |
|---|---|---|
| K1 | Bỏ mã ký tự K / M / Q (hàng kẹp, có quà…), thay bằng mã cha – con / tổ hợp. Mã Z (hàng nội bộ) đánh kiểu gì cũng được nhưng đoàn kiểm tra không được thấy khác biệt | Bill Z đang nhận theo **đuôi SKU "Z"** (`src/mocks/handlers/group-b/orders.ts:274`). Khi danh mục mới bỏ đuôi, phải nhận theo cờ trên sản phẩm (vd `Product.internalGift`). Bill Z không được lộ trên bản thuế. Chờ quy chế mã hàng (chị Hoa) |
| K2 | Giá luôn làm tròn tối thiểu 500đ; sửa tay giá / làm tròn phải phân quyền + lưu vết; bán hộp lẻ chỉ 1–2 shop theo chính sách riêng | Kiểm giá bảng giá đã tròn 500đ; giảm giá tay cần quyền + ghi vết; cấu hình theo shop "được bán ĐVT nhỏ nhất" |
| K3 | Trả hàng: trả hàng chính thì quà trả theo; đổi hàng phải bằng / cao hơn giá trị (đặc biệt vẫn trả tiền); hạn đổi trả là **tham số** (hiện 3 ngày), quá hạn chuyển duyệt bộ phận kinh doanh, lưu vết; được trả ở shop khác **cùng mã số thuế**, không chéo MST | Màn hoàn (C3) + #22: hạn trả lấy từ cấu hình, luồng xin duyệt khi quá hạn; tìm đơn gốc trong các shop cùng MST; đổi hàng chặn đơn mới thấp hơn trừ khi có quyền. Shop cần có MST chi nhánh trong bootstrap |
| K4 | Cấu trúc thuế: HO → ~39 MST chi nhánh → shop; nội bộ HO → 8 chi nhánh → shop; 4 cấp | Shop mang `taxBranchCode` (MST) bên cạnh chi nhánh nội bộ; dùng cho chặn trả hàng, cụm ký hiệu hoá đơn (Q3), báo cáo |
| K5 | Đơn hàng (SO): CSKH tạo khi khách xác nhận, chưa hạch toán; đi giao → phiếu xuất kho (giảm tồn, giá vốn); giao xong → thu ngân chuyển thành phiếu bán (chỉ doanh thu); khách trả → huỷ phiếu xuất. Doanh số tính lương chỉ khi thu tiền. Livestream: từ SO sinh bản nội bộ và bản thuế | Thiết kế POS-001 (giao hàng): màn "nhận đơn giao" ở quầy chuyển phiếu xuất → phiếu bán; không tính lại giá vốn. Chưa làm, chưa vào kế hoạch React |
| K6 | Copy hoá đơn bán lẻ ↔ đơn hàng: biên bản ghi "áp CTKM tại thời điểm lập phiếu mới"; ghi chú docx ghi "cấu hình được có kiểm CTKM của HĐ cũ hay không" | **Hai nguồn lệch nhau** → người dùng chốt |
| K7 | Voucher 3 loại: tương đương tiền, chỉ trừ lần mua sau của sản phẩm / nhãn, tương đương điểm; dùng cho một hoặc nhiều đơn, ưu tiên trừ trong ngày | React đang coi voucher dùng một lần. "Nhiều đơn" có thể là voucher có số dư → hỏi chị Thanh Hoa |
| K8 | Phê duyệt làm nhiều kiểu (theo tổng, theo dòng, theo kế hoạch) theo từng phân hệ, cấu hình được | Ngưỡng duyệt giảm giá tay (F1) là cấu hình, không viết cứng X, Y |
| K9 | Khách / NCC một mã, vừa khách vừa NCC; danh mục dùng chung có cờ giới hạn hiển thị theo màn | Tìm khách ở POS chỉ hiện đối tượng được bật cho màn bán (không lẫn NCC / nội bộ) khi nối danh mục thật |
| K10 | Báo cáo lọc nhiều tầng, chọn một / nhiều / tất cả (không chỉ "tất cả hoặc một") | Bộ lọc màn Đơn hàng / Tổng quan / báo cáo: chọn nhiều shop / nhóm |

**Hoàng trả lời thêm 05/11** (chi tiết `CAU-HOI-KE-TOAN-GON.md` mục "Trả lời của Hoàng") — đổi hướng làm: không có **nợ quà** (bỏ báo cáo f, bỏ phiếu nợ quà ở §7 mục 2); không cần báo cáo "quà không phát"; voucher **dùng một lần, một đơn nhiều voucher** (K7 xong — React đang đúng); hạn mức CTKM **theo từng cửa hàng**, vượt ít thì báo cáo; kênh lên cả sổ, CTKM / giá khác theo kênh; bảng giá cửa hàng > chi nhánh > miền > công ty; copy đơn luôn chạy lại CTKM (K6 xong); sửa phiếu cũ kiểm tồn tại ngày phiếu.

Ngoài phạm vi POS (để biết): mua hàng (hợp đồng khung, 2 cột giá nhập, thưởng theo công ty / chi nhánh), kéo hoá đơn đầu vào, định khoản ngầm định, bảng kê 3 tầng, gộp bút toán.

## 2. Lỗi đã sửa trong đợt kiểm này: POS không tích / không đổi điểm từ 01/07/2026

- **Nguyên nhân:** commit `3fa55f9` (tgs_pos, 01/07/2026, "chinh") tách phần tạo đơn sang `TGS_POS_Order_Handler`, khối loyalty trong `save_order` bị bỏ và không đặt lại ở đâu. Từ đó POS chỉ còn **xem trước** số điểm (`tgs_loyalty_calculate_earn_points`); không cộng điểm, không trừ điểm đổi quà, không phát voucher đổi điểm, không đánh dấu voucher đã dùng. Giao diện POS cũ vẫn đọc `points_earned` / `issued_vouchers` trong phản hồi nên bill luôn ra 0 điểm.
- **Đã sửa:**
  - `tgs_pos/functions/ajax/class-tgs-pos-ajax-order.php`: hàm mới `apply_loyalty_after_sale()` gọi trong `commit_pos_sale()` ngay sau khi tạo phiếu (cả đường tiền mặt lẫn đường QR chờ tiền về). Logic giữ nguyên bản cũ: trừ điểm → phát voucher đổi điểm → tích điểm (bỏ dòng quà) → đánh dấu voucher đổi điểm đã dùng → ghi kết quả vào meta đơn. Thêm **chặn ghi trùng** theo `global_loyalty_log` (engine loyalty không tự chặn). Lỗi loyalty không làm hỏng đơn đã ghi.
  - `tgs_pos/functions/class-tgs-pos-order-handler.php`: `create_order()` trả thêm `customer_id` để khách mới tạo theo SĐT cũng được tích điểm.
- **Đã kiểm** trên DB LocalWP (tạo dữ liệu tạm rồi dọn sạch), 18/18 PASS: tích điểm đúng chính sách; gọi lại cùng phiếu không cộng trùng; đổi 100 điểm → trừ ví + phát voucher + vẫn tích phần còn lại; dùng voucher ở đơn sau → voucher chuyển `used`; khách chưa liên kết tài khoản → cảnh báo; tắt `enable_pos_earn` → không cộng, có cảnh báo.
- **Sửa kèm — bảng loyalty thiếu ở site shop** (`tgs_shop_management/database/class-tgs-database.php`): `global_loyalty_policy` / `global_loyalty_log` dùng prefix **từng site** nhưng nằm trong `create_global_tables()` (chỉ chạy một lần cho cả mạng) → chỉ site chạy đầu tiên có bảng, shop khác tích điểm im lặng không chạy (LocalWP: shop1 thiếu). Tách thành `create_site_loyalty_tables()` chạy theo từng site; site đã ở `DB_VERSION` hiện tại được bổ sung ở `admin_init` (kể cả admin-ajax của POS) theo cờ `tgs_site_loyalty_tables_version`, không chạy lại cả `create_tables()`. Kiểm: shop1 có bảng, lần sau chỉ đọc 1 option.

## 2b. Lỗi đã sửa: voucher CTKM (type 10) không giới hạn được lượt dùng
- **Nguyên nhân:** `check_voucher_limit()` đọc `total_used` / `customer_uses` trong `selling_policy_meta` nhưng không chỗ nào ghi → giới hạn tổng lượt và lượt mỗi khách không bao giờ chặn.
- **Đã sửa:** `TGS_Selling_Policy_Engine::record_voucher_usage()` (+ hàm `tgs_selling_policy_record_voucher_usage`) tăng lượt dưới `GET_LOCK` theo từng mã (nhiều quầy dùng cùng mã); `commit_pos_sale()` gọi sau khi ghi đơn. Lượt mỗi khách khoá theo `blog_id:local_ledger_person_id` (id khách chỉ duy nhất trong một site).
- **Kiểm** 8/8: ghi đúng voucher type 10, bỏ CTKM khác và voucher đổi điểm, giữ nguyên meta cũ; khách dùng lần 2 bị chặn; cùng id khách ở shop khác vẫn dùng được; hết tổng lượt → mọi khách bị chặn.
- **Chưa làm:** kiểm lại giới hạn ở bước lưu đơn (hiện chỉ kiểm lúc áp mã — hai quầy cùng áp lượt cuối có thể vượt 1); sinh mã hàng loạt theo tiền tố.

---

## 3. DM — Quản lý danh mục

### DM-007 Quản lý khách hàng — liên kết CRM, chăm sóc KH, quan hệ cha-con — **Một phần**
- **Đang có:** danh bạ khách toàn hệ thống (số đơn, tổng chi, các shop đã mua) `tgs_shop_management/database/migrations/2026_08_25_000300_create_global_customer_directory.php`; API lịch sử mua theo SĐT `functions/api/class-tgs-api-customer-insights.php:315`; bảng khách `local_ledger_person` (`database/class-tgs-database.php:616-642`).
- **Thiếu:** không có CSKH (nhắc việc, lịch sử tương tác, phiếu chăm sóc), không tích hợp CRM; không có cột cha (`parent`) cho khách → không theo dõi được quan hệ cha-con (ví dụ công ty – chi nhánh, mẹ – bé); không có nhóm / loại khách (xem Report b).
- **Cho React / module pos:** mô hình khách cần `parentId`, `customerGroupId`, `customerTypeId`, danh sách tương tác (`interactions`), nhắc việc. Màn khách: cây cha-con, lịch sử mua + điểm + voucher trên một trang.

### DM-009 Quản lý bảng giá
**(a) Bảng giá theo vùng miền / khu vực, giá bán / giá mua, theo ĐVT, BG chính / chi nhánh / theo kênh — Một phần**
- **Đang có:** danh mục bảng giá, mỗi website gắn 1 bảng, giá theo từng ĐVT (`tgs_shop_management/database/migrations/2026_08_13_000200_create_htsoft_price_list_tables.php:50-85`, POS đọc qua `tgs_pos/functions/class-tgs-pos-price-list.php`). Giá mua riêng ở `wp_global_purchase_policy`. CTKM loại giá cố định áp theo vùng / chi nhánh được (`class-selling-policy-engine.php:1724`).
- **Thiếu:** bảng giá gắn theo **website**, không theo vùng miền; không phân cấp BG chính → BG chi nhánh (kế thừa + ghi đè); không có BG theo kênh.
- **Cho React / module pos:** bảng giá có `scope` (toàn công ty / vùng / chi nhánh / shop / kênh) và `parentPriceListId`; giá hiệu lực = bảng hẹp nhất có dòng. pos-core đã port giá + ĐVT (B2) — mở rộng phần chọn bảng.

**(b) Tích hợp kênh bán khác (online, TikTok…) — Chưa đạt**
- Chỉ có hằng số nguồn Shopee / Tiki / TikTok (`tgs_shop_management/includes/class-tgs-constants.php:680-703`) và REST tạo phiếu bán chung có `source_type` (`functions/api/class-tgs-api-sales.php:22-71`). Không có connector, không đồng bộ đơn / giá với sàn.

### DM-010 Quản lý chương trình khuyến mại
**(a) Hạch toán / định khoản, theo dõi chi phí từng CTKM — Chưa đạt**
- `tgs_accounting_bridge/includes/class-tgs-acc-mapper.php:113-118, 333-336` chỉ đẩy `discount` + cờ `isGift` theo dòng; định khoản theo "lý do xuất" (`class-tgs-acc-catalog.php:209`). Không có mã CTKM trên chứng từ, không có tài khoản chi phí KM, không có ngân sách CTKM (chỉ nằm trong kế hoạch `tgs_selling_policy/docs/stage-feedback-khach/CTKM_ADMIN_REQUIREMENTS_PLAN.md:44,67`).
- Thêm: cột `local_ledger_item.selling_policy_id` có trong schema (`class-tgs-database.php:993`) nhưng POS **không ghi**; báo cáo phải đoán CTKM của dòng theo SKU.
- **Cho React / module pos:** mỗi dòng đơn mang `promotionId` (và mỗi dòng quà mang `promotionId` + giá vốn); chứng từ gửi kế toán có mã CTKM để hạch toán chi phí (641 / 632 tuỳ kế toán chốt) và có ngân sách / chi phí thực tế theo CTKM.

**(b) Khai báo CTKM cho kho, cho lô / date — Một phần**
- Theo lô: `apply_to_batch_ids` (`class-tgs-database.php:1755`), engine lọc theo lô (`class-selling-policy-engine.php:909, 1012-1023`). Theo HSD: `hsd_filter` cho hàng mua và quà (`engine:2000-2115`, `admin-views/add.php:875, 1957`).
- Thiếu: **theo kho** — phạm vi chỉ tới shop (`apply_to_blog_ids`).

**(c) Khai báo đa dạng CTKM cơ bản cho chuỗi bán lẻ — Đạt**
- 9 loại đang dùng (`class-selling-policy-ajax.php:6`, xử lý `engine:1062-1094`): 1 giá cố định; 2 mua X tặng Y (quà lựa chọn, quà kèm); 4 giá theo lô; 5 giảm % / tiền có bậc; 10 voucher / mã coupon; 12 luật tuỳ chỉnh; 13 combo gộp; 14 quà theo tổng đơn; 15 mua bất kỳ tặng món rẻ nhất. Điều kiện: thứ trong tuần + khung giờ, đơn tối thiểu, loại đơn, sinh nhật khách, nhóm hàng.
- React: pos-core đã port engine (B3) và kho quà chung, sửa tay số quà (TIEN-DO 03/11).

**(d) Tách CTKM online / offline — Chưa đạt**
- Không có trường kênh trong CTKM; `order_types` chỉ retail / wholesale / so (`engine:583-592`).
- **Cho React / module pos:** CTKM có `channels[]` (rỗng = mọi kênh); engine lọc theo kênh của đơn.

**(e) Báo cáo đầy đủ, tuỳ chỉnh — Một phần**
- 7 báo cáo: period, limits, products, shops, under24_gifts, promotion_detail, gift_export (`tgs_selling_policy/includes/class-selling-policy-report-matrix.php:22`, `admin-views/reports.php:27-35`); lọc ngày / CTKM / shop / SKU, sắp xếp, xuất Excel.
- Thiếu tuỳ chỉnh: không chọn cột, không lưu mẫu báo cáo, cột cố định trong JS.

### DM-011 Tích điểm theo số điện thoại
**(a) Link quản lý KH / CRM — Một phần**
- Ví điểm gắn tài khoản WP (`tgs_loyalty_points/includes/class-loyalty-db.php:47-105`), nối khách qua `local_ledger_person.user_wp_id`; màn khách POS hiện điểm (`tgs_pos/templates/front/pos-customers.php:108, 409`).
- Thiếu: khách **phải có tài khoản WP** mới tích được — không gắn thẳng theo SĐT; trang chi tiết khách ở `tgs_shop_management` không hiện điểm; API `customers/wallet-history` dùng token demo cứng và trả dữ liệu giả khi ví trống (`class-tgs-api-customer-insights.php:18, 181-188`).
- React: đã gắn điểm vào khách theo hợp đồng `GET /pos/customers/{id}/loyalty` (không cần tài khoản WP).

**(b) Hạch toán / định khoản — Chưa đạt**
- Không có bút toán điểm ở bridge. Phương án định khoản (3387 hay 335) mới là đề xuất trong `tgs_pos/docs/ke-hoach-react-api/19-diem-thanh-vien-ke-toan.md`, chờ phòng kế toán (Q5-KT).

**(c) Quy đổi điểm ra quà — Một phần**
- Khai báo quà / voucher đổi điểm theo hạng (`tgs_loyalty_points/admin-views/add.php:29-30, 250-269`, `class-loyalty-engine.php:311-434`). Sau sửa ở §2, POS đã trừ điểm + phát voucher thật.
- Thiếu: màn quản lý lịch sử đổi quà; voucher đổi điểm lưu trong **option WP** (`tgs_loyalty_issued_vouchers`) chứ không có bảng; đổi quà hiện vật không trừ kho quà riêng.

**(d) Báo cáo đầy đủ, tuỳ chỉnh — Chưa đạt**
- Chỉ có dashboard đếm chương trình + phân bố hạng, danh sách thành viên kèm lịch sử điểm (`admin-views/members.php`). Không có báo cáo phát sinh / số dư / sắp hết hạn theo kỳ, không xuất Excel.
- **Cần:** 7 báo cáo đã liệt kê ở docs 19 (số dư theo khách, phát sinh theo kỳ / shop, điểm sắp hết hạn, đổi quà, hết hạn, điều chỉnh tay, đối chiếu với sổ 3387).

### DM-012 Quản lý voucher
**(a) Phát hành, sử dụng — Một phần**
- Ba loại voucher đang tồn tại song song:
  1. Voucher CTKM loại 10 (`tgs_selling_policy/admin-views/add.php:458-501`, áp mã `engine:117-160`). Giới hạn lượt dùng trước đây không chặn (không ghi `total_used`) — **đã sửa**, xem §2b. Tiền tố chưa dùng để sinh mã hàng loạt.
  2. Voucher đổi điểm (option WP, không màn quản lý).
  3. Voucher giấy 20K / 37K là **hình thức thanh toán** (`tgs_pos/includes/class-tgs-pos-payment-method.php:97-120`).
- **Cho React / module pos:** một bảng voucher chung (mã, nguồn: CTKM / đổi điểm / phát hành lô; mệnh giá; hạn; chủ sở hữu; trạng thái; đơn đã dùng); sinh mã theo lô; ghi lượt dùng trong cùng giao dịch tạo đơn. React đã có `LoyaltyVoucher` + `Order.usedVouchers` trên fake.

**(b) Hạch toán / định khoản — Một phần**
- Chỉ voucher giấy (thanh toán) được đẩy kế toán: `tgs_accounting_bridge/includes/class-tgs-acc-mapper.php:28`. Voucher CTKM và voucher đổi điểm không có bút toán riêng.

**(c) Báo cáo đầy đủ, tuỳ chỉnh — Chưa đạt**
- Có đếm đơn theo chính sách và doanh thu voucher theo ngày ở thống kê POS. Không có báo cáo phát hành / đã dùng / còn / hết hạn theo mã, theo lô phát hành, theo shop.

### DM-013 Danh mục kênh bán hàng
**(a) Chủ động khai báo kênh — Một phần**
- 14 "Nguồn bán" viết cứng (`tgs_pos/includes/class-tgs-pos-sale-source.php:41-66`), chỉ mở rộng bằng filter PHP. Không có màn / bảng để người dùng thêm kênh.
- **Cho React / module pos:** danh mục `sales_channels` (mã, tên, loại online/offline, đang dùng); đơn tham chiếu `channelId`.

**(b) Báo cáo thống kê nhanh (BI) theo kênh — Chưa đạt**
- Kênh chỉ là một cột trong báo cáo chi tiết (`tgs_pos/functions/class-tgs-pos-bctk-sales-service.php:578, 665`). Không có tổng hợp / biểu đồ theo kênh.

---

## 4. POS — Quản lý bán lẻ

### POS-001 Đơn hàng
| Yêu cầu | Kết quả | Đang có / thiếu |
|---|---|---|
| (a) Phân loại đơn theo kênh | **Một phần** | Chọn nguồn bán khi bán, lưu `pos_sale_source` trong JSON `local_ledger_advance_meta` (`tgs_pos/functions/class-tgs-pos-order-handler.php:613`). Không có cột để lọc; danh sách đơn không lọc theo kênh. |
| (b) Thông tin giao hàng | **Chưa đạt** | Chỉ có chuỗi `delivery_method` ("Tại chỗ"). Không có người nhận, địa chỉ giao, phí ship, đơn vị vận chuyển, mã vận đơn. |
| (c) Copy từ HĐ bán lẻ, cấu hình có kiểm CTKM hay không | **Một phần** | Nút "Copy phiếu" ở màn phiếu admin (`tgs_shop_management/admin-views/pages/ticket/base/ticket-detail-base.php:1290-1310`). Không có cấu hình bật / tắt kiểm CTKM; màn tạo phiếu admin không chạy CTKM; POS không copy đơn. |
| (d) Trạng thái đơn / giao hàng, kiểu bán online | **Chưa đạt** | Chỉ có trạng thái duyệt Nháp / Chờ duyệt / Đã duyệt / Từ chối / Hoàn tất. Không có vòng đời giao hàng. |

**Cho React / module pos:** đơn có `channelId`, `fulfillment` (tại quầy / giao hàng), khối `shipping` (người nhận, SĐT, địa chỉ, phí, hãng, mã vận đơn, COD) và trạng thái giao (chờ lấy → đang giao → đã giao / hoàn). Copy đơn: tạo nháp từ đơn cũ, cờ `reapplyPromotions` theo cấu hình shop.

### POS-002 Hoá đơn bán lẻ
| Yêu cầu | Kết quả | Đang có / thiếu |
|---|---|---|
| (a) Đẩy HĐ về kế toán ngay | **Đạt** | `tgs_accounting_bridge/includes/class-tgs-acc-events.php:57-66, 131-178, 314-364`: bắt ghi `local_ledger`, gửi cuối request, lỗi thì cron 1 phút gửi lại. Cần khai `TGS_KETOAN_API_URL/KEY` + bật `tgs-bc-tk`. |
| (b) Chọn CTKM theo mặt hàng / nhóm hàng, nhiều CTKM cùng lúc, kiểm soát khai báo | **Đạt** | Phạm vi SKU + nhóm (`engine:1030-1057`), `priority`, cờ `allow_with_other_policies`; POS chặn trùng SKU / trùng quà (`tgs_pos/assets/js/pos-promotion.js:1200-1270, 1533-1600`); quy trình nộp / duyệt / từ chối / dừng + khoá sửa sau duyệt (`class-selling-policy-ajax.php:128-205, 425`). **Lưu ý:** `save()` vẫn cho đặt thẳng ACTIVE không qua duyệt (`ajax.php:407, 573`). |
| (c) Tích hợp kênh khác (online, TikTok) | **Chưa đạt** | Như DM-009b. |
| (d) Tích hợp HĐĐT | **Đạt** | `tgs-viettel-invoice`: phát hành, gửi CQT, thay thế, điều chỉnh khi hoàn; POS phát hành ngầm sau in bill (`pos-payment.js:2028-2050`). |
| (e) QR trên bill để khách tự lấy hoá đơn, tự gửi mail | **Chưa đạt** | Bill không in QR yêu cầu xuất HĐ (QR trên bill là QR thanh toán). Link tra cứu chỉ gửi qua Zalo; plugin `tra-cuu-hoa-don-dien-tu` được nhắc nhưng không có. Không có form khách tự nhập MST. Gửi mail HĐ có nhưng **mặc định tắt**. |
| (f) Kết hợp nhiều hình thức thanh toán | **Đạt** | `split_payments`, kiểm tổng, mỗi hình thức một phiếu thu (`class-tgs-pos-ajax-order.php:1268-1348`). Giới hạn: tối đa 1 dòng QR / cổng ngân hàng mỗi bill. React: đã có (C1). |
| (g) 1 bill nhiều CTKM | **Đạt** | `appliedPromotions` lưu cả danh sách vào `local_ledger_applied_policies` (`order-handler.php:1986-2001`), kho quà chung cho nhiều CTKM. |
| (h) Chặn mọi thao tác gây tồn âm | **Một phần** | POS chặn khi tạo đơn, có khoá theo shop (`order-handler.php:297-331`, lối tắt qua filter `tgs_pos_enforce_stock_on_create`). Phiếu admin chỉ kiểm khi bật `tgs_check_stock` (mặc định **cho phép âm**). Chỉ so tồn **hiện tại** — sửa / lùi ngày phiếu cũ vẫn có thể làm âm tồn trong quá khứ. |
| (i) Bán offline khi mất mạng, đồng bộ sau | **Chưa đạt** | Service worker để AJAX network-only, offline chỉ hiện trang báo. React: mới có trong kế hoạch (docs 16, "hàng đợi đơn offline thêm sau" ở `src/core/db.ts`). |
| (j) Xuất theo lô / date | **Một phần** | Chọn / quét lô (`tgs_pos/assets/js/tgs-pos-lot-handler.js`), lưu lô + HSD trên dòng, đánh dấu lô đã xuất. Chọn lô là tuỳ chọn, không tự gợi ý FEFO, chặn tồn theo SKU chứ không theo lô. |

Ghi chú: file Excel có 10 dòng cho POS-002 (bảng trên tách đủ 10).

**Cho React / module pos:** kiểm tồn theo lô + theo thời điểm chứng từ (không chỉ tồn hiện tại); FEFO gợi ý lô; QR "lấy hoá đơn" in trên bill → trang công khai khách nhập MST / email → phát hành + gửi mail; hàng đợi đơn offline (IndexedDB) + đồng bộ có idempotency key.

### POS-003 Hàng bán trả lại
| Yêu cầu | Kết quả | Đang có / thiếu |
|---|---|---|
| (a) Đẩy về kế toán | **Đạt** | Phiếu hoàn loại 11, bridge gửi `sale_return` có `originalDocKey` (`class-tgs-acc-catalog.php:95-112`). |
| (b) Copy dữ liệu từ HĐ bán lẻ | **Đạt** | Lấy dòng từ phiếu gốc, chặn hoàn vượt số còn lại, giá / CK / thuế lấy theo dòng gốc (`tgs_pos/functions/class-tgs-pos-return-service.php:679-886`). |
| (c) Ngày trả sau ngày xuất bán | **Đạt** | Phiếu hoàn luôn lấy giờ hiện tại, không cho lùi ngày (`return-service.php:894`); hạn hoàn 3 ngày, đổi qua filter. |
| (d) Đối trừ công nợ | **Một phần** | Đổi trả đối trừ với đơn mới (`class-tgs-pos-return-payment.php:91-134`, `offsets[]` gửi kế toán). Hoàn đơn bán nợ không trừ thẳng công nợ — để ERP tự xử lý. |
| (e) Cấu hình cho phép đổi trả khác shop | **Chưa đạt** | Chỉ tìm đơn trong shop đang mở. Phân quyền hiện có chỉ theo chức vụ (`class-tgs-pos-return-permission.php:45-55`). |

**Còn thiếu về điểm khi hoàn:** hoàn hàng chưa trừ lại điểm đã tích / trả lại điểm đã đổi (chờ Q5-KT câu 3). React: màn hoàn (C3) chưa làm.

---

## 5. SO-002 Hoá đơn bán buôn — có phân quyền — **Một phần**
- Phiếu bán admin (`sale-add`, cùng loại 10) có quyền riêng `ticket-sales-add` / `ticket-sales-list` (`tgs_permission/tgs-permission.php:168-178`).
- CTKM có cờ "Bán buôn" nhưng POS luôn gửi `order_type='retail'` (`class-tgs-pos-ajax-order.php:2226, 9146`) → cờ vô tác dụng. Không có loại chứng từ bán buôn riêng, không có bảng giá buôn.

---

## 6. Report — Báo cáo kinh doanh

| Yêu cầu | Kết quả | Đang có / thiếu |
|---|---|---|
| (a) Phân tích theo mặt hàng, nhóm, ngành, loại hàng | **Một phần** | Theo SKU + lọc nhánh cây danh mục (`tgs_pos/functions/class-tgs-pos-category-sales-service.php:62-130`), `tgs_rollup_analytics` theo SKU. Không có chiều "loại hàng" / "ngành hàng" riêng, không có dòng tổng theo nhóm. |
| (b) Phân tích theo nhóm / loại KH, NCC | **Chưa đạt** | Khách không có nhóm / loại (chỉ mới / cũ). NCC có `supplier_type` nhưng không báo cáo nào gom theo đó. |
| (c) Phân tích theo kênh | **Một phần** | Chỉ có cột kênh trong báo cáo chi tiết (`tgs-bc-tk/includes/class-bctk-ajax.php:641`). Không có tổng hợp / so sánh kênh. |
| (d) Thống kê theo từng CTKM: hàng / quà / voucher / điểm, theo giai đoạn của shop / CN / công ty | **Một phần** | Số đơn, doanh thu, chiết khấu, SL quà, SL hàng mua theo CTKM / shop / sản phẩm, gom nhiều site (`class-selling-policy-report-matrix.php:293+`). Thiếu: voucher phát / dùng theo CTKM, điểm theo CTKM (log điểm không gắn CTKM), cấp chi nhánh. |
| (e) Báo cáo khách chi tiết: SP / đơn giá / SL, voucher, điểm, đổi quà, nơi mua | **Một phần** | Báo cáo khách ở `tgs_rollup_analytics` chỉ có số đơn, doanh thu, mới / cũ, shop mua. Bảng `global_customer_purchase` có `items_json` + shop nhưng chỉ dùng tra cứu ở quầy. Xuất danh sách đơn POS có cột điểm / "Có quà/voucher" nhưng không có dòng hàng. |
| (f) Báo cáo nợ quà khi shop hết quà; đồng bộ khi giao đủ | **Chưa đạt** | Không có khái niệm nợ quà. Hết tồn quà thì POS chỉ chặn dòng quà (`pos-promotion.js:1209`). |
| (g) Quyết toán quà chi tiết theo khách, từng lần nhận, theo giai đoạn shop / CN / công ty | **Một phần** | Thống kê CTKM ở POS liệt kê từng đơn có tên / SĐT khách + SL / giá trị quà, nhưng chỉ shop hiện tại, cắt 300 đơn (`tgs_pos/functions/ajax/class-tgs-pos-ajax-policy-stats.php:585-613`). Báo cáo admin (gift_export, period) không có cột khách. |
| (h) Cảnh báo cửa hàng bất thường | **Một phần** | Có cảnh báo hết hàng / dưới min / vượt max (`tgs_purchase_management/includes/class-purchase-alert-ajax.php:260-365`), tốc độ bán, hàng lâu không bán (180 ngày). Thiếu: doanh thu giảm, tồn âm, chi phí cao, màn tổng hợp "shop bất thường". |

Dòng "Các mẫu biểu TGS sẽ gửi lại" — chưa có mẫu, không chấm.

**Cho React / module pos (báo cáo):**
- **Nợ quà (mới hoàn toàn):** khi quà thiếu tồn, cho bán và ghi "phiếu nợ quà" (khách, CTKM, SKU, SL nợ, đơn gốc); khi giao bù tạo phiếu xuất quà tham chiếu phiếu nợ → báo cáo nợ quà còn lại theo shop / CTKM.
- **Dòng đơn mang `promotionId`** (xem DM-010a) là điều kiện để làm đúng (d), (g) và báo cáo chi phí CTKM.
- **Khách có nhóm / loại** (DM-007) là điều kiện cho (b).
- **Báo cáo tuỳ chỉnh:** một khung chung (chọn chiều + chỉ số + bộ lọc + lưu mẫu + xuất Excel) dùng lại cho mọi báo cáo, thay vì cột cố định.

---

## 7. Gợi ý thứ tự làm bên React / module pos

1. **Dữ liệu nền** (không có thì báo cáo không làm được): `promotionId` trên từng dòng đơn và dòng quà; danh mục kênh + `channelId` trên đơn; nhóm / loại / cha của khách; bảng voucher chung có lượt dùng.
   - ✅ Xong 04/11 (TIEN-DO): dòng bán tách tiền giảm theo từng CTKM (`OrderLine.promotions`, tổng = `promoDiscount`), đơn lưu CTKM đã áp (`Order.promotions`), ô chọn nguồn bán, ghi + kiểm lại lượt dùng voucher CTKM lúc lưu đơn. Mã khoản mục / vụ việc gắn vào đâu thì chờ câu A1–A3.
2. **Nghiệp vụ bán còn thiếu:** thông tin + trạng thái giao hàng; nợ quà; đổi trả khác shop theo cấu hình; CTKM theo kênh và theo kho; bảng giá phân cấp vùng / chi nhánh / kênh.
3. **Hạch toán:** chi phí CTKM, điểm (chờ Q5-KT), voucher — gửi cùng docs 17 / 19 cho bên kế toán.
4. **Báo cáo:** khung báo cáo tuỳ chỉnh → nợ quà, quyết toán quà theo khách, điểm (7 báo cáo docs 19), voucher, theo kênh, theo nhóm KH, cảnh báo shop bất thường.
5. **Hoá đơn:** QR lấy hoá đơn trên bill + trang khách tự điền; bán offline (docs 16).

---

## 8. Ngoài phạm vi (để biết)

| Yêu cầu | Hiện trạng | Bên làm |
|---|---|---|
| DM-001 Danh mục cửa hàng như phòng ban, cây tổ chức 4 cấp | Có cây Công ty → Miền → Chi nhánh → Tỉnh (`tgs-multisite-hierarchy`), chứng từ kế toán có `branchCode`; chưa có báo cáo tài chính theo shop | Quản trị & phân quyền |
| Phân quyền xem dữ liệu theo giai đoạn (từ ngày … đến ngày …) | Chưa có. `tgs_permission` chỉ cấp theo màn hình; khoá sổ (`tgs_shop_management/functions/class-tgs-book-close.php`) chặn **sửa**, không chặn **xem** | Quản trị & phân quyền |
