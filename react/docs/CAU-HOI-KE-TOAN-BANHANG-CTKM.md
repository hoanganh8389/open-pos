# Câu hỏi cho phòng kế toán — Bán hàng, CTKM, điểm, voucher

Gửi: phòng kế toán, quản lý TGS. Từ: đội POS (Hoàng Võ). Ngày 03/11/2026.

Đội POS đã đọc:
- file yêu cầu ERP (bản 14/01/2026 và bản đánh giá 02/11/2026, tab Banhang-CTKM, Muahang-Kho, TaiChinh-KeToan);
- **bộ danh mục gốc** trên phần mềm kế toán (lập từ danh mục công ty ngày 14/10/2026): khoản mục, lý do, nhóm hạch toán, hình thức thanh toán, kho, phân loại hàng, nhóm đối tượng, bảng giá.

Mỗi câu dưới đây ghi những gì đội đã thấy trong danh mục, phương án đội đề xuất, rồi điều cần anh chị chốt. Đồng ý với đề xuất thì chỉ cần trả lời "A1: đồng ý". Câu nào đã có quy định hoặc mẫu sẵn thì gửi lại quy định / mẫu đó là đủ.

**Không hỏi lại** các câu đã gửi trước, vẫn đang chờ trả lời:
- 6 câu ánh xạ đơn bán sang chứng từ: số hoá đơn, KCT / 0%, mã đối tượng, chiết khấu trước thuế, nguồn `pos`, làm tròn thuế.
- 4 câu điểm thành viên: giá trị 1 điểm, hạn điểm, trả hàng trừ điểm, phương án định khoản.

Câu A4 dưới đây chỉ nói rõ thêm phần voucher trong câu định khoản điểm.

**Họp 04/11/2026:** đã trả lời A4, D2; một phần A2, A3, C1, C2, C3, D1, F1, G1, G2; H1 chuyển bên kế toán; còn lại chưa chốt. Chi tiết ở dòng "Họp 04/11" dưới mỗi câu; bản tóm ở `CAU-HOI-KE-TOAN-GON.md`.

| Nhóm | Câu | Đang chặn việc gì |
|---|---|---|
| A. Hạch toán khuyến mại | A1–A4 | Chứng từ có mã CTKM; báo cáo chi phí từng CTKM |
| B. Quà, kho | B1–B3 | Xuất quà, nợ quà, CTKM theo kho |
| C. Kênh, online, giao hàng | C1–C3 | Danh mục kênh, đơn sàn, đơn giao hàng |
| D. Khách hàng | D1–D2 | Báo cáo theo nhóm khách, quan hệ cha – con |
| E. Bảng giá | E1 | Bảng giá vùng / kênh |
| F. Kiểm soát khi bán | F1–F3 | Quyền thu ngân, hạn mức CTKM, tồn âm |
| G. Trả hàng, hoá đơn, bán buôn | G1–G4 | Màn trả hàng, QR lấy hoá đơn, bán buôn |
| H. Báo cáo | H1–H2 | Mọi báo cáo phân tích |

---

## A. Hạch toán khuyến mại (DM-010, DM-011, DM-012)

### A1. Mã CTKM ghi vào chứng từ bằng chiều nào?
- ⬜ **Họp 04/11 — Chưa chốt.** Họp chưa nói chiều nào (Vụ việc hay khác). Chỉ chốt yêu cầu: báo cáo đánh giá từng chương trình phải rất chi tiết (doanh thu, giá vốn, lãi gộp, chi phí quà) → vẫn cần mã CTKM trên từng dòng chứng từ.
- **Đã thấy:** khoản mục có cây `CPKM` (TGS tự chi) và `CTCS` (chương trình của hãng), nhưng đó là **loại** chi phí, không phải từng chương trình. Vụ việc và Dự án đang trống.
- **Đề xuất:**
  - Mỗi CTKM là một mã **Vụ việc**, sinh tự động khi CTKM được duyệt.
  - Mọi dòng chứng từ do CTKM sinh ra mang cả mã vụ việc lẫn khoản mục: tiền giảm trên hoá đơn, giá vốn quà, voucher.
  - Từ đó báo cáo được chi phí theo từng CTKM, so được với ngân sách.
