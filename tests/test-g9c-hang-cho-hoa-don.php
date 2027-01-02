<?php
if (PHP_SAPI !== 'cli') exit;
// [2027-01-02 Võ Hoàng] G9c — kiểm hàng chờ hoá đơn khi mất mạng + diễn tập UAT T7 bằng Viettel GIẢ (đóng góp)
/**
 * Kiểm TGS_POS_Einvoice_Queue (kế hoạch KE-HOACH-DOC-LAP-KE-TOAN §4.3, G9c, M7, UAT T7) trên WordPress multisite TẠM (site 2 = shop thử).
 *
 *   POS_SECURITY_DISPOSABLE=1 WP_HOST=localhost WP_PATH=/shop2/ php <WP>/wp-content/plugins/tgs_pos/tests/test-g9c-hang-cho-hoa-don.php
 *   (WP nạp THẲNG ở shop thử bằng WP_PATH — bảng của plugin Viettel / tsm chốt theo blog lúc nạp.)
 *
 * Cần: plugin tgs-viettel-invoice bật toàn mạng + cài đặt Viettel (giả) của site 2 (docs/view-framework/TEST-CAN-MOI-TRUONG.md).
 * KHÔNG gọi Viettel thật: mọi yêu cầu HTTP bị chặn ở `pre_http_request` (ưu tiên cao nhất). Viettel giả có ba trạng thái: `up` (trả lời như
 * Viettel), `down` (WP_Error như mất mạng), `reject_date` (HTTP 400 "ngày lập nhỏ hơn hoá đơn trước"). Địa chỉ khác (kế toán…) → WP_Error
 * (T7.7: kế toán sập vẫn phát hành).
 * Dữ liệu thử: mặt hàng G5T-*, đơn a5e9c…, dọn ở cuối (bảng G5, bảng hàng chờ, bản ghi hoá đơn của phiếu thử); shop trả về nguồn / công tắc cũ.
 * "Bây giờ" của hàng chờ đổi bằng TGS_POS_Einvoice_Queue::$now để diễn "qua đêm" mà không đổi đồng hồ máy.
 */
require __DIR__ . '/g5-test-lib.php';

$SITE = (int) (getenv('POS_SITE') ?: 2);
$Q = 'TGS_POS_Einvoice_Queue';
if (!is_multisite() || !get_site($SITE) || !class_exists($Q) || !class_exists('TGS_Viettel_Invoice_Pos_Service')) {
    fwrite(STDERR, "Cần multisite có site $SITE, tgs_pos có G9c (TGS_POS_Einvoice_Queue) và plugin tgs-viettel-invoice bật toàn mạng.\n");
    exit(2);
}
global $wpdb;

/* ---------------- Viettel giả ---------------- */
$GLOBALS['g9c_net'] = 'up';
$GLOBALS['g9c_http'] = [];
add_filter('pre_http_request', static function ($pre, $args, $url) {
    $path = (string) parse_url($url, PHP_URL_PATH);
    $GLOBALS['g9c_http'][] = ['path' => $path, 'body' => $args['body'] ?? null];
    if (strpos($path, '/InvoiceAPI/') === false) return new WP_Error('g9c_blocked', 'Test chặn HTTP (kế toán / ngoài): ' . $path);
    if ($GLOBALS['g9c_net'] === 'down') return new WP_Error('http_request_failed', 'cURL error 6: Could not resolve host: viettel (giả lập mất mạng)');
    $json = static function ($code, $body) {
        return ['headers' => [], 'body' => wp_json_encode($body), 'response' => ['code' => $code, 'message' => 'OK'], 'cookies' => [], 'filename' => null];
    };
    if (strpos($path, '/InvoiceWS/createInvoice') !== false) {
        if ($GLOBALS['g9c_net'] === 'reject_date') {
            return $json(400, ['errorCode' => 'INVOICE_ISSUED_DATE_INVALID', 'description' => 'Ngày lập hóa đơn không được nhỏ hơn ngày lập của hóa đơn trước']);
        }
        $n = count(array_filter($GLOBALS['g9c_http'], static function ($h) { return strpos($h['path'], '/createInvoice') !== false; }));
        return $json(200, ['errorCode' => null, 'description' => null, 'result' => ['supplierTaxCode' => '0000000000-999', 'invoiceNo' => sprintf('K27TAA%07d', 900 + $n), 'transactionID' => 'g9c-tx-' . $n, 'reservationCode' => 'G9C' . $n]]);
    }
    if (strpos($path, '/InvoiceWS/sendInvoiceByTransactionUuid') !== false) return $json(200, ['errorCode' => null, 'description' => null, 'result' => null]);
    if (strpos($path, '/InvoiceWS/searchInvoiceByTransactionUuid') !== false) return $json(200, ['errorCode' => null, 'description' => null, 'result' => []]);
    if (strpos($path, '/getInvoiceRepresentationFile') !== false) return $json(200, ['errorCode' => null, 'fileName' => 'x.pdf', 'fileToBytes' => base64_encode('%PDF-1.4 g9c')]);
    return $json(200, ['errorCode' => null, 'description' => null, 'result' => 'OK']);
}, PHP_INT_MAX, 3);
add_filter('pre_wp_mail', '__return_true', PHP_INT_MAX);
check('HTTP bị chặn: gọi ra ngoài → lỗi giả, không đi mạng thật', is_wp_error(wp_remote_get('https://example.invalid/x')));
$creates = static function () { return array_values(array_filter($GLOBALS['g9c_http'], static function ($h) { return strpos($h['path'], '/InvoiceWS/createInvoice') !== false; })); };

