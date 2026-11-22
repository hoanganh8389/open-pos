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
            ? TGS_POS_Site::sites(['number' => 0, 'archived' => 0, 'deleted' => 0, 'spam' => 0])
            : [(object) ['blog_id' => get_current_blog_id()]];

        // Mã shop nằm ở bảng blogs — lấy một lượt thay vì hỏi từng site
        $site_codes = self::site_codes();

        $rows = [];

        foreach ($sites as $site) {
            $blog_id = (int) $site->blog_id;
            $prefix = $wpdb->get_blog_prefix($blog_id);

            /*
             * Đọc luôn hai dòng của câu hỏi "bày kiểu nào" trong CÙNG truy vấn.
             *
             * Hỏi riêng một lượt nữa là nhân đôi số truy vấn cho 70 shop chỉ để
             * lấy thêm hai giá trị nằm ngay cạnh mấy giá trị đang lấy.
             */
            $option_pc = class_exists('TGS_POS_Mobile_V2')
                ? TGS_POS_Mobile_V2::OPTION_PC
                : 'tgs_pos_touch_on_pc';
            $option_ux = class_exists('TGS_POS_PC_UX_Choice')
                ? TGS_POS_PC_UX_Choice::OPTION
                : 'tgs_pos_pc_ux_choice';

            $options = $wpdb->get_results($wpdb->prepare(
                "SELECT option_name, option_value FROM {$prefix}options
                  WHERE option_name IN (%s, %s, %s, %s, %s)",
                TGS_POS_Shop_Theme::OPTION,
                'blogname',
                'siteurl',
                $option_pc,
                $option_ux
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

            /*
             * ─── MÁY BÀN ĐANG BÀY KIỂU NÀO ───────────────────────────────
             *
             * Không có dòng option = 0 = bảng nhiều cột, đúng như
             * TGS_POS_Mobile_V2::pc_enabled() đọc. Đọc khác đi ở đây là báo cáo
             * nói một đằng, màn bán hàng bày một nẻo.
             */
            $pc_image = isset($options[$option_pc])
                && (int) $options[$option_pc]->option_value === 1;

            /*
             * Câu trả lời BAN ĐẦU, tách hẳn khỏi cái đang dùng.
             *
             * Hai thứ này lệch nhau là chuyện bình thường và đáng đọc: shop
             * chọn "đơn giản" lúc đầu rồi vài hôm sau vào Thiết lập tắt đi —
             * gộp làm một cột thì mất đúng cái tín hiệu đó.
             */
            $ux_choice = isset($options[$option_ux])
                ? sanitize_key((string) $options[$option_ux]->option_value)
                : '';
            if (!in_array($ux_choice, ['simple', 'detail'], true)) {
                $ux_choice = '';
            }

            $rows[] = [
                'blog_id'   => $blog_id,
                'name'      => isset($options['blogname']) ? $options['blogname']->option_value : ('Site #' . $blog_id),
                'url'       => isset($options['siteurl']) ? $options['siteurl']->option_value : '',
                'site_code' => $site_codes[$blog_id] ?? '',
                'key'       => $key,
                'label'     => (string) ($themes[$key]['label'] ?? $key),
                'state'     => $state,
                'pc_image'  => $pc_image,
                'ux_choice' => $ux_choice,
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
        $pc_image_count = 0;   // máy bàn đang bày theo ô có ảnh
        $ux_unanswered = 0;    // chưa từng trả lời câu hỏi lúc vào phần mềm
        $ux_switched = 0;      // đã trả lời rồi nhưng nay dùng khác lúc đầu
        foreach ($rows as $row) {
            if ($row['state'] === 'da_doi') {
                $changed++;
            }
            if (!empty($row['pc_image'])) {
                $pc_image_count++;
            }
            if ($row['ux_choice'] === '') {
                $ux_unanswered++;
            } else {
                $chose_image = $row['ux_choice'] === 'simple';
                if ($chose_image !== (bool) $row['pc_image']) {
                    $ux_switched++;
                }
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
            <p class="description">
                Hai cột cuối nói về <strong>cách bày màn bán hàng trên máy bàn</strong> —
                thứ khác hẳn với giao diện (màu nền, ảnh nền) ở cột giữa.
                <em>Đang dùng</em> là cái shop đang thấy lúc này;
                <em>Chọn lúc đầu</em> là câu trả lời lần đầu vào phần mềm.
                Hai cột lệch nhau nghĩa là shop đã vào menu
                <strong>Thiết lập</strong> đổi lại sau đó.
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
                <div class="tgs-theme-card tgs-theme-card--img">
                    <span class="tgs-theme-card__num"><?php echo (int) $pc_image_count; ?></span>
                    <span class="tgs-theme-card__lbl">Máy bàn đang bày <strong>có hình ảnh</strong></span>
                </div>
                <div class="tgs-theme-card tgs-theme-card--off">
                    <span class="tgs-theme-card__num"><?php echo (int) $ux_unanswered; ?></span>
                    <span class="tgs-theme-card__lbl">Chưa trả lời câu hỏi lúc vào POS</span>
                </div>
                <div class="tgs-theme-card">
                    <span class="tgs-theme-card__num"><?php echo (int) $ux_switched; ?></span>
                    <span class="tgs-theme-card__lbl">Đã đổi khác lựa chọn ban đầu</span>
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
                        <th style="width:170px;">Máy bàn — đang dùng</th>
                        <th style="width:170px;">Máy bàn — chọn lúc đầu</th>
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
                            <td>
                                <?php if (!empty($row['pc_image'])) : ?>
                                    <span class="tgs-theme-pill tgs-theme-pill--img">Có hình ảnh</span>
                                <?php else : ?>
                                    <span class="tgs-theme-pill">Bảng nhiều cột</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($row['ux_choice'] === 'simple') : ?>
                                    <span class="tgs-theme-pill tgs-theme-pill--img">Đơn giản</span>
                                <?php elseif ($row['ux_choice'] === 'detail') : ?>
                                    <span class="tgs-theme-pill">Nhiều thông tin</span>
                                <?php else : ?>
                                    <span class="tgs-theme-pill tgs-theme-pill--off"
                                        title="Shop chưa từng thấy câu hỏi, hoặc thấy mà chưa bấm Đồng ý">
                                        Chưa trả lời
                                    </span>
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

            /* Xanh dương = giao diện có hình ảnh. Không dùng lại xanh lá của
               "Đã đổi": ở đây không có cái nào tốt hơn cái nào, chỉ là hai
               kiểu bày khác nhau. */
            .tgs-theme-pill--img {
                background: #e7f0fe;
                color: #1d4ed8;
            }

            .tgs-theme-card--img {
                border-left-color: #2563eb;
            }
        </style>
<?php
    }
}
