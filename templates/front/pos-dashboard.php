<?php

/**
 * POS Dashboard Page - thống kê vận hành bán hàng theo ngày/khoảng ngày
 */
if (!defined('ABSPATH')) {
    exit;
}

include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-sidebar.php';
include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-layout-common.php';

tgs_pos_layout_header('POS Dashboard', 'dashboard');

$dashboard_js_ver = filemtime(TMDPOS_PLUGIN_PATH . 'assets/js/pos-stats-dashboard.js');
?>

<div id="tgs-pos-dashboard-page" class="flex-1 overflow-y-auto p-6">
    <div class="flex flex-col gap-4 xl:flex-row xl:items-start xl:justify-between mb-6">
        <div class="flex items-center gap-3">
            <button id="mobile-menu-toggle"
                class="w-10 h-10 bg-cyan-600 text-white rounded-lg flex items-center justify-center lg:hidden"
                style="background-color: var(--pos-accent);" onclick="toggleMobileMenu()">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24"
                    stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                </svg>
            </button>
            <div>
                <h1 class="text-2xl font-bold pos-accent mb-1">Thống kê bán hàng</h1>
            </div>
        </div>
        <a href="<?php echo esc_url(home_url('pos')); ?>" class="text-sm text-gray-500 hover:text-gray-700">← Quay về POS</a>
    </div>

    <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4 mb-4">
        <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
            <label class="block">
                <span class="text-xs text-gray-500 font-semibold uppercase tracking-wide">Từ ngày</span>
                <input type="date" id="dashboard-start-date" class="mt-1 w-full h-10 rounded-lg border border-gray-200 px-3 text-sm bg-gray-50 focus:outline-none focus:ring-2 focus:ring-cyan-400">
            </label>
            <label class="block">
                <span class="text-xs text-gray-500 font-semibold uppercase tracking-wide">Đến ngày</span>
                <input type="date" id="dashboard-end-date" class="mt-1 w-full h-10 rounded-lg border border-gray-200 px-3 text-sm bg-gray-50 focus:outline-none focus:ring-2 focus:ring-cyan-400">
            </label>
            <button type="button" id="dashboard-apply-filter" class="h-10 mt-auto px-4 rounded-lg border border-cyan-200 text-sm font-medium text-cyan-700 bg-cyan-50 hover:bg-cyan-100">
                Lọc theo ngày
            </button>
            <button type="button" id="dashboard-reset-date" class="h-10 mt-auto px-4 rounded-lg border border-gray-200 text-sm font-medium text-gray-600 hover:bg-gray-50">
                Hôm nay
            </button>
        </div>
        <div class="mt-3 flex items-center justify-between gap-3">
            <p id="dashboard-range-label" class="text-sm text-gray-500">Đang hiển thị dữ liệu hôm nay.</p>
            <div id="dashboard-loading" class="hidden items-center gap-2 text-sm text-gray-500 shrink-0">
                <div class="spinner"></div>
                <span>Đang tải dữ liệu...</span>
            </div>
        </div>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-3 gap-3 mb-5">
        <div class="dashboard-card">
            <span class="dashboard-card__label">Doanh thu</span>
            <strong id="dashboard-total-revenue" class="dashboard-card__value">0đ</strong>
            <span class="dashboard-card__hint">Tổng doanh thu trong khoảng chọn</span>
        </div>
        <div class="dashboard-card">
            <span class="dashboard-card__label">Số đơn</span>
            <strong id="dashboard-total-orders" class="dashboard-card__value">0</strong>
            <span class="dashboard-card__hint">Tổng số đơn POS</span>
        </div>
        <div class="dashboard-card dashboard-card--soft">
            <span class="dashboard-card__label">Đơn có khuyến mãi</span>
            <strong id="dashboard-promo-orders" class="dashboard-card__value">0</strong>
            <span class="dashboard-card__hint">Số đơn có áp dụng ưu đãi</span>
        </div>
    </div>

    <!-- All Sold Products Section -->
    <section class="bg-white rounded-2xl shadow-sm border border-gray-200 p-4 mb-6">
        <div class="flex flex-col gap-1 mb-4 md:flex-row md:items-center md:justify-between">
            <div>
                <h2 class="text-lg font-semibold text-gray-800 mb-1">Thống kê sản phẩm</h2>
                <p class="text-sm text-gray-500 mb-0">Theo dõi toàn bộ hàng bán và hàng tặng trong khoảng thời gian đã chọn.</p>
            </div>
            <button id="dashboard-export-products-btn" 
                class="h-10 px-4 rounded-lg border border-amber-200 text-sm text-white font-medium bg-cyan-500 hover:bg-cyan-600 whitespace-nowrap">
                📊 Xuất Excel
            </button>
        </div>
        <div class="mb-3 inline-flex gap-2 rounded-xl bg-gray-50 p-1 border border-gray-200" id="dashboard-products-tabs">
            <button type="button" id="dashboard-products-tab-sold" data-tab="sold" class="dashboard-products-tab is-active">Hàng bán</button>
            <button type="button" id="dashboard-products-tab-gift" data-tab="gift" class="dashboard-products-tab">Hàng tặng</button>
        </div>
        <div class="overflow-x-auto pos-table-scroll-frame">
            <table class="min-w-full text-sm" id="dashboard-products-table">
                <thead>
                    <tr class="border-b border-gray-200 text-left text-xs uppercase tracking-wide text-gray-500">
                        <th class="px-3 py-3">#</th>
                        <th class="px-3 py-3">Sản phẩm</th>
                        <th class="px-3 py-3">SKU</th>
                        <th class="px-3 py-3 text-right">Tồn đầu</th>
                        <th class="px-3 py-3 text-right">SL bán</th>
                        <th class="px-3 py-3 text-right">Tồn cuối</th>
                    </tr>
                    <tr class="border-b border-gray-200 bg-white">
                        <th class="px-3 py-2"><input type="text" data-col-filter="index" class="dashboard-column-filter" placeholder="Lọc #"></th>
                        <th class="px-3 py-2"><input type="text" data-col-filter="name" class="dashboard-column-filter" placeholder="Lọc sản phẩm"></th>
                        <th class="px-3 py-2"><input type="text" data-col-filter="sku" class="dashboard-column-filter" placeholder="Lọc SKU"></th>
                        <th class="px-3 py-2"><input type="text" data-col-filter="beginning" class="dashboard-column-filter" placeholder="Lọc tồn đầu"></th>
                        <th class="px-3 py-2"><input type="text" data-col-filter="sold" class="dashboard-column-filter" placeholder="Lọc SL bán"></th>
                        <th class="px-3 py-2"><input type="text" data-col-filter="ending" class="dashboard-column-filter" placeholder="Lọc tồn cuối"></th>
                    </tr>
                </thead>
                <tbody id="dashboard-all-products"></tbody>
            </table>
        </div>
    </section>

