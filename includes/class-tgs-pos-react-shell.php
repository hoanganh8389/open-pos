<?php
/**
 * Vỏ WordPress cho POS React (docs/ke-hoach-react-api/04 §3).
 *
 * - Từ 26/11/2026 mọi shop chạy POS React (anh Hoàng chốt: không còn đổi qua lại màn mới / cũ). Màn bán PHP cũ không mở được
 *   nữa (chuyển về /pos/). Shop chưa nối kế toán: /pos/ báo cách nối (Quản trị mạng → Cài đặt → POS React xem tình trạng).
 * - [2026-12-23] Cổng mở màn bán theo shop: sale_gate() — công tắc "Bắt buộc nối kế toán mới cho bán" (mặc định bật). Shop đã nối mà
 *   kế toán sập vẫn mở màn bán (React bán dự phòng). Bản hybrid không mang API giả (MSW) nên không còn "bán bằng dữ liệu giả".
 * - /pos/ và mọi /pos/* trả cùng một trang vỏ (React tự định tuyến), nạp bundle
 *   ở tgs_pos/react/dist qua manifest Vite.
 * - Vé SSO HMAC-SHA256 sống 60 giây, React đổi lấy phiên API (`POST /pos/auth/exchange`).
 *
 * Cấu hình (wp-config.php, đều không bắt buộc khi chạy local với fake API):
 * - TGS_POS_SSO_SECRET     khoá chung với server POS. Thiếu thì lấy khoá đăng nhập của Cổng kế toán
 *                          (Cổng kế toán, = WP_SSO_SECRET bên kế toán); không có nữa thì ký bằng wp_salt
 *                          (server thật sẽ từ chối).
 * - TGS_POS_API_BASE       gốc API, mặc định /api/v1 (chỉ bản dựng mock / máy dev; bản hybrid không có API giả). Module pos của phần mềm
 *                          kế toán: <địa chỉ kế toán>/api/v1/m (S-MP-8) — React đổi vé ở <địa chỉ kế toán>/api/v1/auth/wp-sso;
 *                          bên kế toán phải có địa chỉ shop trong CORS_ORIGINS.
 * - TGS_POS_STRICT_INBOUND false = máy bán chỉ ghi nhật ký khi phản hồi kế toán sai khuôn / bất thường (mặc định: chặn, G1).
 * - TGS_POS_REACT_DIST_DIR / TGS_POS_REACT_DIST_URL   thư mục build, mặc định tgs_pos/react/dist (mã nguồn React ở tgs_pos/react, từ 18/11/2026).
 */

if (!defined('ABSPATH')) {
    exit;
}

final class TGS_POS_React_Shell
{
    const OPTION = 'tgs_pos_engine';
    const QUERY_VAR = 'tgs_pos_react_path';
    /** Đổi khi sửa luật rewrite, để mỗi site tự flush lại một lần. */
    const REWRITE_VERSION = '1';
    const TICKET_TTL = 60;
    /** Service worker của fake API. Không đuôi .js để nginx không coi là file tĩnh. */
    const MOCK_WORKER_PATH = 'mock-sw';
    /** [2026-12-26] G9a: service worker giữ vỏ máy bán khi mất mạng (chỉ shop nguồn `local`), phục vụ dưới /pos/ để có phạm vi /pos/. */
    const OFFLINE_WORKER_PATH = 'offline-sw.js';
    const OFFLINE_WORKER_FILE = 'pos-offline-sw.js';
    /**
     * [2026-12-23] Q1 (Hoàng chốt 23/12): tuỳ chọn site "Bắt buộc nối kế toán mới cho bán" — mặc định BẬT (không có option = bật).
     * Lưu '0' khi tắt. Chỉ quản trị site đó (manage_options) hoặc quản trị mạng được đổi (can_change_require_accounting).
     */
    const OPT_REQUIRE_ACCOUNTING = 'tgs_pos_require_accounting';
    const REQUIRE_ACCOUNTING_ACTION = 'tgs_pos_require_accounting_save';
    const REQUIRE_ACCOUNTING_PAGE = 'tgs-pos-noi-ke-toan';
    /**
     * [2026-12-23] P-0 (Hoàng duyệt 23/12): dấu "đã từng nối kế toán" theo site = thời điểm (unix) cổng thấy shop đã nối lần đầu.
     * Ghi một lần (add_option không ghi đè), không bao giờ tự xoá; chỉ quản trị mạng xoá tay ở màn mạng POS React.
     */
    const OPT_LINKED_AT = 'tgs_pos_ketoan_linked_at';
    const CLEAR_LINKED_ACTION = 'tgs_pos_ketoan_linked_clear';
    /** [2026-12-24] G5: quản trị mạng đổi nguồn chứng từ bán (tgs_pos_source_mode) của từng shop ở màn mạng "POS React". */
    const SOURCE_MODE_ACTION = 'tgs_pos_source_mode_save';
    /**
     * [2027-01-01] Cột "Kế toán" ở màn mạng "POS React": kết quả kiểm nối thật (filter tgs_pos_ketoan_site_linked của cầu nối) LƯU LẠI theo site,
     * để mở màn không bắt tay đồng bộ cho mọi site. Tuỳ chọn mạng: [blog_id => ['linked' => bool, 'reason' => string, 'at' => unix]].
     * Chỉ để hiển thị — cổng bán (sale_gate) không đọc tuỳ chọn này.
     */
    const LINK_CHECKS_OPTION = 'tgs_pos_ketoan_link_checks';
    const RECHECK_LINK_ACTION = 'tgs_pos_ketoan_link_recheck';
    /** Ba trạng thái hiển thị + mã lý do chưa nối thật (lý do do cầu nối trả qua filter tgs_pos_ketoan_site_link_reason). */
    const LINK_UNCONFIGURED = 'unconfigured';
    const LINK_CONFIGURED = 'configured';
    const LINK_LINKED = 'linked';
    const LINK_REASONS = ['no_branch', 'not_pulled', 'handshake_failed', 'unchecked', 'unknown'];

    public static function init()
    {
        add_action('init', [__CLASS__, 'add_rewrite'], 20);
        add_filter('query_vars', [__CLASS__, 'query_vars']);
        add_filter('redirect_canonical', [__CLASS__, 'keep_spa_url']);
        // Sau kiểm quyền site (ưu tiên 1) và cổng đối soát (2), trước template POS cũ.
        add_action('template_redirect', [__CLASS__, 'maybe_render'], 5);
        // Sau khi POS cũ chọn template (page_template ưu tiên 10): trang cũ đã có màn React thì chuyển sang (A5).
        add_filter('template_include', [__CLASS__, 'redirect_legacy_page'], 99);
        // [2026-11-26 Võ Hoàng] Màn mạng "POS React" chỉ còn xem tình trạng nối kế toán từng shop (bỏ ô chọn React / POS cũ).
        add_action('network_admin_menu', [__CLASS__, 'network_menu']);
        // [2026-12-23] Q1: công tắc "Bắt buộc nối kế toán mới cho bán" — trang của shop (quản trị site) + cột ở màn mạng "POS React".
        add_action('admin_menu', [__CLASS__, 'site_menu']);
        add_action('admin_post_tgs_pos_require_accounting_save', [__CLASS__, 'handle_require_accounting_save']); // = REQUIRE_ACCOUNTING_ACTION; không có bản nopriv
        add_action('admin_post_tgs_pos_ketoan_linked_clear', [__CLASS__, 'handle_clear_linked']); // = CLEAR_LINKED_ACTION; chỉ quản trị mạng, không nopriv
        add_action('admin_post_tgs_pos_source_mode_save', [__CLASS__, 'handle_source_mode_save']); // = SOURCE_MODE_ACTION; chỉ quản trị mạng, không nopriv
        add_action('admin_post_tgs_pos_ketoan_link_recheck', [__CLASS__, 'handle_recheck_link']); // = RECHECK_LINK_ACTION; chỉ quản trị mạng, không nopriv
    }

    public static function is_react($blog_id = null)
    {
        return self::engine($blog_id) === 'react';
    }

    /** @var array<int,bool> blog_id → kế toán của shop đã sẵn sàng (cache trong một yêu cầu). */
    private static $ready_cache = [];

    /**
     * Chế độ máy bán của một shop — luôn 'react'.
     * [2026-11-26 Võ Hoàng] Anh Hoàng chốt 26/11: "Chỉ dùng React thôi, không có đổi qua lại giữa màn mới cũ nữa". Bỏ cờ chọn
     * React / POS cũ theo shop (option `tgs_pos_engine` không còn được đọc), bỏ filter `tgs_pos_default_engine`. Shop chưa nối kế
     * toán vẫn mở /pos/ bằng React nhưng thấy lời báo cách nối (render_not_connected), không quay về màn bán PHP cũ. Mọi chỗ đọc
     * is_react() (hàng rào ghi, bản sao sổ, đề nghị chuyển kho, khoá màn tích điểm) nay coi mọi shop là React.
     * Chế độ dự phòng khi kế toán gián đoạn (A7) là của chính máy bán React — không đổi.
     */
    public static function engine($blog_id = null)
    {
        return 'react';
    }

    /** Giữ tên hàm cũ cho nơi gọi bên ngoài: luôn 'react' (26/11). */
    public static function default_engine($blog_id = null)
    {
        return 'react';
    }

    /** Shop có cầu nối kế toán với địa chỉ + khoá API chưa. Không có cầu nối → false. */
    public static function accounting_ready($blog_id)
    {
        $blog_id = (int) $blog_id;
        if (!array_key_exists($blog_id, self::$ready_cache)) {
            $ok = false;
            if (class_exists('TGS_Acc_Api_Client') && method_exists('TGS_Acc_Api_Client', 'for_blog')) {
                try {
                    $ok = (bool) TGS_Acc_Api_Client::for_blog($blog_id)->ready();
                } catch (Throwable $e) {
                    $ok = false;
                }
            }
            self::$ready_cache[$blog_id] = $ok;
        }
        return self::$ready_cache[$blog_id];
    }

    /* ------------------------------------------------------------------ */
    /* Định tuyến                                                          */
    /* ------------------------------------------------------------------ */

    public static function add_rewrite()
    {
        add_rewrite_rule('^pos/(.+?)/?$', 'index.php?pagename=pos&' . self::QUERY_VAR . '=$matches[1]', 'top');
        // Luật rewrite lưu theo site: flush một lần khi đổi phiên bản luật (shop từng chạy POS cũ có dấu ':legacy' → flush lại).
        $stamp = self::REWRITE_VERSION . ':react';
        if (get_option('tgs_pos_react_rewrite') !== $stamp) {
            flush_rewrite_rules(false);
            update_option('tgs_pos_react_rewrite', $stamp, true);
        }
    }

    public static function query_vars($vars)
    {
        $vars[] = self::QUERY_VAR;
        return $vars;
    }

    /** /pos/sale là đường của React, WP không được chuyển hướng về /pos/. */
    public static function keep_spa_url($redirect_url)
    {
        return get_query_var(self::QUERY_VAR) !== '' ? false : $redirect_url;
    }

