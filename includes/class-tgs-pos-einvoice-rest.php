<?php
// [2026-11-25 Võ Hoàng] Màn React "Kiểm tra gửi thuế" + đưa máy bán React khỏi admin-ajax của plugin hoá đơn Viettel (đóng góp)
/**
 * REST hoá đơn điện tử Viettel cho POS React (namespace tgs-pos/v1). Plugin tgs-viettel-invoice KHÔNG có hàm dịch vụ công khai
 * cho các việc dưới — chỉ có handler AJAX. Không sửa plugin: mỗi endpoint gọi ĐÚNG handler AJAX mà POS cũ đang gọi, ngay trong
 * yêu cầu REST (TGS_POS_Ajax_Bridge), nên luật, khoá chống phát hành trùng, nhật ký... giữ nguyên như POS cũ.
 *
 *   GET  /einvoice/statuses?from&to&status&age&documentType  ← tgs_viettel_pos_list_statuses          (danh sách gửi thuế)
 *   GET  /einvoice/{saleLedgerId}/review                     ← tgs_viettel_pos_get_items_for_review   (dòng hàng, khách)
 *   GET  /einvoice/{saleLedgerId}/pdf                        ← tgs_viettel_pos_preview_invoice_pdf    (PDF base64)
 *   POST /einvoice/{saleLedgerId}/email        { email }     ← tgs_viettel_pos_send_invoice_email
 *   POST /einvoice/{saleLedgerId}/email-portal { emails[] }  ← tgs_viettel_pos_send_invoice_email_portal
 *   POST /einvoice/{saleLedgerId}/issue  { customer, excludedItemIds, forceUnder24 } ← tgs_viettel_send_from_sale
 *   POST /einvoice/{saleLedgerId}/retry  { customer }        ← tgs_viettel_pos_retry_invoice
 *
 * Thành công: 200 + đúng `data` của AJAX (khoá snake_case như cũ). Thất bại: lỗi REST `einvoice_failed`, HTTP theo handler
 * (không đặt → 422), `data.details` = nguyên `data` của AJAX (message, step, need_confirm, under24_skus, requires_retry...).
 * Quyền: đã đăng nhập + được dùng máy bán (TGS_POS_Permission); handler của plugin kiểm lại quyền của nó.
 * Plugin Viettel tắt → 503 `einvoice_unavailable`, không lỗi PHP. AJAX cũ vẫn mở cho POS cũ.
 */

if (!defined('ABSPATH')) {
    exit;
}

final class TGS_POS_Einvoice_Rest
{
    const NS = 'tgs-pos/v1';
    /** Handler của plugin Viettel nhận nonce tgs_pos_nonce (hoặc tmd_pos_nonce). */
    const NONCE = 'tgs_pos_nonce';

    public static function init()
    {
        add_action('rest_api_init', [__CLASS__, 'routes']);
    }

