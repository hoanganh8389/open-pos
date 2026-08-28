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
                    <label class="text-xs text-gray-600">Shop gửi</label>
                    <input id="poa-current-shop" type="text" class="w-full mt-1 border border-gray-200 rounded-lg px-3 py-2 text-sm bg-gray-50" readonly>
                </div>
                <div>
                    <label class="text-xs text-gray-600">Shop nhận</label>
                    <div class="poa-select2 select2 mt-1" data-select2-for="poa-receive-shop">
                        <input id="poa-receive-shop-search" type="search" class="poa-select2__search w-full border border-gray-200 rounded-lg px-3 py-2 text-sm" placeholder="Tìm shop nhận..." autocomplete="off">
                        <div id="poa-receive-shop-results" class="poa-select2__results hidden"></div>
                    </div>
                    <select id="poa-receive-shop" class="poa-select2__native hidden" aria-hidden="true" tabindex="-1">
                        <option value="">-- Chọn shop nhận --</option>
                    </select>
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
        shops: [],
        rowSeed: 0,
        searchTimer: null,
        searchRequestId: 0,
        searchRows: [],
        searchIndex: -1,
        shopIndex: -1,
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

    function poaRenderShopResults(query = '') {
        const box = document.getElementById('poa-receive-shop-results');
        const needle = query.trim().toLowerCase();
        const shops = poaState.shops.filter(shop => String(shop.name || '').toLowerCase().includes(needle));
        box.innerHTML = shops.map((shop, index) => `<button type="button" class="poa-select2__option ${index === poaState.shopIndex ? 'is-active' : ''}" data-shop-id="${poaEsc(shop.id)}">${poaEsc(shop.name || ('Shop #' + shop.id))}</button>`).join('');
        box.classList.toggle('hidden', shops.length === 0);
    }

    function poaSelectShop(shopId) {
        const sel = document.getElementById('poa-receive-shop');
        const shop = poaState.shops.find(item => String(item.id) === String(shopId));
        if (!shop) return;
        sel.value = String(shop.id);
        document.getElementById('poa-receive-shop-search').value = shop.name || '';
        document.getElementById('poa-receive-shop-results').classList.add('hidden');
        poaState.shopIndex = -1;
    }

    async function poaLoadShops() {
        const fd = new FormData();
        fd.append('action', 'tgs_pos_poa_get_destinations');
        fd.append('nonce', poaNonce);

        const res = await fetch(poaAjaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' });
        const json = await res.json();

        if (!json.success) {
            throw new Error(json?.data?.message || 'Không thể tải danh sách shop nhận.');
        }

        const d = json.data || {};
        poaState.currentBlogId = parseInt(d.current_blog_id || 0, 10);
        poaState.shops = Array.isArray(d.shops) ? d.shops : [];

        document.getElementById('poa-current-shop').value = `${d.current_shop_name || ''}${d.current_shop_address ? ' - ' + d.current_shop_address : ''}`;

        const sel = document.getElementById('poa-receive-shop');
        sel.innerHTML = '<option value="">-- Chọn shop nhận --</option>';
        poaState.shops.forEach(shop => {
            const opt = document.createElement('option');
            opt.value = String(shop.id || '');
            opt.textContent = shop.name || ('Shop #' + String(shop.id || ''));
            sel.appendChild(opt);
        });
    }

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
        const receiveShop = parseInt(document.getElementById('poa-receive-shop').value || '0', 10);
        const note = (document.getElementById('poa-note').value || '').trim();
        const items = poaCollectItems();

        const invalidQty = Array.from(document.querySelectorAll('#poa-items .poa-qty')).some(input => !poaValidateQty(input));
        if (invalidQty) {
            poaToast('Số lượng điều chuyển không được vượt quá tồn hiện tại.', 'error');
            return;
        }

        if (!receiveShop) {
            poaToast('Vui lòng chọn shop nhận.', 'error');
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
            fd.append('receive_blog_id', String(receiveShop));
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

        const shopBox = document.getElementById('poa-receive-shop-results');
        const shopInput = document.getElementById('poa-receive-shop-search');
        if (shopBox && shopInput && !shopBox.contains(e.target) && e.target !== shopInput) {
            shopBox.classList.add('hidden');
        }

        const shopOption = e.target.closest('.poa-select2__option');
        if (shopOption) {
            poaSelectShop(shopOption.getAttribute('data-shop-id'));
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

        const shopSearch = document.getElementById('poa-receive-shop-search');
        shopSearch?.addEventListener('focus', () => poaRenderShopResults(shopSearch.value));
        shopSearch?.addEventListener('input', () => { poaState.shopIndex = -1; poaRenderShopResults(shopSearch.value); });
        shopSearch?.addEventListener('keydown', function (e) {
            const options = Array.from(document.querySelectorAll('#poa-receive-shop-results .poa-select2__option'));
            if (!options.length) return;
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                e.preventDefault();
                poaState.shopIndex = (poaState.shopIndex + (e.key === 'ArrowDown' ? 1 : -1) + options.length) % options.length;
                options.forEach((option, index) => option.classList.toggle('is-active', index === poaState.shopIndex));
            } else if (e.key === 'Enter' && poaState.shopIndex >= 0) {
                e.preventDefault();
                poaSelectShop(options[poaState.shopIndex].dataset.shopId);
            } else if (e.key === 'Escape') {
                document.getElementById('poa-receive-shop-results')?.classList.add('hidden');
            }
        });
    });
</script>

<?php tgs_pos_layout_footer(); ?>
