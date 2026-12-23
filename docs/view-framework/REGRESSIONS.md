# Sổ lỗi và hồi quy

Dùng mã hiện có trong react/packages/pos-core/src/errors.ts và ApiError của react/src/api/client.ts. Bảng dưới diễn giải tình huống hỗ trợ. Giữ nguyên mã trả về của API. Mã yêu cầu lấy từ X-Request-Id hợp lệ khi có. Không tạo ID giả khi thiếu. Chưa có trace xuyên bridge được xác minh. Không ghi token, vé SSO, dữ liệu khách, nội dung phiếu hoặc thông tin thẻ vào log.

| Mã | Thao tác và mức độ | Thông báo an toàn | Nguyên nhân, cách xử lý và kiểm thử |
|---|---|---|---|
| BAD_RESPONSE | API, nhận kết quả chốt đơn, P0 | Chưa xác nhận được đơn | Không có data, trạng thái HTTP trái nội dung, ID trả về khác hoặc thiếu mã. api/client.ts và orders.ts chặn thành công giả. Không thu lần hai. Tra cứu đơn bằng ID, mã chi nhánh và khóa đã dùng. src/api/response.test.ts |
| BRANCH_CHANGED | API, làm mới phiên, P0 | Chi nhánh đã đổi, kiểm tra giao dịch | Không phát lại lệnh có khóa sau refresh sang chi nhánh khác. Đối soát ở chi nhánh ban đầu. Cần kiểm 401 liên chi nhánh với staging |
| NETWORK_ERROR, IN_PROGRESS | POS, gửi đơn, P0 | Chưa rõ kết quả gửi đơn | Giữ một bản payload và khóa cho cùng lần thử, dừng khi đổi chi nhánh. src/api/orders.test.ts kiểm tra mất phản hồi, thay đổi giỏ và đổi chi nhánh. src/features/checkout/checkout.ts phân loại kết quả bất định |
| IDEMPOTENCY_MISMATCH | POS, POST /pos/orders, P0 | Nội dung khác giao dịch trước | Không tự đổi khóa. So sánh đơn gốc, đối soát sổ và tồn. src/api/orders.test.ts |
| POS-VIEW-01 | Giảm quà, P1 | Kiểm tra lý do hạ quà | NumberCell blur mở textarea rồi Enter chèn dòng mới. Chặn mặc định trước blur. NumberCell.test.tsx và e2e/promotions.spec.ts |
| POS-VIEW-02 | Lưu khách, P1 | Đang lưu | State React chưa render kịp khi gửi liên tiếp. Khóa đồng bộ bằng ref, mở lại trong finally. shared/ui/useSubmitGuard.test.tsx |
| POS-WP-01 | Kệ hàng, P1 | Shop không hợp lệ | get_site vắng trên single site. functions/ajax/class-tgs-pos-ajax-shelf-layout.php kiểm tra is_multisite trước. tests/test-thiet-lap-rest.php kiểm cả site đơn và mạng |
| POS-TEST-01 | Xuất kho, P1 | Cần kiểm tra tồn trước mỗi phiếu | Hai lệnh liên tiếp làm tồn thay đổi 50 → 49 → 48. tests/test-kho-ton-xuat-rest.php đối chiếu từng current_stock với số trước từng lần và so toàn bộ cột còn lại |
| POS-TEST-02 | Điều chuyển, P1 | Kiểm tra ngày bán | Sau tách hàm ngày, deNghiKetoan.test.ts mock sai đường dẫn làm hai ca editable thất bại. Mock core/businessDate, giữ ngày và kỳ vọng cũ |
| POS-TEST-03 | Tải lại giỏ | Ghi IndexedDB có thể chậm hơn khoảng chờ cố định | Chờ giao dịch lưu đủ hai tab và ID đang chọn. e2e/cart.spec.ts |
| POS-VIEW-03 | Mở và chốt ca | Hai lần bấm trong cùng lượt render | useSubmitGuard giữ một POST trong lúc chờ. e2e/backoffice.spec.ts |
| POS-VIEW-04 | Hộp chuyển kho | Gửi hoặc đóng khi yêu cầu đang xử lý | Khóa đồng bộ và giữ lỗi để thử lại. react/src/features/khoChuyen/parts.test.tsx |
| POS-VIEW-05 | Xuất Excel, P1 | Không xuất được Excel. | Hai lần bấm có thể cùng tạo tệp khi thao tác trước còn chờ. ExcelExportButton khóa đồng bộ và mở khi lỗi. ExcelExportButton.test.tsx và e2e/excel-export.spec.ts đối chiếu dữ liệu tải xuống.. Các ca màn kho kiểm thêm tồn lũy kế, kỳ và hướng chuyển. |
| POS-VIEW-06 | Lưu phiếu kho, P1 | Lỗi nghiệp vụ của máy chủ | Hai sự kiện có thể gửi trùng trước khi nút bị khóa. useSubmitGuard khóa đồng bộ, chặn đóng khi lưu và giữ phiếu khi lỗi. TransferRequestFormPage.test.tsx và khoTonXuat.test.tsx. |
| POS-VIEW-07 | Chuyển quỹ, P1 | Giữ phiếu khi máy chủ từ chối | Hai sự kiện submit có thể gửi trùng trước khi nút bị khóa. MoneyTransferPage.test.tsx kiểm một POST đang chờ, thử lại sau 422 và làm mới sổ quỹ sau thành công. |
| POS-VIEW-08 | Ghi Sổ quỹ, P1 | Giữ dữ liệu khi máy chủ từ chối | Khóa đồng bộ khi ghi thu chi, xóa bút toán và lưu cài đặt. CashFundPage.test.tsx kiểm số yêu cầu, thử lại và số dư. |

