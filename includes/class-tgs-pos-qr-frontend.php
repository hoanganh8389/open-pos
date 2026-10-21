<?php
/**
 * Class TGS_POS_QR_Frontend
 *
 * Đưa việc khai báo QR ra thẳng giao diện bán hàng (localhost/pos), vì nhân
 * viên shop làm việc cả ngày ở đó chứ gần như không vào wp-admin.
 *
 * Hai lối vào, dùng chung MỘT modal:
 *   1. Menu "Cấu hình QR" trong nhóm Thiết lập trên thanh trên cùng.
 *   2. Chưa gửi đủ thì tự bật và KHOÁ LẠI - không có nút đóng, không bấm ra
 *      ngoài được, không Esc được. Gửi đủ mới bán hàng được.
 *
 * Vì sao là modal chứ không phải một trang POS riêng: các trang POS
 * (pos-settings, pos-training...) là bài viết WordPress được tạo trong
 * tmdpos_add_pos_screen() lúc có người mở wp-admin. Shop không vào wp-admin thì
 * trang không bao giờ được tạo, mà đây là việc phải chạy được ngay trên toàn bộ
 * shop trong tuần triển khai. Modal thì không phụ thuộc gì cả.
 *
 * @package tgs_pos
 */

if (!defined('ABSPATH')) {
    exit;
}

class TGS_POS_QR_Frontend
{
    const NONCE = 'tgs_pos_qr_front';

    /** Giá trị url của mục menu - JS bắt đúng chuỗi này để mở modal */
    const MENU_SENTINEL = '#tgs-qr-config';

    public static function init()
    {
        add_action('wp_enqueue_scripts', array(__CLASS__, 'enqueue_assets'));
        add_action('wp_footer', array(__CLASS__, 'render_modal'));
        add_action('wp_ajax_tgs_pos_qr_front_save', array(__CLASS__, 'ajax_save'));
    }

    /**
     * Các trang thuộc giao diện POS.
     *
     * Phải phủ ĐỦ mọi trang có thanh menu, không được rút gọn: mục "Cấu hình QR"
     * hiện trên menu ở tất cả các trang này, mà modal lại chỉ in ở những trang
     * kể tên đây. Thiếu trang nào thì ở trang đó bấm vào mục menu sẽ không ra gì.
     *
     * Danh sách giữ khớp với $pos_pages trong Tmdpos_Init::front_style_script().
     */
    private static function is_pos_screen()
    {
        if (is_admin() || !is_user_logged_in()) {
            return false;
        }

        // Trang con mở trong khung modal của menu thu gọn: đã có modal bọc ngoài
        // rồi, chồng thêm modal nhắc nhở nữa thì rối.
        if (isset($_GET['compact_embed']) && (string) $_GET['compact_embed'] === '1') {
            return false;
        }

        return is_page(array(
            'pos', 'pos-dashboard', 'pos-customers', 'pos-orders', 'pos-selling-policies',
            'pos-settings', 'pos-viettel-tax', 'pos-transfer-request', 'pos-transfer-request-create',
            'pos-adjustment-export', 'pos-adjustment-export-create', 'pos-internal-transfers',
            'pos-money-transfer', 'pos-money-transfer-create', 'pos-return-history', 'pos-activity-log',
            'pos-stock-report', 'pos-stock-ledger', 'pos-cskh-log', 'pos-sales-report',
            'pos-sales-summary', 'pos-stock-max-existing', 'pos-stock-max-new',
            'pos-expiring', 'pos-training',
        ));
    }

