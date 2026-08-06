<?php
/**
 * POS Selling Policies Page
 */
if (!defined('ABSPATH')) {
    exit;
}

include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-sidebar.php';
include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-layout-common.php';

$nonce = wp_create_nonce('tmd_pos_nonce');
$topbar_actions = '
<div class="pos-table-tools" data-pos-excel-tools="1" data-table-id="pos-policy-table" data-export-filename="chinh-sach-ban-hang">
    <button type="button" class="pos-btn pos-btn-sm pos-btn-primary pos-excel-export-btn">Xuất Excel</button>
</div>';

tgs_pos_layout_header('POS Selling Policies', 'selling_policies');
?>

<div class="pos-page-shell pos-policy-sheet">
    <?php tgs_pos_render_page_topbar('Chính sách bán hàng', $topbar_actions); ?>

    <div class="mb-3 flex flex-col gap-3 xl:flex-row xl:items-center xl:justify-between">
        <div class="min-w-0 flex-1">
            <div class="relative">
                <input id="pos-policy-search" type="text" class="pos-filter-input mt-0 h-10 bg-white pr-12"
                    placeholder="Tìm theo mã CTKM, tên chương trình, ghi chú, SKU, chi nhánh...">
                <button id="pos-policy-search-clear" type="button"
                    class="absolute right-2 top-1.5 inline-flex h-7 w-7 -translate-y-1/2 items-center justify-center rounded border border-slate-200 bg-white text-sm text-slate-400 transition hover:border-slate-300 hover:text-slate-700">×</button>
            </div>
        </div>
        <div class="flex flex-wrap items-center gap-2 text-xs text-slate-500">
            <span id="pos-policy-store-name"
                class="rounded-full bg-slate-100 px-3 py-2 font-semibold text-slate-700">Đang tải cửa hàng...</span>
            <span id="pos-policy-summary" class="rounded-full bg-cyan-50 px-3 py-2 font-medium text-cyan-700">0
                CTKM</span>
        </div>
    </div>

    <div id="pos-policy-loading"
        class="hidden rounded-2xl border border-slate-200 bg-white px-4 py-3 text-sm text-slate-500">
        Đang tải danh sách chính sách...
    </div>

    <div id="pos-policy-empty"
        class="hidden rounded-2xl border border-dashed border-slate-300 bg-white px-6 py-12 text-center text-sm text-slate-400">
        Không có chính sách phù hợp.
    </div>

    <div id="pos-policy-table-wrap" class="overflow-hidden rounded-2xl border border-slate-300 bg-white shadow-sm">
        <div class="overflow-x-auto pos-table-scroll-frame">
            <table id="pos-policy-table" class="w-full min-w-[1440px] text-sm">
                <thead class="bg-slate-100 text-slate-700">
                    <tr>
                        <th class="pos-policy-th w-14">STT</th>
                        <th class="pos-policy-th min-w-[120px]">Mã CKTM</th>
                        <th class="pos-policy-th min-w-[280px]">Tên CTKM</th>
                        <th class="pos-policy-th min-w-[260px]">Ghi chú</th>
                        <th class="pos-policy-th w-[92px] text-center">Áp dụng đồng thời</th>
                        <th class="pos-policy-th w-[92px] text-center">Áp dụng theo ngày</th>
                        <th class="pos-policy-th w-[92px] text-center">Áp dụng theo giờ</th>
                        <th class="pos-policy-th w-[92px] text-center">Chỉ áp dụng vào</th>
                        <th class="pos-policy-th min-w-[140px] text-right">Áp dụng cho hóa đơn từ</th>
                        <th class="pos-policy-th w-[120px] text-center">Chỉ áp dụng một số CN</th>
                        <th class="pos-policy-th w-[84px] text-center">Hủy/dừng</th>
                    </tr>
                </thead>
                <tbody id="pos-policy-table-body"></tbody>
            </table>
        </div>
    </div>
</div>

<div id="pos-policy-detail-overlay" class="pos-policy-detail-overlay fixed inset-0"></div>
<div id="pos-policy-detail-panel"
    class="pos-policy-detail-panel fixed right-0 top-0 hidden overflow-hidden bg-white shadow-2xl">
    <div class="flex h-full flex-col">
        <div class="border-b border-slate-200 px-5 py-3">
            <div class="flex items-start justify-between gap-4">
                <div class="min-w-0">
                    <div id="pos-policy-detail-code"
                        class="text-[11px] font-semibold uppercase tracking-[0.14em] text-cyan-600"></div>
                    <h2 id="pos-policy-detail-title" class="mt-1 text-base font-bold leading-5 text-slate-900"></h2>
                    <div id="pos-policy-detail-meta" class="mt-2 flex flex-wrap gap-2"></div>
                </div>
                <button id="pos-policy-detail-close" type="button"
                    class="inline-flex h-8 w-8 items-center justify-center rounded-full text-lg text-slate-400 transition hover:bg-slate-100 hover:text-slate-700">×</button>
            </div>
        </div>
        <div id="pos-policy-detail-body" class="flex-1 overflow-y-auto bg-slate-50 px-4 py-4"></div>
    </div>
