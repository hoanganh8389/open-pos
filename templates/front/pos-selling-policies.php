<?php
/**
 * POS Selling Policies Page
 * Hien thi cac chinh sach khuyen mai dang hoat dong theo 3 nhom.
 */
if (!defined('ABSPATH')) {
    exit;
}

include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-sidebar.php';
include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-layout-common.php';

tgs_pos_layout_header('POS Selling Policies', 'selling_policies');
$nonce = wp_create_nonce('tmd_pos_nonce');
?>

<div class="pos-page-shell">
    <?php tgs_pos_render_page_topbar('Chính sách bán hàng'); ?>
    <div class="flex items-center justify-between gap-3 mb-4">
        <p class="pos-section-subtitle">Tổng hợp các chính sách KM đang hoạt động theo cửa hàng hiện tại.</p>
        <button id="pos-policy-refresh" class="pos-btn pos-btn-secondary px-4 text-sm font-medium text-slate-700">
            Làm mới
        </button>
    </div>

    <div class="pos-page-card mb-4">
        <div class="flex flex-col md:flex-row gap-3">
            <div class="flex-1">
                <div class="relative">
                    <input id="pos-policy-search" type="text" class="pos-filter-input mt-0 h-11 pr-24 bg-white" placeholder="Tìm theo tên chính sách, tên quà, tên sản phẩm, SKU...">
                    <div class="absolute inset-y-0 right-2 flex items-center gap-2">
                        <button id="pos-policy-search-clear" type="button" class="pos-btn pos-btn-sm pos-btn-secondary text-slate-600">Xóa</button>
                        <button id="pos-policy-search-btn" type="button" class="pos-btn pos-btn-sm pos-btn-primary">Tìm</button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-3 gap-3 mb-4">
        <div class="pos-page-card py-4">
            <div class="text-xs text-slate-500 mb-1">Chưa áp dụng trực tiếp</div>
            <div id="pos-policy-count-not-direct" class="text-2xl font-bold text-amber-600">0</div>
        </div>
        <div class="pos-page-card py-4">
            <div class="text-xs text-slate-500 mb-1">Áp dụng toàn hệ thống</div>
            <div id="pos-policy-count-global" class="text-2xl font-bold text-cyan-600">0</div>
        </div>
        <div class="pos-page-card py-4">
            <div class="text-xs text-slate-500 mb-1">Áp dụng cho sản phẩm cụ thể</div>
            <div id="pos-policy-count-product" class="text-2xl font-bold text-indigo-600">0</div>
        </div>
    </div>

    <div id="pos-policy-loading" class="hidden pos-page-card py-3 text-sm text-slate-500 mb-4">
        Đang tải danh sách chính sách...
    </div>

    <div id="pos-policy-empty" class="hidden pos-page-card border-dashed border-slate-300 py-10 text-center text-slate-400 text-sm">
        Không có chính sách phù hợp.
    </div>

    <div id="pos-policy-debug" class="hidden pos-page-card mb-4 border border-amber-200 bg-amber-50/60">
        <div class="flex items-center justify-between gap-3 mb-2">
            <div class="text-sm font-semibold text-amber-900">Policy Debug</div>
            <button id="pos-policy-debug-toggle" type="button" class="pos-btn pos-btn-sm pos-btn-secondary text-slate-700">Hide</button>
        </div>
        <pre id="pos-policy-debug-content" class="text-xs text-slate-700 whitespace-pre-wrap break-words overflow-auto max-h-80"></pre>
    </div>
    <div class="space-y-5" id="pos-policy-groups">
        <section>
            <h2 class="pos-section-title text-base mb-3">Chưa áp dụng trực tiếp với cửa hàng</h2>
            <div class="grid grid-cols-1 xl:grid-cols-2 gap-3" id="pos-policy-group-not-direct"></div>
        </section>

        <section>
            <h2 class="pos-section-title text-base mb-3">Áp dụng cho toàn hệ thống</h2>
            <div class="grid grid-cols-1 xl:grid-cols-2 gap-3" id="pos-policy-group-global"></div>
        </section>

        <section>
            <h2 class="pos-section-title text-base mb-3">Áp dụng cho sản phẩm cụ thể</h2>
            <div class="grid grid-cols-1 xl:grid-cols-2 gap-3" id="pos-policy-group-product-specific"></div>
        </section>
    </div>
</div>

<!-- Policy Orders Modal -->
<div id="pos-policy-orders-overlay" class="fixed inset-0 z-40 hidden" style="background: rgba(15, 23, 42, 0.45); backdrop-filter: blur(1px);"></div>

