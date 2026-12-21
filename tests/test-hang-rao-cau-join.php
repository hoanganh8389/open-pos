<?php
/**
 * [2026-12-20 Johnny Chu - Chu Hoàng Anh] Hàng rào ghi đọc đúng câu UPDATE … JOIN, UPDATE không WHERE, và không chỉ nhìn 500 dòng đầu.
 * Trước đây câu của TGS_POS_Data_Migration bước 2 bị cắt nhầm WHERE của bảng con → câu kiểm lỗi cú pháp → coi như "không phải phiếu bán"
 * → giá và thuế trên bản sao phiếu bán bị sửa.
 *
 * Tự dựng phiếu mẫu ghi thẳng qua mysqli (không qua filter 'query'), chạy trong giao dịch rồi ROLLBACK.
 *   WP_HOST=<site> WP_BLOG=2 php wp-content/plugins/tgs_pos/tests/test-hang-rao-cau-join.php
 */
if (php_sapi_name() !== 'cli') exit;
$_SERVER['HTTP_HOST'] = getenv('WP_HOST') ?: 'thegioisua.local';
$_SERVER['REQUEST_URI'] = '/';
require dirname(__DIR__, 4) . '/wp-load.php';
global $wpdb;
$pass = 0; $fail = 0;
function check($name, $ok, $extra = '') { global $pass, $fail; if ($ok) { $pass++; echo "PASS $name\n"; } else { $fail++; echo "FAIL $name $extra\n"; } }
function raw($sql) { global $wpdb; if (!mysqli_query($wpdb->dbh, $sql)) throw new RuntimeException(mysqli_error($wpdb->dbh)); return (int) mysqli_insert_id($wpdb->dbh); }

switch_to_blog((int) (getenv('WP_BLOG') ?: 2));
$L = $wpdb->prefix . 'local_ledger';
$I = $L . '_item';
$F = 'TGS_POS_Write_Fence';
$log_before = get_option($F::LOG_OPTION, null);
check('blog đang bật hàng rào', $F::active());
$count = (int) $wpdb->get_var("SELECT COUNT(*) FROM $I");
$blocked = function ($sql) use ($F) { return $F::on_query($sql) === ''; };
$verdict_log = function () use ($F) { $l = get_option($F::LOG_OPTION, []); return $l[0]['kind'] ?? ''; };

