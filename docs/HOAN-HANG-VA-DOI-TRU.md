# Hoàn hàng và hoàn đối trừ

Tài liệu cho người sẽ sửa luồng hoàn hàng ở POS. Ghi lại **vì sao** làm như hiện
tại, không chỉ làm gì — phần "vì sao" mới là thứ đọc code không ra.

Cập nhật: 19/08/2026.

---

## 1. Có đúng hai loại hoàn

| Loại | Nút ở màn xem lại bill | Kết quả |
|---|---|---|
| **Hoàn thường** | `Hoàn hàng (không đổi trả)` (đỏ) | 1 phiếu hoàn. Trả hàng, trả tiền, xong. |
| **Hoàn kèm đổi trả** | `Hoàn hàng kết hợp đổi trả` (cam) | 1 phiếu hoàn + 1 phiếu bán mới, chốt cùng lúc. |

Cố ý tách **hai nút** chứ không dùng một nút rồi hỏi lại. Nhân viên biết mình cần
cái nào **trước khi** bấm; hỏi sau khi bấm chỉ là thêm một bước.

Nút `Hoàn hàng kết hợp đổi trả` chỉ hiện khi màn Đơn hàng đang mở **bên trong
POS** — mở thẳng bằng URL thì không có giỏ hàng nào để bán tiếp.

### Nhãn nút nói việc sẽ xảy ra, không nói tên nghiệp vụ

Nút cam trước đây ghi `Hoàn đối trừ`. "Đối trừ" là chữ của kế toán: nửa số người
đứng quầy đọc xong vẫn phải hỏi lại nó khác `Hoàn hàng` chỗ nào. Nay cả hai nhãn
đều mô tả **kết quả**: một cái *không* đổi trả, một cái *kết hợp* đổi trả.

Chữ "đối trừ" chỉ còn ở nơi nó thật sự là phép tính — số tiền bù trừ giữa hàng
hoàn và hàng bán mới.

Nhãn + tooltip của cả hai nút do **một hàm duy nhất** sinh ra:
`TGSReturnModal.describeButtons(detail)`. Trước đây màn Đơn hàng và Sổ CSKH mỗi
nơi tự ghép chuỗi, nên đổi chữ một chỗ là hai màn nói khác nhau ngay.

### Modal hoàn tự giới thiệu nó đang làm gì

Hai luồng dùng **chung** bảng chọn hàng. Bấm nhầm nút xong nhìn vào màn hình
không có gì phân biệt — đến lúc nhận ra thì phiếu đã tạo. Nên:

| | Tiêu đề modal | Nút xác nhận |
|---|---|---|
| Hoàn thường | Hoàn hàng (không đổi trả) | `Xác nhận hoàn` |
| Hoàn kèm đổi trả | Hoàn hàng kết hợp đổi trả — **Bước 1/2: chọn hàng hoàn** | `Tiếp tục: chọn hàng đổi` |

Nút ở luồng đổi trả **không** ghi "Xác nhận hoàn" vì bấm nó chưa tạo phiếu gì cả
— chỉ chuyển hàng hoàn sang màn bán hàng (mục 3). Ghi "xác nhận" ở đó là nói sai
về thứ vừa xảy ra.

Ngay dưới tiêu đề là dải thông tin cơ bản, đọc như đầu một phiếu bán:

```
Phiếu bán gốc: HD1_26EVK    Khách hàng: Nguyễn Văn A · 0912...
Ngày bán: 19/08/2026 10:12  Nhân viên hoàn: Thuỷ    Thời điểm hoàn: 19/08/2026 23:41
```

Mã phiếu lấy lại từ `sale_code` trong phản hồi của `tgs_pos_prepare_return_order`
— tức là đọc thẳng từ `wp_local_ledger`. Bill trên màn hình có thể đã cũ, mà hoàn
là việc không được phép nhầm phiếu.

> ⚠️ **Bill phải được chụp lại TRƯỚC khi đóng.**
> Cả hai màn đều gọi `closeOrderDetail()` rồi mới `TGSReturnModal.open()`, mà hàm
> đó gán `currentOrderDetail = null`. Đọc bill sau đó là đọc phải `null` — dải
> thông tin từng hiện `Phiếu bán gốc: #1259` và `Ngày bán: —` vì đúng lỗi này.
> Nên hai màn truyền `{ detail }` vào `TGSReturnModal.open()`, module giữ trong `returnModalDetail`.

