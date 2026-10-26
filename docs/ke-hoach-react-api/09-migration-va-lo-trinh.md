# 09. Migrate dữ liệu, chuyển tiếp và lộ trình

## 1. Migrate dữ liệu cũ (D7: migrate toàn bộ)

> **Cập nhật D10-D11:** bước 3 (danh mục), bước 8 (tồn kho) và bước 9 (lô) nay thuộc bên kế toán, vì họ sở hữu danh mục và tồn. Đội POS chỉ cần đối chiếu C6 (tồn theo SKU) ở [11](11-kiem-thu-doi-chieu.md). §3 dưới đây (tồn trong giai đoạn chuyển tiếp) cũng do bên kế toán chịu trách nhiệm.

Công cụ: `apps/api/src/tools/migrate-pos-from-wp.ts`. Nó đọc thẳng MySQL multisite qua một kết nối chỉ đọc. Không đi qua AJAX.

**Yêu cầu với công cụ:**
- Chạy lại nhiều lần mà không sinh trùng: upsert theo `legacy_ref`.
- Có chế độ `--dry-run`, xuất báo cáo chênh lệch.
- Chạy theo từng blog và theo khoảng ngày.
- Có chế độ `--delta-since` để lúc cắt chuyển chỉ phải chạy phần mới.

| Bước | Nguồn | Đích | Ghi chú |
|---|---|---|---|
| 1. Chi nhánh, kho | `wp_blogs.tgs_site_code`, `tgs_shop_*` | `branches` (đã có, khớp theo `code` / `external_ref=blog:N`), `warehouses`, `pos_branch_settings` | |
| 2. Người dùng | WP users + `wp_tgs_pos_site_permissions` + `TGS_Staff_Data` | `users` (kind staff), `user_branches` | Theo email; ánh xạ chức vụ sang vai trò |
| 3. Danh mục | các bảng global | `pos_products`… | Chính là lần đẩy đầu của đồng bộ ([08](08-tich-hop-wordpress-va-cache.md) §2) |
| 4. Khách | `wp_{n}_local_ledger_person` của mọi blog | `partners` + `pos_customer_profiles` | **Gộp theo SĐT đã chuẩn hoá** trên toàn tenant. Khách lẻ `CUS-GUEST` → null. Ghi danh sách `{blog, person_id}` vào `legacy_refs` |
| 5. Đơn bán | loại 10 (+ bill Z) + meta + loại 2 / item | `pos_orders`, `pos_order_lines`, `pos_order_line_lots` | `quantity` cũ là ĐVT nhỏ nhất → `qty_base`. Tiền **lấy đúng số đã lưu**, không tính lại |
| 6. Phiếu thu / chi | loại 7 / 8 | `pos_payments` | Gom hình thức theo `method_map` của bridge (TM / CK / QR / POS / VOUCHER / CONGNO / DOI_TRU) |
| 7. Hoàn | loại 11 + item loại 3 | `pos_returns`, `pos_return_lines` | |
| 8. Kho | mọi item ảnh hưởng tồn (1, 2, 3, 5, 6, 21, cân hàng, fake) + `wp_global_transfer` | `pos_stock_moves` (theo ngày gốc), `pos_transfers` | Sau đó tính `pos_stock_balances`, `pos_stock_daily` |
| 9. Lô | `global_product_lots` | `pos_lots.status` | |
| 10. Đề nghị / xuất ĐC / quỹ | `global_po_adjustment*`, `local_cash_fund_entry` | bảng tương ứng | |
| 11. Hoá đơn điện tử | `local_viettel_invoice` (+ bảng điều chỉnh hoàn) | `pos_einvoices` | |
| 12. Số phiếu | options `tgs_pos_*_seq`, chế độ mã | `pos_sequences` | Cuối cùng mới chạy, ngay trước khi bật cờ |
| 13. Nhật ký | JSONL 90 ngày | `pos_activity_events` | Tuỳ chọn |

**Liên kết chứng từ kế toán đã có:**
- Bridge đã đẩy các chứng từ `docKey = btsoft:{blog}:{sale|return|…}:{id}`.
- Công cụ migrate **chỉ gắn** `accounting_event_id` vào các chứng từ đó, **không sinh lại**.
- Phiếu cũ chưa từng được đẩy (trước khi có bridge, hoặc đẩy lỗi) thì đánh dấu `legacy_unposted = true`, đưa vào danh sách để kế toán quyết định. Thường thì số dư đầu kỳ đã bao phần đó.

