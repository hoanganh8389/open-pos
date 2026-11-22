# PHASE-001 (tgs_pos) — open-pos đọc catalog theo blog, bán được khi standalone, mã lạ thì kéo

> **Quyết định hiện hành: [ADR-OKT-1](https://github.com/hoanganh8389/bizcity-open-setup/blob/main/docs/chuong-trinh/OKT/00-ADR-OKT-1.md) (open-setup).** Giữ nguyên luồng bán, logic bán và sổ (I-0). Nguồn danh mục do admin chọn theo blog `local` | `ketoan` (I-2, ADR §5). Kế toán tắt hay dừng kết nối thì quầy vẫn bán (I-3). Trạng thái việc chỉ ở [open-setup 40-CHECKLIST](https://github.com/hoanganh8389/bizcity-open-setup/blob/main/docs/chuong-trinh/OKT/40-CHECKLIST.md). _(Thay banner 21/11 05:18 PM "đọc open-pos-backend 28" — tệp 28 đã gộp vào ADR và chuyển archive/, 22/11.)_

> **Trạng thái:** 📄 tài liệu (B0), 2026-11-21 02:20 PM. Chưa có mã. **Trạng thái việc ở [open-setup OKT/40](https://github.com/hoanganh8389/bizcity-open-setup/blob/main/docs/chuong-trinh/OKT/40-CHECKLIST.md)** (trục điều phối chương trình, từ 21/11 07:52 PM).
> **Chương trình:** OKT — ba repo, một mục tiêu golden. Bản đồ chung ở tgs_shop_management `docs/phases/PHASE-001-DANH-MUC-THEO-SITE-DONG-BO-KETOAN/05-CHUONG-TRINH-3-REPO.md`; mục tiêu golden ở `01-GOLDEN-MUC-TIEU.md` cùng thư mục.
> **Luật:** R-OKT-CONN (CANON open-ketoan `docs/rules/RULE-OPEN-POS-CONNECTION.md`). Với tgs_pos: D13 vẫn đúng **cho blog đã kết nối**; blog standalone thì blog là gốc.
> **Repo đã đọc:** tgs_pos `e2e2778` (origin/main 21/11). Khảo sát máy nguyên văn: [evidence/census-2026-11-21-tgs_pos.md](evidence/census-2026-11-21-tgs_pos.md).

<!-- [2026-11-21 02:20 PM Johnny Chu - Chu Hoàng Anh] PHASE-001 (tgs_pos) W0 — mở phase theo khuôn chương trình OKT. -->

## Phase này làm gì

open-pos (`tgs_pos`) hôm nay đọc sản phẩm, nhóm, giá, ĐVT, thuế từ **bảng dùng chung cả mạng** (`wp_global_product_name`, `wp_global_htsoft_*`…). Sau phase này, open-pos đọc **bảng của chính blog** qua hàm `tgs_catalog_table()` do open-pos-backend cung cấp, bán được khi không có bridge, huỷ cache đúng khi catalog đổi, và khi gặp mã lạ trên đơn thì gọi open-pos-backend kéo một lượt từ kế toán rồi thử lại.

| Tài liệu | Một câu |
|---|---|
| [00-MASTER-PLAN](00-MASTER-PLAN.md) | Hiện trạng, quyết định P001-*, bước T1–T5 + N3 + CACHE + P3, phụ thuộc |
| [10-INVENTORY](10-INVENTORY.md) | Đường đọc catalog (4 helper, 9 chỗ vượt), sổ bán hàng, ngữ cảnh blog, phụ thuộc plugin, REST, tài liệu cần sửa |
| [40-MASTER-CHECKLIST](40-MASTER-CHECKLIST.md) | Mô tả kỹ thuật của P001-* (trạng thái ở open-setup OKT/40) |
| [70-TEST-PLAN](70-TEST-PLAN.md) | Census, test PHP, ca golden G2–G4, G7, G9, G14 |
| [95-DEPLOY-LIST](95-DEPLOY-LIST.md) | Thứ tự deploy theo mốc, cách lùi |
| [evidence/](evidence/) | Khảo sát máy 21/11 (nguyên văn, tiếng Anh, có file:dòng) |

## Bàn giao

**1. Phạm vi / ngoài phạm vi**

| Làm | Không làm |
|---|---|
| Đường đọc catalog, giá, ĐVT, thuế → bảng theo blog | Lô (`wp_global_product_lots`), chính sách bán, mua hàng: giữ global, chỉ sửa tên bảng viết cứng |
| Huỷ cache theo blog khi catalog đổi | Viết lại POS React |
| N3: mã lạ → kéo → thử lại | Sổ bán hàng (đã theo blog, không đổi) |
| Sửa tài liệu D13 (phụ chú "chỉ áp cho blog kết nối") | Khách hàng (đã theo blog, không đổi) |
| POS React chọn nguồn snapshot theo chế độ | Hoá đơn Viettel, tích điểm, QR |

**2. Đầu vào** (hợp đồng §2.2 và §2.1 của bản đồ chương trình):
- tsm: `tgs_catalog_table()`, `tgs_catalog_sellable()`, `tgs_default_vat_rate()`, hook `tgs_catalog_changed`, `TGS_Acc_Catalog_Pull::run()`, route `tgs-shop/v1/catalog/snapshot`.
- bridge: `tgs_okt_connected()` (qua tsm dự phòng khi không có bridge).

**3. Đầu ra:** không hàm mới cho repo khác. Giữ `TGS_POS_React_Shell::branch_code()`. Lắng `tgs_catalog_changed`.

**4. Cách kiểm:** `70-TEST-PLAN`; census `--check=G0` của tsm chạy với `--pos=` trỏ repo này phải ra **0** tham chiếu bảng global catalog trong tgs_pos.

**5. Trạng thái:** [40-MASTER-CHECKLIST](40-MASTER-CHECKLIST.md).