</div>

<style>
.pos-policy-sheet .pos-policy-th {
    position: sticky;
    top: 0;
    z-index: 1;
    padding: 8px 7px;
    border-right: 1px solid #cbd5e1;
    border-bottom: 2px solid #94a3b8;
    text-align: left;
    font-size: 10px;
    font-weight: 700;
    letter-spacing: 0.06em;
    text-transform: uppercase;
    white-space: nowrap;
}

.pos-policy-sheet .pos-policy-th:first-child {
    border-left: 1px solid #cbd5e1;
}

.pos-policy-detail-overlay {
    z-index: 2147483645;
    background: rgba(15, 23, 42, 0.45);
    backdrop-filter: blur(2px);
    opacity: 0;
    visibility: hidden;
    pointer-events: none;
    transition: opacity .3s ease, visibility .3s ease;
}

.pos-policy-detail-overlay.is-open {
    opacity: 1;
    visibility: visible;
    pointer-events: auto;
}

.pos-policy-detail-panel {
    z-index: 2147483646;
    width: 88vw;
    max-width: 88vw;
    height: 100vh;
    transform: translateX(100%);
    transition: transform .3s ease;
    will-change: transform;
}

.pos-policy-detail-panel.is-open {
    transform: translateX(0);
}

.pos-policy-sheet #pos-policy-table {
    border-collapse: separate;
    border-spacing: 0;
    background: #fff;
}

.pos-policy-sheet #pos-policy-table tbody tr:nth-child(even) td {
    background: #f8fbff;
}

.pos-policy-sheet #pos-policy-table tbody tr:hover td,
.pos-policy-sheet #pos-policy-table tbody tr.is-active td {
    background: #e0f0ff;
}

.pos-policy-sheet .pos-policy-td {
    border-right: 1px solid #d7e0ea;
    border-bottom: 1px solid #d7e0ea;
    padding: 6px 7px;
    vertical-align: middle;
    line-height: 1.2;
}

.pos-policy-sheet #pos-policy-table tbody tr td:first-child {
    border-left: 1px solid #d7e0ea;
}

.pos-policy-sheet .pos-policy-code {
    color: #0f4c81;
    font-weight: 700;
    font-size: 12px;
}

.pos-policy-sheet .pos-policy-name {
    color: #0f172a;
    font-weight: 600;
    font-size: 12px;
    line-height: 1.2;
}

.pos-policy-sheet .pos-policy-note {
    color: #475569;
    font-size: 12px;
    line-height: 1.2;
}

.pos-policy-sheet .pos-policy-check {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 15px;
    height: 15px;
    border-radius: 3px;
    border: 1px solid #bfd2e6;
    background: #fff;
    color: transparent;
    font-size: 10px;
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
    font-size: 12px;
}

.pos-policy-detail-chip {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    border-radius: 999px;
    border: 1px solid #dbe4ee;
    background: #fff;
    padding: 4px 9px;
    font-size: 11px;
    color: #475569;
}

.pos-policy-detail-section+.pos-policy-detail-section {
    margin-top: 12px;
}

.pos-policy-detail-label {
    margin-bottom: 6px;
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 0.05em;
    text-transform: uppercase;
    color: #64748b;
}

.pos-policy-detail-table-wrap {
    overflow: auto;
    max-height: 68vh;
    border: 1px solid #cbd5e1;
    background: #fff;
}

.pos-policy-detail-table {
    width: 100%;
    min-width: 900px;
    border-collapse: separate;
    border-spacing: 0;
    font-size: 12px;
}

.pos-policy-detail-table thead th {
    position: sticky;
    top: 0;
    z-index: 1;
    background: #e2e8f0;
    color: #334155;
    border-right: 1px solid #cbd5e1;
    border-bottom: 1px solid #94a3b8;
    padding: 6px 7px;
    white-space: nowrap;
    text-align: left;
    font-size: 10px;
    text-transform: uppercase;
    letter-spacing: 0.05em;
}