    public static function maybe_render()
    {
        if (!self::is_react()) {
            return;
        }
        $path = (string) get_query_var(self::QUERY_VAR);
        if ($path === '' && !is_page('pos')) {
            return;
        }
        if ($path === self::MOCK_WORKER_PATH) {
            self::serve_mock_worker();
            exit;
        }
        if ($path === self::OFFLINE_WORKER_PATH) {
            self::serve_offline_worker();
            exit;
        }
        if (!is_user_logged_in()) {
            wp_safe_redirect(wp_login_url(home_url('/pos/' . $path)));
            exit;
        }
        nocache_headers();
        // [2026-12-22] SEC-07: chỉ người được dùng POS ở cửa hàng này mới mở máy bán (và nhận vé pos:sell).
        if (class_exists('TGS_POS_Permission') && method_exists('TGS_POS_Permission', 'site_access_error')) {
            $denied = TGS_POS_Permission::site_access_error();
            if ($denied) {
                self::render_forbidden($denied);
                exit;
            }
        }
        // [2026-11-26 Võ Hoàng] Chỉ còn React: shop chưa nối kế toán thì báo cách nối, không quay về màn bán PHP cũ.
        // [2026-12-23] RULE-4-F1 + Q1: bản hybrid không còn API giả (MSW), nên shop CHƯA TỪNG nối kế toán không bao giờ mở màn bán
        // (trước đây: bán bằng dữ liệu giả). Shop đã nối mà kế toán đang sập vẫn mở màn bán → React tự vào bán dự phòng (sale_gate).
        $gate = self::sale_gate(get_current_blog_id());
        if ($gate !== 'shell') {
            self::render_gate($gate);
            exit;
        }
        self::render_shell();
        exit;
    }

    /** [2026-12-22] SEC-07: màn 403 khi tài khoản không được dùng máy bán của cửa hàng này (mã lỗi ổn định, câu tiếng Việt). */
    private static function render_forbidden($error)
    {
        status_header(403);
        header('Content-Type: text/html; charset=utf-8');
        $code = esc_html((string) $error->get_error_code());
        $msg = esc_html((string) $error->get_error_message());
        $user = wp_get_current_user();
        $who = esc_html($user && $user->exists() ? (string) ($user->display_name ?: $user->user_login) : '');
        $logout = esc_url(wp_logout_url(home_url('/pos/')));
        echo '<!DOCTYPE html><html lang="vi"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<meta name="robots" content="noindex"><title>Không có quyền dùng máy bán</title>'
            . '<style>body{font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif;background:#f5f6f8;color:#1f2937;margin:0;display:flex;min-height:100vh;align-items:center;justify-content:center}'
            . '.box{background:#fff;max-width:480px;margin:16px;padding:28px;border-radius:12px;box-shadow:0 2px 12px rgba(0,0,0,.08)}h1{font-size:20px;margin:0 0 12px}'
            . 'p{line-height:1.5;margin:0 0 12px}code{background:#f3f4f6;padding:2px 6px;border-radius:4px;font-size:13px}a.btn{display:inline-block;background:#2563eb;color:#fff;padding:10px 16px;border-radius:8px;text-decoration:none}</style>'
            . '</head><body><main class="box" role="alert"><h1>Không có quyền dùng máy bán</h1>'
            . '<p>' . $msg . '</p>'
            . ($who !== '' ? '<p>Tài khoản đang đăng nhập: <strong>' . $who . '</strong></p>' : '')
            . '<p>Mã lỗi: <code data-error-code="' . $code . '">' . $code . '</code></p>'
            . '<p><a class="btn" href="' . $logout . '">Đăng nhập tài khoản khác</a></p></main></body></html>';
    }

    /** Máy bán gọi module pos của phần mềm kế toán thật (TGS_POS_API_BASE = …/api/v1/m), không phải API giả. */
    public static function uses_accounting()
    {
        return defined('TGS_POS_API_BASE') && preg_match('#/m/?$#', (string) TGS_POS_API_BASE);
    }

    /**
     * [2026-12-23] Shop đã nối kế toán: gốc API là module pos kế toán (TGS_POS_API_BASE …/m) VÀ cầu nối có địa chỉ + khoá cho shop.
     * Chỉ đọc cấu hình, KHÔNG gọi kế toán: kế toán đang sập / mất mạng vẫn là "đã nối" (màn bán mở, React vào bán dự phòng).
     */
    public static function accounting_connected($blog_id)
    {
        return self::uses_accounting() && self::accounting_ready($blog_id);
    }

    /** [2026-12-23] Thời điểm shop được thấy đã nối kế toán lần đầu (0 = chưa từng). Tuỳ chọn autoload: đọc không tốn truy vấn. */
    public static function linked_at($blog_id)
    {
        return (int) TGS_POS_Site::opt((int) $blog_id, self::OPT_LINKED_AT, 0);
    }

    /**
     * [2026-12-30] G9b (phiếu UAT 8.2): site đã THẬT SỰ nối kế toán chưa — điều kiện ghi dấu "đã từng nối".
     * Trước: chỉ cần cầu nối có địa chỉ + khoá (accounting_connected) — mà cầu nối dùng khoá chung của mạng cho mọi site, nên shop mới (chưa có
     * mã chi nhánh, chưa kéo danh mục) vừa mở /pos/ đã bị ghi dấu và chặn "chưa nối" (8.1) không bao giờ bật.
     * Nay: cầu nối có cấu hình VÀ filter `tgs_pos_ketoan_site_linked` trả true — cầu nối (open-ketoan-bridge) trả lời: bắt tay kế toán được
     * bằng khoá của site + đã kéo xong danh mục cho đúng site đó (chi nhánh của site có ở kế toán). Không có cầu nối / cầu nối bản cũ → false.
     * Chỉ hỏi khi shop CHƯA có dấu (shop đã có dấu không đi qua đây — giữ nguyên hành vi).
     * Đường lùi về cách cũ (ghi dấu khi có địa chỉ + khoá): add_filter('tgs_pos_ketoan_site_linked', '__return_true') trong mu-plugin.
     */
    public static function site_linked($blog_id)
    {
        $blog_id = (int) $blog_id;
        if (!self::accounting_connected($blog_id)) {
            return false;
        }
        try {
            return (bool) apply_filters('tgs_pos_ketoan_site_linked', false, $blog_id);
        } catch (Throwable $e) {
            return false;
        }
    }

    /** Ghi dấu "đã từng nối" một lần — add_option không ghi đè giá trị đã có. Chỉ gọi khi site_linked() đúng. */
    private static function mark_linked($blog_id)
    {
        $blog_id = (int) $blog_id;
        if (self::linked_at($blog_id) > 0) {
            return;
        }
        $switched = is_multisite() && $blog_id !== (int) get_current_blog_id();
        if ($switched) {
            switch_to_blog($blog_id);
        }
        add_option(self::OPT_LINKED_AT, (string) time(), '', 'yes');
        if ($switched) {
            restore_current_blog();
        }
    }

    /**
     * [2027-01-01] Kiểm nối thật cho một site NGAY BÂY GIỜ (gọi cầu nối — có thể bắt tay kế toán, đệm 60 giây ở cầu nối) rồi lưu kết quả để
     * màn mạng hiển thị. Chỉ dùng cho nút "Kiểm lại" của quản trị mạng; không ghi dấu "đã từng nối", không đổi chặn bán.
     *
     * @param int $blog_id Site cần kiểm.
     * @return array{state: string, reason: string, at: int} Trạng thái theo link_status().
     */
    public static function recheck_link($blog_id)
    {
        $blog_id = (int) $blog_id;
        if (!self::accounting_connected($blog_id)) {
            self::save_link_check($blog_id, null);
            return self::link_status($blog_id);
        }
        $linked = self::site_linked($blog_id);
        $reason = '';
        if (!$linked) {
            try {
                $reason = (string) apply_filters('tgs_pos_ketoan_site_link_reason', '', $blog_id);
            } catch (Throwable $e) {
                $reason = '';
            }
            // Cầu nối bản cũ (không trả lý do) hoặc hai filter trả lời lệch nhau → "không rõ", không đoán.
            if (!in_array($reason, ['no_branch', 'not_pulled', 'handshake_failed'], true)) {
                $reason = 'unknown';
            }
        }
        self::save_link_check($blog_id, ['linked' => $linked, 'reason' => $reason, 'at' => time()]);
        return self::link_status($blog_id);
    }

    /** Ghi / xoá kết quả kiểm đã lưu của một site (null = xoá). */
    private static function save_link_check($blog_id, $row)
    {
        $all = get_site_option(self::LINK_CHECKS_OPTION, []);
        $all = is_array($all) ? $all : [];
        if ($row === null) {
            unset($all[(int) $blog_id]);
        } else {
            $all[(int) $blog_id] = $row;
        }
        update_site_option(self::LINK_CHECKS_OPTION, $all);
    }

    /**
     * [2027-01-01] Trạng thái nối kế toán để HIỂN THỊ ở màn mạng — KHÔNG gọi mạng (chỉ đọc cấu hình + kết quả lưu của lần "Kiểm lại" gần nhất):
     *   unconfigured — chưa có địa chỉ + khoá kế toán cho site (accounting_connected sai);
     *   configured   — đã cấu hình nhưng chưa nối thật: reason = no_branch | not_pulled | handshake_failed | unknown, hoặc unchecked (chưa kiểm);
     *   linked       — lần kiểm gần nhất filter tgs_pos_ketoan_site_linked trả true.
     *
     * @param int $blog_id Site.
     * @return array{state: string, reason: string, at: int}
     */
    public static function link_status($blog_id)
    {
        $blog_id = (int) $blog_id;
        if (!self::accounting_connected($blog_id)) {
            return ['state' => self::LINK_UNCONFIGURED, 'reason' => '', 'at' => 0];
        }
        $all = get_site_option(self::LINK_CHECKS_OPTION, []);
        $row = (is_array($all) && isset($all[$blog_id]) && is_array($all[$blog_id])) ? $all[$blog_id] : null;
        if ($row === null) {
            return ['state' => self::LINK_CONFIGURED, 'reason' => 'unchecked', 'at' => 0];
        }
        $at = (int) ($row['at'] ?? 0);
        if (!empty($row['linked'])) {
            return ['state' => self::LINK_LINKED, 'reason' => '', 'at' => $at];
        }
        $reason = (string) ($row['reason'] ?? '');
        return ['state' => self::LINK_CONFIGURED, 'reason' => in_array($reason, self::LINK_REASONS, true) ? $reason : 'unknown', 'at' => $at];
    }

    /** Chữ hiển thị cho link_status() (cột "Kế toán" ở màn mạng). */
    public static function link_status_text(array $status)
    {
        if ($status['state'] === self::LINK_LINKED) {
            return 'đã nối';
        }
        if ($status['state'] === self::LINK_UNCONFIGURED) {
            return 'chưa cấu hình (thiếu địa chỉ / khoá kế toán)';
        }
        $why = [
            'no_branch' => 'thiếu mã chi nhánh',
            'not_pulled' => 'chưa kéo danh mục thấy chi nhánh của shop',
            'handshake_failed' => 'bắt tay kế toán lỗi',
            'unchecked' => 'chưa kiểm — bấm "Kiểm lại"',
            'unknown' => 'không rõ lý do (cầu nối chưa trả lý do)',
        ];
        return 'đã cấu hình, chưa nối thật — ' . ($why[$status['reason']] ?? $why['unknown']);
    }

