<?php

/**
 * POS Layout Tailwind - Enhanced Modern POS Interface v2
 * 
 * Features:
 * - Left sidebar navigation
 * - Multi-tab orders with confirmation
 * - Customer search dropdown
 * - Payment method selection with QR
 * - KiotViet-style receipt
 * 
 * @package WooCommerce Point Of Sale
 * @since 1.0.2
 * @author BizGPT Team
 */

// Exit if accessed directly

include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-theme-accent.php';
include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-sidebar.php';

// Get settings
// $pos_table = $wpdb->base_prefix . "tmd_pos";
// $general_data = $wpdb->get_row("SELECT * FROM $pos_table WHERE `tmd_option` = 'tmd_general_option'");
// $generalpotiondatas = !empty($general_data->tmd_option_value) ? json_decode($general_data->tmd_option_value) : '';

// Get bank settings
// Get current user
$current_user = wp_get_current_user();

// Nhân viên HTsoft đã MÓC với WP user này (Cấu hình → Quản lý nhân viên → htsoft_nvid).
// Dùng làm "Nhân viên phụ trách" hiển thị trên POS + để gửi NVID kèm hoá đơn bán lẻ.
$tgs_htsoft_nvid   = '';
$tgs_htsoft_nvcode = '';
$tgs_htsoft_nvname = '';
if (method_exists('TGS_Staff_Data', 'get_htsoft_nvid')) {
    $tgs_htsoft_nvid = TGS_Staff_Data::get_htsoft_nvid($current_user->ID);
    if ($tgs_htsoft_nvid !== '') {
        global $wpdb;
        $__nv_t = $wpdb->base_prefix . 'htsoft_nhanvien'; // global: chung toàn network
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $__nv_t)) === $__nv_t) {
            $__nv = $wpdb->get_row($wpdb->prepare("SELECT NVCODE, NVTEN FROM {$__nv_t} WHERE NVID=%s", $tgs_htsoft_nvid), ARRAY_A);
            if ($__nv) {
                $tgs_htsoft_nvcode = (string) $__nv['NVCODE'];
                $tgs_htsoft_nvname = (string) $__nv['NVTEN'];
            }
        }
    }
}
// Nhãn: ưu tiên tên nhân viên HTsoft đã móc; chưa móc thì dùng tên WP user.
$tgs_cashier_label = $tgs_htsoft_nvname !== ''
    ? $tgs_htsoft_nvname . ($tgs_htsoft_nvcode ? ' (' . $tgs_htsoft_nvcode . ')' : '')
    : $current_user->display_name;

// Store info (lấy từ WordPress hoặc TGS settings)
// Tên cửa hàng: ưu tiên "Tên cửa hàng" khai ở Cài đặt → còn trống mới dùng blogname.
$store_name = get_bloginfo('name');
$store_name_setting = trim((string) get_option('tgs_shop_name', ''));
if ($store_name_setting !== '') {
    $store_name = $store_name_setting;
}
$store_address = get_option('tgs_shop_address', get_bloginfo('description'));
$store_phone = get_option('tgs_shop_phone', '1900636605');
$store_website = get_option('tgs_shop_website', 'www.thegioisua.com');
$store_hours = get_option('tgs_shop_hours', '7h - 21h30');
$store_logo = get_option('tgs_shop_logo', '');
$startup_logo = TMDPOS_PLUGIN_URL . 'assets/images/logo.webp';

if (!function_exists('tgs_pos_normalize_current_site_logo_url')) {
    function tgs_pos_normalize_current_site_logo_url($logo_url)
    {
        $logo_url = trim((string) $logo_url);
        if ($logo_url === '') {
            return '';
        }

        $parsed_logo = wp_parse_url($logo_url);
        $current_home = wp_parse_url(home_url('/'));
        if (empty($parsed_logo['host']) || empty($current_home['host'])) {
            return $logo_url;
        }

        if (strcasecmp((string) $parsed_logo['host'], (string) $current_home['host']) === 0) {
            return $logo_url;
        }

        $logo_path = (string) ($parsed_logo['path'] ?? '');
        $uploads_marker = '/wp-content/uploads/';
        $uploads_pos = strpos($logo_path, $uploads_marker);
        if ($uploads_pos === false) {
            return $logo_url;
        }

        $relative_upload_path = substr($logo_path, $uploads_pos + strlen($uploads_marker));
        if ($relative_upload_path === false || $relative_upload_path === '') {
            return $logo_url;
        }

        $upload_dir = wp_get_upload_dir();
        $current_upload_base = (string) ($upload_dir['baseurl'] ?? '');
        if ($current_upload_base === '') {
            return $logo_url;
        }

        return trailingslashit($current_upload_base) . ltrim($relative_upload_path, '/');
    }
}

$store_logo = tgs_pos_normalize_current_site_logo_url($store_logo);
// Compact layout is now the only supported UI. Classic UI was removed.
$layout_mode = 'compact';
$is_compact_layout = true;
$is_compact_embed = isset($_GET['compact_embed']) && (string) $_GET['compact_embed'] === '1';
$bank_info = [
    'bankId' => (string) get_option('tgs_bank_id', ''),
    'accountNo' => (string) get_option('tgs_bank_account_no', ''),
    'accountName' => (string) get_option('tgs_bank_account_name', ''),
];
$prefetched_sale_codes = [];
if (class_exists('TGS_POS_Ajax_Order') && method_exists('TGS_POS_Ajax_Order', 'reserve_prefetched_sale_codes')) {
    $prefetched_sale_codes = TGS_POS_Ajax_Order::reserve_prefetched_sale_codes(10);
}

// HÌNH THỨC THANH TOÁN đã đồng bộ + tick "Hiện POS" (show_pos=1) — cho modal Đa HTTT.
// Loại Tiền mặt / QR VTB CT (= "Chuyển khoản" cũ, đã gộp) / Đa HTTT (đã có sẵn ngoài). value = HTTTID để đẩy đúng phiếu thu.
$tgs_htsoft_pms = [];
if (isset($wpdb)) {
    $__pm_t = $wpdb->base_prefix . 'htsoft_hinhthuctt'; // global: chung toàn network
    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $__pm_t)) === $__pm_t) {
        foreach ((array) $wpdb->get_results(
            "SELECT HTTTID, HTTTTEN, HASDETAIL, PaidByQRCode, NHID FROM {$__pm_t}
              WHERE show_pos=1 AND HTTTTEN NOT IN (N'Tiền mặt', N'Chuyển khoản', N'QR VTB CT', N'Đa HTTT')
              ORDER BY SortOrder, HTTTTEN",
            ARRAY_A
        ) as $__pm) {
            $tgs_htsoft_pms[] = [
                'value'    => 'httt_' . $__pm['HTTTID'],
                'htttid'   => (string) $__pm['HTTTID'],
                'label'    => (string) $__pm['HTTTTEN'],
                'nhid'     => (string) ($__pm['NHID'] ?? ''),
                'via_bank' => (int) ($__pm['HASDETAIL'] ?? 0) ? 1 : 0,
            ];
        }
    }
}

if (
    $bank_info['bankId'] === '' &&
    $bank_info['accountNo'] === '' &&
    $bank_info['accountName'] === ''
) {
    $bank_info = null;
}
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>

<head>
    <meta charset="<?php bloginfo('charset'); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <?php if (class_exists('TGS_POS_PWA')) { TGS_POS_PWA::print_head_tags(); } ?>

    <?php
    /*
     * Trả tỉ lệ phóng về mốc mặc định. Đặt NGAY ĐÂY, trước mọi thẻ <link>: nó
     * phải chạy xong trước lần vẽ đầu tiên, không thì người dùng thấy trang nảy
     * một cái từ 150% về 100%.
     */
    require TMDPOS_PLUGIN_PATH . 'templates/front/partials/dat-ti-le-man.php';

    // Nút tải lại cố định (góc dưới-trái, chỉ PC).
    require TMDPOS_PLUGIN_PATH . 'templates/front/partials/nut-tai-lai.php';
    ?>

    <!-- Tailwind CSS (local) -->
    <link rel="stylesheet" href="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/css/tailwind.min.css'); ?>">
    <!-- Bootstrap CSS -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <!-- Custom POS Tailwind Styles -->
    <link rel="stylesheet"
        href="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/css/pos-tailwind.css'); ?>?ver=<?php echo filemtime(TMDPOS_PLUGIN_PATH . 'assets/css/pos-tailwind.css'); ?>">
    <!-- Có ?ver: file này được sửa tay mỗi khi cần thêm utility Tailwind mà bản
         build tĩnh không có, thiếu cache-buster là trình duyệt giữ bản cũ. -->
    <link rel="stylesheet"
        href="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/css/pos-tailwind-utilities.css'); ?>?ver=<?php echo filemtime(TMDPOS_PLUGIN_PATH . 'assets/css/pos-tailwind-utilities.css'); ?>">
    <link rel="stylesheet"
        href="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/css/pos-column-resizer.css'); ?>?ver=<?php echo filemtime(TMDPOS_PLUGIN_PATH . 'assets/css/pos-column-resizer.css'); ?>">
    <script src="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/js/alpine.min.js'); ?>" defer></script>
    <!-- Barcode detector uses native API when available, ZXing fallback is loaded below -->
    <!-- Bootstrap JS Bundle (includes Popper) -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

    <!-- POS App Config -->
    <script>
    window.posTailwindConfig = {
        ajaxUrl: '<?php echo admin_url('admin-ajax.php'); ?>',
        nonce: '<?php echo wp_create_nonce('tmd_pos_nonce'); ?>',
        tgsNonce: '<?php echo wp_create_nonce('tgs_pos_nonce'); ?>',
        homeUrl: '<?php echo esc_js(home_url()); ?>',
        dashboardUrl: '<?php echo esc_js(home_url('pos-dashboard')); ?>',
        loginUrl: '<?php echo esc_js(wp_login_url(home_url('pos'))); ?>',
        storeName: '<?php echo esc_js($store_name); ?>',
        storeAddress: '<?php echo esc_js($store_address); ?>',
        storePhone: '<?php echo esc_js($store_phone); ?>',
        storeWebsite: '<?php echo esc_js($store_website); ?>',
        storeHours: '<?php echo esc_js($store_hours); ?>',
        storeLogo: '<?php echo esc_js($store_logo); ?>',
        cashierName: '<?php echo esc_js($tgs_cashier_label); ?>',
        wpUserName: '<?php echo esc_js($current_user->display_name); ?>',
        htsoftNvid: '<?php echo esc_js($tgs_htsoft_nvid); ?>',
        htsoftNvCode: '<?php echo esc_js($tgs_htsoft_nvcode); ?>',
        htsoftNvName: '<?php echo esc_js($tgs_htsoft_nvname); ?>',
        bankInfo: <?php echo wp_json_encode($bank_info); ?>,
        selectedCategoryPaths: <?php echo json_encode(get_option('tgs_pos_selected_categories', [])); ?>,
        blogId: <?php echo intval(get_current_blog_id()); ?>,
        materialPolicyKey: '<?php echo esc_js(
            class_exists('TGS_POS_Material_Policy') && method_exists('TGS_POS_Material_Policy', 'get_effective_settings_cache_key')
                ? TGS_POS_Material_Policy::get_effective_settings_cache_key()
                : 'default'
        ); ?>',
        /* Nguồn bán — danh sách và giá trị mặc định lấy từ TGS_POS_Sale_Source,
           đúng bản mà server dùng để kiểm tra khi lưu. */
        saleSourceOptions: <?php echo wp_json_encode(
                                class_exists('TGS_POS_Sale_Source') ? TGS_POS_Sale_Source::options() : [],
                                JSON_UNESCAPED_UNICODE
                            ); ?>,
        saleSourceDefault: <?php echo wp_json_encode(
                                class_exists('TGS_POS_Sale_Source') ? TGS_POS_Sale_Source::DEFAULT_SOURCE : '',
                                JSON_UNESCAPED_UNICODE
                            ); ?>,
        /* Lý do xuất — như Nguồn bán ở trên, nhưng mỗi lựa chọn có cả mã lẫn
           nhãn (xem TGS_POS_Export_Reason). */
        exportReasonOptions: <?php echo wp_json_encode(
                                class_exists('TGS_POS_Export_Reason') ? TGS_POS_Export_Reason::options() : [],
                                JSON_UNESCAPED_UNICODE
                            ); ?>,
        exportReasonDefault: <?php echo wp_json_encode(
                                class_exists('TGS_POS_Export_Reason') ? TGS_POS_Export_Reason::DEFAULT_CODE : '',
                                JSON_UNESCAPED_UNICODE
                            ); ?>,
        /*
         * TỰ ĐỘNG IN BILL SAU KHI RA ĐƠN — ĐANG BẬT.
         *
         * Bill sẽ tự gọi lệnh in ngay sau khi thanh toán/hoàn tất bước thuế.
         * Muốn in không hiện Chrome Print Preview, Chrome phải chạy kiosk mode
         * với tham số --kiosk-printing (website không thể tự bấm nút Print của
         * hộp thoại hệ thống).
         *
         * Có thể tắt riêng một shop bằng: update_option('tgs_pos_auto_print_bill', 0)
         * Hoặc tắt toàn bộ bằng: add_filter('tgs_pos_auto_print_bill', '__return_false')
         */
        autoPrintBill: <?php echo (int) apply_filters('tgs_pos_auto_print_bill', 1); ?>,
        prefetchedSaleCodes: <?php echo wp_json_encode($prefetched_sale_codes); ?>,
        /* Hình thức TT đã đồng bộ + tick Hiện POS (cho modal Đa HTTT). */
        htsoftPaymentMethods: <?php echo wp_json_encode($tgs_htsoft_pms); ?>,
        /* Mã QR động sống 5 phút; có đồng hồ đếm ngược trên modal QR. */
        // Thời hạn mã QR động — cùng số với TGS_POS_Ajax_Order::qr_ttl_seconds() (60 phút)
        qrCountdownSeconds: <?php echo (int) (class_exists('TGS_POS_Ajax_Order') && method_exists('TGS_POS_Ajax_Order', 'qr_ttl_seconds') ? TGS_POS_Ajax_Order::qr_ttl_seconds() : 3600); ?>,
        /*
         * ─── NGUYÊN LIỆU DỰNG NỘI DUNG CHUYỂN KHOẢN Ở CLIENT ────────────
         *
         * Nội dung dạng: <mã shop>QR<5 ký tự ngẫu nhiên> - <TÊN SHOP>
         *                VD: 25624QR42AB3 - LYTHUONGKIET2
         *
         * Server chỉ đưa hai phần CỐ ĐỊNH (mã shop, tên shop đã bỏ dấu);
         * 5 ký tự ngẫu nhiên do client tự sinh cho các màn QR TĨNH / XEM
         * TRƯỚC — xem buildQrMemo() trong pos-payment.js.
         *
         * QR THẬT (có bản ghi thanh toán) vẫn dùng `qr_url` do server dựng:
         * chuỗi ngẫu nhiên ở đó sinh MỘT lần rồi ghi vào cột `content`, vì
         * đối soát tiền về phải dò đúng chuỗi đã phát đi.
         * Xem TTCK_API::build_qr_content().
         */
        qrShopCode: <?php echo wp_json_encode(
                        class_exists('TGS_POS_Sale_Code') && method_exists('TGS_POS_Sale_Code', 'site_prefix')
                            ? TGS_POS_Sale_Code::site_prefix()
                            : 'CNTEST'
                    ); ?>,
        qrTransferContent: <?php echo wp_json_encode(
                                class_exists('TTCK_API') && method_exists('TTCK_API', 'shop_display_name')
                                    ? TTCK_API::shop_display_name()
                                    : $store_name,
                                JSON_UNESCAPED_UNICODE
                            ); ?>
    };
    </script>

    <!-- TEMP DEBUG CACHE FIX START: remove this block after local testing -->
    <?php $pos_debug_cache_ver = filemtime(TMDPOS_PLUGIN_PATH . 'assets/js/pos-debug-cache-reset.js'); ?>
    <script
        src="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/js/pos-debug-cache-reset.js'); ?>?ver=<?php echo $pos_debug_cache_ver; ?>">
    </script>
    <!-- TEMP DEBUG CACHE FIX END -->

    <!-- POS Module Scripts (load before main app) -->
    <?php
    // Lấy mtime mới nhất của TẤT CẢ file js trong assets/js. Trước đây danh sách này
    // liệt kê tay và thiếu pos-barcode.js / pos-category.js / pos-ui.js, nên sửa các
    // file đó xong trình duyệt vẫn nạp bản cache cũ.
    $pos_js_files = glob(TMDPOS_PLUGIN_PATH . 'assets/js/*.js') ?: [];
    $pos_js_mtime = $pos_js_files ? max(array_map('filemtime', $pos_js_files)) : filemtime(__FILE__);
    // Ghép phiên bản plugin để vẫn phá cache khi công cụ deploy giữ nguyên mtime của file.
    $pos_js_ver = TMDPOS_PLUGIN_VERSION . '-' . $pos_js_mtime;
    ?>
    <script
        src="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/js/pos-persistence.js'); ?>?ver=<?php echo $pos_js_ver; ?>">
    </script>
    <script
        src="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/js/pos-keyboard.js'); ?>?ver=<?php echo $pos_js_ver; ?>">
    </script>
    <script
        src="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/js/pos-dashboard.js'); ?>?ver=<?php echo $pos_js_ver; ?>">
    </script>
    <script src="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/js/pos-notes.js'); ?>?ver=<?php echo $pos_js_ver; ?>">
    </script>
    <script
        src="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/js/pos-split-payment.js'); ?>?ver=<?php echo $pos_js_ver; ?>">
    </script>
    <script
        src="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/js/pos-gift-lots.js'); ?>?ver=<?php echo $pos_js_ver; ?>">
    </script>
    <!--
        Gom sự kiện rồi gửi theo lô. Nạp TRƯỚC pos-barcode.js vì hàm tìm hàng
        gọi tới window.tgsPosActivity. Bản thân nó không chặn gì: chỉ khai
        vài hàm rồi thôi.
    -->
    <script
        src="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/js/pos-activity-beacon.js'); ?>?ver=<?php echo $pos_js_ver; ?>">
    </script>

    <!-- Simple Search - học từ trang Đơn hàng (load TRƯỚC pos-barcode.js) -->
    <script
        src="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/js/pos-product-simple-search.js'); ?>?ver=<?php echo $pos_js_ver; ?>">
    </script>
    <script src="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/js/pos-barcode.js'); ?>?ver=<?php echo $pos_js_ver; ?>">
    </script>
    <script
        src="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/js/pos-category.js'); ?>?ver=<?php echo $pos_js_ver; ?>">
    </script>
    <script src="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/js/pos-cart.js'); ?>?ver=<?php echo $pos_js_ver; ?>">
    </script>
    <!-- Cổng kiểm tra tồn/giá trước khi ra đơn — phải nạp sau pos-cart.js -->
    <script
        src="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/js/pos-cart-verify.js'); ?>?ver=<?php echo $pos_js_ver; ?>">
    </script>
    <script
        src="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/js/pos-customer.js'); ?>?ver=<?php echo $pos_js_ver; ?>">
    </script>
    <!--
        Tra khách xuyên shop khi tìm trong shop không ra. Nạp SAU pos-customer.js
        vì searchCustomer() gọi sang; bản thân nó chỉ khai thêm phương thức.
    -->
    <script
        src="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/js/pos-global-customer.js'); ?>?ver=<?php echo $pos_js_ver; ?>">
    </script>
    <!-- Tra mã số thuế — dùng chung với trang DS Gửi Thuế -->
    <script
        src="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/js/pos-tax-lookup.js'); ?>?ver=<?php echo $pos_js_ver; ?>">
    </script>
    <!--
        BẢNG KIỂU EXCEL — kéo giãn cột, lọc từng cột, sắp xếp.

        Dùng chung với các trang tiện ích (Sổ kho theo mặt hàng). Màn bán hàng
        trước nay không nạp, nay nạp để modal lịch sử mua toàn hệ thống dùng.

        THỨ TỰ HAI THẺ NÀY QUAN TRỌNG: smart-grid gọi window.TgsPosColumnResizer
        để gắn tay kéo cột — không có thì `bindResizers()` lặng lẽ bỏ qua, mất
        tính năng mà không báo gì. `defer` của smart-grid hiện che được chuyện
        đó, nhưng đó là may chứ không phải thiết kế.

        (Bản trên origin đặt column-resizer ở dưới, gần pos-ui.js. Nếu merge sau
        này lại đẻ ra thẻ thứ hai ở đó thì bỏ thẻ kia đi, đừng nạp hai lần.)
    -->
    <script src="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/js/pos-column-resizer.js'); ?>?ver=<?php echo $pos_js_ver; ?>">
    </script>
    <!-- smart-grid tự tìm `table.pos-smart-grid` / `table[data-pos-smart-grid]`,
         có MutationObserver nên bảng do Alpine dựng sau cũng được gắn. -->
    <script defer
        src="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/js/pos-smart-grid.js'); ?>?ver=<?php echo $pos_js_ver; ?>">
    </script>
    <script>
        window.tgsHtsoftPolicyCompositeEnabled = <?php
            echo ((bool) get_site_option('tgs_htsoft_policy_feature_enabled', false)
                && (bool) get_site_option('tgs_htsoft_policy_composite_enabled', false)
                && !(defined('TGS_HTSOFT_POLICY_FORCE_OFF') && TGS_HTSOFT_POLICY_FORCE_OFF)) ? 'true' : 'false';
        ?>;
    </script>
    <script
        src="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/js/pos-promotion.js'); ?>?ver=<?php echo $pos_js_ver; ?>">
    </script>
    <?php
    /*
     * Luật "khách lẻ ⇒ Bán cho người tiêu dùng" — MỘT file duy nhất, dùng chung
     * cho bill in ở quầy, các màn xem trước, và trang tra cứu hoá đơn của khách.
     * Phải khớp với TGS_Viettel_Invoice_Flow_Service::is_retail_buyer() bên PHP.
     *
     * Nạp TRƯỚC những file gọi nó (pos-receipt-template.js, pos-order.js).
     */
    ?>
    <script
        src="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/js/tgs-retail-buyer.js'); ?>?ver=<?php echo filemtime(TMDPOS_PLUGIN_PATH . 'assets/js/tgs-retail-buyer.js'); ?>">
    </script>
    <script
        src="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/js/pos-receipt-template.js'); ?>?ver=<?php echo filemtime(TMDPOS_PLUGIN_PATH . 'assets/js/pos-receipt-template.js'); ?>">
    </script>
    <script src="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/js/pos-payment.js'); ?>?ver=<?php echo $pos_js_ver; ?>">
    </script>
    <script src="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/js/pos-order.js'); ?>?ver=<?php echo $pos_js_ver; ?>">
    </script>
    <?php // QR chuyển khoản gắn theo tab hoá đơn — bọc hàm của pos-payment.js / pos-order.js, nạp NGAY SAU chúng ?>
    <script src="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/js/pos-qr-tab.js'); ?>?ver=<?php echo esc_attr($pos_js_ver . '.' . @filemtime(TMDPOS_PLUGIN_PATH . 'assets/js/pos-qr-tab.js')); ?>">
    </script>
    <?php
    /*
     * Polling VietinBank API ngay sau khi QR hiện — class VTBPoller sinh ra tự
     * động nếu tab "VietinBank API" trong plugin thanh-toan-chuyen-khoan đã cấu
     * hình. Nạp SAU pos-payment/pos-order vì VTBPoller.start() được gọi từ
     * pos-payment.startVtbPolling().
     */
    $vtb_nonce = wp_create_nonce('tgs_pos_vtb_check_payment');
    ?>
    <link rel="stylesheet"
        href="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/css/pos-vietinbank-check.css'); ?>?ver=<?php echo (int) filemtime(TMDPOS_PLUGIN_PATH . 'assets/css/pos-vietinbank-check.css'); ?>">
    <script>
        window.tgsVtbCheck = {
            ajaxUrl: <?php echo wp_json_encode(admin_url('admin-ajax.php')); ?>,
            nonce: <?php echo wp_json_encode($vtb_nonce); ?>
        };
    </script>
    <script defer
        src="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/js/pos-vietinbank-check.js'); ?>?ver=<?php echo (int) filemtime(TMDPOS_PLUGIN_PATH . 'assets/js/pos-vietinbank-check.js'); ?>">
    </script>
    <div class="tgs-pos-vtb-toast" role="status" aria-live="polite" style="display:none;"></div>
    <script
        src="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/js/pos-return-tax-preview.js'); ?>?ver=<?php echo filemtime(TMDPOS_PLUGIN_PATH . 'assets/js/pos-return-tax-preview.js'); ?>">
    </script>
    <script
        src="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/js/pos-exchange-return.js'); ?>?ver=<?php echo $pos_js_ver; ?>">
    </script>
    <script src="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/js/pos-ui.js'); ?>?ver=<?php echo $pos_js_ver; ?>">
    </script>
    <?php if (class_exists('TGS_POS_Manual_Promotion_Fallback') && TGS_POS_Manual_Promotion_Fallback::is_enabled()):
        $manual_promo_dir = TMDPOS_PLUGIN_PATH . 'features/manual-promotion-fallback/';
        $manual_promo_url = TMDPOS_PLUGIN_URL . 'features/manual-promotion-fallback/';
    ?>
    <link rel="stylesheet"
        href="<?php echo esc_url($manual_promo_url . 'assets/manual-promotion-fallback.css'); ?>?ver=<?php echo (int) filemtime($manual_promo_dir . 'assets/manual-promotion-fallback.css'); ?>">
    <script
        src="<?php echo esc_url($manual_promo_url . 'assets/manual-promotion-fallback.js'); ?>?ver=<?php echo (int) filemtime($manual_promo_dir . 'assets/manual-promotion-fallback.js'); ?>">
    </script>
    <?php endif; ?>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/xlsx/0.18.5/xlsx.full.min.js"></script>
    <script
        src="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/js/pos-htsoft-import.js'); ?>?ver=<?php echo $pos_js_ver; ?>">
    </script>
    <script
        src="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/js/pos-fake-stock.js'); ?>?ver=<?php echo $pos_js_ver; ?>">
    </script>
    <!-- Quà tặng ngoài chờ kế toán duyệt — nạp TRƯỚC pos-tailwind.js: hàm
         giftApprovalCheckoutGate() được submitOrder() (pos-order.js) gọi
         ngay từ đầu, và initPosApp() đọc window.posGiftApprovalMethods lúc
         gộp mixin. Xem assets/js/pos-gift-approval.js. -->
    <script
        src="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/js/pos-gift-approval.js'); ?>?ver=<?php echo $pos_js_ver; ?>">
    </script>
    <?php
    /*
     * Bộ điều hướng màn của luồng màn chạm bản 2 — CHỈ nạp khi giao diện đó
     * đang bật cho lần dựng trang này. Site để bản cũ thì không tốn thêm một
     * byte nào, và cũng không có thêm một hàm nào lẫn vào component.
     *
     * Phải nạp TRƯỚC pos-tailwind.js: initPosApp() đọc window.posMobileFlowMethods
     * ngay lúc gộp mixin.
     */
    if (class_exists('TGS_POS_Mobile_V2') && TGS_POS_Mobile_V2::is_active()) : ?>
    <script
        src="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/js/pos-mobile-flow.js'); ?>?ver=<?php echo $pos_js_ver; ?>">
    </script>
    <?php // Màn "Kiểm hàng" — gắn thêm hàm vào posMobileFlowMethods, phải nạp SAU pos-mobile-flow.js, TRƯỚC pos-tailwind.js ?>
    <script
        src="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/js/pos-mobile-stock-check.js'); ?>?ver=<?php echo esc_attr($pos_js_ver . '.' . @filemtime(TMDPOS_PLUGIN_PATH . 'assets/js/pos-mobile-stock-check.js')); ?>">
    </script>
    <?php endif; ?>
    <!-- POS App Script (main - must load after modules) -->
    <script
        src="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/js/pos-tailwind.js'); ?>?ver=<?php echo $pos_js_ver; ?>">
    </script>
    <?php tgs_pos_render_theme_accent_bootstrap(); ?>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700;800&display=swap"
        rel="stylesheet">
    <style>
    .bg-cyan-500,
    .bg-cyan-600 {
        background-color: var(--pos-accent) !important;
    }

    .text-cyan-600 {
        color: var(--pos-accent) !important;
    }

    .hover\:bg-cyan-600:hover,
    .hover\:bg-cyan-500:hover {
        background-color: var(--pos-accent) !important;
    }

    .focus\:ring-cyan-400:focus {
        /* box-shadow: 0 0 0 2px var(--pos-accent) !important; */
    }

    /*
     * Chặn "kéo xuống để tải lại" và "vuốt mép để quay lại" — BẰNG CSS.
     *
     * Trước đây hai việc này do JS làm, bằng hai listener `touchmove` không
     * passive gắn lên cả document (pos-ui.js). Cái giá là toàn trang mất đường
     * cuộn nhanh: mỗi lần ngón tay nhúc nhích, trình duyệt phải chờ JS chạy
     * xong mới được cuộn — cuộn lên khựng từng nhịp, mà máy mạnh cũng khựng.
     *
     * `overscroll-behavior: contain` lo cả hai, trình duyệt tự xử, không tốn
     * một sự kiện nào. Khai cả hai trục: `-y` chặn kéo-để-tải-lại, `-x` chặn
     * vuốt-mép-quay-lại.
     */
    body {
        overscroll-behavior: contain;
        font-family: 'Manrope', sans-serif;
    }

    #pos-tailwind-app {
        overscroll-behavior: contain;
        touch-action: pan-y;
        height: 98vh;
        font-family: 'Manrope', sans-serif !important;
    }

    #pos-tailwind-app button,
    #pos-tailwind-app input,
    #pos-tailwind-app select,
    #pos-tailwind-app textarea {
        font-family: inherit;
    }

    .sidebar-panel button,
    .sidebar-panel [role="button"] {
        -webkit-tap-highlight-color: transparent;
    }

    /* Allow scrolling for specific areas */
    .overflow-y-auto,
    input,
    textarea {
        touch-action: auto;
    }

    .pos-desktop-promo-float {
        position: absolute;
        top: 0;
        right: 0;
        width: 52rem;
        max-width: 90%;
        z-index: 25;
        pointer-events: none;
        transform-origin: top right;
    }

    .pos-desktop-promo-float__panel {
        pointer-events: auto;
        box-shadow: 0 18px 48px rgba(15, 23, 42, 0.16);
        transform-origin: top right;
        will-change: transform, opacity, filter;
    }

    .pos-modal-layer {
        z-index: 1200;
    }

    .pos-modal-layer--raised {
        z-index: 1201;
    }

    .pos-session-expired-backdrop {
        background: rgba(2, 6, 23, 0.7);
        backdrop-filter: blur(4px);
        -webkit-backdrop-filter: blur(4px);
    }

    .pos-session-expired-card {
        border-radius: 32px;
        border: 1px solid rgba(255, 255, 255, 0.2);
    }

    .pos-desktop-promo-float-enter,
    .pos-desktop-promo-float-leave {
        transition: opacity 280ms cubic-bezier(0.22, 1, 0.36, 1), transform 320ms cubic-bezier(0.22, 1, 0.36, 1), filter 280ms ease;
    }

    .pos-desktop-promo-float-enter-start,
    .pos-desktop-promo-float-leave-end {
        opacity: 0;
        transform: translate3d(54px, 0, 0) scale(0.82);
        filter: blur(6px);
    }

    .pos-desktop-promo-float-enter-end,
    .pos-desktop-promo-float-leave-start {
        opacity: 1;
        transform: translate3d(0, 0, 0) scale(1);
        filter: blur(0);
    }

    .pos-promo-detail-enter,
    .pos-promo-detail-leave {
        overflow: hidden;
        transform-origin: top right;
        transition: opacity 220ms ease, transform 260ms cubic-bezier(0.22, 1, 0.36, 1), max-height 320ms cubic-bezier(0.22, 1, 0.36, 1);
    }

    .pos-promo-detail-enter-start,
    .pos-promo-detail-leave-end {
        opacity: 0;
        transform: translate3d(0, -10px, 0) scale(0.98);
        max-height: 0;
    }

    .pos-promo-detail-enter-end,
    .pos-promo-detail-leave-start {
        opacity: 1;
        transform: translate3d(0, 0, 0) scale(1);
        max-height: 36rem;
    }

    @media (min-width: 1536px) {
        .pos-desktop-promo-float {
            right: 0;
            /* width: 23rem; */
            max-width: 90%;
        }
    }

    /* ── Palette POS: giữ đúng 6 màu chính, contrast cao cho ca dài ──
       Đặt ở :root chứ KHÔNG scope trong .pos-compact-shell, vì các modal
       (Tiện ích, Khuyến mãi…) render ngoài shell — scope trong shell thì
       var() ở đó thành undefined và nút mất luôn nền. */
    :root {
        --pos-c-primary: #2563EB;
        --pos-c-primary-dark: #1D4ED8;
        --pos-c-success: #16A34A;
        --pos-c-success-dark: #15803D;
        --pos-c-danger: #DC2626;
        --pos-c-bg: #F4F6F9;
        --pos-c-card: #FFFFFF;
        --pos-c-border: #D6DEE8;
        --pos-c-text: #1F2937;
        --pos-c-text-muted: #5B6777;
        --pos-c-zebra: #F8FAFC;
        --pos-c-hover: #E7F0FE;

        /* Map biến cũ sang palette mới: toàn bộ rule sẵn có đổi màu theo mà
           không phải sửa từng chỗ. */
        --pos-compact-border-strong: var(--pos-c-border);
        --pos-compact-border-mid: #E2E8F0;
        --pos-compact-border-soft: #E8EDF3;
        --pos-compact-border-accent: var(--pos-c-primary);
        --pos-compact-bg-accent: var(--pos-c-primary);
        --pos-compact-orange-accent: #F59E0B;
    }

    .pos-compact-shell {
        background: var(--pos-c-bg);
        color: var(--pos-c-text);
        font-family: 'Manrope', sans-serif;
        font-size: 14px;
        -webkit-font-smoothing: antialiased;
        padding: 10px;
        min-height: 0;
        /* Khung ngoài KHÔNG cuộn. Cuộn phải nằm trong vùng bảng hàng, nếu
           không header và dải khách hàng sẽ trôi mất khi giỏ nhiều dòng. */
        height: 100%;
        overflow: hidden;
    }

    .pos-compact-shell input,
    .pos-compact-shell select,
    .pos-compact-shell textarea,
    .pos-compact-shell button {
        font-family: inherit;
    }

    .pos-compact-shell__grid {
        display: grid;
        /* minmax(0, 1fr) + height xác định: vùng bảng luôn vừa đúng phần còn
           lại của màn hình và tự cuộn bên trong. Nếu đặt sàn cứng (260px) thì
           trên màn thấp grid sẽ tràn và cắt mất nút Thanh toán. */
        grid-template-rows: auto minmax(0, 1fr) auto;
        gap: 8px;
        height: 100%;
        min-height: 0;
    }

    .pos-compact-panel {
        background: var(--pos-c-card);
        border: 1px solid var(--pos-c-border);
        border-radius: 14px;
        box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04), 0 6px 16px rgba(15, 23, 42, 0.05);
    }

    .pos-compact-panel--header {
        display: grid;
        /*
         * MỘT cột, hai hàng: hàng trên gộp chung logo+tên shop VÀ menu (gọn
         * màn hình), hàng dưới là "Lý do xuất…" + công cụ.
         */
        grid-template-columns: minmax(0, 1fr);
        gap: 4px;
        padding: 6px 10px 2px;
        position: relative;
        overflow: visible;
        z-index: 15;
    }

    /* Hàng trên: logo+tên shop bên trái, menu bên phải (thẻ nhân viên tự
       đẩy sát mép phải trong .pos-compact-menu, xem margin-left: auto). */
    .pos-compact-top-row {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 14px;
        min-width: 0;
    }

    .pos-compact-top-row > .pos-compact-menu {
        flex: 1 1 auto;
        min-width: 0;
    }

    .pos-compact-brand {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 8px;
        min-width: 0;
        flex-shrink: 0;
    }

    /* Logo trở lại, nhưng nằm NGANG cạnh tên shop (hàng riêng, không còn cột
       hẹp) nên chỉ cần cao vừa phải, không chiếm hết bề ngang như trước. */
    .pos-compact-brand__logo {
        display: block;
        height: 28px;
        width: auto;
        max-width: 120px;
        object-fit: contain;
        flex-shrink: 0;
    }

    .pos-compact-brand__title {
        margin: 0;
        font-size: 15px;
        line-height: 1.2;
        font-weight: 700;
        color: var(--pos-c-text);
        letter-spacing: -0.01em;
    }

    .pos-compact-header-main {
        display: grid;
        gap: 5px;
        overflow: visible;
    }

    .pos-compact-menu {
        position: relative;
        z-index: 40;
        display: flex;
        /*
         * Cho xuống dòng. `nowrap` thì khi hết chỗ — đổi độ phân giải, hay chỉ
         * cần để zoom 125% (viewport CSS còn ~1536px, chưa chạm breakpoint nào)
         * — các nút không co nữa mà đẩy nhau chạy hẳn ra ngoài khung.
         * Thêm một dòng thì xấu hơn chút; tràn ra ngoài thì hỏng hẳn.
         */
        flex-wrap: wrap;
        /* Khoảng cách đều 8px theo hệ spacing */
        gap: 8px;
        justify-content: flex-start;
        align-items: center;
        overflow: visible;
        padding: 3px 4px 2px;
        /* border: 1px solid var(--pos-compact-border-soft); */
        border-radius: 10px;
        /* background: linear-gradient(180deg, #fdfefe 0%, #edf4fd 100%); */
        scrollbar-width: thin;
        scrollbar-color: #9fb4cc transparent;
    }

    .pos-compact-menu::-webkit-scrollbar {
        height: 8px;
    }

    .pos-compact-menu::-webkit-scrollbar-track {
        background: transparent;
    }

    .pos-compact-menu::-webkit-scrollbar-thumb {
        background: #a8bcd3;
        border-radius: 999px;
    }

    .pos-compact-menu__btn {
        appearance: none;
        -webkit-appearance: none;
        display: inline-flex;
        align-items: center;
        gap: 7px;
        border: 1px solid var(--pos-c-primary);
        background: var(--pos-c-primary);
        color: #fff;
        border-radius: 8px;
        font-size: 12.5px;
        line-height: 1;
        font-weight: 600;
        padding: 10px 12px;
        text-decoration: none;
        box-shadow: 0 1px 2px rgba(15, 23, 42, 0.08);
        transition: background 0.16s ease, border-color 0.16s ease, box-shadow 0.16s ease;
        flex: 0 0 auto;
        white-space: nowrap;
    }

    .pos-compact-menu__btn:hover,
    .pos-compact-menu__btn:focus-visible {
        background: var(--pos-c-primary-dark);
        border-color: var(--pos-c-primary-dark);
        box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.18);
        outline: none;
    }

    button.pos-compact-menu__btn {
        border-width: 1px;
        border-style: solid;
    }

    /*
     * Dải trạng thái "Quà tặng ngoài chờ kế toán duyệt" — xem
     * assets/js/pos-gift-approval.js (giftApprovalBannerText/Class()).
     * Bốn trạng thái, bốn màu: đang soạn (xám) → đã gửi (vàng, chờ) →
     * đã duyệt (xanh) hoặc bị từ chối (đỏ).
     */
    .pos-gift-approval-banner {
        display: flex;
        align-items: center;
        gap: 8px;
        margin: 8px 10px 0;
        padding: 9px 12px;
        border-radius: 10px;
        font-size: 12.5px;
        font-weight: 600;
        background: #f1f5f9;
        color: #334155;
        border: 1px solid #e2e8f0;
    }
    .pos-gift-approval-banner .bx { font-size: 16px; flex: 0 0 auto; }
    .pos-gift-approval-banner span { flex: 1 1 auto; }
    .pos-gift-approval-banner.is-composing { background: #f1f5f9; color: #334155; border-color: #e2e8f0; }
    .pos-gift-approval-banner.is-pending { background: #fef9c3; color: #854d0e; border-color: #fde047; }
    .pos-gift-approval-banner.is-approved { background: #dcfce7; color: #166534; border-color: #86efac; }
    .pos-gift-approval-banner.is-rejected { background: #fee2e2; color: #991b1b; border-color: #fca5a5; }
    .pos-gift-approval-banner__cta {
        appearance: none;
        border: none;
        border-radius: 7px;
        padding: 7px 12px;
        font-size: 12px;
        font-weight: 700;
        background: #d97706;
        color: #fff;
        cursor: pointer;
        flex: 0 0 auto;
        white-space: nowrap;
    }
    .pos-gift-approval-banner__cta:hover { background: #b45309; }

    /* Cụm tài khoản đẩy sát mép phải: bên trái là điều hướng, bên phải là
       "mình đang là ai / thoát ra" — hai loại việc thì tách hai đầu. */
    .pos-compact-menu__group--account {
        margin-left: auto;
    }

    .pos-compact-menu__group--account .pos-compact-menu__group-items {
        left: auto;
        right: 0;
    }

    .pos-compact-account {
        gap: 8px;
        padding: 4px 10px 4px 4px;
        border-color: var(--pos-compact-border-soft);
        background: #fff;
        color: #0f172a;
        border-radius: 999px;
        text-align: left;
    }

    .pos-compact-account__avatar {
        flex: 0 0 auto;
        width: 28px;
        height: 28px;
        border-radius: 999px;
        background: var(--pos-c-primary);
        color: #fff;
        display: inline-flex;
        align-items: center;
        justify-content: center;
    }

    .pos-compact-account__avatar svg {
        width: 15px;
        height: 15px;
    }

    .pos-compact-account__text {
        display: grid;
        gap: 1px;
        min-width: 0;
    }

    /* Nhãn không được xuống dòng: cột hẹp là nó vỡ hai dòng và đội cao cả
       thanh menu, kéo lệch mọi thứ bên cạnh. Thà cắt đuôi. */
    .pos-compact-account__eyebrow {
        font-size: 9px;
        line-height: 1.4;
        font-weight: 700;
        letter-spacing: 0.06em;
        text-transform: uppercase;
        color: var(--pos-c-text-muted);
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .pos-compact-account__name {
        font-size: 12.5px;
        line-height: 1.2;
        font-weight: 700;
        color: #0f172a;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    /*
     * Màn hẹp thì bỏ nhãn "NHÂN VIÊN PHỤ TRÁCH", chỉ giữ avatar + tên.
     *
     * Nút này thay cho nút "Đăng xuất" cũ nhưng rộng hơn nó, mà hàng menu ở
     * 125% vốn đã sát. Nhãn phụ là thứ bỏ được: cái avatar đã nói đủ đây là
     * tài khoản, còn tên thì vẫn nguyên.
     */
    @media (max-width: 1440px) {
        .pos-compact-account__eyebrow {
            display: none;
        }

        .pos-compact-account__name {
            font-size: 12px;
        }
    }

    .pos-compact-account__logout {
        border-color: #FCA5A5 !important;
        background: #FEF2F2 !important;
        color: #B91C1C !important;
    }

    .pos-compact-menu__btn--muted {
        color: #fff;
        background: #4B5F7A;
        border-color: #4B5F7A;
    }

    /* Menu được đẩy ra khỏi nhóm con vì ngày nào cũng phải liếc qua (Kiểm tra
       gửi thuế). Viền đậm hơn một chút để tách khỏi các nhóm bên cạnh, nhưng
       KHÔNG dùng màu cảnh báo — nó là việc thường ngày, không phải báo động. */
    .pos-compact-menu__btn--promoted {
        color: #1D4ED8;
        background: #EFF6FF;
        border-color: #BFDBFE;
    }

    .pos-compact-menu__btn--promoted:hover {
        background: #DBEAFE;
        border-color: #93C5FD;
    }

    /*
     * GIAO DIỆN BÁN HÀNG — chỉ nổi bật CHO TỚI KHI site đó mở xem một lần.
     *
     * Nổi bật là để báo "có tính năng mới", xem một lần là xong việc của nó. Để
     * nổi mãi thì thành nhiễu, và nhân viên bắt đầu bỏ qua mọi thứ được tô nổi
     * bật — kể cả cái thật sự cần chú ý sau này.
     *
     * Mở trang chọn là ghi nhận đã xem (TGS_POS_Shop_Theme::mark_seen), class
     * .is-new biến mất và nút về kiểu nhạt như các mục khác.
     */
    .pos-compact-menu__btn--promoted-shop_theme.is-new {
        background: #F3E8FF;
        border-color: #C4B5FD;
        color: #6D28D9;
        position: relative;
    }

    .pos-compact-menu__btn--promoted-shop_theme.is-new:hover {
        background: #E9D5FF;
        border-color: #A78BFA;
    }

    /* Chấm báo mới: đứng yên, không nhấp nháy — nhấp nháy giữa ca bán là mệt mắt */
    .pos-compact-menu__btn--promoted-shop_theme.is-new::after {
        content: '';
        position: absolute;
        top: -3px;
        right: -3px;
        width: 7px;
        height: 7px;
        border-radius: 999px;
        background: #F59E0B;
        box-shadow: 0 0 0 2px #fff;
    }

    /* Nút của người test: một ô vuông xám nhạt, không chữ, cỡ bằng icon.
       Người test biết chỗ là đủ; nhân viên đứng quầy không cần thấy một nút
       "điều chỉnh tồn kho" nằm giữa thanh menu bán hàng. */
    .pos-compact-menu__btn--tester {
        color: #CBD5E1;
        background: #FFFFFF;
        border-color: #E5E7EB;
        padding: 6px;
        gap: 0;
        box-shadow: none;
        opacity: 0.55;
    }

    .pos-compact-menu__btn--tester:hover {
        color: #B45309;
        border-color: #FCD34D;
        background: #FFFBEB;
        opacity: 1;
    }

    .pos-compact-menu__btn--tester .pos-compact-menu__icon {
        width: 13px;
        height: 13px;
    }

    /* Hành động phá hoại (Xóa giỏ): mặc định trung tính, nhỏ hơn, chỉ chuyển
       đỏ khi hover. Màu đỏ thường trực ở cạnh nút Thanh toán dễ gây bấm nhầm
       và tạo lo lắng không cần thiết suốt ca làm. */
    .pos-compact-menu__btn--danger {
        color: #6B7280;
        background: #FFFFFF;
        border-color: #E5E7EB;
        font-size: 12px;
        padding: 5px 12px;
        box-shadow: none;
    }

    .pos-compact-menu__btn--danger:hover,
    .pos-compact-menu__btn--danger:focus-visible {
        color: #fff;
        background: var(--pos-c-danger);
        border-color: var(--pos-c-danger);
        box-shadow: 0 0 0 3px rgba(220, 38, 38, 0.18);
    }

    .pos-compact-menu__btn--light {
        color: var(--pos-c-text);
        background: var(--pos-c-card);
        border-color: var(--pos-c-border);
        box-shadow: 0 1px 2px rgba(15, 23, 42, 0.05);
    }

    .pos-compact-menu__btn--light:hover,
    .pos-compact-menu__btn--light:focus-visible {
        background: #F1F5F9;
        border-color: #A9BACE;
        box-shadow: 0 0 0 3px rgba(148, 163, 184, 0.18);
    }

    .pos-compact-menu__icon {
        width: 15px;
        height: 15px;
        flex: 0 0 15px;
    }

    .pos-compact-menu__group {
        position: relative;
        display: inline-flex;
        align-items: center;
        gap: 5px;
        flex: 0 0 auto;
    }

    .pos-compact-menu__group-items {
        position: absolute;
        top: calc(100% + 6px);
        left: 0;
        z-index: 100;
        display: flex;
        flex-direction: column;
        align-items: stretch;
        gap: 6px;
        width: max-content;
        min-width: 230px;
        max-width: 320px;
        max-height: min(70vh, 520px);
        overflow: visible;
        visibility: hidden;
        pointer-events: none;
        /* Panel TRẮNG có đổ bóng cho MỌI dropdown (đồng bộ với mega Báo cáo) */
        box-sizing: border-box;
        padding: 12px;
        border: 1px solid #e5e7eb;
        border-radius: 14px;
        background: #ffffff;
        box-shadow: 0 24px 48px -16px rgba(15, 23, 42, 0.28),
            0 6px 16px -8px rgba(15, 23, 42, 0.14);
        /* Đóng TỨC THÌ: không giữ panel hiện thêm 0.75s như trước (chờ khó chịu) */
        transition: none;
    }

    .pos-compact-menu__group:last-child .pos-compact-menu__group-items {
        right: 0;
        left: auto;
    }

    .pos-compact-menu__group.is-open .pos-compact-menu__group-items {
        overflow-y: auto;
        visibility: visible;
        pointer-events: auto;
        border-color: transparent;
        transition-delay: 0s;
    }

    .pos-compact-menu__group-toggle {
        gap: 6px;
    }

    .pos-compact-menu__group-toggle::after {
        content: '▾';
        font-size: 11px;
        opacity: 0.8;
    }

    .pos-compact-menu__group.is-open .pos-compact-menu__group-toggle::after {
        content: '▴';
    }

    .pos-compact-menu__group-toggle::after {
        transition: transform 0.25s ease;
    }

    .pos-compact-menu__group.is-open .pos-compact-menu__group-toggle {
        box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.16);
    }

    .pos-compact-menu__btn--child {
        background: transparent;
        border-color: transparent;
        color: #334155;
        font-size: 13.5px;
        line-height: 1.25;
        padding: 8px 10px;
        box-shadow: none;
        width: 100%;
        justify-content: flex-start;
        opacity: 0;
        filter: blur(2px);
        transform: translate3d(0, -12px, 0) scale(0.96);
        transform-origin: top left;
        transition: opacity 0.2s ease,
            filter 0.24s ease,
            transform 0.32s cubic-bezier(0.22, 1, 0.36, 1),
            background-color 0.16s ease,
            border-color 0.16s ease,
            box-shadow 0.16s ease;
        transition-delay:
            calc(var(--pos-menu-item-index, 0) * 35ms),
            calc(var(--pos-menu-item-index, 0) * 35ms),
            calc(var(--pos-menu-item-index, 0) * 35ms),
            0s,
            0s,
            0s;
        will-change: opacity, filter, transform;
    }

    /* ── MEGA DROPDOWN (Báo cáo / Quỹ - Ngân hàng) ─────────────────────────
       Học theo mega-menu HTsoft: PANEL TRẮNG có đổ bóng, mỗi tiểu mục là 1 CỘT
       đều nhau, header cột là một KHỐI MÀU riêng cho dễ phân biệt, item phẳng.
       Neo mép PHẢI (right:0) để bảng rộng mọc sang trái, không tràn màn hình. */
    .pos-compact-menu__group-items--mega {
        right: 0;
        left: auto;
        /* box-sizing chắc chắn để công thức width bên dưới khớp tuyệt đối (padding+border
           nằm TRONG width) — nếu để content-box thì panel rộng dôi ra ~42px và tràn trái */
        box-sizing: border-box;
        /* Nới khe hở với thanh menu cho đỡ "sát đầu" */
        top: calc(100% + 12px);
        flex-direction: row;
        flex-wrap: wrap;
        align-items: stretch;
        /* Bề rộng = SỐ CỘT × 200px cột + khe 18px + padding — tính thẳng, không để
           trình duyệt tự đo (width:max-content phình theo nhãn dài => tràn mép trái).
           --mega-cols do PHP gắn theo số tiểu mục thật của từng nhóm. */
        width: calc(var(--mega-cols, 4) * 190px + (var(--mega-cols, 4) - 1) * 18px + 44px);
        max-width: 94vw;
        gap: 0 18px;
        padding: 18px 20px;
        background: #ffffff;
        border: 1px solid #e5e7eb;
        border-radius: 14px;
        box-shadow: 0 24px 48px -16px rgba(15, 23, 42, 0.28),
            0 6px 16px -8px rgba(15, 23, 42, 0.14);
    }
    .pos-compact-menu__col {
        display: flex;
        flex-direction: column;
        align-items: stretch;
        gap: 3px;
        /* Cột CỨNG 200px (border-box: viền/đệm nằm trong 200) để tổng bề rộng panel
           đúng bằng công thức số-cột, không phình theo nhãn dài → không tràn mép trái */
        box-sizing: border-box;
        flex: 0 0 190px;
        width: 190px;
        min-width: 190px;
        max-width: 190px;
    }
    /* Cột không phải cột cuối có vạch ngăn mờ để "khối" tách bạch hơn.
       border-right nằm TRONG bề rộng 200px (border-box) nên không cộng thêm width. */
    .pos-compact-menu__group-items--mega > .pos-compact-menu__col:not(:last-child) {
        border-right: 1px solid #f1f5f9;
        padding-right: 16px;
    }

    /* Header của mỗi cột = một khối màu (nền nhạt + chữ đậm cùng tông) */
    .pos-compact-menu__subhead {
        display: flex;
        align-items: center;
        font-size: 11.5px;
        font-weight: 800;
        letter-spacing: 0.045em;
        text-transform: uppercase;
        padding: 7px 11px;
        margin-bottom: 8px;
        border-radius: 8px;
        color: #334155;
        background: #f1f5f9;
    }
    .pos-compact-menu__subhead + .pos-compact-menu__btn--child {
        margin-top: 0;
    }
    /* Bảng màu luân phiên theo THỨ TỰ CỘT — khối nào ra khối nấy */
    .pos-compact-menu__group-items--mega > .pos-compact-menu__col:nth-child(4n+1) .pos-compact-menu__subhead {
        background: #eff6ff; color: #1d4ed8;
    }
    .pos-compact-menu__group-items--mega > .pos-compact-menu__col:nth-child(4n+2) .pos-compact-menu__subhead {
        background: #ecfdf5; color: #047857;
    }
    .pos-compact-menu__group-items--mega > .pos-compact-menu__col:nth-child(4n+3) .pos-compact-menu__subhead {
        background: #fff7ed; color: #c2410c;
    }
    .pos-compact-menu__group-items--mega > .pos-compact-menu__col:nth-child(4n+4) .pos-compact-menu__subhead {
        background: #f5f3ff; color: #7c3aed;
    }

    /* Item trong mega: phẳng, không viền/bóng như menu thường — cho gọn, dễ đọc */
    .pos-compact-menu__group-items--mega .pos-compact-menu__btn--child {
        background: transparent;
        border-color: transparent;
        box-shadow: none;
        color: #334155;
        font-size: 13px;
        font-weight: 500;
        padding: 7px 10px;
        border-radius: 8px;
        white-space: normal;
        text-align: left;
        line-height: 1.3;
        min-width: 0;
        overflow-wrap: anywhere;
    }
    .pos-compact-menu__group-items--mega .pos-compact-menu__btn--child:hover {
        background: #f1f5f9;
        border-color: transparent;
        box-shadow: none;
        color: #0f172a;
    }
    .pos-compact-menu__group-items--mega .pos-compact-menu__btn--child .pos-compact-menu__icon {
        color: #94a3b8;
    }

    .pos-compact-menu__group.is-open .pos-compact-menu__btn--child {
        opacity: 1;
        filter: blur(0);
        transform: translate3d(0, 0, 0) scale(1);
        /* Mở là hiện NGAY — bỏ so le từng mục (trước đây mục cuối phải chờ ~0.6s) */
        transition-delay: 0s;
    }

    .pos-compact-menu__btn--child:hover,
    .pos-compact-menu__btn--child:focus-visible {
        background: #f1f5f9;
        border-color: transparent;
        color: #0f172a;
    }
    /* Icon mục con: xám nhạt cho gọn (đồng bộ mọi dropdown) */
    .pos-compact-menu__btn--child .pos-compact-menu__icon {
        color: #94a3b8;
    }

    /* Header màu theo TỪNG MENU cho dropdown 1 cột (Tổng quan/Kho & Phiếu/Thiết lập).
       Nhóm mega (Báo cáo/Quỹ) tự tô theo cột nên không nằm ở đây. */
    [data-compact-menu-group="overview"] > .pos-compact-menu__group-items > .pos-compact-menu__subhead {
        background: #eff6ff;
        color: #1d4ed8;
    }
    [data-compact-menu-group="warehouse"] > .pos-compact-menu__group-items > .pos-compact-menu__subhead {
        background: #ecfdf5;
        color: #047857;
    }
    [data-compact-menu-group="settings"] > .pos-compact-menu__group-items > .pos-compact-menu__subhead {
        background: #fef2f2;
        color: #b91c1c;
    }

    /* ── MỤC MENU MỚI ────────────────────────────────────────────────────
       Chỉ nhấp nháy NỀN và VIỀN: opacity/transform đang do transition của
       hiệu ứng xổ menu điều khiển, đụng vào là mục con hiện ra giật cục.
       Nhóm cha đeo một chấm cam để biết bên trong có thứ cần vào xem. */
    .pos-compact-menu__btn--child.is-highlight {
        color: #92400e;
        animation: pos-compact-highlight 2.2s ease-in-out infinite;
    }

    @keyframes pos-compact-highlight {

        0%,
        100% {
            background-color: #fffbeb;
            border-color: #fcd34d;
        }

        50% {
            background-color: #fde68a;
            border-color: #f59e0b;
        }
    }

    .pos-compact-menu__group-toggle.has-highlight {
        position: relative;
    }

    .pos-compact-menu__group-toggle.has-highlight::before {
        content: '';
        position: absolute;
        top: 5px;
        right: 6px;
        width: 8px;
        height: 8px;
        border-radius: 999px;
        background: #f59e0b;
        box-shadow: 0 0 0 2px #fff;
        animation: pos-compact-dot 1.6s ease-in-out infinite;
    }

    @keyframes pos-compact-dot {

        0%,
        100% {
            opacity: 1;
            transform: scale(1);
        }

        50% {
            opacity: 0.45;
            transform: scale(0.75);
        }
    }

    @media (prefers-reduced-motion: reduce) {

        .pos-compact-menu__btn--child.is-highlight,
        .pos-compact-menu__group-toggle.has-highlight::before {
            animation: none;
        }

        .pos-compact-menu__btn--child.is-highlight {
            background-color: #fffbeb;
            border-color: #fcd34d;
        }
    }

    /*
     * TẤT CẢ 7 Ô THÔNG TIN PHIẾU VÀO CHUNG MỘT HÀNG: Lý do xuất, Tìm sản phẩm
     * (khối .pos-compact-toolbar, 2 ô) rồi Số phiếu xuất/Ngày xuất/Ca làm
     * việc/Hình thức TT/Nguồn bán (khối .pos-compact-meta-grid, 5 ô) — bọc cả
     * hai khối trong MỘT hàng flex thay vì để mỗi khối một hàng riêng.
     *
     * Dùng flex-wrap thay vì grid: màn hẹp (điện thoại/khối gập) tự động rớt
     * xuống dòng khi không đủ min-width, không cần override riêng.
     */
    .pos-compact-toolbar-row {
        display: flex;
        flex-wrap: wrap;
        gap: 10px;
        align-items: start;
        min-width: 0;
    }

    .pos-compact-toolbar-row > .pos-compact-toolbar {
        flex: 1 1 460px;
        min-width: 0;
    }

    .pos-compact-toolbar-row > .pos-compact-meta-grid,
    .pos-compact-toolbar-row > .pos-m-fold {
        flex: 2 1 660px;
        min-width: 0;
    }

    .pos-compact-toolbar {
        display: grid;
        /*
         * Lý do xuất: đa số chỉ cần liếc MÃ (XBA, XKK…), phần nhãn dài phía
         * sau bị cắt bớt (text-overflow) là chấp nhận được — nên để hẹp vừa
         * đủ, nhường phần rộng còn lại cho ô tìm sản phẩm (gõ/quét thường
         * xuyên hơn nhiều).
         */
        grid-template-columns: minmax(96px, 0.55fr) minmax(260px, 1.6fr);
        gap: 10px;
        align-items: start;
        overflow: visible;
        min-width: 0;
    }

    /*
     * Ô LÝ DO XUẤT — nút + danh sách riêng, không phải <select>.
     *
     * Đóng: chỉ hiện MÃ, cắt bằng ellipsis nếu vẫn dư (phòng khi cấu hình
     * thêm mã dài hơn). Mở: mỗi dòng hiện đủ MÃ + TÊN, không cắt — đúng như
     * phần mềm cũ, và khác hẳn lúc đóng (lý do không dùng <select> thường).
     */
    .pos-export-reason {
        position: relative;
        min-width: 0;
    }

    .pos-export-reason__trigger {
        display: block;
        width: 100%;
        text-align: left;
        cursor: pointer;
        background: #fff;
        text-overflow: ellipsis;
        white-space: nowrap;
        overflow: hidden;
    }

    .pos-export-reason__list {
        position: absolute;
        top: calc(100% + 4px);
        left: 0;
        z-index: 50;
        min-width: 320px;
        max-width: min(480px, 90vw);
        max-height: 320px;
        overflow-y: auto;
        background: #fff;
        border: 1px solid var(--pos-c-border);
        border-radius: 10px;
        box-shadow: 0 12px 28px rgba(15, 23, 42, 0.16);
        padding: 4px;
    }

    .pos-export-reason__item {
        display: flex;
        align-items: baseline;
        gap: 8px;
        width: 100%;
        text-align: left;
        padding: 6px 8px;
        border-radius: 6px;
        background: transparent;
        border: none;
        cursor: pointer;
        font-size: 12.5px;
        line-height: 1.35;
        color: var(--pos-c-text);
    }

    .pos-export-reason__item:hover,
    .pos-export-reason__item.is-highlighted {
        background: #eef4ff;
    }

    .pos-export-reason__item-code {
        font-weight: 700;
        flex-shrink: 0;
        min-width: 58px;
    }

    .pos-export-reason__item-label {
        color: var(--pos-c-text-muted);
        white-space: normal;
    }

    .pos-compact-field {
        margin-bottom: 3px
    }

    .pos-compact-field--search {
        position: relative;
        overflow: visible;
        z-index: 25;
    }

    /*
     * Nhãn VÀ nội dung của thanh thông tin phiếu đều để đậm.
     *
     * Đây là những thứ kế toán đối chiếu khi có sai lệch: số phiếu, ngày xuất,
     * ca làm, hình thức thanh toán. Trước đây nhãn để màu nhạt (--pos-c-text-muted)
     * cỡ 11px, đọc như chú thích phụ — nhìn lướt qua rất dễ bỏ sót.
     */
    .pos-compact-field__label {
        font-size: 11.5px;
        line-height: 1.2;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: var(--pos-c-text);
        margin-bottom: 5px;
    }

    .pos-compact-input,
    .pos-compact-textarea,
    .pos-compact-searchbox__input {
        width: 100%;
        border: 1px solid var(--pos-c-border);
        background: var(--pos-c-card);
        color: var(--pos-c-text);
        border-radius: 10px;
        font-size: 15px;
        /* Nội dung cũng đậm theo nhãn — xem chú thích ở .pos-compact-field__label */
        font-weight: 700;
        line-height: 1.3;
        padding: 5px 12px;
        min-height: 38px;
        transition: border-color 0.16s ease, box-shadow 0.16s ease;
    }

    .pos-compact-input:focus,
    .pos-compact-textarea:focus,
    .pos-compact-searchbox__input:focus {
        border-color: var(--pos-c-primary);
        box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.18);
        outline: none;
    }

    /* Dropdown gốc của trình duyệt: ép cùng chiều cao với input thường */
    select.pos-compact-input {
        appearance: none;
        -webkit-appearance: none;
        padding-right: 32px;
        background-image: url("data:image/svg+xml;charset=utf-8,%3Csvg xmlns='http://www.w3.org/2000/svg' width='14' height='14' viewBox='0 0 24 24' fill='none' stroke='%235B6777' stroke-width='2.5' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M6 9l6 6 6-6'/%3E%3C/svg%3E");
        background-repeat: no-repeat;
        background-position: right 10px center;
        cursor: pointer;
    }

    /*
     * Ô chỉ đọc GIỮ nền xám (báo là không sửa được) nhưng KHÔNG làm nhạt chữ.
     *
     * Số phiếu xuất, ngày xuất, ca làm việc đều nằm ở đây — đúng ba thứ kế toán
     * đọc đầu tiên khi đối chiếu. Không sửa được không có nghĩa là ít quan trọng.
     */
    .pos-compact-input[readonly] {
        background: #EEF1F5;
        color: var(--pos-c-text);
    }

    .pos-compact-searchbox {
        position: relative;
        overflow: visible;
    }

    .pos-compact-search-dropdown {
        /* Mã hàng và Tên SP là 2 mốc nhận diện chính khi chọn hàng nên được
           chia phần lớn bề rộng. Mã dài (Q00120144Z, VTTB01008…) phải hiện đủ,
           cắt đuôi mã hàng là chọn nhầm hàng. Kéo giãn được như Excel. */
        --pos-search-col-stt: 46px;
        --pos-search-col-sku: 150px;
        --pos-search-col-name: 400px;
        --pos-search-col-unit: 92px;
        --pos-search-col-stock: 130px;
        --pos-search-col-price: 130px;
        --pos-search-col-note: 170px;
        --pos-search-table-width: calc(var(--pos-search-col-stt) + var(--pos-search-col-sku) + var(--pos-search-col-name) + var(--pos-search-col-unit) + var(--pos-search-col-stock) + var(--pos-search-col-price) + var(--pos-search-col-note));
        position: absolute;
        top: calc(100% + 6px);
        left: 0;
        width: var(--pos-search-table-width);
        min-width: var(--pos-search-table-width);
        max-width: calc(100vw - 24px);
        z-index: 80;
        max-height: 380px;
        overflow-x: hidden;
        overflow-y: auto;
        scrollbar-gutter: stable;
        padding-right: 8px;
        box-sizing: border-box;
        background: #fff;
        border: 1px solid var(--pos-compact-border-strong);
        border-radius: 6px;
        box-shadow: 0 18px 48px rgba(15, 23, 42, 0.18);
    }

    .pos-compact-search-dropdown__overlay {
        position: absolute;
        inset: 0;
        z-index: 3;
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        padding: 12px;
        background: rgba(255, 255, 255, 0.76);
        backdrop-filter: blur(1.5px);
        -webkit-backdrop-filter: blur(1.5px);
        color: #334155;
        font-size: 11px;
        font-weight: 700;
        pointer-events: auto;
    }

    .pos-compact-search-dropdown__overlay .spinner {
        width: 18px;
        height: 18px;
        border-width: 2px;
    }

    .pos-compact-table--search {
        width: var(--pos-search-table-width) !important;
        min-width: var(--pos-search-table-width) !important;
        max-width: var(--pos-search-table-width) !important;
        table-layout: fixed !important;
        font-size: 12.5px;
    }

    .pos-compact-table--search col.col-stt {
        width: var(--pos-search-col-stt) !important;
    }

    .pos-compact-table--search col.col-sku {
        width: var(--pos-search-col-sku) !important;
    }

    .pos-compact-table--search col.col-name {
        width: var(--pos-search-col-name) !important;
    }

    .pos-compact-table--search col.col-unit {
        width: var(--pos-search-col-unit) !important;
    }

    .pos-compact-table--search col.col-stock {
        width: var(--pos-search-col-stock) !important;
    }

    .pos-compact-table--search col.col-price {
        width: var(--pos-search-col-price) !important;
    }

    .pos-compact-table--search col.col-note {
        width: var(--pos-search-col-note) !important;
    }

    .pos-compact-table--search th,
    .pos-compact-table--search td {
        padding: 7px 8px;
    }

    /* Phần tồn lẻ theo ĐVT cơ bản (vd "(+1 hộp)") — cam nhạt cho dễ thấy */
    .pos-stock-remainder {
        color: #ea580c;
        font-weight: 600;
        font-size: 0.85em;
        white-space: nowrap;
    }

    .pos-compact-table--search th:nth-child(1),
    .pos-compact-table--search td:nth-child(1) {
        width: var(--pos-search-col-stt) !important;
        min-width: var(--pos-search-col-stt) !important;
        max-width: var(--pos-search-col-stt) !important;
    }

    .pos-compact-table--search th:nth-child(2),
    .pos-compact-table--search td:nth-child(2) {
        width: var(--pos-search-col-sku) !important;
        min-width: var(--pos-search-col-sku) !important;
        max-width: var(--pos-search-col-sku) !important;
    }

    .pos-compact-table--search th:nth-child(3),
    .pos-compact-table--search td:nth-child(3) {
        width: var(--pos-search-col-name) !important;
        min-width: var(--pos-search-col-name) !important;
        max-width: var(--pos-search-col-name) !important;
    }

    .pos-compact-table--search th:nth-child(4),
    .pos-compact-table--search td:nth-child(4) {
        width: var(--pos-search-col-unit) !important;
        min-width: var(--pos-search-col-unit) !important;
        max-width: var(--pos-search-col-unit) !important;
    }

    .pos-compact-table--search th:nth-child(5),
    .pos-compact-table--search td:nth-child(5) {
        width: var(--pos-search-col-stock) !important;
        min-width: var(--pos-search-col-stock) !important;
        max-width: var(--pos-search-col-stock) !important;
        white-space: nowrap;
    }

    .pos-compact-table--search th:nth-child(6),
    .pos-compact-table--search td:nth-child(6) {
        width: var(--pos-search-col-price) !important;
        min-width: var(--pos-search-col-price) !important;
        max-width: var(--pos-search-col-price) !important;
    }

    .pos-compact-table--search th:nth-child(7),
    .pos-compact-table--search td:nth-child(7) {
        width: var(--pos-search-col-note) !important;
        min-width: var(--pos-search-col-note) !important;
        max-width: var(--pos-search-col-note) !important;
        text-align: left;
    }

    /* Ghi chú: mã HTsoft cấm bán (MHTID=5) — chỉ dùng xuất điều chỉnh */
    .pos-compact-table--search td[data-search-key="note"] .pos-search-note--nosale {
        color: #b91c1c;
        font-weight: 600;
        font-size: 0.92em;
    }

    .pos-compact-table--search td:nth-child(3),
    .pos-compact-table--search th:nth-child(3) {
        text-align: left;
    }

    /* Mã hàng: chữ số đều cột, đậm vừa — đây là mốc đối chiếu chính */
    .pos-compact-table--search td[data-search-key="sku"] {
        text-align: left;
        font-weight: 600;
        font-variant-numeric: tabular-nums;
        letter-spacing: 0.01em;
    }

    .pos-compact-table--search td[data-search-key="name"] {
        font-weight: 500;
    }

    .pos-compact-table--search td[data-search-key="price"] {
        font-weight: 600;
        font-variant-numeric: tabular-nums;
    }

    /* Nền phải đặt trên <td>, KHÔNG phải <tr>: ô td có nền riêng (zebra,
       hover) và nó vẽ đè lên nền của tr, nên đặt ở tr thì dòng nào trúng
       zebra sẽ không sáng lên. */
    .pos-compact-table--search tbody tr.is-selected td {
        background-color: #FEF3C7 !important;
    }

    .pos-compact-table--search tbody tr.is-selected td:first-child {
        box-shadow: inset 3px 0 0 #F59E0B;
    }

    .pos-compact-table--search tbody tr.is-selected:hover td {
        background-color: #FDE68A !important;
    }

    /* Ô search: điểm bắt đầu của mọi giao dịch → cao nhất, viền rõ nhất */
    .pos-compact-searchbox__input {
        padding-right: 54px;
        font-size: 16px;
        font-weight: 600;
        border-color: #94A9C2;
        border-width: 2px;
        border-radius: 10px;
        margin-top: -1px;
        background: #fff;
    }

    .pos-compact-field--payment .pos-compact-input {
        border: 2px solid #F59E0B;
        background-color: #FFFBEB;
        color: #78350F;
        font-weight: 700;
        box-shadow: 0 2px 5px rgba(245, 158, 11, 0.14);
    }

    .pos-compact-field--payment .pos-compact-input:focus {
        border-color: #D97706;
        box-shadow: 0 0 0 4px rgba(245, 158, 11, 0.22);
    }

    .pos-compact-searchbox__input:focus {
        border-color: var(--pos-c-primary);
        box-shadow: 0 0 0 4px rgba(37, 99, 235, 0.22);
    }

    .pos-compact-searchbox__input::placeholder {
        font-weight: 500;
        color: #8C97A5;
    }

    .pos-compact-searchbox__icon {
        position: absolute;
        top: 50%;
        right: 7px;
        transform: translateY(-50%);
        width: 34px;
        height: 34px;
        border-radius: 8px;
        border: 1px solid var(--pos-c-border);
        background: #F5F8FC;
        color: var(--pos-c-primary);
        display: flex;
        align-items: center;
        justify-content: center;
        transition: background 0.14s ease, border-color 0.14s ease;
    }

    .pos-compact-searchbox__icon:hover {
        background: #E4EDFB;
        border-color: var(--pos-c-primary);
    }

    /* Chấm báo "đang đối chiếu tồn/giá ở nền".
       Cố ý chỉ là chấm nhỏ nhấp nháy, KHÔNG khoá nút: quầy đông quét chục món
       mà bắt chờ đồng bộ xong mới bấm được thì không bán được hàng. */
    .pos-sync-dot {
        width: 6px;
        height: 6px;
        border-radius: 50%;
        background: currentColor;
        opacity: .5;
        animation: posSyncDotPulse 1.1s ease-in-out infinite;
    }

    @keyframes posSyncDotPulse {

        0%,
        100% {
            opacity: .2;
        }

        50% {
            opacity: .85;
        }
    }

    /* Dòng vừa được đồng bộ nền tự sửa (đổi ĐVT / kẹp SL / đổi giá).
       Chỉ là dấu nhỏ + tooltip, không phải cảnh báo to — nhân viên liếc là
       biết dòng nào vừa đổi mà không bị gián đoạn thao tác. */
    .pos-line-synced {
        margin-left: 4px;
        color: #d97706;
        font-size: 11px;
        cursor: help;
        user-select: none;
    }

    .pos-line-blocked {
        margin-left: 4px;
        color: #dc2626;
        font-size: 11px;
        cursor: help;
        user-select: none;
    }

    /* Số đang bị hoá đơn khác giữ — cùng ĐVT với cột SL tồn.
       Cố ý để nhạt, không nền: chỉ là chú thích, không được cạnh tranh
       thị giác với con số tồn chính. */
    .pos-stock-held {
        margin-left: 4px;
        color: #94a3b8;
        font-size: 11px;
        font-weight: 500;
        cursor: help;
    }

    /* ── Dấu hiệu "dữ liệu chưa mới" ────────────────────────────────────
       Sản phẩm phải lên NGAY nên tồn/giá lấy từ bộ nhớ nạp sẵn rồi mới hỏi
       server. Ô chưa được cập nhật thì làm mờ + gạch chân chấm: nhân viên
       nhìn ra ngay đây là số tham khảo, còn số chốt là lúc thanh toán. */
    .pos-cell-stale {
        opacity: .55;
        text-decoration: underline dotted currentColor 1px;
        text-underline-offset: 3px;
    }

    /* ── Dải trạng thái tồn/giá ──────────────────────────────────────────
       Nằm TRONG khối ghim đáy chung với hàng nút (.pos-compact-search-foot),
       không tự ghim riêng — trước đây sticky riêng ở bottom:44px nên nó đè
       lên dòng cuối của bảng, chữ chồng chữ. */
    .pos-search-freshness {
        display: flex;
        align-items: center;
        padding: 5px 12px;
        font-size: 12px;
        font-weight: 600;
        border-top: 1px solid rgba(15, 23, 42, .06);
        transition: background .25s ease, color .25s ease;
    }

    /* Khối đáy: dải trạng thái + hàng nút, ghim cùng nhau */
    .pos-compact-search-foot {
        position: sticky;
        bottom: 0;
        z-index: 5;
        background: #fff;
    }

    .pos-compact-search-foot .pos-compact-search-actions {
        position: static;
    }

    .pos-search-freshness__line {
        display: inline-flex;
        align-items: center;
        gap: 7px;
    }

    .pos-search-freshness em {
        font-style: normal;
        font-weight: 500;
        opacity: .75;
    }

    .pos-search-freshness em::before {
        content: "· ";
    }

    /* Đang hỏi server: xanh dương, có vòng xoay */
    .pos-search-freshness.is-syncing {
        background: linear-gradient(90deg, #eff6ff, #f8fbff);
        color: #1d4ed8;
    }

    .pos-search-freshness__spinner {
        width: 12px;
        height: 12px;
        border: 2px solid rgba(29, 78, 216, .25);
        border-top-color: #1d4ed8;
        border-radius: 50%;
        animation: posFreshSpin .7s linear infinite;
    }

    @keyframes posFreshSpin {
        to {
            transform: rotate(360deg);
        }
    }

    /* Đã cập nhật: xanh lá, dấu tích, tự mờ bớt cho đỡ chiếm mắt */
    .pos-search-freshness.is-fresh {
        background: #f0fdf4;
        color: #15803d;
    }

    .pos-search-freshness__tick {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 14px;
        height: 14px;
        border-radius: 50%;
        background: #16a34a;
        color: #fff;
        font-size: 9px;
        font-weight: 700;
        animation: posFreshPop .3s ease;
    }

    @keyframes posFreshPop {
        from {
            transform: scale(.4);
            opacity: 0;
        }

        to {
            transform: scale(1);
            opacity: 1;
        }
    }

    .pos-compact-search-actions {
        /* Ghim đáy vùng cuộn của dropdown, nếu không hàng nút sẽ cuộn theo
           bảng và bị cắt mất khi danh sách dài. */
        position: sticky;
        bottom: 0;
        z-index: 5;
        display: flex;
        align-items: center;
        justify-content: flex-end;
        flex-wrap: wrap;
        gap: 8px;
        padding: 10px;
        border-top: 1px solid var(--pos-compact-border-soft);
        background: linear-gradient(180deg, #f9fafb 0%, #f3f4f6 100%);
        box-shadow: 0 -6px 12px -6px rgba(15, 23, 42, 0.22);
    }

    .pos-compact-search-action-btn {
        flex: 0 0 auto;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 6px;
        padding: 8px 12px;
        font-size: 11px;
        font-weight: 600;
        border-radius: 6px;
        border: 1px solid;
        transition: all 0.16s ease;
        cursor: pointer;
        white-space: nowrap;
    }

    .pos-compact-search-action-btn svg {
        width: 14px;
        height: 14px;
        flex-shrink: 0;
    }

    .pos-compact-search-action-btn--primary {
        background: linear-gradient(180deg, #3b82f6 0%, #2563eb 100%);
        border-color: #1d4ed8;
        color: #fff;
    }

    .pos-compact-search-action-btn--primary:hover {
        background: linear-gradient(180deg, #2563eb 0%, #1d4ed8 100%);
        box-shadow: 0 0 0 2px rgba(59, 130, 246, 0.2);
    }

    .pos-compact-search-action-btn--success {
        background: linear-gradient(180deg, #10b981 0%, #059669 100%);
        border-color: #047857;
        color: #fff;
    }

    .pos-compact-search-action-btn--success:hover {
        background: linear-gradient(180deg, #059669 0%, #047857 100%);
        box-shadow: 0 0 0 2px rgba(16, 185, 129, 0.2);
    }

    .pos-compact-search-action-btn--danger {
        background: linear-gradient(180deg, #ef4444 0%, #dc2626 100%);
        border-color: #b91c1c;
        color: #fff;
    }

    .pos-compact-search-action-btn--danger:hover {
        background: linear-gradient(180deg, #dc2626 0%, #b91c1c 100%);
        box-shadow: 0 0 0 2px rgba(239, 68, 68, 0.2);
    }

    .pos-compact-meta-grid {
        display: grid;
        /*
         * Số phiếu xuất/Ngày xuất rộng hơn (mã phiếu + ngày giờ dài, đỡ bị
         * bó chữ) — Ca làm việc vẫn hẹp ("Sáng"/"Chiều" ngắn) — Hình thức
         * TT/Nguồn bán gọn lại (chọn 1 lần, không cần rộng như đọc chữ dài).
         */
        grid-template-columns: minmax(150px, 1.3fr) minmax(160px, 1.3fr) minmax(64px, 0.5fr) minmax(100px, 0.7fr) minmax(100px, 0.7fr);
        gap: 8px;
        min-width: 0;
    }

    /* 3 con: thanh tab / vùng bảng cuộn / dòng Tổng hợp.
       Khai báo đủ 3 hàng, chỉ hàng giữa co giãn và cuộn. */
    .pos-compact-panel--table {
        display: grid;
        grid-template-rows: auto minmax(0, 1fr) auto;
        min-height: 0;
        overflow: hidden;
    }

    /* ── Chế độ toàn cảnh ──
       Thu gọn phần đầu, chỉ chừa ô tìm hàng + giỏ hàng; luôn giữ nguyên
       footer để vẫn thao tác khách hàng, ghi chú và thanh toán được. */
    .pos-compact-focus-btn {
        position: relative;
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 8px 12px;
        /* Nền xanh nhạt + viền xanh: tách hẳn khỏi nút Xóa giỏ nền trắng
           bên cạnh, để mắt bắt được ngay cả khi không nhìn thẳng. */
        border: 1px solid #9CC0F5;
        border-radius: 10px;
        background: #EAF1FE;
        color: var(--pos-c-primary-dark);
        font-size: 12px;
        font-weight: 700;
        line-height: 1;
        white-space: nowrap;
        cursor: pointer;
        transition: background 0.14s ease, border-color 0.14s ease, color 0.14s ease;
    }

    /* ── Vòng sáng thu hút ──
       Nhịp 2.4s và chỉ nở quầng sáng, KHÔNG nhúc nhích nút. Nút Khuyến mãi
       dùng nhịp 1s kèm dịch chuyển vì đó là cảnh báo nhất thời; nút này bật
       suốt ca nên chuyển động nhanh sẽ gây mỏi mắt và làm khó bấm trúng. */
    .pos-compact-focus-btn::before {
        content: "";
        position: absolute;
        inset: -2px;
        border-radius: 12px;
        pointer-events: none;
        animation: posCompactFocusRing 2.4s ease-out infinite;
    }

    /* Đã vào toàn cảnh thì thôi mời gọi nữa */
    .pos-compact-focus-btn.is-on::before {
        display: none;
    }

    @keyframes posCompactFocusRing {
        0% {
            box-shadow: 0 0 0 0 rgba(37, 99, 235, 0.45);
        }

        70% {
            box-shadow: 0 0 0 9px rgba(37, 99, 235, 0);
        }

        100% {
            box-shadow: 0 0 0 0 rgba(37, 99, 235, 0);
        }
    }

    /* Máy bật giảm chuyển động: giữ quầng tĩnh, vẫn nổi bật mà không nhấp nháy */
    @media (prefers-reduced-motion: reduce) {
        .pos-compact-focus-btn::before {
            animation: none;
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.22);
        }
    }

    .pos-compact-focus-btn svg {
        width: 15px;
        height: 15px;
        flex: 0 0 15px;
    }

    /* Giải thích vì sao nút đang sáng — bỏ nhãn này khi các chị đã quen */
    .pos-compact-focus-btn__tag {
        padding: 2px 5px;
        border-radius: 999px;
        background: var(--pos-c-primary);
        color: #fff;
        font-size: 9.5px;
        font-weight: 700;
        letter-spacing: 0.04em;
        text-transform: uppercase;
        line-height: 1.1;
    }

    .pos-compact-focus-btn:hover {
        background: #DBE7FB;
        border-color: var(--pos-c-primary);
    }

    .pos-compact-focus-btn.is-on {
        background: var(--pos-c-primary);
        border-color: var(--pos-c-primary);
        color: #fff;
    }

    .pos-compact-focus-btn.is-on:hover {
        background: var(--pos-c-primary-dark);
        border-color: var(--pos-c-primary-dark);
    }

    .pos-compact-shell.is-focus-mode .pos-compact-brand,
    .pos-compact-shell.is-focus-mode .pos-compact-menu,
    .pos-compact-shell.is-focus-mode .pos-compact-meta-grid,
    .pos-compact-shell.is-focus-mode .pos-compact-field--export-reason {
        display: none;
    }

    /* Header còn mỗi ô tìm hàng: cho nó chiếm hết bề ngang */
    .pos-compact-shell.is-focus-mode .pos-compact-panel--header {
        grid-template-columns: minmax(0, 1fr);
        padding: 8px 14px;
    }

    .pos-compact-shell.is-focus-mode .pos-compact-toolbar {
        grid-template-columns: minmax(0, 1fr);
    }

    .pos-compact-tabs {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        padding: 8px 10px 0;
    }

    .pos-compact-tabs__list {
        display: flex;
        gap: 6px;
        overflow-x: auto;
        padding-bottom: 6px;
    }

    /*
     * Trước đây KHÔNG có rule nào ở đây cho bản desktop — 2 nút "Toàn cảnh"/
     * "Xóa giỏ" trông tạm ổn nhờ khoảng trắng ngẫu nhiên giữa thẻ HTML, thêm
     * nút "Thêm quà chờ kế toán duyệt" thì lộ khoảng cách không đều. Khai rõ
     * flex + gap để 3 nút cách đều nhau, tự xuống dòng khi hẹp thay vì tràn.
     */
    .pos-compact-tabs__actions {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 8px;
    }

    .pos-compact-tab {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        border-radius: 9px;
        border: 1px solid var(--pos-c-border);
        background: var(--pos-c-card);
        color: var(--pos-c-text);
        font-size: 13.5px;
        font-weight: 600;
        padding: 5px 10px;
        white-space: nowrap;
    }

    .pos-compact-tab.is-active {
        background: var(--pos-c-primary);
        border-color: var(--pos-c-primary);
        color: #fff;
        box-shadow: 0 2px 6px rgba(37, 99, 235, 0.25);
    }

    .pos-compact-tab--add {
        min-width: 34px;
        justify-content: center;
    }

    .pos-compact-tab__count,
    .pos-compact-tab__close {
        font-size: 26px;
        line-height: 1;
        opacity: 0.85;
    }

    .pos-compact-table-wrap {
        /* Đây chính là vùng cuộn dọc của giỏ hàng */
        overflow: auto;
        padding: 6px 10px 0;
        min-height: 0;
    }

    .pos-compact-panel--table>.pos-compact-table-wrap {
        display: block;
    }

    .pos-compact-table {
        width: 100%;
        border-collapse: collapse;
        table-layout: fixed;
        font-size: 15px;
    }

    .pos-compact-table th,
    .pos-compact-table td {
        position: relative;
        /* Viền nhẹ: lưới vẫn đọc được nhưng không cắt vụn mặt bảng.
           Padding dọc 5px (giảm ~17%) để lọt thêm dòng; padding ngang giữ
           10px vì đó là khoảng thở giữa các cột số. */
        border: 1px solid #E5E7EB;
        padding: 3px 10px;
        text-align: right;
        color: var(--pos-c-text);
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    /* Zebra rất nhẹ: đủ để mắt dò ngang đúng dòng, không gây nhiễu.
       Dùng nth-of-type chứ không phải nth-child: Alpine để lại thẻ
       <template x-for> ngay trong tbody, nth-child tính cả nó nên parity
       bị lệch một dòng. nth-of-type chỉ đếm <tr>. */
    .pos-compact-table tbody tr:nth-of-type(even) td {
        background: #FAFBFC;
    }

    /* Thành tiền là số cần đọc trong <0.5s → to và đậm nhất dòng */
    .pos-compact-table td[data-cell-key="total"] {
        font-weight: 700;
        font-size: 16px;
    }

    .pos-compact-table td[data-cell-key="price"] {
        font-weight: 600;
    }

    /* Ghi chú vẫn là cột cuối và có thể bị cắt chữ, nhưng không được phép
       khóa min-width vì chính nó là cột biến mất đầu tiên khi panel hẹp. */
    .pos-compact-table th[data-column-key="note"],
    .pos-compact-table td[data-cell-key="note"] {
        text-align: left;
    }

    .pos-compact-table td[data-cell-key="name"] {
        text-align: left;
        font-weight: 600;
    }

    .pos-compact-table td[data-cell-key="sku"] {
        font-weight: 500;
        color: #5B6777;
    }

    /* Hover rõ + thanh chỉ dòng bên trái: biết chắc đang thao tác dòng nào */
    .pos-compact-table tbody tr:not(.pos-compact-table__empty-row):hover td {
        background: #E8F1FE;
    }

    .pos-compact-table tbody tr:not(.pos-compact-table__empty-row):hover td:first-child {
        box-shadow: inset 3px 0 0 var(--pos-c-primary);
    }

    /* Ngôn ngữ màu dùng chung với modal khuyến mãi:
       XANH LÁ = hàng tặng 0đ · CAM = dòng đang được giảm tiền.
       Thu ngân nhìn màu dòng là biết loại ưu đãi, không phải đọc ghi chú. */
    .pos-compact-table tbody tr.is-promo-gift td {
        background: #ECFDF3;
    }

    .pos-compact-table tbody tr.is-promo-gift:hover td {
        background: #DCF7E6;
    }

    .pos-compact-table tbody tr.is-promo-gift td:first-child {
        box-shadow: inset 3px 0 0 #34A853;
    }

    .pos-compact-table tbody tr.is-promo-discount td {
        background: #FFF7ED;
    }

    .pos-compact-table tbody tr.is-promo-discount:hover td {
        background: #FFEDD5;
    }

    .pos-compact-table tbody tr.is-promo-discount td:first-child {
        box-shadow: inset 3px 0 0 #F59E0B;
    }

    /* Nhãn cạnh tên hàng — thay cho icon quà ở đầu dòng, đọc là hiểu ngay */
    .pos-cart-tag {
        display: inline-flex;
        align-items: center;
        margin-right: 6px;
        padding: 1px 7px;
        border-radius: 999px;
        border: 1px solid transparent;
        font-size: 11px;
        font-weight: 800;
        letter-spacing: 0.02em;
        vertical-align: 1px;
        white-space: nowrap;
    }

    .pos-cart-tag--gift {
        border-color: #A7E0BE;
        background: #D8F5E4;
        color: #106B3C;
    }

    .pos-cart-tag--sale {
        border-color: #F6CE95;
        background: #FFEBD2;
        color: #A2500A;
    }

    .pos-compact-table td[data-cell-key="price"] .pos-cart-free {
        font-weight: 800;
        color: #106B3C;
    }

    /* Dòng chưa khai thuế suất: chặn ra đơn, nên phải thấy từ xa */
    .pos-cart-tax-missing {
        display: inline-flex;
        align-items: center;
        padding: 1px 7px;
        border-radius: 999px;
        border: 1px solid #F0B3B3;
        background: #FDECEC;
        color: #9B1C1C;
        font-size: 11px;
        font-weight: 800;
        white-space: nowrap;
    }

    .pos-compact-table tbody tr.is-tax-missing td {
        background: #FEF2F2;
    }

    .pos-compact-table tbody tr.is-tax-missing:hover td {
        background: #FDE3E3;
    }

    .pos-compact-table tbody tr.is-tax-missing td:first-child {
        box-shadow: inset 3px 0 0 #DC2626;
    }

    .pos-compact-table tbody tr.pos-compact-cart-flash td {
        animation: pos-compact-cart-flash-anim 1.15s ease-out;
    }

    /* Header nền sáng: bảng là nội dung chính, header chỉ để định vị cột */
    .pos-compact-table thead th {
        position: sticky;
        top: 0;
        z-index: 2;
        background: #F7F9FC;
        color: #000;
        font-size: 13px;
        font-weight: 600;
        letter-spacing: 0.01em;
        text-align: center;
        border-bottom: 2px solid #D9E0E9;
        padding-top: 8px;
        padding-bottom: 8px;
    }

    /* ═════════════════════════════════════════════════════════════════════
       DẢI GỢI Ý "TOÀN QUỐC" trong ô tìm khách
       ═════════════════════════════════════════════════════════════════════

       Màn tra cứu đầy đủ KHÔNG dựng ở đây nữa — nó là trang tiện ích
       templates/front/pos-customer-lookup.php, mở trong iframe như trang Đơn
       hàng. Nhờ vậy chỉ còn một bản để nuôi, và trang đó dùng được nguyên
       smart-grid của body.pos-ui-v2 thay vì phải chép lại phần nhìn.

       Còn lại ở đây đúng một dải: nói cho nhân viên biết khách này có ở nơi
       khác, và mở màn kia ra.
       ═════════════════════════════════════════════════════════════════════ */

    /* ═════════════════════════════════════════════════════════════════════
       Ô TRA MÃ SỐ THUẾ

       Khai class riêng thay vì ghép class Tailwind: bộ Tailwind của POS là bản
       build TĨNH, mà `border-sky-300`, `hover:bg-sky-700`, `disabled:bg-slate-300`
       đều KHÔNG có trong đó — ghép vào thì trên màn hình không có tác dụng gì.
       ═════════════════════════════════════════════════════════════════════ */

    .tax-lookup__input {
        border: 1px solid #BAE6FD;
    }

    .tax-lookup__input:focus {
        border-color: #0EA5E9;
        outline: 0;
        box-shadow: 0 0 0 1px #0EA5E9;
    }

    .tax-lookup__input.is-invalid {
        border-color: #F87171;
    }

    /* ─────────────────────────────────────────────────────────────────────
       Ô LẤY THEO MÃ SỐ THUẾ — ĐÃ KHOÁ

       Phải NHÌN LÀ BIẾT không gõ được, nếu không nhân viên bấm vào rồi gõ,
       không thấy chữ hiện ra, tưởng máy treo. Nền xám + con trỏ "không cho
       phép" nói điều đó ngay trước khi họ chạm bàn phím.
       ───────────────────────────────────────────────────────────────────── */

    /*
     * `body.pos-theme-mobile-v2` phải có mặt ở vế thứ hai, không phải viết cho
     * đẹp: luồng màn chạm khai `.pos-mobile-v2 input { color: var(--m-text) }`
     * — độ ưu tiên (0,1,1), thắng `.tax-locked__input` (0,1,0) — và css.php nạp
     * SAU khối này. Không có vế đó thì trên điện thoại chữ trong ô khoá vẫn đen
     * như ô thường, mất một nửa tín hiệu "đang khoá".
     */
    .tax-locked__input,
    body.pos-theme-mobile-v2 .tax-locked__input {
        background: #F1F5F9;
        color: #334155;
        cursor: not-allowed;
    }

    /*
     * Nhãn có đeo chip ("* BẮT BUỘC khi có mã số thuế", "🔒 theo mã số thuế").
     * Khổ 320-390px thì tên ô + chip dài hơn một dòng; không cho xuống dòng là
     * chip bị đẩy tràn ra ngoài khung, mà khung cha có overflow-hidden nên nó
     * bị CẮT — nhân viên không bao giờ thấy chữ "BẮT BUỘC".
     */
    .tax-field__label {
        flex-wrap: wrap;
    }

    .tax-locked__input:focus {
        border-color: #94A3B8;
        outline: 0;
        box-shadow: none;
    }

    .tax-locked__tag {
        border: 1px solid #E2E8F0;
        border-radius: 4px;
        background: #F8FAFC;
        padding: 1px 6px;
        color: #475569;
        font-size: 11px;
        font-weight: 600;
        white-space: nowrap;
    }

    .tax-lookup__btn {
        flex-shrink: 0;
        border: 0;
        border-radius: 8px;
        background: #0284C7;
        padding: 6px 12px;
        color: #fff;
        font-size: 12px;
        font-weight: 600;
        white-space: nowrap;
        cursor: pointer;
    }

    .tax-lookup__btn:hover {
        background: #0369A1;
    }

    .tax-lookup__btn:disabled {
        background: #CBD5E1;
        cursor: not-allowed;
    }

    .pos-gc-hint {
        border-top: 1px solid #E5E7EB;
        background: #F8FAFC;
        padding: 10px 12px;
        text-align: left;
    }

    /* Shop mình KHÔNG có khách này → đây là lúc sắp tạo hồ sơ trùng, phải nổi lên */
    .pos-gc-hint--alone {
        background: #FFFBEB;
        border-top-color: #FDE68A;
    }

    .pos-gc-hint__label {
        display: inline-flex;
        align-items: center;
        gap: 4px;
        margin-bottom: 4px;
        color: #1D4ED8;
        font-size: 11px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.04em;
    }

    .pos-gc-hint--alone .pos-gc-hint__label {
        color: #B45309;
    }

    /* Tên khách là thứ mắt phải bắt được trước tiên */
    .pos-gc-hint__name {
        font-size: 15px;
        font-weight: 700;
        color: #111827;
        line-height: 1.3;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .pos-gc-hint__meta {
        margin-top: 2px;
        font-size: 12px;
        color: #5B6777;
    }

    .pos-gc-hint__meta b {
        color: #111827;
    }

    .pos-gc-hint__btn {
        display: block;
        width: 100%;
        margin-top: 8px;
        border: 0;
        border-radius: 8px;
        background: var(--pos-c-primary, #2563EB);
        padding: 9px 12px;
        color: #fff;
        font-size: 13px;
        font-weight: 700;
        cursor: pointer;
    }

    .pos-gc-hint__btn:hover {
        filter: brightness(0.94);
    }

    .pos-gc-hint--alone .pos-gc-hint__btn {
        background: #F59E0B;
    }

    .pos-compact-table-footer-wrap {
        flex-shrink: 0;
        overflow: hidden;
        padding: 0 10px 10px;
    }

    .pos-compact-table--footer {
        width: 100%;
        min-width: 0;
    }

    .pos-compact-table--footer td {
        background: #FFFBEB;
        font-weight: 700;
        font-size: 15px;
        border-top: 2px solid #EBD8A3;
    }

    .pos-compact-footer-summary {
        white-space: nowrap;
    }

    /* Tổng chiết khấu ở hàng Tổng hợp: cùng màu đỏ với ý nghĩa "trừ đi",
       nhạt hơn Thành tiền để không tranh chấp thị giác với con số chốt. */
    .pos-compact-footer-discount {
        font-weight: 700;
        color: #B42318;
    }

    .pos-compact-footer-sep {
        margin: 0 6px;
        color: #b45309;
    }

    .pos-compact-table__empty {
        text-align: center !important;
        color: #111827;
        padding: 22px 10px !important;
    }

    .pos-compact-row-remove {
        width: 18px;
        height: 18px;
        border: 1px solid #f0b7b7;
        border-radius: 999px;
        background: #fff;
        color: #b42318;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 18px;
        line-height: 1;
        flex-shrink: 0;
    }

    .pos-compact-qty-cell {
        padding: 0 !important;
    }

    /* Stepper số lượng: 3 vùng bấm bằng nhau, mỗi bên 34px ≥ ngưỡng chạm an toàn */
    .pos-compact-qty-control {
        display: grid;
        grid-template-columns: 20px minmax(0, 1fr) 20px;
        align-items: stretch;
        /* Lấp đầy ô: min-height cố định để hở nền trắng dưới đáy dòng. */
        height: 100%;
        background: #FFFFFF;
    }

    .pos-compact-qty-step {
        appearance: none;
        -webkit-appearance: none;
        border: 1px solid #DCE3EC;
        background: #F4F7FB;
        color: var(--pos-c-primary);
        font-size: 20px;
        font-weight: 700;
        line-height: 1;
        padding: 0;
        cursor: pointer;
        transition: background 0.14s ease, border-color 0.14s ease;
    }

    .pos-compact-qty-step:hover:not(:disabled) {
        background: #DCE9FC;
        border-color: var(--pos-c-primary);
    }

    .pos-compact-qty-step:active:not(:disabled) {
        background: #C7DBFA;
    }

    .pos-compact-qty-step:disabled {
        opacity: 0.3;
        cursor: not-allowed;
    }

    .pos-compact-cell-badge {
        display: inline-flex;
        align-items: center;
        gap: 4px;
    }

    .pos-compact-editable-select {
        width: 100%;
        min-width: 0;
        border: 0;
        border-radius: 0;
        padding: 8px 18px 8px 10px;
        font-size: 13px;
        font-weight: 600;
        line-height: 1.2;
        text-align: left;
        background: #F1F5FA;
        color: var(--pos-c-primary-dark);
        outline: none;
        appearance: none;
        -webkit-appearance: none;
        cursor: pointer;
    }

    .pos-compact-editable-select:disabled {
        color: var(--pos-c-text);
        font-weight: 500;
        background: transparent;
        cursor: default;
    }

    .pos-compact-unit-cell {
        padding: 0 !important;
    }

    .pos-compact-unit-wrap,
    .pos-compact-qty-display {
        position: relative;
    }

    .pos-compact-edit-cue {
        position: absolute;
        top: 50%;
        right: 5px;
        transform: translateY(-50%);
        font-size: 9px;
        line-height: 1;
        color: #5d82b1;
        pointer-events: none;
    }

    .pos-compact-qty-display {
        display: flex;
        align-items: center;
        justify-content: center;
        width: 100%;
        padding: 4px;
        /* Căn giữa: trước đây căn phải + padding-right 16px làm số lệch hẳn
           khỏi cặp nút −/+ hai bên. */
        text-align: center;
        font-size: 16px;
        font-weight: 700;
        cursor: text;
        background: #FFFFFF;
        color: var(--pos-c-text);
    }

    .pos-compact-table td.text-red-600 {
        color: rgb(220 38 38);
    }

    .pos-compact-table td.text-green-600 {
        color: rgb(22 163 74);
    }

    .pos-compact-qty-input {
        width: 100%;
        min-width: 0;
        border: 0;
        border-radius: 0;
        padding: 4px 6px;
        font-size: 14px;
        font-weight: 700;
        line-height: 1.2;
        text-align: center;
        background: #FFFBEB;
        outline: none;
        box-shadow: inset 0 0 0 2px var(--pos-c-primary);
    }

    /* ── Footer: một dải mỏng ──
       Khối thanh toán được tách ra thành thẻ nổi cố định (xem
       .pos-compact-summary__totals) nên footer chỉ còn thông tin khách + ghi
       chú, xếp hết trên MỘT hàng. padding-right chừa chỗ cho thẻ nổi. */
    .pos-compact-panel--footer {
        display: grid;
        grid-template-columns: minmax(0, 1fr) minmax(180px, 220px);
        gap: 14px;
        padding: 10px 14px;
        min-height: 0;
        /* stretch để ô ghi chú cao bằng cả dải footer, không hở đáy */
        align-items: stretch;
    }

    /* Chừa chỗ cho thẻ thanh toán nổi ở góc dưới phải, để nó không đè lên ô
       nhập. Thu gọn thì chừa ít lại. */
    .pos-compact-panel--footer {
        padding-right: 322px;
    }

    .pos-compact-shell.is-pay-mini .pos-compact-panel--footer {
        padding-right: 262px;
    }

    .pos-compact-customer {
        display: grid;
        min-width: 0;
    }

    .pos-compact-customer__grid {
        display: grid;
        /* Ô tìm khách ≥260px để 3 nút bên dưới không vỡ chữ,
           4 ô thông tin ≥420px (lưới 2×2), thẻ nhân viên ≥178px để nhãn
           "Nhân viên phụ trách" không bị xuống dòng đè lên icon. */
        grid-template-columns: minmax(260px, 1.1fr) minmax(420px, 2.2fr);
        gap: 12px;
        align-items: start;
    }

    .pos-compact-customer__main,
    .pos-compact-customer__details {
        display: grid;
        gap: 4px 8px;
        align-content: start;
        min-width: 0;
    }

    /* Ô tìm khách giữ nguyên một cột, 3 nút nằm dưới.
       (Đã thử xếp cạnh nhau: ô tìm bị bóp còn ~160px và 3 nút vỡ thành 3
       dòng chữ — hẹp hơn cả bản cũ.) */
    .pos-compact-customer__main {
        grid-template-columns: minmax(0, 1fr);
    }

    /* Màn rộng: 3 cột × 2 dòng cho 5 ô thông tin khách (Mã KH | Tên | Địa chỉ /
       MST | Email span 2). Gọn 1 dòng so với lưới 2 cột cũ mà vẫn đủ thông tin.
       Xuống ≤1279px thì các @media bên dưới hạ về 2 cột cho đỡ chật. */
    .pos-compact-customer__details {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }

    .pos-compact-field__input-wrap {
        position: relative;
    }

    .pos-compact-input--inline-edit {
        padding-right: 56px;
    }

    .pos-compact-field__edit-btn {
        position: absolute;
        top: 50%;
        right: 6px;
        transform: translateY(-50%);
        min-width: 42px;
        height: 24px;
        padding: 0 8px;
        border-radius: 7px;
        border: 1px solid #9BB8E5;
        background: #F2F7FF;
        color: #18488A;
        font-size: 10.5px;
        font-weight: 500;
        line-height: 1;
    }

    .pos-compact-field__edit-btn:hover {
        background: #E4EEFC;
    }

    .pos-compact-field__edit-btn:not(:disabled) {
        box-shadow: 0 0 0 1px rgba(43, 91, 168, 0.05);
    }

    .pos-compact-field__edit-btn.is-saved {
        border-color: #86EFAC;
        background: #F0FDF4;
        color: #15803D;
        box-shadow: 0 0 0 1px rgba(34, 197, 94, 0.08);
    }

    .pos-compact-field__edit-btn:disabled {
        opacity: 1;
        border-color: #D4DBE6;
        background: #F3F4F6;
        color: #9CA3AF;
        box-shadow: none;
        cursor: not-allowed;
    }

    .pos-compact-field__edit-btn-icon {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 14px;
        height: 14px;
        border-radius: 999px;
        background: currentColor;
        color: #fff;
    }

    .pos-compact-field__edit-btn-icon svg {
        width: 10px;
        height: 10px;
    }

    .pos-compact-customer__actions {
        display: grid;
        gap: 8px;
    }

    .pos-compact-customer__actions--inline {
        grid-template-columns: repeat(3, minmax(0, 1fr));
        align-items: stretch;
    }

    .pos-compact-customer-action {
        min-height: 40px;
        justify-content: center;
        background: #FEF6E7;
        border-color: #E3B761;
        color: #7A4E00;
        /* 3 nút chia đều một cột hẹp. Bỏ nowrap kế thừa từ .pos-compact-menu__btn
           và cho chữ xuống dòng — đọc đủ chữ vẫn hơn là bị cắt đuôi. */
        font-size: 11.5px;
        font-weight: 600;
        padding: 6px 6px;
        min-width: 0;
        white-space: normal;
        line-height: 1.2;
        text-align: center;
        word-break: break-word;
    }

    .pos-continue-sell-btn.pos-compact-customer-action {
        min-height: 24px !important;
    }

    .pos-compact-customer-action:hover,
    .pos-compact-customer-action:focus-visible {
        background: #FCEBC8;
        border-color: #C99524;
        box-shadow: 0 0 0 3px rgba(227, 183, 97, 0.22);
    }

    .pos-compact-customer-action--muted {
        background: linear-gradient(180deg, #f7fbff 0%, #dcecff 100%);
        border-color: #84a8d4;
        color: #143f6b;
    }

    .pos-compact-customer-action--muted:hover,
    .pos-compact-customer-action--muted:focus-visible {
        background: linear-gradient(180deg, #eef6ff 0%, #cfe3ff 100%);
        border-color: #5f88bb;
        box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.96), 0 0 0 2px rgba(95, 136, 187, 0.16);
    }

    .pos-compact-menu__btn:disabled,
    .pos-compact-customer-action:disabled {
        opacity: 0.55;
        cursor: not-allowed;
        transform: none !important;
        box-shadow: none !important;
    }

    .pos-compact-customer-search {
        position: relative;
    }

    .pos-compact-customer-search .pos-compact-input {
        padding-right: 34px;
    }

    .pos-compact-customer-search__icon {
        position: absolute;
        top: 50%;
        left: 10px;
        transform: translateY(-50%);
        color: #60758a;
        pointer-events: none;
    }

    .pos-compact-customer-search__input {
        padding-left: 30px !important;
        height: 50px !important;
    }

    .pos-compact-customer-search__clear,
    .pos-compact-customer-search__loading {
        position: absolute;
        top: 50%;
        /* Nhường chỗ cho nút quả địa cầu nằm sát mép phải */
        right: 34px;
        transform: translateY(-50%);
    }

    .pos-compact-customer-search__clear {
        color: #6b7280;
    }

    /*
     * Quả địa cầu — mở màn tra khách toàn quốc.
     *
     * Nằm sát mép phải và LUÔN hiện: đây là đường vào chủ động, khác với dải
     * gợi ý bên dưới (chỉ bật khi đã gõ và tra ra khách).
     */
    .pos-compact-customer-search__globe {
        position: absolute;
        top: 50%;
        right: 8px;
        transform: translateY(-50%);
        display: flex;
        align-items: center;
        justify-content: center;
        width: 24px;
        height: 24px;
        border: 0;
        border-radius: 6px;
        background: transparent;
        color: var(--pos-c-primary, #2563EB);
        cursor: pointer;
    }

    .pos-compact-customer-search__globe:hover {
        background: #E8F1FE;
    }

    .pos-compact-customer-dropdown {
        position: absolute;
        left: 0;
        right: 0;
        bottom: calc(100% + 6px);
        background: #fff;
        border: 1px solid var(--pos-compact-border-strong);
        border-radius: 8px;
        box-shadow: 0 16px 40px rgba(15, 23, 42, 0.16);
        z-index: 95;
        max-height: 250px;
        overflow-y: auto;
    }

    .pos-compact-customer-dropdown__sticky {
        position: sticky;
        top: 0;
        z-index: 2;
        background: #fff;
        border-bottom: 1px solid var(--pos-compact-border-soft);
        padding: 6px;
    }

    .pos-compact-customer-dropdown__actions {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 6px;
    }

    .pos-compact-customer-dropdown__action {
        border: 1px solid var(--pos-compact-border-strong);
        border-radius: 6px;
        background: #f8fbff;
        padding: 6px 8px;
        font-size: 10px;
        font-weight: 600;
        text-align: center;
        color: #12395f;
    }

    .pos-compact-customer-dropdown__action--primary {
        background: var(--pos-c-primary);
        border-color: var(--pos-c-primary);
        color: #fff;
    }

    .pos-compact-customer-dropdown__item {
        padding: 7px 9px;
        border-bottom: 1px solid #edf2f7;
        cursor: pointer;
    }

    .pos-compact-customer-dropdown__item:last-child {
        border-bottom: 0;
    }

    .pos-compact-customer-dropdown__item:hover,
    .pos-compact-customer-dropdown__item.is-selected,
    .pos-compact-customer-dropdown__item.is-keyboard-active {
        background: #eaf3ff;
    }

    .pos-customer-required-flash {
        border-color: #dc2626 !important;
        animation: pos-customer-required-flash .32s ease-in-out 2;
    }

    @keyframes pos-customer-required-flash {
        50% { background-color: #fee2e2; box-shadow: 0 0 0 3px rgba(220, 38, 38, .18); }
    }

    .pos-compact-customer-dropdown__name {
        font-size: 11px;
        font-weight: 600;
        color: #111827;
    }

    .pos-compact-customer-dropdown__meta {
        font-size: 10px;
        color: #6b7280;
    }

    /* Khối tóm tắt đã ra khỏi luồng (fixed) nên đây chỉ còn ô ghi chú */
    .pos-compact-summary {
        display: grid;
        grid-template-columns: minmax(0, 1fr);
        min-width: 0;
    }

    .pos-compact-summary>.pos-compact-field {
        display: grid;
        grid-template-rows: auto minmax(0, 1fr);
        min-height: 0;
        margin-bottom: 0;
    }

    .pos-compact-note-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
    }

    .pos-compact-note-head .pos-compact-field__label {
        margin-bottom: 5px;
    }

    .pos-compact-note-expand {
        display: inline-flex;
        align-items: center;
        gap: 4px;
        margin-bottom: 5px;
        padding: 3px 7px;
        border: 1px solid var(--pos-c-border);
        border-radius: 7px;
        background: #F1F5F9;
        color: var(--pos-c-primary);
        font-size: 10.5px;
        font-weight: 700;
        line-height: 1;
        white-space: nowrap;
        cursor: pointer;
        transition: background 0.14s ease, border-color 0.14s ease;
    }

    .pos-compact-note-expand:hover {
        background: #DCE9FC;
        border-color: var(--pos-c-primary);
    }

    .pos-compact-note-expand svg {
        width: 12px;
        height: 12px;
        flex: 0 0 12px;
    }

    .pos-compact-textarea {
        min-height: 38px;
        /* Lấp đầy chiều cao dải footer thay vì cố định vài dòng */
        height: 100%;
        padding: 5px 12px;
        border-color: #E5E7EB;
        resize: none;
    }

    /* ── Thẻ thanh toán NỔI, ghim đáy phải màn hình ──
       Tách hẳn khỏi luồng để footer không phải cao theo nó. Cho phép đè lên
       góc phải bảng hàng — vùng đó là cột HSD / Ghi chú, không thao tác.
       Thứ tự giữ nguyên: Tiền hàng → Chiết khấu → TỔNG → Khuyến mãi →
       Thanh toán. */
    .pos-pay-tools {
        display: flex;
        align-items: center;
        justify-content: flex-end;
        margin-bottom: 2px;
    }

    .pos-pay-tool {
        display: inline-flex;
        align-items: center;
        gap: 4px;
        padding: 3px 7px;
        border: 1px solid var(--pos-c-border);
        border-radius: 7px;
        background: #F5F8FC;
        color: var(--pos-c-text-muted);
        font-size: 10.5px;
        font-weight: 700;
        line-height: 1;
        cursor: pointer;
        transition: background 0.14s ease, color 0.14s ease, border-color 0.14s ease;
    }

    .pos-pay-tool:hover {
        background: #E4EDFB;
        border-color: var(--pos-c-primary);
        color: var(--pos-c-primary-dark);
    }

    .pos-pay-tool svg {
        width: 12px;
        height: 12px;
        flex: 0 0 12px;
    }

    .pos-pay-tool--icon {
        padding: 3px 6px;
    }

    /* ── Thu nhỏ ──
       Ẩn 2 dòng phụ (Tiền hàng, Chiết khấu) và bóp số tổng. Khuyến mãi và
       Thanh toán KHÔNG BAO GIỜ bị ẩn — đó là 2 thao tác chốt đơn. */
    .pos-compact-summary__totals.is-mini {
        width: 232px;
        gap: 5px;
        padding: 8px;
    }

    .pos-compact-summary__totals.is-mini .pos-pay-detail {
        display: none;
    }

    .pos-compact-summary__totals.is-mini .pos-compact-summary__line--grand {
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        margin-top: 0;
        padding: 6px 10px;
    }

    .pos-compact-summary__totals.is-mini .pos-compact-summary__line--grand span {
        font-size: 9.5px;
        letter-spacing: 0.04em;
    }

    .pos-compact-summary__totals.is-mini .pos-compact-summary__line--grand strong {
        font-size: 19px;
    }

    .pos-compact-summary__totals.is-mini .pos-compact-menu__btn {
        min-height: 36px;
        font-size: 13px;
    }

    .pos-compact-summary__totals.is-mini .pos-compact-submit {
        min-height: 44px;
        font-size: 15px;
        border-radius: 10px;
    }

    .pos-compact-summary__totals {
        position: fixed;
        right: 18px;
        bottom: 18px;
        width: 292px;
        /* Dưới mọi modal (z-index ≥ 1150) nhưng trên các panel */
        z-index: 40;
        display: grid;
        align-content: start;
        gap: 6px;
        background: var(--pos-c-card);
        border: 1px solid #C9D5E4;
        border-radius: 14px;
        padding: 10px;
        box-shadow: 0 10px 30px rgba(15, 23, 42, 0.16), 0 2px 6px rgba(15, 23, 42, 0.06);
    }

    .pos-compact-summary__line {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        font-size: 14px;
        font-weight: 500;
        color: var(--pos-c-text-muted);
    }

    .pos-compact-summary__line strong {
        font-size: 16px;
        font-weight: 700;
        color: var(--pos-c-text);
    }

    /* Vạch ngăn giữa nhóm số phụ và tổng thanh toán */
    .pos-compact-summary__line--grand {
        flex-direction: column;
        align-items: stretch;
        gap: 4px;
        margin-top: 2px;
        padding: 6px 12px 7px;
        border-radius: 12px;
        background: var(--pos-c-primary);
        color: #fff;
        box-shadow: 0 3px 10px rgba(37, 99, 235, 0.26);
    }

    .pos-compact-summary__line--grand span {
        font-size: 11px;
        line-height: 1.2;
        font-weight: 700;
        letter-spacing: 0.07em;
        text-transform: uppercase;
        color: rgba(255, 255, 255, 0.88);
    }

    .pos-compact-summary__line--grand strong {
        /* Vẫn đọc được từ 1m nhưng bớt chiếm chỗ trên màn nhỏ.
           clamp để hóa đơn hàng chục triệu không tràn thẻ. */
        font-size: clamp(23px, 1.95vw, 29px);
        line-height: 1.05;
        font-weight: 700;
        color: #fff;
        text-align: right;
        font-variant-numeric: tabular-nums;
    }

    /* Khuyến mãi = secondary: cùng cỡ bấm nhưng không cạnh tranh thị giác
       với nút Thanh toán. */
    .pos-compact-summary__totals .pos-compact-menu__btn {
        justify-content: center;
        min-height: 38px;
        font-size: 14px;
        font-weight: 600;
        border-radius: 10px;
        background: #F1F5F9;
        border-color: #E5E7EB;
        color: #384250;
        box-shadow: none;
    }

    .pos-compact-summary__totals .pos-compact-menu__btn:hover {
        background: #E4EAF1;
        border-color: #C3CDD9;
        box-shadow: none;
    }

    .pos-compact-submit {
        border: none;
        border-radius: 12px;
        background: var(--pos-c-success);
        color: #fff;
        font-size: 18px;
        font-weight: 700;
        letter-spacing: 0.01em;
        /* CTA lớn nhất màn hình */
        min-height: 58px;
        box-shadow: 0 2px 6px rgba(22, 163, 74, 0.22);
        transition: background 0.16s ease, box-shadow 0.16s ease;
    }

    .pos-compact-submit:hover:not(:disabled) {
        background: var(--pos-c-success-dark);
        box-shadow: 0 6px 18px rgba(22, 163, 74, 0.36);
    }

    .pos-compact-submit:disabled {
        opacity: 0.45;
        box-shadow: none;
    }

    .pos-compact-search-modal {
        z-index: 1150;
    }

    .pos-compact-promo-modal {
        z-index: 1160;
    }

    /* ── Bảng chọn khuyến mãi ──
       Trước đây dùng chung class .pos-compact-table--search, nhưng class đó
       khoá cứng bề rộng cho ĐÚNG 6 CỘT qua các biến --pos-search-col-* và ép
       width: var(--pos-search-table-width). Bảng này có 9 cột nên 6 cột đầu
       bị bó theo bề rộng của bảng tìm kiếm, 3 cột sau tràn ra — nhìn như bảng
       chỉ chiếm nửa modal. Tách class riêng, cho cột tự co theo nội dung. */
    .pos-promo-table-wrap {
        overflow: auto;
        border: 1px solid var(--pos-c-border);
        border-radius: 12px;
        background: #fff;
    }

    .pos-compact-table--promo {
        width: 100% !important;
        min-width: 880px !important;
        max-width: none !important;
        table-layout: auto !important;
        font-size: 13px;
    }

    .pos-compact-table--promo th,
    .pos-compact-table--promo td {
        width: auto !important;
        min-width: 0 !important;
        max-width: none !important;
        padding: 8px 10px;
        border-left: 0;
        border-right: 0;
        border-color: #EDF0F4;
        white-space: nowrap;
    }

    .pos-compact-table--promo thead th {
        background: #F3F7FD;
        color: #44506180;
        color: #445061;
        font-size: 12px;
        font-weight: 700;
        border-bottom: 1px solid #DCE4EE;
    }

    .pos-compact-table--promo tbody tr:hover td {
        background: #F4F8FE;
    }

    /* Cột: 1 Chọn · 2 Loại · 3 Mã hàng · 4 Tên hàng · 5 ĐVT · 6 SL tặng ·
       7 SL tồn · 8 Giá bán lẻ · 9 Giá KM · 10 Đã chọn */

    /* Tên hàng là mốc nhận diện chính: cho nó co giãn và không bó chiều ngang */
    .pos-compact-table--promo td:nth-child(4) {
        white-space: normal;
        min-width: 220px !important;
        font-weight: 600;
    }

    .pos-compact-table--promo td:nth-child(3) {
        font-weight: 600;
        color: var(--pos-c-text-muted);
        font-variant-numeric: tabular-nums;
    }

    .pos-compact-table--promo td:nth-child(8),
    .pos-compact-table--promo td:nth-child(9),
    .pos-compact-table--promo td:nth-child(10) {
        font-variant-numeric: tabular-nums;
    }

    /* Giá KM là con số NVBH cần đối chiếu nhanh nhất trong bảng này */
    .pos-compact-table--promo td:nth-child(9) {
        font-weight: 700;
        color: var(--pos-c-success-dark);
    }

    /* Nhãn phân loại: quà tặng (xanh lá) vs giảm giá (cam) — mắt bắt được
       loại ưu đãi trước cả khi đọc tên hàng. */
    .pos-promo-tag {
        display: inline-flex;
        align-items: center;
        padding: 3px 9px;
        border-radius: 999px;
        border: 1px solid transparent;
        font-size: 11.5px;
        font-weight: 800;
        letter-spacing: 0.02em;
        white-space: nowrap;
    }

    .pos-promo-tag--gift {
        border-color: #A7E0BE;
        background: #E8F8EF;
        color: #106B3C;
    }

    /* Dòng nhỏ dưới tên hàng: cho biết quà này do MUA GÌ mà có.
       Cùng một mã quà có thể do hai nhóm quy tắc khác nhau của cùng một
       chương trình tặng — không có dòng này thì hai dòng ra y hệt nhau. */
    /* "tối đa 3" dưới ô số lượng của dòng quà */
    /* Dải đối trừ ở panel thanh toán — xem chú thích tại chỗ dùng */
    /* Nút thay cho "Thanh toán" khi hoá đơn đang đối trừ */
    .pos-compact-submit--offset {
        background: #B45309;
    }

    .pos-compact-submit--offset:hover:not(:disabled) {
        background: #92400E;
    }

    .pos-offset-strip {
        margin: 8px 0;
        border: 1px solid #C7D2FE;
        background: #EEF2FF;
        border-radius: 10px;
        padding: 8px 10px;
        font-size: 12px;
    }

    .pos-offset-strip__head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        font-weight: 800;
        color: #3730A3;
        margin-bottom: 4px;
    }

    .pos-offset-strip__drop {
        font-size: 11px;
        font-weight: 600;
        color: #6366F1;
        text-decoration: underline;
        background: none;
        border: 0;
        padding: 0;
        cursor: pointer;
    }

    .pos-offset-strip__line {
        display: flex;
        align-items: center;
        justify-content: space-between;
        color: #4338CA;
        padding: 1px 0;
    }

    .pos-offset-strip__result {
        display: flex;
        align-items: center;
        justify-content: space-between;
        margin-top: 5px;
        padding-top: 5px;
        border-top: 1px dashed #A5B4FC;
        font-size: 13px;
        font-weight: 800;
    }

    .pos-offset-strip__result.is-collect {
        color: #B45309;
    }

    /* Đỏ: luồng này không chi tiền lại cho khách được — xem .pos-offset-strip__warning. */
    .pos-offset-strip__result.is-refund {
        color: #B91C1C;
    }

    .pos-offset-strip__warning {
        margin: 5px 0 0;
        padding-top: 5px;
        border-top: 1px dashed #FCA5A5;
        color: #B91C1C;
        font-size: 11px;
        font-weight: 600;
        line-height: 1.35;
    }

    .pos-compact-qty-max {
        margin-top: 1px;
        font-size: 10.5px;
        line-height: 1.2;
        color: #6B7280;
        text-align: center;
        white-space: nowrap;
    }

    .pos-promo-trigger {
        margin-top: 2px;
        font-size: 11px;
        line-height: 1.3;
        color: #6B7280;
        font-style: italic;
    }

    .pos-promo-tag--sale {
        border-color: #F6CE95;
        background: #FFF3E2;
        color: #A2500A;
    }

    /* Hết tồn thì nói thẳng "HẾT TỒN": để nhãn "TẶNG 2" màu xanh trên dòng
       không tick được là thu ngân cứ bấm mà không hiểu vì sao không ăn. */
    .pos-promo-tag--off {
        border-color: #F0B3B3;
        background: #FDECEC;
        color: #9B1C1C;
    }

    /* 0đ của dòng quà: phải nổi hơn mọi con số khác trên cùng dòng */
    .pos-promo-free {
        font-weight: 800;
        color: #106B3C;
    }

    .pos-promo-old-price {
        color: #94A3B8;
        text-decoration: line-through;
    }

    /* Vạch màu đầu dòng theo loại ưu đãi: nhóm quà và nhóm giảm giá tách
       thành hai khối nhìn thấy được, khỏi lẫn khi bảng dài. */
    .pos-compact-table--promo tbody tr.is-promo-kind-gift td:first-child {
        box-shadow: inset 3px 0 0 #34A853;
    }

    .pos-compact-table--promo tbody tr.is-promo-kind-sale td:first-child {
        box-shadow: inset 3px 0 0 #F59E0B;
    }

    .pos-compact-table--promo tbody tr.is-promo-pickable {
        cursor: pointer;
    }

    /* Dòng đã tick: nền xanh + viền đậm, nhìn phát biết đang áp cho đơn này */
    .pos-compact-table--promo tbody tr.is-promo-selected td {
        background: #ECFDF3;
        border-color: #C6EBD5;
    }

    .pos-compact-table--promo tbody tr.is-promo-selected:hover td {
        background: #DFF7E8;
    }

    .pos-compact-table--promo tbody tr.is-promo-selected td:nth-child(4) {
        color: #0B5D34;
    }

    .pos-promo-chip {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 5px 10px;
        border: 1px solid var(--pos-c-border);
        border-radius: 999px;
        background: #F7F9FC;
        color: var(--pos-c-text-muted);
        font-size: 12px;
        font-weight: 600;
    }

    .pos-promo-chip strong {
        color: var(--pos-c-text);
        font-weight: 700;
    }

    .pos-promo-chip--warn {
        border-color: #F3D08A;
        background: #FFF8E8;
        color: #92400E;
    }

    .pos-promo-chip--warn strong {
        color: #92400E;
    }

    .pos-promo-chip--filter {
        border-color: #9CC0F5;
        background: #EAF1FE;
        color: var(--pos-c-primary-dark);
    }

    .pos-promo-chip--filter strong {
        color: var(--pos-c-primary-dark);
    }

    .pos-promo-chip__spinner {
        width: 11px;
        height: 11px;
        margin-right: 5px;
        border-radius: 50%;
        border: 2px solid #9CC0F5;
        border-top-color: transparent;
        display: inline-block;
        vertical-align: -1px;
        animation: pos-promo-chip-spin .6s linear infinite;
    }

    @keyframes pos-promo-chip-spin {
        to {
            transform: rotate(360deg);
        }
    }

    .pos-promo-search {
        position: relative;
    }

    .pos-promo-search__input {
        width: 100%;
        min-height: 38px;
        padding: 7px 40px 7px 38px;
        border: 1px solid var(--pos-c-border);
        border-radius: 10px;
        background: #fff;
        color: var(--pos-c-text);
        font-size: 14px;
        font-weight: 500;
        transition: border-color 0.14s ease, box-shadow 0.14s ease;
    }

    .pos-promo-search__input:focus {
        outline: none;
        border-color: var(--pos-c-primary);
        box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.18);
    }

    .pos-promo-search__icon {
        position: absolute;
        top: 50%;
        left: 12px;
        transform: translateY(-50%);
        color: #8C97A5;
        pointer-events: none;
        display: flex;
    }

    .pos-promo-search__icon svg {
        width: 16px;
        height: 16px;
    }

    .pos-promo-search__clear {
        position: absolute;
        top: 50%;
        right: 8px;
        transform: translateY(-50%);
        width: 26px;
        height: 26px;
        border: 0;
        border-radius: 7px;
        background: #F1F5F9;
        color: #5B6777;
        font-size: 17px;
        line-height: 1;
        cursor: pointer;
    }

    .pos-promo-search__clear:hover {
        background: #E2E8F0;
        color: var(--pos-c-danger);
    }

    .pos-promo-clear-link {
        margin-left: 6px;
        border: 0;
        background: none;
        padding: 0;
        color: var(--pos-c-primary);
        font: inherit;
        font-weight: 700;
        text-decoration: underline;
        cursor: pointer;
    }

    /* Ô tick 18px thay vì 16px: đây là thao tác chính của modal này */
    .pos-promo-check {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 18px;
        height: 18px;
        border-radius: 5px;
        border: 1.5px solid #A9B6C6;
        background: #fff;
        color: transparent;
        cursor: pointer;
        transition: background 0.14s ease, border-color 0.14s ease;
    }

    .pos-promo-check:hover:not(:disabled) {
        border-color: var(--pos-c-primary);
        background: #EAF1FE;
    }

    .pos-promo-check.is-checked {
        border-color: #12864A;
        background: #12864A;
        color: #fff;
    }

    .pos-promo-check.is-locked {
        border-style: dashed;
        border-color: #C7D0DA;
        background: #F1F4F8;
    }

    /* Dải báo kết quả tick/bỏ tick — nằm trong chính modal khuyến mãi */
    .pos-promo-alert {
        display: flex;
        align-items: flex-start;
        gap: 10px;
        padding: 10px 12px;
        border: 1px solid transparent;
        border-radius: 12px;
        font-size: 13px;
    }

    .pos-promo-alert__icon {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex: 0 0 22px;
        width: 22px;
        height: 22px;
        border-radius: 999px;
        background: rgba(255, 255, 255, 0.75);
        font-size: 14px;
        font-weight: 800;
        line-height: 1;
    }

    .pos-promo-alert__body {
        flex: 1 1 auto;
        min-width: 0;
    }

    .pos-promo-alert__title {
        font-size: 13.5px;
        font-weight: 800;
    }

    .pos-promo-alert__desc {
        margin-top: 2px;
        font-size: 12.5px;
        font-weight: 500;
        line-height: 1.45;
    }

    .pos-promo-alert__actions {
        display: flex;
        align-items: center;
        gap: 6px;
        flex: 0 0 auto;
    }

    .pos-promo-alert__btn {
        min-height: 30px;
        padding: 0 12px;
        border: 1px solid currentColor;
        border-radius: 8px;
        background: #fff;
        color: inherit;
        font-size: 12.5px;
        font-weight: 700;
        cursor: pointer;
    }

    .pos-promo-alert__close {
        width: 26px;
        height: 26px;
        border: 0;
        border-radius: 7px;
        background: transparent;
        color: inherit;
        font-size: 18px;
        line-height: 1;
        cursor: pointer;
        opacity: 0.65;
    }

    .pos-promo-alert__close:hover {
        opacity: 1;
    }

    .pos-promo-alert--ok {
        border-color: #A7E0BE;
        background: #ECFDF3;
        color: #0B5D34;
    }

    .pos-promo-alert--warn {
        border-color: #F3B98A;
        background: #FFF4EA;
        color: #9A3412;
    }

    .pos-promo-alert--stop {
        border-color: #F2B4B4;
        background: #FEF2F2;
        color: #9B1C1C;
    }

    .pos-promo-check svg {
        width: 13px;
        height: 13px;
    }

    /* Trạng thái dòng: hết hàng (đỏ nhạt) vs không chọn được (xám) */
    .pos-compact-table--promo tbody tr.is-promo-out td {
        background: #FEF2F2;
        color: #9B1C1C;
    }

    .pos-compact-table--promo tbody tr.is-promo-off td {
        background: #dbdee2;
        color: #000;
    }

    .pos-compact-page-modal {
        z-index: 1170;
    }

    .pos-compact-search-modal__dialog {
        width: min(1280px, 96vw);
        max-height: calc(100vh - 48px);
        background: #fff;
        border-radius: 18px;
        border: 1px solid var(--pos-compact-border-strong);
        box-shadow: 0 24px 60px rgba(15, 23, 42, 0.25);
        overflow: hidden;
    }

    .pos-compact-search-modal__header,
    .pos-compact-search-modal__footer {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        padding: 14px 18px;
        background: #F7F9FC;
        border-bottom: 1px solid var(--pos-c-border);
    }

    .pos-compact-search-modal__header .pos-compact-brand__eyebrow {
        color: var(--pos-c-primary);
    }

    .pos-promo-hint {
        display: flex;
        align-items: center;
        gap: 8px;
        padding: 10px 12px;
        border: 1px solid #F3D08A;
        border-radius: 10px;
        background: #FFF8E8;
        color: #92400E;
        font-size: 12.5px;
        font-weight: 600;
    }

    .pos-promo-hint svg {
        width: 16px;
        height: 16px;
        flex: 0 0 16px;
    }

    .pos-compact-search-modal__footer {
        border-top: 1px solid var(--pos-compact-border-soft);
        border-bottom: none;
        font-size: 11px;
        color: #111827;
    }

    .pos-compact-search-modal__body {
        overflow: auto;
        max-height: calc(100vh - 180px);
    }

    /*
     * Chiếm trọn màn hình, KHÔNG chặn trần 1600×920.
     *
     * Trần cũ nghĩa là ai để màn hình 75% hoặc dùng màn rộng thì bảng bị ép vào
     * giữa, thừa viền hai bên mà bên trong vẫn phải cuộn ngang để đọc hết cột.
     * Các trang mở ở đây đều là bảng nhiều cột — chỗ trống là thứ chúng cần
     * nhất, không phải thứ để tiết kiệm.
     */
    .pos-compact-page-modal__dialog {
        width: 100vw;
        height: 100vh;
        background: #fff;
        border-radius: 0;
        border: 0;
        box-shadow: none;
        overflow: hidden;
        display: grid;
        grid-template-rows: auto minmax(0, 1fr);
    }

    /*
     * Thanh tiêu đề SÁNG, không nền đen.
     *
     * Bản đen trông y hệt thanh tiêu đề của trình duyệt — nhân viên nhìn tưởng
     * là thanh của Chrome nên không nghĩ đó là chỗ bấm để quay lại. Nay dùng
     * nền sáng cùng tông với POS, và nút quay lại mang màu nhấn của phần mềm:
     * nhìn ra ngay là nút của ứng dụng, không phải khung cửa sổ.
     *
     * Cũng bỏ màu đỏ: đây là việc thường ngày (xem xong thì quay ra bán tiếp),
     * không phải hành động nguy hiểm cần cảnh báo.
     */
    .pos-compact-page-modal__header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        padding: 10px 16px;
        background: #F4F8FD;
        border-bottom: 1px solid var(--pos-compact-border-strong);
        color: var(--pos-c-text);
    }

    .pos-compact-page-modal__eyebrow {
        font-size: 10.5px;
        font-weight: 700;
        letter-spacing: 0.08em;
        text-transform: uppercase;
        color: var(--pos-c-text-muted);
    }

    .pos-compact-page-modal__name {
        font-size: 15px;
        font-weight: 700;
        line-height: 1.2;
        color: var(--pos-c-text);
    }

    .pos-compact-page-modal__hint {
        font-size: 11.5px;
        color: var(--pos-c-text-muted);
    }

    .pos-compact-page-modal__hint kbd {
        display: inline-block;
        padding: 1px 6px;
        border: 1px solid #CBD5E1;
        border-radius: 4px;
        background: #fff;
        font-family: inherit;
        font-size: 11px;
        font-weight: 700;
        color: #334155;
    }

    /* Mũi tên ← chứ không phải ✕: việc ở đây là QUAY LẠI chỗ vừa rời đi, không
       phải đóng bỏ một hộp thoại. */
    .pos-compact-page-modal__close {
        display: inline-flex;
        align-items: center;
        gap: 7px;
        padding: 10px 16px;
        border: 0;
        border-radius: 9px;
        background: var(--pos-c-primary);
        color: #fff;
        font-size: 13px;
        font-weight: 700;
        line-height: 1;
        white-space: nowrap;
        cursor: pointer;
        box-shadow: 0 1px 2px rgba(15, 23, 42, 0.12);
        transition: filter 0.15s ease;
    }

    .pos-compact-page-modal__close svg {
        width: 16px;
        height: 16px;
    }

    .pos-compact-page-modal__close:hover {
        filter: brightness(0.94);
    }

    .pos-compact-page-modal__body {
        position: relative;
        min-height: 0;
        background: #f4f7fb;
    }

    .pos-compact-page-modal__iframe {
        width: 100%;
        height: 100%;
        border: 0;
        background: #fff;
    }

    /* ═════════════════════════════════════════════════════════════════════
       THANH TAB — NGAY DƯỚI MENU (chỉ máy bàn)

       Thứ tự trên màn:  logo + menu  →  THANH TAB  →  nội dung.

       Menu đứng yên, luôn bấm được: mở thêm một trang là thêm một tab, không
       phải thoát ra khỏi trang đang xem. "Bán hàng" là tab đầu, luôn có,
       không đóng được.

       ── VÌ SAO ĐẶT TRONG .pos-compact-panel--header ──────────────────────
       Khối đó là `display:grid` KHÔNG khai `grid-template-rows`, nên hàng
       sinh ngầm: thêm một con là thêm một hàng, không vỡ gì. Khác hẳn
       `.pos-compact-shell__grid` (khai cứng 3 hàng, lại có 4 nhánh
       breakpoint) — chèn vào đó mới là chỗ vỡ bố cục.

       Nhờ nằm trong luồng bình thường nên KHÔNG cần padding-top ở body cũng
       không cần trừ chiều cao #pos-tailwind-app: chỗ tự chừa ra.
       ═════════════════════════════════════════════════════════════════════ */

    /*
     * ─── DẢI NỀN RIÊNG CHO THANH TAB ────────────────────────────────────
     *
     * Màn hình giờ có HAI hàng trông như tab, cách nhau chừng 150px:
     *
     *   Bán hàng | Đơn hàng | Phiếu nội bộ …   ← đổi TRANG
     *   Hóa đơn 1 × | Hóa đơn 2 × | +          ← đổi GIỎ HÀNG
     *
     * Cùng hình dạng, cùng có dấu ×, mà bấm nhầm dấu × ở hàng dưới là MẤT
     * MỘT GIỎ ĐANG BÁN DỞ. Để cả hai trên nền trắng như nhau thì sớm muộn
     * cũng có người bấm nhầm.
     *
     * Nên tách bằng NỀN chứ không chỉ bằng đường kẻ: thanh tab nằm trên một
     * dải xám xanh tràn hết bề ngang (margin âm bằng đúng padding của khối
     * đầu), có đường kẻ trên và gạch chân màu chủ đạo. Ba tầng nhìn ra ngay:
     *
     *   trắng   — menu
     *   xám xanh — thanh tab   (vỏ phần mềm)
     *   trắng   — vùng làm việc
     *
     * Tab đang xem để nền TRẮNG nên nó liền mạch với vùng làm việc bên dưới
     * — đúng ẩn dụ "tờ giấy đang mở", và khác hẳn mấy nút giỏ hàng hình viên
     * thuốc nằm giữa nền trắng.
     */
    .pos-page-tabs {
        display: none;
        align-items: stretch;
        gap: 5px;
        /*
         * KHÔNG dùng margin âm để tràn ra mép thẻ: padding ngang của
         * .pos-compact-panel--header bị khai lại ở ba khổ màn (10px / 8px /
         * 6px), nên số âm nào cũng đúng ở một khổ và tràn qua viền bo tròn ở
         * khổ còn lại. Dải nền nằm gọn trong padding vẫn đủ tách tầng.
         */
        margin: 0;
        padding: 4px 6px 0;
        /* CÙNG màu nền với hàng menu để hai khối dính liền thành MỘT dải vỏ.
           Viền dưới đậm hơn một nhịp — đó là ranh giới giữa vỏ và vùng làm
           việc, thứ mắt cần bắt được ngay. */
        background: #e9eff7;
        border: 1px solid #d3dfec;
        border-top: 0;
        border-bottom: 2px solid #b7c8de;
    }

    /*
     * Chỉ DẢI TAB cuộn ngang; nút "Đóng hết" nằm ngoài nên luôn thấy, không
     * trôi mất khi mở nhiều tab.
     *
     * `flex-wrap: nowrap` + `flex: 0 0 auto` ở từng tab là bắt buộc: cho
     * xuống dòng thì thanh tab cao gấp đôi và đẩy tụt cả vùng làm việc, mỗi
     * lần mở thêm tab lại nhảy một nhịp.
     */
    .pos-page-tabs__strip {
        display: flex;
        flex: 1 1 auto;
        align-items: stretch;
        flex-wrap: nowrap;
        gap: 5px;
        min-width: 0;
        overflow-x: auto;
        overflow-y: hidden;
        scrollbar-width: thin;
    }

    .pos-page-tabs__strip::-webkit-scrollbar {
        height: 6px;
    }

    .pos-page-tabs__strip::-webkit-scrollbar-thumb {
        border-radius: 3px;
        background: #b3c4da;
    }

    .pos-page-tabs__action {
        flex: 0 0 auto;
        align-self: center;
        margin-left: 8px;
        padding: 6px 12px;
        border: 1px solid #c5d3e5;
        border-radius: 7px;
        background: #fff;
        color: #64748b;
        font-size: 12.5px;
        font-weight: 700;
        white-space: nowrap;
        cursor: pointer;
    }

    .pos-page-tabs__action:hover {
        background: #fee2e2;
        border-color: #fca5a5;
        color: #b91c1c;
    }

    /* Màn chạm không bao giờ có class này nên mọi thứ y như trước. */
    body.pos-has-page-tabs .pos-page-tabs {
        display: flex;
    }

    /*
     * Hộp thoại trang tiện ích bắt đầu NGAY DƯỚI thanh tab, không phủ lên
     * menu — có thế mới bấm sang tab khác hay mở thêm trang mà không phải
     * thoát ra.
     *
     */
    /*
     * Hộp thoại (dùng cho MÀN CHẠM) giữ nguyên như cũ — máy bàn không còn
     * dùng tới nó nữa, nội dung tab nằm thẳng trong lưới.
     */
    /*
     * ─── MENU PHẢI NẰM TRÊN HỘP THOẠI ───────────────────────────────────
     *
     * Hộp thoại là `position:fixed` không khai z-index → nó vẽ sau cùng, đè
     * lên mọi thứ. Còn menu thả xuống bị nhốt trong `.pos-compact-panel--header`
     * (z-index:15) — khối này tự tạo ngữ cảnh xếp lớp nên `z-index:40` của
     * `.pos-compact-menu` bên trong không thoát ra được. Kết quả: bấm menu
     * thấy mở nhưng bảng chọn bị hộp thoại che mất.
     *
     * Nâng cả khối đầu lên trên hộp thoại. Không sợ che nội dung: hộp thoại
     * vốn đã bắt đầu từ dưới thanh tab trở xuống.
     */
    /*
     * KHÔNG hạ z-index của hộp thoại.
     *
     * Nó vốn là 1170 (xem .pos-compact-page-modal). Bản trước tôi đè xuống 50
     * để khối đầu chui lên trên được — nhưng các panel của màn bán hàng dùng
     * z-index 95–100, nên chúng vẽ đè lên hộp thoại và trang báo cáo chỉ còn
     * hiện ra một dải hẹp ở giữa, hai bên là giỏ hàng và thẻ thanh toán.
     *
     * Cách đúng là để hộp thoại nguyên 1170 và nâng KHỐI ĐẦU lên trên nó —
     * xem quy tắc .pos-tab-viewing ngay dưới.
     */

    /*
     * CHỈ nâng khi ĐANG XEM TAB KHÁC, không nâng thường trực.
     *
     * Nâng thường trực (body.pos-has-page-tabs) thì khối đầu đứng trên MỌI thứ
     * dùng z-index thấp — và màn "Thu tiền mặt" dùng đúng lớp Tailwind `z-50`.
     * Kết quả: mở thu tiền ở màn bán hàng thì phần trên của hộp bị khối đầu
     * cắt mất, nhìn như hộp thoại vẽ hụt.
     *
     * Hai tình huống này loại trừ nhau: đang xem báo cáo thì không thu tiền,
     * mà đang thu tiền thì đang ở tab Bán hàng. Nên buộc vào .pos-tab-viewing
     * là vừa đủ: lúc xem báo cáo thì bảng chọn của menu vẫn nổi trên iframe,
     * còn lúc bán hàng thì khối đầu trả về z-index 15 như cũ, mọi hộp thoại
     * của POS (z-index 50 và 1075–1201) lại nằm trên nó đúng như trước.
     */
    /* ═════════════════════════════════════════════════════════════════════
       VỎ LÙI VỀ SAU, VÙNG LÀM VIỆC TIẾN LÊN TRƯỚC

       Menu và thanh tab là chỗ CHỈ ĐỘNG TỚI KHI CẦN — mỗi ca vài lần. Vùng
       làm việc thì nhìn suốt ngày. Nhưng menu đang là một hàng nút xanh đặc,
       to và đậm hơn cả nội dung: mắt cứ bị kéo lên trên, mà chỗ đứng thì lại
       chiếm của bảng hàng.

       Nên hạ nó xuống nền: nút chuyển sang dạng chìm (nền trắng, chữ xám,
       viền nhạt), chỉ ăn màu khi rê chuột hoặc đang mở. Vẫn thấy rõ, vẫn bấm
       trúng, nhưng không giành sự chú ý nữa.

       Kèm bóp chiều cao cả ba tầng vỏ — đổi lại chừng 30px cho vùng làm việc.
       Chỉ áp cho máy bàn có thanh tab; màn chạm giữ nguyên vì ở đó nút to là
       cần thiết để chạm trúng.
       ═════════════════════════════════════════════════════════════════════ */

    body.pos-has-page-tabs .pos-compact-panel--header {
        gap: 0;
        padding: 5px 10px 0;
    }

    /*
     * ─── HÀNG MENU + THANH TAB = MỘT DẢI VỎ LIỀN, NỀN XÁM XANH ──────────
     *
     * Làm nút chìm mà để nền trắng như vùng làm việc thì cả phần đầu thành
     * một mảng trắng, không còn ranh giới nào — nhìn không ra đâu là vỏ, đâu
     * là chỗ nhập liệu.
     *
     * Cách đúng: phân biệt bằng NỀN CỦA KHỐI, không phải bằng độ đậm của
     * nút. Hai khối này cùng một màu nền nên dính liền thành một dải; vùng
     * làm việc bên dưới để trắng. Nút trong dải để trắng — nổi trên nền xám
     * nên vẫn rõ là bấm được, mà không cần tô xanh đặc.
     */
    body.pos-has-page-tabs .pos-compact-top-row {
        gap: 8px;
        padding: 5px 8px;
        background: #e9eff7;
        border: 1px solid #d3dfec;
        border-bottom: 0;
        border-radius: 9px 9px 0 0;

        /*
         * ─── LOGO + MENU + THẺ NHÂN VIÊN: MỘT DÒNG, KHÔNG XUỐNG HÀNG ─────
         *
         * Mặc định hàng này `flex-wrap: wrap` nên hết chỗ là menu rơi hẳn
         * xuống dòng thứ hai — tốn thêm ~44px chiều cao vĩnh viễn cho một
         * thanh mỗi ca chỉ bấm vài lần.
         *
         * Ép một dòng. Chỗ không đủ thì nhãn nút tự cắt bớt (…) chứ không
         * đẩy nhau xuống — xem .pos-compact-menu__btn bên dưới.
         */
        flex-wrap: nowrap;
    }

    body.pos-has-page-tabs .pos-compact-menu {
        flex-wrap: nowrap;
        gap: 6px;
        min-width: 0;
    }

    body.pos-has-page-tabs .pos-compact-menu__group {
        min-width: 0;
    }

    /*
     * Nút được phép CO khi chật, và cắt nhãn bằng "…".
     *
     * `overflow: hidden` đặt trên chính cái NÚT, không đặt trên
     * `.pos-compact-menu`: đặt ở khối cha thì bảng chọn thả xuống (con của
     * .pos-compact-menu__group) bị xén mất, bấm menu ra một mẩu trống.
     */
    body.pos-has-page-tabs .pos-compact-menu__btn {
        flex: 0 1 auto;
        min-width: 0;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    /* Chữ trong nút mới là phần được cắt; icon giữ nguyên để còn nhận ra nút. */
    body.pos-has-page-tabs .pos-compact-menu__btn > svg,
    body.pos-has-page-tabs .pos-compact-menu__btn > i {
        flex: 0 0 auto;
    }

    body.pos-has-page-tabs .pos-compact-menu__btn {
        padding: 7px 9px;
        gap: 5px;
        font-size: 12px;
        font-weight: 600;
        border-color: #c3d1e2;
        background: #fff;
        color: #3f5069;
        box-shadow: 0 1px 1px rgba(15, 23, 42, 0.05);
    }

    /* Logo và tên shop không được đẩy menu xuống dòng — chúng nhường chỗ trước. */
    body.pos-has-page-tabs .pos-compact-brand {
        flex: 0 1 auto;
        min-width: 0;
        gap: 8px;
    }

    body.pos-has-page-tabs .pos-compact-brand__title {
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    body.pos-has-page-tabs .pos-compact-menu__btn:hover,
    body.pos-has-page-tabs .pos-compact-menu__btn:focus-visible,
    body.pos-has-page-tabs .pos-compact-menu__group.is-open > .pos-compact-menu__btn {
        background: var(--pos-c-primary);
        border-color: var(--pos-c-primary);
        color: #fff;
        box-shadow: none;
    }

    /* Tên shop và logo cũng nhỏ lại một nhịp — đây là nhãn, không phải nút. */
    body.pos-has-page-tabs .pos-compact-brand__title {
        font-size: 13.5px;
    }

    /*
     * Vùng làm việc bắt đầu từ đây: nền TRẮNG, tách hẳn khỏi dải vỏ xám xanh
     * bên trên. Đây mới là chỗ mắt phải rơi vào.
     */
    body.pos-has-page-tabs .pos-compact-header-main {
        gap: 3px;
        padding-top: 8px;
        background: var(--pos-c-card);
    }

    /*
     * ─── ĐANG XEM TAB KHÁC THÌ GIẤU HÀNG CÔNG CỤ BÁN HÀNG ────────────────
     *
     * Hàng "Lý do xuất / Tìm sản phẩm / Số phiếu xuất / Ngày xuất / Ca làm
     * việc / Hình thức TT / Nguồn bán" thuộc về MÀN BÁN HÀNG, không phải vỏ.
     *
     * Nó nằm trong .pos-compact-panel--header — khối vừa được nâng lên
     * z-index 80 để bảng chọn của menu không bị hộp thoại che. Nâng cả khối
     * thì hàng công cụ này nổi lên theo, và người dùng thấy công cụ bán hàng
     * chồng lên báo cáo đang mở: nhìn như tab hiển thị nhầm nội dung.
     *
     * Giấu nó đi khi đang ở tab khác vừa đúng nghĩa (không phải nội dung của
     * tab đó), vừa lấy thêm một hàng chiều cao cho báo cáo. Về tab Bán hàng
     * là hiện lại, không mất trạng thái vì chỉ ẩn chứ không dỡ.
     */
    body.pos-tab-viewing .pos-compact-header-main {
        display: none;
    }

    /* Tab đủ to để bấm trúng ngay lần đầu — quầy bấm nhanh, tab bé là bấm
       trượt sang tab bên cạnh rồi mất trang đang xem. */
    .pos-page-tab {
        display: inline-flex;
        align-items: center;
        gap: 10px;
        /* Không co, không xuống dòng — dải tab cuộn ngang thay vì bẻ dòng. */
        flex: 0 0 auto;
        /* 28px: vẫn bấm trúng thoải mái, mà tiết kiệm được vài pixel dọc —
           vùng làm việc được thêm đúng bấy nhiêu. */
        min-height: 28px;
        max-width: 230px;
        padding: 0 8px 0 12px;
        /* Tab KHÔNG xem: tối hơn dải nền một nhịp nên vẫn thấy rõ đường viền
           từng tab. Tab đang xem mới trắng, nổi hẳn lên. */
        border: 1px solid #c3d1e2;
        border-bottom: 0;
        border-radius: 7px 7px 0 0;
        background: #d7e1ee;
        color: #4a5b73;
        font-size: 12.5px;
        font-weight: 600;
        line-height: 1;
        white-space: nowrap;
        cursor: pointer;
    }

    .pos-page-tab:hover {
        background: #edf3fa;
        color: #1e293b;
    }

    /*
     * Tab đang xem: TRẮNG như vùng làm việc + vạch màu ở đỉnh. Trắng nổi trên
     * dải xám xanh là tín hiệu rõ nhất, không cần tô đậm thêm.
     *
     * KHÔNG dùng margin âm để nó "thò" xuống đè viền dải: dải tab có
     * `overflow-y: hidden` (bắt buộc, vì `overflow-x: auto`), phần thò ra sẽ
     * bị xén mất chứ không hiện.
     */
    .pos-page-tab.is-active {
        background: #fff;
        color: var(--pos-c-primary);
        border-color: #b7c8de;
        box-shadow: inset 0 2px 0 var(--pos-c-primary);
        font-weight: 700;
    }

    /* Tab cố định: không kéo được, không đóng được — con trỏ nói luôn điều đó
       thay vì để người dùng thử rồi thấy không ăn. */
    .pos-page-tab--pinned {
        cursor: default;
    }

    /* Chấm tròn thay cho biểu tượng ghim: nói đúng một điều "tab này cố định"
       mà không kéo mắt như một hình vẽ màu. */
    .pos-page-tab--pinned .pos-page-tab__label::before {
        content: '';
        display: inline-block;
        width: 5px;
        height: 5px;
        margin-right: 7px;
        border-radius: 50%;
        background: #94a3b8;
        vertical-align: middle;
    }

    .pos-page-tab--pinned.is-active .pos-page-tab__label::before {
        background: var(--pos-c-primary);
    }

    .pos-page-tab[draggable="true"] {
        cursor: grab;
    }

    .pos-page-tab.is-dragging {
        opacity: 0.45;
        cursor: grabbing;
    }

    .pos-page-tab__label {
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .pos-page-tab__close {
        flex-shrink: 0;
        width: 18px;
        height: 18px;
        border: 0;
        border-radius: 5px;
        background: transparent;
        color: #94a3b8;
        font-size: 15px;
        line-height: 1;
        cursor: pointer;
    }

    .pos-page-tab__close:hover {
        background: #fee2e2;
        color: #b91c1c;
    }

    /* ═════════════════════════════════════════════════════════════════════
       MÀN ĐỔI TRẢ NHÌN PHẢI KHÁC HẲN MÀN BÁN LẺ

       Hai màn dùng CHUNG giao diện: cùng ô tìm hàng, cùng giỏ, cùng chỗ bấm.
       Dấu hiệu duy nhất trước đây là dải đối trừ nằm trong thẻ thanh toán —
       mà thẻ đó thu gọn được và hay bị che.

       Hậu quả thật: thu ngân tưởng đang bán lẻ, bán xong một đơn khác đè lên
       phiếu hoàn đang treo. Nên đổi hẳn màu khung: viền cam, dải báo cam trên
       đầu bảng hàng. Không phải trang trí — là để không ai phải NHỚ mình đang
       ở màn nào.

       Chọn CAM chứ không đỏ: đỏ trong POS này đang dành cho lỗi và cho nút
       xoá; đổi trả là việc bình thường, chỉ cần khác biệt chứ không cần báo
       động.
       ═════════════════════════════════════════════════════════════════════ */

    .pos-compact-shell.is-exchange-mode .pos-compact-panel {
        border-color: #f59e0b;
        box-shadow: 0 0 0 1px rgba(245, 158, 11, 0.25);
    }

    .pos-compact-shell.is-exchange-mode .pos-compact-panel--header {
        background: #fffbeb;
    }

    /* Thanh tab (nếu đang bật) cũng ăn màu — nó nằm trong khối đầu. */
    .pos-compact-shell.is-exchange-mode .pos-page-tabs {
        background: #fef3c7;
        border-color: #f6d488;
    }

    .pos-exchange-banner {
        display: flex;
        align-items: center;
        gap: 10px;
        margin-bottom: 6px;
        padding: 7px 12px;
        border: 1px solid #f59e0b;
        border-radius: 10px;
        background: #fef3c7;
        color: #92400e;
        font-size: 13px;
        line-height: 1.35;
    }

    .pos-exchange-banner__tag {
        flex-shrink: 0;
        padding: 3px 9px;
        border-radius: 999px;
        background: #d97706;
        color: #fff;
        font-size: 11px;
        font-weight: 800;
        letter-spacing: 0.04em;
        text-transform: uppercase;
    }

    .pos-exchange-banner__drop {
        flex-shrink: 0;
        margin-left: auto;
        padding: 5px 10px;
        border: 1px solid #d9a441;
        border-radius: 7px;
        background: #fff;
        color: #92400e;
        font-size: 12px;
        font-weight: 700;
        white-space: nowrap;
        cursor: pointer;
    }

    .pos-exchange-banner__drop:hover {
        background: #fde68a;
    }

    /* ═════════════════════════════════════════════════════════════════════
       MÀN QR HAI CỘT

       Trái: toàn bộ hình thức thanh toán để thu ngân soát lại lần cuối.
       Phải: mã QR cho khách quét.

       Khai class riêng thay vì ghép class Tailwind: bộ Tailwind của POS là bản
       build TĨNH, `max-w-4xl` và `md:grid-cols-2` không có sẵn trong đó — ghép
       vào thì trên màn hình không có tác dụng gì.
       ═════════════════════════════════════════════════════════════════════ */

    .pos-qr-modal__dialog {
        max-width: 940px;
    }

    .pos-qr-modal__cols {
        display: grid;
        grid-template-columns: minmax(0, 300px) minmax(0, 1fr);
        gap: 18px;
        align-items: start;
        text-align: left;
    }

    /* Màn hẹp (máy bàn nhỏ, cửa sổ thu nhỏ): xếp dọc, mã QR xuống dưới. */
    @media (max-width: 860px) {
        .pos-qr-modal__cols {
            grid-template-columns: minmax(0, 1fr);
        }
    }

    .pos-qr-modal__recap {
        border: 1px solid #dbe3ee;
        border-radius: 12px;
        background: #f8fafc;
        padding: 12px 14px;
    }

    .pos-qr-recap__title {
        margin-bottom: 8px;
        font-size: 11.5px;
        font-weight: 800;
        letter-spacing: 0.04em;
        text-transform: uppercase;
        color: #64748b;
    }

    .pos-qr-recap__row {
        display: flex;
        align-items: baseline;
        justify-content: space-between;
        gap: 10px;
        padding: 6px 0;
        border-bottom: 1px dashed #e2e8f0;
        font-size: 13px;
        color: #334155;
    }

    .pos-qr-recap__row:last-child {
        border-bottom: 0;
    }

    .pos-qr-recap__row--total {
        padding-bottom: 8px;
        border-bottom: 1px solid #cbd5e1;
        font-size: 14px;
        font-weight: 700;
        color: #0f172a;
    }

    /* Dòng khách ĐANG quét — tô lên để không lẫn với những dòng đã thu xong. */
    .pos-qr-recap__row.is-scanning {
        margin: 2px -8px;
        padding: 6px 8px;
        border-radius: 8px;
        background: #ecfeff;
        color: #0e7490;
    }

    .pos-qr-recap__flag {
        margin-left: 6px;
        padding: 1px 6px;
        border-radius: 999px;
        background: #06b6d4;
        color: #fff;
        font-size: 10px;
        font-style: normal;
        font-weight: 700;
        text-transform: uppercase;
        vertical-align: middle;
    }

    .pos-qr-recap__row--sum {
        margin-top: 6px;
        padding-top: 8px;
        border-top: 1px solid #cbd5e1;
        font-weight: 700;
    }

    .pos-qr-recap__row--sum.is-ok {
        color: #047857;
    }

    .pos-qr-recap__row--sum.is-off {
        color: #b91c1c;
    }

    /* ═════════════════════════════════════════════════════════════════════
       KHUNG NỘI DUNG TAB — MỘT Ô CỦA LƯỚI, KHÔNG PHẢI LỚP PHỦ

       Đây là chỗ chữa dứt điểm chuỗi lỗi "hộp thoại đặt sai chỗ": không còn
       toạ độ nào để tính. Khi xem tab thì hai khối bảng hàng / chân ẩn đi,
       khối này hiện lên chiếm chỗ, lưới tự chia phần còn lại.
       ═════════════════════════════════════════════════════════════════════ */

    .pos-page-tab-host {
        display: none;
        position: relative;
        min-height: 0;
        padding: 0;
        overflow: hidden;
    }

    body.pos-tab-viewing .pos-page-tab-host {
        display: block;
    }

    body.pos-tab-viewing .pos-compact-panel--table,
    body.pos-tab-viewing .pos-compact-panel--footer {
        display: none;
    }

    /*
     * Chỉ còn HAI ô hiện (đầu + nội dung tab) nên khai đúng hai hàng.
     * Ghim lại chiều cao: lúc này không còn "ba tầng không vừa khung" nữa —
     * bảng hàng và khối khách hàng đã ẩn — nên ghim là an toàn, và cần thiết
     * để khung iframe có chiều cao XÁC ĐỊNH (height:100% của một hàng cao
     * `auto` sẽ ra 0, trang con biến mất).
     */
    body.pos-tab-viewing #pos-tailwind-app {
        height: 98vh;
    }

    body.pos-tab-viewing .pos-compact-shell {
        height: 100%;
        overflow: hidden;
    }

    body.pos-tab-viewing .pos-compact-shell__grid {
        height: 100%;
        grid-template-rows: auto minmax(0, 1fr);
    }

    .pos-page-tab-host__frame {
        display: none;
        width: 100%;
        height: 100%;
        border: 0;
        background: #fff;
    }

    .pos-page-tab-host__frame.is-active {
        display: block;
    }

    .pos-page-tab-host__loading {
        position: absolute;
        inset: 0;
        /* Trên các iframe: chúng được chèn SAU nên mặc định vẽ đè lên. */
        z-index: 2;
        display: flex;
        align-items: center;
        justify-content: center;
        background: rgba(255, 255, 255, 0.9);
        color: #000;
        font-size: 12px;
        font-weight: 700;
        letter-spacing: 0.04em;
        text-transform: uppercase;
    }

    .pos-compact-page-modal__loading {
        position: absolute;
        inset: 0;
        display: flex;
        align-items: center;
        justify-content: center;
        background: rgba(255, 255, 255, 0.82);
        color: #000;
        font-size: 12px;
        font-weight: 700;
        letter-spacing: 0.04em;
        text-transform: uppercase;
    }

    .pos-search-modal-row {
        cursor: pointer;
    }

    /* Hover: thắng zebra stripe (nth-of-type even) trên mọi dòng */
    .pos-compact-table--search tbody tr.pos-search-modal-row.is-active td,
    .pos-compact-table--search tbody tr.pos-search-modal-row:hover td {
        background: #d9e8fb !important;
    }

    /* Dòng đang chọn bằng phím mũi tên ↑↓ — nổi bật để dễ theo dõi khi lướt nhanh.
       Dùng .pos-compact-table--search để thắng zebra stripe (nth-of-type even). */
    .pos-compact-table--search tbody tr.pos-search-modal-row.is-highlighted td {
        background: #bfdbfe !important;
        box-shadow: inset 3px 0 0 0 #2563eb;
    }

    .pos-compact-table--search tbody tr.pos-search-modal-row.is-highlighted td:first-child {
        font-weight: 700;
    }

    /* Dòng đã tick chọn (chọn nhiều) — giữ ưu tiên hiển thị */
    .pos-compact-table--search tbody tr.pos-search-modal-row.is-selected td {
        background: #dbeafe !important;
    }

    .pos-compact-table--search tbody tr.pos-search-modal-row.is-selected.is-highlighted td {
        background: #bfdbfe !important;
    }

    @keyframes pos-compact-cart-flash-anim {
        0% {
            background: #d9fbe8;
            box-shadow: inset 0 0 0 999px rgba(34, 197, 94, 0.12);
        }

        55% {
            background: #c2f3d8;
            box-shadow: inset 0 0 0 999px rgba(34, 197, 94, 0.18);
        }

        100% {
            background: transparent;
            box-shadow: inset 0 0 0 999px rgba(34, 197, 94, 0);
        }
    }

    /* ══════════════════════════════════════════════════════════════════════
       MÁY BÀN CỬA SỔ HẸP (≤ 1439px) — ĐỪNG CẮT, CHO CUỘN
       ──────────────────────────────────────────────────────────────────────
       Cả bộ luật responsive bên dưới viết theo một giả định nay không còn
       đúng: "dưới 1024px thì đã nhảy sang giao diện điện thoại rồi". Từ khi
       phép đo khổ màn xét thêm điều kiện MÁY CHẠM (xem do-kho-man.php), máy
       bàn kéo hẹp tới đâu cũng ở lại bản máy bàn — nên bản máy bàn phải tự lo
       hết mọi bề ngang.

       ── VỠ Ở ĐÂU ──────────────────────────────────────────────────────────

       Khung POS bị khoá cứng: #pos-tailwind-app cao 98vh, .pos-compact-shell
       cao 100% của nó và `overflow: hidden`. Ba tầng bên trong — đầu / bảng
       hàng / khối khách hàng — chia nhau đúng ngần ấy chỗ.

       Cửa sổ hẹp lại thì phần ĐẦU cao lên (6 ô thông tin phiếu dồn từ 1 hàng
       thành 2–3 hàng). Cộng với cửa sổ thường cũng thấp đi, tổng ba tầng vượt
       98vh → `overflow: hidden` CẮT PHĂNG tầng dưới cùng, không sinh thanh
       cuộn, không báo gì. Khối khách hàng biến mất mà nhìn không hiểu vì sao.

       ── SỬA ───────────────────────────────────────────────────────────────

       Ở khổ này, thôi ghim ba tầng: cho khung cao theo nội dung và để TRANG
       cuộn. Đúng cách mà nhánh ≤1024px đã làm từ trước — ở đây chỉ nới cùng
       cách xử lý đó lên tới 1439px, chứ không nghĩ ra cách thứ hai.

       Màn ≥1440px giữ nguyên kiểu ghim (đầu và khối khách hàng đứng yên, chỉ
       bảng hàng cuộn) — ở đó chỗ luôn đủ, mà ghim thì bán nhanh hơn.
       ══════════════════════════════════════════════════════════════════════ */
    @media (max-width: 1439px) {
        #pos-tailwind-app {
            height: auto;
            min-height: 98vh;
        }

        .pos-compact-shell {
            height: auto;
            min-height: 98vh;
            /* Không còn gì để cắt nữa: khung đã cao bằng nội dung. Để `hidden`
               thì mấy hộp thả xuống (chọn khách, gợi ý hàng) lại bị xén. */
            overflow: visible;
        }

        .pos-compact-shell__grid {
            height: auto;
            /* Sàn 320px cho vùng bảng hàng: giỏ trống mà vùng bảng co về 0 thì
               khối khách hàng dính luôn vào phần đầu, nhìn như trang lỗi. Cùng
               con số mà nhánh ≤1024px đang dùng. */
            grid-template-rows: auto minmax(320px, 1fr) auto;
        }

        /*
         * ─── HẠ SÀN CỨNG CỦA LƯỚI KHÁCH HÀNG ─────────────────────────────
         *
         * Bản gốc khai `minmax(260px, …) minmax(420px, …)` — cộng cả khe là
         * 692px KHÔNG CO ĐƯỢC. Mà nhánh >1279px lại chừa cứng 322px bên phải
         * cho thẻ thanh toán nổi, nên màn 1366 chỉ còn 69px dự phòng: thêm một
         * thanh cuộn dọc hay một tiện ích nổi bên phải là tràn, rồi bị xén.
         *
         * Hạ xuống 220/320 (=552px) là có thêm 140px thở. Vẫn đủ rộng: ô tìm
         * khách 220px chứa vừa số điện thoại 10 số, bốn ô thông tin ở 320px
         * vẫn xếp được hai cột.
         */
        .pos-compact-customer__grid {
            grid-template-columns: minmax(220px, 1.1fr) minmax(320px, 2.2fr);
        }
    }

    @media (max-width: 1279px) {
        .pos-compact-shell {
            padding: 6px;
        }

        .pos-compact-shell__grid {
            gap: 6px;
        }

        .pos-compact-panel {
            border-radius: 12px;
        }

        .pos-compact-panel--header {
            grid-template-columns: minmax(0, 1fr);
            gap: 6px;
            padding: 6px 8px;
        }

        .pos-compact-brand__title {
            font-size: 13px;
        }

        .pos-compact-header-main {
            gap: 8px;
        }

        .pos-compact-menu {
            gap: 4px;
            padding: 3px 4px 4px;
        }

        .pos-compact-menu__btn {
            font-size: 10px;
            padding: 5px 7px;
            gap: 5px;
        }

        .pos-compact-toolbar {
            grid-template-columns: minmax(90px, 0.55fr) minmax(0, 1.6fr);
            gap: 8px;
        }

        .pos-compact-searchbox__input {
            min-height: 38px;
            font-size: 14px;
            padding: 6px 40px 6px 10px;
        }

        .pos-compact-searchbox__icon {
            width: 28px;
            height: 28px;
        }

        .pos-compact-meta-grid {
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 6px;
        }

        .pos-compact-field__label {
            margin-bottom: 5px;
        }

        .pos-compact-input,
        .pos-compact-textarea,
        .pos-compact-searchbox__input {
            font-size: 11px;
        }

        .pos-compact-input,
        .pos-compact-textarea {
            min-height: 31px;
            padding: 6px 8px;
        }

        /* Dưới 1280px không đủ chỗ chừa cho thẻ nổi bên phải: trả nó về
           luồng thường, footer quay lại 2 cột như cũ. */
        .pos-compact-panel--footer {
            grid-template-columns: minmax(0, 1fr) 280px;
            gap: 8px;
            padding: 8px;
        }

        .pos-compact-customer__grid {
            grid-template-columns: minmax(180px, 1.1fr) minmax(0, 1.6fr) 170px;
            gap: 8px;
        }

        .pos-compact-customer__main {
            grid-template-columns: minmax(0, 1fr);
        }

        .pos-compact-customer__details {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }

        .pos-compact-summary {
            grid-template-columns: minmax(0, 1fr) 200px;
            gap: 8px;
        }

        .pos-compact-summary__totals {
            position: static;
            width: auto;
            padding: 8px;
            box-shadow: none;
            border-color: var(--pos-c-border);
        }

        .pos-compact-textarea {
            min-height: 92px;
        }
    }

    @media (max-width: 1024px) {
        .pos-compact-shell {
            height: auto;
            min-height: 100dvh;
            padding: 5px;
        }

        .pos-compact-shell__grid {
            grid-template-rows: auto minmax(320px, 1fr) auto;
            gap: 5px;
        }

        .pos-compact-panel--header {
            grid-template-columns: minmax(0, 1fr);
            gap: 4px;
            padding: 6px;
        }

        .pos-compact-brand__title {
            font-size: 12px;
            line-height: 1.2;
        }

        .pos-compact-menu {
            border-radius: 8px;
        }

        .pos-compact-menu__btn {
            font-size: 9.5px;
            padding: 7px 8px;
            min-height: 32px;
        }

        .pos-compact-header-main {
            gap: 6px;
        }

        .pos-compact-toolbar {
            grid-template-columns: minmax(90px, 0.55fr) minmax(0, 1.6fr);
            align-items: end;
        }

        .pos-compact-meta-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr));
            align-items: end;
        }

        .pos-compact-customer__grid {
            grid-template-columns: minmax(0, 1.15fr) minmax(260px, 0.85fr);
            grid-template-areas: "main details";
            align-items: start;
        }

        .pos-compact-customer__main,
        .pos-compact-customer__details {
            gap: 6px;
        }

        .pos-compact-panel--footer {
            grid-template-columns: 1fr;
            gap: 8px;
            align-items: stretch;
        }

        .pos-compact-customer {
            min-width: 0;
        }

        .pos-compact-customer__main {
            grid-area: main;
        }

        .pos-compact-customer__details {
            grid-area: details;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            align-content: start;
        }

        .pos-compact-summary {
            grid-template-columns: minmax(0, 1fr) 220px;
            gap: 8px;
            align-content: start;
            align-items: end;
        }

        .pos-compact-customer__actions--inline {
            grid-template-columns: repeat(3, minmax(0, 1fr));
        }

        .pos-compact-summary__totals {
            gap: 6px;
        }

        .pos-compact-summary>.pos-compact-field {
            min-width: 0;
        }

        .pos-compact-panel--table {
            min-height: 320px;
        }

        .pos-compact-table-wrap {
            padding: 4px 6px 0;
        }

        .pos-compact-table-footer-wrap {
            padding: 0 6px 6px;
        }

        .pos-compact-customer-search__input {
            height: 38px !important;
        }

        .pos-compact-customer-action,
        .pos-compact-submit {
            min-height: 36px;
            padding-top: 7px;
            padding-bottom: 7px;
        }

        .pos-compact-summary__line--grand {
            min-height: 38px;
            padding: 8px 10px;
        }

        .pos-compact-textarea {
            min-height: 88px;
        }
    }

    @media (max-width: 767px) {
        .pos-compact-shell {
            padding: 4px;
            height: auto;
            min-height: auto;
        }

        .pos-compact-shell__grid {
            grid-template-rows: auto minmax(300px, 42vh) auto;
            gap: 4px;
            height: auto;
        }

        .pos-compact-panel {
            border-radius: 10px;
        }

        .pos-compact-panel--header,
        .pos-compact-panel--footer {
            padding: 6px;
        }

        .pos-compact-brand {
            justify-content: center;
        }

        .pos-compact-brand__title {
            font-size: 14px;
        }

        .pos-compact-menu {
            padding-bottom: 6px;
        }

        .pos-compact-searchbox__input {
            min-height: 36px;
            font-size: 13px;
        }

        .pos-compact-toolbar {
            grid-template-columns: 1fr;
        }

        .pos-compact-meta-grid,
        .pos-compact-customer__grid,
        .pos-compact-summary {
            grid-template-columns: 1fr;
        }

        .pos-compact-meta-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }

        .pos-compact-customer__details {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }

        .pos-compact-customer__actions--inline {
            grid-template-columns: 1fr;
        }

        .pos-compact-customer__grid {
            grid-template-areas:
                "main"
                "details"
                "staff";
        }

        .pos-compact-panel--footer {
            grid-template-columns: 1fr;
            align-content: start;
            min-height: fit-content;
        }

        .pos-compact-tabs {
            flex-direction: column;
            align-items: stretch;
            gap: 6px;
            padding: 6px 6px 0;
        }

        .pos-compact-tabs__actions {
            display: flex;
            justify-content: flex-end;
            flex-wrap: wrap;
            gap: 8px;
        }

        .pos-compact-customer-search__input {
            height: 38px !important;
        }

        .pos-compact-summary__line--grand,
        .pos-compact-submit,
        .pos-compact-customer-action {
            min-height: 40px;
        }

        .pos-compact-customer-action {
            padding-top: 8px;
            padding-bottom: 8px;
        }
    }

    @media (max-width: 480px) {
        .pos-compact-menu__btn {
            font-size: 9px;
            padding: 4px 6px;
        }

        .pos-compact-menu__icon {
            width: 12px;
            height: 12px;
            flex-basis: 12px;
        }


        .pos-compact-input,
        .pos-compact-textarea {
            min-height: 30px;
            padding: 5px 7px;
        }

        .pos-compact-search-dropdown {
            max-width: calc(100vw - 10px);
        }
    }
    </style>

    <?php wp_head(); ?>
    <style>
    /* Override WordPress block theme font-size injection (Twenty Twenty-Five sets body to ~22px via theme.json) */
    /* html { font-size: 16px !important; } */
    body {
        font-size: 0.75rem !important;
    }
    </style>

    <?php
    /*
     * Dọn cách bày cho MÁY BÀN khi cửa sổ bị kéo hẹp (1025–1279px).
     *
     * Nạp sau wp_head() để nằm cuối thứ tự áp dụng, đè được mấy luật
     * @media (max-width: 1279px) khai ở đầu tệp. Lý do và phạm vi viết
     * đủ trong chính tệp partial.
     */
    $tgs_pc_hep = TMDPOS_PLUGIN_PATH . 'templates/front/partials/pc-man-hep.php';
    if (file_exists($tgs_pc_hep)) {
        include $tgs_pc_hep;
    }
    ?>
</head>

<body class="bg-blue-gray-50 pos-splash-active<?php
    /*
     * KHỔ MÀN của máy đang mở, in thành class để CSS neo vào được.
     *
     * Cần vì có những chỉnh chỉ đúng cho MÁY BÀN: điện thoại và máy tính bảng
     * đã có bản bày riêng tự áp theo cookie đo khổ, chồng luật của máy bàn lên
     * là hỏng bản của chúng. Chỉ @media không phân biệt được — một cửa sổ máy
     * bàn kéo hẹp và một máy tính bảng nằm ngang cùng rơi vào một khoảng px.
     *
     * Không có cookie thì device_band() trả 'pc' (mặc định an toàn: máy quầy là
     * số đông), và partial đo khổ ngay đầu trang sẽ ghi cookie rồi tải lại.
     */
    if (class_exists('TGS_POS_Shop_Theme')) {
        // Dịp Tết: lần đầu shop mở màn POS → tự áp giao diện Mèo Thần Tài (1 lần), sau đó
        // tôn trọng lựa chọn shop đã đổi. Gọi TRƯỚC khi resolve theme để lần đầu hiện Mèo ngay.
        TGS_POS_Shop_Theme::maybe_seed_meo_default();
        echo ' pos-ux-' . esc_attr(TGS_POS_Shop_Theme::device_band());
    }

    /*
     * Class giao diện gắn CẢ Ở BODY, không chỉ ở khung POS.
     *
     * Các hộp thoại (chọn khuyến mãi, trang con, hoá đơn…) được in ở gốc trang,
     * NGOÀI khung .pos-compact-shell — nên CSS của giao diện bọc trong class của
     * khung không với tới được. Giao diện điện thoại cần chỉnh cả mấy hộp thoại
     * đó (bảng 10 cột trong hộp chọn khuyến mãi tràn hết màn), nên cần một mốc
     * neo ở ngoài cùng.
     *
     * Đặt tên khác class của khung (pos-theme-mobile ≠ pos-shop-theme--mobile)
     * để mấy luật viết cho khung không vô tình ăn xuống cả trang.
     */
    if (class_exists('TGS_POS_Shop_Theme')) {
        /*
         * Lấy từ SHELL_CLASS, không lấy từ khoá giao diện.
         *
         * Khoá là 'dien_thoai' còn class của khung là 'pos-shop-theme--mobile'
         * — hai tên khác nhau. Lấy theo khoá thì body thành pos-theme-dien-thoai
         * trong khi CSS viết cho pos-theme-mobile: không rule nào ăn, mà cũng
         * chẳng có lỗi nào báo. Đã dính đúng vậy một lần.
         */
        $tgs_body_shell_class = (string) (TGS_POS_Shop_Theme::active()['shell_class'] ?? '');
        // Khung có thể mang nhiều class (bản máy tính bảng mang cả hai) — in đủ
        foreach (preg_split('/\s+/', trim($tgs_body_shell_class)) as $tgs_body_one) {
            $tgs_body_theme_slug = str_replace('pos-shop-theme--', '', (string) $tgs_body_one);
            if ($tgs_body_theme_slug !== '') {
                echo ' pos-theme-' . esc_attr($tgs_body_theme_slug);
            }
        }
    }

    /*
     * Luồng màn chạm bản 2 gắn class riêng ở body — các hộp thoại dùng chung
     * (chọn lô, kiểm giỏ, cổng thuế) in ở gốc trang, ngoài khung POS, nên CSS
     * bọc trong class của khung không với tới chúng.
     */
    if (class_exists('TGS_POS_Mobile_V2') && TGS_POS_Mobile_V2::is_active()) {
        echo ' ' . esc_attr(TGS_POS_Mobile_V2::body_class());
    }
?>" x-data="initPosApp()" x-init="init();<?php
    /*
     * ─── VÌ SAO mobileFlowInit() PHẢI GỌI Ở ĐÂY ────────────────────────────
     *
     * Trang này chạy Alpine 2.8.2, KHÔNG phải Alpine 3. Ở bản 2, `x-init` chỉ
     * được đọc từ đúng thẻ mang `x-data` — nó không nằm trong danh sách chỉ thị
     * mà Alpine quét trên các thẻ con (xem regex chỉ thị trong alpine.min.js:
     * on|bind|data|text|html|model|if|for|show|cloak|transition|ref|spread —
     * không có init).
     *
     * Nên `x-init` viết trên một thẻ con là CHẾT LẶNG: không chạy, không lỗi,
     * không dấu vết. Mấy lời gọi x-init trên thẻ con ở file này cũng đang chết
     * y như vậy.
     *
     * Nối vào đây là chỗ duy nhất chắc chắn chạy. Có dấu chấm phẩy trước nên
     * hai lời gọi tách bạch; Alpine 2 gói cả chuỗi trong một hàm nên viết nhiều
     * câu lệnh là hợp lệ.
     */
    if (class_exists('TGS_POS_Mobile_V2') && TGS_POS_Mobile_V2::is_active()) {
        echo 'mobileFlowInit();';
    }
?>" x-on:tgs-pos-sell-next.window="applySellNextCustomer($event.detail)"
    x-on:tgs-pos-exchange-start.window="startPendingExchangeReturn($event.detail)"
    x-on:tgs-pos-settings-saved.window="handleSettingsSaved()">

    <?php
    /*
     * DO KHỔ MÀN NGAY ĐẦU TRANG.
     *
     * Đặt ở đây, trước mọi khối có chữ, để lần đầu một máy mở bằng điện
     * thoại thì nó tải lại sớm nhất có thể, không kịp bày ra một màn sản phẩm
     * theo kiểu máy bàn rồi mới giật.
     *
     * $reload = true: đây đúng là màn có markup đổi theo khổ.
     */
    if (class_exists('TGS_POS_Shop_Theme')) {
        TGS_POS_Shop_Theme::render_device_probe(true);
    }
    ?>

    <?php
    /*
     * HỘP HỎI CÁCH BÀY MÀN BÁN HÀNG — chỉ hiện đúng một lần, chỉ trên máy bàn,
     * chỉ khi shop chưa từng trả lời. Tự im trong mọi trường hợp còn lại.
     *
     * In NGAY SAU khối đo khổ màn, trước mọi thứ khác: nó là câu hỏi chặn đường
     * vào phần mềm, mà đo khổ màn lại là điều kiện để biết có nên hỏi hay không.
     *
     * Đặt ở đây cũng có nghĩa nó nằm NGOÀI mọi khung của hai giao diện — hộp
     * dựng bằng CSS thuần, không mượn một class nào của Tailwind hay của luồng
     * màn chạm, nên bày giống hệt nhau ở cả hai bên.
     */
    if (class_exists('TGS_POS_PC_UX_Choice')) {
        TGS_POS_PC_UX_Choice::render();
    }
    ?>

    <?php
    /*
     * Giao diện màn chờ có nhiều mẫu (mặc định / Trung Thu / …). Đổi mẫu ở
     * templates/front/partials/splash/splash-config.php — chỉ một hằng số.
     * Phần bán hàng phía dưới không liên quan gì tới khối này.
     */
    include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/splash/splash-config.php';
    $pos_splash_theme = tgs_pos_splash_active_theme();
    ?>

    <div id="pos-startup-splash" class="<?php echo esc_attr($pos_splash_theme['wrap_class']); ?>" role="status"
        aria-live="polite" aria-label="Đang tải hệ thống POS">

        <?php tgs_pos_splash_render_theme_assets($pos_splash_theme); ?>

        <!-- Khối tròn trang trí nền -->
        <div class="pos-splash__decor pos-splash__decor--1"></div>
        <div class="pos-splash__decor pos-splash__decor--2"></div>
        <div class="pos-splash__decor pos-splash__decor--3"></div>

        <div class="pos-splash__panel">
            <!-- Logo + tiêu đề -->
            <div class="pos-splash__brand">
                <img class="pos-splash__logo" src="<?php echo esc_url($store_logo ?: $startup_logo); ?>"
                    alt="Logo cửa hàng">
            </div>
            <h1 class="pos-splash__title"><?php echo esc_html($pos_splash_theme['title']); ?></h1>
            <p class="pos-splash__subtitle"><?php echo esc_html($pos_splash_theme['subtitle']); ?></p>
            <p class="pos-splash__subtitle-sm"><?php echo esc_html($pos_splash_theme['subtitle_sm']); ?></p>

            <!-- 4 thẻ trạng thái -->
            <div class="pos-splash__cards">
                <div class="pos-splash__card" data-splash-card="products">
                    <div class="pos-splash__card-icon">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path
                                d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z" />
                            <polyline points="3.27 6.96 12 12.01 20.73 6.96" />
                            <line x1="12" y1="22.08" x2="12" y2="12" />
                        </svg>
                        <span class="pos-splash__card-check"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                stroke-width="3">
                                <polyline points="20 6 9 17 4 12" />
                            </svg></span>
                    </div>
                    <div class="pos-splash__card-text">
                        <span class="pos-splash__card-title">Đang tải sản phẩm</span>
                        <span class="pos-splash__card-sub" data-splash-count>Đang chuẩn bị...</span>
                    </div>
                </div>

                <div class="pos-splash__card" data-splash-card="stock">
                    <div class="pos-splash__card-icon">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path
                                d="M20 7h-4V3H8v4H4a1 1 0 0 0-1 1v12a1 1 0 0 0 1 1h16a1 1 0 0 0 1-1V8a1 1 0 0 0-1-1z" />
                        </svg>
                        <span class="pos-splash__card-check"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                stroke-width="3">
                                <polyline points="20 6 9 17 4 12" />
                            </svg></span>
                    </div>
                    <div class="pos-splash__card-text">
                        <span class="pos-splash__card-title">Kiểm tra tồn kho</span>
                        <span class="pos-splash__card-sub">Đồng bộ dữ liệu</span>
                    </div>
                </div>

                <div class="pos-splash__card" data-splash-card="price">
                    <div class="pos-splash__card-icon">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z" />
                            <line x1="7" y1="7" x2="7.01" y2="7" />
                        </svg>
                        <span class="pos-splash__card-check"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                stroke-width="3">
                                <polyline points="20 6 9 17 4 12" />
                            </svg></span>
                    </div>
                    <div class="pos-splash__card-text">
                        <span class="pos-splash__card-title">Đang cập nhật giá</span>
                        <span class="pos-splash__card-sub" data-splash-count-price>Đang chuẩn bị...</span>
                    </div>
                </div>

                <div class="pos-splash__card" data-splash-card="optimize">
                    <div class="pos-splash__card-icon">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <circle cx="12" cy="12" r="3" />
                            <path
                                d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z" />
                        </svg>
                        <span class="pos-splash__card-check"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                stroke-width="3">
                                <polyline points="20 6 9 17 4 12" />
                            </svg></span>
                    </div>
                    <div class="pos-splash__card-text">
                        <span class="pos-splash__card-title">Đang tối ưu hệ thống</span>
                        <span class="pos-splash__card-sub" data-splash-optimize>Sắp hoàn tất</span>
                    </div>
                </div>
            </div>

            <!-- Thanh tiến trình -->
            <div class="pos-splash__progress-row">
                <span id="pos-startup-progress-text" class="pos-splash__progress-hint">Đang tải dữ liệu...</span>
                <span id="pos-startup-progress-label" class="pos-splash__percent">0%</span>
            </div>
            <div class="pos-splash__progress-track">
                <div id="pos-startup-progress-bar" class="pos-splash__progress-bar"></div>
            </div>

            <!-- Lời cảm ơn -->
            <div class="pos-splash__thanks">
                <span class="pos-splash__thanks-emoji"><?php echo esc_html($pos_splash_theme['thanks_emoji']); ?></span>
                <div class="pos-splash__thanks-text">
                    <strong><?php echo esc_html($pos_splash_theme['thanks_title']); ?></strong>
                    <span><?php echo esc_html($pos_splash_theme['thanks_text']); ?></span>
                </div>
            </div>

            <!-- Footer 4 mục -->
            <div class="pos-splash__footer">
                <div class="pos-splash__foot-item">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z" />
                    </svg>
                    <div><strong>Bảo mật tuyệt đối</strong><span>Dữ liệu luôn được bảo vệ</span></div>
                </div>
                <div class="pos-splash__foot-item">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M18 10h-1.26A8 8 0 1 0 9 20h9a5 5 0 0 0 0-10z" />
                    </svg>
                    <div><strong>Đồng bộ realtime</strong><span>Cập nhật tức thì</span></div>
                </div>
                <div class="pos-splash__foot-item">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <circle cx="12" cy="12" r="10" />
                        <polyline points="12 6 12 12 16 14" />
                    </svg>
                    <div><strong>Hiệu suất vượt trội</strong><span>Nhanh chóng & ổn định</span></div>
                </div>
                <div class="pos-splash__foot-item">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M3 18v-6a9 9 0 0 1 18 0v6" />
                        <path
                            d="M21 19a2 2 0 0 1-2 2h-1a2 2 0 0 1-2-2v-3a2 2 0 0 1 2-2h3zM3 19a2 2 0 0 0 2 2h1a2 2 0 0 0 2-2v-3a2 2 0 0 0-2-2H3z" />
                    </svg>
                    <div><strong>Hỗ trợ 24/7</strong><span>Luôn sẵn sàng đồng hành</span></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Main Container -->
    <div id="pos-tailwind-app" class="hide-print flex h-screen antialiased text-blue-gray-800">

        <?php
        /*
         * ═══════════════════════════════════════════════════════════════════
         * NGÃ RẼ DUY NHẤT GIỮA MÀN MÁY BÀN VÀ LUỒNG MÀN CHẠM BẢN 2
         * ═══════════════════════════════════════════════════════════════════
         *
         * THAY thân màn, không CỘNG THÊM. Để cả hai cùng nằm trong DOM thì:
         *   - hai ô mang id="barcode-search-input" cùng sống, máy quét bắn vào
         *     ô đang ẩn và không ai hiểu vì sao quét không ăn;
         *   - trình duyệt vẫn tải ảnh sản phẩm của phần đang ẩn;
         *   - trang nặng gấp đôi trên đúng thiết bị yếu nhất.
         *
         * Mọi hộp thoại dùng chung phía dưới (chọn lô, chọn HSD, kiểm giỏ,
         * hoá đơn, cổng thuế) NẰM NGOÀI ngã rẽ này — cả hai luồng dùng chung,
         * đúng một bản.
         *
         * Bật/tắt: option tgs_pos_mobile_v2. Xem includes/class-tgs-pos-mobile-v2.php.
         */
        $tgs_mobile_v2 = class_exists('TGS_POS_Mobile_V2') && TGS_POS_Mobile_V2::is_active();

        if ($tgs_mobile_v2) {
            TGS_POS_Mobile_V2::screen('css');
            TGS_POS_Mobile_V2::render();
        }
        ?>

        <?php if ($is_compact_layout && !$tgs_mobile_v2) : ?>
        <?php
        /*
         * Giao diện bán hàng của site này. Class gắn ở khung ngoài cùng, mọi CSS
         * của giao diện đều nằm dưới class đó — tắt giao diện là sạch hoàn toàn.
         * Site để mặc định thì $tgs_shop_theme_class rỗng và không nạp thêm gì.
         */
        $tgs_shop_theme = class_exists('TGS_POS_Shop_Theme') ? TGS_POS_Shop_Theme::active() : [];
        $tgs_shop_theme_class = trim((string) ($tgs_shop_theme['shell_class'] ?? ''));

        /*
         * CHỈ giao diện điện thoại mới in ảnh sản phẩm vào bảng gợi ý.
         *
         * Quyết định ở PHP chứ không bằng CSS `display:none`, vì lý do đã ghi ở
         * khối tìm kiếm bản cũ: danh sách kết quả nằm trong x-show nên Alpine
         * VẪN dựng DOM khi đang ẩn — mỗi phím gõ là trình duyệt tải ảnh cho toàn
         * bộ kết quả, mà ảnh nằm trên domain khác nên phần lớn trả về
         * ERR_BLOCKED. Ẩn bằng CSS thì vẫn tải; không in ra thì mới thật sự
         * không tải.
         *
         * Trên khổ điện thoại thì đổi lại: một hàng chữ trơn giữa mấy con số
         * rất khó phân biệt hàng, có ảnh mới nhận ra nhanh. Kèm loading="lazy"
         * nên lúc bảng gợi ý còn đóng cũng không tải ảnh nào.
         */
        /*
         * Bật cho MỌI giao diện màn chạm, không riêng điện thoại.
         *
         * Bản máy tính bảng mang cả hai class (xem TGS_POS_Shop_Theme::themes)
         * vì nó là bản điện thoại nới rộng — nên phần markup riêng của màn chạm
         * ở dưới cũng phải in ra cho nó. So sánh bằng dấu === như bản trước thì
         * chuỗi hai class không khớp, tablet mất sạch khối gập, ảnh sản phẩm,
         * thẻ nhân viên và ô Hình thức TT trong dải tiền.
         */
        $tgs_touch_theme = (strpos(' ' . $tgs_shop_theme_class . ' ', ' pos-shop-theme--mobile ') !== false);

        // Riêng máy tính bảng: màn rộng nên vài khối được mở sẵn, không gập
        $tgs_tablet_theme = (strpos(' ' . $tgs_shop_theme_class . ' ', ' pos-shop-theme--tablet ') !== false);

        /*
         * BA KHỐI GẬP LẠI TRÊN ĐIỆN THOẠI.
         *
         * Màn điện thoại cao chưa tới 700px. Menu 6 nhóm, 5 ô thông tin phiếu và
         * 6 ô thông tin khách chiếm gần trọn màn, đẩy giỏ hàng — thứ nhân viên
         * nhìn nhiều nhất — xuống dưới đáy. Mà mấy khối đó mở ra thì chỉ dùng
         * vài giây rồi thôi.
         *
         * Nên bọc bằng <details>: mặc định đóng, chạm vào mới mở. Dùng thẻ HTML
         * sẵn có chứ không viết JS đóng/mở — không thêm một dòng logic nào, và
         * bấm được cả khi JS chưa kịp chạy.
         *
         * CHỈ in cho giao diện điện thoại. Giao diện PC không sinh thêm thẻ nào.
         */
        /*
         * $hint_html_tablet — dòng tóm tắt SỐNG, chỉ dùng cho máy tính bảng.
         *
         * Khối vẫn gập như cũ để tiết kiệm chỗ, nhưng lúc đóng thì đầu khối
         * hiện luôn mấy giá trị cần liếc (số phiếu · ngày · ca) thay vì mấy chữ
         * mô tả suông. Không phải mở ra mới biết mình đang ghi vào phiếu nào.
         *
         * Chỉ bật trên máy tính bảng: khổ 390px của điện thoại không đủ chỗ, mã
         * phiếu bị cắt còn "CNTESTAA0…", ngày cụt, ca cụt — đã thử và bỏ.
         *
         * Tham số này in NGUYÊN VĂN nên chỉ được truyền markup do chính file
         * này viết ra, không bao giờ truyền dữ liệu người dùng nhập vào.
         */
        $tgs_fold_open = static function ($label, $hint = '', $hint_html_tablet = '') use (
            $tgs_touch_theme,
            $tgs_tablet_theme
        ) {
            if (!$tgs_touch_theme) {
                return;
            }

            if ($tgs_tablet_theme && $hint_html_tablet !== '') {
                $tom_tat = '<span class="pos-m-fold__hint pos-m-fold__hint--live">' . $hint_html_tablet . '</span>';
            } elseif ($hint !== '') {
                $tom_tat = '<span class="pos-m-fold__hint">' . esc_html($hint) . '</span>';
            } else {
                $tom_tat = '';
            }

            echo '<details class="pos-m-fold"><summary class="pos-m-fold__head">'
                . '<span class="pos-m-fold__label">' . esc_html($label) . '</span>'
                . $tom_tat
                . '</summary><div class="pos-m-fold__body">';
        };

        $tgs_fold_close = static function () use ($tgs_touch_theme) {
            if ($tgs_touch_theme) {
                echo '</div></details>';
            }
        };
        if (class_exists('TGS_POS_Shop_Theme')) {
            TGS_POS_Shop_Theme::render();
        }
        ?>
        <?php
        /*
         * Dựng sẵn khối thẻ nhân viên vào biến, để bên dưới in ra đúng chỗ theo
         * từng giao diện (xem chú thích ở chỗ in).
         */
        ob_start();
        include TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-compact-account.php';
        ?>
        <?php $tgs_account_html = ob_get_clean(); ?>

        <div class="pos-compact-shell flex-1 min-w-0 h-full<?php echo $tgs_shop_theme_class ? ' ' . esc_attr($tgs_shop_theme_class) : ''; ?>"
            :class="getPosShellClass()">
            <div class="pos-compact-shell__grid">
                <section class="pos-compact-panel pos-compact-panel--header">
                    <!--
                        LOGO + TÊN SHOP VÀ MENU CHUNG MỘT HÀNG — gọn màn hình, để
                        hàng "Lý do xuất…" nằm ngay dưới. Thẻ nhân viên tự đẩy sát
                        phải trong .pos-compact-menu (margin-left: auto sẵn có).
                    -->
                    <div class="pos-compact-top-row">
                        <div class="pos-compact-brand">
                            <img src="<?php echo esc_url($store_logo ?: $startup_logo); ?>" alt="Logo"
                                class="pos-compact-brand__logo">
                            <h1 class="pos-compact-brand__title"><?php echo esc_html($store_name); ?></h1>

                            <?php
                            // Giao diện điện thoại: thẻ nhân viên nằm ngay cạnh tên shop
                            if ($tgs_touch_theme) {
                                echo $tgs_account_html;
                            }
                            ?>
                        </div>

                        <?php $tgs_fold_open('Menu chức năng', 'chạm để mở'); ?>
                        <?php
                        /*
                         * Thanh menu tách ra file riêng — "Chế độ bán hàng có hình
                         * ảnh" trên máy bàn dùng lại đúng thanh này.
                         */
                        include TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-compact-menu.php';
                        ?>
                        <?php $tgs_fold_close(); ?>
                    </div>

                    <!--
                        THANH TAB — ngay dưới menu, trên phần "Lý do xuất…".

                        Menu ở trên đứng yên nên mở thêm trang không phải rời
                        trang đang xem. Nội dung do JS vẽ; màn chạm không bật
                        (body không có class .pos-has-page-tabs).
                    -->
                    <div id="pos-page-tabs" class="pos-page-tabs"
                        data-pinned-label="Quản lý giao dịch thanh toán"
                        data-pinned-url="<?php echo esc_url(home_url('pos-vietinbank-transactions')); ?>">
                        <?php /* Chỉ dải này cuộn ngang; nút bên phải đứng yên. */ ?>
                        <div id="pos-page-tabs-strip" class="pos-page-tabs__strip"></div>
                        <button type="button" id="pos-page-tabs-close-all" class="pos-page-tabs__action"
                            title="Đóng mọi trang, giữ lại Bán hàng và Quản lý giao dịch thanh toán"
                            style="display:none;">Đóng hết</button>
                    </div>

                    <div class="pos-compact-header-main">
                        <!--
                            TẤT CẢ VÀO CHUNG MỘT HÀNG theo yêu cầu: Lý do xuất, Tìm
                            sản phẩm, Số phiếu xuất, Ngày xuất, Ca làm việc, Hình thức
                            TT, Nguồn bán. Bọc toolbar (2 ô) và meta-grid (5 ô) trong
                            MỘT hàng flex chung — giữ nguyên hai khối cũ (và khối gập
                            "Thông tin phiếu" trên điện thoại) bên trong, chỉ đổi cách
                            xếp ở màn rộng.
                        -->
                        <div class="pos-compact-toolbar-row">
                        <div class="pos-compact-toolbar">
                            <!--
                                LÝ DO XUẤT — cùng hàng với ô tìm sản phẩm theo yêu cầu.

                                Cùng cơ chế với NGUỒN BÁN (khoá pos_sale_source) bên
                                dưới, nhưng lưu khoá export_reason dạng {code, label}
                                trong local_ledger_advance_meta — xem
                                TGS_POS_Export_Reason.
                            -->
                            <div class="pos-compact-field pos-compact-field--export-reason">
                                <label class="pos-compact-field__label">Lý do xuất</label>
                                <!--
                                    Không dùng <select> thường: đóng chỉ cần hiện MÃ cho
                                    gọn, nhưng mở ra phải hiện đủ mã lẫn tên như phần mềm
                                    cũ — một <select> native không tách được hai kiểu hiện
                                    thị đó. Xem showExportReasonMenu ở pos-tailwind.js.
                                -->
                                <div class="pos-export-reason">
                                    <button type="button" class="pos-compact-input pos-export-reason__trigger"
                                        x-on:click="toggleExportReasonMenu()"
                                        x-on:keydown="handleExportReasonKeydown($event)"
                                        x-text="getCurrentInvoiceMeta().exportReason || 'Chọn'"></button>
                                    <div class="pos-export-reason__list" x-show="showExportReasonMenu" x-cloak
                                        x-on:click.away="showExportReasonMenu = false">
                                        <template x-for="(option, index) in compactExportReasonOptions" :key="option.code">
                                            <button type="button" class="pos-export-reason__item"
                                                :class="{ 'is-highlighted': exportReasonHighlight === index }"
                                                x-on:mouseenter="exportReasonHighlight = index"
                                                x-on:click="selectExportReason(option.code)">
                                                <span class="pos-export-reason__item-code" x-text="option.code"></span>
                                                <span class="pos-export-reason__item-label" x-text="option.label"></span>
                                            </button>
                                        </template>
                                    </div>
                                </div>
                            </div>
                            <div class="pos-compact-field pos-compact-field--search">
                                <label class="pos-compact-field__label">Tìm sản phẩm</label>
                                <div class="pos-compact-searchbox">
                                    <input type="text" id="barcode-search-input" class="pos-compact-searchbox__input"
                                        placeholder="SKU / barcode / tên sản phẩm" x-model="keyword" autocomplete="off"
                                        autocorrect="off" autocapitalize="off" spellcheck="false"
                                        name="tgs-pos-search-<?php echo esc_attr(wp_generate_password(6, false)); ?>"
                                        x-on:keydown="handleBarcodeKeydown($event)"
                                        x-on:mousedown="markCompactSearchInputInteract()"
                                        x-on:input="handleSearchInput($event)" x-on:focus="$event.target.select()">
                                    <button type="button" class="pos-compact-searchbox__icon"
                                        x-on:click="openBarcodeCapture()" title="Quét barcode">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none"
                                            viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M4 7V5a1 1 0 011-1h2m10 0h2a1 1 0 011 1v2m0 10v2a1 1 0 01-1 1h-2M7 20H5a1 1 0 01-1-1v-2m3-5h10m-10 4h10" />
                                        </svg>
                                    </button>
                                </div>
                                <div x-show="shouldShowCompactSearchModal()" x-cloak class="pos-compact-search-dropdown"
                                    x-init="initCompactSearchColumns()"
                                    x-on:click.away="handleCompactSearchOutsideClick()">
                                    <div x-show="isResolvingSearch" x-cloak
                                        class="pos-compact-search-dropdown__overlay">
                                        <div class="spinner" aria-hidden="true"></div>
                                        <span
                                            x-text="(window.posProductSimpleSearch && !window.posProductSimpleSearch.isProductsLoaded) ? 'Đang tải sản phẩm lần đầu, vui lòng đợi...' : 'Đang tìm sản phẩm...'"></span>
                                    </div>
                                    <table class="pos-compact-table pos-compact-table--search" x-on:click.stop>
                                        <colgroup>
                                            <col class="col-stt">
                                            <col class="col-sku">
                                            <col class="col-name">
                                            <col class="col-unit">
                                            <col class="col-stock">
                                            <col class="col-price">
                                            <col class="col-note">
                                        </colgroup>
                                        <thead x-on:mousedown.stop x-on:click.stop>
                                            <tr>
                                                <th data-search-key="stt">STT</th>
                                                <th data-search-key="sku">Mã hàng</th>
                                                <th data-search-key="name">Tên SP</th>
                                                <th data-search-key="unit">Đơn vị</th>
                                                <th data-search-key="stock">Tồn</th>
                                                <th data-search-key="price">Đơn giá</th>
                                                <th data-search-key="note">Ghi chú</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <template x-for="(product, index) in searchResults"
                                                :key="product.id || index">
                                                <tr class="pos-search-modal-row" :data-search-index="index" :class="{
                                                        'is-selected': isCompactSearchRowSelected(index, product),
                                                        'is-highlighted': highlightedSearchIndex === index
                                                    }" x-on:mouseenter="highlightedSearchIndex = index"
                                                    x-on:click.stop="if ($event.detail > 1) return; toggleCompactSearchRowSelection(index, product)"
                                                    x-on:dblclick.stop="selectedSearchIndex = index; highlightedSearchIndex = index; await selectProductFromSearch(product, { source: 'search' })">
                                                    <td data-search-key="stt" x-text="index + 1"></td>
                                                    <td data-search-key="sku"
                                                        x-text="product.sku || product.barcodeMain || '—'"></td>
                                                    <td data-search-key="name" class="text-left" :title="product.name">
                                                        <?php if ($tgs_touch_theme) : ?>
                                                        <img class="pos-search-thumb" alt="" loading="lazy"
                                                            :src="product.image || '<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/images/default.png'); ?>'"
                                                            onerror="this.onerror=null;this.src='<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/images/default.png'); ?>'">
                                                        <?php endif; ?>
                                                        <span x-text="product.name"></span>
                                                    </td>
                                                    <td data-search-key="unit"
                                                        x-text="product.large_unit || getPreferredSaleUnitConfig(product.saleUnitConfigs || [], product.unit || 'Đơn vị').unit">
                                                    </td>
                                                    <td data-search-key="stock" :class="[
                                                            Number(product.stock_qty || 0) <= 0 ? 'text-red-600 font-semibold' : '',
                                                            product._priceFresh ? '' : 'pos-cell-stale'
                                                        ]"
                                                        :title="product._priceFresh ? '' : 'Số tồn nạp sẵn từ đầu phiên, đang cập nhật lại…'"
                                                        x-html="formatSearchStock(product)">
                                                    </td>
                                                    <td data-search-key="price" class="text-right"
                                                        :class="product._priceFresh ? '' : 'pos-cell-stale'"
                                                        :title="product._priceFresh ? '' : 'Đơn giá nạp sẵn từ đầu phiên, đang cập nhật lại…'"
                                                        x-text="formatNumber(product.large_unit_price || product.price || 0)">
                                                    </td>
                                                    <td data-search-key="note">
                                                        <span x-show="Number(product.htsoft_type) === 5"
                                                            class="pos-search-note--nosale"
                                                            title="HTsoft quy định mã này không được bán (MHTID=5)">Không được bán — chỉ xuất điều chỉnh</span>
                                                    </td>
                                                </tr>
                                            </template>
                                            <tr x-show="!isResolvingSearch && searchResults.length === 0">
                                                <td colspan="7" class="pos-compact-table__empty">Không tìm thấy sản phẩm
                                                    phù hợp.</td>
                                            </tr>
                                        </tbody>
                                    </table>

                                    <!-- Khối đáy ghim chung: dải trạng thái + hàng nút -->
                                    <div class="pos-compact-search-foot">

                                        <!-- Dải trạng thái tồn/giá.
                                         Sản phẩm lên ngay từ bộ nhớ nạp sẵn, tồn & giá hỏi server
                                         sau vài trăm ms. Nói rõ đang ở trạng thái nào để thu ngân
                                         biết số nào tham khảo, số nào đã chốt. -->
                                        <div class="pos-search-freshness" x-show="searchResults.length > 0"
                                            :class="searchStockSyncing ? 'is-syncing' : 'is-fresh'">
                                            <template x-if="searchStockSyncing">
                                                <span class="pos-search-freshness__line">
                                                    <span class="pos-search-freshness__spinner"
                                                        aria-hidden="true"></span>
                                                    Đang lấy tồn &amp; giá mới nhất…
                                                    <em>số đang hiện là tham khảo</em>
                                                </span>
                                            </template>
                                            <template x-if="!searchStockSyncing">
                                                <span class="pos-search-freshness__line">
                                                    <span class="pos-search-freshness__tick" aria-hidden="true">✓</span>
                                                    Tồn &amp; giá đã cập nhật
                                                </span>
                                            </template>
                                        </div>

                                        <div class="pos-compact-search-actions"
                                            x-show="!isResolvingSearch && searchResults.length > 0">
                                            <button type="button"
                                                class="pos-compact-search-action-btn pos-compact-search-action-btn--primary"
                                                x-on:click.stop="await addSelectedCompactSearchProducts({ keepSearchOpen: true })">
                                                <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none"
                                                    viewBox="0 0 24 24" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round"
                                                        stroke-width="2" d="M5 13l4 4L19 7" />
                                                </svg>
                                                <span>Chọn</span>
                                            </button>
                                            <button type="button"
                                                class="pos-compact-search-action-btn pos-compact-search-action-btn--success"
                                                x-on:click.stop="await addSelectedCompactSearchProducts({ keepSearchOpen: false })">
                                                <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none"
                                                    viewBox="0 0 24 24" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round"
                                                        stroke-width="2" d="M12 4v16m8-8H4" />
                                                </svg>
                                                <span>Chọn và thoát</span>
                                            </button>
                                            <button type="button"
                                                class="pos-compact-search-action-btn pos-compact-search-action-btn--danger"
                                                x-on:click.stop="keyword = ''; searchResults = []; showCompactSearchModal = false; clearCompactSearchSelection();">
                                                <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none"
                                                    viewBox="0 0 24 24" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round"
                                                        stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                                                </svg>
                                                <span>Thoát</span>
                                            </button>
                                        </div>
                                    </div><!-- /.pos-compact-search-foot -->
                                </div>
                            </div>
                        </div><!-- /.pos-compact-toolbar -->

                        <?php
                            /*
                             * Máy tính bảng: đầu khối hiện luôn số phiếu · ngày · ca.
                             * Điện thoại: giữ dòng mô tả cũ, khổ đó không đủ chỗ.
                             */
                            $tgs_fold_open(
                                'Thông tin phiếu',
                                'số phiếu · ngày · ca · TT',
                                '<strong x-text="getCurrentInvoiceCodeDisplay()"></strong>'
                                    . '<span x-text="getCompactInvoiceDateLabel()"></span>'
                                    . '<span x-text="getCurrentInvoiceMeta().workShift"></span>'
                            );
                            ?>
                            <div class="pos-compact-meta-grid">
                                <div class="pos-compact-field">
                                    <label class="pos-compact-field__label">Số phiếu xuất</label>
                                    <input type="text" class="pos-compact-input" :value="getCurrentInvoiceCodeDisplay()"
                                        readonly>
                                </div>
                                <div class="pos-compact-field">
                                    <label class="pos-compact-field__label">Ngày xuất</label>
                                    <input type="text" class="pos-compact-input" :value="getCompactInvoiceDateLabel()"
                                        readonly>
                                </div>
                                <div class="pos-compact-field">
                                    <label class="pos-compact-field__label">Ca làm việc</label>
                                    <input type="text" class="pos-compact-input"
                                        :value="getCurrentInvoiceMeta().workShift" readonly>
                                </div>
                                <?php
                                /*
                                 * HÌNH THỨC THANH TOÁN: in ở đâu tuỳ giao diện.
                                 *
                                 * Bản PC in ngay tại đây, trong dãy thông tin phiếu.
                                 * Bản điện thoại thì dãy đó nằm trong khối gập — mà hình
                                 * thức TT là thứ đổi thường xuyên nhất lúc thu tiền (tiền
                                 * mặt / chuyển khoản / quẹt mã), chôn trong khối gập là
                                 * mỗi đơn phải mở ra một lần. Nên với giao diện điện
                                 * thoại, ô này được in xuống ngay trên dòng Tiền hàng —
                                 * cạnh chỗ nhìn số tiền.
                                 *
                                 * Markup y hệt nhau, chỉ khác chỗ in.
                                 */
                                ob_start();
                                ?>
                                <div class="pos-compact-field pos-compact-field--payment">
                                    <label class="pos-compact-field__label">Hình thức TT</label>
                                    <select class="pos-compact-input" x-model="paymentMethod"
                                        x-on:change="handleCompactPaymentMethodChange()">
                                        <template x-for="option in getCompactPaymentOptions()" :key="option.value">
                                            <option :value="option.value" x-text="option.label"></option>
                                        </template>
                                    </select>
                                </div>
                                <?php
                                $tgs_payment_field_html = ob_get_clean();
                                if (!$tgs_touch_theme) {
                                    echo $tgs_payment_field_html;
                                }
                                ?>
                                <!--
                                    NGUỒN BÁN — thay cho ô "Hình thức GH" cũ.

                                    Khách biết tới shop / đặt qua đâu: Gần shop,
                                    Zalo, Shopee, Livestream… Lưu vào cột JSON
                                    local_ledger_advance_meta (khoá pos_sale_source)
                                    để sau còn lọc và đối chiếu với phần mềm cũ.
                                -->
                                <div class="pos-compact-field">
                                    <label class="pos-compact-field__label">Nguồn bán</label>
                                    <select class="pos-compact-input" :value="getCurrentInvoiceMeta().saleSource"
                                        x-on:change="updateCurrentInvoiceMeta('saleSource', $event.target.value)">
                                        <template x-for="option in compactSaleSourceOptions" :key="option">
                                            <option :value="option" x-text="option"></option>
                                        </template>
                                    </select>
                                </div>
                            </div>
                            <?php $tgs_fold_close(); ?>
                        </div><!-- /.pos-compact-toolbar-row -->
                    </div>
                </section>

                <!--
                    NỘI DUNG TAB — chiếm ĐÚNG chỗ của màn bán hàng, không phải
                    lớp phủ.

                    Trước đây trang tiện ích nằm trong một hộp thoại
                    `position: fixed` rồi JS đo toạ độ để đặt nó ngay dưới thanh
                    tab. Cách đó vỡ liên tục: mỗi khổ màn / mỗi lần cuộn lại ra
                    một con số khác, lúc thì che mất thanh tab, lúc thì để lộ
                    giỏ hàng phía trên.

                    Nay bỏ hẳn phép đo: khi xem tab thì ẩn hai khối "bảng hàng"
                    và "chân", cho khối này hiện lên thay chỗ. Lưới tự chia —
                    không toạ độ, không z-index, không gì để lệch.
                    Chỉ máy bàn; màn chạm vẫn dùng hộp thoại như cũ.
                -->
                <section id="pos-page-tab-host" class="pos-compact-panel pos-page-tab-host">
                    <div id="pos-page-tab-loading" class="pos-page-tab-host__loading"
                        style="display:none;">Đang tải...</div>
                </section>

                <section class="pos-compact-panel pos-compact-panel--table">
                    <!--
                        Wrapper MỚI — trở thành con trực tiếp thứ nhất (hàng "auto") của
                        grid 3 hàng ở .pos-compact-panel--table (auto/1fr/auto, dòng
                        ~1701), THAY CHO .pos-compact-tabs. Bọc thêm dải trạng thái quà
                        tặng ngoài mà KHÔNG đổi số con trực tiếp của section (vẫn đúng 3:
                        wrapper này / .pos-compact-table-wrap / dòng Tổng hợp) và KHÔNG
                        đổi số con của .pos-compact-tabs (nó là flex justify-content:
                        space-between CHO ĐÚNG 2 con — __list và __actions; nhét thêm con
                        thứ 3 vào đó sẽ vỡ layout theo một kiểu khác).
                    -->
                    <div class="pos-compact-tabs-block">
                    <!--
                        DẢI BÁO ĐANG Ở MÀN ĐỔI TRẢ.

                        Đặt trong .pos-compact-tabs-block (con thứ nhất, hàng
                        "auto" của lưới 3 hàng ở section này) nên KHÔNG đổi số
                        con trực tiếp của section — xem chú thích ngay trên.

                        Nội dung nói đúng ba thứ thu ngân cần: đang ở màn nào,
                        đổi trả cho phiếu nào, và trả lại bao nhiêu.
                    -->
                    <div class="pos-exchange-banner" x-show="hasPendingExchangeReturn()" x-cloak>
                        <span class="pos-exchange-banner__tag">Đổi trả</span>
                        <span>
                            Đang <strong>hoàn hàng kết hợp đổi trả</strong> cho phiếu
                            <strong x-text="pendingExchangeSaleCode()"></strong>
                            · phiếu hoàn <strong x-text="formatPrice(getPendingExchangeRefundTotal())"></strong>
                        </span>
                        <button type="button" class="pos-exchange-banner__drop"
                            x-on:click="cancelPendingExchangeReturn()"
                            title="Bỏ phần hoàn, quay lại bán hàng bình thường">Bỏ phần hoàn</button>
                    </div>
                    <div class="pos-compact-tabs">
                        <div class="pos-compact-tabs__list">
                            <template x-for="(tab, index) in orderTabs" :key="tab.id">
                                <button type="button" class="pos-compact-tab"
                                    :class="activeTabId === tab.id ? 'is-active' : ''" x-on:click="switchTab(tab.id)">
                                    <span x-text="getTabDisplayLabel(tab, index)"></span>
                                    <span class="pos-qr-tab-badge" x-show="qrTabBadge(tab)" x-cloak
                                        :class="qrTabPending(tab) && qrTabPending(tab).status === 'paid' ? 'is-paid' : ''"
                                        x-text="qrTabBadge(tab)"></span>
                                    <!-- <span class="pos-compact-tab__count" x-text="tab.cart.length"></span> -->
                                    <span x-show="orderTabs.length > 1" class="pos-compact-tab__close"
                                        x-on:click.stop="requestCloseTab(tab.id)">×</span>
                                </button>
                            </template>
                            <button type="button" class="pos-compact-tab pos-compact-tab--add"
                                x-on:click="addNewTab()">+</button>
                        </div>
                        <?php // Hoá đơn đang giữ QR chuyển khoản (pos-qr-tab.js) ?>
                        <div class="pos-qr-tab-bar" x-show="qrTabPending() && !showQRModal" x-cloak
                            :class="qrTabPending() && qrTabPending().status === 'paid' ? 'is-paid' : ''">
                            <span x-text="qrTabPending() && qrTabPending().status === 'paid'
                                ? '✓ Khách đã chuyển khoản ' + formatPrice(qrTabPending().amount) + ' — bấm Hoàn tất để in bill.'
                                : (qrTabIsExpired(qrTabPending()) ? '⌛ Mã QR của hoá đơn này đã hết hạn — mở lại để tạo mã mới.' : '⏳ Hoá đơn này đang chờ khách chuyển khoản ' + formatPrice(qrTabPending() ? qrTabPending().amount : 0) + ' — máy vẫn tự dò tiền về.')"></span>
                            <button type="button" x-on:click="qrTabPending() && qrTabPending().status === 'paid' ? qrTabComplete() : qrTabOpen()"
                                x-text="qrTabPending() && qrTabPending().status === 'paid' ? 'Hoàn tất' : 'Mở mã QR'"></button>
                        </div>
                        <div class="pos-compact-tabs__actions">
                            <button type="button" class="pos-compact-focus-btn" :class="isCartFocusMode ? 'is-on' : ''"
                                x-on:click="toggleCartFocusMode()"
                                :title="isCartFocusMode ? 'Thoát toàn cảnh' : 'Toàn cảnh: thu gọn phần đầu và giữ khu vực thanh toán'">
                                <template x-if="!isCartFocusMode">
                                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none"
                                        stroke="currentColor" stroke-width="2" stroke-linecap="round"
                                        stroke-linejoin="round">
                                        <path
                                            d="M8 3H5a2 2 0 00-2 2v3M16 3h3a2 2 0 012 2v3M8 21H5a2 2 0 01-2-2v-3M16 21h3a2 2 0 002-2v-3" />
                                    </svg>
                                </template>
                                <template x-if="isCartFocusMode">
                                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none"
                                        stroke="currentColor" stroke-width="2" stroke-linecap="round"
                                        stroke-linejoin="round">
                                        <path d="M4 8h4V4M20 8h-4V4M4 16h4v4M20 16h-4v4" />
                                    </svg>
                                </template>
                                <span x-text="isCartFocusMode ? 'Thoát toàn cảnh' : 'Toàn cảnh'"></span>
                                <span x-show="!isCartFocusMode" class="pos-compact-focus-btn__tag">Mới</span>
                            </button>
                            <!-- Quà tặng ngoài chờ kế toán duyệt — xem pos-gift-approval.js.
                                 Ẩn hẳn khi tab đã khoá (pending/approved/rejected): không
                                 còn thêm được nữa, đúng "khoá cứng, chỉ Thanh toán hoặc
                                 đóng tab". -->
                            <!-- Ẩn hẳn ở phiếu đối trừ hoàn hàng — hai luồng lẫn vào nhau
                                 (quà tặng chờ duyệt + đối trừ đổi trả) chỉ gây rối, không
                                 nghiệp vụ nào cần cả hai cùng lúc trên cùng một hoá đơn. -->
                            <button type="button" class="pos-compact-menu__btn pos-compact-menu__btn--light"
                                x-show="!isGiftApprovalLocked() && !hasPendingExchangeReturn()"
                                x-on:click="openGiftApprovalModal()"
                                title="Thêm một dòng quà tặng ngoài, ngoài chương trình khuyến mãi — cần chốt gửi log kế toán trước khi thanh toán">
                                <i class="bx bx-gift"></i> Thêm quà ghi log kế toán
                            </button>
                            <button type="button" class="pos-compact-menu__btn pos-compact-menu__btn--danger"
                                :disabled="isGiftApprovalLocked()" x-on:click="clearCart()">Xóa
                                giỏ</button>
                        </div>
                    </div>

                    <!--
                        Dải trạng thái quà tặng ngoài — NGOÀI .pos-compact-tabs (nó là flex
                        justify-content:space-between cho ĐÚNG 2 con), nhưng vẫn TRONG
                        .pos-compact-tabs-block nên không đổi số con trực tiếp của grid 3
                        hàng ở .pos-compact-panel--table (xem chú thích đầu section).
                    -->
                    <div class="pos-gift-approval-banner" x-show="giftApprovalBannerText()" x-cloak
                        :class="giftApprovalBannerClass()">
                        <i class="bx bx-gift"></i>
                        <span x-text="giftApprovalBannerText()"></span>
                        <button type="button" class="pos-gift-approval-banner__cta" x-show="canFinalizeGiftApproval()"
                            x-on:click="openGiftApprovalConfirm()">Chốt gửi log kế toán</button>
                    </div>
                    </div>

                    <div class="pos-compact-table-wrap" x-init="initCompactExcelColumns()">
                        <table id="pos-compact-cart-table" class="pos-compact-table">
                            <thead>
                                <tr>
                                    <th data-column-key="stt">STT</th>
                                    <th data-column-key="sku">Mã hàng</th>
                                    <th data-column-key="name">Tên hàng</th>
                                    <th data-column-key="qty">SL</th>
                                    <th data-column-key="unit">ĐVT</th>
                                    <th data-column-key="price">Đơn giá</th>
                                    <th data-column-key="stock">SL tồn</th>
                                    <th data-column-key="tax">Thuế(%)</th>
                                    <th data-column-key="discount_percent">CK(%)</th>
                                    <th data-column-key="discount_value">CK(VNĐ)</th>
                                    <th data-column-key="total">Thành tiền</th>
                                    <th data-column-key="expiry">HSD</th>
                                    <th data-column-key="note">Ghi chú</th>
                                </tr>
                            </thead>
                            <tbody>
                                <template x-for="(item, index) in getCompactCartRows()"
                                    :key="item.displayKey || item.cartKey || item.productId || index">
                                    <tr :class="getCompactCartRowClass(item)">
                                        <td data-cell-key="stt">
                                            <span class="pos-compact-cell-badge">
                                                <span x-text="index + 1"></span>
                                            </span>
                                        </td>
                                        <td data-cell-key="sku">
                                            <span x-text="item.sku || item.barcodeMain || item.productId || '—'"></span>
                                            <!-- Dòng vừa được đồng bộ nền tự sửa / hoặc đã hết tồn.
                                                 Dấu nhỏ + tooltip thay cho hộp cảnh báo chắn màn hình. -->
                                            <span x-show="item._syncNote && !item._syncBlocked" class="pos-line-synced"
                                                :title="'Vừa cập nhật: ' + item._syncNote">↻</span>
                                            <span x-show="item._syncBlocked" class="pos-line-blocked"
                                                :title="item._syncNote">✕</span>
                                        </td>
                                        <!-- Nhãn ưu đãi đứng ngay trước tên hàng: "TẶNG" (0đ) hay
                                             "KM -x" (được giảm tiền) — thay cho icon ở cột STT vì
                                             icon chỉ nói có ưu đãi, không nói ưu đãi kiểu gì. -->
                                        <td data-cell-key="name" class="text-left">
                                            <?php if ($tgs_touch_theme) : ?>
                                            <?php
                                                /*
                                                 * Ảnh hàng trong giỏ — chỉ in cho giao diện điện thoại.
                                                 * Cùng lý do với ảnh ở bảng gợi ý: ẩn bằng CSS thì trình
                                                 * duyệt vẫn tải, mà giỏ có bao nhiêu dòng là bấy nhiêu ảnh.
                                                 */
                                                ?>
                                            <img class="pos-cart-thumb" alt="" loading="lazy"
                                                :src="item.image || '<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/images/default.png'); ?>'"
                                                onerror="this.onerror=null;this.src='<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/images/default.png'); ?>'">
                                            <?php endif; ?>
                                            <span x-show="isZeroValueGiftCartItem(item)" x-cloak
                                                class="pos-cart-tag pos-cart-tag--gift"
                                                title="Hàng tặng, đơn giá 0đ">TẶNG</span>
                                            <span
                                                x-show="!isZeroValueGiftCartItem(item) && getCompactCartDiscountValue(item) > 0"
                                                x-cloak class="pos-cart-tag pos-cart-tag--sale"
                                                :title="'Đang giảm ' + formatPrice(getCompactCartDiscountValue(item)) + ' cho dòng này'"
                                                x-text="'KM -' + formatNumber(getCompactCartDiscountValue(item))"></span>
                                            <span x-text="item.name"></span>
                                        </td>
                                        <td data-cell-key="qty" class="pos-compact-qty-cell">
                                            <template x-if="!isCompactQtyEditing(item)">
                                                <div class="pos-compact-qty-control">
                                                    <button type="button" class="pos-compact-qty-step"
                                                        :disabled="!canDecreaseCompactQty(item) || isGiftApprovalLocked()"
                                                        x-on:click="decreaseCompactQty(item)">−</button>
                                                    <span class="pos-compact-qty-display"
                                                        x-text="formatNumber(getDisplayQtyByUnit(item))"
                                                        x-on:click="!isGiftApprovalLocked() && startCompactQtyEdit(item)"></span>
                                                    <button type="button" class="pos-compact-qty-step"
                                                        :disabled="(isPromotionGiftCartItem(item) && getDisplayQtyByUnit(item) >= getGiftRowMaxQty(item)) || isGiftApprovalLocked()"
                                                        x-on:click="increaseCompactQty(item)">+</button>
                                                </div>
                                            </template>
                                            <!-- Dòng quà: nói rõ được tặng tối đa bao nhiêu, để nhân
                                                 viên biết còn nâng được bao nhiêu nữa chứ không phải
                                                 bấm + rồi đoán. -->
                                            <div x-show="isPromotionGiftCartItem(item) && getGiftRowMaxLabel(item)"
                                                class="pos-compact-qty-max" :title="getGiftRowMaxReason(item)"
                                                x-text="getGiftRowMaxLabel(item)"></div>
                                            <template x-if="isCompactQtyEditing(item)">
                                                <input type="text" class="pos-compact-qty-input"
                                                    x-model="compactQtyDraft"
                                                    x-on:keydown.arrow-up.prevent="navigateCompactQtyEdit(item, -1, $event)"
                                                    x-on:keydown.arrow-down.prevent="navigateCompactQtyEdit(item, 1, $event)"
                                                    x-on:keydown.enter.prevent="handleCompactQtyEditEnterAdvance(item, $event)"
                                                    x-on:keydown.escape.prevent="cancelCompactQtyEdit()"
                                                    x-on:blur="commitCompactQtyEdit(item)">
                                            </template>
                                        </td>
                                        <td data-cell-key="unit" class="pos-compact-unit-cell">
                                            <div class="pos-compact-unit-wrap">
                                                <select class="pos-compact-editable-select"
                                                    :disabled="!isCompactSaleUnitEditable(item)"
                                                    :value="getSelectedSaleUnit(item)"
                                                    x-on:change="changeSaleUnit(item, $event.target.value)">
                                                    <template x-for="option in getCompactSaleUnitOptions(item)"
                                                        :key="String(option.unit) + '_' + String(option.ratio)">
                                                        <option :value="option.unit" x-text="option.unit"></option>
                                                    </template>
                                                </select>
                                                <span x-show="isCompactSaleUnitEditable(item)"
                                                    class="pos-compact-edit-cue" aria-hidden="true">▼</span>
                                            </div>
                                        </td>
                                        <td data-cell-key="price">
                                            <span :class="isPromotionGiftCartItem(item) ? 'pos-cart-free' : ''"
                                                x-text="formatNumber(getDisplayPriceByUnit(item))"></span>
                                        </td>
                                        <td data-cell-key="stock" :title="getStockHoldTooltip(item)">
                                            <span x-text="formatNumber(getDisplayStockByUnit(item))"></span>
                                            <!-- Tồn dùng chung mọi hoá đơn đang mở: chỉ rõ đang bị
                                                 hoá đơn khác giữ bao nhiêu, nếu không thu ngân bấm "+"
                                                 mà số không lên sẽ không hiểu vì sao.
                                                 Số này CÙNG ĐVT với cột SL tồn. -->
                                            <span x-show="getOtherTabsHoldingQty(item) > 0" class="pos-stock-held"
                                                :title="getStockHoldTooltip(item)"
                                                x-text="'(−' + getOtherTabsHoldingQty(item) + ')'"></span>
                                        </td>
                                        <!-- Cột thuế ĐỂ TRỐNG khi mã hàng đã khai thuế suất: đơn giá
                                             POS vốn đã gồm VAT nên con số này không giúp gì cho việc
                                             bán, chỉ làm rối bảng.
                                             Chỉ hiện khi CHƯA khai — lúc đó nó không phải "thuế suất"
                                             mà là lý do dòng này không ra đơn được. -->
                                        <td data-cell-key="tax">
                                            <template x-if="isCartItemTaxMissing(item)">
                                                <span class="pos-cart-tax-missing"
                                                    title="Mã hàng này chưa khai thuế suất trong danh mục — không ra đơn được">
                                                    chưa khai
                                                </span>
                                            </template>
                                        </td>
                                        <?php if (class_exists('TGS_POS_Manual_Promotion_Fallback') && TGS_POS_Manual_Promotion_Fallback::is_enabled()): ?>
                                        <td data-cell-key="discount_percent" class="pos-manual-discount-cell"
                                            title="Nhấn đúp để nhập chiết khấu %"
                                            x-on:dblclick="startManualDiscountInlineEdit(item, 'percent')">
                                            <template x-if="!isManualDiscountInlineEditing(item, 'percent')">
                                                <span x-text="getCompactCartDiscountPercent(item)"></span>
                                            </template>
                                            <template x-if="isManualDiscountInlineEditing(item, 'percent')">
                                                <input type="number" class="pos-manual-discount-input" min="0" max="100"
                                                    step="1" x-model="manualDiscountInlineDraft"
                                                    x-on:keydown.enter.prevent="commitManualDiscountInlineEdit(item)"
                                                    x-on:keydown.escape.prevent="cancelManualDiscountInlineEdit()"
                                                    x-on:blur="commitManualDiscountInlineEdit(item)"
                                                    x-init="$nextTick(() => { $el.focus(); $el.select(); })">
                                            </template>
                                        </td>
                                        <td data-cell-key="discount_value" class="pos-manual-discount-cell"
                                            title="Nhấn đúp để nhập tổng tiền chiết khấu của dòng"
                                            x-on:dblclick="startManualDiscountInlineEdit(item, 'vnd')">
                                            <template x-if="!isManualDiscountInlineEditing(item, 'vnd')">
                                                <span x-text="formatNumber(getCompactCartDiscountValue(item))"></span>
                                            </template>
                                            <template x-if="isManualDiscountInlineEditing(item, 'vnd')">
                                                <input type="text" inputmode="numeric" class="pos-manual-discount-input"
                                                    x-model="manualDiscountInlineDraft"
                                                    x-on:keydown.enter.prevent="commitManualDiscountInlineEdit(item)"
                                                    x-on:keydown.escape.prevent="cancelManualDiscountInlineEdit()"
                                                    x-on:blur="commitManualDiscountInlineEdit(item)"
                                                    x-init="$nextTick(() => { $el.focus(); $el.select(); })">
                                            </template>
                                        </td>
                                        <?php else: ?>
                                        <td data-cell-key="discount_percent"
                                            x-text="getCompactCartDiscountPercent(item)"></td>
                                        <td data-cell-key="discount_value"
                                            x-text="formatNumber(getCompactCartDiscountValue(item))"></td>
                                        <?php endif; ?>
                                        <td data-cell-key="total" x-text="formatNumber(getCompactCartLineTotal(item))">
                                        </td>
                                        <td data-cell-key="expiry" class="text-left"
                                            :class="getCompactCartExpiryClass(item)"
                                            x-text="getCompactCartExpiry(item) || '—'"></td>
                                        <td data-cell-key="note" class="text-left">
                                            <div class="flex items-center justify-between gap-2">
                                                <span class="truncate" x-text="item.note || ''"></span>
                                                <button type="button" class="pos-compact-row-remove"
                                                    x-show="!isGiftApprovalLocked()"
                                                    x-on:click="removeCompactCartRow(item)" title="Xóa dòng">×</button>
                                            </div>
                                        </td>
                                    </tr>
                                </template>
                                <tr x-show="getCompactCartRows().length === 0" class="pos-compact-table__empty-row">
                                    <td colspan="13" class="pos-compact-table__empty">Chưa có sản phẩm trong hóa đơn.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div class="pos-compact-table-footer-wrap">
                        <table id="pos-compact-cart-footer-table" class="pos-compact-table pos-compact-table--footer">
                            <!-- Colgroup giữ đúng bề rộng từng cột khi hàng tổng hợp có ô gộp:
                                 table-layout fixed lấy bề rộng từ hàng đầu, mà hàng đầu ở đây
                                 lại có colspan nên phải khai báo cột tường minh. -->
                            <colgroup>
                                <col data-footer-col="stt">
                                <col data-footer-col="sku">
                                <col data-footer-col="name">
                                <col data-footer-col="qty">
                                <col data-footer-col="unit">
                                <col data-footer-col="price">
                                <col data-footer-col="stock">
                                <col data-footer-col="tax">
                                <col data-footer-col="discount_percent">
                                <col data-footer-col="discount_value">
                                <col data-footer-col="total">
                                <col data-footer-col="expiry">
                                <col data-footer-col="note">
                            </colgroup>
                            <tbody>
                                <tr>
                                    <!-- Giữ STT trống, đưa Mã hàng và Tổng SL về đúng cột tương ứng -->
                                    <td></td>
                                    <td class="text-left pos-compact-footer-summary">
                                        <span class="font-semibold">Mã hàng:</span>
                                        <span class="font-semibold"
                                            x-text="formatNumber(getCompactCartRowCount())"></span>
                                    </td>
                                    <td></td>
                                    <td class="pos-compact-footer-summary">
                                        <span class="font-semibold"
                                            x-text="formatNumber(getCompactCartQtyTotal() || 0)"></span>
                                    </td>
                                    <!-- ĐVT / Đơn giá / SL tồn / Thuế / CK(%) để trống -->
                                    <td></td>
                                    <td></td>
                                    <td></td>
                                    <td></td>
                                    <td></td>
                                    <!-- Tổng chiết khấu, thẳng cột CK(VNĐ) ở trên -->
                                    <td class="pos-compact-footer-discount"
                                        x-text="formatNumber(getCompactCartDiscountTotal())"></td>
                                    <!-- Thành tiền vẫn nằm đúng dưới cột Thành tiền của bảng trên -->
                                    <td class="font-semibold" x-text="formatNumber(getTotalWithTax())"></td>
                                    <!-- Gộp HSD + Ghi chú -->
                                    <td colspan="2"></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>

                <section class="pos-compact-panel pos-compact-panel--footer">
                    <div class="pos-compact-customer">
                        <div class="pos-compact-customer__grid">
                            <div class="pos-compact-customer__main">
                                <?php
                                /*
                                 * Ô TÌM KHÁCH — dựng sẵn vào biến, in ra đúng chỗ theo giao diện.
                                 *
                                 * Trên điện thoại nó xuống nằm trong dải tiền ghim đáy màn: gõ số
                                 * điện thoại khách là việc làm ở gần cuối, ngay trước lúc thu tiền,
                                 * mà khối Khách hàng thì nằm dưới cùng — mỗi lần cần lại phải cuộn
                                 * qua cả giỏ hàng. Giao diện PC in nguyên tại chỗ, không đổi gì.
                                 */
                                ob_start();
                                ?>
                                <div class="pos-compact-field customer-search-container">
                                    <label class="pos-compact-field__label">Khách hàng</label>
                                    <div class="pos-compact-customer-search">
                                        <span class="pos-compact-customer-search__icon">
                                            <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none"
                                                viewBox="0 0 24 24" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                    d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                                            </svg>
                                        </span>
                                        <input type="text" x-ref="customerSearchInput"
                                            class="pos-compact-input pos-compact-customer-search__input"
                                            placeholder="Gõ tên hoặc SĐT khách hàng..." x-model="customerSearch"
                                            x-on:input.debounce.300ms="searchCustomer()"
                                            x-on:focus="showCustomerDropdown = customerSearch.length >= 2 || customerResults.length > 0"
                                            x-on:keydown.arrow-down.prevent="moveCustomerDropdownHighlight(1)"
                                            x-on:keydown.arrow-up.prevent="moveCustomerDropdownHighlight(-1)"
                                            x-on:keydown.escape.prevent="showCustomerDropdown = false"
                                            x-on:keydown.enter.prevent="handleCustomerSearchEnter()">
                                        <div x-show="isSearchingCustomer" class="pos-compact-customer-search__loading">
                                            <div class="spinner"></div>
                                        </div>
                                        <!--
                                            QUẢ ĐỊA CẦU — đường vào tra khách toàn quốc, LUÔN có mặt.

                                            Dải gợi ý bên dưới chỉ hiện khi đã gõ và tra ra khách.
                                            Nhưng nhân viên nhiều khi muốn mở màn tra cứu trước rồi
                                            mới gõ — không có nút này thì phải đi vòng qua menu.
                                        -->
                                        <button type="button" class="pos-compact-customer-search__globe"
                                            x-on:click.stop="openGlobalCustomerLookup()"
                                            title="Tra lịch sử mua toàn quốc">
                                            <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none"
                                                viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                <circle cx="12" cy="12" r="9" />
                                                <path stroke-linecap="round"
                                                    d="M3 12h18M12 3a15 15 0 010 18a15 15 0 010-18" />
                                            </svg>
                                        </button>
                                        <button x-show="customerSearch.length > 0 && !isSearchingCustomer"
                                            x-on:click="clearCustomerSearch()" type="button"
                                            class="pos-compact-customer-search__clear" title="Xóa tìm kiếm">
                                            <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none"
                                                viewBox="0 0 24 24" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                    d="M6 18L18 6M6 6l12 12" />
                                            </svg>
                                        </button>

                                        <div x-show="showCustomerDropdown && customerSearch.length >= 2" x-cloak
                                            class="pos-compact-customer-dropdown">
                                            <div class="pos-compact-customer-dropdown__sticky">
                                                <div class="pos-compact-customer-dropdown__actions">
                                                    <button type="button" class="pos-compact-customer-dropdown__action"
                                                        x-on:click="selectGuestCustomer()">Khách lẻ</button>
                                                    <button type="button"
                                                        x-show="customerResults.length === 0 && !isSearchingCustomer"
                                                        class="pos-compact-customer-dropdown__action pos-compact-customer-dropdown__action--primary"
                                                        x-on:click="openCustomerModalFromSearch()">+ Tạo khách</button>
                                                </div>
                                            </div>

                                            <template x-if="customerResults.length > 0">
                                                <div>
                                                    <template x-for="(customer, customerIndex) in customerResults" :key="customer.id">
                                                        <div class="pos-compact-customer-dropdown__item"
                                                            :class="{
                                                                'is-selected': !isGuestCustomer(selectedCustomer) && selectedCustomer?.id === customer.id,
                                                                'is-keyboard-active': customerHighlightedIndex === customerIndex
                                                            }"
                                                            x-on:mouseenter="customerHighlightedIndex = customerIndex"
                                                            x-on:click="selectCustomer(customer)">
                                                            <div class="flex items-center justify-between gap-2">
                                                                <span class="pos-compact-customer-dropdown__name"
                                                                    x-text="customer.name || 'Khách hàng'"></span>
                                                                <span x-show="customer.order_count"
                                                                    class="text-[9px] rounded-full bg-cyan-100 px-1.5 py-0.5 text-cyan-700"
                                                                    x-text="customer.order_count + ' đơn'"></span>
                                                            </div>
                                                            <div class="pos-compact-customer-dropdown__meta">
                                                                <span x-text="customer.phone || ''"></span>
                                                                <span x-show="customer.code || customer.local_ledger_person_code"
                                                                    class="text-[9px] text-cyan-700 font-semibold"
                                                                    x-text="'· ' + (customer.code || customer.local_ledger_person_code || '')"></span>
                                                            </div>
                                                        </div>
                                                    </template>
                                                </div>
                                            </template>

                                            <div x-show="!isSearchingCustomer && customerResults.length === 0"
                                                class="p-2 text-center text-[10px] text-gray-500">
                                                <div x-show="isLookingUpGlobalCustomer">
                                                    Đang tra khách ở các shop khác...
                                                </div>
                                                <div
                                                    x-show="!isLookingUpGlobalCustomer && !hasGlobalCustomerHint()">
                                                    Không tìm thấy khách phù hợp.
                                                </div>
                                                <!--
                                                    Gõ 1-2 ký tự tên thì KHÔNG tra toàn hệ thống: từ ngắn
                                                    mà hiếm bắt MySQL quét hết danh bạ (đo được 3,7 giây
                                                    trên 400.000 khách), mà kết quả cũng vô dụng vì trúng
                                                    hàng chục nghìn người. Nói thẳng thay vì im lặng.
                                                -->
                                                <div x-show="globalCustomerHint?.reason === 'query_too_short'"
                                                    class="mt-1 text-amber-600">
                                                    Gõ đủ số điện thoại, hoặc ít nhất 3 ký tự của tên, để tra toàn hệ
                                                    thống.
                                                </div>
                                            </div>

                                            <!--
                                                ═══════════════════════════════════════════════════
                                                TRA CỨU TOÀN QUỐC
                                                ═══════════════════════════════════════════════════

                                                Bản trước là một dòng chữ xám 10px, nhân viên không
                                                thấy. Đây là thứ quyết định "có tạo hồ sơ trùng hay
                                                không", nên phải đọc được từ xa: tên khách to, con số
                                                to, nút bấm to.

                                                Vẫn nằm DƯỚI danh sách khách của shop mình — khách
                                                shop mình là thứ cần 9/10 lần, không được đẩy xuống.
                                            -->
                                            <div x-show="hasGlobalCustomerHint()" x-cloak
                                                :class="customerResults.length === 0 ? 'pos-gc-hint--alone' : ''"
                                                class="pos-gc-hint">
                                                <div class="pos-gc-hint__label">
                                                    <svg xmlns="http://www.w3.org/2000/svg" class="h-3.5 w-3.5"
                                                        fill="none" viewBox="0 0 24 24" stroke="currentColor"
                                                        stroke-width="2">
                                                        <circle cx="12" cy="12" r="9" />
                                                        <path d="M3 12h18M12 3a15 15 0 010 18a15 15 0 010-18" />
                                                    </svg>
                                                    Toàn quốc
                                                </div>

                                                <!-- Trúng đúng một khách → gọi thẳng tên, đọc là hiểu ngay -->
                                                <template x-if="globalCustomerHintCustomers().length === 1">
                                                    <div>
                                                        <div class="pos-gc-hint__name"
                                                            x-text="globalCustomerHintCustomers()[0]?.name || 'Chưa có tên'">
                                                        </div>
                                                        <div class="pos-gc-hint__meta">
                                                            <span
                                                                x-text="globalCustomerHintCustomers()[0]?.phone"></span>
                                                            ·
                                                            <b
                                                                x-text="(globalCustomerHint?.totals?.shop_count || 0) + ' shop'"></b>
                                                            ·
                                                            <b
                                                                x-text="(globalCustomerHint?.totals?.order_count || 0) + ' đơn'"></b>
                                                            ·
                                                            <b
                                                                x-text="formatPrice(globalCustomerHint?.totals?.total_spent || 0)"></b>
                                                        </div>
                                                    </div>
                                                </template>

                                                <!-- Trúng nhiều người → chỉ đếm, liệt kê ra là mớ chữ không ai đọc -->
                                                <template x-if="globalCustomerHintCustomers().length > 1">
                                                    <div>
                                                        <div class="pos-gc-hint__name">
                                                            <span
                                                                x-text="globalCustomerHintCustomers().length + (globalCustomerHint?.truncated ? '+' : '')"></span>
                                                            khách khớp
                                                        </div>
                                                        <div class="pos-gc-hint__meta">
                                                            <b
                                                                x-text="(globalCustomerHint?.totals?.shop_count || 0) + ' shop'"></b>
                                                            ·
                                                            <b
                                                                x-text="(globalCustomerHint?.totals?.order_count || 0) + ' đơn'"></b>
                                                            ·
                                                            <b
                                                                x-text="formatPrice(globalCustomerHint?.totals?.total_spent || 0)"></b>
                                                        </div>
                                                    </div>
                                                </template>

                                                <button type="button" class="pos-gc-hint__btn"
                                                    x-on:click.stop="openGlobalCustomerLookup()">
                                                    Xem lịch sử toàn quốc →
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <?php
                                $tgs_customer_search_html = ob_get_clean();
                                if (!$tgs_touch_theme) {
                                    echo $tgs_customer_search_html;
                                }
                                ?>

                                <!--
                                    Ba nút này mở TRANG CÓ SẴN, không dựng màn riêng — các trang
                                    đó đã có lọc theo cột, lọc theo ngày, xuất Excel, xem lại bill.

                                    Tên nút nói rõ PHẠM VI, vì đó mới là thứ hay nhầm:
                                      • "tại shop này"  → chỉ khách của shop đang đứng
                                      • "toàn quốc"     → cả hệ thống, GỒM CẢ shop này
                                -->
                                <div class="pos-compact-customer__actions pos-compact-customer__actions--inline">
                                    <button type="button"
                                        class="pos-compact-menu__btn pos-compact-customer-action w-full"
                                        x-on:click="openTodayOrdersScreen()">Khách mua hôm
                                        nay</button>
                                    <!--
                                        LUÔN mở được, không phụ thuộc đã chọn khách hay chưa.
                                        Có SĐT thì lọc sẵn theo khách đó; chưa có thì mở nguyên
                                        sổ chăm sóc khách hàng — vẫn tra được bằng tay ngay
                                        trong đó.
                                    -->
                                    <button type="button" class="pos-compact-menu__btn pos-compact-customer-action"
                                        x-on:click="openCustomerCareScreen()" :title="hasIdentifiedCustomer()
                                            ? 'Lịch sử mua của khách đang chọn — chỉ tại shop này'
                                            : 'Mở sổ chăm sóc khách hàng của shop này'">Lịch sử khách tại
                                        shop</button>
                                    <!--
                                        Thay chỗ nút "Xem doanh thu" cũ. Doanh thu vẫn vào được
                                        bằng Menu → Tổng quan; còn tra khách xuyên shop thì trước
                                        đó không có đường nào ngoài việc gõ đúng số vào ô tìm.
                                    -->
                                    <button type="button" class="pos-compact-menu__btn pos-compact-customer-action"
                                        x-on:click="openGlobalCustomerLookup()"
                                        title="Tra lịch sử mua của khách trên toàn hệ thống, gồm cả shop này">Lịch sử
                                        toàn quốc</button>
                                </div>
                            </div>

                            <?php $tgs_fold_open('Thông tin khách hàng', 'mã KH · tên · địa chỉ · MST · email'); ?>
                            <div class="pos-compact-customer__details" style="gap:8px 10px">
                                <div class="pos-compact-field">
                                    <label class="pos-compact-field__label">Mã KH</label>
                                    <div class="pos-compact-field__input-wrap">
                                        <input type="text" class="pos-compact-input pos-compact-input--inline-edit" readonly
                                            :value="compactCustomerCodeDisplay()"
                                            placeholder="— tự động điền khi chọn khách —"
                                            style="font-weight:600;letter-spacing:.3px">
                                    </div>
                                </div>
                                <div class="pos-compact-field">
                                    <label class="pos-compact-field__label">Tên KH</label>
                                    <div class="pos-compact-field__input-wrap">
                                        <input type="text" class="pos-compact-input pos-compact-input--inline-edit"
                                            data-compact-customer-field="name"
                                            :value="isCompactCustomerFieldEditing('name') ? compactCustomerDrafts.name : compactCustomerNameDisplay()"
                                            x-on:input="compactCustomerDrafts.name = $event.target.value"
                                            x-on:blur="saveCompactCustomerField('name')"
                                            x-on:keydown.enter.prevent="saveCompactCustomerField('name')"
                                            x-on:keydown.escape.prevent="cancelCompactCustomerFieldEdit('name')"
                                            :readonly="!isCompactCustomerFieldEditing('name')">
                                        <button type="button" class="pos-compact-field__edit-btn"
                                            :class="isCompactCustomerFieldSaved('name') ? 'is-saved' : ''"
                                            x-on:mousedown.prevent="null"
                                            x-on:click="isCompactCustomerFieldEditing('name') ? saveCompactCustomerField('name') : startCompactCustomerFieldEdit('name')"
                                            :disabled="!canEditCompactCustomerField() || compactCustomerSavingField === 'name'">
                                            <template x-if="compactCustomerSavingField === 'name'">
                                                <span>...</span>
                                            </template>
                                            <template
                                                x-if="compactCustomerSavingField !== 'name' && isCompactCustomerFieldSaved('name')">
                                                <span class="pos-compact-field__edit-btn-icon" aria-label="Đã lưu">
                                                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"
                                                        fill="currentColor">
                                                        <path fill-rule="evenodd"
                                                            d="M16.704 5.29a1 1 0 010 1.42l-7.2 7.2a1 1 0 01-1.415 0l-3-3a1 1 0 111.415-1.42l2.293 2.294 6.493-6.494a1 1 0 011.414 0z"
                                                            clip-rule="evenodd" />
                                                    </svg>
                                                </span>
                                            </template>
                                            <template
                                                x-if="compactCustomerSavingField !== 'name' && !isCompactCustomerFieldSaved('name')">
                                                <span
                                                    x-text="isCompactCustomerFieldEditing('name') ? 'Lưu' : 'Sửa'"></span>
                                            </template>
                                        </button>
                                    </div>
                                </div>
                                <div class="pos-compact-field">
                                    <label class="pos-compact-field__label">Địa chỉ</label>
                                    <div class="pos-compact-field__input-wrap">
                                        <input type="text" class="pos-compact-input pos-compact-input--inline-edit"
                                            data-compact-customer-field="address"
                                            :value="isCompactCustomerFieldEditing('address') ? compactCustomerDrafts.address : getCompactCustomerField('address')"
                                            x-on:input="compactCustomerDrafts.address = $event.target.value"
                                            x-on:blur="saveCompactCustomerField('address')"
                                            x-on:keydown.enter.prevent="saveCompactCustomerField('address')"
                                            x-on:keydown.escape.prevent="cancelCompactCustomerFieldEdit('address')"
                                            :readonly="!isCompactCustomerFieldEditing('address')">
                                        <button type="button" class="pos-compact-field__edit-btn"
                                            :class="isCompactCustomerFieldSaved('address') ? 'is-saved' : ''"
                                            x-on:mousedown.prevent="null"
                                            x-on:click="isCompactCustomerFieldEditing('address') ? saveCompactCustomerField('address') : startCompactCustomerFieldEdit('address')"
                                            :disabled="!canEditCompactCustomerField() || compactCustomerSavingField === 'address'">
                                            <template x-if="compactCustomerSavingField === 'address'">
                                                <span>...</span>
                                            </template>
                                            <template
                                                x-if="compactCustomerSavingField !== 'address' && isCompactCustomerFieldSaved('address')">
                                                <span class="pos-compact-field__edit-btn-icon" aria-label="Đã lưu">
                                                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"
                                                        fill="currentColor">
                                                        <path fill-rule="evenodd"
                                                            d="M16.704 5.29a1 1 0 010 1.42l-7.2 7.2a1 1 0 01-1.415 0l-3-3a1 1 0 111.415-1.42l2.293 2.294 6.493-6.494a1 1 0 011.414 0z"
                                                            clip-rule="evenodd" />
                                                    </svg>
                                                </span>
                                            </template>
                                            <template
                                                x-if="compactCustomerSavingField !== 'address' && !isCompactCustomerFieldSaved('address')">
                                                <span
                                                    x-text="isCompactCustomerFieldEditing('address') ? 'Lưu' : 'Sửa'"></span>
                                            </template>
                                        </button>
                                    </div>
                                </div>
                                <div class="pos-compact-field">
                                    <label class="pos-compact-field__label">MST</label>
                                    <div class="pos-compact-field__input-wrap">
                                        <input type="text" class="pos-compact-input pos-compact-input--inline-edit"
                                            data-compact-customer-field="tax_code"
                                            :value="isCompactCustomerFieldEditing('tax_code') ? compactCustomerDrafts.tax_code : getCompactCustomerField('tax_code')"
                                            x-on:input="compactCustomerDrafts.tax_code = $event.target.value"
                                            x-on:blur="saveCompactCustomerField('tax_code')"
                                            x-on:keydown.enter.prevent="saveCompactCustomerField('tax_code')"
                                            x-on:keydown.escape.prevent="cancelCompactCustomerFieldEdit('tax_code')"
                                            :readonly="!isCompactCustomerFieldEditing('tax_code')">
                                        <button type="button" class="pos-compact-field__edit-btn"
                                            :class="isCompactCustomerFieldSaved('tax_code') ? 'is-saved' : ''"
                                            x-on:mousedown.prevent="null"
                                            x-on:click="isCompactCustomerFieldEditing('tax_code') ? saveCompactCustomerField('tax_code') : startCompactCustomerFieldEdit('tax_code')"
                                            :disabled="!canEditCompactCustomerField() || compactCustomerSavingField === 'tax_code'">
                                            <template x-if="compactCustomerSavingField === 'tax_code'">
                                                <span>...</span>
                                            </template>
                                            <template
                                                x-if="compactCustomerSavingField !== 'tax_code' && isCompactCustomerFieldSaved('tax_code')">
                                                <span class="pos-compact-field__edit-btn-icon" aria-label="Đã lưu">
                                                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"
                                                        fill="currentColor">
                                                        <path fill-rule="evenodd"
                                                            d="M16.704 5.29a1 1 0 010 1.42l-7.2 7.2a1 1 0 01-1.415 0l-3-3a1 1 0 111.415-1.42l2.293 2.294 6.493-6.494a1 1 0 011.414 0z"
                                                            clip-rule="evenodd" />
                                                    </svg>
                                                </span>
                                            </template>
                                            <template
                                                x-if="compactCustomerSavingField !== 'tax_code' && !isCompactCustomerFieldSaved('tax_code')">
                                                <span
                                                    x-text="isCompactCustomerFieldEditing('tax_code') ? 'Lưu' : 'Sửa'"></span>
                                            </template>
                                        </button>
                                    </div>
                                </div>
                                <div class="pos-compact-field" style="grid-column:span 2">
                                    <label class="pos-compact-field__label">Email</label>
                                    <div class="pos-compact-field__input-wrap">
                                        <input type="text" class="pos-compact-input pos-compact-input--inline-edit"
                                            data-compact-customer-field="email"
                                            :value="isCompactCustomerFieldEditing('email') ? compactCustomerDrafts.email : getCompactCustomerField('email')"
                                            x-on:input="compactCustomerDrafts.email = $event.target.value"
                                            x-on:blur="saveCompactCustomerField('email')"
                                            x-on:keydown.enter.prevent="saveCompactCustomerField('email')"
                                            x-on:keydown.escape.prevent="cancelCompactCustomerFieldEdit('email')"
                                            :readonly="!isCompactCustomerFieldEditing('email')">
                                        <button type="button" class="pos-compact-field__edit-btn"
                                            :class="isCompactCustomerFieldSaved('email') ? 'is-saved' : ''"
                                            x-on:mousedown.prevent="null"
                                            x-on:click="isCompactCustomerFieldEditing('email') ? saveCompactCustomerField('email') : startCompactCustomerFieldEdit('email')"
                                            :disabled="!canEditCompactCustomerField() || compactCustomerSavingField === 'email'">
                                            <template x-if="compactCustomerSavingField === 'email'">
                                                <span>...</span>
                                            </template>
                                            <template
                                                x-if="compactCustomerSavingField !== 'email' && isCompactCustomerFieldSaved('email')">
                                                <span class="pos-compact-field__edit-btn-icon" aria-label="Đã lưu">
                                                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"
                                                        fill="currentColor">
                                                        <path fill-rule="evenodd"
                                                            d="M16.704 5.29a1 1 0 010 1.42l-7.2 7.2a1 1 0 01-1.415 0l-3-3a1 1 0 111.415-1.42l2.293 2.294 6.493-6.494a1 1 0 011.414 0z"
                                                            clip-rule="evenodd" />
                                                    </svg>
                                                </span>
                                            </template>
                                            <template
                                                x-if="compactCustomerSavingField !== 'email' && !isCompactCustomerFieldSaved('email')">
                                                <span
                                                    x-text="isCompactCustomerFieldEditing('email') ? 'Lưu' : 'Sửa'"></span>
                                            </template>
                                        </button>
                                    </div>
                                </div>
                            </div>
                            <?php $tgs_fold_close(); ?>

                        </div>
                    </div>

                    <div class="pos-compact-summary">
                        <div class="pos-compact-field">
                            <div class="pos-compact-note-head">
                                <label class="pos-compact-field__label">Ghi chú tổng</label>
                                <button type="button" class="pos-compact-note-expand" x-on:click="openCartNoteModal()"
                                    title="Mở rộng để nhập ghi chú dài">
                                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none"
                                        stroke="currentColor" stroke-width="2" stroke-linecap="round"
                                        stroke-linejoin="round">
                                        <path d="M15 3h6v6M9 21H3v-6M21 3l-7 7M3 21l7-7" />
                                    </svg>
                                    <span>Mở rộng</span>
                                </button>
                            </div>
                            <textarea class="pos-compact-textarea" x-model="orderNote" :readonly="isGiftApprovalLocked()"
                                x-on:input="handleCartNoteInput($event)" placeholder="Ghi chú hóa đơn..."></textarea>
                        </div>

                        <div class="pos-compact-summary__totals" :class="getPaymentCardClass()"
                            x-init="initPaymentCardPrefs()">
                            <?php
                            /*
                             * Giao diện điện thoại: hai ô hay dùng nhất lúc chốt đơn — tìm khách
                             * và Hình thức TT — ghim luôn vào dải tiền, khỏi cuộn đi tìm.
                             */
                            if ($tgs_touch_theme && isset($tgs_customer_search_html)) {
                                echo $tgs_customer_search_html;
                            }
                            if ($tgs_touch_theme && isset($tgs_payment_field_html)) {
                                echo $tgs_payment_field_html;
                            }
                            ?>
                            <div class="pos-pay-tools">
                                <button type="button" class="pos-pay-tool" x-on:click="togglePaymentCardMini()">
                                    <template x-if="!isPaymentCardMini">
                                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none"
                                            stroke="currentColor" stroke-width="2" stroke-linecap="round"
                                            stroke-linejoin="round">
                                            <path d="M4 14h6v6M20 10h-6V4M14 10l7-7M3 21l7-7" />
                                        </svg>
                                    </template>
                                    <template x-if="isPaymentCardMini">
                                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none"
                                            stroke="currentColor" stroke-width="2" stroke-linecap="round"
                                            stroke-linejoin="round">
                                            <path d="M15 3h6v6M9 21H3v-6M21 3l-7 7M3 21l7-7" />
                                        </svg>
                                    </template>
                                    <span x-text="isPaymentCardMini ? 'Mở rộng' : 'Thu gọn'"></span>
                                </button>
                            </div>

                            <div class="pos-compact-summary__line pos-pay-detail">
                                <span>Tiền hàng</span>
                                <strong x-text="formatNumber(getTotalPrice())"></strong>
                            </div>
                            <div class="pos-compact-summary__line pos-pay-detail">
                                <span>Chiết khấu</span>
                                <strong x-text="formatNumber(getCombinedDiscountTotal())"></strong>
                            </div>
                            <div class="pos-compact-summary__line pos-compact-summary__line--grand">
                                <span>Tổng thanh toán</span>
                                <strong x-text="formatNumber(getTotalWithTax()) + ' đ'"></strong>
                            </div>
                            <!--
                                ═══════════════════════════════════════════════════════════
                                DẢI ĐỐI TRỪ — chỉ hiện khi hoá đơn này đang gánh một phiếu hoàn
                                ═══════════════════════════════════════════════════════════

                                Bản chất vẫn là HAI phiếu: một phiếu hoàn và một phiếu bán mới.
                                Dải này không tạo ra phiếu thứ ba, nó chỉ trả lời câu duy nhất
                                nhân viên cần biết lúc đứng quầy: rốt cuộc thu thêm bao nhiêu,
                                hay trả lại khách bao nhiêu.

                                Luôn hiện, không phải bấm gì — giấu vào tab hay panel phụ thì
                                đúng lúc cần nhất lại không thấy.
                            -->
                            <div x-show="hasPendingExchangeReturn()" x-cloak class="pos-offset-strip">
                                <div class="pos-offset-strip__head">
                                    <span>Hoàn hàng kết hợp đổi trả</span>
                                    <button type="button" class="pos-offset-strip__drop"
                                        x-on:click="cancelPendingExchangeReturn()"
                                        title="Bỏ phần hoàn, quay lại bán hàng bình thường">Bỏ phần hoàn</button>
                                </div>
                                <div class="pos-offset-strip__line">
                                    <span>Phiếu hoàn <strong x-text="pendingExchangeSaleCode()"></strong></span>
                                    <strong x-text="'−' + formatNumber(getPendingExchangeRefundTotal())"></strong>
                                </div>
                                <div class="pos-offset-strip__line">
                                    <span>Hàng bán mới</span>
                                    <strong x-text="formatNumber(getTotalWithTax())"></strong>
                                </div>
                                <div class="pos-offset-strip__result"
                                    :class="getPendingExchangeDifference() >= 0 ? 'is-collect' : 'is-refund'">
                                    <span x-text="getPendingExchangeDifference() >= 0
                                        ? 'Khách trả thêm' : 'Trả lại khách'"></span>
                                    <strong
                                        x-text="formatNumber(Math.abs(getPendingExchangeDifference())) + ' đ'"></strong>
                                </div>
                                <!-- Nói rõ phần chênh sẽ thu qua hình thức nào — đúng hình thức
                                     đang chọn ở "HÌNH THỨC TT", không còn ép tiền mặt như trước. -->
                                <div class="pos-offset-strip__line" x-show="getPendingExchangeDifference() > 0" x-cloak>
                                    <span>Thu qua</span>
                                    <strong x-text="getExchangeExtraMethodLabel()"></strong>
                                </div>
                                <!-- Luồng đối trừ không chi tiền mặt lại cho khách — chỉ thu
                                     thêm hoặc thu đủ. Thiếu thì phải bổ sung hàng, không có
                                     đường "trả lại khách" ở đây (xem hasExchangeRefundShortfall()). -->
                                <p x-show="hasExchangeRefundShortfall()" x-cloak class="pos-offset-strip__warning">
                                    Hàng bán mới chưa đủ bù phiếu hoàn. Chọn thêm hàng cho đủ,
                                    hoặc bấm "Bỏ phần hoàn" để huỷ.
                                </p>
                            </div>

                            <button type="button" class="pos-compact-menu__btn pos-compact-menu__btn--light"
                                :class="shouldFlashCompactPromotionButton() ? 'pos-compact-promo-trigger is-alert' : ''"
                                :disabled="isGiftApprovalLocked()"
                                x-on:click="openCompactPromotionModalChecked()">
                                <span class="inline-flex items-center gap-1.5">
                                    Khuyến mãi
                                    <span x-show="isWaitingStockSync()" class="pos-sync-dot"
                                        title="Đang đối chiếu tồn & giá mới nhất — vẫn bấm được"></span>
                                </span>
                                <span x-show="hasCompactPromotionRows()"
                                    class="ml-1 rounded-full bg-white/80 px-1.5 py-0.5 text-[10px]"
                                    x-text="promotionSelectionRows.length"></span>
                            </button>
                            <!--
                                Hoá đơn đối trừ đi ĐƯỜNG RIÊNG, không dùng nút Thanh toán
                                thường: nó kéo theo cả chuỗi chọn hình thức trả, thu tiền,
                                QR — mà đối trừ thì luôn tiền mặt và số tiền đã chốt sẵn.
                                Một nút riêng, một hộp xác nhận, xong.
                            -->
                            <button type="button" class="pos-compact-submit pos-compact-submit--offset"
                                x-show="hasPendingExchangeReturn()" x-cloak
                                :disabled="!canStartCompactCheckout() || hasExchangeRefundShortfall()"
                                x-on:click="openExchangeConfirmModal()">
                                Xác nhận hoàn kết hợp đổi trả
                            </button>
                            <button type="button" class="pos-compact-submit" x-show="!hasPendingExchangeReturn()"
                                :disabled="!canStartCompactCheckout()" x-on:click="handleCompactCheckout()">
                                <span x-show="!isCompactCheckoutBusy()"
                                    class="inline-flex items-center justify-center gap-1.5">
                                    Thanh toán
                                    <!-- Đang đối chiếu tồn/giá ở nền: CHỈ là chấm nhỏ báo hiệu,
                                         nút vẫn bấm được bình thường. Bấm lúc này thì
                                         ensureCartReady() chờ hộ rồi mới chốt đơn. -->
                                    <span x-show="isWaitingStockSync()" class="pos-sync-dot"
                                        title="Đang đối chiếu tồn & giá mới nhất — vẫn bấm được"></span>
                                </span>
                                <span x-show="isCompactCheckoutBusy()"
                                    class="inline-flex items-center justify-center gap-2" aria-label="Đang xử lý">
                                    <span x-show="isVerifyingCart">Đang kiểm tra tồn…</span>
                                    <svg class="h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none"
                                        xmlns="http://www.w3.org/2000/svg">
                                        <circle cx="12" cy="12" r="9" stroke="currentColor" stroke-opacity="0.25"
                                            stroke-width="3"></circle>
                                        <path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="3"
                                            stroke-linecap="round"></path>
                                    </svg>
                                </span>
                            </button>
                            <!--
                                GHI (THU SAU) — bán nợ: tạo đơn + đẩy HTsoft nhưng KHÔNG sinh
                                phiếu thu. Dùng khi khách chưa trả / phòng lúc lỗi. Thu tiền sau
                                ở "Lịch sử thanh toán". Ẩn khi đơn đang đối trừ đổi trả.
                            -->
                            <button type="button" class="pos-compact-menu__btn pos-compact-menu__btn--light"
                                x-show="!hasPendingExchangeReturn()"
                                :disabled="!canStartCompactCheckout() || isCompactCheckoutBusy()"
                                title="Ghi phiếu bán nợ — thu tiền của khách sau (không sinh phiếu thu)"
                                x-on:click="ghiThuSau()">
                                Ghi (thu sau)
                            </button>
                        </div>
                    </div>
                </section>
            </div>
        </div>
        <?php endif; ?>

        <?php if ($is_compact_layout) : ?>
        <!-- Không padding: hộp thoại chiếm trọn màn hình, xem .pos-compact-page-modal__dialog -->
        <?php
        /*
         * Modal đổi mật khẩu — mở từ dropdown tài khoản ở header.
         *
         * ĐẶT Ở GỐC, cạnh hộp thoại trang con. Đặt lẫn vào trong modal hoá đơn
         * (x-show="showReceiptModal") thì nó nằm trong một nhánh DOM đang ẩn:
         * gọi open() vẫn chạy, style vẫn đổi, mà không có gì hiện ra cả.
         */
        include TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-change-password-modal.php';

        /*
         * Dải tóm tắt hoạt động + hướng dẫn lần đầu.
         *
         * ĐẶT Ở GỐC như modal trên: hướng dẫn phải nằm trên mọi lớp phủ khác,
         * mà lồng vào trong một nhánh đang ẩn thì nó không bao giờ hiện ra.
         *
         * ── KHÔNG NẠP CHO LUỒNG MÀN CHẠM BẢN 2 ──────────────────────────
         *
         * Cả hai phần trong file này đều dựng cho màn máy bàn:
         *
         *   • Dải "Hoạt động hôm nay của shop" ghim đè lên nội dung — trên khổ
         *     390px nó chiếm gần một phần tư màn, che đúng phần đang đọc.
         *   • Hướng dẫn lần đầu neo vào [data-compact-page-trigger], tức mấy
         *     mục trong menu của màn máy bàn. Luồng mới không dựng menu đó, nên
         *     hướng dẫn sẽ trỏ vào chỗ trống.
         *
         * Bỏ HẲN chứ không ẩn bằng CSS: file này còn hỏi thống kê hoạt động,
         * ẩn đi thì vẫn tốn truy vấn cho một khối không ai thấy.
         */
        if (!class_exists('TGS_POS_Mobile_V2') || !TGS_POS_Mobile_V2::is_active()) {
            include TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-onboarding-tour.php';
        }
        ?>

        <div id="pos-compact-page-modal" class="fixed inset-0 items-center justify-center pos-compact-page-modal pos-compact-page-modal--responsive"
            style="display:none;">
            <div class="fixed inset-0 pos-compact-page-modal__backdrop"
                style="background: rgba(2, 6, 23, 0.38);" data-compact-page-close="1">
            </div>
            <div class="pos-compact-page-modal__dialog relative">
                <!--
                    THANH TIÊU ĐỀ PHẢI NÓI ĐƯỢC HAI ĐIỀU: đang ở đâu, và về lại
                    bằng cách nào.

                    Từ lúc hộp thoại chiếm trọn màn hình, không còn thấy màn bán
                    hàng phía sau nữa — nhân viên mất mốc, có người không biết
                    đường quay ra. Nên thanh này tô màu đậm (rõ là lớp phủ, không
                    phải trang mới), nút đóng to, có dấu ✕ và nhắc luôn phím Esc.
                -->
                <div class="pos-compact-page-modal__header">
                    <div class="min-w-0">
                        <div class="pos-compact-page-modal__eyebrow">Tiện ích</div>
                        <div id="pos-compact-page-modal-title" class="pos-compact-page-modal__name">
                            Tiện ích
                        </div>
                    </div>
                    <div class="flex items-center gap-3">
                        <span class="pos-compact-page-modal__hint">Nhấn <kbd>Esc</kbd> để quay lại</span>
                        <button type="button" class="pos-compact-page-modal__close" data-compact-page-close="1">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"
                                stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M19 12H5M11 18l-6-6 6-6" />
                            </svg>
                            <span class="pos-compact-page-modal__close-label">Quay lại bán hàng</span>
                        </button>
                    </div>
                </div>
                <div class="pos-compact-page-modal__body">
                    <!-- Màn chạm dùng khung một-iframe này như cũ. -->
                    <iframe id="pos-compact-page-modal-iframe" src="about:blank"
                        class="pos-compact-page-modal__iframe"></iframe>
                    <div id="pos-compact-page-modal-loading" class="pos-compact-page-modal__loading"
                        style="display:none;">
                        Đang tải...
                    </div>
                </div>
            </div>
        </div>

        <div x-show="showCompactPromotionModal" x-cloak x-on:keydown.window.enter="handleCompactPromotionEnter($event)"
            class="fixed inset-0 flex items-center justify-center p-4 pos-compact-promo-modal">
            <div class="fixed inset-0" style="background: rgba(2, 6, 23, 0.35);"
                x-on:click="closeCompactPromotionModal()"></div>
            <div class="pos-compact-search-modal__dialog relative">
                <div class="pos-compact-search-modal__header">
                    <div>
                        <div class="pos-compact-brand__eyebrow">Khuyến mãi</div>
                        <div class="text-sm font-semibold text-slate-800">Chọn quà tặng / giá khuyến mãi trước khi thanh
                            toán</div>
                    </div>
                </div>
                <div class="pos-compact-search-modal__body">
                    <div class="p-3 space-y-3">
                        <div class="flex flex-wrap gap-2">
                            <span class="pos-promo-chip">
                                <strong x-text="promotionSelectionRows.length"></strong> dòng khuyến mãi
                            </span>
                            <span class="pos-promo-chip">
                                <strong x-text="Object.keys(selectedPromotionRowKeys || {}).length"></strong> đã chọn
                            </span>
                            <span x-show="hasPromotionPendingActions()" class="pos-promo-chip pos-promo-chip--warn">
                                <strong x-text="getPromotionPendingActionCount()"></strong> mục chưa hoàn tất
                            </span>
                            <span x-show="promotionSearchKeyword.trim() !== ''" x-cloak
                                class="pos-promo-chip pos-promo-chip--filter">
                                Đang lọc:
                                <strong x-text="getVisiblePromotionSelectionRows().length"></strong> dòng
                            </span>
                            <!-- Mở bảng là hỏi lại tồn & chương trình. Nói rõ đang
                                 hỏi, vì trong lúc đó nút thanh toán bị mờ. -->
                            <span x-show="isCheckingPromotions || isPromotionCheckQueued" x-cloak
                                class="pos-promo-chip pos-promo-chip--filter">
                                <span class="pos-promo-chip__spinner"></span>
                                Đang cập nhật tồn &amp; chương trình…
                            </span>
                            <?php do_action('tgs_pos_promotion_chip_actions'); ?>
                        </div>

                        <!-- Kết quả của cú tick vừa rồi. Đặt ngay đầu modal vì
                             toast ở góc màn hình bị chính modal này che, thu ngân
                             tick xong không biết đã ăn khuyến mãi hay chưa. -->
                        <div x-show="promotionSelectionNotice" x-cloak class="pos-promo-alert" :class="{
                                'pos-promo-alert--ok': promotionSelectionNotice && promotionSelectionNotice.action === 'applied',
                                'pos-promo-alert--warn': promotionSelectionNotice && promotionSelectionNotice.action === 'removed',
                                'pos-promo-alert--stop': promotionSelectionNotice && promotionSelectionNotice.action === 'blocked'
                            }">
                            <span class="pos-promo-alert__icon" aria-hidden="true"
                                x-text="promotionSelectionNotice && promotionSelectionNotice.action === 'applied' ? '✓' : '!'"></span>
                            <div class="pos-promo-alert__body">
                                <div class="pos-promo-alert__title" x-text="getPromotionSelectionNoticeTitle()"></div>
                                <div class="pos-promo-alert__desc" x-text="getPromotionSelectionNoticeDetail()"></div>
                            </div>
                            <div class="pos-promo-alert__actions">
                                <button type="button" class="pos-promo-alert__btn"
                                    x-show="promotionSelectionNotice && promotionSelectionNotice.action === 'removed'"
                                    x-on:click="undoPromotionSelectionNotice()">Chọn lại</button>
                                <button type="button" class="pos-promo-alert__close" title="Bỏ qua"
                                    x-on:click="dismissPromotionSelectionNotice()">×</button>
                            </div>
                        </div>

                        <div class="pos-promo-search">
                            <span class="pos-promo-search__icon" aria-hidden="true">
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none"
                                    stroke="currentColor" stroke-width="2" stroke-linecap="round"
                                    stroke-linejoin="round">
                                    <circle cx="11" cy="11" r="7" />
                                    <path d="M20 20l-3.5-3.5" />
                                </svg>
                            </span>
                            <input type="text" class="pos-promo-search__input" x-model="promotionSearchKeyword"
                                placeholder="Lọc theo mã hàng hoặc tên hàng...">
                            <button type="button" x-show="promotionSearchKeyword !== ''" x-cloak
                                class="pos-promo-search__clear" x-on:click="clearPromotionSearch()"
                                title="Xóa bộ lọc">×</button>
                        </div>

                        <div class="pos-promo-table-wrap">
                            <table class="pos-compact-table pos-compact-table--promo">
                                <thead>
                                    <tr>
                                        <th data-promo-key="chon">Chọn</th>
                                        <th data-promo-key="loai" class="text-left">Loại</th>
                                        <th data-promo-key="sku" class="text-left">Mã hàng</th>
                                        <th data-promo-key="ten" class="text-left">Tên hàng</th>
                                        <th data-promo-key="dvt" class="text-left">ĐVT</th>
                                        <th data-promo-key="sl_tang">SL tặng</th>
                                        <th data-promo-key="sl_ton">SL tồn</th>
                                        <th data-promo-key="gia_le">Giá bán lẻ</th>
                                        <th data-promo-key="gia_km">Giá KM</th>
                                        <th data-promo-key="da_chon">Đã chọn</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <!-- Bấm cả dòng cũng tick được: ô tick 18px giữa bảng vài chục
                                         dòng quá nhỏ, thu ngân bấm trượt tưởng máy đơ. -->
                                    <template x-for="row in getVisiblePromotionSelectionRows()"
                                        :key="'compact_promo_row_' + row.rowKey">
                                        <tr :class="[
                                                (row.rowType === 'gift' || row.rowType === 'lowest_gift_bundle') ? 'is-promo-kind-gift' : 'is-promo-kind-sale',
                                                row.selected ? 'is-promo-selected' : '',
                                                row.outOfStock ? 'is-promo-out' : (getPromotionSelectionRowVisualDisabledReason(row) !== '' ? 'is-promo-off' : 'is-promo-pickable')
                                            ]"
                                            :title="row.outOfStock ? 'Hết tồn — không xuất quà được' : (getPromotionSelectionRowVisualDisabledReason(row) !== '' ? 'Không thể chọn thêm quà theo giới hạn đơn' : 'Bấm vào dòng để chọn / bỏ chọn')"
                                            x-on:click="togglePromotionSelectionRow(row.rowKey)">
                                            <td data-promo-key="chon" class="text-center">
                                                <span class="pos-promo-check" aria-hidden="true"
                                                    :class="[row.selected ? 'is-checked' : '', getPromotionSelectionRowVisualDisabledReason(row) !== '' ? 'is-locked' : '']">
                                                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"
                                                        fill="currentColor" class="h-3.5 w-3.5">
                                                        <path fill-rule="evenodd"
                                                            d="M16.704 5.29a1 1 0 010 1.42l-7.2 7.2a1 1 0 01-1.415 0l-3.2-3.2a1 1 0 111.414-1.42l2.493 2.494 6.493-6.494a1 1 0 011.415 0z"
                                                            clip-rule="evenodd" />
                                                    </svg>
                                                </span>
                                            </td>
                                            <!-- "TẶNG 2" / "GIẢM 30%": đọc nhãn là biết loại ưu đãi và
                                                 mức ưu đãi, khỏi phải dò hai cột giá. -->
                                            <td data-promo-key="loai" class="text-left">
                                                <span class="pos-promo-tag"
                                                    :class="row.outOfStock ? 'pos-promo-tag--off' : ((row.rowType === 'gift' || row.rowType === 'lowest_gift_bundle') ? 'pos-promo-tag--gift' : 'pos-promo-tag--sale')"
                                                    x-text="row.outOfStock ? 'HẾT TỒN' : getPromotionSelectionRowTypeLabel(row)"></span>
                                            </td>
                                            <td data-promo-key="sku" class="text-left"
                                                x-text="row.rowType === 'lowest_gift_bundle' ? '' : row.sku"></td>
                                            <td data-promo-key="ten" class="text-left">
                                                <div x-text="row.productName"></div>
                                                <!-- Nhãn phân biệt hai dòng quà trông y hệt nhau:
                                                     cùng mã hàng, cùng chương trình, nhưng do hai
                                                     nhóm quy tắc khác nhau sinh ra. -->
                                                <div x-show="row.rowType === 'gift' && getGiftGroupLabel(row)"
                                                    class="pos-promo-trigger" x-text="getGiftGroupLabel(row)"></div>
                                            </td>
                                            <td data-promo-key="dvt" class="text-left"
                                                x-text="row.rowType === 'lowest_gift_bundle' ? '' : row.unitName"></td>
                                            <td data-promo-key="sl_tang"
                                                x-text="row.rowType === 'lowest_gift_bundle' ? '' : (row.giftQty > 0 ? formatNumber(row.giftQty) : '')"></td>
                                            <td data-promo-key="sl_ton"
                                                :class="row.rowType !== 'lowest_gift_bundle' && (row.rowType === 'gift' || row.rowType === 'lowest_gift_bundle') && getPromotionSelectionRowDisplayStock(row) <= 0 ? 'text-red-600 font-semibold' : ''"
                                                x-text="row.rowType === 'lowest_gift_bundle' ? '' : ((row.rowType === 'gift') ? formatNumber(getPromotionSelectionRowDisplayStock(row)) : '')">
                                            </td>
                                            <!-- Hàng tặng: 0đ, KHÔNG hiện giá bán lẻ của mã đó -->
                                            <td data-promo-key="gia_le">
                                                <template x-if="row.rowType === 'gift'">
                                                    <span class="pos-promo-free">0đ</span>
                                                </template>
                                                <template x-if="row.rowType !== 'gift' && row.rowType !== 'lowest_gift_bundle'">
                                                    <span
                                                        :class="row.promoPrice !== '' && row.promoPrice < row.retailPrice ? 'pos-promo-old-price' : ''"
                                                        x-text="row.retailPrice > 0 ? formatPrice(row.retailPrice) : ''"></span>
                                                </template>
                                            </td>
                                            <td data-promo-key="gia_km"
                                                x-text="row.rowType === 'lowest_gift_bundle' ? '' : (row.promoPrice !== '' ? formatPrice(row.promoPrice) : '')"></td>
                                            <td data-promo-key="da_chon"
                                                x-text="row.rowType === 'lowest_gift_bundle' ? '' : formatNumber(row.selectedQty || 0)">
                                            </td>
                                        </tr>
                                    </template>
                                    <tr x-show="promotionSelectionRows.length === 0">
                                        <td colspan="10" class="pos-compact-table__empty">Không có lựa chọn khuyến mãi
                                            cần xác nhận.</td>
                                    </tr>
                                    <!-- Có khuyến mãi nhưng bộ lọc không khớp: phải báo khác hẳn
                                         trường hợp trên, nếu không NVBH tưởng đơn hết khuyến mãi. -->
                                    <tr x-show="promotionSelectionRows.length > 0 && getVisiblePromotionSelectionRows().length === 0"
                                        x-cloak>
                                        <td colspan="10" class="pos-compact-table__empty">
                                            Không có dòng nào khớp
                                            "<span class="font-semibold" x-text="promotionSearchKeyword"></span>".
                                            <button type="button" class="pos-promo-clear-link"
                                                x-on:click="clearPromotionSearch()">Xóa bộ lọc</button>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <?php do_action('tgs_pos_compact_promotion_modal_extensions'); ?>

                        <div x-show="hasPromotionPendingActions()" class="pos-promo-hint">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none"
                                stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <circle cx="12" cy="12" r="9" />
                                <path d="M12 8v5M12 16.5h.01" />
                            </svg>
                            <span>Cần chọn đủ quà / HSD / mã định danh thì mới cho thanh toán.</span>
                        </div>
                    </div>
                </div>
                <div class="pos-compact-search-modal__footer">
                    <span
                        class="hidden sm:flex items-center gap-2 rounded-xl border-2 border-orange-400 bg-orange-50 px-3 py-1.5">
                        <kbd
                            class="px-2.5 py-1 rounded-lg bg-orange-500 text-white font-sans text-sm font-extrabold shadow-sm">Enter</kbd>
                        <span class="text-sm font-bold text-orange-900">để tiến hành thanh toán</span>
                    </span>
                    <div class="flex gap-2">
                        <button type="button" class="pos-compact-submit px-4 text-sm"
                            style="background:#f97316; font-size: 13px; min-height:44px;font-weight: 600;"
                            :disabled="!canStartCompactCheckout()"
                            x-on:click="closeCompactPromotionModal(); handleCompactCheckout()">
                            Tiến hành thanh toán
                        </button>
                        <button type="button" class="pos-compact-menu__btn"
                            x-on:click="closeCompactPromotionModal()">Đóng</button>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>

    </div>

    <!-- Product Detail Modal -->
    <div x-show="showProductDetailModal" class="fixed inset-0 z-50 flex items-center justify-center p-4" x-cloak>
        <div class="fixed inset-0 bg-black bg-opacity-50" x-on:click="closeProductDetail()"></div>
        <div class="relative bg-white rounded-2xl w-full max-w-md p-6">
            <div class="flex justify-between items-center mb-4">
                <h3 class="text-lg font-bold text-gray-800">Thông tin sản phẩm</h3>
                <button x-on:click="closeProductDetail()" class="text-gray-400 hover:text-gray-600">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24"
                        stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>
            <div x-show="productDetail" class="space-y-2 text-sm text-gray-700 max-h-80 overflow-y-auto">
                <p><span class="font-semibold">Tên:</span> <span x-text="productDetail?.name"></span></p>
                <p x-show="productDetail?.sku"><span class="font-semibold">SKU:</span> <span class=""
                        x-text="productDetail?.sku"></span></p>
                <p><span class="font-semibold">Giá:</span> <span class="font-semibold text-cyan-600"
                        x-text="formatPrice(productDetail?.price)"></span></p>
                <p><span class="font-semibold">Hiện có:</span> <span x-text="productDetail?.stockQty"></span> đơn vị</p>
                <div>
                    <p class="font-semibold">Mã định danh:</p>
                    <ul class="list-disc list-inside text-xs text-gray-600 space-y-1">
                        <template x-for="(lot, idx) in productDetail?.lotDetails || []"
                            :key="(lot.barcode || idx) + '_' + idx">
                            <li>
                                <span x-text="lot.barcode"></span>
                                <span x-show="hasDisplayValue(lot.lot_code)"> | Lô: <span
                                        x-text="lot.lot_code"></span></span>
                                <span x-show="hasDisplayValue(lot.exp_date)"> | HSD: <span
                                        x-text="lot.exp_date"></span></span>
                            </li>
                        </template>
                        <template x-if="(!productDetail?.lotDetails || productDetail.lotDetails.length === 0)">
                            <template x-for="(code, idx) in productDetail?.lotBarcodes || []" :key="code + '_' + idx">
                                <li class="" x-text="code"></li>
                            </template>
                        </template>
                        <li x-show="!productDetail || (productDetail.lotBarcodes || []).length === 0"
                            class="text-gray-400">Không có mã</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>

    <!-- Close Tab Confirmation Modal -->
    <div x-show="showCloseTabModal" class="fixed inset-0 z-50 flex items-center justify-center p-4" x-cloak>
        <div class="fixed inset-0 bg-black bg-opacity-50" x-on:click="cancelCloseTab()"></div>
        <div class="relative bg-white rounded-2xl w-full max-w-lg p-6 text-center">
            <div class="w-16 h-16 mx-auto mb-4 bg-yellow-100 rounded-full flex items-center justify-center">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-8 w-8 text-yellow-500" fill="none" viewBox="0 0 24 24"
                    stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                </svg>
            </div>
            <h3 class="text-lg font-bold text-gray-800 mb-2">Đóng hóa đơn?</h3>
            <p class="text-sm text-gray-500 mb-6">Bạn có chắc muốn đóng hóa đơn này không? Dữ liệu chưa thanh toán
                sẽ bị
                mất.</p>
            <div class="flex gap-3">
                <button x-on:click="cancelCloseTab()"
                    class="flex-1 py-3 h-12 border border-gray-300 rounded-xl text-sm font-medium text-gray-700 hover:bg-gray-100">Hủy</button>
                <button x-on:click="confirmCloseTab()"
                    class="flex-1 py-3 h-12 bg-red-500 rounded-xl text-sm font-medium text-white hover:bg-red-600">Đóng</button>
            </div>
        </div>
    </div>

    <!--
        Chặn khi CHƯA gửi được hoá đơn vào HTsoft. Hoá đơn phải có ở HTsoft trước
        khi qua bước review thuế; lỗi thì bắt đẩy lại (đơn đã lưu local, đẩy lại
        không tạo trùng). z cao hơn bill/review để luôn nằm trên.
    -->
    <div x-show="showHtsoftPushErrorModal" class="fixed inset-0 z-[100] flex items-center justify-center p-4" x-cloak>
        <div class="fixed inset-0 bg-black bg-opacity-60"></div>
        <div class="relative bg-white rounded-2xl w-full max-w-lg p-6 text-center">
            <div class="w-16 h-16 mx-auto mb-4 bg-red-100 rounded-full flex items-center justify-center">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-8 w-8 text-red-500" fill="none" viewBox="0 0 24 24"
                    stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                </svg>
            </div>
            <h3 class="text-lg font-bold text-gray-800 mb-2">Chưa gửi được hoá đơn vào HTsoft</h3>
            <p class="text-sm text-gray-600 mb-1" x-text="htsoftPushError"></p>
            <p class="text-xs text-gray-400 mb-6">Đơn đã lưu tại quầy. Bấm "Đẩy lại" để gửi vào HTsoft (không tạo hoá đơn trùng).</p>
            <div class="flex gap-3">
                <button x-on:click="showHtsoftPushErrorModal = false"
                    class="flex-1 py-3 h-12 border border-gray-300 rounded-xl text-sm font-medium text-gray-700 hover:bg-gray-100"
                    :disabled="htsoftPushBusy">Để sau</button>
                <button x-on:click="retryHtsoftInvoicePush()"
                    class="flex-1 py-3 h-12 bg-red-500 rounded-xl text-sm font-medium text-white hover:bg-red-600 disabled:opacity-60"
                    :disabled="htsoftPushBusy">
                    <span x-show="!htsoftPushBusy">Đẩy lại HTsoft</span>
                    <span x-show="htsoftPushBusy" x-cloak>Đang đẩy…</span>
                </button>
            </div>
        </div>
    </div>

    <!--
        Quà tặng ngoài chờ kế toán duyệt — modal tìm sản phẩm.
        Xem assets/js/pos-gift-approval.js. Dùng lại window.posProductSimpleSearch
        (nguồn dữ liệu đã tải sẵn cho ô tìm chính), KHÔNG dùng lại modal lô/HSD
        vì phạm vi v1 không hỗ trợ mặt hàng quản lý theo lô.
    -->
    <div x-show="showGiftApprovalModal" class="fixed inset-0 z-50 flex items-center justify-center p-4" x-cloak>
        <div class="fixed inset-0 bg-black bg-opacity-50" x-on:click="closeGiftApprovalModal()"></div>
        <div class="relative bg-white rounded-2xl w-full max-w-xl max-h-[85vh] overflow-hidden flex flex-col">
            <div class="p-4 border-b flex items-center justify-between">
                <div>
                    <h3 class="text-lg font-bold text-gray-800 m-0">Thêm quà tặng ngoài</h3>
                    <p class="text-xs text-gray-500 mt-1 mb-0">Tìm và chọn sản phẩm — dòng thêm vào sẽ là quà 0đ,
                        cần chốt gửi log lên Zalo trước khi thanh toán được.</p>
                </div>
                <button x-on:click="closeGiftApprovalModal()" class="text-gray-400 hover:text-gray-600">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24"
                        stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>
            <div class="p-4 border-b">
                <input type="text" x-model="giftApprovalSearch" x-on:input.debounce.250ms="searchGiftApprovalProducts()"
                    placeholder="Gõ tên hoặc mã hàng…" autofocus
                    class="w-full border border-gray-300 rounded-lg p-2.5 text-sm focus:outline-none focus:border-cyan-500">
            </div>
            <div class="flex-1 overflow-y-auto p-2">
                <template x-if="giftApprovalSearch.trim().length >= 2 && giftApprovalResults.length === 0">
                    <p class="text-sm text-gray-400 text-center py-6">Không tìm thấy sản phẩm.</p>
                </template>
                <template x-for="p in giftApprovalResults" :key="p.id || p.sku">
                    <button type="button"
                        class="w-full text-left flex items-center justify-between gap-3 px-3 py-2.5 rounded-lg hover:bg-cyan-50 border-b border-gray-100"
                        x-on:click="addGiftApprovalItem(p); closeGiftApprovalModal()">
                        <span>
                            <span class="block text-sm font-medium text-gray-800" x-text="p.name"></span>
                            <span class="block text-xs text-gray-400" x-text="p.sku"></span>
                        </span>
                        <span class="text-xs text-gray-400" x-text="'Tồn ' + (p.stock_qty ?? 0)"></span>
                    </button>
                </template>
            </div>
        </div>
    </div>

    <!-- Quà tặng ngoài — hộp xác nhận chốt gửi log kế toán -->
    <div x-show="showGiftApprovalConfirm" class="fixed inset-0 z-50 flex items-center justify-center p-4" x-cloak>
        <div class="fixed inset-0 bg-black bg-opacity-50" x-on:click="closeGiftApprovalConfirm()"></div>
        <div class="relative bg-white rounded-2xl w-full max-w-lg p-6">
            <div class="w-16 h-16 mx-auto mb-4 bg-amber-100 rounded-full flex items-center justify-center">
                <i class="bx bx-gift text-3xl text-amber-500"></i>
            </div>
            <h3 class="text-lg font-bold text-gray-800 mb-2 text-center">Chốt gửi log kế toán?</h3>
            <p class="text-sm text-gray-500 mb-4 text-center">
                Hoá đơn sẽ khoá lại (không sửa được số lượng, khuyến mãi, ghi chú…) và gửi log lên Zalo cho kế toán.
                Hệ thống tự động duyệt để có thể Thanh toán ngay.
            </p>
            <!-- Cùng 1 biến orderNote với ô "Ghi chú tổng" ngoài giỏ hàng — sửa ở
                 đâu cũng ra một chỗ, không cần đồng bộ tay. Ghi chú này đi kèm
                 cả vào JSONL (đã lưu) lẫn tin Zalo gửi kế toán (mới thêm). -->
            <label class="block text-sm font-medium text-gray-700 mb-1">Ghi chú tổng</label>
            <textarea x-model="orderNote" x-on:input="handleCartNoteInput($event)" rows="2"
                placeholder="Ghi chú hóa đơn..."
                class="w-full border border-gray-300 rounded-lg p-2.5 text-sm mb-4 focus:outline-none focus:border-cyan-500"></textarea>
            <label class="block text-sm font-medium text-gray-700 mb-1">Tên kế toán cần nhắc (không bắt buộc)</label>
            <input type="text" x-model="giftApprovalAccountantName" placeholder="VD: chị Lan"
                class="w-full border border-gray-300 rounded-lg p-2.5 text-sm mb-5 focus:outline-none focus:border-cyan-500">
            <div class="flex gap-3">
                <button x-on:click="closeGiftApprovalConfirm()" :disabled="giftApprovalSubmitting"
                    class="flex-1 py-3 h-12 border border-gray-300 rounded-xl text-sm font-medium text-gray-700 hover:bg-gray-100">Huỷ</button>
                <button x-on:click="finalizeGiftApproval()" :disabled="giftApprovalSubmitting"
                    class="flex-1 py-3 h-12 bg-amber-500 rounded-xl text-sm font-medium text-white hover:bg-amber-600 disabled:opacity-60">
                    <span x-text="giftApprovalSubmitting ? 'Đang gửi…' : 'Gửi log & tự động duyệt'"></span>
                </button>
            </div>
        </div>
    </div>

    <!-- Customer Modal -->
    <template x-if="!isMobile">
    <div x-show="showCustomerModal" class="m-mobile-modal m-mobile-modal--customer fixed inset-0 z-50 flex items-center justify-center p-4" x-cloak>
        <div class="m-mobile-modal__backdrop fixed inset-0 bg-black bg-opacity-50" x-on:click="closeCustomerModal()"></div>
        <div class="m-mobile-modal__panel m-mobile-modal__panel--customer relative bg-white rounded-2xl w-full max-w-2xl max-h-[90vh] overflow-auto"
            x-on:keydown.enter.prevent.stop="handleCustomerModalEnter($event)">
            <div class="m-mobile-modal__head sticky top-0 bg-white border-b p-3 flex items-center justify-between">
                <div>
                    <h2 class="text-lg font-bold text-gray-800"
                        x-text="isEditingCustomer ? 'Sửa khách thành viên' : 'Thêm khách thành viên'"></h2>
                    <p class="text-xs text-gray-500 mt-1 mb-0"
                        x-text="isEditingCustomer ? 'Cập nhật hồ sơ khách đã chọn.' : 'Khách lẻ không cần mở form này. Chỉ dùng khi cần nhận diện khách thành viên.'">
                    </p>
                </div>
                <button x-on:click="closeCustomerModal()" class="m-mobile-modal__x text-gray-400 hover:text-gray-600">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24"
                        stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>
            <div class="m-mobile-modal__body p-3 space-y-5">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Điện thoại <span
                                class="text-red-500">*</span></label>
                        <input type="text" x-ref="customerPhoneInput" x-model="newCustomer.phone"
                            :disabled="isEditingCustomer" :class="[
                                isEditingCustomer ? 'bg-gray-100 cursor-not-allowed' : '',
                                customerPhoneError ? 'border-red-500' : 'border-gray-300',
                                customerModalFlashField === 'phone' ? 'pos-customer-required-flash' : ''
                            ]" x-on:input.debounce.500ms="validateCustomerPhone()"
                            class="w-full border border-gray-300 rounded-lg p-2 text-sm focus:outline-none focus:border-cyan-500" />
                        <div x-show="isValidatingPhone" class="mt-1 text-xs text-gray-500">Đang kiểm tra...</div>
                        <div x-show="customerPhoneError" class="mt-1 text-xs text-red-600" x-text="customerPhoneError">
                        </div>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Tên khách hàng <span
                                class="text-red-500">*</span></label>
                        <input type="text" x-ref="customerNameInput" x-model="newCustomer.name"
                            :class="customerModalFlashField === 'name' ? 'pos-customer-required-flash' : ''"
                            class="w-full border border-gray-300 rounded-lg p-2 text-sm focus:outline-none focus:border-cyan-500" />
                    </div>
                </div>

                <div x-show="existingCustomerMatch && !isEditingCustomer"
                    class="rounded-xl border border-amber-200 bg-amber-50 p-4">
                    <p class="text-sm font-semibold text-amber-800">SĐT này đã có trong hệ thống.</p>
                    <p class="text-xs text-amber-700 mt-1">
                        <span x-text="existingCustomerMatch?.name || 'Khách hàng'"></span>
                        <span x-show="existingCustomerMatch?.phone"> - <span
                                x-text="existingCustomerMatch?.phone"></span></span>
                    </p>
                    <div class="mt-3 flex gap-2">
                        <button type="button"
                            class="rounded-lg bg-amber-500 px-3 py-2 text-xs font-medium text-white hover:bg-amber-600"
                            x-on:click="selectExistingCustomerMatch()">Chọn khách này</button>
                        <button type="button"
                            class="rounded-lg border border-amber-300 px-3 py-2 text-xs font-medium text-amber-700 hover:bg-white"
                            x-on:click="editExistingCustomerMatch()">Sửa thông tin</button>
                    </div>
                </div>

                <div class="md:col-span-2">
                    <label class="block text-sm font-medium text-gray-700 mb-1">
                        Ngày sinh của bé <span class="text-gray-400 font-normal">(không bắt buộc)</span>
                    </label>
                    <div class="relative">
                        <input type="text" inputmode="numeric" maxlength="10" placeholder="dd/mm/yyyy"
                            x-model="newCustomer.baby_birthdate"
                            x-on:input="newCustomer.baby_birthdate = maskBabyBirthdateInput($event.target.value)"
                            :class="babyBirthdateError ? 'border-red-500' : 'border-gray-300'"
                            class="w-full border rounded-lg p-2 pr-10 text-sm focus:outline-none focus:border-cyan-500" />
                        <button type="button" x-on:click="openBabyBirthdatePicker()"
                            class="absolute right-1 top-1 -translate-y-1/2 p-1.5 rounded-md text-gray-400 hover:text-cyan-600 hover:bg-cyan-50"
                            title="Chọn ngày từ lịch">
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24"
                                stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round"
                                    d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                            </svg>
                        </button>
                        <input type="date" x-ref="babyBirthdatePicker" :max="new Date().toISOString().split('T')[0]"
                            x-on:change="onBabyBirthdatePickerChange($event)"
                            class="absolute opacity-0 pointer-events-none w-0 h-0" tabindex="-1" />
                    </div>
                    <p class="text-xs text-gray-500 mt-1 mb-0" x-show="!babyBirthdateError">
                        Có thể gõ liên tiếp 8 số (vd: 04082025) hoặc bấm nút lịch để chọn. Dùng để gợi ý sản phẩm phù
                        hợp qua Zalo OA.
                    </p>
                    <p class="text-xs text-red-600 mt-1 mb-0" x-show="babyBirthdateError" x-text="babyBirthdateError">
                    </p>
                </div>

                <div>
                    <p class="text-[11px] font-semibold uppercase tracking-wide text-gray-400 mb-3">Thông tin thêm</p>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div class="md:col-span-2">
                            <label class="block text-sm font-medium text-gray-700 mb-1">Địa chỉ</label>
                            <input type="text" x-model="newCustomer.address"
                                class="w-full border border-gray-300 rounded-lg p-2 text-sm focus:outline-none focus:border-cyan-500" />
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Email</label>
                            <input type="email" x-model="newCustomer.email"
                                class="w-full border border-gray-300 rounded-lg p-2 text-sm focus:outline-none focus:border-cyan-500" />
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Mã số thuế</label>
                            <input type="text" x-model="newCustomer.tax_code"
                                class="w-full border border-gray-300 rounded-lg p-2 text-sm focus:outline-none focus:border-cyan-500" />
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Ghi chú</label>
                            <input type="text" x-model="newCustomer.note"
                                class="w-full border border-gray-300 rounded-lg p-2 text-sm focus:outline-none focus:border-cyan-500" />
                        </div>

                    </div>
                </div>
            </div>
            <div class="m-mobile-modal__foot sticky bottom-0 bg-gray-50 border-t p-3 flex justify-end gap-3">
                <button x-on:click="closeCustomerModal()" x-text="isEditingCustomer ? 'Đóng' : 'Khách lẻ'"
                    class="m-mobile-modal__btn m-mobile-modal__btn--secondary px-7 py-3 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 hover:bg-gray-100 w-36"></button>
                <button x-on:click="saveCustomer()"
                    :disabled="isSavingCustomer || customerPhoneError || isValidatingPhone || (!!existingCustomerMatch && !isEditingCustomer) || !newCustomer.phone || !newCustomer.name"
                    :class="(isSavingCustomer || customerPhoneError || isValidatingPhone || (!!existingCustomerMatch && !isEditingCustomer) || !newCustomer.phone || !newCustomer.name) ? 'bg-gray-300 cursor-not-allowed' : 'bg-cyan-500 hover:bg-cyan-600'"
                    class="m-mobile-modal__btn m-mobile-modal__btn--primary px-7 py-3 rounded-lg text-sm font-medium text-white w-36"
                    x-text="isEditingCustomer ? 'Lưu cập nhật' : 'Lưu và chọn'"></button>
            </div>
        </div>
    </div>
    </template>

    <!-- Theme Config Modal -->
    <div x-show="showThemeModal" class="fixed inset-0 z-50 flex items-center justify-center p-4" x-cloak>
        <div class="fixed inset-0 bg-black bg-opacity-50" x-on:click="showThemeModal = false"></div>
        <div class="relative bg-white rounded-2xl w-full max-w-sm p-6">
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-lg font-bold text-gray-800">Đổi màu giao diện POS</h3>
                <button x-on:click="showThemeModal = false" class="text-gray-400 hover:text-gray-600">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24"
                        stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>
            <div class="space-y-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Chọn màu chủ đạo</label>
                    <input type="color" x-model="themeColor" class="w-16 h-10 p-0 border border-gray-300 rounded"
                        x-on:input="applyThemeColor()" />
                </div>
                <div class="flex justify-end gap-3">
                    <button x-on:click="showThemeModal = false"
                        class="px-4 py-2 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 hover:bg-gray-100">Đóng</button>
                    <button x-on:click="saveThemeColor()"
                        class="px-4 py-2 bg-cyan-500 text-white rounded-lg text-sm font-medium hover:bg-cyan-600">Lưu</button>
                </div>
            </div>
        </div>
    </div>

    <style>
    .pos-compact-table--history,
    .pos-compact-table--history-detail {
        width: 100%;
        table-layout: fixed;
        border-collapse: collapse;
        font-size: 11px;
        line-height: 1.25;
    }

    .pos-compact-table--history th,
    .pos-compact-table--history td,
    .pos-compact-table--history-detail th,
    .pos-compact-table--history-detail td {
        padding: 4px 6px;
        border: 1px solid #8ea6c1;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .pos-compact-table--history thead th,
    .pos-compact-table--history-detail thead th {
        background: linear-gradient(180deg, #e8f1ff 0%, #d5e6fb 100%);
        color: #000;
        font-weight: 700;
    }

    .pos-compact-table--history tfoot td,
    .pos-compact-table--history-detail tfoot td {
        background: #fffbe6;
    }

    .pos-compact-order-history__body {
        max-height: 34vh;
        overflow: auto;
    }

    .pos-compact-order-history__detail-body {
        max-height: 26vh;
        overflow: auto;
    }

    .pos-compact-input--attention {
        border-color: #f59e0b !important;
        box-shadow: 0 0 0 2px rgba(245, 158, 11, 0.35) !important;
        background: #fff7ed !important;
    }

    .pos-compact-table--history tbody tr,
    .pos-compact-table--history-detail tbody tr {
        cursor: pointer;
        transition: background-color 0.12s ease;
    }

    .pos-compact-table--history tbody tr:hover,
    .pos-compact-table--history-detail tbody tr:hover,
    .pos-compact-table--history tbody tr.is-selected {
        background: #dcecff;
    }

    .pos-compact-table--history th:nth-child(1),
    .pos-compact-table--history td:nth-child(1) {
        width: 78px;
        min-width: 78px;
        max-width: 78px;
        text-align: center;
    }

    .pos-compact-table--history th:nth-child(2),
    .pos-compact-table--history td:nth-child(2) {
        width: 140px;
    }

    .pos-compact-table--history th:nth-child(3),
    .pos-compact-table--history td:nth-child(3) {
        width: 120px;
    }

    .pos-compact-table--history th:nth-child(4),
    .pos-compact-table--history td:nth-child(4) {
        width: 110px;
    }

    .pos-compact-table--history th:nth-child(5),
    .pos-compact-table--history td:nth-child(5) {
        width: 160px;
    }

    .pos-compact-table--history th:nth-child(6),
    .pos-compact-table--history td:nth-child(6) {
        width: 150px;
    }

    .pos-compact-table--history th:nth-child(7),
    .pos-compact-table--history td:nth-child(7) {
        width: auto;
    }

    .pos-compact-table--history th:nth-child(8),
    .pos-compact-table--history td:nth-child(8),
    .pos-compact-table--history th:nth-child(9),
    .pos-compact-table--history td:nth-child(9) {
        width: 120px;
    }

    .pos-compact-table--history-detail th:nth-child(1),
    .pos-compact-table--history-detail td:nth-child(1) {
        width: 120px;
    }

    .pos-compact-table--history-detail th:nth-child(2),
    .pos-compact-table--history-detail td:nth-child(2) {
        width: auto;
    }

    .pos-compact-table--history-detail th:nth-child(3),
    .pos-compact-table--history-detail td:nth-child(3),
    .pos-compact-table--history-detail th:nth-child(4),
    .pos-compact-table--history-detail td:nth-child(4) {
        width: 72px;
    }

    .pos-compact-table--history-detail th:nth-child(5),
    .pos-compact-table--history-detail td:nth-child(5),
    .pos-compact-table--history-detail th:nth-child(6),
    .pos-compact-table--history-detail td:nth-child(6),
    .pos-compact-table--history-detail th:nth-child(7),
    .pos-compact-table--history-detail td:nth-child(7),
    .pos-compact-table--history-detail th:nth-child(8),
    .pos-compact-table--history-detail td:nth-child(8) {
        width: 110px;
    }

    .pos-compact-table--history-detail th:nth-child(9),
    .pos-compact-table--history-detail td:nth-child(9) {
        width: 180px;
    }

    .pos-exchange-layout-left {
        display: grid;
        grid-template-rows: minmax(320px, 1.2fr) minmax(260px, 1fr) auto;
        gap: 8px;
        min-height: 0;
        overflow-y: auto;
        padding-right: 2px;
    }

    .pos-exchange-table-wrap {
        flex: 1;
        min-height: 0;
        overflow: auto;
    }

    .pos-exchange-table--return {
        min-width: 788px !important;
    }

    .pos-exchange-table--replacement {
        min-width: 672px !important;
    }

    .pos-exchange-sidebar {
        min-height: 0;
        overflow-y: auto;
    }

    .pos-exchange-table--return th:nth-child(1),
    .pos-exchange-table--return td:nth-child(1) {
        width: 64px;
        min-width: 64px;
        max-width: 64px;
        text-align: center;
    }

    .pos-exchange-table--return th:nth-child(2),
    .pos-exchange-table--return td:nth-child(2) {
        width: 220px;
        min-width: 220px;
        max-width: 220px;
    }

    .pos-exchange-table--return th:nth-child(3),
    .pos-exchange-table--return td:nth-child(3) {
        width: 88px;
        min-width: 88px;
        max-width: 88px;
    }

    .pos-exchange-table--return th:nth-child(4),
    .pos-exchange-table--return td:nth-child(4),
    .pos-exchange-table--return th:nth-child(5),
    .pos-exchange-table--return td:nth-child(5),
    .pos-exchange-table--return th:nth-child(6),
    .pos-exchange-table--return td:nth-child(6) {
        width: 72px;
        min-width: 72px;
        max-width: 72px;
    }

    .pos-exchange-table--return th:nth-child(7),
    .pos-exchange-table--return td:nth-child(7),
    .pos-exchange-table--return th:nth-child(8),
    .pos-exchange-table--return td:nth-child(8) {
        width: 100px;
        min-width: 100px;
        max-width: 100px;
    }

    .pos-exchange-table--replacement th:nth-child(1),
    .pos-exchange-table--replacement td:nth-child(1) {
        width: 240px;
        min-width: 240px;
        max-width: 240px;
    }

    .pos-exchange-table--replacement th:nth-child(2),
    .pos-exchange-table--replacement td:nth-child(2) {
        width: 92px;
        min-width: 92px;
        max-width: 92px;
    }

    .pos-exchange-table--replacement th:nth-child(3),
    .pos-exchange-table--replacement td:nth-child(3) {
        width: 64px;
        min-width: 64px;
        max-width: 64px;
    }

    .pos-exchange-table--replacement th:nth-child(4),
    .pos-exchange-table--replacement td:nth-child(4),
    .pos-exchange-table--replacement th:nth-child(5),
    .pos-exchange-table--replacement td:nth-child(5),
    .pos-exchange-table--replacement th:nth-child(6),
    .pos-exchange-table--replacement td:nth-child(6) {
        width: 92px;
        min-width: 92px;
        max-width: 92px;
    }

    .pos-exchange-table--orders th:nth-child(1),
    .pos-exchange-table--orders td:nth-child(1) {
        width: 120px;
    }

    .pos-exchange-table--orders th:nth-child(2),
    .pos-exchange-table--orders td:nth-child(2) {
        width: 150px;
    }

    .pos-exchange-table--orders th:nth-child(3),
    .pos-exchange-table--orders td:nth-child(3) {
        width: 110px;
    }

    .pos-exchange-table--orders th:nth-child(4),
    .pos-exchange-table--orders td:nth-child(4) {
        width: 130px;
    }

    .pos-exchange-table--orders th:nth-child(5),
    .pos-exchange-table--orders td:nth-child(5) {
        width: auto;
    }

    .pos-exchange-table--orders tr.pos-exchange-order-row--expired td {
        background: #fdf2f2 !important;
    }

    .pos-exchange-table--orders tr.pos-exchange-order-row--expired:hover td {
        background: #fdf2f2 !important;
    }

    .pos-exchange-order-select {
        padding: 0;
        border: 0;
        background: transparent;
        color: #000;
        font-size: 12px;
        font-weight: 600;
        line-height: 1.2;
        text-decoration: underline;
        text-underline-offset: 2px;
        box-shadow: none;
    }

    .pos-exchange-order-select:hover,
    .pos-exchange-order-select:focus {
        color: #000;
        background: transparent;
    }

    .pos-exchange-order-select:disabled {
        color: #94a3b8;
        cursor: not-allowed;
        opacity: 1;
    }

    .pos-exchange-empty-state td {
        height: 116px;
        vertical-align: middle;
    }

    .pos-exchange-primary-btn {
        border-color: #2b5ba8 !important;
        background: #2b5ba8 !important;
        color: #fff !important;
    }

    .pos-exchange-primary-btn:hover,
    .pos-exchange-primary-btn:focus {
        border-color: #2b5ba8 !important;
        background: #2b5ba8 !important;
        color: #fff !important;
    }

    .pos-exchange-primary-btn:disabled {
        border-color: #2b5ba8 !important;
        background: #2b5ba8 !important;
        color: #fff !important;
        opacity: 0.55;
    }

    .pos-exchange-accent-btn {
        border-color: #f59e0b !important;
        background: #f59e0b !important;
        color: #fff !important;
    }

    .pos-exchange-accent-btn:hover,
    .pos-exchange-accent-btn:focus {
        border-color: #f59e0b !important;
        background: #f59e0b !important;
        color: #fff !important;
    }

    .pos-compact-promo-trigger.is-alert {
        position: relative;
        border-color: #f59e0b !important;
        background: linear-gradient(135deg, #fff7cc 0%, #fde68a 100%) !important;
        color: #92400e !important;
        contain: paint;
        will-change: transform, opacity;
        animation: posCompactPromoPulse 1s ease-in-out infinite;
    }

    .pos-compact-promo-trigger.is-alert::after {
        content: "";
        position: absolute;
        top: 6px;
        right: 8px;
        width: 7px;
        height: 7px;
        border-radius: 999px;
        background: #ef4444;
        box-shadow: 0 0 0 1px rgba(255, 255, 255, 0.95);
        animation: posCompactPromoDot 0.9s ease-in-out infinite;
        pointer-events: none;
    }

    @keyframes posCompactPromoPulse {

        0%,
        100% {
            transform: translateY(0);
            opacity: 1;
        }

        50% {
            transform: translateY(-1px);
            opacity: 0.88;
        }
    }

    @keyframes posCompactPromoDot {
        0% {
            opacity: 1;
            transform: scale(1);
        }

        50% {
            opacity: 0.35;
            transform: scale(1.35);
        }
    }
    </style>

    <!-- QR Code Modal (Bank Transfer) -->
    <!-- QR Payment Modal (Enhanced) -->
    <style>
    /* QR chuyển khoản gắn theo tab (pos-qr-tab.js) */
    .pos-qr-tab-badge {
        display: inline-flex; align-items: center; margin-left: 6px; padding: 1px 7px;
        border-radius: 99px; background: #FEF3C7; color: #92400E; font-size: 11px; font-weight: 800;
        white-space: nowrap; animation: pos-qr-pulse 1.6s ease-in-out infinite;
    }
    .pos-qr-tab-badge.is-paid { background: #DCFCE7; color: #166534; animation: none; }
    @keyframes pos-qr-pulse { 50% { opacity: .55; } }
    .pos-qr-tab-bar {
        display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin: 6px 0;
        padding: 8px 12px; border-radius: 10px; border: 1px solid #FCD34D; background: #FFFBEB;
        color: #92400E; font-size: 13px; font-weight: 600;
    }
    /* Máy tính: nằm GIỮA hàng tab (danh sách tab ↔ nút bên phải), co giãn theo chỗ trống */
    .pos-compact-tabs > .pos-qr-tab-bar { flex: 1 1 auto; min-width: 0; margin: 0 0 6px; padding: 5px 10px; }
    .pos-qr-tab-bar span { flex: 1 1 200px; min-width: 0; }
    .pos-qr-tab-bar button {
        padding: 6px 14px; border: 0; border-radius: 8px; background: #F59E0B; color: #fff; font-weight: 800;
    }
    .pos-qr-tab-bar.is-paid { border-color: #86EFAC; background: #F0FDF4; color: #166534; }
    .pos-qr-tab-bar.is-paid button { background: #16A34A; }
    </style>
    <div x-show="showQRModal" class="fixed inset-0 z-50 flex items-center justify-center p-4" x-cloak>
        <div class="fixed inset-0 bg-black bg-opacity-50"></div>
        <!-- max-h + flex col: modal cao hơn màn hình thì phần giữa tự cuộn,
             KHÔNG tràn ra ngoài làm mất tiêu đề như trước. -->
        <!--
            HAI CỘT: bên trái soát lại tiền, bên phải để khách quét.

            Thu ngân bấm xong là màn này che hết mọi thứ — nếu ở đây chỉ có mã
            QR và số tiền của riêng dòng quét mã thì với đơn đa hình thức, con
            số đó nhỏ hơn tổng đơn mà không có gì để đối chiếu. Đây là lần cuối
            nhìn được toàn bộ hình thức thanh toán trước khi ghi sổ, nên phải
            bày ra ngay cạnh mã.
        -->
        <div class="relative bg-white rounded-2xl w-full pos-qr-modal__dialog max-h-[90vh] overflow-hidden flex flex-col">
            <div class="p-6 text-center flex-1 min-h-0 overflow-y-auto pos-qr-modal__body">
                <!-- Header with gateway name -->
                <h3 class="text-lg font-bold text-gray-800 mb-2">
                    <span
                        x-text="qrModalMode === 'split_preview' ? (qrPreviewTitle || 'QR chuyển khoản') : (selectedGateway ? selectedGateway.title : 'Quét mã QR để thanh toán')"></span>
                </h3>
                <p class="text-sm text-gray-500 mb-4">Số tiền: <span class="font-bold text-cyan-600"
                        x-text="formatPrice(qrModalMode === 'split_preview' ? qrPreviewAmount : (qrGatewayInfo && qrGatewayInfo.amount ? parseFloat(qrGatewayInfo.amount) : (getTotalWithTax() > 0 ? getTotalWithTax() : 0)))"></span>
                </p>

                <div class="pos-qr-modal__cols">

                <!-- ── CỘT TRÁI: TOÀN BỘ HÌNH THỨC THANH TOÁN ────────────── -->
                <div class="pos-qr-modal__recap">
                    <div class="pos-qr-recap__title">Toàn bộ hình thức thanh toán</div>

                    <div class="pos-qr-recap__row pos-qr-recap__row--total">
                        <span>Tổng đơn</span>
                        <strong x-text="formatPrice(getTotalWithTax())"></strong>
                    </div>

                    <template x-for="(row, idx) in qrSummaryRows()" :key="'qrsum' + idx">
                        <div class="pos-qr-recap__row" :class="row.isScanning ? 'is-scanning' : ''">
                            <span>
                                <span x-text="row.label"></span>
                                <!-- Nói rõ dòng nào khách đang quét, để thu ngân
                                     không tưởng mã QR là của cả đơn. -->
                                <em x-show="row.isScanning" class="pos-qr-recap__flag">đang quét</em>
                            </span>
                            <strong x-text="formatPrice(row.amount)"></strong>
                        </div>
                    </template>

                    <!-- Lệch tổng là dấu hiệu chia tiền sai — phải thấy TRƯỚC
                         khi khách quét xong, không phải sau khi ghi sổ. -->
                    <div class="pos-qr-recap__row pos-qr-recap__row--sum"
                        :class="Math.round(qrSummaryTotal()) === Math.round(getTotalWithTax()) ? 'is-ok' : 'is-off'">
                        <span x-text="Math.round(qrSummaryTotal()) === Math.round(getTotalWithTax())
                            ? 'Đã khớp tổng đơn' : 'LỆCH so với tổng đơn'"></span>
                        <strong x-text="formatPrice(qrSummaryTotal())"></strong>
                    </div>
                </div>

                <!-- ── CỘT PHẢI: MÃ QR ───────────────────────────────────── -->
                <div class="pos-qr-modal__scan">

                <!-- QR Code -->
                <div class="bg-gray-100 rounded-xl p-4 mb-4">
                    <template x-if="qrImageUrl && !qrIsExpired">
                        <img :src="qrImageUrl" alt="QR Code" class="mx-auto max-w-full w-64 h-64 object-contain" />
                    </template>
                    <template x-if="qrIsExpired">
                        <div class="w-64 h-64 mx-auto flex flex-col items-center justify-center gap-1">
                            <span class="text-3xl">⏱️</span>
                            <span class="text-red-600 font-semibold">Mã QR đã hết hạn</span>
                            <span class="text-gray-500 text-xs">Bấm "Tạo mã mới" để khách quét lại</span>
                        </div>
                    </template>
                    <template x-if="!qrImageUrl && !qrIsExpired">
                        <div class="w-64 h-64 mx-auto flex items-center justify-center">
                            <span class="text-gray-400">Đang tạo QR...</span>
                        </div>
                    </template>
                </div>

                <!-- Bank Details (for old transfer method) -->
                <template x-if="!selectedGateway && bankInfo">
                    <div class="text-left bg-cyan-50 rounded-lg p-3 text-sm mb-3">
                        <p><strong>Ngân hàng:</strong> <span x-text="bankInfo?.bankId || 'Chưa cấu hình'"></span></p>
                        <p><strong>Số TK:</strong> <span x-text="bankInfo?.accountNo || 'Chưa cấu hình'"></span></p>
                        <p><strong>Chủ TK:</strong> <span x-text="bankInfo?.accountName || 'Chưa cấu hình'"></span></p>
                        <!-- Hiện ĐÚNG chuỗi đã nhét vào mã QR (qrLastMemo), không
                             phải mã phiếu: nội dung giờ mang mã QR ngẫu nhiên, đọc
                             ra mã phiếu là đọc một thứ không có trong sao kê. -->
                        <p><strong>Nội dung:</strong> <span
                                x-text="qrModalMode === 'split_preview' ? (qrPreviewMemo || qrLastMemo) : (qrLastMemo || receiptNo)"></span></p>
                    </div>
                </template>

                <!-- Gateway Details (for WC gateways) -->
                <template x-if="selectedGateway">
                    <div class="text-left bg-blue-50 rounded-lg p-3 text-sm mb-3">
                        <div class="flex items-center gap-2 mb-2">
                            <template x-if="selectedGateway.icon">
                                <img :src="selectedGateway.icon" :alt="selectedGateway.name"
                                    class="w-6 h-6 object-contain" />
                            </template>
                            <span class="font-medium" x-text="selectedGateway.name"></span>
                        </div>
                        <template x-if="qrGatewayInfo">
                            <div>
                                <p class="text-xs"><strong>Số TK:</strong> <span
                                        x-text="qrGatewayInfo.account_number"></span></p>
                                <p class="text-xs"><strong>Chủ TK:</strong> <span
                                        x-text="qrGatewayInfo.account_name"></span></p>
                                <p class="text-xs"><strong>Nội dung CK:</strong> <span class="font-mono"
                                        x-text="qrGatewayInfo.content || receiptNo"></span></p>
                            </div>
                        </template>
                        <template x-if="!qrGatewayInfo">
                            <p class="text-xs"><strong>Nội dung CK:</strong> <span class="font-mono"
                                    x-text="receiptNo"></span></p>
                        </template>
                    </div>
                </template>

                <!-- Auto-check Status -->
                <template x-if="qrPollingInterval">
                    <div class="flex items-center justify-center text-sm text-gray-600 mb-3">
                        <svg class="animate-spin h-4 w-4 mr-2" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4">
                            </circle>
                            <path class="opacity-75" fill="currentColor"
                                d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z">
                            </path>
                        </svg>
                        <span>Đang chờ thanh toán... (<span x-text="qrCheckAttempts"></span>/40)</span>
                    </div>
                </template>

                </div><!-- /.pos-qr-modal__scan -->
                </div><!-- /.pos-qr-modal__cols -->
            </div>

            <!-- Actions: shrink-0 nên luôn nằm ngoài vùng cuộn. Dù màn hình
                 thấp cỡ nào, dù nội dung dài ra, ba nút này không bao giờ bị
                 đẩy khuất — thu ngân luôn tắt hoặc xác nhận được.
                 min-w-0 để nút co lại được trên máy màn nhỏ thay vì tràn hàng. -->
            <div class="shrink-0 bg-gray-50 border-t">
                <div class="p-4 flex gap-3">
                    <button x-on:click="qrTabCancel()"
                        class="flex-1 min-w-0 py-3 border border-gray-300 rounded-xl text-sm font-medium text-gray-700 hover:bg-gray-100">Hủy</button>
                    <?php // Giữ QR ở hoá đơn này, đi bán tab khác / sang trang khác (pos-qr-tab.js) ?>
                    <button x-show="qrTabCanMinimize()" x-on:click="qrTabMinimize()"
                        class="flex-1 min-w-0 py-3 border border-amber-300 rounded-xl text-sm font-semibold text-amber-800 bg-amber-50 hover:bg-amber-100"
                        title="Giữ mã QR ở hoá đơn này — máy vẫn tự dò tiền về, bạn bán tiếp hoặc làm việc khác (Esc)">Làm việc khác</button>
                    <button x-show="!qrIsExpired" x-on:click="printCurrentQrCode()"
                        class="flex-1 min-w-0 py-3 border border-cyan-300 rounded-xl text-sm font-medium text-cyan-700 bg-white hover:bg-cyan-50">In
                        mã QR</button>
                    <button x-show="qrIsExpired" x-on:click="regenerateQrCode()"
                        :disabled="isRegeneratingQr"
                        :class="isRegeneratingQr ? 'bg-amber-300 cursor-not-allowed' : 'bg-amber-500 hover:bg-amber-600'"
                        class="flex-1 min-w-0 py-3 rounded-xl text-sm font-medium text-white">
                        <span x-show="!isRegeneratingQr">Tạo mã mới</span>
                        <span x-show="isRegeneratingQr">Đang tạo...</span>
                    </button>
                    <button x-show="qrModalMode !== 'split_preview'" x-on:click="confirmBankTransfer()"
                        :disabled="isVerifyingBankTransfer || qrIsExpired"
                        :class="(isVerifyingBankTransfer || qrIsExpired) ? 'bg-gray-300 cursor-not-allowed' : 'bg-cyan-500 hover:bg-cyan-600'"
                        class="flex-1 min-w-0 py-3 rounded-xl text-sm font-medium text-white">
                        <span x-show="!isVerifyingBankTransfer">Đã thanh toán</span>
                        <span x-show="isVerifyingBankTransfer">Đang kiểm tra...</span>
                    </button>
                </div>

                <!-- Đồng hồ đếm ngược hạn dùng mã QR -->
                <p class="text-xs text-center pb-3"
                    :class="qrIsExpired ? 'text-red-500 font-semibold' : 'text-gray-500'"
                    x-text="qrIsExpired ? 'Mã QR đã hết hạn' : ('Mã QR có hiệu lực trong ' + qrCountdownLabel)"></p>
            </div>
        </div>
    </div>

    <!-- Points Redemption Modal (Đổi điểm lấy quà) -->
    <div x-show="showRewardsModal" class="fixed inset-0 z-50 flex items-center justify-center p-4" x-cloak>
        <div class="fixed inset-0 bg-black bg-opacity-50" @click="closeRewardsModal()"></div>
        <div class="relative bg-white rounded-2xl w-full max-w-md max-h-[80vh] overflow-hidden flex flex-col">
            <!-- Header -->
            <div class="p-4 border-b border-gray-200 bg-yellow-50">
                <div class="flex items-center justify-between">
                    <div class="flex items-center gap-2">
                        <span class="text-2xl">*</span>
                        <div>
                            <h3 class="text-lg font-bold text-gray-800">Đổi điểm lấy quà</h3>
                            <p class="text-xs text-gray-600">
                                Điểm hiện có: <span class="font-bold text-yellow-600"
                                    x-text="formatNumber(customerPoints)"></span> điểm
                            </p>
                        </div>
                    </div>
                    <button @click="closeRewardsModal()" class="text-gray-400 hover:text-gray-600">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>
            </div>

            <!-- Rewards List -->
            <div class="flex-1 overflow-y-auto p-4">
                <template x-if="availableRewards.length === 0">
                    <div class="text-center py-8 text-gray-500">
                        <span class="text-4xl mb-2 block">!</span>
                        <p class="text-sm">Không có quà nào có thể đổi</p>
                    </div>
                </template>

                <div class="space-y-3">
                    <template x-for="reward in availableRewards" :key="reward.index + '_' + reward.promoId">
                        <div @click="toggleRewardSelection(reward)" :class="[
                                'p-3 rounded-lg border-2 cursor-pointer transition-all',
                                isRewardSelected(reward)
                                    ? 'border-yellow-500 bg-yellow-50'
                                    : reward.canRedeem
                                        ? 'border-gray-200 hover:border-yellow-300 bg-white'
                                        : 'border-gray-200 bg-gray-100 opacity-60 cursor-not-allowed'
                            ]">
                            <div class="flex items-center gap-3">
                                <!-- Checkbox -->
                                <div :class="[
                                    'w-5 h-5 rounded-full border-2 flex items-center justify-center flex-shrink-0',
                                    isRewardSelected(reward)
                                        ? 'border-yellow-500 bg-yellow-500'
                                        : 'border-gray-300'
                                ]">
                                    <svg x-show="isRewardSelected(reward)" class="w-3 h-3 text-white"
                                        fill="currentColor" viewBox="0 0 20 20">
                                        <path fill-rule="evenodd"
                                            d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z"
                                            clip-rule="evenodd" />
                                    </svg>
                                </div>

                                <!-- Reward Info -->
                                <div class="flex-1 min-w-0">
                                    <p class="font-medium text-gray-800 truncate" x-text="reward.product_name"></p>
                                    <div class="flex items-center gap-2 text-xs">
                                        <span class="text-cyan-600"
                                            x-text="reward.reward_type === 'voucher' ? 'Voucher' : 'Quà vật lý'"></span>
                                        <span class="text-gray-500">Số lượng: <span
                                                x-text="reward.quantity || 1"></span></span>
                                        <span x-show="!reward.canRedeem" class="text-red-500">Không đủ điểm</span>
                                    </div>
                                </div>

                                <!-- Points Required -->
                                <div class="text-right flex-shrink-0">
                                    <p class="font-bold text-yellow-600" x-text="formatNumber(reward.points)"></p>
                                    <p class="text-xs text-gray-500">điểm</p>
                                </div>
                            </div>
                        </div>
                    </template>
                </div>
            </div>

            <!-- Footer -->
            <div class="p-4 border-t border-gray-200 bg-gray-50">
                <!-- Points Summary -->
                <div x-show="selectedRewards.length > 0" class="mb-3 p-2 bg-yellow-100 rounded-lg">
                    <div class="flex justify-between text-sm">
                        <span class="text-yellow-700">ĐiỒm sẽ sử dụng:</span>
                        <span class="font-bold text-yellow-800" x-text="formatNumber(pointsToDeduct) + ' điểm'"></span>
                    </div>
                    <div class="flex justify-between text-sm">
                        <span class="text-yellow-700">ĐiỒm còn lại:</span>
                        <span class="font-bold text-yellow-800"
                            x-text="formatNumber(getRemainingPoints()) + ' điểm'"></span>
                    </div>
                </div>

                <div class="flex gap-2">
                    <button @click="clearSelectedRewards(); closeRewardsModal()"
                        class="flex-1 py-2.5 px-4 bg-gray-200 text-gray-700 rounded-lg font-medium hover:bg-gray-300 transition-colors">
                        Hủy
                    </button>
                    <button @click="confirmRewardSelection()" :disabled="selectedRewards.length === 0"
                        :class="selectedRewards.length === 0 ? 'bg-gray-300 cursor-not-allowed' : 'bg-yellow-500 hover:bg-yellow-600'"
                        class="flex-1 py-2.5 px-4 text-white rounded-lg font-medium transition-colors">
                        Xác nhận (<span x-text="selectedRewards.length"></span> quà)
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!--
        ═══════════════════════════════════════════════════════════════════════
        ĐA HÌNH THỨC THANH TOÁN
        ═══════════════════════════════════════════════════════════════════════

        Bày sẵn MỌI hình thức đang có, mỗi cái một ô, xếp hai cột. Tick vào ô
        nào là dùng hình thức đó — không còn "+ Thêm hình thức", không còn ô xổ
        xuống chọn, không còn nút "Xóa".

        Vì sao đổi: ba thao tác cũ (thêm dòng → chọn hình thức → nhập tiền) chỉ
        để làm một việc, và nhân viên luôn phải nhớ hình thức nào đã dùng ở dòng
        nào. Bày sẵn thì nhìn một cái là biết còn những cách nào.

        Phần tiền chưa xếp vào đâu tự dồn về DÒNG CÂN BẰNG (quét mã, hoặc Thẻ
        nếu shop chưa cấu hình QR), nên tổng luôn khớp tổng đơn mà không phải
        bấm máy tính.
    -->
    <template x-if="!isMobile">
    <div x-show="showSplitPaymentModal" class="m-mobile-modal m-mobile-modal--split fixed inset-0 z-50 flex items-center justify-center p-4" x-cloak>
        <div class="m-mobile-modal__backdrop fixed inset-0 bg-black bg-opacity-50" x-on:click="closeSplitPaymentModal()"></div>
        <div class="m-mobile-modal__panel m-mobile-modal__panel--split relative bg-white rounded-2xl w-full max-w-4xl shadow-xl p-6"
            style="max-height: 92vh; overflow-y: auto;">
            <div class="m-mobile-modal__head flex items-start justify-between gap-4 mb-4">
                <div>
                    <h3 class="text-lg font-bold text-gray-800 mb-1">Đa hình thức thanh toán</h3>
                    <p class="text-sm text-gray-500">
                        <span x-text="hasPendingExchangeReturn() ? 'Phần chênh cần thu thêm:' : 'Tổng cần thanh toán:'"></span>
                        <span class="font-bold text-cyan-600" x-text="formatNumber(getSplitTargetTotal())"></span>
                    </p>
                    <!-- Đơn đang đối trừ: nhắc rõ dòng đối trừ (tiền mặt, bằng
                         phiếu hoàn) đã tự động chốt, khỏi chia vào đây. -->
                    <p class="text-xs text-amber-700 mt-0.5" x-show="hasPendingExchangeReturn()" x-cloak>
                        Đã tự tính riêng <strong x-text="formatNumber(getPendingExchangeRefundTotal()) + 'đ'"></strong>
                        tiền mặt đối trừ cho phiếu hoàn — chỉ chia phần chênh ở đây.
                    </p>
                </div>
                <button type="button"
                    class="m-mobile-modal__close rounded-xl border border-gray-300 px-3 py-2 text-sm font-medium text-gray-600 hover:bg-gray-50"
                    x-on:click="closeSplitPaymentModal()">Đóng</button>
            </div>

            <!--
                Hướng dẫn gói trong MỘT dòng.
                Ba dòng như bản trước đẩy hàng nút xuống dưới mép màn — nhân viên
                phải cuộn mới bấm được Xác nhận, mà đó là nút bấm mỗi đơn.
            -->
            <p class="mb-3 text-xs text-sky-800 bg-sky-50 border border-sky-200 rounded-lg px-3 py-2">
                Tick hình thức khách trả · phần còn lại tự dồn vào
                <strong x-text="getSplitMethodLabel(getSplitBalanceMethod())"></strong>
                · voucher có mệnh giá chỉ nhận bội số (20K/37K), voucher thường nhập tự do
            </p>

            <!--
                MỖI HÌNH THỨC MỘT HÀNG NGANG, hai cột.
                Bản trước mỗi hình thức là một thẻ vuông cao gần 130px: năm hình
                thức chiếm hơn nửa màn, đẩy hàng nút ra ngoài. Xếp ngang thì một
                hàng còn ~50px, cả năm vừa gọn trong một khung nhìn.
            -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-2 mb-3">
                <template x-for="(row, idx) in splitPayments" :key="'compact_split_' + row.method">
                    <div class="rounded-lg border px-2.5 py-2 transition-colors" :class="row.active
                            ? (getSplitRowError(idx) ? 'border-rose-300 bg-rose-50' : 'border-cyan-300 bg-cyan-50')
                            : 'border-gray-200 bg-white'">

                        <div class="flex items-center gap-2">
                            <!-- Chỉ bọc <label> quanh ô tick và tên: bọc cả ô số thì
                                 bấm vào ô số cũng bật/tắt hình thức -->
                            <label class="flex items-center gap-2 cursor-pointer select-none min-w-0 flex-1">
                                <input type="checkbox" class="h-4 w-4 shrink-0 rounded border-gray-300 text-cyan-600"
                                    :checked="row.active" x-on:change="toggleSplitRowActive(idx)">
                                <span class="text-sm font-medium text-gray-800 truncate" x-text="row.label"></span>
                            </label>

                            <input type="text" inputmode="numeric"
                                class="w-32 shrink-0 border rounded-lg px-2 py-1.5 text-base font-bold text-right focus:outline-none focus:ring-2 focus:ring-cyan-400 disabled:bg-gray-50 disabled:text-gray-300"
                                :class="getSplitRowError(idx) ? 'border-rose-300' : 'border-gray-300'"
                                :disabled="!row.active" :value="row.amount ? formatNumber(row.amount) : ''"
                                placeholder="0" x-on:input="updateCompactSplitAmount(idx, $event.target.value)">
                        </div>

                        <!-- Chỉ chiếm chỗ khi có gì để nói: đếm số tờ, hoặc câu sai -->
                        <p x-show="row.active && isSplitVoucherMethod(row.method) && !getSplitRowError(idx)" x-cloak
                            class="mt-1 ml-6 text-[11px] font-semibold text-cyan-700"
                            x-text="getSplitVoucherCount(idx) + ' tờ'"></p>

                        <p x-show="row.active && getSplitRowError(idx)" x-cloak
                            class="mt-1 ml-6 text-[11px] font-semibold text-rose-600" x-text="getSplitRowError(idx)">
                        </p>
                    </div>
                </template>
            </div>

            <div class="flex items-center justify-end gap-3 mb-4">
                <div class="text-right text-sm">
                    <div class="text-gray-500">Đã nhập:
                        <span class="font-semibold text-gray-800" x-text="formatNumber(getSplitTotal())"></span>
                    </div>
                    <div :class="Math.abs(getSplitRemaining()) < 1 ? 'text-emerald-600' : 'text-rose-600'">
                        <template x-if="Math.abs(getSplitRemaining()) < 1">
                            <span class="font-semibold">Đã khớp tổng tiền</span>
                        </template>
                        <template x-if="getSplitRemaining() > 0">
                            <span class="font-semibold"
                                x-text="'Còn thiếu ' + formatNumber(getSplitRemaining()) + 'đ'"></span>
                        </template>
                        <template x-if="getSplitRemaining() < 0">
                            <span class="font-semibold"
                                x-text="'Thừa ' + formatNumber(Math.abs(getSplitRemaining())) + 'đ'"></span>
                        </template>
                    </div>
                </div>
            </div>

            <p class="mb-3 text-xs text-amber-800 bg-amber-50 border border-amber-200 rounded-lg px-3 py-2">
                Có dòng quét mã thì sau khi lưu bill hệ thống tự mở mã QR đúng số tiền dòng đó.
            </p>

            <!--
                Hàng nút GHIM ĐÁY hộp thoại. Danh sách hình thức có thể dài thêm
                khi shop cấu hình nhiều cổng quét mã — nút chốt đơn không được
                trôi theo nó ra khỏi màn.
            -->
            <div class="m-mobile-modal__foot flex gap-3 sticky bottom-0 bg-white pt-2">
                <button type="button"
                    class="m-mobile-modal__btn m-mobile-modal__btn--secondary flex-1 py-3 rounded-xl border border-gray-300 text-gray-600 font-medium hover:bg-gray-50"
                    x-on:click="closeSplitPaymentModal()">Hủy (Esc)</button>
                <button type="button" class="m-mobile-modal__btn m-mobile-modal__btn--primary flex-1 py-3 rounded-xl bg-cyan-500 text-white font-bold hover:bg-cyan-600"
                    x-on:click="confirmCompactSplitPayment()">Xác nhận &amp; Thanh toán (Enter)</button>
            </div>
        </div>
    </div>

    <!-- ══════════════════════════════════════════════════════════════════
         Modal: Kết quả kiểm tra giỏ trước khi ra đơn
         Mở khi hệ thống phát hiện tồn/giá đã đổi so với lúc thêm vào giỏ.
         Xem pos-cart-verify.js
         ══════════════════════════════════════════════════════════════════ -->
    <!-- z-index đặt bằng style, KHÔNG dùng class kiểu z-[60]: trang nạp
         tailwind.min.css bản build sẵn nên class giá trị tuỳ ý không tồn tại,
         lớp phủ tối bị các panel khác đè lên → modal nổi mà nền vẫn sáng. -->
    </template>
    <div x-show="showCartVerifyModal" class="fixed inset-0 flex items-center justify-center p-4" style="z-index: 60;"
        x-cloak>
        <div class="fixed inset-0 bg-black bg-opacity-50" x-on:click="closeCartVerifyModal()"></div>
        <div class="relative bg-white rounded-2xl w-full max-w-2xl shadow-xl overflow-hidden">

            <div class="px-6 py-4 border-b" :class="cartVerifyReport.blockers.length > 0 ? 'bg-red-50' : 'bg-amber-50'">
                <h3 class="text-lg font-bold"
                    :class="cartVerifyReport.blockers.length > 0 ? 'text-red-700' : 'text-amber-700'" x-text="cartVerifyReport.blockers.length > 0
                        ? 'Có mặt hàng không bán được'
                        : 'Tồn kho / giá vừa thay đổi'"></h3>
                <p class="text-sm text-gray-600 mt-1" x-text="cartVerifyReport.blockers.length > 0
                        ? 'Bỏ những dòng dưới đây ra khỏi giỏ rồi thanh toán tiếp.'
                        : 'Hệ thống đã tự cập nhật lại giỏ theo số mới nhất. Xem qua rồi bấm Thanh toán lần nữa.'"></p>
            </div>

            <!-- max-height bằng style vì lý do y hệt z-index ở trên -->
            <div class="px-6 py-4 overflow-y-auto space-y-2" style="max-height: 52vh;">

                <!--
                    Gom dòng trùng: cùng một món quà được nhiều chương trình
                    khuyến mãi tặng thì trong giỏ là nhiều dòng riêng, hiện thô
                    ra sẽ thành mấy dòng chữ giống hệt nhau — nhìn như lỗi lặp.
                -->
                <template x-for="(b, i) in getCartVerifyBlockerGroups()" :key="'blk' + i">
                    <div class="flex gap-3 rounded-xl border border-red-200 bg-red-50 px-3 py-2">
                        <span class="mt-0.5 text-red-500">✕</span>
                        <div class="min-w-0">
                            <div class="font-semibold text-gray-800 truncate">
                                <span x-text="b.name || b.sku"></span>
                                <span x-show="b.count > 1" class="text-red-600"
                                    x-text="' \u00d7' + b.count + ' dòng'"></span>
                            </div>
                            <div class="text-xs text-gray-500" x-text="b.sku"></div>
                            <div class="text-sm text-red-700" x-text="b.message"></div>
                            <div x-show="b.isGiftShadow" class="text-xs text-gray-500">
                                Quà khuyến mãi — bỏ đi sẽ tắt luôn chương trình tặng món này
                            </div>
                        </div>
                    </div>
                </template>

                <template x-for="(c, i) in cartVerifyReport.changes" :key="'chg' + i">
                    <div class="flex gap-3 rounded-xl border border-amber-200 bg-amber-50 px-3 py-2">
                        <span class="mt-0.5 text-amber-500">↻</span>
                        <div class="min-w-0">
                            <div class="font-semibold text-gray-800 truncate" x-text="c.name || c.sku"></div>
                            <div class="text-xs text-gray-500" x-text="c.sku"></div>
                            <div class="text-sm text-amber-800" x-text="c.message"></div>
                        </div>
                    </div>
                </template>

            </div>

            <div class="px-6 py-4 border-t flex justify-end gap-2">
                <button type="button" class="px-4 py-2.5 rounded-xl bg-gray-100 font-semibold hover:bg-gray-200"
                    x-on:click="closeCartVerifyModal()">Để tôi xem lại giỏ</button>
                <button type="button" x-show="cartVerifyReport.blockers.length > 0"
                    class="px-4 py-2.5 rounded-xl bg-red-600 text-white font-bold hover:bg-red-700"
                    x-on:click="removeBlockedCartLines()">Bỏ hàng hết tồn khỏi giỏ</button>
                <button type="button" x-show="cartVerifyReport.blockers.length === 0"
                    class="px-4 py-2.5 rounded-xl bg-emerald-600 text-white font-bold hover:bg-emerald-700"
                    x-on:click="closeCartVerifyModal()">Đã hiểu, tiếp tục</button>
            </div>
        </div>
    </div>

    <div x-show="showCashInputModal" class="fixed inset-0 z-50 flex items-center justify-center p-4" x-cloak>
        <div class="fixed inset-0 bg-black bg-opacity-50"></div>
        <!--
            MÀN THU TIỀN MẶT — MÁY TÍNH NHẨM CHO NHÂN VIÊN.

            Ô "Khách đưa" điền sẵn đúng tiền hoá đơn: khách đưa vừa đủ thì Enter
            là xong. Khách đưa dư thì gõ đè, máy tính hộ tiền thối ngay bên dưới
            — chỗ nhẩm tay hay nhầm nhất trong cả ca.

            TIỀN GHI SỔ KHÔNG PHỤ THUỘC Ô ĐÓ. Phiếu thu luôn đúng bằng tổng đơn,
            vì tiền trả lại được tính bằng khách đưa − tổng đơn, nên thực nhận
            (đưa − trả lại) rút gọn lại đúng bằng tổng đơn. Đó cũng là lý do ô
            trả lại chỉ hiện chứ không cho gõ.

            Bản có ô nhập tự do cả hai chiều (bán nợ, thu dôi) là luồng CŨ và đã
            bỏ — đừng dựng lại từ đây.

            Chiều cao đặt bằng inline style: Tailwind ở đây là bản build sẵn,
            class kiểu max-h-[92vh] phải khai tay mới có.
        -->
        <div class="relative bg-white rounded-2xl w-full max-w-sm shadow-2xl" style="max-height: 92vh;">

            <div class="px-6 pt-6 pb-4 text-center">
                <div
                    class="mx-auto mb-4 h-14 w-14 rounded-full bg-emerald-50 border-2 border-emerald-200 flex items-center justify-center">
                    <svg class="h-7 w-7 text-emerald-600" fill="none" viewBox="0 0 24 24" stroke="currentColor"
                        stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round"
                            d="M3.75 8.25h16.5v7.5H3.75zM12 10.5a1.5 1.5 0 110 3 1.5 1.5 0 010-3z" />
                    </svg>
                </div>

                <h3 class="text-lg font-bold text-gray-900">Thu tiền mặt</h3>
                <p class="mt-1 text-sm text-gray-500">Gõ số khách đưa, máy tính hộ tiền trả lại khách</p>

                <!-- Tiền phải thu: con số của hoá đơn, không bao giờ đổi -->
                <div
                    class="mt-4 flex items-center justify-between rounded-xl bg-slate-50 border border-slate-200 px-4 py-2.5">
                    <span class="text-sm text-slate-500">Tiền hàng phải thu</span>
                    <span class="text-lg font-bold text-slate-800">
                        <span x-text="formatNumber(getCashDueAmount())"></span> đ
                    </span>
                </div>

                <!-- Khách đưa: ô DUY NHẤT gõ được trong màn này -->
                <div class="mt-3 text-left">
                    <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500 mb-1">
                        Khách đưa
                    </label>
                    <input type="text" inputmode="numeric" x-ref="cashInputField"
                        class="w-full rounded-2xl border-2 px-4 py-3 text-2xl font-extrabold text-right focus:outline-none"
                        :class="getCashValidationError()
                            ? 'border-rose-300 bg-rose-50 text-rose-700'
                            : 'border-emerald-200 bg-emerald-50 text-emerald-700'" x-model="cashInputValue"
                        x-on:input="onCashGivenInput($event)" x-on:focus="$event.target.select()"
                        x-on:keydown.enter.prevent="handleCashInputEnter()">
                </div>

                <!--
                    Tiền trả lại: CHỈ HIỆN, không cho gõ.

                    Số này luôn bằng khách đưa − tiền hàng, nhờ vậy tiền thực
                    nhận luôn đúng bằng hoá đơn. Cho sửa là phá mất chỗ đó.
                -->
                <div
                    class="mt-3 flex items-center justify-between rounded-xl bg-amber-50 border border-amber-200 px-4 py-3">
                    <span class="text-sm font-semibold text-amber-700">Trả lại khách</span>
                    <span class="text-2xl font-extrabold text-amber-700">
                        <span x-text="formatNumber(getCashChangeSuggestion())"></span> đ
                    </span>
                </div>

                <p x-show="getCashValidationError()" x-cloak class="mt-2 text-sm font-semibold text-rose-600"
                    x-text="getCashValidationError()"></p>

            </div>

            <div class="px-6 pb-6 flex gap-3">
                <button class="flex-1 py-3 rounded-xl border border-gray-300 text-gray-600 font-medium hover:bg-gray-50"
                    x-on:click="showCashInputModal = false">Hủy (Esc)</button>
                <button
                    class="flex-1 py-3 rounded-xl bg-blue-600 text-white font-bold hover:bg-blue-700 disabled:opacity-50"
                    :disabled="!!getCashValidationError()" x-on:click="confirmCashInput()">Xác nhận (Enter)</button>
            </div>
        </div>
    </div>
    </div>

    <!--
        ═══════════════════════════════════════════════════════════════════════
        HỘP XÁC NHẬN ĐỔI TRẢ ĐỐI TRỪ
        ═══════════════════════════════════════════════════════════════════════

        Chỉ trả lời một câu: cầm của khách bao nhiêu, hay trả lại bao nhiêu.

        Cố ý KHÔNG dùng luồng thanh toán thường. Luồng đó còn chọn hình thức
        trả, thu tiền, QR, chia nhiều phương thức — trong khi đối trừ thì luôn
        tiền mặt và số tiền đã chốt từ hai phiếu. Đi chung chỉ tổ kéo theo một
        đống bước không dùng tới, và mỗi lần sửa luồng bán là phải nhớ thử lại
        cả đối trừ.

        Dưới DB vẫn là hai phiếu tách bạch — phiếu hoàn và phiếu bán mới.
    -->
    <!--
        ── canAcceptEnterAction() TRONG x-on:keydown.window.enter LÀ BẮT BUỘC ──

        Không có nó thì MỘT cú Enter chạy hai việc liền nhau:

          1. Enter ở màn bán hàng → startCheckoutFromEnter() → mở hộp này, gán
             showExchangeConfirmModal = true NGAY TRONG cùng lượt xử lý sự kiện.
          2. Vẫn cú Enter đó, chạy tiếp tới listener window của chính hộp vừa
             mở — thấy cờ đã true → confirmExchangeCheckout().

        Nhìn ra ngoài: hộp xác nhận loé một cái rồi biến mất, đơn nhảy thẳng
        sang màn kiểm thuế. Nhân viên không kịp đọc con số chênh lệch — thứ duy
        nhất mà hộp này sinh ra để cho đọc.

        _hasBlockingOverlayOpen() không cứu được: nó chặn handler ở tầng
        document, còn đây là listener window của riêng hộp này, cùng nhận đúng
        sự kiện gốc.

        startCheckoutFromEnter() đã gọi blockEnterFor(800) ngay trước khi mở
        hộp, nên chỉ cần hỏi lại cái khoá đó là đủ. Bấm Enter lần nữa sau đó vẫn
        chốt bình thường.
    -->
    <div x-show="showExchangeConfirmModal" class="fixed inset-0 flex items-center justify-center p-4"
        style="z-index:1080;" x-cloak x-on:keydown.window.escape="showExchangeConfirmModal = false"
        x-on:keydown.window.enter="showExchangeConfirmModal && canAcceptEnterAction(600) && confirmExchangeCheckout()">
        <div class="fixed inset-0 bg-black bg-opacity-50" x-on:click="showExchangeConfirmModal = false"></div>

        <div class="relative bg-white rounded-2xl shadow-2xl" style="width:min(460px,94vw);">
            <div class="px-6 pt-6 text-center">
                <h3 class="text-lg font-bold text-gray-900">Xác nhận hoàn hàng kết hợp đổi trả</h3>
                <p class="mt-1 text-sm text-gray-500">
                    Hệ thống tạo 2 phiếu thu: đối trừ (tiền mặt) <span x-show="getPendingExchangeDifference() > 0">+ phần chênh</span>.
                </p>

                <div class="mt-4 rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm">
                    <div class="flex items-center justify-between py-0.5">
                        <span class="text-slate-600">Phiếu đối trừ cho phiếu hoàn
                            <strong x-text="pendingExchangeSaleCode()"></strong></span>
                        <strong class="text-emerald-700"
                            x-text="formatNumber(getPendingExchangeRefundTotal()) + ' (tiền mặt)'"></strong>
                    </div>
                    <div class="flex items-center justify-between py-0.5" x-show="getPendingExchangeDifference() > 0">
                        <span class="text-slate-600">Phần chênh — <span x-text="getExchangeExtraMethodLabel()"></span></span>
                        <strong class="text-slate-800" x-text="formatNumber(getPendingExchangeDifference())"></strong>
                    </div>
                </div>

                <div class="mt-3 rounded-2xl px-4 py-4" :class="getPendingExchangeDifference() > 0
                        ? 'bg-amber-50 border-2 border-amber-200'
                        : 'bg-emerald-50 border-2 border-emerald-200'">
                    <p class="text-xs font-semibold uppercase tracking-wide"
                        :class="getPendingExchangeDifference() > 0 ? 'text-amber-700' : 'text-emerald-700'" x-text="getPendingExchangeDifference() > 0
                            ? ('Khách trả thêm qua ' + getExchangeExtraMethodLabel())
                            : 'Không còn phần chênh — chỉ ghi phiếu đối trừ'"></p>
                    <p class="mt-1 text-3xl font-extrabold leading-none"
                        :class="getPendingExchangeDifference() > 0 ? 'text-amber-700' : 'text-emerald-700'">
                        <span x-text="formatNumber(Math.abs(getPendingExchangeDifference()))"></span><span
                            class="text-xl"> đ</span>
                    </p>
                </div>
            </div>

            <div class="px-6 py-6 flex gap-3">
                <button type="button"
                    class="flex-1 py-3 rounded-xl border border-gray-300 text-gray-600 font-medium hover:bg-gray-50"
                    x-on:click="showExchangeConfirmModal = false">Hủy (Esc)</button>
                <button type="button" class="flex-1 py-3 rounded-xl bg-blue-600 text-white font-bold hover:bg-blue-700"
                    x-on:click="confirmExchangeCheckout()">Xác nhận (Enter)</button>
            </div>
        </div>
    </div>

    <div x-show="showReceiptModal" class="fixed inset-0 z-50 flex items-center justify-center p-4" x-cloak
        x-on:keydown.window.enter="handleReceiptModalEnter($event)">
        <div class="fixed inset-0 bg-black bg-opacity-50"></div>
        <div class="relative bg-white rounded-2xl w-full max-w-lg max-h-[90vh] overflow-hidden flex flex-col">
            <div x-ref="receiptModalScroller"
                x-effect="if (showReceiptModal && !isReceiptLoading) { window.requestAnimationFrame(() => { window.requestAnimationFrame(() => { $el.scrollTop = 0; }); }); }"
                class="flex-1 min-h-0 overflow-y-auto">
                <?php include TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-receipt-template.php'; ?>
            </div>

            <div class="shrink-0 p-6 bg-gray-50 border-t relative">
                <!-- Loading Overlay -->
                <div x-show="isReceiptLoading"
                    class="absolute inset-0 bg-white bg-opacity-75 flex items-center justify-center z-10">
                    <div class="flex items-center gap-2">
                        <div class="spinner"></div>
                        <span class="text-sm text-gray-600">Đang xử lý...</span>
                    </div>
                </div>

                <!-- Gửi thuế được đặt trước để nhân viên dễ thao tác theo đúng thứ tự. -->
                <div class="flex w-full gap-2 mb-2">
                    <?php
                    do_action('tgs_pos_receipt_footer_buttons');
                    ?>
                </div>

                <!-- In hóa đơn là thao tác chính; ghi chú giữ kích thước nhỏ gọn. -->
                <div class="flex w-full gap-2">
                    <button x-on:click="printReceipt()"
                        class="flex-1 min-w-0 py-3 bg-cyan-500 hover:bg-cyan-600 text-white rounded-xl text-sm font-medium">
                        In hóa đơn
                    </button>
                    <!-- Đơn đã lưu xong; cho phép đóng bill và in lại sau từ màn Đơn hàng. -->
                    <button type="button" x-on:click="closeReceiptModalAndMaybeCloseTab()"
                        class="w-32 flex-none py-3 border border-slate-300 rounded-xl text-sm font-medium text-slate-600 hover:bg-slate-100 hover:border-slate-400">
                        Để in sau
                    </button>
                    <button type="button" x-on:click="openOrderNoteEditor()"
                        class="w-32 flex-none py-3 border border-slate-300 rounded-xl text-sm font-medium text-slate-600 hover:bg-slate-100 hover:border-slate-400 flex items-center justify-center gap-2">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24"
                            stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                        </svg>
                        <span>Ghi chú</span>
                    </button>
                </div>
                <p x-show="getLastOrderNote().trim()" x-cloak
                    class="text-xs text-slate-500 mt-2 whitespace-pre-line break-words text-left">
                    Ghi chú: <span class="text-slate-700 font-medium" x-text="getLastOrderNote()"></span>
                </p>
            </div>
        </div>
    </div>

    <!-- Mở rộng ghi chú của hóa đơn đang bán -->
    <div x-show="showCartNoteModal" class="fixed inset-0 pos-modal-layer flex items-center justify-center p-4" x-cloak>
        <div class="fixed inset-0 bg-black bg-opacity-50" x-on:click="closeCartNoteModal()"></div>
        <div class="relative bg-white rounded-2xl w-full max-w-2xl shadow-xl overflow-hidden">
            <div class="px-3 py-4 border-b border-gray-100 flex items-center justify-between">
                <h3 class="text-base font-bold text-gray-900 mb-0">Ghi chú hóa đơn</h3>
                <button type="button" x-on:click="closeCartNoteModal()"
                    class="w-8 h-8 rounded-full hover:bg-gray-100 text-gray-500 text-lg leading-none">×</button>
            </div>
            <div class="px-3 py-4">
                <textarea x-ref="cartNoteField" x-model="cartNoteDraft" rows="10"
                    class="w-full border border-gray-300 rounded-xl px-3 py-2 text-sm leading-relaxed focus:outline-none focus:ring-2 focus:ring-cyan-400"
                    placeholder="Nhập ghi chú cho hóa đơn này..."></textarea>
                <p class="text-xs text-gray-400 mt-2 mb-0">
                    Ghi chú này đi kèm hóa đơn khi lên đơn, và vẫn sửa lại được ở màn hình Đơn hàng.
                </p>
            </div>
            <div class="px-3 py-4 bg-gray-50 border-t flex gap-3">
                <button type="button" x-on:click="closeCartNoteModal()"
                    class="flex-1 py-2.5 border border-gray-300 rounded-xl text-sm font-medium text-gray-700 hover:bg-gray-100">
                    Hủy
                </button>
                <button type="button" x-on:click="saveCartNoteModal()"
                    class="flex-1 py-2.5 bg-cyan-500 rounded-xl text-sm font-bold text-white hover:bg-cyan-600">
                    Lưu ghi chú
                </button>
            </div>
        </div>
    </div>

    <!-- Bổ sung / sửa ghi chú tổng của đơn vừa lên -->
    <div x-show="showOrderNoteEditor" class="fixed inset-0 pos-modal-layer flex items-center justify-center p-4"
        x-cloak>
        <div class="fixed inset-0 bg-black bg-opacity-50" x-on:click="closeOrderNoteEditor()"></div>
        <div class="relative bg-white rounded-2xl w-full max-w-md shadow-xl overflow-hidden">
            <div class="px-3 py-4 border-b border-gray-100 flex items-center justify-between">
                <h3 class="text-base font-bold text-gray-900 mb-0">Ghi chú đơn hàng</h3>
                <button type="button" x-on:click="closeOrderNoteEditor()"
                    class="w-8 h-8 rounded-full hover:bg-gray-100 text-gray-500 text-lg leading-none">×</button>
            </div>
            <div class="px-3 py-4">
                <p class="text-xs text-gray-500 mb-2">
                    Số HĐ: <span class="font-semibold text-gray-700"
                        x-text="lastOrderInfo?.sale_code || receiptNo || '—'"></span>
                </p>
                <textarea x-ref="orderNoteEditorField" x-model="orderNoteDraft" rows="4"
                    class="w-full border border-gray-300 rounded-xl px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-cyan-400"
                    placeholder="Nhập ghi chú cho đơn này..."></textarea>
                <p class="text-xs text-gray-400 mt-2 mb-0">Để trống rồi bấm Lưu nếu muốn xóa ghi chú.</p>
            </div>
            <div class="px-3 py-4 bg-gray-50 border-t flex gap-3">
                <button type="button" x-on:click="closeOrderNoteEditor()" :disabled="isSavingOrderNote"
                    class="flex-1 py-2.5 border border-gray-300 rounded-xl text-sm font-medium text-gray-700 hover:bg-gray-100 disabled:opacity-50">
                    Hủy
                </button>
                <button type="button" x-on:click="saveOrderNoteEdit()" :disabled="isSavingOrderNote"
                    class="flex-1 py-2.5 bg-cyan-500 rounded-xl text-sm font-bold text-white hover:bg-cyan-600 disabled:opacity-50"
                    x-text="isSavingOrderNote ? 'Đang lưu...' : 'Lưu ghi chú'">
                </button>
            </div>
        </div>
    </div>

    <!-- Helper: invoice preview calculator (used by both Item Review Modals) -->
    <script>
    /* Số chữ số thập phân của đơn giá do phía Viettel cấu hình, KHÔNG cố định —
       lấy thẳng từ nơi giữ luật để xem trước không lệch với payload gửi đi. */
    window.tgsInvoiceUnitPriceDecimals = <?php echo (int) (class_exists('TGS_Viettel_Invoice_Flow_Service')
        ? TGS_Viettel_Invoice_Flow_Service::unit_price_decimals()
        : 0); ?>;
    /* Số chữ số của TIỀN DÒNG (Thành tiền trước thuế, Tiền thuế) — mặc định 0,
       tức luôn tròn đồng, KHÁC với số chữ số của đơn giá ở trên.
       Xem TGS_Viettel_Invoice_Flow_Service::LINE_AMOUNT_DECIMALS. */
    window.tgsInvoiceLineAmountDecimals = <?php echo (int) (class_exists('TGS_Viettel_Invoice_Flow_Service')
        ? TGS_Viettel_Invoice_Flow_Service::line_amount_decimals()
        : 0); ?>;
    window.tgsCalcInvoicePreview = function(giftItems, mainItems, under24Skus) {
        var u24 = {};
        if (Array.isArray(under24Skus)) {
            for (var i = 0; i < under24Skus.length; i++) u24[under24Skus[i]] = true;
        }

        /*
         * ⚠️ BẢN XEM TRƯỚC PHẢI RA ĐÚNG SỐ SẼ GỬI ĐI.
         *
         * Ba hàm dưới dựng lại y hệt cách server dựng payload
         * (TGS_Viettel_Invoice_Flow_Service::build_issue_payload_from_filtered):
         *
         *   tiền hàng sau CK = SL × giá gốc − CK cả dòng   (trước thuế)
         *   đơn giá gửi thuế = tiền hàng sau CK ÷ SL       — công thức (3)
         *   tiền dòng gồm thuế = làm tròn(tiền hàng sau CK × (1 + thuế%))
         *   tiền thuế = tiền dòng gồm thuế − tiền hàng sau CK đã làm tròn
         *
         * KHÔNG đọc `price_after_discount` (bẫy 7.1: cột đó vẫn là giá TRƯỚC
         * CK), KHÔNG đọc `discount_value`/`discount_type` (cột ngừng dùng, dữ
         * liệu cũ lẫn lộn % với tiền). Xem mo-hinh-tien-va-bang-local-ledger-item.md
         */
        function lineAfterDiscount(it, qty) {
            if (it.is_gift) return 0;
            var gross = qty * (parseFloat(it.price) || 0);
            var discountAmount = parseFloat(it.discount_amount) || 0;
            return Math.max(0, gross - discountAmount);
        }

        function unitPrice(it) {
            var qty = parseFloat(it.quantity) || 0;
            return qty > 0 ? lineAfterDiscount(it, qty) / qty : 0;
        }

        /*
         * ─── TIỀN HÀNG DỰNG LẠI TỪ ĐƠN GIÁ ĐÃ KHAI, RỒI TRÒN ĐỒNG ───────────
         *
         * Viettel đối chiếu unitPrice × quantity == itemTotalAmountWithoutTax,
         * lệch cả đồng là trả 400 IVI_TOTAL_A_WITHOUT_TAX_AND_UP_QUAN_NOT_COMPARED
         * (chênh do làm tròn về đồng thì được). Đơn giá bị cắt còn N số lẻ nên
         * tiền hàng của dòng phải tính LẠI TỪ đơn giá đã làm tròn, không phải
         * từ tiền hàng lẻ, rồi LÀM TRÒN ĐỒNG — kế toán không nhận thập phân ở
         * cột Thành tiền trước thuế và cột Thuế.
         *
         * Thành tiền (gồm thuế) giữ nguyên bằng số khách trả, phần lệch dồn hết
         * vào tiền thuế. Dòng 0%/KCT không có chỗ dồn nên bám theo tiền hàng.
         *
         * Giống hệt TGS_Viettel_Invoice_Flow_Service::api_line_amounts() — xem
         * chú thích ở đó. Hai bên lệch nhau là xem trước một đằng, gửi đi một nẻo.
         */
        function apiUnitPrice(v, lamTronLen) {
            var p = Math.pow(10, window.tgsInvoiceUnitPriceDecimals || 0);
            var x = Math.max(0, parseFloat(v) || 0) * p;
            // round() ở mức 6 chữ số trước khi ceil: phần lẻ nhị phân không
            // được đẩy một đơn giá vốn đã chẵn lên thêm một đồng.
            return (lamTronLen ? Math.ceil(Math.round(x * 1e6) / 1e6) : Math.round(x)) / p;
        }

        /* Làm tròn về đúng N số thập phân — JS không có round(x, n) sẵn. */
        function roundTo(x, decimals) {
            var f = Math.pow(10, decimals || 0);
            return Math.round(x * f) / f;
        }

        /* Nhích đơn giá cho tích tròn đúng số chữ số của TIỀN DÒNG — giống
           nan_don_gia_cho_tron_dong() bên PHP, và cũng CHỈ chạy khi tiền dòng
           không được làm tròn về đồng. Xem chú thích đầy đủ ở bản PHP. */
        function nanGia(price, qty, uuTienLen) {
            var decimals = window.tgsInvoiceUnitPriceDecimals || 0,
                tienLe = window.tgsInvoiceLineAmountDecimals || 0;
            // Tiền dòng tròn đồng thì tích đã được làm tròn ở apiLineAmounts,
            // không nắn nữa — nắn ở đó là ép đơn giá về số nguyên. Xem bản PHP.
            if (tienLe === 0) return price;
            var tich = price * qty;
            if (!(qty > 0) || Math.abs(tich - roundTo(tich, tienLe)) < 1e-6) return price;
            var f = Math.pow(10, decimals),
                n0 = Math.round(price * f);
            for (var i = 1; i <= 200; i++) {
                var ung = uuTienLen ? [n0 + i] : [n0 + i, n0 - i];
                for (var k = 0; k < ung.length; k++) {
                    if (ung[k] < 0) continue;
                    var thu = ung[k] * qty / f;
                    if (Math.abs(thu - roundTo(thu, tienLe)) < 1e-6) return ung[k] / f;
                }
            }
            return price;
        }

        function apiLineAmounts(qty, rawPrice, paidWithTax, taxPct) {
            var q = Math.max(0, qty),
                coThue = parseFloat(taxPct) > 0,
                tienLe = window.tgsInvoiceLineAmountDecimals || 0;
            var price = nanGia(apiUnitPrice(rawPrice, !coThue), q, !coThue);
            /* Thành tiền trước thuế LÀM TRÒN ĐỒNG (kế toán yêu cầu không để
               thập phân): 87.962,96 × 5 = 439.814,80 → khai 439.815. */
            var lw = Math.max(0, roundTo(price * q, tienLe));
            if (!coThue) return {
                price: price,
                without: lw,
                withTax: lw,
                tax: 0
            };
            // paidWithTax là số khách ĐÃ TRẢ — luôn tròn đồng.
            var lwt = Math.max(Math.max(0, Math.round(paidWithTax)), lw);
            return {
                price: price,
                without: lw,
                withTax: lwt,
                // Tiền thuế là phần hiệu ⇒ cũng ra số nguyên theo.
                tax: roundTo(lwt - lw, tienLe)
            };
        }

        function lineWithTax(it, qty, taxPct) {
            /*
             * Phải ra ĐÚNG số tiền của dòng lúc bán:
             *     thành tiền = làm tròn(tiền hàng sau CK + TIỀN THUẾ ĐÃ LƯU)
             * Tính lại thuế từ thuế suất thì lệch 1đ mỗi khi chiết khấu có
             * phần lẻ (450.000 giảm còn 430.000 → xem trước ra 429.999).
             * Dòng cũ chưa lưu tiền thuế thì mới tính lại như trước.
             */
            // NEO vào THÀNH TIỀN BÁN (làm tròn ở ĐVT bán) — Y HỆT PHP sale_line_total /
            // build_lines, để xem trước = số sẽ phát hành.
            var storedTax = Math.max(0, parseFloat(it.tax_amount) || 0);
            var tax = Math.max(0, parseFloat(taxPct) || 0);
            if (storedTax <= 0 && tax > 0) {
                return Math.round(lineAfterDiscount(it, qty) * (1 + tax / 100));
            }
            var price = Math.max(0, parseFloat(it.price) || 0);
            var ck    = Math.max(0, parseFloat(it.discount_amount) || 0);
            var rate  = parseFloat(it.unit_ratio) || 1;
            if (rate <= 0) rate = 1;
            var consumer = Math.round(price * qty - ck + storedTax);
            var dgSale   = Math.round(price * rate * (1 + tax / 100));
            var saleQty  = rate !== 0 ? qty / rate : qty;
            var ckSale   = Math.max(0, Math.round(dgSale * saleQty - consumer));
            return Math.max(0, dgSale * saleQty - ckSale);
        }

        function lineDiscountText(it) {
            var dv = parseFloat(it.discount_value) || 0;
            var da = parseFloat(it.discount_amount) || 0;
            var dt = it.discount_type || 'percent';
            if (dt === 'percent' && dv > 0) {
                return 'CK ' + String(dv).replace(/\.0+$/, '') + '%' + (da > 0 ? ' (' + window.tgsFmtNum(da) +
                    'đ)' : '');
            }
            if (da > 0) return 'CK ' + window.tgsFmtNum(da) + 'đ';
            if (dv > 0) return 'CK ' + window.tgsFmtNum(dv) + 'đ';
            return '';
        }
        var aG = (giftItems || []).filter(function(x) {
            return !x.excluded;
        });
        var aM = (mainItems || []).filter(function(x) {
            return !x.excluded;
        });
        var sorted = aM.filter(function(x) {
                return !u24[x.sku];
            })
            .concat(aG.filter(function(x) {
                return unitPrice(x) > 0;
            }))
            .concat(aG.filter(function(x) {
                return unitPrice(x) <= 0;
            }))
            .concat(aM.filter(function(x) {
                return !!u24[x.sku];
            }));
        var sw = 0,
            st = 0,
            swt = 0,
            breakdownMap = {};
        var lines = sorted.map(function(it, idx) {
            var qty = parseFloat(it.quantity) || 0,
                parsedTax = parseFloat(it.tax_percent),
                taxMissing = it.tax_percent === null || it.tax_percent === '' || isNaN(parsedTax),
                /*
                 * KCT (không chịu thuế) là trạng thái RIÊNG, không phải mức 0%.
                 * Hàng KCT cũng lưu tax_percent = 0 nên phải đọc cờ riêng, không
                 * thì hoá đơn hiện "0%" — sai bản chất kê khai.
                 * Xem tgs_shop_management/docs/quan-ly-thue-suat.md
                 */
                isKct = Number(it.is_kct) === 1,
                tp = isKct ? 'KCT' : (taxMissing ? null : parsedTax);

            var amt = apiLineAmounts(qty, unitPrice(it), lineWithTax(it, qty, (taxMissing || isKct) ? 0 :
                        tp),
                    (taxMissing || isKct) ? 0 : tp),
                up = amt.price,
                lw = amt.without,
                lwt = amt.withTax,
                ta = amt.tax;
            sw += lw;
            st += ta;
            swt += lwt;
            var bk = isKct ? 'kct' : (taxMissing ? 'missing' : String(tp));
            if (!breakdownMap[bk]) {
                breakdownMap[bk] = {
                    taxPct: tp,
                    taxableAmount: 0,
                    taxAmount: 0
                };
            }
            breakdownMap[bk].taxableAmount += lw;
            breakdownMap[bk].taxAmount += ta;
            return {
                lineNumber: idx + 1,
                name: it.name || ('Item #' + it.item_id),
                unit: it.unit_name || '',
                qty: qty,
                unitPrice: up,
                discountText: lineDiscountText(it),
                lineWithout: lw,
                taxPct: tp,
                taxAmt: ta,
                lineWith: lwt,
                is_gift: !!it.is_gift
            };
        });
        var breakdowns = Object.keys(breakdownMap).sort().map(function(k) {
            return breakdownMap[k];
        });
        return {
            lines: lines,
            sumWithout: sw,
            sumTax: st,
            sumWith: swt,
            taxBreakdowns: breakdowns
        };
    };

    window.tgsFmtNum = function(n) {
        // Tối đa 2 số lẻ cho ĐƠN GIÁ (398.147,67); tiền dòng đã tròn đồng sẵn
        // từ apiLineAmounts nên hiện ra vẫn là số nguyên, không thừa số 0.
        return (parseFloat(n) || 0).toLocaleString('vi-VN', { minimumFractionDigits: 0, maximumFractionDigits: 2 });
    };
    window.tgsFmtInvoiceDate = function(s) {
        var d = s ? new Date(s) : new Date();
        if (isNaN(d.getTime())) d = new Date();
        return 'Ngày ' + d.getDate() + ' tháng ' + (d.getMonth() + 1) + ' năm ' + d.getFullYear();
    };
    </script>

    <!-- [TGS-VIETTEL-INVOICE::POS-INTEGRATION] Item Review Modal (trước khi gửi CQT) -->
    <div x-show="viettelItemReview.showModal" class="fixed inset-0 flex flex-col" style="z-index:1075;" x-cloak
        x-on:keydown.window.enter="handleItemReviewEnter($event)"
        x-on:keydown.window.escape="cancelItemReviewForLater()" tabindex="-1">
        <!-- Overlay -->
        <div class="absolute inset-0 bg-black bg-opacity-70" style="z-index:-1;"></div>

        <!--
            HỎI LẠI TRƯỚC KHI CHUYỂN MỘT DÒNG QUA BILL KHÁC

            Chuyển bill là ĐỔI DỮ LIỆU THẬT trong sổ ngay lúc bấm, không phải
            đánh dấu tạm — nên phải hỏi lại. Xem docs/bill-z-va-hang-tang.md.
        -->
        <div x-show="viettelMoveConfirm.show" x-cloak
            class="absolute inset-0 flex items-center justify-center px-4" style="z-index:20;">
            <div class="absolute inset-0" style="background:rgba(15,23,42,0.62);"
                x-on:click="cancelMoveReviewLine()"></div>
            <div class="relative w-full max-w-md rounded-2xl bg-white overflow-hidden"
                style="box-shadow:0 25px 60px -12px rgba(0,0,0,0.55);">
                <div class="px-5 py-3 border-b"
                    :class="viettelMoveConfirm.direction === 'to_promo'
                        ? 'bg-purple-50 border-purple-200'
                        : 'bg-blue-50 border-blue-200'">
                    <p class="text-base font-bold"
                        :class="viettelMoveConfirm.direction === 'to_promo' ? 'text-purple-900' : 'text-blue-900'"
                        x-text="viettelMoveConfirm.direction === 'to_promo'
                            ? 'Bỏ gửi thuế sản phẩm này?'
                            : 'Đưa sản phẩm này lên bill chính?'"></p>
                </div>

                <div class="px-5 py-4 space-y-3">
                    <div class="rounded-xl border border-gray-200 bg-gray-50 px-3 py-2">
                        <p class="text-sm font-semibold text-gray-800"
                            x-text="viettelMoveConfirm.item?.name || ('Item #' + (viettelMoveConfirm.item?.item_id || ''))">
                        </p>
                        <p class="text-xs text-gray-500 font-mono"
                            x-text="(viettelMoveConfirm.item?.sku || '') + ' · SL '
                                + (window.tgsFmtNum ? window.tgsFmtNum(viettelMoveConfirm.item?.quantity || 0) : (viettelMoveConfirm.item?.quantity || 0))">
                        </p>
                    </div>

                    <p class="text-sm text-gray-700" x-show="viettelMoveConfirm.direction === 'to_promo'">
                        Dòng này sẽ <strong>rời khỏi bill chính</strong> và chuyển sang
                        <strong>bill Z</strong> để xử lý nội bộ — không khai lên cơ quan thuế.
                        Bill Z vẫn nằm trong sổ và vẫn in bill cho khách.
                    </p>
                    <p class="text-sm text-gray-700" x-show="viettelMoveConfirm.direction === 'to_main'">
                        Dòng này sẽ quay lại <strong>bill chính</strong> và
                        <strong>được khai lên hoá đơn thuế</strong>.
                    </p>

                    <p class="text-xs text-gray-500">
                        Bấm xác nhận là hệ thống chuyển ngay trong sổ, không phải chờ tới lúc gửi thuế.
                    </p>

                    <p x-show="viettelMoveConfirm.error" x-cloak
                        class="text-sm text-red-600 bg-red-50 border border-red-200 rounded-lg px-3 py-2"
                        x-text="viettelMoveConfirm.error"></p>
                </div>

                <div class="px-5 py-3 bg-gray-50 border-t border-gray-200 flex items-center justify-end gap-2">
                    <button type="button" x-on:click="cancelMoveReviewLine()"
                        :disabled="viettelMoveConfirm.isSaving"
                        class="px-4 py-2 rounded-xl border border-gray-300 bg-white text-sm font-semibold text-gray-700 hover:bg-gray-100 disabled:opacity-50">
                        Huỷ
                    </button>
                    <button type="button" x-on:click="confirmMoveReviewLine()"
                        :disabled="viettelMoveConfirm.isSaving"
                        class="px-4 py-2 rounded-xl text-sm font-bold text-white disabled:opacity-60"
                        :class="viettelMoveConfirm.direction === 'to_promo'
                            ? 'bg-purple-600 hover:bg-purple-700'
                            : 'bg-blue-600 hover:bg-blue-700'"
                        x-text="viettelMoveConfirm.isSaving
                            ? 'Đang chuyển…'
                            : (viettelMoveConfirm.direction === 'to_promo' ? 'Chuyển sang bill Z' : 'Đưa lên bill chính')">
                    </button>
                </div>
            </div>
        </div>

        <!-- Full-height shell -->
        <div class="pos-tax-review__shell relative flex flex-col h-full">

            <!-- ── HEADER ── -->
            <div class="pos-tax-review__head flex-shrink-0 flex items-center justify-between px-5 py-3 gap-4"
                style="background:linear-gradient(135deg,#1e3a5f,#2563eb);">
                <div class="flex items-center gap-3 min-w-0">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 text-yellow-300 flex-shrink-0" fill="none"
                        viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round"
                            d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2" />
                    </svg>
                    <div>
                        <p class="text-sm font-bold text-white">Kiểm tra hàng trước khi gửi thuế</p>
                        <p class="text-xs text-blue-200">Đơn: <span class="font-semibold text-white"
                                x-text="viettelItemReview.sale_code || viettelItemReview.saleLedgerId"></span><span
                                class="opacity-70 ml-2">Enter: gửi lên &nbsp;Esc: hoãn gửi</span></p>
                    </div>
                </div>
                <span
                    class="flex-shrink-0 text-xs text-blue-200 bg-blue-900/40 border border-blue-700/40 rounded-full px-3 py-1 flex items-center gap-1.5">
                    <span class="inline-block h-1.5 w-1.5 rounded-full bg-green-400 animate-pulse"></span>Preview thời
                    gian thực
                </span>
            </div>

            <?php if (class_exists('TGS_POS_Mobile_V2') && TGS_POS_Mobile_V2::is_active()) : ?>
            <!--
                ── ĐẦU HỘP RIÊNG CHO KHỔ ĐIỆN THOẠI ──────────────────────────

                Dựng riêng chứ không bày lại cái ở trên. Đầu hộp máy bàn nhét
                bốn thứ vào một hàng ngang — icon, tiêu đề, mã đơn, nhắc phím
                tắt, chip "thời gian thực" — rồi tô trắng hết trên nền xanh.
                Bóp xuống 390px thì phải vừa đổi nền, vừa đổi màu từng chữ, vừa
                giấu bớt hai thứ; chỉ cần một luật màu không ăn là mã đơn biến
                mất trên nền trắng, mà nhìn thì không hiểu vì sao.

                Bảy dòng markup ở đây đổi lấy việc không phải đoán nữa. Đầu hộp
                máy bàn được ẩn hẳn bằng CSS.
            -->
            <div class="pos-tax-review__head-m">
                <div class="pos-tax-review__head-m-title">Kiểm tra hàng trước khi gửi thuế</div>
                <div class="pos-tax-review__head-m-code">
                    <span>Đơn</span>
                    <strong x-text="viettelItemReview.sale_code || viettelItemReview.saleLedgerId"></strong>
                </div>
            </div>
            <?php endif; ?>

            <!-- ── BODY: left checklist + right preview ── -->
            <!--
                pos-tax-review__panes: mốc neo cho CSS bày lại theo khổ màn.
                Hai khung này chia trái/phải ở máy bàn (trái cố định 420px), mà
                420px thì rộng hơn cả màn điện thoại — luồng màn chạm bản 2 xếp
                chúng thành một cột. Chỉ là một tên class, không đổi gì ở đây.
            -->
            <div class="pos-tax-review__panes flex-1 flex min-h-0 overflow-hidden">

                <!-- LEFT: item checklist -->
                <div class="pos-tax-review__check flex-shrink-0 bg-white flex flex-col overflow-y-auto border-r border-gray-200"
                    style="width:420px;"
                    x-on:change="if(window.tgsCalcInvoicePreview){ viettelItemReview._preview = window.tgsCalcInvoicePreview([], (viettelItemReview.taxBillItems||[]).filter(function(it){ return !it.excluded; }), viettelItemReview.under24MainSkus||[]); }">
                    <div class="px-4 py-4 space-y-3">

                        <!-- Đang tải -->
                        <div x-show="viettelItemReview.isLoading"
                            class="flex items-center justify-center py-8 gap-3 text-gray-500">
                            <svg class="animate-spin h-5 w-5 text-blue-500" xmlns="http://www.w3.org/2000/svg"
                                fill="none" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor"
                                    stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"></path>
                            </svg>
                            <span class="text-sm">Đang tải danh sách sản phẩm...</span>
                        </div>

                        <!-- Nội dung khi đã tải xong -->
                        <template x-if="!viettelItemReview.isLoading">
                            <div class="space-y-3">

                                <!-- ─── Thông tin khách hàng ─── -->
                                <div class="rounded-xl border border-sky-200 bg-sky-50 overflow-hidden">
                                    <button type="button"
                                        x-on:click="viettelItemReview.showCustomerForm = !viettelItemReview.showCustomerForm"
                                        class="w-full flex items-center justify-between gap-2 px-3 py-2.5 text-left hover:bg-sky-100/50 transition-colors">
                                        <div class="flex items-center gap-2 min-w-0">
                                            <svg xmlns="http://www.w3.org/2000/svg"
                                                class="h-4 w-4 text-sky-600 flex-shrink-0" fill="none"
                                                viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                    d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                                            </svg>
                                            <span class="text-sm font-semibold text-sky-800">Khách xuất hoá đơn</span>
                                            <!-- Tóm tắt đủ dùng: tên · SĐT · MST. Không có gì thì nói luôn
                                                 là khách lẻ, khỏi phải mở ra xem cho mất thao tác. -->
                                            <span class="text-xs text-sky-700 truncate max-w-[200px]"
                                                x-text="[viettelItemReview.customerForm.customer_name, viettelItemReview.customerForm.phone, viettelItemReview.customerForm.tax_code].filter(Boolean).join(' · ') || 'Khách lẻ — bấm để điền'"></span>
                                        </div>
                                        <svg xmlns="http://www.w3.org/2000/svg"
                                            class="h-4 w-4 text-sky-500 flex-shrink-0 transition-transform"
                                            :class="viettelItemReview.showCustomerForm ? 'rotate-180' : ''" fill="none"
                                            viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" />
                                        </svg>
                                    </button>

                                    <div x-show="viettelItemReview.showCustomerForm" data-tax-buyer-form
                                        class="px-3 pb-3 space-y-2">
                                        <!--
                                            MÃ SỐ THUẾ — gõ xong rời ô là tự tra tên công ty + địa chỉ.

                                            Nguồn: api.vietqr.io, tổng hợp từ Trang thông tin điện tử
                                            của Tổng cục Thuế. Logic dùng chung với trang DS Gửi Thuế —
                                            xem assets/js/pos-tax-lookup.js

                                            Tra xong VẪN SỬA ĐƯỢC mọi ô bên dưới: hàm điền chỉ ghi đè ô
                                            còn trống hoặc ô do chính lần tra trước điền vào.
                                        -->
                                        <div>
                                            <label class="block text-xs font-medium text-sky-700 mb-0.5">Mã số
                                                thuế</label>
                                            <div class="flex gap-1.5">
                                                <input type="text" data-tax-field="tax_code"
                                                    x-model="viettelItemReview.customerForm.tax_code"
                                                    x-on:blur="lookupTaxCode()"
                                                    x-on:keydown.enter.prevent="lookupTaxCode()"
                                                    x-on:input="clearTaxBuyerFieldError('tax_code')"
                                                    placeholder="10 số · 12 số nếu là căn cước · 13 số nếu là chi nhánh"
                                                    :class="(taxLookup.error || viettelItemReview.messageField === 'tax_code') ? 'is-invalid' : ''"
                                                    class="tax-lookup__input flex-1 min-w-0 rounded-lg px-2.5 py-1.5 text-sm bg-white">
                                                <button type="button" x-on:click="lookupTaxCode(true)"
                                                    :disabled="taxLookup.loading" class="tax-lookup__btn"
                                                    x-text="taxLookup.loading ? 'Đang tra...' : 'Tra cứu'"></button>
                                            </div>

                                            <!-- Sai định dạng, hoặc mã không tồn tại -->
                                            <p x-show="taxLookup.error" x-cloak
                                                class="mt-1 mb-0 text-xs font-medium text-red-600"
                                                x-text="taxLookup.error"></p>

                                            <!-- Bấm gửi mà mã sai định dạng: báo tại chỗ, không đẩy
                                                 xuống khối đỏ cuối cột. -->
                                            <p x-show="viettelItemReview.messageField === 'tax_code' && !taxLookup.error"
                                                x-cloak class="mt-1 mb-0 text-xs font-semibold text-red-600"
                                                x-text="viettelItemReview.message"></p>

                                            <!-- Tra ra rồi: nói rõ đã lấy được đơn vị nào -->
                                            <p x-show="taxLookup.found && !taxLookup.error" x-cloak
                                                class="mt-1 mb-0 text-xs text-emerald-700">
                                                <span x-text="taxLookup.info?.company_name || ''"></span>
                                                <span class="text-emerald-600"
                                                    x-text="taxLookup.fromCache ? ' · đã lưu sẵn' : ' · theo Tổng cục Thuế'"></span>
                                            </p>

                                            <!--
                                                Doanh nghiệp đã đóng mã số thuế vẫn tra ra và vẫn cho
                                                điền, nhưng phải báo TRƯỚC khi bấm gửi, không phải sau.
                                            -->
                                            <p x-show="taxLookup.warning" x-cloak
                                                class="mt-1 mb-0 text-xs font-medium text-amber-700"
                                                x-text="taxLookup.warning"></p>

                                            <!--
                                                Tra ra doanh nghiệp ⇒ Tên công ty + Địa chỉ bị KHOÁ.
                                                Nói ngay dưới ô mã số thuế rằng đường sửa nằm ở CHÍNH Ô
                                                NÀY — nếu không, nhân viên sẽ bấm mãi vào ô Tên công ty
                                                rồi tưởng màn hình treo.
                                            -->
                                            <p x-show="taxHasLockedField()" x-cloak
                                                class="mt-1 mb-0 text-xs text-slate-600">
                                                🔒 Tên công ty &amp; Địa chỉ lấy theo mã số thuế, không sửa tay
                                                được. Sai thì <strong>gõ lại mã số thuế</strong> ở ô trên.
                                            </p>
                                        </div>
                                        <!--
                                            TÊN KHÁCH HÀNG — bắt buộc ngay khi có mã số thuế.

                                            Ô này đổ dòng "Họ tên người mua" của hoá đơn. Bỏ trống thì
                                            bản xem trước lặng lẽ rơi về tên khách lưu trong đơn, nhân
                                            viên thấy có tên nên tưởng đã điền — mà lúc gửi thì hoá đơn
                                            ăn theo tên cũ trong sổ. Xem taxBuyerRequirement().
                                        -->
                                        <div>
                                            <label
                                                class="tax-field__label flex items-center gap-1.5 text-xs font-medium text-sky-700 mb-0.5">
                                                <span>Tên khách hàng</span>
                                                <span x-show="taxRequiredFields().customer_name" x-cloak
                                                    class="text-xs font-bold text-red-600 bg-red-50 border border-red-200 rounded px-1.5 py-0.5">*
                                                    BẮT BUỘC khi có mã số thuế</span>
                                            </label>
                                            <input type="text" data-tax-field="customer_name"
                                                x-model="viettelItemReview.customerForm.customer_name"
                                                x-on:input="clearTaxBuyerFieldError('customer_name')"
                                                :class="viettelItemReview.messageField === 'customer_name'
                                                    ? 'border-red-500 ring-1 ring-red-400 bg-red-50'
                                                    : 'border-sky-300 focus:border-sky-500 focus:ring-1 focus:ring-sky-500 bg-white'"
                                                class="w-full rounded-lg border px-2.5 py-1.5 text-sm">
                                            <p x-show="viettelItemReview.messageField === 'customer_name'" x-cloak
                                                class="mt-1 mb-0 text-xs font-semibold text-red-600"
                                                x-text="viettelItemReview.message"></p>
                                        </div>
                                        <div>
                                            <label class="tax-field__label flex items-center gap-1.5 text-xs font-medium text-sky-700 mb-0.5">
                                                <span>Tên công ty</span>
                                                <span x-show="taxLockedFields().company_name" x-cloak
                                                    class="tax-locked__tag">🔒 theo mã số thuế</span>
                                            </label>
                                            <input type="text" x-model="viettelItemReview.customerForm.company_name"
                                                :readonly="taxLockedFields().company_name"
                                                :class="taxLockedFields().company_name ? 'tax-locked__input' : ''"
                                                class="w-full rounded-lg border border-sky-300 px-2.5 py-1.5 text-sm focus:border-sky-500 focus:ring-1 focus:ring-sky-500 bg-white">
                                        </div>
                                        <!--
                                            ĐỊA CHỈ — bắt buộc ngay khi có mã số thuế.

                                            Nhãn "BẮT BUỘC" hiện NGAY LÚC gõ mã, trước cả khi bấm gửi:
                                            nhân viên phải biết còn ô nào phải điền lúc đang nhìn vào
                                            form, chứ không phải bấm Enter rồi mới đi tìm câu báo đỏ
                                            nằm tít dưới đáy cột. Bấm gửi mà vẫn trống thì ô đỏ lên và
                                            câu báo dán ngay dưới ô — xem taxBuyerRequirement().
                                        -->
                                        <div>
                                            <label
                                                class="tax-field__label flex items-center gap-1.5 text-xs font-medium text-sky-700 mb-0.5">
                                                <span>Địa chỉ</span>
                                                <span x-show="taxRequiredFields().address && !taxLockedFields().address"
                                                    x-cloak
                                                    class="text-xs font-bold text-red-600 bg-red-50 border border-red-200 rounded px-1.5 py-0.5">*
                                                    BẮT BUỘC khi có mã số thuế</span>
                                                <span x-show="taxLockedFields().address" x-cloak
                                                    class="tax-locked__tag">🔒 theo mã số thuế</span>
                                            </label>
                                            <input type="text" data-tax-field="address"
                                                x-model="viettelItemReview.customerForm.address"
                                                x-on:input="clearTaxBuyerFieldError('address')"
                                                :readonly="taxLockedFields().address"
                                                :class="viettelItemReview.messageField === 'address'
                                                    ? 'border-red-500 ring-1 ring-red-400 bg-red-50'
                                                    : (taxLockedFields().address
                                                        ? 'border-sky-300 tax-locked__input'
                                                        : 'border-sky-300 focus:border-sky-500 focus:ring-1 focus:ring-sky-500 bg-white')"
                                                class="w-full rounded-lg border px-2.5 py-1.5 text-sm">
                                            <p x-show="viettelItemReview.messageField === 'address'" x-cloak
                                                class="mt-1 mb-0 text-xs font-semibold text-red-600"
                                                x-text="viettelItemReview.message"></p>
                                        </div>
                                        <div class="flex gap-2">
                                            <div class="flex-1">
                                                <label class="block text-xs font-medium text-sky-700 mb-0.5">Số điện
                                                    thoại</label>
                                                <input type="text" x-model="viettelItemReview.customerForm.phone"
                                                    class="w-full rounded-lg border border-sky-300 px-2.5 py-1.5 text-sm focus:border-sky-500 focus:ring-1 focus:ring-sky-500 bg-white">
                                            </div>
                                            <div class="flex-1">
                                                <label
                                                    class="tax-field__label flex items-center gap-1.5 text-xs font-medium text-sky-700 mb-0.5">
                                                    <span>Email</span>
                                                    <!-- Mã căn cước 12 số: email là đường duy nhất khách nhận hoá đơn -->
                                                    <span x-show="taxRequiredFields().email" x-cloak
                                                        class="text-xs font-bold text-red-600 bg-red-50 border border-red-200 rounded px-1.5 py-0.5">*
                                                        BẮT BUỘC</span>
                                                </label>
                                                <input type="email" data-tax-field="email"
                                                    x-model="viettelItemReview.customerForm.email"
                                                    x-on:input="clearTaxBuyerFieldError('email')"
                                                    :class="viettelItemReview.messageField === 'email'
                                                        ? 'border-red-500 ring-1 ring-red-400 bg-red-50'
                                                        : 'border-sky-300 focus:border-sky-500 focus:ring-1 focus:ring-sky-500 bg-white'"
                                                    class="w-full rounded-lg border px-2.5 py-1.5 text-sm">
                                                <p x-show="viettelItemReview.messageField === 'email'" x-cloak
                                                    class="mt-1 mb-0 text-xs font-semibold text-red-600"
                                                    x-text="viettelItemReview.message"></p>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Cảnh báo nguy hiểm: có SP chính dưới 24 tháng -->
                                <div x-show="viettelItemReview.hasUnder24Main"
                                    class="rounded-xl border-2 border-red-400 bg-red-50 px-4 py-3 flex gap-3">
                                    <svg xmlns="http://www.w3.org/2000/svg"
                                        class="h-5 w-5 text-red-600 flex-shrink-0 mt-0.5" fill="none"
                                        viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round"
                                            d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z" />
                                    </svg>
                                    <div>
                                        <p class="text-sm font-bold text-red-800">⚠ Đơn hàng có sản phẩm chính dưới 24
                                            tháng tuổi!</p>
                                        <p class="text-xs text-red-700 mt-1">Nhân viên cần kiểm tra kỹ các hàng bên dưới
                                            trước khi gửi lên cục thuế.</p>
                                        <template
                                            x-if="Array.isArray(viettelItemReview.under24MainSkus) && viettelItemReview.under24MainSkus.length > 0">
                                            <div class="mt-2 flex flex-wrap gap-1.5">
                                                <template x-for="sku in viettelItemReview.under24MainSkus" :key="sku">
                                                    <span
                                                        class="px-2 py-0.5 text-xs bg-white border border-red-300 text-red-800 rounded font-mono"
                                                        x-text="sku"></span>
                                                </template>
                                            </div>
                                        </template>
                                    </div>
                                </div>

                                <!-- ─── HAI BILL CỦA ĐƠN NÀY ───
                                     Đơn đã được tách ngay lúc thanh toán, màn này chỉ để XEM LẠI.
                                     Không còn tick/bỏ tick: mặt hàng nào được kèm hoá đơn là do
                                     bộ phận cấu hình chính sách quyết định. -->
                                <div
                                    class="rounded-xl border border-gray-200 bg-gray-50 px-3 py-2 flex items-center gap-2">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 text-gray-500 flex-shrink-0"
                                        fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round"
                                            d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                    </svg>
                                    <p class="text-xs text-gray-600">
                                        Đơn này in ra
                                        <strong class="text-gray-900" x-text="getReviewBillCount()"></strong> bill
                                        <span x-show="getReviewPromoBillCount() > 0">— đã tách sẵn, không sửa ở đây
                                            được</span>
                                    </p>
                                </div>

                                <!-- BILL 1: gửi lên thuế -->
                                <div class="rounded-xl border-2 border-blue-300 bg-white overflow-hidden">
                                    <div
                                        class="px-3 py-2 bg-blue-50 border-b border-blue-200 flex items-center justify-between gap-2">
                                        <div class="min-w-0">
                                            <p class="text-sm font-bold text-blue-900 flex items-center gap-1.5">
                                                <span class="inline-block h-2 w-2 rounded-full bg-blue-600"></span>
                                                Bill gửi cơ quan thuế
                                            </p>
                                            <p class="text-xs text-blue-700 font-mono truncate"
                                                x-text="viettelItemReview.sale_code || ''"></p>
                                        </div>
                                        <span
                                            class="flex-shrink-0 text-xs font-bold text-white bg-blue-600 rounded-full px-2.5 py-0.5"
                                            x-text="getReviewTaxSendCount() === getReviewTaxBillCount()
                                                ? getReviewTaxBillCount() + ' dòng'
                                                : getReviewTaxSendCount() + '/' + getReviewTaxBillCount() + ' dòng gửi'"></span>
                                    </div>
                                    <div class="divide-y divide-gray-100">
                                        <template x-for="it in (viettelItemReview.taxBillItems || [])"
                                            :key="'tax_' + it.item_id">
                                            <button type="button" x-on:click="askMoveReviewLine(it, 'to_promo')"
                                                :title="canToggleReviewTaxLine(it) ? 'Bấm để chuyển dòng này sang bill Z (xử lý nội bộ)' : getReviewLineLockNote(it)"
                                                class="w-full text-left px-3 py-2 hover:bg-blue-50/60 flex items-start gap-2">
                                                <!-- DẤU = TRẠNG THÁI, không phải chuyện khoá:
                                                     ✓ dòng này lên hoá đơn thuế · ✗ dòng này KHÔNG lên.
                                                     Nhìn một phát là biết đơn gửi những gì, khỏi đọc chữ. -->
                                                <span class="flex-shrink-0 mt-0.5 text-base font-bold leading-none"
                                                    :class="it.excluded ? 'text-rose-500' : 'text-blue-600'"
                                                    x-text="it.excluded ? '✗' : '✓'"></span>
                                                <!-- Ổ khoá tách riêng: cho biết dòng nào bấm đổi được -->
                                                <span x-show="!canToggleReviewTaxLine(it)"
                                                    class="flex-shrink-0 mt-0.5 text-[11px] leading-none text-gray-400">🔒</span>
                                                <span class="min-w-0 flex-1">
                                                    <span class="block text-sm truncate"
                                                        :class="it.excluded ? 'text-gray-400 line-through' : 'text-gray-800'"
                                                        x-text="it.name || ('Item #' + it.item_id)"></span>
                                                    <span class="block text-xs text-gray-500 font-mono"
                                                        x-text="(it.sku || '') + ' · SL ' + (window.tgsFmtNum ? window.tgsFmtNum(it.quantity) : it.quantity)"></span>
                                                </span>
                                                <!-- Vẫn nằm trên bill chính, chỉ là không khai thuế -->
                                                <span x-show="it.excluded && it.lockReason === 'under24'"
                                                    class="flex-shrink-0 text-[10px] font-bold text-rose-700 bg-rose-100 border border-rose-300 rounded px-1.5 py-0.5">QUÀ
                                                    SỮA &lt;24TH</span>
                                                <span x-show="it.excluded && it.lockReason !== 'under24'"
                                                    class="flex-shrink-0 text-[10px] font-bold text-slate-600 bg-slate-100 border border-slate-300 rounded px-1.5 py-0.5">KHÔNG
                                                    GỬI THUẾ</span>
                                                <span x-show="!it.excluded && it.is_gift"
                                                    class="flex-shrink-0 text-[10px] font-bold text-emerald-700 bg-emerald-100 border border-emerald-300 rounded px-1.5 py-0.5">TẶNG
                                                    0đ</span>
                                            </button>
                                        </template>
                                        <!-- Bill chính rỗng KHÔNG phải đơn hỏng: đơn toàn hàng
                                             mã Z, hoặc nhân viên đã chuyển hết xuống bill Z. -->
                                        <div x-show="getReviewTaxBillCount() === 0"
                                            class="px-3 py-4 text-center">
                                            <p class="text-sm font-semibold text-gray-700">Không có dòng nào phải gửi
                                                thuế</p>
                                            <p class="text-xs text-gray-500 mt-1">Cả đơn nằm ở bill Z, xử lý nội bộ.
                                                Bill chính vẫn được lưu trong sổ. Bấm gửi để in bill là xong.</p>
                                        </div>
                                        <!-- Nói thẳng luật ngay dưới danh sách: dòng nào bấm được,
                                             dòng nào khoá. Không có câu này thì nhân viên bấm vào
                                             dòng khoá rồi tưởng máy đơ. -->
                                        <p
                                            class="px-3 py-2 text-[11px] text-gray-500 border-t border-gray-100 leading-relaxed">
                                            Bấm vào dòng <strong>0đ</strong> để chuyển nó
                                            <strong>sang bill Z</strong> — dòng đó rời khỏi bill này và được xử lý nội
                                            bộ, không khai thuế. Máy hỏi lại trước khi chuyển. Dòng đã thu tiền bị khoá
                                            (bắt buộc khai), quà của <strong>sữa dưới 24 tháng</strong> cũng khoá —
                                            muốn đổi phải báo cấp trên.
                                        </p>
                                    </div>
                                </div>

                                <!-- BILL 2: hàng mã Z, không gửi thuế -->
                                <div x-show="getReviewPromoBillCount() > 0"
                                    class="rounded-xl border-2 border-purple-300 bg-white overflow-hidden">
                                    <div
                                        class="px-3 py-2 bg-purple-50 border-b border-purple-200 flex items-center justify-between gap-2">
                                        <div class="min-w-0">
                                            <p class="text-sm font-bold text-purple-900 flex items-center gap-1.5">
                                                <span class="inline-block h-2 w-2 rounded-full bg-purple-600"></span>
                                                Bill khuyến mãi (mã Z) — KHÔNG gửi thuế
                                            </p>
                                            <!-- Đơn TOÀN mã Z thì không có gì để tách, đừng gọi nó
                                                 là "chưa tách" — nhân viên tưởng đơn hỏng. -->
                                            <p class="text-xs text-purple-700 font-mono truncate" x-text="viettelItemReview.promoSplit
                                                    ? viettelItemReview.promoSplit.sale_code
                                                    : (getReviewTaxSendCount() === 0
                                                        ? 'Đơn toàn hàng mã Z — chỉ in bill'
                                                        : 'Chưa tách phiếu (đơn cũ)')"></p>
                                        </div>
                                        <span
                                            class="flex-shrink-0 text-xs font-bold text-white bg-purple-600 rounded-full px-2.5 py-0.5"
                                            x-text="getReviewPromoBillCount() + ' dòng'"></span>
                                    </div>
                                    <div class="divide-y divide-gray-100">
                                        <template x-for="it in (viettelItemReview.promoBillItems || [])"
                                            :key="'promo_' + it.item_id">
                                            <!-- MỘT CHIỀU: mọi dòng ở bill Z đều KHOÁ, không kéo lại
                                                 bill chính ở đây. Bấm vào chỉ hiện lời nhắc nhờ kế toán. -->
                                            <button type="button" x-on:click="askMoveReviewLine(it, 'to_main')"
                                                :title="getReviewLineLockNote({ ...it, lockReason: it.lockReason || 'moved' })"
                                                class="w-full text-left px-3 py-2 flex items-start gap-2 bg-purple-50 hover:bg-purple-100">
                                                <span
                                                    class="flex-shrink-0 mt-0.5 text-base font-bold leading-none text-rose-500">✗</span>
                                                <span
                                                    class="flex-shrink-0 mt-0.5 text-[11px] leading-none text-gray-400">🔒</span>
                                                <span class="min-w-0 flex-1">
                                                    <span class="block text-sm text-gray-800 truncate"
                                                        x-text="it.name || ('Item #' + it.item_id)"></span>
                                                    <span class="block text-xs text-gray-500 font-mono"
                                                        x-text="(it.sku || '') + ' · SL ' + (window.tgsFmtNum ? window.tgsFmtNum(it.quantity) : it.quantity)"></span>
                                                </span>
                                                <!-- Vì sao dòng này không lên thuế: nói bằng nhãn, đừng
                                                     bắt nhân viên đoán hay phải hover mới biết. -->
                                                <span x-show="it.is_under24_promo_danger"
                                                    class="flex-shrink-0 text-[10px] font-bold text-rose-700 bg-rose-100 border border-rose-300 rounded px-1.5 py-0.5">QUÀ
                                                    SỮA &lt;24TH</span>
                                                <span x-show="!it.lockReason"
                                                    class="flex-shrink-0 text-[10px] font-bold text-slate-600 bg-slate-100 border border-slate-300 rounded px-1.5 py-0.5">ĐÃ
                                                    BỎ TÍCH</span>
                                                <!-- Chỉ cảnh báo khi phiếu này CÓ hàng thường mà mã Z
                                                     vẫn nằm lẫn vào. Đơn toàn mã Z là chuyện bình thường. -->
                                                <span
                                                    x-show="it.lockReason === 'z' && !it.is_under24_promo_danger && !it.from_split_ticket && getReviewTaxSendCount() > 0"
                                                    class="flex-shrink-0 text-[10px] font-bold text-amber-700 bg-amber-100 border border-amber-300 rounded px-1.5 py-0.5">CHƯA
                                                    TÁCH</span>
                                                <!-- Nhân viên tự chuyển xuống — chỉ để biết dòng từ đâu ra -->
                                                <span x-show="it.lockReason === 'moved'"
                                                    class="flex-shrink-0 text-[10px] font-bold text-slate-600 bg-slate-100 border border-slate-300 rounded px-1.5 py-0.5">NV
                                                    CHUYỂN</span>
                                            </button>
                                        </template>
                                    </div>
                                    <p
                                        class="px-3 py-2 text-xs text-purple-700 bg-purple-50/60 border-t border-purple-200">
                                        Phiếu này vẫn in bill cho khách và vẫn nằm trong sổ, chỉ không kèm lên hoá đơn
                                        thuế. <strong>Không đưa dòng nào từ bill Z về bill chính ở đây được</strong> —
                                        dù hệ thống tự tách hay <strong>NV CHUYỂN</strong>. Cần khai lại lên hoá đơn
                                        thuế thì báo <strong>kế toán chỉnh sổ</strong>.
                                    </p>
                                </div>

                                <!-- Bất thường: còn mã Z nằm chung phiếu chính.
                                     Chỉ là bất thường khi phiếu CÓ hàng thường; đơn toàn mã Z
                                     thì không có gì để tách nên đã có khối tím bên dưới lo. -->
                                <div x-show="hasReviewUnsplitPromoItems() && getReviewTaxSendCount() > 0" x-cloak
                                    class="rounded-xl border-2 border-red-400 bg-red-50 px-4 py-3">
                                    <p class="text-sm font-bold text-red-900">⚠ Có mã hàng đuôi Z chưa được tách khỏi
                                        phiếu này</p>
                                    <p class="text-xs text-red-800 mt-1">
                                        <span x-text="getReviewUnsplitPromoLabel()"></span>
                                        — hàng mã Z phải nằm ở phiếu tách riêng. Không gửi thuế được;
                                        báo bộ phận cấu hình chính sách kiểm tra đơn này.
                                    </p>
                                </div>

                                <!-- Đơn TOÀN mã Z: không phải gửi thuế -->
                                <div x-show="viettelItemReview.isPromoSplitSale || (getReviewTaxSendCount() === 0 && getReviewPromoBillCount() > 0)"
                                    class="rounded-xl border-2 border-purple-400 bg-purple-50 px-4 py-3">
                                    <p class="text-sm font-bold text-purple-900">Đơn hàng mã Z — xuất được, không cần
                                        qua thuế</p>
                                    <p class="text-xs text-purple-800 mt-1">
                                        Toàn bộ đơn là hàng mã Z nên không phát hành hoá đơn. Bill vẫn in bình thường
                                        cho khách.
                                    </p>
                                </div>

                                <!-- Bước xác nhận: CHỈ hỏi lại khi có hàng dưới 24 tháng -->
                                <div x-show="viettelItemReview.confirmStep"
                                    class="rounded-xl border-2 border-orange-400 bg-orange-50 px-4 py-4">
                                    <p class="text-sm font-bold text-orange-900 flex items-center gap-2">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 flex-shrink-0"
                                            fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z" />
                                        </svg>
                                        Đơn có sản phẩm dưới 24 tháng — kiểm tra lại rồi Enter lần nữa
                                    </p>
                                    <p class="mt-2 text-xs text-orange-800">
                                        <template x-if="getReviewPromoBillCount() === 0">
                                            <span>Đơn này KHÔNG có hàng khuyến mãi kèm theo nên sau khi gửi thuế chỉ in
                                                ra <strong>1 bill</strong>.</span>
                                        </template>
                                        <template x-if="getReviewPromoBillCount() > 0">
                                            <span>Hàng khuyến mãi đã tách sang bill riêng, sau khi gửi thuế sẽ in ra
                                                <strong>2 bill</strong>.</span>
                                        </template>
                                    </p>
                                </div>

                                <!--
                                    Lỗi message — CHỈ những lỗi không gắn với ô nhập nào.

                                    Lỗi thiếu ô đã được dán ngay dưới đúng ô ở khối trên. Cho nó hiện
                                    thêm một lần ở đây là hai câu đỏ giống hệt nhau trên cùng màn,
                                    nhân viên tưởng đang có hai lỗi khác nhau.
                                -->
                                <div x-show="viettelItemReview.message && !viettelItemReview.messageField"
                                    class="text-sm text-red-600 bg-red-50 border border-red-200 rounded-lg px-3 py-2"
                                    x-text="viettelItemReview.message"></div>

                            </div>
                        </template>
                    </div>
                </div><!-- /LEFT -->

                <!--
                    RIGHT: invoice preview

                    Đặt tên class để giao diện màn chạm gọi tới được: trên máy tính
                    bảng và điện thoại, tờ hoá đơn này bị bóp còn hơn 300px, chữ
                    xuống dòng từng từ, đọc không ra — ở đó bỏ hẳn nó đi.
                -->
                <div class="pos-tax-review__preview flex-1 bg-gray-100 overflow-y-auto" <?php
                    /*
                     * Cờ thu gọn CHỈ in ra cho luồng màn chạm.
                     *
                     * Alpine 2 dừng cả lượt cập nhật DOM khi gặp biểu thức lỗi.
                     * In `mobileTaxSheetOpen` ra cả màn máy bàn — nơi
                     * pos-mobile-flow.js không được nạp — là mỗi lần dữ liệu đổi
                     * lại ném lỗi, và cả trang đứng im.
                     */
                    if (class_exists('TGS_POS_Mobile_V2') && TGS_POS_Mobile_V2::is_active()) :
                    ?> :class="mobileTaxSheetOpen ? 'is-sheet' : 'is-collapsed'" <?php endif; ?>>

                    <?php if (class_exists('TGS_POS_Mobile_V2') && TGS_POS_Mobile_V2::is_active()) : ?>
                    <!--
                        DẢI MỞ TỜ HOÁ ĐƠN — chỉ có ở màn chạm.

                        Bấm vào là tờ hoá đơn bung ra thành TẤM PHỦ TOÀN MÀN, cuộn
                        được cả dọc lẫn ngang. Nó dựng theo khổ giấy A4 — rộng hơn
                        màn, và dài hơn phần màn còn lại sau khi trừ đầu hộp với
                        dải nút; nhét vào giữa danh sách kiểm hàng thì phải cuộn
                        trong một khung cao chừng ba dòng.

                        Khi mở, chính dải này thành thanh tiêu đề của tấm phủ —
                        cùng một thẻ, không dựng thêm cái thứ hai để rồi hai cái
                        lệch nhau.
                    -->
                    <button type="button" class="pos-tax-review__peek" x-show="getReviewTaxSendCount() > 0"
                        x-on:click="mobileToggleTaxSheet()">
                        <span class="pos-tax-review__peek-title">Preview hóa đơn</span>
                        <span class="pos-tax-review__peek-act">
                            <span x-text="mobileTaxSheetOpen ? 'Đóng' : 'Xem chi tiết'"></span>
                            <!--
                                HAI THẺ <svg> RIÊNG, KHÔNG DÙNG <template x-if> BÊN TRONG.

                                Alpine dựng x-if bằng document.importNode rồi chèn
                                thẻ sinh ra làm anh em của <template>. Trong không
                                gian tên SVG thì <template> không hợp lệ — trình
                                duyệt nuốt luôn, không vẽ gì và cũng không báo lỗi.
                            -->
                            <svg x-show="!mobileTaxSheetOpen" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M9 18l6-6-6-6" />
                            </svg>
                            <svg x-show="mobileTaxSheetOpen" x-cloak viewBox="0 0 24 24" fill="none"
                                stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M18 6L6 18M6 6l12 12" />
                            </svg>
                        </span>
                    </button>
                    <?php endif; ?>

                    <!-- KHÔNG CÓ DÒNG NÀO KHAI THUẾ: bỏ hẳn tờ hoá đơn.
                         Tờ hoá đơn toàn số 0 chẳng nói lên điều gì, chỉ làm nhân
                         viên tưởng đơn hỏng. Nói một câu rồi cho đi tiếp. -->
                    <div x-show="getReviewTaxSendCount() === 0" x-cloak
                        class="h-full flex items-center justify-center p-8">
                        <div class="max-w-md text-center">
                            <div
                                class="mx-auto mb-4 h-14 w-14 rounded-full bg-white border-2 border-gray-300 flex items-center justify-center text-2xl">
                                🧾</div>
                            <p class="text-base font-bold text-gray-800">Đơn này không phát hành hoá đơn thuế</p>
                            <p class="mt-2 text-sm text-gray-600 leading-relaxed"
                                x-text="getReviewTaxBillCount() === 0
                                    ? 'Toàn bộ đơn là hàng mã Z — không có gì để khai với cơ quan thuế.'
                                    : 'Mọi dòng trên bill đều đã bỏ tích nên không có gì để khai. Hàng vẫn xuất, bill vẫn in cho khách, phần này xử lý nội bộ.'"></p>
                            <p class="mt-3 text-xs text-gray-500">Bấm <strong>In bill</strong> để đi tiếp.</p>
                        </div>
                    </div>

                    <div class="pos-tax-review__paper p-5" x-show="getReviewTaxSendCount() > 0">
                        <div class="flex items-center gap-2 mb-4">
                            <div class="h-px flex-1 bg-gray-300"></div>
                            <span
                                class="text-xs text-gray-500 bg-white px-3 py-1 rounded-full border border-gray-300 shadow-sm whitespace-nowrap">PREVIEW
                                — Hóa đơn dự kiến gửi lên CQT</span>
                            <div class="h-px flex-1 bg-gray-300"></div>
                        </div>

                        <!-- Invoice paper -->
                        <div class="bg-white shadow-lg border border-gray-400 relative overflow-hidden mx-auto"
                            style="max-width:860px;font-family:'Manrope',sans-serif;">
                            <!-- Watermark -->
                            <div class="absolute inset-0 flex items-center justify-center pointer-events-none"
                                style="z-index:0;opacity:0.05;">
                                <img src="<?php echo esc_url(content_url('plugins/tgs-viettel-invoice/logo-bg-tgs.png')); ?>"
                                    alt="" style="width:55%;max-width:380px;" onerror="this.style.display='none'">
                            </div>
                            <!-- Loading overlay -->
                            <div x-show="viettelItemReview.isLoading"
                                class="absolute inset-0 bg-white flex items-center justify-center" style="z-index:10;">
                                <div class="flex items-center gap-3 text-blue-500">
                                    <svg class="animate-spin h-6 w-6" xmlns="http://www.w3.org/2000/svg" fill="none"
                                        viewBox="0 0 24 24">
                                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor"
                                            stroke-width="4"></circle>
                                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"></path>
                                    </svg>
                                    <span style="font-size:13px;">Đang tải dữ liệu hóa đơn...</span>
                                </div>
                            </div>

                            <div class="relative p-5" style="z-index:1;">
                                <!-- Row 1: Logo | Title | Ký hiệu/Số -->
                                <div style="display:flex;align-items:flex-start;gap:12px;margin-bottom:10px;">
                                    <div style="flex-shrink:0;width:110px;">
                                        <img src="<?php echo esc_url(content_url('plugins/tgs-viettel-invoice/logo-top.png')); ?>"
                                            alt="Logo" style="max-height:48px;max-width:110px;object-fit:contain;"
                                            onerror="this.style.display='none'">
                                    </div>
                                    <div style="flex:1;text-align:center;">
                                        <p
                                            style="font-size:17px;font-weight:700;text-transform:uppercase;letter-spacing:0.5px;margin:0;">
                                            HÓA ĐƠN GIÁ TRỊ GIA TĂNG</p>
                                        <p style="font-size:11px;font-style:italic;color:#555;margin:2px 0;">(Bản thể
                                            hiện của hóa đơn điện tử)</p>
                                        <p style="font-size:11px;margin:2px 0;"
                                            x-text="window.tgsFmtInvoiceDate ? window.tgsFmtInvoiceDate(viettelItemReview.sale_date) : ''">
                                        </p>
                                        <p style="font-size:10px;color:#d97706;margin:2px 0;">Mã CQT: [PREVIEW — chưa
                                            phát hành]</p>
                                    </div>
                                    <div style="flex-shrink:0;text-align:right;font-size:11px;width:150px;">
                                        <p style="margin:0;">Ký hiệu: <strong>1C26MPT</strong></p>
                                        <p style="margin:2px 0;">Số: <strong>--</strong></p>
                                        <p x-show="viettelItemReview.sale_code"
                                            style="font-size:10px;color:#6b7280;margin:0;">Ref: <span
                                                x-text="viettelItemReview.sale_code"></span></p>
                                    </div>
                                </div>

                                <!-- Seller info -->
                                <table style="width:100%;border-collapse:collapse;font-size:11px;margin-bottom:5px;">
                                    <tr>
                                        <td style="border:1px solid #555;padding:5px 7px;">
                                            <strong style="text-transform:uppercase;">Đơn vị bán hàng:
                                                <?php echo esc_html($store_name); ?></strong><br>
                                            Mã số thuế:
                                            <?php echo esc_html(get_option('tgs_shop_tax_code', '---')); ?><br>
                                            Địa chỉ: <?php echo esc_html($store_address); ?><br>
                                            Điện thoại: <?php echo esc_html($store_phone); ?>
                                        </td>
                                    </tr>
                                </table>

                                <!-- Buyer info -->
                                <table style="width:100%;border-collapse:collapse;font-size:11px;margin-bottom:5px;">
                                    <tr>
                                        <td style="border:1px solid #555;padding:5px 7px;">
                                            <div style="display:grid;grid-template-columns:1fr 1fr;gap:2px 16px;">
                                                <?php
                                                /*
                                                 * Khách lẻ thì hoá đơn gửi lên thuế ghi
                                                 * "Bán cho người tiêu dùng" ở cả hai dòng.
                                                 * Màn xem trước phải hiện ĐÚNG thứ sẽ gửi, không
                                                 * thì nhân viên không soát được trước khi bấm gửi.
                                                 * Xem TGS_Viettel_Invoice_Flow_Service::is_retail_buyer()
                                                 */
                                                ?>
                                                <div>Họ tên người mua: <strong
                                                        x-text="taxPreviewBuyerName()"></strong>
                                                </div>
                                                <div>Tên đơn vị: <span
                                                        x-text="window.tgsIsRetailBuyer((viettelItemReview.customerForm?.customer_name || viettelItemReview.customer?.name || ''), (viettelItemReview.customerForm?.tax_code || viettelItemReview.customer?.tax_code || '')) ? 'Bán cho người tiêu dùng' : (viettelItemReview.customerForm?.company_name || viettelItemReview.customer?.company_name || '')"></span>
                                                </div>
                                                <div>Mã số thuế: <span
                                                        x-text="viettelItemReview.customerForm?.tax_code || viettelItemReview.customer?.tax_code || ''"></span>
                                                </div>
                                                <div>Địa chỉ: <span
                                                        x-text="viettelItemReview.customerForm?.address || viettelItemReview.customer?.address || ''"></span>
                                                </div>
                                                <div>Điện thoại: <span
                                                        x-text="viettelItemReview.customerForm?.phone || viettelItemReview.customer?.phone || ''"></span>
                                                </div>
                                                <div>Hình thức TT: <strong>TM/CK</strong></div>
                                            </div>
                                        </td>
                                    </tr>
                                </table>

                                <!-- Items table -->
                                <table style="width:100%;border-collapse:collapse;font-size:11px;margin-bottom:5px;">
                                    <thead>
                                        <tr style="background:#f3f4f6;">
                                            <th
                                                style="border:1px solid #555;padding:4px 5px;text-align:center;width:26px;">
                                                STT</th>
                                            <th style="border:1px solid #555;padding:4px 5px;text-align:left;">Tên hàng
                                                hóa, dịch vụ</th>
                                            <th
                                                style="border:1px solid #555;padding:4px 5px;text-align:center;width:46px;">
                                                ĐVT</th>
                                            <th
                                                style="border:1px solid #555;padding:4px 5px;text-align:center;width:34px;">
                                                SL</th>
                                            <th
                                                style="border:1px solid #555;padding:4px 5px;text-align:right;width:88px;">
                                                Đơn giá</th>
                                            <th
                                                style="border:1px solid #555;padding:4px 5px;text-align:right;width:88px;">
                                                Thành tiền</th>
                                            <th
                                                style="border:1px solid #555;padding:4px 5px;text-align:center;width:50px;">
                                                Thuế suất</th>
                                            <th
                                                style="border:1px solid #555;padding:4px 5px;text-align:right;width:78px;">
                                                Tiền thuế</th>
                                            <th
                                                style="border:1px solid #555;padding:4px 5px;text-align:right;width:88px;">
                                                TT sau thuế</th>
                                        </tr>
                                        <tr style="font-size:9px;color:#999;text-align:center;">
                                            <td style="border:1px solid #bbb;padding:1px;">1</td>
                                            <td style="border:1px solid #bbb;padding:1px;">2</td>
                                            <td style="border:1px solid #bbb;padding:1px;">3</td>
                                            <td style="border:1px solid #bbb;padding:1px;">4</td>
                                            <td style="border:1px solid #bbb;padding:1px;">5</td>
                                            <td style="border:1px solid #bbb;padding:1px;">6=4×5</td>
                                            <td style="border:1px solid #bbb;padding:1px;">7</td>
                                            <td style="border:1px solid #bbb;padding:1px;">8=6×7</td>
                                            <td style="border:1px solid #bbb;padding:1px;">9=6+8</td>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <template x-if="(viettelItemReview._preview?.lines?.length || 0) > 0">
                                            <template x-for="line in (viettelItemReview._preview?.lines || [])"
                                                :key="line.lineNumber">
                                                <tr :style="line.is_gift ? 'background:#f0fdf4;' : ''">
                                                    <td style="border-bottom:1px solid #e5e7eb;padding:4px 5px;text-align:center;"
                                                        x-text="line.lineNumber"></td>
                                                    <td style="border-bottom:1px solid #e5e7eb;padding:4px 5px;">
                                                        <span x-text="line.name"></span>
                                                        <div x-show="line.discountText"
                                                            style="font-size:10px;color:#d97706;"
                                                            x-text="line.discountText"></div>
                                                        <span x-show="line.is_gift"
                                                            style="font-size:10px;color:#059669;margin-left:4px;">(KM)</span>
                                                    </td>
                                                    <td style="border-bottom:1px solid #e5e7eb;padding:4px 5px;text-align:center;"
                                                        x-text="line.unit || ''"></td>
                                                    <td style="border-bottom:1px solid #e5e7eb;padding:4px 5px;text-align:center;"
                                                        x-text="line.qty"></td>
                                                    <td style="border-bottom:1px solid #e5e7eb;padding:4px 5px;text-align:right;"
                                                        x-text="window.tgsFmtNum(line.unitPrice)"></td>
                                                    <td style="border-bottom:1px solid #e5e7eb;padding:4px 5px;text-align:right;"
                                                        x-text="window.tgsFmtNum(line.lineWithout)"></td>
                                                    <td style="border-bottom:1px solid #e5e7eb;padding:4px 5px;text-align:center;"
                                                        x-text="line.taxPct === null ? 'Chưa khai' : (line.taxPct === 'KCT' ? 'KCT' : line.taxPct + '%')">
                                                    </td>
                                                    <td style="border-bottom:1px solid #e5e7eb;padding:4px 5px;text-align:right;"
                                                        x-text="window.tgsFmtNum(line.taxAmt)"></td>
                                                    <td style="border-bottom:1px solid #e5e7eb;padding:4px 5px;text-align:right;"
                                                        x-text="window.tgsFmtNum(line.lineWith)"></td>
                                                </tr>
                                            </template>
                                        </template>
                                        <template x-if="!(viettelItemReview._preview?.lines?.length)">
                                            <tr>
                                                <td colspan="9"
                                                    style="padding:14px;text-align:center;color:#9ca3af;font-style:italic;font-size:11px;">
                                                    (Tất cả hàng bị bỏ qua — hóa đơn sẽ không có nội dung)</td>
                                            </tr>
                                        </template>
                                    </tbody>
                                    <tfoot>
                                        <tr style="font-weight:600;">
                                            <td colspan="5"
                                                style="border-top:1px solid #555;padding:5px;text-align:right;">Cộng
                                                tiền hàng hóa, dịch vụ:</td>
                                            <td style="border-top:1px solid #555;padding:5px;text-align:right;"
                                                x-text="window.tgsFmtNum(viettelItemReview._preview?.sumWithout || 0)">
                                            </td>
                                            <td style="border-top:1px solid #555;"></td>
                                            <td style="border-top:1px solid #555;padding:5px;text-align:right;"
                                                x-text="window.tgsFmtNum(viettelItemReview._preview?.sumTax || 0)"></td>
                                            <td style="border-top:1px solid #555;"></td>
                                        </tr>
                                        <tr style="font-weight:700;font-size:12px;">
                                            <td colspan="8" style="padding:5px;text-align:right;">Tổng cộng tiền thanh
                                                toán:</td>
                                            <td style="padding:5px;text-align:right;color:#1e40af;"
                                                x-text="window.tgsFmtNum(viettelItemReview._preview?.sumWith || 0)">
                                            </td>
                                        </tr>
                                    </tfoot>
                                </table>

                                <!-- Tax breakdown -->
                                <template x-if="(viettelItemReview._preview?.taxBreakdowns || []).length > 0">
                                    <div
                                        style="display:flex;flex-direction:column;flex-wrap:wrap;gap:4px;font-size:11px;padding:6px 0;border-top:1px solid #e5e7eb;margin-bottom:10px;">
                                        <template x-for="bd in viettelItemReview._preview.taxBreakdowns"
                                            :key="bd.taxPct">
                                            <div>
                                                Tổng tiền hàng chịu thuế GTGT <span
                                                    x-text="bd.taxPct === null ? 'chưa khai' : (bd.taxPct === 'KCT' ? 'KCT (không chịu thuế)' : bd.taxPct + '%')"></span>:
                                                <strong x-text="window.tgsFmtNum(bd.taxableAmount || 0)"></strong>
                                                &nbsp;·&nbsp; Tiền thuế GTGT: <strong
                                                    x-text="window.tgsFmtNum(bd.taxAmount || 0)"></strong>
                                            </div>
                                        </template>
                                    </div>
                                </template>
                                <template x-if="!(viettelItemReview._preview?.taxBreakdowns || []).length">
                                    <div
                                        style="display:flex;flex-direction:column;flex-wrap:wrap;gap:4px;font-size:11px;padding:6px 0;border-top:1px solid #e5e7eb;margin-bottom:10px;">
                                        <div>Tổng tiền hàng: <strong
                                                x-text="window.tgsFmtNum(viettelItemReview._preview?.sumWithout || 0)"></strong>
                                        </div>
                                        <div>Tiền thuế: <strong
                                                x-text="window.tgsFmtNum(viettelItemReview._preview?.sumTax || 0)"></strong>
                                        </div>
                                    </div>
                                </template>

                                <!-- Signature row -->
                                <div
                                    style="display:flex;justify-content:space-between;font-size:11px;border-top:1px solid #e5e7eb;padding-top:8px;color:#6b7280;">
                                    <span>Người mua hàng<br><em style="color:#9ca3af;">(Ký, họ tên)</em></span>
                                    <span style="text-align:center;">Người bán hàng<br><em style="color:#d97706;">Chữ ký
                                            số: [PREVIEW — chưa phát hành]</em></span>
                                </div>
                            </div>
                        </div><!-- /invoice paper -->

                        <p class="text-center text-xs text-gray-400 mt-4 italic">Preview tham khảo — không lưu backend ·
                            Hóa đơn thực được phát hành sau khi bấm xác nhận gửi thuế</p>
                    </div>
                </div><!-- /RIGHT -->

            </div><!-- /BODY -->

            <!-- ── FOOTER ── -->
            <div class="flex-shrink-0 flex items-center justify-between px-5 py-3 border-t bg-white gap-2">
                <!-- Gợi ý phím tắt phải ĐỌC ĐƯỢC TỪ XA: đây là thao tác chính của
                     màn này, chữ xám nhạt thì nhân viên không bao giờ để ý tới. -->
                <span
                    class="hidden sm:flex items-center gap-2 rounded-xl border-2 border-blue-500 bg-blue-50 px-3 py-1.5">
                    <kbd
                        class="px-2.5 py-1 rounded-lg bg-blue-600 text-white font-sans text-sm font-extrabold shadow-sm">Enter</kbd>
                    <span class="text-sm font-bold text-blue-900"
                        x-text="getReviewTaxSendCount() > 0 ? 'để gửi thuế & in bill' : 'để in bill (đơn mã Z không gửi thuế)'"></span>
                </span>
                <div class="flex flex-wrap gap-2 ml-auto">
                    <!-- ĐƯỜNG LÙI: soi preview thấy chưa ổn thì hoãn, gửi sau.
                         Đơn đã lưu xong từ trước khi màn này mở nên không mất gì;
                         nó nằm ở màn "Gửi thuế" chờ gửi lại. Ẩn khi đang gửi dở:
                         lúc đó hoá đơn có thể đã phát hành, đóng màn chỉ làm mất
                         dấu vết chứ không thu hồi được. -->
                    <button type="button" x-show="!viettelItemReview.isSaving" x-on:click="cancelItemReviewForLater()"
                        x-on:keydown.enter.stop=""
                        class="px-4 py-2 rounded-lg text-sm font-semibold text-gray-700 bg-white border border-gray-300 hover:bg-gray-50 flex items-center gap-2">
                        <span>Hủy gửi thuế</span>
                        <kbd
                            class="px-1.5 py-0.5 rounded bg-gray-100 border border-gray-300 text-[11px] font-sans text-gray-600">Esc</kbd>
                    </button>
                    <button type="button" x-show="!viettelItemReview.isLoading" x-on:click="proceedItemReview()"
                        :disabled="viettelItemReview.isSaving || hasReviewUnsplitPromoItems()"
                        :style="viettelItemReview.confirmStep ? 'background:#ea580c;' : 'background:#2563eb;'"
                        class="px-4 py-2 rounded-lg text-sm font-semibold text-white hover:opacity-90 disabled:opacity-60 flex items-center gap-2">
                        <svg x-show="viettelItemReview.isSaving" class="animate-spin h-4 w-4"
                            xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4">
                            </circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"></path>
                        </svg>
                        <span x-show="viettelItemReview.isSaving">Đang gửi thuế &amp; in bill...</span>
                        <span x-show="!viettelItemReview.isSaving && viettelItemReview.confirmStep">Đã kiểm tra — gửi
                            thuế &amp; in bill</span>
                        <span
                            x-show="!viettelItemReview.isSaving && !viettelItemReview.confirmStep && getReviewTaxSendCount() > 0">Gửi
                            thuế &amp; in bill →</span>
                        <!-- Đơn toàn mã Z: không có gì để khai, chỉ in bill -->
                        <span
                            x-show="!viettelItemReview.isSaving && !viettelItemReview.confirmStep && getReviewTaxSendCount() === 0"
                            x-cloak>In bill →</span>
                    </button>
                </div>
            </div>

        </div><!-- /full-height shell -->
    </div>
    <!-- [TGS-VIETTEL-INVOICE::POS-INTEGRATION] Item Review Modal END -->

    <!-- [TGS-VIETTEL-INVOICE::POS-INTEGRATION] Viettel CQT Confirm Modal -->
    <div x-show="viettelCQT.showModal" class="fixed inset-0 flex items-center justify-center p-4" style="z-index: 1080;"
        x-cloak>
        <div class="fixed inset-0 bg-black bg-opacity-50" x-on:click="closeViettelCQTModal()"></div>
        <div class="relative bg-white rounded-2xl w-full max-w-xl shadow-xl overflow-hidden">
            <div class="px-6 py-4 border-b bg-gray-50">
                <h3 class="text-lg font-semibold text-gray-900"
                    x-text="viettelCQT.isViewOnly ? 'Chi tiết hóa đơn điện tử' : 'Đang gửi hóa đơn lên cục thuế'"></h3>
                <p class="text-sm text-gray-600 mt-1">Mã đơn: <span class="font-medium"
                        x-text="receiptNo || lastOrderInfo?.sale_code || '-'"></span></p>
            </div>

            <div class="p-6 space-y-4 max-h-[60vh] overflow-y-auto">
                <div x-show="!viettelCQT.isViewOnly"
                    class="rounded-lg border border-blue-200 bg-blue-50 px-4 py-3 text-sm text-blue-800">
                    Hệ thống tự động thực hiện 2 bước: phát hành hóa đơn Viettel, sau đó gửi hóa đơn lên CQT. Bạn chỉ
                    cần theo dõi log.
                </div>
                <div x-show="viettelCQT.isViewOnly"
                    class="rounded-lg border border-slate-200 bg-slate-50 px-4 py-3 text-sm text-slate-700">
                    Xem trạng thái & lịch sử gửi hóa đơn của đơn hàng này.
                </div>

                <div class="rounded-lg border border-gray-200 bg-white px-4 py-3">
                    <div class="flex items-center justify-between gap-3">
                        <p class="text-sm font-semibold text-gray-800">Trạng thái gần nhất</p>
                        <button type="button" x-on:click="fetchViettelCQTLogs()"
                            :disabled="viettelCQT.isLoadingLogs || viettelCQT.isSending"
                            class="text-xs px-2 py-1 border border-gray-300 rounded text-gray-600 hover:bg-gray-100 disabled:opacity-60">
                            Làm mới log
                        </button>
                    </div>

                    <div x-show="viettelCQT.isLoadingLogs" class="mt-2 text-xs text-gray-500">Đang tải log...</div>

                    <template x-if="viettelCQT.latestInvoice">
                        <div class="mt-3 grid grid-cols-1 sm:grid-cols-2 gap-2 text-sm">
                            <div class="rounded border border-gray-100 bg-gray-50 px-3 py-2">
                                <span class="text-gray-500">State:</span>
                                <span class="ml-1 inline-flex items-center px-2 py-0.5 text-xs rounded-full border"
                                    :class="getViettelStateClass(viettelCQT.latestInvoice.invoice_state)"
                                    x-text="getViettelStateLabel(viettelCQT.latestInvoice.invoice_state)"></span>
                            </div>
                            <div class="rounded border border-gray-100 bg-gray-50 px-3 py-2">
                                <span class="text-gray-500">Transaction:</span>
                                <span class="font-medium ml-1"
                                    x-text="viettelCQT.latestInvoice.issue_transaction_uuid || '-'"></span>
                            </div>
                            <div class="rounded border border-gray-100 bg-gray-50 px-3 py-2">
                                <span class="text-gray-500">Issue HTTP:</span>
                                <span class="font-medium ml-1"
                                    x-text="viettelCQT.latestInvoice.issue_http_code || '-'"></span>
                            </div>
                            <div class="rounded border border-gray-100 bg-gray-50 px-3 py-2">
                                <span class="text-gray-500">CQT HTTP:</span>
                                <span class="font-medium ml-1"
                                    x-text="viettelCQT.latestInvoice.cqt_http_code || '-'"></span>
                            </div>
                        </div>
                    </template>

                    <template x-if="!viettelCQT.latestInvoice && !viettelCQT.isLoadingLogs">
                        <p class="mt-2 text-xs text-gray-500">Chưa có log trước đó cho đơn này.</p>
                    </template>
                </div>

                <div x-show="viettelCQT.statusMessage" class="text-sm text-red-600" x-text="viettelCQT.statusMessage">
                </div>

                <div class="rounded-lg border border-gray-200 bg-gray-50 overflow-hidden">
                    <button type="button" x-on:click="viettelCQT.showDevLogs = !viettelCQT.showDevLogs"
                        class="w-full px-4 py-3 text-left text-sm font-semibold text-gray-700 hover:bg-gray-100 flex items-center justify-between">
                        <span>Nhật ký kỹ thuật (dev)</span>
                        <span x-text="viettelCQT.showDevLogs ? 'Ẩn' : 'Hiện'"></span>
                    </button>

                    <div x-show="viettelCQT.showDevLogs" class="px-4 pb-4 space-y-2 max-h-56 overflow-y-auto">
                        <template x-if="!Array.isArray(viettelCQT.logs) || viettelCQT.logs.length === 0">
                            <p class="text-xs text-gray-500">Chưa có bản ghi log.</p>
                        </template>

                        <template x-for="log in (viettelCQT.logs || [])" :key="log.local_viettel_invoice_log_id">
                            <div class="rounded border border-gray-200 bg-white p-3">
                                <div class="flex items-center justify-between gap-2">
                                    <div class="text-xs text-gray-500" x-text="log.created_at || '-'"></div>
                                    <span class="text-xs px-2 py-0.5 rounded border"
                                        :class="log.error_message ? 'border-red-300 text-red-700 bg-red-50' : 'border-emerald-300 text-emerald-700 bg-emerald-50'"
                                        x-text="log.error_message ? 'Lỗi' : 'OK'"></span>
                                </div>

                                <div class="mt-2 text-sm text-gray-800">
                                    <span class="font-medium"
                                        x-text="log.step_name || log.action_name || 'step'"></span>
                                    <span class="text-gray-500"> · HTTP </span>
                                    <span class="font-medium" x-text="log.http_code || '-' "></span>
                                </div>

                                <div x-show="log.endpoint" class="mt-1 text-xs text-gray-400 break-all"
                                    x-text="log.endpoint"></div>
                                <div x-show="log.error_message" class="mt-1 text-xs text-red-600"
                                    x-text="log.error_message"></div>
                                <div x-show="log.response_payload" class="mt-2">
                                    <div class="text-xs text-gray-500 mb-1">Response từ Viettel:</div>
                                    <pre class="text-xs bg-gray-50 border border-gray-200 rounded p-2 overflow-x-auto whitespace-pre-wrap break-all max-h-40 overflow-y-auto"
                                        x-text="log.response_payload"></pre>
                                </div>
                            </div>
                        </template>
                    </div>
                </div>
            </div>

            <div class="px-6 py-4 border-t bg-gray-50 flex flex-wrap gap-2 justify-end">
                <button type="button" x-on:click="closeViettelCQTModal()" :disabled="viettelCQT.isSending"
                    class="px-4 py-2 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 hover:bg-gray-100 disabled:opacity-60">
                    <span x-show="viettelCQT.isViewOnly">Đóng</span>
                    <span x-show="!viettelCQT.isViewOnly">Để sau</span>
                </button>
                <!-- Sai thông tin người mua thì bấm "Gửi lại" bao nhiêu lần cũng
                     sai y như cũ — màn này không có chỗ nào sửa được. Đưa nhân
                     viên về đúng form đã nhập ở màn kiểm tra. -->
                <button type="button"
                    x-show="!viettelCQT.isSending && viettelCQT.saleLedgerId && !viettelCQT.cqtSentSuccess"
                    x-on:click="reopenItemReviewToFixBuyer()" class="px-4 py-2 rounded-lg text-sm font-semibold border"
                    :class="isViettelBuyerError()
                        ? 'bg-amber-500 text-white border-amber-500 hover:bg-amber-600'
                        : 'bg-white text-gray-700 border-gray-300 hover:bg-gray-50'">
                    Sửa thông tin người mua
                </button>
                <button type="button" x-show="!viettelCQT.isViewOnly && !viettelCQT.cqtSentSuccess"
                    x-on:click="retryViettelCQT()" :disabled="viettelCQT.isSending"
                    :class="viettelCQT.isSending ? 'opacity-60 cursor-not-allowed' : ''"
                    class="px-4 py-2 bg-green-600 rounded-lg text-sm font-medium text-white hover:bg-green-700">
                    <span x-show="!viettelCQT.isSending">Gửi lại cục thuế</span>
                    <span x-show="viettelCQT.isSending">Đang gửi...</span>
                </button>
                <button type="button" x-show="viettelCQT.cqtSentSuccess" x-on:click="closeViettelCQTModal()"
                    data-compact-page-trigger="1" data-modal-title="Danh sách gửi thuế"
                    data-modal-url="<?php echo esc_url(home_url('pos-viettel-tax')); ?>"
                    class="px-4 py-2 bg-blue-600 rounded-lg text-sm font-medium text-white hover:bg-blue-700 inline-flex items-center gap-1.5">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24"
                        stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round"
                            d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2" />
                    </svg>
                    Xem DS gửi thuế
                </button>
            </div>
        </div>
    </div>
    <!-- [TGS-VIETTEL-INVOICE::POS-INTEGRATION] END -->

    <!-- HTSoft Import Modal (Alpine.js) -->
    <div x-show="showHtSoftImportModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center">
        <!-- Backdrop -->
        <div class="absolute inset-0 bg-black bg-opacity-50"></div>
        <!-- Modal Panel -->
        <div class="relative bg-white rounded-2xl shadow-2xl w-full max-w-[95vw] mx-4 max-h-screen overflow-y-auto">
            <!-- Header -->
            <div class="flex items-center justify-between p-3 border-b border-gray-200 bg-orange-50 rounded-t-2xl">
                <div class="flex items-center gap-3">
                    <span class="text-xl">📋</span>
                    <div>
                        <h3 class="text-base font-bold text-orange-800">Import hóa đơn HTSoft</h3>
                        <p class="text-[11px] text-orange-600 mt-0.5 mb-0">Mã <strong>Z</strong> = hàng KM &nbsp;·&nbsp;
                            Mọi mã so khớp <em>chính xác</em>, không khớp cần can thiệp thủ công</p>
                    </div>
                </div>
                <button @click="requestCloseHtSoftImportModal()"
                    class="w-8 h-8 flex items-center justify-center rounded-full bg-gray-200 hover:bg-gray-300 text-gray-600 transition-colors">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24"
                        stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <!-- Body -->
            <div class="p-3 space-y-4">
                <!-- Tab selector -->
                <div
                    class="flex rounded-lg overflow-hidden border border-blue-200 bg-gray-50 p-0.5 text-sm font-medium">
                    <button type="button" class="flex-1 py-2 transition-colors"
                        :class="htSoftScanMode === 'htsoft' ? 'bg-cyan-500 text-white' : 'bg-white text-gray-600 hover:bg-cyan-50'"
                        @click="if(htSoftScanMode !== 'htsoft'){ htSoftScanMode = 'htsoft'; _htSoftReset(); }">
                        Ảnh HTSoft (bảng trên phần mềm)
                    </button>
                    <button type="button" class="flex-1 py-2 transition-colors border-l border-cyan-200"
                        :class="htSoftScanMode === 'invoice' ? 'bg-cyan-500 text-white' : 'bg-white text-gray-600 hover:bg-cyan-50'"
                        @click="if(htSoftScanMode !== 'invoice'){ htSoftScanMode = 'invoice'; _htSoftReset(); }">
                        Ảnh Phiếu bán hàng (đã in)
                    </button>
                    <button type="button" class="flex-1 py-2 transition-colors border-l border-cyan-200"
                        :class="htSoftScanMode === 'excel' ? 'bg-cyan-500 text-white' : 'bg-white text-gray-600 hover:bg-cyan-50'"
                        @click="if(htSoftScanMode !== 'excel'){ htSoftScanMode = 'excel'; _htSoftReset(); }">
                        Excel HTSoft
                    </button>
                </div>
                <!-- Drop Zone -->
                <div x-show="htSoftScanMode !== 'excel' && (htSoftImagePreviews || []).length === 0"
                    x-ref="htSoftDropZone" tabindex="0"
                    class="border-2 border-dashed border-cyan-300 rounded-xl p-8 text-center bg-cyan-50 cursor-pointer hover:bg-cyan-100 transition-colors outline-none focus:border-cyan-500"
                    @click="$refs.htSoftFileInput.click()" @dragover="htSoftHandleDragOver($event)"
                    @drop="htSoftHandleDrop($event)" @paste.stop="htSoftHandlePasteEvent($event)">
                    <div class="text-4xl mb-2">📷</div>
                    <p class="text-sm font-semibold text-orange-700 mb-1">Chọn ảnh hoặc kéo thả vào đây</p>
                    <p class="text-xs text-cyan-700 font-medium mb-2 lg:hidden">Trên mobile: bấm nút Chụp ảnh AI để mở
                        camera nhanh</p>
                    <p class="text-xs text-gray-500">Hoặc nhấn <kbd
                            class="px-1 py-0.5 bg-white border border-gray-300 rounded text-xs text-gray-500">Ctrl+V</kbd>
                        để dán ảnh từ clipboard</p>
                    <input type="file" x-ref="htSoftFileInput" class="hidden" accept="image/*" multiple
                        @change="htSoftHandleFileInput($event)">
                    <input type="file" x-ref="htSoftCameraInput" class="hidden" accept="image/*" capture="environment"
                        @change="htSoftHandleCameraCapture($event)">
                </div>

                <!-- Image Preview -->
                <div x-show="htSoftScanMode !== 'excel' && (htSoftImagePreviews || []).length > 0" class="space-y-2">
                    <div class="flex items-center justify-between">
                        <p class="text-xs font-semibold text-cyan-700">
                            Đã chọn <span x-text="(htSoftImagePreviews || []).length"></span> ảnh để gửi cùng 1 prompt
                        </p>
                        <button @click="_htSoftClearSelectedImage()"
                            class="px-2 py-1 text-[11px] font-semibold text-red-600 bg-red-50 border border-red-200 rounded hover:bg-red-100 transition-colors">
                            Xóa tất cả
                        </button>
                    </div>
                    <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 gap-2">
                        <template x-for="(img, idx) in htSoftImagePreviews" :key="idx">
                            <div class="relative rounded-xl border border-gray-200 bg-gray-50 p-1">
                                <img :src="img" class="w-full h-24 object-cover rounded-lg">
                                <button @click="htSoftRemoveSelectedImage(idx)"
                                    class="absolute -top-1 -right-1 w-5 h-5 flex items-center justify-center bg-red-500 text-white rounded-full hover:bg-red-600 text-[10px]">✕</button>
                            </div>
                        </template>
                    </div>
                </div>

                <label x-show="htSoftScanMode !== 'excel'"
                    class="inline-flex items-center gap-2 rounded-lg border border-blue-200 bg-blue-50 px-3 py-2 text-xs text-blue-800">
                    <input type="checkbox" x-model="htSoftSendHighQualityImage"
                        class="h-4 w-4 rounded border-blue-300 text-blue-600 focus:ring-blue-500">
                    <span>
                        Gửi ảnh chất lượng cao
                        <span class="text-blue-600">(mặc định chất lượng thường, bật khi ảnh mờ)</span>
                    </span>
                </label>

                <div x-show="htSoftScanMode !== 'excel' && (htSoftImagePreviews || []).length > 0 && htSoftShowCaptureConfirm && !htSoftIsProcessing"
                    class="rounded-xl border border-cyan-200 bg-cyan-50 p-3">
                    <p class="text-sm font-semibold text-cyan-800 mb-2">Ảnh đã chụp xong. Bạn muốn làm gì tiếp?</p>
                    <div class="flex gap-2">
                        <button type="button" @click="htSoftConfirmCapturedImage()"
                            class="flex-1 px-3 py-2 text-sm font-bold text-white bg-cyan-500 hover:bg-cyan-600 rounded-lg transition-colors">
                            Tiếp tục
                        </button>
                        <button type="button" @click="htSoftRetakeCapturedImage()"
                            class="flex-1 px-3 py-2 text-sm font-semibold text-cyan-700 bg-white border border-cyan-300 hover:bg-cyan-100 rounded-lg transition-colors">
                            Chụp lại
                        </button>
                    </div>
                </div>

                <div x-show="htSoftScanMode === 'excel'"
                    class="space-y-4 rounded-xl border border-cyan-200 bg-cyan-50 p-3">
                    <div class="flex items-start justify-between gap-4">
                        <div>
                            <p class="text-sm font-semibold text-cyan-900">Import batch bill từ 2 file Excel</p>
                            <p class="text-xs text-cyan-700 mt-1">File bán hàng là bắt buộc. File khách hàng dùng để map
                                <strong>Mã KH → SĐT</strong>. Kết quả được giữ trong modal để duyệt lần lượt từng bill.
                            </p>
                        </div>
                        <button x-show="(htSoftExcelBatchResult || []).length > 0" type="button"
                            @click="clearHtSoftExcelBatch()"
                            class="shrink-0 px-3 py-1.5 text-xs font-semibold text-red-700 bg-white border border-red-200 rounded-lg hover:bg-red-50 transition-colors">
                            Xóa batch
                        </button>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                        <label class="block rounded-xl border border-white bg-white p-3 shadow-sm">
                            <span class="block text-xs font-semibold text-gray-700 mb-2">1. File bán hàng HTSoft</span>
                            <input type="file"
                                accept=".xlsx,.xls,.csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/vnd.ms-excel,text/csv"
                                @change="htSoftHandleExcelSalesFileInput($event)"
                                class="block w-full text-xs text-gray-700 file:mr-3 file:rounded-lg file:border-0 file:bg-cyan-500 file:px-3 file:py-2 file:text-xs file:font-semibold file:text-white hover:file:bg-cyan-600">
                            <span class="mt-2 block text-xs text-cyan-700"
                                x-text="htSoftExcelSalesFileName || 'Chưa chọn file bán hàng'"></span>
                        </label>

                        <label class="block rounded-xl border border-white bg-white p-3 shadow-sm">
                            <span class="block text-xs font-semibold text-gray-700 mb-2">2. File khách hàng để lấy
                                SĐT</span>
                            <input type="file"
                                accept=".xlsx,.xls,.csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/vnd.ms-excel,text/csv"
                                @change="htSoftHandleExcelCustomerFileInput($event)"
                                class="block w-full text-xs text-gray-700 file:mr-3 file:rounded-lg file:border-0 file:bg-white file:px-3 file:py-2 file:text-xs file:font-semibold file:text-cyan-700 border border-cyan-200 rounded-lg hover:bg-cyan-50">
                            <span class="mt-2 block text-xs text-cyan-700"
                                x-text="htSoftExcelCustomerFileName || 'Không bắt buộc - để trống nếu chưa có'"></span>
                        </label>
                    </div>

                    <div x-show="htSoftExcelBatchSummary" class="grid grid-cols-2 md:grid-cols-4 gap-2 text-xs">
                        <div class="rounded-lg bg-white border border-cyan-100 px-3 py-2">
                            <div class="text-gray-500">Số bill</div>
                            <div class="text-base font-bold text-cyan-800"
                                x-text="htSoftExcelBatchSummary?.bill_count || 0"></div>
                        </div>
                        <div class="rounded-lg bg-white border border-cyan-100 px-3 py-2">
                            <div class="text-gray-500">Số dòng</div>
                            <div class="text-base font-bold text-cyan-800"
                                x-text="htSoftExcelBatchSummary?.line_count || 0"></div>
                        </div>
                        <div class="rounded-lg bg-white border border-cyan-100 px-3 py-2">
                            <div class="text-gray-500">Bill có SĐT</div>
                            <div class="text-base font-bold text-cyan-800"
                                x-text="htSoftExcelBatchSummary?.matched_customer_count || 0"></div>
                        </div>
                        <div class="rounded-lg bg-white border border-cyan-100 px-3 py-2">
                            <div class="text-gray-500">Dòng KH</div>
                            <div class="text-base font-bold text-cyan-800"
                                x-text="htSoftExcelBatchSummary?.customer_row_count || 0"></div>
                        </div>
                    </div>
                </div>

                <!-- Error -->
                <div x-show="htSoftImportError"
                    class="bg-red-50 border border-red-200 rounded-lg px-3 py-2 text-sm text-red-700"
                    x-text="htSoftImportError"></div>

                <!-- Processing state -->
                <div x-show="htSoftIsProcessing" class="flex items-center gap-2 text-sm text-orange-600">
                    <svg class="animate-spin h-4 w-4" xmlns="http://www.w3.org/2000/svg" fill="none"
                        viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4">
                        </circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z">
                        </path>
                    </svg>
                    <span
                        x-text="htSoftScanMode === 'excel' ? 'Đang đọc file Excel và gom bill...' : (htSoftScanMode === 'invoice' ? 'Đang đọc phiếu bán hàng với AI...' : 'Đang phân tích ảnh với AI...')"></span>
                </div>

                <div x-show="htSoftScanMode === 'excel' && (htSoftExcelBatchResult || []).length > 0"
                    class="rounded-xl border border-gray-200 bg-white p-3 shadow-sm space-y-3">
                    <div class="flex items-center justify-between gap-3">
                        <div>
                            <p class="text-sm font-semibold text-gray-800">Danh sách bill đã đọc từ Excel</p>
                            <p class="text-xs text-gray-500">Chọn bill để map và fill vào tab POS. Dữ liệu batch được
                                giữ lại đến khi bạn bấm xóa batch.</p>
                        </div>
                        <div class="text-xs text-gray-500" x-show="htSoftExcelSelectedBillKey">
                            Đang xem bill: <span class="font-semibold text-cyan-700"
                                x-text="htSoftExcelSelectedBillKey"></span>
                        </div>
                    </div>

                    <div class="overflow-x-auto max-h-72 border border-gray-100 rounded-lg">
                        <table class="w-full text-xs border-collapse">
                            <thead class="sticky top-0 bg-gray-50 text-gray-700">
                                <tr>
                                    <th class="px-2 py-2 text-left border-b border-gray-200">Số CT</th>
                                    <th class="px-2 py-2 text-left border-b border-gray-200">Ngày CT</th>
                                    <th class="px-2 py-2 text-left border-b border-gray-200">Khách hàng</th>
                                    <th class="px-2 py-2 text-right border-b border-gray-200">Dòng</th>
                                    <th class="px-2 py-2 text-right border-b border-gray-200">Tổng tiền</th>
                                    <th class="px-2 py-2 text-center border-b border-gray-200">Map</th>
                                    <th class="px-2 py-2 text-center border-b border-gray-200">Trạng thái</th>
                                    <th class="px-2 py-2 text-right border-b border-gray-200">Thao tác</th>
                                </tr>
                            </thead>
                            <tbody>
                                <template x-for="bill in htSoftExcelBatchResult" :key="bill.bill_key">
                                    <tr
                                        :class="htSoftExcelSelectedBillKey === bill.bill_key ? 'bg-cyan-50' : 'bg-white'">
                                        <td class="px-2 py-2 border-b border-gray-100 font-semibold text-gray-800"
                                            x-text="bill.invoice_no"></td>
                                        <td class="px-2 py-2 border-b border-gray-100 text-gray-600"
                                            x-text="bill.invoice_datetime || '—'"></td>
                                        <td class="px-2 py-2 border-b border-gray-100">
                                            <div class="font-medium text-gray-700"
                                                x-text="bill.customer?.name || bill.customer?.code || 'Khách lẻ'"></div>
                                            <div class="text-[11px] text-gray-500"
                                                x-text="bill.customer?.phone || 'Không có SĐT'"></div>
                                        </td>
                                        <td class="px-2 py-2 border-b border-gray-100 text-right text-gray-700"
                                            x-text="bill.items?.length || 0"></td>
                                        <td class="px-2 py-2 border-b border-gray-100 text-right text-gray-700"
                                            x-text="Number(bill.htsoft_total || 0).toLocaleString('vi-VN')"></td>
                                        <td class="px-2 py-2 border-b border-gray-100 text-center">
                                            <div class="text-[11px] text-gray-600" x-show="bill.map_ready">
                                                <span class="font-semibold text-green-700"
                                                    x-text="bill.mapped_count || 0"></span>/<span
                                                    x-text="bill.items?.length || 0"></span>
                                            </div>
                                            <div class="text-[11px] text-gray-400" x-show="!bill.map_ready">Chưa map
                                            </div>
                                        </td>
                                        <td class="px-2 py-2 border-b border-gray-100 text-center">
                                            <span x-show="bill.processed"
                                                class="inline-flex items-center rounded-full bg-green-100 px-2 py-0.5 text-[10px] font-semibold text-green-700">Đã
                                                fill</span>
                                            <span
                                                x-show="!bill.processed && bill.map_ready && (bill.ambiguous_count || 0) > 0"
                                                class="inline-flex items-center rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-semibold text-amber-800">Mơ
                                                hồ</span>
                                            <span
                                                x-show="!bill.processed && bill.map_ready && (bill.unmatched_count || 0) > 0 && !(bill.ambiguous_count || 0)"
                                                class="inline-flex items-center rounded-full bg-red-100 px-2 py-0.5 text-[10px] font-semibold text-red-700">Thiếu
                                                SKU</span>
                                            <span
                                                x-show="!bill.processed && bill.map_ready && !(bill.ambiguous_count || 0) && !(bill.unmatched_count || 0)"
                                                class="inline-flex items-center rounded-full bg-cyan-100 px-2 py-0.5 text-[10px] font-semibold text-cyan-700">Sẵn
                                                sàng</span>
                                            <span x-show="!bill.map_ready"
                                                class="inline-flex items-center rounded-full bg-gray-100 px-2 py-0.5 text-[10px] font-semibold text-gray-600">Chưa
                                                map</span>
                                        </td>
                                        <td class="px-2 py-2 border-b border-gray-100 text-right">
                                            <div class="flex flex-wrap justify-end gap-1">
                                                <button type="button"
                                                    @click="selectHtSoftExcelBill(bill.bill_key, { autoMap: !bill.map_ready })"
                                                    class="px-2 py-1 rounded border border-cyan-200 bg-cyan-50 text-cyan-700 hover:bg-cyan-100">Xem</button>
                                                <button type="button" @click="mapHtSoftExcelBill(bill.bill_key)"
                                                    class="px-2 py-1 rounded border border-orange-200 bg-orange-50 text-orange-700 hover:bg-orange-100">Map</button>
                                                <button type="button" @click="openHtSoftExcelBillTab(bill.bill_key)"
                                                    class="px-2 py-1 rounded border border-blue-200 bg-blue-50 text-blue-700 hover:bg-blue-100">Tạo
                                                    tab</button>
                                                <button type="button"
                                                    @click="fillHtSoftExcelBillToTab(bill.bill_key, false)"
                                                    class="px-2 py-1 rounded border border-green-200 bg-green-50 text-green-700 hover:bg-green-100">Fill</button>
                                            </div>
                                        </td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Map Result Table -->
                <div x-show="htSoftMappingDone && htSoftMapResult.length > 0">
                    <!-- Warning -->
                    <div x-show="htSoftDiffWarning"
                        class="mb-2 bg-amber-50 border border-amber-200 rounded-lg px-3 py-2 text-xs text-amber-700 whitespace-pre-line"
                        x-text="htSoftDiffWarning"></div>
                    <div x-show="htSoftScanMode === 'excel'"
                        class="mb-2 bg-cyan-50 border border-cyan-200 rounded-lg px-3 py-2 text-xs text-cyan-800">
                        Bill Excel đang duyệt: <span class="font-semibold"
                            x-text="htSoftInvoiceNo || htSoftExcelSelectedBillKey || '—'"></span>
                        <span class="mx-2">·</span>
                        Ngày CT: <span class="font-semibold" x-text="htSoftInvoiceDateTime || '—'"></span>
                    </div>
                    <!-- Customer -->
                    <div x-show="htSoftImportCustomer && htSoftImportCustomer.phone"
                        class="mb-2 bg-blue-50 border border-blue-200 rounded-lg px-3 py-2 text-xs text-blue-800">
                        👤 Khách: <span class="font-semibold"
                            x-text="htSoftImportCustomer?.name || '(chưa có tên)'"></span>
                        — SĐT: <span class="font-mono font-semibold" x-text="htSoftImportCustomer?.phone"></span>
                    </div>
                    <!-- Items table -->
                    <div class="overflow-x-auto">
                        <table class="w-full text-xs border-collapse">
                            <thead>
                                <tr class="bg-orange-100 text-orange-800">
                                    <th class="px-1.5 py-1.5 text-center border border-orange-200 w-7">
                                        <input type="checkbox"
                                            :checked="htSoftMapResult.filter(r=>r.found).length > 0 && htSoftMapResult.filter(r=>r.found).every(r=>r.selected)"
                                            @change="htSoftToggleSelectAllFound($event.target.checked)"
                                            title="Chọn/bỏ tất cả">
                                    </th>
                                    <th class="px-1.5 py-1.5 text-center border border-orange-200 w-8">#</th>
                                    <th class="px-2 py-1.5 text-left border border-orange-200">Mã HTSoft</th>
                                    <th class="px-2 py-1.5 text-left border border-orange-200">Mã nội bộ</th>
                                    <th class="px-2 py-1.5 text-left border border-orange-200">Tên sản phẩm</th>
                                    <th
                                        class="px-2 py-1.5 text-center border border-orange-200 bg-indigo-100 text-indigo-800">
                                        ĐVT ảnh</th>
                                    <th
                                        class="px-2 py-1.5 text-center border border-orange-200 bg-indigo-100 text-indigo-800">
                                        Tỷ lệ</th>
                                    <th
                                        class="px-2 py-1.5 text-center border border-orange-200 bg-indigo-100 text-indigo-800">
                                        ĐVT cuối</th>
                                    <th class="px-2 py-1.5 text-right border border-orange-200">SL ảnh</th>
                                    <th
                                        class="px-2 py-1.5 text-right border border-orange-200 bg-blue-100 text-blue-800">
                                        SL thực</th>
                                    <th class="px-2 py-1.5 text-right border border-orange-200">Đ.giá ảnh</th>
                                    <th
                                        class="px-2 py-1.5 text-right border border-orange-200 bg-blue-100 text-blue-800">
                                        Đ.giá cuối</th>
                                    <th class="px-2 py-1.5 text-right border border-orange-200">Giá web</th>
                                    <th class="px-2 py-1.5 text-right border border-orange-200">CK%</th>
                                    <th class="px-2 py-1.5 text-center border border-orange-200">Trạng thái</th>
                                </tr>
                            </thead>
                            <tbody>
                                <template x-for="(mapItem, idx) in htSoftMapResult" :key="idx">
                                    <tr
                                        :class="mapItem.ambiguous ? 'bg-amber-50 ring-2 ring-amber-300' : (mapItem.manual_choice ? 'bg-orange-50 ring-2 ring-orange-400 shadow-inner' : (mapItem.found ? (mapItem.selected ? 'bg-white' : 'bg-gray-100 opacity-60') : 'bg-red-50'))">
                                        <!-- Checkbox -->
                                        <td class="px-1.5 py-1 border border-gray-200 text-center">
                                            <input type="checkbox" :checked="mapItem.selected"
                                                @change="htSoftToggleRowSelected(idx, $event.target.checked)"
                                                :disabled="!mapItem.found">
                                        </td>
                                        <td class="px-1.5 py-1 border border-gray-200 text-center text-gray-600"
                                            x-text="idx + 1"></td>
                                        <td class="px-2 py-1 border border-gray-200 font-mono text-gray-600">
                                            <span class="inline-flex items-center gap-1.5">
                                                <span
                                                    x-show="Boolean(mapItem.manual_choice || mapItem.is_fuzzy_warning || mapItem.ambiguous)"
                                                    class="inline-flex items-center justify-center text-[18px] leading-none"
                                                    title="Dòng fuzzy / chọn thủ công">🟠</span>
                                                <span x-text="mapItem.htsoft_sku"></span>
                                            </span>
                                        </td>
                                        <td class="px-2 py-1 border border-gray-200 font-mono"
                                            :class="mapItem.found ? 'text-green-700 font-semibold' : 'text-red-500'"
                                            x-text="mapItem.found ? mapItem.mapped_sku : '—'"></td>
                                        <td class="px-2 py-1 border border-gray-200 text-gray-800"
                                            x-text="mapItem.found ? mapItem.product_name : mapItem.name || '—'"></td>
                                        <!-- ĐVT ảnh: select từ config nếu có, txt nếu không -->
                                        <td class="px-1.5 py-1 border border-gray-200 text-center bg-indigo-50">
                                            <template
                                                x-if="mapItem.found && mapItem.img_unit_configs && mapItem.img_unit_configs.length > 0">
                                                <select @change="htSoftChangeImgUnit(idx, $event.target.value)"
                                                    class="w-16 border border-indigo-300 rounded px-1 py-0.5 text-xs focus:ring-1 focus:ring-indigo-400 focus:outline-none bg-white">
                                                    <template x-for="cfg in mapItem.img_unit_configs" :key="cfg.unit">
                                                        <option :value="cfg.unit"
                                                            :selected="cfg.unit === mapItem.img_unit" x-text="cfg.unit">
                                                        </option>
                                                    </template>
                                                </select>
                                            </template>
                                            <template
                                                x-if="!mapItem.found || !mapItem.img_unit_configs || mapItem.img_unit_configs.length === 0">
                                                <span class="text-gray-500"
                                                    x-text="mapItem.img_unit || mapItem.unit || '—'"></span>
                                            </template>
                                        </td>
                                        <!-- Tỷ lệ (auto, disabled) -->
                                        <td
                                            class="px-1.5 py-1 border border-gray-200 text-center text-indigo-700 font-semibold bg-indigo-50">
                                            <span x-text="mapItem.found ? (mapItem.img_unit_ratio ?? 1) : '—'"></span>
                                        </td>
                                        <!-- ĐVT cuối (đơn vị nhỏ nhất, disabled) -->
                                        <td
                                            class="px-1.5 py-1 border border-gray-200 text-center text-indigo-700 bg-indigo-50">
                                            <span
                                                x-text="mapItem.found ? (mapItem.img_base_unit || mapItem.unit || '—') : '—'"></span>
                                        </td>
                                        <!-- SL ảnh (editable, cập nhật SL thực) -->
                                        <td class="px-2 py-1 border border-gray-200 text-right">
                                            <input x-show="mapItem.found" type="number" :value="mapItem.display_qty"
                                                min="1" step="1" @change="htSoftUpdateImgQty(idx, $event.target.value)"
                                                class="w-12 text-right border border-gray-300 rounded px-1 py-0.5 text-xs focus:ring-1 focus:ring-orange-400 focus:outline-none [appearance:textfield] [&::-webkit-outer-spin-button]:appearance-none [&::-webkit-inner-spin-button]:appearance-none">
                                            <span x-show="!mapItem.found" x-text="mapItem.display_qty"></span>
                                        </td>
                                        <!-- SL thực (auto = SL ảnh × Tỷ lệ, disabled) -->
                                        <td
                                            class="px-2 py-1 border border-gray-200 text-right font-semibold text-blue-700 bg-blue-50">
                                            <span
                                                x-text="mapItem.found ? (mapItem.img_actual_qty ?? mapItem.display_qty ?? '—') : '—'"></span>
                                        </td>
                                        <!-- Đ.giá ảnh (editable, cập nhật Đ.giá cuối) -->
                                        <td class="px-2 py-1 border border-gray-200 text-right">
                                            <input x-show="mapItem.found" type="number"
                                                :value="mapItem.display_unit_price_vat" min="0" step="500"
                                                @change="htSoftUpdateImgPrice(idx, $event.target.value)"
                                                class="w-20 text-right border border-gray-300 rounded px-1 py-0.5 text-xs focus:ring-1 focus:ring-orange-400 focus:outline-none [appearance:textfield] [&::-webkit-outer-spin-button]:appearance-none [&::-webkit-inner-spin-button]:appearance-none">
                                            <span x-show="!mapItem.found"
                                                x-text="mapItem.display_unit_price_vat ? mapItem.display_unit_price_vat.toLocaleString('vi-VN') : '—'"></span>
                                        </td>
                                        <!-- Đ.giá cuối (= Đ.giá ảnh / Tỷ lệ, auto, disabled) -->
                                        <td
                                            class="px-2 py-1 border border-gray-200 text-right font-semibold text-blue-700 bg-blue-50">
                                            <span x-show="mapItem.found"
                                                x-text="mapItem.img_actual_price != null ? Number(mapItem.img_actual_price).toLocaleString('vi-VN') : '—'"></span>
                                            <span x-show="!mapItem.found">—</span>
                                        </td>
                                        <!-- Giá web (từ DB, cảnh báo nếu lệch) -->
                                        <td class="px-2 py-1 border border-gray-200 text-right whitespace-nowrap">
                                            <span x-show="mapItem.found && mapItem.db_price_after_tax != null"
                                                :class="(mapItem.img_actual_price ?? mapItem.display_unit_price_vat) !== mapItem.db_price_after_tax ? 'text-white bg-red-500 font-bold rounded px-1' : 'text-green-700'"
                                                x-text="mapItem.db_price_after_tax ? Number(mapItem.db_price_after_tax).toLocaleString('vi-VN') : ''"></span>
                                            <span
                                                x-show="mapItem.found && mapItem.db_price_after_tax != null && (mapItem.img_actual_price ?? mapItem.display_unit_price_vat) !== mapItem.db_price_after_tax"
                                                class="text-[10px] text-red-600 font-bold ml-0.5">⚠️</span>
                                            <span x-show="!mapItem.found || mapItem.db_price_after_tax == null"
                                                class="text-gray-400">—</span>
                                        </td>
                                        <!-- CK% (editable nếu found) -->
                                        <td class="px-2 py-1 border border-gray-200 text-right">
                                            <input x-show="mapItem.found" type="number"
                                                :value="mapItem.db_discount_percent || 0" min="0" max="100" step="0.1"
                                                @change="htSoftUpdateRowDiscount(idx, $event.target.value)"
                                                class="w-14 text-right border border-gray-300 rounded px-1 py-0.5 text-xs focus:ring-1 focus:ring-orange-400 focus:outline-none [appearance:textfield] [&::-webkit-outer-spin-button]:appearance-none [&::-webkit-inner-spin-button]:appearance-none">
                                            <span x-show="!mapItem.found"
                                                x-text="mapItem.db_discount_percent ? mapItem.db_discount_percent + '%' : '0%'"></span>
                                        </td>
                                        <!-- Trạng thái -->
                                        <td class="px-2 py-1 border border-gray-200 text-center">
                                            <template x-if="mapItem.ambiguous">
                                                <span
                                                    class="inline-block px-1.5 py-0.5 bg-amber-100 text-amber-800 rounded text-[10px] font-medium">❗
                                                    Ambiguous - Chọn thủ công</span>
                                            </template>
                                            <template x-if="mapItem.found && mapItem.is_tracking">
                                                <span
                                                    class="inline-block px-1.5 py-0.5 bg-blue-100 text-blue-700 rounded text-[10px] font-medium">📦
                                                    Theo dõi (scan <span x-text="mapItem.display_qty"></span>
                                                    lot)</span>
                                            </template>
                                            <template x-if="mapItem.found && !mapItem.is_tracking">
                                                <span
                                                    class="inline-block px-1.5 py-0.5 bg-green-100 text-green-700 rounded text-[10px] font-medium">✓
                                                    OK</span>
                                            </template>
                                            <template x-if="!mapItem.found && !mapItem.ambiguous">
                                                <span
                                                    class="inline-block px-1.5 py-0.5 bg-red-100 text-red-700 rounded text-[10px] font-medium">⚠
                                                    Không tìm thấy</span>
                                            </template>
                                            <template x-if="mapItem.found && mapItem.is_fuzzy_warning">
                                                <div class="mt-0.5 text-[10px] text-amber-700 font-medium">
                                                    Fuzzy match: <span
                                                        x-text="Math.round((mapItem.confidence || 0) * 100)"></span>%
                                                </div>
                                            </template>
                                            <template
                                                x-if="mapItem.ambiguous && mapItem.candidates && mapItem.candidates.length">
                                                <div class="mt-1 space-y-1 text-left">
                                                    <template x-for="(cand, cidx) in mapItem.candidates" :key="cidx">
                                                        <button @click="applyHtSoftSuggestion(idx, cidx)"
                                                            class="block w-full rounded border border-amber-300 bg-white px-2 py-1 text-[10px] text-amber-800 hover:bg-amber-100 transition-colors">
                                                            <span class="font-semibold" x-text="cand.mapped_sku"></span>
                                                            <span class="mx-1">-</span>
                                                            <span x-text="cand.product_name"></span>
                                                            <span class="ml-1 text-amber-600"
                                                                x-text="'(' + Math.round((cand.confidence || 0) * 100) + '%)'"></span>
                                                        </button>
                                                    </template>
                                                </div>
                                            </template>
                                            <template x-if="mapItem.manual_choice">
                                                <button @click="reselectHtSoftSuggestion(idx)"
                                                    class="mt-1 inline-flex items-center gap-1 rounded border border-orange-300 bg-orange-100 px-2 py-1 text-[10px] font-semibold text-orange-800 hover:bg-orange-200 transition-colors">
                                                    ↺ Chọn lại
                                                </button>
                                            </template>
                                            <template x-if="mapItem.note">
                                                <div class="mt-0.5 text-[10px] text-amber-700 italic"
                                                    x-text="mapItem.note"></div>
                                            </template>
                                        </td>
                                    </tr>
                                </template>
                                <tr class="bg-cyan-50 font-semibold text-cyan-800">
                                    <td class="px-1.5 py-1.5 border border-cyan-200"></td>
                                    <td class="px-1.5 py-1.5 border border-cyan-200"></td>
                                    <td class="px-2 py-1.5 border border-cyan-200" colspan="3">Tổng các dòng đã chọn
                                    </td>
                                    <td class="px-2 py-1.5 border border-cyan-200 bg-indigo-50"></td>
                                    <td class="px-2 py-1.5 border border-cyan-200 bg-indigo-50"></td>
                                    <td class="px-2 py-1.5 border border-cyan-200 bg-indigo-50"></td>
                                    <td class="px-2 py-1.5 border border-cyan-200 text-right"
                                        x-text="(htSoftMapResult || []).filter(r => r.selected && r.found).reduce((sum, r) => sum + (parseFloat(r.display_qty) || 0), 0)">
                                    </td>
                                    <td class="px-2 py-1.5 border border-cyan-200 text-right bg-blue-50 text-blue-800"
                                        x-text="(htSoftMapResult || []).filter(r => r.selected && r.found).reduce((sum, r) => sum + (parseFloat(r.img_actual_qty ?? r.display_qty) || 0), 0)">
                                    </td>
                                    <td class="px-2 py-1.5 border border-cyan-200"></td>
                                    <td class="px-2 py-1.5 border border-cyan-200 text-right bg-blue-50 text-blue-800"
                                        x-text="Number((htSoftMapResult || []).filter(r => r.selected && r.found).reduce((sum, r) => sum + ((parseFloat(r.img_actual_price ?? r.display_unit_price_vat) || 0) * (parseFloat(r.img_actual_qty ?? r.display_qty) || 0)), 0)).toLocaleString('vi-VN')">
                                    </td>
                                    <td class="px-2 py-1.5 border border-cyan-200 text-right"
                                        x-text="Number((htSoftMapResult || []).filter(r => r.selected && r.found).reduce((sum, r) => sum + ((parseFloat(r.db_price_after_tax) || 0) * (parseFloat(r.img_actual_qty ?? r.display_qty) || 0)), 0)).toLocaleString('vi-VN')">
                                    </td>
                                    <td class="px-2 py-1.5 border border-cyan-200"></td>
                                    <td class="px-2 py-1.5 border border-cyan-200"></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Footer -->
            <div class="p-3 border-t border-gray-200 flex gap-3 justify-end">
                <span class="px-3 py-2 text-xs text-gray-500 bg-gray-100 rounded-xl">Để tắt modal, bấm nút X góc trên và
                    xác nhận.</span>
                <!-- Phân tích ảnh -->
                <button
                    x-show="htSoftScanMode !== 'excel' && (htSoftImagePreviews || []).length > 0 && !htSoftMappingDone && !htSoftShowCaptureConfirm"
                    @click="processHtSoftImage()" :disabled="htSoftIsProcessing"
                    :class="htSoftIsProcessing ? 'bg-gray-300 cursor-not-allowed' : 'bg-cyan-500 hover:bg-cyan-600'"
                    class="px-4 py-2 text-sm font-bold text-white rounded-xl transition-colors">
                    <span x-show="!htSoftIsProcessing" class="">🔍 Phân tích với AI</span>
                    <span x-show="htSoftIsProcessing">⏳ Đang xử lý...</span>
                </button>
                <button x-show="htSoftScanMode === 'excel' && !!htSoftExcelSalesFile" @click="processHtSoftExcelFiles()"
                    :disabled="htSoftIsProcessing"
                    :class="htSoftIsProcessing ? 'bg-gray-300 cursor-not-allowed' : 'bg-cyan-500 hover:bg-cyan-600'"
                    class="px-4 py-2 text-sm font-bold text-white rounded-xl transition-colors">
                    <span x-show="!htSoftIsProcessing">📊 Đọc file Excel</span>
                    <span x-show="htSoftIsProcessing">⏳ Đang đọc...</span>
                </button>
                <!-- Fill vào giỏ hàng: khi giỏ trống -->
                <button
                    x-show="htSoftScanMode !== 'excel' && htSoftMappingDone && htSoftMapResult.filter(r => r.selected).length > 0 && getCurrentTab().cart.length === 0"
                    @click="fillHtSoftItemsToCart(false)"
                    class="px-4 py-2 text-sm font-bold text-white bg-green-600 hover:bg-green-700 rounded-xl transition-colors">
                    ✅ Fill <span x-text="htSoftMapResult.filter(r => r.selected).length"></span> sản phẩm vào giỏ
                </button>
                <!-- Fill vào giỏ hàng: khi giỏ đã có hàng (nhiều ảnh) -->
                <template
                    x-if="htSoftScanMode !== 'excel' && htSoftMappingDone && htSoftMapResult.filter(r => r.selected).length > 0 && getCurrentTab().cart.length > 0">
                    <div class="flex gap-2">
                        <button @click="fillHtSoftItemsToCart(true)"
                            class="px-4 py-2 text-sm font-bold text-white bg-green-600 hover:bg-green-700 rounded-xl transition-colors"
                            title="Thêm tiếp vào hóa đơn đang mở (chụp nhiều ảnh)">
                            ➕ Thêm <span x-text="htSoftMapResult.filter(r => r.selected).length"></span> SP vào giỏ
                        </button>
                        <button @click="fillHtSoftItemsToCart(false)"
                            class="px-4 py-2 text-sm font-bold text-white bg-blue-600 hover:bg-blue-700 rounded-xl transition-colors"
                            title="Xóa giỏ hiện tại và import lại từ đầu">
                            🔄 Import lại
                        </button>
                    </div>
                </template>
                <button
                    x-show="htSoftScanMode === 'excel' && htSoftMappingDone && htSoftMapResult.filter(r => r.selected).length > 0 && htSoftExcelSelectedBillKey"
                    @click="fillHtSoftExcelBillToTab('', false)"
                    class="px-4 py-2 text-sm font-bold text-white bg-green-600 hover:bg-green-700 rounded-xl transition-colors">
                    ✅ Fill bill <span x-text="htSoftInvoiceNo || htSoftExcelSelectedBillKey"></span>
                </button>
            </div>
        </div>
    </div>
    <!-- [END HTSoft Import Modal] -->

    <!-- HTML5 Live Barcode Scanner Modal -->
    <div class="modal fade" id="barcodeCaptureModal" tabindex="-1" aria-labelledby="barcodeCaptureModalLabel"
        aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content">
                <div class="modal-header bg-cyan-500 text-white py-2">
                    <h5 class="modal-title d-flex align-items-center" id="barcodeCaptureModalLabel">
                        <svg xmlns="http://www.w3.org/2000/svg" class="me-2" style="width: 24px; height: 24px;"
                            fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm12 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z" />
                        </svg>
                        Quét Barcode
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"
                        id="closeBarcodeModalBtn"></button>
                </div>
                <div class="modal-body p-0">
                    <!-- Scanner Container - Optimized for horizontal barcode scanning -->
                    <div id="barcode-scanner-container" style="position: relative; width: 100%; background: #000;">
                        <!-- Video element will be inserted here by html5-qrcode -->
                        <div id="barcode-reader" style="width: 100%;"></div>

                        <!-- Scanning overlay with horizontal guide for barcode -->
                        <div id="barcode-scan-overlay"
                            style="position: absolute; top: 0; left: 0; right: 0; bottom: 0; pointer-events: none; display: none;">
                            <!-- Horizontal scanning guide line - optimized for Code 128 barcode -->
                            <div
                                style="position: absolute; top: 50%; left: 10%; right: 10%; height: 60px; transform: translateY(-50%); 
                                        border: 3px solid #00ff00; border-radius: 4px; box-shadow: 0 0 0 9999px rgba(0,0,0,0.5);">
                                <!-- Animated scan line -->
                                <div
                                    style="position: absolute; top: 0; left: 0; right: 0; height: 2px; background: linear-gradient(90deg, transparent, #00ff00, transparent); animation: scanLine 1.5s ease-in-out infinite;">
                                </div>
                            </div>
                            <!-- Corner indicators -->
                            <div
                                style="position: absolute; top: calc(50% - 30px); left: 10%; width: 20px; height: 20px; border-left: 4px solid #00ff00; border-top: 4px solid #00ff00;">
                            </div>
                            <div
                                style="position: absolute; top: calc(50% - 30px); right: 10%; width: 20px; height: 20px; border-right: 4px solid #00ff00; border-top: 4px solid #00ff00;">
                            </div>
                            <div
                                style="position: absolute; bottom: calc(50% - 30px); left: 10%; width: 20px; height: 20px; border-left: 4px solid #00ff00; border-bottom: 4px solid #00ff00;">
                            </div>
                            <div
                                style="position: absolute; bottom: calc(50% - 30px); right: 10%; width: 20px; height: 20px; border-right: 4px solid #00ff00; border-bottom: 4px solid #00ff00;">
                            </div>
                        </div>
                    </div>

                    <!-- Status Messages -->
                    <div id="barcode-status" class="p-3 text-center">
                        <div id="barcode-initializing" class="text-muted">
                            <div class="spinner-border spinner-border-sm me-2" role="status"></div>
                            Đang khởi động camera...
                        </div>
                        <div id="barcode-ready" class="text-success" style="display: none;">
                            <svg xmlns="http://www.w3.org/2000/svg" class="me-2"
                                style="width: 20px; height: 20px; display: inline-block;" fill="none"
                                viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                            </svg>
                            Đưa barcode vào khung hình ngang để quét tự động
                        </div>
                        <div id="barcode-error" class="text-danger" style="display: none;">
                            <svg xmlns="http://www.w3.org/2000/svg" class="me-2"
                                style="width: 20px; height: 20px; display: inline-block;" fill="none"
                                viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                            </svg>
                            <span id="barcode-error-msg">Không thỒ truy cập camera. Vui lòng cấp quyền.</span>
                        </div>
                    </div>

                    <!-- Result Display -->
                    <div id="barcode-result-display" class="p-3 bg-success bg-opacity-10 border-top"
                        style="display: none;">
                        <div class="d-flex align-items-center justify-content-between">
                            <div>
                                <small class="text-muted">Mã đã quét:</small>
                                <p class="mb-0 fw-bold text-success fs-5" id="decoded-barcode-text"></p>
                            </div>
                            <div>
                                <button type="button" class="btn btn-outline-secondary btn-sm me-2"
                                    id="rescan-barcode-btn">
                                    <svg xmlns="http://www.w3.org/2000/svg" style="width: 16px; height: 16px;"
                                        class="me-1" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                                    </svg>
                                    Quét lại
                                </button>
                                <button type="button" class="btn btn-success btn-sm" id="use-decoded-barcode">
                                    <svg xmlns="http://www.w3.org/2000/svg" style="width: 16px; height: 16px;"
                                        class="me-1" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M5 13l4 4L19 7" />
                                    </svg>
                                    Sử dụng
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                        <svg xmlns="http://www.w3.org/2000/svg" style="width: 16px; height: 16px;" class="me-1"
                            fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M6 18L18 6M6 6l12 12" />
                        </svg>
                        Đóng
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- ZXing Library (Industry Standard for JS Scanning) -->
    <script src="https://unpkg.com/@zxing/library@0.21.3"></script>
    <!-- ZXing-C++ WebAssembly reader: used only by the iOS scanner path -->
    <script src="https://cdn.jsdelivr.net/npm/zxing-wasm@3.0.2/dist/iife/reader/index.js"></script>
    <!-- TGS Custom Barcode Scanner -->
    <script
        src="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/js/tgs-barcode-scanner.js'); ?>?ver=<?php echo $pos_js_ver; ?>">
    </script>

    <!-- Barcode Scanner Integration Script -->
    <script>
    (function() {
        let scanner = null;

        // Initialize scanner when modal opens
        document.addEventListener('DOMContentLoaded', function() {
            const modal = document.getElementById('barcodeCaptureModal');
            if (!modal) return;

            modal.addEventListener('shown.bs.modal', async function() {
                await startScanner();
            });

            modal.addEventListener('hidden.bs.modal', function() {
                stopScanner();
            });
        });

        // Start Scanner with new TGSBarcodeScanner
        async function startScanner() {
            const readerElement = document.getElementById('barcode-reader');
            if (!readerElement) return;

            showStatus('initializing');

            try {
                scanner = new window.TGSBarcodeScanner({
                    containerId: 'barcode-reader',
                    scanInterval: 80, // Fast scanning for iOS
                    onSuccess: onScanSuccess,
                    onError: (msg) => showStatus('error', msg),
                    onStatusChange: (status, msg) => {
                        if (status === 'scanning') showStatus('ready');
                        else if (status === 'error') showStatus('error', msg);
                        else if (status === 'starting' || status === 'initializing') showStatus(
                            'initializing', msg);
                    }
                });

                await scanner.start();

            } catch (err) {
                showStatus('error', err.message || 'Không thể khởi động camera');
            }
        }

        // Stop Scanner
        function stopScanner() {
            if (scanner) {
                scanner.stop();
                scanner = null;
            }

            // Hide overlay
            const overlay = document.getElementById('barcode-scan-overlay');
            if (overlay) overlay.style.display = 'none';

            // Reset UI
            hideResult();
            showStatus('initializing');
        }

        // On successful scan - AUTO SUBMIT
        function onScanSuccess(result) {
            // Handle both object (new scanner) and direct text (legacy)
            const decodedText = (typeof result === 'object' && result.text) ? result.text : result;
            const format = (typeof result === 'object' && result.format) ? result.format : 'UNKNOWN';

            console.log("Barcode scanned:", decodedText, format);
            // Close modal
            const modal = bootstrap.Modal.getInstance(document.getElementById('barcodeCaptureModal'));
            if (modal) modal.hide();

            /*
             * MÀN "KIỂM HÀNG" (điện thoại) mượn máy quét này để XEM TỒN một mã —
             * KHÔNG được rơi vào luồng bán (không gõ vào ô tìm hàng, không thêm
             * giỏ). Cờ mscScanMode do pos-mobile-stock-check.js bật lúc mở máy quét.
             */
            try {
                const appRoot = document.querySelector('[x-data="initPosApp()"]');
                const appData = appRoot && typeof Alpine !== 'undefined'
                    ? (typeof Alpine.$data === 'function' ? Alpine.$data(appRoot) : appRoot.__x?.$data)
                    : null;
                if (appData && appData.mscScanMode && typeof appData.mscOnScan === 'function') {
                    setTimeout(() => appData.mscOnScan(decodedText), 150);
                    return;
                }
            } catch (e) {}

            // Gửi mã vào đúng ô đang HIỂN THỊ. Layout desktop/mobile có thể cùng
            // tồn tại trong DOM; querySelector đơn thuần dễ chọn nhầm ô đang ẩn.
            setTimeout(() => {
                const searchInput = Array.from(document.querySelectorAll(
                    '#barcode-search-input, input[x-model="keyword"], .search-input'
                )).find((input) => input && input.offsetParent !== null);

                if (searchInput) {
                    searchInput.value = decodedText;
                    searchInput.focus({ preventScroll: true });
                }

                // Chỉ chạy MỘT luồng xử lý. Bản cũ vừa phát input+Enter, vừa gọi
                // Alpine trực tiếp nên cùng một mã có thể bị tìm/thêm hai lần.
                let handled = false;
                if (typeof Alpine !== 'undefined') {
                    const alpineRoot = (searchInput && searchInput.closest('[x-data]')) ||
                        document.querySelector('[x-data="initPosApp()"]');
                    if (alpineRoot) {
                        // Repo đang dùng Alpine 2 (__x.$data); giữ nhánh $data
                        // để tương thích nếu sau này nâng lên Alpine 3.
                        const data = typeof Alpine.$data === 'function'
                            ? Alpine.$data(alpineRoot)
                            : alpineRoot.__x?.$data;
                        if (data && typeof data.handleScannedBarcode === 'function') {
                            handled = true;
                            data.handleScannedBarcode(decodedText);
                        }
                    }
                }

                // Fallback cho trang không có Alpine proxy: vẫn đẩy qua chính
                // các handler của ô nhập, không để mã quét bị mất.
                if (!handled && searchInput) {
                    searchInput.dispatchEvent(new Event('input', { bubbles: true }));
                    searchInput.dispatchEvent(new KeyboardEvent('keydown', {
                        key: 'Enter', keyCode: 13, bubbles: true
                    }));
                }
            }, 150);
        }

        // Show status message
        function showStatus(status, message) {
            const initEl = document.getElementById('barcode-initializing');
            const readyEl = document.getElementById('barcode-ready');
            const errorEl = document.getElementById('barcode-error');
            const errorMsgEl = document.getElementById('barcode-error-msg');

            if (initEl) {
                initEl.style.display = status === 'initializing' ? 'block' : 'none';
                if (status === 'initializing' && message) {
                    // Update text but keep spinner
                    initEl.innerHTML = '<div class="spinner-border spinner-border-sm me-2" role="status"></div> ' +
                        message;
                } else if (status === 'initializing' && !message) {
                    // Default message
                    initEl.innerHTML =
                        '<div class="spinner-border spinner-border-sm me-2" role="status"></div> Đang khởi động camera...';
                }
            }

            if (readyEl) readyEl.style.display = status === 'ready' ? 'block' : 'none';
            if (errorEl) {
                errorEl.style.display = status === 'error' ? 'block' : 'none';
                if (errorMsgEl && message) errorMsgEl.textContent = message;
            }
        }

        // Show scan result
        function showResult(barcode) {
            const resultEl = document.getElementById('barcode-result-display');
            const textEl = document.getElementById('decoded-barcode-text');

            if (textEl) textEl.textContent = barcode;
            if (resultEl) resultEl.style.display = 'block';
        }

        // Hide result
        function hideResult() {
            const resultEl = document.getElementById('barcode-result-display');
            if (resultEl) resultEl.style.display = 'none';
        }
    })();
    </script>

    <style>
    /* Barcode Scanner Styles */
    #barcode-reader {
        width: 100%;
        min-height: 250px;
        background: #000;
    }

    #barcode-reader video {
        width: 100% !important;
        height: auto !important;
        object-fit: cover;
    }

    /* Scan line animation */
    @keyframes scanLine {

        0%,
        100% {
            transform: translateY(0);
            opacity: 1;
        }

        50% {
            transform: translateY(56px);
            opacity: 0.5;
        }
    }

    /* Hide html5-qrcode default UI elements we don't need */
    #barcode-reader__scan_region {
        background: transparent !important;
    }

    #barcode-reader__dashboard_section_swaplink,
    #barcode-reader__dashboard_section_csr span:first-child {
        display: none !important;
    }

    #barcode-reader__dashboard {
        padding: 8px !important;
        background: #f8f9fa !important;
    }

    #barcode-reader button {
        background: var(--pos-accent) !important;
        color: white !important;
        border: none !important;
        border-radius: 4px !important;
        padding: 6px 12px !important;
        font-size: 14px !important;
    }

    #barcode-reader select {
        border-radius: 4px !important;
        padding: 6px !important;
        border: 1px solid #ddd !important;
    }

    /* Mobile optimizations */
    @media (max-width: 576px) {
        #barcodeCaptureModal .modal-dialog {
            margin: 0.5rem;
            max-width: calc(100% - 1rem);
        }

        #barcode-reader {
            min-height: 200px;
        }
    }
    </style>

    <!-- Toast Container (Bootstrap) -->
    <div class="toast-container position-fixed top-0 end-0 p-3" style="z-index: 1100;">
        <!-- Success Toast -->
        <div id="successToast" class="toast align-items-center text-bg-success border-0" role="alert"
            aria-live="assertive" aria-atomic="true">
            <div class="d-flex">
                <div class="toast-body">
                    <svg xmlns="http://www.w3.org/2000/svg" style="width: 20px; height: 20px;"
                        class="d-inline-block me-2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                    </svg>
                    <span id="successToastMessage">Thành công!</span>
                </div>
                <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"
                    aria-label="Close"></button>
            </div>
        </div>

        <!-- Error Toast -->
        <div id="errorToast" class="toast align-items-center text-bg-danger border-0" role="alert" aria-live="assertive"
            aria-atomic="true">
            <div class="d-flex">
                <div class="toast-body">
                    <svg xmlns="http://www.w3.org/2000/svg" style="width: 20px; height: 20px;"
                        class="d-inline-block me-2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M6 18L18 6M6 6l12 12" />
                    </svg>
                    <span id="errorToastMessage">Có lỗi xảy ra!</span>
                </div>
                <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"
                    aria-label="Close"></button>
            </div>
        </div>

        <!-- Info Toast -->
        <div id="infoToast" class="toast align-items-center text-bg-info border-0" role="alert" aria-live="assertive"
            aria-atomic="true">
            <div class="d-flex">
                <div class="toast-body">
                    <svg xmlns="http://www.w3.org/2000/svg" style="width: 20px; height: 20px;"
                        class="d-inline-block me-2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                    <span id="infoToastMessage">Thông báo</span>
                </div>
                <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"
                    aria-label="Close"></button>
            </div>
        </div>

        <!-- Warning Toast -->
        <div id="warningToast" class="toast align-items-center text-bg-warning border-0" role="alert"
            aria-live="assertive" aria-atomic="true">
            <div class="d-flex">
                <div class="toast-body">
                    <svg xmlns="http://www.w3.org/2000/svg" style="width: 20px; height: 20px;"
                        class="d-inline-block me-2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                    </svg>
                    <span id="warningToastMessage">Cảnh báo!</span>
                </div>
                <button type="button" class="btn-close me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>
            </div>
        </div>
    </div>

    <!-- Confirm Modal -->
    <div x-show="showConfirmModal" class="fixed inset-0 pos-modal-layer flex items-center justify-center p-4" x-cloak>
        <div class="fixed inset-0 bg-black bg-opacity-50"></div>
        <div class="relative bg-white rounded-2xl w-full max-w-lg p-6 text-center">
            <div class="w-16 h-16 mx-auto mb-4 bg-cyan-100 rounded-full flex items-center justify-center">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-8 w-8 text-cyan-500" fill="none" viewBox="0 0 24 24"
                    stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z" />
                </svg>
            </div>
            <h3 class="text-lg font-bold text-gray-800 mb-2" x-text="confirmModalTitle">Xác nhận</h3>
            <p class="text-sm text-gray-500 mb-6" x-text="confirmModalMessage">Bạn có chắc chắn muốn thực hiện hành
                động
                này?</p>
            <!-- Chế độ thông báo tự tải lại (vd: sau khi lưu Cài đặt): không có
                 nút nào, chỉ đợi vài giây để đọc rồi tự reload (xem handleSettingsSaved). -->
            <div x-show="confirmModalNoButtons" x-cloak
                class="flex items-center justify-center gap-2 mb-2 text-sm text-gray-500">
                <div class="spinner"></div>
                <span>Đang tải lại trang...</span>
            </div>
            <div class="flex gap-3" x-show="!confirmModalNoButtons">
                <button x-on:click="cancelConfirm()"
                    class="flex-1 py-3 h-12 border border-gray-300 rounded-xl text-sm font-medium text-gray-700 hover:bg-gray-100">Hủy
                    (Esc)</button>
                <button x-on:click="confirmAction()" x-ref="confirmModalButton"
                    class="flex-1 py-3 h-12 bg-cyan-500 rounded-xl text-sm font-medium text-white hover:bg-cyan-600 focus:outline-none focus:ring-4 focus:ring-cyan-200">Xác
                    nhận (Enter)</button>
            </div>
        </div>
    </div>

    <!-- Session Expired Modal -->
    <div x-show="showSessionExpiredModal"
        class="fixed inset-0 pos-modal-layer--raised flex items-center justify-center p-2 sm:p-3" x-cloak>
        <div class="fixed inset-0 pos-session-expired-backdrop"></div>
        <div
            class="relative w-full max-w-md overflow-hidden pos-session-expired-card bg-white shadow-2xl ring-1 ring-slate-300/70">
            <div
                class="bg-gradient-to-r from-amber-50 via-white to-red-50 px-4 pt-5 pb-4 text-center border-b border-slate-100 sm:px-5 sm:pt-6 sm:pb-4">
                <div
                    class="mx-auto mb-3 flex h-14 w-14 items-center justify-center rounded-full bg-amber-100 shadow-sm">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-8 w-8 text-amber-600" fill="none"
                        viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M12 9v2m0 4h.01m-7.938 4h15.876c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L2.33 16c-.77 1.333.192 3 1.732 3z" />
                    </svg>
                </div>
                <h3 class="text-xl font-bold tracking-tight text-slate-900" x-text="sessionExpiredTitle">Phiên đăng nhập
                    đã hết hạn</h3>
                <p class="mt-2 text-sm leading-6 text-slate-500" x-text="sessionExpiredMessage">
                    Phiên đăng nhập POS đã hết hạn. Vui lòng đăng nhập lại để tiếp tục bán hàng.
                </p>
            </div>
            <div class="px-4 py-4 sm:px-5 sm:py-4">
                <button x-on:click="redirectToLogin()"
                    class="flex h-12 w-full items-center justify-center rounded-2xl bg-cyan-500 px-4 text-sm font-semibold text-white transition hover:bg-cyan-600 focus:outline-none focus:ring-2 focus:ring-cyan-300">
                    Đăng nhập lại
                </button>
            </div>
        </div>
    </div>

    <!-- Rewards Modal -->
    <div x-show="showRewardsModal" class="fixed inset-0 pos-modal-layer--raised flex items-center justify-center p-4"
        x-cloak>
        <div class="fixed inset-0 bg-black bg-opacity-50" x-on:click="showRewardsModal = false"></div>
        <div class="relative bg-white rounded-2xl w-full max-w-2xl max-h-[85vh] overflow-hidden flex flex-col">
            <!-- Modal Header -->
            <div
                class="sticky top-0 bg-yellow-50 border-b border-yellow-200 px-6 py-4 flex items-center justify-between">
                <div>
                    <h2 class="text-lg font-bold text-yellow-800 mb-1">* Đổi điểm lấy quà</h2>
                    <p class="text-sm text-yellow-700 mb-0">
                        Khách hàng: <span class="font-bold"
                            x-text="selectedCustomer ? (selectedCustomer.name || selectedCustomer.local_ledger_person_name || '') : ''"></span>
                        | Điểm khả dụng: <span class="font-bold text-yellow-900"
                            x-text="formatNumber(getRemainingPoints())"></span>
                    </p>
                </div>
                <button x-on:click="showRewardsModal = false"
                    class="text-yellow-600 hover:text-yellow-800 transition-colors">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24"
                        stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <!-- Modal Content -->
            <div class="flex-grow overflow-y-auto p-4 bg-gray-50">
                <!-- Loading State -->
                <div x-show="loadingRewards" class="py-10 text-center text-gray-500">
                    <div class="spinner-border w-8 h-8 text-yellow-500 mb-2" role="status"></div>
                    <p>Đang tải danh sách quà...</p>
                </div>

                <!-- Empty State -->
                <div x-show="!loadingRewards && availableRewards.length === 0" class="py-10 text-center text-gray-500">
                    <p class="text-4xl mb-2">!</p>
                    <p>Không có quà tặng khả dụng hoặc khách hàng chưa đủ điểm.</p>
                </div>

                <!-- Rewards Grid -->
                <div x-show="!loadingRewards && availableRewards.length > 0"
                    class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <template x-for="reward in availableRewards" :key="reward.index">
                        <div class="bg-white rounded-xl border p-3 flex flex-col relative transition-all" :class="{
                                 'border-yellow-400 shadow-md ring-1 ring-yellow-400': isRewardSelected(reward),
                                 'border-gray-200 hover:border-yellow-300': !isRewardSelected(reward),
                                 'opacity-60 grayscale cursor-not-allowed': !reward.can_redeem && !isRewardSelected(reward)
                             }">

                            <!-- Tracking Badge -->
                            <span x-show="reward.is_tracking"
                                class="absolute top-2 right-2 px-1.5 py-0.5 bg-blue-100 text-blue-700 text-[10px] font-bold rounded uppercase tracking-wider">
                                TRACKING
                            </span>

                            <div class="flex items-start gap-3 mb-2">
                                <div
                                    class="w-12 h-12 rounded-lg bg-yellow-100 flex items-center justify-center flex-shrink-0 text-2xl">
                                    *
                                </div>
                                <div>
                                    <h4 class="font-bold text-gray-800 text-sm line-clamp-2"
                                        x-text="reward.product_name || 'Quà tặng'"></h4>
                                    <p class="text-xs text-gray-500 mt-1">Số lượng: <span class="font-medium"
                                            x-text="reward.quantity"></span></p>
                                </div>
                            </div>

                            <div class="mt-auto flex items-center justify-between pt-2 border-t border-gray-100">
                                <span class="font-bold text-yellow-600 text-sm">
                                    <span x-text="formatNumber(reward.points)"></span> điểm
                                </span>

                                <button x-show="!isRewardSelected(reward)" @click="toggleReward(reward)"
                                    :disabled="!reward.can_redeem"
                                    class="px-3 py-1.5 rounded-lg text-xs font-bold transition-all"
                                    :class="reward.can_redeem ? 'bg-yellow-500 text-white hover:bg-yellow-600 shadow-sm' : 'bg-gray-200 text-gray-400 cursor-not-allowed'">
                                    <span x-text="reward.can_redeem ? 'Đổi ngay' : 'Thiếu điểm'"></span>
                                </button>

                                <button x-show="isRewardSelected(reward)" @click="toggleReward(reward)"
                                    class="px-3 py-1.5 bg-red-100 text-red-600 rounded-lg text-xs font-bold hover:bg-red-200 transition-all">
                                    Hủy đổi
                                </button>
                            </div>
                        </div>
                    </template>
                </div>
            </div>

            <!-- Modal Footer -->
            <div class="p-4 bg-white border-t border-gray-200 flex justify-end gap-3 sticky bottom-0">
                <div class="mr-auto flex items-center gap-2 text-sm">
                    <span class="text-gray-500">Đã chọn:</span>
                    <span class="font-bold text-gray-800" x-text="selectedRewards.length"></span>
                    <span class="text-gray-300">|</span>
                    <span class="text-gray-500">Tổng điểm trừ:</span>
                    <span class="font-bold text-red-600"
                        x-text="formatNumber(selectedRewards.reduce((sum, r) => sum + r.points, 0))"></span>
                </div>
                <button x-on:click="showRewardsModal = false"
                    class="px-4 py-2 border border-gray-300 rounded-xl text-sm font-medium text-gray-700 hover:bg-gray-50 transition-colors">
                    Đóng
                </button>
            </div>
        </div>
    </div>

    <!-- Lot Selection Modal -->
    <div x-show="showLotSelectionModal" class="fixed inset-0 z-50 flex items-center justify-center p-4" x-cloak>
        <div class="fixed inset-0 bg-black bg-opacity-50" x-on:click="showLotSelectionModal = false"></div>
        <div class="relative bg-white rounded-2xl w-full max-h-[90vh] overflow-hidden flex flex-col">
            <div class="sticky top-0 bg-white border-b px-6 py-4 flex items-center justify-between">
                <h2 class="text-lg font-bold text-gray-800 mb-0">Chọn sản phẩm</h2>
                <button x-on:click="showLotSelectionModal = false"
                    class="lot-modal-close text-gray-400 hover:text-gray-600">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24"
                        stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <div x-show="selectedProductForLot" class="px-6 py-4 bg-gray-50 border-b">
                <div class="flex flex-row-reverse items-start gap-4">
                    <img :src="selectedProductForLot?.image || '<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/images/default.png'); ?>'"
                        class="w-16 h-16 rounded-lg object-cover bg-white flex-shrink-0 border border-gray-200 product-image"
                        onerror="this.onerror=null;this.src='<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/images/default.png'); ?>'" />
                    <div class="flex-grow">
                        <p class="font-medium text-gray-800 mb-1 lot-modal-product-name"
                            x-text="selectedProductForLot?.name"></p>
                        <div class="flex items-center flex-wrap gap-x-2 gap-y-1">
                            <p class="text-sm text-gray-500 mb-0" x-show="selectedProductForLot?.sku">
                                SKU: <span class="font-bold" x-text="selectedProductForLot?.sku"></span>
                            </p>
                            <span class="text-m text-gray-400 mb-0" x-show="selectedProductForLot?.sku">||</span>
                            <p class="text-sm text-gray-500 mb-0">Hiện có: <span
                                    x-text="selectedProductForLot?.stock_qty || 0" class="font-bold"></span> đơn vị</p>
                        </div>
                    </div>
                </div>
            </div>

            <div class="px-6 pt-3">
                <input type="text" x-model="lotSearch" placeholder="Tìm mã hoặc mã lô"
                    class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:border-cyan-500">
            </div>

            <div class="flex-1 overflow-y-auto p-6">
                <div x-show="availableLots.length === 0" class="text-center text-gray-400 py-8">
                    <p>Không có mã nào khả dụng</p>
                </div>

                <!-- Danh sách mã - có scroll riêng, hiển thị gọn gàng -->
                <div x-show="availableLots.length > 0"
                    class="md:grid md:grid-cols-2 gap-2 md:space-y-0 space-y-2 max-h-72 overflow-y-auto">
                    <template x-for="lot in filteredLots()" :key="lot.lot_id">
                        <div class="border border-gray-200 rounded-lg p-3 hover:bg-cyan-50 transition-colors" :class="[
                                (selectedLots.includes(lot.barcode) || isLotInCart(lot.barcode)) ? 'bg-cyan-100 border-cyan-400' : '',
                                getTabIndexForLot(lot.barcode) > 0 ? 'opacity-60 cursor-not-allowed' : 'cursor-pointer'
                            ]" x-on:click="getTabIndexForLot(lot.barcode) > 0 ? null : toggleLotWithCart(lot.barcode)">
                            <div class="flex items-center justify-between">
                                <div class="flex-grow">
                                    <p class="lot-modal-barcode font-medium text-gray-800" x-text="lot.barcode"></p>
                                    <div class="flex flex-wrap gap-3 text-xs text-gray-500 mt-1">
                                        <span x-show="lot.lot_code">
                                            Lô: <span x-text="lot.lot_code"></span>
                                        </span>
                                        <span x-show="lot.mfg_date">
                                            NSX: <span x-text="lot.mfg_date"></span>
                                        </span>
                                        <span x-show="hasDisplayValue(lot.exp_date)">
                                            HSD: <span x-text="lot.exp_date"></span>
                                        </span>
                                        <span x-show="lot.days_remaining !== null && lot.days_remaining >= 0"
                                            :class="lot.days_remaining <= 7 ? 'text-orange-600' : 'text-green-600'">
                                            Thời hạn: <span x-text="lot.days_remaining"></span> ngày
                                        </span>
                                        <span x-show="lot.days_remaining !== null && lot.days_remaining < 0"
                                            class="text-red-600 font-semibold">
                                            Hết hạn: <span x-text="Math.abs(lot.days_remaining)"></span> ngày
                                        </span>
                                    </div>
                                    <!-- Note: Đang ở Hóa đơn X -->
                                    <p x-show="getTabIndexForLot(lot.barcode) > 0"
                                        class="text-xs text-orange-600 mt-1 mb-0 font-medium currently-in-tab-note">
                                        Đang ở Hóa đơn <span x-text="getTabIndexForLot(lot.barcode)"></span>
                                    </p>
                                </div>
                                <div class="flex items-center">
                                    <input type="checkbox"
                                        :checked="selectedLots.includes(lot.barcode) || isLotInCart(lot.barcode)"
                                        :disabled="getTabIndexForLot(lot.barcode) > 0"
                                        class="w-5 h-5 text-cyan-600 rounded focus:ring-cyan-500"
                                        :class="getTabIndexForLot(lot.barcode) > 0 ? 'cursor-not-allowed opacity-50' : ''" />
                                </div>
                            </div>
                        </div>
                    </template>

                </div>
            </div>

            <div class="sticky bottom-0 bg-gray-50 border-t px-6 py-4 flex items-center justify-between">
                <div>
                    <p class="text-sm text-gray-600 mb-1">Đã chọn: <span class="font-bold"
                            x-text="selectedLots.length"></span> mã</p>
                    <p class="text-xs text-gray-500 mb-0" x-show="selectedLots.length === 0">Vui lòng chọn ít nhất 1
                        mã
                    </p>
                </div>
                <div class="flex gap-3">
                    <button x-on:click="showLotSelectionModal = false"
                        class="px-6 py-4 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 hover:bg-gray-100">
                        Hủy
                    </button>
                    <button x-on:click="confirmLotSelection()" :disabled="selectedLots.length === 0"
                        :class="selectedLots.length === 0 ? 'bg-gray-300 cursor-not-allowed' : 'bg-cyan-500 hover:bg-cyan-600'"
                        class="px-6 py-4 rounded-lg text-sm font-medium text-white transition-colors">
                        Xác nhận
                    </button>
                </div>
            </div>
        </div>
    </div>

    <div x-show="isPreparingQuantityModal" class="fixed inset-0 flex items-center justify-center p-4"
        style="z-index: 60;" x-cloak>
        <div class="fixed inset-0 bg-black bg-opacity-50"></div>
        <div class="relative bg-white rounded-2xl px-6 py-5 shadow-2xl flex items-center gap-3 text-gray-700">
            <div class="spinner" aria-hidden="true"></div>
            <div class="text-sm font-medium">Đang chuẩn bị chọn số lượng...</div>
        </div>
    </div>

    <!-- Quantity Selection Modal (for Non-Tracking Products) -->
    <div x-show="showQuantityModal" class="fixed inset-0 z-50 flex items-center justify-center p-4" x-cloak>
        <div class="fixed inset-0 bg-black bg-opacity-50" x-on:click="showQuantityModal = false"></div>
        <div class="relative bg-white rounded-2xl w-full max-w-md overflow-hidden flex flex-col">
            <div class="sticky top-0 bg-white border-b px-6 py-4 flex items-center justify-between">
                <h2 class="text-lg font-bold text-gray-800 mb-0">Chọn số lượng</h2>
                <button x-on:click="showQuantityModal = false" class="text-gray-400 hover:text-gray-600">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24"
                        stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <!-- Product Info -->
            <div x-show="selectedProductForQty" class="px-6 py-4 bg-gray-50 border-b">
                <div class="flex flex-row-reverse items-start gap-4">
                    <img :src="selectedProductForQty?.image || '<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/images/default.png'); ?>'"
                        class="w-16 h-16 rounded-lg object-cover bg-white flex-shrink-0 border border-gray-200 product-image"
                        onerror="this.onerror=null;this.src='<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/images/default.png'); ?>'" />
                    <div class="flex-grow">
                        <p class="font-medium text-gray-800 mb-1 lot-modal-product-name"
                            x-text="selectedProductForQty?.name"></p>
                        <div class="flex items-center flex-wrap gap-x-2 gap-y-1">
                            <p class="text-sm text-gray-500 mb-0" x-show="selectedProductForQty?.barcode_main">
                                Barcode
                                chính: <span class="font-bold" x-text="selectedProductForQty?.barcode_main"></span>
                            </p>
                            <span class="text-m text-gray-400 mb-0"
                                x-show="selectedProductForQty?.barcode_main">||</span>
                            <p class="text-sm text-gray-500 mb-0">Hiện có: <span
                                    x-text="selectedProductForQty?.stock_qty || 0" class="font-bold"></span> đơn vị</p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Quantity Controls -->
            <div class="px-6 py-6">
                <div class="flex items-center justify-center gap-6">
                    <button
                        class="w-6 h-6 flex items-center justify-center bg-gray-200 hover:bg-gray-300 text-gray-700 rounded-xl transition-colors font-bold text-xl"
                        x-on:click="quantityToAdd > 1 && quantityToAdd--" :disabled="quantityToAdd <= 1"
                        :class="quantityToAdd <= 1 ? 'opacity-50 cursor-not-allowed' : ''">
                        -
                    </button>
                    <input type="number"
                        class="w-20 h-10 text-center font-bold text-xl text-gray-800 border-2 border-gray-300 rounded-lg focus:outline-none focus:border-cyan-500 [appearance:textfield] [&::-webkit-outer-spin-button]:appearance-none [&::-webkit-inner-spin-button]:appearance-none"
                        x-model.number="quantityToAdd" min="1" :max="getMaxQuantityToAdd()"
                        x-on:keydown.enter="confirmQuantitySelection()" />
                    <button
                        class="w-6 h-6 flex items-center justify-center bg-cyan-500 hover:bg-cyan-600 text-white rounded-xl transition-colors font-bold text-xl"
                        x-on:click="quantityToAdd < getMaxQuantityToAdd() && quantityToAdd++"
                        :disabled="quantityToAdd >= getMaxQuantityToAdd()"
                        :class="quantityToAdd >= getMaxQuantityToAdd() ? 'opacity-50 cursor-not-allowed' : ''">
                        +
                    </button>
                </div>
            </div>

            <!-- Footer Buttons -->
            <div class="sticky bottom-0 bg-gray-50 border-t px-6 py-4 flex gap-3">
                <button x-on:click="showQuantityModal = false"
                    class="flex-1 px-6 py-3 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 hover:bg-gray-100">
                    Hủy
                </button>
                <button x-on:click="confirmQuantitySelection()"
                    class="flex-1 px-6 py-3 bg-cyan-500 hover:bg-cyan-600 rounded-lg text-sm font-medium text-white transition-colors">
                    Xác nhận
                </button>
            </div>
        </div>
    </div>

    <!-- HSD Child Selection Modal -->
    <div x-show="showHsdSelectionModal" class="fixed inset-0 z-50 flex items-center justify-center p-4" x-cloak>
        <div class="fixed inset-0 bg-black bg-opacity-50" x-on:click="cancelHsdChildSelection()"></div>
        <div class="relative bg-white rounded-2xl w-full max-w-lg overflow-hidden flex flex-col"
            style="max-height: 85vh">
            <!-- Header -->
            <div class="sticky top-0 bg-white border-b px-6 py-4 flex items-center justify-between z-10">
                <h2 class="text-lg font-bold text-gray-800 mb-0 flex items-center gap-2">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 text-orange-500" fill="none"
                        viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round"
                            d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                    Chọn HSD
                </h2>
                <button x-on:click="cancelHsdChildSelection()" class="text-gray-400 hover:text-gray-600">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24"
                        stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <!-- Parent Product Info -->
            <div x-show="selectedHsdParent" class="px-6 py-3 bg-gray-50 border-b">
                <div class="flex items-center gap-3">
                    <img :src="selectedHsdParent?.image || '<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/images/default.png'); ?>'"
                        class="w-12 h-12 rounded-lg object-cover bg-white flex-shrink-0 border border-gray-200 product-image"
                        onerror="this.onerror=null;this.src='<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/images/default.png'); ?>'" />
                    <div class="flex-grow min-w-0">
                        <p class="font-medium text-gray-800 mb-0 truncate" x-text="selectedHsdParent?.name"></p>
                        <p class="text-xs text-gray-500 mb-0" x-show="selectedHsdParent?.sku">
                            SKU: <span class="font-semibold" x-text="selectedHsdParent?.sku"></span>
                        </p>
                    </div>
                </div>
            </div>

            <!-- Children List -->
            <div class="flex-1 overflow-y-auto px-4 py-3 space-y-2">
                <template x-if="hsdChildren.length === 0">
                    <p class="text-center text-gray-400 py-8">Đang tải...</p>
                </template>
                <template x-for="child in hsdChildren" :key="child.id">
                    <div class="border rounded-xl p-3 transition-colors"
                        :class="(hsdChildQuantities[child.id] || 0) > 0 ? 'border-cyan-400 bg-cyan-50' : 'border-gray-200 bg-white'">
                        <div class="flex items-center justify-between gap-3">
                            <!-- HSD Info -->
                            <div class="flex-grow min-w-0">
                                <div class="flex items-center gap-2 mb-1">
                                    <span
                                        class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-semibold"
                                        :class="child.days_remaining !== null && child.days_remaining < 30 ? 'bg-red-100 text-red-700' :
                                                child.days_remaining !== null && child.days_remaining < 90 ? 'bg-yellow-100 text-yellow-700' :
                                                'bg-green-100 text-green-700'">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="h-3 w-3" fill="none"
                                            viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                                        </svg>
                                        HSD: <span x-text="child.hsd_display || '-'"></span>
                                    </span>
                                    <span class="text-xs text-gray-500" x-show="child.days_remaining !== null">
                                        (còn <span x-text="child.days_remaining"></span> ngày)
                                    </span>
                                </div>
                                <div class="flex items-center gap-2 text-xs text-gray-500">
                                    <span x-text="child.sku"></span>
                                    <span>⬢</span>
                                    <span>Tồn: <strong x-text="child.stock_qty"></strong></span>
                                    <span>⬢</span>
                                    <span x-text="Number(child.price).toLocaleString('vi-VN') + 'đ'"></span>
                                </div>
                            </div>

                            <!-- Quantity Controls -->
                            <div class="flex items-center gap-1.5 flex-shrink-0">
                                <button
                                    class="w-8 h-8 flex items-center justify-center rounded-lg border border-gray-300 text-gray-600 hover:bg-gray-100 font-bold text-lg transition-colors"
                                    x-on:click="changeHsdChildQty(child.id, -1)"
                                    :disabled="(hsdChildQuantities[child.id] || 0) <= 0"
                                    :class="(hsdChildQuantities[child.id] || 0) <= 0 ? 'opacity-30 cursor-not-allowed' : ''">-</button>
                                <input type="number" min="0" :max="getHsdChildMaxQty(child.id)"
                                    class="w-12 h-8 text-center font-bold text-sm border border-gray-300 rounded-lg focus:outline-none focus:border-cyan-500 [appearance:textfield] [&::-webkit-outer-spin-button]:appearance-none [&::-webkit-inner-spin-button]:appearance-none"
                                    :value="hsdChildQuantities[child.id] || 0"
                                    x-on:change="setHsdChildQty(child.id, $event.target.value)" />
                                <button
                                    class="w-8 h-8 flex items-center justify-center rounded-lg bg-cyan-500 hover:bg-cyan-600 text-white font-bold text-lg transition-colors"
                                    x-on:click="changeHsdChildQty(child.id, 1)"
                                    :disabled="(hsdChildQuantities[child.id] || 0) >= getHsdChildMaxQty(child.id)"
                                    :class="(hsdChildQuantities[child.id] || 0) >= getHsdChildMaxQty(child.id) ? 'opacity-30 cursor-not-allowed' : ''">+</button>
                            </div>
                        </div>
                    </div>
                </template>
            </div>

            <!-- Footer -->
            <div class="sticky bottom-0 bg-gray-50 border-t px-6 py-4 flex items-center justify-between z-10">
                <div class="text-sm text-gray-600">
                    Đã chọn: <span class="font-bold text-cyan-600" x-text="getHsdTotalSelected()"></span> sp
                </div>
                <div class="flex gap-3">
                    <button x-on:click="cancelHsdChildSelection()"
                        class="px-5 py-2.5 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 hover:bg-gray-100">
                        Hủy
                    </button>
                    <button x-on:click="confirmHsdChildSelection()" :disabled="getHsdTotalSelected() === 0"
                        :class="getHsdTotalSelected() === 0 ? 'bg-gray-300 cursor-not-allowed' : 'bg-cyan-500 hover:bg-cyan-600'"
                        class="px-5 py-2.5 rounded-lg text-sm font-medium text-white transition-colors">
                        Xác nhận
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Gift HSD Child Selection Modal (z-50, Orange Theme) -->
    <div x-show="showGiftHsdModal" class="fixed inset-0 z-50 flex items-center justify-center p-4" x-cloak>
        <div class="fixed inset-0 bg-black bg-opacity-50" x-on:click="cancelGiftHsdSelection()"></div>
        <div class="relative bg-white rounded-2xl w-full max-w-2xl overflow-hidden flex flex-col shadow-2xl"
            style="max-height: 85vh;">

            <!-- Header -->
            <div class="sticky top-0 bg-orange-50 border-b border-orange-200 px-6 py-4 z-10">
                <div class="flex items-center justify-between">
                    <div>
                        <h2 class="text-lg font-bold text-orange-800 mb-1">* Chọn HSD cho Quà Tặng</h2>
                        <p class="text-xs text-orange-600" x-show="selectedGiftForHsd">
                            <span x-text="selectedGiftForHsd?.productName || ''"></span>
                            <span class="ml-2">
                                (Cần chọn <span class="font-bold" x-text="selectedGiftForHsd?.quantity || 0"></span> sản
                                phẩm)
                            </span>
                        </p>
                    </div>
                    <button x-on:click="cancelGiftHsdSelection()" class="text-orange-400 hover:text-orange-600">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24"
                            stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>
            </div>

            <!-- Content -->
            <div class="flex-1 overflow-y-auto p-6">
                <template x-if="giftHsdChildren.length > 0">
                    <div class="space-y-3">
                        <template x-for="child in giftHsdChildren" :key="child.id">
                            <div class="border rounded-xl p-4 transition-all"
                                :class="(giftHsdChildQuantities[child.id] || 0) > 0 ? 'bg-cyan-50 border-cyan-400 ring-1 ring-cyan-200' : 'bg-white border-gray-200 hover:border-cyan-300'">
                                <div class="flex items-center justify-between gap-4">
                                    <div class="flex-1 min-w-0">
                                        <p class="text-sm font-semibold text-gray-800 truncate mb-0.5"
                                            x-text="child.display_name || child.name"></p>
                                        <div class="flex items-center gap-3 text-xs text-gray-500">
                                            <span x-text="'SKU: ' + (child.sku || '-')"></span>
                                            <span>Tồn: <span class="font-bold"
                                                    x-text="child.stock_qty || 0"></span></span>
                                        </div>
                                        <div class="mt-1">
                                            <span
                                                class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium"
                                                :class="(child.days_remaining || 999) <= 30 ? 'bg-red-100 text-red-700' :
                                                         (child.days_remaining || 999) <= 90 ? 'bg-orange-100 text-orange-700' :
                                                         'bg-green-100 text-green-700'">
                                                HSD: <span x-text="child.hsd_display || child.hsd || '-'"
                                                    class="ml-1"></span>
                                                <span x-show="child.days_remaining != null" class="ml-1">
                                                    (còn <span x-text="child.days_remaining"></span> ngày)
                                                </span>
                                            </span>
                                        </div>
                                    </div>
                                    <!-- Quantity Controls -->
                                    <div class="flex items-center gap-2 flex-shrink-0">
                                        <button x-on:click="changeGiftHsdChildQty(child.id, -1)"
                                            :disabled="(giftHsdChildQuantities[child.id] || 0) <= 0"
                                            :class="(giftHsdChildQuantities[child.id] || 0) <= 0 ? 'bg-gray-100 text-gray-400 cursor-not-allowed' : 'bg-orange-100 text-orange-700 hover:bg-orange-200'"
                                            class="w-9 h-9 rounded-lg flex items-center justify-center text-lg font-bold transition-colors">
                                            -
                                        </button>
                                        <input type="number" x-bind:value="giftHsdChildQuantities[child.id] || 0"
                                            x-on:change="setGiftHsdChildQty(child.id, $event.target.value)"
                                            class="w-14 h-9 text-center border border-gray-300 rounded-lg text-sm font-bold focus:ring-2 focus:ring-orange-400 focus:border-transparent"
                                            min="0" :max="child.stock_qty || 0" />
                                        <button x-on:click="changeGiftHsdChildQty(child.id, 1)"
                                            :disabled="(giftHsdChildQuantities[child.id] || 0) >= (child.stock_qty || 0)"
                                            :class="(giftHsdChildQuantities[child.id] || 0) >= (child.stock_qty || 0) ? 'bg-gray-100 text-gray-400 cursor-not-allowed' : 'bg-orange-100 text-orange-700 hover:bg-orange-200'"
                                            class="w-9 h-9 rounded-lg flex items-center justify-center text-lg font-bold transition-colors">
                                            +
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </template>
                    </div>
                </template>

                <template x-if="giftHsdChildren.length === 0">
                    <div class="text-center py-8 text-gray-500">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-12 w-12 mx-auto mb-2 text-gray-400" fill="none"
                            viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M20 13V6a2 2 0 00-2-2H6a2 2 0 00-2 2v7m16 0v5a2 2 0 01-2 2H6a2 2 0 01-2-2v-5m16 0h-2.586a1 1 0 00-.707.293l-2.414 2.414a1 1 0 01-.707.293h-3.172a1 1 0 01-.707-.293l-2.414-2.414A1 1 0 006.586 13H4" />
                        </svg>
                        <p>Không có sản phẩm HSD con</p>
                    </div>
                </template>
            </div>

            <!-- Footer -->
            <div class="sticky bottom-0 bg-gray-50 border-t border-gray-200 px-6 py-4 z-10">
                <div class="flex items-center justify-between mb-3">
                    <span class="text-sm text-gray-600">
                        Đã chọn: <span class="font-bold text-orange-600" x-text="getGiftHsdTotalSelected()"></span>
                        / <span x-text="selectedGiftForHsd?.quantity || 0"></span> sản phẩm
                    </span>
                    <p class="text-xs text-gray-500 mb-0"
                        x-show="getGiftHsdTotalSelected() < (selectedGiftForHsd?.quantity || 0)">
                        Vui lòng chọn đủ <span x-text="selectedGiftForHsd?.quantity || 0"></span> sản phẩm
                    </p>
                </div>
                <div class="flex gap-3">
                    <button x-on:click="cancelGiftHsdSelection()"
                        class="flex-1 px-4 py-2 bg-gray-200 text-gray-700 rounded-lg hover:bg-gray-300 transition-colors">
                        Hủy
                    </button>
                    <button x-on:click="confirmGiftHsdSelection()"
                        :disabled="getGiftHsdTotalSelected() < (selectedGiftForHsd?.quantity || 0)"
                        :class="getGiftHsdTotalSelected() < (selectedGiftForHsd?.quantity || 0) ? 'bg-gray-300 cursor-not-allowed' : 'bg-cyan-500 hover:bg-cyan-600'"
                        class="flex-1 px-4 py-2 text-white rounded-lg transition-colors font-semibold">
                        Xác Nhận
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Category Selection Modal (for Mobile/Tablet < 1025px) -->
    <div x-show="showCategoryModal" class="fixed inset-0 z-50 flex items-center justify-center p-4" x-cloak>
        <div class="fixed inset-0 bg-black bg-opacity-50" x-on:click="showCategoryModal = false"></div>
        <div class="relative bg-white rounded-2xl w-full max-w-md max-h-[80vh] overflow-hidden flex flex-col">
            <div class="sticky top-0 bg-white border-b px-6 py-4 flex items-center justify-between">
                <h2 class="text-lg font-bold text-gray-800 mb-0 flex items-center gap-2">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 text-cyan-600" fill="none"
                        viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round"
                            d="M3 7v10a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-6l-2-2H5a2 2 0 00-2 2z" />
                    </svg>
                    Chọn danh mục
                </h2>
                <button x-on:click="showCategoryModal = false" class="text-gray-400 hover:text-gray-600">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24"
                        stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <!-- Search with icon + clear -->
            <div class="p-4">
                <div class="relative">
                    <div class="absolute left-3 top-1/2 transform -translate-y-1/2 text-gray-400 pointer-events-none">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24"
                            stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                        </svg>
                    </div>
                    <input type="text"
                        class="w-full border border-gray-200 rounded-lg pl-9 pr-8 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-cyan-400 focus:border-transparent bg-gray-50 transition-all"
                        placeholder="Tìm danh mục..." x-model="categorySearch">
                    <button x-show="categorySearch.length > 0" x-on:click="categorySearch = ''"
                        class="absolute right-2.5 top-1/2 transform -translate-y-1/2 text-gray-400 hover:text-gray-600 transition-colors">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24"
                            stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>
            </div>

            <!-- Category List - Collapsible Tree -->
            <div class="flex-1 overflow-y-auto px-4 pb-4">
                <div x-show="isLoadingCategories" class="text-center text-gray-500 py-6">Đang tải...</div>

                <div class="space-y-0.5 overflow-y-scroll" x-show="!isLoadingCategories" style="max-height: 60vh;">
                    <!-- All categories option -->
                    <div class="px-3 py-2.5 rounded-lg cursor-pointer flex items-center gap-2 transition-all duration-200"
                        :class="(selectedCategoryPath === '' && selectedCategoryId === 0) ? 'bg-cyan-500 text-white shadow-sm' : 'hover:bg-gray-50 text-gray-700'"
                        x-on:click="selectCategoryFromModal(0, '')">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 flex-shrink-0" fill="none"
                            viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z" />
                        </svg>
                        <span class="text-sm font-medium">Tất cả danh mục</span>
                    </div>

                    <!-- Category tree with visual hierarchy -->
                    <template x-for="cat in getFlattenedCategories()" :key="cat.path || cat.id">
                        <div class="cat-tree-node rounded-lg cursor-pointer transition-all duration-200" :class="{
                                'cat-depth-0': cat.depth === 0,
                                'cat-depth-1 ml-3': cat.depth === 1,
                                'cat-depth-2 ml-6': cat.depth === 2,
                                'cat-depth-3 ml-9': cat.depth >= 3,
                                'hover:bg-gray-50': selectedCategoryPath !== cat.path
                            }" :style="{ 
                                paddingLeft: '12px',
                                paddingTop: cat.depth === 0 ? '10px' : '7px',
                                paddingBottom: cat.depth === 0 ? '10px' : '7px',
                                paddingRight: '10px',
                                marginBottom: cat.depth === 0 ? '4px' : '2px'
                            }">
                            <div class="flex items-center gap-2">
                                <!-- Expand/Collapse toggle -->
                                <button x-show="cat.has_children && cat.children && cat.children.length > 0"
                                    x-on:click.stop="toggleCategory(cat.path)"
                                    class="cat-toggle w-6 h-6 flex items-center justify-center rounded-md transition-all duration-200 flex-shrink-0"
                                    :class="selectedCategoryPath === cat.path ? 'text-white hover:bg-white/20' : (cat.depth === 0 ? 'text-cyan-600 hover:bg-cyan-50' : 'text-gray-400 hover:bg-gray-100')"
                                    :title="isCategoryExpanded(cat.path) ? 'Thu gọn' : 'Mở rộng'">
                                    <svg xmlns="http://www.w3.org/2000/svg"
                                        class="h-3.5 w-3.5 transition-transform duration-300 ease-out"
                                        :class="isCategoryExpanded(cat.path) ? 'rotate-90' : ''" fill="currentColor"
                                        viewBox="0 0 20 20">
                                        <path fill-rule="evenodd"
                                            d="M7.293 14.707a1 1 0 010-1.414L10.586 10 7.293 6.707a1 1 0 011.414-1.414l4 4a1 1 0 010 1.414l-4 4a1 1 0 01-1.414 0z"
                                            clip-rule="evenodd" />
                                    </svg>
                                </button>
                                <!-- Spacer for leaf nodes -->
                                <span x-show="!cat.has_children || !cat.children || cat.children.length === 0"
                                    class="w-6 flex-shrink-0"></span>

                                <!-- SVG Category icon -->
                                <template x-if="cat.has_children && cat.children && cat.children.length > 0">
                                    <svg xmlns="http://www.w3.org/2000/svg"
                                        class="h-4 w-4 flex-shrink-0 transition-colors"
                                        :class="selectedCategoryPath === cat.path ? 'text-white' : (cat.depth === 0 ? 'text-cyan-500' : 'text-gray-400')"
                                        fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                                        <path stroke-linecap="round" stroke-linejoin="round"
                                            d="M3 7v10a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-6l-2-2H5a2 2 0 00-2 2z" />
                                    </svg>
                                </template>
                                <template x-if="!cat.has_children || !cat.children || cat.children.length === 0">
                                    <svg xmlns="http://www.w3.org/2000/svg"
                                        class="h-4 w-4 flex-shrink-0 transition-colors"
                                        :class="selectedCategoryPath === cat.path ? 'text-white' : 'text-gray-400'"
                                        fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                                        <path stroke-linecap="round" stroke-linejoin="round"
                                            d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z" />
                                    </svg>
                                </template>

                                <!-- Category name -->
                                <span class="flex-grow truncate transition-colors" :class="{
                                        'font-bold': cat.depth === 0,
                                        'font-medium': cat.depth === 1,
                                        'text-sm': cat.depth >= 2,
                                        'italic opacity-60': cat.is_virtual,
                                        'text-white font-bold': selectedCategoryPath === cat.path,
                                        'text-gray-800': selectedCategoryPath !== cat.path && cat.depth === 0,
                                        'text-gray-700': selectedCategoryPath !== cat.path && cat.depth === 1,
                                        'text-gray-600': selectedCategoryPath !== cat.path && cat.depth >= 2
                                    }" x-on:click.stop="selectCategoryFromModal(cat.id, cat.path)"
                                    x-text="cat.name || cat.code">
                                </span>

                                <!-- Product count badge -->
                                <span x-show="cat.total_product_count > 0"
                                    class="flex-shrink-0 text-xs leading-none rounded-full px-1.5 py-0.5 font-medium transition-colors"
                                    :class="selectedCategoryPath === cat.path ? 'bg-white/25 text-white' : 'bg-gray-100 text-gray-500'"
                                    x-text="cat.total_product_count">
                                </span>
                            </div>
                        </div>
                    </template>
                </div>
            </div>
        </div>
    </div>

    <!-- Gift Lot Selection Modal (z-50, Purple Theme) -->
    <div x-show="showGiftLotModal" class="fixed inset-0 z-50 flex items-center justify-center p-4" x-cloak>
        <div class="fixed inset-0 bg-black bg-opacity-50" x-on:click="showGiftLotModal = false"></div>
        <div class="relative bg-white rounded-2xl w-full max-w-3xl overflow-hidden flex flex-col shadow-2xl"
            style="max-height: 85vh;">

            <!-- Header -->
            <div class="sticky top-0 bg-purple-50 border-b border-purple-200 px-6 py-4">
                <div class="flex items-center justify-between">
                    <div>
                        <h2 class="text-lg font-bold text-purple-800 mb-1">* Chọn Mã Định Danh - Sản Phẩm Tặng</h2>
                        <p class="text-xs text-purple-600" x-show="selectedGiftForLotSelection">
                            <span x-text="selectedGiftForLotSelection?.productName || ''"></span>
                            <span class="ml-2">
                                (Cần chọn <span x-text="selectedGiftForLotSelection?.quantity || 0"></span> mã)
                            </span>
                        </p>
                    </div>
                    <button x-on:click="showGiftLotModal = false" class="text-purple-400 hover:text-purple-600">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24"
                            stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>
            </div>

            <!-- Content -->
            <div class="flex-1 overflow-y-auto p-6">
                <!-- Search -->
                <div class="mb-4">
                    <input type="text" x-model="giftLotSearch" placeholder="Tìm theo barcode hoặc mã lô..."
                        class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-purple-500 focus:border-transparent" />
                </div>

                <!-- Lots List -->
                <div class="space-y-2">
                    <template x-if="filteredGiftLots() && filteredGiftLots().length > 0">
                        <div>
                            <template x-for="lot in filteredGiftLots()" :key="lot.barcode">
                                <div class="border rounded-lg p-3 transition-all" :class="{
                                        'bg-purple-50 border-purple-500 ring-2 ring-purple-200': selectedGiftLots.includes(lot.barcode),
                                        'bg-gray-100 border-gray-300 opacity-50 cursor-not-allowed': isLotInCart(lot.barcode),
                                        'bg-white border-gray-200 hover:border-purple-300 cursor-pointer': !isLotInCart(lot.barcode) && !selectedGiftLots.includes(lot.barcode)
                                    }" x-on:click="!isLotInCart(lot.barcode) && toggleGiftLotSelection(lot.barcode)">
                                    <div class="flex items-center justify-between">
                                        <div class="flex-1">
                                            <div class="flex items-center gap-2">
                                                <span class="font-mono text-sm font-bold" x-text="lot.barcode"></span>
                                                <span x-show="lot.lot_code" class="text-xs text-gray-500"
                                                    x-text="'(' + lot.lot_code + ')'"></span>
                                                <span x-show="isLotInCart(lot.barcode)"
                                                    class="text-xs bg-orange-100 text-orange-700 px-2 py-0.5 rounded-full">
                                                    Đã trong giỏ
                                                </span>
                                            </div>
                                            <div class="flex gap-4 mt-1 text-xs text-gray-600">
                                                <span x-show="hasDisplayValue(lot.exp_date)">
                                                    HSD: <span x-text="lot.exp_date"></span>
                                                    <span x-show="lot.days_remaining !== null"
                                                        :class="lot.days_remaining < 30 ? 'text-red-600 font-bold' : lot.days_remaining < 90 ? 'text-orange-600' : 'text-green-600'">
                                                        (còn <span x-text="lot.days_remaining"></span> ngày)
                                                    </span>
                                                </span>
                                                <span x-show="lot.mfg_date">NSX: <span
                                                        x-text="lot.mfg_date"></span></span>
                                            </div>
                                        </div>
                                        <div x-show="selectedGiftLots.includes(lot.barcode)" class="text-purple-600">
                                            <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none"
                                                viewBox="0 0 24 24" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                    d="M5 13l4 4L19 7" />
                                            </svg>
                                        </div>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </template>

                    <template x-if="!filteredGiftLots() || filteredGiftLots().length === 0">
                        <div class="text-center py-8 text-gray-500">
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-12 w-12 mx-auto mb-2 text-gray-400"
                                fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M20 13V6a2 2 0 00-2-2H6a2 2 0 00-2 2v7m16 0v5a2 2 0 01-2 2H6a2 2 0 01-2-2v-5m16 0h-2.586a1 1 0 00-.707.293l-2.414 2.414a1 1 0 01-.707.293h-3.172a1 1 0 01-.707-.293l-2.414-2.414A1 1 0 006.586 13H4" />
                            </svg>
                            <p>Không có mã định danh khả dụng</p>
                        </div>
                    </template>
                </div>
            </div>

            <!-- Footer -->
            <div class="sticky bottom-0 bg-gray-50 border-t border-gray-200 px-6 py-4">
                <div class="flex items-center justify-between mb-3">
                    <div>
                        <span class="text-sm text-gray-600">
                            Đã chọn: <span class="font-bold text-purple-600" x-text="selectedGiftLots.length"></span>
                            / <span x-text="selectedGiftForLotSelection?.quantity || 0"></span> mã
                        </span>
                        <p class="text-xs text-gray-500 mt-1"
                            x-show="selectedGiftLots.length < (selectedGiftForLotSelection?.quantity || 0)">
                            Vui lòng chọn đủ <span x-text="selectedGiftForLotSelection?.quantity || 0"></span> mã định
                            danh
                        </p>
                    </div>
                </div>
                <div class="flex gap-3">
                    <button x-on:click="showGiftLotModal = false"
                        class="flex-1 px-4 py-2 bg-gray-200 text-gray-700 rounded-lg hover:bg-gray-300 transition-colors">
                        Hủy
                    </button>
                    <button x-on:click="confirmGiftLotSelection()"
                        :disabled="selectedGiftLots.length < (selectedGiftForLotSelection?.quantity || 0)"
                        :class="selectedGiftLots.length < (selectedGiftForLotSelection?.quantity || 0) ? 'bg-gray-300 cursor-not-allowed' : 'bg-purple-600 hover:bg-purple-700'"
                        class="flex-1 px-4 py-2 text-white rounded-lg transition-colors font-semibold">
                        Xác Nhận
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!--
        ═══════════════════════════════════════════════════════════════════════
        MODAL ĐIỀU CHỈNH TỒN KHO (TEST) — CÔNG CỤ CHO NGƯỜI TEST
        ═══════════════════════════════════════════════════════════════════════

        Danh sách đổ sẵn các mã shop này ĐÃ TỪNG giao dịch (đọc từ bảng
        local_ledger_item) — chỉ hàng đó mới có ý nghĩa để test. Muốn mã khác
        thì gõ vào ô tìm, chạy đúng luồng tìm sản phẩm lúc bán.

        Bấm tạo phải nhập mật khẩu: chốt chặn chống bấm nhầm ở shop đang bán
        thật, vì phiếu sinh ra làm tồn tăng lên thật chứ không phải tồn giả lập.

        Màu mè viết thẳng bằng style="" thay vì class Tailwind vì file Tailwind
        ở đây là bản build sẵn — class nào không nằm trong bản build thì im lặng
        không có tác dụng gì.
    -->
    <!--
        x-if chu KHONG phai x-show: modal phai biến mất khỏi DOM khi đóng.

        Bên trong modal có một ô nhập mật khẩu. Chrome hễ thấy trang có ô mật
        khẩu là coi cả trang là form đăng nhập, rồi bung danh sách tài khoản đã
        lưu ra ô text gần nhất — ở đây là ô TÌM SẢN PHẨM, che mất chỗ nhân viên
        gõ suốt ngày. x-show chỉ ẩn bằng CSS, ô mật khẩu vẫn nằm trong DOM nên
        vẫn dính. x-if thì không dựng phần tử nào cả cho tới lúc bấm mở.
    -->
    <template x-if="fakeStock.showModal">
        <div class="fixed inset-0 flex items-center justify-center p-4" style="z-index:1090;"
            x-on:keydown.window.escape="fakeStock.showModal = false">
            <div class="fixed inset-0 bg-black bg-opacity-50" x-on:click="fakeStock.showModal = false"></div>

            <div class="relative bg-white rounded-2xl shadow-2xl flex flex-col"
                style="width:min(900px,96vw);max-height:92vh;">

                <div class="px-5 py-4 border-b flex items-start justify-between gap-3">
                    <div>
                        <h3 class="text-lg font-bold text-gray-900 mb-1">
                            Điều chỉnh tồn kho
                            <span
                                style="font-size:11px;font-weight:700;color:#b45309;background:#fef3c7;border:1px solid #fcd34d;border-radius:4px;padding:2px 6px;vertical-align:middle;">TEST</span>
                        </h3>
                        <p class="text-xs text-gray-500 mb-0">Tạo một phiếu nhập nâng tồn các mã đã chọn lên mức bên
                            dưới.
                            Phiếu ghi rõ "Điều chỉnh tồn kho (test)" trong sổ kho.</p>
                    </div>
                    <button type="button" x-on:click="fakeStock.showModal = false"
                        class="text-gray-400 hover:text-gray-600" style="font-size:22px;line-height:1;">&times;</button>
                </div>

                <div class="px-5 py-3 border-b flex flex-wrap items-end gap-3">
                    <div class="flex-1" style="min-width:240px;">
                        <label class="block text-xs font-semibold text-gray-600 mb-1">Tìm / thêm mã hàng khác</label>
                        <input type="text" x-model="fakeStock.keyword" x-on:input="onFakeStockKeyword()"
                            placeholder="Gõ SKU hoặc tên sản phẩm…" autocomplete="off"
                            class="w-full border rounded-lg text-sm px-3 py-2" style="outline:none;">
                        <p class="text-xs text-gray-400 mt-1 mb-0" x-show="fakeStock.isSearching">Đang tìm trong danh
                            mục…
                        </p>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-600 mb-1">Nâng tồn lên</label>
                        <input type="number" min="1" x-model.number="fakeStock.target"
                            class="border rounded-lg text-sm px-3 py-2 text-right" style="width:110px;outline:none;">
                    </div>
                    <div class="flex gap-2">
                        <button type="button" x-on:click="toggleAllFakeStock(true)"
                            class="px-3 py-2 rounded-lg border text-sm text-gray-700">Chọn hết</button>
                        <button type="button" x-on:click="toggleAllFakeStock(false)"
                            class="px-3 py-2 rounded-lg border text-sm text-gray-700">Bỏ hết</button>
                    </div>
                </div>

                <div class="flex-1 overflow-y-auto px-5 py-3" style="min-height:0;">
                    <p x-show="fakeStock.isLoading" class="py-6 text-center text-sm text-gray-500">Đang tải danh sách mã
                        hàng…</p>

                    <table x-show="!fakeStock.isLoading" class="w-full text-sm">
                        <thead>
                            <tr class="bg-gray-50 text-gray-600 text-xs">
                                <th class="px-2 py-2 font-semibold text-center" style="width:44px;">Chọn</th>
                                <th class="px-2 py-2 font-semibold text-left whitespace-nowrap">Mã hàng</th>
                                <th class="px-2 py-2 font-semibold text-left" style="width:100%;">Tên hàng</th>
                                <th class="px-2 py-2 font-semibold text-center whitespace-nowrap">ĐVT</th>
                                <th class="px-2 py-2 font-semibold text-right whitespace-nowrap">Tồn hiện tại</th>
                                <th class="px-2 py-2 font-semibold text-right whitespace-nowrap">Sẽ cộng thêm</th>
                            </tr>
                        </thead>
                        <tbody>
                            <template x-for="it in getVisibleFakeStockItems()" :key="'fake_' + it.sku">
                                <tr class="border-b cursor-pointer" x-on:click="it.picked = !it.picked">
                                    <td class="px-2 py-2 text-center">
                                        <span class="font-bold" style="font-size:15px;line-height:1;"
                                            :style="it.picked ? 'color:#d97706;' : 'color:#d1d5db;'"
                                            x-text="it.picked ? '✓' : '○'"></span>
                                    </td>
                                    <td class="px-2 py-2 text-gray-600 whitespace-nowrap" x-text="it.sku"></td>
                                    <td class="px-2 py-2 text-gray-900" x-text="it.name"></td>
                                    <td class="px-2 py-2 text-center text-gray-600" x-text="it.unit"></td>
                                    <td class="px-2 py-2 text-right"
                                        :style="Number(it.stock) > 0 ? 'color:#374151;' : 'color:#dc2626;font-weight:600;'"
                                        x-text="formatNumber(it.stock)"></td>
                                    <td class="px-2 py-2 text-right font-semibold"
                                        :style="getFakeStockDelta(it) > 0 ? 'color:#047857;' : 'color:#9ca3af;'"
                                        x-text="getFakeStockDelta(it) > 0 ? '+' + formatNumber(getFakeStockDelta(it)) : '—'">
                                    </td>
                                </tr>
                            </template>
                            <tr x-show="!fakeStock.isLoading && getVisibleFakeStockItems().length === 0">
                                <td colspan="6" class="px-2 py-6 text-center text-sm text-gray-400">Không có mã nào
                                    khớp.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="px-5 py-4 border-t bg-white">
                    <div x-show="fakeStock.message" x-cloak class="mb-3 rounded-lg px-3 py-2 text-sm"
                        :style="fakeStock.isError ? 'background:#fef2f2;border:1px solid #fecaca;color:#b91c1c;' : 'background:#ecfdf5;border:1px solid #a7f3d0;color:#065f46;'"
                        x-text="fakeStock.message"></div>

                    <div class="flex flex-wrap items-end gap-3">
                        <div class="flex-1" style="min-width:200px;">
                            <label class="block text-xs font-semibold text-gray-600 mb-1">Mật khẩu mở khoá</label>
                            <!--
                            autocomplete="new-password" để Chrome hiểu đây là ô
                            đặt mật khẩu mới, không phải ô đăng nhập — nhờ vậy
                            nó không chào mời tài khoản đã lưu.
                        -->
                            <input type="password" x-model="fakeStock.password" placeholder="Nhập mật khẩu để tạo phiếu"
                                x-on:keydown.enter="submitFakeStock()" autocomplete="new-password"
                                name="tgs_adjust_stock_pass" class="w-full border rounded-lg text-sm px-3 py-2"
                                style="outline:none;">
                        </div>
                        <div class="text-sm text-gray-600" style="padding-bottom:9px;">
                            Đã chọn <strong style="color:#b45309;" x-text="countPickedFakeStock()"></strong> mã
                        </div>
                        <button type="button" x-on:click="fakeStock.showModal = false"
                            class="px-4 py-2 rounded-lg border text-gray-700 text-sm font-semibold">Đóng</button>
                        <button type="button" x-on:click="submitFakeStock()"
                            :disabled="fakeStock.isSaving || countPickedFakeStock() === 0"
                            class="px-4 py-2 rounded-lg text-white text-sm font-bold"
                            :style="(fakeStock.isSaving || countPickedFakeStock() === 0) ? 'background:#d1d5db;cursor:not-allowed;' : 'background:#f59e0b;'">
                            <span x-show="!fakeStock.isSaving">Tạo phiếu điều chỉnh</span>
                            <span x-show="fakeStock.isSaving">Đang tạo…</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </template>


    <!-- Print Area -->
    <div id="print-area" class="print-area hidden"></div>

    <style>
    [x-cloak] {
        display: none !important;
    }

    /* Category column slide animation fallback */
    .-translate-x-4 {
        transform: translateX(-1rem);
    }

    .translate-x-0 {
        transform: translateX(0);
    }

    .spinner {
        width: 16px;
        height: 16px;
        border: 2px solid #e5e7eb;
        border-top-color: var(--pos-accent);
        border-radius: 50%;
        animation: spin 0.6s linear infinite;
    }

    @keyframes spin {
        to {
            transform: rotate(360deg);
        }
    }

    @keyframes pos-cart-flash-anim {
        0% {
            background-color: color-mix(in srgb, var(--pos-accent) 28%, transparent);
            border-color: var(--pos-accent);
        }

        50% {
            background-color: color-mix(in srgb, var(--pos-accent) 14%, transparent);
            border-color: color-mix(in srgb, var(--pos-accent) 60%, #e5e7eb);
        }

        100% {
            background-color: #f9fafb;
            border-color: #e5e7eb;
        }
    }

    .pos-cart-flash {
        animation: pos-cart-flash-anim 1.4s ease-out forwards;
    }

    body.pos-splash-active {
        overflow: hidden;
    }

    /* MÀN CHỜ ĐÃ TẮT — cho body cuộn lại bình thường */
    body.pos-splash-active {
        overflow: auto !important;
    }

    /* TẮT HẲN MÀN CHỜ — fix lỗi giao diện decor phóng to trên một số browser */
    #pos-startup-splash {
        display: none !important;
    }
    body.pos-splash-active #pos-tailwind-app {
        opacity: 0;
        pointer-events: none;
    }

    /* MÀN CHỜ ĐÃ TẮT — bỏ ẩn #pos-tailwind-app để giao diện hiện ngay */
    body.pos-splash-active #pos-tailwind-app {
        opacity: 1 !important;
        pointer-events: auto !important;
    }

    #pos-startup-splash {
        position: fixed;
        inset: 0;
        z-index: 3500;
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 1.5rem;
        overflow: hidden;
        background: radial-gradient(circle at 50% 40%, #ffffff 0%, #f0f6ff 55%, #e8f1ff 100%);
        transition: opacity 400ms ease, visibility 400ms ease;
    }

    #pos-startup-splash.pos-startup-splash--hidden {
        opacity: 0;
        visibility: hidden;
    }

    /* Khối tròn trang trí nền, xoay chậm */
    .pos-splash__decor {
        position: absolute;
        border-radius: 50%;
        border: 1.5px dashed rgba(59, 130, 246, 0.14);
        pointer-events: none;
    }

    .pos-splash__decor--1 {
        width: 46rem;
        height: 46rem;
        animation: pos-splash-spin 60s linear infinite;
    }

    .pos-splash__decor--2 {
        width: 32rem;
        height: 32rem;
        border-style: solid;
        border-color: rgba(59, 130, 246, 0.08);
        animation: pos-splash-spin 45s linear infinite reverse;
    }

    .pos-splash__decor--3 {
        width: 20rem;
        height: 20rem;
        animation: pos-splash-spin 30s linear infinite;
    }

    @keyframes pos-splash-spin {
        to {
            transform: rotate(360deg);
        }
    }

    .pos-splash__panel {
        position: relative;
        z-index: 2;
        width: min(60rem, 100%);
        text-align: center;
        padding: 1rem;
        animation: pos-splash-fadein 500ms ease both;
    }

    @keyframes pos-splash-fadein {
        from {
            opacity: 0;
            transform: translateY(12px);
        }

        to {
            opacity: 1;
            transform: translateY(0);
        }
    }

    .pos-splash__brand {
        margin-bottom: 0.5rem;
    }

    .pos-splash__logo {
        width: min(13rem, 60vw);
        height: auto;
        display: block;
        margin: 0 auto;
        object-fit: contain;
    }

    .pos-splash__title {
        margin: 0.2rem 0 0.35rem;
        font-size: clamp(1.5rem, 3vw, 2.1rem);
        font-weight: 800;
        color: #1e3a8a;
        letter-spacing: -0.01em;
    }

    .pos-splash__subtitle {
        margin: 0;
        font-size: clamp(0.95rem, 1.6vw, 1.15rem);
        font-weight: 700;
        color: #2563eb;
    }

    .pos-splash__subtitle-sm {
        margin: 0.15rem 0 1.4rem;
        font-size: 0.85rem;
        color: #64748b;
    }

    /* Lưới 4 thẻ trạng thái */
    .pos-splash__cards {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 0.75rem;
        max-width: 40rem;
        margin: 0 auto 1.5rem;
    }

    .pos-splash__card {
        display: flex;
        align-items: center;
        gap: 0.7rem;
        text-align: left;
        background: rgba(255, 255, 255, 0.85);
        border: 1px solid rgba(191, 214, 255, 0.7);
        border-radius: 0.9rem;
        padding: 0.7rem 0.9rem;
        box-shadow: 0 8px 24px rgba(37, 99, 235, 0.06);
        opacity: 0.55;
        transition: opacity 350ms ease, box-shadow 350ms ease, transform 350ms ease;
    }

    .pos-splash__card.is-active {
        opacity: 1;
        box-shadow: 0 12px 30px rgba(37, 99, 235, 0.14);
    }

    .pos-splash__card.is-done {
        opacity: 1;
    }

    .pos-splash__card-icon {
        position: relative;
        flex-shrink: 0;
        width: 2.6rem;
        height: 2.6rem;
        border-radius: 0.7rem;
        display: flex;
        align-items: center;
        justify-content: center;
        background: linear-gradient(135deg, #dbeafe, #eff6ff);
        color: #2563eb;
    }

    .pos-splash__card-icon svg {
        width: 1.35rem;
        height: 1.35rem;
    }

    .pos-splash__card.is-active .pos-splash__card-icon {
        animation: pos-splash-pulse 1.3s ease-in-out infinite;
    }

    @keyframes pos-splash-pulse {

        0%,
        100% {
            transform: scale(1);
        }

        50% {
            transform: scale(1.08);
        }
    }

    /* Dấu tick góc, hiện khi xong */
    .pos-splash__card-check {
        position: absolute;
        right: -0.3rem;
        bottom: -0.3rem;
        width: 1.15rem;
        height: 1.15rem;
        border-radius: 50%;
        background: #22c55e;
        color: #fff;
        display: flex;
        align-items: center;
        justify-content: center;
        transform: scale(0);
        transition: transform 300ms cubic-bezier(0.34, 1.56, 0.64, 1);
        box-shadow: 0 2px 6px rgba(34, 197, 94, 0.4);
    }

    .pos-splash__card-check svg {
        width: 0.7rem;
        height: 0.7rem;
    }

    .pos-splash__card.is-done .pos-splash__card-check {
        transform: scale(1);
    }

    .pos-splash__card-text {
        display: flex;
        flex-direction: column;
        min-width: 0;
    }

    .pos-splash__card-title {
        font-size: 0.86rem;
        font-weight: 700;
        color: #1e293b;
    }

    .pos-splash__card-sub {
        font-size: 0.74rem;
        color: #64748b;
    }

    /* Thanh tiến trình */
    .pos-splash__progress-row {
        display: flex;
        align-items: center;
        justify-content: space-between;
        max-width: 40rem;
        margin: 0 auto 0.4rem;
    }

    .pos-splash__progress-hint {
        font-size: 0.82rem;
        color: #475569;
        font-weight: 600;
    }

    .pos-splash__percent {
        font-size: 0.85rem;
        font-weight: 800;
        color: #1e3a8a;
    }

    .pos-splash__progress-track {
        position: relative;
        max-width: 40rem;
        margin: 0 auto 1.5rem;
        height: 0.6rem;
        border-radius: 999px;
        background: #dbeafe;
        overflow: hidden;
    }

    .pos-splash__progress-bar {
        width: 0;
        height: 100%;
        border-radius: inherit;
        background: linear-gradient(90deg, #3b82f6 0%, #2563eb 100%);
        transition: width 250ms ease;
        position: relative;
    }

    /* Vệt sáng chạy trên thanh (shimmer) */
    .pos-splash__progress-bar::after {
        content: "";
        position: absolute;
        inset: 0;
        background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.55), transparent);
        transform: translateX(-100%);
        animation: pos-splash-shimmer 1.4s linear infinite;
    }

    @keyframes pos-splash-shimmer {
        to {
            transform: translateX(100%);
        }
    }

    /* Lời cảm ơn */
    .pos-splash__thanks {
        display: flex;
        align-items: center;
        gap: 0.7rem;
        max-width: 34rem;
        margin: 0 auto 1.5rem;
        padding: 0.8rem 1.1rem;
        background: rgba(239, 246, 255, 0.7);
        border: 1px solid rgba(191, 214, 255, 0.6);
        border-radius: 0.9rem;
        text-align: left;
    }

    .pos-splash__thanks-emoji {
        font-size: 1.5rem;
        animation: pos-splash-wave 2s ease-in-out infinite;
        transform-origin: 70% 70%;
    }

    @keyframes pos-splash-wave {

        0%,
        60%,
        100% {
            transform: rotate(0deg);
        }

        10%,
        30% {
            transform: rotate(14deg);
        }

        20% {
            transform: rotate(-8deg);
        }

        40% {
            transform: rotate(-4deg);
        }
    }

    .pos-splash__thanks-text {
        display: flex;
        flex-direction: column;
    }

    .pos-splash__thanks-text strong {
        font-size: 0.9rem;
        color: #1e40af;
    }

    .pos-splash__thanks-text span {
        font-size: 0.8rem;
        color: #64748b;
    }

    /* Footer 4 mục */
    .pos-splash__footer {
        display: flex;
        flex-wrap: wrap;
        justify-content: center;
        gap: 1.75rem;
        padding-top: 1.1rem;
        border-top: 1px solid rgba(191, 214, 255, 0.5);
        max-width: 46rem;
        margin: 0 auto;
    }

    .pos-splash__foot-item {
        display: flex;
        align-items: center;
        gap: 0.5rem;
        text-align: left;
    }

    .pos-splash__foot-item svg {
        width: 1.35rem;
        height: 1.35rem;
        color: #3b82f6;
        flex-shrink: 0;
    }

    .pos-splash__foot-item strong {
        display: block;
        font-size: 0.8rem;
        color: #1e293b;
    }

    .pos-splash__foot-item span {
        font-size: 0.72rem;
        color: #94a3b8;
    }

    @media (max-width: 640px) {
        .pos-splash__cards {
            grid-template-columns: 1fr;
            max-width: 22rem;
        }

        .pos-splash__footer {
            gap: 1rem 1.25rem;
        }

        .pos-splash__foot-item {
            flex-basis: 45%;
        }

        .pos-splash__title {
            font-size: 1.4rem;
        }
    }
    </style>

    <script>
    (function() {
        var body = document.body;
        var splash = document.getElementById('pos-startup-splash');
        var bar = document.getElementById('pos-startup-progress-bar');
        var percent = document.getElementById('pos-startup-progress-label');
        var hint = document.getElementById('pos-startup-progress-text');

        if (!body || !splash || !bar || !percent || !hint) {
            return;
        }

        // Các thẻ trạng thái + nơi hiện số lượng SP
        var cards = {
            products: splash.querySelector('[data-splash-card="products"]'),
            price: splash.querySelector('[data-splash-card="price"]'),
            stock: splash.querySelector('[data-splash-card="stock"]'),
            optimize: splash.querySelector('[data-splash-card="optimize"]')
        };
        var countEl = splash.querySelector('[data-splash-count]');
        var countPriceEl = splash.querySelector('[data-splash-count-price]');
        var optimizeEl = splash.querySelector('[data-splash-optimize]');

        function setCard(name, state) {
            var el = cards[name];
            if (!el) return;
            el.classList.remove('is-active', 'is-done');
            if (state) el.classList.add(state);
        }

        function fmt(n) {
            return String(n || 0).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
        }

        var progress = 4;
        var isPageLoaded = false;
        var isProductsReady = false;
        var isFinished = false;
        var productCount = 0;
        var startedAt = Date.now();

        // Trạng thái ban đầu: thẻ "sản phẩm" đang chạy
        setCard('products', 'is-active');

        function renderState(message) {
            var safeProgress = Math.max(0, Math.min(100, Math.round(progress)));
            bar.style.width = safeProgress + '%';
            percent.textContent = safeProgress + '%';
            if (message) hint.textContent = message;
        }

        function closeSplash() {
            if (isFinished) return;
            isFinished = true;
            clearInterval(progressTimer);

            // Tick nốt tất cả thẻ khi hoàn tất
            setCard('products', 'is-done');
            setCard('price', 'is-done');
            setCard('stock', 'is-done');
            setCard('optimize', 'is-done');
            if (optimizeEl) optimizeEl.textContent = 'Hoàn tất';

            var minimumVisibleMs = 1100;
            var delay = Math.max(0, minimumVisibleMs - (Date.now() - startedAt));
            setTimeout(function() {
                splash.classList.add('pos-startup-splash--hidden');
                body.classList.remove('pos-splash-active');
                setTimeout(function() {
                    if (splash.parentNode) splash.parentNode.removeChild(splash);
                }, 420);
            }, delay);
        }

        function markLoaded() {
            isPageLoaded = true;
        }

        function markProductsReady(count) {
            if (isProductsReady) return;
            isProductsReady = true;
            productCount = count || 0;

            var label = productCount > 0 ? fmt(productCount) + ' sản phẩm' : 'Đã tải xong';
            if (countEl) countEl.textContent = label;
            if (countPriceEl) countPriceEl.textContent = label;

            // Sản phẩm + giá coi như xong
            setCard('products', 'is-done');
            setCard('price', 'is-done');
            // Tồn kho + tối ưu chuyển sang "đang chạy" nốt
            setCard('stock', 'is-active');
            setCard('optimize', 'is-active');
        }

        function isEverythingReady() {
            return isPageLoaded && isProductsReady;
        }

        var progressTimer = setInterval(function() {
            if (isFinished) return;

            if (!isEverythingReady()) {
                if (progress < 52) progress += 3;
                else if (progress < 80) progress += 2;
                else if (progress < 92) progress += 1;

                renderState(!isProductsReady ?
                    'Đang tải danh sách sản phẩm...' :
                    'Đang hoàn tất khởi tạo giao diện...');
                return;
            }

            progress = Math.min(100, progress + (progress < 98 ? 3 : 2));
            renderState('Sẵn sàng phục vụ bán hàng.');
            if (progress >= 100) closeSplash();
        }, 90);

        // Trang tải xong (HTML/CSS/JS)
        window.addEventListener('load', markLoaded, {
            once: true
        });
        if (document.readyState === 'complete') markLoaded();

        // Sản phẩm tải xong (event từ posProductSimpleSearch, kèm số lượng)
        document.addEventListener('pos:products-ready', function(e) {
            markProductsReady(e && e.detail ? e.detail.count : 0);
        }, {
            once: true
        });

        // Fallback: SP đã sẵn trước khi splash chạy, hoặc module không tồn tại
        setTimeout(function() {
            if (isProductsReady) return;
            if (window.posProductSimpleSearch &&
                typeof window.posProductSimpleSearch.isReady === 'function' &&
                window.posProductSimpleSearch.isReady()) {
                markProductsReady(window.posProductSimpleSearch.getCount ? window.posProductSimpleSearch
                    .getCount() : 0);
            } else if (!window.posProductSimpleSearch) {
                markProductsReady(0);
            }
        }, 300);

        // TIMEOUT AN TOÀN 20s: dù SP chưa xong (mạng lỗi...) vẫn cho vào
        setTimeout(function() {
            if (!isFinished) {
                markLoaded();
                markProductsReady(productCount);
            }
        }, 20000);

        renderState('Đang tải dữ liệu...');
    })();
    </script>

    <script>
    (function() {
        if (window.__tgsCompactPageModalInit) {
            return;
        }
        window.__tgsCompactPageModalInit = true;

        function initCompactPageModal() {
            var modal = document.getElementById('pos-compact-page-modal');
            var titleNode = document.getElementById('pos-compact-page-modal-title');
            var iframe = document.getElementById('pos-compact-page-modal-iframe');
            var loading = document.getElementById('pos-compact-page-modal-loading');

            if (!modal || !titleNode || !iframe || !loading) {
                return;
            }

            /*
             * Trang tiện ích nào ứng với sự kiện nào.
             *
             * Tách riêng từng trang chứ không gộp một sự kiện "mở trang": câu
             * hỏi cần trả lời là nhân viên hay dùng CHỨC NĂNG nào, mà gộp lại
             * thì mọi trang thành một con số chung vô nghĩa.
             */
            var COMPACT_PAGE_EVENT = {
                'pos-orders': 'order_list_view',
                'pos-dashboard': 'dashboard_open',
                'pos-cskh-log': 'cskh_view',
                'pos-viettel-tax': 'tax_list_view',
                'pos-internal-transfers': 'internal_transfer_list_view',
                /*
                 * Đây là DANH SÁCH phiếu hoàn, không phải tạo phiếu hoàn.
                 * 'return_create' đã có sẵn cho việc tạo — đặt trùng tên thì
                 * báo cáo sẽ đếm người xem danh sách thành người tạo phiếu.
                 */
                'pos-return-history': 'return_list_view',
                /*
                 * Tra khách xuyên shop. Đặt tên riêng chứ không để rơi vào
                 * 'page_open': đây là hành vi cần đo riêng — shop có thật sự
                 * dùng tính năng tra khách toàn quốc không.
                 */
                'pos-customer-lookup': 'customer_lookup_view'
            };

            /* ══════════════════════════════════════════════════════════════
               THANH TAB — chỉ máy bàn

               "Bán hàng" là tab đầu, luôn có: nó là TRANG CHỦ chứ không phải
               iframe, nên "mở" nó chỉ là ẩn hộp thoại đi để lộ màn bán hàng
               vẫn nằm sẵn phía sau. Giỏ hàng đang gõ dở không hề bị dỡ.

               Trang tiện ích thì mỗi tab một iframe riêng, chuyển tab chỉ
               ẩn/hiện nên bộ lọc và khoảng ngày đang đặt dở giữ nguyên.
               ══════════════════════════════════════════════════════════════ */

            var SALES_TAB = '__sales__';
            var TAB_MAX = 10;   /* mỗi tab là một trang thật đang sống */

            var tabBar = document.getElementById('pos-page-tabs');
            var tabStrip = document.getElementById('pos-page-tabs-strip');
            var tabCloseAll = document.getElementById('pos-page-tabs-close-all');
            var tabHost = document.getElementById('pos-page-tab-host');
            var tabLoading = document.getElementById('pos-page-tab-loading');

            /*
             * pageTabs LUÔN xếp: các tab GHIM trước, rồi tới tab thường.
             * Mọi thao tác thêm / kéo thả phải giữ đúng thứ tự đó — xem
             * pinnedCount() và moveTab().
             */
            var pageTabs = [];
            var activeTab = SALES_TAB;
            var dragTabId = null;

            /* Màn chạm giữ nguyên nếp cũ: một trang một lúc, đóng là nhả luôn. */
            function tabsEnabled() {
                return !!tabBar && !!tabStrip && !!tabHost
                    && !document.body.classList.contains('pos-theme-mobile-v2');
            }

            function tabIndex(id) {
                for (var i = 0; i < pageTabs.length; i++) {
                    if (pageTabs[i].id === id) return i;
                }
                return -1;
            }

            function findTab(id) {
                var i = tabIndex(id);
                return i < 0 ? null : pageTabs[i];
            }

            function pinnedCount() {
                var n = 0;
                pageTabs.forEach(function (t) { if (t.pinned) n++; });
                return n;
            }

            /*
             * Khung của tab chỉ dựng khi LẦN ĐẦU xem tới.
             *
             * Tab ghim có mặt trên thanh ngay từ lúc mở POS; nạp luôn cả trang
             * giao dịch thanh toán vào lúc đó là bắt mọi ca bán hàng phải chờ
             * một trang mà có thể cả ngày không ai mở.
             */
            function ensureFrame(tab) {
                if (tab.frame) return;

                var frame = document.createElement('iframe');
                frame.className = 'pos-page-tab-host__frame';
                frame.setAttribute('title', tab.label);
                frame.addEventListener('load', function () {
                    tab.loaded = true;
                    if (activeTab === tab.id && tabLoading) tabLoading.style.display = 'none';
                });

                tabHost.appendChild(frame);
                tab.frame = frame;
                frame.src = tab.url;      /* gán src SAU khi vào DOM */
            }

            /*
             * Về tab Bán hàng = bỏ class .pos-tab-viewing. Lưới tự trả lại hai
             * khối bảng hàng / chân, khung tab ẩn đi. Không đụng iframe nào nên
             * trang đang xem dở vẫn sống nguyên.
             */
            function showSales() {
                activeTab = SALES_TAB;
                document.body.classList.remove('pos-tab-viewing');
                if (tabLoading) tabLoading.style.display = 'none';
                renderTabs();
            }

            function showTab(tab) {
                if (!tab) return;

                activeTab = tab.id;
                document.body.classList.add('pos-tab-viewing');

                ensureFrame(tab);
                pageTabs.forEach(function (t) {
                    if (t.frame) t.frame.classList.toggle('is-active', t.id === tab.id);
                });

                if (tabLoading) {
                    tabLoading.style.display = tab.loaded ? 'none' : 'flex';
                }

                renderTabs();
            }

            function closeTab(id) {
                var tab = findTab(id);
                if (!tab || tab.pinned) return;   /* tab ghim không đóng được */

                var index = tabIndex(id);
                if (tab.frame && tab.frame.parentNode) {
                    tab.frame.parentNode.removeChild(tab.frame);
                }
                pageTabs.splice(index, 1);

                if (activeTab !== id) {
                    renderTabs();
                    return;
                }

                /* Đóng tab đang xem → sang tab liền kề, hết thì về Bán hàng. */
                var next = pageTabs[index - 1] || pageTabs[index] || null;
                next ? showTab(next) : showSales();
            }

            function addTab(label, url, pinned) {
                var tab = {
                    id: 'tab' + Date.now() + Math.random().toString(36).slice(2, 6),
                    label: label,
                    url: url,
                    pinned: !!pinned,
                    loaded: false,
                    frame: null
                };

                /* Ghim thì chèn cuối cụm ghim; thường thì nối đuôi. */
                pinned ? pageTabs.splice(pinnedCount(), 0, tab) : pageTabs.push(tab);
                return tab;
            }

            function openTab(label, url) {
                var found = null;
                pageTabs.forEach(function (t) { if (!found && t.url === url) found = t; });
                if (found) { showTab(found); return; }

                /* Chạm trần thì bỏ tab CŨ NHẤT không ghim và không đang xem. */
                if (pageTabs.length >= TAB_MAX) {
                    var victim = null;
                    pageTabs.forEach(function (t) {
                        if (!victim && !t.pinned && t.id !== activeTab) victim = t;
                    });
                    if (victim) closeTab(victim.id);
                }

                showTab(addTab(label, url, false));
            }

            /*
             * Kéo thả đổi chỗ tab.
             *
             * Tab GHIM (Bán hàng, Quản lý giao dịch thanh toán) đứng yên ở đầu:
             * đó là hai chỗ bấm nhiều nhất, vị trí phải cố định để bấm theo trí
             * nhớ chứ không phải nhìn tìm.
             */
            function moveTab(dragId, dropId) {
                if (!dragId || dragId === dropId) return;

                var from = tabIndex(dragId);
                if (from < 0 || pageTabs[from].pinned) return;

                var moved = pageTabs.splice(from, 1)[0];
                var min = pinnedCount();
                var to = dropId === SALES_TAB ? min : tabIndex(dropId);
                if (to < 0) to = pageTabs.length;
                if (to < min) to = min;

                pageTabs.splice(to, 0, moved);
                renderTabs();
            }

            function tabNode(id, label, pinned) {
                var el = document.createElement('div');
                el.className = 'pos-page-tab'
                    + (activeTab === id ? ' is-active' : '')
                    + (pinned ? ' pos-page-tab--pinned' : '');
                el.setAttribute('data-tab-id', id);
                el.setAttribute('title', pinned
                    ? label + ' (tab cố định)'
                    : label + ' — kéo để đổi chỗ');

                if (!pinned) el.setAttribute('draggable', 'true');

                var text = document.createElement('span');
                text.className = 'pos-page-tab__label';
                text.textContent = label;
                el.appendChild(text);

                if (!pinned) {
                    var close = document.createElement('button');
                    close.type = 'button';
                    close.className = 'pos-page-tab__close';
                    close.setAttribute('data-tab-close', id);
                    close.setAttribute('title', 'Đóng ' + label);
                    close.textContent = '×';
                    el.appendChild(close);
                }

                return el;
            }

            function renderTabs() {
                if (!tabsEnabled()) return;

                tabStrip.innerHTML = '';
                tabStrip.appendChild(tabNode(SALES_TAB, 'Bán hàng', true));
                pageTabs.forEach(function (t) {
                    tabStrip.appendChild(tabNode(t.id, t.label, t.pinned));
                });

                /* Chỉ còn tab ghim thì không có gì để đóng. */
                var closable = 0;
                pageTabs.forEach(function (t) { if (!t.pinned) closable++; });
                if (tabCloseAll) {
                    tabCloseAll.style.display = closable > 0 ? '' : 'none';
                }
            }

            if (tabsEnabled()) {
                document.body.classList.add('pos-has-page-tabs');

                /*
                 * Tab GHIM mở sẵn theo yêu cầu vận hành: màn đối chiếu giao dịch
                 * ngân hàng phải luôn ở đó, không phải vào menu tìm. Khung chỉ
                 * nạp khi bấm vào lần đầu (ensureFrame).
                 */
                var pinnedUrl = String(tabBar.getAttribute('data-pinned-url') || '').trim();
                var pinnedLabel = String(tabBar.getAttribute('data-pinned-label') || '').trim()
                    || 'Giao dịch thanh toán';

                if (pinnedUrl !== '') {
                    try {
                        var pinnedFull = new URL(pinnedUrl, window.location.origin);
                        pinnedFull.searchParams.set('compact_embed', '1');
                        addTab(pinnedLabel, pinnedFull.toString(), true);
                    } catch (error) {
                        addTab(pinnedLabel, pinnedUrl, true);
                    }
                }

                renderTabs();

                tabStrip.addEventListener('click', function (event) {
                    var closeBtn = event.target.closest('[data-tab-close]');
                    if (closeBtn) {
                        event.stopPropagation();
                        closeTab(closeBtn.getAttribute('data-tab-close'));
                        return;
                    }

                    var el = event.target.closest('[data-tab-id]');
                    if (!el) return;

                    var id = el.getAttribute('data-tab-id');
                    id === SALES_TAB ? showSales() : showTab(findTab(id));
                });

                /* Nút giữa chuột đóng tab — nếp quen từ trình duyệt. */
                tabStrip.addEventListener('auxclick', function (event) {
                    if (event.button !== 1) return;
                    var el = event.target.closest('[data-tab-id]');
                    if (!el) return;
                    event.preventDefault();
                    closeTab(el.getAttribute('data-tab-id'));
                });

                /* ── Kéo thả đổi chỗ ─────────────────────────────────────── */
                tabStrip.addEventListener('dragstart', function (event) {
                    var el = event.target.closest('[data-tab-id]');
                    if (!el || el.getAttribute('draggable') !== 'true') return;

                    dragTabId = el.getAttribute('data-tab-id');
                    el.classList.add('is-dragging');
                    try {
                        event.dataTransfer.effectAllowed = 'move';
                        /* Firefox không bắn drop nếu dataTransfer rỗng. */
                        event.dataTransfer.setData('text/plain', dragTabId);
                    } catch (error) {}
                });

                tabStrip.addEventListener('dragover', function (event) {
                    if (!dragTabId) return;
                    event.preventDefault();   /* thiếu dòng này là không drop được */
                    try { event.dataTransfer.dropEffect = 'move'; } catch (error) {}
                });

                tabStrip.addEventListener('drop', function (event) {
                    if (!dragTabId) return;
                    event.preventDefault();

                    var el = event.target.closest('[data-tab-id]');
                    moveTab(dragTabId, el ? el.getAttribute('data-tab-id') : null);
                    dragTabId = null;
                });

                tabStrip.addEventListener('dragend', function () {
                    dragTabId = null;
                    Array.prototype.forEach.call(
                        tabStrip.querySelectorAll('.is-dragging'),
                        function (el) { el.classList.remove('is-dragging'); }
                    );
                });

                if (tabCloseAll) {
                    tabCloseAll.addEventListener('click', function () {
                        var doomed = [];
                        pageTabs.forEach(function (t) { if (!t.pinned) doomed.push(t.id); });
                        doomed.forEach(closeTab);

                        /* Đóng cả tab đang xem thì phải về đâu đó. */
                        if (activeTab !== SALES_TAB && !findTab(activeTab)) showSales();
                    });
                }
            }

            function openModal(title, url, source) {
                var normalizedUrl = String(url || '').trim();
                if (!normalizedUrl || normalizedUrl === '#') {
                    return;
                }

                try {
                    var iframeUrl = new URL(normalizedUrl, window.location.origin);
                    iframeUrl.searchParams.set('compact_embed', '1');
                    normalizedUrl = iframeUrl.toString();
                } catch (error) {}

                var pageLabel = String(title || '').trim() || 'Tiện ích';

                if (tabsEnabled()) {
                    /* Trang đã mở sẵn thì nhảy về đúng tab đó, không tải lại. */
                    openTab(pageLabel, normalizedUrl);
                } else {
                    titleNode.textContent = pageLabel;
                    loading.style.display = 'flex';
                    iframe.src = normalizedUrl;
                    modal.style.display = 'flex';
                    document.body.style.overflow = 'hidden';
                }

                /*
                 * GHI NHẬN Ở ĐÂY — PHỄU DUY NHẤT.
                 *
                 * Trang tiện ích mở được từ hai đường: nút trong Alpine ("Khách
                 * mua hôm nay") và menu (thuộc tính data-compact-page-trigger).
                 * Cả hai đều đổ về hàm này. Ghi ở từng nút thì thêm nút mới là
                 * quên, ghi ở đây thì không bỏ sót đường nào.
                 *
                 * Chỉ đẩy vào bộ đệm, không gọi mạng — xem pos-activity-beacon.js.
                 */
                if (window.tgsPosActivity) {
                    var slug = '';
                    try {
                        slug = new URL(normalizedUrl, window.location.origin).pathname
                            .replace(/\/+$/, '').split('/').pop();
                    } catch (e) {}

                    /*
                     * `source` do CHỖ GỌI truyền vào: nút nào trên màn bán hàng,
                     * hay từ menu. Không suy ra được từ url — cùng một trang mở
                     * được từ mấy đường khác nhau, mà đúng cái đó mới là hành vi
                     * cần đo. Không ai truyền thì mặc định là menu.
                     */
                    window.tgsPosActivity.push(
                        COMPACT_PAGE_EVENT[slug] || 'page_open', {
                            page: slug || 'tien-ich',
                            source: String(source || 'menu')
                        }
                    );
                }
            }

            /*
             * "Quay lại bán hàng" / Esc = chuyển sang TAB BÁN HÀNG.
             *
             * Không huỷ tab nào: bán một đơn rồi quay lại báo cáo đang dở là
             * việc thường ngày ở quầy. Muốn dọn thì bấm ✕ trên từng tab.
             */
            function closeModal() {
                if (tabsEnabled()) {
                    showSales();
                    return;
                }

                modal.style.display = 'none';
                loading.style.display = 'none';
                iframe.src = 'about:blank';
                document.body.style.overflow = '';
            }

            function closeCompactMenuGroups() {
                document.querySelectorAll('.pos-compact-menu__group.is-open').forEach(function(openGroup) {
                    openGroup.classList.remove('is-open');
                    var openToggle = openGroup.querySelector('.pos-compact-menu__group-toggle');
                    if (openToggle) {
                        openToggle.setAttribute('aria-expanded', 'false');
                    }
                    var openPanel = openGroup.querySelector('.pos-compact-menu__group-items--mega');
                    if (openPanel) {
                        openPanel.style.left = '';
                        openPanel.style.right = '';
                    }
                });
            }

            /*
             * Canh panel MEGA (Báo cáo…) cho luôn NẰM GỌN trong màn hình.
             *
             * CSS neo panel theo nút, mà nút thì trôi trái/phải tuỳ độ rộng thanh menu
             * → cứ bị tràn một mép. Ở đây đo thẳng: đặt panel canh phải nút như mong muốn,
             * rồi KẸP lại trong [lề trái, mép phải − lề] của viewport. Không còn tràn dù
             * panel bao rộng hay nút nằm đâu.
             */
            function positionMegaPanel(group) {
                var panel = group.querySelector('.pos-compact-menu__group-items--mega');
                if (!panel) {
                    return;
                }
                panel.style.left = '';
                panel.style.right = '';
                var margin = 12;
                var groupRect = group.getBoundingClientRect();
                var panelWidth = panel.offsetWidth;
                var vw = document.documentElement.clientWidth;
                var desiredLeft = groupRect.right - panelWidth; // ý muốn: canh phải nút (right:0)
                var maxLeft = vw - panelWidth - margin;
                if (maxLeft < margin) {
                    maxLeft = margin; // panel rộng hơn cả màn hình: ghim sát lề trái
                }
                var left = Math.min(Math.max(desiredLeft, margin), maxLeft);
                panel.style.left = (left - groupRect.left) + 'px';
                panel.style.right = 'auto';
            }

            document.addEventListener('click', function(event) {
                var groupToggle = event.target.closest('.pos-compact-menu__group-toggle');
                if (groupToggle) {
                    event.preventDefault();
                    var group = groupToggle.closest('[data-compact-menu-group]');
                    if (!group) {
                        return;
                    }

                    var wasOpen = group.classList.contains('is-open');
                    closeCompactMenuGroups();

                    if (!wasOpen) {
                        group.classList.add('is-open');
                        groupToggle.setAttribute('aria-expanded', 'true');
                        positionMegaPanel(group);
                    }
                    return;
                }

                if (!event.target.closest('.pos-compact-menu__group')) {
                    closeCompactMenuGroups();
                }

                var trigger = event.target.closest('[data-compact-page-trigger]');
                if (trigger) {
                    event.preventDefault();
                    closeCompactMenuGroups();
                    openModal(trigger.dataset.modalTitle, trigger.dataset.modalUrl, 'menu');
                    return;
                }

                var closeTrigger = event.target.closest('[data-compact-page-close]');
                if (closeTrigger) {
                    event.preventDefault();
                    closeModal();
                }
            });

            /*
             * Đang mở một trang tiện ích hay không.
             *
             * Máy bàn dùng TAB (class .pos-tab-viewing), màn chạm dùng hộp
             * thoại. Chỉ hỏi hộp thoại thì trên máy bàn Esc mất tác dụng —
             * hộp thoại có bao giờ hiện đâu.
             */
            function pageViewOpen() {
                return document.body.classList.contains('pos-tab-viewing')
                    || modal.style.display !== 'none';
            }

            document.addEventListener('keydown', function(event) {
                if (event.key === 'Escape') {
                    closeCompactMenuGroups();
                    if (pageViewOpen()) {
                        closeModal();
                    }
                }
            });

            /*
             * Esc bấm khi con trỏ đang ở TRONG iframe không đến được đây — phím
             * chỉ tới document đang giữ con trỏ. Trang con chuyển ra bằng
             * postMessage; xem pos-layout-common.php.
             */
            window.addEventListener('message', function(event) {
                if (event.origin !== window.location.origin) return;
                if (!event.data || event.data.type !== 'tgs_pos_close_page_modal') return;
                if (pageViewOpen()) closeModal();
            });

            /*
             * Trang Cài đặt (chạy trong iframe) lưu xong sẽ bắn sự kiện này.
             * Đóng hộp thoại Cài đặt rồi nhờ Alpine mở modal XÁC NHẬN chung của
             * POS thông báo "đã lưu" — bấm Xác nhận hay Hủy đều tải lại màn POS
             * để tên cửa hàng / số điện thoại / giờ mở áp dụng ngay.
             */
            window.addEventListener('message', function(event) {
                if (event.origin !== window.location.origin) return;
                if (!event.data || event.data.type !== 'tgs_pos_settings_saved') return;
                closeModal();
                window.dispatchEvent(new CustomEvent('tgs-pos-settings-saved'));
            });


            iframe.addEventListener('load', function() {
                loading.style.display = 'none';
            });

            /*
             * ─── MỞ MODAL TỪ CHỖ KHÁC ───────────────────────────────────
             *
             * Menu mở modal bằng thuộc tính trên thẻ HTML. Nút "Khách mua hôm
             * nay" nằm trong Alpine nên không có thẻ để gắn — expose ra đây để
             * cả hai dùng CHUNG một hàm, thay vì viết bản mở modal thứ hai rồi
             * hai bản lệch nhau.
             */
            window.tgsPosOpenPageModal = function(title, url, source) {
                closeCompactMenuGroups();
                openModal(title, url, source);
            };

            /*
             * ─── IFRAME NÓI CHUYỆN NGƯỢC VỀ POS ─────────────────────────
             *
             * Trang Đơn hàng chạy trong iframe, bấm "Bán tiếp" ở đó phải đóng
             * modal và điền khách vào màn bán hàng bên ngoài. Dùng postMessage
             * chứ không thò tay vào window.parent: cùng origin nên cả hai đều
             * chạy, nhưng postMessage có một cửa vào duy nhất, kiểm tra được
             * nguồn gốc, và không phụ thuộc vào tên biến bên trong POS.
             */
            window.addEventListener('message', function(event) {
                if (event.origin !== window.location.origin) {
                    return;
                }

                var data = event.data || {};

                // Trang con (iframe) yêu cầu MỞ MỘT TRANG THÀNH TAB POS mới
                // (vd nút "Tạo phiếu nộp ngân hàng" ở Quản lý quỹ). Dùng lại hàm
                // mở tab/modal chung để không lệch hành vi với menu.
                if (data.type === 'tgs_pos_open_page' && data.url) {
                    if (typeof window.tgsPosOpenPageModal === 'function') {
                        window.tgsPosOpenPageModal(data.title || 'Trang', data.url, 'menu');
                    }
                    return;
                }

                // Màn Đơn hàng chuyển một phiếu hoàn sang để đối trừ
                if (data.type === 'tgs_pos_exchange_start') {
                    closeModal();
                    window.dispatchEvent(new CustomEvent('tgs-pos-exchange-start', {
                        detail: data.payload || {},
                    }));
                    return;
                }

                if (data.type !== 'tgs_pos_sell_next') {
                    return;
                }

                closeModal();

                /*
                 * Bắn CustomEvent để Alpine tự nghe, KHÔNG với tay vào
                 * document.body._x_dataStack — đó là biến nội bộ của Alpine,
                 * bản sau đổi tên là hỏng mà không có gì báo.
                 */
                window.dispatchEvent(new CustomEvent('tgs-pos-sell-next', {
                    detail: data.customer || {},
                }));
            });

        }

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', initCompactPageModal, {
                once: true
            });
        } else {
            initCompactPageModal();
        }
    })();
    </script>

    <?php wp_footer(); ?>

    <!-- Service Worker Registration -->
    <script>
    if ('serviceWorker' in navigator) {
        navigator.serviceWorker.register('<?php echo esc_url(TMDPOS_PLUGIN_URL . 'pos-sw.js'); ?>')
            .catch(function(err) {
                console.log('SW registration failed:', err);
            });
    }
    </script>
</body>

</html>
