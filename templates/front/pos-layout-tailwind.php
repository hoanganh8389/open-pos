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
defined('ABSPATH') || exit;

global $wpdb, $wp_session;

// Get settings
$pos_table = $wpdb->prefix . "tmd_pos";
$general_data = $wpdb->get_row("SELECT * FROM $pos_table WHERE `tmd_option` = 'tmd_general_option'");
$generalpotiondatas = !empty($general_data->tmd_option_value) ? json_decode($general_data->tmd_option_value) : '';

// Get bank settings
$bank_data = $wpdb->get_row("SELECT * FROM $pos_table WHERE `tmd_option` = 'tmd_bank_settings'");
$bank_settings = !empty($bank_data->tmd_option_value) ? json_decode($bank_data->tmd_option_value) : null;

// Get current user
$current_user = wp_get_current_user();

// Store info (lấy từ WordPress hoặc TGS settings)
$store_name = get_bloginfo('name');
$store_address = get_option('tgs_shop_address', get_bloginfo('description'));
$store_phone = get_option('tgs_shop_phone', '');
$store_website = get_option('tgs_shop_website', '');
$store_hours = get_option('tgs_shop_hours', '');
$store_logo = get_option('tgs_shop_logo', '');
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>

<head>
    <meta charset="<?php bloginfo('charset'); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title><?php esc_html_e('POS - Point of Sale', 'tmdpos'); ?></title>

    <!-- Tailwind CSS (local) -->
    <link rel="stylesheet" href="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/css/tailwind.min.css'); ?>">
    <!-- Bootstrap CSS -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <!-- Custom POS Tailwind Styles -->
    <link rel="stylesheet" href="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/css/pos-tailwind.css'); ?>">

    <!-- Alpine.js (local) -->
    <script src="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/js/alpine.min.js'); ?>" defer></script>
    <!-- html5-qrcode library for barcode scanning -->
    <script src="https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js"></script>
    <!-- Bootstrap JS Bundle (includes Popper) -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

    <!-- POS App Config -->
    <script>
        window.posTailwindConfig = {
            ajaxUrl: '<?php echo admin_url('admin-ajax.php'); ?>',
            moneys: [10000, 20000, 50000, 100000, 200000, 500000],
            nonce: '<?php echo wp_create_nonce('tmd_pos_nonce'); ?>',
            tgsNonce: '<?php echo wp_create_nonce('tgs_pos_nonce'); ?>',
            storeName: '<?php echo esc_js($store_name); ?>',
            storeAddress: '<?php echo esc_js($store_address); ?>',
            storePhone: '<?php echo esc_js($store_phone); ?>',
            storeWebsite: '<?php echo esc_js($store_website); ?>',
            storeHours: '<?php echo esc_js($store_hours); ?>',
            storeLogo: '<?php echo esc_js($store_logo); ?>',
            cashierName: '<?php echo esc_js($current_user->display_name); ?>',
            bankInfo: <?php echo $bank_settings ? json_encode([
                'bankId' => $bank_settings->bank_id ?? '',
                'accountNo' => $bank_settings->account_no ?? '',
                'accountName' => $bank_settings->account_name ?? ''
            ]) : 'null'; ?>
        };
    </script>

    <!-- POS App Script -->
    <script src="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/js/pos-tailwind.js'); ?>"></script>
    <style>
        :root {
            --pos-accent: #0891b2;
        }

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
    </style>

    <?php wp_head(); ?>
</head>

