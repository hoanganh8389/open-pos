# 20. Hợp đồng bản sao: đơn PG → `local_ledger*` (đúng hình dạng POS cũ ghi)

Ngày 05/11/2026. Viết cho người viết `modules/pos/mirror/` bên tgs-ketoan (chưa có, 05/11) và người giữ endpoint `ledger-mirror` (tgs_pos).

Mục tiêu: một đơn bán qua POS React → module `pos` (PG) → bản sao trong `local_ledger*` của shop phải **giống hệt** các dòng POS cũ ghi cho cùng đơn đó, trừ id và thời gian. Khi đó mọi plugin đang đọc `local_ledger*` sẽ đọc ra đúng như trước, gồm `tgs-bc-tk`, báo cáo shop, công thức tồn, HĐĐT Viettel và lịch sử khách ([08](08-tich-hop-wordpress-va-cache.md) §3.3).

Nguồn: đọc code POS cũ nhánh `react` ngày 05/11. Viết tắt file:

| Viết tắt | File |
|---|---|
| OH | `functions/class-tgs-pos-order-handler.php` |
| AO | `functions/ajax/class-tgs-pos-ajax-order.php` |
| RS | `functions/class-tgs-pos-return-service.php` |
| RP | `functions/class-tgs-pos-return-payment.php` |
| SC | `includes/class-tgs-pos-sale-code.php` |
| PM | `includes/class-tgs-pos-payment-method.php` |
| SS | `includes/class-tgs-pos-sale-source.php` |
| ER | `includes/class-tgs-pos-export-reason.php` |
| MON | `functions/class-tgs-pos-money.php` |
| LM | `includes/class-tgs-pos-ledger-mirror.php` |

Endpoint và chữ ký: [08](08-tich-hop-wordpress-va-cache.md) §3.2.

---

## 0. Những điều dễ hiểu sai

1. **Phiếu hoàn không có phiếu "nhập lại" loại 3 riêng.** Chỉ có một phiếu loại 11. Các dòng hàng nằm thẳng trên phiếu 11, với `local_ledger_item_type = 3` (RS:921-948, 1001-1019).
2. **Phiếu chi hoàn tiền (loại 8) không ghi trong giao dịch hoàn.** Một hook ghi nó sau (RP:310-343). Đổi hàng thì không có phiếu 8.
3. **Không có bảng "CTKM đã áp".** CTKM nằm ở hai cột JSON của phiếu 10: `local_ledger_applied_policies` (danh sách id) và `local_ledger_applied_policies_meta` (toàn bộ mảng CTKM). `local_ledger_item.selling_policy_id` để NULL.
4. **Nguồn bán nằm ở `local_ledger_advance_meta.pos_sale_source`**, không nằm trong meta.
5. **Không có cột ngày bán.** Ngày của phiếu là `created_at`. Riêng phiếu 8 hoàn tiền có `local_ledger_ticket_date`.
6. **POS cũ ghi hai meta cho phiếu bán:**
   - meta #A lúc tạo phiếu;
   - meta #B gộp thêm, rồi trỏ `local_ledger_meta_id` sang #B. Meta #A bị bỏ lại.

   Bản sao chỉ ghi một meta, mang nội dung của **#B**.
7. `local_ledger_source_id`: POS cũ để NULL, bản sao luôn ghi `pg:<uuid>`. Đây là khác biệt chủ ý, dùng làm khoá upsert.

---

## 1. Đơn bán: các phiếu và thứ tự

| Vai trò (`role`) | Bảng / loại | Cha | `item_ids_from` |
|---|---|---|---|
| `sale` | local_ledger loại 10 + 1 meta | — | `export` |
| `receipt_<n>` | loại 7 + 1 meta mỗi phiếu thu | `sale` | `export` |
| `export` | loại 2 | `sale` | (dòng của chính nó) |
| `zsale` (bill Z) | loại 10 + meta | `sale` | `zexport` |
| `zexport` | loại 2 | `zsale` | (dòng của chính nó) |
| dòng hàng | local_ledger_item, `ledger_role = export` / `zexport` | | |
| khách | local_ledger_person | | |

