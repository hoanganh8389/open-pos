<?php
// [2026-12-23 10:58 PM Võ Hoàng] NGHIEM-THU — chốt 23/12 mục 7: đổi mật khẩu ngay trên POS (hộp thoại 3 ô), không sang hồ sơ WP (đóng góp)
/**
 * Đổi mật khẩu của người đang đăng nhập, gọi từ hộp thoại "Đổi mật khẩu" trong menu tài khoản POS React.
 *
 *   POST /wp-json/tgs-pos/v1/me/password  { current, next } → { ok: true, message }
 *
 * Luật (chốt 7b-A, kiểm cả ở máy bán lẫn ở đây): mật khẩu mới ≥ 8 ký tự, khác mật khẩu hiện tại. Mật khẩu hiện tại sai → 400
 * `wrong_password`. Sai quá 5 lần / 15 phút / người dùng → 429 (chặn dò mật khẩu). Lỗi theo ô: data.details.field = current | next.
 *
 * Phiên (chốt 7a-A): máy đang đổi vẫn đăng nhập, các phiên khác của người dùng bị đăng xuất. Theo mã WP core:
 *   - cookie đăng nhập ký kèm 4 ký tự của user_pass (wp_validate_auth_cookie / wp_generate_auth_cookie: $pass_frag) → đổi mật khẩu
 *     thì MỌI cookie cũ (kể cả máy này) hết hiệu lực;
 *   - wp_set_password() chỉ ghi hash + clean_user_cache(), không tự xoá session token;
 *   → lấy token phiên hiện tại (wp_get_session_token) TRƯỚC khi đổi, đổi xong destroy_others(token) (giữ đúng phiên này, xoá phiên
 *     khác), rồi wp_set_auth_cookie(id, remember, '', token) cấp lại cookie cùng token (ký theo mật khẩu mới). Giữ token cũ nên nonce
 *     wp_rest máy bán đang cầm (wp_create_nonce băm theo token) vẫn dùng được.
 * Multisite: một mật khẩu dùng chung cho mọi site; đếm lần sai bằng site transient (theo người dùng, không theo shop).
 * Không ghi mật khẩu vào log / phản hồi (R-LOG-4).
 */

if (!defined('ABSPATH')) {
    exit;
}

final class TGS_POS_Password_Gateway
{
    const NS = 'tgs-pos/v1';
    const MIN_LENGTH = 8;
    const MAX_FAILS = 5;
    const FAIL_WINDOW = 900; // 15 phút

    public static function init()
    {
        add_action('rest_api_init', [__CLASS__, 'routes']);
    }

    public static function routes()
    {
        register_rest_route(self::NS, '/me/password', [
            ['methods' => 'POST', 'callback' => [__CLASS__, 'change'], 'permission_callback' => [__CLASS__, 'can_use']],
        ]);
    }

    public static function can_use()
    {
        if (!is_user_logged_in()) return new WP_Error('rest_forbidden', 'Chưa đăng nhập.', ['status' => 401]);
        // [2026-12-31 Võ Hoàng] Gộp main→dev: lớp thứ hai cùng luật cổng chung TGS_POS_Rest_Guard (đã chặn trước ở rest_request_before_callbacks) — SEC-01/02/03/07
        if (class_exists('TGS_POS_Rest_Guard') && ($denied = TGS_POS_Rest_Guard::site_denied())) return $denied;
        return true;
    }

    /**
     * Luật mật khẩu mới (hàm thuần — test tests/test-password-rules.php).
     * @return array{code:string,message:string,field:string}|null  null = hợp lệ.
     */
    public static function validate_next($current, $next)
    {
        $current = (string) $current;
        $next = (string) $next;
        if ($current === '') return ['code' => 'missing_current', 'message' => 'Nhập mật khẩu hiện tại', 'field' => 'current'];
        $len = function_exists('mb_strlen') ? mb_strlen($next, 'UTF-8') : (int) preg_match_all('/./us', $next); // đếm ký tự, không đếm byte
        if ($len < self::MIN_LENGTH) {
            return ['code' => 'password_too_short', 'message' => 'Mật khẩu mới cần ít nhất ' . self::MIN_LENGTH . ' ký tự', 'field' => 'next'];
        }
        if (hash_equals($current, $next)) {
            return ['code' => 'password_same', 'message' => 'Mật khẩu mới phải khác mật khẩu hiện tại', 'field' => 'next'];
        }
        return null;
    }

    private static function fail_key($user_id)
    {
        return 'tgs_pos_pw_fail_' . (int) $user_id;
    }

    private static function err($code, $message, $status, $field = '')
    {
        return new WP_Error($code, $message, ['status' => $status, 'details' => $field !== '' ? ['field' => $field] : (object) []]);
    }

    /** @param WP_REST_Request $r */
    public static function change($r)
    {
        $user = wp_get_current_user();
        $uid = (int) $user->ID;
        $current = (string) $r->get_param('current');
        $next = (string) $r->get_param('next');

        $key = self::fail_key($uid);
        $fails = (int) get_site_transient($key);
        if ($fails >= self::MAX_FAILS) {
            return self::err('too_many_attempts', 'Nhập sai quá nhiều lần. Thử lại sau 15 phút.', 429);
        }

        $bad = self::validate_next($current, $next);
        if ($bad && $bad['field'] === 'current') return self::err($bad['code'], $bad['message'], 422, 'current');

        if (!wp_check_password($current, $user->user_pass, $uid)) {
            $fails++;
            set_site_transient($key, $fails, self::FAIL_WINDOW);
            if ($fails >= self::MAX_FAILS) {
                return self::err('too_many_attempts', 'Nhập sai quá nhiều lần. Thử lại sau 15 phút.', 429);
            }
            return self::err('wrong_password', 'Mật khẩu hiện tại không đúng', 400, 'current');
        }
        if ($bad) return self::err($bad['code'], $bad['message'], 422, 'next');

        // Token + hạn của phiên hiện tại — phải đọc trước khi đổi (sau khi đổi cookie cũ không còn hợp lệ).
        $token = wp_get_session_token();
        $cookie = wp_parse_auth_cookie('', 'logged_in');
        $remember = is_array($cookie) && !empty($cookie['expiration']) && ((int) $cookie['expiration'] - time()) > 2 * DAY_IN_SECONDS;

        wp_set_password($next, $uid);
        delete_site_transient($key);

        $sessions = WP_Session_Tokens::get_instance($uid);
        if ($token !== '') {
            $sessions->destroy_others($token); // phiên này còn trong kho → xoá phiên khác; không thấy → xoá hết (an toàn)
        } else {
            $sessions->destroy_all();
        }
        // Cấp lại cookie cùng token, ký theo mật khẩu mới. Không có token (đăng nhập không qua cookie) → tạo phiên mới.
        wp_set_auth_cookie($uid, $remember, '', $token);
        wp_set_current_user($uid);

        return rest_ensure_response([
            'ok' => true,
            'message' => 'Đã đổi mật khẩu. Các máy khác đang đăng nhập tài khoản này đã bị đăng xuất.',
        ]);
    }
}

if (function_exists('add_action')) {
    TGS_POS_Password_Gateway::init();
}
