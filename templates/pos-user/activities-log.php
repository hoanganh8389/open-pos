<?php

/**
 * TGS POS - Activities Log Page
 *
 * Hiển thị nhật ký hoạt động của cửa hàng
 *
 * @package tgs_pos
 */

if (!defined('ABSPATH')) {
    exit;
}

// Kiểm tra quyền
if (!current_user_can('read')) {
    wp_die('Bạn không có quyền truy cập trang này.');
}

// Get logger instance
$logger = TGS_POS_Activity_Logger::instance();

// Xử lý filters
$selected_date = isset($_GET['date']) ? sanitize_text_field($_GET['date']) : current_time('d.m.Y');
$selected_action = isset($_GET['action_type']) ? sanitize_text_field($_GET['action_type']) : '';
$selected_user = isset($_GET['user_id']) ? intval($_GET['user_id']) : 0;
$search_term = isset($_GET['search']) ? sanitize_text_field($_GET['search']) : '';

// Build filters
$filters = [];
if ($selected_action) {
    $filters['action'] = $selected_action;
}
if ($selected_user) {
    $filters['user_id'] = $selected_user;
}
if ($search_term) {
    $filters['search'] = $search_term;
}

// Đọc logs
$logs = $logger->read_logs($selected_date, $filters);

// Lấy danh sách file log có sẵn
$available_files = $logger->get_available_log_files();

// Lấy danh sách users của site
$site_users = get_users(['blog_id' => get_current_blog_id()]);

// Lấy action types
$action_types = TGS_POS_Activity_Logger::get_action_types();

?>

