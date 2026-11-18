# Module POS · 50 — Tách thay đổi open-ketoan thành PR theo R-FLOW

Nhánh làm việc `feat/module-pos-w1` (open-ketoan) đang chứa cả phần Core lẫn phần module, chưa commit. Theo R-FLOW-1/2 và R-REV-15, phần này đi thành **ba PR theo thứ tự**: tài liệu chốt trước, Core sau, module cuối.

## Thứ tự và điều kiện

| PR | Nội dung | Điều kiện để gộp | Ai duyệt |
|---|---|---|---|
| A — tài liệu | Dòng giữ chỗ CLAIMS + chữ chốt hợp đồng (BIZCITY-ERRORS 1.7.0-draft §4c họ `POS_*`, BIZCITY-DATA §8 khung nhìn 0100) | Không chồng phạm vi dòng nào đang làm (đã đối chiếu `origin/main` 10/11: chỉ vướng `package-lock.json` của dòng MH22) | Chủ dự án |
| B — Core | Migration 0100, kiểu khung nhìn, `ERROR_REASONS` họ `POS_*`, test `read-views` | PR A đã ở `main`; một người nhóm Lõi duyệt (K2 — hợp đồng dữ liệu); chủ dự án đóng dấu R-SIG-7 trên `0100` | Chủ dự án + nhóm Lõi |
| C — module | `modules/pos/**`, test NT-BH-004, phiếu NT-BH-004, `package-lock.json` | PR B đã ở `main` (module đọc `variant_code` / `send_to_tax`); phiếu NT-BH-004 **Đã chốt**; được người giữ dòng MH22 đồng ý cho đụng `package-lock.json` | Chủ dự án |

## Tệp của từng PR

**PR A — tài liệu** — nhánh `docs/claim-module-pos-w1` **đã đẩy** (10/11; đã gộp `main` 35826f14). Mở PR: https://github.com/hoanganh8389/bizcity-open-ketoan/compare/main...docs/claim-module-pos-w1?expand=1
- `docs/phases/CLAIMS.md`: thêm hai dòng (mục dưới).
- `docs/contracts/BIZCITY-ERRORS-v1.md`: §4c nhóm "Máy bán POS" (17 mã) + changelog 1.7.0-draft.
- `docs/contracts/BIZCITY-DATA-v1.md`: ghi chú §8 về khung nhìn 0100.

**PR B — Core** (nhánh gợi ý `feat/pos-core-doc-bien-the-ma-loi`)
- `db/migrations/0100_doc_bien_the_gui_thue.sql` (số lấy lúc gộp, chạy `node scripts/so-tiep-theo.mjs kiem`).
- `packages/platform/src/db/types.ts` (cột `item_id`, `variant_code`, `send_to_tax` của `bizcity_read.products`).
- `packages/contracts/src/errors.ts` (`ERROR_REASONS` họ `POS_*`).
- `apps/api/test/read-views.test.ts` (ca 0100).
- `apps/api/src/modules/auth/wp-sso.ts` (vé nhận quyền do module khai, P-MP-7) + `apps/api/test/wp-sso-quyen-module.test.ts`.
- `CHANGELOG.md`: mục "Khung nhìn mặt hàng có ô Biến thể / Gửi lên thuế; họ mã lỗi `POS_*`".

**PR C — module** (nhánh `feat/module-pos-w1`)
- `modules/pos/**` (manifest, 4 action, `migrations/0001`, `0002`, `examples/`, test, README).
- `apps/api/test/nt-bh-004-pos-don-ban.test.ts`.
- `docs/nghiem-thu/ban-hang/NT-BH-004-pos-don-ban-tai-quay.md`.
- `package-lock.json` (workspace mới `@bizcity-module/pos`).
- `CHANGELOG.md`: mục "Module `pos` W1".
- `modules/pos/.bizcity/check-report.json`: chạy lại `npx bizcity module check pos` ngay trước commit (lệnh ghi lại băm nguồn).

## Dòng giữ chỗ CLAIMS (dán vào PR A)

Số phase do chủ dự án đặt: để trống cột Đợt phần số phase, chủ dự án điền khi duyệt. Cột Người nhận cần tài khoản GitHub của người mở PR.