| POS-TRACE-01 | Phản hồi đơn sai | BAD_RESPONSE cần mã yêu cầu | Giữ X-Request-Id hợp lệ xuyên bước kiểm tra đơn. Bỏ ID sai định dạng. src/api/response.test.ts |
| POS-STATE-01 | Bootstrap | HTTP hoặc IndexedDB trả dữ liệu sau đổi phạm vi phiên | Kiểm tra lại chi nhánh và người dùng trước khi cập nhật. src/application/useBootstrap.test.tsx |
| POS-CHK-01 | Xác nhận thanh toán | Hai sự kiện cùng lượt gửi hai POST với hai khóa trên baseline | Dùng khóa gửi đồng bộ và giữ attempt hiện tại. e2e/checkout.spec.ts |
| POS-SEC-06 | REST màn sau bán, phân quyền site, P0 | Tài khoản chưa được cấp quyền POS ở cửa hàng này. | `TGS_POS_Permission` dự phòng theo `read` của mọi blog nên vượt bảng cấp quyền site khi bật chế độ phân quyền (staff site 3 `POST /settings` site 2 → 200 trên ZIP 733c68b3). `TGS_POS_Rest_Guard::site_denied()` chặn 403 trong `can_use()` của 10 lớp REST màn sau bán. Test: `tests/test-security-matrix.php` mục 3 (WP tạm). Phần trước đây chưa sửa (71 action AJAX có nonce, REST đường bán QR, fallback, customer, einvoice-gateway) đã đóng ở POS-SEC-01/07: `site_denied()` nay gọi luật chung và cổng trung tâm phủ mọi route / action. |
| POS-SEC-07 | Vé SSO `/ticket` và `/pos/`, P0, đường bán | Tài khoản này không được dùng máy bán của cửa hàng này. (mã `POS-AUTH-FORBIDDEN_SITE`, 403) | Mọi người đã đăng nhập xin được vé mang `pos:sell`; local-staging thấy subscriber site 2 bán được đơn. **Đã sửa** (nhánh `feat/pos-va-quyen-ban-hang`, PR đường bán riêng theo chủ chốt 22/12): `TGS_POS_React_Shell::ticket()` không cấp vé khi `TGS_POS_Permission::current_user_can_use_pos()` sai; `/ticket` bị cổng `TGS_POS_Rest_Guard::rest_gate` chặn 403; trang `/pos/` trả 403 kèm mã. Test: `tests/test-security-matrix.php` mục 2b (subscriber, customer, không vai trò, nhân viên / quản trị shop khác: 403 không vé; nhân viên shop, người được cấp, quản trị site, quản trị mạng: vé `pos:sell` đúng `blog_id`) và 2c (thu hồi cấp quyền → bị chặn ngay); `react/src/api/siteForbidden.test.ts`. |
| POS-SEC-01 | Mọi REST `tgs-pos/v1` và AJAX của POS, chế độ phân quyền site tắt, P0 | Tài khoản này không được dùng máy bán của cửa hàng này. (`POS-AUTH-FORBIDDEN_SITE`) | `current_user_can_use_pos()` trả true cho mọi người đã đăng nhập khi chế độ phân quyền tắt (mặc định); subscriber gọi được 199 endpoint, gồm lệnh ghi. **Đã sửa**: luật chung `TGS_POS_Permission::site_access_error()` (thành viên site có vai trò trên mức người đăng ký, được cấp quyền POS ở site, hoặc quản trị mạng; site bật phân quyền thì chỉ bảng cấp quyền), cổng `rest_request_before_callbacks` cho mọi route `tgs-pos/v1` trừ route ký HMAC, cổng `admin_init` ưu tiên 0 cho action AJAX của plugin (trừ `AJAX_OPEN`). Test: `tests/test-security-matrix.php` mục 2 (mọi route × subscriber, customer) và mục 4 (mọi action AJAX có nonce). |
| POS-SEC-02 | Như POS-SEC-01, nhân viên / quản trị shop khác, P0 | như trên | Nhân viên site 3 gọi site 2 được 199 endpoint (đọc và ghi dữ liệu shop khác). **Đã sửa** cùng luật: phải là thành viên của chính site đang gọi. Test: `tests/test-security-matrix.php` mục 2 (`staff3_on_site2`, `admin2_on_site3`) và mục 4. |
| POS-SEC-03 | Như POS-SEC-01, tài khoản mạng không vai trò, P0 | như trên | Tài khoản có trên mạng nhưng không có vai trò ở site nào gọi được 199 endpoint. **Đã sửa** cùng luật. Test: `tests/test-security-matrix.php` mục 2 và 4 (`nobody`). |
| POS-SEC-08 | Kế toán module pos, bán chéo chi nhánh, P0 (ngoài tgs_pos) | — | Vé nhân viên shop MAU02 đọc và bán được trên MAU01 ở local-staging. Báo chủ repo kế toán. Còn mở. Test tái hiện và bản sửa theo dõi ở open-ketoan; GATE-1 nhận mục baseline `p0-without-test:POS-SEC-08` (GATE-1-F2) — chủ repo duyệt 22/12, ngoại lệ duy nhất được duyệt. |
| POS-GATE-01 | Gói phát hành, router thử bảo mật | — | `tests/security-matrix-router.php` vào ZIP và chạy được khi gọi thẳng qua web (GATE-4 phát hiện trên bản tích hợp). Chỉ chạy khi `PHP_SAPI === 'cli-server'`. `npm run gates` GATE-4. |
| POS-TEST-04 | Vitest báo cáo / thanh toán | — | 4 test (PaymentTransactionsPage, CategorySalesPage, DailySalesPage) chạm mốc 5 giây khi cả bộ chạy song song: cột Danh mục vẽ ~577 nhóm của danh mục giả 7.626 mã, và getAllByRole trên ~700 ô. Thu danh mục giả về 2 mã test dùng (`trimCatalog`), đếm dòng bằng truy vấn trong bảng. Không nâng timeout; bỏ timeout 15 s riêng. 4.104 ms → 182 ms ca nặng nhất. |
| POS-SEC-04 | Hook nhật ký AJAX ưu tiên 1, P2 | — | Hook ghi nhật ký chạy trước handler nên ghi cả yêu cầu không nonce / không quyền. Đóng 22/12 (đợt 2): `TGS_POS_Activity_Hook::request_passes()` đòi đăng nhập + nonce đúng của handler (+ quyền riêng cho theme_color) trước khi ghi; gỡ 9 hook mồ côi. tests/test-sec-log-hooks.php (102 PASS), GATE-4 bỏ 10 mục baseline. Tích hợp đợt 2 (ZIP 9a3d5689, WP tạm): ma trận 2602/0; KNOWN SEC-04 còn 1 nhưng là `tgs_pos_check_session` (không nonce theo thiết kế, chỉ trả trạng thái phiên, không ghi), không phải hook nhật ký; test-sec-log-hooks 102 PASS. |
| POS-SEC-05 | Log lý do đăng xuất, P1 | — | `wp_ajax_nopriv_tgs_pos_log_logout_reason` cho người ẩn danh ghi tệp công khai uploads/tgs-pos-logout.log (kèm URL, UA). Đóng 22/12 (đợt 2): bỏ nopriv; 401 khi chưa đăng nhập, 403 khi sai nonce; ghi qua TGS_POS_Jsonl_Log (thư mục có .htaccess + index.html, URL bỏ query / fragment, không body, không cookie); xoá tệp công khai cũ một lần mỗi site. tests/test-sec-log-hooks.php. Lưu ý: .htaccess không có tác dụng trên nginx — dữ liệu ghi đã bỏ PII ngoài user id. Tích hợp đợt 2 (ZIP 9a3d5689): `tgs_pos_log_logout_reason` không còn trong danh sách nopriv; ma trận còn KNOWN SEC-05 2 cho nopriv không ghi dữ liệu: `tgs_pos_check_session` → 401, `tgs_pos_vtb_list_transactions` → 403 (nonce). |
| POS-SEC-09 | `check_payment_status` (functions/ajax/class-tgs-pos-ajax-order.php, đường bán D002-6), P2 | — | Báo, chưa sửa (I-0): nhận nonce cũ khi người dùng đã đăng nhập và có nhánh force_commit; không thấy nơi gọi trong React hay assets. Cần PR đường bán riêng nếu chủ muốn siết hoặc gỡ. |
| POS-API-BAD_RESPONSE | API, mọi phản hồi kế toán đường bán (bootstrap, danh mục, tồn, khách, dải số, tạo / tra / huỷ đơn, QR, hoàn / đổi, ca, khuyến mãi Core, voucher / điểm), P0 | Dữ liệu kế toán gửi về sai định dạng nên máy bán không dùng. Máy giữ dữ liệu đã lưu; báo quản trị nếu lặp lại. | G1 (kế hoạch độc lập kế toán §5): trước đây `api/client.ts` trả `body.data` không kiểm khuôn — kế toán bị chiếm quyền / trả sai thì máy dùng ngay và lưu vào IndexedDB. **Đã sửa** (nhánh `feat/pos-g1-kiem-du-lieu-ke-toan`, PR đường bán riêng): `request()` → `guardInbound()` → `api/inbound/guard.ts` (khuôn zod 4, có sẵn trong dependencies, 27 endpoint; kiểm chung khoá `__proto__`/`constructor`/`prototype`, số không hữu hạn, lồng > 32). Vi phạm sai kiểu / thiếu trường → ApiError 502 mã này, giữ X-Request-Id, `retryable` = đường lùi sẵn có (bootstrap / danh mục bản lưu, khuyến mãi kết quả đã nhớ, chốt đơn “chưa rõ”, gửi bù dừng và giữ hàng đợi). Nhật ký `[POS-API]` chỉ mã, endpoint mẫu, mã yêu cầu, đường dẫn + luật (không giá trị, không SĐT, không token). Công tắc wp-config `TGS_POS_STRICT_INBOUND=false` chỉ ghi nhật ký (khoá nguy hiểm vẫn chặn). Test: `src/api/inbound/inbound.test.ts`, `src/application/bootstrapInbound.test.tsx`, `src/features/catalog/catalogCache.test.ts`, `e2e/inbound-guard.spec.ts`. |
| POS-API-IMPLAUSIBLE | Như trên, kiểm hợp lý tiền / phạm vi, P0 | Dữ liệu kế toán gửi về bất thường (giá, thuế, tổng tiền, số phiếu hoặc chi nhánh không khớp) nên máy bán không dùng. Báo quản trị. | Đúng kiểu nhưng ngoài miền: giá / tiền âm hoặc > 10 tỷ, thuế ∉ {0, 5, 8, 10, null}, số lượng / tỉ lệ ĐVT > 6 số lẻ (thang numeric(…,6) của kế toán) hoặc tỉ lệ ≤ 0, mảng quá giới hạn (danh mục 100.000 mã), trùng mã hàng; bootstrap / đơn / tồn ngoài chi nhánh hoặc mã đã hỏi; dải số trùng, giảm dần, khác dãy `{shop}BT…` / `{shop}.B…` của chi nhánh, nhiều hơn số xin; đơn trả về khác id, tổng khác `clientTotal` (trừ đơn gửi bù offline), tổng tiền hàng / thuế khác cộng dòng, tổng vượt tiền hàng + thuế; khuyến mãi giảm ở dòng không gửi / vượt tiền dòng. (Không kiểm SĐT trả về vì kế toán trả `mobile || phone` khi khớp theo mã / số phụ; không so mã hàng trên dòng kết quả khuyến mãi với dòng gửi — dễ báo nhầm, chỉ kiểm dòng có trong giỏ + không vượt tiền dòng.) Danh mục rỗng khi máy đang có hàng cũng bị bỏ (catalogCache). Tạo đơn: `orders.ts` không tự gửi lại (như BAD_RESPONSE), `classifyFailure` → uncertain. Test: `src/api/inbound/inbound.test.ts` (giá âm, thuế 99%, chi nhánh lạ, tổng lệch dòng, dải số chi nhánh khác, gửi lại khác tổng), `src/features/catalog/catalogCache.test.ts`, `e2e/inbound-guard.spec.ts`. Còn mở: biên độ đổi giá so bản lưu (giá 0 / ×100 hợp kiểu) chưa kiểm ở máy bán — để G4 (cổng kiểm ở bridge). |
| POS-TEST-06 | Vitest maxRequest (MSW 3 trên Node) | — | Yêu cầu bị React Query huỷ khi gỡ màn ở test trước làm MSW ngắt ở mức socket (abortPendingRequest), yêu cầu đầu của test sau hỏng theo thứ tự chạy. Chờ `qc.isFetching() === 0` trước khi đổi tab và cuối mỗi test (maxRequest.test.tsx). Không nâng timeout. |
| POS-TEST-05 | Playwright khổ màn (responsive.spec.ts) | — | Lần chạy đầy đủ thỉnh thoảng có 1–2 route mở ra trang trắng (không có h1 sau 30 s) trên máy chủ Vite dev + MSW khi máy tải; route khác nhau mỗi lần, chạy lại riêng đều đạt. Còn mở: chưa xác định do MSW service worker hay tải chunk chậm. Không nới chờ. 22/12 (đợt 2): rà lại, KHÔNG tái hiện được và CHƯA tìm ra nguyên nhân, không sửa mã. Đã thử: 2 lượt đầy đủ thường, 1 lượt xoá cache Vite (giống ngay sau npm ci), bộ khổ màn khi đốt 30 luồng CPU, 96 lượt mở route với 24 worker, 2 lượt đầy đủ chạy song song Vitest, rồi 5 lượt đầy đủ liền (--workers=3, lượt 1 cache trống) 915/915: 0 trang trắng. Đo được: h1 hiện sau 2–3 s (10–14 s khi 24 worker); sau khi MSW bật, 32–58 yêu cầu tệp JS của mỗi route đi vòng qua service worker sang luồng chính rồi mới tới Vite. Một lượt có tải Vitest hỏng 1 test bàn phím (keyboard.spec.ts:72, Xuất điều chỉnh) không giữ được chi tiết; chạy lại 6 lần đạt. Gặp lại thì chạy `--trace retain-on-failure` để có mạng, console và DOM của lượt hỏng. Tích hợp đợt 2 (9a3d5689, E2E_PORT=5284, --workers=3): gặp lại 1/768 ở lượt 2 trong 4 lượt đầy đủ (192, 191, 192, 192), lần này ở e2e/excel-export.spec.ts:81 (stock-ledger, `tbody tr` 0 sau 10 s, ảnh chụp trắng hoàn toàn) — không chỉ ở responsive.spec.ts. Lượt 3 và 4 chạy với --trace retain-on-failure đều đạt nên chưa có trace; chạy riêng test đó 3/3 đạt. Ảnh chụp lưu ở scratchpad phiên (không commit). Còn mở. |

