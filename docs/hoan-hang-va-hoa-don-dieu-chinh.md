# Hoàn hàng → hoá đơn điều chỉnh giảm: thứ tự các bước ở quầy

> Sửa 09/2026 theo yêu cầu vận hành. Trước đó hoàn xong chỉ hiện một hộp
> `alert()` rồi đẩy toàn bộ việc thuế sang màn **Thiết lập → Kiểm tra gửi thuế**.

## 1. Vì sao đổi

Hoàn hàng luôn đẻ ra một **hoá đơn điều chỉnh giảm** cho hoá đơn gốc. Bản trước
cố tình KHÔNG hiện nó ra ở quầy — sợ nhân viên rối, vì đây đúng là khâu hay
hỏng nhất (hoá đơn gốc chưa được CQT cấp mã, mã số thuế người mua sai,
INVOICE_NULL…). Mọi phiếu hoàn đều đã được xếp vào hàng đợi thuế nên không mất
phiếu nào; kế toán xử lý sau.

Nhưng thực tế: **phiếu điều chỉnh nằm im ở màn Gửi thuế thì không ai nhớ ra**.
Người đứng quầy vừa hoàn hàng là người biết rõ nhất đơn đó có gì; để tới lúc kế
toán mở màn Gửi thuế thì đã mất ngữ cảnh.

Nên đưa bước xem trước hoá đơn điều chỉnh **về ngay sau lúc hoàn**, nhưng
**không được để nó chặn đường tiền/hàng**.

## 2. Nguyên tắc chốt

> **Hàng và tiền là việc của quầy và phải xong trước. Thuế đi sau, và thuế hỏng
> thì không được kéo theo bất cứ thứ gì.**

Cụ thể:

- Phiếu hoàn, hoàn kho, hoàn tiền, phiếu bán đối trừ — đã ghi sổ xong **trước
  khi** bất kỳ màn thuế nào bật lên. Đóng màn thuế giữa chừng, mất mạng, Viettel
  từ chối: sổ vẫn đúng.
- Hoá đơn điều chỉnh gửi lỗi ⇒ **vẫn đi tiếp** sang bước sau. Xem lại và gửi lại
  ở màn **Kiểm tra gửi thuế** bất cứ lúc nào.
- Hai hoá đơn (điều chỉnh giảm của phiếu hoàn ↔ hoá đơn của phiếu bán mới) là
  **hai việc độc lập**. Không cái nào là điều kiện của cái nào.

## 3. Luồng SAU khi sửa

### 3.1 Hoàn hàng (KHÔNG đổi trả)

```
Bấm "Xác nhận hoàn hàng"
   └─ server: phiếu hoàn + hoàn kho + phiếu chi   ✔ đã ghi sổ
   └─ hook điều chỉnh thuế dựng sẵn payload + hàng đợi
        ↓
[MÀN 1] Kiểm tra hoá đơn điều chỉnh trước khi gửi thuế
        • "Gửi hoá đơn điều chỉnh →"  → gửi Viettel/CQT ngay
        • "Đóng"                      → để dành, gửi ở màn Kiểm tra gửi thuế
        ↓
   xong.
```

Trước đây bước MÀN 1 là một `alert()` chỉ nói "phiếu điều chỉnh đã được lưu ở
màn Gửi thuế".

### 3.2 Hoàn hàng KẾT HỢP đổi trả

Đây là chỗ thứ tự quan trọng nhất.

```
Màn hoàn → chọn hàng trả → mở màn bán, chọn hàng mới
        ↓
Bấm "Xác nhận hoàn kết hợp đổi trả"
   └─ server (một transaction): phiếu hoàn → phiếu bán đối trừ → phiếu thu
        ✔ khách đã xong, đã đối trừ, đã in được bill
        ↓
[MÀN 1] Kiểm tra hoá đơn ĐIỀU CHỈNH GIẢM (của phiếu hoàn)
        • gửi được  → báo thành công, bấm "Tiếp tục"
        • gửi lỗi   → hiện lỗi, vẫn bấm "Tiếp tục" được
        ↓  (dù kết quả nào cũng đi tiếp)
[MÀN 2] Kiểm tra hàng trước khi gửi thuế (của phiếu BÁN mới)
        • luồng cũ, không đổi gì
        ↓
   xong.
```

