<?php
if (PHP_SAPI !== 'cli') exit;
// [2027-01-02 Võ Hoàng] G11 bước 2 — kiểm ghép máy tính: mã ghép một lần, token băm, chỉ route thu ngân, thu hồi, đường lùi, web POS không đổi (đóng góp)
/**
 * Kiểm TGS_POS_Device_Token trên WordPress multisite TẠM (site 2 = shop thử). Người dùng g11t_*, mặt hàng G5T-*, id đơn a5e1…; dọn ở cuối.
 *
 *   POS_SECURITY_DISPOSABLE=1 php <WP>/wp-content/plugins/tgs_pos/tests/test-g11-token-thiet-bi.php
 *
 * Phần xác thực qua HTTP thật (determine_current_user, rest_authentication_errors) chạy ở kịch bản desktop/scripts/scenario.mjs.
 */
require __DIR__ . '/g5-test-lib.php';

$SITE = (int) (getenv('POS_SITE') ?: 2);
$OTHER = (int) (getenv('POS_OTHER_SITE') ?: 3);
if (!is_multisite() || !get_site($SITE) || !class_exists('TGS_POS_Device_Token')) {
    fwrite(STDERR, "Cần multisite có site $SITE và tgs_pos có TGS_POS_Device_Token.\n");
    exit(2);
}
global $wpdb;
$D = 'TGS_POS_Device_Token';
$admin = g5_user('g11t_admin', [$SITE => 'administrator']);
$staff = g5_user('g11t_staff', [$SITE => 'tmd_pos_user']);
$outsider = g5_user('g11t_other', [$OTHER => 'tmd_pos_user']);
switch_to_blog($SITE);
$orig_mode = TGS_POS_Site::opt($SITE, 'tgs_pos_source_mode', null);
$orig_opt = get_site_option($D::OPT_ENABLED, null);
delete_site_option($D::OPT_ENABLED);
$wpdb->query('DROP TABLE IF EXISTS ' . $D::table());
delete_option($D::SCHEMA_OPTION);
wp_clear_scheduled_hook(TGS_POS_Local_Outbox::HOOK);
g5_cleanup_shop();
g5_seed_shop($SITE);
g5_mode($SITE, 'local');
$T = $D::table();
$ip = '203.0.113.' . random_int(1, 200);
delete_transient('tgs_pos_pair_fail_' . md5($ip));
$reset = static function () use ($D) { $D::authenticate('', '', 'GET', ''); };

/* ---------------- cấp mã ---------------- */
check('mặc định bật ghép máy', $D::enabled());
$r = $D::issue_code($staff, 'Quầy thử', $staff);
check('thu ngân (không phải quản trị shop) không cấp được mã', is_wp_error($r) && $r->get_error_code() === 'POS_DEVICE_FORBIDDEN', $r);
$r = $D::issue_code($outsider, 'Quầy thử', $admin);
check('tài khoản của shop khác không đứng tên máy được', is_wp_error($r) && $r->get_error_code() === 'POS_DEVICE_CASHIER', $r);
$issued = $D::issue_code($staff, 'Quầy thử', $admin);
check('quản trị shop cấp mã: dạng XXXXX-XXXXX, hạn 10 phút', is_array($issued) && preg_match('/^[2-9A-HJKMNP-Z]{5}-[2-9A-HJKMNP-Z]{5}$/', $issued['code'])
    && abs(strtotime($issued['expiresAt']) - time() - 600) < 5, $issued);
$row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$T} WHERE id = %d", $issued['id']), ARRAY_A);
$norm = str_replace('-', '', $issued['code']);
check('CSDL giữ băm của mã, không giữ mã', $row['pair_hash'] === hash('sha256', $norm) && strpos(implode('|', $row), $norm) === false, $row);

/* ---------------- ghép ---------------- */
$bad = $D::pair('', '', '', $ip);
check('thiếu mã → 401 (không tính lượt sai)', is_wp_error($bad) && $bad->get_error_code() === 'POS_DEVICE_CODE_INVALID' && !get_transient('tgs_pos_pair_fail_' . md5($ip)), $bad);
$bad = $D::pair('ABCDE-FGHJK', 'MAY-G11T', 'PC quầy', $ip);
check('mã sai → 401 POS_DEVICE_CODE_INVALID', is_wp_error($bad) && $bad->get_error_code() === 'POS_DEVICE_CODE_INVALID', $bad);
$bad = $D::pair($issued['code'], 'may tinh/1', 'PC quầy', $ip);
check('mã máy sai khuôn → 422', is_wp_error($bad) && $bad->get_error_code() === 'VALIDATION_ERROR', $bad);
$p = $D::pair(strtolower(substr($norm, 0, 5)) . ' ' . substr($norm, 5), 'MAY-G11T', 'PC quầy', $ip);
check('mã đúng (gõ chữ thường, có khoảng trắng) → token tgsd_…, gắn thu ngân + chi nhánh', is_array($p) && strpos($p['token'], 'tgsd_') === 0 && strlen($p['token']) >= 45
    && $p['deviceId'] === 'MAY-G11T' && $p['user']['id'] === $staff && $p['branch'] === TGS_POS_Local_Api::branch_code(), $p);
