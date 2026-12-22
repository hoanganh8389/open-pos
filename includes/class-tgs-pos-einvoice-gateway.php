<?php
/**
 * Hoá đơn điện tử cho POS React (việc C5; docs/ke-hoach-react-api/10 Q3 = A sửa lại).
 *
 * Phát hành vẫn do plugin tgs-viettel-invoice làm, đúng các AJAX POS cũ đang gọi (không sửa plugin):
 *   tgs_viettel_pos_get_items_for_review · tgs_viettel_send_from_sale · tgs_viettel_pos_retry_invoice
 * Các AJAX đó cần `sale_ledger_id` (id phiếu bán trong local_ledger). Với shop đã bật React, phiếu bán là BẢN SAO
 * do ledger-mirror ghi từ đơn PG, nên máy bán phải tra "đơn PG → phiếu bán WP" ở đây:
 *
 *   GET /wp-json/tgs-pos/v1/einvoice/sale/{orderId}  →  { orderId, saleLedgerId|null, zSaleLedgerId|null, mirrored, invoice|null }
 *   GET /wp-json/tgs-pos/v1/einvoice/return-status/{returnId}  →  { returnId, returnLedgerId|null, saleLedgerId|null, mirrored, adjustment|null }
 * [2026-11-27 05:30 PM Võ Hoàng] invoice / adjustment: trạng thái hoá đơn đã lên thuế để hộp xem lại đơn / phiếu hoàn đổi nút theo
 * trạng thái (đã lên thuế → xem PDF; chưa → gửi) (đóng góp)
 *
 * Bản sao chưa ghi xong (đơn vừa bán) → mirrored = false; máy hỏi lại sau vài giây.
 * Người mua + cờ "KM dưới 24 tháng" lưu ở đơn PG (POST /pos/orders/{id}/invoice-buyer) và đi theo bản sao; lúc bấm
 * phát hành máy vẫn gửi customer_override / excluded_item_ids cho plugin như POS cũ (plugin ghi vào chính tờ khai).
 */

if (!defined('ABSPATH')) {
    exit;
}

final class TGS_POS_Einvoice_Gateway
{
    const NS = 'tgs-pos/v1';

    public static function init()
    {
        add_action('rest_api_init', [__CLASS__, 'routes']);
    }

