<?php
/**
 * [2026-11-25 Võ Hoàng] Kiểm REST thao tác của màn React "Kiểm tra gửi thuế" (TGS_POS_Einvoice_Thao_Tac_Rest) (đóng góp).
 *
 * AN TOÀN — KHÔNG gọi Viettel thật, KHÔNG phát hành / điều chỉnh hoá đơn thật:
 *   - gửi lại, cờ dòng, tra số / đền bù, PDF điều chỉnh, xác nhận điều chỉnh: gỡ handler THẬT của plugin trong lúc kiểm, thay
 *     handler GIẢ chỉ ghi lại trường + nonce nhận được (đúng loại nonce handler thật kiểm) rồi trả lời theo khuôn của handler thật;
 *   - nhập HĐ thay thế / đổi ngày HĐ: chạy handler THẬT với mật khẩu SAI → handler dừng ở bước kiểm mật khẩu, chưa đụng dữ liệu;
 *     phần trường gửi đi kiểm bằng handler giả;
 *   - chi tiết đơn / phiếu hoàn, nhật ký CQT, xem trước điều chỉnh: handler THẬT, chỉ đọc, id không tồn tại.
 *
 * LocalWP: php.exe -c %APPDATA%/Local/run/<site>/conf/php/php.ini <thư mục plugin>/tests/test-einvoice-thao-tac-rest.php
 * Chạy được từ worktree: lớp chưa có ở bản plugin đang bật thì nạp từ thư mục chứa tệp này.
 */
if (php_sapi_name() !== 'cli') exit;
$_SERVER['HTTP_HOST'] = getenv('WP_HOST') ?: 'thegioisua.local';
$_SERVER['REQUEST_URI'] = '/';
$dir = __DIR__;
while ($dir !== dirname($dir) && !is_file($dir . '/wp-load.php')) $dir = dirname($dir);
ob_start();
require $dir . '/wp-load.php';

$pass = 0; $fail = 0;
function check($name, $ok, $extra = '') { global $pass, $fail; if ($ok) { $pass++; echo "PASS $name\n"; } else { $fail++; echo "FAIL $name $extra\n"; } }

$BLOG = (int) (getenv('WP_BLOG') ?: 2);
if (is_multisite()) switch_to_blog($BLOG);

$PLUGIN = dirname(__DIR__);
foreach ([
    'TGS_POS_Ajax_Bridge' => 'includes/class-tgs-pos-ajax-bridge.php',
    'TGS_POS_Einvoice_Rest' => 'includes/class-tgs-pos-einvoice-rest.php',
    'TGS_POS_Einvoice_Thao_Tac_Rest' => 'includes/class-tgs-pos-einvoice-thao-tac-rest.php',
] as $cls => $file) {
    if (!class_exists($cls)) require_once $PLUGIN . '/' . $file;
}

// Kiểm đường AJAX (cầu nối, handler giả): tắt đường gọi thẳng hàm dịch vụ của plugin Viettel bản mới — không thì lõi THẬT chạy.
// Đường hàm dịch vụ: tests/test-viettel-dich-vu.php (chặn HTTP, so với đường AJAX).
add_filter('tgs_pos_einvoice_use_service', '__return_false');
rest_get_server();
function req($method, $path, $body = null) {
    $r = new WP_REST_Request($method, '/tgs-pos/v1' . $path);
    if ($body !== null) { $r->set_header('content-type', 'application/json'); $r->set_body(wp_json_encode($body)); }
    $res = rest_do_request($r);
    $data = $res->get_data();
    return [$res->get_status(), $data instanceof WP_Error ? $data : json_decode(wp_json_encode($data), true)];
}

/** Thay handler thật của $action bằng handler giả: kiểm nonce đúng loại, ghi trường nhận được, trả lời bằng $reply($post). */
function fake($action, $nonce, callable $reply) {
    remove_all_actions('wp_ajax_' . $action);
    add_action('wp_ajax_' . $action, static function () use ($action, $nonce, $reply) {
        if (!wp_verify_nonce($_POST['nonce'] ?? '', $nonce)) wp_send_json_error(['message' => 'Nonce không hợp lệ.'], 403);
        $post = wp_unslash($_POST);
        $GLOBALS['seen'][$action][] = $post;
        $reply($post);
    });
}
$GLOBALS['seen'] = [];
$last = static function ($action) { $s = $GLOBALS['seen'][$action] ?? []; return end($s) ?: []; };

