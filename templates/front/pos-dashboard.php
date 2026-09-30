<?php

/**
 * POS Dashboard Page - thống kê vận hành bán hàng theo ngày/khoảng ngày
 */
if (!defined('ABSPATH')) {
    exit;
}

include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-layout-common.php';

tgs_pos_layout_header('POS Dashboard', 'dashboard');

$dashboard_js_ver = filemtime(TMDPOS_PLUGIN_PATH . 'assets/js/pos-stats-dashboard.js');
?>

<div id="tgs-pos-dashboard-page" class="pos-page-shell">
    <?php tgs_pos_render_page_topbar('Thống kê bán hàng'); ?>

    <?php
    /*
     * Dòng chia nhỏ trong ô thống kê: chữ nhỏ, một hàng một hình thức, số căn
     * phải để mắt dóng thẳng cột.
     */
    ?>
    <style>
        .dashboard-card__breakdown {
            margin-top: 6px;
            display: grid;
            gap: 2px;
        }

        .dashboard-card__breakdown-row {
            display: flex;
            align-items: baseline;
            justify-content: space-between;
            gap: 10px;
            font-size: 12px;
            color: #475467;
        }

        .dashboard-card__breakdown-row strong {
            font-weight: 600;
            color: #101828;
            white-space: nowrap;
        }
    </style>
    <?php

    tgs_pos_render_date_filter_card([
        'start_id' => 'dashboard-start-date',
        'end_id' => 'dashboard-end-date',
        'apply_id' => 'dashboard-apply-filter',
        'reset_id' => 'dashboard-reset-date',
    ]);
    ?>

    <div id="dashboard-content-region" class="dashboard-content-region">
        <div id="dashboard-loading-overlay" class="dashboard-loading-overlay hidden" aria-live="polite"
            aria-busy="true">
            <div class="dashboard-loading-overlay__panel">
                <div class="spinner"></div>
                <span>Đang tải dữ liệu...</span>
            </div>
        </div>

        <div class="dashboard-finance-summary">
            <section class="dashboard-finance-section dashboard-finance-section--sales">
                <div class="dashboard-finance-section__heading">
                    <h2>Kết quả bán hàng</h2>
                    <span id="dashboard-collected-diff" class="dashboard-payment-status">Đang kiểm tra</span>
                </div>
                <div class="dashboard-finance-table">
                    <div class="dashboard-finance-row">
                        <span class="dashboard-finance-row__label">Tổng tiền bán hàng</span>
                        <strong id="dashboard-orders-amount" class="dashboard-finance-row__value">0đ</strong>
                    </div>
                    <div class="dashboard-finance-row dashboard-finance-row--refund">
                        <span class="dashboard-finance-row__label">Trừ hàng trả lại</span>
                        <strong id="dashboard-return-amount" class="dashboard-finance-row__value">0đ</strong>
                    </div>
                    <div class="dashboard-finance-row dashboard-finance-row--total">
                        <span class="dashboard-finance-row__label">Tổng doanh thu</span>
                        <strong id="dashboard-net-sales" class="dashboard-finance-row__value">0đ</strong>
                    </div>
                </div>
            </section>

            <section class="dashboard-finance-section">
                <div class="dashboard-finance-section__heading">
                    <h2>Tiền thanh toán</h2>
                </div>
                <div class="dashboard-finance-table">
                    <div class="dashboard-finance-row">
                        <span class="dashboard-finance-row__label">Tiền mặt đã thu</span>
                        <strong id="dashboard-cash-revenue" class="dashboard-finance-row__value">0đ</strong>
                    </div>
                    <div class="dashboard-finance-row dashboard-finance-row--with-detail">
                        <span class="dashboard-finance-row__label">QR VTB CT / Thẻ / Chuyển khoản</span>
                        <strong id="dashboard-transfer-revenue" class="dashboard-finance-row__value">0đ</strong>
                        <div id="dashboard-transfer-breakdown" class="dashboard-card__breakdown dashboard-finance-row__detail"></div>
                    </div>
                    <div class="dashboard-finance-row dashboard-finance-row--noncash dashboard-finance-row--with-detail" id="dashboard-voucher-card" style="display:none;">
                        <span class="dashboard-finance-row__label">Voucher đã nhận</span>
                        <strong id="dashboard-voucher-revenue" class="dashboard-finance-row__value">0đ</strong>
                        <div id="dashboard-voucher-breakdown" class="dashboard-card__breakdown dashboard-finance-row__detail"></div>
                    </div>
                    <div class="dashboard-finance-row dashboard-finance-row--noncash" id="dashboard-offset-card" style="display:none;">
                        <span class="dashboard-finance-row__label">Đối trừ công nợ</span>
                        <strong id="dashboard-offset-revenue" class="dashboard-finance-row__value">0đ</strong>
                    </div>
                    <div class="dashboard-finance-row dashboard-finance-row--refund">
                        <span class="dashboard-finance-row__label">Trừ tiền đã trả khách</span>
                        <strong id="dashboard-refund-amount" class="dashboard-finance-row__value">0đ</strong>
                    </div>
                    <div class="dashboard-finance-row dashboard-finance-row--total">
                        <span class="dashboard-finance-row__label">Tiền thực nhận</span>
                        <strong id="dashboard-net-revenue" class="dashboard-finance-row__value">0đ</strong>
                    </div>
                </div>
            </section>
        </div>

        <section class="dashboard-products-section bg-white rounded-2xl shadow-sm border border-gray-200 p-4 mb-6">
            <div class="dashboard-products-heading flex flex-col gap-1 md:flex-row md:items-center md:justify-between">
                <div>
                    <h2 class="pos-section-title">Thống kê sản phẩm</h2>
                    <p class="pos-section-subtitle mb-0">Hàng bán và hàng tặng trong thời gian đã chọn</p>
                </div>
            </div>
            <?php
        tgs_pos_render_filter_table_card([
            'card_class' => 'p-0 border-0 shadow-none bg-transparent',
            // Điện thoại: bảng thành danh sách thẻ, xem pos-mobile-subpage.css
            'mobile_cards' => true,
            'table_id' => 'dashboard-products-table',
            'table_class' => 'pos-table min-w-full text-sm',
            'filter_input_class' => 'dashboard-column-filter pos-column-filter',
            'columns' => [
                ['label' => '#', 'key' => 'index', 'placeholder' => 'Lọc #'],
                ['label' => 'Sản phẩm', 'key' => 'name', 'placeholder' => 'Lọc sản phẩm'],
                ['label' => 'SKU', 'key' => 'sku', 'placeholder' => 'Lọc SKU'],
                ['label' => 'Tồn đầu', 'key' => 'beginning', 'placeholder' => 'Lọc tồn đầu', 'th_class' => 'pos-table-th-right'],
                ['label' => 'Số lượng', 'key' => 'sold', 'placeholder' => 'Lọc số lượng', 'th_class' => 'pos-table-th-right'],
                ['label' => 'Doanh thu', 'key' => 'revenue', 'placeholder' => 'Lọc doanh thu', 'th_class' => 'pos-table-th-right'],
                ['label' => 'Tồn cuối', 'key' => 'ending', 'placeholder' => 'Lọc tồn cuối', 'th_class' => 'pos-table-th-right'],
            ],
            'tbody_id' => 'dashboard-all-products',
            'render_empty_row' => false,
            'before_table_html' => '<div id="dashboard-strategic-summary" class="dashboard-strategic-summary"></div>'
                . '<div class="dashboard-products-toolbar">'
                . '<div id="dashboard-strategic-groups" class="dashboard-strategic-groups"></div>'
                . '<div class="dashboard-products-tabs" id="dashboard-products-tabs">'
                . '<button type="button" id="dashboard-products-tab-all" data-tab="all" class="dashboard-products-tab is-active">Tất cả</button>'
                . '<button type="button" id="dashboard-products-tab-sold" data-tab="sold" class="dashboard-products-tab">Hàng bán</button>'
                . '<button type="button" id="dashboard-products-tab-gift" data-tab="gift" class="dashboard-products-tab">Hàng tặng</button>'
                . '</div>'
                . '</div>'
                // Ô tìm nhanh: chỉ hiện trên điện thoại, thay cả hàng lọc theo cột
                . '<div class="dashboard-mobile-search">'
                . '<input type="search" id="dashboard-mobile-search" inputmode="search" autocomplete="off"'
                . ' placeholder="Tìm mã hàng hoặc tên sản phẩm">'
                . '</div>',
        ]);
        ?>
        </section>
    </div>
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
                <p class="text-sm text-gray-500 mb-0">Tổng hợp số đơn và doanh thu theo từng giờ trong khoảng đã chọn.
                </p>
            </div>
            <button type="button"
                class="w-10 h-10 rounded-full inline-flex items-center justify-center text-gray-500 hover:text-gray-700 hover:bg-gray-100"
                data-hourly-close="1" aria-label="Đóng modal">
                ×
            </button>
        </div>
        <div class="p-6 overflow-y-auto">
            <div class="rounded-xl bg-gray-50 border border-gray-200 px-3 py-2 mb-4 inline-block">
                <p class="text-xs text-gray-500 mb-1">Giờ cao điểm</p>
                <p id="dashboard-modal-peak-hour" class="text-sm font-semibold text-gray-800 mb-0">Chưa có dữ liệu</p>
            </div>
            <div id="dashboard-hourly-empty"
                class="hidden rounded-xl border border-dashed border-gray-200 bg-gray-50 px-4 py-10 text-center text-sm text-gray-400">
                Chưa có đơn hàng trong khoảng thời gian đã chọn.
            </div>
            <div id="dashboard-hourly-chart" class="dashboard-hourly-chart"></div>
        </div>
    </div>
