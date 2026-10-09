<?php

defined('ABSPATH') || exit;

/**
 * ĐẦU NHẬN CHO BỘ HẸN GIỜ "TGS CRON" (hosting ngoài gọi sang) — xem docs/tgs-cron-hosting.md.
 *
 *   POST /wp-json/tgs-pos/v1/cron/<việc>      header X-Cron-Key: <khoá>   (hoặc ?key=<khoá>)
 *
 * Việc đang có:
 *   tax-unsent  Quét các shop ĐANG ÁP DỤNG THUẾ (bảng global_vat_shops của tgs-bc-tk): hôm nay còn phiếu bán
 *               (bỏ bill Z) / phiếu điều chỉnh nào CHƯA có số hoá đơn → trả danh sách shop + nhờ tgs_audit_log
 *               gửi Zalo vào nhóm của từng shop (sự kiện 'cron_tax_unsent').  CHỈ ĐỌC, không gửi gì cho Viettel.
 *   vat-htsoft  Cùng danh sách shop: phiếu bán / phiếu hoàn ĐÃ có số hoá đơn điện tử mà CHƯA đẩy VAT lên HTsoft
 *               (advance_meta.htsoft_vat.state ≠ done) thì tự đẩy — gọi đúng push_invoice_vat / push_return_vat
 *               như nút "Đẩy VAT hàng loạt lên HTsoft" của tgs-bc-tk. KHÔNG đẩy lại phiếu đã xong. DB VAT: chưa làm.
 *   vat-db      Bước cuối, chạy ban đêm: phiếu bán / phiếu hoàn (bỏ bill Z) ĐÃ đẩy VAT HTsoft mà nhật ký DB VAT chưa
 *               thành công thì clone sang DB VAT kê khai (clone_invoice_to_vat + TGS_BCTK_VatDb_Log như nút tay).
 *               Gọi 00:00–06:59 thì xử lý phiếu NGÀY HÔM TRƯỚC, còn lại là hôm nay. Mỗi lần gọi làm một lô ~45 giây;
 *               DB VAT từ chối liên tiếp thì DỪNG, nghỉ 45 phút (đợi khung giờ sau), không cố đẩy.
 *   alert       App cron báo "việc X lỗi N lần" → chuyển thành tin Zalo cho người phụ trách.
 *   ping        Thử kết nối + khoá.
 *
 * Thêm việc mới: add_filter('tgs_pos_cron_jobs', fn($jobs) => $jobs + ['ten-viec' => callable]);
 * callable nhận WP_REST_Request, trả mảng ['success' => bool, 'message' => string, ...].
 *
 * Khoá: site option tgs_pos_cron_key (toàn mạng). Xem / tạo lại khoá + lấy sẵn địa chỉ:
 *   wp-admin/admin-ajax.php?action=tgs_pos_cron_info   (chỉ super admin; thêm &reset=1 để đổi khoá)
 */
final class TGS_POS_Cron_Api
{
    const OPT_KEY = 'tgs_pos_cron_key';
    /** Mật khẩu mở trang xem khoá (admin-ajax tgs_pos_cron_info) — hỏi lại mỗi lần vào. */
    const INFO_PASSWORD = 'Tgs@1234';
    const NS = 'tgs-pos/v1';

    public static function init()
    {
        add_action('rest_api_init', [__CLASS__, 'routes']);
        add_action('wp_ajax_tgs_pos_cron_info', [__CLASS__, 'ajax_info']);
        // Lớp chặn toàn mạng (mu-plugins/bizgpt-multisite.php) từ chối mọi REST POST của khách bằng lỗi
        // 'REST POST blocked'. Đường cron có KHOÁ RIÊNG (check_key) nên gỡ ĐÚNG lỗi đó cho ĐÚNG đường này —
        // cùng cách với tgs_ecom_stock_sync. Mọi REST POST khác vẫn bị chặn như cũ.
        add_filter('rest_authentication_errors', [__CLASS__, 'pass_rest_guard_auth'], PHP_INT_MAX);
        add_filter('rest_pre_dispatch', [__CLASS__, 'pass_rest_guard_dispatch'], PHP_INT_MAX, 3);
    }

    private static function is_post_guard_error($result)
    {
        return is_wp_error($result)
            && 'rest_forbidden' === $result->get_error_code()
            && false !== stripos($result->get_error_message(), 'REST POST blocked');
    }

    private static function is_cron_route($route)
    {
        return strpos('/' . ltrim((string) $route, '/'), '/' . self::NS . '/cron/') === 0;
    }

    public static function pass_rest_guard_auth($result)
    {
        if (!self::is_post_guard_error($result)) {
            return $result;
        }
        $route = isset($GLOBALS['wp']->query_vars['rest_route']) ? (string) $GLOBALS['wp']->query_vars['rest_route'] : '';
        return self::is_cron_route($route) ? null : $result;
    }

    public static function pass_rest_guard_dispatch($result, $server, $request)
    {
        if (self::is_post_guard_error($result) && $request instanceof WP_REST_Request && self::is_cron_route($request->get_route())) {
            return null; // để WordPress đi tiếp tới permission_callback = check_key
        }
        return $result;
    }

    public static function routes()
    {
        register_rest_route(self::NS, '/cron/(?P<job>[a-z0-9\-]+)', [
            'methods' => ['POST', 'GET'],
            'callback' => [__CLASS__, 'handle'],
            'permission_callback' => [__CLASS__, 'check_key'],
        ]);
    }

    public static function key()
    {
        return (string) get_site_option(self::OPT_KEY, '');
    }

    public static function check_key(WP_REST_Request $req)
    {
        $key = self::key();
        $given = (string) $req->get_header('x_cron_key');
        if ($given === '') {
            $given = (string) $req->get_param('key');
        }
        if ($key === '' || $given === '' || !hash_equals($key, $given)) {
            return new WP_Error('tgs_cron_forbidden', 'Sai khoá.', ['status' => 403]);
        }
        // Tuỳ chọn: chỉ nhận từ IP hosting cron — add_filter('tgs_pos_cron_allowed_ips', fn() => ['103.74.123.7']);
        $ips = (array) apply_filters('tgs_pos_cron_allowed_ips', []);
        if ($ips && !in_array((string) ($_SERVER['REMOTE_ADDR'] ?? ''), $ips, true)) {
            return new WP_Error('tgs_cron_forbidden_ip', 'IP không được phép.', ['status' => 403]);
        }
        return true;
    }

    public static function jobs()
    {
        return (array) apply_filters('tgs_pos_cron_jobs', [
            'ping' => [__CLASS__, 'job_ping'],
            'tax-unsent' => [__CLASS__, 'job_tax_unsent'],
            'vat-htsoft' => [__CLASS__, 'job_vat_htsoft'],
            'vat-db' => [__CLASS__, 'job_vat_db'],
            'alert' => [__CLASS__, 'job_alert'],
        ]);
    }

