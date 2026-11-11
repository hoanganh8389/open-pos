# 01. Hiện trạng

Đường dẫn trong file này:
- tính từ thư mục plugin `tgs_pos/`;
- `PL\` = `wp-content/plugins/`;
- `KT\` = `D:\tgs-ketoan-main\tgs-ketoan-main\`.

File này chỉ mô tả **hiện trạng** (khảo sát 23/10/2026). Riêng §5 có thêm cột hướng xử lý, viết theo các quyết định ở [00-README](00-README.md), nhất là D13 (nguồn nhóm A chưa chốt) và D17 (bản sao `local_ledger`).

## 1. Stack giao diện hiện tại

| Thành phần | Hiện trạng |
|---|---|
| Trang | Mỗi màn là một WordPress Page tự tạo, slug `pos-xxx`. Filter `page_template` gán file template (`include/class-tmdpos-init.php` L1312-1507, hàm `tmdpos_screen_template`). Không có rewrite rule |
| Màn bán hàng | `templates/front/pos-layout-tailwind.php`: **13.649 dòng / 726KB**, trong đó khoảng 5.700 dòng là CSS inline (113 `!important`) và khoảng 1.100 dòng JS inline |
| Framework JS | **Alpine.js 2.8.2**. Có một component gốc `initPosApp()`, ghép từ khoảng 23 mixin (`pos-tailwind.js` L395-419). Thêm Bootstrap 5.3 (toast, modal quét), jQuery (VTBPoller) và overlay dựng bằng `innerHTML` |
| JS | 78 file, `assets/js` nặng 3,1MB: `pos-promotion.js` 224KB, `pos-payment.js` 116KB, `pos-order.js` 109KB, `pos-cart.js` 102KB… |
| Trang con | Mở trong **iframe** dưới dạng tab (`?compact_embed=1`), giao tiếp với trang cha qua `postMessage` |
| Gọi server | `admin-ajax.php` + cookie WP + 2 nonce (`tmd_pos_nonce`, `tgs_pos_nonce`). Gửi bằng nhiều kiểu: FormData, `$.post`, sendBeacon, keepalive |
| Mobile | Nhánh `TGS_POS_Mobile_V2` (option `tgs_pos_mobile_v2`, mặc định bật) render bố cục cảm ứng riêng trên **cùng** state Alpine |
| PWA | 2 service worker đăng ký song song: `assets/pwa/pos-sw.js` và `pos-sw.js` ở gốc plugin. Không bán offline |

Ảnh màn chính: `anh/01-man-ban-hang.png`.

## 2. Dữ liệu: ai ghi, nằm ở đâu

### 2.1 Sổ bán hàng theo từng site (lõi cần tách)

Schema gốc nằm ở `PL\tgs_shop_management\database\class-tgs-database.php` L601-1008; `tgs_pos` chỉ vá thêm cột.

| Bảng | Vai trò |
|---|---|
| `wp_{n}_local_ledger` | Đầu phiếu. `local_ledger_type`: 1 nhập, 2 xuất, 3 trả, 4 chuyển kho, 5 kiểm kê, 6 hỏng, **7 thu**, **8 chi**, 9 mua, **10 bán**, **11 khách hoàn**, 12/13 nội bộ (cũ), 16 trả NCC, 20 sinh mã định danh, 21 điều chỉnh. Có các cột JSON `applied_policies`, `advance_meta`, `person_meta`… |
| `wp_{n}_local_ledger_item` | Dòng hàng: `quantity` tính theo đơn vị nhỏ nhất, `unit_quantity/ratio/name`, `price`, `discount_amount`, `tax_percent`, `is_kct`, `tax_amount`, lô/HSD, `item_meta` JSON |
| `wp_{n}_local_ledger_meta` | Một dòng JSON cho mỗi phiếu: `payment_method`, `payment_receipts`, `is_split_payment`, `credit_sale`, `checkout_token`… |
| `wp_{n}_local_ledger_person` | Khách theo site: code, phone, tên, MST, địa chỉ, `baby_birthdate`, `htsoft_khid` |
| `wp_{n}_local_cash_fund_entry` | Sổ quỹ két. POS tự tạo, hiện **đang tắt** |
| `wp_{n}_local_viettel_invoice` | Trạng thái hoá đơn Viettel, do plugin `tgs-viettel-invoice` ghi |

**Một đơn bán sinh nhiều dòng phiếu**, tất cả trong một transaction MySQL (`functions/class-tgs-pos-order-handler.php` L499-715):
- một phiếu bán (loại 10);
- một hoặc nhiều phiếu thu (loại 7, `parent` = phiếu bán);
- một phiếu xuất (loại 2) chứa toàn bộ dòng hàng;
- có thể thêm bill Z (một phiếu loại 10 đầy đủ, `parent_id` = phiếu cha);
- mỗi phiếu kèm một dòng meta.

**Tồn kho không có bảng riêng.** Mỗi lần cần, hệ thống cộng/trừ lại từ `local_ledger_item` (chỉ lấy phiếu đã duyệt), cộng thêm `wp_global_transfer` (`functions/class-tgs-pos-stock-report-service.php` L159-205). Lúc chốt đơn, POS lấy `GET_LOCK('tgs_pos_stock_{blog}')` rồi mới kiểm tồn.

### 2.2 Bảng global (`wp_`)

| Nhóm | Bảng | POS |
|---|---|---|
| Danh mục | `global_product_name`, `global_product_lots`, `global_product_cat`, `global_milk_under24m`, `global_sci*` | Đọc. Riêng lô thì có **ghi** trạng thái đã bán / mở lại |
| Giá | `global_htsoft_price_list(_blog)`, `global_htsoft_stock_convert`, `global_htsoft_unit_base` | Đọc. Đây là nguồn giá duy nhất (`functions/class-tgs-pos-price-list.php`) |
| Khuyến mãi | `global_selling_policy` (plugin `tgs_selling_policy`) | Đọc, engine chạy bằng PHP |
| Khách toàn hệ thống | `global_customer_directory`, `global_customer_purchase`, `wallet` | Đọc. Bên ghi là `tgs_shop_management` khi có `tgs_sale_completed` |
| Chuyển kho | `global_transfer` (+ dòng), qua `TGS_Global_Transfer` | **Ghi** (duyệt xuất / nhận) |
| Chuyển tiền | `global_cash_transfer` | **Ghi**, đã đẩy sang kế toán dạng `cash_transfer` |
| Đề nghị / xuất ĐC | `global_po_adjustment(_item)` | **Ghi** |
| Tồn max | `global_stock_max_*`, `global_sku_stock_config` | **Ghi** |
| Khác | `global_shop_qr`, `tgs_pos_recon_clearance`, `tgs_pos_site_permissions`, `global_htsoft_recon_snapshot`, `global_training_content` | Ghi / đọc |
| Danh mục HTsoft cũ | `htsoft_chinhanh`, `htsoft_nhanvien`, `htsoft_hinhthuctt`, `htsoft_nganhang` | Đọc |

### 2.3 Options, transient, file

- **Bộ đếm số phiếu** nằm trong `wp_{n}_options` (`tgs_pos_sale_seq`, `tgs_pos_return_seq`, `tgs_pos_receipt_code_seq`…). Cấp bằng compare-and-swap SQL cộng `GET_LOCK` (`includes/class-tgs-pos-sale-code.php` L496-1186).
  - Mã dạng `26001BT10000` (chế độ `bt`) hoặc `26001AA20505` (chế độ `htsoft`).
  - Bill Z = mã + `Z`. Phiếu hoàn dạng `26001.B00001`.
  - Tối đa 12 ký tự.
- Nhật ký hoạt động: file JSONL `uploads/sites/{blog}/activities_log/…`.
- Cấu hình shop: `tgs_shop_*`, `tgs_pos_*`.

## 3. Luồng chốt đơn hiện tại (`tgs_pos_save_order`)

```
Trình duyệt (pos-order.js) ── FormData ──▶ TGS_POS_Ajax_Order::save_order (ajax-order.php L165-745)
  1. nonce, đọc JSON items/products/applied_promotions/gift_products/split_payments/pending_exchange
  2. Sale_Guard (khung giờ), Material Policy, ép giá mã Z = 0, chuẩn hoá ĐVT
  3. Cổng thuế: thiếu global_product_tax → chặn
  4. SERVER TỰ TÍNH LẠI tổng tiền (không tin client), kiểm quỹ quà
  5. build_payment_plan (phiếu thu ngay / chờ QR); bán nợ → không phiếu thu
  6. Chống ghi trùng theo checkout_token
  7a. Có QR động → TTCK_API::create_payment + set_payload('pending') → trả QR cho client
      └─ commit sau, ở check_payment_status (khi đã thanh toán / bấm "Đã thanh toán")
  7b. Tiền mặt / CK tay → commit_pos_sale ngay
