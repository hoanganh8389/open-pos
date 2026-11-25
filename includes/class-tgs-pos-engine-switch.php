<?php
/**
 * Admin CỦA SHOP chuyển máy bán React ↔ POS cũ (open-pos-backend PHASE-002 S002-14, tình huống K-B / K-C).
 *
 * Kế toán (open-ketoan) tắt trước khi mở ca thì POS React không đăng nhập được (vé SSO đổi ở kế toán). Trước đây chỉ quản
 * trị mạng đổi được cờ `tgs_pos_engine`; nay admin của shop tự đổi ở POS → Máy bán, bán tiếp ngay bằng POS cũ.
 *
 * - Chỉ đổi cờ có sẵn `tgs_pos_engine` (TGS_POS_React_Shell::OPTION). KHÔNG sửa đường bán / sổ / checkout (I-0).
 * - Mọi lần đổi cờ — ở màn này, ở Quản trị mạng → POS React, hay bằng WP-CLI — đều ghi nhật ký theo shop
 *   (option `tgs_pos_engine_log`, 50 lần gần nhất): lúc nào, ai, từ đâu, từ gì sang gì, lý do.
 * - Quyền: `manage_options` của shop (lọc được bằng `tgs_pos_engine_switch_cap`).
 */
// [2026-11-21 10:00 PM Johnny Chu - Chu Hoàng Anh] S002-14 — admin của shop đổi tgs_pos_engine react ↔ legacy, có nhật ký; không sửa checkout (I-0).

if (!defined('ABSPATH')) {
    exit;
}

final class TGS_POS_Engine_Switch
{
    const OPTION = 'tgs_pos_engine';
    const LOG_OPTION = 'tgs_pos_engine_log';
    const LOG_KEEP = 50;
    const PAGE = 'tgs-pos-engine-site';
    const ACTION = 'tgs_pos_engine_site';

    /** Lý do / nguồn của lần đổi đang lưu ở màn này (để móc nhật ký ghi kèm). */
    private static $reason = '';
    private static $source = '';

    public static function init()
    {
        add_action('admin_menu', [__CLASS__, 'menu'], 20);
        add_action('admin_post_' . self::ACTION, [__CLASS__, 'save']);
        add_action('update_option_' . self::OPTION, [__CLASS__, 'on_update'], 10, 2);
        add_action('add_option_' . self::OPTION, [__CLASS__, 'on_add'], 10, 2);
    }

    public static function cap()
    {
        return (string) apply_filters('tgs_pos_engine_switch_cap', 'manage_options');
    }

    public static function engine($blog_id = null)
    {
        if (class_exists('TGS_POS_React_Shell')) {
            return TGS_POS_React_Shell::engine($blog_id); // cờ của shop, chưa đặt thì theo mặc định (React khi kế toán đã nối)
        }
        $v = $blog_id ? TGS_POS_Site::opt((int) $blog_id, self::OPTION, 'legacy') : get_option(self::OPTION, 'legacy');
        return $v === 'react' ? 'react' : 'legacy';
    }

    /** @return array<int, array{t:string, user:string, from:string, to:string, source:string, reason:string}> mới nhất trước */
    public static function log($blog_id = null)
    {
        $v = $blog_id ? TGS_POS_Site::opt((int) $blog_id, self::LOG_OPTION, []) : get_option(self::LOG_OPTION, []);
        return is_array($v) ? $v : [];
    }

    /* ---------------- nhật ký: bắt mọi lần đổi cờ ---------------- */

    public static function on_update($old, $new)
    {
        self::record((string) $old, (string) $new);
    }

    public static function on_add($option, $value)
    {
        // Chưa có cờ thì shop đang chạy theo mặc định (React khi kế toán đã nối, không thì POS cũ).
        $from = class_exists('TGS_POS_React_Shell') ? TGS_POS_React_Shell::default_engine() : 'legacy';
        self::record($from, (string) $value);
    }

    private static function record($from, $to)
    {
        $from = $from === 'react' ? 'react' : 'legacy';
        $to = $to === 'react' ? 'react' : 'legacy';
        if ($from === $to) {
            return;
        }
        $u = wp_get_current_user();
        $source = self::$source !== '' ? self::$source
            : ((defined('WP_CLI') && WP_CLI) ? 'cli' : (is_network_admin() ? 'network' : 'other'));
        $entry = [
            't'      => current_time('mysql'),
            'user'   => ($u && $u->exists()) ? (string) $u->user_login : '',
            'from'   => $from,
            'to'     => $to,
            'source' => $source,
            'reason' => self::$reason,
        ];
        // Chạy trong ngữ cảnh blog có cờ (Quản trị mạng đổi bằng update_blog_option → switch_to_blog), nên option thường là đúng shop.
        $log = self::log();
        array_unshift($log, $entry);
        update_option(self::LOG_OPTION, array_slice($log, 0, self::LOG_KEEP), false);
    }

    /* ---------------- màn quản trị của shop ---------------- */

    public static function menu()
    {
        add_submenu_page('bizgpt-tmd-pos', 'Máy bán: React / POS cũ', 'Máy bán', self::cap(), self::PAGE, [__CLASS__, 'render']);
    }

