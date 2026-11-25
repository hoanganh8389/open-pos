<?php
/**
 * [2026-11-25 Võ Hoàng] Kiểm REST của hai màn React thay trang quỹ (đóng góp):
 *   - tgs-pos/v1/cash-fund (+ /entries, /entries/{id}, /settings)   — Quản lý quỹ (sổ quỹ két)
 *   - tgs-pos/v1/cash-transfers (+ /form, /{id})                     — Phiếu chuyển tiền
 *
 * Chứng minh TƯƠNG ĐƯƠNG với đường AJAX cũ: cùng yêu cầu gửi qua AJAX cũ (handler của bản plugin đang bật, qua TGS_POS_Ajax_Bridge)
 * và qua REST (mã của tệp đang kiểm) → cùng số liệu, cùng câu lỗi, cùng dòng trong bảng sổ quỹ. AJAX đã sửa (dùng chung hàm dựng dữ
 * liệu vào) cũng chạy lại để so với AJAX gốc.
 *
 * DỮ LIỆU: chỉ ghi vào sổ quỹ của site thử (blog 2 LocalWP): thêm vài bút toán mã QUY… rồi xoá mềm ngay; cài đặt sổ quỹ được trả lại
 * như cũ. Phiếu chuyển tiền: KHÔNG lập phiếu thật (cầu nối kế toán đọc bảng này) — chỉ thử các nhánh bị từ chối (cùng câu lỗi),
 * danh sách và form (chỉ đọc). Đặt TGS_TEST_CT_WRITE=1 mới thử lập phiếu thật (chỉ dùng trên máy local).
 *
 * LocalWP: php.exe -c %APPDATA%/Local/run/<site>/conf/php/php.ini <thư mục plugin>/tests/test-quy-rest.php
 * Chạy được cả từ worktree: lớp REST + AJAX của tệp đang kiểm được nạp thành bản sao đổi tên (bản plugin đang bật giữ nguyên).
 */
if (php_sapi_name() !== 'cli') exit;
$_SERVER['HTTP_HOST'] = getenv('WP_HOST') ?: 'thegioisua.local';
$_SERVER['REQUEST_URI'] = '/';
$dir = __DIR__;
while ($dir !== dirname($dir) && !is_file($dir . '/wp-load.php')) $dir = dirname($dir);
ob_start();
require $dir . '/wp-load.php';

$pass = 0; $fail = 0;
function check($name, $ok, $extra = '') { global $pass, $fail; if ($ok) { $pass++; echo "PASS $name\n"; } else { $fail++; echo "FAIL $name $extra\n"; } }

$BLOG = (int) (getenv('WP_BLOG') ?: 2);
if (is_multisite()) switch_to_blog($BLOG);
wp_set_current_user(1);

$PLUGIN = dirname(__DIR__);
foreach ([
    'TGS_POS_Ajax_Bridge' => 'includes/class-tgs-pos-ajax-bridge.php',
    'TGS_POS_Cash_Fund_Service' => 'functions/class-tgs-pos-cash-fund-service.php',
    'TGS_POS_Cash_Transfer_Service' => 'functions/class-tgs-pos-cash-transfer-service.php',
] as $cls => $file) {
    if (!class_exists($cls)) require_once $PLUGIN . '/' . $file;
}
// AJAX gốc phải có (bản plugin đang bật) — để so.
foreach (['TGS_POS_Ajax_Cash_Fund' => 'functions/ajax/class-tgs-pos-ajax-cash-fund.php', 'TGS_POS_Ajax_Cash_Transfer' => 'functions/ajax/class-tgs-pos-ajax-cash-transfer.php'] as $cls => $file) {
    if (!class_exists($cls)) require_once $PLUGIN . '/' . $file;
}

