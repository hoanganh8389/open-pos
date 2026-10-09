# Kế hoạch xây dựng cache runtime dùng chung cho toàn bộ TGS POS

> Trạng thái: tài liệu khảo sát và đề xuất thiết kế (28/09/2026).
> **Cập nhật 29/09/2026: đã triển khai giai đoạn 1 và một phần giai đoạn 2 — xem [mục 13](#13-trạng-thái-triển-khai-cập-nhật-29092026)** (phần đã làm, chỗ lệch so với plan, việc còn lại).
>
> Ngày khảo sát: 28/09/2026. Phạm vi nghiệp vụ: `tgs_pos/`; đọc thêm `query-monitor/` như công cụ hỗ trợ đo, không sửa plugin đó.
>
> Mốc mã nguồn: `f8f1121892f1cf977438b152ca1cfc9e40bcdfd9`. Các đường dẫn bên dưới tính từ thư mục plugin, trừ liên kết Markdown tính từ tài liệu này.
>
> Bổ sung yêu cầu: backend dưới 10 query, frontend 0 query, cache bắt buộc thuộc **framework contract**. Đây là tiêu chí thiết kế/nghiệm thu; **chưa có triển khai hoặc phép đo chứng minh đã đạt**. Phạm vi frontend tạm hiểu là tầng trình bày không phát sinh truy vấn database; cần xác nhận nếu yêu cầu là không gọi API hoặc toàn request WordPress không có query.

> Đối chiếu tham khảo ngày 28/09/2026: đã đọc toàn bộ `rules/` gồm 84 file Markdown và 3 ảnh minh họa. Đây là tài liệu của hệ thống khác, chỉ dùng để rút kinh nghiệm thiết kế; **không phải tiêu chuẩn, dependency, namespace hoặc framework contract của TGS POS**.

## 0. Kết quả tham khảo từ folder `rules/`

### 0.1. Nguồn đã rà soát

- [x] `rules/`: đọc toàn bộ 84 file Markdown và 3 ảnh trong `rules/assets/` để tìm các lỗi kiến trúc có thể phòng tránh.
- [x] `tgs_pos/`: đã quét source, bootstrap, CRUD, cache hiện có, template, JavaScript/service worker và tài liệu nội bộ như mô tả tại mục 2.
- [x] `query-monitor/`: đã đọc để xác định năng lực đo query/object-cache như mục 3.4.

Các tên class, hook, prefix, registry, loader, schema hoặc quy trình trong `rules/` không được đưa nguyên vào POS. Plan chỉ chọn lại những **nguyên tắc kỹ thuật độc lập với sản phẩm** khi chúng phù hợp với source TGS POS và yêu cầu của sếp.

### 0.2. Bài học có thể áp dụng, không kế thừa implementation

| Chủ đề tham khảo                    | Bài học giữ lại cho TGS POS                                                                                       | Phần không lấy theo                                                                          |
| ----------------------------------- | ----------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------- |
| Cache contract                      | Mỗi read phải có group, key, scope, policy và invalidation; writer phải khai báo dữ liệu bị ảnh hưởng             | Không dùng class, hook, cache group hoặc prefix của hệ thống trong `rules/`                  |
| Metadata cache                      | Tránh lặp truy vấn table/column; cache cả kết quả không tồn tại; invalidate sau migration                         | Không dùng helper metadata hoặc schema registry được tài liệu tham khảo đặt tên              |
| Scope/multisite                     | Filter scope phải khớp storage scope; key tenant phải chống va chạm blog/database                                 | Không giả định POS dùng router, shard hoặc mô hình Hub của hệ thống khác                     |
| Loader/performance                  | Bootstrap nhẹ; không query DB/Redis hoặc repair schema tại file scope; runtime nặng nạp theo đúng request context | Không phụ thuộc Safe Loader, surface enum hoặc validator bên ngoài POS                       |
| Audit/CI                            | Có inventory, descriptor máy đọc được, negative fixture và bằng chứng runtime                                     | Không coi các checklist, tier hoặc trạng thái CANONICAL trong `rules/` là cổng merge của POS |
| Error/log/CLI                       | Không lộ SQL/PII; diagnostics không gây side effect production; job dài phải reset cache theo chunk               | Không tạo logger, event stream, CLI contract hoặc error catalog mới nếu POS không cần        |
| Các rule AI/CRM/Channel/Provider/KG | Đã đọc để loại trừ ảnh hưởng                                                                                      | Không áp dụng vào kế hoạch cache POS                                                         |

### 0.3. Điều chỉnh plan sau khi tham khảo

1. TGS POS sở hữu framework contract và cache helper riêng, đặt trong plugin POS theo cấu trúc mục 5; không phụ thuộc implementation bên ngoài.
2. Giữ namespace hiện hữu `TGS_POS_*` để đồng bộ source POS; không đổi sang prefix của hệ thống trong `rules/`.
3. Mỗi Manager/Reader có một khai báo cache theo mẫu của POS, nêu group, key/query ID, policy, TTL, scope và invalidation. Có thể dùng docblock cộng registry, nhưng format do TGS POS định nghĩa.
4. Mọi read, kể cả `fresh`, đi qua `TGS_POS_Read_Contract`; `fresh` là bypass có lý do và metric, không phải đường gọi DB ngoài gateway.
5. Invalidation shared chỉ công bố sau `COMMIT`; runtime entry liên quan được đánh dirty ngay trong transaction; rollback không công bố dữ liệu chưa tồn tại.
6. Metadata schema là hạ tầng nội bộ của POS, không phải nhóm nghiệp vụ cấp cao thứ ba; helper metadata của POS không được tự repair schema khi cache miss.
7. Contract/registry nạp nhẹ ở bootstrap; adapter persistent chỉ nạp khi request thực sự cần.
8. Bổ sung kiểm thử cross-blog/database collision, negative metadata, post-migration invalidation, missing-artifact behavior và request matrix loader theo điều kiện runtime thật của POS.

## 1. Mục tiêu và quyết định kiến trúc đề xuất

Xây dựng một bộ helper cache chung để toàn bộ POS sử dụng cùng quy tắc đọc, ghi nhận thay đổi, xác định phạm vi dữ liệu và vô hiệu hóa cache. Bốn yêu cầu bắt buộc:

1. Có một framework cache runtime dùng chung, được nạp trước các module nghiệp vụ.
2. Toàn bộ luồng CRUD đi qua hợp đồng cache chung. Create/Update/Delete phải thông báo thay đổi; Read phải khai báo nhóm, phạm vi và chính sách cache, kể cả trường hợp bắt buộc đọc mới.
3. Phân nhóm theo loại phiếu, vô hiệu hóa nhóm phiếu và các nhánh dữ liệu phụ thuộc khi có thay đổi, bao gồm chi nhánh nguồn/đích.
4. Chỉ có **hai nhóm nghiệp vụ cấp cao**: **Global — danh mục dùng chung** và **Documents — chứng từ, phiếu, sổ cái và dữ liệu phát sinh**.

Đề xuất triển khai **runtime PHP trước**, sau đó đưa các cache liên request hiện có về cùng helper, rồi thống nhất giao thức cập nhật cache trình duyệt. Runtime PHP chỉ tồn tại trong một lần thực thi; tự nó không thể làm mới trình duyệt hoặc cache của request khác. Phần cache liên request phải có cơ chế invalidation riêng trong cùng framework, không được coi TTL là giải pháp bảo đảm nhất quán.

“Toàn bộ CRUD dùng chung helper” không có nghĩa lưu kết quả thao tác ghi vào cache hoặc cache mọi truy vấn. Helper quản lý chính sách; database và các dịch vụ nguồn vẫn là nơi quyết định trạng thái nghiệp vụ. Thao tác chốt bán, kiểm tra tiền, quyền duyệt, số lượng được hoàn và cấp mã phải có chế độ đọc mới theo quy định tại mục 6.

### 1.1. Các ràng buộc bổ sung bắt buộc

| Mã    | Ràng buộc                                                                                        | Trạng thái sau khảo sát                                                             |
| ----- | ------------------------------------------------------------------------------------------------ | ----------------------------------------------------------------------------------- |
| FC-01 | Cache class là implementation của framework contract, mọi module phụ thuộc contract chung        | Chưa có framework contract được triển khai trong đợt tài liệu này                   |
| FC-02 | 100% class/function có truy cập dữ liệu hoặc cache, hiện tại và tương lai, phải tuân chuẩn chung | Chưa có architecture test/CI gate để cưỡng chế; mục 5.4–5.6 quy định thiết kế       |
| QB-01 | Backend **dưới 10 query**, tức **tối đa 9**, trong đơn vị đo đã khai báo                         | Chưa đo; cache helper đơn lẻ không đủ đáp ứng, đặc biệt các writer nhiều phiếu/dòng |
| QB-02 | Frontend/template **0 query database**, kể cả truy vấn gián tiếp qua helper                      | Hiện có đường SQL trong template; cần tách việc chuẩn bị dữ liệu khỏi render        |

Không được dùng số vị trí SQL trong mã để khẳng định số query của một request. Không được nghiệm thu chỉ dựa trên cache hit, số query trung bình, hoặc số query riêng một repository.

## 2. Phương pháp và phạm vi khảo sát

### 2.1. Những gì đã quét

- Cấu trúc plugin và thứ tự nạp trong `bizgpt-pos.php`, `include/class-tmdpos-init.php`.
- Mã PHP trong `functions/`, `functions/ajax/`, `include/`, `includes/`, `features/`, `templates/` và các file PHP gốc.
- Các lời gọi đọc/ghi `$wpdb`, SQL ghi trực tiếp, transaction, hook nghiệp vụ, AJAX, option/site option/usermeta, truy cập dịch vụ ngoài.
- Các `static`/mảng nhớ kết quả, `wp_cache_*`, transient, cache JavaScript, localStorage/sessionStorage, service worker.
- Tài liệu POS hiện có để đối chiếu thuật ngữ và nguồn dữ liệu; ưu tiên thân hàm đang có trong mã nguồn khi khác phần mô tả cũ.
- Plugin Query Monitor 3.15.0 để xác định dữ liệu đo SQL, caller/component, duplicate query và object-cache mà công cụ có thể cung cấp.
- Toàn bộ folder `rules/` như nguồn tham khảo về contract, loader, scope, multisite, metadata và audit; không lấy class, prefix, hook hoặc tiêu chuẩn của hệ thống đó làm dependency POS.

Thống kê tĩnh tại thời điểm khảo sát, không tính `.git`:

| Chỉ số                                                        | Kết quả | Cách hiểu                                                                              |
| ------------------------------------------------------------- | ------: | -------------------------------------------------------------------------------------- |
| File trong plugin trước khi thêm tài liệu này                 |     362 | Bao gồm tài liệu và tài nguyên                                                         |
| File PHP                                                      |     187 | Đã quét chỉ dấu đọc/ghi/cache và đăng ký xử lý                                         |
| File JavaScript không có hậu tố `.min.js`                     |      72 | Có cả công cụ và service worker                                                        |
| Vị trí gọi `$wpdb->get_results/get_row/get_col/get_var`       |     618 | Số vị trí trong mã, không phải số truy vấn chạy thực tế                                |
| Vị trí gọi `$wpdb->insert/update/delete/replace`              |     197 | Chưa bao gồm SQL ghi qua `query`, option, usermeta, dịch vụ ngoài                      |
| Vị trí đăng ký `add_action('wp_ajax_...')` dạng chuỗi literal |     180 | Có listener log, đăng ký trùng và tiền tố action động; không phải 180 endpoint độc lập |

Các số trên là thống kê bằng biểu thức tìm kiếm, không phải kết quả phân tích AST hoặc đo production. Đã đọc sâu các thân hàm có ảnh hưởng đến transaction, quan hệ phiếu, cache và phạm vi shop. Không coi việc tồn tại file hoặc đăng ký hook là bằng chứng chắc chắn nhánh đó đang chạy tại mọi site.

### 2.2. Giới hạn cần giữ khi triển khai

- Ngoài việc đọc `query-monitor/` và folder tài liệu `rules/` theo yêu cầu bổ sung, không quét source plugin khác, không truy vấn/chỉnh database, không gọi HTsoft, không chạy nghiệp vụ bán hàng.
- Các implementation, class và validator được `rules/` dẫn chiếu thuộc hệ thống khác, không nằm trong kiến trúc POS và không phải đầu việc cần xác minh để triển khai helper TGS POS.
- Chưa xác minh object-cache backend, Redis/Memcached, cấu hình multisite và tải thực tế ở môi trường triển khai.
- Các class/hook bên ngoài chỉ được ghi nhận từ điểm gọi trong POS; chưa xác minh cách bên ngoài ghi dữ liệu hoặc phát sự kiện.
- Không kết luận POS đã có CRUD danh mục nhà cung cấp đầy đủ chỉ vì tài liệu database nhắc bảng nhà cung cấp.
- Chưa có số đo hiệu năng trước/sau; TTL và các giai đoạn dưới đây là đề xuất, không phải kết quả benchmark.

## 3. Kết quả khảo sát hiện trạng

### 3.1. Bản đồ nguồn dữ liệu

| Miền                                | Nguồn đọc/ghi quan sát được trong POS                                                                                          | Ý nghĩa với cache                                                                                                           |
| ----------------------------------- | ------------------------------------------------------------------------------------------------------------------------------ | --------------------------------------------------------------------------------------------------------------------------- |
| Sản phẩm                            | `TGS_POS_Global_Products`; `wp_global_product_name`, `wp_global_product_cat`, `wp_global_product_lots`, bảng sữa dưới 24 tháng | Danh mục chung; trạng thái lô và tồn khả dụng phải tách sang Documents                                                      |
| Giá và đơn vị tính                  | `TGS_POS_Price_List`; `{base_prefix}global_htsoft_price_list`, `global_htsoft_price_list_blog`, `global_htsoft_stock_convert`  | Giá phụ thuộc bảng giá và ánh xạ shop; không dùng một cache giá chung chỉ theo SKU                                          |
| Khách hàng local                    | `{blog_prefix}local_ledger_person`; AJAX order/customer, `TGS_POS_HTsoft_Customer_Sync`, order handler                         | ID khách local phải kèm blog; resolve khách có thể ghi dữ liệu                                                              |
| Khách hàng toàn hệ thống            | Adapter gọi `TGS_Global_Customer_History`; phần chú thích chỉ ra `global_customer_directory`, `global_customer_purchase`       | Tách danh bạ khỏi lịch sử mua/tổng chi tiêu; nguồn tổng hợp có độ trễ riêng                                                 |
| Nhân viên                           | WordPress users/usermeta, `get_users`, `WP_User_Query`; `{base_prefix}htsoft_nhanvien` tại layout và thông báo bill            | Hồ sơ nhân viên dùng chung; thành viên site/quyền truy cập có scope riêng                                                   |
| Nhà cung cấp                        | `supplier_id` trong dòng bán và money voucher; `docs/DATABASE_ANALYSIS.md` có mô tả `global_supplier`                          | Chưa thấy repository/AJAX CRUD danh mục NCC chuyên biệt trong POS; phải có group dự kiến và adapter khi xác nhận chủ sở hữu |
| Phiếu và sổ                         | `{blog_prefix}local_ledger`, `local_ledger_item`, `local_ledger_meta`                                                          | Một nghiệp vụ thường ghi nhiều loại phiếu cùng lúc                                                                          |
| Kho nội bộ                          | Các bảng ledger tại shop, `transfer_ledger`, global lots; đồng bộ HTsoft                                                       | Invalidate cả nguồn, đích, hàng đang chuyển và các phiếu cha/con                                                            |
| Đề nghị điều chuyển/xuất điều chỉnh | `{base_prefix}global_po_adjustment`, `global_po_adjustment_item`, phân biệt bằng `intent`                                      | Cùng bảng nhưng khác loại nghiệp vụ; không gộp cache chỉ theo tên bảng                                                      |
| Thu chi/chuyển tiền cũ              | `global_money_voucher`, `global_money_allocation`, `global_money_voucher_log`, `global_bank`, `global_expense_reason`          | Bảng global vẫn chứa chứng từ; scope theo các branch liên quan                                                              |
| Chuyển quỹ HTsoft                   | `global_cash_transfer`, `htsoft_nganhang`, `htsoft_chinhanh`                                                                   | Luồng riêng với money voucher; không tự đồng nhất hai mô hình quỹ                                                           |
| Quỹ tiền mặt                        | Bảng quỹ của `TGS_POS_Cash_Fund_Service`, phiếu thu/chi và money voucher                                                       | Số dư là dữ liệu dẫn xuất; sửa ngày cũ ảnh hưởng số dư các ngày sau                                                         |
| Đăng ký tồn max                     | `global_stock_max_*`, `global_sku_stock_config`                                                                                | Phiếu và cấu hình áp dụng khác nhau; thao tác áp dụng ảnh hưởng nhiều shop                                                  |
| Đối chiếu, cổng duyệt               | `tgs_pos_recon_clearance`, option dự thảo, `TGS_POS_Accountant_Gate`                                                           | Là trạng thái nghiệp vụ, không phải cache có thể xóa tùy ý                                                                  |
| Thống kê hoạt động                  | JSONL và `TGS_POS_Activity_Stats`                                                                                              | Không chỉ có database; có nguồn ghi file cần tham gia invalidation                                                          |

**Quy tắc phân loại:** vị trí lưu bảng `global_*` không quyết định nhóm Global. Ví dụ `global_cash_transfer` là chứng từ thuộc Documents. Ngược lại, bản sao khách hàng local vẫn thuộc miền danh mục Global nhưng có scope shop.

### 3.2. Cache đang tồn tại

| Vị trí                                             | Cơ chế hiện tại                                                                                                                                                 | Điểm cần xử lý trong kế hoạch                                                                                                  |
| -------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------ |
| `functions/class-tgs-pos-global-products.php`      | Mảng static cho schema, dưới 24 tháng, stock context; search rows qua object cache group `tgs_pos` và site transient 60 giây; all-products object cache 60 giây | Có nhiều tầng và cách tạo key khác nhau; all-products phụ thuộc shop/chính sách và dữ liệu ghép                                |
| `functions/class-tgs-pos-price-list.php`           | Static theo blog, `listId:sku`, đơn vị gốc, tồn tại bảng; có `flush_cache()`                                                                                    | Chuyển quyền sở hữu cache về helper; giữ một nguồn tính giá                                                                    |
| `includes/class-tgs-pos-realtime-inventory.php`    | Static `inventory_all_{blog_id}`, tuổi tối đa 30 giây trong request; có `clear_cache()`                                                                         | Thân hàm hiện tính từ ledger, không dùng snapshot như mô tả đầu file; truy vấn theo danh sách SKU chưa dùng cùng cache toàn bộ |
| `functions/class-tgs-pos-htsoft-invoice-push.php`  | Object cache group `tgs_htsoft_stock`, key kho:mã, TTL mặc định 8 giây; danh mục lý do có transient 1 giờ                                                       | Key cần phân biệt nguồn/connector/kho; luồng kiểm tra chốt cần chính sách riêng                                                |
| `functions/ajax/class-tgs-pos-ajax-order.php`      | Dashboard dùng option phiên bản và transient 60 giây; nhiều static lookup trong class                                                                           | Có mô hình version hữu ích để kế thừa, nhưng phạm vi chỉ dashboard                                                             |
| `functions/ajax/class-tgs-pos-ajax-product.php`    | Top bán/ít bán dùng transient 60 hoặc 300 giây; `refresh` bỏ qua bản cũ                                                                                         | Phụ thuộc bán hàng, tồn, danh mục và bộ lọc; phải invalidate theo dependency                                                   |
| `functions/class-tgs-pos-cash-fund-service.php`    | Static `$daily_cache` theo loại/ngày và voucher/ngày                                                                                                            | Key hiện chưa mang blog ngay trong các chuỗi này; thiết kế mới phải bắt buộc scope                                             |
| `functions/class-tgs-pos-material-policy.php`      | Cache/memoization cho chính sách, danh mục, SKU, cờ HTsoft                                                                                                      | Thay cấu hình phải làm mới danh sách sản phẩm và chính sách hiệu lực                                                           |
| `includes/class-tgs-pos-recon-gate.php`            | `$evaluation`, `$table_exists` trong request                                                                                                                    | Tạo phiếu cân hàng xong phải đánh giá lại phần bị thay đổi                                                                     |
| `includes/class-tgs-pos-activity-stats.php`        | Site transient/transient 600 giây                                                                                                                               | Đọc từ log; tùy loại thống kê có thể cho phép trễ hữu hạn                                                                      |
| `includes/class-tgs-pos-qr-config.php`             | Cache danh sách tên bằng site transient 12 giờ; transient thông báo                                                                                             | Phân biệt dữ liệu tra cứu và thông báo dùng một lần                                                                            |
| `functions/ajax/class-tgs-pos-ajax-tax-lookup.php` | Site transient tra mã số thuế 30 ngày                                                                                                                           | Danh mục tham chiếu; không dùng chính sách này cho trạng thái hóa đơn/thanh toán                                               |
| `include/class-tgs-pos-expiring-products.php`      | Có tên hàm cache nhưng getter trả `null`, setter không làm gì                                                                                                   | Cache payload hiện bị vô hiệu hóa; không mô tả nhầm là cache đang hoạt động                                                    |
| Các helper schema/stock-max/layout                 | Static lưu tên site, schema, ánh xạ, cấu hình                                                                                                                   | Đưa memoization dữ liệu về helper; singleton/connection không phải cache kết quả                                               |

Tìm toàn plugin chỉ thấy nơi gọi `invalidate_dashboard_cache()` ở AJAX order, return và exchange-return. Không tìm thấy lời gọi `TGS_POS_Realtime_Inventory::clear_cache()` hoặc `TGS_POS_Price_List::flush_cache()` theo dạng gọi trực tiếp trong POS. Đây là dấu hiệu cần rà soát coverage, không phải bằng chứng mọi trường hợp đang trả sai dữ liệu.

### 3.3. Cache trình duyệt và phần không phải cache

- Layout bán hàng nạp `assets/js/pos-product-simple-search.js`: giữ toàn bộ sản phẩm trong RAM của trang, tải lại khi mở trang. Tải lại trang vẫn có thể nhận cache từ server.
- Nhánh admin trong bootstrap nạp `assets/js/tgs-pos-search-cache.js`: ProductDB dùng RAM/localStorage, TTL 10 phút. Key hiện gắn policy; cần đánh giá thêm blog/user khi payload chứa dữ liệu riêng shop.
- `assets/js/tgs-pos-realtime-inventory.js` dùng key localStorage tồn kho không chứa blog ngay trong tên key, TTL 30 giây. Rủi ro giao nhau cần kiểm tra khi nhiều site chung origin.
- `assets/js/pos-stats-dashboard.js` đã polling phiên bản dashboard mỗi 10 giây. Có thể mở rộng hợp đồng này cho các nhóm đang hiển thị.
- `pos-mobile-flow.js`, `pos-promotion.js`, `pos-htsoft-import.js` còn có cache RAM riêng cho top hàng, tồn quà, cấu hình và kết quả ánh xạ.
- `assets/js/pos-debug-cache-reset.js` đang được layout nạp; chức năng reset có thể xóa cả trạng thái giỏ. Không tái sử dụng reset toàn bộ làm cơ chế invalidation nghiệp vụ.
- `pos-persistence.js` lưu giỏ hàng; localStorage còn lưu bố cục, camera, âm thanh, hướng dẫn. Đây là trạng thái người dùng, không xóa khi invalidation danh mục/phiếu.
- Có cả `pos-sw.js` và `assets/pwa/pos-sw.js`; PWA hiện được bootstrap mô tả dùng file trong `assets/pwa/`. Cần kiểm tra registration thực tế trước chuyển đổi. Cache tài nguyên tĩnh không thay thế cache nghiệp vụ.

Transient giữ mã phiếu, khóa schema, throttle đồng bộ, chống gửi thông báo trùng; option cổng kế toán/giải trình; bộ đếm mã; token xác thực đều có vòng đời riêng. Không xóa chúng khi flush cache đọc. Các thao tác CRUD trạng thái này vẫn phải khai báo policy với helper, nhưng lưu trữ trạng thái gốc tiếp tục thuộc module nghiệp vụ.

### 3.4. Query Monitor đã được đưa vào workspace

Đã đọc plugin `query-monitor/`, phiên bản 3.15.0. Đây là công cụ quan sát request WordPress dành cho phát triển, không phải Redis client, không phải persistent object cache và không tự tối ưu SQL.

Các khả năng có ích trực tiếp cho kế hoạch:

- Bật `SAVEQUERIES`, thu thập SQL, thời gian, loại query, kết quả/lỗi và call stack trong phạm vi `$wpdb` mà plugin quan sát được.
- Đánh dấu query chậm; ngưỡng mặc định trong phiên bản này là trên 0,05 giây qua `QM_DB_EXPENSIVE`.
- Gom query trùng theo SQL đã chuẩn hóa cơ bản; tổng hợp theo calling function và component/plugin.
- Lọc `SELECT`, `UPDATE`, `DELETE` và các loại query khác; phù hợp để ưu tiên khảo sát SELECT như yêu cầu của nhóm.
- Theo dõi AJAX/REST, HTTP API, hook, PHP error, transient được cập nhật, `switch_to_blog()` và nhiều thông tin môi trường.
- Báo WordPress có dùng external object cache hay không; nếu backend cung cấp thống kê thì hiển thị tổng cache hit/miss và hit rate; phát hiện PHP extension Redis/Memcached/APCu/Relay nếu có.
- REST request dạng envelope có thể chứa raw JSON gồm danh sách SQL và stack; Query Monitor cũng có raw output nội bộ. Dữ liệu thu thập không được plugin lưu bền vững mặc định.

Giới hạn quan trọng:

- Redis không tự cache các câu `$wpdb->get_results/get_row/get_var`. POS phải chủ động bọc read model qua framework cache contract hoặc dùng API WordPress có object-cache semantics phù hợp.
- Tổng hit rate không chỉ ra cache key/group nào của POS hit hoặc miss; framework diagnostics vẫn cần metric theo operation/group.
- Query Monitor 3.12 trở đi không còn hỗ trợ hiển thị nhiều instance `$wpdb`; SQL qua connector HTsoft/SQL Server hoặc DB client khác có thể không xuất hiện trong bảng query chính.
- Query Monitor có overhead do lưu stack và query. Dùng nó để tìm và đối chiếu; budget gate tự động của framework mới là bằng chứng CI cho trần 9 query.
- Collector hiện bỏ qua một phần query liên quan `wp_admin_bar` trong cách hiển thị mặc định. Vì vậy không dùng riêng con số trên thanh admin để tuyên bố `Q_request_total ≤ 9`.

Kiểm tra filesystem ngày 28/09/2026 không thấy `wp-content/db.php` của Query Monitor và không thấy `wp-content/object-cache.php`. Điều này cho thấy drop-in truy vấn nâng cao và persistent object cache chuẩn WordPress chưa hiện diện tại vị trí thông thường. Cần xác nhận lại trên request runtime bằng màn Environment/Object Cache của Query Monitor vì file plugin tồn tại chưa chứng minh plugin đã được kích hoạt. Không tự tạo symlink/drop-in hoặc cài Redis trong phạm vi tài liệu này.

## 4. Phân loại đúng hai nhóm cache

Các tên `global.*` và `documents.*` bên dưới là **logical group ID** do TGS POS sở hữu. Registry của POS ánh xạ chúng sang physical group có namespace riêng, ví dụ `tgs_pos_global_product`, `tgs_pos_documents_sale`. Module không tự ghép physical group, không dùng group của plugin khác và không lấy tên table làm group. Tên physical cuối cùng được chốt trong registry TGS POS ở giai đoạn triển khai.

### 4.1. Nhóm Global — danh mục dùng chung

Tên nhóm dùng dạng `global.<miền>`. “Dùng chung” là mọi module POS dùng chung hợp đồng và nguồn dữ liệu; không bỏ qua scope hoặc quyền xem.

| Group đề xuất      | Nội dung                                                                   | Scope/key bắt buộc hoặc có điều kiện                                              |
| ------------------ | -------------------------------------------------------------------------- | --------------------------------------------------------------------------------- |
| `global.customer`  | Danh bạ, hồ sơ khách, mapping HTsoft/WP/local                              | Network/source + định danh chuẩn; bản local thêm blog + person ID                 |
| `global.supplier`  | Danh mục NCC và liên kết NCC–SKU                                           | Network/source + supplier ID; adapter nguồn chưa xác minh                         |
| `global.product`   | Tên, SKU, barcode, thuộc tính sản phẩm                                     | Network/source + product ID/SKU; bộ lọc tìm kiếm                                  |
| `global.employee`  | Hồ sơ nhân viên, mapping WordPress/HTsoft                                  | Network + user ID/NVID; danh sách theo shop thêm blog                             |
| `global.category`  | Danh mục/nhóm hàng                                                         | Network/source + category/path                                                    |
| `global.price`     | Bảng giá, ánh xạ shop, ĐVT, quy đổi                                        | Network + blog khi resolve bảng giá; price-list ID + SKU + unit khi đọc giá       |
| `global.policy`    | Chính sách bán, vật tư, quà, dưới 24 tháng, cấu hình fallback              | Network + blog/nhóm khách khi chính sách phụ thuộc shop/khách; phiên bản cấu hình |
| `global.site`      | Chi nhánh, kho, cây phân cấp, mapping blog–SRID                            | Network + blog/SRID; nguồn kết nối                                                |
| `global.reference` | Ngân hàng, phương thức thanh toán, nguồn bán, lý do xuất, tra cứu thuế     | Source + network; cấu hình shop thêm blog                                         |
| `global.config`    | Cấu hình POS, receipt/QR/theme, nguồn dữ liệu, phân quyền, schema metadata | Network/blog/user theo chủ sở hữu; schema thêm tên bảng thực tế                   |

Không đưa tổng chi tiêu, lịch sử mua, ví điểm, công nợ vào payload `global.customer` thuần. Chúng thuộc Documents, được ghép sau cùng. Không đặt toàn bộ payload “sản phẩm + giá + tồn + quyền” dưới key chỉ có SKU.

Quyền nhân viên là nhánh có kiểm soát của `global.config`/`global.employee`, không phải dữ liệu công khai toàn mạng. Hồ sơ cache không thay thế kiểm tra quyền ở mỗi request.

### 4.2. Nhóm Documents — chứng từ, phiếu, sổ cái

Tên nhóm dùng dạng `documents.<miền>`. Phân biệt **loại phiếu header** (`local_ledger_type`) với **loại dòng kho** (`local_ledger_item_type`). Mã fallback trong POS phải được resolve tập trung; không sao chép số rải rác vào helper mới.

| Group đề xuất                  | Loại phiếu/nguồn thực tế                                                                               | Nhánh con cần có                                                     |
| ------------------------------ | ------------------------------------------------------------------------------------------------------ | -------------------------------------------------------------------- |
| `documents.sale`               | Phiếu bán header 10; bill chính và bill Z đều có thể là 10                                             | entity, detail, list, count, customer-history                        |
| `documents.stock_import`       | Nhập kho header 1                                                                                      | detail, list, ledger-items                                           |
| `documents.stock_export`       | Xuất kho header 2, đi kèm bán hoặc xuất nghiệp vụ khác                                                 | detail, list, ledger-items                                           |
| `documents.return`             | Hoàn bán header 11, dòng hoàn type 3                                                                   | detail, list, returnable-quantity, source-sale                       |
| `documents.receipt`            | Phiếu thu header 7, nhiều phiếu thu trên một đơn                                                       | detail, list, payment-history, outstanding                           |
| `documents.payment`            | Phiếu chi header 8, trả tiền hàng hoàn                                                                 | detail, list, refund-balance                                         |
| `documents.transfer_out`       | Phiếu xuất nội bộ header 12, con xuất 2                                                                | detail, list, pending, partner                                       |
| `documents.transfer_in`        | Phiếu nhận nội bộ header 13, con nhập 1                                                                | detail, list, pending, partner                                       |
| `documents.adjustment`         | Phiếu cân đối chiếu type 21                                                                            | detail, list, recon-state                                            |
| `documents.po_request`         | `global_po_adjustment`, intent `shop_transfer_to_shop`                                                 | detail, list, items, HTsoft SO state                                 |
| `documents.adjustment_export`  | Nhánh yêu cầu xuất điều chỉnh, cùng bảng PO với intent `shop_adjustment_export`; phát sinh xuất type 2 | detail, list, related-export                                         |
| `documents.money_voucher`      | `global_money_voucher` + allocations                                                                   | detail, list, allocations, status                                    |
| `documents.cash_transfer`      | `global_cash_transfer`, nguồn HTsoft riêng                                                             | detail, list, source/destination, sync-status                        |
| `documents.cash_fund`          | Sổ quỹ, entry thủ công, thu/chi/voucher dẫn xuất                                                       | entries, daily-book, balance, alerts                                 |
| `documents.stock_max_new`      | Bộ phiếu tồn max mới                                                                                   | header, matrix, shop-values, status                                  |
| `documents.stock_max_existing` | Bộ phiếu tồn max SKU có sẵn                                                                            | header, items, shop/warehouse-review, status                         |
| `documents.inventory`          | Tồn theo SKU/kho, lô khả dụng, hàng đang chuyển, min/max, dấu kiểm hàng                                | sku, lots, all, transit, limits, check-marks                         |
| `documents.ledger`             | Sổ tổng hợp trên ledger/header/item/meta                                                               | detail, list, opening, movements, closing                            |
| `documents.customer_account`   | Lịch sử mua, tổng chi tiêu, ví điểm/công nợ, lượng còn được hoàn                                       | local/global history, balance, totals                                |
| `documents.report`             | Dashboard, doanh số, thu tiền, nhóm hàng, tồn, cận date, bán chạy, tốc độ bán                          | dashboard, sales, collection, category, stock, expiry, top, activity |
| `documents.workflow`           | Giải trình, duyệt quà/kế toán, trạng thái thuế/đồng bộ                                                 | recon, gift-approval, invoice, sync                                  |

Các loại phiếu khác xuất hiện trong báo cáo đọc phải được registry nhận diện khi lập inventory triển khai. Ví dụ BCTK có nhãn type 16 “Xuất trả nhà cung cấp”; khảo sát này chưa thấy một writer POS chuyên biệt tương ứng. Khi chưa có group riêng, dùng `documents.ledger` kèm `ledger_type`, đồng thời vô hiệu hóa các báo cáo phụ thuộc. Không tự tạo CRUD mới ngoài yêu cầu cache.

### 4.3. Scope độc lập với group

Một cache entry có hai thông tin riêng: **thuộc miền nào** và **dữ liệu của ai/ở đâu**.

- `network`: dữ liệu danh mục thật sự dùng chung, vẫn phải phân biệt nguồn/tenant nếu có nhiều hệ nguồn.
- `blog`: dữ liệu local và payload đã ghép giá/tồn/cấu hình shop.
- `multi_blog`: kết quả tổng hợp nhiều shop; khóa mang tập blog đã chuẩn hóa và phạm vi quyền.
- `user`: cấu hình cá nhân hoặc kết quả bị giới hạn theo người dùng; kết hợp network/blog cần thiết.
- `external_source`: ID kết nối/nguồn HTsoft, kho/SRID và phiên bản mapping; không dùng thông tin đăng nhập trong key.

Ví dụ cùng `person_id = 15` tại hai blog là hai khóa khác nhau. Cùng bảng `global_cash_transfer` nhưng nhân viên chỉ được xem shop A thì không dùng chung response với quản lý xem A+B.

Từ bài học về scope trong `rules/`, mỗi storage/reader class của POS phải ghi storage scope, reader scope mặc định và điều kiện override filter per-blog. Filter tự chèn `blog_id` vào dữ liệu network-wide là lỗi; bỏ `blog_id` khỏi cache tenant cũng là lỗi. Khi đổi storage tier, phải rà cùng lúc writer, reader, AJAX filter, docblock và probe cross-blog.

Nếu môi trường POS thực tế có database router hoặc shard, cache tenant nhận database identity từ adapter môi trường đã được xác minh; không suy shard từ table name và không tái sử dụng singleton/static state của blog trước sau `switch_to_blog()`. Nếu site chỉ là WordPress multisite/single database thì không dựng thêm mô hình shard giả; vẫn phải giữ blog scope và kiểm thử chống va chạm.

## 5. Hợp đồng của helper chung

### 5.1. Thành phần dự kiến

Đề xuất phần lõi tại `includes/framework/`, trong đó `contracts/` định nghĩa hợp đồng và `cache/` chứa implementation do TGS POS sở hữu. Đây là thiết kế file trong POS, chưa tạo các file này. Helper có thể dùng WordPress Object Cache, transient hoặc Redis adapter ở phía sau, nhưng module nghiệp vụ chỉ gọi contract TGS POS.

| Thành phần dự kiến                    | Trách nhiệm                                                                                                              |
| ------------------------------------- | ------------------------------------------------------------------------------------------------------------------------ |
| `contracts/`                          | Các `TGS_POS_*_Contract`: cache, read gateway, mutation lifecycle, query budget và view-data; được nạp nhẹ trước runtime |
| `cache/class-tgs-pos-cache.php`       | Implementation duy nhất của POS cho get/set/remember/fresh/group invalidation; điều phối các adapter phía sau            |
| `class-tgs-pos-cache-context.php`     | Resolve network/blog/database/user/source tại thời điểm gọi, chuẩn hóa tham số                                           |
| `class-tgs-pos-cache-registry.php`    | Group hợp lệ, read policy, dependency, TTL, schema version và descriptor                                                 |
| `class-tgs-pos-cache-runtime.php`     | Memoization trong request, hit/miss, batch và giới hạn dung lượng                                                        |
| `class-tgs-pos-cache-invalidator.php` | Chuyển mutation context thành group/tag cần invalidation                                                                 |
| `class-tgs-pos-cache-mutation.php`    | Tập hợp thay đổi theo transaction/đơn vị commit và xử lý rollback                                                        |
| `class-tgs-pos-table-metadata.php`    | Cache table/type/column metadata của POS; không repair schema trong read path                                            |
| Adapter lưu liên request              | Bao object cache/transient hiện có, chỉ bật khi đáp ứng hợp đồng nhất quán                                               |
| Adapter trình duyệt                   | Nhận version/invalidation từ server và làm mới RAM/storage theo nhóm                                                     |

Bootstrap phải nạp contract/registry/cache core của POS trước data migration, customer sync, order handler và các module có thể đọc/ghi. File tùy chọn phải được kiểm tra `is_file()` và `is_readable()` trước khi nạp; thiếu adapter tùy chọn phải degrade về runtime/database thay vì fatal. Không phụ thuộc vòng vào `TGS_POS_Ajax_Order` để mọi service đều gọi được. Metadata schema là hạ tầng của helper POS, không mở nhóm nghiệp vụ cấp cao thứ ba.

### 5.2. API ở mức thiết kế

| Thao tác khái niệm                                | Hợp đồng                                                                                   |
| ------------------------------------------------- | ------------------------------------------------------------------------------------------ |
| `remember(group, context, query, loader, policy)` | Chỉ chạy loader đọc khi miss; không dùng với hàm có side effect                            |
| `get/set/forget`                                  | Cùng chuẩn key, serialization, found flag và registry; chỉ dùng khi cần kiểm soát thấp hơn |
| `remember_many` / `prime`                         | Đọc theo lô, chống N+1, không phải tải toàn bộ danh mục ở mọi request                      |
| `read_fresh(..., reason)`                         | Bỏ qua cache đọc cho nghiệp vụ cần số mới; có ghi nhận lý do/metric                        |
| `record_change(mutation_context)`                 | Writer khai báo dữ liệu thực sự đã thay đổi, không tự liệt kê mọi màn cần refresh          |
| `after_commit` / `after_rollback`                 | Công bố invalidation đúng ranh giới transaction; không giả lập một transaction mới         |
| `invalidate_groups/tags`                          | Dành cho migration, sync hoặc adapter ngoài; cần context rõ ràng                           |
| `versions(groups, scope)`                         | Trả phiên bản tối thiểu cần thiết cho trình duyệt; xác thực phạm vi trước khi trả          |
| `diagnostics`                                     | Hit/miss/bypass/invalidation/load-time theo group, không ghi PII/payload bí mật            |

Tên API là đề xuất, chưa phải hàm đã tồn tại. Không tạo wrapper chung tự mở transaction quanh mọi service: mã hiện có đã tự COMMIT ở nhiều tầng và có tác dụng phụ từ hệ ngoài.

### 5.3. Quy tắc key và giá trị

Khóa logic gồm: phiên bản schema cache + group + scope + nguồn dữ liệu + định danh entity hoặc query đã chuẩn hóa + chữ ký dependency version.

Các tham số có thể làm đổi kết quả phải nằm trong key hoặc dependency: blog, tập shop, người/quyền xem, bảng giá, SKU/ĐVT, category/path, policy, search, trạng thái/xóa mềm, ngày bắt đầu/kết thúc, timezone, page/per-page, sort và chế độ nguồn tồn.

- Chuẩn hóa kiểu số/boolean/ngày, khoảng trắng; chỉ sắp thứ tự các tập hợp không có ý nghĩa thứ tự. Không sort mảng nếu thứ tự là một phần kết quả.
- Không đưa email/SĐT/token nguyên văn vào key hoặc log; hash query nhạy cảm sau chuẩn hóa.
- `null`, `false`, `0`, `[]` hợp lệ phải phân biệt với cache miss bằng found flag/envelope.
- Lỗi SQL, timeout và thiếu quyền không được lưu thành “không có dữ liệu”. Loader cần trả trạng thái lỗi riêng; các hàm đang dùng `?: []` phải được xem lại trước khi bọc cache.
- Entry âm (không tìm thấy) chỉ cache khi nguồn xác nhận truy vấn thành công; thời gian sống ngắn và bị invalidate khi tạo mới.
- Không lưu object nghiệp vụ có thể bị sửa tham chiếu rồi dùng lại; ưu tiên dữ liệu thuần hoặc bản sao.
- PHP CLI/batch dài phải có reset theo job/chunk và giới hạn số entry/dung lượng. Singleton, kết nối HTsoft và resource handle không đưa vào cache dữ liệu.
- `switch_to_blog()` không được khiến key dùng blog cũ hoặc bản ghi của blog khác; context được resolve tại điểm gọi hoặc truyền tường minh, không đóng băng trong bootstrap.

### 5.4. Framework contract là ràng buộc kiến trúc

Không chỉ cung cấp một class tiện ích rồi để từng module tự quyết định có gọi hay không. Framework phải định nghĩa giao diện, quy tắc phụ thuộc, vòng đời thực thi và cơ chế kiểm tra bắt buộc. Cache class là implementation duy nhất được framework bind cho contract; adapter runtime/object-cache/transient thực thi phía sau implementation này.

Các tên dưới đây là đề xuất thiết kế, không phải interface đã tồn tại:

| Contract                        | Trách nhiệm bắt buộc                                                                                                                      |
| ------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------- |
| `TGS_POS_Cache_Contract`        | Thống nhất remember/batch/fresh/forget/invalidate, scope, found flag, policy và diagnostics                                               |
| `TGS_POS_Read_Contract`         | Read operation đã đăng ký với query ID, nguồn, group/dependency, scope, policy, payload và ngân sách; loader chỉ chạy qua gateway của POS |
| `TGS_POS_Mutation_Contract`     | Khai báo before/after, owner transaction, phần ghi thành công, after-commit/rollback và dependency invalidation                           |
| `TGS_POS_Query_Budget_Contract` | Một bộ đếm xuyên suốt request/operation, phân loại nguồn query, chia sẻ ngân sách cho toàn bộ lời gọi lồng nhau                           |
| `TGS_POS_View_Data_Contract`    | Cung cấp DTO/view model đã materialize hoàn toàn; render không được lazy-load, gọi loader hoặc truy vấn                                   |

Registry của mỗi operation tối thiểu có: ID/version, owner, entry point, read/mutation kind, contract áp dụng, group, scope, dependency, policy, loader/repository được phép, mutation event, đơn vị đo, ngân sách query, giới hạn đầu vào và các ca kiểm thử. Thiếu đăng ký phải làm thất bại kiểm tra kiến trúc trong phát triển/CI; không tự tạo policy mặc định để che đường truy cập dữ liệu mới.

Framework bootstrap chịu trách nhiệm bind implementation, tạo request context, query budget và mutation lifecycle trước module nghiệp vụ. Module không tự `new` cache riêng hoặc tự giữ một service locator khác. Không phụ thuộc vào class AJAX hay giao diện để có cache.

**Phạm vi “100% class/function”:** mọi class/function của POS phải tuân quy tắc tầng; mọi hàm có I/O/cache phải dùng gateway/contract. Hàm thuần tính tiền/format không cần tạo cache hoặc kế thừa một base class giả tạo, nhưng không được lén truy cập DB/cache. Procedural function được giữ tương thích bằng facade được framework cấp; facade vẫn đi qua cùng contract, context và budget.

#### Khai báo cache bắt buộc trên class

Mỗi Manager/Reader có DB read phải khai báo ngay trong class docblock theo format do TGS POS sở hữu:

```text
## TGS POS Cache Contract
Group: <group đã đăng ký>
Backend: TGS_POS_Cache_Contract [runtime/object-cache/transient adapter]

key/query-id | covers method | policy | TTL | scope | invalidated by
...

Related groups invalidated through TGS POS invalidation registry:
- <group>: <dependency reason>
```

Các yêu cầu bổ sung của POS gồm query ID, database/shard dimension, negative-result semantics, payload bound và transaction owner. Thiếu block hoặc block lệch operation registry làm required check thất bại. `fresh` vẫn phải có một dòng contract với `policy=fresh`, `TTL=none`, reason bucket và mutation/decision context; không xóa method đó khỏi inventory để giả vờ 100% cached.

#### Metadata cache chuẩn duy nhất

Mọi check table/type/column trong POS phải qua `TGS_POS_Table_Metadata` hoặc interface tương đương được chốt trong phase implementation. Helper cache trong request và có thể dùng object cache group `tgs_pos_table_metadata`, TTL hữu hạn, cache cả kết quả `false`, với key gồm `blog_id`, database identity, table và column khi có.

Sau `CREATE/ALTER/DROP/RENAME` hoặc migration/repair thành công, DDL owner gọi API invalidate metadata của POS trước lần đọc tiếp theo. Cache miss không được tạo transient, repair schema hay ghi DDL. Diagnostics có thể chạy một catalog query đọc có giới hạn; không biến thành vòng query từng table ở mỗi request.

#### Loader và surface contract

Contract/descriptor được đăng ký nhẹ; runtime handler chỉ nạp cho đúng surface: `public_html`, `admin_shell`, `admin_page`, `rest_route`, `webhook`, `cron_hook`, `cli` hoặc `diagnostics`. Không dùng một mình `is_admin()`, `/wp-json/` hay `DOING_CRON` làm dependency map. Cấm gọi DB, Redis, `current_user_can()`, `wp_upload_dir()` hoặc schema repair ở file scope/early loader.

Nếu POS có nhiều entrypoint/compat loader, các đường nạp phải có cùng context gate. Mọi thay đổi loader cần đo phase bắt đầu nạp, số file/class/memory và regression của màn/AJAX/cron liên quan; Query Monitor chỉ là instrumentation, không tự tạo bằng chứng A/B hoặc loader parity.

### 5.5. Chiều phụ thuộc và frontend 0 query

Luồng đọc bắt buộc: entry point/controller → application service/presenter → framework read/cache contract → repository/adapter nguồn. Sau khi chuẩn bị dữ liệu xong, presenter truyền view model thuần sang template/render. JavaScript nhận DTO từ bootstrap payload hoặc API đã đăng ký.

| Tầng                                      | Được làm                                                                                                 | Không được làm                                                                                                                    |
| ----------------------------------------- | -------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------- |
| Template, partial, renderer, component UI | Render DTO và thao tác dữ liệu thuần; gọi API qua client contract nếu thuộc cách hiểu frontend tại mục 1 | SQL, `$wpdb`, ORM/repository, WordPress API có thể đọc DB, external data loader, hoặc `remember()` có loader có thể chạy khi miss |
| Controller/AJAX/route                     | Xác thực/điều phối qua framework, truyền request context, trả DTO                                        | SQL nghiệp vụ hoặc object cache/transient riêng; reset budget khi gọi service con                                                 |
| Service/presenter                         | Nghiệp vụ, chuẩn bị đủ dữ liệu render, gọi read/mutation contract                                        | Giữ static cache dữ liệu riêng hoặc truy cập nguồn vượt gateway                                                                   |
| Repository/adapter được đăng ký           | Thực thi SQL/batch hoặc gọi nguồn bên ngoài trong context đo đếm                                         | Tự đặt chuẩn cache, bỏ qua mutation lifecycle, giấu I/O khỏi bộ đếm                                                               |
| Framework implementation                  | Policy, key/scope, runtime/shared, version, invalidation, budget instrumentation                         | Tự sửa quy tắc tồn/tiền/quyền để giảm số query                                                                                    |

Chỉ đổi `$wpdb` trong template thành `Cache::remember()` **không đạt frontend 0 query**: cache miss vẫn gây SQL tại render. Cần chuyển cả loader và chuẩn bị dữ liệu lên presenter; view model không chứa closure/lazy object có thể gọi nguồn khi truy cập thuộc tính.

WordPress API như `get_option`, `get_user_meta`, `get_users` và callback/filter được template gọi cũng phải xét query gián tiếp, không chỉ cấm chuỗi `$wpdb`. Dữ liệu người dùng, cấu hình, tên site, nhãn phương thức thu, nonce/các giá trị cần để render phải được chuẩn bị trước nếu quá trình lấy chúng có thể chạm nguồn dữ liệu.

Khảo sát đã thấy SQL ở `templates/front/pos-layout-tailwind.php` và `templates/front/partials/pos-payment-history-modal.php`; các template nhân viên còn gọi `get_users`. Chưa đạt điều kiện render 0 query. Nghiệm thu phải đo delta query bao trùm cả render và các callback lồng nhau, trong điều kiện cache lạnh lẫn nóng.

Frontend 0 SQL không có nghĩa thao tác bán hàng không gọi server. API vẫn chịu ngân sách backend. Nếu yêu cầu thực tế là 0 API sau bootstrap hoặc 0 query cho toàn request WordPress, phải đánh giá riêng khả năng refresh dữ liệu, bootstrap và plugin/theme ngoài POS; tài liệu này chưa chứng minh các cách hiểu đó khả thi.

### 5.6. Cưỡng chế chuẩn cho code hiện tại và tương lai

1. **Kiểm tra kiến trúc:** phân tích mã/call graph để giới hạn DB client, WordPress data API, cache API, static memoization và external adapter theo tầng; kiểm tra cả class và procedural function. Tìm kiếm chuỗi chỉ hỗ trợ, không đủ làm cổng nghiệm thu duy nhất.
2. **Kiểm tra đăng ký:** mọi entry point/read/mutation mới phải có descriptor trong registry và dùng contract/version hợp lệ. Không có descriptor hoặc không có kiểm thử thì CI không đạt.
3. **Contract tests dùng lại:** mọi cache adapter phải vượt cùng bộ ca hit/miss/null/false/batch/scope/invalidation/transaction/failure; mọi data operation chạy bộ kiểm tra budget và mutation coverage tương ứng.
4. **Render guard:** chạy template với DTO đã dựng, theo dõi mọi kết nối dữ liệu; bất kỳ query nào phát sinh trong render đều làm test thất bại, kể cả qua helper/WordPress API.
5. **Budget gate:** trace từ request entry đến response/shutdown liên quan, không chỉ bên trong cache loader; kết quả vượt 9 query ở đơn vị nghiệm thu làm CI thất bại. Không reset bộ đếm trong các service con.
6. **Cổng hợp nhất mã:** pipeline kiến trúc/contract/budget phải là required check trong quy trình hợp nhất. Đây là cấu hình cần thực hiện khi triển khai, chưa được bật trong đợt tài liệu.
7. **Quản lý legacy:** allowlist chuyển tiếp phải ghi owner, lý do, phạm vi và thời điểm loại bỏ; code mới không được thêm ngoại lệ để né chuẩn. Còn đường legacy hoạt động ngoài contract thì chưa đạt 100%.
8. **Quản lý thay đổi contract:** thay API/policy/group/scope phải có version và kiểm thử tương thích; template scaffold và hướng dẫn phát triển mới sử dụng contract mặc định.
9. **TGS POS cache guard:** chặn cache nghiệp vụ bằng static property, `wp_cache_*`, transient API hoặc group literal ngoài helper/adapter và registry allowlist của POS; chặn Manager/Reader thiếu khai báo cache.
10. **Metadata guard:** chặn `SHOW TABLES`, `SHOW COLUMNS`, `SHOW INDEX` và module-local `information_schema`/table-exists polyfill trong code runtime mới; DDL phải có owner và post-DDL invalidation.
11. **Scope/loader guard:** descriptor bắt buộc khai storage scope + reader scope; tenant key thiếu blog/database/shard bị từ chối. Bootstrap mới có raw `require/include`, DB/Redis/schema call ở file scope hoặc runtime nặng không có surface gate làm CI thất bại.
12. **Harness phải có khả năng thất bại:** thêm fixture vi phạm cho từng guard và xác nhận validator trả non-zero. Kết quả grep/class existence chỉ là Disk evidence; PASS cần Loader + Runtime và attribution đúng thay đổi.

PHP interface hoặc một base class tự nó không ngăn được developer gọi `$wpdb` trực tiếp. Mục tiêu “100% tương lai” chỉ có cơ chế bảo vệ khi kiến trúc, tests và required checks cùng được thực thi; tài liệu không thể bảo đảm mã tùy ý bên ngoài quy trình cũng tuân thủ.

## 6. Quy định bắt buộc cho toàn bộ CRUD

### 6.1. Read

Mỗi đường đọc khai báo một trong ba policy: `runtime`, `shared` hoặc `fresh`. Cả ba policy đều đi qua `TGS_POS_Read_Contract`; `fresh` là cache bypass được khai báo, có reason bucket và metric, không phải quyền gọi DB trực tiếp. `shared` luôn đi qua runtime và adapter chung; chỉ được bật cho group có đủ invalidation. Export Excel, AJAX, callback, cron/sync hoặc service gọi trực tiếp đều nằm trong phạm vi. Nhu cầu dữ liệu của template phải được presenter chuẩn bị trước render theo `TGS_POS_View_Data_Contract`; template không tự gọi loader, kể cả qua cache helper.

Không bọc `remember()` quanh cả `resolve_customer()`, bootstrap có tự cài bảng, auto-sync hoặc phương thức vừa đọc vừa ghi. Trước hết tách phần đọc thuần khỏi side effect; nếu chưa tách thì dùng `fresh` và ghi nhận mutation phát sinh.

Các quyết định cần đọc nguồn mới gồm:

- Xác nhận thanh toán/đối soát ngân hàng, số tiền còn phải thu/chi trước khi ghi.
- Kiểm tra số lượng còn được hoàn, tồn/lô và trạng thái duyệt trước khi chuyển trạng thái.
- Quyền thực hiện thao tác, khóa sổ, trạng thái cổng duyệt tại thời điểm ghi.
- Cấp/đặt chỗ mã, idempotency, phát hiện thao tác trùng.

Helper không thay thế khóa/transaction/ràng buộc DB đang bảo vệ các luồng trên. Cache phục vụ hiển thị có thể trễ hữu hạn; kiểm tra cuối phải dùng nguồn nghiệp vụ có thẩm quyền. Giá/chính sách trong giỏ phải được kiểm tra theo quy tắc bán hiện hành, không lấy bản browser cũ làm nguồn quyết định.

### 6.2. Create / Update / Delete và chuyển trạng thái

1. Xác thực quyền, chốt scope, đọc trạng thái cần thiết bằng policy phù hợp.
2. Ghi dữ liệu bằng service/repository hiện hữu.
3. Ghi nhận mutation với before/after, kể cả thay blog, ngày phiếu, customer, SKU, lô, mã phiếu hoặc parent link.
4. Ngay sau mỗi ghi thành công, loại bỏ entry runtime bị ảnh hưởng trong request để lần đọc tiếp theo không dùng dữ liệu trước ghi. Trong transaction, các group đang dirty dùng đọc mới hoặc vùng nhớ riêng cho transaction; không xuất bản giá trị chưa commit sang cache liên request.
5. Sau COMMIT thành công, công bố invalidation các group/tag phụ thuộc. Với autocommit, làm ngay sau phần ghi thành công tương ứng.
6. Khi ROLLBACK: bỏ mutation chưa commit, xóa các giá trị runtime đã đọc trong transaction; không công bố thay đổi chưa tồn tại. Các commit trước đó trong cùng nghiệp vụ vẫn phải được invalidation.
7. Trả kết quả nghiệp vụ cùng thông tin thay đổi phiên bản cần thiết cho UI. Không đổi một nghiệp vụ đã commit thành thất bại chỉ vì lỗi backend cache.

Delete bao gồm xóa cứng, xóa mềm, hủy phiếu và bỏ duyệt. Restore, duyệt, đổi ngày, đổi phương thức thu, split payment, đổi mã HTsoft, nhập Excel và đồng bộ lại đều là mutation dù endpoint không mang tên CRUD.

Kết quả `$wpdb` cần phân biệt `false` với `0` bản ghi thay đổi. Không phát thành công giả; no-op không bắt buộc bump phiên bản. Trường hợp ghi nhiều câu không có transaction mà thất bại giữa chừng phải invalidation phần đã ghi thành công và báo đúng trạng thái còn dang dở.

### 6.3. Mutation context tối thiểu

| Trường                                                                       | Mục đích                                                   |
| ---------------------------------------------------------------------------- | ---------------------------------------------------------- |
| event/mutation ID và correlation ID                                          | Gộp log, tránh xử lý trùng trong một đơn vị commit         |
| operation, domain, entity IDs, ledger types                                  | Biết thay đổi gì, loại phiếu nào                           |
| network ID, blog IDs bị tác động, source/destination cũ và mới               | Không bỏ sót shop đối tác hoặc scope trước khi sửa         |
| parent/child, original/replacement sale, promo bill, transfer/PO link        | Theo toàn bộ quan hệ chứng từ                              |
| customer IDs + blog tương ứng, user IDs, SKU, lot IDs, price-list/source IDs | Vô hiệu hóa lookup và dữ liệu ghép                         |
| business date trước/sau, status trước/sau, changed fields                    | Làm mới báo cáo ngày cũ/ngày mới và nhóm bị ảnh hưởng thật |
| transaction/commit status, external side effects đã thành công               | Xử lý rollback, partial success và dữ liệu HTsoft riêng    |

Một ID số không đủ để mô tả mọi miền. Registry cần phân biệt ID global với `(blog_id, local_id)` và không xem mã phiếu có thể đổi là định danh bất biến.

## 7. Ma trận invalidation theo nghiệp vụ

Trong bảng dưới, `sale`, `inventory`... là viết tắt của `documents.sale`, `documents.inventory`...; group Global luôn ghi đủ tiền tố. “Báo cáo liên quan” là tập dependency đăng ký, không phải xóa mọi cache của plugin.

| Nghiệp vụ đã ghi thành công                               | Group gốc phải đổi                                                        | Nhánh phụ thuộc cần invalidation                                                                                                                           | Phạm vi                                                                         |
| --------------------------------------------------------- | ------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------- |
| Tạo/sửa hồ sơ khách, resolve/upsert HTsoft, link WP user  | `global.customer`                                                         | Search local/global, detail khách; response phiếu/báo cáo có JOIN hồ sơ sống, `customer_account` nếu mapping thay đổi                                      | Network theo định danh chuẩn + blog có bản local thay đổi                       |
| CRUD danh mục NCC qua adapter tương lai                   | `global.supplier`                                                         | Lookup NCC, liên kết NCC–SKU, report/detail JOIN NCC                                                                                                       | Scope nguồn thực tế; không giả định toàn mạng đã được hook                      |
| Thay hồ sơ/membership/quyền nhân viên                     | `global.employee`, nhánh permission của `global.config`                   | Danh sách nhân viên, kết quả có nhãn nhân viên hoặc lọc theo quyền                                                                                         | Network/user + các blog liên quan; quyền vẫn kiểm tra mỗi request               |
| Sản phẩm/danh mục/bảng giá/chính sách thay đổi            | Group Global tương ứng                                                    | Product search/all-products, pricing, promotion context, báo cáo JOIN danh mục, stock display theo ĐVT                                                     | Product global; bảng giá chỉ các blog sử dụng; policy theo scope hiệu lực       |
| Tạo đơn bán thường, 0 đồng, bill Z                        | `sale`, `stock_export`, `receipt` khi có, `ledger`                        | `inventory`/lots, `customer_account`, report dashboard/sales/category/top/stock/expiry, collection/quỹ nếu có thu; `global.customer` nếu đơn tạo/sửa khách | Shop bán + các entity/nhánh phiếu thực sự được tạo                              |
| Thêm thu một/nhiều phương thức; sửa/split phương thức thu | `receipt`, payment-history của `sale`, `ledger`                           | `customer_account` công nợ, `cash_fund`, report collection/dashboard/sales có cột thanh toán                                                               | Shop của phiếu, đơn cha, tất cả phiếu thu bị tách/sửa                           |
| Hoàn hàng                                                 | `return`, source `sale`/`stock_export`, `payment` nếu phát sinh, `ledger` | Lượng còn được hoàn, `inventory`/lots, `customer_account`, report hoàn/doanh số/tồn, quỹ khi có chi                                                        | Shop + đơn gốc + phiếu hoàn/chi thực tế                                         |
| Trả tiền cho phiếu hoàn, sync chi pending                 | `payment`, `return`, `ledger`                                             | Refund balance, `cash_fund`, `customer_account`, collection/dashboard và trạng thái HTsoft                                                                 | Theo từng phiếu chi local/nguồn ngoài đã ghi                                    |
| Đổi trả tạo đơn thay thế                                  | Hợp các group của hoàn + đơn thay thế + metadata quan hệ                  | Cả source sale, return, replacement sale, bill Z và report liên quan                                                                                       | Công bố theo từng commit thực tế; partial success vẫn invalidation phần hoàn    |
| Chuyển dòng giữa bill chính và bill Z                     | Hai `sale`, hai `stock_export`, `ledger`                                  | Detail/items, gift/policy stats, báo cáo bán; inventory projection đọc ledger item                                                                         | Cả phía chuyển đi/chuyển đến; không mặc định tổng tồn đã đổi                    |
| Sửa ghi chú, đánh dấu in, nguồn bán/lý do xuất            | Group phiếu chứa field, `ledger` detail                                   | List/detail/export/report có hiển thị/lọc field đó                                                                                                         | Shop + phiếu; không cần invalidation số tồn nếu không thay trường ảnh hưởng tồn |
| Duyệt/từ chối/khôi phục/bỏ duyệt chuyển nội bộ            | `transfer_out`/`transfer_in`, con `stock_export`/`stock_import`, `ledger` | `inventory` nguồn/đích/transit/lots, pending/count, report chuyển kho/tồn                                                                                  | Cả shop nguồn và đích, kể cả dữ liệu ghép tham chiếu trạng thái đối tác         |
| Materialize/resync/void phiếu nội bộ HTsoft               | Các group chuyển nội bộ và phiếu con bị sửa                               | Như chuyển nội bộ; ngày cũ và mới nếu reconcile ngày; sync status                                                                                          | Chỉ phần thực sự thay đổi, gom theo chunk/shop sau commit                       |
| Tạo/sửa/xóa hàng loạt PO điều chuyển, resync/repush SO    | `po_request`                                                              | List/count/items/SO status; report đề nghị, nhu cầu; nhóm kho chỉ khi thực sự phát sinh/đổi phiếu kho                                                      | Request blog + transfer blog + quản lý tổng hợp                                 |
| Xuất điều chỉnh                                           | `adjustment_export`, `stock_export`, `ledger`                             | `inventory`/lots, stock/expiry report và danh sách yêu cầu                                                                                                 | Shop phát sinh + các liên kết PO/export                                         |
| Tạo tồn đầu kỳ/fake-stock                                 | `stock_import`, `ledger`                                                  | `inventory`, stock/expiry/top-idle report, recon state                                                                                                     | Shop + SKU/lô bị tác động                                                       |
| Tạo phiếu cân đối chiếu                                   | `adjustment`, `ledger`, `workflow.recon`                                  | `inventory`, stock report, trạng thái cho phép tiếp tục bán                                                                                                | Shop + bản đối chiếu/SKU                                                        |
| Sửa giải trình/duyệt quà/cổng kế toán                     | `workflow` nhánh tương ứng                                                | State/list/count của quy trình và điều kiện UI                                                                                                             | Blog + mã phiếu/bản đối chiếu; không xóa trạng thái gốc                         |
| Lưu money voucher/allocations                             | `money_voucher`                                                           | `cash_fund`, sổ/báo cáo tiền đang dùng nguồn này                                                                                                           | Hợp các branch trước/sau và allocation thực sự ảnh hưởng                        |
| Tạo/sửa/resync/đẩy chuyển quỹ HTsoft                      | `cash_transfer`                                                           | Danh sách, detail, sync state, báo cáo dùng `global_cash_transfer`                                                                                         | Nguồn + đích/SRID; không tự invalidate quỹ cũ nếu không có dependency           |
| Thêm/xóa entry quỹ, đổi ngày mở sổ/cấu hình quỹ           | `cash_fund`; cấu hình tương ứng                                           | Daily-book, balance, alerts, mọi khoảng có số dư bị ảnh hưởng                                                                                              | Blog; sửa lịch sử phải làm mới cả số dư lũy kế về sau                           |
| Tạo/sửa/duyệt/xóa dòng phiếu tồn max                      | `stock_max_new` hoặc `stock_max_existing`                                 | Header/items/matrix/shop review/list/count, tốc độ bán nếu payload ghép                                                                                    | Kho tạo và các shop có trong phiếu                                              |
| Apply tồn max                                             | Group phiếu + `inventory.limits`                                          | Stock report/need/reorder/PO context dùng `global_sku_stock_config`                                                                                        | Tất cả shop/SKU được áp dụng; không coi cấu hình max là thay đổi số tồn thực    |
| Import mapping sản phẩm, writeback metadata HTsoft        | `global.product` và group thực sự đổi                                     | Search/all-products, payload giá/ĐVT/thuế và report phụ thuộc                                                                                              | Theo SKU/source/blog liên quan                                                  |
| Reconcile mã phiếu, trạng thái đẩy HTsoft/Viettel         | Các group phiếu bị sửa, `workflow.sync`/`workflow.invoice`                | Lookup bằng mã cũ/mới, detail/list/payment history/report có chứa mã/trạng thái                                                                            | Tất cả phiếu cha/con đã được cập nhật                                           |
| Migration/backfill dữ liệu hoặc schema                    | Các group theo bảng/cột sửa; schema thuộc `global.config`                 | Dữ liệu dẫn xuất từ phiếu/giá/thuế/tồn bị sửa                                                                                                              | Từng site hoặc batch thực sự được migrate                                       |
| Ghi activity log/beacon                                   | `report.activity`                                                         | Leaderboard, thống kê hoạt động cá nhân/shop                                                                                                               | Shop + ngày; có thể dùng chính sách refresh gộp riêng                           |

### 7.1. Quy tắc dependency không được bỏ sót

- Mỗi nhóm có các entry entity/detail và collection/list/count. Create làm sai cả cache “không có kết quả” và trang danh sách trước đây chưa chứa entity mới.
- Update đổi điều kiện lọc phải invalidation cả bucket cũ và mới: ngày, trạng thái, khách, SKU, shop, loại phiếu. Delete/restore tương tự.
- Cache tổng hợp nhiều shop phải phụ thuộc phiên bản từng shop hoặc một tag tổng hợp có cập nhật từ mọi shop thành viên. Không chỉ xóa entry đơn shop.
- Báo cáo khoảng ngày có số dư đầu/cuối không được chỉ xóa ngày phát sinh. Bước đầu dùng version toàn nhóm sổ/quỹ của shop để bảo đảm đúng; tối ưu khoảng ngày sau khi có bằng chứng.
- “Nhánh liên quan” gồm nhánh chức năng, quan hệ cha/con/đơn gốc/đơn thay thế và chi nhánh nguồn/đích. Không lan truyền vô hạn qua chu trình quan hệ.
- Quan hệ dependency được khai báo tập trung, có kiểm tra vòng lặp và hợp nhất tag trùng. Không suy ra dependency chỉ bằng tiền tố chuỗi tên group.
- Một composite payload mang toàn bộ dependency đã ghép: sản phẩm + giá + tồn phải phụ thuộc cả ba miền, dù endpoint chỉ có tên “get products”.
- Dữ liệu đổi theo thời gian dù không có CRUD (hôm nay, cận date, hết hiệu lực chính sách) phải có mốc thời gian trong key và thời điểm hết hạn phù hợp; version mutation không thay thế việc chuyển ngày hoặc hết hiệu lực.
- Không ghi đè snapshot lịch sử trên phiếu khi danh mục thay đổi. Chỉ cache view đọc dữ liệu hiện tại từ danh mục mới cần refresh; dữ liệu snapshot vẫn giữ đúng nội dung chứng từ.

### 7.2. Sơ đồ invalidation mẫu

```mermaid
flowchart TD
    A[CRUD trong service hoặc repository] --> B[Ghi nhận before và after]
    B --> C[Xóa runtime bị ảnh hưởng trong request]
    C --> D{Kết quả ghi}
    D -->|Rollback| E[Bỏ mutation chưa commit và dữ liệu đọc trong transaction]
    D -->|Commit hoặc autocommit thành công| F[Registry xác định group và dependency]
    F --> G[Phiếu gốc và phiếu liên quan]
    F --> H[Shop nguồn và shop đích]
    G --> I[Tồn kho, tiền, lịch sử khách, sổ và báo cáo]
    H --> I
    I --> J[Cập nhật phiên bản shared cache nếu được bật]
    J --> K[Trình duyệt nhận phiên bản và tải lại nhánh cần thiết]
```

## 8. Nhất quán runtime, liên request và trình duyệt

### 8.1. Runtime là lớp bắt buộc

Runtime dùng trong mọi môi trường, không yêu cầu Redis, và phải đi qua `TGS_POS_Cache_Contract` thay vì static map phân tán ở từng class nghiệp vụ. Sau khi helper nhận mutation, đọc lại trong cùng request phải thấy dữ liệu đúng với transaction hiện tại. Static memoization chỉ được đặt bên trong implementation chung của POS với key/scope/invalidation đầy đủ. Các phương thức `flush_cache()`/`clear_cache()` cũ có thể được giữ làm adapter gọi helper trong giai đoạn chuyển đổi.

Runtime không tự phát hiện writer ở một request khác. Với đọc quyết định nghiệp vụ, dùng `fresh` và cơ chế đồng thời của database/dịch vụ nguồn. Với request thường, cache chỉ có vòng đời request; với job dài phải giới hạn vòng đời rõ ràng.

### 8.2. Cache liên request: đề xuất version theo group/scope

Không dùng `wp_cache_flush()` toàn WordPress, không phụ thuộc khả năng xóa wildcard của Redis, không tăng một version chung cho mọi nhóm mỗi lần bán.

Mỗi group/scope có generation token; entry lưu chữ ký generation của các dependency. Mutation làm đổi token tương ứng, nên key thế hệ cũ không còn được đọc. Entry cũ có TTL hữu hạn để tự dọn. Entity tag có thể bổ sung sau; bản đầu ưu tiên group theo shop để tránh bỏ sót list/count/report.

Điều kiện bắt buộc trước khi bật cache liên request cho một group:

1. Có nguồn phiên bản bền vững được chia sẻ giữa các request; không giữ version chỉ trong PHP static.
2. Có cơ chế cập nhật version tránh lost update và không đưa generation quay về giá trị mặc định khi backend bị eviction/restart. Việc chọn DB token, version table hay adapter atomic phải được chốt bằng kiểm thử; không dùng `get + 1 + set` không đồng bộ.
3. Version đọc qua option/object cache cũng phải được làm mới đúng; không tạo tầng version cache riêng có thể cũ lâu hơn dữ liệu.
4. Loader đọc generation trước truy vấn, kiểm tra lại trước khi xuất bản. Nếu thay đổi, bỏ bản vừa tính hoặc retry có giới hạn. Không cho một reader cũ ghi dữ liệu cũ vào key của thế hệ mới.
5. Runtime hit của group shared trong request dài phải kiểm tra freshness theo policy; quyết định ghi vẫn dùng fresh. Không công bố shared cache từ một transaction có snapshot cũ.
6. DB commit và invalidation phải có thiết kế phục hồi khoảng hở khi process chết: có thể ghi version cùng transaction trên cùng DB/connection hoặc ghi outbox cùng transaction. Nếu chỉ dùng invalidation hậu commit, phải nêu rõ cửa sổ trễ và cơ chế retry; chưa đáp ứng yêu cầu thì group đó giữ runtime/fresh, không bật shared.
7. Cache lỗi thì đọc nguồn trực tiếp. Sau commit, nếu không công bố được invalidation, cần trạng thái bypass bền vững theo scope hoặc cơ chế version/outbox bảo đảm các reader khác không tiếp tục tin bản cũ. Một cờ trong request hiện tại là chưa đủ.
8. Khi miss hàng loạt, có thể dùng lock ngắn để chống nhiều loader trùng; lock cache chỉ điều tiết tải, không dùng làm khóa nghiệp vụ.

Không tự mở thêm hạ tầng DB/queue trong lần lập tài liệu này. Những điều kiện trên là cổng nghiệm thu của adapter shared ở giai đoạn triển khai, không phải bảo đảm đã tồn tại.

### 8.3. Nguồn ngoài POS

Trong POS đã thấy điểm gọi sang HTsoft, `TGS_Global_Customer_History`, WordPress user helper, cổng thanh toán, Viettel, module quyền và nguồn cấu hình. Thay đổi tại nguồn có thể xảy ra mà không qua writer POS.

- Bước triển khai phải định nghĩa hợp đồng integration event hoặc source version và map vào `record_change/invalidate` chung. Không bịa tên hook ngoài khi chưa kiểm tra plugin sở hữu.
- TTL chỉ giới hạn thời gian cũ, không bảo đảm invalidation ngay khi dữ liệu nguồn đổi. Chưa có event/version đáng tin thì dùng runtime/fresh cho dữ liệu cần đúng ngay; với tra cứu hiển thị cho phép trễ phải ghi rõ độ trễ được chấp nhận.
- Invalidate cache POS không đồng nghĩa rebuild bảng tổng hợp như lịch sử mua toàn hệ thống. Nếu nguồn tổng hợp cập nhật bất đồng bộ, cần source version/completion event sau khi nguồn hoàn tất; tránh vừa xóa cache rồi lại nạp aggregate chưa cập nhật.
- Trường hợp HTsoft đã ghi nhưng local lỗi, invalidate phần view dựa trên HTsoft đã đổi và giữ thông tin đối soát. Trường hợp local đã commit nhưng HTsoft lỗi, invalidate local theo kết quả thực tế.

### 8.4. Trình duyệt

- Một adapter JavaScript chung quản lý **dữ liệu đọc có thể tái tạo**, không sở hữu giỏ hàng/draft hay cấu hình UI cá nhân.
- Key gồm phiên bản schema + network/site + user/phạm vi quyền nếu cần + group + query/dependency version.
- Mutation response mang các group/version được phép xem. Browser đánh dấu stale và tải lại phần đang dùng; phiên bản server là nguồn quyết định.
- Tab cùng origin có thể dùng BroadcastChannel hoặc storage event; máy khác phải polling/revalidate server. Không giả định tín hiệu giữa các tab đi được sang mọi thiết bị/domain.
- Kế thừa polling dashboard 10 giây làm điểm xuất phát để đo tải; gộp kiểm tra version của các màn đang mở, tạm dừng khi ẩn và kiểm tra lại khi focus/đổi shop.
- Request mạng cũ hoàn tất sau một mutation không được ghi đè dữ liệu mới: kiểm tra request generation/version trước khi nhận response. `force refresh` phải xuyên qua adapter browser và helper server.
- Khi mất mạng, không dùng cache để xác nhận tồn, thanh toán hoặc quyền duyệt. Không tự thêm cơ chế bán offline vào dự án này.
- Chuyển phiên đăng nhập/shop phải loại bỏ dữ liệu đọc ngoài scope. Không dùng debug reset toàn bộ storage vì sẽ mất giỏ đang soạn.

### 8.5. Chính sách lưu tạm ban đầu

| Dữ liệu                                  | Runtime                         | Shared đề xuất                                                            | Lưu ý                                                                               |
| ---------------------------------------- | ------------------------------- | ------------------------------------------------------------------------- | ----------------------------------------------------------------------------------- |
| Hồ sơ/danh mục thuần                     | Có                              | Chỉ bật sau khi có invalidation nguồn; bắt đầu TTL ngắn, đo rồi chỉnh     | Chưa có hook nguồn thì ưu tiên runtime                                              |
| Giá/chính sách theo shop                 | Có                              | Theo version bảng giá/policy và scope                                     | Chốt bán kiểm tra theo quy tắc nghiệp vụ                                            |
| Tồn hiển thị                             | Có                              | Có thể giữ mức 8–30 giây của từng đường hiện có sau khi chuẩn hóa         | Không áp dụng cho kiểm tra ghi cuối                                                 |
| Phiếu/list/detail                        | Có                              | Tắt lúc đầu; bật sau coverage mutation và kiểm thử đồng thời              | Không cache trạng thái quyết định ghi một cách mù quáng                             |
| Dashboard/top/báo cáo                    | Có                              | Có thể giữ 60–300 giây ở các đường đã có, bổ sung dependency invalidation | Không tự bật cho mọi báo cáo                                                        |
| Thống kê hoạt động                       | Có                              | Có thể giữ 600 giây, refresh gộp theo chính sách                          | Nguồn là log, chấp nhận trễ phải được nêu rõ                                        |
| Metadata schema                          | Qua helper metadata của TGS POS | Runtime + object cache group riêng của POS, TTL hữu hạn được đo/chốt      | Key có blog + database; cache cả `false`; DDL owner invalidate sau migration/repair |
| Kiểm tra tiền/quyền/idempotency/mã phiếu | Qua policy fresh                | Không cache kết quả quyết định như dữ liệu đọc thường                     | Giữ cơ chế bảo vệ nghiệp vụ hiện có                                                 |

Các mức thời gian trên tham chiếu code hiện tại; cần đo lại. Cache runtime tự hết khi kết thúc request dù cấu hình TTL dài hơn.

## 9. Bản đồ tích hợp vào mã nguồn

### 9.1. Các luồng CRUD trọng tâm

| File/class hiện tại                                                         | Điểm tích hợp đã tìm thấy                                                                                                          | Yêu cầu triển khai                                                                                                                                                                                |
| --------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `functions/class-tgs-pos-order-handler.php`                                 | `create_order`, `create_order_unlocked`, `handle_customer`, các hàm tạo sale/receipt/export, cập nhật lots; COMMIT khoảng dòng 649 | Owner invalidation là service, bao cả bill Z; chạy trước listener có thể đọc lại dữ liệu                                                                                                          |
| `functions/ajax/class-tgs-pos-ajax-order.php`                               | `save_order`, receipt upsert, merge meta, `save_customer`, `add_order_payment`, `add_order_payment_multi`, note/printed/settings   | Không bỏ sót ghi trực tiếp tại AJAX; dashboard version cũ trở thành adapter                                                                                                                       |
| `functions/ajax/class-tgs-pos-ajax-customer.php`                            | `save_customer`, search/points/orders                                                                                              | File có đăng ký trùng action khách với AJAX order; bootstrap khảo sát nạp AJAX order, không thấy nạp trực tiếp file customer. Cần giữ trong inventory legacy, xác minh đường nạp trước chuyển đổi |
| `functions/class-tgs-pos-htsoft-customer-sync.php`                          | `resolve`, `create`, `upsert_from_htsoft`, `ensure_wp_user`, `save_local_extras`                                                   | Không cache cả resolve vì có ghi; invalidate danh bạ local/mapping user sau phần ghi                                                                                                              |
| `functions/class-tgs-pos-return-service.php`                                | `prepare`, `commit`, `reactivate_lots`; COMMIT khoảng 1114; hook `tgs_pos_return_committed`                                        | Bảo đảm invalidation ở service khi được gọi bằng hook, không chỉ AJAX return                                                                                                                      |
| `functions/class-tgs-pos-return-payment.php`                                | `pay`, `on_return_committed`, `sync_pending`                                                                                       | Có tác dụng phụ ngoài và ghi autocommit; theo dõi chi thực tế và trạng thái pending                                                                                                               |
| `functions/class-tgs-pos-exchange-return-service.php`                       | `commit_exchange`, `update_ledger_meta`                                                                                            | Hoàn và bán thay thế là các bước riêng; metadata tiếp tục được ghi sau các bước đó                                                                                                                |
| `functions/class-tgs-pos-promo-split-service.php`                           | `move_item_to_promo`, `move_item_to_main`, `ensure_promo_ledger`, `move`                                                           | Kiểm tra ranh giới mọi write, gồm chuẩn bị/tạo phiếu trước transaction chuyển dòng; vô hiệu hóa cả hai bill                                                                                       |
| `functions/ajax/class-tgs-pos-ajax-receipt-method.php`                      | `update`, `split`; split có transaction                                                                                            | Xử lý cả ghi nhiều bước và tiền mặt/chuyển khoản đổi qua lại                                                                                                                                      |
| `functions/class-tgs-pos-internal-transfer-service.php`                     | `approve`, `reject`, `restore`, `unapprove`, `save_notes`, `sync_transfer_status_to_partner`, `ensure_destination_receipt`         | Có commit local rồi mới ghi phía đối tác; không giả định toàn bộ thao tác atomic                                                                                                                  |
| `functions/class-tgs-pos-transfer-sync.php`                                 | `sync_current_shop`, reconcile items/date/deleted, approve, insert transfer, backfill partner                                      | Bao cả SQL query trực tiếp; dry-run không phát mutation                                                                                                                                           |
| `functions/ajax/class-tgs-pos-ajax-po-request.php`                          | create/update/delete-all, `sync_so_items`, `push_so_for_po`, `resync_so`                                                           | Bảng global nhưng scope theo intent và cặp shop; bulk delete phải lấy phạm vi trước xóa                                                                                                           |
| `functions/ajax/class-tgs-pos-ajax-adjustment-export.php`                   | `create_request`, `create_export_ledger`, `approve_global_lots`                                                                    | Ghép mutation yêu cầu + phiếu xuất + lô                                                                                                                                                           |
| `functions/ajax/class-tgs-pos-ajax-fake-stock.php`                          | `create`, `write_ledger`, batch insert                                                                                             | Kiểm tra invalidation theo batch/transaction thật                                                                                                                                                 |
| `includes/class-tgs-pos-recon-adjustment.php`                               | `create`                                                                                                                           | Cân kho type 21 + sổ + gate                                                                                                                                                                       |
| `includes/class-tgs-pos-recon-gate.php`                                     | `mark_cleared`, `ajax_save_note`, `ajax_settle`, evaluation                                                                        | Option dự thảo là state; làm mới evaluation sau thay đổi                                                                                                                                          |
| `includes/class-tgs-pos-accountant-gate.php`                                | pending/approve/auto-approved/reject/clear                                                                                         | Có thể bị gọi từ plugin ngoài sau switch blog; public methods phải tự có invalidation                                                                                                             |
| `functions/class-tgs-pos-cash-fund-service.php`                             | `add_entry`, `delete_entry`, `set_open_date`, `save_settings`, `$daily_cache`                                                      | Một owner cache cho entries, balance và daily book                                                                                                                                                |
| `functions/class-tgs-pos-money-transfer-service.php`                        | `save_transfer`, `save`, allocations, seed reasons                                                                                 | Version theo branch và allocation cũ/mới; danh mục reasons thuộc Global                                                                                                                           |
| `functions/class-tgs-pos-cash-transfer-service.php`                         | `save_transfer`, `update_transfer`, `resync`, `push_to_htsoft`                                                                     | Group riêng, nguồn riêng, không nhầm money voucher                                                                                                                                                |
| Hai repository trong `includes/stock-max/`                                  | create/save/cell/SKU/name/delete/status/apply/log                                                                                  | Cả SKU mới và SKU sẵn; raw SQL upsert stock config cũng là writer                                                                                                                                 |
| `functions/class-tgs-pos-htsoft-invoice-push.php`                           | save meta, push/reconcile sale/return/receipt/adjustment, stock source                                                             | Một entry point được gọi cả trong và ngoài transaction; nhận context của caller                                                                                                                   |
| `functions/ajax/class-tgs-pos-ajax-htsoft.php`                              | `apply_meta_writeback`, catalog warm, transfer approval/poll                                                                       | Đường mang tên đọc/warm có thể ghi metadata; ghi nhận side effect                                                                                                                                 |
| `includes/class-tgs-pos-sale-source.php`, `class-tgs-pos-export-reason.php` | `save_to_ledger`                                                                                                                   | Thay field trên phiếu phải làm mới detail/list/report liên quan                                                                                                                                   |
| `includes/class-tgs-pos-site-permission.php`                                | grant/revoke, các AJAX lưu quyền và mode                                                                                           | Quyền theo user/blog; không dùng cache hồ sơ thay kiểm tra quyền                                                                                                                                  |
| QR/theme/mobile/onboarding/manual-promotion                                 | Option/site-option/usermeta và bảng QR global                                                                                      | CRUD cấu hình cũng dùng policy/helper chung; chọn scope đúng                                                                                                                                      |
| Data migration/index helper/schema guard                                    | SQL UPDATE/ALTER, cờ version/lock                                                                                                  | Data invalidation và schema invalidation; không flush khóa hay cờ migration                                                                                                                       |

### 9.2. Đường đọc, báo cáo và chức năng bổ trợ

| Nhóm file                                                             | Cách đưa về framework                                                                                                                                     |
| --------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Global products, price list, material policy, AJAX product            | Tách catalog/price/stock; chuyển static/object/transient vào helper; batch SKU                                                                            |
| Realtime inventory và AJAX, stock report service                      | Cùng registry scope/source, nhưng giữ nguyên công thức hiện tại trước khi có dự án thống nhất nghiệp vụ; cache không được che khác biệt công thức         |
| BCTK sales, category sales, sales collection, policy stats, dashboard | Khai báo dependency cho query và composite payload; export dùng cùng read model                                                                           |
| Global customer AJAX và customer lookup                               | Profile thuộc Global; order count/history/wallet thuộc Documents; kết quả ghép phải có cả dependency                                                      |
| Expiring products                                                     | Giữ trạng thái chưa bật shared cho đến khi đánh giá đủ thay đổi lô, tồn và mốc ngày                                                                       |
| Stock-max sell-speed/helper                                           | Cấu hình + dữ liệu bán theo SKU/ngày/shop; không nhầm tốc độ bán với danh mục thuần                                                                       |
| Activity logger/JSONL/Activity Stats/beacon                           | Ghi file là writer; thống kê có nguồn version/refresh riêng, không cache event gửi đi                                                                     |
| Zalo bill/ZNS, VietinBank check/transactions, QR confirm, tax lookup  | Tách cache tra cứu khỏi token, dedupe, xác nhận tiền và tác dụng phụ gửi thông báo                                                                        |
| Layout, payment-history modal, pos-user và template report            | Chuyển SQL/get_users/option có I/O sang presenter qua framework contract; view chỉ nhận DTO đã materialize, không gọi helper có thể query                 |
| `includes/class-tgs-pos-sync-integration.php`                         | File có writer cancel, nhưng lời gọi `init()` cuối file đã comment và ghi deprecated. Ghi nhận legacy; không dựa vào listener này để bảo đảm invalidation |
| `includes/class-tgs-pos-sale-code.php`                                | Giữ cập nhật cache `options` cần cho bộ đếm WordPress; đánh dấu hạ tầng cấp mã, không thay bằng remember                                                  |

Không lấy tên AJAX làm nguồn duy nhất xác định mutation. Trong 180 vị trí đăng ký còn có `Activity_Hook` và action động stock-max; khi lập coverage phải resolve callback và các nhánh thực thi, tránh đếm listener log thành endpoint CRUD mới.

### 9.3. Nguồn tham chiếu trực tiếp trong plugin

- [Bootstrap POS](../bizgpt-pos.php) và [bộ nạp module](../include/class-tmdpos-init.php).
- [Sản phẩm global](../functions/class-tgs-pos-global-products.php), [bảng giá](../functions/class-tgs-pos-price-list.php), [tồn runtime](../includes/class-tgs-pos-realtime-inventory.php).
- [Ghi đơn](../functions/class-tgs-pos-order-handler.php), [AJAX đơn](../functions/ajax/class-tgs-pos-ajax-order.php), [hoàn](../functions/class-tgs-pos-return-service.php), [đổi trả](../functions/class-tgs-pos-exchange-return-service.php).
- [Chuyển nội bộ](../functions/class-tgs-pos-internal-transfer-service.php), [đồng bộ chuyển kho](../functions/class-tgs-pos-transfer-sync.php), [đẩy HTsoft](../functions/class-tgs-pos-htsoft-invoice-push.php).
- [Quỹ tiền mặt](../functions/class-tgs-pos-cash-fund-service.php), [money voucher](../functions/class-tgs-pos-money-transfer-service.php), [chuyển quỹ HTsoft](../functions/class-tgs-pos-cash-transfer-service.php).
- [Danh bạ và lịch sử toàn hệ thống](../functions/ajax/class-tgs-pos-ajax-global-customer.php), [resolve khách HTsoft](../functions/class-tgs-pos-htsoft-customer-sync.php).
- [Phiếu tồn max mới](../includes/stock-max/class-tgs-pos-stock-max-new-repository.php), [phiếu tồn max SKU có sẵn](../includes/stock-max/class-tgs-pos-stock-max-repository.php).
- Tài liệu đối chiếu: [luồng sản phẩm global](global-product-flow.md), [giá và ĐVT](GIA_VA_DON_VI_TINH.md), [phiếu nội bộ](phieu-noi-bo.md), [đồng bộ nội bộ HTsoft](DONG_BO_CHUYEN_KHO_NOI_BO_HTSOFT.md), [schema mô tả cũ](DATABASE_ANALYSIS.md).
- Công cụ đo đã đọc: [Query Monitor bootstrap](../../query-monitor/query-monitor.php), [mô tả chức năng](../../query-monitor/readme.txt), [DB query collector](../../query-monitor/collectors/db_queries.php), [object-cache collector](../../query-monitor/collectors/cache.php).
- Tài liệu tham khảo đã đọc: [cache](../../rules/PHASE-0-RULE-CACHE.md), [metadata cache](../../rules/PHASE-0-RULE-METADATA-CACHE.md), [performance loader](../../rules/PHASE-0-RULE-PERFORMANCE-LOADER.md), [safe loader](../../rules/PHASE-0-RULE-SAFE-LOADER.md), [scope symmetry](../../rules/PHASE-0-RULE-SCOPE-SYMMETRY.md), [multisite/multishard](../../rules/PHASE-0-RULE-MULTISITE-MULTISHARD-DB.md), [central registry](../../rules/PHASE-0-RULE-CENTRAL-REGISTRY.md), [data storage](../../rules/PHASE-0-RULE-DATA-STORAGE-DECISION-GATE.md), [design audit](../../rules/PHASE-0-RULE-DESIGN-AUDIT.md) và [error UX](../../rules/PHASE-0-RULE-ERROR-UX.md). Các implementation và quy tắc đặt tên trong những file này không được kế thừa vào POS.
- Chỉ mục đã đọc để hiểu bối cảnh nguồn tham khảo: [PHASE-0-CANON](../../rules/PHASE-0-CANON.md) và [PHASE-0-RULES](../../rules/PHASE-0-RULES.md). Chúng không xác lập precedence đối với kiến trúc TGS POS.

## 10. Lộ trình triển khai sau khi tài liệu được duyệt

| Giai đoạn                          | Công việc                                                                                                                                                                                    | Kết quả và điều kiện hoàn thành                                                                                                                            |
| ---------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 0. Chốt inventory và baseline      | Từ mục 9 lập bảng từng operation/callback/writer; đối chiếu quét tĩnh, registry coverage và Query Monitor; xác nhận single-site/multisite, database identity và object-cache backend thực tế | Có Redis method inventory mục 11.2.4 với owner, CRUD, scope, policy, transaction, dependency, budget và số đo; chỉ rõ operation chưa khả thi dưới 10 query |
| 1. Framework contract và lõi POS   | Các `TGS_POS_*_Contract`, helper/cache core của POS, context, registry, fresh bypass, mutation, query meter, render guard, class cache declaration và architecture tests                     | Loader/context gate đạt; required checks bắt được fixture vi phạm; chưa tuyên bố đạt ngân sách cho module chưa migrate                                     |
| 2. Danh mục                        | Sản phẩm/giá/category/policy, khách local/global, nhân viên, các danh mục tham chiếu; adapter NCC theo nguồn được xác nhận                                                                   | Toàn bộ đường đọc cùng helper; chưa có CRUD NCC thì registry ghi rõ chưa có writer, không dựng endpoint giả                                                |
| 3. Phiếu bán và tiền               | Order/receipt/return/exchange/promo split/return payment/HTsoft reconcile                                                                                                                    | Invalidation ở service và chỗ ghi trực tiếp; partial success đúng; dashboard legacy bridge                                                                 |
| 4. Kho và liên chi nhánh           | Internal transfer/sync, PO, adjustment export, fake stock/recon, stock-max                                                                                                                   | Bao đủ nguồn/đích, cha/con, apply nhiều shop, dry-run, batch và xóa mềm                                                                                    |
| 5. Sổ, báo cáo, cấu hình và render | Cash fund/money voucher/cash transfer, mọi report/export, presenter/DTO cho template, log/config/permission/migration                                                                        | Không còn đường I/O ngoài contract; đo render 0 query và coverage toàn plugin                                                                              |
| 6. Hợp nhất shared và browser      | Migrate object/transient hiện có; triển khai version/recovery theo mục 8; adapter JS                                                                                                         | Không còn hai nguồn cache độc lập cho cùng dữ liệu; request cũ không đè bản mới; scope browser đúng                                                        |
| 7. Đo tải và rollout               | So sánh baseline, đo budget từng request/scenario, kiểm thử contract, pilot shop rồi mở rộng                                                                                                 | Đúng dữ liệu, render 0 query, backend tối đa 9 trong phạm vi nghiệm thu; còn scenario vượt ngưỡng thì chưa đạt, không đổi ngưỡng bằng cấu hình             |

Không tuyên bố hoàn thành “toàn bộ CRUD” sau giai đoạn bán hàng. Chỉ đạt khi inventory toàn plugin có policy/read mapping và mutation mapping cho tất cả đường còn hoạt động; legacy được xác nhận không chạy hoặc có adapter chuyển tiếp rõ ràng.

### 10.1. Chuyển đổi không tạo hai cache song song

1. Một operation chỉ có một owner cache. Adapter hàm cũ chuyển tiếp về helper, không đọc/ghi thêm static/transient cũ ngoài helper.
2. Đổi cache schema namespace khi chuyển; entry cũ có thể tự hết TTL hoặc dọn đúng namespace. Không flush cache WordPress toàn cục.
3. Trong thời gian chưa phủ đủ invalidation của một miền, tắt shared của miền đó hoặc giữ fresh. Không kéo dài TTL để che query nặng.
4. Feature flag bật theo domain/shop để pilot, nhưng mọi writer vẫn phải đi qua mutation contract khi read-cache tắt.
5. Tắt helper/shared phải trả được dữ liệu đúng từ nguồn. Bật lại phải dùng generation mới hoặc version đã được cập nhật trong thời gian tắt, tránh hồi sinh cache cũ.
6. Nếu giữ tương thích dashboard version cũ, version đó phải được cập nhật từ invalidator chung, không tiếp tục có danh sách writer riêng trong AJAX.

### 10.2. Cách bảo đảm “100% CRUD” khi review

- Registry chưa nhận diện group/scope phải báo lỗi rõ trong phát triển; không âm thầm đưa vào một cache chung thiếu scope.
- Rà tự động các lời gọi cache thô và static dữ liệu còn ngoài adapter; allowlist chỉ cho phần hạ tầng đã giải thích như WordPress option cache/counter/token.
- Rà các `$wpdb` write, SQL DML, option/usermeta, gọi nguồn ngoài và file writer; đối chiếu từng vị trí với mutation owner. Quét chuỗi chỉ là hỗ trợ, review thân hàm vẫn bắt buộc.
- SQL đọc trực tiếp trong repository/loader vẫn hợp lệ. SQL đọc bị cấm là đường bỏ qua hợp đồng policy/registry đã thống nhất, không phải mọi câu SELECT.
- Không chặn bằng SQL interceptor rồi đoán loại phiếu từ chuỗi SQL. Tầng nghiệp vụ biết quan hệ và trạng thái mới là nơi khai báo chính xác.
- Hook đã có như `tgs_after_order_create`, `tgs_pos_return_committed` có thể làm bridge; invalidation cốt lõi phải được gọi tại owner của commit, trước listener đọc lại và không phụ thuộc listener tùy chọn.

## 11. Kế hoạch kiểm chứng và nghiệm thu

### 11.1. Kiểm thử đúng dữ liệu

| Kịch bản                                                       | Điều kiện đạt                                                                         |
| -------------------------------------------------------------- | ------------------------------------------------------------------------------------- |
| Đọc hai lần cùng request, cùng query/context                   | Loader chạy một lần với runtime policy                                                |
| Cùng ID/SKU nhưng khác blog, bảng giá, nguồn tồn hoặc quyền    | Không dùng nhầm entry                                                                 |
| Read → update/create/delete → read trong một request           | Lần đọc sau phản ánh dữ liệu mới, gồm cả cache rỗng và list/count                     |
| Ghi rồi rollback; đọc lại                                      | Không thấy dữ liệu chưa commit, không giữ cache đọc từ transaction đã rollback        |
| Transaction và autocommit nhiều bước                           | Chỉ công bố phần đã ghi; ghi thất bại không làm mất invalidation phần trước đã commit |
| Hai request writer đồng thời; reader tính chậm                 | Generation không mất cập nhật, reader cũ không repopulate key thế hệ mới              |
| Process/cache backend lỗi ngay sau commit                      | Có recovery/bypass bảo vệ reader khác; nghiệp vụ đã commit không bị báo như chưa ghi  |
| Bán bình thường, bán 0đ, bill Z, chuyển dòng giữa bill         | Đúng detail của mọi phiếu liên quan, stock/report/payment state                       |
| Hoàn một phần/toàn phần, chi hoàn, đổi trả bán thay thế lỗi    | Quantity returnable/tồn/tiền và metadata đều theo phần thành công thực tế             |
| Thu nhiều lần, split phương thức, đổi cash sang bank           | Lịch sử thu, còn nợ, sổ quỹ và report cập nhật đồng nhất                              |
| Chuyển A → B: duyệt/hủy/bỏ duyệt/restore/nhận                  | Cache A, B, transit, lots và tổng hợp đều cập nhật; C không bị xóa vô cớ              |
| Đổi shop đối tác, customer, SKU hoặc ngày phiếu                | Bucket/entity trước và sau đều được invalidation                                      |
| PO create/update/delete-all/resync, apply max nhiều shop       | Đúng nhóm intent, không nhầm phiếu; mọi shop được áp dụng nhận version mới            |
| Sửa entry quỹ/phiếu lịch sử                                    | Số dư ngày sau và báo cáo khoảng ngày có opening balance đúng                         |
| Sync dry-run, no-op, batch giữa chừng lỗi                      | Dry-run không bump; phần đã ghi trong batch được invalidation                         |
| Danh mục ngoài POS đổi, aggregate lịch sử cập nhật trễ         | Cache tuân source version; không tuyên bố fresh chỉ vì vừa xóa cache                  |
| Đổi quyền hoặc tài khoản, switch blog                          | Không đọc response thuộc phạm vi trước đó; quyền ghi được kiểm tra mới                |
| Cache backend vắng mặt; single-site và multisite               | Runtime/fresh hoạt động, không yêu cầu Redis                                          |
| Browser hai tab, hai máy, chuyển shop, response đến sai thứ tự | Không phục hồi bản cũ; giỏ/draft được giữ; payload đúng scope                         |
| Migration/backfill rồi đọc trong cùng tiến trình               | Schema cache và dữ liệu dẫn xuất tương ứng được làm mới                               |

### 11.2. Đo hiệu năng

Đo các đường nóng: tải danh mục, tìm SKU/barcode, load chi tiết đơn, dashboard, stock report, duyệt chuyển kho, chốt bán/hoàn và báo cáo thu tiền. Ghi số query, thời gian loader, thời gian response p50/p95, memory, cache hit/miss/bypass, số group bị invalidation trên mỗi mutation và số lần gọi HTsoft.

So sánh cùng tập dữ liệu và cùng cấu hình nguồn khi bật/tắt cache; kết quả nghiệp vụ phải giống nhau. Mục tiêu giảm truy vấn lặp được chốt sau baseline, không đặt tỷ lệ tăng tốc thiếu số đo. Không lấy hit rate cao làm thành công nếu trả sai tồn/tiền/quyền.

### 11.2.1. Hợp đồng ngân sách: backend tối đa 9 query

**Dưới 10 là 0–9, không phải 10.** Áp dụng cả read và write, cache lạnh/cache miss, nóng/hit, fresh, sau invalidation và cache backend lỗi. `fresh` không phải ngoại lệ ngân sách. Đúng dữ liệu vẫn là điều kiện bắt buộc; không bỏ kiểm tra tiền, tồn, quyền hoặc rollback để làm đẹp số query.

Phạm vi đo phải được công bố trước khi nghiệm thu:

| Chỉ số            | Định nghĩa                                                                                                                               | Quy tắc                                                                                                          |
| ----------------- | ---------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------- |
| `Q_request_total` | Tổng câu lệnh SQL thực sự thực thi trong một request backend từ bootstrap đến hết công việc đồng bộ/shutdown, trên mọi kết nối được dùng | Chỉ được tuyên bố nguyên văn “backend dưới 10 query” khi tổng này ≤ 9; không âm thầm loại WordPress/plugin ngoài |
| `Q_pos`           | Phần SQL quy thuộc POS trong request, gồm loader, ghi, option/transient/version, khóa, schema, integration mà POS kích hoạt              | Dùng phân tích và tối ưu; `Q_pos ≤ 9` không chứng minh tổng request ≤ 9                                          |
| `Q_render`        | Query trực tiếp hoặc gián tiếp trong tầng render, bao cả partial/callback                                                                | Bằng 0 theo cách hiểu frontend tạm dùng                                                                          |
| `Q_operation`     | Tổng SQL của một nghiệp vụ cùng correlation ID, gồm các bước lồng nhau và job tiếp nối nếu có                                            | Báo cáo cùng số request/job; không chia nghiệp vụ thành nhiều request để che số query                            |
| External SQL/API  | SQL qua connector đếm riêng theo nguồn và cộng vào SQL total khi quan sát được; HTTP round-trip đếm riêng                                | Không gọi API ngoài rồi coi toàn bộ I/O bằng 0. SQL nội bộ hệ ngoài không quan sát được phải ghi rõ là chưa đo   |

Quy tắc đếm SQL: gồm SELECT, INSERT/UPDATE/DELETE, schema/metadata, câu lệnh khóa, transaction control (BEGIN/COMMIT/ROLLBACK) và retry thực sự gửi đi. Một bulk insert là một statement; gói nhiều statement trong một round-trip không biến chúng thành một query. Với stored procedure phải công bố số lần gọi và giới hạn quan sát phía server, không dùng procedure để che khối lượng xử lý. Cache hit RAM/object-cache không phát SQL thì tính 0 SQL; transient rơi xuống DB hoặc đọc/ghi version có SQL vẫn phải tính.

`$wpdb->num_queries` chỉ phản ánh các query đi qua đối tượng đó; không đủ để chứng minh tổng trên connector khác. Instrumentation cần bao mọi DB adapter và ghi rõ độ phủ; không ghi payload/SĐT/token vào trace. Query được đếm một lần trong total dù có thể gắn nhiều nhãn owner/phase.

Khảo sát lần này chỉ nằm trong POS nên chưa thể xác nhận ngân sách tổng request WordPress. Nếu chỉ nghiệm thu `Q_pos`, đó là phạm vi hẹp hơn cần được chốt rõ; tuyệt đối không dùng kết quả ấy để báo toàn backend đã dưới 10.

### 11.2.2. Vì sao cache chưa đủ và công việc cần thêm

- `create_export_ledger()` hiện insert ledger item trong vòng lặp từng sản phẩm. Đơn có 10 dòng thực sự đi qua vòng ghi đã cần 10 insert item, chưa tính header/meta/thu/transaction. Cache đọc không giảm các insert này.
- Luồng bán tạo nhiều header/meta/receipt/export và có reconcile sau đó; hoàn/đổi trả/chuyển nhiều shop cũng có nhiều bước ghi. Chưa thể khẳng định các luồng này đạt tổng ≤ 9 chỉ bằng thay cache.
- Schema checks, options, cấp mã, quyền, version cache và hook hậu commit đều có thể góp query. Đọc generation riêng từng tag có thể làm chính helper vượt ngân sách.
- Cache lạnh không có dữ liệu để tái sử dụng. Cần batch/prime theo tập SKU/ID, gom read model, loại N+1 và tối ưu số lượt ghi; không chỉ tăng TTL hoặc preload toàn bộ dữ liệu.
- Bulk insert/update phải giữ mapping ID, liên kết phiếu, tính đúng tiền/tồn, hooks, idempotency và ranh giới transaction. Không giả định ID liên tiếp khi insert hàng loạt; đây là thiết kế nghiệp vụ cần kiểm thử riêng khi triển khai.
- Các schema migration/backfill đang chạy khi mở POS cần được đánh giá để đưa ra khỏi đường request tương tác nếu muốn bảo đảm ngân sách cold start. Công việc nền vẫn phải được đếm và báo cáo riêng, không biến thành chi phí “mất dấu”.

Nếu một operation không thể đạt ≤ 9 trong kiến trúc hiện tại, ghi rõ **chưa đạt**, nguyên nhân và phương án thay đổi read/write model. Không tự nới trần, miễn trừ writer, loại cold-cache khỏi test hoặc cắt transaction đang ghi khi đếm tới query thứ 10. Budget guard chủ yếu chặn hồi quy trong CI; việc từ chối đầu vào/điều tiết tải ở runtime phải được quyết định trước side effect theo quy tắc nghiệp vụ.

### 11.2.3. Bộ bằng chứng nghiệm thu query và contract

1. Mỗi operation có trace và bảng: số query tổng/POS/render/nguồn ngoài, cache state, số item, số shop, phần transaction/hooks/version, payload size, thời gian và kết quả nghiệp vụ.
2. Chạy dữ liệu một dòng, nhiều dòng và mức tối đa đầu vào được hỗ trợ; nhiều receipt, bill Z, hoàn từng phần, cross-shop và báo cáo nhiều shop. Không chỉ chọn mẫu một sản phẩm để vượt qua test.
3. Chạy cold, warm, fresh, sau invalidation, cache disabled/backend lỗi, phiên đăng nhập/quyền mới và request đồng thời. Assertion ngân sách áp dụng từng scenario, không dùng trung bình để bù trường hợp vượt ngưỡng.
4. Render mọi template/layout/partial được sử dụng với DTO đầy đủ; query delta phải bằng 0. Cố tình đưa một loader gián tiếp vào fixture phải làm render guard phát hiện.
5. Kiểm tra cơ chế cưỡng chế bằng các vi phạm mẫu: class mới gọi `$wpdb` ngoài repository, tự tạo transient, helper có lazy query trong view, operation chưa đăng ký, service con reset budget. Mỗi trường hợp phải khiến architecture/contract gate thất bại.
6. Đo SQL total từ bootstrap bằng môi trường đã instrument, kể cả phần trước POS load; benchmark chỉ bắt đầu tại service không đủ chứng minh `Q_request_total`.
7. Công bố ma trận coverage: tổng operation hoạt động, số đã migrate, số đạt budget, số chưa đo/chưa đạt và legacy còn lại. Coverage không được báo 100% khi còn mục chưa rõ.

### 11.2.4. Quy trình Query Monitor và danh mục method ứng viên Redis

Câu nhắn “đọc plugin, xong save as toàn bộ method cần tối ưu Redis; đa số tối ưu trước cái SELECT” được chuyển thành yêu cầu bàn giao cụ thể như sau:

1. Chạy từng scenario nghiệp vụ đã định nghĩa, với cache lạnh, cache nóng và ngay sau invalidation.
2. Trong Query Monitor, lọc component `TGS - POS Bán hàng`/`tgs_pos` và loại `SELECT`; xem thêm Duplicate Queries, Queries by Caller, Queries by Component và tổng thời gian.
3. Lưu raw evidence cho từng request nếu kênh hỗ trợ; nếu không, xuất/chuyển kết quả sang manifest có cấu trúc. Không chỉ chụp ảnh hoặc chép tên method.
4. Chuẩn hóa call stack về **method sở hữu read operation**. Method controller chỉ điều phối không được coi là owner khi query thật nằm ở service/repository.
5. Gộp cùng method + query fingerprint + scope + scenario; ghi số lần gọi, tổng/p95 thời gian, số dòng, cache state và query trùng.
6. Phân loại từng method: `redis_candidate`, `runtime_only`, `batch_or_sql_first`, `fresh_never_cache`, `write_not_solved_by_redis`, `unknown_needs_owner`.
7. Với `redis_candidate`, thiết kế group/key/scope/TTL/dependency/invalidation/negative-cache/size trước khi giao AI viết code. Thiếu một trong các trường này thì chưa đủ điều kiện triển khai Redis.
8. Sau khi triển khai qua framework contract, chạy lại đúng scenario và lưu số trước/sau. Kết quả phải đồng thời đúng dữ liệu, giảm SELECT và không vượt budget; hit rate cao một mình không đủ nghiệm thu.

Manifest bắt buộc, dự kiến lưu tại `docs/cache-audit/redis-method-inventory.csv` và bản đọc cho người review `docs/cache-audit/REDIS_METHOD_INVENTORY.md` khi có dữ liệu runtime. Mỗi dòng tối thiểu gồm:

| Cột                                      | Nội dung                                                            |
| ---------------------------------------- | ------------------------------------------------------------------- |
| Scenario/request/action                  | Màn hình hoặc AJAX/REST/cron nào kích hoạt method                   |
| Owner class/method/file:line             | Method sở hữu query/read model, không chỉ frame ngoài cùng          |
| Query fingerprint/type/tables            | SQL đã loại literal nhạy cảm, loại query và bảng đọc                |
| Count, total time, p95, rows/result size | Bằng chứng ưu tiên tối ưu và nguy cơ payload lớn                    |
| Duplicate/N+1                            | Trùng nguyên SQL hay cùng mẫu chạy theo item                        |
| Scope/dependencies                       | Network/blog/user/source, group và dữ liệu dẫn xuất                 |
| Decision/reason                          | Redis/runtime/batch/fresh/write/unknown và lý do                    |
| Key/TTL/invalidation                     | Thiết kế cache contract; không để AI tự đoán từ SQL                 |
| Cold/warm/after-write queries            | Số đo trước và sau triển khai                                       |
| Correctness/PII risk                     | Tiền, tồn, quyền, dữ liệu khách, khả năng cache sai scope           |
| Owner/status/evidence                    | Người/module chịu trách nhiệm, trạng thái migrate và tệp bằng chứng |

Không diễn giải “toàn bộ method cần tối ưu Redis” thành “đưa mọi SELECT vào Redis”. Quy tắc quyết định:

| Dấu hiệu quan sát                                                                           | Hành động ưu tiên                                                                   |
| ------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------- |
| Cùng SELECT lặp lại trong một request                                                       | Runtime memoization hoặc batch/prime trước; Redis chưa chắc cần                     |
| Cùng dữ liệu ổn định lặp giữa nhiều request/shop, payload có giới hạn và có invalidation rõ | Ứng viên shared Redis qua framework contract                                        |
| N+1 theo SKU/person/ledger ID                                                               | Batch SQL/`WHERE IN`/preload trước; chỉ cache sau khi query shape đã tốt            |
| SELECT chậm nhưng mỗi query gần như duy nhất                                                | Index/query plan/read model/pagination trước; Redis dễ tạo nhiều key ít hit         |
| Dữ liệu quyết định tồn, tiền, quyền, idempotency hoặc trạng thái ngay trước ghi             | `fresh_never_cache` hoặc cache chỉ cho hiển thị, vẫn đọc nguồn khi commit           |
| Query schema như `SHOW TABLES/COLUMNS`                                                      | Runtime memoization; shared chỉ khi gắn schema version và thật sự cần               |
| INSERT/UPDATE/DELETE nhiều dòng                                                             | Tối ưu batch/transaction/write model; Redis không làm giảm số câu ghi               |
| Payload quá lớn hoặc search tổ hợp tự do                                                    | Giới hạn/pagination/index/search service; tránh cache bùng nổ cardinality           |
| Dữ liệu chứa khách hàng/quyền                                                               | Key theo scope, payload tối thiểu, không ghi PII vào key/log; cân nhắc không shared |

**Lưu ý về `SELECT 1`:** trong POS có thể dùng `SELECT 1 FROM <table đã biết> ... LIMIT 1` để kiểm tra một dòng tồn tại, nhưng câu này không thay thế tổng quát cho việc kiểm tra table/column tồn tại; table thiếu sẽ làm query lỗi. Vì vậy không đổi hàng loạt `SHOW TABLES/COLUMNS` sang `SELECT 1` chỉ bằng search/replace. Trước hết phải xác định mục tiêu check, identifier allowlist, error path và cache metadata; sau đó benchmark cùng scenario bằng Query Monitor. Con số “giảm khoảng 10 lần” chỉ được ghi khi có số đo trước/sau trên môi trường POS, không xem là mặc định của framework.

Danh sách ứng viên ban đầu từ quét tĩnh POS, **chưa phải danh sách đầy đủ hoặc quyết định bật Redis**:

| Họ method/read model                                                                                                             | Phân loại ban đầu                                                            | Điều Query Monitor cần xác nhận                                     |
| -------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------- | ------------------------------------------------------------------- |
| `TGS_POS_Global_Products::search_rows`, `get_all_products`, các lookup global product                                            | Redis candidate sau khi tách giá/tồn/policy và có source invalidation        | Tần suất, payload, caller trùng, scope blog/policy                  |
| `TGS_POS_Price_List::current_id`, `configs_for_skus`, `structure_for_skus`, `pricing_for_skus`, `base_units_for_skus`            | Runtime + Redis candidate theo price-list/blog/SKU                           | N+1 hiện tại, kích thước tập SKU, event thay bảng giá               |
| `TGS_POS_Material_Policy::get_allowed_retail_skus`, `get_effective_material_settings`, `load_hierarchy`, `htsoft_flags_for_skus` | Runtime/shared candidate nếu version chính sách đáng tin                     | Scope chain và số lần gọi trên search/promotion                     |
| `TGS_POS_Ajax_Global_Customer::search_local_customers`, `count_orders_by_person`, `read_wallet_balances`                         | Batch SQL trước; shared rất thận trọng                                       | PII, quyền, cardinality query và freshness lịch sử/ví               |
| `TGS_POS_Realtime_Inventory::get_all_inventory/get_inventory_for_skus` và stock source HTsoft                                    | Cache hiển thị ngắn; fresh khi quyết định ghi                                | Số lần gọi, SKU batch, source thật, stale tolerance                 |
| Dashboard/list/detail trong `TGS_POS_Ajax_Order`                                                                                 | Read-model + shared candidate cho thống kê; detail/list theo version phù hợp | Method/caller nào chiếm SELECT, query trùng, filter cardinality     |
| `TGS_POS_Ajax_Product::get_idle_stock_products/get_best_selling_products_by_category`                                            | Shared candidate đã có transient, cần đưa về contract                        | Hit/miss, period/category keys, invalidation bán/tồn                |
| `TGS_POS_Stock_Report_Service::get_rows`, `product_info`, `strategic_groups`, `min_max`, `in_transit`                            | Batch/read-model trước, sau đó cache từng dependency                         | Query count cold, payload, source tồn và tập SKU                    |
| Site/hierarchy helpers của stock-max                                                                                             | Runtime/shared candidate                                                     | Tần suất cross-shop và event đổi cây/site code                      |
| `table_exists`, column checks và static schema caches rải rác                                                                    | Runtime-only mặc định                                                        | Query trùng trong request; schema migration path                    |
| Sale-code reservation, payment check, returnable quantity, permission/lock checks                                                | Fresh/không Redis cho quyết định nghiệp vụ                                   | Query Monitor dùng để giảm N+1/index, không biến thành cached truth |
| Các vòng insert item/receipt/transfer/stock-max                                                                                  | Write không được Redis giải quyết                                            | Query count để thiết kế bulk write/transaction riêng                |

Chỉ sau khi chạy đủ ma trận scenario mới được gọi manifest là “toàn bộ method”. Quét tĩnh tìm được code có khả năng query; Query Monitor tìm được code thực sự chạy trong scenario; coverage registry xác nhận scenario/entry point nào chưa được chạy. Ba nguồn phải đối chiếu với nhau.

### 11.3. Checklist hoàn thành toàn bộ dự án

- [ ] Hai nhóm Global/Documents và mọi scope được tài liệu hóa trong registry.
- [ ] TGS POS có đúng một cache implementation và một metadata helper dùng chung; module nghiệp vụ không tạo cache engine riêng.
- [ ] Cache implementation nằm trong framework nội bộ POS, được bind qua `TGS_POS_*` contract chung; class/function mới không có đường I/O riêng ngoài chuẩn.
- [ ] Mọi Manager/Reader có khai báo cache khớp operation registry; mọi `fresh` read có reason/metric; mọi writer invalidate sau commit đúng group và related group.
- [ ] Architecture tests, contract tests, render guard và budget gate là required checks; đã thử vi phạm mẫu để xác nhận các gate bắt được lỗi.
- [ ] Frontend/template render phát sinh 0 query trực tiếp lẫn gián tiếp, kể cả cache lạnh; frontend API semantics đã được xác nhận.
- [ ] Mọi scenario backend thuộc phạm vi nghiệm thu đạt tối đa 9 query, có trace cold/warm/fresh/write/failure; công bố rõ tổng request và phần POS.
- [ ] Query Monitor evidence và `redis-method-inventory` đã bao phủ mọi scenario/entry point; mỗi method có quyết định Redis/runtime/batch/fresh/write cùng lý do và thiết kế invalidation.
- [ ] 100% đường đọc đang hoạt động có policy; fresh có lý do rõ ràng.
- [ ] 100% writer trong POS có mutation owner, kể cả SQL trực tiếp, sync, callback, option/usermeta, file và migration.
- [ ] Danh mục khách/NCC/sản phẩm/nhân viên có adapter hoặc ghi rõ nguồn/operation chưa tồn tại; không dùng thiếu nguồn làm lý do cho cache không hợp lệ.
- [ ] Mỗi loại phiếu có mapping invalidation gốc và dependency, bao gồm nguồn/đích, cha/con và bucket cũ/mới.
- [ ] Có kiểm thử rollback, partial success, concurrency, multi-blog và cache failure.
- [ ] Có probe cross-blog/routed-database chống collision và filter/storage scope mismatch; client standalone xử lý `not_applicable` đúng, không fatal.
- [ ] Metadata cache chứng minh true/false hit, TTL hữu hạn, key blog/database và invalidate sau DDL; hot path không còn metadata query trực tiếp/schema repair.
- [ ] Loader chứng minh đúng surface, không DB/Redis/schema call ở file scope, optional artifact thiếu trả degraded thay vì fatal và source/deployed entrypoint có parity.
- [ ] Không còn cache dữ liệu nghiệp vụ độc lập ngoài helper/adapter được phép.
- [ ] Không xóa giỏ, trạng thái duyệt, khóa, token, bộ đếm hoặc dedupe khi invalidation dữ liệu đọc.
- [ ] Nguồn ngoài POS có hợp đồng freshness rõ; group chưa đủ điều kiện shared giữ runtime/fresh.
- [ ] Tắt cache vẫn chạy đúng; bật lại không khôi phục entry cũ.
- [ ] Có baseline và kết quả kiểm thử pilot trước khi mở rộng.

## 12. Các điểm cần chốt ở bước triển khai

1. **Mức triển khai đầu:** thống nhất runtime bắt buộc và kế hoạch gom cache liên request/browser; không đặt kỳ vọng runtime PHP tự cập nhật toàn bộ thiết bị.
2. **Nguồn NCC:** xác nhận repository/chủ sở hữu và event nguồn trước khi bật group NCC liên request. Tài liệu POS cũ có bảng NCC nhưng code POS chưa cung cấp đầy đủ CRUD tương ứng.
3. **Integration ngoài POS:** chỉ khảo sát plugin sở hữu dữ liệu khi có phạm vi công việc tiếp theo; chốt hook/version nguồn, không suy đoán từ tên class.
4. **Hạ tầng version và phục hồi:** chọn lưu version cùng transaction hoặc outbox/retry/bypass phù hợp môi trường; xác minh cache backend thực tế.
5. **Độ trễ được phép theo màn:** tồn hiển thị, dashboard, top bán và activity có thể khác nhau; quyết định tiền/tồn/quyền lúc ghi luôn có kiểm tra cuối.
6. **Writer legacy và đường nạp:** xác minh AJAX customer trùng đăng ký, sync integration đã deprecated và các nhánh UI/service worker trước khi loại bỏ.
7. **Ngân sách query và frontend:** xác nhận frontend 0 SQL tại tầng render hay 0 API/toàn request; giữ riêng số tổng request WordPress và số POS. Chưa có số đo, không xác nhận đã đạt backend dưới 10.
8. **Framework contract:** chốt API/version của `TGS_POS_Cache_Contract`, metadata helper, binding/gateway, descriptor operation, instrumentation và required checks. Có class cache chung nhưng thiếu các cổng này chưa đáp ứng yêu cầu 100% code hiện tại/tương lai.
9. **Owner framework:** helper/cache core nằm trong TGS POS và có một owner rõ ràng. Nếu thiếu API generation/tag/transaction thì mở rộng contract POS, không tạo helper thứ hai trong module nghiệp vụ.
10. **Môi trường dữ liệu:** xác nhận site POS là single-site, multisite một database hay có router/shard thật; kết quả quyết định dimension cache/probe. Không dựng dependency theo mô hình của folder `rules/`.
11. **Mức tham khảo:** chỉ lấy nguyên tắc kỹ thuật đã được đánh giá phù hợp; không áp namespace, class, hook, tier, checklist hoặc rule domain của hệ thống khác vào POS.

Phạm vi bàn giao của đợt hiện tại là tài liệu này: kết quả quét POS, kiến trúc đề xuất, taxonomy hai nhóm, ma trận invalidation, bản đồ CRUD và kế hoạch triển khai/kiểm chứng. Chưa tạo helper, thay đổi source code, sửa database hoặc bật cache mới.

## 13. Trạng thái triển khai (cập nhật 29/09/2026)

> Đọc mục này trước khi viết code cache mới. Các mục 1–12 phía trên là thiết kế đích; mục này nói **cái gì đã chạy thật**, **chỗ nào code khác plan và vì sao**, **việc còn lại**.

### 13.1. Tóm tắt

| Giai đoạn (mục 10)          | Trạng thái                                                                                                                                                                                           |
| --------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 0. Inventory + baseline     | Một phần — đo baseline M01 (trang `/pos/`) và M02 (giá/ĐVT); chưa có `redis-method-inventory.csv`                                                                                                    |
| 1. Framework lõi            | **Xong phần lõi cache** (remember/batch/version/scope/metadata/profiler). Chưa có contract/registry theo operation + kiểm tra tự động                                                                |
| 2. Danh mục                 | **Một phần**: sản phẩm, giá/ĐVT, site/chi nhánh, nhân viên, HTTT/ngân hàng, bản đối chiếu. Khách hàng, NCC: đã có group + bên ghi, chưa có reader dùng; chính sách (`global.policy`): mới khai group |
| 3–5. Phiếu, kho, sổ/báo cáo | **Chưa làm** — mọi group `documents.*` chưa cache shared                                                                                                                                             |
| 6. Browser adapter          | Chưa làm                                                                                                                                                                                             |
| 7. Đo tải + rollout         | Đang đẩy lên server thật (Redis Object Cache 3.0.0, xem [MOI_TRUONG_REDIS_CACHE.md](MOI_TRUONG_REDIS_CACHE.md))                                                                                      |

Số đo: trang `/pos/` cache nóng **12 → 1 query** (còn lại `current_sale_seq`, cố ý đọc mới); gói giá 117 → 0 query khi nóng. Cache lạnh ~8–10 query. Chi tiết: `tgs_cache/docs/bao-cao/01-pos-ban-hang/`, `tgs_cache/docs/bao-cao/02-gia-va-dvt/`.

### 13.2. Quyết định lệch so với plan — đọc kỹ

**(a) Lõi cache là plugin riêng `tgs_cache`, không nằm trong `tgs_pos/includes/framework/`** (khác mục 0.3.1, 5.1, 12.9).

- Lý do: bên GHI dữ liệu danh mục nằm ở plugin khác (`tgs_htsoft_pull`, `tgs_htsoft_danhmuc`, `tgs_htsoft_stock_converter`, `tgs_shop_management`, `tgs_htsoft_reconciliation`, `tgs-multisite-hierarchy`…). Để lõi trong POS thì các plugin đó phải phụ thuộc POS.
- Trong POS chỉ gọi qua adapter **`TGS_POS_Cache`** (`includes/cache/class-tgs-pos-cache.php`) — giữ tinh thần "module POS chỉ gọi contract của POS". `tgs_cache` tắt → adapter tự lùi về đọc DB (runtime trong request), không fatal.
- Plugin khác **không** gọi class `TGS_Cache` trực tiếp để báo ghi — chỉ `do_action('tgs_cache_table_changed', '<tên bảng không prefix>')`, nên `tgs_cache` tắt thì không lỗi.

**(b) Tên group** dùng đúng taxonomy mục 4 (`global.*`, `documents.*`). Thêm 3 group không có trong plan:

- `global.pricing` — gói giá đã tính theo ĐVT từng mã (dẫn xuất từ `global.product` + `global.price`, cascade tự làm mới).
- `global.recon` — bản đối chiếu HTsoft mới nhất (cổng chặn POS). Chỉ cache "bản nào mới nhất"; **đánh giá shop đã giải trình/được bán chưa vẫn đọc mới**.
- `meta.schema` — metadata bảng/cột; là hạ tầng, không phải nhóm nghiệp vụ thứ ba (đúng mục 5.4).

**(c) Invalidation công bố ngay sau khi ghi / cuối request AJAX (shutdown)**, chưa có outbox và chưa kiểm tra lại generation trước khi lưu (mục 8.2 điều 4, 6). Chấp nhận được vì hiện chỉ cache danh mục; **trước khi bật shared cho bất kỳ `documents.*` nào phải làm xong 2 điều kiện này.** Generation là token ngẫu nhiên (không `get + 1 + set`); Redis đẩy key ra thì sinh token mới, không bao giờ quay về dữ liệu cũ.

**(d) Render chưa đạt 0 query tuyệt đối** (mục 5.5): `templates/front/pos-layout-tailwind.php` đã hết `$wpdb`, nhưng vẫn còn 1 lần đọc `current_sale_seq` (fresh có chủ đích — cấp mã). `templates/front/partials/pos-payment-history-modal.php` chưa xử lý.

### 13.3. Cách dùng cho code mới (bắt buộc)

```php
// ĐỌC danh mục — trong tgs_pos luôn qua adapter:
$rows = TGS_POS_Cache::remember('global.site', 'active_codes', function () {
    global $wpdb;
    $r = $wpdb->get_results("SELECT ...", ARRAY_A);
    return $wpdb->last_error !== '' ? new WP_Error('x', $wpdb->last_error) : $r; // lỗi KHÔNG bị nhớ
});
$map = TGS_POS_Cache::remember_many('global.pricing', $keys, $loader_many);     // theo lô, chống N+1
TGS_POS_Cache::table_exists($table); TGS_POS_Cache::column_exists($table, $col); // KHÔNG SHOW TABLES/COLUMNS

// GHI — ở BẤT KỲ plugin nào, sau khi ghi thành công:
do_action('tgs_cache_table_changed', 'global_product_name');   // tên bảng KHÔNG có prefix
// Endpoint AJAX ghi nhiều bảng: khai qua filter 'tgs_cache_ajax_writes' (action => [bảng...]),
// tgs_cache tự báo ở shutdown khi request thành công.
// Mẫu: tgs_shop_management/functions/class-tgs-shop-cache-bridge.php
// Sau DDL (CREATE/ALTER): do_action('tgs_cache_schema_changed');
```

Quy tắc:

1. **Không cache** (luôn đọc mới): cấp/giữ số phiếu, tồn lúc chốt bán (tồn lấy BTsoft), tiền/đối soát, quyền, trạng thái hoá đơn Viettel/thuế, bất kỳ giá trị dùng để QUYẾT ĐỊNH ghi.
2. Bảng mới được đọc qua cache → thêm vào `table_defaults()` trong `tgs_cache/includes/class-tgs-cache-registry.php` **và** nối bên ghi. Bản đồ bên ghi hiện tại: `tgs_cache/docs/BEN_GHI.md`.
3. Đổi công thức của dữ liệu đã cache (vd luật giá) → tăng hằng version trong key (vd `TGS_POS_Price_List::PRICING_RULES_VERSION`), không chờ TTL.
4. Không thêm `wp_cache_*`, transient hay static map cho dữ liệu nghiệp vụ mới ngoài adapter — code cũ còn nhiều (mục 3.2), chuyển dần.

### 13.4. Đã nối bên ghi (29/09/2026)

| Plugin                                         | Ghi gì                                                                                                 | Group bị làm mới                                                        |
| ---------------------------------------------- | ------------------------------------------------------------------------------------------------------ | ----------------------------------------------------------------------- |
| tgs_htsoft_pull                                | Kéo SP / danh mục / thuế từ HTsoft, xoá mẫu, wipe                                                      | `global.product`, `global.category` (→ pricing)                         |
| tgs_htsoft_stock_converter                     | Sửa tay + "Đồng bộ từ HTsoft" bảng giá, ĐVT gốc, quy đổi, gán kho → bảng giá                           | `global.price` (→ pricing)                                              |
| tgs_htsoft_danhmuc                             | Đồng bộ nhân viên, chi nhánh, HTTT, ngân hàng, khách, phân kho; tick "Hiện POS"                        | `global.employee`, `global.site`, `global.reference`, `global.customer` |
| tgs_shop_management                            | 48 action AJAX ghi SP/danh mục/thuế/NCC/khách                                                          | theo bảng                                                               |
| tgs_htsoft_reconciliation                      | Chốt / xoá bản đối chiếu                                                                               | `global.recon`                                                          |
| tgs-multisite-hierarchy, tgs_site_code_manager | Qua hook WordPress sẵn có (`update_site_option_*`, `clean_site_cache`, `wp_*_site`) — không sửa plugin | `global.site`, `global.employee`                                        |
| tgs_pos                                        | Ghi ngược tên/thuế/hàng chính từ HTsoft (`apply_meta_writeback`)                                       | `global.product` (→ pricing)                                            |

### 13.5. Kèm trong đợt (không thuộc cache nhưng cùng deploy)

- **Luật giá ĐVT** (`TGS_POS_Price_List::resolve_unit_prices`, dùng chung với connector `TGS_HTsoft_Invoice::priceByKho`): hàng chính CHỈ giá công ty (kể cả quy đổi), không lấy chi nhánh — công ty không có giá ĐVT nào thì **giá 0**; hàng thường ưu tiên chi nhánh (kể cả quy đổi) rồi mới công ty. Xem `tgs_cache/docs/bao-cao/02-gia-va-dvt/luat-gia.md`.
- **Cổng HTsoft trước khi ra đơn** (`functions/class-tgs-pos-htsoft-price-guard.php`): đúng mục 6.1 "giá trong giỏ phải kiểm theo quy tắc hiện hành" — máy chủ hỏi thẳng HTsoft, lệch giá/thuế/ĐVT thì chặn và giỏ tự cập nhật; HTsoft lỗi vẫn bán. Xem [CONG_HTSOFT_RA_DON.md](CONG_HTSOFT_RA_DON.md).
- **Nhật ký request chậm** (`tgs_cache`, luôn bật): request > 3 s hoặc > 300 query ghi kèm ping DB/Redis, thời gian chờ HTsoft và chẩn đoán CODE/SERVER/HTSOFT. Xem tại Network Admin → Cài đặt → TGS Cache.

### 13.6. Việc còn lại (theo thứ tự đề xuất)

1. Contract/registry theo operation + khai báo cache trên class + kiểm tra tự động (mục 5.4, 5.6) — hiện mới là quy ước ở 13.3.
2. `documents.*`: order/receipt/return/exchange/promo split (giai đoạn 3) — cần after-commit/outbox + re-check generation (13.2c) trước khi bật shared.
3. Đo `save_order` theo ngân sách mục 11.2.1 (dự kiến vượt 9 do nhiều lệnh ghi — cần tối ưu write model, không phải cache).
4. Presenter/DTO cho template còn I/O (payment-history modal, template nhân viên `get_users`).
5. Chuyển các cache cũ (mục 3.2: search transient global products, material policy, dashboard version, activity stats…) về adapter.
6. `docs/cache-audit/redis-method-inventory.csv` từ profiler `tgs_cache` (đã có dữ liệu JSONL theo request).
7. Tái dùng kết nối SQL Server HTsoft trong một request (hiện mỗi query mở 1 kết nối) — điểm nghẽn lúc thanh toán.

### 13.7. Kiểm thử hiện có

```bash
php wp-content/plugins/tgs_cache/tests/run.php            # lõi: hit/miss/null/false/batch/scope/version/3 tiến trình
php wp-content/plugins/tgs_cache/tests/integration.php    # giá qua cache == đọc DB thẳng; bên ghi làm mới đúng group
php wp-content/plugins/tgs_pos/tests/test-price-rules.php
php wp-content/plugins/tgs_pos/tests/test-htsoft-price-rule.php
php wp-content/plugins/tgs_pos/tests/test-htsoft-price-guard.php
```
