# 07. Frontend React (repo `tgs-pos-react`)

> **Cập nhật 23/10/2026 (D9, D12):**
> - Code nằm ở repo **`tgs-pos-react`**, nền là prototype của đồng nghiệp ([12](12-tan-dung-tgs-pos-react.md)). Repo dùng **React 19 / router 7 / Vite 8**, giữ nguyên, không hạ về React 18.
> - Không có `packages/pos-core` hay `@ketoan/contracts`. Thay vào đó là `src/core/` và `src/api/schema.d.ts` sinh từ OpenAPI của kế toán.
> - Có thêm thư mục **`src/mocks/` (🧪 FAKE API, MSW)**. Mọi màn chỉ đọc dữ liệu qua `src/api/hooks`, **không import JSON trực tiếp**, để đổi sang API thật không phải sửa màn ([13](13-fake-api.md)).
> - Dải "DỮ LIỆU GIẢ" hiện khi `VITE_API_MODE != real`.

## 1. Stack

| Việc | Chọn | Lý do |
|---|---|---|
| Framework | React 19 + TypeScript + Vite (theo repo `tgs-pos-react`) | Kiểu dữ liệu sinh từ OpenAPI của kế toán |
| Fake API | MSW 2 + store giả trong bộ nhớ | 🧪 Giao diện chạy độc lập khi API kế toán chưa có ([13](13-fake-api.md)) |
| Dữ liệu server | TanStack Query 5 | `apps/web` đã dùng. Có cache, retry, xoá cache khi nhận SSE |
| State cục bộ | **Zustand** (+ immer) | Tab hoá đơn, giỏ, phiên, cấu hình máy. Store nhỏ, tách theo miền, không còn một object khổng lồ |
| Luồng thanh toán | Reducer máy trạng thái (hoặc XState) | Thay chuỗi cờ `isSaving`, `isVerifying`, `showCashInputModal`… bằng trạng thái tường minh |
| Form | react-hook-form + zod (schema từ `contracts` / `pos-core`) | Validate client và server dùng chung một schema |
| Bảng | TanStack Table + TanStack Virtual | Thay smart-grid: lọc theo cột (16 toán tử), kéo cột, footer tổng, ảo hoá |
| UI | Tailwind + Radix primitives (shadcn/ui) | Radix lo focus trap, aria, portal cho modal. Theme bằng CSS variables. Xem [10](10-cau-hoi-mo.md) Q9 |
| IndexedDB | Dexie | Catalog snapshot, giỏ nháp (thay `localStorage.tgs_pos_cart_state`), cấu hình máy |
| Excel | SheetJS (đang dùng), nạp lười | |
| Barcode camera | `@zxing/browser` (web), ML Kit (Capacitor) | |
| Router | react-router 6. URL dạng `/pos/…`; WP thêm rewrite `^pos/(.*)$` → trang POS | Thay iframe tab |
| Test | Vitest + Testing Library; Playwright cho e2e | Playwright đã dùng được để khảo sát (xem ảnh) |
| i18n | Chỉ tiếng Việt, gom câu trong `messages/vi.ts` | |

## 2. Cấu trúc thư mục