</div>


<style>
.dashboard-products-tab {
    border: 1px solid transparent;
    background: transparent;
    color: #475569;
    border-radius: 0.5rem;
    padding: 0.3rem 0.72rem;
    font-size: 0.75rem;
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

#dashboard-loading {
    display: none !important;
}

/* Bộ lọc riêng của Tổng quan: chỉ giữ một hàng điều khiển, không chiếm diện
   tích bằng phần mô tả ngày vì ngày đang chọn đã nhìn thấy ngay trong hai ô. */
#tgs-pos-dashboard-page [data-start-id="dashboard-start-date"] {
    margin-bottom: 0.65rem !important;
    padding: 6px 8px !important;
}

#tgs-pos-dashboard-page [data-start-id="dashboard-start-date"] .pos-filter-grid {
    gap: 6px;
}

#tgs-pos-dashboard-page [data-start-id="dashboard-start-date"] .pos-filter-label-text {
    margin-bottom: 2px;
    font-size: 10px;
}

#tgs-pos-dashboard-page [data-start-id="dashboard-start-date"] .pos-filter-input,
#tgs-pos-dashboard-page [data-start-id="dashboard-start-date"] .pos-btn {
    min-height: 32px !important;
    height: 32px;
    padding-top: 3px;
    padding-bottom: 3px;
    font-size: 12px !important;
}