</div>

<button id="dashboard-open-hourly-modal-fixed" type="button" class="dashboard-hourly-floating-btn">
    Giờ đông khách
</button>

<div id="dashboard-hourly-modal" class="fixed inset-0 z-50 items-center justify-center p-4 hidden">
    <div class="fixed inset-0 bg-black bg-opacity-50" data-hourly-close="1"></div>
    <div class="relative bg-white rounded-2xl w-full max-w-6xl max-h-[88vh] overflow-hidden flex flex-col">
        <div class="px-6 py-4 border-b border-gray-200 flex items-center justify-between gap-3">
            <div>
                <h3 class="text-lg font-semibold text-gray-900 mb-1">Khung giờ đông khách</h3>
                <p class="text-sm text-gray-500 mb-0">Tổng hợp số đơn và doanh thu theo từng giờ trong khoảng đã chọn.</p>
            </div>
            <button type="button" class="w-10 h-10 rounded-full inline-flex items-center justify-center text-gray-500 hover:text-gray-700 hover:bg-gray-100" data-hourly-close="1" aria-label="Đóng modal">
                ✕
            </button>
        </div>
        <div class="p-6 overflow-y-auto">
            <div class="rounded-xl bg-gray-50 border border-gray-200 px-3 py-2 mb-4 inline-block">
                <p class="text-xs text-gray-500 mb-1">Giờ cao điểm</p>
                <p id="dashboard-modal-peak-hour" class="text-sm font-semibold text-gray-800 mb-0">Chưa có dữ liệu</p>
            </div>
            <div id="dashboard-hourly-empty" class="hidden rounded-xl border border-dashed border-gray-200 bg-gray-50 px-4 py-10 text-center text-sm text-gray-400">
                Chưa có đơn hàng trong khoảng thời gian đã chọn.
            </div>
            <div id="dashboard-hourly-chart" class="dashboard-hourly-chart"></div>
        </div>
    </div>
