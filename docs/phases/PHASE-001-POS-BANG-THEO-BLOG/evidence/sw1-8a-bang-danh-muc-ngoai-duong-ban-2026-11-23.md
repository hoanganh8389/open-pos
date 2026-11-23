<!-- [2026-11-23 11:59 PM Johnny Chu - Chu Hoàng Anh] SW1-8a — bằng chứng (I-7). -->
# SW1-8a — POS đọc bảng danh mục theo cờ của blog, NGOÀI tệp đường bán (P001-T1 / T2 phần ngoài D002-6, P001-CACHE) — 23/11/2026

Chủ chốt 23/11: SW1-8 **làm đủ, chừa đường thanh toán** — tách hai PR: (a) ngoài tệp cấm (PR này); (b) đổi tên bảng theo D002-7 trong
`class-tgs-pos-global-products.php` + `class-tgs-pos-price-list.php`. **Không chạm** `class-tgs-pos-order-handler.php`, `class-tgs-pos-ajax-order.php`,
`class-tgs-pos-order-mapper.php` (đường thanh toán / ghi sổ) → shop bật danh mục riêng vẫn **chưa** dùng thật được cho tới khi chủ mở phần đó.

## Đổi gì
- `includes/class-tgs-pos-catalog-table.php` (mới), nạp ngay sau lớp bao site:
  - **Dự phòng `tgs_catalog_table()`** khi tsm tắt / bản cũ: trả bảng mạng như trước (`{base_prefix}global_*`). Khai ở `plugins_loaded` vì tgs_pos nạp
    **trước** tsm (thứ tự chữ cái) — khai sớm sẽ giành tên hàm của tsm.
  - **Huỷ đệm theo `tgs_catalog_changed`** (tsm phát sau mỗi lần ghi): `TGS_POS_Price_List::flush_cache()`, nhóm `global.price` / `global.pricing`,
    danh sách hàng màn bán `tgs_pos_all_products_v9_<blog>_<policy>` (khoá dựng đúng công thức, đổi blog qua `TGS_POS_Site`). Đệm tìm kiếm
    `tgs_pos_search_rows_v2_*` khoá md5 — không liệt kê được, tự hết 60 giây như cũ.
- Đổi tên bảng → `tgs_catalog_table()` ở 9 tệp ngoài đường bán (12 chỗ): danh sách hàng theo tồn (`ajax-product`, truyền `$blog_id` như sổ cùng hàm),
  báo cáo tồn (`lookup_code` truyền `$blog_id`), BCTK, bán theo nhóm, tồn tức thời, đối soát, xuất điều chỉnh, stock-max (helper + repository).
- **Chừa có chủ ý** (chạy ngay trong lúc bán / ghi sổ): `material-policy` (lọc `tgs_pos_validate_order_products`), `manual-promotion-fallback`,
  `dup-sale-guard`, `return-service` (sổ trả hàng); `index-helper` (T5 huỷ — I-0).

## Kiểm
| Kiểm | Kết quả |
|---|---|
| `tests/test-catalog-table-wp.php` (mới) — multisite shop-b | **15/15**: hàm của tsm thắng (tgs_pos nạp trước); dự phòng trả bảng mạng; tiến trình **không có tsm** → `wpx_global_product_name` / `wpx_global_htsoft_unit_base`; cờ global → stock-max / tra mã / cây nhóm đọc bảng mạng, không thấy mã / nhóm riêng; cờ local → thấy; `tgs_catalog_changed` (đường tsm thật) xoá đệm v9 của blog + làm mới `global.price` / `global.pricing`; blog khác đổi → xoá đúng khoá blog đó, blog đang chạy không đổi; tắt cờ (`tgs_catalog_store_changed`) cũng xoá đệm |
| cùng test — WordPress một site | **14/14** (không có ca blog khác) |
| **đối chứng**: 9 tệp về bản `main` | **sai 3** — mọi ca cờ local |
| census **I0** (`--check=I0 --pos`) | 🟢 — không tệp D002-6 nào bị chạm |
| MS0 (open-pos) · `pos-site-test` · `test-price-rules` · `test-promo-migrate` | 0 · 2/2 · PASS · PASS |
| `test-fallback-mapper` · `test-sale-code-bt` (cần WordPress — chạy trong container) | 24/24 · 20/20 |
| ma trận ba mô hình · **I-0** ca bán chuẩn (so với SW1-7) | 0 sai · giống hệt cả 6 ảnh |
| G0 (POS) | 96 → **83** (gồm 6 dòng tên bảng mạng của tệp dự phòng — điểm thắt) |