- **Cần chốt:** đồng ý dùng Vụ việc không, hay anh chị muốn dùng chiều khác?

### A2. CTKM do ai chịu chi phí?
- ◐ **Họp 04/11 — Một phần.** Báo cáo chương trình phải tách chi phí quà thành: quà bằng hàng, quà tặng, quà nhãn hàng tài trợ, chi phí TGS tự bỏ → phải khai nguồn chi phí khi tạo CTKM (đúng đề xuất). Còn: chia tỉ lệ hãng / TGS; CPKM01/02 xét theo hàng mua.
- **Đã thấy:** `CPKM01` / `CPKM02` tách hàng chiến lược với hàng khác. `CTCS02.01` / `02.02` là NPP hỗ trợ trên đơn bằng tiền / bằng hàng. Ngành hàng có "Hàng chiến lược nhập khẩu" (mã 2) và "Hàng chiến lược trong nước" (mã 640).
- **Đề xuất:**
  - Khi khai CTKM thì chọn nguồn chi phí: **TGS chịu** (khoản mục `CPKM0x`) hoặc **hãng / NPP tài trợ** (khoản mục `CTCS0x` kèm mã NCC). Hãng tài trợ thì POS xuất bảng kê theo NCC để kế toán ghi phải thu NCC.
  - Chọn `CPKM01` hay `CPKM02` theo ngành của **hàng mua**, không theo hàng quà.
- **Cần chốt:**
  1. Một CTKM có chia tỉ lệ được không (ví dụ hãng 50%, TGS 50%)?
  2. Hàng chiến lược xét theo hàng mua có đúng không?
  3. Chương trình của hãng có cần gắn với chương trình CK NCC bên Mua hàng (DM-010 tab Muahang-Kho) để đối chiếu số phải thu không?

### A3. Quà tặng kèm hoá đơn ghi giá vốn vào đâu, theo giá nào?
- ◐ **Họp 04/11 — Một phần.** Chỉ biết: xuất tặng hàng có hoá đơn có giá thì hiện đang áp doanh thu = giá vốn (tránh lệch do thời điểm chạy giá vốn). Còn: quà kèm hoá đơn ghi 64184 hay giữ như cũ; giá vốn hay giá bán. Hướng chung: định khoản ngầm định theo màn, kế toán cấu hình, không dựa "lý do" của HTsoft.
- **Đã thấy:** lý do `XBA` (xuất bán tại cửa hàng) đang **tắt** cờ chuyển giá vốn quà sang chi phí khuyến mại, nên quà đi theo nhóm hạch toán của chính mặt hàng quà:
  - quà có mã riêng (nhóm `NHT02`, 1.697 mã) vào giá vốn **6323**;
  - quà là hàng bán thường, ví dụ "mua 2 tặng 1" cùng mã sữa (nhóm `NHT01`), vào **6321**, lẫn với giá vốn hàng bán.

  Lý do `XTA1.4` (xuất tặng khách – 641) thì ghi 64184 và tính theo **giá bán**.
- **Đề xuất:** mọi dòng quà, kể cả quà là hàng bán thường, ghi giá vốn vào 64184, theo **giá vốn**, có khoản mục `CPKM0x.01` (bằng hàng) hoặc `.02` (bằng vật phẩm), kèm vụ việc của CTKM.
- **Cần chốt:**
  1. Giữ như hiện nay hay đổi theo đề xuất?
  2. Tính theo giá vốn hay giá bán?
  3. Quà là "vật phẩm" (không phải hàng) được nhận biết theo ngành "Quà khuyến mại" (mã 12) hay "Mã Quà Tặng" (mã 963)? Hiện có cả hai.

