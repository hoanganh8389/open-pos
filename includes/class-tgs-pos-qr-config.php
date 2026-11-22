<?php
/**
 * Class TGS_POS_QR_Config
 *
 * LUỒNG RIÊNG - Thu thập QR động + tài khoản ngân hàng của từng shop.
 *
 * Bối cảnh: trước khi đấu nối phần mềm mới với VietQR, cần gom đủ mã QR và số
 * tài khoản của 650 shop. Bắt team ngồi nhập tay 650 shop là không khả thi, nên
 * chia làm 2 đầu:
 *
 *   1. ĐẦU SHOP  - menu "Cấu hình QR" nằm trong menu POS của chính site đó.
 *      Shop tự chọn ảnh QR, nhập số TK / chủ TK rồi bấm Lưu. Dữ liệu ghi vào
 *      OPTION CỦA SITE ĐÓ (tgs_pos_qr_config) - shop nào ở nhà shop nấy.
 *      Super admin có toàn quyền nên vào site nào cũng thấy đúng menu này, sau
 *      này shop đổi QR thì cũng vào đây sửa, không phải làm luồng mới.
 *
 *   2. ĐẦU QUẢN TRỊ - trang tổng hợp trong wp-admin, nhìn thấy QR của tất cả
 *      shop, shop nào đã gửi / chưa gửi, ai gửi, lúc nào; quản trị bấm Đồng ý
 *      hoặc Yêu cầu gửi lại kèm ghi chú.
 *
 * Vì sao có thêm BẢNG GLOBAL (wp_global_shop_qr) chứ không đọc thẳng option?
 * Option là của từng site, muốn dựng bảng tổng hợp phải switch_to_blog 650 lần
 * -> mỗi lần mở trang là 650 lượt truy vấn, không dùng được. Nên mỗi lần shop
 * bấm Lưu, dữ liệu được nhân bản sang bảng global; trang tổng hợp chỉ đọc bảng
 * này bằng 1 câu truy vấn. Option vẫn là bản gốc: nút "Quét lại toàn hệ thống"
 * đọc lại option của từng site để dựng lại bảng global khi cần.
 *
 * @package tgs_pos
 */

if (!defined('ABSPATH')) {
    exit;
}

class TGS_POS_QR_Config
{
    /** Option lưu ở TỪNG SITE - bản gốc của dữ liệu */
    const OPTION_KEY = 'tgs_pos_qr_config';

    /**
     * Version bảng global, đổi số này thì dbDelta chạy lại.
     * 1.1.0 - thêm ảnh phiếu bán hàng, thông tin người điền, bước xác nhận.
     */
    const DB_VERSION        = '1.1.0';
    const OPTION_DB_VERSION = 'tgs_pos_qr_db_version';

    const NONCE_SAVE   = 'tgs_pos_qr_save';
    const NONCE_ADMIN  = 'tgs_pos_qr_admin';

    /** Slug trang phía shop và phía quản trị */
    const PAGE_SHOP     = 'tgs-pos-qr-config';
    const PAGE_OVERVIEW = 'tgs-pos-qr-overview';

    /** Số site quét mỗi lượt khi bấm "Quét lại toàn hệ thống" */
    const RESCAN_BATCH = 50;

    /** Trạng thái duyệt của quản trị */
    const STATUS_PENDING  = 'pending';
    const STATUS_APPROVED = 'approved';
    const STATUS_REJECTED = 'rejected';

    public static function init()
    {
        add_action('admin_init', array(__CLASS__, 'maybe_install'));

        // Menu phía shop + phía quản trị
        add_action('admin_menu', array(__CLASS__, 'add_shop_menu'));
        add_action('admin_menu', array(__CLASS__, 'add_overview_menu_site'));
        add_action('network_admin_menu', array(__CLASS__, 'add_overview_menu_network'));

        // Form của shop submit thẳng (có upload file nên không đi qua AJAX)
        add_action('admin_post_tgs_pos_qr_save', array(__CLASS__, 'handle_shop_save'));

        // Thao tác phía quản trị
        add_action('wp_ajax_tgs_pos_qr_review', array(__CLASS__, 'ajax_review'));
        add_action('wp_ajax_tgs_pos_qr_rescan', array(__CLASS__, 'ajax_rescan'));

        add_action('admin_enqueue_scripts', array(__CLASS__, 'enqueue_assets'));
    }

    /* ===================================================================
     * BẢNG GLOBAL
     * =================================================================== */

    /** Bảng dùng base_prefix: một bảng duy nhất cho cả multisite */
    public static function table()
    {
        global $wpdb;
        return $wpdb->base_prefix . 'global_shop_qr';
    }

    /**
     * Tạo bảng khi chưa có / khi đổi DB_VERSION.
     * Chạy ở admin_init nên phải rẻ: chỉ đọc đúng 1 site option.
     */
    public static function maybe_install()
    {
        if (get_site_option(self::OPTION_DB_VERSION) === self::DB_VERSION) {
            return;
        }
        self::install();
    }

