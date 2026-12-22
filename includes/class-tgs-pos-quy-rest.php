<?php
// [2026-11-25 Võ Hoàng] React hoá hai màn quỹ của POS: Quản lý quỹ (sổ quỹ két) và Phiếu chuyển tiền (đóng góp)
/**
 * REST cho màn React thay trang cũ pos-cash-fund.php, pos-money-transfer-list.php, pos-money-transfer.php:
 *
 *   GET    /wp-json/tgs-pos/v1/cash-fund?from=&to=            Toàn bộ số liệu sổ quỹ (TGS_POS_Cash_Fund_Service::get_state — như AJAX tgs_pos_cash_fund_state)
 *   POST   /wp-json/tgs-pos/v1/cash-fund/entries              Ghi sổ tay (TGS_POS_Ajax_Cash_Fund::entry_input → Service::add_entry — như AJAX tgs_pos_cash_fund_add_entry)
 *   DELETE /wp-json/tgs-pos/v1/cash-fund/entries/{id}?from=&to= Xoá mềm (Service::delete_entry — như AJAX tgs_pos_cash_fund_delete_entry)
 *   POST   /wp-json/tgs-pos/v1/cash-fund/settings             Ngày mở sổ + mốc nhắc (TGS_POS_Ajax_Cash_Fund::apply_settings — như AJAX tgs_pos_cash_fund_save_settings)
 *   GET    /wp-json/tgs-pos/v1/cash-transfers                 Phiếu chuyển tiền của chi nhánh (TGS_POS_Cash_Transfer_Service::list_transfers — như trang danh sách)
 *   GET    /wp-json/tgs-pos/v1/cash-transfers/form?edit_ct_id= Mặc định + danh mục kế toán cho form (Service::bootstrap / get_editable_transfer — như trang tạo / sửa)
 *   POST   /wp-json/tgs-pos/v1/cash-transfers                 Lập phiếu (TGS_POS_Ajax_Cash_Transfer::payload → Service::save_transfer — như AJAX tgs_pos_ct_save)
 *   POST   /wp-json/tgs-pos/v1/cash-transfers/{id}            Sửa phiếu (Service::update_transfer — như AJAX tgs_pos_ct_update)
 *
 * Ghi chứng từ: KHÔNG viết lại — gọi đúng lõi mà AJAX cũ gọi (cùng kiểm, cùng bảng wp_global_cash_transfer / sổ quỹ, cầu nối kế toán
 * đọc bảng như cũ). AJAX cũ giữ nguyên và dùng chung hàm dựng dữ liệu vào (entry_input / apply_settings / payload).
 *
 * Quyền: như AJAX cũ — chỉ cần đăng nhập (AJAX cũ chỉ là wp_ajax_ + nonce; cố ý KHÔNG kiểm quyền vì tài khoản shop trên site con nhiều
 * khi không phải "thành viên" theo WP — xem TGS_POS_Ajax_Cash_Fund::guard). REST: cookie đăng nhập + nonce `wp_rest`. Sổ quỹ đang tắt
 * (tgs_pos_cash_fund_enabled) thì chặn 403 như AJAX cũ. Thiếu lớp dịch vụ thì 503, không lỗi PHP.
 */

if (!defined('ABSPATH')) {
    exit;
}

final class TGS_POS_Quy_Rest
{
    const NS = 'tgs-pos/v1';

    public static function init()
    {
        add_action('rest_api_init', [__CLASS__, 'routes']);
    }