/* ---------------- hàm thuần ---------------- */
$review = ['has_under24_main' => true, 'under24_main_skus' => ['SUA1'], 'under24_main_product_ids' => [7],
    'main_items' => [
        ['item_id' => 1, 'sku' => 'SUA1', 'price' => 100000],                                   // có tiền → gửi
        ['item_id' => 2, 'sku' => 'NB1', 'price' => 50000, 'is_no_tax' => true],                 // Nội bộ / Z → bỏ
        ['item_id' => 3, 'sku' => 'QUA0', 'price' => 0],                                          // 0đ → gửi (chưa bỏ)
        ['item_id' => 4, 'sku' => 'QUA1', 'price' => 0, 'is_under24_promo_danger' => true],      // 0đ nguy cơ → bỏ
    ],
    'gift_items' => [
        ['item_id' => 5, 'sku' => 'G1', 'price' => 0, 'is_gift' => true, 'gift_scope' => 'line', 'gift_parent_sku' => 'SUA1', 'gift_parent_resolution' => 'buy_sku'], // quà kèm sữa < 24 th → bỏ
        ['item_id' => 6, 'sku' => 'G2', 'price' => 0, 'is_gift' => true, 'gift_scope' => 'order'],                                                                 // quà cấp đơn, đơn có < 24 th → bỏ
        ['item_id' => 1, 'sku' => 'SUA1', 'price' => 100000],                                                                                                       // trùng id → bỏ qua
    ]];
check('default_excluded: Z, quà kèm < 24 tháng, quà cấp đơn, 0đ nguy cơ bị bỏ; dòng có tiền / 0đ thường giữ', $Q::default_excluded($review) === [2, 4, 5, 6], $Q::default_excluded($review));
check('default_excluded: 0đ thu ngân đã bỏ lần trước (SKU) → bỏ; dòng có tiền không bỏ dù SKU nằm trong danh sách', $Q::default_excluded($review, ['QUA0', 'SUA1']) === [2, 3, 4, 5, 6]);
check('is_date_rejection: nhận câu Viettel về ngày lập, không nhận lỗi khác', $Q::is_date_rejection('HTTP 400 — INVOICE_ISSUED_DATE_INVALID: Ngày lập hóa đơn không được nhỏ hơn')
    && !$Q::is_date_rejection('cURL error 6') && $Q::is_date_rejection('Ngày lập nhỏ hơn hoá đơn trước'));
check('valid_cutoff: HH:MM', $Q::valid_cutoff('23:59') && $Q::valid_cutoff('00:00') && !$Q::valid_cutoff('24:00') && !$Q::valid_cutoff('9:30') && !$Q::valid_cutoff(''));

