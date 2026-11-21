# PHASE-001 (tgs_pos) · 40 — Master checklist

<!-- [2026-11-21 07:30 PM Johnny Chu - Chu Hoàng Anh] Rà soát theo ADR-OKT-1 I-0 (open-pos-backend PHASE-002 doc 30): luồng bán, logic bán hàng và sổ giữ nguyên; sửa thẳng trạng thái T1, T2, T3, T5, T6, N3, EVT, P3. -->

> ☐ chưa làm · 🟡 có mã + test · ✅ có bằng chứng chạy thật · ⛔ chờ chủ / repo khác · ⏸ hoãn · ❌ huỷ.
> Nơi giữ trạng thái **duy nhất** của `P001-*`. Mốc M1–M5 theo bản đồ chương trình (tsm `05-CHUONG-TRINH-3-REPO.md`).

<!-- [2026-11-21 02:20 PM Johnny Chu - Chu Hoàng Anh] PHASE-001 (tgs_pos) W0. -->

## B0 — tài liệu
| ID | Việc | Doc | Trạng thái |
|---|---|---|---|
| P001-W0 | Bộ hồ sơ phase + khảo sát máy 21/11 | — | 🟡 2026-11-21 02:20 PM |
| P001-DOC | Phụ chú D13 ở `docs/ke-hoach-react-api/*` (00, 10, 16, 08, 13 và các file ở 10 §9); `13-fake-api.md` đổi tên bảng sang theo blog | 10 §9 | ☐ (M1) |

## M1 — Standalone: đọc bảng theo blog
| ID | Việc | Doc | Trạng thái |
|---|---|---|---|
| P001-T1 | 10 helper tên bảng (`TGS_POS_Global_Products::*_table`, `TGS_POS_Price_List::*_table`, `TGS_POS_Material_Policy::*_table`, stock-max `global_product_table`) → `tgs_catalog_table($kind, $blog_id)`; bỏ `ensure_global_product_source()` `require_once` theo đường dẫn | 10 §1.1 | ⛔ chờ tsm S001-C11 · ⚠️ **chỉ đổi tên bảng** (ngoại lệ D002-7 của ADR-OKT-1): không đổi truy vấn / lọc / tính; ca bán chuẩn trước–sau giống hệt; cờ lùi `tgs_catalog_store` |
| P001-T2 | 9 chỗ vượt helper + 7 fallback `defined(...) ?: 'wp_global_*'` + `promo-migrate::TABLE` dùng helper; `wp_` viết cứng ở lô / policy / training → `$wpdb->base_prefix`; `--check=G0` (tsm) với `--pos=` ra 0 | 10 §1.3, §8 | ☐ · ⚠️ **chỉ đổi tên bảng** (D002-7), như T1 |
| P001-T3 | `TGS_POS_Price_List`: `current_id($blog)` đọc `tgs_price_list_id` của blog (tsm) rồi bảng giá theo prefix; giữ luật DM14 (hàng chính → giá công ty, thiếu → công ty); `unit_base` theo blog; cache `global.price` / `global.pricing` thêm `blog_id` + `tgs_catalog_version` vào khoá | 10 §1.2 | ⛔ chờ tsm S001-C11 · ⚠️ phần **tên bảng** theo D002-7; ❌ **bỏ phần luật DM14**: luật áp ở bộ kéo tsm, ghi sẵn vào bảng giá (D002-8) |
| P001-T4 | 22 chỗ báo cáo dùng `get_blog_prefix($blog_id)` cho ledger phải truyền cùng `$blog_id` vào helper catalog / giá; 3 AJAX (`ajax-return:42`, `ajax-exchange-return:28`, `ajax-policy-stats:30`) kiểm quyền trên blog đích trước khi `switch_to_blog` | 10 §4 | ☐ |
| P001-T5 | Bỏ `TGS_POS_Index_Helper::ensure_search_indexes()` khỏi `search_products()` (index do tsm tạo); `get_all_products_for_search()` thiếu `local_ledger_item` → trả rỗng + log, không dump toàn mạng; thuế NULL → `tgs_default_vat_rate($blog)` thay `tax_missing=1` | 10 §1.2, §6 | ❌ **huỷ** 21/11 07:30 PM: đổi hành vi màn bán (I-0). Index do tsm tạo, không sửa `search_products()` / `get_all_products_for_search()` |
| P001-CACHE | Lắng `tgs_catalog_changed($blog, …)`: xoá `tgs_pos_all_products_v9_<blog>_*`, `tgs_pos_search_rows_*`, `TGS_POS_Cache::invalidate('global.price'\|'global.pricing')`, `TGS_POS_Price_List::flush_cache()`; thêm `tgs_catalog_version` vào khoá v9 | 10 §1.4 | ⛔ chờ tsm S001-C5 |
| P001-T6 | Smoke test bộ 3 plugin trên multisite mới: G1–G4 không fatal khi thiếu Viettel / loyalty / tgs-bc-tk / `TTCK_API` (đường tiền mặt); liệt kê fatal còn lại ở thanh toán QR | 10 §5 | ☐ · đổi nghĩa: gỡ bridge thì **không fatal**, màn quản trị báo chưa kết nối; POS vẫn bán (I-0) |

## M3 — Đồng bộ: mã lạ thì kéo
| ID | Việc | Doc | Trạng thái |
|---|---|---|---|
| P001-N3 | `TGS_POS_Order_Mapper::catalog()` đọc `tgs_catalog_table('product', $blog)`; thiếu SKU và `tgs_okt_connected($blog)` → `TGS_Acc_Catalog_Pull::run($blog, ['reason'=>'unknown_sku','skus'=>…])` → thử lại một lần → 422 như cũ. Áp cho `/ketoan-events` (sau `switch_to_blog` :142) và `/fallback-orders` | 10 §7 | ❌ **huỷ** 21/11 07:30 PM: `class-tgs-pos-order-mapper.php` thuộc danh mục cấm sửa (D002-6). Mapper giữ trả 422; kế toán tự gửi lại; bộ kéo 5 phút đưa mã về |
| P001-EVT | `blog_for_branch()` thành vỏ: nhận `blog_id` do bridge (C5) truyền; không quét mọi site | 10 §7 | ⛔ chờ bridge B001-C5 · ⚠️ chỉ đổi cách **tìm blog** cho sự kiện vào; cách ghi sổ giữ nguyên; ca đơn React → bản sao trước–sau giống hệt |

## M5 — POS React cả hai chế độ
| ID | Việc | Doc | Trạng thái |
|---|---|---|---|
| P001-P3 | React shell truyền `catalogSource = ketoan \| wp` theo `tgs_okt_connected($blog)`; client React đọc `/pos/catalog/snapshot` (kế toán) hoặc `/wp-json/tgs-shop/v1/catalog/snapshot` (tsm) | 00 P001-9 | ❌ **huỷ** 21/11 07:30 PM: React giữ nguồn danh mục hiện tại (I-0, D002-1) |
| P001-G | Chạy ca golden G2–G4, G7, G9, G14 trên multisite thử (script của tsm S001-G6) | 70 | ☐ |
