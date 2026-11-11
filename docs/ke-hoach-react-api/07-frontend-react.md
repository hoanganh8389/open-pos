# 07. Frontend React (repo `tgs_pos_react`)

Code nằm ở repo **`tgs_pos_react`** (`plugins/tgs_pos_react`, remote `github.com/H-Joyy/tgs_pos_react`). Nền là prototype của đồng nghiệp ([12](12-tan-dung-tgs-pos-react.md)).

Repo hiện dùng React 19, react-router-dom 7, Vite 8, Zustand 5, Tailwind 3 và viết bằng **JS**. Giữ nguyên các phiên bản này, không hạ về React 18; riêng Tailwind nâng lên 4 (D18). Ngôn ngữ chuyển dần sang TypeScript: file mới viết `.tsx`, file cũ đổi khi sửa tới.

Mọi màn chỉ đọc dữ liệu qua `src/api/hooks`, **không import JSON trực tiếp**. Nhờ vậy, đổi từ fake sang API thật không phải sửa màn ([13](13-fake-api.md)). Dải "DỮ LIỆU GIẢ" hiện khi `VITE_API_MODE != real`.

## 1. Stack

| Việc | Chọn | Lý do |
|---|---|---|
| Framework | React 19 + Vite 8, TypeScript (chuyển dần từ JS) | Kiểu dữ liệu sinh từ OpenAPI của module `pos` |
| Logic dùng chung | `@tgs/pos-core` (tiền, thuế, giỏ, **engine khuyến mãi**, validator) | Cùng một code với server (D14, [04](04-kien-truc-dich.md) §2.3) |
| Fake API | MSW 3 + store giả trong bộ nhớ | 🧪 Giao diện chạy độc lập khi chưa có API ([13](13-fake-api.md)) |
| Dữ liệu server | TanStack Query 5 | `apps/web` của kế toán đã dùng. Có cache, retry, xoá cache khi nhận SSE |
| State cục bộ | **Zustand** (+ immer), đã có trong repo | Tab hoá đơn, giỏ, phiên, cấu hình máy. Store nhỏ, tách theo miền, không còn một object khổng lồ |
| Luồng thanh toán | Reducer máy trạng thái (hoặc XState) | Thay chuỗi cờ `isSaving`, `isVerifying`, `showCashInputModal`… bằng trạng thái tường minh |
| Form | react-hook-form + zod (validator từ `@tgs/pos-core`) | Validate client và server dùng chung một luật |
| HTTP | `fetch` bọc mỏng (bỏ axios) | Cần tự gắn JWT, refresh, `Idempotency-Key`, map `error.code`; axios không thêm được gì |
| Bảng | TanStack Table + TanStack Virtual | Thay smart-grid: lọc theo cột (16 toán tử), kéo cột, footer tổng, ảo hoá |
| UI | **Tailwind 4 + shadcn/ui** (D18) | Component chép vào `src/components/ui`, sửa được. Radix lo focus trap, phím Esc, aria, portal cho modal. Theme bằng CSS variables. Quy ước: §1.1 |
| IndexedDB | Dexie | Catalog, định nghĩa KM (D14), giỏ nháp (thay `localStorage.tgs_pos_cart_state`), hàng đợi đơn offline |
| Excel | SheetJS (repo đang có `xlsx` 0.18.5; đổi sang bản phát hành từ CDN của SheetJS vì bản npm không còn được vá), nạp lười | |
| Barcode camera | `barcode-detector` (zxing-wasm, D15), ML Kit trên Capacitor. **Bỏ `html5-qrcode`** | |
| Router | react-router 7, `createBrowserRouter` với `basename: '/pos'`. URL dạng `/pos/orders`; WP thêm rewrite `^pos/(.+)$` → trang POS ([04](04-kien-truc-dich.md) §3) | Thay iframe tab |
| Test | Vitest + Testing Library; Playwright cho e2e | Playwright đã dùng được để khảo sát (xem ảnh) |
| i18n | Chỉ tiếng Việt, gom câu trong `src/core/messages/vi.ts` | |

### 1.1. Quy ước giao diện (D18)

Prototype hiện tại không có chuẩn chung (đo ngày 27/10): màu chính viết cứng `[#2563eb]` 97 lần cùng 38 mã hex khác, khoảng 200 chỗ cỡ chữ tự đặt `[11px]`…`[15px]`, dùng lẫn `slate` / `gray`, 9 modal tự viết lớp phủ và không modal nào đóng được bằng Esc. Từ nay:

