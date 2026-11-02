# Báo cáo tuần 29/10 – 02/11/2026: chuyển POS sang React

Người làm: Hoàng Võ · Chi tiết theo giờ: [TIEN-DO.md](TIEN-DO.md) · Kế hoạch: `tgs_pos/docs/ke-hoach-react-api/`

## Tóm tắt

- **Màn bán hàng mới chạy được trọn một đơn:** tìm / quét hàng → giỏ nhiều hoá đơn → chọn khách → thanh toán tiền mặt → in bill 80mm. Dữ liệu sản phẩm thật (danh mục + thuế từ phần mềm kế toán, giá + barcode từ WP). Server bán hàng thật chưa có nên đơn đi qua **API giả lập** đúng hợp đồng.
- **Chống mất / trùng đơn đã được kiểm:** rớt mạng giữa lúc thanh toán, tải lại trang, mất phản hồi — không tạo đơn trùng, không mất giỏ.
- **Chốt 4 quyết định** với team (nguồn dữ liệu, thuế suất, chế độ dự phòng, người viết server bán hàng) và **tìm ra 2 vấn đề dữ liệu bên kế toán** cần xử lý trước khi chạy thật.

## Kết quả theo kế hoạch tuần

| Ngày | Việc | Trạng thái |
|---|---|---|
| 29/10 | Khảo sát API kế toán, lấy danh mục thật, màn tìm sản phẩm | ✅ Xong |
| 30/10 | Hợp đồng API (OpenAPI) + kiểm hợp đồng; giỏ hàng nhiều hoá đơn | ✅ Xong |
| 31/10 | Chọn khách, thanh toán tiền mặt, chống trùng đơn, xử lý lỗi | ✅ Xong |
| 01/11 | Kiểm thử đầu-cuối, đối chiếu với kế toán, báo cáo | ✅ Xong |
| Thêm | Danh mục lưu trên máy (bán được khi mất mạng), xem / in bill, thiết kế chế độ dự phòng | ✅ Xong |

## Kiểm thử

| Loại | Kết quả |
|---|---|
| Kiểm tự động (logic, hợp đồng API, lưu trữ) | **97/97** qua |
| Kiểm trên trình duyệt thật (17 tình huống bán hàng) | **17/17**, chạy lặp 3 lần đều qua |
| Hợp đồng API | Mọi phản hồi (kể cả lỗi) khớp đặc tả; kiểm cả 7.626 sản phẩm thật |

Tình huống đã kiểm trên trình duyệt: bán thường, hết hàng, đang bán thì rớt mạng rồi tải lại trang, mất phản hồi, mở máy khi mất mạng, khách mới theo SĐT, in bill, giỏ còn sau khi tải lại trang.

**Lỗi tự tìm ra và đã sửa trong tuần (nhờ kiểm trên trình duyệt):** ghi giỏ chậm 0,3 giây làm hiện lại hoá đơn đã bán khi tải trang ngay; mất mạng lúc mở máy thì trắng trang; quét mã rồi bấm F9 ngay thì báo nhầm "giỏ trống" (1/3 số lần); cột số trên bill dính nhau.

## Quyết định đã chốt

| # | Nội dung |
|---|---|
| D13 | **Phần mềm kế toán là nguồn** của danh mục, giá, barcode, tồn, lô / HSD. WP giữ bản sao để **kế toán hỏng vẫn bán được** |
| D19 | **Thuế suất lấy theo kế toán** |
| D20 | Chế độ dự phòng: chỉ bán + thu tiền; hoá đơn điện tử vẫn ra trong ngày; hoàn hàng / phiếu kho chờ kế toán sống lại |
| Q18 | Server bán hàng (nằm trong phần mềm kế toán) do người khác viết; bên POS giao hợp đồng API + bộ kiểm |

## Phát hiện cần bên kế toán xử lý

