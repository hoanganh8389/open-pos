# 08. Tích hợp WordPress: bản sao `local_ledger`, hàng rào ghi, cache

## 1. Sau khi chuyển, WordPress còn làm gì

| WP vẫn giữ | Ghi chú |
|---|---|
| Đăng nhập, user, multisite (92 site) | Cấp vé SSO cho SPA ([04](04-kien-truc-dich.md) §3) |
| **`local_ledger*` dạng bản sao** | Do endpoint mirror ghi (§3). Mọi plugin đang đọc vẫn đọc như cũ (§5) |
| [W] Danh mục, giá, tồn, lô, chính sách bán hàng, phiếu kho | Nếu D13 chọn `tgs_shop_management` làm nguồn nhóm A ([14](14-phu-luc-cho-nguon-nhom-a.md)) |
| Nội dung đào tạo, trang hướng dẫn | |
| Đăng ký tồn max (`stock-max`) | Đến giai đoạn 7 |

| WP **thôi** làm (với shop đã bật `react`) | Thay bằng |
|---|---|
| Tự ghi phiếu bán / thu / chi / hoàn vào `local_ledger*` | Module `pos` ghi PG, mirror đổ sang (§3) |
| Bộ đếm số phiếu trong options (`tgs_pos_*_seq`) | `pos_sequences` ở PG (D17: số chỉ cấp ở PG) |
| `local_cash_fund_entry` (ghi trực tiếp), `global_cash_transfer` | `pos_cash_entries` (có mirror), `cash_transfer` của kế toán (D16) |
| ~150 action `admin-ajax` của tgs_pos | REST `/api/v1/pos/*` |
| `TTCK_API` lưu payload đơn chờ QR | `pos_payment_intents` |
| `wp_tgs_pos_site_permissions` | `user_branches` |
| Bắn hook `tgs_sale_completed`, `tgs_after_order_create`, `tgs_pos_return_committed` | Không bắn nữa (§4) |

## 2. Danh mục, giá, khuyến mãi

Không thuộc phạm vi POS (D10). POS đọc qua API nhóm A ([06](06-hop-dong-api.md) §2.2-2.3).

**Cập nhật 30/10 (D13 = K, [16](16-che-do-du-phong.md)):** danh mục, giá, barcode, lô / HSD quản lý ở kế toán. Chiều đồng bộ là **kế toán → WP** (bản sao để dự phòng): WP kéo `catalog/feed/*` rồi ghi đè theo SKU vào bảng sản phẩm / bảng giá / lô; các màn sửa danh mục ở WP chuyển sang chỉ đọc. Cơ chế WP → PG ở [14](14-phu-luc-cho-nguon-nhom-a.md) §3 chỉ dùng một lần khi nạp dữ liệu ban đầu.

## 3. Bản sao `local_ledger` (D17)

> **Mở rộng 30/10 ([16](16-che-do-du-phong.md) §2):** (1) bản sao gồm cả **phiếu kho** (nhập mua, trả NCC, chuyển kho, điều chỉnh, kiểm kê) để tồn ở WP đúng khi dự phòng; (2) ghi đè **tại chỗ**, giữ nguyên `local_ledger_id` — plugin hoá đơn Viettel gắn hoá đơn theo id này; (3) thêm endpoint `POST /wp-json/tgs-pos/v1/fallback-orders` ghi đơn dự phòng bằng cùng khoá `pg:<uuid>`.

### 3.1 Luồng

```
module pos: COMMIT (đơn + pos_outbox ledger.mirror)
   → worker lấy job theo thứ tự (aggregate_id, seq)
   → mirror/ dựng snapshot đầy đủ theo định dạng local_ledger
   → POST https://<shop>/wp-json/tgs-pos/v1/ledger-mirror   (HMAC, như vé SSO)
        WP: switch_to_blog → bật cờ TGS_POS_MIRRORING → upsert trong 1 transaction MySQL
            → gọi các hàm phụ (§3.4) → tắt cờ → trả {ledger_ids}
   → worker lưu ledger_ids vào pos_ledger_map, status=ok
```

### 3.2 Hợp đồng endpoint

`POST /wp-json/tgs-pos/v1/ledger-mirror`, header `X-TGS-Signature: hex(hmac-sha256("<timestamp>.<body>", secret))`, `X-TGS-Timestamp` (lệch > 5 phút thì từ chối). Chữ ký gồm cả timestamp để không phát lại được body cũ với giờ mới (sửa 04/11 khi làm D1). Secret: `TGS_POS_MIRROR_SECRET`, thiếu thì `TGS_POS_SSO_SECRET`.