- **Tách bill Z** (OH:485-496): dòng có SKU đuôi "Z", hoặc quà 0đ của sữa dưới 24 tháng, sang bill Z. Chỉ tách khi tổng tiền phần đó ≤ 0. POS React đã tách sẵn (`Order.zBill`).
- **Một phiếu thu cho mỗi hình thức**, theo thứ tự `payment_receipts`, bỏ dòng tiền ≤ 0. Đơn không có phiếu thu nào (ghi nợ) thì vẫn có **một phiếu thu 0đ**, ghi chú "Phiếu thu mặc định" (OH:1422-1536).
- Mọi phiếu: `local_ledger_status = 4`, `local_ledger_approver_status = 1`, `local_ledger_approver_id` = thu ngân, `user_id` = thu ngân, `is_deleted = 0`.

## 2. Đơn bán: từng cột

### 2.1 Khách (`rows.person`)

- **Khách lẻ:** gửi `{"guest": true}`. Endpoint dùng chung một dòng `CUS-GUEST` của shop: tên "Khách lẻ", SĐT rỗng, `type = 2`, `status = 1`. Chưa có thì tạo; như POS cũ (OH:1237-1247), **đã làm 05/11**.
- **Khách có SĐT:**
  - SĐT chỉ giữ chữ số; `84xxxxxxxxx` (11 số) đổi thành `0xxxxxxxxx` (OH:1127-1134), **đã làm 05/11**.
  - Đã có dòng cùng SĐT thì sửa, chưa có thì thêm.
  - Khách mới: `local_ledger_person_code` = SĐT, `type = 2`, `status = 1`, `is_deleted = 0`.
- Khách mới không SĐT: POS cũ sinh mã `CUS-<8 số ngẫu nhiên>`. POS React luôn có SĐT khi có tên, nên trường hợp này không phát sinh.

### 2.2 Meta phiếu bán (`rows.ledger[sale].meta`) — nội dung meta #B

Cột của dòng meta: `user_id` = thu ngân, `is_deleted = 0` (**endpoint đã ghi đủ từ 05/11**).

JSON giữ đúng thứ tự khoá sau (OH:1337-1372, 2012-2067):

1. `is_closed`: true
2. `closed_reason`: "Đã tạo phiếu thu"
3. `closed_at`
4. `created_via`: "pos"
5. `delivery_method`: "Tại chỗ"
6. `payment_method` / `payment_method_label`:
   - một hình thức: mã và tên của hình thức đó;
   - chia tiền: "split" / "Hỗn hợp".
7. `payment_receipts`: `[{method, amount, label}]`
8. `pending_payment_receipts`: `[]`
9. `is_split_payment`: 0 hoặc 1
10. `payment_sync_status`: "completed"
11. `credit_sale`: 1 — chỉ có khi ghi nợ
12. `checkout_token` — nếu có
13. `customer_cash_given`: số tiền khách đưa, kiểu số thực
14. Phần điểm thành viên, gộp sau (AO:1263-1274): `selected_rewards`, `points_used`, `points_redeemed`, `points_earned`, `issued_vouchers`, `consumed_vouchers`, `loyalty_points_before`, `loyalty_points_after`, `loyalty_tier`, `loyalty_warnings`.
    - Khách không có tài khoản liên kết thì chỉ có `{points_used, issued_vouchers: [], loyalty_warnings: ["Khách hàng chưa có tài khoản liên kết, điểm tích lũy chưa được ghi nhận."]}`.

### 2.3 Phiếu bán loại 10

