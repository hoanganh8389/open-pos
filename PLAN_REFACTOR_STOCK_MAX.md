# Plan: Refactor Stock Max Registration Feature

## Mục tiêu
Xóa 100% code hiện tại của tính năng "Đề nghị tồn max" trong plugin `tgs_pos` và thay thế bằng logic + giao diện từ plugin `tgs_stock_max_registration` (phần "Đăng ký max cho sản phẩm đã có mã hàng").

## Phân tích hiện trạng

### Plugin nguồn: `tgs_stock_max_registration`
**Cấu trúc:**
- File chính: `tgs-stock-max-registration.php`
- Admin view: `admin-views/existing.php` (giao diện chính)
- Helper: `includes/class-smr-helper.php`
- Repository: `includes/class-smr-existing-repository.php`
- Ajax handler: `includes/class-smr-ajax.php`
- Excel: `includes/class-smr-xlsx-writer.php`, `includes/class-smr-xlsx-importer.php`
- Assets: `assets/css/smr.css`, `assets/js/smr-existing.js`

**Logic chính:**
- Hook vào `tgs_shop_dashboard_routes` để đăng ký route
- Hook vào `tgs_shop_workflow_nav` để thêm menu
- Phân quyền: Kho xem danh sách, Shop tạo phiếu
- Repository xử lý database
- Ajax xử lý các action: list, create, update, approve, etc.
- Export Excel cho phiếu đăng ký

### Plugin đích: `tgs_pos`
**Các file cần XÓA:**
1. `templates/front/pos-stock-max-request-list.php` - Danh sách đề nghị
2. `templates/front/pos-stock-max-request.php` - Tạo đề nghị
3. Ajax handlers liên quan trong `functions/ajax/`
4. Route handlers trong `include/class-tmdpos-init.php`

**Các file cần TẠO MỚI:**
1. `includes/stock-max/class-tgs-pos-stock-max-helper.php` - Helper (copy từ SMR)
2. `includes/stock-max/class-tgs-pos-stock-max-repository.php` - Repository (copy từ SMR)
3. `includes/stock-max/class-tgs-pos-stock-max-ajax.php` - Ajax handler (copy từ SMR)
4. `includes/stock-max/class-tgs-pos-stock-max-xlsx.php` - Excel writer (copy từ SMR)
5. `templates/front/pos-stock-max-existing.php` - Giao diện chính (copy từ existing.php)
6. `assets/css/pos-stock-max.css` - CSS riêng
7. `assets/js/pos-stock-max.js` - JS riêng

## Kế hoạch triển khai

### Bước 1: Khảo sát và backup
- [x] Đọc code plugin `tgs_stock_max_registration`
- [x] Đọc code plugin `tgs_pos` phần stock max hiện tại
- [ ] Tìm các AJAX actions hiện tại cần xóa
- [ ] Tìm các routes hiện tại cần xóa

### Bước 2: Xóa code cũ
- [ ] Xóa file `pos-stock-max-request-list.php`
- [ ] Xóa file `pos-stock-max-request.php`
- [ ] Xóa các AJAX handlers liên quan
- [ ] Xóa routes đăng ký trong `class-tmdpos-init.php`

### Bước 3: Copy và adapt code từ SMR
- [ ] Tạo thư mục `includes/stock-max/`
- [ ] Copy `class-smr-helper.php` → `class-tgs-pos-stock-max-helper.php`
  - Đổi tên class
  - Giữ nguyên logic phân quyền kho/shop
- [ ] Copy `class-smr-existing-repository.php` → `class-tgs-pos-stock-max-repository.php`
  - Đổi tên class
  - Kiểm tra table names
  - Giữ nguyên logic CRUD
- [ ] Copy `class-smr-ajax.php` → `class-tgs-pos-stock-max-ajax.php`
  - Đổi tên class
  - Đổi action names (prefix `tgs_pos_stock_max_`)
  - Giữ nguyên logic xử lý
- [ ] Copy `class-smr-xlsx-writer.php` → `class-tgs-pos-stock-max-xlsx.php`
  - Đổi tên class
  - Giữ nguyên logic xuất Excel

### Bước 4: Tạo giao diện mới
- [ ] Copy `admin-views/existing.php` → `templates/front/pos-stock-max-existing.php`
  - Thay đổi layout để phù hợp với POS layout
  - Giữ nguyên HTML structure và tabs
  - Thay CSS classes cho phù hợp với Tailwind
  - Giữ nguyên logic JS
- [ ] Copy `assets/css/smr.css` → `assets/css/pos-stock-max.css`
  - Adapt cho POS theme
- [ ] Copy `assets/js/smr-existing.js` → `assets/js/pos-stock-max.js`
  - Đổi action names
  - Giữ nguyên logic xử lý

### Bước 5: Đăng ký routes và hooks
- [ ] Sửa `include/class-tmdpos-init.php`:
  - Thêm route mới cho `pos-stock-max-existing`
  - Load các class mới
  - Enqueue assets
  - Đăng ký AJAX actions

### Bước 6: Kiểm tra database
- [ ] Xác nhận table `tgs_stock_max_requests_existing` tồn tại
- [ ] Xác nhận table `tgs_stock_max_request_items_existing` tồn tại
- [ ] Kiểm tra quyền truy cập multisite

### Bước 7: Testing
- [ ] Test trên shop: tạo phiếu, xem danh sách phiếu của mình
- [ ] Test trên kho: xem danh sách tất cả phiếu, duyệt phiếu
- [ ] Test chức năng xuất Excel
- [ ] Test phân quyền: kho không thấy nút "Tạo phiếu"

### Bước 8: Cleanup
- [ ] Xóa các comment debug
- [ ] Kiểm tra không còn reference đến code cũ
- [ ] Update version number

## Notes quan trọng

1. **KHÔNG đụng vào plugin `tgs_stock_max_registration`** - code đó hoạt động tốt
2. **Giữ nguyên logic phân quyền Kho/Shop** dựa vào JSON multisite hierarchy
3. **Sử dụng lại database tables** từ `tgs_stock_max_registration`
4. **Layout POS** cần adapt cho phù hợp: sidebar, header, mobile responsive
5. **AJAX actions** cần prefix khác: `tgs_pos_stock_max_` thay vì `tgs_smr_`

## Dependencies
- Plugin `tgs_shop_management` (plugin chính)
- Plugin `tgs_stock_max_registration` (để dùng chung database tables)
- Database tables đã được tạo bởi `tgs_stock_max_registration`
