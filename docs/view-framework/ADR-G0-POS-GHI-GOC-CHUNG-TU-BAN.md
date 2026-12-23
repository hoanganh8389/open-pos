# ADR G0 — POS ghi gốc chứng từ bán, kế toán nhận qua outbox

| | |
|---|---|
| Trạng thái | **Chờ anh Hoàng ký** |
| Ngày | 23/12/2026 |
| Người quyết | Võ Hoàng (chủ open-pos) |
| Báo trước khi làm G5 | Chu Hoàng Anh (chủ lõi open-silk) |
| Thay | D1, D2, D17 (và phần "server" của D14, phần khách của D2/Q17) trong `docs/ke-hoach-react-api/00-README.md:38-54` |
| Kế hoạch đi kèm | [KE-HOACH-DOC-LAP-KE-TOAN.md](KE-HOACH-DOC-LAP-KE-TOAN.md) |

## 1. Bối cảnh

Ngày 27–30/10 đã chốt:

- **D1:** nghiệp vụ POS là module `pos` trong API kế toán; chốt đơn và sinh chứng từ kế toán trong cùng một transaction PostgreSQL.
- **D2:** đơn bán, hoàn/đổi, thu/chi gắn đơn, ca, số phiếu, hoá đơn điện tử… lưu ở PG kế toán.
- **D17:** PG là nguồn gốc; `local_ledger*` ở WordPress chỉ là **bản sao một chiều** PG → MySQL.

Hệ quả hôm nay: quầy bán cần kế toán sống để đăng nhập, khởi động, tạo đơn, cấp số, mở/chốt ca, hoàn/đổi, tạo khách. Kế toán chết thì chỉ còn chế độ dự phòng hẹp (D20). Kế toán bị chiếm quyền thì có thể ghi đè hoặc xoá mềm chứng từ bán trong `local_ledger` của shop qua `ketoan-events` / `ledger-mirror` (chỉ cần khoá HMAC).

Yêu cầu của anh Hoàng (23/12): **dù kế toán bị hack, sập hay mất mạng thì vẫn bán hàng độc lập**, và sau này làm được app cài máy tính. Điều đó không làm được khi nơi ghi gốc là kế toán. Vì vậy đảo D1/D2/D17.

## 2. Quyết định

1. **POS (WordPress của từng shop) là nơi ghi gốc chứng từ bán**: đơn bán, hoàn, đổi, thu tiền tại quầy, ca, quỹ két, số phiếu. Ghi trong `local_ledger*` và bảng của tgs_pos, một giao dịch MySQL, kèm dòng outbox.
2. **Kế toán nhận qua outbox** (bước 1: `POST /m/pos/orders` với `offlineCreatedAt`; bước 2: `sync/inbound` của lõi khi được bật). Kế toán chỉ trả **biên nhận**.
3. **Kế toán vẫn là nơi duy nhất ghi sổ cái** (Accounting Kernel). POS không định khoản.
4. **Danh mục, giá, thuế, khuyến mãi vẫn do kế toán khai** và kéo về qua bridge → tsm, qua cổng kiểm (giữ D10, D13, D19; "mọi cài đặt ở open-ketoan").
5. **WP kiểm lại mọi đơn** bằng luật PHP chép từ `pos-core` TS; bộ ~1.000 giỏ mẫu chạy trên cả hai, lệch 1 đồng là chặn (sửa phần "server" của D14; phần "định nghĩa KM kéo về, engine TS tính tại máy" của D14 giữ nguyên).
6. **Khách** tạo ở WP (mã = SĐT), đẩy kế toán qua outbox, kế toán gộp theo SĐT (thay phần khách của D2/Q17).
7. **Voucher và điểm** giữ ở kế toán, chỉ dùng khi kế toán trả lời được; điểm của đơn bán lúc kế toán sập được cộng khi đơn tới kế toán. Module của Khánh.
8. Site **chưa từng** nối kế toán không bán được khi công tắc "Bắt buộc nối kế toán mới cho bán" bật (mặc định bật cho TGS). Site đã nối thì kế toán sập không bao giờ chặn bán.

