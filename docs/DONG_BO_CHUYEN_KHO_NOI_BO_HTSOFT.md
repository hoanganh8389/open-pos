# Đồng bộ CHUYỂN KHO NỘI BỘ HTsoft ↔ BTsoft (thiết kế + triển khai)

> Tài liệu cho đội dev + prompt sau. Mô tả cách gắn luồng chuyển kho nội bộ giữa các shop
> (đang chạy trên BTsoft multisite) với HTsoft BizMan.NET, để kho + phiếu ở POS luôn chuẩn.
> HTsoft là GỐC. Đọc kèm: `tgs_htsoft_stock_converter/docs/DONG_BO_HTSOFT.md`,
> `tgs_pos/docs/GIA_VA_DON_VI_TINH.md`, memory `project_htsoft_internal_transfer`.

Ngày: 14/09/2026. Trạng thái: THIẾT KẾ + đã có sẵn máy móc transfer + API HTsoft (poll/approve).

---

## 1. Nguyên lý & khác biệt HTsoft vs BTsoft

- **HTsoft**: kế toán tạo phiếu chuyển kho (PHIEUCHUYENKHO) từ HTsoft → **trừ tồn kho XUẤT NGAY**,
  kể cả phiếu CHƯA duyệt (APPROVED=0). Duyệt (ở đầu NHẬP) mới **cộng tồn kho NHẬP** (xem SP
  `sp_ApprovePHIEUCTCHUYENKHO`/`sp_ApprovePHIEUCHUYENKHO`, memory `project_htsoft_internal_transfer`).
- **BTsoft** chặt hơn: **phải DUYỆT mới xuất/nhập**. Nhưng vì chạy theo HTsoft (gốc), khi đồng bộ
  phát hiện phiếu HTsoft, ta:
  - **Đầu XUẤT** (shop = SRXUATID): auto TẠO + **auto DUYỆT cả cha + con** (vì HTsoft đã trừ tồn nguồn rồi → BTsoft nguồn phải khớp = đã xuất).
  - **Đầu NHẬP** (shop = SRNHAPID): auto SINH phiếu **NHẬN nội bộ (cha) + phiếu NHẬP kho (con) ở trạng thái CHỜ DUYỆT** → shop đích **chỉ việc DUYỆT**; duyệt xong: (a) cộng tồn BTsoft đích, (b) **đẩy APPROVED về HTsoft** (`approveTransfer`) → HTsoft cộng tồn đích.
- **Hàng đi đường**: phiếu nhận đích CHƯA duyệt = hàng đang trên đường → báo cáo tồn kho tự phản ánh (xem §5).

---

## 2. Mô hình dữ liệu BTsoft (đã có sẵn — khảo sát)

Loại phiếu (`local_ledger.local_ledger_type`, hằng ở `includes/class-tgs-constants.php`):
- **12 = TRANSFER_EXPORT** (BNB "Xuất hàng nội bộ") — phiếu CHA ở shop NGUỒN. `auto_ledger_type = SALE(2)` → sinh phiếu CON xuất kho (trừ tồn nguồn).
- **13 = TRANSFER_IMPORT** (MNB "Nhận nội bộ") — phiếu CHA ở shop ĐÍCH. `auto_ledger_type = PURCHASE(1)` → sinh phiếu CON nhập kho (cộng tồn đích).
- 2 = SALE, 1 = PURCHASE (phiếu con thực sự chuyển tồn). 14/15 = trả nội bộ (chung máy móc).

Bảng (schema ở `tgs_shop_management/database/class-tgs-database.php`):
- **`local_ledger`** (per-site): `local_ledger_item_id` **JSON** (danh sách id item — phải cập nhật khi sửa),
  `local_ledger_parent_id` (cha↔con), `local_ledger_type`, `local_ledger_status`,
  `local_ledger_approver_status` (0/NULL=chờ, 1=duyệt, 2=từ chối), `local_ledger_code`,
  `local_ledger_code_source` (mã HTsoft/PCKCODE), `local_ledger_source`/`local_ledger_source_id`.
