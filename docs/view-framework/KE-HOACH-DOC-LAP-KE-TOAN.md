# Kế hoạch: POS bán độc lập với phần mềm kế toán

Ngày lập: 23/12/2026. Gốc khảo sát: nhánh `feat/pos-tich-hop-framework-dot2` @2311b0ec. Có xem thêm nhánh `feat/pos-ban-bo-msw-sec09` @692d7e50 và các repo cùng máy: bizcity-open-ketoan, open-silk, tgs_shop_management, open-ketoan-bridge, tgs-viettel-invoice. Tất cả chỉ đọc.

Đây là **tài liệu kế hoạch**. Chưa có dòng mã nào được viết. Mỗi giai đoạn sẽ làm thành PR riêng sau khi anh Hoàng chốt các câu ở §7.

> Yêu cầu của anh Hoàng (23/12): "Mục tiêu POS là độc lập với bên kế toán. Hiện vẫn đang bị phụ thuộc ít, cần tạo plan để làm được việc độc lập này. Dữ liệu cần lưu vào local_ledger và các bảng ở multisite để đứng độc lập được. Dù kế toán bị hack, sập hay mất mạng thì vẫn bán hàng độc lập. Sau này muốn làm thành một app cài máy tính để bán thì vẫn được."

---

## 0. Kết luận nhanh

1. **POS đang phụ thuộc kế toán khá nặng.** Việc bán hiện nay ghi gốc ở kế toán. Bản build hybrid gọi module `pos` của kế toán (`…/api/v1/m/pos/*`) cho những việc sau:
   - đăng nhập
   - khởi động màn bán
   - danh mục, giá, tồn
   - khuyến mãi
   - cấp số phiếu
   - tạo đơn, hoàn, đổi
   - ca
   - khách, điểm, voucher

   WordPress chỉ giữ **bản sao một chiều** trong `local_ledger*`. Đây là quyết định D1, D2, D13, D17 chốt ngày 27–30/10 (`docs/ke-hoach-react-api/00-README.md:38-54`).
2. **Đã có một phần đường lùi.** Kế toán chết thì chế độ dự phòng (D20) vẫn bán được, nhưng hẹp:
   - chỉ thu tiền mặt hoặc nhiều hình thức
   - không đổi/hoàn, không voucher, không điểm, không ghi nợ, không ship thu hộ
   - khuyến mãi chỉ lấy kết quả cũ đã nhớ của đúng giỏ đó
   - phải mở được màn bán trong ngày khi còn mạng thì mới có bản khởi động lưu trên máy
3. **Mục tiêu của anh đảo ngược D17.** Sau khi đổi, POS (WordPress + `local_ledger` + bảng mạng) là **nơi ghi gốc của chứng từ bán**. Kế toán thành **bên nhận** qua hàng chờ gửi (outbox).
   - Điều này khớp luật P-0 ý 4 (phụ thuộc một chiều open-pos ← tsm ← bridge ← open-ketoan).
   - Vẫn giữ nguyên tắc "Accounting Kernel duy nhất ghi sổ cái" của lõi. POS ghi **chứng từ bán**; kế toán vẫn là nơi **định khoản / ghi sổ cái** từ chứng từ đó.
4. **Có một lợi thế lớn.** Kế toán đã nhận được đơn "bán lúc mất mạng" (`offlineCreatedAt`):
   - không từ chối vì giá, tồn hay khuyến mãi lệch, chỉ ghi lý do
   - đơn ra `posted` hoặc `pending_approval` chờ quản lý duyệt (bizcity-open-ketoan `modules/pos/api/order-service.ts:391-397`, `domain/offline-review.ts:23-29`)

   Vì vậy giai đoạn đầu có thể đẩy đơn POS sang kế toán bằng đúng đường `POST /m/pos/orders` hiện có, **không cần kế toán làm API mới**.
5. **Phải xử lý ranh giới tin cậy.** Hôm nay một kế toán bị chiếm quyền làm được hai việc:
   - đổi giá trên máy bán: phản hồi không được kiểm schema (`react/src/api/client.ts:203`)
   - **ghi đè `local_ledger` của shop** qua `ketoan-events` / `ledger-mirror`, vì chỉ cần khoá HMAC (`includes/class-tgs-pos-ketoan-events.php:2-4`, `includes/class-tgs-pos-ledger-mirror.php:3-8`)

   Độc lập thật thì luồng ngược này phải bị khoá lại.

---

## 1. Mục tiêu và nguyên tắc

### 1.1 Mục tiêu đo được

| # | Mục tiêu | Cách nghiệm thu |
|---|---|---|
| M1 | Tắt hẳn kế toán (không DNS, không cổng) thì quầy vẫn bán đủ nghiệp vụ hằng ngày: danh mục, giá, thuế, kiểm tồn, khuyến mãi, tra/tạo khách, tạo đơn, tiền mặt/CK/QR, in bill, số phiếu, mở/chốt ca, hoàn/đổi | Ca test "tắt kế toán vẫn bán" (§5, T1) |
| M2 | Kế toán trả dữ liệu sai hoặc bị chiếm quyền thì không làm sai đơn đang bán, không ghi đè được sổ bán của shop | T2 "kế toán trả dữ liệu sai" |
| M3 | Mất mạng hoàn toàn ở cửa hàng thì vẫn bán tiền mặt, in bill, có số thật. Có mạng lại thì tự gửi bù, không trùng, không mất | T3 "mất mạng hoàn toàn" |
| M4 | Kế toán sống lại thì mọi chứng từ POS sang đủ, đúng một lần, đối soát khớp | T4 "đối soát khi có lại" |
| M5 | Lõi bán chạy được ngoài WordPress, cùng hợp đồng API, để làm app cài máy tính | Giai đoạn G9 |

### 1.2 Nguyên tắc

1. **Nguồn sự thật của việc bán là POS.** Chứng từ bán, hoàn, đổi, thu tiền tại quầy, ca, quỹ két, số phiếu đều ghi gốc ở `local_ledger*` và bảng của tgs_pos trong CSDL WordPress. Kế toán đọc lại để định khoản.
2. **Phụ thuộc một chiều (P-0 ý 4).** POS không gọi kế toán trên đường bán. Các nguồn dữ liệu chủ đi theo chuỗi sau và POS chỉ đọc bảng của tsm:
   - danh mục, giá, thuế, ĐVT, khuyến mãi, khách: từ kế toán → bridge → bảng tsm (hoặc người nhập tay vào tsm)
   - tsm tắt thì đọc bảng mạng qua `tgs_catalog_table` dự phòng (`includes/class-tgs-pos-catalog-table.php`)
