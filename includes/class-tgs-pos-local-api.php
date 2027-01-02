<?php
// [2026-12-24 Võ Hoàng] G5 — nền chung cho REST ghi gốc ở WP của shop nguồn `local` (quyền bán, khuôn trả lời, bảng) (đóng góp)
/**
 * NỀN CHUNG CHO "POS LOCAL API" (kế hoạch KE-HOACH-DOC-LAP-KE-TOAN §4.1–4.2, G5; ADR G0).
 *
 * Shop có tgs_pos_source_mode = `local` (TGS_POS_Source_Mode; mặc định `ketoan`, chỉ quản trị mạng đổi) ghi gốc chứng từ bán ở WP.
 * Lớp này gom ba thứ mọi route ghi gốc dùng chung:
 *
 *  1. QUYỀN BÁN khi kế toán chết (quyết định anh Hoàng 24/12 ý 4): WP tự cấp quyền "pos:sell" theo luật quyền chung của site — đã đăng
 *     nhập + nonce wp_rest + TGS_POS_Permission::site_access_error() (SEC-01/02/03/07, cùng luật vỏ /pos/ dùng để phát vé pos:sell cho
 *     kế toán). Không cần vé / phiên Core. Shop đang `ketoan` → 409 POS_SOURCE_KETOAN (đường cũ vẫn đi kế toán như trước).
 *  2. KHUÔN TRẢ LỜI như module pos của kế toán: { ok: true, data } / { ok: false, error: { code, message, details } } (React client.ts).
 *  3. BẢNG của G5 (mỗi blog): bộ đếm số, dải số theo máy, số đã dùng, đơn ghi gốc (idempotency), ca, outbox — dựng ngoài giao dịch
 *     (CREATE TABLE ngầm commit) một lần mỗi phiên bản lược đồ.
 *
 * P-0: chỉ ở tgs_pos, không gọi tsm / cầu nối / kế toán. Tắt kế toán, tắt cầu nối, tắt tsm → các route này vẫn chạy.
 */

if (!defined('ABSPATH')) {
    exit;
}

final class TGS_POS_Local_Api
{
    const NS = 'tgs-pos/v1';
    /** Tăng khi đổi lược đồ bảng G5 (dbDelta chạy lại một lần). */
    const SCHEMA_VERSION = '2026-12-27.1'; // 12-27.1: device_seen + offline_flags (G9a chặn lạm dụng dấu bán mất mạng); 12-26.1: local_orders.offline_at + review (G9a đơn bán lúc máy mất mạng); 12-25.2: local_returns + return_approvals + local_orders.offset_in (G8 hoàn / đổi); .3: outbox.waits (lượt chờ kế toán, không tính vào MAX_ATTEMPTS); 12-25.1: local_orders.status + payments (G8 QR)
    const SCHEMA_OPTION = 'tgs_pos_local_schema';
    const ERR_SOURCE = 'POS_SOURCE_KETOAN';

    /**
     * Cổng quyền của mọi route ghi gốc: đăng nhập + nonce + luật quyền POS của site + shop đang ở nguồn `local`.
     * @param WP_REST_Request $req
     * @return true|WP_Error
     */
    public static function can_sell($req)
    {
        if (!is_user_logged_in()) {
            return new WP_Error('rest_forbidden', 'Chưa đăng nhập.', ['status' => 401]);
        }
        $nonce = is_object($req) && method_exists($req, 'get_header') ? (string) $req->get_header('x_wp_nonce') : '';
        // [2027-01-02 Võ Hoàng] G11 bước 2: app máy tính xác thực bằng token thiết bị (header riêng, không CSRF được) thay cookie + nonce.
        // Không có token → kiểm nonce như cũ (web POS không đổi).
        $device = class_exists('TGS_POS_Device_Token') && TGS_POS_Device_Token::authenticated();
        if (!$device && ($nonce === '' || !wp_verify_nonce($nonce, 'wp_rest'))) {
            return new WP_Error('rest_cookie_invalid_nonce', 'Thiếu hoặc sai nonce.', ['status' => 403]);
        }
        if (class_exists('TGS_POS_Rest_Guard')) {
            $denied = TGS_POS_Rest_Guard::site_denied();
            if ($denied) return $denied;
        } elseif (class_exists('TGS_POS_Permission') && method_exists('TGS_POS_Permission', 'site_access_error')) {
            $denied = TGS_POS_Permission::site_access_error();
            if ($denied) return $denied;
        }
        // Máy bán gửi X-Branch (client.ts send): khác mã chi nhánh của shop đang mở → không có đường ghi sang shop khác.
        $xb = is_object($req) && method_exists($req, 'get_header') ? trim((string) $req->get_header('x_branch')) : '';
        if ($xb !== '' && strcasecmp($xb, self::branch_code()) !== 0) {
            return new WP_Error('POS-AUTH-FORBIDDEN_BRANCH', 'Mã chi nhánh không phải của cửa hàng đang mở.', ['status' => 403]);
        }
        if (!self::is_local()) {
            return new WP_Error(self::ERR_SOURCE, 'Cửa hàng đang ghi đơn ở phần mềm kế toán (nguồn ketoan).', ['status' => 409]);
        }
        return true;
    }

