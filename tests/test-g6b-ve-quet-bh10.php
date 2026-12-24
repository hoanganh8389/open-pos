<?php
if (PHP_SAPI !== 'cli') exit;
// [2026-12-24 Nguyễn Văn Thủy] G6b — kiểm vé quét BH10 của tài khoản kỹ thuật theo shop (đóng góp)
/**
 * Kiểm TGS_POS_Sweep_Ticket trên WordPress multisite TẠM (site 2 = shop thử).
 *
 *   POS_SECURITY_DISPOSABLE=1 php <WP>/wp-content/plugins/tgs_pos/tests/test-g6b-ve-quet-bh10.php
 *   G5_BRIDGE_OFF=1 → cầu nối TẮT.
 *
 * Kiểm: chưa bật → không có vé; chỉ quản trị mạng bật / tắt (quản trị shop, thu ngân bị từ chối); vé = quyền ĐÚNG ['phieu-ban:read']
 * kể cả khi bộ lọc vé thu ngân (tgs_pos_react_ticket_perms) cố thêm pos:sell / pos:report; gắn chi nhánh của shop; hạn ≤ 60 giây; nonce
 * khác nhau mỗi vé; chữ ký đúng khoá chung; sub khuôn biz:…; không tạo người dùng WordPress nào; không khoá chung → không có vé (không
 * lùi wp_salt); shop chưa có mã chi nhánh → không có vé; tắt → hết vé; nhật ký bật / tắt.
 */
require __DIR__ . '/g5-test-lib.php';

$SITE = (int) (getenv('POS_SITE') ?: 2);
if (!is_multisite() || !get_site($SITE) || !class_exists('TGS_POS_Sweep_Ticket') || !class_exists('TGS_POS_React_Shell')) {
    fwrite(STDERR, "Cần multisite có site $SITE và lớp TGS_POS_Sweep_Ticket / TGS_POS_React_Shell.\n");
    exit(2);
}
$S = 'TGS_POS_Sweep_Ticket';
echo 'cầu nối: ' . (class_exists('TGS_Acc_Config') ? 'bật' : 'tắt') . "\n";
global $wpdb;
$orig_acc = get_site_option($S::OPTION, null);
$orig_log = get_site_option($S::LOG, null);
$orig_branch = TGS_POS_Site::opt($SITE, 'tgs_pos_branch_code', null);
$acc_cfg = class_exists('TGS_Acc_Config') ? TGS_Acc_Config::OPTION : '';
$orig_net = $acc_cfg !== '' ? get_site_option($acc_cfg, null) : null;
$staff = g5_user('g6b_vq_staff', [$SITE => 'tmd_pos_user']);
$shopadmin = g5_user('g6b_vq_admin', [$SITE => 'administrator']);
$super = 0;
foreach (get_super_admins() as $login) { $u = get_user_by('login', $login); if ($u) { $super = (int) $u->ID; break; } }
$users0 = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->users}");
$dec = static function ($t) { $p = explode('.', (string) $t); return count($p) === 2 ? json_decode(base64_decode(strtr($p[0], '-_', '+/')), true) : null; };
$b64 = static function ($s) { return rtrim(strtr(base64_encode($s), '+/', '-_'), '='); };
// Mã chi nhánh thử nếu shop chưa có (dọn ở cuối).
if (trim((string) TGS_POS_React_Shell::branch_code($SITE)) === '') TGS_POS_Site::set($SITE, 'tgs_pos_branch_code', 'G6BVQ');
$BR = (string) TGS_POS_React_Shell::branch_code($SITE);

