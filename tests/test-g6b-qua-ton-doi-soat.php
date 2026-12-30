<?php
if (PHP_SAPI !== 'cli') exit;
// [2026-12-31 Võ Hoàng] G6b — kiểm đối soát đêm báo phiếu BH10 bán quá tồn (bh10_oversold) + REST hàng chờ xem (đóng góp)
/**
 * Kiểm TGS_POS_Local_Reconcile đọc hàng "chờ xem" quá tồn BH10 ({prefix}tgs_pos_stock_review — cầu nối TGS_Acc_Bh10_Oversold ghi) trên
 * WordPress multisite TẠM (site 2 = shop thử). Bảng chưa có thì bài tự tạo đúng khuôn của cầu nối (chạy được cả khi cầu nối tắt). Dọn ở cuối.
 *
 *   POS_SECURITY_DISPOSABLE=1 php <WP>/wp-content/plugins/tgs_pos/tests/test-g6b-qua-ton-doi-soat.php   (G5_BRIDGE_OFF=1 / G5_TSM_OFF=1)
 *
 * Kiểm: chưa có bảng → không mục, REST báo available=false; dòng chờ xem của phiếu chưa huỷ → đối soát bh10_oversold (mã hàng, kho, số bán,
 * số còn), ok = false; phiếu đã huỷ → không báo; đã xem → thôi báo, xem lại được ở status=seen (người, giờ); đánh dấu lần hai → 404;
 * quyền REST như hộp thư (nhân viên quầy 403, thiếu nonce 403); run() gọi quét BH10 TRƯỚC khi kiểm (phiếu quá tồn vừa quét vào ngay báo cáo).
 */
require __DIR__ . '/g5-test-lib.php';

$SITE = (int) (getenv('POS_SITE') ?: 2);
if (!is_multisite() || !get_site($SITE) || !class_exists('TGS_POS_Local_Reconcile')) {
    fwrite(STDERR, "Cần multisite có site $SITE và TGS_POS_Local_Reconcile.\n");
    exit(2);
}
$R = 'TGS_POS_Local_Reconcile';
echo 'cầu nối: ' . (class_exists('TGS_Acc_Source') ? 'bật' : 'tắt') . ' · tsm: ' . (class_exists('TGS_Shop_Management') || defined('TGS_SHOP_MANAGEMENT_VERSION') ? 'bật' : 'tắt') . "\n";
check('đối soát có hàm đọc hàng chờ xem quá tồn', method_exists($R, 'stock_reviews') && method_exists($R, 'mark_review_seen'));
if (!method_exists($R, 'stock_reviews')) g5_done();

global $wpdb;
$staff = g5_user('g6bq_staff', [$SITE => 'tmd_pos_user']);
$admin = g5_user('g6bq_admin', [$SITE => 'administrator']);
switch_to_blog($SITE);
$p = $wpdb->prefix;
$RT = $p . 'tgs_pos_stock_review';
$orig_mode = TGS_POS_Site::opt($SITE, 'tgs_pos_source_mode', null);
$orig_rec = get_option($R::OPTION, null);
$had_table = (bool) $wpdb->get_var("SHOW TABLES LIKE '{$RT}'");
if ($had_table) $wpdb->query("RENAME TABLE `{$RT}` TO `{$RT}_g6bbak`");
$orig_flag = get_option('tgs_pos_stock_review_table', null);
delete_option('tgs_pos_stock_review_table');
wp_clear_scheduled_hook(TGS_POS_Local_Outbox::HOOK);
g5_cleanup_shop();
g5_mode($SITE, 'local');
$today = current_time('Y-m-d');
$now = current_time('mysql');
$sweeps = [];
$sweep_hook = static function ($blog, $date) use (&$sweeps, $wpdb, $RT) {
    $sweeps[] = [(int) $blog, (string) $date, (bool) $wpdb->get_var("SHOW TABLES LIKE '{$RT}'") ? (int) $wpdb->get_var("SELECT COUNT(*) FROM {$RT}") : -1];
};