/* ---------------- dữ liệu thử ---------------- */
$staff = g5_user('g9c_staff', [$SITE => 'tmd_pos_user']);
$acct = g5_user('g9c_ketoan', [$SITE => 'editor']);
$other = g5_user('g9c_khac', [(int) (getenv('POS_OTHER_SITE') ?: 3) => 'author']); // không có vai trò ở shop thử
$orig_roles = get_site_option($Q::OPT_ROLES, null);
$orig_lap = get_site_option($Q::OPT_LAP_MODE, null);
switch_to_blog($SITE);
$orig_mode = TGS_POS_Site::opt($SITE, 'tgs_pos_source_mode', null);
$orig_on = TGS_POS_Site::opt($SITE, $Q::OPT_ON, null);
$orig_cut = TGS_POS_Site::opt($SITE, $Q::OPT_CUTOFF, null);
$orig_pull = get_site_option('tgs_viettel_ketoan_pull_' . $SITE, null);
$orig_bt = $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", 'tgs_pos_sale_seq_bt'));
$INV = defined('TGS_TABLE_LOCAL_VIETTEL_INVOICE') ? TGS_TABLE_LOCAL_VIETTEL_INVOICE : $wpdb->prefix . 'local_viettel_invoice';
$INVLOG = defined('TGS_TABLE_LOCAL_VIETTEL_INVOICE_LOG') ? TGS_TABLE_LOCAL_VIETTEL_INVOICE_LOG : $wpdb->prefix . 'local_viettel_invoice_log';
$queue_cleanup = static function () use ($wpdb, $Q, $INV, $INVLOG) {
    $ids = array_map('intval', (array) $wpdb->get_col("SELECT local_ledger_id FROM {$wpdb->prefix}local_ledger WHERE local_ledger_source_id LIKE 'pg:a5e9c%' OR local_ledger_code LIKE 'G5T%'"));
    if ($ids && $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $INV)) === $INV) {
        $in = implode(',', $ids);
        $inv = array_map('intval', (array) $wpdb->get_col("SELECT local_viettel_invoice_id FROM {$INV} WHERE sale_ledger_id IN ({$in})"));
        if ($inv && $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $INVLOG)) === $INVLOG) {
            $cols = (array) $wpdb->get_col("SHOW COLUMNS FROM {$INVLOG}");
            if (in_array('local_viettel_invoice_id', $cols, true)) $wpdb->query("DELETE FROM {$INVLOG} WHERE local_viettel_invoice_id IN (" . implode(',', $inv) . ')');
            if (in_array('sale_ledger_id', $cols, true)) $wpdb->query("DELETE FROM {$INVLOG} WHERE sale_ledger_id IN ({$in})");
        }
        $wpdb->query("DELETE FROM {$INV} WHERE sale_ledger_id IN ({$in})");
    }
    $wpdb->query('DROP TABLE IF EXISTS ' . $Q::table());
    $wpdb->query('DROP TABLE IF EXISTS ' . $Q::table('queue_log'));
    delete_option($Q::SCHEMA_OPTION);
    wp_clear_scheduled_hook($Q::HOOK);
};
wp_clear_scheduled_hook(TGS_POS_Local_Outbox::HOOK);
$queue_cleanup();
g5_cleanup_shop();
check('có bảng giá mặc định', g5_seed_shop($SITE) > 0);
// Thêm tồn cho đủ các đơn thử (mỗi đơn 2 hộp SP1 + 1 gói SP2).
$wpdb->insert("{$wpdb->prefix}local_ledger", ['local_ledger_code' => 'G5T-N9', 'local_ledger_type' => 1, 'local_ledger_approver_status' => 1, 'is_deleted' => 0, 'created_at' => current_time('mysql'), 'updated_at' => current_time('mysql')]);
$n9 = (int) $wpdb->insert_id;
foreach ([['G5T-SP1', 50], ['G5T-SP2', 30]] as [$sku, $qty]) {
    $wpdb->insert("{$wpdb->prefix}local_ledger_item", ['local_ledger_id' => $n9, 'local_product_sku' => $sku, 'local_ledger_item_type' => 1, 'quantity' => $qty, 'is_deleted' => 0, 'created_at' => current_time('mysql'), 'updated_at' => current_time('mysql')]);
}
g5_mode($SITE, 'local');
TGS_POS_Site::del($SITE, $Q::OPT_CUTOFF);
delete_site_option('tgs_viettel_ketoan_pull_' . $SITE);
update_site_option($Q::OPT_ROLES, ['editor']);
delete_site_option($Q::OPT_LAP_MODE);
wp_set_current_user($staff);
$n = 0;
$sell = static function () use (&$n) {
    $n++;
    $d = g5_draft(0, ['id' => sprintf('a5e9c%03d-0000-4000-8000-000000000000', $n), 'customer' => ['retail' => true]]);
    [$st, $body] = g5_rest('POST', '/pos/orders', $d, ['X-Device-Id' => 'MAY-G9C', 'Idempotency-Key' => 'k-' . $d['id']]);
    $sale = (int) (TGS_POS_Einvoice_Gateway::ledger_ids($d['id'])['sale'] ?? 0);
    return [$st, $d['id'], $sale, (string) ($body['data']['order']['code'] ?? ''), $body];
};
$issue = static function ($sale, array $customer = []) {
    return g5_rest('POST', '/einvoice/' . $sale . '/issue', ['customer' => $customer, 'excludedItemIds' => [], 'forceUnder24' => true]);
};
$qrow = static function ($sale) use ($wpdb, $Q) { return $Q::has_schema() ? $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . $Q::table() . ' WHERE sale_ledger_id = %d', $sale), ARRAY_A) : null; };
$qlog = static function ($qid) use ($wpdb, $Q) { return (array) $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . $Q::table('queue_log') . ' WHERE queue_id = %d ORDER BY id', $qid), ARRAY_A); };
$today = TGS_POS_Local_Api::today();