Giờ hoàn lấy lúc **mở modal** — là lúc nhân viên bắt đầu thao tác — nên có thể
lệch vài phút với giờ ghi vào phiếu. Tên nhân viên lấy từ `window.tgsPosCurrentUser`,
khai ở `pos-layout-common.php`: các trang con mở trong iframe là document riêng,
không với sang `posTailwindConfig.cashierName` của màn POS chính được.

---

## 2. Vì sao đối trừ KHÔNG phải một loại phiếu riêng

Dưới DB luôn là **hai phiếu tách bạch**:

- một **phiếu hoàn** (`TGS_POS_Return_Service::create_return`)
- một **phiếu bán mới** (`TGS_POS_Order_Handler::create_order`)

Không có phiếu thứ ba tên "đối trừ". Lý do là **hoá đơn thuế của hai loại đi hai
đường khác nhau**:

- Hoá đơn **điều chỉnh** (cho phiếu hoàn) **bắt buộc có phiếu bán gốc làm cha** —
  `originalInvoiceId` + `originalInvoiceIssueDate`.
- Hoá đơn **bán mới** không có cha, phát hành như mọi đơn khác.

Gộp thành một phiếu là tự tay phá cấu trúc mà cơ quan thuế yêu cầu.

"Đối trừ" chỉ là **cách trình bày**: cho nhân viên biết rốt cuộc thu thêm hay trả
lại bao nhiêu. Tiền hai bên tự hiểu — khách trả thêm thì thu, shop trả lại thì
chi từ két.

---

## 3. Luồng đối trừ, theo đúng thứ tự xảy ra

```
Sổ CSKH / Đơn hàng  →  xem lại bill  →  bấm "Hoàn hàng kết hợp đổi trả"
        │
        ▼
Modal hoàn (chế độ đối trừ)  ── chọn hàng + số lượng ──┐
        │                                              │
        │  KHÔNG tạo phiếu gì cả                       │
        ▼                                              │
postMessage 'tgs_pos_exchange_start'  ─────────────────┘
        │
        ▼
POS ghi nhớ: exchangeReturn.pending = { saleLedgerId, returnItems, refundTotal… }
        │
        ▼
Bán hàng BÌNH THƯỜNG trên giỏ thật — tìm hàng, khuyến mãi, đổi ĐVT…
Dải đối trừ luôn hiện: Tiền hoàn − Hàng bán mới = thu thêm / trả lại
(có link "Bỏ phần hoàn" để quay về bán hàng bình thường)
        │
        ▼
Nút "Thanh toán" ĐÃ BỊ THAY bằng "Xác nhận hoàn kết hợp đổi trả"
        │
        ▼
Hộp xác nhận  →  confirmExchangeCheckout()  →  processSubmitOrder()
        │
        ▼
saveOrderToServer() thấy pending  →  submitExchangeReturn()
        │
        ▼
tgs_pos_exchange_commit  →  phiếu hoàn + phiếu bán mới, MỘT lần gọi
```

### Vì sao không tạo phiếu hoàn ngay khi bấm xác nhận ở modal

Vì **bỏ dở giữa chừng là chuyện thường**: khách đổi ý, không tìm được hàng thay
thế, hết tồn. Tạo phiếu hoàn trước rồi mới đi bán sẽ để lại **phiếu hoàn mồ côi**
mỗi lần như vậy, và kho lệch mà không ai biết.

Nên: chọn hàng hoàn chỉ là **ghi nhớ trong trình duyệt**. Chưa có gì xuống DB cho
tới lúc bấm Thanh toán.

### Vì sao bán hàng trên giỏ thật, không phải bảng con trong modal

Bản cũ nhét việc bán hàng vào bảng "2. Hàng đổi mới" bên trong modal đổi hàng:
không tìm được sản phẩm, không chạy khuyến mãi, không đổi được ĐVT — không giống
gì màn bán thật. Nhân viên phải học **hai cách bán khác nhau** cho cùng một việc.

Nay dùng đúng màn bán hàng. Không phải học gì thêm.

---

## 4. Rẽ nhánh ở đúng một chỗ

```js
// assets/js/pos-order.js
saveOrderToServer() {
  if (this.hasPendingExchangeReturn()) {
    return this.submitExchangeReturn();
  }
  …
}
```

