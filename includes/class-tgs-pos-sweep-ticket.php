<?php
/**
 * VÉ QUÉT BH10 CỦA TÀI KHOẢN KỸ THUẬT THEO SHOP (G6b — chốt anh Hoàng 24/12, phương án (1)).
 *
 * Cầu nối quét hằng đêm phiếu BH10 / BH11 do kế toán lập về sổ shop nguồn `local` (TGS_Acc_Pos_Local::bh10_sweep). Lệnh đọc cần quyền
 * `phieu-ban:read`. Khoá website không có quyền này và không được mở rộng; vé thu ngân cũng không mang quyền này. Vì vậy website ký một VÉ
 * RIÊNG cho việc quét:
 *   - quyền trên vé CỐ ĐỊNH đúng ['phieu-ban:read'] — không bộ lọc nào đổi được, không bao giờ có pos:sell / pos:report / quyền khác;
 *   - vé gắn `branch_code` của shop (TGS_POS_React_Shell::branch_code) → kế toán khoá phiên theo chi nhánh đó (SEC-08); shop chưa có mã chi
 *     nhánh → không có vé;
 *   - hạn 60 giây, mang nonce (kế toán tiêu vé một lần);
 *   - ký bằng khoá chung SSO (hằng TGS_POS_SSO_SECRET, hoặc khoá của cầu nối TGS_Acc_Config::sso_secret). KHÔNG lùi về wp_salt như vé
 *     thu ngân: không có khoá chung thì không có vé.
 *
 * TÀI KHOẢN KỸ THUẬT: không phải người dùng WordPress (không tạo user, không mật khẩu, không đăng nhập WP, không vào được màn bán vì không có
 * tài khoản WP nào để cấp quyền POS). Danh tính chỉ là `sub` = `biz:tgs-pos-sweep-b<blog>` (khuôn sub bizcity_identity@1) + email kỹ thuật
 * `tgs-pos-sweep+b<blog>@<tên miền mạng>`. Kế toán tạo người dùng vai viewer với mật khẩu ngẫu nhiên ở lần đổi vé đầu; quyền của phiên lấy
 * theo vé, không theo vai.
 *
 * QUẢN TRỊ MẠNG BẬT / TẮT theo shop (mặc định tắt — chưa bật thì không có vé, cầu nối bỏ qua quét):
 *   wp tgs-pos sweep-account enable|disable|status [--shop=<blog>]
 *   hoặc TGS_POS_Sweep_Ticket::enable($blog) / disable($blog) (chỉ quản trị mạng; một site: manage_options).
 * Lưu ở site option `tgs_pos_sweep_accounts` [blog => {sub, email, enabledAt, by}] + nhật ký 100 dòng `tgs_pos_sweep_accounts_log`.
 * Không ghi vé ra nhật ký.
 *
 * P-0: lớp này không bán, không đụng đường bán / sổ; tắt cầu nối thì không ai gọi. Lời gọi sang cầu nối (khoá chung, aud) có class_exists.
 *
 * @package tgs_pos
 */
// [2026-12-24 Nguyễn Văn Thủy] G6b — vé quét BH10 chỉ phieu-ban:read, gắn chi nhánh, của tài khoản kỹ thuật theo shop do quản trị mạng bật (đóng góp)

if (!defined('ABSPATH')) {
    exit;
}

final class TGS_POS_Sweep_Ticket
{
    const OPTION = 'tgs_pos_sweep_accounts';
    const LOG = 'tgs_pos_sweep_accounts_log';
    const LOG_KEEP = 100;
    /** Quyền duy nhất trên vé quét — hằng, không qua bộ lọc. */
    const PERMS = ['phieu-ban:read'];
    const TTL = 60;

    public static function init()
    {
        if (defined('WP_CLI') && WP_CLI && class_exists('WP_CLI')) {
            WP_CLI::add_command('tgs-pos sweep-account', [__CLASS__, 'cli']);
        }
    }