- **`local_ledger_item`** (per-site): dòng hàng — `local_product_sku`, `quantity`, `price`, đơn vị/quy đổi, thuế/kct…
- **`transfer_ledger`** (per-site, có Ở CẢ 2 BLOG): cầu nối cross-blog. Cột:
  `source_blog_id`, `source_ledger_id`, `source_ledger_item_id`(JSON),
  `destination_blog_id`, `destination_ledger_id`, `destination_ledger_item_id`(JSON),
  `transfer_status`, `transfer_type`. POS **đọc trạng thái từ `local_ledger_approver_status`**, KHÔNG từ `transfer_status` (transfer_status vẫn ghi để wp-admin/plugin cũ dùng).

Máy móc SẴN CÓ (tái sử dụng, KHÔNG viết lại):
- `class-tgs-ajax-ticket-base.php`: `save_transfer_export_ticket()` (tạo BNB), **`create_transfer_ledger_records()`** (ghi transfer_ledger ở CẢ 2 blog qua `switch_to_blog`), `update_purchase_ticket()` (mẫu SỬA phiếu chờ duyệt: soft-delete item bỏ + update + tạo mới + **cập nhật lại JSON `local_ledger_item_id`** + tổng tiền cha/con).
- `class-tgs-ajax-ticket.php`: `approve()` (1687), `handle_post_approve()` (2380, có nhánh `is_transfer_import` 2392), `datatable_transfer()`, `get_detail_transfer()`.
- `class-tgs-ajax-transaction-create.php`: `quick_approve_transaction()` + `is_quick_approve_enabled()` (option `tgs_transaction_quick_approve_enabled`, mặc định true) — cơ chế AUTO DUYỆT.
- POS: **`class-tgs-pos-internal-transfer-service.php`** (get_list/count theo transfer_ledger + approver_status; hằng LOT_PENDING=2 = đang trên đường), **`class-tgs-pos-stock-report-service.php`** (`in_transit()` §5).

---

## 3. API HTsoft đã có (làm ở phiên trước)

- **Poll (đọc)**: `TGS_HTsoft_Client::transfersForShop($srid,$sinceUpdated,$days=7)` →
  `TGS_POS_HTsoft_Invoice_Push::htsoft_transfers_poll()` → AJAX `tgs_pos_htsoft_transfers_poll`.
  Trả phiếu PHIEUCHUYENKHO (header + lines) liên quan CN (SRXUATID/SRNHAPID) đổi trong N ngày, kèm
  `last`=max UPDATEDDATE. CDC = poll cột UPDATEDDATE (KHÔNG trigger vì DB merge-replication).
- **Duyệt (ghi)**: `approveTransfer($pckid,$expectSrnhap,'CNTT-001',$ldnid=null)` — cộng tồn kho nhập HTsoft +
  APPROVED=1, dùng LDNID sẵn có của phiếu. Gate BẬT ĐẨY + khớp SRNHAPID. Đã TEST thật OK.

Mapping chi nhánh: `TGS_POS_HTsoft_Sale_Code::branch()` (srid theo blog). blog1→HOTGS, blog3→CNTEST (test).

---

## 4. Luồng đồng bộ ĐÍCH (target)

> **CHỐT 14/09 (đơn giản hoá):** MỖI SHOP TỰ MATERIALIZE phần của mình từ HTsoft — HTsoft là
> bus đồng bộ, KHÔNG ghi cross-blog lúc sync. Shop nguồn tự tạo BNB+con (auto-duyệt); shop đích
> tự tạo MNB+con (chờ duyệt) từ chính dữ liệu poll của nó. Kho tổng (không có blog BTsoft) vẫn OK vì
> đích không phụ thuộc đầu xuất. `create_transfer_ledger_records()` cross-blog KHÔNG dùng cho sync
> (chỉ ghi transfer_ledger 1 dòng ở CHÍNH shop để POS get_list hiển thị). Quyết định đã chốt:
> (1) đầu nhận = **shop tự bấm duyệt** (mặc định); (2) kho tổng = **đích tự sinh từ poll**;
> (3) mốc = **chỉ phiếu HTsoft NGAY ≥ ngày bật tính năng** (option, mặc định hôm nay).