<div class="wrap">
    <h1 class="wp-heading-inline">
        <span class="dashicons dashicons-list-view" style="font-size: 28px;"></span>
        Nhật ký hoạt động
    </h1>

    <hr class="wp-header-end">

    <!-- Filters -->
    <div class="tgs-activities-filters" style="background: #fff; padding: 20px; margin: 20px 0; border: 1px solid #ddd; border-radius: 4px;">
        <form method="get" action="">
            <input type="hidden" name="page" value="tgs-pos-activities">

            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 15px; margin-bottom: 15px;">
                <!-- Chọn ngày -->
                <div>
                    <label><strong>Chọn ngày:</strong></label><br>
                    <select name="date" style="width: 100%; max-width: 300px;">
                        <?php foreach ($available_files as $file): ?>
                            <option value="<?php echo esc_attr($file['date']); ?>" <?php selected($selected_date, $file['date']); ?>>
                                <?php echo esc_html($file['date']); ?>
                                (<?php echo size_format($file['size']); ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Loại hành động -->
                <div>
                    <label><strong>Loại hành động:</strong></label><br>
                    <select name="action_type" style="width: 100%; max-width: 300px;">
                        <option value="">-- Tất cả --</option>
                        <?php foreach ($action_types as $key => $label): ?>
                            <option value="<?php echo esc_attr($key); ?>" <?php selected($selected_action, $key); ?>>
                                <?php echo esc_html($label); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Người dùng -->
                <div>
                    <label><strong>Người dùng:</strong></label><br>
                    <select name="user_id" style="width: 100%; max-width: 300px;">
                        <option value="">-- Tất cả --</option>
                        <?php foreach ($site_users as $user): ?>
                            <option value="<?php echo esc_attr($user->ID); ?>" <?php selected($selected_user, $user->ID); ?>>
                                <?php echo esc_html($user->display_name); ?> (<?php echo esc_html($user->user_login); ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Tìm kiếm -->
                <div>
                    <label><strong>Tìm kiếm:</strong></label><br>
                    <input type="text" name="search" value="<?php echo esc_attr($search_term); ?>"
                           placeholder="Tên, email, hành động..." style="width: 100%; max-width: 300px;">
                </div>
            </div>

            <button type="submit" class="button button-primary">
                <span class="dashicons dashicons-filter"></span> Lọc
            </button>
            <a href="?page=tgs-pos-activities" class="button">
                <span class="dashicons dashicons-image-rotate"></span> Reset
            </a>
        </form>
    </div>

    <!-- Stats -->
    <div class="tgs-activities-stats" style="background: #fff; padding: 15px; margin: 20px 0; border: 1px solid #ddd; border-radius: 4px;">
        <strong>Tổng số: <?php echo number_format(count($logs)); ?> hoạt động</strong>
        <?php if (!empty($filters)): ?>
            | <em>Đang lọc kết quả</em>
        <?php endif; ?>
    </div>

    <!-- Activities Table -->
    <div style="background: #fff; border: 1px solid #ddd; border-radius: 4px;">
        <table class="wp-list-table widefat fixed striped">
            <thead>
                <tr>
                    <th style="width: 140px;">Thời gian</th>
                    <th style="width: 150px;">Người dùng</th>
                    <th style="width: 180px;">Hành động</th>
                    <th>Chi tiết</th>
                    <th style="width: 120px;">IP</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($logs)): ?>
                    <tr>
                        <td colspan="5" style="text-align: center; padding: 40px;">
                            <span class="dashicons dashicons-info" style="font-size: 24px; color: #999;"></span><br>
                            <em>Không có dữ liệu</em>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($logs as $log): ?>
                        <tr>
                            <td>
                                <strong><?php echo esc_html(date('H:i:s', $log['unix_timestamp'])); ?></strong><br>
                                <small style="color: #666;"><?php echo esc_html(date('d/m/Y', $log['unix_timestamp'])); ?></small>
                            </td>
                            <td>
                                <strong><?php echo esc_html($log['display_name']); ?></strong><br>
                                <small style="color: #666;"><?php echo esc_html($log['user_login']); ?></small>
                            </td>
                            <td>
                                <?php
                                $action_class = 'default';
                                if (strpos($log['action'], 'create') !== false) {
                                    $action_class = 'success';
                                } elseif (strpos($log['action'], 'update') !== false) {
                                    $action_class = 'warning';
                                } elseif (strpos($log['action'], 'delete') !== false) {
                                    $action_class = 'danger';
                                } elseif (strpos($log['action'], 'login') !== false) {
                                    $action_class = 'info';
                                }
                                ?>
                                <span class="tgs-activity-badge tgs-badge-<?php echo $action_class; ?>">
                                    <?php echo esc_html($log['action_label']); ?>
                                </span>
                            </td>
                            <td>
                                <?php if (!empty($log['data'])): ?>
                                    <?php
                                    $data_summary = [];
                                    foreach ($log['data'] as $key => $value) {
                                        if (is_array($value)) {
                                            $value = json_encode($value, JSON_UNESCAPED_UNICODE);
                                        }
                                        if (strlen($value) > 50) {
                                            $value = substr($value, 0, 50) . '...';
                                        }
                                        $data_summary[] = '<strong>' . esc_html($key) . ':</strong> ' . esc_html($value);
                                    }
                                    echo implode(' | ', $data_summary);
                                    ?>
                                <?php else: ?>
                                    <em style="color: #999;">--</em>
                                <?php endif; ?>
                            </td>
                            <td>
                                <code style="font-size: 11px;"><?php echo esc_html($log['ip_address']); ?></code>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<style>
.tgs-activity-badge {
    display: inline-block;
    padding: 4px 10px;
    border-radius: 3px;
    font-size: 12px;
    font-weight: 600;
    line-height: 1.4;
}

.tgs-badge-success {
    background: #d4edda;
    color: #155724;
}

.tgs-badge-warning {
    background: #fff3cd;
    color: #856404;
}

.tgs-badge-danger {
    background: #f8d7da;
    color: #721c24;
}

.tgs-badge-info {
    background: #d1ecf1;
    color: #0c5460;
}

.tgs-badge-default {
    background: #e2e3e5;
    color: #383d41;
}

.wp-list-table td {
    vertical-align: middle;
}

.dashicons {
    vertical-align: middle;
}
</style>
