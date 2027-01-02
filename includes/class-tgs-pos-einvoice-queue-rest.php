<?php
// [2027-01-02 Võ Hoàng] G9c — máy bán gửi hàng chờ hoá đơn trên máy về website khi có mạng lại (đóng góp)
/**
 * POST /wp-json/tgs-pos/v1/einvoice/queue  { orderId, customer?, excludedItemIds?, excludedSkus? }
 *   Máy bán mất mạng (không tới được website) giữ hoá đơn ở hàng chờ trên máy; có mạng lại gửi về đây. Website xếp vào hàng chờ
 *   (TGS_POS_Einvoice_Queue::enqueue — idempotent theo phiếu bán; ngày bán trước hôm nay / qua mốc → thẳng hàng chờ kế toán).
 *   200 { queued, status: auto|ketoan|issued, queue_id, message } · 409 EINVOICE_QUEUE_OFF (shop không bật hàng chờ / không phải nguồn
 *   local — máy bỏ dòng, thu ngân gửi lại ở màn Danh sách gửi thuế như hôm nay) · 409 EINVOICE_NOT_MIRRORED (đơn chưa về website — máy
 *   giữ dòng, gửi lại sau) · 404 EINVOICE_NO_SALE.
 * Quyền: như REST hoá đơn của máy bán (TGS_POS_Einvoice_Rest::can_use — đăng nhập + dùng máy bán ở shop + có plugin Viettel).
 * Tệp này chỉ khai route (list-wp-rest-operations.php nạp tệp không có WordPress).
 */

if (!defined('ABSPATH')) {
    exit;
}

final class TGS_POS_Einvoice_Queue_Rest
{
    const NS = 'tgs-pos/v1';

    public static function init()
    {
        add_action('rest_api_init', [__CLASS__, 'routes']);
    }

    public static function routes()
    {
        register_rest_route(self::NS, '/einvoice/queue', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'enqueue'],
            'permission_callback' => ['TGS_POS_Einvoice_Rest', 'can_use'],
            'args' => [
                'orderId' => ['type' => 'string', 'required' => true],
                'customer' => ['type' => 'object', 'default' => []],
                'excludedItemIds' => ['type' => 'array', 'items' => ['type' => 'integer']],
                'excludedSkus' => ['type' => 'array', 'default' => [], 'items' => ['type' => 'string']],
            ],
        ]);
    }

    /** @param WP_REST_Request $r */
    public static function enqueue($r)
    {
        if (!class_exists('TGS_POS_Einvoice_Queue') || !TGS_POS_Einvoice_Queue::active()) {
            return new WP_Error('EINVOICE_QUEUE_OFF', 'Cửa hàng không bật hàng chờ hoá đơn — gửi lại ở màn Danh sách gửi hóa đơn thuế.', ['status' => 409]);
        }
        $order_id = sanitize_text_field((string) $r['orderId']);
        if (!preg_match('/^[A-Za-z0-9-]{8,64}$/', $order_id)) {
            return new WP_Error('VALIDATION_ERROR', 'Mã đơn không hợp lệ.', ['status' => 400]);
        }
        $q = TGS_POS_Einvoice_Queue::enqueue([
            'order_id' => $order_id,
            'buyer' => (array) $r['customer'],
            'excluded_ids' => $r->has_param('excludedItemIds') ? (array) $r['excludedItemIds'] : null,
            'excluded_skus' => (array) $r['excludedSkus'],
            'cause' => 'wp_offline',
        ]);
        return is_wp_error($q) ? $q : rest_ensure_response(TGS_POS_Einvoice_Queue::queued_reply($q));
    }
}

TGS_POS_Einvoice_Queue_Rest::init();
