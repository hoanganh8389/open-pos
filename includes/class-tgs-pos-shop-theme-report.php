<?php

/**
 * BÁO CÁO: SHOP NÀO ĐANG DÙNG GIAO DIỆN BÁN HÀNG NÀO.
 *
 * Trang chỉ ĐỌC trong wp-admin, dành cho người quản trị nhiều shop. Trả lời ba
 * câu: shop nào đã đổi, đổi sang cái gì, và shop nào chưa động vào.
 *
 * ── PHÂN BIỆT HAI KIỂU "MẶC ĐỊNH" ──────────────────────────────────────────
 *
 * Nhìn hành vi người dùng thì hai kiểu này khác hẳn nhau:
 *
 *   • CHƯA ĐỘNG VÀO  — không có dòng option nào. Shop chưa từng mở menu chọn.
 *   • CHỌN MẶC ĐỊNH  — có dòng option, giá trị 'mac_dinh'. Shop đã xem, thử,
 *                      rồi chủ động quay về.
 *
 * Gộp làm một thì mất đúng thứ đáng đọc nhất: bao nhiêu shop thử rồi bỏ.
 *
 * ── VÌ SAO ĐỌC THẲNG BẢNG OPTIONS ──────────────────────────────────────────
 *
 * switch_to_blog() cho mỗi shop sẽ nạp lại cả cache option của site đó — với
 * 70 shop là 70 lần dựng cache chỉ để đọc một dòng. Ở đây đọc thẳng hai dòng
 * cần thiết từ bảng options của từng site.
 *
 * @package tgs_pos
 */

defined('ABSPATH') || exit;

class TGS_POS_Shop_Theme_Report
{
    const MENU_SLUG = 'tgs-pos-shop-theme-report';

    public static function register()
    {
        add_action('admin_menu', [__CLASS__, 'add_menu']);
    }

    public static function add_menu()
    {
        // Đây là bức tranh toàn hệ thống, chỉ người quản trị nhiều shop mới cần
        if (!is_super_admin()) {
            return;
        }

        add_submenu_page(
            'bizgpt-tmd-pos',
            'Giao diện bán hàng các shop',
            'Giao diện các shop',
            'manage_options',
            self::MENU_SLUG,
            [__CLASS__, 'render']
        );
    }

    /**
     * Thu thập lựa chọn giao diện của mọi site.
     *
     * @return array Mỗi phần tử: blog_id, name, url, site_code, key, label, state
     *               state: 'chua_dong'  — chưa từng chọn
     *                      'mac_dinh'   — chủ động để mặc định
     *                      'da_doi'     — đang dùng một giao diện khác
     */
    public static function collect()
    {
        global $wpdb;

        $themes = TGS_POS_Shop_Theme::themes();
        $default = TGS_POS_Shop_Theme::DEFAULT_KEY;

        $sites = is_multisite()
            ? get_sites(['number' => 0, 'archived' => 0, 'deleted' => 0, 'spam' => 0])
            : [(object) ['blog_id' => get_current_blog_id()]];

        // Mã shop nằm ở bảng blogs — lấy một lượt thay vì hỏi từng site
        $site_codes = self::site_codes();

        $rows = [];

        foreach ($sites as $site) {
            $blog_id = (int) $site->blog_id;
            $prefix = $wpdb->get_blog_prefix($blog_id);

            $options = $wpdb->get_results($wpdb->prepare(
                "SELECT option_name, option_value FROM {$prefix}options
                  WHERE option_name IN (%s, %s, %s)",
                TGS_POS_Shop_Theme::OPTION,
                'blogname',
                'siteurl'
            ), OBJECT_K);

            $has_row = isset($options[TGS_POS_Shop_Theme::OPTION]);
            $key = $has_row
                ? sanitize_key((string) $options[TGS_POS_Shop_Theme::OPTION]->option_value)
                : $default;

            /*
             * Option chứa khoá đã bị gỡ khỏi danh mục thì thực tế đang chạy mặc định.
             *
             * Tính luôn hai bản màn chạm: shop nào còn sót 'dien_thoai' từ hồi
             * chúng vẫn chọn được thì máy quầy của họ nay đã chạy mặc định rồi —
             * báo cáo phải nói đúng cái đang hiện trên màn, không phải cái còn
             * nằm trong bảng.
             */
            $known = isset($themes[$key]) && !TGS_POS_Shop_Theme::is_auto_only($key);
            if (!$known) {
                $key = $default;
            }

            if (!$has_row) {
                $state = 'chua_dong';
            } elseif ($key === $default) {
                $state = 'mac_dinh';
            } else {
                $state = 'da_doi';
            }

            $rows[] = [
                'blog_id'   => $blog_id,
                'name'      => isset($options['blogname']) ? $options['blogname']->option_value : ('Site #' . $blog_id),
                'url'       => isset($options['siteurl']) ? $options['siteurl']->option_value : '',
                'site_code' => $site_codes[$blog_id] ?? '',
                'key'       => $key,
                'label'     => (string) ($themes[$key]['label'] ?? $key),
                'state'     => $state,
            ];
        }

        return $rows;
    }

    /** Mã shop theo blog_id, đọc từ wp_blogs.tgs_site_code. */
    private static function site_codes()
    {
        global $wpdb;

        if (!is_multisite()) {
            return [];
        }

        $table = $wpdb->base_prefix . 'blogs';
        $has_column = (bool) $wpdb->get_var("SHOW COLUMNS FROM {$table} LIKE 'tgs_site_code'");
        if (!$has_column) {
            return [];
        }

        $rows = $wpdb->get_results("SELECT blog_id, tgs_site_code FROM {$table}", ARRAY_A) ?: [];

        $codes = [];
        foreach ($rows as $row) {
            $code = trim((string) ($row['tgs_site_code'] ?? ''));
            if ($code !== '') {
                $codes[(int) $row['blog_id']] = $code;
            }
        }

        return $codes;
    }