Khi gặp lại, đọc bảng này và AUDIT.md trước khi sửa. Chạy ca tái hiện, kiểm tra cả thành công và thất bại, ghi nguyên nhân và kết quả vào CHANGELOG.md. Log PHP dùng functions/class-tgs-pos-jsonl-log.php. Không cài thêm hệ thống thu thập log.

POS-ARCH-01 · Cổng import ngăn API và Infrastructure lấy trạng thái từ app hoặc feature. useBootstrap.test.tsx tiếp tục kiểm phiên đổi trong lúc tải, và wp-shell.spec.ts kiểm khởi tạo lại phiên từ vỏ WordPress.

POS-BUILD-01 · ZIP thiếu asset hoặc chunk được tham chiếu bị từ chối. Test-PosRelease.Tests.ps1 kiểm hai tình huống lỗi và khôi phục bản trước.

POS-ROUTE-01 · Route iframe giữ tham số khi chuyển lên trang chính. SalesReportPage.test.tsx xác minh kỳ lọc được đưa vào truy vấn.

POS-STATE-02 · Bootstrap cache không dùng lại quyền của nhân viên trước hoặc dữ liệu của chi nhánh trước khi đổi phiên. Snapshot ngoại tuyến vẫn theo phạm vi tách riêng.

POS-CONTRACT-01 · Cổng OpenAPI từ chối lời gọi /pos trực tiếp thiếu method hoặc route tương ứng. Dự thảo hóa đơn là phần schema tùy chọn.

