# 12. Tận dụng repo `tgs_pos_react`

Đánh giá ngày 23/10/2026, cập nhật 27/10/2026. Repo nằm ở `wp-content/plugins/tgs_pos_react`, remote hiện tại `github.com/H-Joyy/tgs_pos_react`. Theo D9, code React viết tiếp trong repo này, đẩy lên git riêng sau khi làm Việc số 0 ([00](00-README.md)).

## 1. Hiện trạng repo

| Mục | Thực tế |
|---|---|
| Lịch sử | 10 commit, 29/07 → 07/08/2026. Đã khoảng 2,5 tháng không cập nhật. Giao diện POS từ đó tới nay đã đổi nhiều: menu gọn 5 nhóm, mega-menu báo cáo, thanh tab trang con, lý do xuất, nguồn bán, toàn cảnh, quà ngoài, theme Mèo Thần Tài… |
| Stack | React 19, react-router-dom 7, Zustand 5, Tailwind 3, Vite 8, lucide-react, html5-qrcode, xlsx 0.18.5, axios (khai báo nhưng chưa dùng). **JavaScript, không có TypeScript** |
| Quy mô | Khoảng 4.900 dòng JSX/JS. CSS chép từ bản WP: `pos-inline.css` 2.239 dòng, `pos-tailwind.css` 1.743 dòng, `pos-tailwind-utilities.css` 207 dòng |
| Màn bán hàng | `pages/POS.jsx` (446 dòng): toolbar, tab hoá đơn, bảng giỏ, panel khách, thẻ thanh toán |
| Modal | Tìm SP, tìm khách, quét barcode (html5-qrcode), khuyến mãi, thanh toán tiền mặt, bill, đổi trả, lịch sử mua, tạo khách, trang quản trị (khung chứa trang con) |
| Trang con | 13 trang dạng "khung": Tổng quan, Đơn hàng, Khách hàng, Tồn kho, Đào tạo, Hoàn hàng, Phiếu nội bộ, Đề nghị điều chuyển, Max có sẵn, Max mới, Chính sách, Gửi thuế, Cài đặt |
| State | `useCartStore` (tab + giỏ + khuyến mãi + khách trong một store; tab lưu kiểu "chép state ra `savedCarts`"), `useUIStore` (cờ mở / đóng từng modal) |
| Dữ liệu | JSON tĩnh, **không có lớp API**: `realProducts.json` (parse SQL lỗi, các phần tử đầu là tên cột), `dbProducts.json` (tồn = 100 cho mọi mã), `sellingPolicies.json` (113KB), `mock*.js`. Khuyến mãi tính ở client (`utils/promotions.js`, chỉ hỗ trợ fixed_price, percent_discount, buy_x_get_y) |
| Script | `scripts/parse-*.js`, `debug-*.js`: đọc `duanpos.sql` / `duanpos.csv` để sinh JSON |
| Deploy | `vercel.json`: SPA rewrite |

## 2. ⚠ Việc phải làm trước khi đẩy lên git mới (Việc số 0)

- **`duanpos.sql` (11,6MB) và `duanpos.csv` (10,7MB) đang được commit trong repo.** Đây là dump phpMyAdmin của DB WordPress thật, có cả bảng `wp_users` (kèm `INSERT`, tức có email và hash mật khẩu), các bảng `global_*` và dữ liệu loyalty. `.gitignore` có `*.csv` nhưng file đã được commit từ trước nên vẫn bị theo dõi.
- **Không đẩy lịch sử git hiện tại lên remote mới.** Nên khởi tạo repo mới từ cây thư mục đã dọn: `git init` lại, hoặc dùng `git filter-repo` để xoá hai file khỏi toàn bộ lịch sử.
- Thêm `*.sql`, `*.csv`, `src/data/*.json` (dữ liệu thật) vào `.gitignore`. Fixture cho fake API phải là dữ liệu đã làm sạch ([13](13-fake-api.md) §4).
- Remote hiện tại (`H-Joyy/tgs_pos_react`) **đã chứa** file dump. Cần báo chủ repo xoá file khỏi lịch sử hoặc để repo private. Nếu dump có user thật thì nên đổi mật khẩu các tài khoản đó.

## 3. Giữ gì, làm lại gì, bỏ gì