    public static function is_local($blog_id = null)
    {
        return class_exists('TGS_POS_Source_Mode') && TGS_POS_Source_Mode::is_local($blog_id);
    }

    /** { ok: true, data } như module pos của kế toán; không đệm. */
    public static function ok($data, $status = 200, array $headers = [])
    {
        $res = new WP_REST_Response(['ok' => true, 'data' => $data], $status);
        $res->header('Cache-Control', 'no-store');
        $res->header('X-TGS-POS-Source', 'wp-local');
        foreach ($headers as $k => $v) $res->header($k, $v);
        return $res;
    }

    /** Lỗi nghiệp vụ: giữ code / message của WP (ma trận bảo mật đọc) + khuôn kế toán { ok:false, error:{ code, message, details } }. */
    public static function fail($code, $message, $status = 422, $details = null)
    {
        $error = ['code' => (string) $code, 'message' => (string) $message];
        if ($details !== null) $error['details'] = $details;
        $res = new WP_REST_Response(['code' => (string) $code, 'message' => (string) $message, 'data' => ['status' => (int) $status], 'ok' => false, 'error' => $error], (int) $status);
        $res->header('Cache-Control', 'no-store');
        return $res;
    }

    /** Mã máy bán: thân `deviceId` (client.ts withDeviceId) hoặc header X-Device-Id; chữ / số / . _ - tối đa 64. */
    public static function device_id($req, $body = null)
    {
        $raw = is_array($body) && isset($body['deviceId']) && is_string($body['deviceId']) ? $body['deviceId'] : (string) $req->get_header('x_device_id');
        $raw = trim($raw);
        return preg_match('/^[A-Za-z0-9._:-]{1,64}$/', $raw) ? $raw : '';
    }

    /** Thân JSON của yêu cầu (mảng) hoặc null. */
    public static function body($req)
    {
        $b = json_decode((string) $req->get_body(), true);
        return is_array($b) ? $b : null;
    }

    /** Mã chi nhánh của shop đang mở (cùng nguồn vỏ /pos/ và API đọc G3). */
    public static function branch_code()
    {
        if (class_exists('TGS_POS_Doc_Lap_Rest')) return TGS_POS_Doc_Lap_Rest::branch_code();
        if (class_exists('TGS_POS_React_Shell') && method_exists('TGS_POS_React_Shell', 'branch_code')) return (string) TGS_POS_React_Shell::branch_code();
        return trim((string) get_option('tgs_pos_branch_code', ''));
    }

    /** Ngày bán theo giờ của site (Y-m-d). */
    public static function today()
    {
        return current_time('Y-m-d');
    }

    public static function table($name)
    {
        global $wpdb;
        return $wpdb->prefix . 'tgs_pos_' . $name;
    }