3. **Không tin mù phản hồi từ lớp trên.**
   - Mọi dữ liệu kéo từ kế toán/bridge phải qua kiểm schema và kiểm hợp lý: giá ≥ 0, thuế suất trong tập cho phép, biên độ đổi giá, số dòng.
   - Không kế toán nào được ghi thẳng vào chứng từ bán của POS.
   - Kế toán chỉ được trả **biên nhận**: đã nhận, đã ghi sổ, chờ duyệt, từ chối kèm lý do.
4. **Bất biến tài chính.**
   - Mỗi đơn có id do máy sinh (UUID v7) và `Idempotency-Key`. Gửi lại không tạo trùng.
   - Một số phiếu chỉ dùng một lần.
   - Tiền thu = tổng đơn (luật TGS "không nợ, không dư"; công tắc riêng cho Ớt Chuông giữ như cũ).
   - Không sửa chứng từ đã chốt, chỉ đảo bằng chứng từ đảo.
   - Mọi chứng từ có số phiên bản; gửi sai thứ tự không ghi đè bản mới.
5. **Đối soát là bắt buộc.** Mọi chứng từ ở POS phải tìm thấy ở kế toán, hoặc nằm trong danh sách chờ có lý do. Công cụ `tools/reconcile-pos.mjs` có sẵn được mở rộng làm việc này (`docs/view-framework/RECONCILIATION.md`).
6. **I-0 vẫn giữ.** Mọi giai đoạn đụng luồng bán, logic bán hay sổ đều là **PR riêng**, có test trước và sau, có đường quay về.

---

## 2. Hiện trạng: POS đang dựa vào kế toán ở đâu

### 2.1 Cách máy bán gọi ra ngoài hôm nay

- `.env.hybrid` có dòng `VITE_API_REAL=posModule,qrGateway,einvoice,wpCustomer,wpBackoffice,corePolicies,coreMaxRequests,coreKhoTransfer` (`react/.env.hybrid`).
- `API_BASE` = `TGS_POS_API_BASE` của wp-config, có dạng `…/api/v1/m` (`react/src/api/client.ts:10-19`; `includes/class-tgs-pos-react-shell.php:471`).
- Mọi lời gọi `/pos/*` đi sang kế toán, kèm Bearer là phiên Core. Phiên Core có được nhờ đổi vé WP ở `/api/v1/auth/wp-sso` (`react/src/api/auth.ts:15-25`).
- Đường `/tgs-pos/v1/*` đi WordPress (cookie + nonce).

### 2.2 Ma trận phụ thuộc

Ký hiệu cột "Kế toán chết": **Có** = vẫn chạy; **Hẹp** = chỉ chạy ở chế độ dự phòng, có giới hạn; **Không** = dừng.

| Năng lực | Nguồn hiện tại | Kế toán chết? | Bằng chứng | Nguồn đích |
|---|---|---|---|---|
| Đăng nhập máy bán | Vé WP → phiên Core `POST /api/v1/auth/wp-sso` | Hẹp: đăng nhập lỗi vẫn mở app với chi nhánh của vỏ WP | `react/src/main.tsx:33-38`, `api/auth.ts:25` | Phiên WP (cookie + nonce). Phiên Core chỉ dùng cho bộ gửi đi |
| Khởi động (chi nhánh, ca mở, hình thức TT, kênh bán, kho, định dạng mã) | `GET /m/pos/bootstrap` | Hẹp: dùng bản lưu **trong ngày**, không có thì lỗi | `application/useBootstrap.ts:31-41`, `infrastructure/bootSnapshot.ts:59-66` | `GET /tgs-pos/v1/bootstrap` từ bảng WP |
| Danh mục, ĐVT, giá, thuế | `GET /m/pos/catalog/snapshot` (đọc `bizcity_read.products/branch_prices/tax_codes`) | Hẹp: dùng bản lưu IndexedDB nếu đã tải | `features/catalog/useCatalog.ts:26-28`; kế toán `modules/pos/api/catalog.ts:29-44` | Bảng mạng `global_product_name`, `global_htsoft_*` qua `tgs_catalog_table()`; bridge kéo từ kế toán mỗi 5 phút (`open-ketoan-bridge/includes/class-tgs-acc-catalog-sync.php`) |
| Tồn để chặn bán quá tồn | Kế toán khoá tồn từng SKU khi nhận đơn | Hẹp: dự phòng không kiểm, đơn gửi bù được nhận kèm cờ "oversold" | kế toán `order-service.ts:308-316`; `application/fallbackStore.ts:11-14` | Tồn từ `local_ledger_item` (đã có `TGS_POS_Global_Products::get_stock_for_skus`, `functions/class-tgs-pos-global-products.php:147`) |
| Khuyến mãi | Core `POST /api/v1/policies/evaluate` (BH18 trong `policy_registry`) | Hẹp: kết quả đã nhớ của **đúng giỏ đó**, không có thì không khuyến mãi | `features/promotions/corePromotions.ts:165-176` | Định nghĩa chương trình kéo về bảng WP; engine TS `packages/pos-core/src/promo/engine.ts` (đã có, dùng ở đường cũ) tính tại máy và kiểm lại ở WP |
| Hạn mức khuyến mãi | `GET /m/pos/promo/limits` | Hẹp: bản lưu localStorage | `api/hooks/index.ts:60-75` | Bảng hạn mức ở WP, trừ khi nhận đơn |
| Tra khách | `GET /m/pos/customers`, `/lookup`, `/check` (đọc `bizcity_read.partners`) | Không | `api/hooks/backoffice.ts:84,133,146` | `local_ledger_person` + `global_customer_directory` |
| Tạo / sửa khách | WP `POST /tgs-pos/v1/customers` → bridge → `partners/upsert` của kế toán, rồi ghi bản sao | Không: phải tạo bên kế toán trước | `includes/class-tgs-pos-customer-gateway.php:4-20` | Ghi WP trước, đẩy kế toán qua outbox |
| Số phiếu | Kế toán cấp (`/sequences/reserve`, `mod_pos.code_counters`); máy giữ dải 50 số | Hẹp: dùng dải đã giữ, hết dải thì mã tạm `DP…` | `features/fallback/codePool.ts:8-11,84`; `useCheckout.ts:135,165` | Bộ đếm theo shop ở WP; cấp dải cho từng máy |
| Tạo đơn (tính lại giá/thuế/KM, kiểm quyền giảm tay, chặn quá tồn, quà, bill Z, ghi sổ) | `POST /m/pos/orders` | Hẹp: dự phòng dựng đơn tại máy (`buildLocalOrder`), ghi hàng đợi IndexedDB và `POST /tgs-pos/v1/fallback-orders` → `local_ledger` "tạm" | `features/fallback/localOrder.ts:7-15`; `includes/class-tgs-pos-fallback.php:2-14`; kế toán `order-service.ts:226-503` | `POST /tgs-pos/v1/orders` ghi `local_ledger` thật trong một giao dịch MySQL |
| Thanh toán tiền mặt / nhiều hình thức | Trong đơn | Có (dự phòng) | `useCheckout.ts:117` | Như trên |
| QR chuyển khoản | Mã QR + kiểm sao kê ở WP (`/tgs-pos/v1/qr/*`); xác nhận đơn ở kế toán `POST /orders/:id/qr/confirm` | Không: dự phòng chặn QR | `includes/class-tgs-pos-qr-gateway.php:4-15`; `useCheckout.ts:117` | WP tự đánh dấu đơn đã thu; báo kế toán qua outbox |
| Ghi nợ, ship thu hộ | Kế toán | Không (chặn ở dự phòng) | `useCheckout.ts:119,121` | WP (nợ chỉ khi công tắc cho phép) |
| Voucher, điểm | Module `voucher`, `loyalty` của kế toán | Không (chặn ở dự phòng) | `api/client.ts:164-172`; `useCheckout.ts:122-126` | Cần chốt (§7 Q6) |
| In bill | Trình duyệt, iframe 80mm | Có | `features/receipt/printReceipt.ts:3-8` | Giữ; bản máy tính in thẳng ESC/POS |
| Mở / chốt ca | `POST /m/pos/shifts/open`, `/close` (`mod_pos.shifts`) | Không: bán dự phòng cần ca đang mở trong bản lưu; chốt ca bị chặn khi còn đơn dự phòng chưa gửi (NT-BH-112) | `fallbackStore.ts:28-37`; kế toán `shift-close.ts:22` | Bảng ca ở WP |
| Hoàn / đổi | `POST /m/pos/returns`, `/exchanges`, `/return-approvals` | Không | `useCheckout.ts:116` | `local_ledger` (loại 11, 3) ở WP |
| Hoá đơn điện tử Viettel | Plugin `tgs-viettel-invoice` ở WP phát hành từ `local_ledger`; cài đặt kéo từ kế toán mỗi giờ, có bản đệm | Có, khi còn internet và đơn đã vào `local_ledger` (kể cả đơn dự phòng) | `tgs-viettel-invoice/includes/class-tgs-viettel-invoice-ketoan-settings.php:3-12`; `class-tgs-pos-fallback.php:2-5` | Giữ; mất internet thì xếp hàng (§7 Q4) |
| Báo cáo bán, tồn, sổ kho, thẻ kho, quỹ | REST WP đọc `local_ledger` (bản sao); vài báo cáo đọc kế toán (`/m/pos/reports/*`, `ketoan-orders`) | Phần đọc WP: Có | `docs/view-framework/API-CONTRACTS.md` dòng `/tgs-pos/v1/stock-*`, `/pos/reports/*` | WP. Báo cáo kế toán để ở kế toán |
| Quỹ két, chuyển tiền | Bảng WP (`class-tgs-pos-cash-fund-service.php:146`) | Có | | Giữ |
| Chuyển kho, đề nghị, xuất điều chỉnh, đăng ký max | Lẫn lộn: phiếu WP + phiếu Core (`coreKhoTransfer`, `coreMaxRequests`, `deNghiKetoan`) | Một phần | `.env.hybrid` | Không thuộc đường bán. Để giai đoạn sau |
| Vỏ `/pos/` | Không có `TGS_POS_API_BASE …/m` thì báo "Cửa hàng chưa nối phần mềm kế toán" (nhánh bỏ MSW) | Không | `includes/class-tgs-pos-react-shell.php:147-151`; nhánh `feat/pos-ban-bo-msw-sec09` commit 21afb6f0 | Chế độ "POS tự đứng": mở màn bán với API của WP |