POS-TRACE-02 · Bridge WordPress giữ X-Request-Id hợp lệ trên phản hồi POS. REST client giữ ID cùng mã lỗi và dữ liệu chi tiết.

POS-STATE-03 · Snapshot bootstrap không chuyển sang site, chi nhánh hoặc người dùng khác. codePool.test.ts kiểm phạm vi trên IndexedDB và useBootstrap.test.tsx kiểm khôi phục trước khi có phiên kế toán. checkout.spec.ts kiểm bản demo khởi động khi mất mạng.

POS-STATE-04 · Danh mục, tìm hàng và tồn kho phân vùng theo site và chi nhánh. catalogCache.test.ts và useCatalog.test.tsx kiểm không dùng giá hoặc tồn của chi nhánh trước.

POS-STATE-05 · Hàng đợi bán dự phòng chỉ gửi theo site và chi nhánh hiện tại. Giữ nguyên khóa idempotency và ghi nhận kết quả vào hàng đợi gốc. Các đơn cũ thiếu phạm vi được giữ và báo đối soát.

POS-RECON-01 · Đơn dự phòng cũ chỉ được đánh dấu đã ghi sổ trong báo cáo khi hai nguồn bằng chứng độc lập khớp. reconcile-fallback.test.mjs kiểm trường hợp thiếu, sai và trùng chứng từ.