1. **Token khai một chỗ** (`src/index.css`, chỗ shadcn CLI tự cập nhật; CSS variables theo quy ước shadcn: `--primary`, `--muted`, `--destructive`, `--radius`…, thêm `--success`, `--warning` và cỡ `text-dense` 13px cho POS). Theme Tết / Mèo Thần Tài chỉ là một bộ biến khác, gắn qua `data-theme` trên `<html>`.
2. **Cỡ chữ** dùng thang có sẵn của Tailwind (`text-xs` / `text-sm` / `text-base`…). Nếu POS cần thêm cỡ (ví dụ 13px cho bảng dày) thì khai thành token `text-dense`, không viết `[13px]`.
3. **Không viết mã màu hex hoặc giá trị `[…px]` trong JSX.** ESLint chặn; ngoại lệ phải có comment lý do.
4. **Modal, dropdown, combobox, toast, tooltip** chỉ dùng component trong `src/components/ui` (shadcn). Không tự viết `fixed inset-0`.
5. Màn cũ **không sửa hàng loạt**: màn nào làm lại theo lộ trình thì chuyển sang component chuẩn lúc đó.

## 2. Cấu trúc thư mục

```
tgs_pos_react/src/
├─ main.tsx, app/
│   ├─ providers.tsx        QueryClient, AuthProvider (đổi vé SSO), ThemeProvider, ModalHost, ToastHost
│   ├─ router.tsx           basename /pos: / (bán hàng), /orders, /reports/*, /stock/*, /transfers/*…
│   └─ shell/               header + menu (theo quyền trong bootstrap), thanh tab làm việc, splash
├─ api/
│   ├─ schema.d.ts          sinh từ OpenAPI (openapi-typescript)
│   ├─ client.ts            fetch + JWT + refresh + Idempotency-Key + map error.code → message
│   ├─ hooks/               useBootstrap, useCatalog, useStock, useOrders… (màn chỉ dùng các hook này)
│   ├─ sse.ts               /pos/events
│   └─ offline-queue.ts     hàng đợi đơn offline trong Dexie, gửi lại khi có mạng
├─ mocks/                   🧪 MSW: handlers theo nhóm A / B, store giả, dữ liệu mẫu ([13](13-fake-api.md))
├─ core/                    phần chỉ client dùng, re-export @tgs/pos-core
│   ├─ messages/vi.ts       mọi câu thông báo theo mã lỗi
│   ├─ receipt.ts           dựng nội dung bill (một nguồn cho in / xem trước)
│   └─ db.ts                schema Dexie
├─ features/
│   ├─ sale/                màn bán hàng: SaleScreen, Toolbar (lý do xuất, ca, HTTT, nguồn bán), InvoiceTabs
│   ├─ catalog/             ProductSearch (dropdown 7 cột), LotPicker, HsdPicker
│   ├─ cart/                store/cart.ts (tabs), CartGrid (13 cột, sửa tại chỗ), CartTotals
│   ├─ customer/            CustomerSearch, CustomerForm, InlineCustomerFields, NationalLookup
│   ├─ promotion/           PromotionModal, GiftPickers, ManualGift, GiftApproval (engine ở @tgs/pos-core)
│   ├─ checkout/            checkoutMachine.ts, CartVerifyModal, CashModal, SplitPaymentModal,
│   │                       QrPaymentPanel, DupSaleGuard, MinTotalGuard, ExchangeConfirm
│   ├─ receipt/             ReceiptView, PrintService, NoteEditor
│   ├─ einvoice/            ItemReviewPanel, BuyerForm (tra MST), InvoicePreview, CqtStatusModal, TaxCheckPage
│   ├─ orders/              OrdersPage, OrderDetailModal (dùng chung), PaymentHistoryModal, ReceiptMethodModal
│   ├─ returns/             ReturnModal (một bản cho cả Đơn hàng / Khách hàng / Báo cáo), ReturnHistoryPage
│   ├─ customers/           CustomersPage, CustomerOrdersModal, CustomerLookupPage
│   ├─ stock/               StockReportPage, StockLedgerPage, StockCardPage, ExpiringPage, AdjustmentPages (nhóm A)
│   ├─ transfers/           TransfersPage, TransferDetail, TransferLog, StockRequestList/Editor (nhóm A)
│   ├─ cash/                CashFundPage, CashTransferList/Editor, ShiftClose
│   ├─ reports/             DashboardPage, SalesReport, SalesSummary, Collections, ByCategory, Daily, Cskh, Policies, Bank
│   ├─ settings/            ReceiptSettings, ThemePicker, QrConfig, FontScale, ShelfLayoutPage
│   └─ activity/            ActivityPage, activityBeacon
├─ shared/
│   ├─ ui/                  Button, Input, Select, MoneyInput, DateRange, Badge…
│   ├─ overlay/             ModalHost (stack), Dialog, Sheet, FullscreenPanel, confirm(), approve() (PIN quản lý)
│   ├─ toast/               ToastHost (hàng đợi, 4 loại)
│   ├─ grid/                DataGrid (lọc cột, footer, resize, export), ReportPage, DocumentListPage, DocumentEditor
│   ├─ keyboard/            hotkeys.ts (registry có scope), enterGuard.ts
│   └─ format/              tiền, ngày, SĐT che
└─ platform/                Scanner, Printer, SecureStore, Share: bản web và bản Capacitor
```