    public static function install()
    {
        global $wpdb;

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $charset_collate = $wpdb->get_charset_collate();
        $table           = self::table();

        dbDelta("CREATE TABLE {$table} (
            row_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            blog_id BIGINT UNSIGNED NOT NULL,
            site_code VARCHAR(50) NOT NULL DEFAULT '',
            site_name VARCHAR(255) NOT NULL DEFAULT '',
            site_url VARCHAR(255) NOT NULL DEFAULT '',
            qr_image_url VARCHAR(500) NOT NULL DEFAULT '' COMMENT 'Ảnh QR nằm trong uploads của chính shop',
            qr_attachment_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            qr_type VARCHAR(20) NOT NULL DEFAULT '' COMMENT 'dynamic = QR động, static = QR tĩnh',
            bill_image_url VARCHAR(500) NOT NULL DEFAULT '' COMMENT 'Ảnh phiếu bán hàng, để đọc tên/địa chỉ/SĐT in ở đầu bill',
            bill_attachment_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            bill_shop_name VARCHAR(255) NOT NULL DEFAULT '' COMMENT 'Tên shop in trên bill, shop tự gõ nếu biết',
            bill_address VARCHAR(255) NOT NULL DEFAULT '',
            bill_phone VARCHAR(50) NOT NULL DEFAULT '',
            bank_bin VARCHAR(20) NOT NULL DEFAULT '' COMMENT 'Mã BIN NAPAS, thứ VietQR cần',
            bank_code VARCHAR(30) NOT NULL DEFAULT '',
            bank_name VARCHAR(190) NOT NULL DEFAULT '',
            account_number VARCHAR(50) NOT NULL DEFAULT '',
            account_holder VARCHAR(190) NOT NULL DEFAULT '',
            submitter_name VARCHAR(190) NOT NULL DEFAULT '' COMMENT 'Họ tên người điền phiếu',
            submitter_role VARCHAR(120) NOT NULL DEFAULT '' COMMENT 'Chức vụ tại cửa hàng',
            contact_phone VARCHAR(50) NOT NULL DEFAULT '' COMMENT 'SĐT người điền phiếu',
            confirmed_at DATETIME NULL COMMENT 'Lúc shop tick cam kết thông tin là đúng',
            shop_note TEXT NULL COMMENT 'Ghi chú / mong muốn thêm do shop viết',
            submitted_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
            submitted_by_name VARCHAR(190) NOT NULL DEFAULT '',
            submitted_at DATETIME NULL,
            submit_count INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Số lần shop bấm lưu, biết shop có sửa lại không',
            admin_status VARCHAR(20) NOT NULL DEFAULT 'pending' COMMENT 'pending|approved|rejected',
            admin_note TEXT NULL COMMENT 'Ghi chú của quản trị, vd: QR mờ, xin lại',
            reviewed_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
            reviewed_by_name VARCHAR(190) NOT NULL DEFAULT '',
            reviewed_at DATETIME NULL,
            created_at DATETIME NULL,
            updated_at DATETIME NULL,
            PRIMARY KEY (row_id),
            UNIQUE KEY uk_blog (blog_id),
            KEY idx_site_code (site_code),
            KEY idx_status (admin_status)
        ) {$charset_collate};");

        update_site_option(self::OPTION_DB_VERSION, self::DB_VERSION);
    }

    /* ===================================================================
     * ĐỌC / GHI CẤU HÌNH CỦA MỘT SHOP
     * =================================================================== */

    /** Khung dữ liệu rỗng - giữ một chỗ để mọi nơi khỏi tự chế mảng */
    public static function empty_config()
    {
        return array(
            // Ảnh mã QR nhận tiền
            'qr_image_url'       => '',
            'qr_attachment_id'   => 0,
            'qr_type'            => '',

            // Ảnh phiếu bán hàng - lấy tên shop / địa chỉ / SĐT in ở đầu bill
            'bill_image_url'     => '',
            'bill_attachment_id' => 0,
            'bill_shop_name'     => '',
            'bill_address'       => '',
            'bill_phone'         => '',

            // Tài khoản ngân hàng (không bắt buộc)
            'bank_bin'           => '',
            'bank_code'          => '',
            'bank_name'          => '',
            'account_number'     => '',
            'account_holder'     => '',

            // Người điền phiếu - để gọi lại khi thông tin có vấn đề
            'submitter_name'     => '',
            'submitter_role'     => '',
            'contact_phone'      => '',

            'shop_note'          => '',
            'confirmed_at'       => '' ,

            'submitted_by'       => 0,
            'submitted_by_name'  => '',
            'submitted_at'       => '',
            'submit_count'       => 0,
        );
    }

    /**
     * Những thứ BẮT BUỘC mà shop còn thiếu.
     *
     * Dùng cho cả hai việc: quyết định có nhắc nữa không, và nói thẳng ra shop
     * đang thiếu cái gì. Lần sau vào mà thiếu ảnh nào thì bắt bổ sung đúng ảnh
     * đó, không bắt làm lại từ đầu.
     *
     * @return array Danh sách nhãn những thứ còn thiếu, rỗng = đã đủ
     */
    public static function missing_items($blog_id = 0)
    {
        $config  = self::get_shop_config($blog_id);
        $missing = array();

        if ($config['qr_image_url'] === '') {
            $missing['qr_image'] = 'Ảnh mã QR';
        }

        if ($config['bill_image_url'] === '') {
            $missing['bill_image'] = 'Ảnh phiếu bán hàng';
        }

        if ($config['submitter_name'] === '') {
            $missing['submitter_name'] = 'Họ tên người điền';
        }

        if ($config['contact_phone'] === '') {
            $missing['contact_phone'] = 'Số điện thoại người điền';
        }

        if ($config['submitter_role'] === '') {
            $missing['submitter_role'] = 'Chức vụ tại cửa hàng';
        }

        return $missing;
    }

    /**
     * Đọc cấu hình QR của site hiện tại (hoặc site chỉ định).
     * Luôn trả về đủ khoá để view không phải isset() từng cái.
     */
    public static function get_shop_config($blog_id = 0)
    {
        $stored = $blog_id > 0
            ? TGS_POS_Site::opt($blog_id, self::OPTION_KEY, array())
            : get_option(self::OPTION_KEY, array());

        if (!is_array($stored)) {
            $stored = array();
        }

        return array_merge(self::empty_config(), $stored);
    }

