(function () {
    'use strict';
    var root = document.getElementById('pos-category-sales-report');
    if (!root) return;
    var config = JSON.parse((document.getElementById('pos-category-sales-config') || {}).textContent || '{}');
    var from = document.getElementById('pos-category-sales-from');
    var to = document.getElementById('pos-category-sales-to');
    var display = document.getElementById('pos-category-sales-display');
    var categoryToggle = document.getElementById('pos-category-sales-category-toggle');
    var categoryMenu = document.getElementById('pos-category-sales-category-menu');
    var categorySearch = document.getElementById('pos-category-sales-category-search');
    var tree = document.getElementById('pos-category-sales-category-tree');
    var count = document.getElementById('pos-category-sales-category-count');
    var inlineCategoryPicker = !!root.querySelector('.pos-category-picker--inline');
    var body = document.getElementById('pos-category-sales-body');
    var foot = document.getElementById('pos-category-sales-foot');
    var categories = [];
    var openPaths = {};
    var today = new Date().toISOString().slice(0, 10);
    from.value = today; to.value = today;

    function esc(value) { var el = document.createElement('span'); el.textContent = value == null ? '' : String(value); return el.innerHTML; }
    function num(value) { return Number(value || 0).toLocaleString('vi-VN'); }
    function money(value) { return num(value) + ' đ'; }
    function post(action, values) {
        var fd = new FormData(); fd.append('action', action); fd.append('nonce', config.nonce || '');
        Object.keys(values || {}).forEach(function (key) { fd.append(key, values[key]); });
        return fetch(config.ajaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (r) { if (!r.success) throw new Error((r.data || {}).message || 'Không tải được dữ liệu.'); return r.data || {}; });
    }
    // Tránh crash khi path/name bị undefined/null từ server — trả -1 thay vì throw
    function safeIndexOf(str, needle) { return (typeof str === 'string') ? str.indexOf(needle) : -1; }
    function descendants(path) { return categories.filter(function (item) { return item.path === path || safeIndexOf(item.path, path + '\\') === 0; }).map(function (item) { return item.path; }); }
    function hasChildren(path) { return categories.some(function (item) { return safeIndexOf(item.path, path + '\\') === 0 && item.path !== path; }); }
    function checkboxForPath(path) {
        return Array.prototype.slice.call(tree.querySelectorAll('input[type=checkbox]')).find(function (input) {
            return input.value === path;
        });
    }
    function parentPaths(path) {
        if (typeof path !== 'string') return [];
        var parts = path.split('\\');
        var parents = [];
        for (var index = 1; index < parts.length; index++) parents.push(parts.slice(0, index).join('\\'));
        return parents;
    }
    function checkedPaths() { return Array.prototype.slice.call(tree.querySelectorAll('input[type=checkbox]:checked')).map(function (input) { return input.value; }); }
    function excludedPaths() {
        var selected = checkedPaths();
        return categories.filter(function (item) {
            if (!item || typeof item.path !== 'string') return false;
            var checkbox = checkboxForPath(item.path);
            if (!checkbox || checkbox.checked) return false;
            return selected.some(function (path) { return path !== item.path && safeIndexOf(path, item.path + '\\') !== 0 && (safeIndexOf(item.path, path + '\\') === 0 || item.path === path); });
        }).map(function (item) { return item.path; });
    }
    function renderCategories() {
        categories.forEach(function (item) {
            if (item && item.depth === 0 && typeof item.path === 'string' && openPaths[item.path] === undefined) {
                openPaths[item.path] = true;
            }
        });
        tree.innerHTML = categories.filter(function (item) { return item && typeof item.path === 'string'; }).map(function (item) {
            var expandable = hasChildren(item.path);
            return '<div class="pos-category-tree-row" data-category-path="' + esc(item.path) + '" style="--pos-category-depth:' + item.depth + '">' +
                (expandable ? '<button type="button" class="pos-category-tree-toggle" aria-label="Mở danh mục con">+</button>' : '<span class="pos-category-tree-toggle-spacer"></span>') +
                '<input type="checkbox" value="' + esc(item.path) + '"><span class="pos-category-tree-name" title="' + esc(item.name).replace(/"/g, '&quot;') + '">' + esc(item.name) + '</span></div>';
        }).join('') || '<span class="text-sm text-slate-500">Chưa có danh mục.</span>';
        syncCategoryCount();
        tree.addEventListener('change', function (event) {
            var input = event.target;
            if (!input.matches('input[type=checkbox]')) return;
            descendants(input.value).forEach(function (path) {
                var child = checkboxForPath(path);
                if (child) child.checked = input.checked;
            });
            syncCategoryCount();
        });
        tree.addEventListener('click', function (event) {
            var toggle = event.target.closest('.pos-category-tree-toggle');
            if (!toggle) return;
            event.preventDefault();
            var row = toggle.closest('.pos-category-tree-row');
            var path = row ? row.dataset.categoryPath : '';
            if (!path) return;
            openPaths[path] = !openPaths[path];
            updateTreeVisibility();
        });
        filterCategories();
    }
    function filterCategories() {
        var needle = String(categorySearch.value || '').trim().toLocaleLowerCase('vi-VN');
        updateTreeVisibility(needle);
    }
    function updateTreeVisibility(searchNeedle) {
        var needle = searchNeedle == null ? String(categorySearch.value || '').trim().toLocaleLowerCase('vi-VN') : searchNeedle;
        tree.querySelectorAll('.pos-category-tree-row').forEach(function (row) {
            var path = row.dataset.categoryPath || '';
            var item = categories.find(function (category) { return category.path === path; });
            var text = String(row.querySelector('.pos-category-tree-name') ? row.querySelector('.pos-category-tree-name').textContent : '').toLocaleLowerCase('vi-VN');
            var matches = !needle || text.indexOf(needle) !== -1;
            var visible = matches;
            if (needle) {
                visible = matches || categories.some(function (category) {
                    return safeIndexOf(category.path, path + '\\') === 0 && String(category.name || '').toLocaleLowerCase('vi-VN').indexOf(needle) !== -1;
                }) || parentPaths(path).some(function (parent) {
                    var parentItem = categories.find(function (category) { return category.path === parent; });
                    return parentItem && String(parentItem.name || '').toLocaleLowerCase('vi-VN').indexOf(needle) !== -1;
                });
            } else if (item && item.depth > 0) {
                visible = parentPaths(path).every(function (parent) { return !!openPaths[parent]; });
            }
            row.style.display = visible ? '' : 'none';
            var toggle = row.querySelector('.pos-category-tree-toggle');
            if (toggle) {
                toggle.textContent = openPaths[path] ? '−' : '+';
                toggle.setAttribute('aria-label', openPaths[path] ? 'Đóng danh mục con' : 'Mở danh mục con');
            }
        });
    }
    function syncCategoryCount() {
        var selected = checkedPaths();
        count.textContent = selected.length ? selected.length.toLocaleString('vi-VN') + ' mục đã chọn' : 'Chưa chọn';
        var selectAll = document.getElementById('pos-category-sales-category-all');
        var checkboxes = tree.querySelectorAll('input[type=checkbox]');
        if (selectAll) {
            selectAll.checked = checkboxes.length > 0 && selected.length === checkboxes.length;
            selectAll.indeterminate = selected.length > 0 && selected.length < checkboxes.length;
        }
    }
    function loadCategories() { return post('tgs_pos_category_sales_categories').then(function (data) { categories = data.categories || []; renderCategories(); }); }
    function loadReport() {
        body.innerHTML = '<tr><td colspan="5" class="px-3 py-8 text-center text-slate-500">Đang tải dữ liệu...</td></tr>';
        return post('tgs_pos_category_sales_report', { from: from.value, to: to.value, display: display.value, categories: JSON.stringify(checkedPaths()), excluded: JSON.stringify(excludedPaths()) }).then(function (data) { render(data.rows || []); });
    }

    if (window.TGSPosTabSync) {
        window.TGSPosTabSync.register(loadReport);
    }
    function updateMetricColumns() {
        var showQty = display.value !== 'revenue'; var showRevenue = display.value !== 'qty';
        root.querySelectorAll('.category-col-qty').forEach(function (cell) { cell.style.display = showQty ? '' : 'none'; });
        root.querySelectorAll('.category-col-revenue').forEach(function (cell) { cell.style.display = showRevenue ? '' : 'none'; });
        var filterRow = root.querySelector('.pos-smart-grid-filter-row');
        if (filterRow) {
            [3, 4].forEach(function (index) {
                var cell = filterRow.cells[index];
                if (cell) cell.style.display = index === 3 ? (showQty ? '' : 'none') : (showRevenue ? '' : 'none');
            });
        }
    }
    function render(rows) {
        updateMetricColumns();
        var showQty = display.value !== 'revenue';
        var showRevenue = display.value !== 'qty';
        if (!rows.length) { body.innerHTML = '<tr><td colspan="5" class="px-3 py-8 text-center text-slate-500">Không có dữ liệu.</td></tr>'; foot.innerHTML = ''; return; }
        body.innerHTML = rows.map(function (row, index) { return '<tr><td class="text-right">' + (index + 1) + '</td><td>' + esc(row.sku) + '</td><td>' + esc(row.ten) + '</td><td class="category-col-qty text-right" style="display:' + (showQty ? '' : 'none') + '">' + num(row.qty) + '</td><td class="category-col-revenue text-right" style="display:' + (showRevenue ? '' : 'none') + '">' + money(row.doanh_thu) + '</td></tr>'; }).join('');
        var qty = rows.reduce(function (sum, row) { return sum + Number(row.qty || 0); }, 0); var revenue = rows.reduce(function (sum, row) { return sum + Number(row.doanh_thu || 0); }, 0);
        foot.innerHTML = '<tr><td colspan="3">Tổng: ' + rows.length.toLocaleString('vi-VN') + ' mặt hàng</td><td class="category-col-qty text-right" style="display:' + (showQty ? '' : 'none') + '">' + num(qty) + '</td><td class="category-col-revenue text-right" style="display:' + (showRevenue ? '' : 'none') + '">' + money(revenue) + '</td></tr>';
        if (typeof window.tgsPosSmartGridInit === 'function') window.tgsPosSmartGridInit(root);
    }
    document.getElementById('pos-category-sales-apply').addEventListener('click', loadReport);
    document.getElementById('pos-category-sales-refresh').addEventListener('click', loadReport);
    categoryToggle.addEventListener('click', function (event) {
        event.stopPropagation();
        if (inlineCategoryPicker) return;
        var open = categoryMenu.hidden;
        categoryMenu.hidden = !open;
        categoryToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
    categoryMenu.addEventListener('click', function (event) { event.stopPropagation(); });
    document.addEventListener('click', function () {
        if (inlineCategoryPicker) return;
        categoryMenu.hidden = true;
        categoryToggle.setAttribute('aria-expanded', 'false');
    });
    document.getElementById('pos-category-sales-category-all').addEventListener('change', function (event) {
        var checked = event.target.checked;
        tree.querySelectorAll('input[type=checkbox]').forEach(function (input) { input.checked = checked; });
        syncCategoryCount();
    });
    display.addEventListener('change', updateMetricColumns);
    categorySearch.addEventListener('input', filterCategories);
    loadCategories().then(loadReport).catch(function (error) { body.innerHTML = '<tr><td colspan="5" class="px-3 py-8 text-center text-rose-600">' + esc(error.message) + '</td></tr>'; });
}());