.dashboard-content-region {
    position: relative;
}

.dashboard-loading-overlay {
    position: absolute;
    inset: 0;
    z-index: 30;
    display: flex;
    align-items: flex-start;
    justify-content: center;
    padding: 2.5rem 1rem 1rem;
    background: rgba(248, 250, 252, 0.72);
    backdrop-filter: blur(2px);
    border-radius: 1.5rem;
}

.dashboard-loading-overlay.hidden {
    display: none !important;
}

.dashboard-loading-overlay__panel {
    display: inline-flex;
    align-items: center;
    gap: 0.75rem;
    padding: 0.9rem 1.2rem;
    border: 1px solid rgba(148, 163, 184, 0.22);
    border-radius: 9999px;
    background: rgba(255, 255, 255, 0.96);
    color: #334155;
    font-size: 0.92rem;
    font-weight: 700;
    box-shadow: 0 16px 36px rgba(15, 23, 42, 0.12);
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

.dashboard-finance-summary {
    display: grid;
    grid-template-columns: minmax(0, 0.85fr) minmax(0, 1.15fr);
    gap: 0.65rem;
    margin-bottom: 1rem;
}

.dashboard-finance-section {
    overflow: hidden;
    border: 1px solid #cbd8e8;
    border-radius: 0.75rem;
    background: #fff;
}

.dashboard-finance-section--sales {
    background: #fff;
}

.dashboard-finance-section__heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.6rem;
    min-height: 2.25rem;
    padding: 0.42rem 0.65rem;
    border-bottom: 1px solid #cbd8e8;
    background: #eaf1f8;
}

.dashboard-finance-section__heading h2 {
    margin: 0;
    color: #1e293b;
    font-size: 0.82rem;
    font-weight: 750;
}

.dashboard-payment-status {
    flex: 0 0 auto;
    padding: 0.16rem 0.48rem;
    border: 1px solid currentColor;
    border-radius: 999px;
    background: #fff;
    font-size: 0.66rem;
    font-weight: 700;
    white-space: nowrap;
}

