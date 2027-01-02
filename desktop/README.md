# App máy tính POS — G11 (Electron)

> [2027-01-02 Võ Hoàng] G11 — bản thử nhỏ, Hoàng chốt Electron (đóng góp). **Không** thuộc gói plugin WP: `build-release.ps1` bỏ `desktop/`, `tools/Test-PosRelease.ps1` chặn nếu lọt vào ZIP.
> [2027-01-02 Võ Hoàng] G11 bước 2 (Hoàng chốt 02/01/2027): ghép máy bằng token thiết bị, better-sqlite3, job CI, bảng mã in chọn được (raster mặc định), PIN khoá máy.

Máy bán React hiện có (`react/dist`, bản `build:hybrid`) chạy trong cửa sổ Electron, nhưng gọi về **server tại máy** (127.0.0.1) thay cho WP. Server giữ dữ liệu ở SQLite, bán tiền mặt được khi mất mạng, có mạng thì đẩy đơn lên WP bằng token thiết bị.

```
Electron main ──► server 127.0.0.1:<cổng> ──► SQLite (userData/pos-data/pos.sqlite, better-sqlite3)
     │              │  /wp-json/tgs-pos/v1/pos/*  (cùng đường dẫn + dạng trả lời như TGS_POS_Local_Api)
     │              │  /api/v1/m/*               (đường ketoan React gọi ở chế độ local)
     │              │  /pos/                     (react/dist + __POS_BOOT__ trỏ về máy)
     │              │  /desktop/ui/*             (ghép máy, mở khoá PIN, cài đặt máy)
     └─ cửa sổ ─────┘  vòng đồng bộ (15 s): ping WP → kéo dữ liệu chủ → đẩy hộp thư đi → xin thêm số
                       (gọi WP bằng X-TGS-Device-Token + X-Device-Id, không cookie / nonce / mật khẩu)
```

## Chạy

```bash
cd desktop
npm ci
node node_modules/electron/install.js   # npm 11 chặn script cài đặt: tải nhân Electron bằng tay một lần
npm run typecheck && npm test           # 28 ca (ca so với PHP cần php trên PATH, không có thì bỏ qua)
npm start                               # dựng + mở app (chưa ghép: trang ghép máy; có danh mục mẫu thì vào thử được)
npm run server                          # chỉ server (không cửa sổ), in dòng {"ready":true,"origin":...}
npm run package                         # thư mục chạy được out/TGS-POS-win32-x64 (chưa có bộ cài)
```

Biến môi trường: `TGS_DESKTOP_DATA` (thư mục dữ liệu), `TGS_DESKTOP_PORT` (mặc định 17611), `TGS_REACT_DIST`, `TGS_SEED_CATALOG`, `TGS_DEVICE_ID`, `TGS_SYNC_MS`, `TGS_PRINT_ENCODING` (`raster` | `cp1258` | `tcvn3` | `ascii`, chỉ dùng khi máy chưa cài). Ghép không giao diện (kịch bản, máy chưa ghép hoặc đã bị thu hồi): `TGS_WP_SITE=<địa chỉ shop> TGS_PAIR_CODE=<mã ghép>`. **Không còn** `TGS_WP_USER` / `TGS_WP_PASSWORD`.
Kiểm khói cửa sổ: `TGS_DESKTOP_SMOKE=12000 TGS_DESKTOP_SMOKE_SHOT=anh.png npx electron .` (in phiên bản Electron + SQLite đang chạy).

Kịch bản tự động trên WP tạm (không dùng CSDL thật, không docker; WP tạm phải có bản plugin có `TGS_POS_Device_Token`):

```bash
SCENARIO_WP_ROOT=<thư mục WP tạm> SCENARIO_PHP=<php.exe> SCENARIO_PHP_INI=<php.ini> \
SCENARIO_MYSQL=<mariadb.exe> SCENARIO_DB_PORT=<cổng MariaDB tạm> npm run scenario
```

Kịch bản: quản trị WP tạm cấp mã ghép → máy ghép, kéo dữ liệu chủ, nhận dải số → kiểm token qua HTTP thật (route bán 200; route quản trị / REST lõi / sai mã máy bị chặn; không token 401) → tắt WP → chờ 160 s (ngoài khung ±2 phút nhịp kết nối, để WP coi là đơn bán lúc mất mạng) → mở ca → bán 3 đơn tiền mặt → in thử → chốt ca → bật WP → đồng bộ → gửi lại một đơn (phải trả phản hồi cũ) → đối chiếu CSDL WP (đủ 3 đơn, đúng số in trên bill, không trùng, 3 phiếu sổ, 3 dòng hộp thư đi kế toán, `offline_at` có và duyệt `posted`) → bán đơn 4 → quản trị thu hồi máy → máy biết bị thu hồi, đơn 4 vẫn chờ, bán mới bị chặn → cấp mã mới, ghép lại → đơn 4 lên WP. `SCENARIO_OFFLINE_WAIT_S=0` để chạy nhanh (bỏ ca kiểm offline).