    /** Bảng G5 đã có ở blog đang đứng (đọc, không tạo — đường đọc của shop ketoan không dựng bảng). */
    public static function has_table($name)
    {
        global $wpdb;
        $t = self::table($name);
        return $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($t))) === $t;
    }

    /** Dựng / nâng bảng G5 của blog đang đứng (ngoài giao dịch). */
    public static function ensure_schema()
    {
        if (get_option(self::SCHEMA_OPTION) === self::SCHEMA_VERSION) return;
        global $wpdb;
        $c = $wpdb->get_charset_collate();
        $t = static function ($n) { return self::table($n); };
        $sql = [
            // Bộ đếm số phiếu theo loại × kỳ. Dạng mã shop: một kỳ 'all', không bao giờ đặt lại theo năm (chốt 24/12 ý 1); dạng HD: kỳ = năm
            // (xem TGS_POS_Local_Sequence).
            "CREATE TABLE {$t('counters')} (
                kind varchar(16) NOT NULL,
                period varchar(8) NOT NULL,
                last_no bigint unsigned NOT NULL DEFAULT 0,
                updated_at datetime NOT NULL,
                PRIMARY KEY  (kind, period)
            ) {$c};",
            // Dải số cấp cho từng máy (giữ 200 số, hết hạn sau 7 ngày — chốt 24/12).
            "CREATE TABLE {$t('code_ranges')} (
                range_id bigint unsigned NOT NULL AUTO_INCREMENT,
                kind varchar(16) NOT NULL,
                period varchar(8) NOT NULL,
                device_id varchar(64) NOT NULL,
                user_id bigint unsigned NOT NULL DEFAULT 0,
                no_from bigint unsigned NOT NULL,
                no_to bigint unsigned NOT NULL,
                code_from varchar(32) NOT NULL,
                code_to varchar(32) NOT NULL,
                business_date date NOT NULL,
                issued_at datetime NOT NULL,
                expires_at datetime NOT NULL,
                PRIMARY KEY  (range_id),
                KEY device_live (device_id, kind, expires_at),
                KEY kind_no (kind, period, no_from)
            ) {$c};",
            // Số đã dùng: một số chỉ một đơn (khoá chính = mã).
            "CREATE TABLE {$t('code_uses')} (
                code varchar(32) NOT NULL,
                kind varchar(16) NOT NULL,
                order_id varchar(64) NOT NULL,
                device_id varchar(64) NOT NULL DEFAULT '',
                range_id bigint unsigned NOT NULL DEFAULT 0,
                used_at datetime NOT NULL,
                PRIMARY KEY  (code),
                KEY order_id (order_id)
            ) {$c};",
            // Đơn ghi gốc ở WP (TGS_POS_Local_Orders): một id đơn một dòng — gửi trùng trả lại đúng phản hồi đã lưu (khoá idempotency).
            "CREATE TABLE {$t('local_orders')} (
                order_id varchar(64) NOT NULL,
                idem_key varchar(100) NOT NULL DEFAULT '',
                request_hash char(64) NOT NULL DEFAULT '',
                code varchar(32) NOT NULL,
                device_id varchar(64) NOT NULL DEFAULT '',
                user_id bigint unsigned NOT NULL DEFAULT 0,
                shift_id varchar(64) NOT NULL DEFAULT '',
                business_date date NOT NULL,
                total bigint NOT NULL DEFAULT 0,
                cash_in bigint NOT NULL DEFAULT 0,
                offset_in bigint NOT NULL DEFAULT 0,
                status varchar(20) NOT NULL DEFAULT 'completed',
                payments text NULL,
                ledger_sale_id bigint unsigned NOT NULL DEFAULT 0,
                response longtext NOT NULL,
                created_at datetime NOT NULL,
                offline_at datetime NULL,
                review varchar(20) NOT NULL DEFAULT '',
                PRIMARY KEY  (order_id),
                UNIQUE KEY code (code),
                KEY shift_id (shift_id),
                KEY business_date (business_date),
                KEY review (review)
            ) {$c};",
            // [2026-12-27 Võ Hoàng] G9a — nhịp kết nối của máy (TGS_POS_Local_Heartbeat): một dòng / máy / 30 giây có gọi WP thành công (đóng góp)
            "CREATE TABLE {$t('device_seen')} (
                device_id varchar(64) NOT NULL,
                bucket int unsigned NOT NULL,
                PRIMARY KEY  (device_id, bucket),
                KEY bucket (bucket)
            ) {$c};",
            // G9a — đơn gắn dấu bán mất mạng mà máy KHÔNG mất kết nối lúc đó (kiểm chặt như đơn có mạng); đối soát báo offline_flag_rejected.
            "CREATE TABLE {$t('offline_flags')} (
                flag_id bigint unsigned NOT NULL AUTO_INCREMENT,
                order_id varchar(64) NOT NULL,
                device_id varchar(64) NOT NULL DEFAULT '',
                user_id bigint unsigned NOT NULL DEFAULT 0,
                offline_at datetime NOT NULL,
                reason varchar(32) NOT NULL,
                outcome varchar(16) NOT NULL DEFAULT '',
                created_at datetime NOT NULL,
                PRIMARY KEY  (flag_id),
                UNIQUE KEY order_reason (order_id, reason),
                KEY created_at (created_at)
            ) {$c};",
            // Hộp thư đi (G6): chứng từ gốc chờ gửi kế toán; ghi CÙNG giao dịch với sổ. Một chứng từ một dòng / chủ đề.
            "CREATE TABLE {$t('outbox')} (
                outbox_id bigint unsigned NOT NULL AUTO_INCREMENT,
                topic varchar(32) NOT NULL,
                ref_id varchar(64) NOT NULL,
                ref_code varchar(32) NOT NULL DEFAULT '',
                payload longtext NOT NULL,
                status varchar(16) NOT NULL DEFAULT 'pending',
                attempts int unsigned NOT NULL DEFAULT 0,
                waits int unsigned NOT NULL DEFAULT 0,
                next_at datetime NOT NULL,
                last_error text NULL,
                receipt longtext NULL,
                created_at datetime NOT NULL,
                sent_at datetime NULL,
                PRIMARY KEY  (outbox_id),
                UNIQUE KEY topic_ref (topic, ref_id),
                KEY status_next (status, next_at)
            ) {$c};",
            // [2026-12-25 Võ Hoàng] G8 — phiếu trả / đổi ghi gốc ở WP (TGS_POS_Local_Returns): một id phiếu một dòng, gửi trùng trả lại phản hồi cũ (đóng góp)
            "CREATE TABLE {$t('local_returns')} (
                return_id varchar(64) NOT NULL,
                request_hash char(64) NOT NULL DEFAULT '',
                code varchar(32) NOT NULL,
                order_id varchar(64) NOT NULL,
                exchange_order_id varchar(64) NOT NULL DEFAULT '',
                approval_id varchar(64) NOT NULL DEFAULT '',
                user_id bigint unsigned NOT NULL DEFAULT 0,
                shift_id varchar(64) NOT NULL DEFAULT '',
                business_date date NOT NULL,
                refund_method varchar(32) NOT NULL DEFAULT '',
                refund_total bigint NOT NULL DEFAULT 0,
                refund_cash bigint NOT NULL DEFAULT 0,
                line_items longtext NOT NULL,
                ledger_return_id bigint unsigned NOT NULL DEFAULT 0,
                response longtext NOT NULL,
                created_at datetime NOT NULL,
                PRIMARY KEY  (return_id),
                UNIQUE KEY code (code),
                KEY order_id (order_id),
                KEY shift_id (shift_id),
                KEY business_date (business_date)
            ) {$c};",
            // G8 — yêu cầu trả quá hạn ở shop nguồn `local`: người có vai trò duyệt (TGS_POS_Local_Return_Approvers), không phải người gửi.
            "CREATE TABLE {$t('return_approvals')} (
                approval_id varchar(64) NOT NULL,
                request_hash char(64) NOT NULL DEFAULT '',
                order_id varchar(64) NOT NULL,
                status varchar(16) NOT NULL DEFAULT 'pending',
                line_items longtext NOT NULL,
                refund_method varchar(32) NOT NULL DEFAULT '',
                refund_total bigint NOT NULL DEFAULT 0,
                reason varchar(500) NOT NULL DEFAULT '',
                note text NULL,
                deadline date NULL,
                snapshot longtext NOT NULL,
                requested_by bigint unsigned NOT NULL DEFAULT 0,
                requested_name varchar(191) NOT NULL DEFAULT '',
                requested_at datetime NOT NULL,
                decided_by bigint unsigned NOT NULL DEFAULT 0,
                decided_name varchar(191) NOT NULL DEFAULT '',
                decided_at datetime NULL,
                decision_note varchar(500) NOT NULL DEFAULT '',
                reject_reason varchar(500) NOT NULL DEFAULT '',
                return_id varchar(64) NOT NULL DEFAULT '',
                used_at datetime NULL,
                PRIMARY KEY  (approval_id),
                KEY order_status (order_id, status),
                KEY status (status)
            ) {$c};",
            // Ca bán của shop nguồn `local` (chốt 24/12 ý 5: chốt ca ở WP). open_slot = 1 khi mở, NULL khi đã chốt: khoá duy nhất → một ca mở / shop.
            "CREATE TABLE {$t('shifts')} (
                shift_id varchar(64) NOT NULL,
                status varchar(8) NOT NULL DEFAULT 'open',
                open_slot tinyint unsigned NULL DEFAULT 1,
                user_id bigint unsigned NOT NULL DEFAULT 0,
                cashier varchar(191) NOT NULL DEFAULT '',
                business_date date NOT NULL,
                opened_at datetime NOT NULL,
                opening_cash bigint NOT NULL DEFAULT 0,
                closed_at datetime NULL,
                closed_by bigint unsigned NOT NULL DEFAULT 0,
                counted_cash bigint NULL,
                expected_cash bigint NULL,
                forced tinyint unsigned NOT NULL DEFAULT 0,
                note text NULL,
                report longtext NULL,
                PRIMARY KEY  (shift_id),
                UNIQUE KEY open_slot (open_slot),
                KEY opened_at (opened_at)
            ) {$c};",
        ];
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        foreach ($sql as $q) dbDelta($q);
        update_option(self::SCHEMA_OPTION, self::SCHEMA_VERSION, true);
    }

    /** Ngày (Y-m-d) hợp lệ hoặc ''. */
    public static function date_or_empty($v)
    {
        return is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && checkdate((int) substr($v, 5, 2), (int) substr($v, 8, 2), (int) substr($v, 0, 4)) ? $v : '';
    }

    /** Thời điểm UTC dạng ISO 8601 (…Z) từ datetime MySQL UTC. */
    public static function iso_utc($mysql_utc)
    {
        $ts = strtotime($mysql_utc . ' UTC');
        return $ts ? gmdate('Y-m-d\TH:i:s\Z', $ts) : '';
    }
}
