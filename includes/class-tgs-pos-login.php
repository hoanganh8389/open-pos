<?php
// [2026-12-24 02:44 PM Võ Hoàng] Góp ý 24/12: trang đăng nhập riêng của POS ở /pos/, đăng xuất quay lại trang đó, tài khoản không phải quản trị không vào được wp-admin (đóng góp)
/**
 * Đăng nhập POS + chặn wp-admin cho nhân viên bán hàng (chốt 24/12).
 *
 * 1. Mở /pos/ (hoặc /pos/<màn>/) khi CHƯA đăng nhập → trang đăng nhập POS (logo + tên shop, Tài khoản / Mật khẩu, Ghi nhớ đăng nhập)
 *    thay cho wp-login.php. Form gửi POST về chính địa chỉ đó; đúng → wp_signon (vẫn chạy filter `authenticate` của WP nên các lớp
 *    bảo vệ đăng nhập sẵn có vẫn áp dụng) rồi chuyển thẳng vào màn bán. Sai quá 5 lần / 15 phút / tài khoản → khoá tạm (site transient,
 *    như cổng đổi mật khẩu TGS_POS_Password_Gateway). Chạy ở template_redirect ưu tiên 0 — trước kiểm quyền site (1, vốn đẩy về
 *    wp-login.php) và vỏ React (5).
 * 2. Đăng xuất từ POS (BOOT.header.logoutUrl = wp_logout_url(home_url('pos'))) → filter logout_redirect đưa về /pos/?dang_xuat=1
 *    (trang đăng nhập POS báo "Bạn đã đăng xuất"). Tài khoản bị chặn wp-admin đăng xuất ở đâu cũng về đây.
 * 3. Tài khoản KHÔNG có manage_options (không phải quản trị shop) và không phải quản trị mạng: mở trang wp-admin nào cũng bị chuyển về
 *    /pos/ của site đó; ẩn thanh quản trị ngoài trang; đăng nhập ở wp-login.php xong (đích là wp-admin hoặc trống) → /pos/.
 *    KHÔNG chặn: admin-ajax.php, admin-post.php, async-upload.php, REST API, cron, WP-CLI (máy bán dùng các cổng này).
 * Multisite: mọi thứ theo site đang mở (home_url / current_user_can của shop đó); một tài khoản là quản trị shop A vẫn bị chặn
 * wp-admin ở shop B nơi chỉ là thu ngân.
 * Không gọi sang tsm / bridge; không đụng luồng bán, sổ (I-0).
 */

if (!defined('ABSPATH')) {
    exit;
}

final class TGS_POS_Login
{
    const MAX_FAILS = 5;
    const FAIL_WINDOW = 900; // 15 phút
    const NONCE_ACTION = 'tgs_pos_login';
    const NONCE_FIELD = 'tgs_pos_login_nonce';
    /** Cờ trên địa chỉ trang đăng nhập sau khi đăng xuất. */
    const LOGGED_OUT_ARG = 'dang_xuat';
    /** Trang wp-admin vẫn chạy cho người bị chặn — cổng máy bán gọi ngầm (không phải màn quản trị). */
    const EXEMPT_ADMIN_PAGES = ['admin-ajax.php', 'admin-post.php', 'async-upload.php'];

    public static function init()
    {
        add_action('template_redirect', [__CLASS__, 'maybe_login_page'], 0);
        add_action('admin_init', [__CLASS__, 'block_admin'], 0);
        add_filter('show_admin_bar', [__CLASS__, 'filter_admin_bar'], 99);
        add_filter('login_redirect', [__CLASS__, 'filter_login_redirect'], 99, 3);
        add_filter('logout_redirect', [__CLASS__, 'filter_logout_redirect'], 99, 3);
    }

    /* ------------------------------------------------------------------ */
    /* Hàm thuần (test tests/test-pos-login-rules.php)                     */
    /* ------------------------------------------------------------------ */

    /** Ai được dùng wp-admin: quản trị mạng hoặc có manage_options ở site này. */
    public static function can_use_admin_rule($is_super_admin, $can_manage_options)
    {
        return (bool) $is_super_admin || (bool) $can_manage_options;
    }