1. **Lỗi đồng bộ danh mục `feed/products`:** kéo danh mục bị lặp mãi trang đầu (lỗi làm tròn thời gian micro giây). Hệ thống nào đồng bộ danh mục qua đường này cũng kẹt. Đã ghi nguyên nhân + cách sửa.
2. **1.021 mã lệch thuế suất** giữa kế toán (5% / 10%) và WP (ghi 8% cho tất cả). Khách vẫn trả đúng giá niêm yết, nhưng tiền thuế trên hoá đơn sai nếu dùng số của WP. Danh sách từng mã đã xuất sẵn.
3. Kế toán **chưa có** giá, barcode, lô / HSD, ĐVT quy đổi; tồn chỉ cập nhật sau khi định khoản (chưa dùng được cho bán). Cần nạp / bổ sung trước thí điểm.
4. **Ánh xạ đơn bán → chứng từ kế toán** đã viết (docs 17), còn 6 câu cần kế toán xác nhận (số hoá đơn thêm sau, phân biệt KCT / 0%, mã khách, cách làm tròn thuế…).

## Các màn POS còn phải chuyển

Khảo sát được khoảng **35 màn** (docs 02, 03). Hiện có bản React đầu tiên của **màn bán hàng**; các màn khác chưa làm. Thứ tự theo lộ trình:

| Ưu tiên | Nhóm | Màn | Phụ thuộc |
|---|---|---|---|
| 1 | **Bán hàng đầy đủ** | Khuyến mãi (12 loại), QR VietinBank, chia tiền / voucher, thu thêm, hoàn + đổi trả, hoá đơn điện tử, chốt ca, bill Z | Engine khuyến mãi (cần đối chiếu PHP), server bán hàng |
| 2 | **Tra cứu** | Đơn hàng, Khách hàng, Hoàn hàng, Tra cứu lịch sử toàn quốc, Tổng quan | Server bán hàng |
| 3 | **Báo cáo** | Bán hàng, Tổng hợp bán hàng, Thu tiền, Theo danh mục, Theo ngày, Sổ CSKH, GD VietinBank, Chính sách bán hàng, Kiểm tra gửi thuế | Server bán hàng, kế toán |
| 4 | **Kho** | Phiếu nội bộ / chuyển kho, Đề nghị chuyển kho, Xuất điều chỉnh, Báo cáo tồn, Sổ kho, Thẻ kho, BC chuyển kho | Kế toán có tồn tức thời |
| 5 | **Tiền** | Quỹ két, Phiếu chuyển tiền | Server bán hàng |
| 6 | **Thiết lập** | Nhật ký hoạt động, Đăng ký max (có sẵn / mới), Kệ kiểm kho, Cấu hình QR & bill, Giao diện (theme), Cài đặt, Đào tạo | — |

## Rủi ro

| Rủi ro | Ảnh hưởng | Hướng xử lý |
|---|---|---|
| Server bán hàng chưa có người làm | Không thí điểm thật được, dù giao diện xong | Giao hợp đồng + bộ kiểm sẵn; giao diện tiếp tục trên API giả lập |
| Kế toán chưa có giá / barcode / tồn tức thời / lô | Không bán thật được theo nguồn kế toán | Gửi danh sách việc (docs 15, 16); nạp dữ liệu từ WP qua API có sẵn của kế toán |
| Thuế tính ở POS phải khớp từng đồng với hoá đơn Viettel | Sai lệch thuế giữa bill, hoá đơn, sổ | Spike đối chiếu với code phát hành hoá đơn hiện tại trước khi bán thật |
| Engine khuyến mãi port từ 3.350 dòng PHP | Tính sai khuyến mãi | Port từng loại, đối chiếu kết quả PHP trên đơn thật |

## Kế hoạch tuần sau (đề xuất)

- Nối React vào WordPress: mở được ở `shop1…/pos/`, đăng nhập bằng tài khoản WP, bật / tắt theo từng shop (shop chưa bật vẫn dùng POS cũ).
- Phía WP cho chế độ dự phòng: nhận bản sao danh mục từ kế toán, endpoint nhận đơn dự phòng.
- Bắt đầu nhóm "bán hàng đầy đủ": hoàn hàng, QR, chốt ca trên API giả lập.
- Đối chiếu cách làm tròn thuế với code hoá đơn Viettel hiện tại.
