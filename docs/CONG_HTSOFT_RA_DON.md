# Cổng HTsoft trước khi ra đơn

> HTsoft là gốc giá / thuế / tên / ĐVT. Dữ liệu đồng bộ về (catalog, bảng giá,
> cache) **chưa chắc mới nhất** — nên bước cuối, ngay trước khi tạo phiếu và đẩy
> sang HTsoft, **máy chủ tự hỏi HTsoft** rồi mới cho ra đơn.
>
> Code: `functions/class-tgs-pos-htsoft-price-guard.php` · gọi tại
> `TGS_POS_Ajax_Order::save_order()` (một cửa cho bán thường + đổi trả), trước cổng thuế.

## 1. Luồng

```
Thu ngân bấm Thanh toán
  └─ trình duyệt: ensureCartReady({force}) → get_converter_configs live=1  (giá/tên/thuế HTsoft, tự sửa giỏ)
       └─ lỗi mạng / HTsoft lỗi ở bước này → trình duyệt vẫn cho đi tiếp   ← LỖ HỔNG CŨ
  └─ máy chủ save_order
       ├─ CỔNG HTsoft (mới) ── hỏi HTsoft: priceByKho + metaByCodes
       │     ├─ lệch  → CHẶN, báo từng dòng; trình duyệt tự chạy lại ensureCartReady(force)
       │     │          (nạp giá HTsoft vào giỏ, hiện bảng thay đổi) → thu ngân xác nhận → bấm lại
       │     ├─ khớp  → đi tiếp
       │     └─ HTsoft không trả lời / kho không có giá → VẪN BÁN (ghi nhật ký)
       ├─ cổng thuế, tổng tiền (đọc catalog ĐÃ ghi ngược thuế HTsoft)
       └─ tạo phiếu → push_order → createRetail (HTsoft)
```

## 2. So cái gì (chốt 29/09/2026)

| Kiểm | Cách so | Lệch thì |
|---|---|---|
| Thuế suất / KCT của mã | HTsoft `MATHANG.THUE` + `TAXID=KCT` vs catalog `global_product_tax/_is_kct` | Chặn (KCT ↔ 0% cũng là lệch) |
| ĐVT đang bán | **Bảng gốc quy đổi** (`global_htsoft_unit_base`, màn tgs_htsoft_stock_converter — cache `global.pricing`). KHÔNG dùng `global_product_unit`. Mã chưa có Bảng gốc → so với `MATHANGUNITGRID` HTsoft như cũ | Không có trong Bảng gốc → chặn ("Bảng gốc quy đổi không có ĐVT này"). Có trong Bảng gốc mà HTsoft không có ĐVT cùng tên → cho qua (không so giá dòng đó) |
| Giá GỐC theo ĐVT bán (gồm thuế, **trước** chiết khấu) | `round(price × tỉ lệ × (1 + thuế%))` vs HTsoft `priceByKho` (cùng luật hàng chính/thường) | Chặn nếu chênh > 1đ và > 0,05% |
| Tên | — | Không chặn, ghi ngược catalog |
| **Hàng chính** (`MATHANG.MAINITEM`) | Đọc THẬT từ HTsoft cùng lúc với giá (`priceByKho`) + `metaByCodes` | Giá chốt luôn theo cờ HTsoft; ghi ngược `global_product_is_main` khi lệch → gói giá POS tính lại ngay |
| Cấm bán (MHTID=5) / được xuất điều chỉnh (BIT1) | **Không** hỏi HTsoft ở bước cuối (chốt 29/09) | Dùng bản đồng bộ `global_product_htsoft_type/_bit1` do tgs_htsoft_pull kéo về cùng SP |

- **Chuẩn hoá tên ĐVT (01/10/2026):** `save_order` gọi `TGS_POS_HTsoft_Price_Guard::normalize_units()`
  TRƯỚC cổng: tên ĐVT giỏ gửi lên được đưa về đúng tên Bảng gốc (khớp bỏ hoa/thường + NFC; không khớp
  tên thì theo tỉ lệ nếu đúng MỘT ĐVT cùng tỉ lệ). Phiếu + đẩy HTsoft dùng tên đã chuẩn hoá. Lý do: giỏ
  (`pos-order.js`, `selectedSaleUnit || baseSaleUnit || item.unit`) có lúc lùi về `global_product_unit`
  ("túi") trong khi Bảng gốc/HTsoft là "Túi" → bị chặn oan "HTsoft không có ĐVT này".
