<?php
/**
 * [2026-12-20 Johnny Chu - Chu Hoàng Anh] Phiếu chuyển tiền theo cửa hàng: chỉ shop LẬP phiếu sửa được; shop chưa khai mã chi nhánh
 * chỉ thấy phiếu của mình; shop nhận vẫn thấy phiếu gửi tới nhưng không sửa được.
 *
 * Cần hai blog (WP_BLOG lập phiếu, WP_BLOG2 là shop khác; mặc định 2 và 3). Chạy trong giao dịch rồi ROLLBACK. Phiếu mẫu ghi thẳng qua
 * mysqli (không qua filter 'query') nên cầu nối kế toán không thấy, không gửi gì sang sổ.
 *
 *   WP_HOST=<site> php wp-content/plugins/tgs_pos/tests/test-phieu-chuyen-tien-theo-shop.php
 */
if (php_sapi_name() !== 'cli') exit;
$_SERVER['HTTP_HOST'] = getenv('WP_HOST') ?: 'thegioisua.local';
$_SERVER['REQUEST_URI'] = '/';
require dirname(__DIR__, 4) . '/wp-load.php';
global $wpdb;
$pass = 0; $fail = 0;
function check($name, $ok, $extra = '') { global $pass, $fail; if ($ok) { $pass++; echo "PASS $name\n"; } else { $fail++; echo "FAIL $name $extra\n"; } }

$A = (int) (getenv('WP_BLOG') ?: 2);
$B = (int) (getenv('WP_BLOG2') ?: 3);
$S = 'TGS_POS_Cash_Transfer_Service';
$T = $S::table();
wp_set_current_user(1);

// Site thử chưa có cột wp_blogs.tgs_site_code: giả mã chi nhánh cho hai shop ngay ở câu đọc, không đổi CSDL. WP_CODE=0 để thử shop chưa khai mã.
if (getenv('WP_CODE') !== '0' && !$wpdb->get_var("SHOW COLUMNS FROM {$wpdb->blogs} LIKE 'tgs_site_code'")) {
    add_filter('query', function ($q) {
        if (strpos($q, 'SHOW COLUMNS FROM') === 0 && strpos($q, 'tgs_site_code') !== false) return "SELECT 'tgs_site_code'";
        if (preg_match('/^SELECT tgs_site_code FROM \S+ WHERE blog_id = (\d+)/', $q, $m)) return "SELECT 'KT-SHOP{$m[1]}'";
        return $q;
    }, 1);
}

/** Mã chi nhánh của blog (null = chưa khai, như hàm thật). */
$code_of = function ($blog) use ($S) { switch_to_blog($blog); $c = $S::current_branch_code(); restore_current_blog(); return $c; };
$find = function ($blog, $id) use ($S) {
    switch_to_blog($blog);
    $rows = array_values(array_filter($S::list_transfers([], 100000), function ($r) use ($id) { return (int) $r['ct_id'] === $id; }));
    restore_current_blog();
    return $rows[0] ?? null;
};
$seed = function ($issuer, $from, $to) use ($wpdb, $T) {
    $sql = $wpdb->prepare(
        "INSERT INTO {$T} (ct_code, issuer_blog_id, srid_from, srid_to, branch_from_code, branch_from_name, branch_to_code, branch_to_name,
            amount, currency, exchange_rate, transfer_date, status, approved, is_deleted, created_at, updated_at)
         VALUES (%s, %d, %s, %s, %s, 'Gửi', %s, 'Nhận', 1000, 'VND', 1, %s, 0, 0, 0, %s, %s)",
        substr('KT' . strtoupper(md5(uniqid('', true))), 0, 12), $issuer, $from, $to, $from, $to, current_time('Y-m-d'), current_time('mysql'), current_time('mysql')
    );
    if (!mysqli_query($wpdb->dbh, $wpdb->remove_placeholder_escape($sql))) throw new RuntimeException(mysqli_error($wpdb->dbh));
    return (int) mysqli_insert_id($wpdb->dbh);
};

$codeA = $code_of($A);
$codeB = $code_of($B);
$total_before = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$T}");
$wpdb->query('START TRANSACTION');
try {
    // Phiếu không dính gì tới shop B.
    $id = $seed($A, $codeA ?: 'KT-GUI', 'KT-NHAN');
    $r = $find($A, $id);
    check('shop lập: thấy phiếu của mình và sửa được', $r && $r['can_edit'] === true, wp_json_encode($r));
    check('shop khác: không thấy phiếu không liên quan', $find($B, $id) === null);

    switch_to_blog($B);
    check('shop khác: không mở sửa được', $S::get_editable_transfer($id) === null);
    $req = new WP_REST_Request('GET', '/tgs-pos/v1/cash-transfers/form');
    $req->set_param('edit_ct_id', $id);
    $d = rest_do_request($req)->get_data();
    check('REST form ở shop khác: edit_denied, không lộ số tiền', is_array($d) && $d['edit_denied'] === true && empty($d['form']['amount']), wp_json_encode($d['form'] ?? $d));
    $u = $S::update_transfer($id, ['from_srid' => 'KT-GUI', 'to_srid' => 'KT-NHAN', 'amount' => 999]);
    check('shop khác: lệnh sửa bị từ chối vì quyền, trước khi xét nội dung', $u['ok'] === false && strpos($u['message'], 'cửa hàng này lập') !== false, wp_json_encode($u, JSON_UNESCAPED_UNICODE));
    restore_current_blog();
    check('số tiền phiếu giữ nguyên', (float) $wpdb->get_var("SELECT amount FROM {$T} WHERE ct_id = {$id}") === 1000.0);

    switch_to_blog($A);
    check('shop lập: vẫn mở sửa được', (int) ($S::get_editable_transfer($id)['ct_id'] ?? 0) === $id);
    restore_current_blog();

    // Shop nhận (cần shop B có mã chi nhánh).
    if ($codeB) {
        $id2 = $seed($A, $codeA ?: 'KT-GUI', $codeB);
        $r = $find($B, $id2);
        check('shop nhận: vẫn thấy phiếu gửi tới, không sửa được', $r && $r['can_edit'] === false, wp_json_encode($r));
        // Phiếu do shop khác lập thay mà shop B là bên gửi.
        $id3 = $seed($A, $codeB, 'KT-NHAN');
        $r = $find($B, $id3);
        check('shop gửi nhưng không phải nơi lập: thấy, không sửa được', $r && $r['can_edit'] === false, wp_json_encode($r));
    } else {
        echo "SKIP shop nhận thấy phiếu gửi tới: blog {$B} chưa có mã chi nhánh (wp_blogs.tgs_site_code)\n";
    }
} catch (Throwable $e) {
    check('không ném lỗi', false, $e->getMessage() . ' @' . $e->getLine());
} finally {
    $wpdb->query('ROLLBACK');
}
check('đã trả lại bảng phiếu như cũ', (int) $wpdb->get_var("SELECT COUNT(*) FROM {$T}") === $total_before);
echo "\n$pass PASS, $fail FAIL\n";
exit($fail ? 1 : 0);
