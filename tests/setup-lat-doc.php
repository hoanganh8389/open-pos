<?php
/**
 * Dựng máy thử LÁT DỌC (open-pos-backend PHASE-002, bước L0) trên một LocalWP multisite: POS CŨ + open-pos-backend +
 * open-ketoan-bridge, mỗi blog một shop:
 *
 *   blog A  shop-a.<miền>  nối open-ketoan thử (tenant shopa): khoá + URL theo blog, nguồn phiếu = sổ POS,
 *                          chi nhánh CN01 — để bán 1 đơn và theo nó tới sổ kế toán.
 *   blog B  shop-b.<miền>  không khoá (tự quản) — để thấy blog không nối thì không gửi gì.
 *
 * Không bật POS React (lát dọc chạy POS cũ — ADR-OKT-1 D002-1). Không sửa đường bán / sổ của open-pos (I-0): script chỉ
 * tạo blog, bật plugin, tạo bảng bằng chính trình cài của từng plugin, đặt option. Chạy lại nhiều lần được. CHỈ dùng trên
 * máy dev.
 *
 * Biến môi trường:
 *   WP_HOST     miền của site chính LocalWP (mặc định thegioisua.local)
 *   OKT_URL     địa chỉ API open-ketoan thử, ví dụ http://localhost:4100 (Docker / npm run dev)
 *   OKT_KEY_A   khoá API của tenant shopa (đúng SEED_API_KEY lúc db:seed) — không in ra màn hình
 *
 * LocalWP (Windows, PowerShell):
 *   $env:OKT_URL='http://localhost:4100'; $env:OKT_KEY_A='<khoá>'
 *   php.exe -c <site>\conf\php\php.ini wp-content\plugins\tgs_pos\tests\setup-lat-doc.php
 *
 * Cron thật (WordPress chỉ chạy cron khi có lượt truy cập): để một cửa sổ chạy
 *   while ($true) { php.exe -c <ini> wp-cron.php; Start-Sleep 60 }   (hoặc: wp cron event run --due-now mỗi phút)
 */
// [2026-11-21 09:15 PM Johnny Chu - Chu Hoàng Anh] S002-2 — dựng máy thử lát dọc: 2 blog, POS cũ + open-pos-backend + bridge, khoá theo blog (I-1), không bật React.

if (php_sapi_name() !== 'cli') exit;
$_SERVER['HTTP_HOST'] = getenv('WP_HOST') ?: 'thegioisua.local';
$_SERVER['REQUEST_URI'] = '/';
// [2026-11-22 09:45 AM Johnny Chu - Chu Hoàng Anh] S002-1 — chốt an toàn: chỉ chạy ở chế độ LocalWP (tên miền .local hoặc BIZCITY_LOCALWP=1),
// để wp-config chọn CSDL local (R-MSDB-LOCAL-SAFETY). Tên miền thật sẽ trỏ CSDL thật — từ chối trước khi nạp WordPress.
if (!preg_match('/\.local(:\d+)?$/i', (string) $_SERVER['HTTP_HOST']) && getenv('BIZCITY_LOCALWP') !== '1') {
    fwrite(STDERR, "Từ chối: WP_HOST phải là tên miền LocalWP (đuôi .local) — script này chỉ dùng trên máy dev, không chạm CSDL thật.\n");
    exit(1);
}
require dirname(__DIR__, 4) . '/wp-load.php';
if (!function_exists('wp_get_environment_type') || wp_get_environment_type() !== 'local') {
    fwrite(STDERR, "Từ chối: WordPress không ở môi trường 'local' (WP_ENVIRONMENT_TYPE) — dừng, không ghi gì.\n");
    exit(1);
}
require_once ABSPATH . 'wp-admin/includes/plugin.php';
require_once ABSPATH . 'wp-admin/includes/upgrade.php';
if (!is_multisite()) { echo "Site không phải multisite.\n"; exit(1); }
wp_set_current_user(1);

// Bước con: tạo bảng trong NGỮ CẢNH của một blog (hằng tên bảng của tgs_shop_management chốt theo blog lúc nạp).
if (getenv('LAT_DOC_STEP') === 'tables') {
    $cur = get_current_blog_id();
    try {
        if (class_exists('TGS_Shop_Database')) { TGS_Shop_Database::activate(); echo "  bảng open-pos-backend cho blog {$cur}: xong\n"; }
        if (function_exists('tmdpos_run_installers')) { tmdpos_run_installers(); echo "  cài đặt open-pos cho blog {$cur}: xong\n"; }
    } catch (Throwable $e) {
        echo "  LỖI tạo bảng blog {$cur}: " . $e->getMessage() . "\n";
    }
    exit;
}

$base = preg_replace('/^www\./', '', (string) get_network()->domain);
$shops = [
    'A' => ['domain' => 'shop-a.' . $base, 'title' => 'Shop A (lát dọc — nối kế toán)'],
    'B' => ['domain' => 'shop-b.' . $base, 'title' => 'Shop B (lát dọc — tự quản)'],
];

// Plugin bắt buộc của bộ; plugin phụ bật nếu có (đường bán tiền mặt không cần chúng — research PHASE-002 doc 10 S1b).
$required = [
    'tgs_shop_management/tgs-shop-management.php',
    'tgs_pos/bizgpt-pos.php',
    'open-ketoan-bridge/open-ketoan-bridge.php',
];
$optional = [
    'tgs_selling_policy/tgs-selling-policy.php',
    'thanh-toan-chuyen-khoan/ttck.php',
    'tgs-viettel-invoice/tgs-viettel-invoice.php',
];

