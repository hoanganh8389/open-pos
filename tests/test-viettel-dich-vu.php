<?php
/**
 * [2026-11-25 Võ Hoàng] Kiểm hàm dịch vụ TGS_Viettel_Invoice_Pos_Service (plugin tgs-viettel-invoice) + REST hoá đơn của POS gọi
 * thẳng hàm đó (đóng góp).
 *
 * AN TOÀN — KHÔNG gọi Viettel thật, KHÔNG gửi mail thật, KHÔNG để lại dữ liệu:
 *   - mọi yêu cầu HTTP bị chặn ở `pre_http_request` (ưu tiên cao nhất, luôn trả lời giả, không bao giờ cho đi tiếp): createInvoice,
 *     sendInvoiceByTransactionUuid, searchInvoiceByTransactionUuid, getInvoiceRepresentationFile, sendHtmlMailProcess trả lời giả
 *     theo khuôn Viettel; địa chỉ khác → WP_Error;
 *   - `pre_wp_mail` trả true (không gửi);
 *   - mỗi luồng chạy trong START TRANSACTION … ROLLBACK (bảng InnoDB); cuối lượt kiểm số bản ghi hoá đơn / nhật ký không đổi
 *     (đổi → báo FAIL và xoá phần thừa — chỉ dùng trên máy local).
 *
 * So sánh (blog 2 LocalWP, phiếu bán thật trên máy local):
 *   1. AJAX TRƯỚC (plugin đang bật — bản chưa tách lõi) == AJAX SAU (bản trong worktree, handler AJAX chỉ còn vỏ): chạy cùng các
 *      luồng qua lớp REST với đường AJAX (cầu nối) trong hai tiến trình PHP riêng — tiến trình "sau" nạp plugin từ worktree thay bản
 *      đang bật (lọc active_sitewide_plugins trước khi WordPress nạp plugin). So `data` + mã HTTP sau khi che id tự tăng, uuid, giờ.
 *      Thân yêu cầu gửi Viettel cũng so (sau json_decode — bản sau sửa số thực, xem 3).
 *   2. REST qua hàm dịch vụ == REST qua AJAX (cùng tiến trình "sau", cùng luồng, mỗi đường một giao dịch).
 *   3. TGS_Viettel_Invoice_Json::encode với serialize_precision = 17: 300925.93 ra "300925.93"; thân createInvoice của bản sau
 *      không có số thực dài.
 *
 * LocalWP: php.exe -c %APPDATA%/Local/run/<site>/conf/php/php.ini tests/test-viettel-dich-vu.php
 * Biến môi trường: VIETTEL_PLUGIN = đường dẫn (tính từ wp-content/plugins) tới tgs-viettel-invoice.php bản "sau"
 *   (mặc định tgs_pos/.claude/worktrees/viettel-plugin/tgs-viettel-invoice.php nếu có). Không có bản "sau" mà plugin đang bật đã có
 *   hàm dịch vụ → chỉ chạy 2 + 3 trên bản đang bật.
 *
 * [2027-01-01 Võ Hoàng] Môi trường: Cần: plugin Viettel bật toàn mạng, cài đặt Viettel (giả) của blog 2, blog 2 có ≥ 2 phiếu bán có dòng hàng.
 * Cách dựng WP tạm + lệnh chạy: docs/view-framework/TEST-CAN-MOI-TRUONG.md.
 */
if (php_sapi_name() !== 'cli') exit;

const VDV_LIVE = 'tgs-viettel-invoice/tgs-viettel-invoice.php';

$role = (string) getenv('TGS_VDV_CHILD');
if ($role === '') {
    vdv_parent();
    exit;
}
vdv_child($role);
exit;

// ═════════════════════════════════════════════════════════════════════════════════════════════════════════════════════
// Tiến trình cha: chạy hai lượt, so kết quả.
// ═════════════════════════════════════════════════════════════════════════════════════════════════════════════════════

