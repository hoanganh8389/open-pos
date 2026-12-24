<?php
// [2026-12-24 Võ Hoàng] G5 — quyền giảm tay / quà tay theo VAI TRÒ WP cho shop nguồn `local` (chốt anh Hoàng 24/12 ý 3) (đóng góp)
/**
 * QUYỀN GIẢM TAY / QUÀ TAY Ở SHOP NGUỒN `local`.
 *
 * Kế toán (bizcity-open-ketoan modules/pos, phiếu NT-BH-087, chốt 04/12) có MỘT quyền chung "được tặng quà / giảm ngoài chương trình
 * khuyến mại": danh sách nhân viên máy bán chọn ở BH18 thẻ Kiểm soát (mod_pos.manual_promo_staff, sửa bằng pos:manual-promo-grant) hoặc
 * cài đặt "mọi người" (featureManualPromoAll); máy bán biết qua bootstrap `manualPromo`; máy chủ kiểm lại (POS_MANUAL_DISCOUNT).
 * Shop `local` ghi gốc đơn ở WP, lúc kế toán sập không hỏi được danh sách đó → WP giữ quyền CÙNG NGHĨA, gán theo VAI TRÒ:
 *
 *  - Một quyền `manualPromo` cho cả giảm tay lẫn quà tay (như kế toán). Không trần tiền; mỗi dòng bắt lý do gõ tự do 1–200 ký tự; hạ quà
 *    chương trình dưới mức bắt lý do, KHÔNG cần quyền (luật ở TGS_POS_Order_Rules / pos-core orderRules, giỏ mẫu TS == PHP).
 *  - Danh sách vai trò được quyền: tuỳ chọn MẠNG tgs_pos_local_manual_roles, chỉ quản trị mạng (manage_network_options) đổi ở màn mạng
 *    "POS React" (settings.php?page=tgs-pos-engine) — cùng màn với công tắc nguồn ghi đơn. Mỗi lần đổi ghi nhật ký (người, lúc, cũ → mới).
 *    Mặc định RỖNG (không ai): không shop nào tự có quyền mới.
 *  - Có quyền = vai trò của người dùng Ở SHOP ĐANG BÁN thuộc danh sách, HOẶC cài đặt "mọi người" kéo từ kế toán (bảng G4b, manualPromoAll).
 *    Quản trị mạng không tự có quyền (như kế toán: phải được chọn). Bộ lọc tgs_pos_local_allow_manual (người, kết quả) vẫn chạy cuối.
 *  - Máy bán: bootstrap `manualPromo` của shop local = đúng quyền này (ô CK / nút quà tay hiện theo). WP ghi đơn: allowManual = đúng quyền này.
 *  - Hạch toán: dòng quà tay / giảm tay đi như khuyến mại (quà 0đ, giảm trừ thẳng vào dòng), ghi chú dòng "Quà ngoài CTKM: <lý do>" /
 *    "Giảm tay: <lý do>" như kế toán lineNote; kế toán nhận đơn qua hộp thư đi và tự hạch toán mã lý do riêng / kho quà KKM.
 *
 * P-0: chỉ đọc tuỳ chọn mạng + vai trò WP; không gọi kế toán / cầu nối / tsm.
 */

if (!defined('ABSPATH')) {
    exit;
}

final class TGS_POS_Local_Manual
{
    const OPTION = 'tgs_pos_local_manual_roles';
    const LOG = 'tgs_pos_local_manual_roles_log';
    const LOG_KEEP = 100;
    const ACTION = 'tgs_pos_local_manual_roles_save';
    const CAP = 'manage_network_options';

    public static function init()
    {
        add_action('admin_post_' . self::ACTION, [__CLASS__, 'handle_save']); // chỉ quản trị mạng, không nopriv
    }