POS-RECON-02 · after-sale.spec.ts xác minh báo cáo thiếu sổ trước khi gửi bù và đã ghi sổ sau khi API kế toán giả lập chấp nhận cùng khóa.

POS-ROUTE-02 · Các báo cáo khôi phục kỳ từ URL. Link lịch sử khách khôi phục số điện thoại và mặc định dùng kỳ tối đa mà API chấp nhận. Kiểm trong legacy-report-period.spec.ts và SalesReportPage.test.tsx.

POS-ROUTE-03 · Link tới Sổ kho và Thẻ kho giữ kỳ lọc và đúng SKU. Ca legacy-stock-links.spec.ts đối chiếu truy vấn và dữ liệu hiển thị.

POS-ROUTE-04 · Link sai định dạng bị chặn trước khi hiện form tạo mới. legacy-transfer-links.spec.ts kiểm tra hai link số, ketoanQuy.test.ts kiểm tra truy vấn UUID Accounting Core.

POS-ROUTE-05 · Link mở trong tab POS giữ kỳ, số điện thoại và SKU theo từng màn. pageTabs.test.ts kiểm tra khoá tab, khoTonXuat.test.tsx kiểm tra dữ liệu của link trong PageTabHost.

POS-ROUTE-06 · Link tab sửa phiếu chuyển tiền giữ mã chứng từ và đóng đúng tab sau khi lưu. MoneyTransferCreatePage.test.tsx bảo vệ luồng UUID và giữ bản nháp ở tab tạo phiếu.