**Đối chiếu bắt buộc** (báo cáo cho từng blog). Các con số sau phải khớp 100%, nếu không thì phải giải thích được:

| Chỉ số | So với |
|---|---|
| Số đơn, tổng tiền, tiền thuế theo ngày | `tgs-bc-tk` / báo cáo POS cũ |
| Tiền theo hình thức thanh toán, theo ngày | Dashboard cũ |
| Số phiếu hoàn, tiền hoàn | |
| **Tồn theo SKU tại thời điểm T** | Công thức tồn cũ (`stock-report-service::local_qty_for_skus`) |
| Tổng tiền theo `docKey` | `accounting_events.total` |
| Số khách sau gộp | Số SĐT khác nhau |

## 2. Cắt chuyển một shop (D8: thí điểm bằng cờ)

**Chuẩn bị** (trước ngày cắt):
- Chạy migrate đầy đủ cho shop, đối chiếu đạt.
- Nhân viên shop xem demo, có tài khoản và đã được gán chi nhánh.

**Đêm cắt chuyển** (sau khi chốt ca):
1. Bật `maintenance` cho POS của shop. Trang `/pos/` báo "Đang nâng cấp".
2. Chạy migrate `--delta-since=<lần chạy trước>`, rồi đối chiếu lại tồn từng SKU.
3. Khởi tạo `pos_sequences` từ option hiện tại.
4. Đặt `tgs_pos_engine = react` và bật hàng rào ghi ([08](08-tich-hop-wordpress-va-cache.md) §5).
5. Smoke test với tài khoản test:
   - bán 1 đơn tiền mặt rồi hoàn nó;
   - kiểm tồn;
   - kiểm chứng từ `pending` ở ACC14;
   - kiểm hoá đơn điện tử ở môi trường test.
6. Tắt `maintenance`.

**Ngày đầu:** có người trực. Mỗi 2 giờ chạy đối chiếu tồn và tiền.

**Quay lui:**
- Chỉ đặt lại cờ `legacy` được khi **chưa có đơn nào** trong PG.
- Đã có đơn thì sửa tiến (fix-forward). Riêng đợt thí điểm, chuẩn bị sẵn script "đổ ngược" đơn PG về `local_ledger` cho trường hợp khẩn cấp: chạy một lần, có kiểm soát.

## 3. Giai đoạn chuyển tiếp: shop mới và shop cũ cùng chạy

Có những nghiệp vụ dính tới hai shop, mà một shop đã chuyển còn shop kia chưa. Có những phiếu vẫn do màn WP khác ghi. Cách xử lý:

| Tình huống | Xử lý |
|---|---|
| **Chuyển kho** giữa shop đã chuyển và shop / kho chưa chuyển (trước giai đoạn 5) | Phiếu vẫn nằm ở `wp_global_transfer`. Hook `tgs_global_transfer_changed` đã có (bridge đang nghe) → thêm đẩy `POST /pos/sync/transfers` → API ghi `pos_stock_moves` cho phía shop đã chuyển. **Chiều ngược lại:** shop đã chuyển duyệt nhận / xuất trên React → API gọi lại WP `TGS_Global_Transfer::approve_*` qua REST nội bộ |
| Chuyển kho sau giai đoạn 5 | `pos_transfers` là nguồn gốc. Shop / kho chưa chuyển xem và duyệt qua màn React (kho tổng: Q6) |
| **Nhập mua, trả NCC, kiểm kê** do `tgs_shop_management` / `tgs_purchase_management` ghi cho shop | Q6. Tạm thời: các phiếu này vẫn ghi ở WP; bridge đẩy chứng từ `purchase` / `purchase_return` / `stock_adjustment` → API có hook `onDocumentIngested`, gặp chi nhánh đã chuyển thì ghi `pos_stock_moves`. Hàng rào ghi ở §5 file 08 cho phép riêng các loại phiếu này cho tới khi chúng được chuyển |
| Tra cứu khách toàn quốc khi một phần shop chưa chuyển | API đọc `pos_orders`. Các shop chưa chuyển đã có dữ liệu do migrate (bước 4-5 chạy cho **tất cả** blog ở chế độ chỉ đọc, cập nhật mỗi đêm) |
| Báo cáo network (tổng các shop) | Đọc PG. Với shop chưa chuyển, dữ liệu là bản migrate hằng đêm. Có ghi chú "cập nhật đến hh:mm" |

