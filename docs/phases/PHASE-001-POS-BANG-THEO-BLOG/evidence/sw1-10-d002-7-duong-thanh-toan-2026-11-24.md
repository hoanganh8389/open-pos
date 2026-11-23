<!-- [2026-11-24 12:30 AM Johnny Chu - Chu Hoàng Anh] SW1-10 — D002-7 đường thanh toán: bằng chứng. -->
# Bằng chứng — D002-7 đường thanh toán đọc bảng theo cờ của blog (SW1-10), 2026-11-24

Chủ chốt 23/11 (trả lời câu hỏi SW1-10): **sửa đường thanh toán theo D002-7** — thay quyết định "chừa đường thanh toán" của SW1-8.

## Vì sao
Ca vàng SW1-10 (open-pos-backend `tools/golden/sw1-10-g1-g4.sh`): blog bật `local` thì chốt đơn bị chặn "Chưa khai thuế suất … không có trong danh mục sản phẩm",
vì đường chốt đơn đọc bảng mạng. Trùng id với bảng mạng thì đơn lưu với **thuế của mã mạng** mà không báo.

## Đổi — chỉ biểu thức tên bảng → `tgs_catalog_table('product')`
| Tệp (D002-6) | Chỗ |
|---|---|
| `functions/ajax/class-tgs-pos-ajax-order.php` | `get_catalog_tax_map`: `FROM wp_global_product_name` (viết cứng `wp_`) |
| `functions/class-tgs-pos-order-handler.php` | tìm SKU theo id: `{base_prefix}global_product_name`; dòng mặt hàng: `'wp_global_product_name'` |
| `includes/class-tgs-pos-order-mapper.php` | `catalog()`: giữ dạng `defined(…) ? … : …`, hai nhánh `tgs_catalog_table('product')` |

Cờ `global` → `tgs_catalog_table('product')` = `{base_prefix}global_product_name` = bảng như cũ (cờ lùi). tsm tắt → hàm dự phòng của POS trả bảng mạng.

## Kiểm
- Census `--check=I0`: 🟢 3 tệp "chỉ đổi tên bảng (D002-7)".
- **Ca bán chuẩn trước (main) / sau (nhánh), cờ global**, đơn 1 Cái 900000002 × 11.000 tiền mặt:
  okt-wp1 phiếu #42 ↔ #45 🟢 **giống hệt**; okt-wp shop-a #300 ↔ #303 🟢 **giống hệt**.
  (Ca chạy sau 00:00 — mu-plugin TẠM trên máy dev mở khung giờ bán `tgs_pos_sale_window` 00:00–23:59, gỡ sau khi chạy.)
- Ca vàng G1–G4 (3 site mới, cờ local, id mặt hàng của A / B từ 50001 / 60001 — không có ở bảng mạng): **62 đạt / 0 sai**;
  trước khi sửa: G3, G4 chặn ở chốt đơn (53 / 7). Dòng sổ của đơn A trỏ id 50001 = mã của A.
- Hồi quy: `test-catalog-table-wp` 14/14 · 15/15; `test-d002-7-ten-bang-wp` 10/10 · 10/10; `test-tat-tsm-wp` 8/8 · 8/8 (tsm bật), 6/6 (tsm tắt);
  `test-fallback-mapper` 24/24; `test-sale-code-bt` 20/20; MS0 ĐẠT.
