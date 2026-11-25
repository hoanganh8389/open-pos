<?php
/**
 * Hàng rào ghi (shop POS React): UPDATE dòng hàng của phiếu bán chỉ đổi ô rà thuế (cờ hàng < 24 tháng) thì cho qua; đổi ô khác
 * (số lượng, giá…) vẫn bị chặn. Blog 2 (React), dòng hàng TGS_TEST_ITEM_ID (mặc định 259, thuộc phiếu bán). Giao dịch, ROLLBACK.
 */
if (php_sapi_name() !== 'cli') exit;
$_SERVER['HTTP_HOST'] = getenv('WP_HOST') ?: 'thegioisua.local';
$_SERVER['REQUEST_URI'] = '/';
require dirname(__DIR__, 4) . '/wp-load.php';
global $wpdb;
$pass = 0; $fail = 0;
function check($name, $ok, $extra = '') { global $pass, $fail; if ($ok) { $pass++; echo "PASS $name\n"; } else { $fail++; echo "FAIL $name $extra\n"; } }

check('đọc cột vế SET', TGS_POS_Write_Fence::set_columns("UPDATE `t` SET `a` = 1, `b` = 'x,y' WHERE `id` = 2") === ['a', 'b']);
check('vế SET có biểu thức → không đoán', TGS_POS_Write_Fence::set_columns('UPDATE t SET a = a + (1) WHERE id = 2') === null);

switch_to_blog(2);
check('blog 2 đang bật hàng rào', TGS_POS_Write_Fence::active());
$item = (int) (getenv('TGS_TEST_ITEM_ID') ?: 259);
$t = $wpdb->prefix . 'local_ledger_item';
$wpdb->query('START TRANSACTION');
try {
    $ok = $wpdb->update($t, ['local_ledger_item_is_under24_promo_danger' => 1], ['local_ledger_item_id' => $item], ['%d'], ['%d']);
    check('chỉ đổi ô rà thuế → cho qua', $ok !== false, (string) $wpdb->last_error);
    $bad = $wpdb->update($t, ['quantity' => 99], ['local_ledger_item_id' => $item], ['%f'], ['%d']);
    check('đổi số lượng dòng phiếu bán → vẫn chặn', $bad === false);
    $mix = $wpdb->update($t, ['local_ledger_item_is_under24_promo_danger' => 0, 'price' => 1], ['local_ledger_item_id' => $item], ['%d', '%f'], ['%d']);
    check('ô rà thuế kèm ô khác → vẫn chặn', $mix === false);
} finally {
    $wpdb->query('ROLLBACK');
}
restore_current_blog();
echo "\n$pass PASS, $fail FAIL\n";
exit($fail ? 1 : 0);
