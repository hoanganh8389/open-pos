<?php
/**
 * Trang quản lý POS Site Permission (trong từng site admin)
 * Chỉ Super Admin mới thấy trang này
 */

if (!defined('ABSPATH')) {
    exit;
}

$site_id = get_current_blog_id();
$site_name = get_bloginfo('name');
?>

<div class="wrap tgs-pos-site-perm-wrap">
    <h1>
        <span class="dashicons dashicons-shield-alt" style="font-size: 30px; width: 30px; height: 30px; margin-right: 10px;"></span>
        Phân quyền POS - <?php echo esc_html($site_name); ?>
    </h1>
    <p class="description">
        Quản lý quyền truy cập POS cho từng người dùng tại cửa hàng này.<br>
        <strong>Mặc định:</strong> User trong mạng lưới của site này được tick sẵn. Super Admin luôn có quyền truy cập tất cả POS.
    </p>

    <?php
    $perm_manager = TGS_POS_Site_Permission::get_instance();
    $is_enabled = $perm_manager->is_permission_enabled($site_id);
    ?>

    <!-- Toggle Activation Banner -->
    <div class="tgs-pos-activation-banner <?php echo $is_enabled ? 'is-enabled' : 'is-disabled'; ?>" id="tgs-pos-activation-banner">
        <div class="banner-content">
            <div class="banner-icon">
                <span class="dashicons dashicons-<?php echo $is_enabled ? 'shield-alt' : 'shield'; ?>"></span>
            </div>
            <div class="banner-text">
                <strong id="tgs-pos-banner-title">
                    <?php echo $is_enabled ? 'Phân quyền POS đang BẬT' : 'Phân quyền POS đang TẮT'; ?>
                </strong>
                <p id="tgs-pos-banner-desc">
                    <?php
                    if ($is_enabled) {
                        echo 'Hệ thống đang kiểm tra quyền truy cập POS. Chỉ user được cấp quyền mới vào được.';
                    } else {
                        echo 'Tất cả user trong mạng lưới vẫn vào POS như cũ. Bật để áp dụng phân quyền.';
                    }
                    ?>
                </p>
            </div>
            <div class="banner-action">
                <button type="button"
                        class="button button-large <?php echo $is_enabled ? 'button-secondary' : 'button-primary'; ?>"
                        id="tgs-pos-toggle-activation"
                        data-enabled="<?php echo $is_enabled ? 'true' : 'false'; ?>">
                    <span class="dashicons dashicons-<?php echo $is_enabled ? 'no-alt' : 'yes-alt'; ?>"></span>
                    <?php echo $is_enabled ? 'Tắt phân quyền' : 'Kích hoạt phân quyền'; ?>
                </button>
            </div>
        </div>
    </div>

    <div class="tgs-pos-perm-container">
        <!-- Search Users -->
        <div class="tgs-pos-perm-search-box">
            <input type="text"
                   id="tgs-pos-perm-search"
                   class="regular-text"
                   placeholder="Tìm kiếm user theo tên, email...">
            <button type="button" id="tgs-pos-perm-search-btn" class="button button-primary">
                <span class="dashicons dashicons-search" style="margin-top: 3px;"></span>
                Tìm kiếm
            </button>
        </div>

        <!-- Users List -->
        <div class="tgs-pos-perm-users-section">
            <h2>Danh sách người dùng</h2>
            <p class="description">
                <span class="dashicons dashicons-yes-alt" style="color: #00a32a;"></span> = Có quyền truy cập POS
                &nbsp;&nbsp;
                <span class="dashicons dashicons-warning" style="color: #d63638;"></span> = Không có quyền
            </p>

            <table class="wp-list-table widefat fixed striped" id="tgs-pos-perm-users-table">
                <thead>
                    <tr>
                        <th style="width: 5%;">#</th>
                        <th style="width: 20%;">Username</th>
                        <th style="width: 25%;">Tên hiển thị</th>
                        <th style="width: 30%;">Email</th>
                        <th style="width: 10%;">Trạng thái</th>
                        <th style="width: 10%;">Hành động</th>
                    </tr>
                </thead>
                <tbody id="tgs-pos-perm-users-body">
                    <tr>
                        <td colspan="6" style="text-align: center; padding: 20px;">
                            <span class="spinner is-active" style="float: none;"></span>
                            Đang tải...
                        </td>
                    </tr>
                </tbody>
            </table>

            <!-- Pagination -->
            <div class="tablenav bottom">
                <div class="tablenav-pages">
                    <span class="displaying-num" id="tgs-pos-perm-total-users">0 người dùng</span>
                    <span class="pagination-links">
                        <button class="button" id="tgs-pos-perm-first-page" disabled>&laquo;</button>
                        <button class="button" id="tgs-pos-perm-prev-page" disabled>&lsaquo;</button>
                        <span class="paging-input">
                            Trang <input type="number" id="tgs-pos-perm-current-page" value="1" min="1" style="width: 50px;"> / <span id="tgs-pos-perm-total-pages">1</span>
                        </span>
                        <button class="button" id="tgs-pos-perm-next-page" disabled>&rsaquo;</button>
                        <button class="button" id="tgs-pos-perm-last-page" disabled>&raquo;</button>
                    </span>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