/* ---------------- công tắc + cài đặt ---------------- */
TGS_POS_Site::del($SITE, $Q::OPT_ON);
check('công tắc mặc định TẮT: shop local chưa bật → không có hàng chờ', !$Q::switch_on($SITE) && !$Q::active($SITE));
check('mốc cuối ngày mặc định 23:59; ngày lập mặc định = ngày bán (nguồn website tạm)', $Q::cutoff($SITE) === '23:59' && $Q::lap_mode($SITE) === ['mode' => 'sale_date', 'source' => 'wp']);
update_site_option('tgs_viettel_ketoan_pull_' . $SITE, ['row' => ['branchCode' => 'X', 'invoiceDateMode' => 'issue_date']]);
check('kế toán có ô invoiceDateMode trong bản kéo → dùng của kế toán', $Q::lap_mode($SITE) === ['mode' => 'issue_date', 'source' => 'ketoan']);
delete_site_option('tgs_viettel_ketoan_pull_' . $SITE);
$f = static function () { return 'issue_date'; };
add_filter('tgs_pos_einvoice_lap_mode', $f);
check('bộ lọc tgs_pos_einvoice_lap_mode chạy cuối', $Q::lap_mode($SITE)['mode'] === 'issue_date');
remove_filter('tgs_pos_einvoice_lap_mode', $f);
$r = $Q::save_settings([$SITE => ['on' => true, 'cutoff' => '23:59']], ['editor'], 'sale_date', $staff);
check('lưu cài đặt: thu ngân (không phải quản trị mạng) → 403', is_wp_error($r) && ($r->get_error_data()['status'] ?? 0) === 403);
$admins = get_super_admins();
$super = ($u = get_user_by('login', $admins[0] ?? '')) ? (int) $u->ID : 0;
$r = $Q::save_settings([$SITE => ['on' => true, 'cutoff' => '25:00']], ['editor'], 'sale_date', $super);
check('lưu cài đặt: mốc sai khuôn → 422, không đổi', is_wp_error($r) && !$Q::switch_on($SITE));
$r = $Q::save_settings([$SITE => ['on' => true, 'cutoff' => '23:59']], ['editor', 'khong-co-vai-tro'], 'sale_date', $super);
check('lưu cài đặt: vai trò lạ → 422', is_wp_error($r) && ($r->get_error_data()['status'] ?? 0) === 422);
$r = $Q::save_settings([$SITE => ['on' => true, 'cutoff' => '23:59']], ['editor'], 'sale_date', $super);
check('quản trị mạng bật hàng chờ shop 2 → có hiệu lực (shop local), nhật ký cài đặt ghi người + cũ → mới', !is_wp_error($r) && $Q::active($SITE)
    && (get_site_option($Q::OPT_SETTINGS_LOG)[0]['changes'][0] ?? null) === ['blog' => $SITE, 'key' => 'on', 'from' => '0', 'to' => '1'], $r);

/* ---------------- trước / sau: công tắc tắt = như hôm nay ---------------- */
[$st, $oid0, $sale0, , $b0] = $sell();
check('bán đơn 0 (đường G5, shop local) → có phiếu bán ở sổ', $st === 201 && $sale0 > 0, [$st, $sale0, $b0]);
TGS_POS_Site::set($SITE, $Q::OPT_ON, '0');
$GLOBALS['g9c_net'] = 'down';
[$st, $body] = $issue($sale0);
check('TẮT hàng chờ + mất mạng: REST phát hành trả LỖI như hôm nay, không xếp hàng', $st >= 400 && empty($body['queued']) && $qrow($sale0) === null, [$st, $body]);
TGS_POS_Site::set($SITE, $Q::OPT_ON, '1');
g5_mode($SITE, null);
check('shop nguồn ketoan (dù công tắc bật): không có hàng chờ', !$Q::active($SITE));
g5_mode($SITE, 'local');

