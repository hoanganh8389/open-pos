# 18. Việc cần bên kế toán làm cho POS mới (gửi bên kế toán, 02/11/2026)

**Bối cảnh.** Team đã chốt phần mềm kế toán là **nguồn** của danh mục, giá, barcode, tồn và lô / HSD (D13). WordPress chỉ giữ bản sao để cửa hàng vẫn bán được khi kế toán gặp sự cố ([16](16-che-do-du-phong.md)). Thuế suất cũng theo kế toán (D19). Để POS mới bán thật được, bên kế toán cần làm các việc dưới đây.

Số liệu được khảo sát ngày 29/10 trên repo `tgs-ketoan` (commit `06b91f5`) và DB trong Docker của tenant `tgs`, chỉ đọc. Chi tiết nằm ở các file được link trong từng mục.

## Tóm tắt

| # | Việc | Mức | Vì sao POS cần |
|---|---|---|---|
| 1 | Sửa lỗi con trỏ `feed/products` / `feed/prices` | **Chặn** | Không kéo được hết danh mục, POS và bản sao WP đều kẹt |
| 2 | Nạp giá bán, barcode, ĐVT quy đổi, cờ dưới 24 tháng từ WP | **Chặn** | Kế toán đang có 0 giá và 0 barcode, nên POS không bán và không quét được |
| 3 | Tồn tức thời, tách khỏi bước định khoản | **Chặn** | POS phải trừ tồn ngay khi chốt đơn; hiện tồn chỉ đổi sau khi định khoản |
| 4 | Lưu lô / HSD | Trước thí điểm | Bán theo lô (FEFO), cảnh báo cận date |
| 5 | Rà 1.021 mã lệch thuế suất, 231 mã lệch ĐVT, 503 mã chưa khai thuế | Trước thí điểm | Thuế theo kế toán (D19); mã chưa khai thuế thì POS chặn bán |
| 6 | Trả lời 6 câu về ánh xạ đơn bán sang chứng từ | Trước khi viết module `pos` | Chứng từ do POS mới sinh ra phải giống chứng từ bridge đang gửi |
| 7 | **Điểm thành viên** (yêu cầu của phòng kế toán): bảng sổ điểm, chứng từ + định khoản, báo cáo; phòng kế toán trả lời 4 câu | Trước khi bật điểm | Chi tiết ở [19](19-diem-thanh-vien-ke-toan.md) |

"Chặn" nghĩa là chưa xong thì không chạy thử được với dữ liệu thật.

## 1. Sửa lỗi con trỏ `feed`

**Triệu chứng:** trang 2, 3… của `GET /api/v1/catalog/feed/products` trả lại y hệt trang 1, và `more` luôn là `true`. Bên nào kéo hết danh mục cũng lặp mãi.

**Nguyên nhân:** lỗi nằm ở `catalog.service.ts`, trong `parseCursor` / `cursorOf`. `updated_at` được lưu tới micro giây, còn con trỏ tạo bằng `toISOString()` chỉ giữ tới mili giây. Vì vậy điều kiện `updated_at > con_trỏ` luôn đúng với cả lô 18.210 mã nạp cùng thời điểm.

**Cách sửa gợi ý**, chọn một trong hai:
- so sánh và sắp xếp theo `date_trunc('milliseconds', updated_at)`;
- lấy con trỏ thẳng từ PG (`updated_at::text` hoặc số micro giây epoch).

`feed/prices` tạo con trỏ cùng cách nên cũng cần sửa.

**Xong khi:** kéo hết 20.988 mã theo con trỏ, mỗi mã đúng một lần.

Chi tiết: [15 §5](15-doi-chieu-du-lieu-ke-toan.md).

## 2. Nạp giá, barcode, ĐVT quy đổi, cờ dưới 24 tháng

| Dữ liệu | Kế toán hiện có | WP có |
|---|---|---|
| Giá bán theo chi nhánh (`price_lists`, `product_prices`, `price_list_branches`) | 0 | Giá niêm yết **đã gồm thuế** (bảng giá website) |
| Barcode (`products.barcode`) | 0 | 7.001 mã, có mã nhiều barcode ngăn bằng `/` |
| ĐVT quy đổi (`product_units`) | 13 dòng | Có ở WP |
| Dưới 24 tháng, cấm khuyến mãi (`is_under_24m`) | 0 mã | Bảng `global_milk_under24m` |

**Đề xuất:** nạp một lần qua `POST /api/v1/catalog/import`, endpoint này đã có sẵn. Đội POS có thể chuẩn bị file từ WP. Cần bên kế toán chốt:
- ai chạy và khi nào;
- giá lưu dạng gồm thuế hay chưa thuế. POS dùng giá **gồm thuế** làm chuẩn: nếu lưu giá chưa thuế dạng số nguyên rồi cộng thuế lại thì 374 / 7.532 giá niêm yết không ra đúng ([15 §6](15-doi-chieu-du-lieu-ke-toan.md)).

