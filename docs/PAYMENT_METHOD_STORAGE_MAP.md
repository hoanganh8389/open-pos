# Payment Method Storage Map

Tài liệu này mô tả:
- Phương thức thanh toán của bill POS đang được lưu ở đâu
- Mỗi type có ý nghĩa gì
- Khi nào dữ liệu nằm ở `payment_receipts`
- Khi nào dữ liệu nằm ở `pending_payment_receipts`

Áp dụng cho luồng POS compact hiện tại trong:
- `functions/ajax/class-tgs-pos-ajax-order.php`

## 1. Nơi lưu chính

Phương thức thanh toán của một bill POS hiện được lưu chủ yếu trong JSON của:
- Bảng `local_ledger_meta`
- Cột `local_ledger_meta_value`
- Gắn với ledger đơn bán qua `local_ledger.local_ledger_meta_id`

Meta JSON của bill thường có các key sau:

```json
{
  "payment_method": "cash",
  "payment_method_label": "Tiền mặt",
  "payment_receipts": [],
  "pending_payment_receipts": [],
  "is_split_payment": 0,
  "payment_sync_status": "completed"
}
```

## 2. Ý nghĩa từng key

### `payment_method`
- Type tổng hợp của bill
- Ví dụ: `cash`, `card`, `ttck_up_vietcombank`, `split`

### `payment_method_label`
- Label để hiển thị ra UI / lịch sử đơn / bill
- Ví dụ: `Tiền mặt`, `Thẻ`, `Quét Mã Vietcombank`, `Hỗn hợp`

### `payment_receipts`
- Danh sách các khoản thu đã ghi nhận thật vào ledger
- Đây là nguồn đáng tin nhất để biết bill đã thu bằng gì
- Với bill đa HTTT đã hoàn tất, mảng này có thể có nhiều dòng

Ví dụ:

```json
[
  {
    "method": "cash",
    "label": "Tiền mặt",
    "amount": 390000,
    "note": ""
  },
  {
    "method": "ttck_up_vietcombank",
    "label": "Quét Mã Vietcombank",
    "amount": 500000,
    "note": "Đồng bộ thanh toán QR từ WooCommerce"
  }
]
```

### `pending_payment_receipts`
- Danh sách các khoản thu chưa được chốt vào ledger
- Chủ yếu dùng cho QR / Woo gateway đang chờ xác nhận
- Khi QR xác nhận xong, hệ thống sẽ chuyển các dòng này sang `payment_receipts`

### `is_split_payment`
- `1`: bill đa hình thức thanh toán
- `0`: bill 1 hình thức thanh toán

### `payment_sync_status`
- Trạng thái đồng bộ phần thanh toán
- Các giá trị đang thấy trong code:
  - `pending`: còn khoản thanh toán chờ xác nhận
  - `paid`: đã đồng bộ xong phiếu thu
  - `completed`: bill hoàn tất ngay từ đầu, không có bước chờ QR

## 3. Nơi lưu phụ của từng phiếu thu

Ngoài meta của bill chính, từng phiếu thu con cũng có meta riêng trong:
- Bảng `local_ledger_meta`
- Cột `local_ledger_meta_value`

Meta phiếu thu được ghi tại `upsert_receipt_meta()` với các key:

```json
{
  "receipt_method": "cash",
  "sale_code": "HD4_ABCDE",
  "payment_method_label": "Tiền mặt"
}
```

Ý nghĩa:
- `receipt_method`: method thực tế của dòng phiếu thu đó
- `sale_code`: mã bill cha
- `payment_method_label`: label để hiển thị

## 4. Các type hiện có trong code

### Type chuẩn đang map label trực tiếp

Trong `get_payment_method_label()` hiện có:

| Type | Label |
|---|---|
| `cash` | `Tiền mặt` |
| `transfer` | `Chuyển khoản` |
| `bank_transfer` | `Chuyển khoản` |
| `card` | `Thẻ` |
| `qr` | `QR CODE` |
| `split` | `Hỗn hợp` |

