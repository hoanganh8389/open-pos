# Module POS · 60 — Câu hỏi cần chốt

Mỗi câu có phương án đề xuất. Ghi câu trả lời vào cột **Chốt**. Để trống thì hiểu là theo đề xuất.

**Bản gửi phòng kế toán (11/11):** `docs123/gui-ke-toan/Nghiep-vu-ban-hang-POS-da-chot-can-chot-2026-11-11.pdf` (tạo lại bằng `tao-pdf.py` cùng thư mục) — là danh sách gốc: K1–K20 đã chốt (kèm nguồn: họp 04/11, trả lời 05/11, 10/11), X1–X2 chỗ tự mâu thuẫn (**X1: "mọi quà 64184" ngày 05/11 với "tài khoản quà động" ngày 10/11**), A1–A15, B2–B3, P1–P3, R2–R13 (hoàn / đổi / huỷ — NT-BH-005), O1–O7 câu cũ còn mở. Hạn trả 3 ngày, cùng MST, quà trả theo, đổi bằng hoặc cao hơn đã chốt ở họp 04/11 (`docs/CAU-HOI-KE-TOAN-GON.md` G1, G2).

## A. Phiếu NT-BH-004 (đơn bán tại quầy) — phòng kế toán chốt

Phiếu phải chuyển từ *Nháp* sang *Đã chốt* thì PR module `pos` mới được gộp (HUONG-DAN-LAM-VIEC §6). Các câu dưới là những điểm phiếu đang tự giả định.

| # | Câu hỏi | Phiếu đang ghi / phần mềm đang làm | Đề xuất | Chốt |
|---|---|---|---|---|
| A1 | Mã hàng mẫu trong phiếu | `SUA400` (R08), `TA01` (R10) — mã có chữ, trong khi từ 09/11 mã hàng chỉ còn là số | Đổi sang 2 mã số thật đang bán (một mã 8%, một mã 10%); phòng kế toán chọn mã | |
| A2 | Ghi sổ **từng phiếu** hay **gộp** theo cửa hàng × ngày × thuế suất × hình thức thu | Từng phiếu (mỗi đơn một chứng từ `sale`). Tài liệu nghiệp vụ 02 §3.2 / 03 §5 còn để mở; từng phiếu ≈ 1,2 triệu dòng sổ / ngày toàn chuỗi | Từng phiếu (truy được từng bill, khớp hoá đơn điện tử); gộp là việc báo cáo | |
| A3 | Chế độ định khoản của loại `sale` | Phiếu ghi "ghi ngay"; Docker đang để *chờ định khoản* ở ACC14 | Ghi ngay (bán lẻ không cần kế toán duyệt từng bill); lỗi thì vào bể chờ | |
| A4 | Bút toán qua **1311** rồi thu tiền (Nợ 1311 / Có 51111, 33311; Nợ 1111 / Có 1311) kể cả khách lẻ | Đúng như phiếu (gói mặc định `vn-tt99-nen`) | Giữ (đối chiếu được từng phiếu thu với phiếu bán) | |
| A5 | Chuyển khoản vào **11210005** | Gói mặc định; mọi chi nhánh cùng một tài khoản | Theo tài khoản ngân hàng của từng chi nhánh — phòng kế toán cho bảng hình thức → tài khoản | |
| A6 | Khách mới theo SĐT **tự thêm** vào danh mục khách, mã khách = SĐT | Có | Giữ | |
| A7 | Tiền thối khách **không ghi sổ** | Có | Giữ | |
| A8 | Tách thuế **theo từng dòng** (làm tròn từng dòng), sai số chấp nhận 0đ | Có, khớp máy bán và POS đang chạy | Giữ | |
| A9 | Mã hàng **không có** trong danh mục / **chưa khai thuế** (lệch chuẩn 2, 3) | Chặn đơn | Chặn ở quầy (thu ngân sửa ngay), không đẩy vào bể chờ — vì Core mặc định "cho phép, nhắc khi sai" (R-GATE-9) nên cần phòng kế toán ghi rõ quyết định chặn | |
| A10 | Phạm vi đợt 1 (lệch chuẩn 8): **chặn** đơn có khuyến mại, quà, đổi điểm, QR, ghi nợ | Chặn, báo "chưa nhận ở đợt này" | Đồng ý — nhưng phần lớn đơn thật có khuyến mại, nên đợt 1 chỉ chạy thử ở một cửa hàng | |
| A11 | Hàng **không gửi thuế mà thu tiền** (vd kẹp quà 54.000, lệch chuẩn 13) | Ghi doanh thu 51111 **và** thuế 33311 theo thuế suất của mã, nhưng dòng không lên hoá đơn điện tử | **Cần phòng kế toán trả lời:** không lên hoá đơn thì có ghi thuế đầu ra 33311 không? (nếu không: thuế suất 0 / KCT cho dòng đó) | |
| A12 | Hàng 0đ không gửi thuế (bill Z, lệch chuẩn 12) | Đợt 1 chặn | Giữ chặn; ghi sổ bill Z làm cùng phiếu quà (đợt 3) | |
| A13 | Xuất kho lúc bán | Chưa gửi mã kho → kho mặc định của chi nhánh; giá vốn bình quân cuối tháng (ACC49) | Giữ cho đợt 1 | |
| A14 | Bán ngoại tuyến (lệch chuẩn 10): ngày chứng từ = ngày bán; số phiếu theo tháng ngày bán; số đã cấp mà không dùng thì bỏ (nhảy số) | Có | Giữ | |
| A15 | Ai ký biên bản nghiệm thu (mục 8 của phiếu) | Trống | Kế toán trưởng + đại diện bán lẻ | |