.dashboard-finance-table {
    display: flex;
    flex-direction: column;
}

.dashboard-finance-row {
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto;
    align-items: center;
    column-gap: 0.75rem;
    min-height: 2.15rem;
    padding: 0.38rem 0.65rem;
    border-bottom: 1px solid #e2e8f0;
}

.dashboard-finance-row:last-child {
    border-bottom: 0;
}

.dashboard-finance-row__label {
    min-width: 0;
    color: #475569;
    font-size: 0.75rem;
    font-weight: 600;
    line-height: 1.25;
}

.dashboard-finance-row__value {
    color: #172033;
    font-size: 0.9rem;
    font-weight: 750;
    white-space: nowrap;
}

.dashboard-finance-row--refund .dashboard-finance-row__value {
    color: #dc2626;
}

.dashboard-finance-row--noncash {
    background: #faf7ff;
}

.dashboard-finance-row--noncash .dashboard-finance-row__value {
    color: #6d28d9;
}

.dashboard-finance-row--total {
    background: #ecfdf5;
}

.dashboard-finance-row--total .dashboard-finance-row__label,
.dashboard-finance-row--total .dashboard-finance-row__value {
    color: #047857;
    font-weight: 800;
}

.dashboard-finance-row__detail {
    grid-column: 1 / -1;
    margin-top: 0.18rem !important;
    padding-left: 0.65rem;
}

@media (max-width: 767px) {
    .dashboard-finance-summary {
        grid-template-columns: 1fr;
    }
}

.dashboard-card--soft {
    min-height: 5.9rem;
    background: #ffffff;
}

.dashboard-card--refund {
    border-color: rgba(220, 38, 38, 0.25);
    background: #fef2f2;
}

.dashboard-card--refund .dashboard-card__value {
    color: #dc2626;
}

.dashboard-card--noncash {
    border-color: rgba(124, 58, 237, 0.2);
    background: #faf7ff;
}

.dashboard-card--noncash .dashboard-card__value {
    color: #6d28d9;
}

.dashboard-card--net {
    border-color: rgba(5, 150, 105, 0.3);
    background: #ecfdf5;
}

.dashboard-card--net .dashboard-card__value {
    color: #047857;
}