```
apps/pos/src/
├─ main.tsx, app/
│   ├─ providers.tsx        QueryClient, AuthProvider (đổi vé SSO), ThemeProvider, ModalHost, ToastHost
│   ├─ router.tsx           /pos (bán hàng), /pos/orders, /pos/reports/*, /pos/stock/*, /pos/transfers/*…
│   └─ shell/               header + menu (theo quyền trong bootstrap), thanh tab làm việc, splash
├─ features/
│   ├─ sale/                màn bán hàng: SaleScreen, Toolbar (lý do xuất, ca, HTTT, nguồn bán), InvoiceTabs
│   ├─ catalog/             useCatalog (Dexie + delta), ProductSearch (dropdown 7 cột), LotPicker, HsdPicker
│   ├─ cart/                store/cart.ts (tabs), CartGrid (13 cột, sửa tại chỗ), CartTotals
│   ├─ customer/            CustomerSearch, CustomerForm, InlineCustomerFields, NationalLookup
│   ├─ promotion/           PromotionModal, GiftPickers, ManualGift, GiftApproval
│   ├─ checkout/            checkoutMachine.ts, CartVerifyModal, CashModal, SplitPaymentModal,
│   │                       QrPaymentPanel, DupSaleGuard, MinTotalGuard, ExchangeConfirm
│   ├─ receipt/             ReceiptView (dựng từ pos-core/receipt), PrintService, NoteEditor
│   ├─ einvoice/            ItemReviewPanel, BuyerForm (tra MST), InvoicePreview, CqtStatusModal, TaxCheckPage
│   ├─ orders/              OrdersPage, OrderDetailModal (dùng chung), PaymentHistoryModal, ReceiptMethodModal
│   ├─ returns/             ReturnModal (một bản cho cả Đơn hàng / Khách hàng / Báo cáo), ReturnHistoryPage
│   ├─ customers/           CustomersPage, CustomerOrdersModal, CustomerLookupPage
│   ├─ stock/               StockReportPage, StockLedgerPage, StockCardPage, ExpiringPage, AdjustmentPages, ShelfLayoutPage
│   ├─ transfers/           TransfersPage, TransferDetail, TransferLog, StockRequestList/Editor
│   ├─ cash/                CashFundPage, CashTransferList/Editor, ShiftClose
│   ├─ reports/             DashboardPage, SalesReport, SalesSummary, Collections, ByCategory, Daily, Cskh, Policies, Bank
│   ├─ settings/            ReceiptSettings, ThemePicker, QrConfig, FontScale
│   └─ activity/            ActivityPage, activityBeacon
├─ shared/
│   ├─ api/                 client.ts (fetch + JWT + refresh + Idempotency-Key + map error.code→message), sse.ts
│   ├─ ui/                  Button, Input, Select, MoneyInput, DateRange, Badge…
│   ├─ overlay/             ModalHost (stack), Dialog, Sheet, FullscreenPanel, confirm(), approve() (PIN quản lý)
│   ├─ toast/               ToastHost (hàng đợi, 4 loại)
│   ├─ grid/                DataGrid (lọc cột, footer, resize, export), ReportPage, DocumentListPage, DocumentEditor
│   ├─ keyboard/            hotkeys.ts (registry có scope), enterGuard.ts
│   └─ format/              tiền, ngày, SĐT che
└─ platform/                Scanner, Printer, SecureStore, Share: bản web và bản Capacitor
```

## 3. State

```ts
// store/cart.ts (phác thảo)
type InvoiceTab = {
  id: string;                 // = order id (UUID v7) sẽ gửi lên server
  title: string;              // "Hóa đơn 1"
  reservedCode?: string;      // số phiếu đã giữ, không còn hỏi lại mỗi lần đổi tab
  meta: { exportReason; shift; paymentMode; saleSource; businessDate };
  customer: CustomerRef | RetailBuyer;
  buyer?: BuyerInfo;
  lines: CartLine[];
  promotionSelections: PromotionSelection[];   // ở đúng 1 chỗ: trong tab
  manualGifts: { status: 'none'|'composing'|'pending'|'approved'|'rejected'; lines: string[] };
  exchange?: ExchangeDraft;
  note: string;
  lastQuote?: QuoteResult;    // kết quả /pricing/quote gần nhất
  updatedAt: number;
};
```

- Lưu vào Dexie theo từng tab, debounce 300ms, chỉ ghi tab vừa đổi. Hết hạn sau 8 giờ, giữ như cũ. Thanh toán xong thì xoá tab.
- Tồn đang bị tab khác giữ: selector `heldQtyBySku(excludeTabId)` tính từ store. Giữ cách tính ở client như hiện nay.
- Catalog: hook `useCatalog()` đọc Dexie, có chỉ mục tìm kiếm bỏ dấu (MiniSearch hoặc tự viết như `pos-product-simple-search.js`). Lần đầu tải snapshot, sau đó chỉ kéo delta.