G1–G4 trong kế hoạch không đổi nơi ghi gốc nên làm được trước khi ADR được ký. G5 trở đi chỉ làm sau khi ADR được ký và đã báo anh Hoàng Anh.

## 3. Hệ quả

**Được:**

- Quầy bán đủ nghiệp vụ hằng ngày khi kế toán sập, bị hack hay mất mạng (trừ voucher/điểm).
- Kế toán bị chiếm quyền không sửa được sổ bán của shop.
- Có đường làm app máy tính: cùng hợp đồng POS Local API, sổ ở SQLite tại máy.

**Phải trả:**

- Hai bản luật tính tiền (TS ở máy, PHP ở WP) phải giữ khớp bằng bộ giỏ mẫu.
- Kế toán thấy đơn trễ (theo nhịp outbox), không còn "cùng transaction" như D1. Báo cáo kế toán theo ngày phải chờ outbox về 0.
- WP chịu tải ghi đơn và khoá tồn theo SKU.
- Cần đối soát hằng đêm hai chiều WP ↔ kế toán, chạy từ ngày đầu.
- Kế toán phải có dãy số riêng và màn bán thay khi `/pos/` không mở được (việc ở open-ketoan).
- Luật hoá đơn 01/12 cần một ngoại lệ có ghi lại khi mất internet (§6).

## 4. Luật ranh giới tin cậy

1. Mọi dữ liệu kéo từ kế toán/bridge qua kiểm schema và kiểm hợp lý (giá ≥ 0, thuế trong tập cho phép, số mã đổi một lần dưới ngưỡng, giá đổi quá biên độ vào hàng chờ duyệt). Không đạt thì giữ bản cũ và báo.
2. Kế toán **không** được tạo, sửa, xoá chứng từ mang số dãy POS. Sự kiện kế toán gửi về cho chứng từ POS chỉ cập nhật meta biên nhận (`ketoan_status`, `ketoan_receipt`).
3. Chứng từ có `origin = ketoan` (bán thay, dãy KT) được kéo về nhưng:
   - chỉ nhận số dãy KT đúng chi nhánh
   - khoá chống trùng bằng UUID đơn + `Idempotency-Key`
   - không bao giờ đụng chứng từ dãy POS
   - đơn ngoài khoảng POS được ghi nhận là sập, hoặc tổng/số dòng bất thường, vào hàng "chờ xem" trước khi trừ tồn
4. Máy bán không tin phản hồi chưa qua kiểm schema (zod) trước khi dùng hay lưu cache.
5. Dấu "site đã từng nối kế toán" chỉ WP ghi, không tự xoá, kế toán không có đường xoá.
6. Hai công tắc vận hành (`tgs_pos_require_ketoan`, `tgs_pos_source_mode`) nằm ở WP, chỉ quản trị mạng đổi. Đây là ngoại lệ có chủ đích của luật "mọi cài đặt ở open-ketoan", vì chúng phải dùng được đúng lúc không có hoặc mất kế toán.

## 5. Không gian số

| Loại | Dãy POS (WP cấp) | Dãy kế toán bán thay | Ghi chú |
|---|---|---|---|
| Bán | ví dụ `CN01BT000123` | ví dụ `CN01KT000123` | Ví dụ do anh Hoàng đưa |
| Hoàn, đổi, thu | theo `codeFormat` hiện có | tiền tố riêng của kế toán | **Chốt tiền tố thật khi làm G5/G6b** |

- WP có bộ đếm theo shop, cấp dải cho từng máy (có hạn). Hết dải khi mất mạng thì dùng mã tạm `DP…` như NT-BH-077.
- WP từ chối ghi đơn POS mang tiền tố dãy kế toán; kế toán từ chối cấp số dãy POS.
- Kế toán nhận số của POS, không cấp lại.
- Đối soát hằng đêm báo số bỏ trống, số trùng, đơn thiếu ở một phía.

## 6. Chính sách hoá đơn điện tử

