<?php

/**
 * Template: POS Frontend - Theo dõi sản phẩm
 *
 * @package WooCommerce Point Of Sale
 * @since 1.0.2
 */

defined('ABSPATH') || exit;

if (!is_user_logged_in()) {
    wp_redirect(home_url('pos-login'));
    exit;
}

include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-sidebar.php';
include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-layout-common.php';
?>

<?php tgs_pos_layout_header('Theo dõi sản phẩm', 'expiring'); ?>

<style>
    .tgs-date-monitor {
        max-width: 1520px;
        margin: 0 auto;
        min-height: calc(100vh - 80px);
    }

    .tgs-date-monitor-hero {
        background:
            radial-gradient(circle at top left, rgba(255, 255, 255, 0.55), transparent 35%),
            linear-gradient(135deg, #eefaf4 0%, #f9fcff 45%, #fff8ee 100%);
        border: 1px solid rgba(15, 23, 42, 0.08);
        border-radius: 28px;
        box-shadow: 0 18px 48px rgba(15, 23, 42, 0.08);
        overflow: hidden;
        position: relative;
    }

    .tgs-date-monitor-hero::after {
        content: '';
        position: absolute;
        inset: auto -40px -60px auto;
        width: 220px;
        height: 220px;
        background: radial-gradient(circle, rgba(34, 197, 94, 0.18), transparent 65%);
        pointer-events: none;
    }

    .tgs-section-card {
        background: #fff;
        border: 1px solid rgba(15, 23, 42, 0.08);
        border-radius: 26px;
        box-shadow: 0 18px 44px rgba(15, 23, 42, 0.06);
        overflow: hidden;
    }

    .tgs-table-wrap {
        overflow-x: auto;
    }

    .tgs-filter-table {
        width: 100%;
        min-width: 1140px;
        table-layout: fixed;
        border-collapse: separate;
        border-spacing: 0;
    }

    .tgs-filter-table col.col-product { width: 25%; }
    .tgs-filter-table col.col-sku { width: 12%; }
    .tgs-filter-table col.col-barcode { width: 15%; }
    .tgs-filter-table col.col-tracking { width: 10%; }
    .tgs-filter-table col.col-price { width: 12%; }
    .tgs-filter-table col.col-qty { width: 8%; }
    .tgs-filter-table col.col-expiry { width: 18%; }

    .tgs-filter-table thead tr:first-child th {
        background: #eff8f2;
        color: #31524a;
        padding: 6px 6px;
        text-align: left;
        font-size: 11px;
        font-weight: 700;
        letter-spacing: 0.03em;
        text-transform: uppercase;
        border-bottom: 1px solid rgba(15, 23, 42, 0.08);
        vertical-align: bottom;
        white-space: nowrap;
    }

    .tgs-filter-table thead tr.tgs-filter-row th {
        background: #f8fafc;
        padding: 6px 6px;
        border-bottom: 1px solid rgba(15, 23, 42, 0.08);
    }

    .tgs-filter-input {
        width: 100%;
        border: 1px solid rgba(15, 23, 42, 0.12);
        border-radius: 10px;
        background: #fff;
        padding: 6px 8px;
        font-size: 11px;
        color: #0f172a;
        outline: none;
        transition: border-color 0.2s ease, box-shadow 0.2s ease;
    }

    .tgs-filter-input:focus {
        border-color: var(--pos-accent);
        box-shadow: 0 0 0 3px rgba(6, 182, 212, 0.14);
    }

    .tgs-filter-input::placeholder {
        color: #94a3b8;
    }

    .tgs-monitor-table {
        width: 100%;
        min-width: 980px;
        border-collapse: separate;
        border-spacing: 0;
    }

    .tgs-monitor-table th {
        background: #eff8f2;
        color: #31524a;
        padding: 14px 16px;
        text-align: left;
        font-size: 12px;
        font-weight: 700;
        letter-spacing: 0.04em;
        text-transform: uppercase;
        border-bottom: 1px solid rgba(15, 23, 42, 0.08);
    }

    .tgs-monitor-table td {
        padding: 4px 8px;
        border-bottom: 1px solid rgba(15, 23, 42, 0.06);
    }

    .tgs-monitor-table tr:last-child td {
        border-bottom: none;
    }

    .tgs-product-cell {
        min-width: 0;
    }

    .tgs-product-meta {
        display: flex;
        flex-wrap: wrap;
        gap: 6px;
        margin-top: 8px;
    }

    .tgs-meta-chip {
        display: inline-flex;
        align-items: center;
        gap: 4px;
        padding: 4px 10px;
        border-radius: 999px;
        background: #f6f7f8;
        color: #475569;
        font-size: 12px;
        line-height: 1.2;
    }

    .tgs-entry-list {
        display: flex;
        flex-direction: column;
        gap: 10px;
        min-width: 300px;
    }

    .tgs-entry-card {
        border: 1px solid rgba(15, 23, 42, 0.08);
        background: #fafcfb;
        border-radius: 16px;
        padding: 10px 12px;
    }

    .tgs-entry-card strong {
        color: #0f172a;
    }

    .tgs-entry-card small {
        display: block;
        color: #64748b;
        margin-top: 4px;
    }

    .tgs-entry-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 6px 12px;
        margin-top: 8px;
    }

    .tgs-entry-grid span {
        font-size: 12px;
        color: #475569;
    }

    .tgs-days-badge {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        padding: 4px 8px;
        border-radius: 999px;
        font-size: 11px;
        font-weight: 700;
        white-space: nowrap;
    }

    .tgs-days-critical {
        background: #fee2e2;
        color: #b91c1c;
    }

    .tgs-days-warning {
        background: #fef3c7;
        color: #b45309;
    }

    .tgs-days-normal {
        background: #dcfce7;
        color: #166534;
    }

    .tgs-entry-details {
        margin-top: 8px;
    }

    .tgs-entry-details summary {
        cursor: pointer;
        color: var(--pos-accent);
        font-size: 12px;
        font-weight: 700;
        list-style: none;
    }

    .tgs-entry-details summary::-webkit-details-marker {
        display: none;
    }

    .tgs-detail-trigger {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 28px;
        height: 28px;
        border-radius: 8px;
        border: 1px solid rgba(15, 23, 42, 0.15);
        background: #ffffff;
        color: #0f172a;
        transition: all 0.2s ease;
    }

    .tgs-detail-trigger:hover {
        border-color: var(--pos-accent);
        color: var(--pos-accent);
        background: #f8fafc;
    }

    .tgs-detail-modal {
        position: fixed;
        inset: 0;
        display: none;
        z-index: 80;
    }

    .tgs-detail-modal.active {
        display: block;
    }

    .tgs-detail-modal-backdrop {
        position: absolute;
        inset: 0;
        background: rgba(15, 23, 42, 0.45);
    }

    .tgs-detail-modal-card {
        position: relative;
        width: min(760px, calc(100% - 24px));
        margin: 6vh auto;
        border-radius: 22px;
        border: 1px solid rgba(15, 23, 42, 0.15);
        background: #fff;
        box-shadow: 0 24px 56px rgba(15, 23, 42, 0.24);
        overflow: hidden;
    }

    .tgs-detail-modal-list {
        max-height: 58vh;
        overflow-y: auto;
    }

    .tgs-section-tone-nontracking {
        background: linear-gradient(135deg, #f0fdf4 0%, #f8fafc 100%);
    }

    .tgs-section-tone-tracking {
        background: linear-gradient(135deg, #eff6ff 0%, #f8fafc 100%);
    }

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

    @media (max-width: 768px) {
        .tgs-date-monitor-hero,
        .tgs-section-card {
            border-radius: 20px;
        }

        .tgs-entry-grid {
            grid-template-columns: 1fr;
        }
    }
</style>

<div class="mobile-menu-overlay" id="mobile-menu-overlay" onclick="closeMobileMenu()"></div>

<div class="tgs-date-monitor p-3 sm:p-4 md:p-5 lg:p-6">
    <div class="mb-4" id="tgs-unified-meta"></div>

    <section class="tgs-date-monitor-hero p-4 sm:p-5 md:p-6 lg:p-7 mb-5">
        <div class="flex flex-col gap-5">
            <div class="min-w-0">
                <div class="flex items-center gap-3">
                    <button id="mobile-menu-toggle"
                        class="w-10 h-10 bg-cyan-600 text-white rounded-xl flex items-center justify-center lg:hidden"
                        style="background-color: var(--pos-accent);" onclick="toggleMobileMenu()">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                        </svg>
                    </button>
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-[0.2em] text-emerald-700">Quản lý tồn kho tại shop</p>
                        <h1 class="text-xl sm:text-2xl lg:text-3xl font-bold text-slate-900 mb-0">Theo dõi sản phẩm</h1>
                    </div>
                </div>
            </div>


        </div>
    </section>

    <div id="tgs-loading" class="tgs-section-card p-10 text-center text-slate-500" style="display: none;">
        <p class="text-base font-medium mb-2">Đang tổng hợp dữ liệu sản phẩm...</p>
        <p class="text-sm mb-0">Vui lòng chờ trong giây lát.</p>
    </div>

    <div id="tgs-empty" class="tgs-section-card p-10 text-center text-slate-400" style="display: none;">
        <p class="text-base font-medium text-slate-600 mb-2">Không có sản phẩm phù hợp bộ lọc đang chọn.</p>
        <p class="text-sm mb-0">Thử chuyển bộ lọc hoặc làm mới lại dữ liệu.</p>
    </div>

    <div id="tgs-sections" style="display: none;" class="space-y-5">
        <section class="tgs-section-card">
            <div class="px-4 sm:px-5 md:px-6 py-5 border-b border-slate-200/80 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3">
                <div>
                    <h2 class="text-lg sm:text-xl font-bold text-slate-900 mb-1">Bảng theo dõi toàn bộ sản phẩm</h2>
                    <p class="text-sm text-slate-600 mb-0">Bấm kính lúp để xem chi tiết theo hạn dùng.</p>
                </div>
            </div>
            <div class="px-4 sm:px-5 md:px-6 py-5 flex w-full flex-col xl:flex-row xl:items-end gap-3">
                <div class="flex w-full xl:w-auto flex-col sm:flex-row gap-3 xl:items-end">
                    <label class="flex flex-col gap-2 w-full sm:w-auto min-w-[190px]">
                        <span class="text-xs font-semibold uppercase tracking-[0.16em] text-slate-500">Bộ lọc HSD</span>
                        <select id="tgs-hsd-filter" class="rounded-2xl border border-slate-200 bg-white px-4 py-3 text-sm font-medium text-slate-700 shadow-sm focus:outline-none focus:ring-2 focus:ring-emerald-200">
                            <option value="all" selected>Tất cả</option>
                            <option value="has_hsd">Có HSD</option>
                        </select>
                    </label>
                    <label class="flex flex-col gap-2 w-full sm:w-auto min-w-[190px]">
                        <span class="text-xs font-semibold uppercase tracking-[0.16em] text-slate-500">Tình trạng theo dõi</span>
                        <select id="tgs-tracking-filter" class="rounded-2xl border border-slate-200 bg-white px-4 py-3 text-sm font-medium text-slate-700 shadow-sm focus:outline-none focus:ring-2 focus:ring-emerald-200">
                            <option value="all" selected>Tất cả</option>
                            <option value="tracking">Có theo dõi</option>
                            <option value="non_tracking">Không theo dõi</option>
                        </select>
                    </label>
                    <div class="flex flex-col gap-2 w-full sm:w-auto min-w-[170px]">
                        <span class="text-xs font-semibold uppercase tracking-[0.16em] text-slate-500">Cập nhật dữ liệu</span>
                        <button type="button" id="tgs-refresh-btn" class="rounded-2xl px-4 py-3 text-sm font-semibold text-white shadow-sm transition hover:opacity-90" style="background-color: var(--pos-accent);">
                            Làm mới ngay
                        </button>
                    </div>
                    <div class="flex flex-col gap-2 w-full sm:w-auto min-w-[170px]">
                        <span class="text-xs font-semibold uppercase tracking-[0.16em] text-slate-500">Bộ lọc bảng</span>
                        <button type="button" id="tgs-reset-filters" class="rounded-2xl px-4 py-3 text-sm font-semibold text-slate-700 border border-slate-200 bg-white shadow-sm transition hover:bg-slate-50">
                            Xóa bộ lọc cột
                        </button>
                    </div>
                </div>
            </div>
            <div class="tgs-table-wrap">
                <table class="tgs-filter-table tgs-monitor-table">
                    <colgroup>
                        <col class="col-product">
                        <col class="col-sku">
                        <col class="col-barcode">
                        <col class="col-tracking">
                        <col class="col-price">
                        <col class="col-qty">
                        <col class="col-expiry">
                    </colgroup>
                    <thead>
                        <tr>
                            <th>Sản phẩm</th>
                            <th>SKU</th>
                            <th>Barcode (Mã NSX)</th>
                            <th>Theo dõi</th>
                            <th>Giá</th>
                            <th>SL</th>
                            <th>HSD</th>
                        </tr>
                        <tr class="tgs-filter-row">
                            <th><input id="tgs-filter-product" class="tgs-filter-input" type="text" placeholder="Lọc tên sản phẩm"></th>
                            <th><input id="tgs-filter-sku" class="tgs-filter-input" type="text" placeholder="Lọc SKU"></th>
                            <th><input id="tgs-filter-barcode" class="tgs-filter-input" type="text" placeholder="Lọc barcode"></th>
                            <th><input id="tgs-filter-tracking" class="tgs-filter-input" type="text" placeholder="Lọc trạng thái"></th>
                            <th><input id="tgs-filter-price" class="tgs-filter-input" type="text" placeholder="Lọc giá bán"></th>
                            <th><input id="tgs-filter-quantity" class="tgs-filter-input" type="text" placeholder="Lọc số lượng"></th>
                            <th><input id="tgs-filter-expiry" class="tgs-filter-input" type="text" placeholder="Lọc HSD"></th>
                        </tr>
                    </thead>
                    <tbody id="tgs-unified-body"></tbody>
                </table>
            </div>
        </section>
    </div>

    <div id="tgs-detail-modal" class="tgs-detail-modal" aria-hidden="true">
        <div class="tgs-detail-modal-backdrop" id="tgs-detail-modal-backdrop"></div>
        <div class="tgs-detail-modal-card">
            <div class="px-5 py-4 border-b border-slate-200 flex items-start justify-between gap-3">
                <div>
                    <p id="tgs-detail-modal-type" class="text-xs font-semibold uppercase tracking-[0.16em] text-slate-500 mb-1"></p>
                    <h3 id="tgs-detail-modal-title" class="text-lg font-bold text-slate-900 mb-0"></h3>
                </div>
                <button type="button" id="tgs-detail-modal-close" class="rounded-lg px-3 py-2 text-sm border border-slate-200 hover:bg-slate-50">Đóng</button>
            </div>
            <div id="tgs-detail-modal-summary" class="px-5 py-3 bg-slate-50 text-sm text-slate-600"></div>
            <div id="tgs-detail-modal-list" class="tgs-detail-modal-list p-5 space-y-2"></div>
        </div>
    </div>
</div>

<script>
    jQuery(document).ready(function($) {
        var nonce = '<?php echo wp_create_nonce('tgs_pos_nonce'); ?>';
        var ajaxUrl = '<?php echo admin_url('admin-ajax.php'); ?>';

        function escapeHtml(text) {
            var map = {
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#039;'
            };
            return String(text || '').replace(/[&<>"']/g, function(m) {
                return map[m];
            });
        }

        function formatNumber(value) {
            return Number(value || 0).toLocaleString('vi-VN');
        }

        function formatPrice(value) {
            return Number(value || 0).toLocaleString('vi-VN') + ' đ';
        }

        function getDaysMeta(daysRemaining) {
            if (daysRemaining === null || daysRemaining === undefined || isNaN(daysRemaining)) {
                return {
                    className: 'tgs-days-normal',
                    text: 'Chưa có date'
                };
            }

            if (Number(daysRemaining) < 0) {
                return {
                    className: 'tgs-days-critical',
                    text: 'Đã quá hạn ' + Math.abs(Number(daysRemaining)) + ' ngày'
                };
            }

            if (Number(daysRemaining) <= 7) {
                return {
                    className: 'tgs-days-critical',
                    text: 'Còn ' + daysRemaining + ' ngày'
                };
            }

            if (Number(daysRemaining) <= 15) {
                return {
                    className: 'tgs-days-warning',
                    text: 'Còn ' + daysRemaining + ' ngày'
                };
            }

            return {
                className: 'tgs-days-normal',
                text: 'Còn ' + daysRemaining + ' ngày'
            };
        }

        function renderMetaChip(label, value) {
            return '<span class="tgs-meta-chip"><strong>' + escapeHtml(label) + ':</strong> ' + escapeHtml(value) + '</span>';
        }

        function normalizeSearchText(value) {
            return String(value || '').toLowerCase().trim();
        }

        function getFilterState() {
            return {
                product: $('#tgs-filter-product').val() || '',
                sku: $('#tgs-filter-sku').val() || '',
                barcode: $('#tgs-filter-barcode').val() || '',
                tracking: $('#tgs-filter-tracking').val() || '',
                price: $('#tgs-filter-price').val() || '',
                quantity: $('#tgs-filter-quantity').val() || '',
                expiry: $('#tgs-filter-expiry').val() || ''
            };
        }

        function setFilterState(state) {
            $('#tgs-filter-product').val(state.product || '');
            $('#tgs-filter-sku').val(state.sku || '');
            $('#tgs-filter-barcode').val(state.barcode || '');
            $('#tgs-filter-tracking').val(state.tracking || '');
            $('#tgs-filter-price').val(state.price || '');
            $('#tgs-filter-quantity').val(state.quantity || '');
            $('#tgs-filter-expiry').val(state.expiry || '');
        }

        function resetFilterState() {
            setFilterState({
                product: '',
                sku: '',
                barcode: '',
                tracking: '',
                price: '',
                quantity: '',
                expiry: ''
            });
            renderVisibleProducts();
        }

        function renderProductCell(product) {
            return '<div class="tgs-product-cell flex items-start gap-2">'
                + '<div class="min-w-0">'
                + '<p class="text-xs font-semibold text-slate-900 mb-0">' + escapeHtml(product.product_name) + '</p>'
                + '</div>'
                + '</div>';
        }

        function renderAlertCell(product) {
            var daysMeta = getDaysMeta(product.min_days_remaining);
            var nearestExpiry = product.earliest_exp_date_formatted || '—';
            var showNearestExpiry = nearestExpiry && nearestExpiry !== 'Không HSD';
            var displayText = showNearestExpiry ? nearestExpiry : daysMeta.text;
            return '<span class="tgs-days-badge ' + daysMeta.className + '">' + escapeHtml(displayText) + '</span>';
        }

        function renderTypeCell(product) {
            var isTracking = !!product.is_tracking;
            var badgeClass = isTracking
                ? 'bg-blue-50 text-blue-700 border border-blue-200'
                : 'bg-emerald-50 text-emerald-700 border border-emerald-200';
            return '<span class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-semibold ' + badgeClass + '">'
                + (isTracking ? 'Có' : 'Không')
                + '</span>';
        }

        function getProductAggregateQty(product) {
            if (product.is_tracking) {
                return Number(product.total_qty || product.total_entries || 0);
            }
            return Number(product.total_qty || 0);
        }

        function renderLotHsdSummaryCell(product, index) {
            var aggregateQty = getProductAggregateQty(product);
            return '<div class="flex items-center gap-2">'
                + '<div>'
                + '<p class="text-xs font-semibold text-slate-900 mb-0">' + formatNumber(aggregateQty) + '</p>'
                + '</div>'
                + '<button type="button" class="tgs-detail-trigger tgs-open-detail" data-index="' + index + '" title="Xem chi tiết hạn dùng">'
                + '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor">'
                + '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35m1.85-5.15a7 7 0 11-14 0 7 7 0 0114 0z" />'
                + '</svg>'
                + '</button>'
                + '</div>';
        }

        function renderUnifiedRows(items) {
            if (!items.length) {
                return '<tr><td colspan="7" class="text-center text-slate-400">Không có sản phẩm trong nhóm này.</td></tr>';
            }

            return items.map(function(item) {
                var product = item.product;
                var index = item.index;
                return '<tr>'
                    + '<td>' + renderProductCell(product) + '</td>'
                    + '<td><span class="text-xs font-medium text-slate-700">' + escapeHtml(product.sku || '—') + '</span></td>'
                    + '<td><span class="text-xs font-medium text-slate-700">' + escapeHtml(product.barcode_main || '—') + '</span></td>'
                    + '<td>' + renderTypeCell(product) + '</td>'
                    + '<td><p class="text-xs font-semibold text-slate-900 mb-0">' + formatPrice(product.sale_price) + '</p></td>'
                    + '<td>' + renderLotHsdSummaryCell(product, index) + '</td>'
                    + '<td>' + renderAlertCell(product) + '</td>'
                    + '</tr>';
            }).join('');
        }

        function renderUnifiedMeta(target, summary, products) {
            var totalQty = products.reduce(function(sum, item) {
                return sum + getProductAggregateQty(item);
            }, 0);
            target.html(
                renderMetaChip('Tổng SKU', formatNumber(summary.total_products || 0))
                + renderMetaChip('Có theo dõi', formatNumber(summary.tracking_products || 0))
                + renderMetaChip('Không theo dõi', formatNumber(summary.non_tracking_products || 0))
                + renderMetaChip('Tổng hàng', formatNumber(totalQty))
            );
        }

        function buildDetailRows(product) {
            var bucket = {};
            (product.expiry_entries || []).forEach(function(entry) {
                var key = entry.exp_date || entry.exp_date_formatted || 'unknown';
                if (!bucket[key]) {
                    bucket[key] = {
                        exp_date_formatted: entry.exp_date_formatted || '—',
                        days_remaining: entry.days_remaining,
                        quantity: 0
                    };
                }

                var qty = Number(entry.quantity || 0);
                if (!qty || qty < 0) {
                    qty = product.is_tracking ? 1 : 0;
                }
                bucket[key].quantity += qty;
            });

            var rows = Object.keys(bucket).map(function(key) {
                return bucket[key];
            });

            rows.sort(function(left, right) {
                var leftDays = Number(left.days_remaining || 99999);
                var rightDays = Number(right.days_remaining || 99999);
                return leftDays - rightDays;
            });

            return rows;
        }

        function openDetailModal(product) {
            var rows = buildDetailRows(product);
            var totalQty = rows.reduce(function(sum, row) {
                return sum + Number(row.quantity || 0);
            }, 0);

            $('#tgs-detail-modal-type').text(product.is_tracking ? 'Có theo dõi' : 'Không theo dõi');
            $('#tgs-detail-modal-title').text(product.product_name || 'Chi tiết hạn dùng');
            $('#tgs-detail-modal-summary').html(
                '<strong>' + formatNumber(totalQty) + ' sản phẩm</strong>'
                + ' trên <strong>' + formatNumber(rows.length) + ' mốc HSD</strong>'
            );

            if (!rows.length) {
                $('#tgs-detail-modal-list').html('<p class="text-sm text-slate-400 mb-0">Không có dữ liệu chi tiết.</p>');
            } else {
                var html = rows.map(function(row) {
                    var badge = getDaysMeta(row.days_remaining);
                    var expDateLabel = row.exp_date_formatted || 'Không HSD';
                    return '<div class="rounded-xl border border-slate-200 p-3">'
                        + '<div class="flex items-start justify-between gap-3">'
                        + '<div>'
                        + '<p class="text-sm font-semibold text-slate-900 mb-1">Hạn dùng: ' + escapeHtml(expDateLabel) + '</p>'
                        + '<p class="text-sm text-slate-600 mb-0">Số lượng: <strong class="text-slate-900">' + formatNumber(row.quantity) + '</strong></p>'
                        + '</div>'
                        + '<span class="tgs-days-badge ' + badge.className + '">' + escapeHtml(badge.text) + '</span>'
                        + '</div>'
                        + '</div>';
                }).join('');

                $('#tgs-detail-modal-list').html(html);
            }

            $('#tgs-detail-modal').addClass('active').attr('aria-hidden', 'false');
        }

        function closeDetailModal() {
            $('#tgs-detail-modal').removeClass('active').attr('aria-hidden', 'true');
        }

        var unifiedProducts = [];

        function getVisibleProducts() {
            var filters = getFilterState();

            return unifiedProducts.filter(function(product) {
                var aggregateQty = getProductAggregateQty(product);
                var searchProduct = normalizeSearchText(product.product_name || '');
                var searchSku = normalizeSearchText(product.sku || '');
                var searchBarcode = normalizeSearchText(product.barcode_main || '');
                var searchTracking = normalizeSearchText(product.is_tracking ? 'Có theo dõi' : 'Không theo dõi');
                var searchPrice = normalizeSearchText(formatPrice(product.sale_price));
                var searchQuantity = normalizeSearchText(formatNumber(aggregateQty));
                var searchExpiry = normalizeSearchText([
                    product.earliest_exp_date_formatted || '',
                    product.min_days_remaining === null || product.min_days_remaining === undefined ? '' : ('Còn ' + product.min_days_remaining + ' ngày')
                ].join(' '));

                if (filters.product && searchProduct.indexOf(normalizeSearchText(filters.product)) === -1) {
                    return false;
                }
                if (filters.sku && searchSku.indexOf(normalizeSearchText(filters.sku)) === -1) {
                    return false;
                }
                if (filters.barcode && searchBarcode.indexOf(normalizeSearchText(filters.barcode)) === -1) {
                    return false;
                }
                if (filters.tracking && searchTracking.indexOf(normalizeSearchText(filters.tracking)) === -1) {
                    return false;
                }
                if (filters.price && searchPrice.indexOf(normalizeSearchText(filters.price)) === -1) {
                    return false;
                }
                if (filters.quantity && searchQuantity.indexOf(normalizeSearchText(filters.quantity)) === -1) {
                    return false;
                }
                if (filters.expiry && searchExpiry.indexOf(normalizeSearchText(filters.expiry)) === -1) {
                    return false;
                }

                return true;
            });
        }

        function renderVisibleProducts() {
            var visibleProducts = getVisibleProducts();
            var rowItems = visibleProducts.map(function(product) {
                return {
                    product: product,
                    index: unifiedProducts.indexOf(product)
                };
            });
            $('#tgs-unified-body').html(renderUnifiedRows(rowItems));
            renderUnifiedMeta($('#tgs-unified-meta'), {
                total_products: visibleProducts.length,
                tracking_products: visibleProducts.filter(function(item) { return !!item.is_tracking; }).length,
                non_tracking_products: visibleProducts.filter(function(item) { return !item.is_tracking; }).length
            }, visibleProducts);
        }

        function setLastUpdated() {
            var now = new Date();
            $('#tgs-last-updated').text('Cập nhật lúc ' + now.toLocaleTimeString('vi-VN', {
                hour: '2-digit',
                minute: '2-digit'
            }) + ' - ' + now.toLocaleDateString('vi-VN'));
        }

        function loadDateMonitor() {
            var days = 0;
            var hsdFilter = $('#tgs-hsd-filter').val();
            var trackingFilter = $('#tgs-tracking-filter').val();

            $('#tgs-loading').show();
            $('#tgs-empty').hide().html('<p class="text-base font-medium text-slate-600 mb-2">Không có sản phẩm phù hợp bộ lọc đang chọn.</p><p class="text-sm mb-0">Thử chuyển bộ lọc hoặc làm mới lại dữ liệu.</p>');
            $('#tgs-sections').hide();
            $('#tgs-unified-body').empty();
            unifiedProducts = [];

            $.ajax({
                url: ajaxUrl,
                type: 'POST',
                data: {
                    action: 'tgs_pos_get_expiring_products',
                    days: days,
                    hsd_filter: hsdFilter,
                    tracking_filter: trackingFilter,
                    nonce: nonce
                },
                success: function(response) {
                    $('#tgs-loading').hide();

                    if (!response.success || !response.data || !response.data.summary) {
                        $('#tgs-empty').show();
                        $('#tgs-total-count').text('0 SKU phù hợp bộ lọc đang xem');
                        return;
                    }

                    var data = response.data;
                    var summary = data.summary || {};
                    var nonTracking = Array.isArray(data.non_tracking_products) ? data.non_tracking_products : [];
                    var tracking = Array.isArray(data.tracking_products) ? data.tracking_products : [];
                    var products = Array.isArray(data.products) ? data.products : nonTracking.concat(tracking);
                    var hsdLabel = (data.hsd_filter || hsdFilter) === 'has_hsd' ? 'Có HSD' : 'Tất cả HSD';
                    var trackingLabel = 'Có theo dõi + Không theo dõi';
                    if ((data.tracking_filter || trackingFilter) === 'tracking') {
                        trackingLabel = 'Có theo dõi';
                    } else if ((data.tracking_filter || trackingFilter) === 'non_tracking') {
                        trackingLabel = 'Không theo dõi';
                    }

                    unifiedProducts = products.sort(function(left, right) {
                        return String(left.product_name || '').localeCompare(String(right.product_name || ''));
                    });

                    $('#tgs-total-count').text(formatNumber(summary.total_products || 0) + ' SKU | ' + hsdLabel + ' | ' + trackingLabel);
                    setLastUpdated();

                    if (!unifiedProducts.length) {
                        $('#tgs-empty').show();
                        return;
                    }

                    renderVisibleProducts();
                    $('#tgs-sections').show();
                },
                error: function() {
                    $('#tgs-loading').hide();
                    $('#tgs-empty').show().html('<p class="text-base font-medium text-red-600 mb-2">Lỗi khi tải dữ liệu sản phẩm.</p><p class="text-sm text-slate-500 mb-0">Kiểm tra lại kết nối hoặc thử làm mới sau.</p>');
                    $('#tgs-total-count').text('Không thể tải dữ liệu');
                }
            });
        }

        loadDateMonitor();

        $('#tgs-hsd-filter, #tgs-tracking-filter').on('change', loadDateMonitor);
        $('#tgs-refresh-btn').on('click', loadDateMonitor);
        $('#tgs-reset-filters').on('click', resetFilterState);
        $('#tgs-filter-product, #tgs-filter-sku, #tgs-filter-barcode, #tgs-filter-tracking, #tgs-filter-price, #tgs-filter-quantity, #tgs-filter-expiry').on('input', function() {
            renderVisibleProducts();
        });

        $(document).on('click', '.tgs-open-detail', function() {
            var index = Number($(this).data('index'));
            if (!isNaN(index) && unifiedProducts[index]) {
                openDetailModal(unifiedProducts[index]);
            }
        });

        $('#tgs-detail-modal-close, #tgs-detail-modal-backdrop').on('click', closeDetailModal);
        $(document).on('keydown', function(event) {
            if (event.key === 'Escape') {
                closeDetailModal();
            }
        });
    });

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