    /**
     * Tên + lịch gợi ý của từng việc — chỉ để trang "khoá & địa chỉ" TỰ liệt kê. Việc mới thêm qua
     * 'tgs_pos_cron_jobs' thì khai thêm ở filter 'tgs_pos_cron_job_info' (không khai vẫn hiện, lấy tên việc làm nhãn).
     */
    public static function job_info()
    {
        return (array) apply_filters('tgs_pos_cron_job_info', [
            'tax-unsent' => ['label' => 'Kiểm tra gửi thuế → báo Zalo nhóm của shop', 'schedule' => 'Mỗi 30 phút, 08:00–22:30'],
            'vat-htsoft' => ['label' => 'Tự đẩy VAT lên HTsoft cho phiếu đã có số hoá đơn mà chưa đẩy', 'schedule' => 'Mỗi 30 phút, 08:10–22:40'],
            'vat-db' => ['label' => 'Đẩy sang DB VAT (kê khai) phiếu đã đẩy VAT HTsoft mà chưa vào DB VAT', 'schedule' => 'Mỗi 1 phút trong 4 khung: 23:30–23:59, 04:00–04:30, 05:00–05:30, 06:00–06:30 (tạo 4 việc cùng địa chỉ)'],
            'ping' => ['label' => 'Thử kết nối (canh server chính)', 'schedule' => 'Mỗi 10 phút'],
        ]);
    }

    public static function handle(WP_REST_Request $req)
    {
        $job = (string) $req['job'];
        $jobs = self::jobs();
        if (!isset($jobs[$job]) || !is_callable($jobs[$job])) {
            return new WP_REST_Response(['success' => false, 'message' => 'Không có việc "' . $job . '".'], 404);
        }
        @set_time_limit(120);
        try {
            $res = call_user_func($jobs[$job], $req);
        } catch (\Throwable $e) {
            error_log('[TGS Cron] ' . $job . ' lỗi: ' . $e->getMessage());
            $res = ['success' => false, 'message' => 'Lỗi: ' . $e->getMessage()];
        }
        return new WP_REST_Response(is_array($res) ? $res : ['success' => (bool) $res], 200);
    }

    public static function job_ping()
    {
        return ['success' => true, 'message' => 'OK ' . current_time('H:i:s d/m/Y')];
    }

    /* ── alert: app cron báo việc lỗi → Zalo người phụ trách ─────────────── */
    public static function job_alert(WP_REST_Request $req)
    {
        $text = trim((string) ($req->get_param('text') ?: $req->get_param('message')));
        if ($text === '') {
            return ['success' => false, 'message' => 'Thiếu nội dung.'];
        }
        $text = function_exists('mb_substr') ? mb_substr($text, 0, 1500) : substr($text, 0, 1500);
        $sent = apply_filters('tgs_pos_cron_alert_send', null, '🚨 ' . $text . "\n🕒 " . current_time('H:i d/m/Y'));
        if ($sent === null) {
            return ['success' => false, 'message' => 'Chưa có plugin nhận gửi Zalo (tgs_audit_log).'];
        }
        return is_wp_error($sent)
            ? ['success' => false, 'message' => 'Gửi Zalo lỗi: ' . $sent->get_error_message()]
            : ['success' => true, 'message' => 'Đã báo Zalo.'];
    }

    /* ── tax-unsent ──────────────────────────────────────────────────────── */

