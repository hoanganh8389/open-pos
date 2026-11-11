# Kế hoạch viết lại POS: React + API, dữ liệu bán hàng lưu ở DB kế toán

Bộ tài liệu này lên kế hoạch cho đợt refactor lớn của plugin `tgs_pos`. **Chưa có dòng code nào được viết.** Các file ở đây là đầu vào để cả team review, chốt nốt các câu hỏi còn mở rồi mới bắt tay làm.

Khảo sát ngày 23/10/2026, chỉnh sửa lần cuối 26/10/2026, trên:

- Giao diện thật ở `https://shop1.thegioisua.local/pos/` và 31 trang con: chụp màn hình, ghi lại nút, bộ lọc, cột bảng và các AJAX mà mỗi trang gọi. Ảnh nằm trong `anh/`.
- Code `tgs_pos`, đọc hết `templates/front/pos-layout-tailwind.php` (13.649 dòng, 726KB), các template khác, JS và PHP backend.
- Code kế toán `D:\tgs-ketoan-main\tgs-ketoan-main`: Fastify + Kysely + PostgreSQL 16, monorepo `apps/api`, `apps/web`, `packages/contracts`.
- Prototype React `wp-content/plugins/tgs_pos_react` (remote hiện tại `github.com/H-Joyy/tgs_pos_react`).
- Các plugin liên quan: `tgs_accounting_bridge`, `tgs_shop_management`, `tgs-viettel-invoice`, `thanh-toan-chuyen-khoan`, `tgs_selling_policy`, `tgs_loyalty_points`.

## Mục tiêu

1. Viết lại toàn bộ giao diện POS (màn bán hàng và 34 trang con) bằng **React**. Mọi thao tác đi qua **API có kiểu dữ liệu**, không còn `admin-ajax.php`.
2. Dữ liệu nghiệp vụ bán hàng (đơn, hoàn, thu / chi, quỹ, số phiếu) **ghi gốc ở một nơi**: PostgreSQL của tgs-ketoan. WordPress multisite vẫn có **bản sao trong `local_ledger*`** do API đổ sang sau mỗi thao tác (D17), để các plugin WP đang đọc `local_ledger` chạy tiếp không phải sửa. POS không bao giờ ghi thẳng vào `local_ledger`.
3. Danh mục, giá, tồn, khuyến mãi POS **chỉ đọc qua API** của một nguồn duy nhất (nhóm A). Nguồn này là kho hay kế toán thì chưa chốt (D13).
4. Cùng một codebase React sau này đóng gói thành **app mobile** (Capacitor), bán được cả khi **mất mạng**, có đủ khuyến mãi.

## ⚠ Việc số 0: dọn file dump DB khỏi git (làm trước mọi việc khác)

> **27/10:** đã xoá `duanpos.sql`, `duanpos.csv` khỏi toàn bộ lịch sử `main` ở máy local (`git filter-branch`) và thêm `*.sql` vào `.gitignore`. **Còn lại:** force push lên `origin/main`; ai đã clone thì clone lại; cân nhắc đổi mật khẩu (mục 2 dưới đây).

Repo `tgs_pos_react` đang theo dõi `duanpos.sql` (11,6MB) và `duanpos.csv` (10,7MB). Đây là dump DB WordPress thật, có cả `wp_users` (email, hash mật khẩu). Remote GitHub hiện tại đã chứa hai file này.

1. Không đẩy lịch sử git hiện tại lên remote mới. Khởi tạo lại repo từ cây đã dọn, hoặc dùng `git filter-repo` xoá hai file khỏi toàn bộ lịch sử.
2. Báo chủ remote cũ xoá file khỏi lịch sử hoặc để repo private. Cân nhắc đổi mật khẩu các tài khoản có trong dump.
3. Thêm `*.sql`, `*.csv`, `src/data/*.json` vào `.gitignore`.

Chi tiết ở [12](12-tan-dung-tgs-pos-react.md) §2.

## Các quyết định

