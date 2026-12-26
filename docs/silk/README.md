# Silk Thread của app này

<!-- [2026-12-13 06:38 PM Johnny Chu - Chu Hoàng Anh] MAT-11 — Native Silk: thư mục rỗng cho tới khi có tri thức thật -->

Mỗi năng lực nghiệp vụ đáng giữ là một tệp `<nhóm.tên>.silk.md`; agent tự tạo và sửa theo luật trong `AGENTS.md`. Chưa có nghiệp vụ thật thì để trống, không tạo sợi mẫu.

Khuôn: [TEMPLATE.silk.md](https://github.com/hoanganh8389/bizcity-platform/blob/main/templates/silk-thread/TEMPLATE.silk.md) · chuẩn: [bizcity_silk_thread@1](https://github.com/hoanganh8389/bizcity-platform/blob/main/docs/standard/BIZCITY-SILK-THREAD-v1.md). `index.json` do máy sinh, không sửa tay.

## Riêng open-pos

<!-- [2026-12-26 11:05 PM Johnny Chu - Chu Hoàng Anh] R0-OPEN-POS Q-R0-8 — luật về đúng repo chủ -->

- Luật tiền, sổ, thuế, khuyến mại, hạn mức của module `pos` nằm ở **open-ketoan** (`docs/silk/` bên đó). PR ở đây ghi `Silk: REUSE hoanganh8389/open-ketoan:<id>@<version> R0x`, không chép sợi sang.
- Sợi ở đây chỉ cho mẫu phía máy chỉ có ở open-pos (bill gom bộ, hàng đợi mất mạng, ý định thanh toán).
- `gate.json`: đường nghiệp vụ cho `silk.gate`, chế độ bóng — chỉ nhắc. Hướng dẫn: [../OPEN-KIOT-INHERITANCE.md](../OPEN-KIOT-INHERITANCE.md).
