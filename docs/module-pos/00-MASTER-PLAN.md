# Module POS · 00 — Kế hoạch tổng

## 1. Vì sao

Máy bán POS React của TGS đã xong phía máy (giỏ, giá theo ĐVT, thuế, chia tiền, khuyến mại, điểm, hoàn / đổi, bán khi mất mạng) và chạy với API giả theo hợp đồng `tgs_pos_react/openapi/pos.yaml`. Bên kế toán chưa có ai nhận các đường `/pos/*`, nên đơn bán chưa vào sổ bằng đường mới: vẫn đi đường cũ WordPress → Cổng kế toán (`btsoft:` docKey). Phase này dựng **module `pos`** làm phía máy chủ của máy bán, ghi sổ qua đúng một cửa (`ctx.ledger.submit`).

## 2. Hiện trạng (đọc mã `main`, 2026-11-09)

| Cần | Có ở Core | Module dùng được? |
|---|---|---|
| Nộp chứng từ `sale` / `sale_return` | `ctx.ledger.submit` (cùng giao dịch action), `ctx.ledger.cancel`, `ctx.ledger.get` | ✅ docKey phải mang tiền tố `pos:`; `pos:` hiện chỉ dùng trong test / ví dụ, không nguồn thật nào dùng |
| Mặt hàng, mã thuế đầu ra | `bizcity_read.products` (`tax_out_code`), `bizcity_read.tax_codes` (`rate`) | ✅ |
| Chi nhánh, hình thức thanh toán, khách | `bizcity_read.branches`, `bizcity_read.payment_methods`, `bizcity_read.partners` | ✅ |
| **Giá bán** theo bảng giá / ĐVT | `catalog.service` (`/api/v1/catalog/feed/prices`), không có khung nhìn | ❌ → P-MP-1 |
| **Tồn tức thời** theo chi nhánh / kho | báo cáo `inventory/stock-movement`; `ledger.query` chưa có `stock-movements` | ❌ → P-MP-2 |
| Đổi vé WP lấy phiên | `POST /api/v1/auth/wp-sso` (vé ký `WP_SSO_SECRET`, như Cổng kế toán) | dùng thẳng từ máy bán, không qua module → D-MP-8 |
| Đọc chi nhánh từ header `X-Branch` của máy | `ctx` không có header | ❌ → P-MP-3; W1 nhận `branchCode` trong thân / query |
| Đường tuyệt đối `/api/v1/pos/*` | bộ nạp gắn `/api/v1/m/<khoá>` | đổi gốc API của máy (`/api/v1/m`), không cần Core |

## 3. Nguyên tắc

1. **Một cửa vào sổ.** Đơn → chứng từ `sale` qua `ctx.ledger.submit` trong giao dịch của action: lưu đơn và nộp chứng từ cùng commit hoặc cùng huỷ. Không gọi `postDocumentIn`, không đọc / ghi `ledger_*`.
2. **Kể sự việc, không định khoản.** Không số tài khoản, không lý do tự chế; `reasonCode` để trống = mặc định của loại (`XBA`), hình thức thanh toán là mã danh mục của đơn vị.
3. **Tiền tính như máy, tới từng đồng.** Giá niêm yết gồm thuế; tách thuế ngược theo dòng như POS đang chạy (khớp `TGS_POS_Money`, spike 1 ngày 02/11). Hàm tính thuần ở `modules/pos/api/domain/`, có test.
4. **Thuế suất theo danh mục kế toán**, không theo máy gửi: `products.tax_out_code` → `tax_codes.rate`. Mặt hàng chưa có mã thuế → chặn (`POS_TAX_NOT_DECLARED`).
5. **Không làm gì nửa vời.** Việc W1 chưa làm (CTKM, quà, đổi điểm, QR, ghi nợ) thì trả lỗi nói rõ, không nhận rồi ghi sai.

## 4. Quyết định (D-MP-\*)