Bảng duy nhất, thay cho hai bảng "chốt lần 1 / lần 2" trước đây. Cột **Trạng thái**: *Chốt* = không đổi; *Sửa* = đã chỉnh lại nội dung so với bản 23/10; *Chưa chốt* = đang chờ, các file khác viết sao cho chốt muộn không phải làm lại giao diện.

| # | Chủ đề | Nội dung | Trạng thái |
|---|---|---|---|
| D1 | API nghiệp vụ POS | **Module `pos` trong `tgs-ketoan/apps/api`**, các bảng `pos_*` nằm chung DB PostgreSQL. Chốt đơn và sinh chứng từ kế toán chạy trong cùng một transaction | Chốt |
| D2 | Dữ liệu POS lưu ở PG | Đơn bán, bill Z, hoàn / đổi trả, phiếu thu / chi gắn đơn, QR chờ thanh toán, quỹ két, chuyển tiền, ca, số phiếu, hoá đơn điện tử, nhật ký. Danh mục / giá / tồn / khuyến mãi **không** thuộc phạm vi này (D10). Phiếu kho theo D16. Khách hàng: [10](10-cau-hoi-mo.md) Q17 | Sửa (bỏ "POS tự đồng bộ danh mục WP → PG") |
| D3 | Chạy React và đăng nhập | **SPA nhúng ở `/pos/` của WP.** WP render vỏ trang và cấp vé SSO HMAC (đã có `wp-sso`); React đổi vé lấy JWT của API. Sau này app mobile đăng nhập thẳng vào API | Chốt |
| D4 | Mobile | **Capacitor bọc chính web React**: một codebase, giao diện cảm ứng responsive | Chốt |
| D5 | Offline | **Online-first nhưng chuẩn bị sẵn cho offline**: id đơn do client sinh (UUID v7), `Idempotency-Key`, cache danh mục trong IndexedDB, dải số phiếu cấp trước. Khuyến mãi khi offline: D14 | Chốt |
| D6 | Chứng từ kế toán | **Sinh `accounting_event` ở trạng thái `pending` trong cùng transaction** với đơn, kế toán duyệt ở ACC14 như hiện nay. Tồn kho **không** tính từ bảng POS mà do bên giữ tồn quản lý (D11, D13) | Sửa |
| D7 | Dữ liệu cũ trong `local_ledger` | **Migrate sang PG** phần thuộc D2 (đơn, hoàn, thu / chi, quỹ, HĐĐT, số phiếu), đối chiếu số liệu. `local_ledger` **giữ lại**, không bỏ: dữ liệu cũ ở nguyên chỗ, dữ liệu mới do bản sao D17 ghi tiếp. Phần tồn / phiếu kho do bên giữ tồn migrate | Sửa (27/10: bỏ ý "bỏ hẳn `local_ledger`") |
| D8 | Triển khai | ~~Thí điểm từng shop bằng cờ theo site~~ → **đổi 02/11: chuyển cả mạng cùng lúc** (D21). Cờ theo site `tgs_pos_engine` chỉ còn để thử trên shop test trước ngày chuyển | Đổi (02/11) |
| D9 | Code React | **Repo `tgs_pos_react`**, đẩy lên git riêng sau khi làm Việc số 0. Tận dụng prototype có sẵn ([12](12-tan-dung-tgs-pos-react.md)) | Chốt |
| D10 | Danh mục, giá, tồn, khuyến mãi | **POS chỉ đọc qua API nhóm A** ([06](06-hop-dong-api.md) nhóm A). POS không tự đồng bộ hay lưu bản gốc | Chốt |
| D11 | Ai trừ tồn | **Bên giữ tồn trừ**, ngay khi nhận đơn / phiếu. Client không bao giờ tự trừ. Cách trừ (cùng transaction hay hai bước) phụ thuộc D13 | Sửa (trước ghi cứng "bên kế toán") |
| D12 | API chưa có | **Fake API (MSW) trong `tgs_pos_react`**, đúng hợp đồng ở [06](06-hop-dong-api.md), bật dần sang API thật theo từng nhóm ([13](13-fake-api.md)). Chỗ dùng dữ liệu giả đánh dấu 🧪 **FAKE** | Chốt |
| D13 | **Ai cung cấp API nhóm A** (danh mục, giá, tồn, khuyến mãi) | **Nhánh K: phần mềm kế toán (PG)** cung cấp danh mục, giá, barcode, tồn tức thời, lô / HSD. WP giữ bản sao đầy đủ để bán được khi kế toán hỏng ([16](16-che-do-du-phong.md)). Bên kế toán cần: sửa lỗi con trỏ `feed`, nạp giá / barcode / lô, có tồn tức thời tách khỏi định khoản ([15](15-doi-chieu-du-lieu-ke-toan.md)) | **Chốt (30/10)** |
| D14 | Khuyến mãi khi offline | **Phải đủ khuyến mãi khi offline.** API nhóm A trả **định nghĩa chương trình** (loại, điều kiện, lịch, chi nhánh, nhóm quà), không chỉ trả kết quả tính. Engine viết bằng TypeScript, **cùng một code** chạy ở client (tính khi bán, kể cả offline) và ở module `pos` (tính lại khi chốt đơn). Cách chia sẻ code giữa hai repo: [04](04-kien-truc-dich.md) | Chốt |
| D15 | Quét camera | **zxing-wasm qua package `barcode-detector`**: dùng `BarcodeDetector` gốc của trình duyệt nếu có, không có thì chạy zxing-wasm. Bỏ `html5-qrcode`. Bản Capacitor dùng ML Kit. Tất cả nằm sau interface `platform/Scanner` | Chốt |
| D16 | Phiếu kho và phiếu tiền | **Phiếu làm đổi tồn đi cùng chỗ với tồn; phiếu làm đổi tiền đi cùng chỗ với đơn bán.** Chuyển kho, đề nghị điều chuyển, xuất điều chỉnh, kiểm kê → bên giữ tồn (D13). Quỹ két, chuyển tiền → module `pos` / kế toán (PG), vì tiền bán tiền mặt đã nằm ở PG và `cash_transfer` đã có sẵn | Chốt |
| D17 | **Lưu cả vào `local_ledger`** | **PG là nguồn gốc, `local_ledger*` là bản sao một chiều PG → MySQL.** Không ghi đồng thời hai nơi trong cùng request. Cách làm: xem bên dưới | Chốt (27/10) |
| D18 | Thư viện giao diện (Q9 cũ) | **Tailwind 4 + shadcn/ui** (Radix bên dưới). Màu / cỡ chữ / bo góc khai một lần bằng CSS variables; code không viết mã màu hex hay cỡ `[13px]` trong JSX. Nâng Tailwind 3 → 4 trong bước chuyển TypeScript. Chi tiết: [07](07-frontend-react.md) §1, §1.1 | Chốt (27/10) |
| D19 | Thuế suất (Q22) | **Theo danh mục kế toán** (khai từng mã, có `KCT`). Giá bán là giá niêm yết đã gồm thuế; thuế tách ngược. 1.021 mã đang lệch với WP (WP ghi 8% hết) cần rà trước thí điểm ([15](15-doi-chieu-du-lieu-ke-toan.md) §6) | Chốt (30/10) |
| D20 | Chế độ dự phòng | Kế toán hỏng vẫn bán: chỉ bán + thu tiền mặt / CK; hoàn, phiếu kho chờ. Đơn ghi hai nơi (máy + WP) bằng đúng khoá bản sao, phát lại khi kế toán sống lại. Hoá đơn điện tử vẫn phát hành trong ngày qua plugin Viettel ở WP. Mã bill giữ cơ chế hiện có. Đội POS làm cả phần WP ([16](16-che-do-du-phong.md)) | Chốt (30/10) |
| D21 | Chuyển đổi cả mạng; khuyến mãi | **Cả mạng dùng chung một bên: hoặc POS React (engine KM TypeScript), hoặc POS WP cũ (engine KM PHP)** — không có giai đoạn shop này React, shop kia cũ, nên không phải giữ hai engine tính giống nhau. Vì vậy React phải đủ chức năng của POS cũ trước ngày chuyển. Code phần policy trên nhánh `react` của `tgs_selling_policy`; trong lúc làm, các shop vẫn dùng POS WP cũ. Màn khai báo + nơi lưu định nghĩa KM vẫn ở `tgs_selling_policy` | Chốt (02/11) |