    public static function routes()
    {
        register_rest_route(self::NS, '/einvoice/sale/(?P<orderId>[A-Za-z0-9-]{8,64})', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'resolve'],
            'permission_callback' => [__CLASS__, 'can_use'],
        ]);
        register_rest_route(self::NS, '/einvoice/return-status/(?P<returnId>[A-Za-z0-9-]{8,64})', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'resolve_return'],
            'permission_callback' => [__CLASS__, 'can_use'],
        ]);
    }

    /** Đăng nhập + được dùng POS ở cửa hàng này (luật chung TGS_POS_Permission, SEC-01/02/03). */
    public static function can_use()
    {
        if (!is_user_logged_in()) return new WP_Error('rest_forbidden', 'Chưa đăng nhập.', ['status' => 401]);
        if (class_exists('TGS_POS_Rest_Guard') && ($denied = TGS_POS_Rest_Guard::site_denied())) return $denied; // [2026-12-22] SEC-01/02/03/07
        return true;
    }

    /** @param WP_REST_Request $r */
    public static function resolve($r)
    {
        $order_id = sanitize_text_field((string) $r['orderId']);
        $ids = self::ledger_ids($order_id);
        return rest_ensure_response([
            'orderId' => $order_id,
            'blogId' => get_current_blog_id(),
            'saleLedgerId' => $ids['sale'] ?? null,
            'zSaleLedgerId' => $ids['zsale'] ?? null,
            'mirrored' => isset($ids['sale']),
            'fallback' => !empty($ids['fallback']),
            'invoice' => isset($ids['sale']) ? self::sale_invoice((int) $ids['sale']) : null,
        ]);
    }

    /** Phiếu hoàn PG → bản sao WP + phiếu điều chỉnh hoá đơn (hàng chờ của tgs-viettel-invoice) mới nhất. */
    public static function resolve_return($r)
    {
        global $wpdb;
        $return_id = sanitize_text_field((string) $r['returnId']);
        $ids = self::ledger_ids($return_id);
        $ledger = (int) ($ids['return'] ?? 0);
        $sale = $ledger ? (int) $wpdb->get_var($wpdb->prepare("SELECT local_ledger_parent_id FROM {$wpdb->prefix}local_ledger WHERE local_ledger_id = %d", $ledger)) : 0;
        return rest_ensure_response([
            'returnId' => $return_id,
            'returnLedgerId' => $ledger ?: null,
            'saleLedgerId' => $sale ?: null,
            'mirrored' => $ledger > 0,
            'saleInvoice' => $sale ? self::sale_invoice($sale) : null,
            'adjustment' => $ledger ? self::return_adjustment($ledger) : null,
        ]);
    }

    /** Hoá đơn mới nhất (chưa xoá) của một phiếu bán: { id, state, invoiceNo, issued } — null nếu chưa gửi lần nào. */
    public static function sale_invoice($sale_ledger_id)
    {
        global $wpdb;
        $t = defined('TGS_TABLE_LOCAL_VIETTEL_INVOICE') ? TGS_TABLE_LOCAL_VIETTEL_INVOICE : $wpdb->prefix . 'local_viettel_invoice';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) !== $t) return null;
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT local_viettel_invoice_id, invoice_state, viettel_invoice_no, issue_status FROM {$t} WHERE sale_ledger_id = %d AND is_deleted = 0 ORDER BY local_viettel_invoice_id DESC LIMIT 1",
            (int) $sale_ledger_id
        ), ARRAY_A);
        if (!$row) return null;
        return [
            'id' => (int) $row['local_viettel_invoice_id'],
            'state' => (string) $row['invoice_state'],
            'invoiceNo' => (string) ($row['viettel_invoice_no'] ?? ''),
            'issued' => (int) $row['issue_status'] === 1 && (string) ($row['viettel_invoice_no'] ?? '') !== '',
        ];
    }

    /** Phiếu điều chỉnh mới nhất của một phiếu hoàn: { queueId, status, invoiceNo, message } — null nếu chưa lập. */
    public static function return_adjustment($return_ledger_id)
    {
        global $wpdb;
        $t = $wpdb->base_prefix . 'tgs_viettel_invoice_return_adjustments';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) !== $t) return null;
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT id, status, adjustment_invoice_no, error_message FROM {$t} WHERE blog_id = %d AND return_ledger_id = %d ORDER BY id DESC LIMIT 1",
            get_current_blog_id(),
            (int) $return_ledger_id
        ), ARRAY_A);
        if (!$row) return null;
        return [
            'queueId' => (int) $row['id'],
            'status' => (string) $row['status'],
            'invoiceNo' => (string) ($row['adjustment_invoice_no'] ?? ''),
            'message' => (string) ($row['error_message'] ?? ''),
        ];
    }

    /** Vai trò → local_ledger_id của một đơn PG (bảng trạng thái của ledger-mirror). */
    public static function ledger_ids($order_id)
    {
        global $wpdb;
        $t = $wpdb->prefix . 'tgs_pos_mirror';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) !== $t) return [];
        $rows = $wpdb->get_results($wpdb->prepare("SELECT role, ledger_id, entity FROM {$t} WHERE pg_id = %s", $order_id));
        $out = [];
        foreach ((array) $rows as $row) {
            $out[(string) $row->role] = (int) $row->ledger_id;
            if ((string) $row->entity === 'fallback_order') $out['fallback'] = 1;
        }
        return $out;
    }
}

TGS_POS_Einvoice_Gateway::init();