Chạy trong POS, poll 1 phút/lần cho shop hiện tại (đang có `htsoft_transfers_poll`).

### 4.1 Với mỗi phiếu HTsoft mà shop là ĐẦU XUẤT (SRXUATID = srid shop)
1. Tìm/khớp phiếu BNB local theo `local_ledger_code_source = PCKCODE`. Chưa có → **TẠO**:
   - BNB (12) + phiếu con SALE (2), item theo lines HTsoft (map MHCODE→local_product_sku, SL, ĐVT, giá).
   - **AUTO DUYỆT cả cha + con** (approver_status=1) vì HTsoft đã trừ tồn nguồn → BTsoft nguồn trừ theo.
   - `create_transfer_ledger_records()` → transfer_ledger ở blog nguồn + blog đích (destination_blog_id = blog của SRNHAPID).
   - Ở blog ĐÍCH: sinh MNB (13) + con PURCHASE (1) **CHỜ DUYỆT** (approver_status=0) → thành "hàng đi đường".
2. Đã có nhưng HTsoft đổi (UPDATEDDATE mới, còn APPROVED=0 ở HTsoft): **SỬA** cả 2 đầu theo mẫu `update_purchase_ticket` (thêm/bớt/sửa item + cập nhật JSON `local_ledger_item_id` + transfer_ledger item JSON + tổng tiền).
3. HTsoft đã APPROVED=1: đảm bảo đích cũng đã duyệt (hoặc để đích tự duyệt — xem 4.2).

### 4.2 Với mỗi phiếu HTsoft mà shop là ĐẦU NHẬP (SRNHAPID = srid shop)
1. Đảm bảo MNB (13) + con PURCHASE (1) tồn tại ở trạng thái CHỜ DUYỆT (nếu đầu xuất là shop khác trong hệ, nó đã sinh sang; nếu đầu xuất là kho HTsoft ngoài hệ BTsoft, POS tự sinh MNB từ dữ liệu poll).
2. **Shop DUYỆT phiếu CHA (MNB)** trên POS → con PURCHASE cũng duyệt (approver_status=1):
   - Cộng tồn BTsoft đích (máy móc `approve()`/`handle_post_approve` sẵn có).
   - **Đẩy HTsoft**: gọi `htsoft_transfer_approve($pckid)` → HTsoft cộng tồn đích + APPROVED=1.
   - Rời khỏi "hàng đi đường".
3. (Tùy chọn user muốn) — có thể AUTO DUYỆT đầu nhập luôn thay vì để shop bấm; hiện user muốn shop bấm duyệt (để kiểm), NHƯNG nói "lẽ ra nên tự động". → làm CỜ cấu hình `auto_approve_incoming` (mặc định: shop tự duyệt).

### 4.3 Kế toán SỬA/XÓA phiếu HTsoft khi đang chờ duyệt
Poll thấy UPDATEDDATE đổi (APPROVED vẫn 0) → đồng bộ lại **cả 2 đầu BTsoft**: sửa item phiếu xuất (nguồn,
đã auto-duyệt → cần cập nhật cả tồn nguồn) và phiếu nhận (đích, chờ duyệt). Cập nhật `local_ledger_item_id`
JSON + phiếu con + transfer_ledger item JSON. Item: thêm mới / xóa (soft) / sửa SL — theo mẫu update_*_ticket.

### 4.4 Realtime cảnh báo ở POS
Poll 1'/lần. Khi phát hiện: có phiếu mới về / phiếu bị sửa / tồn kho đổi do duyệt → **modal toàn trang CẢNH BÁO**
("Đã có phiếu chuyển kho mới về" / "Kho vừa thay đổi") — chỉ để BÁO, dữ liệu đã tự cập nhật nền. Không chặn thao tác.