### Bản sao `local_ledger` (D17)

**Luồng:** chốt đơn ở PG → COMMIT → `pos_outbox` có sự kiện `ledger.mirror` → worker gọi REST nội bộ của WP (`POST /wp-json/tgs-pos/v1/ledger-mirror`, ký HMAC) → WP ghi `local_ledger`, `local_ledger_item`, `local_ledger_meta`, `local_ledger_person` đúng định dạng cũ (phiếu 10 + 7 + 2, bill Z, phiếu 11 + 3, phiếu 8…). Bản sao trễ vài giây so với PG.

**Quy tắc bắt buộc:**

| # | Quy tắc | Nếu không làm |
|---|---|---|
| 1 | Mỗi sự kiện mang **ảnh chụp đầy đủ** của chứng từ (không chỉ id). WP ghi đè theo `local_ledger_source_id = 'pg:<uuid>'` (cột này POS cũ để trống), chạy lại nhiều lần không sinh trùng | Mất hoặc trùng dòng khi worker thử lại |
| 2 | Mọi thao tác sau bán (thu thêm, đổi HTTT, chuyển dòng sang bill Z, ghi chú, hoàn) đều phát sự kiện, áp theo thứ tự `version` của chứng từ | Bản sao lệch dần so với PG |
| 3 | **Bridge bỏ qua** các dòng do bản sao ghi | Chứng từ bị đẩy sang kế toán **lần thứ hai** |
| 4 | **Không bắn** `tgs_sale_completed`, `tgs_after_order_create`, `tgs_pos_return_committed` khi ghi bản sao | Hoá đơn Viettel phát hành hai lần, lịch sử khách ghi trùng |
| 5 | Số phiếu **chỉ cấp ở PG**. Bản sao chép nguyên mã, không đụng option `tgs_pos_*_seq` | Trùng / nhảy số phiếu |
| 6 | Hàng rào ghi: với shop đã chuyển, **chỉ job bản sao** được ghi vào `local_ledger*`; màn WP cũ không sửa được các dòng này | Hai nguồn cùng sửa, không biết bên nào đúng |
| 7 | Lưu ánh xạ `uuid` (PG) ↔ `local_ledger_id` (MySQL) trong bảng `pos_ledger_map` ([05](05-mo-hinh-du-lieu-pg.md) §7) | Không đối chiếu, không sửa tiếp được |
| 8 | Đối chiếu hằng đêm PG ↔ MySQL: số đơn, tổng tiền, tiền theo HTTT; lệch thì đẩy lại | Lệch âm thầm |
| 9 | Code ánh xạ cũ ↔ mới viết **một lần, chạy hai chiều**: MySQL → PG cho công cụ nhập dữ liệu cũ, PG → MySQL cho bản sao | Hai bộ code ánh xạ, lệch nhau |

