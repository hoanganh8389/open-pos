<?php
if (PHP_SAPI !== 'cli') exit;
// [2026-12-24 Võ Hoàng] G5 — kiểm WP cấp số phiếu bán cho shop nguồn `local` (dải 200 số / máy, hết hạn 7 ngày) (đóng góp)
/**
 * Kiểm TGS_POS_Local_Sequence + cổng quyền TGS_POS_Local_Api::can_sell trên WordPress multisite TẠM (site 2 = shop thử, site 3 = shop khác).
 * Bài kiểm đổi mã shop / tuỳ chọn của site 2 rồi trả lại, xoá bảng G5 ở cuối.
 *
 *   POS_SECURITY_DISPOSABLE=1 php <WP>/wp-content/plugins/tgs_pos/tests/test-g5-so-phieu.php
 *   G5_BRIDGE_OFF=1 / G5_TSM_OFF=1 …  → chạy với cầu nối / tsm TẮT (P-0: vẫn cấp số).
 *
 * Kiểm:
 *  - hàm thuần: dạng mã shop {shop}BT{5} chia dải như module pos kế toán, dạng HD{yyMM}{6}, đọc ngược mã;
 *  - quyền: chưa đăng nhập 401, thiếu nonce 403, nhân viên shop khác 403 POS-AUTH-FORBIDDEN_SITE, X-Branch shop khác 403, shop nguồn
 *    ketoan 409 POS_SOURCE_KETOAN (mặc định — không shop nào tự sang local), kind khác 'sale' 422, thiếu deviceId 422;
 *  - giữ số: 200 số / máy, hạn 7 ngày, xin lại khi còn ≥ 20 số → trả lại chính các số đó (gửi trùng không cấp thừa), máy khác dải khác,
 *    còn < 20 → thêm dải, tối đa 3 dải còn hạn → 409 POS_SEQUENCE_LIMIT, dải hết hạn → cấp dải mới;
 *  - dùng số: đúng máy / máy khác / số đã dùng / dải hết hạn / số lạ / số chưa cấp; cấp một số khi đơn không dùng được số máy gửi;
 *  - không trùng website: sàn = số cuối 'bt' của website, sau khi cấp website được nâng lên hết dải;
 *  - năm mới: dạng shop một bộ đếm kỳ 'all' chạy mãi, không đặt lại theo năm (chốt 24/12 ý 1; dòng kỳ năm cũ chỉ làm sàn), dạng HD
 *    đặt lại vì có năm trong mã;
 *  - đổi ketoan → local (chốt 24/12 ý 2): số đầu tiên WP cấp = số cuối 'bt' của shop ở website + 1;
 *  - đối soát: missing() báo số đã cấp chưa dùng (range_expired / reserved_unused).
 */
require __DIR__ . '/g5-test-lib.php';

$SITE = (int) (getenv('POS_SITE') ?: 2);
$OTHER = (int) (getenv('POS_OTHER_SITE') ?: 3);
if (!is_multisite() || !get_site($SITE) || !get_site($OTHER) || !class_exists('TGS_POS_Local_Sequence')) {
    fwrite(STDERR, "Cần multisite có site $SITE, $OTHER và lớp TGS_POS_Local_Sequence.\n");
    exit(2);
}
$S = 'TGS_POS_Local_Sequence';
$A = 'TGS_POS_Local_Api';
echo 'cầu nối: ' . (class_exists('TGS_Acc_Source') ? 'bật' : 'tắt') . ' · tsm: ' . (defined('TGS_SHOP_MANAGEMENT_VERSION') || class_exists('TGS_Shop_Management') ? 'bật' : 'tắt') . "\n";