| Cột | Giá trị |
|---|---|
| local_ledger_code | Số phiếu PG (`Order.code`) |
| local_ledger_title | `Phiếu bán hàng <code>`, cộng thêm ` \| KM: <tên CTKM, cách nhau ", ">` nếu có CTKM. Bill Z: `Phiếu bán hàng khuyến mãi <code>Z` |
| local_ledger_note | Ghi chú đơn, giữ nguyên chữ ('' được). Bill Z: `Phiếu tách hàng khuyến mãi (mã Z). Phiếu gốc: <code>` |
| local_ledger_discount | floor(Σ tiền giảm các CTKM, **trừ** điểm). Bill Z: 0 |
| local_ledger_total_amount | Tổng đơn (đã gồm thuế), làm tròn đồng. Bill Z: 0 |
| local_ledger_person_id | Khách (§2.1) |
| local_ledger_source | 1 |
| local_ledger_person_meta | `{"source":1,"source_id":"","name","phone","address","email","extra":[]}` |
| local_ledger_software_source | `["pos"]` |
| local_ledger_applied_policies | `[id CTKM…]` — chỉ khi có |
| local_ledger_applied_policies_meta | Mảng CTKM đã áp (khuôn `applied_promotions` của engine). PG có `Order.promotions` + `OrderLine.promotions` → dựng lại |
| local_ledger_advance_meta | `{"pos_payment": {…}, "pos_sale_source": "<tên nguồn>", "export_reason": {"code":"XBA","label":"1311-11112-Xuất bán tại Cửa hàng"}}`. Bill Z: không có `pos_payment`, hai khoá kia chép từ phiếu gốc |
| local_ledger_status / approver_status / approver_id | 4 / 1 / thu ngân |
| user_id, is_deleted | thu ngân, 0 |

Cấu trúc `pos_payment` (OH:874-955):

- `total_amount` = tổng đơn, làm tròn
- `customer_paid` = tiền khách đưa; ≤ 0 thì lấy `total_amount`
- `change_amount` = tiền thối, kẹp trong khoảng 0 … `customer_paid`
- `actual_received` = `customer_paid − change_amount`
- `balance_diff` = `actual_received − total_amount`
- `payment_method`, `payment_method_label`, `is_split_payment`
- `receipts` = các phiếu thu; `pending_receipts` = []
- `captured_at`
- `note`: chỉ có khi `balance_diff` khác 0, dạng "Thu thiếu X so với hoá đơn." / "Thu dôi X so với hoá đơn."

Tên nguồn bán dùng đúng 14 chuỗi ở SS:43-58. Không có hoặc không biết thì ghi "Gần shop".

### 2.4 Phiếu thu loại 7, kèm meta

- **meta:** `{"receipt_method", "receipt_method_source", "sale_code", "payment_method_label"}`
  - `receipt_method` lấy theo PM:186-232:
    - cash → cash
    - transfer, qr, `ttck_up_*` → bank_transfer
    - card → card
    - voucher, voucher_20k, voucher_37k → voucher
    - doi_tru → doi_tru
  - Hình thức QR luôn có `payment_method_label` = "QR VTB CT".
- **phiếu:**
  - `local_ledger_code` = mã phiếu thu (§4)
  - `local_ledger_title` = `Phiếu thu <mã PT> (Thu tiền từ <code>)`
  - `local_ledger_note` = '' (phiếu thu mặc định: "Phiếu thu mặc định")
  - `local_ledger_total_amount` = số tiền của hình thức
  - `local_ledger_person_id`
  - status 4 / 1, cùng người duyệt
- **Không ghi** `local_ledger_source`, `discount`, `person_meta`, `software_source`.

### 2.5 Phiếu xuất loại 2

| Cột | Giá trị |
|---|---|
| local_ledger_code | `PX{yymmdd}_{blog}_{seq 4 số}` (OH:2186-2205). POS cũ lấy ngày theo giờ UTC (`date()`); bản sao lấy theo **ngày bán** |
| local_ledger_title | `Phiếu xuất hàng <PX> (từ bán hàng <code>)` |
| local_ledger_note | `Phiếu xuất tự động từ phiếu bán hàng <code>` |
| local_ledger_discount | Bằng phiếu bán |
| local_ledger_total_amount | **Tổng cả đơn** (kể cả phần đã tách bill Z, OH:573). Phiếu xuất của bill Z: 0 |
| person, status, user | Như phiếu bán |

Không ghi `source`, `meta`, `person_meta`, `software_source`, `advance_meta`.

### 2.6 Dòng hàng (`ledger_role = export`)

