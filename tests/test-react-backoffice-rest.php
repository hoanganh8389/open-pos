<?php
/**
 * [2026-11-25 Võ Hoàng] Kiểm REST cho ba màn React thay trang cũ (đóng góp):
 *   - GET  tgs-pos/v1/payments/transactions            (Quản lý giao dịch thanh toán)
 *   - einvoice/statuses · {id}/review · {id}/pdf · {id}/issue · {id}/retry · {id}/email (Kiểm tra gửi thuế + hoá đơn tại quầy)
 *   - GET / POST tgs-pos/v1/qr-config                   (Cấu hình QR và bill bán hàng)
 * và cầu TGS_POS_Ajax_Bridge (REST gọi handler AJAX cũ trong cùng yêu cầu).
 *
 * AN TOÀN: KHÔNG phát hành hoá đơn thật — issue / retry chạy trên handler GIẢ (gỡ handler thật của plugin trong lúc kiểm);
 * review / pdf chỉ đọc với id phiếu không tồn tại; qr-config POST chỉ thử nhánh bị từ chối (không ghi). Danh sách gửi thuế chỉ đọc.
 *
 * LocalWP: php.exe -c %APPDATA%/Local/run/<site>/conf/php/php.ini <thư mục plugin>/tests/test-react-backoffice-rest.php
 * Chạy được cả từ worktree: lớp mới chưa có ở bản plugin đang bật thì nạp từ thư mục chứa tệp này.
 */
if (php_sapi_name() !== 'cli') exit;
$_SERVER['HTTP_HOST'] = getenv('WP_HOST') ?: 'thegioisua.local';
$_SERVER['REQUEST_URI'] = '/';
$dir = __DIR__;
while ($dir !== dirname($dir) && !is_file($dir . '/wp-load.php')) $dir = dirname($dir);
// Giữ mọi thứ WP lỡ in lúc nạp trong bộ đệm: còn "chưa gửi header" thì wp_send_json mới đặt mã HTTP như trên máy thật.
ob_start();
require $dir . '/wp-load.php';

$pass = 0; $fail = 0;
function check($name, $ok, $extra = '') { global $pass, $fail; if ($ok) { $pass++; echo "PASS $name\n"; } else { $fail++; echo "FAIL $name $extra\n"; } }

$BLOG = (int) (getenv('WP_BLOG') ?: 2);
if (is_multisite()) switch_to_blog($BLOG);

$PLUGIN = dirname(__DIR__);
foreach ([
    'TGS_POS_Ajax_Bridge' => 'includes/class-tgs-pos-ajax-bridge.php',
    'TGS_POS_Payment_Transactions_Gateway' => 'includes/class-tgs-pos-payment-transactions-gateway.php',
    'TGS_POS_Einvoice_Rest' => 'includes/class-tgs-pos-einvoice-rest.php',
    'TGS_POS_Qr_Config_Gateway' => 'includes/class-tgs-pos-qr-config-gateway.php',
] as $cls => $file) {
    if (!class_exists($cls)) require_once $PLUGIN . '/' . $file;
}

rest_get_server();
function req($method, $path, $body = null, $query = []) {
    $r = new WP_REST_Request($method, '/tgs-pos/v1' . $path);
    if ($query) $r->set_query_params($query);
    if ($body !== null) { $r->set_header('content-type', 'application/json'); $r->set_body(wp_json_encode($body)); }
    $res = rest_do_request($r);
    $data = $res->get_data();
    return [$res->get_status(), $data instanceof WP_Error ? $data : json_decode(wp_json_encode($data), true)];
}

