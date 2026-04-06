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
                <p class="text-sm text-gray-500 mb-0">Theo dõi hiệu suất ca bán, khung giờ đông khách và sản phẩm bán chạy.</p>
            </div>
        </div>
        <a href="<?php echo esc_url(home_url('pos')); ?>" class="text-sm text-gray-500 hover:text-gray-700">← Quay về POS</a>
    </div>

    <div class="bg-white rounded-2xl shadow-sm border border-gray-200 p-4 mb-6 space-y-4">
        <div class="flex flex-wrap gap-2" id="dashboard-presets">
            <button type="button" data-preset="today" class="dashboard-preset">Hôm nay</button>
            <button type="button" data-preset="yesterday" class="dashboard-preset">Hôm qua</button>
            <button type="button" data-preset="7days" class="dashboard-preset">7 ngày</button>
            <button type="button" data-preset="month" class="dashboard-preset">Tháng này</button>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-[1fr_1fr_auto] gap-3 items-end">
            <label class="block">
                <span class="text-xs font-semibold text-gray-500 uppercase tracking-wide">Từ ngày</span>
                <input id="dashboard-start-date" type="text" inputmode="numeric" placeholder="dd/mm/yyyy" autocomplete="off"
                    class="mt-1 w-full rounded-xl border border-gray-200 bg-gray-50 px-3 py-2.5 text-sm text-gray-700 focus:outline-none focus:ring-2 focus:ring-cyan-400">
            </label>
            <label class="block">
                <span class="text-xs font-semibold text-gray-500 uppercase tracking-wide">Đến ngày</span>
                <input id="dashboard-end-date" type="text" inputmode="numeric" placeholder="dd/mm/yyyy" autocomplete="off"
                    class="mt-1 w-full rounded-xl border border-gray-200 bg-gray-50 px-3 py-2.5 text-sm text-gray-700 focus:outline-none focus:ring-2 focus:ring-cyan-400">
            </label>
            <div class="flex gap-2">
                <button id="dashboard-apply-filter"
                    class="flex-1 rounded-xl px-4 py-2.5 text-sm font-semibold text-white bg-cyan-600 hover:bg-cyan-500 transition-colors">
                    Xem thống kê
                </button>
                <button id="dashboard-refresh"
                    class="rounded-xl border border-gray-200 px-4 py-2.5 text-sm font-semibold text-gray-600 hover:bg-gray-50 transition-colors">
                    Làm mới
                </button>
            </div>
        </div>

        <div class="flex flex-col gap-2 text-sm text-gray-500 md:flex-row md:items-center md:justify-between">
            <p id="dashboard-range-label" class="mb-0">Đang hiển thị dữ liệu hôm nay.</p>
            <div id="dashboard-loading" class="hidden items-center gap-2 text-sm text-gray-500">
                <div class="spinner"></div>
                <span>Đang tải dữ liệu...</span>
            </div>
        </div>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4 mb-4">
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
        <div class="dashboard-card">
            <span class="dashboard-card__label">TB / đơn</span>
            <strong id="dashboard-average-order" class="dashboard-card__value">0đ</strong>
            <span class="dashboard-card__hint">Giá trị trung bình mỗi đơn</span>
        </div>
        <div class="dashboard-card">
            <span class="dashboard-card__label">Tổng số món</span>
            <strong id="dashboard-total-items" class="dashboard-card__value">0</strong>
            <span class="dashboard-card__hint">Số món đã bán ra</span>
        </div>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-5 gap-4 mb-6">
        <div class="dashboard-card dashboard-card--soft">
            <span class="dashboard-card__label">Đơn chưa in</span>
            <strong id="dashboard-unprinted-orders" class="dashboard-card__value">0</strong>
        </div>
        <div class="dashboard-card dashboard-card--soft">
            <span class="dashboard-card__label">Đơn chờ duyệt</span>
            <strong id="dashboard-pending-orders" class="dashboard-card__value">0</strong>
        </div>
        <div class="dashboard-card dashboard-card--soft">
            <span class="dashboard-card__label">Đơn có khuyến mãi</span>
            <strong id="dashboard-promo-orders" class="dashboard-card__value">0</strong>
        </div>
        <div class="dashboard-card dashboard-card--soft">
            <span class="dashboard-card__label">Khách lẻ</span>
            <strong id="dashboard-guest-orders" class="dashboard-card__value">0</strong>
        </div>
        <div class="dashboard-card dashboard-card--soft">
            <span class="dashboard-card__label">Thành viên</span>
            <strong id="dashboard-member-orders" class="dashboard-card__value">0</strong>
        </div>
    </div>

    <div class="grid grid-cols-1 2xl:grid-cols-[1.45fr_1fr] gap-6">
        <section class="bg-white rounded-2xl shadow-sm border border-gray-200 p-4">
            <div class="flex flex-col gap-1 mb-4 md:flex-row md:items-center md:justify-between">
                <div>
                    <h2 class="text-lg font-semibold text-gray-800 mb-1">Khung giờ đông khách</h2>
                    <p class="text-sm text-gray-500 mb-0">Tổng hợp số đơn và doanh thu theo từng giờ trong khoảng đã chọn.</p>
                </div>
                <div class="rounded-xl bg-gray-50 border border-gray-200 px-3 py-2">
                    <p class="text-xs text-gray-500 mb-1">Giờ cao điểm</p>
                    <p id="dashboard-peak-hour" class="text-sm font-semibold text-gray-800 mb-0">Chưa có dữ liệu</p>
                </div>
            </div>
            <div id="dashboard-hourly-empty" class="hidden rounded-xl border border-dashed border-gray-200 bg-gray-50 px-4 py-10 text-center text-sm text-gray-400">
                Chưa có đơn hàng trong khoảng thời gian đã chọn.
            </div>
            <div id="dashboard-hourly-chart" class="dashboard-hourly-chart"></div>
        </section>

        <section class="bg-white rounded-2xl shadow-sm border border-gray-200 p-4">
            <div class="flex flex-col gap-1 mb-4 md:flex-row md:items-center md:justify-between">
                <div>
                    <h2 class="text-lg font-semibold text-gray-800 mb-1">Top sản phẩm bán chạy</h2>
                    <p class="text-sm text-gray-500 mb-0">Xếp theo số lượng bán ra trong khoảng đã chọn.</p>
                </div>
                <span class="inline-flex items-center rounded-full bg-gray-100 px-3 py-1 text-xs font-semibold text-gray-600">Top 10</span>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead>
                        <tr class="border-b border-gray-200 text-left text-xs uppercase tracking-wide text-gray-500">
                            <th class="px-3 py-3">#</th>
                            <th class="px-3 py-3">Sản phẩm</th>
                            <th class="px-3 py-3">Barcode</th>
                            <th class="px-3 py-3 text-right">SL bán</th>
                            <th class="px-3 py-3 text-right">Doanh thu</th>
                        </tr>
                    </thead>
                    <tbody id="dashboard-top-products"></tbody>
                </table>
            </div>
        </section>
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

    .dashboard-preset {
        border: 1px solid rgba(148, 163, 184, 0.25);
        background: #f8fafc;
        color: #475569;
        border-radius: 9999px;
        padding: 0.55rem 0.95rem;
        font-size: 0.875rem;
        font-weight: 600;
        transition: all 0.18s ease;
    }

    .dashboard-preset:hover,
    .dashboard-preset.is-active {
        background: color-mix(in srgb, var(--pos-accent) 12%, white);
        border-color: color-mix(in srgb, var(--pos-accent) 35%, transparent);
        color: var(--pos-accent);
    }

    .dashboard-card {
        display: flex;
        flex-direction: column;
        gap: 0.35rem;
        min-height: 8.75rem;
        padding: 1rem 1.1rem;
        border-radius: 1.15rem;
        border: 1px solid rgba(148, 163, 184, 0.18);
        background: linear-gradient(145deg, color-mix(in srgb, var(--pos-accent) 7%, white), #ffffff 52%);
        box-shadow: 0 18px 36px rgba(15, 23, 42, 0.06);
    }

    .dashboard-card--soft {
        min-height: 7.5rem;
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
        font-size: clamp(1.65rem, 2.8vw, 2.2rem);
        line-height: 1.1;
        color: #0f172a;
    }

    .dashboard-card__hint {
        margin-top: auto;
        font-size: 0.8rem;
        color: #64748b;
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