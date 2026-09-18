<?php
/**
 * POS Transfer Request Page
 *
 * Create shop-to-shop transfer request and save to PO Adjustment tables.
 */
if (!defined('ABSPATH')) {
    exit;
}

$nonce = wp_create_nonce('tmd_pos_nonce');
include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-layout-common.php';

tgs_pos_layout_header('POS Transfer Request Create', 'transfer_request');
?>

<div class="pos-page-shell flex-1 overflow-y-auto p-6">
    <div class="pos-page-topbar">
        <div class="pos-page-title-wrap">
            <h1 class="pos-page-title">Tạo phiếu đề nghị điều chuyển</h1>
        </div>
        <div class="pos-page-topbar-actions"><a href="<?php echo esc_url(home_url('pos-transfer-request')); ?>" class="pos-btn pos-btn-secondary">← Danh sách phiếu</a></div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 mb-4">
        <div class="pos-page-card lg:col-span-2 bg-white rounded-xl shadow-sm border border-gray-200 p-4">
            <h2 class="text-sm font-semibold text-gray-700 mb-3">Thông tin phiếu</h2>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                <div>
                    <label class="text-xs text-gray-600">Chi nhánh gửi (nguồn)</label>
                    <input id="poa-current-shop" type="text" class="w-full mt-1 border border-gray-200 rounded-lg px-3 py-2 text-sm bg-gray-50" readonly>
                    <p class="text-[11px] text-gray-400 mt-1">Chi nhánh + kho HTsoft mà website này đang kết nối.</p>
                </div>
                <div>
                    <label class="text-xs text-gray-600">Nhân viên (HTsoft)</label>
                    <input id="poa-nv" type="text" class="w-full mt-1 border border-gray-200 rounded-lg px-3 py-2 text-sm bg-gray-50" readonly placeholder="—">
                    <p class="text-[11px] text-gray-400 mt-1">Nhân viên HTsoft gắn với tài khoản đang đăng nhập (SO sẽ ghi tên này).</p>
                </div>
                <div>
                    <label class="text-xs text-gray-600">Gửi tới chi nhánh (HTsoft) <span class="text-rose-500">*</span></label>
                    <input id="poa-receive-branch" type="text" list="poa-branch-list" autocomplete="off"
                           class="w-full mt-1 border border-gray-200 rounded-lg px-3 py-2 text-sm"
                           placeholder="Gõ mã/tên chi nhánh (vd HOTGS, CNTEST, 26001Plus)...">
                    <datalist id="poa-branch-list"></datalist>
                    <input type="hidden" id="poa-receive-branch-srid">
                    <input type="hidden" id="poa-receive-branch-code">
                    <input type="hidden" id="poa-receive-branch-name">
                    <p class="text-[11px] mt-1">Đã chọn: <span id="poa-branch-picked" class="font-medium text-gray-700">— chưa chọn —</span></p>
                    <p class="text-[11px] text-gray-400">Chi nhánh nhận (gồm cả kho tổng). Bên HTsoft cột "Gửi đến" hiện MÃ chi nhánh này.</p>
                </div>
                <div>
                    <label class="text-xs text-gray-600">Khách hàng <span class="text-rose-500">*</span></label>
                    <div class="relative mt-1">
                        <input id="poa-kh-search" type="text" autocomplete="off"
                               class="w-full border border-gray-200 rounded-lg px-3 py-2 text-sm"
                               placeholder="Tìm khách theo tên / SĐT / mã...">
                        <div id="poa-kh-results" class="hidden absolute left-0 right-0 top-full z-40 bg-white border border-gray-200 rounded-lg shadow-lg max-h-60 overflow-auto mt-1"></div>
                    </div>
                    <input type="hidden" id="poa-kh-code">
                    <input type="hidden" id="poa-kh-name">
                    <p class="text-[11px] text-gray-500 mt-1">Đang chọn: <span id="poa-kh-picked" class="font-medium text-gray-700">— chưa chọn —</span></p>
                </div>
                <div>
                    <label class="text-xs text-gray-600">Lý do xuất</label>
                    <select id="poa-reason" class="w-full mt-1 border border-gray-200 rounded-lg px-3 py-2 text-sm bg-white">
                        <option value="XCKho">XCKho — Xuất chuyển kho</option>
                    </select>
                    <p class="text-[11px] text-gray-400 mt-1">Mặc định XCKho (Xuất chuyển kho).</p>
                </div>
                <div class="md:col-span-2">
                    <label class="text-xs text-gray-600">Ghi chú phiếu</label>
                    <textarea id="poa-note" rows="2" class="w-full mt-1 border border-gray-200 rounded-lg px-3 py-2 text-sm" placeholder="Ghi chú bổ sung (nếu có)"></textarea>
                </div>
            </div>
        </div>

        <div class="pos-page-card bg-white rounded-xl shadow-sm border border-gray-200 p-4">
            <h2 class="text-sm font-semibold text-gray-700 mb-3">Tìm sản phẩm</h2>
            <div class="relative">
                <input id="poa-search" type="text" class="w-full border border-gray-200 rounded-lg px-3 py-2 text-sm"
                    placeholder="Nhập SKU hoặc tên sản phẩm...">
                <div id="poa-search-results" class="hidden absolute z-10 w-[min(680px,calc(100vw-2rem))] mt-1 bg-white border border-gray-200 rounded-lg shadow-lg max-h-72 overflow-y-auto"></div>
            </div>
            <p class="text-xs text-gray-500 mt-2">Mẹo: nhập từ khóa để chọn nhanh sản phẩm vào phiếu.</p>
        </div>
    </div>

    <div class="pos-page-card bg-white rounded-xl shadow-sm border border-gray-200 p-4">
        <div class="overflow-x-auto pos-table-scroll-frame">
            <table class="min-w-full text-sm pos-table-sticky-head" data-smart-grid-filters="false" data-smart-grid-sort="false">
                <thead>
                    <tr class="text-left text-gray-600 border-b">
                        <th class="py-2 pr-2 w-14">#</th>
                        <th class="py-2 pr-2 min-w-[170px]">SKU</th>
                        <th class="py-2 pr-2 min-w-[300px]">Tên sản phẩm</th>
                        <th class="py-2 pr-2 w-20">Đơn vị</th>
                        <th class="py-2 pr-2 w-20">Tồn</th>
                        <th class="py-2 pr-2 w-24">Số lượng</th>
                        <th class="py-2 pr-2 w-28">Đơn giá</th>
                        <th class="py-2 pr-2 w-32">Thành tiền</th>
                        <th class="py-2 w-16"></th>
                    </tr>
                </thead>
                <tbody id="poa-items">
                    <tr id="poa-empty-row">
                        <td colspan="9" class="text-center text-gray-400 py-6">Chưa có sản phẩm. Hãy tìm sản phẩm ở ô tìm kiếm phía trên.</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="pos-form-actions flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 pt-4 border-t border-gray-100">
            <div class="text-sm text-gray-600">Tổng số dòng: <strong id="poa-total-items">0</strong></div>
            <button id="poa-submit" type="button" class="pos-btn pos-btn-primary">Tạo phiếu đề nghị điều chuyển</button>
        </div>
    </div>

    <div id="poa-toast" class="hidden fixed bottom-4 right-4 px-4 py-3 rounded-lg text-sm text-white shadow-lg"></div>
