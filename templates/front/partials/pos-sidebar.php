<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * NHÓM "QUỸ TIỀN" — TẠM ẨN Ở BẢN NÀY.
 *
 * Bật lại cho tất cả:  add_filter('tgs_pos_money_section_enabled', '__return_true');
 * Bật lại vĩnh viễn:   đổi false thành true ở dòng dưới.
 *
 * Ẩn bằng công tắc chứ không xoá code: các trang pos-money-transfer,
 * pos-cash-fund vẫn còn nguyên và vẫn vào được bằng URL. Xoá menu rồi xoá luôn
 * trang là lúc cần lấy lại phải dựng lại từ đầu.
 */
if (!function_exists('tgs_pos_money_section_enabled')) {
    function tgs_pos_money_section_enabled()
    {
        return (bool) apply_filters('tgs_pos_money_section_enabled', false);
    }
}

/**
 * [2026-12-31 Võ Hoàng] Mục "Hộp thư và đối soát" (màn React /pos/local-sync): chỉ quản trị shop (manage_options) / quản trị mạng — đúng
 * quyền REST TGS_POS_Local_Outbox::can_manage — và chỉ ở shop đang `local` hoặc đã có bảng hộp thư (từng chạy local, còn việc gửi). (đóng góp)
 */
if (!function_exists('tgs_pos_local_sync_menu_visible')) {
    function tgs_pos_local_sync_menu_visible()
    {
        if (!class_exists('TGS_POS_Local_Api') || !(current_user_can('manage_options') || is_super_admin())) {
            return false;
        }
        return TGS_POS_Local_Api::is_local() || TGS_POS_Local_Api::has_table('outbox');
    }
}