.dashboard-card--primary {
    border-width: 1.5px;
    box-shadow: 0 10px 22px rgba(5, 150, 105, 0.09);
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

.dashboard-products-section {
    padding: 0.75rem !important;
}

.dashboard-products-heading {
    margin-bottom: 0.55rem;
}

.dashboard-products-heading .pos-section-title {
    font-size: 1rem;
    line-height: 1.25;
}

.dashboard-products-heading .pos-section-subtitle {
    font-size: 0.72rem;
    line-height: 1.2;
}

.dashboard-strategic-summary {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 0;
    overflow: hidden;
    margin-bottom: 0.5rem;
    border: 1px solid #d8e1ec;
    border-radius: 0.65rem;
    background: #f8fafc;
}

.dashboard-strategic-card {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.65rem;
    min-width: 0;
    padding: 0.42rem 0.65rem;
    border-right: 1px solid #d8e1ec;
    background: transparent;
}

.dashboard-strategic-card:last-child {
    border-right: 0;
}

.dashboard-strategic-card__label {
    min-width: 0;
    margin: 0;
    color: #64748b;
    font-size: 0.68rem;
    font-weight: 700;
    letter-spacing: 0.02em;
    line-height: 1.2;
    text-transform: none;
}

.dashboard-strategic-card__value {
    flex: 0 0 auto;
    font-size: 0.9rem;
    font-weight: 800;
    color: #0f172a;
    line-height: 1;
}

.dashboard-strategic-card__hint {
    display: block;
    margin-top: 0.25rem;
    font-size: 0.78rem;
    color: #64748b;
}

.dashboard-strategic-groups {
    position: relative;
    z-index: 20;
    width: min(100%, 34rem);
    margin: 0;
}

.dashboard-products-toolbar {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    margin-bottom: 0.5rem;
}

.dashboard-products-tabs {
    display: inline-flex;
    flex: 0 0 auto;
    gap: 0.2rem;
    padding: 0.18rem;
    border: 1px solid #d8e1ec;
    border-radius: 0.65rem;
    background: #f8fafc;
}

.dashboard-strategic-select {
    position: relative;
}

.dashboard-strategic-select__toggle {
    display: flex;
    width: 100%;
    min-height: 2rem;
    align-items: center;
    gap: 0.6rem;
    border: 1px solid #cbd5e1;
    border-radius: 0.7rem;
    background: #fff;
    padding: 0.3rem 0.6rem;
    color: #0f172a;
    text-align: left;
    box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
}

.dashboard-strategic-select.is-open .dashboard-strategic-select__toggle,
.dashboard-strategic-select__toggle:hover {
    border-color: var(--pos-accent);
    box-shadow: 0 0 0 3px color-mix(in srgb, var(--pos-accent) 14%, transparent);
}

.dashboard-strategic-select__toggle-label {
    min-width: 0;
    flex: 1;
    overflow: hidden;
    font-size: 0.82rem;
    font-weight: 650;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.dashboard-strategic-select__toggle-meta,
.dashboard-strategic-select__count {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 1.65rem;
    height: 1.45rem;
    padding: 0 0.4rem;
    border-radius: 9999px;
    background: #e2e8f0;
    color: #475569;
    font-size: 0.7rem;
    font-weight: 800;
}

.dashboard-strategic-select__chevron {
    color: #64748b;
    font-size: 1rem;
    line-height: 1;
    transition: transform 0.18s ease;
}

.dashboard-strategic-select.is-open .dashboard-strategic-select__chevron {
    transform: rotate(180deg);
}

.dashboard-strategic-select__dropdown {
    position: absolute;
    top: calc(100% + 0.35rem);
    left: 0;
    right: 0;
    display: none;
    overflow: hidden;
    border: 1px solid #cbd5e1;
    border-radius: 0.75rem;
    background: #fff;
    box-shadow: 0 18px 40px rgba(15, 23, 42, 0.18);
}

.dashboard-strategic-select.is-open .dashboard-strategic-select__dropdown {
    display: block;
}

.dashboard-strategic-select__header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
    padding: 0.55rem 0.7rem;
    border-bottom: 1px solid #e2e8f0;
    color: #334155;
    font-size: 0.76rem;
}

.dashboard-strategic-select__clear {
    color: var(--pos-accent);
    font-size: 0.74rem;
    font-weight: 700;
}

.dashboard-strategic-select__clear:disabled {
    color: #94a3b8;
    cursor: default;
}

.dashboard-strategic-select__options {
    max-height: 17rem;
    overflow-y: auto;
    padding: 0.3rem;
}

.dashboard-strategic-select__option {
    display: grid;
    width: 100%;
    grid-template-columns: 1.25rem minmax(0, 1fr) auto;
    align-items: center;
    gap: 0.55rem;
    padding: 0.46rem 0.5rem;
    border-radius: 0.5rem;
    color: #334155;
    font-size: 0.78rem;
    text-align: left;
}

.dashboard-strategic-select__option:hover {
    background: #f1f5f9;
}

.dashboard-strategic-select__option.is-selected {
    background: color-mix(in srgb, var(--pos-accent) 9%, white);
    color: var(--pos-accent);
    font-weight: 700;
}

.dashboard-strategic-select__check {
    display: inline-flex;
    width: 1.1rem;
    height: 1.1rem;
    align-items: center;
    justify-content: center;
    border: 1px solid #94a3b8;
    border-radius: 0.25rem;
    color: #fff;
    font-size: 0.72rem;
    line-height: 1;
}

.dashboard-strategic-select__option.is-selected .dashboard-strategic-select__check {
    border-color: var(--pos-accent);
    background: var(--pos-accent);
}

.dashboard-strategic-select__name {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

@media (max-width: 767px) {
    .dashboard-strategic-summary {
        grid-template-columns: 1fr;
    }

    .dashboard-strategic-groups {
        width: 100%;
    }

    .dashboard-products-toolbar {
        align-items: stretch;
        flex-direction: column;
    }

    .dashboard-products-tabs {
        align-self: flex-start;
    }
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

/*
 * ══════════════════════════════════════════════════════════════════════════
 * ĐIỆN THOẠI — MÀN ĐI KIỂM HÀNG
 *
 * Phần CƠ CHẾ (bảng thành thẻ, gỡ khung cuộn ngang, gỡ max-width:0 của ô)
 * nằm ở assets/css/pos-mobile-subpage.css, dùng chung cho mọi trang con.
 * Ở đây chỉ còn cách xếp riêng của màn này: shop cầm điện thoại đi giữa kệ
 * nên mã hàng và tồn cuối phải đập vào mắt trước.
 *
 *   ┌──────────────────────────────┬────────┐
 *   │ Bimbosan 1 400g              │ TỒN    │
 *   │ BIM400                       │ CUỐI   │
 *   │ TỒN ĐẦU   BÁN   DOANH THU    │   8    │
 *   └──────────────────────────────┴────────┘
 * ══════════════════════════════════════════════════════════════════════════
 */

.dashboard-mobile-search {
    display: none;
    margin-bottom: 0.6rem;
}

.dashboard-mobile-search input {
    width: 100%;
    height: 42px;
    padding: 0 12px;
    font-size: 15px;
    border: 1px solid #cbd5e1;
    border-radius: 10px;
    background: #fff;
    color: #0f172a;
}

.dashboard-mobile-search input:focus {
    outline: none;
    border-color: var(--pos-accent);
    box-shadow: 0 0 0 3px color-mix(in srgb, var(--pos-accent) 18%, transparent);
}

@media (max-width: 700px) {
    .dashboard-mobile-search {
        display: block;
    }

    /* Ba ô tổng xếp dọc chiếm gần trọn màn trước khi thấy được bảng */
    .dashboard-strategic-summary {
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 0.4rem;
    }

    .dashboard-strategic-card {
        padding: 0.5rem 0.55rem;
        border-radius: 0.7rem;
        box-shadow: none;
    }

    .dashboard-strategic-card__label {
        font-size: 0.6rem;
        letter-spacing: 0.02em;
        margin-bottom: 0.15rem;
    }

    .dashboard-strategic-card__value {
        font-size: 1rem;
    }

    /* Dòng giải thích dài dòng, đi kiểm hàng không ai đọc */
    .dashboard-strategic-card__hint {
        display: none;
    }

    /* Xếp bảy ô thành thẻ, thay cho kiểu mỗi ô một hàng mặc định */
    body.pos-ui-v2 table#dashboard-products-table tbody tr {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr)) 74px;
        column-gap: 8px;
        align-items: start;
    }

    body.pos-ui-v2 table#dashboard-products-table tbody td {
        display: block;
        justify-content: flex-start;
        gap: 0;
    }

    /* Số thứ tự: đi kiểm hàng không ai dùng tới */
    body.pos-ui-v2 table#dashboard-products-table tbody td:nth-child(1) {
        display: none;
    }

    body.pos-ui-v2 table#dashboard-products-table tbody td:nth-child(2) {
        grid-column: 1 / 4;
        grid-row: 1;
    }

    body.pos-ui-v2 table#dashboard-products-table tbody td:nth-child(2)::before {
        content: none;
    }

    body.pos-ui-v2 table#dashboard-products-table tbody td:nth-child(2) > div {
        font-size: 14.5px;
        line-height: 1.3;
        font-weight: 600;
        color: #0f172a;
        white-space: normal;
    }

    /* Mã hàng — thứ shop dò trên vỏ hộp, chữ đều để đọc số cho nhanh */
    body.pos-ui-v2 table#dashboard-products-table tbody td:nth-child(3) {
        grid-column: 1 / 4;
        grid-row: 2;
        font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
        font-size: 12.5px;
        letter-spacing: 0.02em;
        color: #475569;
    }

    body.pos-ui-v2 table#dashboard-products-table tbody td:nth-child(3)::before {
        content: none;
    }

    body.pos-ui-v2 table#dashboard-products-table tbody td:nth-child(4),
    body.pos-ui-v2 table#dashboard-products-table tbody td:nth-child(5),
    body.pos-ui-v2 table#dashboard-products-table tbody td:nth-child(6) {
        grid-row: 3;
        margin-top: 5px;
        font-size: 12.5px;
        font-weight: 600;
        color: #334155;
    }

    body.pos-ui-v2 table#dashboard-products-table tbody td:nth-child(4) { grid-column: 1; }
    body.pos-ui-v2 table#dashboard-products-table tbody td:nth-child(5) { grid-column: 2; }
    body.pos-ui-v2 table#dashboard-products-table tbody td:nth-child(6) { grid-column: 3; }

    body.pos-ui-v2 table#dashboard-products-table tbody td:nth-child(4)::before,
    body.pos-ui-v2 table#dashboard-products-table tbody td:nth-child(5)::before,
    body.pos-ui-v2 table#dashboard-products-table tbody td:nth-child(6)::before {
        display: block;
        font-size: 9.5px;
        font-weight: 700;
    }

    /* TỒN CUỐI — con số đem đối chiếu với đếm tay, cho to và tách hẳn ra */
    body.pos-ui-v2 table#dashboard-products-table tbody td:nth-child(7) {
        grid-column: 4;
        grid-row: 1 / 4;
        align-self: stretch;
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        gap: 1px;
        padding: 4px 2px !important;
        border-radius: 10px;
        background: #ecfdf5;
        border: 1px solid #a7f3d0;
        font-size: 19px;
        font-weight: 800;
        color: #047857;
        text-align: center;
    }

    body.pos-ui-v2 table#dashboard-products-table tbody td:nth-child(7)::before {
        font-size: 8.5px;
        font-weight: 700;
        color: #059669;
    }

    /* Hàng tên nhóm hàng: trải hết bề ngang, tách khỏi thẻ phía dưới */
    body.pos-ui-v2 table#dashboard-products-table tbody tr.dashboard-group-row {
        display: block;
        padding: 12px 10px 2px;
        border-bottom: 0;
    }

    /*
     * HÀNG TỔNG Ở CUỐI — xếp cùng dáng với thẻ sản phẩm để mắt đỡ phải đổi
     * kiểu đọc: ba số nhỏ bên trái, tổng tồn cuối trong ô xanh bên phải.
     *
     * Ô đầu là số dòng đang xem. Nhãn gốc của cột đó là "#" — vô nghĩa khi
     * đứng một mình, nên viết lại thành chữ.
     */
    body.pos-ui-v2 table#dashboard-products-table tfoot tr {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr)) 74px;
        column-gap: 8px;
        align-items: start;
    }

    body.pos-ui-v2 table#dashboard-products-table tfoot td {
        display: block;
        justify-content: flex-start;
        gap: 0;
    }

    body.pos-ui-v2 table#dashboard-products-table tfoot td:nth-child(1) {
        grid-column: 1 / 4;
        grid-row: 1;
        margin-bottom: 4px;
        font-size: 12.5px;
        color: #0f172a;
    }

    body.pos-ui-v2 table#dashboard-products-table tfoot td:nth-child(1)::before {
        content: "Đang xem";
        display: inline;
        margin-right: 6px;
    }

    body.pos-ui-v2 table#dashboard-products-table tfoot td:nth-child(4),
    body.pos-ui-v2 table#dashboard-products-table tfoot td:nth-child(5),
    body.pos-ui-v2 table#dashboard-products-table tfoot td:nth-child(6) {
        grid-row: 2;
        font-size: 12.5px;
        color: #334155;
    }

    body.pos-ui-v2 table#dashboard-products-table tfoot td:nth-child(4) { grid-column: 1; }
    body.pos-ui-v2 table#dashboard-products-table tfoot td:nth-child(5) { grid-column: 2; }
    body.pos-ui-v2 table#dashboard-products-table tfoot td:nth-child(6) { grid-column: 3; }

    body.pos-ui-v2 table#dashboard-products-table tfoot td:nth-child(4)::before,
    body.pos-ui-v2 table#dashboard-products-table tfoot td:nth-child(5)::before,
    body.pos-ui-v2 table#dashboard-products-table tfoot td:nth-child(6)::before {
        display: block;
        font-size: 9.5px;
        font-weight: 700;
    }

    /* Tổng tồn cuối: cùng chỗ, cùng màu với ô tồn của từng thẻ */
    body.pos-ui-v2 table#dashboard-products-table tfoot td:nth-child(7) {
        grid-column: 4;
        grid-row: 1 / 3;
        align-self: stretch;
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        gap: 1px;
        padding: 4px 2px !important;
        border-radius: 10px;
        background: #d1fae5;
        border: 1px solid #6ee7b7;
        font-size: 17px;
        font-weight: 800;
        color: #065f46;
        text-align: center;
    }

    body.pos-ui-v2 table#dashboard-products-table tfoot td:nth-child(7)::before {
        font-size: 8.5px;
        font-weight: 700;
        color: #047857;
    }
}

</style>

<script
    src="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/js/pos-stats-dashboard.js'); ?>?ver=<?php echo esc_attr($dashboard_js_ver); ?>">
</script>

<script>
</script>

<?php tgs_pos_layout_footer(); ?>