| Phần | Quyết định | Lý do |
|---|---|---|
| Vite + React + Zustand + Tailwind + lucide | **Giữ** | Trùng với lựa chọn ở [07](07-frontend-react.md) |
| React 19 / router 7 / Vite 8 | **Giữ** (không hạ về React 18 như plan cũ) | Repo đã chạy trên bản mới. Capacitor dùng được với React 19. Router chuyển sang `createBrowserRouter` với `basename: '/pos'` ([04](04-kien-truc-dich.md) §3) |
| JavaScript | **Chuyển dần sang TypeScript** (`.tsx`, strict): file mới viết TS, file cũ đổi khi sửa tới | Hợp đồng API nhiều trường; cần type sinh từ OpenAPI ([06](06-hop-dong-api.md) §1) |
| axios | **Bỏ**, dùng `fetch` bọc mỏng | Chưa dùng ở đâu; client tự lo JWT / refresh / `Idempotency-Key` ([07](07-frontend-react.md) §1) |
| CSS chép từ WP (`pos-inline.css`, `pos-tailwind.css`) | **Lấy làm điểm xuất phát, cập nhật theo giao diện hiện tại** | Class `pos-compact-*` vẫn còn dùng trên bản WP hiện tại (đã thấy khi khảo sát DOM). Cần chép lại CSS mới nhất từ `pos-layout-tailwind.php` (khoảng 5.700 dòng CSS inline), rồi dần chuyển sang Tailwind + CSS variables cho theme |
| `pages/POS.jsx` (bố cục toolbar / giỏ / khách / thanh toán) | **Tận dụng khung, viết lại theo [02](02-khao-sat-man-ban-hang.md)** | Thiếu: lý do xuất, nguồn bán, HTTT, 13 cột giỏ (ĐVT, SL tồn, thuế, CK, HSD), tab trang con, toàn cảnh, quà ngoài, đối trừ, dải hoạt động |
| `ProductSearchDropdown`, `CustomerSearchDropdown` | **Tận dụng UI**, thay nguồn dữ liệu bằng hook API (`useCatalogSearch`, `useCustomerSearch`) | Hiện đọc JSON tĩnh |
| `BarcodeScannerModal` | **Tận dụng UI**, thay `html5-qrcode` bằng `barcode-detector` (zxing-wasm, D15), đặt sau interface `platform/Scanner` | `html5-qrcode` gần như không còn được bảo trì (bản cuối 2.3.8); POS cũ cũng đã dùng `BarcodeDetector` + zxing ([02](02-khao-sat-man-ban-hang.md) §5). Capacitor dùng ML Kit |
| `PromotionModal` | **Giữ UI**, nối vào engine `@tgs/pos-core` | |
| `utils/promotions.js` | **Bỏ**, thay bằng engine `@tgs/pos-core` (D14) port từ PHP đủ 12 loại | Engine hiện chỉ có 3/12 loại và không khớp luật PHP |
| `CheckoutModal` | **Viết lại** thành các bước của máy trạng thái thanh toán ([07](07-frontend-react.md) §4) | Hiện chỉ có tiền mặt, dùng `alert`, tự sinh mã đơn ngẫu nhiên |
| `ReceiptModal` | **Tận dụng bố cục**, dữ liệu lấy từ response tạo đơn | |
| `ReturnExchangeModal`, `PurchaseHistoryModal`, `CreateCustomerModal` | **Tận dụng UI**, bổ sung validate ([02](02-khao-sat-man-ban-hang.md) §4) + gọi API | |
| `useCartStore` | **Viết lại** theo [07](07-frontend-react.md) §3 | Mỗi tab là một object riêng (id = UUID đơn), lưu Dexie, không chép state qua lại |
| `useUIStore` (cờ từng modal) | **Thay** bằng ModalHost dạng ngăn xếp | Để xử lý Enter / Esc theo modal trên cùng |
| `Toast` | **Giữ, mở rộng**: hàng đợi, 4 loại | |
| `TopMenu`, `Sidebar`, `MainLayout`, `AdminPageModal` | **Viết lại** theo menu 5 nhóm + mega-menu + router | Menu cũ là danh sách phẳng; trang con mở trong modal thay vì route |
| 13 trang `pages/admin/*` | **Bỏ phần lớn**, dựng lại bằng khuôn `ReportPage` / `DocumentListPage` / `DocumentEditor` | Đều là khung với mock data, cột không khớp bản hiện tại ([03](03-khao-sat-cac-man-khac.md)) |
| `src/data/*.json`, `scripts/parse-*`, `debug-*` | **Bỏ**, thay bằng fixture + fake API ([13](13-fake-api.md)) | Dữ liệu sai cấu trúc, có nguồn gốc từ dump thật |
| `utils/export.js` (xlsx) | Giữ, đổi gói `xlsx` sang bản phát hành của SheetJS | Bản 0.18.5 trên npm không còn được vá |
| `vercel.json` | Giữ cho bản demo (chỉ chạy fake API) | Bản thật được nhúng qua vỏ WP `/pos/` (D3) |

