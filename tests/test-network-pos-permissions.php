<?php
/**
 * [2026-12-22] RULE-7-F2 — trang quản trị mạng "POS Site Permissions".
 *
 * Chạy độc lập, không cần WordPress: php tests/test-network-pos-permissions.php
 * Kiểm: menu + trang dùng manage_network_options; người không có quyền nhận 403 trước khi đọc dữ liệu;
 * trang liệt kê đủ cửa hàng, trạng thái bật/tắt, số người được cấp quyền, link sang trang phân quyền của site;
 * tên cửa hàng / tên miền được escape; tệp view tồn tại (trước đây include tệp chưa từng có → trang trống).
 */
if (PHP_SAPI !== 'cli') exit;

define('ABSPATH', __DIR__ . '/');
define('TMDPOS_PLUGIN_PATH', dirname(__DIR__) . '/');
define('ARRAY_A', 'ARRAY_A');

$GLOBALS['caps'] = [];
$GLOBALS['menus'] = [];
$GLOBALS['queries'] = 0;

class Tgs_Test_Die extends Exception {}

function add_action(...$a) {}
function add_submenu_page($parent, $title, $menu, $cap, $slug, $cb) { $GLOBALS['menus'][] = compact('parent', 'cap', 'slug'); }
function current_user_can($cap) { return in_array($cap, $GLOBALS['caps'], true); }
function is_super_admin() { return in_array('super', $GLOBALS['caps'], true); }
function wp_die($msg = '', $title = '', $args = []) { throw new Tgs_Test_Die(($args['response'] ?? 500) . ' ' . $msg); }
function esc_html($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }
function esc_attr($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }
function esc_url($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }
function number_format_i18n($n) { return number_format((float) $n); }
function get_admin_url($id, $path) { return "https://net.test/site$id/wp-admin/$path"; }

class Fake_WPDB {
    public $base_prefix = 'wp_';
    public function get_results($sql, $mode) {
        $GLOBALS['queries']++;
        if (strpos($sql, 'GROUP BY site_id') === false) throw new RuntimeException('unexpected query ' . $sql);
        return [['site_id' => '2', 'total' => '3'], ['site_id' => '5', 'total' => '1']];
    }
}
$GLOBALS['wpdb'] = new Fake_WPDB();

class TGS_POS_Site {
    public static $opts = [
        2 => ['blogname' => 'Shop <b>Hai</b>', 'tgs_pos_permission_enabled' => true],
        3 => ['blogname' => 'Shop Ba', 'tgs_pos_permission_enabled' => false],
        5 => ['blogname' => 'Shop "Năm"', 'tgs_pos_permission_enabled' => true],
    ];
    public static function sites($args) {
        return [
            (object) ['blog_id' => 2, 'domain' => 'hai.test', 'path' => '/'],
            (object) ['blog_id' => 3, 'domain' => 'ba.test', 'path' => '/<script>/'],
            (object) ['blog_id' => 5, 'domain' => 'nam.test', 'path' => '/'],
        ];
    }
    public static function opt($id, $key, $default = false) { return self::$opts[$id][$key] ?? $default; }
    public static function set($id, $key, $value) { self::$opts[$id][$key] = $value; return true; }
}

require TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-site-permission.php';

$pass = 0;
function expect($ok, $label) { global $pass; if (!$ok) { echo "FAIL $label\n"; exit(1); } $pass++; echo "PASS $label\n"; }

$perm = TGS_POS_Site_Permission::get_instance();

expect(is_file(TMDPOS_PLUGIN_PATH . 'includes/admin-views/network-pos-permissions.php'), 'network view file exists (was never committed before)');

$perm->add_network_admin_menu();
$menu = $GLOBALS['menus'][0] ?? [];
expect(($menu['parent'] ?? '') === 'settings.php' && ($menu['slug'] ?? '') === 'tgs-pos-site-permissions', 'network submenu keeps slug settings.php > tgs-pos-site-permissions');
expect(($menu['cap'] ?? '') === 'manage_network_options', 'network submenu requires manage_network_options');

function render_as(array $caps) {
    $GLOBALS['caps'] = $caps;
    ob_start();
    try {
        TGS_POS_Site_Permission::get_instance()->render_network_admin_page();
        return ['ok', ob_get_clean()];
    } catch (Tgs_Test_Die $e) {
        ob_end_clean();
        return ['die', $e->getMessage()];
    }
}

$GLOBALS['queries'] = 0;
[$kind, $msg] = render_as(['manage_network']);
expect($kind === 'die' && strpos($msg, '403') === 0, 'manage_network without manage_network_options gets 403');
[$kind, $msg] = render_as([]);
expect($kind === 'die' && strpos($msg, '403') === 0, 'user without capability gets 403');
expect($GLOBALS['queries'] === 0, 'denied render reads no permission data');

[$kind, $html] = render_as(['manage_network_options']);
expect($kind === 'ok', 'network admin renders the page');
expect(substr_count($html, '<tr data-site-id=') === 3, 'one row per site (3)');
expect(strpos($html, 'Shop &lt;b&gt;Hai&lt;/b&gt;') !== false && strpos($html, '<b>Hai</b>') === false, 'site name is escaped');
expect(strpos($html, '<script>') === false && strpos($html, '/&lt;script&gt;/') !== false, 'domain path is escaped');
expect(strpos($html, 'Shop &quot;Năm&quot;') !== false, 'quotes in site name are escaped');

preg_match_all('/<tr data-site-id="(\d+)">(.*?)<\/tr>/s', $html, $rows, PREG_SET_ORDER);
$by = [];
foreach ($rows as $r) $by[(int) $r[1]] = $r[2];
expect(strpos($by[2], 'BẬT') !== false && preg_match('/<td>3<\/td>/', $by[2]), 'site 2: permission ON, 3 users');
expect(strpos($by[3], 'TẮT') !== false && preg_match('/<td>0<\/td>/', $by[3]), 'site 3: permission OFF, 0 users');
expect(strpos($by[5], 'BẬT') !== false && preg_match('/<td>1<\/td>/', $by[5]), 'site 5: permission ON, 1 user');
expect(strpos($by[3], 'https://net.test/site3/wp-admin/admin.php?page=tgs-pos-site-permission') !== false, 'manage link targets the site permission page of that site');
expect(strpos($html, 'nonce') === false && strpos($html, '<form') === false && strpos($html, '<script') === false, 'overview is read-only (no forms, no scripts, no nonce exposure)');

expect($perm->count_allowed_users_by_site() === [2 => 3, 5 => 1], 'count_allowed_users_by_site groups by site');

echo "$pass passed\n";