- `local_product_name_id`, `global_product_name_id`, `local_product_sku`
- `quantity` = số lượng theo ĐVT gốc
- `price` = đơn giá **chưa thuế, chưa giảm**
- `local_ledger_item_unit_quantity`, `_unit_ratio` (≥ 1), `_unit_name`
- `local_ledger_item_discount_amount` = tiền giảm cả dòng, chưa thuế
- `local_ledger_item_tax_percent` (KCT = 0), `_is_kct`
- `local_ledger_item_tax_amount` (không làm tròn)
- `local_ledger_item_price_after_discount`:
  - giảm theo %: `price × (1 − v/100)`;
  - giảm tiền: `price − v`.
- `local_ledger_item_is_under24_promo_danger`
- `local_ledger_item_note` (''), `local_ledger_item_type = 2`
- `local_ledger_item_gift_type`: quà 1, khác 0. Dòng quà: `discount_type = percent`, `discount_value = 100`, `discount_amount = price × qty`.
- `list_product_lots`, `exp_date`, `lot_code` (nếu có lô)
- `is_tracking`, `user_id`, `is_deleted = 0`

`local_ledger_item_meta` (cột TEXT nên giữ nguyên byte; `json_encode` có UNESCAPED_UNICODE; số thực in dạng `8.0`). Thứ tự khoá:

1. `sku`, `is_gift`, `unit`, `unit_price_effective`, `subtotal_no_vat`
2. `discount_type`, `discount_value`, `discount_amount`
3. `tax_percent`, `is_kct`, `tax_amount`
4. `unit_quantity`, `unit_ratio`, `unit_name`, `total_weight_kg`
5. `gift_scope`, `gift_parent_cart_key`, `gift_parent_product_id`, `gift_parent_sku`, `gift_parent_resolution`
6. `promotion_id`, `promotion_type`, `promotion_discount_meta`

Không ghi: `selling_policy_id`, `_discount_after_tax`, `_tax_amount_before_discount`, `_purchase_price_after_tax`.

## 3. Phiếu hoàn

| Vai trò | Bảng / loại | Cha |
|---|---|---|
| `return` | loại 11 + meta | phiếu bán của đơn gốc (id có sẵn trong `tgs_pos_mirror`) |
| dòng hàng | `ledger_role = return`, `local_ledger_item_type = 3` | |
| `refund` | loại 8 + meta (hoàn tiền; không có khi đổi hàng) | `return`, `item_ids_from: return` |

**Meta phiếu hoàn:**

```
{"source_sale_ledger_id", "source_export_ledger_id", "source_sale_code", "return_reason", "idempotency_key", "created_via": "pos_return"}
```

**Phiếu 11:**

| Cột | Giá trị |
|---|---|
| local_ledger_code | `{shop}.{A\|B}{5 số}` (SC:1350-1428). PG cấp số theo cùng định dạng (`ReturnOrder.code`) |
| local_ledger_title | `Phiếu hoàn hàng <mã> (từ đơn bán <mã đơn>)` |
| local_ledger_note | lý do hoàn |
| local_ledger_total_amount | Σ tiền hoàn |
| local_ledger_source | 1 |
| status | 4 / 1 |

**Tiền từng dòng hoàn** (RS:795-886):

- `ratio = min(1, sl_hoàn / sl_gốc)`
- `discount = discount_gốc × ratio`
- Tiền hoàn tính **luỹ kế**, để hoàn nhiều lần không lệch đồng: `round(tiền_dòng × đã_hoàn_sau / sl) − round(tiền_dòng × đã_hoàn_trước / sl)`
- `refund_tax = thuế_gốc × ratio`

POS React tính đúng công thức này ở `src/features/returns/refund.ts`.

**Dòng hàng hoàn:**

- Chép từ dòng gốc: `price`, `tax_percent`, `is_kct`, `unit_name`.
- `quantity` = số lượng hoàn; `unit_ratio = max(1, gốc)`; `unit_quantity = sl / ratio`.
- `global_product_name_id`: thiếu thì ghi 0, không ghi NULL.
- Meta dòng:

  ```
  {"source_ledger_item_id", "source_export_ledger_id", "source_sale_code", "return_reason", "return_type": "pos_return", "operator_id", "unit_price_after_tax", "price_after_tax", "source_unit_price_after_discount", "source_unit_tax", "source_discount_type", "source_discount_value", "source_discount_amount"}
  ```

