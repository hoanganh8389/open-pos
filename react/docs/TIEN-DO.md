# Tiến độ chuyển POS sang React

Ghi theo thứ tự thời gian, mục mới ở cuối. Mỗi mục: làm được gì, kiểm được gì, còn gì dở.
Kế hoạch gốc: `tgs_pos/docs/ke-hoach-react-api/` (bắt đầu từ `00-README.md`).

## Tồn đọng hiện tại

Cập nhật mỗi lần ghi tiến độ. Xong việc nào thì gạch khỏi đây và ghi vào nhật ký bên dưới.

| # | Việc | Ghi chú |
|---|---|---|
| 1 | Push: `tgs_pos_react` (tới `60a541f`; lần push đầu chạy CI mới), `tgs_pos` nhánh `react` (tới `249f450`), `tgs_selling_policy` nhánh `react` (tới `ac310d5`), `tgs_loyalty_points` `d098bc1`, `tgs_shop_management` `d4a327b2` | Người dùng tự push |
| 5 | Giá theo bảng giá website (nguồn POS hiện tại dùng) | Đã có giá niêm yết + barcode thật từ dump `wp_global_product_name` (29/10). Còn thiếu: giá riêng từng shop (bảng giá website), ĐVT quy đổi, lô / HSD — không có trong dump, không có DB shop. Lô / HSD có dữ liệu thì làm luôn quét lô khi bán + **chọn lô quà** (gộp từ #18) |
| 9 | Báo bên kế toán lỗi con trỏ `feed/products` (cắt micro giây → lặp mãi) | Đã gom vào docs 18 §1 — chờ người dùng gửi |
| 11 | Việc phía WP cho chế độ dự phòng (docs 16 §7): bản sao danh mục + phiếu kho, khoá màn sửa danh mục, job phát lại phía server | `fallback-orders` xong 09/11; máy bán tự phát lại khi sống lại. Còn 3 việc kia |
| 12 | Gửi bên kế toán docs 17 (ánh xạ đơn bán → chứng từ), chờ trả lời 6 câu ở §6 | Câu hỏi gom vào docs 18 §6 — chờ người dùng gửi |
| 13 | Hợp đồng POS thiếu `taxCode` (KCT khác 0%): thêm vào `Product` khi kế toán xác nhận (docs 17 §6 câu 2) | |
| 14 | Mở thử POS React trên WP local: shop1 chưa có trang `pos`, hosts chưa có `shop1.thegioisua.local` | Các bước ở README mục "Chạy trong WordPress". **Lưu ý 04/11:** blog 2 trên LocalWP đang có `tgs_pos_engine = react` (từ trước) → hàng rào ghi đang chặn POS cũ ghi phiếu bán ở blog 2; muốn bán thử POS cũ ở đó thì tắt cờ ở Quản trị mạng |
| 15 | Đặt `TGS_POS_SSO_SECRET` (chung với server POS) trên WP thật trước khi nối API thật | Thiếu thì vé ký bằng `wp_salt`, server thật sẽ từ chối |
| 16 | Chạy lại spike thuế trên **đơn thật** (1.000 đơn, kế hoạch gốc) + so với phần JS trình duyệt của POS cũ | Cần DB shop; mẫu hiện tại so với `TGS_POS_Money` |
| 6 | 64 lỗi lint có sẵn trong code JS cũ của prototype (`npm run lint:all`) | Sửa dần khi làm lại từng màn |
| 19 | Gửi phòng kế toán `docs/CAU-HOI-KE-TOAN-GON.md` (bản gọn, 22 câu A–H; bản đầy đủ `CAU-HOI-KE-TOAN-BANHANG-CTKM.md`) | Chờ người dùng gửi; trả lời về thì cập nhật `YEU-CAU-BANHANG-CTKM.md` |
| 22 | Đổi hàng / hoàn shop khác: code xong 09/11 theo đề xuất G2 (ghi ở shop nhận trả) và luật "quà phải trả kèm" | Còn chờ: duyệt G2; G1 (nếu sau này cho giữ quà thì trừ theo giá nào); module `pos` thật làm `POST /pos/exchanges` trong một giao dịch |
| 23 | Màn sửa phiếu của `tgs_shop_management`, tách KM của Viettel: shop đã bật React bị hàng rào chặn, cần chuyển sang API hoặc tắt (docs 08 §6 mục 4) | Phía WP |
| 25 | Bill Z nhận theo đuôi SKU "Z": kế toán bỏ mã ký tự, chuyển sang cờ sản phẩm khi có quy chế mã hàng mới | Chờ chị Hoa gửi quy chế mã hàng (§1d K1) |
| 26 | Bộ dựng bản sao phiếu **hoàn** (`returnToMirror`) + bài so khớp với đơn POS cũ thật | Bộ dựng đơn bán (PHP `TGS_POS_Order_Mapper`) xong 09/11. Module `pos` bên tgs-ketoan chưa có; cần dump DB shop có đơn POS cũ |
| 27 | Đặt `TGS_POS_API_URL` (gốc API module pos, tuyệt đối) trên WP thật cho cổng QR báo đơn đã trả | Thiếu thì tiền về vẫn ghi ở TTCK, báo module pos nằm hàng đợi |
| 28 | Chính sách theo PHASE-031: kế toán trưởng xác nhận bảng reasonCode (`docs/POLICY-REGISTRY-TGS.md` §3; quà kèm mua đã chốt 09/11 = `XTA1.4` như Core); S031-16 theo kế hoạch `docs/chinh-sach-ban/` (repo này) | Phần code TGS xong 07/11 (nhánh `policy-registry`, `policy-refs`) |
| 24 | Bridge kế toán: lớp chặn thứ hai (bỏ qua dòng `local_ledger_source_id LIKE 'pg:%'` khi script ghi lại) | Plugin của người khác — báo người giữ `tgs_accounting_bridge` |
| 7 | Gửi bên kế toán việc cần bên đó làm cho D13 = K: nạp giá / barcode / ĐVT quy đổi / lô, tồn tức thời tách khỏi định khoản, sửa con trỏ `feed` | **Gửi `tgs_pos/docs/ke-hoach-react-api/18-viec-can-ben-ke-toan-lam.md`** (gom #7, #9, #12) |

## Câu hỏi đang chờ bạn

Mọi câu đầy đủ nằm ở `tgs_pos/docs/ke-hoach-react-api/10-cau-hoi-mo.md` (tìm theo số Q). Ở đây chỉ gom lại cho khỏi phải nhớ. Trả lời câu nào thì nói "Qx: …" là đủ.

| Câu | Hỏi gì | Đang chặn việc gì |
|---|---|---|
| Q5-KT | **Phòng kế toán** trả lời 4 câu điểm thành viên (`tgs_pos/docs/ke-hoach-react-api/19-diem-thanh-vien-ke-toan.md` §7): 1 điểm = bao nhiêu tiền; điểm hết hạn sau bao lâu; trả hàng trừ lại điểm thế nào; định khoản phương án A (3387) hay B (335) | Định khoản điểm, hoàn hàng trừ điểm |
| KT-BH | Còn mở sau trả lời 05/11 (`docs/CAU-HOI-KE-TOAN-GON.md` mục "Trả lời của Hoàng"): **A2** dòng "khai nguồn chi phí" bị đánh Sai — sai ở đâu?; **G2** duyệt đề xuất ghi ở shop nhận trả; G1 trừ quà theo giá nào; E1 CTKM giá cố định so với bảng giá; khoản mục chương trình thành viên; C2 sàn, G4 bán buôn, H1 ngưỡng (để sau) | Hạch toán CTKM, đổi hàng (#22) |
| Q4 | Khối lượng chứng từ chờ duyệt ở ACC14 khi mọi đơn POS sinh chứng từ | Bên kế toán |
| Q6 | Kho tổng và phiếu nhập mua: ai giữ | Nhóm màn Kho |
| Q7 | Sổ thuế (`BOOK_MODE=tax`) | Bên kế toán |
| Q8 | Công cụ còn dính HTsoft | Dọn dẹp |
| Q10 | SPA trên domain shop gọi API thế nào (CORS / proxy) | Nối API thật |
| Q11 | Tenant và pháp nhân | Nối API thật |
| Q12 | Hạ tầng production PG / API | Nối API thật |
| Q13 | Quy tắc gộp khách khi nhập dữ liệu | Nhập dữ liệu khách sang kế toán |
| Q14 | Luật đang viết cứng có chuyển thành cấu hình không | — |
| Q19 | Đơn offline thiếu tồn lúc đồng bộ | Bán offline |
| Q20 | Số phiếu được nhảy số không | Dải số phiếu |
| Q21 | Khi nào tắt bản sao `local_ledger` | Sau chuyển đổi |

## Nhật ký

### 26/10 08:54 — Lập kế hoạch
- Khảo sát POS hiện tại (màn bán hàng, các màn quản lý, ~150 AJAX), repo kế toán, prototype `tgs_pos_react`.
- Viết bộ kế hoạch 00–13: kiến trúc, mô hình dữ liệu PG, hợp đồng API, frontend, tích hợp WP, migration, câu hỏi mở, kiểm thử, fake API.
- Commit `31b40ef` (repo `tgs_pos`).

### 27/10 14:21 — Dọn dump DB khỏi git
- Xoá `duanpos.sql`, `duanpos.csv` (dump DB thật, có `wp_users`) khỏi toàn bộ lịch sử `tgs_pos_react`, thêm `*.sql` vào `.gitignore`. Commit `2d9d0d9`, đã force push.
- **Kiểm:** `git rev-list --objects origin/main` không còn file dump.

### 27/10 14:35 — Sửa lại toàn bộ kế hoạch
- Cập nhật 02–13, thêm 14 (phụ lục cho bên cung cấp danh mục / tồn). Chốt thêm D17 (bản sao `local_ledger`), D18 (Tailwind 4 + shadcn/ui).
- Commit `8156376` (repo `tgs_pos`).

### 28/10 10:02 — Khung GĐ0'
- Nâng Tailwind 3 → 4 bằng công cụ chính thức (commit `5aaae7e`, chỉ đổi tên class trong code cũ).
- Commit `8b8717f`:
  - TypeScript (chạy chung với JS cũ), Vite `base /pos/`, router basename `/pos`.
  - shadcn/ui (Radix): button, input, label, dialog, badge, card, sonner, table, skeleton. Token màu / cỡ chữ ở `src/index.css`; ESLint chặn mã hex và `[..px]` trong code mới.
  - `packages/pos-core`: tiền VND, tổng giỏ, UUID v7, hash idempotency, mã lỗi, tìm không dấu.
  - `src/api`: client fetch (JWT, refresh khi 401, `X-Branch`, `X-Device-Id`, `Idempotency-Key`), `submitOrder` tự gửi lại cùng key, hooks TanStack Query.
  - `src/mocks` (MSW 3): auth, bootstrap + dải số phiếu, danh mục, tồn, tạo đơn có idempotency, giữ tồn QR, đơn offline, 9 kịch bản lỗi.
  - Trang thử `/pos/dev/api`; màn cũ giữ ở `/pos/`.
- **Kiểm:**
  - `npm run check` (typecheck + lint + test): 26/26 test qua (pos-core 13, hợp đồng tạo đơn 13).
  - Chạy trên Edge: chốt đơn ra `26001BT10000`, gửi lại cùng key → replay, `lost_response` → tự gửi lại lần 2, màn cũ hiện đủ, không lỗi console.
  - Bản build `VITE_API_MODE=real` không chứa MSW.

### 28/10 — Khảo sát dữ liệu kế toán (Docker `ketoan-db-1`, chỉ đọc)
- Tenant `tgs`: 20.988 sản phẩm (SKU, tên, ĐVT, nhóm hàng đủ; 20.485 mã có thuế, 503 mã chưa khai), 751 chi nhánh, 858 kho.
- **Chưa có:** bảng giá / giá (0 dòng), barcode (0), ĐVT quy đổi (13 dòng).
- **Tồn:** kế toán tính từ `inventory_movements`, chỉ ghi khi chứng từ đã định khoản; tenant `tgs` mới có 49 dòng (phiếu mua / điều chỉnh test), chưa có phiếu bán, chưa có tồn đầu. Tồn thật vẫn ở WP `local_ledger`.
- Module `catalog` kế toán đã có `feed/products`, `feed/prices`, bảng giá theo chi nhánh: hợp với hướng K của D13 cho danh mục / giá.

### 29/10 09:12 — Dữ liệu thật từ kế toán + thuế
- `scripts/export-fixtures.mjs`: lấy SKU, tên, ĐVT, nhóm hàng, thuế suất từ PG kế toán (tenant `tgs`, chỉ đọc qua `docker exec psql`); giá chưa thuế từ dump WP. Fixture: 7.486 mã (7.386 có giá, 100 quà), 727 mã hết hàng.
- Đối chiếu hai nguồn: 19.055 / 20.988 mã kế toán có trong dump WP. Giá WP × thuế kế toán ra đúng giá niêm yết (300.926 × 8% = 325.000đ) → **xác nhận giá WP là giá chưa thuế**, thuế suất kế toán đúng.
- `pos-core/tax.ts`: thuế tạm tính theo dòng, tổng giỏ gồm thuế, giá niêm yết. Luật làm tròn vẫn chờ spike 1.
- Fake tạo đơn trả tiền hàng / thuế / tổng; mã chưa khai thuế → `TAX_NOT_DECLARED`.
- Sửa lỗi: `resetDb()` dùng chung object fixture, test sửa sản phẩm làm bẩn test sau → sao chép mỗi lần reset.
- Commit `2b7d8c5`.
- **Kiểm:** `npm run check` 31/31 test qua (+3 thuế, +2 đơn: tổng gồm thuế, `TAX_NOT_DECLARED`).
- **Ghi chú:** 32 mã chưa khai thuế trong fixture đều là quà 0đ; mã có giá đều đã khai thuế.

### 29/10 09:16 — Màn bán hàng mới `/pos/sale`: bố cục + tìm sản phẩm
- `features/catalog`: tìm ngay trên catalog đã tải về máy: không dấu, không cần đúng thứ tự từ, theo SKU, barcode (nhiều mã cách `/`). Thứ tự: trùng mã → mã bắt đầu bằng chuỗi gõ → tên bắt đầu bằng từ đầu → tên chứa đủ từ.
- Ô tìm: ↑ ↓ chọn, Enter thêm vào giỏ, máy quét (gõ mã + Enter, không đợi gợi ý), mã không có → báo lỗi và bôi đen để lần quét sau ghi đè. Gợi ý hiện giá gồm thuế và tồn (hết hàng có nhãn đỏ).
- `SaleScreen`: thanh trên (số phiếu, ngày, ca, chi nhánh, thu ngân), bảng hàng (mã, tên, SL, ĐVT, đơn giá, thuế, thành tiền), cột phải (khách lẻ, tiền hàng, thuế GTGT, khách phải trả, nút Thanh toán F9 — chưa bật). F2 về ô tìm.
- Sửa fake: bootstrap trả lại dải số máy đang giữ, trước đây mỗi lần tải trang mất 20 số.
- Commit `bf8c7ad`.
- **Kiểm:**
  - `npm run check`: 38/38 test (+6 tìm kiếm, +1 bootstrap giữ dải số). Tìm trên 7.486 mã thật: dưới 50ms mỗi lần.
  - Edge (`/pos/sale`): danh mục sẵn sàng sau ~2,2 giây; "biomil plus" ra đúng 3 mã Biomil; ↓ + Enter chọn dòng 2; quét `100021001` hai lần → SL 2; mã `999999999` → báo không tìm thấy; F2 quay về ô tìm; tổng 902.778 + thuế 72.222 = **975.000đ** khớp giá niêm yết. Màn cũ `/pos/` vẫn chạy. Không lỗi console.
- **Còn dở:** dòng hàng mới giữ tạm trong state (chưa sửa SL / xoá / nhiều tab / lưu khi tải lại) → làm 30/10. Catalog chưa lưu IndexedDB, mỗi lần mở trang tải lại toàn bộ.

### 29/10 09:18 — Đối chiếu dữ liệu POS ↔ kế toán, dọn tồn đọng docs
- Viết `tgs_pos/docs/ke-hoach-react-api/15-doi-chieu-du-lieu-ke-toan.md`: từng trường POS cần ↔ cột kế toán ↔ số liệu thật. Kế toán đã có `catalog/feed/products|prices|meta` và cơ chế báo "danh mục vừa đổi" sang hệ thống bán hàng (hợp với SSE `catalog.version`). Thiếu: giá (bảng có, 0 dòng), barcode (0), ĐVT quy đổi (13 dòng), cờ dưới 24 tháng (0), lô / HSD, tồn tức thời, khuyến mãi.
- Ghi vào D13 (docs 10): tồn ở kế toán chỉ đổi khi chứng từ đã định khoản → chọn K thì kế toán phải có tồn tức thời. (Tồn đọng #4 xong.)
- Sửa docs 05: số migration theo repo kế toán mới (`0001`…`0027`). (Tồn đọng #3 xong.)
- Commit docs `6b70b2d` (repo `tgs_pos`), gồm cả 3 file sửa MSW 3 hôm 28/10. (Tồn đọng #2 xong.)

### 29/10 09:25 — Giỏ hàng nhiều tab hoá đơn, tự lưu (việc của 30/10, làm sớm)
- `features/cart/cartLogic.ts`: toàn hàm thuần.
  - Tab: mở / đóng / chuyển, tối đa 10, lấy số nhỏ nhất còn trống. Mỗi tab mang một id đơn (UUID v7) cố định.
  - Dòng hàng: cùng mã thì cộng dồn; SL phải > 0; giảm theo % (≤ 100) hoặc theo tiền; xoá dòng.
  - Xoá giỏ / thanh toán xong: làm trống tab **và đổi id đơn**, để lần bán sau không trùng id đơn cũ trên server.
  - Giữ key của lần thanh toán đang dở; bỏ tab quá 8 giờ, trừ tab đang dở thanh toán.
  - Đếm số lượng mã đang nằm ở các tab khác, để cảnh báo tồn.
- `core/db.ts` (Dexie) + `cartPersistence.ts`: nạp giỏ khi mở màn; gom thay đổi 300ms rồi chỉ ghi tab vừa đổi; xoá tab đã đóng / quá hạn khỏi DB. IndexedDB bị chặn thì vẫn bán được, có cảnh báo.
- Giao diện:
  - `InvoiceTabs`: đóng tab / xoá giỏ còn hàng thì hỏi lại bằng `ConfirmDialog` (shadcn alert-dialog).
  - `CartGrid`: sửa SL, CK %, CK đ ngay trong bảng; xoá dòng; cột tồn báo đỏ khi SL ở tab này + các tab khác vượt tồn.
  - `NumberCell`: ô số sửa tại chỗ (focus thì bôi đen, Enter / rời ô thì lưu, Esc thì huỷ).
- Sửa lỗi:
  - `NumberCell` lưu hai lần khi bấm Enter: giờ chỉ lưu ở `onBlur`.
  - Testing Library không tự dọn DOM giữa các test (Vitest không bật globals): thêm `cleanup` vào `src/test/setup.ts`.
- Commit `cac6fef`; thêm `src/shared` vào `npm run lint`.
- **Kiểm:**
  - `npm run check`: 61/61 test (+14 logic giỏ, +5 lưu IndexedDB chạy trên fake-indexeddb, +4 ô số).
  - Edge `/pos/sale`:
    - HĐ1: quét Biomil, sửa SL = 3 → 975.000; Kun giảm 10% → 12.600 (12.963 − 1.296 = 11.667 + thuế 933). Tổng **987.600đ** khớp.
    - HĐ2: Biomil 800g → 650.000.
    - **Tải lại trang: còn đủ 2 hoá đơn, đúng tab đang mở, đúng số liệu.**
    - Đóng HĐ1 → hộp xác nhận; Huỷ thì giữ, Đóng thì mất. Xoá giỏ → 0 dòng, tổng 0.
    - Không lỗi console.
- **Còn dở:** chọn khách (đang cố định "Khách lẻ"); catalog chưa lưu IndexedDB (tồn đọng #8); ghi chú hoá đơn / ghi chú dòng chưa có ô nhập.

### 29/10 09:29 — Hợp đồng API OpenAPI + contract test (việc của 30/10, làm sớm)
- `openapi/pos.yaml` (OpenAPI 3.1) cho 11 endpoint đã có fake: đổi vé / refresh, bootstrap, cấp dải số phiếu, snapshot / tìm / tra mã danh mục, tồn, tạo / xem / huỷ đơn. Có khuôn phản hồi + lỗi chung, header `Idempotency-Key`, `Idempotent-Replayed`.
- `npm run gen:api` sinh `src/api/schema.d.ts` (739 dòng); `types.ts` bỏ viết tay, chỉ đặt tên lại kiểu sinh ra. Typecheck qua ngay → kiểu cũ và đặc tả khớp nhau.
- Vướng: `openapi-typescript` 7 chỉ khai hỗ trợ TypeScript 5, dự án dùng TS 6 → chạy qua `npx` kèm `typescript@5`, không cài vào dự án.
- `src/api/contract.test.ts`: gọi từng endpoint của fake, kiểm phản hồi khớp đặc tả bằng Ajv (JSON Schema 2020-12), **cả phản hồi lỗi**:
  - Phiên: 200 / 401 / 422.
  - Danh mục: snapshot **toàn bộ 7.486 sản phẩm thật**, tìm, tra mã có / không có, tồn, nguồn A lỗi 503.
  - Đơn: tạo 201, replay, trùng id → 200, `IDEMPOTENCY_MISMATCH`, `PRICE_CHANGED`, xem 200 / 404, đơn QR, huỷ 200 / 409.
  - Kiểm `OrderDraft` client gửi đi; có test ngược bảo đảm dữ liệu sai bị bắt (tiền dạng chuỗi, tiền lẻ, thiếu trường, lỗi thiếu message).
- Commit `d0624cf`.
- **Kiểm:** `npm run check` 67/67 test (+6 contract).
- **Còn dở:** đặc tả mới phủ các endpoint đã có fake; endpoint mới (khách hàng, thanh toán QR, hoàn…) thêm vào khi làm.

### 29/10 09:39 — Chốt đơn tiền mặt, chống trùng đơn, xử lý mất mạng (việc của 31/10, làm sớm)
- `features/checkout/checkout.ts`:
  - Kiểm trước khi thanh toán: giỏ trống, mã chưa khai thuế, dưới mức tối thiểu, chưa mở ca.
  - Dựng `OrderDraft` từ tab, gợi ý mệnh giá khách đưa.
  - Phân loại lỗi: **rejected** (server từ chối rõ ràng) / **uncertain** (không biết đơn đã tạo chưa).
- `useCheckout`:
  - Mỗi lần bấm một `Idempotency-Key` mới. Key + nguyên đơn được lưu vào tab và **ghi ngay IndexedDB trước khi gửi**.
  - Thành công: làm trống tab (id đơn mới), bỏ số phiếu đã dùng, bù số mới, tải lại tồn.
  - Bị từ chối: mở khoá giỏ để sửa, báo rõ (ví dụ "Biomil Plus 1 400g còn 0").
  - Chưa rõ kết quả: giữ khoá, thanh "Gửi lại" dùng đúng key + đơn cũ, kể cả sau khi tải lại trang.
- Giao diện: `CashDialog` (F9, mệnh giá gợi ý, tiền thối / còn thiếu, Enter xác nhận); `ResultDialog` (số phiếu, tiền hàng / thuế / tổng, tiền thối, ghi rõ khi phải gửi nhiều lần). Tab đang dở thanh toán: không sửa hàng, không đóng được.
- **Lỗi tìm ra khi chạy thử trên trình duyệt và đã sửa:**
  1. Ghi IndexedDB gom 300ms → tải lại trang ngay sau khi bán xong thì thấy lại tab cũ đang khoá "chưa rõ đơn đã tạo". Chiều ngược lại còn nguy hiểm hơn: tắt trình duyệt trước khi key kịp ghi thì mất key để gửi lại. Sửa: `flushCart()` ghi ngay ở các bước thanh toán, và ghi thêm khi ẩn / đóng trang.
  2. Mất mạng lúc mở trang → đăng nhập lỗi → **trắng trang**. Sửa: đăng nhập lỗi vẫn hiện ứng dụng.
- `window.__mockApi`: đổi kịch bản lỗi khi đang chạy (giả "đang bán thì rớt mạng").
- Commit `1fb3d43`.
- **Kiểm:**
  - `npm run check`: 77/77 test (+7 logic thanh toán, +2 khoá tab, +1 ghi ngay).
  - Edge, 5 kịch bản:
    1. Bán thường: Biomil 800g, bấm mệnh giá 700.000 → phiếu `26001BT10000`, tổng 650.000, thối 50.000; giỏ trống, số phiếu chuyển sang `…10001`.
    2. Hết tồn: báo "Không đủ tồn… Biomil Plus 1 400g còn 0", giỏ sửa được lại.
    3. Đang bán thì rớt mạng: tự gửi lại 3 lần rồi báo "Chưa rõ đơn đã tạo hay chưa", ô SL bị khoá; **tải lại trang vẫn khoá**; bấm Gửi lại → chốt đơn thành công.
    4. Mất phản hồi lần đầu: tự gửi lại lần 2, nhận đúng đơn cũ, hộp kết quả ghi "Gửi 2 lần do mạng chập chờn — không tạo trùng".
    5. Mở trang khi đã mất mạng: ứng dụng vẫn hiện, giỏ đã lưu còn nguyên.
  - Không lỗi console.
- **Còn dở:**
  - Chọn khách theo SĐT (đang cố định khách lẻ).
  - Mất mạng thì ô tìm hàng kẹt "Đang tải danh mục…" vì catalog chưa lưu trên máy (tồn đọng #8).
  - Chưa in bill; `PRICE_CHANGED` mới tải lại danh mục, chưa tự cập nhật giá các dòng trong giỏ.

### 29/10 16:31 — Hoàn thiện mục "đồng bộ dữ liệu thật" của 29/10
- **Danh mục qua API kế toán thật:** đăng nhập `POST /api/v1/auth/login` (tài khoản seed trong `.env` của tgs-ketoan, đọc lúc chạy, không in ra), gọi `catalog/feed/products`, `feed/prices`, `feed/meta` → đều 200. `feed/prices` trả 0 dòng (kế toán chưa nạp bảng giá).
- **Phát hiện lỗi phía kế toán:** con trỏ `feed/products` cắt `updated_at` từ micro giây về mili giây → trang sau trả lại trang trước, kéo mãi không hết (script thử hết bộ nhớ sau 4 phút). Ghi nguyên nhân + cách sửa ở docs 15 §5. Script fixture tự phát hiện con trỏ đứng yên rồi đọc thẳng DB (chỉ đọc).
- **Giá + barcode thật:** không có DB shop, nên dùng bản sao lưu repo ngày 27/10 (còn `duanpos.sql`), trích **chỉ các cột sản phẩm** của `wp_global_product_name` theo tên cột (`scripts/extract-wp-products.mjs`, không lấy giá vốn), lưu `scripts/data/wp-products.json`. File dump trích ra đã xoá khỏi thư mục tạm; bản sao lưu gốc vẫn giữ như cũ.
  - 19.388 mã, 7.532 có giá, **7.001 có barcode** (trước đây barcode = SKU).
  - Kiểm chéo: giá trùng 100% với dữ liệu prototype; với cả 7.532 mã, giá × 8% = đúng cột giá sau thuế của WP.
- **Đổi cách tính giá cho đúng POS hiện tại:** đọc `tgs_pos/functions/class-tgs-pos-global-products.php` → POS bán theo **giá đã gồm thuế** (bảng giá website), giá chưa thuế tính ngược. Hợp đồng cũ (`price` = giá chưa thuế) làm 374 / 7.532 giá niêm yết không ra đúng được. Sửa:
  - `Product.price` = giá niêm yết gồm thuế;
  - `pos-core/tax.ts`: thuế tách ngược theo dòng, khách luôn trả đúng giá trên kệ;
  - cập nhật OpenAPI, fixture, giao diện, test.
- **Đối chiếu kế toán ↔ WP** (`scripts/data/doi-chieu-ketoan-wp.json`, docs 15 §6):
  - WP ghi 8% cho mọi mã có giá; kế toán khai khác ở **1.021 mã** (5%: 962, 10%: 58, 0%: 1) → thêm câu Q22 (docs 10);
  - 231 mã lệch ĐVT;
  - 6 mã WP có giá mà kế toán chưa có.
- Fixture mới: 7.626 mã (7.526 có giá, 100 quà), 6.044 mã barcode thật.
- Commit `59ec51a` (tgs_pos_react), `c636a0a` (tgs_pos docs).
- **Kiểm:**
  - `npm run check` 78/78 test. Có test mới: với mọi giá 1.000–2.000.000đ bước 500đ ở thuế 0/5/8/10%, khách trả đúng giá niêm yết.
  - Edge: quét barcode thật `5412996110352` → Biomil Plus 1 400g, 325.000đ (tiền hàng 300.926 + thuế 24.074).
  - Chạy lại đủ 5 kịch bản chốt đơn: qua hết. Lần đầu ca 3 "Gửi lại" bị từ chối `OUT_OF_STOCK` vì fixture mới đổi tồn của mã Kun về 0 — hệ thống mở khoá giỏ đúng thiết kế; đổi script sang mã còn tồn.

### 30/10 11:08 — Chốt nguồn dữ liệu và chế độ dự phòng (docs, chưa code)
- Quyết định của người dùng, đã ghi vào docs:
  - **D13 = K:** kế toán là nguồn của danh mục, giá, barcode, tồn tức thời, lô / HSD. WP giữ bản sao để vẫn bán được khi kế toán hỏng.
  - **D19 (Q22):** thuế suất theo kế toán.
  - **D20:** chế độ dự phòng chỉ bán + thu tiền mặt / CK. Hoá đơn điện tử vẫn phải ra **trong ngày**. Mã bill giữ cơ chế hiện có. Đội POS làm cả phần WP.
- Thiết kế ở `tgs_pos/docs/ke-hoach-react-api/16-che-do-du-phong.md`:
  - Tại mỗi thời điểm chỉ một nơi được ghi.
  - Bản sao PG → WP mở rộng: thêm phiếu kho, thêm danh mục; danh mục ở WP chuyển sang chỉ đọc.
  - Đơn dự phòng ghi hai nơi (máy + endpoint WP), dùng đúng khoá `pg:<uuid>` của bản sao. Khi kế toán sống lại thì phát lại, idempotent theo id đơn.
  - Hoá đơn trong ngày: chỉ plugin Viettel ở WP phát hành. Không trùng nhờ plugin gắn hoá đơn theo `sale_ledger_id`, bản sao ghi đè tại chỗ giữ nguyên `local_ledger_id`, và `issue_transaction_uuid` = id đơn.
  - Cảnh báo dự phòng kéo dài: 30 phút / 4 giờ / qua 0h.
- Cập nhật docs 00 (D13 chốt, D19, D20, mục lục), 08 (bản sao mở rộng), 10 (D13, Q22 đã chọn). Kiểm link nội bộ: không có link hỏng.
- Commit `d1d2577` (tgs_pos).

### 30/10 11:19 — Chốt Q18
- Module `pos` (server bán hàng, nằm trong repo kế toán) **do người khác viết**, chưa phân người. Nếu sau này phân cho người phụ trách POS thì người đó làm.
- Phía POS bàn giao: hợp đồng `openapi/pos.yaml`, fake API làm mẫu hành vi (idempotency, giữ tồn QR, đơn offline…), contract test (`src/api/contract.test.ts`) để chạy với API thật.
- Ghi vào docs 00 (phân vai), docs 10 (Q18). Commit `c3781f8` (tgs_pos).

### 30/10 11:36 — Danh mục lưu trên máy + giỏ tự cập nhật giá (tồn đọng #8 xong)
- `features/catalog/catalogCache.ts` + `useCatalog`:
  - Có bản lưu đúng phiên bản (hoặc chưa biết phiên bản vì mất mạng) thì dùng luôn, không gọi server.
  - Phiên bản mới thì tải lại và ghi đè.
  - Không tải được thì dùng bản cũ, gắn nhãn "Danh mục lưu lúc …", tự thử lại mỗi phút.
- `PRICE_CHANGED`: đánh dấu bản lưu đã cũ, tải lại. `cartLogic.syncCatalog` áp giá / thuế / tên mới vào các dòng trong giỏ (bỏ qua tab đang dở thanh toán) và báo thu ngân mã nào đổi giá. Trước đây giỏ giữ giá cũ nên thanh toán bị `PRICE_CHANGED` mãi.
- Màn bán hàng báo rõ khi mất kết nối: đang dùng danh mục lưu lúc nào, hoặc "máy chưa có danh mục, cần có mạng ở lần mở đầu tiên".
- Đây cũng là nền cho chế độ dự phòng (docs 16 §3.3).
- Commit `b7d9f96`.
- **Kiểm:**
  - `npm run check` 86/86 (+6 lưu danh mục, +2 cập nhật giỏ theo danh mục).
  - Edge, mỗi bước một profile mới:
    1. Máy mới: tải 7.626 mã, lưu IndexedDB, sẵn sàng sau ~490ms.
    2. Mở lại: lấy bản lưu, sẵn sàng sau ~150ms.
    3. Mất mạng: tìm "biomil plus" vẫn ra 12 kết quả.
    4. Máy mới + mất mạng: báo "máy chưa có danh mục…".
  - 5 kịch bản chốt đơn chạy lại: qua hết.
- **Ghi chú:** `indexedDB.databases()` của Edge chỉ liệt kê DB mới sau ~1,7 giây. Script kiểm lúc đầu đọc sớm, lại giữ kết nối IndexedDB nên chặn Dexie nâng cấp DB → tưởng ứng dụng lỗi. Đã sửa script, ứng dụng không phải sửa.

### 30/10 11:43 — Chọn khách theo SĐT / tên (việc của 31/10)
- Hợp đồng: `GET /pos/customers?q=`, `GET /pos/customers/lookup?phone=`, `POST /pos/customers` (trùng SĐT → 409 kèm khách đã có). Đơn trả kèm `customer` (bản chụp lúc bán).
- `pos-core`: `normalizePhone` (`+84 909-123-456` → `0909123456`), `isFullPhone`.
- Fake: 300 khách giả sinh có seed (tên Việt ngẫu nhiên, SĐT ngẫu nhiên; không dùng dữ liệu thật). Đơn nhận ba kiểu khách: khách lẻ, khách có sẵn theo id, khách mới theo SĐT + tên (chưa có thì tạo, đếm số đơn).
- Giỏ: mỗi tab hoá đơn một khách; tab đang dở thanh toán thì không đổi khách được.
- `CustomerPicker` (F4):
  - gõ SĐT (từ 3 số) hoặc tên (từ 2 ký tự) → gợi ý kèm số đơn; ↑ ↓ Enter để chọn;
  - gõ đủ 10 số mà chưa có khách → nhập tên → "khách mới";
  - nút × để về khách lẻ.
- Hộp kết quả chốt đơn hiện khách.
- Contract test bắt được đặc tả thiếu mã 422 cho tìm khách khi không có `q` → đã bổ sung đặc tả.
- Commit `739bb9f`.
- **Kiểm:**
  - `npm run check` 92/92 (+1 khách theo tab, +1 dựng đơn với khách, +2 đơn với khách mới / cũ / SĐT sai, +1 contract khách, +1 chuẩn hoá SĐT).
  - Edge:
    - F4 vào ô khách; "0912" ra gợi ý; ↓ Enter chọn "Hồ Quốc Trang" → chốt đơn, hộp kết quả hiện đúng khách.
    - SĐT `0911 222 333` chưa có → form khách mới → "Khách Thử E2E" → chốt đơn. Tìm lại số đó thấy ngay, kèm "1 đơn".
    - Mỗi tab giữ khách riêng.
    - 5 kịch bản chốt đơn chạy lại: qua hết.
- **Còn dở:** sửa thông tin khách tại chỗ (`PATCH`), tra MST lấy tên công ty, lịch sử mua của khách. Nơi giữ hồ sơ khách thật vẫn chờ Q17.

### 30/10 11:56 — Xem / in bill (việc của 31/10)
- `core/receipt.ts`: **một nguồn** dựng bill (model → HTML + CSS) cho cả xem trước và in, nên hai bản luôn giống nhau. Bố cục và câu chữ theo bill POS cũ (`tgs_pos/assets/js/pos-receipt-template.js`), khổ 80mm:
  - cửa hàng, hotline, "PHIẾU BÁN HÀNG";
  - số HĐ, ngày giờ, thu ngân, khách, SĐT che chỉ còn 4 số cuối;
  - bảng Tên hàng / SL / Đơn giá / CK / Thành tiền;
  - số lượng, tổng tiền hàng, giảm giá, TỔNG THANH TOÁN, thuế GTGT;
  - tiền mặt / khách đưa / trả lại;
  - chân bill như bill cũ.
  Chạy dữ liệu giả thì in "BẢN THỬ — DỮ LIỆU GIẢ, KHÔNG CÓ GIÁ TRỊ" ở đầu và cuối bill.
- `printReceipt` (iframe, `@page size: 80mm`), `ReceiptPreview`. Hộp kết quả chốt đơn có xem trước bill và nút "In bill (P)".
- **Lỗi tìm ra khi chạy e2e và đã sửa:**
  1. Cột số trong bill dính nhau ("2325.0002.000"): thêm khoảng cách giữa các cột.
  2. **Lỗi chập chờn (1/3 lần):** quét mã rồi bấm F9 ngay thì React chưa vẽ lại, F9 đọc giỏ cũ (trống) và báo "Giỏ hàng trống". Sửa: F9 đọc giỏ trực tiếp từ store.
- Commit `be4cdd0`.
- **Kiểm:**
  - `npm run check` 97/97 (+5 bill: che SĐT, CK / thành tiền dòng, tổng, khách lẻ, thoát ký tự HTML).
  - Edge: đơn 2 Biomil (giảm 2.000) + 1 Kun, khách Lê Thanh Vy, khách đưa 700.000. Xem trước đúng: tổng 662.000, thuế 49.037, trả lại 38.000, SĐT `******5107`. Bấm P → trang in có `@page 80mm`, nội dung giống bản xem trước; xuất PDF 80mm, đã xem: rõ ràng, cột thẳng.
  - Bộ kiểm chốt đơn chạy 5 lần liên tiếp: 5/5 qua (trước khi sửa F9: 2/3).
- **Còn dở:** in tự động sau khi chốt đơn (tuỳ chọn), cài đặt thông tin cửa hàng trên bill (địa chỉ, giờ mở cửa, logo), in lại bill từ màn đơn hàng, bill Z, in qua máy in Bluetooth (bản mobile).

### 30/10 12:00 — Đưa kiểm đầu-cuối vào repo: `npm run e2e` (việc của 01/11, làm sớm)
- Chuyển các script kiểm trình duyệt (trước nằm ở thư mục tạm) thành Playwright Test trong `e2e/`:
  - chạy bằng **Edge có sẵn trên máy**, không phải tải trình duyệt;
  - tự bật dev server ở cổng 5180;
  - mỗi bài một profile trình duyệt mới, tức như một máy bán mới.
- 17 bài:
  - tìm / quét: không dấu, barcode thật, cộng dồn, mã sai, F2 / F4;
  - giỏ: SL, CK, tổng; tải lại trang còn giỏ; xác nhận đóng tab, xoá giỏ;
  - chốt đơn: bán thường; F9 ngay sau khi quét (chặn lỗi chập chờn tái phát); hết tồn; rớt mạng → tải lại → gửi lại; mất phản hồi; mở trang khi đã mất mạng;
  - khách mới theo SĐT, khách theo tab;
  - bill: xem trước, in 80mm;
  - danh mục lưu trên máy: dùng được khi mất mạng; máy mới mất mạng thì báo rõ.
- Commit `9aa7a82`.
- **Kiểm:** `npm run e2e` chạy 3 lần liên tiếp: 17/17 cả 3 lần (~36–39 giây, chạy song song). `npm run check` 97/97.

### 02/11 09:31 — Ánh xạ đơn bán → chứng từ kế toán + báo cáo tuần
- `tgs_pos/docs/ke-hoach-react-api/17-anh-xa-don-ban-chung-tu-ke-toan.md`:
  - Đọc khuôn chứng từ của kế toán (`packages/contracts/src/documents.ts`) và cách bridge WP đang gửi (`tgs_accounting_bridge/includes/class-tgs-acc-mapper.php`).
  - Ánh xạ từng trường: phiếu bán, phiếu thu / trả, hoàn, bill Z, đổi trả, bán nợ; mã hình thức thanh toán; khách (mã = SĐT như bridge); dòng hàng (tách thuế từ giá niêm yết, CK quy về trước thuế).
  - Khoá chứng từ `pos:` khác `btsoft:` của bridge. Đơn cũ nhập vào PG không sinh chứng từ mới.
  - 6 câu cần kế toán xác nhận.
- **Phát hiện:** hợp đồng POS mới chỉ có `taxRate`, không phân biệt **KCT** với **0%** (chứng từ kế toán phân biệt) → cần thêm `taxCode` vào `Product` (tồn đọng #13).
- Commit `8041a30` (tgs_pos).
- `docs/BAO-CAO-TUAN-29-10-2026.md`: báo cáo cho quản lý.
  - Kết quả theo 4 đầu việc; kiểm thử (97/97, e2e 17/17 ×3).
  - Quyết định đã chốt; phát hiện cần bên kế toán xử lý.
  - **~35 màn POS còn phải chuyển**, xếp theo 6 nhóm ưu tiên kèm phụ thuộc.
  - Rủi ro, kế hoạch tuần sau.

### 02/11 10:37 — Danh sách việc cần bên kế toán làm
- `tgs_pos/docs/ke-hoach-react-api/18-viec-can-ben-ke-toan-lam.md`: một file duy nhất gửi bên kế toán, gom tồn đọng #7, #9, #12.
  - 6 việc, có mức "chặn" / "trước thí điểm": sửa con trỏ feed; nạp giá / barcode / ĐVT quy đổi / cờ dưới 24 tháng; tồn tức thời + tồn đầu kỳ; lô / HSD; rà dữ liệu lệch (thuế, ĐVT, 503 mã chưa khai thuế, 6 mã thiếu); 6 câu của docs 17.
  - Mỗi việc ghi "xong khi" / cần chốt gì, link sang 14–17 cho chi tiết.
- Thêm vào mục lục `00-README.md`.
- **Kiểm:** đối chiếu số liệu với docs 15 §2/§3/§5/§6 và docs 17 §6.

### 02/11 11:00 — Danh sách việc tự làm được + đưa React vào WordPress (A1–A4)
- `docs/VIEC-CO-THE-LAM.md`: các việc đội POS làm được mà không chờ kế toán / module `pos`, theo thứ tự đề xuất (A: vào WP, B: khớp số tiền + port PHP, C: bán hàng đầy đủ, D: phía WP dự phòng, E: màn tra cứu, F: dọn dẹp) và danh sách việc phải chờ.
- `tgs_pos/includes/class-tgs-pos-react-shell.php` (nạp trong `bizgpt-pos.php`):
  - cờ theo site `tgs_pos_engine` = legacy / react, màn bật / tắt ở Quản trị mạng → Cài đặt → POS React;
  - shop đã bật: rewrite `/pos/*` về trang `pos`, không cho WP chuyển hướng canonical, trang vỏ tự in (không qua theme), nạp bundle theo `dist/.vite/manifest.json`;
  - vé SSO HMAC-SHA256 60 giây, cùng khuôn vé của `tgs_accounting_bridge` (`email, wp_user_id, name, blog_id, branch_code, branch_name, perms, iat, exp, nonce`);
  - phục vụ service worker của fake API ở `/pos/mock-sw` (nằm dưới /pos/ mới điều khiển được trang; không đuôi .js để nginx không chặn);
  - mọi URL trong trang vỏ là đường dẫn tương đối (tránh lệch http / https);
  - shop chưa bật: không đổi gì.
- React: `src/app/boot.ts` đọc `window.__POS_BOOT__` (basename router, gốc API, vé, URL service worker); `main.tsx` đổi vé WP lấy phiên; `npm run build` đổi sang đường dẫn tương đối + xuất manifest.
- Fake API: đọc tên người + chi nhánh trong vé → phiên và bootstrap hiện đúng người đăng nhập WP.
- **Kiểm:**
  - PHP CLI chạy class trên WordPress local (blog shop1, chỉ đọc): đọc manifest ra đúng URL JS / CSS, vé ký đúng (kiểm lại HMAC), giải ra tên + shop, HTML trang vỏ đúng.
  - `src/api/auth.test.ts` (3 bài): đọc thân vé có tiếng Việt; phiên + bootstrap mang người / chi nhánh của vé; vé giả vẫn vào bằng người mẫu.
  - `npm run e2e:wp` (mới, `e2e-wp/wp-shell.spec.ts`): bản build trong vỏ WP giả lập — mở `/pos/sale`, thấy tên người + shop từ vé, F5 ở đường con, quét + thanh toán trọn đơn. Chạy lặp 5 lần: 5/5.
  - `npm run check` 100/100; `npm run e2e` 17/17 hai lần liền.
- **Lỗi bài kiểm tìm ra:** sau F5, danh mục nạp từ IndexedDB nên ô tìm sẵn sàng trước thông tin ca; quét + F9 ngay thì màn báo (đúng) "Chưa tải xong thông tin ca bán". Thêm `waitShift` vào `openSale` của e2e (chấp nhận cả trạng thái mất mạng).
- **Chưa mở được trên WP local thật** (tồn đọng #14): LocalWP chưa bật `tgs_pos`, chưa có trang `pos` ở shop, hosts thiếu tên miền shop.

### 02/11 11:20 — Spike 1: làm tròn thuế khớp từng đồng với PHP đang chạy (B1)
- Đọc cách tính tiền hiện tại: `TGS_POS_Money` (tgs_pos, bill + số sổ sách) và `TGS_Viettel_Invoice_Flow_Service::api_line_amounts` (số khai hoá đơn: đơn giá 2 số lẻ, tiền dòng tròn đồng, thuế = khách trả − tiền hàng; 0% / KCT làm tròn đơn giá lên).
- `scripts/spike-thue/`: `gen-cases.mjs` sinh 3.000 dòng mẫu từ giá + thuế thật (SL 1–100, giảm % / tiền / số lẻ, 4% dòng 0% / KCT, có seed); `run-php.php` chạy chính hai lớp PHP đó (không cần WP) ra số kỳ vọng.
- **Lỗi pos-core tìm ra và đã sửa:** giảm % làm tròn tiền giảm trước (5.500 −7,5% → 5.087) trong khi POS cũ làm tròn thành tiền (5.088) và tách thuế từ số chưa làm tròn: 12 / 3.000 dòng lệch 1đ. Thêm `lineNetExact`, `lineAmounts` tách thuế từ số chưa làm tròn.
- **Mới:** `einvoiceLineAmounts` trong pos-core, port `api_line_amounts` → module `pos` / job hoá đơn ra đúng số Viettel đang ra.
- **Kết quả:** sổ sách 3.000 / 3.000 khớp; hoá đơn 3.000 / 3.000 khớp. Bản thân hệ thống hiện tại: hoá đơn lệch sổ sách ±1đ tiền hàng ở 53 / 3.000 dòng (1,8%), tổng bằng nhau → câu 6 của docs 17 / 18 đổi thành "chứng từ giữ số sổ sách hay lấy số hoá đơn".
- Ghi kết quả: `tgs_pos/docs/ke-hoach-react-api/17` §7 (mới) + §6 câu 6; docs 18 câu 6.
- **Kiểm:** `packages/pos-core/src/tax.legacy.test.ts` (3.000 dòng, cố định) + 3 bài mới trong `tax.test.ts` (giảm % nửa đồng, hoá đơn mẫu kế toán 87.962,96 × 5, 24 lon lệch 1đ, 0% làm tròn lên). `npm run check` 105/105; `npm run e2e` 17/17.
- **Chưa:** đơn thật (tồn đọng #16).

### 02/11 11:45 — B2: ĐVT, giá theo ĐVT, cổng kiểm giỏ, khung giờ bán vào `pos-core`
- Đọc luật của POS cũ: `docs/GIA_VA_DON_VI_TINH.md` (§1, §4, §10), `assets/js/pos-cart.js` (`normalizeSaleUnitConfigs`, `getSaleUnitConfig`, `getPreferredSaleUnitConfig`), `assets/js/pos-cart-verify.js` (`_verifyLine`, `_verifySkuTotals`, `_verifyPickSellableUnit`), `includes/class-tgs-pos-sale-guard.php`.
- `packages/pos-core/src/units.ts`: `buildSaleUnits` (ĐVT từ cấu trúc, giá theo TỪNG ĐVT: trên dòng → bảng giá chi nhánh → bảng giá công ty → null; đảo tỉ lệ < 1; bỏ trùng), `findSaleUnit` (tên trước, tỉ lệ sau — §10.13), `preferredSaleUnit`, `pickSellableUnit`, `toBaseQty`, `maxSaleQty`. Không chèn "đơn vị gốc ảo" như POS cũ (nguồn của lỗi §10.11–10.12).
- `verify.ts`: `verifyLine` (thuế suất mới, chặn khi hết tồn có nêu đúng lý do, ĐVT biến mất → ĐVT bán chính, hạ ĐVT khi không đủ 1, kẹp số lượng, đổi giá, thiếu giá bán 0 không chặn, quà luôn 0, hàng theo lô không đổi SL) + `verifySkuTotals` (tổng theo mã gồm quà).
  - Khác POS cũ có chủ đích: không báo "đổi giá" khi vừa đổi ĐVT (POS cũ báo "150.000 → 6.500" lúc hạ Thùng xuống Lon); thiếu ĐVT thì đặt giá 0 thật (POS cũ chỉ ghi chú).
- `saleWindow.ts`: `inSaleWindow`, `normTime`, mặc định 06:30 → 22:15, qua đêm, cả ngày.
- **Kiểm (đối chiếu code cũ, số kỳ vọng do chính code cũ tính):**
  - `scripts/doi-chieu-don-vi/gen-legacy.mjs` nạp nguyên `pos-cart.js` + `pos-cart-verify.js` vào `vm`, chạy 600 danh sách ĐVT ngẫu nhiên (191 danh sách có ĐVT trùng tỉ lệ, 147 lần tìm theo tỉ lệ, 25 danh sách rỗng) → `units.legacy.test.ts`: danh sách, tìm, chọn sẵn, hạ ĐVT **khớp 600 / 600**.
  - `sale-window.php` chạy `TGS_POS_Sale_Guard::in_window` / `norm_time` → từng phút trong ngày × 6 khung + 10 chuỗi giờ: **khớp hết**.
  - `verify.test.ts` 13 tình huống: 8 tình huống bộ test cũ (§10.5) + "haha ×3" (§10.11), "mì / Lon" (§10.13), vụ Phố Lu 211132001, quà, thuế bị xoá.
  - `npm run check` 125/125.
- §10.14 (gõ "95" tự vào giỏ): màn React không mắc — chỉ thêm khi Enter (máy quét luôn gửi Enter), gõ dở chỉ hiện gợi ý.
- **Còn (B2b):** chưa nối vào màn bán hàng — cần hợp đồng `Product` có danh sách ĐVT + giá theo ĐVT; kế toán mới có 13 dòng `product_units` (docs 18 §2).

### 02/11 13:34 — B2b: ĐVT bán trên màn bán hàng + cổng kiểm giỏ trước khi thanh toán
- **Hợp đồng:** `Product.units` (`SaleUnit`: ĐVT, tỉ lệ, giá trọn 1 ĐVT hoặc null, ĐVT bán chính); không có = chỉ bán theo `unitName`. `OrderLine.unitRatio` (server chốt). `OrderLineDraft.unitName / unitQty / clientUnitPrice` nay là theo ĐVT bán.
- **Fake API:** ĐVT giả cho 417 mã sữa hộp 110 / 180 / 200 ml (Hộp, Lốc_4 là ĐVT bán chính, Thùng_48 giá sỉ −3%; mã chia hết cho 5 để Thùng chưa khai giá). Tạo đơn nhận ĐVT theo tên, giá theo ĐVT, trừ tồn `SL × tỉ lệ`; ĐVT lạ → 422.
- **Giỏ (`cartLogic`):** dòng mang `unit / ratio / unitPrice`; thêm hàng theo ĐVT bán chính, cùng mã khác ĐVT là hai dòng; `setUnit` (giá theo ĐVT mới, giữ SL); tồn giữ ở tab khác tính theo đơn vị nhỏ nhất; danh mục mới giữ ĐVT của dòng; `applyVerify`; `upgradeLine` cho giỏ đã lưu ở bản trước.
- **Màn bán hàng:** ô chọn ĐVT trên dòng (khi mã có > 1 ĐVT), đơn giá theo ĐVT ("0 · chưa khai giá" khi thiếu), cột Tồn quy theo ĐVT của dòng.
- **Cổng kiểm giỏ** (`features/checkout/verifyCart.ts` + `VerifyDialog`): bấm thanh toán → hỏi tồn mới nhất, chạy `verifyLine` / `verifySkuTotals` của pos-core với ĐVT / giá / thuế từ danh mục; tự sửa + báo một lượt, thu ngân bấm lại; hết hàng thì chặn, có nút bỏ các dòng đó; mất mạng không chặn (báo, server kiểm lần cuối). Nút hiện "Đang kiểm tra tồn…" trong lúc chờ.
- **Bill:** dòng ghi `mã · ĐVT` — SL và đơn giá in theo ĐVT lúc bán (POS cũ §6b). Lỗi do e2e bắt: bill có "3 × 8.750" và "1 × 35.000" mà không biết hộp hay lốc.
- **Kiểm:**
  - `cartLogic.test.ts` +6 bài (ĐVT bán chính, đổi ĐVT, ĐVT chưa khai giá, tồn giữ theo đơn vị nhỏ nhất, danh mục mới, giỏ cũ, áp kết quả kiểm giỏ); `receipt.test.ts` có ĐVT.
  - `e2e/units.spec.ts` (mới, 4 bài): quét theo Lốc_4 → đổi Hộp → quét thêm thành 2 dòng → bill đúng ĐVT; Thùng chưa khai giá; 1 thùng mà tồn 35 hộp → tự hạ xuống 8 lốc, báo, bấm lại thì bán được; hoá đơn khác giữ hết tồn → chặn, bỏ dòng.
  - `checkout.spec.ts`: bài "hết tồn" tách hai — cổng kiểm giỏ chặn trước khi gửi; hàng hết giữa lúc kiểm và lúc gửi thì server báo `OUT_OF_STOCK` như cũ.
  - `npm run check` 131/131; `npm run e2e` 22/22 hai lần liền; `npm run e2e:wp` 1/1.
- **Còn:** dữ liệu ĐVT / giá thật chờ kế toán (docs 18 §2); chặn thêm vượt tồn ngay lúc quét (POS cũ §10.10) chưa làm — hiện cột Tồn báo đỏ và cổng kiểm giỏ chặn lúc thanh toán.

### 02/11 13:53 — C1: thanh toán nhiều hình thức (F8)
- **Chốt (D21, ghi ở `tgs_pos/docs/ke-hoach-react-api/00-README.md`):** không chạy song song hai engine khuyến mãi; code policy trên nhánh `react` của `tgs_selling_policy`, trong lúc làm các shop vẫn dùng POS WP cũ. Thứ tự: C1 trước, khuyến mãi sau.
- Đọc luật POS cũ `assets/js/pos-split-payment.js`: bày sẵn mọi hình thức, tick để dùng, dòng cân bằng (QR → thẻ → tiền mặt), voucher 20K / 37K bội số mệnh giá + đếm tờ, tổng khớp từng đồng (không tiền thối), "Chuyển khoản" hỏi lại (tiền về TK công ty tổng, chỉ đơn TMĐT).
- **Hợp đồng:** `Bootstrap.paymentMethods` nay là `PaymentMethod` (`code, name, kind, accountingCode, denomination?, confirm?`) — mã kế toán theo docs 17 §5.1; mô tả luật cho `split.parts`.
- **pos-core `split.ts`:** `initialSplit`, `toggleSplitRow`, `setSplitAmount`, `splitError`, `splitRowError`, `splitParts`, `validateSplitParts` (server dùng chung).
- **Fake API:** 8 hình thức (tiền mặt, QR VTB CT, quẹt thẻ, chuyển khoản, voucher, voucher 20K / 37K, ghi thu sau); tạo đơn `split` kiểm bằng `validateSplitParts` (chưa gồm QR — làm ở C2; không gồm ghi thu sau).
- **Màn bán hàng:** F8 / nút "Nhiều hình thức (F8)" (cũng có trong hộp tiền mặt); đi qua cổng kiểm giỏ như F9; `SplitDialog` mỗi hình thức một dòng (tick + số tiền + lỗi dưới dòng + "× N tờ"), dòng tổng "Đã nhập · Còn thiếu / Thừa / Đã khớp", xác nhận chỉ khi khớp; chuyển khoản hỏi lại bằng `ConfirmDialog`.
- **Bill / hộp kết quả:** mỗi hình thức một dòng theo tên, voucher kèm số tờ, "Khách thanh toán".
- **Kiểm:** `split.test.ts` 6 bài; `orders.test.ts` + chia tiền (khớp, thiếu 1đ, QR, số tờ sai); `receipt.test.ts` + chia tiền; `e2e/split.spec.ts` 4 bài (tiền mặt + voucher 20K + thẻ đến lúc khớp và bill; voucher lẻ; chuyển khoản hỏi lại / Huỷ; chuyển từ hộp tiền mặt). `npm run check` 139/139; `npm run e2e` 26/26 hai lần liền; `npm run e2e:wp` 1/1.
- **Còn:** QR trong chia tiền (C2); "Ghi thu sau" (công nợ) chưa có màn.

### 02/11 14:23 — B3 chặng 1–2: engine khuyến mãi + luật chọn / áp vào giỏ (pos-core)
- **Chốt:** D8 đổi — chuyển **cả mạng cùng lúc** (D21: cả mạng dùng React hoặc POS cũ, không trộn), cờ theo shop chỉ để thử. Q17 — **kế toán giữ hồ sơ khách** (sinh nhật / hạng thành viên cho khuyến mãi lấy từ kế toán). Ghi ở `tgs_pos/docs/ke-hoach-react-api/00-README.md`, `10-cau-hoi-mo.md`.
- **Chặng 1 — engine** (`packages/pos-core/src/promo/engine.ts`, `php.ts`, `types.ts`): port TỪNG HÀM của `TGS_Selling_Policy_Engine` (3.350 dòng PHP): 12 loại (giá cố định, mua X tặng Y 3 định dạng luật, giá theo lô, giảm % / giảm tiền theo gói, VIP, voucher, combo nhóm, quà theo tổng đơn, mua đủ tặng món rẻ nhất, tuỳ chỉnh), nhập mã + giới hạn lượt, lịch theo thứ / khung giờ qua đêm, sinh nhật ngày / tuần / tháng, phạm vi shop / SKU / nhóm hàng / mã chọn / loại đơn / đơn tối thiểu, lọc HSD, lô, kho quà chung, câu tóm tắt + nhãn. Kết quả giữ khuôn `calculated_result` của PHP.
- **Đối chiếu engine** (`scripts/doi-chieu-khuyen-mai/`): `gen-cases.mjs` sinh 35 chương trình mẫu phủ mọi loại / định dạng / ca biên + 400 giỏ ngẫu nhiên (ĐVT, lô, HSD, khách); `run-php.php` chạy **chính file engine PHP** (lớp ĐVT thật, chỉ thay hàm đọc bảng giá; giả `$wpdb`). `engine.legacy.test.ts`: **400 / 400 giỏ + 103 / 103 lần nhập mã khớp**. Kiểm lại bài đối chiếu bằng cách cố ý làm sai engine TS (lệch 1đ, đảo luật sinh nhật) → đều bị bắt.
- **Chặng 2 — chọn / áp** (`selection.ts`, `apply.ts`, `compute.ts`): port luật màn chọn của `pos-promotion.js` (dòng chọn giảm giá / quà / chọn 1 trong / món rẻ nhất, sắp xếp, lý do khoá: hết quà / trùng mã với chương trình không cộng dồn / quà cấp đơn, tự tick chương trình đổi giá mới nhất, chuẩn hoá) và `pos-cart.js` (mỗi chương trình làm tròn tiền giảm, chia theo `discount_lines` rồi chia cho các dòng cùng mã, phần dư theo phần lẻ lớn nhất); dựng quà + kẹp theo tồn quà và kho quà chung. `computePromotions` = một lượt cho cả giỏ, máy bán và server gọi chung.
- **Hành vi POS cũ phát hiện khi đọc code** (giữ nguyên, cần người dùng quyết có sửa không):
  1. Combo nhóm (13) và Tuỳ chỉnh (12): engine tính ra nhưng màn chọn không có dòng → **không bao giờ được áp** (trừ khi nhập mã).
  2. Giá theo lô (4): engine trả `discount_amount = 0` → có dòng chọn, **không giảm tiền**.
  3. Mã có hai chương trình đổi giá: máy **tự tick chương trình mới nhất**, không phải chương trình lợi nhất (ví dụ mẫu: giảm 1% thắng "còn 299.000").
- **Rút gọn so với POS cũ:** phân bổ kho quà chung (300 dòng JS) thay bằng luật "tổng suất trong kho ≤ mức được hưởng lớn nhất, chia theo thứ tự"; chưa có chọn lô quà, sửa tay số quà.
- **Kiểm:** `engine.test.ts` 5 bài, `compute.test.ts` 6 bài, `engine.legacy.test.ts` 2 bài (400 giỏ / 103 mã).
- **Còn (chặng 3):** hợp đồng (`GET /pos/promotions`, `promotionSelections`, dòng quà, tiền giảm khuyến mãi trên dòng đơn), fake API tính lại khi tạo đơn, màn chọn khuyến mãi + dòng quà trong giỏ, bill; API xuất chương trình ở `tgs_selling_policy` nhánh `react`.

### 02/11 14:44 — B3 chặng 3: khuyến mãi lên màn bán hàng + API xuất chương trình
- **Hợp đồng:** `GET /pos/promotions` (`PromotionCatalog`: phiên bản, chương trình, SKU theo nhóm hàng), `OrderDraft.promotionSelections` (dòng đã tick / mã), dòng quà (`isGift`, `giftKey`, `giftSourceLineId`, `promotionId`), `OrderLine.promoDiscount`, `Customer.birthday / memberLevel`.
- **Fake API:** 10 chương trình mẫu trên mã thật (`src/mocks/fakePromotions.ts`); tạo đơn chạy `computePromotions` với đúng lựa chọn máy gửi (không tự tick thêm), kiểm dòng quà theo suất, trừ tồn quà; lệch → `PRICE_CHANGED`. `promoLookups.ts` (SKU → id số ổn định, ĐVT theo bảng giá) dùng chung máy / server.
- **Màn bán hàng:** khung **Khuyến mãi** (tick dòng chọn, lý do khoá, nhập / bỏ mã, lỗi mã); giỏ hiện "KM −x" từng dòng, "Tặng n" khi tách món rẻ nhất, dòng **Quà** giá 0 (kèm tên chương trình, cảnh báo thiếu tồn quà); tổng có dòng "Khuyến mãi"; đơn gửi lựa chọn + dòng quà. Tự tick đổi giá khi giỏ đổi, thu ngân bỏ tick thì không tự tick lại (như POS cũ). Khách có hồ sơ → khuyến mãi sinh nhật / hạng.
- **Lỗi tìm ra khi chạy e2e:** tồn quà tải lại mỗi lần giỏ đổi → quà bị báo "hết tồn" oan trong lúc chờ, thu ngân bấm là bị chặn. Sửa: query tồn giữ số cũ khi tải lại, chỉ tính khuyến mãi khi đã có tồn.
- **Lỗi dữ liệu mẫu tìm ra:** chương trình "từ 2 hộp" đặt trên mã có ĐVT bán chính là Lốc_4 → engine hiểu "từ 2 lốc" (đúng luật POS cũ: luật không ghi ĐVT = ĐVT bán chính). Đổi sang mã không có ĐVT phụ.
- **`tgs_selling_policy` nhánh `react`:** `includes/class-selling-policy-react-api.php` — `GET /wp-json/tgs-selling-policy/v1/pos-policies?blog_id=` trả `PromotionCatalog` (chương trình còn hạn của shop, phiên bản theo `updated_at`, SKU nhóm hàng qua chính hàm của engine). Quyền: HMAC `TGS_POS_SSO_SECRET` (server POS) hoặc người dùng đã đăng nhập. Kiểm: 35 chương trình mẫu → dòng DB → API → khớp lại 35 / 35 và đúng schema `PromotionPolicy`. Sửa: PHP 32 bit của LocalWP cắt ngày hết hạn sau 2038 (`intval`).
- **Ghi lại:** Q23 trong `10-cau-hoi-mo.md` (ba hành vi POS cũ, đang giữ nguyên).
- **Kiểm:** `src/api/promotions.test.ts` (đổi giá, quà, quà khai sai → `PRICE_CHANGED`), hợp đồng `/pos/promotions`; `e2e/promotions.spec.ts` 5 bài (tự áp / bỏ tick / bill, quà, chọn 1 trong 2, mã đúng / sai / bỏ, món rẻ nhất); `npm run check` 156/156; `npm run e2e` **31/31 hai lần liền**; `npm run e2e:wp` 1/1.
- **Commit:** tgs_pos_react `8ff1b6a`, `8249be9`, `062e976`, `4a3ecec`; tgs_selling_policy (react) `e3788c6`; tgs_pos (react) `03cd52e`, `43b5ea2`, `4c0676c`.

### 02/11 14:58 — Q23 chốt và sửa: combo / tuỳ chỉnh áp được, giá theo lô giảm tiền
- **Người dùng chốt Q23:** sửa điểm 1 và 2, giữ điểm 3 (một mã nhiều chương trình đổi giá → tự tick chương trình mới nhất).
- **Điểm 1:** combo nhóm (13) và tuỳ chỉnh (12) có dòng chọn (mã lấy theo `discount_lines`), tự tick như các chương trình đổi giá khác (`PRICE_TYPES` trong `selection.ts`).
- **Điểm 2:** giá theo lô giảm tiền thật (`withBatchDiscount` trong `compute.ts`): mỗi mã lô thuộc lô được áp bán với giá lô, giảm (giá 1 đơn vị nhỏ nhất − giá lô). Làm ở lớp áp, KHÔNG sửa engine → bài đối chiếu với PHP giữ nguyên. Màn hình chưa dùng được vì chưa bán theo lô (kế toán chưa có lô).
- **Lỗi tiền phát hiện thêm và đã sửa:** POS cũ giảm cho MỌI mã của chương trình dù chỉ tick một dòng → mã đang dùng chương trình khác bị giảm hai lần. Nay chỉ giảm cho mã có dòng được tick. Ghi vào Q23.
- **Thêm** mục "Câu hỏi đang chờ bạn" đầu file này (gom các Q còn mở + việc đang chờ).
- **Kiểm:** `compute.test.ts` +2 bài (combo + không giảm hai lần; giá theo lô), sửa bài quà (tuỳ chỉnh nay tự tick, khoá quà trùng mã); `npm run check` 158/158; `npm run e2e` 31/31.

### 02/11 15:20 — Q5 chốt + kế hoạch điểm thành viên (đang làm)
- **Q5 chốt:** điểm thành viên CHƯA dùng, nhưng phòng kế toán yêu cầu 4 mục: liên kết quản lý khách (CRM), hạch toán / định khoản, quản lý quy đổi điểm ra quà, báo cáo đầy đủ tuỳ chỉnh được. **Lưu điểm ở phần mềm kế toán dạng sổ điểm** (mỗi lần tích / đổi / hết hạn / điều chỉnh / hoàn là một dòng, lô điểm có hạn, đổi trừ lô cũ trước); chính sách tích điểm + danh mục quà vẫn khai ở `tgs_loyalty_points` (nhánh `react` người dùng đã tạo), giống khuyến mãi (D21).
- **Kế hoạch (làm theo thứ tự, xong chặng nào ghi chặng đó):**
  1. `pos-core/src/loyalty`: port `TGS_Loyalty_Engine` (tính điểm tích 4 loại, hạng + hệ số, danh mục đổi quà / voucher theo hạng) + sổ điểm (số dư, lô hết hạn, trừ lô cũ trước). Đối chiếu với chính PHP.
  2. Hợp đồng + fake: chương trình điểm, điểm của khách, đơn kèm đổi điểm, kết quả tích / đổi / số dư.
  3. Màn POS: điểm + hạng khi chọn khách, xem trước điểm tích, nút Đổi điểm, in điểm trên bill.
  4. `tgs_loyalty_points` nhánh `react`: API xuất chương trình điểm.
  5. Docs 19 gửi bên kế toán: bảng sổ điểm, chứng từ + mẫu định khoản (TT200: 3387), báo cáo, 3 câu hỏi phòng kế toán.
- **Sau đó** (người dùng yêu cầu, để không còn tồn đọng): quay lại các mục "còn thiếu so với POS cũ" — sửa tay số quà, phân bổ kho quà chung đầy đủ, chọn lô quà, áp voucher đổi điểm.

### 02/11 15:38 — Điểm thành viên: engine, sổ điểm, hợp đồng + fake, màn POS, API WP, docs 19
- **Chặng 1** (`packages/pos-core/src/loyalty/`): port `TGS_Loyalty_Engine` (tích điểm 4 loại, hạng + hệ số, danh mục đổi quà / voucher theo hạng, giá điểm theo hạng, hạng tối thiểu, ngày bắt đầu / kết thúc quà) + **sổ điểm** mới (lô có hạn, trừ lô hết hạn sớm nhất trước, dòng hết hạn, hạng theo tổng điểm đã tích). Đối chiếu với **chính** engine PHP (`scripts/doi-chieu-diem`, nạp nguyên `class-loyalty-db.php` + `class-loyalty-engine.php`): 14 chính sách × 400 đơn **khớp hết**; cố ý làm sai 2 chỗ → bị bắt. Tài liệu `LUONG_TICH_DIEM.md` ghi tên trường khác code (vd `points_per_unit`) — port theo code.
- **Chặng 2** — hợp đồng: `GET /pos/loyalty/program`, `GET /pos/customers/{id}/loyalty`, `OrderDraft.loyalty.redeem`, `Order.loyalty`, `bootstrap.loyaltyVersion`. Fake (`src/mocks/fakeLoyalty.ts`): chương trình mẫu (1 điểm / 10.000đ hạn 365 ngày, thưởng đơn từ 1 triệu, đổi quà, đổi voucher), sổ điểm mẫu khớp hạng khách; tạo đơn `settleLoyalty`: ghi hết hạn → kiểm đổi điểm (danh mục, hạng, đủ điểm, dòng quà `lp:…`) → trừ lô → tích điểm theo hạng TRƯỚC đơn; chốt điểm xong mới lấy số phiếu (đổi điểm lỗi không tiêu mất số).
- **Lỗi dữ liệu mẫu tìm ra:** danh mục quà phải nằm ở `loyalty_rules.rules.rewards` (engine cũ đọc tầng `rules`), fake ban đầu thiếu một tầng → không có quà nào.
- **Chặng 3** — màn POS: khung **Điểm thành viên** (số dư, hạng, còn bao nhiêu lên hạng, phần sắp hết hạn, "Đơn này tích +x"), nút **Đổi điểm** (chọn quà / voucher theo điểm còn lại), quà đổi điểm là dòng quà giá 0; đổi khách thì bỏ phần đổi điểm; bill in điểm tích / đã đổi / còn lại + mã voucher.
- **Chặng 4** — `tgs_loyalty_points` nhánh `react` `d098bc1`: `GET /wp-json/tgs-loyalty/v1/pos-program` (bảng chính sách theo site → `switch_to_blog`). Kiểm: 14 chính sách mẫu → dòng DB → API khớp lại 14 / 14, đúng schema `LoyaltyProgram`.
- **Chặng 5** — `tgs_pos/docs/ke-hoach-react-api/19-diem-thanh-vien-ke-toan.md` (gửi bên kế toán): 4 yêu cầu → cách đáp ứng, bảng `loyalty_ledger` / allocations / accounts, luật, chứng từ + 2 phương án định khoản (A: 3387 theo TT200; B: 335), API module pos, 7 báo cáo, 4 câu phòng kế toán. Thêm vào mục lục và docs 18 (việc số 7).
- **Kiểm:** `ledger.test.ts` 4, `engine.legacy.test.ts` 2 (400 đơn), `src/api/loyalty.test.ts` 4, hợp đồng 2 endpoint mới; `e2e/loyalty.spec.ts` 3 (khung điểm + bill; đổi quà + voucher; đổi khách bỏ đổi điểm). `npm run check` 169/169; `npm run e2e` **34/34 hai lần liền**; `npm run e2e:wp` 1/1.
- **Còn:** hoàn hàng trừ điểm (chờ câu 3), dùng voucher đổi điểm như mã giảm giá khi bán, chọn lô quà — đi tiếp phần "còn thiếu so với POS cũ".

### 03/11 09:10 — Sửa tay số quà + chia kho quà chung bản đầy đủ (tồn đọng #18, phần 1)
- **pos-core** (`promo/apply.ts`): port `_calculateSharedGiftPoolAllocation` + `_allocateGiftQuantities` của `pos-promotion.js` thay cho bản rút gọn. Kho quà chung tính theo **quyền lợi bán hàng**: ngân sách = tiền hàng trước giảm; quà theo dòng tiêu `buyQty / giftQtyPerTime` đơn vị của dòng nguồn (cả số lượng lẫn tiền), quà theo đơn tiêu một bậc `giftThreshold`; quà của chương trình không khai kho vào chung kho duy nhất của giỏ; cấp từng suất, suất thu ngân đã sửa trước rồi xoay vòng. Sau đó mới kẹp tồn quà như cũ.
- **Sửa tay số quà:** ô SL trên dòng quà khuyến mãi (không áp cho quà "món rẻ nhất" / quà đổi điểm), không vượt mức chương trình, 0 = không tặng nhưng vẫn giữ dòng để nâng lại; mức tụt thì hạ hẳn số đã sửa (như `_clampGiftQtyToPolicy`). Dòng quà bị kho chung cắt về 0 cũng hiện (SL 0, "Kho quà chung còn 0/2"), dòng SL 0 không gửi lên server.
- **Hợp đồng:** `PromotionSelection` thêm `{ kind: giftQty, giftKey, qty }`; fake tạo đơn tính lại với đúng số sửa tay.
- **Dữ liệu mẫu:** chương trình 103 (quà Biomil) và 105 (quà đơn từ 1 triệu) cho cộng với chương trình khác, để có ca kho quà chung.
- **Kiểm:** bộ đối chiếu mới `scripts/doi-chieu-kho-qua/run-legacy.mjs` cắt nguyên hàm cũ trong `pos-promotion.js` ra chạy: 400 giỏ ngẫu nhiên (321 ca có kho chung, 283 ca có suất bị cắt / hạ) **khớp hết**; cố ý bỏ phần ưu tiên suất đã sửa → 24 ca hỏng, bỏ kiểm ngân sách tiền → 102 ca hỏng. `apply.legacy.test.ts` +3 bài ví dụ. e2e +2 (hạ quà tay; kho quà chung). `npm run check` 572/572; `npm run e2e` 36/36.
- **Khác POS cũ (cố ý):** POS cũ mặc định quà "tự tặng" chưa bật, nhân viên phải bật từng quà; bản mới tặng sẵn theo chương trình đã tick, nhân viên chỉ hạ.
- **Còn:** dùng voucher đổi điểm như mã giảm giá (làm tiếp), chọn lô quà (chưa có dữ liệu lô từ kế toán).

### 03/11 09:55 — Voucher đổi điểm dùng như mã giảm giá; đóng tồn đọng #18
- **pos-core** (`promo/loyaltyVoucher.ts`): port `TGS_Loyalty_Engine::apply_issued_voucher` — còn hiệu lực, chưa hết hạn, đủ đơn tối thiểu, đúng chủ (không có khách thì không kiểm, như cũ); giảm tiền hoặc % có trần, không quá tổng giỏ. `computePromotions` nhận `vouchers` + `customerRef`: mã nào khớp voucher thì áp voucher, không thì tra mã chương trình (đúng thứ tự POS cũ). **Khác cũ (cố ý):** chia tiền giảm ra từng mã (`discount_lines`) — bản cũ không chia nên cột CK không cộng ra tổng chiết khấu.
- **Hợp đồng:** `LoyaltyVoucher`, `GET /pos/loyalty/vouchers/{code}`, `CustomerLoyalty.vouchers` (còn dùng được), `Order.usedVouchers`.
- **Fake:** kho voucher (mỗi khách Vàng có `VC50-<stt>` còn dùng + `VCDA-<stt>` đã dùng); voucher phát khi đổi điểm vào kho; tạo đơn kiểm voucher, không dùng được thì chặn kèm lý do, dùng xong đánh dấu đã dùng + số phiếu.
- **Màn bán hàng:** ô mã giảm giá tra voucher trước (mất mạng thì áp như mã thường, server kiểm lại); khung Điểm thành viên liệt kê voucher của khách, nút **Dùng**; bill ghi "Đã dùng voucher …".
- **Docs:** `tgs_pos` docs 19 thêm bảng `loyalty_vouchers`, 2 API, hiện trạng (commit `8150e4e`).
- **Kiểm:** `loyaltyVoucher.test.ts` 3, `src/api/loyalty.test.ts` +2 (dùng → đã dùng → dùng lại bị chặn, khách khác bị chặn; voucher vừa phát dùng được), e2e +1 (Dùng ở khung điểm, gõ mã đã dùng báo lý do, bill). `npm run check` 577/577; `npm run e2e` **37/37 hai lần liền**; `npm run e2e:wp` 1/1.
- **Tồn đọng #18 đóng:** sửa tay số quà, kho quà chung đầy đủ, voucher đổi điểm — xong. Chọn lô quà gộp vào #5 (cần dữ liệu lô / HSD, cả dòng bán cũng chưa có lô). Hoàn hàng trừ điểm chờ Q5-KT câu 3 + màn trả hàng (C3).

### 03/11 10:34 — Đối chiếu yêu cầu ERP tab "Banhang-CTKM" + khôi phục tích điểm POS cũ
- **Đối chiếu** file `tgs_pos/TGS_Yeu cau_Danh gia_XD Hethong ERP_20261102.xlsx` tab Banhang-CTKM với code WP (`tgs_pos`, `tgs_selling_policy`, `tgs_shop_management`, `tgs_loyalty_points` + bridge kế toán, Viettel, báo cáo): 45 yêu cầu trong phạm vi → **9 đạt, 20 một phần, 16 chưa đạt** (~42%). Ngoài phạm vi (bên Quản trị & phân quyền): DM-001 cây tổ chức, phân quyền xem theo giai đoạn. Chi tiết từng dòng + việc gợi ý cho React / module pos: `docs/YEU-CAU-BANHANG-CTKM.md`.
- **Lỗi tìm ra + đã sửa (tgs_pos `0357351`, nhánh `react`):** từ commit `3fa55f9` (01/07) POS cũ không còn tích / trừ điểm, không phát / tiêu voucher đổi điểm — khối loyalty rơi mất khi tách `TGS_POS_Order_Handler`. Đặt lại thành `apply_loyalty_after_sale()` trong `commit_pos_sale()` (chạy cho cả đường tiền mặt và QR), thêm chặn ghi trùng theo `global_loyalty_log`; `create_order()` trả `customer_id`.
- **Kiểm:** script tích hợp trên DB LocalWP (dữ liệu tạm, dọn sạch sau chạy) 18/18 PASS: tích điểm, gọi lại không cộng trùng, đổi điểm + phát voucher, dùng voucher → `used`, khách chưa liên kết → cảnh báo, tắt `enable_pos_earn` → không cộng.
- **Sửa thêm 2 lỗi WP** (chi tiết §2, §2b của `YEU-CAU-BANHANG-CTKM.md`):
  - Bảng `global_loyalty_policy/_log` theo prefix từng site nhưng chỉ tạo một lần cho cả mạng → shop khác thiếu bảng, tích điểm không chạy. Tách `create_site_loyalty_tables()` + bổ sung ở `admin_init` theo cờ site (tgs_shop_management `d4a327b2`, nhánh `main`).
  - Voucher CTKM type 10 không ghi `total_used` / `customer_uses` → giới hạn lượt không chặn. Thêm `record_voucher_usage()` (khoá `GET_LOCK`, khách theo `blog_id:person_id`), POS gọi sau khi ghi đơn (tgs_selling_policy `8bc11c5`, nhánh `react`; phần gọi nằm trong tgs_pos `0357351`).
- **Kiểm thêm:** bảng + voucher 14/14 PASS (shop1 có bảng, lần sau chỉ đọc 1 option; ghi đúng type 10, chặn lượt 2 mỗi khách, chặn khi hết tổng); chạy lại loyalty 18/18.
- **Còn:** voucher chỉ kiểm giới hạn lúc áp mã, chưa kiểm lại lúc lưu đơn (hai quầy cùng áp lượt cuối có thể vượt 1). Chưa push (người dùng tự push).

### 03/11 11:53 — Chấm POS React theo yêu cầu Banhang-CTKM + câu hỏi cho phòng kế toán
- **`docs/YEU-CAU-BANHANG-CTKM.md`:** thêm §1b chấm từng dòng trên POS React (đạt: CTKM đa dạng, chọn nhiều CTKM, 1 bill nhiều CTKM, nhiều hình thức thanh toán, điểm theo khách; còn lại một phần / chưa — chủ yếu vì chưa có báo cáo, hoàn, HĐĐT, server thật). Thêm §1c: danh mục gốc kế toán đã có khoản mục `CPKM` / `CTCS`, nhóm hạch toán quà `NHT02`, lý do `XBA` / `XTA1.4`, hình thức `VOUCHER` (3387), chi nhánh `TGSOL` + kho sàn, cây Ngành → Nhãn → Nhóm — CTKM / kênh phải nối vào các danh mục này. §7 thêm việc React làm được ngay.
- **Phát hiện ở React:** dòng bán chỉ có tổng `promoDiscount`, không tách theo CTKM; đơn không lưu danh sách CTKM đã áp → chưa đủ cho chứng từ / báo cáo chi phí từng CTKM (tồn đọng #20).
- **`docs/CAU-HOI-KE-TOAN-BANHANG-CTKM.md` (mới):** 22 câu cho phòng kế toán, mỗi câu ghi điều đã thấy trong danh mục của họ + đề xuất + điều cần chốt; không lặp 6 câu docs 17 và 4 câu docs 19. Nguồn đã đọc: file yêu cầu 14/01 và 02/11 (3 tab), danh mục gốc `tgs-ketoan/bizcity-open-ketoan/db/seeds` (chỉ đọc).
- **Kiểm:** đối chiếu lại số liệu trích dẫn với tệp danh mục (368 kho cờ KM, 719 / 746 một kho, 2.242 khách buôn, mã ngành rác / trùng); sửa câu G3 sau khi đọc lại `pos-payment.js` (gửi thuế do nhân viên bấm, có thể để gửi sau — không phải tự phát hành mọi bill).
- **Còn:** người dùng gửi file câu hỏi (#19); làm #20.

### 04/11 04:38 — Làm hết việc không phải chờ ai: dữ liệu nền CTKM, màn sau bán, phía WP của bản sao (tồn đọng #20 + VIEC-CO-THE-LAM)
- **Dữ liệu nền CTKM (#20, đóng):**
  - `pos-core` `lineDiscountsByPromotion`: tiền giảm từng dòng tách theo chương trình, tổng các phần đúng bằng tiền giảm dòng (tiền dòng giữ nguyên như POS cũ).
  - Hợp đồng: `OrderLine.promotions`, `Order.promotions` (mã, loại, nhập mã / tự áp, tiền giảm, số quà), `Order.saleSource`.
  - Màn bán có ô **Nguồn bán** (fake = 14 giá trị POS cũ, mặc định "Gần shop").
  - Mã CTKM giới hạn lượt: fake ghi lượt khi lưu đơn và kiểm lại lúc lưu. Phía WP: `claim_voucher_usage` giữ lượt trong khoá **trước** khi ghi phiếu, ghi lỗi thì trả lượt (tgs_selling_policy `ac310d5`, tgs_pos `b4a87fb`). Đóng mục "hai quầy cùng áp lượt cuối" của 03/11 10:34.
- **Chặn quét vượt tồn ngay** (POS cũ §10.10): tồn trừ hàng ở mọi hoá đơn đang mở, báo rõ hoá đơn nào đang giữ; không biết tồn (mất mạng) thì cho thêm, cổng kiểm giỏ và server vẫn kiểm lại.
- **Màn sau bán** (menu mới trên đầu các màn React):
  - **Đơn hàng:** lọc ngày / mã / SĐT / trạng thái / nguồn; chi tiết có tiền giảm từng CTKM trên dòng, bill Z, thanh toán, in lại, hoàn hàng, chuyển dòng 0đ sang bill Z.
  - **Hoàn hàng (C3):** chọn số lượng, tiền hoàn theo số khách đã trả (hoàn nốt thì đúng số còn lại), tiền mặt / chuyển khoản, nhập lại tồn, idempotency. Cờ chờ kế toán: đơn có KM mà hoàn một phần (G1), đơn có điểm (Q5-KT câu 3). Mã phiếu `26001HT…`.
  - **Lịch sử hoàn**, **Khách hàng** (không gõ = khách mua gần đây), **Tra cứu khách** theo SĐT, **Tổng quan** (doanh thu, KM, hoàn, thực thu; theo HTTT / nguồn / CTKM / mặt hàng / giờ).
  - **Chốt ca (C4):** két phải có = đầu ca + tiền mặt bán − tiền mặt hoàn; nhập số đếm được → thiếu / thừa; còn đơn chờ QR thì chặn, chốt cưỡng bức phải ghi lý do; in phiếu chốt ca; mở ca mới với tiền đầu ca. Server không nhận đơn khi chưa mở ca. Đơn mang mã ca cũ (gửi lại sau khi tải trang) vẫn nhận.
  - **Bill Z:** dòng 0đ mã đuôi Z tự tách sang `Order.zBill` (mã đơn + Z), in kèm bill chính cùng một lượt, xem trước cả hai. Quà sữa < 24 tháng chưa tách (cần cờ tuổi hàng).
- **Phía WP (tgs_pos, nhánh `react`):**
  - **A5** `1eee5ad`: trang `pos-*` cũ đã có màn React thì 302 sang `/pos/<route>` (nhận theo file template, giữ tham số lọc).
  - **D1 / D2 / D5** `249f450`:
    - `POST /wp-json/tgs-pos/v1/ledger-mirror`: HMAC `timestamp.body`, snapshot đầy đủ, ghi đè tại chỗ giữ `local_ledger_id`, version chống bản cũ, meta / phiếu cha / danh sách id dòng như POS cũ, khách theo SĐT, vai trò bị bỏ thì xoá mềm.
    - Hàng rào ghi: chặn phiếu bán / hoàn / thu / chi, phiếu con, khách; phiếu kho vẫn ghi; chặn tăng số phiếu cũ; đóng 22 AJAX ghi.
    - Bridge kế toán không hứng bản sao: tạm gỡ filter của nó lúc ghi, không sửa plugin bên kia.
    - Docs 08 §3.2 sửa theo.
  - **D3:** đã có sẵn ở `tgs_accounting_bridge` (`TGS_Acc_Catalog_Sync`), không viết thêm.
- **F2:** `.github/workflows/ci.yml` (check + e2e + e2e:wp, Chrome) — chưa chạy thật, xem lần push đầu.
- **Lỗi tìm ra khi chạy e2e và đã sửa:**
  - Mở ca xong sang màn bán bấm F9 ngay → báo nhầm "Chưa mở ca": thông tin ca chỉ bị đánh dấu cũ chứ chưa tải lại. Nay mở / chốt ca thì tải lại bootstrap ngay; phần kiểm trước thanh toán đọc cache mới nhất.
  - Kiểm "đúng mã ca" làm hỏng luồng gửi lại sau khi rớt mạng (đơn khách đã trả bị từ chối) → chỉ chặn khi chưa mở ca.
  - Bài e2e khách hàng đếm lẫn option của ô Nguồn bán.
- **Kiểm:**
  - `npm run check` **595/595** (mới: tách theo CTKM, chặn quét vượt tồn 3, bill Z 1, fake sau bán 8, hợp đồng 1 khối 15 endpoint).
  - `npm run e2e` **41/41 hai lần liền** (mới: `backoffice.spec.ts` 3 bài, chạy riêng 3 × 3 lần); `npm run e2e:wp` 1/1.
  - PHP trên DB LocalWP: giữ / trả lượt voucher 8/8; A5 8/8; `tgs_pos/tests/test-ledger-mirror.php` **28/28**, tự dọn.
- **Còn:** #21 (C2, C5, D4 — chờ quyết làm trước hay chờ Q2 / Q3), #22 đổi hàng (G1, G2), #23 màn sửa phiếu WP bị chặn, #24 lớp chặn thứ hai ở bridge. Chưa push (người dùng tự push).

### 04/11 — Chốt Q2 (QR VietinBank) và Q3 (hoá đơn điện tử); đọc plugin `thanh-toan-chuyen-khoan`
- **Q2 = B, giữ nguyên logic:** VietQR động theo tài khoản từng shop; kiểm tiền qua API trang merchant VietinBank (khoá lấy từ F12), so mã phiếu + số tiền. WP báo PG đơn đã trả bằng gọi server ↔ server có ký HMAC. WP gom việc hỏi ngân hàng: mỗi shop tối đa một lần / 3 giây. Trả sau khi QR hết hạn: ghi nhận tay. Chia nhiều hình thức có phần QR: cho phép. "Đã thanh toán" bằng tay: thu ngân.
- **Q3 = A sửa lại:** phát hành bằng tay từ màn C5 gọi REST plugin; người mua + cờ < 24 tháng lưu trong đơn PG, đi theo bản sao; hoàn kích theo bản sao phiếu hoàn; trạng thái gửi thuế đọc từ WP. Ký hiệu: template ở admin plugin, gom nhiều shop một cụm.
- Ghi vào `tgs_pos` docs 10 (Q2, Q3), docs 08 §4.
- **Đọc plugin TTCK (chỉ đọc):** tài khoản nhận lấy từ `data/bank-accounts.json` theo `blog_id` (không lấy DB); bảng `{prefix}ttck_payments` giữ payload đơn chờ; `settle` chỉ đánh dấu đã trả, POS cũ chỉ ghi phiếu bán SAU khi trả (không giữ tồn lúc chờ); "Đã thanh toán" tay không ghi ai bấm / bằng chứng; mã hết hạn thì server từ chối cả bấm tay; không có webhook VietinBank, không giới hạn tần suất phía server.
- **Còn:** người dùng duyệt thiết kế C2 rồi mới code.

### 04/11 — Bản gọn câu hỏi cho phòng kế toán
- Viết `docs/CAU-HOI-KE-TOAN-GON.md`: cùng 22 câu A–H của bản đầy đủ, mỗi câu còn đề xuất + điều cần chốt, bỏ số liệu danh mục và chữ kỹ thuật; viết cho nhân viên kế toán công ty, không phải đội code. Sau đó viết lại thành văn nói (em – anh chị).
- **Còn:** người dùng gửi bản gọn (#19).

### 05/11 — Đọc biên bản họp kế toán 04/11, đánh dấu câu đã trả lời
- Đọc `docs/Bien_ban_hop_04-11-2026_BTsoft.pdf` + `docs/Meeting - Hỏi đáp 04.11.docx`.
- `CAU-HOI-KE-TOAN-GON.md` và bản đầy đủ: thêm dòng "Họp 04/11" dưới mỗi câu. Đã trả lời A4 (voucher đổi điểm = chiết khấu), D2 (cha – con = nội bộ, một mã vừa khách vừa NCC); một phần A2, A3, C1, C2, C3, D1, F1, G1, G2; H1 chuyển kế toán; 10 câu chưa chốt.
- `YEU-CAU-BANHANG-CTKM.md` §1d: những gì React đã làm đúng + 10 điểm mới (K1–K10) phải tính khi code: bỏ mã đuôi K/M/Q/Z, giá tròn 500đ, trả hàng theo MST + hạn là tham số, shop mang MST, luồng SO → xuất kho → phiếu bán, voucher 3 loại, phê duyệt cấu hình được.
- Tồn đọng: #22 cập nhật; thêm #25 (Bill Z theo đuôi SKU). Câu chờ: KT-BH thu hẹp lại, thêm K6, K7.
- Chưa sửa code.

### 06/11 — Trả lời nghiệp vụ 05/11; C2 màn QR chuyển khoản; hợp đồng bản sao local_ledger (docs 20)
- **Trả lời 05/11** (form `docs/TRA-LOI-NGHIEP-VU.json`) ghi vào `CAU-HOI-KE-TOAN-GON.md` (bảng "Trả lời của Hoàng" + đề xuất G2) và `YEU-CAU-BANHANG-CTKM.md` §1d. Đổi hướng: không có nợ quà, không báo cáo quà không phát, voucher một lần / nhiều voucher một đơn, hạn mức CTKM theo shop, copy đơn chạy lại CTKM.
- **C2 QR (QRa–c duyệt):**
  - Hợp đồng `openapi/pos.yaml`: `Order.qr` (OrderQr, QrManualConfirm), `POST /pos/orders/{id}/qr/renew`, `POST /pos/payments/qr/notify` (máy chủ ↔ máy chủ, HMAC), chia tiền tối đa một phần QR (`validateSplitParts`).
  - Fake module pos `src/mocks/qr.ts`: giữ tồn 5 phút; hết hạn nhả tồn nhưng đơn vẫn chờ; bấm tay trong ngày + đủ hàng; ngân hàng báo có sau hạn luôn nhận (thiếu hàng → `oversold`); PAYMENT_MISMATCH / QR_EXPIRED / CONFLICT. Fake cổng WP `src/mocks/handlers/group-b/qrGateway.ts` + sao kê giả `__bank`.
  - React: `src/api/qrGateway.ts`, `QrDialog` (mã, nội dung, đếm ngược, 3 giây hỏi trạng thái, "Đã thanh toán" có ghi chú, "Tạo mã mới", "Huỷ đơn", "Đóng" để đơn chờ), phím **F7**, chia tiền có dòng QR (dòng cân bằng QR → thẻ → tiền mặt như POS cũ), nút "Mở QR" ở chi tiết đơn.
  - WP `tgs_pos`: `includes/class-tgs-pos-qr-gateway.php` (REST `tgs-pos/v1/qr…`; sao kê gom mỗi shop 1 lần / 3 giây bằng GET_LOCK + transient; báo module pos trước rồi mới đánh dấu trả khi bấm tay; ngân hàng báo có mà không báo được → hàng đợi + cron mỗi phút; mã hết hạn có tiền về → ghi tay kèm giao dịch; phát `tgs_pos_qr_manual_confirmed` như POS cũ); `TGS_POS_VietinBank_Check::search_today()`; vỏ React truyền `wpRest` + `wpNonce`.
- **Hợp đồng bản sao** `tgs_pos/docs/ke-hoach-react-api/20-hop-dong-ban-sao-local-ledger.md`: từng cột POS cũ ghi cho đơn bán (10 / 7 / 2 / bill Z / dòng hàng / meta / advance_meta / khách) và phiếu hoàn (11 / dòng / 8 / đổi hàng), định dạng số phiếu, phần không cần giống byte. Sửa endpoint bản sao theo đó: meta ghi `user_id` + `is_deleted = 0`; khách lẻ `{"guest": true}` → dòng `CUS-GUEST` dùng chung; SĐT 84… → 0….
- **Kiểm:** `npm run check` 605/605; e2e 45/45 (thêm `e2e/qr.spec.ts` 4 bài; `split.spec.ts` sửa theo dòng cân bằng QR); e2e:wp 1/1; `src/api/qr.test.ts` 10 bài; PHP trên DB LocalWP: `tests/test-qr-gateway.php` 24/24, `tests/test-ledger-mirror.php` 31/31.
- **Còn:** #26 bộ dựng bản sao mẫu + so khớp với đơn POS cũ; #27 `TGS_POS_API_URL`; câu KT-BH còn mở (A2, G2…).

### 07/11 — Chính sách theo PHASE-031 (Policy Registry & Rule Contracts) — phần plugin / POS
- Đọc PHASE-031 + ADR-0031 của open-ketoan (sếp chốt 07/11): module giữ nội dung, Registry giữ phong bì có phiên bản, plugin dùng bản đã phát hành và gửi `policyRefs`, cửa nạp L4b kiểm mềm. **Không sửa mã open-ketoan** (sếp đang làm W1).
- `tgs_selling_policy` (nhánh `policy-registry`):
  - Sổ phiên bản CTKM `{base_prefix}global_selling_policy_versions`: đổi nội dung = bản mới bất biến, băm sha256; đóng bản không hở, không chồng; dừng = retired; lượt dùng không sinh bản.
  - API `GET tgs-selling-policy/v1/policies?blog_id=&at=` đúng khuôn `GET /api/v1/policies`; thêm `/policies/{id}/versions`, `/rule-contracts`.
  - `pos-policies` mang `policyKey / policyVersion / contentHash / ruleContract`.
  - Không bỏ đường "lưu là hiệu lực ngay": người giữ plugin cố ý bỏ quy trình duyệt.
- `tgs_pos_react` (nhánh `policy-refs`):
  - Hợp đồng: `PolicyRef`, `LinePolicyRef`, `PolicyFinding`; `OrderDraft.policyRefs`, `Order.policyRefs / policyFindings`, `OrderLine.policyRef`, `OrderPromotion.policyKey / policyVersion / contentHash`.
  - `pos-core`: `policyRefsOf`, `checkPolicyRefs` (POL-REF-000 / POL-REF-001 / POL-STALE-001).
  - Máy bán gửi bản đã dùng; fake trả `policyRefs` + cảnh báo, không chặn đơn.
- Golden **T031-RC-1** của sếp chạy trên engine POS: đạt (1→0, 2→1, 3→1, 4→2, 5→2, 6→3).
- Tài liệu `docs/POLICY-REGISTRY-TGS.md`:
  - việc đã làm ↔ mã PHASE-031;
  - ánh xạ 9 loại CTKM → Rule Contract;
  - đề xuất bảng reasonCode cho kế toán trưởng — phát hiện: Core đặt `XTA1.4` tính theo giá bán, trái A3 (quà theo giá vốn) → dùng `XQUA` hoặc bỏ cờ;
  - dòng giữ chỗ S031-16 đề nghị.
- **Kiểm:**
  - `npm run check` 617/617.
  - e2e 45/45: 4 bài chập chờn khi chạy 8 luồng, chạy lại đạt.
  - PHP `tests/test-policy-registry.php` (21 ca) **chưa chạy**: site thegioisua trên LocalWP máy này đang tắt.
- **Còn:** #28.

### 09/11 — Làm nốt phần còn thiếu để thử trọn POS React: C5 hoá đơn, #22 đổi hàng, D4 dự phòng, #26 bộ dựng bản sao, môi trường thử
- **C5 hoá đơn điện tử** (dùng nguyên AJAX của `tgs-viettel-invoice`, không sửa plugin đó):
  - `tgs_pos`: `GET tgs-pos/v1/einvoice/sale/{orderId}` → id phiếu bán / bill Z bản sao, cờ `fallback`.
  - React: `EinvoiceDialog` (chờ bản sao, nhập người mua + kiểm MST 10/13 số, bỏ dòng quà, xác nhận hàng dưới 24 tháng, nút Gửi lại). Mở từ màn kết quả ("Hoá đơn VAT") và chi tiết đơn.
  - Hợp đồng: `InvoiceBuyer`, `POST /pos/orders/{id}/invoice-buyer`.
- **#22 hoàn / đổi hàng:**
  - Hạn hoàn 3 ngày (tham số `returnPolicy.days`); quá hạn phải có người duyệt + ghi chú.
  - Hoàn ở shop khác chỉ khi cùng MST; tra đơn theo mã trên mọi shop. Ghi phiếu ở shop nhận trả (đề xuất G2).
  - Quà phải trả kèm hàng chính theo tỉ lệ (`requiredGiftReturns`, làm tròn xuống).
  - Đổi hàng = phiếu hoàn + đơn mới trong một lệnh `POST /pos/exchanges`; phần hoàn trừ vào đơn mới bằng hình thức `doi_tru` (kind `offset`); đơn mới phải ≥ tiền hoàn.
- **D4 chế độ dự phòng:**
  - API kế toán lỗi 3 lần liền → bật dự phòng (hoặc bấm "Bán dự phòng"). Đơn dựng trên máy (`buildLocalOrder`, cùng engine), vào hàng đợi IndexedDB + gửi WP.
  - `tgs_pos`: `POST/GET tgs-pos/v1/fallback-orders` → ghi `local_ledger` tạm (entity `fallback_order`) → hoá đơn phát hành được trong ngày.
  - Sống lại → phát lại cùng id / khoá, có `offlineCreatedAt`; bản sao chính thức ghi đè bản dự phòng, giữ `local_ledger_id` (hoá đơn đã phát hành vẫn gắn đúng phiếu). Bản dự phòng gửi muộn không đè bản chính thức.
- **#26 bộ dựng bản sao** (PHP `TGS_POS_Order_Mapper::to_mirror`, theo docs 20): phiếu bán 10, phiếu thu 7 theo từng hình thức, phiếu xuất 2 (mã PX giữ nguyên khi ghi lại), bill Z, dòng hàng giá trước thuế, khách theo SĐT; mã hàng lạ → 422.
- **Môi trường thử:** `tgs_pos/tests/setup-localwp.php` dựng LocalWP trống: tạo blog 2 `shop2`, bật mạng 5 plugin, tạo bảng theo blog, bật React cho blog 2.
- **Kiểm:**
  - `npm run check` 640/640; e2e 48/48 (thêm `e2e/after-sale.spec.ts`: hoá đơn VAT, đổi hàng, bán dự phòng).
  - PHP trên LocalWP: `test-policy-registry` 21/21, `test-ledger-mirror` 31/31, `test-qr-gateway` 24/24, **mới** `test-fallback-mapper` 23/23 (dọn sạch dữ liệu tạm).
- **Chưa commit:** máy chưa có tên / email git (#29).
- **Còn:** #11 (3 việc WP), #22 (chờ duyệt G2/G1), #26 (phiếu hoàn + so khớp đơn cũ), #28, #29.

### 09/11 (tối) — Commit 3 repo; mở PHASE-032 bên open-ketoan theo chỉ đạo sếp
- Commit (tác giả Võ Hoàng): `tgs_pos_react` `d06cc55` (nhánh `policy-refs`), `tgs_pos` `1da9ed1` (`react`), `tgs_selling_policy` `1d06be2` (`policy-registry`) — chờ push + mở PR.
- Sếp chỉ đạo: sếp làm nền (Registry, Rule Contract, API); phần UI / UX, luồng, xử lý chi tiết thì mình làm trong open-ketoan qua nhánh PR, bản mẫu duyệt trước.
- open-ketoan nhánh `docs/phase-032-ban-hang-chinh-sach-pos` (chỉ tài liệu): `docs/phases/PHASE-032-BAN-HANG-CHINH-SACH-KENH-POS/` — README, 00 (D032-1..7, Q032-1..6, đợt W0–W4, đề xuất Core P032-1..4), 10 (luồng), 40 (S032-1..17), bản mẫu `mockups/ban-hang-chinh-sach.html` 4 màn.
- Không đụng tệp sếp đang giữ chỗ (W2b: `rule-contracts/**`, `policy.routes.ts`, `core/policies.ts`). `nhan-viec kiem` đạt; selfcheck chỉ còn đỏ tệp `docker-compose.override.yml` bị gitignore trên máy (không thuộc repo).
- **Hướng mới:** `tgs_selling_policy` thành cầu tạm; đích là POS lấy chính sách từ Core (S031-16).
- **Còn:** push nhánh + mở PR cho sếp duyệt bản mẫu; chờ Q032-1 (khoá module `ban-hang` trùng phân hệ cũ), Q032-2 (chỗ đặt Rule Contract mới), Q032-3 (giá dòng trong evaluate), Q032-4 (cộng dồn hay áp riêng).
- 09/11 (khuya): Hoàng chốt quà kèm mua làm giống Core (`XTA1.4`). Từ nay làm việc trong open-ketoan theo `docs/HUONG-DAN-LAM-VIEC.md` (phiếu nghiệm thu Đã chốt trước khi code, quy ước giao diện §7). PHASE-032 thêm đề xuất trả lời Q032-1..4, S032-18 (phiếu nghiệm thu); bản mẫu theo §7. Nhánh `docs/phase-032-ban-hang-chinh-sach-pos` đã gộp main, `nhan-viec kiem` đạt.
- 09/11: đã push nhánh `docs/phase-032-ban-hang-chinh-sach-pos` lên open-ketoan (`cd03e762`, đã gộp main). Chờ mở PR cho sếp duyệt bản mẫu + D032 / Q032-1..4.
- 09/11: PHASE-032 sửa lại theo hướng tự chủ: W0 chốt luôn (D032-1..7, Q032-1..4 theo phương án đề xuất, khoá module `chinh-sach-ban`), tài liệu viết thuần nghiệp vụ, không xưng hô. Push `42fd04d2`. Bước kế: phiếu NT-BH-001 (chốt với kế toán) → giữ chỗ W1 → code màn CTKM.

### 09/11 — Dựng open-ketoan bằng Docker trên máy + nối WP LocalWP (đang làm)
- Docker Desktop báo "Windows hypervisor is not running": phần cứng đủ (ảo hoá firmware, SLAT, DEP), Hyper-V / WSL / VirtualMachinePlatform đã bật, nhưng `hypervisorlaunchtype Off`. Đã đặt `bcdedit /set hypervisorlaunchtype auto` → **cần khởi động lại Windows**.
- open-ketoan: nhánh `docs/phase-032-…` gộp `origin/main` trên máy (`dbe1864a`, chưa đẩy) để dựng đúng code mới nhất; `nhan-viec kiem` ĐẠT.
- Cấu hình riêng trên máy (gitignore): `.env` thêm `CORS_ORIGINS` cho `thegioisua.local` / `shop2.thegioisua.local`, `WP_SSO_SECRET` (***), `WP_SSO_LOGIN_URL`; `docker-compose.override.yml` thêm `shop2.thegioisua.local:host-gateway`.
- Script trong scratchpad: `len-ketoan.sh` (bật Docker → `docker compose up -d --build` → chờ `/system/health/ready` → nối WP) và `wp-noi-ketoan.php` (bật Cổng kế toán toàn mạng, lưu `tgs_acc_bridge_config` = `http://localhost:8088` + `SEED_API_KEY` + khoá SSO, gọi thử branches / bank-accounts / posting reasons / policies / rule-contracts).
- Lưu ý: chưa có module `pos` bên open-ketoan → `/api/v1/pos/*` chưa test thật được; test được phần danh mục, chính sách (PHASE-031) và đẩy chứng từ qua Cổng kế toán.

### 09/11 (chiều) — Docker chạy được; PHASE-033 module `pos` W1 trong open-ketoan (trên máy, chưa commit / push)
- Sau khi khởi động lại máy: hypervisor chạy, `docker compose up -d --build` đạt, API `ready`. WP LocalWP nối được kế toán qua Cổng kế toán (bật toàn mạng, `tgs_acc_bridge_config` → `http://localhost:8088`, khoá API + khoá SSO = ***): đọc được chi nhánh, ngân hàng, lý do, chính sách, Rule Contract.
- open-ketoan nhánh `feat/phase-033-module-pos` (tạo từ nhánh PHASE-032 đã gộp main), theo `docs/HUONG-DAN-LAM-VIEC.md`:
  - Tài liệu `docs/phases/PHASE-033-MODULE-POS-MAY-BAN/` (README, 00 kế hoạch: D033-1..11, ánh xạ 31 đường `/pos/*` → Core, đợt W1–W4, đề xuất P033-1..4; 40 checklist) + phiếu `docs/nghiem-thu/ban-hang/NT-BH-004-pos-don-ban-tai-quay.md` (Nháp, có Kết quả chạy).
  - `modules/pos`: `GET /api/v1/m/pos/bootstrap`, `POST …/sequences/reserve`, `POST …/orders` (đơn → chứng từ `sale` qua `ctx.ledger.submit` cùng giao dịch), `GET …/orders/:id`. W1 nhận tiền mặt / chia tiền / giảm tay; CTKM, quà, điểm, QR, ghi nợ bị chặn rõ (`NOT_SUPPORTED_YET`).
  - Kiểm: test thuần 16/16 (gồm 15.996 ca tách thuế khớp `pos-core`), `apps/api/test/nt-bh-004-pos-don-ban.test.ts` 9/9, `bizcity module check pos` ĐẠT, `kiem-chuan.sh` ĐẠT, `npm run typecheck` 0 lỗi, `npm test` toàn bộ 212 tệp / 1.745 ca đạt (CSDL test); selfcheck còn đỏ SC-SIG-1 ở 3 tệp phase (chờ dấu chủ dự án khi duyệt PR — không ký thay), tệp override riêng trên máy, và SC-SIG-1/2 ở PHASE-028 có sẵn từ main.
  - Docker: module `pos` migrate + sync + active; đơn thật `HD2611000001` 324.000 → chứng từ `sale` chờ duyệt ACC14.
- Bước kế: phòng kế toán chốt NT-BH-004; máy bán nối thật (S033-8: gốc API `/api/v1/m`, `branchCode` trong thân đơn, đổi vé WP ở `/api/v1/auth/wp-sso`, đọc `details.reason`).

### 10/11 — Bỏ phase tự tạo ở open-ketoan; kế hoạch chuyển về repo này
- Sếp đã dùng số phase 032 (trên `main`: Inventory engine giá vốn kho), 033, 034 → không tạo phase ở open-ketoan nữa, sếp đặt phase. Tài liệu kế hoạch của nhóm POS chuyển về đây:
  - `docs/module-pos/` (từ PHASE-033 cũ): README, 00 kế hoạch, 40 checklist — mã đổi `D-MP-*`, `S-MP-*`, `P-MP-*`, `T-MP-*`.
  - `docs/chinh-sach-ban/` (từ PHASE-032 CTKM cũ, kể cả bản mẫu `mockups/ban-hang-chinh-sach.html`) — mã đổi `D-CS-*`, `Q-CS-*`, `S-CS-*`, `P-CS-*`.
- open-ketoan: nhánh mới `feat/module-pos-w1` từ `origin/main` mới nhất, chỉ gồm `modules/pos/`, `apps/api/test/nt-bh-004-pos-don-ban.test.ts`, `docs/nghiem-thu/ban-hang/NT-BH-004-…` và `package-lock.json` (workspace mới) — không đụng `docs/phases` nên gộp main không còn vướng. Chưa commit.
- Mã lỗi module đổi sang `POS_*` (R-ERR-6). SC-ERR-2 còn báo 4 chỗ cho tới khi Core khai họ `POS_*` vào `ERROR_REASONS` (đề xuất P-MP-5).
- Kiểm lại trên main mới: test module 16/16, NT-BH-004 9/9, `bizcity module check pos` ĐẠT, `kiem-chuan.sh` ĐẠT. Selfcheck đỏ SC-FLOW-1, SC-MOD-2, SC-SIG-1 có sẵn trên main gốc (không do mình).
- Bản cũ còn giữ: stash `PHASE-033 W1 truoc khi chuyen tai lieu (09/11)` trên nhánh `feat/phase-033-module-pos`; nhánh cũ `docs/phase-032-ban-hang-chinh-sach-pos` vẫn có trên GitHub (đã push 09/11, chưa mở PR) — nên xoá.

### 10/11 — Mã số cha – con: máy bán theo ô Gửi lên thuế / Biến thể, bỏ đọc đuôi mã (trên máy, chưa commit)
- Căn cứ: `tgs_shop_management/docs/ma-hang-so-va-bien-the.md` và các commit 09–10/11 ở tgs_pos (`0798450`, `5a19fdb`, `2bfcf11`), tgs_selling_policy, tgs_shop_management; kế toán 0092–0094. Mã hàng chỉ còn là số; nghĩa của đuôi cũ (Z, Q, B, T, K, M) nằm ở ô **Biến thể**; ô **Gửi lên thuế** là căn cứ duy nhất để tách khỏi thuế.
- Hợp đồng `openapi/pos.yaml`:
  - `Product`: bỏ `isGift`; thêm `itemId`, `parentItemId`, `variant`, `sendTax`.
  - `OrderLine`: thêm `itemId`, `sendTax` (chụp lúc bán).
  - `Order`: thêm `giftTaxWarnings`; `Bootstrap`: thêm `giftTaxMode` (`warn` | `block`); mã lỗi mới `GIFT_TAX_SKU` (422).
- Luật (một chỗ dùng chung cho server giả và bán dự phòng):
  - `src/core/zBill.ts`: tách bill Z theo `sendTax = false`, đúng `TGS_POS_Order_Handler`. Có dòng không gửi thuế mà thu tiền thì không tách gì; dòng đó ở bill chính, mang cờ không gửi thuế.
  - `src/core/giftTax.ts`: quà phải là mã không gửi thuế (`TGS_POS_Gift_Tax_Guard`). Chế độ cảnh báo: đơn vẫn ra, màn kết quả báo thu ngân. Chế độ chặn: từ chối và nêu mã sai.
  - `productUnits`: biến thể Nội bộ luôn bán 0đ ở mọi ĐVT (như `pos-cart.js`).
- Màn hình:
  - Màn gửi thuế đọc `is_no_tax` (WP đã đổi từ `is_sku_ends_z`): dòng không gửi thuế hiện nhãn và bị khoá.
  - Giỏ hàng mang `variant` / `sendTax`; danh mục lưu trên máy thiếu ô mới thì tải lại.
- Dữ liệu mẫu: `products.json` điền ô theo đúng luật migration WP `2026_11_09_000100` (7.626 mã: 100 Nội bộ, 151 Kẹp quà, 155 Theo chương trình, 84 Cận date…). Lần xuất sau, `export-fixtures.mjs` đọc thẳng `variantCode` / `sendToTax` / `itemId` từ feed kế toán.
- Kiểm:
  - `vitest` 40 tệp / 650 ca đạt (thêm: mã số Nội bộ sang bill Z; mã còn đuôi Z mà gửi thuế ở lại bill chính; mã không gửi thuế có tiền không tách; quà mã có gửi thuế ở 2 chế độ; danh mục lưu cũ).
  - `tsc`, `eslint` sạch; e2e khuyến mãi + màn sau bán 10/10.
- Còn:
  - Quà sữa dưới 24 tháng tự sang bill Z cần cờ tuổi hàng từ danh mục.
  - Hoàn hàng chưa có cờ `tax_excluded` trong hợp đồng.
  - Phía kế toán: module `pos` cần view đọc có `variant_code` / `send_to_tax` / mã cha (đề xuất P-MP-6, ghi vào `docs/module-pos`).

### 10/11 — Kế toán đọc ô Biến thể / Gửi lên thuế (open-ketoan, nhánh `feat/module-pos-w1`, trên máy, chưa commit)
- Core (đóng góp, P-MP-6): migration `0096` mở `item_id`, `variant_code`, `send_to_tax` ra khung nhìn `bizcity_read.products` (thêm cột cuối, giữ RLS và chặn ghi); kiểu ở `packages/platform/src/db/types.ts`; test `read-views.test.ts` (Nội bộ luôn không gửi thuế). Số migration lấy lúc gộp: có thể trùng dải 0092–0095 đang giữ chỗ của nhánh biến thể sản phẩm.
- Module `pos`: danh mục đọc `itemId` / `variant` / `sendTax`; hàng Nội bộ giá khác 0 → 409 `POS_PRICE_CHANGED`; hàng 0đ không gửi thuế (bill Z) → 400 `POS_NOT_SUPPORTED_YET` kèm danh sách mã (W1 chưa ghi sổ bill Z); hàng không gửi thuế có tiền bán như dòng thường, đơn ghi `sendTax = false`; dòng chứng từ mang `itemId`. NT-BH-004 thêm lệch chuẩn 12–13.
- Kiểm: test module 21/21, NT-BH-004 10/10, `read-views` 5/5, `module check pos` ĐẠT, `kiem-chuan` ĐẠT; cả bộ test open-ketoan 222 tệp đạt, 1 bỏ qua. Thử thật Docker: bill Z bị chặn đúng mã, đơn có hàng không gửi thuế có tiền ra `HD2611000003`.
- Còn: selfcheck SC-ERR-2 (chờ P-MP-5), SC-SIG-1 trên `0096` (dấu chủ dự án khi duyệt); dòng CLAIMS phải gộp vào `main` trước khi commit code.

### 10/11 — S-MP-8: máy bán nối module `pos` của kế toán (trên máy, chưa commit)
- Máy bán (`src/api`): gốc API kết thúc `/m` (`TGS_POS_API_BASE` / `VITE_API_BASE` = `<kế toán>/api/v1/m`) thì:
  - đăng nhập đổi vé WP ở `/api/v1/auth/wp-sso` của Core, không dùng vé giả; Core không cấp refresh token, hết phiên mở lại /pos/;
  - lỗi `details.reason = POS_*` đổi về mã hợp đồng (`POS_PRICE_CHANGED` → `PRICE_CHANGED`, `info` làm details);
  - bootstrap gửi `?branch=`, đơn gửi `branchCode` (module chưa đọc header X-Branch; hợp đồng thêm hai trường này).
- Chạy hỗn hợp: `VITE_API_REAL=posModule` → riêng 4 đường module (bootstrap, cấp số, tạo đơn, xem đơn) đi kế toán thật, còn lại vẫn giả (danh mục, giá, tồn, khuyến mãi chưa có ở kế toán).
- Trang vỏ WP (`tgs_pos/includes/class-tgs-pos-react-shell.php`): vé ký bằng khoá của Cổng kế toán khi không có `TGS_POS_SSO_SECRET`; vé mang `tenant`, `login`, quyền `documents:read` / `documents:write` khi gốc API là module; mã chi nhánh theo `TGS_Acc_Source::shop_code` (`tgs_site_code` nay là mã kho).
- Kiểm: 9 ca mới (`ketoanModule.test.ts`), cả bộ 41 tệp / 659 ca, `tsc`, `eslint` sạch. Thử thật Docker đúng các bước máy bán: phiên từ vé WP → bootstrap CN01 → đơn `HD2611000004` → gửi lại trả đơn cũ → lệch tổng 409 → cấp số 3 phiếu.
- Còn: thử trên trình duyệt (LocalWP + bản build hỗn hợp); quyền riêng cho máy bán thay `documents:write` (đề xuất P-MP-7).

### 10/11 — Môi trường thử S-MP-8: LocalWP shop2 ↔ kế toán Docker, dữ liệu hai bên giống nhau
- Kế toán Docker (đơn vị `demo`, chi nhánh duy nhất `CN01`): nạp đủ 7.626 mã của `src/mocks/fixtures/products.json` — tên, ĐVT, mã thuế theo thuế suất (5 → R05, 8 → R08, 10 → R10, 0 → KCT, chưa khai → trống), biến thể, gửi lên thuế đúng như bộ mẫu; 443 mã con gắn mã cha (mã bỏ đuôi chữ); 300 khách `kh-0001…kh-0300` cùng tên / SĐT với khách giả của máy bán. Đối chiếu từng mã: không lệch. Nguồn ghi `source_system = pos-test`.
- LocalWP: `shop2.thegioisua.local` bật POS React (`tgs_pos_engine = react`); `wp-config.php` thêm `TGS_POS_API_BASE = http://localhost:8088/api/v1/m`; bản build `VITE_API_MODE=hybrid VITE_API_REAL=posModule` (bootstrap, cấp số, tạo đơn, xem đơn đi kế toán; danh mục, khách, tồn, khuyến mãi vẫn giả nhưng cùng dữ liệu).
- Đã kiểm: vé trang vỏ WP ký bằng khoá Cổng kế toán → `wp-sso` 200, quyền `documents:read` / `documents:write`; CORS cho `shop2` (http / https) đủ header máy bán. Shop2 chưa có mã chi nhánh nên máy không gửi `branchCode`, kế toán tự chọn `CN01`.
- Gỡ: xoá dòng `TGS_POS_API_BASE` trong `wp-config.php`, đặt lại `tgs_pos_engine = legacy` cho shop2 (Quản trị mạng → POS React).

### 10/11 — Đọc toàn bộ tài liệu open-ketoan; sửa module `pos` theo lượt rà độc lập (trên máy, chưa commit)
- Sổ tay code chuẩn: `docs123/open-ketoan-chuan-code/` (00 mục lục + checklist, 01–09 theo nhóm tài liệu: CANON, rules, hợp đồng, ADR, nghiệp vụ, phase, hướng dẫn, API / review).
- Rà độc lập nhánh `feat/module-pos-w1`: kiến trúc đúng (một cửa `ctx.ledger.submit` cùng giao dịch, chỉ đọc `bizcity_read.*`, `mod_pos` có RLS, `docKey` ổn định, không số tài khoản). Đã sửa:
  - action khai `errors` (STD-ACT-8); đơn giá chứng từ là giá chưa thuế trước giảm (trước đây trừ chiết khấu hai lần);
  - khoá chống gửi đồng thời theo id đơn / số phiếu, lỗi trùng CSDL → `POS_CODE_TAKEN`; cùng id khác nội dung → `POS_ORDER_ID_REUSED`; xem đơn theo mã phiếu kèm chi nhánh;
  - chi tiết lỗi đặt cạnh `reason` (danh sách ở `items`; máy bán đọc theo khuôn mới); bảng `mod_pos.order_lines` lưu `item_id` (migration module `0002`);
  - họ 17 mã `POS_*` khai vào `ERROR_REASONS` + BIZCITY-ERRORS 1.7.0-draft (SC-ERR-2 xanh); chứng từ mẫu `modules/pos/examples/` (event check L1–L5 đạt trên Docker).
- Kiểm: NT-BH-004 12/12, module 21/21, read-views 5/5, `module check pos` ĐẠT, accounting-check AC-1…5 PASS, typecheck sạch; máy bán 660 ca; chạy thật Docker đơn `HD2611000009` đúng đơn giá / giảm, 2 dòng `order_lines`.
- Tách ba PR (tài liệu → Core → module): `docs/module-pos/50-TACH-PR.md`. Chặn gộp: dòng CLAIMS chưa ở `main` (cần tài khoản GitHub), NT-BH-004 chưa chốt, `package-lock.json` thuộc dòng MH22, dấu chủ dự án trên `0096`. Đề xuất mới P-MP-8 (khuôn số / cấp dải), P-MP-9 (che dữ liệu cá nhân trong bằng chứng).

### 10/11 tối — Chốt câu hỏi, quyền riêng máy bán, PR giữ chỗ open-ketoan
- Chốt (60-CAU-HOI-CHOT.md): B1 tài khoản quà làm động theo loại chương trình; B4 quà mã Z (hàng < 24 tháng) không lên thuế; B5 định khoản voucher do kế toán đặt; C1 làm quyền riêng.
- Quyền riêng máy bán `pos:sell` (P-MP-7): module khai trong manifest, 4 action dùng `pos:sell`; Core `wp-sso.ts` nhận quyền module trong vé; trang vỏ WP (`tgs_pos`) gửi vé chỉ mang `pos:sell`. Thử thật từ WP: phiên `pos:sell` → bootstrap 200, đơn HD2611000010, chứng từ Core 403.
- open-ketoan: gộp `main` mới (migration đổi 0096 → 0100); PR A (2 dòng CLAIMS + chữ chốt BIZCITY-ERRORS / DATA) đã đẩy nhánh `docs/claim-module-pos-w1`, chờ mở PR và chủ dự án gộp; PR B / C chỉ commit sau khi PR A vào `main` (R-FLOW-1).
- Core có tài liệu mới `nghiep-vu/18`: bỏ "lý do hạch toán" khỏi người dùng, tài khoản theo quy tắc ACC92 — áp khi làm quà / khuyến mại.

### 11/11 — PDF gửi kế toán; W2 hoàn / đổi / huỷ / khách nối module kế toán
- PDF `docs123/gui-ke-toan/Nghiep-vu-ban-hang-POS-da-chot-can-chot-2026-11-11.pdf` (9 trang, viết cho phòng kế toán): luồng bán, thuế, thanh toán, khuyến mại, hoàn / đổi / huỷ, phân quyền; bảng đã chốt kèm nguồn (họp 04/11, trả lời 05/11 / 10/11 chưa được kế toán xác nhận), chỗ tự mâu thuẫn X1 (quà 64184 vs động) / X2 (voucher), câu cần chốt có cột ý kiến.
- open-ketoan: PR A đã gộp; gộp `main` (204 commit) — migration khung nhìn đổi 0100 → 0102; PR sửa phạm vi (`docs/claim-module-pos-w1-pham-vi`: 0102, package-lock.json, dòng W1–W2, BIZCITY-ERRORS 1.8.0-draft), PR B (`feat/pos-core-doc-bien-the-ma-loi`, thêm 11 mã W2), PR C (`feat/module-pos-w1`, W1 + W2) đã đẩy, chờ mở PR / gộp. Cả bộ test open-ketoan trên main mới: 237 tệp đạt.
- W2 module `pos`: hoàn (`sale_return` nối đơn gốc, TM / CK), đổi hàng (đối trừ `offsets`), huỷ đơn chờ thanh toán, tra đơn, khách (tìm SĐT / tên không dấu, đơn của khách); quyền `pos:return`, `pos:cancel`; NT-BH-005 10/10, test thuần 30/30; thử thật từ WP sang Docker đạt.
- Máy bán: 10 đường W2 nối module; chi nhánh gửi kèm (`withModuleBranch`); đổi hàng dùng mã tiền mặt của danh mục (trước viết cứng `cash`, sai với module). 41 tệp / 662 ca, tsc / lint sạch. Trang vỏ WP: vé thêm `pos:return`, `pos:cancel`.
- Tách lại: S-MP-12 khuyến mại / quà (vướng NT-BH-003, quyền catalog:read cho evaluate, action Chương trình bán cho module).

### 12/11 — Bản sao sổ ở website (kế toán → WP) chạy thật; cầu nối kế toán bỏ qua bản sao
- open-ketoan: PR #314 (giữ chỗ) và #316 (module POS W1–W2) đã vào `main`. Dòng giữ chỗ mới `docs/claim-module-pos-ban-sao-wp` (xoá dòng Core W1 đã xong, dòng module chuyển sang đợt bản sao) đã đẩy, chờ mở PR và merge — code bên open-ketoan để trên nhánh `feat/module-pos-ban-sao-wp`, chưa commit (R-FLOW-1).
- Module `pos` phát sự kiện `pos.order.recorded`, `pos.return.recorded`, `pos.order.cancelled` (outbox, cùng giao dịch với chứng từ; kèm tên thu ngân). App Core `tgs-wp` nhận các sự kiện đó và gửi webhook ký HMAC; địa chỉ đặt theo môi trường bằng `APP_WEBHOOK_URL_TGS_WP`.
- `tgs_pos` (nhánh `react`, 89b87f6): cửa nhận `POST /wp-json/tgs-pos/v1/ketoan-events` — kiểm chữ ký bằng `TGS_KETOAN_WEBHOOK_SECRET`, tìm shop theo mã chi nhánh, ghi bản sao bằng bộ ánh xạ đơn có sẵn; huỷ đơn → xoá mềm; phiếu trả → hàng chờ; bảng hàng nhận chống ghi trùng. Tuỳ chọn `tgs_pos_branch_code` đặt tay mã chi nhánh kế toán cho từng shop.
- `tgs_accounting_bridge` (nhánh `fix/bo-qua-ban-sao-pos`, df4bbde): các đường đọc (phiếu thu / chi, chứng từ NCC, điều chỉnh, xoá, đổi, `only_approved`) bỏ qua dòng `local_ledger_source_id = 'pg:…'`; hứng thời gian thực cũng bỏ qua khi đang ghi bản sao. Chờ người phụ trách cầu nối xem lại.
- Thử thật LocalWP + Docker: đơn HD2611000015 → 1 chứng từ kế toán, website 4 phiếu (bán, 2 thu TM / CK, xuất), đúng thu ngân; sự kiện bị từ chối (shop chưa có mã) được Core giao lại thành công; gửi lại không ghi thêm; chữ ký sai 401; huỷ → 4 phiếu xoá mềm; cầu nối đọc thấy 0 phiếu bản sao.
- Cấu hình máy local (không lên git): `docker-compose.override.yml` thêm `NODE_ENV=development` + địa chỉ webhook shop2; `wp-config.php` thêm bí mật webhook; shop2 `tgs_pos_branch_code = CN01`; DB Docker đã chạy 6 migration mới của `main`.
- Còn lại: ánh xạ phiếu trả → bản sao (cần mẫu phiếu nhập trả của POS cũ); e2e trình duyệt; danh mục / giá / tồn từ kế toán (P-MP-1 / P-MP-2); W3 ca / báo cáo.

### 12/11 chiều — E2E thật trên trình duyệt (LocalWP + kế toán Docker)
- Phát hiện khi chạy thật: (1) `npm run build` mặc định dựng bản giả — vỏ WP cần bản hybrid; thêm `npm run build:hybrid` (`.env.hybrid`: `VITE_API_MODE=hybrid`, `VITE_API_REAL=posModule`). (2) Ở hybrid, phiên là phiên thật của kế toán nên phần giả (danh mục, tồn…) báo "Phiên đăng nhập đã hết" — phần giả nay chấp nhận phiên khi đăng nhập đi API thật. (3) Module cấp số phiếu lúc lưu đơn nên ô số phiếu hiện "cấp khi lưu" thay vì "hết dải".
- Bộ `e2e-real/` + `playwright.real.config.ts` (`npm run e2e:real`, cần `E2E_WP_COOKIES`; thiếu thì tự bỏ qua): bán 1 hộp tiền mặt → kế toán trả HD…; hoàn đơn đó bằng tiền mặt → kế toán lập TH…. Chạy: 2/2 đạt. Đơn HD2611000016 có bản sao trên WP (bán, thu, xuất); phiếu hoàn vào hàng chờ.
- Unit 662/662, typecheck, lint sạch.

### 12/11 tối — Danh mục / giá / tồn và ca bán / báo cáo lấy từ kế toán (NT-BH-006, NT-BH-007)
- Chốt với bán lẻ: giá khác theo cửa hàng (bảng giá chi nhánh, thiếu thì công ty, hàng chính chỉ giá công ty — luật DM14 của Core); cửa hàng chỉ xem tồn của mình; khuyến mại do Core tính (để sau, NT-BH-003).
- open-ketoan (chưa commit, chờ PR giữ chỗ `docs/claim-module-pos-ban-sao-wp` vào main — nhánh đã có thêm phiếu NT-BH-006 / 007, chữ chốt BIZCITY-DATA §8, BIZCITY-ERRORS 1.9.0-draft, dòng giữ chỗ Core + module):
  - Core (nhánh `feat/pos-core-doc-gia-ton`): migration `0109` khung nhìn `bizcity_read.branch_prices` (giá đã áp luật DM14) và `bizcity_read.stock_on_hand` (tồn theo chi nhánh × kho × item_id); 3 mã `POS_SHIFT_*`. read-views 7/7.
  - Module: `GET /catalog/snapshot | /catalog/search | /catalog/barcode/:code`, `GET /stock`; ca `GET /shifts/current`, `POST /shifts/open | /shifts/close` (bảng `mod_pos.shifts`, migration module 0004, chốt ca không ghi sổ); `GET /reports/orders`, `GET /reports/dashboard`; bootstrap trả ca đang mở và phiên bản danh mục. NT-BH-006 5/5, NT-BH-007 5/5, module 38/38, hợp đồng module 15/15, `selfcheck --module` ĐẠT.
- Máy bán: 9 đường mới đi kế toán ở bản hybrid; hộp Hoàn hàng chọn sẵn tiền mặt (trước chọn hình thức đầu danh mục — chuyển khoản). E2E thật 3/3: bán, hoàn, mở ca → bán → chốt ca (két khớp 1.014.000).
- Môi trường thử Docker (đơn vị demo): nạp bảng giá công ty `BGCT` + ĐVT (8.460 dòng ĐVT, 8.299 ô giá) và tồn đầu CN01 bằng 14 phiếu điều chỉnh tăng kho (6.882 mã, đã duyệt ở trạm định khoản) — khớp bộ mẫu máy bán.

### 12/11 đêm — Đưa cả ba đợt lên main open-ketoan
- Người dùng cho phép tự merge PR của mình nếu làm đúng chuẩn (gộp main, kiểm xanh); CI của repo không chạy vì tài khoản chủ repo bị khoá do thanh toán — main cũng vậy.
- Đã merge: **#319** giữ chỗ + phiếu NT-BH-006 / 007 + chữ chốt BIZCITY-DATA §8 / BIZCITY-ERRORS 1.9.0-draft; **#321** Core — khung nhìn `bizcity_read.branch_prices`, `bizcity_read.stock_on_hand` (migration 0109), mã `POS_SHIFT_*`, trả chỗ dòng Core; **#322** bản sao sổ — sự kiện `pos.*` + app `tgs-wp` (xếp chồng trên #321, đã xử lý xung đột CLAIMS / CHANGELOG).
- Chờ merge: nhánh `feat/module-pos-danh-muc-ca-ban` (9428d6ed) — danh mục / giá / tồn, ca bán, báo cáo; ghi kết quả chạy vào NT-BH-006 / 007; trả chỗ dòng module (R-FLOW-6). Kiểm: typecheck sạch, 77/77 + module 38/38, selfcheck --module ĐẠT, kiem-chuan ĐẠT, selfcheck toàn repo đúng 12 mục main có sẵn.
- Mẫu PR của repo (`.github/PULL_REQUEST_TEMPLATE.md`): điền tầng bị đụng, mức Kernel (PR Core: K1), luật đã kiểm, khối bằng chứng (bắt buộc với T0).
- Còn lại: NT-BH-007 Q1–Q3 (phòng kế toán); khuyến mại do Core tính (NT-BH-003 chưa có); bản sao phiếu trả lên WP (cần mẫu phiếu nhập trả POS cũ); báo sếp các PR đã tự merge.
- Cập nhật: **#323** đã merge (danh mục / giá / tồn, ca bán, báo cáo). Ba đợt (bản sao sổ, danh mục / giá / tồn, ca bán / báo cáo) đều trên main open-ketoan; CLAIMS không còn dòng module POS (đã trả chỗ).

### 12/11 khuya — Chốt hướng màn quản trị bán lẻ và khuyến mại
- **Khuyến mại (D-MP-14):** Chương trình bán (BH12, Thủy làm) là nơi khai duy nhất trong open-ketoan — đã có định khoản theo loại chương trình (B1), hạn mức từng cửa hàng, báo cáo đối soát NCC, tự sinh bản ở Policy Registry; còn hẹp so với plugin WP (một mặt hàng / chương trình, không bậc, không voucher, không quà theo tổng đơn). Plugin `tgs_selling_policy` đóng băng (không chuyển React), chỉ phục vụ POS cũ + công cụ chuyển CTKM. Người dùng xin sếp giao S031-15 (khuôn luật bán hàng ở Core) và S031-16 (nối máy bán).
- **Màn quản trị (D-MP-15):** BH13 Đơn bán máy POS, BH14 Phiếu trả hàng, BH15 Sổ ca bán, BH16 Tổng quan bán lẻ, BH17 Cài đặt bán hàng — giao diện giống màn Mua hàng nhờ mở rộng `@bizcity/ui-kit` (mặt tiền trỏ tới DataGrid, bộ tham số… của Core).
- PR tài liệu `docs/claim-pos-quan-tri` đã đẩy (NT-BH-008, BIZCITY-EXTENSION 1.4.0-draft §3b, hai dòng giữ chỗ); selfcheck đúng 12 mục main có sẵn. Chờ merge rồi code: ui-kit (`feat/ui-kit-bang-luoi`) → màn module (`feat/module-pos-quan-tri`).

### 12/11 khuya (2) — Code màn quản trị bán lẻ
- #324 (NT-BH-008 + chữ chốt ui-kit + giữ chỗ) đã merge. Người dùng làm chủ phần này; màn đặt ở **Phần riêng → Bán lẻ máy POS** (cách A, cùng chỗ với Chương trình bán BH12).
- PR-A `feat/ui-kit-bang-luoi`: ui-kit thêm DataGrid, KpiCards, FilterLayout, PeriodField, BranchCheckList, ItemPicker, BranchPicker, `useApi().getPage` (đọc kèm meta); mục menu Bán lẻ máy POS; trả chỗ dòng Core.
- PR-B `feat/module-pos-quan-tri` (xếp chồng trên PR-A): BH13 Đơn bán máy POS, BH14 Phiếu trả hàng, BH15 Sổ ca bán, BH16 Tổng quan bán lẻ, BH17 Cài đặt bán hàng; API `/admin/*` quyền `pos:report`; khoá `bizcity.pos.*` (hạn trả hàng thôi viết cứng); migration module 0005 tên thu ngân; hướng dẫn `docs/huong-dan/pos-*.md`. Kiểm: 83/83, module 38/38, selfcheck đúng 12 mục main có sẵn. Chạy thật trên giao diện kế toán Docker: menu đủ, năm màn mở được, API 200, không lỗi trình duyệt; sửa ô 0 bị ẩn ở Sổ ca, giãn ô Cài đặt.
- Thứ tự merge: PR-A rồi PR-B.
- Cập nhật: PR-A (#326) và PR-B (màn quản trị) đã vào main open-ketoan; bảng giữ chỗ không còn dòng nào của module POS.

### 12/11 tối muộn — QR, hoá đơn điện tử, bổ sung ca bán (NT-BH-009 / 010 / 011)
- Phiếu nghiệm thu + chữ chốt + giữ chỗ ở nhánh `docs/claim-pos-qr-hddt-ca` (open-ketoan): NT-BH-009 thanh toán QR, NT-BH-010 hoá đơn điện tử, NT-BH-011 bắt buộc mở ca + Excel tồn cuối ca; BIZCITY-ERRORS 1.10.0-draft thêm `POS_QR_EXPIRED`, `POS_PAYMENT_MISMATCH`, `POS_ORDER_CANCELLED`, `POS_SHIFT_REQUIRED`. **Chờ merge** rồi mới commit code open-ketoan (R-FLOW-1).
- Module `pos` (open-ketoan, nhánh `feat/module-pos-qr-hddt-ca`, đã code, chưa commit):
  - Đơn trả QR (toàn bộ hoặc một phần) lưu ở trạng thái **chờ thanh toán**, giữ mã QR 5 phút; chưa ghi sổ.
  - `POST /orders/:id/qr/confirm` — tiền về (ngân hàng báo hoặc thu ngân xác nhận tay, ghi người + lý do); sai số tiền → `POS_PAYMENT_MISMATCH`; xác nhận tay khác ngày bán → `POS_QR_EXPIRED`; xong thì ghi sổ như đơn thường.
  - `POST /orders/:id/qr/renew` — gia hạn mã QR trong ngày.
  - `POST /orders/:id/invoice-buyer` — người mua trên hoá đơn điện tử (MST 10/13 số, email…) + dòng quà dưới 24 tháng không đưa lên hoá đơn; gửi lại cùng nội dung không đổi gì.
  - Đơn có số phiên bản (migration module 0006); mỗi lần đổi phát lại sự kiện kèm phiên bản → bản sao ở website đè đúng bản mới nhất.
  - Khoá `bizcity.pos.require_open_shift` bật thì chưa mở ca không bán được (`POS_SHIFT_REQUIRED`), trừ đơn bán lúc mất mạng gửi bù.
  - `GET /stock/all` — tồn cả cửa hàng cho Excel cuối ca.
  - Kiểm: NT-BH-004..011 đạt, module 39/39.
- Website `tgs_pos`: nhận sự kiện đọc số phiên bản của đơn (huỷ mặc định bản 2).
- Máy bán React: hộp QR chuyển tiếp xác nhận về module (website chưa gọi thẳng module được — khoá app chỉ xin quyền Core, ghi ở NT-BH-009); màn Chốt ca thêm nút **Xuất tồn kho cuối ca** (Excel: cửa hàng, thời điểm, người xuất; STT / Mã / Tên / ĐVT / SL; tổng cộng). Unit 663/663, typecheck, lint sạch.
- Còn: merge PR giữ chỗ → commit + PR Core (mã lỗi) và module; chạy thật Docker + LocalWP; khuyến mại / quà / bill Z (đợt sau, S-MP-12 / S-MP-20).
- Cập nhật: PR giữ chỗ **#330** đã merge. Gộp main mới (có thay đổi mặt hàng con của Thủy) — 88 test POS + mặt hàng con + khung nhìn đạt. Đã đẩy 2 nhánh: Core `feat/pos-core-ma-loi-qr` (mã lỗi, trả chỗ dòng Core) và module `feat/module-pos-qr-hddt-ca` (xếp chồng trên Core; ghi kết quả chạy vào NT-BH-009 / 010 / 011, trả chỗ dòng module). Kiểm: typecheck sạch, module 39/39, selfcheck module ĐẠT, kiem-chuan ĐẠT, so-tiep-theo ĐẠT; selfcheck toàn repo 12 mục đều có sẵn ở main (SC-DOC-4 mới của main: tài liệu nhắc tệp `ThemSanPhamCon.tsx` đã xoá). Thứ tự merge: Core rồi module.

### 12/11 khuya — Khuyến mại theo Chương trình bán do Core tính (NT-BH-003, S031-15 / S031-16 phần chương trình bán)
- PR giữ chỗ `docs/claim-pos-khuyen-mai` (open-ketoan) đã đẩy, **chờ merge**: phiếu NT-BH-003, chữ chốt PHASE-031 · 00 §17, mã `POS_GIFT_WITHOUT_POLICY` (BIZCITY-ERRORS 1.11.0-draft), 2 dòng giữ chỗ (Core `feat/pos-core-khuyen-mai`, module `feat/module-pos-khuyen-mai`).
- Core (đã code + test, chưa commit):
  - Hai khuôn luật `sale.program.gift@1` (mua X tặng Y, tặng lặp lại, trần quà) và `sale.program.discount@1` (giảm %, giảm tiền / đơn vị, giá chương trình) — trước đây BH12 đã ghi tên khuôn nhưng khuôn chưa có nên Core không tính được.
  - Core đọc được nội dung bản chương trình BH12 (chỉ khi băm khớp — bản đã sửa đè thì không đoán); hàm tính trả thêm tiền giảm theo dòng; chương trình chỉ áp khi cửa hàng còn hạn mức (hết / chưa giao → bỏ qua kèm lý do).
  - Hạn mức **tự trừ** khi phiếu bán ghi sổ, **tự trả** khi huỷ (người nghe sự kiện sổ cái); vượt hạn mức vẫn ghi (đã bán thật), báo cáo thấy.
  - BH12 thêm thẻ **Thử tính** (giỏ hàng mẫu → quà / giảm / bỏ qua kèm lý do) và cột **Bản**; hướng dẫn `docs/huong-dan/bh-chuong-trinh.md`.
- Module `pos`: nhận dòng quà 0đ và dòng giảm theo chương trình, mỗi dòng có căn cứ (chương trình + bản, có trong policyRefs kèm băm); thiếu → `POS_GIFT_WITHOUT_POLICY`. Quà là hàng không gửi thuế (mã Z) được nhận, đi chung phiếu, không lên hoá đơn.
- Kiểm open-ketoan: typecheck sạch; 77 test (NT-BH-003 Core + module, khuôn luật, API chính sách cũ, BH12 cũ, cửa nạp, NT-BH-004 / 005) đạt; module 40/40; selfcheck module ĐẠT; toàn repo thêm SC-ERR-2 (hết khi PR giữ chỗ vào main) và SC-SIG-1 ở tệp khuôn mới (chờ chủ dự án ký bù — R-SIG-7, như tệp của Thủy).
- Phát hiện ở Core (ghi vào chữ chốt §17, đề xuất chủ Kernel): IN-POL-004 so quà theo `itemId ?? sku` nên quà có itemId bị báo lệch giả (module tạm gửi dòng quà chỉ kèm mã); gửi lại bản 2 của phiếu có policyRefs bị `LEDGER_APPEND_ONLY` (có sẵn trên main, máy bán không gửi lại phiếu nên chưa vướng).
- Máy bán React: chạy module kế toán thật thì khuyến mại lấy từ Core (`POST /api/v1/policies/evaluate`), không dùng luật chép của plugin website; dòng quà / dòng giảm mang chương trình, đơn mang policyRefs. Hợp đồng `openapi/pos.yaml` thêm `policyRef`, `promoDiscount` ở dòng đơn. Unit 666/666, typecheck, lint sạch.
- Website `tgs_pos`: vé máy bán thêm quyền chỉ đọc `catalog:read` để gọi hàm tính của Core.
- Còn: merge PR giữ chỗ → 2 PR code; chạy thật Docker + LocalWP; báo Thủy (BH12); đợt sau: bậc, quà theo tổng đơn, voucher, combo, cột tặng một lần / trần quà / kênh ở BH12 (cần migration, chờ dòng PHASE-026 nhả), trả hạn mức theo phiếu trả, công cụ chuyển CTKM từ plugin website.
- Cập nhật 13/11: PR giữ chỗ đã merge. Đã commit + đẩy 2 nhánh open-ketoan: Core `feat/pos-core-khuyen-mai` và module `feat/module-pos-khuyen-mai` (xếp chồng; gộp main, gỡ xung đột CLAIMS với dòng NT-MH-004 của main). Kiểm: typecheck sạch (phải dựng lại các gói nền vì main đổi khuôn dòng mua hàng), 155 test API + module 40/40, selfcheck module ĐẠT, kiem-chuan ĐẠT, số migration không trùng; selfcheck toàn repo không thêm mục do đợt này (SC-DATA-3, SC-MOD-1 mới là của main).
- **Chạy thật trên Docker (đơn vị demo):** tạo 2 chương trình BH12 (mua 2 tặng 1, giảm 10 %) → thẻ **Thử tính** hiện đúng quà / tiền giảm / số hạn mức còn → đơn qua module **HD2611000024** (1.592.500, có dòng quà 0đ + dòng giảm) → cửa nạp kiểm tham chiếu đạt → phiếu chờ trạm định khoản (cài đặt của demo) → duyệt ghi sổ → hạn mức tự trừ (giảm giá 1 / 5, tặng hàng 2 / 10). Không lỗi trình duyệt. Hai bộ chương trình thử trùng của lần chạy hỏng đã ngừng.
- Còn: anh mở + merge 2 PR (Core trước); thử trên máy bán React thật (vỏ WP, bản hybrid) khi dựng lại bản máy bán; báo Thủy (BH12 có thẻ Thử tính, cột Bản).

### 13/11 — Khuyến mại đợt 2 do Core tính (NT-BH-012, S031-15 đợt 2) — phần chính sách
- Đợt 1 đã vào main: giữ chỗ #333, Core #338, module #339. PR giữ chỗ đợt 2 `docs/claim-pos-khuyen-mai-2` đã đẩy (phiếu NT-BH-012, chữ chốt PHASE-031 · 00 §18, dòng giữ chỗ `feat/pos-core-khuyen-mai-2`) — **chờ merge**.
- Core (code + test xong, chưa commit — R-FLOW-1):
  - 5 khuôn luật mới, nội dung nội tuyến ở sổ đăng ký (**không migration, không đổi BH12**): giảm theo bậc (`sale.promo.tiered@1`), giảm theo tổng đơn / mã giảm giá (`order_discount`), quà theo tổng đơn (`order_gift`), combo (`combo`), mua bất kỳ tặng món rẻ nhất (`cheapest_free`).
  - Điều kiện chung: thứ trong tuần, khung giờ, tổng đơn tối thiểu, mã giảm giá, tháng sinh nhật, hạng thành viên. Ưu tiên + **áp riêng** (dòng đã được chương trình áp riêng dùng thì chương trình sau không áp). **Trần NĐ81**: tổng giảm một dòng ≤ 50 % tiền dòng (đặt mức khác / miễn từng chương trình); món rẻ nhất tính như hàng tặng — trần theo giá trị cả nhóm.
  - Cửa nạp tính lại với điều kiện không biết (giờ, mã, khách) coi như đạt; khuôn cần tiền mà chứng từ không có giá → không so (không báo lệch oan).
  - **Trả hạn mức BH12 khi khách trả hàng**: phiếu trả ghi sổ → lượt dùng của đơn gốc giảm đúng số trả; huỷ phiếu trả → dùng lại.
  - Test: khuôn luật 4/4 (bộ ca qua hàm thuần + endpoint, kiểm phát hành), NT-BH-012 7/7; hồi quy 186/186 (25 tệp). Selfcheck không thêm mục; tệp khuôn mới chờ chủ dự án ký bù (SC-SIG-1).
- Máy bán React: gửi ngữ cảnh cho Core (giờ / thứ của máy, ngày sinh + hạng của khách, mã giảm giá đã nhập); dòng nhiều chương trình ghi chương trình giảm nhiều nhất. Unit 667/667, typecheck, lint sạch.
- Ngoài đợt: màn khai báo 5 loại (đợt giao diện); mã giảm giá phát hành / dùng một lần (cần bảng + migration); hạn mức cho chương trình nội tuyến; cột BH12 mới (chờ PHASE-026); công cụ chuyển CTKM từ plugin website.
- Cập nhật 13/11 trưa: giữ chỗ #340 đã merge; nhánh code `feat/pos-core-khuyen-mai-2` (ffd58227) đã đẩy, gộp sạch với main. Kiểm: typecheck sạch, hồi quy 186/186 + module 40/40, selfcheck module / kiem-chuan / so-tiep-theo ĐẠT, toàn repo không thêm mục. Chạy thật Docker (demo, giá thật CN01): bậc 630.000, combo 63.000 / 56.800, giảm tổng đơn kẹp trần 50.000 chia 3 dòng, quà tổng đơn, "chỉ áp thứ 7", không mã → bỏ qua; đơn HD2611000025 (3.548.200) duyệt ghi sổ, cửa nạp đạt.

### 13/11 chiều — Bán hàng theo mẫu Mua hàng: đợt 0 (chốt nghiệp vụ), đợt 1 (Luồng chi tiết), đợt 2 (menu)
- **Đợt 0 — chốt xong** (người dùng chốt toàn bộ theo đề xuất, sửa sau):
  - Excel `docs123/gui-ke-toan/Nghiep-vu-ban-hang-POS-2026-11-13-da-chot.xlsx`: 34 câu chốt, O2–O7 để sau.
  - NT-BH-004 / 005 / 007 / 008 → "Đã chốt 13/11":
    - ghi sổ ngay `sale` / `sale_return`, TK trả lại 52131;
    - quá hạn trả / đổi rẻ hơn do bộ phận kinh doanh duyệt;
    - chênh lệch két 1381 / 3381 (làm ở đợt 3);
    - quyền `pos:report` cho kế toán + quản lý bán lẻ.
  - Điểm thành viên: sổ điểm chuyển sang kế toán (làm ở đợt 5).
  - Đơn vị demo (Docker) đã đặt `sale` / `sale_return` = ghi sổ ngay.
- PR giữ chỗ `docs/claim-ban-hang-quy-trinh` đã đẩy (NT-BH-013, chữ chốt `docs/cap-nhat-ux/14`, dòng giữ chỗ đợt 1 + đợt 2) — **chờ merge**. Dòng đợt 2 bỏ `ten-man.ts` / `so-do-nhom.ts` vì dòng kiểm kê kho (NT-KHO-002) đang giữ.
- **Đợt 1** (code xong, chưa commit — chờ giữ chỗ):
  - khuôn chung `components/quy-trinh/LuongChiTiet` (lấy nguyên giao diện Mua hàng), luồng khoá theo nhóm menu;
  - Mua hàng / Danh mục chuyển sang khai dữ liệu (chụp lại: giao diện y như cũ);
  - Luồng chi tiết Bán hàng 7 bước + việc cần làm: API `/api/v1/ban-hang/viec-can-lam` (chứng từ lỗi / chờ, hạn mức chương trình ≥ 90 %, nợ quá hạn) + đơn QR chờ tiền, ca chưa chốt từ module POS;
  - hướng dẫn `ban-hang-quy-trinh.md`.
  - Kiểm: typecheck sạch, test API 2/2, selfcheck không thêm mục — và **hết SC-MOD-1** có sẵn trên main (Danh mục thôi import CSS của Mua hàng). Chụp thật Docker: 3 trang, không lỗi trình duyệt.
- **Đợt 2** (code xong trên nhánh `feat/menu-ban-hang`, chưa commit): nhóm Bán hàng gồm
  - chứng từ (phiếu bán, trả lại, thu tiền);
  - Bán lẻ máy POS (BH13–BH16);
  - Chính sách bán (BH12, bảng giá; *khuyến mại*, *hạn mức nợ khách* đang phát triển);
  - Danh mục;
  - Cài đặt (Cài đặt bán hàng BH17, tài khoản ngầm định; *định khoản bán hàng* đang phát triển).
  
  Phần riêng giữ lối tắt. Chụp thật đạt.
- 13/11 tối: **Đợt 1 (#343) và Đợt 2 (#344) đã merge** vào main open-ketoan.
- **Đợt 3 — Cài đặt bán hàng**: PR giữ chỗ `docs/claim-cai-dat-ban-hang` (a71ab945) đã đẩy, **chờ merge**. Gồm:
  - phiếu NT-BH-014;
  - chữ chốt `docs/nghiep-vu/20-cai-dat-ban-hang-chenh-lech-ket.md`;
  - dòng CLAIMS.

  Phạm vi:
  - BH17 gom 4 khối: máy bán; ghi sổ `sale` / `sale_return`; chênh lệch két; tài khoản hạch toán bán hàng (chỉ đọc ACC41).
  - Chốt ca lệch két → `manual_journal` theo lý do `POS-THIEU-KET` (1381/1111), `POS-THUA-KET` (1111/3381). Ca vẫn chốt khi phiếu lỗi.
  - ACC41: dòng trả lại lọc 5213 (52131), dòng giảm giá lọc 5212 (migration 0132). Phát hiện: bảng loại 0126 đặt 5212/5213 theo tên TT200, ngược hệ thống tài khoản của đơn vị → dòng trả lại không Ghi được.
  - Bỏ mục mờ "Định khoản bán hàng": Core đã bỏ dòng thêm có điều kiện ở ACC41; định khoản bán hàng = khối ④ trỏ ACC41.
  - Hạn nợ khách mặc định, cảnh báo bán dưới giá vốn, chặn vượt hạn mức nợ → chuyển sang đợt 4.
- 13/11 khuya — **Đợt 3 code xong**, commit `deb916a7…` trên nhánh `feat/cai-dat-ban-hang`, **chưa đẩy**. Chờ PR đổi phạm vi `docs/claim-cai-dat-ban-hang-pham-vi` merge. PR này:
  - chuyển phần ACC41 5212/5213 cho Thủy;
  - thêm vào phạm vi: test NT-BH-007 / NT-BH-014, action chốt ca, action lập lại phiếu, `cash-diff.ts`, `index.ts`.
- Chốt ca lệch két → `manual_journal` theo lý do `POS-THIEU-KET` (1381/1111) / `POS-THUA-KET` (1111/3381), đối tượng `CN-<chi nhánh>`.
  - Phát hiện: Core **từ chối ngay lúc nhận** khi lý do chưa khai (`POSTING_FAILED`), kể cả chế độ chờ duyệt.
  - Module bọc lần nộp trong SAVEPOINT (bắt lỗi mà không quay lui thì Core để lại chứng từ dở). Ca vẫn chốt, biên bản ghi "chưa lập"; Sổ ca có nút **Lập lại phiếu kế toán**.
- Đổi so với chữ chốt:
  - hai khoá chuỗi thay vì một object (kho cài đặt chưa nhận kiểu object);
  - manifest không khai `reasons` (khuôn manifest chưa nhận loại `journal`);
  - lỗi của nút lập lại chỉ có câu báo, chưa thêm mã reason vào Core.
- BH17 gom 4 khối. Sổ ca có cột Phiếu kế toán. Bỏ mục mờ "Định khoản bán hàng".
- Kiểm:
  - typecheck toàn repo sạch;
  - 17 tệp / 119 test bán hàng + module pos đạt;
  - selfcheck không thêm mục;
  - kiem-chuan ĐẠT.
- Chạy thật Docker:
  - BH17 Ghi tạo đủ 2 lý do;
  - chốt ca CN01 thiếu 10.000 → `manual_journal` chờ duyệt, đối tượng CN-CN01;
  - không lỗi trình duyệt.
- Khối ④ BH17 cho thấy lệch ACC41 trên demo: dòng trả lại tiền mặt = 52121, dòng giảm giá = 52131 (đã báo Thủy).
- 13/11 khuya — **Quyết định của anh Hoàng:**
  1. Kho lấy **open-ketoan làm gốc (A)**: mọi việc kho (nhập mua, chuyển xuống shop, kiểm kê) làm ở open-ketoan; WP chỉ nhận bản sao. Chuyển từng shop bằng tồn đầu kỳ tại ngày chốt (thử 1 shop).
  2. Thứ tự: PR code đợt 3 trước, rồi đợt (b) "phiếu bán nhập tay vào sổ thật" làm riêng.
- Đợt 3: nhánh `feat/cai-dat-ban-hang` đã đủ (kết quả NT-BH-014, chữ chốt §6, trả chỗ CLAIMS), gộp thử với main sạch. **Chưa đẩy**: `nhan-viec kiem` R-FLOW-3 báo 6 tệp ngoài phạm vi, chờ PR `docs/claim-cai-dat-ban-hang-pham-vi` merge.
- Đợt (b): hợp đồng `docs/api/13-phieu-nhap-tay.md` bảo viết ở `phan-he/api/`, nhưng ADR-0024 đóng băng `phan-he/` → hỏi anh chỗ đặt (đề xuất module mới ở `modules/`).
- 14/11 rạng sáng — **Đợt 3 đã merge (#348). Giữ chỗ đợt (b) đã merge (#347).**
- **Đợt (b) bước 1 code xong**: nhánh `feat/phieu-ban-nhap-tay` (`61ef6754`), **chưa đẩy**. Module mới `modules/phieu-ban`:
  - BH10 / BH11 lưu thật ở máy chủ: nháp → duyệt (nộp `sale` / `sale_return`) → bỏ duyệt (đảo bút toán) → duyệt lại phiên bản mới;
  - số `BH` / `TL` + yyMM + 6 số theo cửa hàng, chặn trùng;
  - trả nối phiếu gốc, không trả vượt;
  - `tradeDocs.ts` bỏ dữ liệu giả cho hai loại này.
- Kiểm:
  - `module check phieu-ban` ĐẠT;
  - typecheck toàn repo sạch; test 11/11 (tích hợp 5, thuần 6);
  - selfcheck không thêm mục;
  - chạy thật Docker: lập → duyệt (posted) → BH10 hiện phiếu thật, hết dải DỮ LIỆU GIẢ → bỏ duyệt (đảo 1 bút toán) → xoá; không lỗi trình duyệt.
- Chưa đẩy vì `package-lock.json` (+18 dòng khai module) nằm trong dòng MH22 của Thủy. PR phạm vi `docs/claim-phieu-ban-pham-vi` (lock + `components/phieu-hang` cho bước 2) **chờ Thủy đồng ý**.
- **Bước 2**: giá theo bảng giá cửa hàng, khuyến mại (`core.policy.evaluate`), cảnh báo tồn / cửa hàng chưa chuyển kho — sửa form dùng chung `components/phieu-hang`.
- 14/11 — **Đợt 4a Khuyến mại (BH18)**:
  - PR giữ chỗ `docs/claim-khuyen-mai` (NT-BH-016, chữ chốt `nghiep-vu/22`) đã đẩy, **chờ merge**. Chữ chốt gồm 3 đề xuất Core cho chủ dự án: `title` của chính sách, `evaluate` nhận bản nháp, khuôn `sale.credit_limit@1` (4b).
  - Code xong ở máy, **chưa commit**: cất trong `git stash` "dot4a-khuyen-mai" trên nhánh `feat/phieu-ban-nhap-tay`; tạo nhánh `feat/khuyen-mai` khi PR giữ chỗ merge.
  - Màn trong module `pos` (`/app/pos/khuyen-mai`), chỉ gọi API chính sách có sẵn, không đổi Core: danh sách, form 6 loại, sửa (bản mới từ ngày chọn), ngừng từ ngày, thử tính; menu hết mục mờ Khuyến mại.
  - Kiểm: test tích hợp NT-BH-016 3/3 (6 loại ra đúng số phiếu, sửa, ngừng), test thuần 6/6, typecheck toàn repo sạch.
  - Chạy thật Docker qua giao diện: thêm "Giảm theo bậc" → phát hành → thử tính 3 × 100.000 giảm 10 % = 30.000 → ngừng; không lỗi trình duyệt.
  - Sửa bố cục hộp form (trước bị dồn một cột). Khuyến mại thử `KM-THU-*` trên demo đã ngừng hết.
- 14/11 — **Yêu cầu của sếp: phiếu kế toán lập về website shop không cần plugin POS** (NT-BH-017, chữ chốt `nghiep-vu/23`):
  - Cầu nối PR #1 (đồng bộ chi nhánh) **đã merge**.
  - Nhánh cầu nối `fix/bo-qua-ban-sao-pos` đã gộp main, đẩy lại, **chờ PR**.
  - Nhánh cầu nối mới `feat/ban-sao-phieu-ke-toan` (`7c767ba`, xếp trên nhánh `fix/…`):
    - cửa nhận `/wp-json/tgs-acc/v1/ketoan-events`;
    - lõi ghi bản sao bỏ điều kiện POS React;
    - bộ chuyển phiếu bán (10 / 7 / 2);
    - huỷ = xoá mềm; phiếu trả vào hàng chờ;
    - sự kiện `pos.*` chuyển cho tgs_pos.

    Kiểm: cú pháp sạch; khung giả lập ra đúng phiếu / tiền / khách / ghi nợ / mã lạ. **Chưa chạy thật** vì LocalWP đang tắt.
  - open-ketoan: PR phạm vi `docs/claim-phieu-ban-pham-vi` thêm bước 3 (NT-BH-017, `nghiep-vu/23`), **chờ merge** (kèm Thủy đồng ý `package-lock`).
    - Code `4f0f357b` trên `feat/phieu-ban-nhap-tay`: module `phieu-ban` phát `phieu-ban.doc.recorded` / `.cancelled`, app `tgs-wp` nghe thêm. Test 2/2; `module check` ĐẠT. **Chưa đẩy.**
  - Cần đổi `APP_WEBHOOK_URL_TGS_WP` về cửa nhận của cầu nối khi các bản đã lên.
  - Sửa cách chạy test: từ giờ dùng `npm test -w @ketoan/api` (CSDL `ketoan_test`). Trước đó chạy từ thư mục gốc đã ghi 28 đơn vị rác vào CSDL `ketoan` của Docker — chưa xoá, chờ anh quyết.
- 14/11 chiều:
  - **Đã merge:** open-ketoan #359 (giữ chỗ Khuyến mại), #360 (phiếu bán nhập tay + sự kiện); cầu nối #2.
  - **Đã đẩy, chờ PR:**
    - `feat/khuyen-mai` (`5775217d`, màn Khuyến mại BH18);
    - `feat/phieu-ban-nhap-tay` (`fe690997`, bước 2: giá theo cửa hàng + cảnh báo tồn, kết quả NT-BH-017);
    - `tgs_pos` react `8e7ebc7` (hàng rào ghi cho qua bản sao của cầu nối).
  - **Dựng lại CSDL Docker** theo yêu cầu (sao lưu trước: `scratchpad/ketoan-truoc-dung-lai-1411.dump`): còn `demo` + CN01.
  - **Chạy thật phiếu kế toán lập về website (LocalWP shop2 + Docker): ĐẠT.**
    - Duyệt → website có phiếu bán / thu / xuất.
    - Sửa + duyệt lại → ghi đè tại chỗ (#66–#68).
    - Bỏ duyệt → xoá mềm.
    - Không gửi ngược.
    - Đồng bộ chi nhánh: đã có / tạo mới (CN02 thử) / không trùng.
  - Dữ liệu thử ở LocalWP: bảng `wp_htsoft_chinhanh` (TEST-CN01, TEST-CN02), cấu hình phân cấp site 2 → CN01. App `tgs-wp` kết nối lại, bí mật mới ghi vào `wp-config.php`, webhook trỏ `/wp-json/tgs-acc/v1/ketoan-events`.
  - **Triển khai thật cần:** đơn vị đã kết nối app `tgs-wp` phải đồng ý phạm vi sự kiện mới.
- 14/11 tối — **subdomain + chạy trọn bộ luồng shop mới (LocalWP + Docker): ĐẠT**
  - Subdomain không vào được: file hosts Windows thiếu `shop2` / `shop3.thegioisua.local` (LocalWP chỉ tự thêm tên chính). Đã thêm 4 dòng (quyền quản trị). **Mỗi site mới ở máy local phải thêm dòng hosts**; chạy thật dùng DNS wildcard, không cần.
  - Site mới chỉ có bảng phiếu khi quản trị mở wp-admin của site lần đầu (tgs_shop_management `admin_init`) — shop3 trước đây chưa từng mở được nên chưa có bảng.
  - Kết quả:

    | # | Luồng | Kết quả |
    |---|---|---|
    | 1 | Gắn shop3 ở phân cấp (TEST-CN03) → hẹn 30 giây → cron | chi nhánh `CN03 Shop 3` (blog:3) tự sinh bên kế toán |
    | 2 | Bán POS cũ ở shop3 (`tgs_pos_save_order`, 2 lon) → cầu nối | phiếu bán vào sổ CN03: Nợ 1311 650.000 / Có 51111 601.852 / Có 33311 48.148; phiếu thu chờ ACC14, duyệt → Nợ 1111 / Có 1311 |
    | 3 | Kế toán lập phiếu bán CN03 → website shop3 (không React) | số `BH2611000001` dãy riêng CN03; bản sao bán / thu / xuất; bỏ duyệt → xoá mềm; sửa 3 hộp + duyệt lại → ghi đè 972.000; không gửi ngược |
    | 4 | POS React CN01 → sổ → bản sao shop2 | `HD2611000001` 325.000 vào sổ, bản sao #69–#71, không gửi ngược |

  - **Lỗi thật đã sửa — cầu nối `fix/chi-nhanh-phieu-thu` (0.4.1, chờ PR):** phiếu thu, nhập NCC, chuyển kho, xuất / điều chỉnh lấy `ma_shop` thô của tgs-bc-tk (mã / tên site) thay vì mã chi nhánh theo phân cấp như phiếu bán → phiếu thu vào sai chi nhánh ("Shop 3").
  - **Phát hiện, chưa sửa:**
    - Nạp danh mục website sang kế toán (`danh-muc-hang.php nap`) dừng cả lượt 2.000 mã vì **1.171 mã tên > 50 ký tự** (dài nhất 118); kế toán giới hạn 50. Cần chốt: nới giới hạn bên kế toán hay rút gọn tên.
    - Sau khi dựng lại CSDL kế toán, mã định danh mặt hàng (`global_product_item_id`) ở website lệch → phiếu bán bị từ chối "không có mặt hàng 01M7…" tới khi kéo danh mục về (`keo --full`).
  - Cấu hình local đã đổi: bật toàn mạng `tgs-bc-tk` (cầu nối bắt buộc); bảng `wp_htsoft_chinhanh` thêm TEST-CN03; phân cấp site 3 → CN03. Lần thử bán POS cũ mở khung giờ bán + bỏ chặn tồn bằng bộ lọc có sẵn (chỉ trong lần chạy, không đổi cấu hình shop).
  - Rác thử còn bên kế toán: chi nhánh `CN02 Shop 2 (thử POS React)` (từ lần thử đổi mã site 2).
- 14/11 — **Chốt: không sửa Core.** Rà lại các đề xuất cũ (tên chương trình, tính thử bản nháp, hạn mức nợ, đồng ý phạm vi app): đều làm được bằng thứ Core đã có. Hạn mức nợ chỉ làm khi công ty muốn chặn bán nợ vượt hạn mức. Bước triển khai: sau khi lên bản mới, đơn vị đã kết nối app `tgs-wp` bấm đồng ý phạm vi mới (`POST /api/v1/apps/tgs-wp/scope`).
- 15/11 rạng sáng — **3 việc hoàn thiện chính sách + đồng bộ bán hàng hai bên**
  - **Khuyến mại trên phiếu bán nhập tay** (open-ketoan `feat/phieu-ban-nhap-tay` `dbce4da3`, NT-BH-015 §5 dòng 4): nút *Áp khuyến mại* gọi Core (BH12 + BH18, như máy bán), bỏ chọn từng chương trình, mã giảm giá; tiền giảm gồm thuế → chiết khấu trước thuế; phiếu mang `policyRef` / `policyRefs`. Test 9/9, `module check` ĐẠT. Chạy thật Docker: 3 lon CN03 + giảm 10 % + mua 2 tặng 1 → 877.500, duyệt vào sổ, về shop3 đủ dòng giảm + dòng tặng.
  - **Phiếu trả về website** (cầu nối `feat/ban-sao-phieu-tra` 0.5.0): phiếu trả kế toán lập và phiếu trả máy bán React → phiếu hoàn loại 11 gắn phiếu bán gốc, dòng loại 3, phiếu chi loại 8 khi trả tiền. Chạy thật: `TL2611000001` (shop3), `TH2611000001` (shop2); bỏ duyệt xoá mềm, duyệt lại hiện lại; không gửi ngược.
  - **Gộp BH12 + BH18:** PR giữ chỗ `docs/claim-gop-khuyen-mai` (phiếu NT-BH-018) — chờ merge + anh Thủy đồng ý chuyển màn BH12 sang module pos.
  - **Triển khai cần nhớ:** sau khi lên bản có module đổi `data.reads` phải chạy job `db-migrate` (cấp quyền đọc view) — thiếu thì ô giá theo cửa hàng / cảnh báo tồn báo "permission denied for view branch_prices".
  - Dữ liệu thử còn ở Docker demo: khuyến mại `KM-THU-BAC`, `KM-THU-QUA` (CN03), khách `KH-THU`, vài phiếu bán thử CN03.
- 15/11 — **Gộp BH12 vào BH18: một màn *Chương trình khuyến mại*** (open-ketoan `feat/gop-chuong-trinh-khuyen-mai`, NT-BH-018; anh Thủy bàn giao phần BH12, anh Hoàng quản lý): thẻ Khuyến mại / Có hạn mức / Báo cáo hạn mức, Thêm 8 loại, Thử tính chung; menu bỏ BH12, đường cũ chuyển hướng; API `sale-programs` giữ nguyên. Test hàm thuần 4/4, `module check pos` ĐẠT, chạy thật Docker 5/5 bước. Dòng giữ chỗ NT-BH-018 nhả trong PR này.
- 15/11 tối — **Máy bán React shop2 hết dải "DỮ LIỆU GIẢ" khi bán thật** (`f59ad05`):
  - Dải vàng chỉ hiện khi máy THẬT SỰ dùng phần còn giả, ghi rõ phần nào ("Còn dùng dữ liệu giả: tạo khách mới…"). Trước: cứ bản hybrid là hiện.
  - **Sửa lỗi:** bill của đơn thật in "BẢN THỬ — DỮ LIỆU GIẢ" (mọi bản không phải `real`) → nay chỉ in khi đơn là đơn giả.
  - **Sửa lỗi:** máy nối kế toán vẫn tải danh mục khuyến mãi cũ `/pos/promotions` (giả) dù khuyến mãi đã do Core tính → bỏ.
  - `.env.hybrid`: thêm `qrGateway`, `einvoice` (QR, hoá đơn điện tử, bán dự phòng đi WP thật).
  - Build lại `dist` (bản 12/11 → 15/11). E2E thật 3/3 (bán, hoàn, mở ca → bán → chốt ca), test đơn vị 669.
  - Dữ liệu Docker demo nạp lại sau khi dựng CSDL: giá bảng `TGS` gắn CN01–CN03 (`100021001` 325.000 / Lon, `160219002` 14.000 / Hộp), tồn đầu 100 mỗi mã ở CN01, nạp danh mục mã `160219002`.
  - Còn giả (chưa có API module): tạo khách mới, bill Z (module còn từ chối đơn có hàng mã Z), tích điểm → phiếu nháp NT-BH-019, NT-BH-020 chờ duyệt (`docs/nt-bh-019-020-pos-con-gia`).
- 15/11 khuya — **Màn bán `/pos/` giống màn POS cũ** (yêu cầu ban đầu: giữ nguyên giao diện thu ngân đã quen):
  - Dùng lại **CSS của màn cũ** (`pos-inline.css` = CSS trong `pos-layout-tailwind.php`, cùng `pos-tailwind*.css`, `pos-column-resizer.css`); phần React thêm riêng ở `pos-react-legacy.css`. Phông Manrope, giao diện shop (Mặc định, Mèo Thần Tài…) theo từng shop.
  - **Đầu trang** (logo, tên shop, menu Tổng quan / Đề nghị · Chuyển kho / Quỹ / Báo cáo / Thiết lập, thẻ nhân viên) do vỏ WP dựng bằng chính partial của màn cũ (`tgs_pos` nhánh `react`, `class-tgs-pos-react-shell.php::legacy_chrome`) → menu đúng trang, đúng quyền từng shop. Trang cũ đã có màn React (Đơn hàng, Hoàn hàng, Khách hàng, Tổng quan, Tra cứu) thì vỏ WP tự chuyển sang màn React. "Chốt ca cuối ngày" → màn Chốt ca.
  - Thanh công cụ: Lý do xuất, Tìm sản phẩm (bảng gợi ý 7 cột, Chọn / Chọn và thoát), Số phiếu xuất, Ngày xuất, Ca làm việc, Hình thức TT, Nguồn bán. Bảng hàng 13 cột như cũ (SL −/+, ĐVT, CK %, CK tiền, nhãn KM / TẶNG, dòng quà, tồn trừ phần hoá đơn khác giữ), dòng Tổng hợp. Tab Hóa đơn N (k), Toàn cảnh, Xóa giỏ. Chân: khách hàng (3 nút tra cứu, Mã KH / Tên KH / Địa chỉ / MST / Email), Ghi chú tổng, thẻ thanh toán nổi (Tiền hàng, Chiết khấu, Tổng thanh toán, Khuyến mãi, Thanh toán, Ghi thu sau).
  - Khuyến mãi + điểm thành viên chuyển vào hộp **Khuyến mãi** (mở bên phải, không chặn màn: vừa chọn quà vừa sửa giỏ được); bấm thanh toán thì hộp tự đóng.
  - Kiểm: test đơn vị 669, E2E mock 48/48 (sửa bài kiểm theo bố cục mới), E2E vỏ WP 1/1, E2E thật 3/3 (bán, hoàn qua menu cũ, mở ca → bán → chốt ca qua thẻ nhân viên), lint sạch.
  - **Còn khác màn cũ:** danh sách *Nguồn bán* lấy từ kế toán ("Tại quầy") thay vì WP ("Gần shop"); nút "Thêm quà ghi log kế toán" chỉ báo chưa dùng được trên máy nối kế toán; nút "Sửa" thông tin khách tạm khoá; cột HSD chưa có số (chưa có lô / HSD); chưa có popup nhật ký hoạt động / bộ đếm tải lại.
- 15/11 chiều — **NT-BH-019 tạo khách + bill Z, máy bán đi kế toán thật** (open-ketoan: bước 1 `feat/nt-bh-019-bill-z` đã merge; bước 2 `feat/nt-bh-019-buoc-2`):
  - Chốt 15/11: NT-BH-019, NT-BH-020 Đã chốt; điểm thành viên chỉ hạch toán lúc đổi; ngày chốt số dư điểm = ngày cửa hàng chuyển sang máy bán React.
  - Module `pos` nhận dòng 0đ không gửi thuế (trước chặn): chứng từ bán ghi dòng quà 0đ, đơn trả máy tách `zBill` (mã đơn + Z) → bill Z in riêng, website ghi `zsale` / `zexport` như POS cũ. Khách mới đi kèm đơn (Core tự thêm đối tượng).
  - Bước 2: `POST /pos/orders/:id/lines/:lineId/move-to-z` đi module thật (bỏ khỏi phần giả); phiếu trả mang cờ quà.
  - Chạy thật Docker + shop2: `HD2611000023` (lon + quà `100045001Z`, khách mới) → sổ 300.926 + 24.074, website có `HD2611000023Z`; `HD2611000026` chuyển dòng giảm 100% sang `HD2611000026Z`; `TH2611000011` trả cả quà. E2E thật 3/3.
  - Còn lại phần giả ở bản hybrid: tích điểm / voucher (NT-BH-020), QR báo có từ cổng website, hoá đơn điện tử, bán dự phòng.
- 15/11 tối — **NT-BH-020 bước 1: tích điểm thật ở kế toán** (open-ketoan `feat/nt-bh-020-tich-diem`, module mới `loyalty`; thiết kế `docs/module-pos/70-TICH-DIEM.md`):
  - Sổ điểm chỉ thêm theo lô có hạn; tích khi đơn máy bán hoàn tất, hoàn khi trả hàng (theo sự kiện của module pos); bộ tính chép từ `pos-core` (khớp PHP).
  - Website (`tgs_pos` `TGS_POS_Loyalty_Push`) đẩy chính sách `tgs_loyalty_points` từng cửa hàng sang kế toán mỗi giờ và sau khi lưu chính sách / cài đặt; vé thu ngân thêm `loyalty:read`.
  - Máy bán: `/pos/loyalty/program`, `/pos/customers/{id}/loyalty` đi module `loyalty` khi nối kế toán (`client.ts` `moduleRoute`); chính sách tải mỗi giờ.
  - Chạy thật Docker + shop2 (bật `tgs_loyalty_points` ở shop2, chính sách TICH10K + THUONG1TR): `HD2611000027` +32, `HD2611000028` +150, `TH2611000012` −75 → 107 điểm; màn bán hiện "Có 107 điểm · còn 893 lên Bạc · Đơn này tích +32". E2E thật 3/3, giả 48/48.
  - Còn giả: đổi điểm lấy quà / voucher, tra voucher (bước 2); hết hạn, nạp số dư cũ, báo cáo (bước 3).
- 16/11 — **NT-BH-020 bước 2: đổi điểm lấy quà / voucher, dùng voucher** (open-ketoan `feat/nt-bh-020-buoc-2`):
  - Module `pos` hỏi module `loyalty` (action đọc `loyalty.redeem.quote`) khi nhận đơn có khách / voucher; quà đổi điểm là dòng quà 0đ; voucher chia vào dòng (doanh thu ghi sau giảm); đơn trả máy có điểm tích / đổi / còn và voucher phát (in bill).
  - Máy bán (nối kế toán): voucher đổi điểm trừ sau khuyến mại Core (`withLoyaltyVoucher`), không gửi mã voucher sang Core evaluate; tra voucher ở `/loyalty/vouchers/*`.
  - Chạy thật Docker: 107 → đổi voucher `HD2611000031` → 39 → dùng `TGS50-FEEBEE37` ở `HD2611000032` (275.000 = 254.630 + 20.370) → 66 → dùng lại bị chặn → đổi quà `HD2611000033` (+ bill Z) → 48. LocalWP shop2 lúc chạy bị dừng (502) — chưa thử trên màn bán.