/* ---------------- hàm thuần ---------------- */
check('mã shop: số 10000 → 08022BT10000', $S::shop_sale_code('08022', 10000) === '08022BT10000');
check('mã shop: hết dải BT sang BU (100000 → 08022BU00001)', $S::shop_sale_code('08022', 100000) === '08022BU00001');
check('mã shop: đọc ngược', $S::shop_sale_no('08022', '08022BU00001') === 100000 && $S::shop_sale_no('08022', '08022BT10000') === 10000);
check('mã shop: mã shop khác / dạng lạ → null', $S::shop_sale_no('08022', '08023BT10000') === null && $S::shop_sale_no('08022', 'BH2612000001') === null);
check('dạng: mã chi nhánh 1–5 chữ / số → shop, khác → HD', $S::scheme('cntes')['mode'] === 'shop' && $S::scheme('TEST02')['mode'] === 'legacy' && $S::scheme('CN-1')['mode'] === 'legacy');
check('HD: HD{yyMM}{6}', $S::format_code(['mode' => 'legacy'], 7, '2026-12-24') === 'HD2612000007');
check('HD: đọc ngược ra năm + số', $S::parse_code(['mode' => 'legacy'], 'HD2612000007') === ['period' => '2026', 'no' => 7]);

/* ---------------- dựng môi trường site thử ---------------- */
global $wpdb;
$staff2 = g5_user('g5_staff2', [$SITE => 'tmd_pos_user']);
$staff3 = g5_user('g5_staff3', [$OTHER => 'tmd_pos_user']);

switch_to_blog($SITE);
$orig_branch = get_option('tgs_pos_branch_code', null);
$orig_bt = $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", 'tgs_pos_sale_seq_bt'));
$orig_mode = TGS_POS_Site::opt($SITE, 'tgs_pos_source_mode', null);

function g5_drop_tables()
{
    global $wpdb;
    foreach (['counters', 'code_ranges', 'code_uses'] as $n) $wpdb->query('DROP TABLE IF EXISTS ' . TGS_POS_Local_Api::table($n));
    delete_option(TGS_POS_Local_Api::SCHEMA_OPTION);
}
function g5_bt_raw()
{
    global $wpdb;
    return (int) $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", 'tgs_pos_sale_seq_bt'));
}
function g5_set_bt($n)
{
    global $wpdb;
    $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name = %s", 'tgs_pos_sale_seq_bt'));
    $wpdb->insert($wpdb->options, ['option_name' => 'tgs_pos_sale_seq_bt', 'option_value' => (string) $n, 'autoload' => 'no']);
    wp_cache_delete('tgs_pos_sale_seq_bt', 'options');
    wp_cache_delete('notoptions', 'options');
}
function g5_reserve($device, array $extra = [], array $headers = [])
{
    return g5_rest('POST', '/pos/sequences/reserve', array_merge(['kind' => 'sale', 'deviceId' => $device], $extra), $headers);
}

// Mã chi nhánh = tiền tố mã phiếu 'bt' của website (TGS_POS_Sale_Code::site_prefix) để kiểm phần "không trùng website".
$prefix = TGS_POS_Sale_Code::site_prefix($SITE);
update_option('tgs_pos_branch_code', 'CNTES');
g5_drop_tables();
g5_set_bt(10500);
check('mã chi nhánh site thử = CNTES = tiền tố bt của website', $A::branch_code() === 'CNTES' && $prefix === 'CNTES', $A::branch_code() . ' / ' . $prefix);

/* ---------------- quyền ---------------- */
g5_mode($SITE, null);
wp_set_current_user($staff2);
[$st, $d] = g5_reserve('MAY-A');
check('mặc định nguồn ketoan → 409 POS_SOURCE_KETOAN (khuôn ok:false)', $st === 409 && ($d['code'] ?? '') === 'POS_SOURCE_KETOAN' && ($d['ok'] ?? null) === false && ($d['error']['code'] ?? '') === 'POS_SOURCE_KETOAN', "$st " . wp_json_encode($d));
check('nguồn ketoan: chưa tạo bảng nào', !$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $A::table('code_ranges'))));