- Bỏ qua: dòng quà, dòng giá 0 (mã Z). Chiết khấu/khuyến mãi là của mình — không so.
- Tên/thuế HTsoft **luôn** được ghi ngược về catalog trước khi so — lần thanh toán lại dùng đúng.
- Site **tắt đẩy** HTsoft → không kiểm.
- Luật giá: `TGS_POS_Price_List::resolve_unit_prices()` — dùng CHUNG với
  `TGS_HTsoft_Invoice::priceByKho()` (connector), không còn hai bản luật.

**"Chặn" nghĩa là không ra đơn theo giá cũ** — không phải shop không bán được: giỏ TỰ cập
nhật giá HTsoft theo từng ĐVT + hiện bảng thay đổi, thu ngân bấm Thanh toán lại là ra đơn.
Thuế cũng vậy (thuế HTsoft đã được ghi ngược về catalog trước lần bấm lại).

## 3. Chế độ — đổi tức thì, không cần deploy

**Để mặc định `block`** — đúng ý "HTsoft là gốc, lệch thì tự cập nhật giỏ". `log` ra đơn
luôn theo giá cũ (chỉ ghi nhật ký) — chỉ dùng khi cần tắt tạm lúc sự cố.

```php
update_site_option('tgs_pos_htsoft_price_guard_mode', 'block'); // mặc định: lệch → chặn
update_site_option('tgs_pos_htsoft_price_guard_mode', 'log');   // lệch → ghi nhật ký, VẪN BÁN
update_site_option('tgs_pos_htsoft_price_guard_mode', 'off');   // không kiểm
```

Nhật ký: kênh JSONL `htsoft_price_guard` của từng shop (`TGS_POS_Jsonl_Log`),
có `reason` = `lech` | `kho_khong_co_gia`, `blocked`, `kho`, danh sách dòng lệch.

## 4. Trước khi bật trên server — BẮT BUỘC rà

```bash
php wp-content/plugins/tgs_pos/tools/audit-htsoft-gia.php --csv=/root/lech-gia.csv
```

Chỉ đọc. Mỗi shop BẬT đẩy: so mọi mã có giá (ĐVT bán chính) đúng như cổng so.
Kết quả thử ở local (dữ liệu HTsoft thật, 800 mã):

| Shop | Kho | Bảng giá local | Dòng | Lệch | Nguyên nhân |
|---|---|---|---:|---:|---|
| 1 | HOTGS (HTsoft: BG cty TGS) | BG Phú Thọ | 333 | 99 | Bảng giá gán ở local ≠ bảng giá kho bên HTsoft |
| 3 | CNTEST | BG Hải Phòng | 352 | 16 | Giá lệch |
| 4, 5 | `a`, `b` | — | — | — | Kho không có trên HTsoft |

**Shop nào còn lệch nhiều → sửa cấu hình trước** (gán bảng giá đúng với
`KHO.PRICEGROUPID` / khai giá công ty cho hàng chính), hoặc để chế độ `log` vài
ngày rồi xem nhật ký, xong mới chuyển `block`.

## 5. Sửa kèm (29/09/2026)

- **connector** `TGS_HTsoft_Invoice::priceByKho` trước dùng LUẬT CŨ (hàng chính về giá
  kho khi công ty không có giá; hàng thường không quy đổi) → nay dùng chung
  `resolve_unit_prices()`. Tách `priceComponentsByKho()` (dữ liệu thô) + lấy ĐỦ ĐVT
  từ `MATHANGUNITGRID`. Sửa lỗi: kho áp chính bảng giá công ty → hàng chính ra null.
- `TGS_POS_Ajax_HTSoft::apply_meta_writeback()` (ghi ngược tên/thuế) báo tầng cache.

## 6. Test

```bash
php wp-content/plugins/tgs_pos/tests/test-price-rules.php        # luật giá (10 ca)
php wp-content/plugins/tgs_pos/tests/test-htsoft-price-rule.php  # connector cùng luật (7 ca, client HTsoft giả)
php wp-content/plugins/tgs_pos/tests/test-htsoft-price-guard.php # cổng so sánh (10 ca)
```