### A4. Voucher đổi điểm khi khách dùng: thanh toán hay chiết khấu? (nói rõ thêm câu 4 về điểm)
- ✅ **Họp 04/11 — Đã trả lời.** Voucher đổi điểm coi như CTKM: **chiết khấu trên hoá đơn, giảm doanh thu và thuế** (cách b — POS React đang làm đúng). Thêm: voucher có 3 loại theo chương trình: tương đương tiền (trừ thẳng tổng thanh toán, vd voucher 20–50K chương trình Abbott), chỉ trừ cho lần mua sau sản phẩm / nhãn đó, tương đương điểm; dùng được cho một hoặc nhiều đơn, ưu tiên trừ trong ngày; chi tiết gặp chị Thanh Hoa. Còn: khoản mục chi phí chương trình thành viên (CPKM03?).
- **Đã thấy:** đã có hình thức thanh toán `VOUCHER` (Nợ 3387, cuối tháng kết chuyển 64184 hoặc 3341) cho voucher giấy 20K / 37K.
- **Hai cách:**
  - **(a) Thanh toán**, như voucher giấy: hoá đơn ghi đủ giá, thuế tính trên đủ giá; voucher vào 3387 rồi kết chuyển 641.
  - **(b) Chiết khấu** trên hoá đơn: giảm doanh thu và giảm thuế đầu ra. POS mới đang chạy thử theo cách này.

  Voucher của CTKM (mã giảm giá) thì đội hiểu là chiết khấu, giống giảm giá CTKM.
- **Cần chốt:**
  1. Voucher đổi điểm theo cách (a) hay (b)?
  2. Chi phí chương trình thành viên của TGS (quà đổi điểm, voucher) ghi khoản mục nào? Đội không thấy khoản mục riêng: `CTCS06.04` "Khách hàng thân thiết" nằm dưới chương trình của hãng. Có cần thêm `CPKM03` "Chương trình thành viên" không?

## B. Quà, kho

### B1. Quà xuất từ kho nào?
- ⬜ **Họp 04/11 — Chưa chốt.** Chờ buổi riêng với chị Thanh Hoa (phụ trách khuyến mại, vắng buổi 04/11).
- **Đã thấy:**
  - Kho "Khuyến mại" của các chi nhánh (`00-KM`, `01-KM`, `05-KM`…) phần lớn đang ngừng dùng.
  - Cờ "kho khuyến mại" lại đang bật ở 368 kho cửa hàng, ở `00-XL` (kho chờ xử lý) và `08-HH`, `12-HH`, `22-HH` (kho hàng), nên không dùng cờ này làm căn cứ được.
  - 719 / 746 cửa hàng, chi nhánh chỉ có một kho.
- **Đề xuất:** quà xuất cùng kho với hàng bán của cửa hàng.
- **Cần chốt:**
  1. Đề xuất này có đúng không?
  2. Cờ "kho khuyến mại" dùng vào việc gì? Nếu không dùng thì nhờ anh chị dọn lại cho đúng.

### B2. Nợ quà (Report f) — chưa có ở đâu, cần quy tắc để làm
- ⬜ **Họp 04/11 — Chưa chốt.** Chờ buổi riêng với chị Thanh Hoa. Báo cáo nợ quà nằm trong 5 mẫu báo cáo kế toán sẽ gửi (H1).
- **Đề xuất:**
  - Cửa hàng hết quà thì POS vẫn bán và lập **phiếu nợ quà**: khách, CTKM, mã quà, số nợ, đơn gốc.
  - Giao bù thì lập phiếu xuất quà tham chiếu phiếu nợ; **giá vốn ghi lúc giao thực tế**.
  - Nợ chỉ theo dõi trên báo cáo, không ghi sổ.
- **Cần chốt:**
  1. Có cần ghi chi phí quà ngay lúc bán không? Nếu cần thì trích vào tài khoản nào?
  2. Khách nhận bù ở cửa hàng khác được không: bất kỳ cửa hàng nào, hay chỉ cửa hàng cùng chi nhánh?
  3. Quá bao lâu chưa giao thì xử lý thế nào: đổi quà khác, quy ra tiền, hay huỷ nợ?

