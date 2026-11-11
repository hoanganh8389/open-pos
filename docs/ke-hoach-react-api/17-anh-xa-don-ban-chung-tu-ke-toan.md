# 17. Ánh xạ đơn bán POS → chứng từ kế toán (bản để bên kế toán xác nhận, 02/11/2026)

**Mục đích:** khi module `pos` (Q18: người khác viết) chốt một đơn, nó sinh chứng từ chờ định khoản (D6). Chứng từ đó phải **giống hệt** chứng từ mà bridge WP đang gửi hôm nay, để ACC14, cấu hình định khoản, báo cáo và sổ thuế chạy như cũ. File này đặt từng trường của đơn POS mới cạnh trường chứng từ, kèm cách bridge hiện làm.

**Nguồn đã đọc:**
- Khuôn chứng từ: `tgs-ketoan/packages/contracts/src/documents.ts` (`saleDocumentSchema`, `saleReturnDocumentSchema`, `customerPaymentDocumentSchema`).
- Cách gửi hiện nay: `tgs_accounting_bridge/includes/class-tgs-acc-mapper.php` (`sale`, `sale_return`, `payment`, `lines`, `method_code`, `tax_code`) và mô tả ở `class-tgs-acc-catalog.php`.
- Danh mục mã: `tgs-ketoan/db/seeds/hinh-thuc-thanh-toan.jsonl`, `ly-do.jsonl`.
- Đơn POS mới: `tgs_pos_react/openapi/pos.yaml` (`Order`, `OrderDraft`).

## 1. Một đơn sinh ra những chứng từ nào

Giữ đúng cách bridge đang làm: **phiếu bán không kèm tiền**; mỗi khoản thu là một chứng từ thanh toán riêng trỏ về phiếu bán.

| Sự việc ở POS | Chứng từ | `docKey` (đề xuất) | Ghi chú |
|---|---|---|---|
| Chốt đơn bán | `sale` | `pos:sale:{orderId}` | `orderId` là UUID v7 của đơn (cố định, đã chống trùng) |
| Thu tiền của đơn (mỗi hình thức một phiếu) | `customer_payment`, `direction: in` | `pos:receipt:{paymentId}` | `lines[0].invoiceDocKey` = docKey phiếu bán |
| Bill Z (dòng 0đ tách khỏi hoá đơn) | `sale`, `internalOnly: true` | `pos:sale:{orderId}:z` | Không kèm `invoice` |
| Hoàn hàng | `sale_return` | `pos:return:{returnId}` | `originalDocKey` = docKey phiếu bán gốc |
| Trả tiền khách khi hoàn | `customer_payment`, `direction: out` | `pos:refund:{paymentId}` | `invoiceDocKey` = docKey phiếu hoàn |
| Đổi trả (hoàn rồi mua đơn mới) | `sale` có `offsets[]` | | `offsets[].docKey` = phiếu hoàn được đối trừ, không có tiền thật |
| Bán nợ (Ghi thu sau) | `sale`, không có phiếu thu | | Công nợ khách mở theo phiếu bán; thu sau sinh `customer_payment` |

**Tiền tố `pos:` khác `btsoft:` của bridge**, để hai nguồn không bao giờ đè khoá của nhau. Đơn cũ đã nhập vào PG (D7) **không sinh chứng từ mới**: chúng đã có chứng từ `btsoft:{blog}:sale:{id}` từ bridge, module `pos` chỉ lưu liên kết tới khoá cũ.

## 2. Phiếu bán (`sale`): từng trường

