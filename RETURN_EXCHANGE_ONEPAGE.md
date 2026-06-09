# One-Page: Hoàn/Đổi hàng POS

## Mục tiêu
- Hỗ trợ đổi hàng theo luồng chuẩn:
  - Hoàn đơn cũ để cộng lại tồn kho đúng nguồn.
  - Bán đơn mới cho hàng đổi.
- Cho phép hoàn một phần theo từng dòng hàng.
- Đảm bảo audit đầy đủ bằng ledger và ledger_item.

## Scope
- In-scope:
  - Chuẩn bị dữ liệu đơn gốc để hoàn.
  - Commit hoàn (ledger + stock).
  - Liên kết nghiệp vụ giữa phiếu hoàn và đơn bán mới.
- Out-of-scope:
  - Refund tiền độc lập không gắn đổi hàng.
  - Chỉnh sửa lịch sử bán gốc đã chốt.

## Quyết định đã chốt
- Ledger type "Hoàn bán" dùng constant trong plugin tgs_shop_management.
- Hoàn tracking: cập nhật global_product_lots.local_product_lot_is_active từ 0 -> 1.
- Cho phép hoàn một phần, không bắt buộc hoàn 100% đơn gốc.

## Nguồn dữ liệu chuẩn cần đọc
- Ledger:
  - local_ledger
  - local_ledger_item
  - local_ledger_meta
- Tracking lots:
  - global_product_lots
  - list_product_lots trong local_ledger_item (và/hoặc local_ledger_item_meta)
- Non-tracking:
  - global product API/source + ledger stock theo global_product_name_id/SKU

## Rule cốt lõi
- Tracking:
  - Chỉ hoàn vào lot đã xuất ở đơn gốc.
  - Re-activate đúng lot bằng local_product_lot_is_active = 1.
- Non-tracking:
  - Cong lai dung global_product_name_id/SKU da tru trong lan ban goc.
  - Nếu mô hình child HSD, cộng lại đúng child tương ứng.
- Chống hoàn vượt:
  - qty_hoan_luy_ke <= qty_da_ban - qty_da_hoan_truoc

## API đề xuất
- tgs_pos_prepare_return_order
  - Input: order_id
  - Output: dòng hàng/lot còn khả năng hoàn
- tgs_pos_commit_return_order
  - Input: order_id, danh sách dòng hoàn, lý do, người thao tác
  - Output: thông tin phiếu hoàn + kết quả cập nhật tồn

## Kiểm soát rủi ro
- Transaction cho toàn bộ commit hoàn.
- Idempotency key để chặn double submit.
- Lock theo item/lot khi ghi hoàn.
- Lỗi giữa chừng: rollback toàn phần.

## Open questions cần chốt với plugin kho
- Tên constant chính xác của ledger type "Hoàn bán" trong tgs_shop_management.
- Mapping trạng thái ledger header/item khi hoàn một phần.
- Policy lot hết hạn: cho phép re-activate hay chặn.

## UAT tối thiểu
- Partial return tracking đúng lot, đúng trạng thái active.
- Partial return non-tracking đúng source item.
- Đơn mixed tracking/non-tracking không lệch tồn.
- Hoàn nhiều lần trên cùng dòng không vượt số đã bán.
- Case lỗi transaction phải rollback sạch.
