(function () {
    'use strict';

    var root = document.getElementById('pos-sales-collection-report');
    if (!root) return;

    var configNode = document.getElementById('pos-sales-collection-config');
    var config = configNode ? JSON.parse(configNode.textContent || '{}') : {};
    var from = document.getElementById('pos-sales-collection-from');
    var to = document.getElementById('pos-sales-collection-to');
    var body = document.getElementById('pos-sales-collection-body');
    var foot = document.getElementById('pos-sales-collection-foot');
    var table = document.getElementById('pos-sales-collection-table');
    var today = config.today || new Date().toISOString().slice(0, 10);

    from.value = today;
    to.value = today;

    function esc(value) {
        var node = document.createElement('span');
        node.textContent = value == null ? '' : String(value);
        return node.innerHTML;
    }

    function number(value) {
        return Number(value || 0).toLocaleString('vi-VN');
    }

    function money(value) {
        return number(value) + ' đ';
    }

    function dateTime(value) {
        if (window.posFormatDateTime) return window.posFormatDateTime(value);
        var match = String(value || '').match(/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2}))?/);
        return match ? match[3] + '/' + match[2] + '/' + match[1] + (match[4] ? ' ' + match[4] + ':' + match[5] : '') : String(value || '');
    }

    function post(values) {
        var form = new FormData();
        form.append('action', 'tgs_pos_sales_collection_report');
        form.append('nonce', config.nonce || '');
        Object.keys(values).forEach(function (key) { form.append(key, values[key]); });
        return fetch(config.ajaxUrl, { method: 'POST', body: form, credentials: 'same-origin' })
            .then(function (response) { return response.json(); })
            .then(function (response) {
                if (!response.success) throw new Error(response.data && response.data.message ? response.data.message : 'Không tải được dữ liệu.');
                return response.data || {};
            });
    }

    function display(value, column) {
        if (column.type === 'money') return value === '' || value == null ? '' : money(value);
        if (column.type === 'date') return dateTime(value);
        return value == null ? '' : String(value);
    }

    function cell(value, type, extraClass) {
        var className = extraClass || '';
        return '<td class="' + className + '" title="' + esc(value) + '">' + esc(value) + '</td>';
    }

    function render(rows) {
        rows = Array.isArray(rows) ? rows : [];
        var columns = config.columns || [];
        var colspan = columns.length + 1;
        if (!rows.length) {
            body.innerHTML = '<tr><td colspan="' + colspan + '" class="px-3 py-8 text-center text-slate-500">Không có dữ liệu.</td></tr>';
            foot.innerHTML = '';
            return;
        }

        body.innerHTML = rows.map(function (row, index) {
            return '<tr>' + cell(index + 1, 'number', 'pos-grid-stt text-right') + columns.map(function (column) {
                var value = display(row[column.key], column);
                var align = column.type === 'money' ? 'text-right' : '';
                return cell(value, column.type, align);
            }).join('') + '</tr>';
        }).join('');

        var totals = rows.reduce(function (sum, row) {
            sum.sale_total += Number(row.sale_total || 0);
            sum.paid_amount += Number(row.paid_amount || 0);
            return sum;
        }, { sale_total: 0, paid_amount: 0 });
        foot.innerHTML = '<tr>' + cell('Tổng: ' + number(rows.length) + ' phiếu', 'text', 'pos-grid-stt') + columns.map(function (column) {
            var value = column.key === 'sale_total' ? money(totals.sale_total)
                : column.key === 'paid_amount' ? money(totals.paid_amount) : '';
            return cell(value, column.type, 'text-right');
        }).join('') + '</tr>';

        if (window.tgsPosSmartGridInit) window.tgsPosSmartGridInit(root);
    }

    function load() {
        body.innerHTML = '<tr><td colspan="17" class="px-3 py-8 text-center text-slate-500">Đang tải dữ liệu...</td></tr>';
        return post({ from: from.value, to: to.value }).then(function (data) {
            render(data.rows || []);
        }).catch(function (error) {
            body.innerHTML = '<tr><td colspan="17" class="px-3 py-8 text-center text-rose-600">' + esc(error.message) + '</td></tr>';
            foot.innerHTML = '';
        });
    }

    document.getElementById('pos-sales-collection-apply').addEventListener('click', load);
    document.getElementById('pos-sales-collection-refresh').addEventListener('click', load);
    document.getElementById('pos-sales-collection-today').addEventListener('click', function () {
        from.value = today;
        to.value = today;
        load();
    });
    load();
}());