| ID | Quyết định | Lý do |
|---|---|---|
| D-MP-1 | Khoá module `pos`, đường `/api/v1/m/pos/…`; máy bán đặt gốc API `/api/v1/m` | Khớp nguyên văn đường `/pos/*` của hợp đồng; không cần Core mở đường tuyệt đối |
| D-MP-2 | **Giá:** W1 nhận giá gồm thuế máy gửi (`clientUnitPrice`, giá theo bảng giá WP của shop) làm giá bán; chưa so lệch `POS_PRICE_CHANGED` | Core chưa có khung nhìn giá (P-MP-1). Số tiền trên chứng từ là số hoá đơn đã chốt ở quầy (skill `build-pos-with-open-ketoan` luật 2). Có P-MP-1 thì bật so lệch |
| D-MP-3 | **Tách thuế:** thành tiền = làm tròn(giá × SL − giảm tay); chưa thuế = làm tròn(thành tiền chưa làm tròn ÷ (1 + thuế suất)); thuế = thành tiền − chưa thuế | Đúng công thức máy bán và POS cũ (`pos-core/tax.ts`), nên tổng máy tính = tổng module tính |
| D-MP-4 | **Hình thức thanh toán:** bootstrap trả danh mục `payment_methods` của đơn vị; `code` = `accountingCode` = mã kế toán. Loại (`kind`) suy từ mã theo bảng mặc định của module (TM → cash, CK → transfer, QR → qr, POS → card, VOUCHER → voucher, CONGNO → credit, DOI_TRU → offset; mã khác → transfer) | Không giữ bảng ánh xạ thứ hai; mã gửi sổ chính là mã danh mục. Bảng loại chuyển thành cấu hình ở W3 (S-MP-14) |
| D-MP-5 | **Lưu đơn** ở `mod_pos.orders` (bản chụp đơn trả cho máy + docKey + trạng thái chứng từ). **Số phiếu** ở `mod_pos.code_counters` theo chi nhánh × tháng: `HD` + `yyMM` + 6 số (12 ký tự, hợp đồng `maxLength: 12`). Chưa dùng `ctx.documents.nextNumber` của Core: khác khuôn số và chưa cấp dải trước cho máy mất mạng (P-MP-8); bảng đếm chỉ trong `mod_pos` | Máy cần tra lại đơn, in lại bill; chống trùng theo `id` đơn (UUID máy sinh) |
| D-MP-6 | **docKey** `pos:<mã chi nhánh>:sale:<id đơn>`, `docNo` = mã phiếu, `docDate` = `businessDate` | docKey ổn định suốt đời; ngày chứng từ quyết kỳ kế toán |
| D-MP-7 | **W1 chỉ nhận:** thanh toán tiền mặt (`cash`) và chia tiền (`split`) không có phần QR / ghi nợ / đối trừ; giảm giá tay theo dòng; khách lẻ, khách theo SĐT + tên, khách theo mã. **Chặn rõ ràng:** CTKM / mã giảm giá (`promotionSelections`), dòng quà, đổi điểm, QR, ghi nợ | Mỗi phần chặn có đợt riêng (§6); máy giữ đường cũ cho các đơn đó trong thời gian chạy song song |
| D-MP-8 | **Phiên đăng nhập:** máy bán đổi vé WP lấy phiên ở `POST /api/v1/auth/wp-sso` của Core (vé ký `WP_SSO_SECRET`, cùng khuôn Cổng kế toán). Quyền của action dùng quyền Core: ghi `documents:write`, đọc `documents:read` | Module không tự ký phiên được; quyền Core thì cả người dùng SSO lẫn khoá API của hệ thống tích hợp đều dùng được |
| D-MP-9 | **Ca bán W1:** "ca theo ngày" — `openShift = { id: 'ngay-<yyyy-MM-dd>', openedAt: đầu ngày }`; không chặn đơn theo ca | Màn bán chặn khi không có ca; mở / chốt ca thật (đếm tiền, nộp quỹ) là W3 |
| D-MP-11 | **Mã lỗi:** dùng mã chuẩn của Core (`VALIDATION_ERROR`, `CONFLICT`), mã riêng của hợp đồng POS (`POS_TAX_NOT_DECLARED`, `POS_CASH_INSUFFICIENT`, `POS_PRICE_CHANGED`, `POS_NOT_SUPPORTED_YET`) nằm ở `error.details.reason`; tiền tố `POS_` theo R-ERR-6 (họ mã của module); máy bán đọc `details.reason`, bỏ tiền tố `POS_` là ra mã của hợp đồng POS (S-MP-8). Lỗi khuôn Core trả HTTP 400 (hợp đồng POS ghi 422) — máy rẽ nhánh theo mã, không theo số HTTP | `Errors.*` của Core là danh sách đóng (R-API); không thêm mã lỗi mới vào hợp đồng chung cho một nguồn |
| D-MP-13 | **Hoàn / đổi / huỷ (W2, NT-BH-005; họp kế toán 04/11 G1–G2):** phiếu trả `TH<yyMM><6 số>` → chứng từ `sale_return` nối đơn gốc (`originalDocKey`), không đảo chứng từ bán; tiền hoàn theo tiền khách đã trả của dòng × SL trả ÷ SL bán, trả hết dòng → phần còn lại (cùng hàm máy bán); hạn 3 ngày (tham số, quá hạn cần `approval`); W2 chỉ trả ở cửa hàng đã bán (cùng MST khác cửa hàng chờ R2); quà vượt suất trả kèm; đổi hàng = `sale_return` không trả tiền + `sale` mới có `offsets`, đơn mới không rẻ hơn, cùng khách; phần `doi_tru` của máy bán là đối trừ (không phải tiền). Huỷ chỉ đơn chờ thanh toán (`ctx.ledger.cancel`); đơn hoàn tất → phiếu trả | Không đảo sổ đã ghi; đối trừ chỉ ghép khi cùng chi nhánh, cùng đối tượng (Kernel `settleOffsets`) |
| D-MP-12 | **Mã số cha – con** (tgs_shop_management/docs/ma-hang-so-va-bien-the.md): thuế xét ô **Gửi lên thuế** (`send_to_tax`), giá 0đ xét ô **Biến thể** (`variant_code = internal`); không đọc chữ cuối mã. W1: hàng 0đ không gửi thuế (bill Z) chặn `POS_NOT_SUPPORTED_YET` (ghi sổ bill Z đi cùng quà, S-MP-13); hàng Nội bộ giá ≠ 0 → `POS_PRICE_CHANGED`; mã không gửi thuế mà thu tiền bán như dòng thường, đơn ghi `sendTax = false` (POS đang chạy cũng không tách dòng có tiền). Dòng chứng từ mang `itemId` | Module chỉ đọc `bizcity_read.*` → cần P-MP-6 |
| D-MP-10 | **Đơn ngoại tuyến** (`offlineCreatedAt`): nhận như đơn thường; vẫn chặn khi mặt hàng không có trong danh mục hoặc chưa có mã thuế (chứng từ không lập được) | Không lập được chứng từ đúng thì không nhận vào sổ; máy giữ đơn trong hàng đợi, báo thu ngân |