Mọi đường chốt đơn — bấm Thanh toán, phím tắt, in bill — đều đi qua
`saveOrderToServer()`. Kẹp ở **một** chỗ này thì không có ngả nào lọt, và thêm
đường vào mới sau này cũng tự đúng.

`submitExchangeReturn()` trả về **cùng hình dạng** `{ success, data, message }`
như `saveOrderToServer()`, nên phần gọi ở trên không cần biết mình vừa tạo một
phiếu hay hai.

**Lỗi thì GIỮ nguyên `pending`** để nhân viên bấm lại được. Xoá lúc lỗi là mất
luôn danh sách hàng hoàn vừa chọn.

Hộp xác nhận đối trừ (mục 5b) cũng đi qua đây: `confirmExchangeCheckout()` gọi
`processSubmitOrder()` như mọi đơn khác, rồi mới tới `saveOrderToServer()` và rẽ
nhánh. Không có đường tắt nào bỏ qua chỗ rẽ này.

---

## 5. Thuế gửi sau, không gửi tại quầy

Trước đây hoàn xong là mở ngay màn xem trước hoá đơn điều chỉnh. Đã bỏ.

**Vì sao bỏ được:** mọi lần hoàn đều đã ghi một dòng vào hàng đợi thuế — xem
`upsert_queue()` trong `tgs-viettel-invoice/includes/class-tgs-viettel-invoice-return-adjustment.php`,
kể cả nhánh `blocked` lẫn `skipped`. Không mất phiếu nào.

**Vì sao nên bỏ:** khâu thuế đúng là chỗ hay hỏng nhất — `INVOICE_NULL`, mã số
thuế người mua sai, hoá đơn gốc chưa được CQT cấp mã. Bắt nhân viên xử lý mấy thứ
đó trong lúc khách đứng chờ là ngược. Kho và tiền đã xong tại quầy; thuế là việc
của kế toán, làm ở màn **Gửi thuế** — nơi đã có sẵn xem lại, bỏ tích từng dòng và
gửi lại.

Áp dụng cho **cả ba** lối vào hoàn: màn Đơn hàng, Sổ chăm sóc khách hàng, trang
Khách hàng.

> ⚠️ **Rủi ro đã biết:** hoãn thì dễ quên. Nên có số đếm phiếu chưa gửi trên menu
> Gửi thuế. Chưa làm — nếu bạn đang đọc dòng này và nó vẫn chưa có, đó là việc
> đáng làm tiếp.

---

## 5b. Chốt đơn đối trừ đi đường riêng

Khi hoá đơn đang đối trừ, nút **Thanh toán** được thay bằng **Xác nhận hoàn kết
hợp đổi trả** (màu cam). Bấm vào ra một hộp xác nhận, không đi qua luồng thanh toán
thường.

**Vì sao tách riêng:** luồng thường còn chọn hình thức trả, thu tiền mặt, QR,
chia nhiều phương thức. Đối trừ thì **luôn tiền mặt** và số tiền đã chốt sẵn từ
hai phiếu — đi chung chỉ tổ kéo theo một đống bước không dùng tới, và mỗi lần
sửa luồng bán lại phải nhớ thử lại cả đối trừ.

Hộp xác nhận trả lời đúng một câu: **cầm của khách bao nhiêu**.

```
Phiếu hoàn HD1_ZSKAB        −460.000
Hàng bán mới (thu tiền mặt)   78.000
─────────────────────────────────────
Trả lại khách từ két         382.000 đ
```

### Mọi lối vào thanh toán đều bị kéo về hộp này

Đổi nhãn cái nút là **chưa đủ**. Còn nhiều đường khác chốt đơn:

- nút "Tiến hành thanh toán" trong modal khuyến mãi
- phím Enter
- hai nút `submitOrder()` ở giao diện cũ

Nên chốt chặn đặt ở **`submitOrder()`** — chỗ mọi hình thức thanh toán đều đi
qua. Thêm lối vào mới sau này cũng tự đúng.

`confirmExchangeCheckout()` bật cờ `_exchangeCheckoutConfirmed` để đi qua chính
cổng đó, rồi gọi `submitOrder()` — **không gọi tắt `processSubmitOrder()`**, vì
`submitOrder()` còn kiểm mã hàng đã khai thuế suất chưa và đối chiếu lại tồn/giá
với server. Gọi tắt là hoá đơn đối trừ thành loại duy nhất không được kiểm, mà
nó lại là loại đụng vào kho hai chiều cùng lúc.