/** Nạp bản sao của tệp đang kiểm với tên lớp đổi (hậu tố _WT), bỏ dòng ::init(). */
function load_copy($file, array $classes, $keep_init = false) {
    $src = (string) file_get_contents($GLOBALS['PLUGIN'] . '/' . $file);
    foreach ($classes as $c) {
        $src = preg_replace('/\b' . $c . '\b/', $c . '_WT', $src);
    }
    if (!$keep_init) $src = preg_replace('/^\w+_WT::init\(\);\s*$/m', '', $src);
    eval('?>' . $src);
}
$NAMES = ['TGS_POS_Ajax_Cash_Fund', 'TGS_POS_Ajax_Cash_Transfer', 'TGS_POS_Quy_Rest'];
load_copy('functions/ajax/class-tgs-pos-ajax-cash-fund.php', $NAMES);
load_copy('functions/ajax/class-tgs-pos-ajax-cash-transfer.php', $NAMES);
load_copy('includes/class-tgs-pos-quy-rest.php', $NAMES);
// Lớp REST đang kiểm: đăng ký đường (bản plugin đang bật chưa có lớp này thì đường cũng chưa có).
if (!class_exists('TGS_POS_Quy_Rest')) add_action('rest_api_init', ['TGS_POS_Quy_Rest_WT', 'routes']);
// AJAX đã sửa (bản sao) gắn dưới tên action riêng để so với AJAX gốc.
foreach (['state', 'add_entry', 'delete_entry', 'save_settings'] as $m) add_action('wp_ajax_tgs_pos_cash_fund_' . $m . '_wt', ['TGS_POS_Ajax_Cash_Fund_WT', $m]);
foreach (['save', 'update'] as $m) add_action('wp_ajax_tgs_pos_ct_' . $m . '_wt', ['TGS_POS_Ajax_Cash_Transfer_WT', $m]);

rest_get_server();
function req($method, $path, $body = null, $query = []) {
    $r = new WP_REST_Request($method, '/tgs-pos/v1' . $path);
    if ($query) $r->set_query_params($query);
    if ($body !== null) { $r->set_header('content-type', 'application/json'); $r->set_body(wp_json_encode($body)); }
    $res = rest_do_request($r);
    $data = $res->get_data();
    return [$res->get_status(), $data instanceof WP_Error ? $data : json_decode(wp_json_encode($data), true)];
}
function ajax($action, array $fields) {
    $res = TGS_POS_Ajax_Bridge::call($action, $fields, 'tmd_pos_nonce');
    return is_wp_error($res) ? ['ok' => false, 'data' => ['message' => $res->get_error_message()], 'status' => 0] : $res;
}
/** Câu lỗi của phản hồi REST (rest_do_request đổi WP_Error thành mảng { code, message, data }). */
function emsg($d) { return is_wp_error($d) ? $d->get_error_message() : (is_array($d) && isset($d['code'], $d['message']) ? $d['message'] : null); }
/** Bỏ khoá chỉ REST có (tên cửa hàng) + số đếm dễ đổi theo giờ (doanh thu hôm nay) để so hai bản state. */
function strip_state($s) { unset($s['shop_name']); return $s; }

$created = [];
$S = 'TGS_POS_Cash_Fund_Service';
$opt_keys = [$S::OPTION_OPEN_DATE, $S::OPTION_ALERT_AMOUNT, $S::OPTION_ALERT_DAYS];
$opt_saved = [];
foreach ($opt_keys as $k) $opt_saved[$k] = get_option($k, null);

