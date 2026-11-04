# Câu hỏi nghiệp vụ cho phòng kế toán — Bán hàng và khuyến mại

Gửi: phòng kế toán TGS. Từ: Hoàng Võ (đội POS). Ngày 04/11/2026.

Phần mềm bán hàng mới cần anh chị chốt cách ghi sổ cho một số nghiệp vụ. Mỗi câu có đề xuất sẵn: đồng ý thì chỉ cần ghi "A1: đồng ý". Câu nào đã có quy định hoặc mẫu sẵn thì gửi lại quy định / mẫu đó là đủ.

Bản đầy đủ có số liệu danh mục đi kèm: `CAU-HOI-KE-TOAN-BANHANG-CTKM.md`.

---

## A. Hạch toán khuyến mại

**A1. Theo dõi chi phí từng chương trình khuyến mại (CTKM)**
Đề xuất: mỗi CTKM là một mã **Vụ việc**. Mọi khoản do CTKM sinh ra (tiền giảm, quà, voucher) đều mang mã vụ việc này, để báo cáo chi phí từng CTKM so với ngân sách.
→ Đồng ý dùng Vụ việc, hay dùng chiều khác?

**A2. Ai chịu chi phí CTKM**
Đề xuất: khi khai CTKM thì chọn **TGS chịu** (khoản mục CPKM) hoặc **hãng / NPP tài trợ** (khoản mục CTCS + mã NCC, có bảng kê để ghi phải thu NCC).
→ (1) Một CTKM có chia tỉ lệ được không, ví dụ hãng 50% / TGS 50%? (2) CPKM01 / CPKM02 (hàng chiến lược hay không) xét theo hàng khách mua, đúng không?

**A3. Giá vốn quà tặng kèm hoá đơn**
Hiện nay quà vào giá vốn (6323 hoặc 6321, tuỳ mặt hàng quà), nên "mua 2 tặng 1" cùng mã sữa bị lẫn với giá vốn hàng bán.
Đề xuất: mọi quà ghi vào **64184**, theo **giá vốn**, khoản mục CPKM, kèm mã vụ việc CTKM.
→ Giữ như hiện nay hay đổi? Tính theo giá vốn hay giá bán?

**A4. Voucher đổi điểm khi khách dùng**
- (a) Ghi như **thanh toán** (giống voucher giấy 20K / 37K): hoá đơn đủ giá, voucher vào 3387 rồi kết chuyển 641.
- (b) Ghi như **chiết khấu** trên hoá đơn: giảm doanh thu và thuế.
→ Chọn (a) hay (b)? Chi phí chương trình thành viên (quà đổi điểm, voucher) ghi khoản mục nào? Có cần thêm "CPKM03 – Chương trình thành viên" không?

## B. Quà và kho

**B1.** Đề xuất: quà xuất **cùng kho** với hàng bán của cửa hàng. → Đúng không?

**B2. Nợ quà** (cửa hàng hết quà, hẹn khách nhận sau)
Đề xuất: vẫn bán, lập phiếu nợ quà để theo dõi (chưa ghi sổ). Khi giao bù mới xuất kho và ghi giá vốn.
→ (1) Có cần ghi chi phí quà ngay lúc bán không? (2) Khách nhận bù ở cửa hàng khác được không? (3) Quá bao lâu chưa giao thì xử lý thế nào: đổi quà khác, quy ra tiền, hay huỷ?

**B3.** "Khai báo CTKM cho kho" nghĩa là:
- (a) CTKM chỉ áp cho hàng ở một kho riêng, ví dụ thanh lý hàng cận date; hay
- (b) CTKM theo cửa hàng (đã có)?

## C. Kênh bán, đơn sàn, giao hàng

**C1.** Đề xuất: thêm danh mục **Kênh bán hàng** do kế toán khai, mỗi đơn mang mã kênh để báo cáo doanh thu theo kênh.
→ Kênh chỉ cần trên báo cáo bán hàng, hay cần cả trên sổ kế toán?

**C2. Đơn Shopee, TikTok…**
→ (1) Doanh thu ghi theo giá khách trả hay số sàn quyết toán sau phí? (2) Công nợ với sàn hay với khách? (3) Phí sàn, phí vận chuyển, voucher sàn tài trợ ghi lúc nào, vào đâu? Nếu đang có quy trình làm tay thì gửi quy trình đó.

**C3. Đơn giao hàng**
Đề xuất: tiền thu hộ (COD) ghi Nợ 13881, đối tượng là hãng vận chuyển. Phí ship thu của khách là một dòng trên hoá đơn.
→ Phí ship thu của khách ghi doanh thu tài khoản nào? Phí ship TGS trả hãng vận chuyển ghi khoản mục nào?

## D. Khách hàng

