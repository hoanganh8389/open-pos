(function () {
    'use strict';

    var config = window.posStockReport || {};
    var body = document.getElementById('pos-stock-body');
    var foot = document.getElementById('pos-stock-foot');
    var count = document.getElementById('pos-stock-count');
    var groupContainer = document.getElementById('pos-stock-groups');
    var groupSearch = document.getElementById('pos-stock-groups-search');
    var groupSelectedCount = document.getElementById('pos-stock-groups-selected-count');
    var groupSelectAll = document.getElementById('pos-stock-groups-select-all');
    var allRows = [];
    var groupOptions = [];
    var selectedGroups = [];
    var groupTree = {};
    var openedGroups = { root: true };

    function initStockViewControls() {
        var main = document.querySelector('.pos-stock-report');
        var workspace = main ? main.querySelector('.pos-stock-workspace') : null;
        var toggle = document.getElementById('pos-stock-filter-toggle');
        if (!main || !workspace) return;

        var collapsed = false;
        try { collapsed = window.localStorage.getItem('tgs_pos_stock_filter_collapsed') === '1'; } catch (error) { /* storage có thể bị chặn */ }

        function setCollapsed(value) {
            collapsed = !!value;
            workspace.classList.toggle('is-filter-collapsed', collapsed);
            if (!toggle) return;
            toggle.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
            toggle.title = collapsed ? 'Mở tiêu chí tìm kiếm' : 'Thu gọn tiêu chí tìm kiếm';
        }

        setCollapsed(collapsed);
        if (toggle) {
            toggle.addEventListener('click', function () {
                setCollapsed(!collapsed);
                try { window.localStorage.setItem('tgs_pos_stock_filter_collapsed', collapsed ? '1' : '0'); } catch (error) { /* storage có thể bị chặn */ }
            });
        }

        window.setTimeout(function () {
            var table = document.getElementById('pos-stock-table');
            if (!table || !table.tHead || !table.tHead.rows.length) return;
            var headers = table.tHead.rows[0].cells;

            function syncFrozenOffsets() {
                if (!headers[0] || !headers[1]) return;
                main.style.setProperty('--pos-stock-freeze-stt', headers[0].getBoundingClientRect().width + 'px');
                main.style.setProperty('--pos-stock-freeze-sku', headers[1].getBoundingClientRect().width + 'px');
            }

            syncFrozenOffsets();
            if (window.ResizeObserver) {
                var observer = new ResizeObserver(syncFrozenOffsets);
                observer.observe(headers[0]);
                observer.observe(headers[1]);
            } else {
                window.addEventListener('resize', syncFrozenOffsets);
            }
        }, 0);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () { window.setTimeout(initStockViewControls, 0); });
    } else {
        initStockViewControls();
    }

    function number(value) {
        return Number(value || 0).toLocaleString('vi-VN');
    }

    function optionalNumber(value) {
        return value === null || value === undefined ? '-' : number(value);
    }

    function money(value) {
        return number(value) + ' \u0111';
    }

    function normalize(value) {
        return String(value || '').toLocaleLowerCase('vi-VN').trim();
    }

    function esc(value) {
        var node = document.createElement('span');
        node.textContent = value === null || value === undefined ? '' : String(value);
        return node.innerHTML;
    }

    function cell(key, value, classes) {
        return '<td data-stock-key="' + key + '" class="px-2 py-1 ' + (classes || '') + '" title="' + esc(value) + '">' + esc(value) + '</td>';
    }

    function numberCell(key, value, classes) {
        var text = number(value);
        return cell(key, text, 'text-right ' + (classes || ''));
    }

    function optionalNumberCell(key, value, classes) {
        var text = optionalNumber(value);
        return cell(key, text, 'text-right ' + (classes || ''));
    }

    function moneyCell(key, value, classes) {
        var text = money(value);
        return cell(key, text, 'text-right ' + (classes || ''));
    }

    function render(rows) {
        count.textContent = rows.length.toLocaleString('vi-VN') + ' m\u1eb7t h\u00e0ng';
        if (!rows.length) {
            body.innerHTML = '<tr><td colspan="12" class="px-3 py-10 text-center text-slate-500">Kh\u00f4ng c\u00f3 d\u1eef li\u1ec7u t\u1ed3n kho.</td></tr>';
            foot.classList.add('hidden');
            return;
        }

        var totals = { qty: 0, amount: 0, transit: 0, max: 0, need: 0 };
        body.innerHTML = rows.map(function (row, rowIndex) {
            totals.qty += Number(row.qty || 0);
            totals.amount += Number(row.amount || 0);
            totals.transit += Number(row.in_transit || 0);
            totals.max += Number(row.max || 0);
            totals.need += Number(row.need || 0);
            var needClass = Number(row.need || 0) < 0 ? 'stock-negative' : '';

            return '<tr>' +
                cell('stt', (rowIndex + 1).toLocaleString('vi-VN'), 'text-right text-slate-500') +
                cell('sku', row.sku, 'font-medium text-slate-900') +
                cell('name', row.name) +
                cell('alias', row.alias, 'text-slate-500') +
                numberCell('qty', row.qty, 'font-semibold') +
                cell('sale_qty', row.sale_qty_text || '', 'font-semibold text-indigo-700') +
                moneyCell('price', row.price) +
                moneyCell('amount', row.amount) +
                numberCell('in_transit', row.in_transit) +
                optionalNumberCell('max', row.max) +
                optionalNumberCell('need', row.need, needClass) +
                cell('unit', row.unit) +
                '</tr>';
        }).join('');

        foot.innerHTML = '<tr>' +
            '<td colspan="4" class="px-2 py-1" title="T\u1ed5ng c\u1ed9ng">T\u1ed5ng c\u1ed9ng</td>' +
            '<td class="px-2 py-1 text-right" title="' + number(totals.qty) + '">' + number(totals.qty) + '</td><td></td><td></td>' +
            '<td class="px-2 py-1 text-right" title="' + money(totals.amount) + '">' + money(totals.amount) + '</td>' +
            '<td class="px-2 py-1 text-right" title="' + number(totals.transit) + '">' + number(totals.transit) + '</td>' +
            '<td class="px-2 py-1 text-right" title="' + number(totals.max) + '">' + number(totals.max) + '</td>' +
            '<td class="px-2 py-1 text-right" title="' + number(totals.need) + '">' + number(totals.need) + '</td><td></td></tr>';
        foot.classList.remove('hidden');
    }

    function buildGroupOptions(rows) {
        var groups = {};
        rows.forEach(function (row) {
            (Array.isArray(row.strategic_groups) ? row.strategic_groups : []).forEach(function (name) {
                if (!name) return;
                if (!groups[name]) {
                    groups[name] = { name: name, path: String(row.strategic_group_path || ''), count: 0, order: Number(row.strategic_sort_order) };
                }
                groups[name].count += 1;
                groups[name].order = Math.min(groups[name].order, Number(row.strategic_sort_order));
            });
        });
        groupOptions = Object.keys(groups).map(function (name) { return groups[name]; }).sort(function (left, right) {
            var leftOrder = Number.isFinite(left.order) ? left.order : Number.MAX_SAFE_INTEGER;
            var rightOrder = Number.isFinite(right.order) ? right.order : Number.MAX_SAFE_INTEGER;
            return leftOrder === rightOrder ? left.name.localeCompare(right.name, 'vi') : leftOrder - rightOrder;
        });
        selectedGroups = selectedGroups.filter(function (name) {
            return groupOptions.some(function (option) { return option.name === name; });
        });
        buildGroupTree();
    }

    function groupPathSegments(path, leafName) {
        var segments = String(path || '').split(/[\\/]+/).map(function (item) { return item.trim(); }).filter(Boolean);
        if (segments.length && normalize(segments[segments.length - 1]) === normalize(leafName)) segments.pop();
        return segments;
    }

    function buildGroupTree() {
        groupTree = { root: { key: 'root', label: 'Nhóm hàng', depth: 0, children: [], optionIndexes: [] } };
        groupOptions.forEach(function (option, index) {
            var parentKey = 'root', parts = groupPathSegments(option.path, option.name);
            parts.forEach(function (part, depth) {
                var key = parentKey + '\\' + normalize(part);
                if (!groupTree[key]) {
                    groupTree[key] = { key: key, label: part, depth: depth + 1, children: [], optionIndexes: [] };
                    groupTree[parentKey].children.push(key);
                }
                parentKey = key;
            });
            var leafKey = parentKey + '\\@' + index;
            groupTree[leafKey] = { key: leafKey, label: option.name, depth: parts.length + 1, children: [], optionIndexes: [index] };
            groupTree[parentKey].children.push(leafKey);
        });
        Object.keys(groupTree).forEach(function (key) {
            var node = groupTree[key];
            if (node.children.length && openedGroups[key] === undefined && node.depth <= 1) openedGroups[key] = true;
        });
    }

    function nodeOptionIndexes(key) {
        var node = groupTree[key];
        if (!node) return [];
        return node.optionIndexes.concat.apply(node.optionIndexes.slice(), node.children.map(nodeOptionIndexes));
    }

    function nodeMatches(key, needle) {
        var node = groupTree[key];
        return !needle || normalize(node.label).indexOf(needle) !== -1 || node.children.some(function (child) { return nodeMatches(child, needle); });
    }

    function nodeCheckedState(key) {
        var indexes = nodeOptionIndexes(key);
        var checked = indexes.filter(function (index) { return selectedGroups.indexOf(groupOptions[index].name) !== -1; }).length;
        return { checked: indexes.length > 0 && checked === indexes.length, partial: checked > 0 && checked < indexes.length };
    }

    function renderGroupFilters() {
        if (!groupContainer) return;
        if (!groupOptions.length) {
            groupContainer.innerHTML = '<span class="text-xs text-slate-500">Chưa có dữ liệu nhóm hàng.</span>';
            syncGroupSelectionSummary();
            return;
        }
        var needle = normalize(groupSearch ? groupSearch.value : '');
        function renderNode(key, ancestorVisible) {
            var node = groupTree[key], expandable = node.children.length > 0, state = nodeCheckedState(key);
            var visible = ancestorVisible && nodeMatches(key, needle);
            var childrenVisible = !needle ? !!openedGroups[key] : true;
            var html = '<div class="pos-group-filter-row' + (state.checked ? ' active' : '') + '" data-group-node="' + esc(key) + '" style="--pos-group-depth:' + node.depth + ';display:' + (visible ? '' : 'none') + '">' +
                (expandable ? '<button type="button" class="pos-group-filter-toggle" aria-label="Mở hoặc thu gọn nhóm">' + (openedGroups[key] || needle ? '−' : '+') + '</button>' : '<span class="pos-group-filter-toggle-spacer"></span>') +
                '<span class="pos-group-filter-name">' + esc(node.label) + '</span>' +
                '<input type="checkbox"' + (state.checked ? ' checked' : '') + (state.partial ? ' data-indeterminate="1"' : '') + ' aria-label="Chọn nhóm ' + esc(node.label) + '"></div>';
            return html + node.children.map(function (child) { return renderNode(child, visible && childrenVisible); }).join('');
        }
        groupContainer.innerHTML = renderNode('root', true);
        groupContainer.querySelectorAll('input[data-indeterminate="1"]').forEach(function (input) { input.indeterminate = true; });
        syncGroupSelectionSummary();
    }

    function syncGroupSelectionSummary() {
        var selectedCount = selectedGroups.length;
        if (groupSelectedCount) groupSelectedCount.textContent = selectedCount ? number(selectedCount) + ' mục đã chọn' : 'Chưa chọn';
        if (groupSelectAll) {
            groupSelectAll.checked = groupOptions.length > 0 && selectedCount === groupOptions.length;
            groupSelectAll.indeterminate = selectedCount > 0 && selectedCount < groupOptions.length;
        }
    }

    function applyFilters() {
        var rows = allRows.filter(function (row) {
            var rowGroups = Array.isArray(row.strategic_groups) ? row.strategic_groups : [];
            if (selectedGroups.length && !rowGroups.some(function (name) { return selectedGroups.indexOf(name) !== -1; })) {
                return false;
            }
            return true;
        });
        render(rows);
    }

    function load() {
        body.innerHTML = '<tr><td colspan="12" class="px-3 py-10 text-center text-slate-500">\u0110ang t\u1ea3i d\u1eef li\u1ec7u...</td></tr>';
        var data = new FormData();
        data.append('action', 'tgs_pos_stock_report');
        data.append('nonce', config.nonce || '');

        fetch(config.ajaxUrl, { method: 'POST', body: data, credentials: 'same-origin' })
            .then(function (response) { return response.json(); })
            .then(function (result) {
                if (!result.success) throw new Error(result.data && result.data.message ? result.data.message : 'Kh\u00f4ng th\u1ec3 t\u1ea3i b\u00e1o c\u00e1o.');
                allRows = Array.isArray(result.data.rows) ? result.data.rows : [];
                buildGroupOptions(allRows);
                renderGroupFilters();
                applyFilters();
            })
            .catch(function (error) {
                body.innerHTML = '<tr><td colspan="12" class="px-3 py-10 text-center text-rose-600">' + esc(error.message) + '</td></tr>';
                count.textContent = 'L\u1ed7i t\u1ea3i d\u1eef li\u1ec7u';
                foot.classList.add('hidden');
            });
    }

    document.getElementById('pos-stock-refresh').addEventListener('click', load);
    groupContainer.addEventListener('change', function (event) {
        var row = event.target.closest('[data-group-node]');
        if (!row || !groupContainer.contains(row)) return;
        var indexes = nodeOptionIndexes(row.dataset.groupNode);
        var names = indexes.map(function (index) { return groupOptions[index].name; });
        selectedGroups = event.target.checked ? Array.from(new Set(selectedGroups.concat(names))) : selectedGroups.filter(function (name) { return names.indexOf(name) === -1; });
        renderGroupFilters();
        applyFilters();
    });
    groupContainer.addEventListener('click', function (event) {
        var toggle = event.target.closest('.pos-group-filter-toggle');
        if (!toggle || !groupContainer.contains(toggle)) return;
        var row = toggle.closest('[data-group-node]');
        if (!row) return;
        var key = row.dataset.groupNode;
        openedGroups[key] = !openedGroups[key];
        renderGroupFilters();
    });
    if (groupSearch) groupSearch.addEventListener('input', renderGroupFilters);
    if (groupSelectAll) groupSelectAll.addEventListener('change', function () {
        selectedGroups = groupSelectAll.checked ? groupOptions.map(function (option) { return option.name; }) : [];
        renderGroupFilters();
        applyFilters();
    });
    load();
}());
