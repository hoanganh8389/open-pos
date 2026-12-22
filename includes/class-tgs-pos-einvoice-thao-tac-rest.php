<?php
// [2026-11-25 Võ Hoàng] Màn React "Kiểm tra gửi thuế": đưa nốt các thao tác của trang cũ pos-viettel-tax sang REST (đóng góp)
/**
 * REST các thao tác của màn "Kiểm tra gửi thuế" (namespace tgs-pos/v1) mà trước đây chỉ làm được ở trang cũ
 * templates/front/pos-viettel-tax.php + assets/js/pos-viettel-tax.js (cùng script xem trước thuế trả hàng cũ, đã gỡ).
 *
 * KHÔNG viết lại luật nào. [2026-11-25] Plugin Viettel bản mới có hàm dịch vụ TGS_Viettel_Invoice_Pos_Service (cùng lõi với handler
 * AJAX) → các endpoint của plugin Viettel gọi THẲNG hàm đó (TGS_POS_Einvoice_Rest::service_ready / call_service). Bản cũ chưa có →
 * chạy ĐÚNG handler AJAX mà trang cũ gọi, ngay trong yêu cầu REST (TGS_POS_Ajax_Bridge), cùng tên trường, cùng loại nonce. Hai đường
 * cùng lõi: kiểm quyền, mật khẩu xác nhận, khoá chống phát hành trùng, khoá sổ, nhật ký... giữ nguyên, phản hồi REST y hệt.
 * Xem bill / chi tiết phiếu hoàn là handler của chính tgs_pos → vẫn qua AJAX.
 *
 *   POST /einvoice/{saleLedgerId}/resend      { customer, excludedItemIds } ← tgs_viettel_pos_retry_invoice   (Gửi lại, sau màn xem dòng)
 *   POST /einvoice/{saleLedgerId}/danger-flags { flags[{item_id,danger_flag}] } ← tgs_viettel_pos_update_danger_flags (trang cũ gọi trước khi gửi lại)
 *   POST /einvoice/{saleLedgerId}/recover-no  { manualInvoiceNo?, compensate? } ← tgs_viettel_pos_recover_invoice_no (Tra số Viettel / Đền bù)
 *   POST /einvoice/{saleLedgerId}/replacement { replacementInvoiceNo, password } ← tgs_viettel_pos_import_replacement (Nhập HĐ thay thế)
 *   POST /einvoice/{saleLedgerId}/invoice-date { invoiceDate, password }       ← tgs_viettel_pos_update_invoice_date (Cập nhật ngày HĐ)
 *   GET  /einvoice/{saleLedgerId}/logs                                          ← tgs_viettel_get_sale_debug_log       (Nhật ký gửi CQT, 20 dòng)
 *   GET  /einvoice/{saleLedgerId}/bill                                          ← tgs_pos_get_order_detail (tmd_pos_nonce) (Xem bill)
 *   GET  /einvoice/return/{returnLedgerId}/bill                                 ← tgs_pos_get_return_detail (tmd_pos_nonce) (Chi tiết phiếu hoàn)
 *   GET  /einvoice/return/{returnLedgerId}/pdf                                  ← tgs_viettel_pos_preview_adjustment_pdf (PDF điều chỉnh)
 *   GET  /einvoice/return-adjustment/{queueId}                                  ← tgs_viettel_preview_return_adjustment (xem trước, KHÔNG phát hành)
 *   POST /einvoice/return-adjustment/{queueId}/confirm                          ← tgs_viettel_confirm_return_adjustment (phát hành + gửi CQT)
 *   GET  /einvoice/book-close                                                   ← TGS_Book_Close (tgs_shop_management) — dải cảnh báo khoá sổ
 *
 * Bước xác nhận giữ như trang cũ: nhập HĐ thay thế / đổi ngày HĐ cần mật khẩu (handler kiểm); đền bù cần số hoá đơn (handler kiểm
 * số có thật trên Viettel); điều chỉnh hoàn hàng chỉ phát hành sau khi xem trước và bấm xác nhận (confirm là endpoint riêng);
 * gửi lại khi có hàng chính dưới 24 tháng do màn React hỏi lần hai như trang cũ.
 * Không làm: chuyển dòng sang bill Z (tgs_pos_move_line_to_promo_bill) — ghi vào phiếu bán, shop React bị hàng rào ghi đóng.
 * Thành công: 200 + đúng `data` của AJAX. Thất bại: lỗi REST `einvoice_failed`, `data.details` = nguyên `data` (allow_manual, step...).
 */