## 4. Luồng thanh toán (máy trạng thái)

```
idle
 └─(Thanh toán / F3 / Enter)→ guardBasic          giỏ>0, không bận, quà ngoài đã duyệt, đối trừ đủ tiền
     └→ verifying (POST /pricing/quote, force)    thay ensureCartReady
         ├─ blockers → cartVerifyModal → (bỏ hàng hết tồn | xem lại) → idle | verifying
         ├─ changes  → cartVerifyModal(“Đã hiểu, tiếp tục”) → promotionGate
         └─ ok → promotionGate
promotionGate: còn lựa chọn KM chưa xử lý → promotionModal → (Tiến hành thanh toán) → minTotalGuard
minTotalGuard → dupCheck (POST /orders/dup-check) → dupModal(phép cộng) → paymentInput
paymentInput: cash → cashModal | split → splitModal | qr → (tạo đơn awaiting_payment) | credit → confirm
 └→ saving (POST /orders, Idempotency-Key = tab.id)
     ├─ 409 PRICE_CHANGED/OUT_OF_STOCK → verifying
     ├─ qr → qrPanel (SSE payment.confirmed | hết 5 phút → tạo mã mới | xác nhận tay + approve)
     └─ ok → receipt (bill, in tự động nếu bật)
         └→ einvoiceReview (nếu required) → issuing (job) → toast kết quả → done → tab mới
```

Mỗi trạng thái quyết định **đúng một** modal hiển thị. Nhờ vậy không còn 4 kiểu modal và cũng không phải chặn Enter bằng tay.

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
| `pos-tailwind.js` (khởi tạo, fetch guard, nonce, splash, số phiếu) | 59KB | `app/providers`, `shared/api`, `shell/` |
| `pos-cart.js`, `pos-category.js`, `pos-product-simple-search.js`, `pos-barcode.js` | ~220KB | `features/catalog`, `features/cart`, `platform/Scanner` |
| `pos-promotion.js`, `pos-gift-lots.js`, `pos-gift-approval.js`, manual-promotion-fallback | ~260KB | `features/promotion` + **engine ở `pos-core`/API** (Q1) |
| `pos-cart-verify.js` | 43KB | `checkout/CartVerifyModal` + `/pricing/quote` |
| `pos-payment.js`, `pos-split-payment.js`, `pos-vietinbank-check.js` | ~150KB | `features/checkout`, `features/einvoice` |
| `pos-order.js`, `pos-receipt-template.js` + `P/pos-receipt-template.php` | ~170KB | `checkout/`, `receipt/` + `pos-core/receipt.ts` (một mẫu duy nhất) |
| `pos-customer.js`, `tgs-retail-buyer.js`, `pos-tax-lookup.js` | ~80KB | `features/customer`, `einvoice/BuyerForm`, `pos-core/validators` |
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

- **`pos-core`:** test đơn vị cho tính tiền, thuế, làm tròn, chia tiền, voucher, validator. Dùng chính các bộ số trong code PHP hiện tại (`TGS_Viettel_Invoice_Flow_Service`) làm dữ liệu kỳ vọng.
- **E2E Playwright** trên shop1, có dữ liệu test (cần nâng tồn):
  - bán tiền mặt;
  - chia tiền;
  - QR (mock VietinBank);
  - bán nợ;
  - hoàn;
  - đổi trả;
  - bill Z;
  - review thuế;
  - chốt ca.
- **Ngân sách hiệu năng:**
  - bundle màn bán ≤ 400KB gzip (khi chưa tính SheetJS / ZXing nạp lười);
  - mở POS khi đã có cache ≤ 1,5 giây;
  - thêm SP vào giỏ ≤ 50ms;
  - chốt đơn tiền mặt ≤ 800ms (p95).
- Kiểm tra truy cập: modal có focus trap, phím tắt có nhãn (`aria-keyshortcuts`).
