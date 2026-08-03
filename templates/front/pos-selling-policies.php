<?php
/**
 * POS Selling Policies Page
 */
if (!defined('ABSPATH')) {
    exit;
}

include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-sidebar.php';
include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-layout-common.php';

tgs_pos_layout_header('POS Selling Policies', 'selling_policies');
$nonce = wp_create_nonce('tmd_pos_nonce');
?>

<div class="pos-page-shell pos-policy-sheet">
    <?php tgs_pos_render_page_topbar('Chính sách bán hàng'); ?>

    <div class="mb-4 flex flex-col gap-3 xl:flex-row xl:items-center xl:justify-between">
        <div class="min-w-0 flex-1">
            <div class="relative">
                <input id="pos-policy-search" type="text" class="pos-filter-input mt-0 h-11 bg-white pr-12"
                    placeholder="Tìm theo mã CTKM, tên chương trình, ghi chú, SKU, chi nhánh...">
                <button id="pos-policy-search-clear" type="button"
                    class="absolute right-2 top-1/2 inline-flex h-8 w-8 -translate-y-1/2 items-center justify-center rounded-md border border-slate-200 bg-white text-slate-400 transition hover:border-slate-300 hover:text-slate-700">×</button>
            </div>
        </div>
        <div class="flex flex-wrap items-center gap-2 text-xs text-slate-500">
            <span id="pos-policy-store-name" class="rounded-full bg-slate-100 px-3 py-2 font-semibold text-slate-700">Đang tải cửa hàng...</span>
            <span id="pos-policy-summary" class="rounded-full bg-cyan-50 px-3 py-2 font-medium text-cyan-700">0 CTKM</span>
        </div>
    </div>

    <div id="pos-policy-loading" class="hidden rounded-2xl border border-slate-200 bg-white px-4 py-3 text-sm text-slate-500">
        Đang tải danh sách chính sách...
    </div>

    <div id="pos-policy-empty" class="hidden rounded-2xl border border-dashed border-slate-300 bg-white px-6 py-12 text-center text-sm text-slate-400">
        Không có chính sách phù hợp.
    </div>

    <div id="pos-policy-table-wrap" class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="overflow-x-auto pos-table-scroll-frame">
            <table id="pos-policy-table" class="min-w-[1680px] w-full text-sm">
                <thead class="bg-slate-100 text-slate-700">
                    <tr>
                        <th class="pos-policy-th w-16">STT</th>
                        <th class="pos-policy-th min-w-[120px]">Mã CKTM</th>
                        <th class="pos-policy-th min-w-[260px]">Tên CTKM</th>
                        <th class="pos-policy-th min-w-[220px]">Ghi chú</th>
                        <th class="pos-policy-th min-w-[120px]">Ngày tạo</th>
                        <th class="pos-policy-th min-w-[160px]">Người tạo</th>
                        <th class="pos-policy-th w-[108px] text-center">Áp dụng đồng thời</th>
                        <th class="pos-policy-th w-[108px] text-center">Áp dụng theo ngày</th>
                        <th class="pos-policy-th w-[108px] text-center">Áp dụng theo giờ</th>
                        <th class="pos-policy-th w-[108px] text-center">Chỉ áp dụng vào</th>
                        <th class="pos-policy-th min-w-[140px] text-right">Áp dụng cho hóa đơn từ</th>
                        <th class="pos-policy-th w-[132px] text-center">Chỉ áp dụng cho một số CN</th>
                        <th class="pos-policy-th w-[96px] text-center">Hủy/dừng</th>
                    </tr>
                </thead>
                <tbody id="pos-policy-table-body"></tbody>
            </table>
        </div>
    </div>
</div>

<div id="pos-policy-detail-overlay" class="fixed inset-0 z-40 hidden bg-slate-950/35"></div>
<div id="pos-policy-detail-panel"
    class="fixed right-0 top-0 z-50 hidden h-full w-full max-w-2xl translate-x-full overflow-hidden bg-white shadow-2xl transition-transform duration-300 ease-out">
    <div class="flex h-full flex-col">
        <div class="border-b border-slate-200 px-5 py-4">
            <div class="flex items-start justify-between gap-4">
                <div class="min-w-0">
                    <div id="pos-policy-detail-code" class="text-xs font-semibold uppercase tracking-[0.16em] text-cyan-600"></div>
                    <h2 id="pos-policy-detail-title" class="mt-1 text-lg font-bold text-slate-900"></h2>
                    <div id="pos-policy-detail-meta" class="mt-2 flex flex-wrap gap-2"></div>
                </div>
                <button id="pos-policy-detail-close" type="button"
                    class="inline-flex h-9 w-9 items-center justify-center rounded-full text-xl text-slate-400 transition hover:bg-slate-100 hover:text-slate-700">×</button>
            </div>
        </div>
        <div id="pos-policy-detail-body" class="flex-1 overflow-y-auto bg-slate-50 px-5 py-5"></div>
    </div>