Thư mục hiện có của prototype (`components/`, `layouts/`, `pages/`, `store/`, `utils/`, `data/`) được chuyển dần vào khung trên theo [12](12-tan-dung-tgs-pos-react.md). `src/data/*.json` chuyển thành dữ liệu mẫu trong `mocks/`.

## 3. State

```ts
// features/cart/store/cart.ts (phác thảo)
type InvoiceTab = {
  id: string;                 // = order id (UUID v7) gửi lên server, cố định suốt đời tab
  title: string;              // "Hóa đơn 1"
  reservedCode?: string;      // số lấy từ dải của máy, không còn hỏi lại mỗi lần đổi tab
  meta: { exportReason; shiftId; paymentMode; saleSource; businessDate };
  customer: CustomerRef | RetailBuyer;
  buyer?: BuyerInfo;
  lines: CartLine[];
  promotionSelections: PromotionSelection[];   // ở đúng 1 chỗ: trong tab
  manualGifts: { status: 'none'|'composing'|'pending'|'approved'|'rejected'; lines: string[] };
  exchange?: ExchangeDraft;
  note: string;
  lastQuote?: QuoteResult;    // kết quả tính KM / kiểm giỏ gần nhất
  checkoutAttempt?: { idempotencyKey: string; startedAt: number }; // sinh mới mỗi lần bấm thanh toán
  updatedAt: number;
};
```

- Lưu vào Dexie theo từng tab, debounce 300ms, chỉ ghi tab vừa đổi. Hết hạn sau 8 giờ, giữ như cũ. Thanh toán xong thì xoá tab.
- `checkoutAttempt` được lưu cùng tab. Nếu trình duyệt tắt giữa lúc đang lưu đơn, lần mở lại sẽ gửi lại **đúng key cũ** để biết đơn đã tạo hay chưa. Người dùng bấm thanh toán lần mới thì sinh key mới.
- Tồn đang bị tab khác giữ: selector `heldQtyBySku(excludeTabId)` tính từ store. Giữ cách tính ở client như hiện nay.
- Catalog: hook `useCatalog()` đọc Dexie, có chỉ mục tìm kiếm bỏ dấu (MiniSearch hoặc tự viết như `pos-product-simple-search.js`). Lần đầu tải snapshot, sau đó chỉ kéo delta. Định nghĩa khuyến mãi làm y như vậy.

## 4. Luồng thanh toán (máy trạng thái)