    /** Ai được bật / tắt: quản trị mạng (một site: manage_options). WP-CLI = người vận hành máy chủ. */
    public static function can_manage($user_id = null)
    {
        if (defined('WP_CLI') && WP_CLI) return true;
        $user_id = $user_id === null ? (int) get_current_user_id() : (int) $user_id;
        if ($user_id <= 0) return false;
        return is_multisite() ? is_super_admin($user_id) : user_can($user_id, 'manage_options');
    }

    private static function accounts()
    {
        $a = get_site_option(self::OPTION, []);
        return is_array($a) ? $a : [];
    }

    /** Danh tính kỹ thuật của shop (không phải người dùng WP). */
    public static function identity($blog_id)
    {
        $blog_id = (int) $blog_id;
        $host = strtolower((string) parse_url((string) network_site_url(), PHP_URL_HOST)) ?: 'localhost';
        $host = preg_replace('/[^a-z0-9.-]/', '', $host) ?: 'localhost';
        $name = class_exists('TGS_POS_Site') ? (string) TGS_POS_Site::name($blog_id) : '';
        return [
            'sub' => 'biz:tgs-pos-sweep-b' . $blog_id,
            'email' => 'tgs-pos-sweep+b' . $blog_id . '@' . $host,
            'login' => 'tgs-pos-sweep-b' . $blog_id,
            'name' => 'Quét BH10 · ' . ($name !== '' ? $name : 'shop ' . $blog_id),
        ];
    }

    public static function is_enabled($blog_id)
    {
        return isset(self::accounts()[(int) $blog_id]);
    }

    /** @return array|null tài khoản kỹ thuật đã bật của shop */
    public static function account($blog_id)
    {
        $a = self::accounts();
        return $a[(int) $blog_id] ?? null;
    }

    /** @return array|WP_Error */
    public static function enable($blog_id, $user_id = null)
    {
        $blog_id = (int) $blog_id;
        if (!self::can_manage($user_id)) return new WP_Error('tgs_pos_sweep_forbidden', 'Chỉ quản trị mạng được bật tài khoản quét BH10', ['status' => 403]);
        if ($blog_id <= 0 || (is_multisite() && !get_site($blog_id))) return new WP_Error('tgs_pos_sweep_no_blog', 'Không có shop #' . $blog_id, ['status' => 404]);
        $a = self::accounts();
        if (!isset($a[$blog_id])) {
            $id = self::identity($blog_id);
            $a[$blog_id] = ['sub' => $id['sub'], 'email' => $id['email'], 'enabledAt' => current_time('mysql'), 'by' => (int) ($user_id ?? get_current_user_id())];
            update_site_option(self::OPTION, $a);
            self::log($blog_id, 'enable', $user_id);
        }
        return $a[$blog_id];
    }

    /** @return true|WP_Error */
    public static function disable($blog_id, $user_id = null)
    {
        $blog_id = (int) $blog_id;
        if (!self::can_manage($user_id)) return new WP_Error('tgs_pos_sweep_forbidden', 'Chỉ quản trị mạng được tắt tài khoản quét BH10', ['status' => 403]);
        $a = self::accounts();
        if (isset($a[$blog_id])) {
            unset($a[$blog_id]);
            update_site_option(self::OPTION, $a);
            self::log($blog_id, 'disable', $user_id);
        }
        return true;
    }

    private static function log($blog_id, $action, $user_id)
    {
        $log = get_site_option(self::LOG, []);
        $log = is_array($log) ? $log : [];
        array_unshift($log, ['blog' => (int) $blog_id, 'action' => (string) $action, 'user' => (int) ($user_id ?? get_current_user_id()), 'at' => current_time('mysql')]);
        update_site_option(self::LOG, array_slice($log, 0, self::LOG_KEEP));
    }

    /** Khoá chung ký vé: hằng TGS_POS_SSO_SECRET → khoá SSO của cầu nối → '' (không lùi về wp_salt). */
    private static function secret()
    {
        if (defined('TGS_POS_SSO_SECRET') && (string) TGS_POS_SSO_SECRET !== '') return (string) TGS_POS_SSO_SECRET;
        if (class_exists('TGS_Acc_Config') && method_exists('TGS_Acc_Config', 'sso_secret')) return (string) TGS_Acc_Config::sso_secret();
        return '';
    }

