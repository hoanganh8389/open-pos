<?php

/**
 * POS Orders Page - xem danh sách đơn POS gần đây
 */
if (!defined('ABSPATH'))
    exit;
$nonce = wp_create_nonce('tmd_pos_nonce');
include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-sidebar.php';
include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-layout-common.php';

tgs_pos_layout_header('POS Orders', 'orders');
?>

<div class="flex-1 overflow-y-auto p-6">
    <div class="flex items-center justify-between mb-4">
        <div class="flex items-center gap-3">
            <!-- Mobile Menu Toggle Button -->
            <button id="mobile-menu-toggle"
                class="w-10 h-10 bg-cyan-600 text-white rounded-lg flex items-center justify-center lg:hidden"
                style="background-color: var(--pos-accent);" onclick="toggleMobileMenu()">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24"
                    stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                </svg>
            </button>
            <h1 class="text-xl font-bold pos-accent mb-0">Lịch sử đơn hàng gần đây</h1>
        </div>
        <a href="<?php echo esc_url(home_url('pos')); ?>" class="text-sm text-gray-500 hover:text-gray-700">← Quay về
            POS</a>
    </div>

    <!-- Search Bar -->
    <div class="bg-white rounded-xl shadow p-4 mb-4 space-y-4">
        <div class="flex flex-col lg:flex-row lg:items-center gap-3">
            <div class="relative flex-1 min-w-0">
                <div class="absolute left-3 top-1/2 transform -translate-y-1/2 text-gray-400">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24"
                        stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                    </svg>
                </div>
                <input type="text" id="order-search" placeholder="Tìm mã đơn, mã định danh lô, khách, SĐT, thu ngân hoặc KM..."
                    class="w-full bg-gray-50 rounded-lg text-sm h-10 pl-10 pr-3 focus:outline-none focus:ring-2 focus:ring-cyan-400 border border-gray-200">
            </div>
            <select id="order-filter"
                class="border border-gray-200 rounded-lg px-3 py-2 text-sm bg-gray-50 focus:outline-none focus:ring-2 focus:ring-cyan-400">
                <option value="all">Tất cả</option>
                <option value="printed">Đã in</option>
                <option value="unprinted">Chưa in</option>
            </select>
            <select id="order-status-filter"
                class="border border-gray-200 rounded-lg px-3 py-2 text-sm bg-gray-50 focus:outline-none focus:ring-2 focus:ring-cyan-400">
                <option value="all">Mọi trạng thái đơn</option>
                <option value="Nháp">Nháp</option>
                <option value="Chờ duyệt">Chờ duyệt</option>
                <option value="Đã duyệt">Đã duyệt</option>
                <option value="Từ chối">Từ chối</option>
                <option value="Hoàn tất">Hoàn tất</option>
            </select>
            <button id="reset-order-filters"
                class="h-10 px-4 rounded-lg border border-gray-200 text-sm font-medium text-gray-600 hover:bg-gray-50 whitespace-nowrap">
                Xóa lọc
            </button>
            <button id="order-export-excel"
                class="h-10 px-4 rounded-lg border border-amber-200 text-sm font-medium text-amber-700 bg-amber-50 hover:bg-amber-100 whitespace-nowrap">
                Xuất Excel
            </button>
        </div>

        <div class="flex flex-wrap gap-2" id="date-filter-chips">
            <button type="button" data-date-filter="today"
                class="date-filter-chip px-3 py-1.5 rounded-full text-sm font-medium bg-cyan-600 text-white">Hôm nay</button>
            <button type="button" data-date-filter="yesterday"
                class="date-filter-chip px-3 py-1.5 rounded-full text-sm font-medium bg-gray-100 text-gray-600 hover:bg-gray-200">Hôm qua</button>
            <button type="button" data-date-filter="7days"
                class="date-filter-chip px-3 py-1.5 rounded-full text-sm font-medium bg-gray-100 text-gray-600 hover:bg-gray-200">7 ngày</button>
            <button type="button" data-date-filter="month"
                class="date-filter-chip px-3 py-1.5 rounded-full text-sm font-medium bg-gray-100 text-gray-600 hover:bg-gray-200">Tháng này</button>
            <button type="button" data-date-filter="all"
                class="date-filter-chip px-3 py-1.5 rounded-full text-sm font-medium bg-gray-100 text-gray-600 hover:bg-gray-200">Tất cả</button>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-3">
            <label class="block">
                <span class="text-xs font-semibold text-gray-500 uppercase tracking-wide">Từ ngày</span>
                <input id="order-start-date" type="text" inputmode="numeric" placeholder="dd/mm/yyyy" autocomplete="off"
                    class="mt-1 w-full border border-gray-200 rounded-lg px-3 py-2 text-sm bg-gray-50 focus:outline-none focus:ring-2 focus:ring-cyan-400">
            </label>
            <label class="block">
                <span class="text-xs font-semibold text-gray-500 uppercase tracking-wide">Đến ngày</span>
                <input id="order-end-date" type="text" inputmode="numeric" placeholder="dd/mm/yyyy" autocomplete="off"
                    class="mt-1 w-full border border-gray-200 rounded-lg px-3 py-2 text-sm bg-gray-50 focus:outline-none focus:ring-2 focus:ring-cyan-400">
            </label>
            <button id="order-apply-date-range"
                class="h-10 mt-auto px-4 rounded-lg border border-cyan-200 text-sm font-medium text-cyan-700 bg-cyan-50 hover:bg-cyan-100 whitespace-nowrap">
                Áp dụng ngày cụ thể
            </button>
            <button id="order-clear-date-range"
                class="h-10 mt-auto px-4 rounded-lg border border-gray-200 text-sm font-medium text-gray-600 hover:bg-gray-50 whitespace-nowrap">
                Xóa ngày cụ thể
            </button>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-3">
            <select id="order-amount-filter"
                class="border border-gray-200 rounded-lg px-3 py-2 text-sm bg-gray-50 focus:outline-none focus:ring-2 focus:ring-cyan-400">
                <option value="all">Mọi giá trị đơn</option>
                <option value="under_200">Dưới 200.000đ</option>
                <option value="200_500">200.000đ - 500.000đ</option>
                <option value="500_1000">500.000đ - 1.000.000đ</option>
                <option value="above_1000">Trên 1.000.000đ</option>
            </select>
            <select id="order-payment-filter"
                class="border border-gray-200 rounded-lg px-3 py-2 text-sm bg-gray-50 focus:outline-none focus:ring-2 focus:ring-cyan-400">
                <option value="all">Mọi thanh toán</option>
                <option value="cash">Tiền mặt</option>
                <option value="transfer">Chuyển khoản</option>
                <option value="qr">QR CODE</option>
                <option value="card">Thẻ</option>
                <option value="split">Hỗn hợp</option>
            </select>
            <select id="order-promo-filter"
                class="border border-gray-200 rounded-lg px-3 py-2 text-sm bg-gray-50 focus:outline-none focus:ring-2 focus:ring-cyan-400">
                <option value="all">Mọi khuyến mãi</option>
                <option value="with_promo">Có khuyến mãi</option>
                <option value="without_promo">Không khuyến mãi</option>
                <option value="with_points">Có điểm thưởng/đổi điểm</option>
                <option value="with_gifts">Có quà hoặc voucher</option>
            </select>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-3">
            <select id="order-customer-filter"
                class="border border-gray-200 rounded-lg px-3 py-2 text-sm bg-gray-50 focus:outline-none focus:ring-2 focus:ring-cyan-400">
                <option value="all">Mọi khách hàng</option>
                <option value="__guest__">Khách lẻ</option>
                <option value="__member__">Khách thành viên</option>
            </select>
            <select id="order-cashier-filter"
                class="border border-gray-200 rounded-lg px-3 py-2 text-sm bg-gray-50 focus:outline-none focus:ring-2 focus:ring-cyan-400">
                <option value="all">Mọi thu ngân</option>
            </select>
            <select id="order-sort"
                class="border border-gray-200 rounded-lg px-3 py-2 text-sm bg-gray-50 focus:outline-none focus:ring-2 focus:ring-cyan-400">
                <option value="newest">Mới nhất</option>
                <option value="oldest">Cũ nhất</option>
                <option value="total_desc">Giá trị cao nhất</option>
                <option value="total_asc">Giá trị thấp nhất</option>
                <option value="items_desc">Nhiều món nhất</option>
            </select>
        </div>
        <div id="order-loading" class="text-gray-500 text-sm mt-2 hidden items-center gap-2">
            <div class="spinner"></div>
            <span>Đang tải...</span>
        </div>
    </div>

    <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 mb-4">
        <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4">
            <div class="text-xs text-gray-500 mb-1">Số đơn</div>
            <div id="orders-stat-count" class="text-xl font-bold text-gray-900">0</div>
        </div>
        <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4">
            <div class="text-xs text-gray-500 mb-1">Doanh thu lọc</div>
            <div id="orders-stat-total" class="text-xl font-bold text-cyan-600">0đ</div>
        </div>
        <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4">
            <div class="text-xs text-gray-500 mb-1">TB / đơn</div>
            <div id="orders-stat-average" class="text-xl font-bold text-emerald-600">0đ</div>
        </div>
        <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4">
            <div class="text-xs text-gray-500 mb-1">Chưa in</div>
            <div id="orders-stat-unprinted" class="text-xl font-bold text-amber-600">0</div>
        </div>
    </div>

    <!-- Note -->
    <div class="text-xs text-gray-500 mb-3 text-center">
        💡 Bấm vào một dòng để xem chi tiết. Dùng hàng lọc ngay dưới header để tìm nhanh theo cột.
    </div>

    <div class="tgs-orders-table-wrap">
        <table class="tgs-orders-table">
            <thead>
                <tr>
                    <th>Mã đơn</th>
                    <th>Khách hàng</th>
                    <th>SĐT</th>
                    <th>Thu ngân</th>
                    <th>Thanh toán</th>
                    <th>Trạng thái</th>
                    <th>Tổng tiền</th>
                    <th>Số món</th>
                    <th>Tạo lúc</th>
                    <th>Cập nhật</th>
                    <th>Thao tác</th>
                </tr>
                <tr class="tgs-orders-filter-row">
                    <th><input id="order-column-code" class="tgs-orders-filter-input" type="text" placeholder="Lọc mã đơn"></th>
                    <th><input id="order-column-customer" class="tgs-orders-filter-input" type="text" placeholder="Lọc khách hàng"></th>
                    <th><input id="order-column-phone" class="tgs-orders-filter-input" type="text" placeholder="Lọc SĐT"></th>
                    <th><input id="order-column-cashier" class="tgs-orders-filter-input" type="text" placeholder="Lọc thu ngân"></th>
                    <th><input id="order-column-payment" class="tgs-orders-filter-input" type="text" placeholder="Lọc thanh toán"></th>
                    <th><input id="order-column-status" class="tgs-orders-filter-input" type="text" placeholder="Lọc trạng thái"></th>
                    <th><input id="order-column-total" class="tgs-orders-filter-input" type="text" placeholder="Lọc tổng tiền"></th>
                    <th><input id="order-column-items" class="tgs-orders-filter-input" type="text" placeholder="Lọc số món"></th>
                    <th><input id="order-column-created" class="tgs-orders-filter-input" type="text" placeholder="Lọc ngày tạo"></th>
                    <th><input id="order-column-updated" class="tgs-orders-filter-input" type="text" placeholder="Lọc cập nhật"></th>
                    <th></th>
                </tr>
            </thead>
            <tbody id="order-table-body"></tbody>
        </table>
    </div>

    <div id="order-pagination" class="mt-5 hidden bg-white rounded-xl shadow-sm border border-gray-200 p-4 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3">
        <div id="order-pagination-summary" class="text-sm text-gray-600">Hiển thị 0 đơn</div>
        <div class="flex flex-wrap items-center gap-2 justify-end">
            <label for="order-per-page" class="text-sm text-gray-600">Mỗi trang</label>
            <select id="order-per-page" class="h-10 rounded-lg border border-gray-200 px-3 text-sm bg-white text-gray-700 focus:outline-none focus:ring-2 focus:ring-cyan-400">
                <option value="18">18</option>
                <option value="36">36</option>
                <option value="60">60</option>
            </select>
            <button type="button" id="order-page-prev" class="h-10 px-4 rounded-lg border border-gray-200 text-sm font-medium text-gray-600 hover:bg-gray-50">
                Trang trước
            </button>
            <div id="order-page-indicator" class="min-w-[108px] text-center text-sm font-medium text-gray-700">Trang 1 / 1</div>
            <div class="flex items-center gap-2">
                <input type="number" id="order-page-jump" min="1" value="1" class="h-10 w-20 rounded-lg border border-gray-200 px-3 text-sm text-gray-700 focus:outline-none focus:ring-2 focus:ring-cyan-400" placeholder="Trang">
                <button type="button" id="order-page-go" class="h-10 px-4 rounded-lg border border-gray-200 text-sm font-medium text-gray-600 hover:bg-gray-50">
                    Đi tới
                </button>
            </div>
            <button type="button" id="order-page-next" class="h-10 px-4 rounded-lg border border-gray-200 text-sm font-medium text-gray-600 hover:bg-gray-50">
                Trang sau
            </button>
        </div>
    </div>

    <!-- Empty State -->
    <div id="order-empty" class="hidden text-center py-12">
        <svg xmlns="http://www.w3.org/2000/svg" class="h-16 w-16 mx-auto text-gray-300 mb-3" fill="none"
            viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
        </svg>
        <p class="text-gray-400">Chưa có đơn hàng nào</p>
    </div>