/* ---------------- T7.1 có mạng: phát hành ngay ---------------- */
$GLOBALS['g9c_net'] = 'up';
[$st, $oid1, $sale1] = $sell();
$GLOBALS['g9c_http'] = [];
[$st, $body] = $issue($sale1);
check('T7.1 có internet: phát hành ngay (200, có số), không vào hàng chờ', $st === 200 && !empty($body['invoice_no']) && empty($body['queued']) && $qrow($sale1) === null, [$st, $body]);
check('T7.7 kế toán sập (mọi địa chỉ khác Viettel lỗi) vẫn phát hành — không gọi kế toán', $st === 200 && count($creates()) === 1);

/* ---------------- T7.2 mất mạng 10:00: vào hàng chờ ---------------- */
[$st, $oid2, $sale2, $code2] = $sell();
$GLOBALS['g9c_net'] = 'down';
[$st, $body] = $issue($sale2, ['customer_name' => 'Khách lẻ']);
$row2 = $qrow($sale2);
check('T7.2 mất mạng: REST phát hành trả 200 queued, trạng thái auto (chờ tự phát hành)', $st === 200 && ($body['queued'] ?? false) === true && ($body['status'] ?? '') === 'auto' && $row2 && $row2['status'] === 'auto', [$st, $body]);
check('T7.2 dòng hàng chờ: ngày bán = hôm nay, số phiếu, người xếp = thu ngân, lý do mất kết nối nhà cung cấp', $row2 && $row2['sale_date'] === $today && $row2['order_code'] === $code2 && (int) $row2['queued_by'] === $staff && $row2['cause'] === 'viettel_offline', $row2);
[$st, $body] = $issue($sale2);
check('gửi lại lúc vẫn mất mạng: cùng một dòng (không thêm)', $st === 200 && (int) ($body['queue_id'] ?? 0) === (int) $row2['id'] && (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . $Q::table()) === 1);

/* ---------------- T7.3 có mạng 15:00 cùng ngày: tự phát hành ---------------- */
$s = $Q::tick();
check('bộ chạy nền lúc vẫn mất mạng: chưa phát hành, còn auto, hẹn lượt sau', $s['failed'] === 1 && $qrow($sale2)['status'] === 'auto' && (int) $qrow($sale2)['attempts'] === 1 && wp_next_scheduled($Q::HOOK), $s);
$GLOBALS['g9c_net'] = 'up';
$GLOBALS['g9c_http'] = [];
$wpdb->update($Q::table(), ['next_at' => gmdate('Y-m-d H:i:s', time() - 1)], ['id' => (int) $row2['id']]);
$s = $Q::tick();
$row2 = $qrow($sale2);
$log2 = $qlog((int) $row2['id']);
$last = end($log2);
$body2 = json_decode((string) ($creates()[0]['body'] ?? ''), true);
check('T7.3 có mạng lại trong ngày: tự phát hành, có số hoá đơn', $s['issued'] === 1 && $row2['status'] === 'issued' && $row2['invoice_no'] !== '', [$s, $row2]);
check('T7.3 ngày bán giữ nguyên: ngày lập = ngày bán = hôm nay, createInvoice để Viettel tự ghi ngày (invoiceIssuedDate null)', $row2['lap_date'] === $today && $row2['sale_date'] === $today
    && array_key_exists('invoiceIssuedDate', (array) ($body2['generalInvoiceInfo'] ?? [])) && $body2['generalInvoiceInfo']['invoiceIssuedDate'] === null, $body2['generalInvoiceInfo'] ?? $body2);
check('T7.3 nhật ký: vào hàng chờ (lý do mất kết nối) → tự phát hành (ngày bán, ngày lập, giờ phát hành, lý do "mất mạng")', ($log2[0]['action'] ?? '') === 'queued'
    && $last['action'] === 'auto_issued' && $last['sale_date'] === $today && $last['lap_date'] === $today && $last['issued_at'] !== null && strpos((string) $last['reason'], 'mất mạng') !== false, $log2);