</div>

<!-- Excel Export Modal -->
<div id="dashboard-export-modal" class="fixed inset-0 z-50 items-center justify-center p-4 hidden">
    <div class="fixed inset-0 bg-black bg-opacity-50" onclick="closeDashboardExportModal()"></div>
    <div class="relative bg-white rounded-2xl w-full max-w-md">
        <div class="p-6 border-b border-gray-200">
            <h3 class="text-lg font-semibold text-gray-900 mb-1">Chọn cột để xuất Excel</h3>
            <p class="text-sm text-gray-500 mb-0">Chọn các cột bạn muốn xuất vào file Excel</p>
        </div>

        <div class="p-6 space-y-3 max-h-80 overflow-y-auto">
            <label class="flex items-center gap-3 cursor-pointer">
                <input type="checkbox" id="export-col-stt" class="dashboard-export-checkbox" checked data-col="stt">
                <span class="text-sm text-gray-700"># (STT)</span>
            </label>
            <label class="flex items-center gap-3 cursor-pointer">
                <input type="checkbox" id="export-col-product" class="dashboard-export-checkbox" checked data-col="product_name">
                <span class="text-sm text-gray-700">Sản phẩm</span>
            </label>
            <label class="flex items-center gap-3 cursor-pointer">
                <input type="checkbox" id="export-col-sku" class="dashboard-export-checkbox" checked data-col="product_sku">
                <span class="text-sm text-gray-700">SKU</span>
            </label>
            <label class="flex items-center gap-3 cursor-pointer">
                <input type="checkbox" id="export-col-beginning" class="dashboard-export-checkbox" checked data-col="beginning_inventory">
                <span class="text-sm text-gray-700">Tồn đầu</span>
            </label>
            <label class="flex items-center gap-3 cursor-pointer">
                <input type="checkbox" id="export-col-qty" class="dashboard-export-checkbox" checked data-col="qty_sold">
                <span class="text-sm text-gray-700">SL bán</span>
            </label>
            <label class="flex items-center gap-3 cursor-pointer">
                <input type="checkbox" id="export-col-ending" class="dashboard-export-checkbox" checked data-col="ending_inventory">
                <span class="text-sm text-gray-700">Tồn cuối</span>
            </label>

        </div>

        <div class="p-6 bg-gray-50 border-t border-gray-200 flex gap-3">
            <button onclick="closeDashboardExportModal()"
                class="flex-1 py-3 border border-gray-300 rounded-xl text-sm font-medium text-gray-700 hover:bg-gray-100">
                Hủy
            </button>
            <button onclick="exportDashboardProductsToExcel()"
                class="flex-1 py-3 bg-cyan-500 rounded-xl text-sm font-medium text-white hover:bg-amber-600">
                Xuất Excel
            </button>
        </div>
    </div>
</div>

<div class="mobile-menu-overlay" id="mobile-menu-overlay" onclick="closeMobileMenu()"></div>