**Đã làm (D1, 04/11):** `tgs_pos/includes/class-tgs-pos-ledger-mirror.php`. Thêm so với phác thảo dưới: mỗi phiếu có `meta` (JSON → `local_ledger_meta`), `parent_role`, `item_ids_from`; bảng `{prefix}tgs_pos_mirror` nhớ `pg_id + role → local_ledger_id + version`; shop chưa bật React → 409.

```jsonc
{
  "blog_id": 12,
  "entity": "order",              // order | return | payment | cash_entry | person
  "id": "0192f…",                 // uuid PG
  "version": 3,                   // WP bỏ qua nếu version ≤ bản đã có (chống ghi đè bằng bản cũ)
  "deleted": false,               // đơn huỷ → ghi is_deleted / status như POS cũ làm
  "rows": {
    "ledger":  [ { "role": "sale", "local_ledger_type": 10, … }, { "role": "export", "local_ledger_type": 2, … } ],
    "items":   [ { "ledger_role": "export", … } ],
    "meta":    [ … ],
    "person":  { … }               // nếu khách mới / đổi thông tin
  }
}
```

- **Snapshot đầy đủ** mỗi lần, không gửi phần chênh. Lần gửi sau thay hẳn lần trước (item thừa thì xoá).
- **Khoá upsert:** `local_ledger_source_id = 'pg:<uuid>'` + `role`. Cột này hiện POS cũ để `null` (`class-tgs-pos-order-handler.php` L1382), nên dùng được mà không đụng dữ liệu cũ. `local_ledger_source` giữ `1` (POS) như cũ, để các báo cáo đang lọc theo nguồn POS vẫn thấy đơn.
- **Số phiếu** (`local_ledger_code`) lấy nguyên từ PG. WP không cấp số.
- **Trả về:** `{ledger_ids: {sale: 123, export: 124, …}, person_id}`, worker ghi vào `pos_ledger_map` ([05](05-mo-hinh-du-lieu-pg.md) §7).
- **Gom lô:** body có thể là mảng nhiều chứng từ cùng blog, khi tải cao.

### 3.3 Định dạng hàng ghi

Ghi **đúng hình dạng POS cũ đang ghi**: các loại phiếu (10 bán, 2 xuất, 7 thu, 8 chi, 11 hoàn, 3 nhập lại), meta, `person_meta`, `applied_policies`, cha / con. Như vậy công thức tồn cũ, `tgs-bc-tk`, báo cáo shop đọc ra đúng như trước.

Code dựng hàng nằm ở `modules/pos/mirror/` và dùng chung với chiều nhập lịch sử ([05](05-mo-hinh-du-lieu-pg.md) §8). Mẫu kỳ vọng lấy từ đơn thật do POS cũ ghi: cùng một đơn, bản mirror phải giống bản cũ trừ id và thời gian ([11](11-kiem-thu-doi-chieu.md)).

### 3.4 Những gì endpoint làm thêm, và không làm

| Việc | Làm? | Ghi chú |
|---|---|---|
| Ghi `TGS_Global_Customer_History` (lịch sử khách toàn quốc) | **Có**, gọi thẳng hàm | Trước đây do hook `tgs_sale_completed` kích hoạt |
| Upsert `local_ledger_person` theo SĐT trong blog | Có | |
| `do_action('tgs_sale_completed')`, `tgs_after_order_create`, `tgs_pos_return_committed` | **Không** | Tránh plugin cũ chạy lại nghiệp vụ: Viettel phát hành HĐ lần hai, bridge đẩy chứng từ lần hai, hub sync… |
| Kiểm khoá sổ `TGS_Book_Close` | Không | Mỗi handler cũ tự gọi `is_locked` / `assert_open`, endpoint này không gọi. Khoá sổ đã kiểm ở PG (`period_locks`) trước khi ghi ([01](01-hien-trang.md) §5) |
| Cấp số phiếu, trừ tồn bằng logic riêng | Không | Số từ PG. Tồn: §3.6 |
| `do_action('tgs_pos_ledger_mirrored', $entity, $ids)` | Có | Hook **mới**, cho plugin muốn biết có bản sao mới (ví dụ xoá cache) |

### 3.5 Lỗi và đối soát

