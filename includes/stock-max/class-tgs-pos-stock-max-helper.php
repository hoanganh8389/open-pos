<?php

if (!defined('ABSPATH')) {
    exit;
}

class TGS_POS_Stock_Max_Helper
{
    private static $blog_site_code_cache = [];
    private static $blog_site_code_column_exists = null;
    private static $blog_web_label_cache = [];

    public static function table($suffix)
    {
        global $wpdb;
        return $wpdb->base_prefix . 'global_stock_max_' . $suffix;
    }

    public static function ensure_global_product_source()
    {
        if (class_exists('TGS_Global_Product_Source') && defined('TGS_TABLE_GLOBAL_PRODUCT_NAME')) {
            return true;
        }

        $shop_plugin_dir = defined('TGS_SHOP_PLUGIN_DIR')
            ? TGS_SHOP_PLUGIN_DIR
            : WP_PLUGIN_DIR . '/tgs_shop_management/';

        if (!defined('TGS_TABLE_GLOBAL_PRODUCT_NAME')) {
            $constants_file = $shop_plugin_dir . 'includes/class-tgs-constants.php';
            if (file_exists($constants_file)) {
                require_once $constants_file;
                if (class_exists('TGS_Shop_Constants')) {
                    TGS_Shop_Constants::init();
                }
            }
        }

        if (!class_exists('TGS_Global_Product_Source')) {
            $source_file = $shop_plugin_dir . 'functions/class-tgs-global-product-source.php';
            if (file_exists($source_file)) {
                require_once $source_file;
            }
        }

        return class_exists('TGS_Global_Product_Source') && defined('TGS_TABLE_GLOBAL_PRODUCT_NAME');
    }

    public static function global_product_table()
    {
        self::ensure_global_product_source();
        return tgs_catalog_table('product'); // [2026-11-23 11:59 PM Johnny Chu - Chu Hoàng Anh] SW1-8 — bảng danh mục theo cờ của blog (tgs_catalog_table)
    }

    public static function global_product_table_exists()
    {
        global $wpdb;

        $table = self::global_product_table();
        if ($table === '') {
            return false;
        }

        if (class_exists('TGS_Global_Product_Source') && method_exists('TGS_Global_Product_Source', 'table_exists')) {
            return TGS_Global_Product_Source::table_exists($table);
        }

        return $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table;
    }

    public static function normalize_global_product($product)
    {
        if (empty($product)) {
            return null;
        }

        $product = is_array($product) ? $product : (array) $product;
        $sku = (string) ($product['global_product_sku'] ?? '');

        // Giá hiển thị lấy theo BẢNG GIÁ của website (ĐVT nhỏ nhất), không dùng
        // giá ở bảng sản phẩm global. Chưa khai trong bảng giá ⇒ 0.
        $price = 0.0;
        if ($sku !== '' && class_exists('TGS_POS_Price_List')) {
            $pricing = TGS_POS_Price_List::pricing_for_sku($sku);
            $price = (float) $pricing['price'];
        }

        return [
            'global_product_name_id' => (int) ($product['global_product_name_id'] ?? 0),
            'global_product_sku' => $sku,
            'global_product_name' => (string) ($product['global_product_name'] ?? ''),
            'global_product_thumbnail' => (string) ($product['global_product_thumbnail'] ?? ''),
            'global_product_barcode_main' => (string) ($product['global_product_barcode_main'] ?? ''),
            'global_product_price_after_tax' => $price,
        ];
    }

    public static function now()
    {
        return current_time('mysql');
    }

    public static function verify_nonce()
    {
        $nonce = sanitize_text_field($_POST['nonce'] ?? '');
        if (!wp_verify_nonce($nonce, 'tmd_pos_nonce')) {
            wp_send_json_error(['message' => 'Phiên làm việc không hợp lệ.'], 403);
        }
    }

    public static function current_blog_name()
    {
        return self::site_name(get_current_blog_id());
    }

    public static function site_name($blog_id)
    {
        $blog_id = (int) $blog_id;
        if ($blog_id < 0) {
            return 'Shop demo ' . str_pad((string) abs($blog_id), 2, '0', STR_PAD_LEFT);
        }

        $sites_info = self::sites_info();
        if (isset($sites_info[$blog_id]['name']) && $sites_info[$blog_id]['name'] !== '') {
            return (string) $sites_info[$blog_id]['name'];
        }

        $name = TGS_POS_Site::opt($blog_id, 'blogname');
        return $name ? (string) $name : 'Site #' . $blog_id;
    }

