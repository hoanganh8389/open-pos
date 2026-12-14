# PHASE-002 (open-pos) — Bàn giao vận chuyển đơn chờ: lúc bàn giao mới ghi nhận bán, bằng đường bán đang có

> **Quyết định hiện hành: [ADR-OKT-1](https://github.com/hoanganh8389/bizcity-open-setup/blob/main/docs/chuong-trinh/OKT/00-ADR-OKT-1.md) (open-setup).** Giữ nguyên luồng bán, logic bán và sổ (I-0): bàn giao **gọi đúng** đường tạo đơn hiện có (legacy `local_ledger`, React `pos.order.create`), không viết đường bán thứ hai.

> **Trạng thái:** 📄 tài liệu (W0), 2026-11-25 06:20 PM. Chưa có mã. **Trạng thái việc xuyên repo (`LD-OP-*`) ở [bizcity-platform PHASE-001 CHECKLIST](https://github.com/hoanganh8389/bizcity-platform/blob/main/docs/phases/PHASE-001-LUONG-DON-CRM-POS-KE-TOAN/CHECKLIST.md)** — một nguồn.
> **Chương trình:** luồng đơn xuyên app — [bizcity-platform PHASE-001](https://github.com/hoanganh8389/bizcity-platform/blob/main/docs/phases/PHASE-001-LUONG-DON-CRM-POS-KE-TOAN/README.md). **Hợp đồng:** [`bizcity_order_flow@1`](https://github.com/hoanganh8389/bizcity-platform/blob/main/docs/standard/BIZCITY-ORDER-FLOW-v1.md) §4–§5. **Đi sau:** open-pos-backend PHASE-003 (hàng đơn chờ, xác nhận).
> **Repo đã đọc:** `main` `450dab7` (2026-11-25).

<!-- [2026-11-25 06:20 PM Johnny Chu - Chu Hoàng Anh] PHASE-002 (open-pos) W0 — mở phase: ghi nhận bán CHỈ ở bàn giao vận chuyển (chủ dự án chốt Q-ORD-3, Q-ORD-4, Q-ORD-5, Q-ORD-8 ngày 2026-11-25). -->

## Phase này làm gì

Đơn CRM đã được open-pos-backend **xác nhận** hiện ở quầy để soạn, đóng gói. Khi **bàn giao cho hãng vận chuyển** (nhập tay hãng + mã vận đơn + COD) hoặc khách lấy tại quầy, quầy tạo **phiếu bán như bán tại quầy** (cùng loại, cùng trường, chỉ khác nguồn = CRM) ⇒ bridge (legacy) hoặc module `pos` (React) đưa về Kế Toán. Trước bàn giao: không xuất kho, không doanh thu. Giao xong / hoàn hàng cập nhật trạng thái; hoàn dùng đường trả hàng có sẵn.

## Hiện trạng đọc mã

| Có | Ở đâu |
|---|---|
| hai engine theo blog `tgs_pos_engine` (`legacy` / `react`) | `includes/class-tgs-pos-engine-switch.php` |
| legacy: phiếu bán (10), xuất (2), thu (7) rồi tự duyệt; hook `tgs_after_order_create`, `tgs_sale_completed` | `functions/class-tgs-pos-order-handler.php:684,803,2082,2120` |
| React: `POST /pos/orders` bắt buộc `Idempotency-Key` + `id` UUID v7; `saleSource` | `react/openapi/pos.yaml:368,2583` |
| nhãn kênh bán `TGS_POS_Sale_Source` | `includes/class-tgs-pos-sale-source.php` |
| trả hàng: `pos.return.recorded`, đường `sale_return` | `includes/class-tgs-pos-ketoan-events.php` |

| **Chưa có** | |
|---|---|
| vận chuyển: không GHN / GHTK / ViettelPost; `delivery_method` mặc định "Tại chỗ" | `functions/ajax/class-tgs-pos-ajax-order.php:189-200` |
| danh sách đơn đã xác nhận ở quầy; trạng thái giao | — |
| JS `tmd_hold_order` còn sót, không có PHP xử lý — **không** dùng lại | `assets/js/ajax.js:304,337` |

## Việc (chi tiết ở [40](40-MASTER-CHECKLIST.md))

| P002 | LD | Việc |
|---|---|---|
| P002-1 | LD-OP-1 | danh sách đơn đã xác nhận ở quầy để soạn / đóng gói — **mockup trước** |
| P002-2 | LD-OP-2 | **Bàn giao**: hãng + mã vận đơn + COD (hoặc "lấy tại quầy") ⇒ legacy gọi trình tạo đơn hiện có với `source_type` CRM; React gọi `pos.order.create` (`saleSource=crm`, `sourceRef`, Idempotency-Key = `posRef`) |
| P002-3 | LD-OP-3 | giao xong / hoàn hàng ⇒ đường trả hàng có sẵn (`sale_return` có `originalDocKey`) |
| P002-4 | LD-OP-4 | trạng thái giao trên đơn + sự kiện `pos.order.shipped | delivered | returned` qua outbox của open-pos-backend |

## Xong khi

Một đơn chờ đi hết `confirmed → shipped → delivered` trên **cả hai engine**; phiếu bán sinh ra giống hệt bán tại quầy (so trường), chỉ khác nguồn; trước bàn giao không có dòng `local_ledger` nào; huỷ trước bàn giao không sinh chứng từ đảo; CRM nhận `pos.order.shipped` có `waybill` và `ledgerDocKey`.
