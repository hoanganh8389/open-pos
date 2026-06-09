# TGS POS - Tính năng Import Hóa đơn HTSoft

> Tài liệu checklist tổng hợp thiết kế & phát triển tính năng kết nối HTSoft → POS

---

## 📌 TỔNG QUAN

Cho phép nhân viên **chụp / paste / upload ảnh hóa đơn bán lẻ HTSoft** vào tab hóa đơn POS.
AI nhận diện tự động:
- Danh sách sản phẩm (mã, tên, SL, ĐVT, đơn giá có thuế, CK%, thành tiền)
- Thông tin khách hàng (SĐT, tên)

Sau đó map sang sản phẩm nội bộ, fill giỏ hàng, tính giá chính xác, và bắt nhân viên quét mã định danh cho sản phẩm có theo dõi trước khi thanh toán.

---

## 🗂 CHECKLIST CHI TIẾT

### A. Plugin `tgs_ai_recognition` — Cấu hình Prompt

- [x] A1. Thêm field `pos_prompt_template` vào `TGS_AI_Settings` (default, save, get)
- [x] A2. Thêm hàm `get_default_pos_prompt()` trả về prompt mẫu nhận diện hóa đơn HTSoft
- [x] A3. Admin view `ai-settings.php` thêm tab/section **"Prompt POS Bán Hàng (HTSoft)"**
- [x] A4. AJAX `tgs_ai_process_pos_file` — xử lý ảnh với prompt POS (tách biệt với prompt phiếu mua)
- [x] A5. Nonce riêng cho POS: `tgs_ai_pos_nonce` (reuse `tgs_pos_nonce` của plugin pos)

### B. Plugin `tgs_pos` — UI POS

- [x] B1. State mới trong `pos-tailwind.js`:
  - `htSoftImportMode: false` — toggle chế độ nâng cao
  - `showHtSoftImportModal: false` — hiện modal import ảnh HTSoft
  - `htSoftImportItems: []` — kết quả AI đã parse + map
  - `htSoftImportCustomer: null` — thông tin khách từ ảnh
  - `htSoftImportTotal: 0` — tổng tiền HTSoft (để so sánh)
  - `htSoftMapResult: []` — kết quả map SKU (sau khi query server)
  - `htSoftIsProcessing: false`
  - `htSoftImportError: ''`
  - `htSoftDiffWarning: ''` — cảnh báo lệch tổng tiền
  - `htSoftRawFile: null` — file đang chọn

- [x] B2. Nút toggle **"Nâng cao: Kết nối HTSoft"** ở khu vực header cart panel (tab hiện tại)
  - Khi BẬT: badge "HTSoft MODE" màu cam hiển thị ở tab
  - Khi BẬT: ẩn toàn bộ khối promotions/quà tặng
  - Khi BẬT: hiện nút "📷 Import HTSoft" màu cam trong cart header

- [x] B3. Modal `pos-htsoft-import-modal` (Bootstrap modal hoặc Tailwind overlay):
  - Drop zone / Paste (Ctrl+V) / Chọn ảnh / Camera
  - Preview ảnh trước khi gửi AI
  - Nút "Phân tích AI"
  - Bảng kết quả AI (raw) sau khi nhận diện
  - Bảng kết quả sau khi map SKU (server side)
  - Cảnh báo đỏ cho sản phẩm không tìm thấy
  - Cảnh báo sản phẩm đã được quy về mã chính (có ghi chú tự động)
  - Cột SKU hiển thị rõ
  - Nút "Fill vào hóa đơn"

- [x] B4. Trong modal, hiển thị thông tin khách hàng (tên, SĐT) từ ảnh, và nút fill

### C. Plugin `tgs_pos` — Logic JS (`pos-htsoft-import.js`)

- [x] C1. `initHtSoftPasteListener()` — lắng nghe Ctrl+V khi modal đang mở để paste ảnh clipboard
- [x] C2. `processHtSoftImage(file)` — gọi AI với prompt POS
- [x] C3. `mapHtSoftSkus(aiItems)` — gọi AJAX `tgs_pos_htsoft_map_skus` lên server:
  - Server trả về: `{ htsoft_sku, mapped_sku, product_id, product_name, is_tracking, found, note }`
- [x] C4. SKU mapping logic (server-side PHP):
  - Tìm chính xác `local_product_sku = htsoft_sku` → trả về luôn
  - Không tìm thấy: strip suffix (B, C, Z, số cuối...) → tìm SKU chứa phần cơ sở
  - Nếu is_tracking=1: dùng mã gốc (không dùng mã B/Z), giá từ ảnh HTSoft
  - Ghi chú tự động: "Từ mã [htsoft_sku] → quy về [mapped_sku]"
  - Nếu cuối SKU sau khi quy đổi vẫn có 'Z': đánh dấu `gift_type=1` (hàng khuyến mãi)
- [x] C5. `fillHtSoftItemsToCart(mapResult)`:
  - Xóa giỏ hiện tại của tab (sau confirm)
  - Với mỗi dòng: tạo cart item với price_with_tax (từ ảnh), discount_percent, note
  - Sản phẩm có tracking: thêm vào cart ở trạng thái chờ chọn mã định danh (lotBarcodes=[])
  - Sản phẩm không có tracking: điền số lượng trực tiếp
