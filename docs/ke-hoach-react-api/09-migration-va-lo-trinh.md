# 09. Migrate dữ liệu, chuyển tiếp và lộ trình

## 1. Nhập dữ liệu cũ vào PG (D7)

Theo D7, chỉ nhập phần thuộc module `pos` (D2): đơn, hoàn, thu / chi, quỹ, HĐĐT, số phiếu. `local_ledger` **giữ nguyên**, không xoá. Từ lúc chuyển, bản sao D17 ghi tiếp vào đó.

Tồn, lô, danh mục, phiếu kho do **bên giữ tồn** nhập (D13, D16). Gợi ý cho bên đó: [14](14-phu-luc-cho-nguon-nhom-a.md). Đội POS chỉ đối chiếu C6 (tồn theo SKU) ở [11](11-kiem-thu-doi-chieu.md).

Công cụ: `apps/api/src/tools/import-pos-from-wp.ts`. Nó đọc thẳng MySQL multisite qua kết nối chỉ đọc, không đi qua AJAX, và dùng **chung bộ code ánh xạ** với bản sao ([05](05-mo-hinh-du-lieu-pg.md) §8), chỉ chạy theo chiều ngược lại.

**Yêu cầu với công cụ:**
- Chạy lại nhiều lần mà không sinh trùng. Id PG sinh **cố định** từ nguồn: UUID v5 của `(blog_id, local_ledger_id)`, nên lần chạy sau ra đúng id cũ.
- Ghi `pos_ledger_map` cho mọi chứng từ nhập vào, để sau này sửa đơn cũ (thu thêm nợ, hoàn) thì mirror **cập nhật đúng dòng cũ** thay vì tạo dòng mới.
- Lúc cắt chuyển shop, **đóng dấu** `local_ledger_source_id = 'pg:<uuid>'` lên các dòng cũ của shop đó (dùng cờ ngoại lệ của hàng rào). Bridge sẽ bỏ qua các dòng này nếu chúng được sửa sau đó ([08](08-tich-hop-wordpress-va-cache.md) §7).
- Có chế độ `--dry-run`, xuất báo cáo chênh lệch.
- Chạy theo từng blog và theo khoảng ngày.
- Có chế độ `--delta-since` để lúc cắt chuyển chỉ phải chạy phần mới.

| Bước | Nguồn | Đích | Ghi chú |
|---|---|---|---|
| 1. Chi nhánh, kho | `wp_blogs.tgs_site_code`, `tgs_shop_*` | `branches` (đã có, khớp theo `code` / `external_ref=blog:N`), `warehouses`, `pos_branch_settings` | |
| 2. Người dùng | WP users + `wp_tgs_pos_site_permissions` + `TGS_Staff_Data` | `users` (kind staff), `user_branches` | Theo email; ánh xạ chức vụ sang vai trò |
| 3. Khách | `wp_{n}_local_ledger_person` của mọi blog | theo Q17 (đề xuất: `partners` + `pos_customer_profiles`) | **Gộp theo SĐT đã chuẩn hoá** trên toàn tenant. Khách lẻ `CUS-GUEST` → null. Ghi `{blog, person_id}` vào `pos_ledger_map` (entity `person`) |
| 4. Đơn bán | loại 10 (+ bill Z) + meta + loại 2 / item | `pos_orders`, `pos_order_lines`, `pos_order_line_lots` | `quantity` cũ là ĐVT nhỏ nhất → `qty_base`. Tiền **lấy đúng số đã lưu**, không tính lại. `stock_status = committed` |
| 5. Phiếu thu / chi | loại 7 / 8 | `pos_payments` | Gom hình thức theo `method_map` của bridge (TM / CK / QR / POS / VOUCHER / CONGNO / DOI_TRU) |
| 6. Hoàn | loại 11 + item loại 3 | `pos_returns`, `pos_return_lines` | |
| 7. Quỹ | `local_cash_fund_entry` | `pos_cash_entries` | |
| 8. Hoá đơn điện tử | `local_viettel_invoice` (+ bảng điều chỉnh hoàn) | `pos_einvoices` | Chỉ khi Q3 chọn port. Nếu giữ plugin Viettel thì bỏ bước này |
| 9. Số phiếu | options `tgs_pos_*_seq`, chế độ mã | `pos_sequences` | Chạy cuối cùng, ngay trước khi bật cờ |
| 10. Nhật ký | JSONL 90 ngày | `pos_activity_events` | Tuỳ chọn |