</div>

<style>
.pos-policy-sheet .pos-policy-th {
    position: sticky;
    top: 0;
    z-index: 2;
    padding: 12px 10px;
    border-right: 1px solid #cbd5e1;
    border-bottom: 2px solid #94a3b8;
    text-align: left;
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 0.06em;
    text-transform: uppercase;
    white-space: nowrap;
}

.pos-policy-sheet .pos-policy-th:first-child {
    border-left: 1px solid #cbd5e1;
}

.pos-policy-sheet #pos-policy-table tbody tr:nth-child(even) td {
    background: #f8fbff;
}

.pos-policy-sheet #pos-policy-table tbody tr:hover td,
.pos-policy-sheet #pos-policy-table tbody tr.is-active td {
    background: #e0f0ff;
}

.pos-policy-sheet #pos-policy-table tbody tr {
    cursor: default;
}

.pos-policy-sheet .pos-policy-td {
    border-right: 1px solid #d7e0ea;
    border-bottom: 1px solid #d7e0ea;
    padding: 10px;
    vertical-align: top;
}

.pos-policy-sheet #pos-policy-table tbody tr td:first-child {
    border-left: 1px solid #d7e0ea;
}

.pos-policy-sheet #pos-policy-table {
    border-collapse: separate;
    border-spacing: 0;
    background: #fff;
}

.pos-policy-sheet #pos-policy-table tbody tr:last-child td {
    border-bottom-color: #cbd5e1;
}

.pos-policy-sheet .pos-policy-code {
    color: #0f4c81;
    font-weight: 700;
}

.pos-policy-sheet .pos-policy-name {
    color: #0f172a;
    font-weight: 600;
}

.pos-policy-sheet .pos-policy-sub {
    margin-top: 4px;
    color: #64748b;
    font-size: 12px;
}

.pos-policy-sheet .pos-policy-note {
    color: #475569;
    line-height: 1.4;
}

.pos-policy-sheet .pos-policy-check {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 18px;
    height: 18px;
    border-radius: 4px;
    border: 1px solid #bfd2e6;
    background: #fff;
    color: transparent;
    font-size: 12px;
    font-weight: 700;
}

.pos-policy-sheet .pos-policy-check.is-on {
    border-color: #0f69c3;
    background: #0f69c3;
    color: #fff;
}

.pos-policy-sheet .pos-policy-money {
    font-variant-numeric: tabular-nums;
    font-weight: 600;
    color: #0f172a;
}

.pos-policy-detail-chip {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    border-radius: 999px;
    border: 1px solid #dbe4ee;
    background: #fff;
    padding: 6px 10px;
    font-size: 12px;
    color: #475569;
}

.pos-policy-detail-card {
    border: 1px solid #dbe4ee;
    border-radius: 16px;
    background: #fff;
    padding: 16px;
}

.pos-policy-detail-card + .pos-policy-detail-card {
    margin-top: 14px;
}

.pos-policy-detail-label {
    margin-bottom: 10px;
    font-size: 12px;
    font-weight: 700;
    letter-spacing: 0.06em;
    text-transform: uppercase;
    color: #64748b;
}

.pos-policy-detail-list {
    display: grid;
    gap: 8px;
}

.pos-policy-detail-item {
    border-radius: 12px;
    background: #f8fafc;
    padding: 10px 12px;
    color: #0f172a;
    line-height: 1.45;
}
</style>

