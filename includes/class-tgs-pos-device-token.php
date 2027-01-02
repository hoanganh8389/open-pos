<?php
// [2027-01-02 Võ Hoàng] G11 bước 2 — ghép máy tính bán hàng: mã ghép một lần → token thiết bị gắn shop + máy, lưu băm, thu hồi được (Hoàng chốt 02/01/2027 ý 2) (đóng góp)
/**
 * TOKEN THIẾT BỊ CHO APP MÁY TÍNH (G11, kế hoạch KE-HOACH-DOC-LAP-KE-TOAN §4.5 "Ghép máy một lần bằng mã do quản trị shop cấp").
 *
 * Luồng:
 *  1. Quản trị shop (manage_options ở site, hoặc quản trị mạng) mở wp-admin › POS › "Máy tính bán hàng", chọn tài khoản thu ngân mà máy sẽ
 *     đứng tên, bấm "Cấp mã ghép" → mã 10 ký tự (vd `K7Q2M-9XDHA`), hạn 10 phút, dùng một lần. Mã chỉ hiện một lần; CSDL giữ bản băm.
 *  2. App máy tính gọi POST /tgs-pos/v1/desktop/pair { code, deviceId, deviceName } (công khai, có giới hạn lần sai theo IP) → nhận token
 *     `tgsd_…` (32 byte ngẫu nhiên). CSDL giữ sha256 của token, gắn shop (bảng theo blog) + mã máy + tài khoản thu ngân.
 *  3. Mỗi lần gọi WP, app gửi header `X-TGS-Device-Token` + `X-Device-Id`. Bộ lọc determine_current_user đăng nhập thay tài khoản thu ngân
 *     CHỈ với các route trong ROUTES (đường thu ngân cần: bootstrap, danh mục, tồn, khuyến mại, xin số, ghi đơn); route khác
 *     → 403 POS_DEVICE_ROUTE_FORBIDDEN. Luật quyền POS của site (TGS_POS_Permission::site_access_error) vẫn chạy cho tài khoản đó.
 *  4. Quản trị xem danh sách máy (lần cuối gọi, IP lúc ghép) và thu hồi → lần gọi sau 401 POS_DEVICE_REVOKED. App giữ đơn chờ ở máy.
 *
 * Token không thay nonce cho web POS: web vẫn cookie + nonce như cũ. TGS_POS_Local_Api::can_sell chỉ bỏ kiểm nonce khi yêu cầu được xác
 * thực bằng token (authenticated()) — header riêng không gửi được từ trang khác (CORS của WP không cho header này) nên không có CSRF.
 *
 * Đường lùi: hằng TGS_POS_DEVICE_PAIRING = false (wp-config) hoặc tuỳ chọn mạng tgs_pos_device_pairing = '0' → không cấp mã, không ghép
 * được (POS_DEVICE_PAIRING_OFF); token đã cấp vẫn chạy để máy đẩy hết đơn chờ (muốn chặn thì thu hồi). Web POS không đổi.
 *
 * P-0: chỉ ở tgs_pos, không gọi tsm / cầu nối / kế toán.
 */

if (!defined('ABSPATH')) {
    exit;
}

final class TGS_POS_Device_Token
{
    const NS = 'tgs-pos/v1';
    const HEADER = 'HTTP_X_TGS_DEVICE_TOKEN';
    const TOKEN_PREFIX = 'tgsd_';
    const SCHEMA_VERSION = '2027-01-02.1';
    const SCHEMA_OPTION = 'tgs_pos_devices_schema';
    const OPT_ENABLED = 'tgs_pos_device_pairing';
    const CONST_ENABLED = 'TGS_POS_DEVICE_PAIRING';
    const PAGE = 'tgs-pos-devices';
    const ACTION_ISSUE = 'tgs_pos_device_issue';
    const ACTION_REVOKE = 'tgs_pos_device_revoke';
    /** Hạn mã ghép (giây). */
    const CODE_TTL = 600;
    /** Bảng chữ mã ghép: bỏ 0 O 1 I L cho dễ đọc (31 ký tự, 10 ký tự ≈ 49 bit). */
    const CODE_ALPHABET = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';
    const CODE_LEN = 10;
    /** Sai mã quá số lần này trong FAIL_WINDOW giây (theo IP) → 429. */
    const FAIL_MAX = 10;
    const FAIL_WINDOW = 900;