$TOKEN = is_array($p) ? $p['token'] : '';
$row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$T} WHERE id = %d", $issued['id']), ARRAY_A);
check('CSDL: token băm sha256, không giữ token, mã ghép đã xoá; gắn mã máy + IP lúc ghép', $row['status'] === 'active' && $row['token_hash'] === hash('sha256', $TOKEN)
    && strpos(implode('|', $row), $TOKEN) === false && $row['pair_hash'] === null && $row['device_id'] === 'MAY-G11T' && $row['paired_ip'] === $ip, $row);
$again = $D::pair($issued['code'], 'MAY-KHAC', '', $ip);
check('mã đã dùng → 401, không ghép máy thứ hai', is_wp_error($again) && $again->get_error_code() === 'POS_DEVICE_CODE_INVALID', $again);
$old = $D::issue_code($staff, 'Hết hạn', $admin);
$wpdb->update($T, ['pair_expires' => gmdate('Y-m-d H:i:s', time() - 1)], ['id' => $old['id']]);
$x = $D::pair($old['code'], 'MAY-G11X', '', $ip);
check('mã hết hạn → 401', is_wp_error($x) && $x->get_error_code() === 'POS_DEVICE_CODE_INVALID', $x);

/* ---------------- xác thực bằng token ---------------- */
$uid = $D::authenticate($TOKEN, 'MAY-G11T', 'GET', '/tgs-pos/v1/pos/bootstrap');
wp_set_current_user($uid);
check('token đúng + đúng máy + route bán → đăng nhập thay thu ngân của máy', $uid === $staff && $D::authenticated());
[$st, $b] = g5_rest('GET', '/pos/bootstrap', null, ['X-Device-Id' => 'MAY-G11T'], false);
check('bootstrap không nonce bằng token → 200, đúng chi nhánh', $st === 200 && ($b['data']['branch']['code'] ?? '') === TGS_POS_Local_Api::branch_code(), [$st, $b['code'] ?? '']);
[$st, $b] = g5_rest('POST', '/pos/sequences/reserve', ['kind' => 'sale', 'businessDate' => TGS_POS_Local_Api::today(), 'deviceId' => 'MAY-G11T'], ['X-Device-Id' => 'MAY-G11T'], false);
check('xin số không nonce bằng token → 200 (can_sell nhận token thay nonce)', $st === 200 && count($b['data']['codes'] ?? []) > 0, [$st, $b['code'] ?? '']);
$code1 = $b['data']['codes'][0] ?? '';
[$st, $b] = g5_rest('POST', '/pos/orders', g5_draft(1001, ['reservedCode' => $code1, 'deviceId' => 'MAY-G11T']), ['X-Device-Id' => 'MAY-G11T', 'Idempotency-Key' => 'k-g11t-1'], false);
check('ghi đơn không nonce bằng token → 201, đơn đứng tên thu ngân của máy, đúng số máy', $st === 201 && ($b['data']['order']['code'] ?? '') === $code1
    && (int) $wpdb->get_var($wpdb->prepare('SELECT user_id FROM ' . TGS_POS_Local_Api::table('local_orders') . ' WHERE order_id = %s', g5_draft(1001)['id'])) === $staff, [$st, $b['code'] ?? '', $b['message'] ?? '']);