---

## 5. Báo cáo "hàng đi đường" — TỰ ĐÚNG khi phiếu chuẩn

`TGS_POS_Stock_Report_Service::in_transit($blog_id)` = tổng `ABS(quantity)` các phiếu CON **PURCHASE(1)**
có **CHA = MNB(13)** mà **CẢ cha + con CHƯA duyệt** (approver_status 0/NULL), group theo local_product_sku.
→ Chỉ cần luồng 4.2 tạo MNB+con chờ duyệt đúng, cột "hàng đi đường" tự có. Duyệt xong → rời transit, vào tồn thực.

---

## 6. Việc cần làm (staged) — TIẾN ĐỘ

- **G0** ✅ (teammate đã bật lại menu "Phiếu nội bộ" khi pull main).
- **G1** ✅ ĐÃ BUILD + dry-run verify. Service `TGS_POS_Transfer_Sync` (functions/class-tgs-pos-transfer-sync.php):
  `sync_current_shop($dry)` → poll HTsoft cho shop hiện tại → mỗi phiếu NGAY≥cutoff:
  SRXUATID=shop → materialize BNB(12)+con SALE(2) **auto-duyệt**; SRNHAPID=shop → MNB(13)+con PURCHASE(1)
  **chờ duyệt** (nếu HTsoft đã APPROVED thì tạo đã-duyệt). Idempotent theo (code_source=PCKCODE, type).
  Item từ lines HTsoft (SKU=MHCODE, SL=SOLUONG base, giá=DONGIA, thuế/kct từ `htsoft_meta`). Lưu PCKID vào
  `local_ledger_source_id` (để G2 đẩy). Ghi 1 dòng transfer_ledger cho chính shop (POS get_list hiển thị).
  AJAX `tgs_pos_internal_transfer_sync` (dry=1 để xem trước). Có dry-run mode an toàn.
- **G2** ✅ ĐÃ BUILD. Hook trong `TGS_POS_Internal_Transfer_Service::approve()` chiều 'in': sau khi duyệt,
  nếu phiếu có PCKID (source_id) → `TGS_POS_HTsoft_Invoice_Push::htsoft_transfer_approve($pckid)` đẩy APPROVED
  về HTsoft (cộng tồn nhập + APPROVED=1). Lỗi đẩy → cảnh báo, KHÔNG lật duyệt local. Tắt đẩy → bỏ qua.
- **G3** ✅ Đồng bộ SỬA (kế toán sửa phiếu HTsoft khi chờ duyệt). `reconcile_items()` gọi trong nhánh 'exists'
  KHI (HTsoft APPROVED=0 VÀ BTsoft approver=0 — cả 2 còn sửa được). So dòng theo SKU: THÊM mới, XOÁ mềm dòng bị bỏ,
  SỬA SL/giá nếu lệch; rebuild JSON item + tổng. Phiếu ĐÃ DUYỆT = KHOÁ (không đụng tồn đã chốt). Nút/auto báo
  "cập nhật N phiếu". Test reflection: sửa+thêm=2, xoá=1, không đổi=0 — đúng + idempotent.
  "Nơi đối ứng": `blog_for_srid()` map srid→blog qua network option hierarchy + tự vá phiếu cũ (backfill_partner_blog).
