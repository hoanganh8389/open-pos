<?php
if (PHP_SAPI !== 'cli') exit;
// [2026-12-31 Võ Hoàng] Gộp main→dev (Hoàng chốt 31/12): trang đăng nhập /pos/ chặn wp-admin, trừ trang "Duyệt trả / đổi" (G8) cho người duyệt (đóng góp)
/**
 * Kiểm TGS_POS_Login::admin_blocked() + filter tgs_pos_login_open_admin_pages của TGS_POS_Local_Returns trên WordPress multisite TẠM.
 *
 *   POS_SECURITY_DISPOSABLE=1 php <WP>/wp-content/plugins/tgs_pos/tests/test-login-mien-duyet-tra.php
 *
 * Kiểm: người duyệt (vai trò trong danh sách mạng, không manage_options) mở được admin.php?page=tgs-pos-return-approvals ở shop local,
 * các trang wp-admin khác vẫn bị chặn; người không được duyệt, danh sách rỗng, shop nguồn ketoan → vẫn chặn trang đó; quản trị shop /
 * quản trị mạng không bị chặn; cổng ngầm (admin-post, AJAX) vẫn miễn như main.
 */
require __DIR__ . '/g5-test-lib.php';

$SITE = (int) (getenv('POS_SITE') ?: 2);
if (!is_multisite() || !get_site($SITE) || !class_exists('TGS_POS_Login') || !class_exists('TGS_POS_Local_Returns')) {
    fwrite(STDERR, "Cần multisite có site $SITE, lớp TGS_POS_Login và TGS_POS_Local_Returns.\n");
    exit(2);
}
$L = 'TGS_POS_Login';
$PAGE = TGS_POS_Local_Returns::PAGE;
$approver = g5_user('g8l_duyet', [$SITE => 'editor']);
$staff = g5_user('g8l_thungan', [$SITE => 'tmd_pos_user']);
$admin = g5_user('g8l_qtshop', [$SITE => 'administrator']);
switch_to_blog($SITE);
$orig_mode = TGS_POS_Site::opt($SITE, 'tgs_pos_source_mode', null);
$orig_apr = get_site_option(TGS_POS_Local_Return_Approvers::OPTION, null);
$as = static function ($uid) { wp_set_current_user(0); wp_set_current_user($uid); };
try {
    g5_mode($SITE, 'local');
    update_site_option(TGS_POS_Local_Return_Approvers::OPTION, ['editor']);

    $as($approver);
    check('người duyệt không có manage_options (tiền đề)', !current_user_can('manage_options') && !is_super_admin());
    check('người duyệt: admin.php?page=' . $PAGE . ' → không chặn', $L::admin_blocked('admin.php', [], $PAGE) === false);
    check('người duyệt: trang khác admin.php?page=tgs-pos-engine → chặn', $L::admin_blocked('admin.php', [], 'tgs-pos-engine') === true);
    check('người duyệt: bảng tin index.php → chặn', $L::admin_blocked('index.php', [], '') === true);
    check('người duyệt: profile.php → chặn', $L::admin_blocked('profile.php', [], '') === true);
    check('người duyệt: admin-post.php (gửi duyệt / từ chối) → miễn như main', $L::admin_blocked('admin-post.php', [], '') === false);

    $as($staff);
    check('thu ngân (không được duyệt): trang Duyệt trả / đổi → chặn', $L::admin_blocked('admin.php', [], $PAGE) === true);
    check('thu ngân: AJAX → miễn như main', $L::admin_blocked('admin-ajax.php', ['ajax' => true], '') === false);

    update_site_option(TGS_POS_Local_Return_Approvers::OPTION, []);
    $as($approver);
    check('danh sách vai trò duyệt rỗng → trang đó cũng chặn', $L::admin_blocked('admin.php', [], $PAGE) === true);

    update_site_option(TGS_POS_Local_Return_Approvers::OPTION, ['editor']);
    g5_mode($SITE, 'ketoan');
    $as($approver);
    check('shop nguồn ketoan (không có trang duyệt WP) → chặn', $L::admin_blocked('admin.php', [], $PAGE) === true);
    g5_mode($SITE, 'local');

    $as($admin);
    check('quản trị shop (manage_options) → không chặn trang nào', $L::admin_blocked('index.php', [], '') === false && $L::admin_blocked('admin.php', [], 'tgs-pos-engine') === false);
} finally {
    wp_set_current_user(0);
    if ($orig_apr === null) delete_site_option(TGS_POS_Local_Return_Approvers::OPTION); else update_site_option(TGS_POS_Local_Return_Approvers::OPTION, $orig_apr);
    if ($orig_mode === null) g5_mode($SITE, null); else g5_mode($SITE, $orig_mode);
    restore_current_blog();
    require_once ABSPATH . 'wp-admin/includes/user.php';
    require_once ABSPATH . 'wp-admin/includes/ms.php';
    foreach ([$approver, $staff, $admin] as $u) wpmu_delete_user($u);
}
g5_done();