### 2.3 Hôm nay, khi kế toán gặp sự cố

| Tình huống | Điều xảy ra | Bằng chứng |
|---|---|---|
| Kế toán chết, WP còn sống, máy đang mở | Ba lỗi liên tiếp thì máy bật dự phòng: bán hẹp như bảng trên, đơn ghi IndexedDB và `local_ledger` tạm (`fallback_order`). Kế toán sống lại thì máy phát lại đúng id/key; đơn chính thức ghi đè bản tạm, giữ `local_ledger_id` | `fallbackStore.ts:11-14,148-200`; `class-tgs-pos-ledger-mirror.php:44` |
| Kế toán chết lúc mở trang (F5, đầu ngày) | Đăng nhập Core lỗi. Còn bản khởi động **trong ngày** thì bán dự phòng, không có thì không vào được màn bán | `main.tsx:33-38`; `useBootstrap.ts:36-41` |
| Máy dự phòng tắt trình duyệt / đổi máy | Hàng đợi nằm trong IndexedDB **của máy đó**. Đã ghi WP thì còn bản `local_ledger` tạm; chưa ghi thì chỉ còn trên máy | `fallbackStore.ts:62-72,83-96` |
| Mất internet ở cửa hàng (WP cũng mất) | Như trên, nhưng không ghi được WP. Đơn chỉ nằm trong IndexedDB; hoá đơn điện tử chờ | `useCheckout.ts:171-173` |
| Kế toán trả lỗi nghiệp vụ khi gửi bù | Đơn giữ lại trên máy để xử lý tay; nếu là trùng id thì tra đơn rồi bỏ khỏi hàng | `fallbackStore.ts:170-195` |
| Kế toán trả **dữ liệu sai** (giá 0, thuế lạ, danh mục rỗng) | Không có kiểm schema hay kiểm hợp lý. Máy dùng ngay và lưu vào bản cache. `pos-core/verify.ts` chỉ đối chiếu giỏ với danh mục, mà danh mục lại lấy từ kế toán | `api/client.ts:203-210`; `features/catalog/catalogCache.ts`; `packages/pos-core/src/verify.ts:4-8` |
| Kế toán **bị chiếm quyền** | Có khoá webhook thì gửi được `pos.order.recorded` / `pos.order.cancelled` số phiên bản cao để ghi đè hoặc xoá mềm chứng từ bán trong `local_ledger` của shop. Hàng rào ghi cho qua vì đang ghi bản sao | `class-tgs-pos-ketoan-events.php:12-20`; `class-tgs-pos-write-fence.php:4-7` |

### 2.4 Những gì đã có, dùng lại được

- **Bảng sổ ở WP** (mỗi blog): `local_ledger`, `local_ledger_item`, `local_ledger_meta`, `local_ledger_person`. Bảng do tsm tạo (`tgs_shop_management/database/class-tgs-database.php:641-656`).
  - POS cũ (PHP) từng ghi thẳng các bảng này (`functions/class-tgs-pos-order-handler.php`, 2246 dòng).
  - Từ khi lên React, hàng rào ghi chặn đường đó (`includes/class-tgs-pos-write-fence.php`).