    /** admin-post: quản trị mạng bấm "Kiểm lại" nối kế toán cho một shop. */
    public static function handle_recheck_link()
    {
        $blog_id = isset($_POST['blog_id']) ? absint(wp_unslash($_POST['blog_id'])) : 0;
        if (!is_user_logged_in() || !is_super_admin() || $blog_id <= 0 || (is_multisite() && !get_site($blog_id))) {
            wp_die('Chỉ quản trị mạng được kiểm lại nối kế toán.', 403);
        }
        check_admin_referer(self::RECHECK_LINK_ACTION . '_' . $blog_id);
        self::recheck_link($blog_id);
        wp_safe_redirect(add_query_arg('tgs_checked', (string) $blog_id, network_admin_url('settings.php?page=tgs-pos-engine')));
        exit;
    }

    /** admin-post: quản trị mạng xoá tay dấu "đã từng nối" của một shop (nối nhầm). */
    public static function handle_clear_linked()
    {
        $blog_id = isset($_POST['blog_id']) ? absint(wp_unslash($_POST['blog_id'])) : 0;
        if (!is_user_logged_in() || !is_super_admin() || $blog_id <= 0 || (is_multisite() && !get_site($blog_id))) {
            wp_die('Không có quyền xoá dấu đã nối.', 403);
        }
        check_admin_referer(self::CLEAR_LINKED_ACTION . '_' . $blog_id);
        TGS_POS_Site::del($blog_id, self::OPT_LINKED_AT);
        wp_safe_redirect(add_query_arg('tgs_saved', '1', network_admin_url('settings.php?page=tgs-pos-engine')));
        exit;
    }

    /** [2026-12-23] Q1: tuỳ chọn site "Bắt buộc nối kế toán mới cho bán". Mặc định BẬT; chỉ giá trị lưu '0' mới là tắt. */
    public static function require_accounting($blog_id = null)
    {
        $blog_id = $blog_id ? (int) $blog_id : get_current_blog_id();
        return (string) TGS_POS_Site::opt($blog_id, self::OPT_REQUIRE_ACCOUNTING, '1') !== '0';
    }

    public static function set_require_accounting($blog_id, $on)
    {
        return TGS_POS_Site::set((int) $blog_id, self::OPT_REQUIRE_ACCOUNTING, $on ? '1' : '0');
    }

    /**
     * [2026-12-23] Đường bán độc lập (không kế toán, dữ liệu nhập tay ở tsm — luật P-0; sau này app máy tính) đã sẵn sàng chưa.
     * G5: shop nguồn `local` (quản trị mạng đổi) → true; shop ketoan → false. Bộ lọc `tgs_pos_standalone_sale_ready` vẫn ghi đè được.
     * Không bao giờ dùng API giả (MSW) cho đường này.
     */
    public static function standalone_ready($blog_id)
    {
        // [2026-12-24 Võ Hoàng] G5 — shop nguồn `local` có đường bán ở WP (TGS_POS_Local_Orders + máy bán chế độ local) → sẵn sàng (đóng góp)
        $ready = class_exists('TGS_POS_Local_Api') && TGS_POS_Local_Api::is_local((int) $blog_id);
        return (bool) apply_filters('tgs_pos_standalone_sale_ready', $ready, (int) $blog_id);
    }

    /**
     * [2026-12-23] Cổng mở màn bán /pos/ của một shop:
     * - 'shell'                : có dấu đã từng nối (kể cả kế toán đang sập — bán dự phòng); chưa có dấu mà site_linked() đúng (ghi dấu);
     *                            hoặc đã tắt bắt buộc và đường bán độc lập sẵn sàng.
     * - 'not_connected'        : chưa từng nối, tuỳ chọn bắt buộc BẬT (mặc định) → màn "Cửa hàng chưa nối phần mềm kế toán".
     * - 'standalone_not_ready' : chưa từng nối, tuỳ chọn TẮT, đường bán độc lập chưa có → màn "Chế độ bán độc lập chưa sẵn sàng".
     */
    public static function sale_gate($blog_id)
    {
        // [2026-12-23] P-0: đã từng nối (có dấu) → luôn mở màn bán, kể cả cầu nối tắt / mất cấu hình / kế toán sập (React bán dự phòng).
        if (self::linked_at($blog_id) > 0) {
            return 'shell';
        }
        // [2026-12-30] G9b: chưa có dấu → chỉ coi là đã nối (và ghi dấu) khi bắt tay kế toán được + đã kéo xong danh mục cho site này.
        // Có địa chỉ + khoá mà chưa đạt (shop mới dùng khoá chung của mạng) = CHƯA TỪNG nối → đi tiếp xuống công tắc bắt buộc.
        if (self::site_linked($blog_id)) {
            self::mark_linked($blog_id);
            return 'shell';
        }
        if (self::require_accounting($blog_id)) {
            return 'not_connected';
        }
        return self::standalone_ready($blog_id) ? 'shell' : 'standalone_not_ready';
    }

    private static function render_gate($gate, $embedded = false)
    {
        if ($gate === 'standalone_not_ready') {
            self::render_standalone_not_ready($embedded);
            return;
        }
        self::render_not_connected($embedded);
    }