    public static function enqueue_assets()
    {
        if (!self::is_pos_screen()) {
            return;
        }

        $css_path = TMDPOS_PLUGIN_PATH . 'assets/css/tgs-pos-qr-modal.css';
        $js_path  = TMDPOS_PLUGIN_PATH . 'assets/js/tgs-pos-qr-modal.js';

        wp_enqueue_style(
            'tgs-pos-qr-modal',
            TMDPOS_PLUGIN_URL . 'assets/css/tgs-pos-qr-modal.css',
            array(),
            file_exists($css_path) ? filemtime($css_path) : TMDPOS_PLUGIN_VERSION
        );

        wp_enqueue_script(
            'tgs-pos-qr-modal',
            TMDPOS_PLUGIN_URL . 'assets/js/tgs-pos-qr-modal.js',
            array('jquery'),
            file_exists($js_path) ? filemtime($js_path) : TMDPOS_PLUGIN_VERSION,
            true
        );

        wp_localize_script('tgs-pos-qr-modal', 'tgsPosQrModal', array(
            'ajaxUrl'    => admin_url('admin-ajax.php'),
            'nonce'      => wp_create_nonce(self::NONCE),
            'sentinel'   => self::MENU_SENTINEL,
            'configured' => TGS_POS_QR_Config::is_configured(),
            'canEdit'    => TGS_POS_QR_Config::can_submit(),
            'shopName'   => get_bloginfo('name'),

            /*
             * CHƯA GỬI ẢNH THÌ VẪN BÁN HÀNG ĐƯỢC.
             *
             * Bản trước khoá cứng: chưa gửi đủ ảnh QR và ảnh phiếu là không đóng
             * modal được, không bán được. Đứng ở quầy mà chưa kịp chụp ảnh thì
             * cả cửa hàng dừng lại — cái giá đó lớn hơn nhiều so với việc thu
             * ảnh chậm vài hôm.
             *
             * Nay chỉ còn là lời nhắc: tự mở khi chưa gửi đủ, nhưng bấm "Để
             * sau" là đóng được và bán tiếp.
             */
            // 22/10/2026: TẮT tự mở (người dùng yêu cầu bỏ lời nhắc). Shop cần nộp vẫn mở tay ở Thiết lập → Cấu hình QR.
            // Muốn bật lại: 'autoOpen' => !TGS_POS_QR_Config::is_configured().
            'autoOpen'   => false,
        ));
    }

    /** Modal in ở footer để không chen vào layout POS */
    public static function render_modal()
    {
        if (!self::is_pos_screen()) {
            return;
        }

        $config   = TGS_POS_QR_Config::get_shop_config();
        $banks    = TGS_POS_QR_Config::banks();
        $can_edit = TGS_POS_QR_Config::can_submit();
        $has_qr   = $config['qr_image_url'] !== '';
        $has_bill = $config['bill_image_url'] !== '';

        // Danh sách thứ còn thiếu - modal nói thẳng ra để shop bổ sung đúng cái
        // đang thiếu, không bắt làm lại từ đầu
        $missing = TGS_POS_QR_Config::missing_items();

        require TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-qr-modal.php';
    }

    /**
     * Lưu từ modal POS.
     *
     * Dùng lại đúng lõi save_config() của trang wp-admin nên luật làm sạch dữ
     * liệu và luật "phải có ảnh hoặc số TK" y hệt nhau, không có bản thứ hai.
     */
    public static function ajax_save()
    {
        check_ajax_referer(self::NONCE, 'nonce');

        if (!TGS_POS_QR_Config::can_submit()) {
            wp_send_json_error(array('message' => 'Phiên đăng nhập đã hết hạn. Vui lòng tải lại trang rồi gửi lại.'));
        }

        $result = TGS_POS_QR_Config::save_config($_POST);

        if (is_wp_error($result)) {
            wp_send_json_error(array('message' => $result->get_error_message()));
        }

        wp_send_json_success(array(
            'message'        => 'Đã gửi đủ thông tin. Cảm ơn cửa hàng!',
            'qr_image_url'   => $result['qr_image_url'],
            'bill_image_url' => $result['bill_image_url'],
            'submitted_by'   => $result['submitter_name'] !== '' ? $result['submitter_name'] : $result['submitted_by_name'],
            'submitted_at'   => mysql2date('H:i d/m/Y', $result['submitted_at']),
        ));
    }
}
