# Tài liệu bàn giao tích hợp hoàn/đổi hàng POS

## 1. Mục tiêu
- Hỗ trợ nghiệp vụ đổi hàng tại POS theo luồng:
  - Hoàn đơn cũ để cộng lại tồn kho đúng nguồn đã trừ.
  - Tạo đơn mới cho hàng đổi.
- Cho phép hoàn một phần, không bắt buộc hoàn 100% đơn gốc.
- Bắt buộc có ledger và ledger_item để kiểm soát, đối soát và audit đầy đủ.

## 2. Plugin/Module bắt buộc
- tgs_pos:
  - Giao diện POS.
  - Màn hình chọn đơn để hoàn.
  - Gọi AJAX prepare/commit cho luồng hoàn.
- tgs_shop_management:
  - Chứa logic lõi tạo ledger, ledger_item.
  - Cập nhật tồn kho tracking/non-tracking.
  - Chứa constant ledger type cho nghiệp vụ hoàn bán.
- WordPress + WooCommerce:
  - Nền tảng user/session/sản phẩm/đơn hàng.

## 3. Quyết định nghiệp vụ đã chốt
- Ledger type chuẩn cho “Hoàn bán”:
  - Nằm trong plugin tgs_shop_management (dùng đúng constant tại plugin kho, không hardcode tùy ý trong POS).
- Trạng thái lot khi hoàn tracking:
  - Cập nhật bảng global_product_lots, cột local_product_lot_is_active từ 0 thành 1.
- Chính sách đổi hàng:
  - Cho phép hoàn một phần theo dòng hàng.

## 4. Đọc DB ở đâu để lấy cho chuẩn

### 4.1. Nhóm ledger (truy vết bán gốc và đã hoàn)
- local_ledger: header chứng từ.
- local_ledger_item: dòng hàng của chứng từ.
- local_ledger_meta: metadata cấp chứng từ.

### 4.2. Nhóm tracking lot
- global_product_lots: thông tin lot toàn cục, trạng thái active/inactive.
- Nguồn lot đã xuất của đơn gốc lấy từ:
  - local_ledger_item.list_product_lots (nếu có).
  - local_ledger_item_meta (nếu có mapping lot trong meta).

### 4.3. Nhóm non-tracking
- Global product API/source + ledger stock theo global_product_name_id/SKU.
- Trường hợp có mô hình parent/child theo HSD:
  - Cộng lại đúng child đã trừ trước đó, không dồn sang bucket khác.

## 5. Rule “Lấy ở đâu trả lại đúng đó”
- Tracking:
  - Chỉ cho hoàn vào đúng lot đã xuất trong đơn gốc.
  - Re-activate đúng lot đó bằng local_product_lot_is_active = 1.
- Non-tracking:
  - Cong lai dung global_product_name_id/SKU da tru trong lan ban goc.
  - Nếu là child HSD thì cộng lại đúng child tương ứng.
- Giới hạn hoàn:
  - Tổng số lượng hoàn của từng dòng không vượt quá:
    - qty đã bán - qty đã hoàn trước đó.

## 6. Luồng nghiệp vụ đổi hàng (đề xuất triển khai)
1. Nhân viên chọn đơn gốc cần đổi hàng.
2. Hệ thống tải danh sách dòng hàng còn được phép hoàn (theo số lượng còn lại).
3. Nhân viên chọn số lượng hoàn theo từng dòng (có thể hoàn một phần).
4. Hệ thống commit hoàn:
   - Tạo chứng từ hoàn.
   - Tạo ledger_item hoàn cho từng dòng.
   - Cộng lại tồn kho theo đúng nguồn đã trừ.
5. Sau khi hoàn thành công, nhân viên tạo đơn bán mới cho hàng đổi.
6. Hệ thống xử lý chênh lệch thu/chi theo đơn mới.

## 7. API/Hook phối hợp giữa POS và plugin kho
- tgs_pos_prepare_return_order:
  - Input: order_id.
  - Output: danh sách dòng hàng và lot còn có thể hoàn.
- tgs_pos_commit_return_order:
  - Input: order_id, danh sách dòng hoàn, lý do hoàn, người thao tác.
  - Output: chứng từ hoàn, kết quả cập nhật tồn, thông tin đối soát.
- Stock-core execution:
  - POS gửi payload sang tgs_shop_management để thực thi logic lõi (ledger + stock mutation).

## 8. An toàn dữ liệu và chống sai lệch tồn
- Dùng transaction khi commit hoàn để đảm bảo atomic.
- Dùng idempotency key để tránh double click tạo trùng phiếu hoàn.
- Dùng lock theo dòng/lot khi ghi hoàn để tránh race condition.
- Nếu lỗi giữa chừng: rollback toàn bộ transaction.

## 9. Điểm chưa rõ cần xác minh thêm với plugin kho
- Tên constant chính xác cho ledger type “Hoàn bán” trong tgs_shop_management.
- Mapping trạng thái ledger header/item khi hoàn một phần (state machine).
- Chính sách khi lot đã hết hạn: có cho phép re-activate để đổi hàng hay chặn theo policy.

## 10. Checklist UAT
- Hoàn một phần item tracking:
  - Tồn lot cộng lại đúng lot.
  - local_product_lot_is_active đổi 0 -> 1 đúng bản ghi.
  - Có ledger_item đầy đủ.
- Hoàn một phần item non-tracking:
  - qty cộng lại đúng source item.
- Đơn mixed tracking + non-tracking:
  - Kết quả tồn đúng cho cả hai nhóm.
- Hoàn nhiều lần trên cùng một dòng:
  - Không vượt quá số đã bán.
- Lỗi giữa transaction:
  - Rollback sạch, không lệch tồn.

## 11. Ghi chú triển khai
- Phần POS nên tập trung vào UI, validate input và gửi payload.
- Phần ghi ledger/stock nên tập trung tại tgs_shop_management để giữ một nguồn sự thật (single source of truth).
- Trước khi go-live, cần đối soát ngẫu nhiên giữa dữ liệu ledger và tồn thực tế theo từng lot/item.
