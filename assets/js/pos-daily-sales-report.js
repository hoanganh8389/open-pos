(function () {
    'use strict';
    var root = document.getElementById('pos-daily-sales-report');
    if (!root) return;
    var config = JSON.parse((document.getElementById('pos-daily-sales-config') || {}).textContent || '{}');
    var month = document.getElementById('pos-daily-sales-month');
    var year = document.getElementById('pos-daily-sales-year');
    var toggle = document.getElementById('pos-daily-sales-category-toggle');
    var menu = document.getElementById('pos-daily-sales-category-menu');
    var search = document.getElementById('pos-daily-sales-category-search');
    var tree = document.getElementById('pos-daily-sales-category-tree');
    var count = document.getElementById('pos-daily-sales-category-count');
    var body = document.getElementById('pos-daily-sales-body');
    var foot = document.getElementById('pos-daily-sales-foot');
    var categories = [], opened = {};
    var inlineCategoryPicker = !!root.querySelector('.pos-category-picker--inline');
    var now = new Date(), currentYear = now.getFullYear(), currentMonth = now.getMonth() + 1;
    for (var monthIndex = 1; monthIndex <= 12; monthIndex++) month.insertAdjacentHTML('beforeend', '<option value="' + monthIndex + '">Tháng ' + monthIndex + '</option>');
    for (var yearIndex = currentYear - 2; yearIndex <= currentYear; yearIndex++) year.insertAdjacentHTML('beforeend', '<option value="' + yearIndex + '">' + yearIndex + '</option>');
    month.value = String(currentMonth); year.value = String(currentYear);
    function esc(v) { var e = document.createElement('span'); e.textContent = v == null ? '' : String(v); return e.innerHTML; }
    function number(v) { return Number(v || 0).toLocaleString('vi-VN'); }
    function money(v) { return number(v) + ' đ'; }
    // Tránh crash khi path/name bị undefined/null từ server — trả -1 thay vì throw
    function safeIndexOf(str, needle) { return (typeof str === 'string') ? str.indexOf(needle) : -1; }
    function post(action, values) { var fd = new FormData(); fd.append('action', action); fd.append('nonce', config.nonce || ''); Object.keys(values || {}).forEach(function (k) { fd.append(k, values[k]); }); return fetch(config.ajaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (r) { if (!r.success) throw new Error('Không tải được dữ liệu.'); return r.data || {}; }); }
    function selected() { return Array.prototype.slice.call(tree.querySelectorAll('input:checked')).map(function (i) { return i.value; }); }
    function checkbox(path) { return Array.prototype.slice.call(tree.querySelectorAll('input')).find(function (i) { return i.value === path; }); }
    function descendants(path) { return categories.filter(function (c) { return c.path === path || safeIndexOf(c.path, path + '\\') === 0; }); }
    function parents(path) { var p = (typeof path === 'string') ? path.split('\\') : [], out = []; for (var i = 1; i < p.length; i++) out.push(p.slice(0, i).join('\\')); return out; }
    function syncCount() { var picked = selected(), n = picked.length, selectAll = document.getElementById('pos-daily-sales-category-all'), boxes = tree.querySelectorAll('input[type="checkbox"]'); count.textContent = n ? n.toLocaleString('vi-VN') + ' mục đã chọn' : 'Chưa chọn'; if (selectAll) { selectAll.checked = boxes.length > 0 && n === boxes.length; selectAll.indeterminate = n > 0 && n < boxes.length; } }
    function excluded() { var picked = selected(); return categories.filter(function (c) { if (!c || typeof c.path !== 'string') return false; var input = checkbox(c.path); if (!input || input.checked) return false; return picked.some(function (path) { return safeIndexOf(c.path, path + '\\') === 0; }); }).map(function (c) { return c.path; }); }
    function visibility() { var needle = (search.value || '').trim().toLocaleLowerCase('vi-VN'); tree.querySelectorAll('.pos-category-tree-row').forEach(function (row) { var path = row.dataset.categoryPath, item = categories.find(function (c) { return c.path === path; }), text = row.querySelector('.pos-category-tree-name').textContent.toLocaleLowerCase('vi-VN'), show = !item || item.depth === 0 || parents(path).every(function (p) { return opened[p]; }); if (needle) show = text.indexOf(needle) >= 0 || categories.some(function (c) { return safeIndexOf(c.path, path + '\\') === 0 && c.name.toLocaleLowerCase('vi-VN').indexOf(needle) >= 0; }) || parents(path).some(function (p) { var x = categories.find(function (c) { return c.path === p; }); return x && x.name.toLocaleLowerCase('vi-VN').indexOf(needle) >= 0; }); row.style.display = show ? '' : 'none'; var b = row.querySelector('.pos-category-tree-toggle'); if (b) b.textContent = opened[path] ? '−' : '+'; }); }
    function renderCategories() { categories.forEach(function (c) { if (c && c.depth === 0 && typeof c.path === 'string' && opened[c.path] === undefined) opened[c.path] = true; }); tree.innerHTML = categories.filter(function (c) { return c && typeof c.path === 'string'; }).map(function (c) { var child = categories.some(function (x) { return safeIndexOf(x.path, c.path + '\\') === 0; }); return '<div class="pos-category-tree-row" data-category-path="' + esc(c.path) + '" style="--pos-category-depth:' + c.depth + '">' + '<input type="checkbox" value="' + esc(c.path) + '"><span class="pos-category-tree-name">' + esc(c.name) + '</span>' + (child ? '<button type="button" class="pos-category-tree-toggle">+</button>' : '<span class="pos-category-tree-toggle-spacer"></span>') + '</div>'; }).join(''); tree.addEventListener('change', function (e) { if (!e.target.matches('input')) return; descendants(e.target.value).forEach(function (c) { var input = checkbox(c.path); if (input) input.checked = e.target.checked; }); syncCount(); }); tree.addEventListener('click', function (e) { var b = e.target.closest('.pos-category-tree-toggle'); if (!b) return; var row = b.closest('.pos-category-tree-row'); opened[row.dataset.categoryPath] = !opened[row.dataset.categoryPath]; visibility(); }); visibility(); syncCount(); }
    function load() { body.innerHTML = '<tr><td colspan="5" class="px-3 py-8 text-center text-slate-500">Đang tải dữ liệu...</td></tr>'; return post('tgs_pos_category_daily_sales_report', { year: year.value, month: month.value, categories: JSON.stringify(selected()), excluded: JSON.stringify(excluded()) }).then(function (data) { render(data.rows || []); }); }
    if (window.TGSPosTabSync) {
        window.TGSPosTabSync.register(load);
    }
    function formatDate(value) { var p = String(value || '').split('-'); return p.length === 3 ? p[2] + '/' + p[1] + '/' + p[0] : value; }
    function ratio(value, total) { return total ? (Number(value || 0) * 100 / total).toLocaleString('vi-VN', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + '%' : '0%'; }
    function render(rows) { if (!rows.length) { body.innerHTML = '<tr><td colspan="5" class="px-3 py-8 text-center text-slate-500">Không có dữ liệu.</td></tr>'; foot.innerHTML = ''; return; } var qty = rows.reduce(function (s, r) { return s + Number(r.qty || 0); }, 0), revenue = rows.reduce(function (s, r) { return s + Number(r.doanh_thu || 0); }, 0); body.innerHTML = rows.map(function (r, i) { return '<tr><td class="text-right">' + (i + 1) + '</td><td>' + esc(formatDate(r.date)) + '</td><td class="text-right">' + number(r.qty) + '</td><td class="text-right">' + money(r.doanh_thu) + '</td><td class="text-right">' + ratio(r.doanh_thu, revenue) + '</td></tr>'; }).join(''); foot.innerHTML = '<tr><td colspan="2">Tổng: ' + rows.length.toLocaleString('vi-VN') + ' ngày</td><td class="text-right">' + number(qty) + '</td><td class="text-right">' + money(revenue) + '</td><td class="text-right">' + (revenue ? '100%' : '0%') + '</td></tr>'; if (window.tgsPosSmartGridInit) window.tgsPosSmartGridInit(root); }
    toggle.addEventListener('click', function (e) { e.stopPropagation(); if (inlineCategoryPicker) return; menu.hidden = !menu.hidden; toggle.setAttribute('aria-expanded', menu.hidden ? 'false' : 'true'); }); menu.addEventListener('click', function (e) { e.stopPropagation(); }); document.addEventListener('click', function () { if (inlineCategoryPicker) return; menu.hidden = true; toggle.setAttribute('aria-expanded', 'false'); }); search.addEventListener('input', visibility);
    document.getElementById('pos-daily-sales-category-all').addEventListener('change', function (e) { tree.querySelectorAll('input[type="checkbox"]').forEach(function (input) { input.checked = e.target.checked; }); syncCount(); }); document.getElementById('pos-daily-sales-apply').addEventListener('click', load); document.getElementById('pos-daily-sales-refresh').addEventListener('click', load);
    var loadCategories = post('tgs_pos_category_sales_categories').then(function (data) { categories = data.categories || []; renderCategories(); });
    loadCategories.then(load).catch(function (e) { body.innerHTML = '<tr><td colspan="5" class="px-3 py-8 text-center text-rose-600">' + esc(e.message) + '</td></tr>'; });
}());