    /**
     * Route token được gọi: [phương thức, mẫu route]. Chỉ đường thu ngân của app máy tính — không có route quản trị, báo cáo, hoàn, huỷ.
     * Bộ lọc `tgs_pos_device_token_routes` chỉ nên bớt, không nên thêm route quản trị.
     */
    const ROUTES = [
        ['GET', '#^/tgs-pos/v1/pos/bootstrap$#'],
        ['GET', '#^/tgs-pos/v1/pos/catalog/snapshot$#'],
        ['GET', '#^/tgs-pos/v1/pos/catalog/search$#'],
        ['GET', '#^/tgs-pos/v1/pos/stock$#'],
        ['GET', '#^/tgs-pos/v1/pos/promotions$#'],
        ['GET', '#^/tgs-pos/v1/pos/promo/limits$#'],
        ['POST', '#^/tgs-pos/v1/pos/sequences/reserve$#'],
        ['POST', '#^/tgs-pos/v1/pos/orders$#'],
    ];

    /** @var array{device:array,user:int}|null máy đã xác thực trong yêu cầu này */
    private static $auth = null;
    /** @var WP_Error|null lỗi token của yêu cầu này (trả ở rest_authentication_errors) */
    private static $auth_error = null;

    public static function init()
    {
        add_filter('determine_current_user', [__CLASS__, 'determine_user'], 30);
        add_filter('rest_authentication_errors', [__CLASS__, 'auth_errors'], 30);
        add_filter('rest_request_before_callbacks', [__CLASS__, 'route_gate'], 5, 3);
        add_action('rest_api_init', [__CLASS__, 'routes']);
        add_action('admin_menu', [__CLASS__, 'admin_menu'], 20);
        add_action('admin_post_' . self::ACTION_REVOKE, [__CLASS__, 'handle_revoke']); // chỉ quản trị shop, không nopriv
    }

    /* ------------------------------------------------------------------ công tắc + bảng */

    /** Được cấp mã / ghép máy mới không (đường lùi: tắt = không cấp token mới). */
    public static function enabled()
    {
        if (defined(self::CONST_ENABLED)) return (bool) constant(self::CONST_ENABLED);
        return (string) get_site_option(self::OPT_ENABLED, '1') !== '0';
    }

    public static function table()
    {
        global $wpdb;
        return $wpdb->prefix . 'tgs_pos_devices';
    }