    /** [2026-12-23] Tắt "bắt buộc nối kế toán" nhưng chưa có đường bán độc lập (G3 + G5): báo, không mở màn bán hỏng. */
    public static function render_standalone_not_ready($embedded = false)
    {
        status_header(503);
        header('Content-Type: text/html; charset=utf-8');
        $admin = current_user_can('manage_options');
        ?>
<!doctype html>
<html lang="vi">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo esc_html('POS · ' . get_bloginfo('name')); ?></title>
<style>
body { margin: 0; font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; background: #f5f7fa; color: #1f2937; }
.box { max-width: 640px; margin: 48px auto; padding: 24px 28px; background: #fff; border: 1px solid #e5e7eb; border-radius: 10px; }
h1 { font-size: 20px; margin: 0 0 12px; }
.note { color: #6b7280; font-size: 13px; margin-top: 16px; }
</style>
</head>
<body>
<div class="box" id="tgs-pos-ban-doc-lap-chua-san-sang">
    <h1>Chế độ bán độc lập chưa sẵn sàng</h1>
    <p>Cửa hàng <b><?php echo esc_html(get_bloginfo('name')); ?></b> đã tắt "Bắt buộc nối kế toán mới cho bán" nhưng chưa nối phần mềm
       kế toán, và chưa được bật bán độc lập (đơn ghi ở website), nên máy bán chưa mở được.</p>
    <p>Muốn bán ngay: nối phần mềm kế toán cho cửa hàng (Quản trị → Cổng kế toán → Cài đặt).</p>
    <?php if ($admin && !$embedded) : ?>
    <p><a href="<?php echo esc_url(admin_url('admin.php?page=' . self::REQUIRE_ACCOUNTING_PAGE)); ?>">Mở cài đặt nối kế toán của cửa hàng</a></p>
    <?php endif; ?>
    <p class="note">Nhân viên bán hàng: báo quản trị viên của cửa hàng.</p>
</div>
</body>
</html>
        <?php
    }

    /** Ai được đổi tuỳ chọn của shop $blog_id: quản trị mạng, hoặc quản trị của CHÍNH shop đó (manage_options trên shop đó). */
    public static function can_change_require_accounting($blog_id)
    {
        $blog_id = (int) $blog_id;
        if ($blog_id <= 0 || !is_user_logged_in()) {
            return false;
        }
        if (is_multisite() && !get_site($blog_id)) {
            return false;
        }
        if (is_super_admin()) {
            return true;
        }
        return $blog_id === (int) get_current_blog_id() && current_user_can('manage_options');
    }

    public static function site_menu()
    {
        add_submenu_page('bizgpt-tmd-pos', 'Nối kế toán', 'Nối kế toán', 'manage_options', self::REQUIRE_ACCOUNTING_PAGE, [__CLASS__, 'render_site_page']);
    }

    private static function require_accounting_form($blog_id, $back)
    {
        $blog_id = (int) $blog_id;
        ?>
<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline">
    <input type="hidden" name="action" value="<?php echo esc_attr(self::REQUIRE_ACCOUNTING_ACTION); ?>">
    <input type="hidden" name="blog_id" value="<?php echo esc_attr($blog_id); ?>">
    <input type="hidden" name="back" value="<?php echo esc_attr($back); ?>">
    <?php wp_nonce_field(self::REQUIRE_ACCOUNTING_ACTION . '_' . $blog_id); ?>
    <label><input type="checkbox" name="require" value="1" <?php checked(self::require_accounting($blog_id)); ?>> Bắt buộc nối kế toán mới cho bán</label>
    <button type="submit" class="button">Lưu</button>
</form>
        <?php
    }

    /** Trang của shop (Quản trị → POS → Nối kế toán): tình trạng nối + công tắc. */
    public static function render_site_page()
    {
        $blog_id = get_current_blog_id();
        if (!self::can_change_require_accounting($blog_id)) {
            wp_die('Không có quyền đổi cài đặt này.', 403);
        }
        $connected = self::accounting_connected($blog_id);
        ?>
<div class="wrap">
    <h1>Nối kế toán</h1>
    <?php if (isset($_GET['tgs_saved'])) : ?><div class="notice notice-success"><p>Đã lưu.</p></div><?php endif; ?>
    <p>Kế toán của cửa hàng: <b><?php echo esc_html($connected ? 'đã nối' : 'chưa nối'); ?></b>.</p>
    <p><?php self::require_accounting_form($blog_id, 'site'); ?></p>
    <p class="description">Bật (mặc định): cửa hàng chưa nối kế toán thì máy bán báo "Cửa hàng chưa nối phần mềm kế toán", không cho bán.
        Tắt: không chặn — dành cho chế độ bán độc lập (quản trị mạng bật nguồn "Website (local)" ở màn mạng POS React; chưa bật thì máy bán báo chưa sẵn sàng).
        Cửa hàng đã nối mà kế toán tạm sập thì máy bán vẫn mở và tự bán dự phòng, bất kể công tắc.</p>
</div>
        <?php
    }

    /** admin-post: lưu công tắc. Kiểm nonce theo shop + quyền (quản trị mạng, hoặc quản trị đúng shop đó). */
    public static function handle_require_accounting_save()
    {
        $blog_id = isset($_POST['blog_id']) ? absint(wp_unslash($_POST['blog_id'])) : 0;
        if (!self::can_change_require_accounting($blog_id)) {
            wp_die('Không có quyền đổi cài đặt này.', 403);
        }
        check_admin_referer(self::REQUIRE_ACCOUNTING_ACTION . '_' . $blog_id);
        $on = !empty($_POST['require']);
        self::set_require_accounting($blog_id, $on);
        $back = isset($_POST['back']) ? sanitize_key(wp_unslash($_POST['back'])) : '';
        $url = ($back === 'network' && is_super_admin())
            ? network_admin_url('settings.php?page=tgs-pos-engine')
            : admin_url('admin.php?page=' . self::REQUIRE_ACCOUNTING_PAGE);
        wp_safe_redirect(add_query_arg('tgs_saved', '1', $url));
        exit;
    }

    /** Màn báo shop chưa nối phần mềm kế toán (thay cho màn bán PHP cũ đã bỏ 26/11). */
    public static function render_not_connected($embedded = false)
    {
        status_header(503);
        header('Content-Type: text/html; charset=utf-8');
        $bridge = class_exists('TGS_Acc_Api_Client');
        $admin = current_user_can('manage_options');
        ?>
<!doctype html>
<html lang="vi">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo esc_html('POS · ' . get_bloginfo('name')); ?></title>
<style>
body { margin: 0; font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; background: #f5f7fa; color: #1f2937; }
.box { max-width: 640px; margin: 48px auto; padding: 24px 28px; background: #fff; border: 1px solid #e5e7eb; border-radius: 10px; }
h1 { font-size: 20px; margin: 0 0 12px; }
ol { padding-left: 20px; line-height: 1.6; }
.note { color: #6b7280; font-size: 13px; margin-top: 16px; }
</style>
</head>
<body>
<div class="box" id="tgs-pos-chua-noi-ke-toan">
    <h1>Cửa hàng chưa nối phần mềm kế toán</h1>
    <p>Máy bán hàng nay chỉ chạy bằng màn bán mới (React). Màn bán cần phần mềm kế toán để đăng nhập, lấy tồn kho và ghi đơn,
       nên cửa hàng <b><?php echo esc_html(get_bloginfo('name')); ?></b> chưa bán được cho tới khi nối xong.</p>
    <p>Cách nối (quản trị viên làm):</p>
    <ol>
        <?php if (!$bridge) : ?>
        <li>Bật plugin <b>Cổng kế toán</b> (open-ketoan-bridge) cho mạng.</li>
        <?php endif; ?>
        <li>Vào <b>Quản trị → Cổng kế toán → Cài đặt</b> của cửa hàng này, khai địa chỉ phần mềm kế toán và dán khoá API của cửa hàng
            (hoặc dùng khoá cài đặt chung của mạng).</li>
        <li>Bấm <b>Kiểm tra kết nối</b> cho tới khi báo đã nối, rồi tải lại trang này.</li>
    </ol>
    <?php if ($admin && !$embedded) : ?>
    <p><a href="<?php echo esc_url(admin_url()); ?>">Mở trang quản trị</a></p>
    <?php endif; ?>
    <p class="note">Nhân viên bán hàng: báo quản trị viên hoặc kế toán của công ty. Khi kế toán chỉ tạm gián đoạn (đã nối từ trước),
       màn bán vẫn mở và tự chuyển sang chế độ dự phòng.</p>
</div>
</body>
</html>
        <?php
    }

    /**
     * Trang POS cũ (theo file template POS cũ chọn) → route React tương ứng. Chỉ ghi các màn React ĐÃ CÓ; màn
     * chưa làm thì shop đã bật React vẫn mở trang cũ. Nhận diện theo template chứ không theo slug: POS cũ tìm
     * trang theo slug HOẶC tiêu đề, nên slug từng shop có thể khác.
     */
    const LEGACY_ROUTES = [
        'pos-orders.php'          => 'orders',
        'pos-customers.php'       => 'customers',
        'pos-return-history.php'  => 'returns',
        'pos-customer-lookup.php' => 'customer-lookup',
        'pos-dashboard.php'       => 'overview',
        // Báo cáo bán hàng (React, số liệu module pos kế toán).
        'pos-sales-report.php'            => 'sales-report',
        'pos-sales-summary.php'           => 'sales-summary',
        'pos-sales-collection-report.php' => 'sales-collection',
        'pos-category-sales-report.php'   => 'category-sales',
        'pos-daily-sales-report.php'      => 'daily-sales',
        // [2026-11-25 Võ Hoàng] chính sách bán hàng (Core), sổ CSKH, nhật ký, cài đặt, giao diện bán hàng, đào tạo (đóng góp)
        'pos-selling-policies.php' => 'selling-policies',
        'pos-cskh-log.php'         => 'cskh-log',
        'pos-activity-log.php'     => 'activity-log',
        'pos-settings.php'         => 'settings',
        'pos-shop-theme.php'       => 'shop-theme',
        'pos-training.php'         => 'training',
        'pos-vietinbank-transactions.php' => 'payments', // [2026-11-25 Võ Hoàng] giao dịch thanh toán (tab ghim)
        'pos-viettel-tax.php'     => 'einvoice-status', // [2026-11-25 Võ Hoàng] kiểm tra gửi thuế
        // [2026-11-25 Võ Hoàng] kho: phiếu chuyển kho (+ #nhat-ky), đề nghị chuyển kho, báo cáo chuyển kho nội bộ
        'pos-internal-transfers.php'         => 'internal-transfers',
        'pos-transfer-request-list.php'      => 'internal-transfers', // [2026-12-02 Võ Hoàng] gộp vào màn "Chuyển kho"
        'pos-internal-transfer-report.php'   => 'internal-transfer-report',
        // [2026-11-25 Võ Hoàng] quỹ: sổ quỹ két, phiếu chuyển tiền (danh sách + tạo / sửa)
        'pos-cash-fund.php'           => 'cash-fund',
        'pos-money-transfer-list.php' => 'money-transfer',
        'pos-money-transfer.php'      => 'money-transfer-create',
        // [2026-11-25 Võ Hoàng] kho: báo cáo tồn kho, sổ kho theo mặt hàng, thẻ kho chi tiết (?sku=), phiếu xuất điều chỉnh
        'pos-stock-report.php'             => 'stock-report',
        'pos-stock-ledger.php'             => 'stock-ledger',
        'pos-stock-card.php'               => 'stock-card',
        'pos-adjustment-export-list.php'   => 'adjustment-export',
        'pos-adjustment-export.php'        => 'adjustment-export',
        // [2026-11-25 Võ Hoàng] thiết lập: đăng ký max hàng có sẵn, đăng ký max hàng mới, sắp xếp kệ kiểm kho
        'pos-stock-max-existing.php'       => 'stock-max-existing',
        'pos-stock-max-new.php'            => 'stock-max-new',
        'pos-shelf-layout.php'             => 'shelf-layout',
        'pos-transfer-request.php'         => 'transfer-request-form', // [2026-11-25 Võ Hoàng] tạo / sửa đề nghị chuyển kho (?edit_po_id=)
        // [2026-12-22] Theo dõi sản phẩm theo hạn dùng (trang "Pos Expiring", tạo khi kích hoạt plugin) — template đã gỡ, mở màn React
        'pos-expiring.php'                 => 'expiring-products',
    ];

    public static function legacy_route($template)
    {
        $file = basename((string) $template);
        return self::LEGACY_ROUTES[$file] ?? null;
    }

    /** Tệp template màn bán PHP cũ (trang "Pos" — POS cũ tìm theo tiêu đề nên slug có thể khác 'pos'). */
    const LEGACY_SALE_TEMPLATE = 'pos-layout-tailwind.php';

    /** [2026-12-22] RULE-7-F3: tên template cũ của trang POS đang mở (Tmdpos_Init::tmdpos_screen_template đánh dấu), null = không. */
    private static $retired_page = null;

    /**
     * Trang POS cũ có template đã xoá: page_template không còn trả đường dẫn tệp không có, chỉ đánh dấu tên template cũ
     * (khoá của LEGACY_ROUTES). redirect_legacy_page() (template_include:99) xử lý y như trước khi nhận đường dẫn đó.
     */
    public static function mark_retired_page($legacy_file)
    {
        $file = basename((string) $legacy_file);
        self::$retired_page = $file !== '' ? $file : null;
    }

    public static function redirect_legacy_page($template)
    {
        if (get_query_var(self::QUERY_VAR) !== '') {
            return $template;
        }
        if (self::$retired_page !== null) {
            $template = TMDPOS_PLUGIN_PATH . 'templates/front/' . self::$retired_page;
            self::$retired_page = null;
        }
        // [2026-11-26 Võ Hoàng] Chỉ còn React: màn bán PHP cũ không mở được nữa, kể cả trong khung tab — trang "Pos" có slug khác
        // 'pos' thì chuyển sang /pos/ (React); mở trong khung (iframe) thì báo, không lồng máy bán trong máy bán.
        if (basename((string) $template) === self::LEGACY_SALE_TEMPLATE) {
            $embedded = isset($_GET['compact_embed']) || (isset($_SERVER['HTTP_SEC_FETCH_DEST']) && $_SERVER['HTTP_SEC_FETCH_DEST'] === 'iframe');
            if ($embedded || is_page('pos')) {
                nocache_headers();
                $gate = self::sale_gate(get_current_blog_id());
                if ($gate !== 'shell') {
                    self::render_gate($gate, $embedded);
                } else {
                    status_header(410);
                    header('Content-Type: text/html; charset=utf-8');
                    echo '<!doctype html><meta charset="utf-8"><p style="font-family:sans-serif;padding:24px">Màn bán cũ đã bỏ (26/11/2026) — '
                        . 'bán hàng ở <a href="' . esc_url(home_url('/pos/')) . '" target="_top">màn bán mới</a>.</p>';
                }
                exit;
            }
            wp_safe_redirect(home_url('/pos/'), 302);
            exit;
        }
        // [2026-12-04 Võ Hoàng] Đã gỡ mã POS PHP cũ (mọi shop chạy React): template cũ không còn tệp thì không bao giờ nạp —
        // chuyển sang màn React tương ứng (không có thì /pos/); mở trong khung (iframe) thì báo + link mở ở cửa sổ chính (đóng góp)
        if (is_string($template) && $template !== '' && !is_file($template)
            && strpos(wp_normalize_path($template), wp_normalize_path(TMDPOS_PLUGIN_PATH . 'templates/')) === 0) {
            self::redirect_retired($template);
        }
        // Trang cũ mở trong tab của máy bán React (khung iframe, ?compact_embed=1 — 16/11/2026, H1): giữ trang cũ, không chuyển
        // sang /pos/<màn> (sẽ thành máy bán lồng trong máy bán). Màn đã có bản React thì máy bán tự mở component, không qua đây.
        if (isset($_GET['compact_embed'])) {
            return $template;
        }
        // [2026-11-25 Võ Hoàng] Trang cũ trong khung tab đi tiếp sang trang đã có màn React mà không kèm compact_embed (vd tạo phiếu
        // đề nghị xong quay về danh sách pos-transfer-request): trình duyệt báo Sec-Fetch-Dest: iframe → giữ trang cũ, không lồng máy bán.
        if (isset($_SERVER['HTTP_SEC_FETCH_DEST']) && $_SERVER['HTTP_SEC_FETCH_DEST'] === 'iframe') {
            return $template;
        }
        $route = self::legacy_route($template);
        if ($route === null) {
            return $template;
        }
        // Giữ tham số lọc của trang cũ (?from=…&to=…): màn React đọc được thì dùng, không thì bỏ qua.
        $query = isset($_SERVER['QUERY_STRING']) ? (string) $_SERVER['QUERY_STRING'] : '';
        wp_safe_redirect(home_url('/pos/' . $route . '/') . ($query !== '' ? '?' . $query : ''), 302);
        exit;
    }

    /**
     * Trang POS cũ đã gỡ template → màn React tương ứng (LEGACY_ROUTES; không có thì /pos/), giữ tham số; mở trong khung (iframe)
     * thì báo 410 + link mở ở cửa sổ chính. Dùng chung cho template_include (tệp template không còn) và cho trang cũ mà
     * Tmdpos_Init nhận theo tiêu đề nhưng không còn tệp để trả (vd "Pos Expiring", 22/12). Luôn exit.
     *
     * @param string $template Đường dẫn hoặc tên tệp template cũ (chỉ lấy basename).
     */
    public static function redirect_retired($template)
    {
        $route  = self::legacy_route($template);
        $target = home_url('/pos/' . ($route !== null ? $route . '/' : ''));
        $query = isset($_SERVER['QUERY_STRING']) ? (string) $_SERVER['QUERY_STRING'] : '';
        $target .= $query !== '' ? '?' . $query : '';
        $embedded = isset($_GET['compact_embed']) || (isset($_SERVER['HTTP_SEC_FETCH_DEST']) && $_SERVER['HTTP_SEC_FETCH_DEST'] === 'iframe');
        nocache_headers();
        if ($embedded) {
            status_header(410);
            header('Content-Type: text/html; charset=utf-8');
            $target = remove_query_arg('compact_embed', $target);
            echo '<!doctype html><meta charset="utf-8"><p style="font-family:sans-serif;padding:24px">Màn cũ đã bỏ — '
                . '<a href="' . esc_url($target) . '" target="_top">mở màn mới</a>.</p>';
            exit;
        }
        wp_safe_redirect($target, 302);
        exit;
    }

    /* ------------------------------------------------------------------ */
    /* Trang vỏ                                                            */
    /* ------------------------------------------------------------------ */

    private static function dist_dir()
    {
        return defined('TGS_POS_REACT_DIST_DIR') ? TGS_POS_REACT_DIST_DIR : TMDPOS_PLUGIN_PATH . 'react/dist'; // [2026-11-18 Võ Hoàng] React nằm chung plugin: tgs_pos/react/dist
    }

    private static function dist_url()
    {
        // Mặc định dùng đường dẫn tương đối: trang mở bằng https mà siteurl ghi http thì vẫn cùng nguồn.
        return defined('TGS_POS_REACT_DIST_URL') ? TGS_POS_REACT_DIST_URL : wp_make_link_relative(TMDPOS_PLUGIN_URL . 'react/dist');
    }

    /** File JS / CSS của điểm vào, đọc từ manifest Vite; null nếu chưa build. */
    private static function entry_assets()
    {
        $file = self::dist_dir() . '/.vite/manifest.json';
        if (!is_readable($file)) {
            return null;
        }
        $manifest = json_decode((string) file_get_contents($file), true);
        $entry = is_array($manifest) ? ($manifest['index.html'] ?? null) : null;
        if (!$entry || empty($entry['file'])) {
            return null;
        }
        $base = untrailingslashit(self::dist_url()) . '/';
        return [
            'js'  => $base . $entry['file'],
            'css' => array_map(function ($css) use ($base) {
                return $base . $css;
            }, $entry['css'] ?? []),
        ];
    }

    /**
     * Khung giống màn POS cũ cho máy bán React (15/11/2026): khối đầu trang — logo, tên shop, menu chức năng, thẻ nhân viên — cùng
     * lớp giao diện shop (TGS_POS_Shop_Theme: Mèo Thần Tài, Trung Thu…).
     * [2026-11-25 Võ Hoàng] Trước gửi HTML của partial màn cũ (<template id="pos-legacy-header">) để React chèn nguyên khối; nay gửi
     * DỮ LIỆU (BOOT.header) — menu dựng bằng TGS_POS_Header_Menu, CHÍNH hàm partial pos-compact-menu.php của POS cũ dùng (cùng mục /
     * quyền / thứ tự / nhãn của shop), React tự vẽ bằng component (features/sale/header). POS cũ vẫn in partial như trước.
     *
     * @return array{header: array, shellClass: string, themeSlugs: string[], storeName: string, cashierName: string}
     */
    private static function legacy_chrome()
    {
        $partials = TMDPOS_PLUGIN_PATH . 'templates/front/partials/';
        include_once $partials . 'pos-theme-accent.php';
        include_once $partials . 'pos-sidebar.php';
        if (!class_exists('TGS_POS_Header_Menu')) {
            require_once __DIR__ . '/class-tgs-pos-header-menu.php';
        }

        $store_name = trim((string) get_option('tgs_shop_name', '')) ?: get_bloginfo('name');
        $store_logo = trim((string) get_option('tgs_shop_logo', '')) ?: TMDPOS_PLUGIN_URL . 'assets/images/logo.webp';
        $theme = class_exists('TGS_POS_Shop_Theme') ? TGS_POS_Shop_Theme::active() : [];
        $shell_class = trim((string) ($theme['shell_class'] ?? ''));
        $slugs = [];
        foreach (preg_split('/\s+/', $shell_class) as $one) {
            $slug = str_replace('pos-shop-theme--', '', (string) $one);
            if ($slug !== '') $slugs[] = $slug;
        }
        $user = wp_get_current_user();
        $cashier = (string) ($user->display_name ?: $user->user_login);

        $menu = TGS_POS_Header_Menu::to_json();
        $header = [
            'logoUrl'     => esc_url_raw($store_logo),
            'storeName'   => $store_name,
            'cashierName' => $cashier,
            // Thẻ nhân viên (partial pos-compact-account.php): đổi mật khẩu → hồ sơ WP, đăng xuất về /pos.
            'profileUrl'  => wp_make_link_relative(admin_url('profile.php')),
            'logoutUrl'   => wp_logout_url(home_url('pos')),
            'groups'      => $menu['groups'],
            'promoted'    => $menu['promoted'],
        ];
        return ['header' => $header, 'shellClass' => $shell_class, 'themeSlugs' => $slugs, 'storeName' => $store_name, 'cashierName' => $cashier];
    }

    private static function render_shell()
    {
        $assets = self::entry_assets();
        $chrome = self::legacy_chrome();
        // Đường dẫn tương đối, cùng nguồn với trang: service worker không đăng ký được nếu lệch http / https.
        $pos_path = untrailingslashit(wp_make_link_relative(home_url('/pos/')));
        $boot = [
            'basename'   => $pos_path,
            'apiBase'    => defined('TGS_POS_API_BASE') ? TGS_POS_API_BASE : '/api/v1',
            'ticket'     => self::ticket(),
            'branchCode' => self::branch_code(),
            'mockWorker' => $pos_path . '/' . self::MOCK_WORKER_PATH,
            // Cổng QR (TGS_POS_Qr_Gateway) gọi bằng cookie đăng nhập + nonce REST.
            'wpRest'     => wp_make_link_relative(rest_url()),
            'wpNonce'    => wp_create_nonce('wp_rest'),
            // AJAX của POS cũ (plugin hoá đơn Viettel kiểm nonce tgs_pos_nonce).
            'ajaxUrl'    => wp_make_link_relative(admin_url('admin-ajax.php')),
            'posNonce'   => wp_create_nonce('tgs_pos_nonce'),
            // [2026-11-19 Võ Hoàng] NGHIEM-THU — NT-BH-034: hoá đơn tại quầy làm y POS cũ (đóng góp)
            // Tra MST / báo Zalo của tgs_pos kiểm nonce tmd_pos_nonce; blogId cho plugin Viettel (multisite); einvoice = shop có plugin
            // hoá đơn Viettel (cùng điều kiện POS cũ hiện nút "Gửi lên cục thuế") → máy bán tự mở màn "Khách xuất hoá đơn".
            'tmdNonce'   => wp_create_nonce('tmd_pos_nonce'),
            'blogId'     => get_current_blog_id(),
            'wpUserId'   => get_current_user_id(),
            'einvoice'   => class_exists('TGS_Viettel_Invoice_Flow_Service'),
            // [2026-12-01 Võ Hoàng] NT-BH-078: trang khách xem / tải PDF hoá đơn của website shop (plugin Viettel) → bill in QR.
            // Plugin chưa có trang → null → bill không in QR.
            'einvoiceLookupUrl' => (class_exists('TGS_Viettel_Invoice_Self_Lookup') && method_exists('TGS_Viettel_Invoice_Self_Lookup', 'page_url'))
                ? TGS_Viettel_Invoice_Self_Lookup::page_url() : null,
            // Khung giống màn cũ: lớp giao diện shop + tên shop / nhân viên; khối đầu trang (logo, menu, thẻ nhân viên) = header.
            'shellClass'  => $chrome['shellClass'],
            'storeName'   => $chrome['storeName'],
            'cashierName' => $chrome['cashierName'],
            'header'      => $chrome['header'],
            // Ô "Lý do xuất": cùng danh sách màn cũ (TGS_POS_Export_Reason::options — mã + tên).
            'exportReasons' => class_exists('TGS_POS_Export_Reason') ? array_values(TGS_POS_Export_Reason::options()) : [],
            'legacyUrls'  => [
                'payments' => wp_make_link_relative(home_url('pos-vietinbank-transactions')),
            ],
            // [2026-11-18 Võ Hoàng] NGHIEM-THU — NT-BH-027: website tự báo số cuối bộ đếm 'bt' (bán / hoàn) của shop (đóng góp)
            // Máy bán gửi kèm bootstrap / xin dải số; module pos kế toán chỉ NÂNG bộ đếm lên ≥ số này → số đầu trên React nối tiếp website.
            'codeSeq'     => self::code_seq(),
            // [2026-12-23] G1 ranh giới tin cậy: máy bán kiểm khuôn + hợp lý mọi phản hồi kế toán trước khi dùng (react/src/api/inbound).
            // Đường quay về: wp-config define('TGS_POS_STRICT_INBOUND', false) → chỉ ghi nhật ký trình duyệt, không chặn.
            'strictInbound' => !(defined('TGS_POS_STRICT_INBOUND') && TGS_POS_STRICT_INBOUND === false),
            // [2026-12-24 Võ Hoàng] G5 — nguồn chứng từ của shop (tgs_pos_source_mode, mặc định ketoan): `local` thì máy bán gửi các đường
            // /pos/{bootstrap, catalog, stock, customers, orders, sequences/reserve, shifts} sang REST WP (react/src/api/client.ts) (đóng góp)
            'sourceMode' => class_exists('TGS_POS_Source_Mode') ? TGS_POS_Source_Mode::get() : 'ketoan',
            // [2027-01-02 Võ Hoàng] G9c — hàng chờ hoá đơn khi mất mạng (shop local + công tắc theo shop): máy giữ hoá đơn trên máy khi không tới website (đóng góp)
            'einvoiceQueue' => class_exists('TGS_POS_Einvoice_Queue') && TGS_POS_Einvoice_Queue::active(),
        ];
        // [2026-12-26 Võ Hoàng] G9a — mất mạng ở máy: chỉ shop nguồn `local` nhận service worker giữ vỏ + danh sách tệp bản dựng để tải sẵn.
        // Shop nguồn ketoan không có hai khoá này → React không đăng ký (gỡ nếu còn sót) (đóng góp)
        if ($boot['sourceMode'] === 'local') {
            // [2027-01-02 Võ Hoàng] G10 — voucher / điểm ở shop local dùng được khi kế toán trả lời (công tắc TGS_POS_Local_Voucher, mặc định bật) (đóng góp)
            $boot['localVoucher'] = class_exists('TGS_POS_Local_Voucher') && TGS_POS_Local_Voucher::enabled();
            $boot['offlineWorker'] = $pos_path . '/' . self::OFFLINE_WORKER_PATH;
            $boot['offlineAssets'] = self::offline_assets();
        }
        header('Content-Type: text/html; charset=utf-8');
        ?>
<!doctype html>
<html lang="vi">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo esc_html('POS · ' . get_bloginfo('name')); ?></title>
<?php if ($assets) : foreach ($assets['css'] as $css) : ?>
<link rel="stylesheet" href="<?php echo esc_url($css); ?>">
<?php endforeach; endif; ?>
<script>window.__POS_BOOT__ = <?php echo wp_json_encode($boot); ?>;</script>
<?php // Phông Manrope của màn cũ (tự lưu trên máy chủ, assets/fonts/manrope) — CSS màn cũ đặt font-family: Manrope. ?>
<link rel="stylesheet" href="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/css/pos-font-manrope.css'); ?>?v=20">
<?php if (function_exists('tgs_pos_render_theme_accent_bootstrap')) tgs_pos_render_theme_accent_bootstrap(); ?>
<style>body { font-size: 0.75rem; }</style>
</head>
<body class="bg-blue-gray-50 pos-ux-pc pos-has-page-tabs<?php foreach ($chrome['themeSlugs'] as $slug) echo ' pos-theme-' . esc_attr($slug); ?>">
<?php
// Giao diện shop (ảnh nền, màu, trang trí) — đúng tệp màn cũ in; CSS bám lớp .pos-compact-shell.<shellClass> của khung React.
if (class_exists('TGS_POS_Shop_Theme')) TGS_POS_Shop_Theme::render();
?>
<div id="root"></div>
<?php if ($assets) : ?>
<script type="module" src="<?php echo esc_url($assets['js']); ?>"></script>
<?php else : ?>
<p style="font-family:sans-serif;padding:24px">Chưa có bản build máy bán React. Chạy <code>npm ci &amp;&amp; npm run build</code> trong thư mục tgs_pos/react rồi tải lại trang.</p>
<?php endif; ?>
</body>
</html>
        <?php
    }

    /**
     * Số cuối bộ đếm 'bt' của shop (NT-BH-027): ['shop', 'sale', 'return'] — shop mới sale = 9999, return = 0.
     * Lỗi đọc (thiếu lớp mã phiếu, DB) → null: máy bán không gửi số, kế toán dùng sàn mặc định (bán 10000, hoàn 00001).
     */
    public static function code_seq()
    {
        if (!class_exists('TGS_POS_Sale_Code') || !method_exists('TGS_POS_Sale_Code', 'bt_last_numbers')) {
            return null;
        }
        try {
            return TGS_POS_Sale_Code::bt_last_numbers();
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * G9a: mọi tệp của bản dựng React (JS / CSS / tài nguyên trong manifest Vite) — service worker mất mạng tải sẵn để mở được mọi màn
     * khi không có mạng. Chưa build → [].
     *
     * @return string[]
     */
    public static function offline_assets()
    {
        $file = self::dist_dir() . '/.vite/manifest.json';
        if (!is_readable($file)) {
            return [];
        }
        $manifest = json_decode((string) file_get_contents($file), true);
        if (!is_array($manifest)) {
            return [];
        }
        $base = untrailingslashit(self::dist_url()) . '/';
        $out = [];
        foreach ($manifest as $chunk) {
            if (!is_array($chunk)) continue;
            foreach (array_merge([$chunk['file'] ?? ''], (array) ($chunk['css'] ?? []), (array) ($chunk['assets'] ?? [])) as $one) {
                $one = (string) $one;
                if ($one !== '' && preg_match('#^assets/[A-Za-z0-9._/-]+$#', $one)) $out[$base . $one] = true;
            }
        }
        return array_keys($out);
    }

    /** G9a: service worker mất mạng (dist/pos-offline-sw.js) — chỉ là tệp tĩnh, không mang dữ liệu người dùng. */
    private static function serve_offline_worker()
    {
        $file = self::dist_dir() . '/' . self::OFFLINE_WORKER_FILE;
        if (!is_readable($file)) {
            status_header(404);
            return;
        }
        status_header(200);
        header('Content-Type: application/javascript; charset=utf-8');
        header('Cache-Control: no-cache');
        readfile($file);
    }

    /**
     * Service worker của fake API phải nằm dưới /pos/ để điều khiển được trang /pos/*
     * (phạm vi mặc định là thư mục chứa file). Chỉ có trong bản build dùng fake API.
     */
    private static function serve_mock_worker()
    {
        $file = self::dist_dir() . '/mockServiceWorker.js';
        if (!is_readable($file)) {
            status_header(404);
            return;
        }
        status_header(200);
        header('Content-Type: application/javascript; charset=utf-8');
        header('Cache-Control: no-cache');
        readfile($file);
    }

    /* ------------------------------------------------------------------ */
    /* Vé SSO                                                              */
    /* ------------------------------------------------------------------ */

    /**
     * Mã chi nhánh bên kế toán của shop: theo cầu nối kế toán (TGS_Acc_Source::shop_code — chi nhánh nối ở Cấu hình
     * phân cấp multisite), cùng mã chứng từ của cầu nối đang dùng. Không có cầu nối thì mã site (tgs_site_code, nay là
     * mã kho — chỉ đúng cho API giả).
     */
    public static function branch_code($blog_id = null)
    {
        // Đặt tay cho từng shop (tuỳ chọn tgs_pos_branch_code = mã chi nhánh bên kế toán): thắng mọi cách dò bên dưới.
        $manual = trim((string) ($blog_id ? TGS_POS_Site::opt($blog_id, 'tgs_pos_branch_code', '') : get_option('tgs_pos_branch_code', '')));
        if ($manual !== '') {
            return $manual;
        }
        if (class_exists('TGS_Acc_Source') && method_exists('TGS_Acc_Source', 'shop_code')) {
            $mapped = (string) TGS_Acc_Source::shop_code($blog_id ?: get_current_blog_id());
            if ($mapped !== '') {
                return $mapped;
            }
        }
        global $wpdb;
        // Cột do tgs_shop_management thêm; DB chưa có cột thì coi như chưa gán mã.
        $was = $wpdb->suppress_errors(true);
        $code = $wpdb->get_var($wpdb->prepare("SELECT tgs_site_code FROM {$wpdb->blogs} WHERE blog_id = %d", $blog_id ?: get_current_blog_id()));
        $wpdb->suppress_errors($was);
        return $code ? (string) $code : null;
    }

    private static function b64url($s)
    {
        return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
    }

    /** Khoá ký vé: hằng riêng của POS → khoá đăng nhập của Cổng kế toán → wp_salt. */
    private static function sso_secret()
    {
        if (defined('TGS_POS_SSO_SECRET') && TGS_POS_SSO_SECRET !== '') {
            return (string) TGS_POS_SSO_SECRET;
        }
        if (class_exists('TGS_Acc_Config') && method_exists('TGS_Acc_Config', 'sso_secret')) {
            $s = (string) TGS_Acc_Config::sso_secret();
            if ($s !== '') {
                return $s;
            }
        }
        return wp_salt('auth');
    }

    /**
     * Quyền phiên kế toán mang theo vé. Gốc API là module pos của kế toán (…/api/v1/m): chỉ quyền riêng của máy bán
     * `pos:sell` (module pos khai trong manifest — khởi động màn bán, xin số phiếu, gửi đơn, xem đơn). Không cấp
     * documents:write: phiên thu ngân không lập / huỷ / ghi sổ được chứng từ khác ở kế toán (P-MP-7). Người mở được trang
     * vỏ là người đã qua kiểm quyền site POS. Gốc API khác (API giả) không cần quyền. Thêm catalog:read (chỉ đọc) để máy bán gọi POST /api/v1/policies/evaluate — khuyến mại do kế toán tính theo
     * Chương trình bán BH12 (NT-BH-003); thu ngân vốn đã xem danh mục, giá trên máy. loyalty:read: máy bán đọc chính sách tích điểm và
     * điểm của khách ở module loyalty (NT-BH-020). Đổi qua filter tgs_pos_react_ticket_perms.
     * [2026-11-25 Võ Hoàng] Đăng ký max: thêm MAX_REQUEST_PERMS — mọi nhân viên POS (kể cả thu ngân) lập / sửa nháp / gửi / huỷ nháp phiếu
     * đăng ký tồn max ở MH17 của kế toán; không có quyền duyệt (mua-hang:dang-ky-max-duyet — kế toán / mua hàng duyệt ở MH17).
     * [2026-11-25 Võ Hoàng] Chuyển sang kho quà: thêm GIFT_TRANSFER_PERMS — mọi nhân viên POS (kể cả thu ngân) lập phiếu chuyển kho KHO01
     * từ kho bán sang kho quà (KKM) của shop ngay trong hộp chọn quà; không có quyền sửa / nhận / huỷ phiếu chuyển kho.
     */
    private static function default_perms()
    {
        $base = defined('TGS_POS_API_BASE') ? (string) TGS_POS_API_BASE : '';
        return preg_match('#/m/?$#', $base) ? array_merge(['pos:sell', 'pos:return', 'pos:cancel', 'catalog:read', 'loyalty:read', 'voucher:use'] /* voucher:use: xem / kiểm voucher của khách khi bán (module voucher yêu cầu cho vé thu ngân) */, self::MAX_REQUEST_PERMS, self::GIFT_TRANSFER_PERMS, self::STOCK_LEDGER_PERMS, self::XDC_QUY_PERMS, self::DE_NGHI_PERMS, self::TRANSFER_RECEIVE_PERMS, self::LEGACY_PERMS) : [];
    }

    /**
     * Quyền MH17 "Phiếu đăng ký tồn max" (phân hệ Mua hàng của kế toán, man-hinh-mua-hang.ts): xem, lập, sửa, huỷ. Core chỉ giữ quyền có
     * trong sổ quyền (isKnownPermission) — phân hệ Mua hàng tắt thì các quyền này tự bị bỏ, màn Đăng ký max báo không có quyền.
     */
    const MAX_REQUEST_PERMS = ['mua-hang:max-stock-request-read', 'mua-hang:max-stock-request-create', 'mua-hang:max-stock-request-update', 'mua-hang:max-stock-request-cancel'];

    /**
     * [2026-11-25 Võ Hoàng] Quyền KHO01 "Phiếu chuyển kho" (phân hệ Kho của kế toán, man-hinh-kho.ts): xem, lập — để máy bán chuyển hàng từ
     * kho bán sang kho quà (KKM) khi quà báo "HẾT TỒN". Cùng chi nhánh nên lập là nhận luôn. Phân hệ Kho tắt thì Core tự bỏ hai quyền này.
     */
    const GIFT_TRANSFER_PERMS = ['kho:transfer-read', 'kho:transfer-create'];

    /**
     * [2026-11-28 Võ Hoàng] Quyền KHO01 nhận / từ chối phiếu chuyển kho — màn "Phiếu chuyển kho" của máy bán đọc phiếu KHO01 (đề nghị KHO04
     * được kế toán duyệt thành phiếu đã xuất) và cho shop nhận bấm Duyệt nhận hàng (số thực nhận) hoặc Từ chối. Không có quyền sửa phiếu,
     * không đọc giá vốn (KHO01 không có đơn giá). Phân hệ Kho tắt thì Core tự bỏ hai quyền này (đóng góp)
     */
    const TRANSFER_RECEIVE_PERMS = ['kho:transfer-receive', 'kho:transfer-cancel'];

    /**
     * [2026-11-28 Võ Hoàng] Quyền XEM báo cáo MH24 "Sổ kho theo mặt hàng" (phân hệ Mua hàng của kế toán) — màn Sổ kho theo mặt hàng của
     * máy bán đọc thẳng sổ kho kế toán (chỉ số lượng, không giá vốn). Phân hệ Mua hàng tắt thì Core tự bỏ quyền này (đóng góp)
     */
    const STOCK_LEDGER_PERMS = ['mua-hang:stock-ledger-read'];

    /**
     * [2026-11-28 Võ Hoàng] NT-BH-054: phiếu xuất điều chỉnh (module BH06 `xuat-dieu-chinh`: xem + lập / ghi sổ — module bỏ giá vốn cho người
     * không có documents:write) và phiếu chuyển tiền (chứng từ cash_transfer: xem + lập; kế toán xác nhận nhận tiền). Quỹ két đọc
     * /api/v1/cash-fund bằng pos:sell. Không có quyền đọc giá vốn (đóng góp)
     */
    const XDC_QUY_PERMS = ['xuat-dieu-chinh:voucher-read', 'xuat-dieu-chinh:voucher-create', 'quy:fund-transfer-read', 'quy:fund-transfer-create'];

    /**
     * [2026-11-28 Võ Hoàng] NT-BH-056: đề nghị điều chuyển lập / xem ở KHO04 của kế toán (module `de-nghi-dieu-chuyen`) — không có quyền
     * duyệt (duyệt ở kế toán, sinh phiếu chuyển kho KHO01) (đóng góp)
     * [2026-12-09 11:50 PM Võ Hoàng] NGHIEM-THU — NT-BH-107: thêm de-nghi-dieu-chuyen:duyet-nhan — shop NHẬN duyệt / từ chối đề nghị chuyển
     * về mình ngay trên máy bán (kế toán gác theo chi nhánh nhận; lập KHO01 dùng kho:chuyen-kho-lap đã có). Kế toán chưa có quyền này thì
     * Core tự bỏ, máy bán ẩn nút (đóng góp)
     */
    const DE_NGHI_PERMS = ['de-nghi-dieu-chuyen:request-read', 'de-nghi-dieu-chuyen:request-create', 'de-nghi-dieu-chuyen:request-receiver-approve'];

    /**
     * [2026-12-23 02:40 PM Võ Hoàng] Kế toán (dev, migration 0264 — BL-25) đổi mã quyền module sang tiếng Anh (bảng modules/phan-quyen/permissions/_renames.json);
     * các hằng ở trên đã là mã mới. Kế toán chỉ giữ mã có trong sổ quyền (isKnownPermission) nên vé mang mã cũ bị bỏ hết → máy bán báo
     * "không có quyền" ở chuyển kho, xuất điều chỉnh, chuyển tiền, đăng ký max, sổ kho, đề nghị điều chuyển. Vé mang thêm mã CŨ để kế toán bản
     * chưa đổi mã (main trước 0264) vẫn nhận; bản nào cũng tự bỏ mã nó không biết. Gỡ khi mọi nơi đã lên bản có 0264 (đóng góp)
     */
    const LEGACY_PERMS = [
        'mua-hang:dang-ky-max-xem', 'mua-hang:dang-ky-max-lap', 'mua-hang:dang-ky-max-sua', 'mua-hang:dang-ky-max-huy',
        'kho:chuyen-kho-xem', 'kho:chuyen-kho-lap', 'kho:chuyen-kho-nhan', 'kho:chuyen-kho-huy', 'mua-hang:so-kho-xem',
        'xuat-dieu-chinh:phieu-xem', 'xuat-dieu-chinh:phieu-lap', 'quy:chuyen-tien-xem', 'quy:chuyen-tien-lap',
        'de-nghi-dieu-chuyen:xem', 'de-nghi-dieu-chuyen:lap', 'de-nghi-dieu-chuyen:duyet-nhan',
    ];

    /** Tenant cầu nối thấy ở lần kiểm kết nối gần nhất của blog (không gọi mạng); '' = chưa biết. */
    public static function known_tenant($blog_id)
    {
        $opt = class_exists('TGS_Acc_Selfcheck') && defined('TGS_Acc_Selfcheck::MAP_OPTION') ? TGS_Acc_Selfcheck::MAP_OPTION : 'tgs_acc_tenant_map';
        $map = get_site_option($opt, []);
        $t = is_array($map) && isset($map[(int) $blog_id]) && is_scalar($map[(int) $blog_id]) ? trim((string) $map[(int) $blog_id]) : '';
        return $t;
    }

    /**
     * Mã tenant kế toán của blog cho vé SSO.
     * [2026-11-26 Võ Hoàng] Cổng kế toán mới (open-ketoan-bridge) nối MỖI blog một tenant (khoá riêng / khoá cài đặt + X-OKT-Blog):
     * tenant = điều kế toán báo cho blog (tgs_tenant_of_blog của tsm, hoặc tgs_okt_connection của cầu nối — đọc đệm trước, chưa có đệm
     * thì hỏi một lần, tối đa 3 giây, đệm 60 giây). Không có hai hàm đó / kế toán không báo → tenant chung của mạng (sso_tenant) như cũ.
     * [2026-12-24 Võ Hoàng] Mở /pos/ không hỏi kế toán khi đã biết tenant (đóng góp): đệm 60 giây hết hạn thì đọc bản đồ blog → tenant
     * cầu nối ghi ở lần kiểm kết nối gần nhất (site option tgs_acc_tenant_map, TGS_Acc_Selfcheck::MAP_OPTION) — không gọi mạng. Chỉ blog
     * chưa từng kiểm được tenant mới hỏi kế toán (như cũ). Trước đây đệm hết hạn là mỗi lần mở màn bán hỏi /api/v1/tenant một lượt —
     * lúc kế toán sập, trang vỏ chờ tới 3 giây (thấy ở bài kiểm cổng khi WP có nạp đủ cầu nối).
     */
    public static function sso_tenant($blog_id = null)
    {
        $blog_id = $blog_id ? (int) $blog_id : (int) get_current_blog_id();
        $tenant = '';
        try {
            $ask = null;
            if (function_exists('tgs_tenant_of_blog')) {
                $ask = static function ($cached_only) use ($blog_id) { return (string) tgs_tenant_of_blog($blog_id, $cached_only); };
            } elseif (function_exists('tgs_okt_connection')) {
                $ask = static function ($cached_only) use ($blog_id) {
                    $c = tgs_okt_connection($blog_id, $cached_only);
                    return is_array($c) ? (string) ($c['tenant'] ?? '') : '';
                };
            }
            if ($ask) {
                $tenant = $ask(true);
                if ($tenant === '') {
                    $tenant = self::known_tenant($blog_id);
                }
                if ($tenant === '') {
                    $tenant = $ask(false);
                }
            }
        } catch (\Throwable $e) {
            $tenant = '';
        }
        if ($tenant === '' && class_exists('TGS_Acc_Config') && method_exists('TGS_Acc_Config', 'sso_tenant')) {
            $tenant = (string) TGS_Acc_Config::sso_tenant();
        }
        return $tenant;
    }

    /**
     * [2026-11-28 10:45 AM Võ Hoàng] NT-BH-055 — phân quyền theo tài khoản: quản trị (mặc định quản trị mạng WordPress, mở rộng bằng bộ
     * lọc `tgs_pos_ticket_is_admin`) nhận thêm `pos:report` → báo cáo máy bán xem mọi chi nhánh; nhân viên chỉ `pos:sell` → kế toán giới
     * hạn theo chi nhánh của tài khoản (đã mở ca / đã bán / gán ở Phân quyền). Vé vẫn mang `branch_code` của shop (đóng góp)
     */
    public static function is_admin_ticket($u)
    {
        $admin = function_exists('is_super_admin') && is_super_admin((int) $u->ID);
        return (bool) apply_filters('tgs_pos_ticket_is_admin', $admin, $u);
    }

    private static function ticket_perms($u)
    {
        $perms = self::default_perms();
        if ($perms && self::is_admin_ticket($u)) {
            $perms[] = 'pos:report';
        }
        return array_values(array_unique($perms));
    }

    /**
     * Cùng khuôn vé của Cổng kế toán: base64url(JSON) . base64url(HMAC-SHA256).
     * [2026-11-26 Võ Hoàng] Theo bizcity_identity@1 (cổng mới, TGS_Acc_Embed::ticket): thêm `sub` = wp:<ID người dùng> (kế toán khớp
     * người dùng theo sub trước email) và `aud` = TGS_Acc_Config::sso_aud() (kế toán từ chối vé có aud sai — cổng cũ không có hàm
     * này thì không gửi aud, kế toán vẫn nhận vé thiếu aud).
     */
    public static function ticket()
    {
        $u = wp_get_current_user();
        if (!$u || !$u->exists()) {
            return null;
        }
        // [2026-12-22] SEC-07: không cấp vé pos:sell cho người không được dùng POS ở cửa hàng này.
        if (class_exists('TGS_POS_Permission') && !TGS_POS_Permission::current_user_can_use_pos()) {
            return null;
        }
        $secret = self::sso_secret();
        $now = time();
        $tenant = self::sso_tenant();
        $aud = class_exists('TGS_Acc_Config') && method_exists('TGS_Acc_Config', 'sso_aud') ? (string) TGS_Acc_Config::sso_aud() : '';
        $claims = [
            'sub'         => 'wp:' . (int) $u->ID,
            'email'       => strtolower((string) $u->user_email),
            'wp_user_id'  => (int) $u->ID,
            'name'        => (string) ($u->display_name ?: $u->user_login),
            'blog_id'     => get_current_blog_id(),
            'branch_code' => self::branch_code(),
            'branch_name' => (string) get_bloginfo('name'),
            'login'       => (string) $u->user_login,
            'perms'       => array_values((array) apply_filters('tgs_pos_react_ticket_perms', self::ticket_perms($u), $u)),
            'tenant'      => $tenant !== '' ? $tenant : null,
            'iat'         => $now,
            'exp'         => $now + self::TICKET_TTL,
            'nonce'       => wp_generate_password(16, false),
        ];
        if ($aud !== '') {
            $claims['aud'] = $aud;
        }
        $body = self::b64url(wp_json_encode($claims));
        return $body . '.' . self::b64url(hash_hmac('sha256', $body, $secret, true));
    }

    // [2026-12-24 Võ Hoàng] G5 — chốt anh Hoàng 24/12 ý 5 + ý 7: quản trị mạng đổi nguồn chứng từ từng shop; còn ca mở thì từ chối (đóng góp)
    /** Ô chọn nguồn ghi đơn của một shop (màn mạng POS React). Đổi qua TGS_POS_Source_Mode::set — cùng luật quyền + ca mở + nhật ký với REST. */
    private static function source_mode_form($blog_id)
    {
        $blog_id = (int) $blog_id;
        if (!class_exists('TGS_POS_Source_Mode')) {
            echo esc_html('—');
            return;
        }
        $mode = TGS_POS_Source_Mode::get($blog_id);
        ?>
<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline" onsubmit="return this.mode.value === '<?php echo esc_js($mode); ?>' || confirm('Đổi nguồn ghi đơn của shop này? Chỉ đổi được khi shop không có ca đang mở.');">
    <input type="hidden" name="action" value="<?php echo esc_attr(self::SOURCE_MODE_ACTION); ?>">
    <input type="hidden" name="blog_id" value="<?php echo esc_attr($blog_id); ?>">
    <?php wp_nonce_field(self::SOURCE_MODE_ACTION . '_' . $blog_id); ?>
    <select name="mode" aria-label="<?php echo esc_attr('Nguồn ghi đơn của shop ' . $blog_id); ?>">
        <option value="ketoan" <?php selected($mode, 'ketoan'); ?>>Kế toán (mặc định)</option>
        <option value="local" <?php selected($mode, 'local'); ?>>Website (local)</option>
    </select>
    <button type="submit" class="button">Lưu</button>
</form>
        <?php
    }

    /** Câu báo khi đổi nguồn không được (mã lỗi của TGS_POS_Source_Mode::set). */
    public static function source_mode_error_text($code)
    {
        $map = [
            'tgs_pos_source_mode_shift_open' => 'Không đổi được nguồn ghi đơn: cửa hàng đang có ca mở — chốt ca rồi đổi.',
            'tgs_pos_source_mode_forbidden' => 'Không đổi được nguồn ghi đơn: chỉ quản trị mạng được đổi.',
            'tgs_pos_source_mode_invalid' => 'Không đổi được nguồn ghi đơn: chỉ chọn Kế toán hoặc Website (local).',
        ];
        return $map[$code] ?? 'Không đổi được nguồn ghi đơn.';
    }

    /** admin-post: quản trị mạng đổi nguồn ghi đơn của một shop. Nonce theo shop; luật quyền / ca mở / nhật ký nằm ở Source_Mode::set. */
    public static function handle_source_mode_save()
    {
        $blog_id = isset($_POST['blog_id']) ? absint(wp_unslash($_POST['blog_id'])) : 0;
        if (!is_user_logged_in() || !class_exists('TGS_POS_Source_Mode') || !TGS_POS_Source_Mode::can_change($blog_id)) {
            wp_die('Chỉ quản trị mạng được đổi nguồn ghi đơn.', 403);
        }
        check_admin_referer(self::SOURCE_MODE_ACTION . '_' . $blog_id);
        $mode = isset($_POST['mode']) ? sanitize_key(wp_unslash($_POST['mode'])) : '';
        $r = TGS_POS_Source_Mode::set($blog_id, $mode);
        $args = is_wp_error($r) ? ['tgs_source_error' => $r->get_error_code(), 'tgs_blog' => $blog_id] : ['tgs_saved' => '1'];
        wp_safe_redirect(add_query_arg($args, network_admin_url('settings.php?page=tgs-pos-engine')));
        exit;
    }

    /* ------------------------------------------------------------------ */
    /* Quản trị mạng: tình trạng nối kế toán (chỉ xem)                     */
    /* ------------------------------------------------------------------ */

    public static function network_menu()
    {
        add_submenu_page('settings.php', 'POS React', 'POS React', 'manage_network_options', 'tgs-pos-engine', [__CLASS__, 'render_network']);
    }

    /** [2026-11-26 Võ Hoàng] Mọi shop chạy POS React — màn này chỉ còn xem shop nào đã nối kế toán (chưa nối thì /pos/ báo cách nối). */
    public static function render_network()
    {
        $sites = TGS_POS_Site::sites(['number' => 1000, 'orderby' => 'domain']);
        ?>
<div class="wrap">
    <h1>POS React</h1>
    <p>Từ 26/11/2026 mọi cửa hàng bán bằng POS React, không còn chọn POS cũ. Cửa hàng <b>chưa nối kế toán</b> mở <code>/pos/</code>
       sẽ thấy lời báo cách nối (Quản trị của shop → Cổng kế toán → Cài đặt).</p>
    <p>[23/12/2026] Cột <b>Bắt buộc nối kế toán mới cho bán</b> (mặc định bật): tắt thì shop chưa nối không bị chặn mà thấy
       "Chế độ bán độc lập chưa sẵn sàng" cho tới khi shop được đổi nguồn sang Website (local). Shop đã nối mà kế toán tạm sập luôn
       mở màn bán (bán dự phòng). Quản trị của từng shop cũng đổi được ở Quản trị → POS → Nối kế toán.</p>
    <p>Cột <b>Đã từng nối kế toán</b>: lần đầu máy bán thấy shop đã nối thì ghi dấu; từ đó shop luôn mở màn bán (cầu nối tắt / mất cấu hình
       → bán dự phòng), không bị chặn. Chỉ xoá dấu khi shop bị nối nhầm.</p>
    <?php // [2026-12-31 Võ Hoàng] cập nhật chữ chế độ local theo đã làm (G7, G8, G9a); voucher / điểm chờ G10, hàng chờ hoá đơn G9c (đóng góp) ?>
    <p>[24/12/2026] Cột <b>Nguồn ghi đơn</b> (mặc định Kế toán): Website (local) = website ghi gốc đơn bán, gửi kế toán qua hộp thư đi.
       Ở chế độ local đã bán được: tiền mặt, chuyển khoản QR, nhiều hình thức trong một đơn, khách hàng, hoàn / đổi hàng, khuyến mãi.
       <b>Voucher và đổi điểm bị chặn tới G10</b>; hàng chờ hoá đơn khi mất mạng (G9c) bật theo shop ở mục "Hàng chờ hoá đơn" bên dưới. Chỉ đổi được khi cửa hàng không có ca đang mở;
       mỗi lần đổi ghi nhật ký. Quản lý xem hộp thư và đối soát ở màn bán → Thiết lập → Hộp thư và đối soát.</p>
    <p>[01/01/2027] Cột <b>Kế toán</b> có ba trạng thái: <b>chưa cấu hình</b> (thiếu địa chỉ / khoá) · <b>đã cấu hình, chưa nối thật</b> (kèm lý do:
       thiếu mã chi nhánh, chưa kéo danh mục, bắt tay lỗi) · <b>đã nối</b> (cầu nối xác nhận: có mã chi nhánh, đã kéo danh mục thấy chi nhánh,
       bắt tay được bằng khoá của shop). Mở màn này không gọi kế toán — hiện kết quả lần <b>Kiểm lại</b> gần nhất. Cột này chỉ để xem,
       không đổi việc chặn / mở màn bán.</p>
    <?php if (isset($_GET['tgs_saved'])) : ?><div class="notice notice-success"><p>Đã lưu.</p></div><?php endif; ?>
    <?php if (isset($_GET['tgs_checked'])) : ?><div class="notice notice-success"><p>Đã kiểm lại nối kế toán.</p></div><?php endif; ?>
    <?php $source_error = isset($_GET['tgs_source_error']) ? sanitize_key(wp_unslash($_GET['tgs_source_error'])) : ''; ?>
    <?php if ($source_error !== '') : ?><div class="notice notice-error"><p><?php echo esc_html(self::source_mode_error_text($source_error)); ?></p></div><?php endif; ?>
    <table class="widefat striped" style="max-width:1200px">
        <thead><tr><th>Shop</th><th>Tên miền</th><th>Kế toán</th><th>Bắt buộc nối kế toán mới cho bán</th><th>Nguồn ghi đơn</th><th>Đã từng nối kế toán</th></tr></thead>
        <tbody>
        <?php foreach ($sites as $site) : $id = (int) $site->blog_id; ?>
            <tr>
                <td><?php echo esc_html(TGS_POS_Site::opt($id, 'blogname')); ?></td>
                <td><a href="<?php echo esc_url(get_home_url($id, '/pos/')); ?>" target="_blank"><?php echo esc_html($site->domain . $site->path); ?></a></td>
                <td><?php $link = self::link_status($id); echo esc_html(self::link_status_text($link)); ?>
                    <?php if ($link['at'] > 0) : ?><br><small>kiểm lúc <?php echo esc_html(wp_date('d/m/Y H:i', $link['at'])); ?></small><?php endif; ?>
                    <?php if ($link['state'] !== self::LINK_UNCONFIGURED) : ?>
                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline">
                        <input type="hidden" name="action" value="<?php echo esc_attr(self::RECHECK_LINK_ACTION); ?>">
                        <input type="hidden" name="blog_id" value="<?php echo esc_attr($id); ?>">
                        <?php wp_nonce_field(self::RECHECK_LINK_ACTION . '_' . $id); ?>
                        <button type="submit" class="button button-small">Kiểm lại</button>
                    </form>
                    <?php endif; ?></td>
                <td><?php self::require_accounting_form($id, 'network'); ?></td>
                <td><?php self::source_mode_form($id); ?></td>
                <td><?php $linked = self::linked_at($id); if ($linked > 0) : ?>
                    <?php echo esc_html(wp_date('d/m/Y H:i', $linked)); ?>
                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline" onsubmit="return confirm('Xoá dấu đã nối? Shop sẽ bị coi là chưa từng nối kế toán.');">
                        <input type="hidden" name="action" value="<?php echo esc_attr(self::CLEAR_LINKED_ACTION); ?>">
                        <input type="hidden" name="blog_id" value="<?php echo esc_attr($id); ?>">
                        <?php wp_nonce_field(self::CLEAR_LINKED_ACTION . '_' . $id); ?>
                        <button type="submit" class="button">Xoá dấu đã nối</button>
                    </form>
                <?php else : ?>chưa<?php endif; ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php if (isset($_GET['tgs_manual_error']) && class_exists('TGS_POS_Local_Manual')) : ?><div class="notice notice-error"><p><?php echo esc_html(TGS_POS_Local_Manual::error_text(sanitize_key(wp_unslash($_GET['tgs_manual_error'])))); ?></p></div><?php endif; ?>
    <?php if (class_exists('TGS_POS_Local_Manual')) TGS_POS_Local_Manual::render_network_section(); ?>
    <?php if (isset($_GET['tgs_return_approvers_error']) && class_exists('TGS_POS_Local_Return_Approvers')) : ?><div class="notice notice-error"><p><?php echo esc_html(TGS_POS_Local_Return_Approvers::error_text(sanitize_key(wp_unslash($_GET['tgs_return_approvers_error'])))); ?></p></div><?php endif; ?>
    <?php if (class_exists('TGS_POS_Local_Return_Approvers')) TGS_POS_Local_Return_Approvers::render_network_section(); // G8 ?>
    <?php if (class_exists('TGS_POS_Einvoice_Queue')) TGS_POS_Einvoice_Queue::render_network_section(); // G9c ?>
</div>
        <?php
    }
}

TGS_POS_React_Shell::init();
