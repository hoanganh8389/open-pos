# App máy tính POS — bản thử G11 (Electron)

> [2027-01-02 Võ Hoàng] G11 — bản thử nhỏ, Hoàng chốt Electron (đóng góp). **Không** thuộc gói plugin WP: `build-release.ps1` bỏ `desktop/`, `tools/Test-PosRelease.ps1` chặn nếu lọt vào ZIP.

Máy bán React hiện có (`react/dist`, bản `build:hybrid`) chạy trong cửa sổ Electron, nhưng gọi về **server tại máy** (127.0.0.1) thay cho WP. Server giữ dữ liệu ở SQLite, bán tiền mặt được khi mất mạng, có mạng thì đẩy đơn lên WP.

```
Electron main ──► server 127.0.0.1:<cổng> ──► SQLite (userData/pos-data/pos.sqlite)
     │              │  /wp-json/tgs-pos/v1/pos/*  (cùng đường dẫn + dạng trả lời như TGS_POS_Local_Api)
     │              │  /api/v1/m/*               (đường ketoan React gọi ở chế độ local)
     │              │  /pos/                     (react/dist + __POS_BOOT__ trỏ về máy)
     └─ cửa sổ ─────┘  vòng đồng bộ (15 s): ping WP → kéo dữ liệu chủ → đẩy hộp thư đi → xin thêm số
```

## Chạy

```bash
cd desktop
npm ci
node node_modules/electron/install.js   # npm 11 chặn script cài đặt: tải nhân Electron bằng tay một lần
npm run typecheck && npm test           # 19 ca (ca so với PHP cần php trên PATH, không có thì bỏ qua)
npm start                               # dựng + mở app, dữ liệu mẫu từ catalog-local-staging.json
npm run server                          # chỉ server (không cửa sổ), in dòng {"ready":true,"origin":...}
npm run package                         # thư mục chạy được out/TGS-POS-win32-x64 (chưa có bộ cài)
```

Nối WP (tuỳ chọn): `TGS_WP_SITE=http://127.0.0.1:8080/shop2/ TGS_WP_USER=<thu ngân> TGS_WP_PASSWORD=<mật khẩu>`.
Khác: `TGS_DESKTOP_DATA` (thư mục dữ liệu), `TGS_DESKTOP_PORT` (mặc định 17611), `TGS_REACT_DIST`, `TGS_SEED_CATALOG`, `TGS_DEVICE_ID`, `TGS_SYNC_MS`.
Kiểm khói cửa sổ: `TGS_DESKTOP_SMOKE=12000 TGS_DESKTOP_SMOKE_SHOT=anh.png npx electron .`

Kịch bản tự động trên WP tạm (không dùng CSDL thật, không docker):

```bash
SCENARIO_WP_ROOT=<thư mục WP tạm> SCENARIO_PHP=<php.exe> SCENARIO_PHP_INI=<php.ini> \
SCENARIO_MYSQL=<mariadb.exe> SCENARIO_DB_PORT=<cổng MariaDB tạm> npm run scenario
```

Kịch bản: WP tạm cấp dải số → tắt WP → chờ 160 s (ngoài khung ±2 phút nhịp kết nối, để WP coi là đơn bán lúc mất mạng) → mở ca → bán 3 đơn tiền mặt → in thử → chốt ca → bật WP → đồng bộ → gửi lại một đơn (phải trả phản hồi cũ) → đối chiếu CSDL WP: đủ 3 đơn, đúng số in trên bill, không trùng, 3 phiếu sổ, 3 dòng hộp thư đi kế toán, `offline_at` có và duyệt `posted`. `SCENARIO_OFFLINE_WAIT_S=0` để chạy nhanh (bỏ ca kiểm offline).

## Có gì

| Phần | Tệp | Ghi chú |
|---|---|---|
| CSDL | `src/server/db.ts` | `node:sqlite` có sẵn trong Electron 45 (Node 24) — không cần mô-đun native. Bảng theo dạng WP: `local_ledger*`, `shifts`, `local_orders`, `outbox`, `idempotency`, `code_pool`, `catalog_items`, `stock`, `promo_defs` |
| Ghi đơn | `src/server/orders.ts` | chuyển từ `TGS_POS_Local_Orders::create`: cùng mã lỗi / trạng thái; kiểm giá + luật đơn bằng `@tgs/pos-core` (`checkOrderDraft`), KM bằng `promoCheck.ts` (chuyển từ `TGS_POS_Promo_Check`) |
| Ca | `src/server/shift.ts` | mở / đang mở / chốt, tổng hợp như `TGS_POS_Local_Shift::summary` |
| Số phiếu | `src/server/sequence.ts` | chỉ dùng số WP cấp (dải giữ chỗ); hết số → 409 `POS_CODE_POOL_EMPTY` |
| Đồng bộ | `src/server/sync.ts`, `wp.ts` | kéo bootstrap / danh mục / tồn / KM; đẩy `POST /tgs-pos/v1/pos/orders` với `Idempotency-Key` = id đơn, `offlineCreatedAt` khi bán lúc mất mạng; lùi dần khi lỗi mạng, 4xx nghiệp vụ → `rejected` |
| In | `src/server/printer.ts` | ESC/POS ra tệp `data/prints/<số>.bin` + `.txt` (máy in giả) |

Kiểm tương đương: `test/golden.test.ts` chạy 839 giỏ mẫu của React (`pos-core`) qua server máy — kết quả khớp bộ mẫu PHP; `test/promo.test.ts` chạy bộ KM mẫu qua cả TS và `TGS_POS_Promo_Check` PHP thật.

## Chưa làm (việc sau)

- **Ghép máy / token thiết bị**: bản thử đăng nhập WP bằng cookie + nonce của tài khoản thu ngân (biến môi trường). Cần: ghép máy bằng mã một lần → token thiết bị, lưu bằng `safeStorage`.
- **PIN thu ngân**, nhiều thu ngân một máy, khoá màn.
- **Tự cập nhật** (ký số bộ cài, kênh phát hành), bộ cài NSIS / MSIX, biểu tượng.
- **Máy in thật** USB / LAN, tiếng Việt có dấu (bảng mã máy in), ngăn kéo tiền.
- Nghiệp vụ ngoài tiền mặt: chuyển khoản QR, nợ, bill Z, hạn mức KM, nhiều kho, hoàn / đổi, khách hàng, hoá đơn điện tử — server trả 404 `NOT_AVAILABLE_ON_DESKTOP` hoặc chặn ở luật đơn.
- Job CI cho `desktop/` (hiện chạy tay: `npm test`, kịch bản cần WP tạm).
- Mã hoá CSDL tại máy, sao lưu.

## Phụ thuộc (chỉ devDependencies của desktop/)

| Gói | Giấy phép | Dùng |
|---|---|---|
| electron 45.8.3 | MIT | vỏ app (gói kèm Chromium — giấy phép trong `LICENSES.chromium.html` của bản đóng gói) |
| @electron/packager 20.3.1 | BSD-2-Clause | đóng gói thử |
| esbuild 0.28.2 | MIT | gộp main + server + pos-core thành một tệp |
| zod 4 | MIT | pos-core cần (gộp vào bản dựng) |
| typescript 6 | Apache-2.0 | kiểm kiểu |
| vitest 5 | MIT | test |
| @types/node | MIT | kiểu Node |

Bản đóng gói không kèm `node_modules`: `build/main.cjs` đã gộp đủ.