| D-MP-14 | **Khuyến mại (12/11):** **Chương trình bán (BH12)** của open-ketoan là **nơi khai duy nhất** (đã định khoản theo loại chương trình — B1, hạn mức theo cửa hàng, tự sinh bản ở Policy Registry); mở rộng dần các loại còn thiếu so với plugin WP (bậc giảm, quà lựa chọn, quà theo tổng đơn, voucher, nhiều mặt hàng / chương trình). HT15 giữ làm nơi xem / truy vết. Không làm màn "Chính sách bán hàng" riêng. Máy bán gọi Core tính (`POST /api/v1/policies/evaluate`); đơn mang mã chương trình + `policyRef`, trừ / trả hạn mức BH12 cùng giao dịch. Khuôn luật còn thiếu = S031-15, nối máy bán = S031-16 (người dùng xin sếp giao). Plugin `tgs_selling_policy` **đóng băng** (không thêm tính năng, không chuyển React), chỉ phục vụ POS cũ + công cụ chuyển CTKM sang BH12; loại 4 / 13 / 14 / VIP chưa có khuôn: quyết sau khi thống kê trên DB thật. BH12 là việc của Thủy: mở rộng phải giữ chỗ và báo trước |
| D-MP-15 | **Màn quản trị bán lẻ (12/11):** năm màn trong nhóm Bán hàng (`/app/pos/…`): BH13 Đơn bán máy POS, BH14 Phiếu trả hàng, BH15 Sổ ca bán, BH16 Tổng quan bán lẻ, BH17 Cài đặt bán hàng (khoá `bizcity.pos.*`) — NT-BH-008, quyền module `pos:report`. Giao diện giống màn Core nhờ mở rộng `@bizcity/ui-kit` (bảng lưới, thẻ chỉ số, bộ tham số kỳ / chi nhánh, ô chọn — BIZCITY-EXTENSION 1.4.0-draft §3b), không đặt mã vào `phan-he/` (ADR-0024) |