commit_pos_sale (L796-1076): đổi trả → tạo phiếu hoàn trước; ghép quà; Material Policy lần 2
  └─ TGS_POS_Order_Handler::create_order: GET_LOCK → kiểm tồn → START TRANSACTION
       khách → chốt mã → phiếu 10 → phiếu thu 7 → phiếu xuất 2 + dòng → tự duyệt → khoá lô
       → bill Z → COMMIT
  └─ sau COMMIT: do_action('tgs_after_order_create'), do_action('tgs_sale_completed')
       ├─ tgs-viettel-invoice  (phát hành hoá đơn điện tử)
       ├─ TGS_Global_Customer_History (lịch sử khách toàn quốc)
       ├─ tgs-pos-sync outbox, tgs_htsoft_agent (nếu bật)
       └─ tgs_accounting_bridge bắt câu INSERT local_ledger* qua filter `query` → POST /api/v1/documents/batch
```

Hoàn hàng (`functions/class-tgs-pos-return-service.php`):
- phiếu loại 11 + dòng loại 3, tính theo dòng bán gốc;
- hạn hoàn 3 ngày;
- sau đó bắn `tgs_pos_return_committed`, kéo theo phiếu chi tiền mặt và hoá đơn điều chỉnh giảm Viettel.

## 4. Hệ kế toán tgs-ketoan hiện có gì

| Mảng | Có | Chưa có |
|---|---|---|
| Stack | Fastify 5, Kysely 0.27 + pg, zod, swagger ở `/api/docs`; React 18 + Vite + TanStack Query (`apps/web`); `packages/contracts` dùng chung | Redis, hàng đợi, worker, websocket / SSE |
| Đa đơn vị | `tenants` (công ty), `branches` (code = mã shop, `external_ref` = `blog:N`), `warehouses` (theo chi nhánh) | Phân quyền theo chi nhánh |
| Người dùng | `users` (owner / chief_accountant / accountant / viewer), JWT HS256 12 giờ, `api_keys` theo scope, **WP SSO** (`POST /api/v1/auth/wp-sso`) | Vai trò thu ngân / quản lý cửa hàng, PIN, refresh token, thu hồi phiên |
| Chứng từ | `accounting_events` (payload JSON, `doc_key` + `version`, status pending/posted/error/cancelled), `POST /documents(/batch)`, ACC14 định khoản theo lô, `posting_log` | Bảng đơn POS có cấu trúc |
| Kho | `inventory_movements` (**chỉ ghi khi chứng từ đã định khoản**), giá vốn bình quân tháng | Tồn tức thời, giữ hàng, chặn bán âm, lô / HSD làm thực thể |
| Danh mục | `products` (sku, name, **một** unit, nhóm hạch toán, thuế), `partners` (code = SĐT, tra theo phone / MST), `payment_methods`, `posting_reasons` | Giá bán, barcode, đa ĐVT, ảnh, bảng giá, khuyến mãi, voucher, loyalty |
| Hoá đơn | `tax_invoices` (chỉ ghi nhận hoá đơn đã phát hành) | Phát hành hoá đơn điện tử |
| Số phiếu | `document_sequences` cho phiếu nhập tay (PT / PC…) | Số phiếu bán theo shop, dải dự phòng |
| Báo cáo | sales-detail / summary / receipts / payments, sổ cái, nhập-xuất-tồn theo kỳ | Báo cáo vận hành POS (dashboard ca, khách hôm nay…) |

Trong cột "Chưa có", phần **giá bán, bảng giá, đa ĐVT, barcode, tồn tức thời, lô / HSD, khuyến mãi** thuộc API nhóm A (D10). Bên làm là kho hoặc kế toán, chưa chốt (D13). Module `pos` chỉ phải xây phần còn lại: bảng đơn POS, ca, số phiếu bán, vai trò thu ngân, phân quyền theo chi nhánh, refresh token.

Luồng nhận chứng từ hiện tại: `KT\apps\api\src\modules\documents\document.service.ts`, hàm `postDocumentIn` L240. Mặc định mọi loại chứng từ ở chế độ `approve`, tức vào `pending` và chờ kế toán định khoản. Khớp với quyết định D6.

Mẫu payload phiếu bán: `KT\docs\api\vi-du\ban-hang.json`. Định khoản từng nghiệp vụ POS: `KT\docs\nghiep-vu\07-luong-ban-hang-sang-ke-toan.md`.

## 5. Những thứ đang dựa vào `local_ledger` và cách xử lý

Theo D17, shop đã chuyển vẫn có **bản sao** trong `local_ledger*`, trễ vài giây so với PG. Vì vậy phần lớn bên **đọc** chạy tiếp được. Chỗ cần sửa là các bên **ghi** hoặc **phản ứng theo hook**: hook không còn bắn khi ghi bản sao (D17, quy tắc 4).

| Hệ | Dựa vào gì | Hướng xử lý | Phải sửa? |
|---|---|---|---|
| Tính tồn POS cũ (`stock-report-service`, `realtime-inventory`, cổng tồn lúc chốt) | Dòng xuất / nhập | POS React lấy tồn từ API nhóm A, không dùng công thức này. Công thức cũ vẫn ra đúng nhờ bản sao: dùng để đối chiếu, và là nguồn tồn nếu D13 chọn nhánh W | Không |
| Màn POS cũ: đơn hàng, dashboard, BCTK, CSKH, thu tiền | Phiếu 7 / 8 / 10 / 11 | Màn React đọc API báo cáo của module `pos`. Màn cũ vẫn mở được trên bản sao trong giai đoạn chuyển tiếp (chỉ đọc) | Không |
| `tgs-bc-tk` (`vat_rows_for_export`) | Phiếu bán + dòng | Đọc tiếp bản sao. Số tiền chứng từ kế toán của shop đã chuyển **không** lấy từ đây nữa, mà sinh trực tiếp từ đơn PG | Không |
| `tgs-viettel-invoice` | Phiếu, dòng, cờ dưới 24 tháng; nghe `tgs_sale_completed` | Đọc dữ liệu từ bản sao được, nhưng **không còn nhận hook**. Phải nhận việc phát hành qua job `einvoice.issue` của API, và job chỉ chạy **sau khi bản sao của đơn đó đã ghi xong**. Hoặc port hẳn sang API ([10](10-cau-hoi-mo.md) Q3) | **Có** (đổi cách kích hoạt) |
| `TGS_Global_Customer_History` (`tgs_shop_management`) | Hook `tgs_sale_completed` | Tra cứu toàn quốc trên React đọc `pos_orders`. Nếu màn / plugin cũ còn đọc `global_customer_*` thì endpoint bản sao gọi thẳng hàm ghi lịch sử sau khi ghi đơn (không qua hook) | Có (nhỏ) |
| Promo-split (bill Z) | Sửa JSON id dòng trong `local_ledger` | Chuyển dòng làm ở PG. Bản sao nhận version mới của chứng từ rồi ghi đè. Thao tác promo-split cũ bị hàng rào ghi chặn | Có (chặn) |
| Khoá sổ `TGS_Book_Close` | Mỗi handler tự gọi `is_locked` / `assert_open` theo ngày | Khoá sổ cho ghi mới dùng `period_locks` của kế toán. Endpoint bản sao **không** gọi `assert_open`, vì PG đã kiểm trước khi ghi | Không |
| `tgs_accounting_bridge` (filter `query`) | Mọi INSERT vào `local_ledger*` | **Bỏ qua các dòng do bản sao ghi** (cờ theo nguồn ghi), nếu không chứng từ bị đẩy sang kế toán lần thứ hai. Vẫn chạy cho shop chưa chuyển và cho phiếu WP còn lại | **Có** |
| `tgs-pos-sync`, `tgs_htsoft_agent` | `tgs_after_order_create` | Bỏ: HTsoft đã ngừng nhận dữ liệu từ 20/10/2026; hook không bắn nữa | Không (bỏ) |
| Màn WP ghi phiếu cho shop (`tgs_shop_management`: nhập, xuất, kiểm kê, chuyển kho) | Ghi thẳng `local_ledger` | Phiếu bán / thu / hoàn: hàng rào chặn, chỉ job bản sao được ghi. Phiếu kho: theo bên giữ tồn (D13, D16) | Có (hàng rào) |

Chi tiết từng plugin ở [08](08-tich-hop-wordpress-va-cache.md) §4.

## 6. Các điểm đau phải xử lý trong bản mới

1. **Một state Alpine khổng lồ.** Các mixin ghi đè nhau ngầm, trùng key trong cùng object (`handleCompactCheckout`, `getReceiptPromotions`…), và `promotionState` vừa nằm ở gốc vừa nằm trong từng tab.
2. **Bốn kiểu modal, ba kiểu thông báo.** Enter / Esc phải chặn tay bằng `blockEnterFor`. Nhiều listener `keydown` chồng nhau, và scanner toàn cục `preventDefault` mọi phím ký tự.
3. **Code chết:** modal Đổi điểm (hai bản trùng nhau), Product detail, Theme, Category, HTSoft import (~600 dòng), Quantity; `x-init` trên phần tử con không chạy với Alpine 2; `ajax-customer.php` không được nạp.
4. **Luật viết hai lần JS / PHP và phải "giữ khớp":** tính tiền hoá đơn (`tgsCalcInvoicePreview` và `TGS_Viettel_Invoice_Flow_Service`), mẫu bill, định dạng MST, danh sách trang POS.
5. **Bug đã thấy:**
   - nhánh lỗi `htsoft_price_mismatch` không bao giờ chạy;
   - `minSaleTotal` không được truyền xuống client;
   - `isSplitPaymentValid` và `getSplitValidationError` không nhất quán;
   - chuỗi bị lỗi mã hoá ("Sáº£n pháº©m", "ĐiỒm");
   - ký hiệu hoá đơn `1C26MPT` viết cứng (T:9823).
6. **Bảo mật:**
   - mật khẩu viết cứng `***` (phiếu nội bộ), `***` (cron, xoá đề nghị, fake stock);
   - AJAX chỉ kiểm nonce + đăng nhập, không kiểm vai trò;
   - danh sách trang được kiểm phân quyền chỉ có 15 tiêu đề cũ;
   - file `network-pos-permissions.php` không tồn tại.
7. **Hiệu năng:**
   - tải toàn bộ khoảng 20k sản phẩm vào RAM mỗi lần mở trang;
   - `$watch` deep trên mọi tab rồi serialize toàn bộ vào localStorage;
   - hỏi lại số phiếu ở mỗi lần đổi tab;
   - còn `ALTER` / `SHOW COLUMNS` chạy trong request;
   - polling dày: tồn 30 giây, phiên 60 giây, VTB 3 giây, dashboard 10 giây.