/* ---------------- T7.4 mất mạng 21:00 tới sáng hôm sau ---------------- */
[$st, $oid3, $sale3, $code3] = $sell();
$GLOBALS['g9c_net'] = 'down';
[$st, $body] = $issue($sale3);
check('T7.4 bán lúc mất mạng: vào hàng chờ auto', ($body['status'] ?? '') === 'auto');
$tomorrow8 = (new DateTimeImmutable($today . ' 08:00:00', wp_timezone()))->modify('+1 day')->getTimestamp();
$Q::$now = $tomorrow8;
$GLOBALS['g9c_net'] = 'up';
$GLOBALS['g9c_http'] = [];
$s = $Q::tick();
$row3 = $qrow($sale3);
check('T7.4 qua mốc cuối ngày: chuyển Hàng chờ hoá đơn — kế toán, KHÔNG tự phát hành (không gọi createInvoice)', $s['moved'] === 1 && $row3['status'] === 'ketoan' && $creates() === [] && $row3['lap_date'] === null, [$s, $row3]);
$s = $Q::tick();
check('T7.4 lượt sau (có mạng): hàng chờ kế toán vẫn không tự phát hành', $s['issued'] === 0 && $qrow($sale3)['status'] === 'ketoan' && $creates() === []);
$lg = $qlog((int) $row3['id']);
check('T7.4 nhật ký: chuyển hàng chờ kế toán, lý do qua mốc cuối ngày', end($lg)['action'] === 'to_ketoan' && strpos((string) end($lg)['reason'], 'mốc cuối ngày') !== false, $lg);

/* ---------------- T7.6 máy mất mạng qua đêm, gửi bù sáng hôm sau ---------------- */
[$st, $oid4, $sale4, $code4] = $sell(); // đơn đã về WP (máy gửi bù đơn), hoá đơn còn nằm ở hàng chờ trên máy
[$st, $body] = g5_rest('POST', '/einvoice/queue', ['orderId' => $oid4, 'customer' => ['customer_name' => 'Nguyễn Văn Thử', 'customer_phone' => '0912000999']]);
$row4 = $qrow($sale4);
check('T7.6 máy gửi hàng chờ trên máy sáng hôm sau: đơn ngày trước vào THẲNG hàng chờ kế toán', $st === 200 && ($body['status'] ?? '') === 'ketoan' && $row4['status'] === 'ketoan' && $row4['cause'] === 'wp_offline', [$st, $body]);
check('T7.6 người mua thu ngân điền trên máy đi theo hàng chờ', (json_decode((string) $row4['buyer'], true)['customer_name'] ?? '') === 'Nguyễn Văn Thử');
[$st, $body] = g5_rest('POST', '/einvoice/queue', ['orderId' => $oid4]);
check('gửi lại cùng đơn: cùng dòng, không thêm', $st === 200 && (int) $body['queue_id'] === (int) $row4['id']);
[$st, $body] = g5_rest('POST', '/einvoice/queue', ['orderId' => 'a5e9c999-0000-4000-8000-000000000000']);
check('đơn chưa về website → 409 EINVOICE_NOT_MIRRORED (máy giữ dòng)', $st === 409 && ($body['code'] ?? '') === 'EINVOICE_NOT_MIRRORED', [$st, $body]);
TGS_POS_Site::set($SITE, $Q::OPT_ON, '0');
[$st, $body] = g5_rest('POST', '/einvoice/queue', ['orderId' => $oid4]);
check('tắt hàng chờ → 409 EINVOICE_QUEUE_OFF (máy bỏ dòng, gửi lại ở màn gửi thuế như hôm nay)', $st === 409 && ($body['code'] ?? '') === 'EINVOICE_QUEUE_OFF', [$st, $body]);
TGS_POS_Site::set($SITE, $Q::OPT_ON, '1');
wp_set_current_user($other);
[$st, $body] = g5_rest('POST', '/einvoice/queue', ['orderId' => $oid4]);
check('người không dùng máy bán ở shop → 403', $st === 403, [$st, $body]);
wp_set_current_user($staff);

