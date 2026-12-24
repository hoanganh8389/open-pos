<?php
/**
 * CÔNG TẮC NGUỒN CHỨNG TỪ BÁN THEO SHOP (G2 — KE-HOACH-DOC-LAP-KE-TOAN §5 "Công tắc theo shop").
 *
 * Option của blog `tgs_pos_source_mode`:
 *   - `ketoan` (MẶC ĐỊNH, như hôm nay): kế toán là nơi ghi chứng từ bán; website giữ bản sao — sự kiện `pos.order.*` /
 *     `ledger-mirror` từ kế toán ghi đè / xoá mềm bản sao như trước G2.
 *   - `local`: POS (website) là nơi ghi gốc. Sự kiện kế toán nhắm chứng từ POS CHỈ cập nhật biên nhận
 *     (TGS_POS_Ketoan_Guard::receipt), không ghi đè số lượng / tiền / dòng, không xoá mềm; gửi khác nội dung → nhật ký + cảnh báo;
 *     chứng từ POS website chưa có → "chờ xem", không ghi.
 * Luật chống chéo nguồn (sự kiện POS không ghi lên phiếu kế toán lập và ngược lại) chạy ở CẢ HAI chế độ — quyết định của anh Hoàng
 * 23/12/2026; đường hợp lệ không bao giờ đụng nó (id phiếu kế toán và id đơn POS là hai dãy UUID khác nhau).
 * Shop `local`: kế toán không kích phát hành hoá đơn cho đơn POS (pos.einvoice.requested bị từ chối) — hoá đơn đơn POS phát hành từ POS.
 *
 * Ai đổi được: CHỈ quản trị mạng (chốt anh Hoàng 23/12/2026, đúng kế hoạch §… "chỉ quản trị mạng đổi"); một site: manage_options.
 * REST đòi nonce `wp_rest` (header X-WP-Nonce).
 * Mỗi lần đổi ghi nhật ký (site option, 100 dòng gần nhất): shop, cũ → mới, người, lúc.
 *
 *   GET  /wp-json/tgs-pos/v1/source-mode[?blog_id=]      { blogId, mode, canChange, default }
 *   POST /wp-json/tgs-pos/v1/source-mode  { blogId?, mode }
 *
 * P-0: lớp này chỉ nằm ở tgs_pos, không gọi tsm / cầu nối. Cầu nối (lớp trên) đọc thẳng option này để biết shop `local`.
 */
// [2026-12-23 Nguyễn Văn Thủy] G2 — công tắc nguồn chứng từ bán theo shop, mặc định ketoan (giữ hành vi cũ) (đóng góp)

if (!defined('ABSPATH')) {
    exit;
}

final class TGS_POS_Source_Mode
{
    const OPTION = 'tgs_pos_source_mode';
    const LOG = 'tgs_pos_source_mode_log';
    const LOG_KEEP = 100;
    const KETOAN = 'ketoan';
    const LOCAL = 'local';
    const MODES = [self::KETOAN, self::LOCAL];
    const DEFAULT_MODE = self::KETOAN;
    const NS = 'tgs-pos/v1';

    public static function init()
    {
        add_action('rest_api_init', [__CLASS__, 'routes']);
    }

    /** Chế độ của shop; giá trị lạ / chưa đặt → mặc định `ketoan`. */
    public static function get($blog_id = null)
    {
        $blog_id = $blog_id ? (int) $blog_id : (int) get_current_blog_id();
        $v = class_exists('TGS_POS_Site') ? TGS_POS_Site::opt($blog_id, self::OPTION, '') : get_option(self::OPTION, '');
        return in_array($v, self::MODES, true) ? $v : self::DEFAULT_MODE;
    }

    public static function is_local($blog_id = null)
    {
        return self::get($blog_id) === self::LOCAL;
    }

    /** CHỈ quản trị mạng (chốt 23/12/2026); quản trị shop không đổi được. Một site (không multisite): manage_options. */
    public static function can_change($blog_id, $user_id = null)
    {
        $user_id = $user_id === null ? (int) get_current_user_id() : (int) $user_id;
        $blog_id = (int) $blog_id;
        if ($user_id <= 0 || $blog_id <= 0) return false;
        if (is_multisite()) {
            return get_site($blog_id) && is_super_admin($user_id);
        }
        return user_can($user_id, 'manage_options');
    }