**D1.** Báo cáo "theo nhóm khách" cần chia khách lẻ theo tiêu chí nào (độ tuổi bé, khách lấy hoá đơn công ty, khách online…)? Gửi danh sách nhóm là đủ. Hạng thành viên (Vàng / Bạc) tính riêng theo điểm.

**D2.** Quan hệ "cha – con" của khách / NCC nghĩa là gì (chọn được nhiều)?
- (a) Khách buôn dạng chuỗi: công ty mẹ và các điểm nhận hàng, công nợ gộp về mẹ.
- (b) Hãng và NPP: chương trình của hãng trả qua NPP.
- (c) Khách lẻ theo hộ: nhiều SĐT cùng một nhà, gộp điểm.

## E. Bảng giá

**E1.** Đề xuất: bảng giá đặt được ở mọi cấp. Trùng giá thì ưu tiên **kênh > cửa hàng > chi nhánh > miền > công ty**.
→ (1) Thứ tự này đúng không? (2) CTKM "giá cố định" có luôn thắng bảng giá không, kể cả khi bảng giá thấp hơn?

## F. Kiểm soát khi bán

**F1. Quyền thu ngân**
Đề xuất: thu ngân được bỏ CTKM / giảm số quà nhưng có ghi lại và lên báo cáo "quà không phát". Giảm giá tay quá X% hoặc quá Y đồng / đơn thì cần quản lý cửa hàng duyệt.
→ X, Y bằng bao nhiêu? Giảm số quà có bắt nhập lý do không?

**F2. CTKM hết ngân sách**
Đề xuất: hết thì chặn ở đơn tiếp theo. Khi nhiều quầy bán cùng lúc hoặc bán lúc mất mạng có thể **vượt một ít**; phần vượt hiện trên báo cáo, không huỷ đơn đã bán.
→ Chấp nhận không? Ngân sách tính chung cả CTKM hay chia theo từng cửa hàng?

**F3. Tồn âm**
Đề xuất: bình thường thì chặn bán khi thiếu tồn. Đơn bán lúc mất mạng (khách đã cầm hàng) vẫn ghi nhận, gắn cờ "bán âm" để kế toán điều chỉnh.
→ Đồng ý không?

## G. Trả hàng, hoá đơn, bán buôn

**G1. Trả một phần đơn có khuyến mại** (ví dụ mua 2 tặng 1, khách trả 1)
Đề xuất: khách trả lại quà; không trả quà thì trừ vào tiền hoàn. Voucher đã dùng không hoàn.
→ Đồng ý không? Trừ tiền quà theo giá vốn hay giá bán?

**G2. Trả hàng ở cửa hàng khác cửa hàng đã bán**
→ (1) Giảm doanh thu và tiền hoàn ghi ở cửa hàng nhận trả hay cửa hàng bán gốc? (2) Nếu ghi ở cửa hàng gốc thì hàng về kho cửa hàng nhận trả qua phiếu nội bộ nào? (3) Cho / không cho trả khác cửa hàng đặt theo toàn công ty, chi nhánh hay từng cửa hàng?

**G3. Khách quét QR trên bill để lấy hoá đơn sau**
- (a) Phát hành hoá đơn ngay lúc bán; khách quét QR điền MST thì lập hoá đơn thay thế.
- (b) Cuối ngày mới phát hành; trong ngày khách quét thì phát hành theo thông tin khách điền.
→ Chọn (a) hay (b)? Qua ngày khách mới quét thì có lập không?

**G4. Bán buôn**
Đề xuất: chỉ bán cho khách nhóm KH-BUON, theo bảng giá buôn. Vượt hạn mức nợ thì phải có quản lý chi nhánh duyệt.
→ Bán buôn có bảng giá riêng không? Ai được lập đơn buôn, ai được duyệt vượt hạn mức?

## H. Báo cáo

**H1.** Xin gửi trước mẫu 5 báo cáo: quyết toán quà theo khách; nợ quà; chi phí từng CTKM so với ngân sách; điểm và voucher; cảnh báo cửa hàng bất thường.
Với báo cáo cảnh báo, cần anh chị đặt ngưỡng: doanh thu giảm bao nhiêu % (so với kỳ nào), tồn quá bao nhiêu ngày bán, bao nhiêu ngày không bán thì là hàng chậm.

**H2.** Danh mục ngành hàng có mã thử và mã trùng (ví dụ "BỈM/ TÃ" mã 11 và "Bỉm/tã" mã 1683; mã 1509, 1511, 1512, 1515 là mã thử). → Xoá hoặc gộp mã nào? Cần dọn trước khi chạy báo cáo, nếu không số liệu bị tách đôi.

---

Các câu đã gửi trước và đang chờ trả lời (số hoá đơn, thuế, giá trị 1 điểm, hạn điểm…) không nhắc lại ở đây.
