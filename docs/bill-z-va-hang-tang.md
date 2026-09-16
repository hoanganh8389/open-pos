# BILL Z — HÀNG TẶNG VÀ HÀNG KHÔNG GỬI THUẾ

## Cập nhật hành vi POS ngày 16/09/2026

- Mở lại chuyển thủ công dòng quà 0đ từ bill chính sang bill Z trong giai đoạn
  triển khai. Nhân viên bấm dòng trên cả hai màn review và xác nhận trước khi chuyển.
- API/service sử dụng lại luồng chuyển, cập nhật sổ và đồng bộ HTsoft hiện có.
  Vẫn chặn dòng có tiền, hóa đơn đã phát hành và chiều bill Z về bill chính.
  Tự động tách lúc thanh toán vẫn được giữ nguyên.
- In tại POS (tự in hoặc nút In lại/F8) lấy quan hệ phiếu con từ máy chủ,
  chuẩn bị bill chính rồi bill Z trong cùng một lượt in, ngắt trang giữa hai bill.
  Nếu tải một bill thất bại thì báo lỗi trước khi gọi in.
- Việc khóa chuyển thủ công ngày 15/09/2026 đã được gỡ; phần in hai bill vẫn giữ nguyên.

> Đọc file này trước khi đụng vào luồng tách bill, màn *Kiểm tra hàng trước khi
> gửi thuế*, hay bất cứ chỗ nào lọc dòng hàng ra khỏi hoá đơn.

---

## 1. Vì sao có bill Z

Một lần bán ở quầy có thể gồm hai loại hàng khác hẳn nhau về mặt thuế:

| Loại | Ví dụ | Thuế |
|---|---|---|
| Hàng chính | sữa, bỉm khách trả tiền | **khai lên cơ quan thuế** |
| Hàng nội bộ | quà tặng kèm, hàng 0đ, quà của sữa dưới 24 tháng | **không khai**, xử lý nội bộ |

Trước đây tất cả nằm chung một phiếu, tới bước gửi thuế mới lọc ra bằng cờ. Cách
đó để lại hai vết thương: phiếu bán trong sổ lẫn hai loại hàng, và kế toán muốn
sửa gì cũng phải mò vào đúng cái phiếu đang đi thuế.

Nay **tách hẳn thành hai phiếu bán độc lập**:

```
2001AA000641     ← BILL CHÍNH: hàng khai thuế
2001Z000641Z     ← BILL Z: hàng xử lý nội bộ, KHÔNG khai thuế
```

(Dạng mã bán từ 09/2026 — xem `ma-phieu-ban-tuan-tu.md`. Bill Z đổi mốc `AA`→`Z`
và nối `Z` ở cuối, dùng lại số của phiếu cha nên độ dài không đổi. Sổ còn hàng
nghìn bill dạng cũ `26003B01K23` / `26003B01K23Z` vẫn đọc được như thường.)

Bill Z là một phiếu bán đầy đủ (ledger + meta + items + phiếu xuất riêng, tự
duyệt), `local_ledger_parent_id` trỏ về bill chính. Nhờ vậy hoàn hàng, tra cứu,
in bill, sửa sổ đều làm việc trên một phiếu bán bình thường.

---

## 2. Ba luật bất di bất dịch

**Luật 1 — Mã đuôi Z không bao giờ nằm ở bill chính.**
SKU kết thúc bằng `Z` (`201031015Z`) là hàng luôn-nội-bộ. Hệ thống tự tách xuống
bill Z ngay lúc thanh toán, và **nhân viên không được kéo ngược lên bill chính**.
Đây là nhóm quà đi kèm sữa dưới 24 tháng — luật thuế không cho khuyến mãi nhóm
này, kéo lên là sai luật chứ không phải sai thao tác.

**Luật 2 — Chỉ dòng 0đ mới được chuyển xuống bill Z.**
Dòng đã thu tiền của khách bắt buộc lên hoá đơn. Cho chuyển là phiếu thu một
đằng, phiếu bán một nẻo, và tiền hàng khai thuế thiếu so với tiền đã thu.