**Lợi ích:** các plugin đang đọc `local_ledger` (`tgs-bc-tk`, `tgs-viettel-invoice` trong giai đoạn chuyển tiếp, `tgs-shop-report`, cách tính tồn cũ…) chạy tiếp. Quay lui về bản cũ dễ hơn vì `local_ledger` luôn đủ dữ liệu. Với nhánh W của D13, công thức tồn cũ của `tgs_shop_management` vẫn đúng nhờ có bản sao.

**Lưu ý:** bản sao chỉ để **đọc**. Mọi quyết định ghi (tồn lúc chốt, tiền, số phiếu) vẫn lấy ở nguồn gốc. Khi WP chậm hoặc chết, bán hàng vẫn chạy; hàng đợi `ledger.mirror` dồn lại và tự đẩy khi WP sống lại.

### Hệ quả của D13 (đã chọn nhánh K ngày 30/10; giữ bảng để tham khảo)

| | Nhánh K: tgs-ketoan giữ tồn | Nhánh W: `tgs_shop_management` giữ tồn |
|---|---|---|
| Chốt đơn | Đơn, trừ tồn, chứng từ trong **một** transaction PG | Đơn ở PG, tồn ở MySQL: **không** chung transaction. Giữ hàng → tạo đơn → bản sao ghi phiếu xuất và nhả giữ chỗ ([08](08-tich-hop-wordpress-va-cache.md) §3.6), có bù trừ khi một bên lỗi |
| Hai máy bán cùng mã còn 1 | Khoá dòng tồn, chỉ một đơn thành công | Phải dựa vào cơ chế giữ hàng có hạn của API kho |
| Đối chiếu | Ít: cùng DB | Bắt buộc đối chiếu hằng đêm đơn PG ↔ tồn MySQL |
| Phiếu kho (D16) | Chuyển sang PG, màn React gọi API kế toán | Ở lại WP, màn React gọi API kho |
| Phụ thuộc WP khi bán | Không | Có: WP / MySQL chết thì không bán được (trừ khi bán offline) |

