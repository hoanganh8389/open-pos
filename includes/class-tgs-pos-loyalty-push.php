<?php
/**
 * Đẩy chính sách tích điểm của từng cửa hàng sang kế toán (NT-BH-020 bước 1, thiết kế tgs_pos_react/docs/module-pos/70-TICH-DIEM.md
 * D-TD-4). Sổ điểm ở module `loyalty` của kế toán; chính sách vẫn khai ở plugin tgs_loyalty_points. Website là nguồn: lấy
 * LoyaltyProgram của site (chính đường REST `tgs-loyalty/v1/pos-program` máy bán vẫn đọc) rồi gửi
 * `POST /api/v1/m/loyalty/program` qua Cổng kế toán (khoá API). Kế toán giữ mọi phiên bản; cùng phiên bản thì không đổi gì.
 *
 * Khi nào đẩy: mỗi giờ (mọi site đã bật POS React và đã nối chi nhánh), và ~15 giây sau khi lưu / xoá / nhân bản chính sách hoặc
 * lưu cài đặt tích điểm ở site đó. Không chặn màn quản trị khi kế toán không trả lời — lần chạy sau đẩy lại.
 */

if (!defined('ABSPATH')) {
    exit;
}

class TGS_POS_Loyalty_Push
{
    const HOOK = 'tgs_pos_loyalty_push';
    const HOOK_ONE = 'tgs_pos_loyalty_push_blog';
    const PATH = '/api/v1/m/loyalty/program';

    public static function init()
    {
        add_action(self::HOOK, [__CLASS__, 'push_all']);
        add_action(self::HOOK_ONE, [__CLASS__, 'push_blog']);
        add_action('init', [__CLASS__, 'schedule']);
        // Lưu chính sách / cài đặt ở tgs_loyalty_points (admin-ajax): đẩy lại site này ngay sau đó (chạy nền, không chặn màn).
        foreach (['policy_save', 'policy_delete', 'policy_clone', 'settings_save'] as $a) {
            add_action('wp_ajax_tgs_loyalty_' . $a, [__CLASS__, 'soon'], 1);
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
        $ids = is_multisite() ? get_sites(['fields' => 'ids', 'number' => 0]) : [get_current_blog_id()];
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
            switch_to_blog($blog_id);
        }
        try {
            $data = $m->invoke(null, $blog_id);
        } finally {
            if ($switched) {
                restore_current_blog();
            }
        }
        return is_array($data) && !empty($data['version']) ? $data : new WP_Error('tgs_loyalty_program', 'Chính sách tích điểm site ' . $blog_id . ' rỗng');
    }
}

TGS_POS_Loyalty_Push::init();
