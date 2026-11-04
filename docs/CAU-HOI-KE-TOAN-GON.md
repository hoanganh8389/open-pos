# Câu hỏi nghiệp vụ cho phòng kế toán — Bán hàng và khuyến mại

Gửi: phòng kế toán TGS. Từ: Hoàng Võ (đội POS). Ngày 04/11/2026.

Em chào anh chị. Bên em đang làm phần mềm bán hàng mới, có mấy chỗ cần anh chị chốt giúp cách ghi sổ. Câu nào bên em cũng có đề xuất sẵn rồi. Anh chị thấy ổn thì chỉ cần nhắn "A1 đồng ý" là được. Chỗ nào đã có quy định hay mẫu sẵn thì anh chị gửi lại cho em là đủ.

Mấy câu em hỏi trước đây (số hoá đơn, thuế, giá trị 1 điểm, hạn điểm…) em không nhắc lại ở đây.

---

## A. Hạch toán khuyến mại

**A1. Theo dõi chi phí từng chương trình khuyến mại**
Em muốn mỗi chương trình là một mã Vụ việc. Tiền giảm, quà, voucher của chương trình nào thì đều gắn mã vụ việc đó. Như vậy cuối kỳ xem được chương trình nào tốn bao nhiêu, so với ngân sách luôn.
Anh chị thấy dùng Vụ việc được không, hay anh chị muốn theo dõi kiểu khác?

**A2. Ai chịu chi phí khuyến mại**
Lúc tạo chương trình, em cho chọn TGS chịu (khoản mục CPKM) hay hãng / NPP tài trợ (khoản mục CTCS, kèm mã NCC). Nếu hãng tài trợ thì phần mềm xuất bảng kê để anh chị ghi phải thu NCC.
Em hỏi thêm hai ý:
- Một chương trình có trường hợp chia tỉ lệ không, kiểu hãng chịu 50%, TGS chịu 50%?
- Chọn CPKM01 hay CPKM02 (hàng chiến lược hay không) thì xét theo hàng khách mua, đúng không anh chị?

**A3. Quà tặng kèm hoá đơn**
Hiện quà đang vào giá vốn 6323 hoặc 6321 tuỳ mặt hàng quà. Nên kiểu "mua 2 tặng 1" cùng mã sữa thì hộp tặng bị lẫn vào giá vốn hàng bán.
Em đề xuất mọi quà đều ghi vào 64184, theo giá vốn, có khoản mục CPKM và mã vụ việc của chương trình.
Anh chị muốn giữ như hiện nay hay đổi? Và tính theo giá vốn hay giá bán?

**A4. Voucher đổi điểm**
Khi khách dùng voucher đổi từ điểm, có hai cách ghi:
- Coi như khách thanh toán, giống voucher giấy 20K / 37K: hoá đơn vẫn đủ giá, voucher vào 3387 rồi kết chuyển 641.
- Coi như chiết khấu trên hoá đơn: giảm luôn doanh thu và thuế.

Anh chị chọn cách nào? Thêm nữa, chi phí chương trình thành viên (quà đổi điểm, voucher) thì ghi khoản mục nào? Em chưa thấy khoản mục riêng. Có cần thêm "CPKM03 – Chương trình thành viên" không ạ?

## B. Quà và kho

**B1.** Em định cho quà xuất cùng kho với hàng bán của cửa hàng luôn. Như vậy có đúng không anh chị?

**B2. Nợ quà**
Trường hợp cửa hàng hết quà, hẹn khách hôm khác qua lấy: em cho vẫn bán bình thường và lập một phiếu nợ quà để theo dõi. Phiếu này chưa ghi sổ. Đến lúc giao bù mới xuất kho và ghi giá vốn.
Em cần anh chị chốt:
- Có phải ghi chi phí quà ngay lúc bán không?
- Khách qua cửa hàng khác lấy quà được không?
- Để lâu mà khách chưa lấy thì xử lý sao: đổi quà khác, quy ra tiền, hay huỷ?

**B3.** Trong yêu cầu có ghi "khai báo khuyến mại cho kho". Ý này là chương trình chỉ áp cho hàng ở một kho riêng (ví dụ thanh lý hàng cận date)? Hay là áp theo từng cửa hàng? Áp theo cửa hàng thì phần mềm đã làm được rồi.

## C. Kênh bán, đơn sàn, giao hàng

**C1.** Em muốn thêm danh mục "Kênh bán hàng" để anh chị tự khai. Mỗi đơn sẽ gắn kênh, để xem doanh thu theo kênh.
Kênh này chỉ cần lên báo cáo bán hàng thôi, hay phải lên cả sổ kế toán?

**C2. Đơn Shopee, TikTok…**
Phần này em chưa nắm, nhờ anh chị chỉ giúp:
- Doanh thu ghi theo giá khách trả, hay theo số tiền sàn quyết toán sau khi trừ phí?
- Công nợ ghi với sàn hay với khách?
- Phí sàn, phí vận chuyển, voucher sàn tài trợ thì ghi lúc nào, vào đâu?

Nếu đang có quy trình làm tay thì anh chị gửi em, em làm theo đúng như vậy.

**C3. Đơn giao hàng**
Tiền thu hộ (COD) em định ghi Nợ 13881, đối tượng là hãng vận chuyển. Phí ship thu của khách thì để thành một dòng trên hoá đơn.
Em hỏi thêm: phí ship thu của khách ghi doanh thu tài khoản nào? Còn phí ship TGS trả cho hãng vận chuyển thì ghi khoản mục nào?

## D. Khách hàng