    /**
     * Yêu cầu vào wp-admin nhưng không phải màn quản trị (cổng ngầm) → không chặn.
     * @param array{ajax?:bool,cron?:bool,rest?:bool,cli?:bool} $ctx
     */
    public static function is_exempt_admin_request($pagenow, array $ctx)
    {
        if (!empty($ctx['ajax']) || !empty($ctx['cron']) || !empty($ctx['rest']) || !empty($ctx['cli'])) {
            return true;
        }
        return in_array(basename((string) $pagenow), self::EXEMPT_ADMIN_PAGES, true);
    }

    /**
     * [2026-12-31 Võ Hoàng] Gộp main→dev (Hoàng chốt 31/12): trang wp-admin riêng được mở cho người bị chặn — chỉ admin.php?page=<slug>
     * với slug nằm trong danh sách lớp khác đưa vào qua filter `tgs_pos_login_open_admin_pages` (vd "Duyệt trả / đổi" G8 cho người duyệt).
     * Mọi trang khác (bảng tin, hồ sơ, admin.php?page=khác) vẫn chặn.
     * @param string[] $open_pages
     */
    public static function admin_page_open_rule($pagenow, $page, array $open_pages)
    {
        $page = (string) $page;
        return basename((string) $pagenow) === 'admin.php' && $page !== '' && in_array($page, array_map('strval', $open_pages), true);
    }

    /** Địa chỉ có trỏ vào wp-admin của site không (so theo đường dẫn, bỏ qua http/https). */
    public static function is_admin_target($url, $admin_url)
    {
        $url = (string) $url;
        if ($url === '') return false;
        $path = (string) parse_url($url, PHP_URL_PATH);
        if (parse_url($url, PHP_URL_HOST) === null && preg_match('#^wp-admin(/|$)#', $path)) return true; // 'wp-admin/' tương đối
        $admin_path = rtrim((string) parse_url((string) $admin_url, PHP_URL_PATH), '/');
        if ($admin_path === '') $admin_path = '/wp-admin';
        return $path === $admin_path || strpos($path, $admin_path . '/') === 0;
    }

    /** Đích sau khi đăng nhập ở wp-login.php: người bị chặn mà đích trống / wp-admin → POS; còn lại giữ nguyên. */
    public static function login_target_rule($redirect_to, $requested, $blocked, $pos_url, $admin_url)
    {
        if (!$blocked) return (string) $redirect_to;
        $want = (string) ($requested !== '' ? $requested : $redirect_to);
        if ($want === '' || self::is_admin_target($want, $admin_url) || self::is_admin_target($redirect_to, $admin_url)) {
            return (string) $pos_url;
        }
        return (string) $redirect_to;
    }

    /**
     * Đích sau khi đăng xuất: đích là POS (đăng xuất từ máy bán) hoặc người bị chặn wp-admin → trang đăng nhập POS có cờ đã đăng xuất.
     * Quản trị đăng xuất ở wp-admin (đích khác POS) giữ đích WP.
     */
    public static function logout_target_rule($redirect_to, $requested, $blocked, $pos_url)
    {
        $pos_path = rtrim((string) parse_url((string) $pos_url, PHP_URL_PATH), '/');
        $req_path = rtrim((string) parse_url((string) $requested, PHP_URL_PATH), '/');
        $to_pos = $requested !== '' && $pos_path !== '' && ($req_path === $pos_path || strpos($req_path . '/', $pos_path . '/') === 0);
        if ($to_pos || $blocked) {
            // Đăng xuất về gốc POS (home_url('pos') không có '/' cuối) → dùng đúng địa chỉ /pos/; màn con (/pos/orders) giữ nguyên.
            $base = ($to_pos && $req_path !== $pos_path) ? (string) $requested : (string) $pos_url;
            $base = preg_replace('/[?#].*$/', '', $base);
            return $base . '?' . self::LOGGED_OUT_ARG . '=1';
        }
        return (string) $redirect_to;
    }