**Phiếu chi loại 8** (RP:216-301):

- meta:

  ```
  {"created_via": "pos_return_payment", "return_code", "receipt_method": "cash", "bank": null, "ly_do_chi": "CNBL", "ca", "auto": true, "nhid": "", "dien_giai": "Trả tiền hàng bán trả lại: <mã>"}
  ```

  `ca` = "Ca sáng" nếu trước 13h, "Ca chiều" nếu từ 13h.
- phiếu:
  - `local_ledger_title` = `Phiếu chi <mã> (Trả tiền hàng bán trả lại <mã hoàn>)`
  - `local_ledger_ticket_date` = ngày hoàn
  - `local_ledger_code_source` = ''
  - `local_ledger_total_amount` = phần còn nợ khách: tổng hoàn − các phiếu 7 / 8 đã có − phần đối trừ.

**Đổi hàng:**

- Phiếu hoàn ghi trước.
- Đơn bán mới có thêm một phiếu thu `doi_tru` ("Đối trừ công nợ", `offset_netting: 1`) đặt **đầu tiên**.
- Mọi phiếu thu có ghi chú `Phiếu thu đối trừ cho phiếu hoàn <mã>` và nhãn thêm đuôi " (đối trừ)".
- Không có phiếu 8.

## 4. Định dạng số phiếu

| Phiếu | Định dạng | Bên cấp |
|---|---|---|
| Bán (10) | `{shop}{AA\|BT…}{5 số}` | PG (`Order.code`) |
| Bill Z | mã gốc + `Z` | PG |
| Thu (7) | `BTT` + 8 số, chèn 1 chữ cái (12 ký tự) | Module `pos` sinh **cố định theo đơn** (không ngẫu nhiên): gửi lại không đổi mã |
| Xuất (2) | `PX{yymmdd}_{blog}_{seq4}` | Module `pos`, đếm theo shop + ngày bán |
| Hoàn (11) | `{shop}.{A\|B}{5 số}` | PG |
| Chi hoàn (8) | `BT-` + 8 số | Module `pos`, cố định theo phiếu hoàn |

## 5. Không cần (và không thể) giống từng byte

- **Không tái tạo được:** id tự tăng; thời gian; meta #A bị bỏ lại; vị trí chữ cái trong mã phiếu thu; kết quả điểm (lấy từ sổ điểm của PG).
- **Cột JSON của MySQL** (`meta_value`, `person_meta`, `advance_meta`, `applied_policies*`): MySQL tự sắp lại khoá và khoảng trắng → so theo **nội dung**, không so chuỗi.
- **Không làm theo vì là lỗi của POS cũ:**
  - Tổng đơn tính thuế KCT theo danh mục (AO:4580) trong khi dòng hàng ghi 0%: bản sao lấy theo PG (`TAX_NOT_DECLARED` / KCT đã chốt ở D19).
  - Phiếu thu không cộng đủ tổng đơn khi đổi hàng báo giá lệch: PG chặn từ đầu.

## 6. Việc tiếp theo

1. **Bộ dựng mẫu:** hàm `orderToMirror(order, ctx)` / `returnToMirror(...)` theo đúng tài liệu này (`tgs_pos_react/packages/pos-mirror`). Module `pos` dùng lại được nếu viết TypeScript, không thì làm mẫu để đối chiếu.
2. **Bài so khớp** ([11](11-kiem-thu-doi-chieu.md)): trên LocalWP, bán một đơn bằng POS cũ và đẩy cùng đơn đó qua bản sao, rồi so từng cột theo §2 (bỏ §5).
3. Hook phụ khi ghi bản sao ([08](08-tich-hop-wordpress-va-cache.md) §3.4): lịch sử khách (`wp_global_customer_purchase`) cho khách có SĐT; khoá lô đã xuất.
