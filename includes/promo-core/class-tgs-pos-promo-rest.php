<?php
// [2026-12-25 Võ Hoàng] G7 — API đọc chương trình khuyến mãi tại chỗ cho máy bán + hàm ghi cho cầu nối (đóng góp)
/**
 * KHUYẾN MÃI TẠI CHỖ — CỔNG ĐỌC / GHI (kế hoạch KE-HOACH-DOC-LAP-KE-TOAN G7).
 *
 * REST (chỉ shop nguồn `local`, cùng cổng quyền bán của G5 TGS_POS_Local_Api::can_sell — đăng nhập + nonce + quyền POS của site):
 *   GET /tgs-pos/v1/pos/promotions   { items: bản chương trình còn chạy (khuôn LocalPolicyDef của pos-core), availability: hạn mức chương
 *                                      trình bán BH12 của shop, limits: hạn mức số lượng còn lại, version, today, syncedAt }
 *   GET /tgs-pos/v1/pos/promo/limits { items } — cùng khuôn GET /pos/promo/limits của kế toán (Core posLimits).
 * REST quản trị mạng: GET /tgs-pos/v1/local-promo — lần kéo gần nhất, số bản đang chạy, nhật ký nhận / bỏ / gỡ.
 *
 * Hàm cho cầu nối (open-ketoan-bridge gọi qua function_exists; tgs_pos không gọi cầu nối):
 *   tgs_pos_promo_wanted()                       có shop nào đang nguồn `local` (đáng kéo không)
 *   tgs_pos_promo_store_defs($items, $opts)      ghi bản chương trình kéo từ GET /api/v1/policies?domain=sale
 *   tgs_pos_promo_store_limits($items, $opts)    ghi hạn mức số lượng + số đã dùng từ GET /api/v1/m/pos/promo/limits/log
 *   tgs_pos_promo_store_programs($rows, $opts)   ghi hạn mức chương trình bán BH12 theo shop từ GET /api/v1/sale-programs
 *   tgs_pos_promo_consume_doc($branch, $lines, $ref)  trừ hạn mức cho phiếu BH10 kế toán lập (G6b quét về) — không chặn (đã bán thật)
 */

if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/class-tgs-pos-promo-store.php';
require_once __DIR__ . '/class-tgs-pos-promo-check.php';

final class TGS_POS_Promo_Rest
{
    const WANTED_CACHE = 'tgs_pos_promo_wanted';

    public static function init()
    {
        add_action('rest_api_init', [__CLASS__, 'routes']);
    }

    public static function routes()
    {
        if (!class_exists('TGS_POS_Local_Api')) return;
        $sell = ['TGS_POS_Local_Api', 'can_sell'];
        register_rest_route(TGS_POS_Local_Api::NS, '/pos/promotions', [
            'methods' => 'GET', 'callback' => [__CLASS__, 'rest_promotions'], 'permission_callback' => $sell,
        ]);
        register_rest_route(TGS_POS_Local_Api::NS, '/pos/promo/limits', [
            'methods' => 'GET', 'callback' => [__CLASS__, 'rest_limits'], 'permission_callback' => $sell,
        ]);
        register_rest_route(TGS_POS_Local_Api::NS, '/local-promo', [
            'methods' => 'GET', 'callback' => [__CLASS__, 'rest_status'], 'permission_callback' => [__CLASS__, 'can_network'],
        ]);
    }

    /** Bảng mạng chung mọi shop → chỉ quản trị mạng (một site: quản trị site) xem nhật ký. */
    public static function can_network($req)
    {
        $base = class_exists('TGS_POS_Local_Outbox') ? TGS_POS_Local_Outbox::can_manage($req) : new WP_Error('rest_forbidden', 'Thiếu G6.', ['status' => 403]);
        if ($base !== true) return $base;
        if (is_multisite() && !current_user_can('manage_network_options')) return new WP_Error('rest_forbidden', 'Chỉ quản trị mạng.', ['status' => 403]);
        return true;
    }