    public static function render()
    {
        if (!is_super_admin()) {
            wp_die('Bạn không có quyền xem trang này.');
        }

        $rows = self::collect();
        $themes = TGS_POS_Shop_Theme::themes();

        // Đếm theo từng giao diện, và tách riêng nhóm chưa động vào
        $counts = array_fill_keys(array_keys($themes), 0);
        $untouched = 0;
        foreach ($rows as $row) {
            $counts[$row['key']] = ($counts[$row['key']] ?? 0) + 1;
            if ($row['state'] === 'chua_dong') {
                $untouched++;
            }
        }

        $total = count($rows);
        $changed = 0;
        foreach ($rows as $row) {
            if ($row['state'] === 'da_doi') {
                $changed++;
            }
        }
?>
        <div class="wrap">
            <h1>Giao diện bán hàng các shop</h1>
            <p class="description">
                Mỗi website tự chọn giao diện màn bán hàng của mình. Trang này chỉ để xem,
                không đổi được từ đây — muốn đổi thì vào POS của shop đó,
                menu <strong>Thiết lập → Giao diện bán hàng</strong>.
            </p>

            <div class="tgs-theme-cards">
                <div class="tgs-theme-card">
                    <span class="tgs-theme-card__num"><?php echo (int) $total; ?></span>
                    <span class="tgs-theme-card__lbl">Tổng số shop</span>
                </div>
                <div class="tgs-theme-card tgs-theme-card--on">
                    <span class="tgs-theme-card__num"><?php echo (int) $changed; ?></span>
                    <span class="tgs-theme-card__lbl">Đã đổi sang giao diện khác</span>
                </div>
                <div class="tgs-theme-card tgs-theme-card--off">
                    <span class="tgs-theme-card__num"><?php echo (int) $untouched; ?></span>
                    <span class="tgs-theme-card__lbl">Chưa từng mở menu chọn</span>
                </div>
                <?php foreach ($themes as $key => $theme) : ?>
                    <div class="tgs-theme-card">
                        <span class="tgs-theme-card__num"><?php echo (int) ($counts[$key] ?? 0); ?></span>
                        <span class="tgs-theme-card__lbl"><?php echo esc_html($theme['label'] ?? $key); ?></span>
                    </div>
                <?php endforeach; ?>
            </div>

            <table class="widefat striped" style="margin-top:16px;">
                <thead>
                    <tr>
                        <th style="width:60px;">Blog</th>
                        <th style="width:110px;">Mã shop</th>
                        <th>Tên shop</th>
                        <th style="width:190px;">Giao diện đang dùng</th>
                        <th style="width:200px;">Trạng thái</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $row) : ?>
                        <tr>
                            <td><?php echo (int) $row['blog_id']; ?></td>
                            <td>
                                <?php if ($row['site_code'] !== '') : ?>
                                    <code><?php echo esc_html($row['site_code']); ?></code>
                                <?php else : ?>
                                    <span style="color:#b32d2e;" title="Mã phiếu của shop này đang dùng tiền tố CNTEST">
                                        chưa khai
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($row['url'] !== '') : ?>
                                    <a href="<?php echo esc_url(trailingslashit($row['url']) . 'pos'); ?>" target="_blank">
                                        <?php echo esc_html($row['name']); ?>
                                    </a>
                                <?php else : ?>
                                    <?php echo esc_html($row['name']); ?>
                                <?php endif; ?>
                            </td>
                            <td><strong><?php echo esc_html($row['label']); ?></strong></td>
                            <td>
                                <?php if ($row['state'] === 'da_doi') : ?>
                                    <span class="tgs-theme-pill tgs-theme-pill--on">Đã đổi</span>
                                <?php elseif ($row['state'] === 'mac_dinh') : ?>
                                    <span class="tgs-theme-pill">Chọn mặc định</span>
                                <?php else : ?>
                                    <span class="tgs-theme-pill tgs-theme-pill--off">Chưa từng chọn</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <style>
            .tgs-theme-cards {
                display: flex;
                flex-wrap: wrap;
                gap: 10px;
                margin-top: 14px;
            }

            .tgs-theme-card {
                min-width: 150px;
                padding: 12px 14px;
                border: 1px solid #c3c4c7;
                border-left-width: 4px;
                border-radius: 4px;
                background: #fff;
            }

            .tgs-theme-card--on {
                border-left-color: #00a32a;
            }

            .tgs-theme-card--off {
                border-left-color: #dba617;
            }

            .tgs-theme-card__num {
                display: block;
                font-size: 22px;
                font-weight: 700;
                line-height: 1.1;
                color: #1d2327;
            }

            .tgs-theme-card__lbl {
                display: block;
                margin-top: 2px;
                font-size: 12px;
                color: #646970;
            }

            .tgs-theme-pill {
                display: inline-block;
                padding: 2px 9px;
                border-radius: 999px;
                background: #f0f0f1;
                font-size: 12px;
                font-weight: 600;
                color: #50575e;
            }

            .tgs-theme-pill--on {
                background: #edfaef;
                color: #007017;
            }

            .tgs-theme-pill--off {
                background: #fcf3e3;
                color: #8a6116;
            }
        </style>
<?php
    }
}