.tgs-pos-site-perm-wrap {
    max-width: 1200px;
}

.tgs-pos-activation-banner {
    background: #fff;
    border: 2px solid #ddd;
    border-radius: 8px;
    padding: 20px;
    margin: 20px 0;
    box-shadow: 0 2px 4px rgba(0,0,0,0.05);
}

.tgs-pos-activation-banner.is-enabled {
    border-color: #00a32a;
    background: linear-gradient(to right, #f0f9f4, #fff);
}

.tgs-pos-activation-banner.is-disabled {
    border-color: #dba617;
    background: linear-gradient(to right, #fff9e6, #fff);
}

.tgs-pos-activation-banner .banner-content {
    display: flex;
    align-items: center;
    gap: 20px;
}

.tgs-pos-activation-banner .banner-icon {
    flex-shrink: 0;
}

.tgs-pos-activation-banner .banner-icon .dashicons {
    width: 48px;
    height: 48px;
    font-size: 48px;
}

.tgs-pos-activation-banner.is-enabled .banner-icon .dashicons {
    color: #00a32a;
}

.tgs-pos-activation-banner.is-disabled .banner-icon .dashicons {
    color: #dba617;
}

.tgs-pos-activation-banner .banner-text {
    flex: 1;
}

.tgs-pos-activation-banner .banner-text strong {
    display: block;
    font-size: 16px;
    margin-bottom: 4px;
}

.tgs-pos-activation-banner .banner-text p {
    margin: 0;
    color: #646970;
    font-size: 14px;
}

.tgs-pos-activation-banner .banner-action {
    flex-shrink: 0;
}

.tgs-pos-activation-banner .banner-action .button {
    display: flex;
    align-items: center;
    gap: 6px;
    padding: 8px 20px;
    height: auto;
    font-size: 14px;
}

.tgs-pos-activation-banner .banner-action .button .dashicons {
    width: 18px;
    height: 18px;
    font-size: 18px;
}

.tgs-pos-perm-container {
    background: #fff;
    border: 1px solid #ccd0d4;
    border-radius: 4px;
    padding: 20px;
    margin-top: 20px;
}

.tgs-pos-perm-search-box {
    display: flex;
    gap: 10px;
    margin-bottom: 20px;
}

.tgs-pos-perm-search-box input {
    flex: 1;
    max-width: 400px;
}

.tgs-pos-perm-users-section h2 {
    margin-top: 0;
    padding-bottom: 10px;
    border-bottom: 1px solid #eee;
}

#tgs-pos-perm-users-table .status-granted {
    color: #00a32a;
}

#tgs-pos-perm-users-table .status-denied {
    color: #d63638;
}

#tgs-pos-perm-users-table .button {
    padding: 0 10px;
    min-height: 28px;
}