- **G4** ✅ (auto-trigger + modal). Mở màn "Phiếu nội bộ" TỰ chạy `maybe_auto_sync()` (throttle 60s/transient,
  KHÔNG cần bấm tay trước) → tạo/cập nhật phiếu → trả `auto_sync={created,updated}` → client hiện **MODAL TOÀN TRANG**
  (`#pit-sync-modal`, `.pit-modal.is-open` fixed inset:0) "Có phiếu chuyển kho mới … đã tự cập nhật, xem tab Chờ duyệt".
  **Thông báo NỀN toàn POS** (kể cả màn bán hàng): `assets/js/pos-transfer-notify.js` (enqueue global trong
  front_style_script `is_page($pos_pages)`) poll `tgs_pos_transfer_check` mỗi 60s (lần đầu +5s) → gọi
  `maybe_auto_sync()` (throttle 60s → nhiều tab chỉ 1 tab nhận số phiếu, không nhân đôi) → nếu created+updated>0
  thì tự chèn MODAL TOÀN TRANG (`#tgs-ttn`) cảnh báo. Nhân viên đang bán vẫn biết có hàng chuyển kho về.
  Nút "Đồng bộ HTsoft" (#pit-sync) chỉ là DỰ PHÒNG (bấm tay: preview dry → xác nhận → thật). Cutoff nới:
  `cutoff_date()` mặc định RỖNG → dựa cửa sổ poll 7 ngày (loại phiếu Excel cũ hàng tháng), admin đặt option/filter
  `tgs_pos_transfer_sync_since` nếu muốn chặt hơn.
  CÒN: modal TOÀN TRANG cảnh báo (hiện đang dùng toast nhẹ) — làm sau nếu cần.
- **ĐÃ TEST THẬT OK (15/09)**: mã TEST 11001BTS01 — tạo MNB chờ duyệt → transit=1/tồn=0 → Duyệt → tồn=1/transit=0
  → G2 gọi `approveTransfer(PCKID)` tới HTsoft thật (trả "HTsoft đã duyệt sẵn"). Gate tắt/bật đẩy đúng. Đã dọn sạch.
- **G5** ⏳ Test 2 shop mẫu (HOTGS blog1 ↔ CNTEST blog3) end-to-end, rà in_transit, rồi nhân rộng 650 shop.

> **Bug từ bản pull main (đã sửa)**: bản pull xoá `TGS_POS_HTsoft_Invoice_Push::report_read_enabled()` nhưng
> vẫn còn 3 nơi gọi (htsoft_prices/meta/transfers_poll) → POS đọc HTsoft bị FATAL. Đã thay bằng `ready()`
> (đúng nguyên tắc: đọc chỉ cần connector, không cần bật đẩy). Xem [[project_htsoft_price_unit_schema]].

## 7. Thay đổi DB (nếu cần)
Chỉ thêm cột/bảng qua migration ở `tgs_shop_management/database/class-tgs-database.php` (đọc
`docs/huong-dan-thay-doi-database.md` trước). 650 site multisite → phân biệt bảng dùng chung (base_prefix)
vs riêng (prefix). Dự kiến CHƯA cần bảng mới (transfer_ledger + local_ledger + code_source đủ để idempotent).
Nếu cần map PCKCODE→ledger nhanh, đã có `local_ledger_code_source` (có index).

## 8. Ràng buộc an toàn (bất biến)
- HTsoft READ-ONLY trừ ghi được uỷ quyền (approveTransfer). KHÔNG sửa DB HTsoft khác.
- Lỗi KHÔNG lộ chi tiết SQL. USERID = CNTT-001. Ghi HTsoft chỉ khi shop BẬT đẩy.
- Idempotent: mọi bước tạo/sửa khớp theo PCKCODE; chạy lại poll không nhân đôi phiếu/tồn.
- HTsoft trả rỗng ⇒ KHÔNG xoá/huỷ gì (an toàn như prune converter).

## 9. Quyết định đã chốt (14/09/2026)
1. **Đầu nhận = shop tự bấm duyệt** (mặc định). (Có thể thêm cờ auto-duyệt/shop sau nếu cần.)
2. **Kho tổng**: đích TỰ SINH MNB chờ duyệt từ dữ liệu poll — không phụ thuộc đầu xuất là shop BTsoft.
3. **Mốc**: chỉ đồng bộ phiếu HTsoft có `NGAY >= ngày bật tính năng` (option `tgs_pos_transfer_sync_since`,
   mặc định = ngày cài). Bỏ qua toàn bộ phiếu Excel cũ nhập tay. Idempotent theo `local_ledger_code_source=PCKCODE`.
