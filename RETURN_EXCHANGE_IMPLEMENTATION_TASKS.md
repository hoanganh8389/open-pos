# Task Breakdown triển khai hoàn/đổi hàng POS

## 1. Backend tasks (ưu tiên trước)

### 1.1 Chuẩn bị contract và constants
- Owner: Backend
- Mục tiêu:
  - Chốt constant ledger type "Hoàn bán" từ tgs_shop_management.
  - Chốt schema payload chuẩn cho prepare và commit return.
- Deliverables:
  - Tài liệu API contract v1.
  - Mapping trạng thái ledger khi hoàn một phần.
- DoD:
  - Có tài liệu được cả team POS + plugin kho xác nhận.

### 1.2 API prepare return
- Owner: Backend POS
- Mục tiêu:
  - Tạo endpoint tgs_pos_prepare_return_order.
  - Trả về item còn có thể hoàn và lot khả dụng theo đơn gốc.
- Input:
  - order_id
- Output:
  - item_id, global_product_name_id, product_sku, sold_qty, returned_qty, remaining_qty
  - list_product_lots hợp lệ cho tracking
- Validation:
  - Đơn tồn tại, đúng quyền truy cập, không bị xóa.
- DoD:
  - API trả đúng số lượng còn hoàn trên dữ liệu thật.

### 1.3 API commit return
- Owner: Backend POS + Backend plugin kho
- Mục tiêu:
  - Tạo endpoint tgs_pos_commit_return_order.
  - Gọi sang tgs_shop_management để ghi ledger/stock.
- Input:
  - order_id
  - return_lines[]: item_ref, qty, lots (nếu tracking)
  - reason, operator_id, idempotency_key
- Output:
  - return_ledger_id, return_code, updated_stock_snapshot
- Rule bắt buộc:
  - Không cho hoàn vượt.
  - Tracking trả đúng lot đã bán.
  - Non-tracking trả đúng source item.
- DoD:
  - Có phiếu hoàn + ledger_item đầy đủ + tồn cập nhật đúng.

### 1.4 Atomicity, idempotency, locking
- Owner: Backend plugin kho
- Mục tiêu:
  - Transaction toàn luồng commit.
  - Idempotency key chống submit lặp.
  - Lock theo item/lot.
- DoD:
  - Test race condition không tạo trùng phiếu, không lệch tồn.

### 1.5 Audit và truy vết
- Owner: Backend
- Mục tiêu:
  - Ghi đủ metadata: source_order_id, source_item_id, reason, operator, timestamp.
- DoD:
  - Truy ngược được: bán gốc -> hoàn -> đơn đổi mới.

## 2. Frontend tasks

### 2.1 Màn hình chọn đơn và chọn dòng hoàn
- Owner: Frontend POS
- Mục tiêu:
  - Từ danh sách đơn, mở màn hoàn và gọi prepare API.
  - Cho nhập qty hoàn từng dòng, chọn lot với tracking.
- DoD:
  - UI chặn nhập vượt số còn hoàn.

### 2.2 Commit hoàn và mở flow bán đơn mới
- Owner: Frontend POS
- Mục tiêu:
  - Gọi commit return.
  - Sau thành công, mở cart mới để bán hàng đổi.
- DoD:
  - Có thông báo rõ ràng mã phiếu hoàn và trạng thái thành công.

### 2.3 UX/validation
- Owner: Frontend POS
- Mục tiêu:
  - Disable nút submit khi đang xử lý.
  - Retry an toàn với idempotency key giữ nguyên.
- DoD:
  - Không phát sinh double return từ thao tác người dùng.

## 3. Integration tasks với tgs_shop_management

### 3.1 Hook/service thực thi stock-core
- Owner: Plugin kho
- Mục tiêu:
  - Nhận payload hoàn từ POS.
  - Tạo ledger header + ledger_item.
  - Cập nhật stock tracking/non-tracking.
- DoD:
  - Chuỗi xử lý thống nhất trong plugin kho (single source of truth).

### 3.2 Rule trạng thái lot tracking
- Owner: Plugin kho
- Mục tiêu:
  - Khi hoàn tracking, set global_product_lots.local_product_lot_is_active = 1.
- DoD:
  - Kiểm tra đúng bản ghi lot được mở lại.

## 4. Testing và đối soát

### 4.1 Test cases bắt buộc
- Partial return tracking.
- Partial return non-tracking.
- Mixed order tracking + non-tracking.
- Multi-return cùng một dòng.
- Simulate lỗi giữa transaction.

### 4.2 Đối soát dữ liệu
- Owner: QA + Backend
- Mục tiêu:
  - Đối soát qty theo local_ledger_item với tồn thực tế theo lot/item.
- DoD:
  - Không có sai lệch tồn sau bộ test chuẩn.

## 5. Kế hoạch rollout
- Phase 1: UAT nội bộ trên dữ liệu staging.
- Phase 2: Pilot tại 1-2 quầy.
- Phase 3: Rollout toàn bộ.
- Rollback plan:
  - Tắt menu hoàn/đổi ở POS nếu phát hiện mismatch tồn.

## 6. Danh sách phụ thuộc
- tgs_shop_management: constant ledger type, stock mutation, transaction control.
- tgs_pos: UI + AJAX + validation.
- Dữ liệu chuẩn từ local_ledger, local_ledger_item, local_ledger_meta, global_product_lots, global product API/source.

## 7. Checklist giao việc nhanh
- [ ] Chốt constant ledger type trong plugin kho.
- [ ] Chốt API contract prepare/commit.
- [ ] Xong backend commit return có transaction + idempotency.
- [ ] Xong UI hoàn một phần và chọn lot tracking.
- [ ] Xong UAT 5 nhóm case bắt buộc.
- [ ] Ký duyệt rollout pilot.