## Ghép máy (quản trị shop)

1. wp-admin của shop › **POS › Máy tính bán hàng** (cần quyền quản trị shop — `manage_options` — hoặc quản trị mạng).
2. Chọn **tài khoản thu ngân** máy sẽ đứng tên (tài khoản của shop, được dùng POS), gõ tên máy (vd "Quầy 1"), bấm **Cấp mã ghép**. Mã dạng `XXXXX-XXXXX`, hiện **một lần**, hết hạn sau **10 phút**, dùng một lần.
3. Trên máy: mở app → trang **Ghép máy với cửa hàng** → gõ địa chỉ cửa hàng (trang quản trị có ghi sẵn), mã ghép, tên máy, PIN (tuỳ chọn) → **Ghép máy**. App kéo danh mục, xin dải số rồi vào máy bán.
4. Xem / thu hồi: cùng trang, bảng **Máy đã ghép** (thu ngân, lúc ghép + IP, lần gọi cuối). **Thu hồi** → lần gọi sau WP trả 401 `POS_DEVICE_REVOKED`: máy ngừng gọi WP, chặn bán mới, đơn chưa gửi vẫn nằm ở máy. Cấp mã mới + ghép lại (cùng máy) → đơn chờ được đẩy tiếp; token cũ của máy tự bị thu hồi.

Phía WP (`includes/class-tgs-pos-device-token.php`, PR riêng): token `tgsd_…` 32 byte ngẫu nhiên, WP chỉ giữ **sha256**; mã ghép cũng chỉ giữ băm; sai mã 10 lần / 15 phút theo IP → 429. Token chỉ đăng nhập ở các route thu ngân cần (bootstrap, danh mục, tìm hàng, tồn, khuyến mại, hạn mức KM, xin số, ghi đơn) và chỉ cho đúng mã máy đã ghép; luật quyền POS của site vẫn áp cho tài khoản thu ngân. Đường lùi: `define('TGS_POS_DEVICE_PAIRING', false)` hoặc tuỳ chọn mạng `tgs_pos_device_pairing = 0` → không cấp mã / không ghép được; máy đã ghép vẫn đẩy đơn (muốn chặn thì thu hồi); web POS không đổi.

Tại máy: token niêm phong bằng `safeStorage` của Electron (Windows: DPAPI theo tài khoản Windows) trước khi ghi SQLite. `npm run server` / test dùng hộp thường (chỉ base64 — máy dev).

## PIN khoá máy

Một PIN cho máy (4–8 số), đặt lúc ghép hoặc ở **Cài đặt máy** (`/desktop/ui/settings`). CSDL giữ muối + băm scrypt. Máy có PIN thì mở app ở trạng thái **khoá**: API bán trả 423 `POS_LOCKED`, cửa sổ về trang mở khoá. Sai 5 lần liền → khoá 5 phút (kể cả PIN đúng). "Khoá máy" ở trang cài đặt khoá ngay.

## Máy in

Cách in chữ Việt chọn ở **Cài đặt máy** (lưu trong CSDL máy), in thử ra tệp:

| Cách | Gửi máy in | Ghi chú |
|---|---|---|
| `raster` (mặc định) | ảnh 1 bit 576 điểm (GS v 0), chữ vẽ bằng bộ chữ điểm 12×24 có đủ dấu (`src/server/fontVi.ts`, dẫn xuất DejaVu Sans Mono, sinh bằng `scripts/gen-font.ps1`) | chắc ra dấu trên máy ESC/POS in được ảnh; ~20–40 KB/bill |
| `cp1258` | chữ Windows-1258 + `ESC t n` (mặc định 52 theo bảng Epson) | số bảng mã tuỳ máy, sửa ở ô "Số bảng mã" |
| `tcvn3` | chữ TCVN3 (ABC) + `ESC t n` (mặc định 30) | chữ hoa có dấu thanh in thành chữ thường |
| `ascii` | chữ bỏ dấu | như bản thử |

Vẫn là **máy in giả**: `data/prints/<số>.bin` (đúng byte gửi máy) + `.txt` (UTF-8). Chưa thử máy in thật nào.

## better-sqlite3

Đổi từ `node:sqlite` sang `better-sqlite3` 13.2 (Hoàng chốt ý 4). Gói có sẵn bản dựng **Node-API** cho win32 / linux / darwin (x64, arm64): cùng một tệp `.node` nạp được trong Node 24 (test, `npm run server`) và Electron 45 (bản đóng gói) — **không phải dựng lại** theo phiên bản Electron. `@electron/rebuild` đã thử: với gói này nó dựng lại từ mã nguồn (node-gyp, cần Visual Studio C++ và tải header Electron) — máy dev không có trình dịch C++, và cũng không cần vì bản Node-API đã chạy trong Electron (kiểm khói bản đóng gói in `electron 45.8.3`, `sqlite 3.54.1`). Bản đóng gói chép `lib/` + `prebuilds/win32-x64.node` vào `resources/app.asar.unpacked/node_modules/better-sqlite3`.