if (!defined('ABSPATH')) {
    exit;
}

final class TGS_POS_Einvoice_Thao_Tac_Rest
{
    const NS = 'tgs-pos/v1';
    /** Handler của plugin Viettel nhận tgs_pos_nonce (hoặc tmd_pos_nonce). */
    const NONCE = 'tgs_pos_nonce';
    /** Handler của chính tgs_pos (chi tiết đơn / phiếu hoàn) kiểm tmd_pos_nonce. */
    const POS_NONCE = 'tmd_pos_nonce';

    public static function init()
    {
        add_action('rest_api_init', [__CLASS__, 'routes']);
    }

    public static function routes()
    {
        $perm = [__CLASS__, 'can_use'];
        $id = '/einvoice/(?P<saleLedgerId>\d{1,12})';
        $ret = '/einvoice/return/(?P<returnLedgerId>\d{1,12})';
        $queue = '/einvoice/return-adjustment/(?P<queueId>\d{1,12})';
        $str = ['type' => 'string', 'default' => ''];

        register_rest_route(self::NS, $id . '/resend', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'resend'],
            'permission_callback' => $perm,
            'args' => [
                'customer' => ['type' => 'object', 'default' => []],
                'excludedItemIds' => ['type' => 'array', 'default' => [], 'items' => ['type' => 'integer']],
            ],
        ]);
        register_rest_route(self::NS, $id . '/danger-flags', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'danger_flags'],
            'permission_callback' => $perm,
            'args' => ['flags' => ['type' => 'array', 'default' => [], 'items' => ['type' => 'object']]],
        ]);
        register_rest_route(self::NS, $id . '/recover-no', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'recover_no'],
            'permission_callback' => $perm,
            'args' => ['manualInvoiceNo' => $str, 'compensate' => ['type' => 'boolean', 'default' => false]],
        ]);
        register_rest_route(self::NS, $id . '/replacement', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'replacement'],
            'permission_callback' => $perm,
            'args' => ['replacementInvoiceNo' => $str, 'password' => $str],
        ]);
        register_rest_route(self::NS, $id . '/invoice-date', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'invoice_date'],
            'permission_callback' => $perm,
            'args' => ['invoiceDate' => $str, 'password' => $str],
        ]);
        register_rest_route(self::NS, $id . '/logs', ['methods' => 'GET', 'callback' => [__CLASS__, 'logs'], 'permission_callback' => $perm]);
        register_rest_route(self::NS, $id . '/bill', ['methods' => 'GET', 'callback' => [__CLASS__, 'bill'], 'permission_callback' => $perm]);
        register_rest_route(self::NS, $ret . '/bill', ['methods' => 'GET', 'callback' => [__CLASS__, 'return_bill'], 'permission_callback' => $perm]);
        register_rest_route(self::NS, $ret . '/pdf', ['methods' => 'GET', 'callback' => [__CLASS__, 'adjustment_pdf'], 'permission_callback' => $perm]);
        register_rest_route(self::NS, $queue, ['methods' => 'GET', 'callback' => [__CLASS__, 'adjustment_preview'], 'permission_callback' => $perm]);
        register_rest_route(self::NS, $queue . '/confirm', ['methods' => 'POST', 'callback' => [__CLASS__, 'adjustment_confirm'], 'permission_callback' => $perm]);
        register_rest_route(self::NS, '/einvoice/book-close', ['methods' => 'GET', 'callback' => [__CLASS__, 'book_close'], 'permission_callback' => $perm]);
    }

    /** Cùng điều kiện với các endpoint hoá đơn khác của màn: đăng nhập + được dùng máy bán + có plugin Viettel. */
    public static function can_use()
    {
        if (class_exists('TGS_POS_Einvoice_Rest')) {
            return TGS_POS_Einvoice_Rest::can_use();
        }
        if (!is_user_logged_in()) return new WP_Error('rest_forbidden', 'Chưa đăng nhập.', ['status' => 401]);
        return new WP_Error('einvoice_unavailable', 'Website chưa bật plugin hoá đơn điện tử Viettel.', ['status' => 503]);
    }

    private static function run($action, array $fields, $nonce = self::NONCE)
    {
        return TGS_POS_Ajax_Bridge::to_rest(TGS_POS_Ajax_Bridge::call($action, $fields, $nonce), 'einvoice_failed');
    }

    /** Có hàm dịch vụ $method của plugin Viettel → gọi thẳng; null = không có (dùng đường AJAX). */
    private static function service($method, array $args)
    {
        if (!class_exists('TGS_POS_Einvoice_Rest') || !TGS_POS_Einvoice_Rest::service_ready($method)) {
            return null;
        }
        return TGS_POS_Einvoice_Rest::call_service($method, $args);
    }

    /** Ô người mua → customer_override, chỉ khi có ô nào điền (trang cũ không gửi trường này khi trống). */
    private static function customer_json($raw)
    {
        $keys = ['customer_name', 'customer_company_name', 'customer_tax_code', 'customer_address', 'customer_phone', 'customer_email'];
        $out = [];
        foreach ($keys as $k) {
            if (is_array($raw) && isset($raw[$k]) && is_scalar($raw[$k]) && (string) $raw[$k] !== '') {
                $out[$k] = (string) $raw[$k];
            }
        }
        return $out ? wp_json_encode($out, JSON_UNESCAPED_UNICODE) : '';
    }

    /** @param WP_REST_Request $r */
    public static function resend($r)
    {
        $excluded = array_values(array_filter(array_map('intval', (array) $r['excludedItemIds'])));
        $fields = ['sale_ledger_id' => (int) $r['saleLedgerId'], 'excluded_item_ids' => wp_json_encode($excluded)];
        $customer = self::customer_json($r['customer']);
        if ($customer !== '') $fields['customer_override'] = $customer;
        $options = ['excluded_item_ids' => $excluded];
        if ($customer !== '') $options['customer_override'] = $customer;
        $via = self::service('retry', [(int) $r['saleLedgerId'], $options]);
        if ($via !== null) return $via;
        return self::run('tgs_viettel_pos_retry_invoice', $fields);
    }

    /** @param WP_REST_Request $r */
    public static function danger_flags($r)
    {
        $flags = [];
        foreach ((array) $r['flags'] as $f) {
            if (!is_array($f)) continue;
            $flags[] = ['item_id' => (int) ($f['item_id'] ?? 0), 'danger_flag' => !empty($f['danger_flag']) ? 1 : 0];
        }
        $via = self::service('update_danger_flags', [(int) $r['saleLedgerId'], $flags]);
        if ($via !== null) return $via;
        return self::run('tgs_viettel_pos_update_danger_flags', ['sale_ledger_id' => (int) $r['saleLedgerId'], 'item_flags' => wp_json_encode($flags)]);
    }

    /** @param WP_REST_Request $r */
    public static function recover_no($r)
    {
        $fields = ['sale_ledger_id' => (int) $r['saleLedgerId']];
        $manual = trim((string) $r['manualInvoiceNo']);
        if ($manual !== '') $fields['manual_invoice_no'] = $manual;
        if ($r['compensate']) $fields['compensate'] = '1';
        $via = self::service('recover_invoice_no', [(int) $r['saleLedgerId'], ['manual_invoice_no' => $manual, 'compensate' => (bool) $r['compensate']]]);
        if ($via !== null) return $via;
        return self::run('tgs_viettel_pos_recover_invoice_no', $fields);
    }

    /** @param WP_REST_Request $r */
    public static function replacement($r)
    {
        $via = self::service('import_replacement', [(int) $r['saleLedgerId'], trim((string) $r['replacementInvoiceNo']), (string) $r['password']]);
        if ($via !== null) return $via;
        return self::run('tgs_viettel_pos_import_replacement', [
            'sale_ledger_id' => (int) $r['saleLedgerId'],
            'replacement_invoice_no' => trim((string) $r['replacementInvoiceNo']),
            'password' => (string) $r['password'],
        ]);
    }

    /** @param WP_REST_Request $r */
    public static function invoice_date($r)
    {
        $via = self::service('update_invoice_date', [(int) $r['saleLedgerId'], trim((string) $r['invoiceDate']), (string) $r['password']]);
        if ($via !== null) return $via;
        return self::run('tgs_viettel_pos_update_invoice_date', [
            'sale_ledger_id' => (int) $r['saleLedgerId'],
            'invoice_date' => trim((string) $r['invoiceDate']),
            'password' => (string) $r['password'],
        ]);
    }

    /** @param WP_REST_Request $r */
    public static function logs($r)
    {
        $via = self::service('sale_debug_log', [(int) $r['saleLedgerId'], 20]);
        if ($via !== null) return $via;
        return self::run('tgs_viettel_get_sale_debug_log', ['sale_ledger_id' => (int) $r['saleLedgerId'], 'limit' => '20']);
    }

    /** @param WP_REST_Request $r */
    public static function bill($r)
    {
        return self::run('tgs_pos_get_order_detail', ['order_id' => (int) $r['saleLedgerId']], self::POS_NONCE);
    }

    /** @param WP_REST_Request $r */
    public static function return_bill($r)
    {
        return self::run('tgs_pos_get_return_detail', ['return_id' => (int) $r['returnLedgerId']], self::POS_NONCE);
    }

    /** @param WP_REST_Request $r */
    public static function adjustment_pdf($r)
    {
        $via = self::service('adjustment_pdf', [(int) $r['returnLedgerId']]);
        if ($via !== null) return $via;
        return self::run('tgs_viettel_pos_preview_adjustment_pdf', ['return_ledger_id' => (int) $r['returnLedgerId']]);
    }

    /** @param WP_REST_Request $r */
    public static function adjustment_preview($r)
    {
        $via = self::service('preview_return_adjustment', [(int) $r['queueId']]);
        if ($via !== null) return $via;
        return self::run('tgs_viettel_preview_return_adjustment', ['queue_id' => (int) $r['queueId']]);
    }

    /** @param WP_REST_Request $r */
    public static function adjustment_confirm($r)
    {
        $via = self::service('confirm_return_adjustment', [(int) $r['queueId']]);
        if ($via !== null) return $via;
        return self::run('tgs_viettel_confirm_return_adjustment', ['queue_id' => (int) $r['queueId']]);
    }

    /** Dải "Shop đã KHÓA SỔ đến …" của trang cũ. Không có tgs_shop_management → không khoá. */
    public static function book_close()
    {
        $active = class_exists('TGS_Book_Close') && method_exists('TGS_Book_Close', 'is_active') && TGS_Book_Close::is_active();
        return rest_ensure_response([
            'active' => (bool) $active,
            'label' => $active && method_exists('TGS_Book_Close', 'label') ? (string) TGS_Book_Close::label() : '',
        ]);
    }
}

TGS_POS_Einvoice_Thao_Tac_Rest::init();
