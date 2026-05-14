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

<div class="flex-1 overflow-y-auto p-6 bg-slate-50">
    <div class="flex items-center justify-between mb-5">
        <div>
            <h1 class="text-xl font-bold pos-accent mb-1">Chinh sach ban hang</h1>
            <p class="text-sm text-slate-500">Tong hop cac chinh sach KM dang hoat dong theo cua hang hien tai.</p>
        </div>
        <button id="pos-policy-refresh" class="h-10 px-4 rounded-lg border border-slate-200 bg-white text-sm font-medium text-slate-700 hover:bg-slate-100">
            Lam moi
        </button>
    </div>

    <div class="flex flex-col md:flex-row gap-3 mb-4">
        <div class="flex-1">
            <div class="relative">
                <input id="pos-policy-search" type="text" class="w-full h-11 rounded-lg border border-slate-200 bg-white px-4 pr-24 text-sm text-slate-700 focus:outline-none focus:ring-2 focus:ring-indigo-200" placeholder="Tim theo ten chinh sach, ten qua, ten san pham, SKU...">
                <div class="absolute inset-y-0 right-2 flex items-center gap-2">
                    <button id="pos-policy-search-clear" type="button" class="h-8 px-3 rounded-md border border-slate-200 bg-slate-50 text-xs font-medium text-slate-600 hover:bg-slate-100">Xoa</button>
                    <button id="pos-policy-search-btn" type="button" class="h-8 px-3 rounded-md bg-indigo-600 text-xs font-medium text-white hover:bg-indigo-700">Tim</button>
                </div>
            </div>
        </div>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-3 gap-3 mb-4">
        <div class="rounded-xl bg-white border border-slate-200 p-4 shadow-sm">
            <div class="text-xs text-slate-500 mb-1">Chua ap dung truc tiep</div>
            <div id="pos-policy-count-not-direct" class="text-2xl font-bold text-amber-600">0</div>
        </div>
        <div class="rounded-xl bg-white border border-slate-200 p-4 shadow-sm">
            <div class="text-xs text-slate-500 mb-1">Ap dung toan he thong</div>
            <div id="pos-policy-count-global" class="text-2xl font-bold text-cyan-600">0</div>
        </div>
        <div class="rounded-xl bg-white border border-slate-200 p-4 shadow-sm">
            <div class="text-xs text-slate-500 mb-1">Ap dung cho san pham cu the</div>
            <div id="pos-policy-count-product" class="text-2xl font-bold text-indigo-600">0</div>
        </div>
    </div>

    <div id="pos-policy-loading" class="hidden rounded-lg border border-slate-200 bg-white px-4 py-3 text-sm text-slate-500 mb-4">
        Dang tai danh sach chinh sach...
    </div>

    <div id="pos-policy-empty" class="hidden rounded-lg border border-dashed border-slate-300 bg-white px-4 py-10 text-center text-slate-400 text-sm">
        Khong co chinh sach phu hop.
    </div>

    <div class="space-y-5" id="pos-policy-groups">
        <section>
            <h2 class="text-sm font-semibold text-slate-700 mb-3">Chua ap dung truc tiep voi cua hang</h2>
            <div class="grid grid-cols-1 xl:grid-cols-2 gap-3" id="pos-policy-group-not-direct"></div>
        </section>

        <section>
            <h2 class="text-sm font-semibold text-slate-700 mb-3">Ap dung cho toan he thong</h2>
            <div class="grid grid-cols-1 xl:grid-cols-2 gap-3" id="pos-policy-group-global"></div>
        </section>

        <section>
            <h2 class="text-sm font-semibold text-slate-700 mb-3">Ap dung cho san pham cu the</h2>
            <div class="grid grid-cols-1 xl:grid-cols-2 gap-3" id="pos-policy-group-product-specific"></div>
        </section>
    </div>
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
        if (!v) return 'Khong gioi han';
        var d = new Date(v * 1000);
        if (Number.isNaN(d.getTime())) return 'Khong gioi han';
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
            ? ('SKU ap dung: ' + Number(item.product_count).toLocaleString('vi-VN'))
            : 'SKU ap dung: Toan bo';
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

        var summaryText = item.sku_summary || item.rule_summary || 'Khong co tom tat quy tac';

        return '' +
            '<article class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">' +
                code +
                '<h3 class="text-sm font-semibold text-slate-900 mb-1">' + esc(item.title || ('Chinh sach #' + item.id)) + '</h3>' +
            '<div class="text-xs text-slate-500 mb-2">' + esc(summaryText) + '</div>' +
                '<div class="grid grid-cols-2 gap-2 text-xs text-slate-600">' +
                    '<div><span class="text-slate-400">Tu ngay:</span> <strong>' + esc(formatTs(item.start_date)) + '</strong></div>' +
                    '<div><span class="text-slate-400">Den ngay:</span> <strong>' + esc(formatTs(item.end_date)) + '</strong></div>' +
                    '<div><span class="text-slate-400">Uu tien:</span> <strong>' + esc(String(item.priority || 0)) + '</strong></div>' +
                    '<div><span class="text-slate-400">Auto:</span> <strong>' + (Number(item.auto_apply || 0) === 1 ? 'Co' : 'Khong') + '</strong></div>' +
                '</div>' +
                '<div class="text-xs text-slate-500 mt-2">' + esc(skuText) + '</div>' +
                body +
            '</article>';
    }

    function renderGroup(containerId, items) {
        var container = document.getElementById(containerId);
        if (!container) return;
        if (!Array.isArray(items) || !items.length) {
            container.innerHTML = '<div class="rounded-lg border border-dashed border-slate-300 px-3 py-4 text-xs text-slate-400">Khong co du lieu.</div>';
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
            emptyEl.textContent = query ? 'Khong co chinh sach nao khop voi tu khoa tim kiem.' : 'Khong co chinh sach phu hop.';
            emptyEl.classList.remove('hidden');
        } else {
            emptyEl.classList.add('hidden');
        }
    }

    function setGroups(groups) {
        allGroups = groups || { not_direct: [], global: [], product_specific: [] };
        renderFilteredGroups();
    }

    function loadPolicies() {
        var loadingEl = document.getElementById('pos-policy-loading');
        var emptyEl = document.getElementById('pos-policy-empty');
        loadingEl.classList.remove('hidden');
        emptyEl.classList.add('hidden');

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
            if (!payload || !payload.success) {
                throw new Error((payload && payload.data && payload.data.message) ? payload.data.message : 'Khong tai duoc du lieu');
            }
            var data = payload.data || {};
            var groups = data.groups || {not_direct: [], global: [], product_specific: []};
            setGroups(groups);
        }).catch(function (err) {
            emptyEl.textContent = err && err.message ? err.message : 'Co loi khi tai danh sach chinh sach.';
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
    loadPolicies();
}());
</script>

<?php tgs_pos_layout_footer(); ?>