### Cả hai phiếu đều TIỀN MẶT

Nhân viên có thể đã chọn QR hoặc chia tiền trước khi bấm hoàn đối trừ.
`confirmExchangeCheckout()` ép về tiền mặt, xoá `splitPayments`, và báo một câu
cho biết đã đổi.

Vì **hai phiếu phải khớp nhau**: phiếu hoàn chi tiền mặt mà phiếu bán ghi chuyển
khoản thì đối chiếu két cuối ngày lệch đúng phần chênh, và không ai lần ra được
vì mỗi phiếu nhìn riêng đều hợp lệ.

### Con số HIỆN khác con số GHI SỔ

| | Giá trị | Ở đâu |
|---|---|---|
| Hiện ở hộp xác nhận | phần chênh lệch | `getPendingExchangeDifference()` |
| Ghi vào phiếu thu | **tiền của phiếu bán** | `customerCashGiven` |

`confirmExchangeCheckout()` đặt `customerCashGiven = getTotalWithTax()` — tiền
của **phiếu bán mới**, không phải phần chênh. Phiếu thu dựng trên số này
(`build_payment_plan` phía server cũng dùng `$replacement_total`).

**Ghi phần chênh vào là phiếu bán mang công nợ đúng bằng tiền hoàn** — sai sổ mà
không ai thấy ngay. Có test chốt việc này.

Két thực tế chênh đúng phần hiệu, vì phiếu hoàn chi tiền ra riêng.

---

## 5c. Hai phiếu, và chuyện phiếu thứ hai hỏng

`commit_exchange()` tạo phiếu hoàn **trước**, phiếu bán mới **sau**. Nếu phiếu
bán hỏng, server vẫn trả `success: true` nhưng kèm:

```php
'partial_success'    => 1,
'replacement_error'  => '<lý do>',
```

`submitExchangeReturn()` **phải** coi đó là lỗi. Bỏ qua cờ này là POS in bill cho
một phiếu chưa từng tồn tại — nhân viên đưa hàng cho khách, kho không trừ, tìm
trong Đơn hàng cũng không thấy. Đã xảy ra thật.

Cũng coi là lỗi khi `replacement_result` rỗng dù không có cờ `partial_success` —
đúng cái bẫy bên dưới.

**Vẫn xoá `pending` dù báo lỗi.** Phiếu hoàn ĐÃ tạo rồi; giữ lại thì bấm lần nữa
là ra phiếu hoàn thứ hai cho cùng số hàng.

### Đơn 0đ vẫn phải tạo phiếu bán

Chỗ này từng chặn:

```php
if (empty($replacement_products) || $replacement_total <= 0) return $response;
```

Hàng mã **Z luôn là 0đ**. Khách trả hàng có tiền rồi lấy một món quà 0đ là chuyện
bình thường — con số 0 nói về **tiền**, không nói rằng không có hàng.

Dòng chặn đó tạo ra tình huống tệ nhất: phiếu hoàn có, phiếu bán không, mà
`partial_success` vẫn là 0 nên không ai biết. Nay chỉ còn chặn khi thật sự không
có dòng hàng nào.

---

## 5d. Một bản modal hoàn cho mọi màn

Màn **Đơn hàng** và **Sổ chăm sóc khách hàng** đều cho xem lại bill rồi hoàn.
Trước đây mỗi màn tự dựng một modal:

| | Màn Đơn hàng | Sổ CSKH (cũ) |
|---|---|---|
| Mô phỏng phiếu bán (ĐVT, đơn giá, CK) | có | **không** |
| Biết còn hoàn được bao nhiêu | có | không |
| Nút hoàn kèm đổi trả | có | **không** |
| Luật tính hạn hoàn | `getReturnEligibilityInfo` | hàm riêng `returnDeadline` *(đã xoá)* |

Hai bộ luật cho cùng câu hỏi *"đơn này còn hoàn được không"* là kiểu gì cũng có
ngày trả lời khác nhau, mà không ai biết bản nào đúng.

**Nay một bản:**

- `templates/front/partials/pos-return-modal.php` — markup
- `assets/js/pos-return-modal.js` — toàn bộ logic, nạp ở `pos-layout-common.php`

