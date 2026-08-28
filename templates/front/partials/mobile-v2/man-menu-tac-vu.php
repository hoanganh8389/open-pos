<?php
/**
 * MÀN 0b — MENU TÁC VỤ.
 *
 * Danh mục lấy từ tgs_pos_get_sidebar_items() — CÙNG nguồn với menu của màn PC
 * và của thanh bên. Thêm một trang mới vào hệ thống là nó tự có mặt ở đây,
 * không phải nhớ sửa hai chỗ. Đã có lần một trang mới chỉ hiện ở máy bàn suốt
 * mấy tháng vì menu điện thoại chép tay.
 *
 * Bấm một mục thì mở trang đó trong hộp thoại toàn màn (openPosPageModal), y
 * như menu của màn PC — nên việc ghi nhận thao tác và cách quay lại vẫn giống
 * nhau ở mọi máy.
 *
 * @package tgs_pos
 */

defined('ABSPATH') || exit;

$tgs_mv2_groups = function_exists('tgs_pos_get_sidebar_items') ? tgs_pos_get_sidebar_items() : [];
$tgs_mv2_user   = wp_get_current_user();
$tgs_mv2_name   = $tgs_mv2_user ? ($tgs_mv2_user->display_name ?: $tgs_mv2_user->user_login) : '';

/*
 * Mục "Bán hàng" bị bỏ khỏi danh sách: ở luồng này bán hàng không phải một
 * trang để mở, nó là màn gốc — bấm vào mà nó nạp lại cả trang POS trong một
 * hộp thoại thì thành POS lồng trong POS.
 */
$tgs_mv2_skip = [
    'pos',
    // Các mục cấu hình/vận hành này chỉ cần trên máy bàn. Giữ nguyên trong
    // nguồn menu chung để sidebar desktop và đường dẫn trực tiếp không đổi.
    'expiring',
    'qr_config',
    'shop_theme',
    'touch_mode',
    'settings',
];
?>
<?php tgs_mv2_head('Chức năng', ['back' => "mobileGo('tong_quan')"]); ?>

<div class="m-body">

    <div class="m-user">
        <span class="m-user__ava"><?php echo esc_html(mb_substr($tgs_mv2_name ?: 'N', 0, 1)); ?></span>
        <span class="m-user__body">
            <span class="m-user__name"><?php echo esc_html($tgs_mv2_name); ?></span>
            <span class="m-user__shop"><?php echo esc_html(get_bloginfo('name')); ?></span>
        </span>
        <button type="button" class="m-head__act" x-on:click="TGSChangePassword.open()">Đổi mật khẩu</button>
    </div>

    <?php foreach ($tgs_mv2_groups as $tgs_mv2_group) :
        $tgs_mv2_items = array_values(array_filter(
            (array) ($tgs_mv2_group['items'] ?? []),
            static function ($item) use ($tgs_mv2_skip) {
                return !in_array((string) ($item['key'] ?? ''), $tgs_mv2_skip, true);
            }
        ));

        if (empty($tgs_mv2_items)) {
            continue;
        }
        ?>
        <div class="m-menu-sec">
            <div class="m-menu-sec__title"><?php echo esc_html($tgs_mv2_group['section'] ?? ''); ?></div>

            <?php foreach ($tgs_mv2_items as $tgs_mv2_item) : ?>
                <button type="button" class="m-menu-item"
                    x-on:click='mobileOpenMenuItem(<?php echo esc_attr(wp_json_encode([
                        'label' => (string) ($tgs_mv2_item['label'] ?? ''),
                        'url'   => (string) ($tgs_mv2_item['url'] ?? ''),
                    ])); ?>)'>
                    <span class="m-menu-item__ico">
                        <?php
                        /*
                         * Bộ icon của thanh bên vẽ theo hệ khác (kích thước và
                         * nét đậm khác), trộn vào đây thì mỗi hàng một kiểu.
                         * Dùng đúng bộ icon của luồng này, ánh xạ theo tên.
                         */
                        $tgs_mv2_icon_map = [
                            'shopping-bag'   => 'cart',
                            'chart'          => 'chart',
                            'receipt'        => 'receipt',
                            'users'          => 'user',
                            'rotate-left'    => 'refresh',
                            'calendar-alert' => 'box',
                            'swap'           => 'swap',
                            'arrow-up-box'   => 'box',
                            'bank'           => 'cash',
                            'safe'           => 'cash',
                            'layers'         => 'box',
                            'book-open'      => 'receipt',
                            'spark-box'      => 'grid',
                            'shield-doc'     => 'receipt',
                            'paper-plane'    => 'receipt',
                            'qr'             => 'scan',
                            'settings'       => 'grid',
                        ];
                        $tgs_mv2_key = $tgs_mv2_icon_map[(string) ($tgs_mv2_item['icon'] ?? '')] ?? 'grid';
                        echo tgs_mv2_icon($tgs_mv2_key);
                        ?>
                    </span>
                    <span class="m-menu-item__name"><?php echo esc_html($tgs_mv2_item['label'] ?? ''); ?></span>
                    <span class="m-menu-item__chev"><?php echo tgs_mv2_icon('chevron'); ?></span>
                </button>
            <?php endforeach; ?>
        </div>
    <?php endforeach; ?>

    <?php
    /*
     * Đăng xuất để cuối cùng và tách hẳn khỏi các nhóm chức năng — nó không
     * phải một chức năng bán hàng, và bấm nhầm nó giữa ca là mất giỏ đang dở.
     */
    ?>
    <a href="<?php echo esc_url(wp_logout_url(home_url('pos'))); ?>"
        class="m-btn m-btn--outline" style="color:var(--m-danger);text-decoration:none">
        Đăng xuất
    </a>

    <div style="height:8px"></div>

</div>

<div class="m-foot">
    <button type="button" class="m-btn m-btn--primary" x-on:click="mobileGoSell()">
        <?php echo tgs_mv2_icon('cart', ''); ?>
        <span>Về màn bán hàng</span>
    </button>
</div>
