# 19. Điểm thành viên ở phần mềm kế toán (gửi bên kế toán, 02/11/2026)

**Hai nhóm người đọc:**
- **Phòng kế toán (nghiệp vụ):** §1 và §7 (3 câu cần trả lời + chọn phương án định khoản).
- **Người code phần mềm kế toán:** §2 – §6 (bảng, luật, chứng từ, API, báo cáo).

**Bối cảnh.** Điểm thành viên **chưa dùng**. Phòng kế toán yêu cầu 4 mục: liên kết quản lý khách hàng (CRM), ghi nhận hạch toán / định khoản, quản lý quy đổi điểm ra quà, báo cáo đầy đủ có tuỳ chỉnh. Đã chốt (Q5, Q17): **khách và điểm đều nằm ở phần mềm kế toán**; chính sách tích điểm + hạng + danh mục quà vẫn khai ở plugin WP `tgs_loyalty_points` (POS đọc qua API). POS mới đã code sẵn phần máy bán (tính điểm, đổi điểm, in bill) và chạy thử trên dữ liệu giả.

## 1. Bốn yêu cầu được đáp ứng thế nào

| Yêu cầu | Cách làm | Ai làm |
|---|---|---|
| Liên kết quản lý khách (CRM) | Điểm gắn với **khách ở kế toán** (mã đối tượng = SĐT, như bridge). Khách không cần tài khoản WP (bản cũ bắt buộc → nhiều khách không tích được điểm). Hồ sơ khách hiện số dư, hạng, lịch sử điểm. | Kế toán (bảng + màn khách), POS (đã xong) |
| Hạch toán / định khoản | Mỗi lần tích / đổi / hết hạn / điều chỉnh / hoàn là **một dòng sổ điểm** gắn chứng từ gốc, sinh bút toán theo §4. | Kế toán; phòng kế toán chốt §7 |
| Quy đổi điểm ra quà | Danh mục quà / voucher, điểm cần theo hạng, hạng tối thiểu: khai ở `tgs_loyalty_points`. POS có nút **Đổi điểm** (bản cũ có hộp đổi điểm nhưng không có nút mở). Quà đổi điểm là dòng quà giá 0 trên phiếu bán (xuất kho như hàng tặng). | Đã có (WP + POS) |
| Báo cáo đầy đủ, tuỳ chỉnh | Danh sách báo cáo ở §6, chạy trên sổ điểm, lọc / chọn cột / xuất Excel như các báo cáo sẵn có của kế toán. | Kế toán |

## 2. Dữ liệu (bảng ở PG kế toán)

**`loyalty_ledger` — sổ điểm, chỉ thêm, không sửa / xoá:**

| Cột | Kiểu | Ghi chú |
|---|---|---|
| `id` | uuid | |
| `tenant_id`, `branch_code` | | Chi nhánh phát sinh |
| `partner_id` | → `partners` | Khách |
| `kind` | `earn` / `redeem` / `expire` / `adjust` / `reverse` | |
| `points` | numeric(14,2), **có dấu** | Tích / điều chỉnh tăng > 0; đổi / hết hạn / trả lại < 0. Điểm có thể lẻ (hệ số hạng 1,2 / 1,5) |
| `at` | timestamptz | |
| `expires_at` | timestamptz null | Chỉ dòng dương: hạn của **lô** điểm này; null = không hết hạn |
| `ref_type`, `ref_id`, `ref_code` | | `order` / `return` / `manual` + id + số phiếu |
| `note`, `created_by` | | |

**`loyalty_ledger_allocations`** (`entry_id`, `lot_id`, `points`): dòng âm trừ vào những lô nào. Nhờ đó biết từng lô còn bao nhiêu và lô nào hết hạn bao nhiêu.

**`loyalty_accounts`** (`partner_id`, `balance`, `total_earned`, `tier_key`, `updated_at`): **số dư dựng sẵn** để đọc nhanh, cập nhật trong cùng transaction với dòng sổ. Luôn bằng tổng sổ điểm (job đối soát đêm).

**`loyalty_vouchers`** — voucher phát khi khách đổi điểm lấy voucher (bản cũ lưu ở option WP `tgs_loyalty_issued_vouchers`):

