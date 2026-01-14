<?php
/**
 * Template: POS Frontend - Sản phẩm sắp hết hạn
 * 
 * @package WooCommerce Point Of Sale
 * @since 1.0.2
 */

// Exit if accessed directly
defined('ABSPATH') || exit;

global $wpdb, $current_user;

// Kiểm tra đăng nhập
if (!is_user_logged_in()) {
    wp_redirect(home_url('pos-login'));
    exit;
}

include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-sidebar.php';
include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-layout-common.php';
?>

<?php tgs_pos_layout_header('POS Expiring', 'expiring'); ?>

<style>
    .tgs-expiring-pos-container {
        padding: 20px;
        max-width: 1400px;
        margin: 0 auto;
        min-height: calc(100vh - 80px);
    }

    .tgs-expiring-pos-header {
        /* background: #fff; */
        /* padding: 20px; */
        /* border-radius: 8px; */
        margin-bottom: 20px;
        /* box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1); */
    }

    .tgs-expiring-pos-filters {
        display: flex;
        gap: 15px;
        align-items: center;
        flex-wrap: wrap;
    }

    .tgs-expiring-pos-filters select,
    .tgs-expiring-pos-filters input {
        padding: 8px 12px;
        border: 1px solid #ddd;
        border-radius: 4px;
        font-size: 14px;
    }

    .tgs-expiring-pos-table {
        background: #fff;
        border-radius: 8px;
        overflow: hidden;
        box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
    }

    .tgs-expiring-pos-table table {
        width: 100%;
        border-collapse: collapse;
    }

    .tgs-expiring-pos-table th {
        background: #2271b1;
        color: white;
        padding: 12px;
        text-align: left;
        font-weight: 600;
    }

    .tgs-expiring-pos-table td {
        padding: 12px;
        border-bottom: 1px solid #eee;
    }

    .tgs-expiring-pos-table tr:hover {
        background: #f9f9f9;
    }

    .tgs-days-badge {
        display: inline-block;
        padding: 4px 8px;
        border-radius: 4px;
        font-size: 12px;
        font-weight: bold;
    }

    .tgs-days-critical {
        background: #dc3545;
        color: white;
    }

    .tgs-days-warning {
        background: #ffc107;
        color: #000;
    }

    .tgs-days-normal {
        background: #28a745;
        color: white;
    }

    .tgs-barcode {
        font-family: 'Courier New', monospace;
        font-weight: bold;
        color: #2271b1;
    }

    .tgs-loading {
        text-align: center;
        padding: 40px;
        color: #666;
    }

    .tgs-empty {
        text-align: center;
        padding: 60px;
        color: #999;
    }

    .tgs-product-name {
        font-weight: 600;
        color: #1d2327;
    }

    .tgs-view-lots-btn {
        padding: 6px 12px;
        background: #2271b1;
        color: white;
        border: none;
        border-radius: 4px;
        cursor: pointer;
        font-size: 12px;
    }

    .tgs-view-lots-btn:hover {
        background: #135e96;
    }

    /* Mobile Menu Overlay */
    .mobile-menu-overlay {
        display: none;
        position: fixed;
        inset: 0;
        background: rgba(0, 0, 0, 0.5);
        z-index: 40;
    }

    .mobile-menu-overlay.active {
        display: block;
    }

    /* Mobile sidebar styles */
    @media (max-width: 1024px) {
        .sidebar-panel {
            position: fixed !important;
            left: 0;
            top: 0;
            height: 100vh;
            transform: translateX(-100%);
            transition: transform 0.3s ease;
            z-index: 50;
        }

        .sidebar-panel.open {
            transform: translateX(0);
        }

        #mobile-menu-toggle {
            display: flex !important;
        }
    }

    @media (min-width: 1025px) {
        #mobile-menu-toggle {
            display: none !important;
        }
    }
</style>

<!-- Mobile Menu Overlay -->
<div class="mobile-menu-overlay" id="mobile-menu-overlay" onclick="closeMobileMenu()"></div>

