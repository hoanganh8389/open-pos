<?php
// [2026-11-25 Võ Hoàng] React hoá 6 trang phụ của POS: Sổ CSKH, Nhật ký hoạt động, Cài đặt, Giao diện bán hàng, Đào tạo (đóng góp)
/**
 * REST cho các màn React thay trang cũ (mở từ menu đầu máy bán React, tab trong lưới màn bán):
 *
 *   GET  /wp-json/tgs-pos/v1/cskh?from=&to=&search=      Sổ chăm sóc khách hàng (TGS_POS_BCTK_Sales_Service::cskh — như AJAX tgs_pos_cskh_report)
 *   GET  /wp-json/tgs-pos/v1/activity-log?from=&to=&act=  Nhật ký hoạt động của shop (TGS_POS_Activity_Stats — như pos-activity-log.php)
 *   GET  /wp-json/tgs-pos/v1/settings                     Thông tin cửa hàng in lên phiếu (option tgs_shop_*)
 *   POST /wp-json/tgs-pos/v1/settings                     Lưu đúng 5 option như AJAX tgs_pos_save_receipt_settings
 *   GET  /wp-json/tgs-pos/v1/shop-theme                   Giao diện màn bán chọn được + giao diện đã lưu (TGS_POS_Shop_Theme)
 *   POST /wp-json/tgs-pos/v1/shop-theme  { theme }        Lưu như AJAX tgs_pos_save_shop_theme
 *   GET  /wp-json/tgs-pos/v1/training                     Bài đào tạo (bảng chung wp_global_training_content — như pos-training.php)
 *
 * Quyền: như các AJAX cũ của các trang này — cookie đăng nhập + nonce `wp_rest`, tài khoản được dùng POS ở site này
 * (TGS_POS_Permission::current_user_can_use_pos; thiếu lớp đó thì đã đăng nhập + quyền read). AJAX cũ giữ nguyên.
 * Lớp đọc dữ liệu (dịch vụ báo cáo, thống kê nhật ký, giao diện) đều có thể vắng: thiếu thì trả 503, không lỗi PHP.
 */

if (!defined('ABSPATH')) {
    exit;
}

final class TGS_POS_Backoffice_Rest
{
    const NS = 'tgs-pos/v1';
    /** Bảng bài đào tạo dùng chung cả mạng (trang cũ đọc thẳng tên này). */
    const TRAINING_TABLE = 'wp_global_training_content';

    public static function init()
    {
        add_action('rest_api_init', [__CLASS__, 'routes']);
    }