### B3. "Khai báo CTKM cho kho" nghĩa là gì?
- ⬜ **Họp 04/11 — Chưa chốt.** Chờ buổi riêng với chị Thanh Hoa.
- **Đã thấy:** có kho "Hàng Cận Date – CN Nam Định" và "Kho chờ xử lý" ở chi nhánh, đều đang ngừng dùng. CTKM hiện đã lọc được theo cửa hàng, theo lô và theo HSD.
- **Cần chốt:** "CTKM cho kho" là một trong hai nghĩa nào?
  - **(a)** CTKM chỉ áp cho hàng xuất từ một kho cụ thể, ví dụ bán thanh lý hàng ở kho cận date.
  - **(b)** CTKM theo kho của cửa hàng, tức là theo cửa hàng (đã có).

  Nếu là (a), thì kho đó bán qua cửa hàng nào?

## C. Kênh bán hàng, online, giao hàng (DM-013, POS-001)

### C1. Kênh bán là gì trong sổ sách?
- ◐ **Họp 04/11 — Một phần.** Kênh do kế toán chủ động khai báo (đúng đề xuất). Còn: lấy list giống HTsoft hay tự điền; kênh có cha – con không (Online → Sàn → Shopee); kênh lên sổ hay chỉ báo cáo; CTKM online / offline khác nhau ở đâu.
- **Đã thấy:** chi nhánh `TGSOL` "TGS online" có kho `TGSSHOPEE` (Kho Shopee), và 4 chi nhánh có "Kho Online" (`05-OL`, `08-OL`, `10-OL`, `14-OL`). Như vậy kênh online hiện đang được tách bằng **chi nhánh và kho**.
- **Đề xuất:**
  - Thêm danh mục **Kênh bán hàng** (mã, tên, online / offline, kho xuất mặc định, đối tượng công nợ mặc định) do kế toán khai. Mỗi đơn mang mã kênh.
  - Đơn sàn vẫn ghi ở chi nhánh `TGSOL` và kho của sàn như hiện nay.
  - Kênh ghi thêm vào chứng từ để báo cáo doanh thu theo kênh.
- **Cần chốt:**
  1. Có đúng là mỗi sàn một kho dưới `TGSOL` không?
  2. Đơn online do chi nhánh tự bán thì xuất kho `-OL` của chi nhánh, đúng không?
  3. Kênh có cần là một chiều trên sổ (để lên báo cáo tài chính theo kênh) không, hay chỉ cần trên báo cáo bán hàng?

### C2. Đơn sàn (Shopee, TikTok…) ghi doanh thu và công nợ thế nào?
- ◐ **Họp 04/11 — Một phần.** Đơn livestream / online: đơn gốc đi từ đơn hàng (SO), sinh 2 bản — bản nội bộ (nguyên bản, hạch toán đúng chính sách) và bản thuế (lược mã Z…); bộ phận thuế lọc bỏ đơn sinh từ SO để không trùng. Còn: doanh thu theo giá khách trả hay số sàn quyết toán, công nợ với sàn hay khách, phí sàn.
- **Cần chốt:**
  1. Doanh thu ghi theo giá khách trả trên sàn, hay theo số sàn quyết toán sau khi trừ phí?
  2. Công nợ ghi với sàn (đối tượng là sàn) hay với khách?
  3. Phí sàn, phí vận chuyển, voucher do sàn tài trợ ghi lúc nào, vào tài khoản nào?

  Nếu đang làm tay theo một quy trình có sẵn thì gửi quy trình đó, đội làm theo.