</div>
</div>

<!-- Order Detail Modal -->
<div id="order-detail-modal" class="fixed inset-0 z-50 items-center justify-center p-4 hidden">
    <div class="fixed inset-0 bg-black bg-opacity-50" onclick="closeOrderDetail()"></div>
    <div class="relative bg-white rounded-2xl w-full max-w-lg max-h-[85vh] overflow-hidden flex flex-col">
        <div id="order-detail-content" class="overflow-y-auto flex-1">
            <!-- Loading -->
            <div id="order-detail-loading" class="text-center text-gray-500 py-8">
                <div class="spinner mx-auto mb-2"></div>
                <span>Đang tải chi tiết...</span>
            </div>
            <!-- Receipt Content - rendered by JavaScript -->
            <div id="order-detail-body" class="hidden">
                <!-- Will be populated by renderReceiptContent() -->
            </div>
        </div>

        <div class="p-4 bg-gray-50 border-t flex gap-3">
            <button onclick="reprintOrder()" id="reprint-btn"
                class="flex-1 py-3 bg-cyan-500 rounded-xl text-sm font-medium text-white hover:bg-cyan-600">
                In lại
            </button>
            <button onclick="markCurrentOrderPrinted()" id="mark-printed-btn"
                class="flex-1 py-3 bg-amber-500 rounded-xl text-sm font-medium text-white hover:bg-amber-600 hidden">
                Đánh dấu đã in
            </button>
            <button onclick="openReturnModalFromDetail()" id="detail-return-btn"
                class="flex-1 py-3 bg-rose-500 rounded-xl text-sm font-medium text-white hover:bg-rose-600">
                Hoàn hàng
            </button>
            <button onclick="closeOrderDetail()"
                class="flex-1 py-3 border border-gray-300 rounded-xl text-sm font-medium text-gray-700 hover:bg-gray-100">
                Đóng
            </button>
        </div>
    </div>
</div>

<div id="quick-order-drawer" class="fixed inset-y-0 right-0 z-50 hidden w-full max-w-md bg-white shadow-2xl border-l border-gray-200 translate-x-full transition-transform duration-300 ease-out">
    <div class="h-full flex flex-col">
        <div class="flex items-center justify-between px-5 py-4 border-b border-gray-200">
            <div>
                <p class="text-xs uppercase tracking-wide text-gray-400">Xem nhanh</p>
                <h3 class="text-lg font-bold text-gray-900">Thông tin đơn hàng</h3>
            </div>
            <button type="button" id="quick-order-drawer-close" class="w-9 h-9 rounded-full hover:bg-gray-100 text-gray-500">
                ✕
            </button>
        </div>

        <div id="quick-order-drawer-loading" class="flex-1 hidden items-center justify-center text-gray-500 text-sm">
            <div class="spinner mr-2"></div>
            <span>Đang tải thông tin đơn...</span>
        </div>

        <div id="quick-order-drawer-body" class="hidden flex-1 overflow-y-auto px-5 py-4"></div>

        <div class="border-t border-gray-200 bg-gray-50 p-4 grid grid-cols-2 gap-3">
            <button type="button" id="quick-order-copy-btn" class="h-10 rounded-lg border border-gray-200 bg-white text-sm font-medium text-gray-700 hover:bg-gray-100">
                Sao chép mã
            </button>
            <button type="button" id="quick-order-print-btn" class="h-10 rounded-lg bg-cyan-500 text-sm font-medium text-white hover:bg-cyan-600">
                In lại
            </button>
            <button type="button" id="quick-order-mark-btn" class="h-10 rounded-lg bg-amber-500 text-sm font-medium text-white hover:bg-amber-600 hidden">
                Đánh dấu đã in
            </button>
            <button type="button" id="quick-order-return-btn" class="h-10 rounded-lg bg-rose-500 text-sm font-medium text-white hover:bg-rose-600">
                Hoàn hàng
            </button>
            <button type="button" id="quick-order-full-btn" class="h-10 rounded-lg border border-gray-200 bg-white text-sm font-medium text-gray-700 hover:bg-gray-100 col-span-2">
                Mở hóa đơn đầy đủ
            </button>
        </div>
    </div>
</div>

<div id="quick-order-drawer-overlay" class="hidden fixed inset-0 z-40 bg-black bg-opacity-30"></div>

<div id="order-toast" class="hidden fixed bottom-4 right-4 rounded-xl bg-gray-900 text-white text-sm px-4 py-3 shadow-2xl" style="z-index: 70;"></div>

