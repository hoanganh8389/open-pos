# Kế hoạch module POS — máy bán gửi đơn, hoàn, đổi vào sổ open-ketoan qua cửa nạp

> **Lưu ý:** đây là tài liệu kế hoạch của nhóm POS TGS, đặt ở repo `tgs_pos_react`, **không phải phase của open-ketoan** (số phase do chủ dự án open-ketoan đặt). Mã riêng: `D-MP / S-MP / P-MP / T-MP-*`. Code và phiếu nghiệm thu nằm ở open-ketoan theo `docs/HUONG-DAN-LAM-VIEC.md`.

> **Trạng thái:** 🟡 W1 đang làm trên máy (chưa đẩy). Phiếu nghiệm thu [NT-BH-004](../../../bizcity-open-ketoan/docs/nghiem-thu/ban-hang/NT-BH-004-pos-don-ban-tai-quay.md) ở trạng thái *Nháp* — chờ kế toán chốt trước khi đẩy nhánh và mở PR.
> **Mức Kernel:** K0 — không sửa Kernel, Platform, hợp đồng, migration của Core. Thiếu gì ghi **đề xuất bậc 4** (P-MP-\*).
> **Mục tiêu:** Máy bán POS React (TGS) chạy với API thật: chốt đơn ở quầy → module `pos` kiểm, tính lại tiền, lưu đơn, đánh số phiếu → nộp chứng từ `sale` của `bizcity_ledger_intake@1` qua `ctx.ledger.submit` (cùng giao dịch) → kế toán thấy chứng từ ở ACC14 / sổ.
> **Việc lộ trình:** —
> **Checklist công bố:** —
> **Phụ thuộc:** module-sdk v1 (`ctx.ledger.submit`, `ctx.data.module`, khung nhìn `bizcity_read.*`); [kế hoạch chính sách bán](../chinh-sach-ban/README.md) (chính sách bán, `policyRefs` — W2 của phase này dùng); PHASE-031 (`core.policy.evaluate` cho quà kèm mua).
> **Nguồn yêu cầu:** chuyển POS của TGS từ WordPress sang React + API (kế hoạch `tgs_pos/docs/ke-hoach-react-api`); hợp đồng API đã chốt phía máy bán: `tgs_pos_react/openapi/pos.yaml` (31 đường `/pos/*`).
> **Người làm:** Võ Hoàng (nhóm POS TGS).

| Tệp | Nội dung |
|---|---|
| [00-MASTER-PLAN](00-MASTER-PLAN.md) | Vì sao, hiện trạng, nguyên tắc, quyết định D-MP-\*, ánh xạ 31 đường `/pos/*` → Core, các đợt, đề xuất Core P-MP-\* |
| [40-MASTER-CHECKLIST](40-MASTER-CHECKLIST.md) | Việc S-MP-\*, ca bằng chứng, nhật ký |
| [NT-BH-004](../../../bizcity-open-ketoan/docs/nghiem-thu/ban-hang/NT-BH-004-pos-don-ban-tai-quay.md) | Phiếu nghiệm thu W1: đơn bán tại quầy (tiền mặt; chia tiền + giảm giá tay + khách có SĐT) |

## Trả lời ngắn

| Câu hỏi | Trả lời |
|---|---|
| Khác kế hoạch chính sách bán thế nào? | Kế hoạch đó là **chính sách bán** (màn soạn / phát hành CTKM cho kế toán). Module POS là **phía máy chủ của máy bán**: nhận đơn, hoàn, đổi; không có màn soạn. Hai phase gặp nhau ở `policyRefs` trên đơn (W2 của 033) |
| Module ở đâu, đường nào? | `modules/pos/`, khoá `pos`. Đường: `/api/v1/m/pos/…` (bộ nạp gắn tiền tố). POS React đặt gốc API `/api/v1/m` là gọi đúng `/pos/orders`, `/pos/bootstrap`… như hợp đồng |
| Ghi sổ thế nào? | Chỉ qua `ctx.ledger.submit` (docKey `pos:<chi nhánh>:sale:<id đơn>`). Không số tài khoản; Kernel định khoản theo cấu hình đơn vị |
| Có sửa Core không? | Không. Giá bán, tồn tức thời, đọc chi nhánh từ header… chưa có ở module-sdk → đề xuất P-MP-1..4 |
| Có màn hình không? | W1 không: màn bán là POS React. Kế toán xem chứng từ ở ACC14 / sổ như mọi nguồn. Màn *Đơn POS* (tra đơn theo ca, đối chiếu) để W3 |