<!-- Order Quick View panel (slides in to the left of the orders panel) -->
<div id="pos-policy-qv-panel" class="fixed top-0 h-full w-full max-w-md bg-white shadow-2xl z-50 hidden flex-col" style="right:28rem;transform:translateX(100%);transition:transform .3s cubic-bezier(.4,0,.2,1)">
    <div class="flex items-center justify-between px-5 py-4 border-b border-slate-200 shrink-0">
        <div>
            <p class="text-xs uppercase tracking-wide text-slate-400">Xem nhanh</p>
            <h3 class="text-base font-bold text-slate-900">Thông tin đơn hàng</h3>
        </div>
        <button id="pos-policy-qv-close" class="w-8 h-8 rounded-full flex items-center justify-center hover:bg-slate-100 text-slate-500 text-lg leading-none">&times;</button>
    </div>
    <div id="pos-policy-qv-loading" class="hidden flex-1 flex items-center justify-center text-slate-500 text-sm">
        <svg class="animate-spin mr-2 h-4 w-4 text-indigo-500" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"></path></svg>
        Đang tải...
    </div>
    <div id="pos-policy-qv-body" class="hidden flex-1 overflow-y-auto px-5 py-4"></div>
</div>

<div id="pos-policy-orders-panel" class="fixed top-0 right-0 h-full w-full max-w-md bg-white shadow-2xl z-50 hidden flex-col" style="transform:translateX(100%);transition:transform .3s cubic-bezier(.4,0,.2,1)">
    <!-- Panel header -->
    <div class="flex items-center justify-between px-5 py-4 border-b border-slate-200 shrink-0">
        <div class="min-w-0">
            <div id="pos-policy-orders-code" class="text-xs font-semibold text-indigo-600 mb-0.5 truncate"></div>
            <h2 id="pos-policy-orders-title" class="text-sm font-bold text-slate-900 truncate">Đơn hàng áp dụng</h2>
        </div>
        <button id="pos-policy-orders-close" class="ml-3 shrink-0 w-8 h-8 rounded-full flex items-center justify-center hover:bg-slate-100 text-slate-500 text-lg leading-none">&times;</button>
    </div>
    <!-- Date range filter -->
    <div class="px-5 py-3 border-b border-slate-100 flex flex-wrap items-end gap-3 shrink-0">
        <div class="flex items-center gap-2 text-xs text-slate-600">
            <label class="shrink-0">Từ:</label>
            <input id="pos-policy-orders-start" type="date" class="pos-filter-input mt-0 h-8 px-2 py-0 text-xs bg-white">
            <label class="shrink-0">Đến:</label>
            <input id="pos-policy-orders-end" type="date" class="pos-filter-input mt-0 h-8 px-2 py-0 text-xs bg-white">
        </div>
        <button id="pos-policy-orders-filter-btn" class="pos-btn pos-btn-sm pos-btn-primary">Lọc</button>
    </div>
    <!-- Summary KPIs -->
    <div id="pos-policy-orders-summary" class="px-5 py-3 grid grid-cols-3 gap-2 border-b border-slate-100 shrink-0 bg-slate-50"></div>
    <!-- Loading indicator -->
    <div id="pos-policy-orders-loading" class="hidden px-5 py-4 text-sm text-slate-500 text-center">Đang tải dữ liệu...</div>
    <!-- Orders list -->
    <div id="pos-policy-orders-list" class="flex-1 overflow-y-auto"></div>
</div>

