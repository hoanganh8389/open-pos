# Module POS · 40 — Checklist

Ký hiệu: ☐ chưa · 🟡 đang · ✅ xong · ⛔ chờ người ngoài nhóm.

| ID | Việc | Đợt | Ưu tiên | Code? | Trạng thái |
|---|---|---|---|---|---|
| S-MP-1 | README, [00](00-MASTER-PLAN.md), checklist; ánh xạ 31 đường `/pos/*` → Core | W0 | P0 | không | ✅ 2026-11-09 |
| S-MP-2 | Phiếu [NT-BH-004](../../../bizcity-open-ketoan/docs/nghiem-thu/ban-hang/NT-BH-004-pos-don-ban-tai-quay.md) *Đã chốt* với phòng kế toán | W1 | P0 | không | ⛔ phòng kế toán |
| S-MP-3 | Khung `modules/pos`: manifest, `package.json`, migration `0001` (`orders`, `code_counters`) | W1 | P0 | có | 🟡 trên máy |
| S-MP-4 | Hàm tính thuần `api/domain/` (tiền dòng, tách thuế, chia tiền, mã phiếu, đơn → chứng từ `sale`) + test thuần | W1 | P0 | có | 🟡 trên máy |
| S-MP-5 | Action `pos.bootstrap.get` (`GET /bootstrap`), `pos.sequence.reserve` (`POST /sequences/reserve`) | W1 | P0 | có | 🟡 trên máy |
| S-MP-6 | Action `pos.order.create` (`POST /orders`), `pos.order.get` (`GET /orders/:id`) | W1 | P0 | có | 🟡 trên máy |
| S-MP-7 | Test tích hợp `apps/api/test/nt-bh-004-pos-don-ban.test.ts` khoá từng số NT-BH-004 + ca lệch chuẩn | W1 | P0 | có | 🟡 trên máy |
| S-MP-8 | Máy bán (repo POS): gốc API `/api/v1/m`, gửi `branchCode` trong đơn / bootstrap, đổi vé WP ở `/api/v1/auth/wp-sso` (D-MP-8) | W1 | P0 | có (repo POS) | ☐ |
| S-MP-9 | Đề xuất P-MP-1..4 thành issue / ADR theo VERSIONING §5 | W1 | P1 | không | ☐ |
| S-MP-10 | Huỷ đơn, tra đơn, khách (`customers*`) | W2 | P0 | có | ☐ |
| S-MP-11 | Hoàn hàng (`sale_return` + `originalDocKey`), đổi hàng (`offsets`) — NT-BH-005 | W2 | P0 | có | ☐ |
| S-MP-12 | CTKM / quà / `policyRefs` qua Registry (cùng kế hoạch chính sách bán S-CS-13) — NT-BH-003 | W2 | P0 | có | ☐ |
| S-MP-13 | QR (cổng WP báo về, ký HMAC), hoá đơn điện tử, bill Z | W3 | P0 | có | ☐ |
| S-MP-14 | Ca bán thật, báo cáo, màn *Đơn POS*; loại hình thức thanh toán thành cấu hình `bizcity.pos.*` | W3 | P1 | có | ☐ |
| S-MP-15 | Điểm thành viên (chờ phòng kế toán trả câu hỏi điểm) | W4 | P1 | có | ⛔ phòng kế toán |
| S-MP-16 | Danh mục / tồn từ Core (sau P-MP-1, P-MP-2); tắt đường cũ WP → Cổng kế toán cho shop đã chuyển | W4 | P0 | có | ☐ |

## Ca bằng chứng

| ID | Ca | Kiểm ở |
|---|---|---|
| T-MP-1 | NT-BH-004 tình huống 1: khách lẻ, tiền mặt, 1 dòng R08 → chứng từ + 3 bút toán đúng số | test tích hợp |
| T-MP-2 | NT-BH-004 tình huống 2: giảm tay 10%, 2 thuế suất, TM + CK, khách mới theo SĐT | test tích hợp |
| T-MP-3 | Gửi lặp cùng id đơn → cùng mã phiếu, một chứng từ | test tích hợp |
| T-MP-4 | Mỗi ca lệch chuẩn 2–9 của NT-BH-004 → đúng mã lỗi, không đơn, không chứng từ | test tích hợp |
| T-MP-5 | Tách thuế khớp từng đồng với `pos-core` của máy bán trên lưới giá 1.000–2.000.000 bước 500đ × thuế 0/5/8/10% | test thuần |

## Nhật ký

- 2026-11-09 — mở phase. Đọc `main`: module dùng `ctx.ledger.submit` + khung nhìn `bizcity_read.*`; chưa có khung nhìn giá / tồn, `ctx` không có header → D-MP-2, D-MP-8, P-MP-1..3. Bắt đầu W1 trên máy (chưa đẩy) song song với việc chốt phiếu NT-BH-004.
- 2026-11-09 — W1 code trên máy (nhánh `feat/module-pos-w1`, chưa commit): `modules/pos` (4 action, migration `0001`), test thuần 16/16, test tích hợp NT-BH-004 9/9 (bút toán khớp phiếu từng số), `bizcity module check pos` ĐẠT (5 bước). Chạy thật trên Docker (`localhost:8088`): đơn tiền mặt → `HD2611000001`, chứng từ `sale` chờ duyệt ở ACC14. Còn: NT-BH-004 *Đã chốt* (S-MP-2), máy bán nối thật (S-MP-8), dấu chủ dự án khi duyệt PR (SC-SIG-1 ba tệp phase).