| Tình huống | Xử lý |
|---|---|
| Có internet | Phát hành ngay tại quầy (luật 01/12 giữ nguyên) |
| Mất internet | Vẫn bán; hoá đơn vào hàng chờ (trên máy hoặc ở WP); bill in "Hoá đơn sẽ phát hành sau" |
| Có lại trong cùng ngày bán | Tự phát hành, giữ ngày bán, ghi nhật ký ngoại lệ |
| Qua mốc cuối ngày | Chuyển "Hàng chờ hoá đơn — kế toán"; kế toán phát hành tay, bắt buộc lý do, nhật ký người/giờ/lý do |

**Cần hỏi kế toán trưởng:** cách ghi ngày lập hoá đơn khi phát hành sang ngày sau cho đúng quy định. Chưa có câu trả lời thì hàng chờ kế toán không tự điền ngày.

Đây là **ngoại lệ có ghi lại** của luật "phát hành ngay tại quầy, không hoãn" (01/12), chỉ áp dụng khi mất internet.

## 7. Quay về

- Công tắc theo shop `tgs_pos_source_mode`: `local` → `ketoan` là màn bán đi đường cũ ngay. Chứng từ đã ghi ở WP vẫn đi outbox; không xoá, không ghi lại.
- Mỗi giai đoạn có công tắc riêng (bảng §5 kế hoạch).
- Đường cũ (`ketoan`) không xoá trước khi chạy thật ổn ≥ 2 tuần và đối soát hằng đêm khớp liên tục.
- Không có shop thử (Q11): thử local/UAT theo §9 kế hoạch, đạt hết mới chạy thật.

## 8. Liên quan với luật hiện có

| Luật | Quan hệ |
|---|---|
| LUAT-TOI-THUONG P-0 ý 4 (phụ thuộc một chiều) | Khớp: POS không gọi kế toán trên đường bán. Tắt công tắc bắt buộc thì về đúng "không có kế toán thì nhập tay tsm" |
| LUAT-TOI-THUONG I-0 | Giữ: mọi giai đoạn đụng đường bán là PR riêng, test trước/sau |
| D14 | Giữ phần định nghĩa KM + engine TS tại máy; sửa phần "cùng code ở server" thành PHP + bộ giỏ mẫu |
| Hoá đơn phát hành ngay (01/12) | Thêm ngoại lệ mất internet (§6) |
| Mọi cài đặt ở open-ketoan (25/11) | Ngoại lệ hai công tắc vận hành ở WP (§4 điểm 6) |
| Không nợ, không dư (TGS) | Giữ nguyên; WP kiểm lại khi nhận đơn |
| Khánh toàn quyền voucher/điểm | Giữ ở kế toán; báo Khánh việc cộng điểm cho đơn tới muộn |

## 9. Bản nháp tin báo anh Hoàng Anh (chủ lõi)

> Anh Hoàng Anh, em báo trước một thay đổi ở POS trước khi làm phần ghi đơn:
>
> - POS (WordPress từng shop) sẽ là nơi **ghi gốc chứng từ bán** trong `local_ledger`, thay cho D1/D2/D17 (27–30/10). Kế toán nhận đơn qua outbox, trước mắt bằng `POST /m/pos/orders` có `offlineCreatedAt` đã có sẵn.
> - **Kế toán vẫn là nơi duy nhất ghi sổ cái**, Accounting Kernel không đổi.
> - Lý do: kế toán sập, bị hack hay mất mạng thì quầy vẫn phải bán đủ; sau này làm app máy tính.
> - Cần phía kế toán: (1) dãy số bán thay riêng (ví dụ `CN01KT…`) khi POS sập, POS sẽ kéo các đơn đó về; (2) về sau bật `sync/inbound` để đổi sang phong bì chứng từ chuẩn; (3) xác nhận đơn lệch vẫn vào `pending_approval` chứ không bị từ chối.
> - ADR: `docs/view-framework/ADR-G0-POS-GHI-GOC-CHUNG-TU-BAN.md` (open-pos). Anh có góp ý gì cho phần lõi thì em chỉnh trước khi làm.

## 10. Ký

| Vai trò | Người | Ngày | Chữ ký |
|---|---|---|---|
| Quyết định | Võ Hoàng | ____/____/______ | ______________________ |
| Đã báo (chủ lõi) | Chu Hoàng Anh | ____/____/______ | (ghi ngày gửi tin + kênh) |