<script>
(function () {
    var ajaxUrl = '<?php echo esc_js(admin_url('admin-ajax.php')); ?>';
    var nonce = '<?php echo esc_js($nonce); ?>';
    var allGroups = { not_direct: [], global: [], product_specific: [] };

    function normalizeText(text) {
        return String(text == null ? '' : text)
            .toLowerCase()
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .replace(/\s+/g, ' ')
            .trim();
    }

    function formatTs(ts) {
        var v = Number(ts || 0);
        if (!v) return 'Không giới hạn';
        var d = new Date(v * 1000);
        if (Number.isNaN(d.getTime())) return 'Không giới hạn';
        var dd = String(d.getDate()).padStart(2, '0');
        var mm = String(d.getMonth() + 1).padStart(2, '0');
        var yy = d.getFullYear();
        return dd + '/' + mm + '/' + yy;
    }

    function esc(text) {
        return String(text == null ? '' : text)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function renderSkuItem(item) {
        var sku = esc(item.sku || '');
        var name = String(item.name || '').trim();
        var qty = Number(item.qty || 0);
        var qtyText = qty > 1 ? ' x' + qty.toLocaleString('vi-VN') : '';
        var skuText = sku ? 'SKU ' + sku : '';
        var label = name ? esc(name) : sku;
        var tail = skuText ? '<span class="text-slate-400"> (' + esc(skuText) + ')</span>' : '';
        return '<span class="inline-flex items-baseline gap-1 rounded-md bg-slate-50 px-2 py-1 border border-slate-200">' +
            '<span class="font-medium text-slate-700">' + label + '</span>' +
            tail +
            (qtyText ? '<span class="text-slate-500">' + esc(qtyText) + '</span>' : '') +
        '</span>';
    }

    function renderCard(item) {
        var code = item.code ? '<div class="text-xs font-semibold text-indigo-600 mb-1">' + esc(item.code) + '</div>' : '';
        var sections = Array.isArray(item.display_sections) ? item.display_sections : [];
        var skuText = Number(item.product_count || 0) > 0
            ? ('SKU áp dụng: ' + Number(item.product_count).toLocaleString('vi-VN'))
            : 'SKU áp dụng: Toàn bộ';
        var body = '';

        if (sections.length) {
            sections.forEach(function(section) {
                var items = Array.isArray(section.items) ? section.items : [];
                if (!items.length) return;
                body += '<div class="text-xs text-slate-600 mt-2">';
                if (section.label) {
                    body += '<div class="mb-1 font-semibold text-slate-500">' + esc(section.label) + ':</div>';
                }
                body += '<div class="flex flex-wrap gap-2">';
                items.forEach(function(entry) {
                    body += renderSkuItem(entry);
                });
                body += '</div></div>';
            });
        }

        if (!body && item.sku_summary) {
            body = '<div class="text-xs text-slate-600 mt-2">' + esc(item.sku_summary) + '</div>';
        }

        return '' +
            '<article class="pos-page-card flex flex-col">' +
                code +
                '<h3 class="text-sm font-semibold text-slate-900 mb-1">' + esc(item.title || ('Chinh sach #' + item.id)) + '</h3>' +
                '<div class="grid grid-cols-2 gap-2 text-xs text-slate-600">' +
                    '<div><span class="text-slate-400">Từ ngày:</span> <strong>' + esc(formatTs(item.start_date)) + '</strong></div>' +
                    '<div><span class="text-slate-400">Đến ngày:</span> <strong>' + esc(formatTs(item.end_date)) + '</strong></div>' +
                    '<div><span class="text-slate-400">Ưu tiên:</span> <strong>' + esc(String(item.priority || 0)) + '</strong></div>' +
                    '<div><span class="text-slate-400">Auto:</span> <strong>' + (Number(item.auto_apply || 0) === 1 ? 'Có' : 'Không') + '</strong></div>' +
                '</div>' +
                '<div class="text-xs text-slate-500 mt-2">' + esc(skuText) + '</div>' +
                body +
                '<div class="mt-3 pt-3 border-t border-slate-100 flex justify-end">' +
                    '<button ' +
                        'data-policy-id="' + esc(String(item.id || '')) + '" ' +
                        'data-policy-code="' + esc(item.code || '') + '" ' +
                        'data-policy-title="' + esc(item.title || ('Chính sách #' + item.id)) + '" ' +
                        'class="pos-policy-orders-btn pos-btn pos-btn-sm pos-btn-primary">' +
                        'Xem đơn' +
                    '</button>' +
                '</div>' +
            '</article>';
    }

    function renderGroup(containerId, items) {
        var container = document.getElementById(containerId);
        if (!container) return;
        if (!Array.isArray(items) || !items.length) {
            container.innerHTML = '<div class="pos-page-card border-dashed border-slate-300 py-4 text-xs text-slate-400">Không có dữ liệu.</div>';
            return;
        }
        container.innerHTML = items.map(renderCard).join('');
    }

    function setCounts(groups) {
        document.getElementById('pos-policy-count-not-direct').textContent = String((groups.not_direct || []).length);
        document.getElementById('pos-policy-count-global').textContent = String((groups.global || []).length);
        document.getElementById('pos-policy-count-product').textContent = String((groups.product_specific || []).length);
    }

    function filterGroupItems(items, query) {
        var normalized = normalizeText(query);
        if (!normalized) {
            return Array.isArray(items) ? items.slice() : [];
        }
        return (Array.isArray(items) ? items : []).filter(function(item) {
            return normalizeText(item.search_text || '').indexOf(normalized) >= 0;
        });
    }

    function renderFilteredGroups() {
        var query = document.getElementById('pos-policy-search').value || '';
        var filtered = {
            not_direct: filterGroupItems(allGroups.not_direct, query),
            global: filterGroupItems(allGroups.global, query),
            product_specific: filterGroupItems(allGroups.product_specific, query)
        };

        setCounts(filtered);
        renderGroup('pos-policy-group-not-direct', filtered.not_direct);
        renderGroup('pos-policy-group-global', filtered.global);
        renderGroup('pos-policy-group-product-specific', filtered.product_specific);

        var total = filtered.not_direct.length + filtered.global.length + filtered.product_specific.length;
        var emptyEl = document.getElementById('pos-policy-empty');
        if (total === 0) {
            emptyEl.textContent = query ? 'Không có chính sách nào khớp với từ khóa tìm kiếm.' : 'Không có chính sách phù hợp.';
            emptyEl.classList.remove('hidden');
        } else {
            emptyEl.classList.add('hidden');
        }
    }

    function setGroups(groups) {
        allGroups = groups || { not_direct: [], global: [], product_specific: [] };
        renderFilteredGroups();
    }

    function setDebug(label, data, reset) {
        var panel = document.getElementById('pos-policy-debug');
        var content = document.getElementById('pos-policy-debug-content');
        if (!panel || !content) return;

        var text = label;
        if (typeof data !== 'undefined') {
            try {
                text += '\n' + JSON.stringify(data, null, 2);
            } catch (err) {
                text += '\n' + String(data);
            }
        }

        if (reset) {
            content.textContent = text;
        } else {
            content.textContent = content.textContent
                ? (content.textContent + '\n\n-----\n' + text)
                : text;
        }
        panel.classList.remove('hidden');
    }

    function loadPolicies() {
        var loadingEl = document.getElementById('pos-policy-loading');
        var emptyEl = document.getElementById('pos-policy-empty');
        loadingEl.classList.remove('hidden');
        emptyEl.classList.add('hidden');
        setDebug('Loading policies...', {
            action: 'tgs_pos_get_selling_policies',
            ajaxUrl: ajaxUrl
        }, true);

        var body = new FormData();
        body.append('action', 'tgs_pos_get_selling_policies');
        body.append('nonce', nonce);

        fetch(ajaxUrl, {
            method: 'POST',
            body: body,
            credentials: 'same-origin'
        }).then(function (res) {
            return res.json();
        }).then(function (payload) {
            setDebug('AJAX payload', payload);
            if (!payload || !payload.success) {
                throw new Error((payload && payload.data && payload.data.message) ? payload.data.message : 'Không tải được dữ liệu');
            }
            var data = payload.data || {};
            var groups = data.groups || {not_direct: [], global: [], product_specific: []};
            setDebug('Parsed groups', {
                summary: data.summary || {},
                debug: data.debug || {},
                counts: {
                    not_direct: (groups.not_direct || []).length,
                    global: (groups.global || []).length,
                    product_specific: (groups.product_specific || []).length
                },
                sample: {
                    not_direct: (groups.not_direct || []).slice(0, 1),
                    global: (groups.global || []).slice(0, 1),
                    product_specific: (groups.product_specific || []).slice(0, 1)
                }
            });
            setGroups(groups);
        }).catch(function (err) {
            setDebug('AJAX error', {
                message: err && err.message ? err.message : 'Unknown error'
            });
            emptyEl.textContent = err && err.message ? err.message : 'Có lỗi khi tải danh sách chính sách.';
            emptyEl.classList.remove('hidden');
            renderGroup('pos-policy-group-not-direct', []);
            renderGroup('pos-policy-group-global', []);
            renderGroup('pos-policy-group-product-specific', []);
            setCounts({not_direct: [], global: [], product_specific: []});
        }).finally(function () {
            loadingEl.classList.add('hidden');
        });
    }

    document.getElementById('pos-policy-refresh').addEventListener('click', loadPolicies);
    document.getElementById('pos-policy-search-btn').addEventListener('click', renderFilteredGroups);
    document.getElementById('pos-policy-search-clear').addEventListener('click', function () {
        document.getElementById('pos-policy-search').value = '';
        renderFilteredGroups();
    });
    document.getElementById('pos-policy-search').addEventListener('input', function () {
        renderFilteredGroups();
    });
    document.getElementById('pos-policy-search').addEventListener('keydown', function (event) {
        if (event.key === 'Enter') {
            event.preventDefault();
            renderFilteredGroups();
        }
    });
    document.getElementById('pos-policy-debug-toggle').addEventListener('click', function () {
        var content = document.getElementById('pos-policy-debug-content');
        if (!content) return;
        if (content.classList.contains('hidden')) {
            content.classList.remove('hidden');
            this.textContent = 'Hide';
        } else {
            content.classList.add('hidden');
            this.textContent = 'Show';
        }
    });

    // ---- Policy Orders Modal ----
    var currentPolicyOrdersId = 0;

    function formatMoney(v) {
        var n = Number(v || 0);
        return n.toLocaleString('vi-VN') + '\u0111';
    }

    function formatDatetime(str) {
        if (!str) return '';
        var d = new Date(str.replace(' ', 'T'));
        if (Number.isNaN(d.getTime())) return str;
        var dd = String(d.getDate()).padStart(2, '0');
        var mm = String(d.getMonth() + 1).padStart(2, '0');
        var yy = d.getFullYear();
        var hh = String(d.getHours()).padStart(2, '0');
        var min = String(d.getMinutes()).padStart(2, '0');
        return dd + '/' + mm + '/' + yy + ' ' + hh + ':' + min;
    }

    function getDefaultDateRange() {
        var end = new Date();
        var start = new Date();
        start.setDate(start.getDate() - 29);
        function fmt(d) {
            return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
        }
        return { start: fmt(start), end: fmt(end) };
    }

    function openPolicyOrdersModal(btn) {
        currentPolicyOrdersId = parseInt(btn.getAttribute('data-policy-id') || '0', 10);
        var code = btn.getAttribute('data-policy-code') || '';
        var title = btn.getAttribute('data-policy-title') || ('Chính sách #' + currentPolicyOrdersId);

        document.getElementById('pos-policy-orders-code').textContent = code;
        document.getElementById('pos-policy-orders-title').textContent = title;

        var dr = getDefaultDateRange();
        document.getElementById('pos-policy-orders-start').value = dr.start;
        document.getElementById('pos-policy-orders-end').value = dr.end;

        document.getElementById('pos-policy-orders-summary').innerHTML = '';
        document.getElementById('pos-policy-orders-list').innerHTML = '';

        var ordersPanel = document.getElementById('pos-policy-orders-panel');
        document.getElementById('pos-policy-orders-overlay').classList.remove('hidden');
        ordersPanel.classList.remove('hidden');
        requestAnimationFrame(function () {
            ordersPanel.style.transform = 'translateX(0)';
        });

        fetchPolicyOrders();
    }

    function closePolicyOrdersModal() {
        var ordersPanel = document.getElementById('pos-policy-orders-panel');
        ordersPanel.style.transform = 'translateX(100%)';
        // Also close quick view if open
        closeOrderQV();
        setTimeout(function () {
            ordersPanel.classList.add('hidden');
            document.getElementById('pos-policy-orders-overlay').classList.add('hidden');
        }, 310);
        currentPolicyOrdersId = 0;
    }

    function fetchPolicyOrders() {
        if (!currentPolicyOrdersId) return;

        var loadingEl = document.getElementById('pos-policy-orders-loading');
        var listEl = document.getElementById('pos-policy-orders-list');
        var summaryEl = document.getElementById('pos-policy-orders-summary');

        loadingEl.classList.remove('hidden');
        listEl.innerHTML = '';
        summaryEl.innerHTML = '';
        closeOrderQV();
        qvOrderCache = {};

        var startVal = document.getElementById('pos-policy-orders-start').value;
        var endVal = document.getElementById('pos-policy-orders-end').value;

        var body = new FormData();
        body.append('action', 'tgs_pos_get_policy_orders');
        body.append('nonce', nonce);
        body.append('policy_id', String(currentPolicyOrdersId));
        if (startVal) body.append('start_date', startVal);
        if (endVal) body.append('end_date', endVal);

        fetch(ajaxUrl, { method: 'POST', body: body, credentials: 'same-origin' })
            .then(function (res) { return res.json(); })
            .then(function (payload) {
                if (!payload || !payload.success) {
                    throw new Error((payload && payload.data && payload.data.message) ? payload.data.message : 'Lỗi tải dữ liệu');
                }
                var data = payload.data || {};
                renderPolicyOrdersSummary(data.summary || {});
                renderPolicyOrdersList(data.orders || []);
            })
            .catch(function (err) {
                listEl.innerHTML = '<div class="pos-page-card py-6 text-center text-sm text-red-500 mx-4 my-3">' + esc(err && err.message ? err.message : 'Có lỗi xảy ra') + '</div>';
            })
            .finally(function () {
                loadingEl.classList.add('hidden');
            });
    }

    function renderPolicyOrdersSummary(summary) {
        var el = document.getElementById('pos-policy-orders-summary');
        var kpis = [
            { label: 'Tổng đơn', value: Number(summary.total_orders || 0).toLocaleString('vi-VN'), color: 'text-indigo-600' },
            { label: 'Tổng giá trị', value: formatMoney(summary.total_revenue), color: 'text-emerald-600' },
            { label: 'Quà đã tặng', value: Number(summary.total_gifts || 0).toLocaleString('vi-VN') + ' món', color: 'text-amber-600' },
        ];
        el.innerHTML = kpis.map(function (k) {
            return '<div class="pos-page-card py-2">' +
                '<div class="text-xs text-slate-500 mb-0.5">' + esc(k.label) + '</div>' +
                '<div class="text-sm font-bold ' + k.color + '">' + esc(k.value) + '</div>' +
            '</div>';
        }).join('');
    }

    function renderPolicyOrdersList(orders) {
        var el = document.getElementById('pos-policy-orders-list');
        if (!orders || !orders.length) {
            el.innerHTML = '<div class="pos-page-card py-10 text-center text-sm text-slate-400 mx-4 my-3">Không có đơn hàng nào trong khoảng thời gian này.</div>';
            return;
        }
        var rows = orders.map(function (o) {
            var ledgerId = intval(o.ledger_id || 0);
            var code = esc(o.ledger_code || ('#' + ledgerId));
            var date = esc(formatDatetime(o.created_at || ''));
            var total = esc(formatMoney(o.total_amount));
            var discount = Number(o.discount_amount || 0);
            var giftQty = Number(o.gift_qty || 0);
            var customerName = esc(o.customer_name || 'Khách lẻ');
            var customerPhone = esc(o.customer_phone || '');
            return '<div class="pos-policy-order-row flex flex-col gap-1 px-5 py-3 border-b border-slate-100 cursor-pointer hover:bg-indigo-50 transition-colors" data-ledger-id="' + ledgerId + '">' +
                '<div class="flex items-center justify-between">' +
                    '<span class="flex items-center gap-1.5">' +
                        '<span class="pos-policy-order-indicator w-1.5 h-1.5 rounded-full bg-transparent shrink-0 transition-colors"></span>' +
                        '<span class="text-sm font-semibold text-indigo-600">' + code + '</span>' +
                    '</span>' +
                    '<span class="text-xs text-slate-400">' + date + '</span>' +
                '</div>' +
                '<div class="flex items-center gap-2 text-xs text-slate-600 mt-0.5 pl-3">' +
                    '<span class="font-medium text-slate-700">' + customerName + '</span>' +
                    (customerPhone ? '<span class="text-slate-400">' + customerPhone + '</span>' : '') +
                '</div>' +
                '<div class="flex flex-wrap gap-3 text-xs text-slate-600 mt-0.5 pl-3">' +
                    '<span><span class="text-slate-400">Tổng tiền:</span> <strong class="text-slate-800">' + total + '</strong></span>' +
                    (discount > 0 ? '<span><span class="text-slate-400">Giảm giá:</span> <strong class="text-red-500">-' + esc(formatMoney(discount)) + '</strong></span>' : '') +
                    (giftQty > 0 ? '<span class="inline-flex items-center gap-1 rounded bg-amber-50 border border-amber-200 px-2 py-0.5 text-amber-700"><span>Quà:</span> <strong>' + esc(String(giftQty)) + ' món</strong></span>' : '') +
                '</div>' +
            '</div>';
        }).join('');
        el.innerHTML = rows;
    }

    document.getElementById('pos-policy-orders-close').addEventListener('click', closePolicyOrdersModal);
    document.getElementById('pos-policy-orders-overlay').addEventListener('click', closePolicyOrdersModal);
    document.getElementById('pos-policy-orders-filter-btn').addEventListener('click', fetchPolicyOrders);

    document.getElementById('pos-policy-groups').addEventListener('click', function (e) {
        var btn = e.target.closest('.pos-policy-orders-btn');
        if (btn) openPolicyOrdersModal(btn);
    });

    // ---- Order Quick View ----
    var activeOrderRow = null;
    var qvOrderCache = {};

    function intval(v) { return parseInt(v || 0, 10); }

    function openOrderQV(row, ledgerId) {
        // Deactivate previous row
        if (activeOrderRow && activeOrderRow !== row) {
            activeOrderRow.classList.remove('bg-indigo-50', 'border-l-2', 'border-indigo-500');
            var prevDot = activeOrderRow.querySelector('.pos-policy-order-indicator');
            if (prevDot) prevDot.classList.replace('bg-indigo-500', 'bg-transparent');
        }

        // Activate current row
        activeOrderRow = row;
        row.classList.add('bg-indigo-50', 'border-l-2', 'border-indigo-500');
        var dot = row.querySelector('.pos-policy-order-indicator');
        if (dot) {
            dot.classList.remove('bg-transparent');
            dot.classList.add('bg-indigo-500');
        }

        // Slide in QV panel to the left of orders panel
        var qvPanel = document.getElementById('pos-policy-qv-panel');
        qvPanel.classList.remove('hidden');
        requestAnimationFrame(function () {
            qvPanel.style.transform = 'translateX(0)';
        });

        fetchOrderQV(ledgerId);
    }

    function closeOrderQV() {
        var qvPanel = document.getElementById('pos-policy-qv-panel');
        qvPanel.style.transform = 'translateX(100%)';
        setTimeout(function () {
            qvPanel.classList.add('hidden');
        }, 310);
        if (activeOrderRow) {
            activeOrderRow.classList.remove('bg-indigo-50', 'border-l-2', 'border-indigo-500');
            var dot = activeOrderRow.querySelector('.pos-policy-order-indicator');
            if (dot) { dot.classList.remove('bg-indigo-500'); dot.classList.add('bg-transparent'); }
            activeOrderRow = null;
        }
    }

    function fetchOrderQV(ledgerId) {
        var loadingEl = document.getElementById('pos-policy-qv-loading');
        var bodyEl = document.getElementById('pos-policy-qv-body');

        if (qvOrderCache[ledgerId]) {
            bodyEl.innerHTML = renderOrderQV(qvOrderCache[ledgerId]);
            loadingEl.classList.add('hidden');
            bodyEl.classList.remove('hidden');
            return;
        }

        loadingEl.classList.remove('hidden');
        bodyEl.classList.add('hidden');
        bodyEl.innerHTML = '';

        var fd = new FormData();
        fd.append('action', 'tgs_pos_get_order_detail');
        fd.append('order_id', String(ledgerId));
        fd.append('nonce', nonce);

        fetch(ajaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' })
            .then(function (res) { return res.json(); })
            .then(function (payload) {
                if (!payload || !payload.success || !payload.data) {
                    throw new Error((payload && payload.data && payload.data.message) ? payload.data.message : 'Không tải được chi tiết đơn');
                }
                var detail = payload.data;
                qvOrderCache[ledgerId] = detail;
                bodyEl.innerHTML = renderOrderQV(detail);
            })
            .catch(function (err) {
                bodyEl.innerHTML = '<div class="pos-page-card py-8 text-center text-sm text-red-500">' + esc(err && err.message ? err.message : 'Có lỗi xảy ra') + '</div>';
            })
            .finally(function () {
                loadingEl.classList.add('hidden');
                bodyEl.classList.remove('hidden');
            });
    }

    function renderOrderQV(d) {
        var summary = d.summary || d;
        var items = Array.isArray(d.items) ? d.items : [];
        var gifts = Array.isArray(d.gift_products) ? d.gift_products : [];
        var promos = Array.isArray(summary.promotions || summary.applied_promotions) ? (summary.promotions || summary.applied_promotions) : [];
        var totalItems = items.reduce(function (sum, item) {
            var qty = Number(item && item.qty ? item.qty : 0);
            return sum + (Number.isFinite(qty) ? qty : 0);
        }, 0);
        var itemCount = totalItems > 0 ? totalItems : Number(summary.item_count || 0);

        var promoHtml = '';
        if (promos.length) {
            promoHtml = promos.map(function (p) {
                return '<span class="inline-flex rounded px-2 py-0.5 text-xs font-medium bg-indigo-50 border border-indigo-200 text-indigo-700">' + esc(p.title || p.code || p.name || '') + '</span>';
            }).join(' ');
        } else if (summary.promotion_list) {
            promoHtml = '<span class="text-xs text-slate-500">' + esc(summary.promotion_list) + '</span>';
        }

        var itemsHtml = '';
        if (items.length) {
            itemsHtml = items.map(function (item) {
                return '<div class="flex items-start justify-between gap-3 rounded-lg border border-slate-100 px-3 py-2">' +
                    '<div class="min-w-0">' +
                        '<div class="text-sm font-medium text-slate-900 truncate">' + esc(item.name || 'Sản phẩm') + '</div>' +
                        '<div class="text-xs text-slate-500">SL ' + intval(item.qty) + '</div>' +
                    '</div>' +
                    '<div class="text-sm font-semibold text-slate-800 shrink-0">' + esc(formatMoney(item.price || 0)) + '</div>' +
                '</div>';
            }).join('');
        } else {
            itemsHtml = '<p class="text-sm text-slate-400">Không có dữ liệu sản phẩm</p>';
        }

        var giftsHtml = '';
        if (gifts.length) {
            giftsHtml = gifts.map(function (gift) {
                var giftQty = intval(gift.quantity || gift.qty || 1);
                return '<div class="flex items-start justify-between gap-3 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2">' +
                    '<div class="min-w-0">' +
                        '<div class="text-sm font-medium text-amber-900 truncate">' + esc(gift.productName || gift.name || 'Sản phẩm tặng') + '</div>' +
                        '<div class="text-xs text-amber-700">Quà khuyến mãi</div>' +
                    '</div>' +
                    '<div class="text-sm font-semibold text-amber-900 shrink-0">x' + giftQty + '</div>' +
                '</div>';
            }).join('');
        }

        var discount = Number(summary.discount || summary.total_discount || 0);

        return '<div class="space-y-4">' +
            '<div class="rounded-2xl bg-indigo-50 border border-indigo-100 p-4">' +
                '<div class="flex items-start justify-between gap-3 mb-3">' +
                    '<div>' +
                        '<div class="text-xs text-indigo-500 uppercase tracking-wide">Mã đơn</div>' +
                        '<div class="text-xl font-bold text-slate-900">' + esc(summary.code || '') + '</div>' +
                    '</div>' +
                '</div>' +
                '<div class="grid grid-cols-2 gap-3 text-sm">' +
                    '<div><div class="text-xs text-slate-500 mb-1">Tổng tiền</div><div class="font-bold text-indigo-600">' + esc(formatMoney(summary.total || 0)) + '</div></div>' +
                    '<div><div class="text-xs text-slate-500 mb-1">Số món</div><div class="font-bold text-slate-800">' + intval(itemCount) + '</div></div>' +
                '</div>' +
            '</div>' +
            '<div class="grid grid-cols-2 gap-3 text-sm">' +
                '<div class="rounded-xl border border-slate-200 p-3">' +
                    '<div class="text-xs text-slate-500 mb-1">Khách hàng</div>' +
                    '<div class="font-medium text-slate-900">' + esc(summary.customer_name || 'Khách lẻ') + '</div>' +
                    '<div class="text-xs text-slate-500 mt-1">' + esc(summary.customer_phone || summary.user_login || 'Không có SĐT') + '</div>' +
                '</div>' +
                '<div class="rounded-xl border border-slate-200 p-3">' +
                    '<div class="text-xs text-slate-500 mb-1">Thu ngân</div>' +
                    '<div class="font-medium text-slate-900">' + esc(summary.cashier_name || '') + '</div>' +
                    '<div class="text-xs text-slate-500 mt-1">' + esc(summary.payment_method_label || '') + '</div>' +
                '</div>' +
            '</div>' +
            (promoHtml ? '<div class="rounded-xl border border-slate-200 p-3"><div class="text-xs text-slate-500 mb-2">Khuyến mãi áp dụng</div><div class="flex flex-wrap gap-1.5">' + promoHtml + '</div></div>' : '') +
            '<div class="rounded-xl border border-slate-200 p-3">' +
                '<div class="flex items-center justify-between mb-3">' +
                    '<h4 class="text-sm font-semibold text-slate-900">Sản phẩm</h4>' +
                    (discount > 0 ? '<span class="text-xs text-red-500">Giảm ' + esc(formatMoney(discount)) + '</span>' : '') +
                '</div>' +
                '<div class="space-y-2">' + itemsHtml + '</div>' +
            '</div>' +
            (giftsHtml ?
                '<div class="rounded-xl border border-amber-200 p-3 bg-amber-50/30">' +
                    '<div class="flex items-center justify-between mb-3">' +
                        '<h4 class="text-sm font-semibold text-amber-900">Sản phẩm tặng</h4>' +
                        '<span class="text-xs text-amber-700">Quà khuyến mãi</span>' +
                    '</div>' +
                    '<div class="space-y-2">' + giftsHtml + '</div>' +
                '</div>' :
                '') +
        '</div>';
    }

    document.getElementById('pos-policy-qv-close').addEventListener('click', closeOrderQV);

    document.getElementById('pos-policy-orders-list').addEventListener('click', function (e) {
        var row = e.target.closest('.pos-policy-order-row');
        if (!row) return;
        var ledgerId = intval(row.getAttribute('data-ledger-id'));
        if (!ledgerId) return;
        // Toggle: click same row again closes QV
        if (activeOrderRow === row) {
            closeOrderQV();
            return;
        }
        openOrderQV(row, ledgerId);
    });

    loadPolicies();
}());
</script>

<?php tgs_pos_layout_footer(); ?>