**Nghiêng về nhánh K** vì đơn đã ở PG (D1), nhưng không bắt buộc. Cho tới khi chốt, mọi file viết theo "nguồn nhóm A" trừu tượng; giao diện chạy trên fake và không đổi khi chốt.

## Phân vai

| Phần việc | Đội POS | Bên kế toán | Bên cung cấp nhóm A (D13) |
|---|---|---|---|
| Repo `tgs_pos_react`: giao diện, store, fake API, engine khuyến mãi TS (D14) | **Làm** | | Review luật khuyến mãi |
| Module `pos` trong tgs-ketoan (nhóm B: đơn, thanh toán, hoàn, quỹ, HĐĐT, báo cáo POS) | Viết hợp đồng (`openapi/pos.yaml`), fake, contract test để bàn giao. Code module: **người khác** (chưa phân; có thể phân lại cho người phụ trách POS sau) — Q18 | Review, giữ quy ước repo, chung migration | |
| Sinh `accounting_event`, ACC14, sổ thuế | Gọi hàm nội bộ | **Làm** | |
| API nhóm A: danh mục, giá, tồn, định nghĩa khuyến mãi, lô / HSD | Viết hợp đồng ([06](06-hop-dong-api.md)), fake | | **Làm** |
| Trừ tồn, phiếu kho (chuyển kho, đề nghị, xuất ĐC, kiểm kê) | Giao diện | | **Làm** |
| Vỏ WP `/pos/`, SSO, cờ theo site, hàng rào ghi | **Làm** (trong `tgs_pos`) | | |
| Bản sao `local_ledger` (D17): job `ledger.mirror` trong module `pos` + endpoint nhận ở WP + đối chiếu hằng đêm | **Làm** | Review | |
| Cờ bỏ qua bản sao trong `tgs_accounting_bridge` | Làm cùng | **Review** (bridge đẩy chứng từ sang kế toán) | |
| Migrate dữ liệu cũ | Phần D2 | Gắn chứng từ đã có | Phần tồn / kho |

## Mục lục

