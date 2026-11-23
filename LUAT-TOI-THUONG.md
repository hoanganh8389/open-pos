# Luật tối thượng — open-pos (tgs_pos)

Tệp này nằm ở gốc repo để người và agent (CLAUDE.md nạp tệp này) đọc **trước mọi việc**. Bản chuẩn: open-setup `docs/chuong-trinh/OKT/00-ADR-OKT-1.md` §0 (P-0) và I-0 / D002-6 / D002-7.

<!-- [2026-11-23 11:59 PM Johnny Chu - Chu Hoàng Anh] OKT-P-0 ý 4 — chủ chốt vai trò ba lớp: open-pos tự đứng, tsm là dữ liệu đệm, bridge đưa dữ liệu open-ketoan vào tsm. -->
## Luật tối thượng P-0 ý 4 — vai trò ba lớp (chủ, 23/11)

> "Khi tsm tắt: POS vẫn chạy, đọc bảng mạng như cũ, không lỗi. Còn khi bật tsm thì việc quản lý thông tin hệ thống, hàng hóa, danh mục, nhóm hàng, thuế ... sẽ giúp cho POS có thêm dữ liệu buffer để linh hoạt hơn chủ động hơn. Nếu có thêm open-ketoan active qua bridge, thì thay vì người nhập, sẽ là lấy từ open-ketoan về."

- open-pos **tự đứng**: tắt tsm (open-pos-backend) thì quầy vẫn bán, đọc bảng mạng như cũ, không lỗi.
- tsm là lớp **dữ liệu đệm** của POS: thông tin hệ thống, hàng hoá, danh mục, nhóm hàng, thuế, giá, ĐVT — giúp POS linh hoạt, chủ động (vẫn bán khi kế toán dừng). Không có kế toán thì người nhập tay vào tsm.
- bridge là **kênh**: open-ketoan chạy và nối qua bridge thì dữ liệu đó **lấy từ open-ketoan về**, ghi vào chính các bảng của tsm, thay cho người nhập. Bridge không bán, không ghi thẳng vào POS.
- Phụ thuộc **một chiều**: open-pos ← tsm ← bridge ← open-ketoan. Lớp trên tắt, lớp dưới vẫn chạy. Mọi lời gọi từ lớp dưới lên lớp trên phải có **đường lùi** (vd `tgs_catalog_table` dự phòng ở open-pos); review luôn hỏi "tắt tsm thì POS còn bán không?", "tắt bridge thì tsm còn nhập tay được không?"
- **Ở repo này (open-pos):** mọi lời gọi sang tsm (lớp, hàm, hằng của open-pos-backend) phải có đường lùi khi tsm tắt — `class_exists` / `function_exists` hoặc bản dự phòng nạp ở `plugins_loaded` (mẫu: `includes/class-tgs-pos-catalog-table.php`). Không thêm phụ thuộc cứng mới vào tsm hay bridge.
- **I-0 vẫn giữ:** không đổi luồng bán, logic bán, sổ; tệp đường bán (D002-6) chỉ sửa theo D002-7 (chỉ đổi tên bảng) hoặc lỗi bán hàng thật có PR riêng.
