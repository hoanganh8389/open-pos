# Canon và xương sống xuyên app — áp cho open-pos

<!-- [2026-11-24 05:08 PM Johnny Chu - Chu Hoàng Anh] SPINE-1 — gieo tài liệu canon vào repo: trỏ về canon chung (open-hub) và chuẩn xương sống bizcity_spine@1 (bizcity-platform); khai trục của app ở bizcity.app.json. Không đổi mã. -->

Luật đứng trên repo này, theo thứ tự:

1. **[LUAT-TOI-THUONG.md](../../LUAT-TOI-THUONG.md)** của chương trình open-pos ⇄ open-ketoan (P-0, I-0…I-8) — vẫn là luật cao nhất ở đây.
2. **[BIZCITY OPEN CANON](https://github.com/hoanganh8389/open-hub/blob/main/docs/canon/README.md)** (open-hub) — bốn trục dữ liệu, một app một trục, B2B.
3. **[`bizcity_spine@1`](https://github.com/hoanganh8389/bizcity-platform/blob/main/docs/standard/BIZCITY-SPINE-v1.md)** (bizcity-platform) — định danh, bản sao, gửi sau, đối chiếu. Chuẩn này **gọi tên** mô hình P-0 ý 4 (open-pos ← tsm ← bridge ← open-ketoan), không thay nó: xem §4.2 của chuẩn.

## App này trong xương sống (`bizcity.app.json` ở gốc repo)

| | |
|---|---|
| Làm chủ | `retail_txn` (giao dịch ba chân, `txn_id`); chứng từ của mình: `doc_ref` dạng `pos.<loại>:<id>` |
| Dùng | `tenant` (= blog, slug), `user` (`sub = wp:<id>`), `item` (`item_id` ULID), `uom`, `branch` (`branch_code` khai theo blog), `partner` (gửi `code`) |
| Bản sao | item, uom, branch — đọc từ bảng tsm (`tgs_catalog_table()`), **không sửa cột của chủ** (R-SPINE-5) |
| Danh mục cục bộ | item khi nguồn `local`: khoá cục bộ + mã, ràng buộc `item_id` khi nối (R-SPINE-9); dòng chưa ràng buộc không sang sổ |
| Gửi sau | chứng từ bán có `doc_ref` ngay lúc ghi, bridge gửi với `Idempotency-Key = <doc_ref>@<version>` (R-SPINE-7) |
| Đối chiếu | `RC-SPINE-item`, `RC-SPINE-retail_txn` theo cặp blog → tenant (I-8) |

## Ba điều không làm

- Không bịa `item_id` / `contact_id`; không suy định danh từ tên (R-SPINE-1, R-SPINE-2). Mã lạ ⇒ chờ chủ tra, không tự tạo.
- Không ghi sổ kế toán, không gọi thẳng API kế toán từ màn bán: đi qua bridge (P-0 ý 4).
- Không thêm trục mới ở repo này; cần thì đề xuất ở bizcity-platform (chuẩn §7).

## Kiểm

```bash
# cạnh repo bizcity-platform đã clone
node ../bizcity-platform/tools/spine-check.mjs --manifest bizcity.app.json   # SC-SPINE-1, phải ĐẠT
```

Sửa `bizcity.app.json` khi đổi trục dùng / bản sao / đối chiếu; mọi thay đổi có dấu R-SIG.

## Chuẩn nền của hệ (bizcity-platform)

<!-- [2026-11-25 10:04 AM Johnny Chu - Chu Hoàng Anh] STD-2 — trỏ về bản đồ chuẩn nền bizcity_standard_map@1 (bản nháp chờ duyệt) để repo này đi cùng hướng với cả hệ. Không đổi mã. -->

Repo này theo **[bản đồ chuẩn nền `bizcity_standard_map@1`](https://github.com/hoanganh8389/bizcity-platform/blob/main/docs/standard/README.md)**: bốn trục dữ liệu (master data, chứng từ, khách 360, người dùng) và mười hai trụ cột kỹ thuật. Bức tranh toàn hệ: [ARCHITECTURE](https://github.com/hoanganh8389/bizcity-platform/blob/main/docs/ARCHITECTURE.md). Thứ tự luật: canon chung (open-hub) → chuẩn nền (bizcity-platform) → luật của repo này; luật của repo **không được nới** hai tầng trên.

| Việc ở repo này | Chuẩn |
|---|---|
| Khuôn repo, manifest, nếp làm việc | [APP-SKELETON](https://github.com/hoanganh8389/bizcity-platform/blob/main/docs/standard/BIZCITY-APP-SKELETON-v1.md) |
| API, kiểm đầu vào / đầu ra | [API-PROFILE](https://github.com/hoanganh8389/bizcity-platform/blob/main/docs/standard/BIZCITY-API-PROFILE-v1.md) |
| Người dùng, vai, quyền, đăng nhập một lần | [USERS-ROLES](https://github.com/hoanganh8389/bizcity-platform/blob/main/docs/standard/BIZCITY-USERS-ROLES-v1.md) · [IDENTITY](https://github.com/hoanganh8389/bizcity-platform/blob/main/docs/standard/BIZCITY-IDENTITY-v1.md) |
| Bảo mật · quan sát và truy lỗi · đệm | [SECURITY](https://github.com/hoanganh8389/bizcity-platform/blob/main/docs/standard/BIZCITY-SECURITY-v1.md) · [OBSERVABILITY](https://github.com/hoanganh8389/bizcity-platform/blob/main/docs/standard/BIZCITY-OBSERVABILITY-v1.md) · [CACHE](https://github.com/hoanganh8389/bizcity-platform/blob/main/docs/standard/BIZCITY-CACHE-v1.md) |
| Kiểm thử · phiên bản, migration, sao lưu, nâng cấp | [TESTING](https://github.com/hoanganh8389/bizcity-platform/blob/main/docs/standard/BIZCITY-TESTING-v1.md) · [RELEASE](https://github.com/hoanganh8389/bizcity-platform/blob/main/docs/standard/BIZCITY-RELEASE-v1.md) |
| Giao diện React (model · view · controller), mockup | [WEB](https://github.com/hoanganh8389/bizcity-platform/blob/main/docs/standard/BIZCITY-WEB-v1.md) |
| Nhiều site / nhiều CSDL · Hub, khoá, 1API | [MULTISITE](https://github.com/hoanganh8389/bizcity-platform/blob/main/docs/standard/BIZCITY-MULTISITE-v1.md) · [HUB](https://github.com/hoanganh8389/bizcity-platform/blob/main/docs/standard/BIZCITY-HUB-v1.md) |

Kiểm khuôn repo (mức S0–S3):

```bash
node ../bizcity-platform/tools/standard-check.mjs --repo .
```

Lần kiểm 2026-11-25 còn:

- SC-STD-2 (cảnh báo): `README.md` — thiếu
- SC-STD-2 (cảnh báo): `CHANGELOG.md` — thiếu
- SC-STD-2 (cảnh báo): `LICENSE` — thiếu
