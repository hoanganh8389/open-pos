# Module POS · 40 — Checklist

Ký hiệu: ☐ chưa · 🟡 đang · ✅ xong · ⛔ chờ người ngoài nhóm.

| ID | Việc | Đợt | Ưu tiên | Code? | Trạng thái |
|---|---|---|---|---|---|
| S-MP-1 | README, [00](00-MASTER-PLAN.md), checklist; ánh xạ 31 đường `/pos/*` → Core | W0 | P0 | không | ✅ 2026-11-09 |
| S-MP-2 | Phiếu [NT-BH-004](../../../bizcity-open-ketoan/docs/nghiem-thu/ban-hang/NT-BH-004-pos-don-ban-tai-quay.md) *Đã chốt* với phòng kế toán | W1 | P0 | không | ⛔ phòng kế toán |
| S-MP-3 | Khung `modules/pos`: manifest, `package.json`, migration `0001` (`orders`, `code_counters`) | W1 | P0 | có | ✅ main (#316, 12/11) |
| S-MP-4 | Hàm tính thuần `api/domain/` (tiền dòng, tách thuế, chia tiền, mã phiếu, đơn → chứng từ `sale`) + test thuần | W1 | P0 | có | ✅ main (#316, 12/11) |
| S-MP-5 | Action `pos.bootstrap.get` (`GET /bootstrap`), `pos.sequence.reserve` (`POST /sequences/reserve`) | W1 | P0 | có | ✅ main (#316, 12/11) |
| S-MP-6 | Action `pos.order.create` (`POST /orders`), `pos.order.get` (`GET /orders/:id`) | W1 | P0 | có | ✅ main (#316, 12/11) |
| S-MP-7 | Test tích hợp `apps/api/test/nt-bh-004-pos-don-ban.test.ts` khoá từng số NT-BH-004 + ca lệch chuẩn | W1 | P0 | có | ✅ main (#316, 12/11) |
| S-MP-8 | Máy bán (repo POS): gốc API `/api/v1/m`, gửi `branchCode` trong đơn / bootstrap, đổi vé WP ở `/api/v1/auth/wp-sso` (D-MP-8) | W1 | P0 | có (repo POS) | 🟡 trên máy; chưa thử trên trình duyệt |
| S-MP-9b | D-MP-12: module đọc ô Biến thể / Gửi lên thuế qua khung nhìn 0100 (P-MP-6), `itemId` trên dòng chứng từ, lệch chuẩn 12–13 NT-BH-004 | W1 | P0 | có | 🟡 trên máy |
| S-MP-9 | Đề xuất P-MP-1..4 thành issue / ADR theo VERSIONING §5 | W1 | P1 | không | ☐ |
| S-MP-10 | Huỷ đơn, tra đơn, khách (`customers*`) | W2 | P0 | có | ✅ main (#316, 12/11): tra đơn, huỷ đơn chờ thanh toán, khách (tìm / tra SĐT / đơn của khách); chưa có tạo khách riêng (module không ghi được danh mục đối tượng) |
| S-MP-11 | Hoàn hàng (`sale_return` + `originalDocKey`), đổi hàng (`offsets`) — NT-BH-005 | W2 | P0 | có | ✅ main (#316, 12/11): hoàn TM / CK, đổi hàng đối trừ; NT-BH-005 10/10; chờ phòng kế toán chốt phiếu; trả khác cửa hàng cùng MST chờ chốt R2 |
| S-MP-12 | CTKM / quà / `policyRefs` qua Registry (cùng kế hoạch chính sách bán S-CS-13) — NT-BH-003 | W2 | P0 | có | 🔶 12/11: phiếu NT-BH-003 + chữ chốt PHASE-031 §17 + giữ chỗ (PR `docs/claim-pos-khuyen-mai` chờ merge); Core tính chương trình BH12, module nhận dòng quà / giảm có căn cứ, máy bán gọi Core — code + test xong, chưa commit |
| S-MP-13 | QR (cổng WP báo về, ký HMAC), hoá đơn điện tử, bill Z | W3 | P0 | có | 🔶 12/11: QR (chờ thanh toán → xác nhận / gia hạn), người mua hoá đơn điện tử, bắt buộc mở ca, Excel tồn cuối ca — đã code + test (NT-BH-009/010/011), PR giữ chỗ #330 đã merge; PR Core `feat/pos-core-ma-loi-qr` + PR module `feat/module-pos-qr-hddt-ca` đã đẩy. Bill Z đi cùng khuyến mại (S-MP-20) |
| S-MP-14 | Ca bán thật, báo cáo, màn *Đơn POS*; loại hình thức thanh toán thành cấu hình `bizcity.pos.*` | W3 | P1 | có | ✅ main (#323, 12/11): ca bán (mở / chốt, đếm két), danh sách đơn, tổng quan; NT-BH-007 Q1–Q3 chờ phòng kế toán. Còn: hình thức thanh toán thành cấu hình `bizcity.pos.*` |
| S-MP-15 | Điểm thành viên (chờ phòng kế toán trả câu hỏi điểm) | W4 | P1 | có | ⛔ phòng kế toán |
| S-MP-16 | Danh mục / tồn từ Core (sau P-MP-1, P-MP-2); tắt đường cũ WP → Cổng kế toán cho shop đã chuyển | W4 | P0 | có | ✅ main (#321 Core 0109, #323 module, 12/11): danh mục / giá theo bảng giá chi nhánh / tồn của chi nhánh từ Core; máy bán đã nối (hybrid). Còn: tắt đường cũ WP cho shop đã chuyển; phạm vi chi nhánh của người dùng chờ Core (PHASE-028 W3) |
| S-MP-17 | Bản sao sổ ở website (D17): module phát `pos.order.recorded` / `pos.return.recorded` / `pos.order.cancelled` (outbox); app Core `tgs-wp` gửi webhook ký HMAC; `tgs_pos` nhận ở `/wp-json/tgs-pos/v1/ketoan-events` → `local_ledger` (khoá `pg:<id>`); cầu nối kế toán bỏ qua bản sao | W2 | P0 | có | ✅ main (#322, 12/11): sự kiện + app `tgs-wp`; WP nhận (`tgs_pos` 89b87f6), cầu nối bỏ qua bản sao (`fix/bo-qua-ban-sao-pos`). Còn: ánh xạ phiếu trả → bản sao (cần mẫu phiếu nhập trả POS cũ) |
| S-MP-18 | `@bizcity/ui-kit` mở rộng (DataGrid, KpiCards, FilterLayout, PeriodField, BranchCheckList, ItemPicker, BranchPicker) + mục *Bán lẻ máy POS* ở menu Bán hàng (D-MP-15) | W5 | P0 | có | ✅ main (#324 chữ chốt, #326 code, 12/11) |
| S-MP-19 | Màn quản trị bán lẻ BH13–BH17, quyền `pos:report`, khoá `bizcity.pos.*` — NT-BH-008 (D-MP-15) | W5 | P0 | có | ✅ main (12/11): 5 màn BH13–BH17, quyền pos:report, khoá bizcity.pos.*; NT-BH-008 chờ kế toán chốt |
| S-MP-20 | Khuyến mại qua Core: mở rộng BH12, khuôn luật S031-15, máy bán gọi `policies/evaluate`, công cụ chuyển CTKM từ plugin WP (D-MP-14) | W5 | P0 | có | 🔶 12/11: đợt 1 (tặng hàng / giảm giá trên một mặt hàng, hạn mức tự trừ / trả, BH12 Thử tính) — xem S-MP-12. Còn: bậc, quà theo tổng đơn, voucher, combo, cột BH12 mới (chờ PHASE-026), công cụ chuyển CTKM |

## Ca bằng chứng

| ID | Ca | Kiểm ở |
|---|---|---|
| T-MP-1 | NT-BH-004 tình huống 1: khách lẻ, tiền mặt, 1 dòng R08 → chứng từ + 3 bút toán đúng số | test tích hợp |
| T-MP-2 | NT-BH-004 tình huống 2: giảm tay 10%, 2 thuế suất, TM + CK, khách mới theo SĐT | test tích hợp |
| T-MP-3 | Gửi lặp cùng id đơn → cùng mã phiếu, một chứng từ | test tích hợp |
| T-MP-4 | Mỗi ca lệch chuẩn 2–9 của NT-BH-004 → đúng mã lỗi, không đơn, không chứng từ | test tích hợp |
| T-MP-5 | Tách thuế khớp từng đồng với `pos-core` của máy bán trên lưới giá 1.000–2.000.000 bước 500đ × thuế 0/5/8/10% | test thuần |

## Nhật ký

- 2026-11-12 đêm — #323 merge. Chốt D-MP-14 (BH12 nơi khai khuyến mại duy nhất, plugin chính sách đóng băng) và D-MP-15 (năm màn quản trị bán lẻ, ui-kit mở rộng). PR tài liệu `docs/claim-pos-quan-tri` (cb2be1d1): NT-BH-008, EXTENSION 1.4.0-draft §3b, giữ chỗ Core + module.
- 2026-11-12 tối — open-ketoan: #319 (giữ chỗ + NT-BH-006 / 007 + chữ chốt DATA §8, ERRORS 1.9.0), #321 (Core: khung nhìn giá / tồn 0109, mã `POS_SHIFT_*`), #322 (bản sao sổ: sự kiện + app `tgs-wp`) đã merge (người dùng tự merge, CI hỏng do tài khoản chủ repo bị khoá thanh toán). #323 (danh mục / giá / tồn, ca bán, báo cáo; trả chỗ dòng module) đã merge — CLAIMS không còn dòng POS. Kiểm: 77/77 + module 38/38, selfcheck đúng 12 mục main có sẵn, 0 mới.
- 2026-11-12 — W1–W2 vào main open-ketoan (#314 giữ chỗ, #316 module). S-MP-17 bản sao sổ ở website: thử thật LocalWP + Docker — đơn HD2611000015 → 1 chứng từ kế toán, website 4 phiếu bản sao (bán, 2 thu TM / CK, xuất), đúng thu ngân; gửi lại cùng sự kiện không ghi thêm; chữ ký sai 401; huỷ → phiếu bản sao xoá mềm; phiếu trả TH2611000004 vào hàng chờ; cầu nối không đọc bản sao. Test NT-BH-005 13/13 (thêm: sự kiện outbox, việc giao app `tgs-wp`, đè địa chỉ webhook theo môi trường).
- 2026-11-09 — mở phase. Đọc `main`: module dùng `ctx.ledger.submit` + khung nhìn `bizcity_read.*`; chưa có khung nhìn giá / tồn, `ctx` không có header → D-MP-2, D-MP-8, P-MP-1..3. Bắt đầu W1 trên máy (chưa đẩy) song song với việc chốt phiếu NT-BH-004.
- 2026-11-09 — W1 code trên máy (nhánh `feat/module-pos-w1`, chưa commit): `modules/pos` (4 action, migration `0001`), test thuần 16/16, test tích hợp NT-BH-004 9/9 (bút toán khớp phiếu từng số), `bizcity module check pos` ĐẠT (5 bước). Chạy thật trên Docker (`localhost:8088`): đơn tiền mặt → `HD2611000001`, chứng từ `sale` chờ duyệt ở ACC14. Còn: NT-BH-004 *Đã chốt* (S-MP-2), máy bán nối thật (S-MP-8), dấu chủ dự án khi duyệt PR (SC-SIG-1 ba tệp phase).
- 2026-11-10 — D-MP-12 (mã số cha – con): `modules/pos` đọc `variant_code` / `send_to_tax` / `item_id`; bill Z chặn rõ ở W1; Core: migration `0100` mở hai cột ra `bizcity_read.products` (P-MP-6, đóng góp). Test thuần 21/21, NT-BH-004 10/10, `read-views` 5/5, `module check pos` ĐẠT.
- 2026-11-11 — W2 (S-MP-10, S-MP-11) trên nhánh `feat/module-pos-w1` (gộp dòng giữ chỗ W1–W2 để không chồng phạm vi `modules/pos/**`): 9 action mới (hoàn, đổi, huỷ, tra đơn, khách), quyền `pos:return` / `pos:cancel`, migration module 0003, 11 mã `POS_*` (BIZCITY-ERRORS 1.8.0-draft, chữ chốt ở `docs/claim-module-pos-w1-pham-vi`; hằng ở PR phần Core). Phiếu NT-BH-005 (Nháp). Máy bán: 10 đường W2 vào nhóm `posModule`, chi nhánh gửi kèm mọi lệnh `/pos/*` khi nối module, mã tiền mặt của đổi hàng theo danh mục (TM). Thử thật từ WP: trả TM, đổi hàng, huỷ đơn hoàn tất bị chặn. PDF gửi kế toán `docs123/gui-ke-toan/`.
- 2026-11-10 — Sau đợt đọc toàn bộ tài liệu open-ketoan (sổ tay `docs123/open-ketoan-chuan-code/`): thêm `modules/pos/examples/` (2 chứng từ `sale` mẫu, `event check` L1–L5 đạt trên Docker, AC-6 hết cảnh báo thiếu mẫu); ghi lý do tự cấp số phiếu ở README module (P-MP-8 mới); P-MP-7 nêu rõ phần Core cần sửa (`wp-sso` nhận quyền module).
- 2026-11-10 — Sửa theo lượt rà độc lập (đối chiếu tài liệu gốc trên `main`): action khai `errors` (STD-ACT-8); đơn giá chứng từ là giá chưa thuế trước giảm (hết trừ chiết khấu hai lần); khoá theo id đơn / số phiếu + đổi lỗi trùng CSDL thành `POS_CODE_TAKEN`; cùng id khác nội dung → `POS_ORDER_ID_REUSED`; xem đơn theo mã phiếu kèm chi nhánh; chi tiết lỗi đặt cạnh `reason` (bỏ `info`); migration `0002` bảng `order_lines` lưu `item_id`; họ 17 mã `POS_*` vào `ERROR_REASONS` (SC-ERR-2 xanh). NT-BH-004 12/12 (thêm 1b, 1c), máy bán 660 ca. Kế hoạch tách ba PR: [50-TACH-PR.md](50-TACH-PR.md).
- 2026-11-10 tối — Gộp `main` (8 commit mới): migration khung nhìn đổi 0096 → 0100 (`main` đã dùng 0096). C1 / P-MP-7 làm theo phương án (a): module khai `pos:sell`, Core `wp-sso` nhận quyền module, trang vỏ WP gửi `pos:sell`; NT-BH-004 thêm lệch chuẩn 14 (13/13), test `wp-sso-quyen-module` 2/2; thử thật Docker: phiên thu ngân bán được, chứng từ Core 403. PR A (giữ chỗ + chữ chốt) đã đẩy nhánh `docs/claim-module-pos-w1`, chờ mở PR và chủ dự án gộp.
- 2026-11-10 — S-MP-8 (máy bán nối module, trên máy, chưa commit):
  - Máy bán: gốc API kết thúc `/m` thì đổi vé WP ở `/api/v1/auth/wp-sso` của Core (không refresh token), lỗi `details.reason = POS_*` đổi về mã hợp đồng (bỏ `POS_`, `info` làm details), đơn và bootstrap mang `branchCode`; nhóm giả `posModule` để chạy hỗn hợp (riêng 4 đường module đi kế toán thật).
  - Trang vỏ WP (`tgs_pos`): vé ký bằng khoá của Cổng kế toán khi chưa có `TGS_POS_SSO_SECRET`, mang `tenant`, `login` và quyền `documents:read` / `documents:write` khi gốc API là module (đề xuất P-MP-7 thay bằng quyền riêng); mã chi nhánh lấy theo cầu nối kế toán (`TGS_Acc_Source::shop_code`) vì `tgs_site_code` nay là mã kho.
  - Thử thật trên Docker đúng các bước máy bán: vé → phiên (quyền đúng) → bootstrap `?branch=CN01` → đơn `HD2611000004` 648.000đ → gửi lại cùng khoá trả đơn cũ → xem đơn → lệch tổng 409 `POS_PRICE_CHANGED` → cấp số 3 phiếu; chi nhánh lạ 400 `POS_UNKNOWN_BRANCH`. Test máy bán 41 tệp / 659 ca, `tsc`, `eslint` sạch.
