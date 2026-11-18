<?php
/**
 * Kiểm NT-BH-027 phía website (18/11/2026): số cuối bộ đếm 'bt' cho trang vỏ React (TGS_POS_Sale_Code::bt_last_numbers,
 * TGS_POS_React_Shell::code_seq) và nâng bộ đếm 'bt' khi ghi bản sao đơn / phiếu hoàn React (raise_bt_from_code — chỉ nâng,
 * không hạ; bill Z, mã shop khác, mã HD / DP bỏ qua). Chạy trên DB thật của site WP, blog 2; giữ nguyên rồi trả lại option cũ.
 *
 * LocalWP: php.exe -c <site>/conf/php/php.ini wp-content/plugins/tgs_pos/tests/test-sale-code-bt.php
 */
// [2026-11-18 Võ Hoàng] NGHIEM-THU — NT-BH-027: website tự báo số cuối, nâng bộ đếm 'bt' theo mã React (đóng góp)
if (php_sapi_name() !== 'cli') exit;
$_SERVER['HTTP_HOST'] = getenv('WP_HOST') ?: 'thegioisua.local';
$_SERVER['REQUEST_URI'] = '/';
require dirname(__DIR__, 4) . '/wp-load.php';
global $wpdb;
$pass = 0; $fail = 0;
function check($n, $ok, $x = '') { global $pass, $fail; if ($ok) { $pass++; echo "PASS $n\n"; } else { $fail++; echo "FAIL $n $x\n"; } }

$BLOG = 2;
switch_to_blog($BLOG);
$OPTS = [TGS_POS_Sale_Code::BT_SALE_SEQ_OPTION, TGS_POS_Sale_Code::BT_RETURN_SEQ_OPTION];
$raw = static function ($o) use ($wpdb) {
    $v = $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $o));
    return $v === null ? null : (int) $v;
};
$saved = [];
foreach ($OPTS as $o) $saved[$o] = $raw($o);
$put = static function ($o, $v) use ($wpdb) {
    $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name = %s", $o));
    if ($v !== null) $wpdb->insert($wpdb->options, ['option_name' => $o, 'option_value' => (string) $v, 'autoload' => 'no']);
    wp_cache_delete($o, 'options');
};

try {
    $shop = TGS_POS_Sale_Code::site_prefix();
    check('mã shop có (≤ 5 ký tự)', $shop !== '' && strlen($shop) <= 5, $shop);

    // Bộ đếm đang có → báo đúng số đó (bán / hoàn).
    $put(TGS_POS_Sale_Code::BT_SALE_SEQ_OPTION, 12345);
    $put(TGS_POS_Sale_Code::BT_RETURN_SEQ_OPTION, 268);
    $n = TGS_POS_Sale_Code::bt_last_numbers();
    check('bt_last_numbers: bộ đếm 12345 / 268', $n === ['shop' => $shop, 'sale' => 12345, 'return' => 268], wp_json_encode($n));
    check('vỏ React: codeSeq = bt_last_numbers', TGS_POS_React_Shell::code_seq() === $n);

    // Mã React cao hơn → nâng; thấp hơn → không hạ.
    check('đơn React BT12400 → nâng bán', TGS_POS_Sale_Code::raise_bt_from_code($shop . 'BT12400') === ['kind' => 'sale', 'seq' => 12400]);
    check('bộ đếm bán = 12400', $raw(TGS_POS_Sale_Code::BT_SALE_SEQ_OPTION) === 12400);
    TGS_POS_Sale_Code::raise_bt_from_code($shop . 'BT12000');
    check('mã thấp hơn không hạ bộ đếm', $raw(TGS_POS_Sale_Code::BT_SALE_SEQ_OPTION) === 12400);
    TGS_POS_Sale_Code::raise_bt_from_code(strtolower($shop) . 'bu00001');
    check('tràn dải: BU00001 = 100000 (chữ thường vẫn đọc)', $raw(TGS_POS_Sale_Code::BT_SALE_SEQ_OPTION) === 100000);
    check('phiếu hoàn .B00300 → nâng hoàn', TGS_POS_Sale_Code::raise_bt_from_code($shop . '.B00300') === ['kind' => 'return', 'seq' => 300]);
    check('bộ đếm hoàn = 300', $raw(TGS_POS_Sale_Code::BT_RETURN_SEQ_OPTION) === 300);
    TGS_POS_Sale_Code::raise_bt_from_code($shop . '.B00010');
    check('hoàn thấp hơn không hạ', $raw(TGS_POS_Sale_Code::BT_RETURN_SEQ_OPTION) === 300);

    // Mã không thuộc dãy 'bt' của shop: bỏ qua.
    foreach ([$shop . 'BT99999Z', 'ZZZZ9BT99999', 'HD2611000001', 'TH2611000001', 'DPABCDEF12', $shop . 'AA20505', ''] as $c) {
        check("bỏ qua mã $c", TGS_POS_Sale_Code::raise_bt_from_code($c) === null);
    }
    check('bỏ qua không đổi bộ đếm', $raw(TGS_POS_Sale_Code::BT_SALE_SEQ_OPTION) === 100000 && $raw(TGS_POS_Sale_Code::BT_RETURN_SEQ_OPTION) === 300);

    // Chưa có dòng bộ đếm: tạo với max(số của mã, số dựng từ sổ / kế thừa / 9999).
    $put(TGS_POS_Sale_Code::BT_SALE_SEQ_OPTION, null);
    $seed = TGS_POS_Sale_Code::bt_last_numbers()['sale'];
    check('shop chưa có bộ đếm bán: số cuối ≥ 9999', $seed >= TGS_POS_Sale_Code::BT_SALE_FIRST - 1, (string) $seed);
    TGS_POS_Sale_Code::raise_bt_from_code($shop . 'BT10005');
    check('tạo bộ đếm bán = max(10005, số dựng)', $raw(TGS_POS_Sale_Code::BT_SALE_SEQ_OPTION) === max(10005, $seed));
} finally {
    foreach ($saved as $o => $v) $put($o, $v);
    restore_current_blog();
}
echo "\n$pass đạt, $fail không đạt\n";
exit($fail ? 1 : 0);
