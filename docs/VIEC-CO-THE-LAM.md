# Việc đội POS tự làm được (không phải chờ ai)

Cập nhật 04/11/2026. Bên kế toán chưa có giá / barcode / tồn tức thời ([docs 18](../../tgs_pos/docs/ke-hoach-react-api/18-viec-can-ben-ke-toan-lam.md)), module `pos` do người khác viết (Q18). Các việc dưới đây **không phụ thuộc** hai bên đó: làm trên fake API, trên WP local, hoặc trên code PHP có sẵn. Khi bên kế toán / module `pos` xong thì chỉ cần đổi chế độ API, không làm lại.

Thứ tự là thứ tự đề xuất làm. Xong việc nào thì đánh dấu ✅ và ghi vào [TIEN-DO.md](TIEN-DO.md).

## A. Đưa React vào WordPress (docs 04 §3)

A1–A4 xong 02/11 (code + kiểm bằng `npm run e2e:wp`); còn mở thử trên WP local, xem README mục "Chạy trong WordPress".

| # | Việc | Nơi code | Xong khi |
|---|---|---|---|
| A1 ✅ | Cờ theo shop `tgs_pos_engine = legacy / react` + màn bật / tắt ở quản trị mạng | `tgs_pos` | Bật cho shop1, shop khác vẫn POS cũ |
| A2 ✅ | Vỏ trang `/pos/` cho shop đã bật: rewrite `/pos/*` về cùng một trang, nạp bundle qua manifest Vite | `tgs_pos` + `tgs_pos_react` (build) | Mở `shop1…/pos/sale` thấy màn React, F5 ở mọi đường dẫn vẫn đúng |
| A3 ✅ | Vé SSO HMAC 60 giây (`email, wp_user_id, name, blog_id, branch_code, perms`), React đổi vé lấy phiên | `tgs_pos` + `src/main.tsx` | Tên người đăng nhập WP hiện trên POS; fake API đọc vé |
| A4 ✅ | Fake API chạy được trong WP (service worker phục vụ ở `/pos/`) | `tgs_pos` | Bán thử trọn đơn ngay trên link shop local |
| A5 ✅ | Shop đã bật `react`: các trang `pos-*` cũ chuyển 302 sang route React tương ứng (khi route đó có) | `tgs_pos` | 04/11: nhận theo file template POS cũ chọn (Đơn hàng, Khách hàng, Lịch sử hoàn, Tra cứu khách, Tổng quan), giữ tham số lọc |

## B. Kiểm khớp số tiền với hệ thống hiện tại

B1 xong 02/11: khớp 3.000 / 3.000 dòng, kết quả ở docs 17 §7.
B2 xong phần logic 02/11 (`pos-core`: `units.ts`, `verify.ts`, `saleWindow.ts`, đối chiếu với JS / PHP cũ). B3 xong 02/11: engine + luật chọn / áp khuyến mãi, màn khuyến mãi, API xuất chương trình ở `tgs_selling_policy` nhánh `react` (TIEN-DO 02/11 14:44). Q23 đã chốt + sửa. Điểm thành viên xong 02/11 (TIEN-DO 15:38). Còn: chọn lô quà, sửa tay số quà, kho quà chung đầy đủ, dùng voucher đổi điểm.
**B2b** xong 02/11: ĐVT bán trên màn bán hàng + cổng kiểm giỏ trước khi thanh toán (chạy trên ĐVT giả của fake API, chờ kế toán nạp `product_units` + bảng giá).

| # | Việc | Ghi chú |
|---|---|---|
| B1 ✅ | **Spike làm tròn thuế:** chạy `cartTotals` của `@tgs/pos-core` song song với `TGS_Viettel_Invoice_Flow_Service` trên đơn thật / đơn mẫu, so từng đồng | Gỡ rủi ro số 3 của báo cáo tuần; trả lời luôn câu 6 của docs 17 |
| B2 ✅ | Port giá + ĐVT (`class-tgs-pos-price-list.php`, Unit Normalizer, Sale Guard) sang `pos-core`, kèm bộ kiểm so với PHP | Logic nhỏ, có tài liệu `GIA_VA_DON_VI_TINH.md` |
| B3 ✅ | Port engine khuyến mãi (12 loại, 3.350 dòng PHP) sang `pos-core`, từng loại một, so kết quả với PHP | Việc lớn nhất; bắt đầu từ 2 loại khó nhất (spike 3) |