g5_mode($SITE, 'local');
wp_set_current_user(0);
[$st] = g5_reserve('MAY-A');
check('chưa đăng nhập → 401', $st === 401, "$st");
wp_set_current_user($staff2);
[$st, $d] = g5_rest('POST', '/pos/sequences/reserve', ['kind' => 'sale', 'deviceId' => 'MAY-A'], [], false);
check('thiếu nonce → 403', $st === 403, "$st " . wp_json_encode($d));
[$st, $d] = g5_rest('POST', '/pos/sequences/reserve', ['kind' => 'sale', 'deviceId' => 'MAY-A'], [], 'sai-nonce');
check('sai nonce → 403', $st === 403, "$st");
wp_set_current_user($staff3);
[$st, $d] = g5_reserve('MAY-A');
check('nhân viên shop khác → 403 POS-AUTH-FORBIDDEN_SITE', $st === 403 && ($d['code'] ?? '') === 'POS-AUTH-FORBIDDEN_SITE', "$st " . wp_json_encode($d));
wp_set_current_user($staff2);
[$st, $d] = g5_reserve('MAY-A', [], ['X-Branch' => 'TEST03']);
check('X-Branch của shop khác → 403 POS-AUTH-FORBIDDEN_BRANCH', $st === 403 && ($d['code'] ?? '') === 'POS-AUTH-FORBIDDEN_BRANCH', "$st " . wp_json_encode($d));
[$st, $d] = g5_reserve('MAY-A', ['kind' => 'return']);
check('kind return → 422 (G8)', $st === 422 && ($d['error']['details']['field'] ?? '') === 'kind', "$st " . wp_json_encode($d));
[$st, $d] = g5_rest('POST', '/pos/sequences/reserve', ['kind' => 'sale']);
check('thiếu deviceId → 422', $st === 422 && ($d['code'] ?? '') === 'VALIDATION_ERROR', "$st " . wp_json_encode($d));
[$st, $d] = g5_reserve('máy có dấu');
check('deviceId ký tự lạ → 422', $st === 422, "$st");
$n_ranges = static function () use ($A, $wpdb) { return (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . $A::table('code_ranges')); };
check('các lần bị từ chối không cấp dải nào', $n_ranges() === 0);

/* ---------------- giữ số ---------------- */
[$st, $d, $h] = g5_reserve('MAY-A', [], ['X-Branch' => 'cntes']);
$codesA = $d['data']['codes'] ?? [];
check('máy A: 200 số', $st === 200 && count($codesA) === 200, "$st " . substr(wp_json_encode($d), 0, 300));
check('đổi ketoan → local: máy A bắt đầu sau số cuối bt của website (CNTESBT10501 … CNTESBT10700)', ($codesA[0] ?? '') === 'CNTESBT10501' && ($codesA[199] ?? '') === 'CNTESBT10700', ($codesA[0] ?? '') . ' … ' . ($codesA[199] ?? ''));
$exp = strtotime($d['data']['expiresAt'] ?? '');
check('máy A: hạn 7 ngày (UTC …Z)', $exp && abs($exp - (time() + 7 * 86400)) < 300 && substr($d['data']['expiresAt'], -1) === 'Z', $d['data']['expiresAt'] ?? '');
check('khuôn { ok:true, data:{ kind, codes, expiresAt } } + X-TGS-POS-Source: wp-local', ($d['ok'] ?? null) === true && ($d['data']['kind'] ?? '') === 'sale' && ($h['X-TGS-POS-Source'] ?? '') === 'wp-local');
check('website nâng số cuối bt lên hết dải (10700)', g5_bt_raw() === 10700, (string) g5_bt_raw());

[$st, $d] = g5_reserve('MAY-A');
check('gửi lại (còn ≥ 20 số) → đúng 200 số cũ, không cấp dải mới', $st === 200 && ($d['data']['codes'] ?? null) === $codesA && $n_ranges() === 1, "$st ranges=" . $n_ranges());