- **Bảng mạng** (tsm): `global_product_name`, `global_product_cat`, `global_htsoft_unit_base`, `global_htsoft_price_list(_blog)`, `global_htsoft_stock_convert` (giá), `global_product_lots`, `global_selling_policy*`, `global_loyalty_policy`, `global_payment_method`, `global_customer_directory`, `global_vat_shops` (`class-tgs-database.php`, dòng 705–3105). tgs_pos đã có bản dự phòng khi tsm tắt.
- **Bridge kéo từ kế toán:** sản phẩm, ĐVT, bảng giá, giá theo chi nhánh, nhóm hàng, kho.
  - **Thuế đang tắt** (`SYNC_TAX = false`, lệch 449 mã; `class-tgs-acc-catalog-sync.php:70`).
  - **Chưa kéo khuyến mãi và khách.**
- **Bản sao và khoá ghi đè:** bảng `{prefix}tgs_pos_mirror` (pg_id, role → ledger_id, version) (`class-tgs-pos-ledger-mirror.php:490-499`) và bộ ánh xạ đơn React → các phiếu `local_ledger` (`includes/class-tgs-pos-order-mapper.php`). **Đây chính là bộ ghi chứng từ bán định dạng mới.** Đường ghi gốc ở WP dùng lại được.
- **Máy bán:**
  - IndexedDB `tgs-pos` (bảng `kv`, `cartTabs`) (`infrastructure/posDb.ts`)
  - bản khởi động theo ngày, cache danh mục theo phiên bản
  - dải số giữ sẵn trên máy
  - hàng đợi dự phòng theo chi nhánh
  - khoá chống bấm hai lần
  - id UUID v7 và `Idempotency-Key`
  - tính tiền/thuế bằng `pos-core` (`lineAmounts`), engine khuyến mãi TS trong `pos-core/src/promo`
- **Kế toán:**
  - nhận đơn offline và phiếu duyệt lệch (`mod_pos.offline_reviews`)
  - idempotency lưu ở `public.action_requests`
  - outbox `event_outbox` / `event_deliveries`: thử 10 lần rồi chuyển "dead"
  - lõi open-silk đã có hộp nhận `POST /api/v1/sync/inbound` + `sync_inbox`, **chưa bật** ở kế toán (đề nghị mở: `docs123/docs/module-pos/115-DE-NGHI-CHU-REPO.md:112-120`)
- **Đối soát:** `tools/reconcile-pos.mjs`, `tools/reconcile-fallback.mjs` và diễn tập Playwright (`docs/view-framework/RECONCILIATION.md`).

### 2.5 Những gì gắn POS với WordPress / trình duyệt (cho app máy tính)

| Gắn với | Chỗ | Ghi chú |
|---|---|---|
| Vỏ PHP `/pos/` + vé SSO + nonce | `class-tgs-pos-react-shell.php` (BOOT: `apiBase`, `ticket`, `wpNonce`, `branchCode`, `codeSeq`) | App máy tính cần cách đăng nhập khác (§4.5) |
| Cookie + `X-WP-Nonce` cho mọi `/tgs-pos/v1/*` | `api/wpRest.ts`, `fallbackStore.ts:77-90` | Bản local server phải phục vụ **cùng đường dẫn**, xác thực bằng token |
| IndexedDB (Dexie), localStorage | `posDb.ts`, `codePool.ts`, hạn mức KM | Trên Electron/Tauri vẫn chạy được, nhưng sổ thật nên ở SQLite của app |
| In qua `window.print` iframe | `printReceipt.ts` | Có sẵn chỗ để thay bằng `platform/Printer` ESC/POS |
| Logic ghi sổ viết bằng PHP | `order-mapper`, `ledger-mirror`, `fallback` | Muốn chạy ngoài WP phải viết lại bằng TS hoặc chạy PHP nhúng. Đây là lý do nên đưa **luật ghi chứng từ** về `pos-core` (TS) (§4.4) |
| `pos-sw.js` chỉ cache tài nguyên tĩnh | `pos-sw.js` | Chưa phải PWA offline đầy đủ |

---

## 3. Khoảng trống theo từng năng lực

| Năng lực | Thiếu gì để đứng độc lập |
|---|---|
| Đăng nhập | Phiên bán không được cần Core. Cần quyền bán theo WP (đã có `TGS_POS_Permission`, SEC-01/07) và phiên riêng cho bộ gửi đi |
| Khởi động | API khởi động ở WP: chi nhánh (mã shop), ca mở, hình thức TT (`global_payment_method`), kênh bán, kho, định dạng mã, phiên bản danh mục/KM |
| Danh mục, giá | API snapshot ở WP từ bảng mạng, cùng hợp đồng `CatalogSnapshot`. Cần quy tắc chọn giá giống kế toán (chi nhánh → tự động → công ty) |
| Thuế | Thuế ở bảng mạng đang lệch với kế toán và bridge đang tắt đồng bộ thuế (§7 Q5) |
| Tồn | Đọc từ `local_ledger_item` đã có. Cần **khoá theo SKU** khi nhận đơn để chặn quá tồn (kế toán đang làm bằng advisory lock) |
| Khuyến mãi | Bridge chưa kéo chương trình BH18 từ `policy_registry` về WP. Cần bảng định nghĩa ở WP, engine chạy tại máy, kiểm lại tại WP. Engine TS có sẵn nhưng cần đối chiếu với Core (§7 Q3) |
| Khách | Ghi khách ở WP trước; đẩy `partners/upsert` qua outbox; khoá trùng SĐT ở WP |
| Đơn | Endpoint ghi gốc ở WP. Trong một giao dịch MySQL: idempotency, số phiếu, kiểm giá/thuế/tổng bằng luật đã chép, trừ tồn, ghi phiếu bán + xuất + thu, ghi outbox |
| Số phiếu | Bộ đếm theo shop ở WP, cấp dải cho từng máy (giống `code_reservations`). Ai là nơi cấp số: §7 Q2 |
| Ca, quỹ | Bảng ca ở WP; chốt ca tính từ `local_ledger` của ca |
| Hoàn / đổi | Ghi `local_ledger` loại hoàn/nhập lại ở WP; duyệt hoàn ở WP |
| QR | WP tự xác nhận đơn đã thu (dữ liệu ngân hàng đã có ở WP); báo kế toán qua outbox |
| Voucher / điểm | Đang hoàn toàn ở kế toán. Phải chọn: chỉ dùng khi có kế toán, hay chép sổ điểm về WP (§7 Q6) |
| Hoá đơn điện tử | Đã gần độc lập. Còn thiếu: chính sách khi mất internet và bí mật Viettel (đã ở WP) |
| Gửi kế toán | Outbox ở WP, bộ gửi chạy nền (cron / Action Scheduler), biên nhận, hàng "chết", màn xem |
| Ranh giới tin cậy | Kiểm schema/hợp lý cho dữ liệu kéo về; khoá đường kế toán ghi vào chứng từ bán |
| Vỏ | Chế độ "tự đứng": shop chưa nối kế toán vẫn mở màn bán bằng API của WP (thay màn "chưa nối kế toán" của nhánh bỏ MSW) |

