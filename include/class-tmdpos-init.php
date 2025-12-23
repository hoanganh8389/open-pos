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

            // add pos menu
            add_action('admin_init', array($this, 'tmdpos_add_pos_screen'));

            // add pos template to poss menu
            add_filter('page_template', array($this, 'tmdpos_screen_template'));


            add_action('admin_init', array($this, 'tmdpos_register_settings'));

            add_action('wp_dashboard_setup', array(__CLASS__, 'dashboard_pos'));
        }

        /**
         * load plugin file
         */
        public function tmdpos_load_file()
        {
            $tmd_pos_pay = TMDPOS_POS_TABLE;
            $tmd_pos_order = TMDPOS_POS_ORDER;
            $tmd_pos_order_products = TMDPOS_POS_ORDER_PRODUCTS;
            $tmd_pos_option = TMDPOS_POS_OPTION;
            $tmd_pos_customer = TMDPOS_POS_CUSTOMER;
            #$tmd_pos_customer_old  = TMDPOS_POS_CUSTOMER_OLD;
            $tmd_pos_version = '1.0.1';
            include_once TMDPOS_PLUGIN_PATH . 'include/pos-gateway.php';
            include_once TMDPOS_PLUGIN_PATH . 'include/function.php';
            include_once TMDPOS_PLUGIN_PATH . 'include/pos-ajax.php';
            include_once TMDPOS_PLUGIN_PATH . 'include/pos-tailwind-ajax.php';
            include_once TMDPOS_PLUGIN_PATH . 'include/class-tmdpos-savedata.php';
            
            // Tích hợp với TGS Shop Management
            if (file_exists(TMDPOS_PLUGIN_PATH . 'include/class-tgs-pos-integration.php')) {
                include_once TMDPOS_PLUGIN_PATH . 'include/class-tgs-pos-integration.php';
            }
            
            // TGS POS Lot Handler
            if (file_exists(TMDPOS_PLUGIN_PATH . 'include/class-tgs-pos-lot-handler.php')) {
                include_once TMDPOS_PLUGIN_PATH . 'include/class-tgs-pos-lot-handler.php';
            }
            
            // TGS POS Expiring Products
            if (file_exists(TMDPOS_PLUGIN_PATH . 'include/class-tgs-pos-expiring-products.php')) {
                include_once TMDPOS_PLUGIN_PATH . 'include/class-tgs-pos-expiring-products.php';
            }
        }
        public function tmd_create_database()
        {
            if (function_exists('tmdpos_run_installers')) {
                tmdpos_run_installers();
                return;
            }

            // Fallback to direct include if helper is unavailable.
            include_once TMDPOS_PLUGIN_PATH . 'pos-install.php';
        }

        /**
         * show menu in admin page
         */
        public function admin_menu()
        {

            // Top-level menu: chỉ hiển thị một mục "Trợ lý POS" trỏ vào màn hình cài đặt tùy chỉnh.
            add_menu_page(
                'BizGPT POS',
                'Trợ lý POS',
                'manage_woocommerce',
                'bizgpt-tmd-pos',
                array($this, 'tmdpos_settings'),
                'dashicons-store',
                54
            );

            // Đăng ký các trang con nhưng KHÔNG hiển thị trong sidebar WordPress.
            // WordPress tự tạo một submenu cho chính slug của menu cha, nên ta ẩn toàn bộ bằng remove_submenu_page.
            add_submenu_page('bizgpt-tmd-pos', 'Cài đặt', 'Settings', 'manage_woocommerce', 'bizgpt-tmd-pos', array($this, 'tmdpos_settings'));
            add_submenu_page('bizgpt-tmd-pos', 'Màn hình POS', 'Màn hình POS', 'manage_woocommerce', home_url('pos-screen'), '');
            add_submenu_page('bizgpt-tmd-pos', 'Báo cáo bán hàng', 'Báo cáo bán hàng', 'manage_woocommerce', 'bizgpt_tmd_pos_salereport', array($this, 'tmdpos_sale_report'));
            add_submenu_page('bizgpt-tmd-pos', 'Báo cáo Forecast', 'Báo cáo Forecast', 'manage_woocommerce', 'bizgpt_tmd_pos_forcastreport', array($this, 'tmdpos_forcast_report'));
            add_submenu_page('bizgpt-tmd-pos', 'Sổ thu chi tổng hợp', 'Sổ thu chi tổng hợp', 'manage_woocommerce', 'bizgpt_tmd_pos_daybook', array($this, 'tmdpos_day_book'));
            add_submenu_page('bizgpt-tmd-pos', 'Sổ thu tiền theo nhân viên', 'Sổ thu tiền theo KH', 'manage_woocommerce', 'bizgpt_tmd_pos_paymentreport', array($this, 'tmdpos_payment_vise_report'));
            add_submenu_page('bizgpt-tmd-pos', 'Tài khoản nhân viên', 'Tài khoản nhân viên', 'manage_woocommerce', 'bizgpt_tmd_pos_user', array($this, 'tmdpos_user'));
            add_submenu_page('bizgpt-tmd-pos', 'Sản phẩm sắp hết hạn', 'Sản phẩm sắp hết hạn', 'manage_woocommerce', 'bizgpt_tmd_pos_expiring', array($this, 'tmdpos_expiring_products'));
            add_submenu_page('bizgpt-tmd-pos', 'Cấu hình phân loại khách hàng', 'Cấu hình phân loại khách hàng', 'manage_options', 'bizgpt-tmd-pos-setting', array($this, 'tmdpos_admin_settings_page'));

        }

        public static function dashboard_pos()
        {
            $my_blog = get_current_blog_id();
            wp_add_dashboard_widget('bizgpt_icon_pos_' . get_current_blog_id(), __('Phần mềm bán hàng', 'bizgpt_hub'), array(__CLASS__, 'bizgpt_my_pos_on_dashboard'), null, $my_blog);

        }

        public function tmdpos_register_settings()
        {
            register_setting(
                'tmdpos_options_group',
                'tmdpos_options'
            );

            add_settings_section(
                'tmdpos_general_section',
                'General Settings',
                null,
                'bizgpt-tmd-pos-setting'
            );

            add_settings_field(
                'tmdpos_list_data',
                'Danh sách phân loại',
                function () {
                    $options = get_option('tmdpos_options');
                    $list_data = isset($options['list_data']) ? $options['list_data'] : '';
                    echo '<textarea name="tmdpos_options[list_data]" rows="5" cols="50">' . esc_textarea($list_data) . '</textarea>';
                    echo '<p class="description">Nhập một danh sách các giá trị, mỗi giá trị một dòng.</p>';
                },
                'bizgpt-tmd-pos-setting',
                'tmdpos_general_section'
            );
        }
        public static function bizgpt_my_pos_on_dashboard($var, $args)
        {
            global $wpdb, $globaldb;
            #$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
            #$hub_id = get_current_blog_id();
            #$hub_domain = $args['args']['domain'];
            $table_name = 'wp_blogs';
            ?>
            <a href="<?php echo home_url() . '/pos-screen/'; ?>" target="_blank" class="button edit-button button-flex"
                style="margin-bottom:10px">
                <span class="dashicons dashicons-printer"></span> PM Bán hàng</a>

            <a href="<?php echo home_url() . '/pos-screen/'; ?>" target="_blank" class="button edit-button button-flex"
                style="margin-bottom:10px">
                <span class="dashicons dashicons-chart-pie"></span> Báo cáo bán hàng</a>

        <?
        }

        public function tmdpos_admin_settings_page()
        {
            ?>
            <div class="wrap">
                <h1>TMDPOS Settings</h1>
                <form method="post" action="options.php">
                    <?php
                    settings_fields('tmdpos_options_group');
                    do_settings_sections('bizgpt-tmd-pos-setting');
                    ?>
                    <p class="submit">
                        <input type="submit" class="button-primary" value="Lưu thay đổi">
                    </p>
                </form>
            </div>
            <?php
        }





        public function tmdpos_admin_dashboard()
        {
            include_once TMDPOS_PLUGIN_PATH . 'templates/pos-report/dashboard.php';
        }

        public function tmdpos_settings()
        {
            include_once TMDPOS_PLUGIN_PATH . 'templates/admin-setting/pos-settings-tab.php';
        }

        public function tmdpos_scrren()
        {
            return home_url('pos-screen');
        }

        public function tmdpos_sale_report()
        {
            include_once TMDPOS_PLUGIN_PATH . 'templates/pos-report/sale-report.php';
            ;
        }

        public function tmdpos_forcast_report()
        {
            include_once TMDPOS_PLUGIN_PATH . 'templates/pos-report/forecast-report.php';
        }

        public function tmdpos_day_book()
        {
            include_once TMDPOS_PLUGIN_PATH . 'templates/pos-report/day-book.php';
        }

        public function tmdpos_payment_vise_report()
        {
            include_once TMDPOS_PLUGIN_PATH . 'templates/pos-report/payment-vise-report.php';
        }

        public function tmdpos_user()
        {
            include_once TMDPOS_PLUGIN_PATH . 'templates/pos-user/pos-user.php';
        }

        public function tmdpos_expiring_products(){
            include_once TMDPOS_PLUGIN_PATH . 'templates/pos-report/expiring-products.php';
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
                        'bizgpt-tmd-pos_page_bizgpt-tmd-pos', // fallback wp-admin?id style
                        'bizgpt-tmd-pos_page_bizgpt_tmd_pos_salereport',
                        'bizgpt-tmd-pos_page_bizgpt_tmd_pos_forcastreport',
                        'bizgpt-tmd-pos_page_bizgpt_tmd_pos_daybook',
                        'bizgpt-tmd-pos_page_bizgpt_tmd_pos_paymentreport',
                        'bizgpt-tmd-pos_page_bizgpt_tmd_pos_user',
                        'bizgpt-tmd-pos_page_bizgpt_tmd_pos_expiring',
                        'bizgpt-tmd-pos_page_bizgpt-tmd-pos-setting',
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
                    'bizgpt_tmd_pos_forcastreport',
                    'bizgpt_tmd_pos_daybook',
                    'bizgpt_tmd_pos_paymentreport',
                    'bizgpt_tmd_pos_user',
                    'bizgpt_tmd_pos_expiring',
                    'bizgpt-tmd-pos-setting',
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
            // style
            wp_enqueue_style('tmdpos-front', TMDPOS_PLUGIN_URL . 'assets/css/pos-front-2.css');
            wp_enqueue_style('tmdpos-datatable', TMDPOS_PLUGIN_URL . 'assets/css/data-table.min.css');
            wp_enqueue_style('tmdpos-fontawesome', TMDPOS_PLUGIN_URL . 'assets/css/font-awesome.min.css');
            wp_enqueue_style('tmdpos-datetime', TMDPOS_PLUGIN_URL . 'assets/css/data-table-datetime.css');
            wp_enqueue_style('tmdpos-autocomplete', TMDPOS_PLUGIN_URL . 'assets/css/autocomplete.min.css');
            wp_enqueue_style('tmdpos-owl-carousel', TMDPOS_PLUGIN_URL . 'assets/css/owl.carousel.min.css');
            wp_enqueue_style('tmdpos-owl-carousel2', TMDPOS_PLUGIN_URL . 'assets/css/owl.carousel.default.min.css');

            wp_enqueue_style('tmdpos-bootstrap', 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css', array(), '5.3.3');

            // script
            wp_enqueue_script('tmdpos-front-script', TMDPOS_PLUGIN_URL . 'assets/js/front-script.js', array('jquery'));
            wp_enqueue_script('tmdpos-datatable-js', TMDPOS_PLUGIN_URL . 'assets/js/data-table.min.js', array('jquery'), '');
            wp_enqueue_script('tmdpos-datetime-js', TMDPOS_PLUGIN_URL . 'assets/js/datatable-datetime.js', array('jquery'), '');
            wp_enqueue_script('tmdpos-moment-js', TMDPOS_PLUGIN_URL . 'assets/js/datatable-moment.js', array('jquery'), '');
            wp_enqueue_script('tmdpos-button-js', TMDPOS_PLUGIN_URL . 'assets/js/datatable-button.min.js', array('jquery'), '');
            wp_enqueue_script('tmdpos-print-js', TMDPOS_PLUGIN_URL . 'assets/js/datatable-print.min.js', array('jquery'), '');
            wp_enqueue_script('tmdpos-html5-js', TMDPOS_PLUGIN_URL . 'assets/js/datatable-html5.js', array('jquery'), '');
            wp_enqueue_script('tmdpos-jsbarcode-js', TMDPOS_PLUGIN_URL . 'assets/js/jsbarcode.min.js', array('jquery'));
            wp_enqueue_script('tmdpos-autocomplete-js', TMDPOS_PLUGIN_URL . 'assets/js/autocomplete.min.js', array('jquery'), '');
            wp_enqueue_script('tmdpos-owl-carousel', TMDPOS_PLUGIN_URL . 'assets/js/owl.carousel.min.js', array('jquery'), '');
            wp_enqueue_script('tmdpos-bootstrap', 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js', array('jquery'), '5.3.3', true);

            // ajax
            wp_enqueue_script('tmdpos-ajax', TMDPOS_PLUGIN_URL . 'assets/js/ajax.js?v=1', array('jquery'));
            wp_localize_script('tmdpos-ajax', 'tmd_ajax_url', array('ajax_url' => admin_url('admin-ajax.php')));
            
            // TGS POS Lot Handler
            if (file_exists(TMDPOS_PLUGIN_PATH . 'assets/js/tgs-pos-lot-handler.js')) {
                wp_enqueue_script('tgs-pos-lot-handler', TMDPOS_PLUGIN_URL . 'assets/js/tgs-pos-lot-handler.js', array('jquery', 'tmdpos-ajax'), '1.0.0', true);
                wp_localize_script('tgs-pos-lot-handler', 'tgsPosAjax', array(
                    'ajax_url' => admin_url('admin-ajax.php'),
                    'nonce' => wp_create_nonce('tgs_pos_nonce')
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

        /*tmd pos screen*/
        public function tmdpos_add_pos_screen()
        {
            $query = new WP_Query(array('post_type' => 'page', 'title' => 'Pos Screen'));
            $page = !empty($query->post) ? $query->post->post_title : '';

            if ($page !== 'Pos Screen') {
                $pos_page = array(
                    'post_type' => 'page',
                    'post_title' => 'Pos Screen',
                    'post_content' => '',
                    'post_status' => 'publish',
                    'post_author' => 1,
                );
                wp_insert_post($pos_page);
            }

            $query = new WP_Query(array('post_type' => 'page', 'title' => 'Pos Orders'));
            $page = !empty($query->post) ? $query->post->post_title : '';
            if ($page !== 'Pos Orders') {
                $pos_page = array(
                    'post_type' => 'page',
                    'post_title' => 'Pos Orders',
                    'post_content' => '',
                    'post_status' => 'publish',
                    'post_author' => 1,
                );
                wp_insert_post($pos_page);
            }

            $query = new WP_Query(array('post_type' => 'page', 'title' => 'Pos Customer'));
            $page = !empty($query->post) ? $query->post->post_title : '';
            if ($page !== 'Pos Customer') {
                $pos_page = array(
                    'post_type' => 'page',
                    'post_title' => 'Pos Customer',
                    'post_content' => '',
                    'post_status' => 'publish',
                    'post_author' => 1,
                );
                wp_insert_post($pos_page);
            }

            $query = new WP_Query(array('post_type' => 'page', 'title' => 'Pos Products'));
            $page = !empty($query->post) ? $query->post->post_title : '';
            if ($page !== 'Pos Products') {
                $pos_page = array(
                    'post_type' => 'page',
                    'post_title' => 'Pos Products',
                    'post_content' => '',
                    'post_status' => 'publish',
                    'post_author' => 1,
                );
                wp_insert_post($pos_page);
            }

            $query = new WP_Query(array('post_type' => 'page', 'title' => 'Pos Expiring'));
            $page = !empty($query->post) ? $query->post->post_title : '';
            if ($page !== 'Pos Expiring') {
                $pos_page = array(
                    'post_type' => 'page',
                    'post_title' => 'Pos Expiring',
                    'post_content' => '',
                    'post_status' => 'publish',
                    'post_author' => 1,
                );
                wp_insert_post($pos_page);
            }

            $query = new WP_Query(array('post_type' => 'page', 'title' => 'Pos Reports'));
            $page = !empty($query->post) ? $query->post->post_title : '';
            if ($page !== 'Pos Reports') {
                $pos_page = array(
                    'post_type' => 'page',
                    'post_title' => 'Pos Reports',
                    'post_content' => '',
                    'post_status' => 'publish',
                    'post_author' => 1,
                );
                wp_insert_post($pos_page);
            }

            // pros print
            $query = new WP_Query(array('post_type' => 'page', 'title' => 'Pos Screen Print'));
            $page = !empty($query->post) ? $query->post->post_title : '';

            if ($page !== 'Pos Screen Print') {
                $page_content = '<h1>Welcome to POS Screen</h1>';
                $pos_page = array(
                    'post_type' => 'page',
                    'post_title' => 'Pos Screen Print',
                    'post_content' => $page_content,
                    'post_status' => 'publish',
                    'post_author' => 1,
                );
                wp_insert_post($pos_page);
            }
        }

        /*assign pos template to pos screen*/
        public function tmdpos_screen_template($page_template)
        {

            ///

            $query = new WP_Query(array('post_type' => 'page', 'title' => 'Pos'));
            $page = !empty($query->post) ? $query->post->post_title : '';
            $pageid = !empty($page) && $page == 'Pos' ? $query->post->ID : '';

            if ($pageid == get_the_ID()) {
                $page_template = TMDPOS_PLUGIN_PATH . 'templates/front/pos-view.php';
            }

            //
            $query = new WP_Query(array('post_type' => 'page', 'title' => 'Pos Screen'));
            $page = !empty($query->post) ? $query->post->post_title : '';
            $pageid = !empty($page) && $page == 'Pos Screen' ? $query->post->ID : '';

            if ($pageid == get_the_ID()) {
                $page_template = TMDPOS_PLUGIN_PATH . 'templates/front/pos-view.php';
            }

            $query = new WP_Query(array('post_type' => 'page', 'title' => 'Pos Orders'));
            $page = !empty($query->post) ? $query->post->post_title : '';
            $pageid = !empty($page) && $page == 'Pos Orders' ? $query->post->ID : '';

            if ($pageid == get_the_ID()) {
                $page_template = TMDPOS_PLUGIN_PATH . 'templates/front/pos-orders.php';
            }

            $query = new WP_Query(array('post_type' => 'page', 'title' => 'Pos Customer'));
            $page = !empty($query->post) ? $query->post->post_title : '';
            $pageid = !empty($page) && $page == 'Pos Customer' ? $query->post->ID : '';

            if ($pageid == get_the_ID()) {
                $page_template = TMDPOS_PLUGIN_PATH . 'templates/front/pos-customer.php';
            }

            $query = new WP_Query(array('post_type' => 'page', 'title' => 'Pos Products'));
            $page = !empty($query->post) ? $query->post->post_title : '';
            $pageid = !empty($page) && $page == 'Pos Products' ? $query->post->ID : '';

            if ($pageid == get_the_ID()) {
                $page_template = TMDPOS_PLUGIN_PATH . 'templates/front/pos-product.php';
            }

            $query = new WP_Query(array('post_type' => 'page', 'title' => 'Pos Expiring'));
            $page = !empty($query->post) ? $query->post->post_title : '';
            $pageid = !empty($page) && $page == 'Pos Expiring' ? $query->post->ID : '';

            if ($pageid == get_the_ID()) {
                $page_template = TMDPOS_PLUGIN_PATH . 'templates/front/pos-expiring.php';
            }

            $query = new WP_Query(array('post_type' => 'page', 'title' => 'Pos Reports'));
            $page = !empty($query->post) ? $query->post->post_title : '';
            $pageid = !empty($page) && $page == 'Pos Reports' ? $query->post->ID : '';

            if ($pageid == get_the_ID()) {
                $page_template = TMDPOS_PLUGIN_PATH . 'templates/front/pos-report.php';
            }

            // pos print

            $query = new WP_Query(array('post_type' => 'page', 'title' => 'Pos Screen Print'));
            $page = !empty($query->post) ? $query->post->post_title : '';
            $pageid = !empty($page) && $page == 'Pos Screen Print' ? $query->post->ID : '';

            if ($pageid == get_the_ID()) {
                $page_template = TMDPOS_PLUGIN_PATH . 'templates/front/pos-print.php';
            }

            return $page_template;
        }
    }/*class end here Tmdpos_Init*/
}