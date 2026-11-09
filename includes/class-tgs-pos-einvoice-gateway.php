<?php
/**
 * Hoá đơn điện tử cho POS React (việc C5; docs/ke-hoach-react-api/10 Q3 = A sửa lại).
 *
 * Phát hành vẫn do plugin tgs-viettel-invoice làm, đúng các AJAX POS cũ đang gọi (không sửa plugin):
 *   tgs_viettel_pos_get_items_for_review · tgs_viettel_send_from_sale · tgs_viettel_pos_retry_invoice
 * Các AJAX đó cần `sale_ledger_id` (id phiếu bán trong local_ledger). Với shop đã bật React, phiếu bán là BẢN SAO
 * do ledger-mirror ghi từ đơn PG, nên máy bán phải tra "đơn PG → phiếu bán WP" ở đây:
 *
 *   GET /wp-json/tgs-pos/v1/einvoice/sale/{orderId}  →  { orderId, saleLedgerId|null, zSaleLedgerId|null, mirrored }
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
            'permission_callback' => static function () {
                return is_user_logged_in() ? true : new WP_Error('rest_forbidden', 'Chưa đăng nhập.', ['status' => 401]);
            },
        ]);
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
        ]);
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
