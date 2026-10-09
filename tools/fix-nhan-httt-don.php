<?php
/**
 * SỬA NHÃN HÌNH THỨC THANH TOÁN ĐẠI DIỆN CỦA ĐƠN cho các đơn ĐÃ "Sửa hình thức" / tách "Đa HTTT"
 * TRƯỚC khi có TGS_POS_Ajax_Receipt_Method::refresh_sale_payment_label().
 *
 * Các đơn đó: phiếu thu đã đổi hình thức, nhưng meta phiếu bán còn nhãn chụp lúc bán
 * → báo cáo (tổng hợp bán hàng POS, tgs-bc-tk…) vẫn hiện hình thức cũ.
 *
 * MẶC ĐỊNH CHỈ RÀ, KHÔNG GHI. Thêm --run mới ghi.
 *
 *   php wp-content/plugins/tgs_pos/tools/fix-nhan-httt-don.php                # rà mọi shop
 *   php wp-content/plugins/tgs_pos/tools/fix-nhan-httt-don.php --blog=17      # rà một shop
 *   php wp-content/plugins/tgs_pos/tools/fix-nhan-httt-don.php --from=2026-10-01
 *   php wp-content/plugins/tgs_pos/tools/fix-nhan-httt-don.php --run          # GHI
 *
 * Chỉ sửa nhãn local (payment_method_label / payment_method). KHÔNG đụng
 * payment_method_label_htsoft (nhãn HTsoft đã xác nhận) và không gọi HTsoft.
 */

if (PHP_SAPI !== 'cli') {
    exit;
}

$opt = [];
foreach (array_slice($argv, 1) as $a) {
    if (preg_match('/^--([a-z_]+)(?:=(.*))?$/', $a, $m)) {
        $opt[$m[1]] = $m[2] ?? true;
    }
}

$cfg = (string) @file_get_contents(dirname(__DIR__, 4) . '/wp-config.php');
$def = function ($name, $fallback) use ($cfg) {
    return preg_match("/define\\(\\s*'" . $name . "'\\s*,\\s*'([^']*)'/", $cfg, $m) ? $m[1] : $fallback;
};
$_SERVER['HTTP_HOST']   = getenv('TGS_HOST') ?: $def('DOMAIN_CURRENT_SITE', 'localhost');
$_SERVER['REQUEST_URI'] = getenv('TGS_PATH') ?: $def('PATH_CURRENT_SITE', '/');
require dirname(__DIR__, 4) . '/wp-load.php';

global $wpdb;
if (!class_exists('TGS_POS_Ajax_Receipt_Method')) {
    require_once dirname(__DIR__) . '/functions/ajax/class-tgs-pos-ajax-receipt-method.php';
}

$run  = !empty($opt['run']);
$from = isset($opt['from']) && is_string($opt['from']) ? $opt['from'] : '';
$blogs = isset($opt['blog'])
    ? [(int) $opt['blog']]
    : array_map('intval', $wpdb->get_col("SELECT blog_id FROM {$wpdb->base_prefix}blogs WHERE deleted = 0 AND archived = 0"));

$type_receipt = defined('TGS_LEDGER_TYPE_RECEIPT') ? TGS_LEDGER_TYPE_RECEIPT : 7;
$total = 0;

/*
 * SOI MỘT ĐƠN (chỉ đọc): --show=<mã đơn hoặc mã phiếu thu> --blog=<id>
 * In nhãn đang lưu trên phiếu bán, từng phiếu thu, và nhãn mà code tính ra — để biết báo cáo
 * hiện nhãn nào và vì sao.
 */