## 5. Ánh xạ 31 đường `/pos/*` → Core

| Nhóm | Đường | Làm ở | Dùng của Core |
|---|---|---|---|
| Phiên | `auth/exchange`, `auth/refresh` | máy bán gọi Core (D-MP-8) | `/api/v1/auth/wp-sso` |
| Phiên | `bootstrap` | **W1** | `branches`, `payment_methods` |
| Phiên | `sequences/reserve` | **W1** | bảng của module |
| Đơn | `orders` (POST), `orders/{id}` | **W1** | `products`, `tax_codes`, `partners`, `ctx.ledger.submit` |
| Đơn | `orders/{id}/cancel`, `orders/lookup` | W2 | `ctx.ledger.cancel` |
| Hoàn / đổi | `returns` (GET, POST), `orders/{id}/returnable`, `exchanges` | W2 | `sale_return` + `originalDocKey`, `offsets` |
| Khách | `customers`, `customers/lookup`, `customers/{id}/orders` | W2 | `partners` |
| Chính sách | `promotions`, CTKM / quà trên đơn, `policyRefs` | W2 (cùng [kế hoạch chính sách bán](../chinh-sach-ban/README.md)) | `core.policy.list` / `evaluate` |
| Thanh toán | `orders/{id}/qr/renew`, `payments/qr/notify` | W3 | — (cổng QR ở WP gọi vào, ký HMAC) |
| Hoá đơn | `orders/{id}/invoice-buyer`, `orders/{id}/lines/{lineId}/move-to-z` | W3 | `invoice` của chứng từ, bản mới `version + 1` |
| Ca, báo cáo | `shifts/*`, `reports/orders`, `reports/dashboard` | W3 | bảng của module |
| Điểm | `loyalty/program`, `customers/{id}/loyalty`, `loyalty/vouchers/{code}` | W4 (chờ kế toán trả câu điểm thành viên) | — |
| Danh mục Ⓐ | `catalog/snapshot`, `catalog/search`, `catalog/barcode/{code}`, `stock` | sau P-MP-1, P-MP-2; trước đó máy lấy từ WP | khung nhìn giá, tồn |

## 6. Các đợt

| Đợt | Nội dung | Xong khi |
|---|---|---|
| **W1** | Khung `modules/pos`, migration `0001`, `bootstrap`, `sequences/reserve`, `orders` (POST), `orders/{id}`; tính tiền thuần + test; test tích hợp NT-BH-004 | NT-BH-004 *Chờ nghiệm thu*: 2 tình huống chuẩn + các ca lệch chuẩn khớp từng đồng, bút toán đúng |
| W2 | Huỷ đơn, tra đơn, hoàn, đổi, khách; CTKM / quà qua Registry (kế hoạch chính sách bán, `core.policy.evaluate`), `policyRefs` | NT-BH-005 (hoàn / đổi), NT-BH-003 (đơn kèm `policyRefs`) |
| W3 | QR (cổng WP báo về), hoá đơn điện tử, bill Z, ca bán thật, báo cáo, màn *Đơn POS* cho kế toán; cấu hình loại hình thức thanh toán | NT-BH-006 (QR + ca) |
| W4 | Điểm thành viên; danh mục / tồn từ Core khi có P-MP-1, P-MP-2; tắt đường cũ WP → Cổng kế toán cho shop đã chuyển | chạy song song 1 tuần không lệch |