/* ---------------- T7.5 kế toán phát hành tay ---------------- */
$r = $Q::manual_issue([(int) $row3['id']], '', $acct);
check('T7.5 không ghi lý do: bị chặn (422), không gọi Viettel', is_wp_error($r) && ($r->get_error_data()['status'] ?? 0) === 422 && $creates() === [], $r);
$r = $Q::manual_issue([(int) $row3['id']], '  .  ', $acct);
check('T7.5 lý do chỉ dấu chấm / khoảng trắng: bị chặn', is_wp_error($r));
$r = $Q::manual_issue([(int) $row3['id']], 'Mất mạng cả tối 02/01, phát hành bù', $staff);
check('T7.5 người không có vai trò được giao (thu ngân): 403', is_wp_error($r) && ($r->get_error_data()['status'] ?? 0) === 403);
check('màn "Hàng chờ hoá đơn — kế toán" mở cho kế toán, không mở cho thu ngân', in_array($Q::PAGE, $Q::open_admin_page([], $acct), true) && !in_array($Q::PAGE, $Q::open_admin_page([], $staff), true));
$r = $Q::manual_issue([(int) $row3['id'], (int) $row4['id']], 'Mất mạng cả tối 02/01, phát hành bù', $acct);
$row3 = $qrow($sale3);
$row4 = $qrow($sale4);
$c = $creates();
$b3 = json_decode((string) ($c[0]['body'] ?? ''), true);
$sold3_ms = (int) strtotime($row3['sold_at'] . ' UTC') * 1000;
check('T7.5 có lý do: phát hành theo lô cả hai', !is_wp_error($r) && count(array_filter($r['results'], static function ($x) { return $x['ok']; })) === 2 && $row3['status'] === 'issued' && $row4['status'] === 'issued', $r);
check('T7.5 cài đặt mặc định "ngày lập = ngày bán": createInvoice mang invoiceIssuedDate = giờ bán; dòng ghi ngày lập = ngày bán', ($b3['generalInvoiceInfo']['invoiceIssuedDate'] ?? null) === $sold3_ms
    && $row3['lap_date'] === $row3['sale_date'] && $row3['lap_mode'] === 'sale_date', [$b3['generalInvoiceInfo'] ?? null, $row3]);
check('T7.5 dòng ghi người phát hành + lý do', (int) $row3['issued_by'] === $acct && $row3['issue_reason'] === 'Mất mạng cả tối 02/01, phát hành bù');
$lg = $qlog((int) $row3['id']);
$m = end($lg);
check('T7.5 nhật ký đủ: người, giờ, lý do, ngày bán, ngày lập, ngày phát hành', $m['action'] === 'manual_issued' && (int) $m['user_id'] === $acct && $m['reason'] === 'Mất mạng cả tối 02/01, phát hành bù'
    && $m['sale_date'] === $today && $m['lap_date'] === $today && $m['issued_at'] !== null && $m['at'] !== null, $m);
$r = $Q::manual_issue([(int) $row3['id']], 'bấm lại', $acct);
check('phát hành lại dòng đã phát hành: từ chối từng dòng, không gọi Viettel thêm', !is_wp_error($r) && $r['results'][0]['ok'] === false && count($creates()) === 2, $r);

/* ---------------- cài đặt "ngày lập = ngày phát hành" ---------------- */
$Q::$now = null;
[$st5, $oid5, $sale5, , $sb5] = $sell();
$GLOBALS['g9c_net'] = 'down';
[$ist5, $ib5] = $issue($sale5);
check("đơn 5 bán + vào hàng chờ lúc mất mạng", $st5 === 201 && ($ib5["status"] ?? "") === "auto", [$st5, $sb5, $ist5, $ib5]);
$Q::$now = $tomorrow8;
$Q::tick();
update_site_option($Q::OPT_LAP_MODE, 'issue_date');
$GLOBALS['g9c_net'] = 'up';
$GLOBALS['g9c_http'] = [];
$r = $Q::manual_issue([(int) $qrow($sale5)['id']], 'Phát hành bù theo cài đặt mới', $acct);
$row5 = $qrow($sale5);
$b5 = json_decode((string) ($creates()[0]['body'] ?? ''), true);
$tomorrow = (new DateTimeImmutable($today, wp_timezone()))->modify('+1 day')->format('Y-m-d');
check('cài đặt "ngày lập = ngày phát hành": không gắn ngày (Viettel ghi ngày phát hành), dòng ghi ngày lập = hôm phát hành', $row5['status'] === 'issued' && array_key_exists('invoiceIssuedDate', (array) ($b5['generalInvoiceInfo'] ?? [])) && $b5['generalInvoiceInfo']['invoiceIssuedDate'] === null
    && $row5['lap_date'] === $tomorrow && $row5['lap_mode'] === 'issue_date', [$row5, $b5['generalInvoiceInfo'] ?? null]);
delete_site_option($Q::OPT_LAP_MODE);