    public static function routes()
    {
        $date = ['type' => 'string', 'sanitize_callback' => 'sanitize_text_field', 'validate_callback' => [__CLASS__, 'valid_date']];
        register_rest_route(self::NS, '/cskh', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'cskh'],
            'permission_callback' => [__CLASS__, 'can_use'],
            'args' => [
                'from' => $date,
                'to' => $date,
                'search' => ['type' => 'string', 'sanitize_callback' => 'sanitize_text_field'],
            ],
        ]);
        register_rest_route(self::NS, '/activity-log', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'activity_log'],
            'permission_callback' => [__CLASS__, 'can_use'],
            'args' => [
                'from' => $date,
                'to' => $date,
                'act' => ['type' => 'string', 'sanitize_callback' => 'sanitize_key'],
            ],
        ]);
        register_rest_route(self::NS, '/settings', [
            [
                'methods' => 'GET',
                'callback' => [__CLASS__, 'get_settings'],
                'permission_callback' => [__CLASS__, 'can_use'],
            ],
            [
                'methods' => 'POST',
                'callback' => [__CLASS__, 'save_settings'],
                'permission_callback' => [__CLASS__, 'can_use'],
            ],
        ]);
        register_rest_route(self::NS, '/shop-theme', [
            [
                'methods' => 'GET',
                'callback' => [__CLASS__, 'get_shop_theme'],
                'permission_callback' => [__CLASS__, 'can_use'],
            ],
            [
                'methods' => 'POST',
                'callback' => [__CLASS__, 'save_shop_theme'],
                'permission_callback' => [__CLASS__, 'can_use'],
            ],
        ]);
        register_rest_route(self::NS, '/training', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'training'],
            'permission_callback' => [__CLASS__, 'can_use'],
        ]);
    }

    /**
     * Cùng cổng quyền với các AJAX cũ của các trang này (chính sách / giao diện / lưu cấu hình): được dùng POS ở site đang mở.
     * Đây cũng là quyền ghi cấu hình cửa hàng và giao diện của trang cũ (không đòi quyền quản trị).
     */
    public static function can_use()
    {
        if (!is_user_logged_in()) return new WP_Error('rest_forbidden', 'Chưa đăng nhập.', ['status' => 401]);
        if (class_exists('TGS_POS_Rest_Guard') && ($denied = TGS_POS_Rest_Guard::site_denied())) return $denied;
        $ok = class_exists('TGS_POS_Permission') ? TGS_POS_Permission::current_user_can_use_pos() : current_user_can('read');
        if (!$ok) return new WP_Error('rest_forbidden', 'Tài khoản không được dùng máy bán ở cửa hàng này.', ['status' => 403]);
        return true;
    }

    public static function valid_date($value)
    {
        return $value === '' || $value === null || (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $value);
    }

    private static function err($status, $code, $message)
    {
        return new WP_Error($code, $message, ['status' => $status]);
    }

    /* ------------------------------------------------------------------ */
    /* Sổ chăm sóc khách hàng                                              */
    /* ------------------------------------------------------------------ */

    /** @param WP_REST_Request $r */
    public static function cskh($r)
    {
        if (!class_exists('TGS_POS_BCTK_Sales_Service')) {
            return self::err(503, 'not_ready', 'Chưa nạp dịch vụ báo cáo bán hàng của POS.');
        }
        $from = (string) ($r->get_param('from') ?: current_time('Y-m-d'));
        $to = (string) ($r->get_param('to') ?: $from);
        $rows = TGS_POS_BCTK_Sales_Service::cskh($from, $to, (string) $r->get_param('search'));
        return rest_ensure_response(['from' => $from, 'to' => $to, 'rows' => array_values((array) $rows)]);
    }

    /* ------------------------------------------------------------------ */
    /* Nhật ký hoạt động                                                   */
    /* ------------------------------------------------------------------ */

    /**
     * Mặc định: tới hôm nay, lùi đủ số ngày quét tối đa (MAX_DAYS) nhưng không trước mốc bắt đầu ghi. Trang cũ mặc định từ
     * đúng mốc bắt đầu ghi — nay đã quá MAX_DAYS ngày nên chỉ còn thấy tháng đầu; màn React lấy khoảng gần nhất.
     */
    public static function default_from($to)
    {
        $start = class_exists('TGS_POS_Activity_Stats') ? TGS_POS_Activity_Stats::LOG_START : $to;
        $days = class_exists('TGS_POS_Activity_Stats') ? max(1, (int) TGS_POS_Activity_Stats::MAX_DAYS) : 31;
        $ts = strtotime($to . ' 00:00:00 UTC');
        $back = $ts ? gmdate('Y-m-d', $ts - ($days - 1) * DAY_IN_SECONDS) : $to;
        return max($start, $back);
    }

    /** @param WP_REST_Request $r */
    public static function activity_log($r)
    {
        if (!class_exists('TGS_POS_Activity_Stats')) {
            return self::err(503, 'not_ready', 'Chưa nạp thống kê nhật ký hoạt động của POS.');
        }
        $S = 'TGS_POS_Activity_Stats';
        $today = current_time('Y-m-d');
        $to = (string) ($r->get_param('to') ?: $today);
        $from = (string) ($r->get_param('from') ?: self::default_from($to));
        $act = (string) $r->get_param('act');
        $blog_id = get_current_blog_id();

        $board = $S::leaderboard($from, $to);
        $me = $S::my_row($board, $blog_id);
        $band = $S::activity_band($board, $blog_id);
        $sum = $S::my_summary($from, $to);
        $goal = $S::today_goal();
        $log = $S::my_log(['from' => $from, 'to' => $to, 'action' => $act]);
        $labels = class_exists('TGS_POS_Activity_Logger') ? (array) TGS_POS_Activity_Logger::get_action_types() : [];

        $hours = [];
        foreach ((array) $sum['by_hour'] as $h => $v) {
            $hours[] = ['hour' => (int) $h, 'events' => (int) $v['events'], 'orders' => (int) $v['orders']];
        }
        $days = [];
        foreach (array_reverse((array) $sum['by_day'], true) as $ymd => $d) {
            $days[] = [
                'date' => (string) $ymd, 'orders' => (int) $d['orders'], 'events' => (int) $d['events'],
                'firstAt' => (string) ($d['first_at'] ?? ''), 'lastAt' => (string) ($d['last_at'] ?? ''),
                'minutes' => (int) ($d['minutes'] ?? 0), 'hoursActive' => (int) ($d['hours_active'] ?? 0),
            ];
        }
        $shop = static function ($row) use ($blog_id) {
            return [
                'blogId' => (int) $row['blog_id'], 'siteCode' => (string) $row['site_code'], 'name' => (string) $row['name'],
                'minutes' => (int) $row['minutes'], 'hours' => (float) $row['hours'], 'events' => (int) $row['events'],
                'mine' => (int) $row['blog_id'] === (int) $blog_id,
            ];
        };
        $entries = [];
        foreach ((array) $log['rows'] as $row) {
            $bits = [];
            foreach ((array) ($row['data'] ?? []) as $k => $v) {
                if (is_scalar($v) && (string) $v !== '' && (string) $v !== '0') $bits[] = $k . ': ' . $v;
            }
            $entries[] = [
                'time' => (string) ($row['timestamp'] ?? ''),
                'user' => (string) ($row['display_name'] ?? ($row['user_login'] ?? '')),
                'action' => (string) ($row['action'] ?? ''),
                'actionLabel' => (string) ($row['action_label'] ?? ($labels[$row['action'] ?? ''] ?? ($row['action'] ?? ''))),
                'device' => (string) ($row['device_label'] ?? ''),
                'detail' => implode(' · ', $bits),
            ];
        }
        $counts = [];
        foreach ((array) $log['counts'] as $key => $n) {
            $counts[] = ['action' => (string) $key, 'label' => (string) ($labels[$key] ?? $key), 'count' => (int) $n];
        }
        $action_types = [];
        foreach ($labels as $key => $label) $action_types[] = ['key' => (string) $key, 'label' => (string) $label];

        return rest_ensure_response([
            'from' => $from,
            'to' => $to,
            'today' => $today,
            'logStart' => (string) $S::LOG_START,
            'announceFrom' => (string) $S::ANNOUNCE_FROM,
            'maxDays' => (int) $S::MAX_DAYS,
            'shift' => ['start' => (int) $S::SHIFT_START, 'end' => (int) $S::SHIFT_END],
            'actionTypes' => $action_types,
            'band' => ['key' => (string) $band['key'], 'label' => (string) $band['label'], 'hint' => (string) $band['hint']],
            'summary' => [
                'orders' => (int) $sum['total']['orders'],
                'events' => (int) $sum['total']['events'],
                'lastOrderAt' => (string) $sum['last_order_at'],
                'peakHour' => $sum['peak_hour'] === null ? null : (int) $sum['peak_hour'],
                'minutes' => (int) $sum['minutes'],
                'hours' => (float) $sum['hours'],
                'shiftHoursCovered' => (int) $sum['shift_hours_covered'],
                'shiftHoursTotal' => (int) $sum['shift_hours_total'],
                'shiftPercent' => (int) $sum['shift_percent'],
                'byHour' => $hours,
                'byDay' => $days,
            ],
            'goal' => [
                'today' => (int) $goal['today'], 'yesterday' => (int) $goal['yesterday'], 'remaining' => (int) $goal['remaining'],
                'reached' => (bool) $goal['reached'], 'percent' => (int) $goal['percent'],
            ],
            'board' => [
                'shopCount' => (int) $board['shop_count'],
                'builtAt' => (string) $board['built_at'],
                'rows' => array_map($shop, (array) $board['rows']),
                'me' => $me ? $shop($me) : null,
            ],
            'log' => ['total' => (int) $log['total'], 'counts' => $counts, 'rows' => $entries],
        ]);
    }

    /* ------------------------------------------------------------------ */
    /* Cài đặt — thông tin cửa hàng in lên phiếu                           */
    /* ------------------------------------------------------------------ */

    public static function settings_payload()
    {
        return [
            'storeName' => (string) get_option('tgs_shop_name', ''),
            'siteName' => (string) get_bloginfo('name'),
            'storePhone' => (string) get_option('tgs_shop_phone', '1900636605'),
            'storeHours' => (string) get_option('tgs_shop_hours', '7h - 21h30'),
            'storeWebsite' => (string) get_option('tgs_shop_website', 'www.thegioisua.com'),
            'storeLogo' => (string) get_option('tgs_shop_logo', TMDPOS_PLUGIN_URL . 'assets/images/logo.webp'),
        ];
    }

    public static function get_settings()
    {
        return rest_ensure_response(self::settings_payload());
    }

    /**
     * Ghi đúng 5 option, đúng cách làm sạch của AJAX tgs_pos_save_receipt_settings (trang Cài đặt cũ). Trường không gửi thì giữ
     * giá trị đang có (trang cũ luôn gửi đủ 5 trường, kể cả website / logo ẩn).
     *
     * @param WP_REST_Request $r
     */
    public static function save_settings($r)
    {
        $body = json_decode((string) $r->get_body(), true);
        $in = is_array($body) ? $body : (array) $r->get_params();
        $cur = self::settings_payload();
        $text = static function ($key) use ($in, $cur) {
            return array_key_exists($key, $in) ? sanitize_text_field((string) $in[$key]) : $cur[$key];
        };
        $name = $text('storeName');
        $phone = $text('storePhone');
        $hours = $text('storeHours');
        $website = $text('storeWebsite');
        $logo = array_key_exists('storeLogo', $in) ? esc_url_raw((string) $in['storeLogo']) : $cur['storeLogo'];
        if (mb_strlen($name) > 200 || mb_strlen($phone) > 50 || mb_strlen($hours) > 100 || mb_strlen($website) > 200) {
            return self::err(422, 'invalid', 'Thông tin cửa hàng dài quá.');
        }
        update_option('tgs_shop_name', $name);
        update_option('tgs_shop_phone', $phone);
        update_option('tgs_shop_website', $website);
        update_option('tgs_shop_hours', $hours);
        update_option('tgs_shop_logo', $logo);
        // Cùng dòng nhật ký với trang cũ (TGS_POS_Activity_Hook::log_receipt_settings).
        if (class_exists('TGS_POS_Activity_Logger')) {
            TGS_POS_Activity_Logger::instance()->log('receipt_settings_update', []);
        }
        return rest_ensure_response(self::settings_payload());
    }

    /* ------------------------------------------------------------------ */
    /* Giao diện bán hàng                                                  */
    /* ------------------------------------------------------------------ */

    public static function shop_theme_payload()
    {
        $T = 'TGS_POS_Shop_Theme';
        $themes = [];
        foreach ($T::selectable() as $key => $theme) {
            $themes[] = [
                'key' => (string) $key,
                'label' => (string) ($theme['label'] ?? $key),
                'note' => (string) ($theme['note'] ?? ''),
                'previewUrl' => (string) $T::preview_url($theme),
                'previewBg' => trim((string) ($theme['preview_bg'] ?? '')),
            ];
        }
        return [
            'themes' => $themes,
            'saved' => (string) $T::saved_key(),
            'defaultKey' => (string) $T::DEFAULT_KEY,
            'siteName' => (string) get_bloginfo('name'),
        ];
    }

    public static function get_shop_theme()
    {
        if (!class_exists('TGS_POS_Shop_Theme')) {
            return self::err(503, 'not_ready', 'Chưa nạp phần giao diện bán hàng của POS.');
        }
        // Như trang cũ: mở trang chọn = đã biết có tính năng (tắt phần tô nổi bật ở nút menu).
        TGS_POS_Shop_Theme::mark_seen();
        return rest_ensure_response(self::shop_theme_payload());
    }

    /** @param WP_REST_Request $r */
    public static function save_shop_theme($r)
    {
        if (!class_exists('TGS_POS_Shop_Theme')) {
            return self::err(503, 'not_ready', 'Chưa nạp phần giao diện bán hàng của POS.');
        }
        $body = json_decode((string) $r->get_body(), true);
        $key = is_array($body) ? (string) ($body['theme'] ?? '') : (string) $r->get_param('theme');
        $saved = TGS_POS_Shop_Theme::save($key);
        return rest_ensure_response(array_merge(self::shop_theme_payload(), [
            'label' => (string) (TGS_POS_Shop_Theme::themes()[$saved]['label'] ?? $saved),
        ]));
    }

    /* ------------------------------------------------------------------ */
    /* Đào tạo                                                             */
    /* ------------------------------------------------------------------ */

    /** Mã video YouTube từ link (?v=… hoặc youtu.be/…), như trang cũ. */
    public static function youtube_id($url)
    {
        $url = (string) $url;
        if (preg_match('/[?&]v=([^&]+)/', $url, $m) || preg_match('/youtu\.be\/([^?]+)/', $url, $m)) {
            return preg_match('/^[A-Za-z0-9_-]{6,20}$/', $m[1]) ? $m[1] : '';
        }
        return '';
    }

    /** Một bài đào tạo (dòng bảng) → JSON gọn cho màn React. */
    public static function training_item(array $row)
    {
        $structure = json_decode((string) ($row['training_structure'] ?? ''), true);
        $tabs = [];
        foreach ((array) ($structure['tabs'] ?? []) as $tab) {
            $lessons = [];
            foreach ((array) ($tab['lessons'] ?? []) as $lesson) {
                $faqs = [];
                foreach ((array) ($lesson['faqs'] ?? []) as $faq) {
                    $faqs[] = ['question' => (string) ($faq['question'] ?? ''), 'answer' => (string) ($faq['answer'] ?? '')];
                }
                $resources = [];
                foreach ((array) ($lesson['resources'] ?? []) as $res) {
                    $resources[] = [
                        'title' => (string) ($res['resource_title'] ?? ''),
                        'type' => (string) ($res['resource_type'] ?? ''),
                        'url' => esc_url_raw((string) ($res['resource_url'] ?? '')),
                    ];
                }
                $lessons[] = [
                    'title' => (string) ($lesson['lesson_title'] ?? ''),
                    'youtubeId' => self::youtube_id($lesson['youtube_url'] ?? ''),
                    'description' => (string) ($lesson['description'] ?? ''),
                    'faqs' => $faqs,
                    'resources' => $resources,
                ];
            }
            $tabs[] = ['title' => (string) ($tab['tab_title'] ?? ''), 'lessons' => $lessons];
        }
        return [
            'id' => (int) ($row['training_id'] ?? 0),
            'title' => (string) ($row['training_title'] ?? ''),
            'type' => (string) ($row['training_type'] ?? ''),
            'tabs' => $tabs,
        ];
    }

    public static function training()
    {
        global $wpdb;
        $table = self::TRAINING_TABLE;
        $was = $wpdb->suppress_errors(true);
        $exists = (string) $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table;
        $rows = $exists ? ($wpdb->get_results(
            "SELECT training_id, training_title, training_type, training_structure FROM {$table}
             WHERE is_deleted = 0 AND training_status = 1 ORDER BY training_order ASC, training_id ASC",
            ARRAY_A
        ) ?: []) : [];
        $wpdb->suppress_errors($was);
        return rest_ensure_response(['items' => array_map([__CLASS__, 'training_item'], $rows)]);
    }
}

TGS_POS_Backoffice_Rest::init();