    public static function site_code($blog_id, $site_info = [])
    {
        $blog_id = (int) $blog_id;
        if ($blog_id < 0) {
            return 'DEMO' . str_pad((string) abs($blog_id), 2, '0', STR_PAD_LEFT);
        }

        $blogs_table_code = self::site_code_from_blogs_table($blog_id);
        if ($blogs_table_code !== '') {
            return $blogs_table_code;
        }

        $custom = isset($site_info['custom_data']) && is_array($site_info['custom_data'])
            ? $site_info['custom_data']
            : [];

        foreach (['code', 'site_code', 'shop_code', 'ma_shop', 'warehouse_code'] as $key) {
            if (!empty($site_info[$key])) {
                return (string) $site_info[$key];
            }
            if (!empty($custom[$key])) {
                return (string) $custom[$key];
            }
        }

        return (string) $blog_id;
    }

    public static function prime_site_code_cache($blog_ids)
    {
        global $wpdb;

        if (empty($wpdb->blogs)) {
            return;
        }

        $blog_ids = array_values(array_unique(array_filter(array_map('intval', (array) $blog_ids), static function ($blog_id) {
            return $blog_id > 0;
        })));

        $missing = array_values(array_filter($blog_ids, static function ($blog_id) {
            return !array_key_exists($blog_id, self::$blog_site_code_cache);
        }));

        if (empty($missing)) {
            return;
        }

        if (self::$blog_site_code_column_exists === null) {
            $blogs_table = esc_sql($wpdb->blogs);
            self::$blog_site_code_column_exists = (bool) $wpdb->get_var("SHOW COLUMNS FROM {$blogs_table} LIKE 'tgs_site_code'");
        }

        if (!self::$blog_site_code_column_exists) {
            foreach ($missing as $blog_id) {
                self::$blog_site_code_cache[$blog_id] = '';
            }
            return;
        }

        $blogs_table = esc_sql($wpdb->blogs);
        $placeholders = implode(',', array_fill(0, count($missing), '%d'));
        $rows = (array) $wpdb->get_results($wpdb->prepare(
            "SELECT blog_id, tgs_site_code FROM {$blogs_table} WHERE blog_id IN ({$placeholders})",
            ...$missing
        ), ARRAY_A);

        foreach ($missing as $blog_id) {
            self::$blog_site_code_cache[$blog_id] = '';
        }

        foreach ($rows as $row) {
            $row_blog_id = isset($row['blog_id']) ? (int) $row['blog_id'] : 0;
            if ($row_blog_id > 0) {
                self::$blog_site_code_cache[$row_blog_id] = trim((string) ($row['tgs_site_code'] ?? ''));
            }
        }
    }

    public static function site_code_from_blogs_table($blog_id)
    {
        $blog_id = (int) $blog_id;
        if ($blog_id <= 0) {
            return '';
        }

        self::prime_site_code_cache([$blog_id]);
        return self::$blog_site_code_cache[$blog_id] ?? '';
    }

    public static function site_web_label($blog_id)
    {
        $blog_id = (int) $blog_id;
        if ($blog_id <= 0) {
            return '';
        }

        if (array_key_exists($blog_id, self::$blog_web_label_cache)) {
            return self::$blog_web_label_cache[$blog_id];
        }

        $site = function_exists('get_site') ? get_site($blog_id) : null;
        if (!$site && function_exists('get_blog_details')) {
            $site = TGS_POS_Site::details($blog_id);
        }

        $domain = isset($site->domain) ? trim((string) $site->domain) : '';
        $path = isset($site->path) ? trim((string) $site->path) : '';
        $label = trim($domain . $path);
        $label = $label !== '' ? rtrim($label, '/') : '';

        self::$blog_web_label_cache[$blog_id] = $label;
        return $label;
    }

    public static function sites_info()
    {
        if (!class_exists('TGS_Hierarchy_Data')) {
            $hierarchy_file = WP_PLUGIN_DIR . '/tgs-multisite-hierarchy/includes/class-hierarchy-data.php';
            $main_file = WP_PLUGIN_DIR . '/tgs-multisite-hierarchy/tgs-multisite-hierarchy.php';
            if (!defined('TGS_HIERARCHY_OPTION_KEY')) {
                define('TGS_HIERARCHY_OPTION_KEY', 'tgs_multisite_hierarchy_data');
            }
            if (!defined('TGS_HIERARCHY_VERSION')) {
                define('TGS_HIERARCHY_VERSION', '1.0.0');
            }
            if (file_exists($hierarchy_file)) {
                require_once $hierarchy_file;
            } elseif (file_exists($main_file)) {
                require_once $main_file;
            }
        }

        if (class_exists('TGS_Hierarchy_Data')) {
            $sites = TGS_Hierarchy_Data::get_sites_info();
            return is_array($sites) ? $sites : [];
        }

        return [];
    }

    public static function hierarchy()
    {
        self::sites_info();
        if (class_exists('TGS_Hierarchy_Data')) {
            $hierarchy = TGS_Hierarchy_Data::get_hierarchy();
            return is_array($hierarchy) ? $hierarchy : [];
        }

        return [];
    }

