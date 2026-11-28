<?php
/**
 * Bản sao đơn máy bán (TGS_POS_Ledger_Mirror): kế toán gửi lại đơn (version mới — lưu người mua, xuất hoá đơn) phải GIỮ id dòng
 * hàng; phiếu hoàn chép qua cầu nối gắn đúng dòng bán và vẫn đúng sau khi đơn chép lại; khoá trỏ dòng đã mất thì gắn lại.
 * Chạy trên DB thật của site WP (blog 2), dữ liệu tạm tự dọn. Chỉ chạy trên máy dev. LocalWP:
 *   php.exe -c %APPDATA%/Local/run/<site>/conf/php/php.ini wp-content/plugins/tgs_pos/tests/test-mirror-giu-dong.php
 */
// [2026-11-28 08:30 PM Võ Hoàng] Bắt lỗi thử giao diện 28/11: phiếu hoàn CN02.B00014 "Không cần điều chỉnh HĐ" vì đơn chép lại đổi id dòng (đóng góp)
if (php_sapi_name() !== 'cli') exit;
$_SERVER['HTTP_HOST'] = getenv('WP_HOST') ?: 'shop2.thegioisua.local';
$_SERVER['REQUEST_URI'] = '/';
require dirname(__DIR__, 4) . '/wp-load.php';
global $wpdb;
$pass = 0; $fail = 0;
function check($name, $ok, $extra = '') { global $pass, $fail; if ($ok) { $pass++; echo "PASS $name\n"; } else { $fail++; echo "FAIL $name $extra\n"; } }

$BLOG = 2;
add_filter('pre_http_request', static function () { return new WP_Error('chan', 'chặn HTTP trong test'); }, 1);
$old_engine = get_blog_option($BLOG, 'tgs_pos_engine', null);
update_blog_option($BLOG, 'tgs_pos_engine', 'react');
switch_to_blog($BLOG);
$L = $wpdb->prefix . 'local_ledger';
$I = $wpdb->prefix . 'local_ledger_item';
$S = $wpdb->prefix . 'tgs_pos_mirror';
$products = array_map('intval', (array) $wpdb->get_col("SELECT global_product_name_id FROM {$wpdb->base_prefix}global_product_name ORDER BY global_product_name_id DESC LIMIT 2"));
restore_current_blog();
if (count($products) < 2) { echo "SKIP thiếu mặt hàng\n"; exit(0); }
[$PA, $PB] = $products;
$SALE = wp_generate_uuid4();
$RET = wp_generate_uuid4();
$CODE = 'TEST-GIU-' . wp_generate_password(5, false, false);

function it($role, $product, $sku, $qty, $price) {
    return ['ledger_role' => $role, 'local_product_name_id' => $product, 'quantity' => $qty, 'price' => $price,
        'local_ledger_item_meta' => ['sku' => $sku, 'is_gift' => false, 'unit_ratio' => 1]];
}
function order_doc($version, array $items) {
    global $BLOG, $SALE, $CODE;
    return ['blog_id' => $BLOG, 'entity' => 'order', 'id' => $SALE, 'version' => $version, 'rows' => [
        'ledger' => [['role' => 'sale', 'local_ledger_type' => 10, 'local_ledger_code' => $CODE, 'local_ledger_total_amount' => 300000]],
        'items' => $items, 'person' => ['guest' => true]]];
}
function items_of($ledger_id) {
    global $wpdb, $L;
    switch_to_blog(2);
    $v = array_map('intval', (array) json_decode((string) $wpdb->get_var($wpdb->prepare("SELECT local_ledger_item_id FROM {$L} WHERE local_ledger_id = %d", $ledger_id)), true));
    restore_current_blog();
    return $v;
}
function meta_of($item_id) {
    global $wpdb, $I;
    switch_to_blog(2);
    $m = json_decode((string) $wpdb->get_var($wpdb->prepare("SELECT local_ledger_item_meta FROM {$I} WHERE local_ledger_item_id = %d", $item_id)), true);
    restore_current_blog();
    return is_array($m) ? $m : [];
}

