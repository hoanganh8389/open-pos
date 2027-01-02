<?php
// [2027-01-02 Võ Hoàng] G9c — hàng chờ hoá đơn điện tử khi mất mạng của shop nguồn `local` (chốt anh Hoàng Q4 + 02/01/2027) (đóng góp)
/**
 * HÀNG CHỜ HOÁ ĐƠN ĐIỆN TỬ (kế hoạch KE-HOACH-DOC-LAP-KE-TOAN §4.3 "Hoá đơn điện tử khi mất kết nối", G9c, M7, UAT T7).
 *
 * Chỉ chạy khi shop ở nguồn `local` VÀ công tắc theo shop `tgs_pos_einvoice_queue` bật (mặc định TẮT). Tắt → hành vi như hôm nay:
 * phát hành lỗi thì báo lỗi, thu ngân gửi lại ở màn Danh sách gửi thuế / Đơn hàng.
 *
 *  1. Có mạng: phát hành ngay như hôm nay (không đổi đường phát hành, không đổi plugin tgs-viettel-invoice).
 *  2. Website không tới được Viettel (mọi lời gọi /InvoiceAPI/ của lượt phát hành lỗi mạng / quá giờ / 5xx, xem watch_http): REST
 *     /einvoice/{id}/issue|retry (TGS_POS_Einvoice_Rest) không trả lỗi mà xếp hoá đơn vào hàng chờ, trả { queued: true }.
 *     Máy không tới được website: máy giữ hàng chờ trên máy, có mạng lại thì gửi POST /einvoice/queue (TGS_POS_Einvoice_Queue_Rest).
 *  3. Bộ chạy nền (WP-Cron đơn, như hộp thư đi) tự phát hành hàng chờ `auto` khi còn trong ngày bán (trước mốc cuối ngày, mặc định 23:59
 *     giờ site, khai theo shop) — Viettel tự ghi ngày lập = hôm nay = ngày bán. Nhật ký: ngày bán, ngày lập, ngày phát hành, lý do "mất mạng".
 *  4. Qua mốc cuối ngày chưa phát hành được (hoặc đơn gửi bù có ngày bán trước hôm nay): chuyển `ketoan` = "Hàng chờ hoá đơn — kế toán",
 *     KHÔNG tự phát hành nữa. Người có quyền (vai trò chọn ở màn mạng POS React) phát hành tay từng hoá đơn / theo lô, BẮT BUỘC lý do;
 *     nhật ký ghi ai, lúc nào, lý do, ngày bán, ngày lập, ngày phát hành. Hàng chờ kế toán không tự điền ngày: ngày lập theo CÀI ĐẶT
 *     "ngày lập hoá đơn" (lap_mode): `sale_date` (MẶC ĐỊNH — ngày lập = ngày bán, ký / phát hành sau) | `issue_date` (ngày lập = ngày
 *     phát hành). Kế toán trưởng chưa trả lời (02/01/2027) nên để đổi được.
 *     Nguồn cài đặt theo luật "mọi cài đặt ở open-ketoan": ô `invoiceDateMode` của chi nhánh trong bản kéo cài đặt hoá đơn điện tử từ
 *     kế toán (plugin Viettel, site option tgs_viettel_ketoan_pull_<blog>, khoá `row`) — kế toán CHƯA có ô này (02/01/2027); chưa có thì
 *     TẠM dùng tuỳ chọn mạng `tgs_pos_einvoice_lap_mode` (quản trị mạng đổi ở màn POS React). Bộ lọc tgs_pos_einvoice_lap_mode chạy cuối.
 *     `sale_date` và ngày bán ≠ hôm nay: thân createInvoice gửi Viettel mang generalInvoiceInfo.invoiceIssuedDate = giờ bán (mili-giây),
 *     gắn qua bộ lọc WP `http_request_args` chỉ trong lượt phát hành của hàng chờ (không sửa plugin).
 *  5. Đối soát hằng đêm (TGS_POS_Local_Reconcile) chỉ BÁO, không tự xử lý: einvoice_queue_period (hoá đơn còn chờ mà ngày bán đã qua
 *     mốc cuối tháng / quý), einvoice_date_rejected (nhà cung cấp từ chối vì ngày lập sớm hơn hoá đơn trước).
 *
 * Bảng (mỗi blog): {prefix}tgs_pos_einvoice_queue (một dòng / phiếu bán) + {prefix}tgs_pos_einvoice_queue_log (nhật ký).
 * P-0: chỉ ở tgs_pos + plugin Viettel (class_exists); không gọi kế toán / cầu nối / tsm.
 */

if (!defined('ABSPATH')) {
    exit;
}

final class TGS_POS_Einvoice_Queue
{
    const OPT_ON = 'tgs_pos_einvoice_queue';
    const OPT_CUTOFF = 'tgs_pos_einvoice_cutoff';
    const OPT_ROLES = 'tgs_pos_einvoice_queue_roles';
    const OPT_LAP_MODE = 'tgs_pos_einvoice_lap_mode';
    const OPT_SETTINGS_LOG = 'tgs_pos_einvoice_queue_settings_log';
    const SCHEMA_OPTION = 'tgs_pos_einvoice_queue_schema';
    const SCHEMA_VERSION = '2027-01-02.1';
    const HOOK = 'tgs_pos_einvoice_queue_tick';
    const PAGE = 'tgs-pos-einvoice-queue';
    const MANUAL = 'tgs_pos_einvoice_queue_issue';
    const SAVE = 'tgs_pos_einvoice_queue_save';
    const DEFAULT_CUTOFF = '23:59';
    const SALE_DATE = 'sale_date';
    const ISSUE_DATE = 'issue_date';
    const LAP_MODES = [self::SALE_DATE, self::ISSUE_DATE];
    const AUTO = 'auto';
    const KETOAN = 'ketoan';
    const ISSUED = 'issued';
    const BATCH = 20;
    const REASON_MIN = 3;
    const LOG_KEEP = 100;

    /** Lượt phát hành hiện tại có lời gọi /InvoiceAPI/ nào không tới được Viettel / có lời gọi nào Viettel trả lời. */
    private static $unreachable = false;
    private static $reached = false;
    private static $http_error = '';
    /** Ngày lập gắn vào createInvoice (mili-giây) trong lượt phát hành của hàng chờ; null = để Viettel ghi ngày phát hành. */
    private static $lap_ms = null;
    /** Chỉ cho test: thay "bây giờ" (Unix). */
    public static $now = null;

    public static function init()
    {
        add_action(self::HOOK, [__CLASS__, 'tick']);
        add_action('init', [__CLASS__, 'ensure_scheduled'], 31);
        add_action('http_api_debug', [__CLASS__, 'watch_http'], 10, 5);
        add_filter('http_request_args', [__CLASS__, 'inject_date'], 10, 2);
        add_action('admin_menu', [__CLASS__, 'admin_menu']);
        add_action('admin_post_' . self::MANUAL, [__CLASS__, 'handle_manual']);
        add_action('admin_post_' . self::SAVE, [__CLASS__, 'handle_save']); // chỉ quản trị mạng, không nopriv
        add_filter('tgs_pos_login_open_admin_pages', [__CLASS__, 'open_admin_page'], 10, 2);
    }

    private static function now()
    {
        return self::$now ?? time();
    }

    /* ------------------------------------------------------------------ */
    /* Công tắc + cài đặt                                                  */
    /* ------------------------------------------------------------------ */

    /** Công tắc theo shop (mặc định tắt). */
    public static function switch_on($blog_id = null)
    {
        $blog_id = $blog_id ? (int) $blog_id : (int) get_current_blog_id();
        $v = class_exists('TGS_POS_Site') ? TGS_POS_Site::opt($blog_id, self::OPT_ON, '') : get_option(self::OPT_ON, '');
        return (string) $v === '1';
    }

    /** Hàng chờ có hiệu lực ở shop: nguồn `local` + công tắc bật. */
    public static function active($blog_id = null)
    {
        return class_exists('TGS_POS_Local_Api') && TGS_POS_Local_Api::is_local($blog_id) && self::switch_on($blog_id);
    }

