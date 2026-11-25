<?php
/**
 * Đẩy chính sách tích điểm của từng cửa hàng sang kế toán (NT-BH-020 bước 1, thiết kế tgs_pos_react/docs/module-pos/70-TICH-DIEM.md
 * D-TD-4). Sổ điểm ở module `loyalty` của kế toán; chính sách vẫn khai ở plugin tgs_loyalty_points. Website là nguồn: lấy
 * LoyaltyProgram của site (chính đường REST `tgs-loyalty/v1/pos-program` máy bán vẫn đọc) rồi gửi
 * `POST /api/v1/m/loyalty/program` qua Cổng kế toán (khoá API). Kế toán giữ mọi phiên bản; cùng phiên bản thì không đổi gì.
 *
 * Khi nào đẩy: mỗi giờ (mọi site đã bật POS React và đã nối chi nhánh), và ~15 giây sau khi lưu / xoá / nhân bản chính sách hoặc
 * lưu cài đặt tích điểm ở site đó. Không chặn màn quản trị khi kế toán không trả lời — lần chạy sau đẩy lại.
 * TỪ 25/11/2026 (S-CD-5): mặc định THÔI đẩy, shop POS React khoá màn khai — xem push_enabled() / admin_locked().
 */

if (!defined('ABSPATH')) {
    exit;
}

class TGS_POS_Loyalty_Push
{
    const HOOK = 'tgs_pos_loyalty_push';
    const HOOK_ONE = 'tgs_pos_loyalty_push_blog';
    const PATH = '/api/v1/m/loyalty/program';

    /**
     * [2026-11-25 Võ Hoàng] S-CD-5 (kế hoạch docs123/docs/module-pos/80, chốt Q-CD-1 "cắt ngay"): chính sách tích điểm chuyển hẳn sang
     * phần mềm kế toán — website THÔI đẩy (filter `tgs_pos_loyalty_push_enabled` = true để bật lại khi cần), và shop đã bật POS React
     * KHOÁ màn khai tích điểm trên website (chỉ xem): sổ điểm của shop đó ở kế toán, sửa ở website sẽ lệch. Shop POS cũ không đổi.
     */
    const LOCKED_ACTIONS = ['policy_save', 'policy_delete', 'policy_clone', 'settings_save', 'member_adjust'];

    public static function push_enabled()
    {
        return (bool) apply_filters('tgs_pos_loyalty_push_enabled', false);
    }

    /** Shop đang xem đã bật POS React → màn khai tích điểm website chỉ xem. */
    public static function admin_locked($locked = false)
    {
        return $locked || (class_exists('TGS_POS_React_Shell') && TGS_POS_React_Shell::is_react());
    }

    public static function block_write()
    {
        if (self::admin_locked()) {
            wp_send_json_error(['message' => 'Shop đã chạy POS React: chính sách tích điểm, cài đặt và điều chỉnh điểm nay làm ở phần mềm kế toán. Màn tích điểm trên website chỉ còn để xem.'], 409);
        }
    }

    public static function init()
    {
        add_filter('tgs_loyalty_admin_locked', [__CLASS__, 'admin_locked']);
        foreach (self::LOCKED_ACTIONS as $a) {
            add_action('wp_ajax_tgs_loyalty_' . $a, [__CLASS__, 'block_write'], 0);
        }
        if (self::push_enabled()) {
            add_action(self::HOOK, [__CLASS__, 'push_all']);
            add_action(self::HOOK_ONE, [__CLASS__, 'push_blog']);
            add_action('init', [__CLASS__, 'schedule']);
            // Lưu chính sách / cài đặt ở tgs_loyalty_points (admin-ajax): đẩy lại site này ngay sau đó (chạy nền, không chặn màn).
            foreach (['policy_save', 'policy_delete', 'policy_clone', 'settings_save'] as $a) {
                add_action('wp_ajax_tgs_loyalty_' . $a, [__CLASS__, 'soon'], 1);
            }
        } else {
            add_action('init', [__CLASS__, 'unschedule']);
        }
        // Số dư điểm cũ (NT-BH-020 bước 3): nạp một lần khi cửa hàng đầu tiên bật máy bán React; chạy tay:
        // wp tgs-pos loyalty-opening --url=<site có bật plugin tích điểm> [--as-of=YYYY-MM-DD] [--days=730 | --days=0] [--force]
        add_action(self::HOOK_OPENING, [__CLASS__, 'push_opening']);
        $engine = class_exists('TGS_POS_React_Shell') ? TGS_POS_React_Shell::OPTION : 'tgs_pos_engine';
        add_action('add_option_' . $engine, [__CLASS__, 'opening_soon'], 10, 2);
        add_action('update_option_' . $engine, [__CLASS__, 'opening_soon'], 10, 2);
        if (defined('WP_CLI') && WP_CLI) {
            // Đẩy tay chính sách của một site sang kế toán (đã cắt đẩy tự động — dùng khi shop mới bật React trước khi kế toán có màn khai).
            WP_CLI::add_command('tgs-pos loyalty-push', static function ($args, $assoc) {
                WP_CLI::line(wp_json_encode(self::push_blog(get_current_blog_id()), JSON_UNESCAPED_UNICODE));
            });
            WP_CLI::add_command('tgs-pos loyalty-opening', static function ($args, $assoc) {
                $days = isset($assoc['days']) && is_numeric($assoc['days']) ? (int) $assoc['days'] : null;
                $r = self::push_opening($assoc['as-of'] ?? '', !empty($assoc['force']), $days);
                WP_CLI::line(wp_json_encode($r, JSON_UNESCAPED_UNICODE));
            });
        }
    }