[$st, $d] = g5_rest('POST', '/pos/sequences/reserve', ['kind' => 'sale'], ['X-Device-Id' => 'MAY-B']);
$codesB = $d['data']['codes'] ?? [];
check('máy B (header X-Device-Id): dải khác, nối tiếp (CNTESBT10701 …)', $st === 200 && count($codesB) === 200 && $codesB[0] === 'CNTESBT10701' && !array_intersect($codesA, $codesB), ($codesB[0] ?? '') . " $st");

/* ---------------- dùng số ---------------- */
$wpdb->query('START TRANSACTION');
$c1 = $S::claim($codesA[0], 'MAY-A', 'don-1');
$wpdb->query('COMMIT');
check('claim: đúng máy, còn hạn → ok', $c1['ok'] === true, wp_json_encode($c1));
check('claim: số đã dùng → used (gửi trùng không ghi hai đơn một số)', $S::claim($codesA[0], 'MAY-A', 'don-2') === ['ok' => false, 'reason' => 'used']);
check('claim: số của máy khác → other_device', $S::claim($codesA[1], 'MAY-B', 'don-3') === ['ok' => false, 'reason' => 'other_device']);
check('claim: mã kế toán BH… → not_series', $S::claim('BH2612000001', 'MAY-A', 'don-4') === ['ok' => false, 'reason' => 'not_series']);
check('claim: số chưa cấp → not_issued', $S::claim('CNTESBT99999', 'MAY-A', 'don-5') === ['ok' => false, 'reason' => 'not_issued']);
check('claim: không mã → no_code', $S::claim('', 'MAY-A', 'don-6') === ['ok' => false, 'reason' => 'no_code']);
check('claim: chữ thường vẫn nhận (cntesbt…)', $S::claim(strtolower($codesA[1]), 'MAY-A', 'don-7')['ok'] === true);

// Dùng tới khi còn 19 số → xin thêm dải.
for ($i = 2; $i <= 180; $i++) $S::claim($codesA[$i], 'MAY-A', 'don-a' . $i);
[$st, $d] = g5_reserve('MAY-A');
$codesA2 = $d['data']['codes'] ?? [];
check('còn 19 số (< 20) → thêm một dải: 19 + 200 số', $st === 200 && count($codesA2) === 219 && $codesA2[0] === $codesA[181] && end($codesA2) === 'CNTESBT11100', "$st " . count($codesA2) . ' ' . end($codesA2));
check('máy A giữ 2 dải còn hạn', (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . $A::table('code_ranges') . ' WHERE device_id = %s', 'MAY-A')) === 2);

// Dải hết hạn.
$wpdb->update($A::table('code_ranges'), ['expires_at' => gmdate('Y-m-d H:i:s', time() - 60)], ['device_id' => 'MAY-B']);
check('claim: dải hết hạn → expired', $S::claim($codesB[0], 'MAY-B', 'don-b0') === ['ok' => false, 'reason' => 'expired']);
[$st, $d] = g5_reserve('MAY-B');
$codesB2 = $d['data']['codes'] ?? [];
check('máy B dải cũ hết hạn → dải mới, không trả lại số hết hạn', $st === 200 && count($codesB2) === 200 && !array_intersect($codesB, $codesB2) && $codesB2[0] === 'CNTESBT11101', "$st " . ($codesB2[0] ?? ''));
$miss = $S::missing(5000);
$reasons = [];
foreach ($miss as $m) $reasons[$m['code']] = $m['reason'];
check('đối soát: số dải hết hạn chưa dùng → range_expired', ($reasons[$codesB[0]] ?? '') === 'range_expired' && count(array_filter($reasons, static function ($r) { return $r === 'range_expired'; })) === 200);
check('đối soát: số còn hạn chưa dùng → reserved_unused; số đã dùng không báo', ($reasons[$codesA2[0]] ?? '') === 'reserved_unused' && !isset($reasons[$codesA[0]]));