try {
    // ── Quyền ─────────────────────────────────────────────────────────────────────────────────────────────────────────
    wp_set_current_user(0);
    [$st] = req('GET', '/cash-fund');
    check('sổ quỹ: chưa đăng nhập → 401', $st === 401, (string) $st);
    [$st] = req('GET', '/cash-transfers');
    check('chuyển tiền: chưa đăng nhập → 401', $st === 401, (string) $st);
    [$st] = req('POST', '/cash-transfers', ['amount' => 1000]);
    check('chuyển tiền: lập phiếu khi chưa đăng nhập → 401', $st === 401, (string) $st);
    wp_set_current_user(1);

    // ── Sổ quỹ tắt → 403 cùng câu như AJAX cũ ─────────────────────────────────────────────────────────────────────────
    add_filter('tgs_pos_cash_fund_enabled', '__return_false', 99999);
    [$st, $d] = req('GET', '/cash-fund');
    $a = ajax('tgs_pos_cash_fund_state', []);
    check('sổ quỹ tắt: REST 403, cùng câu với AJAX', $st === 403 && emsg($d) === ($a['data']['message'] ?? ''), $st . ' ' . wp_json_encode($a));
    [$st] = req('POST', '/cash-fund/entries', ['entry_type' => 'other_in', 'amount' => 1000]);
    check('sổ quỹ tắt: không ghi được → 403', $st === 403, (string) $st);
    remove_filter('tgs_pos_cash_fund_enabled', '__return_false', 99999);
    add_filter('tgs_pos_cash_fund_enabled', '__return_true', 99999);

    // ── Đọc sổ: REST = AJAX gốc ───────────────────────────────────────────────────────────────────────────────────────
    $today = current_time('Y-m-d');
    $from = gmdate('Y-m-d', strtotime($today . ' -6 days'));
    [$st, $rest] = req('GET', '/cash-fund', null, ['from' => $from, 'to' => $today]);
    $a = ajax('tgs_pos_cash_fund_state', ['from' => $from, 'to' => $today]);
    check('đọc sổ: REST 200 có shop_name', $st === 200 && isset($rest['shop_name']), $st . ' ' . substr(wp_json_encode($rest), 0, 200));
    check('đọc sổ: REST trùng AJAX gốc (trừ shop_name)', $a['ok'] && strip_state($rest) == $a['data'], substr(wp_json_encode($a), 0, 200));
    [$st, $rest] = req('GET', '/cash-fund', null, ['from' => '2099-01-01', 'to' => 'abc']);
    $a = ajax('tgs_pos_cash_fund_state', ['from' => '2099-01-01', 'to' => 'abc']);
    check('đọc sổ: ngày lạ → máy chủ tự kẹp như AJAX', $st === 200 && $rest['to'] === $today && strip_state($rest) == $a['data'], $rest['from'] . '..' . $rest['to']);

    // ── Ghi sổ: kiểm hợp lệ cùng câu ──────────────────────────────────────────────────────────────────────────────────
    foreach ([
        'số lẻ 1.500đ' => ['entry_type' => 'other_in', 'amount' => '1500', 'entry_date' => $today, 'note' => ''],
        'số tiền 0' => ['entry_type' => 'other_in', 'amount' => '0', 'entry_date' => $today, 'note' => ''],
        'loại lạ' => ['entry_type' => 'xyz', 'amount' => '1000', 'entry_date' => $today, 'note' => ''],
        'ngày tương lai' => ['entry_type' => 'other_in', 'amount' => '1000', 'entry_date' => '2099-01-01', 'note' => ''],
    ] as $label => $in) {
        [$st, $d] = req('POST', '/cash-fund/entries', $in);
        $a = ajax('tgs_pos_cash_fund_add_entry', $in);
        $w = ajax('tgs_pos_cash_fund_add_entry_wt', $in);
        $msg = $a['data']['message'] ?? '?';
        check("ghi sổ $label: REST 422 cùng câu AJAX gốc ($msg)", $st === 422 && emsg($d) === $msg && !$a['ok'], $st . ' ' . wp_json_encode($d));
        check("ghi sổ $label: AJAX đã sửa trùng AJAX gốc", !$w['ok'] && ($w['data']['message'] ?? '') === $msg);
    }

    // ── Ghi sổ thật: REST và AJAX gốc ra cùng dòng ────────────────────────────────────────────────────────────────────
    global $wpdb;
    $T = $S::table();
    $note = 'Kiểm REST quỹ — chữ "có ngoặc"';
    $in = ['entry_type' => 'other_in', 'amount' => '12000', 'entry_date' => $today, 'note' => $note, 'from' => $from, 'to' => $today];
    [$st, $d] = req('POST', '/cash-fund/entries', $in);
    $rid = (int) ($d['entry']['entry_id'] ?? 0);
    if ($rid) $created[] = $rid;
    $a = ajax('tgs_pos_cash_fund_add_entry', $in);
    $aid = (int) ($a['data']['entry']['entry_id'] ?? 0);
    if ($aid) $created[] = $aid;
    check('ghi sổ: REST 200 trả entry + state mới', $st === 200 && $rid > 0 && isset($d['state']['balance']), $st . ' ' . substr(wp_json_encode($d), 0, 200));
    check('ghi sổ: AJAX gốc cũng ghi được', $a['ok'] && $aid > 0, wp_json_encode($a));
    $cols = 'entry_type, direction, amount, entry_date, ref_type, ref_code, user_id, user_name, is_deleted';
    $rr = $wpdb->get_row($wpdb->prepare("SELECT $cols, note FROM $T WHERE entry_id = %d", $rid), ARRAY_A);
    $ar = $wpdb->get_row($wpdb->prepare("SELECT $cols, note FROM $T WHERE entry_id = %d", $aid), ARRAY_A);
    $rn = $rr['note']; $an = $ar['note']; unset($rr['note'], $ar['note']);
    check('ghi sổ: dòng REST trùng dòng AJAX (loại, chiều, tiền 12.000, ngày, người ghi)', $rr && $rr == $ar && (float) $rr['amount'] === 12000.0 && (int) $rr['direction'] === 1, wp_json_encode([$rr, $ar]));
    check('ghi sổ: diễn giải REST giữ nguyên chữ', $rn === $note, $rn);
    // AJAX cũ không bỏ gạch chéo của $_POST nên ngoặc kép lưu thành \" — REST nhận JSON nên không có lỗi đó.
    check('ghi sổ: diễn giải AJAX gốc (biết trước: thêm \\ trước ngoặc kép)', $an === wp_slash($note) || $an === $note, $an);
    check('ghi sổ: state trả về có bút toán mới', in_array($rid, array_column($d['state']['entries'], 'entry_id'), true));

    // ── Xoá mềm ──────────────────────────────────────────────────────────────────────────────────────────────────────
    [$st, $d] = req('DELETE', '/cash-fund/entries/' . $rid, null, ['from' => $from, 'to' => $today]);
    check('xoá: REST 200, dòng is_deleted = 1, state không còn bút toán', $st === 200 && (int) $wpdb->get_var($wpdb->prepare("SELECT is_deleted FROM $T WHERE entry_id = %d", $rid)) === 1 && !in_array($rid, array_column($d['state']['entries'], 'entry_id'), true), (string) $st);
    [$st, $d] = req('DELETE', '/cash-fund/entries/' . $rid);
    $a = ajax('tgs_pos_cash_fund_delete_entry', ['entry_id' => $rid]);
    check('xoá lần hai: REST 422 cùng câu AJAX gốc', $st === 422 && emsg($d) === ($a['data']['message'] ?? '?'), $st . ' ' . wp_json_encode($a));
    $w = ajax('tgs_pos_cash_fund_delete_entry_wt', ['entry_id' => $aid]);
    check('xoá bằng AJAX đã sửa: được, dòng is_deleted = 1', $w['ok'] && (int) $wpdb->get_var($wpdb->prepare("SELECT is_deleted FROM $T WHERE entry_id = %d", $aid)) === 1, wp_json_encode($w));

    // AJAX đã sửa ghi cũng ra dòng như REST
    $w = ajax('tgs_pos_cash_fund_add_entry_wt', ['entry_type' => 'other_out', 'amount' => '3000', 'entry_date' => $today, 'note' => 'kiểm']);
    $wid = (int) ($w['data']['entry']['entry_id'] ?? 0);
    if ($wid) $created[] = $wid;
    check('ghi sổ bằng AJAX đã sửa: chi khác 3.000 chiều ra', $w['ok'] && (int) $wpdb->get_var($wpdb->prepare("SELECT direction FROM $T WHERE entry_id = %d", $wid)) === 2);
    req('DELETE', '/cash-fund/entries/' . $wid);

    // ── Cài đặt ─────────────────────────────────────────────────────────────────────────────────────────────────────
    $bad = ['open_date' => '2099-01-01', 'alert_amount' => '5000000', 'alert_days' => '5'];
    [$st, $d] = req('POST', '/cash-fund/settings', $bad);
    $a = ajax('tgs_pos_cash_fund_save_settings', $bad);
    check('cài đặt: ngày mở sổ tương lai → REST 422 cùng câu AJAX, không lưu mốc nhắc', $st === 422 && emsg($d) === ($a['data']['message'] ?? '?') && get_option($S::OPTION_ALERT_DAYS, null) === $opt_saved[$S::OPTION_ALERT_DAYS], $st . ' ' . wp_json_encode($a));
    $good = ['open_date' => $S::get_open_date(), 'alert_amount' => '7000000', 'alert_days' => '99'];
    [$st, $d] = req('POST', '/cash-fund/settings', $good);
    check('cài đặt: REST lưu mốc nhắc 7.000.000đ, số ngày kẹp 60', $st === 200 && (float) $d['state']['settings']['alert_amount'] === 7000000.0 && (int) $d['state']['settings']['alert_days'] === 60, $st . ' ' . wp_json_encode($d['state']['settings'] ?? $d));
    $a = ajax('tgs_pos_cash_fund_save_settings', ['open_date' => $S::get_open_date(), 'alert_amount' => '8000000', 'alert_days' => '4']);
    check('cài đặt: AJAX gốc lưu cùng kiểu (8.000.000đ / 4 ngày)', $a['ok'] && (float) $a['data']['state']['settings']['alert_amount'] === 8000000.0 && (int) $a['data']['state']['settings']['alert_days'] === 4);

    // ── Phiếu chuyển tiền: danh sách, form (chỉ đọc) ────────────────────────────────────────────────────────────────────
    [$st, $d] = req('GET', '/cash-transfers');
    $total = 0;
    $svc = TGS_POS_Cash_Transfer_Service::list_transfers([], 500, 0, $total);
    check('chuyển tiền: danh sách REST = list_transfers (cùng mã phiếu, cùng thứ tự)', $st === 200 && array_column($d['rows'], 'ct_id') == array_column($svc, 'ct_id') && $d['total'] === $total, $st . ' ' . count($d['rows'] ?? []) . '/' . count($svc));
    check('chuyển tiền: danh sách có mã chi nhánh + cờ kế toán', array_key_exists('branch_code', $d) && is_bool($d['accounting_ready']));
    [$st, $f] = req('GET', '/cash-transfers/form');
    $boot = TGS_POS_Cash_Transfer_Service::bootstrap();
    check('form tạo: mặc định như bootstrap() (lý do, ca, ngày)', $st === 200 && $f['form']['reason_code'] === $boot['defaults']['reason_code'] && $f['form']['date'] === $boot['defaults']['date'] && $f['shifts'] === $boot['shifts'] && $f['edit_ct_id'] === 0, $st . ' ' . substr(wp_json_encode($f), 0, 300));
    [$st, $f] = req('GET', '/cash-transfers/form', null, ['edit_ct_id' => 999999999]);
    check('form sửa phiếu không có: edit_denied, vẫn trả form tạo', $st === 200 && $f['edit_denied'] === true && $f['edit_ct_id'] === 0);

    // ── Phiếu chuyển tiền: nhánh bị từ chối, cùng câu với AJAX ───────────────────────────────────────────────────────────
    $code = TGS_POS_Cash_Transfer_Service::current_branch_code() ?: '26000';
    foreach ([
        'số tiền 0' => ['from_srid' => $code, 'from_code' => $code, 'to_srid' => 'X1', 'to_code' => 'X1', 'amount' => '0'],
        'thiếu chi nhánh' => ['from_srid' => '', 'from_code' => '', 'to_srid' => 'X1', 'to_code' => 'X1', 'amount' => '1000'],
        'gửi = nhận' => ['from_srid' => $code, 'from_code' => $code, 'to_srid' => strtolower($code), 'to_code' => $code, 'amount' => '1000'],
        'chi nhánh không có' => ['from_srid' => 'KHONGCO1', 'from_code' => 'KHONGCO1', 'to_srid' => 'KHONGCO2', 'to_code' => 'KHONGCO2', 'amount' => '1000'],
    ] as $label => $in) {
        $before = (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . TGS_POS_Cash_Transfer_Service::table());
        [$st, $d] = req('POST', '/cash-transfers', $in);
        $a = ajax('tgs_pos_ct_save', $in);
        $w = ajax('tgs_pos_ct_save_wt', $in);
        $msg = $a['data']['message'] ?? '?';
        $after = (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . TGS_POS_Cash_Transfer_Service::table());
        check("lập phiếu $label: REST 400 cùng câu AJAX gốc ($msg), không thêm dòng", $st === 400 && emsg($d) === $msg && !$a['ok'] && $before === $after, $st . ' ' . wp_json_encode($d));
        check("lập phiếu $label: AJAX đã sửa trùng AJAX gốc", !$w['ok'] && ($w['data']['message'] ?? '') === $msg && $w['status'] === $a['status']);
    }
    [$st, $d] = req('POST', '/cash-transfers/999999999', ['from_srid' => $code, 'to_srid' => 'X1', 'amount' => '1000']);
    $a = ajax('tgs_pos_ct_update', ['ct_id' => 999999999, 'from_srid' => $code, 'to_srid' => 'X1', 'amount' => '1000']);
    check('sửa phiếu không có: REST 400 cùng câu AJAX gốc', $st === 400 && emsg($d) === ($a['data']['message'] ?? '?'), $st . ' ' . wp_json_encode($a));
    $w = ajax('tgs_pos_ct_update_wt', ['ct_id' => 0]);
    $a = ajax('tgs_pos_ct_update', ['ct_id' => 0]);
    check('sửa phiếu thiếu mã: AJAX đã sửa trùng AJAX gốc', !$w['ok'] && ($w['data']['message'] ?? '') === ($a['data']['message'] ?? '?'));

    // ── Hàm dựng dữ liệu vào dùng chung: REST và AJAX ra cùng payload ───────────────────────────────────────────────────
    $raw = ['from_srid' => ' 26001 ', 'to_srid' => '<b>26002</b>', 'amount' => '150000', 'transfer_date' => '2020-01-01', 'shift' => 'Sáng', 'description' => "Nộp \"tiền\"\n"];
    $p = TGS_POS_Ajax_Cash_Transfer_WT::payload($raw);
    check('payload(): làm sạch như AJAX cũ (sanitize_text_field, amount float)', $p['from_srid'] === '26001' && $p['to_srid'] === '26002' && $p['amount'] === 150000.0 && $p['description'] === 'Nộp "tiền"' && $p['transfer_date'] === '2020-01-01', wp_json_encode($p));
    check('payload(..., false): sửa phiếu không nhận ngày', !array_key_exists('transfer_date', TGS_POS_Ajax_Cash_Transfer_WT::payload($raw, false)));
    $e = TGS_POS_Ajax_Cash_Fund_WT::entry_input(['entry_type' => 'company_float', 'amount' => '1250000đ', 'note' => 'x']);
    check('entry_input(): bỏ ký tự ngoài số → 1.250.000 (màn hình gửi số trơn như trang cũ)', $e['amount'] === 1250000.0 && $e['entry_type'] === 'company_float' && $e['entry_date'] === '');

    if (getenv('TGS_TEST_CT_WRITE') === '1' && TGS_POS_Cash_Transfer_Service::accounting_ready()) {
        $br = TGS_POS_Cash_Transfer_Service::branches();
        if (count($br) >= 2) {
            [$st, $d] = req('POST', '/cash-transfers', ['from_srid' => $br[0]['code'], 'to_srid' => $br[1]['code'], 'amount' => 1000, 'description' => 'Kiểm REST (local)']);
            check('lập phiếu thật (local): REST 200 ok + mã phiếu', $st === 200 && !empty($d['ok']) && !empty($d['code']), wp_json_encode($d));
        }
    }
} catch (Throwable $e) {
    check('không ném lỗi', false, get_class($e) . ': ' . $e->getMessage() . ' @' . $e->getFile() . ':' . $e->getLine());
} finally {
    // Dọn: bút toán thử xoá mềm (sổ quỹ không xoá cứng), trả cài đặt.
    foreach ($created as $id) TGS_POS_Cash_Fund_Service::delete_entry($id);
    foreach ($opt_saved as $k => $v) {
        if ($v === null) delete_option($k); else update_option($k, $v, false);
    }
}

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