try {
    /* ---------------- chưa có bảng ---------------- */
    $rep = $R::check($today);
    check('chưa có bảng chờ xem (cầu nối chưa ghi) → không có mục bh10_oversold, không lỗi', !isset($rep['issues']['bh10_oversold']) && $R::stock_reviews() === []);
    wp_set_current_user($admin);
    [$st, $d] = g5_rest('GET', '/local-reconcile/reviews');
    check('REST hàng chờ xem khi chưa có bảng → 200, items rỗng, available=false', $st === 200 && $d['data']['items'] === [] && $d['data']['available'] === false, "$st " . wp_json_encode($d));

    /* ---------------- có dòng chờ xem ---------------- */
    if (class_exists('TGS_Acc_Bh10_Oversold')) {
        TGS_Acc_Bh10_Oversold::ensure_table();
    } else { // cầu nối tắt: dựng đúng khuôn bảng của cầu nối
        $wpdb->query("CREATE TABLE {$RT} (review_id bigint unsigned NOT NULL AUTO_INCREMENT, kind varchar(32) NOT NULL, pg_id varchar(64) NOT NULL, doc_code varchar(64) NOT NULL DEFAULT '',
            ledger_id bigint unsigned NOT NULL DEFAULT 0, sku varchar(100) NOT NULL, warehouse varchar(64) NOT NULL DEFAULT '', qty_sold decimal(18,4) NOT NULL DEFAULT 0,
            qty_available decimal(18,4) NOT NULL DEFAULT 0, stock_after decimal(18,4) NOT NULL DEFAULT 0, status varchar(16) NOT NULL DEFAULT 'pending', detected_at datetime NOT NULL,
            seen_at datetime NULL, seen_by bigint unsigned NULL, PRIMARY KEY (review_id), UNIQUE KEY uq_review (kind, pg_id, sku, warehouse), KEY status_kind (status, kind)) " . $wpdb->get_charset_collate());
    }
    $sale = static function ($code, $deleted = 0) use ($wpdb, $p, $now) {
        $fence = remove_filter('query', ['TGS_POS_Write_Fence', 'on_query'], 5); // phiếu thử ghi thẳng sổ (như g5_seed_shop)
        $wpdb->insert("{$p}local_ledger", ['local_ledger_code' => $code, 'local_ledger_type' => 10, 'local_ledger_approver_status' => 1, 'local_ledger_source_id' => 'pg:a5eb3' . substr(md5($code), 0, 8),
            'is_deleted' => $deleted, 'created_at' => $now, 'updated_at' => $now]);
        $id = (int) $wpdb->insert_id;
        if ($fence) add_filter('query', ['TGS_POS_Write_Fence', 'on_query'], 5);
        return $id;
    };
    $s1 = $sale('G5TQ-BH1');
    $s2 = $sale('G5TQ-BH2', 1); // phiếu đã huỷ (xoá mềm)
    $wpdb->insert($RT, ['kind' => 'bh10_oversold', 'pg_id' => 'a5eb3000-1', 'doc_code' => 'G5TQ-BH1', 'ledger_id' => $s1, 'sku' => 'G5T-SP2', 'warehouse' => 'KBH',
        'qty_sold' => 10, 'qty_available' => 3, 'stock_after' => -7, 'status' => 'pending', 'detected_at' => $now]);
    $id1 = (int) $wpdb->insert_id;
    $wpdb->insert($RT, ['kind' => 'bh10_oversold', 'pg_id' => 'a5eb3000-2', 'doc_code' => 'G5TQ-BH2', 'ledger_id' => $s2, 'sku' => 'G5T-SP1', 'warehouse' => '',
        'qty_sold' => 5, 'qty_available' => 1, 'stock_after' => -4, 'status' => 'pending', 'detected_at' => $now]);
    $rep = $R::check($today);
    $it = $rep['issues']['bh10_oversold'] ?? [];
    check('đối soát: bh10_oversold liệt kê phiếu chưa huỷ — số phiếu, mã hàng, kho, bán 10 / còn 3 / tồn sau −7', count($it) === 1 && $it[0]['code'] === 'G5TQ-BH1' && $it[0]['sku'] === 'G5T-SP2'
        && $it[0]['warehouse'] === 'KBH' && $it[0]['sold'] == 10 && $it[0]['available'] == 3 && $it[0]['stockAfter'] == -7 && $it[0]['reviewId'] === $id1 && $it[0]['ledgerId'] === $s1, $it);
    check('đối soát: còn chờ xem → ok = false, đếm 1', $rep['ok'] === false && ($rep['counts']['bh10_oversold'] ?? 0) === 1, $rep['counts']);
    check('phiếu BH10 đã huỷ → không báo dòng chờ xem của nó', !in_array('G5TQ-BH2', array_column($it, 'code'), true));

    /* ---------------- REST ---------------- */
    wp_set_current_user($staff);
    [$st] = g5_rest('GET', '/local-reconcile/reviews');
    check('nhân viên quầy xem hàng chờ xem → 403', $st === 403, "$st");
    [$st] = g5_rest('POST', '/local-reconcile/reviews/' . $id1 . '/seen');
    check('nhân viên quầy đánh dấu đã xem → 403, dòng vẫn chờ', $st === 403 && $wpdb->get_var("SELECT status FROM {$RT} WHERE review_id = {$id1}") === 'pending', "$st");
    wp_set_current_user($admin);
    [$st] = g5_rest('POST', '/local-reconcile/reviews/' . $id1 . '/seen', null, [], false);
    check('quản trị shop không nonce → 403', $st === 403, "$st");
    [$st, $d] = g5_rest('GET', '/local-reconcile/reviews');
    check('quản trị shop: danh sách chờ xem (1 dòng, available=true)', $st === 200 && count($d['data']['items']) === 1 && $d['data']['items'][0]['sku'] === 'G5T-SP2' && $d['data']['available'] === true, "$st " . substr(wp_json_encode($d), 0, 300));
    [$st, $d] = g5_rest('POST', '/local-reconcile/reviews/' . $id1 . '/seen');
    check('đánh dấu đã xem → 200 seen', $st === 200 && ($d['data']['status'] ?? '') === 'seen', "$st");
    [$st, $d] = g5_rest('POST', '/local-reconcile/reviews/' . $id1 . '/seen');
    check('đánh dấu lần hai → 404 POS_REVIEW_NOT_FOUND', $st === 404 && ($d['error']['code'] ?? '') === 'POS_REVIEW_NOT_FOUND', "$st");
    [$st, $d] = g5_rest('GET', '/local-reconcile/reviews', ['status' => 'seen']);
    check('xem lại dòng đã xem: người + giờ', $st === 200 && count($d['data']['items']) === 1 && $d['data']['items'][0]['seenBy'] === $admin && $d['data']['items'][0]['seenAt'] !== null, "$st " . substr(wp_json_encode($d), 0, 300));
    $rep = $R::check($today);
    check('đã xem → đối soát thôi báo bh10_oversold', !isset($rep['issues']['bh10_oversold']), $rep['issues']['bh10_oversold'] ?? null);

    /* ---------------- run(): quét BH10 trước khi kiểm ---------------- */
    add_action('tgs_pos_local_reconcile_bh10_sweep', $sweep_hook, 5, 2);
    $late = static function () use ($wpdb, $RT, $now) { // giả cầu nối: lần quét này kéo về một phiếu quá tồn
        $wpdb->insert($RT, ['kind' => 'bh10_oversold', 'pg_id' => 'a5eb3000-3', 'doc_code' => 'G5TQ-BH3', 'ledger_id' => 0, 'sku' => 'G5T-SP2', 'warehouse' => '',
            'qty_sold' => 4, 'qty_available' => 0, 'stock_after' => -4, 'status' => 'pending', 'detected_at' => $now]);
    };
    add_action('tgs_pos_local_reconcile_bh10_sweep', $late, 20, 0);
    $rep = $R::run($today);
    remove_action('tgs_pos_local_reconcile_bh10_sweep', $late, 20);
    remove_action('tgs_pos_local_reconcile_bh10_sweep', $sweep_hook, 5);
    check('run(): gọi quét BH10 (blog, ngày) một lần, TRƯỚC khi kiểm → phiếu quá tồn vừa quét có ngay trong báo cáo', count($sweeps) === 1 && $sweeps[0][0] === $SITE && $sweeps[0][1] === $today
        && in_array('G5TQ-BH3', array_column($rep['issues']['bh10_oversold'] ?? [], 'code'), true), [$sweeps, $rep['issues']['bh10_oversold'] ?? null]);
    $saved = get_option($R::OPTION);
    check('báo cáo lưu có bh10_oversold', is_array($saved) && ($saved[0]['counts']['bh10_oversold'] ?? 0) === 1);
} finally {
    $fence = remove_filter('query', ['TGS_POS_Write_Fence', 'on_query'], 5);
    $wpdb->query("DELETE FROM {$p}local_ledger WHERE local_ledger_code LIKE 'G5TQ-BH%'");
    if ($fence) add_filter('query', ['TGS_POS_Write_Fence', 'on_query'], 5);
    $wpdb->query("DROP TABLE IF EXISTS `{$RT}`");
    if ($had_table) $wpdb->query("RENAME TABLE `{$RT}_g6bbak` TO `{$RT}`");
    if ($orig_flag === null) delete_option('tgs_pos_stock_review_table'); else update_option('tgs_pos_stock_review_table', $orig_flag, true);
    if ($orig_rec === null) delete_option($R::OPTION); else update_option($R::OPTION, $orig_rec, false);
    g5_mode($SITE, $orig_mode);
    g5_cleanup_shop();
    restore_current_blog();
    require_once ABSPATH . 'wp-admin/includes/ms.php';
    wpmu_delete_user($staff);
    wpmu_delete_user($admin);
}
g5_done();
