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
    max-width: 100%;
    margin: 0 auto;
    min-height: calc(100vh - 72px);
}

.tgs-section-card {
    background: #fff;
    border: 1px solid #e5e7eb;
    border-radius: 0.75rem;
    box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
    overflow: hidden;
}

.tgs-table-wrap {
    overflow: auto;
    max-height: min(62vh, 700px);
}

.tgs-filter-table {
    width: 100%;
    min-width: 1140px;
    table-layout: fixed;
    border-collapse: separate;
    border-spacing: 0;
}

.tgs-filter-table col.col-index {
    width: 4%;
}

.tgs-filter-table th.tgs-col-index-th {
    text-align: center;
}

.tgs-filter-table th.tgs-col-index-th .tgs-filter-input {
    display: none;
}

.tgs-monitor-table td:first-child {
    text-align: center;
}

.tgs-filter-table col.col-sku {
    width: 14%;
}

.tgs-filter-table col.col-product {
    width: 30%;
}

.tgs-filter-table col.col-price {
    width: 14%;
}

.tgs-filter-table col.col-qty {
    width: 10%;
}

.tgs-filter-table col.col-maxqty {
    width: 12%;
}

.tgs-filter-table col.col-expiry {
    width: 16%;
}

.tgs-filter-table thead tr:first-child th {
    background: #fff;
    color: #4b5563;
    padding: 10px 8px;
    text-align: left;
    font-size: 13px;
    font-weight: 600;
    border-bottom: 1px solid #e5e7eb;
    vertical-align: bottom;
    white-space: nowrap;
    position: sticky;
    top: 0;
    z-index: 30;
}

.tgs-filter-table thead tr.tgs-filter-row th {
    background: #fff;
    padding: 4px;
    border-bottom: 1px solid #e5e7eb;
    position: sticky;
    top: 39px;
    z-index: 29;
}

.tgs-filter-input {
    width: 100%;
    border: 1px solid #e5e7eb;
    border-radius: 8px;
    background: #f9fafb;
    padding: 7px 9px;
    font-size: 13px;
    font-weight: 500;
    color: #4b5563;
    outline: none;
    transition: border-color 0.2s ease, box-shadow 0.2s ease, background 0.2s ease;
}

.tgs-filter-input:focus {
    border-color: var(--pos-accent);
    box-shadow: 0 0 0 2px color-mix(in srgb, var(--pos-accent) 20%, transparent);
    background: #fff;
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
    color: #4b5563;
    padding: 4px;
    text-align: left;
    font-size: 13px;
    font-weight: 500;
    border-bottom: 1px solid rgba(15, 23, 42, 0.08);
}

.tgs-monitor-table td {
    padding: 4px;
    font-size: 13px;
    font-weight: 500;
    color: #4b5563;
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

.tgs-expiring-toolbar {
    display: flex;
    align-items: center;
    gap: 10px;
    flex-wrap: nowrap;
    margin-top: 14px;
}

.tgs-expiring-summary {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    flex: 0 0 auto;
    padding: 7px 12px;
    border: 1px solid #dbe4ee;
    border-radius: 999px;
    background: linear-gradient(180deg, #ffffff 0%, #f8fafc 100%);
    color: #475569;
    font-size: 12px;
    line-height: 1.2;
    box-shadow: 0 8px 20px rgba(15, 23, 42, 0.05);
    white-space: nowrap;
}

.tgs-expiring-meta-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: wrap;
    margin-bottom: 10px;
}

.tgs-expiring-meta-row #tgs-last-updated {
    margin: 0;
    flex: 0 0 auto;
    white-space: nowrap;
}

.tgs-expiring-meta-row #tgs-unified-meta {
    margin: 0;
    display: flex;
    justify-content: flex-end;
    gap: 6px;
    flex-wrap: wrap;
    flex: 1 1 auto;
}

.tgs-expiring-summary strong {
    color: #0f172a;
    font-weight: 700;
}

.tgs-expiring-toolbar-controls {
    display: inline-flex;
    align-items: center;
    justify-content: flex-end;
    gap: 8px;
    padding: 0;
    border: 0;
    border-radius: 0;
    background: transparent;
    box-shadow: none;
    flex-wrap: nowrap;
    flex: 0 0 auto;
}

.tgs-expiring-toolbar-label {
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 0.04em;
    text-transform: uppercase;
    color: #64748b;
    white-space: nowrap;
    line-height: 1;
}