```js
TGSReturnModal.init({
  getOrderDetail:   () => currentOrderDetail,
  closeOrderDetail: () => closeOrderDetail(),
  onDone:           () => loadOrders(),      // hoặc load() ở màn báo cáo
});

TGSReturnModal.open(saleLedgerId);                   // hoàn thường
TGSReturnModal.open(saleLedgerId, { offset: true }); // hoàn đối trừ
```

Module **tự chứa**: mang theo `escapeHtml`, `formatNumber`, `formatDateTime`,
`parseLocalDateTime` của riêng nó, và tự lo phím Esc. Hai trang đang dùng đặt
tên helper khác nhau (`escapeHtml` / `esc`), và để trang chủ quản lo Esc thì có
trang sẽ quên — Sổ CSKH đã từng quên đúng chỗ đó.

> ⚠️ **`init()` phải đợi DOM sẵn sàng — đừng gọi ở top-level.**
> `pos-return-modal.js` nạp ở `<head>` bằng `defer`, nên nó chạy **sau** hai chỗ dùng nó:
>
> | Nơi gọi | Nạp kiểu gì | Gọi thẳng ở top-level thì sao |
> |---|---|---|
> | `pos-orders.php` | `<script>` inline | `ReferenceError` → **chết cả khối script**, mất luôn `loadOrders()` và `initEvents()` → trang trắng "Chưa có đơn hàng nào", ô ngày trống |
> | `pos-bctk-reports.js` | footer, không `defer` | Có `if (window.TGSReturnModal)` nên không nổ, chỉ **lặng lẽ bỏ qua init** → modal mở được nhưng không đóng bill, hoàn xong không tải lại danh sách |
>
> Script `defer` luôn chạy xong trước `DOMContentLoaded`, nên chờ sự kiện đó là đủ.
> Cả hai nơi đều bọc trong `initReturnModal()` và gọi khi DOM sẵn sàng. Có test chặn.

> ⚠️ Markup gọi `TGSReturnModal.close()` / `.submit()`, **không** gọi
> `closeReturnModal()` trực tiếp: các hàm đó nằm trong IIFE, không còn toàn cục.
> Có test chặn việc vô tình đổi lại thành hàm toàn cục.

---

## 6. Những gì đã gỡ bỏ, và vì sao

| Đã bỏ | Lý do |
|---|---|
| Nút `Chọn khách để hoàn` ở màn bán hàng | Vào Sổ CSKH tìm theo mã hàng/tên khách là ra hoá đơn, xem lại bill rồi hoàn từ đó. Không cần một lối vào riêng. |
| Modal `Hoàn hàng / đổi hàng` (357 dòng) | Bảng bán hàng con trong modal — xem mục 3. |
| `openExchangeReturnModal`, `closeExchangeReturnModal`, `canOpenExchangeReturn` | Mở một modal không còn tồn tại. |
| Modal hoàn riêng của Sổ CSKH (**32 dòng markup + 114 dòng JS**) | Trùng chức năng với màn Đơn hàng nhưng thiếu ĐVT, đơn giá, chiết khấu và nút đối trừ — xem mục 5d. |
| Nhãn nút hoàn ghép tay ở `pos-orders.php` và `pos-bctk-reports.js` | Hai màn tự ghép chuỗi cho cùng một nút. Nay `TGSReturnModal.describeButtons()` — xem mục 1. |
| `returnDeadline` | Bộ luật hạn hoàn **thứ hai**, bản riêng của Sổ CSKH. Hai bộ luật cho cùng câu hỏi "đơn này còn hoàn được không" thì kiểu gì cũng có ngày trả lời khác nhau. Nay chỉ còn `TGSReturnModal.getEligibility`. |
| 22 hàm còn lại của modal cũ (**386 dòng**) | Bộ chọn đơn, bảng hàng hoàn, cụm lưu nháp theo tab — không ai gọi nữa. `loadExchangeReturnOrders` còn gọi `canOpenExchangeReturn()` đã bị xoá, gọi vào là nổ. |
| Toàn bộ trường thừa của state đổi hàng | Chỉ còn `pending`. Giữ lại các ô của modal đã gỡ chỉ khiến người đọc sau tưởng chúng còn dùng rồi đi tìm chỗ ghi vào. Bản sao dự phòng trong `pos-tailwind.js` cũng rút theo — chép state ra hai nơi là chắc chắn có ngày lệch. |

`assets/js/pos-exchange-return.js`: **699 → 307 dòng**, còn đúng 12 hàm.

---

## 7. Nơi cần sửa khi đổi luồng

