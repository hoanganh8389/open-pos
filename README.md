# Open POS

<!-- [2026-12-31 11:58 PM Johnny Chu - Chu Hoàng Anh] README-OWNER-FIRST — khuôn chung cho chủ doanh nghiệp (opensilk-growth docs/README-STANDARD.vi.md) -->

**Tiếng Việt** · [English](README.en.md)

_Hệ sinh thái giúp nhiều doanh nghiệp Việt Nam nhất có khả năng tự làm chủ công nghệ._

**Liên hệ:** Johnny Chu (Chu Hoàng Anh) · 📞 0931576886 · ✉️ [hoanganh.itm@gmail.com](mailto:hoanganh.itm@gmail.com)

**Plugin bán hàng tại quầy mã nguồn mở trên WordPress cho cửa hàng và chuỗi bán lẻ, đi cùng Open Kế Toán để bán hàng, kho và sổ sách khớp nhau.**

Mỗi website là một cửa hàng; trên multisite, cả chuỗi dùng chung một bản cài.

**[Xem Open POS trên Bizcity.vn](https://bizcity.vn/san-pham/open-pos/)** · **[Bắt đầu sử dụng](#bắt-đầu-sử-dụng)**

> **Hiện trạng (31/12/2026):** bán hàng thật cần nối [Open Kế Toán](https://github.com/hoanganh8389/open-ketoan) qua [cầu nối](https://github.com/hoanganh8389/open-ketoan-bridge); cửa hàng chưa nối thì chưa mở được màn bán. Chưa có hướng dẫn cài trên WordPress trắng và chưa có bản phát hành. Muốn đưa vào cửa hàng, liên hệ hỗ trợ trước.

## Khác gì một phần mềm bán hàng thông thường?

<!-- [2027-01-01 12:16 AM Johnny Chu - Chu Hoàng Anh] README-OWNER-FIRST — đoạn đối chiếu theo lời chủ dự án -->

Open POS hướng tới thay thế hoàn toàn và vượt xa các phần mềm bán hàng SaaS truyền thống, giúp doanh nghiệp không còn phụ thuộc vào nhà cung cấp phần mềm.

- Làm chủ 100% mã nguồn, dữ liệu và hạ tầng công nghệ.
- Chủ động sử dụng AI để tùy chỉnh tính năng, giao diện và quy trình theo nhu cầu riêng của doanh nghiệp.
- Vận hành độc lập hoặc kết nối liền mạch với hệ sinh thái mã nguồn mở: [Open Kế Toán](https://github.com/hoanganh8389/open-ketoan), [Open Cake (CRM)](https://github.com/hoanganh8389/open-cake), quản lý kho, tự động lấy hóa đơn đầu vào, xuất hóa đơn điện tử và tự động hóa kế toán.
- Mở rộng từ một cửa hàng đến hàng trăm cửa hàng trên cùng một hệ thống, đồng bộ và xuyên suốt.

Không chỉ là một phần mềm bán hàng, Open POS hướng tới trở thành một phần trong hệ thống quản trị doanh nghiệp mở, tự động hóa và thuộc quyền sở hữu của chính doanh nghiệp.

## Chọn cách sử dụng

| Cách | Bạn được gì | Trạng thái |
|---|---|---|
| **Open POS + Open Kế Toán** | Bán hàng tại quầy, ghi đơn, tồn kho, hoá đơn, sổ kế toán | Cách dùng cho bán thật |
| **Dùng thử giao diện (dành cho dev)** | Màn bán chạy với dữ liệu giả | Không dùng để bán |
| **Thêm open-pos-backend (quản trị danh mục, giá)** | Dữ liệu đệm cho danh mục, giá, thuế | Kho riêng tư, liên hệ; tắt đi POS vẫn chạy |

## Bắt đầu sử dụng

Cần WordPress 5.1+, PHP 7.4+, một Open Kế Toán đang chạy (có module `pos`) và plugin [open-ketoan-bridge](https://github.com/hoanganh8389/open-ketoan-bridge).

```bash
git clone https://github.com/hoanganh8389/open-pos.git wp-content/plugins/open-pos
```

Bản build màn bán đã có trong `react/dist`. Kích hoạt plugin, tạo trang có đường dẫn `pos`, khai địa chỉ và khoá API của Open Kế Toán ở **Cổng kế toán → Cài đặt**, đặt `TGS_POS_API_BASE` và `TGS_POS_SSO_SECRET` trong `wp-config.php`, rồi mở `/pos/`. Chi tiết cấu hình: [react/README.md](react/README.md).

## Tính năng và tiến độ

- **Tại quầy:** giỏ hàng và thanh toán, ca bán, trả hàng, khách hàng, tích điểm, voucher, khuyến mại.
- **Quản lý:** tồn kho, chuyển kho, quỹ tiền, báo cáo, hoá đơn điện tử, cấu hình QR.
- **Khi kế toán tạm gián đoạn** (đã nối từ trước), màn bán có chế độ dự phòng.

Đây là danh sách phần đã có mã; phiếu nghiệm thu cho từng tính năng ([docs/nghiem-thu](docs/nghiem-thu/README.md)) chưa có.

## Tìm hiểu thêm và tham gia

- [Luật của repo](LUAT-TOI-THUONG.md) · [Canon xuyên app](docs/canon/README.md) · [AGENTS.md](AGENTS.md)
- [Open Kế Toán](https://github.com/hoanganh8389/open-ketoan) · [Cầu nối open-ketoan-bridge](https://github.com/hoanganh8389/open-ketoan-bridge) · [Open Cake](https://github.com/hoanganh8389/open-cake) · [Open CRM](https://github.com/hoanganh8389/open-crm) · [Open Kiot](https://github.com/hoanganh8389/open-kiot) · [Open Backend](https://github.com/hoanganh8389/open-backend)
- Góp ý, báo lỗi: [Issues](https://github.com/hoanganh8389/open-pos/issues)
- [Giấy phép GPL-2.0-or-later](LICENSE) ([NOTICE](NOTICE.md)): không phí bản quyền.

### Xem thử

Hệ thống chung, đừng nhập dữ liệu thật; dữ liệu có thể được đặt lại; bản demo có thể chạy phiên bản cũ hơn repo.

| Kế toán | Đăng nhập |
|---|---|
| <https://ketoan.bizcity.vn/> | Mã đơn vị: otchuong / Email: admin@otchuongmart.local  / Mật khẩu: Otcfa8719fd1c0b! |

| Quản trị kho, POS | Đăng nhập |
|---|---|
| <https://quantri.bizcity.vn/> | Quản trị: admin / Otc-464cb5973c |