try {
    $r1 = TGS_POS_Ledger_Mirror::apply(order_doc(1, [it('sale', $PA, 'TA', 3, 100000), it('sale', $PB, 'TB', 1, 50000)]));
    check('chép đơn lần 1', !is_wp_error($r1) && !empty($r1['ledger_ids']['sale']), is_wp_error($r1) ? $r1->get_error_message() : '');
    $sale_id = (int) ($r1['ledger_ids']['sale'] ?? 0);
    $first = items_of($sale_id);
    check('đơn có 2 dòng', count($first) === 2, json_encode($first));

    // Phiếu hoàn chép qua cầu nối (như thật): trỏ phiếu bán gốc đã có ở website.
    if (class_exists('TGS_Acc_Ledger_Mirror')) {
        $r2 = TGS_Acc_Ledger_Mirror::apply(['blog_id' => $BLOG, 'entity' => 'return', 'id' => $RET, 'version' => 1, 'rows' => [
            'ledger' => [['role' => 'return', 'local_ledger_type' => 11, 'local_ledger_code' => $CODE . '-H', 'parent_ledger_id' => $sale_id]],
            'items' => [it('return', $PA, 'TA', 1, 100000)], 'person' => ['guest' => true]]]);
        check('chép phiếu hoàn', !is_wp_error($r2) && !empty($r2['ledger_ids']['return']), is_wp_error($r2) ? $r2->get_error_message() : '');
        $ret_item = items_of((int) ($r2['ledger_ids']['return'] ?? 0))[0] ?? 0;
        check('dòng hoàn gắn dòng bán', (int) (meta_of($ret_item)['source_ledger_item_id'] ?? 0) === $first[0]);
    } else {
        $ret_item = 0;
        echo "SKIP phiếu hoàn: chưa có cầu nối\n";
    }

    // Kế toán gửi lại đơn (bản 2: lưu người mua / xuất hoá đơn): cùng hàng → id dòng giữ nguyên.
    $r3 = TGS_POS_Ledger_Mirror::apply(order_doc(2, [it('sale', $PA, 'TA', 3, 100000), it('sale', $PB, 'TB', 1, 50000)]));
    check('chép lại đơn', !is_wp_error($r3) && empty($r3['skipped']), is_wp_error($r3) ? $r3->get_error_message() : json_encode($r3));
    check('chép lại giữ nguyên id dòng', items_of($sale_id) === $first, json_encode([$first, items_of($sale_id)]));
    if ($ret_item) {
        check('dòng hoàn vẫn trỏ dòng còn sống', in_array((int) (meta_of($ret_item)['source_ledger_item_id'] ?? 0), items_of($sale_id), true));
    }

    // Bỏ một mặt hàng → xoá đúng dòng đó, dòng kia giữ id.
    TGS_POS_Ledger_Mirror::apply(order_doc(3, [it('sale', $PA, 'TA', 3, 100000)]));
    check('bỏ hàng: còn đúng dòng cũ', items_of($sale_id) === [$first[0]], json_encode(items_of($sale_id)));

    // Khoá trỏ dòng đã mất (dữ liệu do bản cũ xoá - chèn) → link_return_sources gắn lại.
    if ($ret_item) {
        switch_to_blog($BLOG);
        $m = meta_of($ret_item); $m['source_ledger_item_id'] = 999999999;
        $wpdb->update($I, ['local_ledger_item_meta' => wp_json_encode($m)], ['local_ledger_item_id' => $ret_item]);
        $link = new ReflectionMethod('TGS_POS_Ledger_Mirror', 'link_return_sources');
        $link->setAccessible(true);
        $link->invoke(null, (int) $r2['ledger_ids']['return'], [$ret_item]);
        restore_current_blog();
        check('khoá trỏ dòng mất được gắn lại', (int) (meta_of($ret_item)['source_ledger_item_id'] ?? 0) === $first[0]);
    }
} finally {
    switch_to_blog($BLOG);
    foreach ([$SALE, $RET] as $pg) {
        foreach ((array) $wpdb->get_col($wpdb->prepare("SELECT ledger_id FROM {$S} WHERE pg_id = %s", $pg)) as $lid) {
            $wpdb->delete($I, ['local_ledger_id' => (int) $lid]);
            $wpdb->delete($L, ['local_ledger_id' => (int) $lid]);
        }
        $wpdb->delete($S, ['pg_id' => $pg]);
    }
    restore_current_blog();
    if ($old_engine === null || $old_engine === false) delete_blog_option($BLOG, 'tgs_pos_engine'); else update_blog_option($BLOG, 'tgs_pos_engine', $old_engine);
}
echo ($fail ? "KẾT QUẢ: SAI" : "KẾT QUẢ: ĐẠT") . " {$pass}/" . ($pass + $fail) . "\n";
exit($fail ? 1 : 0);