    /** Vai trò được giảm tay / quà tay (slug đã lọc). */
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
            return new WP_Error('tgs_pos_manual_roles_forbidden', 'Chỉ quản trị mạng được đổi quyền giảm tay / quà tay.', ['status' => 403]);
        }
        $known = self::known_roles();
        $clean = [];
        foreach ($roles as $r) {
            $r = sanitize_key((string) $r);
            if ($r === '') continue;
            if (!isset($known[$r])) return new WP_Error('tgs_pos_manual_roles_invalid', 'Vai trò không có trên mạng: ' . $r, ['status' => 422]);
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
            error_log(sprintf('[tgs_pos_local_manual_roles] %s → %s (user %d)', implode(',', $prev) ?: '-', implode(',', $clean) ?: '-', $user_id));
            do_action('tgs_pos_local_manual_roles_changed', $prev, $clean, $user_id);
        }
        return ['roles' => $clean, 'previous' => $prev];
    }

    /** Câu báo cho người đọc theo mã lỗi lưu (màn mạng). */
    public static function error_text($code)
    {
        $m = [
            'tgs_pos_manual_roles_forbidden' => 'Chỉ quản trị mạng được đổi quyền giảm tay / quà tay.',
            'tgs_pos_manual_roles_invalid' => 'Không lưu được quyền giảm tay / quà tay: có vai trò không còn trên mạng — tải lại trang rồi chọn lại.',
        ];
        return $m[(string) $code] ?? 'Không lưu được quyền giảm tay / quà tay.';
    }

    public static function log()
    {
        $log = get_site_option(self::LOG, []);
        return is_array($log) ? $log : [];
    }

    /**
     * Người dùng có quyền giảm tay / quà tay ở shop đang mở (blog hiện tại).
     * @param bool $all_from_ketoan cài đặt "mọi người" kéo từ kế toán (bootstrap manualPromo của bảng G4b)
     */
    public static function allowed($user_id, $all_from_ketoan = false)
    {
        $user_id = (int) $user_id;
        $ok = false;
        if ($user_id > 0) {
            if ($all_from_ketoan) {
                $ok = true;
            } else {
                $u = get_userdata($user_id);
                $mine = $u ? (array) (new WP_User($user_id, '', get_current_blog_id()))->roles : [];
                $ok = (bool) array_intersect(array_map('strval', $mine), self::roles());
            }
        }
        return (bool) apply_filters('tgs_pos_local_allow_manual', $ok, $user_id);
    }

    /* ------------------------------------------------------------------ */
    /* Màn mạng "POS React"                                                */
    /* ------------------------------------------------------------------ */

    /** Mục chọn vai trò trên màn mạng POS React (gọi từ TGS_POS_React_Shell::render_network). */
    public static function render_network_section()
    {
        if (!self::can_change()) return;
        $sel = array_flip(self::roles());
        $known = self::known_roles();
        $log = array_slice(self::log(), 0, 5);
        ?>
<h2 id="tgs-pos-manual-roles">Giảm tay / quà tay ở cửa hàng bán độc lập (nguồn Website)</h2>
<p>[24/12/2026] Cửa hàng ở nguồn <b>Website (local)</b>: chỉ người có vai trò được chọn dưới đây (ở đúng cửa hàng đang bán) mới gõ được
   CK(%) / CK(VNĐ) và tặng quà ngoài chương trình khuyến mại. Không trần tiền; mỗi dòng bắt lý do (tối đa 200 ký tự); hạ quà chương trình
   bắt lý do, không cần quyền. Cài đặt "mọi người được giảm tay" của kế toán (BH17) vẫn được tính. Cửa hàng nguồn Kế toán theo danh sách
   nhân viên ở BH18 thẻ Kiểm soát như cũ.</p>
<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
    <input type="hidden" name="action" value="<?php echo esc_attr(self::ACTION); ?>">
    <?php wp_nonce_field(self::ACTION); ?>
    <fieldset>
    <?php foreach ($known as $slug => $name) : ?>
        <label style="display:inline-block;margin:0 16px 6px 0"><input type="checkbox" name="roles[]" value="<?php echo esc_attr($slug); ?>" <?php checked(isset($sel[$slug])); ?>> <?php echo esc_html($name); ?> <code><?php echo esc_html($slug); ?></code></label>
    <?php endforeach; ?>
    </fieldset>
    <button type="submit" class="button button-primary">Lưu quyền giảm tay / quà tay</button>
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

    /** admin-post: quản trị mạng lưu danh sách vai trò. */
    public static function handle_save()
    {
        if (!is_user_logged_in() || !self::can_change()) {
            wp_die('Chỉ quản trị mạng được đổi quyền giảm tay / quà tay.', 403);
        }
        check_admin_referer(self::ACTION);
        $roles = isset($_POST['roles']) && is_array($_POST['roles']) ? array_map('sanitize_key', wp_unslash($_POST['roles'])) : [];
        $r = self::set_roles($roles);
        $args = is_wp_error($r) ? ['tgs_manual_error' => $r->get_error_code()] : ['tgs_saved' => '1'];
        wp_safe_redirect(add_query_arg($args, network_admin_url('settings.php?page=tgs-pos-engine')) . '#tgs-pos-manual-roles');
        exit;
    }
}

TGS_POS_Local_Manual::init();