echo "1. Blog\n";
foreach ($shops as $k => &$s) {
    $id = get_blog_id_from_url($s['domain'], '/');
    if (!$id) {
        $id = wpmu_create_blog($s['domain'], '/', $s['title'], 1, ['public' => 0], get_current_network_id());
        if (is_wp_error($id)) { echo "  Không tạo được {$s['domain']}: " . $id->get_error_message() . "\n"; exit(1); }
        echo "  tạo blog {$id} ({$s['domain']})\n";
    } else {
        echo "  đã có blog {$id} ({$s['domain']})\n";
    }
    $s['id'] = (int) $id;
}
unset($s);

echo "2. Plugin (bật mạng)\n";
foreach (array_merge($required, $optional) as $p) {
    $must = in_array($p, $required, true);
    if (!file_exists(WP_PLUGIN_DIR . '/' . $p)) {
        echo ($must ? '  THIẾU (bắt buộc) ' : '  không có (phụ, bỏ qua) ') . "{$p}\n";
        if ($must) { $missing_required = true; }
        continue;
    }
    if (is_plugin_active_for_network($p)) { echo "  đã bật: {$p}\n"; continue; }
    try {
        $r = activate_plugin($p, '', true, false);
        echo is_wp_error($r) ? "  LỖI bật {$p}: " . $r->get_error_message() . "\n" : "  bật: {$p}\n";
    } catch (Throwable $e) {
        echo "  LỖI bật {$p}: " . $e->getMessage() . "\n";
    }
}
if (!empty($missing_required)) { echo "Thiếu plugin bắt buộc — dừng.\n"; exit(1); }

echo "3. Bảng theo blog\n";
foreach ($shops as $s) {
    putenv('LAT_DOC_STEP=tables');
    putenv('WP_HOST=' . $s['domain']);
    passthru(escapeshellarg(PHP_BINARY) . ' -c ' . escapeshellarg((string) php_ini_loaded_file()) . ' ' . escapeshellarg(__FILE__));
}
putenv('LAT_DOC_STEP');

echo "4. Cài đặt shop\n";
$url = rtrim((string) getenv('OKT_URL'), '/');
$key = (string) getenv('OKT_KEY_A');
foreach ($shops as $k => $s) {
    $b = $s['id'];
    // [2026-11-26 Võ Hoàng] Bỏ đặt cờ tgs_pos_engine = legacy (D002-1): từ 26/11 mọi shop chỉ chạy POS React, cờ không còn tác dụng.
    delete_blog_option($b, 'tgs_acc_paused');
    if ($k === 'A') {
        update_blog_option($b, 'tgs_acc_sale_source', 'pos');   // nguồn phiếu = sổ POS (S002-4)
        update_blog_option($b, 'tgs_acc_branch_code', 'CN01');  // chi nhánh mặc định của tenant db:seed (S002-5)
        if ($url !== '' && $key !== '' && class_exists('TGS_Acc_Config')) {
            $r = TGS_Acc_Config::save_blog($b, ['url' => $url, 'key' => $key, 'realtime' => '1']);
            echo is_wp_error($r) ? "  LỖI lưu kết nối blog {$b}: " . $r->get_error_message() . "\n" : "  blog {$b}: URL {$url}, khoá riêng " . TGS_Acc_Config::mask($key) . "\n";
        } else {
            echo "  blog {$b}: CHƯA có OKT_URL / OKT_KEY_A — đặt biến môi trường rồi chạy lại\n";
        }
    } else {
        delete_blog_option($b, 'tgs_acc_sale_source');
        delete_blog_option($b, 'tgs_acc_branch_code');
    }
    echo "  blog {$b} ({$k}): POS cũ" . ($k === 'A' ? ', nguồn phiếu sổ POS, chi nhánh CN01' : ', không nối kế toán') . "\n";
}

echo "5. Kiểm (S002-C0)\n";
global $wpdb;
foreach ($shops as $k => $s) {
    $p = $wpdb->get_blog_prefix($s['id']);
    foreach (['local_ledger', 'local_ledger_item', 'local_ledger_person'] as $t) {
        echo '  ' . str_pad($p . $t, 34) . ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $p . $t)) === $p . $t ? 'có' : 'KHÔNG CÓ') . "\n";
    }
}
foreach (['global_product_name', 'global_htsoft_price_list', 'global_htsoft_price_list_blog', 'global_htsoft_unit_base', 'global_htsoft_stock_convert'] as $t) {
    $t = $wpdb->base_prefix . $t;
    echo '  ' . str_pad($t, 34) . ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) === $t ? 'có' : 'KHÔNG CÓ') . "\n";
}
if (class_exists('TGS_Acc_Api_Client') && method_exists('TGS_Acc_Api_Client', 'for_blog')) {
    $a = $shops['A']['id'];
    $c = TGS_Acc_Api_Client::for_blog($a, false);
    if (!$c->ready()) {
        echo "  blog {$a}: chưa có khoá riêng — bỏ qua kiểm kết nối\n";
    } else {
        $r = $c->get('/api/v1/catalog/feed/meta', ['since' => gmdate('c')]);
        echo is_wp_error($r) ? "  blog {$a}: KHÔNG nối được kế toán — " . $r->get_error_message() . "\n" : "  blog {$a}: nối kế toán ĐƯỢC (feed/meta 200, serverTime " . ($r['data']['serverTime'] ?? '?') . ")\n";
    }
    $bb = $shops['B']['id'];
    echo "  blog {$bb}: khoá riêng " . (TGS_Acc_Api_Client::for_blog($bb, false)->ready() ? 'CÓ (không mong đợi)' : 'không có (đúng)') . "\n";
}
echo "\nXong. Tiếp: seed hàng cho blog A (open-pos-backend tools/lat-doc-seed.php), rồi `wp tgs-acc status --shop={$shops['A']['id']}`.\n";