check('máy của yêu cầu: đúng mã máy + tên máy', ($D::current_device()['device_id'] ?? '') === 'MAY-G11T' && ($D::current_device()['label'] ?? '') === 'Quầy thử');
[$st, $b] = g5_rest('POST', '/pos/sequences/reserve', ['kind' => 'sale', 'businessDate' => TGS_POS_Local_Api::today(), 'deviceId' => 'MAY-KHAC'], [], false);
check('token xin số cho máy khác (deviceId trong thân) → 403 POS_DEVICE_MISMATCH', $st === 403 && ($b['code'] ?? '') === 'POS_DEVICE_MISMATCH', [$st, $b['code'] ?? '']);
[$st, $b] = g5_rest('POST', '/pos/shifts/close', ['shiftId' => 'x', 'countedCash' => 0], [], false);
check('token gọi route ngoài danh sách (chốt ca WP) → 403 POS_DEVICE_ROUTE_FORBIDDEN', $st === 403 && ($b['code'] ?? '') === 'POS_DEVICE_ROUTE_FORBIDDEN', [$st, $b['code'] ?? '']);
[$st, $b] = g5_rest('GET', '/local-outbox', null, [], false);
check('token gọi route quản trị (hộp thư đi) → 403', $st === 403, [$st, $b['code'] ?? '']);
$reset();
foreach ([['GET', '/wp/v2/users'], ['POST', '/tgs-pos/v1/pos/shifts/open'], ['GET', '/tgs-pos/v1/local-outbox'], ['POST', '/tgs-pos/v1/pos/orders/abc/cancel'], ['GET', '/tgs-pos/v1/pos/reports/daily'], ['POST', '/tgs-pos/v1/desktop/pair']] as [$m, $route]) {
    $u = $D::authenticate($TOKEN, 'MAY-G11T', $m, $route);
    check("token không đăng nhập ở {$m} {$route}", $u === 0);
}
check('route cấm: lỗi xác thực POS_DEVICE_ROUTE_FORBIDDEN', ($e = (function () use ($D, $TOKEN) { $D::authenticate($TOKEN, 'MAY-G11T', 'GET', '/wp/v2/users'); $_SERVER[$D::HEADER] = $TOKEN; $r = $D::auth_errors(null); unset($_SERVER[$D::HEADER]); return $r; })()) instanceof WP_Error && $e->get_error_code() === 'POS_DEVICE_ROUTE_FORBIDDEN');
check('token đúng mà sai mã máy (X-Device-Id) → không đăng nhập', $D::authenticate($TOKEN, 'MAY-KHAC', 'GET', '/tgs-pos/v1/pos/bootstrap') === 0);
check('token lạ → không đăng nhập', $D::authenticate('tgsd_' . str_repeat('A', 43), 'MAY-G11T', 'GET', '/tgs-pos/v1/pos/bootstrap') === 0);

/* ---------------- web POS không đổi (trước / sau) ---------------- */
$reset();
wp_set_current_user($staff);
[$st, $b] = g5_rest('POST', '/pos/sequences/reserve', ['kind' => 'sale', 'businessDate' => TGS_POS_Local_Api::today(), 'deviceId' => 'WEB-1'], [], false);
check('web POS không token, không nonce → 403 rest_cookie_invalid_nonce (như cũ)', $st === 403 && ($b['code'] ?? '') === 'rest_cookie_invalid_nonce', [$st, $b['code'] ?? '']);
[$st, $b] = g5_rest('POST', '/pos/sequences/reserve', ['kind' => 'sale', 'businessDate' => TGS_POS_Local_Api::today(), 'deviceId' => 'WEB-1']);
check('web POS cookie + nonce → 200 (như cũ)', $st === 200, [$st, $b['code'] ?? '']);
[$st, $b] = g5_rest('POST', '/pos/shifts/open', ['openingCash' => 0]);
check('web POS: route ngoài danh sách token vẫn chạy bằng nonce (mở ca → 201)', $st === 201, [$st, $b['code'] ?? '']);
[$st] = g5_rest('POST', '/pos/shifts/close', ['shiftId' => $b['data']['id'] ?? 'x', 'countedCash' => 0]);

/* ---------------- quyền POS của site vẫn áp cho tài khoản của máy ---------------- */
remove_user_from_blog($staff, $SITE);
clean_user_cache($staff);
$uid = $D::authenticate($TOKEN, 'MAY-G11T', 'GET', '/tgs-pos/v1/pos/bootstrap');
wp_set_current_user($uid);
[$st, $b] = g5_rest('GET', '/pos/bootstrap', null, [], false);
check('thu ngân của máy bị bỏ khỏi shop → 403 POS-AUTH-FORBIDDEN_SITE', $st === 403 && ($b['code'] ?? '') === 'POS-AUTH-FORBIDDEN_SITE', [$st, $b['code'] ?? '']);
add_user_to_blog($SITE, $staff, 'tmd_pos_user');
clean_user_cache($staff);

