# tgs_pos_react

Giao diện POS mới của Thế Giới Sữa (React + TypeScript). Kế hoạch đầy đủ: `tgs_pos/docs/ke-hoach-react-api/` (đọc `00-README.md` trước).

Hiện **chưa có API thật**: mọi endpoint `/api/v1/pos/*` chạy bằng fake API (MSW) trong repo này, đúng hợp đồng ở docs 06. Màn hình có dải vàng "DỮ LIỆU GIẢ" khi còn dùng fake.

## Chạy

Cần Node 22 trở lên.

```bash
npm install
npm run dev          # http://localhost:5173/pos/
npm run check        # typecheck + lint + test (chạy trước khi push)
npm run build        # bản cho WP, phục vụ ở /pos/
npm run build:demo   # bản demo Vercel, phục vụ ở /
```

Trang thử chuỗi client → fake API: `/pos/dev/api`. Thêm `?scenario=lost_response` (hoặc `out_of_stock`, `price_changed`, `in_progress`, `session_expired`, `source_a_down`, `network_flaky`, `offline`, `slow`) để thử các nhánh lỗi; `?mockLatency=2000` để thử mạng chậm.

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
src/pages, components/, store/, data/   prototype cũ (JS), chuyển dần sang khung trên
```

## Quy ước giao diện (D18)

- Chỉ dùng token trong `src/index.css` (`bg-primary`, `text-muted-foreground`, `text-success`, `text-dense`…). **Không** viết mã màu hex hay `[13px]` trong code mới; ESLint chặn.
- Modal, dropdown, toast… dùng component trong `src/components/ui`, không tự viết lớp phủ.
- `npm run lint` kiểm code mới; `npm run lint:all` kiểm cả prototype cũ (còn lỗi cũ, sửa dần khi làm lại từng màn).

## Fixture

`src/mocks/fixtures/` sinh bằng `node scripts/export-fixtures.mjs` (cần Docker đang chạy `ketoan-db-1` của tgs-ketoan):
SKU, tên, ĐVT, thuế suất lấy từ phần mềm kế toán; giá chưa thuế lấy từ `src/data/dbProducts.json` (dump WP cũ); tồn ngẫu nhiên có seed. Không đưa dữ liệu cá nhân thật vào fixture.