| Trường chứng từ | Lấy từ đơn POS | Bridge hiện nay | Ghi chú |
|---|---|---|---|
| `docType` | `'sale'` | `'sale'` | |
| `docKey` | `pos:sale:{order.id}` | `btsoft:{blog}:sale:{sale_id}` | §1 |
| `version` | 1; tăng khi đơn đổi (thêm số hoá đơn, sửa ghi chú…) | | Xem §6 câu 1 |
| `branchCode` | Mã chi nhánh của phiên POS (`X-Branch`) | `tgs_site_code` của blog | **Phải là cùng một mã** |
| `docNo` | `order.code` (vd `26001BT10000`) | `so_phieu_xuat` | Định dạng mã bill giữ như hiện nay |
| `docDate` | `order.businessDate` | ngày xuất | Ngày theo giờ máy, không theo UTC |
| `reasonCode` | `exportReasonCode`; **bỏ trống khi là `XBA`** | như vậy | Gửi `XBA` sẽ làm phiếu cũ lên phiên bản hàng loạt (ghi chú trong mapper) |
| `description` | `Bán hàng {code}` + ` — {note}` | như vậy | |
| `internalOnly` | `true` nếu bill Z | `is_z` | |
| `partner` | §3 | `ma_kh` = SĐT | Khách lẻ: không gửi, kế toán gắn "Khách lẻ" |
| `employee` | Mã đăng nhập WP của thu ngân (`code`), tên hiển thị (`name`) | `user_login`, `nv_ten` | Phiên POS mới đổi vé SSO từ WP nên có sẵn `user_login` |
| `invoice` | Khi đã phát hành HĐĐT: số, ký hiệu, mẫu, ngày, `provider: 'viettel'`, thông tin người mua | `so_hd`, `seri`, `mau_hd`… | Không gửi với bill Z |
| `lines[]` | §4 | §4 | |
| `payments` | `[]` | `[]` | Tiền đi bằng `customer_payment` riêng |
| `offsets[]` | Đổi trả | như vậy | |
| `totals` | `beforeTax` = Σ`amount`, `tax` = Σ`taxAmount`, `total` = `order.total` | Σ dòng | `total` = số khách trả (giá niêm yết) |
| `sourceSystem` | `'pos'` | `'btsoft'` | Để lọc ở ACC14 |
| `sourceRef` | `{ type: 'pos_order', id: order.id, label: order.code }` | | Mở lại đơn từ ACC14 |
| `extra` | `{ orderId, deviceId, shiftId, coreVersion, flags }` | `{ blogId, saleId, … }` | `flags` gồm `oversold`, `promoMismatch`, `fallback` (D20) |

## 3. Khách (`partner`)

- `code` = **SĐT đã chuẩn hoá** (`normalizePhone`: `0909123456`), **không** dùng id nội bộ của POS. Lý do: đối tượng bên kế toán đang khoá theo SĐT (bridge gửi `ma_kh` = SĐT), đổi khoá là tách công nợ một khách thành hai.
- `name`: tên công ty nếu có MST, không thì tên khách. `taxCode`, `address`, `email`, `phone` như bridge.
- Khách mới tạo tại quầy (đơn gửi `{phone, name}`) đi đúng cách này, không cần bước riêng.

## 4. Dòng hàng (`lines[]`)

Giá POS là **giá niêm yết đã gồm thuế** (D19, [15](15-doi-chieu-du-lieu-ke-toan.md) §6); chứng từ cần tiền **trước thuế**. Module `pos` tách theo đúng hàm `@tgs/pos-core` (`lineAmounts`) mà client đã dùng để hiển thị.

| Trường | Lấy từ dòng đơn | Ghi chú |
|---|---|---|
| `lineKey` | `line.lineId` | UUID, ổn định |
| `sku`, `name`, `unit` | `sku`, `name`, `unitName` | |
| `qty` | `unitQty × tỉ lệ quy đổi` về ĐVT nhỏ nhất | Hiện POS mới chưa bán theo ĐVT lớn (kế toán mới có 13 dòng `product_units`): tạm `qty = unitQty`, `unitRatio = 1` |
| `unitQty`, `unitRatio` | `unitQty`, tỉ lệ | |
| `amountBeforeTax` | `line.amount` = làm tròn(thành tiền sau CK / (1 + thuế suất)) | Đã trừ chiết khấu |
| `taxAmount` | `line.taxAmount` = thành tiền sau CK − `amount` | Luôn `amount + taxAmount` = số khách trả cho dòng |
| `unitPrice` | `amount / qty` | Chỉ để tham khảo (khuôn ghi rõ) |
| `discount` | Chiết khấu **trước thuế** = làm tròn(SL × giá niêm yết / (1 + thuế suất)) − `amount` | POS nhập CK theo giá gồm thuế; quy về trước thuế để khớp cột CK của bridge |
| `taxCode` | `R00` / `R05` / `R08` / `R10` / `KCT` | **Thiếu ở POS mới, xem §6 câu 2** |
| `isGift` | Dòng quà khuyến mãi (giá 0) | |
| `excludeFromCost` | Quà KM người tiêu dùng nhận kèm (không chia vào giá vốn) | Theo luật KM (D14) |
| `warehouseCode` | Kho mặc định của chi nhánh (hoặc kho KM nếu có) | D13 câu "tồn tính theo kho nào" |
| `lotNo`, `expDate` | Lô / HSD đã chọn | POS mới chưa có lô (kế toán chưa có dữ liệu lô) |
| `cost` | Không gửi | Kế toán tính giá vốn bình quân tháng |