### C3. Đơn giao hàng: phí ship và tiền thu hộ (COD)
- ◐ **Họp 04/11 — Một phần.** Đã có luồng giao hàng: CSKH tạo SO khi khách xác nhận (chưa hạch toán, một phiếu giao gộp được nhiều SO) → mang đi giao: SO thành **phiếu xuất kho** (giảm tồn, ghi giá vốn, chưa doanh thu) → giao xong: thu ngân chuyển thành **phiếu bán** (chỉ ghi doanh thu) → khách trả: chỉ huỷ phiếu xuất. Doanh số tính lương chỉ khi đã thu tiền. Chị Phương nghiên cứu bán thu tiền chậm (tối đa 30 ngày). Còn: TK phí ship thu khách, khoản mục phí ship trả hãng, COD 13881.
- **Đã thấy:** hình thức thanh toán `CPVC-VTPOS` ghi 13881, đối tượng NC200009 (đội hiểu là thu hộ qua hãng vận chuyển).
- **Đề xuất:**
  - Tiền COD dùng hình thức này: Nợ 13881, đối tượng là hãng vận chuyển, tất toán khi hãng chuyển tiền.
  - Phí ship thu của khách là một dòng dịch vụ trên hoá đơn.
- **Cần chốt:**
  1. Đội hiểu `CPVC-VTPOS` như vậy có đúng không?
  2. Phí ship thu của khách ghi doanh thu tài khoản nào?
  3. Phí ship TGS trả hãng vận chuyển ghi chi phí khoản mục nào?

## D. Khách hàng (DM-007, Report b)

### D1. Nhóm / loại khách để làm báo cáo
- ◐ **Họp 04/11 — Một phần.** Nhóm khách quản lý tập trung; chi nhánh có thể chia thêm (khách lẻ, xí nghiệp). Báo cáo lọc nhiều tầng, chọn một / nhiều / tất cả. Còn: danh sách nhóm (chị Phương gửi quy tắc đặt mã đối tượng).
- **Đã thấy:** nhóm đối tượng phía khách chỉ có `KH-LE` (khách lẻ) và `KH-BUON` (khách buôn); cột loại đối tượng đang trống ở mọi bản ghi.
- **Đề xuất:**
  - Thêm nhóm con dưới `KH-LE`, vì cây nhóm đối tượng đã có quan hệ cha – con. Kế toán khai nhóm, POS chỉ chọn.
  - Hạng thành viên (Vàng / Bạc…) **tính từ điểm**, là một chiều riêng, không phải nhóm khách.
- **Cần chốt:** báo cáo "theo nhóm / loại khách" cần chia khách lẻ theo tiêu chí nào? Ví dụ: độ tuổi của bé, khách doanh nghiệp lấy hoá đơn, khách online, hay theo hạng. Gửi danh sách nhóm mong muốn là đủ.

### D2. Quan hệ cha – con của khách và NCC nghĩa là gì?
- ✅ **Họp 04/11 — Đã trả lời.** Cha – con là **luân chuyển nội bộ**: công ty mẹ mua về rồi bán cho chi nhánh con. Một đối tượng có thể vừa là khách vừa là NCC, **dùng một mã** (tích "chuyển thành đối tượng bán"), cha – con hai phía cùng cấu trúc. Khách gồm cả chi nhánh nội bộ, công ty mẹ, NCC mua lại, nhân viên, chủ nhà (~95% là khách lẻ). Danh mục dùng chung nhưng có cờ giới hạn hiển thị theo màn. Mã theo tiền tố như HTsoft (NC2 NCC, NC4 chủ nhà…), chị Phương gửi quy tắc.
- **Đã thấy:** nhóm đối tượng có cha – con, nhưng **đối tượng** chưa có cột cha. Phần đánh giá ghi thiếu ở cả khách (Banhang DM-007) và NCC (Muahang DM-007).
- **Cần chốt** (chọn nghĩa đúng, có thể chọn nhiều):
  - **(a) Khách buôn dạng chuỗi:** công ty mẹ và các điểm nhận hàng. Công nợ, hạn mức gộp về mẹ.
  - **(b) NCC:** hãng và NPP. Chương trình của hãng được trả qua NPP, đối chiếu phải thu theo hãng.
  - **(c) Khách lẻ theo hộ:** mẹ và bé, hoặc nhiều SĐT cùng một hộ. Điểm gộp theo hộ.

  Với nghĩa đã chọn: những gì gộp lên cha (công nợ, hạn mức, điểm, báo cáo)? Có mấy cấp?

