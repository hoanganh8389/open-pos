<?php
if (!defined('ABSPATH'))
    exit;

if (!function_exists('tgs_pos_render_sidebar')) {
    /**
     * Render POS sidebar
    * @param string $active - Active menu key: 'pos', 'dashboard', 'orders', 'customers', 'returns', 'expiring', 'settings'
     * @param bool $useAlpine - Whether to use Alpine.js bindings (for pos-layout-tailwind.php)
     */
    function tgs_pos_render_sidebar($active = 'pos', $useAlpine = false)
    {
        $links = [
            'pos' => ['title' => 'Bán hàng', 'slug' => 'pos', 'icon' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7.5 7.5V6.75a4.5 4.5 0 019 0V7.5m-12.75 2.25h16.5l-1.223 8.562a2.25 2.25 0 01-2.228 1.938H7.2a2.25 2.25 0 01-2.228-1.938L3.75 9.75z" />'],
            'dashboard' => ['title' => 'Thống kê ngày', 'slug' => 'pos-dashboard', 'icon' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4.5 19.5h15M7.5 16.5v-3.75m4.5 3.75v-9m4.5 9v-6" />'],
            'orders' => ['title' => 'Lịch sử đơn hàng', 'slug' => 'pos-orders', 'icon' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5.25H7.5A2.25 2.25 0 005.25 7.5v10.5A2.25 2.25 0 007.5 20.25h9A2.25 2.25 0 0018.75 18V7.5A2.25 2.25 0 0016.5 5.25H15m-6 0a3 3 0 006 0m-6 0a3 3 0 016 0M9 10.5h6m-6 3h6m-6 3h4.5" />'],
            'selling_policies' => ['title' => 'Chính sách bán hàng', 'slug' => 'pos-selling-policies', 'icon' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6M8.25 4.5h7.5a2.25 2.25 0 012.25 2.25v10.5A2.25 2.25 0 0115.75 19.5h-7.5A2.25 2.25 0 016 17.25V6.75A2.25 2.25 0 018.25 4.5z" />'],
            'policy_stats' => ['title' => 'Thống kê chính sách', 'slug' => 'pos-policy-stats', 'icon' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 3v18h18M7.5 15.75V9m4.5 6.75V6m4.5 9.75v-4.5" />'],
            'viettel_tax' => ['title' => 'DS gửi thuế', 'slug' => 'pos-viettel-tax', 'icon' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2.25 4.5H6.75A2.25 2.25 0 014.5 18.25V5.75A2.25 2.25 0 016.75 3.5h7.19a2.25 2.25 0 011.59.66l2.81 2.81a2.25 2.25 0 01.66 1.59v9.69A2.25 2.25 0 0116.75 20.5z" />'],
            'returns' => ['title' => 'Hoàn hàng', 'slug' => '/wp-admin/admin.php?page=tgs-shop-management&view=lot-tracking', 'new_tab' => true, 'icon' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 14.25 4.5 9.75m0 0L9 5.25m-4.5 4.5H16.5a3 3 0 0 1 0 6H12" />'],
            'customers' => ['title' => 'Khách hàng', 'slug' => 'pos-customers', 'icon' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 18.72a8.94 8.94 0 00-6-2.22 8.94 8.94 0 00-6 2.22M15 9a3 3 0 11-6 0 3 3 0 016 0zm6 3a2.25 2.25 0 11-4.5 0 2.25 2.25 0 014.5 0zM5.25 12a2.25 2.25 0 11-4.5 0 2.25 2.25 0 014.5 0z" />'],
            'expiring' => ['title' => 'Hàng sắp hết hạn', 'slug' => 'pos-expiring', 'icon' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v3.75m0 3.75h.008v.008H12v-.008zm9.303 1.126c.866 1.5-.217 3.374-1.95 3.374H4.647c-1.733 0-2.816-1.874-1.95-3.374L10.05 4.622c.866-1.5 3.034-1.5 3.9 0l7.353 12.754z" />'],
            'settings' => ['title' => 'Cài đặt', 'slug' => 'pos-settings', 'icon' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4.5 6h3m4.5 0h7.5M4.5 12h7.5m4.5 0h3M4.5 18h3m4.5 0h7.5M10.5 6a1.5 1.5 0 11-3 0 1.5 1.5 0 013 0zm6 6a1.5 1.5 0 11-3 0 1.5 1.5 0 013 0zm-6 6a1.5 1.5 0 11-3 0 1.5 1.5 0 013 0z" />'],
        ];

        // Alpine.js attributes for pos-layout-tailwind.php
        $containerStyle = 'style="background-color: white; border-right: 1px solid rgba(0,0,0,0.08);"';
        $containerClass = $useAlpine ? ':class="isMobile ? (isMobileMenuOpen ? \'open\' : \'\') : \'\'"' : '';
?>
        <div class="flex flex-col w-48 bg-white py-1 flex-shrink-0 sidebar-panel"
            <?php echo $containerStyle; ?>
            <?php echo $containerClass; ?>>
            <!-- Site Logo -->
            <div class="flex flex-col items-center justify-center px-3 mb-6 min-h-[3rem] gap-0">
                <img src="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/images/logo.webp'); ?>"
                    alt="<?php echo esc_attr(get_bloginfo('name')); ?>"
                    class="block h-12 w-auto max-w-full object-contain">
                <span class="text-xs font-bold text-center leading-tight truncate" style="color: var(--pos-accent);">
                    <?php echo esc_html(get_bloginfo('name')); ?>
                </span>
            </div>

            <!-- Menu Items -->
            <nav class="flex-1 flex flex-col items-stretch space-y-1 px-2">
                <?php foreach ($links as $key => $link):
                    $isActive = $key === $active;
                    $activeStyle = $isActive
                        ? 'background-color: color-mix(in srgb, var(--pos-accent) 12%, transparent); border-color: color-mix(in srgb, var(--pos-accent) 40%, transparent);'
                        : 'border-color: transparent;';
                    $alpineClick = ($useAlpine && !empty($link['alpine_click'])) ? $link['alpine_click'] : '';
                ?>
                    <a href="<?php echo esc_url($link['slug'] === '#' ? '#' : home_url($link['slug'])); ?>"
                        <?php echo $alpineClick !== '' ? 'x-on:click.prevent="' . esc_attr($alpineClick) . '"' : ''; ?>
                        <?php echo !empty($link['new_tab']) ? 'target="_blank" rel="noopener noreferrer"' : ''; ?>
                        class="flex items-center gap-1 px-3 py-3 rounded-xl transition-colors hover:opacity-80"
                        style="color: var(--pos-accent); text-decoration: none; <?php echo esc_attr($activeStyle); ?>"
                        title="<?php echo esc_attr($link['title']); ?>">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 flex-shrink-0" fill="none" viewBox="0 0 24 24"
                            stroke="currentColor">
                            <?php echo $link['icon']; ?>
                        </svg>
                        <span class="text-sm font-medium truncate"><?php echo esc_html($link['title']); ?></span>
                    </a>
                <?php endforeach; ?>
            </nav>

            <!-- Logout Button -->
            <div class="px-2 mt-2">
                <a href="<?php echo wp_logout_url(home_url()); ?>"
                    class="flex items-center gap-3 px-3 py-2 rounded-xl transition-colors hover:opacity-80"
                    style="color: var(--pos-accent); border: 1px solid transparent;"
                    onmouseover="this.style.backgroundColor='color-mix(in srgb, var(--pos-accent) 8%, transparent)'"
                    onmouseout="this.style.backgroundColor='transparent'"
                    title="Đăng xuất">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 flex-shrink-0" fill="none" viewBox="0 0 24 24"
                        stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1" />
                    </svg>
                    <span class="text-xs font-medium">Đăng xuất</span>
                </a>
            </div>
        </div>
<?php
    }
}
?>