POS-ROUTE-07 · Báo cáo điều chuyển đọc bộ lọc từ link. khoChuyen.test.tsx và report-grid.spec.ts kiểm tra chi nhánh đối ứng, trạng thái và thành tiền trong Excel.

POS-ROUTE-08 · Ba báo cáo đã chuyển sang React giữ route cũ và không enqueue các script cùng CSS đã loại. test-legacy-route-parity.php kiểm tra cả hai hành vi.

POS-ARCH-01 · check-architecture.mjs chặn core phụ thuộc các layer ngoài core qua cả import runtime và type-only. Persistence test bảo vệ schema và dữ liệu hiện có.

POS-CONTRACT-01 · check-wp-rest-contract.mjs phát hiện method/path WordPress trong OpenAPI bị mất khỏi đăng ký PHP, kể cả các biến thể path enum.

POS-CONTRACT-01 · Cổng WordPress kiểm phương thức và đường dẫn OpenAPI với đăng ký PHP, kể cả biến thể path enum.

Bằng chứng 675be927 · Remove 20 PHP templates after the only root caller was removed. Keep mobile settings, theme hooks and the React checkout. PHP route parity passed 35/35 including direct and embedded checkout navigation.

Bằng chứng f6435ee2 · Three TypeScript checks caught 19 diagnostics. Fixes preserve notification and response behavior. Targeted verification covered 245 cases.