## 5. Phiếu thu (`customer_payment`)

| Trường | Giá trị |
|---|---|
| `docKey` | `pos:receipt:{paymentId}` (hoàn: `pos:refund:{paymentId}`) |
| `docNo` | Mã phiếu thu của POS; chưa có thì `{order.code}-T{n}` |
| `docDate` | Ngày thu (thu sau thì là ngày thu thật, không phải ngày bán) |
| `methodCode` | §5.1 |
| `direction` | `in` (thu) / `out` (trả khách) |
| `partner` | `{ code: SĐT }`, tên để trống (kế toán giữ tên từ phiếu bán) — như bridge |
| `lines[0]` | `{ lineKey: 'l1', amount, invoiceDocKey: docKey phiếu bán / hoàn }` |
| `totals.total` | Số tiền |
| `employee`, `sourceSystem: 'pos'`, `sourceRef: { type: 'sale_receipt', id }` | Như phiếu bán |

**Tiền mặt:** số ghi là **số phải thu của đơn**, không phải tiền khách đưa. Tiền thối không sinh chứng từ (chỉ in trên bill).

### 5.1 Hình thức thanh toán POS → `methodCode`

Danh mục kế toán hiện có 18 mã (`hinh-thuc-thanh-toan.jsonl`), gồm mã chung (`TM`, `CK`, `QR`, `POS`, `VOUCHER`, `CONGNO`, `DOI_TRU`) và mã chi tiết theo tài khoản ngân hàng (`QR-VTB-CT`, `QR-TCB-CT`, `POS-VTB-CN`, `PMH-THECAO`…).

| POS mới (`payment.mode` / `parts[].method`) | `methodCode` | Ghi chú |
|---|---|---|
| `cash` | `TM` | |
| `qr` (VietinBank) | Mã chi tiết của cổng QR đang cấu hình cho chi nhánh, vd `QR-VTB-CT` | Bridge đổi tên hình thức → mã (bỏ dấu, IN HOA, `-`). POS mới nên **lưu sẵn mã** trong cấu hình QR, không đổi từ tên |
| chuyển khoản | `CK` hoặc mã chi tiết ngân hàng | |
| quẹt thẻ | `POS` hoặc mã chi tiết (`POS-VTB-CN`) | |
| voucher | `VOUCHER` / `PMH-…` | |
| `credit` (Ghi thu sau) | Không sinh phiếu thu lúc bán | Công nợ mở trên phiếu bán |
| `split` | Mỗi phần một phiếu thu với mã tương ứng | |

Danh sách hình thức trong `GET /pos/bootstrap` (`paymentMethods`) nên lấy thẳng từ danh mục này, để mã gửi đi luôn là mã đã khai.

## 6. Cần bên kế toán xác nhận