**Liên kết chứng từ kế toán đã có:**
- Bridge đã đẩy các chứng từ `docKey = btsoft:{blog}:{sale|return|…}:{id}`.
- Công cụ **chỉ gắn** `accounting_event_id` vào các chứng từ đó, **không sinh lại**.
- Sửa đơn cũ sau khi chuyển (thu thêm nợ…) thì module `pos` tăng `version` của **chính** chứng từ `btsoft:…` đó, không tạo `docKey` mới.
- Phiếu cũ chưa từng được đẩy (trước khi có bridge, hoặc đẩy lỗi) thì đánh dấu `legacy_unposted = true`, đưa vào danh sách để kế toán quyết định. Thường thì số dư đầu kỳ đã bao phần đó.

**Đối chiếu bắt buộc** (báo cáo cho từng blog). Các con số sau phải khớp 100%, nếu không thì phải giải thích được:

| Chỉ số | So với |
|---|---|
| Số đơn, tổng tiền, tiền thuế theo ngày | `tgs-bc-tk` / báo cáo POS cũ |
| Tiền theo hình thức thanh toán, theo ngày | Dashboard cũ |
| Số phiếu hoàn, tiền hoàn | |
| Tổng tiền theo `docKey` | `accounting_events.total` |
| Số khách sau gộp | Số SĐT khác nhau |
| **Khứ hồi:** nhập vào PG rồi dựng lại snapshot mirror | Dòng `local_ledger` gốc (khác nhau chỉ được ở id / thời gian) |

## 2. Cắt chuyển một shop (D8: thí điểm bằng cờ)

**Điều kiện trước** (làm một lần cho toàn hệ thống):
- Endpoint `ledger-mirror`, hàng rào ghi và phần bridge bỏ qua dòng mirror ([08](08-tich-hop-wordpress-va-cache.md) §3, §6, §7) đã deploy lên WP. Hàng rào chỉ bật theo site có cờ `react`.
- Nhóm A cho shop đó đã chạy thật (D13).
- Q3 đã chốt hướng cho hoá đơn điện tử.

**Chuẩn bị** (trước ngày cắt):
- Chạy nhập dữ liệu đầy đủ cho shop, đối chiếu đạt.
- Chạy bản sao ở chế độ **dry-run** trên một tuần đơn thật: dựng snapshot từ PG, so với `local_ledger`, không ghi.
- Nhân viên shop xem demo, có tài khoản và đã được gán chi nhánh.

**Đêm cắt chuyển** (sau khi chốt ca):
1. Bật `maintenance` cho POS của shop. Trang `/pos/` báo "Đang nâng cấp".
2. Chạy nhập `--delta-since=<lần chạy trước>` và đóng dấu `pg:` lên dòng cũ, rồi đối chiếu lại.
3. Khởi tạo `pos_sequences` từ option hiện tại.
4. Đặt `tgs_pos_engine = react`. Hàng rào ghi tự bật theo cờ.
5. Smoke test với tài khoản test:
   - bán 1 đơn tiền mặt rồi hoàn nó;
   - kiểm bản sao đã sang `local_ledger` (mở báo cáo WP cũ thấy đơn);
   - kiểm tồn;
   - kiểm chứng từ `pending` ở ACC14, **và bridge không đẩy thêm chứng từ trùng**;
   - kiểm hoá đơn điện tử ở môi trường test.
6. Tắt `maintenance`.

**Ngày đầu:** có người trực. Mỗi 2 giờ chạy `ledger.reconcile` cho shop đó và đối chiếu tồn.