## 4. Lộ trình

### 4a. Điều chỉnh theo D9-D12 (23/10/2026): làm giao diện trên fake API trước

Có hai luồng làm song song. Luồng UI không phải chờ API.

| Luồng | Ai | Việc |
|---|---|---|
| **UI (tgs-pos-react)** | Đội POS | GĐ0': dọn repo, TypeScript, khung `shared/`, **dựng fake API + fixture** ([13](13-fake-api.md)).<br>Sau đó làm lần lượt nội dung UI của GĐ2 → GĐ3 → GĐ4-6 dưới đây, **toàn bộ trên dữ liệu 🧪 FAKE**. Demo được trên Vercel ở chế độ mock |
| **API (tgs-ketoan)** | Bên kế toán (+ đội POS phần module `pos`) | Nhóm A (danh mục, giá, tồn, khuyến mãi, tự trừ tồn): bên kế toán làm theo hợp đồng [06](06-hop-dong-api.md).<br>Nhóm B (đơn, thanh toán, hoàn…): module `pos`. Xong nhóm nào thì POS bật `hybrid` cho nhóm đó (§5 file 13) |

**Mốc chỉ đạt được khi API thật đã có:**
- thí điểm shop1 (GĐ4) **cần** cả nhóm A lẫn nhóm B ở chế độ `real`;
- migrate dữ liệu (§1);
- hàng rào ghi (file 08 §5).

Bảng dưới vẫn dùng để chia khối việc. Riêng các phần "đồng bộ danh mục WP→PG", "`pos_stock_*`", "engine khuyến mãi" ở GĐ1-3 chuyển sang việc của bên kế toán.

> Ước lượng thô cho nhóm 2-3 dev full-stack. Chốt lại sau giai đoạn 0. Các giai đoạn 4-6 có thể chạy song song khi đã có khuôn React dùng chung.

