<?php
/**
 * TGS POS Site Permission
 * Quản lý quyền truy cập POS theo từng site trong multisite network
 */

if (!defined('ABSPATH')) {
    exit;
}

class TGS_POS_Site_Permission
{
    private static $instance = null;
    private $table_name;

    public static function get_instance()
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct()
    {
        global $wpdb;
        $this->table_name = $wpdb->base_prefix . 'tgs_pos_site_permissions';

        add_action('plugins_loaded', [$this, 'init']);
    }

    public function init()
    {
        // Hook kiểm tra quyền truy cập POS
        add_action('template_redirect', [$this, 'check_pos_access'], 1);

        // Admin menu
        add_action('network_admin_menu', [$this, 'add_network_admin_menu']);
        add_action('admin_menu', [$this, 'add_site_admin_menu']);

        // AJAX handlers
        add_action('wp_ajax_tgs_pos_get_site_users', [$this, 'ajax_get_site_users']);
        add_action('wp_ajax_tgs_pos_save_site_permission', [$this, 'ajax_save_site_permission']);
        add_action('wp_ajax_tgs_pos_get_user_site_permissions', [$this, 'ajax_get_user_site_permissions']);
        add_action('wp_ajax_tgs_pos_toggle_permission_mode', [$this, 'ajax_toggle_permission_mode']);
    }