**Quay lui.** Nhờ bản sao, `local_ledger` luôn đủ dữ liệu, nên quay lui về bản WP cũ là thao tác bình thường, không cần script đổ ngược:
1. Chặn bán trên React (`maintenance`).
2. Chờ hàng đợi mirror của shop về 0, rồi chạy `ledger.reconcile` thấy khớp.
3. Ghi `next_value` của `pos_sequences` ngược lại vào option `tgs_pos_*_seq`, để POS cũ cấp số tiếp mà không trùng.
4. Đặt cờ về `legacy`; hàng rào tự tắt.
5. Đơn QR đang `awaiting_payment` thì huỷ trước, hoặc xử lý tay.

Đơn bán ở POS cũ trong thời gian quay lui sẽ được `--delta-since` nhập vào PG trước lần cắt chuyển sau.

## 3. Giai đoạn chuyển tiếp: shop mới và shop cũ cùng chạy

| Tình huống | Xử lý |
|---|---|
| **Chuyển kho, đề nghị, xuất ĐC** giữa shop đã chuyển và shop chưa chuyển | [W] Không có vấn đề: phiếu kho vẫn ở `tgs_shop_management`, hai bên cùng một nơi. [K] Phiếu kho chuyển sang PG theo từng shop. Phiếu dính shop chưa chuyển cần cầu nối hai chiều; chi tiết ở [14](14-phu-luc-cho-nguon-nhom-a.md) §4 |
| **Nhập mua, trả NCC, kiểm kê** do `tgs_shop_management` / `tgs_purchase_management` ghi | Q6. [W] Không đổi gì. [K] Bridge đẩy chứng từ `purchase` / `stock_adjustment` → bên giữ tồn ở PG ghi tồn cho chi nhánh đã chuyển |
| **Tra cứu khách toàn quốc** khi một phần shop chưa chuyển | Endpoint mirror vẫn ghi `TGS_Global_Customer_History`, nên bảng toàn quốc phía WP **đủ cả hai loại shop**. Trong giai đoạn chuyển tiếp, `/pos/customers/lookup` đọc từ bảng đó (qua WP), sau đó mới chuyển sang đọc `pos_orders` |
| **Báo cáo network** (tổng các shop) | Đọc `local_ledger` như cũ: nhờ bản sao, số liệu đủ và đúng giờ cho cả hai loại shop |
| Kế toán (ACC14) | Shop chưa chuyển: bridge đẩy như cũ. Shop đã chuyển: module `pos` sinh trực tiếp. `docKey` khác tiền tố (`btsoft:` / `pos:`) nên không trùng |

## 4. Lộ trình

Có hai luồng làm song song. Luồng UI không phải chờ API.

| Luồng | Ai | Việc |
|---|---|---|
| **UI (`tgs_pos_react`)** | Đội POS | Việc số 0 (dọn lịch sử git, [00](00-README.md)), rồi GĐ0': khung TS, `src/api`, `src/core`, **fake API + fixture** ([13](13-fake-api.md)). Sau đó làm nội dung UI của GĐ2 → GĐ3 → GĐ4-6 trên dữ liệu 🧪 FAKE. Demo được ở chế độ mock |
| **Module `pos` (tgs-ketoan)** | Cần xác nhận ai viết ([00](00-README.md), [10](10-cau-hoi-mo.md)) | Nhóm B theo hợp đồng [06](06-hop-dong-api.md), bản sao, `@tgs/pos-core` phía server. Xong nhóm nào thì UI bật `hybrid` cho nhóm đó ([13](13-fake-api.md) §5) |
| **Nhóm A** | Bên cung cấp (D13) | Danh mục, giá, tồn, định nghĩa KM, lô / HSD, phiếu kho; reserve / release tồn ([14](14-phu-luc-cho-nguon-nhom-a.md)) |

**Mốc chỉ đạt được khi API thật đã có:**
- thí điểm shop1 (GĐ4) cần nhóm A, nhóm B và bản sao đều ở chế độ `real`;
- nhập dữ liệu (§1);
- hàng rào ghi và bridge bỏ qua dòng mirror ([08](08-tich-hop-wordpress-va-cache.md)).

> Ước lượng thô cho nhóm 2-3 dev full-stack, **chưa gồm phần nhóm A**. Chốt lại sau giai đoạn 0. Các giai đoạn 4-6 có thể chạy song song khi đã có khuôn React dùng chung.