| File | Nội dung | Trạng thái |
|---|---|---|
| [01-hien-trang.md](01-hien-trang.md) | Kiến trúc hiện tại, các bảng dữ liệu, luồng chốt đơn, hệ kế toán đang có gì và thiếu gì, các điểm đau | Đã cập nhật 27/10 (D13, D17) |
| [02-khao-sat-man-ban-hang.md](02-khao-sat-man-ban-hang.md) | Màn `/pos/`: vùng bố cục, 42 modal/overlay, toast, validate, phím tắt, máy quét, AJAX | Đã cập nhật 27/10 (ai kiểm luật, D15, D17) |
| [03-khao-sat-cac-man-khac.md](03-khao-sat-cac-man-khac.md) | 34 trang con, modal dùng chung, màn admin; độ phức tạp từng màn | Đã cập nhật 27/10 (cột Nguồn mới theo D10, D13, D16, D17) |
| [04-kien-truc-dich.md](04-kien-truc-dich.md) | Kiến trúc đích: module `pos`, nguồn nhóm A, vỏ WP + SSO, transaction chốt đơn, cache, offline, Capacitor | Đã cập nhật 27/10 |
| [05-mo-hinh-du-lieu-pg.md](05-mo-hinh-du-lieu-pg.md) | Các bảng `pos_*` thuộc D2; ánh xạ từ `local_ledger` | Đã cập nhật 27/10 |
| [06-hop-dong-api.md](06-hop-dong-api.md) | Endpoint `/api/v1/pos/*` theo nhóm A / B, quy ước, idempotency, bảng đổi từ ~150 action AJAX | Đã cập nhật 27/10 |
| [07-frontend-react.md](07-frontend-react.md) | Cấu trúc `tgs_pos_react`, store, hệ modal/toast, bàn phím/máy quét, máy trạng thái thanh toán | Đã cập nhật 27/10 |
| [08-tich-hop-wordpress-va-cache.md](08-tich-hop-wordpress-va-cache.md) | WP còn giữ gì, **bản sao `local_ledger` (D17) chi tiết**, cache, thay các hook (`tgs_sale_completed`…), plugin đang đọc `local_ledger`, số phận `tgs_accounting_bridge` | Đã cập nhật 27/10 |
| [09-migration-va-lo-trinh.md](09-migration-va-lo-trinh.md) | Migrate dữ liệu cũ, cắt chuyển theo shop, lộ trình hai luồng UI / API | Đã cập nhật 27/10 |
| [10-cau-hoi-mo.md](10-cau-hoi-mo.md) | Câu hỏi còn mở (D13 là câu chính), mỗi câu có sẵn phương án | Đã cập nhật 27/10 |
| [11-kiem-thu-doi-chieu.md](11-kiem-thu-doi-chieu.md) | Checklist tính năng và số liệu, tiêu chí nghiệm thu tách theo từng bên | Đã cập nhật 27/10 |
| [12-tan-dung-tgs-pos-react.md](12-tan-dung-tgs-pos-react.md) | Đánh giá prototype `tgs_pos_react`: giữ gì, làm lại gì, bỏ gì; dọn file dump | Đã cập nhật 27/10 |
| [13-fake-api.md](13-fake-api.md) | Fake API bằng MSW: hành vi giả lập, kịch bản lỗi, endpoint 🧪 FAKE theo nhóm, fixture, chuyển sang API thật | Đã cập nhật 27/10 |
| [14-phu-luc-cho-nguon-nhom-a.md](14-phu-luc-cho-nguon-nhom-a.md) | Gợi ý cho bên cung cấp nhóm A: dữ liệu POS cần, lệnh reserve / release tồn, bảng tồn / danh mục / phiếu kho cho nhánh K, việc cần làm ở `tgs_shop_management` cho nhánh W | Mới 27/10 |
| [15-doi-chieu-du-lieu-ke-toan.md](15-doi-chieu-du-lieu-ke-toan.md) | Khảo sát repo + DB kế toán: POS lấy được gì (danh mục, thuế, nhóm, luồng feed), còn thiếu gì (giá, barcode, lô / HSD, tồn tức thời) | Mới 29/10 |
| [16-che-do-du-phong.md](16-che-do-du-phong.md) | Lưu dữ liệu hai nơi (kế toán nguồn, WP bản sao) và chế độ dự phòng khi kế toán hỏng: bật / tắt, được làm gì, ghi đơn hai nơi, phát lại, hoá đơn điện tử trong ngày, việc cần làm | Mới 30/10 |
| [17-anh-xa-don-ban-chung-tu-ke-toan.md](17-anh-xa-don-ban-chung-tu-ke-toan.md) | Đơn bán POS mới → chứng từ kế toán (phiếu bán, phiếu thu, hoàn, bill Z, đổi trả): từng trường, so với bridge hiện nay, mã hình thức thanh toán, 6 câu cần bên kế toán xác nhận | Mới 02/11 |
| [18-viec-can-ben-ke-toan-lam.md](18-viec-can-ben-ke-toan-lam.md) | **Gửi bên kế toán:** 6 việc bên đó cần làm (sửa con trỏ feed, nạp giá / barcode, tồn tức thời, lô / HSD, rà dữ liệu lệch, trả lời docs 17), mức chặn / trước thí điểm | Mới 02/11 |
| [20-hop-dong-ban-sao-local-ledger.md](20-hop-dong-ban-sao-local-ledger.md) | **Cho người viết `modules/pos/mirror/`:** đơn / phiếu hoàn PG → đúng từng cột POS cũ ghi vào `local_ledger*` (phiếu 10 / 7 / 2 / 11 / 8, meta, advance_meta, dòng hàng, khách lẻ CUS-GUEST, định dạng số phiếu), phần không cần giống byte | Mới 05/11 |
| [19-diem-thanh-vien-ke-toan.md](19-diem-thanh-vien-ke-toan.md) | **Gửi bên kế toán:** điểm thành viên ở phần mềm kế toán — 4 yêu cầu của phòng kế toán, bảng sổ điểm, luật lô / hết hạn, chứng từ + 2 phương án định khoản (3387 / 335), API module pos, 7 báo cáo, 4 câu cần trả lời | Mới 02/11 |
| `anh/` | Ảnh chụp giao diện hiện tại (shop1, 23/10/2026) | |

