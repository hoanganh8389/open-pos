# tgs_pos_react

Giao diện POS mới của Thế Giới Sữa (React + TypeScript). Kế hoạch đầy đủ: `tgs_pos/docs/ke-hoach-react-api/` (đọc `00-README.md` trước).

Hiện **chưa có API thật**: mọi endpoint `/api/v1/pos/*` chạy bằng fake API (MSW) trong repo này, đúng hợp đồng ở docs 06. Màn hình có dải vàng "DỮ LIỆU GIẢ" khi còn dùng fake.

## Chạy

Cần Node 22 trở lên.

```bash
npm install
npm run dev          # http://localhost:5173/pos/
npm run check        # typecheck + lint + test (chạy trước khi push)
npm run e2e          # 31 bài kiểm trên trình duyệt thật (Edge có sẵn; E2E_CHANNEL=chrome để đổi), tự bật dev server
npm run build        # bản cho WP: dist/ + dist/.vite/manifest.json, trang vỏ WP nạp qua manifest
npm run e2e:wp       # build rồi chạy bản build trong vỏ WP giả lập (vé SSO, F5 ở /pos/, bán trọn đơn)
npm run build:demo   # bản demo Vercel, phục vụ ở /
```

Trang thử chuỗi client → fake API: `/pos/dev/api`. Thêm `?scenario=lost_response` (hoặc `out_of_stock`, `price_changed`, `in_progress`, `session_expired`, `source_a_down`, `network_flaky`, `offline`, `slow`) để thử các nhánh lỗi; `?mockLatency=2000` để thử mạng chậm.

## Chạy trong WordPress

Trang vỏ nằm ở `tgs_pos/includes/class-tgs-pos-react-shell.php` (docs 04 §3). Shop bật cờ thì `/pos/` và mọi `/pos/*` trả trang vỏ: nạp bundle trong `tgs_pos_react/dist/`, truyền `window.__POS_BOOT__` (`basename`, `apiBase`, vé SSO 60 giây, `branchCode`, `mockWorker`). React đổi vé lấy phiên ở `POST /pos/auth/exchange`; fake API đọc tên người + shop trong vé. Shop chưa bật vẫn dùng POS cũ.

Thử trên WP local (LocalWP `thegioisua`):

1. `npm run build` trong plugin này.
2. File hosts: thêm `127.0.0.1 shop1.thegioisua.local` (multisite theo tên miền con, LocalWP chỉ thêm tên miền chính).
3. Bật plugin `tgs_pos` cho shop1 (hoặc cả mạng), shop1 phải có trang slug `pos`.
4. Quản trị mạng → Cài đặt → **POS React** → chọn Shop 1 → Lưu.
5. Mở `https://shop1.thegioisua.local/pos/` (màn bán; `/pos/sale` cũ tự chuyển về đây).

Cấu hình trong `wp-config.php` (không bắt buộc khi chạy với fake API): `TGS_POS_SSO_SECRET` (khoá chung với server POS; **bắt buộc khi chạy thật**), `TGS_POS_API_BASE`, `TGS_POS_REACT_DIST_DIR` / `TGS_POS_REACT_DIST_URL`.

## Hợp đồng API (OpenAPI)

`openapi/pos.yaml` là nguồn duy nhất của hợp đồng `/api/v1/pos/*` khi chưa có API thật.

1. Sửa `openapi/pos.yaml`.
2. `npm run gen:api` → sinh lại `src/api/schema.d.ts` (`src/api/types.ts` chỉ đặt tên lại các kiểu trong đó, không viết tay).
3. Sửa fake API cho khớp; `npm run check` chạy `src/api/contract.test.ts`, kiểm mọi phản hồi của fake (cả phản hồi lỗi) khớp file đặc tả.

`gen:api` chạy `openapi-typescript` qua `npx` kèm TypeScript 5 (công cụ chưa hỗ trợ TS 6 của dự án), không cần cài thêm.

## Chế độ API (`.env.local`)