    public static function routes()
    {
        $date = ['type' => 'string', 'sanitize_callback' => 'sanitize_text_field'];
        $range = ['from' => $date, 'to' => $date];

        register_rest_route(self::NS, '/cash-fund', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'fund_state'],
            'permission_callback' => [__CLASS__, 'can_use'],
            'args' => $range,
        ]);
        register_rest_route(self::NS, '/cash-fund/entries', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'fund_add_entry'],
            'permission_callback' => [__CLASS__, 'can_use'],
        ]);
        register_rest_route(self::NS, '/cash-fund/entries/(?P<id>\d+)', [
            'methods' => 'DELETE',
            'callback' => [__CLASS__, 'fund_delete_entry'],
            'permission_callback' => [__CLASS__, 'can_use'],
            'args' => $range,
        ]);
        register_rest_route(self::NS, '/cash-fund/settings', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'fund_save_settings'],
            'permission_callback' => [__CLASS__, 'can_use'],
        ]);

        register_rest_route(self::NS, '/cash-transfers', [
            [
                'methods' => 'GET',
                'callback' => [__CLASS__, 'transfer_list'],
                'permission_callback' => [__CLASS__, 'can_use'],
            ],
            [
                'methods' => 'POST',
                'callback' => [__CLASS__, 'transfer_save'],
                'permission_callback' => [__CLASS__, 'can_use'],
            ],
        ]);
        register_rest_route(self::NS, '/cash-transfers/form', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'transfer_form'],
            'permission_callback' => [__CLASS__, 'can_use'],
            'args' => ['edit_ct_id' => ['type' => 'integer', 'sanitize_callback' => 'absint']],
        ]);
        register_rest_route(self::NS, '/cash-transfers/(?P<id>\d+)', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'transfer_update'],
            'permission_callback' => [__CLASS__, 'can_use'],
        ]);
    }

    /** Như AJAX cũ: đăng nhập là đủ (xem chú thích đầu tệp). */
    public static function can_use()
    {
        if (!is_user_logged_in()) {
            return new WP_Error('rest_forbidden', 'Vui lòng đăng nhập trước.', ['status' => 401]);
        }
        if (class_exists('TGS_POS_Rest_Guard') && ($denied = TGS_POS_Rest_Guard::site_denied())) {
            return $denied;
        }
        return true;
    }

    private static function err($status, $code, $message)
    {
        return new WP_Error($code, $message, ['status' => $status]);
    }

    /** Nạp lớp khi bản đang chạy chưa nạp (vd gọi REST sớm); không có tệp thì thôi, nơi gọi tự trả 503. */
    private static function load($class, $file)
    {
        if (!class_exists($class) && file_exists(TMDPOS_PLUGIN_PATH . $file)) {
            require_once TMDPOS_PLUGIN_PATH . $file;
        }
        return class_exists($class);
    }

    /* ------------------------------------------------------------------ */
    /* Sổ quỹ két                                                          */
    /* ------------------------------------------------------------------ */

    /** Cổng như TGS_POS_Ajax_Cash_Fund::guard(): sổ đang tắt → 403 cùng câu; thiếu module → 503. */
    private static function fund_guard()
    {
        if (function_exists('tgs_pos_cash_fund_enabled') && !tgs_pos_cash_fund_enabled()) {
            return self::err(403, 'cash_fund_disabled', 'Tính năng quản lý quỹ đang tạm tắt ở phiên bản này.');
        }
        if (!self::load('TGS_POS_Cash_Fund_Service', 'functions/class-tgs-pos-cash-fund-service.php')
            || !self::load('TGS_POS_Ajax_Cash_Fund', 'functions/ajax/class-tgs-pos-ajax-cash-fund.php')) {
            return self::err(503, 'not_ready', 'Chưa nạp được module sổ quỹ.');
        }
        return true;
    }

    /** get_state + tên cửa hàng (trang cũ in tên site ở dòng chú thích). */
    private static function state_of($r)
    {
        $state = TGS_POS_Cash_Fund_Service::get_state(
            sanitize_text_field((string) $r->get_param('from')),
            sanitize_text_field((string) $r->get_param('to'))
        );
        $state['shop_name'] = (string) get_bloginfo('name');
        return $state;
    }

    /** @param WP_REST_Request $r */
    public static function fund_state($r)
    {
        $g = self::fund_guard();
        if (is_wp_error($g)) return $g;
        return rest_ensure_response(self::state_of($r));
    }

    /** @param WP_REST_Request $r */
    public static function fund_add_entry($r)
    {
        $g = self::fund_guard();
        if (is_wp_error($g)) return $g;
        $result = TGS_POS_Cash_Fund_Service::add_entry(TGS_POS_Ajax_Cash_Fund::entry_input((array) $r->get_params()));
        if (is_wp_error($result)) {
            return self::err(422, $result->get_error_code(), $result->get_error_message());
        }
        return rest_ensure_response(['entry' => $result, 'state' => self::state_of($r)]);
    }

    /** @param WP_REST_Request $r */
    public static function fund_delete_entry($r)
    {
        $g = self::fund_guard();
        if (is_wp_error($g)) return $g;
        $result = TGS_POS_Cash_Fund_Service::delete_entry((int) $r['id']);
        if (is_wp_error($result)) {
            return self::err(422, $result->get_error_code(), $result->get_error_message());
        }
        return rest_ensure_response(['state' => self::state_of($r)]);
    }

    /** @param WP_REST_Request $r */
    public static function fund_save_settings($r)
    {
        $g = self::fund_guard();
        if (is_wp_error($g)) return $g;
        $saved = TGS_POS_Ajax_Cash_Fund::apply_settings((array) $r->get_params());
        if (is_wp_error($saved)) {
            return self::err(422, $saved->get_error_code(), $saved->get_error_message());
        }
        return rest_ensure_response(['state' => self::state_of($r)]);
    }

    /* ------------------------------------------------------------------ */
    /* Phiếu chuyển tiền                                                   */
    /* ------------------------------------------------------------------ */

    private static function transfer_guard($with_ajax = false)
    {
        $ok = self::load('TGS_POS_Cash_Transfer_Service', 'functions/class-tgs-pos-cash-transfer-service.php');
        if ($ok && $with_ajax) {
            $ok = self::load('TGS_POS_Ajax_Cash_Transfer', 'functions/ajax/class-tgs-pos-ajax-cash-transfer.php');
        }
        return $ok ? true : self::err(503, 'not_ready', 'Chưa nạp được module chuyển quỹ.');
    }

    /** Trang danh sách: 500 phiếu mới nhất của chi nhánh (gửi hoặc nhận), như pos-money-transfer-list.php. */
    public static function transfer_list()
    {
        $g = self::transfer_guard();
        if (is_wp_error($g)) return $g;
        $total = 0;
        $rows = TGS_POS_Cash_Transfer_Service::list_transfers([], 500, 0, $total);
        return rest_ensure_response([
            'rows' => array_values($rows),
            'total' => (int) $total,
            'branch_code' => (string) TGS_POS_Cash_Transfer_Service::current_branch_code(),
            'accounting_ready' => TGS_POS_Cash_Transfer_Service::accounting_ready(),
        ]);
    }

    /**
     * Dữ liệu form tạo / sửa, như đầu trang pos-money-transfer.php: bootstrap() (mặc định + danh mục kế toán), phiếu đang sửa (chỉ phiếu
     * lập hôm nay, đang chờ, kế toán chưa xác nhận) trộn vào form, lý do đã ngừng kích hoạt của phiếu cũ vẫn hiện trong danh sách chọn.
     *
     * @param WP_REST_Request $r
     */
    public static function transfer_form($r)
    {
        $g = self::transfer_guard();
        if (is_wp_error($g)) return $g;
        $S = 'TGS_POS_Cash_Transfer_Service';
        $boot = $S::bootstrap();
        $form = $boot['defaults'];
        $edit_ct_id = absint($r->get_param('edit_ct_id'));
        $editing = $edit_ct_id > 0 ? $S::get_editable_transfer($edit_ct_id) : null;
        if ($editing) {
            $form = array_merge($form, [
                'from_code' => $editing['branch_from_code'] ?? '',
                'from_bank_code' => $editing['nh_code_from'] ?? '',
                'to_code' => $editing['branch_to_code'] ?? '',
                'recv_bank_code' => $editing['nh_code_to'] ?? '',
                'amount' => (float) ($editing['amount'] ?? 0),
                'shift' => $editing['shift_code'] ?? '',
                'reason_code' => $editing['reason_code'] ?? '',
                'recv_reason_code' => $editing['recv_reason_code'] ?? '',
                'description' => $editing['description'] ?? '',
                'code_preview' => $editing['ct_code'] ?? '',
            ]);
        }
        $ensure = static function (array $reasons, string $code): array {
            $code = trim($code);
            if ($code === '') {
                return $reasons;
            }
            foreach ($reasons as $reason) {
                if (strcasecmp((string) ($reason['code'] ?? ''), $code) === 0) {
                    return $reasons;
                }
            }
            array_unshift($reasons, ['code' => $code, 'name' => 'Lý do đang dùng trên phiếu']);
            return $reasons;
        };
        return rest_ensure_response([
            'branches' => array_values(array_map(static function ($b) {
                return ['code' => (string) $b['code'], 'srid' => (string) $b['srid'], 'name' => (string) $b['name']];
            }, $boot['branches'])),
            'banks' => array_values(array_map(static function ($b) {
                return ['code' => (string) $b['code'], 'id' => (string) $b['id'], 'name' => (string) $b['name']];
            }, $boot['banks'])),
            'reasons_chi' => array_values($ensure($boot['reasons_chi'], (string) ($form['reason_code'] ?? ''))),
            'reasons_thu' => array_values($ensure($boot['reasons_thu'], (string) ($form['recv_reason_code'] ?? ''))),
            'shifts' => array_values($boot['shifts']),
            'accounting_ready' => (bool) $boot['accounting_ready'],
            'form' => $form,
            'edit_ct_id' => $editing ? (int) $editing['ct_id'] : 0,
            // Xin sửa một phiếu không còn được sửa: trang cũ lặng lẽ hiện form tạo mới; màn React báo rõ.
            'edit_denied' => $edit_ct_id > 0 && !$editing,
        ]);
    }

    /** @param WP_REST_Request $r */
    public static function transfer_save($r)
    {
        $g = self::transfer_guard(true);
        if (is_wp_error($g)) return $g;
        $res = TGS_POS_Cash_Transfer_Service::save_transfer(TGS_POS_Ajax_Cash_Transfer::payload((array) $r->get_params()));
        if (empty($res['ok'])) {
            return self::err(400, 'save_failed', (string) ($res['message'] ?? 'Lưu thất bại.'));
        }
        return rest_ensure_response($res);
    }

    /** @param WP_REST_Request $r */
    public static function transfer_update($r)
    {
        $g = self::transfer_guard(true);
        if (is_wp_error($g)) return $g;
        $ct_id = (int) $r['id'];
        if ($ct_id <= 0) {
            return self::err(400, 'missing_id', 'Thiếu mã phiếu cần sửa.');
        }
        $res = TGS_POS_Cash_Transfer_Service::update_transfer($ct_id, TGS_POS_Ajax_Cash_Transfer::payload((array) $r->get_params(), false));
        if (empty($res['ok'])) {
            return self::err(400, 'update_failed', (string) ($res['message'] ?? 'Cập nhật thất bại.'));
        }
        return rest_ensure_response($res);
    }
}

TGS_POS_Quy_Rest::init();
