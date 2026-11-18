<?php
/**
 * Nhận sự kiện máy bán từ phần mềm kế toán (app Core `tgs-wp`, webhook ký HMAC) → ghi BẢN SAO một chiều vào local_ledger
 * của đúng shop (D17: kế toán là nơi ghi duy nhất; WP chỉ giữ bản sao cho báo cáo shop, tồn, hoá đơn điện tử).
 *
 * `POST /wp-json/tgs-pos/v1/ketoan-events` — thân là phong bì sự kiện của Core (BIZCITY-EVENT §7a):
 *   { id, type, version, tenantId, occurredAt, subject, actor, data }
 * Header:
 *   - Bizcity-Signature: t=<giây>,v1=<hex HMAC-SHA256(bí mật, "<t>.<thân>")>; lệch quá 5 phút thì từ chối.
 *   - Idempotency-Key: id sự kiện (Core giao lại tối đa 10 lần) — sự kiện đã ghi thì trả lại kết quả cũ.
 * Bí mật: TGS_KETOAN_WEBHOOK_SECRET (wp-config) = `webhookSecret` Core trả MỘT LẦN khi kết nối app `tgs-wp` ở đơn vị.
 *
 * Loại sự kiện:
 *   - pos.order.recorded  → TGS_POS_Order_Mapper::to_mirror + TGS_POS_Ledger_Mirror::apply (bản số = data.version, khoá pg:<id đơn>;
 *     đơn đổi sau khi lập — xác nhận QR, người mua hoá đơn — phát lại với số lớn hơn, ghi đè cùng local_ledger_id).
 *   - pos.order.cancelled → cùng đơn, bản số = data.version, `deleted: true` (xoá mềm các phiếu đã ghi); đơn chưa có bản sao thì bỏ qua.
 *   - pos.return.recorded → chưa có bộ ánh xạ phiếu trả: lưu hàng chờ (trạng thái `queued`) để ghi sau.
 * Shop nhận: shop bật POS React có mã chi nhánh (TGS_POS_React_Shell::branch_code) = data.branchCode.
 *
 * Mọi sự kiện ghi vào bảng {base_prefix}tgs_pos_ketoan_inbox (id sự kiện, loại, shop, trạng thái, lỗi) để tra và đối soát.
 * Lỗi ghi bản sao → trả 5xx: Core thử lại, hết lượt thì "dead" (xem ở Hệ thống → Sự kiện, phát lại sau khi sửa).
 */

if (!defined('ABSPATH')) {
    exit;
}

final class TGS_POS_Ketoan_Events
{
    const ROUTE_NS = 'tgs-pos/v1';
    const MAX_SKEW = 300;
    const TYPES = ['pos.order.recorded', 'pos.order.cancelled', 'pos.return.recorded'];
    /** Mã phương thức thanh toán của kế toán → mã POS WP (mapper, phiếu thu). Mã khác giữ nguyên. */
    const METHODS = ['TM' => 'cash', 'CK' => 'transfer', 'THE' => 'card'];
    const METHOD_NAMES = ['cash' => 'Tiền mặt', 'transfer' => 'Chuyển khoản', 'card' => 'Thẻ'];

    public static function init()
    {
        add_action('rest_api_init', [__CLASS__, 'routes']);
    }

