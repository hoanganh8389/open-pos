# Kế hoạch: POS bán độc lập với phần mềm kế toán

Ngày lập: 23/12/2026. Gốc khảo sát: nhánh `feat/pos-tich-hop-framework-dot2` @2311b0ec. Có xem thêm nhánh `feat/pos-ban-bo-msw-sec09` @692d7e50 và các repo cùng máy: bizcity-open-ketoan, open-silk, tgs_shop_management, open-ketoan-bridge, tgs-viettel-invoice. Tất cả chỉ đọc.

Đây là **tài liệu kế hoạch**. Chưa có dòng mã nào được viết. Mỗi giai đoạn sẽ làm thành PR riêng. *(Ghi chú 01/01/2027: câu này đúng lúc lập 23/12; nay G1–G9b đã làm và gộp vào `dev` — xem mục "Cập nhật 01/01/2027" ngay dưới.)*

**Cập nhật 23/12:** anh Hoàng đã chốt Q1–Q11 (§7). Quyết định đảo D1/D2/D17 viết thành ADR [ADR-G0-POS-GHI-GOC-CHUNG-TU-BAN.md](ADR-G0-POS-GHI-GOC-CHUNG-TU-BAN.md), trạng thái **đã ký 23/12/2026 (Võ Hoàng)**, đã báo anh Hoàng Anh qua PR. G1–G4 làm được ngay (không đổi nơi ghi gốc). G5 trở đi bắt đầu được sau khi chốt các câu mở của G5. Danh sách UAT ở §9.

