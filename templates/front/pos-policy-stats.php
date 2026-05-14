<?php
/**
 * POS Policy Stats Page
 * Thống kê chính sách bán hàng cho shop hiện tại.
 */
if (!defined('ABSPATH')) {
    exit;
}

include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-sidebar.php';
include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-layout-common.php';

tgs_pos_layout_header('POS Policy Stats', 'policy_stats');
$nonce = wp_create_nonce('tmd_pos_nonce');
$today = wp_date('Y-m-d');
$default_start = wp_date('Y-m-d', strtotime('-29 days'));
?>

<style>
.ps-card-title { font-size: 12px; line-height: 1.2; color: #64748b; font-weight: 500; }
.ps-card-value { font-size: 28px; line-height: 1.1; font-weight: 700; letter-spacing: -0.02em; }
.ps-meta-chip { font-size: 11px; line-height: 1.2; }
.ps-panel-title { font-size: 15px; line-height: 1.25; font-weight: 700; color: #0f172a; }
.ps-panel-subtitle { font-size: 12px; line-height: 1.4; color: #64748b; }
</style>

<div class="flex-1 overflow-y-auto bg-slate-50 p-4 md:p-6">
    <div class="flex flex-col gap-4 mb-5">
        <div class="flex items-start justify-between gap-3 flex-wrap">
            <div>
                <h1 class="text-xl md:text-2xl font-bold pos-accent mb-1">Thống kê chính sách bán hàng</h1>
                <p class="text-sm text-slate-500">Dữ liệu chỉ tính cho shop hiện tại và theo khoảng ngày đang chọn.</p>
            </div>
            <div class="flex items-center gap-2">
                <a href="<?php echo esc_url(home_url('pos-selling-policies')); ?>" class="h-10 inline-flex items-center px-4 rounded-lg border border-slate-200 bg-white text-sm font-medium text-slate-700 hover:bg-slate-100">Danh sách chính sách</a>
                <a href="<?php echo esc_url(home_url('pos')); ?>" class="h-10 inline-flex items-center px-4 rounded-lg border border-slate-200 bg-white text-sm font-medium text-slate-700 hover:bg-slate-100">← Quay về POS</a>
            </div>
        </div>

        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
            <div class="grid grid-cols-1 xl:grid-cols-[1.4fr_1fr_1fr_auto] gap-3 items-end">
                <div>
                    <label class="block text-xs font-medium text-slate-500 mb-1">Tìm kiếm</label>
                    <input id="policy-search" type="text" class="w-full h-11 rounded-lg border border-slate-200 bg-slate-50 px-4 text-sm text-slate-700 focus:outline-none focus:ring-2 focus:ring-cyan-200" placeholder="Tên chính sách, tên quà, tên sản phẩm, SKU...">
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-500 mb-1">Loại chính sách</label>
                    <select id="policy-type-filter" class="w-full h-11 rounded-lg border border-slate-200 bg-slate-50 px-3 text-sm text-slate-700 focus:outline-none focus:ring-2 focus:ring-cyan-200">
                        <option value="">Tất cả loại</option>
                        <option value="1">Fixed price</option>
                        <option value="2">Mua tặng</option>
                        <option value="3">Combo</option>
                        <option value="5">Giảm %</option>
                        <option value="6">Quà tặng</option>
                        <option value="8">Flash sale</option>
                        <option value="11">Sinh nhật</option>
                        <option value="13">Pool combo</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-500 mb-1">Trạng thái</label>
                    <select id="policy-status-filter" class="w-full h-11 rounded-lg border border-slate-200 bg-slate-50 px-3 text-sm text-slate-700 focus:outline-none focus:ring-2 focus:ring-cyan-200">
                        <option value="">Tất cả trạng thái</option>
                        <option value="1">Đang hoạt động</option>
                        <option value="0">Tạm dừng</option>
                    </select>
                </div>
                <button id="policy-refresh" type="button" class="h-11 px-4 rounded-lg bg-cyan-600 text-white text-sm font-semibold hover:bg-cyan-700">Tải dữ liệu</button>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-3 mt-4">
                <div class="rounded-xl border border-slate-200 bg-slate-50 p-3">
                    <div class="text-xs text-slate-500 mb-1">Từ ngày</div>
                    <input id="policy-start-date" type="date" value="<?php echo esc_attr($default_start); ?>" class="w-full h-10 rounded-lg border border-slate-200 bg-white px-3 text-sm">
                </div>
                <div class="rounded-xl border border-slate-200 bg-slate-50 p-3">
                    <div class="text-xs text-slate-500 mb-1">Đến ngày</div>
                    <input id="policy-end-date" type="date" value="<?php echo esc_attr($today); ?>" class="w-full h-10 rounded-lg border border-slate-200 bg-white px-3 text-sm">
                </div>
                <div class="rounded-xl border border-slate-200 bg-slate-50 p-3">
                    <div class="text-xs text-slate-500 mb-1">Shop hiện tại</div>
                    <div id="policy-current-blog" class="text-sm font-semibold text-slate-700 truncate"><?php echo esc_html(get_bloginfo('name')); ?></div>
                </div>
                <div class="rounded-xl border border-slate-200 bg-slate-50 p-3 flex items-end">
                    <div class="w-full text-xs text-slate-500">
                        <div class="mb-1">Khoảng dữ liệu</div>
                        <div id="policy-range-label" class="text-sm font-semibold text-slate-700">Từ <?php echo esc_html(date_i18n('d/m/Y', strtotime($default_start))); ?> đến <?php echo esc_html(date_i18n('d/m/Y', strtotime($today))); ?></div>
                    </div>
                </div>
            </div>
        </div>

        <div id="policy-summary-grid" class="grid grid-cols-2 xl:grid-cols-5 gap-3">
            <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                <div class="ps-card-title mb-1">Chính sách hiển thị</div>
                <div id="summary-policies" class="ps-card-value text-cyan-700">0</div>
            </div>
            <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                <div class="ps-card-title mb-1">Đơn áp dụng</div>
                <div id="summary-orders" class="ps-card-value text-slate-800">0</div>
            </div>
            <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                <div class="ps-card-title mb-1">Tổng giảm giá</div>
                <div id="summary-discount" class="ps-card-value text-rose-600">0đ</div>
            </div>
            <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                <div class="ps-card-title mb-1">Tổng quà</div>
                <div id="summary-gifts" class="ps-card-value text-amber-600">0</div>
            </div>
            <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                <div class="ps-card-title mb-1">Doanh thu</div>
                <div id="summary-revenue" class="ps-card-value text-emerald-600">0đ</div>
            </div>
        </div>
    </div>

    <div id="policy-loading" class="hidden rounded-2xl border border-slate-200 bg-white p-4 mb-4 text-sm text-slate-500 shadow-sm">Đang tải dữ liệu thống kê...</div>
    <div id="policy-empty" class="hidden rounded-2xl border border-dashed border-slate-300 bg-white p-8 text-center text-sm text-slate-400">Không có chính sách nào phù hợp trong khoảng thời gian này.</div>

    <div class="grid grid-cols-1 xl:grid-cols-[1.15fr_1fr] gap-4">
        <div class="rounded-2xl border border-slate-200 bg-white shadow-sm overflow-hidden">
            <div class="flex items-center justify-between px-4 py-3 border-b border-slate-200 bg-slate-50">
                <div>
                    <h2 class="text-sm font-semibold text-slate-700">Danh sách chính sách</h2>
                    <p class="text-xs text-slate-500">Bấm vào một chính sách để xem KPI chi tiết.</p>
                </div>
                <div id="policy-list-count" class="text-xs font-medium text-slate-500">0 chính sách</div>
            </div>
            <div id="policy-list" class="divide-y divide-slate-100 max-h-[70vh] overflow-y-auto"></div>
        </div>

        <div class="rounded-2xl border border-slate-200 bg-white shadow-sm overflow-hidden">
            <div class="px-4 py-3 border-b border-slate-200 bg-slate-50">
                <h2 class="text-sm font-semibold text-slate-700">Chi tiết chính sách</h2>
                <p id="policy-detail-subtitle" class="text-xs text-slate-500">Chưa chọn chính sách.</p>
            </div>
            <div id="policy-detail" class="p-4"></div>
        </div>
    </div>
</div>

<script>
(function () {
    var ajaxUrl = '<?php echo esc_js(admin_url('admin-ajax.php')); ?>';
    var nonce = '<?php echo esc_js($nonce); ?>';
    var state = {
        allPolicies: [],
        filteredPolicies: [],
        selectedId: 0,
        loading: false,
        summary: {
            total_policies: 0,
            total_orders: 0,
            total_discount: 0,
            total_gifts: 0,
            total_gift_value: 0,
            total_revenue: 0,
        },
    };

    var el = {};

    function esc(text) {
        return String(text == null ? '' : text)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function fmtMoney(value) {
        var number = Number(value || 0);
        return number.toLocaleString('vi-VN') + 'đ';
    }

    function fmtNumber(value) {
        return Number(value || 0).toLocaleString('vi-VN');
    }

    function isGiftType(type) {
        return [2, 6].indexOf(Number(type || 0)) !== -1;
    }

    function getTypeLabel(type) {
        var map = {
            1: 'Fixed price',
            2: 'Mua tặng',
            3: 'Combo',
            5: 'Giảm %',
            6: 'Quà tặng',
            8: 'Flash sale',
            11: 'Sinh nhật',
            13: 'Pool combo'
        };
        return map[Number(type || 0)] || ('Loại ' + type);
    }

    function getStatusLabel(status) {
        return Number(status || 0) === 1 ? 'Đang hoạt động' : 'Tạm dừng';
    }

    function updateRangeLabel() {
        var start = el.startDate.value;
        var end = el.endDate.value;
        if (!start || !end) {
            el.rangeLabel.textContent = 'Chưa chọn khoảng ngày';
            return;
        }

        var startDisplay = start.split('-').reverse().join('/');
        var endDisplay = end.split('-').reverse().join('/');
        el.rangeLabel.textContent = 'Từ ' + startDisplay + ' đến ' + endDisplay;
    }

    function setLoading(loading) {
        state.loading = loading;
        el.loading.classList.toggle('hidden', !loading);
        if (loading) {
            el.empty.classList.add('hidden');
        }
    }

    function updateSummary(policies) {
        var summary = {
            total_policies: policies.length,
            total_orders: 0,
            total_discount: 0,
            total_gifts: 0,
            total_gift_value: 0,
            total_revenue: 0,
        };

        policies.forEach(function (policy) {
            summary.total_orders += Number(policy.order_count || 0);
            summary.total_discount += Number(policy.total_discount || 0);
            summary.total_gifts += Number(policy.total_gifts || 0);
            summary.total_gift_value += Number(policy.total_gift_value || 0);
            summary.total_revenue += Number(policy.total_revenue || 0);
        });

        el.summaryPolicies.textContent = fmtNumber(summary.total_policies);
        el.summaryOrders.textContent = fmtNumber(summary.total_orders);
        el.summaryDiscount.textContent = fmtMoney(summary.total_discount);
        el.summaryGifts.textContent = fmtNumber(summary.total_gifts);
        el.summaryRevenue.textContent = fmtMoney(summary.total_revenue);

        state.summary = summary;
    }

    function filterPolicies() {
        var search = String(el.search.value || '').toLowerCase().trim();
        var type = String(el.typeFilter.value || '').trim();
        var status = String(el.statusFilter.value || '').trim();

        state.filteredPolicies = state.allPolicies.filter(function (policy) {
            if (type !== '' && String(policy.type) !== type) {
                return false;
            }
            if (status !== '' && String(policy.status) !== status) {
                return false;
            }
            if (search !== '') {
                var haystack = String(policy.search_text || [policy.code, policy.title, policy.type_label, policy.gift_summary].join(' ')).toLowerCase();
                if (haystack.indexOf(search) === -1) {
                    return false;
                }
            }
            return true;
        });

        if (state.filteredPolicies.length > 0 && !state.filteredPolicies.some(function (policy) { return Number(policy.id) === Number(state.selectedId); })) {
            state.selectedId = Number(state.filteredPolicies[0].id);
        }

        renderList();
        renderDetail();
        updateSummary(state.filteredPolicies);
    }

    function renderList() {
        el.list.innerHTML = '';
        el.listCount.textContent = state.filteredPolicies.length + ' chính sách';

        if (state.filteredPolicies.length === 0) {
            el.empty.classList.remove('hidden');
            return;
        }

        el.empty.classList.add('hidden');

        el.list.innerHTML = state.filteredPolicies.map(function (policy) {
            var active = Number(policy.id) === Number(state.selectedId);
            var focusLabel = isGiftType(policy.type) ? 'Quà tặng' : 'Chiết khấu';
            var focusValue = isGiftType(policy.type) ? fmtNumber(policy.total_gifts || 0) : fmtMoney(policy.total_discount || 0);

            return '<button type="button" class="policy-row w-full text-left px-4 py-4 transition-colors ' +
                (active ? 'bg-cyan-50/80' : 'hover:bg-slate-50') + '" data-id="' + esc(policy.id) + '">' +
                '<div class="flex items-start justify-between gap-3">' +
                    '<div class="min-w-0 flex-1">' +
                        '<div class="flex items-center gap-2 flex-wrap mb-1">' +
                            '<span class="inline-flex items-center px-2 py-0.5 rounded-full ps-meta-chip font-semibold ' + (isGiftType(policy.type) ? 'bg-amber-100 text-amber-700' : 'bg-cyan-100 text-cyan-700') + '">' + esc(policy.type_label || getTypeLabel(policy.type)) + '</span>' +
                            '<span class="inline-flex items-center px-2 py-0.5 rounded-full ps-meta-chip font-semibold ' + (Number(policy.status) === 1 ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-600') + '">' + esc(getStatusLabel(policy.status)) + '</span>' +
                        '</div>' +
                        '<div class="text-[15px] leading-tight font-semibold text-slate-800 truncate">' + esc(policy.title || '(Chưa đặt tên)') + '</div>' +
                        '<div class="text-xs text-slate-500 mt-0.5">' + esc(policy.code || ('#' + policy.id)) + ' • ' + esc(focusLabel) + '</div>' +
                    '</div>' +
                    '<div class="text-right flex-shrink-0">' +
                        '<div class="text-xs text-slate-500">Đơn</div>' +
                        '<div class="text-base leading-tight font-semibold text-slate-800">' + esc(fmtNumber(policy.order_count || 0)) + '</div>' +
                        '<div class="text-xs text-slate-500 mt-1">' + esc(focusLabel) + '</div>' +
                        '<div class="text-sm leading-tight font-semibold ' + (isGiftType(policy.type) ? 'text-amber-700' : 'text-rose-600') + '">' + esc(focusValue) + '</div>' +
                    '</div>' +
                '</div>' +
                '<div class="mt-3 flex flex-wrap gap-2 text-[11px] leading-tight text-slate-500">' +
                    '<span class="px-2 py-1 rounded-full bg-slate-100">Doanh thu ' + esc(fmtMoney(policy.total_revenue || 0)) + '</span>' +
                    '<span class="px-2 py-1 rounded-full bg-slate-100">Giảm giá ' + esc(fmtMoney(policy.total_discount || 0)) + '</span>' +
                    '<span class="px-2 py-1 rounded-full bg-slate-100">Quà ' + esc(fmtNumber(policy.total_gifts || 0)) + '</span>' +
                '</div>' +
            '</button>';
        }).join('');

        el.list.querySelectorAll('.policy-row').forEach(function (button) {
            button.addEventListener('click', function () {
                state.selectedId = Number(button.getAttribute('data-id') || 0);
                renderList();
                renderDetail();
            });
        });
    }

    function renderKpiCards(policy) {
        var isGift = isGiftType(policy.type);
        var focusTitle = isGift ? 'Tổng quà đã tặng' : 'Tổng tiền đã chiết khấu';
        var focusValue = isGift ? fmtNumber(policy.total_gifts || 0) : fmtMoney(policy.total_discount || 0);
        var focusClass = isGift ? 'text-amber-600' : 'text-rose-600';

        return '' +
            '<div class="grid grid-cols-2 md:grid-cols-3 gap-3">' +
                '<div class="rounded-xl border border-slate-200 bg-slate-50 p-4">' +
                    '<div class="text-xs text-slate-500 mb-1">Số đơn áp dụng</div>' +
                    '<div class="text-[26px] leading-tight font-bold text-slate-800">' + esc(fmtNumber(policy.order_count || 0)) + '</div>' +
                '</div>' +
                '<div class="rounded-xl border border-slate-200 bg-slate-50 p-4">' +
                    '<div class="text-xs text-slate-500 mb-1">Doanh thu</div>' +
                    '<div class="text-[26px] leading-tight font-bold text-emerald-600">' + esc(fmtMoney(policy.total_revenue || 0)) + '</div>' +
                '</div>' +
                '<div class="rounded-xl border border-slate-200 bg-slate-50 p-4">' +
                    '<div class="text-xs text-slate-500 mb-1">Tổng tiền đã chiết khấu</div>' +
                    '<div class="text-[26px] leading-tight font-bold text-rose-600">' + esc(fmtMoney(policy.total_discount || 0)) + '</div>' +
                '</div>' +
                '<div class="rounded-xl border border-slate-200 bg-slate-50 p-4">' +
                    '<div class="text-xs text-slate-500 mb-1">Tổng quà đã tặng</div>' +
                    '<div class="text-[26px] leading-tight font-bold text-amber-600">' + esc(fmtNumber(policy.total_gifts || 0)) + '</div>' +
                '</div>' +
                '<div class="rounded-xl border border-slate-200 bg-slate-50 p-4">' +
                    '<div class="text-xs text-slate-500 mb-1">Tổng tiền quà</div>' +
                    '<div class="text-[26px] leading-tight font-bold text-violet-600">' + esc(fmtMoney(policy.total_gift_value || 0)) + '</div>' +
                '</div>' +
                '<div class="rounded-xl border border-slate-200 bg-white p-4">' +
                    '<div class="text-xs text-slate-500 mb-1">Trọng tâm chính sách</div>' +
                    '<div class="text-sm font-semibold ' + focusClass + '">' + esc(focusTitle) + '</div>' +
                    '<div class="text-xs text-slate-500 mt-1">' + esc(focusValue) + '</div>' +
                '</div>' +
            '</div>';
    }

    function renderOrderTable(policy) {
        var orders = Array.isArray(policy.orders) ? policy.orders : [];
        if (!orders.length) {
            return '<div class="mt-4 rounded-xl border border-dashed border-slate-300 bg-slate-50 p-5 text-sm text-slate-500">Không có đơn hàng nào cho chính sách này.</div>';
        }

        var rows = orders.map(function (order) {
            return '<tr>' +
                '<td class="px-4 py-3 align-top">' +
                    '<div class="text-[13px] font-semibold text-slate-800">' + esc(order.ledger_code || ('#' + order.ledger_id)) + '</div>' +
                    '<div class="text-xs text-slate-500">ID ' + esc(String(order.ledger_id || 0)) + '</div>' +
                '</td>' +
                '<td class="px-4 py-3 align-top text-slate-700 text-[13px]">' + esc(String(order.created_at || '-')) + '</td>' +
                '<td class="px-4 py-3 align-top text-right text-[13px] text-slate-800">' + esc(fmtMoney(order.total_amount || 0)) + '</td>' +
                '<td class="px-4 py-3 align-top text-right text-[13px] text-rose-600">' + esc(fmtMoney(order.discount_amount || 0)) + '</td>' +
                '<td class="px-4 py-3 align-top text-right text-[13px] text-amber-700">' + esc(fmtNumber(order.gift_qty || 0)) + '</td>' +
            '</tr>';
        }).join('');

        return '' +
            '<div class="mt-4 rounded-xl border border-slate-200 overflow-hidden">' +
                '<div class="overflow-x-auto">' +
                    '<table class="min-w-full text-sm">' +
                        '<thead class="bg-slate-50 text-slate-500">' +
                            '<tr>' +
                                '<th class="px-4 py-3 text-left font-medium">Mã đơn</th>' +
                                '<th class="px-4 py-3 text-left font-medium">Thời gian</th>' +
                                '<th class="px-4 py-3 text-right font-medium">Tổng tiền đơn</th>' +
                                '<th class="px-4 py-3 text-right font-medium">Chiết khấu</th>' +
                                '<th class="px-4 py-3 text-right font-medium">Quà</th>' +
                            '</tr>' +
                        '</thead>' +
                        '<tbody class="divide-y divide-slate-100">' + rows + '</tbody>' +
                    '</table>' +
                '</div>' +
            '</div>';
    }

    function renderGiftTable(policy) {
        var items = Array.isArray(policy.gift_items) ? policy.gift_items : [];
        if (items.length === 0) {
            return '<div class="mt-4 rounded-xl border border-dashed border-slate-300 bg-slate-50 p-5 text-sm text-slate-500">Chưa có dữ liệu quà tặng cho chính sách này trong khoảng thời gian đã chọn.</div>';
        }

        var rows = items.map(function (item) {
            return '<tr>' +
                '<td class="px-4 py-3 align-top">' +
                    '<div class="font-semibold text-slate-800">' + esc(item.name || '-') + '</div>' +
                    '<div class="text-xs text-slate-500">' + esc(item.sku || '') + '</div>' +
                '</td>' +
                '<td class="px-4 py-3 text-right align-top">' + esc(fmtNumber(item.qty || 0)) + '</td>' +
                '<td class="px-4 py-3 text-right align-top">' + esc(fmtMoney(item.value || 0)) + '</td>' +
            '</tr>';
        }).join('');

        return '' +
            '<div class="mt-4 rounded-xl border border-slate-200 overflow-hidden">' +
                '<div class="overflow-x-auto">' +
                    '<table class="min-w-full text-sm">' +
                        '<thead class="bg-slate-50 text-slate-500">' +
                            '<tr>' +
                                '<th class="px-4 py-3 text-left font-medium">Quà tặng</th>' +
                                '<th class="px-4 py-3 text-right font-medium">Số lượng</th>' +
                                '<th class="px-4 py-3 text-right font-medium">Giá trị</th>' +
                            '</tr>' +
                        '</thead>' +
                        '<tbody class="divide-y divide-slate-100">' + rows + '</tbody>' +
                    '</table>' +
                '</div>' +
            '</div>';
    }

    function renderDetail() {
        var policy = state.filteredPolicies.find(function (item) {
            return Number(item.id) === Number(state.selectedId);
        }) || null;

        if (!policy) {
            el.detailSubtitle.textContent = 'Chưa chọn chính sách.';
            el.detail.innerHTML = '<div class="rounded-xl border border-dashed border-slate-300 bg-slate-50 p-8 text-center text-sm text-slate-400">Chọn một chính sách ở danh sách bên trái để xem KPI và quà tặng.</div>';
            return;
        }

        var typeLabel = policy.type_label || getTypeLabel(policy.type);
        el.detailSubtitle.textContent = (policy.code || ('#' + policy.id)) + ' • ' + (policy.title || '(Chưa đặt tên)') + ' • ' + typeLabel;

        el.detail.innerHTML = '' +
            '<div class="flex items-start justify-between gap-3 mb-4 flex-wrap">' +
                '<div>' +
                    '<div class="text-xs uppercase tracking-wide text-slate-400 mb-1">Chính sách được chọn</div>' +
                    '<h3 class="text-lg font-bold text-slate-800">' + esc(policy.title || '(Chưa đặt tên)') + '</h3>' +
                    '<div class="text-sm text-slate-500 mt-1">' + esc(policy.code || ('#' + policy.id)) + ' • ' + esc(typeLabel) + ' • ' + esc(getStatusLabel(policy.status)) + '</div>' +
                '</div>' +
                '<div class="flex flex-wrap gap-2 text-[11px] text-slate-500">' +
                    '<span class="px-2 py-1 rounded-full bg-slate-100">Ưu tiên ' + esc(policy.priority || 0) + '</span>' +
                    '<span class="px-2 py-1 rounded-full bg-slate-100">Auto apply ' + esc(Number(policy.auto_apply || 0) === 1 ? 'Có' : 'Không') + '</span>' +
                '</div>' +
            '</div>' +
            renderKpiCards(policy) +
            '<div class="mt-5">' +
                '<div class="flex items-center justify-between mb-2">' +
                    '<h4 class="text-sm font-semibold text-slate-700">Quà tặng theo chính sách</h4>' +
                    '<div class="text-xs text-slate-500">Tổng quà ' + esc(fmtNumber(policy.total_gifts || 0)) + ' • Tổng tiền quà ' + esc(fmtMoney(policy.total_gift_value || 0)) + '</div>' +
                '</div>' +
                renderGiftTable(policy) +
            '</div>' +
            '<div class="mt-5">' +
                '<div class="flex items-center justify-between mb-2">' +
                    '<h4 class="text-sm font-semibold text-slate-700">Danh sách đơn đã áp dụng</h4>' +
                    '<div class="text-xs text-slate-500">Tổng ' + esc(fmtNumber((policy.orders || []).length)) + ' đơn</div>' +
                '</div>' +
                renderOrderTable(policy) +
            '</div>';
    }

    function loadStats() {
        var params = new URLSearchParams({
            action: 'tgs_pos_get_policy_stats',
            nonce: nonce,
            start_date: el.startDate.value,
            end_date: el.endDate.value,
        });

        setLoading(true);
        fetch(ajaxUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
            body: params.toString(),
        })
            .then(function (response) { return response.json(); })
            .then(function (payload) {
                if (!payload || !payload.success) {
                    throw new Error((payload && payload.data && payload.data.message) ? payload.data.message : 'Không thể tải dữ liệu thống kê.');
                }

                var data = payload.data || {};
                state.allPolicies = Array.isArray(data.policies) ? data.policies : [];
                state.selectedId = state.allPolicies.length > 0 ? Number(state.allPolicies[0].id) : 0;
                state.summary = data.summary || state.summary;

                if (data.date_range) {
                    el.startDate.value = data.date_range.start_date || el.startDate.value;
                    el.endDate.value = data.date_range.end_date || el.endDate.value;
                    updateRangeLabel();
                }

                el.currentBlog.textContent = (data.current_blog && data.current_blog.name) ? data.current_blog.name : el.currentBlog.textContent;
                filterPolicies();
            })
            .catch(function (error) {
                el.empty.classList.remove('hidden');
                el.empty.textContent = error.message || 'Không thể tải dữ liệu thống kê.';
                el.list.innerHTML = '';
                el.detail.innerHTML = '<div class="rounded-xl border border-dashed border-slate-300 bg-slate-50 p-8 text-center text-sm text-slate-400">Không có dữ liệu.</div>';
            })
            .finally(function () {
                setLoading(false);
            });
    }

    function bind() {
        el.search.addEventListener('input', filterPolicies);
        el.typeFilter.addEventListener('change', filterPolicies);
        el.statusFilter.addEventListener('change', filterPolicies);
        el.refresh.addEventListener('click', loadStats);
        el.startDate.addEventListener('change', updateRangeLabel);
        el.endDate.addEventListener('change', updateRangeLabel);
    }

    function init() {
        el.search = document.getElementById('policy-search');
        el.typeFilter = document.getElementById('policy-type-filter');
        el.statusFilter = document.getElementById('policy-status-filter');
        el.refresh = document.getElementById('policy-refresh');
        el.startDate = document.getElementById('policy-start-date');
        el.endDate = document.getElementById('policy-end-date');
        el.rangeLabel = document.getElementById('policy-range-label');
        el.currentBlog = document.getElementById('policy-current-blog');
        el.summaryPolicies = document.getElementById('summary-policies');
        el.summaryOrders = document.getElementById('summary-orders');
        el.summaryDiscount = document.getElementById('summary-discount');
        el.summaryGifts = document.getElementById('summary-gifts');
        el.summaryRevenue = document.getElementById('summary-revenue');
        el.loading = document.getElementById('policy-loading');
        el.empty = document.getElementById('policy-empty');
        el.list = document.getElementById('policy-list');
        el.listCount = document.getElementById('policy-list-count');
        el.detail = document.getElementById('policy-detail');
        el.detailSubtitle = document.getElementById('policy-detail-subtitle');

        bind();
        updateRangeLabel();
        loadStats();
    }

    document.addEventListener('DOMContentLoaded', init);
})();
</script>

<?php tgs_pos_layout_footer(); ?>