    public static function routes()
    {
        $perm = [__CLASS__, 'can_use'];
        $id = '/einvoice/(?P<saleLedgerId>\d{1,12})';

        register_rest_route(self::NS, '/einvoice/statuses', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'statuses'],
            'permission_callback' => $perm,
            'args' => [
                'from' => ['type' => 'string', 'default' => '', 'sanitize_callback' => 'sanitize_text_field'],
                'to' => ['type' => 'string', 'default' => '', 'sanitize_callback' => 'sanitize_text_field'],
                'status' => ['type' => 'string', 'default' => 'all', 'enum' => ['all', 'success', 'failed', 'pending', 'unsent']],
                'age' => ['type' => 'string', 'default' => 'all', 'enum' => ['all', 'under24', 'over24']],
                'documentType' => ['type' => 'string', 'default' => 'all', 'enum' => ['all', 'sale', 'return_adjustment']],
            ],
        ]);
        register_rest_route(self::NS, $id . '/review', ['methods' => 'GET', 'callback' => [__CLASS__, 'review'], 'permission_callback' => $perm]);
        register_rest_route(self::NS, $id . '/pdf', ['methods' => 'GET', 'callback' => [__CLASS__, 'pdf'], 'permission_callback' => $perm]);
        register_rest_route(self::NS, $id . '/email', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'email'],
            'permission_callback' => $perm,
            'args' => ['email' => ['type' => 'string', 'required' => true, 'sanitize_callback' => 'sanitize_email']],
        ]);
        register_rest_route(self::NS, $id . '/email-portal', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'email_portal'],
            'permission_callback' => $perm,
            'args' => ['emails' => ['type' => 'array', 'required' => true, 'items' => ['type' => 'string']]],
        ]);
        register_rest_route(self::NS, $id . '/issue', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'issue'],
            'permission_callback' => $perm,
            'args' => [
                'customer' => ['type' => 'object', 'default' => []],
                'excludedItemIds' => ['type' => 'array', 'default' => [], 'items' => ['type' => 'integer']],
                'forceUnder24' => ['type' => 'boolean', 'default' => false],
            ],
        ]);
        register_rest_route(self::NS, $id . '/retry', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'retry'],
            'permission_callback' => $perm,
            'args' => ['customer' => ['type' => 'object', 'default' => []]],
        ]);
    }

    /** Đã đăng nhập + được dùng máy bán ở cửa hàng này + có plugin hoá đơn Viettel. */
    public static function can_use()
    {
        if (!is_user_logged_in()) return new WP_Error('rest_forbidden', 'Chưa đăng nhập.', ['status' => 401]);
        if (class_exists('TGS_POS_Permission') && !TGS_POS_Permission::current_user_can_use_pos()) {
            return new WP_Error('rest_forbidden', 'Tài khoản không được dùng máy bán ở cửa hàng này.', ['status' => 403]);
        }
        if (!class_exists('TGS_Viettel_Invoice_Plugin') || !class_exists('TGS_POS_Ajax_Bridge')) {
            return new WP_Error('einvoice_unavailable', 'Website chưa bật plugin hoá đơn điện tử Viettel.', ['status' => 503]);
        }
        return true;
    }

    private static function run($action, array $fields)
    {
        return TGS_POS_Ajax_Bridge::to_rest(TGS_POS_Ajax_Bridge::call($action, $fields, self::NONCE), 'einvoice_failed');
    }

    private static function date_or_empty($v)
    {
        $v = (string) $v;
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : '';
    }

    /** Ô người mua máy bán gửi → chuỗi JSON customer_override của plugin (chỉ các khoá plugin đọc). */
    private static function customer_override($raw)
    {
        $keys = ['customer_name', 'customer_company_name', 'customer_tax_code', 'customer_address', 'customer_phone', 'customer_email'];
        $out = [];
        foreach ($keys as $k) {
            if (is_array($raw) && isset($raw[$k]) && is_scalar($raw[$k])) {
                $out[$k] = (string) $raw[$k]; // plugin tự làm sạch như khi nhận từ AJAX
            }
        }
        // Rỗng gửi '{}' như máy bán gửi qua AJAX (wp_json_encode([]) ra '[]').
        return $out ? wp_json_encode($out, JSON_UNESCAPED_UNICODE) : '{}';
    }

    /** @param WP_REST_Request $r */
    public static function statuses($r)
    {
        return self::run('tgs_viettel_pos_list_statuses', [
            'date_from' => self::date_or_empty($r['from']),
            'date_to' => self::date_or_empty($r['to']),
            'status' => (string) $r['status'],
            'age_filter' => (string) $r['age'],
            'document_type' => (string) $r['documentType'],
            'limit' => '500',
        ]);
    }

    /** @param WP_REST_Request $r */
    public static function review($r)
    {
        return self::run('tgs_viettel_pos_get_items_for_review', ['sale_ledger_id' => (int) $r['saleLedgerId']]);
    }

    /** @param WP_REST_Request $r */
    public static function pdf($r)
    {
        return self::run('tgs_viettel_pos_preview_invoice_pdf', ['sale_ledger_id' => (int) $r['saleLedgerId']]);
    }

    /** @param WP_REST_Request $r */
    public static function email($r)
    {
        $to = (string) $r['email'];
        if ($to === '' || !is_email($to)) {
            return new WP_Error('invalid', 'Email không hợp lệ.', ['status' => 422, 'details' => ['field' => 'email']]);
        }
        return self::run('tgs_viettel_pos_send_invoice_email', ['sale_ledger_id' => (int) $r['saleLedgerId'], 'to_email' => $to]);
    }

    /** @param WP_REST_Request $r */
    public static function email_portal($r)
    {
        $emails = [];
        foreach ((array) $r['emails'] as $e) {
            $e = sanitize_email((string) $e);
            if ($e !== '' && is_email($e) && !in_array($e, $emails, true)) $emails[] = $e;
        }
        if (!$emails) {
            return new WP_Error('invalid', 'Nhập ít nhất 1 email hợp lệ.', ['status' => 422, 'details' => ['field' => 'emails']]);
        }
        return self::run('tgs_viettel_pos_send_invoice_email_portal', ['sale_ledger_id' => (int) $r['saleLedgerId'], 'to_emails' => implode(';', $emails)]);
    }

    /** @param WP_REST_Request $r */
    public static function issue($r)
    {
        $excluded = array_values(array_filter(array_map('intval', (array) $r['excludedItemIds'])));
        return self::run('tgs_viettel_send_from_sale', [
            'sale_ledger_id' => (int) $r['saleLedgerId'],
            'customer_override' => self::customer_override($r['customer']),
            'excluded_item_ids' => wp_json_encode($excluded),
            'force_under24' => (bool) $r['forceUnder24'],
        ]);
    }

    /** @param WP_REST_Request $r */
    public static function retry($r)
    {
        return self::run('tgs_viettel_pos_retry_invoice', [
            'sale_ledger_id' => (int) $r['saleLedgerId'],
            'customer_override' => self::customer_override($r['customer']),
        ]);
    }
}

TGS_POS_Einvoice_Rest::init();