## E. Bảng giá (DM-009)

### E1. Bảng giá vùng miền, chi nhánh, kênh
- ⬜ **Họp 04/11 — Chưa chốt.** Chỉ biết thêm: giá theo ĐVT bán không bằng giá ĐVT nhỏ × SL (hộp 10.000đ, lốc 4 bán 39.000đ); giá luôn làm tròn tối thiểu 500đ; sửa tay giá phải phân quyền + lưu vết. Còn: thứ tự ưu tiên bảng giá; CTKM giá cố định có luôn thắng không.
- **Đã thấy:** phần mềm kế toán có 2 cấp: bảng giá công ty và bảng giá gán cho từng chi nhánh.
- **Đề xuất:**
  - Bảng giá gán được cho mọi cấp của cây tổ chức (công ty → miền → chi nhánh → cửa hàng) và cho kênh.
  - Bảng cấp dưới chỉ chứa các mã có giá khác; mã không có thì lấy giá của cấp trên.
  - Trùng giá thì ưu tiên: kênh > cửa hàng > chi nhánh > miền > công ty.
  - Giá theo ĐVT (thùng, lốc) khai riêng từng ĐVT như hiện nay.
- **Cần chốt:**
  1. Thứ tự ưu tiên trên có đúng không?
  2. CTKM loại "giá cố định" có luôn thắng bảng giá không, kể cả khi bảng giá thấp hơn?
  3. "Giá mua" trong yêu cầu này có phải là bảng giá NCC bên Mua hàng (DM-009 Muahang) không, hay là một bảng giá khác?

## F. Kiểm soát khi bán

### F1. Quyền của thu ngân với CTKM
- ◐ **Họp 04/11 — Một phần.** Nguyên tắc chung: mọi thao tác có phân quyền + lưu vết; phê duyệt phải làm được nhiều kiểu (theo tổng, theo dòng, theo kế hoạch / chương trình) và để người dùng cấu hình → X, Y là tham số cấu hình, không cần con số cố định. Còn: giảm số quà có bắt nhập lý do không.
- **Đã thấy:** POS hiện cho thu ngân bỏ chọn CTKM khách đủ điều kiện, hạ số quà (khi quầy không đủ hàng lành) và giảm giá tay.
- **Đề xuất:**
  - Bỏ chọn CTKM và hạ số quà: cho làm, nhưng ghi nhật ký và đưa vào báo cáo "quà không phát".
  - Giảm giá tay vượt X% hoặc vượt Y đồng mỗi đơn: cần quản lý cửa hàng duyệt, theo cây phê duyệt (PD-004).
- **Cần chốt:**
  1. Đồng ý không?
  2. X, Y bằng bao nhiêu?
  3. Hạ số quà có bắt nhập lý do không?

### F2. CTKM chạm hạn mức / ngân sách
- ⬜ **Họp 04/11 — Chưa chốt.** Chờ chị Thanh Hoa.
- **Đề xuất:**
  - Hết hạn mức (quà, hàng, tiền) thì POS **chặn** áp CTKM ở đơn tiếp theo.
  - Khi nhiều quầy bán cùng lúc hoặc có đơn bán lúc mất mạng thì có thể **vượt một ít**. Phần vượt hiện ở báo cáo hạn mức để xử lý, không huỷ đơn đã bán.
- **Cần chốt:**
  1. Chấp nhận vượt một ít như trên không?
  2. Hạn mức tính ở cấp nào khi CTKM chạy nhiều cửa hàng: chung toàn CTKM, chia theo từng cửa hàng, hay cả hai?