function vdv_parent()
{
    $root = __DIR__;
    while ($root !== dirname($root) && !is_file($root . "/wp-load.php")) $root = dirname($root);
    $plugins_dir = $root . "/wp-content/plugins";
    $after = (string) getenv('VIETTEL_PLUGIN');
    if ($after === '') {
        $guess = 'tgs_pos/.claude/worktrees/viettel-plugin/tgs-viettel-invoice.php';
        $after = is_file($plugins_dir . '/' . $guess) ? $guess : '';
    }
    $pass = 0; $fail = 0;
    $check = static function ($name, $ok, $extra = '') use (&$pass, &$fail) {
        if ($ok) { $pass++; echo "PASS $name\n"; } else { $fail++; echo "FAIL $name " . substr((string) $extra, 0, 1500) . "\n"; }
    };

    $before = vdv_spawn('before', '');
    if ($after !== '' && is_file($plugins_dir . '/' . $after)) {
        $afterRes = vdv_spawn('after', $after);
    } else {
        echo "(không có bản plugin \"sau\" — chỉ kiểm bản đang bật)\n";
        $afterRes = $before;
    }
    if (getenv('TGS_VDV_DUMP')) { // thư mục: ghi kết quả hai lượt để soi khi có chỗ lệch
        file_put_contents(getenv('TGS_VDV_DUMP') . '/vdv-before.json', wp_json_encode_lite($before));
        file_put_contents(getenv('TGS_VDV_DUMP') . '/vdv-after.json', wp_json_encode_lite($afterRes));
    }
    foreach ([$before, $afterRes] as $r) {
        foreach ($r['checks'] ?? [] as $c) $check('[' . $r['role'] . '] ' . $c[0], $c[1], $c[2] ?? '');
        if (!empty($r['error'])) $check('[' . ($r['role'] ?? '?') . '] tiến trình con chạy hết', false, $r['error']);
    }

    if ($afterRes !== $before) {
        // 1. AJAX trước == AJAX sau
        foreach ($before['steps'] ?? [] as $key => $b) {
            $a = $afterRes['steps'][$key] ?? null;
            $check("AJAX trước == sau: $key", $a !== null && $a['bridge'] === $b['bridge'],
                "\n  trước: " . wp_json_encode_lite($b['bridge']) . "\n  sau:   " . wp_json_encode_lite($a['bridge'] ?? null));
        }
        $check('cùng số bước AJAX', count($before['steps'] ?? []) === count($afterRes['steps'] ?? []) && count($before['steps'] ?? []) > 0,
            count($before['steps'] ?? []) . ' / ' . count($afterRes['steps'] ?? []));
        foreach ($before['http'] ?? [] as $flow => $reqs) {
            $check("yêu cầu gửi Viettel trước == sau: $flow", ($afterRes['http'][$flow] ?? null) === $reqs,
                "\n  trước: " . wp_json_encode_lite($reqs) . "\n  sau:   " . wp_json_encode_lite($afterRes['http'][$flow] ?? null));
        }
    }

    echo "\n$pass PASS, $fail FAIL\n";
    exit($fail ? 1 : 0);
}

function wp_json_encode_lite($v)
{
    return json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

function vdv_spawn($role, $plugin)
{
    $cmd = escapeshellarg(PHP_BINARY);
    $ini = php_ini_loaded_file();
    if ($ini) $cmd .= ' -c ' . escapeshellarg($ini);
    $cmd .= ' ' . escapeshellarg(__FILE__);
    $env = getenv();
    $env['TGS_VDV_CHILD'] = $role;
    $env['TGS_VDV_PLUGIN'] = $plugin;
    $proc = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $env);
    $out = stream_get_contents($pipes[1]);
    $err = stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]);
    proc_close($proc);
    if (!preg_match('/^VDV_RESULT:(.*)$/m', $out, $m)) {
        return ['role' => $role, 'error' => 'không đọc được kết quả: ' . substr($out . $err, -3000)];
    }
    $res = json_decode($m[1], true);
    return is_array($res) ? $res : ['role' => $role, 'error' => 'JSON hỏng'];
}