| Cột | Kiểu | Ghi chú |
|---|---|---|
| `code` | text, khoá | Mã in trên bill (vd `TGS50-…`), không phân biệt hoa thường |
| `partner_id` | → `partners` | Khách sở hữu; khách khác không dùng được |
| `name`, `discount_type` (`fixed` / `percent`), `discount_value`, `max_discount`, `min_order_amount` | | Lấy từ danh mục đổi quà lúc phát |
| `issued_entry_id` | → `loyalty_ledger` | Dòng `redeem` đã trừ điểm để phát voucher |
| `expires_at` | timestamptz null | |
| `status` | `active` / `used` | Dùng một lần |
| `used_ref_id`, `used_ref_code`, `used_at` | | Phiếu bán đã dùng |

**Không cần chuyển số dư từ WP** (ví `wp_wallet`): điểm chưa dùng.

## 3. Luật (đã code ở `tgs_pos_react/packages/pos-core/src/loyalty/` — module pos dùng chung)

1. **Tích điểm** khi chốt đơn của khách có hồ sơ: theo các chính sách đang chạy (theo tiền, theo mã, nhân điểm, thưởng mốc), trên **tổng đơn sau khuyến mãi**, nhân hệ số của hạng **trước** đơn. Đã đối chiếu từng đồng với engine PHP cũ (400 đơn mẫu).
2. **Lô điểm:** mỗi lần tích là một lô, hạn = ngày tích + `point_expiry_days` của chính sách (lấy số ngày dài nhất trong các chính sách cho điểm; có chính sách không hạn → lô không hạn).
3. **Đổi điểm** trừ lô **hết hạn sớm nhất trước**, lô không hạn trừ sau cùng.
4. **Hết hạn:** job hằng đêm (và ngay trước khi đổi điểm) ghi dòng `expire` cho phần còn lại của lô quá hạn.
5. **Hạng** theo **tổng điểm đã tích** (đổi điểm không làm tụt hạng; hoàn hàng trừ lại).
6. **Đổi điểm và tích điểm nằm cùng transaction với đơn bán.** Đơn không tạo được thì điểm không đổi; thiếu điểm thì chặn đơn.
7. **Chế độ dự phòng (kế toán hỏng):** POS vẫn bán; **không cho đổi điểm**; tích điểm ghi khi đơn được phát lại (docs 16).

## 4. Chứng từ và định khoản (đề xuất — phòng kế toán chốt ở §7)

Giá trị điểm = số điểm × **đơn giá 1 điểm** (§7 câu 1).

**Phương án A — tách doanh thu chưa thực hiện (theo hướng dẫn TT200 về chương trình khách hàng thân thiết):**

| Nghiệp vụ | Bút toán |
|---|---|
| Tích điểm khi bán | Nợ 511 / Có 3387 — giá trị điểm vừa tích (giảm doanh thu của phiếu bán, chuyển sang doanh thu chưa thực hiện) |
| Đổi điểm lấy quà | Nợ 3387 / Có 511 — giá trị điểm đã dùng. Quà xuất kho như hàng tặng trên phiếu bán (Nợ 632 / Có 156) |
| Đổi điểm lấy voucher | Nợ 3387 / Có 3388 khi phát voucher; khi khách dùng voucher: Nợ 3388 / Có 511 (§7 câu 4) |
| Điểm hết hạn | Nợ 3387 / Có 511 (hoặc 711) |
| Hoàn hàng | Đảo phần điểm của hàng trả (dòng `reverse`): Nợ 3387 / Có 511 theo giá trị điểm trả lại |
| Điều chỉnh tay | Theo lý do; cần người duyệt |

**Phương án B — coi điểm là chi phí bán hàng trích trước:** tích: Nợ 641 / Có 335; đổi / hết hạn: đảo 335 tương ứng. Đơn giản hơn, không giảm doanh thu từng phiếu.

**Chứng từ:** đề xuất một loại chứng từ mới `loyalty` (mỗi đơn có tích / đổi điểm sinh một chứng từ, khoá `pos:loyalty:{orderId}`, gắn phiếu bán `pos:sale:{orderId}` — docs 17), đi qua ACC14 như chứng từ khác. Hết hạn: một chứng từ tổng / ngày / chi nhánh.

## 5. API module `pos` cần có (hợp đồng: `tgs_pos_react/openapi/pos.yaml`)