| GĐ | Tên | Nội dung chính | Đầu ra / tiêu chí xong | Ước lượng |
|---|---|---|---|---|
| **0** | Chốt và thử nghiệm | Trả lời [10](10-cau-hoi-mo.md). Spike 1: `pos-core/tax.ts` khớp từng đồng với `TGS_Viettel_Invoice_Flow_Service` trên 1.000 đơn thật. Spike 2: SSO WP → JWT → gọi một endpoint từ shop1. Spike 3: đo `quote` khuyến mãi qua proxy WP. Dựng dữ liệu test (nâng tồn shop1) | Quyết định Q1-Q12; repo có `apps/pos`, `packages/pos-core` rỗng chạy CI | 1-2 tuần |
| **1** | Nền tảng | Migration `pos_*` lõi (đơn, dòng, thanh toán, tồn, số phiếu, khách, danh mục, phiên). Auth exchange / refresh / approve, `user_branches`, vai trò POS. `GET /pos/bootstrap`. Đồng bộ danh mục WP→PG + snapshot / delta. Hàng đợi + worker + SSE. Vỏ WP + cờ `tgs_pos_engine`. Khung React: shell, router, ModalHost, Toast, DataGrid, api client, Dexie | Shop1 (local) mở `/pos/` bằng React, thấy catalog từ PG, tìm SP < 50ms | 3-4 tuần |
| **2** | Bán hàng MVP | Tìm / quét / giỏ / ĐVT / lô / HSD; khách (tìm, tạo, sửa tại chỗ); `/pricing/quote` (KM qua proxy WP); kiểm giỏ; tiền mặt, CK, Ghi thu sau; `POST /pos/orders` đủ transaction + chứng từ pending + tồn; bill + in; chống trùng; min total; tab hoá đơn; phím tắt; scanner | Bán được đơn tiền mặt trên môi trường staging; chứng từ hiện ở ACC14; tồn đúng | 4-5 tuần |
| **3** | Bán hàng đầy đủ | Modal khuyến mãi đầy đủ, quà lô / HSD, quà ngoài + duyệt; chia tiền + voucher; QR VietinBank (payment intent, SSE, xác nhận tay); thu thêm, đổi HTTT; hoàn, đổi trả; bill Z; hoá đơn điện tử (review, phát hành, gửi lại, email, điều chỉnh hoàn); chốt ca; chế độ `touch`; màn Kiểm tra gửi thuế; GD VietinBank | Checklist [11](11-kiem-thu-doi-chieu.md) phần A đạt 100% | 5-6 tuần |
| **4** | Tra cứu và báo cáo + **thí điểm shop1** | Đơn hàng, Khách, Hoàn hàng, Tổng quan, BC bán / tổng hợp / thu tiền / danh mục / ngày / CSKH, Tồn / Sổ kho / Thẻ kho, Tra cứu toàn quốc. Công cụ migrate + đối chiếu. Đồng bộ chuyển kho chuyển tiếp | **Shop1 chạy thật** trên React + PG (cắt chuyển theo §2). Đối chiếu 7 ngày liền không lệch | 3-4 tuần |
| **5** | Kho và tiền | Chuyển kho (`pos_transfers`), đề nghị điều chuyển, xuất điều chỉnh, chuyển tiền, BC chuyển kho; giải quyết Q6 (kho tổng, nhập mua) | Ngừng `POST /pos/sync/transfers`; shop thí điểm không còn ghi gì ở `wp_global_transfer` | 3-4 tuần |
| **6** | Thiết lập và phần còn lại | Quỹ két, Nhật ký hoạt động, Kệ kiểm kho, Theme, Cài đặt bill, Cấu hình QR (+ màn duyệt QR ở `apps/web`), HSD, Chính sách BH, Đào tạo, Phân quyền POS (màn quản trị) | Không còn màn nào của shop thí điểm phải mở bản cũ | 2-3 tuần |
| **7** | Mở rộng | Cắt chuyển theo đợt: 5 shop → 20 shop → toàn bộ; đăng ký tồn max; port nốt engine KM / HĐĐT nếu còn proxy; gỡ code cũ (`pos-layout-tailwind.php`, ~150 AJAX, JS 3MB); tắt phần bán hàng của bridge | 92 / 92 shop trên PG; `local_ledger*` chỉ đọc → lưu trữ | 4-8 tuần (tuỳ tốc độ đợt) |
| **8** | Mobile và offline | Capacitor Android / iOS; đăng ký thiết bị + PIN; máy in Bluetooth ESC/POS; quét ML Kit; bật offline (hàng đợi đơn, dải số phiếu, giải trình bán âm) | App nội bộ phát hành cho các shop | 4-6 tuần |

**Tổng ước lượng:** khoảng 7-9 tháng từ giai đoạn 0 đến khi chuyển xong 92 shop, chưa tính giai đoạn 8.

## 5. Rủi ro và cách giảm

| Rủi ro | Mức | Giảm thiểu |
|---|---|---|
| Engine khuyến mãi port lệch logic (12 loại, 3.350 dòng PHP + 224KB JS) | Cao | Giữ proxy WP tới khi bộ test so sánh (đơn thật × kết quả PHP và TS) khớp 100% |
| Tính tiền / thuế lệch hoá đơn Viettel | Cao | `pos-core/tax.ts` là nguồn duy nhất; test trên dữ liệu thật ngay ở giai đoạn 0 |
| Tồn sai trong giai đoạn chuyển tiếp (phiếu WP + phiếu PG) | Cao | Đồng bộ chuyển kho / nhập mua qua hook; đối chiếu tồn hằng đêm; hàng rào ghi |
| 30k chứng từ pending / ngày làm ACC14 quá tải | TB | Q4: job định khoản tự động theo lô, hoặc gộp |
| PG là điểm lỗi duy nhất cho mọi shop (trước đây mỗi blog độc lập hơn) | TB | Sao lưu + replica; giám sát; dải số phiếu và offline ở giai đoạn 8 |
| Plugin WP khác (24 plugin) âm thầm đọc `local_ledger` và ra số sai cho shop đã chuyển | TB | Danh sách §4 file 08; mỗi plugin có chủ và quyết định trước khi chuyển shop đầu tiên |
| Nhân viên quen thao tác cũ (phím tắt, Enter) | TB | Giữ nguyên phím tắt và luồng Enter; giữ nguyên câu thông báo; theme quen thuộc |
| Đổi domain / CORS / mạng nội bộ shop chặn domain API | Thấp | Q10: proxy qua domain shop |
