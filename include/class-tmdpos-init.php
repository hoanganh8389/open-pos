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

            // Nhận báo cáo "vì sao vừa bị đá khỏi phiên" (xem tgs_pos_log_logout_reason)
            add_action('wp_ajax_tgs_pos_log_logout_reason', array($this, 'tgs_pos_log_logout_reason'));
            add_action('wp_ajax_nopriv_tgs_pos_log_logout_reason', array($this, 'tgs_pos_log_logout_reason'));

            // add pos menu
            add_action('admin_init', array($this, 'tmdpos_add_pos_screen'));

            /*
             * TẠO TRANG CẢ Ở FRONT-END.
             *
             * tmdpos_add_pos_screen() chỉ chạy ở admin_init. Shop chỉ vào POS
             * ở front-end nên hàm đó không bao giờ chạy, và trang mới không
             * được tạo — bấm menu ra trang trắng. Đã dính đúng lỗi này.
             *
             * Không gọi lại cả hàm kia ở front-end vì nó truy vấn hàng chục
             * lần mỗi request. Chỉ bảo đảm những trang THÊM SAU, và có cờ
             * option chặn: đã tạo rồi thì chỉ tốn đúng một lần đọc option.
             */
            add_action('init', array($this, 'tgs_pos_ensure_new_pages'), 20);

            // Redirect POS admin page to frontend POS
            add_action('admin_init', array($this, 'tmdpos_redirect_pos_admin_page'));

            // add pos template to poss menu
            add_filter('page_template', array($this, 'tmdpos_screen_template'));

            // POS không còn tạo đơn hàng WooCommerce (thanh toán QR do plugin
            // thanh-toan-chuyen-khoan quản lý), nên filter tắt email "New Order"
            // của WooCommerce đã được gỡ bỏ.

            // Bỏ các hook không cần thiết
        }

        /**
         * load plugin file
         */
        public function tmdpos_load_file()
        {
            // Nguồn giá duy nhất của POS (bảng giá theo website) — nạp TRƯỚC
            // vì global-products và các AJAX khác đều lấy giá qua lớp này.
            if (file_exists(TMDPOS_PLUGIN_PATH . 'functions/class-tgs-pos-price-list.php')) {
                include_once TMDPOS_PLUGIN_PATH . 'functions/class-tgs-pos-price-list.php';
            }

            // Load AJAX handlers mới (chỉ dùng TGS Shop Management)
            if (file_exists(TMDPOS_PLUGIN_PATH . 'functions/class-tgs-pos-global-products.php')) {
                include_once TMDPOS_PLUGIN_PATH . 'functions/class-tgs-pos-global-products.php';
            }
            if (file_exists(TMDPOS_PLUGIN_PATH . 'functions/class-tgs-pos-stock-report-service.php')) {
                include_once TMDPOS_PLUGIN_PATH . 'functions/class-tgs-pos-stock-report-service.php';
            }
            if (file_exists(TMDPOS_PLUGIN_PATH . 'functions/class-tgs-pos-money.php')) {
                include_once TMDPOS_PLUGIN_PATH . 'functions/class-tgs-pos-money.php';
            }
            if (file_exists(TMDPOS_PLUGIN_PATH . 'functions/ajax/class-tgs-pos-ajax-stock-report.php')) {
                include_once TMDPOS_PLUGIN_PATH . 'functions/ajax/class-tgs-pos-ajax-stock-report.php';
            }
            if (file_exists(TMDPOS_PLUGIN_PATH . 'functions/class-tgs-pos-bctk-sales-service.php')) {
                include_once TMDPOS_PLUGIN_PATH . 'functions/class-tgs-pos-bctk-sales-service.php';
            }
            if (file_exists(TMDPOS_PLUGIN_PATH . 'functions/ajax/class-tgs-pos-ajax-bctk-sales.php')) {
                include_once TMDPOS_PLUGIN_PATH . 'functions/ajax/class-tgs-pos-ajax-bctk-sales.php';
            }
            // Trả lại tiền cho khách (phiếu hoàn không đổi trả) — mirror "Trả tiền nhà cung cấp" HTsoft.
            if (file_exists(TMDPOS_PLUGIN_PATH . 'functions/class-tgs-pos-return-payment.php')) {
                include_once TMDPOS_PLUGIN_PATH . 'functions/class-tgs-pos-return-payment.php';
            }
            if (file_exists(TMDPOS_PLUGIN_PATH . 'functions/class-tgs-pos-sales-collection-service.php')) {
                include_once TMDPOS_PLUGIN_PATH . 'functions/class-tgs-pos-sales-collection-service.php';
            }
            if (file_exists(TMDPOS_PLUGIN_PATH . 'functions/ajax/class-tgs-pos-ajax-sales-collection.php')) {
                include_once TMDPOS_PLUGIN_PATH . 'functions/ajax/class-tgs-pos-ajax-sales-collection.php';
            }
            if (file_exists(TMDPOS_PLUGIN_PATH . 'functions/class-tgs-pos-category-sales-service.php')) {
                include_once TMDPOS_PLUGIN_PATH . 'functions/class-tgs-pos-category-sales-service.php';
            }
            if (file_exists(TMDPOS_PLUGIN_PATH . 'functions/ajax/class-tgs-pos-ajax-category-sales.php')) {
                include_once TMDPOS_PLUGIN_PATH . 'functions/ajax/class-tgs-pos-ajax-category-sales.php';
            }

            if (file_exists(TMDPOS_PLUGIN_PATH . 'functions/ajax/class-tgs-pos-ajax-product.php')) {
                include_once TMDPOS_PLUGIN_PATH . 'functions/ajax/class-tgs-pos-ajax-product.php';
            }

            if (file_exists(TMDPOS_PLUGIN_PATH . 'functions/ajax/class-tgs-pos-ajax-order.php')) {
                include_once TMDPOS_PLUGIN_PATH . 'functions/ajax/class-tgs-pos-ajax-order.php';
            }
            /*
             * Polling VietinBank API ngay sau khi QR hiện — tự settle khi có
             * GD VietinBank khớp bill_code + amount. Nạp SAU ajax-order vì
             * class này gọi TTCK_Payments::settle() + TTCK_VietinBank_API.
             */
            if (file_exists(TMDPOS_PLUGIN_PATH . 'functions/ajax/class-tgs-pos-vietinbank-check.php')) {
                include_once TMDPOS_PLUGIN_PATH . 'functions/ajax/class-tgs-pos-vietinbank-check.php';
            }
            /*
             * Tab Quản lý giao dịch thanh toán trong POS — — liệt kê GD VietinBank
             * theo khoảng ngày + phân trang. Tái sử dụng TTCK_VietinBank_API.
             */
            if (file_exists(TMDPOS_PLUGIN_PATH . 'functions/ajax/class-tgs-pos-vietinbank-transactions.php')) {
                include_once TMDPOS_PLUGIN_PATH . 'functions/ajax/class-tgs-pos-vietinbank-transactions.php';
            }

            /*
             * Quà tặng ngoài chờ kế toán duyệt — cổng option theo mã phiếu +
             * chốt server-side + AJAX gửi/duyệt. Nạp gate TRƯỚC ajax handler
             * vì handler gọi thẳng class đó (không qua include_once riêng).
             * Xem docs/quà-tặng-ngoài-cho-ke-toan-duyet.md (nếu có) hoặc
             * class-tgs-pos-accountant-gate.php ở đầu file.
             */
            if (file_exists(TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-accountant-gate.php')) {
                include_once TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-accountant-gate.php';
            }
            if (file_exists(TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-gift-order-gate.php')) {
                include_once TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-gift-order-gate.php';
            }
            if (file_exists(TMDPOS_PLUGIN_PATH . 'functions/ajax/class-tgs-pos-ajax-gift-approval.php')) {
                include_once TMDPOS_PLUGIN_PATH . 'functions/ajax/class-tgs-pos-ajax-gift-approval.php';
            }

            // Gửi bill bán hàng vào nhóm Zalo sau màn review gửi thuế — cấu hình
            // theo shop nằm ở tgs_audit_log (menu Quản trị → Gửi Zalo theo sự kiện).
            if (file_exists(TMDPOS_PLUGIN_PATH . 'functions/ajax/class-tgs-pos-ajax-sale-bill-zalo.php')) {
                include_once TMDPOS_PLUGIN_PATH . 'functions/ajax/class-tgs-pos-ajax-sale-bill-zalo.php';
            }
            // Cổng ra đơn: khung giờ bán + bán trên di động (chặn ở save_order)
            if (file_exists(TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-sale-guard.php')) {
                include_once TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-sale-guard.php';
            }
            // Quyền "Hoàn hàng (không đổi trả)" theo chức vụ (tgs-multisite-hierarchy)
            if (file_exists(TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-return-permission.php')) {
                include_once TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-return-permission.php';
            }
            // Nhân viên bấm "Đã thanh toán" trên modal QR → báo nhóm Zalo của shop
            if (file_exists(TMDPOS_PLUGIN_PATH . 'functions/class-tgs-pos-qr-manual-confirm.php')) {
                include_once TMDPOS_PLUGIN_PATH . 'functions/class-tgs-pos-qr-manual-confirm.php';
            }

            // Tra khách xuyên shop khi tìm trong shop không ra — xem
            // tgs_shop_management/docs/lich-su-mua-hang-toan-he-thong.md
            if (file_exists(TMDPOS_PLUGIN_PATH . 'functions/ajax/class-tgs-pos-ajax-global-customer.php')) {
                include_once TMDPOS_PLUGIN_PATH . 'functions/ajax/class-tgs-pos-ajax-global-customer.php';
            }

            // Tra tên công ty + địa chỉ theo mã số thuế (màn gửi hoá đơn thuế)
            if (file_exists(TMDPOS_PLUGIN_PATH . 'functions/ajax/class-tgs-pos-ajax-tax-lookup.php')) {
                include_once TMDPOS_PLUGIN_PATH . 'functions/ajax/class-tgs-pos-ajax-tax-lookup.php';
            }

            // Đọc nhật ký + dựng bảng xếp hạng cho màn shop tự xem
            if (file_exists(TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-activity-stats.php')) {
                include_once TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-activity-stats.php';
            }

            // Ghi vet da xem huong dan lan dau (option cua shop)
            if (file_exists(TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-onboarding.php')) {
                include_once TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-onboarding.php';
            }

            // Nhận lô sự kiện trình duyệt gửi lên (tìm hàng, mở lại đơn cũ)
            if (file_exists(TMDPOS_PLUGIN_PATH . 'functions/ajax/class-tgs-pos-ajax-activity-beacon.php')) {
                include_once TMDPOS_PLUGIN_PATH . 'functions/ajax/class-tgs-pos-ajax-activity-beacon.php';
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
            if (file_exists(TMDPOS_PLUGIN_PATH . 'functions/ajax/class-tgs-pos-ajax-adjustment-export.php')) {
                include_once TMDPOS_PLUGIN_PATH . 'functions/ajax/class-tgs-pos-ajax-adjustment-export.php';
            }
            if (file_exists(TMDPOS_PLUGIN_PATH . 'functions/class-tgs-pos-money-transfer-service.php')) {
                include_once TMDPOS_PLUGIN_PATH . 'functions/class-tgs-pos-money-transfer-service.php';
            }
            if (file_exists(TMDPOS_PLUGIN_PATH . 'functions/ajax/class-tgs-pos-ajax-money-transfer.php')) {
                include_once TMDPOS_PLUGIN_PATH . 'functions/ajax/class-tgs-pos-ajax-money-transfer.php';
            }

            // CHUYỂN QUỸ đồng bộ HTsoft (CHUYENTIENSHOWROOM) — bảng global riêng, độc lập quỹ két cũ
            if (file_exists(TMDPOS_PLUGIN_PATH . 'functions/class-tgs-pos-cash-transfer-service.php')) {
                include_once TMDPOS_PLUGIN_PATH . 'functions/class-tgs-pos-cash-transfer-service.php';
            }
            if (file_exists(TMDPOS_PLUGIN_PATH . 'functions/ajax/class-tgs-pos-ajax-cash-transfer.php')) {
                include_once TMDPOS_PLUGIN_PATH . 'functions/ajax/class-tgs-pos-ajax-cash-transfer.php';
            }

            // TGS POS Quản lý quỹ két — sổ tiền mặt riêng của từng shop
            if (file_exists(TMDPOS_PLUGIN_PATH . 'functions/class-tgs-pos-cash-fund-service.php')) {
                include_once TMDPOS_PLUGIN_PATH . 'functions/class-tgs-pos-cash-fund-service.php';
            }
            if (file_exists(TMDPOS_PLUGIN_PATH . 'functions/ajax/class-tgs-pos-ajax-cash-fund.php')) {
                include_once TMDPOS_PLUGIN_PATH . 'functions/ajax/class-tgs-pos-ajax-cash-fund.php';
            }
            // MỞ LẠI menu "Quỹ tiền" — bật cả hệ thống. Cần CẢ 2 flag:
            //   money_section: hiện SECTION "Quỹ tiền" (gồm Chuyển quỹ + Quản lý quỹ)
            //   cash_fund:     hiện MỤC "Quản lý quỹ" (sổ quỹ két)
            // Xoá 2 dòng này (hoặc đổi sang update_option per-shop) để ẩn lại.
            add_filter('tgs_pos_money_section_enabled', '__return_true');
            add_filter('tgs_pos_cash_fund_enabled', '__return_true');

            // Fake tồn kho cho người test — có mật khẩu chặn, xem đầu file
            if (file_exists(TMDPOS_PLUGIN_PATH . 'functions/ajax/class-tgs-pos-ajax-fake-stock.php')) {
                include_once TMDPOS_PLUGIN_PATH . 'functions/ajax/class-tgs-pos-ajax-fake-stock.php';
            }

            // CÔNG CỤ TẠM (giai đoạn thử nghiệm): sửa hình thức thanh toán của
            // một phiếu thu, có mật khẩu chặn. Cách gỡ ghi ở đầu file đó.
            if (file_exists(TMDPOS_PLUGIN_PATH . 'functions/ajax/class-tgs-pos-ajax-receipt-method.php')) {
                include_once TMDPOS_PLUGIN_PATH . 'functions/ajax/class-tgs-pos-ajax-receipt-method.php';
            }

            // Chống ra trùng đơn: lúc bấm Thanh toán so tổng tiền với đơn bán gần nhất.
            // Đầu nhận cho bộ hẹn giờ TGS Cron (hosting ngoài gọi sang) — docs/tgs-cron-hosting.md
            if (file_exists(TMDPOS_PLUGIN_PATH . 'functions/class-tgs-pos-cron-api.php')) {
                include_once TMDPOS_PLUGIN_PATH . 'functions/class-tgs-pos-cron-api.php';
            }
            if (file_exists(TMDPOS_PLUGIN_PATH . 'functions/ajax/class-tgs-pos-ajax-shelf-layout.php')) {
                include_once TMDPOS_PLUGIN_PATH . 'functions/ajax/class-tgs-pos-ajax-shelf-layout.php';
            }
            if (file_exists(TMDPOS_PLUGIN_PATH . 'functions/ajax/class-tgs-pos-ajax-dup-sale-guard.php')) {
                include_once TMDPOS_PLUGIN_PATH . 'functions/ajax/class-tgs-pos-ajax-dup-sale-guard.php';
            }

            // Chốt ca cuối ngày: "Cố chốt vì không gửi thuế được" → phát sự kiện cho Zalo nhóm của shop.
            if (file_exists(TMDPOS_PLUGIN_PATH . 'functions/ajax/class-tgs-pos-ajax-shift-close.php')) {
                include_once TMDPOS_PLUGIN_PATH . 'functions/ajax/class-tgs-pos-ajax-shift-close.php';
            }

            // Chuyển dòng hàng qua lại giữa bill chính và bill Z (màn gửi thuế).
            // Xem docs/bill-z-va-hang-tang.md.
            if (file_exists(TMDPOS_PLUGIN_PATH . 'functions/class-tgs-pos-promo-split-service.php')) {
                include_once TMDPOS_PLUGIN_PATH . 'functions/class-tgs-pos-promo-split-service.php';
            }
            if (file_exists(TMDPOS_PLUGIN_PATH . 'functions/ajax/class-tgs-pos-ajax-promo-split.php')) {
                include_once TMDPOS_PLUGIN_PATH . 'functions/ajax/class-tgs-pos-ajax-promo-split.php';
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
            $pos_pages = array(
                'pos',
                'pos-dashboard',
                'pos-customers',
                'pos-orders',
                'pos-selling-policies',
                'pos-settings',
                'pos-shop-theme',
                'pos-shelf-layout',
                'pos-viettel-tax',
                'pos-transfer-request',
                'pos-transfer-request-create',
                'pos-adjustment-export',
                'pos-adjustment-export-create',
'pos-internal-transfers',
                'pos-money-transfer',
                'pos-money-transfer-create',
                'pos-return-history',
                'pos-stock-report',
                'pos-stock-ledger',
                'pos-stock-card',
                'pos-internal-transfer-report',
                'pos-cskh-log',
                'pos-sales-report',
                'pos-sales-summary',
                'pos-sales-collection-report',
                'pos-category-sales-report',
                'pos-daily-sales-report',
                'pos-cash-fund',
                'pos-stock-max-existing',
                'pos-stock-max-new',
                'pos-expiring',
                'pos-training',
                'pos-activity-log',
                'pos-customer-lookup',
                'pos-vietinbank-transactions',
            );

            if (is_page($pos_pages)) {
                wp_add_inline_style('wp-block-library', '
                    #bizchat-float-btn,
                    #button-contact-vr,
                    .bizcity-float-widget,
                    #bizcity-float-widget {
                        display: none !important;
                    }
                ');

                // Cỡ chữ & phông chữ theo máy (Thiết lập → Cài đặt). Nạp ở <head> để zoom áp trước khi vẽ.
                $tfs = TMDPOS_PLUGIN_PATH . 'assets/js/pos-font-scale.js';
                if (file_exists($tfs)) {
                    wp_enqueue_script('tmdpos-font-scale', TMDPOS_PLUGIN_URL . 'assets/js/pos-font-scale.js', array(), (string) filemtime($tfs), false);
                }

                // Tự tải lại trang POS định kỳ (bộ đếm + modal đếm ngược, chỉ hỏi khi đang rảnh).
                $tar = TMDPOS_PLUGIN_PATH . 'assets/js/pos-auto-reload.js';
                if (file_exists($tar)) {
                    wp_enqueue_script('tmdpos-auto-reload', TMDPOS_PLUGIN_URL . 'assets/js/pos-auto-reload.js', array(), (string) filemtime($tar), true);
                    wp_localize_script('tmdpos-auto-reload', 'TgsPosAutoReload', array(
                        'minutes' => (float) apply_filters('tgs_pos_auto_reload_minutes', 120),
                    ));
                }

                // Thông báo NỀN phiếu chuyển kho: chạy trên MỌI trang POS (kể cả bán hàng).
                $ttn = TMDPOS_PLUGIN_PATH . 'assets/js/pos-transfer-notify.js';
                if (file_exists($ttn)) {
                    wp_enqueue_script('tmdpos-transfer-notify', TMDPOS_PLUGIN_URL . 'assets/js/pos-transfer-notify.js', array(), (string) filemtime($ttn), true);
                    // Chỉ QUÉT khi shop này được BẬT ở trang cấu hình (menu Quản trị → Quét
                    // chuyển kho HTsoft). Mặc định TẮT -> JS không poll. Kiểm soát tải per-shop.
                    $ttn_enabled = class_exists('TGS_POS_Transfer_Poll')
                        ? (TGS_POS_Transfer_Poll::is_enabled() ? 1 : 0)
                        : 0;
                    wp_localize_script('tmdpos-transfer-notify', 'TgsPosTransferNotify', array(
                        'ajaxUrl'  => admin_url('admin-ajax.php'),
                        'nonce'    => wp_create_nonce('tmd_pos_nonce'),
                        'enabled'  => $ttn_enabled,
                    ));
                }
            }

            // Enqueue assets cho Stock Max Existing page
            if (is_page('pos-stock-max-existing')) {
                wp_enqueue_style('tmdpos-stock-max-css', TMDPOS_PLUGIN_URL . 'assets/css/pos-stock-max.css', array(), (string) filemtime(TMDPOS_PLUGIN_PATH . 'assets/css/pos-stock-max.css'));
                wp_enqueue_script('tmdpos-stock-max-js', TMDPOS_PLUGIN_URL . 'assets/js/pos-stock-max.js', array('jquery'), (string) filemtime(TMDPOS_PLUGIN_PATH . 'assets/js/pos-stock-max.js'), true);

                wp_localize_script('tmdpos-stock-max-js', 'TgsPosSmr', array(
                    'ajaxUrl' => admin_url('admin-ajax.php'),
                    'nonce' => wp_create_nonce('tmd_pos_nonce'),
                    'currentBlogId' => get_current_blog_id(),
                ));
            }

            // Enqueue assets cho Stock Max New page
            if (is_page('pos-stock-max-new')) {
                wp_enqueue_style('tmdpos-stock-max-css', TMDPOS_PLUGIN_URL . 'assets/css/pos-stock-max.css', array(), (string) filemtime(TMDPOS_PLUGIN_PATH . 'assets/css/pos-stock-max.css'));
                wp_enqueue_script('tmdpos-stock-max-new-js', TMDPOS_PLUGIN_URL . 'assets/js/pos-stock-max-new.js', array('jquery'), (string) filemtime(TMDPOS_PLUGIN_PATH . 'assets/js/pos-stock-max-new.js'), true);

                wp_localize_script('tmdpos-stock-max-new-js', 'TgsPosSmrNew', array(
                    'ajaxUrl' => admin_url('admin-ajax.php'),
                    'nonce' => wp_create_nonce('tmd_pos_nonce'),
                    'currentBlogId' => get_current_blog_id(),
                ));
            }

            if (is_page('pos-stock-report')) {
                wp_enqueue_script('tmdpos-stock-report-js', TMDPOS_PLUGIN_URL . 'assets/js/pos-stock-report.js', array(), (string) filemtime(TMDPOS_PLUGIN_PATH . 'assets/js/pos-stock-report.js'), true);
                wp_localize_script('tmdpos-stock-report-js', 'posStockReport', array(
                    'ajaxUrl' => admin_url('admin-ajax.php'),
                    'nonce' => wp_create_nonce('tmd_pos_nonce'),
                ));
            }
            if (is_page(array('pos-stock-ledger', 'pos-cskh-log', 'pos-sales-report', 'pos-sales-summary'))) {
                // SheetJS để "Trợ giúp đối soát" (màn Báo cáo bán hàng) đọc file Excel HTsoft.
                wp_enqueue_script('sheetjs-style', 'https://cdn.jsdelivr.net/npm/xlsx-js-style@1.2.0/dist/xlsx.bundle.js', array(), '1.2.0', true);
                // Modal "Trả lại tiền cho khách" (phiếu hoàn còn nợ) — nạp TRƯỚC reports để nút hiện ngay.
                wp_enqueue_script('tmdpos-return-payment-js', TMDPOS_PLUGIN_URL . 'assets/js/pos-return-payment-modal.js', array(), (string) filemtime(TMDPOS_PLUGIN_PATH . 'assets/js/pos-return-payment-modal.js'), true);
                wp_enqueue_script('tmdpos-bctk-reports-js', TMDPOS_PLUGIN_URL . 'assets/js/pos-bctk-reports.js', array('sheetjs-style', 'tmdpos-return-payment-js'), (string) filemtime(TMDPOS_PLUGIN_PATH . 'assets/js/pos-bctk-reports.js'), true);
                wp_localize_script('tmdpos-bctk-reports-js', 'posBctkReports', array(
                    'ajaxUrl' => admin_url('admin-ajax.php'),
                    'nonce' => wp_create_nonce('tmd_pos_nonce'),
                ));
            }
            if (is_page('pos-sales-collection-report')) {
                wp_enqueue_script('tmdpos-sales-collection-report-js', TMDPOS_PLUGIN_URL . 'assets/js/pos-sales-collection-report.js', array(), (string) filemtime(TMDPOS_PLUGIN_PATH . 'assets/js/pos-sales-collection-report.js'), true);
            }
            if (is_page('pos-category-sales-report')) {
                wp_enqueue_style('tmdpos-category-sales-report-css', TMDPOS_PLUGIN_URL . 'assets/css/pos-category-sales-report.css', array(), (string) filemtime(TMDPOS_PLUGIN_PATH . 'assets/css/pos-category-sales-report.css'));
                wp_enqueue_script('tmdpos-category-sales-report-js', TMDPOS_PLUGIN_URL . 'assets/js/pos-category-sales-report.js', array(), (string) filemtime(TMDPOS_PLUGIN_PATH . 'assets/js/pos-category-sales-report.js'), true);
            }
            if (is_page('pos-daily-sales-report')) {
                wp_enqueue_style('tmdpos-category-sales-report-css', TMDPOS_PLUGIN_URL . 'assets/css/pos-category-sales-report.css', array(), (string) filemtime(TMDPOS_PLUGIN_PATH . 'assets/css/pos-category-sales-report.css'));
                wp_enqueue_script('tmdpos-daily-sales-report-js', TMDPOS_PLUGIN_URL . 'assets/js/pos-daily-sales-report.js', array(), (string) filemtime(TMDPOS_PLUGIN_PATH . 'assets/js/pos-daily-sales-report.js'), true);
            }
            if (is_page('pos-vietinbank-transactions')) {
                wp_enqueue_style('tmdpos-vtb-transactions-css', TMDPOS_PLUGIN_URL . 'assets/css/pos-vietinbank-transactions.css', array(), (string) filemtime(TMDPOS_PLUGIN_PATH . 'assets/css/pos-vietinbank-transactions.css'));
                wp_enqueue_script('tmdpos-vtb-transactions-js', TMDPOS_PLUGIN_URL . 'assets/js/pos-vietinbank-transactions.js', array('jquery'), (string) filemtime(TMDPOS_PLUGIN_PATH . 'assets/js/pos-vietinbank-transactions.js'), true);
            }
        }

        /**
         * PHP session — KHÔNG được giữ khoá, nếu không mọi AJAX sẽ xếp hàng.
         *
         * ─── VÌ SAO SỬA ─────────────────────────────────────────────────────
         * Hook này chạy ở `init` + `admin_init`, tức là CẢ admin-ajax.php.
         * File session của PHP bị KHOÁ ĐỘC QUYỀN: khi request A đang giữ khoá
         * thì request B đứng chờ ngay tại session_start() cho tới khi A xong.
         *
         * Hậu quả tại quầy: thu ngân thêm hàng → chạy kiểm khuyến mãi (36-48
         * chương trình, khá lâu) → trong lúc đó gõ tìm sản phẩm khác thì
         * request tìm kiếm PHẢI ĐỢI request khuyến mãi xong mới được chạy.
         * Nhìn như POS treo, dù mỗi truy vấn chỉ tốn vài chục ms.
         *
         * Toàn plugin KHÔNG có chỗ nào đọc/ghi $_SESSION (đã rà: 0 kết quả),
         * nên khoá này chỉ tổ làm chậm.
         *
         * ─── XỬ LÝ ──────────────────────────────────────────────────────────
         * - AJAX / REST / cron: không mở session (không cần, chỉ gây kẹt).
         * - Trang thường: vẫn mở để tương thích cũ, nhưng NHẢ KHOÁ NGAY.
         */
        public function tmdpos_session()
        {
            if (
                (function_exists('wp_doing_ajax') && wp_doing_ajax())
                || (defined('DOING_AJAX') && DOING_AJAX)
                || (defined('REST_REQUEST') && REST_REQUEST)
                || (function_exists('wp_doing_cron') && wp_doing_cron())
                || (defined('DOING_CRON') && DOING_CRON)
            ) {
                return;
            }

            if (!session_id()) {
                @session_start();
            }

            // Nhả khoá ngay: dữ liệu session vẫn còn, nhưng request khác
            // không phải đứng chờ nữa.
            if (session_id()) {
                @session_write_close();
            }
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

            // Máy ở shop là máy dùng riêng cả ngày — kéo dài phiên để mở app
            // (kể cả PWA đã cài) không phải đăng nhập lại liên tục.
            $minimum_pos_session = 60 * DAY_IN_SECONDS;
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

        /**
         * Nhận báo cáo "vì sao máy này vừa bị đá khỏi phiên POS".
         *
         * Bộ gác phía JS chuyển thẳng người dùng sang trang đăng nhập, mà chuyển
         * trang là console sạch trơn — nên trước giờ không có cách nào biết request
         * nào châm ngòi. Không thể bảo nhân viên bán hàng mở F12, vậy nên máy tự
         * gửi về đây, người sửa đọc file log từ xa.
         *
         * CHỈ GHI NHẬN, KHÔNG CAN THIỆP: endpoint này không đổi hành vi của POS.
         *
         * CỐ Ý không kiểm tra nonce và có cả bản nopriv: đúng lúc cần đo thì
         * nonce/phiên có thể đã hỏng, bắt xác thực là mất luôn thứ cần đo.
         * Bù lại phải tự phòng thủ: giới hạn độ dài từng trường và chặn file phình.
         */
        public function tgs_pos_log_logout_reason()
        {
            $log_file = self::logout_log_path();

            // Endpoint mở nên phải chặn file phình vô hạn (bài học từ debug.log 687MB)
            if (file_exists($log_file) && filesize($log_file) > 1048576) {
                @unlink($log_file);
            }

            // KHÔNG dùng sanitize_text_field ở đây: nó xoá sạch mọi ký tự %XX
            // (xem "Remove percent-encoded characters" trong _sanitize_text_fields),
            // khiến URL đã mã hoá trong body bị méo thành chuỗi vô nghĩa và tưởng
            // nhầm là hệ thống lỗi. Ở đây chỉ cần chặn ký tự điều khiển để không ai
            // chèn được dòng giả vào file log, còn nội dung phải giữ nguyên vẹn.
            $field = function ($key, $limit = 200) {
                $raw = isset($_POST[$key]) ? (string) wp_unslash($_POST[$key]) : '';
                $raw = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $raw);
                return mb_substr(trim($raw), 0, $limit);
            };

            // Trình duyệt CÓ gửi cookie đăng nhập lên không? Đây là tín hiệu tách bạch
            // hai nguyên nhân hoàn toàn khác nhau khi user=0:
            //   khong-co-cookie → trình duyệt đã tự vứt (đồng hồ máy sai, dọn cookie,
            //                     cài đặt riêng tư) → xử lý ở máy nhân viên
            //   co-cookie       → cookie vẫn gửi lên mà server từ chối → phiên bị huỷ
            //                     phía server → xử lý ở code
            // CHỈ ghi CÓ hay KHÔNG, tuyệt đối không ghi giá trị cookie — đó là token
            // đăng nhập, lọt vào file log là ai đọc được cũng chiếm được phiên.
            $has_auth_cookie = false;
            foreach (array_keys((array) $_COOKIE) as $cookie_name) {
                if (strpos($cookie_name, 'wordpress_logged_in_') === 0) {
                    $has_auth_cookie = true;
                    break;
                }
            }

            $line = sprintf(
                "[%s UTC] blog=%d user=%d who=%s cookie=%s shop=%s | action=%s status=%s nguon=%s | url=%s | body=%s | ua=%s\n",
                gmdate('d-M-Y H:i:s'),
                get_current_blog_id(),
                get_current_user_id(),
                $field('who', 60),
                $has_auth_cookie ? 'co' : 'KHONG',
                get_bloginfo('name'),
                $field('pos_action', 80),
                $field('status', 10),
                $field('nguon', 30),
                $field('url', 200),
                $field('body', 300),
                $field('ua', 150)
            );

            @file_put_contents($log_file, $line, FILE_APPEND | LOCK_EX);

            wp_send_json_success(['logged' => true]);
        }

        /**
         * File log đặt trong uploads để chắc chắn có quyền ghi trên mọi host.
         * Multisite: mỗi shop có thư mục uploads riêng nên log tách sẵn theo shop.
         */
        private static function logout_log_path()
        {
            $uploads = wp_upload_dir();
            $base = !empty($uploads['basedir']) ? $uploads['basedir'] : WP_CONTENT_DIR;
            return trailingslashit($base) . 'tgs-pos-logout.log';
        }

        /**
         * Look up a POS page by title, cached for the rest of the request.
         *
         * 'post_status' => 'any' is essential: WP_Query defaults to 'publish'
         * only, so a page that another plugin forced to 'draft' was invisible
         * here and got re-created on every single request - which in turn kept
         * tripping the anti-spam rate limiter.
         *
         * Negative results are deliberately not cached, so a page created later
         * in the same request is still found.
         */
        private static function tmdpos_find_page($title)
        {
            static $cache = array();
            $key = (string) $title;
            if (!empty($cache[$key])) {
                return $cache[$key];
            }
            $query = new WP_Query(array(
                'post_type'           => 'page',
                'title'               => $key,
                'post_status'         => 'any',
                'posts_per_page'      => 1,
                'no_found_rows'       => true,
                'ignore_sticky_posts' => true,
            ));
            $page = !empty($query->post) ? $query->post : null;
            if ($page) {
                $cache[$key] = $page;
            }
            return $page;
        }

        /**
         * Look up a POS page by slug/path.
         *
         * Một số site đã có page được tạo sẵn với slug đúng nhưng title bị đổi
         * hoặc không khớp hoàn toàn. Khi đó lookup theo title sẽ trượt và WP sẽ
         * render template mặc định thay vì template POS mong muốn.
         */
        private static function tmdpos_find_page_by_slug($slug)
        {
            static $cache = array();
            $key = (string) $slug;
            if (!empty($cache[$key])) {
                return $cache[$key];
            }

            $page = get_page_by_path($key, OBJECT, 'page');
            if ($page instanceof WP_Post) {
                $cache[$key] = $page;
            }

            return $page;
        }

        /*tmd pos screen*/
        /**
         * Bảo đảm những trang được thêm SAU này có tồn tại, kể cả khi không
         * ai vào wp-admin.
         *
         * Cờ option chặn ngay từ dòng đầu: chạy rồi thì hàm này chỉ tốn một
         * lần đọc option, không truy vấn gì thêm. Thêm trang mới thì tăng số
         * phiên bản trong khoá option.
         */
        public function tgs_pos_ensure_new_pages()
        {
            $co = 'tgs_pos_pages_v5';
            if (get_option($co)) {
                return;
            }

$can_tao = array(
                'pos-activity-log' => 'Pos Activity Log',
                'pos-internal-transfer-report' => 'Pos Báo cáo chuyển kho nội bộ',
                'pos-shelf-layout' => 'Pos Sắp xếp kệ kiểm kho',
            );

            foreach ($can_tao as $slug => $tieu_de) {
                if (self::tmdpos_find_page_by_slug($slug) || self::tmdpos_find_page($tieu_de)) {
                    continue;
                }

                wp_insert_post(array(
                    'post_type' => 'page',
                    'post_title' => $tieu_de,
                    'post_name' => $slug,
                    'post_content' => '',
                    'post_status' => 'publish',
                    'post_author' => 1,
                ));
            }

            update_option($co, current_time('mysql'), false);
        }

        public function tmdpos_add_pos_screen()
        {
            $page = self::tmdpos_find_page_by_slug('pos-money-transfer');
            if (!$page) {
                $page = self::tmdpos_find_page('Pos Money Transfer');
            }
            if (!$page) {
                wp_insert_post(array(
                    'post_type' => 'page',
                    'post_title' => 'Pos Money Transfer',
                    'post_name' => 'pos-money-transfer',
                    'post_content' => '',
                    'post_status' => 'publish',
                    'post_author' => 1,
                ));
            }
            foreach (array(
                'pos-stock-ledger' => 'Pos Sổ kho theo mặt hàng',
                'pos-stock-card' => 'Pos Thẻ kho chi tiết',
                'pos-internal-transfer-report' => 'Pos Báo cáo chuyển kho nội bộ',
                'pos-cskh-log' => 'Pos Sổ chăm sóc khách hàng',
                'pos-sales-report' => 'Pos Báo cáo bán hàng',
                'pos-sales-summary' => 'Pos Tổng hợp bán hàng',
                'pos-sales-collection-report' => 'Pos Báo cáo thu tiền bán hàng',
                'pos-category-sales-report' => 'Pos Báo cáo bán hàng theo danh mục',
                'pos-daily-sales-report' => 'Pos Báo cáo doanh số theo ngày',
                'pos-cash-fund' => 'Pos Quản lý quỹ',
                'pos-shop-theme' => 'Pos Giao diện bán hàng',
                // Tra khách xuyên shop — xem docs/lich-su-mua-hang-toan-he-thong.md
                'pos-customer-lookup' => 'Pos Tra cứu lịch sử toàn quốc',
                'pos-vietinbank-transactions' => 'Pos Quản lý giao dịch thanh toán',
            ) as $slug => $title) {
                $page = self::tmdpos_find_page_by_slug($slug);
                if (!$page) $page = self::tmdpos_find_page($title);
                if (!$page) {
                    wp_insert_post(array('post_type' => 'page', 'post_title' => $title, 'post_name' => $slug, 'post_content' => '', 'post_status' => 'publish', 'post_author' => 1));
                }
            }

            $page = self::tmdpos_find_page_by_slug('pos-money-transfer-create');
            if (!$page) {
                $page = self::tmdpos_find_page('Pos Money Transfer Create');
            }
            if (!$page) {
                wp_insert_post(array(
                    'post_type' => 'page',
                    'post_title' => 'Pos Money Transfer Create',
                    'post_name' => 'pos-money-transfer-create',
                    'post_content' => '',
                    'post_status' => 'publish',
                    'post_author' => 1,
                ));
            }

            $page = self::tmdpos_find_page_by_slug('pos-stock-report');
            if (!$page) {
                $page = self::tmdpos_find_page('Pos Stock Report');
            }
            if (!$page) {
                wp_insert_post(array(
                    'post_type' => 'page',
                    'post_title' => 'Pos Stock Report',
                    'post_name' => 'pos-stock-report',
                    'post_content' => '',
                    'post_status' => 'publish',
                    'post_author' => 1,
                ));
            }
            // Hook này chạy trên admin_init, tức là MỌI request admin. Trước đây
            // nó chạy 15 WP_Query (+ có thể 15 wp_insert_post) mỗi lần. Kiểm tra
            // lại định kỳ là đủ. Transient theo từng site (multisite).
            $category_sales_page = self::tmdpos_find_page_by_slug('pos-category-sales-report');
            if (!$category_sales_page) {
                wp_insert_post(array(
                    'post_type' => 'page',
                    'post_title' => 'Pos Báo cáo bán hàng theo danh mục',
                    'post_name' => 'pos-category-sales-report',
                    'post_content' => '',
                    'post_status' => 'publish',
                    'post_author' => 1,
                ));
            }
            if (get_transient('tmdpos_pages_checked')) {
                return;
            }
            set_transient('tmdpos_pages_checked', 1, HOUR_IN_SECONDS);

            // Tạo page "Pos" với slug "pos" nếu chưa có
            $page = self::tmdpos_find_page('Pos');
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
            $page = self::tmdpos_find_page('Pos Expiring');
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
            $page = self::tmdpos_find_page('Pos Customers');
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
            $page = self::tmdpos_find_page('Pos Orders');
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
            $page = self::tmdpos_find_page('Pos Selling Policies');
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
            $page = self::tmdpos_find_page('Pos Dashboard');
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
            $page = self::tmdpos_find_page('Pos Settings');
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
            $page = self::tmdpos_find_page('Pos Viettel Tax');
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
            $page = self::tmdpos_find_page('Pos Transfer Request');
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
            $page = self::tmdpos_find_page('Pos Transfer Request Create');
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

            // Page "Pos Adjustment Export" (xuất điều chỉnh)
            $page = self::tmdpos_find_page('Pos Adjustment Export');
            if (!$page) {
                wp_insert_post(array(
                    'post_type' => 'page',
                    'post_title' => 'Pos Adjustment Export',
                    'post_name' => 'pos-adjustment-export',
                    'post_content' => '',
                    'post_status' => 'publish',
                    'post_author' => 1,
                ));
            }

            // Page "Pos Adjustment Export Create" (mở modal tạo phiếu xuất điều chỉnh)
            $page = self::tmdpos_find_page('Pos Adjustment Export Create');
            if (!$page) {
                wp_insert_post(array(
                    'post_type' => 'page',
                    'post_title' => 'Pos Adjustment Export Create',
                    'post_name' => 'pos-adjustment-export-create',
                    'post_content' => '',
                    'post_status' => 'publish',
                    'post_author' => 1,
                ));
            }

$page = self::tmdpos_find_page('Pos Internal Transfers');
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

            $page = self::tmdpos_find_page('Pos Activity Log');
            if (!$page) {
                wp_insert_post(array(
                    'post_type' => 'page',
                    'post_title' => 'Pos Activity Log',
                    'post_name' => 'pos-activity-log',
                    'post_content' => '',
                    'post_status' => 'publish',
                    'post_author' => 1,
                ));
            }

            $page = self::tmdpos_find_page_by_slug('pos-money-transfer');
            if (!$page) {
                $page = self::tmdpos_find_page('Pos Money Transfer');
            }
            if (!$page) {
                wp_insert_post(array(
                    'post_type' => 'page',
                    'post_title' => 'Pos Money Transfer',
                    'post_name' => 'pos-money-transfer',
                    'post_content' => '',
                    'post_status' => 'publish',
                    'post_author' => 1,
                ));
            }

            $page = self::tmdpos_find_page_by_slug('pos-money-transfer-create');
            if (!$page) {
                $page = self::tmdpos_find_page('Pos Money Transfer Create');
            }
            if (!$page) {
                wp_insert_post(array(
                    'post_type' => 'page',
                    'post_title' => 'Pos Money Transfer Create',
                    'post_name' => 'pos-money-transfer-create',
                    'post_content' => '',
                    'post_status' => 'publish',
                    'post_author' => 1,
                ));
            }

            // Page "Pos Return History" (lịch sử hoàn hàng)
            $page = self::tmdpos_find_page('Pos Return History');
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
            $page = self::tmdpos_find_page('Pos Stock Max Existing');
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
            $page = self::tmdpos_find_page('Pos Stock Max New');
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
            $page = self::tmdpos_find_page('Pos Training');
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
            $pos_pages = array('Pos', 'Pos Expiring', 'Pos Customers', 'Pos Orders', 'Pos Selling Policies', 'Pos Dashboard', 'Pos Settings', 'Pos Viettel Tax', 'Pos Transfer Request', 'Pos Transfer Request Create', 'Pos Adjustment Export', 'Pos Adjustment Export Create', 'Pos Internal Transfers', 'Pos Money Transfer', 'Pos Money Transfer Create', 'Pos Return History', 'Pos Stock Report', 'Pos Sổ kho theo mặt hàng', 'Pos Sổ chăm sóc khách hàng', 'Pos Báo cáo bán hàng', 'Pos Tổng hợp bán hàng', 'Pos Stock Max Existing', 'Pos Stock Max New', 'Pos Training', 'Pos Giao diện bán hàng');
            $current_page_id = get_the_ID();
            $is_pos_page = false;

            foreach ($pos_pages as $page_title) {
                $page = self::tmdpos_find_page($page_title);
                if ($page && $page->ID == $current_page_id) {
                    $is_pos_page = true;
                    break;
                }
            }

            if (!$is_pos_page) {
                foreach (array('pos-stock-ledger', 'pos-stock-card', 'pos-internal-transfer-report', 'pos-cskh-log', 'pos-sales-report', 'pos-sales-summary', 'pos-sales-collection-report', 'pos-category-sales-report', 'pos-daily-sales-report', 'pos-cash-fund', 'pos-customer-lookup', 'pos-vietinbank-transactions', 'pos-shelf-layout') as $pos_report_slug) {
                    $pos_report_page = self::tmdpos_find_page_by_slug($pos_report_slug);
                    if ($pos_report_page && (int) $pos_report_page->ID === (int) $current_page_id) {
                        $is_pos_page = true;
                        break;
                    }
                }
            }

            if (!$is_pos_page) {
                $money_transfer_page = self::tmdpos_find_page_by_slug('pos-money-transfer');
                if ($money_transfer_page && (int) $money_transfer_page->ID === (int) $current_page_id) {
                    $is_pos_page = true;
                }

                $money_transfer_create_page = self::tmdpos_find_page_by_slug('pos-money-transfer-create');
                if ($money_transfer_create_page && (int) $money_transfer_create_page->ID === (int) $current_page_id) {
                    $is_pos_page = true;
                }
            }

            // Nếu là trang POS và chưa đăng nhập -> redirect đến trang login
            if ($is_pos_page && !is_user_logged_in()) {
                $login_url = wp_login_url(get_permalink($current_page_id));
                wp_redirect($login_url);
                exit;
            }

            // Pos page
            $page = self::tmdpos_find_page('Pos');
            if ($page && $page->ID == get_the_ID()) {
                $page_template = TMDPOS_PLUGIN_PATH . 'templates/front/pos-layout-tailwind.php';
            }

            // Pos Expiring page (nếu có)
            $page = self::tmdpos_find_page('Pos Expiring');
            if ($page && $page->ID == get_the_ID()) {
                $page_template = TMDPOS_PLUGIN_PATH . 'templates/front/pos-expiring.php';
            }

            // Pos Customers
            $page = self::tmdpos_find_page('Pos Customers');
            if ($page && $page->ID == get_the_ID()) {
                $page_template = TMDPOS_PLUGIN_PATH . 'templates/front/pos-customers.php';
            }

            // Pos Orders
            $page = self::tmdpos_find_page('Pos Orders');
            if ($page && $page->ID == get_the_ID()) {
                $page_template = TMDPOS_PLUGIN_PATH . 'templates/front/pos-orders.php';
            }

            // Pos Selling Policies
            $page = self::tmdpos_find_page('Pos Selling Policies');
            if ($page && $page->ID == get_the_ID()) {
                $page_template = TMDPOS_PLUGIN_PATH . 'templates/front/pos-selling-policies.php';
            }
            // Pos Dashboard
            $page = self::tmdpos_find_page('Pos Dashboard');
            if ($page && $page->ID == get_the_ID()) {
                $page_template = TMDPOS_PLUGIN_PATH . 'templates/front/pos-dashboard.php';
            }

            // Pos Settings
            $page = self::tmdpos_find_page('Pos Settings');
            if ($page && $page->ID == get_the_ID()) {
                $page_template = TMDPOS_PLUGIN_PATH . 'templates/front/pos-settings.php';
            }

            // Pos Viettel Tax [TGS-VIETTEL-INVOICE::POS-INTEGRATION]
            $page = self::tmdpos_find_page('Pos Viettel Tax');
            if ($page && $page->ID == get_the_ID()) {
                $page_template = TMDPOS_PLUGIN_PATH . 'templates/front/pos-viettel-tax.php';
            }

            // Pos Transfer Request
            $page = self::tmdpos_find_page('Pos Transfer Request');
            if ($page && $page->ID == get_the_ID()) {
                $page_template = TMDPOS_PLUGIN_PATH . 'templates/front/pos-transfer-request-list.php';
            }

            // Pos Transfer Request Create
            $page = self::tmdpos_find_page('Pos Transfer Request Create');
            if ($page && $page->ID == get_the_ID()) {
                $page_template = TMDPOS_PLUGIN_PATH . 'templates/front/pos-transfer-request.php';
            }

            // Pos Adjustment Export
            $page = self::tmdpos_find_page('Pos Adjustment Export');
            if ($page && $page->ID == get_the_ID()) {
                $page_template = TMDPOS_PLUGIN_PATH . 'templates/front/pos-adjustment-export-list.php';
            }

            // Pos Adjustment Export Create
            $page = self::tmdpos_find_page('Pos Adjustment Export Create');
            if ($page && $page->ID == get_the_ID()) {
                $page_template = TMDPOS_PLUGIN_PATH . 'templates/front/pos-adjustment-export.php';
            }

$page = self::tmdpos_find_page('Pos Internal Transfers');
            if ($page && $page->ID == get_the_ID()) {
                $page_template = TMDPOS_PLUGIN_PATH . 'templates/front/pos-internal-transfers.php';
            }

            $page = self::tmdpos_find_page('Pos Activity Log');
            if ($page && $page->ID == get_the_ID()) {
                $page_template = TMDPOS_PLUGIN_PATH . 'templates/front/pos-activity-log.php';
            }

            $page = self::tmdpos_find_page_by_slug('pos-money-transfer');
            if (!$page) {
                $page = self::tmdpos_find_page('Pos Money Transfer');
            }
            if ($page && $page->ID == get_the_ID()) {
                $page_template = TMDPOS_PLUGIN_PATH . 'templates/front/pos-money-transfer-list.php';
            }

            $page = self::tmdpos_find_page_by_slug('pos-money-transfer-create');
            if (!$page) {
                $page = self::tmdpos_find_page('Pos Money Transfer Create');
            }
            if ($page && $page->ID == get_the_ID()) {
                $page_template = TMDPOS_PLUGIN_PATH . 'templates/front/pos-money-transfer.php';
            }

            $page = self::tmdpos_find_page_by_slug('pos-stock-report');
            if (!$page) {
                $page = self::tmdpos_find_page('Pos Stock Report');
            }
            if ($page && $page->ID == get_the_ID()) {
                $page_template = TMDPOS_PLUGIN_PATH . 'templates/front/pos-stock-report.php';
            }

            foreach (array(
                'pos-stock-ledger' => array('Pos Sổ kho theo mặt hàng', 'pos-stock-ledger.php'),
                'pos-stock-card' => array('Pos Thẻ kho chi tiết', 'pos-stock-card.php'),
                'pos-internal-transfer-report' => array('Pos Báo cáo chuyển kho nội bộ', 'pos-internal-transfer-report.php'),
                'pos-cskh-log' => array('Pos Sổ chăm sóc khách hàng', 'pos-cskh-log.php'),
                'pos-sales-report' => array('Pos Báo cáo bán hàng', 'pos-sales-report.php'),
                'pos-sales-summary' => array('Pos Tổng hợp bán hàng', 'pos-sales-summary.php'),
                'pos-sales-collection-report' => array('Pos Báo cáo thu tiền bán hàng', 'pos-sales-collection-report.php'),
                'pos-category-sales-report' => array('Pos Báo cáo bán hàng theo danh mục', 'pos-category-sales-report.php'),
                'pos-daily-sales-report' => array('Pos Báo cáo doanh số theo ngày', 'pos-daily-sales-report.php'),
                'pos-cash-fund' => array('Pos Quản lý quỹ', 'pos-cash-fund.php'),
                'pos-shop-theme' => array('Pos Giao diện bán hàng', 'pos-shop-theme.php'),
                'pos-shelf-layout' => array('Pos Sắp xếp kệ kiểm kho', 'pos-shelf-layout.php'),
                'pos-customer-lookup' => array('Pos Tra cứu lịch sử toàn quốc', 'pos-customer-lookup.php'),
                'pos-vietinbank-transactions' => array('Pos Quản lý giao dịch thanh toán', 'pos-vietinbank-transactions.php'),
            ) as $slug => $report) {
                $page = self::tmdpos_find_page_by_slug($slug);
                if (!$page) $page = self::tmdpos_find_page($report[0]);
                if ($page && $page->ID == get_the_ID()) $page_template = TMDPOS_PLUGIN_PATH . 'templates/front/' . $report[1];
            }

            // Pos Return History (lịch sử hoàn hàng)
            $page = self::tmdpos_find_page('Pos Return History');
            if ($page && $page->ID == get_the_ID()) {
                $page_template = TMDPOS_PLUGIN_PATH . 'templates/front/pos-return-history.php';
            }

            // Pos Stock Max Existing (đăng ký max cho sản phẩm đã có mã hàng)
            $page = self::tmdpos_find_page('Pos Stock Max Existing');
            if ($page && $page->ID == get_the_ID()) {
                $page_template = TMDPOS_PLUGIN_PATH . 'templates/front/pos-stock-max-existing.php';
            }

            // Pos Stock Max New (đăng ký max cho sản phẩm mới chưa có mã hàng)
            $page = self::tmdpos_find_page('Pos Stock Max New');
            if ($page && $page->ID == get_the_ID()) {
                $page_template = TMDPOS_PLUGIN_PATH . 'templates/front/pos-stock-max-new.php';
            }

            // Pos Training (đào tạo nhân viên)
            $page = self::tmdpos_find_page('Pos Training');
            if ($page && $page->ID == get_the_ID()) {
                $page_template = TMDPOS_PLUGIN_PATH . 'templates/front/pos-training.php';
            }

            return $page_template;
        }
    }/*class end here Tmdpos_Init*/
}
