<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Link trang "Báo cáo so sánh HTSOFT" của chính shop đang đăng nhập.
 *
 * Truyền sẵn mã shop để trang tự lọc đúng shop đó; phiên quét thì để trống,
 * trang sẽ tự mở phiên gần nhất. Trang nằm ở wp-admin của chính site này nên
 * admin_url() đã trỏ đúng, không cần biết domain shop.
 */
if (!function_exists('tgs_pos_get_recon_report_url')) {
    function tgs_pos_get_recon_report_url()
    {
        global $wpdb;

        $url = admin_url('admin.php?page=tgs-shop-management&view=htsoft-compare-report');
        $blog_id = get_current_blog_id();

        // Cache theo blog_id: nếu có luồng nào switch_to_blog rồi gọi lại, cache
        // dùng chung sẽ gắn nhầm mã shop khác vào link.
        static $codes = array();

        if (!array_key_exists($blog_id, $codes)) {
            $codes[$blog_id] = '';
            if (is_multisite()) {
                $has_column = $wpdb->get_var(
                    $wpdb->prepare("SHOW COLUMNS FROM `{$wpdb->blogs}` LIKE %s", 'tgs_site_code')
                );
                if ($has_column) {
                    $codes[$blog_id] = (string) $wpdb->get_var($wpdb->prepare(
                        "SELECT tgs_site_code FROM {$wpdb->blogs} WHERE blog_id = %d",
                        $blog_id
                    ));
                }
            }
        }

        if ($codes[$blog_id] !== '') {
            $url = add_query_arg('shop', rawurlencode($codes[$blog_id]), $url);
        }

        return $url;
    }
}

if (!function_exists('tgs_pos_get_sidebar_items')) {
    function tgs_pos_get_sidebar_items()
    {
        return [
            [
                'section' => 'Bán hàng',
                'items' => [
                    ['key' => 'pos', 'label' => 'Bán hàng', 'url' => home_url('pos'), 'icon' => 'shopping-bag'],
                    ['key' => 'dashboard', 'label' => 'Tổng quan', 'url' => home_url('pos-dashboard'), 'icon' => 'chart'],
                    // Mở tab mới thay vì modal: shop cần vừa xem chênh lệch vừa
                    // tra cứu trên POS, đóng modal là mất chỗ đang đọc dở.
                    [
                        'key' => 'htsoft_recon',
                        'label' => 'Giải trình chênh lệch',
                        'url' => tgs_pos_get_recon_report_url(),
                        'icon' => 'git-compare',
                        'external' => true,
                        'highlight' => true,
                    ],
                    ['key' => 'training', 'label' => 'Đào tạo', 'url' => home_url('pos-training'), 'icon' => 'book-open'],
                    ['key' => 'orders', 'label' => 'Đơn hàng', 'url' => home_url('pos-orders'), 'icon' => 'receipt'],
                    ['key' => 'customers', 'label' => 'Khách hàng', 'url' => home_url('pos-customers'), 'icon' => 'users'],
                    ['key' => 'return_history', 'label' => 'Hoàn hàng', 'url' => home_url('pos-return-history'), 'icon' => 'rotate-left'],
                ],
            ],
            [
                'section' => 'Kho vận',
                'items' => [
                    ['key' => 'expiring', 'label' => 'Tồn kho', 'url' => home_url('pos-expiring'), 'icon' => 'calendar-alert'],
                    ['key' => 'internal_transfers', 'label' => 'Phiếu nội bộ', 'url' => home_url('pos-internal-transfers'), 'icon' => 'swap'],
                    ['key' => 'transfer_request', 'label' => 'Đề nghị điều chuyển', 'url' => home_url('pos-transfer-request'), 'icon' => 'swap'],
                ],
            ],
            [
                'section' => 'Vận hành',
                'items' => [
                    ['key' => 'stock_max_existing', 'label' => 'Đăng ký max hàng có sẵn', 'url' => home_url('pos-stock-max-existing'), 'icon' => 'layers'],
                    ['key' => 'stock_max_new', 'label' => 'Đăng ký max hàng mới', 'url' => home_url('pos-stock-max-new'), 'icon' => 'spark-box'],
                    ['key' => 'selling_policies', 'label' => 'Chính sách bán hàng', 'url' => home_url('pos-selling-policies'), 'icon' => 'shield-doc'],
                    ['key' => 'viettel_tax', 'label' => 'Gửi thuế', 'url' => home_url('pos-viettel-tax'), 'icon' => 'paper-plane'],
                    ['key' => 'settings', 'label' => 'Cài đặt', 'url' => home_url('pos-settings'), 'icon' => 'settings'],
                ],
            ],
        ];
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
            case 'git-compare':
                return '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M6.5 8.75a2 2 0 1 0 0-4 2 2 0 0 0 0 4Zm0 0v10.5m11-1a2 2 0 1 0 0 4 2 2 0 0 0 0-4Zm0 0V8.5a2.5 2.5 0 0 0-2.5-2.5h-2.75m0 0 2-2m-2 2 2 2" />';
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

/* Menu cần shop chú ý (giải trình chênh lệch). Nhấp nháy nhẹ bằng viền + nền
   ấm, không đổi chữ, để nhân viên nhìn màn hình cả ca không bị mỏi mắt. */
.sidebar-menu-link.is-blinking {
    background: #FFF7ED;
    box-shadow: inset 0 0 0 1px #FDBA74;
    animation: tgsPosBlink 1.8s ease-in-out infinite;
}

.sidebar-menu-link.is-blinking .sidebar-menu-icon {
    color: #EA580C;
}

@keyframes tgsPosBlink {
    0%, 100% {
        background: #FFF7ED;
        box-shadow: inset 0 0 0 1px #FDBA74;
    }
    50% {
        background: #FFEDD5;
        box-shadow: inset 0 0 0 1px #F97316, 0 0 0 3px rgba(249, 115, 22, 0.18);
    }
}

@media (prefers-reduced-motion: reduce) {
    .sidebar-menu-link.is-blinking {
        animation: none;
    }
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
                $is_external = !empty($item['external']);
                $classes = 'sidebar-menu-link';
                $classes .= $is_active ? ' is-active' : '';
                $classes .= !empty($item['highlight']) ? ' is-blinking' : '';
                ?>
                <a class="<?php echo esc_attr($classes); ?>" href="<?php echo esc_url($item['url']); ?>"
                    <?php echo $is_external ? 'target="_blank" rel="noopener"' : ''; ?>>
                    <svg class="sidebar-menu-icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"
                        stroke="currentColor" aria-hidden="true">
                        <?php echo tgs_pos_render_sidebar_icon($item['icon'] ?? ''); ?>
                    </svg>
                    <span class="sidebar-menu-text"><?php echo esc_html($item['label']); ?></span>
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