    /**
     * Tạo bảng database khi activate plugin
     */
    public function create_table()
    {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE IF NOT EXISTS {$this->table_name} (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            user_id bigint(20) NOT NULL,
            site_id bigint(20) NOT NULL,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY user_site (user_id, site_id),
            KEY user_id (user_id),
            KEY site_id (site_id)
        ) $charset_collate;";

        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql);
    }

    /**
     * Kiểm tra user có quyền truy cập POS của site hiện tại không
     */
    public function check_pos_access()
    {
        // Chỉ kiểm tra trên các trang POS
        if (!$this->is_pos_page()) {
            return;
        }

        // Chưa đăng nhập => redirect login
        if (!is_user_logged_in()) {
            wp_redirect(wp_login_url(get_permalink()));
            exit;
        }

        $site_id = get_current_blog_id();

        // Kiểm tra xem phân quyền POS có được kích hoạt cho site này không
        if (!$this->is_permission_enabled($site_id)) {
            // [2026-12-22] SEC-01/02/03: chưa bật phân quyền => luật chung TGS_POS_Permission (thành viên site có vai trò trên
            // mức người đăng ký, được cấp quyền POS, hoặc quản trị mạng). Trước đây cho mọi người đã đăng nhập vào.
            if (class_exists('TGS_POS_Permission') && !TGS_POS_Permission::current_user_can_use_pos()) {
                $this->render_access_denied();
                exit;
            }
            return;
        }

        $user_id = get_current_user_id();

        // Kiểm tra quyền POS của user với site này
        // KHÔNG có ngoại lệ cho Super Admin - tất cả phải được cấp quyền rõ ràng
        if (!$this->user_can_access_pos_site($user_id, $site_id)) {
            // Không có quyền => hiển thị trang cảnh báo
            $this->render_access_denied();
            exit;
        }
    }

    /**
     * Kiểm tra trang hiện tại có phải trang POS không
     */
    private function is_pos_page()
    {
        global $post;
        if (!$post) {
            return false;
        }

        $pos_pages = [
            'Pos', 'Pos Expiring', 'Pos Customers', 'Pos Orders',
            'Pos Selling Policies', 'Pos Dashboard', 'Pos Settings',
            'Pos Viettel Tax', 'Pos Transfer Request', 'Pos Transfer Request Create',
            'Pos Internal Transfers', 'Pos Return History',
            'Pos Stock Max Existing', 'Pos Stock Max New', 'Pos Training'
        ];

        return in_array($post->post_title, $pos_pages, true);
    }

    /**
     * Kiểm tra phân quyền POS có được kích hoạt cho site không
     */
    public function is_permission_enabled($site_id)
    {
        return (bool) TGS_POS_Site::opt($site_id, 'tgs_pos_permission_enabled', false);
    }

    /**
     * Bật phân quyền POS cho site
     */
    public function enable_permission($site_id)
    {
        return TGS_POS_Site::set($site_id, 'tgs_pos_permission_enabled', true);
    }

    /**
     * Tắt phân quyền POS cho site
     */
    public function disable_permission($site_id)
    {
        return TGS_POS_Site::set($site_id, 'tgs_pos_permission_enabled', false);
    }

    /**
     * Kiểm tra user có quyền truy cập POS của site không
     */
    public function user_can_access_pos_site($user_id, $site_id)
    {
        global $wpdb;

        // Kiểm tra trong bảng permissions
        // Super Admin CŨNG phải được cấp quyền rõ ràng
        $count = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$this->table_name} WHERE user_id = %d AND site_id = %d",
            $user_id,
            $site_id
        ));

        return $count > 0;
    }

    /**
     * Lấy danh sách site mà user được phép truy cập POS
     */
    public function get_user_allowed_sites($user_id)
    {
        global $wpdb;

        // Super Admin CŨNG chỉ truy cập được sites đã được cấp quyền
        $site_ids = $wpdb->get_col($wpdb->prepare(
            "SELECT site_id FROM {$this->table_name} WHERE user_id = %d",
            $user_id
        ));

        return array_map('intval', $site_ids);
    }

    /**
     * Cấp quyền POS cho user tại site
     */
    public function grant_permission($user_id, $site_id)
    {
        global $wpdb;

        return $wpdb->replace(
            $this->table_name,
            [
                'user_id' => $user_id,
                'site_id' => $site_id,
            ],
            ['%d', '%d']
        );
    }

    /**
     * Thu hồi quyền POS của user tại site
     */
    public function revoke_permission($user_id, $site_id)
    {
        global $wpdb;

        return $wpdb->delete(
            $this->table_name,
            [
                'user_id' => $user_id,
                'site_id' => $site_id,
            ],
            ['%d', '%d']
        );
    }

    /**
     * Lấy danh sách users có quyền truy cập POS tại site
     */
    public function get_site_allowed_users($site_id)
    {
        global $wpdb;

        $user_ids = $wpdb->get_col($wpdb->prepare(
            "SELECT user_id FROM {$this->table_name} WHERE site_id = %d",
            $site_id
        ));

        return array_map('intval', $user_ids);
    }

    /**
     * Số người được cấp quyền POS theo từng site: [site_id => số người]. Dùng cho trang tổng quan của quản trị mạng.
     */
    public function count_allowed_users_by_site()
    {
        global $wpdb;

        $rows = $wpdb->get_results(
            "SELECT site_id, COUNT(*) AS total FROM {$this->table_name} GROUP BY site_id",
            ARRAY_A
        );

        $counts = [];
        foreach ((array) $rows as $row) {
            $counts[(int) $row['site_id']] = (int) $row['total'];
        }
        return $counts;
    }

    /**
     * Render trang "Không có quyền truy cập"
     */
    private function render_access_denied()
    {
        // [2026-12-22] SEC-07: trả đúng 403 và mã lỗi ổn định (trước đây 200).
        status_header(403);
        nocache_headers();
        $error_code = class_exists('TGS_POS_Permission') ? TGS_POS_Permission::ERROR_FORBIDDEN_SITE : 'POS-AUTH-FORBIDDEN_SITE';
        $site_name = get_bloginfo('name');
        $site_url = get_site_url();
        $home_url = home_url();

        ?>
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title>Không có quyền truy cập POS</title>
            <link rel="preconnect" href="https://fonts.googleapis.com">
            <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
            <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700;800&amp;display=swap">
            <style>
                * { margin: 0; padding: 0; box-sizing: border-box; }
                body { font-family: 'Manrope', sans-serif; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 20px; }
                .container { background: #fff; border-radius: 16px; box-shadow: 0 20px 60px rgba(0,0,0,0.3); max-width: 480px; width: 100%; padding: 48px 40px; text-align: center; }
                .icon { width: 96px; height: 96px; margin: 0 auto 24px; background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%); border-radius: 50%; display: flex; align-items: center; justify-content: center; }
                .icon svg { width: 56px; height: 56px; fill: #fff; }
                h1 { font-size: 24px; color: #1a202c; margin-bottom: 12px; font-weight: 700; }
                p { color: #4a5568; font-size: 15px; line-height: 1.6; margin-bottom: 24px; }
                .info-box { background: #f7fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 16px; margin-bottom: 24px; }
                .info-box strong { color: #2d3748; display: block; margin-bottom: 4px; }
                .info-box span { color: #718096; font-size: 14px; }
                .actions { display: flex; gap: 12px; justify-content: center; }
                .btn { padding: 12px 24px; border-radius: 8px; text-decoration: none; font-weight: 600; font-size: 14px; transition: all 0.2s; display: inline-flex; align-items: center; gap: 8px; }
                .btn-primary { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: #fff; }
                .btn-primary:hover { transform: translateY(-2px); box-shadow: 0 8px 20px rgba(102, 126, 234, 0.4); }
                .btn-secondary { background: #fff; color: #4a5568; border: 1px solid #e2e8f0; }
                .btn-secondary:hover { background: #f7fafc; }
            </style>
        </head>
        <body>
            <div class="container">
                <div class="icon">
                    <svg viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                        <path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm1 15h-2v-2h2v2zm0-4h-2V7h2v6z"/>
                    </svg>
                </div>
                <h1>Không có quyền truy cập POS</h1>
                <p>Tài khoản của bạn chưa được cấp quyền sử dụng POS tại cửa hàng này.<br>Vui lòng liên hệ <strong>Quản trị viên</strong> để được hỗ trợ.</p>
                <div class="info-box">
                    <strong>Cửa hàng:</strong>
                    <span><?php echo esc_html($site_name); ?></span>
                </div>
                <p style="font-size:13px;margin-top:-12px">Mã lỗi: <code data-error-code="<?php echo esc_attr($error_code); ?>"><?php echo esc_html($error_code); ?></code></p>
                <div class="actions">
                    <a href="<?php echo esc_url($home_url); ?>" class="btn btn-primary">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor"><path d="M10 20v-6h4v6h5v-8h3L12 3 2 12h3v8z"/></svg>
                        Về trang chủ
                    </a>
                    <a href="javascript:history.back();" class="btn btn-secondary">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor"><path d="M20 11H7.83l5.59-5.59L12 4l-8 8 8 8 1.41-1.41L7.83 13H20v-2z"/></svg>
                        Quay lại
                    </a>
                </div>
            </div>
        </body>
        </html>
        <?php
    }

    /**
     * Thêm menu trong Network Admin
     */
    public function add_network_admin_menu()
    {
        add_submenu_page(
            'settings.php',
            'POS Site Permissions',
            'POS Site Permissions',
            'manage_network_options', // [2026-12-22] RULE-7-F2: cùng quyền với trang mạng POS React
            'tgs-pos-site-permissions',
            [$this, 'render_network_admin_page']
        );
    }

    /**
     * Thêm menu trong Site Admin (mỗi site)
     */
    public function add_site_admin_menu()
    {
        // Chỉ super admin mới thấy menu này
        if (!is_super_admin()) {
            return;
        }

        add_submenu_page(
            'bizgpt-tmd-pos',
            'Phân quyền POS',
            'Phân quyền POS',
            'manage_options',
            'tgs-pos-site-permission',
            [$this, 'render_site_admin_page']
        );
    }

    /**
     * Render trang admin Network (tất cả sites)
     */
    public function render_network_admin_page()
    {
        if (!current_user_can('manage_network_options')) {
            wp_die(esc_html('Bạn không có quyền truy cập trang này.'), '', ['response' => 403]);
        }

        include TMDPOS_PLUGIN_PATH . 'includes/admin-views/network-pos-permissions.php';
    }

    /**
     * Render trang admin Site (site hiện tại)
     */
    public function render_site_admin_page()
    {
        if (!is_super_admin()) {
            wp_die('Bạn không có quyền truy cập trang này.');
        }

        include TMDPOS_PLUGIN_PATH . 'includes/admin-views/site-pos-permissions.php';
    }

    /**
     * AJAX: Lấy danh sách users (phân trang + tìm kiếm)
     */
    public function ajax_get_site_users()
    {
        check_ajax_referer('tgs_pos_site_perm_nonce', 'nonce');

        if (!is_super_admin()) {
            wp_send_json_error(['message' => 'Không có quyền'], 403);
        }

        $search   = isset($_POST['search']) ? sanitize_text_field($_POST['search']) : '';
        $page     = isset($_POST['page']) ? max(1, intval($_POST['page'])) : 1;
        $per_page = isset($_POST['per_page']) ? min(200, max(1, intval($_POST['per_page']))) : 50;
        $site_id  = isset($_POST['site_id']) ? intval($_POST['site_id']) : get_current_blog_id();

        // Lấy TẤT CẢ users trong network (không phân biệt site)
        $args = [
            'blog_id'     => 0,  // 0 = tất cả users trong network
            'number'      => $per_page,
            'paged'       => $page,
            'orderby'     => 'display_name',
            'order'       => 'ASC',
            'count_total' => true,
        ];

        if (!empty($search)) {
            $args['search']         = '*' . $search . '*';
            $args['search_columns'] = ['user_login', 'user_email', 'display_name'];
        }

        $user_query  = new WP_User_Query($args);
        $users       = $user_query->get_results();
        $total_users = (int) $user_query->get_total();

        $allowed_users = $this->get_site_allowed_users($site_id);

        $result = [];
        foreach ($users as $user) {
            // Không có ngoại lệ cho Super Admin - phải cấp quyền rõ ràng
            $has_permission = in_array($user->ID, $allowed_users, true);

            $result[] = [
                'id'             => $user->ID,
                'username'       => $user->user_login,
                'display_name'   => $user->display_name,
                'email'          => $user->user_email,
                'is_super_admin' => is_super_admin($user->ID),
                'has_permission' => $has_permission,
            ];
        }

        wp_send_json_success([
            'users'    => $result,
            'total'    => $total_users,
            'page'     => $page,
            'per_page' => $per_page,
            'site_id'  => $site_id,
        ]);
    }

    /**
     * AJAX: Lưu quyền POS Site cho user
     */
    public function ajax_save_site_permission()
    {
        check_ajax_referer('tgs_pos_site_perm_nonce', 'nonce');

        if (!is_super_admin()) {
            wp_send_json_error(['message' => 'Không có quyền'], 403);
        }

        $user_id = isset($_POST['user_id']) ? intval($_POST['user_id']) : 0;
        $site_id = isset($_POST['site_id']) ? intval($_POST['site_id']) : get_current_blog_id();
        $grant   = isset($_POST['grant']) && $_POST['grant'] === 'true';

        if (!$user_id || !$site_id) {
            wp_send_json_error(['message' => 'Thiếu user_id hoặc site_id']);
        }

        if ($grant) {
            $this->grant_permission($user_id, $site_id);
            wp_send_json_success(['message' => 'Đã cấp quyền POS']);
        } else {
            $this->revoke_permission($user_id, $site_id);
            wp_send_json_success(['message' => 'Đã thu hồi quyền POS']);
        }
    }

    /**
     * AJAX: Lấy danh sách sites mà user được phép truy cập
     */
    public function ajax_get_user_site_permissions()
    {
        check_ajax_referer('tgs_pos_site_perm_nonce', 'nonce');

        if (!is_super_admin()) {
            wp_send_json_error(['message' => 'Không có quyền'], 403);
        }

        $user_id = isset($_POST['user_id']) ? intval($_POST['user_id']) : 0;

        if (!$user_id) {
            wp_send_json_error(['message' => 'Thiếu user_id']);
        }

        $allowed_site_ids = $this->get_user_allowed_sites($user_id);

        wp_send_json_success([
            'user_id'  => $user_id,
            'site_ids' => $allowed_site_ids,
        ]);
    }

    /**
     * AJAX: Bật/tắt chế độ phân quyền POS
     */
    public function ajax_toggle_permission_mode()
    {
        check_ajax_referer('tgs_pos_site_perm_nonce', 'nonce');

        if (!is_super_admin()) {
            wp_send_json_error(['message' => 'Không có quyền'], 403);
        }

        $site_id = isset($_POST['site_id']) ? intval($_POST['site_id']) : get_current_blog_id();
        $enable  = isset($_POST['enable']) && $_POST['enable'] === 'true';

        if ($enable) {
            $this->enable_permission($site_id);
            wp_send_json_success([
                'message' => 'Đã kích hoạt phân quyền POS',
                'enabled' => true,
            ]);
        } else {
            $this->disable_permission($site_id);
            wp_send_json_success([
                'message' => 'Đã tắt phân quyền POS',
                'enabled' => false,
            ]);
        }
    }
}

// Initialize
TGS_POS_Site_Permission::get_instance();