try {
    wp_set_current_user(0);
    [$st] = req('POST', '/einvoice/123/resend', ['customer' => []]);
    check('chưa đăng nhập → 401', $st === 401, (string) $st);
    wp_set_current_user(1);

    if (!class_exists('TGS_Viettel_Invoice_Plugin')) {
        [$st] = req('GET', '/einvoice/123/logs');
        check('không có plugin Viettel → 503', $st === 503, (string) $st);
        echo "\n$pass PASS, $fail FAIL\n";
        exit($fail ? 1 : 0);
    }

    // ── Khoá sổ ──────────────────────────────────────────────────────────────────────────────────────────────────────
    [$st, $d] = req('GET', '/einvoice/book-close');
    $expect = class_exists('TGS_Book_Close') && TGS_Book_Close::is_active();
    check('khoá sổ: 200, đúng TGS_Book_Close', $st === 200 && $d['active'] === $expect && ($expect ? $d['label'] === TGS_Book_Close::label() : $d['label'] === ''), $st . ' ' . wp_json_encode($d));

    // ── Handler THẬT, chỉ đọc / bị chặn trước khi ghi ──────────────────────────────────────────────────────────────────
    [$st, $d] = req('POST', '/einvoice/999999999/replacement', ['replacementInvoiceNo' => 'C26MPT1', 'password' => 'sai']);
    check('HĐ thay thế (handler thật): mật khẩu sai → 403, không ghi', $st === 403 && ($d['message'] ?? '') === 'Mật khẩu không đúng.', $st . ' ' . wp_json_encode($d));
    [$st, $d] = req('POST', '/einvoice/999999999/invoice-date', ['invoiceDate' => '01/11/2026', 'password' => 'sai']);
    check('ngày HĐ (handler thật): mật khẩu sai → 403, không ghi', $st === 403 && ($d['message'] ?? '') === 'Mật khẩu không đúng.', $st . ' ' . wp_json_encode($d));
    [$st, $d] = req('GET', '/einvoice/999999999/bill');
    check('xem bill (handler thật tmd_pos_nonce): phiếu không có → lỗi kèm message', $st >= 400 && !empty($d['message']) && $d['message'] !== 'Nonce không hợp lệ.', $st . ' ' . wp_json_encode($d));
    [$st, $d] = req('GET', '/einvoice/return/999999999/bill');
    check('chi tiết phiếu hoàn (handler thật): không có → 404', $st === 404 && !empty($d['message']), $st . ' ' . wp_json_encode($d));
    [$st, $d] = req('GET', '/einvoice/999999999/logs');
    check('nhật ký CQT (handler thật): 200, logs mảng', $st === 200 && array_key_exists('logs', (array) $d) && is_array($d['logs']), $st . ' ' . substr(wp_json_encode($d), 0, 300));
    [$st, $d] = req('GET', '/einvoice/return-adjustment/999999999');
    check('xem trước điều chỉnh (handler thật): queue không có → 404', $st === 404 && !empty($d['message']), $st . ' ' . wp_json_encode($d));

    // ── Handler GIẢ: trường gửi đi y như trang cũ ─────────────────────────────────────────────────────────────────────
    fake('tgs_viettel_pos_retry_invoice', 'tgs_pos_nonce', static function ($p) {
        wp_send_json_success(['message' => 'Đã gửi lại CQT.', 'mode' => 'send_cqt_only', 'sale_ledger_id' => (int) $p['sale_ledger_id']]);
    });
    [$st, $d] = req('POST', '/einvoice/123/resend', ['customer' => ['customer_tax_code' => '0101234567', 'customer_name' => 'Công ty "A"', 'customer_phone' => '', 'la' => 'x'], 'excludedItemIds' => [5, 0, 7]]);
    $got = $last('tgs_viettel_pos_retry_invoice');
    check('gửi lại: 200 + mode', $st === 200 && ($d['mode'] ?? '') === 'send_cqt_only', $st . ' ' . wp_json_encode($d));
    check('gửi lại: sale_ledger_id, excluded_item_ids JSON, customer_override chỉ ô có chữ', ($got['sale_ledger_id'] ?? '') === '123' && ($got['excluded_item_ids'] ?? '') === '[5,7]'
        && json_decode($got['customer_override'] ?? '', true) === ['customer_name' => 'Công ty "A"', 'customer_tax_code' => '0101234567'], wp_json_encode($got));
    req('POST', '/einvoice/123/resend', ['customer' => ['customer_name' => '']]);
    $got = $last('tgs_viettel_pos_retry_invoice');
    check('gửi lại: khách trống → không gửi customer_override (như trang cũ)', !array_key_exists('customer_override', $got) && ($got['excluded_item_ids'] ?? '') === '[]', wp_json_encode($got));

    fake('tgs_viettel_pos_retry_invoice', 'tgs_pos_nonce', static function () {
        wp_send_json_error(['message' => 'Đã KHÓA SỔ.', 'step' => 'book_closed', 'book_closed' => true], 400);
    });
    [$st, $d] = req('POST', '/einvoice/123/resend', ['customer' => []]);
    check('gửi lại: lỗi handler → HTTP + details giữ nguyên', $st === 400 && ($d['data']['details']['step'] ?? '') === 'book_closed' && $d['message'] === 'Đã KHÓA SỔ.', $st . ' ' . wp_json_encode($d));

    fake('tgs_viettel_pos_update_danger_flags', 'tgs_pos_nonce', static function () {
        wp_send_json_success(['message' => 'Đã cập nhật 2 dòng.', 'updated' => 2]);
    });
    [$st] = req('POST', '/einvoice/123/danger-flags', ['flags' => [['item_id' => 5, 'danger_flag' => 1], ['item_id' => 7, 'danger_flag' => 0]]]);
    $got = $last('tgs_viettel_pos_update_danger_flags');
    check('cờ dòng: item_flags JSON như trang cũ', $st === 200 && ($got['sale_ledger_id'] ?? '') === '123'
        && json_decode($got['item_flags'] ?? '', true) === [['item_id' => 5, 'danger_flag' => 1], ['item_id' => 7, 'danger_flag' => 0]], $st . ' ' . wp_json_encode($got));

    fake('tgs_viettel_pos_recover_invoice_no', 'tgs_pos_nonce', static function ($p) {
        if (empty($p['manual_invoice_no'])) {
            wp_send_json_error(['message' => 'Chưa tự tra được số.', 'step' => 'no_invoice_no', 'allow_manual' => true], 400);
        }
        wp_send_json_success(['message' => 'Đã lấy số hóa đơn ' . $p['manual_invoice_no'], 'invoice_no' => $p['manual_invoice_no'], 'cqt_ok' => true]);
    });
    [$st, $d] = req('POST', '/einvoice/123/recover-no', []);
    $got = $last('tgs_viettel_pos_recover_invoice_no');
    check('tra số: tự tra hụt → 400 + details.allow_manual, không gửi manual/compensate', $st === 400 && !empty($d['data']['details']['allow_manual'])
        && !array_key_exists('manual_invoice_no', $got) && !array_key_exists('compensate', $got), $st . ' ' . wp_json_encode($got));
    [$st, $d] = req('POST', '/einvoice/123/recover-no', ['manualInvoiceNo' => ' C26MLY53566 ']);
    check('tra số: nhập tay → manual_invoice_no', $st === 200 && ($last('tgs_viettel_pos_recover_invoice_no')['manual_invoice_no'] ?? '') === 'C26MLY53566' && !array_key_exists('compensate', $last('tgs_viettel_pos_recover_invoice_no')), $st . ' ' . wp_json_encode($d));
    [$st] = req('POST', '/einvoice/123/recover-no', ['manualInvoiceNo' => 'C26MPT12345', 'compensate' => true]);
    $got = $last('tgs_viettel_pos_recover_invoice_no');
    check('đền bù: compensate=1 + số', $st === 200 && ($got['compensate'] ?? '') === '1' && ($got['manual_invoice_no'] ?? '') === 'C26MPT12345', wp_json_encode($got));

    fake('tgs_viettel_pos_import_replacement', 'tgs_pos_nonce', static function ($p) {
        wp_send_json_success(['success' => true, 'message' => 'Đã gắn hoá đơn thay thế ' . $p['replacement_invoice_no']]);
    });
    [$st] = req('POST', '/einvoice/123/replacement', ['replacementInvoiceNo' => ' C26MPT999 ', 'password' => 'Mk!@#']);
    $got = $last('tgs_viettel_pos_import_replacement');
    check('HĐ thay thế: replacement_invoice_no + password nguyên văn', $st === 200 && ($got['replacement_invoice_no'] ?? '') === 'C26MPT999' && ($got['password'] ?? '') === 'Mk!@#' && ($got['sale_ledger_id'] ?? '') === '123', wp_json_encode($got));

    fake('tgs_viettel_pos_update_invoice_date', 'tgs_pos_nonce', static function () {
        wp_send_json_success(['message' => 'Đã cập nhật ngày hóa đơn.']);
    });
    [$st] = req('POST', '/einvoice/123/invoice-date', ['invoiceDate' => '02/11/2026', 'password' => 'Mk!@#']);
    $got = $last('tgs_viettel_pos_update_invoice_date');
    check('ngày HĐ: invoice_date + password', $st === 200 && ($got['invoice_date'] ?? '') === '02/11/2026' && ($got['password'] ?? '') === 'Mk!@#', wp_json_encode($got));

    fake('tgs_viettel_pos_preview_adjustment_pdf', 'tgs_pos_nonce', static function ($p) {
        wp_send_json_success(['file_name' => 'dc.pdf', 'file_bytes_base64' => base64_encode('%PDF'), 'invoice_no' => 'C26MPT2', 'return_ledger_id' => (int) $p['return_ledger_id']]);
    });
    [$st, $d] = req('GET', '/einvoice/return/456/pdf');
    check('PDF điều chỉnh: return_ledger_id', $st === 200 && ($d['return_ledger_id'] ?? 0) === 456 && ($last('tgs_viettel_pos_preview_adjustment_pdf')['return_ledger_id'] ?? '') === '456', $st . ' ' . wp_json_encode($d));

    fake('tgs_viettel_confirm_return_adjustment', 'tgs_pos_nonce', static function ($p) {
        if ($p['queue_id'] === '78') wp_send_json_error(['id' => 78, 'status' => 'blocked', 'message' => 'Hóa đơn gốc chưa sẵn sàng.'], 400);
        wp_send_json_success(['id' => (int) $p['queue_id'], 'status' => 'done', 'invoice_no' => 'C26MPT3', 'message' => 'Đã gửi điều chỉnh.']);
    });
    [$st, $d] = req('POST', '/einvoice/return-adjustment/77/confirm');
    check('xác nhận điều chỉnh: queue_id, 200 done', $st === 200 && ($d['status'] ?? '') === 'done' && ($last('tgs_viettel_confirm_return_adjustment')['queue_id'] ?? '') === '77', $st . ' ' . wp_json_encode($d));
    [$st, $d] = req('POST', '/einvoice/return-adjustment/78/confirm');
    check('xác nhận điều chỉnh: lỗi → 400 + details.status', $st === 400 && ($d['data']['details']['status'] ?? '') === 'blocked', $st . ' ' . wp_json_encode($d));
    [$st] = req('GET', '/einvoice/return-adjustment/77/confirm');
    check('xác nhận điều chỉnh: chỉ POST (GET không phát hành)', $st === 404, (string) $st);
} catch (Throwable $e) {
    check('không ném lỗi', false, get_class($e) . ': ' . $e->getMessage() . ' @' . $e->getFile() . ':' . $e->getLine());
}

echo "\n$pass PASS, $fail FAIL\n";
exit($fail ? 1 : 0);