### Type gateway QR động

Mọi method bắt đầu bằng:

```text
ttck_up_
```

được coi là Woo QR gateway.

Ví dụ:
- `ttck_up_vietcombank`

Label sẽ lấy từ title gateway Woo rồi format lại, ví dụ:
- `Quét Mã Vietcombank`

## 5. Bill lưu như thế nào theo từng trường hợp

### A. Bill tiền mặt

`payment_method`:

```json
"cash"
```

`payment_receipts`:
- Có dòng tiền mặt ngay khi lưu bill

`pending_payment_receipts`:
- Rỗng

`payment_sync_status`:
- `completed` hoặc `paid` tùy luồng snapshot

### B. Bill thẻ

`payment_method`:

```json
"card"
```

`payment_receipts`:
- Có dòng thẻ ngay khi lưu bill

`pending_payment_receipts`:
- Rỗng

### C. Bill QR đơn lẻ

Khi mới bấm thanh toán, chưa xác nhận QR:

```json
{
  "payment_method": "ttck_up_vietcombank",
  "payment_receipts": [],
  "pending_payment_receipts": [
    {
      "method": "ttck_up_vietcombank",
      "amount": 890000,
      "label": "Quét Mã Vietcombank"
    }
  ],
  "is_split_payment": 0,
  "payment_sync_status": "pending"
}
```

Sau khi xác nhận QR:
- Dòng pending được chuyển sang `payment_receipts`
- `pending_payment_receipts` thành rỗng
- `payment_sync_status` thành `paid`

### D. Bill đa HTTT

Ví dụ bill:
- Tiền mặt `390.000`
- QR Vietcombank `500.000`

Trước khi xác nhận QR:

```json
{
  "payment_method": "split",
  "payment_method_label": "Hỗn hợp",
  "payment_receipts": [
    {
      "method": "cash",
      "label": "Tiền mặt",
      "amount": 390000,
      "note": ""
    }
  ],
  "pending_payment_receipts": [
    {
      "method": "ttck_up_vietcombank",
      "label": "Quét Mã Vietcombank",
      "amount": 500000,
      "note": ""
    }
  ],
  "is_split_payment": 1,
  "payment_sync_status": "pending"
}
```

Sau khi xác nhận QR:

```json
{
  "payment_method": "split",
  "payment_receipts": [
    {
      "method": "cash",
      "amount": 390000
    },
    {
      "method": "ttck_up_vietcombank",
      "amount": 500000
    }
  ],
  "pending_payment_receipts": [],
  "is_split_payment": 1,
  "payment_sync_status": "paid"
}
```

## 6. Logic tổng hợp method khi đọc lại bill

Khi hệ thống render danh sách đơn / chi tiết đơn:

- Nếu `payment_receipts` có nhiều hơn 1 dòng:
  - coi bill là `split`
- Nếu chưa có `payment_method` nhưng có 1 dòng trong `payment_receipts`:
  - lấy method của dòng đó
- Nếu còn `pending_payment_receipts`:
  - trạng thái payment sẽ là `pending`

## 7. Mapping từ POS method sang receipt method

Phiếu thu con dùng `map_payment_method()` trước khi lưu.

Hiện ý nghĩa thực tế:
- `cash` -> phiếu thu tiền mặt
- `card` -> phiếu thu thẻ
- `ttck_up_*` -> phiếu thu QR / chuyển khoản qua gateway
- `split` không phải method của từng receipt
  - `split` chỉ là method tổng hợp của bill cha
  - từng dòng receipt bên trong vẫn là `cash`, `card`, `ttck_up_*`...

## 8. File code chính cần xem khi debug

- `build_payment_plan()`
- `prepare_payment_plan_for_immediate_commit()`
- `sync_pending_online_payment()`
- `upsert_receipt_meta()`
- `get_payment_snapshot_from_meta()`
- `format_list_order_row()`

Nằm trong:
- [class-tgs-pos-ajax-order.php](../functions/ajax/class-tgs-pos-ajax-order.php)