**Ước lượng tận dụng:** khoảng 25-30% là bố cục và CSS của màn bán hàng cùng vài modal. Phần còn lại (state, luồng thanh toán, lớp API, engine KM, trang con) viết mới. Lợi ích chính của repo là **đã có khung chạy được và CSS gần giống bản thật**.

## 4. Cấu trúc đích của `tgs_pos_react`

Chi tiết ở [07](07-frontend-react.md) §2. Tóm tắt phần khác với repo hiện tại:

```
tgs_pos_react/
├─ packages/pos-core/  @tgs/pos-core (workspace): tiền, thuế, giỏ, engine KM, validator.
│                      Chuyển sang tgs-ketoan/packages/pos-core khi module pos bắt đầu viết ([04] §2.3)
├─ src/
│  ├─ app/            providers, router (basename /pos), shell (menu 5 nhóm)
│  ├─ api/            schema.d.ts (sinh từ OpenAPI), client.ts, hooks/, sse.ts, offline-queue.ts
│  ├─ mocks/          FAKE API: xem 13-fake-api.md
│  ├─ core/           messages/vi.ts, receipt.ts, db.ts (Dexie); re-export @tgs/pos-core
│  ├─ features/       sale, catalog, cart, customer, promotion, checkout, receipt, einvoice,
│  │                  orders, returns, customers, stock, transfers, cash, reports, settings, activity
│  ├─ shared/         ui/, overlay/, toast/, grid/, keyboard/, format/
│  └─ platform/       Scanner, Printer, SecureStore, Share
├─ openapi/pos.yaml   hợp đồng viết tay theo 06, cho tới khi module pos xuất OpenAPI thật
├─ scripts/export-fixtures.ts  (đọc DB local chỉ đọc → fixture đã làm sạch)
└─ .env.example       VITE_API_MODE=mock|real|hybrid, VITE_API_BASE, VITE_API_REAL=…
```

- **Kiểu dữ liệu dùng chung với server:** repo đứng riêng nên không import `packages/contracts` của kế toán trực tiếp được. Cách làm: module `pos` xuất OpenAPI (swagger ở `/api/docs`), POS chạy `npm run gen:api` để sinh `schema.d.ts`. Trước khi có API thì sinh từ `openapi/pos.yaml`.
- **Logic dùng chung với server** (tiền, thuế, khuyến mãi) đi qua gói `@tgs/pos-core`, không viết lại ở client. Server luôn tính lại và trả `PRICE_CHANGED` nếu lệch.

## 5. Các bước làm đầu tiên trên repo (khi bắt đầu code)

1. Dọn repo theo §2 rồi đẩy lên git mới.
2. Thêm TypeScript (`tsconfig`, đổi dần `.jsx` → `.tsx`), ESLint + Prettier, Vitest, Playwright; tạo workspace `packages/pos-core`.
3. Viết `openapi/pos.yaml` theo [06](06-hop-dong-api.md), dựng `src/api` + `src/mocks` (MSW). Mọi màn đọc dữ liệu qua hook, **không import JSON trực tiếp**.
4. Chép CSS mới nhất từ `pos-layout-tailwind.php`, cập nhật `POS.jsx` theo giao diện hiện tại (ảnh `anh/01…04`).
5. Viết lại cart store + ModalHost + máy trạng thái thanh toán.
6. Bắt đầu port engine KM vào `@tgs/pos-core` song song (việc dài nhất, D14).
7. Sau đó đi tiếp theo lộ trình [09](09-migration-va-lo-trinh.md).
