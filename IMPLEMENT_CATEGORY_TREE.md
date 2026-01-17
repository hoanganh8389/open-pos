# Implementation: POS Category Tree Filter

**Ngày thực hiện:** 2026-01-17  
**Tác giả:** AI Assistant (Antigravity)  
**Phiên bản:** 1.0

---

## 📋 Mục đích

Chuyển đổi hệ thống lọc danh mục trong POS từ:

- **Cũ:** Sử dụng bảng `local_product_cat` với quan hệ cha-con qua `local_cat_parent_id`
- **Mới:** Sử dụng bảng global `wp_global_product_cat` với cấu trúc path (`global_product_cat_path`)

### Lợi ích:

1. **Thống nhất dữ liệu:** Sử dụng danh mục toàn cục (`wp_global_product_cat`) cho toàn bộ multisite
2. **Lọc sản phẩm theo cây:** Khi chọn danh mục cha, hiển thị TẤT CẢ sản phẩm của danh mục đó và các danh mục con
3. **Giao diện cây collapsible:** Cho phép mở/đóng các nhánh danh mục để dễ điều hướng

---

## 🔧 Các file đã chỉnh sửa

### 1. `functions/ajax/class-tgs-pos-ajax-product.php`

#### Hàm `get_categories()` (line ~459-490)

**Mục đích:** Lấy danh sách danh mục dạng cây đệ quy

**Logic mới:**

```php
// Sử dụng TGS_Global_Category_Helper từ plugin tgs_shop_management
if (class_exists('TGS_Global_Category_Helper')) {
    $tree = TGS_Global_Category_Helper::build_category_tree(false);
    $formatted_tree = self::format_category_tree_for_pos($tree);
    wp_send_json_success($formatted_tree);
}
```

**Format trả về:**

```json
[
  {
    "id": 123,
    "code": "Sữa bột",
    "name": "Sữa bột",
    "path": "Nhóm hàng\\Sữa bột",
    "is_virtual": false,
    "has_children": true,
    "children": [
      {
        "id": 456,
        "code": "Ensure",
        "name": "Ensure",
        "path": "Nhóm hàng\\Sữa bột\\Ensure",
        "is_virtual": false,
        "has_children": false,
        "children": []
      }
    ]
  }
]
```

#### Hàm `get_products_by_category()` (line ~527-605)

**Mục đích:** Lọc sản phẩm theo danh mục, bao gồm cả sản phẩm của danh mục con

**Logic mới:**

```php
// Nhận category_path thay vì cat_id
$category_path = sanitize_text_field($_POST['category_path'] ?? '');

// Sử dụng LIKE để lấy cả sản phẩm của danh mục con
if (!empty($category_path)) {
    $backslash = chr(92); // Ký tự \
    $like_pattern = $wpdb->esc_like($category_path . $backslash) . '%';

    $sql = $wpdb->prepare(
        "SELECT ... FROM $product_table
         WHERE (is_deleted = 0 OR is_deleted IS NULL)
         AND (local_product_category_path = %s OR local_product_category_path LIKE %s)
         ORDER BY local_product_name ASC
         LIMIT 200",
        $category_path,  // Sản phẩm của danh mục hiện tại
        $like_pattern    // Sản phẩm của danh mục con
    );
}
```

**Ví dụ:**

- Chọn danh mục có path: `Nhóm hàng\Sữa bột`
- Query sẽ lấy:
  - Sản phẩm có `local_product_category_path = 'Nhóm hàng\Sữa bột'`
  - Sản phẩm có `local_product_category_path LIKE 'Nhóm hàng\Sữa bột\%'` (bao gồm `Nhóm hàng\Sữa bột\Ensure`, `Nhóm hàng\Sữa bột\Abbott\Similac`, etc.)

---

### 2. `assets/js/pos-tailwind.js`

#### State mới (line ~944-948)

```javascript
// Trạng thái mở/đóng của các danh mục (lưu theo path)
expandedCategories: {},

// Danh mục đang chọn (lưu path thay vì id)
selectedCategoryPath: '',
```

#### Hàm mới

| Hàm                                  | Mục đích                                                                        |
| ------------------------------------ | ------------------------------------------------------------------------------- |
| `toggleCategory(path)`               | Toggle mở/đóng danh mục theo path                                               |
| `isCategoryExpanded(path)`           | Kiểm tra danh mục có đang mở không                                              |
| `getFlattenedCategories()`           | Flatten cây thành danh sách phẳng với depth, chỉ bao gồm các node đang expanded |
| `hasMatchingDescendant(nodes, term)` | Kiểm tra đệ quy có node con nào match search term không                         |
| `buildCategoryTreeFlat(categories)`  | Fallback: build tree từ dạng flat cũ (có parent_id)                             |

#### Hàm đã cập nhật

| Hàm                                       | Thay đổi                                                         |
| ----------------------------------------- | ---------------------------------------------------------------- |
| `loadCategories()`                        | Nhận diện dạng cây mới (có children) hoặc flat cũ (có parent_id) |
| `loadCategoryProducts(catId, catPath)`    | Nhận thêm param `catPath`, gửi `category_path` đến backend       |
| `getCategoryName(catIdOrPath)`            | Tìm tên theo path hoặc id                                        |
| `selectCategoryFromModal(catId, catPath)` | Nhận thêm param `catPath`                                        |
| `filteredCategoryTree()`                  | Lọc đệ quy trong cây, giữ lại cả parent của node match           |