<!-- [2027-01-01 Võ Hoàng] Tiến độ theo những gì đã gộp vào dev tới #331 (open-pos) và #79 (open-ketoan-bridge) (đóng góp) -->
**Cập nhật 01/01/2027 — tình trạng theo những gì đã gộp** (open-pos `dev` tới #331, open-ketoan-bridge `main` tới #79; chỉ tính PR đã gộp, chưa tính UAT ở §9 vì chưa có biên bản chạy):

| Phần | Trạng thái | PR đã gộp |
|---|---|---|
| G7 khuyến mãi tại chỗ (shop `local`) | Đã làm (a)–(k), chốt 31/12 — chi tiết ở dòng G7 §5 | open-pos #275, #276, #308, #312, #313; cầu nối #59, #70, #73 |
| G8 hoàn / đổi, khách, QR, ghi nợ (shop `local`) | Đã làm (a)–(e) + KTL trả hàng lỗi | open-pos #277, #279, #280, #281, PR G8e, #287; cầu nối #58, #60, #61, #62, #64 |
| Nhiều kho (Q13) | Đã làm (1)–(8): tồn theo kho, KHO01 trong / giữa chi nhánh, chứng từ kho kế toán lập, ghép mã, đối soát tồn mã × kho | open-pos #285, #286, #287, #289, #292, #310, #311; cầu nối #62, #63, #65, #66, #71, #72 |
| G9a mất mạng ở máy | Đã làm (a)–(c), Q14 chốt 27/12; 31/12 tách `offline_flag_ignored` | open-pos #294, #295, #301, #302, #319 |
| G9b dấu "đã từng nối" | Đã làm: dấu chỉ ghi khi bắt tay được + đã kéo danh mục cho site (UAT 8.1 / 8.2) | open-pos #325; cầu nối #78. Màn mạng "POS React" hiện 3 trạng thái nối thật + nút "Kiểm lại": open-pos #333, cầu nối #80 |
| Sửa sau UAT (30–31/12) | Dải số website vào máy bán (#316, I-0); đối soát `bh10_oversold` (#318); `offline_flag_ignored` (#319); màn React "Hộp thư và đối soát" (#320); 403 → Hỏng "thiếu quyền" (#323, cầu nối #77); câu chốt đơn mất mạng shop local (#322); sổ tay chuyển shop + UAT 1.4 (#317, #321, #324, #326); gộp main vào dev (#327) + combo dùng `toVnd()` / `roundQty()` (#331, I-0) | open-pos #316–#331; cầu nối #74–#77 |
| Cầu nối khác | Hàng chờ duyệt giá G4a tự đóng khi kế toán trả về đúng giá đang dùng (#79); phiên thu ngân mang thêm `catalog:read` (#76); BH10 bán quá tồn vẫn ghi + cờ (#75) | cầu nối #74–#79 |

**Việc còn chờ (không tự làm):**

- **G9c hàng chờ hoá đơn** — đã làm 02/01/2027 (mặc định ngày lập = ngày bán, cấu hình được); còn chờ: kế toán trưởng xác nhận, open-ketoan thêm ô `invoiceDateMode`, thử thật Viettel với ngày lập lùi (§4.3).
- **G10 voucher / điểm** — đã báo Khánh (đồng ý); đã làm 02/01/2027 (xem dòng G10 bảng giai đoạn). Không sửa open-ketoan.
- **G11 app máy tính** — chờ chọn công nghệ (Q9: Tauri hay Electron).
- **Chọn shop thử thật** — chờ anh Hoàng chọn shop đầu tiên chuyển sang `local` (theo sổ tay chuyển shop `SO-TAY-CHUYEN-SHOP-LOCAL.md`); Q11 cũ ghi "không có shop thử", nay cần chốt lại.
- **Lỗi `replayEvents` ở lõi Core** — chờ người làm lõi sửa; phía POS / cầu nối không vá thay.
- **Gộp #316 sang `ot-chuong`** — để sau, chưa làm.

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
3. **Mục tiêu của anh đảo ngược D1/D2/D17 (đã chốt 23/12, ADR G0).** Sau khi đổi, POS (WordPress + `local_ledger` + bảng mạng) là **nơi ghi gốc của chứng từ bán**. Kế toán thành **bên nhận** qua hàng chờ gửi (outbox) và vẫn là **nơi duy nhất ghi sổ cái**.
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
| M5 | Lõi bán chạy được ngoài WordPress, cùng hợp đồng API, để làm app cài máy tính | Giai đoạn G11 |
| M6 | POS/WordPress sập thì kế toán bán bằng **phiếu bán BH10 (Bán lẻ) có sẵn** ở open-ketoan, số `BH` + yyMM + 6 số theo cửa hàng (vốn tách khỏi số đơn POS); POS có lại thì kéo đủ các phiếu đó về `local_ledger`, trừ tồn, không trùng, không đẩy ngược lên kế toán | T6 "kế toán bán bằng BH10" |
| M7 | Mất internet thì hoá đơn điện tử không mất: có mạng trong ngày thì tự phát hành; qua ngày thì vào hàng chờ của kế toán | T7 "hàng chờ hoá đơn" |
| M8 | Site **chưa từng** nối kế toán không bán được (khi công tắc bắt buộc bật); site **đã nối** mà kế toán sập/bị hack/mất mạng vẫn bán | T8 "công tắc bắt buộc nối kế toán" |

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
7. **Số POS và số kế toán không giao nhau.** WordPress cấp số đơn POS (theo `codeFormat` hiện có của POS). Khi WP/POS sập, kế toán bán bằng BH10 có sẵn, số `BH` + yyMM + 6 số do open-ketoan cấp theo cửa hàng × loại × tháng (bảng `code_counters`) — vốn là dãy khác số đơn POS. Không bên nào cấp số của bên kia; không cần dãy mới.
8. **"Đã từng nối" khác "đang nối".** Công tắc "Bắt buộc nối kế toán mới cho bán" chỉ xét site **đã từng** nối kế toán hay chưa. Kế toán đang sập không bao giờ là lý do chặn bán.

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
| Voucher, điểm | Module `voucher`, `loyalty` của kế toán | Không (chặn ở dự phòng) | `api/client.ts:164-172`; `useCheckout.ts:122-126` | Giữ ở kế toán: chỉ dùng khi kế toán trả lời được; điểm cộng khi đơn tới kế toán (chốt Q6) |
| In bill | Trình duyệt, iframe 80mm | Có | `features/receipt/printReceipt.ts:3-8` | Giữ; bản máy tính in thẳng ESC/POS |
| Mở / chốt ca | `POST /m/pos/shifts/open`, `/close` (`mod_pos.shifts`) | Không: bán dự phòng cần ca đang mở trong bản lưu; chốt ca bị chặn khi còn đơn dự phòng chưa gửi (NT-BH-112) | `fallbackStore.ts:28-37`; kế toán `shift-close.ts:22` | Bảng ca ở WP |
| Hoàn / đổi | `POST /m/pos/returns`, `/exchanges`, `/return-approvals` | Không | `useCheckout.ts:116` | `local_ledger` (loại 11, 3) ở WP |
| Hoá đơn điện tử Viettel | Plugin `tgs-viettel-invoice` ở WP phát hành từ `local_ledger`; cài đặt kéo từ kế toán mỗi giờ, có bản đệm | Có, khi còn internet và đơn đã vào `local_ledger` (kể cả đơn dự phòng) | `tgs-viettel-invoice/includes/class-tgs-viettel-invoice-ketoan-settings.php:3-12`; `class-tgs-pos-fallback.php:2-5` | Giữ; mất internet thì xếp hàng theo §4.3 (chốt Q4) |
| Báo cáo bán, tồn, sổ kho, thẻ kho, quỹ | REST WP đọc `local_ledger` (bản sao); vài báo cáo đọc kế toán (`/m/pos/reports/*`, `ketoan-orders`) | Phần đọc WP: Có | `docs/view-framework/API-CONTRACTS.md` dòng `/tgs-pos/v1/stock-*`, `/pos/reports/*` | WP. Báo cáo kế toán để ở kế toán |
| Quỹ két, chuyển tiền | Bảng WP (`class-tgs-pos-cash-fund-service.php:146`) | Có | | Giữ |
| Chuyển kho, đề nghị, xuất điều chỉnh, đăng ký max | Lẫn lộn: phiếu WP + phiếu Core (`coreKhoTransfer`, `coreMaxRequests`, `deNghiKetoan`) | Một phần | `.env.hybrid` | Không thuộc đường bán. Để giai đoạn sau |
| Vỏ `/pos/` | Không có `TGS_POS_API_BASE …/m` thì báo "Cửa hàng chưa nối phần mềm kế toán" (nhánh bỏ MSW) | Không | `includes/class-tgs-pos-react-shell.php:147-151`; nhánh `feat/pos-ban-bo-msw-sec09` commit 21afb6f0 | Công tắc theo site "Bắt buộc nối kế toán mới cho bán" (chốt Q1): bật + chưa từng nối → màn báo; đã nối → màn bán API WP; tắt → bán bằng dữ liệu tsm |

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
| Số phiếu | Bộ đếm theo shop ở WP, cấp dải cho từng máy (giống `code_reservations`). Kế toán bán lúc WP sập bằng BH10, số `BH…` của kế toán; kéo phiếu BH10 về (chốt Q2, §4.3) |
| Ca, quỹ | Bảng ca ở WP; chốt ca tính từ `local_ledger` của ca |
| Hoàn / đổi | Ghi `local_ledger` loại hoàn/nhập lại ở WP; duyệt hoàn ở WP |
| QR | WP tự xác nhận đơn đã thu (dữ liệu ngân hàng đã có ở WP); báo kế toán qua outbox |
| Voucher / điểm | Giữ ở kế toán (chốt Q6). Thiếu: điểm của đơn bán lúc kế toán sập phải được cộng khi đơn tới kế toán (việc của module Khánh) |
| Hoá đơn điện tử | Đã gần độc lập. Còn thiếu: hàng chờ phát hành khi mất internet, mốc cuối ngày, màn hàng chờ cho kế toán (chốt Q4, §4.3) |
| Gửi kế toán | Outbox ở WP, bộ gửi chạy nền (cron / Action Scheduler), biên nhận, hàng "chết", màn xem |
| Ranh giới tin cậy | Kiểm schema/hợp lý cho dữ liệu kéo về; khoá đường kế toán ghi vào chứng từ bán |
| Vỏ | Công tắc "Bắt buộc nối kế toán mới cho bán" + dấu "đã từng nối" (chốt Q1). Tắt công tắc thì shop không kế toán vẫn bán bằng dữ liệu tsm (P-0) |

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

**Số phiếu (chốt Q2).**

- Bộ đếm theo shop ở WP (`{prefix}tgs_pos_counters`, khoá `kind + period`).
  - **Dạng `{shop}BT{5 số}`: một bộ đếm chạy mãi (kỳ `all`), không bao giờ đặt lại theo năm** — chốt anh Hoàng 24/12/2026 ý 1. Mã không có năm nên đặt lại sẽ cấp trùng mã đã bán; hết dải `BT` thì sang `BU`… như module pos kế toán.
  - Dạng `HD{yyMM}{6 số}` (mã chi nhánh không hợp dạng shop) có năm trong mã nên vẫn đếm theo năm.
- **Đổi shop `ketoan` → `local` (chốt anh Hoàng 24/12/2026 ý 2):** bộ đếm WP bắt đầu từ **số cuối `bt` của shop ở website** (số website đã cấp / kế toán đã báo về theo NT-BH-027) + 1. Mỗi lần WP cấp dải, số `bt` của website được nâng lên hết dải.
  - Chiều ngược (việc của kế toán / cầu nối, không làm ở repo này): **kế toán nhận đơn WP qua hộp thư đi (mang `reservedCode`) thì nâng sàn bộ đếm của nó lên ≥ số đó**, để khi shop quay về `ketoan` kế toán không cấp lại số WP đã dùng.
- WP cấp **dải cho từng máy** (giống `code_reservations`: máy, hết hạn, đã dùng). Ví dụ máy Q1 của CN01 giữ số thứ 201–250 của dãy POS. Máy mất mạng dùng dải đã giữ. <!-- [2026-12-27 Võ Hoàng] Q14 chốt (đóng góp) --> Shop `local`: hết dải lúc mất mạng thì **chặn bán, không in mã tạm `DP…`** (Q14, chốt 27/12/2026); shop `ketoan` giữ cơ chế NT-BH-077 (mã tạm `DP…`).
- Số WP cấp là số chính thức. Kế toán **nhận số của POS**, không cấp lại.
- **Hai dãy không giao nhau.** POS dùng dãy số đơn POS (theo `codeFormat` hiện có). Kế toán khi bán lúc WP sập dùng **số BH10 sẵn có**: `BH` + yyMM + 6 số, theo cửa hàng × loại × tháng, bộ đếm `code_counters` của module phieu-ban (open-ketoan `modules/phieu-ban/README.md:14`); phiếu trả BH11 là `TL` + yyMM + 6 số. Không cần dãy mới, không cần chủ repo open-ketoan đổi bộ đếm. WP từ chối ghi đơn POS mang số dạng `BH…`/`TL…` ở đường POS.

**Kế toán bán khi POS/WordPress sập: dùng BH10 có sẵn (chốt Q2; sửa 23/12/2026 theo góp ý anh Hoàng).**

- Khi `/pos/` không mở được (WP sập, hosting lỗi), kế toán lập **phiếu bán hàng BH10** ở open-ketoan, ô *Loại bán* = **Bán lẻ** (mặc định; vắng ô = Bán lẻ — open-ketoan `modules/phieu-ban/api/domain/ban-buon.ts:12-21`). **Không cần màn bán mới, không cần chủ repo open-ketoan làm thêm màn.**
  - Khách lẻ: để trống ô khách. Thu đủ thì ghi được; thu thiếu (ghi nợ) mà chưa chọn khách thì máy chủ báo lỗi (`modules/phieu-ban/README.md:20`). Bản sao ở WP ghi tên "Khách lẻ" khi phiếu không có khách (`open-ketoan-bridge/includes/class-tgs-acc-trade-mapper.php:97`).
  - Thu tiền: hàng tuỳ chọn *Chưa thu tiền / Thu tiền ngay* + hình thức thu trên chính phiếu (`docs/huong-dan/ban-hang-quy-trinh.md:62`); để trống = ghi công nợ (`docs/huong-dan/phieu-ban-nhap-tay.md:12`). Lúc WP sập **được để *Chưa thu tiền*** (ghi nợ khách) — xem C2 (đã chốt 23/12/2026).
  - Số phiếu = số BH sẵn có (`BH2612000001`…), tồn trừ ở kế toán khi duyệt (nộp sổ `sale`), như hôm nay.
  - Hướng dẫn hiện ghi "Bán lẻ tại quầy đi máy bán POS" (`docs/huong-dan/phieu-ban-nhap-tay.md:4`). Dùng BH10 bán lẻ lúc WP sập là **ngoại lệ vận hành**; ghi thêm vào hướng dẫn khi chạy thật.

**Kéo phiếu BH10 về POS khi nối lại (G6b).**

- **Đường đã có (đẩy sự kiện):** kế toán duyệt BH10 → sự kiện `phieu-ban.doc.recorded` ghi outbox cùng giao dịch (open-ketoan `modules/phieu-ban/api/service.ts:4-5`, `:666-672`; khai ở `modules/phieu-ban/bizcity.module.json:76-81`) → app Core `tgs-wp` gửi webhook → cầu nối `POST /wp-json/tgs-acc/v1/ketoan-events` ghi **bản sao** vào `local_ledger` của site có mã chi nhánh trùng (`open-ketoan-bridge/includes/class-tgs-acc-ketoan-events.php:4-12`): phiếu bán loại 10, mỗi hình thức một phiếu thu loại 7, phiếu xuất loại 2 kèm dòng hàng (`class-tgs-acc-trade-mapper.php:5-7`). Khoá `pg:<id phiếu>` + số bản; gửi lại / sai thứ tự thì bỏ qua (`class-tgs-acc-ledger-mirror.php:15-17`); `local_ledger_source_id = pg:<id>` nên cầu nối không đẩy ngược phiếu này lên kế toán (`class-tgs-acc-ledger-mirror.php:18-19`). Huỷ phiếu → `phieu-ban.doc.cancelled` → xoá mềm bản sao.
- **Lỗ hổng khi WP sập lâu:** Core thử lại webhook tối đa 10 lần (10 giây → 1 giờ) rồi để sự kiện `dead`, phát lại được ở `/api/v1/system/events` (`class-tgs-acc-ketoan-events.php:142`, `:272`). WP sập lâu hơn khoảng đó thì phiếu không tự về.
- **Việc của G6b là bù, không viết đường kéo mới:**
  1. WP lên lại: phát lại các sự kiện `dead` của chi nhánh (thao tác ở Core); và
  2. Bộ quét bù ở WP (chạy khi nối lại + hằng đêm): `GET /api/v1/m/phieu-ban/docs?docType=sale&status=approved&branchCodes=<CN>&from=&to=` rồi `GET /docs/:id` (`modules/phieu-ban/README.md:32-33`, quyền `phieu-ban:read`), phiếu nào chưa có bản sao thì đưa qua **cùng** `TGS_Acc_Trade_Mapper` + `TGS_Acc_Ledger_Mirror::apply` (cùng khoá `pg:<id>`, nên chạy song song với đường sự kiện không sinh hai bản).
  - UNKNOWN, kiểm khi làm G6b: khoá API của cầu nối có quyền `phieu-ban:read` chưa; `GET /docs/:id` có trả số bản sổ (`version`) để làm số bản cho bản sao không.
- **Luật khi ghi bản sao:**
  - idempotent theo docKey `phieu-ban:<id>` (khoá `pg:<id>`) và số BH; ghi lại nhiều lần vẫn một chứng từ
  - nguồn = `ketoan` (`local_ledger_software_source = ["ketoan"]`, meta số BH); trừ tồn bằng phiếu xuất loại 2
  - **không** vào outbox gửi kế toán; không bao giờ sửa / xoá chứng từ mang số đơn POS
  - tồn âm sau khi kéo vẫn ghi (hàng đã giao), gắn cờ "quá tồn do kế toán bán"
  - phiếu có ngày nằm ngoài khoảng POS được ghi nhận là sập, hoặc tổng bất thường, vào hàng "chờ xem" thay vì ghi thẳng (ranh giới tin cậy, ADR G0 §4) — **phần mới**, cầu nối hôm nay ghi thẳng
  - phiếu có dòng bỏ *Xuất VAT* được tách thành phiếu số + `Z` (NT-BH-124, `docs/huong-dan/phieu-ban-nhap-tay.md:75`): hai phiếu, hai id, kéo riêng từng phiếu
  - bản sao BH10 trên màn Đơn hàng của máy bán chỉ để xem, không vào ca, két, báo cáo POS (`tgs_pos/includes/class-tgs-pos-ketoan-orders-rest.php:17-18`) — giữ như vậy
- Đối soát hằng đêm (G6) so cả hai chiều: đơn POS phải có ở kế toán; phiếu BH10 đã duyệt của chi nhánh phải có bản sao ở `local_ledger`. Thiếu hoặc lệch tiền/dòng thì báo.
  - **[24/12/2026, chốt anh Hoàng ý 4] Đơn bán dự phòng ở shop `local`:** đơn máy bán ghi về WP qua `/fallback-orders` (lúc đường ghi WP `/pos/orders` lỗi) cũng là chứng từ gốc ở WP nên phải sang kế toán. Từ nay `receive()` ghi luôn một dòng hộp thư đi `pos.order` (cùng giao dịch với bản sao, khoá `(topic, ref_id)` = id đơn — gửi lại không thêm dòng; dòng đã `sent` giữ nguyên). Đối soát hằng đêm quét thêm đơn dự phòng (bảng trạng thái bản sao, entity `fallback_order`, phiếu chưa xoá) mà chưa có dòng hộp thư: không dựng lại được nội dung đơn từ sổ nên **gắn cờ** — ghi một dòng `dead` mã `FALLBACK_NO_PAYLOAD`, `needsReview`, hiện ở màn hộp thư để người xem; máy gửi lại đơn đó thì dòng cờ thành `pending` có nội dung và gửi bình thường. Chạy lại đối soát không thêm dòng (idempotent). Shop nguồn `ketoan` không đổi gì (máy tự phát lại đơn dự phòng lên kế toán như cũ).
  - **[24/12/2026, chốt anh Hoàng mục B] Hộp thư đi chờ kế toán:** lỗi "chưa tới được kế toán" **không tính** vào giới hạn 30 lần thử. Gồm: chưa có đường gửi, lỗi mạng, quá giờ, 5xx, 401, 403, 408, chưa nối (cầu nối: `KETOAN_NOT_CONFIGURED`, `BLOG_NOT_LINKED` / `BLOG_UNKNOWN`, chưa đổi được vé lấy phiên `KETOAN_SESSION_*`; cầu nối không trả `status` mà ghi "HTTP nnn" / "(không tới được kế toán)" trong lỗi — tgs_pos đọc cả hai). 404 tính lần thử (cầu nối coi là lỗi hẳn). Dòng chờ (`waits` + 1), giãn cách tối đa 1 giờ, tới khi kế toán có lại — sập bao lâu cũng không thành `dead`. Chỉ từ chối nghiệp vụ hẳn (`permanent`) mới `dead`. Lỗi kế toán đã trả lời mà chưa nhận (409, 429, …) vẫn tính lần thử. Đã kiểm ca sập > 27 giờ.
  - **[31/12/2026, chốt anh Hoàng] 403 thôi không chờ:** kế toán trả 403 (thiếu quyền) thì dòng hộp thư **hỏng ngay** (lỗi đầu `FORBIDDEN:`, câu "thiếu quyền"), đối soát báo `outbox_forbidden`, màn hộp thư ghi "Thiếu quyền — …"; sửa quyền rồi bấm Gửi lại. 403 kèm lỗi chưa nối (BLOG_NOT_LINKED …) vẫn chờ; 401 / 5xx / mất kết nối vẫn chờ như mục B.
  - **[24/12/2026, chốt anh Hoàng — câu mở sau mục B]** (1) 404 khi gửi: vẫn tính lần thử. (2) Kế toán trả HTML / không phải JSON (`ketoan_bad_response`): coi là chưa tới được kế toán — chờ, không tính lần thử. (3) Lỗi cấu hình phía WP (thu ngân bị xoá, thiếu mã chi nhánh, `KETOAN_SESSION_*`): chờ mãi, không `dead`; đối soát đêm báo `outbox_stale` khi chờ quá 24 giờ (giữ như cũ). (4) Kỳ kế toán đã khoá (`PERIOD_LOCKED`): chờ, không tính lần thử, không bao giờ `dead` (lỗi dòng ghi đầu `PERIOD_LOCKED: `); chờ quá 24 giờ thì đối soát báo mã riêng `outbox_period_locked` để kế toán biết phải mở lại kỳ. Đã kiểm kỳ khoá > 27 giờ.
  - **[24/12/2026, chốt anh Hoàng mục D] Đối soát số:** mục `code_mismatch` đọc biên nhận của dòng đã gửi: `codeMatch = false`, hoặc số kế toán ghi (`code` / `orderCode` / `order.code`) khác số WP → báo. Nháp gửi kế toán (đơn gốc WP và đơn dự phòng) mang `codeSource: "wp"` để kế toán giữ đúng số WP (open-ketoan NT-BH-140).

**Trả hàng chéo và thu tiền BH10 — đã chốt 23/12/2026 (anh Hoàng).**

- **C1 — Trả hàng chéo:**
  - (i) **Đã chốt:** đơn bán ở POS mà khách cần trả lúc WordPress/POS sập thì **không trả ở kế toán**; hẹn khách, chờ POS lên lại rồi **trả ở POS**. Khớp với hiện trạng: BH11 bắt buộc phiếu gốc là phiếu bán đã duyệt của module phieu-ban, số đơn máy bán / phiếu website bị từ chối (open-ketoan `modules/phieu-ban/README.md:22`; hướng dẫn "Hàng trả từ đơn máy bán POS: trả ở máy bán", `docs/huong-dan/phieu-ban-nhap-tay.md:53`). Không việc ở open-ketoan.
  - (ii) **Đã chốt:** hàng bán bằng BH10, khách mang ra quầy POS đòi trả → **không trả ở POS**. Thu ngân hướng dẫn khách sang kế toán; kế toán lập **phiếu trả BH11** theo phiếu gốc `BH…` (như hôm nay: quầy không hoàn phiếu kế toán, `tgs_pos/includes/class-tgs-pos-ketoan-orders-rest.php:18`). **POS không làm code mới** cho việc này (không nhận số BH làm phiếu gốc). Phiếu trả BH11 đã duyệt tự về WP qua `phieu-ban.doc.recorded` (kind `sale_return`, gắn bản sao phiếu gốc — `open-ketoan-bridge/includes/class-tgs-acc-ketoan-events.php:11-12`).
    - Ví dụ: khách mua 2 hộp theo `BH2612000005`, hôm sau ra quầy trả 1 hộp → quầy chỉ khách sang kế toán, kế toán lập `TL…` trả 1 hộp nối `BH2612000005`.
- **C2 — Thu tiền / ghi nợ BH10: đã chốt.** BH10 lập lúc WP/POS sập **được để *Chưa thu tiền*** (ghi nợ khách), như bán buôn. Đây là **ngoại lệ** của luật quầy TGS "không nợ, không dư", vì phiếu do kế toán lập, không phải POS.
  - Nợ nằm ở kế toán (công nợ phải thu khách, TK 131), theo dõi và thu ở kế toán. Phiếu ghi nợ phải chọn khách (máy chủ chặn ghi nợ cho khách lẻ, `modules/phieu-ban/README.md:20`).
  - BH10 thu ngay trên chính phiếu theo hình thức (dòng `payments` đi kèm chứng từ `sale` nộp sổ — `modules/phieu-ban/api/domain/doc.ts:426`); module phieu-ban không lập chứng từ phiếu thu riêng (chỉ ship thu hộ, `modules/phieu-ban/api/service.ts:632`). Bản sao ở WP sinh mỗi hình thức một phiếu thu loại 7; không thu thì một phiếu thu 0đ (`class-tgs-acc-trade-mapper.php:6`).
  - Bản sao kéo về WP **không tạo nợ trong ca / két POS**: chỉ để xem như hôm nay, không vào ca, sổ ca, két, báo cáo POS (`tgs_pos/includes/class-tgs-pos-ketoan-orders-rest.php:17-18`). Luật kiểm "không nợ, không dư" của WP chỉ áp cho đơn POS, không áp cho bản sao BH10.

**Hoá đơn điện tử khi mất kết nối (chốt Q4).**

| Tình huống | Xử lý |
|---|---|
| Có internet (kế toán sống hay chết) | Phát hành ngay tại quầy như luật 01/12. WP phát hành Viettel từ `local_ledger`, cài đặt dùng bản đệm |
| Mất internet | Đơn vẫn bán. Hoá đơn vào **hàng chờ** (trên máy nếu WP cũng không tới được; ở WP nếu chỉ Viettel không tới được). Bill in dòng "Hoá đơn điện tử sẽ được phát hành sau, tra cứu tại …" |
| Có mạng lại **trong cùng ngày bán** | Tự phát hành, giữ ngày bán. Ghi nhật ký ngoại lệ (đơn, giờ bán, giờ phát hành, lý do "mất mạng") |
| Qua mốc cuối ngày vẫn chưa phát hành | Không tự phát hành nữa. Hoá đơn chuyển sang **"Hàng chờ hoá đơn — kế toán"**. Kế toán xem danh sách, bấm phát hành từng hoá đơn hoặc theo lô, **bắt buộc ghi lý do**; nhật ký ghi ai, lúc nào, lý do |

- Máy mất mạng qua đêm: khi gửi bù về WP, đơn có ngày bán trước hôm nay đi thẳng vào hàng chờ kế toán, không tự phát hành.
- **Đã làm G9c (02/01/2027, Hoàng chốt thay kế toán trưởng — cần kế toán trưởng xác nhận):** công tắc theo shop "Hàng chờ hoá đơn" (mặc định tắt, chỉ shop nguồn `local`) + giờ mốc cuối ngày (mặc định 23:59) ở màn mạng "POS React". **Ngày lập hoá đơn:** mặc định = **ngày bán** (phát hành sau vẫn ghi ngày bán vào `invoiceIssuedDate`), đổi được sang "ngày lập = ngày phát hành". Cài đặt này theo luật "mọi cài đặt ở open-ketoan": đọc ô `invoiceDateMode` trong bản kéo cài đặt hoá đơn điện tử từ kế toán; **kế toán chưa có ô này** nên tạm dùng option mạng `tgs_pos_einvoice_lap_mode` (có ghi chú trên màn). Hàng chờ kế toán **không tự điền ngày**: phát hành tay mới tính ngày lập theo cài đặt. Nhật ký ghi ngày bán, ngày lập, ngày phát hành, lý do. Đối soát thêm 2 loại cảnh báo (không tự xử lý): `einvoice_queue_period` (hoá đơn chờ qua mốc cuối tháng / quý), `einvoice_date_rejected` (nhà cung cấp từ chối vì ngày lập sớm hơn số trước). Quyền phát hành tay: danh sách vai trò do quản trị mạng chọn (mặc định không ai).
- Mốc cuối ngày mặc định 23:59 giờ Việt Nam, khai theo site.
- **Cần hỏi kế toán trưởng:** cách ghi **ngày lập hoá đơn** khi phát hành sang ngày sau cho đúng quy định (giữ ngày bán hay ghi ngày phát hành). Chưa có câu trả lời thì hàng chờ kế toán **không** tự điền ngày; kế toán chọn khi bấm phát hành.

### 4.4 Luật ghi chứng từ nằm ở đâu

- Hôm nay luật tính tiền ở TS (`pos-core`) nhưng luật **ghi sổ** (đơn → phiếu bán/xuất/thu/bill Z) ở PHP (`order-mapper`). Luật kiểm lại khi nhận đơn thì nằm ở kế toán (TS).
- **Đã chốt (Q8):** WP kiểm lại đơn bằng **PHP**, chép từ `pos-core` (TS).
  - Ví dụ việc kiểm: máy gửi đơn 3 hộp SUA400 tổng 1.000đ (bị sửa) thì WP tính lại theo bảng giá ra 648.000đ và từ chối.
  - Luật kiểm đơn (giá theo bảng giá, thuế, tổng, quyền giảm tay, quà phải có chương trình) để thành hàm thuần trong `pos-core`.
  - **Bộ ~1.000 giỏ mẫu** (golden set, JSON) chạy trên cả TS và PHP. Lệch **1 đồng** ở bất kỳ giỏ nào là cổng đỏ, không được gộp.
  - **[24/12/2026, chốt anh Hoàng ý 3] Giảm tay / quà tay ở shop `local`:**
    - Theo luật chốt 04/12: quyền theo vai trò, không trần, lý do gõ tự do (≤ 200 ký tự), hạ quà chương trình bắt lý do (không cần quyền), hạch toán như KM mã lý do riêng, kho KKM.
    - Cùng nghĩa với quyền `manualPromo` của kế toán (`modules/pos/api/domain/manual-promo.ts`): quà tay = quà `giftKey` `tay:…` không chương trình; giảm tay = dòng bán có `manualDiscount` > 0.
    - WP giữ danh sách **vai trò** được quyền: tuỳ chọn mạng `tgs_pos_local_manual_roles`, mặc định rỗng; chỉ quản trị mạng đổi ở màn mạng "POS React"; có nhật ký.
    - "Mọi người được giảm tay" của kế toán (`manualPromoAll`) vẫn tính.
    - Bootstrap shop `local` trả `manualPromo` theo quyền này; `POST /pos/orders` của WP kiểm lại bằng cùng luật. Dòng chứng từ ghi chú "Quà ngoài CTKM: …" / "Giảm tay: …" như kế toán.
    - Máy bán chạy `orderRules` của `pos-core` trên danh mục máy trước khi gửi, cùng bảng câu báo `RULE_MESSAGES` (`tests/golden-carts/cau-bao.json`), nên thu ngân thấy lỗi trước khi bấm gửi.
    - Bộ giỏ mẫu thêm 200 giỏ giảm tay / quà tay (1.200 giỏ, TS == PHP).
  - App máy tính sau này chạy thẳng bản TS.

### 4.5 App cài máy tính (sau, giai đoạn G11)

| Hạng mục | Đề xuất |
|---|---|
| Vỏ | Tauri (nhẹ, Rust) hoặc Electron (Node sẵn, chạy được `pos-core` ở tiến trình chính). Chốt ở G11 (Q9) |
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
- Công tắc theo shop `tgs_pos_source_mode`: `ketoan` | `local`, mặc định `ketoan`. Đây là **đường quay về tức thì**: chuyển về `ketoan` là màn bán đi đường cũ ngay, chứng từ `local` đã ghi vẫn đi outbox.
- Công tắc theo site `tgs_pos_require_ketoan` ("Bắt buộc nối kế toán mới cho bán"): **mặc định bật cho TGS** (ngoại lệ duy nhất với quy ước "công tắc mới mặc định tắt"). Chỉ quản trị mạng đổi được.
- Không có shop thử (chốt Q11). Thử trên máy local và UAT theo §9, đạt hết mới chạy thật. Bù lại: công tắc `ketoan`/`local` theo shop, **đối soát hằng đêm từ ngày đầu**, UAT §9 dày hơn.

Bộ ca nghiệm thu dùng chung (chạy ở mọi giai đoạn ĐB; dữ liệu mẫu ở §9):

- **T1 Tắt kế toán vẫn bán:** chặn mạng tới kế toán (firewall/hosts) và F5 đầu ngày. Phải mở được màn bán, bán đủ các loại thanh toán đã bật, in bill, số đúng dải, chốt ca được.
- **T2 Kế toán trả dữ liệu sai:** giả lập bridge/kế toán trả giá 0, giá ×100, thuế 37 %, danh mục rỗng, JSON hỏng, sự kiện `pos.order.cancelled` giả, phiếu BH10 giả. Kết quả: bản cũ giữ nguyên, có cảnh báo, chứng từ bán POS không đổi.
- **T3 Mất mạng hoàn toàn:** ngắt mạng máy bán. Bán tiền mặt, in bill số thật, đóng/mở trình duyệt, có mạng lại thì tự gửi bù. Không trùng, không mất (đếm theo id).
- **T4 Đối soát khi có lại:** sau T1/T3/T6, bật kế toán. Outbox về 0 dòng `pending`, `reconcile-pos.mjs` mã thoát 0, các dòng `pending_approval` có lý do.
- **T5 Trùng / gửi lại:** bấm hai lần, mất phản hồi giữa chừng, gửi lại cùng key, gửi sai thứ tự phiên bản. Kết quả: không trùng chứng từ, không trùng số.
- **T6 Kế toán bán bằng BH10:** tắt WP, kế toán lập BH10 Bán lẻ (số `BH…`), bật WP lại, kéo về (phát lại sự kiện + quét bù). Đủ phiếu, trừ tồn đúng, kéo hai lần không trùng, không đẩy ngược lên kế toán, không đụng chứng từ POS.
- **T7 Hàng chờ hoá đơn:** mất internet, có lại trong ngày (tự phát hành) và qua ngày (vào hàng chờ kế toán, phát hành tay có lý do).
- **T8 Công tắc bắt buộc nối kế toán:** site chưa từng nối bị chặn; site đã nối mà kế toán sập vẫn bán; tắt công tắc thì bán bằng dữ liệu tsm.
- **TG Bộ 1.000 giỏ mẫu:** TS và PHP cho cùng kết quả đến từng đồng (Q8).

| GĐ | Nội dung | ĐB? | Cỡ | Nghiệm thu | Quay về |
|---|---|---|---|---|---|
| **G0** | ADR [G0](ADR-G0-POS-GHI-GOC-CHUNG-TU-BAN.md) "POS ghi gốc chứng từ bán" thay D1/D2/D17. Anh Hoàng ký, báo anh Hoàng Anh **trước G5**. Sau khi ký: thêm câu review "tắt kế toán thì POS còn bán không?" vào LUAT-TOI-THUONG | Không (tài liệu) | S | Chữ ký trong ADR + tin đã gửi anh Hoàng Anh | – |
| **G1** | **Ranh giới tin cậy, phần đọc:** kiểm schema (zod, đã có trong React) cho `bootstrap`, `catalog/snapshot`, `policies/evaluate` + kiểm hợp lý giá/thuế trước khi lưu cache; bản cũ giữ nếu bản mới không đạt. *Làm được ngay* | Có (dữ liệu vào màn bán) | M | T2 phần máy bán; test đơn vị cho từng ca dữ liệu sai | Công tắc `strictInbound` |
| **G2** | **Khoá đường ghi ngược:** `ketoan-events` chỉ ghi được chứng từ có nguồn kế toán (phiếu `phieu-ban.*`, khoá `pg:<id>`, nguồn `ketoan`); với shop `local`, sự kiện đơn POS chỉ cập nhật meta biên nhận, không ghi đè / xoá mềm phiếu; ghi nhật ký, cảnh báo khi kế toán gửi khác nội dung POS đã ghi. *Làm được ngay* | Có (sổ) | S–M | T2 phần sự kiện giả; test PHP | Công tắc theo shop |
| **G3** | **API đọc ở WP** (cùng hợp đồng): `bootstrap`, `catalog/snapshot`, `catalog/search`, `stock`, `customers` (tra) từ bảng mạng + `local_ledger`. Chưa nối màn bán; chạy song song để so. *Làm được ngay* | Không (API mới, chỉ đọc) | M | So snapshot WP vs kế toán trên UAT: lệch giá/thuế/ĐVT = 0 hoặc có danh sách giải thích | Xoá route |
| **G4** | **Bridge kéo đủ dữ liệu chủ có phiên bản + cổng kiểm:** thêm chương trình KM BH18 (định nghĩa, Q3), hạn mức, kênh bán, hình thức TT. **Thuế (Q5):** xử lý 449 mã lệch trước, rồi bật `SYNC_TAX` sau cổng kiểm (thuế ngoài tập cho phép hoặc đổi quá ngưỡng → chờ duyệt, giữ bản cũ). Làm ở open-ketoan-bridge + tsm, POS chỉ đọc. *Làm được ngay* | Không (ở bridge) | M–L | Tắt bridge thì tsm vẫn nhập tay; T2 phần kéo; báo cáo lệch thuế = 0 trước khi bật | Tắt lịch kéo |
| **G5** | **Ghi gốc đơn ở WP:** `POST /tgs-pos/v1/pos/orders` dùng `order-mapper` hiện có. Trong một giao dịch MySQL: bảng idempotency, cấp số đơn POS theo shop + dải theo máy, khoá tồn theo SKU, kiểm giá/thuế/tổng/quyền giảm tay bằng luật PHP (Q8), ghi phiếu bán/xuất/thu + outbox. Bảng ca ở WP; mở/chốt ca ở WP. Hàng rào ghi cho phép bộ ghi này. Màn bán chọn gốc API theo `tgs_pos_source_mode`. **ADR đã ký 23/12/2026** | **Có** | L | T1, T5, **TG đỏ là chặn**; so 100 đơn mẫu với kết quả của kế toán cho cùng giỏ (tiền, thuế, bill Z) | Công tắc về `ketoan`; chứng từ đã ghi vẫn đi outbox |
| **G6** | **Outbox → kế toán (bước 1) + đối soát hằng đêm:** bộ gửi nền, gửi `POST /m/pos/orders` kèm `offlineCreatedAt`, biên nhận, hàng chết, màn xem/phát lại; mở rộng `reconcile-pos.mjs` cho cặp WP ↔ kế toán; **đối soát hằng đêm chạy từ ngày đầu** chạy thật, báo cho anh Hoàng khi lệch | **Có** (sổ) | M–L | T4, T5; báo cáo đối soát hằng đêm | Dừng bộ gửi (dữ liệu nằm chờ, không mất) |
| **G6b** | **Kéo phiếu BH10 về khi nối lại (Q2, §4.3):** kế toán bán lúc WP sập bằng BH10 có sẵn (không việc ở open-ketoan). Ở WP: phát lại sự kiện `phieu-ban.doc.recorded` bị `dead` + bộ quét bù đọc `GET /api/v1/m/phieu-ban/docs` rồi ghi qua cùng `TGS_Acc_Trade_Mapper` / `TGS_Acc_Ledger_Mirror` (idempotent theo `pg:<id>` / số BH, nguồn `ketoan`, trừ tồn, không đẩy ngược); thêm cờ quá tồn + hàng "chờ xem"; WP từ chối số `BH…` ở đường POS; đối soát hai chiều đơn POS / phiếu BH10 | **Có** (sổ, tồn) | M | T6, T4, T2 (phiếu BH10 giả) | Tắt bộ quét bù (phiếu nằm ở kế toán, kéo lại sau được) |
| **G7** | **Khuyến mãi tại chỗ (Q3):** đọc định nghĩa từ bảng WP (G4), engine `pos-core/promo` tính ở máy, WP kiểm lại khi nhận đơn (PHP, trong TG), hạn mức trừ ở WP; đối chiếu với Core `policies/evaluate` bằng bộ ca BH18. **Đã làm 25/12/2026** (chốt anh Hoàng 25/12, xem Q3 §7): (a) chép luật Core sang `pos-core/promo-core` (TS) + `includes/promo-core` (PHP), cổng đối chiếu GATE-8 lệch 1 đồng là đỏ — open-pos #275; (b) bảng mạng `tgs_pos_promo_*` + API `GET /pos/promotions`, `/pos/promo/limits` — #276; (c) cầu nối kéo chương trình 5 phút/lần, `used = max(WP, kế toán)`, phiếu BH10 quét về cũng trừ hạn mức — open-ketoan-bridge #59; (d) shop `local`: máy tính KM bằng luật chép, WP tính lại và từ chối dòng KM bị sửa, trừ hạn mức tổng + shop trong giao dịch nhận đơn, đối soát đêm báo lệch hạn mức. Shop `ketoan` giữ nguyên. **Bổ sung 30/12/2026:** (e) bill Z như kế toán NT-BH-127 (ô Xuất VAT của chương trình BH18 quyết định, không còn công tắc BH17 riêng): WP tính lại quà Z + dòng hàng bỏ tích, tách bill `<số>Z` (phiếu zsale/zexport), luật "bill Z chỉ quà 0đ" / "quà Z kèm hàng mua"; chế độ BH17 `billZMode` cầu nối kéo (chưa kéo = gift_only); bộ giỏ đối chiếu TS == PHP `tests/golden-carts/z-mau.json` vào GATE-8; (f) hạn mức lượt theo shop NT-BH-025: bảng `tgs_pos_promo_quota`, cầu nối kéo `GET /m/pos/promo/quota` từng shop `local`, WP đếm lượt (đơn WP + phiếu BH10 quét về), khoá dòng mức trong giao dịch, `GET /pos/promo/quota` cho máy hỏi trước, đối soát `promo_quota_gap` / `promo_quota_over`; (g) hai đơn gửi cùng lúc qua REST tranh lượt / suất cuối: một đơn được, đơn kia nhận phần còn lại, gửi lại cùng id giữ đúng số đã ghi; đơn bỏ hẳn sau khi đã ghi số → đối soát `code_no_order` (báo cáo số bỏ trống, không đỏ). <!-- [2026-12-30 Võ Hoàng] G7 (h)(i) — lượt theo khách, nhóm / nhãn / lô theo NT-BH-151 (đóng góp) --> (h) lượt theo khách `@khach` (kế toán NT-BH-151, open-ketoan #2971): cầu nối kéo mức lượt mỗi khách định kỳ; lúc nhận đơn có mã hạn mức theo khách, cầu nối hỏi `GET /m/pos/promo/quota?phone=` bằng phiên thu ngân (`catalog:read`, chờ 3 giây, đệm 60 giây); WP đếm trong giao dịch: dùng = max(đơn WP của SĐT, kế toán đếm + đơn WP sau lần hỏi), hết → 422 câu như kế toán; kế toán không trả lời → chỉ đếm đơn WP + đối soát `promo_customer_unchecked`; đơn mất mạng gửi bù → nhận, đối soát `promo_customer_over`; (i) phạm vi nhóm (kèm nhóm cha) / nhãn / lọc lô – HSD: cầu nối kéo cây nhóm + mã → nhóm / nhãn (`/item-classes/group`, `/products`, mỗi giờ) và lô còn tồn từng shop (`?lots=1`, 15 phút), chỉ khi có chương trình cần; luật điền dòng như `withClasses` / `withLots` của Core, TS == PHP bằng 400 giỏ `tests/golden-carts/km-ngu-canh.json` trong GATE-8; chưa kéo / quá cũ → chương trình loại này bỏ qua như trước (máy và WP cùng bỏ, không lệch tiền). Khác Core đã biết: cùng hạn xếp theo số lô (Core theo ngày nhập), tồn lô hiện tại không lọc theo ngày chứng từ — open-pos #312, open-ketoan-bridge #73 (gộp). <!-- [2026-12-31 Võ Hoàng] G7 — lượt KM khi trả hàng + khoá kéo KM, chốt anh Hoàng 31/12 (đóng góp) --> **Chốt 31/12/2026 (anh Hoàng, sau diễn tập kế toán thật):** (j) trả hàng có quà: lượt / suất khuyến mãi giữ đúng như Core — trả một phần đơn (kể cả trả quà) **không** thu lại lượt, trả hết hàng mua của đơn thì trả lại lượt của đơn (Core `releaseUses` chỉ khi trả hết / huỷ đơn; WP `TGS_POS_Promo_Store::release` cùng điều kiện) — là thiết kế, không sửa; (k) kéo khuyến mãi chỉ chạy từ site chính bằng khoá kế toán chung của mạng — giới hạn đã biết, không sửa mã (sổ tay §7) | **Có** | L | Bộ ca BH18 cho kết quả giống Core; T1 có khuyến mãi | Công tắc quay về Core evaluate (shop về nguồn `ketoan`) |
| **G8** | **Hoàn / đổi, khách, QR, ghi nợ ở WP:** hoàn/đổi ghi `local_ledger` loại 11/3 + duyệt hoàn; **khách (Q7)** tạo ở WP mã = SĐT, đẩy `partners/upsert` qua outbox, kế toán gộp theo SĐT; QR xác nhận ở WP; ghi nợ theo công tắc. **Đã làm 25/12/2026** (chốt anh Hoàng 25/12, xem Q12 §7), chỉ shop `local`: (a) khách — open-pos #277, open-ketoan-bridge #58; (b) QR giữ như hiện nay, xác nhận / huỷ gửi bù — #279, bridge #60; (c) ghi nợ theo công tắc BH17 đã kéo về — #280; (d) luật hoàn / đổi + duyệt trả quá hạn chép từ kế toán (PHP ↔ TS lệch 1 đồng là đỏ), vai trò duyệt là tuỳ chọn mạng ở trang POS React — #281; (e) hoàn / đổi đi WP: sổ loại 11/3 (+ chi loại 8), nhập lại kho, hộp thư `pos.return` / `pos.exchange`, trang Duyệt trả / đổi — open-pos (PR G8e), cầu nối gửi bù + xin duyệt ở kế toán khi tới sau hạn — bridge #61. Còn treo: kho hàng lỗi (KTL) — đổi hướng 26/12: kế toán trả KTL qua `/m/pos/gift-warehouse` (NT-BH-149), cầu nối #62 đã kéo, open-pos #287 chờ gộp (xem Q13) | **Có** | L | T1 cho từng nghiệp vụ; T4 | Công tắc từng nghiệp vụ |
| **G9a** | **Mất mạng ở máy:** hàng đợi trên máy gửi bù về **WP** (không về kế toán); dải số do WP cấp; bản khởi động/danh mục/KM lưu nhiều ngày có hạn; khách hay dùng lưu máy. <!-- [2026-12-26 Võ Hoàng] G9a đã làm (đóng góp) --> **Đã làm 26/12/2026** (làm theo đề xuất, anh Hoàng chốt 27/12/2026 — Q14 §7), chỉ shop `local`: (a) WP nhận đơn mất mạng (`offlineCreatedAt`): lệch giá / quyền giảm tay / KM đổi bản / vượt hạn mức / thiếu tồn → **nhận + `pending_approval` kèm lý do** (mã như kế toán), lỗi dữ liệu vẫn 422; giữ số đã in nếu dải còn hạn lúc bán, không thì cấp số mới (CODE_REISSUED); đối soát đêm báo `offline_review` — open-pos #294; (b) máy bán: bán mất mạng chỉ tiền mặt trả đủ, số thật của dải (hết dải → chặn, không DP), bản lưu ≤ 7 ngày, khách quen lưu máy, service worker giữ vỏ `/pos/offline-sw.js`, có mạng tự gửi WP — open-pos #295; (c) chặn lạm dụng dấu bán mất mạng theo nhịp kết nối của máy (Q14 ý 8, chốt 27/12) — open-pos #301 | **Có** | M | T3 | Công tắc |
| **G9b** | **Công tắc "Bắt buộc nối kế toán mới cho bán" (Q1):** option site `tgs_pos_require_ketoan` (mặc định bật cho TGS) + dấu `tgs_pos_ketoan_linked_at` ghi một lần khi site lần đầu bắt tay kế toán thành công và kéo đủ danh mục qua cổng kiểm. Bật + chưa có dấu → màn "Cửa hàng chưa nối phần mềm kế toán". Có dấu → bán `local` dù kế toán đang sập. Tắt → bán bằng dữ liệu tsm (P-0). Dấu không tự xoá; kế toán không xoá được. **Chốt 23/12/2026 (anh Hoàng):** "shop đã nối" = dấu "đã từng nối kế toán" lưu ở POS; tắt plugin cầu nối hoặc mất cấu hình cầu nối **không chặn bán** — shop xuống bán dự phòng (P-0). Đang làm ở nhánh `feat/pos-ban-bo-msw-sec09`. <!-- [2027-01-01 Võ Hoàng] G9b đã gộp (đóng góp) --> **Đã gộp (30/12/2026, UAT 8.1 / 8.2):** dấu chỉ ghi khi cầu nối xác nhận site đã nối thật qua filter `tgs_pos_ketoan_site_linked` (có mã chi nhánh + đã kéo danh mục thấy chi nhánh + bắt tay được bằng khoá của site) — open-pos #325, cầu nối #78. Màn mạng "POS React" hiện 3 trạng thái (chưa cấu hình / đã cấu hình, chưa nối thật + lý do / đã nối), đọc kết quả lưu của nút "Kiểm lại", chỉ hiển thị — open-pos #333, cầu nối #80 | Có (vỏ) | S | T8; T1 | Tắt công tắc |
| **G9c** | **Hàng chờ hoá đơn (Q4):** hàng chờ trên máy + ở WP; tự phát hành khi có mạng trong ngày; qua mốc cuối ngày thì chuyển "Hàng chờ hoá đơn — kế toán", phát hành tay bắt buộc lý do, nhật ký. **Đã làm 02/01/2027**: ngày lập mặc định = ngày bán, cấu hình được (ngày bán / ngày phát hành); test `tests/test-g9c-hang-cho-hoa-don.php` gồm diễn tập T7 với giả lập Viettel | **Có** (hoá đơn) | M | T7 | Tắt hàng chờ: hành vi như hôm nay |
| **G10** | **Voucher / điểm (Q6):** giữ ở kế toán, chỉ dùng khi kế toán trả lời được; điểm của đơn bán lúc kế toán sập được cộng khi đơn tới kế toán. Việc ở module của Khánh — đã báo Khánh. **02/01/2027 đã làm:** đơn voucher / điểm của shop `local` → WP gửi ngay lên kế toán bằng phiên thu ngân (cầu nối `tgs_pos_local_ketoan_order`), kế toán kiểm + trừ như hôm nay; không trả lời → chặn câu rõ; từ chối → câu kế toán; WP không giữ số dư. Công tắc `wp tgs-pos local-voucher disable --shop=` / hằng `TGS_POS_LOCAL_VOUCHER`. Không sửa open-ketoan | Có | S–M | T1 (voucher/đổi điểm bị chặn, có câu báo); T4 (điểm cộng sau) | Công tắc |

Thứ tự: G0 (ký) ‖ G1 + G2 + G3 + G4 làm ngay → (ADR đã ký, đã báo anh Hoàng Anh) → G5 + G6 + G6b → G9b → G9c → G7 → G8 → G9a → G10 → G11.

- G5, G6 (gồm đối soát hằng đêm) và G6b lên **cùng một đợt chạy thật**. Có G5 mà không có G6 thì kế toán thiếu số liệu; không có G6b thì phiếu BH10 lập lúc WP sập không chắc về sổ shop.
- Mỗi giai đoạn ĐB làm PR riêng cho main và (mặc định) ot-chuong như quy ước hiện có.
- Không giai đoạn nào xoá đường cũ (`ketoan`) trước khi chạy thật ổn ≥ 2 tuần và đối soát hằng đêm khớp liên tục.

---

## 6. Rủi ro

| Rủi ro | Mức | Giảm thiểu |
|---|---|---|
| Hai engine tính tiền/KM (PHP ở WP, TS ở máy/kế toán) lệch nhau | Cao | Bộ 1.000 giỏ mẫu, lệch 1 đồng là đỏ (Q8); kế toán vẫn nhận đơn lệch và ghi `pending_approval`; đối soát hằng đêm |
| Không có shop thử, lỗi lộ ra ở chạy thật | Cao | UAT §9 đủ T1–T8; công tắc `ketoan`/`local` theo shop để quay về tức thì; đối soát hằng đêm từ ngày đầu; theo dõi sát tuần đầu |
| Đổi nguồn sự thật giữa chừng làm trùng hoặc mất chứng từ | Cao | Chuyển vào đầu ngày sau chốt ca; id đơn và key giữ nguyên ở mọi đường; `tgs_pos_mirror` biết phiếu nào đã có |
| Số phiếu trùng giữa WP và kế toán | Cao | Số đơn POS và số BH10 (`BH`/`TL` + yyMM + 6 số) vốn là hai dãy khác nhau; WP từ chối số `BH…` ở đường POS; báo cáo "số bỏ trống" tiếp tục |
| Kế toán bị chiếm quyền bơm phiếu BH10 giả để trừ tồn shop | Trung bình | Chỉ nhận phiếu đúng chi nhánh; phiếu ngoài khoảng POS sập hoặc bất thường vào "chờ xem"; không bao giờ đụng chứng từ POS; đối soát |
| Bán quá tồn vì tồn WP là bản sao chậm, nhiều máy cùng bán, hoặc phiếu BH10 kéo về muộn | Trung bình | Khoá SKU ở WP; tồn trừ trong cùng giao dịch ghi đơn; mất mạng / kế toán bán bằng BH10 thì cho bán và gắn cờ |
| Thuế ở bảng mạng lệch kế toán (449 mã theo bridge; D19 ghi 1.021) | Cao | Đếm lại và xử lý hết trước khi bật `SYNC_TAX`; cổng kiểm thuế (G4) |
| Kế toán bị chiếm quyền đẩy dữ liệu chủ độc (giá 0) qua bridge | Trung bình | Cổng kiểm + hàng chờ duyệt (G4); máy bán kiểm lần nữa (G1) |
| WP (MySQL dùng chung multisite) chịu tải ghi đơn của mọi shop | Trung bình | Giao dịch ngắn, khoá theo SKU, không khoá bảng; đo tải trên bản sao dữ liệu thật ở UAT |
| Outbox chết lâu, kế toán thiếu số liệu để khai thuế | Trung bình | Màn hàng chờ, cảnh báo khi quá X giờ, chốt ca/chốt ngày nhắc |
| Hoá đơn phát hành sang ngày sau ghi sai ngày lập | Trung bình | Hỏi kế toán trưởng trước G9c; hàng chờ kế toán không tự điền ngày; nhật ký đủ |
| Khối lượng lớn, đụng I-0 nhiều lần | Cao | Chia PR nhỏ như bảng §5; mỗi PR có T liên quan |
| Kế toán (repo khác) chưa bật `sync/inbound` | Thấp | Bước 1 dùng `POST /m/pos/orders` đã có |

---

## 7. Đã chốt 23/12

| # | Câu | Anh Hoàng chốt | Ảnh hưởng kế hoạch |
|---|---|---|---|
| Q10 | Đảo D1/D2/D17 | POS (WordPress) ghi gốc chứng từ bán trong `local_ledger`; kế toán nhận qua outbox, vẫn là nơi duy nhất ghi sổ cái. **Anh Hoàng ký ADR**, báo anh Hoàng Anh trước G5. G1–G4 làm ngay | ADR G0 đã ký 23/12/2026 (Võ Hoàng), đã báo anh Hoàng Anh qua PR; G5 làm sau khi chốt các câu mở của G5 |
| Q1 | Shop chưa nối kế toán | Site **chưa từng** nối kế toán thì không cho bán. Làm bằng công tắc theo site "Bắt buộc nối kế toán mới cho bán", mặc định bật cho TGS; tắt thì vẫn bán bằng dữ liệu tsm (giữ P-0, app máy tính sau này). Site **đã nối** mà kế toán sập/bị hack/mất mạng **vẫn phải bán**. **Bổ sung 23/12/2026:** "đã nối" = dấu "đã từng nối kế toán" lưu ở POS; tắt plugin cầu nối / mất cấu hình không chặn bán, shop xuống bán dự phòng (P-0) — đang làm ở nhánh `feat/pos-ban-bo-msw-sec09` | G9b, T8 |
| Q2 | Ai cấp số | WP cấp số đơn POS, dải theo máy. POS/WP sập thì kế toán lập **BH10 (Bán lẻ) có sẵn**, số `BH` + yyMM + 6 số theo cửa hàng — **sửa 23/12/2026 theo góp ý anh Hoàng: dùng BH10 có sẵn**, không làm màn bán mới ở open-ketoan, bỏ dãy `KT`. POS có lại thì kéo về `local_ledger` (khoá `pg:<id>`, nguồn `ketoan`, idempotent), trừ tồn, không đẩy ngược; đối soát hằng đêm báo thiếu/lệch. Trả hàng chéo: đơn POS trả lúc WP sập thì chờ POS lên lại trả ở POS (**chốt 23/12/2026**); hàng BH10 khách mang ra quầy trả thì sang kế toán lập BH11, POS không code mới (**chốt 23/12/2026**); BH10 lúc WP sập được để Chưa thu tiền, nợ ở kế toán TK 131, ngoại lệ luật "không nợ, không dư" (**chốt 23/12/2026**) — §4.3 C1, C2 | §4.3, G6b, T6 |
| Q4 | Hoá đơn khi mất internet | Có mạng: phát hành ngay. Mất mạng: xếp hàng; có lại trong ngày thì tự phát hành giữ ngày bán; hết ngày vẫn mất thì chuyển kế toán, kế toán phát hành tay có lý do. Ngày lập: mặc định = ngày bán, cấu hình được (chốt 02/01/2027, chờ kế toán trưởng xác nhận) | §4.3, G9c, T7 |
| Q3 | Khuyến mãi | Định nghĩa kéo về WP, engine TS tính tại máy, WP kiểm lại (khớp D14). **Chốt thêm 25/12/2026 (anh Hoàng):** engine chép luật Core (không dùng engine cũ chép từ tgs_selling_policy); chương trình đã kéo về chạy tới ngày kết thúc kể cả khi kế toán sập, xoá/sửa ở kế toán có hiệu lực ở lần kéo thành công kế tiếp; nhận thẳng chương trình mới/sửa (chỉ kiểm khuôn + ghi nhật ký); WP giữ sổ hạn mức tổng + từng shop, hết hạn mức thì tặng/giảm tới phần còn lại | G4, G7 |
| Q5 | Thuế | Kế toán là nguồn; xử lý 449 mã lệch rồi bật đồng bộ thuế có cổng kiểm | G4 |
| Q6 | Voucher, điểm | Chỉ dùng khi kế toán trả lời được; điểm vẫn được cộng khi đơn tới kế toán. **Báo Khánh** (chủ module) | G10 |
| Q7 | Khách | Tạo ở WP (mã = SĐT), đẩy kế toán qua outbox, kế toán gộp theo SĐT | G8 |
| Q8 | Luật kiểm đơn ở WP | PHP chép từ `pos-core` TS, bộ ~1.000 giỏ mẫu chạy cả hai, lệch 1 đồng là đỏ | §4.4, G5, TG |
| Q9 | Công nghệ app máy tính | Chốt ở G11 | G11 |
| Q12 | Hoàn / đổi, QR, ghi nợ ở shop `local` khi kế toán sập | **Chốt 25/12/2026 (anh Hoàng):** chạy song song G7 phần khách + QR; QR giữ như hiện nay (chưa thấy sao kê thì không đánh dấu đã thu); hoàn / đổi chép luật kế toán sang WP, người duyệt trả quá hạn theo vai trò do quản trị mạng gán (có nhật ký); ghi nợ theo công tắc BH17 đã kéo về | G8 |
| Q13 | Nhiều kho ở shop `local` | <!-- [2026-12-26 Võ Hoàng] Q13 — nhiều kho, chốt anh Hoàng 26/12/2026 (đóng góp) --> **Chốt 26/12/2026 (anh Hoàng):** shop nay một kho, chi nhánh mới nhiều kho (kho bán mặc định, kho quà KKM, kho hàng lỗi KTL, có thể kho phụ). Kế toán đã tính tồn theo từng kho; WP shop `local` phải làm giống: tồn bán chỉ kho bán (dòng không ghi kho hoặc ghi đúng kho bán), quà chỉ kho KKM, KTL / kho phụ không bán. Shop một kho / chưa kéo kho bán / shop `ketoan`: cộng cả shop như cũ. Quay về = chuyển shop về `ketoan`. **Trạng thái 26/12:** (1) tồn + so tồn theo (kho, mã) khi ghi đơn — open-pos #285 (gộp); (2) cầu nối ghi kho dòng BH10 / BH11 / phiếu trả máy bán + kéo kho KTL từ `/m/pos/gift-warehouse` (đọc khoan dung) — open-ketoan-bridge #62 (gộp); (3) đơn kế toán chép về ghi kho bán trên dòng bán — open-pos #286 (gộp); (4) mở trả hàng lỗi ở shop `local` theo KTL đã kéo, bỏ bộ lọc tạm — open-pos #287 **để mở, chờ kế toán NT-BH-149** thêm trường KTL vào `/m/pos/gift-warehouse`. (5) hàng vào KKM / kho phụ ghi đúng kho (chốt 26/12): phiếu chuyển kho KHO01 **cùng chi nhánh** lập ở kế toán (hộp "Chuyển sang kho quà", thủ kho) được chép về sổ WP: đầu xuất ở kho xuất, đầu nhận ở kho nhập theo SL thực nhận, entity `ketoan_transfer`, đọc bằng phiên thu ngân `kho:transfer-read`. Kéo khi máy bán đọc tồn (chờ ≤ 3 giây, giãn 15 giây), mỗi giờ, và đêm — open-ketoan-bridge #63 (gộp). Tồn chuyển kho liên chi nhánh (tsm) tính theo kho từng đầu, kho bán / kho quà — open-pos #289 (gộp). Phiếu nhập mua / trả khách / điều chỉnh lập ở WP (tsm) đã ghi kho từ trước. Chép bù lịch sử: `wp tgs-acc kho-transfer-pull --shop=<id> [--from=] [--to=] [--apply]`, mặc định chạy thử, chạy lại không trùng, chưa chạy trên site thật. (6) <!-- [2026-12-26 Võ Hoàng] Q13 (6) — KHO01 giữa hai chi nhánh (đóng góp) --> KHO01 **giữa hai chi nhánh** (chốt 26/12): mỗi shop `local` chỉ ghi đầu của mình — chi nhánh xuất ghi đầu xuất (kho xuất) khi phiếu đã duyệt xuất (`shipped` / `receiving` / `received`), chi nhánh nhập ghi đầu nhận (kho nhập) theo SL thực nhận, nhận nhiều lần ghi đè; hàng đang đi đường không ở shop nào; shop kia `ketoan` thì tồn do kế toán trả. Biên bản "giao thiếu / quay về kho xuất" giảm đầu xuất, "mất / hao hụt" ròng 0; đang điều chỉnh giữ bản sao tới khi duyệt; huỷ / từ chối / bỏ nhận → xoá mềm; phiếu còn chờ nhận được nhớ để kéo lại dù đã quá cửa sổ 3 ngày. **Không trùng tsm**: chuyển kho mạng lập ở website đi kế toán thành chứng từ `btsoft:…:gt-*`, không vào bảng KHO01 — tsm đếm ở bảng chuyển kho mạng, KHO01 ở sổ. Đọc vẫn bằng phiên thu ngân `kho:transfer-read` (kế toán trả phiếu có shop ở đầu xuất hoặc nhập), không quyền mới — open-ketoan-bridge #65 (gộp). Shop local một kho cũng nhận (đổi tổng tồn); từ 26/12 máy bán mời kéo khi đọc tồn ở mọi shop local (một kho hay nhiều kho), giới hạn ≤ 3 giây / 15 giây / nghỉ 2 phút giữ nguyên — open-pos #292, bridge #66 (gộp). (7) <!-- [2026-12-30 Võ Hoàng] Q13 (7) — chứng từ kho kế toán lập về WP, NT-BH-150 (đóng góp) --> Chứng từ kho lập ở kế toán (chốt 26/12 + 30/12, NT-BH-150): phiếu nhập / xuất kho (`kho:nk:` / `kho:xk:`), kiểm kê (`erp:kk:`), xuất điều chỉnh (`xuat-dieu-chinh:`), mua hàng (`mh:`) chép về sổ WP đúng kho: dòng SL dương ghi phiếu nhập, SL âm ghi phiếu xuất, kho qua bảng phân kho đã kéo (mã trống = kho mặc định, mã lạ = không ghi kho + nhật ký), entity `ketoan_stock_doc`, sửa ghi đè tại chỗ, huỷ xoá mềm. Kéo (không dùng sự kiện, vì sự kiện sổ cái không mang dòng hàng) qua `GET /api/v1/purchase/stock-ledger/docs` bằng phiên thu ngân `mua-hang:stock-ledger-read` (vé thu ngân đã có quyền này, không thêm quyền mới) — open-ketoan #2965, open-ketoan-bridge #71 (gộp). Cùng nhịp với KHO01: đọc tồn ≤ 3 giây / 15 giây / nghỉ 2 phút; KHO01 vừa lỗi thì lượt đó không gọi thêm; kéo mỗi giờ và ban đêm. **Không trùng:** không chép `btsoft:` (chứng từ WP gửi lên), `erp:ck:` (KHO01, mục 5–6), bán (`phieu-ban:` / `pos:`). Chép bù: `wp tgs-acc kho-phieu-pull --shop=<id> [--from=] [--to=] [--apply]`, mặc định chạy thử, chưa chạy trên site thật. Không cần sửa open-pos (móc `tgs_pos_local_pull_stock_docs` có sẵn). <!-- [2026-12-30 Võ Hoàng] Q13 (8) — cân tồn đầu kỳ, ghép mã hàng mua, đối soát tồn theo mã × kho (đóng góp) --> (8) Chốt 30/12 (anh Hoàng): **cân tồn đầu kỳ** (`khoi-dau:can-ton`) **không bao giờ chép** về WP — WP giữ tồn của mình; kế toán có trả (phòng xa) cũng bỏ. **Ghép mã hàng mua** (`mua-hang.ghep-ma:`, phiếu điều chỉnh hai chiều: mã tạm −, mã mình + cùng kho): cầu nối xin thêm nguồn tuỳ chọn `ghep-ma` của sổ kho theo chứng từ (open-ketoan NT-BH-151); chỉ chép khi danh mục WP (`tgs_catalog_table('product')`) có **cả hai mã**, thiếu mã → không chép, ghi nhật ký + mục đối soát (tự xoá khi danh mục có mã và lượt sau chép được). Kế toán chưa có nguồn này (400) → kéo lại bốn nguồn như cũ, nghỉ xin 6 giờ. Ghép mã không gộp mặt hàng ở kế toán; gộp / đổi mã ở danh mục kế toán chỉ là khung nhìn báo cáo, không sinh dòng kho → không đếm hai lần. **Đối soát tồn WP ↔ kế toán theo mã × kho** hằng đêm (sau hai bộ kéo): sổ kho theo mặt hàng `GET /api/v1/purchase/stock-ledger` (cùng phiên `mua-hang:stock-ledger-read`), mỗi kho một lượt (shop một kho: cả chi nhánh); chỉ báo, không sửa sổ; xem / chạy tay `wp tgs-acc kho-ton-doi-soat --shop=<id> [--run] [--date=]` — open-ketoan-bridge #72 (gộp) | §4.4, G5, G8 |
| Q14 | Mất mạng ở máy (G9a) | <!-- [2026-12-26 Võ Hoàng] Q14 — G9a, làm theo đề xuất khi anh Hoàng vắng (đóng góp) --> **Đã chốt 27/12/2026 (anh Hoàng), theo đề xuất đã làm 26/12/2026:** (1) bill đã in lúc mất mạng: WP **không từ chối** vì lệch giá / mất quyền giảm tay / KM đổi bản / vượt hạn mức (vẫn trừ, cho vượt) / thiếu tồn (cờ quá tồn) — nhận đơn, `pending_approval` + lý do PRICE_MISMATCH, MANUAL_PROMO_NO_RIGHT, PROMO_VERSION_STALE, PROMO_MISMATCH, PROMO_QUOTA, STOCK_SHORT, CODE_REISSUED (giống kế toán); lỗi dữ liệu (tiền đưa thiếu khi không lệch giá, voucher, mã lạ) vẫn 422; giờ bán ở tương lai > 10 phút → 400; (2) số đã in giữ nếu dải của máy còn hạn **tại giờ bán**, không thì cấp số mới; (3) **hết dải lúc mất mạng → chặn bán, không in mã tạm DP** (§4.3 và UAT T3.4 đã sửa theo; shop `ketoan` vẫn DP); (4) bản khởi động / danh mục / KM lưu máy dùng tối đa **7 ngày** (bằng hạn dải số), dải báo "dữ liệu cũ từ <ngày>", quá hạn không bán; (5) mất mạng chỉ tiền mặt trả đủ; QR / nhiều hình thức / ghi nợ / voucher / điểm / đổi / hoàn chặn; (6) nhớ tối đa 500 khách đã tra trên máy; (7) vỏ trang lưu bằng service worker chỉ ở shop `local`, shop `ketoan` không đăng ký. (8) **chặn lạm dụng dấu bán mất mạng** (chốt 27/12/2026): WP ghi nhịp kết nối từng máy (ô 30 giây, mỗi lần gọi WP thành công; gửi bù đơn mất mạng không tính); đơn mang `offlineCreatedAt` = T chỉ được nới kiểm + chờ duyệt khi máy đã có dải trước T, T không quá 7 ngày, không ở tương lai > 10 phút, và máy không gọi WP trong [T − 2 phút, T + 2 phút]; không đạt → kiểm chặt như đơn có mạng (lệch → 422), ghi `offline_flags`, đối soát báo `offline_flag_rejected` — open-pos #301. (31/12, sau UAT) Đơn không đạt mà vẫn khớp nên WP nhận như đơn có mạng → mã báo tin `offline_flag_ignored` (không làm đối soát hỏng); `offline_flag_rejected` chỉ còn đơn bị từ chối 422. Quay về = chuyển shop về `ketoan` | G9a, T3 |
| Q11 | Thử ở đâu | Không có shop thử: thử local/UAT rồi chạy thật. Bù: công tắc `ketoan`/`local` theo shop, đối soát hằng đêm từ ngày đầu, UAT §9 | §5, §9 |

**Việc báo / hỏi còn treo**

- [x] Anh Hoàng ký ADR G0 — đã ký 23/12/2026.
- [x] Gửi anh Hoàng Anh (chủ lõi) tin báo, trước G5 — đã báo chủ lõi Hoàng Anh qua PR ngày 23/12/2026 (nội dung theo ADR G0 §9).
- [ ] Báo Khánh: voucher/điểm giữ ở kế toán, chỉ dùng khi kế toán trả lời được; cần cộng điểm cho đơn tới muộn (đơn bán lúc kế toán sập, đơn `offlineCreatedAt`) và không cộng trùng khi gửi lại.
- [ ] Hỏi kế toán trưởng: ngày lập hoá đơn khi phát hành sang ngày sau.
- [x] Anh Hoàng xác nhận Q14 (G9a) — đã chốt 27/12/2026 theo đề xuất, thêm ý 8 chặn lạm dụng dấu bán mất mạng.
- [x] ~~Hỏi chủ repo open-ketoan: dãy `KT` + màn bán thay~~ — bỏ 23/12/2026 theo góp ý anh Hoàng: dùng BH10 có sẵn (§4.3, §10 điểm 5).
- [x] C1 (i) đơn POS trả lúc WP sập: chờ POS lên lại, trả ở POS — anh Hoàng chốt 23/12/2026.
- [x] C1 (ii) hàng BH10 trả ở quầy: sang kế toán lập BH11, POS không code mới — anh Hoàng chốt 23/12/2026.
- [x] C2 BH10 lúc WP sập được để Chưa thu tiền (nợ ở kế toán TK 131), ngoại lệ "không nợ, không dư" — anh Hoàng chốt 23/12/2026.
- [x] Shop đã nối = dấu "đã từng nối kế toán" lưu ở POS; tắt cầu nối không chặn bán, xuống bán dự phòng (P-0) — anh Hoàng chốt 23/12/2026; làm ở nhánh `feat/pos-ban-bo-msw-sec09`.
- [ ] Kiểm khi làm G6b: khoá API cầu nối có `phieu-ban:read` chưa; `GET /docs/:id` có số bản sổ không (UNKNOWN).
- [ ] Đếm lại số mã lệch thuế (449 theo bridge, D19 ghi 1.021). **G4a 23/12 (đã làm phần đọc được):** hai số khác ảnh chụp WP + khác phạm vi, không so được; 1.021 mã D19 nay đã sửa bên WP; lệch so với kế toán thật = UNKNOWN (Docker tắt), cận dưới 341 mã WP chưa khai (mã mới bridge kéo về khi `SYNC_TAX` tắt). Đếm chuẩn bằng `wp tgs-acc tax-diff` khi bật kế toán — open-ketoan-bridge `docs/G4A-CONG-KIEM-DU-LIEU-CHU.md` (nhánh `feat/g4a-cong-kiem-du-lieu-chu`, chưa đẩy).

---

## 8. Không làm trong kế hoạch này

- Không bỏ kế toán, không chuyển việc định khoản/sổ cái sang POS.
- Không đổi màn bán, nút hay luồng thao tác của thu ngân, ngoài câu báo trạng thái (mất kết nối, hoá đơn gửi sau, voucher/điểm tạm không dùng được).
- Không làm lại phiếu kho, chuyển kho, đăng ký max (để sau khi đường bán độc lập xong).
- Không thêm phụ thuộc cứng mới vào tsm hay bridge (mọi lời gọi có đường lùi `class_exists` / bảng mạng).
- Không chép voucher/điểm về WP.

---

## 9. Danh sách UAT trước khi chạy thật

Chạy trên máy local và UAT, bản gộp dev mới nhất, dựng `build:hybrid`. Mỗi dòng ghi: người chạy, ngày, kết quả, bằng chứng (ảnh màn hình, mã đơn, dòng SQL). **Một dòng đỏ là không chạy thật.**

**Dữ liệu mẫu dùng chung**

| Thứ | Giá trị |
|---|---|
| Chi nhánh | `CN01`, máy `Q1` và `Q2` |
| Hàng | `SUA400` sữa hộp 400g, giá niêm yết 216.000đ (đã gồm thuế 8 %), tồn 20 hộp; `BINH01` bình nước (quà), tồn 5 |
| Giỏ chuẩn | 3 × `SUA400` = 648.000đ; thuế tách ngược 48.000đ, trước thuế 600.000đ |
| Khuyến mãi | "Mua 2 `SUA400` tặng 1 `BINH01`" đang chạy ở BH18 |
| Khách | Mới: `0912345678`; cũ: `0987654321` có 500 điểm, voucher `VC50K` 50.000đ |
| Dải số POS | WP cấp cho `Q1`: số thứ 201–250 của dãy POS CN01; cho `Q2`: 251–300. Viết tắt `P201` = số thứ 201 (định dạng thật theo `codeFormat` của POS) |
| Số kế toán bán lúc WP sập | Phiếu BH10 của CN01, số `BH2612000001…` (dãy BH sẵn có của kế toán) |

**T1 — Tắt kế toán vẫn bán**

- [ ] 1.1 Chặn kế toán trong `hosts`, F5 đầu ngày: màn bán mở, có danh mục, giá `SUA400` = 216.000đ.
- [ ] 1.2 Bán giỏ chuẩn tiền mặt 648.000đ: bill số `P201`, có quà `BINH01` (KM tính tại máy), tồn `SUA400` còn 17, `BINH01` còn 4.
- [ ] 1.3 Bán chuyển khoản QR và nhiều hình thức: ghi `local_ledger`, outbox có dòng `pending`.
- [ ] 1.4 Hoàn 1 hộp của đơn 1.2, **trả kèm quà theo luật Core** (hoàn hàng mua thì quà `BINH01` đi kèm cũng trả về): phiếu hoàn ghi WP, tồn `SUA400` lên **14** (sau 1.2 + các đơn 1.3, cộng 1 hộp hoàn). <!-- [2026-12-31 Võ Hoàng] sửa theo diễn tập 30/12: hoàn CN01.BW00001 216.000đ, tồn 14 (bản cũ ghi 18 là quên các đơn 1.3 và quà) (đóng góp) -->
- [ ] 1.5 Tạo khách mới `0912345678` lúc kế toán tắt: tạo được, mã = SĐT.
- [ ] 1.6 Khách `0987654321` đưa `VC50K` hoặc đổi 200 điểm (kế toán đang tắt): bị chặn, câu báo "Voucher / điểm cần kết nối kế toán", đơn vẫn bán được không voucher. (G10: kế toán bật thì dùng được.)
- [ ] 1.7 Chốt ca được; số tiền ca = tổng đơn tiền mặt.

**T2 — Kế toán trả dữ liệu sai / bị chiếm quyền**

- [ ] 2.1 Bridge trả giá `SUA400` = 0: giữ 216.000đ, có cảnh báo, hàng "chờ duyệt".
- [ ] 2.2 Giá ×100 (21.600.000đ): như 2.1.
- [ ] 2.3 Thuế 37 %: không nhận, giữ 8 %.
- [ ] 2.4 Danh mục rỗng / JSON hỏng: giữ bản cũ, máy bán vẫn bán.
- [ ] 2.5 Gửi `pos.order.cancelled` giả cho `P201`: phiếu không bị xoá, có nhật ký cảnh báo.
- [ ] 2.6 Kế toán gửi phiếu BH10 `BH2612000099` mang ngày ngoài khoảng POS sập: vào "chờ xem", chưa trừ tồn.
- [ ] 2.7 Kế toán gửi sự kiện mang số đơn POS `P210`: không ghi đè chứng từ POS, có nhật ký cảnh báo.

**T3 — Mất mạng hoàn toàn ở máy**

- [ ] 3.1 Rút mạng `Q1`, bán 5 đơn tiền mặt: bill số `P202–P206`.
- [ ] 3.2 Đóng trình duyệt, mở lại: 5 đơn còn trong hàng đợi.
- [ ] 3.3 Cắm mạng: 5 đơn lên WP, đúng id, không trùng; `Q2` bán cùng lúc không trùng số với `Q1`.
- [ ] 3.4 Hết dải khi mất mạng (shop `local`, Q14 chốt 27/12/2026): máy báo rõ, không bán tiếp, không in mã tạm `DP…`; có mạng lại xin thêm số rồi bán.
- [ ] 3.5 Dấu bán mất mạng giả: máy đang nối WP mà gửi đơn mang `offlineCreatedAt` lệch giá → WP từ chối như đơn có mạng, đối soát báo `offline_flag_rejected` (Q14 ý 8); đơn dấu giả mà khớp → WP nhận, đối soát chỉ báo tin `offline_flag_ignored`, vẫn ok.

**T4 — Đối soát khi có lại**

- [ ] 4.1 Bật kế toán sau T1/T3: outbox về 0 `pending` trong thời hạn đặt.
- [ ] 4.2 `reconcile-pos.mjs` mã thoát 0; đơn lệch giá/tồn có `pending_approval` kèm lý do.
- [ ] 4.3 Đối soát hằng đêm chạy tự động, ra báo cáo, cố ý xoá 1 đơn ở kế toán thì báo thiếu.
- [ ] 4.4 Khách `0912345678` sang kế toán, không trùng đối tác; sửa tên ở kế toán thì kéo về đúng.
- [ ] 4.5 Điểm của đơn 1.2 (khách cũ) được cộng sau khi đơn tới kế toán, gửi lại không cộng hai lần.

**T5 — Trùng / gửi lại**

- [ ] 5.1 Bấm "Thanh toán" hai lần: một đơn, một số.
- [ ] 5.2 Cắt phản hồi sau khi WP ghi: gửi lại cùng key ra cùng đơn.
- [ ] 5.3 Gửi phiên bản 2 rồi phiên bản 1: bản 2 giữ nguyên.

**T6 — Kế toán bán bằng BH10 khi POS/WordPress sập**

- [ ] 6.1 Tắt WP. Kế toán lập 2 phiếu BH10 Bán lẻ, khách lẻ, thu tiền mặt đủ, cho CN01: `BH2612000001` (2 × `SUA400` = 432.000đ), `BH2612000002` (1 × `SUA400`). Duyệt.
- [ ] 6.2 Bật WP: bộ kéo ghi 2 đơn vào `local_ledger`, `origin = ketoan`, tồn `SUA400` giảm 3.
- [ ] 6.3 Chạy bộ kéo lần hai: không thêm chứng từ, tồn không đổi.
- [ ] 6.4 Kế toán bán quá tồn (tồn WP còn 1, phiếu BH10 2 hộp): vẫn ghi, cờ "quá tồn do kế toán bán".
- [ ] 6.5 POS bán tiếp sau khi kéo: số vẫn là số POS nối dải (`P207…`), không đụng số `BH…`.
- [ ] 6.6 Đối soát hằng đêm: đủ cả đơn POS và phiếu BH10 ở hai phía.
- [ ] 6.7 WP tắt quá 10 lần thử lại của Core (sự kiện `dead`): bộ quét bù vẫn kéo đủ; phát lại sự kiện sau đó không sinh bản thứ hai.
- [ ] 6.8 Bản sao BH10 không vào outbox gửi kế toán; không vào ca / két / báo cáo POS.
- [ ] 6.9 Kế toán lập `BH2612000003` cho khách có mã, 1 × `SUA400`, để *Chưa thu tiền*: duyệt được, nợ 216.000đ ở kế toán (TK 131). Kéo về WP: bản sao có phiếu thu 0đ, ca / két POS không có khoản nợ hay chênh nào, chốt ca không lệch.
- [ ] 6.10 Khách mang hàng của `BH2612000001` ra quầy trả 1 hộp: POS không có đường trả cho số `BH…`; kế toán lập BH11 `TL…` nối phiếu gốc, duyệt; bản sao phiếu trả về WP gắn đúng phiếu gốc, tồn `SUA400` cộng 1.

**T7 — Hàng chờ hoá đơn điện tử**

- [ ] 7.1 Có internet: đơn giỏ chuẩn phát hành ngay, in mã tra cứu (như hôm nay).
- [ ] 7.2 Ngắt internet 10:00, bán đơn khách lẻ 648.000đ: bill in "Hoá đơn sẽ phát hành sau", hoá đơn ở hàng chờ.
- [ ] 7.3 Có mạng 15:00 cùng ngày: tự phát hành, ngày bán giữ nguyên, nhật ký ghi giờ bán + giờ phát hành + lý do.
- [ ] 7.4 Ngắt internet 21:00 đến sáng hôm sau: qua mốc cuối ngày, hoá đơn chuyển "Hàng chờ hoá đơn — kế toán", không tự phát hành.
- [ ] 7.5 Kế toán phát hành tay không ghi lý do: bị chặn. Có lý do: phát hành được, nhật ký đủ người/giờ/lý do.
- [ ] 7.6 Máy mất mạng qua đêm, gửi bù sáng hôm sau: đơn ngày trước vào thẳng hàng chờ kế toán.
- [ ] 7.7 Kế toán sập nhưng còn internet: vẫn phát hành ngay (cài đặt Viettel dùng bản đệm).

**T8 — Công tắc bắt buộc nối kế toán**

- [ ] 8.1 Site mới chưa từng nối, công tắc bật: `/pos/` hiện "Cửa hàng chưa nối phần mềm kế toán", không bán được.
- [ ] 8.2 Nối kế toán, kéo danh mục xong: dấu `tgs_pos_ketoan_linked_at` có giá trị, bán được.
- [ ] 8.3 Tắt kế toán (hoặc giả lập bị hack, trả 500 / dữ liệu rác): vẫn bán, dấu không mất.
- [ ] 8.4 Tắt công tắc trên site chưa nối: bán bằng dữ liệu tsm nhập tay.
- [ ] 8.5 Kế toán gửi lệnh xoá dấu: không có đường nào làm được.
- [ ] 8.6 Site đã có dấu, tắt plugin cầu nối (hoặc xoá cấu hình cầu nối): `/pos/` không chặn, bán dự phòng (P-0); bật lại cầu nối thì về bán bình thường.

**TG — Bộ 1.000 giỏ mẫu**

- [ ] Chạy TS và PHP trên cùng 1.000 giỏ (có KM, quà, giảm tay, đổi ĐVT, thuế 0/5/8/10/KCT, làm tròn): 0 giỏ lệch.

**Quay về**

- [ ] Chuyển `CN01` từ `local` về `ketoan` giữa ngày: màn bán đi đường cũ ngay, chứng từ `local` đã ghi vẫn sang kế toán, không trùng số.

---

## 10. Điểm vênh với luật hiện có (anh Hoàng cần biết)

1. **Hoá đơn "phát hành ngay tại quầy, không điền sau / không hoãn" (01/12).** Q4 tạo ngoại lệ khi mất internet. ADR G0 ghi rõ đây là ngoại lệ có ghi lại; luật 01/12 cần thêm câu ngoại lệ sau khi kế toán trưởng trả lời về ngày lập.
2. **D14 "cùng một code TS chạy ở máy và ở server".** Q8 cho WP kiểm lại bằng PHP, tức là hai bản code. Bộ 1.000 giỏ mẫu là cách giữ khớp; ADR G0 ghi D14 được sửa phần "server".
3. **"Mọi cài đặt ở open-ketoan, website chỉ đọc" (25/11).** Công tắc "Bắt buộc nối kế toán" và `tgs_pos_source_mode` phải nằm ở WP (vì chúng dùng đúng lúc không có hoặc mất kế toán). Đề xuất ghi ngoại lệ: hai công tắc vận hành này ở WP, chỉ quản trị mạng đổi.
4. **P-0 ý 4 "POS tự đứng, không có kế toán thì nhập tay tsm".** Q1 mặc định chặn site chưa từng nối. Không trái P-0 vì tắt công tắc là về đúng P-0, nhưng TGS mặc định chặn. Hiện trạng trái P-0: tắt plugin cầu nối / mất cấu hình thì POS coi là "chưa nối" và chặn bán; sửa (chốt 23/12/2026) bằng dấu "đã từng nối" lưu ở POS, tắt cầu nối thì xuống bán dự phòng — nhánh `feat/pos-ban-bo-msw-sec09`.
5. **~~Kế toán bán thay cần màn bán ở kế toán~~ — đã gỡ 23/12/2026 theo góp ý anh Hoàng: dùng BH10 có sẵn.** open-ketoan đã có BH10 (phiếu bán nhập tay, có Loại bán = Bán lẻ, khách lẻ, thu tiền ngay), số `BH` + yyMM + 6 số theo cửa hàng, vốn tách khỏi số đơn POS; phiếu duyệt đã tự về `local_ledger` qua sự kiện + cầu nối. Không cần màn mới, không cần dãy `KT`, không việc ở repo open-ketoan. Còn vênh nhỏ: hướng dẫn ghi "bán lẻ tại quầy đi máy bán POS" (cần câu ngoại lệ lúc WP sập), C1 và C2 ở §4.3 đã chốt 23/12/2026 (đơn POS trả lúc WP sập: chờ POS lên lại trả ở POS; hàng BH10 trả: sang kế toán BH11; BH10 được ghi nợ ở kế toán).
6. **D2 / Q17 cũ (khách thuộc kế toán).** Q7 đổi sang tạo ở WP. ADR G0 ghi đè.
7. **Số mã lệch thuế:** bridge ghi 449, D19 (30/10) ghi 1.021. Cần đếm lại trước G4. *(G4a 23/12: xem mục kiểm ở trên; điều kiện bật `SYNC_TAX` là `wp tgs-acc tax-diff` báo LỆCH 0.)*
8. **D8/D21 "chuyển cả mạng cùng lúc".** Q11 không shop thử, khớp tinh thần; nhưng kế hoạch giữ công tắc theo shop để quay về từng shop.
9. **"POS không nợ, không dư" (29/11, luật TGS).** Chốt 23/12/2026: BH10 kế toán lập lúc WP/POS sập được để *Chưa thu tiền* như bán buôn — ngoại lệ vì phiếu do kế toán lập, không phải POS. Nợ ở kế toán (TK 131); bản sao về WP không tạo nợ trong ca / két POS.