    /**
     * Đồng bộ option của 1 site sang bảng global.
     *
     * Chỉ đụng vào các cột thuộc phía shop. Cột duyệt (admin_status, admin_note)
     * KHÔNG bị ghi đè ở đây - trừ khi shop vừa gửi lại nội dung mới, lúc đó phải
     * quay về chờ duyệt, vì bản quản trị đã đồng ý trước đó không còn là bản
     * đang lưu nữa.
     *
     * @param int   $blog_id
     * @param array $config      Cấu hình đã chuẩn hoá
     * @param bool  $reset_review true = shop vừa gửi bản mới -> về chờ duyệt
     */
    public static function sync_to_global($blog_id, $config, $reset_review = false)
    {
        global $wpdb;

        $blog_id = intval($blog_id);
        if ($blog_id <= 0) {
            return false;
        }

        $config = array_merge(self::empty_config(), (array) $config);
        $meta   = self::get_site_meta($blog_id);
        $now    = current_time('mysql');

        $data = array(
            'blog_id'           => $blog_id,
            'site_code'         => $meta['site_code'],
            'site_name'         => $meta['site_name'],
            'site_url'          => $meta['site_url'],
            'qr_image_url'       => (string) $config['qr_image_url'],
            'qr_attachment_id'   => intval($config['qr_attachment_id']),
            'qr_type'            => (string) $config['qr_type'],
            'bill_image_url'     => (string) $config['bill_image_url'],
            'bill_attachment_id' => intval($config['bill_attachment_id']),
            'bill_shop_name'     => (string) $config['bill_shop_name'],
            'bill_address'       => (string) $config['bill_address'],
            'bill_phone'         => (string) $config['bill_phone'],
            'bank_bin'           => (string) $config['bank_bin'],
            'bank_code'          => (string) $config['bank_code'],
            'bank_name'          => (string) $config['bank_name'],
            'account_number'     => (string) $config['account_number'],
            'account_holder'     => (string) $config['account_holder'],
            'submitter_name'     => (string) $config['submitter_name'],
            'submitter_role'     => (string) $config['submitter_role'],
            'contact_phone'      => (string) $config['contact_phone'],
            'confirmed_at'       => $config['confirmed_at'] !== '' ? $config['confirmed_at'] : null,
            'shop_note'          => (string) $config['shop_note'],
            'submitted_by'      => intval($config['submitted_by']),
            'submitted_by_name' => (string) $config['submitted_by_name'],
            'submitted_at'      => $config['submitted_at'] !== '' ? $config['submitted_at'] : null,
            'submit_count'      => intval($config['submit_count']),
            'updated_at'        => $now,
        );

        $table    = self::table();
        $existing = $wpdb->get_row($wpdb->prepare(
            "SELECT row_id FROM {$table} WHERE blog_id = %d",
            $blog_id
        ));

        if ($reset_review) {
            // Shop vừa đổi nội dung -> bản duyệt cũ hết hiệu lực
            $data['admin_status']     = self::STATUS_PENDING;
            $data['reviewed_by']      = 0;
            $data['reviewed_by_name'] = '';
            $data['reviewed_at']      = null;
        }

        if ($existing) {
            $wpdb->update($table, $data, array('row_id' => intval($existing->row_id)));
            return intval($existing->row_id);
        }

        $data['created_at']   = $now;
        $data['admin_status'] = self::STATUS_PENDING;
        $wpdb->insert($table, $data);

        return intval($wpdb->insert_id);
    }