---

## 4. Kiến trúc đích

### 4.1 Sơ đồ

```
                ┌───────────────────────── Máy bán (trình duyệt hôm nay / app máy tính sau) ─────────────────────────┐
                │  React POS (cùng mã)                                                                               │
                │    ├─ pos-core (TS): tiền, thuế, ĐVT, khuyến mãi, kiểm giỏ, LUẬT GHI CHỨNG TỪ (mới)               │
                │    ├─ Cache: danh mục, KM, khách hay dùng, dải số máy, bản khởi động                               │
                │    └─ Hàng đợi mất mạng (IndexedDB → SQLite ở app máy tính) ── gửi bù ──┐                          │
                └─────────────────────────────┬──────────────────────────────────────────┼──────────────────────────┘
                                              │ HỢP ĐỒNG "POS LOCAL API" (/tgs-pos/v1/…)  │
                                              ▼                                          ▼
                ┌──────────────────────── POS Local API ────────────────────────────────────────────────────────────┐
                │ Hôm nay: REST của WordPress (tgs_pos).   Sau: server nhỏ trong app máy tính, cùng đường dẫn, cùng JSON  │
                │   bootstrap · catalog · stock · promotions · customers · sequences · orders · returns · shifts · qr     │
                │   Idempotency (bảng request) · khoá tồn · cấp số · kiểm lại tiền/thuế/KM                               │
                └──────────────┬──────────────────────────────────────────────┬─────────────────────────────────────────┘
                               │ ghi gốc (một giao dịch)                      │ đọc
                               ▼                                              ▼
                ┌─────────── Sổ bán của shop ───────────┐      ┌──────── Dữ liệu chủ (bảng mạng, tsm) ────────┐
                │ local_ledger / _item / _meta / _person │      │ global_product_name, global_htsoft_*,          │
                │ tgs_pos_shifts, tgs_pos_counters,      │      │ global_payment_method, bảng KM, khách mạng     │
                │ tgs_pos_requests (idempotency),        │      │ ← người nhập tay ở tsm, hoặc                   │
                │ tgs_pos_outbox                         │      │ ← bridge kéo từ kế toán (có kiểm, có phiên bản)│
                └──────────────┬─────────────────────────┘      └───────────────────────▲─────────────────────────┘
                               │ outbox: gửi đi, idempotent, có phiên bản                │ kéo (pull)
                               ▼                                                        │
                ┌────────────── open-ketoan-bridge (kênh) ───────────────┐              │
                │ gửi chứng từ POS → kế toán; kéo dữ liệu chủ → tsm      │──────────────┘
                └──────────────┬─────────────────────────────────────────┘
                               ▼
                ┌────────────── open-ketoan (bên nhận) ──────────────────┐
                │ Bước 1: POST /m/pos/orders (offlineCreatedAt) — đã có   │
                │ Bước 2: POST /api/v1/sync/inbound (lõi open-silk)       │
                │ → định khoản, sổ cái (Accounting Kernel), biên nhận     │
                └─────────────────────────────────────────────────────────┘
```

### 4.2 Hợp đồng POS Local API

- Giữ **hình dạng JSON** của module `pos` hiện có (`react/openapi/pos.yaml`: `Bootstrap`, `CatalogSnapshot`, `OrderDraft`, `CreateOrderEnvelope`…). Màn bán gần như không phải sửa, chỉ đổi gốc API.
- Đường dẫn mới dưới `/wp-json/tgs-pos/v1/` (ví dụ `/tgs-pos/v1/pos/orders`), phong bì `{ ok, data }` như module `pos`. `api/client.ts` dùng chung được `parse()`.
- Xác thực: cookie + nonce trong WP; Bearer token máy (thiết bị đã ghép) trong app máy tính.
- Cùng bộ test hợp đồng (`npm run check` fingerprint OpenAPI) chạy cho cả hai nơi phục vụ.

### 4.3 Đồng bộ

**Đẩy chứng từ POS → kế toán (outbox).**

- Bảng `{prefix}tgs_pos_outbox`, mỗi dòng có: `event_id` (UUID v7), `doc_type` (order/return/exchange/shift/cash/customer), `doc_id`, `version`, `payload` JSON, `payload_hash`, `status` (pending/sent/acked/pending_approval/rejected/dead), `attempts`, `next_at`, `last_error`, `receipt`.
- Dòng outbox được ghi **cùng giao dịch MySQL** với chứng từ.
- Bộ gửi chạy nền (WP-Cron mỗi phút + Action Scheduler nếu có; app máy tính dùng worker riêng). Thử lại lùi dần 10 s → 1 h, giới hạn N lần rồi chuyển `dead`. Có màn "Hàng chờ gửi kế toán" để xem và phát lại.
- Bước 1: gửi đơn qua `POST /m/pos/orders` với `offlineCreatedAt`, cùng `id` và `Idempotency-Key` như lúc bán.
  - Kế toán đã nhận đơn lệch và trả `posted` / `pending_approval` (`order-service.ts:391-397`).
  - Trả lỗi trùng id (`ORDER_ID_REUSED`) thì tra `GET /orders/{id}` như `fallbackStore.ts:181-188`.
  - Bước 1 cũng phải gửi kèm đủ ngữ cảnh lúc bán (giá đã dùng, phiên bản KM, số phiếu đã cấp) để kế toán không "tính lại khác".
- Bước 2: khi lõi bật `sync/inbound` cho kế toán, đổi sang gửi phong bì chứng từ chuẩn (ADR-0003 open-silk), nhận biên nhận nghiệp vụ.
- Biên nhận ghi vào chứng từ ở WP (meta: `ketoan_status`, `ketoan_receipt`). Kế toán **không** được sửa chứng từ bán của WP.

**Kéo dữ liệu chủ kế toán → tsm (pull).**

- Giữ bridge làm kênh: sản phẩm, ĐVT, giá, kho đã có; thêm chương trình khuyến mãi, hạn mức, kênh bán, hình thức TT, (tuỳ Q5) thuế.
- Mỗi lần kéo có **phiên bản** và qua cổng kiểm:
  - đúng schema
  - giá ≥ 0
  - thuế ∈ {0, 5, 8, 10, KCT…}
  - số mã đổi trong một lần không quá ngưỡng (ví dụ 20 % hoặc theo cấu hình)
  - giá đổi quá biên độ thì đưa vào hàng "chờ duyệt"

  Không đạt thì **giữ bản cũ** và báo quản trị.
