<?php

/**
 * bizgpt tmd pos final class
 */
defined('ABSPATH') || exit;

if (!class_exists('Tmdpos_Init')) {
    /**
     * 
     * @since 1.0.2
     **/
    final class Tmdpos_Init
    {

        public function __construct()
        {

            // pos load files
            $this->tmdpos_load_file();

            // Tắt emoji cũ để tránh cảnh báo deprecated print_emoji_styles trên WP 6.4+
            add_action('init', array($this, 'tmdpos_disable_emojis'), 1);
            // Tắt hook wp_admin_bar_header cũ để tránh cảnh báo deprecated trên WP 6.4+
            add_action('init', array($this, 'tmdpos_disable_admin_bar_header'), 1);
            // Thay thế bằng hook mới để tránh deprecated wp_admin_bar_header
            add_action('plugins_loaded', array($this, 'tmdpos_fix_admin_bar_header'), 1);
            // Chặn toàn bộ cảnh báo deprecated_function để tránh spam cảnh báo (WP 6.4)
            add_filter('deprecated_function_trigger_error', '__return_false', 10, 1);
            // pos add admin menu
            add_action('admin_menu', array($this, 'admin_menu'));

            // pos front script style
            add_action('wp_enqueue_scripts', array($this, 'front_style_script'));

            // pos admin script style
            add_action('admin_enqueue_scripts', array($this, 'admin_scrit_style'));

            // set pos user session
            add_action('admin_init', array($this, 'tmdpos_session'), 1);
            add_action('init', array($this, 'tmdpos_session'), 1);

            // unset pos user session
            add_action('wp_logout', array($this, 'tmdpos_session_unset'));

            // add pos user role
            add_action('admin_init', array($this, 'add_pos_user_roles'));

            // Kéo dài thời gian đăng nhập cho user sử dụng POS để hạn chế bị out giữa ca làm việc
            add_filter('auth_cookie_expiration', array($this, 'tgs_pos_auth_cookie_expiration'), 10, 3);

            // Endpoint kiểm tra phiên đăng nhập chủ động cho frontend POS
            add_action('wp_ajax_tgs_pos_check_session', array($this, 'tgs_pos_check_session'));
            add_action('wp_ajax_nopriv_tgs_pos_check_session', array($this, 'tgs_pos_check_session'));

            // add pos menu
            add_action('admin_init', array($this, 'tmdpos_add_pos_screen'));

            // Redirect POS admin page to frontend POS
            add_action('admin_init', array($this, 'tmdpos_redirect_pos_admin_page'));

            // add pos template to poss menu
            add_filter('page_template', array($this, 'tmdpos_screen_template'));

            // -----------------------------------------------------------------------
            // [TGS] TẮt EMAIL "New Order" của WooCommerce cho đơn POS
            //
            // Filter được đăng ký tại đây (plugin init) để hoạt động ở MỌI request,
            // kể cả khi TTCK gọi webhook xác nhận thanh toán (request riêng biệt).
            //
            // Nếu đăng ký trong create_woocommerce_order() thì filter chỉ sống trong
            // request tạo đơn, sẽ biến mất khi TTCK webhook gọi đến.
            //
            // ĐỂ BẬT LẠI: comment toàn bộ khối add_filter bên dưới là xong.
            // -----------------------------------------------------------------------
            add_filter(
                'woocommerce_email_enabled_new_order',
                function ( $enabled, $order ) {
                    // WooCommerce phiên bản mới truyền $order trực tiếp (tham số 2)
                    // thay vì $email_object như phiên bản cũ
                    if ( class_exists('WC_Abstract_Order') && $order instanceof WC_Abstract_Order ) {
                        $created_via = method_exists( $order, 'get_created_via' ) ? $order->get_created_via() : '';
                        if ( $created_via === 'tgs_pos' || $order->get_meta( '_pos_order' ) === 'yes' ) {
                            return false; // Tắt email "New Order" cho đơn tạo từ POS
                        }
                    }
                    return $enabled;
                },
                10,
                2
            );
            // -----------------------------------------------------------------------

            // Bỏ các hook không cần thiết
        }

        /**
         * load plugin file
         */
        public function tmdpos_load_file()
        {
            // Load AJAX handlers mới (chỉ dùng TGS Shop Management)
            if (file_exists(TMDPOS_PLUGIN_PATH . 'functions/class-tgs-pos-global-products.php')) {
                include_once TMDPOS_PLUGIN_PATH . 'functions/class-tgs-pos-global-products.php';
            }

            if (file_exists(TMDPOS_PLUGIN_PATH . 'functions/ajax/class-tgs-pos-ajax-product.php')) {
                include_once TMDPOS_PLUGIN_PATH . 'functions/ajax/class-tgs-pos-ajax-product.php';
            }

            if (file_exists(TMDPOS_PLUGIN_PATH . 'functions/ajax/class-tgs-pos-ajax-order.php')) {
                include_once TMDPOS_PLUGIN_PATH . 'functions/ajax/class-tgs-pos-ajax-order.php';
            }
            if (file_exists(TMDPOS_PLUGIN_PATH . 'functions/ajax/class-tgs-pos-ajax-htsoft.php')) {
                include_once TMDPOS_PLUGIN_PATH . 'functions/ajax/class-tgs-pos-ajax-htsoft.php';
                TGS_POS_Ajax_HTSoft::register();
            }
            if (file_exists(TMDPOS_PLUGIN_PATH . 'functions/ajax/class-tgs-pos-ajax-policy-stats.php')) {
                include_once TMDPOS_PLUGIN_PATH . 'functions/ajax/class-tgs-pos-ajax-policy-stats.php';
            }

            // TGS POS Transfer Request -> ghi phiếu vào bảng PO Adjustment
            if (file_exists(TMDPOS_PLUGIN_PATH . 'functions/ajax/class-tgs-pos-ajax-po-request.php')) {
                include_once TMDPOS_PLUGIN_PATH . 'functions/ajax/class-tgs-pos-ajax-po-request.php';
            }

            // TGS POS Return Order (hoàn hàng)
            if (file_exists(TMDPOS_PLUGIN_PATH . 'functions/class-tgs-pos-return-service.php')) {
                include_once TMDPOS_PLUGIN_PATH . 'functions/class-tgs-pos-return-service.php';
            }
            if (file_exists(TMDPOS_PLUGIN_PATH . 'functions/class-tgs-pos-exchange-return-service.php')) {
                include_once TMDPOS_PLUGIN_PATH . 'functions/class-tgs-pos-exchange-return-service.php';
            }
            if (file_exists(TMDPOS_PLUGIN_PATH . 'functions/ajax/class-tgs-pos-ajax-return.php')) {
                include_once TMDPOS_PLUGIN_PATH . 'functions/ajax/class-tgs-pos-ajax-return.php';
            }
            if (file_exists(TMDPOS_PLUGIN_PATH . 'functions/ajax/class-tgs-pos-ajax-exchange-return.php')) {
                include_once TMDPOS_PLUGIN_PATH . 'functions/ajax/class-tgs-pos-ajax-exchange-return.php';
            }

            if (file_exists(TMDPOS_PLUGIN_PATH . 'functions/ajax/class-tgs-pos-ajax-internal-transfer.php')) {
                include_once TMDPOS_PLUGIN_PATH . 'functions/ajax/class-tgs-pos-ajax-internal-transfer.php';
            }

            // TGS POS Expiring Products
            if (file_exists(TMDPOS_PLUGIN_PATH . 'include/class-tgs-pos-expiring-products.php')) {
                include_once TMDPOS_PLUGIN_PATH . 'include/class-tgs-pos-expiring-products.php';
            }

            // TGS POS Stock Max Registration (Existing SKU)
            if (file_exists(TMDPOS_PLUGIN_PATH . 'includes/stock-max/class-tgs-pos-stock-max-helper.php')) {
                include_once TMDPOS_PLUGIN_PATH . 'includes/stock-max/class-tgs-pos-stock-max-helper.php';
            }
            if (file_exists(TMDPOS_PLUGIN_PATH . 'includes/stock-max/class-tgs-pos-stock-max-repository.php')) {
                include_once TMDPOS_PLUGIN_PATH . 'includes/stock-max/class-tgs-pos-stock-max-repository.php';
            }
            if (file_exists(TMDPOS_PLUGIN_PATH . 'includes/stock-max/class-tgs-pos-stock-max-new-repository.php')) {
                include_once TMDPOS_PLUGIN_PATH . 'includes/stock-max/class-tgs-pos-stock-max-new-repository.php';
            }
            if (file_exists(TMDPOS_PLUGIN_PATH . 'includes/stock-max/class-tgs-pos-stock-max-xlsx-writer.php')) {
                include_once TMDPOS_PLUGIN_PATH . 'includes/stock-max/class-tgs-pos-stock-max-xlsx-writer.php';
            }
            if (file_exists(TMDPOS_PLUGIN_PATH . 'includes/stock-max/class-tgs-pos-stock-max-ajax.php')) {
                include_once TMDPOS_PLUGIN_PATH . 'includes/stock-max/class-tgs-pos-stock-max-ajax.php';
                TGS_POS_Stock_Max_Ajax::init();
            }
            if (file_exists(TMDPOS_PLUGIN_PATH . 'includes/stock-max/class-tgs-pos-stock-max-sell-speed.php')) {
                include_once TMDPOS_PLUGIN_PATH . 'includes/stock-max/class-tgs-pos-stock-max-sell-speed.php';
                TGS_POS_Stock_Max_Sell_Speed::init();
            }
        }

        /**
         * Tắt emoji styles/scripts cũ để tránh cảnh báo deprecated print_emoji_styles trên WP 6.4+
         */
        public function tmdpos_disable_emojis()
        {
            // Frontend
            remove_action('wp_head', 'print_emoji_detection_script', 7);
            remove_action('wp_print_styles', 'print_emoji_styles');

            // Admin
            remove_action('admin_print_scripts', 'print_emoji_detection_script');
            remove_action('admin_print_styles', 'print_emoji_styles');
        }

        /**
         * Tắt admin bar header cũ để tránh cảnh báo deprecated wp_admin_bar_header trên WP 6.4+
         */
        public function tmdpos_disable_admin_bar_header()
        {
            // Frontend
            remove_action('wp_head', 'wp_admin_bar_header');
            // Admin
            remove_action('admin_head', 'wp_admin_bar_header');
            // Ẩn admin bar ở frontend để tránh WordPress tự render phần header cũ
            add_filter('show_admin_bar', '__return_false');
        }

        /**
         * Dùng hook mới wp_enqueue_admin_bar_header_styles thay cho hàm cũ wp_admin_bar_header
         */
        public function tmdpos_fix_admin_bar_header()
        {
            // Chỉ thêm hook mới nếu chưa có
            add_action('wp_head', 'wp_enqueue_admin_bar_header_styles');
            add_action('admin_head', 'wp_enqueue_admin_bar_header_styles');
        }

        public function tmd_create_database()
        {
            // Không tạo thêm bảng database cho POS nữa.
            return;
        }

        /**
         * show menu in admin page
         */
        public function admin_menu()
        {
            // Top-level menu: POS - redirect thẳng đến trang POS bán hàng
            add_menu_page(
                'BizGPT POS',
                'POS',
                'read',
                'bizgpt-tmd-pos',
                array($this, 'tmdpos_redirect_to_pos'),
                'dashicons-store',
                54
            );

            // Submenu: Activities Log
            add_submenu_page(
                'bizgpt-tmd-pos',
                'Nhật ký hoạt động',
                'Nhật ký hoạt động',
                'read',
                'tgs-pos-activities',
                array($this, 'tmdpos_activities_log_page')
            );

            // Submenu: Đào tạo
            add_submenu_page(
                'bizgpt-tmd-pos',
                'Đào tạo',
                'Đào tạo',
                'read',
                'tgs-pos-training',
                array($this, 'tmdpos_training_page')
            );
        }


        /**
         * Redirect to POS screen
         */
        public function tmdpos_redirect_to_pos()
        {
            wp_redirect(home_url('pos'));
            exit;
        }

        /**
         * Redirect from admin POS page to frontend POS
         * This runs on admin_init to intercept before page renders
         */
        public function tmdpos_redirect_pos_admin_page()
        {
            if (isset($_GET['page']) && $_GET['page'] === 'bizgpt-tmd-pos') {
                wp_redirect(home_url('pos'));
                exit;
            }
        }

        public function tmdpos_sale_report()
        {
            include_once TMDPOS_PLUGIN_PATH . 'templates/pos-report/sale-report.php';
        }

        public function tmdpos_expiring_products()
        {
            include_once TMDPOS_PLUGIN_PATH . 'templates/pos-report/expiring-products.php';
        }

        public function tmdpos_activities_log_page()
        {
            include_once TMDPOS_PLUGIN_PATH . 'templates/pos-user/activities-log.php';
        }

        public function tmdpos_training_page()
        {
            include_once TMDPOS_PLUGIN_PATH . 'templates/pos-user/training-page.php';
        }

        /**
         * tmd POS style
         */
        public function admin_scrit_style($hook)
        {
            // Xác định có phải màn hình của TMDPOS không
            $is_tmdpos_screen = false;

            // 1. Ưu tiên kiểm tra screen id (ổn định nhất)
            if (function_exists('get_current_screen')) {
                $screen = get_current_screen();
                if ($screen) {
                    // Bắt các id thực tế của menu slug bizgpt-tmd-pos và các submenu.
                    $allowed_screen_ids = array(
                        'toplevel_page_bizgpt-tmd-pos',
                        'bizgpt-tmd-pos_page_bizgpt-tmd-pos',
                        'bizgpt-tmd-pos_page_bizgpt_tmd_pos_salereport',
                        'bizgpt-tmd-pos_page_bizgpt_tmd_pos_expiring',
                    );
                    if (in_array($screen->id, $allowed_screen_ids, true) || strpos($screen->id, 'bizgpt-tmd-pos') !== false) {
                        $is_tmdpos_screen = true;
                    }
                }
            }

            // 2. Fallback kiểm tra qua tham số ?page=
            if (isset($_GET['page'])) {
                $page = sanitize_key($_GET['page']);
                $allowed_pages = array(
                    'bizgpt-tmd-pos',
                    'bizgpt_tmd_pos_salereport',
                    'bizgpt_tmd_pos_expiring',
                );
                if (in_array($page, $allowed_pages, true)) {
                    $is_tmdpos_screen = true;
                }
            }

            // Nếu KHÔNG phải màn hình của TMDPOS → thoát sớm, không enqueue gì cả
            if (!$is_tmdpos_screen) {
                return;
            }

            // --- Chỉ gọi Media Library KHI THỰC SỰ CẦN ---
            // Ví dụ: chỉ ở tab có nút "Chọn ảnh"/logo... (sửa danh sách tab theo UI của bạn)
            $tab = isset($_GET['tab']) ? sanitize_key($_GET['tab']) : '';
            $need_media = in_array($tab, array('images', 'branding', 'receipt-logo', 'product-images'), true);

            if ($need_media) {
                // Lưu ý: gọi cái này mới phát sinh truy vấn months/years của attachment
                wp_enqueue_media();
            }

            // --- Styles ---
            wp_enqueue_style('tmdpos-bootstrap', 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css', array(), '5.3.3');
            wp_enqueue_style('tmdpos-admin-style', TMDPOS_PLUGIN_URL . 'assets/css/pos-admin.css', array(), '2');
            wp_enqueue_style('tmdpos-data-table', TMDPOS_PLUGIN_URL . 'assets/css/data-table.min.css', array(), null);
            wp_enqueue_style('tmdpos-datetime', TMDPOS_PLUGIN_URL . 'assets/css/data-table-datetime.css', array(), null);

            // --- Scripts ---
            wp_enqueue_script('tmdpos-graph-js', TMDPOS_PLUGIN_URL . 'assets/js/graph-canvas.min.js', array('jquery'), null, true);
            wp_enqueue_script('tmdpos-datatable-js', TMDPOS_PLUGIN_URL . 'assets/js/data-table.min.js', array('jquery'), null, true);
            wp_enqueue_script('tmdpos-datetime-js', TMDPOS_PLUGIN_URL . 'assets/js/datatable-datetime.js', array('jquery'), null, true);
            wp_enqueue_script('tmdpos-moment-js', TMDPOS_PLUGIN_URL . 'assets/js/datatable-moment.js', array('jquery'), null, true);
            wp_enqueue_script('tmdpos-front-script', TMDPOS_PLUGIN_URL . 'assets/js/front-script.js', array('jquery'), null, true);
            wp_enqueue_script('tmdpos-jsbarcode-js', TMDPOS_PLUGIN_URL . 'assets/js/jsbarcode.min.js', array('jquery'), null, true);
            wp_enqueue_script('tmdpos-bootstrap', 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js', array('jquery'), '5.3.3', true);

            // Gợi ý: nếu JS của bạn mới cần Media khi bấm nút,
            // hãy localize để JS tự check và gọi wp.media.frames... mà không cần enqueue_media() cho toàn trang.
        }


        public function front_style_script()
        {
            // Giao diện POS tự load assets trong template Tailwind, ở đây không enqueue thêm để nhẹ nhất
            wp_enqueue_script('jquery');

            // Ẩn bizchat widget trên tất cả trang POS
            $pos_pages = array('pos', 'pos-dashboard', 'pos-customers', 'pos-orders', 'pos-selling-policies',
                              'pos-settings', 'pos-viettel-tax', 'pos-transfer-request', 'pos-transfer-request-create',
                              'pos-internal-transfers', 'pos-return-history', 'pos-stock-max-existing', 'pos-stock-max-new',
                              'pos-expiring', 'pos-training');

            if (is_page($pos_pages)) {
                wp_add_inline_style('wp-block-library', '
                    #bizchat-float-btn,
                    #button-contact-vr,
                    .bizcity-float-widget,
                    #bizcity-float-widget {
                        display: none !important;
                    }
                ');
            }

            // Enqueue assets cho Stock Max Existing page
            if (is_page('pos-stock-max-existing')) {
                wp_enqueue_style('tmdpos-stock-max-css', TMDPOS_PLUGIN_URL . 'assets/css/pos-stock-max.css', array(), '1.0.0');
                wp_enqueue_script('tmdpos-stock-max-js', TMDPOS_PLUGIN_URL . 'assets/js/pos-stock-max.js', array('jquery'), '1.0.0', true);

                wp_localize_script('tmdpos-stock-max-js', 'TgsPosSmr', array(
                    'ajaxUrl' => admin_url('admin-ajax.php'),
                    'nonce' => wp_create_nonce('tmd_pos_nonce'),
                    'currentBlogId' => get_current_blog_id(),
                ));
            }

            // Enqueue assets cho Stock Max New page
            if (is_page('pos-stock-max-new')) {
                wp_enqueue_style('tmdpos-stock-max-css', TMDPOS_PLUGIN_URL . 'assets/css/pos-stock-max.css', array(), '1.0.0');
                wp_enqueue_script('tmdpos-stock-max-new-js', TMDPOS_PLUGIN_URL . 'assets/js/pos-stock-max-new.js', array('jquery'), '1.0.0', true);

                wp_localize_script('tmdpos-stock-max-new-js', 'TgsPosSmrNew', array(
                    'ajaxUrl' => admin_url('admin-ajax.php'),
                    'nonce' => wp_create_nonce('tmd_pos_nonce'),
                    'currentBlogId' => get_current_blog_id(),
                ));
            }
        }

        /*tmd pos sesssion*/
        public function tmdpos_session()
        {
            ob_start();
            if (!session_id())
                @session_start();
            ob_end_flush();
        }

        /*destroy session*/
        public function tmdpos_session_unset()
        {
            ob_start();
            if (session_id())
                session_destroy();
            ob_end_flush();
        }

        public function add_pos_user_roles()
        {
            add_role(
                'tmd_pos_user',
                __('POS User', 'tmdpos'),
                array(
                    'read' => true,
                    'edit_posts' => true,
                    'delete_posts' => false,
                    'publish_post' => true
                )
            );
        }

        public function tgs_pos_auth_cookie_expiration($length, $user_id, $remember)
        {
            $user_id = intval($user_id);
            if ($user_id <= 0) {
                return $length;
            }

            $user = get_user_by('id', $user_id);
            if (!$user || !($user instanceof WP_User)) {
                return $length;
            }

            $roles = is_array($user->roles) ? $user->roles : [];
            $is_pos_user = in_array('tmd_pos_user', $roles, true)
                || user_can($user, 'edit_posts')
                || user_can($user, 'manage_options');

            if (!$is_pos_user) {
                return $length;
            }

            $minimum_pos_session = 14 * DAY_IN_SECONDS;
            return max((int) $length, $minimum_pos_session);
        }

        public function tgs_pos_check_session()
        {
            if (!is_user_logged_in()) {
                wp_send_json_error([
                    'message' => 'Phiên đăng nhập đã hết hạn. Vui lòng đăng nhập lại.',
                    'login_url' => wp_login_url(home_url('pos')),
                ], 401);
            }

            wp_send_json_success([
                'message' => 'Phiên đăng nhập còn hiệu lực.',
                'user_id' => get_current_user_id(),
                'nonce' => wp_create_nonce('tmd_pos_nonce'),
                'tgs_nonce' => wp_create_nonce('tgs_pos_nonce'),
                'login_url' => wp_login_url(home_url('pos')),
                'server_time' => time(),
            ]);
        }

        /*tmd pos screen*/
        public function tmdpos_add_pos_screen()
        {
            // Tạo page "Pos" với slug "pos" nếu chưa có
            $query = new WP_Query(array('post_type' => 'page', 'title' => 'Pos'));
            $page = !empty($query->post) ? $query->post : null;
            if (!$page) {
                wp_insert_post(array(
                    'post_type' => 'page',
                    'post_title' => 'Pos',
                    'post_name' => 'pos',
                    'post_content' => '',
                    'post_status' => 'publish',
                    'post_author' => 1,
                ));
            }

            // Tạo page "Pos Expiring" nếu cần
            $query = new WP_Query(array('post_type' => 'page', 'title' => 'Pos Expiring'));
            $page = !empty($query->post) ? $query->post : null;
            if (!$page) {
                wp_insert_post(array(
                    'post_type' => 'page',
                    'post_title' => 'Pos Expiring',
                    'post_name' => 'pos-expiring',
                    'post_content' => '',
                    'post_status' => 'publish',
                    'post_author' => 1,
                ));
            }

            // Page "Pos Customers"
            $query = new WP_Query(array('post_type' => 'page', 'title' => 'Pos Customers'));
            $page = !empty($query->post) ? $query->post : null;
            if (!$page) {
                wp_insert_post(array(
                    'post_type' => 'page',
                    'post_title' => 'Pos Customers',
                    'post_name' => 'pos-customers',
                    'post_content' => '',
                    'post_status' => 'publish',
                    'post_author' => 1,
                ));
            }

            // Page "Pos Orders"
            $query = new WP_Query(array('post_type' => 'page', 'title' => 'Pos Orders'));
            $page = !empty($query->post) ? $query->post : null;
            if (!$page) {
                wp_insert_post(array(
                    'post_type' => 'page',
                    'post_title' => 'Pos Orders',
                    'post_name' => 'pos-orders',
                    'post_content' => '',
                    'post_status' => 'publish',
                    'post_author' => 1,
                ));
            }

            // Page "Pos Selling Policies"
            $query = new WP_Query(array('post_type' => 'page', 'title' => 'Pos Selling Policies'));
            $page = !empty($query->post) ? $query->post : null;
            if (!$page) {
                wp_insert_post(array(
                    'post_type' => 'page',
                    'post_title' => 'Pos Selling Policies',
                    'post_name' => 'pos-selling-policies',
                    'post_content' => '',
                    'post_status' => 'publish',
                    'post_author' => 1,
                ));
            }

            // Page "Pos Dashboard"
            $query = new WP_Query(array('post_type' => 'page', 'title' => 'Pos Dashboard'));
            $page = !empty($query->post) ? $query->post : null;
            if (!$page) {
                wp_insert_post(array(
                    'post_type' => 'page',
                    'post_title' => 'Pos Dashboard',
                    'post_name' => 'pos-dashboard',
                    'post_content' => '',
                    'post_status' => 'publish',
                    'post_author' => 1,
                ));
            }

            // Page "Pos Settings"
            $query = new WP_Query(array('post_type' => 'page', 'title' => 'Pos Settings'));
            $page = !empty($query->post) ? $query->post : null;
            if (!$page) {
                wp_insert_post(array(
                    'post_type' => 'page',
                    'post_title' => 'Pos Settings',
                    'post_name' => 'pos-settings',
                    'post_content' => '',
                    'post_status' => 'publish',
                    'post_author' => 1,
                ));
            }

            // Page "Pos Viettel Tax" [TGS-VIETTEL-INVOICE::POS-INTEGRATION]
            $query = new WP_Query(array('post_type' => 'page', 'title' => 'Pos Viettel Tax'));
            $page = !empty($query->post) ? $query->post : null;
            if (!$page) {
                wp_insert_post(array(
                    'post_type' => 'page',
                    'post_title' => 'Pos Viettel Tax',
                    'post_name' => 'pos-viettel-tax',
                    'post_content' => '',
                    'post_status' => 'publish',
                    'post_author' => 1,
                ));
            }

            // Page "Pos Transfer Request" (phiếu đề nghị điều chuyển)
            $query = new WP_Query(array('post_type' => 'page', 'title' => 'Pos Transfer Request'));
            $page = !empty($query->post) ? $query->post : null;
            if (!$page) {
                wp_insert_post(array(
                    'post_type' => 'page',
                    'post_title' => 'Pos Transfer Request',
                    'post_name' => 'pos-transfer-request',
                    'post_content' => '',
                    'post_status' => 'publish',
                    'post_author' => 1,
                ));
            }

            // Page "Pos Transfer Request Create" (tạo phiếu điều chuyển)
            $query = new WP_Query(array('post_type' => 'page', 'title' => 'Pos Transfer Request Create'));
            $page = !empty($query->post) ? $query->post : null;
            if (!$page) {
                wp_insert_post(array(
                    'post_type' => 'page',
                    'post_title' => 'Pos Transfer Request Create',
                    'post_name' => 'pos-transfer-request-create',
                    'post_content' => '',
                    'post_status' => 'publish',
                    'post_author' => 1,
                ));
            }

            $query = new WP_Query(array('post_type' => 'page', 'title' => 'Pos Internal Transfers'));
            $page = !empty($query->post) ? $query->post : null;
            if (!$page) {
                wp_insert_post(array(
                    'post_type' => 'page',
                    'post_title' => 'Pos Internal Transfers',
                    'post_name' => 'pos-internal-transfers',
                    'post_content' => '',
                    'post_status' => 'publish',
                    'post_author' => 1,
                ));
            }

            // Page "Pos Return History" (lịch sử hoàn hàng)
            $query = new WP_Query(array('post_type' => 'page', 'title' => 'Pos Return History'));
            $page = !empty($query->post) ? $query->post : null;
            if (!$page) {
                wp_insert_post(array(
                    'post_type' => 'page',
                    'post_title' => 'Pos Return History',
                    'post_name' => 'pos-return-history',
                    'post_content' => '',
                    'post_status' => 'publish',
                    'post_author' => 1,
                ));
            }

            // Page "Pos Stock Max Existing" (đăng ký max cho sản phẩm đã có mã hàng)
            $query = new WP_Query(array('post_type' => 'page', 'title' => 'Pos Stock Max Existing'));
            $page = !empty($query->post) ? $query->post : null;
            if (!$page) {
                wp_insert_post(array(
                    'post_type' => 'page',
                    'post_title' => 'Pos Stock Max Existing',
                    'post_name' => 'pos-stock-max-existing',
                    'post_content' => '',
                    'post_status' => 'publish',
                    'post_author' => 1,
                ));
            }

            // Page "Pos Stock Max New" (đăng ký max cho sản phẩm mới chưa có mã hàng)
            $query = new WP_Query(array('post_type' => 'page', 'title' => 'Pos Stock Max New'));
            $page = !empty($query->post) ? $query->post : null;
            if (!$page) {
                wp_insert_post(array(
                    'post_type' => 'page',
                    'post_title' => 'Pos Stock Max New',
                    'post_name' => 'pos-stock-max-new',
                    'post_content' => '',
                    'post_status' => 'publish',
                    'post_author' => 1,
                ));
            }

            // Page "Pos Training" (đào tạo nhân viên)
            $query = new WP_Query(array('post_type' => 'page', 'title' => 'Pos Training'));
            $page = !empty($query->post) ? $query->post : null;
            if (!$page) {
                wp_insert_post(array(
                    'post_type' => 'page',
                    'post_title' => 'Pos Training',
                    'post_name' => 'pos-training',
                    'post_content' => '',
                    'post_status' => 'publish',
                    'post_author' => 1,
                ));
            }
        }

        /*assign pos template to pos screen*/
        public function tmdpos_screen_template($page_template)
        {
            // Authentication check - yêu cầu đăng nhập mới truy cập được các trang POS
            $pos_pages = array('Pos', 'Pos Expiring', 'Pos Customers', 'Pos Orders', 'Pos Selling Policies', 'Pos Dashboard', 'Pos Settings', 'Pos Viettel Tax', 'Pos Transfer Request', 'Pos Transfer Request Create', 'Pos Internal Transfers', 'Pos Return History', 'Pos Stock Max Existing', 'Pos Stock Max New', 'Pos Training');
            $current_page_id = get_the_ID();
            $is_pos_page = false;

            foreach ($pos_pages as $page_title) {
                $query = new WP_Query(array('post_type' => 'page', 'title' => $page_title));
                $page = !empty($query->post) ? $query->post : null;
                if ($page && $page->ID == $current_page_id) {
                    $is_pos_page = true;
                    break;
                }
            }

            // Nếu là trang POS và chưa đăng nhập -> redirect đến trang login
            if ($is_pos_page && !is_user_logged_in()) {
                $login_url = wp_login_url(get_permalink($current_page_id));
                wp_redirect($login_url);
                exit;
            }

            // Pos page
            $query = new WP_Query(array('post_type' => 'page', 'title' => 'Pos'));
            $page = !empty($query->post) ? $query->post : null;
            if ($page && $page->ID == get_the_ID()) {
                $page_template = TMDPOS_PLUGIN_PATH . 'templates/front/pos-layout-tailwind.php';
            }

            // Pos Expiring page (nếu có)
            $query = new WP_Query(array('post_type' => 'page', 'title' => 'Pos Expiring'));
            $page = !empty($query->post) ? $query->post : null;
            if ($page && $page->ID == get_the_ID()) {
                $page_template = TMDPOS_PLUGIN_PATH . 'templates/front/pos-expiring.php';
            }

            // Pos Customers
            $query = new WP_Query(array('post_type' => 'page', 'title' => 'Pos Customers'));
            $page = !empty($query->post) ? $query->post : null;
            if ($page && $page->ID == get_the_ID()) {
                $page_template = TMDPOS_PLUGIN_PATH . 'templates/front/pos-customers.php';
            }

            // Pos Orders
            $query = new WP_Query(array('post_type' => 'page', 'title' => 'Pos Orders'));
            $page = !empty($query->post) ? $query->post : null;
            if ($page && $page->ID == get_the_ID()) {
                $page_template = TMDPOS_PLUGIN_PATH . 'templates/front/pos-orders.php';
            }

            // Pos Selling Policies
            $query = new WP_Query(array('post_type' => 'page', 'title' => 'Pos Selling Policies'));
            $page = !empty($query->post) ? $query->post : null;
            if ($page && $page->ID == get_the_ID()) {
                $page_template = TMDPOS_PLUGIN_PATH . 'templates/front/pos-selling-policies.php';
            }
            // Pos Dashboard
            $query = new WP_Query(array('post_type' => 'page', 'title' => 'Pos Dashboard'));
            $page = !empty($query->post) ? $query->post : null;
            if ($page && $page->ID == get_the_ID()) {
                $page_template = TMDPOS_PLUGIN_PATH . 'templates/front/pos-dashboard.php';
            }

            // Pos Settings
            $query = new WP_Query(array('post_type' => 'page', 'title' => 'Pos Settings'));
            $page = !empty($query->post) ? $query->post : null;
            if ($page && $page->ID == get_the_ID()) {
                $page_template = TMDPOS_PLUGIN_PATH . 'templates/front/pos-settings.php';
            }

            // Pos Viettel Tax [TGS-VIETTEL-INVOICE::POS-INTEGRATION]
            $query = new WP_Query(array('post_type' => 'page', 'title' => 'Pos Viettel Tax'));
            $page = !empty($query->post) ? $query->post : null;
            if ($page && $page->ID == get_the_ID()) {
                $page_template = TMDPOS_PLUGIN_PATH . 'templates/front/pos-viettel-tax.php';
            }

            // Pos Transfer Request
            $query = new WP_Query(array('post_type' => 'page', 'title' => 'Pos Transfer Request'));
            $page = !empty($query->post) ? $query->post : null;
            if ($page && $page->ID == get_the_ID()) {
                $page_template = TMDPOS_PLUGIN_PATH . 'templates/front/pos-transfer-request-list.php';
            }

            // Pos Transfer Request Create
            $query = new WP_Query(array('post_type' => 'page', 'title' => 'Pos Transfer Request Create'));
            $page = !empty($query->post) ? $query->post : null;
            if ($page && $page->ID == get_the_ID()) {
                $page_template = TMDPOS_PLUGIN_PATH . 'templates/front/pos-transfer-request.php';
            }

            $query = new WP_Query(array('post_type' => 'page', 'title' => 'Pos Internal Transfers'));
            $page = !empty($query->post) ? $query->post : null;
            if ($page && $page->ID == get_the_ID()) {
                $page_template = TMDPOS_PLUGIN_PATH . 'templates/front/pos-internal-transfers.php';
            }

            // Pos Return History (lịch sử hoàn hàng)
            $query = new WP_Query(array('post_type' => 'page', 'title' => 'Pos Return History'));
            $page = !empty($query->post) ? $query->post : null;
            if ($page && $page->ID == get_the_ID()) {
                $page_template = TMDPOS_PLUGIN_PATH . 'templates/front/pos-return-history.php';
            }

            // Pos Stock Max Existing (đăng ký max cho sản phẩm đã có mã hàng)
            $query = new WP_Query(array('post_type' => 'page', 'title' => 'Pos Stock Max Existing'));
            $page = !empty($query->post) ? $query->post : null;
            if ($page && $page->ID == get_the_ID()) {
                $page_template = TMDPOS_PLUGIN_PATH . 'templates/front/pos-stock-max-existing.php';
            }

            // Pos Stock Max New (đăng ký max cho sản phẩm mới chưa có mã hàng)
            $query = new WP_Query(array('post_type' => 'page', 'title' => 'Pos Stock Max New'));
            $page = !empty($query->post) ? $query->post : null;
            if ($page && $page->ID == get_the_ID()) {
                $page_template = TMDPOS_PLUGIN_PATH . 'templates/front/pos-stock-max-new.php';
            }

            // Pos Training (đào tạo nhân viên)
            $query = new WP_Query(array('post_type' => 'page', 'title' => 'Pos Training'));
            $page = !empty($query->post) ? $query->post : null;
            if ($page && $page->ID == get_the_ID()) {
                $page_template = TMDPOS_PLUGIN_PATH . 'templates/front/pos-training.php';
            }

            return $page_template;
        }
    }/*class end here Tmdpos_Init*/
}