```
idle
 └─(Thanh toán / F3 / Enter)→ guardBasic          giỏ>0, không bận, quà ngoài đã duyệt, đối trừ đủ tiền
     └→ verifying                                  thay ensureCartReady
         ├─ tính KM tại chỗ bằng @tgs/pos-core (luôn chạy, cả offline)
         ├─ online: POST /pricing/quote (tồn / giá live)
         │   ├─ blockers → cartVerifyModal → (bỏ hàng hết tồn | xem lại) → idle | verifying
         │   ├─ changes  → cartVerifyModal(“Đã hiểu, tiếp tục”) → promotionGate
         │   └─ ok → promotionGate
         └─ offline / SOURCE_A_UNAVAILABLE: cảnh báo "không kiểm được tồn mới nhất" → promotionGate
promotionGate: còn lựa chọn KM chưa xử lý → promotionModal → (Tiến hành thanh toán) → minTotalGuard
minTotalGuard → dupCheck (POST /orders/dup-check; offline thì kiểm trên đơn trong máy) → dupModal(phép cộng) → paymentInput
paymentInput: cash → cashModal | split → splitModal | qr → (tạo đơn awaiting_payment) | credit → confirm
 └→ saving (POST /orders, Idempotency-Key = checkoutAttempt.idempotencyKey)
     ├─ lỗi mạng / 5xx → tự gửi lại cùng key (tối đa 3 lần), hết lượt → offline? vào hàng đợi : báo lỗi
     ├─ 409 IN_PROGRESS → chờ 1 giây, gửi lại cùng key
     ├─ 409 PRICE_CHANGED/OUT_OF_STOCK → verifying
     ├─ qr → qrPanel (SSE payment.confirmed | hết 5 phút → tạo mã mới | xác nhận tay + approve | huỷ → nhả tồn)
     └─ ok → receipt (bill, in tự động nếu bật)
         └→ einvoiceReview (nếu required) → issuing (job) → toast kết quả → done → tab mới
```

- Mỗi trạng thái quyết định **đúng một** modal hiển thị. Nhờ vậy không còn 4 kiểu modal và cũng không phải chặn Enter bằng tay.
- **Offline:** QR không dùng được (cần ngân hàng). Tiền mặt / chia tiền không có QR / bán nợ vẫn chạy: đơn vào `offline-queue`, bill in ngay với số trong dải của máy, đánh dấu "chờ đồng bộ".

## 5. Modal, toast, bàn phím

- **ModalHost** quản lý một ngăn xếp modal. Chỉ modal trên cùng nhận Enter / Esc. Mỗi modal khai `onEnter` (mặc định là nút chính) và `escClosable` (bill = false). Có hai thuộc tính `blockEnter` (QR xác nhận tay) và `enterCooldownMs` (mặc định 150), tái hiện đúng luật điều tiết Enter cũ.
- **Hotkeys** đăng ký theo scope `sale` / `modal` / `global`:

  | Phím | Tác dụng |
  |---|---|
  | F1 | Tìm sản phẩm |
  | F2 | Tìm khách |
  | F3 | Thanh toán |
  | F4 | Hoá đơn mới |
  | F8 | In |
  | F9 | Xoá giỏ |
  | F10 | Tổng quan |
  | Enter (không ở ô nhập, không có modal) | Thanh toán |
  | Enter trong ô tìm đang trống | Thanh toán |

- **Scanner service** dùng một listener duy nhất:
  - phím cách nhau <50ms trong ô tìm, hoặc <80ms toàn cục với ≥4 ký tự, thì coi là scan;
  - chỉ `preventDefault` khi chắc chắn là chuỗi scan (bản cũ chặn mọi phím ký tự);
  - chống quét đôi trong 800ms;
  - thứ tự tìm: Dexie → `/catalog/barcode/:code` → `/catalog/search`.
  - Camera dùng `platform/Scanner`: web là `barcode-detector` (zxing-wasm, file `.wasm` tự host cùng bundle, không tải từ CDN), Capacitor là ML Kit.
- **Toast:** một hàng đợi, 4 loại, 3 giây, hiện nhiều cái cùng lúc. Bỏ `alert` / `confirm` native, thay bằng `confirm()` dạng promise.

## 6. Giao diện PC / cảm ứng

- **Một** bộ màn, hai mật độ (`density = desktop | touch`). Tự chọn theo thiết bị, cho đổi tay, nhớ theo máy. Thay cho `TGS_POS_Mobile_V2` cùng thiết bị đo khổ màn và hộp hỏi "kiểu bày màn PC".
- Ở chế độ `touch`:
  - giỏ hiện dạng thẻ;
  - ô tìm khách và HTTT chuyển xuống thẻ thanh toán;
  - modal thành sheet đáy;
  - các màn của luồng chạm (chọn SP → giỏ → KM → thanh toán) là route con.
- **Theme:** bộ CSS variables theo `pos_branch_settings.theme` (Nền trắng, Trung Thu, Quốc Khánh, Mèo Thần Tài, Xanh lá, Cổ điển HTsoft…). Ảnh nền nạp lười. Cỡ chữ 90-140% và kiểu chữ theo máy.

## 7. Bản đồ JS cũ → module mới