**D1.** Báo cáo theo nhóm khách thì anh chị muốn chia khách lẻ ra sao? Ví dụ theo độ tuổi của bé, khách lấy hoá đơn công ty, khách online… Anh chị gửi em danh sách nhóm là được. Hạng thành viên (Vàng, Bạc…) thì em tính riêng theo điểm.

**D2.** Trong yêu cầu có nói khách và NCC có quan hệ "cha – con". Ý là trường hợp nào (có thể nhiều trường hợp)?
- Khách buôn dạng chuỗi: một công ty mẹ có nhiều điểm nhận hàng, công nợ gộp về công ty mẹ.
- Hãng và nhà phân phối: chương trình của hãng trả qua NPP.
- Khách lẻ theo hộ: nhiều số điện thoại cùng một nhà, gộp điểm chung.

## E. Bảng giá

**E1.** Em định cho đặt bảng giá ở mọi cấp. Nếu một mã có giá ở nhiều cấp thì lấy theo thứ tự: kênh, rồi cửa hàng, rồi chi nhánh, rồi miền, cuối cùng là công ty.
Thứ tự này đúng chưa anh chị? Và chương trình khuyến mại kiểu "giá cố định" có luôn được ưu tiên hơn bảng giá không, kể cả khi bảng giá đang thấp hơn?

## F. Kiểm soát khi bán

**F1. Quyền của thu ngân**
Em cho thu ngân bỏ khuyến mại hoặc giảm số quà, nhưng phần mềm ghi lại hết và đưa lên báo cáo "quà không phát". Còn giảm giá tay quá X% hoặc quá Y đồng một đơn thì phải có quản lý cửa hàng duyệt.
Anh chị cho em con số X, Y. Và khi giảm số quà có bắt thu ngân ghi lý do không?

**F2. Khuyến mại hết ngân sách**
Hết ngân sách thì đơn sau em chặn, không cho áp nữa. Có điều, lúc nhiều quầy bán cùng lúc hoặc lúc mất mạng thì có thể lố một chút. Phần lố em cho hiện trên báo cáo, không huỷ đơn đã bán.
Anh chị chấp nhận được không? Ngân sách thì tính chung cả chương trình, hay chia riêng từng cửa hàng?

**F3. Bán âm kho**
Bình thường thiếu hàng thì em chặn không cho bán. Riêng đơn bán lúc mất mạng, khách đã cầm hàng về rồi, thì em vẫn ghi nhận và đánh dấu "bán âm" để anh chị điều chỉnh sau.
Anh chị thấy được không?

## G. Trả hàng, hoá đơn, bán buôn

**G1. Trả một phần đơn có khuyến mại**
Ví dụ khách mua 2 tặng 1, sau đó trả lại 1 hộp. Lúc này khách không còn đủ điều kiện nhận quà nữa, nên phải trả lại quà. Không trả quà thì trừ vào tiền hoàn. Voucher đã dùng trong đơn thì không hoàn.
Anh chị đồng ý không? Nếu trừ tiền quà thì tính theo giá vốn hay giá bán?

**G2. Trả hàng ở cửa hàng khác**
Khách mua ở cửa hàng A nhưng mang qua cửa hàng B trả:
- Giảm doanh thu và tiền hoàn ghi cho cửa hàng nào, A hay B?
- Nếu ghi cho A thì hàng nhập về kho B bằng phiếu nội bộ nào?
- Việc cho hay không cho trả ở cửa hàng khác thì cài chung toàn công ty, theo chi nhánh, hay theo từng cửa hàng?

**G3. Khách quét QR trên bill để lấy hoá đơn sau**
Có hai cách:
- Phát hành hoá đơn ngay lúc bán. Sau đó khách quét QR điền mã số thuế thì lập hoá đơn thay thế.
- Đợi cuối ngày mới phát hành. Trong ngày khách quét thì phát hành luôn theo thông tin khách điền.

Anh chị chọn cách nào? Qua ngày rồi khách mới quét thì còn lập hoá đơn cho khách không?

**G4. Bán buôn**
Em định chỉ cho bán buôn với khách thuộc nhóm KH-BUON, theo bảng giá buôn. Khách vượt hạn mức nợ thì phải có quản lý chi nhánh duyệt mới bán được.
Bán buôn có bảng giá riêng không anh chị? Ai được lập đơn buôn, ai được duyệt khi vượt hạn mức?

## H. Báo cáo

**H1.** Anh chị gửi trước giúp em mẫu của 5 báo cáo: quyết toán quà theo khách, nợ quà, chi phí từng chương trình so với ngân sách, điểm và voucher, cảnh báo cửa hàng bất thường.
Riêng báo cáo cảnh báo thì cần anh chị cho ngưỡng: doanh thu giảm bao nhiêu % (so với tháng trước hay cùng kỳ năm trước), tồn bao nhiêu ngày bán là cao, bao nhiêu ngày không bán là hàng chậm.

**H2.** Danh mục ngành hàng đang có mã thử và mã trùng. Ví dụ "BỈM/ TÃ" mã 11 và "Bỉm/tã" mã 1683 trùng nhau; còn các mã 1509, 1511, 1512, 1515 là mã thử. Anh chị cho em biết xoá hay gộp mã nào nhé. Phải dọn trước khi chạy báo cáo, không thì số liệu bị tách làm đôi.

---

Em cảm ơn anh chị. Bản chi tiết hơn, có số liệu danh mục đi kèm, em để ở file `CAU-HOI-KE-TOAN-BANHANG-CTKM.md` nếu anh chị cần xem thêm.