    /** Shop đang áp dụng thuế: [ [blog_id, code, name], … ] */
    public static function vat_shops()
    {
        global $wpdb;
        $t = $wpdb->base_prefix . 'global_vat_shops';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) !== $t) {
            return [];
        }
        $rows = $wpdb->get_results("SELECT blog_id, tgs_site_code FROM {$t} WHERE is_deleted = 0 AND is_active = 1 ORDER BY tgs_site_code ASC", ARRAY_A) ?: [];
        $out = [];
        foreach ($rows as $r) {
            $bid = (int) $r['blog_id'];
            if ($bid > 0 && !isset($out[$bid])) {
                $out[$bid] = ['blog_id' => $bid, 'code' => (string) $r['tgs_site_code'], 'name' => (string) get_blog_option($bid, 'blogname', '')];
            }
        }
        return array_values($out);
    }

    private static function z_suffix()
    {
        if (class_exists('TGS_POS_Order_Handler') && method_exists('TGS_POS_Order_Handler', 'promo_split_code_suffix')) {
            $s = strtoupper((string) TGS_POS_Order_Handler::promo_split_code_suffix());
            return $s !== '' ? $s : 'Z';
        }
        return 'Z';
    }

    private static function payload_invoice_no($payload)
    {
        $d = json_decode((string) $payload, true);
        if (!is_array($d)) {
            return '';
        }
        foreach ([['result', 'invoiceNo'], ['data', 'invoiceNo'], ['result', 'invoiceNumber'], ['data', 'invoiceNumber'], ['invoiceNo'], ['invoiceNumber']] as $path) {
            $v = $d;
            foreach ($path as $k) {
                $v = is_array($v) && isset($v[$k]) ? $v[$k] : null;
            }
            if (is_scalar($v) && trim((string) $v) !== '') {
                return trim((string) $v);
            }
        }
        return '';
    }

    /**
     * Một shop, một ngày: đếm chứng từ CHƯA XONG thuế (cùng luật với màn "Quản lý phiếu xuất bán (VAT)" của tgs-bc-tk,
     * phạm vi "Phiếu thường (bỏ nội bộ)"):
     *   - XONG  = hoá đơn trạng thái done/issued VÀ có số hoá đơn.   - BỎ QUA = 'skipped' (không phải gửi thuế).
     *   - failed = trạng thái lỗi (issue_error / cqt_error / validate_error / error).
     *   - unsent = còn lại: chưa lập, đang xử lý, hoặc báo xong mà chưa có số.
     * Phiếu vừa tạo trong $grace_min phút gần đây chưa tính (nhân viên còn đang bấm gửi).
     *
     * @return array{sale_total:int,sale_failed:int,sale_unsent:int,adj_total:int,adj_failed:int,adj_unsent:int}
     */
    public static function shop_tax_counts($blog_id, $date, $grace_min = 15)
    {
        global $wpdb;
        $c = ['sale_total' => 0, 'sale_failed' => 0, 'sale_unsent' => 0, 'adj_total' => 0, 'adj_failed' => 0, 'adj_unsent' => 0];
        $p = $wpdb->get_blog_prefix((int) $blog_id);
        $L = $p . 'local_ledger';
        $V = $p . 'local_viettel_invoice';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $L)) !== $L) {
            return $c;
        }
        $has_vi = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $V)) === $V;
        $from = $date . ' 00:00:00';
        $to = min($date . ' 23:59:59', date('Y-m-d H:i:s', current_time('timestamp') - max(0, (int) $grace_min) * 60));
        if ($to < $from) {
            return $c;
        }
        $suffix = self::z_suffix();
        $err = ['issue_error', 'cqt_error', 'validate_error', 'error'];
        $classify = static function ($state, $no) use ($err) {
            $state = strtolower(trim((string) $state));
            if ($state === 'skipped') {
                return 'skip';
            }
            if (in_array($state, $err, true)) {
                return 'failed';
            }
            return (in_array($state, ['done', 'issued'], true) && trim((string) $no) !== '') ? 'ok' : 'unsent';
        };

        // ── Phiếu bán (type 10, đã duyệt), bỏ bill Z = có phiếu cha cùng loại + mã kết thúc bằng hậu tố Z
        $vi_join = $has_vi
            ? "LEFT JOIN (SELECT v1.sale_ledger_id, v1.invoice_state, v1.viettel_invoice_no,
                                 IF(v1.viettel_invoice_no IS NULL OR v1.viettel_invoice_no = '', v1.issue_response_payload, NULL) AS payload
                            FROM {$V} v1
                            INNER JOIN (SELECT sale_ledger_id, MAX(local_viettel_invoice_id) AS mx FROM {$V}
                                         WHERE sale_ledger_id IS NOT NULL AND (is_deleted = 0 OR is_deleted IS NULL)
                                         GROUP BY sale_ledger_id) vm ON vm.mx = v1.local_viettel_invoice_id
                         ) vi ON vi.sale_ledger_id = l.local_ledger_id"
            : '';
        $vi_cols = $has_vi ? 'vi.invoice_state AS st, vi.viettel_invoice_no AS no, vi.payload AS payload' : "NULL AS st, NULL AS no, NULL AS payload";
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT l.local_ledger_code AS code, par.local_ledger_code AS parent_code, {$vi_cols}
               FROM {$L} l
               LEFT JOIN {$L} par ON par.local_ledger_id = l.local_ledger_parent_id AND par.local_ledger_type = l.local_ledger_type
               {$vi_join}
              WHERE l.local_ledger_type = 10 AND (l.is_deleted = 0 OR l.is_deleted IS NULL)
                AND l.local_ledger_approver_status = 1
                AND l.created_at BETWEEN %s AND %s",
            $from,
            $to
        ), ARRAY_A) ?: [];
        foreach ($rows as $r) {
            $code = strtoupper(trim((string) $r['code']));
            if (trim((string) $r['parent_code']) !== '' && substr($code, -strlen($suffix)) === $suffix) {
                continue; // bill Z: không gửi thuế
            }
            $no = trim((string) $r['no']) !== '' ? $r['no'] : self::payload_invoice_no($r['payload']);
            $k = $classify($r['st'], $no);
            if ($k === 'skip') {
                continue;
            }
            $c['sale_total']++;
            if ($k !== 'ok') {
                $c['sale_' . $k]++;
            }
        }

        // ── Phiếu điều chỉnh giảm (hoàn hàng) — hàng đợi toàn mạng của tgs-viettel-invoice
        $Q = $wpdb->base_prefix . 'tgs_viettel_invoice_return_adjustments';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $Q)) === $Q) {
            $vi2 = $has_vi ? "LEFT JOIN {$V} vi ON vi.local_viettel_invoice_id = q.adjustment_invoice_record_id" : '';
            $st2 = $has_vi ? 'vi.invoice_state' : 'NULL';
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT q.status AS qs, q.adjustment_invoice_no AS no, {$st2} AS st,
                        s.local_ledger_code AS sale_code, sp.local_ledger_code AS sale_parent_code
                   FROM {$Q} q
                   LEFT JOIN {$L} s  ON s.local_ledger_id = q.sale_ledger_id
                   LEFT JOIN {$L} sp ON sp.local_ledger_id = s.local_ledger_parent_id AND sp.local_ledger_type = s.local_ledger_type
                   {$vi2}
                  WHERE q.blog_id = %d AND q.created_at BETWEEN %s AND %s",
                (int) $blog_id,
                $from,
                $to
            ), ARRAY_A) ?: [];
            foreach ($rows as $r) {
                $scode = strtoupper(trim((string) $r['sale_code']));
                if (trim((string) $r['sale_parent_code']) !== '' && substr($scode, -strlen($suffix)) === $suffix) {
                    continue; // điều chỉnh của bill Z
                }
                $st = strtolower(trim((string) $r['st']));
                $qs = strtolower(trim((string) $r['qs']));
                if ($st === '') { // chưa phát hành: suy từ trạng thái hàng đợi
                    $st = $qs === 'error' ? 'error' : ($qs === 'skipped' ? 'skipped' : ($qs === 'done' ? 'done' : 'pending'));
                }
                $k = $classify($st, $r['no']);
                if ($k === 'skip') {
                    continue;
                }
                $c['adj_total']++;
                if ($k !== 'ok') {
                    $c['adj_' . $k]++;
                }
            }
        }
        return $c;
    }

    public static function job_tax_unsent(WP_REST_Request $req)
    {
        $date = current_time('Y-m-d'); // CHỈ trong ngày
        $grace = (int) apply_filters('tgs_pos_cron_tax_grace_min', 15);
        $notify = (string) $req->get_param('notify') !== '0';
        $deadline = microtime(true) + 45;
        $shops = [];
        $bad = [];
        $partial = false;
        foreach (self::vat_shops() as $s) {
            if (microtime(true) > $deadline) {
                $partial = true;
                break;
            }
            $c = self::shop_tax_counts($s['blog_id'], $date, $grace);
            $row = $s + $c + [
                'failed' => $c['sale_failed'] + $c['adj_failed'],
                'unsent' => $c['sale_unsent'] + $c['adj_unsent'],
            ];
            $row['ok'] = ($row['failed'] + $row['unsent']) === 0;
            $shops[] = $row;
            if (!$row['ok']) {
                $bad[] = $row;
            }
        }

        // Gửi Zalo: tgs_audit_log gom theo NHÓM của từng shop (sự kiện 'cron_tax_unsent'), 1 nhóm 1 tin (dài thì tách).
        $zalo = ['sent' => 0, 'groups' => [], 'no_group' => []];
        if ($notify && $bad) {
            $zalo = (array) apply_filters('tgs_pos_cron_tax_unsent_notify', $zalo, $bad, [
                'date' => $date, 'scanned' => count($shops), 'grace_min' => $grace,
            ]);
        }

        $msg = 'Quét ' . count($shops) . ' shop áp dụng thuế: ' . (count($bad) ? count($bad) . ' shop còn chứng từ chưa xong' : 'tất cả đã gửi thuế xong')
            . ($bad ? ' · gửi Zalo ' . (int) ($zalo['sent'] ?? 0) . ' tin' : '')
            . (!empty($zalo['no_group']) ? ' · ' . count($zalo['no_group']) . ' shop chưa chọn nhóm nhận' : '')
            . ($partial ? ' · CHƯA quét hết (hết thời gian)' : '');
        return [
            'success' => true,
            'message' => $msg,
            'date' => $date,
            'bad_shops' => array_map(static function ($r) {
                return ['code' => $r['code'], 'name' => $r['name'], 'failed' => $r['failed'], 'unsent' => $r['unsent'], 'adj_failed' => $r['adj_failed'], 'adj_unsent' => $r['adj_unsent']];
            }, $bad),
            'ok_shops' => array_values(array_map(static function ($r) {
                return $r['code'];
            }, array_filter($shops, static function ($r) {
                return $r['ok'];
            }))),
            'zalo' => $zalo,
            'partial' => $partial,
        ];
    }

    /* ── vat-htsoft ──────────────────────────────────────────────────────── */

    /**
     * Phiếu của MỘT shop (đang switch_to_blog shop đó) cần đẩy VAT lên HTsoft:
     * đã có số hoá đơn điện tử + đã có mã HTsoft (không còn mã BT) + chưa ghi htsoft_vat.state = done.
     * Bỏ bill Z. Phiếu đang lỗi (state = error) vẫn nằm trong danh sách để thử lại.
     *
     * @return array<int,array{kind:string,id:int}>
     */
    private static function vat_htsoft_candidates($from, $to)
    {
        global $wpdb;
        $p = $wpdb->prefix;
        $L = $p . 'local_ledger';
        $V = $p . 'local_viettel_invoice';
        $out = [];
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $L)) !== $L) {
            return $out;
        }
        $suffix = self::z_suffix();
        $not_done = static function ($alias) {
            return "COALESCE(JSON_UNQUOTE(JSON_EXTRACT({$alias}.local_ledger_advance_meta, '$.htsoft_vat.state')), '') <> 'done'";
        };

        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $V)) === $V) {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT l.local_ledger_id AS id, l.local_ledger_code AS code, par.local_ledger_code AS parent_code,
                        vi.viettel_invoice_no AS no,
                        IF(vi.viettel_invoice_no IS NULL OR vi.viettel_invoice_no = '', vi.issue_response_payload, NULL) AS payload
                   FROM {$L} l
                   LEFT JOIN {$L} par ON par.local_ledger_id = l.local_ledger_parent_id AND par.local_ledger_type = l.local_ledger_type
                   INNER JOIN {$V} vi ON vi.local_viettel_invoice_id = (
                         SELECT MAX(v2.local_viettel_invoice_id) FROM {$V} v2
                          WHERE v2.sale_ledger_id = l.local_ledger_id AND (v2.is_deleted = 0 OR v2.is_deleted IS NULL))
                  WHERE l.local_ledger_type = 10 AND (l.is_deleted = 0 OR l.is_deleted IS NULL)
                    AND l.local_ledger_approver_status = 1
                    AND l.created_at BETWEEN %s AND %s
                    AND vi.invoice_state = 'done'
                    AND (COALESCE(JSON_UNQUOTE(JSON_EXTRACT(l.local_ledger_advance_meta, '$.htsoft.bhdcode')), '') <> '' OR l.local_ledger_code NOT REGEXP '^(BT|[A-Za-z0-9]+(B[T-Zt-z]|[C-Zc-z][A-Za-z])[0-9]+Z?$|[A-Za-z0-9]+[.]B[0-9]+$)')
                    AND " . $not_done('l') . "
                  ORDER BY l.local_ledger_id ASC",
                $from,
                $to
            ), ARRAY_A) ?: [];
            foreach ($rows as $r) {
                $code = strtoupper(trim((string) $r['code']));
                if (trim((string) $r['parent_code']) !== '' && substr($code, -strlen($suffix)) === $suffix) {
                    continue; // bill Z
                }
                $no = trim((string) $r['no']) !== '' ? $r['no'] : self::payload_invoice_no($r['payload']);
                if (trim((string) $no) === '') {
                    continue; // báo xong nhưng chưa có số -> chưa đẩy được
                }
                $out[] = ['kind' => 'sale', 'id' => (int) $r['id']];
            }
        }

        $Q = $wpdb->base_prefix . 'tgs_viettel_invoice_return_adjustments';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $Q)) === $Q) {
            $ids = $wpdb->get_col($wpdb->prepare(
                "SELECT DISTINCT r.local_ledger_id
                   FROM {$Q} q
                   INNER JOIN {$L} r ON r.local_ledger_id = q.return_ledger_id
                  WHERE q.blog_id = %d AND q.created_at BETWEEN %s AND %s
                    AND q.adjustment_invoice_no IS NOT NULL AND q.adjustment_invoice_no <> ''
                    AND (COALESCE(JSON_UNQUOTE(JSON_EXTRACT(r.local_ledger_advance_meta, '$.htsoft.bhtcode')), '') <> '' OR r.local_ledger_code NOT REGEXP '^(BT|[A-Za-z0-9]+(B[T-Zt-z]|[C-Zc-z][A-Za-z])[0-9]+Z?$|[A-Za-z0-9]+[.]B[0-9]+$)')
                    AND " . $not_done('r') . "
                  ORDER BY r.local_ledger_id ASC",
                get_current_blog_id(),
                $from,
                $to
            )) ?: [];
            foreach ($ids as $id) {
                $out[] = ['kind' => 'return', 'id' => (int) $id];
            }
        }
        return $out;
    }

    /**
     * Tham số: days (1–7, mặc định 1 = chỉ hôm nay), limit (số phiếu tối đa mỗi lần gọi, mặc định 60),
     * dry=1 (chỉ đếm, KHÔNG đẩy).
     */
    public static function job_vat_htsoft(WP_REST_Request $req)
    {
        if (!class_exists('TGS_POS_HTsoft_Invoice_Push')) {
            return ['success' => false, 'message' => 'Thiếu TGS_POS_HTsoft_Invoice_Push.'];
        }
        $days = max(1, min(7, (int) ($req->get_param('days') ?: 1)));
        $limit = max(1, min(300, (int) ($req->get_param('limit') ?: 60)));
        $dry = (string) $req->get_param('dry') === '1';
        $now = current_time('timestamp');
        $from = date('Y-m-d 00:00:00', $now - ($days - 1) * 86400);
        $to = date('Y-m-d H:i:s', $now);
        $deadline = microtime(true) + 40;

        $shops = [];
        $tot = ['found' => 0, 'pushed' => 0, 'error' => 0, 'skipped' => 0, 'left' => 0];
        $errs = [];
        foreach (self::vat_shops() as $s) {
            $row = ['code' => $s['code'], 'name' => $s['name'], 'found' => 0, 'pushed' => 0, 'error' => 0, 'skipped' => 0, 'left' => 0, 'note' => ''];
            $switched = false;
            if (get_current_blog_id() !== (int) $s['blog_id']) {
                switch_to_blog((int) $s['blog_id']);
                $switched = true;
            }
            try {
                if (!TGS_POS_HTsoft_Invoice_Push::vat_push_enabled()) {
                    $row['note'] = 'shop tắt đẩy VAT';
                } else {
                    $cands = self::vat_htsoft_candidates($from, $to);
                    $row['found'] = count($cands);
                    foreach ($cands as $c) {
                        $handled = $tot['pushed'] + $tot['error'] + $tot['skipped'];
                        if ($dry || $handled >= $limit || microtime(true) > $deadline) {
                            $row['left']++; // để lần gọi sau
                            continue;
                        }
                        $res = $c['kind'] === 'return'
                            ? TGS_POS_HTsoft_Invoice_Push::push_return_vat($c['id'])
                            : TGS_POS_HTsoft_Invoice_Push::push_invoice_vat($c['id']);
                        if (is_array($res) && !empty($res['ok'])) {
                            $row['pushed']++;
                            $tot['pushed']++;
                        } elseif ($res === null || !empty($res['skipped']) || !empty($res['book_closed'])) {
                            $row['skipped']++; // khoá sổ / chưa đủ điều kiện
                            $tot['skipped']++;
                        } else {
                            $row['error']++;
                            $tot['error']++;
                            if (count($errs) < 5) {
                                $errs[] = $s['code'] . ': ' . (string) ($res['error'] ?? 'lỗi');
                            }
                        }
                    }
                }
            } catch (\Throwable $e) {
                $row['note'] = 'lỗi: ' . $e->getMessage();
                $tot['error']++;
            }
            if ($switched) {
                restore_current_blog();
            }
            $tot['found'] += $row['found'];
            $tot['left'] += $row['left'];
            if ($row['found'] || $row['note'] !== '') {
                $shops[] = $row;
            }
        }

        if ($dry) {
            $msg = 'THỬ (không đẩy): ' . $tot['found'] . ' phiếu đã có số hoá đơn mà chưa đẩy VAT HTsoft';
        } elseif ($tot['found'] === 0) {
            $msg = 'Không có phiếu nào cần đẩy VAT HTsoft';
        } else {
            $msg = 'Đẩy VAT HTsoft: ' . $tot['pushed'] . '/' . $tot['found'] . ' phiếu xong'
                . ($tot['error'] ? ' · lỗi ' . $tot['error'] : '')
                . ($tot['skipped'] ? ' · bỏ qua ' . $tot['skipped'] : '')
                . ($tot['left'] ? ' · còn ' . $tot['left'] . ' để lần sau' : '');
        }
        return [
            // Có phiếu lỗi thì coi lần chạy là LỖI -> hiện đỏ trong app cron + tính vào báo lỗi liên tiếp.
            'success' => $tot['error'] === 0,
            'message' => $msg . ($errs ? ' — ' . implode('; ', $errs) : ''),
            'from' => $from,
            'totals' => $tot,
            'shops' => $shops,
        ];
    }

    /* ── vat-db ──────────────────────────────────────────────────────────── */

    const OPT_VATDB_STATE = 'tgs_pos_cron_vatdb_state'; // {pause_until:int, tried:{key:ts}, run:{…đợt đang chạy}}
    const VATDB_RUN_GAP = 1200;     // cách lần gọi trước > 20 phút = bắt đầu một ĐỢT mới (một khung giờ)
    const VATDB_PAUSE_SEC = 2700;   // nghỉ 45 phút khi DB VAT từ chối -> hết khung 30 phút hiện tại, khung sau chạy lại
    const VATDB_FAIL_STOP = 3;      // lỗi liên tiếp bằng này thì dừng

    /**
     * Phiếu của MỘT shop (đang switch_to_blog) trong ngày $date ĐÃ đẩy VAT HTsoft (htsoft_vat.state = done),
     * mã không còn BT, bỏ bill Z.  @return array<int,array{kind:string,id:int}>
     */
    private static function vat_db_candidates($date)
    {
        global $wpdb;
        $L = $wpdb->prefix . 'local_ledger';
        $out = [];
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $L)) !== $L) {
            return $out;
        }
        $from = $date . ' 00:00:00';
        $to = $date . ' 23:59:59';
        $suffix = self::z_suffix();
        $done = static function ($alias) {
            return "JSON_UNQUOTE(JSON_EXTRACT({$alias}.local_ledger_advance_meta, '$.htsoft_vat.state')) = 'done'";
        };

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT l.local_ledger_id AS id, l.local_ledger_code AS code, par.local_ledger_code AS parent_code
               FROM {$L} l
               LEFT JOIN {$L} par ON par.local_ledger_id = l.local_ledger_parent_id AND par.local_ledger_type = l.local_ledger_type
              WHERE l.local_ledger_type = 10 AND (l.is_deleted = 0 OR l.is_deleted IS NULL)
                AND l.local_ledger_approver_status = 1
                AND l.created_at BETWEEN %s AND %s
                AND (COALESCE(JSON_UNQUOTE(JSON_EXTRACT(l.local_ledger_advance_meta, '$.htsoft.bhdcode')), '') <> '' OR l.local_ledger_code NOT REGEXP '^(BT|[A-Za-z0-9]+(B[T-Zt-z]|[C-Zc-z][A-Za-z])[0-9]+Z?$|[A-Za-z0-9]+[.]B[0-9]+$)')
                AND " . $done('l') . "
              ORDER BY l.local_ledger_id ASC",
            $from,
            $to
        ), ARRAY_A) ?: [];
        foreach ($rows as $r) {
            $code = strtoupper(trim((string) $r['code']));
            if (trim((string) $r['parent_code']) !== '' && substr($code, -strlen($suffix)) === $suffix) {
                continue; // bill Z
            }
            $out[] = ['kind' => 'sale', 'id' => (int) $r['id']];
        }

        $Q = $wpdb->base_prefix . 'tgs_viettel_invoice_return_adjustments';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $Q)) === $Q) {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT DISTINCT r.local_ledger_id AS id, s.local_ledger_code AS sale_code, sp.local_ledger_code AS sale_parent_code
                   FROM {$Q} q
                   INNER JOIN {$L} r ON r.local_ledger_id = q.return_ledger_id
                   LEFT JOIN {$L} s  ON s.local_ledger_id = q.sale_ledger_id
                   LEFT JOIN {$L} sp ON sp.local_ledger_id = s.local_ledger_parent_id AND sp.local_ledger_type = s.local_ledger_type
                  WHERE q.blog_id = %d AND q.created_at BETWEEN %s AND %s
                    AND (COALESCE(JSON_UNQUOTE(JSON_EXTRACT(r.local_ledger_advance_meta, '$.htsoft.bhtcode')), '') <> '' OR r.local_ledger_code NOT REGEXP '^(BT|[A-Za-z0-9]+(B[T-Zt-z]|[C-Zc-z][A-Za-z])[0-9]+Z?$|[A-Za-z0-9]+[.]B[0-9]+$)')
                    AND " . $done('r') . "
                  ORDER BY r.local_ledger_id ASC",
                get_current_blog_id(),
                $from,
                $to
            ), ARRAY_A) ?: [];
            foreach ($rows as $r) {
                $scode = strtoupper(trim((string) $r['sale_code']));
                if (trim((string) $r['sale_parent_code']) !== '' && substr($scode, -strlen($suffix)) === $suffix) {
                    continue; // điều chỉnh của bill Z
                }
                $out[] = ['kind' => 'return', 'id' => (int) $r['id']];
            }
        }
        return $out;
    }

    /**
     * Tham số: date=Y-m-d (mặc định: 00:00–06:59 → HÔM QUA, còn lại → hôm nay), limit (mặc định 200 phiếu / lần gọi),
     * budget (giây làm việc mỗi lần gọi, mặc định 45), dry=1 (chỉ đếm), force=1 (bỏ qua trạng thái đang nghỉ).
     */
    public static function job_vat_db(WP_REST_Request $req)
    {
        if (!class_exists('TGS_POS_HTsoft_Invoice_Push') || !method_exists('TGS_POS_HTsoft_Invoice_Push', 'clone_invoice_to_vat')) {
            return ['success' => false, 'message' => 'Thiếu hàm clone_invoice_to_vat (tgs_pos).'];
        }
        if (!class_exists('TGS_BCTK_VatDb_Log')) {
            return ['success' => false, 'message' => 'Thiếu nhật ký DB VAT (plugin tgs-bc-tk chưa bật ở site này) — không biết phiếu nào đã đẩy.'];
        }
        if (class_exists('TGS_HTsoft_Config') && method_exists('TGS_HTsoft_Config', 'has_vat_db') && !TGS_HTsoft_Config::has_vat_db()) {
            return ['success' => false, 'message' => 'Chưa cấu hình DB VAT (db_vat).'];
        }

        $now = current_time('timestamp');
        $date = (string) $req->get_param('date');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            $date = (int) date('G', $now) < 7 ? date('Y-m-d', $now - 86400) : date('Y-m-d', $now);
        }
        $limit = max(1, min(1000, (int) ($req->get_param('limit') ?: 200)));
        $budget = max(5, min(100, (int) ($req->get_param('budget') ?: 45)));
        $dry = (string) $req->get_param('dry') === '1';
        $force = (string) $req->get_param('force') === '1';

        $state = get_site_option(self::OPT_VATDB_STATE, []);
        $state = is_array($state) ? $state : [];
        $tried = isset($state['tried']) && is_array($state['tried']) ? $state['tried'] : [];
        foreach ($tried as $k => $ts) { // phiếu đã thử mà chưa được: 45 phút sau (khung giờ kế) mới thử lại
            if ($now - (int) $ts > self::VATDB_PAUSE_SEC) {
                unset($tried[$k]);
            }
        }
        $pause_until = (int) ($state['pause_until'] ?? 0);
        // ĐỢT = chuỗi lần gọi liền nhau trong một khung giờ. Mỗi đợt báo Zalo người phụ trách: lúc BẮT ĐẦU
        // (cần đẩy bao nhiêu), lúc XONG / lúc phải DỪNG. Đợt trước hết khung mà chưa xong thì báo bù ở đầu đợt sau.
        $run = isset($state['run']) && is_array($state['run']) ? $state['run'] : [];
        $new_run = empty($run) || $now - (int) ($run['last'] ?? 0) > self::VATDB_RUN_GAP;
        if (!$dry && !$force && $pause_until > $now) {
            if (!$new_run) {
                $run['last'] = $now;
                $state['run'] = $run;
                update_site_option(self::OPT_VATDB_STATE, $state);
            }
            // success=false: để app cron đếm lỗi liên tiếp -> Zalo báo người phụ trách MỘT lần (đúng ngưỡng), không spam.
            return ['success' => false, 'paused' => true, 'date' => $date,
                'message' => 'Đang tạm nghỉ tới ' . date('H:i', $pause_until) . ' vì DB VAT vừa từ chối — đợi khung giờ sau.'];
        }

        // Lượt 1 (nhẹ, chỉ đọc BTsoft): gom phiếu ứng viên của mọi shop -> hỏi nhật ký DB VAT ĐÚNG các khoá đó
        // (70 shop ~2.500 phiếu/ngày: không nạp cả nhật ký vào bộ nhớ mỗi phút).
        $vat_shops = self::vat_shops();
        $plan = [];
        $keys = [];
        foreach ($vat_shops as $s) {
            $bid = (int) $s['blog_id'];
            $switched = false;
            if (get_current_blog_id() !== $bid) {
                switch_to_blog($bid);
                $switched = true;
            }
            try {
                $plan[$bid] = self::vat_db_candidates($date);
            } catch (\Throwable $e) {
                $plan[$bid] = [];
            }
            if ($switched) {
                restore_current_blog();
            }
            foreach ($plan[$bid] as $c) {
                $keys[] = TGS_BCTK_VatDb_Log::key($bid, $c['kind'], $c['id']);
            }
        }
        if (method_exists('TGS_BCTK_VatDb_Log', 'lookup')) {
            $t = strtotime($date);
            $log = TGS_BCTK_VatDb_Log::lookup($keys, [date('Y-m', strtotime('-1 month', $t)), date('Y-m', $t), date('Y-m', strtotime('+1 month', $t))]);
        } else {
            $log = TGS_BCTK_VatDb_Log::all(); // tgs-bc-tk bản cũ
        }
        $deadline = microtime(true) + $budget;
        $tot = ['need' => 0, 'pushed' => 0, 'error' => 0, 'skipped' => 0, 'left' => 0, 'waiting' => 0];
        $shops = [];
        $errs = [];
        $streak = 0;
        $tripped = false;

        foreach ($vat_shops as $s) {
            $bid = (int) $s['blog_id'];
            $row = ['code' => $s['code'], 'name' => $s['name'], 'need' => 0, 'pushed' => 0, 'error' => 0, 'skipped' => 0, 'left' => 0];
            if (empty($plan[$bid])) {
                continue;
            }
            $switched = false;
            if (get_current_blog_id() !== $bid) {
                switch_to_blog($bid);
                $switched = true;
            }
            try {
                foreach ($plan[$bid] as $c) {
                    $key = TGS_BCTK_VatDb_Log::key($bid, $c['kind'], $c['id']);
                    if (!empty($log[$key]['ok'])) {
                        continue; // đã vào DB VAT
                    }
                    $row['need']++;
                    if (isset($tried[$key]) && !$force) {
                        $tot['waiting']++; // vừa thử chưa được -> để khung giờ sau
                        continue;
                    }
                    $handled = $tot['pushed'] + $tot['error'] + $tot['skipped'];
                    if ($dry || $tripped || $handled >= $limit || microtime(true) > $deadline) {
                        $row['left']++;
                        continue;
                    }
                    $res = TGS_POS_HTsoft_Invoice_Push::clone_invoice_to_vat($c['id'], $c['kind'], false);
                    TGS_BCTK_VatDb_Log::record($bid, $c['kind'], $c['id'], $res);
                    if (is_array($res) && !empty($res['ok'])) {
                        $row['pushed']++;
                        $tot['pushed']++;
                        $streak = 0;
                        continue;
                    }
                    $tried[$key] = $now;
                    if ($res === null || !empty($res['skipped']) || !empty($res['book_closed'])) {
                        $row['skipped']++; // khoá sổ / chưa đủ điều kiện -> không phải DB VAT từ chối
                        $tot['skipped']++;
                        continue;
                    }
                    $row['error']++;
                    $tot['error']++;
                    $streak++;
                    if (count($errs) < 5) {
                        $errs[] = $s['code'] . ': ' . (string) ($res['error'] ?? 'lỗi');
                    }
                    if ($streak >= self::VATDB_FAIL_STOP) {
                        $tripped = true; // bên kia đang từ chối -> DỪNG, không cố đẩy
                    }
                }
            } catch (\Throwable $e) {
                $tot['error']++;
                $errs[] = $s['code'] . ': ' . $e->getMessage();
                $tripped = true;
            }
            if ($switched) {
                restore_current_blog();
            }
            $tot['need'] += $row['need'];
            $tot['left'] += $row['left'];
            if ($row['need']) {
                $shops[] = $row;
            }
        }

        $d = date('d/m', strtotime($date));
        if (!$dry) {
            $zalo = [];
            if ($new_run) {
                if ($run && empty($run['reported'])) {
                    $zalo[] = '⚠ DB VAT ngày ' . date('d/m', strtotime((string) $run['date'])) . ' — đợt lúc ' . date('H:i', (int) $run['start'])
                        . ' HẾT KHUNG GIỜ mà chưa xong: đã đẩy ' . (int) $run['pushed'] . ', còn ' . (int) $run['left'] . ' phiếu.';
                }
                $run = ['start' => $now, 'date' => $date, 'need0' => $tot['need'], 'pushed' => 0, 'error' => 0, 'skipped' => 0, 'left' => 0, 'reported' => false];
                if ($tot['need'] > 0) {
                    $zalo[] = '▶ DB VAT ngày ' . $d . ' — bắt đầu đợt ' . date('H:i', $now) . ': ' . $tot['need'] . ' phiếu đã đẩy VAT HTsoft cần đưa sang DB VAT'
                        . ($tot['waiting'] ? ' (' . $tot['waiting'] . ' phiếu vừa thử chưa được, chờ đợt sau)' : '') . '.';
                }
            }
            // Vừa hết thời gian nghỉ (lần trước phải DỪNG) mà còn việc: mở lại để khi xong / dừng lần nữa vẫn báo Zalo.
            if (!$new_run && !empty($run['tripped'])) {
                $run['tripped'] = false;
                if ($tot['need'] > 0) {
                    $run['reported'] = false;
                    $zalo[] = '▶ DB VAT ngày ' . $d . ' — chạy TIẾP lúc ' . date('H:i', $now) . ' sau khi nghỉ: còn ' . $tot['need'] . ' phiếu.';
                }
            }
            $run['last'] = $now;
            $run['pushed'] = (int) $run['pushed'] + $tot['pushed'];
            $run['error'] = (int) $run['error'] + $tot['error'];
            $run['skipped'] = (int) $run['skipped'] + $tot['skipped'];
            $run['left'] = $tot['left'];
            if (empty($run['reported']) && ($tripped || $tot['left'] === 0)) {
                $sum = 'đẩy được ' . (int) $run['pushed'] . '/' . (int) $run['need0'] . ' phiếu'
                    . ($run['error'] ? ' · lỗi ' . (int) $run['error'] : '')
                    . ($run['skipped'] ? ' · bỏ qua ' . (int) $run['skipped'] . ' (khoá sổ / chưa đủ điều kiện)' : '')
                    . ($tot['waiting'] ? ' · ' . $tot['waiting'] . ' phiếu chờ đợt sau thử lại' : '');
                if ($tripped) {
                    $zalo[] = '🛑 DB VAT ngày ' . $d . ' — DỪNG lúc ' . date('H:i', $now) . ' vì bên DB VAT từ chối liên tiếp: ' . $sum
                        . ' · còn ' . $tot['left'] . ' phiếu. Nghỉ tới ' . date('H:i', $now + self::VATDB_PAUSE_SEC) . ', đợt sau chạy lại.'
                        . ($errs ? "\nLỗi: " . implode('; ', array_slice($errs, 0, 3)) : '');
                } elseif ((int) $run['need0'] === 0) {
                    $zalo[] = '✅ DB VAT ngày ' . $d . ' — đợt ' . date('H:i', $now) . ': không còn phiếu nào cần đẩy (đã đủ).';
                } else {
                    $zalo[] = (($run['error'] || $tot['waiting']) ? '⚠' : '✅') . ' DB VAT ngày ' . $d . ' — XONG đợt lúc ' . date('H:i', $now) . ': ' . $sum . '.'
                        . ($errs ? "\nLỗi: " . implode('; ', array_slice($errs, 0, 3)) : '');
                }
                $run['reported'] = true;
                $run['tripped'] = $tripped;
            }
            update_site_option(self::OPT_VATDB_STATE, [
                'pause_until' => $tripped ? $now + self::VATDB_PAUSE_SEC : 0,
                'tried' => $tried,
                'run' => $run,
            ]);
            foreach ($zalo as $z) {
                apply_filters('tgs_pos_cron_alert_send', null, $z); // tgs_audit_log gửi cho người phụ trách
            }
        }

        if ($dry) {
            $msg = 'THỬ (không đẩy) ngày ' . $d . ': ' . $tot['need'] . ' phiếu đã đẩy VAT HTsoft mà chưa vào DB VAT';
        } elseif ($tot['need'] === 0) {
            $msg = 'Ngày ' . $d . ': không còn phiếu nào cần đẩy DB VAT';
        } else {
            $msg = 'DB VAT ngày ' . $d . ': đẩy ' . $tot['pushed'] . ' phiếu'
                . ($tot['left'] ? ' · còn ' . $tot['left'] . ' (lần gọi sau làm tiếp)' : '')
                . ($tot['waiting'] ? ' · ' . $tot['waiting'] . ' phiếu chờ khung giờ sau thử lại' : '')
                . ($tot['skipped'] ? ' · bỏ qua ' . $tot['skipped'] : '')
                . ($tot['error'] ? ' · lỗi ' . $tot['error'] : '')
                . ($tripped ? ' · DỪNG, nghỉ tới ' . date('H:i', $now + self::VATDB_PAUSE_SEC) : '');
        }
        return [
            'success' => !$tripped,                 // chỉ khi phải DỪNG mới tính lần chạy là LỖI
            'done' => !$dry && $tot['left'] === 0 && !$tripped,
            'message' => $msg . ($errs ? ' — ' . implode('; ', array_slice($errs, 0, 5)) : ''),
            'date' => $date,
            'totals' => $tot,
            'shops' => $shops,
        ];
    }

    /* ── Trang thông tin cho super admin: khoá + địa chỉ dán vào app cron ── */
    public static function ajax_info()
    {
        if (!is_super_admin()) {
            wp_die('Chỉ super admin.', '', ['response' => 403]);
        }
        // Trang lộ khoá bí mật → LẦN NÀO vào cũng hỏi mật khẩu (không nhớ phiên; tải lại trang là hỏi lại).
        nocache_headers();
        $pw = isset($_POST['pw']) ? (string) wp_unslash($_POST['pw']) : '';
        if (!hash_equals(self::INFO_PASSWORD, $pw)) {
            header('Content-Type: text/html; charset=utf-8');
            echo '<!doctype html><meta charset="utf-8"><title>TGS Cron</title>
<style>body{font:14px/1.6 system-ui,sans-serif;max-width:360px;margin:80px auto;padding:0 16px;color:#0f172a}
input{width:100%;box-sizing:border-box;padding:9px 10px;border:1px solid #cbd5e1;border-radius:8px;font-size:14px;margin:8px 0}
button{padding:9px 16px;border:0;border-radius:8px;background:#2563eb;color:#fff;font-weight:600;cursor:pointer}.err{color:#b91c1c}</style>
<h2>TGS Cron — khoá &amp; địa chỉ</h2>
<form method="post" autocomplete="off"><label>Nhập mật khẩu để xem</label>
<input type="password" name="pw" autofocus autocomplete="new-password">'
                . ($pw !== '' ? '<div class="err">Mật khẩu chưa đúng.</div>' : '')
                . '<button type="submit">Vào xem</button></form>';
            exit;
        }
        if (self::key() === '' || !empty($_POST['reset'])) {
            if (!empty($_POST['reset'])) {
                check_admin_referer('tgs_pos_cron_reset');
            }
            update_site_option(self::OPT_KEY, wp_generate_password(40, false, false));
        }
        $key = self::key();
        $base = rest_url(self::NS . '/cron/');
        // Bảng TỰ liệt kê mọi việc đang đăng ký (trừ 'alert' — nó là địa chỉ báo lỗi, hiện riêng bên dưới)
        $info = self::job_info();
        $names = array_diff(array_keys(self::jobs()), ['alert']);
        usort($names, static function ($a, $b) use ($info) {
            return (isset($info[$a]) ? 0 : 1) - (isset($info[$b]) ? 0 : 1) ?: strcmp($a, $b);
        });
        $rows = '';
        foreach ($names as $n) {
            $rows .= '<tr><td>' . esc_html($info[$n]['label'] ?? $n) . '</td><td><code>' . esc_html($base . $n) . '</code></td><td>'
                . esc_html($info[$n]['schedule'] ?? '—') . '</td></tr>';
        }
        $reset = '<form method="post" style="margin:10px 0" onsubmit="return confirm(\'Đổi khoá? Mọi việc trong app cron phải dán lại khoá mới.\')">'
            . '<input type="hidden" name="pw" value="' . esc_attr($pw) . '"><input type="hidden" name="reset" value="1">'
            . wp_nonce_field('tgs_pos_cron_reset', '_wpnonce', false, false)
            . '<button type="submit" style="background:none;border:0;padding:0;color:#2563eb;text-decoration:underline;cursor:pointer;font:inherit">Đổi khoá mới</button></form>';
        header('Content-Type: text/html; charset=utf-8');
        echo '<!doctype html><meta charset="utf-8"><title>TGS Cron — khoá & địa chỉ</title>
<style>body{font:14px/1.6 system-ui,sans-serif;max-width:860px;margin:30px auto;padding:0 16px;color:#0f172a}
code,pre{background:#0f172a;color:#e2e8f0;padding:8px 12px;border-radius:8px;display:block;word-break:break-all;user-select:all;white-space:pre-wrap}
h2{margin-top:26px;font-size:16px}table{border-collapse:collapse;width:100%}td,th{border:1px solid #e2e8f0;padding:8px;text-align:left;vertical-align:top}.muted{color:#64748b}</style>
<h1>TGS Cron — khoá &amp; địa chỉ</h1>
<p class="muted">Dán vào app cron (dientuchinhhang.com/public/cron → + Thêm việc). Trang này chỉ super admin xem được, mỗi lần vào đều hỏi mật khẩu.</p>
<h2>Khoá bí mật (ô "Khoá bí mật" của từng việc)</h2><code>' . esc_html($key) . '</code>
' . $reset . '
<h2>Địa chỉ các việc</h2><table><tr><th>Việc</th><th>Địa chỉ (POST)</th><th>Lịch gợi ý</th></tr>' . $rows . '</table>
<h2>Địa chỉ báo lỗi (app cron → Cài đặt → "Địa chỉ báo lỗi")</h2><code>' . esc_html($base . 'alert?key=' . $key) . '</code>
<p class="muted">Việc nào trong app cron lỗi liên tiếp đủ số lần thì Zalo báo về người phụ trách.</p>';
        exit;
    }
}

TGS_POS_Cron_Api::init();