- POS đọc phiên bản đã duyệt. Máy bán thấy `catalogVersion` đổi thì tải lại, như đang làm.

**Luật xung đột.**

| Dữ liệu | Ai thắng |
|---|---|
| Chứng từ bán, hoàn, ca, quỹ | POS luôn thắng; kế toán chỉ trả biên nhận |
| Danh mục, giá, thuế, khuyến mãi | Nguồn dữ liệu chủ thắng (kế toán qua bridge, hoặc tsm nhập tay khi không có kế toán), nhưng chỉ khi qua cổng kiểm. Đơn đã bán giữ giá lúc bán |
| Khách | Tạo ở POS mang mã = SĐT (như hiện nay). Trùng SĐT thì gộp theo SĐT; thông tin đổi từ hai phía thì bản sửa sau thắng theo từng trường, có nhật ký (§7 Q7) |

**Số phiếu.**

- Bộ đếm theo shop ở WP (`{prefix}tgs_pos_counters`, khoá `kind + business_date/năm`).
- WP cấp **dải cho từng máy** (giống `code_reservations`: máy, hết hạn, đã dùng). Máy mất mạng dùng dải đã giữ; hết dải mới dùng mã tạm `DP…` (giữ cơ chế NT-BH-077).
- Số WP cấp là số chính thức. Kế toán **nhận số của POS**, không cấp lại (§7 Q2).

**Hoá đơn điện tử khi mất kết nối.**

- Kế toán chết nhưng còn internet: WP phát hành Viettel như hiện nay (đã chạy từ `local_ledger`, cài đặt dùng bản đệm).
- Mất internet hoàn toàn: không phát hành được. Luật "phát hành ngay tại quầy, không điền sau / không hoãn" (chốt 01/12) cần một **ngoại lệ có ghi lại**: bill in ghi "hoá đơn sẽ gửi sau", đơn xếp hàng phát hành ngay khi có mạng, theo đúng ngày bán (§7 Q4).

### 4.4 Luật ghi chứng từ nằm ở đâu

- Hôm nay luật tính tiền ở TS (`pos-core`) nhưng luật **ghi sổ** (đơn → phiếu bán/xuất/thu/bill Z) ở PHP (`order-mapper`). Luật kiểm lại khi nhận đơn thì nằm ở kế toán (TS).
- Đề xuất:
  - Dần đưa **luật kiểm đơn** (giá theo bảng giá, thuế, tổng, quyền giảm tay, quà phải có chương trình) vào `pos-core` dưới dạng hàm thuần, có bộ ca kiểm dùng chung.
  - Bản WP chép đúng các luật đó sang PHP, kiểm bằng **cùng bộ ca JSON** (golden fixtures) để chứng minh khớp.
  - App máy tính sau này chạy thẳng bản TS.
- Lựa chọn khác (chạy Node cạnh WP) ở §7 Q8.

### 4.5 App cài máy tính (sau, giai đoạn G9)

| Hạng mục | Đề xuất |
|---|---|
| Vỏ | Tauri (nhẹ, Rust) hoặc Electron (Node sẵn, chạy được `pos-core` ở tiến trình chính). Chọn ở §7 Q9 |
| CSDL tại máy | SQLite với cùng hình dạng bảng sổ (`local_ledger*`, ca, bộ đếm, outbox, idempotency) |
| Server tại máy | Phục vụ đúng hợp đồng POS Local API trên `127.0.0.1`; React dùng lại nguyên |
| Đồng bộ | Máy → WP (hoặc thẳng kế toán) bằng outbox như §4.3. Dữ liệu chủ kéo từ WP/tsm. Số phiếu: máy nhận dải từ WP |
| Đăng nhập | Ghép máy một lần bằng mã do quản trị shop cấp (token thiết bị, thu hồi được). Thu ngân đăng nhập bằng mã PIN tại máy; quyền kéo từ WP khi online |
| In | ESC/POS qua USB/LAN (`platform/Printer` đã dự kiến trong `printReceipt.ts:3-4`) |
| Cập nhật | Bộ tự cập nhật có ký số (Tauri updater / electron-updater); kênh phát hành theo bản đã qua cổng `Invoke-PosLocalChecks.ps1` |
| Hoá đơn điện tử | Gọi Viettel từ WP (giữ bí mật ở server), máy không giữ mật khẩu Viettel |

---

## 5. Lộ trình

Quy ước:
- **ĐB** = đụng luồng bán, logic bán hay sổ: PR riêng theo I-0, test trước/sau, có công tắc để quay về.
- Cỡ: S ≈ 1–3 ngày, M ≈ 1–2 tuần, L ≈ 3–6 tuần.
- Mọi công tắc mới mặc định **tắt**, bật theo shop (`tgs_pos_source_mode`: `ketoan` | `local`).

Bộ ca nghiệm thu dùng chung (chạy ở mọi giai đoạn ĐB):

- **T1 Tắt kế toán vẫn bán:** chặn mạng tới kế toán (firewall/hosts) và F5 đầu ngày. Phải mở được màn bán, bán đủ các loại thanh toán đã bật, in bill, số đúng dải, chốt ca được.
- **T2 Kế toán trả dữ liệu sai:** giả lập bridge/kế toán trả giá 0, giá ×100, thuế 37 %, danh mục rỗng, JSON hỏng, và sự kiện `pos.order.cancelled` giả. Kết quả phải là: bản cũ giữ nguyên, có cảnh báo, chứng từ bán không đổi.
- **T3 Mất mạng hoàn toàn:** ngắt mạng máy bán. Bán tiền mặt, in bill số thật, đóng/mở trình duyệt, có mạng lại thì tự gửi bù. Không trùng, không mất (đếm theo id).
- **T4 Đối soát khi có lại:** sau T1/T3, bật kế toán. Outbox về 0 dòng `pending`, `reconcile-pos.mjs` mã thoát 0, các dòng `pending_approval` có lý do.
- **T5 Trùng / gửi lại:** bấm hai lần, mất phản hồi giữa chừng, gửi lại cùng key, gửi sai thứ tự phiên bản. Kết quả: không trùng chứng từ, không trùng số.