.badge-super-admin {
    background: #f59e0b;
    color: #fff;
    padding: 2px 8px;
    border-radius: 12px;
    font-size: 11px;
    font-weight: 600;
    margin-left: 6px;
}
</style>

<script>
jQuery(document).ready(function($) {
    const nonce = '<?php echo wp_create_nonce('tgs_pos_site_perm_nonce'); ?>';
    const siteId = <?php echo $site_id; ?>;

    let currentSearch = '';
    let currentPage = 1;
    let perPage = 50;
    let totalUsers = 0;
    let totalPages = 1;

    loadUsers();

    // Toggle activation button
    $('#tgs-pos-toggle-activation').on('click', function() {
        const $btn = $(this);
        const isEnabled = $btn.data('enabled') === 'true';
        const newState = !isEnabled;

        const confirmMsg = newState
            ? 'Bật phân quyền POS?\n\nSau khi bật, chỉ user được cấp quyền mới vào được POS.'
            : 'Tắt phân quyền POS?\n\nSau khi tắt, tất cả user trong mạng lưới sẽ vào POS như cũ.';

        if (!confirm(confirmMsg)) return;

        $btn.prop('disabled', true).html('<span class="spinner is-active" style="float:none;margin:0;"></span> Đang xử lý...');

        $.ajax({
            url: ajaxurl,
            type: 'POST',
            data: {
                action: 'tgs_pos_toggle_permission_mode',
                nonce: nonce,
                site_id: siteId,
                enable: newState
            },
            success: function(response) {
                if (response.success) {
                    alert(response.data.message);
                    // Reload trang để cập nhật trạng thái
                    location.reload();
                } else {
                    alert('Lỗi: ' + (response.data.message || 'Không thể thay đổi trạng thái'));
                }
            },
            error: function() {
                alert('Có lỗi xảy ra khi thay đổi trạng thái');
            },
            complete: function() {
                $btn.prop('disabled', false);
            }
        });
    });

    $('#tgs-pos-perm-search-btn').on('click', function() {
        currentSearch = $('#tgs-pos-perm-search').val().trim();
        currentPage = 1;
        loadUsers();
    });

    $('#tgs-pos-perm-search').on('keypress', function(e) {
        if (e.which === 13) {
            currentSearch = $(this).val().trim();
            currentPage = 1;
            loadUsers();
        }
    });

    function loadUsers() {
        $('#tgs-pos-perm-users-body').html(`
            <tr>
                <td colspan="6" style="text-align: center; padding: 20px;">
                    <span class="spinner is-active" style="float: none;"></span>
                    Đang tải...
                </td>
            </tr>
        `);

        $.ajax({
            url: ajaxurl,
            type: 'POST',
            data: {
                action: 'tgs_pos_get_site_users',
                nonce: nonce,
                site_id: siteId,
                search: currentSearch,
                page: currentPage,
                per_page: perPage
            },
            success: function(response) {
                if (response.success) {
                    totalUsers = response.data.total || 0;
                    renderUsers(response.data.users || []);
                } else {
                    $('#tgs-pos-perm-users-body').html(`
                        <tr>
                            <td colspan="6" style="text-align: center; color: #d63638;">
                                Lỗi: ${response.data.message || 'Không thể tải danh sách users'}
                            </td>
                        </tr>
                    `);
                    updatePagination(0, 0);
                }
            },
            error: function() {
                $('#tgs-pos-perm-users-body').html(`
                    <tr>
                        <td colspan="6" style="text-align: center; color: #d63638;">
                            Có lỗi xảy ra khi tải dữ liệu
                        </td>
                    </tr>
                `);
                updatePagination(0, 0);
            }
        });
    }

    function renderUsers(users) {
        totalPages = Math.ceil(totalUsers / perPage) || 1;

        if (users.length === 0) {
            $('#tgs-pos-perm-users-body').html(`
                <tr>
                    <td colspan="6" style="text-align: center; padding: 20px;">
                        Không tìm thấy user nào
                    </td>
                </tr>
            `);
            updatePagination(0, 0);
            return;
        }

        let html = '';
        users.forEach(function(user, index) {
            const globalIndex = (currentPage - 1) * perPage + index + 1;
            let statusIcon = user.has_permission
                ? '<span class="dashicons dashicons-yes-alt status-granted"></span>'
                : '<span class="dashicons dashicons-warning status-denied"></span>';

            let statusText = user.has_permission
                ? '<span style="color:#00a32a;">Có quyền</span>'
                : '<span style="color:#d63638;">Không có quyền</span>';

            let superAdminBadge = user.is_super_admin
                ? '<span class="badge-super-admin">SUPER ADMIN</span>'
                : '';

            let actionBtn = '';
            if (user.has_permission) {
                actionBtn = `<button type="button" class="button tgs-pos-revoke-btn" data-user-id="${user.id}">Thu hồi</button>`;
            } else {
                actionBtn = `<button type="button" class="button button-primary tgs-pos-grant-btn" data-user-id="${user.id}">Cấp quyền</button>`;
            }

            html += `
                <tr data-user-id="${user.id}">
                    <td>${globalIndex}</td>
                    <td>
                        ${statusIcon}
                        <strong>${escapeHtml(user.username)}</strong>
                        ${superAdminBadge}
                    </td>
                    <td>${escapeHtml(user.display_name)}</td>
                    <td>${escapeHtml(user.email)}</td>
                    <td>${statusText}</td>
                    <td>${actionBtn}</td>
                </tr>
            `;
        });

        $('#tgs-pos-perm-users-body').html(html);
        updatePagination(totalUsers, totalPages);
    }

    function updatePagination(total, pages) {
        $('#tgs-pos-perm-total-users').text(total + ' người dùng');
        $('#tgs-pos-perm-total-pages').text(pages);
        $('#tgs-pos-perm-current-page').val(currentPage).attr('max', pages);

        $('#tgs-pos-perm-first-page').prop('disabled', currentPage <= 1);
        $('#tgs-pos-perm-prev-page').prop('disabled', currentPage <= 1);
        $('#tgs-pos-perm-next-page').prop('disabled', currentPage >= pages);
        $('#tgs-pos-perm-last-page').prop('disabled', currentPage >= pages);
    }

    $('#tgs-pos-perm-first-page').on('click', function() {
        currentPage = 1;
        loadUsers();
    });

    $('#tgs-pos-perm-prev-page').on('click', function() {
        if (currentPage > 1) {
            currentPage--;
            loadUsers();
        }
    });

    $('#tgs-pos-perm-next-page').on('click', function() {
        if (currentPage < totalPages) {
            currentPage++;
            loadUsers();
        }
    });

    $('#tgs-pos-perm-last-page').on('click', function() {
        currentPage = totalPages;
        loadUsers();
    });

    $('#tgs-pos-perm-current-page').on('change', function() {
        let page = parseInt($(this).val());
        if (page < 1) page = 1;
        if (page > totalPages) page = totalPages;
        currentPage = page;
        loadUsers();
    });

    $(document).on('click', '.tgs-pos-grant-btn', function() {
        const userId = $(this).data('user-id');
        if (!confirm('Cấp quyền truy cập POS cho user này?')) return;

        savePermission(userId, true);
    });

    $(document).on('click', '.tgs-pos-revoke-btn', function() {
        const userId = $(this).data('user-id');
        if (!confirm('Thu hồi quyền truy cập POS của user này?')) return;

        savePermission(userId, false);
    });

    function savePermission(userId, grant) {
        $.ajax({
            url: ajaxurl,
            type: 'POST',
            data: {
                action: 'tgs_pos_save_site_permission',
                nonce: nonce,
                user_id: userId,
                site_id: siteId,
                grant: grant
            },
            success: function(response) {
                if (response.success) {
                    loadUsers();
                } else {
                    alert('Lỗi: ' + (response.data.message || 'Không thể lưu'));
                }
            },
            error: function() {
                alert('Có lỗi xảy ra');
            }
        });
    }

    function escapeHtml(s) {
        return $('<div>').text(s || '').html();
    }
});
</script>