## 7. Đề xuất Core (bậc 4, VERSIONING §5)

| ID | Đề xuất | Dùng ở |
|---|---|---|
| P-MP-1 | Khung nhìn `bizcity_read.price_list_rows` (bảng giá × chi nhánh × mã × ĐVT, giá gồm thuế, hiệu lực từ ngày) | So lệch giá `POS_PRICE_CHANGED`, `catalog/*` |
| P-MP-2 | `ctx.ledger.query({ kind: 'stock-on-hand', branchCode, skus })` hoặc khung nhìn tồn tức thời | `stock`, chặn `OUT_OF_STOCK` |
| P-MP-3 | `ctx.request.branch` (header `X-Branch`, đã kiểm thuộc phạm vi chi nhánh của người gọi) | Bỏ `branchCode` trong thân đơn |
| P-MP-4 | Header `Idempotent-Replayed: true` khi trả lại kết quả cũ (hiện chỉ có `meta.idempotency = 'replayed'`) | Máy bán phân biệt gửi lặp |
| P-MP-5 | **Đã làm ở PR Core** (chờ duyệt, xem [50-TACH-PR.md](50-TACH-PR.md)): khai họ mã `POS_*` vào `ERROR_REASONS` (`packages/contracts/src/errors.ts`) và bảng BIZCITY-ERRORS §4c (R-ERR-11 / SC-ERR-2): `POS_NOT_SUPPORTED_YET`, `POS_UNKNOWN_SKU`, `POS_TAX_NOT_DECLARED`, `POS_PRICE_CHANGED`, `POS_CASH_INSUFFICIENT`, `POS_SPLIT_MISMATCH`, `POS_UNKNOWN_METHOD`, `POS_DUPLICATE_METHOD`, `POS_DISCOUNT_TOO_LARGE`, `POS_NO_CASH_METHOD`, `POS_UNKNOWN_CUSTOMER`, `POS_BAD_PHONE`, `POS_MISSING_NAME`, `POS_UNKNOWN_BRANCH`, `POS_BRANCH_REQUIRED` | Module không sửa `packages/*`; tới lúc đó SC-ERR-2 báo 4 chỗ ở `modules/pos` |
| P-MP-6 | `bizcity_read.products` thêm `variant_code`, `send_to_tax` (ADR-0026, khuôn 0044 / 0070, thêm cột cuối) — **đã làm** ở migration `0100` cùng nhánh, test `read-views.test.ts`; chờ chủ dự án duyệt, số migration lấy lúc gộp | Không có thì module phải đọc chữ cuối mã (đã cấm) |
| P-MP-7 | **Đã làm (PR Core + module, chờ duyệt; chốt 10/11):** quyền riêng cho máy bán: module khai `permissions: [{ key: 'pos:sell', roles: [...] }]` trong manifest (đã có trong khuôn BIZCITY-MODULE), action `pos.*` dùng `pos:sell`; **Core cần** cho `POST /api/v1/auth/wp-sso` nhận quyền module trong vé (hiện `wp-sso.ts` lọc `perms` theo danh sách quyền Core nên `pos:sell` bị bỏ) | Vé của trang vỏ POS hiện mang `documents:write` (D-MP-8): phiên thu ngân lập / huỷ / ghi sổ được mọi chứng từ toàn đơn vị qua Core, không chỉ đơn POS. Chỉ bật nối kế toán ở môi trường thử cho tới khi có P-MP-7 |
| P-MP-9 | Bằng chứng action che / băm trường dữ liệu cá nhân khai `pii` (STD-DATA-10) — hiện runtime ghi nguyên `input`, chỉ che khoá kiểu mật khẩu / token | SĐT khách mới trong đơn POS đi vào `audit_logs` |
| P-MP-8 | `ctx.documents.nextNumber` nhận khuôn số theo cấu hình (`HD` + `yyMM` + 6 số, theo chi nhánh × tháng) và cấp một dải số cho máy | Bỏ bảng đếm `mod_pos.code_counters` (D-MP-5) |