    public static function save()
    {
        check_admin_referer(self::ACTION);
        if (!current_user_can(self::cap())) {
            wp_die('Không có quyền đổi máy bán của shop này.');
        }
        $want = (($_POST['engine'] ?? '') === 'react') ? 'react' : 'legacy';
        self::$reason = sanitize_text_field(wp_unslash((string) ($_POST['reason'] ?? '')));
        self::$source = 'site';
        $changed = self::engine() !== $want;
        if ($changed) {
            update_option(self::OPTION, $want);
        }
        self::$reason = '';
        self::$source = '';
        wp_safe_redirect(add_query_arg(['page' => self::PAGE, 'saved' => $changed ? $want : 'same'], admin_url('admin.php')));
        exit;
    }

    /** Kế toán của shop có khoá riêng không (POS React cần kế toán để đăng nhập). null = không có cầu nối kế toán. */
    private static function accounting_ready()
    {
        if (!class_exists('TGS_Acc_Api_Client') || !method_exists('TGS_Acc_Api_Client', 'for_blog')) {
            return null;
        }
        return TGS_Acc_Api_Client::for_blog(get_current_blog_id())->ready();
    }

    public static function render()
    {
        if (!current_user_can(self::cap())) {
            wp_die('Không có quyền.');
        }
        $cur = self::engine();
        $acc = self::accounting_ready();
        $paused = class_exists('TGS_Acc_Events') && method_exists('TGS_Acc_Events', 'paused') && TGS_Acc_Events::paused(get_current_blog_id());
        $saved = isset($_GET['saved']) ? sanitize_key((string) $_GET['saved']) : '';
        $label = ['react' => 'POS React (mới)', 'legacy' => 'POS cũ'];
        $src = ['site' => 'màn Máy bán của shop', 'network' => 'Quản trị mạng', 'cli' => 'WP-CLI', 'other' => 'khác'];
        ?>
<div class="wrap">
    <h1>Máy bán của shop</h1>
    <?php if ($saved === 'same') : ?>
        <div class="notice notice-info is-dismissible"><p>Không đổi — shop đang dùng <?php echo esc_html($label[$cur]); ?>.</p></div>
    <?php elseif ($saved !== '') : ?>
        <div class="notice notice-success is-dismissible"><p>Đã chuyển sang <strong><?php echo esc_html($label[$cur]); ?></strong>. Máy bán đang mở <code>/pos/</code> cần tải lại trang.</p></div>
    <?php endif; ?>
    <p>Đang dùng: <strong><?php echo esc_html($label[$cur]); ?></strong>.</p>
    <p>Kế toán không hoạt động hoặc đang dừng kết nối → chuyển sang <strong>POS cũ</strong> để bán tiếp. Đơn bán vẫn ghi vào sổ của shop
        như mọi khi; khi nối lại, đơn được gửi bù sang kế toán.</p>
    <?php if ($acc === false) : ?>
        <div class="notice notice-warning inline"><p>Shop chưa có khoá kết nối kế toán riêng — POS React sẽ không đăng nhập được.</p></div>
    <?php endif; ?>
    <?php if ($paused) : ?>
        <div class="notice notice-warning inline"><p>Kết nối kế toán của shop đang <strong>tạm dừng</strong> — POS React cần kế toán để đăng nhập; nên dùng POS cũ.</p></div>
    <?php endif; ?>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
        <input type="hidden" name="action" value="<?php echo esc_attr(self::ACTION); ?>">
        <?php wp_nonce_field(self::ACTION); ?>
        <table class="form-table" role="presentation">
            <tr><th scope="row">Máy bán</th><td>
                <label><input type="radio" name="engine" value="legacy" <?php checked($cur, 'legacy'); ?>> POS cũ</label><br>
                <label><input type="radio" name="engine" value="react" <?php checked($cur, 'react'); ?>> POS React (mới)</label>
            </td></tr>
            <tr><th scope="row"><label for="tgs-pos-engine-reason">Lý do</label></th><td>
                <input type="text" class="regular-text" id="tgs-pos-engine-reason" name="reason" maxlength="200" placeholder="ví dụ: kế toán bảo trì sáng nay">
            </td></tr>
        </table>
        <?php submit_button('Lưu'); ?>
    </form>
    <h2>Nhật ký đổi máy bán</h2>
    <?php $log = self::log(); if (!$log) : ?>
        <p>Chưa có lần đổi nào được ghi.</p>
    <?php else : ?>
        <table class="widefat striped" style="max-width:900px">
            <thead><tr><th>Lúc</th><th>Người đổi</th><th>Từ → sang</th><th>Ở đâu</th><th>Lý do</th></tr></thead>
            <tbody>
            <?php foreach ($log as $e) : ?>
                <tr>
                    <td><?php echo esc_html((string) ($e['t'] ?? '')); ?></td>
                    <td><?php echo esc_html((string) ($e['user'] ?? '')); ?></td>
                    <td><?php echo esc_html(($label[$e['from'] ?? ''] ?? '?') . ' → ' . ($label[$e['to'] ?? ''] ?? '?')); ?></td>
                    <td><?php echo esc_html($src[$e['source'] ?? ''] ?? (string) ($e['source'] ?? '')); ?></td>
                    <td><?php echo esc_html((string) ($e['reason'] ?? '')); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>
        <?php
    }
}

TGS_POS_Engine_Switch::init();
