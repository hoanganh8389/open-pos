(function () {
    'use strict';

    var config = window.posStockReport || {};
    var table = document.getElementById('pos-stock-table');
    var body = document.getElementById('pos-stock-body');
    var foot = document.getElementById('pos-stock-foot');
    var count = document.getElementById('pos-stock-count');
    var search = document.getElementById('pos-stock-search');
    var columnKeys = ['stt', 'sku', 'name', 'alias', 'qty', 'price', 'amount', 'in_transit', 'max', 'need', 'unit'];

    function number(value) {
        return Number(value || 0).toLocaleString('vi-VN');
    }

    function optionalNumber(value) {
        return value === null || value === undefined ? '-' : number(value);
    }

    function money(value) {
        return number(value) + ' \u0111';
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

    function readColumnWidth(key) {
        var value = getComputedStyle(table).getPropertyValue('--pos-stock-col-' + key).trim();
        var parsed = parseFloat(value);
        return Number.isFinite(parsed) && parsed > 0 ? parsed : 80;
    }

    function syncTableWidth() {
        if (!table) return;
        var width = columnKeys.reduce(function (total, key) {
            return total + readColumnWidth(key);
        }, 0);
        table.style.width = width + 'px';
    }

    function initColumnResize() {
        if (!table || table.dataset.resizable === '1') return;
        table.dataset.resizable = '1';

        table.querySelectorAll('thead th').forEach(function (header, index) {
            var key = columnKeys[index];
            if (!key || header.querySelector('.pos-excel-resizer')) return;

            var resizer = document.createElement('span');
            resizer.className = 'pos-excel-resizer';
            resizer.title = 'K\u00e9o \u0111\u1ec3 \u0111\u1ed5i b\u1ec1 r\u1ed9ng, nh\u1ea5p \u0111\u00fap \u0111\u1ec3 v\u1eeba n\u1ed9i dung';
            header.appendChild(resizer);

            var startX = 0;
            var startWidth = 0;

            function applyWidth(width) {
                var safeWidth = Math.min(Math.max(Math.round(width), key === 'name' ? 80 : 48), 720);
                table.style.setProperty('--pos-stock-col-' + key, safeWidth + 'px');
                syncTableWidth();
            }

            function readWidth() {
                return readColumnWidth(key) || header.getBoundingClientRect().width || 80;
            }

            function move(event) {
                applyWidth(startWidth + event.clientX - startX);
            }

            function stop() {
                resizer.classList.remove('is-dragging');
                document.body.style.cursor = '';
                document.removeEventListener('mousemove', move);
                document.removeEventListener('mouseup', stop);
            }

            resizer.addEventListener('mousedown', function (event) {
                event.preventDefault();
                event.stopPropagation();
                startX = event.clientX;
                startWidth = readWidth();
                resizer.classList.add('is-dragging');
                document.body.style.cursor = 'col-resize';
                document.addEventListener('mousemove', move);
                document.addEventListener('mouseup', stop);
            });

            resizer.addEventListener('dblclick', function (event) {
                event.preventDefault();
                event.stopPropagation();
                var maxWidth = header.scrollWidth + 28;
                table.querySelectorAll('tbody tr').forEach(function (row) {
                    var cellNode = row.children[index];
                    if (cellNode) maxWidth = Math.max(maxWidth, cellNode.scrollWidth + 28);
                });
                table.querySelectorAll('tfoot tr').forEach(function (row) {
                    var cellNode = row.children[index];
                    if (cellNode) maxWidth = Math.max(maxWidth, cellNode.scrollWidth + 28);
                });
                applyWidth(maxWidth);
            });
        });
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
        syncTableWidth();
    }

    function load() {
        body.innerHTML = '<tr><td colspan="11" class="px-3 py-10 text-center text-slate-500">\u0110ang t\u1ea3i d\u1eef li\u1ec7u...</td></tr>';
        var data = new FormData();
        data.append('action', 'tgs_pos_stock_report');
        data.append('nonce', config.nonce || '');
        data.append('search', search.value || '');

        fetch(config.ajaxUrl, { method: 'POST', body: data, credentials: 'same-origin' })
            .then(function (response) { return response.json(); })
            .then(function (result) {
                if (!result.success) throw new Error(result.data && result.data.message ? result.data.message : 'Kh\u00f4ng th\u1ec3 t\u1ea3i b\u00e1o c\u00e1o.');
                render(Array.isArray(result.data.rows) ? result.data.rows : []);
            })
            .catch(function (error) {
                body.innerHTML = '<tr><td colspan="11" class="px-3 py-10 text-center text-rose-600">' + esc(error.message) + '</td></tr>';
                count.textContent = 'L\u1ed7i t\u1ea3i d\u1eef li\u1ec7u';
                foot.classList.add('hidden');
            });
    }

    syncTableWidth();
    initColumnResize();
    window.addEventListener('resize', syncTableWidth);
    document.getElementById('pos-stock-refresh').addEventListener('click', load);
    document.getElementById('pos-stock-search-btn').addEventListener('click', load);
    search.addEventListener('keydown', function (event) { if (event.key === 'Enter') load(); });
    load();
}());