<script>
(function () {
    var ajaxUrl = '<?php echo esc_js(admin_url('admin-ajax.php')); ?>';
    var nonce = '<?php echo esc_js($nonce); ?>';
    var allPolicies = [];
    var filteredPolicies = [];
    var activePolicyId = 0;

    function normalizeText(text) {
        return String(text == null ? '' : text)
            .toLowerCase()
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .replace(/\s+/g, ' ')
            .trim();
    }

    function esc(text) {
        return String(text == null ? '' : text)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function formatDateTime(value) {
        if (!value) return '—';
        var normalized = String(value).trim().replace(' ', 'T');
        var dt = new Date(normalized);
        if (Number.isNaN(dt.getTime())) {
            return esc(value);
        }
        var dd = String(dt.getDate()).padStart(2, '0');
        var mm = String(dt.getMonth() + 1).padStart(2, '0');
        var yy = dt.getFullYear();
        var hh = String(dt.getHours()).padStart(2, '0');
        var min = String(dt.getMinutes()).padStart(2, '0');
        return dd + '/' + mm + '/' + yy + ' ' + hh + ':' + min;
    }

    function formatMoney(value) {
        var n = Number(value || 0);
        if (!n) return '—';
        return n.toLocaleString('vi-VN') + 'đ';
    }

    function tickCell(on) {
        return '<span class="pos-policy-check' + (on ? ' is-on' : '') + '">' + (on ? '&#10003;' : '') + '</span>';
    }

    function getPolicyFlags(policy) {
        var flags = policy && policy.flags ? policy.flags : {};
        return {
            allowStack: Number(flags.allow_stack || 0) === 1,
            dateEnabled: Number(flags.date_enabled || 0) === 1,
            timeEnabled: Number(flags.time_enabled || 0) === 1,
            weekdayEnabled: Number(flags.weekday_enabled || 0) === 1,
            limitedBranches: Number(flags.limited_branches || 0) === 1,
            stopped: Number(flags.stopped || 0) === 1
        };
    }

    function renderRows(rows) {
        var tbody = document.getElementById('pos-policy-table-body');
        if (!tbody) return;
        if (!rows.length) {
            tbody.innerHTML = '<tr><td colspan="13" class="py-10 text-center text-sm text-slate-400">Không có chính sách phù hợp.</td></tr>';
            return;
        }

        tbody.innerHTML = rows.map(function (policy, index) {
            var flags = getPolicyFlags(policy);
            var nameSub = [];
            if (policy.type_label) nameSub.push(policy.type_label);
            if (policy.rule_summary) nameSub.push(policy.rule_summary);
            return '' +
                '<tr class="pos-policy-row' + (activePolicyId === Number(policy.id || 0) ? ' is-active' : '') + '" data-policy-id="' + esc(policy.id) + '">' +
                    '<td class="pos-policy-td text-center font-semibold text-slate-500">' + (index + 1) + '</td>' +
                    '<td class="pos-policy-td"><div class="pos-policy-code">' + esc(policy.code || '—') + '</div></td>' +
                    '<td class="pos-policy-td">' +
                        '<div class="pos-policy-name">' + esc(policy.title || ('Chính sách #' + policy.id)) + '</div>' +
                        (nameSub.length ? '<div class="pos-policy-sub">' + esc(nameSub.join(' · ')) + '</div>' : '') +
                    '</td>' +
                    '<td class="pos-policy-td"><div class="pos-policy-note">' + esc(policy.description || '—') + '</div></td>' +
                    '<td class="pos-policy-td whitespace-nowrap text-slate-600">' + formatDateTime(policy.created_at) + '</td>' +
                    '<td class="pos-policy-td text-slate-700">' + esc(policy.created_by || '—') + '</td>' +
                    '<td class="pos-policy-td text-center">' + tickCell(flags.allowStack) + '</td>' +
                    '<td class="pos-policy-td text-center">' + tickCell(flags.dateEnabled) + '</td>' +
                    '<td class="pos-policy-td text-center">' + tickCell(flags.timeEnabled) + '</td>' +
                    '<td class="pos-policy-td text-center">' + tickCell(flags.weekdayEnabled) + '</td>' +
                    '<td class="pos-policy-td text-right"><span class="pos-policy-money">' + esc(formatMoney(policy.min_order_total)) + '</span></td>' +
                    '<td class="pos-policy-td text-center">' + tickCell(flags.limitedBranches) + '</td>' +
                    '<td class="pos-policy-td text-center">' + tickCell(flags.stopped) + '</td>' +
                '</tr>';
        }).join('');
    }

    function applySearch() {
        var query = normalizeText(document.getElementById('pos-policy-search').value || '');
        filteredPolicies = allPolicies.filter(function (policy) {
            return !query || normalizeText(policy.search_text || '').indexOf(query) >= 0;
        });
        renderRows(filteredPolicies);

        var emptyEl = document.getElementById('pos-policy-empty');
        var tableWrap = document.getElementById('pos-policy-table-wrap');
        if (!filteredPolicies.length) {
            emptyEl.classList.remove('hidden');
            tableWrap.classList.add('hidden');
        } else {
            emptyEl.classList.add('hidden');
            tableWrap.classList.remove('hidden');
        }

        document.getElementById('pos-policy-summary').textContent = filteredPolicies.length.toLocaleString('vi-VN') + ' / ' + allPolicies.length.toLocaleString('vi-VN') + ' CTKM';
    }

    function setPolicies(payload) {
        var data = payload || {};
        allPolicies = Array.isArray(data.policies) ? data.policies : [];
        document.getElementById('pos-policy-store-name').textContent = (data.summary && data.summary.store_name) ? data.summary.store_name : 'Chính sách bán hàng';
        applySearch();
    }

    function renderDetail(policy) {
        var metaEl = document.getElementById('pos-policy-detail-meta');
        var bodyEl = document.getElementById('pos-policy-detail-body');
        var chips = [];
        chips.push('<span class="pos-policy-detail-chip">' + esc(policy.type_label || 'CTKM') + '</span>');
        chips.push('<span class="pos-policy-detail-chip">' + esc(policy.status_label || '—') + '</span>');
        if (policy.schedule_summary) chips.push('<span class="pos-policy-detail-chip">' + esc(policy.schedule_summary) + '</span>');
        if (policy.min_order_total && Number(policy.min_order_total) > 0) chips.push('<span class="pos-policy-detail-chip">Hóa đơn từ ' + esc(formatMoney(policy.min_order_total)) + '</span>');
        metaEl.innerHTML = chips.join('');

        var blocks = Array.isArray(policy.detail_blocks) ? policy.detail_blocks : [];
        bodyEl.innerHTML = blocks.length ? blocks.map(function (block) {
            var items = Array.isArray(block.items) ? block.items : [];
            return '<section class="pos-policy-detail-card">' +
                '<div class="pos-policy-detail-label">' + esc(block.label || 'Chi tiết') + '</div>' +
                '<div class="pos-policy-detail-list">' +
                    items.map(function (item) {
                        return '<div class="pos-policy-detail-item">' + esc(item) + '</div>';
                    }).join('') +
                '</div>' +
            '</section>';
        }).join('') : '<div class="pos-policy-detail-card text-sm text-slate-400">Chưa có dữ liệu chi tiết.</div>';
    }

    function openDetail(policyId) {
        var id = Number(policyId || 0);
        var policy = allPolicies.find(function (item) { return Number(item.id || 0) === id; });
        if (!policy) return;
        activePolicyId = id;
        renderRows(filteredPolicies);
        document.getElementById('pos-policy-detail-code').textContent = policy.code || '';
        document.getElementById('pos-policy-detail-title').textContent = policy.title || ('Chính sách #' + id);
        renderDetail(policy);
        document.getElementById('pos-policy-detail-overlay').classList.remove('hidden');
        var panel = document.getElementById('pos-policy-detail-panel');
        panel.classList.remove('hidden');
        requestAnimationFrame(function () {
            panel.classList.remove('translate-x-full');
        });
    }

    function closeDetail() {
        activePolicyId = 0;
        renderRows(filteredPolicies);
        document.getElementById('pos-policy-detail-overlay').classList.add('hidden');
        var panel = document.getElementById('pos-policy-detail-panel');
        panel.classList.add('translate-x-full');
        setTimeout(function () {
            panel.classList.add('hidden');
        }, 300);
    }

    function loadPolicies() {
        var loadingEl = document.getElementById('pos-policy-loading');
        var emptyEl = document.getElementById('pos-policy-empty');
        loadingEl.classList.remove('hidden');
        emptyEl.classList.add('hidden');

        var body = new FormData();
        body.append('action', 'tgs_pos_get_selling_policies');
        body.append('nonce', nonce);
        body.append('blog_id', window.posCommonConfig && window.posCommonConfig.blogId ? window.posCommonConfig.blogId : '');

        fetch(ajaxUrl, {
            method: 'POST',
            body: body,
            credentials: 'same-origin'
        }).then(function (res) {
            return res.json();
        }).then(function (payload) {
            if (!payload || !payload.success) {
                throw new Error((payload && payload.data && payload.data.message) ? payload.data.message : 'Không tải được dữ liệu');
            }
            setPolicies(payload.data || {});
        }).catch(function (err) {
            document.getElementById('pos-policy-table-wrap').classList.add('hidden');
            emptyEl.textContent = err && err.message ? err.message : 'Có lỗi khi tải danh sách chính sách.';
            emptyEl.classList.remove('hidden');
        }).finally(function () {
            loadingEl.classList.add('hidden');
        });
    }

    document.getElementById('pos-policy-search').addEventListener('input', applySearch);
    document.getElementById('pos-policy-search').addEventListener('keydown', function (event) {
        if (event.key === 'Enter') {
            event.preventDefault();
            applySearch();
        }
    });
    document.getElementById('pos-policy-search-clear').addEventListener('click', function () {
        document.getElementById('pos-policy-search').value = '';
        applySearch();
    });
    document.getElementById('pos-policy-table-body').addEventListener('dblclick', function (event) {
        var row = event.target.closest('.pos-policy-row');
        if (!row) return;
        openDetail(row.getAttribute('data-policy-id'));
    });
    document.getElementById('pos-policy-detail-close').addEventListener('click', closeDetail);
    document.getElementById('pos-policy-detail-overlay').addEventListener('click', closeDetail);

    loadPolicies();
}());
</script>

<?php tgs_pos_layout_footer(); ?>