## B. Mâu thuẫn trong tài liệu nghiệp vụ open-ketoan — sếp / kế toán trưởng chốt hướng

| # | Chủ đề | Tài liệu đang nói khác nhau | Phương án | Đề xuất | Chốt |
|---|---|---|---|---|---|
| B1 | **Tài khoản giá vốn hàng tặng** | `nghiep-vu/02`: Nợ 641; `06`: 6321 hoặc 64184; `07`: 6323 hoặc 64184; `11`: lý do XTA1.4 / XQUA → 64184, nhưng §13 vẫn hỏi "632, 6323 hay 641" | (a) 64184 · (b) 6323 · (c) 641 | Code không viết tài khoản: quà gửi lý do **XTA1.4** (đã chốt 09/11), tài khoản lấy từ danh mục lý do. Chỉ cần chốt **XTA1.4 trỏ tài khoản nào** trong danh mục lý do (đề xuất 64184 — chi phí khuyến mại) |**Chốt 10/11: động, không khoá cứng.** Quà có nhiều loại (chương trình của NCC, chương trình của công ty…) đi vào tài khoản khác nhau. Máy bán / module gửi **lý do** theo loại chương trình của dòng quà (lấy từ chương trình / chính sách áp cho đơn), tài khoản do kế toán gán cho lý do trong danh mục lý do. Code không viết tài khoản, không ép một lý do duy nhất; XTA1.4 là mặc định khi chương trình không chỉ định. **Cập nhật 10/11 tối:** Core đang bỏ "lý do hạch toán" khỏi người dùng (`nghiep-vu/18-bo-ly-do-loai-nghiep-vu.md`): tài khoản khai ở ACC41 + quy tắc ACC92 theo điều kiện (loại nghiệp vụ…). Khi làm quà (đợt 3) dòng quà mang thông tin chương trình / loại quà để kế toán đặt quy tắc ACC92; `reasonCode` cũ Core vẫn đọc được |
| B2 | **Mã lý do quà kèm mua** | `api/14` (mua hàng) vẫn dùng `NQUA` / `XQUA`; Core (Rule Contract `sale.promo.buy_x_get_y@1`) dùng `XTA1.4` | (a) XTA1.4 toàn hệ thống · (b) giữ XQUA riêng cho mua hàng | (a): báo nhóm mua hàng sửa `api/14` để không còn hai mã cho một nghiệp vụ | |
| B3 | **Tài khoản tiền QR / thẻ** | `02`: Nợ 112 hoặc 113; `07`: mã hình thức đuôi `-CT` (về tài khoản công ty) → Nợ **13681** đối tượng NC600000; đuôi `-CN` (về tài khoản chi nhánh) → Nợ **11319** rồi báo có Nợ 112 | (a) theo `07` · (b) theo `02` | (a) — `07` mới hơn, cụ thể từng hình thức; sửa `02` cho khớp | |
| B4 | Quà 0đ kèm hàng sữa từ 24 tháng | `12`: lên hoá đơn 0đ, sang thuế; `14`: quà phải là mã không gửi thuế (luôn sang bill Z) | (a) theo `14` · (b) theo `12` | (a) — ô Gửi lên thuế là căn cứ duy nhất (`13`, `14`, 09/11); cần kế toán trưởng / tư vấn thuế xác nhận (tài liệu `11` §9) |**Chốt 10/11: theo `14`.** Quà mã Z dành cho hàng sữa < 24 tháng: pháp luật cấm tặng quà / marketing hàng < 24 tháng dưới mọi hình thức, nên quà này **không đẩy lên thuế** — mã quà khai *Gửi lên thuế = không*, dòng 0đ tách bill Z, không lên hoá đơn, không ghi thuế đầu ra. Phần mềm chỉ đọc ô Gửi lên thuế của mã quà; quà khác (không phải mã Z) đi theo ô của chính mã đó |
| B5 | Voucher ghi Nợ **3387** | TT99 đổi tên 3387 thành "Doanh thu chờ phân bổ" | Hỏi kế toán tài khoản đúng cho voucher | Chốt trước khi máy bán nhận voucher (đợt sau) |**Chốt 10/11: động.** Định khoản voucher do kế toán đặt (gói định khoản / lý do có mặc định, kế toán sửa được); code không viết 3387 hay tài khoản nào khác |