    /** Mã shop / tên / url lấy từ bảng blogs - dùng cho cả 2 đầu */
    private static function get_site_meta($blog_id)
    {
        global $wpdb;

        $site_code = '';
        if (self::site_code_column_exists()) {
            $site_code = (string) $wpdb->get_var($wpdb->prepare(
                "SELECT tgs_site_code FROM {$wpdb->blogs} WHERE blog_id = %d",
                $blog_id
            ));
        }

        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT domain, path FROM {$wpdb->blogs} WHERE blog_id = %d",
            $blog_id
        ));

        $site_name = (string) TGS_POS_Site::opt($blog_id, 'blogname', '');
        $site_url  = $row ? ('https://' . untrailingslashit($row->domain) . $row->path) : '';

        return array(
            'site_code' => $site_code,
            'site_name' => $site_name !== '' ? $site_name : ('Shop ' . $site_code),
            'site_url'  => $site_url,
        );
    }

    /**
     * Cột tgs_site_code có tồn tại không.
     * Hệ thống thật thì có, nhưng bản dev/máy lẻ chưa chắc - thiếu cột mà cứ
     * query thì cả trang chết, nên hỏi trước một lần rồi nhớ luôn.
     */
    public static function site_code_column_exists()
    {
        global $wpdb;

        static $exists = null;
        if ($exists !== null) {
            return $exists;
        }

        $found  = $wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM `{$wpdb->blogs}` LIKE %s", 'tgs_site_code'));
        $exists = !empty($found);

        return $exists;
    }

    /* ===================================================================
     * MENU
     * =================================================================== */

    /**
     * Ai được gửi ảnh QR / phiếu: CHỈ CẦN ĐĂNG NHẬP, không xét vai trò.
     *
     * ── Vì sao không dùng current_user_can() ────────────────────────────────
     * Trong multisite này, tài khoản nhân viên shop hầu như KHÔNG CÓ VAI TRÒ
     * trên site của shop: usermeta wp_<id>_capabilities trống trơn, quyền vào
     * POS đi theo bảng riêng của TGS_POS_Site_Permission chứ không theo role
     * WordPress.
     *
     * Mà current_user_can() với user không có vai trò trên blog hiện tại thì
     * trả về false với MỌI capability - kể cả 'read'. Nên hạ mức quyền xuống
     * thấp đến đâu cũng vô ích, phải bỏ hẳn phép thử theo vai trò.
     *
     * Phần chặn thật nằm ở chỗ khác: phải đăng nhập, phải qua nonce, và file
     * gửi lên bị kiểm theo NỘI DUNG (chỉ nhận ảnh, tối đa 8MB).
     */
    public static function can_submit()
    {
        return apply_filters('tgs_pos_qr_can_submit', is_user_logged_in());
    }

    /**
     * Quyền để HIỆN MENU trong wp-admin.
     *
     * Chỗ này bắt buộc phải là chuỗi capability vì add_submenu_page() chỉ nhận
     * chuỗi. Không sao: user không có vai trò trên blog thì cũng không vào được
     * wp-admin của blog đó, họ đi lối modal trên giao diện POS.
     */
    public static function shop_capability()
    {
        return apply_filters('tgs_pos_qr_config_capability', 'read');
    }

    public static function add_shop_menu()
    {
        add_submenu_page(
            'bizgpt-tmd-pos',
            'Cấu hình QR và bill bán hàng',
            'Cấu hình QR và bill',
            self::shop_capability(),
            self::PAGE_SHOP,
            array(__CLASS__, 'render_shop_page')
        );
    }

    /**
     * Trang tổng hợp trong site admin - chỉ super admin, và chỉ ở site gốc.
     * Đặt ở site gốc để khỏi mọc ra 650 bản giống hệt nhau trong menu.
     */
    public static function add_overview_menu_site()
    {
        if (!is_super_admin() || !is_main_site()) {
            return;
        }

        add_submenu_page(
            'bizgpt-tmd-pos',
            'QR các shop',
            'QR các shop',
            'manage_network',
            self::PAGE_OVERVIEW,
            array(__CLASS__, 'render_overview_page')
        );
    }

    /** Bản trong Network Admin - đặt cạnh POS Site Permissions cho dễ tìm */
    public static function add_overview_menu_network()
    {
        add_submenu_page(
            'settings.php',
            'QR các shop',
            'QR các shop',
            'manage_network',
            self::PAGE_OVERVIEW,
            array(__CLASS__, 'render_overview_page')
        );
    }

    public static function render_shop_page()
    {
        if (!self::can_submit()) {
            wp_die('Vui lòng đăng nhập để gửi thông tin.');
        }

        include TMDPOS_PLUGIN_PATH . 'includes/admin-views/qr-config-shop.php';
    }

    public static function render_overview_page()
    {
        if (!current_user_can('manage_network')) {
            wp_die('Bạn không có quyền truy cập trang này.');
        }

        include TMDPOS_PLUGIN_PATH . 'includes/admin-views/qr-config-overview.php';
    }

    /* ===================================================================
     * ASSETS
     * =================================================================== */

    public static function enqueue_assets($hook)
    {
        $page = isset($_GET['page']) ? sanitize_text_field(wp_unslash($_GET['page'])) : '';

        if ($page !== self::PAGE_SHOP && $page !== self::PAGE_OVERVIEW) {
            return;
        }

        $css_path = TMDPOS_PLUGIN_PATH . 'assets/css/tgs-pos-qr-config.css';
        wp_enqueue_style(
            'tgs-pos-qr-config',
            TMDPOS_PLUGIN_URL . 'assets/css/tgs-pos-qr-config.css',
            array(),
            file_exists($css_path) ? filemtime($css_path) : TMDPOS_PLUGIN_VERSION
        );

        if ($page === self::PAGE_SHOP) {
            $js_path = TMDPOS_PLUGIN_PATH . 'assets/js/tgs-pos-qr-config.js';
            wp_enqueue_script(
                'tgs-pos-qr-config',
                TMDPOS_PLUGIN_URL . 'assets/js/tgs-pos-qr-config.js',
                array('jquery'),
                file_exists($js_path) ? filemtime($js_path) : TMDPOS_PLUGIN_VERSION,
                true
            );
            return;
        }

        // Trang tổng hợp: cần SheetJS bản có style để xuất Excel màu mè như file
        // feedback shop bên tgs_htsoft_reconciliation.
        wp_enqueue_script(
            'sheetjs-style',
            'https://cdn.jsdelivr.net/npm/xlsx-js-style@1.2.0/dist/xlsx.bundle.js',
            array(),
            '1.2.0',
            true
        );

        $js_path = TMDPOS_PLUGIN_PATH . 'assets/js/tgs-pos-qr-overview.js';
        wp_enqueue_script(
            'tgs-pos-qr-overview',
            TMDPOS_PLUGIN_URL . 'assets/js/tgs-pos-qr-overview.js',
            array('jquery', 'sheetjs-style'),
            file_exists($js_path) ? filemtime($js_path) : TMDPOS_PLUGIN_VERSION,
            true
        );

        wp_localize_script('tgs-pos-qr-overview', 'tgsPosQrOverview', array(
            'ajaxUrl'      => admin_url('admin-ajax.php'),
            'nonce'        => wp_create_nonce(self::NONCE_ADMIN),
            'rescanBatch'  => self::RESCAN_BATCH,
            'totalSites'   => self::count_shops(),
        ));
    }

    /* ===================================================================
     * SHOP LƯU CẤU HÌNH
     * =================================================================== */

    /**
     * Nhận form từ trang shop: upload ảnh QR (nếu có chọn) rồi ghi option.
     *
     * Ảnh đi vào thư viện media của CHÍNH SITE ĐÓ, nên URL trả về nằm trên tên
     * miền của shop - trang tổng hợp chỉ việc nhúng thẳng bằng thẻ img.
     */
    public static function handle_shop_save()
    {
        if (!self::can_submit()) {
            wp_die('Vui lòng đăng nhập để gửi thông tin.');
        }

        check_admin_referer(self::NONCE_SAVE);

        $redirect = admin_url('admin.php?page=' . self::PAGE_SHOP);
        $result   = self::save_config($_POST);

        if (is_wp_error($result)) {
            self::redirect_with_notice($redirect, 'error', $result->get_error_message());
        }

        self::redirect_with_notice(
            $redirect,
            'success',
            'Đã lưu cấu hình QR. Bộ phận triển khai sẽ nhận được ngay trên trang tổng hợp.'
        );
    }

    /**
     * Lõi của việc lưu cấu hình QR - dùng chung cho CẢ HAI đường vào:
     * form trong wp-admin và modal trên giao diện POS.
     *
     * Tách ra đây để hai đường vào không trôi mỗi bên một kiểu: cùng cách làm
     * sạch dữ liệu, cùng luật "phải có ảnh hoặc số TK", cùng việc đồng bộ sang
     * bảng tổng hợp. Nơi gọi chỉ lo phần kiểm tra quyền, nonce và cách báo lỗi.
     *
     * @param array  $input    Mảng dữ liệu thô ($_POST)
     * @param string $file_key Khoá trong $_FILES chứa ảnh QR
     * @return array|WP_Error  Cấu hình đã lưu, hoặc lỗi để nơi gọi tự báo
     */
    public static function save_config($input, $file_key = 'qr_image')
    {
        $current = self::get_shop_config();
        $config  = $current;

        $get = function ($key, $multiline = false) use ($input) {
            if (!isset($input[$key])) {
                return '';
            }
            $raw = wp_unslash($input[$key]);
            return $multiline ? sanitize_textarea_field($raw) : sanitize_text_field($raw);
        };

        // Không hỏi shop loại QR nữa: hỏi thì nhân viên đoán bừa, mà thực tế QR
        // dán tại quầy đều là QR tĩnh. Cứ ghi 'static' cho có dữ liệu, bộ phận
        // triển khai tự kiểm khi đấu nối.
        $config['qr_type']        = 'static';
        $config['account_number'] = preg_replace('/[^0-9A-Za-z]/', '', $get('account_number'));
        $config['account_holder'] = $get('account_holder');
        $config['shop_note']      = $get('shop_note', true);

        // Người điền phiếu - bắt buộc, để còn gọi lại khi thông tin có vấn đề
        $config['submitter_name'] = $get('submitter_name');
        $config['submitter_role'] = $get('submitter_role');
        $config['contact_phone']  = $get('contact_phone');

        // Thông tin in trên bill - shop nào đọc được thì gõ, không thì thôi,
        // bộ phận triển khai tự đọc từ ảnh
        $config['bill_shop_name'] = $get('bill_shop_name');
        $config['bill_address']   = $get('bill_address');
        $config['bill_phone']     = $get('bill_phone');

        // Ngân hàng chọn từ danh sách: 1 ô select gói cả BIN, mã và tên để shop
        // khỏi gõ tay sai chính tả, gây lệch khi đấu VietQR. Bỏ chọn thì xoá cả
        // ba, không để sót tên ngân hàng cũ bên cạnh số tài khoản mới.
        $config['bank_bin']  = '';
        $config['bank_code'] = '';
        $config['bank_name'] = '';

        $picked = $get('bank_pick');
        if ($picked !== '') {
            $bank = self::find_bank($picked);
            if ($bank) {
                $config['bank_bin']  = $bank['bin'];
                $config['bank_code'] = $bank['code'];
                $config['bank_name'] = $bank['name'];
            }
        }

        /*
         * Hai ảnh, xử lý y hệt nhau: chỉ đụng tới khi shop thực sự chọn file
         * mới. Đã gửi từ lần trước mà lần này không chọn lại thì giữ nguyên ảnh
         * cũ - shop chỉ cần bổ sung đúng thứ còn thiếu, không phải làm lại từ đầu.
         */
        $uploads = array(
            $file_key    => array('qr_image_url', 'qr_attachment_id'),
            'bill_image' => array('bill_image_url', 'bill_attachment_id'),
        );

        foreach ($uploads as $key => $targets) {
            if (empty($_FILES[$key]['name'])) {
                continue;
            }

            $upload = self::handle_qr_upload($key);

            if (is_wp_error($upload)) {
                return $upload;
            }

            $config[$targets[0]] = $upload['url'];
            $config[$targets[1]] = $upload['attachment_id'];
        }

        /*
         * Bắt buộc: hai tấm ảnh + ba ô thông tin người điền. Ngân hàng, số tài
         * khoản, thông tin trên bill và ghi chú đều để trống được - shop nào
         * biết thì điền, không thì bộ phận triển khai tự đọc từ ảnh.
         *
         * missing_items() đọc từ option đã lưu, nên phải ghi tạm $config vào chỗ
         * nó đọc được. Ở đây kiểm thẳng trên $config cho gọn và không đụng DB.
         */
        $missing = array();

        if ($config['qr_image_url'] === '')   { $missing[] = 'ảnh mã QR'; }
        if ($config['bill_image_url'] === '') { $missing[] = 'ảnh phiếu bán hàng'; }
        if ($config['submitter_name'] === '') { $missing[] = 'họ tên người điền'; }
        if ($config['contact_phone'] === '')  { $missing[] = 'số điện thoại'; }
        if ($config['submitter_role'] === '') { $missing[] = 'chức vụ tại cửa hàng'; }

        if ($missing) {
            return new WP_Error(
                'missing',
                'Còn thiếu: ' . implode(', ', $missing) . '.'
            );
        }

        // Bước cam kết: phải tick thì mới nhận. Có mốc thời gian để sau này còn
        // biết ai đã xác nhận thông tin này là đúng, vào lúc nào.
        if (empty($input['confirm'])) {
            return new WP_Error(
                'not_confirmed',
                'Vui lòng tích vào ô cam kết các thông tin trên là đúng.'
            );
        }

        $config['confirmed_at'] = current_time('mysql');

        $user                        = wp_get_current_user();
        $config['submitted_by']      = intval($user->ID);
        $config['submitted_by_name'] = $user->display_name !== '' ? $user->display_name : $user->user_login;
        $config['submitted_at']      = current_time('mysql');
        $config['submit_count']      = intval($current['submit_count']) + 1;

        update_option(self::OPTION_KEY, $config);

        // Bản gốc đã đổi -> bảng tổng hợp phải theo, và quay về trạng thái chờ duyệt
        self::sync_to_global(get_current_blog_id(), $config, true);

        return $config;
    }

    /**
     * Đưa ảnh QR vào thư viện media của site hiện tại.
     *
     * @return array|WP_Error array('url', 'attachment_id')
     */
    private static function handle_qr_upload($file_key = 'qr_image')
    {
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';

        $file = $_FILES[$file_key];

        // Gọi tên đúng tấm ảnh đang lỗi: form có HAI ô ảnh, báo chung chung thì
        // shop không biết phải chụp lại cái nào.
        $label = ($file_key === 'bill_image') ? 'Ảnh phiếu bán hàng' : 'Ảnh mã QR';
        $name  = isset($file['name']) ? ' ("' . sanitize_file_name($file['name']) . '")' : '';

        if (!empty($file['error']) && $file['error'] !== UPLOAD_ERR_OK) {
            return new WP_Error('upload_error', $label . $name . ': tải lên không thành công (mã lỗi ' . intval($file['error']) . ').');
        }

        // Chỉ nhận ảnh. Kiểm bằng nội dung file chứ không tin phần mở rộng.
        $check = wp_check_filetype_and_ext($file['tmp_name'], $file['name']);
        $allowed = array('image/jpeg', 'image/png', 'image/webp', 'image/gif');

        if (empty($check['type']) || !in_array($check['type'], $allowed, true)) {
            return new WP_Error(
                'bad_type',
                $label . $name . ': chỉ nhận ảnh JPG, PNG, WEBP hoặc GIF. Nếu chụp bằng iPhone, '
                . 'vào Cài đặt > Camera > Định dạng và chọn "Tương thích nhất", rồi chụp lại.'
            );
        }

        // Ảnh chụp từ điện thoại thường 1-3MB, 8MB là quá thoải mái
        if ($file['size'] > 8 * 1024 * 1024) {
            return new WP_Error('too_big', $label . $name . ': lớn hơn 8MB. Vui lòng chụp lại hoặc giảm dung lượng ảnh.');
        }

        $attachment_id = media_handle_upload($file_key, 0);

        if (is_wp_error($attachment_id)) {
            return $attachment_id;
        }

        $url = wp_get_attachment_url($attachment_id);
        if (!$url) {
            return new WP_Error('no_url', 'Đã tải ảnh lên nhưng không lấy được đường dẫn ảnh.');
        }

        return array(
            'url'           => $url,
            'attachment_id' => intval($attachment_id),
        );
    }

    /* ===================================================================
     * QUẢN TRỊ DUYỆT
     * =================================================================== */

    /** Quản trị bấm Đồng ý / Yêu cầu gửi lại, kèm ghi chú */
    public static function ajax_review()
    {
        check_ajax_referer(self::NONCE_ADMIN, 'nonce');

        if (!current_user_can('manage_network')) {
            wp_send_json_error(array('message' => 'Bạn không có quyền duyệt.'));
        }

        global $wpdb;

        $blog_id = isset($_POST['blog_id']) ? intval($_POST['blog_id']) : 0;
        $status  = isset($_POST['status']) ? sanitize_text_field(wp_unslash($_POST['status'])) : '';
        $note    = isset($_POST['admin_note']) ? sanitize_textarea_field(wp_unslash($_POST['admin_note'])) : '';

        $allowed = array(self::STATUS_PENDING, self::STATUS_APPROVED, self::STATUS_REJECTED);
        if ($blog_id <= 0 || !in_array($status, $allowed, true)) {
            wp_send_json_error(array('message' => 'Dữ liệu không hợp lệ.'));
        }

        $user = wp_get_current_user();
        $now  = current_time('mysql');

        $updated = $wpdb->update(
            self::table(),
            array(
                'admin_status'     => $status,
                'admin_note'       => $note,
                'reviewed_by'      => intval($user->ID),
                'reviewed_by_name' => $user->display_name !== '' ? $user->display_name : $user->user_login,
                'reviewed_at'      => $now,
                'updated_at'       => $now,
            ),
            array('blog_id' => $blog_id)
        );

        if ($updated === false) {
            wp_send_json_error(array('message' => 'Không lưu được, vui lòng thử lại.'));
        }

        wp_send_json_success(array(
            'blog_id'          => $blog_id,
            'admin_status'     => $status,
            'admin_note'       => $note,
            'reviewed_by_name' => $user->display_name,
            'reviewed_at'      => $now,
        ));
    }

    /**
     * Quét lại option của từng site để dựng lại bảng tổng hợp.
     *
     * Chạy theo lô (RESCAN_BATCH site mỗi lượt) vì 650 lần switch_to_blog trong
     * một request là chắc chắn hết thời gian chờ. JS gọi lại nhiều lượt cho tới
     * khi done = true.
     */
    public static function ajax_rescan()
    {
        check_ajax_referer(self::NONCE_ADMIN, 'nonce');

        if (!current_user_can('manage_network')) {
            wp_send_json_error(array('message' => 'Bạn không có quyền thực hiện thao tác này.'));
        }

        $offset = isset($_POST['offset']) ? max(0, intval($_POST['offset'])) : 0;

        // Lô đầu tiên: dựng lại luôn bản đồ tên shop, vì "quét lại" đúng là thao
        // tác người dùng bấm khi thấy dữ liệu trên trang không còn khớp thực tế.
        if ($offset === 0) {
            self::get_site_names_map(true);
        }

        $sites = TGS_POS_Site::sites(array(
            'number'   => self::RESCAN_BATCH,
            'offset'   => $offset,
            'orderby'  => 'id',
            'order'    => 'ASC',
            'archived' => 0,
            'deleted'  => 0,
            'spam'     => 0,
        ));

        $found = 0;
        foreach ($sites as $site) {
            $blog_id = intval($site->blog_id);
            $config  = self::get_shop_config($blog_id);

            // Site chưa gửi gì thì không tạo dòng rác trong bảng tổng hợp
            if ($config['qr_image_url'] === '' && $config['account_number'] === '') {
                continue;
            }

            self::sync_to_global($blog_id, $config, false);
            $found++;
        }

        $scanned = $offset + count($sites);

        wp_send_json_success(array(
            'scanned' => $scanned,
            'found'   => $found,
            'done'    => count($sites) < self::RESCAN_BATCH,
            'offset'  => $scanned,
        ));
    }

    /* ===================================================================
     * DỮ LIỆU CHO TRANG TỔNG HỢP
     * =================================================================== */

    /** Đếm số shop đang hoạt động có mã - dùng cho thanh tiến trình khi quét */
    public static function count_shops()
    {
        global $wpdb;

        if (!self::site_code_column_exists()) {
            return intval($wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->blogs} WHERE deleted = 0 AND archived = 0 AND spam = 0"));
        }

        return intval($wpdb->get_var(
            "SELECT COUNT(*) FROM {$wpdb->blogs}
             WHERE tgs_site_code IS NOT NULL AND tgs_site_code <> ''
               AND deleted = 0 AND archived = 0 AND spam = 0"
        ));
    }

    /**
     * Toàn bộ shop kèm tình trạng gửi QR.
     *
     * Đi từ bảng blogs rồi LEFT JOIN sang bảng QR: shop CHƯA gửi vẫn phải hiện
     * ra - đó mới là danh sách cần đi đòi. Nếu đi từ bảng QR thì shop chưa gửi
     * biến mất khỏi báo cáo, đúng nhóm mình cần nhìn nhất.
     */
    public static function get_all_shops_with_qr()
    {
        global $wpdb;

        $table    = self::table();
        $has_code = self::site_code_column_exists();
        $code_col = $has_code ? 'b.tgs_site_code' : "''";
        $code_cond = $has_code ? "AND b.tgs_site_code IS NOT NULL AND b.tgs_site_code <> ''" : '';

        $rows = $wpdb->get_results(
            "SELECT b.blog_id,
                    {$code_col} AS site_code,
                    b.domain,
                    b.path,
                    q.qr_image_url, q.qr_type,
                    q.bill_image_url, q.bill_shop_name, q.bill_address, q.bill_phone,
                    q.bank_bin, q.bank_code, q.bank_name,
                    q.account_number, q.account_holder,
                    q.submitter_name, q.submitter_role, q.contact_phone,
                    q.confirmed_at, q.shop_note,
                    q.submitted_by_name, q.submitted_at, q.submit_count,
                    q.admin_status, q.admin_note, q.reviewed_by_name, q.reviewed_at,
                    q.site_name AS cached_name
             FROM {$wpdb->blogs} b
             LEFT JOIN {$table} q ON q.blog_id = b.blog_id
             WHERE b.deleted = 0 AND b.archived = 0 AND b.spam = 0
             {$code_cond}"
        );

        if (empty($rows)) {
            return array();
        }

        $names = self::get_site_names_map();

        $shops = array();
        foreach ($rows as $row) {
            $has_qr   = !empty($row->qr_image_url);
            $has_bill = !empty($row->bill_image_url);

            // "Đã gửi" = có bất kỳ dấu vết nào, kể cả mới nộp một nửa. Nhóm nộp
            // thiếu vẫn phải hiện ra để còn đi đòi nốt phần còn lại.
            $has_data = $has_qr || $has_bill || !empty($row->account_number);

            // Tên shop: ưu tiên bản đã lưu trong bảng QR (luôn mới nhất tại thời
            // điểm shop bấm lưu), thiếu thì lấy từ bản đồ tên đã cache.
            $site_name = !empty($row->cached_name)
                ? $row->cached_name
                : (isset($names[$row->blog_id]) ? $names[$row->blog_id] : '');

            $shops[] = array(
                'blog_id'           => intval($row->blog_id),
                'site_code'         => (string) $row->site_code,
                'site_name'         => $site_name !== '' ? $site_name : ('Shop ' . $row->site_code),
                'site_url'          => 'https://' . untrailingslashit($row->domain) . $row->path,
                'admin_url'         => get_admin_url($row->blog_id, 'admin.php?page=' . self::PAGE_SHOP),
                'has_data'          => $has_data,
                'has_qr'            => $has_qr,
                'has_bill'          => $has_bill,
                'qr_image_url'      => (string) $row->qr_image_url,
                'qr_type'           => (string) $row->qr_type,
                'bill_image_url'    => (string) $row->bill_image_url,
                'bill_shop_name'    => (string) $row->bill_shop_name,
                'bill_address'      => (string) $row->bill_address,
                'bill_phone'        => (string) $row->bill_phone,
                'bank_bin'          => (string) $row->bank_bin,
                'bank_code'         => (string) $row->bank_code,
                'bank_name'         => (string) $row->bank_name,
                'account_number'    => (string) $row->account_number,
                'account_holder'    => (string) $row->account_holder,
                'submitter_name'    => (string) $row->submitter_name,
                'submitter_role'    => (string) $row->submitter_role,
                'contact_phone'     => (string) $row->contact_phone,
                'confirmed_at'      => (string) $row->confirmed_at,
                'shop_note'         => (string) $row->shop_note,
                'submitted_by_name' => (string) $row->submitted_by_name,
                'submitted_at'      => (string) $row->submitted_at,
                'submit_count'      => intval($row->submit_count),
                'admin_status'      => $has_data ? ((string) $row->admin_status ?: self::STATUS_PENDING) : '',
                'admin_note'        => (string) $row->admin_note,
                'reviewed_by_name'  => (string) $row->reviewed_by_name,
                'reviewed_at'       => (string) $row->reviewed_at,
            );
        }

        // Sắp theo mã shop kiểu tự nhiên (2001, 2002... 8001) cho dễ dò
        usort($shops, function ($a, $b) {
            return strnatcasecmp($a['site_code'], $b['site_code']);
        });

        return $shops;
    }

    /** Transient giữ bản đồ blog_id => tên shop */
    const TRANSIENT_NAMES = 'tgs_pos_qr_site_names';

    /**
     * Bản đồ blog_id => tên shop cho TOÀN BỘ site.
     *
     * Tên shop nằm trong bảng options của từng site nên không JOIN được: muốn đủ
     * 650 cái tên thì phải hỏi 650 lần. Trang tổng hợp lại luôn cần cả những
     * shop chưa gửi gì (đó mới là nhóm phải đi đòi), nên không né được.
     *
     * Vì vậy hỏi một lần rồi cache 12 tiếng. Tên shop gần như không đổi, mà đổi
     * thì nút "Quét lại toàn hệ thống" cũng dựng lại bản đồ này.
     */
    public static function get_site_names_map($force = false)
    {
        if (!$force) {
            $cached = get_site_transient(self::TRANSIENT_NAMES);
            if (is_array($cached)) {
                return $cached;
            }
        }

        $map    = array();
        $offset = 0;

        // Lấy theo lô để không nạp toàn bộ đối tượng site vào bộ nhớ một lúc
        do {
            $sites = TGS_POS_Site::sites(array(
                'number'   => 200,
                'offset'   => $offset,
                'orderby'  => 'id',
                'order'    => 'ASC',
                'archived' => 0,
                'deleted'  => 0,
                'spam'     => 0,
                'fields'   => 'ids',
            ));

            foreach ($sites as $blog_id) {
                $map[intval($blog_id)] = (string) TGS_POS_Site::opt($blog_id, 'blogname', '');
            }

            $offset += count($sites);
        } while (count($sites) === 200);

        set_site_transient(self::TRANSIENT_NAMES, $map, 12 * HOUR_IN_SECONDS);

        return $map;
    }

    /* ===================================================================
     * DANH MỤC NGÂN HÀNG
     * =================================================================== */

    /**
     * Danh sách ngân hàng kèm mã BIN của NAPAS.
     *
     * VietQR định danh ngân hàng bằng BIN chứ không phải tên, nên phải gói sẵn
     * ở đây: shop chọn tên quen thuộc, hệ thống giữ đúng con số cần khi đấu nối.
     * Bảng wp_global_bank (tgs_bank_manager) là danh mục kế toán, KHÔNG có cột
     * BIN, nên không thay thế được danh sách này.
     */
    public static function banks()
    {
        return array(
            array('bin' => '970415', 'code' => 'ICB',       'name' => 'VietinBank'),
            array('bin' => '970436', 'code' => 'VCB',       'name' => 'Vietcombank'),
            array('bin' => '970418', 'code' => 'BIDV',      'name' => 'BIDV'),
            array('bin' => '970405', 'code' => 'VBA',       'name' => 'Agribank'),
            array('bin' => '970448', 'code' => 'OCB',       'name' => 'OCB'),
            array('bin' => '970422', 'code' => 'MB',        'name' => 'MB Bank'),
            array('bin' => '970407', 'code' => 'TCB',       'name' => 'Techcombank'),
            array('bin' => '970416', 'code' => 'ACB',       'name' => 'ACB'),
            array('bin' => '970432', 'code' => 'VPB',       'name' => 'VPBank'),
            array('bin' => '970423', 'code' => 'TPB',       'name' => 'TPBank'),
            array('bin' => '970403', 'code' => 'STB',       'name' => 'Sacombank'),
            array('bin' => '970437', 'code' => 'HDB',       'name' => 'HDBank'),
            array('bin' => '970454', 'code' => 'VCCB',      'name' => 'Ngân hàng Bản Việt (BVBank)'),
            array('bin' => '970429', 'code' => 'SCB',       'name' => 'SCB'),
            array('bin' => '970441', 'code' => 'VIB',       'name' => 'VIB'),
            array('bin' => '970443', 'code' => 'SHB',       'name' => 'SHB'),
            array('bin' => '970431', 'code' => 'EIB',       'name' => 'Eximbank'),
            array('bin' => '970426', 'code' => 'MSB',       'name' => 'MSB'),
            array('bin' => '970427', 'code' => 'VAB',       'name' => 'VietABank'),
            array('bin' => '970428', 'code' => 'NAB',       'name' => 'Nam A Bank'),
            array('bin' => '970430', 'code' => 'PGB',       'name' => 'PGBank'),
            array('bin' => '970433', 'code' => 'VIETBANK',  'name' => 'VietBank'),
            array('bin' => '970438', 'code' => 'BVB',       'name' => 'BaoViet Bank'),
            array('bin' => '970440', 'code' => 'SEAB',      'name' => 'SeABank'),
            array('bin' => '970446', 'code' => 'COOPBANK',  'name' => 'Co-opBank'),
            array('bin' => '970449', 'code' => 'LPB',       'name' => 'LPBank'),
            array('bin' => '970452', 'code' => 'KLB',       'name' => 'KienLongBank'),
            array('bin' => '970400', 'code' => 'SGICB',     'name' => 'SaigonBank'),
            array('bin' => '970409', 'code' => 'BAB',       'name' => 'BacA Bank'),
            array('bin' => '970412', 'code' => 'PVCB',      'name' => 'PVcomBank'),
            array('bin' => '970414', 'code' => 'OCEANBANK', 'name' => 'OceanBank'),
            array('bin' => '970419', 'code' => 'NCB',       'name' => 'NCB'),
            array('bin' => '970421', 'code' => 'VRB',       'name' => 'VRB'),
            array('bin' => '970425', 'code' => 'ABB',       'name' => 'ABBANK'),
            array('bin' => '970434', 'code' => 'IVB',       'name' => 'Indovina Bank'),
            array('bin' => '970442', 'code' => 'HLBVN',     'name' => 'Hong Leong Việt Nam'),
            array('bin' => '546034', 'code' => 'CAKE',      'name' => 'CAKE by VPBank'),
            array('bin' => '546035', 'code' => 'Ubank',     'name' => 'Ubank by VPBank'),
            array('bin' => '963388', 'code' => 'TIMO',      'name' => 'Timo by BVBank'),
            array('bin' => '971011', 'code' => 'VNPTMONEY', 'name' => 'VNPT Money'),
            array('bin' => '971005', 'code' => 'VIETTELMONEY', 'name' => 'Viettel Money'),
        );
    }

    /** Tìm ngân hàng theo BIN - dùng khi shop chọn từ dropdown */
    public static function find_bank($bin)
    {
        foreach (self::banks() as $bank) {
            if ($bank['bin'] === $bin) {
                return $bank;
            }
        }
        return null;
    }

    /* ===================================================================
     * TIỆN ÍCH NHỎ
     * =================================================================== */

    /**
     * Shop này đã nộp đủ chưa.
     *
     * Modal nhắc nhở trên giao diện POS dựa vào đúng câu hỏi này: còn thiếu một
     * thứ bắt buộc nào là vẫn nhắc tiếp, và nhắc đúng thứ đang thiếu.
     */
    public static function is_configured($blog_id = 0)
    {
        return count(self::missing_items($blog_id)) === 0;
    }

    /**
     * Quay lại trang shop kèm thông báo.
     *
     * Nội dung thông báo đi qua transient chứ không nhét vào URL: câu tiếng Việt
     * có dấu bị mã hoá trên thanh địa chỉ vừa xấu vừa dễ vỡ.
     */
    private static function redirect_with_notice($redirect, $type, $message)
    {
        set_transient(self::notice_key(), array('type' => $type, 'message' => $message), 60);

        wp_safe_redirect(add_query_arg('tgs_qr_notice', $type, $redirect));
        exit;
    }

    /** Thông báo gắn với từng người dùng, không để hai người đá nhau */
    public static function notice_key()
    {
        return 'tgs_pos_qr_notice_' . get_current_user_id();
    }

    /** Lấy và xoá luôn thông báo - hiện đúng một lần */
    public static function pull_notice()
    {
        $notice = get_transient(self::notice_key());

        if ($notice) {
            delete_transient(self::notice_key());
        }

        return is_array($notice) ? $notice : null;
    }
}
