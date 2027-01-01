<?php
// [2026-11-25 Võ Hoàng] Kiểm TGS_POS_Stock_Max_Helper::real_target_sites() — shop thật nhận đăng ký tồn max của kho (đóng góp)
/**
 * Chạy: php tests/test-real-target-sites.php (LocalWP). Tạm dựng cây kho → shop trong site option của tgs-multisite-hierarchy,
 * kiểm kết quả rồi trả option như cũ (kể cả khi lỗi).
 *
 * [2027-01-01 Võ Hoàng] Môi trường: Cần thư mục plugin tgs-multisite-hierarchy trong wp-content/plugins (TGS_Hierarchy_Data; thiếu thì cây kho rỗng).
 * Cách dựng WP tạm + lệnh chạy: docs/view-framework/TEST-CAN-MOI-TRUONG.md.
 */
if (php_sapi_name() !== 'cli') exit;
$_SERVER['HTTP_HOST'] = getenv('WP_HOST') ?: 'thegioisua.local';
$_SERVER['REQUEST_URI'] = '/';
$dir = __DIR__;
while ($dir !== dirname($dir) && !is_file($dir . '/wp-load.php')) $dir = dirname($dir);
ob_start();
require $dir . '/wp-load.php';
ob_end_clean();

$pass = 0; $fail = 0;
function check($name, $ok, $extra = '') { global $pass, $fail; if ($ok) { $pass++; echo "PASS $name\n"; } else { $fail++; echo "FAIL $name " . substr((string) $extra, 0, 400) . "\n"; } }

if (!class_exists('TGS_POS_Stock_Max_Helper')) require_once dirname(__DIR__) . '/includes/stock-max/class-tgs-pos-stock-max-helper.php';
TGS_POS_Stock_Max_Helper::sites_info(); // nạp TGS_Hierarchy_Data (định nghĩa hằng khoá option)
$KEY = defined('TGS_HIERARCHY_OPTION_KEY') ? TGS_HIERARCHY_OPTION_KEY : 'tgs_multisite_hierarchy_data';
$saved = get_site_option($KEY, null);

// Hai blog thật của máy local: 2 làm kho, 3 làm shop con. Thêm 1 shop con đã ngừng và 1 kho con (blog không có thật → bị loại).
$blogs = array_map('intval', get_sites(['fields' => 'ids', 'number' => 50]));
$KHO = 2; $SHOP = 3;
try {
    check('máy local có blog 2 và 3', in_array($KHO, $blogs, true) && in_array($SHOP, $blogs, true), json_encode($blogs));
    update_site_option($KEY, wp_json_encode([
        'hierarchy' => [(string) $KHO => null, (string) $SHOP => $KHO, '9901' => $KHO, '9902' => $KHO, '9903' => 9902],
        'sites' => [
            (string) $KHO => ['type' => 'warehouse', 'status' => 'active'],
            (string) $SHOP => ['type' => 'shop', 'status' => 'active'],
            '9901' => ['type' => 'shop', 'status' => 'inactive'],
            '9902' => ['type' => 'warehouse', 'status' => 'active'],
            '9903' => ['type' => 'shop', 'status' => 'active'],
        ],
        'version' => '1.0.0',
    ]));

    $r = TGS_POS_Stock_Max_Helper::real_target_sites($KHO, false);
    $ids = array_map(static function ($s) { return $s['blog_id']; }, $r);
    check('kho → chỉ shop con thật đang hoạt động (bỏ shop ngừng, bỏ kho con, bỏ blog không có thật)', $ids === [$SHOP], json_encode($r, JSON_UNESCAPED_UNICODE));
    $one = $r[0] ?? [];
    check('mỗi phần tử có blog_id, name, code, is_fake = 0 (đúng chỗ gọi đọc)', isset($one['blog_id'], $one['name'], $one['code']) && $one['is_fake'] === 0 && $one['name'] !== '', json_encode($one, JSON_UNESCAPED_UNICODE));
    $self = TGS_POS_Stock_Max_Helper::real_target_sites($KHO, true);
    check('include_self → có cả kho gốc', in_array($KHO, array_column($self, 'blog_id'), true) && in_array($SHOP, array_column($self, 'blog_id'), true), json_encode(array_column($self, 'blog_id')));
    check('shop không có con → rỗng', TGS_POS_Stock_Max_Helper::real_target_sites($SHOP, false) === []);

    // Màn "Đăng ký max hàng mới" (handler cũ trước đây lỗi PHP): payload danh sách shop của kho.
    switch_to_blog($KHO);
    $payload = class_exists('TGS_POS_Stock_Max_New_Repository') ? TGS_POS_Stock_Max_New_Repository::available_shops_payload() : null;
    restore_current_blog();
    check('available_shops_payload của kho chạy được, có shop con', is_array($payload) && array_column($payload['real_shops'] ?? [], 'blog_id') === [$SHOP], json_encode($payload, JSON_UNESCAPED_UNICODE));

    update_site_option($KEY, '{}');
    check('không có cây → mảng rỗng, không lỗi', TGS_POS_Stock_Max_Helper::real_target_sites($KHO, false) === []);
} finally {
    if ($saved === null) delete_site_option($KEY); else update_site_option($KEY, $saved);
}
check('đã trả option cây như cũ', get_site_option($KEY, null) === $saved);

echo "\nKết quả: $pass PASS, $fail FAIL\n";
exit($fail ? 1 : 0);