    const HOOK_OPENING = 'tgs_pos_loyalty_opening';
    const OPENING_OPTION = 'tgs_pos_loyalty_opening';
    const OPENING_PATH = '/api/v1/m/loyalty/opening';

    /** Site vừa bật React (tgs_pos_engine = react) mà toàn mạng chưa nạp số dư cũ → nạp nền sau 30 giây. */
    public static function opening_soon($a = null, $b = null)
    {
        $value = is_string($b) ? $b : (is_string($a) ? $a : '');
        if ($value !== 'react' || get_site_option(self::OPENING_OPTION)) {
            return;
        }
        if (!wp_next_scheduled(self::HOOK_OPENING)) {
            wp_schedule_single_event(time() + 30, self::HOOK_OPENING);
        }
    }

    /**
     * Nạp số dư điểm cũ (ví điểm toàn mạng `{base_prefix}wallet` của tgs_loyalty_points) sang sổ điểm kế toán — một lần
     * (ghi site option; kế toán cũng tự bỏ qua khách đã nạp). Mã khách = tên đăng nhập WP (SĐT 10 số, cách tgs_shop_management tạo
     * khách); người dùng không phải SĐT bỏ qua. Ngày chốt mặc định hôm nay (giờ Việt Nam). Hạn lô tính từ ngày chốt: truyền
     * `$days` (WP-CLI `--days=730`, 0 = không hạn) hoặc mặc định theo chính sách tích hiện hành (opening_days). Gửi từng 1.000 khách.
     * @return array{ok:bool, message:string, created?:int, skipped?:int, errors?:int, ignored?:int}
     */
    public static function push_opening($as_of = '', $force = false, $days = null)
    {
        if (!$force && get_site_option(self::OPENING_OPTION)) {
            return ['ok' => true, 'message' => 'Đã nạp số dư cũ trước đó: ' . wp_json_encode(get_site_option(self::OPENING_OPTION))];
        }
        if (!class_exists('TGS_Acc_Api_Client')) {
            return ['ok' => false, 'message' => 'Chưa bật Cổng kế toán (tgs_accounting_bridge)'];
        }
        global $wpdb;
        $W = $wpdb->base_prefix . 'wallet';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $W)) !== $W) {
            return ['ok' => false, 'message' => 'Chưa có ví điểm (bảng ' . $W . ')'];
        }
        $as_of = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $as_of) ? $as_of : wp_date('Y-m-d', null, new DateTimeZone('Asia/Ho_Chi_Minh'));
        $rows = $wpdb->get_results("SELECT u.user_login AS code, w.balance, w.total_earned FROM {$W} w JOIN {$wpdb->users} u ON u.ID = w.user_id
                                     WHERE (w.balance > 0 OR w.total_earned > 0)");
        $list = [];
        $ignored = 0;
        foreach ((array) $rows as $r) {
            $code = preg_replace('/\D/', '', (string) $r->code);
            if (!preg_match('/^0\d{9}$/', $code)) { $ignored++; continue; }
            $balance = max(0, (float) $r->balance);
            $list[] = ['customerCode' => $code, 'totalEarned' => max($balance, (float) $r->total_earned), 'balance' => $balance];
        }
        $days = $days === null ? self::opening_days() : max(0, min(3650, (int) $days));
        $client = new TGS_Acc_Api_Client();
        $sum = ['created' => 0, 'skipped' => 0, 'errors' => 0];
        foreach (array_chunk($list, 1000) as $chunk) {
            $res = $client->post_json(self::OPENING_PATH, ['asOf' => $as_of, 'expiresInDays' => $days, 'rows' => $chunk]);
            if (is_wp_error($res)) {
                error_log('[TGS POS] Nạp số dư điểm cũ lỗi: ' . $res->get_error_message());
                return ['ok' => false, 'message' => $res->get_error_message()] + $sum + ['ignored' => $ignored];
            }
            $sum['created'] += (int) ($res['created'] ?? 0);
            $sum['skipped'] += (int) ($res['skipped'] ?? 0);
            $sum['errors'] += count((array) ($res['errors'] ?? []));
        }
        update_site_option(self::OPENING_OPTION, ['asOf' => $as_of, 'days' => $days, 'at' => time()] + $sum + ['ignored' => $ignored]);
        $han = $days > 0 ? "hạn {$days} ngày" : 'không hạn';
        return ['ok' => true, 'message' => "Đã nạp số dư cũ ngày {$as_of} ({$han}): " . count($list) . ' khách', 'days' => $days] + $sum + ['ignored' => $ignored];
    }

    /**
     * Hạn số dư cũ theo chính sách tích (loại 1–4, `rules.point_expiry_days`) của các cửa hàng đã bật máy bán React — cùng luật kế
     * toán tính hạn lô khi tích (expiryDaysOf): có chính sách tích không hạn (0) thì số dư cũ cũng không hạn; không thì lấy số ngày dài
     * nhất. Chưa đọc được chính sách nào → 365 ngày.
     */
    public static function opening_days()
    {
        $ids = is_multisite() ? TGS_POS_Site::sites(['fields' => 'ids', 'number' => 0]) : [get_current_blog_id()];
        $days = 0;
        $seen = false;
        foreach ($ids as $id) {
            if (class_exists('TGS_POS_React_Shell') && !TGS_POS_React_Shell::is_react((int) $id)) {
                continue;
            }
            $program = self::program_of((int) $id);
            if (is_wp_error($program)) {
                continue;
            }
            foreach ((array) ($program['policies'] ?? []) as $p) {
                if (!in_array((int) ($p['type'] ?? 0), [1, 2, 3, 4], true)) {
                    continue;
                }
                $rules = (array) ($p['rules'] ?? []);
                $v = (int) ($rules['point_expiry_days'] ?? 0);
                if ($v <= 0) {
                    return 0;
                }
                $seen = true;
                $days = max($days, $v);
            }
        }
        return $seen ? min(3650, $days) : 365;
    }

    /** Đã cắt đẩy: bỏ lịch chạy hằng giờ còn sót. */
    public static function unschedule()
    {
        if (wp_next_scheduled(self::HOOK)) {
            wp_clear_scheduled_hook(self::HOOK);
        }
    }

    public static function schedule()
    {
        if (!wp_next_scheduled(self::HOOK)) {
            wp_schedule_event(time() + 300, 'hourly', self::HOOK);
        }
    }

    public static function soon()
    {
        $blog_id = get_current_blog_id();
        if (!wp_next_scheduled(self::HOOK_ONE, [$blog_id])) {
            wp_schedule_single_event(time() + 15, self::HOOK_ONE, [$blog_id]);
        }
    }

    /** Mọi site đã bật POS React. @return array<int, array{blog_id:int, ok:bool, message:string}> */
    public static function push_all()
    {
        $out = [];
        $ids = is_multisite() ? TGS_POS_Site::sites(['fields' => 'ids', 'number' => 0]) : [get_current_blog_id()];
        foreach ($ids as $id) {
            if (class_exists('TGS_POS_React_Shell') && !TGS_POS_React_Shell::is_react((int) $id)) {
                continue;
            }
            $out[] = ['blog_id' => (int) $id] + self::push_blog((int) $id);
        }
        return $out;
    }

    /** @return array{ok:bool, message:string} */
    public static function push_blog($blog_id)
    {
        $blog_id = (int) $blog_id;
        if (!class_exists('TGS_Acc_Api_Client') || !class_exists('TGS_Acc_Source')) {
            return ['ok' => false, 'message' => 'Chưa bật Cổng kế toán (tgs_accounting_bridge)'];
        }
        $branch = TGS_Acc_Source::branch_of_blog($blog_id);
        if ($branch === '') {
            return ['ok' => false, 'message' => "Site {$blog_id} chưa nối chi nhánh kế toán"];
        }
        $program = self::program_of($blog_id);
        if (is_wp_error($program)) {
            return ['ok' => false, 'message' => $program->get_error_message()];
        }
        $res = (new TGS_Acc_Api_Client())->post_json(self::PATH, ['branchCode' => $branch, 'storeId' => $blog_id, 'program' => $program]);
        if (is_wp_error($res)) {
            error_log("[TGS POS] Đẩy chính sách tích điểm site {$blog_id} ({$branch}) lỗi: " . $res->get_error_message());
            return ['ok' => false, 'message' => $res->get_error_message()];
        }
        return ['ok' => true, 'message' => !empty($res['changed']) ? "Đã đẩy phiên bản {$program['version']}" : "Kế toán đã có phiên bản {$program['version']}"];
    }

    /**
     * LoyaltyProgram của site qua đường REST của tgs_loyalty_points (nội bộ, không qua mạng). Đường đó cho vào khi có chữ ký HMAC
     * bằng TGS_POS_SSO_SECRET hoặc người đăng nhập; chạy nền không có người đăng nhập nên ký bằng khoá chung. @return array|WP_Error
     */
    public static function program_of($blog_id)
    {
        if (!class_exists('TGS_Loyalty_React_API')) {
            return new WP_Error('tgs_loyalty_missing', 'Chưa bật plugin tích điểm (tgs_loyalty_points)');
        }
        $secret = defined('TGS_POS_SSO_SECRET') ? (string) TGS_POS_SSO_SECRET : '';
        if ($secret === '') {
            // Chưa khai khoá chung (máy thử): đường REST chỉ cho người đăng nhập → dựng thẳng bằng hàm của plugin (chỉ đọc, cùng nội dung).
            return self::build_direct((int) $blog_id);
        }
        $req = new WP_REST_Request('GET', '/tgs-loyalty/v1/pos-program');
        $req->set_param('blog_id', (int) $blog_id);
        if ($secret !== '') {
            $ts = (string) time();
            $req->set_header('x-tgs-timestamp', $ts);
            $req->set_header('x-tgs-signature', hash_hmac('sha256', $ts, $secret));
        }
        $res = rest_do_request($req);
        if ($res->is_error() || $res->get_status() >= 300) {
            $err = $res->as_error();
            return new WP_Error('tgs_loyalty_program', 'Không đọc được chính sách tích điểm site ' . $blog_id . ': ' . ($err ? $err->get_error_message() : 'HTTP ' . $res->get_status()));
        }
        $data = $res->get_data();
        return is_array($data) && !empty($data['version']) ? $data : new WP_Error('tgs_loyalty_program', 'Chính sách tích điểm site ' . $blog_id . ' rỗng');
    }

    /** Dựng LoyaltyProgram bằng chính hàm của tgs_loyalty_points (TGS_Loyalty_React_API::build_program, theo site). @return array|WP_Error */
    private static function build_direct($blog_id)
    {
        if (!method_exists('TGS_Loyalty_React_API', 'build_program')) {
            return new WP_Error('tgs_loyalty_program', 'Plugin tích điểm không có hàm dựng chính sách — khai TGS_POS_SSO_SECRET để đọc qua REST');
        }
        $m = new ReflectionMethod('TGS_Loyalty_React_API', 'build_program');
        $m->setAccessible(true);
        $switched = is_multisite() && $blog_id !== get_current_blog_id();
        if ($switched) {
            TGS_POS_Site::switch_to($blog_id);
        }
        try {
            $data = $m->invoke(null, $blog_id);
        } finally {
            if ($switched) {
                TGS_POS_Site::restore();
            }
        }
        return is_array($data) && !empty($data['version']) ? $data : new WP_Error('tgs_loyalty_program', 'Chính sách tích điểm site ' . $blog_id . ' rỗng');
    }
}

TGS_POS_Loyalty_Push::init();