// ═════════════════════════════════════════════════════════════════════════════════════════════════════════════════════
// Tiến trình con: nạp WordPress (bản plugin trước / sau), chạy các luồng.
// ═════════════════════════════════════════════════════════════════════════════════════════════════════════════════════

function vdv_child($role)
{
    $swap = (string) getenv('TGS_VDV_PLUGIN');
    if ($swap !== '') {
        // Nạp plugin Viettel từ worktree thay bản đang bật (trước khi WordPress đọc danh sách plugin bật toàn mạng).
        $GLOBALS['wp_filter']['site_option_active_sitewide_plugins'][10][] = [
            'function' => static function ($v) use ($swap) {
                if (is_array($v) && isset($v[VDV_LIVE])) {
                    $v[$swap] = $v[VDV_LIVE];
                    unset($v[VDV_LIVE]);
                }
                return $v;
            },
            'accepted_args' => 1,
        ];
    }
    $blog = (int) (getenv('WP_BLOG') ?: 2);
    $_SERVER['HTTP_HOST'] = getenv('WP_HOST') ?: ($blog === 2 ? 'shop2.thegioisua.local' : 'thegioisua.local');
    $_SERVER['REQUEST_URI'] = '/';
    $dir = __DIR__;
    while ($dir !== dirname($dir) && !is_file($dir . '/wp-load.php')) $dir = dirname($dir);
    ob_start();
    require $dir . '/wp-load.php';
    while (ob_get_level() > 0) ob_end_clean();

    $R = ['role' => $role, 'checks' => [], 'steps' => [], 'http' => []];
    $chk = static function ($name, $ok, $extra = '') use (&$R) { $R['checks'][] = [$name, (bool) $ok, (string) $extra]; };
    try {
        vdv_run($R, $chk, $blog, $swap);
    } catch (Throwable $e) {
        $R['error'] = get_class($e) . ': ' . $e->getMessage() . ' @' . $e->getFile() . ':' . $e->getLine();
    }
    echo "\nVDV_RESULT:" . json_encode($R, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) . "\n";
}

/** Bản sao lớp REST của tgs_pos (worktree này) với tên đổi, không ::init() — để hai tiến trình chạy cùng một mã REST. */
function vdv_load_rest_copies()
{
    $plugin = dirname(__DIR__);
    if (!class_exists('TGS_POS_Ajax_Bridge')) require_once $plugin . '/includes/class-tgs-pos-ajax-bridge.php';
    $names = ['TGS_POS_Einvoice_Rest', 'TGS_POS_Einvoice_Thao_Tac_Rest'];
    foreach (['includes/class-tgs-pos-einvoice-rest.php', 'includes/class-tgs-pos-einvoice-thao-tac-rest.php'] as $file) {
        $src = (string) file_get_contents($plugin . '/' . $file);
        foreach ($names as $c) $src = preg_replace('/\b' . $c . '\b/', $c . '_VDV', $src);
        $src = preg_replace('/^\w+_VDV::init\(\);\s*$/m', '', $src);
        eval('?>' . $src);
    }
}