<style>
    .pos-accent,
    .text-cyan-600,
    .text-cyan-700 {
        color: var(--pos-accent) !important;
    }

    .bg-cyan-500,
    .bg-cyan-600 {
        background-color: var(--pos-accent) !important;
    }

    .bg-cyan-50 {
        background-color: color-mix(in srgb, var(--pos-accent) 10%, white) !important;
    }

    .bg-cyan-100 {
        background-color: color-mix(in srgb, var(--pos-accent) 16%, white) !important;
    }

    .border-cyan-100 {
        border-color: color-mix(in srgb, var(--pos-accent) 22%, white) !important;
    }

    .border-cyan-400 {
        border-color: color-mix(in srgb, var(--pos-accent) 60%, white) !important;
    }

    .border-cyan-500 {
        border-color: var(--pos-accent) !important;
    }

    .hover\:bg-cyan-50:hover {
        background-color: color-mix(in srgb, var(--pos-accent) 10%, white) !important;
    }

    .hover\:bg-cyan-100:hover {
        background-color: color-mix(in srgb, var(--pos-accent) 16%, white) !important;
    }

    .hover\:bg-cyan-600:hover {
        background-color: var(--pos-accent) !important;
        filter: brightness(0.96);
    }

    .hover\:border-cyan-400:hover {
        border-color: color-mix(in srgb, var(--pos-accent) 60%, white) !important;
    }

    .focus\:ring-cyan-400:focus {
        border-color: var(--pos-accent) !important;
        box-shadow: 0 0 0 2px color-mix(in srgb, var(--pos-accent) 22%, transparent) !important;
    }

    .spinner {
        width: 20px;
        height: 20px;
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

    /* Order Card Styles */
    .order-card {
        transition: all 0.2s ease;
    }

    .order-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.1), 0 8px 10px -6px rgba(0, 0, 0, 0.1);
    }

    .order-card:active {
        transform: translateY(0);
    }

    .tgs-orders-table-wrap {
        overflow-x: auto;
        border: 1px solid rgba(15, 23, 42, 0.08);
        border-radius: 24px;
        background: #fff;
        box-shadow: 0 18px 44px rgba(15, 23, 42, 0.06);
    }

    .tgs-orders-table {
        width: 100%;
        min-width: 1600px;
        border-collapse: separate;
        border-spacing: 0;
    }

    .tgs-orders-table thead tr:first-child th {
        background: linear-gradient(180deg, #f9fafb 0%, #eef6f8 100%);
        color: #1f2937;
        padding: 14px 14px;
        text-align: left;
        font-size: 12px;
        font-weight: 700;
        letter-spacing: 0.04em;
        text-transform: uppercase;
        border-bottom: 1px solid rgba(15, 23, 42, 0.08);
        vertical-align: bottom;
        white-space: nowrap;
    }

    .tgs-orders-table thead tr.tgs-orders-filter-row th {
        background: #f8fafc;
        padding: 10px 12px 14px;
        border-bottom: 1px solid rgba(15, 23, 42, 0.08);
    }

    .tgs-orders-filter-input {
        width: 100%;
        border: 1px solid rgba(15, 23, 42, 0.12);
        border-radius: 14px;
        background: #fff;
        padding: 9px 11px;
        font-size: 12px;
        color: #0f172a;
        outline: none;
        transition: border-color 0.2s ease, box-shadow 0.2s ease;
    }

    .tgs-orders-filter-input:focus {
        border-color: var(--pos-accent);
        box-shadow: 0 0 0 3px rgba(6, 182, 212, 0.14);
    }

    .tgs-orders-filter-input::placeholder {
        color: #94a3b8;
    }

    .tgs-orders-table tbody tr {
        transition: background-color 0.15s ease;
    }

    .tgs-orders-table tbody tr:hover {
        background: #f8fafc;
    }

    .tgs-orders-table td {
        padding: 14px 14px;
        border-bottom: 1px solid rgba(15, 23, 42, 0.06);
        vertical-align: top;
    }

    .tgs-orders-table tbody tr:last-child td {
        border-bottom: none;
    }

    .tgs-orders-cell-muted {
        color: #64748b;
        font-size: 12px;
    }

    .tgs-orders-action-btn {
        height: 34px;
        padding: 0 12px;
        border-radius: 10px;
        font-size: 12px;
        font-weight: 600;
        border: 1px solid transparent;
        transition: all 0.2s ease;
        white-space: nowrap;
    }

    .tgs-orders-action-btn:hover {
        transform: translateY(-1px);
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

    .quick-order-drawer-open {
        overflow: hidden;
    }
</style>

<!-- Mobile Menu Overlay -->
<div class="mobile-menu-overlay" id="mobile-menu-overlay" onclick="closeMobileMenu()"></div>

<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
<script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
<script src="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/js/pos-receipt-template.js'); ?>"></script>
<script>
    const ajaxUrl = '<?php echo admin_url('admin-ajax.php'); ?>';
    const nonce = '<?php echo esc_js($nonce); ?>';
    const storeConfig = {
        name: '<?php echo esc_js(get_bloginfo('name')); ?>',
        logo: '<?php echo esc_js(get_option('tgs_shop_logo', '')); ?>',
        defaultLogo: '<?php echo esc_js(TMDPOS_PLUGIN_URL . 'assets/images/logo.webp'); ?>',
        phone: '<?php echo esc_js(get_option('tgs_shop_phone', '1900636605')); ?>',
        website: '<?php echo esc_js(get_option('tgs_shop_website', 'www.thegioisua.com')); ?>',
        hours: '<?php echo esc_js(get_option('tgs_shop_hours', '7h - 21h30')); ?>'
    };
    let orders = [];
    let printedFilter = 'all';
    let searchQuery = '';
    let dateFilter = 'today';
    let customDateStart = '';
    let customDateEnd = '';
    let statusFilter = 'all';
    let amountFilter = 'all';
    let paymentFilter = 'all';
    let promotionFilter = 'all';
    let customerFilter = 'all';
    let cashierFilter = 'all';
    let sortFilter = 'newest';
    let orderColumnFilters = {
        code: '',
        customer: '',
        phone: '',
        cashier: '',
        payment: '',
        status: '',
        total: '',
        items: '',
        created: '',
        updated: '',
    };
    let currentOrderDetail = null;
    let currentQuickOrder = null;
    const orderDetailCache = {};
    const ORDER_FILTER_LAST_STATE_KEY = 'tgs_pos_orders_filter_last_v1';
    const DEFAULT_ORDER_PER_PAGE = 18;
    let orderPerPage = DEFAULT_ORDER_PER_PAGE;
    let currentPage = 1;
    let paginationState = {
        page: 1,
        per_page: orderPerPage,
        total_items: 0,
        total_pages: 1,
        has_prev: false,
        has_next: false,
    };
    let summaryState = {
        total_orders: 0,
        total_revenue: 0,
        average_order_value: 0,
        unprinted_orders: 0,
    };
    let loadOrdersDebounceTimer = null;
    let activeLoadOrdersRequest = 0;
    let quickDrawerHideTimer = null;

    function formatNumber(num) {
        return Number(num || 0).toLocaleString('vi-VN');
    }

    function escapeHtml(value) {
        return String(value ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function getPaymentMethodText(method) {
        const methods = {
            'cash': 'Tiền mặt',
            'transfer': 'Chuyển khoản',
            'qr': 'QR CODE',
            'card': 'Thẻ',
            'split': 'Hỗn hợp',
        };
        return methods[method] || 'Tiền mặt';
    }

    function showToast(message, type = 'success') {
        const toast = document.getElementById('order-toast');
        if (!toast) return;
        const palette = {
            success: 'bg-teal-600',
            error: 'bg-rose-600',
            info: 'bg-cyan-600',
            warning: 'bg-amber-500',
            default: 'bg-slate-800',
        };
        toast.className = 'fixed top-4 right-4 rounded-xl text-white text-sm font-medium px-4 py-3 shadow-2xl ' + (palette[type] || palette.default);
        toast.style.setProperty('z-index', '9999', 'important');
        toast.style.setProperty('display', 'block', 'important');
        toast.textContent = message;
        window.clearTimeout(showToast.timeoutId);
        showToast.timeoutId = window.setTimeout(() => {
            toast.style.setProperty('display', 'none', 'important');
        }, 2500);
    }

    function flashCopyButtonState(button) {
        if (!button) return;

        const originalLabel = button.dataset.originalLabel || button.textContent.trim();
        button.dataset.originalLabel = originalLabel;
        button.textContent = 'Đã sao chép';
        button.classList.add('border-emerald-200', 'bg-emerald-50', 'text-emerald-700');

        window.clearTimeout(button._copyFeedbackTimer);
        button._copyFeedbackTimer = window.setTimeout(() => {
            button.textContent = button.dataset.originalLabel || originalLabel;
            button.classList.remove('border-emerald-200', 'bg-emerald-50', 'text-emerald-700');
        }, 1200);
    }

    function getDefaultOrderColumnFilters() {
        return {
            code: '',
            customer: '',
            phone: '',
            cashier: '',
            payment: '',
            status: '',
            total: '',
            items: '',
            created: '',
            updated: '',
        };
    }

    function normalizeFilterText(value) {
        return String(value || '').toLowerCase().trim();
    }

    function syncOrderColumnFilterInputs() {
        const inputMap = {
            code: 'order-column-code',
            customer: 'order-column-customer',
            phone: 'order-column-phone',
            cashier: 'order-column-cashier',
            payment: 'order-column-payment',
            status: 'order-column-status',
            total: 'order-column-total',
            items: 'order-column-items',
            created: 'order-column-created',
            updated: 'order-column-updated',
        };

        Object.entries(inputMap).forEach(([key, id]) => {
            const input = document.getElementById(id);
            if (input) {
                input.value = orderColumnFilters[key] || '';
            }
        });
    }

    function setOrderColumnFilters(state = {}) {
        orderColumnFilters = {
            ...getDefaultOrderColumnFilters(),
            ...(state || {}),
        };
        syncOrderColumnFilterInputs();
    }

    function getOrderColumnFilters() {
        return {
            ...orderColumnFilters,
        };
    }

    function getFilterState() {
        return {
            searchQuery,
            printedFilter,
            dateFilter,
            customDateStart,
            customDateEnd,
            statusFilter,
            amountFilter,
            paymentFilter,
            promotionFilter,
            customerFilter,
            cashierFilter,
            sortFilter,
            columnFilters: getOrderColumnFilters(),
            orderPerPage,
            currentPage,
        };
    }

    function setFilterState(state = {}) {
        searchQuery = state.searchQuery ?? '';
        printedFilter = state.printedFilter ?? 'all';
        dateFilter = state.dateFilter ?? 'today';
        customDateStart = state.customDateStart ?? '';
        customDateEnd = state.customDateEnd ?? '';
        statusFilter = state.statusFilter ?? 'all';
        amountFilter = state.amountFilter ?? 'all';
        paymentFilter = state.paymentFilter ?? 'all';
        promotionFilter = state.promotionFilter ?? 'all';
        customerFilter = state.customerFilter ?? 'all';
        cashierFilter = state.cashierFilter ?? 'all';
        sortFilter = state.sortFilter ?? 'newest';
        setOrderColumnFilters(state.columnFilters || {});
        orderPerPage = Math.max(12, Math.min(60, parseInt(state.orderPerPage ?? DEFAULT_ORDER_PER_PAGE, 10) || DEFAULT_ORDER_PER_PAGE));
        currentPage = Math.max(1, parseInt(state.currentPage ?? 1, 10) || 1);
    }

    function syncFilterInputs() {
        document.getElementById('order-search').value = searchQuery;
        document.getElementById('order-filter').value = printedFilter;
        document.getElementById('order-status-filter').value = statusFilter;
        document.getElementById('order-amount-filter').value = amountFilter;
        document.getElementById('order-payment-filter').value = paymentFilter;
        document.getElementById('order-promo-filter').value = promotionFilter;
        document.getElementById('order-sort').value = sortFilter;
        document.getElementById('order-per-page').value = String(orderPerPage);

        const customerSelect = document.getElementById('order-customer-filter');
        customerSelect.value = Array.from(customerSelect.options).some((option) => option.value === customerFilter) ? customerFilter : 'all';
        customerFilter = customerSelect.value;

        const cashierSelect = document.getElementById('order-cashier-filter');
        cashierSelect.value = Array.from(cashierSelect.options).some((option) => option.value === cashierFilter) ? cashierFilter : 'all';
        cashierFilter = cashierSelect.value;

        syncOrderColumnFilterInputs();
        syncCustomDateInputs();
    }

    function formatDateDisplayFromISO(value) {
        const raw = String(value || '').trim();
        const match = raw.match(/^(\d{4})-(\d{2})-(\d{2})$/);
        if (!match) return '';
        return `${match[3]}/${match[2]}/${match[1]}`;
    }

    function normalizeDateInputToISO(value) {
        const raw = String(value || '').trim();
        if (/^\d{4}-\d{2}-\d{2}$/.test(raw)) {
            const parts = raw.split('-');
            const year = Number(parts[0]);
            const month = Number(parts[1]);
            const day = Number(parts[2]);
            const date = new Date(year, month - 1, day);
            const valid = date.getFullYear() === year && (date.getMonth() + 1) === month && date.getDate() === day;
            return valid ? raw : '';
        }

        const slashMatch = raw.match(/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/);
        if (!slashMatch) {
            return '';
        }

        const day = slashMatch[1].padStart(2, '0');
        const month = slashMatch[2].padStart(2, '0');
        const year = slashMatch[3];
        const iso = `${year}-${month}-${day}`;
        const testDate = new Date(Number(year), Number(month) - 1, Number(day));
        const isValidDate = testDate.getFullYear() === Number(year) &&
            (testDate.getMonth() + 1) === Number(month) &&
            testDate.getDate() === Number(day);
        if (!isValidDate) {
            return '';
        }
        return iso;
    }

    function syncCustomDateInputs() {
        const startInput = document.getElementById('order-start-date');
        const endInput = document.getElementById('order-end-date');
        if (!startInput || !endInput) return;

        startInput.value = formatDateDisplayFromISO(customDateStart);
        endInput.value = formatDateDisplayFromISO(customDateEnd);
    }

    function initOrderDatePickers() {
        if (!window.flatpickr) {
            return;
        }

        const pickerOptions = {
            dateFormat: 'd/m/Y',
            allowInput: true,
            locale: 'vn',
            disableMobile: true,
        };

        flatpickr('#order-start-date', pickerOptions);
        flatpickr('#order-end-date', pickerOptions);
    }

    function updateCustomDateButtonsState() {
        const applyBtn = document.getElementById('order-apply-date-range');
        if (!applyBtn) return;
        const isActive = dateFilter === 'custom';
        applyBtn.classList.toggle('border-cyan-500', isActive);
        applyBtn.classList.toggle('text-cyan-800', isActive);
    }

    function persistLastFilterState() {
        try {
            window.localStorage.setItem(ORDER_FILTER_LAST_STATE_KEY, JSON.stringify(getFilterState()));
        } catch (error) {
            console.warn('Cannot persist last filter state', error);
        }
    }

    function loadStoredFilterState(storageKey) {
        try {
            const raw = window.localStorage.getItem(storageKey);
            return raw ? JSON.parse(raw) : null;
        } catch (error) {
            console.warn('Cannot parse stored filter state', error);
            return null;
        }
    }

    function resetFiltersToDefault() {
        setFilterState({
            dateFilter: 'today',
        });
        setOrderColumnFilters();
        syncFilterInputs();
        loadOrders({
            page: 1
        });
    }

    function hydrateFilterStateAfterLoad() {
        syncFilterInputs();
    }

    function queueOrdersReload({
        resetPage = true
    } = {}) {
        if (resetPage) {
            currentPage = 1;
        }

        window.clearTimeout(loadOrdersDebounceTimer);
        loadOrdersDebounceTimer = window.setTimeout(() => {
            loadOrders({
                page: currentPage
            });
        }, 220);
    }

    function getStatusBadge(order) {
        const isPrinted = order.printed === 1;
        const statusClass = isPrinted ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-600';
        const statusText = isPrinted ? 'Đã in' : 'Chưa in';
        return `<span class="inline-flex items-center px-2 py-1 rounded-full text-xs font-medium ${statusClass}">${statusText}</span>`;
    }

    function getOrderStatusBadge(status) {
        const map = {
            'Nháp': 'bg-gray-100 text-gray-700',
            'Chờ duyệt': 'bg-amber-100 text-amber-700',
            'Đã duyệt': 'bg-blue-100 text-blue-700',
            'Từ chối': 'bg-rose-100 text-rose-700',
            'Hoàn tất': 'bg-emerald-100 text-emerald-700',
        };
        const statusClass = map[status] || 'bg-gray-100 text-gray-600';
        return `<span class="inline-flex items-center px-2 py-1 rounded-full text-xs font-medium ${statusClass}">${status || 'Không rõ'}</span>`;
    }

    function formatDateTime(dateStr) {
        if (!dateStr) return '';
        const normalized = typeof dateStr === 'string' ? dateStr.replace(' ', 'T') : dateStr;
        const date = new Date(normalized);
        if (isNaN(date.getTime())) return dateStr;
        const d = date.getDate().toString().padStart(2, '0');
        const m = (date.getMonth() + 1).toString().padStart(2, '0');
        const y = date.getFullYear();
        const h = date.getHours().toString().padStart(2, '0');
        const min = date.getMinutes().toString().padStart(2, '0');
        const sec = date.getSeconds().toString().padStart(2, '0');
        return `${d}/${m}/${y} ${h}:${min}:${sec}`;
    }

    function parseOrderDate(dateStr) {
        if (!dateStr) return null;
        const normalized = typeof dateStr === 'string' ? dateStr.replace(' ', 'T') : dateStr;
        const date = new Date(normalized);
        return isNaN(date.getTime()) ? null : date;
    }

    function isSameDay(left, right) {
        return left.getFullYear() === right.getFullYear() &&
            left.getMonth() === right.getMonth() &&
            left.getDate() === right.getDate();
    }

    function updateDateChipState() {
        document.querySelectorAll('.date-filter-chip').forEach((chip) => {
            const isActive = chip.dataset.dateFilter === dateFilter;
            chip.classList.toggle('bg-cyan-600', isActive);
            chip.classList.toggle('text-white', isActive);
            chip.classList.toggle('bg-gray-100', !isActive);
            chip.classList.toggle('text-gray-600', !isActive);
        });

        updateCustomDateButtonsState();
    }

    function matchesDateFilter(order) {
        if (dateFilter === 'all') return true;

        const orderDate = parseOrderDate(order.created_at);
        if (!orderDate) return false;

        const now = new Date();
        const today = new Date(now.getFullYear(), now.getMonth(), now.getDate());
        const orderDay = new Date(orderDate.getFullYear(), orderDate.getMonth(), orderDate.getDate());
        const diffDays = Math.floor((today - orderDay) / 86400000);

        if (dateFilter === 'today') return isSameDay(orderDay, today);
        if (dateFilter === 'yesterday') return diffDays === 1;
        if (dateFilter === '7days') return diffDays >= 0 && diffDays < 7;
        if (dateFilter === 'month') {
            return orderDay.getMonth() === today.getMonth() && orderDay.getFullYear() === today.getFullYear();
        }

        return true;
    }

    function matchesAmountFilter(total) {
        const value = Number(total || 0);
        if (amountFilter === 'under_200') return value < 200000;
        if (amountFilter === '200_500') return value >= 200000 && value < 500000;
        if (amountFilter === '500_1000') return value >= 500000 && value < 1000000;
        if (amountFilter === 'above_1000') return value >= 1000000;
        return true;
    }

    function normalizePaymentMethod(method) {
        const value = String(method || '').trim().toLowerCase();
        if (value === 'split') return 'split';
        if (value === 'cash') return 'cash';
        if (value === 'qr') return 'qr';
        if (value === 'card') return 'card';
        if (value === 'transfer' || value === 'bank_transfer' || value.startsWith('ttck_up_')) return 'transfer';
        return value || 'cash';
    }

    function matchesPaymentFilter(order) {
        if (paymentFilter === 'all') return true;
        return normalizePaymentMethod(order.payment_method) === paymentFilter;
    }

    function matchesPromotionFilter(order) {
        if (promotionFilter === 'all') return true;
        if (promotionFilter === 'with_promo') return Number(order.has_promotions || 0) === 1;
        if (promotionFilter === 'without_promo') return Number(order.has_promotions || 0) !== 1;
        if (promotionFilter === 'with_points') {
            return Number(order.points_used || 0) > 0 || Number(order.loyalty_points_earned || 0) > 0;
        }
        if (promotionFilter === 'with_gifts') return Number(order.has_gifts || 0) === 1;
        return true;
    }

    function matchesCustomerFilter(order) {
        if (customerFilter === 'all') return true;
        if (customerFilter === '__guest__') return (order.customer_type || 'guest') === 'guest';
        if (customerFilter === '__member__') return (order.customer_type || 'guest') === 'member';
        return (order.customer_name || '') === customerFilter;
    }

    function matchesCashierFilter(order) {
        if (cashierFilter === 'all') return true;
        return (order.cashier_name || '') === cashierFilter;
    }

    function setSelectOptions(selectId, options, selectedValue) {
        const select = document.getElementById(selectId);
        if (!select) return;

        const baseOptions = Array.from(select.querySelectorAll('option[data-static="1"]')).map((option) => ({
            value: option.value,
            label: option.textContent,
            static: true,
        }));

        if (!baseOptions.length) {
            Array.from(select.options).forEach((option) => {
                option.dataset.static = '1';
            });
            return setSelectOptions(selectId, options, selectedValue);
        }

        const dynamicOptions = options.filter((option) => option.value && !baseOptions.some((base) => base.value === option.value));
        select.innerHTML = '';

        [...baseOptions, ...dynamicOptions].forEach((option) => {
            const item = document.createElement('option');
            item.value = option.value;
            item.textContent = option.label;
            if (option.static) {
                item.dataset.static = '1';
            }
            select.appendChild(item);
        });

        select.value = [...baseOptions, ...dynamicOptions].some((option) => option.value === selectedValue) ?
            selectedValue :
            baseOptions[0]?.value || 'all';
    }

    function populateDynamicFilters(filterOptions = {}) {
        const cashierOptions = (Array.isArray(filterOptions.cashiers) ? filterOptions.cashiers : [])
            .map((name) => String(name || '').trim())
            .filter((name) => name !== '')
            .sort((left, right) => left.localeCompare(right, 'vi'))
            .map((name) => ({
                value: name,
                label: name
            }));

        setSelectOptions('order-cashier-filter', cashierOptions, cashierFilter);
    }

    function getOrderTags(order) {
        const tags = [];

        tags.push({
            text: order.customer_type === 'member' ? 'Thành viên' : 'Khách lẻ',
            className: order.customer_type === 'member' ? 'bg-indigo-100 text-indigo-700' : 'bg-gray-100 text-gray-700'
        });

        if (Number(order.has_promotions || 0) === 1) {
            tags.push({
                text: `KM ${formatNumber(order.promotions_count || 0)}`,
                className: 'bg-pink-100 text-pink-700'
            });
        }

        if (Number(order.points_used || 0) > 0 || Number(order.loyalty_points_earned || 0) > 0) {
            tags.push({
                text: 'Điểm',
                className: 'bg-violet-100 text-violet-700'
            });
        }

        if (Number(order.has_gifts || 0) === 1) {
            tags.push({
                text: `Quà ${formatNumber(order.gift_count || 0)}`,
                className: 'bg-emerald-100 text-emerald-700'
            });
        }

        if (Number(order.is_split_payment || 0) === 1) {
            tags.push({
                text: 'Thanh toán hỗn hợp',
                className: 'bg-orange-100 text-orange-700'
            });
        }

        return tags.map((tag) => `<span class="inline-flex items-center px-2 py-1 rounded-full text-xs font-medium ${tag.className}">${escapeHtml(tag.text)}</span>`).join('');
    }

    function getPromotionListHtml(order) {
        if (!Array.isArray(order.promotion_names) || !order.promotion_names.length) {
            return '<p class="text-sm text-gray-400">Không có khuyến mãi</p>';
        }

        return `
            <div class="flex flex-wrap gap-2">
                ${order.promotion_names.map((name) => `<span class="inline-flex items-center px-2 py-1 rounded-full text-xs font-medium bg-pink-100 text-pink-700">${escapeHtml(name)}</span>`).join('')}
            </div>
        `;
    }

    function getQuickDrawerItemsHtml(detail) {
        const items = Array.isArray(detail?.items) ? detail.items.slice(0, 5) : [];
        if (!items.length) {
            return '<p class="text-sm text-gray-400">Không có dữ liệu sản phẩm</p>';
        }

        return `
            <div class="space-y-2">
                ${items.map((item) => `
                    <div class="flex items-start justify-between gap-3 rounded-lg border border-gray-100 px-3 py-2">
                        <div class="min-w-0">
                            <div class="text-sm font-medium text-gray-900 truncate">${escapeHtml(item.name || 'Sản phẩm')}</div>
                            <div class="text-xs text-gray-500">SL ${formatNumber(item.qty || 0)}</div>
                        </div>
                        <div class="text-sm font-semibold text-gray-800">${formatNumber(item.price || 0)}đ</div>
                    </div>
                `).join('')}
            </div>
        `;
    }

    function renderQuickOrderDrawer(summary, detail) {
        const body = document.getElementById('quick-order-drawer-body');
        if (!body) return;

        body.innerHTML = `
            <div class="space-y-5">
                <div class="rounded-2xl bg-cyan-50 border border-cyan-100 p-4">
                    <div class="flex items-start justify-between gap-3 mb-3">
                        <div>
                            <div class="text-xs text-cyan-600 uppercase tracking-wide">Mã đơn</div>
                            <div class="text-xl font-bold text-gray-900">${escapeHtml(summary.code || '')}</div>
                        </div>
                        <div class="flex flex-col items-end gap-2">
                            ${getStatusBadge(summary)}
                            ${getOrderStatusBadge(summary.status)}
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-3 text-sm">
                        <div>
                            <div class="text-xs text-gray-500 mb-1">Tổng tiền</div>
                            <div class="font-bold text-cyan-700">${formatNumber(summary.total || 0)}đ</div>
                        </div>
                        <div>
                            <div class="text-xs text-gray-500 mb-1">Số món</div>
                            <div class="font-bold text-gray-800">${formatNumber(summary.item_count || 0)}</div>
                        </div>
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-3 text-sm">
                    <div class="rounded-xl border border-gray-200 p-3">
                        <div class="text-xs text-gray-500 mb-1">Khách hàng</div>
                        <div class="font-medium text-gray-900">${escapeHtml(summary.customer_name || 'Khách lẻ')}</div>
                        <div class="text-xs text-gray-500 mt-1">${escapeHtml(summary.customer_phone || summary.user_login || 'Không có SĐT')}</div>
                    </div>
                    <div class="rounded-xl border border-gray-200 p-3">
                        <div class="text-xs text-gray-500 mb-1">Thu ngân</div>
                        <div class="font-medium text-gray-900">${escapeHtml(summary.cashier_name || 'Không rõ')}</div>
                        <div class="text-xs text-gray-500 mt-1">${escapeHtml(summary.payment_method_label || getPaymentMethodText(summary.payment_method))}</div>
                    </div>
                </div>

                <div class="rounded-xl border border-gray-200 p-4">
                    <div class="flex items-center justify-between gap-3 mb-3">
                        <h4 class="text-sm font-semibold text-gray-900">Khuyến mãi và quyền lợi</h4>
                        <span class="text-xs text-gray-500">Giảm ${formatNumber(summary.discount || 0)}đ</span>
                    </div>
                    ${getPromotionListHtml(summary)}
                    <div class="mt-3 flex flex-wrap gap-2">
                        ${getOrderTags(summary)}
                    </div>
                </div>

                <div class="rounded-xl border border-gray-200 p-4">
                    <div class="flex items-center justify-between gap-3 mb-3">
                        <h4 class="text-sm font-semibold text-gray-900">Sản phẩm chính</h4>
                        <span class="text-xs text-gray-500">${formatDateTime(summary.created_at)}</span>
                    </div>
                    ${getQuickDrawerItemsHtml(detail)}
                </div>
            </div>
        `;
    }

    async function fetchOrderDetailData(orderId, forceReload = false) {
        if (!forceReload && orderDetailCache[orderId]) {
            return orderDetailCache[orderId];
        }

        const fd = new FormData();
        fd.append('action', 'tgs_pos_get_order_detail');
        fd.append('order_id', orderId);
        fd.append('nonce', nonce);

        const response = await fetch(ajaxUrl, {
            method: 'POST',
            body: fd
        });
        const data = await response.json();

        if (!data.success || !data.data) {
            throw new Error(data?.data?.message || 'Không tải được chi tiết đơn hàng');
        }

        orderDetailCache[orderId] = data.data;
        return data.data;
    }

    function printOrderFromDetail(detail) {
        if (!detail) return;

        currentOrderDetail = {
            ...currentOrderDetail,
            ...detail,
        };

        const printContent = renderReceiptContent(detail);
        if (window.TGSReceiptTemplate && typeof window.TGSReceiptTemplate.printHtmlContent === 'function') {
            window.TGSReceiptTemplate.printHtmlContent(printContent, {
                title: detail.code || 'Hóa đơn'
            }).then((didPrint) => {
                if (!didPrint) {
                    alert('Trình duyệt đang chặn cửa sổ in. Hãy cho phép popup rồi thử lại.');
                }
            });
            return;
        }

        const printWindow = window.open('', '_blank', 'width=400,height=600');
        if (!printWindow) {
            alert('Trình duyệt đang chặn cửa sổ in. Hãy cho phép popup rồi thử lại.');
            return;
        }

        printWindow.document.write(`
                <!DOCTYPE html>
                <html>
                <head>
                    <meta charset="utf-8">
                    <title>${detail.code || 'Hóa đơn'}</title>
                </head>
                <body>
                    ${printContent}
                </body>
                </html>
            `);
        printWindow.document.close();
        setTimeout(() => {
            printWindow.print();
        }, 300);
    }

    async function quickPrintOrder(orderId) {
        try {
            const detail = await fetchOrderDetailData(orderId);
            printOrderFromDetail(detail);
            showToast('Đang mở bản in hóa đơn', 'info');
        } catch (error) {
            alert(error.message || 'Không tải được hóa đơn để in');
        }
    }

    async function copyOrderCode(orderCode, triggerButton = null) {
        const value = String(orderCode || '').trim();
        if (!value) return;

        try {
            if (navigator.clipboard && navigator.clipboard.writeText) {
                await navigator.clipboard.writeText(value);
            } else {
                const helper = document.createElement('textarea');
                helper.value = value;
                helper.style.position = 'fixed';
                helper.style.opacity = '0';
                document.body.appendChild(helper);
                helper.focus();
                helper.select();
                document.execCommand('copy');
                document.body.removeChild(helper);
            }
            flashCopyButtonState(triggerButton);
            showToast('Đã sao chép mã', 'success');
        } catch (error) {
            alert('Không sao chép được mã đơn');
        }
    }

    async function openQuickOrderDrawer(orderId) {
        const drawer = document.getElementById('quick-order-drawer');
        const overlay = document.getElementById('quick-order-drawer-overlay');
        const loading = document.getElementById('quick-order-drawer-loading');
        const body = document.getElementById('quick-order-drawer-body');
        const summary = orders.find((order) => order.id === orderId);

        if (!summary) {
            showToast('Không tìm thấy đơn hàng', 'warning');
            return;
        }

        currentQuickOrder = {
            ...summary
        };
        window.clearTimeout(quickDrawerHideTimer);
        drawer.classList.remove('hidden');
        body.classList.add('hidden');
        loading.classList.remove('hidden');
        loading.classList.add('flex');
        overlay.classList.remove('hidden');
        document.body.classList.add('quick-order-drawer-open');
        window.requestAnimationFrame(() => {
            drawer.classList.remove('translate-x-full');
        });

        try {
            const detail = await fetchOrderDetailData(orderId);
            if (!currentQuickOrder || currentQuickOrder.id !== orderId) {
                return;
            }
            renderQuickOrderDrawer(summary, detail);
            loading.classList.add('hidden');
            loading.classList.remove('flex');
            body.classList.remove('hidden');
            updateQuickDrawerActions();
        } catch (error) {
            if (!currentQuickOrder || currentQuickOrder.id !== orderId) {
                return;
            }
            loading.classList.add('hidden');
            loading.classList.remove('flex');
            body.classList.remove('hidden');
            body.innerHTML = `<div class="rounded-xl border border-rose-100 bg-rose-50 text-rose-700 px-4 py-3 text-sm">${escapeHtml(error.message || 'Không tải được đơn hàng')}</div>`;
        }
    }

    function closeQuickOrderDrawer() {
        const drawer = document.getElementById('quick-order-drawer');
        const overlay = document.getElementById('quick-order-drawer-overlay');
        const loading = document.getElementById('quick-order-drawer-loading');
        const body = document.getElementById('quick-order-drawer-body');
        window.clearTimeout(quickDrawerHideTimer);
        drawer.classList.add('translate-x-full');
        overlay.classList.add('hidden');
        loading.classList.add('hidden');
        loading.classList.remove('flex');
        body.classList.add('hidden');
        document.body.classList.remove('quick-order-drawer-open');
        quickDrawerHideTimer = window.setTimeout(() => {
            if (drawer.classList.contains('translate-x-full')) {
                drawer.classList.add('hidden');
            }
        }, 300);
        currentQuickOrder = null;
        updateQuickDrawerActions();
    }

    function updateQuickDrawerActions() {
        const markBtn = document.getElementById('quick-order-mark-btn');
        if (!markBtn) return;

        if (!currentQuickOrder || currentQuickOrder.printed === 1) {
            markBtn.classList.add('hidden');
            return;
        }

        markBtn.classList.remove('hidden');
    }

    function updateSummary() {
        document.getElementById('orders-stat-count').textContent = formatNumber(summaryState.total_orders || 0);
        document.getElementById('orders-stat-total').textContent = `${formatNumber(summaryState.total_revenue || 0)}đ`;
        document.getElementById('orders-stat-average').textContent = `${formatNumber(Math.round(summaryState.average_order_value || 0))}đ`;
        document.getElementById('orders-stat-unprinted').textContent = formatNumber(summaryState.unprinted_orders || 0);
    }

    function updatePaginationControls() {
        const container = document.getElementById('order-pagination');
        const summary = document.getElementById('order-pagination-summary');
        const indicator = document.getElementById('order-page-indicator');
        const prevBtn = document.getElementById('order-page-prev');
        const nextBtn = document.getElementById('order-page-next');
        const jumpInput = document.getElementById('order-page-jump');

        const totalItems = Number(paginationState.total_items || 0);
        const page = Number(paginationState.page || 1);
        const perPage = Number(paginationState.per_page || orderPerPage);
        const totalPages = Number(paginationState.total_pages || 1);

        if (totalItems <= 0) {
            container.classList.add('hidden');
            summary.textContent = 'Không có đơn nào';
            indicator.textContent = 'Trang 1 / 1';
            prevBtn.disabled = true;
            nextBtn.disabled = true;
            jumpInput.value = '1';
            jumpInput.max = '1';
            return;
        }

        container.classList.remove('hidden');
        const start = (page - 1) * perPage + 1;
        const end = Math.min(totalItems, start + orders.length - 1);
        summary.textContent = `Hiển thị ${formatNumber(start)} - ${formatNumber(end)} / ${formatNumber(totalItems)} đơn`;
        indicator.textContent = `Trang ${formatNumber(page)} / ${formatNumber(totalPages)}`;
        jumpInput.value = String(page);
        jumpInput.max = String(totalPages);
        prevBtn.disabled = !paginationState.has_prev;
        nextBtn.disabled = !paginationState.has_next;
        prevBtn.classList.toggle('opacity-50', !paginationState.has_prev);
        prevBtn.classList.toggle('cursor-not-allowed', !paginationState.has_prev);
        nextBtn.classList.toggle('opacity-50', !paginationState.has_next);
        nextBtn.classList.toggle('cursor-not-allowed', !paginationState.has_next);
    }

    function getRequestedPage() {
        const jumpInput = document.getElementById('order-page-jump');
        const totalPages = Math.max(1, Number(paginationState.total_pages || 1));
        const value = parseInt(jumpInput.value || '1', 10) || 1;
        return Math.min(totalPages, Math.max(1, value));
    }

    function buildOrderExportUrl(format) {
        const url = new URL(ajaxUrl, window.location.href);
        url.searchParams.set('action', 'tgs_pos_export_orders');
        url.searchParams.set('nonce', nonce);
        url.searchParams.set('format', format);
        url.searchParams.set('search', searchQuery);
        url.searchParams.set('printed', printedFilter);
        url.searchParams.set('status', statusFilter);
        url.searchParams.set('date_filter', dateFilter);
        url.searchParams.set('amount_filter', amountFilter);
        url.searchParams.set('payment_filter', paymentFilter);
        url.searchParams.set('promotion_filter', promotionFilter);
        url.searchParams.set('customer_filter', customerFilter);
        url.searchParams.set('cashier_filter', cashierFilter);
        url.searchParams.set('sort', sortFilter);
        url.searchParams.set('start_date', customDateStart);
        url.searchParams.set('end_date', customDateEnd);
        url.searchParams.set('column_code', orderColumnFilters.code || '');
        url.searchParams.set('column_customer', orderColumnFilters.customer || '');
        url.searchParams.set('column_phone', orderColumnFilters.phone || '');
        url.searchParams.set('column_cashier', orderColumnFilters.cashier || '');
        url.searchParams.set('column_payment', orderColumnFilters.payment || '');
        url.searchParams.set('column_status', orderColumnFilters.status || '');
        url.searchParams.set('column_total', orderColumnFilters.total || '');
        url.searchParams.set('column_items', orderColumnFilters.items || '');
        url.searchParams.set('column_created', orderColumnFilters.created || '');
        url.searchParams.set('column_updated', orderColumnFilters.updated || '');
        return url.toString();
    }

    function exportOrders(format) {
        window.open(buildOrderExportUrl(format), '_blank');
        showToast(`Đang chuẩn bị file ${format === 'excel' ? 'Excel' : 'CSV'}`, 'info');
    }

    function updateOrderDetailActions() {
        const markBtn = document.getElementById('mark-printed-btn');
        if (!markBtn) return;

        if (!currentOrderDetail || currentOrderDetail.printed === 1) {
            markBtn.classList.add('hidden');
            return;
        }

        markBtn.classList.remove('hidden');
    }


    function getOrderTableRowHtml(order) {
        const orderId = Number(order.id || 0);
        const printedLabel = order.printed === 1 ? 'Đã in' : 'Chưa in';
        const rowTitle = `Mở chi tiết đơn ${escapeHtml(order.code || '')}`;

        return `
            <tr data-order-id="${orderId}" class="cursor-pointer">
                <td>
                    <div class="font-semibold text-slate-900">${escapeHtml(order.code || '')}</div>
                    <div class="tgs-orders-cell-muted">${escapeHtml(printedLabel)}</div>
                </td>
                <td>
                    <div class="font-medium text-slate-900">${escapeHtml(order.customer_name || 'Khách lẻ')}</div>
                    <div class="tgs-orders-cell-muted truncate">${escapeHtml(order.customer_type === 'member' ? 'Thành viên' : 'Khách lẻ')}</div>
                    <div class="mt-2 flex flex-wrap gap-1">${getOrderTags(order)}</div>
                </td>
                <td>
                    <div class="font-medium text-slate-900">${escapeHtml(order.customer_phone || order.user_login || 'Không có SĐT')}</div>
                </td>
                <td>
                    <div class="font-medium text-slate-900">${escapeHtml(order.cashier_name || 'Không rõ')}</div>
                </td>
                <td>
                    <div class="font-medium text-slate-900">${escapeHtml(order.payment_method_label || getPaymentMethodText(order.payment_method))}</div>
                </td>
                <td>
                    <div class="flex flex-col gap-2">${getStatusBadge(order)}${getOrderStatusBadge(order.status)}</div>
                </td>
                <td>
                    <div class="font-semibold text-cyan-700">${formatNumber(order.total || 0)}đ</div>
                    <div class="tgs-orders-cell-muted">Giảm ${formatNumber(order.discount || 0)}đ</div>
                </td>
                <td>
                    <div class="font-semibold text-slate-900">${formatNumber(order.item_count || 0)}</div>
                </td>
                <td>
                    <div class="font-medium text-slate-900">${escapeHtml(formatDateTime(order.created_at))}</div>
                </td>
                <td>
                    <div class="font-medium text-slate-900">${escapeHtml(formatDateTime(order.updated_at || order.created_at))}</div>
                </td>
                <td>
                    <div class="flex flex-wrap gap-2 min-w-[260px]" aria-label="${rowTitle}">
                        <button type="button" class="tgs-orders-action-btn bg-cyan-50 text-cyan-700 hover:bg-cyan-100" data-order-action="preview" data-order-id="${orderId}">Xem nhanh</button>
                        <button type="button" class="tgs-orders-action-btn border border-slate-200 bg-white text-slate-700 hover:bg-slate-50" data-order-action="copy" data-order-id="${orderId}">Sao chép</button>
                        <button type="button" class="tgs-orders-action-btn bg-cyan-500 text-white hover:bg-cyan-600" data-order-action="reprint" data-order-id="${orderId}">In lại</button>
                        <button type="button" class="tgs-orders-action-btn ${order.printed === 1 ? 'bg-slate-100 text-slate-400 cursor-not-allowed' : 'bg-amber-50 text-amber-700 hover:bg-amber-100'}" data-order-action="mark-printed" data-order-id="${orderId}" ${order.printed === 1 ? 'disabled' : ''}>${order.printed === 1 ? 'Đã in' : 'Đánh dấu in'}</button>
                        <button type="button" class="tgs-orders-action-btn bg-rose-50 text-rose-700 hover:bg-rose-100" data-order-action="return" data-order-id="${orderId}">Hoàn hàng</button>
                    </div>
                </td>
            </tr>
        `;
    }

    function handleOrderTableAction(action, orderId, triggerButton) {
        const numericId = Number(orderId || 0);
        if (!numericId) return;

        const order = orders.find((item) => Number(item.id || 0) === numericId);
        if (!order) return;

        switch (action) {
            case 'preview':
                openQuickOrderDrawer(numericId);
                break;
            case 'copy':
                copyOrderCode(order.code, triggerButton);
                break;
            case 'reprint':
                quickPrintOrder(numericId);
                break;
            case 'mark-printed':
                if (order.printed === 1) return;
                markOrderPrinted(numericId, triggerButton);
                break;
            case 'return':
                openReturnModal(numericId);
                break;
            default:
                viewOrderDetail(numericId);
                break;
        }
    }

    function renderReceiptContent(order) {
        const normalizedOrder = {
            ...order,
            payment_method_label: order.payment_method_label || getPaymentMethodText(order.payment_method),
        };

        if (window.TGSReceiptTemplate && typeof window.TGSReceiptTemplate.generate === 'function') {
            return window.TGSReceiptTemplate.generate(normalizedOrder, storeConfig);
        }

        return '<div class="text-sm text-red-500">Không tải được mẫu hóa đơn.</div>';
    }

    function renderOrders() {
        const tableBody = document.getElementById('order-table-body');
        const empty = document.getElementById('order-empty');
        tableBody.innerHTML = '';

        updateSummary();
        updateDateChipState();
        updatePaginationControls();
        persistLastFilterState();

        if (!orders.length) {
            empty.classList.remove('hidden');
            return;
        }

        empty.classList.add('hidden');
        tableBody.innerHTML = orders.map((order) => getOrderTableRowHtml(order)).join('');
    }

    async function markOrderPrinted(orderId, triggerButton = null) {
        if (!orderId) return;

        if (triggerButton) {
            triggerButton.disabled = true;
            triggerButton.textContent = 'Đang lưu...';
        }

        const fd = new FormData();
        fd.append('action', 'tgs_pos_mark_order_printed');
        fd.append('nonce', nonce);
        fd.append('ledger_id', orderId);

        try {
            const response = await fetch(ajaxUrl, {
                method: 'POST',
                body: fd
            });
            const data = await response.json();

            if (!data.success) {
                throw new Error(data?.data?.message || 'Không thể đánh dấu đã in');
            }

            orders = orders.map((order) => {
                if (order.id === orderId) {
                    return {
                        ...order,
                        printed: 1
                    };
                }
                return order;
            });

            if (currentOrderDetail && currentOrderDetail.id === orderId) {
                currentOrderDetail = {
                    ...currentOrderDetail,
                    printed: 1
                };
                updateOrderDetailActions();
            }

            if (currentQuickOrder && currentQuickOrder.id === orderId) {
                currentQuickOrder = {
                    ...currentQuickOrder,
                    printed: 1
                };
                const detail = orderDetailCache[orderId] || null;
                if (detail) {
                    renderQuickOrderDrawer(currentQuickOrder, detail);
                }
                updateQuickDrawerActions();
            }

            await loadOrders({
                page: currentPage
            });
            showToast('Đã đánh dấu hóa đơn đã in', 'success');
        } catch (error) {
            alert(error.message || 'Không thể đánh dấu đã in');
            if (triggerButton) {
                triggerButton.disabled = false;
                triggerButton.textContent = 'Đánh dấu in';
            }
        }
    }

    async function loadOrders(options = {}) {
        currentPage = Math.max(1, parseInt(options.page ?? currentPage, 10) || 1);
        const loadingEl = document.getElementById('order-loading');
        loadingEl.classList.remove('hidden');
        loadingEl.classList.add('flex');
        const fd = new FormData();
        fd.append('action', 'tgs_pos_list_orders');
        fd.append('nonce', nonce);
        fd.append('page', String(currentPage));
        fd.append('per_page', String(orderPerPage));
        fd.append('search', searchQuery);
        fd.append('printed', printedFilter);
        fd.append('status', statusFilter);
        fd.append('date_filter', dateFilter);
        fd.append('amount_filter', amountFilter);
        fd.append('payment_filter', paymentFilter);
        fd.append('promotion_filter', promotionFilter);
        fd.append('customer_filter', customerFilter);
        fd.append('cashier_filter', cashierFilter);
        fd.append('sort', sortFilter);
        fd.append('start_date', customDateStart);
        fd.append('end_date', customDateEnd);
        fd.append('column_code', orderColumnFilters.code || '');
        fd.append('column_customer', orderColumnFilters.customer || '');
        fd.append('column_phone', orderColumnFilters.phone || '');
        fd.append('column_cashier', orderColumnFilters.cashier || '');
        fd.append('column_payment', orderColumnFilters.payment || '');
        fd.append('column_status', orderColumnFilters.status || '');
        fd.append('column_total', orderColumnFilters.total || '');
        fd.append('column_items', orderColumnFilters.items || '');
        fd.append('column_created', orderColumnFilters.created || '');
        fd.append('column_updated', orderColumnFilters.updated || '');

        const requestId = ++activeLoadOrdersRequest;

        try {
            const response = await fetch(ajaxUrl, {
                method: 'POST',
                body: fd
            });
            const data = await response.json();
            if (requestId !== activeLoadOrdersRequest) {
                return;
            }

            loadingEl.classList.add('hidden');
            loadingEl.classList.remove('flex');
            const payload = data.success && data.data ? data.data : {};
            orders = Array.isArray(payload.items) ? payload.items : [];
            summaryState = payload.summary || {
                total_orders: 0,
                total_revenue: 0,
                average_order_value: 0,
                unprinted_orders: 0,
            };
            paginationState = payload.pagination || {
                page: 1,
                per_page: orderPerPage,
                total_items: orders.length,
                total_pages: 1,
                has_prev: false,
                has_next: false,
            };
            orderPerPage = Number(paginationState.per_page || orderPerPage);
            currentPage = Number(paginationState.page || 1);
            populateDynamicFilters(payload.filter_options || {});
            hydrateFilterStateAfterLoad();
            renderOrders();
        } catch (error) {
            if (requestId !== activeLoadOrdersRequest) {
                return;
            }
            loadingEl.classList.add('hidden');
            loadingEl.classList.remove('flex');
            alert('Không tải được danh sách');
        }
    }

    function viewOrderDetail(orderId) {
        const modal = document.getElementById('order-detail-modal');
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        document.getElementById('order-detail-loading').classList.remove('hidden');
        document.getElementById('order-detail-body').classList.add('hidden');
        // Disable nút "Hoàn hàng" cho đến khi dữ liệu đơn hàng tải xong
        const returnBtn = document.getElementById('detail-return-btn');
        if (returnBtn) returnBtn.disabled = true;

        fetchOrderDetailData(orderId).then((detail) => {
            document.getElementById('order-detail-loading').classList.add('hidden');
            const orderSummary = orders.find((order) => order.id === orderId) || {};
            currentOrderDetail = {
                ...detail,
                printed: orderSummary.printed || 0,
                status: orderSummary.status || '',
                item_count: orderSummary.item_count || 0,
            };
            document.getElementById('order-detail-body').innerHTML = renderReceiptContent(detail);
            document.getElementById('order-detail-body').classList.remove('hidden');
            if (returnBtn) returnBtn.disabled = false;
            updateOrderDetailActions();
        }).catch((err) => {
            document.getElementById('order-detail-loading').classList.add('hidden');
            console.error('Fetch error:', err);
            alert('Lỗi kết nối: ' + (err.message || err));
        });
    }

    function closeOrderDetail() {
        const modal = document.getElementById('order-detail-modal');
        modal.classList.add('hidden');
        modal.classList.remove('flex');
        currentOrderDetail = null;
        updateOrderDetailActions();
    }

    function markCurrentOrderPrinted() {
        if (!currentOrderDetail?.id || currentOrderDetail.printed === 1) return;
        markOrderPrinted(currentOrderDetail.id);
    }

    function reprintOrder() {
        if (!currentOrderDetail) return;
        printOrderFromDetail(currentOrderDetail);
    }

    // Event listeners
    document.getElementById('order-search').addEventListener('input', (e) => {
        searchQuery = e.target.value.trim();
        queueOrdersReload({
            resetPage: true
        });
    });

    const orderTableBody = document.getElementById('order-table-body');
    if (orderTableBody) {
        orderTableBody.addEventListener('click', (event) => {
            const actionButton = event.target.closest('[data-order-action]');
            if (actionButton) {
                event.stopPropagation();
                handleOrderTableAction(actionButton.dataset.orderAction, actionButton.dataset.orderId, actionButton);
                return;
            }

            const row = event.target.closest('tr[data-order-id]');
            if (row) {
                viewOrderDetail(Number(row.dataset.orderId || 0));
            }
        });
    }

    const orderColumnInputMap = {
        code: 'order-column-code',
        customer: 'order-column-customer',
        phone: 'order-column-phone',
        cashier: 'order-column-cashier',
        payment: 'order-column-payment',
        status: 'order-column-status',
        total: 'order-column-total',
        items: 'order-column-items',
        created: 'order-column-created',
        updated: 'order-column-updated',
    };

    Object.entries(orderColumnInputMap).forEach(([key, inputId]) => {
        const input = document.getElementById(inputId);
        if (!input) return;

        input.addEventListener('input', (event) => {
            orderColumnFilters[key] = String(event.target.value || '').trim();
            queueOrdersReload({
                resetPage: true
            });
        });
    });

    document.getElementById('order-filter').onchange = (e) => {
        printedFilter = e.target.value;
        loadOrders({
            page: 1
        });
    };

    document.getElementById('order-status-filter').onchange = (e) => {
        statusFilter = e.target.value;
        loadOrders({
            page: 1
        });
    };

    document.getElementById('order-amount-filter').onchange = (e) => {
        amountFilter = e.target.value;
        loadOrders({
            page: 1
        });
    };

    document.getElementById('order-payment-filter').onchange = (e) => {
        paymentFilter = e.target.value;
        loadOrders({
            page: 1
        });
    };

    document.getElementById('order-promo-filter').onchange = (e) => {
        promotionFilter = e.target.value;
        loadOrders({
            page: 1
        });
    };

    document.getElementById('order-customer-filter').onchange = (e) => {
        customerFilter = e.target.value;
        loadOrders({
            page: 1
        });
    };

    document.getElementById('order-cashier-filter').onchange = (e) => {
        cashierFilter = e.target.value;
        loadOrders({
            page: 1
        });
    };

    document.getElementById('order-sort').onchange = (e) => {
        sortFilter = e.target.value;
        loadOrders({
            page: 1
        });
    };

    document.querySelectorAll('.date-filter-chip').forEach((chip) => {
        chip.addEventListener('click', () => {
            dateFilter = chip.dataset.dateFilter || 'all';
            if (dateFilter !== 'custom') {
                customDateStart = '';
                customDateEnd = '';
            }
            loadOrders({
                page: 1
            });
        });
    });

    document.getElementById('order-apply-date-range').addEventListener('click', () => {
        const startRaw = document.getElementById('order-start-date')?.value || '';
        const endRaw = document.getElementById('order-end-date')?.value || '';

        const startISO = normalizeDateInputToISO(startRaw);
        const endISO = normalizeDateInputToISO(endRaw);

        if (!startISO || !endISO) {
            showToast('Vui lòng chọn Từ ngày và Đến ngày hợp lệ', 'warning');
            return;
        }

        let startValue = startISO;
        let endValue = endISO;
        if (endValue < startValue) {
            const swap = startValue;
            startValue = endValue;
            endValue = swap;
        }

        customDateStart = startValue;
        customDateEnd = endValue;
        dateFilter = 'custom';
        syncCustomDateInputs();
        loadOrders({
            page: 1
        });
    });

    document.getElementById('order-clear-date-range').addEventListener('click', () => {
        customDateStart = '';
        customDateEnd = '';
        dateFilter = 'today';
        syncCustomDateInputs();
        loadOrders({
            page: 1
        });
    });

    document.getElementById('reset-order-filters').addEventListener('click', () => {
        resetFiltersToDefault();
    });

    document.getElementById('quick-order-copy-btn').addEventListener('click', () => {
        if (!currentQuickOrder) return;
        copyOrderCode(currentQuickOrder.code, document.getElementById('quick-order-copy-btn'));
    });
    document.getElementById('quick-order-print-btn').addEventListener('click', () => {
        if (!currentQuickOrder) return;
        quickPrintOrder(currentQuickOrder.id);
    });
    document.getElementById('quick-order-mark-btn').addEventListener('click', () => {
        if (!currentQuickOrder || currentQuickOrder.printed === 1) return;
        markOrderPrinted(currentQuickOrder.id);
    });
    document.getElementById('quick-order-return-btn').addEventListener('click', () => {
        if (!currentQuickOrder) return;
        closeQuickOrderDrawer();
        openReturnModal(currentQuickOrder.id);
    });
    document.getElementById('quick-order-full-btn').addEventListener('click', () => {
        if (!currentQuickOrder) return;
        closeQuickOrderDrawer();
        viewOrderDetail(currentQuickOrder.id);
    });
    document.getElementById('quick-order-drawer-close').addEventListener('click', closeQuickOrderDrawer);
    document.getElementById('quick-order-drawer-overlay').addEventListener('click', closeQuickOrderDrawer);

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            closeQuickOrderDrawer();
        }
    });

    document.getElementById('order-page-prev').addEventListener('click', () => {
        if (!paginationState.has_prev) return;
        loadOrders({
            page: currentPage - 1
        });
    });

    document.getElementById('order-page-next').addEventListener('click', () => {
        if (!paginationState.has_next) return;
        loadOrders({
            page: currentPage + 1
        });
    });

    document.getElementById('order-per-page').addEventListener('change', (event) => {
        orderPerPage = Math.max(12, Math.min(60, parseInt(event.target.value || String(DEFAULT_ORDER_PER_PAGE), 10) || DEFAULT_ORDER_PER_PAGE));
        currentPage = 1;
        loadOrders({
            page: 1
        });
    });

    document.getElementById('order-page-go').addEventListener('click', () => {
        loadOrders({
            page: getRequestedPage()
        });
    });

    document.getElementById('order-page-jump').addEventListener('keydown', (event) => {
        if (event.key !== 'Enter') return;
        event.preventDefault();
        loadOrders({
            page: getRequestedPage()
        });
    });

    document.getElementById('order-export-excel').addEventListener('click', () => exportOrders('excel'));

    setFilterState(loadStoredFilterState(ORDER_FILTER_LAST_STATE_KEY) || {});
    dateFilter = 'today';
    customDateStart = '';
    customDateEnd = '';
    initOrderDatePickers();
    syncCustomDateInputs();

    // Load orders on page load
    loadOrders();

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

    // =====================================================================
    // HOÀN HÀNG (Return Order)
    // =====================================================================
    let returnModalSaleLedgerId = null;
    let returnModalItems = [];

    function getReturnModalElement(id) {
        return document.getElementById(id);
    }

    function ensureReturnModalElements() {
        let modal = document.getElementById('return-modal');
        if (modal) return true;
        const container = document.createElement('div');
        container.innerHTML = '<div id="return-modal" class="fixed inset-0 z-50 items-center justify-center p-4 hidden"><div class="fixed inset-0 bg-black bg-opacity-50" onclick="closeReturnModal()"><\/div><div class="relative bg-white rounded-2xl w-full max-w-lg max-h-[90vh] flex flex-col overflow-hidden shadow-2xl"><div class="px-5 py-4 border-b border-gray-200 flex items-center justify-between"><div><h3 class="text-lg font-bold text-gray-900">Hoàn hàng<\/h3><p class="text-xs text-gray-500 mt-0.5">Chọn sản phẩm và số lượng cần hoàn<\/p><\/div><button type="button" onclick="closeReturnModal()" class="w-9 h-9 rounded-full hover:bg-gray-100 text-gray-500 text-xl leading-none">✕<\/button><\/div><div id="return-modal-body" class="flex-1 overflow-y-auto px-5 py-4 space-y-3"><\/div><div class="px-5 pb-5 pt-3 border-t border-gray-100 space-y-3"><div class="grid grid-cols-2 gap-3"><div><label class="block text-sm font-medium text-gray-700 mb-1">Phương thức hoàn tiền<\/label><select id="return-payment-method" class="w-full border border-gray-300 rounded-lg text-sm px-3 py-2 h-10 focus:outline-none focus:ring-2 focus:ring-rose-400 bg-white"><option value="cash">Tiền mặt<\/option><option value="bank_transfer">Chuyển khoản<\/option><option value="card">Thẻ<\/option><\/select><\/div><div><label class="block text-sm font-medium text-gray-700 mb-1">Lý do hoàn <span class="text-gray-400 font-normal">(tùy chọn)<\/span><\/label><textarea id="return-reason" rows="1" class="w-full border border-gray-300 rounded-lg text-sm px-3 py-2 focus:outline-none focus:ring-2 focus:ring-rose-400" placeholder="Nhập lý do..."><\/textarea><\/div><\/div><div id="return-modal-error" class="hidden text-sm text-red-600 mb-2"><\/div><div class="flex gap-3"><button type="button" onclick="closeReturnModal()" class="flex-1 h-11 border border-gray-300 rounded-xl text-sm font-medium text-gray-700 hover:bg-gray-50">Hủy<\/button><button type="button" id="return-submit-btn" onclick="submitReturn()" disabled class="flex-1 h-11 bg-rose-500 rounded-xl text-sm font-medium text-white hover:bg-rose-600 disabled:opacity-50 disabled:cursor-not-allowed">Xác nhận hoàn<\/button><\/div><\/div><\/div><\/div>';
        document.body.appendChild(container.firstElementChild);
        return true;
    }

    async function openReturnModal(saleLedgerId) {
        returnModalSaleLedgerId = saleLedgerId;
        returnModalItems = [];
        ensureReturnModalElements();
        const modal = getReturnModalElement('return-modal');
        const body = getReturnModalElement('return-modal-body');
        const errEl = getReturnModalElement('return-modal-error');
        const submitBtn = getReturnModalElement('return-submit-btn');
        if (!modal || !body || !errEl || !submitBtn) { showToast('Lỗi giao diện hoàn hàng', 'warning'); return; }
        errEl.classList.add('hidden');
        submitBtn.disabled = true;
        submitBtn.textContent = 'Xác nhận hoàn';
        body.innerHTML = '<div class="text-center text-gray-500 py-6"><div class="spinner mx-auto mb-2"><\/div><span>Đang tải dữ liệu...<\/span><\/div>';
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        try {
            const fd = new FormData();
            fd.append('action', 'tgs_pos_prepare_return_order');
            fd.append('nonce', nonce);
            fd.append('sale_ledger_id', saleLedgerId);
            fd.append('_t', Date.now());
            const res = await fetch(ajaxUrl, { method: 'POST', body: fd, cache: 'no-store' });
            const data = await res.json();
            if (!data.success) throw new Error(data?.data?.message || 'Không tải được dữ liệu đơn');
            returnModalItems = data.data.items || [];
            body.innerHTML = renderReturnItems(returnModalItems);
            submitBtn.disabled = returnModalItems.every(item => item.remaining_qty <= 0);
        } catch (err) {
            body.innerHTML = '';
            errEl.textContent = err.message;
            errEl.classList.remove('hidden');
        }
    }

    function openReturnModalFromDetail() {
        if (!currentOrderDetail?.id) {
            showToast('Vui lòng đợi dữ liệu đơn hàng tải xong', 'warning');
            return;
        }
        const saleLedgerId = currentOrderDetail.id;
        closeOrderDetail();
        openReturnModal(saleLedgerId);
    }

    function closeReturnModal() {
        const modal = document.getElementById('return-modal');
        if (!modal) return;
        modal.classList.add('hidden');
        modal.classList.remove('flex');
        // Xóa nội dung cũ để tránh hiển thị dữ liệu cũ khi mở lại
        const body = document.getElementById('return-modal-body');
        if (body) body.innerHTML = '';
        const errEl = document.getElementById('return-modal-error');
        if (errEl) errEl.classList.add('hidden');
        returnModalSaleLedgerId = null;
        returnModalItems = [];
    }

    function renderReturnItems(items) {
        if (!items || !items.length) return '<p class="text-sm text-gray-400 text-center py-4">Không có sản phẩm nào.<\/p>';
        const allReturned = items.every(item => item.remaining_qty <= 0);
        if (allReturned) return '<p class="text-sm text-amber-600 text-center py-4">Đơn này đã hoàn toàn bộ sản phẩm.<\/p>';
        return items.map((item, idx) => {
            const remaining = item.remaining_qty || 0;
            const disabled = remaining <= 0 ? 'disabled' : '';
            const isTracking = item.is_tracking == 1;
            const lotsHtml = isTracking && (item.list_product_lots || []).length ? `
                <div class="mt-2">
                    <p class="text-xs text-gray-500 mb-1">Chọn mã định danh hoàn (chọn đúng số lượng):<\/p>
                    <div class="flex flex-wrap gap-1">
                        ${(item.list_product_lots || []).map(lot => `
                        <label class="flex items-center gap-1 bg-gray-100 rounded px-2 py-0.5 cursor-pointer text-xs">
                            <input type="checkbox" data-item-idx="${idx}" data-lot-id="${lot.id}" class="return-lot-cb" ${disabled}>
                            <span>${lot.barcode || lot.lot_code || ('#' + lot.id)}<\/span>
                        <\/label>`).join('')}
                    <\/div>
                <\/div>` : (isTracking ? '<p class="text-xs text-amber-500 mt-1">Không có lô để chọn.<\/p>' : '');
            return `
            <div class="border rounded-lg p-3 ${remaining <= 0 ? 'opacity-50' : ''}">
                <div class="flex items-start justify-between gap-2 mb-2">
                    <div class="min-w-0">
                        <div class="font-medium text-sm text-gray-900 truncate">${escapeHtml(item.product_name || 'Sản phẩm')}<\/div>
                        <div class="text-xs text-gray-500">Bán: ${item.sold_qty} | Đã hoàn: ${item.returned_qty} | Còn lại: <strong>${remaining}<\/strong><\/div>
                    <\/div>
                    <div>
                        <label class="text-xs text-gray-500">Số lượng hoàn<\/label>
                        <input type="number" min="0" max="${remaining}" value="0"
                            class="return-qty-input block w-20 text-center border border-gray-300 rounded-lg text-sm h-9 mt-0.5"
                            data-item-idx="${idx}" ${disabled}>
                    <\/div>
                <\/div>
                ${lotsHtml}
            <\/div>`;
        }).join('');
    }

    async function submitReturn() {
        const errEl = document.getElementById('return-modal-error');
        errEl.classList.add('hidden');
        const reason = document.getElementById('return-reason').value.trim();
        const returnItems = [];
        returnModalItems.forEach((item, idx) => {
            const qtyInput = document.querySelector(`.return-qty-input[data-item-idx="${idx}"]`);
            if (!qtyInput) return;
            const qty = parseInt(qtyInput.value || '0', 10);
            if (qty <= 0) return;
            const lotCbs = document.querySelectorAll(`.return-lot-cb[data-item-idx="${idx}"]:checked`);
            const lotIds = Array.from(lotCbs).map(cb => parseInt(cb.dataset.lotId, 10));
            returnItems.push({
                source_item_id: item.source_item_id,
                local_product_name_id: item.local_product_name_id,
                return_qty: qty,
                price: item.price || 0,
                is_tracking: item.is_tracking || 0,
                lot_ids_to_return: lotIds,
            });
        });
        if (!returnItems.length) {
            errEl.textContent = 'Vui lòng nhập số lượng hoàn cho ít nhất 1 sản phẩm.';
            errEl.classList.remove('hidden');
            return;
        }
        const submitBtn = document.getElementById('return-submit-btn');
        submitBtn.disabled = true;
        submitBtn.textContent = 'Đang xử lý...';
        try {
            const idempotencyKey = 'ret_' + returnModalSaleLedgerId + '_' + Date.now();
            const paymentMethod = document.getElementById('return-payment-method')?.value || 'cash';
            const fd = new FormData();
            fd.append('action', 'tgs_pos_commit_return_order');
            fd.append('nonce', nonce);
            fd.append('sale_ledger_id', returnModalSaleLedgerId);
            fd.append('return_items', JSON.stringify(returnItems));
            fd.append('reason', reason);
            fd.append('idempotency_key', idempotencyKey);
            fd.append('payment_method', paymentMethod);
            const res = await fetch(ajaxUrl, { method: 'POST', body: fd });
            const data = await res.json();
            console.log('submitReturn response:', data);
            if (!data.success) throw new Error(data?.data?.message || 'Hoàn hàng thất bại');
            // Build summary before closeReturnModal() clears returnModalItems
            const returnedSummary = returnItems.map(ri => {
                const info = returnModalItems.find(m => m.source_item_id === ri.source_item_id);
                return `${info?.product_name || 'Sản phẩm'} ×${ri.return_qty}`;
            }).join(' · ');
            closeReturnModal();
            // Delay nhẹ để đảm bảo DOM ổn định trước khi show toast
            setTimeout(() => {
                showToast(`✔ Đã hoàn: ${returnedSummary}`, 'success');
            }, 150);
        } catch (err) {
            errEl.textContent = err.message;
            errEl.classList.remove('hidden');
            submitBtn.disabled = false;
            submitBtn.textContent = 'Xác nhận hoàn';
        }
    }
</script>

<!-- =====================================================================
     MODAL HOÀN HÀNG
     ===================================================================== -->
<div id="return-modal" class="fixed inset-0 z-50 items-center justify-center p-4 hidden">
    <div class="fixed inset-0 bg-black bg-opacity-50" onclick="closeReturnModal()"></div>
    <div class="relative bg-white rounded-2xl w-full max-w-lg max-h-[90vh] flex flex-col overflow-hidden shadow-2xl">
        <!-- Header -->
        <div class="px-5 py-4 border-b border-gray-200 flex items-center justify-between">
            <div>
                <h3 class="text-lg font-bold text-gray-900">Hoàn hàng</h3>
                <p class="text-xs text-gray-500 mt-0.5">Chọn sản phẩm và số lượng cần hoàn</p>
            </div>
            <button type="button" onclick="closeReturnModal()" class="w-9 h-9 rounded-full hover:bg-gray-100 text-gray-500 text-xl leading-none">✕</button>
        </div>

        <!-- Items -->
        <div id="return-modal-body" class="flex-1 overflow-y-auto px-5 py-4 space-y-3"></div>

        <!-- Reason + Actions -->
        <div class="px-5 pb-5 pt-3 border-t border-gray-100 space-y-3">
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Phương thức hoàn tiền</label>
                    <select id="return-payment-method" class="w-full border border-gray-300 rounded-lg text-sm px-3 py-2 h-10 focus:outline-none focus:ring-2 focus:ring-rose-400 bg-white">
                        <option value="cash">Tiền mặt</option>
                        <option value="bank_transfer">Chuyển khoản</option>
                        <option value="card">Thẻ</option>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Lý do hoàn <span class="text-gray-400 font-normal">(tùy chọn)</span></label>
                    <textarea id="return-reason" rows="1"
                        class="w-full border border-gray-300 rounded-lg text-sm px-3 py-2 focus:outline-none focus:ring-2 focus:ring-rose-400"
                        placeholder="Nhập lý do..."></textarea>
                </div>
            </div>
            <div id="return-modal-error" class="hidden text-sm text-red-600 mb-2"></div>
            <div class="flex gap-3">
                <button type="button" onclick="closeReturnModal()"
                    class="flex-1 h-11 border border-gray-300 rounded-xl text-sm font-medium text-gray-700 hover:bg-gray-50">
                    Hủy
                </button>
                <button type="button" id="return-submit-btn" onclick="submitReturn()" disabled
                    class="flex-1 h-11 bg-rose-500 rounded-xl text-sm font-medium text-white hover:bg-rose-600 disabled:opacity-50 disabled:cursor-not-allowed">
                    Xác nhận hoàn
                </button>
            </div>
        </div>
    </div>
</div>

<?php tgs_pos_layout_footer(); ?>