| API | Việc |
|---|---|
| `GET /pos/loyalty/program` | Chuyển tiếp chương trình điểm từ WP (`GET /wp-json/tgs-loyalty/v1/pos-program?blog_id=`, ký HMAC), cache theo `version`; `bootstrap.loyaltyVersion` |
| `GET /pos/customers/{id}/loyalty` | Số dư, phần dùng được, tổng đã tích, hạng, hạng kế tiếp, phần sắp hết hạn (30 ngày), các lô, 50 dòng gần nhất |
| `POST /pos/orders` với `loyalty.redeem` | Trong transaction tạo đơn: ghi hết hạn → kiểm từng phần đổi (còn trong danh mục, đủ hạng, đủ điểm, có dòng quà `giftKey = lp:<mã>` đúng số lượng) → trừ lô → tích điểm → trả `order.loyalty` (đã tích, đã đổi, số dư sau, hạng, voucher phát hành). Cách làm mẫu: `tgs_pos_react/src/mocks/fakeLoyalty.ts` (`settleLoyalty`) |
| `GET /pos/loyalty/vouchers/{code}` | Tra voucher đổi điểm theo mã (ô mã giảm giá tra voucher trước, không có mới là mã khuyến mãi — như POS cũ). Trả cả voucher đã dùng kèm `status`. `CustomerLoyalty.vouchers` = voucher còn dùng của khách |
| `POST /pos/orders` với mã voucher trong `promotionSelections` | Trong transaction tạo đơn: kiểm còn hiệu lực / chưa hết hạn / đủ đơn tối thiểu / đúng chủ → giảm cả đơn (chia theo thành tiền từng mã) → đánh dấu `used` + số phiếu; trả `order.usedVouchers`. Không dùng được → chặn đơn kèm lý do. Luật: `tgs_pos_react/packages/pos-core/src/promo/loyaltyVoucher.ts` |
| Hoàn hàng (sắp làm) | Ghi `reverse` cho phần điểm của hàng trả (§7 câu 3) |

## 6. Báo cáo cần có

1. **Sổ điểm chi tiết theo khách:** từng dòng tích / đổi / hết hạn / điều chỉnh / hoàn, số dư lũy kế, chứng từ gốc.
2. **Tổng hợp phát sinh điểm theo kỳ** × chi nhánh × loại (tích, đổi, hết hạn, điều chỉnh, hoàn), quy ra tiền.
3. **Số dư điểm cuối kỳ** theo khách / chi nhánh / hạng, quy ra tiền — **đối chiếu với số dư TK 3387** (phương án A) hoặc 335 (B).
4. **Điểm sắp hết hạn** trong N ngày (để chăm sóc khách).
5. **Quà / voucher đã đổi** theo chương trình, số lượng, số điểm, giá trị xuất kho.
6. **Hạng thành viên:** số khách mỗi hạng, khách lên / xuống hạng trong kỳ.
7. **Voucher phát hành từ đổi điểm:** đã dùng / chưa dùng / hết hạn.

Tuỳ chỉnh: lọc theo kỳ, chi nhánh, khách, hạng, chương trình; chọn cột; xuất Excel — theo cơ chế báo cáo sẵn có của phần mềm kế toán.

## 7. Phòng kế toán cần trả lời

1. **1 điểm trị giá bao nhiêu tiền?** (Dùng cho định khoản và báo cáo quy ra tiền. Có thể khác nhau theo chương trình đổi quà không?)
2. **Điểm hết hạn sau bao lâu?** (Cố định cho mọi lần tích, hay theo từng chính sách như cột `point_expiry_days` đang có?)
3. **Khách trả hàng thì trừ lại điểm thế nào?** Theo tỉ lệ tiền hàng trả? Nếu điểm đó đã dùng / đã hết hạn thì: để số dư âm, trừ vào lần tích sau, hay bỏ qua?
4. **Chọn phương án định khoản A hay B** (§4), và cách ghi voucher đổi điểm.

## 8. Hiện trạng phía POS

- Đã code + kiểm trên dữ liệu giả (`tgs_pos_react`): engine điểm, sổ điểm (lô, hết hạn, trừ lô), khung Điểm thành viên trên màn bán hàng, nút Đổi điểm, bill in điểm, hợp đồng API, fake API.
- `tgs_loyalty_points` nhánh `react`: API xuất chương trình điểm.
- Đã có thêm (03/11): dùng voucher đổi điểm như mã giảm giá khi bán (nút **Dùng** ở khung điểm hoặc gõ mã), bill ghi "Đã dùng voucher".
- Chưa có: hoàn hàng (chờ §7 câu 3), màn quản lý điểm / voucher (thuộc phần mềm kế toán).