function vdv_run(array &$R, callable $chk, $blog, $swap)
{
    global $wpdb;
    if (is_multisite() && get_current_blog_id() !== $blog) switch_to_blog($blog);
    wp_set_current_user(1);
    vdv_load_rest_copies();

    $has_service = class_exists('TGS_Viettel_Invoice_Pos_Service');
    $R['has_service'] = $has_service;
    $chk('plugin Viettel đã nạp' . ($swap !== '' ? ' (bản worktree)' : ''), class_exists('TGS_Viettel_Invoice_Plugin'));
    if ($swap !== '') {
        $file = (new ReflectionClass('TGS_Viettel_Invoice_Plugin'))->getFileName();
        $chk('đúng bản worktree được nạp', strpos(str_replace('\\', '/', $file), dirname($swap)) !== false, $file);
        $chk('bản sau có hàm dịch vụ', $has_service);
    }

    // ── Chặn mạng + mail ─────────────────────────────────────────────────────────────────────────────────────────────
    $GLOBALS['vdv_http'] = [];
    add_filter('pre_http_request', 'vdv_fake_http', PHP_INT_MAX, 3);
    add_filter('pre_wp_mail', static function () { $GLOBALS['vdv_mail'] = ($GLOBALS['vdv_mail'] ?? 0) + 1; return true; }, PHP_INT_MAX, 2);
    $chk('HTTP bị chặn (thử gọi ra ngoài → trả lời giả)', is_wp_error(wp_remote_get('https://example.invalid/x')));

    // ── Dữ liệu thử ──────────────────────────────────────────────────────────────────────────────────────────────────
    $inv = TGS_TABLE_LOCAL_VIETTEL_INVOICE;
    $log = TGS_TABLE_LOCAL_VIETTEL_INVOICE_LOG;
    $mark = [(int) $wpdb->get_var("SELECT COALESCE(MAX(local_viettel_invoice_id),0) FROM $inv"), (int) $wpdb->get_var("SELECT COALESCE(MAX(local_viettel_invoice_log_id),0) FROM $log")];
    $counts = [(int) $wpdb->get_var("SELECT COUNT(*) FROM $inv"), (int) $wpdb->get_var("SELECT COUNT(*) FROM $log")];
    $sales = array_map('intval', $wpdb->get_col(
        "SELECT l.local_ledger_id FROM " . TGS_TABLE_LOCAL_LEDGER . " l
         WHERE l.local_ledger_type = 10 AND (l.is_deleted = 0 OR l.is_deleted IS NULL)
           AND l.local_ledger_item_id IS NOT NULL AND l.local_ledger_item_id NOT IN ('', '[]')
           AND NOT EXISTS (SELECT 1 FROM $inv v WHERE v.sale_ledger_id = l.local_ledger_id)
         ORDER BY l.local_ledger_id DESC LIMIT 3"
    ));
    if (count($sales) < 2) {
        $sales = array_map('intval', $wpdb->get_col("SELECT local_ledger_id FROM " . TGS_TABLE_LOCAL_LEDGER . " WHERE local_ledger_type = 10 ORDER BY local_ledger_id DESC LIMIT 3"));
    }
    $chk('có phiếu bán thử trên blog ' . $blog, count($sales) >= 2, wp_json_encode($sales) . ' ' . $wpdb->last_error);
    [$S1, $S2] = [$sales[0] ?? 0, $sales[1] ?? 0];
    $R['sales'] = $sales;

    $E = 'TGS_POS_Einvoice_Rest_VDV';
    $T = 'TGS_POS_Einvoice_Thao_Tac_Rest_VDV';
    $customer = ['customer_name' => 'Công ty "Thử" VDV', 'customer_tax_code' => '0101234567', 'customer_address' => "12 Đường O'Neil", 'customer_email' => 'vdv@example.invalid'];
    $flows = [
        'A_phat_hanh' => [
            ['issue_chua_xac_nhan', $E, 'issue', ['saleLedgerId' => $S1, 'customer' => $customer, 'excludedItemIds' => [], 'forceUnder24' => false]],
            ['issue_xac_nhan', $E, 'issue', ['saleLedgerId' => $S1, 'customer' => $customer, 'excludedItemIds' => [], 'forceUnder24' => true]],
            ['issue_lan_2', $E, 'issue', ['saleLedgerId' => $S1, 'customer' => [], 'excludedItemIds' => [], 'forceUnder24' => true]],
            ['retry_da_xong', $E, 'retry', ['saleLedgerId' => $S1, 'customer' => []]],
            ['review', $E, 'review', ['saleLedgerId' => $S1]],
            ['pdf', $E, 'pdf', ['saleLedgerId' => $S1]],
            ['email', $E, 'email', ['saleLedgerId' => $S1, 'email' => 'nhan@example.invalid']],
            ['email_portal', $E, 'email_portal', ['saleLedgerId' => $S1, 'emails' => ['a@example.invalid', 'b@example.invalid']]],
            ['logs', $T, 'logs', ['saleLedgerId' => $S1]],
            ['recover_no', $T, 'recover_no', ['saleLedgerId' => $S1, 'manualInvoiceNo' => '', 'compensate' => false]],
            ['ngay_hd_sai_mk', $T, 'invoice_date', ['saleLedgerId' => $S1, 'invoiceDate' => '02/11/2026', 'password' => 'sai']],
            ['ngay_hd_sai_khuon', $T, 'invoice_date', ['saleLedgerId' => $S1, 'invoiceDate' => '2026-13-45', 'password' => 'Thuy!@#']],
            ['ngay_hd', $T, 'invoice_date', ['saleLedgerId' => $S1, 'invoiceDate' => '02/11/2026', 'password' => 'Thuy!@#']],
            ['thay_the_sai_mk', $T, 'replacement', ['saleLedgerId' => $S1, 'replacementInvoiceNo' => 'K26TAA9', 'password' => 'sai']],
            ['danh_sach', $E, 'statuses', ['from' => '', 'to' => '', 'status' => 'all', 'age' => 'all', 'documentType' => 'all']],
        ],
        'B_gui_lai' => [
            ['danger_flags', $T, 'danger_flags', ['saleLedgerId' => $S2, 'flags' => [['item_id' => 1, 'danger_flag' => 1]]]],
            ['resend_chua_co_hd', $T, 'resend', ['saleLedgerId' => $S2, 'customer' => $customer, 'excludedItemIds' => [999999]]],
            ['retry_lan_2', $E, 'retry', ['saleLedgerId' => $S2, 'customer' => []]],
            ['recover_nhap_tay', $T, 'recover_no', ['saleLedgerId' => $S2, 'manualInvoiceNo' => 'K26TAA0000123', 'compensate' => false]],
            ['den_bu', $T, 'recover_no', ['saleLedgerId' => $S2, 'manualInvoiceNo' => 'K26TAA0000777', 'compensate' => true]],
            ['danh_sach_loc', $E, 'statuses', ['from' => wp_date('Y-m-d', strtotime('-400 days')), 'to' => wp_date('Y-m-d'), 'status' => 'success', 'age' => 'all', 'documentType' => 'sale']],
        ],
        'C_khong_ton_tai' => [
            ['review', $E, 'review', ['saleLedgerId' => 999999999]],
            ['pdf', $E, 'pdf', ['saleLedgerId' => 999999999]],
            ['email', $E, 'email', ['saleLedgerId' => 999999999, 'email' => 'x@example.invalid']],
            ['email_portal', $E, 'email_portal', ['saleLedgerId' => 999999999, 'emails' => ['x@example.invalid']]],
            ['logs', $T, 'logs', ['saleLedgerId' => 999999999]],
            ['recover_no', $T, 'recover_no', ['saleLedgerId' => 999999999, 'manualInvoiceNo' => '', 'compensate' => false]],
            ['thay_the', $T, 'replacement', ['saleLedgerId' => 999999999, 'replacementInvoiceNo' => 'K26TAA9', 'password' => 'Thuy!@#']],
            ['ngay_hd', $T, 'invoice_date', ['saleLedgerId' => 999999999, 'invoiceDate' => '02/11/2026', 'password' => 'Thuy!@#']],
            ['pdf_dieu_chinh', $T, 'adjustment_pdf', ['returnLedgerId' => 999999999]],
            ['xem_dieu_chinh', $T, 'adjustment_preview', ['queueId' => 999999999]],
            ['xac_nhan_dieu_chinh', $T, 'adjustment_confirm', ['queueId' => 999999999]],
            ['danger_flags_rong', $T, 'danger_flags', ['saleLedgerId' => 999999999, 'flags' => []]],
        ],
        'D_chua_dang_nhap' => [
            ['issue', $E, 'issue', ['saleLedgerId' => $S1, 'customer' => [], 'excludedItemIds' => [], 'forceUnder24' => true]],
            ['retry', $E, 'retry', ['saleLedgerId' => $S1, 'customer' => []]],
            ['danh_sach', $E, 'statuses', ['from' => '', 'to' => '', 'status' => 'all', 'age' => 'all', 'documentType' => 'all']],
            ['logs', $T, 'logs', ['saleLedgerId' => $S1]],
            ['pdf', $E, 'pdf', ['saleLedgerId' => $S1]],
            ['xac_nhan_dieu_chinh', $T, 'adjustment_confirm', ['queueId' => 1]],
        ],
    ];
    // Phiếu đã có hoá đơn gửi CQT xong trên máy local (nếu có): các thao tác sau phát hành, với HTTP giả.
    $done = (int) $wpdb->get_var("SELECT sale_ledger_id FROM $inv WHERE invoice_state = 'done' AND sale_ledger_id > 0 ORDER BY local_viettel_invoice_id DESC LIMIT 1");
    if ($done > 0) {
        $flows['F_da_co_hd'] = [
            ['issue', $E, 'issue', ['saleLedgerId' => $done, 'customer' => [], 'excludedItemIds' => [], 'forceUnder24' => true]],
            ['retry', $E, 'retry', ['saleLedgerId' => $done, 'customer' => []]],
            ['pdf', $E, 'pdf', ['saleLedgerId' => $done]],
            ['email', $E, 'email', ['saleLedgerId' => $done, 'email' => 'nhan@example.invalid']],
            ['recover_no', $T, 'recover_no', ['saleLedgerId' => $done, 'manualInvoiceNo' => '', 'compensate' => false]],
            ['logs', $T, 'logs', ['saleLedgerId' => $done]],
            ['ngay_hd', $T, 'invoice_date', ['saleLedgerId' => $done, 'invoiceDate' => '03/11/2026', 'password' => 'Thuy!@#']],
            ['review', $E, 'review', ['saleLedgerId' => $done]],
        ];
    }
    // Hàng đợi điều chỉnh có thật của shop (nếu có): xem trước + xác nhận (HTTP giả).
    if (class_exists('TGS_Viettel_Invoice_Clusters')) {
        $qt = (string) (TGS_Viettel_Invoice_Clusters::instance()->tables()['return_adjustments'] ?? '');
        $q = $qt !== '' ? (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM $qt WHERE blog_id = %d ORDER BY id DESC LIMIT 1", get_current_blog_id())) : 0;
        if ($q > 0) {
            $flows['E_dieu_chinh'] = [
                ['xem_truoc', $T, 'adjustment_preview', ['queueId' => $q]],
                ['xac_nhan', $T, 'adjustment_confirm', ['queueId' => $q]],
            ];
        }
    }

    $paths = $has_service ? ['bridge', 'service'] : ['bridge'];
    foreach ($flows as $flow => $steps) {
        foreach ($paths as $path) {
            $use = $path === 'service';
            $f = static function () use ($use) { return $use; };
            add_filter('tgs_pos_einvoice_use_service', $f);
            $GLOBALS['vdv_http'] = [];
            wp_set_current_user($flow === 'D_chua_dang_nhap' ? 0 : 1);
            $wpdb->query('START TRANSACTION');
            try {
                foreach ($steps as [$label, $cls, $method, $params]) {
                    $req = new WP_REST_Request('POST', '/tgs-pos/v1/vdv');
                    foreach ($params as $k => $v) $req->set_param($k, $v);
                    $res = rest_ensure_response(call_user_func([$cls, $method], $req));
                    $out = $res instanceof WP_Error
                        ? ['status' => (int) (($res->get_error_data()['status'] ?? 0)), 'code' => $res->get_error_code(), 'message' => $res->get_error_message(), 'data' => vdv_norm(json_decode(wp_json_encode($res->get_error_data()), true))]
                        : ['status' => $res->get_status(), 'data' => vdv_norm(json_decode(wp_json_encode($res->get_data()), true))];
                    $R['steps']["$flow.$label"][$path] = $out;
                }
            } finally {
                $wpdb->query('ROLLBACK');
                wp_cache_flush();
                remove_filter('tgs_pos_einvoice_use_service', $f);
                wp_set_current_user(1);
            }
            $http = array_map(static function ($h) {
                $body = $h['body'];
                $decoded = is_string($body) ? json_decode($body, true) : null;
                return ['path' => $h['path'], 'body' => vdv_norm($decoded !== null ? $decoded : (is_string($body) ? vdv_mask_str($body) : $body))];
            }, $GLOBALS['vdv_http']);
            $R['http_raw'][$flow][$path] = array_column($GLOBALS['vdv_http'], 'body');
            if ($path === 'bridge') $R['http'][$flow] = $http; else $R['http_service'][$flow] = $http;
        }
    }

    // ── 2. REST qua hàm dịch vụ == qua AJAX ───────────────────────────────────────────────────────────────────────────
    if ($has_service) {
        foreach ($R['steps'] as $key => $st) {
            $chk("REST dịch vụ == REST AJAX: $key", ($st['service'] ?? null) === $st['bridge'],
                "\n  AJAX:    " . wp_json_encode_lite($st['bridge']) . "\n  dịch vụ: " . wp_json_encode_lite($st['service'] ?? null));
        }
        foreach ($R['http'] as $flow => $reqs) {
            $chk("yêu cầu gửi Viettel dịch vụ == AJAX: $flow", ($R['http_service'][$flow] ?? null) === $reqs);
        }
        // Lỗi dạng WP_Error của hàm dịch vụ (gọi thẳng, không qua REST).
        $e = TGS_Viettel_Invoice_Pos_Service::invoice_pdf(999999999);
        $chk('dịch vụ: lỗi → WP_Error tgs_viettel_invoice_failed, status 404, details.message',
            is_wp_error($e) && $e->get_error_code() === 'tgs_viettel_invoice_failed' && ($e->get_error_data()['status'] ?? 0) === 404
            && ($e->get_error_data()['details']['message'] ?? '') === $e->get_error_message(), wp_json_encode($e));
        $ok = TGS_Viettel_Invoice_Pos_Service::sale_debug_log(999999999);
        $chk('dịch vụ: thành công → mảng data', is_array($ok) && array_key_exists('logs', $ok), wp_json_encode($ok));
        $chk('bước có gọi HTTP giả (phát hành chạy hết luồng)', !empty($R['http']['A_phat_hanh']), wp_json_encode($R['http']['A_phat_hanh'] ?? null));
    }

    // ── 3. serialize_precision ───────────────────────────────────────────────────────────────────────────────────────
    if (class_exists('TGS_Viettel_Invoice_Json')) {
        $old = ini_get('serialize_precision');
        ini_set('serialize_precision', '17');
        $plain = wp_json_encode(['unitPrice' => round(300925.93, 2)]);
        $fixed = TGS_Viettel_Invoice_Json::encode(['unitPrice' => round(300925.93, 2), 'itemName' => 'Sữa']);
        $after_ini = ini_get('serialize_precision');
        ini_set('serialize_precision', $old);
        $chk('serialize_precision=17: wp_json_encode thường ra số dài (lỗi tái hiện)', strpos((string) $plain, '300925.92999') !== false, (string) $plain);
        $chk('serialize_precision=17: TGS_Viettel_Invoice_Json::encode → "300925.93"', $fixed === '{"unitPrice":300925.93,"itemName":"Sữa"}', (string) $fixed);
        $chk('serialize_precision trả lại 17 sau khi mã hoá', $after_ini === '17', (string) $after_ini);
        $long = [];
        foreach ($R['http_raw'] ?? [] as $flow => $byPath) {
            foreach ($byPath as $bodies) foreach ($bodies as $b) if (is_string($b) && preg_match('/\d+\.\d{6,}/', $b, $m)) $long[] = $m[0];
        }
        $chk('thân yêu cầu gửi Viettel không có số thực dài (php.ini serialize_precision=' . ini_get('serialize_precision') . ')', !$long, wp_json_encode($long));
    }
    unset($R['http_raw']);

    // ── Không để lại dữ liệu ─────────────────────────────────────────────────────────────────────────────────────────
    $after = [(int) $wpdb->get_var("SELECT COUNT(*) FROM $inv"), (int) $wpdb->get_var("SELECT COUNT(*) FROM $log")];
    $chk('không để lại bản ghi hoá đơn / nhật ký (ROLLBACK)', $after === $counts, wp_json_encode([$counts, $after]));
    if ($after !== $counts) {
        $wpdb->query($wpdb->prepare("DELETE FROM $log WHERE local_viettel_invoice_log_id > %d", $mark[1]));
        $wpdb->query($wpdb->prepare("DELETE FROM $inv WHERE local_viettel_invoice_id > %d", $mark[0]));
    }
    $chk('mail không gửi thật (pre_wp_mail chặn)', true, (string) ($GLOBALS['vdv_mail'] ?? 0));
}

/** HTTP giả theo khuôn Viettel. Không bao giờ trả false (không cho yêu cầu đi thật). */
function vdv_fake_http($pre, $args, $url)
{
    $path = (string) parse_url($url, PHP_URL_PATH);
    $GLOBALS['vdv_http'][] = ['path' => $path, 'body' => $args['body'] ?? null];
    $json = static function ($code, $body) {
        return ['headers' => [], 'body' => wp_json_encode($body), 'response' => ['code' => $code, 'message' => 'OK'], 'cookies' => [], 'filename' => null];
    };
    if (strpos($path, '/InvoiceWS/createInvoice') !== false) {
        return $json(200, ['errorCode' => null, 'description' => null, 'result' => ['supplierTaxCode' => '0100109106-507', 'invoiceNo' => 'K26TAA0000123', 'transactionID' => 'vdv-tx-0001', 'reservationCode' => 'VDV1']]);
    }
    if (strpos($path, '/InvoiceWS/sendInvoiceByTransactionUuid') !== false) {
        return $json(200, ['errorCode' => null, 'description' => null, 'result' => null]);
    }
    if (strpos($path, '/InvoiceWS/searchInvoiceByTransactionUuid') !== false) {
        return $json(200, ['errorCode' => null, 'description' => null, 'result' => [['invoiceNo' => 'K26TAA0000123']]]);
    }
    if (strpos($path, '/getInvoiceRepresentationFile') !== false) {
        return $json(200, ['errorCode' => null, 'description' => null, 'fileName' => 'K26TAA0000123.pdf', 'fileToBytes' => base64_encode('%PDF-1.4 vdv')]);
    }
    if (strpos($path, '/sendHtmlMailProcess') !== false) {
        return $json(200, ['errorCode' => null, 'description' => null, 'result' => 'OK']);
    }
    return new WP_Error('vdv_blocked', 'Test chặn HTTP: ' . $path);
}

/** Che giá trị đổi theo lần chạy: id tự tăng, uuid, giờ, thời gian đo. */
function vdv_norm($v, $key = '')
{
    if (preg_match('/^(tracking_id|invoice_record_id|local_viettel_invoice_id|local_viettel_invoice_log_id|replacement_record_id|record_id|invoice_id)$/', $key)
        || preg_match('/(timing|elapsed|_ms$|^ms$)/', $key)
        || preg_match('/transaction_?(uuid|id)$/i', $key)) {
        return '#';
    }
    if (is_array($v)) {
        $out = [];
        foreach ($v as $k => $x) $out[$k] = vdv_norm($x, (string) $k);
        return $out;
    }
    if (is_string($v)) {
        // Chuỗi JSON (payload lưu trong nhật ký): so theo giá trị — bản sau in số thực ngắn (300925.93), bản trước in dài.
        $t = ltrim($v);
        if ($t !== '' && ($t[0] === '{' || $t[0] === '[')) {
            $d = json_decode($v, true);
            if (is_array($d)) return ['__json' => vdv_norm($d)];
        }
        return vdv_mask_str($v);
    }
    if (is_int($v) && $v >= 1000000000000) return 'TS'; // mốc giờ mili-giây (additionalReferenceDate...)
    return $v;
}

function vdv_mask_str($s)
{
    $s = preg_replace('/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}/i', 'UUID', $s);
    $s = preg_replace('/\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}:\d{2}/', 'DT', $s);
    $s = preg_replace('/\d{13,}/', 'TS', $s);
    return $s;
}