- [x] C6. `fillHtSoftCustomer(customerData)` — tìm khách hàng theo SĐT:
  - Nếu tìm thấy: fill selectedCustomer
  - Nếu chưa có: mở modal tạo khách hàng mới với data từ ảnh
- [x] C7. Tính toán giá (C7 là core):
  ```
  price_with_tax   = đơn giá từ HTSoft (đã có thuế 8%)
  price_before_tax = price_with_tax / 1.08
  discount_amount_per_unit = price_before_tax * (ck_percent / 100)
  price_after_discount_per_unit = price_before_tax - discount_amount_per_unit
  
  Lưu DB:
    price = price_before_tax (đơn giá trước thuế, trước CK)
    local_ledger_item_price_after_discount = price_after_discount_per_unit
    local_ledger_item_discount = ck_percent
    local_ledger_item_discount_type = 'percent'
    local_ledger_item_discount_amount = discount_amount_per_unit * quantity
    local_ledger_item_tax_percent = 8
    local_ledger_item_tax_amount = price_after_discount_per_unit * 0.08 * quantity
    local_ledger_item_gift_type = 1 nếu SKU cuối là 'Z', còn lại = 0
    local_ledger_item_is_under24_promo_danger = 1 nếu SKU cuối là 'Z', còn lại = 0
    is_tracking = 1 nếu sản phẩm có theo dõi
  
  Hiển thị POS:
    Đơn giá: price_with_tax (giá sau thuế)
    CK: ck_percent %
    Thành tiền: price_with_tax * quantity * (1 - ck_percent/100)  (= thành tiền HTSoft)
  ```
- [x] C8. So sánh tổng tiền: Tổng thành tiền từng dòng vs `htSoftTotal` → cảnh báo nếu lệch
- [x] C9. Điều chỉnh `canSubmit()` trong mode HTSoft:
  - Bắt buộc: tất cả sản phẩm is_tracking đủ mã định danh (lot)
  - Hiển thị cảnh báo nếu chưa đủ

### D. Plugin `tgs_pos` — AJAX PHP

- [x] D1. `tgs_pos_htsoft_map_skus` (POST):
  - Input: `skus[]` = mảng mã HTSoft
  - Logic: gọi global product API/source, map theo `global_product_sku` chính xác hoặc fuzzy
  - Output: mảng `{ htsoft_sku, mapped_sku, product_id, product_name, is_tracking, found, note }`
- [x] D2. Mở rộng `tgs_pos_save_order` để xử lý flag `is_htsoft_import`:
  - Khi flag=1: bỏ qua logic promotions
  - Đọc `items` có thêm trường: `htsoft_price_with_tax`, `discount_percent`, `is_gift_type`, `is_z_sku`
  - Lưu đúng các cột `local_ledger_item_*` theo logic C7

### E. Plugin `tgs_ai_recognition` — Prompt POS HTSoft

```
Đây là ảnh hóa đơn bán lẻ phần mềm HTSoft. Trích xuất thông tin thành JSON. KHÔNG giải thích, CHỈ trả về JSON.

Format output:
{
  "items": [
    {
      "sku": "mã hàng",
      "name": "tên hàng",
      "quantity": số lượng (số),
      "unit": "đơn vị tính",
      "unit_price": đơn giá (số, đã có thuế 8%),
      "discount_percent": chiết khấu % (số, ví dụ 10.5 nếu CK% là 10.5, mặc định 0),
      "total_amount": thành tiền cuối dòng (số)
    }
  ],
  "customer": {
    "phone": "số điện thoại khách (Mob(F7))",
    "name": "tên khách hàng"
  },
  "htsoft_total": tổng thanh toán (số, lấy từ dòng tổng hoặc cộng thành tiền)
}

QUY TẮC:
1. Đọc KỸ từng dòng trong bảng Chi tiết hóa đơn
2. Cột "Đơn giá" = đơn giá đã có thuế 8% (bán cho khách)
3. Cột "CK(%)" = chiết khấu phần trăm, nếu trống = 0
4. Cột "Thành tiền" = số tiền thực tế cuối dòng (sau CK)
5. Thông tin khách: lấy Mob(F7) làm số điện thoại, Tên KH làm tên
6. htsoft_total: lấy từ dòng tổng tiền cuối bảng (nếu có), không thì cộng tất cả thành tiền
7. CHỈ output JSON, bắt đầu { và kết thúc }
```

### F. Điều chỉnh luồng hiện tại (không phá vỡ)

- [x] F1. `getDisplayCartItems()` — sản phẩm có tracking KHÔNG được gộp cùng nhau khi:
  - Khác giá (`price` khác nhau)
  - Khác `cartKey`
  - Đây là fix bug hiện tại: cùng SKU nhưng giá khác (do date khác) KHÔNG nên gộp
