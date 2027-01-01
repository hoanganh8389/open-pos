<?php
/**
 * Hàng rào ghi (shop POS React): UPDATE dòng hàng của phiếu bán chỉ đổi ô rà thuế (cờ hàng < 24 tháng) thì cho qua; đổi ô khác
 * (số lượng, giá…) vẫn bị chặn. Blog 2 (React), dòng hàng TGS_TEST_ITEM_ID (thuộc phiếu bán; không đặt thì tự chọn, xem dưới). Giao dịch, ROLLBACK.
 *
 * [2027-01-01 Võ Hoàng] Môi trường: blog 2 phải có ít nhất một dòng hàng của phiếu bán (local_ledger_type = 10). Không đặt
 * TGS_TEST_ITEM_ID thì lấy dòng mới nhất của phiếu bán trên blog 2 (id 259 chỉ có trên máy dev cũ). Dòng thử không thuộc phiếu bán
 * → báo FAIL "dòng thử thuộc phiếu bán" (trước đây đỏ ở hai kiểm "vẫn chặn", dễ tưởng hàng rào hỏng). Cách chạy trên WP tạm:
 * docs/view-framework/TEST-CAN-MOI-TRUONG.md.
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
$t = $wpdb->prefix . 'local_ledger_item';
$L = $wpdb->prefix . 'local_ledger';
$item = (int) (getenv('TGS_TEST_ITEM_ID') ?: $wpdb->get_var("SELECT i.local_ledger_item_id FROM `{$t}` i JOIN `{$L}` l ON l.local_ledger_id = i.local_ledger_id WHERE l.local_ledger_type = 10 ORDER BY i.local_ledger_item_id DESC LIMIT 1"));
$type = $item ? $wpdb->get_var($wpdb->prepare("SELECT l.local_ledger_type FROM `{$t}` i JOIN `{$L}` l ON l.local_ledger_id = i.local_ledger_id WHERE i.local_ledger_item_id = %d", $item)) : null;
check('dòng thử thuộc phiếu bán (blog 2 cần một phiếu bán có dòng hàng)', (int) $type === 10, "item=$item type=" . var_export($type, true));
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
