# PHASE-002 (open-pos) · 40 — Master checklist (trạng thái ở bizcity-platform)

<!-- [2026-11-25 06:20 PM Johnny Chu - Chu Hoàng Anh] PHASE-002 (open-pos) W0 — mô tả kỹ thuật P002-*. Trạng thái + bằng chứng của việc xuyên repo (LD-OP-*) chỉ ghi ở bizcity-platform PHASE-001 CHECKLIST (một nguồn). -->

> **Trạng thái và bằng chứng chỉ ghi ở [bizcity-platform PHASE-001 CHECKLIST](https://github.com/hoanganh8389/bizcity-platform/blob/main/docs/phases/PHASE-001-LUONG-DON-CRM-POS-KE-TOAN/CHECKLIST.md)** (cột LD).

> ☐ chưa làm · 🟡 có mã + test · ✅ có bằng chứng chạy thật · ⛔ chờ chủ / repo khác.

| ID | LD | Việc | Xong khi | → |
|---|---|---|---|---|
| P002-0 | — | README + checklist, đo `main` 450dab7 | có trên `main` | ✅ 2026-11-25 |
| P002-1 | LD-OP-1 | danh sách đơn đã xác nhận (đọc hàng đơn chờ của open-pos-backend cùng site), soạn / đóng gói — mockup trước | nhân viên quầy thấy đơn CRM đã xác nhận, không thấy đơn `pending` | [→ bizcity-platform](https://github.com/hoanganh8389/bizcity-platform/blob/main/docs/phases/PHASE-001-LUONG-DON-CRM-POS-KE-TOAN/CHECKLIST.md) |
| P002-2 | LD-OP-2 | Bàn giao: nhập hãng (`GHTK`, `GHN`, `VTP`, `SELF`…), mã vận đơn, COD, hoặc lấy tại quầy ⇒ gọi đường tạo đơn hiện có (legacy / React) | phiếu bán giống bán quầy; nguồn CRM; I-0 rà lại (doc 30 của open-pos-backend PHASE-002) | [→ bizcity-platform](https://github.com/hoanganh8389/bizcity-platform/blob/main/docs/phases/PHASE-001-LUONG-DON-CRM-POS-KE-TOAN/CHECKLIST.md) |
| P002-3 | LD-OP-3 | giao xong / hoàn ⇒ trả hàng qua đường có sẵn | hoàn ⇒ `sale_return` có `originalDocKey` | [→ bizcity-platform](https://github.com/hoanganh8389/bizcity-platform/blob/main/docs/phases/PHASE-001-LUONG-DON-CRM-POS-KE-TOAN/CHECKLIST.md) |
| P002-4 | LD-OP-4 | trạng thái giao + sự kiện shipped / delivered / returned | CRM nhận đủ, không trùng | [→ bizcity-platform](https://github.com/hoanganh8389/bizcity-platform/blob/main/docs/phases/PHASE-001-LUONG-DON-CRM-POS-KE-TOAN/CHECKLIST.md) |

## Ca thử

| ID | Ca | Mong đợi |
|---|---|---|
| T002-1 | đơn CRM bàn giao trên blog legacy và blog React | cùng kết quả với bán tại quầy, Kế Toán nhận `sale` |
| T002-2 | huỷ đơn đã xác nhận trước bàn giao | không phiếu nào sinh ra |
| T002-3 | giao hỏng, hàng hoàn | `sale_return`, tồn trả lại khi Kế Toán ghi sổ |