## CI

`.github/workflows/desktop.yml`: Ubuntu, Node 24, PHP 8.2; `npm ci --ignore-scripts` → `npm run typecheck` → `npm test`. Chạy khi `desktop/`, `react/packages/pos-core/`, `react/src/api/inbound/`, `includes/promo-core/`, `tests/golden-carts/` đổi.

## Có gì

| Phần | Tệp | Ghi chú |
|---|---|---|
| CSDL | `src/server/db.ts` | better-sqlite3. Bảng theo dạng WP: `local_ledger*`, `shifts`, `local_orders`, `outbox`, `idempotency`, `code_pool`, `catalog_items`, `stock`, `promo_defs`, `settings` |
| Ghi đơn | `src/server/orders.ts` | chuyển từ `TGS_POS_Local_Orders::create`: cùng mã lỗi / trạng thái; kiểm giá + luật đơn bằng `@tgs/pos-core` (`checkOrderDraft`), KM bằng `promoCheck.ts` (chuyển từ `TGS_POS_Promo_Check`) |
| Ca | `src/server/shift.ts` | mở / đang mở / chốt, tổng hợp như `TGS_POS_Local_Shift::summary` |
| Số phiếu | `src/server/sequence.ts` | chỉ dùng số WP cấp (dải giữ chỗ); hết số (kể cả lúc mất mạng) → 409 `POS_CODE_POOL_EMPTY`, không số tạm (Hoàng chốt ý 1) |
| Ghép máy | `src/server/device.ts`, `secrets.ts`, `wp.ts` | mã một lần → token; niêm phong bằng safeStorage; thu hồi → dừng gọi WP, chặn bán mới |
| Đồng bộ | `src/server/sync.ts` | kéo bootstrap / danh mục / tồn / KM; đẩy `POST /tgs-pos/v1/pos/orders` với `Idempotency-Key` = id đơn, `offlineCreatedAt` khi bán lúc mất mạng; lùi dần khi lỗi mạng, 4xx nghiệp vụ → `rejected`; bị thu hồi → dừng, giữ `pending` |
| PIN | `src/server/pin.ts` | scrypt, khoá 5 phút sau 5 lần sai |
| In | `src/server/printer.ts`, `fontVi.ts` | ESC/POS raster / CP1258 / TCVN3 / không dấu, ra tệp (máy in giả) |
| Trang máy | `src/server/ui.ts` | ghép máy, mở khoá, cài đặt máy |

Kiểm tương đương: `test/golden.test.ts` chạy 839 giỏ mẫu của React (`pos-core`) qua server máy — kết quả khớp bộ mẫu PHP; `test/promo.test.ts` chạy bộ KM mẫu qua cả TS và `TGS_POS_Promo_Check` PHP thật.

## Chưa làm (việc sau)

- **Nhiều thu ngân một máy**: mỗi người một PIN, quyền kéo từ WP khi có mạng (hiện một PIN cho máy, máy đứng tên một tài khoản thu ngân); tự khoá khi để không.
- **Tự cập nhật** (ký số bộ cài, kênh phát hành), bộ cài NSIS / MSIX, biểu tượng.
- **Máy in thật** USB / LAN (cổng 9100), ngăn kéo tiền; thử bảng mã CP1258 / TCVN3 trên máy thật.
- Nghiệp vụ ngoài tiền mặt: chuyển khoản QR, nợ, bill Z, hạn mức KM, nhiều kho, hoàn / đổi, khách hàng, hoá đơn điện tử — server trả 404 `NOT_AVAILABLE_ON_DESKTOP` hoặc chặn ở luật đơn.
- Mã hoá CSDL tại máy, sao lưu.

## Phụ thuộc (chỉ devDependencies của desktop/)

| Gói | Giấy phép | Dùng |
|---|---|---|
| electron 45.8.3 | MIT | vỏ app (gói kèm Chromium — giấy phép trong `LICENSES.chromium.html` của bản đóng gói) |
| @electron/packager 20.3.1 | BSD-2-Clause | đóng gói thử |
| better-sqlite3 13.2 | MIT | SQLite tại máy (bản dựng Node-API, chép vào bản đóng gói) |
| esbuild 0.28.2 | MIT | gộp main + server + pos-core thành một tệp |
| zod 4 | MIT | pos-core cần (gộp vào bản dựng) |
| typescript 6 | Apache-2.0 | kiểm kiểu |
| vitest 5 | MIT | test |
| @types/node, @types/better-sqlite3 | MIT | kiểu |

Bộ chữ in `fontVi.ts`: ảnh điểm dẫn xuất từ DejaVu Sans Mono 2.37 (giấy phép Bitstream Vera + phần DejaVu thuộc phạm vi công cộng; thông báo giấy phép ở đầu tệp). Bản đóng gói chỉ kèm `build/main.cjs` (đã gộp) + better-sqlite3.