    /** Mốc cuối ngày của shop 'HH:MM' (giờ site); sai khuôn → 23:59. */
    public static function cutoff($blog_id = null)
    {
        $blog_id = $blog_id ? (int) $blog_id : (int) get_current_blog_id();
        $v = class_exists('TGS_POS_Site') ? (string) TGS_POS_Site::opt($blog_id, self::OPT_CUTOFF, '') : (string) get_option(self::OPT_CUTOFF, '');
        return self::valid_cutoff($v) ? $v : self::DEFAULT_CUTOFF;
    }

    public static function valid_cutoff($v)
    {
        return (bool) preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string) $v);
    }

    /**
     * Cài đặt "ngày lập hoá đơn" của shop: { mode: sale_date|issue_date, source: ketoan|wp }.
     * Kế toán có ô `invoiceDateMode` trong bản kéo cài đặt hoá đơn → dùng; chưa có (02/01/2027) → tuỳ chọn mạng (tạm), mặc định sale_date.
     */
    public static function lap_mode($blog_id = null)
    {
        $blog_id = $blog_id ? (int) $blog_id : (int) get_current_blog_id();
        $out = ['mode' => self::SALE_DATE, 'source' => 'wp'];
        $pull = get_site_option('tgs_viettel_ketoan_pull_' . $blog_id, []);
        $k = is_array($pull) && is_array($pull['row'] ?? null) ? self::norm_mode($pull['row']['invoiceDateMode'] ?? '') : '';
        if ($k !== '') {
            $out = ['mode' => $k, 'source' => 'ketoan'];
        } else {
            $w = self::norm_mode(get_site_option(self::OPT_LAP_MODE, ''));
            if ($w !== '') $out['mode'] = $w;
        }
        $f = self::norm_mode(apply_filters('tgs_pos_einvoice_lap_mode', $out['mode'], $blog_id));
        if ($f !== '' && $f !== $out['mode']) $out = ['mode' => $f, 'source' => 'filter'];
        return $out;
    }

    private static function norm_mode($v)
    {
        $v = strtolower(trim((string) $v));
        $alias = ['sale' => self::SALE_DATE, 'ngay_ban' => self::SALE_DATE, 'issue' => self::ISSUE_DATE, 'ngay_phat_hanh' => self::ISSUE_DATE];
        $v = $alias[$v] ?? $v;
        return in_array($v, self::LAP_MODES, true) ? $v : '';
    }

    public static function mode_text($mode)
    {
        return $mode === self::ISSUE_DATE ? 'ngày lập = ngày phát hành' : 'ngày lập = ngày bán (ký / phát hành sau)';
    }

    /** Vai trò được phát hành tay hàng chờ kế toán (tuỳ chọn mạng, mặc định rỗng = không ai). */
    public static function roles()
    {
        $v = get_site_option(self::OPT_ROLES, []);
        return is_array($v) ? array_values(array_unique(array_filter(array_map('sanitize_key', $v), 'strlen'))) : [];
    }

    /** Người dùng được phát hành tay ở shop $blog_id: vai trò ở shop đó thuộc danh sách. Quản trị mạng không tự có. */
    public static function allowed($user_id, $blog_id = null)
    {
        $user_id = (int) $user_id;
        $blog_id = $blog_id === null ? (int) get_current_blog_id() : (int) $blog_id;
        $ok = false;
        if ($user_id > 0 && get_userdata($user_id)) {
            $mine = (array) (new WP_User($user_id, '', $blog_id))->roles;
            $ok = (bool) array_intersect(array_map('strval', $mine), self::roles());
        }
        return (bool) apply_filters('tgs_pos_einvoice_queue_issuer', $ok, $user_id, $blog_id);
    }

    public static function can_change($user_id = null)
    {
        $user_id = $user_id === null ? (int) get_current_user_id() : (int) $user_id;
        if ($user_id <= 0) return false;
        return is_multisite() ? user_can($user_id, 'manage_network_options') : user_can($user_id, 'manage_options');
    }

    /**
     * Lưu cài đặt (chỉ quản trị mạng): $shops = [blog_id => ['on' => bool, 'cutoff' => 'HH:MM']], $roles, $lap_mode.
     * Nhật ký mạng (người, lúc, cũ → mới). @return array|WP_Error
     */
    public static function save_settings(array $shops, array $roles, $lap_mode, $user_id = null)
    {
        $user_id = $user_id === null ? (int) get_current_user_id() : (int) $user_id;
        if (!self::can_change($user_id)) return new WP_Error('tgs_pos_einvoice_queue_forbidden', 'Chỉ quản trị mạng được đổi cài đặt hàng chờ hoá đơn.', ['status' => 403]);
        $known = function_exists('wp_roles') ? wp_roles()->get_names() : [];
        $clean = [];
        foreach ($roles as $r) {
            $r = sanitize_key((string) $r);
            if ($r === '') continue;
            if (!isset($known[$r])) return new WP_Error('tgs_pos_einvoice_queue_invalid', 'Vai trò không có trên mạng: ' . $r, ['status' => 422]);
            $clean[$r] = true;
        }
        $clean = array_keys($clean);
        sort($clean);
        $mode = self::norm_mode($lap_mode);
        if ($mode === '') return new WP_Error('tgs_pos_einvoice_queue_invalid', 'Cài đặt ngày lập chỉ nhận sale_date hoặc issue_date.', ['status' => 422]);
        $changes = [];
        foreach ($shops as $blog => $s) {
            $blog = (int) $blog;
            if ($blog <= 0 || (is_multisite() && !get_site($blog))) continue;
            $cut = (string) ($s['cutoff'] ?? self::DEFAULT_CUTOFF);
            if (!self::valid_cutoff($cut)) return new WP_Error('tgs_pos_einvoice_queue_invalid', 'Mốc cuối ngày phải dạng HH:MM (shop ' . $blog . ').', ['status' => 422]);
            $on = !empty($s['on']) ? '1' : '0';
            $was_on = self::switch_on($blog) ? '1' : '0';
            $was_cut = self::cutoff($blog);
            if ($on !== $was_on) {
                TGS_POS_Site::set($blog, self::OPT_ON, $on);
                $changes[] = ['blog' => $blog, 'key' => 'on', 'from' => $was_on, 'to' => $on];
            }
            if ($cut !== $was_cut) {
                TGS_POS_Site::set($blog, self::OPT_CUTOFF, $cut);
                $changes[] = ['blog' => $blog, 'key' => 'cutoff', 'from' => $was_cut, 'to' => $cut];
            }
        }
        $prev_roles = self::roles();
        sort($prev_roles);
        if ($clean !== $prev_roles) {
            update_site_option(self::OPT_ROLES, $clean);
            $changes[] = ['key' => 'roles', 'from' => implode(',', $prev_roles), 'to' => implode(',', $clean)];
        }
        $prev_mode = self::norm_mode(get_site_option(self::OPT_LAP_MODE, '')) ?: self::SALE_DATE;
        if ($mode !== $prev_mode) {
            update_site_option(self::OPT_LAP_MODE, $mode);
            $changes[] = ['key' => 'lap_mode', 'from' => $prev_mode, 'to' => $mode];
        }
        if ($changes) {
            $log = get_site_option(self::OPT_SETTINGS_LOG, []);
            $log = is_array($log) ? $log : [];
            array_unshift($log, ['changes' => $changes, 'user' => $user_id, 'at' => current_time('mysql')]);
            update_site_option(self::OPT_SETTINGS_LOG, array_slice($log, 0, self::LOG_KEEP));
            error_log('[tgs_pos_einvoice_queue] cài đặt: ' . wp_json_encode($changes) . ' (user ' . $user_id . ')');
        }
        return ['changes' => $changes];
    }

    /* ------------------------------------------------------------------ */
    /* Bảng                                                                */
    /* ------------------------------------------------------------------ */

    public static function table($name = 'queue')
    {
        global $wpdb;
        return $wpdb->prefix . 'tgs_pos_einvoice_' . $name;
    }

    public static function has_schema()
    {
        global $wpdb;
        $t = self::table();
        return $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($t))) === $t;
    }

    public static function ensure_schema()
    {
        if (get_option(self::SCHEMA_OPTION) === self::SCHEMA_VERSION && self::has_schema()) return;
        global $wpdb;
        $c = $wpdb->get_charset_collate();
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta("CREATE TABLE " . self::table() . " (
            id bigint unsigned NOT NULL AUTO_INCREMENT,
            order_id varchar(64) NOT NULL DEFAULT '',
            sale_ledger_id bigint unsigned NOT NULL,
            order_code varchar(64) NOT NULL DEFAULT '',
            sold_at datetime NOT NULL,
            sale_date date NOT NULL,
            status varchar(16) NOT NULL DEFAULT 'auto',
            cause varchar(24) NOT NULL DEFAULT '',
            buyer longtext NULL,
            excluded_ids text NULL,
            excluded_skus text NULL,
            queued_by bigint unsigned NOT NULL DEFAULT 0,
            queued_at datetime NOT NULL,
            attempts int unsigned NOT NULL DEFAULT 0,
            next_at datetime NOT NULL,
            last_error text NULL,
            date_rejected tinyint(1) NOT NULL DEFAULT 0,
            moved_at datetime NULL,
            issued_at datetime NULL,
            issued_by bigint unsigned NOT NULL DEFAULT 0,
            issue_reason text NULL,
            lap_mode varchar(16) NOT NULL DEFAULT '',
            lap_date date NULL,
            invoice_no varchar(64) NOT NULL DEFAULT '',
            PRIMARY KEY  (id),
            UNIQUE KEY sale_ledger_id (sale_ledger_id),
            KEY order_id (order_id),
            KEY status (status, next_at)
        ) {$c};");
        dbDelta("CREATE TABLE " . self::table('queue_log') . " (
            id bigint unsigned NOT NULL AUTO_INCREMENT,
            queue_id bigint unsigned NOT NULL,
            order_code varchar(64) NOT NULL DEFAULT '',
            action varchar(24) NOT NULL,
            sale_date date NULL,
            sold_at datetime NULL,
            lap_date date NULL,
            issued_at datetime NULL,
            reason text NULL,
            message text NULL,
            user_id bigint unsigned NOT NULL DEFAULT 0,
            at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY queue_id (queue_id)
        ) {$c};");
        update_option(self::SCHEMA_OPTION, self::SCHEMA_VERSION, false);
    }

    /* ------------------------------------------------------------------ */
    /* Giờ                                                                 */
    /* ------------------------------------------------------------------ */

    /** 'Y-m-d H:i:s' UTC → ngày theo giờ site. */
    public static function site_date($utc)
    {
        return (new DateTimeImmutable((string) $utc, new DateTimeZone('UTC')))->setTimezone(wp_timezone())->format('Y-m-d');
    }

    /** 'Y-m-d H:i:s' theo giờ site (hiển thị). */
    public static function site_time($utc)
    {
        if (!$utc) return '';
        return (new DateTimeImmutable((string) $utc, new DateTimeZone('UTC')))->setTimezone(wp_timezone())->format('Y-m-d H:i:s');
    }

    /** Mốc cuối ngày (Unix) của ngày bán $date (Y-m-d, giờ site). */
    public static function deadline($date, $blog_id = null)
    {
        [$h, $m] = array_map('intval', explode(':', self::cutoff($blog_id)));
        return (new DateTimeImmutable($date . ' 00:00:00', wp_timezone()))->setTime($h, $m, 59)->getTimestamp();
    }

    public static function past_deadline($date, $blog_id = null)
    {
        return self::now() > self::deadline($date, $blog_id);
    }

    private static function utc_now()
    {
        return gmdate('Y-m-d H:i:s', self::now());
    }

    /* ------------------------------------------------------------------ */
    /* Theo dõi lời gọi Viettel + gắn ngày lập                              */
    /* ------------------------------------------------------------------ */

    /** http_api_debug: ghi lượt gọi /InvoiceAPI/ không tới được (WP_Error, mã 0, 408, 5xx) / có trả lời. */
    public static function watch_http($response, $context = '', $class = '', $args = [], $url = '')
    {
        if ($context !== 'response' || strpos((string) $url, '/InvoiceAPI/') === false) return;
        if (is_wp_error($response)) {
            self::$unreachable = true;
            self::$http_error = $response->get_error_message();
            return;
        }
        $code = (int) wp_remote_retrieve_response_code($response);
        if ($code === 0 || $code === 408 || $code >= 500) {
            self::$unreachable = true;
            self::$http_error = 'HTTP ' . $code;
        } else {
            self::$reached = true;
        }
    }

    /** Bắt đầu theo dõi một lượt phát hành. */
    public static function watch_start()
    {
        self::$unreachable = false;
        self::$reached = false;
        self::$http_error = '';
        // Câu trả lời do bộ lọc pre_http_request dựng sẵn (bộ đệm / giả lập) không qua http_api_debug: đứng cuối hàng để thấy nó.
        remove_filter('pre_http_request', [__CLASS__, 'watch_pre'], PHP_INT_MAX);
        add_filter('pre_http_request', [__CLASS__, 'watch_pre'], PHP_INT_MAX, 3);
    }

    /** pre_http_request (đứng cuối): có câu trả lời dựng sẵn → ghi như một lượt gọi thật. Không đổi gì. */
    public static function watch_pre($pre, $args = [], $url = '')
    {
        if ($pre !== false) self::watch_http($pre, 'response', '', $args, $url);
        return $pre;
    }

    /** Lượt vừa rồi: có lời gọi Viettel không tới được và không lời gọi nào được trả lời. */
    public static function watch_unreachable()
    {
        return self::$unreachable && !self::$reached;
    }

    /** http_request_args: gắn invoiceIssuedDate vào thân createInvoice trong lượt phát hành hàng chờ (ngày lập = ngày bán). */
    public static function inject_date($args, $url)
    {
        if (self::$lap_ms === null || strpos((string) $url, '/InvoiceWS/createInvoice') === false || !is_string($args['body'] ?? null)) return $args;
        $body = json_decode($args['body'], true);
        if (!is_array($body) || !is_array($body['generalInvoiceInfo'] ?? null)) return $args;
        $body['generalInvoiceInfo']['invoiceIssuedDate'] = self::$lap_ms;
        $args['body'] = class_exists('TGS_Viettel_Invoice_Json')
            ? TGS_Viettel_Invoice_Json::encode($body, JSON_UNESCAPED_UNICODE)
            : wp_json_encode($body, JSON_UNESCAPED_UNICODE);
        return $args;
    }

    /* ------------------------------------------------------------------ */
    /* Xếp hàng                                                            */
    /* ------------------------------------------------------------------ */

    /**
     * Gắn vào REST phát hành (TGS_POS_Einvoice_Rest::issue / retry): shop có hàng chờ + lượt vừa rồi không tới được Viettel → xếp hàng,
     * trả 200 { queued: true, message, status }. Mọi trường hợp khác trả nguyên kết quả cũ (hành vi như hôm nay).
     * @param WP_REST_Response|WP_Error $result
     */
    public static function after_issue($sale_ledger_id, array $options, $result)
    {
        if (!is_wp_error($result) || !self::active()) return $result;
        // Hoá đơn đã nằm ở hàng chờ (chưa phát hành): lần bấm lại báo đang chờ, không trả lỗi "lần trước chưa hoàn tất" của plugin.
        $old = self::has_schema() ? self::find((int) $sale_ledger_id) : null;
        if ($old && $old['status'] !== self::ISSUED) return rest_ensure_response(self::queued_reply($old));
        if (!self::watch_unreachable()) return $result;
        $q = self::enqueue([
            'sale_ledger_id' => (int) $sale_ledger_id,
            'buyer' => self::buyer_of($options['customer_override'] ?? []),
            'excluded_ids' => array_key_exists('excluded_item_ids', $options) ? (array) $options['excluded_item_ids'] : null,
            'cause' => 'viettel_offline',
            'message' => self::$http_error,
        ]);
        if (is_wp_error($q)) return $result;
        return rest_ensure_response(self::queued_reply($q));
    }

    /** Dòng hàng chờ của phiếu bán (null nếu không có). */
    public static function find($sale_ledger_id)
    {
        global $wpdb;
        $r = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . self::table() . ' WHERE sale_ledger_id = %d', (int) $sale_ledger_id), ARRAY_A);
        return $r ?: null;
    }

    /** Câu trả lời cho máy bán khi hoá đơn nằm ở hàng chờ. */
    public static function queued_reply(array $q)
    {
        $msg = $q['status'] === self::KETOAN
            ? 'Hoá đơn của ngày bán ' . $q['sale_date'] . ' đã qua mốc cuối ngày — chuyển Hàng chờ hoá đơn — kế toán.'
            : ($q['status'] === self::ISSUED ? 'Hoá đơn đã phát hành trước đó.' : 'Mất kết nối tới nhà cung cấp hoá đơn — hoá đơn vào hàng chờ, tự phát hành khi có mạng trong ngày.');
        return ['queued' => $q['status'] !== self::ISSUED, 'status' => $q['status'], 'queue_id' => (int) $q['id'], 'message' => $msg, 'sale_ledger_id' => (int) $q['sale_ledger_id']];
    }

    /** customer_override (JSON / mảng) → mảng 6 khoá người mua (chỉ chữ). */
    public static function buyer_of($raw)
    {
        if (is_string($raw)) $raw = json_decode($raw, true);
        $keys = ['customer_name', 'customer_company_name', 'customer_tax_code', 'customer_address', 'customer_phone', 'customer_email'];
        $out = [];
        foreach ($keys as $k) {
            if (is_array($raw) && isset($raw[$k]) && is_scalar($raw[$k]) && trim((string) $raw[$k]) !== '') $out[$k] = sanitize_text_field((string) $raw[$k]);
        }
        return $out;
    }

    /** Đơn PG của phiếu bán (bảng trạng thái bản sao). */
    public static function order_of_ledger($sale_ledger_id)
    {
        global $wpdb;
        $t = $wpdb->prefix . 'tgs_pos_mirror';
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) !== $t) return '';
        return (string) $wpdb->get_var($wpdb->prepare("SELECT pg_id FROM {$t} WHERE ledger_id = %d AND role = 'sale' LIMIT 1", (int) $sale_ledger_id));
    }

    /**
     * Giờ bán (UTC) + số phiếu của phiếu bán: đơn gốc WP → giờ bán trên máy (offline_at) hoặc giờ ghi; không có → giờ tạo phiếu ở sổ
     * (created_at của local_ledger, giờ site). @return array{sold_at:string, code:string, order_id:string}|null
     */
    public static function sale_info($sale_ledger_id, $order_id = '')
    {
        global $wpdb;
        $sale_ledger_id = (int) $sale_ledger_id;
        $order_id = $order_id !== '' ? $order_id : self::order_of_ledger($sale_ledger_id);
        if ($order_id !== '' && class_exists('TGS_POS_Local_Api') && TGS_POS_Local_Api::has_table('local_orders')) {
            $o = $wpdb->get_row($wpdb->prepare('SELECT code, created_at, offline_at FROM ' . TGS_POS_Local_Api::table('local_orders') . ' WHERE order_id = %s', $order_id), ARRAY_A);
            if ($o) return ['sold_at' => (string) ($o['offline_at'] ?: $o['created_at']), 'code' => (string) $o['code'], 'order_id' => $order_id];
        }
        $l = $wpdb->get_row($wpdb->prepare("SELECT local_ledger_code, created_at FROM {$wpdb->prefix}local_ledger WHERE local_ledger_id = %d AND local_ledger_type = 10", $sale_ledger_id), ARRAY_A);
        if (!$l) return null;
        $utc = get_gmt_from_date((string) $l['created_at']);
        return ['sold_at' => $utc, 'code' => (string) $l['local_ledger_code'], 'order_id' => $order_id];
    }

    /**
     * Xếp một phiếu bán vào hàng chờ. Idempotent theo phiếu bán: đã có dòng → trả dòng đó (không đổi người mua / trạng thái).
     * Ngày bán đã qua mốc cuối ngày → thẳng `ketoan` (đơn máy gửi bù sáng hôm sau, T7.6).
     * @param array $a sale_ledger_id | order_id, buyer, excluded_ids (int[]|null = tính mặc định lúc phát hành), excluded_skus, cause, message
     * @return array|WP_Error dòng hàng chờ
     */
    public static function enqueue(array $a)
    {
        global $wpdb;
        $sale = (int) ($a['sale_ledger_id'] ?? 0);
        $order_id = (string) ($a['order_id'] ?? '');
        if ($sale <= 0 && $order_id !== '' && class_exists('TGS_POS_Einvoice_Gateway')) $sale = (int) (TGS_POS_Einvoice_Gateway::ledger_ids($order_id)['sale'] ?? 0);
        if ($sale <= 0) return new WP_Error('EINVOICE_NOT_MIRRORED', 'Đơn chưa có phiếu bán ở website — gửi lại sau.', ['status' => 409]);
        $info = self::sale_info($sale, $order_id);
        if (!$info) return new WP_Error('EINVOICE_NO_SALE', 'Không có phiếu bán này ở cửa hàng.', ['status' => 404]);
        self::ensure_schema();
        $t = self::table();
        $old = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t} WHERE sale_ledger_id = %d", $sale), ARRAY_A);
        if ($old) return $old;
        $date = self::site_date($info['sold_at']);
        $status = self::past_deadline($date) ? self::KETOAN : self::AUTO;
        $now = self::utc_now();
        $ids = $a['excluded_ids'] ?? null;
        $row = [
            'order_id' => $info['order_id'], 'sale_ledger_id' => $sale, 'order_code' => $info['code'], 'sold_at' => $info['sold_at'], 'sale_date' => $date,
            'status' => $status, 'cause' => sanitize_key((string) ($a['cause'] ?? 'viettel_offline')),
            'buyer' => wp_json_encode(self::buyer_of($a['buyer'] ?? []), JSON_UNESCAPED_UNICODE),
            'excluded_ids' => $ids === null ? null : wp_json_encode(array_values(array_filter(array_map('intval', (array) $ids)))),
            'excluded_skus' => wp_json_encode(array_values(array_filter(array_map('strval', (array) ($a['excluded_skus'] ?? []))))),
            'queued_by' => get_current_user_id(), 'queued_at' => $now, 'next_at' => $now, 'last_error' => (string) ($a['message'] ?? ''),
            'moved_at' => $status === self::KETOAN ? $now : null,
        ];
        if ($wpdb->insert($t, $row) === false) {
            $old = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t} WHERE sale_ledger_id = %d", $sale), ARRAY_A); // hai lượt cùng lúc
            return $old ?: new WP_Error('EINVOICE_QUEUE_WRITE', 'Không ghi được hàng chờ hoá đơn.', ['status' => 500]);
        }
        $row['id'] = (int) $wpdb->insert_id;
        $cause_text = $row['cause'] === 'wp_offline' ? 'mất mạng ở máy bán' : 'mất kết nối tới nhà cung cấp hoá đơn';
        self::log($row, 'queued', ['reason' => $cause_text, 'message' => $row['last_error']]);
        if ($status === self::KETOAN) self::log($row, 'to_ketoan', ['reason' => 'ngày bán ' . $date . ' đã qua mốc cuối ngày ' . self::cutoff()]);
        else self::soon(5);
        return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t} WHERE id = %d", $row['id']), ARRAY_A);
    }

    /** Ghi một dòng nhật ký (ngày bán, ngày lập, ngày phát hành, lý do, người). */
    public static function log(array $row, $action, array $x = [])
    {
        global $wpdb;
        $wpdb->insert(self::table('queue_log'), [
            'queue_id' => (int) ($row['id'] ?? 0), 'order_code' => (string) ($row['order_code'] ?? ''), 'action' => $action,
            'sale_date' => $row['sale_date'] ?? null, 'sold_at' => $row['sold_at'] ?? null,
            'lap_date' => $x['lap_date'] ?? null, 'issued_at' => $x['issued_at'] ?? null,
            'reason' => isset($x['reason']) ? (string) $x['reason'] : null, 'message' => isset($x['message']) ? mb_substr((string) $x['message'], 0, 2000) : null,
            'user_id' => (int) ($x['user'] ?? get_current_user_id()), 'at' => self::utc_now(),
        ]);
    }

    /* ------------------------------------------------------------------ */
    /* Phát hành                                                           */
    /* ------------------------------------------------------------------ */

    /**
     * Dòng không gửi thuế mặc định (bản PHP của pos-core classifyReviewItem, chỉ phần "bỏ"): mã Nội bộ / Z; quà kèm hàng chính dưới 24
     * tháng; quà cấp đơn khi đơn có hàng chính dưới 24 tháng; dòng 0đ có cờ nguy cơ dưới 24 tháng hoặc thu ngân đã bỏ lần trước (SKU).
     * Dòng có tiền luôn gửi. Hàm thuần. @return int[]
     */
    public static function default_excluded(array $review, array $saved_skus = [])
    {
        $skus = array_map('strval', (array) ($review['under24_main_skus'] ?? []));
        $pids = array_map('intval', (array) ($review['under24_main_product_ids'] ?? []));
        $has = !empty($review['has_under24_main']);
        $saved = array_flip(array_map('strval', $saved_skus));
        $out = [];
        $seen = [];
        foreach (array_merge((array) ($review['main_items'] ?? []), (array) ($review['gift_items'] ?? [])) as $it) {
            $id = (int) ($it['item_id'] ?? 0);
            if ($id <= 0 || isset($seen[$id])) continue;
            $seen[$id] = true;
            $price = (float) ($it['price_after_discount'] ?? ($it['price'] ?? 0));
            $gift = !empty($it['is_gift']);
            $scope = strtolower((string) ($it['gift_scope'] ?? ''));
            $psku = trim((string) ($it['gift_parent_sku'] ?? ''));
            $pid = (int) ($it['gift_parent_product_id'] ?? 0);
            $res = strtolower((string) ($it['gift_parent_resolution'] ?? ''));
            $resolved = in_array($res, ['source_cart_key', 'parent_product_id', 'buy_sku'], true);
            $line24 = $gift && $scope === 'line' && $resolved && (($psku !== '' && in_array($psku, $skus, true)) || ($pid > 0 && in_array($pid, $pids, true)));
            $order24 = $gift && ($scope === 'order' || $res === 'order') && $has;
            if (!empty($it['is_no_tax']) || $line24 || $order24) { $out[] = $id; continue; }
            if (!($price > 0) && (!empty($it['is_under24_promo_danger']) || isset($saved[(string) ($it['sku'] ?? '')]))) $out[] = $id;
        }
        return $out;
    }

    /** Lỗi nhà cung cấp từ chối vì ngày lập (sớm hơn hoá đơn trước / sai ngày lập). */
    public static function is_date_rejection($message)
    {
        return (bool) preg_match('/ng[aà]y\s*l[aậ]p|issued\s*date|invoiceIssuedDate|INVOICE_ISSUED_DATE|ngày hóa đơn|ngày hoá đơn/iu', (string) $message);
    }

    /**
     * Phát hành một dòng qua hàm dịch vụ của plugin Viettel (cùng lõi, khoá chống trùng của plugin), dưới tên người đã xếp hàng (thu ngân
     * — lõi plugin đòi quyền dùng máy bán). $lap_ms: null = Viettel ghi ngày phát hành; số = ngày lập gắn vào createInvoice.
     * @return array{ok:bool, message:string, invoice_no:string, unreachable:bool, nothing:bool}
     */
    public static function issue_row(array $row, $lap_ms = null)
    {
        $out = ['ok' => false, 'message' => '', 'invoice_no' => '', 'unreachable' => false, 'nothing' => false];
        if (!class_exists('TGS_Viettel_Invoice_Pos_Service') || !method_exists('TGS_Viettel_Invoice_Pos_Service', 'issue')) {
            $out['message'] = 'Website chưa bật plugin hoá đơn điện tử Viettel.';
            return $out;
        }
        $seller = (int) $row['queued_by'];
        if ($seller <= 0 || !get_userdata($seller)) {
            $out['message'] = 'Không còn tài khoản thu ngân đã xếp hàng hoá đơn này.';
            return $out;
        }
        $prev_user = get_current_user_id();
        wp_set_current_user($seller);
        self::$lap_ms = $lap_ms;
        self::watch_start();
        try {
            $sale = (int) $row['sale_ledger_id'];
            $ids = $row['excluded_ids'] === null || $row['excluded_ids'] === '' ? null : json_decode((string) $row['excluded_ids'], true);
            if (!is_array($ids)) {
                $review = TGS_Viettel_Invoice_Pos_Service::items_for_review($sale);
                if (is_wp_error($review)) {
                    $out['message'] = $review->get_error_message();
                    $out['unreachable'] = self::watch_unreachable();
                    return $out;
                }
                $ids = self::default_excluded((array) $review, (array) json_decode((string) $row['excluded_skus'], true));
            }
            $opts = ['customer_override' => (array) json_decode((string) $row['buyer'], true), 'excluded_item_ids' => array_values(array_map('intval', $ids)), 'force_under24' => true];
            $r = TGS_Viettel_Invoice_Pos_Service::issue($sale, $opts);
            if (is_wp_error($r) && !empty(((array) $r->get_error_data())['details']['requires_retry'])) {
                unset($opts['force_under24']);
                $r = TGS_Viettel_Invoice_Pos_Service::retry($sale, $opts);
            }
            if (is_wp_error($r)) {
                $out['message'] = $r->get_error_message();
                $out['unreachable'] = self::watch_unreachable();
                return $out;
            }
            $out['ok'] = true;
            $out['nothing'] = !empty($r['nothing_to_send']);
            $out['message'] = (string) ($r['message'] ?? 'Đã phát hành');
            $out['invoice_no'] = (string) ($r['invoice_no'] ?? '');
            if ($out['invoice_no'] === '' && class_exists('TGS_POS_Einvoice_Gateway')) {
                $inv = TGS_POS_Einvoice_Gateway::sale_invoice($sale);
                $out['invoice_no'] = (string) ($inv['invoiceNo'] ?? '');
            }
            return $out;
        } finally {
            self::$lap_ms = null;
            wp_set_current_user($prev_user);
        }
    }

    /* ------------------------------------------------------------------ */
    /* Bộ chạy nền                                                          */
    /* ------------------------------------------------------------------ */

    /** Hẹn một lượt sau $delay giây (giữ lượt sớm hơn nếu đã có). */
    public static function soon($delay = 60)
    {
        $at = wp_next_scheduled(self::HOOK);
        if ($at && $at <= time() + $delay) return;
        if ($at) wp_unschedule_event($at, self::HOOK);
        wp_schedule_single_event(time() + (int) $delay, self::HOOK);
    }

    /** Shop có hàng chờ `auto` mà chưa hẹn → hẹn (phòng mất lượt hẹn). */
    public static function ensure_scheduled()
    {
        if (wp_next_scheduled(self::HOOK) || !self::active() || !self::has_schema()) return;
        global $wpdb;
        if ((int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . self::table() . ' WHERE status = %s', self::AUTO)) > 0) self::soon(60);
    }

    /**
     * Một lượt: (1) dòng `auto` qua mốc cuối ngày → `ketoan`; (2) phát hành các dòng `auto` tới hạn; còn dòng chờ → hẹn lượt sau.
     * Công tắc tắt / shop về `ketoan` → không làm gì (dòng nằm chờ, không mất).
     * @return array{moved:int, issued:int, failed:int}
     */
    public static function tick()
    {
        $stats = ['moved' => 0, 'issued' => 0, 'failed' => 0];
        if (!self::active() || !self::has_schema()) return $stats;
        self::ensure_schema();
        global $wpdb;
        $t = self::table();
        foreach ((array) $wpdb->get_results($wpdb->prepare("SELECT * FROM {$t} WHERE status = %s ORDER BY id", self::AUTO), ARRAY_A) as $row) {
            if (self::past_deadline($row['sale_date'])) {
                self::move_to_ketoan($row);
                $stats['moved']++;
            }
        }
        $due = (array) $wpdb->get_results($wpdb->prepare("SELECT * FROM {$t} WHERE status = %s AND next_at <= %s ORDER BY id LIMIT %d", self::AUTO, self::utc_now(), self::BATCH), ARRAY_A);
        foreach ($due as $row) {
            if (!self::claim($row['id'])) continue;
            try {
                $fresh = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t} WHERE id = %d", (int) $row['id']), ARRAY_A);
                if (!$fresh || $fresh['status'] !== self::AUTO) continue;
                if (self::past_deadline($fresh['sale_date'])) { self::move_to_ketoan($fresh); $stats['moved']++; continue; }
                $r = self::issue_row($fresh, null);
                if ($r['ok']) {
                    $now = self::utc_now();
                    $wpdb->update($t, ['status' => self::ISSUED, 'issued_at' => $now, 'lap_mode' => 'auto', 'lap_date' => self::site_date($now), 'invoice_no' => $r['invoice_no'], 'last_error' => ''], ['id' => (int) $fresh['id']]);
                    self::log($fresh, 'auto_issued', ['lap_date' => self::site_date($now), 'issued_at' => $now, 'reason' => 'mất mạng — tự phát hành khi có mạng trong ngày bán', 'message' => $r['message'] . ($r['invoice_no'] !== '' ? ' (số ' . $r['invoice_no'] . ')' : ''), 'user' => 0]);
                    $stats['issued']++;
                } else {
                    $n = (int) $fresh['attempts'] + 1;
                    $wait = min(900, 60 * (2 ** min($n - 1, 4)));
                    $wpdb->update($t, ['attempts' => $n, 'next_at' => gmdate('Y-m-d H:i:s', self::now() + $wait), 'last_error' => mb_substr($r['message'], 0, 2000), 'date_rejected' => self::is_date_rejection($r['message']) ? 1 : (int) $fresh['date_rejected']], ['id' => (int) $fresh['id']]);
                    if ($r['message'] !== (string) $fresh['last_error']) self::log($fresh, 'auto_failed', ['message' => $r['message'], 'reason' => $r['unreachable'] ? 'vẫn chưa tới được nhà cung cấp hoá đơn' : 'nhà cung cấp trả lỗi', 'user' => 0]);
                    $stats['failed']++;
                }
            } finally {
                self::release($row['id']);
            }
        }
        if ((int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$t} WHERE status = %s", self::AUTO)) > 0) self::soon(60);
        return $stats;
    }

    private static function move_to_ketoan(array $row)
    {
        global $wpdb;
        $wpdb->update(self::table(), ['status' => self::KETOAN, 'moved_at' => self::utc_now()], ['id' => (int) $row['id'], 'status' => self::AUTO]);
        self::log($row, 'to_ketoan', ['reason' => 'qua mốc cuối ngày ' . self::cutoff() . ' của ngày bán ' . $row['sale_date'] . ' — không tự phát hành nữa', 'user' => 0]);
    }

    private static function claim($id)
    {
        global $wpdb;
        return (int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 0)', 'tgs_pos_einv_q_' . get_current_blog_id() . '_' . (int) $id)) === 1;
    }

    private static function release($id)
    {
        global $wpdb;
        $wpdb->query($wpdb->prepare('SELECT RELEASE_LOCK(%s)', 'tgs_pos_einv_q_' . get_current_blog_id() . '_' . (int) $id));
    }

    /* ------------------------------------------------------------------ */
    /* Phát hành tay (kế toán)                                             */
    /* ------------------------------------------------------------------ */

    /**
     * Người có quyền phát hành tay các dòng `ketoan` (từng dòng hoặc theo lô). Lý do bắt buộc (≥ 3 ký tự). Ngày lập theo cài đặt lap_mode
     * (không tự điền ngày khác). @return array{results: array}|WP_Error
     */
    public static function manual_issue(array $ids, $reason, $user_id = null)
    {
        global $wpdb;
        $user_id = $user_id === null ? (int) get_current_user_id() : (int) $user_id;
        if (!self::allowed($user_id)) return new WP_Error('tgs_pos_einvoice_queue_forbidden', 'Bạn chưa được giao phát hành hàng chờ hoá đơn ở cửa hàng này.', ['status' => 403]);
        $reason = trim(preg_replace('/\s+/u', ' ', (string) $reason));
        if (mb_strlen($reason) < self::REASON_MIN) return new WP_Error('tgs_pos_einvoice_queue_reason', 'Phải ghi lý do phát hành (ít nhất ' . self::REASON_MIN . ' ký tự).', ['status' => 422]);
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (!$ids) return new WP_Error('tgs_pos_einvoice_queue_empty', 'Chọn ít nhất một hoá đơn.', ['status' => 422]);
        if (!self::has_schema()) return new WP_Error('tgs_pos_einvoice_queue_empty', 'Chưa có hàng chờ hoá đơn.', ['status' => 404]);
        $mode = self::lap_mode();
        $t = self::table();
        $results = [];
        foreach ($ids as $id) {
            if (!self::claim($id)) { $results[] = ['id' => $id, 'ok' => false, 'message' => 'Đang có người phát hành dòng này.']; continue; }
            try {
                $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t} WHERE id = %d", $id), ARRAY_A);
                if (!$row || $row['status'] !== self::KETOAN) { $results[] = ['id' => $id, 'ok' => false, 'message' => 'Dòng không ở Hàng chờ hoá đơn — kế toán.']; continue; }
                $today = self::site_date(self::utc_now());
                $by_sale = $mode['mode'] === self::SALE_DATE && $row['sale_date'] !== $today;
                $lap_ms = $by_sale ? (int) strtotime($row['sold_at'] . ' UTC') * 1000 : null;
                $lap_date = $by_sale ? $row['sale_date'] : $today;
                $r = self::issue_row($row, $lap_ms);
                $ctx = ['reason' => $reason, 'user' => $user_id, 'lap_date' => $lap_date];
                if ($r['ok']) {
                    $now = self::utc_now();
                    $wpdb->update($t, ['status' => self::ISSUED, 'issued_at' => $now, 'issued_by' => $user_id, 'issue_reason' => $reason, 'lap_mode' => $mode['mode'], 'lap_date' => $lap_date, 'invoice_no' => $r['invoice_no'], 'last_error' => '', 'date_rejected' => 0], ['id' => $id]);
                    self::log($row, 'manual_issued', $ctx + ['issued_at' => $now, 'message' => $r['message'] . ($r['invoice_no'] !== '' ? ' (số ' . $r['invoice_no'] . ')' : '') . ' · ' . self::mode_text($mode['mode']) . ' (nguồn ' . $mode['source'] . ')']);
                } else {
                    $rej = self::is_date_rejection($r['message']);
                    $wpdb->update($t, ['last_error' => mb_substr($r['message'], 0, 2000), 'attempts' => (int) $row['attempts'] + 1, 'date_rejected' => $rej ? 1 : (int) $row['date_rejected']], ['id' => $id]);
                    self::log($row, 'manual_failed', $ctx + ['message' => $r['message']]);
                }
                $results[] = ['id' => $id, 'ok' => $r['ok'], 'message' => $r['message'], 'invoiceNo' => $r['invoice_no'], 'lapDate' => $lap_date];
            } finally {
                self::release($id);
            }
        }
        return ['results' => $results, 'lapMode' => $mode];
    }

    /* ------------------------------------------------------------------ */
    /* Đối soát                                                            */
    /* ------------------------------------------------------------------ */

    /**
     * Mục cho đối soát hằng đêm (chỉ báo, không xử lý; quét mọi ngày, không chỉ ngày đối soát):
     *  - einvoice_queue_period : hoá đơn còn chờ (auto / ketoan) mà ngày bán thuộc tháng (hoặc quý) đã qua;
     *  - einvoice_date_rejected : hoá đơn chưa phát hành, nhà cung cấp đã từ chối vì ngày lập.
     */
    public static function reconcile($date = null)
    {
        if (!self::has_schema()) return [];
        global $wpdb;
        $out = [];
        $today = self::site_date(self::utc_now());
        $month = substr($today, 0, 7);
        $quarter = static function ($d) { return substr($d, 0, 4) . '-Q' . (int) ceil((int) substr($d, 5, 2) / 3); };
        foreach ((array) $wpdb->get_results($wpdb->prepare('SELECT id, order_code, sale_date, status, last_error, date_rejected FROM ' . self::table() . ' WHERE status IN (%s, %s) ORDER BY sale_date, id LIMIT 500', self::AUTO, self::KETOAN), ARRAY_A) as $r) {
            $item = ['queueId' => (int) $r['id'], 'code' => (string) $r['order_code'], 'saleDate' => (string) $r['sale_date'], 'status' => (string) $r['status']];
            if (substr((string) $r['sale_date'], 0, 7) < $month) {
                $out['einvoice_queue_period'][] = $item + ['period' => $quarter((string) $r['sale_date']) !== $quarter($today) ? 'quý' : 'tháng'];
            }
            if ((int) $r['date_rejected'] === 1) $out['einvoice_date_rejected'][] = $item + ['error' => mb_substr((string) $r['last_error'], 0, 300)];
        }
        return $out;
    }

    /* ------------------------------------------------------------------ */
    /* Màn "Hàng chờ hoá đơn — kế toán" (shop)                             */
    /* ------------------------------------------------------------------ */

    public static function open_admin_page($pages, $user_id)
    {
        $pages = (array) $pages;
        if (self::active() && self::allowed((int) $user_id)) $pages[] = self::PAGE;
        return $pages;
    }

    public static function admin_menu()
    {
        if (!self::active() || !self::allowed(get_current_user_id())) return;
        add_menu_page('Hàng chờ hoá đơn — kế toán', 'Hàng chờ hoá đơn', 'read', self::PAGE, [__CLASS__, 'render_page'], 'dashicons-media-spreadsheet', 59);
    }

    public static function render_page()
    {
        if (!self::allowed(get_current_user_id())) {
            echo '<div class="wrap"><p>Bạn chưa được giao phát hành hàng chờ hoá đơn ở cửa hàng này.</p></div>';
            return;
        }
        global $wpdb;
        $rows = [];
        $logs = [];
        if (self::has_schema()) {
            $rows = (array) $wpdb->get_results('SELECT * FROM ' . self::table() . " ORDER BY FIELD(status, 'ketoan', 'auto', 'issued'), sale_date, id LIMIT 300", ARRAY_A);
            $logs = (array) $wpdb->get_results('SELECT * FROM ' . self::table('queue_log') . ' ORDER BY id DESC LIMIT 100', ARRAY_A);
        }
        $mode = self::lap_mode();
        $done = isset($_GET['tgs_done']) ? sanitize_text_field(wp_unslash($_GET['tgs_done'])) : '';
        $err = isset($_GET['tgs_err']) ? sanitize_text_field(wp_unslash($_GET['tgs_err'])) : '';
        $status_text = [self::AUTO => 'Chờ tự phát hành (trong ngày)', self::KETOAN => 'Hàng chờ kế toán', self::ISSUED => 'Đã phát hành'];
        $action_text = ['queued' => 'Vào hàng chờ', 'to_ketoan' => 'Chuyển hàng chờ kế toán', 'auto_issued' => 'Tự phát hành', 'auto_failed' => 'Tự phát hành lỗi', 'manual_issued' => 'Phát hành tay', 'manual_failed' => 'Phát hành tay lỗi'];
        $who = static function ($id) { $u = $id ? get_userdata((int) $id) : null; return $u ? $u->display_name . ' (' . $u->user_login . ')' : ($id ? '#' . (int) $id : 'hệ thống'); };
        ?>
<div class="wrap">
<h1>Hàng chờ hoá đơn — kế toán</h1>
<p>Hoá đơn điện tử của đơn bán lúc mất mạng mà qua mốc cuối ngày (<?php echo esc_html(self::cutoff()); ?>) vẫn chưa phát hành được. Hệ thống không tự
   phát hành các hoá đơn này. Chọn hoá đơn, ghi lý do (bắt buộc) rồi bấm Phát hành. Nhật ký ghi người, giờ, lý do, ngày bán, ngày lập, ngày phát hành.</p>
<p><b>Ngày lập hoá đơn:</b> <?php echo esc_html(self::mode_text($mode['mode'])); ?>
   — <?php echo esc_html($mode['source'] === 'ketoan' ? 'cài đặt kéo từ kế toán' : ($mode['source'] === 'filter' ? 'cài đặt của website (bộ lọc)' : 'cài đặt tạm ở website (kế toán chưa có ô này)')); ?>.</p>
<?php if ($done !== '') : ?><div class="notice notice-success"><p><?php echo esc_html($done); ?></p></div><?php endif; ?>
<?php if ($err !== '') : ?><div class="notice notice-error"><p><?php echo esc_html($err); ?></p></div><?php endif; ?>
<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
<input type="hidden" name="action" value="<?php echo esc_attr(self::MANUAL); ?>">
<?php wp_nonce_field(self::MANUAL); ?>
<table class="widefat striped">
<thead><tr><th></th><th>Số phiếu</th><th>Ngày bán</th><th>Giờ bán</th><th>Trạng thái</th><th>Người mua</th><th>Lỗi gần nhất</th><th>Phát hành</th></tr></thead>
<tbody>
<?php if (!$rows) : ?><tr><td colspan="8">Không có hoá đơn nào trong hàng chờ.</td></tr><?php endif; ?>
<?php foreach ($rows as $r) : $b = (array) json_decode((string) $r['buyer'], true); ?>
<tr>
  <td><?php if ($r['status'] === self::KETOAN) : ?><input type="checkbox" name="ids[]" value="<?php echo esc_attr($r['id']); ?>" aria-label="Chọn <?php echo esc_attr($r['order_code']); ?>"><?php endif; ?></td>
  <td><?php echo esc_html($r['order_code']); ?></td>
  <td><?php echo esc_html($r['sale_date']); ?></td>
  <td><?php echo esc_html(self::site_time($r['sold_at'])); ?></td>
  <td><?php echo esc_html(($status_text[$r['status']] ?? $r['status']) . ((int) $r['date_rejected'] ? ' · bị từ chối vì ngày lập' : '')); ?></td>
  <td><?php echo esc_html(($b['customer_name'] ?? '') !== '' || ($b['customer_tax_code'] ?? '') !== '' ? trim(($b['customer_name'] ?? '') . ' ' . ($b['customer_tax_code'] ?? '')) : 'Khách lẻ'); ?></td>
  <td><?php echo esc_html(mb_substr((string) $r['last_error'], 0, 200)); ?></td>
  <td><?php echo esc_html($r['status'] === self::ISSUED ? self::site_time($r['issued_at']) . ' · ngày lập ' . $r['lap_date'] . ($r['invoice_no'] !== '' ? ' · số ' . $r['invoice_no'] : '') . ($r['issued_by'] ? ' · ' . $who($r['issued_by']) : ' · tự động') : ''); ?></td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
<p><label for="tgs-einv-reason"><b>Lý do phát hành (bắt buộc)</b></label><br>
<textarea id="tgs-einv-reason" name="reason" rows="2" cols="80" maxlength="500" required minlength="<?php echo (int) self::REASON_MIN; ?>"></textarea></p>
<p><button class="button button-primary" type="submit">Phát hành hoá đơn đã chọn</button></p>
</form>
<h2>Nhật ký</h2>
<table class="widefat striped">
<thead><tr><th>Lúc</th><th>Số phiếu</th><th>Việc</th><th>Ngày bán</th><th>Ngày lập</th><th>Ngày phát hành</th><th>Lý do</th><th>Người</th><th>Ghi chú</th></tr></thead>
<tbody>
<?php foreach ($logs as $l) : ?>
<tr>
  <td><?php echo esc_html(self::site_time($l['at'])); ?></td>
  <td><?php echo esc_html($l['order_code']); ?></td>
  <td><?php echo esc_html($action_text[$l['action']] ?? $l['action']); ?></td>
  <td><?php echo esc_html((string) $l['sale_date']); ?></td>
  <td><?php echo esc_html((string) $l['lap_date']); ?></td>
  <td><?php echo esc_html(self::site_time($l['issued_at'])); ?></td>
  <td><?php echo esc_html((string) $l['reason']); ?></td>
  <td><?php echo esc_html($who($l['user_id'])); ?></td>
  <td><?php echo esc_html(mb_substr((string) $l['message'], 0, 200)); ?></td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div>
        <?php
    }

    /** admin-post: phát hành tay (nonce của màn). */
    public static function handle_manual()
    {
        if (!is_user_logged_in()) wp_die('Chưa đăng nhập.', 403);
        check_admin_referer(self::MANUAL);
        if (!self::allowed(get_current_user_id())) wp_die('Bạn chưa được giao phát hành hàng chờ hoá đơn ở cửa hàng này.', 403);
        $ids = isset($_POST['ids']) && is_array($_POST['ids']) ? array_map('intval', wp_unslash($_POST['ids'])) : [];
        $reason = isset($_POST['reason']) ? sanitize_textarea_field(wp_unslash($_POST['reason'])) : '';
        $r = self::manual_issue($ids, $reason);
        if (is_wp_error($r)) {
            $args = ['tgs_err' => rawurlencode($r->get_error_message())];
        } else {
            $ok = count(array_filter($r['results'], static function ($x) { return $x['ok']; }));
            $bad = array_filter($r['results'], static function ($x) { return !$x['ok']; });
            $args = ['tgs_done' => rawurlencode('Đã phát hành ' . $ok . '/' . count($r['results']) . ' hoá đơn.')];
            if ($bad) $args['tgs_err'] = rawurlencode('Chưa phát hành được: ' . implode('; ', array_map(static function ($x) { return '#' . $x['id'] . ' ' . $x['message']; }, $bad)));
        }
        wp_safe_redirect(add_query_arg($args, admin_url('admin.php?page=' . self::PAGE)));
        exit;
    }

    /* ------------------------------------------------------------------ */
    /* Màn mạng "POS React"                                                */
    /* ------------------------------------------------------------------ */

    /** Mục cài đặt hàng chờ hoá đơn trên màn mạng POS React (gọi từ TGS_POS_React_Shell::render_network). */
    public static function render_network_section()
    {
        if (!self::can_change()) return;
        $sel = array_flip(self::roles());
        $known = function_exists('wp_roles') ? wp_roles()->get_names() : [];
        $wp_mode = self::norm_mode(get_site_option(self::OPT_LAP_MODE, '')) ?: self::SALE_DATE;
        $sites = is_multisite() ? get_sites(['number' => 0, 'fields' => 'ids']) : [1];
        $log = array_slice((array) get_site_option(self::OPT_SETTINGS_LOG, []), 0, 5);
        $err = isset($_GET['tgs_einvoice_queue_error']) ? sanitize_text_field(wp_unslash($_GET['tgs_einvoice_queue_error'])) : '';
        ?>
<h2 id="tgs-pos-einvoice-queue">Hàng chờ hoá đơn điện tử khi mất mạng (cửa hàng nguồn Website)</h2>
<p>[02/01/2027, G9c] Chỉ áp cho cửa hàng nguồn <b>Website (local)</b> khi bật. Có mạng: phát hành ngay như hôm nay. Mất mạng: hoá đơn vào hàng chờ,
   có mạng lại trong ngày thì tự phát hành (giữ ngày bán); qua mốc cuối ngày thì chuyển "Hàng chờ hoá đơn — kế toán", người có vai trò chọn dưới đây
   phát hành tay, bắt buộc lý do. Tắt: như hôm nay.</p>
<?php if ($err !== '') : ?><div class="notice notice-error"><p><?php echo esc_html($err); ?></p></div><?php endif; ?>
<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
    <input type="hidden" name="action" value="<?php echo esc_attr(self::SAVE); ?>">
    <?php wp_nonce_field(self::SAVE); ?>
    <table class="widefat striped" style="max-width:720px">
    <thead><tr><th>Cửa hàng</th><th>Nguồn</th><th>Hàng chờ hoá đơn</th><th>Mốc cuối ngày</th></tr></thead>
    <tbody>
    <?php foreach ($sites as $b) : $b = (int) $b; $name = is_multisite() ? get_blog_option($b, 'blogname') : get_option('blogname'); ?>
        <tr>
            <td><?php echo esc_html($name . ' (#' . $b . ')'); ?><input type="hidden" name="shops[<?php echo esc_attr($b); ?>][seen]" value="1"></td>
            <td><?php echo esc_html(class_exists('TGS_POS_Source_Mode') ? TGS_POS_Source_Mode::get($b) : 'ketoan'); ?></td>
            <td><label><input type="checkbox" name="shops[<?php echo esc_attr($b); ?>][on]" value="1" <?php checked(self::switch_on($b)); ?>> bật</label></td>
            <td><input type="text" name="shops[<?php echo esc_attr($b); ?>][cutoff]" value="<?php echo esc_attr(self::cutoff($b)); ?>" size="5" pattern="([01][0-9]|2[0-3]):[0-5][0-9]"></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
    </table>
    <p><b>Ngày lập hoá đơn khi phát hành sang ngày sau</b> (tạm ở website — kế toán chưa có ô này; khi kế toán có ô <code>invoiceDateMode</code> thì dùng của kế toán):<br>
    <label><input type="radio" name="lap_mode" value="<?php echo esc_attr(self::SALE_DATE); ?>" <?php checked($wp_mode, self::SALE_DATE); ?>> ngày lập = ngày bán (mặc định)</label>
    <label style="margin-left:16px"><input type="radio" name="lap_mode" value="<?php echo esc_attr(self::ISSUE_DATE); ?>" <?php checked($wp_mode, self::ISSUE_DATE); ?>> ngày lập = ngày phát hành</label></p>
    <p><b>Vai trò được phát hành tay hàng chờ kế toán</b> (ở đúng cửa hàng):</p>
    <fieldset>
    <?php foreach ($known as $slug => $rname) : ?>
        <label style="display:inline-block;margin:0 16px 6px 0"><input type="checkbox" name="roles[]" value="<?php echo esc_attr($slug); ?>" <?php checked(isset($sel[$slug])); ?>> <?php echo esc_html(translate_user_role((string) $rname)); ?> <code><?php echo esc_html($slug); ?></code></label>
    <?php endforeach; ?>
    </fieldset>
    <button type="submit" class="button button-primary">Lưu hàng chờ hoá đơn</button>
</form>
<?php if ($log) : ?>
<p>Lần đổi gần nhất:</p>
<ul>
    <?php foreach ($log as $l) : $u = get_userdata((int) ($l['user'] ?? 0)); ?>
    <li><?php echo esc_html(($l['at'] ?? '') . ' · ' . ($u ? $u->user_login : '#' . (int) ($l['user'] ?? 0)) . ' · ' . implode('; ', array_map(static function ($c) { return (isset($c['blog']) ? 'shop ' . $c['blog'] . ' ' : '') . $c['key'] . ': ' . $c['from'] . ' → ' . $c['to']; }, (array) ($l['changes'] ?? [])))); ?></li>
    <?php endforeach; ?>
</ul>
<?php endif; ?>
        <?php
    }

    /** admin-post: quản trị mạng lưu cài đặt. */
    public static function handle_save()
    {
        if (!is_user_logged_in() || !self::can_change()) wp_die('Chỉ quản trị mạng được đổi cài đặt hàng chờ hoá đơn.', 403);
        check_admin_referer(self::SAVE);
        $shops = [];
        foreach ((isset($_POST['shops']) && is_array($_POST['shops']) ? wp_unslash($_POST['shops']) : []) as $b => $s) {
            $shops[(int) $b] = ['on' => !empty($s['on']), 'cutoff' => sanitize_text_field((string) ($s['cutoff'] ?? self::DEFAULT_CUTOFF))];
        }
        $roles = isset($_POST['roles']) && is_array($_POST['roles']) ? array_map('sanitize_key', wp_unslash($_POST['roles'])) : [];
        $mode = isset($_POST['lap_mode']) ? sanitize_key(wp_unslash($_POST['lap_mode'])) : self::SALE_DATE;
        $r = self::save_settings($shops, $roles, $mode);
        $args = is_wp_error($r) ? ['tgs_einvoice_queue_error' => rawurlencode($r->get_error_message())] : ['tgs_saved' => '1'];
        wp_safe_redirect(add_query_arg($args, network_admin_url('settings.php?page=tgs-pos-engine')) . '#tgs-pos-einvoice-queue');
        exit;
    }
}

TGS_POS_Einvoice_Queue::init();
