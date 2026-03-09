<?php
if (!defined('ABSPATH'))
    exit;

if (!function_exists('tgs_pos_render_sidebar')) {
    /**
     * Render POS sidebar
     * @param string $active - Active menu key: 'pos', 'orders', 'customers', 'expiring', 'settings'
     * @param bool $useAlpine - Whether to use Alpine.js bindings (for pos-layout-tailwind.php)
     */
    function tgs_pos_render_sidebar($active = 'pos', $useAlpine = false)
    {
        $links = [
            'pos' => ['title' => 'Bán hàng', 'slug' => 'pos', 'icon' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z" />'],
            'dashboard' => ['title' => 'Dashboard', 'slug' => '#', 'icon' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" />', 'alpine_click' => 'toggleMiniDashboard()'],
            'orders' => ['title' => 'Đơn hàng POS', 'slug' => 'pos-orders', 'icon' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17v-2m3 2v-4m3 4v-6m2 9H7a2 2 0 01-2-2V5a2 2 0 012-2h6l5 5v10a2 2 0 01-2 2z" />'],
            'customers' => ['title' => 'Khách hàng', 'slug' => 'pos-customers', 'icon' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2a3 3 0 00-.879-2.121M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2a3 3 0 01.879-2.121M9 7a4 4 0 11-8 0 4 4 0 018 0zm10 4a4 4 0 11-8 0 4 4 0 018 0z" />'],
            'expiring' => ['title' => 'Hàng sắp hết hạn', 'slug' => 'pos-expiring', 'icon' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />'],
            'settings' => ['title' => 'Cấu hình POS', 'slug' => 'pos-settings', 'icon' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 3v2m0 14v2m9-9h-2M5 12H3m15.364 6.364l-1.414-1.414M7.05 7.05L5.636 5.636m12.728 0l-1.414 1.414M7.05 16.95l-1.414 1.414M12 8a4 4 0 100 8 4 4 0 000-8z" />'],
        ];

        // Alpine.js attributes for pos-layout-tailwind.php
        $containerStyle = $useAlpine ? ':style="{ backgroundColor: themeColor }"' : 'style="background-color: var(--pos-accent);"';
        $containerClass = $useAlpine ? ':class="isMobile ? (isMobileMenuOpen ? \'open\' : \'\') : \'\'"' : '';
?>
        <div class="flex flex-col w-16 bg-cyan-600 py-4 flex-shrink-0 sidebar-panel"
            <?php echo $containerStyle; ?>
            <?php echo $containerClass; ?>>
            <!-- Logo -->
            <div class="flex items-center justify-center h-12 w-12 mx-auto bg-white text-cyan-600 rounded-xl mb-6">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24"
                    stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 14h.01M12 14h.01M15 11h.01M12 11h.01M9 11h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z" />
                </svg>
            </div>

            <!-- Menu Items -->
            <nav class="flex-1 flex flex-col items-center space-y-2">
                <?php foreach ($links as $key => $link):
                    $activeClass = $key === $active ? 'border-white/40' : 'border-white/20';
                    $alpineClick = !empty($link['alpine_click']) && $useAlpine
                        ? 'x-on:click.prevent="' . esc_attr($link['alpine_click']) . '"'
                        : (!empty($link['alpine_click']) ? 'onclick="event.preventDefault();window.tgsToggleMiniDashboard&&window.tgsToggleMiniDashboard();"' : '');
                ?>
                    <a href="<?php echo esc_url($link['slug'] === '#' ? '#' : home_url($link['slug'])); ?>"
                        <?php echo $alpineClick; ?>
                        class="w-12 h-12 flex items-center justify-center text-white bg-white/10 rounded-xl border <?php echo esc_attr($activeClass); ?>"
                        title="<?php echo esc_attr($link['title']); ?>">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24"
                            stroke="currentColor">
                            <?php echo $link['icon']; ?>
                        </svg>
                    </a>
                <?php endforeach; ?>
            </nav>

            <!-- Logout Button -->
            <div class="flex flex-col items-center">
                <a href="<?php echo wp_logout_url(home_url()); ?>"
                    class="w-12 h-12 flex items-center justify-center text-cyan-200 hover:bg-cyan-500 rounded-xl transition-colors"
                    title="Đăng xuất">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24"
                        stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1" />
                    </svg>
                </a>
            </div>
        </div>
<?php
    }
}
?>