    public static function routes()
    {
        register_rest_route(self::ROUTE_NS, '/ketoan-events', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'handle'],
            'permission_callback' => [__CLASS__, 'verify'],
        ]);
    }

    public static function secret()
    {
        return defined('TGS_KETOAN_WEBHOOK_SECRET') ? (string) TGS_KETOAN_WEBHOOK_SECRET : '';
    }

    /** Chữ ký như Core: `t=<giây>,v1=<hex>`. */
    public static function sign($timestamp, $body, $secret = null)
    {
        return 't=' . $timestamp . ',v1=' . hash_hmac('sha256', $timestamp . '.' . $body, $secret ?? self::secret());
    }

    /** @param WP_REST_Request $request */
    public static function verify($request)
    {
        $secret = self::secret();
        if ($secret === '') {
            return new WP_Error('tgs_ketoan_no_secret', 'Chưa cấu hình TGS_KETOAN_WEBHOOK_SECRET', ['status' => 503]);
        }
        $parts = [];
        foreach (explode(',', (string) $request->get_header('bizcity_signature')) as $kv) {
            $p = explode('=', trim($kv), 2);
            if (count($p) === 2) $parts[$p[0]] = $p[1];
        }
        $ts = (string) ($parts['t'] ?? '');
        $v1 = strtolower((string) ($parts['v1'] ?? ''));
        if (!ctype_digit($ts) || $v1 === '') {
            return new WP_Error('tgs_ketoan_unsigned', 'Thiếu chữ ký', ['status' => 401]);
        }
        if (abs(time() - (int) $ts) > self::MAX_SKEW) {
            return new WP_Error('tgs_ketoan_expired', 'Chữ ký quá hạn (lệch giờ > 5 phút)', ['status' => 401]);
        }
        if (!hash_equals(hash_hmac('sha256', $ts . '.' . $request->get_body(), $secret), $v1)) {
            return new WP_Error('tgs_ketoan_bad_signature', 'Sai chữ ký', ['status' => 401]);
        }
        return true;
    }

    /** @param WP_REST_Request $request */
    public static function handle($request)
    {
        $evt = json_decode($request->get_body(), true);
        if (!is_array($evt) || !is_string($evt['id'] ?? null) || !is_string($evt['type'] ?? null) || !is_array($evt['data'] ?? null)) {
            return new WP_Error('tgs_ketoan_bad_body', 'Thân không phải sự kiện', ['status' => 422]);
        }
        $id = substr($evt['id'], 0, 64);
        self::ensure_inbox();
        $done = self::inbox_get($id);
        if ($done && in_array($done->status, ['applied', 'skipped', 'queued'], true)) {
            return rest_ensure_response(['eventId' => $id, 'status' => $done->status, 'replayed' => true]);
        }
        $result = self::process($evt);
        $status = is_wp_error($result) ? 'failed' : $result['status'];
        self::inbox_put($id, $evt, $status, is_wp_error($result) ? $result->get_error_message() : null, is_wp_error($result) ? null : ($result['blog_id'] ?? null));
        if (is_wp_error($result)) {
            $data = $result->get_error_data();
            $code = is_array($data) && isset($data['status']) ? (int) $data['status'] : 500;
            // Lỗi dữ liệu (mã hàng lạ, shop chưa nối…) vẫn trả 5xx để Core giữ sự kiện ở dead → sửa xong phát lại được.
            return new WP_Error($result->get_error_code(), $result->get_error_message(), ['status' => $code >= 500 ? $code : 500, 'cause' => $code]);
        }
        return rest_ensure_response(['eventId' => $id] + $result);
    }

    /** @return array{status: string, blog_id?: int, ledgerIds?: array}|WP_Error */
    public static function process(array $evt)
    {
        $type = (string) $evt['type'];
        $data = (array) $evt['data'];
        if (!in_array($type, self::TYPES, true)) {
            return ['status' => 'skipped', 'reason' => 'Loại sự kiện không xử lý: ' . $type];
        }
        $blog_id = self::blog_for_branch((string) ($data['branchCode'] ?? ''));
        if ($blog_id <= 0) {
            return new WP_Error('tgs_ketoan_no_shop', 'Không có shop bật POS React mang mã chi nhánh ' . ($data['branchCode'] ?? '?'), ['status' => 409]);
        }
        if ($type === 'pos.return.recorded') {
            // [2026-11-18 Võ Hoàng] NGHIEM-THU — NT-BH-027: chưa ghi bản sao phiếu trả nhưng vẫn nâng bộ đếm hoàn 'bt' của website (đóng góp)
            self::raise_bt_code($blog_id, (string) ($data['code'] ?? ''));
            return ['status' => 'queued', 'blog_id' => $blog_id, 'reason' => 'Phiếu trả chưa có bộ ánh xạ bản sao — chờ ghi sau'];
        }
        $order = is_array($data['order'] ?? null) ? $data['order'] : null;
        if (!$order) {
            return new WP_Error('tgs_ketoan_bad_body', 'Sự kiện thiếu bản chụp đơn', ['status' => 422]);
        }
        $cancel = $type === 'pos.order.cancelled';
        if ($cancel && !self::has_mirror($blog_id, (string) $order['id'])) {
            return ['status' => 'skipped', 'blog_id' => $blog_id, 'reason' => 'Đơn chưa có bản sao — không có gì để xoá'];
        }
        if ($cancel) $order['status'] = 'completed';
        $order['payment'] = self::wp_payment((array) ($order['payment'] ?? []));

        $switched = is_multisite() && get_current_blog_id() !== $blog_id;
        if ($switched) switch_to_blog($blog_id);
        try {
            $doc = TGS_POS_Order_Mapper::to_mirror($order, [
                'blog_id' => $blog_id,
                'user_id' => self::cashier_id((string) ($data['cashier']['name'] ?? '')),
                'sale_source_name' => (string) ($order['saleSource'] ?? ''),
                'payment_names' => self::METHOD_NAMES,
                'entity' => 'order',
                // Phiên bản đơn ở kế toán (tăng khi xác nhận QR, lưu người mua hoá đơn, huỷ): bản cũ đến sau thì apply() bỏ qua.
                'version' => max(1, (int) ($data['version'] ?? ($cancel ? 2 : 1))),
            ]);
        } finally {
            if ($switched) restore_current_blog();
        }
        if (is_wp_error($doc)) return $doc;
        if ($cancel) $doc['deleted'] = true;
        $res = TGS_POS_Ledger_Mirror::apply($doc);
        if (is_wp_error($res)) return $res;
        return ['status' => $res['skipped'] ? 'skipped' : 'applied', 'blog_id' => $blog_id, 'ledgerIds' => $res['ledger_ids']];
    }

    /** Nâng bộ đếm 'bt' của shop lên ≥ số của mã phiếu React (NT-BH-027) — chỉ nâng, mã khác dãy bỏ qua. */
    private static function raise_bt_code($blog_id, $code)
    {
        if ($code === '' || !class_exists('TGS_POS_Sale_Code') || !method_exists('TGS_POS_Sale_Code', 'raise_bt_from_code')) {
            return;
        }
        $switched = is_multisite() && get_current_blog_id() !== (int) $blog_id;
        if ($switched) switch_to_blog((int) $blog_id);
        try {
            TGS_POS_Sale_Code::raise_bt_from_code($code);
        } finally {
            if ($switched) restore_current_blog();
        }
    }

    /** Shop bật React có mã chi nhánh trùng (không phân biệt hoa thường). */
    public static function blog_for_branch($code)
    {
        $code = strtoupper(trim($code));
        if ($code === '') return 0;
        $blogs = is_multisite() ? array_map('intval', get_sites(['fields' => 'ids', 'number' => 0])) : [get_current_blog_id()];
        foreach ($blogs as $b) {
            if (!TGS_POS_React_Shell::is_react($b)) continue;
            if (strtoupper((string) TGS_POS_React_Shell::branch_code($b)) === $code) return $b;
        }
        return 0;
    }

    /** Thu ngân: người dùng của shop có tên hiển thị (hoặc tên đăng nhập) đúng tên trên vé — một người duy nhất, không thì 0. */
    private static function cashier_id($name)
    {
        $name = trim($name);
        if ($name === '') return 0;
        foreach (['display_name', 'user_login'] as $col) {
            $ids = get_users(['blog_id' => get_current_blog_id(), 'search' => $name, 'search_columns' => [$col === 'display_name' ? 'display_name' : 'user_login'], 'fields' => 'ID', 'number' => 2]);
            if (count($ids) === 1) return (int) $ids[0];
        }
        return 0;
    }

    private static function wp_payment(array $p)
    {
        $m = static function ($x) { return self::METHODS[$x] ?? $x; };
        if (isset($p['mode']) && $p['mode'] !== 'split') $p['mode'] = $m((string) $p['mode']);
        if (isset($p['parts']) && is_array($p['parts'])) {
            foreach ($p['parts'] as $i => $part) {
                if (is_array($part) && isset($part['method'])) $p['parts'][$i]['method'] = $m((string) $part['method']);
            }
        }
        return $p;
    }

    private static function has_mirror($blog_id, $pg_id)
    {
        global $wpdb;
        $t = $wpdb->get_blog_prefix($blog_id) . 'tgs_pos_mirror';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) !== $t) return false;
        return (bool) $wpdb->get_var($wpdb->prepare("SELECT 1 FROM {$t} WHERE pg_id = %s LIMIT 1", $pg_id));
    }

    /* ---------------- Hàng nhận ---------------- */

    private static function inbox_table()
    {
        global $wpdb;
        return $wpdb->base_prefix . 'tgs_pos_ketoan_inbox';
    }

    private static function ensure_inbox()
    {
        global $wpdb;
        static $ok = false;
        if ($ok) return;
        $t = self::inbox_table();
        $wpdb->query("CREATE TABLE IF NOT EXISTS {$t} (
            event_id VARCHAR(64) NOT NULL PRIMARY KEY,
            type VARCHAR(64) NOT NULL,
            subject VARCHAR(128) NULL,
            blog_id BIGINT NULL,
            status VARCHAR(16) NOT NULL,
            error TEXT NULL,
            body LONGTEXT NOT NULL,
            attempts INT NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            KEY status_type (status, type)
        ) {$wpdb->get_charset_collate()}");
        $ok = true;
    }

    private static function inbox_get($id)
    {
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare('SELECT status FROM ' . self::inbox_table() . ' WHERE event_id = %s', $id));
    }

    private static function inbox_put($id, array $evt, $status, $error, $blog_id)
    {
        global $wpdb;
        $now = current_time('mysql');
        $wpdb->query($wpdb->prepare(
            'INSERT INTO ' . self::inbox_table() . ' (event_id, type, subject, blog_id, status, error, body, attempts, created_at, updated_at)
             VALUES (%s, %s, %s, %d, %s, %s, %s, 1, %s, %s)
             ON DUPLICATE KEY UPDATE status = VALUES(status), error = VALUES(error), blog_id = VALUES(blog_id), attempts = attempts + 1, updated_at = VALUES(updated_at)',
            $id, (string) $evt['type'], substr((string) ($evt['subject'] ?? ''), 0, 128), (int) $blog_id, $status, (string) $error,
            wp_json_encode($evt, JSON_UNESCAPED_UNICODE), $now, $now
        ));
    }
}

TGS_POS_Ketoan_Events::init();
