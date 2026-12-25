<?php
// [2026-12-25 Võ Hoàng] G8 — người duyệt trả / đổi quá hạn hoặc khác shop ở shop nguồn `local`, theo VAI TRÒ WP (chốt anh Hoàng 25/12 ý 3) (đóng góp)
/**
 * NGƯỜI DUYỆT TRẢ / ĐỔI Ở SHOP NGUỒN `local`.
 *
 * Kế toán (modules/pos return-approval.ts, NT-BH-030 Q2 / NT-BH-070 H2): trả quá hạn hoặc trả / đổi ở shop bị công tắc chặn → máy bán gửi
 * yêu cầu; người có quyền pos:return-approve (mặc định kế toán trưởng, chủ đơn vị) — KHÔNG phải người gửi — duyệt / từ chối kèm lý do; lập
 * phiếu trả phải khớp đúng nội dung đã duyệt, một lần. Shop `local` lúc kế toán sập không hỏi được quyền đó → WP giữ quyền CÙNG NGHĨA, gán
 * theo VAI TRÒ:
 *
 *  - Danh sách vai trò được duyệt: tuỳ chọn MẠNG tgs_pos_local_return_approvers, chỉ quản trị mạng (manage_network_options) đổi ở màn mạng
 *    "POS React" (settings.php?page=tgs-pos-engine), cùng mẫu quyền giảm tay / quà tay (TGS_POS_Local_Manual). Mỗi lần đổi ghi nhật ký
 *    (người, lúc, cũ → mới). Mặc định RỖNG (không ai): không shop nào tự có quyền duyệt mới.
 *  - Được duyệt = vai trò của người dùng Ở SHOP CỦA YÊU CẦU thuộc danh sách. Quản trị mạng không tự có quyền. Người gửi không tự duyệt
 *    yêu cầu của mình (kiểm ở đường duyệt). Bộ lọc tgs_pos_local_return_approver (kết quả, người) chạy cuối.
 *
 * P-0: chỉ đọc tuỳ chọn mạng + vai trò WP; không gọi kế toán / cầu nối / tsm.
 */

if (!defined('ABSPATH')) {
    exit;
}

final class TGS_POS_Local_Return_Approvers
{
    const OPTION = 'tgs_pos_local_return_approvers';
    const LOG = 'tgs_pos_local_return_approvers_log';
    const LOG_KEEP = 100;
    const ACTION = 'tgs_pos_local_return_approvers_save';
    const CAP = 'manage_network_options';

    public static function init()
    {
        add_action('admin_post_' . self::ACTION, [__CLASS__, 'handle_save']); // chỉ quản trị mạng, không nopriv
    }

    /** Vai trò được duyệt trả / đổi (slug đã lọc). */
    public static function roles()
    {
        $v = get_site_option(self::OPTION, []);
        return is_array($v) ? array_values(array_unique(array_filter(array_map('sanitize_key', $v), 'strlen'))) : [];
    }

    /** Vai trò WP có trên mạng (slug → tên), để chọn. */
    public static function known_roles()
    {
        $out = [];
        if (function_exists('wp_roles')) {
            foreach (wp_roles()->get_names() as $slug => $name) $out[(string) $slug] = translate_user_role((string) $name);
        }
        return $out;
    }

    public static function can_change($user_id = null)
    {
        $user_id = $user_id === null ? (int) get_current_user_id() : (int) $user_id;
        if ($user_id <= 0) return false;
        return is_multisite() ? user_can($user_id, self::CAP) : user_can($user_id, 'manage_options');
    }

    /**
     * Lưu danh sách vai trò. Chỉ quản trị mạng; vai trò lạ → từ chối cả lượt. Nhật ký mạng (người, lúc, cũ → mới).
     * @return array{roles:string[], previous:string[]}|WP_Error
     */
    public static function set_roles(array $roles, $user_id = null)
    {
        $user_id = $user_id === null ? (int) get_current_user_id() : (int) $user_id;
        if (!self::can_change($user_id)) {
            return new WP_Error('tgs_pos_return_approvers_forbidden', 'Chỉ quản trị mạng được đổi người duyệt trả / đổi.', ['status' => 403]);
        }
        $known = self::known_roles();
        $clean = [];
        foreach ($roles as $r) {
            $r = sanitize_key((string) $r);
            if ($r === '') continue;
            if (!isset($known[$r])) return new WP_Error('tgs_pos_return_approvers_invalid', 'Vai trò không có trên mạng: ' . $r, ['status' => 422]);
            $clean[$r] = true;
        }
        $clean = array_keys($clean);
        sort($clean);
        $prev = self::roles();
        sort($prev);
        if ($clean !== $prev) {
            update_site_option(self::OPTION, $clean);
            $log = get_site_option(self::LOG, []);
            $log = is_array($log) ? $log : [];
            array_unshift($log, ['from' => $prev, 'to' => $clean, 'user' => $user_id, 'at' => current_time('mysql')]);
            update_site_option(self::LOG, array_slice($log, 0, self::LOG_KEEP));
            error_log(sprintf('[tgs_pos_local_return_approvers] %s → %s (user %d)', implode(',', $prev) ?: '-', implode(',', $clean) ?: '-', $user_id));
            do_action('tgs_pos_local_return_approvers_changed', $prev, $clean, $user_id);
        }
        return ['roles' => $clean, 'previous' => $prev];
    }