if (!function_exists('tgs_pos_get_sidebar_items')) {
    function tgs_pos_get_sidebar_items()
    {
        $groups = [
            [
                'section' => 'Bán hàng',
                'items' => [
                    ['key' => 'pos', 'label' => 'Bán hàng', 'url' => home_url('pos'), 'icon' => 'shopping-bag'],
                    ['key' => 'dashboard', 'label' => 'Tổng quan', 'url' => home_url('pos-dashboard'), 'icon' => 'chart'],
                    ['key' => 'activity_log', 'label' => 'Nhật ký hoạt động', 'url' => home_url('pos-activity-log'), 'icon' => 'chart'],
                    ['key' => 'training', 'label' => 'Đào tạo', 'url' => home_url('pos-training'), 'icon' => 'book-open'],
                    ['key' => 'orders', 'label' => 'Đơn hàng', 'url' => home_url('pos-orders'), 'icon' => 'receipt'],
                    // [2026-12-10 Võ Hoàng] chốt 10/12: bỏ tính năng giao hàng NT-BH-073 — bỏ mục \"Đơn giao\" (đóng góp)
                    ['key' => 'customers', 'label' => 'Khách hàng', 'url' => home_url('pos-customers'), 'icon' => 'users'],
                    ['key' => 'return_history', 'label' => 'Hoàn hàng', 'url' => home_url('pos-return-history'), 'icon' => 'rotate-left'],
                ],
            ],
            [
                'section' => 'Kho vận',
                'items' => [
                    ['key' => 'expiring', 'label' => 'Tồn kho', 'url' => home_url('pos-expiring'), 'icon' => 'calendar-alert'],
                    // [2026-12-02 Võ Hoàng] "Phiếu nội bộ" + "Đề nghị điều chuyển" gộp thành một mục "Chuyển kho" (màn React theo luồng); trang
                    // pos-transfer-request vẫn mở được (máy bán chuyển sang màn gộp) (đóng góp)
                    // [2026-12-02 Võ Hoàng] Đổi tên "Chuyển kho" → "Phiếu chuyển kho"; thứ tự nhóm CHUYỂN KHO: Phiếu chuyển kho → Phiếu xuất
                    // điều chỉnh → Nhật ký thay đổi (menu gọn đi theo thứ tự này) (đóng góp)
                    ['key' => 'internal_transfers', 'label' => 'Phiếu chuyển kho', 'url' => home_url('pos-internal-transfers'), 'icon' => 'swap'],
                    ['key' => 'adjustment_export', 'label' => 'Xuất điều chỉnh', 'url' => home_url('pos-adjustment-export'), 'icon' => 'arrow-up-box'],
                    ['key' => 'transfer_log', 'label' => 'Nhật ký chuyển kho', 'url' => home_url('pos-internal-transfers') . '#nhat-ky', 'icon' => 'chart'],
                ],
            ],
            [
                // Tiền bạc tách hẳn khỏi kho vận: hai việc khác nhau hoàn toàn,
                // người làm quỹ không đi tìm nó trong menu phiếu kho.
                'key' => 'fund',
                'section' => 'Quỹ tiền',
                'items' => [
                    /*
                     * "Quản lý quỹ" chỉ hiện khi công tắc sổ quỹ đang bật. Bản
                     * này thu đúng tiền bill, không nợ không thối nên shop
                     * không giữ két — xem tgs_pos_cash_fund_enabled() để bật lại.
                     *
                     * 'highlight' => menu nhấp nháy. Chỉ dùng cho tính năng mới
                     * mà shop chưa có thói quen vào; bỏ cờ này khi đã quen.
                     */
                    ...(function_exists('tgs_pos_cash_fund_enabled') && tgs_pos_cash_fund_enabled()
                        ? [['key' => 'cash_fund', 'label' => 'Quản lý quỹ', 'url' => home_url('pos-cash-fund'), 'icon' => 'safe', 'highlight' => true]]
                        : []),
                    // Chuyển quỹ giữ lại: nghiệp vụ nộp tiền cuối ngày, không
                    // phụ thuộc việc có theo dõi két hay không.
                    ['key' => 'money_transfer', 'label' => 'Phiếu chuyển tiền', 'url' => home_url('pos-money-transfer'), 'icon' => 'bank'],
                ],
            ],
            [
                'section' => 'Báo cáo',
                'items' => [
                    ['key' => 'stock_report', 'label' => 'Báo cáo tồn kho', 'url' => home_url('pos-stock-report'), 'icon' => 'layers'],
                    ['key' => 'stock_ledger', 'label' => 'Sổ kho theo mặt hàng', 'url' => home_url('pos-stock-ledger'), 'icon' => 'book-open'],
                    ['key' => 'stock_card', 'label' => 'Thẻ kho chi tiết', 'url' => home_url('pos-stock-card'), 'icon' => 'file-text'],
                    ['key' => 'internal_transfer_report', 'label' => 'Báo cáo chuyển kho nội bộ', 'url' => home_url('pos-internal-transfer-report'), 'icon' => 'swap'],
                    ['key' => 'cskh_log', 'label' => 'Sổ chăm sóc khách hàng', 'url' => home_url('pos-cskh-log'), 'icon' => 'users'],
                    /*
                     * Tra khách XUYÊN SHOP — khác Sổ chăm sóc khách hàng ở trên,
                     * cái đó chỉ có khách của shop mình.
                     */
                    ['key' => 'customer_lookup', 'label' => 'Tra cứu lịch sử toàn quốc', 'url' => home_url('pos-customer-lookup'), 'icon' => 'users'],
                    ['key' => 'sales_report', 'label' => 'Báo cáo bán hàng', 'url' => home_url('pos-sales-report'), 'icon' => 'receipt'],
                    ['key' => 'sales_summary', 'label' => 'Tổng hợp bán hàng', 'url' => home_url('pos-sales-summary'), 'icon' => 'chart'],
                    ['key' => 'sales_collection_report', 'label' => 'Báo cáo thu tiền bán hàng', 'url' => home_url('pos-sales-collection-report'), 'icon' => 'receipt'],
                    ['key' => 'category_sales_report', 'label' => 'Bán hàng theo danh mục', 'url' => home_url('pos-category-sales-report'), 'icon' => 'chart'],
                    ['key' => 'daily_sales_report', 'label' => 'Doanh số theo ngày', 'url' => home_url('pos-daily-sales-report'), 'icon' => 'chart'],
                    /*
                     * Quản lý giao dịch thanh toán VietinBank MAP — liệt kê GD theo
                     * khoảng ngày + phân trang. Tái sử dụng wrapper API của plugin
                     * thanh-toan-chuyen-khoan.
                     */
                    ['key' => 'vtb_transactions', 'label' => 'Quản lý giao dịch thanh toán', 'url' => home_url('pos-vietinbank-transactions'), 'icon' => 'bank'],
                ],
            ],
            [
                'section' => 'Vận hành',
                'items' => [
                    ['key' => 'stock_max_existing', 'label' => 'Đăng ký max hàng có sẵn', 'url' => home_url('pos-stock-max-existing'), 'icon' => 'layers'],
                    ['key' => 'stock_max_new', 'label' => 'Đăng ký max hàng mới', 'url' => home_url('pos-stock-max-new'), 'icon' => 'spark-box'],
                    // Thứ tự mã + tên kệ riêng của shop -> màn Kiểm hàng điện thoại xếp theo đường đi kiểm
                    ['key' => 'shelf_layout', 'label' => 'Sắp xếp kệ kiểm kho', 'url' => home_url('pos-shelf-layout'), 'icon' => 'layers'],
                    ['key' => 'selling_policies', 'label' => 'Chính sách bán hàng', 'url' => home_url('pos-selling-policies'), 'icon' => 'shield-doc'],
                    /*
                     * Ở layout gọn, mục này được ĐẨY RA làm menu riêng trên
                     * thanh trên cùng — xem $compact_promoted_keys trong
                     * pos-layout-tailwind.php. Hoá đơn chưa gửi được mà nằm im
                     * hai ngày là chuyện thuế, không phải chuyện "thiết lập";
                     * chôn nó trong menu con thì không ai mở ra xem.
                     */
                    ['key' => 'viettel_tax', 'label' => 'Kiểm tra gửi thuế', 'url' => home_url('pos-viettel-tax'), 'icon' => 'paper-plane'],
                    // Không trỏ tới trang nào: JS của tgs-pos-qr-modal bắt đúng
                    // chuỗi '#tgs-qr-config' này rồi mở modal khai báo QR ngay
                    // tại chỗ. Xem TGS_POS_QR_Frontend::MENU_SENTINEL.
                    ['key' => 'qr_config', 'label' => 'Cấu hình QR và bill bán hàng', 'url' => '#tgs-qr-config', 'icon' => 'qr'],
                    ['key' => 'shop_theme', 'label' => 'Giao diện bán hàng', 'url' => home_url('pos-shop-theme'), 'icon' => 'spark-box'],
                    /*
                     * Bật/tắt luồng bán hàng có hình ảnh cho MÁY BÀN.
                     *
                     * 'navigate' => true: mục này KHÔNG mở trong hộp thoại như
                     * các mục khác. Nó đổi cấu hình rồi quay lại màn bán hàng —
                     * mở trong hộp thoại thì thành màn bán hàng lồng trong màn
                     * bán hàng.
                     *
                     * Nhãn đổi theo trạng thái, xem TGS_POS_Mobile_V2::toggle_label().
                     */
                    ...(class_exists('TGS_POS_Mobile_V2')
                        ? [[
                            'key'      => 'touch_mode',
                            'label'    => TGS_POS_Mobile_V2::toggle_label(),
                            'url'      => TGS_POS_Mobile_V2::toggle_url(),
                            'icon'     => 'spark-box',
                            'navigate' => true,
                        ]]
                        : []),
                    // [2026-12-31 Võ Hoàng] shop chế độ local: hộp thư đi gửi kế toán + đối soát đêm + phiếu BH10 bán quá tồn (đóng góp)
                    ...(tgs_pos_local_sync_menu_visible()
                        ? [['key' => 'local_sync', 'label' => 'Hộp thư và đối soát', 'url' => home_url('pos/local-sync'), 'icon' => 'paper-plane']]
                        : []),
                    ['key' => 'settings', 'label' => 'Cài đặt', 'url' => home_url('pos-settings'), 'icon' => 'settings'],
                ],
            ],
        ];

        // Lọc theo KHOÁ nhóm, không lọc theo nhãn: đổi chữ "Quỹ tiền" thành gì
        // khác là bộ lọc theo nhãn im lặng hết tác dụng.
        if (!tgs_pos_money_section_enabled()) {
            $groups = array_values(array_filter($groups, function ($group) {
                return ($group['key'] ?? '') !== 'fund';
            }));
        }

        return $groups;
    }
}