- [x] F2. Khi `htSoftImportMode = true`: `canSubmit()` bổ sung check tất cả tracking items đủ lot
- [x] F3. `saveOrderToServer()` bổ sung `is_htsoft_import` + `htsoft_items_meta` khi mode đang bật

---

## 🗃 CẤU TRÚC FILE MỚI / SỬA

```
tgs_pos/
  assets/js/
    pos-htsoft-import.js          ← MỚI: module JS xử lý import HTSoft
  templates/front/
    pos-layout-tailwind.php       ← SỬA: thêm toggle + modal HTSoft
  functions/ajax/
    class-tgs-pos-ajax-htsoft.php ← MỚI: AJAX handler map SKU + save order HTSoft

tgs_ai_recognition/
  includes/
    class-tgs-ai-settings.php     ← SỬA: thêm pos_prompt_template
    class-tgs-ai-ajax-handler.php ← SỬA: thêm process_pos_file action
  admin-views/
    ai-settings.php               ← SỬA: thêm tab prompt POS
```

---

## 🧠 LOGIC SKU MAPPING CHI TIẾT

```
Input: htsoft_sku (ví dụ: "100861014B", "100861014", "211132001Z")

Step 1: Tìm chính xác local_product_sku = htsoft_sku
  → Nếu tìm thấy: trả về, is_tracking từ DB

Step 2: Nếu không tìm thấy, strip suffix
  Pattern suffix: /[A-Z]+\d*$/ (B, Z, C, 2B, ...)
  base_sku = htsoft_sku.replace(/[A-Z]+\d*$/, '') 
  → Tìm local_product_sku = base_sku
  → Nếu tìm thấy & is_tracking=1:
      mapped_sku = base_sku
      note = "Từ mã [htsoft_sku] → quy về [base_sku] (sản phẩm có theo dõi)"
  → Nếu tìm thấy & is_tracking=0:
      mapped_sku = base_sku (hoặc = htsoft_sku nếu tìm thấy chính xác)
      note = "Đã fill mã chính [base_sku]"

Step 3: Đánh dấu Z
  Nếu base hoặc htsoft_sku kết thúc bằng 'Z' → gift_type=1, is_under24_danger=1
  Nếu không → gift_type=0, is_under24_danger=0

Step 4: Không tìm thấy cả 2 bước
  found = false, cảnh báo đỏ, vẫn điền tên hàng từ ảnh để tham khảo
```

---

## 💰 CÔNG THỨC GIÁ CHI TIẾT

```
Ký hiệu:
  P  = unit_price từ HTSoft (đơn giá bán có thuế 8%)
  Q  = quantity
  CK = discount_percent (%)
  T  = total_amount từ HTSoft (thành tiền sau CK, có thuế)

Kiểm tra tính nhất quán: P * Q * (1 - CK/100) ≈ T (cho phép sai số làm tròn ±2)

Công thức ngược:
  price_before_tax = P / 1.08
  discount_per_unit_before_tax = price_before_tax * CK / 100
  price_after_discount_before_tax = price_before_tax * (1 - CK/100)
                                  = (T / Q) / 1.08

Lưu vào DB:
  price = price_before_tax (DECIMAL 15,3)
  local_ledger_item_price_after_discount = price_after_discount_before_tax
  local_ledger_item_discount = CK
  local_ledger_item_discount_type = 'percent'
  local_ledger_item_discount_amount = discount_per_unit_before_tax * Q
  local_ledger_item_tax_percent = 8
  local_ledger_item_tax_amount = price_after_discount_before_tax * 0.08 * Q
  local_ledger_total_amount = SUM(T của từng dòng)

Hiển thị ở POS cart:
  Đơn giá hiển thị: P (có thuế)
  CK: CK%
  Thành tiền: T
```

---

## ⚠️ CÁC TRƯỜNG HỢP EDGE CASE

| Tình huống | Xử lý |
|-----------|-------|
| SKU 100861014B → is_tracking=1 | Quy về 100861014, giá từ ảnh, bắt quét lot |
| SKU 100861014B → is_tracking=0 | Quy về 100861014, điền SL trực tiếp, ghi chú |
| SKU kết thúc Z | is_gift_type=1, is_under24_promo_danger=1 |
| Không tìm thấy SKU | Cảnh báo đỏ, vẫn điền để tham khảo |
| Cùng SKU giá khác (date) | KHÔNG gộp, mỗi dòng = 1 cart item riêng |
| Khách chưa có trong hệ thống | Mở modal tạo mới với data từ ảnh |
| Khách đã có | Fill selectedCustomer tự động |
| Tổng tiền lệch > 1000 VND | Cảnh báo vàng, cho phép tiếp tục |

---

## ✅ ĐIỀU KIỆN ĐỂ BẤM THANH TOÁN (HTSoft mode)

1. Tất cả sản phẩm `is_tracking=1` phải có đủ `lotBarcodes.length === qty`
2. Không có sản phẩm nào ở trạng thái lỗi (found=false vẫn cho phép nhưng cần confirm)
3. Khách hàng: không bắt buộc (giống luồng thường)

---

*Generated: 2026-05-18 | TGS POS HTSoft Import Feature*