</div>

<style>
    .poa-select2 { position: relative; }
    .poa-select2__results { position: absolute; z-index: 30; left: 0; right: 0; top: calc(100% + 4px); max-height: 220px; overflow-y: auto; background: #fff; border: 1px solid #cbd5e1; border-radius: .5rem; box-shadow: 0 10px 25px rgba(15, 23, 42, .14); }
    .poa-select2__option { display: block; width: 100%; padding: .5rem .75rem; text-align: left; border-bottom: 1px solid #e5e7eb; font-size: .875rem; }
    .poa-select2__option:hover, .poa-select2__option.is-active { background: #eff6ff; }
    .poa-search-loading { position: absolute; inset: 0; z-index: 2; display: flex; align-items: center; justify-content: center; background: rgba(255, 255, 255, .82); color: #475569; }
    .poa-search-loading::before { content: ''; width: 1rem; height: 1rem; margin-right: .5rem; border: 2px solid #cbd5e1; border-top-color: #2563eb; border-radius: 999px; animation: poa-spin .7s linear infinite; }
    .poa-stock { font-weight: 700; color: #334155; }
    .poa-stock.is-empty { color: #dc2626; }
    .poa-qty.is-invalid { border-color: #dc2626; background: #fef2f2; }
    @keyframes poa-spin { to { transform: rotate(360deg); } }
    .pos-table-scroll-frame {
        max-height: min(62vh, 700px);
        overflow: auto;
    }

    .pos-table-sticky-head thead tr:first-child th {
        position: sticky;
        top: 0;
        z-index: 20;
        background: #fff;
    }

</style>


<script>
    const poaNonce = '<?php echo esc_js($nonce); ?>';
    const poaAjaxUrl = '<?php echo esc_js(admin_url('admin-ajax.php')); ?>';
    const poaState = {
        currentBlogId: 0,
        rowSeed: 0,
        searchTimer: null,
        searchRequestId: 0,
        searchRows: [],
        searchIndex: -1,
    };

    function poaToast(message, type = 'success') {
        const box = document.getElementById('poa-toast');
        box.textContent = message || '';
        box.classList.remove('hidden');
        box.style.backgroundColor = type === 'error' ? '#dc2626' : '#059669';
        setTimeout(() => box.classList.add('hidden'), 2600);
    }

    function poaEsc(str) {
        return String(str || '').replace(/[&<>\"']/g, m => ({
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#39;'
        }[m]));
    }

    function poaFormatNumber(value) {
        return Number(value || 0).toLocaleString('vi-VN');
    }

    function poaInt(value) {
        const n = Number(value || 0);
        if (!Number.isFinite(n)) return 0;
        return Math.round(n);
    }

    function poaGetField(tr, selector) {
        const element = tr?.querySelector(selector);
        if (element?.dataset?.raw !== undefined) return element.dataset.raw;
        return element instanceof HTMLInputElement ? (element.value || '') : (element?.textContent || '');
    }

    function poaSetField(tr, selector, value) {
        const element = tr?.querySelector(selector);
        if (!element) return;
        if (element instanceof HTMLInputElement) element.value = value;
        else {
            element.textContent = value;
            if (selector === '.poa-unit-price') element.dataset.raw = String(value).replace(/\./g, '');
        }
    }

    function poaRecalcRow(tr) {
        if (!tr) return;
        const qty = parseFloat(tr.querySelector('.poa-qty')?.value || '0') || 0;
        const unitPrice = parseFloat(poaGetField(tr, '.poa-unit-price') || '0') || 0;
        const amount = qty * unitPrice;
        const amountEl = tr.querySelector('.poa-line-total');
        if (amountEl) {
            amountEl.textContent = poaFormatNumber(amount);
            amountEl.setAttribute('data-raw', String(amount));
        }
    }

    function poaApplyProductToRow(tr, row) {
        if (!tr || !row) return;
        const sku = row.sku || '';
        const name = row.name || '';
        const unit = row.unit || '';
        const unitPrice = parseFloat(row.unit_price || 0) || 0;
        const stock = Math.max(0, Number(row.qty ?? row.stock_qty ?? 0) || 0);

        const qtyInput = tr.querySelector('.poa-qty');

        poaSetField(tr, '.poa-sku', sku);
        poaSetField(tr, '.poa-name', name);
        poaSetField(tr, '.poa-unit', unit);
        poaSetField(tr, '.poa-unit-price', poaFormatNumber(unitPrice));
        if (qtyInput) {
            qtyInput.max = String(stock);
            qtyInput.dataset.stock = String(stock);
            poaValidateQty(qtyInput);
        }

        poaRecalcRow(tr);
    }

    function poaValidateQty(input) {
        if (!input) return false;
        const stock = Math.max(0, Number(input.dataset.stock || input.max || 0) || 0);
        const value = Math.max(0, Number(input.value || 0) || 0);
        if (value > stock) {
            input.value = String(stock);
        }
        input.classList.remove('is-invalid');
        input.setCustomValidity('');
        return true;
    }

    function poaReindexRows() {
        const rows = document.querySelectorAll('#poa-items tr[data-row-id]');
        rows.forEach((tr, idx) => {
            const no = tr.querySelector('.poa-no');
            if (no) no.textContent = String(idx + 1);
        });
        document.getElementById('poa-total-items').textContent = String(rows.length);

        const empty = document.getElementById('poa-empty-row');
        if (rows.length === 0 && !empty) {
            const tbody = document.getElementById('poa-items');
            tbody.innerHTML = '<tr id="poa-empty-row"><td colspan="9" class="text-center text-gray-400 py-6">Chưa có sản phẩm. Hãy tìm sản phẩm ở ô tìm kiếm phía trên.</td></tr>';
        }
    }

    function poaAddRow(row = {}) {
        const tbody = document.getElementById('poa-items');
        const empty = document.getElementById('poa-empty-row');
        const stock = Math.max(0, Number(row.qty ?? row.stock_qty ?? 0) || 0);
        if (empty) empty.remove();

        poaState.rowSeed += 1;
        const rid = poaState.rowSeed;
        const tr = document.createElement('tr');
        tr.setAttribute('data-row-id', String(rid));
        tr.className = 'border-b last:border-b-0';
        tr.innerHTML = `
            <td class="py-2 pr-2 text-gray-500 poa-no"></td>
            <td class="py-2 pr-2"><span class="poa-sku">${poaEsc(row.sku || '')}</span></td>
            <td class="py-2 pr-2"><span class="poa-name">${poaEsc(row.name || '')}</span></td>
            <td class="py-2 pr-2"><span class="poa-unit">${poaEsc(row.unit || '')}</span></td>
            <td class="py-2 pr-2 text-right"><strong class="poa-stock ${stock <= 0 ? 'is-empty' : ''}">${poaEsc(poaFormatNumber(stock))}</strong></td>
            <td class="py-2 pr-2"><input type="number" min="0" step="1" max="${poaEsc(stock)}" data-stock="${poaEsc(stock)}" class="poa-qty w-full border border-gray-200 rounded-lg px-2 py-1.5 text-right" value="${row.quantity != null ? poaEsc(row.quantity) : ''}" placeholder="0"></td>
            <td class="py-2 pr-2 text-right"><span class="poa-unit-price" data-raw="${poaEsc(row.unit_price || 0)}">${poaEsc(poaFormatNumber(row.unit_price || 0))}</span></td>
            <td class="py-2 pr-2 text-right text-gray-700 font-semibold poa-line-total">0</td>
            <td class="py-2 text-center"><button type="button" class="poa-del text-red-500 hover:text-red-700">Xóa</button></td>
        `;

        tbody.appendChild(tr);
        poaRecalcRow(tr);
        poaReindexRows();
    }

    function poaCollectItems() {
        const rows = document.querySelectorAll('#poa-items tr[data-row-id]');
        const items = [];
        rows.forEach(tr => {
            const sku = poaGetField(tr, '.poa-sku').trim();
            const name = poaGetField(tr, '.poa-name').trim();
            const unit = poaGetField(tr, '.poa-unit').trim();
            const quantity = parseFloat(tr.querySelector('.poa-qty')?.value || '0') || 0;
            const qtyInput = tr.querySelector('.poa-qty');
            const unitPrice = parseFloat(poaGetField(tr, '.poa-unit-price') || '0') || 0;

            if (sku && quantity > 0 && poaValidateQty(qtyInput)) {
                items.push({ sku, name, unit, unit_price: unitPrice, amount: quantity * unitPrice, quantity, note: '' });
            }
        });
        return items;
    }

    async function poaLoadShops() {
        const fd = new FormData();
        fd.append('action', 'tgs_pos_poa_get_destinations');
        fd.append('nonce', poaNonce);

        const res = await fetch(poaAjaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' });
        const json = await res.json();

        if (!json.success) {
            throw new Error(json?.data?.message || 'Không thể tải dữ liệu chi nhánh.');
        }

        const d = json.data || {};
        poaState.currentBlogId = parseInt(d.current_blog_id || 0, 10);

        // Chi nhánh + kho HTsoft đang kết nối (nguồn đi).
        const srcBranch = String(d.source_branch || d.current_shop_name || '');
        const srcKho = String(d.source_kho || '');
        document.getElementById('poa-current-shop').value = srcBranch + (srcKho ? ' — kho ' + srcKho : '');

        // Nhân viên HTsoft gắn user WP đang đăng nhập.
        const nvEl = document.getElementById('poa-nv');
        if (nvEl) {
            if (!d.nv_mapped) {
                nvEl.value = '⚠ Chưa gán nhân viên HTsoft cho tài khoản này';
            } else {
                nvEl.value = String(d.nv_name || '') || '(đã gán — không đọc được tên)';
            }
        }

        // Lý do xuất (LYDO HTsoft) -> select, giữ mặc định XCKho nếu có.
        const reasons = Array.isArray(d.reasons) ? d.reasons : [];
        const rsel = document.getElementById('poa-reason');
        if (rsel && reasons.length) {
            rsel.innerHTML = reasons.map(r => {
                const code = String(r.code || '');
                const label = String(r.label || '');
                return `<option value="${poaEsc(code)}">${poaEsc(code)}${label ? ' — ' + poaEsc(label) : ''}</option>`;
            }).join('');
            rsel.value = 'XCKho';
            if (rsel.value !== 'XCKho' && rsel.options.length) { /* XCKho không có -> giữ option đầu */ }
        }

        // Danh mục chi nhánh HTsoft -> datalist + map "code - name" => {srid, code, name}.
        poaState.branches = Array.isArray(d.branches) ? d.branches : [];
        poaState.branchByLabel = {};
        const dl = document.getElementById('poa-branch-list');
        if (dl) {
            dl.innerHTML = '';
            poaState.branches.forEach(b => {
                const label = (b.code || '') + (b.name ? ' - ' + b.name : '');
                poaState.branchByLabel[label] = b;
                const opt = document.createElement('option');
                opt.value = label;
                dl.appendChild(opt);
            });
        }
    }

    // Khi chọn/gõ chi nhánh -> điền hidden srid/code/name (khớp nhãn "code - name") + readout.
    function poaResolveBranch() {
        const inp = document.getElementById('poa-receive-branch');
        const raw = (inp.value || '').trim();
        const b = (poaState.branchByLabel || {})[raw] || null;
        document.getElementById('poa-receive-branch-srid').value = b ? (b.srid || '') : '';
        document.getElementById('poa-receive-branch-code').value = b ? (b.code || '') : '';
        document.getElementById('poa-receive-branch-name').value = b ? (b.name || '') : '';
        const pk = document.getElementById('poa-branch-picked');
        if (pk) {
            if (b) {
                pk.textContent = (b.name || '') + ' — mã "' + (b.code || '') + '" (sẽ hiện ở "Gửi đến")';
                pk.className = 'font-medium text-green-700';
            } else {
                pk.textContent = raw ? '⚠ chưa khớp chi nhánh — chọn từ gợi ý' : '— chưa chọn —';
                pk.className = 'font-medium ' + (raw ? 'text-rose-600' : 'text-gray-700');
            }
        }
    }
    document.getElementById('poa-receive-branch')?.addEventListener('input', poaResolveBranch);
    document.getElementById('poa-receive-branch')?.addEventListener('change', poaResolveBranch);

    // Picker "Khách hàng (HTsoft)" trên form — tìm khách trong HTsoft rồi bấm chọn.
    (function poaInitCustomerPicker() {
        const searchEl = document.getElementById('poa-kh-search');
        const resultsEl = document.getElementById('poa-kh-results');
        const codeEl = document.getElementById('poa-kh-code');
        const nameEl = document.getElementById('poa-kh-name');
        const pickedEl = document.getElementById('poa-kh-picked');
        if (!searchEl || !resultsEl || !codeEl) { return; }
        let timer = null;

        function closeResults() { resultsEl.classList.add('hidden'); resultsEl.innerHTML = ''; }

        function render(rows) {
            if (!rows || !rows.length) {
                resultsEl.innerHTML = '<div class="px-3 py-2 text-sm text-gray-400">Không tìm thấy khách.</div>';
                resultsEl.classList.remove('hidden');
                return;
            }
            resultsEl.innerHTML = rows.map(r => {
                const code = poaEsc(r.code || '');
                const name = poaEsc(r.name || '');
                const phone = poaEsc(r.phone || '');
                return `<button type="button" class="poa-kh-opt w-full text-left px-3 py-2 hover:bg-gray-50 border-b last:border-b-0 text-sm"
                    data-code="${code}" data-name="${name}">
                    <span class="font-semibold">${code}</span> — ${name}${phone ? ` <span class="text-gray-400">(${phone})</span>` : ''}
                </button>`;
            }).join('');
            resultsEl.classList.remove('hidden');
        }

        function showLoading() {
            resultsEl.innerHTML = '<div class="px-3 py-2 text-sm text-gray-400">Đang tìm khách...</div>';
            resultsEl.classList.remove('hidden');
        }

        let reqId = 0;
        async function doSearch(q) {
            const my = ++reqId;
            showLoading();
            const fd = new FormData();
            fd.append('action', 'tgs_pos_poa_search_customer');
            fd.append('nonce', poaNonce);
            fd.append('q', q);
            try {
                const res = await fetch(poaAjaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' });
                const json = await res.json();
                if (my !== reqId) { return; } // bỏ kết quả cũ (gõ tiếp)
                render(json && json.success ? (json.data && json.data.rows) : []);
            } catch (e) {
                if (my !== reqId) { return; }
                resultsEl.innerHTML = '<div class="px-3 py-2 text-sm text-rose-500">Lỗi tìm khách, thử lại.</div>';
                resultsEl.classList.remove('hidden');
            }
        }

        searchEl.addEventListener('input', function () {
            // Gõ lại -> bỏ lựa chọn cũ tới khi chọn mới.
            codeEl.value = ''; nameEl.value = '';
            if (pickedEl) { pickedEl.textContent = '— chưa chọn —'; }
            const q = (searchEl.value || '').trim();
            if (timer) { clearTimeout(timer); }
            if (q.length < 2) { closeResults(); return; }
            timer = setTimeout(() => doSearch(q), 300);
        });

        resultsEl.addEventListener('click', function (e) {
            const opt = e.target.closest('.poa-kh-opt');
            if (!opt) { return; }
            const code = opt.getAttribute('data-code') || '';
            const name = opt.getAttribute('data-name') || '';
            codeEl.value = code;
            nameEl.value = name;
            if (pickedEl) { pickedEl.textContent = code + (name ? ' — ' + name : ''); }
            searchEl.value = code + (name ? ' — ' + name : '');
            closeResults();
        });

        document.addEventListener('click', function (e) {
            if (!resultsEl.contains(e.target) && e.target !== searchEl) { closeResults(); }
        });
    })();

    async function poaSearchProducts(keyword) {
        const fd = new FormData();
        fd.append('action', 'tgs_pos_poa_search_products');
        fd.append('nonce', poaNonce);
        fd.append('query', keyword || '');
        fd.append('limit', '20');

        const res = await fetch(poaAjaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' });
        const json = await res.json();
        if (!json.success) return [];
        return Array.isArray(json.data?.rows) ? json.data.rows : [];
    }

    function poaSetSearchLoading(loading) {
        const box = document.getElementById('poa-search-results');
        if (!box) return;
        let overlay = box.querySelector('.poa-search-loading');
        if (loading) {
            if (!overlay) {
                overlay = document.createElement('div');
                overlay.className = 'poa-search-loading';
                overlay.textContent = 'Đang tìm sản phẩm...';
                box.appendChild(overlay);
            }
            box.classList.remove('hidden');
        } else if (overlay) {
            overlay.remove();
        }
    }

    function poaRenderSearchResults(rows) {
        const box = document.getElementById('poa-search-results');
        poaSetSearchLoading(false);
        poaState.searchRows = (rows || []).slice().sort((a, b) => (Number(b.qty ?? b.stock_qty ?? 0) || 0) - (Number(a.qty ?? a.stock_qty ?? 0) || 0));
        rows = poaState.searchRows;
        poaState.searchIndex = rows.length ? 0 : -1;
        if (!rows.length) {
            box.classList.add('hidden');
            box.innerHTML = '';
            return;
        }

        box.innerHTML = rows.map(row => {
            const sku = poaEsc(row.sku || '');
            const name = poaEsc(row.name || '');
            const stockValue = Math.max(0, Number(row.qty ?? row.stock_qty ?? 0) || 0);
            const qty = poaEsc(poaFormatNumber(stockValue));
            const unit = poaEsc(row.unit || '');
            const unitPrice = poaEsc(row.unit_price || 0);
            return `<button type="button" class="poa-pick-item w-full text-left px-3 py-2 hover:bg-gray-50 border-b last:border-b-0" data-sku="${sku}" data-name="${name}" data-unit="${unit}" data-price="${unitPrice}" data-stock="${poaEsc(stockValue)}">
                <div class="text-sm font-medium text-gray-800">${name}</div>
                <div class="text-xs text-gray-500">SKU: ${sku} | ĐVT: ${unit || '-'} | Đơn giá: ${poaFormatNumber(unitPrice)} | Tồn: <strong class="poa-stock ${stockValue <= 0 ? 'is-empty' : ''}">${qty}</strong></div>
            </button>`;
        }).join('');

        box.classList.remove('hidden');
    }

    async function poaSubmit() {
        poaResolveBranch();
        const branchSrid = (document.getElementById('poa-receive-branch-srid').value || '').trim();
        const branchInputRaw = (document.getElementById('poa-receive-branch').value || '').trim();
        const khCode = (document.getElementById('poa-kh-code').value || '').trim();
        const khName = (document.getElementById('poa-kh-name').value || '').trim();
        const reason = (document.getElementById('poa-reason').value || '').trim() || 'XCKho';
        const note = (document.getElementById('poa-note').value || '').trim();
        const items = poaCollectItems();

        const invalidQty = Array.from(document.querySelectorAll('#poa-items .poa-qty')).some(input => !poaValidateQty(input));
        if (invalidQty) {
            poaToast('Số lượng điều chuyển không được vượt quá tồn hiện tại.', 'error');
            return;
        }

        if (branchInputRaw && !branchSrid) {
            poaToast('Chi nhánh HTsoft không hợp lệ — chọn lại từ gợi ý.', 'error');
            return;
        }
        if (!branchSrid) {
            poaToast('Vui lòng chọn chi nhánh HTsoft nhận.', 'error');
            return;
        }
        if (!khCode) {
            poaToast('Vui lòng chọn Khách hàng cho phiếu.', 'error');
            return;
        }
        if (!items.length) {
            poaToast('Vui lòng thêm ít nhất 1 sản phẩm hợp lệ.', 'error');
            return;
        }

        const btn = document.getElementById('poa-submit');
        btn.disabled = true;
        btn.style.opacity = '0.65';

        try {
            const fd = new FormData();
            fd.append('action', 'tgs_pos_poa_create_request');
            fd.append('nonce', poaNonce);
            fd.append('htsoft_srid_to', branchSrid);
            fd.append('htsoft_branch_to_code', (document.getElementById('poa-receive-branch-code').value || ''));
            fd.append('htsoft_branch_to_name', (document.getElementById('poa-receive-branch-name').value || ''));
            fd.append('htsoft_kh_code', khCode);
            fd.append('htsoft_kh_name', khName);
            fd.append('htsoft_reason_code', reason);
            fd.append('note', note);
            fd.append('items', JSON.stringify(items));

            const res = await fetch(poaAjaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' });
            const json = await res.json();

            if (!json.success) {
                throw new Error(json?.data?.message || 'Không thể tạo phiếu đề nghị điều chuyển.');
            }

            const data = json.data || {};
            poaToast(`Đã tạo phiếu ${data.po_code || ''}`.trim(), 'success');

            const redirectUrl = data.list_url || '<?php echo esc_js(home_url('pos-transfer-request')); ?>';
            if (redirectUrl) {
                setTimeout(() => {
                    window.location.href = redirectUrl;
                }, 450);
            }
        } catch (err) {
            poaToast(err.message || 'Có lỗi xảy ra.', 'error');
        } finally {
            btn.disabled = false;
            btn.style.opacity = '1';
        }
    }

    document.addEventListener('click', function (e) {
        const delBtn = e.target.closest('.poa-del');
        if (delBtn) {
            e.preventDefault();
            delBtn.closest('tr')?.remove();
            poaReindexRows();
            return;
        }

        const topPickBtn = e.target.closest('.poa-pick-item');
        if (topPickBtn) {
            e.preventDefault();
            const row = {
                sku: topPickBtn.getAttribute('data-sku') || '',
                name: topPickBtn.getAttribute('data-name') || '',
                unit: topPickBtn.getAttribute('data-unit') || '',
                unit_price: parseFloat(topPickBtn.getAttribute('data-price') || '0') || 0,
                qty: parseFloat(topPickBtn.getAttribute('data-stock') || '0') || 0,
            };
            const sku = row.sku;

            if (row.qty <= 0) {
                poaToast('Sản phẩm này hiện đã hết tồn, không thể điều chuyển.', 'error');
                return;
            }

            const existing = Array.from(document.querySelectorAll('.poa-sku')).find(element => (element.textContent || '').trim() === sku);
            if (existing) {
                const tr = existing.closest('tr');
                const qty = tr?.querySelector('.poa-qty');
                if (qty) {
                    const oldQty = parseFloat(qty.value || '0') || 0;
                    const nextQty = oldQty + 1;
                    const stock = Number(qty.dataset.stock || 0) || 0;
                    if (nextQty > stock) {
                        poaToast('Số lượng đã đạt mức tồn hiện tại.', 'error');
                        return;
                    }
                    qty.value = String(nextQty);
                    qty.focus();
                    qty.select();
                }
                poaApplyProductToRow(tr, row);
            } else {
                poaAddRow({ ...row, quantity: 1 });
            }

            document.getElementById('poa-search-results').classList.add('hidden');
            document.getElementById('poa-search').value = '';
            return;
        }

        const box = document.getElementById('poa-search-results');
        const input = document.getElementById('poa-search');
        if (box && input && !box.contains(e.target) && e.target !== input) {
            box.classList.add('hidden');
        }
    });

    document.addEventListener('DOMContentLoaded', async function () {
        try {
            await poaLoadShops();
        } catch (err) {
            poaToast(err.message || 'Không thể tải danh sách shop.', 'error');
        }

        document.getElementById('poa-submit')?.addEventListener('click', poaSubmit);

        const searchInput = document.getElementById('poa-search');
        searchInput?.addEventListener('keydown', function (e) {
            if (!poaState.searchRows.length) return;
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                e.preventDefault();
                const delta = e.key === 'ArrowDown' ? 1 : -1;
                poaState.searchIndex = (poaState.searchIndex + delta + poaState.searchRows.length) % poaState.searchRows.length;
                document.querySelectorAll('.poa-pick-item').forEach((item, index) => item.classList.toggle('bg-blue-50', index === poaState.searchIndex));
            } else if (e.key === 'Enter' && poaState.searchIndex >= 0) {
                e.preventDefault();
                document.querySelectorAll('.poa-pick-item')[poaState.searchIndex]?.click();
            } else if (e.key === 'Escape') {
                document.getElementById('poa-search-results')?.classList.add('hidden');
            }
        });
        searchInput?.addEventListener('input', function () {
            const q = (this.value || '').trim();

            clearTimeout(poaState.searchTimer);
            poaState.searchTimer = setTimeout(async () => {
                if (q.length < 1) {
                    poaSetSearchLoading(false);
                    poaRenderSearchResults([]);
                    return;
                }

                try {
                    const requestId = ++poaState.searchRequestId;
                    poaSetSearchLoading(true);
                    const rows = await poaSearchProducts(q);
                    if (requestId !== poaState.searchRequestId || searchInput.value.trim() !== q) return;
                    poaRenderSearchResults(rows);
                } catch (_) {
                    poaSetSearchLoading(false);
                    poaRenderSearchResults([]);
                }
            }, 220);
        });

        document.getElementById('poa-items')?.addEventListener('input', function (e) {
            const input = e.target;
            if (!(input instanceof HTMLInputElement)) return;

            if (input.classList.contains('poa-qty')) {
                const tr = input.closest('tr');
                poaValidateQty(input);
                poaRecalcRow(tr);
            }
        });

    });
</script>

<?php tgs_pos_layout_footer(); ?>
