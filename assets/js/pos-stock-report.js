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
    var shownRows = [];
    /*
     * KIỂM ĐẶC BIỆT: null = xem bình thường; {sku: {lines, summary}} = chỉ hiện
     * các mã có phát sinh ở sổ kho trong kỳ (xem moved_skus() ở máy chủ).
     */
    var specialItems = null;
    var specialRange = { from: '', to: '' };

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

    /**
     * Ô "SL theo ĐVT bán": tách SỐ / ĐƠN VỊ / PHẦN LẺ bằng màu + dấu "-" để
     * đi kiểm kho không đọc nhầm (vd "98Lon" dính liền). textContent vẫn là
     * chữ liền mạch "16 - Lốc_6 (+4 Hộp lẻ)" cho bộ lọc và Xuất Excel.
     */
    function saleQtyCell(row) {
        var p = row.sale_qty_parts || null;
        var text = row.sale_qty_text || '';
        if (!p || p.n === undefined) {
            return cell('sale_qty', text);
        }
        var html = '<span class="pos-sq-n' + (p.neg ? ' is-neg' : '') + '">' + esc(p.n) + '</span>';
        if (p.u) {
            // Số âm không dùng dấu "-" ngăn cách ("-3 - Hộp" dễ đọc nhầm)
            html += '<span class="pos-sq-sep">' + (p.neg ? ' ' : ' - ') + '</span><span class="pos-sq-u">' + esc(p.u) + '</span>';
        }
        if (p.r) {
            html += '<span class="pos-sq-r"> (+' + esc(p.r) + (p.ru ? ' ' + esc(p.ru) : '') + ' lẻ)</span>';
        }
        return '<td data-stock-key="sale_qty" class="px-2 py-1 pos-sq-cell" title="' + esc(text) + '">' + html + '</td>';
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
        shownRows = rows;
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
                saleQtyCell(row) +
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
            if (specialItems && !Object.prototype.hasOwnProperty.call(specialItems, String(row.sku))) {
                return false;
            }
            return true;
        });
        render(rows);
        renderSpecialBar();
    }

    /* ── Kiểm đặc biệt ─────────────────────────────────────────────────── */
    function todayIso() {
        var d = new Date();
        return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
    }
    function viDate(iso) {
        var m = String(iso || '').match(/^(\d{4})-(\d{2})-(\d{2})$/);
        return m ? m[3] + '/' + m[2] + '/' + m[1] : String(iso || '');
    }
    function rangeLabel() {
        return specialRange.from === specialRange.to
            ? 'ngày ' + viDate(specialRange.from)
            : 'từ ' + viDate(specialRange.from) + ' đến ' + viDate(specialRange.to);
    }

    function renderSpecialBar() {
        var bar = document.getElementById('pos-stock-special-bar');
        if (!bar) return;
        if (!specialItems) {
            bar.hidden = true;
            bar.innerHTML = '';
            return;
        }
        bar.hidden = false;
        bar.innerHTML = '<span><b>Kiểm đặc biệt</b> — ' + number(shownRows.length) + ' mã có phát sinh ở sổ kho ' + esc(rangeLabel())
            + (selectedGroups.length ? ' (trong nhóm hàng đang chọn)' : '') + '. Mã không có trong danh sách: kỳ này không cần kiểm.</span>'
            + '<button type="button" class="pos-btn pos-btn-sm pos-btn-secondary" data-pos-ui-keep="1" data-special="export">Lấy mới &amp; tải lại Excel</button>'
            + '<button type="button" class="pos-btn pos-btn-sm pos-btn-secondary" data-pos-ui-keep="1" data-special="clear">Xem tất cả mã</button>';
    }

    function runSpecialCheck() {
        var btn = document.getElementById('pos-stock-special-btn');
        var fromEl = document.getElementById('pos-stock-special-from');
        var toEl = document.getElementById('pos-stock-special-to');
        var from = (fromEl && fromEl.value) || todayIso();
        var to = (toEl && toEl.value) || from;
        if (btn) { btn.disabled = true; btn.textContent = 'Đang lấy tồn mới nhất…'; }

        /*
         * LUÔN LẤY DỮ LIỆU MỚI NHẤT: mỗi lần bấm tải lại CẢ tồn kho LẪN danh sách mã
         * phát sinh từ máy chủ — không dùng bảng đang hiện trên màn (có thể đã mở
         * từ sáng, sau đó bán thêm nhiều đơn). Hai lượt gọi chạy song song.
         */
        specialItems = null;
        var data = new FormData();
        data.append('action', 'tgs_pos_stock_moved_skus');
        data.append('nonce', config.nonce || '');
        data.append('from', from);
        data.append('to', to);
        var movedReq = fetch(config.ajaxUrl, { method: 'POST', body: data, credentials: 'same-origin', cache: 'no-store' })
            .then(function (response) { return response.json(); });

        Promise.all([load(), movedReq])
            .then(function (res) {
                var loaded = res[0];
                var result = res[1];
                if (!loaded) throw new Error('Không tải được tồn kho mới nhất — chưa xuất danh sách kiểm.');
                if (!result || !result.success) throw new Error(result && result.data && result.data.message ? result.data.message : 'Không lấy được mã phát sinh.');
                var items = result.data.items || {};
                specialRange = { from: result.data.from || from, to: result.data.to || to };
                if (!Object.keys(items).length) {
                    specialItems = null;
                    applyFilters();
                    window.alert('Không có mã hàng nào phát sinh ở sổ kho ' + rangeLabel() + ' — không cần kiểm đặc biệt.');
                    return;
                }
                specialItems = items;
                applyFilters();
                exportSpecial();
            })
            .catch(function (error) { window.alert(error.message); })
            .then(function () {
                if (btn) { btn.disabled = false; btn.textContent = 'Kiểm đặc biệt'; }
            });
    }

    /** Excel danh sách kiểm đặc biệt: chỉ mã có phát sinh + phát sinh gì + cột ghi SL kiểm thực tế. */
    function exportSpecial() {
        if (!specialItems) return;
        if (!window.XLSX || !window.XLSX.utils) {
            window.alert('Không tải được thư viện tạo Excel. Vui lòng tải lại trang.');
            return;
        }
        if (!shownRows.length) {
            window.alert('Không có mã nào để xuất (kiểm tra lại bộ lọc nhóm hàng).');
            return;
        }
        var data = [
            ['KIỂM ĐẶC BIỆT — mã có phát sinh ở sổ kho ' + rangeLabel()],
            ['STT', 'Mã hàng', 'Tên hàng', 'SL (ĐVT nhỏ nhất)', 'SL theo ĐVT bán', 'Phát sinh trong kỳ', 'SL kiểm thực tế'],
        ];
        shownRows.forEach(function (row, index) {
            var it = specialItems[String(row.sku)] || {};
            data.push([index + 1, String(row.sku || ''), row.name || '', Number(row.qty || 0), row.sale_qty_text || '', it.summary || '', '']);
        });
        var sheet = window.XLSX.utils.aoa_to_sheet(data);
        for (var r = 2; r < data.length; r++) {
            var addr = window.XLSX.utils.encode_cell({ r: r, c: 1 });
            if (sheet[addr]) { sheet[addr].t = 's'; }
        }
        sheet['!cols'] = [{ wch: 6 }, { wch: 14 }, { wch: 44 }, { wch: 16 }, { wch: 26 }, { wch: 36 }, { wch: 16 }];
        sheet['!merges'] = [{ s: { r: 0, c: 0 }, e: { r: 0, c: 6 } }];
        var book = window.XLSX.utils.book_new();
        window.XLSX.utils.book_append_sheet(book, sheet, 'Kiểm đặc biệt');
        window.XLSX.writeFile(book, 'kiem-dac-biet-' + specialRange.from.replace(/-/g, '')
            + (specialRange.to !== specialRange.from ? '-' + specialRange.to.replace(/-/g, '') : '') + '.xlsx');
    }

    function load() {
        body.innerHTML = '<tr><td colspan="12" class="px-3 py-10 text-center text-slate-500">\u0110ang t\u1ea3i d\u1eef li\u1ec7u...</td></tr>';
        var data = new FormData();
        data.append('action', 'tgs_pos_stock_report');
        data.append('nonce', config.nonce || '');

        // Trả về Promise: true = đã có dữ liệu MỚI, false = lỗi (đã hiện lỗi trên bảng)
        return fetch(config.ajaxUrl, { method: 'POST', body: data, credentials: 'same-origin', cache: 'no-store' })
            .then(function (response) { return response.json(); })
            .then(function (result) {
                if (!result.success) throw new Error(result.data && result.data.message ? result.data.message : 'Kh\u00f4ng th\u1ec3 t\u1ea3i b\u00e1o c\u00e1o.');
                allRows = Array.isArray(result.data.rows) ? result.data.rows : [];
                buildGroupOptions(allRows);
                renderGroupFilters();
                applyFilters();
                return true;
            })
            .catch(function (error) {
                body.innerHTML = '<tr><td colspan="12" class="px-3 py-10 text-center text-rose-600">' + esc(error.message) + '</td></tr>';
                count.textContent = 'L\u1ed7i t\u1ea3i d\u1eef li\u1ec7u';
                foot.classList.add('hidden');
                return false;
            });
    }

    if (window.TGSPosTabSync) {
        window.TGSPosTabSync.register(load);
    }

    /** Xuất Excel RÚT GỌN: chỉ 5 cột, theo đúng các dòng đang hiển thị (đã lọc nhóm hàng). */
    function exportShort() {
        if (!window.XLSX || !window.XLSX.utils) {
            window.alert('Không tải được thư viện tạo Excel. Vui lòng tải lại trang.');
            return;
        }
        if (!shownRows.length) {
            window.alert('Chưa có dữ liệu để xuất.');
            return;
        }
        var data = [['STT', 'Mã hàng', 'Tên hàng', 'SL (ĐVT nhỏ nhất)', 'SL theo ĐVT bán']];
        var total = 0;
        shownRows.forEach(function (row, index) {
            total += Number(row.qty || 0);
            data.push([index + 1, String(row.sku || ''), row.name || '', Number(row.qty || 0), row.sale_qty_text || '']);
        });
        data.push(['', '', 'Tổng cộng', total, '']);

        var sheet = window.XLSX.utils.aoa_to_sheet(data);
        // Mã hàng giữ dạng CHỮ (không mất số 0 đầu / không thành số mũ).
        for (var r = 1; r <= shownRows.length; r++) {
            var addr = window.XLSX.utils.encode_cell({ r: r, c: 1 });
            if (sheet[addr]) { sheet[addr].t = 's'; }
        }
        sheet['!cols'] = [{ wch: 6 }, { wch: 14 }, { wch: 48 }, { wch: 18 }, { wch: 28 }];
        var book = window.XLSX.utils.book_new();
        window.XLSX.utils.book_append_sheet(book, sheet, 'Tồn kho');
        var d = new Date();
        var stamp = d.getFullYear() + String(d.getMonth() + 1).padStart(2, '0') + String(d.getDate()).padStart(2, '0');
        window.XLSX.writeFile(book, 'kiem-tong-cua-hang-' + stamp + '.xlsx');
    }

    document.getElementById('pos-stock-refresh').addEventListener('click', load);
    var exportShortBtn = document.getElementById('pos-stock-export-short');
    if (exportShortBtn) exportShortBtn.addEventListener('click', function () {
        // Kiểm TỔNG = toàn bộ mã: đang ở chế độ Kiểm đặc biệt thì thoát ra trước.
        // Cũng tải lại TỒN MỚI NHẤT trước khi xuất — không xuất bảng đang hiện.
        specialItems = null;
        var label = exportShortBtn.textContent;
        exportShortBtn.disabled = true;
        exportShortBtn.textContent = 'Đang lấy tồn mới nhất…';
        load().then(function (ok) {
            exportShortBtn.disabled = false;
            exportShortBtn.textContent = label;
            if (ok) exportShort();
            else window.alert('Không tải được tồn kho mới nhất — chưa xuất danh sách kiểm.');
        });
    });
    /*
     * "XUẤT ĐẦY ĐỦ" cũng phải là dữ liệu MỚI NHẤT. Nút này do bộ công cụ Excel
     * dùng chung (pos-table-excel-tools.js) xử lý — nó xuất thẳng bảng đang hiện.
     * Không sửa file dùng chung: chặn cú bấm ở tầng document (capture, chạy
     * TRƯỚC listener của nút), tải lại tồn, rồi bấm lại nút cho nó xuất như cũ.
     * Chỉ áp cho nút nằm trong màn Báo cáo tồn kho này.
     */
    var fullExportFresh = false;
    document.addEventListener('click', function (event) {
        var btn = event.target && event.target.closest ? event.target.closest('.pos-excel-export-btn') : null;
        if (!btn || !btn.closest('.pos-stock-actions')) return;
        if (fullExportFresh) {             // lượt bấm lại sau khi đã lấy dữ liệu mới → cho qua
            fullExportFresh = false;
            return;
        }
        event.preventDefault();
        event.stopImmediatePropagation();
        if (btn.dataset.stockLoading === '1') return;
        btn.dataset.stockLoading = '1';
        specialItems = null;                // Xuất đầy đủ = mọi mã, thoát chế độ Kiểm đặc biệt
        // Chữ nằm trong <span.pos-excel-export-label> của bộ công cụ — chỉ đổi chữ trong đó
        var labelEl = btn.querySelector('.pos-excel-export-label') || btn;
        var label = labelEl.textContent;
        labelEl.textContent = 'Đang lấy tồn mới nhất…';
        load().then(function (ok) {
            btn.dataset.stockLoading = '';
            labelEl.textContent = label;
            if (!ok) {
                window.alert('Không tải được tồn kho mới nhất — chưa xuất.');
                return;
            }
            fullExportFresh = true;
            btn.click();
        });
    }, true);

    (function initSpecial() {
        var today = todayIso();
        var fromEl = document.getElementById('pos-stock-special-from');
        var toEl = document.getElementById('pos-stock-special-to');
        if (fromEl && !fromEl.value) fromEl.value = today;
        if (toEl && !toEl.value) toEl.value = today;
        var btn = document.getElementById('pos-stock-special-btn');
        if (btn) btn.addEventListener('click', runSpecialCheck);
        var bar = document.getElementById('pos-stock-special-bar');
        if (bar) bar.addEventListener('click', function (event) {
            var action = event.target && event.target.getAttribute('data-special');
            // Tải lại = lấy lại dữ liệu MỚI NHẤT rồi mới xuất, không xuất bảng đang hiện
            if (action === 'export') runSpecialCheck();
            if (action === 'clear') { specialItems = null; applyFilters(); }
        });
    }());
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