```
| Module POS · W1 phần Core — khung nhìn mặt hàng có ô Biến thể / Gửi lên thuế (0100), họ mã lỗi POS_* (đề xuất P-MP-5, P-MP-6) <!-- [YYYY-MM-DD HH:MM AM/PM Võ Hoàng] POS-W1 — giữ chỗ theo R-FLOW-1 (đóng góp) --> | — | `db/migrations/0100_doc_bien_the_gui_thue.sql`; `packages/platform/src/db/types.ts`; `packages/contracts/src/errors.ts`; `apps/api/test/read-views.test.ts`; `docs/contracts/BIZCITY-ERRORS-v1.md`; `docs/contracts/BIZCITY-DATA-v1.md` | <tài khoản GitHub> (phiên Claude, module-pos-core) | feat/pos-core-doc-bien-the-ma-loi | đang làm | YYYY-MM-DD |
| Module POS · W1 — module `pos`: đơn bán tại quầy → chứng từ sale (NT-BH-004) <!-- [YYYY-MM-DD HH:MM AM/PM Võ Hoàng] POS-W1 — giữ chỗ theo R-FLOW-1 (đóng góp) --> | — | `modules/pos/**`; `apps/api/test/nt-bh-004-pos-don-ban.test.ts`; `docs/nghiem-thu/ban-hang/NT-BH-004-pos-don-ban-tai-quay.md`; `package-lock.json` (được người giữ dòng MH22 đồng ý) | <tài khoản GitHub> (phiên Claude, module-pos-w1) | feat/module-pos-w1 | đang làm | YYYY-MM-DD |
```

`CHANGELOG.md` là sổ đăng ký chung (R-FLOW §4), không cần giữ chỗ.

## Kiểm trước mỗi PR (đã chạy trên máy ngày 10/11)

| Kiểm | Kết quả |
|---|---|
| `node tests/conformance/selfcheck.mjs --strict` | SC-ERR-2 xanh (họ `POS_*` đã khai). Còn đỏ: SC-SIG-1 (`0100` chờ dấu chủ dự án; 0093–0095, hai tệp PHASE-028, `docker-compose.override.yml` có sẵn), SC-FLOW-1 và SC-MOD-2 có sẵn trên `main` |
| `bash scripts/kiem-chuan.sh` | ĐẠT |
| `npm run typecheck` | 0 lỗi |
| `npx bizcity module check pos` | ĐẠT |
| `npx bizcity module accounting-check pos` | AC-1…AC-5 PASS; AC-6 PASS L1–L5 khi chạy kèm máy chủ + khoá API |
| Test module / NT-BH-004 / read-views | 21 / 12 / 5 đạt |
| Chạy thật Docker | đơn `HD2611000009`: đơn giá 300.000, giảm 60.000, thành tiền chưa thuế 540.000; 2 dòng `order_lines` có `item_id` |

## Cập nhật 11/11 (W2)

- PR A đã gộp (#… giữ chỗ). PR sửa phạm vi `docs/claim-module-pos-w1-pham-vi` (đã đẩy, chờ mở PR): migration khung nhìn `0102` (main đã dùng 0096, 0100, 0101), thêm `package-lock.json`, gộp W2 vào dòng W1 ("Module POS · W1–W2") để không chồng phạm vi `modules/pos/**`, chữ chốt BIZCITY-ERRORS 1.8.0-draft (11 mã W2). Mở PR: https://github.com/hoanganh8389/bizcity-open-ketoan/compare/main...docs/claim-module-pos-w1-pham-vi?expand=1
- PR B `feat/pos-core-doc-bien-the-ma-loi`: thêm commit 11 mã `POS_*` W2 vào `ERROR_REASONS`. Mở PR: https://github.com/hoanganh8389/bizcity-open-ketoan/compare/main...feat/pos-core-doc-bien-the-ma-loi?expand=1
- PR C `feat/module-pos-w1` = W1 + W2 (xếp chồng trên PR B): mở dạng Draft, gộp sau PR sửa phạm vi + PR B + phòng kế toán chốt NT-BH-004 và NT-BH-005. Mở PR: https://github.com/hoanganh8389/bizcity-open-ketoan/compare/main...feat/module-pos-w1?expand=1
- Trên nhánh PR C, SC-ERR-2 báo 11 mã W2 chưa có dòng BIZCITY-ERRORS cho tới khi PR sửa phạm vi vào `main` (gộp `main` vào nhánh là hết).
