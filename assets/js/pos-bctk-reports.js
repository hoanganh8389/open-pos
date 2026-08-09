(function () {
    'use strict';
    var configNode = document.getElementById('pos-bctk-config');
    var config = configNode ? JSON.parse(configNode.textContent || '{}') : {};
    var settings = window.posBctkReports || {};
    var body = document.getElementById('pos-bctk-body'), foot = document.getElementById('pos-bctk-foot');
    var count = document.getElementById('pos-bctk-count'), from = document.getElementById('pos-bctk-from'), to = document.getElementById('pos-bctk-to');
    var search = document.getElementById('pos-bctk-search'), kind = document.getElementById('pos-bctk-kind');
    var today = new Date().toISOString().slice(0, 10); from.value = today; to.value = today;
    function esc(v) { var n = document.createElement('span'); n.textContent = v == null ? '' : String(v); return n.innerHTML; }
    function num(v) { return Number(v || 0).toLocaleString('vi-VN'); }
    function money(v) { return num(v) + ' đ'; }
    function display(v, col) { if (col.money) return v === '' || v == null ? '' : money(v); if (col.number) return num(v); if (col.key === 'tra_lai') return v ? 'Có' : ''; return String(v == null ? '' : v).replace('T', ' '); }
    function render(rows) {
        count.textContent = rows.length.toLocaleString('vi-VN') + ' ' + (config.count || 'dòng');
        if (!rows.length) { body.innerHTML = '<tr><td colspan="' + config.columns.length + '" class="px-3 py-8 text-center text-slate-500">Không có dữ liệu.</td></tr>'; foot.classList.add('hidden'); return; }
        body.innerHTML = rows.map(function (row) { return '<tr>' + config.columns.map(function (col) { var align = col.money || col.number ? ' text-right' : ''; return '<td class="px-2 py-1' + align + '">' + esc(display(row[col.key], col)) + '</td>'; }).join('') + '</tr>'; }).join('');
        var totals = {};
        (config.totals || []).forEach(function (key) { totals[key] = rows.reduce(function (sum, row) { return sum + Number(row[key] || 0); }, 0); });
        foot.innerHTML = '<tr>' + config.columns.map(function (col, index) { if (index === 0) return '<td class="px-2 py-1">Tổng cộng</td>'; return '<td class="px-2 py-1 text-right">' + (totals[col.key] !== undefined ? (col.money ? money(totals[col.key]) : num(totals[col.key])) : '') + '</td>'; }).join('') + '</tr>';
        foot.classList.remove('hidden');
    }
    function load() {
        body.innerHTML = '<tr><td colspan="' + config.columns.length + '" class="px-3 py-8 text-center text-slate-500">Đang tải dữ liệu...</td></tr>';
        var data = new FormData(); data.append('action', config.action); data.append('nonce', settings.nonce || ''); data.append('from', from.value); data.append('to', to.value); data.append('search', search.value || ''); if (kind) data.append('kind', kind.value);
        fetch(settings.ajaxUrl, { method: 'POST', body: data, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (r) { if (!r.success) throw new Error(r.data && r.data.message ? r.data.message : 'Không thể tải báo cáo.'); render(Array.isArray(r.data.rows) ? r.data.rows : []); }).catch(function (e) { body.innerHTML = '<tr><td colspan="' + config.columns.length + '" class="px-3 py-8 text-center text-rose-600">' + esc(e.message) + '</td></tr>'; foot.classList.add('hidden'); count.textContent = 'Lỗi tải dữ liệu'; });
    }
    document.getElementById('pos-bctk-refresh').addEventListener('click', load); document.getElementById('pos-bctk-search-btn').addEventListener('click', load); search.addEventListener('keydown', function (e) { if (e.key === 'Enter') load(); }); if (kind) kind.addEventListener('change', load); load();
}());