    /** @return array{blogId:int, mode:string, previous:string}|WP_Error */
    public static function set($blog_id, $mode, $user_id = null)
    {
        $blog_id = (int) $blog_id;
        $user_id = $user_id === null ? (int) get_current_user_id() : (int) $user_id;
        if (!in_array($mode, self::MODES, true)) {
            return new WP_Error('tgs_pos_source_mode_invalid', 'Chế độ chỉ nhận ketoan hoặc local', ['status' => 422]);
        }
        if (!self::can_change($blog_id, $user_id)) {
            return new WP_Error('tgs_pos_source_mode_forbidden', 'Chỉ quản trị mạng được đổi nguồn chứng từ', ['status' => 403]);
        }
        $prev = self::get($blog_id);
        // [2026-12-24 Võ Hoàng] G5 — chốt anh Hoàng 24/12 ý 5: chỉ đổi nguồn khi shop KHÔNG có ca đang mở (ca WP của shop local; ca kế toán
        // do cầu nối báo qua bộ lọc tgs_pos_source_mode_shift_open — không có cầu nối thì chỉ xét ca WP) (đóng góp)
        if ($prev !== $mode) {
            $open = class_exists('TGS_POS_Local_Shift') && TGS_POS_Local_Shift::has_open($blog_id);
            $open = (bool) apply_filters('tgs_pos_source_mode_shift_open', $open, $blog_id, $prev, $mode);
            if ($open) {
                return new WP_Error('tgs_pos_source_mode_shift_open', 'Cửa hàng đang có ca mở — chốt ca rồi mới đổi nguồn chứng từ.', ['status' => 409]);
            }
        }
        if (class_exists('TGS_POS_Site')) {
            TGS_POS_Site::set($blog_id, self::OPTION, $mode);
        } else {
            update_option(self::OPTION, $mode);
        }
        if ($prev !== $mode) {
            $log = get_site_option(self::LOG, []);
            $log = is_array($log) ? $log : [];
            array_unshift($log, ['blog' => $blog_id, 'from' => $prev, 'to' => $mode, 'user' => $user_id, 'at' => current_time('mysql')]);
            update_site_option(self::LOG, array_slice($log, 0, self::LOG_KEEP));
            error_log(sprintf('[tgs_pos_source_mode] shop %d: %s → %s (user %d)', $blog_id, $prev, $mode, $user_id));
            do_action('tgs_pos_source_mode_changed', $blog_id, $prev, $mode, $user_id);
        }
        return ['blogId' => $blog_id, 'mode' => $mode, 'previous' => $prev];
    }

    public static function log()
    {
        $log = get_site_option(self::LOG, []);
        return is_array($log) ? $log : [];
    }

    public static function routes()
    {
        register_rest_route(self::NS, '/source-mode', [
            ['methods' => 'GET', 'callback' => [__CLASS__, 'rest_get'], 'permission_callback' => [__CLASS__, 'rest_permission']],
            ['methods' => 'POST', 'callback' => [__CLASS__, 'rest_set'], 'permission_callback' => [__CLASS__, 'rest_permission']],
        ]);
    }

    private static function blog_of(WP_REST_Request $req)
    {
        $b = (int) $req->get_param('blogId') ?: (int) $req->get_param('blog_id');
        return $b > 0 ? $b : (int) get_current_blog_id();
    }

    /** Đăng nhập + nonce wp_rest (kiểm thẳng ở đây, không chỉ dựa vào lớp cookie của WP) + quyền đúng shop. */
    public static function rest_permission(WP_REST_Request $req)
    {
        if (!is_user_logged_in()) {
            return new WP_Error('rest_forbidden', 'Cần đăng nhập', ['status' => 401]);
        }
        $nonce = (string) $req->get_header('x_wp_nonce');
        if ($nonce === '' || !wp_verify_nonce($nonce, 'wp_rest')) {
            return new WP_Error('rest_cookie_invalid_nonce', 'Thiếu hoặc sai nonce', ['status' => 403]);
        }
        if (!self::can_change(self::blog_of($req))) {
            return new WP_Error('rest_forbidden', 'Chỉ quản trị mạng', ['status' => 403]);
        }
        return true;
    }

    public static function rest_get(WP_REST_Request $req)
    {
        $b = self::blog_of($req);
        return rest_ensure_response(['blogId' => $b, 'mode' => self::get($b), 'canChange' => self::can_change($b), 'default' => self::DEFAULT_MODE]);
    }

    public static function rest_set(WP_REST_Request $req)
    {
        $r = self::set(self::blog_of($req), (string) $req->get_param('mode'));
        return is_wp_error($r) ? $r : rest_ensure_response($r);
    }
}

TGS_POS_Source_Mode::init();