1. **Thêm số hoá đơn sau khi đã tạo chứng từ.** D6 tạo chứng từ chờ định khoản ngay lúc chốt đơn, còn HĐĐT phát hành sau đó (vài giây đến cuối ngày). Gửi lại với `invoice` sẽ là `version 2`; khuôn ghi "version mới → chờ định khoản lại". Hỏi: chứng từ **chưa định khoản** thì cập nhật tại chỗ (không thêm việc cho kế toán), đúng không? Nếu không, nên chờ có số hoá đơn mới tạo chứng từ (đơn không lấy hoá đơn thì tạo cuối ngày)?
2. **KCT khác 0%.** Chứng từ phân biệt `KCT` và `R00`, nhưng hợp đồng POS mới đang chỉ có `taxRate` (0 cho cả hai). Đề xuất thêm `taxCode` vào `Product` của hợp đồng (`openapi/pos.yaml`) để module `pos` gửi đúng mã. Danh mục kế toán hiện có 5 mặt hàng KCT và 6 mặt hàng R00 (thuế 0%).
3. **Mã đối tượng = SĐT** như bridge: giữ nguyên, đúng không? Khách có MST mà không có SĐT thì mã là gì?
4. **`discount` trước thuế** tính như §4 có khớp cột CK trên bảng kê / sổ của kế toán không?
5. **`sourceSystem: 'pos'`, tiền tố `pos:`** có cần khai thêm ở kết nối ACC14 (đổi hình thức, lọc nguồn) không?
6. **Làm tròn thuế: chứng từ lấy số sổ sách hay số trên hoá đơn?** Kết quả spike 1 (02/11, mục 7): số POS mới tính **khớp từng đồng** với số sổ sách POS cũ đang lưu và bridge đang gửi. Hoá đơn Viettel dựng lại tiền hàng từ đơn giá 2 số lẻ nên **khoảng 2% dòng lệch ±1đ** giữa tiền hàng / tiền thuế trên hoá đơn và trên sổ (tổng tiền dòng luôn bằng nhau). Hiện nay đã lệch đúng như vậy. Hỏi: giữ như hiện nay (chứng từ theo sổ sách), hay muốn chứng từ lấy đúng số trên hoá đơn (POS mới làm được: `einvoiceLineAmounts`)?

## 7. Kết quả spike 1: làm tròn thuế (02/11/2026)

**Cách làm:** 3.000 dòng bán mẫu sinh từ giá + thuế suất thật (SL 1–100; giảm %, giảm tiền theo đơn vị, giảm cả dòng số lẻ; 4% dòng ép 0% / KCT). Chạy song song qua **chính code PHP đang chạy**, không chép lại công thức:

- `TGS_POS_Money::from_pos` (tgs_pos), cho số khách trả và số sổ sách (tiền hàng làm tròn, thuế = trả − tiền hàng);
- `TGS_Viettel_Invoice_Flow_Service::api_line_amounts` (tgs-viettel-invoice), cho số khai hoá đơn;
- `@tgs/pos-core` (`lineAmounts`, `einvoiceLineAmounts`).

Script và dữ liệu: `tgs_pos_react/scripts/spike-thue/`. Bài kiểm cố định: `packages/pos-core/src/tax.legacy.test.ts`; sửa PHP thì chạy lại hai script để cập nhật số kỳ vọng.

| So sánh | Kết quả |
|---|---|
| Số khách trả, tiền hàng, tiền thuế (sổ sách): pos-core ↔ TGS_POS_Money | **3.000 / 3.000 khớp** (sau khi sửa lỗi dưới) |
| Đơn giá, tiền hàng, tiền thuế, tổng trên hoá đơn: pos-core ↔ api_line_amounts | **3.000 / 3.000 khớp** |
| Hoá đơn ↔ sổ sách (ngay trong hệ thống hiện tại) | 53 / 3.000 dòng (1,8%) lệch **±1đ** tiền hàng (thuế lệch ngược lại), tổng dòng bằng nhau. 51 / 53 là dòng SL ≥ 6 |
| Thuế 0% / KCT: tổng hoá đơn vượt số khách trả | 0 dòng trong mẫu (luật làm tròn đơn giá lên cho phép xảy ra, tối đa vài đồng) |

**Lỗi tìm ra ở pos-core và đã sửa:** giảm % làm tròn **tiền giảm** trước (5.500 giảm 7,5%: giảm 413 → trả 5.087), còn POS cũ làm tròn **thành tiền** (5.087,5 → 5.088) và tách thuế từ số chưa làm tròn. 12 / 3.000 dòng lệch 1đ trước khi sửa.

**Chưa kiểm:** chạy trên đơn thật (cần DB shop; kế hoạch gốc là 1.000 đơn thật) và đối chiếu với phần JS phía trình duyệt của POS cũ (gửi `tax_amount` lên server). Mẫu ở đây so với `TGS_POS_Money`, nơi tính tiền duy nhất theo tài liệu `mo-hinh-tien-va-bang-local-ledger-item.md`.