<style>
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

    .dashboard-products-tab {
        border: 1px solid transparent;
        background: transparent;
        color: #475569;
        border-radius: 0.75rem;
        padding: 0.45rem 0.9rem;
        font-size: 0.875rem;
        font-weight: 600;
        transition: all 0.18s ease;
    }

    .dashboard-products-tab:hover,
    .dashboard-products-tab.is-active {
        background: #ffffff;
        border-color: color-mix(in srgb, var(--pos-accent) 35%, transparent);
        color: var(--pos-accent);
        box-shadow: 0 6px 14px rgba(15, 23, 42, 0.08);
    }

    .dashboard-card {
        display: flex;
        flex-direction: column;
        gap: 0.2rem;
        min-height: 5.9rem;
        padding: 0.75rem 1rem;
        border-radius: 1rem;
        border: 1px solid rgba(148, 163, 184, 0.18);
        background: #ffffff;
        box-shadow: 0 8px 18px rgba(15, 23, 42, 0.04);
    }

    .dashboard-card--soft {
        min-height: 5.9rem;
        background: #ffffff;
    }

    .dashboard-card__label {
        font-size: 0.75rem;
        font-weight: 700;
        letter-spacing: 0.08em;
        text-transform: uppercase;
        color: #64748b;
    }

    .dashboard-card__value {
        font-size: clamp(1.1rem, 1.8vw, 1.9rem);
        line-height: 1.1;
        color: #0f172a;
    }

    .dashboard-card__hint {
        margin-top: auto;
        font-size: 0.75rem;
        color: #64748b;
    }

    .dashboard-column-filter {
        width: 100%;
        border: 1px solid #e5e7eb;
        border-radius: 8px;
        padding: 7px 9px;
        font-size: 13px;
        font-weight: 500;
        color: #4b5563;
        background: #f9fafb;
        outline: none;
    }

    .dashboard-column-filter:focus {
        border-color: var(--pos-accent);
        box-shadow: 0 0 0 2px color-mix(in srgb, var(--pos-accent) 20%, transparent);
        background: #fff;
    }

    .pos-table-scroll-frame {
        max-height: min(62vh, 700px);
        overflow: auto;
    }

    #dashboard-products-table thead tr:first-child th {
        position: sticky;
        top: 0;
        z-index: 30;
        background: #fff;
    }

    #dashboard-products-table thead tr:nth-child(2) th {
        position: sticky;
        top: 44px;
        z-index: 29;
        background: #fff;
    }

    .dashboard-hourly-floating-btn {
        position: fixed;
        right: 20px;
        bottom: 20px;
        z-index: 45;
        border: 1px solid color-mix(in srgb, var(--pos-accent) 35%, transparent);
        background: var(--pos-accent);
        color: #fff;
        border-radius: 9999px;
        padding: 12px 18px;
        font-size: 13px;
        font-weight: 700;
        box-shadow: 0 14px 26px color-mix(in srgb, var(--pos-accent) 35%, transparent);
    }

    .dashboard-hourly-chart {
        display: grid;
        grid-template-columns: repeat(24, minmax(0, 1fr));
        gap: 0.5rem;
        align-items: end;
        min-height: 18rem;
    }

    .dashboard-hourly-bar {
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: 0.35rem;
        min-width: 0;
    }

    .dashboard-hourly-bar__count {
        font-size: 0.7rem;
        font-weight: 700;
        color: #475569;
        min-height: 1rem;
    }

    .dashboard-hourly-bar__track {
        width: 100%;
        height: 11rem;
        border-radius: 9999px;
        background: linear-gradient(180deg, rgba(226, 232, 240, 0.55) 0%, rgba(226, 232, 240, 0.18) 100%);
        display: flex;
        align-items: flex-end;
        overflow: hidden;
    }

    .dashboard-hourly-bar__fill {
        width: 100%;
        min-height: 0.2rem;
        border-radius: 9999px;
        background: linear-gradient(180deg, color-mix(in srgb, var(--pos-accent) 72%, white) 0%, var(--pos-accent) 100%);
        box-shadow: 0 12px 26px color-mix(in srgb, var(--pos-accent) 35%, transparent);
    }

    .dashboard-hourly-bar__label {
        font-size: 0.72rem;
        font-weight: 700;
        color: #334155;
    }

    .dashboard-hourly-bar__revenue {
        font-size: 0.65rem;
        color: #64748b;
        text-align: center;
        line-height: 1.2;
        word-break: break-word;
    }

    @media (max-width: 767px) {
        .dashboard-hourly-chart {
            grid-template-columns: repeat(12, minmax(0, 1fr));
            overflow-x: auto;
            padding-bottom: 0.5rem;
            min-width: 48rem;
        }
    }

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

<script src="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/js/pos-stats-dashboard.js'); ?>?ver=<?php echo esc_attr($dashboard_js_ver); ?>"></script>

<script>
    function toggleMobileMenu() {
        const sidebar = document.querySelector('.sidebar-panel');
        const overlay = document.getElementById('mobile-menu-overlay');
        if (!sidebar || !overlay) {
            return;
        }

        sidebar.classList.toggle('open');
        overlay.classList.toggle('active');
    }

    function closeMobileMenu() {
        const sidebar = document.querySelector('.sidebar-panel');
        const overlay = document.getElementById('mobile-menu-overlay');
        if (!sidebar || !overlay) {
            return;
        }

        sidebar.classList.remove('open');
        overlay.classList.remove('active');
    }
</script>

<?php tgs_pos_layout_footer(); ?>