try {
    // ── Quyền: chưa đăng nhập ──────────────────────────────────────────────────────────────────────────────────────────
    wp_set_current_user(0);
    [$st] = req('GET', '/payments/transactions', null, ['from' => '2026-11-01', 'to' => '2026-11-02']);
    check('giao dịch: chưa đăng nhập → 401', $st === 401, (string) $st);
    [$st] = req('GET', '/einvoice/statuses');
    check('gửi thuế: chưa đăng nhập → 401', $st === 401, (string) $st);
    [$st] = req('GET', '/qr-config');
    check('cấu hình QR: chưa đăng nhập → 401', $st === 401, (string) $st);
    wp_set_current_user(1);

    // ── Cầu AJAX (handler giả) ─────────────────────────────────────────────────────────────────────────────────────────
    add_action('wp_ajax_tgs_pos_test_bridge', static function () {
        check_ajax_referer('tgs_pos_nonce', 'nonce');
        if (($_POST['mode'] ?? '') === 'fail') wp_send_json_error(['message' => 'Cần xác nhận', 'step' => 'under24_warning', 'need_confirm' => true], 409);
        wp_send_json_success(['echo' => wp_unslash($_POST['text'] ?? ''), 'blog' => (int) $_POST['blog_id']]);
        echo 'KHÔNG ĐƯỢC CHẠY TỚI ĐÂY';
    });
    $ok = TGS_POS_Ajax_Bridge::call('tgs_pos_test_bridge', ['text' => "Chữ có \"ngoặc\" và \\ gạch"]);
    check('cầu: thành công, nonce hợp lệ, chữ giữ nguyên', is_array($ok) && $ok['ok'] && $ok['data']['echo'] === "Chữ có \"ngoặc\" và \\ gạch" && $ok['data']['blog'] === get_current_blog_id(), wp_json_encode($ok));
    $bad = TGS_POS_Ajax_Bridge::call('tgs_pos_test_bridge', ['mode' => 'fail']);
    check('cầu: lỗi giữ mã HTTP + data', is_array($bad) && !$bad['ok'] && $bad['status'] === 409 && $bad['data']['step'] === 'under24_warning', wp_json_encode($bad));
    $rest = TGS_POS_Ajax_Bridge::to_rest($bad, 'einvoice_failed');
    check('cầu → REST: WP_Error 409 kèm details', is_wp_error($rest) && $rest->get_error_data()['status'] === 409 && !empty($rest->get_error_data()['details']->need_confirm));
    $none = TGS_POS_Ajax_Bridge::call('tgs_pos_khong_co_action');
    check('cầu: action không có → 503', is_wp_error($none) && $none->get_error_data()['status'] === 503);
    check('cầu: trả lại $_POST / wp_doing_ajax', empty($_POST['action']) && !wp_doing_ajax());

    // ── Giao dịch thanh toán ───────────────────────────────────────────────────────────────────────────────────────────
    [$st, $d] = req('GET', '/payments/transactions', null, ['from' => '2026-11-05', 'to' => '2026-11-01']);
    if (method_exists('TGS_POS_VietinBank_Transactions', 'search')) {
        check('giao dịch: từ ngày > đến ngày → 422', $st === 422, $st . ' ' . wp_json_encode($d));
        [$st, $d] = req('GET', '/payments/transactions', null, ['from' => 'abc', 'to' => '2026-11-01']);
        check('giao dịch: ngày sai khuôn → 422', $st === 422, (string) $st);
        [$st, $d] = req('GET', '/payments/transactions', null, ['from' => wp_date('Y-m-d'), 'to' => wp_date('Y-m-d'), 'size' => 10]);
        check('giao dịch: hôm nay → 200 (rows) hoặc 502 / 503 khi chưa cấu hình VietinBank', ($st === 200 && is_array($d['rows'] ?? null)) || in_array($st, [502, 503], true), $st . ' ' . substr(wp_json_encode($d), 0, 200));
    } else {
        check('giao dịch: bản plugin đang bật chưa có search() → 503', $st === 503, (string) $st);
    }
    // Lõi search() của tệp ĐANG KIỂM (bản plugin đang bật có thể là bản cũ): nạp bản sao đổi tên lớp để kiểm luật ngày.
    $src = (string) file_get_contents($PLUGIN . '/functions/ajax/class-tgs-pos-vietinbank-transactions.php');
    $src = str_replace(['final class TGS_POS_VietinBank_Transactions', 'TGS_POS_VietinBank_Transactions::init();'], ['final class TGS_POS_VTB_Copy_Test', ''], $src);
    eval('?>' . $src);
    $e = TGS_POS_VTB_Copy_Test::search('05/11/2026', '01/11/2026');
    check('search(): từ ngày > đến ngày (dd/MM/yyyy) → invalid_range', is_wp_error($e) && $e->get_error_code() === 'invalid_range');
    $e = TGS_POS_VTB_Copy_Test::search('2026-11-30', '2026-12-01');
    check('search(): 30/11 → 01/12 hợp lệ (không so nhầm tháng / ngày)', !is_wp_error($e) || !in_array($e->get_error_code(), ['invalid_range', 'invalid_date'], true), is_wp_error($e) ? $e->get_error_code() : 'ok');
    $e = TGS_POS_VTB_Copy_Test::search('31/02/2026', '2026-03-01');
    check('search(): ngày không có thật → invalid_date', is_wp_error($e) && $e->get_error_code() === 'invalid_date');
    [$st] = req('GET', '/payments/transactions', null, ['from' => '2026-11-01', 'to' => '2026-11-02', 'size' => 500]);
    check('giao dịch: size > 100 → 400', $st === 400, (string) $st);

    // ── Hoá đơn Viettel ────────────────────────────────────────────────────────────────────────────────────────────────
    if (class_exists('TGS_Viettel_Invoice_Plugin')) {
        [$st, $d] = req('GET', '/einvoice/statuses', null, ['from' => wp_date('Y-m-d', strtotime('-3 days')), 'to' => wp_date('Y-m-d')]);
        check('gửi thuế: danh sách 200 (items + status_counts)', $st === 200 && is_array($d['items'] ?? null) && isset($d['status_counts']['all']), $st . ' ' . substr(wp_json_encode($d), 0, 300));
        [$st] = req('GET', '/einvoice/statuses', null, ['status' => 'xyz']);
        check('gửi thuế: trạng thái lạ → 400', $st === 400, (string) $st);
        [$st, $d] = req('GET', '/einvoice/999999999/review');
        check('review: phiếu không có → lỗi kèm message', $st >= 400 && !empty($d['message']), $st . ' ' . wp_json_encode($d));
        [$st, $d] = req('GET', '/einvoice/999999999/pdf');
        check('pdf: phiếu không có → 404', $st === 404 && !empty($d['message']), $st . ' ' . wp_json_encode($d));
        [$st] = req('POST', '/einvoice/999999999/email', ['email' => 'khong-hop-le']);
        check('email: sai khuôn → 422 (không gọi plugin)', $st === 422, (string) $st);

        // Phát hành / gửi lại: gỡ handler THẬT, thay handler giả ghi lại trường nhận được.
        // Kiểm đường AJAX (cầu nối): tắt đường gọi thẳng hàm dịch vụ của plugin Viettel bản mới — không thì phiếu 123 chạy lõi THẬT.
        // Đường hàm dịch vụ: tests/test-viettel-dich-vu.php (chặn HTTP, so với đường AJAX).
        add_filter('tgs_pos_einvoice_use_service', '__return_false');
        remove_all_actions('wp_ajax_tgs_viettel_send_from_sale');
        remove_all_actions('wp_ajax_tgs_viettel_pos_retry_invoice');
        $GLOBALS['seen'] = [];
        add_action('wp_ajax_tgs_viettel_send_from_sale', static function () {
            if (!wp_verify_nonce($_POST['nonce'] ?? '', 'tgs_pos_nonce')) wp_send_json_error(['message' => 'Nonce không hợp lệ.'], 403);
            $GLOBALS['seen'][] = wp_unslash($_POST);
            if (empty($_POST['force_under24'])) wp_send_json_error(['message' => 'Dưới 24 tháng', 'step' => 'under24_warning', 'need_confirm' => true, 'under24_skus' => ['SKU1']]);
            wp_send_json_success(['message' => 'Phát hành và gửi CQT thành công!', 'invoice_no' => 'GIA123']);
        });
        add_action('wp_ajax_tgs_viettel_pos_retry_invoice', static function () {
            $GLOBALS['seen'][] = wp_unslash($_POST);
            wp_send_json_error(['message' => 'Lần trước dở dang', 'step' => 'requires_retry', 'requires_retry' => true], 409);
        });
        [$st, $d] = req('POST', '/einvoice/123/issue', ['customer' => ['customer_name' => 'Nguyễn "A"', 'la' => 'bỏ'], 'excludedItemIds' => [5, 7], 'forceUnder24' => false]);
        $got = $GLOBALS['seen'][0] ?? [];
        check('issue: dưới 24 tháng → 422 + details.need_confirm', $st === 422 && !empty($d['data']['details']['need_confirm']) && ($d['data']['details']['under24_skus'][0] ?? '') === 'SKU1', $st . ' ' . wp_json_encode($d));
        check('issue: trường gửi plugin như AJAX cũ', ($got['sale_ledger_id'] ?? '') === '123' && json_decode($got['customer_override'] ?? '', true) === ['customer_name' => 'Nguyễn "A"'] && ($got['excluded_item_ids'] ?? '') === '[5,7]' && ($got['force_under24'] ?? 'x') === '', wp_json_encode($got));
        [$st, $d] = req('POST', '/einvoice/123/issue', ['customer' => [], 'forceUnder24' => true]);
        check('issue: xác nhận → 200 invoice_no', $st === 200 && ($d['invoice_no'] ?? '') === 'GIA123' && ($GLOBALS['seen'][1]['customer_override'] ?? '') === '{}', $st . ' ' . wp_json_encode($d) . ' ' . wp_json_encode($GLOBALS['seen']));
        [$st, $d] = req('POST', '/einvoice/123/retry', ['customer' => ['customer_email' => 'a@b.vn']]);
        check('retry: 409 + requires_retry', $st === 409 && !empty($d['data']['details']['requires_retry']), $st . ' ' . wp_json_encode($d));
    } else {
        [$st] = req('GET', '/einvoice/statuses');
        check('gửi thuế: không có plugin Viettel → 503', $st === 503, (string) $st);
    }

    // ── Cấu hình QR ────────────────────────────────────────────────────────────────────────────────────────────────────
    [$st, $d] = req('GET', '/qr-config');
    check('cấu hình QR: đọc 200 (config + banks + missing)', $st === 200 && isset($d['config']['qr_image_url']) && count($d['banks'] ?? []) > 10 && array_key_exists('missing', $d), $st . ' ' . substr(wp_json_encode($d), 0, 200));
    $before = get_option('tgs_pos_qr_config');
    $r = new WP_REST_Request('POST', '/tgs-pos/v1/qr-config');
    $r->set_body_params(['submitter_name' => 'Thử', 'contact_phone' => '0900000000', 'submitter_role' => 'Thu ngân']);
    $res = rest_do_request($r);
    check('cấu hình QR: thiếu ảnh / chưa cam kết → 422, không ghi', $res->get_status() === 422 && get_option('tgs_pos_qr_config') === $before, $res->get_status() . ' ' . wp_json_encode($res->get_data()));
} catch (Throwable $e) {
    check('không ném lỗi', false, get_class($e) . ': ' . $e->getMessage() . ' @' . $e->getFile() . ':' . $e->getLine());
}

echo "\n$pass PASS, $fail FAIL\n";
exit($fail ? 1 : 0);