Sau lần nạp này, **chỉ sửa giá, barcode và ĐVT ở kế toán**. Màn sửa phía WP sẽ bị khoá ([16 §2](16-che-do-du-phong.md)).

## 3. Tồn tức thời

Hiện tồn là tổng của `inventory_movements`, mà bảng này chỉ được ghi **sau khi chứng từ được định khoản**. Đơn bán còn chờ ở ACC14 thì chưa trừ tồn, nên hai máy có thể cùng bán món hàng cuối cùng. `stock_levels` là tồn max / min để đặt hàng, không phải tồn thực tế.

POS cần một trong hai cách:
- ghi biến động kho ngay khi nhận chứng từ, kể cả lúc còn chờ duyệt;
- có bảng tồn riêng (`stock_balances`) được trừ trong cùng transaction chốt đơn.

Ngoài ra cần **tồn đầu kỳ** cho các chi nhánh trước thí điểm.

Chi tiết: [15 §3](15-doi-chieu-du-lieu-ke-toan.md), [14 §4](14-phu-luc-cho-nguon-nhom-a.md).

## 4. Lô / HSD

Kế toán hiện chỉ có cờ `track_identifier`, chưa lưu lô hay HSD. POS cần lô, HSD và tồn theo lô cho từng mặt hàng có theo dõi lô. Cần bên kế toán cho biết cách lưu và thời điểm có.

## 5. Rà dữ liệu lệch

Danh sách từng mã nằm trong `tgs_pos_react/scripts/data/doi-chieu-ketoan-wp.json`.

- **1.021 mã lệch thuế suất.** WP ghi 8% cho mọi mã; kế toán ghi 5% (962 mã), 10% (58 mã), 0% (1 mã). Theo D19, kế toán đúng, nhưng nên rà lại một lượt vì hoá đơn sẽ ra theo con số này. Ví dụ, cùng giá 330.000đ: thuế 5% là 15.714đ, thuế 8% là 24.444đ.
- **231 mã lệch ĐVT.** Đa số chỉ khác hoa / thường. Một số khác hẳn: `Bộ` ↔ `cái` 38 mã, `Lốc` ↔ `Hộp` 31 mã.
- **503 mã chưa khai thuế suất bán ra.** POS sẽ chặn bán những mã này (`TAX_NOT_DECLARED`).
- **6 mã có giá ở WP nhưng không có ở kế toán:** `106412144`, `131868082`, `138961406`, `160219008`, `160219009`, `190422021`.

## 6. Câu hỏi về ánh xạ đơn bán sang chứng từ

Bảng ánh xạ đầy đủ ở [17](17-anh-xa-don-ban-chung-tu-ke-toan.md). Bên kế toán chỉ cần trả lời 6 câu:

1. **Số hoá đơn có sau khi đã tạo chứng từ.** Gửi lại kèm `invoice` sẽ thành `version 2`. Chứng từ **chưa định khoản** thì được cập nhật tại chỗ, không thêm việc cho kế toán, đúng không? Nếu không, có nên chờ có số hoá đơn rồi mới tạo chứng từ không?
2. **KCT khác 0%.** Chứng từ phân biệt `KCT` và `R00`, nhưng POS hiện chỉ có `taxRate`. Đề xuất feed trả thêm mã thuế (`taxCode`) để POS gửi đúng. Bên kế toán có đồng ý không?
3. **Mã đối tượng = SĐT** như bridge đang làm: giữ nguyên, đúng không? Khách có MST nhưng không có SĐT thì mã là gì?
4. **Chiết khấu trước thuế**, tính như [17 §4](17-anh-xa-don-ban-chung-tu-ke-toan.md), có khớp cột CK trên bảng kê và sổ của kế toán không?
5. **`sourceSystem: 'pos'` và tiền tố khoá `pos:`** có cần khai thêm ở kết nối ACC14 không?
6. **Làm tròn thuế.** Đã đo (docs 17 §7): POS mới khớp từng đồng với số sổ sách hiện nay; hoá đơn Viettel lệch sổ sách ±1đ tiền hàng ở khoảng 2% dòng, tổng bằng nhau — đúng như hiện nay. Chứng từ giữ theo sổ sách như bridge đang làm, hay lấy đúng số trên hoá đơn?

## Liên hệ

Đội POS: Hoàng Võ. Có thể trả lời thẳng vào file này, hoặc trả lời theo số mục / số câu.