    /** Câu báo tiếng Việt theo mã lỗi của wp_signon. Lỗi lạ (plugin bảo vệ đăng nhập) giữ câu gốc, bỏ thẻ HTML. */
    public static function error_text($code, $raw = '')
    {
        switch ((string) $code) {
            case 'empty_username':
                return 'Nhập tài khoản.';
            case 'empty_password':
                return 'Nhập mật khẩu.';
            case 'invalid_username':
            case 'invalid_email':
            case 'incorrect_password':
            case 'authentication_failed':
                return 'Tài khoản hoặc mật khẩu không đúng.';
            case 'too_many_attempts':
                return 'Nhập sai quá nhiều lần. Thử lại sau 15 phút.';
            case 'bad_nonce':
                return 'Trang đăng nhập đã hết hạn. Tải lại trang rồi đăng nhập lại.';
            case 'spammer_account':
                return 'Tài khoản đã bị khoá. Báo quản trị viên.';
        }
        $txt = trim(preg_replace('/\s+/u', ' ', strip_tags((string) $raw)));
        return $txt !== '' ? $txt : 'Không đăng nhập được. Thử lại.';
    }

    /** Khoá đếm lần sai theo tài khoản (không phân biệt hoa thường). */
    public static function fail_key($login)
    {
        $login = function_exists('mb_strtolower') ? mb_strtolower(trim((string) $login), 'UTF-8') : strtolower(trim((string) $login));
        return 'tgs_pos_login_fail_' . md5($login);
    }

    /** Đường dẫn con của /pos/ → địa chỉ quay lại sau khi đăng nhập (giữ màn đang mở). */
    public static function return_path($path)
    {
        $path = trim(str_replace('\\', '/', (string) $path), '/');
        $parts = [];
        foreach (explode('/', $path) as $seg) {
            if ($seg === '' || $seg === '.' || $seg === '..') continue;
            $parts[] = $seg;
        }
        return '/pos/' . ($parts ? implode('/', $parts) . '/' : '');
    }

    /* ------------------------------------------------------------------ */
    /* Hook WP                                                             */
    /* ------------------------------------------------------------------ */

    /** Người đang đăng nhập có được dùng wp-admin của site này không. Filter `tgs_pos_login_can_use_admin` để mở thêm. */
    public static function current_can_use_admin()
    {
        if (!is_user_logged_in()) return true; // chưa đăng nhập: wp-admin tự đẩy về wp-login.php
        $ok = self::can_use_admin_rule(is_super_admin(), current_user_can('manage_options'));
        return (bool) apply_filters('tgs_pos_login_can_use_admin', $ok, get_current_user_id());
    }

    private static function user_can_use_admin($user)
    {
        if (!($user instanceof WP_User) || !$user->exists()) return true;
        $ok = self::can_use_admin_rule(is_super_admin($user->ID), user_can($user, 'manage_options'));
        return (bool) apply_filters('tgs_pos_login_can_use_admin', $ok, (int) $user->ID);
    }

    public static function pos_url()
    {
        return home_url('/pos/');
    }

    public static function block_admin()
    {
        global $pagenow;
        $ctx = [
            'ajax' => function_exists('wp_doing_ajax') ? wp_doing_ajax() : (defined('DOING_AJAX') && DOING_AJAX),
            'cron' => function_exists('wp_doing_cron') ? wp_doing_cron() : (defined('DOING_CRON') && DOING_CRON),
            'rest' => defined('REST_REQUEST') && REST_REQUEST,
            'cli'  => defined('WP_CLI') && WP_CLI,
        ];
        $page = isset($_GET['page']) ? sanitize_key(wp_unslash((string) $_GET['page'])) : '';
        if (!self::admin_blocked((string) $pagenow, $ctx, $page)) return;
        wp_safe_redirect(self::pos_url(), 302);
        exit;
    }

    /** Người đang đăng nhập có bị chặn ở trang wp-admin này không (block_admin; tách ra để test trên WP). */
    public static function admin_blocked($pagenow, array $ctx, $page = '')
    {
        if (self::is_exempt_admin_request((string) $pagenow, $ctx)) return false;
        if (self::current_can_use_admin()) return false;
        $open = (array) apply_filters('tgs_pos_login_open_admin_pages', [], get_current_user_id());
        return !self::admin_page_open_rule((string) $pagenow, (string) $page, $open);
    }

    public static function filter_admin_bar($show)
    {
        if (is_user_logged_in() && !self::current_can_use_admin()) return false;
        return $show;
    }

