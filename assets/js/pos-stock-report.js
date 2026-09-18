(function () {
    'use strict';

    var config = window.posStockReport || {};
    var body = document.getElementById('pos-stock-body');
    var foot = document.getElementById('pos-stock-foot');
    var count = document.getElementById('pos-stock-count');
    var groupContainer = document.getElementById('pos-stock-groups');
    var allRows = [];
    var groupOptions = [];
    var selectedGroups = [];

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
            body.innerHTML = '<tr><td colspan="11" class="px-3 py-10 text-center text-slate-500">Kh\u00f4ng c\u00f3 d\u1eef li\u1ec7u t\u1ed3n kho.</td></tr>';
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
            '<td class="px-2 py-1 text-right" title="' + number(totals.qty) + '">' + number(totals.qty) + '</td><td></td>' +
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
                    groups[name] = { name: name, count: 0, order: Number(row.strategic_sort_order) };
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
    }

    function renderGroupFilters() {
        if (!groupContainer) return;
        if (!groupOptions.length) {
            groupContainer.innerHTML = '<span class="text-xs text-slate-500">Chưa có dữ liệu nhóm hàng.</span>';
            return;
        }
        groupContainer.innerHTML = groupOptions.map(function (option, index) {
            var active = selectedGroups.indexOf(option.name) !== -1 ? ' active' : '';
            return '<button type="button" class="pos-group-filter-chip' + active + '" data-group-index="' + index + '">' +
                '<span>' + esc(option.name) + '</span>' +
                '<span class="pos-group-filter-count">' + number(option.count) + '</span>' +
                '</button>';
        }).join('');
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
        body.innerHTML = '<tr><td colspan="11" class="px-3 py-10 text-center text-slate-500">\u0110ang t\u1ea3i d\u1eef li\u1ec7u...</td></tr>';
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
                body.innerHTML = '<tr><td colspan="11" class="px-3 py-10 text-center text-rose-600">' + esc(error.message) + '</td></tr>';
                count.textContent = 'L\u1ed7i t\u1ea3i d\u1eef li\u1ec7u';
                foot.classList.add('hidden');
            });
    }

    document.getElementById('pos-stock-refresh').addEventListener('click', load);
    groupContainer.addEventListener('click', function (event) {
        var button = event.target.closest('[data-group-index]');
        if (!button || !groupContainer.contains(button)) return;
        var option = groupOptions[Number(button.dataset.groupIndex)];
        if (!option) return;
        var selectedIndex = selectedGroups.indexOf(option.name);
        if (selectedIndex === -1) selectedGroups.push(option.name);
        else selectedGroups.splice(selectedIndex, 1);
        renderGroupFilters();
        applyFilters();
    });
    load();
}());