| GĐ | Nội dung | ĐB? | Cỡ | Nghiệm thu | Quay về |
|---|---|---|---|---|---|
| **G0** | ADR "POS là nơi ghi gốc chứng từ bán" thay D1/D2/D17 (giữ "kernel kế toán duy nhất ghi sổ cái"); chốt các câu §7; thêm câu hỏi review "tắt kế toán thì POS còn bán không?" vào LUAT-TOI-THUONG | Không (tài liệu) | S | Anh Hoàng duyệt | – |
| **G1** | **Ranh giới tin cậy, phần đọc:** kiểm schema (zod, đã có trong React) cho `bootstrap`, `catalog/snapshot`, `policies/evaluate` + kiểm hợp lý giá/thuế trước khi lưu cache; bản cũ giữ nếu bản mới không đạt | Có (dữ liệu vào màn bán) | M | T2 phần máy bán; test đơn vị cho từng ca dữ liệu sai | Công tắc `strictInbound` |
| **G2** | **Khoá đường ghi ngược:** `ketoan-events` chỉ ghi được chứng từ có nguồn kế toán; với shop `local`, sự kiện đơn POS chỉ cập nhật meta biên nhận, không ghi đè / xoá mềm phiếu; ghi nhật ký, cảnh báo khi kế toán gửi khác nội dung POS đã ghi | Có (sổ) | S–M | T2 phần sự kiện giả; test PHP | Công tắc theo shop |
| **G3** | **API đọc ở WP** (cùng hợp đồng): `bootstrap`, `catalog/snapshot`, `catalog/search`, `stock`, `customers` (tra) từ bảng mạng + `local_ledger`. Chưa nối màn bán; chạy song song để so | Không (API mới, chỉ đọc) | M | So snapshot WP vs kế toán trên shop thử: lệch giá/thuế/ĐVT = 0 hoặc có danh sách giải thích | Xoá route |
| **G4** | **Bridge kéo đủ dữ liệu chủ có phiên bản + cổng kiểm:** thêm chương trình KM BH18, hạn mức, kênh bán, hình thức TT; (Q5) thuế; hàng "chờ duyệt" khi đổi bất thường. Làm ở open-ketoan-bridge + tsm, POS chỉ đọc | Không (ở bridge) | M–L | Tắt bridge thì tsm vẫn nhập tay; T2 phần kéo | Tắt lịch kéo |
| **G5** | **Ghi gốc đơn ở WP:** `POST /tgs-pos/v1/pos/orders` dùng `order-mapper` hiện có. Trong một giao dịch MySQL: bảng idempotency, cấp số theo shop, khoá tồn theo SKU, kiểm giá/thuế/tổng/quyền giảm tay (chép luật, golden fixtures chung với kế toán), ghi phiếu bán/xuất/thu + outbox. Bảng ca ở WP; mở/chốt ca ở WP. Hàng rào ghi cho phép bộ ghi này. Màn bán chọn gốc API theo `tgs_pos_source_mode` | **Có** | L | T1, T5; so 100 đơn mẫu với kết quả của kế toán cho cùng giỏ (tiền, thuế, bill Z) | Công tắc về `ketoan`; chứng từ đã ghi vẫn đi outbox |
| **G6** | **Outbox → kế toán (bước 1):** bộ gửi nền, gửi `POST /m/pos/orders` kèm `offlineCreatedAt`, biên nhận, hàng chết, màn xem/phát lại; mở rộng `reconcile-pos.mjs` cho cặp WP ↔ kế toán; đối soát hằng đêm | **Có** (sổ) | M–L | T4, T5; báo cáo đối soát hằng đêm | Dừng bộ gửi (dữ liệu nằm chờ, không mất) |
| **G7** | **Khuyến mãi tại chỗ:** đọc định nghĩa từ bảng WP (G4), engine `pos-core/promo` tính ở máy, WP kiểm lại khi nhận đơn, hạn mức trừ ở WP; đối chiếu với Core `policies/evaluate` bằng bộ ca | **Có** | L | Bộ ca BH18 cho kết quả giống Core; T1 có khuyến mãi | Công tắc quay về Core evaluate |
| **G8** | **Hoàn / đổi, khách, QR, ghi nợ ở WP:** hoàn/đổi ghi `local_ledger` loại 11/3 + duyệt hoàn; tạo/sửa khách ghi WP rồi outbox; QR xác nhận ở WP; ghi nợ theo công tắc | **Có** | L | T1 cho từng nghiệp vụ; T4 | Công tắc từng nghiệp vụ |
| **G9a** | **Mất mạng ở máy:** hàng đợi trên máy gửi bù về **WP** (không về kế toán); dải số do WP cấp; bản khởi động/danh mục/KM lưu nhiều ngày có hạn; khách hay dùng lưu máy | **Có** | M | T3 | Công tắc |
| **G9b** | **Vỏ tự đứng:** shop không có `TGS_POS_API_BASE` mở màn bán ở chế độ `local` thay cho "chưa nối kế toán" | Có (vỏ) | S | Shop không nối kế toán bán được; T1 | Về màn báo |
| **G10** | **Voucher / điểm** theo kết quả Q6 | Có | M–L | Tuỳ Q6 | Công tắc |
| **G11** | **App máy tính** (thử nghiệm): vỏ Tauri/Electron, SQLite, server tại máy cùng hợp đồng, ghép máy, in ESC/POS, tự cập nhật | Có | L+ | T1–T5 chạy trên app; chạy song song 1 shop | Dùng lại trình duyệt |

Thứ tự đề xuất: G0 → G1 + G2 (an toàn trước, nhỏ) → G3 → G4 → G5 → G6 → G9b → G7 → G8 → G9a → G10 → G11.

- G5 và G6 phải lên cùng một đợt cho shop thử. Có G5 mà không có G6 thì kế toán thiếu số liệu.
- Mỗi giai đoạn ĐB làm PR riêng cho main và (mặc định) ot-chuong như quy ước hiện có.
- Không giai đoạn nào xoá đường cũ trước khi shop thử chạy ổn ≥ 2 tuần và đối soát khớp.

---

## 6. Rủi ro