**Vì sao MÀN 1 phải nằm SAU nút xác nhận, không phải trước:**
chừng nào nhân viên chưa chốt xong phần đổi trả thì chưa có gì chắc chắn để
điều chỉnh — bày hoá đơn điều chỉnh ra lúc đó là bắt họ quyết một việc thuế
trong khi giao dịch bán còn dở. Phải đổi trả xong, ghi sổ xong, rồi mới tới
thuế.

**Vì sao MÀN 1 không được chặn MÀN 2:** hai hoá đơn độc lập. Điều chỉnh giảm
hỏng là chuyện của hoá đơn gốc (thường vì CQT chưa cấp mã cho nó), không liên
quan gì tới hoá đơn của phiếu bán mới — mà phiếu bán mới thì khách đang đứng
đợi lấy.

### 3.3 Vào xem lại phiếu rồi gửi lại

**Không đổi.** Màn **Kiểm tra gửi thuế** vẫn là nơi xem lại và gửi lại mọi phiếu
điều chỉnh còn treo (`openReturnAdjustment` → cùng hộp thoại đó).

## 4. Các trạng thái `tax_adjustment` và cách hiện

Server trả về trong `result['tax_adjustment']` (xem
`TGS_Viettel_Invoice_Return_Adjustment::on_return_committed`):

| status | Nghĩa | Ở quầy hiện gì |
|---|---|---|
| `preview_required` | Dựng được payload, chờ xác nhận gửi | Tờ hoá đơn điều chỉnh đầy đủ + nút "Gửi hoá đơn điều chỉnh →" |
| `blocked` | Hoá đơn gốc chưa phát hành / chưa được CQT chấp nhận | Hộp trạng thái, nêu lý do, không có nút gửi |
| `error` | Không dựng được payload | Hộp trạng thái đỏ |
| `done` | Đã gửi trước đó | Hộp trạng thái xanh |
| `not_required` | Không có gì để điều chỉnh (bill Z, dòng chưa từng kê thuế) | **Không mở màn nào** — chỉ một dòng thông báo |

`not_required` cố ý không mở hộp thoại: bắt nhân viên bấm Đóng một hộp chỉ để
nói "không có việc gì" là thêm thao tác vô ích, ngày nào cũng gặp.

## 5. Chỗ code

| Việc | File |
|---|---|
| Hộp thoại xem trước hoá đơn điều chỉnh (dùng chung 3 nơi) | `assets/js/pos-return-tax-preview.js` — `TGSReturnTaxPreview.open(adjustment, options)` |
| Hoàn KHÔNG đổi trả: mở hộp sau khi hoàn | `assets/js/pos-return-modal.js` — `notifyReturnDone()` |
| Hoàn KẾT HỢP đổi trả: chuỗi MÀN 1 → MÀN 2 | `assets/js/pos-payment.js` — `openPaidReceiptWithViettelReview()` |
| Đưa `tax_adjustment` của phiếu hoàn ra tới client | `functions/ajax/class-tgs-pos-ajax-order.php` — `commit_exchange_return()` → `exchange_tax_adjustment` trong response |
| Dựng `tax_adjustment` | `tgs-viettel-invoice/includes/class-tgs-viettel-invoice-return-adjustment.php` — `on_return_committed()`, `preview_result()` |
| Xem lại / gửi lại sau | `assets/js/pos-viettel-tax.js` — `openReturnAdjustment()` |

## 6. Điều KHÔNG đổi

- Hàng đợi điều chỉnh vẫn được ghi trong **mọi** trường hợp, kể cả `blocked` và
  `skipped`. Đóng hộp thoại không làm mất phiếu.
- Màn Kiểm tra gửi thuế giữ nguyên toàn bộ chức năng.
- Thứ tự ghi sổ phía server giữ nguyên: phiếu hoàn tạo TRƯỚC phiếu bán đối trừ,
  trong cùng một transaction (xem `commit_pos_sale()`).
- Hoàn của **bill Z** vẫn `not_required` — bill Z không đi thuế.
