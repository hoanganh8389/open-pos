# FIX CATEGORY FILTER - REVERT NORMALIZE

## VẤN ĐỀ

Database dùng backslash `\` làm separator (VD: `Nhóm hàng\BỈM/ TÃ`)
Tên category có thể chứa `/` (VD: "BỈM/ TÃ")
→ PHẢI dùng `\` làm separator, KHÔNG được normalize sang `/`

## CẦN SỬA 4 NƠI:

### 1. pos-settings.php - Dòng ~337: XÓA normalize trong toggleCategory

```javascript
toggleCategory(path, checked) {
    // XÓA DÒNG NÀY:
    // path = path.replace(/\\/g, '/');

    console.log('=== toggleCategory ===', path, checked);
    // ... rest of code
}
```

### 2. pos-settings.php - Dòng ~491-492: XÓA normalize khi save

```javascript
// XÓA 2 DÒNG NÀY:
// const normalizedCategories = selectedCategories.map(path => path.replace(/\\/g, '/'));

// CHỈ GIỮ:
const uniqueCategories = [...new Set(selectedCategories)];
```

### 3. pos-settings.php - Dòng ~297-305: XÓA normalize khi load categories

```javascript
this.categories = result.data.map((cat1) => ({
  ...cat1,
  // XÓA DÒNG: path: (cat1.path || '').replace(/\\/g, '/'),
  children: (cat1.children || [])
    .filter((cat2) => {
      return true;
    })
    .map((cat2) => ({
      ...cat2,
      // XÓA DÒNG: path: (cat2.path || '').replace(/\\/g, '/'),
      children: [],
    })),
}));
```

### 4. pos-tailwind.js - Dòng ~1128: XÓA normalize trong isCategoryAllowed

```javascript
isCategoryAllowed(categoryPath, depth) {
    // XÓA DÒNG NÀY:
    // categoryPath = categoryPath.replace(/\\/g, '/');

    // Nếu không có filter => hiển thị tất cả
    if (!this.selectedCategoryPaths || this.selectedCategoryPaths.length === 0) {
        // ...
    }
    // ... rest of code
}
```

### 5. pos-layout-tailwind.php - Dòng ~82: XÓA normalize trong PHP

```php
// XÓA DÒNG NÀY (nếu có):
// selectedCategoryPaths: <?php echo json_encode(array_map(function($p) { return str_replace('\\', '/', $p); }, get_option('tgs_pos_selected_categories', []))); ?>

// CHỈ GIỮ:
selectedCategoryPaths: <?php echo json_encode(get_option('tgs_pos_selected_categories', [])); ?>
```

## SAU KHI SỬA:

1. Refresh Settings page
2. Bỏ tick tất cả
3. Chỉ tick categories bạn muốn
4. Save
5. Refresh POS page
6. Kiểm tra filter hoạt động đúng