| Rủi ro | Mức | Giảm thiểu |
|---|---|---|
| Hai engine tính tiền/KM (PHP ở WP, TS ở kế toán/máy) lệch nhau | Cao | Golden fixtures dùng chung; kế toán vẫn nhận đơn lệch và ghi `pending_approval` thay vì từ chối; đối soát hằng đêm |
| Đổi nguồn sự thật giữa chừng làm trùng hoặc mất chứng từ | Cao | Công tắc theo shop; chuyển vào đầu ngày sau chốt ca; id đơn và key giữ nguyên ở mọi đường; `tgs_pos_mirror` biết phiếu nào đã có |
| Số phiếu trùng giữa WP và kế toán trong giai đoạn chuyển | Cao | Một nơi cấp số cho mỗi shop tại mỗi thời điểm (Q2); kế toán nhận số POS; báo cáo "số bỏ trống" tiếp tục |
| Bán quá tồn vì tồn WP là bản sao chậm hoặc nhiều máy cùng bán | Trung bình | Khoá SKU ở WP; tồn trừ trong cùng giao dịch ghi đơn; mất mạng thì cho bán và gắn cờ như hiện nay |
| Thuế ở bảng mạng lệch kế toán (449–1.021 mã) | Cao | Chốt Q5 trước G5; chạy báo cáo lệch thuế trước khi bật shop |
| Kế toán bị chiếm quyền đẩy dữ liệu chủ độc (giá 0) qua bridge | Trung bình | Cổng kiểm + hàng chờ duyệt (G4); máy bán kiểm lần nữa (G1) |
| WP (MySQL dùng chung multisite) chịu tải ghi đơn của mọi shop | Trung bình | Giao dịch ngắn, khoá theo SKU, không khoá bảng; đo tải trên bản sao dữ liệu thật trước khi bật nhiều shop |
| Outbox chết lâu, kế toán thiếu số liệu để khai thuế | Trung bình | Màn hàng chờ, cảnh báo khi quá X giờ, chốt ca/chốt ngày nhắc |
| Hoá đơn điện tử phát hành muộn khi mất internet trái luật "phát hành ngay" | Trung bình | Q4: ngoại lệ có ghi lại, phát hành đúng ngày bán khi có mạng |
| Khối lượng lớn, đụng I-0 nhiều lần | Cao | Chia PR nhỏ như bảng §5; mỗi PR có T1–T5 liên quan |
| Kế toán (repo khác) chưa bật `sync/inbound` | Thấp | Bước 1 dùng `POST /m/pos/orders` đã có |

---

## 7. Câu hỏi cần anh Hoàng chốt

**Q1. Shop chưa nối kế toán mở `/pos/` thì thấy gì?** (thay cho màn "Cửa hàng chưa nối phần mềm kế toán" của nhánh bỏ MSW)
- A. Mở màn bán chế độ `local`: bán bằng dữ liệu tsm (nhập tay) và ghi `local_ledger`. Cần xong G3 + G5. Từ giờ tới lúc đó vẫn hiện màn báo.
- B. Giữ màn báo vĩnh viễn; chỉ shop có kế toán mới bán.
- **Đề xuất A** (đúng P-0 ý 4 và mục tiêu độc lập). Bản bỏ MSW giữ màn báo tạm thời, vì bán trên dữ liệu giả còn tệ hơn.

**Q2. Ai cấp số phiếu bán / hoàn?**
- A. WP cấp (bộ đếm theo shop, dải theo máy); kế toán nhận số POS.
- B. Kế toán cấp như hiện nay; WP chỉ dùng dải đã xin trước.
- C. Mỗi máy tự sinh số có tiền tố máy.
- **Đề xuất A.** B vẫn phụ thuộc kế toán; C làm số khó đọc và lệch quy ước hiện có.

**Q3. Khuyến mãi tính ở đâu khi bán?**
- A. Định nghĩa chương trình kéo về WP, engine TS tính tại máy, WP kiểm lại; Core vẫn là nơi khai báo (BH18).
- B. Vẫn gọi Core `policies/evaluate`; mất kết nối thì dùng kết quả đã nhớ (như hiện nay).
- **Đề xuất A** (đúng D14 đã chốt 30/10: "phải đủ khuyến mãi khi offline"). Cần đối chiếu engine bằng bộ ca.

**Q4. Hoá đơn điện tử khi mất internet hoàn toàn?**
- A. Bill in ghi "hoá đơn gửi sau"; phát hành tự động ngay khi có mạng, đúng ngày bán; ghi nhật ký ngoại lệ.
- B. Không cho bán đơn cần xuất hoá đơn có thông tin người mua khi mất mạng; khách lẻ vẫn bán.
- **Đề xuất A + phần "người mua có MST" của B** (khách lẻ phát hành sau, khách có MST đề nghị chờ mạng).

**Q5. Thuế suất lấy từ đâu?**
- A. Kế toán là nguồn, bật lại đồng bộ thuế qua bridge sau khi xử lý xong danh sách lệch.
- B. tsm là nguồn, kế toán theo.
- **Đề xuất A**, kèm cổng kiểm: thuế ngoài tập cho phép thì không nhận.

**Q6. Voucher và điểm thành viên?**
- A. Chỉ dùng khi có kế toán (giữ nguyên chặn ở chế độ mất kết nối).
- B. Chép sổ điểm và voucher về WP, POS trừ tại chỗ, đẩy kế toán sau (rủi ro tiêu trùng trên nhiều máy khi mất mạng).
- **Đề xuất A** cho giai đoạn này. B làm sau khi G5–G8 ổn. Lưu ý: Khánh phụ trách voucher/điểm, cần báo Khánh.

**Q7. Khách hàng gốc ở đâu?**
- A. POS tạo ở WP (mã = SĐT), đẩy kế toán qua outbox; kế toán sửa thì kéo về.
- B. Kế toán là gốc, POS chỉ tạo được khi có kế toán.
- **Đề xuất A.**

**Q8. Luật kiểm đơn ở server WP viết bằng gì?**
- A. PHP, chép từ TS, có golden fixtures chung.
- B. Chạy Node cạnh WP (dùng thẳng `pos-core`).
- C. Không kiểm lại ở WP, tin máy bán; kế toán kiểm sau.
- **Đề xuất A** (hosting WP hiện có, không thêm tiến trình). C không chấp nhận được về tài chính.

**Q9. Công nghệ app máy tính?**
- A. Tauri + SQLite.
- B. Electron + SQLite (chạy được `pos-core` ở server tại máy dễ hơn).
- C. Chưa chốt, làm G0–G9 trước.
- **Đề xuất C, nghiêng về B** khi tới G11.

**Q10. Thay đổi D1/D2/D17 (27–30/10) có cần anh Hoàng Anh (chủ lõi) duyệt không?**
- Quyết định đó gắn với kế toán và tài liệu chung. Đề xuất: G0 viết ADR, anh Hoàng ký, báo anh Hoàng Anh trước khi làm G5.

**Q11. Shop thử đầu tiên và thời điểm?**
- Đề xuất: một shop TGS ít đơn, bật `local` đầu ngày sau chốt ca, chạy song song đối soát 2 tuần.

---

## 8. Không làm trong kế hoạch này

- Không bỏ kế toán, không chuyển việc định khoản/sổ cái sang POS.
- Không đổi màn bán, nút hay luồng thao tác của thu ngân, ngoài câu báo trạng thái.
- Không làm lại phiếu kho, chuyển kho, đăng ký max (để sau khi đường bán độc lập xong).
- Không thêm phụ thuộc cứng mới vào tsm hay bridge (mọi lời gọi có đường lùi `class_exists` / bảng mạng).
