<?php
/**
 * [2026-12-22] SEC-04 / SEC-05 — hook ghi nhật ký AJAX và báo cáo "vì sao bị đá khỏi phiên".
 *
 * Chạy độc lập, không cần WordPress: php tests/test-sec-log-hooks.php
 *
 * SEC-04: TGS_POS_Activity_Hook chỉ ghi khi yêu cầu qua đúng kiểm tra của handler chính (đăng nhập + nonce đúng loại ở
 *         đúng trường + quyền nếu handler có kiểm). 9 hook của action không còn handler đã gỡ.
 * SEC-05: tgs_pos_log_logout_reason không còn bản nopriv, đòi đăng nhập + nonce POS, ghi qua TGS_POS_Jsonl_Log
 *         (thư mục có rào web), không ghi body, URL bỏ query; tệp công khai cũ trong uploads bị xoá một lần.
 */
if (PHP_SAPI !== 'cli') exit;

define('ABSPATH', __DIR__ . '/');
define('TMDPOS_PLUGIN_PATH', dirname(__DIR__) . '/');

$GLOBALS['hooks'] = [];
$GLOBALS['logged_in'] = false;
$GLOBALS['caps'] = [];
$GLOBALS['logs'] = [];
$GLOBALS['jsonl'] = [];
$GLOBALS['options'] = [];
$GLOBALS['uploads'] = sys_get_temp_dir() . '/pos-sec-log-' . getmypid();
@mkdir($GLOBALS['uploads'], 0777, true);

class Tgs_Json_Exit extends Exception {
    public $ok; public $data; public $status;
    public function __construct($ok, $data, $status) { parent::__construct('json'); $this->ok = $ok; $this->data = $data; $this->status = $status; }
}

function add_action($hook, $cb, $prio = 10, $args = 1) { $GLOBALS['hooks'][] = [$hook, $cb, $prio]; }
function add_filter(...$a) {}
function is_user_logged_in() { return $GLOBALS['logged_in']; }
function current_user_can($cap) { return in_array($cap, $GLOBALS['caps'], true); }
function wp_create_nonce($action) { return 'n-' . $action; }
function wp_verify_nonce($nonce, $action) { return $GLOBALS['logged_in'] && $nonce === 'n-' . $action ? 1 : false; }
function wp_unslash($v) { return is_string($v) ? stripslashes($v) : $v; }
function sanitize_text_field($v) { return trim(strip_tags((string) $v)); }
function wp_send_json_success($data = null, $status = 200) { throw new Tgs_Json_Exit(true, $data, $status); }
function wp_send_json_error($data = null, $status = 400) { throw new Tgs_Json_Exit(false, $data, $status); }
function get_current_blog_id() { return 2; }
function get_current_user_id() { return $GLOBALS['logged_in'] ? 7 : 0; }
function wp_upload_dir($t = null, $c = true) { return ['basedir' => $GLOBALS['uploads']]; }
function trailingslashit($p) { return rtrim($p, '/\\') . '/'; }
function get_option($k, $d = false) { return $GLOBALS['options'][$k] ?? $d; }
if (!function_exists('mb_substr')) {
    // WordPress ships a compat mb_substr(); php CLI without php.ini may lack mbstring.
    function mb_substr($s, $start, $len = null) { preg_match_all('/./us', (string) $s, $m); return implode('', array_slice($m[0], $start, $len)); }
}
function update_option($k, $v, $autoload = null) { $GLOBALS['options'][$k] = $v; return true; }

class TGS_POS_Activity_Logger {
    public static function instance() { return new self(); }
    public function log($type, $data = [], $user = null) { $GLOBALS['logs'][] = [$type, $data]; }
}
class TGS_POS_Jsonl_Log {
    public static function write($channel, array $entry) { $GLOBALS['jsonl'][] = [$channel, $entry]; return true; }
}

require TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-activity-hook.php';
require TMDPOS_PLUGIN_PATH . 'include/class-tmdpos-init.php';

$pass = 0;
function expect($ok, $label) { global $pass; if (!$ok) { echo "FAIL $label\n"; exit(1); } $pass++; echo "PASS $label\n"; }

/* ---------------- SEC-04 ---------------- */

$GLOBALS['hooks'] = [];
TGS_POS_Activity_Hook::init();
$registered = [];
foreach ($GLOBALS['hooks'] as [$hook, $cb]) $registered[$hook] = $cb;