    public static function filter_login_redirect($redirect_to, $requested, $user)
    {
        if (!($user instanceof WP_User)) return $redirect_to; // đăng nhập lỗi: WP truyền WP_Error
        return self::login_target_rule((string) $redirect_to, (string) $requested, !self::user_can_use_admin($user), self::pos_url(), admin_url());
    }

    public static function filter_logout_redirect($redirect_to, $requested, $user)
    {
        $blocked = ($user instanceof WP_User) && !self::user_can_use_admin($user);
        return self::logout_target_rule((string) $redirect_to, (string) $requested, $blocked, self::pos_url());
    }

    /** Đang mở trang POS React (/pos/ hoặc /pos/<màn>/), trừ service worker API giả. */
    private static function pos_path()
    {
        $var = class_exists('TGS_POS_React_Shell') ? TGS_POS_React_Shell::QUERY_VAR : 'tgs_pos_react_path';
        $path = (string) get_query_var($var);
        $worker = class_exists('TGS_POS_React_Shell') ? TGS_POS_React_Shell::MOCK_WORKER_PATH : 'mock-sw';
        if ($path === $worker) return null;
        if ($path === '' && !is_page('pos')) return null;
        return $path;
    }

    public static function maybe_login_page()
    {
        if (is_user_logged_in()) return;
        $path = self::pos_path();
        if ($path === null) return;

        $return_url = home_url(self::return_path($path));
        $error = '';
        $login = '';
        $remember = false;
        if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['tgs_pos_login'])) {
            $login = trim((string) wp_unslash($_POST['log'] ?? ''));
            $remember = !empty($_POST['rememberme']);
            $result = self::handle_post($login, (string) wp_unslash($_POST['pwd'] ?? ''), $remember);
            if ($result === true) {
                wp_safe_redirect($return_url, 302);
                exit;
            }
            $error = $result;
        }
        $logged_out = !empty($_GET[self::LOGGED_OUT_ARG]);
        self::render_page($return_url, $login, $remember, $error, $logged_out);
        exit;
    }

    /** @return true|string  true = đã đăng nhập; chuỗi = câu báo lỗi. */
    private static function handle_post($login, $password, $remember)
    {
        $nonce = isset($_POST[self::NONCE_FIELD]) ? sanitize_text_field(wp_unslash($_POST[self::NONCE_FIELD])) : '';
        if (!wp_verify_nonce($nonce, self::NONCE_ACTION)) return self::error_text('bad_nonce');
        if ($login === '') return self::error_text('empty_username');
        if ($password === '') return self::error_text('empty_password');

        // Đếm lần sai theo tài khoản thật (gõ email hay tên đăng nhập đều về một khoá).
        $key_login = $login;
        if (strpos($login, '@') !== false) {
            $u = get_user_by('email', $login);
            if ($u) $key_login = $u->user_login;
        }
        $key = self::fail_key($key_login);
        $fails = (int) get_site_transient($key);
        if ($fails >= self::MAX_FAILS) return self::error_text('too_many_attempts');

        $user = wp_signon(['user_login' => $login, 'user_password' => $password, 'remember' => (bool) $remember], is_ssl());
        if (is_wp_error($user)) {
            $code = (string) $user->get_error_code();
            if (in_array($code, ['invalid_username', 'invalid_email', 'incorrect_password', 'authentication_failed'], true)) {
                $fails++;
                set_site_transient($key, $fails, self::FAIL_WINDOW);
                if ($fails >= self::MAX_FAILS) return self::error_text('too_many_attempts');
            }
            return self::error_text($code, $user->get_error_message());
        }
        delete_site_transient($key);
        wp_set_current_user($user->ID);
        return true;
    }

    private static function brand()
    {
        $name = trim((string) get_option('tgs_shop_name', '')) ?: (string) get_bloginfo('name');
        $logo = trim((string) get_option('tgs_shop_logo', ''));
        if ($logo === '' && function_exists('get_site_icon_url')) $logo = (string) get_site_icon_url(192);
        if ($logo === '' && defined('TMDPOS_PLUGIN_URL')) $logo = TMDPOS_PLUGIN_URL . 'assets/images/logo.webp';
        return ['name' => $name, 'logo' => $logo];
    }

    private static function render_page($action, $login, $remember, $error, $logged_out)
    {
        nocache_headers();
        if (function_exists('send_frame_options_header')) send_frame_options_header();
        status_header(200);
        header('Content-Type: text/html; charset=utf-8');
        $brand = self::brand();
        $icon = function_exists('get_site_icon_url') ? (string) get_site_icon_url(32) : '';
        ?>
<!doctype html>
<html lang="vi">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?php echo esc_html('Đăng nhập POS · ' . $brand['name']); ?></title>
<?php if ($icon !== '') : ?><link rel="icon" href="<?php echo esc_url($icon); ?>"><?php endif; ?>
<style>
* { box-sizing: border-box; }
body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 16px;
       font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; background: #f5f7fa; color: #1f2937; }
.box { width: 100%; max-width: 380px; background: #fff; border: 1px solid #e5e7eb; border-radius: 12px; padding: 28px 28px 24px;
       box-shadow: 0 8px 24px rgba(15, 23, 42, .06); }
.brand { text-align: center; margin-bottom: 20px; }
.brand img { max-width: 160px; max-height: 72px; object-fit: contain; }
.brand h1 { font-size: 18px; margin: 10px 0 2px; }
.brand p { margin: 0; color: #6b7280; font-size: 13px; }
label { display: block; font-size: 14px; font-weight: 600; margin: 14px 0 6px; }
input[type=text], input[type=password] { width: 100%; padding: 10px 12px; font-size: 15px; border: 1px solid #d1d5db; border-radius: 8px; }
input[type=text]:focus, input[type=password]:focus { outline: 2px solid #2563eb33; border-color: #2563eb; }
.remember { display: flex; align-items: center; gap: 8px; font-weight: 400; margin-top: 14px; }
button { width: 100%; margin-top: 18px; padding: 11px; font-size: 15px; font-weight: 600; color: #fff; background: #2563eb;
         border: 0; border-radius: 8px; cursor: pointer; }
button:hover { background: #1d4ed8; }
.msg { padding: 10px 12px; border-radius: 8px; font-size: 14px; margin-bottom: 4px; }
.msg--err { background: #fef2f2; color: #b91c1c; border: 1px solid #fecaca; }
.msg--ok { background: #f0fdf4; color: #15803d; border: 1px solid #bbf7d0; }
</style>
</head>
<body>
<div class="box" id="tgs-pos-dang-nhap">
    <div class="brand">
        <?php if ($brand['logo'] !== '') : ?>
        <img src="<?php echo esc_url($brand['logo']); ?>" alt="<?php echo esc_attr($brand['name']); ?>">
        <?php endif; ?>
        <h1><?php echo esc_html($brand['name']); ?></h1>
        <p>Đăng nhập máy bán hàng</p>
    </div>
    <?php if ($error !== '') : ?>
    <div class="msg msg--err" role="alert"><?php echo esc_html($error); ?></div>
    <?php elseif ($logged_out) : ?>
    <div class="msg msg--ok" role="status">Bạn đã đăng xuất.</div>
    <?php endif; ?>
    <form method="post" action="<?php echo esc_url($action); ?>" autocomplete="on">
        <input type="hidden" name="tgs_pos_login" value="1">
        <?php wp_nonce_field(self::NONCE_ACTION, self::NONCE_FIELD, false); ?>
        <label for="tgs-pos-log">Tài khoản</label>
        <input type="text" name="log" id="tgs-pos-log" value="<?php echo esc_attr($login); ?>" autocomplete="username" autocapitalize="off" required<?php echo $login === '' ? ' autofocus' : ''; ?>>
        <label for="tgs-pos-pwd">Mật khẩu</label>
        <input type="password" name="pwd" id="tgs-pos-pwd" autocomplete="current-password" required<?php echo $login !== '' ? ' autofocus' : ''; ?>>
        <?php do_action('login_form'); // lớp bảo vệ đăng nhập (captcha…) gắn vào form như ở wp-login.php ?>
        <label class="remember"><input type="checkbox" name="rememberme" value="forever"<?php checked($remember); ?>> Ghi nhớ đăng nhập</label>
        <button type="submit">Đăng nhập</button>
    </form>
</div>
</body>
</html>
        <?php
    }
}

if (function_exists('add_action')) {
    TGS_POS_Login::init();
}