$wpdb->suppress_errors(true);
$wpdb->query('START TRANSACTION');
try {
    // Phiếu bán (10) → phiếu xuất (2, cha là phiếu bán) → dòng hàng có thuế tách sai: 2 × 351.852, thuế 8% ghi 276.296.
    $ban = raw("INSERT INTO $L (local_ledger_type, local_ledger_code) VALUES (10, 'KT-BAN')");
    $xuat = raw("INSERT INTO $L (local_ledger_type, local_ledger_parent_id, local_ledger_code) VALUES (2, $ban, 'KT-XUAT')");
    $nhap = raw("INSERT INTO $L (local_ledger_type, local_ledger_code) VALUES (1, 'KT-NHAP')");
    $row = "(local_ledger_id, local_ledger_item_type, quantity, price, local_ledger_item_tax_percent, local_ledger_item_tax_amount, local_ledger_item_discount_amount, is_deleted, local_ledger_item_note)";
    $dong_ban = raw("INSERT INTO $I $row VALUES ($xuat, 2, 2, 351852, 8, 276296, 0, 0, 'KT')");
    $dong_nhap = raw("INSERT INTO $I $row VALUES ($nhap, 1, 2, 351852, 8, 276296, 0, 0, 'KT')");

    $join = function ($where_con, $duoi = '') use ($I) {
        return "UPDATE $I li JOIN (SELECT local_ledger_item_id AS id, quantity AS qty FROM $I WHERE $where_con) goc ON goc.id = li.local_ledger_item_id SET li.price = ROUND(goc.qty * 2, 3)$duoi";
    };
    check('UPDATE … JOIN chạm dòng phiếu bán → chặn', $blocked($join("local_ledger_item_id = $dong_ban")));
    check('UPDATE … JOIN chỉ chạm phiếu nhập → cho qua', !$blocked($join("local_ledger_item_id = $dong_nhap")));
    check('UPDATE … JOIN có WHERE ngoài loại hết dòng bán → cho qua', !$blocked($join("local_ledger_item_id IN ($dong_ban, $dong_nhap)", " WHERE li.local_ledger_id = $nhap")));
    check('JOIN bảng cha (như bước 5), chạm dòng phiếu bán → chặn', $blocked("UPDATE $I li INNER JOIN $L con ON con.local_ledger_id = li.local_ledger_id SET li.quantity = 1 WHERE con.local_ledger_id = $xuat AND (li.is_deleted = 0 OR li.is_deleted IS NULL)"));
    check('JOIN bảng cha, chỉ phiếu nhập → cho qua', !$blocked("UPDATE $I li INNER JOIN $L con ON con.local_ledger_id = li.local_ledger_id SET li.quantity = 1 WHERE con.local_ledger_id = $nhap"));
    check("chữ WHERE / SET nằm trong chuỗi không làm đọc nhầm", $blocked("UPDATE $I SET local_ledger_item_note = 'a SET b WHERE 1=0 (' WHERE local_ledger_item_id = $dong_ban"));
    check('UPDATE không WHERE có dòng phiếu bán → chặn', $blocked("UPDATE $I SET price = 1"));
    check('UPDATE phiếu bán theo mã → chặn; phiếu nhập → cho qua', $blocked("UPDATE `$L` SET `local_ledger_note` = 'x' WHERE `local_ledger_id` = $ban") && !$blocked("UPDATE `$L` SET `local_ledger_note` = 'x' WHERE `local_ledger_id` = $nhap"));
    check('DELETE dòng phiếu bán → chặn; dòng phiếu nhập → cho qua', $blocked("DELETE FROM `$I` WHERE `local_ledger_item_id` = $dong_ban") && !$blocked("DELETE FROM `$I` WHERE `local_ledger_item_id` = $dong_nhap"));

    // Hơn 500 phiếu nhập đứng trước phiếu bán: vẫn phải thấy phiếu bán.
    raw("INSERT INTO $L (local_ledger_type, local_ledger_code) VALUES " . implode(',', array_fill(0, 600, "(1, 'KT-500')")));
    $ban2 = raw("INSERT INTO $L (local_ledger_type, local_ledger_code) VALUES (10, 'KT-500')");
    check('phiếu bán đứng sau 600 phiếu nhập → vẫn chặn', $blocked("UPDATE $L SET local_ledger_note = 'x' WHERE local_ledger_code = 'KT-500'"));

    // Câu kiểm chạy lỗi: giữ chính sách cho qua, nhưng phải có nhật ký để rà.
    delete_option($F::LOG_OPTION);
    $lỗi = "UPDATE $I SET price = 1 WHERE cot_khong_co = 1";
    check('câu kiểm lỗi → cho qua và ghi nhật ký unknown', $F::on_query($lỗi) === $lỗi && $verdict_log() === 'unknown', $verdict_log());

    // Bước 2 thật của bản vá dữ liệu: không được đổi giá / thuế bản sao phiếu bán.
    $m = new ReflectionMethod('TGS_POS_Data_Migration', 'step_2_tach_lai_gia_va_thue_bi_lech');
    $m->setAccessible(true);
    $m->invoke(null);
    $after = $wpdb->get_row("SELECT price, local_ledger_item_tax_amount tax FROM $I WHERE local_ledger_item_id = $dong_ban");
    check('bước 2 của bản vá không sửa giá / thuế dòng phiếu bán', (float) $after->price === 351852.0 && (float) $after->tax === 276296.0, wp_json_encode($after));
} catch (Throwable $e) {
    check('không ném lỗi', false, $e->getMessage() . ' @' . $e->getLine());
} finally {
    $wpdb->query('ROLLBACK');
    wp_cache_flush();
}
check('đã trả lại dữ liệu và nhật ký như cũ', (int) $wpdb->get_var("SELECT COUNT(*) FROM $I") === $count && get_option($F::LOG_OPTION, null) == $log_before);
restore_current_blog();
echo "\n$pass PASS, $fail FAIL\n";
exit($fail ? 1 : 0);
