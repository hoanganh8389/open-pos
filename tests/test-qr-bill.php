<?php
/**
 * [2026-12-24 04:40 PM Võ Hoàng] NGHIEM-THU — NT-BH-137: kiểm GET tgs-pos/v1/qr/bill — chuỗi VietQR in trên bill đơn ship ghi nợ (đóng góp).
 *   - shop có tài khoản nhận QR (BIN) → 200: payload EMVCo dựng bằng TTCK_Banks::vietqr_payload (cùng chuỗi), số tiền, nội dung "TT <mã đơn>",
 *     tài khoản / ngân hàng; KHÔNG tạo bản ghi thanh toán TTCK (không hạn, không kiểm sao kê);
 *   - thiếu mã / tiền → 422; shop chưa khai tài khoản → 409 no_account.
 * Tài khoản nhận lấy từ file JSON tạm (ttck_account_file_path), không đụng file thật.
 *
 * LocalWP: php.exe -c %APPDATA%/Local/run/<site>/conf/php/php.ini <thư mục plugin>/tests/test-qr-bill.php (chạy được cả từ worktree:
 * đứng ở gốc WP, bản plugin của thư mục chứa tệp này thay bản đang bật).
 */
if (php_sapi_name() !== 'cli') exit;
$_SERVER['HTTP_HOST'] = getenv('WP_HOST') ?: 'thegioisua.local';
$_SERVER['REQUEST_URI'] = '/';
$dir = __DIR__;
while ($dir !== dirname($dir) && !is_file($dir . '/wp-load.php')) $dir = dirname($dir);
if (!is_file($dir . '/wp-load.php') && is_file(getcwd() . '/wp-load.php')) $dir = getcwd();
$SELF = str_replace('\\', '/', (string) realpath(dirname(__DIR__)));
$ACTIVE = str_replace('\\', '/', (string) realpath($dir . '/wp-content/plugins/tgs_pos'));
if ($SELF !== $ACTIVE) {
    $drop = function ($list) {
        if (!is_array($list)) return $list;
        foreach ($list as $k => $v) {
            if ($v === 'tgs_pos/bizgpt-pos.php' || $k === 'tgs_pos/bizgpt-pos.php') unset($list[$k]);
        }
        return $list;
    };
    $GLOBALS['wp_filter'] = [
        'option_active_plugins' => [10 => [['function' => $drop, 'accepted_args' => 1]]],
        'site_option_active_sitewide_plugins' => [10 => [['function' => $drop, 'accepted_args' => 1]]],
        'muplugins_loaded' => [10 => [['function' => static function () use ($SELF) { require_once $SELF . '/bizgpt-pos.php'; }, 'accepted_args' => 0]]],
    ];
}
ob_start();
require $dir . '/wp-load.php';
ob_end_clean();
global $wpdb;
$pass = 0; $fail = 0;
function check($name, $ok, $extra = '') { global $pass, $fail; if ($ok) { $pass++; echo "PASS $name\n"; } else { $fail++; echo "FAIL $name $extra\n"; } }

$BLOG = (int) (getenv('WP_BLOG') ?: 2);
if (is_multisite()) switch_to_blog($BLOG);
if (!class_exists('TTCK_API')) require_once WP_PLUGIN_DIR . '/thanh-toan-chuyen-khoan/ttck.php';
if (!class_exists('TGS_POS_Qr_Gateway')) require_once $SELF . '/includes/class-tgs-pos-qr-gateway.php';
if (!class_exists('TTCK_API') || !class_exists('TGS_POS_Qr_Gateway')) { echo "SKIP: thiếu TTCK hoặc cổng QR\n"; exit(1); }
check('nạp đúng bản plugin đang kiểm', str_replace('\\', '/', dirname((new ReflectionClass('TGS_POS_Qr_Gateway'))->getFileName(), 2)) === $SELF);
TTCK_Payments::maybe_install();
wp_set_current_user(1);

$file = sys_get_temp_dir() . '/tgs-qr-bill-accounts.json';
$GLOBALS['accounts'] = ['vietinbank' => ['account_number' => '108000000001', 'account_name' => 'TGS TEST', 'enabled' => true]];
$write = function () use ($file, $BLOG) {
    file_put_contents($file, wp_json_encode(['shops' => [(string) $BLOG => ['accounts' => $GLOBALS['accounts']]]]));
    TTCK_Account_File::read(true);
};
$write();
add_filter('ttck_account_file_path', function () use ($file) { return $file; });
TTCK_Account_File::read(true);

rest_get_server();
function bill($query) {
    $r = new WP_REST_Request('GET', '/tgs-pos/v1/qr/bill');
    $r->set_query_params($query);
    $res = rest_do_request($r);
    return [$res->get_status(), $res->get_data()];
}
$table = $wpdb->prefix . 'ttck_payments';
$before = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table}");

[$st, $b] = bill(['code' => 'HD-CH01-000123', 'amount' => 330000]);
check('200', $st === 200, json_encode($b));
check('nội dung TT <mã đơn>', ($b['content'] ?? '') === 'TT HD-CH01-000123', $b['content'] ?? '');
check('số tiền = số gửi (số còn nợ của đơn)', ($b['amount'] ?? 0) === 330000);
check('tài khoản của shop', ($b['accountNo'] ?? '') === '108000000001' && ($b['accountName'] ?? '') === 'TGS TEST');
check('payload = TTCK_Banks::vietqr_payload', ($b['payload'] ?? '') === TTCK_Banks::vietqr_payload(TTCK_Banks::bin('vietinbank'), '108000000001', 330000, 'TT HD-CH01-000123'), $b['payload'] ?? '');
check('payload EMVCo có số tiền + nội dung', strpos($b['payload'] ?? '', '5406330000') !== false && strpos($b['payload'] ?? '', 'TT HD-CH01-000123') !== false && strpos($b['payload'] ?? '', '000201') === 0);
check('không tạo bản ghi thanh toán TTCK', (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table}") === $before);

[$st] = bill(['code' => '', 'amount' => 1000]);
check('thiếu mã → 422', $st === 422, (string) $st);
[$st] = bill(['code' => 'HD1', 'amount' => 0]);
check('tiền 0 → 422', $st === 422, (string) $st);

$GLOBALS['accounts'] = [];
$write();
[$st, $e] = bill(['code' => 'HD-CH01-000123', 'amount' => 330000]);
check('chưa khai tài khoản → 409 no_account', $st === 409 && (($e['code'] ?? '') === 'no_account'), $st . json_encode($e));

@unlink($file);
echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
