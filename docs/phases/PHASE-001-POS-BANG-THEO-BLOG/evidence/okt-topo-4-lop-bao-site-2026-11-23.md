<!-- [2026-11-23 06:10 PM Johnny Chu - Chu Hoàng Anh] OKT-TOPO-4 — bằng chứng (I-7). -->
# OKT-TOPO-4 — lớp bao kiểu cài `TGS_POS_Site` ở open-pos (open-setup 80 §4, P3) — 23/11/2026

Luật tối thượng P-0 mô hình "một cửa hàng". Cùng API với `TGS_Acc_Site` (bridge) và `TGS_Shop_Site` (open-pos-backend #50). open-pos
giữ chạy độc lập với open-pos-backend nên có bản lớp bao riêng.

- `includes/class-tgs-pos-site.php`: multisite chuyển **thẳng** sang hàm WordPress gốc, cùng tham số (hành vi không đổi); một site chỉ
  blog hiện tại. Nạp đầu tiên trong `bizgpt-pos.php`.
- **64 lời gọi thẳng ở 23 tệp** thay bằng lớp bao (tài liệu 80 đếm ~63).
- **Không chạm tệp đường bán D002-6** (I-0). Hai tệp trong danh mục có lời gọi multisite — `includes/class-tgs-pos-ketoan-events.php` (5),
  `includes/class-tgs-pos-ledger-mirror.php` (2) — **để nguyên**: mọi lời gọi ở đó đã nằm sau `is_multisite()` nên không fatal ở một site.
  Census miễn đúng hai tệp này.

## Kiểm (okt-wp multisite + okt-wp1 một site ⇄ okt-thu)
| Kiểm | Kết quả |
|---|---|
| `tests/ms0-census-test.php` (mới) | main 64 → **0** lời gọi thẳng (207 tệp, miễn 2 tệp D002-6) |
| `tests/pos-site-test.php` (mới) | một site 10/10 · multisite chuyển thẳng đúng hàm, đúng tham số |
| census **I-0** `PHASE-002-i0-census.selfcheck.mjs --check=I0` | 🟢 XANH (27 tệp đổi, 0 tệp D002-6) |
| WP thật nạp lớp bao | okt-wp: multisite, `sites()` = 4 · okt-wp1: một site, `sites()` = 1 |
| Ma trận ba mô hình (OKT-SET-4), open-pos `main` → nhánh | trước: 7/7 · 7/7 · 5/5 · sau: 7/7 · 7/7 · 5/5 — 0 sai |
| **I-0** cùng một đơn chuẩn, open-pos `main` ↔ nhánh | bizcity · nhiều cửa hàng · một cửa hàng: 🟢 dòng sổ giống hệt |
| `tests/test-engine-switch.php` · `test-price-rules` · `test-promo-migrate` | 14/14 · PASS · PASS |

`tests/test-fallback-mapper.php`, `test-ledger-mirror`, `test-qr-gateway`, `test-sale-code-bt` báo "Failed opening required …" **giống hệt trên
`main`** (cần tệp ngoài repo ở máy chạy) — không do PR này.