## Đọc nhanh

- **Quy mô:** màn bán hàng có khoảng 42 modal/overlay và hơn 200 câu thông báo. Có 34 trang con: 11 màn khó (L/L+), 11 màn trung bình, 12 màn dễ. Backend có khoảng 150 action AJAX, trong đó khoảng 55 action ghi dữ liệu.
- **Rủi ro lớn nhất không nằm ở giao diện.** Nó nằm ở:
  - bản sao `local_ledger` (D17) phải đúng định dạng cũ và không kích hoạt lại bridge / hook. Nhờ bản sao, các hệ đang đọc `local_ledger` (tính tồn, `tgs-bc-tk`, hoá đơn Viettel, khoá sổ…) không phải sửa ngay. Xem [01](01-hien-trang.md) §5 và [08](08-tich-hop-wordpress-va-cache.md);
  - **D13 chưa chốt:** quyết định chốt đơn có chung transaction với trừ tồn hay không;
  - **engine khuyến mãi** (khoảng 12 loại, 3.350 dòng PHP + 224KB JS) phải port sang TS và khớp 100% với bản PHP, vì D14 cần nó chạy cả offline.
- **Hệ kế toán hiện chưa có** bảng đơn POS, ca, số phiếu bán, phân quyền theo chi nhánh hay refresh token. Phần này xây mới trong module `pos` ([05](05-mo-hinh-du-lieu-pg.md)). Tồn tức thời, bảng giá, khuyến mãi thuộc nhóm A.
- **Đường đi đề xuất** ([09](09-migration-va-lo-trinh.md)):
  1. Việc số 0: dọn repo `tgs_pos_react`, chuyển TypeScript, dựng fake API.
  2. Làm toàn bộ giao diện và engine khuyến mãi TS trên dữ liệu giả. Song song: module `pos` (nhóm B) trong tgs-ketoan.
  3. Chốt D13 → bên cung cấp làm API nhóm A thật.
  4. Làm bản sao `local_ledger` (D17) trước thí điểm, để báo cáo và plugin cũ của shop1 vẫn đúng.
  5. Nối từng nhóm endpoint thật → nhập dữ liệu cũ của shop1 → thí điểm shop1 → mở rộng 92 shop → mobile và offline.
