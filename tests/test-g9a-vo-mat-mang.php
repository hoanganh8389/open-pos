<?php
if (PHP_SAPI !== 'cli') exit;
// [2026-12-26 Võ Hoàng] G9a — trang vỏ máy bán: service worker giữ vỏ khi mất mạng chỉ cho shop nguồn `local` (đóng góp)
/**
 * Kiểm TGS_POS_React_Shell (kế hoạch KE-HOACH-DOC-LAP-KE-TOAN G9a / T3) trên WordPress multisite TẠM (site 2 = shop thử):
 *  - BOOT của shop nguồn `local` có offlineWorker (/pos/offline-sw.js) + offlineAssets (mọi tệp của bản dựng, theo manifest Vite);
 *  - shop nguồn ketoan (mặc định): BOOT KHÔNG có hai khoá đó (React không đăng ký service worker — trước / sau như nhau);
 *  - /pos/offline-sw.js trả đúng tệp dist/pos-offline-sw.js; thiếu tệp → 404.
 * Dùng bản dựng giả ở thư mục tạm (TGS_POS_REACT_DIST_DIR), không đụng react/dist. Shop trả về nguồn cũ.
 *
 *   POS_SECURITY_DISPOSABLE=1 php <WP>/wp-content/plugins/tgs_pos/tests/test-g9a-vo-mat-mang.php
 */
$DIST = rtrim(str_replace('\\', '/', sys_get_temp_dir()), '/') . '/g9a-dist-' . getmypid();
define('TGS_POS_REACT_DIST_DIR', $DIST);
require __DIR__ . '/g5-test-lib.php';

$SITE = (int) (getenv('POS_SITE') ?: 2);
if (!is_multisite() || !get_site($SITE) || !method_exists('TGS_POS_React_Shell', 'offline_assets')) {
    fwrite(STDERR, "Cần multisite có site $SITE và tgs_pos có G9a (TGS_POS_React_Shell::offline_assets).\n");
    exit(2);
}
$R = 'TGS_POS_React_Shell';

// Bản dựng giả.
@mkdir($DIST . '/.vite', 0777, true);
file_put_contents($DIST . '/.vite/manifest.json', wp_json_encode([
    'index.html' => ['file' => 'assets/index-AAA.js', 'css' => ['assets/index-BBB.css'], 'isEntry' => true],
    'src/features/sale/SaleScreen.tsx' => ['file' => 'assets/SaleScreen-CCC.js', 'assets' => ['assets/logo-DDD.webp']],
    'evil' => ['file' => '../wp-config.php', 'css' => ['http://x/y.css']],
    'dup' => ['file' => 'assets/index-AAA.js'],
]));
file_put_contents($DIST . '/pos-offline-sw.js', "/* sw thử */ self.addEventListener('fetch', () => {})\n");

/* ---------------- danh sách tệp ---------------- */
$assets = $R::offline_assets();
$base = untrailingslashit(wp_make_link_relative(TMDPOS_PLUGIN_URL . 'react/dist')) . '/';
check('offline_assets: đủ tệp điểm vào, CSS, màn tải sau, tài nguyên; không trùng', $assets === [$base . 'assets/index-AAA.js', $base . 'assets/index-BBB.css', $base . 'assets/SaleScreen-CCC.js', $base . 'assets/logo-DDD.webp'], $assets);
check('offline_assets: bỏ đường lạ (../, http://)', !array_filter($assets, function ($a) { return strpos($a, '..') !== false || strpos($a, 'http') !== false; }));

/* ---------------- BOOT theo nguồn ---------------- */
switch_to_blog($SITE);
$before = TGS_POS_Site::opt($SITE, 'tgs_pos_source_mode', null);
$uid = g5_user('g9a_vo', [$SITE => 'administrator']);
wp_set_current_user($uid);

function g9a_boot()
{
    $m = new ReflectionMethod('TGS_POS_React_Shell', 'render_shell');
    $m->setAccessible(true);
    ob_start();
    $m->invoke(null);
    $html = (string) ob_get_clean();
    if (!preg_match('#window\.__POS_BOOT__ = (\{.*?\});</script>#s', $html, $mm)) return null;
    return json_decode($mm[1], true);
}

g5_mode($SITE, null);
$k = g9a_boot();
check('ketoan (mặc định): BOOT không có offlineWorker / offlineAssets', is_array($k) && ($k['sourceMode'] ?? '') === 'ketoan' && !isset($k['offlineWorker']) && !isset($k['offlineAssets']), $k ? array_keys($k) : 'không đọc được BOOT');

g5_mode($SITE, 'local');
$l = g9a_boot();
$pos = untrailingslashit(wp_make_link_relative(home_url('/pos/')));
check('local: BOOT có offlineWorker dưới /pos/ + offlineAssets = offline_assets()', is_array($l) && ($l['sourceMode'] ?? '') === 'local' && ($l['offlineWorker'] ?? '') === $pos . '/offline-sw.js' && ($l['offlineAssets'] ?? null) === $assets, $l ? ['w' => $l['offlineWorker'] ?? null, 'a' => $l['offlineAssets'] ?? null] : null);
check('local: vỏ HTML mang dấu "sourceMode":"local" (service worker chỉ lưu vỏ có dấu này)', is_array($l) && strpos(wp_json_encode($l), '"sourceMode":"local"') !== false);

g5_mode($SITE, 'ketoan');
$k2 = g9a_boot();
check('đổi về ketoan (rollback): BOOT hết offlineWorker', is_array($k2) && !isset($k2['offlineWorker']));

/* ---------------- tệp service worker ---------------- */
$serve = new ReflectionMethod($R, 'serve_offline_worker');
$serve->setAccessible(true);
ob_start();
$serve->invoke(null);
$sw = (string) ob_get_clean();
check('/pos/offline-sw.js: trả đúng tệp dist/pos-offline-sw.js', $sw === file_get_contents($DIST . '/pos-offline-sw.js'));
unlink($DIST . '/pos-offline-sw.js');
ob_start();
$serve->invoke(null);
$none = (string) ob_get_clean();
check('/pos/offline-sw.js: chưa build → không trả nội dung (404)', $none === '');

/* ---------------- dọn ---------------- */
if ($before === null) g5_mode($SITE, null);
else g5_mode($SITE, $before);
restore_current_blog();
@unlink($DIST . '/.vite/manifest.json');
@rmdir($DIST . '/.vite');
@rmdir($DIST);
g5_done();