// Tối đa 3 dải còn hạn: máy C dùng gần hết 3 dải.
$used_all = static function ($codes, $dev) use ($S) { foreach ($codes as $i => $c) if ($i < count($codes) - 19) $S::claim($c, $dev, 'don-' . $c); };
[, $d] = g5_reserve('MAY-C');
$used_all($d['data']['codes'], 'MAY-C');
[, $d] = g5_reserve('MAY-C');
check('máy C dải 2: 19 + 200', count($d['data']['codes']) === 219);
$used_all($d['data']['codes'], 'MAY-C');
[, $d] = g5_reserve('MAY-C');
check('máy C dải 3: 19 + 200', count($d['data']['codes']) === 219);
$used_all($d['data']['codes'], 'MAY-C');
$before = $n_ranges();
[$st, $d] = g5_reserve('MAY-C');
check('máy C đủ 3 dải còn hạn, còn < 20 số → 409 POS_SEQUENCE_LIMIT', $st === 409 && ($d['code'] ?? '') === 'POS_SEQUENCE_LIMIT' && $n_ranges() === $before, "$st " . wp_json_encode($d));

// Đơn không dùng được số máy gửi → cấp một số ngay (P-0: không chặn bán vì số).
$counter = (int) $wpdb->get_var('SELECT MAX(last_no) FROM ' . $A::table('counters'));
$wpdb->query('START TRANSACTION');
$one = $S::issue_one('don-x', 'MAY-C', $A::today());
$wpdb->query('COMMIT');
$S::after_commit($one);
check('issue_one: số kế tiếp của bộ đếm, ghi đã dùng', $one === $S::shop_sale_code('CNTES', $counter + 1) && $S::claim($one, 'MAY-C', 'don-y')['reason'] === 'not_issued', (string) $one);
check('issue_one: website nâng theo', g5_bt_raw() === $counter + 1, g5_bt_raw() . ' vs ' . ($counter + 1));
$dup = (int) $wpdb->get_var('SELECT COUNT(*) FROM (SELECT code FROM ' . $A::table('code_uses') . ' GROUP BY code HAVING COUNT(*) > 1) x');
check('không mã nào dùng hai lần', $dup === 0);

// [2026-12-24 Võ Hoàng] Chốt anh Hoàng 24/12 ý 1: bộ đếm {shop}BT{5} chạy mãi, không đặt lại theo năm — một dòng kỳ 'all' (đóng góp)
$last = (int) $wpdb->get_var('SELECT MAX(last_no) FROM ' . $A::table('counters'));
$next_year = ((int) substr($A::today(), 0, 4) + 1) . '-01-02';
[$st, $d] = g5_reserve('MAY-D', ['businessDate' => $next_year]);
check('năm mới (mã shop không có năm): nối tiếp số cuối, không về 10000', $st === 200 && $d['data']['codes'][0] === $S::shop_sale_code('CNTES', $last + 1), ($d['data']['codes'][0] ?? '') . " $st");
$periods = (array) $wpdb->get_col('SELECT period FROM ' . $A::table('counters') . " WHERE kind = 'sale'");
check('dạng shop: chỉ MỘT dòng bộ đếm kỳ all, không có dòng theo năm (không đặt lại theo năm)', $periods === ['all'], wp_json_encode($periods));
check('dạng shop: kỳ của bộ đếm không phụ thuộc ngày bán', $S::period_of('2026-12-31', $S::scheme('CNTES')) === 'all' && $S::period_of('2031-01-01', $S::scheme('CNTES')) === 'all' && $S::period_of('2027-01-03') === '2027');
$ranges_period = (array) $wpdb->get_col('SELECT DISTINCT period FROM ' . $A::table('code_ranges'));
check('dạng shop: dải cấp năm sau cũng ghi kỳ all', $ranges_period === ['all'], wp_json_encode($ranges_period));
[$st, $d] = g5_reserve('MAY-D2', ['businessDate' => ((int) substr($A::today(), 0, 4) + 2) . '-06-01']);
check('hai năm sau vẫn nối tiếp (không về 10000)', $st === 200 && $d['data']['codes'][0] === $S::shop_sale_code('CNTES', $last + 201), ($d['data']['codes'][0] ?? '') . " $st");
// Bảng từ bản G5 đầu có dòng kỳ năm ('2026') mà chưa có dòng 'all': dòng 'all' dựng từ số cao nhất đó, không về 10000, không trùng.
$top = (int) $wpdb->get_var('SELECT MAX(last_no) FROM ' . $A::table('counters'));
$wpdb->query('UPDATE ' . $A::table('counters') . " SET period = '2026' WHERE kind = 'sale' AND period = 'all'");
[$st, $d] = g5_reserve('MAY-D3');
check('nâng cấp từ dòng kỳ năm cũ → dòng all nối tiếp số cao nhất', $st === 200 && $d['data']['codes'][0] === $S::shop_sale_code('CNTES', $top + 1)
    && (int) $wpdb->get_var('SELECT last_no FROM ' . $A::table('counters') . " WHERE kind = 'sale' AND period = 'all'") === $top + 200, ($d['data']['codes'][0] ?? '') . " $st");