    /** @param WP_REST_Request $req */
    public static function rest_promotions($req)
    {
        $branch = TGS_POS_Local_Api::branch_code();
        $today = TGS_POS_Local_Api::today();
        $defs = TGS_POS_Promo_Store::live_defs($today);
        $version = TGS_POS_Promo_Store::version($today);
        $sync = get_site_option(TGS_POS_Promo_Store::SYNC_OPTION, []);
        $availability = TGS_POS_Promo_Store::availability_for($branch, $defs);
        return TGS_POS_Local_Api::ok([
            'items' => $defs,
            'availability' => $availability ? $availability : new stdClass(),
            'limits' => TGS_POS_Promo_Store::limits_for($branch),
            'version' => $version,
            'branch' => $branch,
            'today' => $today,
            'syncedAt' => is_array($sync) ? ($sync['defsAt'] ?? null) : null,
        ], 200, ['ETag' => '"' . ($version !== '' ? $version : 'g7-empty') . '"']);
    }

    /** @param WP_REST_Request $req */
    public static function rest_limits($req)
    {
        return TGS_POS_Local_Api::ok(['items' => TGS_POS_Promo_Store::limits_for(TGS_POS_Local_Api::branch_code())]);
    }

    /** @param WP_REST_Request $req */
    public static function rest_status($req)
    {
        return TGS_POS_Local_Api::ok(TGS_POS_Promo_Store::status((int) ($req->get_param('log') ?: 50)));
    }

    /** Có shop nào đang nguồn `local` (đệm 10 phút). */
    public static function wanted()
    {
        $c = get_site_transient(self::WANTED_CACHE);
        if ($c === 'yes' || $c === 'no') return $c === 'yes';
        $yes = false;
        if (class_exists('TGS_POS_Source_Mode')) {
            if (is_multisite()) {
                foreach (get_sites(['fields' => 'ids', 'number' => 2000, 'deleted' => 0, 'archived' => 0]) as $id) {
                    if (TGS_POS_Source_Mode::is_local((int) $id)) { $yes = true; break; }
                }
            } else {
                $yes = TGS_POS_Source_Mode::is_local();
            }
        }
        set_site_transient(self::WANTED_CACHE, $yes ? 'yes' : 'no', 10 * MINUTE_IN_SECONDS);
        return $yes;
    }
}

TGS_POS_Promo_Rest::init();

if (!function_exists('tgs_pos_promo_wanted')) {
    function tgs_pos_promo_wanted()
    {
        return TGS_POS_Promo_Rest::wanted();
    }
}
if (!function_exists('tgs_pos_promo_store_defs')) {
    /** @param array $items khung nhìn của GET /api/v1/policies; $opts: complete (bool), source */
    function tgs_pos_promo_store_defs(array $items, array $opts = [])
    {
        return TGS_POS_Promo_Store::store_defs($items, $opts);
    }
}
if (!function_exists('tgs_pos_promo_store_limits')) {
    function tgs_pos_promo_store_limits(array $items, array $opts = [])
    {
        return TGS_POS_Promo_Store::store_limits($items, $opts);
    }
}
if (!function_exists('tgs_pos_promo_store_programs')) {
    function tgs_pos_promo_store_programs(array $rows, array $opts = [])
    {
        return TGS_POS_Promo_Store::store_programs($rows, $opts);
    }
}
if (!function_exists('tgs_pos_promo_consume_doc')) {
    /**
     * Phiếu bán kế toán lập (BH10, G6b quét về): trừ hạn mức, không chặn (đã bán thật — như Core force), một phiếu chỉ trừ một lần.
     * $lines: [{ policyRef: { key }, isGift, qty (ĐVT nhỏ nhất), discount }]
     */
    function tgs_pos_promo_consume_doc($branch, array $lines, $ref)
    {
        return TGS_POS_Promo_Store::consume($branch, $lines, 'bh10:' . $ref, ['source' => 'bh10', 'force' => true, 'own_tx' => true]);
    }
}