| GĐ | Tên | Nội dung chính | Đầu ra / tiêu chí xong | Ước lượng |
|---|---|---|---|---|
| **0** | Chốt và thử nghiệm | Trả lời [10](10-cau-hoi-mo.md), **D13 trước tiên**. Spike 1: `@tgs/pos-core` tax khớp từng đồng với `TGS_Viettel_Invoice_Flow_Service` trên 1.000 đơn thật. Spike 2: SSO WP → JWT → gọi một endpoint từ shop1. Spike 3: port 2 loại KM khó nhất sang TS, so với PHP trên đơn thật. Spike 4: dựng snapshot mirror cho 100 đơn thật, so với `local_ledger`. Dựng dữ liệu test (nâng tồn shop1) | Quyết định D13, Q1-Q12, Q17; `tgs_pos_react` có khung TS + `packages/pos-core` chạy CI | 1-2 tuần |
| **1** | Nền tảng | Migration `pos_*` lõi (đơn, dòng, thanh toán, số phiếu, phiên, outbox, `pos_ledger_map`). Auth exchange / refresh / approve, `user_branches`, vai trò POS. `GET /pos/bootstrap`. Adapter `source-a` (gọi nhóm A, hoặc fake). Worker + SSE. **Endpoint mirror + hàng rào + bridge bỏ qua** phía WP. Vỏ WP + cờ `tgs_pos_engine` + rewrite `/pos/*`. Khung React: shell, router, ModalHost, Toast, DataGrid, api client, Dexie | Shop1 (local) mở `/pos/` bằng React, thấy catalog qua API, tìm SP < 50ms | 3-4 tuần |
| **2** | Bán hàng MVP | Tìm / quét / giỏ / ĐVT / lô / HSD; khách (tìm, tạo, sửa tại chỗ); engine KM cho các loại đơn giản; kiểm giỏ (`/pricing/quote`); tiền mặt, CK, Ghi thu sau; `POST /pos/orders` đủ transaction + chứng từ pending + tồn + mirror; bill + in; chống trùng; min total; tab hoá đơn; phím tắt; scanner | Bán được đơn tiền mặt trên staging; chứng từ hiện ở ACC14; đơn hiện trong báo cáo WP cũ (qua bản sao); tồn đúng | 4-5 tuần |
| **3** | Bán hàng đầy đủ | **Engine KM đủ 12 loại**, khớp 100% PHP (D14); modal khuyến mãi đầy đủ, quà lô / HSD, quà ngoài + duyệt; chia tiền + voucher; QR VietinBank (payment intent, giữ tồn, SSE, xác nhận tay); thu thêm, đổi HTTT; hoàn, đổi trả; bill Z; hoá đơn điện tử theo Q3; chốt ca; chế độ `touch`; màn Kiểm tra gửi thuế; GD VietinBank | Checklist [11](11-kiem-thu-doi-chieu.md) phần A đạt 100% | 5-6 tuần |
| **4** | Tra cứu và báo cáo + **thí điểm shop1** | Đơn hàng, Khách, Hoàn hàng, Tổng quan, BC bán / tổng hợp / thu tiền / danh mục / ngày / CSKH, Tra cứu toàn quốc. Màn tồn / sổ kho / thẻ kho trên API nhóm A. Công cụ nhập + đối chiếu + `ledger.reconcile` | **Shop1 chạy thật** trên React + PG (cắt chuyển theo §2). Đối chiếu 7 ngày liền không lệch, cả PG ↔ `local_ledger` | 3-4 tuần |
| **5** | Kho và tiền | Màn chuyển kho, đề nghị, xuất điều chỉnh trên API nhóm A (D16); chuyển tiền, quỹ két ở module `pos`; giải quyết Q6 | Shop thí điểm không còn mở màn WP cũ cho các việc này | 3-4 tuần |
| **6** | Thiết lập và phần còn lại | Nhật ký hoạt động, Kệ kiểm kho, Theme, Cài đặt bill, Cấu hình QR (+ màn duyệt QR ở `apps/web`), HSD, Chính sách BH, Đào tạo, Phân quyền POS (màn quản trị) | Không còn màn nào của shop thí điểm phải mở bản cũ | 2-3 tuần |
| **7** | Mở rộng | Cắt chuyển theo đợt: 5 shop → 20 shop → toàn bộ; đăng ký tồn max; port HĐĐT nếu Q3 chọn (b); gỡ code cũ (`pos-layout-tailwind.php`, ~150 AJAX, JS 3MB); tắt phần bán hàng của bridge | 92 / 92 shop trên PG. Bản sao **vẫn chạy** cho tới khi không còn plugin nào đọc `local_ledger` (quyết định riêng, sau GĐ7) | 4-8 tuần (tuỳ tốc độ đợt) |
| **8** | Mobile và offline | Capacitor Android / iOS; đăng ký thiết bị + PIN; máy in Bluetooth ESC/POS; quét ML Kit; bật offline (hàng đợi đơn, dải số phiếu, giải trình bán âm / lệch KM) | App nội bộ phát hành cho các shop | 4-6 tuần |

