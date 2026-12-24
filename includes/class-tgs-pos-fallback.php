<?php
/**
 * Chế độ dự phòng (D4; docs/ke-hoach-react-api/16 §3.4): API kế toán (module pos) chết thì máy bán vẫn bán, ghi đơn
 * HAI nơi — hàng đợi trên máy và endpoint này. WP ghi ngay vào local_ledger đúng định dạng bản sao (khoá pg:<uuid>),
 * đánh dấu dự phòng (bảng trạng thái bản sao entity = fallback_order) để đơn hiện ngay trong báo cáo WP, tồn WP trừ
 * ngay và hoá đơn điện tử phát hành được TRONG NGÀY (plugin Viettel đọc local_ledger như thường).
 *
 *   POST /wp-json/tgs-pos/v1/fallback-orders   { order: Order, context: { saleSourceName?, paymentNames? } }
 *   GET  /wp-json/tgs-pos/v1/fallback-orders?pending=1   đơn dự phòng chưa được bản sao chính thức ghi đè
 *   GET  /wp-json/tgs-pos/v1/ticket            vé SSO mới của người đang đăng nhập (NT-BH-077 L6: hết phiên khi gửi bù → máy tự đổi phiên)
 *
 * Cookie đăng nhập + nonce REST (máy bán không giữ bí mật HMAC). Gửi lại cùng đơn → ghi đè đúng dòng đó (không trùng).
 * Khi kế toán sống lại: máy phát lại hàng đợi lên POST /pos/orders (offlineCreatedAt); bản sao chính thức (entity
 * order) ghi đè dòng pg:<uuid>, giữ local_ledger_id → hoá đơn đã phát hành vẫn gắn đúng phiếu (docs 16 §5).
 * [2026-12-24 Võ Hoàng] G6 (chốt 24/12 ý 4): shop nguồn `local` — WP là nơi gốc, máy bán không gửi kế toán; đơn dự phòng nhận ở đây được
 * ghi thêm dòng hộp thư đi (pos.order) CÙNG giao dịch với sổ (TGS_POS_Local_Outbox::enqueue_fallback). Đơn dự phòng đã nằm ở sổ mà chưa
 * có dòng hộp thư (ghi trước khi shop sang local / trước bản này) thì đối soát đêm bắt và đánh dấu (TGS_POS_Local_Reconcile).
 */

if (!defined('ABSPATH')) {
    exit;
}

final class TGS_POS_Fallback
{
    const NS = 'tgs-pos/v1';

    public static function init()
    {
        add_action('rest_api_init', [__CLASS__, 'routes']);
    }

    public static function routes()
    {
        $perm = [__CLASS__, 'can_use'];
        register_rest_route(self::NS, '/fallback-orders', [
            ['methods' => 'POST', 'callback' => [__CLASS__, 'receive'], 'permission_callback' => $perm],
            ['methods' => 'GET', 'callback' => [__CLASS__, 'pending'], 'permission_callback' => $perm],
        ]);
        // [2026-12-01 01:45 PM Võ Hoàng] NT-BH-077 (L6): vé SSO mới (sống 60 giây) cho máy bán đổi lại phiên kế toán khi gặp 401 lúc gửi bù (đóng góp)
        register_rest_route(self::NS, '/ticket', [
            ['methods' => 'GET', 'callback' => [__CLASS__, 'ticket'], 'permission_callback' => $perm],
        ]);
    }

    /** Đăng nhập + được dùng POS ở cửa hàng này (luật chung TGS_POS_Permission, SEC-07) + shop đã bật POS React. */
    public static function can_use()
    {
        if (!is_user_logged_in()) return new WP_Error('rest_forbidden', 'Chưa đăng nhập.', ['status' => 401]);
        if (class_exists('TGS_POS_Rest_Guard') && ($denied = TGS_POS_Rest_Guard::site_denied())) return $denied; // [2026-12-22] SEC-01/02/03/07
        if (!class_exists('TGS_POS_React_Shell') || !TGS_POS_React_Shell::is_react()) {
            return new WP_Error('not_react', 'Shop chưa bật POS React.', ['status' => 409]);
        }
        return true;
    }

    /** @param WP_REST_Request $r */
    public static function receive($r)
    {
        $body = json_decode((string) $r->get_body(), true);
        $order = is_array($body['order'] ?? null) ? $body['order'] : null;
        if (!$order) return new WP_Error('invalid', 'Thiếu đơn.', ['status' => 422]);
        $ctx = is_array($body['context'] ?? null) ? $body['context'] : [];
        $doc = TGS_POS_Order_Mapper::to_mirror($order, [
            'blog_id' => get_current_blog_id(),
            'user_id' => get_current_user_id(),
            'sale_source_name' => sanitize_text_field((string) ($ctx['saleSourceName'] ?? '')),
            'payment_names' => array_map('sanitize_text_field', (array) ($ctx['paymentNames'] ?? [])),
            'entity' => 'fallback_order',
            'version' => 1,
        ]);
        if (is_wp_error($doc)) return $doc;
        // [2026-12-24 Võ Hoàng] G6 — shop nguồn `local`: WP là nơi gốc, máy bán không tự gửi kế toán đơn này nữa → ghi dòng hộp thư đi
        // (topic pos.order, nháp dựng lại từ đơn) CÙNG giao dịch với sổ. Shop `ketoan`: như cũ, không đụng hộp thư (đóng góp)
        if (class_exists('TGS_POS_Local_Api') && class_exists('TGS_POS_Local_Outbox') && TGS_POS_Local_Api::is_local()) {
            TGS_POS_Local_Api::ensure_schema(); // CREATE TABLE ngầm commit: dựng trước khi mở giao dịch của bản sao.
            $doc['on_write'] = static function ($result) use ($order) {
                return empty($result['skipped']) ? TGS_POS_Local_Outbox::enqueue_fallback($order, (array) ($result['ledger_ids'] ?? [])) : true;
            };
        }
        $res = TGS_POS_Ledger_Mirror::apply($doc);
        if (is_wp_error($res)) return $res;
        if (isset($doc['on_write']) && empty($res['skipped'])) TGS_POS_Local_Outbox::soon();
        do_action('tgs_pos_fallback_order_received', (string) $order['id'], $res['ledger_ids']);
        return rest_ensure_response(['orderId' => (string) $order['id'], 'ledgerIds' => $res['ledger_ids'], 'skipped' => $res['skipped']]);
    }

    /** Vé SSO mới của người đang đăng nhập (cùng khuôn vé trang vỏ /pos/ đưa cho máy bán). */
    public static function ticket()
    {
        $t = TGS_POS_React_Shell::ticket();
        if (!$t) return new WP_Error('rest_forbidden', 'Chưa đăng nhập.', ['status' => 401]);
        $res = rest_ensure_response(['ticket' => $t]);
        $res->header('Cache-Control', 'no-store');
        return $res;
    }

    /** Đơn dự phòng còn chờ (chưa có bản sao chính thức): cho job phát lại / đối soát (quá 24 giờ thì báo). */
    public static function pending()
    {
        global $wpdb;
        $t = $wpdb->prefix . 'tgs_pos_mirror';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) !== $t) return rest_ensure_response([]);
        $rows = $wpdb->get_results("SELECT pg_id, MIN(updated_at) AS since FROM {$t} WHERE entity = 'fallback_order' GROUP BY pg_id ORDER BY since");
        return rest_ensure_response(array_map(static function ($x) {
            return ['orderId' => $x->pg_id, 'since' => mysql2date('c', $x->since, false)];
        }, (array) $rows));
    }
}

TGS_POS_Fallback::init();