## C. Đề xuất sửa Core — sếp chốt có mở issue không

| # | Đề xuất | Vì sao cần | Phương án | Đề xuất | Chốt |
|---|---|---|---|---|---|
| C1 | **P-MP-7** — quyền riêng `pos:sell` cho máy bán | Phiên thu ngân hiện mang `documents:write`: lập / huỷ / ghi sổ được mọi chứng từ toàn đơn vị qua Core, không chỉ đơn POS. Manifest module đã khai được quyền riêng, nhưng `POST /api/v1/auth/wp-sso` bỏ mọi quyền không thuộc danh sách quyền Core | (a) Core sửa `wp-sso` nhận quyền module trong vé · (b) giữ `documents:write`, chỉ bật cho cửa hàng thử | (a); trước khi có (a) thì chỉ chạy thử, không bật cho cửa hàng thật |**Chốt 10/11: (a), đã làm.** Module khai quyền `pos:sell`, 4 action dùng `pos:sell`; Core `wp-sso.ts` nhận quyền module trong vé (PR Core, chờ duyệt); trang vỏ WP gửi vé chỉ mang `pos:sell`. Thử thật: phiên thu ngân bán được (HD2611000010), gọi chứng từ Core bị 403 |
| C2 | **P-MP-8** — `ctx.documents.nextNumber` theo khuôn số và cấp dải | Module đang tự đếm số phiếu (`HD` + `yyMM` + 6 số, cấp dải trước cho máy mất mạng) vì hàm của Core chỉ cấp `HD-2026-0001` từng số một | (a) Core bổ sung khuôn số + cấp dải, module chuyển sang · (b) giữ bộ đếm riêng của module (đã ghi lý do ở README module) | (b) cho đợt 1; mở issue (a) để làm sau | |
| C3 | **P-MP-9** — che dữ liệu cá nhân trong bằng chứng | Bằng chứng của action ghi nguyên đầu vào: SĐT khách mới nằm trong `audit_logs`. Luật STD-DATA-10 yêu cầu ghi băm nhưng runtime Core chưa làm | (a) Core thêm che / băm theo khai `pii` · (b) chấp nhận tạm | (a) — luật đã có, chỉ thiếu phần chạy | |