/* ---------------- đối soát: từ chối vì ngày lập + qua mốc tháng / quý ---------------- */
$Q::$now = null;
[$st, $oid6, $sale6] = $sell();
$GLOBALS['g9c_net'] = 'down';
$issue($sale6);
$Q::$now = $tomorrow8;
$Q::tick();
$GLOBALS['g9c_net'] = 'reject_date';
$r = $Q::manual_issue([(int) $qrow($sale6)['id']], 'Phát hành bù', $acct);
$row6 = $qrow($sale6);
check('nhà cung cấp từ chối vì ngày lập sớm hơn số trước: dòng ở lại hàng chờ kế toán, gắn cờ, không tự xử lý', !is_wp_error($r) && $r['results'][0]['ok'] === false && $row6['status'] === 'ketoan' && (int) $row6['date_rejected'] === 1, [$r, $row6]);
$Q::$now = null;
$prev_month = (new DateTimeImmutable($today, wp_timezone()))->modify('first day of -1 month')->format('Y-m-d');
$wpdb->update($Q::table(), ['sale_date' => $prev_month], ['id' => (int) $row6['id']]);
$rec = $Q::reconcile($today);
$per = array_values(array_filter($rec['einvoice_queue_period'] ?? [], static function ($x) use ($row6) { return $x['queueId'] === (int) $row6['id']; }));
$rej = array_column($rec['einvoice_date_rejected'] ?? [], 'queueId');
$expect_period = (int) ceil((int) substr($prev_month, 5, 2) / 3) !== (int) ceil((int) substr($today, 5, 2) / 3) || substr($prev_month, 0, 4) !== substr($today, 0, 4) ? 'quý' : 'tháng';
check('đối soát: hoá đơn còn chờ qua mốc cuối tháng / quý → einvoice_queue_period (đúng loại mốc)', $per && $per[0]['period'] === $expect_period, $rec);
check('đối soát: bị từ chối vì ngày lập → einvoice_date_rejected', in_array((int) $row6['id'], $rej, true), $rec);
$rep = TGS_POS_Local_Reconcile::check($today);
check('đối soát hằng đêm (TGS_POS_Local_Reconcile) mang hai mục, báo không đạt', !empty($rep['issues']['einvoice_queue_period']) && !empty($rep['issues']['einvoice_date_rejected']) && $rep['ok'] === false, array_keys($rep['issues']));
check('đối soát không đụng dữ liệu: dòng vẫn ketoan, không phát hành', $qrow($sale6)['status'] === 'ketoan');

/* ---------------- shop về ketoan / tắt: dòng nằm chờ, không mất ---------------- */
TGS_POS_Site::set($SITE, $Q::OPT_ON, '0');
$s = $Q::tick();
check('tắt công tắc: bộ chạy nền không làm gì, dòng còn nguyên', $s === ['moved' => 0, 'issued' => 0, 'failed' => 0] && $qrow($sale6) !== null);

/* ---------------- dọn ---------------- */
$queue_cleanup();
g5_cleanup_shop();
$orig_mode === null ? TGS_POS_Site::del($SITE, 'tgs_pos_source_mode') : TGS_POS_Site::set($SITE, 'tgs_pos_source_mode', $orig_mode);
$orig_on === null ? TGS_POS_Site::del($SITE, $Q::OPT_ON) : TGS_POS_Site::set($SITE, $Q::OPT_ON, $orig_on);
$orig_cut === null ? TGS_POS_Site::del($SITE, $Q::OPT_CUTOFF) : TGS_POS_Site::set($SITE, $Q::OPT_CUTOFF, $orig_cut);
$orig_pull === null ? delete_site_option('tgs_viettel_ketoan_pull_' . $SITE) : update_site_option('tgs_viettel_ketoan_pull_' . $SITE, $orig_pull);
$orig_roles === null ? delete_site_option($Q::OPT_ROLES) : update_site_option($Q::OPT_ROLES, $orig_roles);
$orig_lap === null ? delete_site_option($Q::OPT_LAP_MODE) : update_site_option($Q::OPT_LAP_MODE, $orig_lap);
delete_site_option($Q::OPT_SETTINGS_LOG);
if ($orig_bt === null) delete_option('tgs_pos_sale_seq_bt'); else $wpdb->update($wpdb->options, ['option_value' => $orig_bt], ['option_name' => 'tgs_pos_sale_seq_bt']);
wp_cache_delete('tgs_pos_sale_seq_bt', 'options');
restore_current_blog();
g5_done();