    private static function b64url($s)
    {
        return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
    }

    /**
     * Vé quét BH10 của shop: quyền đúng ['phieu-ban:read'], gắn chi nhánh, hạn 60 giây, một lần.
     * null khi: shop chưa bật tài khoản quét, chưa có mã chi nhánh, chưa có khoá chung.
     */
    public static function ticket($blog_id)
    {
        $blog_id = (int) $blog_id;
        if ($blog_id <= 0 || !self::is_enabled($blog_id)) return null;
        $secret = self::secret();
        if ($secret === '') return null;
        $branch = class_exists('TGS_POS_React_Shell') && method_exists('TGS_POS_React_Shell', 'branch_code') ? trim((string) TGS_POS_React_Shell::branch_code($blog_id)) : '';
        if ($branch === '') return null;
        $tenant = class_exists('TGS_POS_React_Shell') && method_exists('TGS_POS_React_Shell', 'sso_tenant') ? (string) TGS_POS_React_Shell::sso_tenant($blog_id) : '';
        $aud = class_exists('TGS_Acc_Config') && method_exists('TGS_Acc_Config', 'sso_aud') ? (string) TGS_Acc_Config::sso_aud() : '';
        $id = self::identity($blog_id);
        $now = time();
        $claims = [
            'sub' => $id['sub'],
            'email' => $id['email'],
            'name' => $id['name'],
            'login' => $id['login'],
            'blog_id' => $blog_id,
            'branch_code' => $branch,
            'perms' => self::PERMS,
            'tenant' => $tenant !== '' ? $tenant : null,
            'iat' => $now,
            'exp' => $now + self::TTL,
            'nonce' => bin2hex(random_bytes(12)),
        ];
        if ($aud !== '') $claims['aud'] = $aud;
        $body = self::b64url((string) wp_json_encode($claims));
        return $body . '.' . self::b64url(hash_hmac('sha256', $body, $secret, true));
    }

    /**
     * Bật / tắt / xem tài khoản quét BH10 của shop.
     *
     * ## OPTIONS
     * <action>
     * : enable | disable | status
     * [--shop=<id>]
     * : Shop (bắt buộc với enable / disable).
     *
     * ## EXAMPLES
     *
     *     wp tgs-pos sweep-account enable --shop=12
     *     wp tgs-pos sweep-account status
     */
    public static function cli($args, $assoc)
    {
        $action = (string) ($args[0] ?? 'status');
        $blog = (int) ($assoc['shop'] ?? 0);
        if ($action === 'status') {
            $rows = [];
            foreach (self::accounts() as $b => $a) {
                $rows[] = ['shop' => (int) $b, 'sub' => (string) $a['sub'], 'enabledAt' => (string) $a['enabledAt'],
                    'branch' => class_exists('TGS_POS_React_Shell') ? (string) TGS_POS_React_Shell::branch_code((int) $b) : ''];
            }
            $rows ? WP_CLI\Utils\format_items('table', $rows, ['shop', 'sub', 'branch', 'enabledAt']) : WP_CLI::line('Chưa shop nào bật tài khoản quét BH10.');
            return;
        }
        if ($blog <= 0) WP_CLI::error('Cần --shop=<blog_id>');
        $r = $action === 'enable' ? self::enable($blog) : ($action === 'disable' ? self::disable($blog) : new WP_Error('x', 'Chỉ nhận enable | disable | status'));
        if (is_wp_error($r)) WP_CLI::error($r->get_error_message());
        WP_CLI::success($action === 'enable' ? 'Đã bật tài khoản quét BH10 cho shop #' . $blog . ' (' . $r['sub'] . ')' : 'Đã tắt tài khoản quét BH10 của shop #' . $blog);
    }
}

TGS_POS_Sweep_Ticket::init();