- Worker thử lại với backoff (1 phút → 1 giờ). Quá 24 giờ thì báo động. Đơn vẫn hợp lệ ở PG, chỉ là WP chưa thấy.
- Các job phụ thuộc bản sao (`einvoice.issue` khi còn dùng plugin Viettel) chỉ chạy sau khi `pos_ledger_map.status = ok`.
- `ledger.reconcile` hằng đêm, theo từng blog và ngày: so số phiếu, tổng tiền, số dòng giữa PG và `local_ledger` (lọc `local_ledger_source_id LIKE 'pg:%'`). Lệch thì đẩy lại snapshot. Có dòng `pg:%` mà PG không có thì báo động, vì như vậy là có ai đó đã ghi qua hàng rào.
- `/api/v1/pos/health` có "độ trễ mirror" ([04](04-kien-truc-dich.md) §9).

### 3.6 Bản sao và tồn kho

- **[K]** Tồn ở PG. Các dòng phiếu xuất (loại 2) trong bản sao chỉ phục vụ báo cáo và công thức tồn cũ. Công thức cũ sẽ ra **đúng** số tồn của PG, miễn là phiếu kho (chuyển kho, điều chỉnh) cũng được mirror. Nếu không, màn tồn WP cũ sẽ lệch, và phải ghi rõ là "không dùng nữa".
- **[W]** `tgs_shop_management` tính tồn từ chính `local_ledger`. Khi đó **lần mirror ghi phiếu xuất chính là lần trừ tồn thật**. Luồng:
  1. lúc chốt đơn, module `pos` gọi `reserve` bên WP (giữ chỗ có hạn, [04](04-kien-truc-dich.md) §5);
  2. mirror ghi phiếu xuất và **nhả phiếu giữ chỗ trong cùng transaction MySQL**;
  3. vì vậy không có job `stock.confirm` riêng, và không trừ hai lần.

  Nếu mirror trễ quá hạn giữ chỗ thì phiếu giữ được **gia hạn** chứ không tự nhả. Đơn đã bán, nên hàng chắc chắn đã đi.

## 4. Engine phụ thuộc PHP

| Engine | Hiện trạng | Kế hoạch |
|---|---|---|
| **Khuyến mãi** `tgs_selling_policy` | `class-selling-policy-engine.php` 3.350 dòng PHP + `pos-promotion.js` 224KB phía client. Có khoảng 12 loại: buy_x_get_y, buy_any_lowest_gift, buy_product_get_product, gift_by_amount, grand_opening, birthday, points_redemption, order_total_gift, loyalty_points, fixed_price, percent_discount, batch_price. Engine đọc `local_ledger_person` để ra `user_wp_id` (sinh nhật, điểm) | **Đã chốt D14:** port sang TS trong `@tgs/pos-core`, chạy ở client và module `pos`. Dữ liệu sinh nhật / điểm lấy từ bên giữ khách (Q17) và loyalty (Q5). Trong lúc port, có thể dựng endpoint WP `POST /wp-json/tgs-pos/v1/promotions/evaluate` (HMAC) **chỉ để chạy song song so kết quả** ([11](11-kiem-thu-doi-chieu.md)), không dùng để bán |
| **Hoá đơn điện tử** `tgs-viettel-invoice` | Nghe `tgs_sale_completed` / `tgs_pos_return_committed`, đọc `local_ledger*`, có khoảng 20 AJAX | Q3. Nhờ bản sao có hai đường: (a) **giữ plugin**, job `einvoice.issue` gọi một endpoint mới của plugin (thay hook) sau khi mirror xong, plugin đọc `local_ledger` như cũ; (b) port sang `pos/einvoice`. Đề xuất: (a) để thí điểm sớm, (b) làm sau. **Chốt 04/11 (Q3): (a) sửa lại** — phát hành bằng tay từ màn C5 React gọi REST plugin; người mua + cờ < 24 tháng nằm trong đơn PG; hoàn → kích theo bản sao phiếu hoàn ([10](10-cau-hoi-mo.md) Q3) |
| **QR VietinBank** `thanh-toan-chuyen-khoan` | `TTCK_API` (tạo / huỷ / thay payment, set / get payload), `TTCK_VietinBank_API` (tra GD) | Q2. Đề xuất: port phần tạo QR + tra GD sang `pos/payments`, nhận webhook ngân hàng nếu có |
| **Loyalty** `tgs_loyalty_points` | POS chỉ xem trước điểm và đọc số dư; **chưa rõ ai cộng điểm thật** | Q5. Nếu điểm đang được cộng từ hook / cron đọc `local_ledger`, bản sao giữ được hành vi đó |
| **Material Policy**, Sale Guard, Unit Normalizer, giá (`class-tgs-pos-price-list.php`) | PHP trong tgs_pos | Port sang TS trong `@tgs/pos-core` (logic nhỏ, đã có tài liệu `GIA_VA_DON_VI_TINH.md`). Dữ liệu đầu vào (bảng giá, vật tư) do nhóm A cung cấp |