.pos-policy-detail-table thead th:first-child,
.pos-policy-detail-table tbody td:first-child {
    border-left: 1px solid #cbd5e1;
}

.pos-policy-detail-table tbody td {
    border-right: 1px solid #d7e0ea;
    border-bottom: 1px solid #d7e0ea;
    padding: 5px 7px;
    white-space: nowrap;
    vertical-align: top;
    line-height: 1.2;
}

.pos-policy-detail-table tbody tr:nth-child(even) td {
    background: #f8fafc;
}

.pos-policy-detail-empty {
    border: 1px dashed #cbd5e1;
    background: #fff;
    padding: 14px;
    font-size: 12px;
    color: #94a3b8;
}
</style>

<script>
(function() {
    var ajaxUrl = '<?php echo esc_js(admin_url('admin-ajax.php')); ?>';
    var nonce = '<?php echo esc_js($nonce); ?>';
    var allPolicies = [];
    var filteredPolicies = [];
    var activePolicyId = 0;

    function repairText(text) {
        var value = String(text == null ? '' : text);
        if (!value) return '';
        if (!/[ÃÂÄÅÆÇÈÉÊËÌÍÎÏÐÑÒÓÔÕÖØÙÚÛÜÝÞßâ]/.test(value)) {
            return value;
        }
        try {
            return decodeURIComponent(escape(value));
        } catch (error) {
            return value;
        }
    }

    function normalizeText(text) {
        return repairText(text)
            .toLowerCase()
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .replace(/\s+/g, ' ')
            .trim();
    }

    function esc(text) {
        return repairText(text)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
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
            tbody.innerHTML =
                '<tr><td colspan="11" class="py-10 text-center text-sm text-slate-400">Không có chính sách phù hợp.</td></tr>';
            return;
        }

        tbody.innerHTML = rows.map(function(policy, index) {
            var flags = getPolicyFlags(policy);
            return '' +
                '<tr class="pos-policy-row' + (activePolicyId === Number(policy.id || 0) ? ' is-active' :
                    '') + '" data-policy-id="' + esc(policy.id) + '">' +
                '<td class="pos-policy-td text-center font-semibold text-slate-500">' + (index + 1) +
                '</td>' +
                '<td class="pos-policy-td"><div class="pos-policy-code">' + esc(policy.code || '—') +
                '</div></td>' +
                '<td class="pos-policy-td"><div class="pos-policy-name">' + esc(policy.title || (
                    'Chính sách #' + policy.id)) + '</div></td>' +
                '<td class="pos-policy-td"><div class="pos-policy-note">' + esc(policy.description || '—') +
                '</div></td>' +
                '<td class="pos-policy-td text-center">' + tickCell(flags.allowStack) + '</td>' +
                '<td class="pos-policy-td text-center">' + tickCell(flags.dateEnabled) + '</td>' +
                '<td class="pos-policy-td text-center">' + tickCell(flags.timeEnabled) + '</td>' +
                '<td class="pos-policy-td text-center">' + tickCell(flags.weekdayEnabled) + '</td>' +
                '<td class="pos-policy-td text-right"><span class="pos-policy-money">' + esc(formatMoney(
                    policy.min_order_total)) + '</span></td>' +
                '<td class="pos-policy-td text-center">' + tickCell(flags.limitedBranches) + '</td>' +
                '<td class="pos-policy-td text-center">' + tickCell(flags.stopped) + '</td>' +
                '</tr>';
        }).join('');
    }

    function applySearch() {
        var query = normalizeText(document.getElementById('pos-policy-search').value || '');
        filteredPolicies = allPolicies.filter(function(policy) {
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

        document.getElementById('pos-policy-summary').textContent = filteredPolicies.length.toLocaleString(
            'vi-VN') + ' CTKM hoạt động';
    }

    function setPolicies(payload) {
        var data = payload || {};
        allPolicies = Array.isArray(data.policies) ? data.policies : [];
        document.getElementById('pos-policy-store-name').textContent = repairText((data.summary && data.summary
            .store_name) ? data.summary.store_name : 'Chính sách bán hàng');
        applySearch();
    }

    function renderDetailTables(policy) {
        var tables = Array.isArray(policy.detail_tables) ? policy.detail_tables : [];
        if (!tables.length) {
            return '<div class="pos-policy-detail-empty">Chưa có dữ liệu chi tiết.</div>';
        }

        return tables.map(function(table) {
            var columns = Array.isArray(table.columns) ? table.columns : [];
            var rows = Array.isArray(table.rows) ? table.rows : [];
            return '' +
                '<section class="pos-policy-detail-section">' +
                '<div class="pos-policy-detail-label">' + esc(table.label || 'Chi tiết') + '</div>' +
                '<div class="pos-policy-detail-table-wrap">' +
                '<table class="pos-policy-detail-table">' +
                '<thead><tr>' + columns.map(function(column) {
                    return '<th>' + esc(column) + '</th>';
                }).join('') + '</tr></thead>' +
                '<tbody>' + rows.map(function(row) {
                    var cells = Array.isArray(row) ? row : [];
                    return '<tr>' + cells.map(function(cell) {
                        var text = String(cell == null ? '' : cell);
                        if (text.indexOf('##GROUP##') === 0) {
                            return '<td colspan="' + columns.length +
                                '" class="bg-sky-50 font-semibold text-sky-700">Nhóm ' + esc(
                                    text.replace('##GROUP##', '')) + '</td>';
                        }
                        return '<td>' + esc(text) + '</td>';
                    }).join('') + '</tr>';
                }).join('') + '</tbody>' +
                '</table>' +
                '</div>' +
                '</section>';
        }).join('');
    }

    function renderDetail(policy) {
        var metaEl = document.getElementById('pos-policy-detail-meta');
        var bodyEl = document.getElementById('pos-policy-detail-body');
        var chips = [];
        chips.push('<span class="pos-policy-detail-chip">' + esc(policy.type_label || 'CTKM') + '</span>');
        if (policy.schedule_summary) {
            chips.push('<span class="pos-policy-detail-chip">' + esc(policy.schedule_summary) + '</span>');
        }
        if (policy.min_order_total && Number(policy.min_order_total) > 0) {
            chips.push('<span class="pos-policy-detail-chip">Hóa đơn từ ' + esc(formatMoney(policy
                .min_order_total)) + '</span>');
        }
        if (Array.isArray(policy.branch_names) && policy.branch_names.length) {
            chips.push('<span class="pos-policy-detail-chip">' + esc(policy.branch_names.join(', ')) + '</span>');
        }
        metaEl.innerHTML = chips.join('');
        bodyEl.innerHTML = renderDetailTables(policy);
    }

    function openDetail(policyId) {
        var id = Number(policyId || 0);
        var policy = allPolicies.find(function(item) {
            return Number(item.id || 0) === id;
        });
        if (!policy) return;
        activePolicyId = id;
        renderRows(filteredPolicies);
        document.getElementById('pos-policy-detail-code').textContent = repairText(policy.code || '');
        document.getElementById('pos-policy-detail-title').textContent = repairText(policy.title || (
            'Chính sách #' + id));
        renderDetail(policy);
        document.getElementById('pos-policy-detail-overlay').classList.add('is-open');
        var panel = document.getElementById('pos-policy-detail-panel');
        panel.classList.remove('hidden');
        panel.classList.remove('is-open');
        void panel.offsetWidth;
        requestAnimationFrame(function() {
            panel.classList.add('is-open');
        });
    }

    function closeDetail() {
        activePolicyId = 0;
        renderRows(filteredPolicies);
        document.getElementById('pos-policy-detail-overlay').classList.remove('is-open');
        var panel = document.getElementById('pos-policy-detail-panel');
        panel.classList.remove('is-open');
        setTimeout(function() {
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
        body.append('blog_id', window.posCommonConfig && window.posCommonConfig.blogId ? window.posCommonConfig
            .blogId : '');

        fetch(ajaxUrl, {
            method: 'POST',
            body: body,
            credentials: 'same-origin'
        }).then(function(res) {
            return res.json();
        }).then(function(payload) {
            if (!payload || !payload.success) {
                throw new Error((payload && payload.data && payload.data.message) ? payload.data.message :
                    'Không tải được dữ liệu');
            }
            setPolicies(payload.data || {});
        }).catch(function(err) {
            document.getElementById('pos-policy-table-wrap').classList.add('hidden');
            emptyEl.textContent = err && err.message ? repairText(err.message) :
                'Có lỗi khi tải danh sách chính sách.';
            emptyEl.classList.remove('hidden');
        }).finally(function() {
            loadingEl.classList.add('hidden');
        });
    }

    document.getElementById('pos-policy-search').addEventListener('input', applySearch);
    document.getElementById('pos-policy-search').addEventListener('keydown', function(event) {
        if (event.key === 'Enter') {
            event.preventDefault();
            applySearch();
        }
    });
    document.getElementById('pos-policy-search-clear').addEventListener('click', function() {
        document.getElementById('pos-policy-search').value = '';
        applySearch();
    });
    document.getElementById('pos-policy-table-body').addEventListener('dblclick', function(event) {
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