// Website đã bán xa hơn bộ đếm WP (ví dụ shop quay về ketoan một thời gian) → WP nhảy lên trên số website.
g5_set_bt(20000);
[$st, $d] = g5_reserve('MAY-E');
check('website số cuối 20000 → dải mới bắt đầu 20001 (không trùng)', $st === 200 && $d['data']['codes'][0] === 'CNTESBT20001', ($d['data']['codes'][0] ?? '') . " $st");

/* ---------------- dạng HD (mã chi nhánh không hợp dạng shop) ---------------- */
g5_drop_tables();
$bt_before = g5_bt_raw();
update_option('tgs_pos_branch_code', 'CN-TEST02');
[$st, $d] = g5_reserve('MAY-F', ['businessDate' => '2026-12-24']);
check('HD: tháng 12/2026 → HD2612000001 …', $st === 200 && $d['data']['codes'][0] === 'HD2612000001' && $d['data']['codes'][199] === 'HD2612000200', ($d['data']['codes'][0] ?? '') . " $st");
check('HD: website bt không bị nâng (mã không phải dạng shop)', g5_bt_raw() === $bt_before && $bt_before === 20200, g5_bt_raw() . ' / ' . $bt_before);
[$st, $d] = g5_reserve('MAY-G', ['businessDate' => '2027-01-03']);
check('HD: năm mới đặt lại (mã có năm) → HD2701000001', $st === 200 && $d['data']['codes'][0] === 'HD2701000001', ($d['data']['codes'][0] ?? '') . " $st");
check('HD: claim đúng kỳ', $S::claim('HD2701000001', 'MAY-G', 'don-g')['ok'] === true && $S::claim('HD2612000001', 'MAY-G', 'don-g2')['reason'] === 'other_device');

/* ---------------- dọn ---------------- */
g5_drop_tables();
if ($orig_branch === null) delete_option('tgs_pos_branch_code'); else update_option('tgs_pos_branch_code', $orig_branch);
if ($orig_bt === null) $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name = %s", 'tgs_pos_sale_seq_bt')); else g5_set_bt($orig_bt);
g5_mode($SITE, $orig_mode);
restore_current_blog();
require_once ABSPATH . 'wp-admin/includes/ms.php';
wpmu_delete_user($staff2);
wpmu_delete_user($staff3);
check('dọn: site thử trở lại nguồn ketoan', TGS_POS_Source_Mode::get($SITE) === 'ketoan');
g5_done();
