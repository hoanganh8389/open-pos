<!-- [2026-11-24 01:10 AM Johnny Chu - Chu Hoàng Anh] SW1-8 chặn (2): đệm giá tgs_cache theo blog khi cờ local — bằng chứng. -->
# Bằng chứng — đệm giá tgs_cache theo blog khi cờ local (chặn (2) của SW1-8), 2026-11-24

## Lỗi
Nhóm `global.price` / `global.pricing` là nhóm dùng chung mạng (doc `KE_HOACH_CACHE_RUNTIME_DUNG_CHUNG.md` §4): khoá không có blog —
`p<ver>:<listId>:<sku>` (giá), `bu:<sku>` (ĐVT gốc), `list_name:<id>`. Khi có plugin `tgs_cache`, hai blog cờ `local` có bảng giá
**cùng id** (bảng riêng của mỗi blog, id tự tăng từ 1 — đúng ca G4 của SW1-10) và cùng SKU dùng chung một ô đệm →
blog đọc sau **bán theo giá / ĐVT của blog kia**.

## Sửa — `includes/cache/class-tgs-pos-cache.php` (không thuộc D002-6)
`TGS_POS_Cache::scope_prefix($group, $opts)`: với nhóm `global.price`, `global.pricing`, blog (`opts['blog_id']` hoặc blog đang đứng) ở cờ
`local` → khoá gắn `b<blog>:`; cờ `global` hoặc tsm tắt → '' (khoá **y như cũ**, I-0). `remember_many` đổi khoá qua lại nên loader của
`TGS_POS_Price_List` vẫn nhận / trả khoá gốc — không sửa tệp đường bán. Mọi lời gọi giá trong POS dùng blog đang đứng (đã rà:
global-products, stock-report-service, realtime-inventory, ajax-htsoft, policy-stats, stock-max).

## Kiểm — `tests/test-cache-gia-theo-blog-wp.php` (multisite thử, tgs_cache giả = kho chung cả mạng, khoá không blog)
Dựng ca va chạm: shop-b, shop-c cờ local, bảng giá #7770 ở cả hai, cùng SKU, giá 11.111 / 22.222, ĐVT Cái / Hộp.

| | main (đối chứng) | nhánh |
|---|---|---|
| blog 6 đọc sau blog 3 | **SAI** — thấy 11.111 (giá của blog 3) | 22.222 ✅ |
| ĐVT gốc | **SAI** — cả hai "Cái" | Cái / Hộp ✅ |
| khoá | `p2:7770:CACHET…`, `bu:CACHET…` | `b3:…`, `b6:…` ✅ |
| cờ global | — | khoá không tiền tố (như cũ) ✅ |
| kết quả | 6/9 | **9/9** |

Lượt đối chứng đầu dừng giữa chừng (bản cũ chưa có `scope_prefix`) và để lại bảng giá thử + cờ local ở blog 3, 6 — đã dọn tay
(cờ về chưa đặt, 0 gán bảng giá); test nay chạy hết và tự dọn cả trên bản cũ.

Hồi quy: census I0 🟢; `test-catalog-table-wp` 14/14 · 15/15; `test-d002-7-ten-bang-wp` 10/10 · 10/10; `test-tat-tsm-wp` 8/8 · 8/8;
`test-fallback-mapper` 24/24; `test-sale-code-bt` 20/20; MS0 ĐẠT.

## Còn lại (ghi để biết)
- Đệm **trong request** của `TGS_POS_Price_List` (`$base_unit_cache` theo SKU) không có blog — chỉ lệch nếu MỘT request đọc giá hai blog
  (switch_to_blog). POS không làm vậy; `TGS_POS_Catalog_Table::on_catalog_changed` / đổi cờ gọi `flush_cache()`.
- `tgs_cache_table_changed` không biết tên bảng `wp_N_tgs_catalog_*`; làm mới đi qua `tgs_catalog_changed` → `invalidate('global.price' / 'global.pricing')` (SW1-8a).
- Máy dev không có plugin `tgs_cache` thật — nên chạy lại test trên máy có tgs_cache (test tự dùng bản thật nếu có).