### F3. Tồn âm và bán lúc mất mạng
- ⬜ **Họp 04/11 — Chưa chốt.**
- **Đề xuất:**
  - Bán bình thường thì **chặn** khi thiếu tồn.
  - Đơn bán lúc mất mạng (khách đã nhận hàng) khi đồng bộ mà thiếu tồn thì **vẫn nhận**, gắn cờ "bán âm" và đưa vào báo cáo cảnh báo để kế toán điều chỉnh hoặc chuyển kho bù.
  - Phiếu cũ không sửa được sau khi khoá sổ.
- **Cần chốt:**
  1. Đồng ý không?
  2. "Sửa phiếu cũ gây tồn âm" kiểm theo tồn **tại ngày của phiếu** hay theo tồn hiện tại?

## G. Trả hàng, hoá đơn, bán buôn

### G1. Khách trả một phần hàng của đơn có khuyến mại
- ◐ **Họp 04/11 — Một phần.** Nguyên tắc: không nhận trả, ngoại lệ (lỗi NSX…) vẫn có; **trả hàng chính thì quà phải trả theo**; đổi hàng phải bằng hoặc cao hơn giá trị, trường hợp đặc biệt vẫn trả tiền; linh động trong hạn trả. Hạn đổi trả hiện 3 ngày, là **tham số**; quá hạn shop không làm được, chuyển duyệt bộ phận kinh doanh, lưu vết. Còn: khách không trả quà thì trừ tiền theo giá vốn hay giá bán; voucher đã dùng có hoàn không.
- **Ví dụ:** "mua 2 tặng 1", khách trả 1 hộp → không còn đủ điều kiện nhận quà.
- **Đề xuất:**
  - Tính lại CTKM trên phần hàng khách giữ.
  - Quà đã nhận phải trả lại; khách không trả quà thì trừ vào tiền hoàn. Trừ theo giá nào: giá vốn hay giá bán?
  - Voucher đã dùng trong đơn không hoàn lại.
- **Cần chốt:** đồng ý không, và trừ tiền quà theo giá nào?

### G2. Đổi trả khác cửa hàng (POS-003e)
- ◐ **Họp 04/11 — Một phần.** Chặn theo **mã số thuế**: được trả ở shop khác **cùng MST** (vd cùng tỉnh Phú Thọ), không trả chéo sang MST khác. Còn: giảm doanh thu ghi ở shop nhận trả hay shop bán gốc; phiếu nội bộ chuyển hàng.
- **Cần chốt:**
  1. Doanh thu giảm và tiền hoàn ghi ở **cửa hàng nhận trả** hay ở **cửa hàng bán gốc**?
  2. Nếu ghi ở cửa hàng bán gốc thì hàng nhập kho cửa hàng nhận trả qua phiếu nội bộ nào (lý do `XCN` / `NCN`)?
  3. Cấu hình "cho / không cho trả khác cửa hàng" đặt theo cấp nào: toàn công ty, chi nhánh hay cửa hàng?

### G3. QR lấy hoá đơn trên bill (POS-002e)
- ⬜ **Họp 04/11 — Chưa chốt.**
- **Đã thấy:** sau khi chốt đơn, nhân viên ở quầy bấm gửi thuế. Hoá đơn được phát hành ngầm ngay lúc đó, hoặc nhân viên để gửi sau. Bill in dòng "Phiếu bán hàng có giá trị xuất hóa đơn trong ngày".
- **Hai cách** cho đơn khách không lấy hoá đơn tại quầy:
  - **(a)** Vẫn phát hành ngay (người mua không lấy hoá đơn). Sau đó khách quét QR điền MST thì lập **hoá đơn thay thế**.
  - **(b)** Để đến **cuối ngày** mới phát hành. Trong ngày khách quét QR thì phát hành thẳng theo thông tin khách điền, không phải thay thế.
- **Cần chốt:**
  1. Chọn cách nào?
  2. Hết ngày khách mới quét thì từ chối, hay vẫn lập thay thế?