**Luật 3 — Bill chính LUÔN được lưu, kể cả khi không còn dòng nào.**
Đơn toàn hàng Z thì bill chính vẫn tồn tại trong sổ (0 dòng) và bill Z giữ toàn
bộ hàng. Không khai thuế cho bill rỗng — màn review báo "không có dòng nào phải
gửi thuế" chứ không báo lỗi.

---

## 3. Hàng vào bill Z bằng hai đường

### 3.1 Hệ thống tự tách (lúc thanh toán)

`TGS_POS_Order_Handler::create_order()` chia dòng hàng **trước khi ghi bất cứ
thứ gì**:

```
$under24_ctx = under24_gift_context($products_data);          // đơn có sữa <24m?
$split       = split_products_by_promo_sku($products_data, $under24_ctx);
$should_split = có dòng nhóm Z/quà<24m  &&  tổng tiền nhóm đó == 0;
```

Vào nhóm Z (bill Z) khi **một trong hai**:

- **SKU đuôi Z** — luật cũ.
- **Quà 0đ của sữa dưới 24 tháng** — đơn có hàng chính < 24m, hoặc chính món quà
  là mã < 24m (trừ quà "chờ kế toán duyệt" suy theo mã của chính nó), hoặc client
  đã gắn cờ `is_under24_promo_danger`. Xem `line_is_under24_danger_gift()`. Luật
  thuế không cho khuyến mãi nhóm này nên quà phải nằm ở phiếu tách riêng — trước
  đây để ở bill chính rồi "gạch ngang" ở màn gửi thuế, **nay tách thẳng sang
  bill Z ngay lúc chốt đơn** (giống hệt mã Z).

- Dòng **0đ** → tách, kể cả khi bill chính không còn dòng nào.
- Dòng **có thu tiền** → KHÔNG tách (bất thường; phiếu thu đã dựng theo tổng
  đơn, tách tiền sang phiếu khác là lệch sổ). Dòng đó vẫn bị loại khỏi hoá đơn
  thuế bằng cờ như trước.

Tách hụt là **huỷ cả đơn** (rollback), không bao giờ để bill chính đi tiếp mà
thiếu dòng hàng.

### 3.2 Nhân viên tự chuyển (màn review)

Ở màn *Kiểm tra hàng trước khi gửi thuế*, bấm vào một dòng 0đ của bill chính →
modal hỏi:

> **Bỏ gửi thuế sản phẩm này?**
> Dòng sẽ chuyển sang **bill Z** để xử lý nội bộ.

Bấm xác nhận là **backend chuyển thật** (AJAX), không phải đánh dấu ở giao diện.
Chuyển xong màn review tải lại từ DB, nên thứ nhân viên nhìn thấy luôn là thứ
đang nằm trong sổ.

**MỘT CHIỀU: bill chính → bill Z.** Từ màn review KHÔNG kéo dòng nào từ bill Z
về bill chính được nữa — dù hệ thống tự tách (mã Z, quà sữa <24m) hay nhân viên
tự chuyển. Bấm vào dòng ở bill Z chỉ hiện lời nhắc *"nhờ kế toán chỉnh sổ"*.
Chặn ở cả hai lớp:

- Giao diện: `askMoveReviewLine(it, 'to_main')` luôn hiện toast rồi return
  (`reviewLineCanReturnToMain()` trả `false`).
- Backend: `TGS_POS_Promo_Split_Service::move_item_to_main()` trả `WP_Error`
  ngay; AJAX `tgs_pos_move_line_to_main_bill` cũng chặn sớm.

Lý do: hàng đã ở bill Z là CỐ Ý để ngoài hoá đơn thuế. Cho kéo ngược ngay tại
quầy là mở đường lách (bán xong dúi quà xuống bill Z cho nhẹ thuế, tới màn gửi
thuế lại kéo lên). Muốn khai lại một dòng thì kế toán chỉnh sổ.