| File cũ | Kích thước | Sang |
|---|---|---|
| `pos-tailwind.js` (khởi tạo, fetch guard, nonce, splash, số phiếu) | 59KB | `app/providers`, `api/`, `shell/` |
| `pos-cart.js`, `pos-category.js`, `pos-product-simple-search.js`, `pos-barcode.js` | ~220KB | `features/catalog`, `features/cart`, `platform/Scanner` |
| `pos-promotion.js`, `pos-gift-lots.js`, `pos-gift-approval.js`, manual-promotion-fallback | ~260KB | `features/promotion` + **engine ở `@tgs/pos-core`** (D14), port cùng với PHP `TGS_Promotion_*` |
| `pos-cart-verify.js` | 43KB | `checkout/CartVerifyModal` + `/pricing/quote` |
| `pos-payment.js`, `pos-split-payment.js`, `pos-vietinbank-check.js` | ~150KB | `features/checkout`, `features/einvoice` |
| `pos-order.js`, `pos-receipt-template.js` + `P/pos-receipt-template.php` | ~170KB | `checkout/`, `receipt/` + `core/receipt.ts` (một mẫu duy nhất) |
| `pos-customer.js`, `tgs-retail-buyer.js`, `pos-tax-lookup.js` | ~80KB | `features/customer`, `einvoice/BuyerForm`, validator trong `@tgs/pos-core` |
| `pos-exchange-return.js`, `pos-return-modal.js`, `pos-return-tax-preview.js` | ~60KB | `features/returns` |
| `pos-keyboard.js`, `pos-ui.js` (Enter guard, toast, column resize) | ~70KB | `shared/keyboard`, `shared/overlay`, `shared/toast`, `shared/grid` |
| `pos-persistence.js` | | `cart` store + Dexie |
| `pos-mobile-flow.js`, `mobile-stock-check` | 95KB | chế độ `touch` + `stock/StockCheck` |
| `pos-shift-close.js`, `pos-auto-reload.js`, `pos-activity-beacon.js` | | `cash/ShiftClose`, (bỏ auto-reload, thay bằng kiểm phiên bản bundle qua SSE), `activity/` |
| `pos-smart-grid.js`, `pos-table-excel-tools.js`, `pos-pagination` | 72KB+ | `shared/grid/DataGrid` |
| `pos-stats-dashboard.js`, `pos-bctk-reports.js`, `pos-stock-report.js`, … | ~200KB | `features/reports`, `features/stock` |
| `pos-viettel-tax.js` | 89KB | `einvoice/TaxCheckPage` |
| `pos-htsoft-import.js`, `pos-order-recon.js`, đối soát HTsoft trong BC bán hàng | 100KB | **Bỏ** (HTsoft đã ngừng); nếu vẫn cần đối soát Excel thì làm lại sau ([10](10-cau-hoi-mo.md) Q8) |
| `ajax.js` (`tmd_*` cũ), `data-table*.js`, `owl.carousel`, `autocomplete.min.js`, `graph-canvas.min.js` | ~600KB | Bỏ |

## 8. Chất lượng

- **`@tgs/pos-core`:**
  - test đơn vị cho tính tiền, thuế, làm tròn, chia tiền, voucher, validator, dùng chính các bộ số trong code PHP hiện tại (`TGS_Viettel_Invoice_Flow_Service`) làm dữ liệu kỳ vọng;
  - **engine khuyến mãi** có bộ test vàng sinh từ đơn thật, phải khớp 100% với engine PHP ([11](11-kiem-thu-doi-chieu.md)).
- **E2E Playwright** chạy trên fake API (luôn được) và trên shop1 (khi có API thật, cần nâng tồn). Các kịch bản:
  - bán tiền mặt;
  - chia tiền;
  - QR (mock VietinBank), huỷ QR nhả tồn;
  - bán nợ;
  - hoàn;
  - đổi trả;
  - bill Z;
  - review thuế;
  - chốt ca;
  - mất mạng giữa lúc lưu đơn rồi gửi lại (không tạo trùng);
  - bán offline rồi đồng bộ.
- **Ngân sách hiệu năng:**
  - bundle màn bán ≤ 400KB gzip, chưa tính SheetJS / zxing-wasm (hai thứ này nạp lười);
  - mở POS khi đã có cache ≤ 1,5 giây;
  - thêm SP vào giỏ, kể cả tính lại KM, ≤ 50ms;
  - chốt đơn tiền mặt ≤ 800ms (p95).
- Kiểm tra truy cập: modal có focus trap, phím tắt có nhãn (`aria-keyshortcuts`).