/* ---------------- đường lùi: tắt ghép ---------------- */
$reset();
update_site_option($D::OPT_ENABLED, '0');
$r = $D::issue_code($staff, 'Tắt', $admin);
check('tắt ghép → không cấp mã (POS_DEVICE_PAIRING_OFF)', is_wp_error($r) && $r->get_error_code() === 'POS_DEVICE_PAIRING_OFF', $r);
$r = $D::pair('ABCDE-FGHJK', 'MAY-G11Y', '', $ip);
check('tắt ghép → không đổi mã lấy token', is_wp_error($r) && $r->get_error_code() === 'POS_DEVICE_PAIRING_OFF', $r);
check('tắt ghép → máy đã ghép vẫn đẩy được đơn chờ', $D::authenticate($TOKEN, 'MAY-G11T', 'POST', '/tgs-pos/v1/pos/orders') === $staff);
delete_site_option($D::OPT_ENABLED);

/* ---------------- thu hồi ---------------- */
$reset();
$list = $D::devices();
check('danh sách máy: có máy đang dùng, không lộ băm', count(array_filter($list, static function ($d) { return $d['device_id'] === 'MAY-G11T' && $d['status'] === 'active'; })) === 1
    && !array_key_exists('token_hash', $list[0]) && !array_key_exists('pair_hash', $list[0]), $list);
$r = $D::revoke($issued['id'], $staff);
check('thu ngân không thu hồi được', is_wp_error($r) && $r->get_error_code() === 'POS_DEVICE_FORBIDDEN', $r);
check('quản trị shop thu hồi', $D::revoke($issued['id'], $admin) === true);
$_SERVER[$D::HEADER] = $TOKEN;
$u = $D::authenticate($TOKEN, 'MAY-G11T', 'POST', '/tgs-pos/v1/pos/orders');
$e = $D::auth_errors(null);
unset($_SERVER[$D::HEADER]);
check('token bị thu hồi → không đăng nhập, lỗi 401 POS_DEVICE_REVOKED', $u === 0 && $e instanceof WP_Error && $e->get_error_code() === 'POS_DEVICE_REVOKED' && ($e->get_error_data()['status'] ?? 0) === 401, $e);
check('thu hồi lần nữa → 404', is_wp_error($D::revoke($issued['id'], $admin)));

/* ---------------- ghép lại cùng máy: token cũ bị thu hồi ---------------- */
$a = $D::issue_code($staff, 'Lần 1', $admin);
$t1 = $D::pair($a['code'], 'MAY-G11R', '', $ip)['token'];
$b2 = $D::issue_code($staff, 'Lần 2', $admin);
$t2 = $D::pair($b2['code'], 'MAY-G11R', '', $ip)['token'];
check('ghép lại cùng mã máy → token mới chạy, token cũ bị thu hồi', $D::authenticate($t2, 'MAY-G11R', 'GET', '/tgs-pos/v1/pos/bootstrap') === $staff
    && $D::authenticate($t1, 'MAY-G11R', 'GET', '/tgs-pos/v1/pos/bootstrap') === 0);

/* ---------------- giới hạn lần sai ---------------- */
for ($i = 0; $i < $D::FAIL_MAX; $i++) $D::pair('ZZZZZ-ZZZZZ', 'MAY-G11Z', '', $ip);
$c = $D::issue_code($staff, 'Sau khoá', $admin);
$r = $D::pair($c['code'], 'MAY-G11Z', '', $ip);
check('sai mã ' . $D::FAIL_MAX . ' lần cùng IP → 429, kể cả mã đúng', is_wp_error($r) && $r->get_error_code() === 'POS_DEVICE_PAIR_LOCKED', $r);
check('IP khác vẫn ghép được', is_array($D::pair($c['code'], 'MAY-G11Z', '', '198.51.100.7')));
delete_transient('tgs_pos_pair_fail_' . md5($ip));

/* ---------------- dọn ---------------- */
$reset();
g5_cleanup_shop();
$wpdb->query('DROP TABLE IF EXISTS ' . $T);
delete_option($D::SCHEMA_OPTION);
$orig_mode === null ? TGS_POS_Site::del($SITE, 'tgs_pos_source_mode') : TGS_POS_Site::set($SITE, 'tgs_pos_source_mode', $orig_mode);
if ($orig_opt !== null) update_site_option($D::OPT_ENABLED, $orig_opt);
restore_current_blog();
foreach ([$admin, $staff, $outsider] as $u) {
    require_once ABSPATH . 'wp-admin/includes/ms.php';
    wpmu_delete_user($u);
}
g5_done();