`private move()` với nhánh `to_main` GIỮ NGUYÊN để công cụ kế toán sau này dùng.

Bill Z chưa tồn tại (đơn không có mã Z nào) mà nhân viên bấm chuyển: hệ thống
**tạo bill Z ngay lúc đó**, mã = mã bill chính + `Z`, chép đủ nguồn bán và meta
của bill chính — thiếu `local_ledger_source` là màn *Lịch sử đơn hàng* lọc mất,
phiếu nằm trong DB mà nhân viên không thấy đâu.

Chuyển hết dòng lên lại thì **bill Z rỗng vẫn giữ nguyên trong sổ, KHÔNG xoá**
(chốt 27/08/2026). Mã bill Z là cố định `<mã gốc>Z` nên xoá đi là lần sau
chuyển dòng xuống sẽ đụng trùng mã, phải thêm cơ chế hồi sinh phiếu đã xoá —
rắc rối hơn thứ nó giải quyết. Một phiếu 0 dòng nằm trong sổ thì vô hại.

---

## 4. Phân biệt hai loại dòng ở bill Z

| Nguồn | Dấu hiệu | Kéo lại bill chính |
|---|---|---|
| Hệ thống tự tách | SKU đuôi `Z`, hoặc quà sữa <24m (`is_under24_promo_danger`) | **KHÔNG** — khoá cứng, cả ở giao diện lẫn backend |
| Nhân viên chuyển tay | SKU thường, dòng 0đ (nhãn `NV CHUYỂN`) | **KHÔNG** (từ 09/2026) — nhờ kế toán chỉnh sổ |

Cả hai nhóm đều khoá, bấm vào thì hiện câu giải thích chứ không im lặng. Nhãn
`NV CHUYỂN` giờ chỉ để nhân viên biết dòng đó từ đâu ra, không còn nghĩa "bấm
là đưa lại được".

---

## 5. Dữ liệu thay đổi những gì khi chuyển một dòng

Mỗi phiếu bán có một **phiếu xuất kho** (type 2) đi kèm; dòng hàng
(`local_ledger_item`) treo vào phiếu xuất, còn danh sách id thì nằm ở cột
`local_ledger_item_id` (JSON) của cả phiếu bán lẫn phiếu xuất.

Chuyển một dòng = một transaction gồm:

1. Bỏ `item_id` khỏi danh sách của **phiếu bán nguồn** và **phiếu xuất nguồn**.
2. Thêm `item_id` vào danh sách của **phiếu bán đích** và **phiếu xuất đích**.
3. Đổi `local_ledger_item.local_ledger_id` sang phiếu xuất đích.
4. Phiếu thu (type 7) của bill chính cũng gỡ/nhận lại id cho khớp.
5. Chuyển xuống bill Z thì đánh dấu `is_gift` cho dòng đó.

Tổng tiền hai phiếu **không đổi** — vì chỉ dòng 0đ mới được chuyển (Luật 2).
Tồn kho cũng không đổi: hàng vẫn xuất, chỉ là xuất theo phiếu nào.

---

## 6. Chặn ở đâu

| Tình huống | Chặn ở |
|---|---|
| Dòng có tiền → bill Z | JS khoá nút + service trả lỗi |
| BẤT KỲ dòng bill Z → bill chính | JS toast + AJAX chặn sớm + `move_item_to_main()` trả `WP_Error` |
| Đơn đã phát hành hoá đơn rồi | Service trả lỗi (sửa dòng sau khi phát hành là lệch hoá đơn) |
| Dòng không thuộc phiếu đang thao tác | Service trả lỗi |

**Giao diện chỉ là lớp lịch sự.** Mọi luật đều phải chặn lại ở service, vì màn
review gọi thẳng AJAX và ai cũng gọi được.

---

## 7. Bên thuế đọc gì

`tgs-viettel-invoice` chỉ nhìn **bill chính**:

- Danh sách dòng để dựng hoá đơn lấy từ `local_ledger_item_id` của bill chính.
  Dòng đã chuyển xuống bill Z không còn ở đó nữa nên không cần lọc gì thêm.