| Việc | File |
|---|---|
| Hai nút ở màn xem lại bill (markup) | `templates/front/partials/pos-order-detail-modal.php` |
| **Nhãn + tooltip hai nút** | `assets/js/pos-return-modal.js` (`describeReturnButtons`) — đừng ghép chuỗi ở trang |
| Markup modal hoàn (tiêu đề, dải thông tin) | `templates/front/partials/pos-return-modal.php` |
| Tiêu đề / nhãn nút theo từng luồng | `assets/js/pos-return-modal.js` (`renderReturnHeader`, `submitLabel`) |
| Dải thông tin đầu modal hoàn | `assets/js/pos-return-modal.js` (`renderReturnMeta`) |
| Tên nhân viên cho trang con | `templates/front/partials/pos-layout-common.php` (`window.tgsPosCurrentUser`) |
| Ảnh chụp bill truyền vào modal | `templates/front/pos-orders.php`, `assets/js/pos-bctk-reports.js` (`{ detail }`) |
| Chế độ đối trừ của modal hoàn, gửi payload | `assets/js/pos-return-modal.js` (`returnModalOffsetMode`) |
| Nhận payload, dải đối trừ | `templates/front/pos-layout-tailwind.php` |
| Trạng thái `pending`, chốt đơn | `assets/js/pos-exchange-return.js` |
| Nút + hộp xác nhận đối trừ | `templates/front/pos-layout-tailwind.php` (`showExchangeConfirmModal`) |
| Mở / chốt hộp xác nhận | `assets/js/pos-exchange-return.js` (`openExchangeConfirmModal`, `confirmExchangeCheckout`) |
| Rẽ nhánh lúc thanh toán | `assets/js/pos-order.js` (`saveOrderToServer`) |
| Ghép hai phiếu phía server | `functions/class-tgs-pos-exchange-return-service.php` (`commit_exchange`) |

---

## 7b. Cách tự rà khi sửa xong

```bash
# JS trong <script> của template — php -l KHÔNG kiểm được phần này
node tools/check-inline-js.js templates/front/*.php templates/front/partials/*.php
```

Và kiểm xem còn hàm nào không ai gọi: gom mọi tên hàm khai trong
`pos-exchange-return.js` rồi tìm ngược trong `assets/js`, `templates/front`.
Code chết ở đây nguy hiểm hơn nơi khác vì nó **trông vẫn chạy được** — cho tới
lúc ai đó nối dây vào một hàm gọi tới thứ đã bị xoá.

---

## 8. Ba cái bẫy đã dẫm phải

**Dòng chặn im lặng.** Nút đổi nhãn thành "Hoàn tiếp" khi đơn đã từng hoàn, nhưng
trong hàm xử lý còn `if (has_return > 0) return;` — hai điều kiện đó là một, nên
nút "Hoàn tiếp" **chưa bao giờ chạy được** và bấm vào không có một lời nào. Sửa
xong mới thấy file còn **hai** hàm `openReturnModalFromDetail` trùng tên, bản sau
ghi đè bản trước.

Bài học: nút mà bấm không phản hồi gì thì hoặc làm việc, hoặc nói vì sao không.
Không có cửa thứ ba.

**Thêm cột mà quên một hàng.** Bảng có ba hàng — tiêu đề, hàng lọc, dòng dữ liệu.
Thêm cột "Bán tiếp" mà chèn ô trống sai vị trí ở hàng lọc là mọi ô lọc lệch một
cột; trình duyệt không báo gì. Có test đếm số cột của cả ba hàng, giữ lại.

**JS trong `<script>` của file PHP không ai kiểm.** `php -l` chỉ kiểm PHP, mù
hoàn toàn với JS bên trong. Một chuỗi bị xuống dòng giữa chừng:

```js
alert(message + '

' + note);          // đáng ra là '\n\n'
```

làm chết **toàn bộ** script của trang — mở ra trắng trơn, không bảng, không dữ
liệu — mà `php -l` vẫn báo "No syntax errors detected".

Đã viết `tools/check-inline-js.js` để bịt: bóc từng khối `<script>`, thay
`<?php … ?>` bằng chỗ trống rồi parse bằng `vm.Script`.

```bash
node tools/check-inline-js.js templates/front/*.php templates/front/partials/*.php
```

**Chạy nó mỗi lần đụng file template.** Đừng tin `php -l` cho phần JS.