<div class="tgs-expiring-pos-container p-3 sm:p-4 md:p-5 lg:p-6 min-h-screen">
    <div class="tgs-expiring-pos-header">
        <div class="flex items-center justify-between mb-4">
            <div class="flex items-center gap-3">
                <!-- Mobile Menu Toggle Button -->
                <button id="mobile-menu-toggle"
                    class="w-10 h-10 bg-cyan-600 text-white rounded-lg flex items-center justify-center lg:hidden"
                    style="background-color: var(--pos-accent);" onclick="toggleMobileMenu()">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24"
                        stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M4 6h16M4 12h16M4 18h16" />
                    </svg>
                </button>
                <h1 class="text-xl font-bold pos-accent mb-0">Sản phẩm sắp hết hạn</h1>
            </div>
            <a href="<?php echo esc_url(home_url('pos')); ?>" class="text-sm text-gray-500 hover:text-gray-700">← Quay
                về
                POS</a>
        </div>

        <div class="tgs-expiring-pos-filters flex flex-col sm:flex-row flex-wrap gap-3 items-start sm:items-center">
            <label class="flex flex-col sm:flex-row sm:items-center gap-2 w-full sm:w-auto">
                <strong class="text-sm md:text-base whitespace-nowrap">Hiển thị sản phẩm hết hạn trong:</strong>
                <select id="tgs-days-filter" class="border rounded-lg px-3 py-2 text-sm w-full sm:w-auto">
                    <option value="7">7 ngày</option>
                    <option value="15">15 ngày</option>
                    <option value="30" selected>30 ngày</option>
                    <option value="60">60 ngày</option>
                    <option value="90">90 ngày</option>
                </select>
            </label>
            <button type="button"
                class="pos-accent-bg text-white rounded-lg px-4 py-5 text-sm font-medium hover:opacity-90 transition w-full sm:w-auto"
                id="tgs-refresh-btn">Làm mới</button>
        </div>
    </div>
    <span id="tgs-total-count" class="font-bold text-cyan-600 text-sm md:text-base sm:ml-auto"></span>

    <div class="tgs-expiring-pos-table bg-white rounded-lg shadow overflow-hidden">
        <div id="tgs-loading" class="tgs-loading p-8 md:p-10 text-center text-gray-500" style="display: none;">
            <p class="text-sm md:text-base">Đang tải dữ liệu...</p>
        </div>
        <div id="tgs-empty" class="tgs-empty p-8 md:p-12 text-center text-gray-400" style="display: none;">
            <p class="text-sm md:text-base">Không có sản phẩm phù hợp.</p>
        </div>
        <div id="tgs-table-container" class="overflow-x-auto" style="display: none;">
            <table id="tgs-expiring-table" class="min-w-full text-xs sm:text-sm">
                <thead class="bg-cyan-500 text-white">
                    <tr>
                        <th class="px-2 py-2 md:px-3 md:py-3 text-left font-semibold whitespace-nowrap">STT</th>
                        <th class="px-2 py-2 md:px-3 md:py-3 text-left font-semibold whitespace-nowrap">Tên sản phẩm
                        </th>
                        <th
                            class="px-2 py-2 md:px-3 md:py-3 text-left font-semibold whitespace-nowrap hidden sm:table-cell">
                            Barcode nhà sản xuất</th>
                        <th
                            class="px-2 py-2 md:px-3 md:py-3 text-left font-semibold whitespace-nowrap hidden md:table-cell">
                            Số lot</th>
                        <th class="px-2 py-2 md:px-3 md:py-3 text-left font-semibold whitespace-nowrap">Hết hạn</th>
                        <th class="px-2 py-2 md:px-3 md:py-3 text-left font-semibold whitespace-nowrap">Còn lại</th>
                        <th class="px-2 py-2 md:px-3 md:py-3 text-left font-semibold whitespace-nowrap">Chi tiết</th>
                    </tr>
                </thead>
                <tbody id="tgs-expiring-tbody" class="divide-y divide-gray-200">
                    <!-- Dữ liệu sẽ được load bằng AJAX -->
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
    jQuery(document).ready(function ($) {
        var nonce = '<?php echo wp_create_nonce('tgs_pos_nonce'); ?>';
        var ajaxUrl = '<?php echo admin_url('admin-ajax.php'); ?>';

        function loadExpiringProducts() {
            var days = $('#tgs-days-filter').val();

            $('#tgs-loading').show();
            $('#tgs-empty').hide();
            $('#tgs-table-container').hide();
            $('#tgs-expiring-tbody').empty();

            $.ajax({
                url: ajaxUrl,
                type: 'POST',
                data: {
                    action: 'tgs_pos_get_expiring_products',
                    days: days,
                    nonce: nonce
                },
                success: function (response) {
                    $('#tgs-loading').hide();

                    if (!response.success || !response.data || !response.data.products) {
                        $('#tgs-empty').show();
                        $('#tgs-total-count').text('0 sản phẩm');
                        return;
                    }

                    var products = response.data.products;
                    $('#tgs-total-count').text(products.length + ' sản phẩm');

                    if (products.length === 0) {
                        $('#tgs-empty').show();
                        return;
                    }

                    $('#tgs-table-container').show();

                    products.forEach(function (product, index) {
                        var daysClass = 'tgs-days-normal';
                        var daysText = product.min_days_remaining + ' ngày';

                        if (product.min_days_remaining < 0) {
                            daysClass = 'tgs-days-critical';
                            daysText = 'Đã hết hạn (' + Math.abs(product.min_days_remaining) + ' ngày)';
                        } else if (product.min_days_remaining <= 7) {
                            daysClass = 'tgs-days-critical';
                        } else if (product.min_days_remaining <= 15) {
                            daysClass = 'tgs-days-warning';
                        }

                        // Tìm ngày hết hạn sớm nhất
                        var earliestExp = product.lots[0].exp_date_formatted;
                        var earliestDays = product.lots[0].days_remaining;
                        product.lots.forEach(function (lot) {
                            if (lot.days_remaining < earliestDays) {
                                earliestExp = lot.exp_date_formatted;
                                earliestDays = lot.days_remaining;
                            }
                        });

                        var row = '<tr class="hover:bg-gray-50">';
                        row += '<td class="px-2 py-2 md:px-3 md:py-3 whitespace-nowrap">' + (index + 1) + '</td>';
                        row += '<td class="px-2 py-2 md:px-3 md:py-3"><span class="tgs-product-name font-semibold text-gray-800">' + escapeHtml(product.product_name) + '</span>';
                        if (product.is_tracking) {
                            row += ' <small class="text-gray-500 text-xs">(Theo dõi lô)</small>';
                        }
                        row += '</td>';
                        row += '<td class="px-2 py-2 md:px-3 md:py-3 hidden sm:table-cell"><span class="tgs-barcode font-mono font-bold text-cyan-600">' + (product.barcode_main || '—') + '</span></td>';
                        row += '<td class="px-2 py-2 md:px-3 md:py-3 hidden md:table-cell"><strong>' + product.total_lots + '</strong> lot</td>';
                        row += '<td class="px-2 py-2 md:px-3 md:py-3 whitespace-nowrap">' + earliestExp + '</td>';
                        row += '<td class="px-2 py-2 md:px-3 md:py-3"><span class="tgs-days-badge ' + daysClass + ' inline-block px-2 py-1 rounded text-xs font-bold whitespace-nowrap">' + daysText + '</span></td>';
                        row += '<td class="px-2 py-2 md:px-3 md:py-3"><button type="button" class="tgs-view-lots-btn pos-accent-bg text-white px-2 py-1 md:px-3 md:py-1.5 rounded text-xs font-medium hover:opacity-90 transition" data-product-id="' + product.product_id + '" data-woo-id="' + (product.woo_product_id || '') + '">Xem</button></td>';
                        row += '</tr>';

                        $('#tgs-expiring-tbody').append(row);
                    });
                },
                error: function () {
                    $('#tgs-loading').hide();
                    $('#tgs-empty').show();
                    $('#tgs-empty').html('<p style="color: #dc3545;">❌ Lỗi khi tải dữ liệu. Vui lòng thử lại.</p>');
                }
            });
        }

        function escapeHtml(text) {
            var map = {
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#039;'
            };
            return text ? text.replace(/[&<>"']/g, function (m) { return map[m]; }) : '';
        }

        // Load dữ liệu khi trang load
        loadExpiringProducts();

        // Filter khi thay đổi
        $('#tgs-days-filter').on('change', function () {
            loadExpiringProducts();
        });

        // Refresh button
        $('#tgs-refresh-btn').on('click', function () {
            loadExpiringProducts();
        });

        // View lots detail
        $(document).on('click', '.tgs-view-lots-btn', function () {
            var $btn = $(this);
            var productId = $btn.data('product-id');
            var wooId = $btn.data('woo-id');

            // Tìm product trong data
            var days = $('#tgs-days-filter').val();

            $.ajax({
                url: ajaxUrl,
                type: 'POST',
                data: {
                    action: 'tgs_pos_get_expiring_products',
                    days: days,
                    nonce: nonce
                },
                success: function (response) {
                    if (!response.success || !response.data) return;

                    var product = response.data.products.find(function (p) {
                        return p.product_id == productId;
                    });

                    if (!product) return;

                    // Tạo modal hiển thị chi tiết lot
                    var modalHtml = '<div id="tgs-lots-modal" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 99999;">';
                    modalHtml += '<div style="position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%); background: white; padding: 20px; border-radius: 8px; max-width: 800px; width: 90%; max-height: 80vh; overflow-y: auto;">';
                    modalHtml += '<h2 class="text-lg" style="margin-top: 0;">Chi tiết Lô hàng: ' + escapeHtml(product.product_name) + '</h2>';
                    modalHtml += '<p><strong>Tổng số lot:</strong> ' + product.total_lots + '</p>';
                    modalHtml += '<table style="width: 100%; border-collapse: collapse; margin-top: 15px;">';
                    modalHtml += '<thead><tr style="background: #f5f5f5;"><th style="padding: 8px; text-align: left;">Mã định danh</th><th style="padding: 8px; text-align: left;">Mã Lô</th><th style="padding: 8px; text-align: left;">HSD</th><th style="padding: 8px; text-align: left;">Còn lại</th></tr></thead>';
                    modalHtml += '<tbody>';

                    product.lots.forEach(function (lot) {
                        var daysClass = '';
                        var daysText = '';
                        if (lot.days_remaining < 0) {
                            daysClass = 'tgs-days-critical';
                            daysText = 'Đã hết hạn (' + Math.abs(lot.days_remaining) + ' ngày)';
                        } else if (lot.days_remaining <= 7) {
                            daysClass = 'tgs-days-critical';
                            daysText = lot.days_remaining + ' ngày';
                        } else if (lot.days_remaining <= 15) {
                            daysClass = 'tgs-days-warning';
                            daysText = lot.days_remaining + ' ngày';
                        } else {
                            daysClass = 'tgs-days-normal';
                            daysText = lot.days_remaining + ' ngày';
                        }

                        modalHtml += '<tr>';
                        modalHtml += '<td style="padding: 8px; font-family: monospace; font-weight: bold; color: #2271b1;">' + (lot.barcode || '—') + '</td>';
                        modalHtml += '<td style="padding: 8px;">' + (lot.lot_code || '—') + '</td>';
                        modalHtml += '<td style="padding: 8px;">' + lot.exp_date_formatted + '</td>';
                        modalHtml += '<td style="padding: 8px;"><span class="tgs-days-badge whitespace-nowrap ' + daysClass + '">' + daysText + '</span></td>';
                        modalHtml += '</tr>';
                    });

                    modalHtml += '</tbody></table>';
                    modalHtml += '<div style="margin-top: 20px; text-align: right;">';
                    modalHtml += '<button type="button" class="button" id="tgs-close-modal">Đóng</button>';
                    if (wooId) {
                        modalHtml += '<a href="' + '<?php echo admin_url('post.php?post='); ?>' + wooId + '&action=edit" target="_blank" class="button button-primary" style="margin-left: 10px;">Sửa sản phẩm WooCommerce</a>';
                    }
                    modalHtml += '</div>';
                    modalHtml += '</div></div>';

                    $('body').append(modalHtml);
                    $('#tgs-lots-modal').fadeIn(200);

                    $('#tgs-close-modal').on('click', function () {
                        $('#tgs-lots-modal').fadeOut(200, function () {
                            $(this).remove();
                        });
                    });

                    $(document).on('keydown', function (e) {
                        if (e.keyCode === 27) {
                            $('#tgs-close-modal').click();
                        }
                    });
                }
            });
        });
    });

    // Mobile menu functions
    function toggleMobileMenu() {
        const sidebar = document.querySelector('.sidebar-panel');
        const overlay = document.getElementById('mobile-menu-overlay');
        sidebar.classList.toggle('open');
        overlay.classList.toggle('active');
    }

    function closeMobileMenu() {
        const sidebar = document.querySelector('.sidebar-panel');
        const overlay = document.getElementById('mobile-menu-overlay');
        sidebar.classList.remove('open');
        overlay.classList.remove('active');
    }
</script>

<?php tgs_pos_layout_footer(); ?>