.tgs-expiring-page-size {
    width: auto;
    min-width: 118px;
    height: 36px;
    border-radius: 12px;
    background: #f8fafc;
    border-color: #dbe4ee;
    padding-left: 10px;
    padding-right: 36px;
    font-size: 12px;
    line-height: 1;
}

.tgs-expiring-nav-btn {
    min-width: 74px;
    height: 36px;
    border-radius: 12px;
    border: 1px solid #dbe4ee;
    background: #fff;
    color: #334155;
    font-weight: 600;
    font-size: 12px;
    line-height: 1;
    transition: all 0.2s ease;
}

.tgs-expiring-nav-btn:hover:not(:disabled) {
    border-color: var(--pos-accent);
    color: var(--pos-accent);
    background: #f8fafc;
}

    .tgs-expiring-nav-btn:disabled {
        opacity: 0.45;
        cursor: not-allowed;
        box-shadow: none;
    }

    .tgs-strategic-groups {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
        margin-top: 12px;
    }

    .tgs-strategic-chip {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 7px 12px;
        border-radius: 999px;
        border: 1px solid #dbe4ee;
        background: #fff;
        color: #475569;
        font-size: 12px;
        font-weight: 600;
        line-height: 1;
        cursor: pointer;
        transition: all 0.2s ease;
        user-select: none;
    }

    .tgs-strategic-chip:hover {
        border-color: var(--pos-accent);
        color: var(--pos-accent);
        background: #f8fafc;
    }

    .tgs-strategic-chip.active {
        border-color: var(--pos-accent);
        background: color-mix(in srgb, var(--pos-accent) 10%, #ffffff);
        color: #0f172a;
    }

    .tgs-strategic-chip-count {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-width: 22px;
        height: 22px;
        padding: 0 6px;
        border-radius: 999px;
        background: #eef2f7;
        color: #64748b;
        font-size: 11px;
        font-weight: 700;
    }

    .tgs-strategic-chip.active .tgs-strategic-chip-count {
        background: #ffffff;
        color: var(--pos-accent);
    }

.tgs-section-tone-nontracking {
    background: linear-gradient(135deg, #f0fdf4 0%, #f8fafc 100%);
}

.tgs-section-tone-tracking {
    background: linear-gradient(135deg, #eff6ff 0%, #f8fafc 100%);
}

@media (max-width: 768px) {
    .tgs-section-card {
        border-radius: 14px;
    }

    .tgs-entry-grid {
        grid-template-columns: 1fr;
    }

    .tgs-expiring-toolbar {
        flex-wrap: wrap;
        align-items: stretch;
    }

    .tgs-expiring-meta-row {
        align-items: flex-start;
    }

    .tgs-expiring-meta-row #tgs-unified-meta {
        justify-content: flex-start;
        flex-basis: 100%;
    }

    .tgs-expiring-summary {
        white-space: normal;
    }

    .tgs-expiring-toolbar-controls {
        width: 100%;
        justify-content: flex-start;
        overflow-x: auto;
    }

    .tgs-expiring-page-size,
    .tgs-expiring-nav-btn {
        flex: 0 0 auto;
    }
}
</style>

<div class="mobile-menu-overlay" id="mobile-menu-overlay" onclick="closeMobileMenu()"></div>

<div class="tgs-date-monitor pos-page-shell p-3 sm:p-4 md:p-5 lg:p-6">
    <?php tgs_pos_render_page_topbar('Theo dõi sản phẩm'); ?>

    <div id="tgs-sections" class="space-y-4">
        <div class="pos-unified-block pos-page-card">
            <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                <label class="pos-filter-label">
                    <span class="pos-filter-label-text">Bộ lọc HSD</span>
                    <select id="tgs-hsd-filter" class="pos-filter-input">
                        <option value="all" selected>Tất cả</option>
                        <option value="has_hsd">Có HSD</option>
                    </select>
                </label>
                <button type="button" id="tgs-refresh-btn" class="pos-btn pos-btn-primary">
                    Làm mới ngay
                </button>
                <button type="button" id="tgs-reset-filters" class="pos-btn pos-btn-secondary">
                    Xóa bộ lọc cột
                </button>
            </div>
            <div id="tgs-strategic-groups" class="tgs-strategic-groups"></div>
        </div>

        <?php
        tgs_pos_render_filter_table_card([
            'card_class' => 'pos-unified-block bg-white rounded-xl shadow-sm border border-gray-200 p-4',
            'table_wrap_class' => 'tgs-table-wrap',
            'table_class' => 'tgs-filter-table tgs-monitor-table',
            'table_id' => 'tgs-expiring-table',
            'excel_tools' => true,
            'excel_filename' => 'thong-ke-san-pham-han-dung',
            'header_row_class' => '',
            'filter_row_class' => 'tgs-filter-row',
            'filter_input_class' => 'tgs-filter-input',
            'columns' => [
                ['label' => '#', 'key' => 'index', 'filter_id' => '', 'placeholder' => '', 'th_class' => 'tgs-col-index-th'],
                ['label' => 'SKU', 'key' => 'sku', 'filter_id' => 'tgs-filter-sku', 'placeholder' => 'Lọc SKU', 'th_class' => ''],
                ['label' => 'Sản phẩm', 'key' => 'product', 'filter_id' => 'tgs-filter-product', 'placeholder' => 'Lọc tên sản phẩm', 'th_class' => ''],
                ['label' => 'Giá', 'key' => 'price', 'filter_id' => 'tgs-filter-price', 'placeholder' => 'Lọc giá bán', 'th_class' => ''],
                ['label' => 'SL', 'key' => 'quantity', 'filter_id' => 'tgs-filter-quantity', 'placeholder' => 'Lọc số lượng', 'th_class' => ''],
                ['label' => 'Tồn max', 'key' => 'maxqty', 'filter_id' => 'tgs-filter-maxqty', 'placeholder' => 'Lọc tồn max', 'th_class' => ''],
                ['label' => 'HSD', 'key' => 'expiry', 'filter_id' => 'tgs-filter-expiry', 'placeholder' => 'Lọc HSD', 'th_class' => ''],
            ],
            'tbody_id' => 'tgs-unified-body',
            'render_empty_row' => false,
            'colgroup_html' => '<colgroup>'
                . '<col class="col-index">'
                . '<col class="col-sku">'
                . '<col class="col-product">'
                . '<col class="col-price">'
                . '<col class="col-qty">'
                . '<col class="col-maxqty">'
                . '<col class="col-expiry">'
                . '</colgroup>',
            'before_table_html' => '<div class="flex flex-col gap-1 mb-4 md:flex-row md:items-center md:justify-between">'
                . '<div>'
                . '<h2 class="pos-section-title mb-1">Thống kê sản phẩm theo hạn dùng</h2>'
                . '<div class="mb-4" id="tgs-unified-meta"></div>'
                . '</div>'
                . '</div>',
        ]);
        ?>
    </div>

    <div id="tgs-detail-modal" class="tgs-detail-modal" aria-hidden="true">
        <div class="tgs-detail-modal-backdrop" id="tgs-detail-modal-backdrop"></div>
        <div class="tgs-detail-modal-card">
            <div class="px-5 py-4 border-b border-slate-200 flex items-start justify-between gap-3">
                <div>
                    <p id="tgs-detail-modal-type"
                        class="text-xs font-semibold uppercase tracking-[0.16em] text-slate-500 mb-1"></p>
                    <h3 id="tgs-detail-modal-title" class="text-lg font-bold text-slate-900 mb-0"></h3>
                </div>
                <button type="button" id="tgs-detail-modal-close"
                    class="rounded-lg px-3 py-2 text-sm border border-slate-200 hover:bg-slate-50">Đóng</button>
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
        return '<span class="tgs-meta-chip"><strong>' + escapeHtml(label) + ':</strong> ' + escapeHtml(value) +
            '</span>';
    }

    function normalizeSearchText(value) {
        return String(value || '').toLowerCase().trim();
    }

    function getFilterState() {
        return {
            product: $('#tgs-filter-product').val() || '',
            sku: $('#tgs-filter-sku').val() || '',
            price: $('#tgs-filter-price').val() || '',
            quantity: $('#tgs-filter-quantity').val() || '',
            maxqty: $('#tgs-filter-maxqty').val() || '',
            expiry: $('#tgs-filter-expiry').val() || '',
            strategicGroups: selectedStrategicGroups.slice()
        };
    }

    function setFilterState(state) {
        $('#tgs-filter-product').val(state.product || '');
        $('#tgs-filter-sku').val(state.sku || '');
        $('#tgs-filter-price').val(state.price || '');
        $('#tgs-filter-quantity').val(state.quantity || '');
        $('#tgs-filter-maxqty').val(state.maxqty || '');
        $('#tgs-filter-expiry').val(state.expiry || '');
    }

    function resetFilterState() {
        selectedStrategicGroups = [];
        renderStrategicGroupFilters(unifiedProducts);
        setFilterState({
            product: '',
            sku: '',
            price: '',
            quantity: '',
            maxqty: '',
            expiry: ''
        });
        renderVisibleProducts();
    }

    function renderProductCell(product) {
        return '<div class="tgs-product-cell flex items-start gap-2">' +
            '<div class="min-w-0">' +
            '<p class="text-xs font-semibold text-slate-900 mb-0">' + escapeHtml(product.product_name) +
            '</p>' +
            '</div>' +
            '</div>';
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
        var badgeClass = isTracking ?
            'bg-blue-50 text-blue-700 border border-blue-200' :
            'bg-emerald-50 text-emerald-700 border border-emerald-200';
        return '<span class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-semibold ' +
            badgeClass + '">' +
            (isTracking ? 'Có' : 'Không') +
            '</span>';
    }

    function getProductAggregateQty(product) {
        return Number(product.total_qty || 0);
    }

    function renderLotHsdSummaryCell(product, index) {
        var aggregateQty = getProductAggregateQty(product);
        return '<div class="flex items-center gap-2">' +
            '<div>' +
            '<p class="text-xs font-semibold text-slate-900 mb-0">' + formatNumber(aggregateQty) + '</p>' +
            '</div>' +
            '<button type="button" class="tgs-detail-trigger tgs-open-detail" data-index="' + index +
            '" title="Xem chi tiết hạn dùng">' +
            '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor">' +
            '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35m1.85-5.15a7 7 0 11-14 0 7 7 0 0114 0z" />' +
            '</svg>' +
            '</button>' +
            '</div>';
    }

    function renderUnifiedRows(items) {
        if (!items.length) {
            return '<tr><td colspan="7" class="text-center text-slate-400 py-6">Không có sản phẩm phù hợp bộ lọc đang chọn.</td></tr>';
        }

        return items.map(function(item, position) {
            var product = item.product;
            var index = item.index;
            return '<tr>' +
                '<td><span class="text-xs font-medium text-slate-500">' + (position + 1) +
                '</span></td>' +
                '<td><span class="text-xs font-medium text-slate-700">' + escapeHtml(product.sku ||
                '—') + '</span></td>' +
                '<td>' + renderProductCell(product) + '</td>' +
                '<td><p class="text-xs font-semibold text-slate-900 mb-0">' + formatPrice(product
                    .sale_price) + '</p></td>' +
                '<td>' + renderLotHsdSummaryCell(product, index) + '</td>' +
                '<td><p class="text-xs font-semibold text-slate-900 mb-0">' + formatNumber(product
                    .max_qty) + '</p></td>' +
                '<td>' + renderAlertCell(product) + '</td>' +
                '</tr>';
        }).join('');
    }

    function renderUnifiedMeta(target, summary, products) {
        var totalQty = products.reduce(function(sum, item) {
            return sum + getProductAggregateQty(item);
        }, 0);
        target.html(
            renderMetaChip('Tổng SKU', formatNumber(summary.total_products || 0)) +
            renderMetaChip('Có theo dõi', formatNumber(summary.tracking_products || 0)) +
            renderMetaChip('Không theo dõi', formatNumber(summary.non_tracking_products || 0)) +
            renderMetaChip('Tổng hàng', formatNumber(totalQty))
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

            bucket[key].quantity += Number(entry.quantity || 0);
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
            '<strong>' + formatNumber(totalQty) + ' sản phẩm</strong>' +
            ' trên <strong>' + formatNumber(rows.length) + ' mốc HSD</strong>'
        );

        if (!rows.length) {
            $('#tgs-detail-modal-list').html(
                '<p class="text-sm text-slate-400 mb-0">Không có dữ liệu chi tiết.</p>');
        } else {
            var html = rows.map(function(row) {
                var badge = getDaysMeta(row.days_remaining);
                var expDateLabel = row.exp_date_formatted || 'Không HSD';
                return '<div class="rounded-xl border border-slate-200 p-3">' +
                    '<div class="flex items-start justify-between gap-3">' +
                    '<div>' +
                    '<p class="text-sm font-semibold text-slate-900 mb-1">Hạn dùng: ' + escapeHtml(
                        expDateLabel) + '</p>' +
                    '<p class="text-sm text-slate-600 mb-0">Số lượng: <strong class="text-slate-900">' +
                    formatNumber(row.quantity) + '</strong></p>' +
                    '</div>' +
                    '<span class="tgs-days-badge ' + badge.className + '">' + escapeHtml(badge.text) +
                    '</span>' +
                    '</div>' +
                    '</div>';
            }).join('');

            $('#tgs-detail-modal-list').html(html);
        }

        $('#tgs-detail-modal').addClass('active').attr('aria-hidden', 'false');
    }

    function closeDetailModal() {
        $('#tgs-detail-modal').removeClass('active').attr('aria-hidden', 'true');
    }

    var unifiedProducts = [];
    var filteredProducts = [];
    var currentPage = 1;
    var pageSize = 100;
    var filterRenderTimer = null;
    var selectedStrategicGroups = [];

    function ensureToolbarUi() {
        if ($('#tgs-pagination-summary').length) {
            return;
        }

        var meta = $('#tgs-unified-meta');
        if (!meta.length) {
            return;
        }

        if (!$('#tgs-last-updated').length) {
            meta.before('<p id="tgs-last-updated" class="text-xs text-slate-500 mb-2"></p>');
        }

        meta.after(
            '<div id="tgs-expiring-toolbar" class="mt-3 flex flex-col gap-2 md:flex-row md:items-center md:justify-between">' +
            '<div id="tgs-pagination-summary" class="text-sm text-slate-500"></div>' +
            '<div class="flex items-center gap-2">' +
            '<label for="tgs-page-size" class="text-sm text-slate-500">Hiá»ƒn thá»‹</label>' +
            '<select id="tgs-page-size" class="pos-filter-input !w-auto !min-w-[110px]">' +
            '<option value="100" selected>100 dÃ²ng</option>' +
            '<option value="250">250 dÃ²ng</option>' +
            '<option value="500">500 dÃ²ng</option>' +
            '<option value="all">Táº¥t cáº£</option>' +
            '</select>' +
            '<button type="button" id="tgs-page-prev" class="pos-btn pos-btn-secondary" disabled>TrÆ°á»›c</button>' +
            '<button type="button" id="tgs-page-next" class="pos-btn pos-btn-secondary" disabled>Sau</button>' +
            '</div>' +
            '</div>'
        );
    }

    function buildProductSearchIndex(product, index) {
        var aggregateQty = getProductAggregateQty(product);
        product.__rowIndex = index;
        product.__search = {
            product: normalizeSearchText(product.product_name || ''),
            sku: normalizeSearchText(product.sku || ''),
            price: normalizeSearchText(formatPrice(product.sale_price)),
            quantity: normalizeSearchText(formatNumber(aggregateQty)),
            maxqty: normalizeSearchText(formatNumber(product.max_qty)),
            expiry: normalizeSearchText([
                product.earliest_exp_date_formatted || '',
                product.min_days_remaining === null || product.min_days_remaining === undefined ?
                '' : ('CÃ²n ' + product.min_days_remaining + ' ngÃ y')
            ].join(' '))
        };

        return product;
    }

    function getStrategicGroupOptions(products) {
        var counts = {};
        var orders = {};

        products.forEach(function(product) {
            (product.strategic_groups || []).forEach(function(groupName) {
                if (!groupName) {
                    return;
                }
                counts[groupName] = (counts[groupName] || 0) + 1;
                if (orders[groupName] === undefined) {
                    orders[groupName] = Number(product && product.strategic_sort_order);
                } else {
                    orders[groupName] = Math.min(orders[groupName], Number(product && product.strategic_sort_order));
                }
            });
        });

        return Object.keys(counts).sort(function(left, right) {
            var leftOrder = Number.isFinite(orders[left]) ? orders[left] : Number.MAX_SAFE_INTEGER;
            var rightOrder = Number.isFinite(orders[right]) ? orders[right] : Number.MAX_SAFE_INTEGER;
            if (leftOrder !== rightOrder) {
                return leftOrder - rightOrder;
            }
            return left.localeCompare(right, 'vi');
        }).map(function(groupName) {
            return {
                name: groupName,
                count: counts[groupName],
                order: Number.isFinite(orders[groupName]) ? orders[groupName] : Number.MAX_SAFE_INTEGER
            };
        });
    }

    function renderStrategicGroupFilters(products) {
        var container = $('#tgs-strategic-groups');
        if (!container.length) {
            return;
        }

        var options = getStrategicGroupOptions(products);
        selectedStrategicGroups = selectedStrategicGroups.filter(function(groupName) {
            return options.some(function(option) {
                return option.name === groupName;
            });
        });

        if (!options.length) {
            container.html('');
            return;
        }

        var html = options.map(function(option) {
            var activeClass = selectedStrategicGroups.indexOf(option.name) !== -1 ? ' active' : '';
            return '<button type="button" class="tgs-strategic-chip' + activeClass + '" data-group-name="' + escapeHtml(option.name) + '">'
                + '<span>' + escapeHtml(option.name) + '</span>'
                + '<span class="tgs-strategic-chip-count">' + formatNumber(option.count) + '</span>'
                + '</button>';
        }).join('');

        container.html(html);
    }

    function compareProductsForDisplay(left, right) {
        var leftStrategic = left && left.is_strategic_group ? 0 : 1;
        var rightStrategic = right && right.is_strategic_group ? 0 : 1;
        if (leftStrategic !== rightStrategic) {
            return leftStrategic - rightStrategic;
        }

        var leftOrder = Number(left && left.strategic_sort_order);
        var rightOrder = Number(right && right.strategic_sort_order);
        if (!Number.isFinite(leftOrder)) {
            leftOrder = Number.MAX_SAFE_INTEGER;
        }
        if (!Number.isFinite(rightOrder)) {
            rightOrder = Number.MAX_SAFE_INTEGER;
        }
        if (leftOrder !== rightOrder) {
            return leftOrder - rightOrder;
        }

        return String(left && left.product_name || '').localeCompare(String(right && right.product_name || ''), 'vi');
    }

    function getNormalizedFilters() {
        var filters = getFilterState();

        return {
            product: normalizeSearchText(filters.product),
            sku: normalizeSearchText(filters.sku),
            price: normalizeSearchText(filters.price),
            quantity: normalizeSearchText(filters.quantity),
            maxqty: normalizeSearchText(filters.maxqty),
            expiry: normalizeSearchText(filters.expiry),
            strategicGroups: Array.isArray(filters.strategicGroups) ? filters.strategicGroups.slice() : []
        };
    }

    function getVisibleProducts() {
        var filters = getFilterState();

        return unifiedProducts.filter(function(product) {
            var aggregateQty = getProductAggregateQty(product);
            var searchProduct = normalizeSearchText(product.product_name || '');
            var searchSku = normalizeSearchText(product.sku || '');
            var searchPrice = normalizeSearchText(formatPrice(product.sale_price));
            var searchQuantity = normalizeSearchText(formatNumber(aggregateQty));
            var searchMaxQty = normalizeSearchText(formatNumber(product.max_qty));
            var searchExpiry = normalizeSearchText([
                product.earliest_exp_date_formatted || '',
                product.min_days_remaining === null || product.min_days_remaining ===
                undefined ? '' : ('Còn ' + product.min_days_remaining + ' ngày')
            ].join(' '));

            if (filters.product && searchProduct.indexOf(normalizeSearchText(filters.product)) === -1) {
                return false;
            }
            if (filters.sku && searchSku.indexOf(normalizeSearchText(filters.sku)) === -1) {
                return false;
            }
            if (filters.price && searchPrice.indexOf(normalizeSearchText(filters.price)) === -1) {
                return false;
            }
            if (filters.quantity && searchQuantity.indexOf(normalizeSearchText(filters.quantity)) === -
                1) {
                return false;
            }
            if (filters.maxqty && searchMaxQty.indexOf(normalizeSearchText(filters.maxqty)) === -1) {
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
            tracking_products: visibleProducts.filter(function(item) {
                return !!item.is_tracking;
            }).length,
            non_tracking_products: visibleProducts.filter(function(item) {
                return !item.is_tracking;
            }).length
        }, visibleProducts);
    }

    function ensureToolbarUi() {
        if ($('#tgs-pagination-summary').length) {
            return;
        }

        var meta = $('#tgs-unified-meta');
        if (!meta.length) {
            return;
        }

        if (!$('#tgs-last-updated').length) {
            meta.before('<p id="tgs-last-updated" class="text-xs text-slate-500"></p>');
        }

        var lastUpdated = $('#tgs-last-updated');
        if (!meta.parent().hasClass('tgs-expiring-meta-row')) {
            meta.add(lastUpdated).wrapAll('<div class="tgs-expiring-meta-row"></div>');
        }

        meta.parent().after(
            '<div id="tgs-expiring-toolbar" class="tgs-expiring-toolbar">' +
            '<div id="tgs-pagination-summary" class="tgs-expiring-summary"></div>' +
            '<div class="tgs-expiring-toolbar-controls">' +
            '<label for="tgs-page-size" class="tgs-expiring-toolbar-label">Hiển thị</label>' +
            '<select id="tgs-page-size" class="pos-filter-input tgs-expiring-page-size">' +
            '<option value="100" selected>100 dòng</option>' +
            '<option value="250">250 dòng</option>' +
            '<option value="500">500 dòng</option>' +
            '<option value="all">Tất cả</option>' +
            '</select>' +
            '<button type="button" id="tgs-page-prev" class="tgs-expiring-nav-btn" disabled>Trước</button>' +
            '<button type="button" id="tgs-page-next" class="tgs-expiring-nav-btn" disabled>Sau</button>' +
            '</div>' +
            '</div>'
        );
    }

    function buildProductSearchIndex(product, index) {
        var aggregateQty = getProductAggregateQty(product);
        product.__rowIndex = index;
        product.__search = {
            product: normalizeSearchText(product.product_name || ''),
            sku: normalizeSearchText(product.sku || ''),
            price: normalizeSearchText(formatPrice(product.sale_price)),
            quantity: normalizeSearchText(formatNumber(aggregateQty)),
            maxqty: normalizeSearchText(formatNumber(product.max_qty)),
            expiry: normalizeSearchText([
                product.earliest_exp_date_formatted || '',
                product.min_days_remaining === null || product.min_days_remaining === undefined ?
                '' : ('Còn ' + product.min_days_remaining + ' ngày')
            ].join(' '))
        };

        return product;
    }

    function getNormalizedFilters() {
        var filters = getFilterState();

        return {
            product: normalizeSearchText(filters.product),
            sku: normalizeSearchText(filters.sku),
            price: normalizeSearchText(filters.price),
            quantity: normalizeSearchText(filters.quantity),
            maxqty: normalizeSearchText(filters.maxqty),
            expiry: normalizeSearchText(filters.expiry),
            strategicGroups: Array.isArray(filters.strategicGroups) ? filters.strategicGroups.slice() : []
        };
    }

    function getVisibleProducts() {
        var filters = getNormalizedFilters();
        var selectedGroups = Array.isArray(filters.strategicGroups) ? filters.strategicGroups : [];

        return unifiedProducts.filter(function(product) {
            var search = product.__search || {};
            var strategicGroups = Array.isArray(product.strategic_groups) ? product.strategic_groups : [];

            if (filters.product && search.product.indexOf(filters.product) === -1) {
                return false;
            }
            if (filters.sku && search.sku.indexOf(filters.sku) === -1) {
                return false;
            }
            if (filters.price && search.price.indexOf(filters.price) === -1) {
                return false;
            }
            if (filters.quantity && search.quantity.indexOf(filters.quantity) === -1) {
                return false;
            }
            if (filters.maxqty && search.maxqty.indexOf(filters.maxqty) === -1) {
                return false;
            }
            if (filters.expiry && search.expiry.indexOf(filters.expiry) === -1) {
                return false;
            }
            if (selectedGroups.length) {
                var matchedStrategicGroup = strategicGroups.some(function(groupName) {
                    return selectedGroups.indexOf(groupName) !== -1;
                });
                if (!matchedStrategicGroup) {
                    return false;
                }
            }

            return true;
        });
    }

    function getCurrentPageSize(totalItems) {
        if (pageSize === 'all') {
            return Math.max(totalItems, 1);
        }

        var parsedSize = Number(pageSize || 100);
        return parsedSize > 0 ? parsedSize : 100;
    }

    function updatePaginationUi(totalItems) {
        ensureToolbarUi();

        var effectivePageSize = getCurrentPageSize(totalItems);
        var totalPages = totalItems ? Math.ceil(totalItems / effectivePageSize) : 1;

        if (currentPage > totalPages) {
            currentPage = totalPages;
        }
        if (currentPage < 1) {
            currentPage = 1;
        }

        var start = totalItems ? ((currentPage - 1) * effectivePageSize) + 1 : 0;
        var end = totalItems ? Math.min(start + effectivePageSize - 1, totalItems) : 0;

        $('#tgs-pagination-summary').html(
            totalItems ?
            ('<strong>' + formatNumber(start) + ' - ' + formatNumber(end) +
                '</strong><span>/</span><span>' + formatNumber(totalItems) + ' sản phẩm</span>') :
            '<strong>0</strong><span>/</span><span>Không có sản phẩm phù hợp</span>'
        );
        $('#tgs-page-prev').prop('disabled', currentPage <= 1);
        $('#tgs-page-next').prop('disabled', currentPage >= totalPages || totalItems === 0);
    }

    function renderVisibleProducts(resetPage) {
        if (resetPage !== false) {
            currentPage = 1;
        }

        filteredProducts = getVisibleProducts();

        var effectivePageSize = getCurrentPageSize(filteredProducts.length);
        var startIndex = (currentPage - 1) * effectivePageSize;
        var pageProducts = filteredProducts.slice(startIndex, startIndex + effectivePageSize);
        var rowItems = pageProducts.map(function(product) {
            return {
                product: product,
                index: product.__rowIndex
            };
        });

        $('#tgs-unified-body').html(renderUnifiedRows(rowItems));
        renderUnifiedMeta($('#tgs-unified-meta'), {
            total_products: filteredProducts.length,
            tracking_products: filteredProducts.filter(function(item) {
                return !!item.is_tracking;
            }).length,
            non_tracking_products: filteredProducts.filter(function(item) {
                return !item.is_tracking;
            }).length
        }, filteredProducts);
        updatePaginationUi(filteredProducts.length);
    }

    function scheduleRender(resetPage) {
        if (filterRenderTimer) {
            clearTimeout(filterRenderTimer);
        }

        filterRenderTimer = setTimeout(function() {
            renderVisibleProducts(resetPage);
        }, 120);
    }

    function setLastUpdated() {
        var now = new Date();
        $('#tgs-last-updated').text('Cập nhật lúc ' + now.toLocaleTimeString('vi-VN', {
            hour: '2-digit',
            minute: '2-digit'
        }) + ' - ' + now.toLocaleDateString('vi-VN'));
    }

    function showTableMessage(message, tone) {
        var color = tone === 'error' ? 'text-red-600' : 'text-slate-400';
        $('#tgs-unified-body').html('<tr><td colspan="7" class="text-center ' + color + ' py-6">' + message +
            '</td></tr>');
        ensureToolbarUi();
        $('#tgs-pagination-summary').text('');
        $('#tgs-page-prev, #tgs-page-next').prop('disabled', true);
    }

    function loadDateMonitor() {
        var days = 0;
        var hsdFilter = $('#tgs-hsd-filter').val();

        unifiedProducts = [];
        filteredProducts = [];
        currentPage = 1;
        showTableMessage('Đang tổng hợp dữ liệu sản phẩm...');

        $.ajax({
            url: ajaxUrl,
            type: 'POST',
            data: {
                action: 'tgs_pos_get_expiring_products',
                days: days,
                hsd_filter: hsdFilter,
                nonce: nonce
            },
            success: function(response) {
                if (!response.success || !response.data || !response.data.summary) {
                    showTableMessage('Không có sản phẩm phù hợp bộ lọc đang chọn.');
                    renderUnifiedMeta($('#tgs-unified-meta'), {}, []);
                    return;
                }

                var products = Array.isArray(response.data.products) ? response.data.products : [];

                ensureToolbarUi();
                unifiedProducts = products.sort(function(left, right) {
                    return compareProductsForDisplay(left, right);
                }).map(function(product, index) {
                    return buildProductSearchIndex(product, index);
                });

                renderStrategicGroupFilters(unifiedProducts);
                setLastUpdated();
                renderVisibleProducts(true);
            },
            error: function() {
                showTableMessage(
                    'Lỗi khi tải dữ liệu sản phẩm. Kiểm tra lại kết nối hoặc thử làm mới sau.',
                    'error');
                renderUnifiedMeta($('#tgs-unified-meta'), {}, []);
            }
        });
    }

    loadDateMonitor();

    $('#tgs-hsd-filter').on('change', loadDateMonitor);
    $('#tgs-refresh-btn').on('click', loadDateMonitor);
    $('#tgs-reset-filters').on('click', resetFilterState);
    $('#tgs-filter-product, #tgs-filter-sku, #tgs-filter-price, #tgs-filter-quantity, #tgs-filter-maxqty, #tgs-filter-expiry')
        .on('input', function() {
            scheduleRender(true);
        });

    $(document).on('change', '#tgs-page-size', function() {
        pageSize = $(this).val() || '100';
        renderVisibleProducts(true);
    });

    $(document).on('click', '.tgs-strategic-chip', function() {
        var groupName = String($(this).data('groupName') || '');
        if (!groupName) {
            return;
        }

        var index = selectedStrategicGroups.indexOf(groupName);
        if (index === -1) {
            selectedStrategicGroups.push(groupName);
        } else {
            selectedStrategicGroups.splice(index, 1);
        }

        renderStrategicGroupFilters(unifiedProducts);
        renderVisibleProducts(true);
    });

    $(document).on('click', '#tgs-page-prev', function() {
        if (currentPage > 1) {
            currentPage -= 1;
            renderVisibleProducts(false);
        }
    });

    $(document).on('click', '#tgs-page-next', function() {
        var effectivePageSize = getCurrentPageSize(filteredProducts.length);
        var totalPages = filteredProducts.length ? Math.ceil(filteredProducts.length /
            effectivePageSize) : 1;
        if (currentPage < totalPages) {
            currentPage += 1;
            renderVisibleProducts(false);
        }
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