| Biến | Giá trị |
|---|---|
| `VITE_API_MODE` | `mock` (mặc định), `hybrid`, `real` |
| `VITE_API_REAL` | chế độ `hybrid`: nhóm đi API thật, ví dụ `orders,auth` (các nhóm: `catalog`, `auth`, `bootstrap`, `orders`) |
| `VITE_API_BASE` | gốc API, mặc định `/api/v1` |

Bản build `real` không chứa MSW.

## Cấu trúc

```
packages/pos-core/   logic dùng chung client / server (@tgs/pos-core): tiền, giỏ, UUID v7, hash idempotency, mã lỗi.
                     Engine khuyến mãi và thuế sẽ port vào đây (D14).
src/app/             khởi động, router (basename /pos), providers, shell
src/api/             client.ts (JWT, refresh, Idempotency-Key, mã lỗi), types.ts, hooks/  ← màn hình chỉ gọi API qua đây
src/core/messages/   câu thông báo tiếng Việt theo mã lỗi
src/mocks/           🧪 fake API: handlers/group-a (danh mục, tồn), handlers/group-b (phiên, bootstrap, đơn), db.ts, scenarios.ts
src/components/ui/   component shadcn/ui (Radix). Thêm: npx shadcn@latest add <tên>
src/features/        màn hình mới theo nghiệp vụ
src/shared/ui/pos/   khối dựng màn bán giống màn POS cũ (PosButton, PosInput, PosField, PosTable…): lớp CSS pos-* của nút / ô / bảng chỉ khai ở đây
src/data/            JSON chụp dữ liệu website (scripts/ sinh ra); màn prototype cũ (pages/, store/…) đã bỏ 25/11/2026
```

## Quy ước giao diện (D18)

- Chỉ dùng token trong `src/index.css` (`bg-primary`, `text-muted-foreground`, `text-success`, `text-dense`…). **Không** viết mã màu hex hay `[13px]` trong code mới; ESLint chặn.
- Modal, dropdown, toast… dùng component trong `src/components/ui`, không tự viết lớp phủ.
- `npm run lint` kiểm code mới; `npm run lint:all` kiểm cả prototype cũ (còn lỗi cũ, sửa dần khi làm lại từng màn).

## Fixture

`src/mocks/fixtures/` sinh bằng `node scripts/export-fixtures.mjs` (cần Docker `tgs-ketoan` đang chạy):

- danh mục, ĐVT, thuế suất: phần mềm kế toán qua `GET /api/v1/catalog/feed/products` (đăng nhập bằng tài khoản seed trong `.env` của tgs-ketoan, hoặc `KETOAN_TOKEN`). Nếu con trỏ feed đứng yên (lỗi phía kế toán, docs 15 §5) thì tự đọc thẳng DB kế toán, chỉ đọc;
- giá niêm yết (đã gồm thuế) và barcode: `scripts/data/wp-products.json`, trích từ dump WP bằng `node scripts/extract-wp-products.mjs <file.sql>` (chọn cột theo tên, không lấy giá vốn; file dump để ngoài repo);
- tồn: ngẫu nhiên có seed;
- khuyến mãi: 10 chương trình **mẫu** trong `src/mocks/fakePromotions.ts` (chương trình tự áp đặt trên mã không dùng trong e2e cũ); bộ đối chiếu engine với PHP dùng bộ mẫu riêng ở `scripts/doi-chieu-khuyen-mai`;
- ĐVT bán (Lốc_4, Thùng_48): **giả**, sinh lúc chạy cho sữa hộp 110 / 180 / 200 ml (`withFakeUnits` trong `src/mocks/db.ts`) vì kế toán mới có 13 dòng `product_units` và dump WP không còn.

Mỗi lần chạy ghi thêm `scripts/data/doi-chieu-ketoan-wp.json`: các mã lệch thuế suất / ĐVT giữa kế toán và WP. Không đưa dữ liệu cá nhân thật vào fixture.