Bằng chứng 5102dc99 · Document review, email, issue and retry. The client uses generated types. The registration gate covered 88 documented operations and 92 concrete registrations.

Bằng chứng 10d93e63 · Remove 19 scripts whose only loader was the retired checkout PHP. Preserve shared assets and legacy fixtures. Browser checkout, promotions and after-sale passed 19 cases. The WordPress shell asserts the retired scripts are absent.

Bằng chứng c334a834 · Scope cached results and policy snapshots by site and branch in memory and IndexedDB. Tests cover reload, wrong dates and separate site and branch combinations. Real staging signoff is pending.

Bằng chứng fbf2d0ea · Remove four superseded stock and internal transfer scripts and the Stock Max stylesheet. The React views, REST handlers and shared assets remain. PHP route and multisite loader checks cover the old links and the retired scripts.

Bằng chứng e04497e7 · Remove seven scripts and a payment stylesheet whose historical PHP loaders were retired. React ledger, payment and backoffice routes and WordPress handlers remain. Loader expected shared resources were verified.

Bằng chứng f288c487 · Remove three PHP splash files after confirming checkout used their only runtime loader. Active shop themes remain in place. Seasonal shop theme integration passed 20 cases in WordPress.

Bằng chứng db73068f · Retire eight checkout scripts after tracing remaining consumers. The two fixture generators retain the pinned historical source and regenerate 1,000 cases byte-identically. The fixture and split suites passed 417 tests.

POS-CRUD-01 · CollectOrderDebtDialog.test.tsx bảo vệ chặn ghi lặp, chặn đóng khi đang ghi và giữ collectionId khi thử lại.

POS-TRACE-01 · wpRest.test.ts bảo vệ mã truy vết khi lỗi transport, header thiếu hoặc sai và khi huỷ yêu cầu.

POS-CI-01 · Cổng phát hành local dùng Git archive, npm ci và kiểm rollback để bảo vệ khả năng lặp lại từ một commit.