---

### 3. `templates/front/pos-layout-tailwind.php`

#### Sidebar danh mục (line ~325-390)

**Visual Hierarchy Design:**

| Cấp (depth) | Border Left  | Margin Left  | Font                        | Background       |
| ----------- | ------------ | ------------ | --------------------------- | ---------------- |
| 0 (root)    | 4px cyan-500 | 0            | semibold, text-sm, gray-900 | gradient cyan-50 |
| 1           | 2px cyan-300 | 16px (ml-4)  | medium, text-sm, gray-700   | transparent      |
| 2           | 2px cyan-200 | 32px (ml-8)  | normal, text-xs, gray-600   | transparent      |
| 3+          | 1px gray-200 | 48px (ml-12) | normal, text-xs, gray-600   | transparent      |

**Ví dụ hiển thị:**

```
┃ 📁 Nhóm hàng                      [15]    ← depth 0: border đậm, bg gradient
  │ 📁 BỈM                          [3]     ← depth 1: border nhạt hơn, ml-4
    │ 📁 BỈM/ TÃ                            ← depth 2: border nhạt hơn nữa, ml-8
      │ 📄 Pampers                          ← depth 3: border gray, ml-12
    │ 📄 Bỉm/ Tã
```

---

#### Modal danh mục mobile (line ~2194-2251)

Tương tự sidebar với expand/collapse, dùng cho tablet/mobile.

---

## 📊 Cấu trúc dữ liệu

### Bảng `wp_global_product_cat`

| Column                    | Type    | Mô tả                                 |
| ------------------------- | ------- | ------------------------------------- |
| `global_product_cat_id`   | INT     | Primary key                           |
| `global_product_cat_code` | VARCHAR | Mã danh mục (tên ngắn)                |
| `global_product_cat_name` | VARCHAR | Tên đầy đủ                            |
| `global_product_cat_path` | VARCHAR | Đường dẫn phân cấp, separator là `\`  |
| `blog_id_active`          | INT     | -1 = tất cả blog, hoặc ID blog cụ thể |
| `is_deleted`              | TINYINT | 0 = active, 1 = deleted               |

**Ví dụ path:**

```
Nhóm hàng
Nhóm hàng\Sữa bột
Nhóm hàng\Sữa bột\Ensure
Nhóm hàng\Sữa bột\Abbott
Nhóm hàng\Sữa bột\Abbott\Similac
```

### Bảng `wp_X_local_product_name`

| Column                        | Type    | Mô tả                                                               |
| ----------------------------- | ------- | ------------------------------------------------------------------- |
| `local_product_category_path` | VARCHAR | Path danh mục của sản phẩm, phải khớp với `global_product_cat_path` |

---

## 🔗 Dependency

Plugin `tgs_pos` phụ thuộc vào class `TGS_Global_Category_Helper` từ plugin `tgs_shop_management`:

```
tgs_shop_management/
└── functions/
    └── class-tgs-global-category-helper.php
        ├── build_category_tree()
        ├── get_all_categories_for_tree()
        ├── split_path()
        ├── get_parent_path()
        └── get_products_by_category_path()
```

**Fallback:** Nếu class không tồn tại, sử dụng bảng `local_product_cat` như cũ.

---

## ✅ Test Cases

### 1. Hiển thị danh mục

- [ ] Danh mục root (level 0) hiển thị mặc định
- [ ] Click mũi tên → mở/đóng children
- [ ] Icon đúng: 📂 có con, 📄 không có con
- [ ] Danh mục virtual hiển thị italic

### 2. Lọc sản phẩm

- [ ] Click "Tất cả danh mục" → hiển thị tất cả sản phẩm
- [ ] Click danh mục lá → hiển thị sản phẩm của danh mục đó
- [ ] Click danh mục cha → hiển thị sản phẩm của danh mục đó + TẤT CẢ con

### 3. Tìm kiếm danh mục

- [ ] Gõ search → lọc danh mục theo tên
- [ ] Parent của kết quả match được giữ lại
- [ ] Tự động expand để hiển thị kết quả

### 4. Mobile/Tablet

- [ ] Modal danh mục hiển thị đúng
- [ ] Expand/collapse hoạt động trong modal
- [ ] Chọn danh mục → đóng modal + load sản phẩm

---

## 📝 Ghi chú

1. **Separator path:** Sử dụng `\` (backslash). Trong PHP dùng `chr(92)` để tránh escape issues.

2. **Virtual nodes:** Khi path `A\B\C` tồn tại nhưng `A\B` không có trong DB → tự động tạo virtual node cho `A\B` với `id = 0` và `is_virtual = true`.

3. **Performance:** Với ~1500 danh mục, `TGS_Global_Category_Helper` có cơ chế cache (`$categories_cache`, `$tree_cache`) để tránh query lặp lại.

4. **Backward compatibility:** Nếu `TGS_Global_Category_Helper` không tồn tại, fallback về cách cũ dùng `local_product_cat`.
