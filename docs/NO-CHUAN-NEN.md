# Nợ chuẩn nền — Open POS

<!-- [2026-11-25 06:19 PM Johnny Chu - Chu Hoàng Anh] STD-5 — sinh bởi bizcity-platform tools/no-chuan.mjs (R-STD-9). Sửa nợ ở repo này; thêm / bớt mục "đã biết" thì sửa sổ docs/standard/no-chuan.json bên bizcity-platform rồi sinh lại. -->

> Ngày đo: 2026-11-25 · Repo: `open-pos` · Chuẩn: [bản đồ chuẩn nền `bizcity_standard_map@1`](https://github.com/hoanganh8389/bizcity-platform/blob/main/docs/standard/README.md) · Kiến trúc: [ARCHITECTURE](https://github.com/hoanganh8389/bizcity-platform/blob/main/docs/ARCHITECTURE.md)

Tệp này liệt kê chỗ repo **chưa theo khuôn chung** của hệ. Dev của repo trả dần, mỗi lần một mục, theo nếp giữ chỗ / PR của repo. bizcity-platform giữ khuôn và bộ kiểm; **không ai sửa hộ** và **không nới chuẩn để trả nợ**.

## Định hướng phải giữ khi trả nợ

1. Mỗi app một sổ, một trục; tham chiếu app khác bằng ID của chủ (`item_id`, `doc_ref`, `contact_id`, `sub`), không bịa ID, không đọc CSDL chéo.
2. Người dùng · vai · quyền theo một khuôn ([USERS-ROLES](https://github.com/hoanganh8389/bizcity-platform/blob/main/docs/standard/BIZCITY-USERS-ROLES-v1.md)): bảng của gói nền, quyền `<module>:<chức-năng>-<động-từ>` tiếng Việt không dấu, từ chối luôn thắng, khoá API không mang quyền rủi ro cao. App tự đứng được không cần Hub; SSO nối sau.
3. Không ghi "xong" khi chưa có phép kiểm chạy được; nợ mới không vào baseline.
4. Đổi thứ dùng chung (hợp đồng, quyền, migration) có chữ chốt trước, có bằng chứng chạy máy trong PR.
5. Mọi ứng dụng 0 đồng; chỉ 1API của Zalo Hub và dịch vụ theo liên hệ tính phí.

## Nợ do bộ kiểm đo (4)

| Mã | Mức | Ở đâu | Việc |
|---|---|---|---|
| SC-STD-2 | cảnh báo | `README.md` | thiếu |
| SC-STD-2 | cảnh báo | `CHANGELOG.md` | thiếu |
| SC-STD-2 | cảnh báo | `LICENSE` | thiếu |
| SC-USER-5 | cảnh báo | `bizcity.authz.json` | chưa có tệp khai báo quyền / vai (plugin WordPress: viết tay theo bizcity_authz_manifest@1) |

## Nợ đã biết từ rà soát (4)

| # | Luật | Việc | Lưu ý | Chuẩn |
|---|---|---|---|---|
| 1 | R-USER-13 | Viết tay `bizcity.authz.json` từ capability / quyền màn POS | không đổi đường bán (I-0) | [USERS-ROLES](https://github.com/hoanganh8389/bizcity-platform/blob/main/docs/standard/BIZCITY-USERS-ROLES-v1.md) |
| 2 | C-9-11 | Tên plugin, tiêu đề còn tên TGS cũ → tên Open POS (C-9-11) | không đổi slug / tên thư mục plugin đang cài | [APP-SKELETON](https://github.com/hoanganh8389/bizcity-platform/blob/main/docs/standard/BIZCITY-APP-SKELETON-v1.md) |
| 3 | R-STD-FAIL-6 | Màn gửi chứng từ sang open-ketoan (thao tác gui): bản đồ lỗi tầng 3 — path theo toạ độ payload của mình, catchAt ngoai, mã có tiền tố chủ; màn chỉ đúng trường khi ketoan từ chối / giữ ở bể chờ | tầng 3 chéo repo (BIZCITY-FAILURE-MAP §4); dùng mã của bizcity_errors@1 + IN-* trả về, không tự đặt lại | [FAILURE-MAP](https://github.com/hoanganh8389/bizcity-platform/blob/main/docs/standard/BIZCITY-FAILURE-MAP-v1.md) |
| 4 | R-STD-LOOP-3 | Ghi nhật ký lần ghi bị từ chối theo khuôn chung (BIZCITY-FEEDBACK-LOOP §3: entity, screen, failed[{code, field}], requestId) để loi.mjs đọc được; dặn agent theo R-STD-LOOP-8 | chỉ mã — không ghi dữ liệu khách, số tiền | [FEEDBACK-LOOP](https://github.com/hoanganh8389/bizcity-platform/blob/main/docs/standard/BIZCITY-FEEDBACK-LOOP-v1.md) |

## Trả nợ thế nào

1. Chọn một mục; nhận việc theo nếp của repo (giữ chỗ nếu có `docs/phases/CLAIMS.md`).
2. Làm theo chuẩn được dẫn; có phép kiểm hoặc test chứng minh.
3. Chạy lại bộ kiểm (bizcity-platform cạnh repo này):

```bash
node ../bizcity-platform/tools/standard-check.mjs --repo .
node ../bizcity-platform/tools/users-check.mjs --repo .
node ../bizcity-platform/tools/no-chuan.mjs --repo . --write   # sinh lại tệp này
```

4. Mục "đã biết" trả xong: PR nhỏ vào bizcity-platform gỡ mục khỏi [sổ nợ chuẩn nền](https://github.com/hoanganh8389/bizcity-platform/blob/main/docs/standard/no-chuan.json), rồi sinh lại tệp này.