if (isset($opt['show']) && is_string($opt['show'])) {
    if (!isset($opt['blog'])) {
        fwrite(STDERR, "Cần --blog=<id shop> đi kèm --show.\n");
        exit(1);
    }
    switch_to_blog((int) $opt['blog']);
    $lt = $wpdb->prefix . 'local_ledger';
    $mt = $wpdb->prefix . 'local_ledger_meta';
    $hit = $wpdb->get_row($wpdb->prepare(
        "SELECT local_ledger_id, local_ledger_type, local_ledger_parent_id FROM {$lt}
         WHERE local_ledger_code = %s AND (is_deleted = 0 OR is_deleted IS NULL)
         ORDER BY (local_ledger_type = %d) ASC LIMIT 1",
        $opt['show'],
        $type_receipt
    ), ARRAY_A);
    if (!$hit) {
        echo "Không tìm thấy mã {$opt['show']} ở blog {$opt['blog']}.\n";
        exit(1);
    }
    $oid = (int) $hit['local_ledger_type'] === (int) $type_receipt
        ? (int) $hit['local_ledger_parent_id'] : (int) $hit['local_ledger_id'];

    $sale = $wpdb->get_row($wpdb->prepare(
        "SELECT s.local_ledger_code, s.local_ledger_type, s.local_ledger_total_amount, s.created_at, m.local_ledger_meta_value
         FROM {$lt} s LEFT JOIN {$mt} m ON m.local_ledger_meta_id = s.local_ledger_meta_id
         WHERE s.local_ledger_id = %d",
        $oid
    ), ARRAY_A);
    $sm = json_decode((string) ($sale['local_ledger_meta_value'] ?? ''), true);
    $sm = is_array($sm) ? $sm : [];
    $offset = false;
    foreach ((array) ($sm['payment_receipts'] ?? []) as $pr) {
        if (!empty($pr['offset_netting'])) { $offset = true; }
    }

    echo "ĐƠN {$sale['local_ledger_code']} (id {$oid}, loại {$sale['local_ledger_type']}, {$sale['local_ledger_total_amount']}đ, {$sale['created_at']})\n";
    echo '  nhãn local  (payment_method_label)        : "' . ($sm['payment_method_label'] ?? '') . "\"\n";
    echo '  nhãn HTsoft (payment_method_label_htsoft) : "' . ($sm['payment_method_label_htsoft'] ?? '') . "\"  <- báo cáo ưu tiên nhãn này nếu có\n";
    echo '  payment_method=' . ($sm['payment_method'] ?? '') . '  bán nợ=' . (!empty($sm['credit_sale']) ? 'có' : 'không')
        . '  đổi trả có đối trừ=' . ($offset ? 'có' : 'không') . "\n";

    $rcs = $wpdb->get_results($wpdb->prepare(
        "SELECT r.local_ledger_code, r.local_ledger_total_amount, r.is_deleted, r.updated_at, m.local_ledger_meta_value
         FROM {$lt} r LEFT JOIN {$mt} m ON m.local_ledger_meta_id = r.local_ledger_meta_id
         WHERE r.local_ledger_type = %d AND r.local_ledger_parent_id = %d ORDER BY r.local_ledger_id ASC",
        $type_receipt,
        $oid
    ), ARRAY_A);
    echo "PHIẾU THU (" . count($rcs) . "):\n";
    foreach ($rcs as $rc) {
        $rm = json_decode((string) ($rc['local_ledger_meta_value'] ?? ''), true);
        $rm = is_array($rm) ? $rm : [];
        echo sprintf(
            "  %s  %sđ  %s  method=%s  source=%s  nhãn=\"%s\"  số lần sửa=%d  (cập nhật %s)\n",
            $rc['local_ledger_code'],
            $rc['local_ledger_total_amount'],
            (int) $rc['is_deleted'] === 1 ? 'ĐÃ XOÁ' : 'đang dùng',
            $rm['receipt_method'] ?? ($rm['payment_method'] ?? ''),
            $rm['receipt_method_source'] ?? '',
            $rm['payment_method_label'] ?? '',
            is_array($rm['method_edit_log'] ?? null) ? count($rm['method_edit_log']) : 0,
            $rc['updated_at']
        );
    }
    echo "CODE TÍNH RA:\n";
    echo '  nhãn local nên là              : "' . TGS_POS_Ajax_Receipt_Method::refresh_sale_payment_label($oid, true, true) . "\"\n";
    echo '  tên HTTT truyền sang HTsoft là : "'
        . (class_exists('TGS_POS_HTsoft_Invoice_Push') && method_exists('TGS_POS_HTsoft_Invoice_Push', 'httt_label_from_local_receipts')
            ? TGS_POS_HTsoft_Invoice_Push::httt_label_from_local_receipts($oid) : '(thiếu hàm — code chưa cập nhật?)')
        . "\"  (trống = đơn đối trừ / chưa có phiếu thu)\n";
    restore_current_blog();
    exit(0);
}

// KHÔNG đặt tên biến là $blog_id: file chạy ở phạm vi toàn cục, trùng biến toàn cục của WordPress
// thì switch_to_blog() tưởng đã ở đúng shop và không chuyển bảng.
foreach ($blogs as $bid) {
    switch_to_blog($bid);
    $lt = $wpdb->prefix . 'local_ledger';
    $mt = $wpdb->prefix . 'local_ledger_meta';

    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $lt)) !== $lt) {
        restore_current_blog();
        continue;
    }

    // Đơn có ít nhất một phiếu thu từng bị sửa/tách hình thức (meta có method_edit_log).
    $sql = "SELECT DISTINCT r.local_ledger_parent_id
            FROM {$lt} r
            JOIN {$mt} m ON m.local_ledger_meta_id = r.local_ledger_meta_id
            WHERE r.local_ledger_type = %d
              AND r.local_ledger_parent_id > 0
              AND (r.is_deleted = 0 OR r.is_deleted IS NULL)
              AND m.local_ledger_meta_value LIKE %s";
    $args = [$type_receipt, '%method_edit_log%'];
    if ($from !== '') {
        $sql .= ' AND r.updated_at >= %s';
        $args[] = $from . ' 00:00:00';
    }
    $order_ids = array_map('intval', $wpdb->get_col($wpdb->prepare($sql, $args)));

    foreach ($order_ids as $order_id) {
        $sale = $wpdb->get_row($wpdb->prepare(
            "SELECT s.local_ledger_code, m.local_ledger_meta_value
             FROM {$lt} s LEFT JOIN {$mt} m ON m.local_ledger_meta_id = s.local_ledger_meta_id
             WHERE s.local_ledger_id = %d",
            $order_id
        ), ARRAY_A);
        if (!$sale) {
            continue;
        }
        $meta = json_decode((string) $sale['local_ledger_meta_value'], true);
        $old  = is_array($meta) ? trim((string) ($meta['payment_method_label'] ?? '')) : '';

        // htsoft_synced = true: KHÔNG đụng nhãn HTsoft đã xác nhận.
        $new = TGS_POS_Ajax_Receipt_Method::refresh_sale_payment_label($order_id, true, true);
        if ($new === '' || $new === $old) {
            continue;
        }

        $total++;
        $htsoft = is_array($meta) ? trim((string) ($meta['payment_method_label_htsoft'] ?? '')) : '';
        echo sprintf(
            "blog %d  %s  \"%s\" -> \"%s\"%s\n",
            $bid,
            $sale['local_ledger_code'],
            $old,
            $new,
            $htsoft !== '' ? '  (báo cáo đang ưu tiên nhãn HTsoft: "' . $htsoft . '")' : ''
        );
        if ($run) {
            TGS_POS_Ajax_Receipt_Method::refresh_sale_payment_label($order_id, true);
        }
    }
    restore_current_blog();
}

echo ($run ? 'ĐÃ SỬA ' : 'CẦN SỬA (chưa ghi — thêm --run để ghi) ') . $total . " đơn.\n";