**Tổng ước lượng:** khoảng 7-9 tháng từ giai đoạn 0 đến khi chuyển xong 92 shop, chưa tính giai đoạn 8. Bản sao D17 thêm khoảng 2-3 tuần vào GĐ1-4, nhưng bớt được việc sửa hơn 20 plugin đọc `local_ledger` và làm quay lui đơn giản hơn.

## 5. Rủi ro và cách giảm

| Rủi ro | Mức | Giảm thiểu |
|---|---|---|
| D13 chốt muộn, nhóm A không có API thật đúng hẹn | Cao | UI chạy trên fake; module `pos` chỉ gọi qua adapter `source-a`; chốt D13 ở GĐ0 |
| Engine khuyến mãi port lệch logic (12 loại, 3.350 dòng PHP + 224KB JS) | Cao | Bộ test vàng từ đơn thật × kết quả PHP, phải khớp 100% trước khi thí điểm; chạy song song engine PHP để so ([08](08-tich-hop-wordpress-va-cache.md) §4) |
| Tính tiền / thuế lệch hoá đơn Viettel | Cao | `@tgs/pos-core` tax là nguồn duy nhất; test trên dữ liệu thật ngay ở giai đoạn 0 |
| Bản sao sai định dạng làm báo cáo WP / công thức tồn cũ ra số sai | Cao | Test khứ hồi; dry-run một tuần trước khi cắt chuyển; `ledger.reconcile` đêm |
| [W] Trừ tồn hai lần (giữ chỗ + phiếu xuất mirror) hoặc không trừ | Cao | Mirror nhả giữ chỗ trong cùng transaction ([08](08-tich-hop-wordpress-va-cache.md) §3.6); đối soát tồn hằng đêm |
| Bridge đẩy chứng từ trùng cho dòng mirror | Cao | Hai lớp chặn ở bridge; smoke test khi cắt chuyển kiểm riêng điểm này |
| Mirror trễ / WP sập → báo cáo WP và HĐĐT (nếu giữ plugin) chậm | TB | Outbox thử lại; cảnh báo độ trễ; đơn ở PG không bị ảnh hưởng |
| Plugin / màn WP nào đó vẫn cố ghi phiếu bán cho shop đã chuyển | TB | Hàng rào ghi + log `tgs_pos_write_fence`; rà log tuần đầu mỗi đợt |
| 30k chứng từ pending / ngày làm ACC14 quá tải | TB | Q4: job định khoản tự động theo lô, hoặc gộp |
| PG là điểm lỗi duy nhất cho mọi shop (trước đây mỗi blog độc lập hơn) | TB | Sao lưu + replica; giám sát; dải số phiếu và offline ở giai đoạn 8 |
| Client và server lệch phiên bản `@tgs/pos-core` | TB | Cài đúng phiên bản; `core_version` trong bootstrap và trong đơn; server luôn tính lại |
| Nhân viên quen thao tác cũ (phím tắt, Enter) | TB | Giữ nguyên phím tắt và luồng Enter; giữ nguyên câu thông báo; theme quen thuộc |
| Đổi domain / CORS / mạng nội bộ shop chặn domain API | Thấp | Q10: proxy qua domain shop |
