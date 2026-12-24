<?php
/**
 * Trang quản trị mạng: tổng quan phân quyền POS theo từng cửa hàng.
 *
 * [2026-12-22] RULE-7-F2: menu mạng "POS Site Permissions" có từ 05f59b20 nhưng tệp view chưa từng được commit
 * (trang trống + cảnh báo include). View này chỉ đọc: trạng thái bật/tắt phân quyền và số người được cấp quyền
 * ở mỗi cửa hàng, kèm link sang trang "Phân quyền POS" của chính cửa hàng đó (cấp / thu hồi / bật tắt có nonce ở đó).
 * Gọi từ TGS_POS_Site_Permission::render_network_admin_page() sau khi đã kiểm manage_network_options.
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!current_user_can('manage_network_options')) {
    wp_die(esc_html('Bạn không có quyền truy cập trang này.'), '', ['response' => 403]);
}

$perm_manager = TGS_POS_Site_Permission::get_instance();
$counts       = $perm_manager->count_allowed_users_by_site();
$sites        = TGS_POS_Site::sites(['number' => 1000, 'orderby' => 'domain']);
?>
<div class="wrap tgs-pos-network-perm-wrap">
    <h1><?php echo esc_html('Phân quyền POS — toàn mạng'); ?></h1>
    <p class="description">
        <?php echo esc_html('Trạng thái phân quyền POS của từng cửa hàng. Khi phân quyền TẮT, mọi người dùng đăng nhập vào POS như cũ; khi BẬT, chỉ người được cấp quyền (kể cả Super Admin) mới vào được.'); ?>
        <br>
        <?php echo esc_html('Cấp / thu hồi quyền và bật / tắt phân quyền làm ở trang "Phân quyền POS" của từng cửa hàng (nút Quản lý).'); ?>
    </p>

    <table class="wp-list-table widefat fixed striped" id="tgs-pos-network-perm-table">
        <thead>
            <tr>
                <th scope="col"><?php echo esc_html('Cửa hàng'); ?></th>
                <th scope="col"><?php echo esc_html('Tên miền'); ?></th>
                <th scope="col"><?php echo esc_html('Phân quyền'); ?></th>
                <th scope="col"><?php echo esc_html('Người được cấp quyền'); ?></th>
                <th scope="col"><?php echo esc_html('Thao tác'); ?></th>
            </tr>
        </thead>
        <tbody>
        <?php if (empty($sites)) : ?>
            <tr><td colspan="5"><?php echo esc_html('Không có cửa hàng nào trong mạng.'); ?></td></tr>
        <?php else : ?>
            <?php foreach ($sites as $site) :
                $site_id = (int) $site->blog_id;
                $enabled = $perm_manager->is_permission_enabled($site_id);
                $allowed = isset($counts[$site_id]) ? (int) $counts[$site_id] : 0;
                $manage  = get_admin_url($site_id, 'admin.php?page=tgs-pos-site-permission');
                ?>
            <tr data-site-id="<?php echo esc_attr((string) $site_id); ?>">
                <td><strong><?php echo esc_html((string) TGS_POS_Site::opt($site_id, 'blogname', '')); ?></strong></td>
                <td><?php echo esc_html($site->domain . $site->path); ?></td>
                <td>
                    <?php if ($enabled) : ?>
                        <span class="tgs-pos-perm-on" style="color:#00a32a;font-weight:600"><?php echo esc_html('BẬT'); ?></span>
                    <?php else : ?>
                        <span class="tgs-pos-perm-off" style="color:#996800"><?php echo esc_html('TẮT'); ?></span>
                    <?php endif; ?>
                </td>
                <td><?php echo esc_html(number_format_i18n($allowed)); ?></td>
                <td><a class="button" href="<?php echo esc_url($manage); ?>"><?php echo esc_html('Quản lý'); ?></a></td>
            </tr>
            <?php endforeach; ?>
        <?php endif; ?>
        </tbody>
    </table>
</div>
