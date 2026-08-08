(function () {
    'use strict';

    var config = window.posStockReport || {};
    var body = document.getElementById('pos-stock-body');
    var foot = document.getElementById('pos-stock-foot');
    var count = document.getElementById('pos-stock-count');
    var search = document.getElementById('pos-stock-search');

    function number(value) {
        return Number(value || 0).toLocaleString('vi-VN');
    }

    function optionalNumber(value) {
        return value === null || value === undefined ? '-' : number(value);
    }

    function money(value) {
        return number(value) + ' đ';
    }

    function render(rows) {
        count.textContent = rows.length.toLocaleString('vi-VN') + ' mặt hàng';
        if (!rows.length) {
            body.innerHTML = '<tr><td colspan="11" class="px-3 py-10 text-center text-slate-500">Không có dữ liệu tồn kho.</td></tr>';
            foot.classList.add('hidden');
            return;
        }

        var totals = { qty: 0, amount: 0, transit: 0, max: 0, min: 0, need: 0 };
        body.innerHTML = rows.map(function (row) {
            totals.qty += Number(row.qty || 0);
            totals.amount += Number(row.amount || 0);
            totals.transit += Number(row.in_transit || 0);
            totals.max += Number(row.max || 0);
            totals.min += Number(row.min || 0);
            totals.need += Number(row.need || 0);
            var needClass = Number(row.need || 0) < 0 ? ' stock-negative' : '';
            return '<tr>' +
                '<td class="px-2 py-1 font-medium text-slate-900">' + esc(row.sku) + '</td>' +
                '<td class="px-2 py-1">' + esc(row.name) + '</td>' +
                '<td class="px-2 py-1 text-slate-500">' + esc(row.alias) + '</td>' +
                '<td class="px-2 py-1 text-right font-semibold">' + number(row.qty) + '</td>' +
                '<td class="px-2 py-1 text-right">' + money(row.price) + '</td>' +
                '<td class="px-2 py-1 text-right">' + money(row.amount) + '</td>' +
                '<td class="px-2 py-1 text-right">' + number(row.in_transit) + '</td>' +
                '<td class="px-2 py-1 text-right">' + optionalNumber(row.max) + '</td>' +
                '<td class="px-2 py-1 text-right">' + optionalNumber(row.min) + '</td>' +
                '<td class="px-2 py-1 text-right' + needClass + '">' + optionalNumber(row.need) + '</td>' +
                '<td class="px-2 py-1">' + esc(row.unit) + '</td>' +
                '</tr>';
        }).join('');

        foot.innerHTML = '<tr>' +
            '<td colspan="3" class="px-2 py-1">Tổng cộng</td>' +
            '<td class="px-2 py-1 text-right">' + number(totals.qty) + '</td><td></td>' +
            '<td class="px-2 py-1 text-right">' + money(totals.amount) + '</td>' +
            '<td class="px-2 py-1 text-right">' + number(totals.transit) + '</td>' +
            '<td class="px-2 py-1 text-right">' + number(totals.max) + '</td>' +
            '<td class="px-2 py-1 text-right">' + number(totals.min) + '</td>' +
            '<td class="px-2 py-1 text-right">' + number(totals.need) + '</td><td></td></tr>';
        foot.classList.remove('hidden');
    }

    function esc(value) {
        var node = document.createElement('span');
        node.textContent = value === null || value === undefined ? '' : String(value);
        return node.innerHTML;
    }

    function load() {
        body.innerHTML = '<tr><td colspan="11" class="px-3 py-10 text-center text-slate-500">Đang tải dữ liệu...</td></tr>';
        var data = new FormData();
        data.append('action', 'tgs_pos_stock_report');
        data.append('nonce', config.nonce || '');
        data.append('search', search.value || '');
        fetch(config.ajaxUrl, { method: 'POST', body: data, credentials: 'same-origin' })
            .then(function (response) { return response.json(); })
            .then(function (result) {
                if (!result.success) throw new Error(result.data && result.data.message ? result.data.message : 'Không thể tải báo cáo.');
                render(Array.isArray(result.data.rows) ? result.data.rows : []);
            })
            .catch(function (error) {
                body.innerHTML = '<tr><td colspan="11" class="px-3 py-10 text-center text-rose-600">' + esc(error.message) + '</td></tr>';
                count.textContent = 'Lỗi tải dữ liệu';
                foot.classList.add('hidden');
            });
    }

    document.getElementById('pos-stock-refresh').addEventListener('click', load);
    document.getElementById('pos-stock-search-btn').addEventListener('click', load);
    search.addEventListener('keydown', function (event) { if (event.key === 'Enter') load(); });
    load();
}());