    public static function descendants($blog_id)
    {
        $blog_id = (int) $blog_id;
        self::sites_info();
        if (class_exists('TGS_Hierarchy_Data')) {
            $descendants = TGS_Hierarchy_Data::get_all_descendants($blog_id);
            return array_values(array_unique(array_map('intval', (array) $descendants)));
        }

        return [];
    }

    public static function children_count_map()
    {
        $hierarchy = self::hierarchy();
        $count = [];
        foreach ($hierarchy as $bid => $parent_id) {
            if ($parent_id === null || $parent_id === '' || (int) $parent_id === 0) {
                continue;
            }
            $parent_id = (int) $parent_id;
            $count[$parent_id] = isset($count[$parent_id]) ? $count[$parent_id] + 1 : 1;
        }
        return $count;
    }

    public static function is_warehouse_blog($blog_id)
    {
        $blog_id = (int) $blog_id;
        $sites_info = self::sites_info();
        $children_count = self::children_count_map();
        $type = isset($sites_info[$blog_id]['type']) ? strtolower((string) $sites_info[$blog_id]['type']) : '';

        return in_array($type, ['warehouse', 'kho', 'branch', 'chi_nhanh'], true)
            || !empty($children_count[$blog_id]);
    }

    /**
     * [2026-11-25 Võ Hoàng] Shop thật nhận đăng ký tồn max của một kho (đóng góp).
     * Hàm này được gọi từ 04/07 (đăng ký max hàng mới: danh sách shop, tạo phiếu; quyền kho; danh sách shop kho thấy) nhưng chưa từng
     * được định nghĩa → lỗi PHP. Viết theo chỗ gọi: mỗi phần tử có blog_id, name, code, is_fake (shop thật = 0).
     *
     * Lấy cây kho → shop của plugin tgs-multisite-hierarchy: mọi hậu duệ của kho, bỏ kho con (kho không bán — nhận max là shop),
     * bỏ site đã ngừng (status khác active ở cây, hoặc site WP đã xoá / lưu trữ / spam). Không có plugin cây → mảng rỗng.
     *
     * @param int  $blog_id      Kho (blog) gốc.
     * @param bool $include_self Kèm chính blog gốc (không lọc kho cho chính nó).
     * @return array<int, array{blog_id:int, name:string, code:string, is_fake:int}>
     */
    public static function real_target_sites($blog_id, $include_self = false)
    {
        $blog_id = (int) $blog_id;
        $info = self::sites_info();
        $ids = self::descendants($blog_id);
        if ($include_self && $blog_id > 0) {
            array_unshift($ids, $blog_id);
        }

        $out = [];
        foreach (array_values(array_unique(array_map('intval', $ids))) as $id) {
            if ($id <= 0 || ($id === $blog_id && !$include_self)) {
                continue;
            }
            $site_info = isset($info[$id]) && is_array($info[$id]) ? $info[$id] : [];
            $status = strtolower(trim((string) ($site_info['status'] ?? 'active')));
            if ($status !== '' && $status !== 'active') {
                continue;
            }
            if (function_exists('get_site')) {
                $site = get_site($id);
                if (!$site || (int) $site->deleted || (int) $site->archived || (int) $site->spam) {
                    continue;
                }
            }
            if ($id !== $blog_id && self::is_warehouse_blog($id)) {
                continue;
            }
            $out[] = [
                'blog_id' => $id,
                'name' => (string) self::site_name($id),
                'code' => (string) self::site_code($id, $site_info),
                'is_fake' => 0,
            ];
        }

        usort($out, static function ($a, $b) {
            return strnatcasecmp($a['code'] !== '' ? $a['code'] : $a['name'], $b['code'] !== '' ? $b['code'] : $b['name']);
        });

        return $out;
    }

    public static function status_label($status)
    {
        $map = [
            'submitted' => 'Chờ kho duyệt',
            'approved' => 'Đã duyệt',
            'cancelled' => 'Đã hủy',
            'applied' => 'Đã cập nhật max',
        ];

        return $map[$status] ?? (string) $status;
    }

    public static function format_decimal($value)
    {
        if ($value === null || $value === '') {
            return '';
        }

        $num = (float) $value;
        if (floor($num) === $num) {
            return (string) (int) $num;
        }

        return rtrim(rtrim(number_format($num, 3, '.', ''), '0'), '.');
    }

    public static function normalize_qty($value)
    {
        if ($value === '' || $value === null) {
            return null;
        }

        if (is_string($value)) {
            $value = str_replace(',', '.', trim($value));
        }

        if (!is_numeric($value)) {
            return false;
        }

        $num = (float) $value;
        if ($num < 0) {
            return false;
        }

        return $num;
    }
}