<body class="bg-blue-gray-50" x-data="initPosApp()" x-init="init()">

    <!-- Main Container -->
    <div id="pos-tailwind-app" class="hide-print flex h-screen antialiased text-blue-gray-800">



        <!-- Mobile Overlay -->
        <div x-show="isMobileMenuOpen && isMobile" x-on:click="closeMobileMenu()"
            class="fixed inset-0 bg-black bg-opacity-50 z-40 lg:hidden"
            x-transition:enter="transition-opacity ease-out duration-200"
            x-transition:leave="transition-opacity ease-in duration-150"></div>

        <!-- Left Sidebar -->
        <div class="flex flex-col w-16 bg-cyan-600 py-4 flex-shrink-0 sidebar-panel"
            :style="{ backgroundColor: themeColor }" :class="isMobile ? (isMobileMenuOpen ? 'open' : '') : ''">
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
                <a href="<?php echo esc_url(home_url('pos')); ?>"
                    class="w-12 h-12 flex items-center justify-center text-white bg-white/10 rounded-xl border border-white/20"
                    title="Bán hàng">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24"
                        stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z" />
                    </svg>
                </a>
                <a href="<?php echo esc_url(home_url('pos-customers')); ?>"
                    class="w-12 h-12 flex items-center justify-center text-white bg-white/10 rounded-xl border border-white/20"
                    title="Khách hàng">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24"
                        stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2a3 3 0 00-.879-2.121M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2a3 3 0 01.879-2.121M9 7a4 4 0 11-8 0 4 4 0 018 0zm10 4a4 4 0 11-8 0 4 4 0 018 0z" />
                    </svg>
                </a>
                <a href="<?php echo esc_url(home_url('pos-expiring')); ?>"
                    class="w-12 h-12 flex items-center justify-center text-white bg-white/10 rounded-xl border border-white/20"
                    title="Hàng sắp hết hạn">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24"
                        stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                </a>
                <a href="<?php echo esc_url(home_url('pos-orders')); ?>"
                    class="w-12 h-12 flex items-center justify-center text-white bg-white/10 rounded-xl border border-white/20"
                    title="Đơn hàng POS">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24"
                        stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M9 17v-2m3 2v-4m3 4v-6m2 9H7a2 2 0 01-2-2V5a2 2 0 012-2h6l5 5v10a2 2 0 01-2 2z" />
                    </svg>
                </a>
                <a href="<?php echo esc_url(home_url('pos-settings')); ?>"
                    class="w-12 h-12 flex items-center justify-center text-white bg-white/10 rounded-xl border border-white/20"
                    title="Cấu hình POS">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24"
                        stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M12 3v2m0 14v2m9-9h-2M5 12H3m15.364 6.364l-1.414-1.414M7.05 7.05L5.636 5.636m12.728 0l-1.414 1.414M7.05 16.95l-1.414 1.414M12 8a4 4 0 100 8 4 4 0 000-8z" />
                    </svg>
                </a>
                <a href="<?php echo admin_url('admin.php?page=bizgpt-tmd-pos'); ?>"
                    class="w-12 h-12 flex items-center justify-center text-cyan-200 hover:bg-cyan-500 rounded-xl transition-colors"
                    title="Cài đặt">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24"
                        stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z" />
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                    </svg>
                </a>
            </nav>

            <!-- User -->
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

        <!-- Main Content Area -->
        <div class="flex-grow flex flex-col h-full">

            <!-- Top Bar: Search + Order Tabs -->
            <div class="top-bar flex items-center bg-white px-4 py-2 gap-3 ">

                <div class="flex flex-row gap-3 w-full">
                    <!-- Mobile Menu Toggle (visible on mobile/tablet) -->
                    <button id="mobile-menu-toggle" x-show="isMobile" x-on:click="toggleMobileMenu()"
                        class="top-1.5 left-1.5 z-1 w-10 h-10 bg-cyan-600 text-white rounded-lg flex items-center justify-center lg:hidden">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24"
                            stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M4 6h16M4 12h16M4 18h16" />
                        </svg>
                    </button>
                    <!-- Search -->
                    <div class="relative flex-shrink-0 w-64 md:w-80 search-container flex-1">
                        <div class="absolute left-3 top-1/2 transform -translate-y-1/2 text-gray-400">
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24"
                                stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                            </svg>
                        </div>
                        <input type="text" id="barcode-search-input"
                            class="w-full bg-gray-100 rounded-lg text-sm h-10 pl-10 pr-10 focus:outline-none focus:ring-2 focus:ring-cyan-400"
                            placeholder="Tìm sản phẩm hoặc quét barcode..." x-model="keyword"
                            x-on:keydown="handleBarcodeKeydown($event)" x-on:input="handleSearchInput($event)" />
                        <!-- Barcode camera scanner button (desktop only) -->
                        <button type="button"
                            class="scanner-desktop-only absolute right-2 top-1/2 transform -translate-y-1/2 w-8 h-8 flex items-center justify-center text-gray-500 hover:text-cyan-600 hover:bg-cyan-50 rounded-lg transition-colors"
                            x-on:click="openBarcodeScanner()" title="Quét barcode bằng camera">
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24"
                                stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm12 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z" />
                            </svg>
                        </button>
                    </div>
                    <!-- Mobile Cart Icon (only < 768px) -->
                    <button type="button"
                        class="mobile-cart-icon hidden w-10 h-10 flex items-center justify-center bg-cyan-500 text-white rounded-lg relative"
                        x-on:click="expandMobileCart()" title="Mở giỏ hàng">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24"
                            stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z" />
                        </svg>
                    </button>
                </div>

                <!-- Order Tabs -->
                <div class="tabs-container flex items-center gap-2 flex-grow overflow-x-auto">
                    <template x-for="(tab, index) in orderTabs" :key="tab.id">
                        <div class="tab-cart-btn relative flex items-center px-4 py-2 rounded-lg text-sm font-medium whitespace-nowrap transition-colors cursor-pointer"
                            :class="activeTabId === tab.id ? 'bg-cyan-500 text-white' : 'bg-gray-100 text-gray-600 hover:bg-gray-200'"
                            x-on:click="switchTab(tab.id)">
                            <span x-text="'Hóa đơn ' + (index + 1)"></span>
                            <span x-show="tab.cart.length > 0"
                                class="ml-2 bg-white bg-opacity-30 text-xs rounded-full flex items-center justify-center text-gray-800"
                                style="width: 16px; height: 16px;" x-text="tab.cart.length"></span>
                            <button x-show="orderTabs.length > 1" x-on:click.stop="requestCloseTab(tab.id)"
                                style="width: fit-content"
                                class="ml-2 w-5 h-5 flex items-center tab-close-btn justify-center rounded-full hover:bg-black hover:bg-opacity-20 transition-colors">
                                <svg xmlns="http://www.w3.org/2000/svg" class="h-3 w-3" fill="none" viewBox="0 0 24 24"
                                    stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M6 18L18 6M6 6l12 12" />
                                </svg>
                            </button>
                        </div>
                    </template>

                    <!-- Add Tab Button -->
                    <button style="min-width: 28px;"
                        class="flex items-center justify-center w-10 h-10 bg-gray-100 text-gray-500 rounded-lg hover:bg-gray-200 transition-colors"
                        x-on:click="addNewTab(); if(isMobile && mobileCartExpanded) collapseMobileCart();"
                        title="Thêm hóa đơn mới">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24"
                            stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M12 6v6m0 0v6m0-6h6m-6 0H6" />
                        </svg>
                    </button>
                </div>
            </div>

            <!-- Products Area -->
            <div class="products-area flex-grow overflow-hidden p-4">
                <div class="h-full overflow-y-auto">

                    <!-- Search Results List (khi tìm kiếm barcode chính/tên) -->
                    <div x-show="keyword.length > 0" class="space-y-2">
                        <div class="flex items-center justify-between text-sm text-gray-600 pb-1 border-b border-gray-100"
                            x-show="keyword.length > 0">
                            <span>Đang tìm: "<span class="font-semibold" x-text="keyword"></span>"</span>
                            <span x-text="isSearching ? 'Đang tìm...' : (searchResults.length + ' kết quả')"></span>
                        </div>
                        <template x-for="product in searchResults" :key="product.id">
                            <div class="bg-white rounded-lg p-3 hover:shadow-md cursor-pointer border border-gray-200"
                                x-on:click="selectProductFromSearch(product)">
                                <div class="flex items-center gap-3 product-box">
                                    <img :src="product.image" class="w-16 h-16 rounded-lg object-cover" />
                                    <div class="flex-grow">
                                        <p class="font-normal text-gray-800 text-xl" x-text="product.name"></p>
                                        <p class="text-sm text-cyan-600 font-bold" x-text="formatPrice(product.price)">
                                        </p>
                                        <p class="text-xs text-gray-500" x-show="product.barcode_main">
                                            Barcode: <span x-text="product.barcode_main"></span>
                                        </p>
                                        <p class="text-xs"
                                            :class="product.stock_qty > 0 ? 'text-green-600' : 'text-red-600'">
                                            Hiện có: <span x-text="product.stock_qty"></span> mã
                                        </p>
                                    </div>
                                </div>
                            </div>
                        </template>
                    </div>

                    <!-- Empty Search State -->
                    <div x-show="searchResults.length === 0 && keyword.length > 0 && !isSearching"
                        class="flex flex-col items-center justify-center h-64 text-gray-400">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-16 w-16 mb-4" fill="none" viewBox="0 0 24 24"
                            stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                        </svg>
                        <p class="text-lg">Không tìm thấy "<span x-text="keyword" class="font-semibold"></span>"</p>
                    </div>

                    <!-- Danh mục & sản phẩm khi không nhập keyword -->
                    <div x-show="keyword.length === 0" class="cate-pc flex gap-4 h-full min-h-[420px]">
                        <!-- Category list -->
                        <div
                            class="w-72 bg-white rounded-lg p-3 cate-col border border-gray-200 flex-shrink-0 overflow-y-auto h-full">
                            <div class="flex items-center justify-between mb-2 gap-2">
                                <h3 class="text-sm font-semibold text-gray-700 mb-0">Danh mục</h3>
                                <div x-show="isLoadingCategories" class="spinner"></div>
                            </div>
                            <input type="text" class="w-full border rounded px-2 py-1 text-sm mb-2"
                                placeholder="Tìm danh mục..." x-model="categorySearch">
                            <div class="space-y-1 h-full overflow-y-auto">
                                <div class="px-2 py-1 rounded cursor-pointer hover:bg-cyan-50 text-base"
                                    :class="selectedCategoryId === 0 ? 'bg-cyan-100 border border-cyan-300' : ''"
                                    x-on:click="loadCategoryProducts(0)">
                                    Tất cả danh mục
                                </div>
                                <template x-for="cat in filteredCategoryTree()" :key="cat.id">
                                    <div class="rounded cursor-pointer hover:bg-cyan-50 flex items-center" :class="[
                                            selectedCategoryId === cat.id ? 'bg-cyan-100 border border-cyan-300' : '',
                                            cat.depth === 0 ? 'text-base font-medium py-1.5 px-2' : 'text-sm text-gray-600 py-1 border-l-2 border-gray-300'
                                        ]" :style="{ 
                                            marginLeft: cat.depth > 0 ? (cat.depth * 12) + 'px' : '0',
                                            paddingLeft: '12px'
                                        }" x-on:click="loadCategoryProducts(cat.id)">
                                        <span x-show="cat.depth > 0" class="text-gray-400 mr-1" x-text="'↳'"></span>
                                        <span x-text="cat.name"></span>
                                    </div>
                                </template>
                            </div>
                        </div>
                        <!-- Products by category -->
                        <div class="flex-1 bg-white rounded-lg p-4 border border-gray-200 overflow-y-auto h-full">
                            <div class="flex items-center justify-between mb-2 gap-2">
                                <div class="flex items-center gap-2">
                                    <h3 class="text-sm font-semibold text-gray-700 mb-0">Sản phẩm</h3>
                                    <div x-show="isLoadingCategoryProducts || isSearchingQuickProducts" class="spinner">
                                    </div>
                                </div>
                                <!-- Category button for mobile/tablet (< 1025px) -->
                                <div class="flex items-center gap-1">
                                    <!-- Reset to all categories button -->
                                    <button x-show="selectedCategoryId !== 0 && selectedCategoryId !== null"
                                        class="category-mobile-btn reset items-center justify-center w-6 h-6 bg-gray-100 hover:bg-gray-200 text-gray-600 rounded-lg transition-colors"
                                        x-on:click="selectCategoryFromModal(0)" title="Quay về tất cả danh mục">
                                        <svg fill="#6b7280" version="1.1" id="Capa_1" xmlns="http://www.w3.org/2000/svg"
                                            xmlns:xlink="http://www.w3.org/1999/xlink" viewBox="0 0 458.228 458.229"
                                            xml:space="preserve">
                                            <g id="SVGRepo_bgCarrier" stroke-width="0"></g>
                                            <g id="SVGRepo_tracerCarrier" stroke-linecap="round"
                                                stroke-linejoin="round"></g>
                                            <g id="SVGRepo_iconCarrier">
                                                <g>
                                                    <path
                                                        d="M405.958,81.303c-15.021-17.78-32.731-33.265-52.6-45.852C316.754,12.259,274.402,0,230.884,0 C169.685,0,112.149,23.832,68.875,67.106C25.601,110.38,1.769,167.916,1.769,229.114S25.601,347.85,68.875,391.123 c43.274,43.273,100.81,67.105,162.009,67.105c47.021,0,92.212-14.145,130.688-40.906c37.567-26.131,66.195-62.395,82.788-104.87 l-52.094-20.351c-26.149,66.943-89.498,110.199-161.384,110.199c-95.496,0-173.188-77.691-173.188-173.188 S135.387,55.925,230.883,55.925c48.337,0,93.034,19.639,125.137,53.303l-60.872,34.043l79.391,47.296l79.392,47.299l1.263-92.403 l1.267-92.403L405.958,81.303z">
                                                    </path>
                                                </g>
                                            </g>
                                        </svg>
                                    </button>
                                    <button
                                        class="category-mobile-btn items-center gap-2 px-1 py-1 bg-cyan-50 hover:bg-cyan-100 text-cyan-700 border border-cyan-200 rounded-lg text-xs font-medium transition-colors"
                                        x-on:click="showCategoryModal = true">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none"
                                            viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M4 6h16M4 10h16M4 14h16M4 18h16" />
                                        </svg>
                                        <span
                                            x-text="selectedCategoryId === 0 || selectedCategoryId === null ? 'Danh mục' : getCategoryName(selectedCategoryId)"></span>
                                    </button>
                                </div>
                            </div>
                            <div x-show="!isLoadingCategoryProducts && !isSearchingQuickProducts && getVisibleProducts().length === 0"
                                class="text-gray-400 text-sm">
                                Không có sản phẩm hiển thị. Hãy chọn danh mục hoặc tìm kiếm để lọc.
                            </div>
                            <div class="grid gap-3 md:grid-cols-2 lg:grid-cols-3"
                                x-show="getVisibleProducts().length > 0">
                                <template x-for="product in getVisibleProducts()" :key="product.id">
                                    <div class="border border-gray-200 rounded-lg p-3 hover:shadow cursor-pointer"
                                        x-on:click="selectProductFromSearch(product)">
                                        <div class="flex items-center gap-3 product-box">
                                            <img :src="product.image || '<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/images/default.png'); ?>'"
                                                class="w-12 h-12 rounded object-cover bg-gray-100" />
                                            <div class="flex-1">
                                                <div class="font-normal text-gray-800 text-xl" x-text="product.name">
                                                </div>
                                                <div class="text-sm text-cyan-600 font-bold"
                                                    x-text="formatPrice(product.price)"></div>
                                                <div class="flex items-center gap-2">
                                                    <div class="text-xs text-gray-500" x-show="product.barcode_main">
                                                        Barcode: <span x-text="product.barcode_main"></span>
                                                    </div>
                                                    <div class="text-xs"
                                                        :class="product.stock_qty > 0 ? 'text-green-600' : 'text-red-600'">
                                                        Hiện có: <span x-text="product.stock_qty"></span> mã
                                                    </div>
                                                </div>
                                            </div>

                                        </div>
                                    </div>
                            </div>
                            </template>
                        </div>
                        <div class="flex items-center justify-center gap-2 mt-4" x-show="totalProductPages() > 1">
                            <button class="px-3 py-1 text-sm border rounded" x-on:click="goProductPage(productPage - 1)"
                                :disabled="productPage === 1">«</button>
                            <span class="text-sm">Trang <span x-text="productPage"></span> / <span
                                    x-text="totalProductPages()"></span></span>
                            <button class="px-3 py-1 text-sm border rounded" x-on:click="goProductPage(productPage + 1)"
                                :disabled="productPage === totalProductPages()">»</button>
                        </div>
                    </div>
                </div>

            </div>
        </div>
    </div>

    <!-- Right Side - Cart Panel -->


    <?php if (wp_is_mobile()) { ?>
        <div class="cart-panel w-[420px] flex flex-col flex-shrink-0" :class="[
                isMobile ? 'fixed inset-x-0 bottom-0 z-40 rounded-t-2xl' : '',
                mobileCartExpanded ? 'mobile-cart-expanded' : 'mobile-cart-collapsed'
            ]" :style="isMobile ? 'height: ' + cartPanelHeight + 'vh' : ''" x-ref="cartPanel"
            x-on:click="!mobileCartExpanded && expandMobileCart()">

            <!-- Mobile Collapse/Expand Button -->
            <button type="button"
                class="mobile-collapse-btn hidden absolute left-3 z-20 w-10 h-10 flex items-center justify-center bg-gray-200 text-gray-600 rounded-full hover:bg-gray-300 transition-colors"
                x-on:click.stop="toggleMobileCart()" :title="mobileCartExpanded ? 'Thu gọn giỏ hàng' : 'Mở rộng giỏ hàng'">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24"
                    stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                </svg>
            </button>

            <!-- Mobile Scanner Button (shown only on tablet/mobile) -->
            <div class="scanner-mobile-only hidden absolute z-10">
                <button type="button"
                    class="w-10 h-10 flex items-center justify-center bg-cyan-500 text-white rounded-full hover:bg-cyan-600 transition-colors"
                    x-on:click="openBarcodeScanner()" title="Quét barcode bằng camera">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24"
                        stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm12 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z" />
                    </svg>
                </button>
            </div>

            <!-- Mobile Drag Handle -->
            <div x-show="isMobile"
                class="cart-drag-handle flex items-center justify-center py-2 cursor-ns-resize touch-none"
                x-on:mousedown="startCartDrag($event)" x-on:touchstart.passive="startCartDrag($event)">
                <div class="w-10 h-1 bg-gray-300 rounded-full"></div>
            </div>

            <!-- Two-Step Checkout - STEP 1 -->
            <div class="checkout-step-1-wrapper" x-show="checkoutStep === 1"
                x-transition:enter="transition ease-out duration-300"
                x-transition:enter-start="opacity-0 transform translate-x-full"
                x-transition:enter-end="opacity-100 transform translate-x-0"
                x-transition:leave="transition ease-in duration-200"
                x-transition:leave-start="opacity-100 transform translate-x-0"
                x-transition:leave-end="opacity-0 transform -translate-x-full">

                <!-- STEP 1: Cart Items -->
                <div class="checkout-step">
                    <div class="p-3 border-b border-gray-100 cart-content-section m-2 flex-1 overflow-auto h-100">
                        <!-- Cart Items -->
                        <div class="flex-1 overflow-auto p-3 cart-content-section-inner mx-2 cart-iten-section">
                            <!-- Cart summary -->
                            <div x-show="getCurrentTab().cart.length > 0"
                                class="mb-2 flex items-center justify-between text-sm text-gray-700">
                                <div>
                                    <span class="font-semibold">Loại sản phẩm:</span> <span
                                        x-text="getCartGroupCount()"></span>
                                </div>
                                <div>
                                    <span class="font-semibold">Số lượng:</span> <span x-text="getTotalLotCount()"></span>
                                </div>
                            </div>
                            <!-- Empty Cart -->
                            <div x-show="getCurrentTab().cart.length === 0"
                                class="flex flex-col items-center justify-center h-full text-gray-400">
                                <svg xmlns="http://www.w3.org/2000/svg" class="h-16 w-16 mb-4" fill="none"
                                    viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z" />
                                </svg>
                                <p class="text-sm">Giỏ hàng trống</p>
                            </div>

                            <!-- Cart Items List -->
                            <div x-show="getCurrentTab().cart.length > 0" class="space-y-3">
                                <template x-for="item in getCurrentTab().cart" :key="item.cartKey">
                                    <div class="bg-gray-50 rounded-lg p-2.5 border border-gray-200">
                                        <div class="flex items-start gap-2">
                                            <img :src="item.image"
                                                class="w-14 h-14 rounded-lg object-cover bg-white flex-shrink-0" />
                                            <div class="flex-grow min-w-0">
                                                <div class="relative">
                                                    <div>
                                                        <p class="text-sm font-semibold text-gray-800 mb-2"
                                                            style="width: calc(100% - 80px);" x-text="item.name">
                                                        </p>
                                                        <p class="text-xs text-cyan-600 font-bold mb-2"
                                                            x-text="formatPrice(item.price)">
                                                        </p>
                                                        <p class="text-xs text-gray-500 mb-2" x-show="item.barcodeMain">
                                                            Barcode chính: <span class="font-mono"
                                                                x-text="item.barcodeMain"></span>
                                                        </p>
                                                        <div class="flex align-center items-center gap-2 mb-2">
                                                            <p class="text-xs mb-0"
                                                                :class="item.stockQty > 0 ? 'text-green-600' : 'text-red-600'">
                                                                Hiện có: <span x-text="item.stockQty"
                                                                    class="font-semibold"></span>
                                                                mã
                                                            </p>
                                                            <span class="text-sm text-gray-400 mb-1">||</span>
                                                            <p class="text-xs text-gray-700 mb-0">
                                                                SL trong giỏ: <span class="font-semibold"
                                                                    x-text="item.lotBarcodes.length"></span>
                                                            </p>
                                                        </div>
                                                    </div>
                                                    <div class="flex items-center gap-2 absolute top-0 right-0">
                                                        <button x-show="item.isTracking"
                                                            class="btn-lotcode-add w-full mb-0 flex items-center justify-center gap-2 bg-cyan-50 hover:bg-cyan-100 text-cyan-700 border border-cyan-200 rounded-lg px-1 py-2 text-xs font-medium transition-colors"
                                                            x-on:click="openLotModalFromCart(item)"
                                                            :disabled="item.lotBarcodes.length >= item.stockQty"
                                                            :class="item.lotBarcodes.length >= item.stockQty ? 'opacity-50 cursor-not-allowed' : ''">
                                                            <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4"
                                                                fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                                    stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6" />
                                                            </svg>
                                                            <span>Thêm</span>
                                                        </button>
                                                        <button
                                                            class="remove-item-btn w-6 h-6 flex items-center justify-center bg-red-100 text-red-500 hover:bg-red-200 hover:text-red-700 rounded transition-colors"
                                                            x-on:click="removeFromCart(item)" title="Xóa sản phẩm">
                                                            <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4"
                                                                fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                                    stroke-width="2"
                                                                    d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                                            </svg>
                                                        </button>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>

                                        <!-- Controls for Non-Tracking Products (quantity +/-) -->
                                        <div x-show="!item.isTracking"
                                            class="mt-2 flex items-center justify-between bg-white rounded-lg border border-gray-200 px-2 py-2">
                                            <span class="text-xs text-gray-600">Số lượng:</span>
                                            <div class="flex items-center gap-2">
                                                <button
                                                    class="qty-change-btn w-6 h-6 flex items-center justify-center bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-lg transition-colors font-bold text-xl"
                                                    x-on:click="decreaseQtyNonTracking(item)" title="Giảm số lượng">
                                                    −
                                                </button>
                                                <input type="number"
                                                    class="w-12 text-center font-semibold text-gray-800 text-lg border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-cyan-400 [appearance:textfield] [&::-webkit-outer-spin-button]:appearance-none [&::-webkit-inner-spin-button]:appearance-none"
                                                    :value="item.lotBarcodes.length" min="0" :max="item.stockQty"
                                                    x-on:change="setQtyNonTracking(item, $event.target.value)"
                                                    x-on:keydown.enter="$event.target.blur()" />
                                                <button
                                                    class="qty-change-btn w-6 h-6 flex items-center justify-center bg-cyan-500 hover:bg-cyan-600 text-white rounded-lg transition-colors font-bold text-xl"
                                                    x-on:click="addQtyNonTracking(item)"
                                                    :disabled="item.lotBarcodes.length >= item.stockQty"
                                                    :class="item.lotBarcodes.length >= item.stockQty ? 'opacity-50 cursor-not-allowed' : ''"
                                                    title="Tăng số lượng">
                                                    +
                                                </button>
                                            </div>
                                        </div>

                                        <!-- Controls for Tracking Products (lot selection button + lot list) -->
                                        <div x-show="item.isTracking" class="mt-2">
                                            <!-- Lot barcodes list -->
                                            <p class="text-xs font-semibold text-gray-700 mb-1">Mã (barcode):</p>
                                            <div class="space-y-1 max-h-40 overflow-y-auto">
                                                <template x-for="(code, idx) in item.lotBarcodes" :key="code + '_' + idx">
                                                    <div
                                                        class="flex items-center justify-between bg-white rounded border border-gray-200 px-2 py-1">
                                                        <span class="text-xs font-mono text-gray-700" x-text="code"></span>
                                                        <button class="text-red-500 hover:text-red-700 text-xs"
                                                            x-on:click="removeLot(item, code)">Xóa</button>
                                                    </div>
                                                </template>
                                            </div>
                                        </div>
                                    </div>
                                </template>
                            </div>
                        </div>
                    </div>

                    <!-- Step 1 Action Buttons -->
                    <div class="p-3 border-gray-100 bg-blue-gray-50 checkout-section">
                        <div class="flex gap-2 cart-payment-section">
                            <button x-on:click="clearCart()"
                                class="cart-clear-btn w-12 h-12 flex items-center justify-center bg-red-100 text-red-600 rounded-xl hover:bg-red-200 transition-colors"
                                title="Xóa giỏ hàng">
                                <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24"
                                    stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                </svg>
                            </button>
                            <button x-on:click="goToCheckoutStep2()" :disabled="getCurrentTab().cart.length === 0"
                                :class="getCurrentTab().cart.length > 0 ? 'bg-cyan-500 hover:bg-cyan-600' : 'bg-gray-300 cursor-not-allowed'"
                                class="cart-submit-btn flex-grow h-12 rounded-xl text-white font-bold text-lg transition-colors">
                                TIẾP TỤC
                            </button>
                        </div>
                    </div>
                </div>

            </div>

            <!-- Two-Step Checkout - STEP 2 -->
            <div class="checkout-step-2-wrapper" x-show="checkoutStep === 2"
                x-transition:enter="transition ease-out duration-300"
                x-transition:enter-start="opacity-0 transform -translate-x-full"
                x-transition:enter-end="opacity-100 transform translate-x-0"
                x-transition:leave="transition ease-in duration-200"
                x-transition:leave-start="opacity-100 transform translate-x-0"
                x-transition:leave-end="opacity-0 transform translate-x-full">
                <div class="checkout-step">
                    <div class="p-3 border-b border-gray-100 cart-content-section m-2 flex-1 overflow-auto h-100">
                        <!-- Customer Section -->
                        <div class="py-6 border-b border-gray-100 cart-content-section-inner m-2">
                            <div class="flex items-center gap-2 customer-search-container">
                                <div class="relative flex-grow">
                                    <div class="absolute left-3 top-1/2 transform -translate-y-1/2 text-gray-400">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none"
                                            viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                                        </svg>
                                    </div>
                                    <input type="text"
                                        class="w-full bg-gray-100 rounded-lg text-sm h-10 md:pl-10 pl-9 pr-3 focus:outline-none focus:ring-2 focus:ring-cyan-400"
                                        placeholder="Tìm khách (tên hoặc SĐT)..." x-model="customerSearch"
                                        x-on:input.debounce.300ms="searchCustomer()"
                                        x-on:focus="showCustomerDropdown = customerResults.length > 0" />
                                    <div x-show="isSearchingCustomer"
                                        class="absolute right-3 top-1/2 transform -translate-y-1/2">
                                        <div class="spinner"></div>
                                    </div>
                                    <button x-show="selectedCustomer" x-on:click="clearCustomer()"
                                        class="absolute right-3 top-1/2 transform -translate-y-1/2 text-gray-400 hover:text-gray-600">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none"
                                            viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                        </svg>
                                    </button>

                                    <!-- Customer Dropdown Results -->
                                    <div x-show="showCustomerDropdown && customerResults.length > 0"
                                        class="customer-dropdown absolute top-full left-0 right-0 mt-1 bg-white border border-gray-200 rounded-lg z-50 max-h-60 overflow-y-auto">
                                        <template x-for="customer in customerResults" :key="customer.id">
                                            <div class="px-3 py-2 hover:bg-cyan-50 cursor-pointer border-b border-gray-100 last:border-b-0"
                                                :class="selectedCustomer?.id === customer.id ? 'bg-blue-gray-50' : ''"
                                                x-on:click="selectCustomer(customer)">
                                                <p class="text-sm font-medium text-gray-800 mb-2"
                                                    x-text="customer.name || 'Khách hàng'">
                                                </p>
                                                <p class="text-xs text-gray-500 mb-0" x-text="customer.phone"></p>
                                            </div>
                                        </template>
                                    </div>

                                    <!-- No results message -->
                                    <div x-show="showCustomerDropdown && customerResults.length === 0 && !isSearchingCustomer && customerSearch.length >= 2"
                                        class="absolute top-full left-0 right-0 mt-1 bg-white border border-gray-200 rounded-lg z-50 p-3">
                                        <p class="text-sm text-gray-500 text-center">Không tìm thấy khách hàng</p>
                                    </div>
                                </div>
                                <button
                                    class="w-10 h-10 flex items-center justify-center bg-cyan-500 text-white rounded-lg hover:bg-cyan-600 transition-colors flex-shrink-0"
                                    x-on:click="openCustomerModal()" title="Thêm khách hàng mới">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24"
                                        stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z" />
                                    </svg>
                                </button>
                            </div>
                            <!-- Selected Customer Display -->
                            <div x-show="selectedCustomer"
                                class="relative mt-2 p-2 pb-1 flex items-center justify-between border-t">
                                <div class="pr-16">
                                    <p class="text-sm font-medium mb-0">
                                        <span x-text="selectedCustomer?.name || 'Khách lẻ'"></span>
                                        <span x-show="selectedCustomer?.phone" class=""> - <span
                                                x-text="selectedCustomer?.phone"></span></span>
                                    </p>
                                    <p class="text-xs mb-0" x-show="selectedCustomer?.email || selectedCustomer?.address">
                                        <span x-show="selectedCustomer?.email" x-text="selectedCustomer?.email"></span>
                                        <span x-show="selectedCustomer?.email && selectedCustomer?.address"> |
                                        </span>
                                        <span x-show="selectedCustomer?.address" x-text="selectedCustomer?.address"></span>
                                    </p>
                                </div>
                                <div class="absolute right-2 top-2 flex items-center gap-1">
                                    <button x-on:click="editCustomer()" class="text-cyan-600 hover:text-cyan-800"
                                        title="Sửa thông tin">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none"
                                            viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                        </svg>
                                    </button>
                                    <button x-on:click="clearCustomer()" class="text-red-500 hover:text-red-700"
                                        title="Xóa khách hàng">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none"
                                            viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M6 18L18 6M6 6l12 12" />
                                        </svg>
                                    </button>
                                </div>
                            </div>
                        </div>

                        <!-- Cart Preview -->
                        <div class="cart-content-section-inner mx-2 mb-2 p-2">
                            <p class="text-xs font-semibold text-gray-700 mb-2">Sản phẩm trong giỏ:</p>
                            <div class="space-y-2 overflow-y-auto">
                                <template x-for="item in getCurrentTab().cart" :key="item.cartKey + '_preview'">
                                    <div class="bg-gray-50 rounded-lg p-2 border border-gray-200">
                                        <div class="flex items-center gap-3">
                                            <img :src="item.image"
                                                class="w-12 h-12 rounded object-cover bg-white flex-shrink-0" />
                                            <div class="flex-grow min-w-0">
                                                <p class="text-xs font-medium text-gray-800 truncate mb-1"
                                                    x-text="item.name">
                                                </p>
                                                <p class="text-xs text-gray-500 mb-1">
                                                    SL: <span x-text="item.lotBarcodes.length" class="font-semibold"></span>
                                                    x
                                                    <span class="text-cyan-600 font-semibold"
                                                        x-text="formatPrice(item.price)"></span>
                                                    <span x-show="item.tax > 0" class="ml-1 float-right">(VAT <span
                                                            x-text="item.tax"></span>%)</span>
                                                <p class="text-xs text-gray-500 mb-0">
                                                    <span class="text-sm font-bold text-gray-800"
                                                        x-text="formatPrice(item.lotBarcodes.length * item.price)"></span>
                                                    <span x-show="item.tax > 0" class="text-sm float-right">
                                                        + <span x-text="formatPrice(getItemTax(item))"></span>
                                                    </span>
                                                </p>
                                            </div>

                                        </div>
                                    </div>
                                </template>
                            </div>
                        </div>

                        <!-- Payment Method -->
                        <div class="cart-content-section-inner cart-payment-block p-2">
                            <p class="text-xs text-gray-500 mb-2">Phương thức thanh toán</p>
                            <div class="flex gap-2">
                                <button x-on:click="paymentMethod = 'cash'"
                                    :class="paymentMethod === 'cash' ? 'bg-cyan-500 text-white' : 'bg-white text-gray-600 border border-gray-200'"
                                    class="payment-method flex-1 py-2 rounded-lg text-sm font-medium transition-colors">Tiền
                                    mặt</button>
                                <button x-on:click="paymentMethod = 'transfer'"
                                    :class="paymentMethod === 'transfer' ? 'bg-cyan-500 text-white' : 'bg-white text-gray-600 border border-gray-200'"
                                    class="payment-method flex-1 py-2 rounded-lg text-sm font-medium transition-colors">QR</button>
                                <button x-on:click="paymentMethod = 'card'"
                                    :class="paymentMethod === 'card' ? 'bg-cyan-500 text-white' : 'bg-white text-gray-600 border border-gray-200'"
                                    class="payment-method flex-1 py-2 rounded-lg text-sm font-medium transition-colors">Thẻ</button>
                            </div>
                        </div>

                        <!-- Totals -->
                        <div class="space-y-1 mb-2 cart-content-section-inner p-2">
                            <div class="flex justify-between text-sm">
                                <span class="text-gray-500">Tổng tiền hàng</span>
                                <span class="font-medium" x-text="formatPrice(getTotalPrice())"></span>
                            </div>
                            <div class="flex justify-between text-sm" x-show="getTotalTax() > 0">
                                <span class="text-orange-500">VAT</span>
                                <span class="font-medium text-orange-500" x-text="formatPrice(getTotalTax())"></span>
                            </div>
                            <div class="flex justify-between text-lg font-bold pt-1 border-t border-gray-200">
                                <span>Tổng thanh toán</span>
                                <span class="text-cyan-600" x-text="formatPrice(getTotalWithTax())"></span>
                            </div>
                        </div>
                    </div>


                </div>
                <!-- Step 2 Action Buttons -->
                <div class="p-3 border-gray-100 bg-blue-gray-50 checkout-section">
                    <div class="flex gap-2 cart-payment-section">
                        <button style="width: 30px; height: 30px;" x-on:click="goToCheckoutStep1()"
                            class="flex items-center justify-center bg-gray-200 text-gray-600 rounded-xl hover:bg-gray-300 transition-colors"
                            title="Quay lại">
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24"
                                stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" />
                            </svg>
                        </button>
                        <button x-on:click="submitOrder()" :disabled="!canSubmit()"
                            :class="canSubmit() ? 'bg-cyan-500 hover:bg-cyan-600' : 'bg-gray-300 cursor-not-allowed'"
                            class="cart-submit-btn flex-grow h-12 rounded-xl text-white font-bold text-lg transition-colors">
                            THANH TOÁN
                        </button>
                    </div>
                </div>
            </div>
        </div>
        </div>
    <?php } else { ?>
        <div class="cart-panel w-[420px] flex flex-col flex-shrink-0" :class="[
                isMobile ? 'fixed inset-x-0 bottom-0 z-40 rounded-t-2xl' : '',
                mobileCartExpanded ? 'mobile-cart-expanded' : 'mobile-cart-collapsed'
            ]" :style="isMobile ? 'height: ' + cartPanelHeight + 'vh' : ''" x-ref="cartPanel"
            x-on:click="!mobileCartExpanded && expandMobileCart()">

            <!-- Mobile Collapse/Expand Button -->
            <button type="button"
                class="mobile-collapse-btn hidden absolute left-3 z-20 w-10 h-10 flex items-center justify-center bg-gray-200 text-gray-600 rounded-full hover:bg-gray-300 transition-colors"
                x-on:click.stop="toggleMobileCart()" :title="mobileCartExpanded ? 'Thu gọn giỏ hàng' : 'Mở rộng giỏ hàng'">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24"
                    stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                </svg>
            </button>

            <!-- Mobile Scanner Button (shown only on tablet/mobile) -->
            <div class="scanner-mobile-only hidden absolute z-10">
                <button type="button"
                    class="w-12 h-12 flex items-center justify-center bg-cyan-500 text-white rounded-full hover:bg-cyan-600 transition-colors"
                    x-on:click="openBarcodeScanner()" title="Quét barcode bằng camera">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24"
                        stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm12 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z" />
                    </svg>
                </button>
            </div>

            <!-- Mobile Drag Handle -->
            <div x-show="isMobile"
                class="cart-drag-handle flex items-center justify-center py-2 cursor-ns-resize touch-none"
                x-on:mousedown="startCartDrag($event)" x-on:touchstart.passive="startCartDrag($event)">
                <div class="w-10 h-1 bg-gray-300 rounded-full"></div>
            </div>

            <div class="p-3 border-b border-gray-100 cart-content-section m-2 h-100">
                <!-- Customer Section -->
                <div class="py-6 border-b border-gray-100 cart-content-section-inner m-2">
                    <div class="flex items-center gap-2 customer-search-container">
                        <div class="relative flex-grow">
                            <div class="absolute left-3 top-1/2 transform -translate-y-1/2 text-gray-400">
                                <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24"
                                    stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                                </svg>
                            </div>
                            <input type="text"
                                class="w-full bg-gray-100 rounded-lg text-sm h-10 md:pl-11 pl-9 pr-3 focus:outline-none focus:ring-2 focus:ring-cyan-400"
                                placeholder="Tìm khách (tên hoặc SĐT)..." x-model="customerSearch"
                                x-on:input.debounce.300ms="searchCustomer()"
                                x-on:focus="showCustomerDropdown = customerResults.length > 0" />
                            <div x-show="isSearchingCustomer" class="absolute right-3 top-1/2 transform -translate-y-1/2">
                                <div class="spinner"></div>
                            </div>
                            <button x-show="selectedCustomer" x-on:click="clearCustomer()"
                                class="absolute right-3 top-1/2 transform -translate-y-1/2 text-gray-400 hover:text-gray-600">
                                <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24"
                                    stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                </svg>
                            </button>

                            <!-- Customer Dropdown Results -->
                            <div x-show="showCustomerDropdown && customerResults.length > 0"
                                class="customer-dropdown absolute top-full left-0 right-0 mt-1 bg-white border border-gray-200 rounded-lg z-50 max-h-60 overflow-y-auto">
                                <template x-for="customer in customerResults" :key="customer.id">
                                    <div class="px-3 py-2 hover:bg-cyan-50 cursor-pointer border-b border-gray-100 last:border-b-0"
                                        :class="selectedCustomer?.id === customer.id ? 'bg-blue-gray-50' : ''"
                                        x-on:click="selectCustomer(customer)">
                                        <p class="text-sm font-medium text-gray-800 mb-2"
                                            x-text="customer.name || 'Khách hàng'">
                                        </p>
                                        <p class="text-xs text-gray-500 mb-0" x-text="customer.phone"></p>
                                    </div>
                                </template>
                            </div>

                            <!-- No results message -->
                            <div x-show="showCustomerDropdown && customerResults.length === 0 && !isSearchingCustomer && customerSearch.length >= 2"
                                class="absolute top-full left-0 right-0 mt-1 bg-white border border-gray-200 rounded-lg z-50 p-3">
                                <p class="text-sm text-gray-500 text-center">Không tìm thấy khách hàng</p>
                            </div>
                        </div>
                        <button
                            class="w-10 h-10 flex items-center justify-center bg-cyan-500 text-white rounded-lg hover:bg-cyan-600 transition-colors flex-shrink-0"
                            x-on:click="openCustomerModal()" title="Thêm khách hàng mới">
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24"
                                stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z" />
                            </svg>
                        </button>
                    </div>
                    <!-- Selected Customer Display -->
                    <div x-show="selectedCustomer"
                        class="relative mt-2 p-2 pb-1 flex items-center justify-between border-t">
                        <div class="pr-16">
                            <p class="text-sm font-medium mb-0">
                                <span x-text="selectedCustomer?.name || 'Khách lẻ'"></span>
                                <span x-show="selectedCustomer?.phone" class=""> - <span
                                        x-text="selectedCustomer?.phone"></span></span>
                            </p>
                            <p class="text-xs mb-0" x-show="selectedCustomer?.email || selectedCustomer?.address">
                                <span x-show="selectedCustomer?.email" x-text="selectedCustomer?.email"></span>
                                <span x-show="selectedCustomer?.email && selectedCustomer?.address"> | </span>
                                <span x-show="selectedCustomer?.address" x-text="selectedCustomer?.address"></span>
                            </p>
                        </div>
                        <div class="absolute right-2 top-2 flex items-center gap-1">
                            <button x-on:click="editCustomer()" class="text-cyan-600 hover:text-cyan-800"
                                title="Sửa thông tin">
                                <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24"
                                    stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                </svg>
                            </button>
                            <button x-on:click="clearCustomer()" class="text-red-500 hover:text-red-700"
                                title="Xóa khách hàng">
                                <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24"
                                    stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M6 18L18 6M6 6l12 12" />
                                </svg>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Cart Items -->
                <div class="flex-1 overflow-auto p-3 cart-content-section-inner mx-2 cart-iten-section">
                    <!-- Cart summary -->
                    <div x-show="getCurrentTab().cart.length > 0"
                        class="mb-2 flex items-center justify-between text-sm text-gray-700">
                        <div>
                            <span class="font-semibold">Loại sản phẩm:</span> <span x-text="getCartGroupCount()"></span>
                        </div>
                        <div>
                            <span class="font-semibold">Số lượng:</span> <span x-text="getTotalLotCount()"></span>
                        </div>
                    </div>
                    <!-- Empty Cart -->
                    <div x-show="getCurrentTab().cart.length === 0"
                        class="flex flex-col items-center justify-center h-full text-gray-400">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-16 w-16 mb-4" fill="none" viewBox="0 0 24 24"
                            stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z" />
                        </svg>
                        <p class="text-sm">Giỏ hàng trống</p>
                    </div>

                    <!-- Cart Items List -->
                    <div x-show="getCurrentTab().cart.length > 0" class="space-y-3">
                        <template x-for="item in getCurrentTab().cart" :key="item.cartKey">
                            <div class="bg-gray-50 rounded-lg p-2.5 border border-gray-200">
                                <div class="flex items-start gap-2">
                                    <img :src="item.image"
                                        class="w-14 h-14 rounded-lg object-cover bg-white flex-shrink-0" />
                                    <div class="flex-grow min-w-0">
                                        <div class="relative">
                                            <div>
                                                <p class="text-sm font-semibold text-gray-800 mb-2"
                                                    style="width: calc(100% - 80px);" x-text="item.name"></p>
                                                <p class="text-xs text-cyan-600 font-bold mb-2"
                                                    x-text="formatPrice(item.price)">
                                                </p>
                                                <p class="text-xs text-gray-500 mb-2" x-show="item.barcodeMain">
                                                    Barcode nhà sản xuất: <span class="font-mono"
                                                        x-text="item.barcodeMain"></span>
                                                </p>
                                                <div class="flex align-center items-center gap-2 mb-2">
                                                    <p class="text-xs mb-0"
                                                        :class="item.stockQty > 0 ? 'text-green-600' : 'text-red-600'">
                                                        Hiện có: <span x-text="item.stockQty" class="font-semibold"></span>
                                                        mã
                                                    </p>
                                                    <span class="text-sm text-gray-400 mb-1">||</span>
                                                    <p class="text-xs text-gray-700 mb-0">
                                                        SL trong giỏ: <span class="font-semibold"
                                                            x-text="item.lotBarcodes.length"></span>
                                                    </p>
                                                </div>
                                            </div>
                                            <div class="flex items-center gap-2 absolute top-0 right-0">
                                                <button x-show="item.isTracking"
                                                    class="btn-lotcode-add w-full mb-0 flex items-center justify-center gap-2 bg-cyan-50 hover:bg-cyan-100 text-cyan-700 border border-cyan-200 rounded-lg px-1 py-2 text-xs font-medium transition-colors"
                                                    x-on:click="openLotModalFromCart(item)"
                                                    :disabled="item.lotBarcodes.length >= item.stockQty"
                                                    :class="item.lotBarcodes.length >= item.stockQty ? 'opacity-50 cursor-not-allowed' : ''">
                                                    <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none"
                                                        viewBox="0 0 24 24" stroke="currentColor">
                                                        <path stroke-linecap="round" stroke-linejoin="round"
                                                            stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6" />
                                                    </svg>
                                                    <span>Thêm</span>
                                                </button>
                                                <button
                                                    class="remove-item-btn w-6 h-6 flex items-center justify-center bg-red-100 text-red-500 hover:bg-red-200 hover:text-red-700 rounded transition-colors"
                                                    x-on:click="removeFromCart(item)" title="Xóa sản phẩm">
                                                    <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none"
                                                        viewBox="0 0 24 24" stroke="currentColor">
                                                        <path stroke-linecap="round" stroke-linejoin="round"
                                                            stroke-width="2"
                                                            d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                                    </svg>
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Controls for Non-Tracking Products (quantity +/-) -->
                                <div x-show="!item.isTracking"
                                    class="mt-2 flex items-center justify-between bg-white rounded-lg border border-gray-200 px-2 py-1">
                                    <span class="text-xs text-gray-600">Số lượng:</span>
                                    <div class="flex items-center gap-2">
                                        <button
                                            class="qty-change-btn w-6 h-6 flex items-center justify-center bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-lg transition-colors font-bold text-xl"
                                            x-on:click="decreaseQtyNonTracking(item)" title="Giảm số lượng">
                                            −
                                        </button>
                                        <input type="number"
                                            class="w-12 text-center font-semibold text-gray-800 text-lg border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-cyan-400 [appearance:textfield] [&::-webkit-outer-spin-button]:appearance-none [&::-webkit-inner-spin-button]:appearance-none"
                                            :value="item.lotBarcodes.length" min="0" :max="item.stockQty"
                                            x-on:change="setQtyNonTracking(item, $event.target.value)"
                                            x-on:keydown.enter="$event.target.blur()" />
                                        <button
                                            class="qty-change-btn w-6 h-6 flex items-center justify-center bg-cyan-500 hover:bg-cyan-600 text-white rounded-lg transition-colors font-bold text-xl"
                                            x-on:click="addQtyNonTracking(item)"
                                            :disabled="item.lotBarcodes.length >= item.stockQty"
                                            :class="item.lotBarcodes.length >= item.stockQty ? 'opacity-50 cursor-not-allowed' : ''"
                                            title="Tăng số lượng">
                                            +
                                        </button>
                                    </div>
                                </div>

                                <!-- Controls for Tracking Products (lot selection button + lot list) -->
                                <div class="mt-2">
                                    <p class="text-xs font-semibold text-gray-700 mb-1">Mã định danh:</p>
                                    <div class="space-y-1 max-h-40 overflow-y-auto">
                                        <template x-for="(code, idx) in item.lotBarcodes" :key="code + '_' + idx">
                                            <div
                                                class="flex items-center justify-between bg-white rounded border border-gray-200 px-2 py-1">
                                                <span class="text-xs font-mono text-gray-700" x-text="code"></span>
                                                <button class="text-red-500 hover:text-red-700 text-xs"
                                                    x-on:click="removeLot(item, code)">Xóa</button>
                                            </div>
                                        </template>
                                    </div>
                                </div>
                            </div>
                        </template>
                    </div>
                </div>

                <!-- Payment Method -->
                <div class="cart-content-section-inner cart-payment-block p-2">
                    <p class="text-xs text-gray-500 mb-2">Phương thức thanh toán</p>
                    <div class="flex gap-2">
                        <button x-on:click="paymentMethod = 'cash'"
                            :class="paymentMethod === 'cash' ? 'bg-cyan-500 text-white' : 'bg-white text-gray-600 border border-gray-200'"
                            class="payment-method flex-1 py-2 rounded-lg text-sm font-medium transition-colors">Tiền
                            mặt</button>
                        <button x-on:click="paymentMethod = 'transfer'"
                            :class="paymentMethod === 'transfer' ? 'bg-cyan-500 text-white' : 'bg-white text-gray-600 border border-gray-200'"
                            class="payment-method flex-1 py-2 rounded-lg text-sm font-medium transition-colors">QR</button>
                        <button x-on:click="paymentMethod = 'card'"
                            :class="paymentMethod === 'card' ? 'bg-cyan-500 text-white' : 'bg-white text-gray-600 border border-gray-200'"
                            class="payment-method flex-1 py-2 rounded-lg text-sm font-medium transition-colors">Thẻ</button>
                    </div>
                </div>

            </div>



            <!-- Payment Section -->
            <div class=" payment-section p-3 border-gray-100 z-10 bg-blue-gray-50">


                <!-- Totals -->
                <div class="space-y-1 mb-2 cart-content-section-inner p-2">
                    <div class="flex justify-between text-sm">
                        <span class="text-gray-500">Tổng tiền hàng</span>
                        <span class="font-medium" x-text="formatPrice(getTotalPrice())"></span>
                    </div>
                    <div class="flex justify-between text-sm" x-show="getTotalTax() > 0">
                        <span class="text-orange-500">Tổng tiền thuế (VAT)</span>
                        <span class="font-medium text-orange-500" x-text="formatPrice(getTotalTax())"></span>
                    </div>
                    <div class="flex justify-between text-lg font-bold pt-1 border-t border-gray-200">
                        <span>Tổng thanh toán</span>
                        <span class="text-cyan-600" x-text="formatPrice(getTotalWithTax())"></span>
                    </div>
                </div>


                <!-- Action Buttons -->
                <div class="flex gap-2 cart-payment-section">
                    <button x-on:click="clearCart()"
                        class="cart-clear-btn w-12 h-12 flex items-center justify-center bg-red-100 text-red-600 rounded-xl hover:bg-red-200 transition-colors"
                        title="Xóa giỏ hàng">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24"
                            stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                        </svg>
                    </button>
                    <button x-on:click="submitOrder()" :disabled="!canSubmit()"
                        :class="canSubmit() ? 'bg-cyan-500 hover:bg-cyan-600' : 'bg-gray-300 cursor-not-allowed'"
                        class="cart-submit-btn flex-grow h-12 rounded-xl text-white font-bold text-lg transition-colors">
                        THANH TOÁN
                    </button>
                </div>
            </div>

        </div>
    <?php } ?>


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
                <p x-show="productDetail?.barcodeMain"><span class="font-semibold">Barcode chính:</span> <span
                        class="font-mono" x-text="productDetail?.barcodeMain"></span></p>
                <p><span class="font-semibold">Giá:</span> <span class="font-semibold text-cyan-600"
                        x-text="formatPrice(productDetail?.price)"></span></p>
                <p><span class="font-semibold">Hiện có:</span> <span x-text="productDetail?.stockQty"></span> mã</p>
                <div>
                    <p class="font-semibold">Mã định danh:</p>
                    <ul class="list-disc list-inside text-xs text-gray-600 space-y-1">
                        <template x-for="(code, idx) in productDetail?.lotBarcodes || []" :key="code + '_' + idx">
                            <li class="font-mono" x-text="code"></li>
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
        <div class="relative bg-white rounded-2xl w-full max-w-sm p-6 text-center">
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
                    class="flex-1 py-3 border border-gray-300 rounded-xl text-sm font-medium text-gray-700 hover:bg-gray-100">Hủy</button>
                <button x-on:click="confirmCloseTab()"
                    class="flex-1 py-3 bg-red-500 rounded-xl text-sm font-medium text-white hover:bg-red-600">Đóng</button>
            </div>
        </div>
    </div>

    <!-- Customer Modal -->
    <div x-show="showCustomerModal" class="fixed inset-0 z-50 flex items-center justify-center p-4" x-cloak>
        <div class="fixed inset-0 bg-black bg-opacity-50" x-on:click="closeCustomerModal()"></div>
        <div class="relative bg-white rounded-2xl w-full max-w-2xl max-h-[90vh] overflow-auto">
            <div class="sticky top-0 bg-white border-b px-6 py-4 flex items-center justify-between">
                <h2 class="text-lg font-bold text-gray-800"
                    x-text="isEditingCustomer ? 'Sửa khách hàng' : 'Thêm khách hàng'"></h2>
                <button x-on:click="closeCustomerModal()" class="text-gray-400 hover:text-gray-600">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24"
                        stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>
            <div class="p-6">
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Tên khách hàng</label>
                        <input type="text" x-model="newCustomer.name"
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:border-cyan-500" />
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Điện thoại <span
                                class="text-red-500">*</span></label>
                        <input type="text" x-model="newCustomer.phone" :disabled="isEditingCustomer"
                            :class="isEditingCustomer ? 'bg-gray-100 cursor-not-allowed' : ''"
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:border-cyan-500"
                            required />
                    </div>
                    <div class="col-span-2">
                        <label class="block text-sm font-medium text-gray-700 mb-1">Địa chỉ</label>
                        <input type="text" x-model="newCustomer.address"
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:border-cyan-500" />
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Email</label>
                        <input type="email" x-model="newCustomer.email"
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:border-cyan-500" />
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Ghi chú</label>
                        <input type="text" x-model="newCustomer.note"
                            class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:border-cyan-500" />
                    </div>
                </div>
            </div>
            <div class="sticky bottom-0 bg-gray-50 border-t px-6 py-4 flex justify-end gap-3">
                <button x-on:click="closeCustomerModal()"
                    class="px-6 py-2 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 hover:bg-gray-100">Bỏ
                    qua</button>
                <button x-on:click="saveCustomer()"
                    class="px-6 py-2 bg-cyan-500 rounded-lg text-sm font-medium text-white hover:bg-cyan-600">Lưu</button>
            </div>
        </div>
    </div>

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

    <!-- Order History Modal -->
    <div x-show="showOrderHistoryModal" class="fixed inset-0 z-50 flex items-center justify-center p-4" x-cloak>
        <div class="fixed inset-0 bg-black bg-opacity-50" x-on:click="showOrderHistoryModal = false"></div>
        <div class="relative bg-white rounded-2xl w-full max-w-4xl max-h-[85vh] overflow-auto">
            <div class="sticky top-0 bg-white border-b px-6 py-4 flex items-center justify-between">
                <h3 class="text-lg font-bold text-gray-800">Đơn hàng POS gần đây</h3>
                <button x-on:click="showOrderHistoryModal = false" class="text-gray-400 hover:text-gray-600">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24"
                        stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>
            <div class="p-6">
                <div x-show="isLoadingOrders" class="text-center text-gray-500 py-6">Đang tải...</div>
                <div x-show="!isLoadingOrders && orderHistory.length === 0" class="text-center text-gray-400 py-6">
                    Chưa
                    có đơn nào</div>
                <div x-show="!isLoadingOrders && orderHistory.length > 0" class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="text-left px-3 py-2">Mã HĐ</th>
                                <th class="text-center px-3 py-2">Trạng thái</th>
                                <th class="text-right px-3 py-2">Tổng tiền</th>
                                <th class="text-left px-3 py-2">Tạo lúc</th>
                            </tr>
                        </thead>
                        <tbody>
                            <template x-for="order in orderHistory" :key="order.id">
                                <tr class="border-b">
                                    <td class="px-3 py-2 font-medium" x-text="order.code"></td>
                                    <td class="px-3 py-2 text-center" x-text="order.status"></td>
                                    <td class="px-3 py-2 text-right" x-text="formatNumber(order.total)"></td>
                                    <td class="px-3 py-2" x-text="order.created_at"></td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- QR Code Modal (Bank Transfer) -->
    <div x-show="showQRModal" class="fixed inset-0 z-50 flex items-center justify-center p-4" x-cloak>
        <div class="fixed inset-0 bg-black bg-opacity-50" x-on:click="showQRModal = false"></div>
        <div class="relative bg-white rounded-2xl w-full max-w-sm overflow-hidden">
            <div class="p-6 text-center">
                <h3 class="text-lg font-bold text-gray-800 mb-2">Quét mã QR để thanh toán</h3>
                <p class="text-sm text-gray-500 mb-4">Số tiền: <span class="font-bold text-cyan-600"
                        x-text="formatPrice(getReceiptTotalPrice())"></span></p>
                <div class="bg-gray-100 rounded-xl p-4 mb-4">
                    <img :src="qrImageUrl" alt="QR Code" class="mx-auto max-w-full" />
                </div>
                <div class="text-left bg-cyan-50 rounded-lg p-3 text-sm">
                    <p><strong>Ngân hàng:</strong> <span x-text="bankInfo?.bankId || 'Chưa cấu hình'"></span></p>
                    <p><strong>Số TK:</strong> <span x-text="bankInfo?.accountNo || 'Chưa cấu hình'"></span></p>
                    <p><strong>Chủ TK:</strong> <span x-text="bankInfo?.accountName || 'Chưa cấu hình'"></span></p>
                    <p><strong>Nội dung:</strong> <span x-text="receiptNo"></span></p>
                </div>
            </div>
            <div class="p-4 bg-gray-50 border-t flex gap-3">
                <button x-on:click="showQRModal = false"
                    class="flex-1 py-3 border border-gray-300 rounded-xl text-sm font-medium text-gray-700 hover:bg-gray-100">Hủy</button>
                <button x-on:click="confirmBankTransfer()"
                    class="flex-1 py-3 bg-cyan-500 rounded-xl text-sm font-medium text-white hover:bg-cyan-600">Đã
                    thanh
                    toán</button>
            </div>
        </div>
    </div>

    <!-- Receipt Modal -->
    <div x-show="showReceiptModal" class="fixed inset-0 z-50 flex items-center justify-center p-4" x-cloak>
        <div class="fixed inset-0 bg-black bg-opacity-50"></div>
        <div class="relative bg-white rounded-2xl w-full max-w-sm overflow-hiddenmax-h-[90vh] overflow-y-auto">
            <div id="receipt-content" class="p-4 text-sm font-mono" style="font-family: 'Courier New', monospace;">

                <!-- 1. Logo -->
                <div class="text-center mb-2">
                    <img :src="storeLogo || '<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/images/logo.png'); ?>'"
                        alt="Logo" class="mx-auto h-12 mb-2" onerror="this.style.display='none'" />
                </div>

                <!-- 2. Store Name -->
                <div class="text-center">
                    <h2 class="text-base font-bold uppercase mb-0" x-text="storeName"></h2>
                </div>

                <!-- 3. Phone & Website -->
                <div class="text-center text-xs mb-1" x-show="storePhone || storeWebsite">
                    <p class="mb-1">
                        <span x-text="storePhone"></span>
                        <span x-show="storePhone && storeWebsite"> - </span>
                        <span x-text="storeWebsite"></span>
                    </p>
                </div>

                <!-- 4. Opening Hours -->
                <div class="text-center text-xs mb-3" x-show="storeHours">
                    <p>Giờ mở cửa: <span x-text="storeHours"></span></p>
                </div>

                <hr class="border-dashed border-gray-400 my-2">

                <!-- 5. Product List Header -->
                <div class="text-xs mb-1">
                    <div class="flex ">
                        <span class="w-1/3">SẢN PHẨM</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="w-1/3">MÃ HÀNG</span>
                        <span class="w-1/3 text-right">VAT</span>
                    </div>
                    <div class="flex ">
                        <span class="w-1/3">SỐ LƯỢNG</span>
                        <span class="w-1/3 text-center">ĐƠN GIÁ</span>
                        <span class="w-1/3 text-right">THÀNH TIỀN</span>
                    </div>
                </div>

                <hr class="border-double border-gray-600 my-1">

                <!-- Products -->
                <div class="space-y-2 mb-2">
                    <template x-for="item in getReceiptItems()" :key="item.productId">
                        <div class="text-xs">
                            <!-- Row 1: Product Name -->
                            <div class="font-medium uppercase" x-text="item.name"></div>

                            <!-- Row 2: Barcode + VAT -->
                            <div class="flex justify-between text-gray-600">
                                <span x-text="item.barcodeMain || '—'"></span>
                                <span x-show="item.tax > 0">VAT <span x-text="item.tax"></span>%</span>
                                <span x-show="!item.tax || item.tax == 0"></span>
                            </div>

                            <!-- Row 3: Qty, Unit Price, Total -->
                            <div class="flex">
                                <span class="w-1/3" x-text="item.qty"></span>
                                <span class="w-1/3 text-center" x-text="formatNumber(item.qty * item.price)"></span>
                                <span class="w-1/3 text-right font-medium"
                                    x-text="formatNumber(Math.round(item.qty * item.price * (1 + (item.tax || 0) / 100)))"></span>
                            </div>
                            <!-- Lot Details for Tracking Products -->
                            <template x-if="item.isTracking && item.lotDetails && item.lotDetails.length > 0">
                                <div class="mt-1 pl-2 border-l border-gray-300">
                                    <template x-for="(lot, idx) in item.lotDetails" :key="lot.barcode + '_' + idx">
                                        <div class="text-xs text-gray-500 font-mono">
                                            <span x-text="lot.barcode"></span>
                                            <span x-show="lot.exp_date" class="ml-1">- HSD: <span
                                                    x-text="lot.exp_date"></span></span>
                                        </div>
                                    </template>
                                </div>
                            </template>
                            <!-- Fallback: show lotBarcodes if lotDetails not available -->
                            <template
                                x-if="item.isTracking && (!item.lotDetails || item.lotDetails.length === 0) && item.lotBarcodes && item.lotBarcodes.length > 0">
                                <div class="mt-1 pl-2 border-l border-gray-300">
                                    <template x-for="(code, idx) in item.lotBarcodes" :key="code + '_' + idx">
                                        <div class="text-xs text-gray-500 font-mono" x-text="code"></div>
                                    </template>
                                </div>
                            </template>
                        </div>
                    </template>
                </div>

                <hr class="border-dashed border-gray-400 my-2">

                <!-- 6. Total Items Count -->
                <div class="flex justify-between text-xs mb-1">
                    <span class="font-bold">SỐ LƯỢNG MẶT HÀNG:</span>
                    <span class="font-bold" x-text="getReceiptTotalItemCount()"></span>
                </div>

                <!-- 7. Payment Method -->
                <div class="text-xs mb-1">
                    <div class="font-bold">PHƯƠNG THỨC THANH TOÁN:</div>
                    <div class="flex justify-between">
                        <span x-text="getPaymentMethodText()"></span>
                        <span x-text="formatNumber(getReceiptTotalWithTax())"></span>
                    </div>
                </div>

                <hr class="border-dashed border-gray-400 my-2">

                <!-- 8. Total -->
                <div class="flex justify-between text-sm font-bold mb-1">
                    <span>TỔNG THANH TOÁN:</span>
                    <span x-text="formatNumber(getReceiptTotalWithTax())"></span>
                </div>

                <!-- Change (if cash payment) -->
                <div x-show="paymentMethod === 'cash'" class="flex justify-between text-xs mb-1">
                    <span>TIỀN THỐI LẠI:</span>
                    <span x-text="formatNumber(getReceiptChange() > 0 ? getReceiptChange() : 0)"></span>
                </div>

                <hr class="border-dashed border-gray-400 my-2">

                <!-- 9. VAT Note -->
                <div class="text-xs text-center font-bold mb-2">
                    GIÁ TRÊN ĐÃ BAO GỒM THUẾ GTGT
                </div>

                <hr class="border-dashed border-gray-400 my-2">

                <!-- 10. Cashier Name -->
                <div class="text-xs mb-1">
                    <span class="font-bold">THU NGÂN:</span> <span x-text="cashierName"></span>
                </div>

                <!-- 11. Receipt No + DateTime -->
                <div class="text-xs mb-2">
                    <span class="font-bold">SỐ HĐ:</span> <span x-text="receiptNo"></span>
                    <span class="ml-4" style="float: right;" x-text="receiptDate"></span>
                </div>

                <hr class="border-dashed border-gray-400 my-2">

                <!-- 12. Return Policy -->
                <div class="text-xs text-center mb-3 leading-tight">
                    VUI LÒNG GIỮ LẠI PHIẾU ĐỂ CÓ THỂ ĐỔI, TRẢ HÀNG TRONG THỜI HẠN QUY ĐỊNH ĐƯỢC NIÊM YẾT TẠI QUẦY DỊCH
                    VỤ KHÁCH HÀNG
                </div>

                <hr class="border-dashed border-gray-400 my-2">

                <!-- 13. QR Code -->
                <div class="text-center mb-3" x-show="receiptNo">
                    <img :src="'https://api.qrserver.com/v1/create-qr-code/?size=100x100&data=' + encodeURIComponent(receiptNo)"
                        alt="QR Code" class="mx-auto w-20 h-20" />
                    <p class="text-xs text-gray-500 mt-1">Quét mã để tra cứu</p>
                </div>

                <!-- 14. Thank You -->
                <div class="text-center text-sm font-bold">
                    Cảm ơn Quý Khách!
                </div>
            </div>

            <div class="p-4 bg-gray-50 border-t relative">
                <!-- Loading Overlay -->
                <div x-show="isReceiptLoading"
                    class="absolute inset-0 bg-white bg-opacity-75 flex items-center justify-center z-10">
                    <div class="flex items-center gap-2">
                        <div class="spinner"></div>
                        <span class="text-sm text-gray-600">Đang xử lý...</span>
                    </div>
                </div>

                <div class="flex gap-3">
                    <button x-on:click="printReceipt()" :disabled="isReceiptLoading"
                        :class="isReceiptLoading ? 'opacity-60 cursor-not-allowed' : ''"
                        class="flex-1 py-3 bg-cyan-500 rounded-xl text-sm font-medium text-white hover:bg-cyan-600">In
                        hóa đơn</button>
                    <button x-on:click="markPrinted()"
                        :disabled="isReceiptLoading || isMarkingPrinted || !(lastOrderInfo && lastOrderInfo.order_id)"
                        class="flex-1 py-3 border border-cyan-500 text-cyan-600 rounded-xl text-sm font-medium hover:bg-cyan-50 disabled:opacity-60">Đã
                        in xong</button>
                    <button x-on:click="markNotPrinted()" :disabled="isReceiptLoading"
                        :class="isReceiptLoading ? 'opacity-60 cursor-not-allowed' : ''"
                        class="flex-1 py-3 border border-gray-300 rounded-xl text-sm font-medium text-gray-700 hover:bg-gray-100">Không
                        in được</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Barcode Scanner Modal (Bootstrap) -->
    <div class="modal fade" id="barcodeScannerModal" tabindex="-1" aria-labelledby="barcodeScannerModalLabel"
        aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header bg-cyan-500 text-white">
                    <h5 class="modal-title" id="barcodeScannerModalLabel">
                        <svg xmlns="http://www.w3.org/2000/svg" class="d-inline-block me-2"
                            style="width: 24px; height: 24px;" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm12 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z" />
                        </svg>
                        Quét Barcode
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"
                        aria-label="Close"></button>
                </div>
                <div class="modal-body p-0">
                    <!-- Camera preview area -->
                    <div id="barcode-reader" style="width: 100%; aspect-ratio: 16/9;"></div>
                    <!-- Scanned result display -->
                    <div id="barcode-result" class="p-3 bg-light border-top" style="display: none;">
                        <div class="d-flex align-items-center justify-content-between">
                            <div>
                                <small class="text-muted">Mã đã quét:</small>
                                <p class="mb-0 fw-bold" id="scanned-barcode-text"></p>
                            </div>
                            <button type="button" class="btn btn-success btn-sm" id="use-scanned-barcode">
                                <svg xmlns="http://www.w3.org/2000/svg" style="width: 16px; height: 16px;" class="me-1"
                                    fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M5 13l4 4L19 7" />
                                </svg>
                                Sử dụng
                            </button>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Đóng</button>
                </div>
            </div>
        </div>
    </div>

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
    <div x-show="showConfirmModal" class="fixed inset-0 z-[999] flex items-center justify-center p-4" x-cloak>
        <div class="fixed inset-0 bg-black bg-opacity-50" x-on:click="cancelConfirm()"></div>
        <div class="relative bg-white rounded-2xl w-full max-w-sm p-6 text-center">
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
            <div class="flex gap-3">
                <button x-on:click="cancelConfirm()"
                    class="flex-1 py-3 border border-gray-300 rounded-xl text-sm font-medium text-gray-700 hover:bg-gray-100">Hủy</button>
                <button x-on:click="confirmAction()"
                    class="flex-1 py-3 bg-cyan-500 rounded-xl text-sm font-medium text-white hover:bg-cyan-600">Xác
                    nhận</button>
            </div>
        </div>
    </div>

    <!-- Lot Selection Modal -->
    <div x-show="showLotSelectionModal" class="fixed inset-0 z-50 flex items-center justify-center p-4" x-cloak>
        <div class="fixed inset-0 bg-black bg-opacity-50" x-on:click="showLotSelectionModal = false"></div>
        <div class="relative bg-white rounded-2xl w-full max-h-[80vh] overflow-hidden flex flex-col">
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
                    <img :src="selectedProductForLot?.image || '<?php echo esc_url(plugins_url('assets/images/no-image.svg', dirname(dirname(__FILE__)))); ?>'"
                        class="w-16 h-16 rounded-lg object-cover bg-white flex-shrink-0 border border-gray-200 product-image"
                        onerror="this.src='<?php echo esc_url(plugins_url('assets/images/no-image.svg', dirname(dirname(__FILE__)))); ?>'" />
                    <div class="flex-grow">
                        <p class="font-medium text-gray-800 mb-1 lot-modal-product-name"
                            x-text="selectedProductForLot?.name"></p>
                        <div class="flex items-center flex-wrap gap-x-2 gap-y-1">
                            <p class="text-sm text-gray-500 mb-0" x-show="selectedProductForLot?.barcode_main">
                                Barcode
                                chính: <span class="font-bold" x-text="selectedProductForLot?.barcode_main"></span>
                            </p>
                            <span class="text-m text-gray-400 mb-0"
                                x-show="selectedProductForLot?.barcode_main">||</span>
                            <p class="text-sm text-gray-500 mb-0">Hiện có: <span
                                    x-text="selectedProductForLot?.stock_qty || 0" class="font-bold"></span> mã</p>
                        </div>
                    </div>
                </div>
            </div>

            <div class="px-6 pt-3">
                <input type="text" x-model="lotSearch" placeholder="Tìm mã định danh"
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
                                            Mã: <span x-text="lot.lot_code"></span>
                                        </span>
                                        <span x-show="lot.mfg_date">
                                            NSX: <span x-text="lot.mfg_date"></span>
                                        </span>
                                        <span x-show="lot.exp_date">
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
                                    <!-- Note: đang ở Hóa đơn X -->
                                    <p x-show="getTabIndexForLot(lot.barcode) > 0"
                                        class="text-xs text-orange-600 mt-1 mb-0 font-medium currently-in-tab-note">
                                        đang ở Hóa đơn <span x-text="getTabIndexForLot(lot.barcode)"></span>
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
                        class="px-6 py-2 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 hover:bg-gray-100">
                        Hủy
                    </button>
                    <button x-on:click="confirmLotSelection()" :disabled="selectedLots.length === 0"
                        :class="selectedLots.length === 0 ? 'bg-gray-300 cursor-not-allowed' : 'bg-cyan-500 hover:bg-cyan-600'"
                        class="px-6 py-2 rounded-lg text-sm font-medium text-white transition-colors">
                        Xác nhận
                    </button>
                </div>
            </div>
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
                    <img :src="selectedProductForQty?.image || '<?php echo esc_url(plugins_url('assets/images/no-image.svg', dirname(dirname(__FILE__)))); ?>'"
                        class="w-16 h-16 rounded-lg object-cover bg-white flex-shrink-0 border border-gray-200 product-image"
                        onerror="this.src='<?php echo esc_url(plugins_url('assets/images/no-image.svg', dirname(dirname(__FILE__)))); ?>'" />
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
                                    x-text="selectedProductForQty?.stock_qty || 0" class="font-bold"></span> mã</p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Quantity Controls -->
            <div class="px-6 py-6">
                <div class="flex items-center justify-center gap-6">
                    <button
                        class="qty-change-btn w-6 h-6 flex items-center justify-center bg-gray-200 hover:bg-gray-300 text-gray-700 rounded-xl transition-colors font-bold text-xl"
                        x-on:click="quantityToAdd > 1 && quantityToAdd--" :disabled="quantityToAdd <= 1"
                        :class="quantityToAdd <= 1 ? 'opacity-50 cursor-not-allowed' : ''">
                        −
                    </button>
                    <input type="number"
                        class="w-20 h-10 text-center font-bold text-xl text-gray-800 border-2 border-gray-300 rounded-lg focus:outline-none focus:border-cyan-500 [appearance:textfield] [&::-webkit-outer-spin-button]:appearance-none [&::-webkit-inner-spin-button]:appearance-none"
                        x-model.number="quantityToAdd" min="1" :max="getMaxQuantityToAdd()"
                        x-on:keydown.enter="confirmQuantitySelection()" />
                    <button
                        class="qty-change-btn w-6 h-6 flex items-center justify-center bg-cyan-500 hover:bg-cyan-600 text-white rounded-xl transition-colors font-bold text-xl"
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

    <!-- Category Selection Modal (for Mobile/Tablet < 1025px) -->
    <div x-show="showCategoryModal" class="fixed inset-0 z-50 flex items-center justify-center p-4" x-cloak>
        <div class="fixed inset-0 bg-black bg-opacity-50" x-on:click="showCategoryModal = false"></div>
        <div class="relative bg-white rounded-2xl w-full max-w-md max-h-[80vh] overflow-hidden flex flex-col">
            <div class="sticky top-0 bg-white border-b px-6 py-4 flex items-center justify-between">
                <h2 class="text-lg font-bold text-gray-800 mb-0">Chọn danh mục</h2>
                <button x-on:click="showCategoryModal = false" class="text-gray-400 hover:text-gray-600">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24"
                        stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <!-- Search -->
            <div class="p-4">
                <input type="text"
                    class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:border-cyan-500"
                    placeholder="Tìm danh mục..." x-model="categorySearch">
            </div>

            <!-- Category List -->
            <div class="flex-1 overflow-y-auto p-4">
                <div x-show="isLoadingCategories" class="text-center text-gray-500 py-6">Đang tải...</div>

                <div class="space-y-1" x-show="!isLoadingCategories">
                    <!-- All categories option -->
                    <div class="px-1 py-1 rounded-lg cursor-pointer hover:bg-cyan-50 text-base"
                        :class="selectedCategoryId === 0 ? 'bg-cyan-100 border border-cyan-300' : ''"
                        x-on:click="selectCategoryFromModal(0)">
                        Tất cả danh mục
                    </div>

                    <!-- Category tree -->
                    <template x-for="cat in filteredCategoryTree()" :key="cat.id">
                        <div class="rounded-lg cursor-pointer hover:bg-cyan-50 flex items-center" :class="[
                                selectedCategoryId === cat.id ? 'bg-cyan-100' : '',
                                cat.depth === 0 ? 'text-base font-medium p-3 cate-big' : 'text-sm text-gray-600 py-1.5 cate-child'
                            ]" :style="{ 
                                marginLeft: cat.depth > 0 ? (cat.depth * 12) + 'px' : '0',
                                paddingLeft: '12px'
                            }" x-on:click="selectCategoryFromModal(cat.id)">
                            <span x-show="cat.depth > 0" class="text-gray-400 mr-1" x-text="'↳'"></span>
                            <span x-text="cat.name"></span>
                        </div>
                    </template>
                </div>
            </div>
        </div>
    </div>

    <!-- Print Area -->
    <div id="print-area" class="print-area hidden"></div>

    <style>
        [x-cloak] {
            display: none !important;
        }

        .spinner {
            width: 16px;
            height: 16px;
            border: 2px solid #e5e7eb;
            border-top-color: #06b6d4;
            border-radius: 50%;
            animation: spin 0.6s linear infinite;
        }

        @keyframes spin {
            to {
                transform: rotate(360deg);
            }
        }
    </style>

    <?php wp_footer(); ?>
</body>

</html>