## 5. Plugin WP khác đang đọc `local_ledger*`

Kết quả grep ngày 23/10/2026: số file PHP có nhắc `local_ledger`, theo từng plugin. Nhờ D17, cột cuối phần lớn là "giữ nguyên".

| Plugin | Số file | Dùng làm gì | Xử lý khi shop đã chuyển |
|---|---|---|---|
| `tgs_shop_management` | 95 | Schema; màn quản trị phiếu nhập / xuất / kiểm kê / mua hàng; chuyển kho global; khoá sổ; lịch sử khách toàn quốc; API sales | **Đọc:** giữ nguyên. **Ghi:** màn nào ghi phiếu bán / thu / chi / hoàn thì bị hàng rào chặn (§6). Phiếu kho: theo D13 / D16. Phiếu nhập mua / trả NCC: Q6 |
| `tgs-shop-report` | 42 | Báo cáo shop | Giữ nguyên |
| `tgs_purchase_management`, `tgs_purchase_blueprint` | 11 + 3 | Mua hàng, nhập kho | Giữ nguyên (Q6) |
| `tgs-pos-sync`, `tgs-hub-api` | 10 + 6 | Đồng bộ offline / Hub cũ | **Bỏ** |
| `tgs_rollup_analytics`, `tgs_json_rollup` | 7 + 4 | Gộp số liệu | Giữ nguyên |
| `tgs_selling_policy` | 6 | Engine (tra `user_wp_id`), báo cáo đối soát KM | Engine: D14. Báo cáo: giữ nguyên |
| `tgs_email_report` | 5 | Email báo cáo | Giữ nguyên |
| `tgs_accounting_bridge` | 5 | Bắt ghi `local_ledger`, đẩy chứng từ | **Phải sửa**: bỏ qua dòng do bản sao ghi (§7) |
| `tgs-viettel-invoice` | 5 | Hoá đơn | **Phải sửa** cách kích hoạt (§4, Q3) |
| `tgs-bc-tk` | 3 | BC thuế, `vat_rows_for_export` | Giữ nguyên |
| `tgs_cache` | 3 | Hook xoá cache | Giữ; nghe thêm `tgs_pos_ledger_mirrored` |
| `tra-cuu-hoa-don-dien-tu` | 2 | Tra cứu HĐĐT công khai | Giữ nguyên nếu Q3 chọn (a) |
| `tgs_outbound_scan_check` | 2 | Kiểm hàng xuất | Giữ nguyên |
| `tgs_money_voucher` | 2 | Chuyển quỹ cũ | Bỏ (đã thay bằng `cash_transfer`) |
| `tgs_htsoft_agent`, `tgs_htsoft_api`, `tgs_htsoft_danhmuc` | 2 + 1 + 1 | HTsoft (đã ngừng) | Bỏ |
| `tgs_backup_restore` | 2 | Sao lưu | Giữ; thêm sao lưu PG (đã có `scripts/sao-luu.sh`) |
| `tgs_loyalty_points`, `tgs_product_identifier` | 1 + 1 | | Giữ nguyên; Q5 |

"Giữ nguyên" vẫn cần **chạy thử** trên shop thí điểm: mở từng báo cáo, so với số liệu của POS cũ ([11](11-kiem-thu-doi-chieu.md)).

**Hook POS bắn ra và bên nghe:**

| Hook | Bên nghe | Sau khi chuyển |
|---|---|---|
| `tgs_after_order_create` | `tgs-pos-sync`, `tgs_htsoft_agent` | Không bắn; hai bên nghe đều bỏ |
| `tgs_sale_completed` | `tgs-viettel-invoice`, `TGS_Global_Customer_History`, `class-tgs-api-sales` | Không bắn. Viettel: job `einvoice.issue`. Lịch sử khách: endpoint mirror gọi thẳng. `class-tgs-api-sales`: kiểm xem còn ai dùng, nếu còn thì nghe `tgs_pos_ledger_mirrored` |
| `tgs_pos_return_committed` | `TGS_POS_Return_Payment`, `tgs-viettel-invoice` | Không bắn. Phiếu chi hoàn đã có trong snapshot; HĐ điều chỉnh: job `einvoice.adjust` |
| `tgs_pos_credit_sale_written`, `tgs_pos_qr_manual_confirmed`, `tgs_pos_shift_close_forced`, `tgs_pos_sale_blocked`, `tgs_pos_sale_bill_finalized` | `tgs_audit_log` | `pos_audit_log` |
| `tgs_global_transfer_changed` | bridge | Theo bên giữ tồn (D16) |

