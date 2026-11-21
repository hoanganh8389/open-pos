# PHASE-001 (tgs_pos) · 95 — Danh sách deploy

<!-- [2026-11-21 02:20 PM Johnny Chu - Chu Hoàng Anh] PHASE-001 (tgs_pos) W0. -->

> Deploy luôn **phải hỏi và được chủ xác nhận**. Thứ tự trong mỗi mốc: **tsm → tgs_pos → bridge → tgs_pos_react**. Bật theo site: site thử → vài site → toàn mạng.

| Mốc | Thay đổi ở tgs_pos | Điều kiện trước | Lùi bằng |
|---|---|---|---|
| M1 | T1–T5, CACHE, DOC: helper tên bảng, giá theo blog, bỏ DDL / dump, huỷ cache | tsm S001-C11, C5, C14 đã deploy; cờ `tgs_catalog_store` của site đang `global` (tgs_pos mới vẫn đọc bảng global qua `tgs_catalog_table()`) | tgs_pos bản cũ; hoặc giữ bản mới và để cờ `global` |
| M3 | N3, EVT | tsm S001-C8; bridge B001-C5, C6 | tắt N3 bằng filter `tgs_pos_unknown_sku_pull` = false |
| M5 | P3 React | tsm S001-P3 | shell truyền `catalogSource = ketoan` cố định |

Không có bảng mới, không migration ở tgs_pos trong phase này.