## C. Màn bán hàng đầy đủ (trên fake API, hợp đồng thêm vào `openapi/pos.yaml`)

| # | Việc |
|---|---|
| C1 ✅ | Thanh toán chia nhiều hình thức: tiền mặt + chuyển khoản + voucher, thu thêm |
| C2 | QR VietinBank: tạo QR, chờ xác nhận, huỷ / đổi (giữ tồn khi chờ đã có ở fake) |
| C3 ✅ | Hoàn hàng từ đơn cũ (04/11). **Đổi hàng** (hoàn + bán mới cùng lúc) chưa làm: chờ câu G1 (thu hồi KM khi hoàn một phần), G2 (hoàn ở shop khác) |
| C4 ✅ | Chốt ca (đếm két, chênh lệch, việc dở → chốt có lý do, phiếu chốt ca, mở ca mới) + bill Z (tự tách mã Z 0đ, chuyển tay dòng 0đ, in kèm bill chính) — 04/11. Quà sữa < 24 tháng vào bill Z cần cờ tuổi hàng từ danh mục |
| C5 | Màn xem trước hoá đơn điện tử (`/pos/einvoices/review`) |
| C6 | Hợp đồng thêm `taxCode` (KCT ≠ 0%) — làm ngay khi kế toán trả lời câu 2 docs 17 |

## D. Phía WP của chế độ dự phòng (docs 16 §7)

| # | Việc | Ghi chú |
|---|---|---|
| D1 ✅ | Endpoint `POST /wp-json/tgs-pos/v1/ledger-mirror` (HMAC, upsert theo `pg:<uuid>`, giữ `local_ledger_id`) | 04/11, `tgs_pos/tests/test-ledger-mirror.php` 28/28 trên DB LocalWP |
| D2 ✅ | Hàng rào ghi: shop `react` không cho POS cũ / màn quản trị ghi phiếu bán / thu / chi / hoàn | 04/11: filter `query` + chặn số phiếu cũ + đóng 22 AJAX ghi. Màn sửa phiếu của `tgs_shop_management`, tách KM của Viettel: bị chặn, chưa chuyển sang API (docs 08 §6 mục 4) |
| D3 ✅ | Bản sao danh mục PG → WP (kéo `feed/*`), khoá màn sửa danh mục ở WP | **Đã có sẵn** ở `tgs_accounting_bridge` (`TGS_Acc_Catalog_Sync`: feed meta / products / prices → `wp_global_*`, cron 5 phút, khoá màn sửa). Bật `catalog_from_erp` khi kế toán sửa con trỏ (docs 18 §1) |
| D4 | Endpoint `fallback-orders` + đẩy lại khi kế toán sống lại + xuất HĐ Viettel trong ngày | |
| D5 ✅ | `tgs_accounting_bridge` bỏ qua dòng do bản sao ghi (docs 08 §7) | 04/11: làm ở `tgs_pos` (tạm gỡ bộ bắt `query` của bridge lúc ghi bản sao), không sửa plugin bên kia. Lớp chặn thứ hai (bỏ dòng `pg:%` khi script ghi lại) cần người giữ bridge thêm |

## E. Các màn tra cứu (trên fake API)

✅ 04/11: Đơn hàng, Khách hàng, Lịch sử hoàn, Tra cứu khách, Tổng quan (+ menu). Tra cứu khách: fake chỉ một chi nhánh; đơn ở chi nhánh khác chờ API thật.

## F. Dọn dẹp

| # | Việc |
|---|---|
| F1 | 64 lỗi lint trong prototype JS cũ (sửa dần khi làm lại từng màn) |
| F2 ✅ | CI chạy `npm run check` + `npm run e2e` + `e2e:wp` khi push (`.github/workflows/ci.yml`, Chrome) — chưa chạy thật trên GitHub, xem lần push đầu |

## Phải chờ (không nằm trong danh sách trên)

| Việc | Chờ ai |
|---|---|
| Bán bằng giá / barcode / tồn thật từ kế toán | Kế toán nạp dữ liệu, có tồn tức thời (docs 18 §2, §3) |
| Chạy đơn thật qua server | Module `pos` (Q18) |
| Lô / HSD thật | Kế toán (docs 18 §4) |
| Chốt định dạng chứng từ | Kế toán trả lời docs 17 |