    public static function has_table()
    {
        global $wpdb;
        $t = self::table();
        return $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($t))) === $t;
    }

    /** Dựng bảng máy của blog đang đứng (ngoài giao dịch, một lần mỗi phiên bản lược đồ). */
    public static function ensure_schema()
    {
        if (get_option(self::SCHEMA_OPTION) === self::SCHEMA_VERSION && self::has_table()) return;
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $c = $wpdb->get_charset_collate();
        dbDelta("CREATE TABLE " . self::table() . " (
            id bigint unsigned NOT NULL AUTO_INCREMENT,
            status varchar(12) NOT NULL DEFAULT 'pending',
            label varchar(100) NOT NULL DEFAULT '',
            user_id bigint unsigned NOT NULL DEFAULT 0,
            device_id varchar(64) NOT NULL DEFAULT '',
            device_name varchar(100) NOT NULL DEFAULT '',
            pair_hash char(64) NULL,
            pair_expires datetime NULL,
            token_hash char(64) NULL,
            token_hint varchar(16) NOT NULL DEFAULT '',
            created_by bigint unsigned NOT NULL DEFAULT 0,
            created_at datetime NOT NULL,
            paired_at datetime NULL,
            paired_ip varchar(45) NOT NULL DEFAULT '',
            last_seen_at datetime NULL,
            revoked_at datetime NULL,
            revoked_by bigint unsigned NOT NULL DEFAULT 0,
            PRIMARY KEY  (id),
            UNIQUE KEY pair_hash (pair_hash),
            UNIQUE KEY token_hash (token_hash),
            KEY device_id (device_id)
        ) {$c};");
        update_option(self::SCHEMA_OPTION, self::SCHEMA_VERSION, false);
    }

    /* ------------------------------------------------------------------ quyền */

    /** Quản trị shop: manage_options ở site đang mở, hoặc quản trị mạng. Bộ lọc tgs_pos_device_can_manage (kết quả, người). */
    public static function can_manage($user_id = null)
    {
        $user_id = $user_id === null ? (int) get_current_user_id() : (int) $user_id;
        $ok = $user_id > 0 && (is_super_admin($user_id) || user_can($user_id, 'manage_options'));
        return (bool) apply_filters('tgs_pos_device_can_manage', $ok, $user_id);
    }

    /* ------------------------------------------------------------------ cấp mã, ghép, thu hồi */

    private static function now()
    {
        return gmdate('Y-m-d H:i:s');
    }

    private static function random_code()
    {
        $a = self::CODE_ALPHABET;
        $out = '';
        for ($i = 0; $i < self::CODE_LEN; $i++) $out .= $a[random_int(0, strlen($a) - 1)];
        return $out;
    }

    /** Mã ghép người gõ (có gạch, chữ thường, khoảng trắng) → dạng chuẩn để băm. */
    public static function normalize_code($code)
    {
        return preg_replace('/[^0-9A-Z]/', '', strtoupper((string) $code));
    }

    private static function hash($s)
    {
        return hash('sha256', (string) $s);
    }

    /**
     * Cấp mã ghép một lần cho tài khoản thu ngân $cashier_id ở shop đang mở.
     * @return array{id:int, code:string, expiresAt:string}|WP_Error
     */
    public static function issue_code($cashier_id, $label = '', $by = null)
    {
        $by = $by === null ? (int) get_current_user_id() : (int) $by;
        if (!self::enabled()) return new WP_Error('POS_DEVICE_PAIRING_OFF', 'Ghép máy tính đang tắt.', ['status' => 403]);
        if (!self::can_manage($by)) return new WP_Error('POS_DEVICE_FORBIDDEN', 'Chỉ quản trị cửa hàng được cấp mã ghép máy.', ['status' => 403]);
        $cashier_id = (int) $cashier_id;
        $u = $cashier_id > 0 ? get_userdata($cashier_id) : false;
        if (!$u || (function_exists('is_user_member_of_blog') && !is_user_member_of_blog($cashier_id) && !is_super_admin($cashier_id))) {
            return new WP_Error('POS_DEVICE_CASHIER', 'Tài khoản thu ngân không thuộc cửa hàng này.', ['status' => 422]);
        }
        self::ensure_schema();
        global $wpdb;
        $t = self::table();
        // Dọn mã đã hết hạn chưa dùng.
        $wpdb->query($wpdb->prepare("UPDATE {$t} SET status = 'expired', pair_hash = NULL WHERE status = 'pending' AND pair_expires < %s", self::now()));
        $code = self::random_code();
        $expires = gmdate('Y-m-d H:i:s', time() + self::CODE_TTL);
        $ok = $wpdb->insert($t, [
            'status' => 'pending',
            'label' => mb_substr(sanitize_text_field((string) $label), 0, 100),
            'user_id' => $cashier_id,
            'pair_hash' => self::hash($code),
            'pair_expires' => $expires,
            'created_by' => $by,
            'created_at' => self::now(),
        ]);
        if (!$ok) return new WP_Error('POS_DEVICE_DB', 'Không lưu được mã ghép.', ['status' => 500]);
        return ['id' => (int) $wpdb->insert_id, 'code' => substr($code, 0, 5) . '-' . substr($code, 5), 'expiresAt' => str_replace(' ', 'T', $expires) . 'Z'];
    }

    private static function client_ip()
    {
        $ip = isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : '';
        return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '';
    }

    private static function fail_key($ip)
    {
        return 'tgs_pos_pair_fail_' . md5((string) $ip);
    }

    /**
     * Đổi mã ghép lấy token. Sai / hết hạn / đã dùng → 401 POS_DEVICE_CODE_INVALID (không nói lý do, để không dò được mã).
     * @return array{token:string, deviceId:string, branch:string, user:array}|WP_Error
     */
    public static function pair($code, $device_id, $device_name = '', $ip = null)
    {
        $ip = $ip === null ? self::client_ip() : (string) $ip;
        if (!self::enabled()) return new WP_Error('POS_DEVICE_PAIRING_OFF', 'Ghép máy tính đang tắt.', ['status' => 403]);
        $norm = self::normalize_code($code);
        // Thiếu mã / sai độ dài: không phải lượt đoán mã, không tính vào giới hạn lần sai.
        if (strlen($norm) !== self::CODE_LEN) return new WP_Error('POS_DEVICE_CODE_INVALID', 'Mã ghép sai, đã dùng hoặc hết hạn.', ['status' => 401]);
        $fails = (int) get_transient(self::fail_key($ip));
        if ($fails >= self::FAIL_MAX) return new WP_Error('POS_DEVICE_PAIR_LOCKED', 'Sai mã ghép quá nhiều lần. Thử lại sau 15 phút.', ['status' => 429]);
        $device_id = trim((string) $device_id);
        if (!preg_match('/^[A-Za-z0-9._:-]{1,64}$/', $device_id)) return new WP_Error('VALIDATION_ERROR', 'Mã máy không hợp lệ.', ['status' => 422]);
        if (!self::has_table()) return self::pair_fail($ip, $fails);
        global $wpdb;
        $t = self::table();
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t} WHERE pair_hash = %s AND status = 'pending'", self::hash($norm)), ARRAY_A);
        if (!$row || (string) $row['pair_expires'] < self::now()) return self::pair_fail($ip, $fails);
        $token = self::TOKEN_PREFIX . rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        // Một máy một token còn hiệu lực: ghép lại (cài lại app) thì thu hồi token cũ của cùng mã máy.
        $wpdb->query($wpdb->prepare("UPDATE {$t} SET status = 'revoked', revoked_at = %s, revoked_by = 0 WHERE device_id = %s AND status = 'active'", self::now(), $device_id));
        $n = $wpdb->query($wpdb->prepare(
            "UPDATE {$t} SET status = 'active', pair_hash = NULL, pair_expires = NULL, token_hash = %s, token_hint = %s, device_id = %s, device_name = %s, paired_at = %s, paired_ip = %s WHERE id = %d AND status = 'pending' AND pair_hash = %s",
            self::hash($token), substr($token, 0, 9), $device_id, mb_substr(sanitize_text_field((string) $device_name), 0, 100), self::now(), $ip, (int) $row['id'], self::hash($norm)
        ));
        if ($n !== 1) return self::pair_fail($ip, $fails); // hai máy cùng đổi một mã: chỉ một máy được
        delete_transient(self::fail_key($ip));
        $u = get_userdata((int) $row['user_id']);
        return [
            'token' => $token,
            'deviceId' => $device_id,
            'branch' => class_exists('TGS_POS_Local_Api') ? TGS_POS_Local_Api::branch_code() : '',
            'user' => ['id' => (int) $row['user_id'], 'name' => $u ? (string) $u->display_name : ''],
        ];
    }

    private static function pair_fail($ip, $fails)
    {
        set_transient(self::fail_key($ip), $fails + 1, self::FAIL_WINDOW);
        return new WP_Error('POS_DEVICE_CODE_INVALID', 'Mã ghép sai, đã dùng hoặc hết hạn.', ['status' => 401]);
    }

    /** Thu hồi máy (hoặc huỷ mã chưa dùng). @return true|WP_Error */
    public static function revoke($id, $by = null)
    {
        $by = $by === null ? (int) get_current_user_id() : (int) $by;
        if (!self::can_manage($by)) return new WP_Error('POS_DEVICE_FORBIDDEN', 'Chỉ quản trị cửa hàng được thu hồi máy.', ['status' => 403]);
        if (!self::has_table()) return new WP_Error('NOT_FOUND', 'Không có máy.', ['status' => 404]);
        global $wpdb;
        $n = $wpdb->query($wpdb->prepare(
            "UPDATE " . self::table() . " SET status = 'revoked', pair_hash = NULL, revoked_at = %s, revoked_by = %d WHERE id = %d AND status IN ('pending', 'active')",
            self::now(), $by, (int) $id
        ));
        return $n === 1 ? true : new WP_Error('NOT_FOUND', 'Không có máy đang dùng với mã này.', ['status' => 404]);
    }

    /** Danh sách máy + mã chưa dùng của shop đang mở (không có băm). */
    public static function devices()
    {
        if (!self::has_table()) return [];
        global $wpdb;
        $rows = $wpdb->get_results("SELECT id, status, label, user_id, device_id, device_name, token_hint, pair_expires, created_by, created_at, paired_at, paired_ip, last_seen_at, revoked_at, revoked_by FROM " . self::table() . " WHERE status <> 'expired' ORDER BY id DESC LIMIT 200", ARRAY_A);
        return is_array($rows) ? $rows : [];
    }

    /* ------------------------------------------------------------------ xác thực yêu cầu */

    /** Route REST của yêu cầu hiện tại (/tgs-pos/v1/...) đọc từ URL — determine_current_user chạy trước khi REST phân tích. */
    public static function request_route()
    {
        if (isset($_GET['rest_route']) && is_string($_GET['rest_route'])) return '/' . ltrim((string) wp_unslash($_GET['rest_route']), '/');
        $path = (string) parse_url(isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '', PHP_URL_PATH);
        $prefix = '/' . trim(function_exists('rest_get_url_prefix') ? rest_get_url_prefix() : 'wp-json', '/') . '/';
        $i = strpos($path, $prefix);
        return $i === false ? '' : '/' . ltrim(substr($path, $i + strlen($prefix)), '/');
    }

    public static function route_allowed($method, $route)
    {
        foreach ((array) apply_filters('tgs_pos_device_token_routes', self::ROUTES) as $r) {
            if (is_array($r) && count($r) === 2 && strtoupper((string) $method) === $r[0] && @preg_match($r[1], (string) $route)) return true;
        }
        return false;
    }

    /** Yêu cầu hiện tại đã được xác thực bằng token thiết bị (và người dùng hiện tại đúng là tài khoản của máy). */
    public static function authenticated()
    {
        return self::$auth !== null && (int) get_current_user_id() === self::$auth['user'];
    }

    /** Máy của yêu cầu hiện tại (đã xác thực) hoặc null. */
    public static function current_device()
    {
        return self::authenticated() ? self::$auth['device'] : null;
    }

    /**
     * Kiểm token cho một yêu cầu (dùng ở determine_current_user; test gọi thẳng). Đặt self::$auth hoặc self::$auth_error.
     * @return int user_id hoặc 0
     */
    public static function authenticate($token, $device_header, $method, $route)
    {
        self::$auth = null;
        self::$auth_error = null;
        $token = trim((string) $token);
        if ($token === '') return 0;
        if (strpos($route, '/tgs-pos/v1/') !== 0 || !self::route_allowed($method, $route)) {
            self::$auth_error = new WP_Error('POS_DEVICE_ROUTE_FORBIDDEN', 'Token máy tính không dùng được cho chức năng này.', ['status' => 403]);
            return 0;
        }
        if (strpos($token, self::TOKEN_PREFIX) !== 0 || strlen($token) > 80 || !self::has_table()) {
            self::$auth_error = new WP_Error('POS_DEVICE_TOKEN_INVALID', 'Token máy không hợp lệ — ghép lại máy.', ['status' => 401]);
            return 0;
        }
        global $wpdb;
        $t = self::table();
        $row = $wpdb->get_row($wpdb->prepare("SELECT id, status, user_id, device_id, device_name, label, last_seen_at FROM {$t} WHERE token_hash = %s", self::hash($token)), ARRAY_A);
        if (!$row) {
            self::$auth_error = new WP_Error('POS_DEVICE_TOKEN_INVALID', 'Token máy không hợp lệ — ghép lại máy.', ['status' => 401]);
            return 0;
        }
        if ($row['status'] !== 'active') {
            self::$auth_error = new WP_Error('POS_DEVICE_REVOKED', 'Máy này đã bị thu hồi quyền bán. Nhờ quản trị cửa hàng ghép lại.', ['status' => 401]);
            return 0;
        }
        if (!hash_equals((string) $row['device_id'], trim((string) $device_header))) {
            self::$auth_error = new WP_Error('POS_DEVICE_MISMATCH', 'Token không phải của máy này.', ['status' => 403]);
            return 0;
        }
        $uid = (int) $row['user_id'];
        if ($uid <= 0 || !get_userdata($uid)) {
            self::$auth_error = new WP_Error('POS_DEVICE_REVOKED', 'Tài khoản thu ngân của máy không còn.', ['status' => 401]);
            return 0;
        }
        // Lần cuối gọi: ghi tối đa mỗi phút một lần.
        if (empty($row['last_seen_at']) || strtotime($row['last_seen_at'] . ' UTC') < time() - 60) {
            $wpdb->update($t, ['last_seen_at' => self::now()], ['id' => (int) $row['id']]);
        }
        self::$auth = ['device' => $row, 'user' => $uid];
        return $uid;
    }

    /**
     * determine_current_user: có header X-TGS-Device-Token → token quyết định người dùng của yêu cầu (kể cả khi có cookie), chỉ cho route
     * trong ROUTES. Không có header → không đụng (web POS như cũ).
     */
    public static function determine_user($user_id)
    {
        if (empty($_SERVER[self::HEADER])) return $user_id;
        $method = isset($_SERVER['REQUEST_METHOD']) ? strtoupper((string) $_SERVER['REQUEST_METHOD']) : 'GET';
        $dev = isset($_SERVER['HTTP_X_DEVICE_ID']) ? (string) $_SERVER['HTTP_X_DEVICE_ID'] : '';
        $uid = self::authenticate((string) wp_unslash($_SERVER[self::HEADER]), $dev, $method, self::request_route());
        return $uid > 0 ? $uid : 0;
    }

    /** rest_authentication_errors: token có mà sai / bị thu hồi / sai route → trả lỗi đúng mã (app phân biệt "bị thu hồi" với "mất mạng"). */
    public static function auth_errors($result)
    {
        if (self::$auth_error instanceof WP_Error && !empty($_SERVER[self::HEADER])) return self::$auth_error;
        return $result;
    }

    /**
     * Lớp thứ hai trước handler: yêu cầu bằng token chỉ chạy route trong ROUTES, và mã máy trong thân (deviceId) phải là máy của token.
     * @param mixed $response
     * @param WP_REST_Request $request
     */
    public static function route_gate($response, $handler, $request)
    {
        if (self::$auth === null || is_wp_error($response) || !$request instanceof WP_REST_Request) return $response;
        $route = (string) $request->get_route();
        if (!self::route_allowed($request->get_method(), $route)) {
            return new WP_Error('POS_DEVICE_ROUTE_FORBIDDEN', 'Token máy tính không dùng được cho chức năng này.', ['status' => 403]);
        }
        $body = json_decode((string) $request->get_body(), true);
        if (is_array($body) && isset($body['deviceId']) && (string) $body['deviceId'] !== (string) self::$auth['device']['device_id']) {
            return new WP_Error('POS_DEVICE_MISMATCH', 'Mã máy trong yêu cầu không phải máy của token.', ['status' => 403]);
        }
        return $response;
    }

    /* ------------------------------------------------------------------ REST */

    public static function routes()
    {
        register_rest_route(self::NS, '/desktop/pair', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'rest_pair'],
            // Công khai: người gọi chưa có tài khoản trên máy mới. Chặn bằng mã một lần + hạn 10 phút + giới hạn lần sai theo IP.
            'permission_callback' => '__return_true',
        ]);
    }

    private static function res($data, $status = 200)
    {
        $r = new WP_REST_Response(['ok' => true, 'data' => $data], $status);
        $r->header('Cache-Control', 'no-store');
        return $r;
    }

    /** @param WP_REST_Request $req */
    public static function rest_pair($req)
    {
        $b = json_decode((string) $req->get_body(), true);
        $b = is_array($b) ? $b : [];
        $r = self::pair(isset($b['code']) ? (string) $b['code'] : '', isset($b['deviceId']) ? (string) $b['deviceId'] : '', isset($b['deviceName']) ? (string) $b['deviceName'] : '');
        return is_wp_error($r) ? $r : self::res($r, 201);
    }

    /* ------------------------------------------------------------------ màn quản trị */

    public static function admin_menu()
    {
        add_submenu_page('bizgpt-tmd-pos', 'Máy tính bán hàng', 'Máy tính bán hàng', 'manage_options', self::PAGE, [__CLASS__, 'render_page']);
    }

    /** Tài khoản của shop có thể đứng tên máy (thành viên site, tối đa 500). */
    private static function cashier_choices()
    {
        $out = [];
        foreach (get_users(['blog_id' => get_current_blog_id(), 'number' => 500, 'orderby' => 'display_name', 'fields' => ['ID', 'display_name', 'user_login']]) as $u) {
            $out[(int) $u->ID] = $u->display_name . ' (' . $u->user_login . ')';
        }
        return $out;
    }

    public static function render_page()
    {
        if (!self::can_manage()) wp_die('Chỉ quản trị cửa hàng.', 403);
        $issued = null;
        $error = '';
        if (isset($_POST['tgs_pos_device_issue'])) {
            check_admin_referer(self::ACTION_ISSUE);
            $r = self::issue_code(isset($_POST['cashier']) ? (int) $_POST['cashier'] : 0, isset($_POST['label']) ? (string) wp_unslash($_POST['label']) : '');
            if (is_wp_error($r)) $error = $r->get_error_message();
            else $issued = $r;
        }
        $msg = isset($_GET['tgs_msg']) ? sanitize_key((string) $_GET['tgs_msg']) : '';
        $users = self::cashier_choices();
        $names = static function ($id) use ($users) { return isset($users[(int) $id]) ? $users[(int) $id] : ('#' . (int) $id); };
        $local = static function ($gmt) { return $gmt ? get_date_from_gmt((string) $gmt, 'd/m/Y H:i') : '—'; };
        $status = ['pending' => 'Chờ ghép', 'active' => 'Đang dùng', 'revoked' => 'Đã thu hồi'];
        ?>
<div class="wrap">
  <h1>Máy tính bán hàng</h1>
  <p>Ghép app máy tính với cửa hàng này: cấp mã ghép, gõ mã vào app trong 10 phút. Máy bán bằng tài khoản thu ngân đã chọn, chỉ gọi được các chức năng bán hàng. Thu hồi thì máy không gửi được đơn nữa; đơn chưa gửi vẫn nằm ở máy.</p>
  <?php if (!self::enabled()) : ?><div class="notice notice-warning"><p>Ghép máy tính đang tắt trên hệ thống: không cấp được mã mới. Máy đã ghép vẫn gửi đơn.</p></div><?php endif; ?>
  <?php if ($error !== '') : ?><div class="notice notice-error"><p><?php echo esc_html($error); ?></p></div><?php endif; ?>
  <?php if ($msg === 'revoked') : ?><div class="notice notice-success"><p>Đã thu hồi.</p></div><?php endif; ?>
  <?php if ($issued) : ?>
  <div class="notice notice-success"><p>Mã ghép (chỉ hiện một lần, hết hạn lúc <?php echo esc_html($local(str_replace(['T', 'Z'], [' ', ''], $issued['expiresAt']))); ?>):</p>
    <p style="font-size:28px;font-family:monospace;letter-spacing:3px"><strong><?php echo esc_html($issued['code']); ?></strong></p>
    <p>Địa chỉ cửa hàng để gõ vào app: <code><?php echo esc_html(home_url('/')); ?></code></p></div>
  <?php endif; ?>
  <h2>Cấp mã ghép</h2>
  <form method="post">
    <?php wp_nonce_field(self::ACTION_ISSUE); ?>
    <table class="form-table"><tr><th><label for="tgs-cashier">Tài khoản thu ngân</label></th><td><select id="tgs-cashier" name="cashier">
      <?php foreach ($users as $id => $label) : ?><option value="<?php echo (int) $id; ?>"><?php echo esc_html($label); ?></option><?php endforeach; ?>
    </select></td></tr>
    <tr><th><label for="tgs-label">Tên máy</label></th><td><input id="tgs-label" name="label" type="text" maxlength="100" placeholder="Quầy 1"></td></tr></table>
    <p><button class="button button-primary" name="tgs_pos_device_issue" value="1" <?php disabled(!self::enabled()); ?>>Cấp mã ghép</button></p>
  </form>
  <h2>Máy đã ghép</h2>
  <table class="widefat striped"><thead><tr><th>Tên máy</th><th>Mã máy</th><th>Thu ngân</th><th>Trạng thái</th><th>Ghép lúc</th><th>Gọi lần cuối</th><th></th></tr></thead><tbody>
  <?php foreach (self::devices() as $d) : ?>
    <tr>
      <td><?php echo esc_html($d['label'] !== '' ? $d['label'] : $d['device_name']); ?></td>
      <td><code><?php echo esc_html($d['device_id'] !== '' ? $d['device_id'] : '—'); ?></code></td>
      <td><?php echo esc_html($names($d['user_id'])); ?></td>
      <td><?php echo esc_html(isset($status[$d['status']]) ? $status[$d['status']] : $d['status']); ?><?php if ($d['status'] === 'pending') echo ' (hết hạn ' . esc_html($local($d['pair_expires'])) . ')'; ?></td>
      <td><?php echo esc_html($local($d['paired_at'])); ?><?php if ($d['paired_ip'] !== '') echo ' · ' . esc_html($d['paired_ip']); ?></td>
      <td><?php echo esc_html($local($d['last_seen_at'])); ?></td>
      <td><?php if (in_array($d['status'], ['pending', 'active'], true)) : ?>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" onsubmit="return confirm('Thu hồi máy này?')">
          <?php wp_nonce_field(self::ACTION_REVOKE . '_' . (int) $d['id']); ?>
          <input type="hidden" name="action" value="<?php echo esc_attr(self::ACTION_REVOKE); ?>"><input type="hidden" name="id" value="<?php echo (int) $d['id']; ?>">
          <button class="button">Thu hồi</button></form>
      <?php endif; ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody></table>
</div>
        <?php
    }

    public static function handle_revoke()
    {
        $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
        check_admin_referer(self::ACTION_REVOKE . '_' . $id);
        $r = self::revoke($id);
        if (is_wp_error($r)) wp_die(esc_html($r->get_error_message()), 403);
        wp_safe_redirect(add_query_arg(['page' => self::PAGE, 'tgs_msg' => 'revoked'], admin_url('admin.php')));
        exit;
    }
}
TGS_POS_Device_Token::init();
