<?php
/**
 * Kiểm phiếu hoàn của POS React (chép về sổ WP qua ledger-mirror) có lập hàng chờ điều chỉnh
 * hoá đơn Viettel, và KHÔNG sinh thêm phiếu nào (không chi hoàn tiền lần hai).
 * Chạy trên máy dev, blog 2, cần một phiếu hoàn React có sẵn: TGS_TEST_RETURN_ID=<local_ledger_id>.
 *
 *   php.exe -c <php.ini của site> wp-content/plugins/tgs_pos/tests/test-mirror-tax-adjust.php
 */
if (php_sapi_name() !== 'cli') exit;
$_SERVER['HTTP_HOST'] = getenv('WP_HOST') ?: 'thegioisua.local';
$_SERVER['REQUEST_URI'] = '/';
require dirname(__DIR__, 4) . '/wp-load.php';
global $wpdb;
$pass = 0; $fail = 0;
function check($name, $ok, $extra = '') { global $pass, $fail; if ($ok) { $pass++; echo "PASS $name\n"; } else { $fail++; echo "FAIL $name $extra\n"; } }

switch_to_blog(2);
check('hook mirrored có người nghe', has_action('tgs_pos_ledger_mirrored', ['TGS_POS_Mirror_Tax_Adjust', 'on_mirrored']) !== false);
check('hook của cầu nối (phiếu hoàn React qua bridge) có người nghe', has_action('tgs_acc_ledger_mirrored', ['TGS_POS_Mirror_Tax_Adjust', 'on_mirrored']) !== false);
check('chứng từ không phải hoàn → bỏ qua', TGS_POS_Mirror_Tax_Adjust::on_mirrored('order', ['sale' => 1]) === null);
check('thiếu id phiếu hoàn → bỏ qua', TGS_POS_Mirror_Tax_Adjust::on_mirrored('return', ['refund' => 5]) === null);
check('phiếu hoàn không có trong sổ → bỏ qua', TGS_POS_Mirror_Tax_Adjust::on_mirrored('return', ['return' => 999999999]) === null);

$rid = (int) getenv('TGS_TEST_RETURN_ID');
if ($rid > 0 && class_exists('TGS_Viettel_Invoice_Return_Adjustment')) {
    $items = json_decode((string) $wpdb->get_var($wpdb->prepare("SELECT local_ledger_item_id FROM {$wpdb->prefix}local_ledger WHERE local_ledger_id = %d", $rid)), true) ?: [];
    $sale_items = json_decode((string) $wpdb->get_var($wpdb->prepare("SELECT l2.local_ledger_item_id FROM {$wpdb->prefix}local_ledger l JOIN {$wpdb->prefix}local_ledger l2 ON l2.local_ledger_id = l.local_ledger_parent_id WHERE l.local_ledger_id = %d", $rid)), true) ?: [];
    foreach ($items as $iid) {
        $m = json_decode((string) $wpdb->get_var($wpdb->prepare("SELECT local_ledger_item_meta FROM {$wpdb->prefix}local_ledger_item WHERE local_ledger_item_id = %d", $iid)), true) ?: [];
        check("dòng hoàn {$iid} trỏ về một dòng của đơn bán gốc", in_array((int) ($m['source_ledger_item_id'] ?? 0), array_map('intval', $sale_items), true));
    }
    $ledgers_before = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}local_ledger");
    $r = TGS_POS_Mirror_Tax_Adjust::on_mirrored('return', ['return' => $rid], 'test');
    check('bộ xử lý Viettel trả trạng thái thuế', is_array($r) && !empty($r['tax_adjustment']), wp_json_encode($r, JSON_UNESCAPED_UNICODE));
    $t = $wpdb->base_prefix . 'tgs_viettel_invoice_return_adjustments';
    $q = $wpdb->get_row($wpdb->prepare("SELECT id, status, sale_ledger_id, original_invoice_no FROM {$t} WHERE blog_id = 2 AND return_ledger_id = %d", $rid), ARRAY_A);
    $parent = (int) $wpdb->get_var($wpdb->prepare("SELECT local_ledger_parent_id FROM {$wpdb->prefix}local_ledger WHERE local_ledger_id = %d", $rid));
    check('có hàng chờ điều chỉnh, trỏ đúng đơn bán gốc', $q && (int) $q['sale_ledger_id'] === $parent, wp_json_encode($q, JSON_UNESCAPED_UNICODE));
    echo "  hàng chờ: " . wp_json_encode($q, JSON_UNESCAPED_UNICODE) . "\n";
    $again = TGS_POS_Mirror_Tax_Adjust::on_mirrored('return', ['return' => $rid], 'test');
    $n = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$t} WHERE blog_id = 2 AND return_ledger_id = %d", $rid));
    check('chép lại lần nữa không đẻ hàng chờ thứ hai', $n === 1);
    check('không sinh thêm phiếu nào trong sổ (không chi hoàn hai lần)', (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}local_ledger") === $ledgers_before);
} else {
    echo "BỎ QUA phần thật: đặt TGS_TEST_RETURN_ID và bật plugin Viettel\n";
}
restore_current_blog();
echo "\n$pass PASS, $fail FAIL\n";
exit($fail ? 1 : 0);