    /** Câu báo cho người đọc theo mã lỗi lưu (màn mạng). */
    public static function error_text($code)
    {
        $m = [
            'tgs_pos_return_approvers_forbidden' => 'Chỉ quản trị mạng được đổi người duyệt trả / đổi.',
            'tgs_pos_return_approvers_invalid' => 'Không lưu được người duyệt trả / đổi: có vai trò không còn trên mạng — tải lại trang rồi chọn lại.',
        ];
        return $m[(string) $code] ?? 'Không lưu được người duyệt trả / đổi.';
    }

    public static function log()
    {
        $log = get_site_option(self::LOG, []);
        return is_array($log) ? $log : [];
    }

    /**
     * Người dùng được duyệt trả / đổi ở shop $blog_id (mặc định blog hiện tại): vai trò ở shop đó thuộc danh sách.
     */
    public static function allowed($user_id, $blog_id = null)
    {
        $user_id = (int) $user_id;
        $blog_id = $blog_id === null ? (int) get_current_blog_id() : (int) $blog_id;
        $ok = false;
        if ($user_id > 0 && get_userdata($user_id)) {
            $mine = (array) (new WP_User($user_id, '', $blog_id))->roles;
            $ok = (bool) array_intersect(array_map('strval', $mine), self::roles());
        }
        return (bool) apply_filters('tgs_pos_local_return_approver', $ok, $user_id);
    }

    /* ------------------------------------------------------------------ */
    /* Màn mạng "POS React"                                                */
    /* ------------------------------------------------------------------ */

    /** Mục chọn vai trò duyệt trả / đổi trên màn mạng POS React (gọi từ TGS_POS_React_Shell::render_network). */
    public static function render_network_section()
    {
        if (!self::can_change()) return;
        $sel = array_flip(self::roles());
        $known = self::known_roles();
        $log = array_slice(self::log(), 0, 5);
        ?>
<h2 id="tgs-pos-return-approvers">Người duyệt trả / đổi ở cửa hàng bán độc lập (nguồn Website)</h2>
<p>[25/12/2026] Cửa hàng ở nguồn <b>Website (local)</b>: trả quá hạn, hoặc trả / đổi hàng của cửa hàng khác khi cửa hàng nhận bị công tắc
   chặn, cần yêu cầu được duyệt. Chỉ người có vai trò được chọn dưới đây (ở đúng cửa hàng của yêu cầu) mới duyệt / từ chối được; người gửi
   không tự duyệt yêu cầu của mình. Luật trả / đổi chép từ kế toán. Cửa hàng nguồn Kế toán duyệt ở kế toán như cũ.</p>
<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
    <input type="hidden" name="action" value="<?php echo esc_attr(self::ACTION); ?>">
    <?php wp_nonce_field(self::ACTION); ?>
    <fieldset>
    <?php foreach ($known as $slug => $name) : ?>
        <label style="display:inline-block;margin:0 16px 6px 0"><input type="checkbox" name="roles[]" value="<?php echo esc_attr($slug); ?>" <?php checked(isset($sel[$slug])); ?>> <?php echo esc_html($name); ?> <code><?php echo esc_html($slug); ?></code></label>
    <?php endforeach; ?>
    </fieldset>
    <button type="submit" class="button button-primary">Lưu người duyệt trả / đổi</button>
</form>
<?php if ($log) : ?>
<p>Lần đổi gần nhất:</p>
<ul>
    <?php foreach ($log as $l) : $who = get_userdata((int) ($l['user'] ?? 0)); ?>
    <li><?php echo esc_html(($l['at'] ?? '') . ' · ' . ($who ? $who->user_login : '#' . (int) ($l['user'] ?? 0)) . ' · ' . (implode(', ', (array) ($l['from'] ?? [])) ?: '(không ai)') . ' → ' . (implode(', ', (array) ($l['to'] ?? [])) ?: '(không ai)')); ?></li>
    <?php endforeach; ?>
</ul>
<?php endif; ?>
        <?php
    }

    /** admin-post: quản trị mạng lưu danh sách vai trò duyệt trả / đổi. */
    public static function handle_save()
    {
        if (!is_user_logged_in() || !self::can_change()) {
            wp_die('Chỉ quản trị mạng được đổi người duyệt trả / đổi.', 403);
        }
        check_admin_referer(self::ACTION);
        $roles = isset($_POST['roles']) && is_array($_POST['roles']) ? array_map('sanitize_key', wp_unslash($_POST['roles'])) : [];
        $r = self::set_roles($roles);
        $args = is_wp_error($r) ? ['tgs_return_approvers_error' => $r->get_error_code()] : ['tgs_saved' => '1'];
        wp_safe_redirect(add_query_arg($args, network_admin_url('settings.php?page=tgs-pos-engine')) . '#tgs-pos-return-approvers');
        exit;
    }
}

TGS_POS_Local_Return_Approvers::init();