if (!function_exists('tgs_pos_render_sidebar_icon')) {
    function tgs_pos_render_sidebar_icon($icon)
    {
        switch ($icon) {
            case 'shopping-bag':
                return '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M4.75 7.75h14.5l-1.1 9.35a2 2 0 0 1-1.98 1.77H7.83a2 2 0 0 1-1.98-1.77L4.75 7.75Zm4-1.25V5.75a3.25 3.25 0 1 1 6.5 0v.75" />';
            case 'chart':
                return '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M4 19.25h16M7.25 16V10.5m4.75 5.5V6.75M16.75 16v-3.5" />';
            case 'receipt':
                return '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M7 4.75h10a1 1 0 0 1 1 1v12.5l-2-1.25-2 1.25-2-1.25-2 1.25-2-1.25-2 1.25V5.75a1 1 0 0 1 1-1Zm2.25 4h5.5m-5.5 3h5.5" />';
            case 'users':
                return '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M15.5 18.25a4.75 4.75 0 0 0-9.5 0M10.75 11a2.75 2.75 0 1 0 0-5.5 2.75 2.75 0 0 0 0 5.5Zm7.5 6.5a3.75 3.75 0 0 0-3-3.67M16.75 10a2.25 2.25 0 1 0 0-4.5" />';
            case 'rotate-left':
                return '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M6.25 8.5H3.75v-2.5M4 8.25a7 7 0 1 1-1 4.5" />';
            case 'arrow-down-box':
                return '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M8.25 10.75 12 14.5l3.75-3.75M12 5.5v8.75M5.75 19h12.5a1.25 1.25 0 0 0 1.25-1.25V6.25A1.25 1.25 0 0 0 18.25 5H5.75A1.25 1.25 0 0 0 4.5 6.25v11.5A1.25 1.25 0 0 0 5.75 19Z" />';
            case 'arrow-up-box':
                return '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m8.25 10.25 3.75-3.75 3.75 3.75M12 15.5V6.75M5.75 19h12.5a1.25 1.25 0 0 0 1.25-1.25V6.25A1.25 1.25 0 0 0 18.25 5H5.75A1.25 1.25 0 0 0 4.5 6.25v11.5A1.25 1.25 0 0 0 5.75 19Z" />';
            case 'swap':
                return '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M7 7.25h10.5m0 0-2.5-2.5m2.5 2.5-2.5 2.5M17 16.75H6.5m0 0 2.5-2.5m-2.5 2.5 2.5 2.5" />';
            case 'calendar-alert':
                return '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M7.75 4.75v2.5m8.5-2.5v2.5M4.75 9.25h14.5M6.25 6.5h11.5a1.5 1.5 0 0 1 1.5 1.5v9.75a1.5 1.5 0 0 1-1.5 1.5H6.25a1.5 1.5 0 0 1-1.5-1.5V8a1.5 1.5 0 0 1 1.5-1.5Zm5.75 4v3.25m0 2h.01" />';
            case 'layers':
                return '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m12 4.75 7 3.5-7 3.5-7-3.5 7-3.5Zm7 7-7 3.5-7-3.5m14 3.5-7 3.5-7-3.5" />';
            case 'spark-box':
                return '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 4.75 18.5 8v8L12 19.25 5.5 16V8L12 4.75Zm0 4 1 2.25 2.25 1-2.25 1-1 2.25-1-2.25-2.25-1 2.25-1 1-2.25Z" />';
            case 'shield-doc':
                return '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 4.75c1.8 1.35 3.94 2.1 6.2 2.15v4.57c0 3.94-2.36 6.69-6.2 7.78-3.84-1.09-6.2-3.84-6.2-7.78V6.9c2.26-.05 4.4-.8 6.2-2.15Zm-2 5.75h4m-4 3h4" />';
            case 'paper-plane':
                return '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m4.75 11.5 13.5-5.5-3.75 12-3.25-4-4 .75 2-3.25-4.5-1Z" />';
            case 'settings':
                return '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 8.25a3.75 3.75 0 1 1 0 7.5 3.75 3.75 0 0 1 0-7.5Zm7 3.75-.96.56a1.2 1.2 0 0 0-.56 1.36l.2 1.08-1.9 1.1-.78-.8a1.2 1.2 0 0 0-1.34-.26l-1.04.42a1.2 1.2 0 0 0-.76 1.13V18h-2v-1.41a1.2 1.2 0 0 0-.76-1.13l-1.04-.42a1.2 1.2 0 0 0-1.34.26l-.78.8-1.9-1.1.2-1.08a1.2 1.2 0 0 0-.56-1.36L5 12l.96-.56a1.2 1.2 0 0 0 .56-1.36l-.2-1.08 1.9-1.1.78.8a1.2 1.2 0 0 0 1.34.26l1.04-.42a1.2 1.2 0 0 0 .76-1.13V6h2v1.41a1.2 1.2 0 0 0 .76 1.13l1.04.42a1.2 1.2 0 0 0 1.34-.26l.78-.8 1.9 1.1-.2 1.08a1.2 1.2 0 0 0 .56 1.36L19 12Z" />';
            case 'qr':
                return '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M4.75 4.75h4.5v4.5h-4.5v-4.5Zm10 0h4.5v4.5h-4.5v-4.5Zm-10 10h4.5v4.5h-4.5v-4.5Zm10 0h1.75m2.75 0h-1m-3.5 2.5v2m3.5-2h1.75m-1.75 2h-1.75" />';
            case 'safe':
                return '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M5.25 5.25h13.5a1 1 0 0 1 1 1v11.5a1 1 0 0 1-1 1H5.25a1 1 0 0 1-1-1V6.25a1 1 0 0 1 1-1Zm5.5 6.75a2.5 2.5 0 1 0 5 0 2.5 2.5 0 0 0-5 0Zm2.5-2.5V7m0 10v-2.5M7 19v1.25M17 19v1.25" />';
            case 'bank':
                return '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M4.75 9.25 12 5l7.25 4.25M6.5 10.5V17m3.75-6.5V17m3.5-6.5V17m3.75-6.5V17M4.75 19h14.5" />';
            case 'book-open':
                return '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 6.75v12m0-12c-1.5-1.5-3.5-2-5.5-2s-4 .5-5.5 2v12c1.5-1.5 3.5-2 5.5-2s4 .5 5.5 2m0-12c1.5-1.5 3.5-2 5.5-2s4 .5 5.5 2v12c-1.5-1.5-3.5-2-5.5-2s-4 .5-5.5 2" />';
            default:
                return '<circle cx="12" cy="12" r="3.25" stroke-width="1.8" />';
        }
    }
}

