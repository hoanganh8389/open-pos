(function () {
    'use strict';

    var configNode = document.getElementById('pos-bctk-config');
    var config = configNode ? JSON.parse(configNode.textContent || '{}') : {};
    var settings = window.posBctkReports || {};
    var body = document.getElementById('pos-bctk-body');
    var foot = document.getElementById('pos-bctk-foot');
    var count = document.getElementById('pos-bctk-count');
    var from = document.getElementById('pos-bctk-from');
    var to = document.getElementById('pos-bctk-to');
    var search = document.getElementById('pos-bctk-search');
    var kind = document.getElementById('pos-bctk-kind');
    var today = new Date().toISOString().slice(0, 10);

    from.value = today;
    to.value = today;

    function esc(value) {
        var node = document.createElement('span');
        node.textContent = value == null ? '' : String(value);
        return node.innerHTML;
    }

    function num(value) {
        return Number(value || 0).toLocaleString('vi-VN');
    }

    function money(value) {
        return num(value) + ' \u0111';
    }

    function display(value, column) {
        if (column.money) return value === '' || value == null ? '' : money(value);
        if (column.number) return num(value);
        if (column.key === 'tra_lai') return value ? 'C\u00f3' : '';
        var text = String(value == null ? '' : value);
        return /^\d{4}-\d{2}-\d{2}T/.test(text) ? text.replace('T', ' ') : text;
    }

    function colspan() {
        return config.columns.length + 1;
    }

    function cell(key, value, classes) {
        return '<td data-bctk-key="' + esc(key) + '" class="px-2 py-1 ' + (classes || '') + '" title="' + esc(value) + '">' + esc(value) + '</td>';
    }

    function render(rows) {
        if (count) count.textContent = rows.length.toLocaleString('vi-VN') + ' ' + (config.count || 'd\u00f2ng');

        if (!rows.length) {
            body.innerHTML = '<tr><td colspan="' + colspan() + '" class="px-3 py-8 text-center text-slate-500">Kh\u00f4ng c\u00f3 d\u1eef li\u1ec7u.</td></tr>';
            foot.classList.add('hidden');
            return;
        }

        body.innerHTML = rows.map(function (row, rowIndex) {
            return '<tr>' + cell('stt', (rowIndex + 1).toLocaleString('vi-VN'), 'pos-bctk-stt text-right') + config.columns.map(function (column) {
                var align = column.money || column.number ? ' text-right' : '';
                return cell(column.key, display(row[column.key], column), align);
            }).join('') + '</tr>';
        }).join('');

        var totals = {};
        (config.totals || []).forEach(function (key) {
            totals[key] = rows.reduce(function (sum, row) {
                return sum + Number(row[key] || 0);
            }, 0);
        });

        foot.innerHTML = '<tr>' + cell('stt', 'T\u1ed5ng', 'pos-bctk-stt') + config.columns.map(function (column) {
            return cell(column.key, totals[column.key] !== undefined ? (column.money ? money(totals[column.key]) : num(totals[column.key])) : '', 'text-right');
        }).join('') + '</tr>';
        foot.classList.remove('hidden');
    }

    function load() {
        body.innerHTML = '<tr><td colspan="' + colspan() + '" class="px-3 py-8 text-center text-slate-500">\u0110ang t\u1ea3i d\u1eef li\u1ec7u...</td></tr>';

        var data = new FormData();
        data.append('action', config.action);
        data.append('nonce', settings.nonce || '');
        data.append('from', from.value);
        data.append('to', to.value);
        data.append('search', search.value || '');
        if (kind) data.append('kind', kind.value);

        fetch(settings.ajaxUrl, { method: 'POST', body: data, credentials: 'same-origin' })
            .then(function (response) { return response.json(); })
            .then(function (response) {
                if (!response.success) throw new Error(response.data && response.data.message ? response.data.message : 'Kh\u00f4ng th\u1ec3 t\u1ea3i b\u00e1o c\u00e1o.');
                render(Array.isArray(response.data.rows) ? response.data.rows : []);
            })
            .catch(function (error) {
                body.innerHTML = '<tr><td colspan="' + colspan() + '" class="px-3 py-8 text-center text-rose-600">' + esc(error.message) + '</td></tr>';
                foot.classList.add('hidden');
                if (count) count.textContent = 'L\u1ed7i t\u1ea3i d\u1eef li\u1ec7u';
            });
    }

    document.getElementById('pos-bctk-refresh').addEventListener('click', load);
    document.getElementById('pos-bctk-search-btn').addEventListener('click', load);
    search.addEventListener('keydown', function (event) {
        if (event.key === 'Enter') load();
    });
    if (kind) kind.addEventListener('change', load);
    load();
}());