try {
    delete_site_option($S::OPTION);
    /* ---------------- quyền bật / tắt ---------------- */
    check('chưa bật → không có vé', $S::ticket($SITE) === null && !$S::is_enabled($SITE));
    foreach (['thu ngân' => $staff, 'quản trị shop' => $shopadmin, 'chưa đăng nhập' => 0] as $who => $uid) {
        $r = $S::enable($SITE, $uid);
        check("$who không bật được tài khoản quét (403)", is_wp_error($r) && $r->get_error_code() === 'tgs_pos_sweep_forbidden' && !$S::is_enabled($SITE));
    }
    check('shop không tồn tại → không bật', is_wp_error($S::enable(999999, $super)));
    $a = $S::enable($SITE, $super);
    check('quản trị mạng bật được; lưu sub kỹ thuật biz:…, email kỹ thuật', is_array($a) && $S::is_enabled($SITE) && preg_match('/^biz:[A-Za-z0-9_-]{1,64}$/', $a['sub'])
        && strpos($a['email'], 'tgs-pos-sweep+b' . $SITE . '@') === 0 && (int) $a['by'] === $super, wp_json_encode($a));
    check('không tạo người dùng WordPress nào (không mật khẩu, không đăng nhập WP, không quyền POS)', (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->users}") === $users0
        && !get_user_by('email', $a['email']) && !get_user_by('login', $S::identity($SITE)['login']));
    check('nhật ký ghi lần bật', (get_site_option($S::LOG, [])[0]['action'] ?? '') === 'enable');

    /* ---------------- khoá chung ---------------- */
    $no_const = !defined('TGS_POS_SSO_SECRET');
    if ($no_const) {
        $ketoan_const = defined('TGS_KETOAN_SSO_SECRET') && TGS_KETOAN_SSO_SECRET !== '';
        if ($acc_cfg !== '' && !$ketoan_const) {
            $v = is_array($orig_net) ? $orig_net : [];
            unset($v['sso_secret']);
            update_site_option($acc_cfg, $v);
        }
        if (!$ketoan_const) check('không có khoá chung → không có vé (không lùi về wp_salt)', $S::ticket($SITE) === null);
        define('TGS_POS_SSO_SECRET', bin2hex(random_bytes(20)));
    }
    $SECRET = (string) TGS_POS_SSO_SECRET;

    /* ---------------- vé ---------------- */
    $evil = static function ($p) { return array_merge((array) $p, ['pos:sell', 'pos:report', 'documents:write']); };
    add_filter('tgs_pos_react_ticket_perms', $evil, PHP_INT_MAX);
    wp_set_current_user($super);
    $t1 = $S::ticket($SITE);
    $t2 = $S::ticket($SITE);
    wp_set_current_user(0);
    remove_filter('tgs_pos_react_ticket_perms', $evil, PHP_INT_MAX);
    $c1 = $dec($t1);
    $c2 = $dec($t2);
    [$tb, $ts] = explode('.', (string) $t1);
    check('vé có quyền ĐÚNG ["phieu-ban:read"] — bộ lọc vé thu ngân thêm pos:sell / pos:report cũng không vào', is_array($c1) && $c1['perms'] === ['phieu-ban:read'], wp_json_encode($c1['perms'] ?? null));
    check('vé không bao giờ mang pos:sell / pos:report', !in_array('pos:sell', (array) ($c1['perms'] ?? []), true) && !in_array('pos:report', (array) ($c1['perms'] ?? []), true));
    check('vé gắn chi nhánh của shop', ($c1['branch_code'] ?? '') === $BR && $BR !== '', ($c1['branch_code'] ?? '') . ' / ' . $BR);
    check('vé hạn ≤ 60 giây, sub kỹ thuật, không wp_user_id', ($c1['exp'] - $c1['iat']) <= 60 && $c1['exp'] > time() && $c1['sub'] === 'biz:tgs-pos-sweep-b' . $SITE && !isset($c1['wp_user_id']));
    check('mỗi vé một nonce (kế toán tiêu vé một lần)', !empty($c1['nonce']) && $c1['nonce'] !== ($c2['nonce'] ?? '') && $t1 !== $t2);
    check('chữ ký HMAC-SHA256 bằng khoá chung', hash_equals($b64(hash_hmac('sha256', $tb, $SECRET, true)), $ts));
    check('vé không phụ thuộc người đang đăng nhập (không quyền POS nào kéo theo)', $dec($S::ticket($SITE))['perms'] === ['phieu-ban:read']);
    if (class_exists('TGS_Acc_Config')) check('aud theo cầu nối', ($c1['aud'] ?? '') === TGS_Acc_Config::sso_aud());

    /* ---------------- chi nhánh ---------------- */
    // Shop khác: chưa có mã chi nhánh → không có vé; có mã → vé gắn đúng mã của shop đó.
    $other = (int) (getenv('POS_OTHER_SITE') ?: 3);
    if (get_site($other)) {
        $S::enable($other, $super);
        if (trim((string) TGS_POS_React_Shell::branch_code($other)) === '') {
            check('shop chưa có mã chi nhánh → không có vé', $S::ticket($other) === null);
        } else {
            check('shop khác: vé gắn đúng chi nhánh của shop đó', ($dec($S::ticket($other))['branch_code'] ?? '') === (string) TGS_POS_React_Shell::branch_code($other)
                && (string) TGS_POS_React_Shell::branch_code($other) !== $BR);
        }
        $S::disable($other, $super);
    }

    /* ---------------- tắt ---------------- */
    $r = $S::disable($SITE, $shopadmin);
    check('quản trị shop không tắt được', is_wp_error($r) && $S::is_enabled($SITE));
    check('quản trị mạng tắt → hết vé', $S::disable($SITE, $super) === true && !$S::is_enabled($SITE) && $S::ticket($SITE) === null);
    check('nhật ký ghi lần tắt', (get_site_option($S::LOG, [])[0]['action'] ?? '') === 'disable');
    $log = (string) @file_get_contents(WP_CONTENT_DIR . '/debug.log');
    check('nhật ký PHP không chứa vé', strpos($log, (string) $t1) === false);
} finally {
    $orig_acc === null ? delete_site_option($S::OPTION) : update_site_option($S::OPTION, $orig_acc);
    $orig_log === null ? delete_site_option($S::LOG) : update_site_option($S::LOG, $orig_log);
    if ($acc_cfg !== '') ($orig_net === null ? delete_site_option($acc_cfg) : update_site_option($acc_cfg, $orig_net));
    $orig_branch === null ? TGS_POS_Site::del($SITE, 'tgs_pos_branch_code') : TGS_POS_Site::set($SITE, 'tgs_pos_branch_code', $orig_branch);
    require_once ABSPATH . 'wp-admin/includes/ms.php';
    wpmu_delete_user($staff);
    wpmu_delete_user($shopadmin);
}
check('dọn: trả lại tài khoản quét + khoá SSO + mã chi nhánh', get_site_option($S::OPTION, null) === $orig_acc && ($acc_cfg === '' || get_site_option($acc_cfg, null) === $orig_net));
g5_done();