foreach (['save_return', 'update_return', 'save_transfer', 'update_transfer', 'save_po_request', 'update_po_request',
    'save_internal_transfer', 'update_internal_transfer', 'stock_max_export'] as $dead) {
    expect(!isset($registered["wp_ajax_tgs_pos_$dead"]), "orphan log hook removed: tgs_pos_$dead");
}
foreach (['save_return', 'update_return', 'save_transfer', 'update_transfer', 'save_po_request', 'update_po_request',
    'save_internal_transfer', 'update_internal_transfer', 'stock_max_export'] as $dead) {
    $handlers = 0;
    foreach (glob(TMDPOS_PLUGIN_PATH . '{functions,functions/ajax,include,includes}/*.php', GLOB_BRACE) as $f) {
        if (strpos(file_get_contents($f), "'wp_ajax_tgs_pos_$dead'") !== false) $handlers++;
    }
    expect($handlers === 0, "no handler left for removed hook tgs_pos_$dead (hook only wrote a fake log line)");
}

// action => [log type, nonce action, nonce field, capabilities the handler requires]
$live = [
    'save_order'            => ['order_create', 'tmd_pos_nonce', 'nonce', []],
    'save_customer'         => ['customer_create', 'tmd_pos_nonce', 'nonce', []],
    'search_customer'       => ['customer_search', 'tmd_pos_nonce', 'nonce', []],
    'mark_order_printed'    => ['order_print', 'tmd_pos_nonce', 'nonce', []],
    'get_dashboard_stats'   => ['dashboard_view', 'tmd_pos_nonce', 'nonce', []],
    'export_orders'         => ['report_export', 'tmd_pos_nonce', 'nonce', []],
    'save_receipt_settings' => ['receipt_settings_update', 'tgs_pos_nonce', 'tgs_nonce', []],
    'save_theme_color'      => ['theme_color_update', 'tgs_pos_nonce', 'tgs_nonce', ['edit_posts']],
    'get_order_detail'      => ['order_reopen', 'tmd_pos_nonce', 'nonce', []],
];

// The handler of each action checks the same nonce type and field (read from the handler source).
$order_src = file_get_contents(TMDPOS_PLUGIN_PATH . 'functions/ajax/class-tgs-pos-ajax-order.php');
foreach ($live as $action => [$type, $nonce_action, $field]) {
    preg_match("/'wp_ajax_tgs_pos_$action', \[__CLASS__, '(\w+)'\]/", $order_src, $m);
    expect(!empty($m[1]), "live handler registered for tgs_pos_$action");
    $pos = strpos($order_src, 'public static function ' . $m[1] . '(');
    $head = substr($order_src, $pos, 600);
    $same = strpos($head, "'$nonce_action'") !== false
        && ($field === 'nonce' ? (strpos($head, "'nonce'") !== false) : (strpos($head, "\$_POST['$field']") !== false));
    expect($same, "log hook for tgs_pos_$action checks the handler's nonce ($nonce_action in $field)");
}

function run_hook($cb, array $post, $logged_in, array $caps = []) {
    $GLOBALS['logs'] = [];
    $GLOBALS['logged_in'] = $logged_in;
    $GLOBALS['caps'] = $caps;
    $_POST = $post;
    call_user_func($cb);
    return $GLOBALS['logs'];
}

foreach ($live as $action => [$type, $nonce_action, $field, $needCaps]) {
    $cb = $registered["wp_ajax_tgs_pos_$action"] ?? null;
    expect(is_callable($cb), "log hook still registered: tgs_pos_$action");
    $base = ['items' => '[]', 'order_id' => '5', 'color' => '#fff'];
    expect(run_hook($cb, $base, true, $needCaps) === [], "$action: no nonce → nothing logged");
    $other = $nonce_action === 'tmd_pos_nonce' ? 'tgs_pos_nonce' : 'tmd_pos_nonce';
    expect(run_hook($cb, $base + [$field => wp_create_nonce($other)], true, $needCaps) === [], "$action: wrong nonce type → nothing logged");
    if ($field !== 'nonce') {
        expect(run_hook($cb, $base + ['nonce' => wp_create_nonce($nonce_action)], true, $needCaps) === [], "$action: nonce in the wrong field → nothing logged");
    }
    expect(run_hook($cb, $base + [$field => wp_create_nonce($nonce_action)], false, $needCaps) === [], "$action: anonymous → nothing logged");
    if ($needCaps) {
        expect(run_hook($cb, $base + [$field => wp_create_nonce($nonce_action)], true, []) === [], "$action: no capability → nothing logged");
    }
    $logs = run_hook($cb, $base + [$field => wp_create_nonce($nonce_action)], true, $needCaps);
    expect(count($logs) === 1 && $logs[0][0] === $type, "$action: valid request → one '$type' entry");
}