### G4. Bán buôn khác bán lẻ ở đâu (SO-002)
- ⬜ **Họp 04/11 — Chưa chốt.** Biên bản chỉ nhắc lại yêu cầu "như bán lẻ nhưng có phân quyền"; phê duyệt vượt hạn mức làm nhiều kiểu, cấu hình được. Còn: bảng giá buôn riêng; ai lập, ai duyệt; khách buôn là ai.
- **Đã thấy:** đối tượng khách buôn (`KH-BUON`, 2.242 đối tượng) đã có hạn mức nợ, số ngày nợ, số chứng từ nợ tối đa. CTKM đã có cờ "Bán buôn" nhưng POS chưa dùng.
- **Đề xuất:**
  - Bán buôn chỉ bán cho đối tượng nhóm `KH-BUON`, theo bảng giá buôn, với CTKM có cờ "Bán buôn".
  - Vượt hạn mức nợ hoặc số chứng từ nợ thì chặn; quản lý chi nhánh duyệt mới được bán.
- **Cần chốt:**
  1. "Có chức năng phân quyền" là ai được lập hoá đơn bán buôn, ai được duyệt vượt hạn mức, hay cả hai?
  2. Bán buôn có dùng bảng giá buôn riêng không?

## H. Báo cáo

### H1. Mẫu biểu và ngưỡng cảnh báo
- ↪ **Họp 04/11 — Chuyển bên kế toán.** Kế toán lọc và tổng hợp mẫu, bổ sung sau khi chị Lan Anh tổng hợp mẫu báo cáo bắt buộc; chị Phương + chị Thanh Hoa gửi báo cáo bán hàng, khuyến mại. Ngưỡng cảnh báo chưa có. Báo cáo lọc nhiều tầng (chi nhánh → shop, nhãn → nhóm hàng, nhóm khách, MST cũ / mới), chọn một / nhiều / tất cả.
- File yêu cầu ghi "Các mẫu biểu TGS sẽ gửi lại". Để làm đúng ngay từ đầu, đội xin trước 5 mẫu:
  1. Quyết toán quà theo khách, theo từng lần nhận.
  2. Nợ quà.
  3. Chi phí từng CTKM so với ngân sách.
  4. Điểm, voucher (phát hành / dùng / hết hạn).
  5. Cảnh báo cửa hàng bất thường.
- **Ngưỡng "bất thường"** chỉ anh chị đặt được:
  - doanh thu giảm bao nhiêu %, so với kỳ nào (tháng trước? cùng kỳ năm trước?);
  - "tồn cao" là quá bao nhiêu ngày bán;
  - "hàng chậm bán" là bao nhiêu ngày không bán;
  - "chi phí phát sinh cao" so với định mức chi phí đang khai trên phần mềm kế toán, hay ngưỡng khác?

### H2. Phân tích theo nhóm / ngành / nhãn / loại hàng
- ⬜ **Họp 04/11 — Chưa chốt.** Liên quan: bỏ mã ký tự K / M / Q, làm mã cha – con / tổ hợp; chị Hoa gửi lại quy chế mã hàng, đội đưa phương án Excel để duyệt.
- **Đã thấy:** cây phân loại hàng là **Ngành → Nhãn → Nhóm**. Vì vậy cùng một nhóm như "Bỉm / tã dán trẻ em" lặp lại dưới từng nhãn với mã khác nhau (Angel `973`, Bobby `404`, Goon `407`…). Muốn báo cáo "toàn bộ tã dán" của mọi nhãn thì phải có một chiều nhóm **độc lập với nhãn**.
- **Cần chốt:**
  1. "Loại hàng" trong yêu cầu có phải là chiều này không, hay là nhóm hạch toán (hàng hoá / quà KM / CCDC)? Nếu là chiều mới thì gửi danh sách loại.
  2. Ngành hàng đang có mã thử và mã trùng: `1515` "aaaaaeebbbb", `1511` "mã nhóm hàng 1", `1512` "re", `1509` "à r"; "BỈM/ TÃ" `11` và "Bỉm/tã" `1683`; "Ngũ cốc, bột DD…" `8` và `1490`. Xoá hay gộp mã nào? Cần làm trước khi chạy báo cáo, nếu không số liệu sẽ bị tách đôi.