## 6. Hàng rào ghi

Mục tiêu: với shop có `tgs_pos_engine = react`, **chỉ endpoint mirror được ghi** chứng từ bán vào `local_ledger*`. Như vậy PG luôn là nguồn gốc, bản sao không bao giờ bị sửa ngoài luồng.

1. **Chặn ghi.**
   - Thêm filter `query` trong `tgs_pos` (giống cơ chế của bridge). Câu `INSERT / UPDATE / DELETE` vào `wp_{n}_local_ledger*` của blog đó bị chặn nếu chạm các loại phiếu bán / thu / chi / hoàn (10, 11, 7, 8 và loại 2 / 3 có cha là 10 / 11) hoặc `local_ledger_person`, **trừ khi** cờ `TGS_POS_MIRRORING` đang bật. Bị chặn thì trả lỗi và ghi log `tgs_pos_write_fence`.
   - Ngoại lệ: script nhập lịch sử / quay lui, có cờ riêng.
   - Phiếu kho (loại 1, 5, 6, 12-15, 21): [W] không chặn, vì `tgs_shop_management` vẫn là chủ. [K] chặn nốt, chỉ mirror được ghi.
   - Option `tgs_pos_*_seq`: chặn `update_option` với blog đó.
2. **Đóng AJAX cũ.** Các action AJAX ghi của tgs_pos trả `{success:false, code:'moved_to_api'}` với shop đó.
3. **Chuyển trang.** Trang `pos-*` cũ chuyển hướng 302 sang route React tương ứng.
4. **Promo-split và các màn khác** ghi thẳng phiếu bán (`tgs-viettel-invoice` tách dòng KM, màn sửa phiếu của `tgs_shop_management`): bị hàng rào chặn. Mỗi chức năng cần một trong hai hướng: chuyển sang gọi API, hoặc tắt với shop đã chuyển. Danh sách cụ thể: [01](01-hien-trang.md) §5.

## 7. `tgs_accounting_bridge`

| Phần | Sau khi chuyển |
|---|---|
| Bắt `query` + mapper `sale` / `sale_return` / `customer_payment` | **Phải bỏ qua dòng do mirror ghi**, vì chứng từ đã sinh ở PG (D6). Hai lớp chặn: (1) cờ `TGS_POS_MIRRORING` đang bật thì return sớm; (2) dòng có `local_ledger_source_id LIKE 'pg:%'` thì bỏ qua (phòng khi ghi lại từ script). Vẫn chạy bình thường cho shop chưa chuyển và cho phiếu WP còn lại (Q6) |
| `cash_transfer` | Chuyển sang `pos/cash` (D16) |
| SSO nhúng kế toán vào WP admin | Giữ, mở rộng thêm cho POS (vé SSO) |
| Gate kéo `tgs-acc/v1/pending` (sổ thuế `consumer=tax`) | Sổ thuế là bản cài riêng (`BOOK_MODE=tax`). Đơn POS cần sang sổ thuế bằng job API → API (Q7) |
| Cấu hình API URL / key, client | Dùng lại cho client `TGS_POS_Api` (§8) và cho secret HMAC của mirror |

## 8. Cache phía WordPress

Nhờ bản sao, plugin WP đọc thẳng `local_ledger` mà không cần gọi API. Cache chỉ còn cần cho số liệu **không** có trong bản sao.

- Client PHP `TGS_POS_Api` (đặt trong `tgs_accounting_bridge`, cạnh `TGS_Acc_Api_Client`):
  - `get($path, $query, $ttl)` dùng `tgs_cache_remember` (Redis 7.4 đang có trên web .106);
  - khoá cache theo `branch + path + hash(query)`;
  - xoá theo nhóm khi nhận `tgs_pos_ledger_mirrored`.
- **TTL gợi ý:** báo cáo trong ngày 60 giây, ngày đã qua 1 giờ, cấu hình 10 phút.
- **Không bao giờ** dùng cache phía WP cho quyết định ghi (tồn, tiền, số phiếu).