- Bill chính 0 dòng → không phát hành hoá đơn, không báo lỗi. Đơn đó xử lý nội
  bộ hoàn toàn.
- Bill Z không bao giờ tự đi thuế (xem filter `tgs_pos_send_promo_split_to_tax`).

### Màn *Danh sách gửi hoá đơn thuế* chỉ giữ ba trạng thái

**chưa gửi · gửi thất bại · đã gửi thành công** — không có nhóm thứ tư. Bốn loại
chứng từ dưới đây bị cắt ngay từ máy chủ (cắt TRƯỚC bộ đếm, để con số trên chip
luôn khớp số dòng bên dưới):

| Loại | Vì sao không hiện |
|---|---|
| Bill Z (con của một phiếu bán, mã kết thúc bằng `Z`) | không bao giờ gửi thuế |
| Đơn toàn mã Z không có phiếu cha (dữ liệu đời trước) | như trên |
| Bill chính **0 dòng** | chuyển hết xuống bill Z rồi, bấm gửi cũng chỉ nhận "không có dòng nào phải gửi" |
| Phiếu điều chỉnh trạng thái `skipped` | hoàn hàng của bill Z, hoặc phần hàng trả vốn không nằm trên hoá đơn nào |

Tất cả vẫn nằm nguyên trong sổ, xem ở màn *Lịch sử đơn hàng* — chỉ là không bày
ra màn gửi thuế. Đơn nào lỡ đã phát hành hoá đơn thật thì vẫn hiện, vì lúc đó nó
là chứng từ thuế thật.

Kế toán cần khai bù hay sửa gì thì làm trên bill Z — không đụng tới hoá đơn đã
phát hành của bill chính.

### Hoàn hàng của bill Z thì KHÔNG lập hoá đơn điều chỉnh

Bill Z không bao giờ đi thuế, nên trả hàng của nó cũng chẳng có hoá đơn gốc nào
để giảm trừ. Luồng hoàn hàng nhận ra bill Z (`sale_is_promo_split_bill()`) và
đóng luôn hàng chờ ở trạng thái **`skipped`** — màn *Gửi thuế* xếp vào nhóm
"Không cần gửi", không phải "Chờ kế toán".

Nhận diện = **có `local_ledger_parent_id` + mã kết thúc bằng `Z`**, chứ không so
`mã_con === mã_cha . "Z"`: bill Z dạng mới `2001Z000641Z` KHÁC `2001AA000641` +
`"Z"`. Và mã phiếu đời cũ sinh ngẫu nhiên có thể tự kết thúc bằng Z
(`HD113_QFXFZ` — có thật) mà vẫn là đơn bán bình thường — chúng không có phiếu
cha nên vẫn bị loại đúng.

Hoàn hàng của **bill chính** thì giữ nguyên luồng cũ: có hoá đơn gốc thì lập
điều chỉnh giảm, chưa có thì chờ kế toán.

---

## 8. Chỗ code phải nhớ

| Việc | File |
|---|---|
| Luật SKU đuôi Z, tách lúc thanh toán | `functions/class-tgs-pos-order-handler.php` |
| Chuyển dòng qua lại giữa hai bill | `functions/class-tgs-pos-promo-split-service.php` |
| Hai endpoint AJAX cho màn review | `functions/ajax/class-tgs-pos-ajax-promo-split.php` |
| Màn review (giao diện) | `templates/front/pos-viettel-tax.php` |
| Màn review (logic) | `assets/js/pos-viettel-tax.js` |
| Đọc dữ liệu review, dựng hoá đơn | `tgs-viettel-invoice/tgs-viettel-invoice.php`, `includes/class-tgs-viettel-invoice-flow-service.php` |
| Quy luật đặt mã phiếu bán + bill Z (`to_split_code`) | `includes/class-tgs-pos-sale-code.php`, `docs/ma-phieu-ban-tuan-tu.md` |