/* ---------------- SEC-05 ---------------- */

$init_src = file_get_contents(TMDPOS_PLUGIN_PATH . 'include/class-tmdpos-init.php');
expect(strpos($init_src, "wp_ajax_nopriv_tgs_pos_log_logout_reason") === false, 'logout reason has no nopriv hook');
expect(strpos($init_src, "'wp_ajax_tgs_pos_log_logout_reason'") !== false, 'logout reason stays available to signed-in users');
expect(strpos($init_src, "'wp_ajax_nopriv_tgs_pos_check_session'") !== false, 'session probe stays public (returns login state only)');

$init = (new ReflectionClass('Tmdpos_Init'))->newInstanceWithoutConstructor();
function logout_call($init, array $post, $logged_in) {
    $GLOBALS['jsonl'] = [];
    $GLOBALS['logged_in'] = $logged_in;
    $_POST = $post;
    $_COOKIE = ['wordpress_logged_in_abc' => 'SECRET-TOKEN'];
    try {
        $init->tgs_pos_log_logout_reason();
    } catch (Tgs_Json_Exit $e) {
        return $e;
    }
    throw new RuntimeException('handler did not answer');
}
$payload = [
    'who' => 'thu-ngan', 'pos_action' => "tgs_pos_save_order\r\nFAKE LINE", 'status' => '401', 'nguon' => 'fetch',
    'url' => 'https://shop.test/pos/orders/?phone=0912345678&token=abc#x', 'body' => 'phone=0912345678&name=Nguyen',
    'ua' => 'Mozilla/5.0',
];
$r = logout_call($init, $payload, false);
expect(!$r->ok && $r->status === 401 && $GLOBALS['jsonl'] === [], 'anonymous request is rejected (401) and writes nothing');
$r = logout_call($init, $payload, true);
expect(!$r->ok && $r->status === 403 && $GLOBALS['jsonl'] === [], 'signed-in request without nonce is rejected (403) and writes nothing');
$r = logout_call($init, $payload + ['nonce' => 'forged'], true);
expect(!$r->ok && $r->status === 403 && $GLOBALS['jsonl'] === [], 'forged nonce is rejected (403)');
foreach (['tmd_pos_nonce', 'tgs_pos_nonce'] as $n) {
    $r = logout_call($init, $payload + ['nonce' => wp_create_nonce($n)], true);
    expect($r->ok && count($GLOBALS['jsonl']) === 1, "valid $n is logged once");
}
[$channel, $entry] = $GLOBALS['jsonl'][0];
$flat = json_encode($entry);
expect($channel === 'logout-reason', 'written through TGS_POS_Jsonl_Log (protected tgs-pos-logs directory)');
expect(!isset($entry['body']) && strpos($flat, 'Nguyen') === false, 'request body is not stored');
expect($entry['url'] === 'https://shop.test/pos/orders/' && strpos($flat, '0912345678') === false && strpos($flat, 'token') === false, 'URL is stored without query string or fragment');
expect(strpos($flat, 'SECRET-TOKEN') === false, 'auth cookie value is never stored');
expect(strpos($entry['pos_action'], "\n") === false && strpos($entry['pos_action'], "\r") === false, 'control characters are stripped (no forged lines)');
expect($entry['user'] === 7 && $entry['blog'] === 2, 'entry records blog and user id');
expect(!is_file($GLOBALS['uploads'] . '/tgs-pos-logout.log'), 'nothing is written to the old public uploads file');

// Old public file is removed once per site.
$old = $GLOBALS['uploads'] . '/tgs-pos-logout.log';
file_put_contents($old, "[old] url=... body=...\n");
$init->tgs_pos_remove_public_logout_log();
expect(!is_file($old) && !empty($GLOBALS['options']['tgs_pos_public_logout_log_removed']), 'old public log file is deleted and the cleanup is recorded');
file_put_contents($old, "recreated by someone\n");
$init->tgs_pos_remove_public_logout_log();
expect(is_file($old), 'cleanup runs once per site (flag set), no file scan on every admin request');
@unlink($old);
@rmdir($GLOBALS['uploads']);

expect(strpos($init_src, "add_action('admin_init', array(\$this, 'tgs_pos_remove_public_logout_log'))") !== false, 'cleanup is hooked on admin_init');

echo "$pass passed\n";