if (!function_exists('tgs_pos_render_sidebar')) {
    function tgs_pos_render_sidebar($active_menu = 'pos', $use_alpine = false)
    {
        $is_compact_embed = isset($_GET['compact_embed']) && (string) $_GET['compact_embed'] === '1';
        if ($is_compact_embed) {
            return;
        }

        $logo_url = add_query_arg('ver', TMDPOS_PLUGIN_VERSION, TMDPOS_PLUGIN_URL . 'assets/images/logo.webp');
        $store_name = get_bloginfo('name');
        $store_tagline = get_option('tgs_shop_address', get_bloginfo('description'));
        $logout_url = wp_logout_url(home_url('pos'));

        $aside_attrs = '';
        $close_button_attrs = 'onclick="closeMobileMenu()"';
        if ($use_alpine) {
            $aside_attrs = ' x-cloak x-bind:class="isMobile ? (isMobileMenuOpen ? \'translate-x-0\' : \'-translate-x-full\') : \'translate-x-0\'"';
            $close_button_attrs = 'x-on:click="closeMobileMenu()"';
        }
        ?>
<style>
.sidebar-panel {
    width: 264px;
    min-width: 264px;
    background: #ffffff;
    color: #111827;
    border-right: 1px solid #e5e7eb;
    position: relative;
    z-index: 50;
}

.sidebar-panel a {
    text-decoration: none;
}

.sidebar-logo {
    height: 44px;
}

.sidebar-menu-link {
    display: flex;
    align-items: center;
    justify-content: flex-start;
    gap: 12px;
    padding: 10px 12px;
    border-radius: 12px;
    font-size: 14px;
    font-weight: 600;
    color: #111827;
    transition: background-color 0.18s ease, color 0.18s ease, transform 0.18s ease, box-shadow 0.18s ease;
}

.sidebar-menu-link:hover {
    background: #f9fafb;
    color: #0f172a;
    transform: translateX(2px);
}

.sidebar-menu-link.is-active {
    background: color-mix(in srgb, var(--pos-accent, #2B5BA8) 10%, white);
    color: #0f172a;
    box-shadow: inset 0 0 0 1px color-mix(in srgb, var(--pos-accent, #2B5BA8) 32%, #dbeafe);
}

.sidebar-section-title {
    margin: 0 0 8px;
    font-size: 11px;
    font-weight: 700;
    line-height: 1;
    letter-spacing: 0.12em;
    text-transform: uppercase;
    color: #6b7280;
}

.sidebar-menu-icon {
    width: 18px;
    height: 18px;
    flex: 0 0 18px;
    color: #4b5563;
}

.sidebar-menu-link.is-active .sidebar-menu-icon {
    color: var(--pos-accent, #2B5BA8);
}

.sidebar-menu-text {
    flex: 1 1 auto;
    min-width: 0;
}

.sidebar-mobile-close {
    display: none;
}

/* ── MENU NHẤP NHÁY ──────────────────────────────────────────────────────
   Tính năng mới thì không ai tự tìm vào, phải để nó tự gọi. Nhấp nháy nhẹ
   bằng nền + viền chứ không đổi màu chữ, để menu vẫn đọc được và không
   chói mắt suốt ca bán 8 tiếng. Ai bật "giảm chuyển động" thì đứng yên. */
.sidebar-menu-link.is-highlight {
    animation: sidebar-highlight-pulse 2.4s ease-in-out infinite;
}

.sidebar-menu-link.is-highlight .sidebar-menu-icon {
    color: #b45309;
}

.sidebar-menu-badge {
    flex: 0 0 auto;
    padding: 1px 6px;
    border-radius: 999px;
    background: #f59e0b;
    color: #fff;
    font-size: 9px;
    font-weight: 800;
    letter-spacing: 0.06em;
}

@keyframes sidebar-highlight-pulse {
    0%, 100% {
        background: #fffbeb;
        box-shadow: inset 0 0 0 1px #fde68a;
    }

    50% {
        background: #fef3c7;
        box-shadow: inset 0 0 0 1px #f59e0b;
    }
}

@media (prefers-reduced-motion: reduce) {
    .sidebar-menu-link.is-highlight {
        animation: none;
        background: #fffbeb;
        box-shadow: inset 0 0 0 1px #fde68a;
    }
}

@media (max-width: 1024px) {
    .sidebar-panel {
        position: fixed;
        inset: 0 auto 0 0;
        height: 100vh;
        transform: translateX(-100%);
        transition: transform 0.25s ease;
    }

    .sidebar-panel.open {
        transform: translateX(0);
    }

    .sidebar-mobile-close {
        display: inline-flex;
    }
}
</style>

<aside class="sidebar-panel flex h-screen flex-col overflow-hidden shadow-2xl lg:translate-x-0"
    <?php echo $aside_attrs; ?>>
    <div class="flex items-center justify-center border-b border-gray-200 px-5 py-4">
        <a href="<?php echo esc_url(home_url('pos')); ?>" class="min-w-0 gap-3">
            <img class="sidebar-logo" src="<?php echo esc_url($logo_url); ?>"
                alt="<?php echo esc_attr($store_name); ?>">
            <div class="min-w-0">
                <div class="truncate text-sm text-center font-semibold text-gray-900">
                    <?php echo esc_html($store_name); ?></div>
                <div class="truncate text-xs text-gray-500"><?php echo esc_html($store_tagline); ?></div>
            </div>
        </a>
        <button type="button"
            class="sidebar-mobile-close h-9 w-9 items-center justify-center rounded-xl border border-gray-200 text-gray-500 hover:bg-gray-50 lg:hidden"
            <?php echo $close_button_attrs; ?> aria-label="Đóng menu">
            x
        </button>
    </div>

    <div class="flex-1 overflow-y-auto px-4 py-4" style="padding: 16px!important">
        <?php foreach (tgs_pos_get_sidebar_items() as $group) : ?>
        <div class="mb-5">
            <p class="sidebar-section-title"><?php echo esc_html($group['section']); ?></p>
            <div class="space-y-1">
                <?php foreach ($group['items'] as $item) : ?>
                <?php
                    $is_active = $active_menu === $item['key'];
                    // Đang đứng ở trang đó thì thôi nhấp nháy — đã vào rồi còn gọi nữa làm gì
                    $is_highlight = !empty($item['highlight']) && !$is_active;
                ?>
                <a class="sidebar-menu-link <?php echo $is_active ? 'is-active' : ''; ?> <?php echo $is_highlight ? 'is-highlight' : ''; ?>"
                    href="<?php echo esc_url($item['url']); ?>">
                    <svg class="sidebar-menu-icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"
                        stroke="currentColor" aria-hidden="true">
                        <?php echo tgs_pos_render_sidebar_icon($item['icon'] ?? ''); ?>
                    </svg>
                    <span class="sidebar-menu-text"><?php echo esc_html($item['label']); ?></span>
                    <?php if ($is_highlight) : ?>
                    <span class="sidebar-menu-badge">MỚI</span>
                    <?php endif; ?>
                    <?php if ($is_active) : ?>
                    <span class="inline-flex h-2.5 w-2.5 rounded-full"
                        style="background-color: var(--pos-accent, #2B5BA8);"></span>
                    <?php endif; ?>
                </a>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

    <div class="border-t border-gray-200 px-4 py-4">
        <a class="sidebar-menu-link" href="<?php echo esc_url($logout_url); ?>">
            <svg class="sidebar-menu-icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"
                stroke="currentColor" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                    d="M10.75 7.25V6.5a1.75 1.75 0 0 1 1.75-1.75h4.75A1.75 1.75 0 0 1 19 6.5v11a1.75 1.75 0 0 1-1.75 1.75H12.5a1.75 1.75 0 0 1-1.75-1.75v-.75M14 12H5.75m0 0 2.75-2.75M5.75 12l2.75 2.75" />
            </svg>
            <span class="sidebar-menu-text">Đăng xuất</span>
        </a>
    </div>
</aside>
<?php
    }
}
