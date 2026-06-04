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
include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-sidebar.php';
include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-layout-common.php';

tgs_pos_layout_header('POS Transfer Request Create', 'transfer_request');
?>

<div class="flex-1 overflow-y-auto p-6">
    <div class="flex items-center justify-between mb-4">
        <div class="flex items-center gap-3">
            <button id="mobile-menu-toggle"
                class="w-10 h-10 bg-cyan-600 text-white rounded-lg flex items-center justify-center lg:hidden"
                style="background-color: var(--pos-accent);" onclick="toggleMobileMenu()">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                </svg>
            </button>
            <h1 class="text-xl font-bold pos-accent mb-0">Tạo phiếu đề nghị điều chuyển</h1>
        </div>
        <a href="<?php echo esc_url(home_url('pos-transfer-request')); ?>" class="text-sm text-gray-500 hover:text-gray-700">← Danh sách phiếu</a>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 mb-4">
        <div class="lg:col-span-2 bg-white rounded-xl shadow-sm border border-gray-200 p-4">
            <h2 class="text-sm font-semibold text-gray-700 mb-3">Thông tin phiếu</h2>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                <div>
                    <label class="text-xs text-gray-600">Shop gửi</label>
                    <input id="poa-current-shop" type="text" class="w-full mt-1 border border-gray-200 rounded-lg px-3 py-2 text-sm bg-gray-50" readonly>
                </div>
                <div>
                    <label class="text-xs text-gray-600">Shop nhận</label>
                    <select id="poa-receive-shop" class="w-full mt-1 border border-gray-200 rounded-lg px-3 py-2 text-sm">
                        <option value="">-- Chọn shop nhận --</option>
                    </select>
                </div>
                <div class="md:col-span-2">
                    <label class="text-xs text-gray-600">Ghi chú phiếu</label>
                    <textarea id="poa-note" rows="2" class="w-full mt-1 border border-gray-200 rounded-lg px-3 py-2 text-sm" placeholder="Ghi chú bổ sung (nếu có)"></textarea>
                </div>
            </div>
        </div>

        <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4">
            <h2 class="text-sm font-semibold text-gray-700 mb-3">Tìm sản phẩm</h2>
            <div class="relative">
                <input id="poa-search" type="text" class="w-full border border-gray-200 rounded-lg px-3 py-2 text-sm"
                    placeholder="Nhập SKU hoặc tên sản phẩm...">
                <div id="poa-search-results" class="hidden absolute z-10 w-full mt-1 bg-white border border-gray-200 rounded-lg shadow-lg max-h-72 overflow-y-auto"></div>
            </div>
            <p class="text-xs text-gray-500 mt-2">Mẹo: nhập từ khóa để chọn nhanh sản phẩm vào phiếu.</p>
        </div>
    </div>

    <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4">
        <div class="overflow-x-auto pos-table-scroll-frame">
            <table class="min-w-full text-sm pos-table-sticky-head">
                <thead>
                    <tr class="text-left text-gray-600 border-b">
                        <th class="py-2 pr-2 w-14">#</th>
                        <th class="py-2 pr-2 min-w-[170px]">SKU</th>
                        <th class="py-2 pr-2 min-w-[300px]">Tên sản phẩm</th>
                        <th class="py-2 pr-2 w-20">Đơn vị</th>
                        <th class="py-2 pr-2 w-24">Số lượng</th>
                        <th class="py-2 pr-2 w-28">Đơn giá</th>
                        <th class="py-2 pr-2 w-32">Thành tiền</th>
                        <th class="py-2 w-16"></th>
                    </tr>
                </thead>
                <tbody id="poa-items">
                    <tr id="poa-empty-row">
                        <td colspan="8" class="text-center text-gray-400 py-6">Chưa có sản phẩm. Hãy tìm sản phẩm ở ô tìm kiếm phía trên.</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 pt-4 border-t border-gray-100">
            <div class="text-sm text-gray-600">Tổng số dòng: <strong id="poa-total-items">0</strong></div>
            <button id="poa-submit" type="button" class="px-4 py-2 rounded-lg text-white text-sm font-medium"
                style="background-color: var(--pos-accent);">Tạo phiếu đề nghị điều chuyển</button>
        </div>
    </div>

    <div id="poa-toast" class="hidden fixed bottom-4 right-4 px-4 py-3 rounded-lg text-sm text-white shadow-lg"></div>
</div>

<style>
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

    .mobile-menu-overlay {
        display: none;
        position: fixed;
        inset: 0;
        background: rgba(0, 0, 0, 0.5);
        z-index: 40;
    }

    .mobile-menu-overlay.active {
        display: block;
    }

    @media (max-width: 1024px) {
        .sidebar-panel {
            position: fixed !important;
            left: 0;
            top: 0;
            height: 100vh;
            transform: translateX(-100%);
            transition: transform 0.3s ease;
            z-index: 50;
        }

        .sidebar-panel.open {
            transform: translateX(0);
        }

        #mobile-menu-toggle {
            display: flex !important;
        }
    }

    @media (min-width: 1025px) {
        #mobile-menu-toggle {
            display: none !important;
        }
    }
</style>

<div class="mobile-menu-overlay" id="mobile-menu-overlay" onclick="closeMobileMenu()"></div>

<script>
    const poaNonce = '<?php echo esc_js($nonce); ?>';
    const poaAjaxUrl = '<?php echo esc_js(admin_url('admin-ajax.php')); ?>';
    const poaState = {
        currentBlogId: 0,
        shops: [],
        rowSeed: 0,
        searchTimer: null,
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

    function poaRecalcRow(tr) {
        if (!tr) return;
        const qty = parseFloat(tr.querySelector('.poa-qty')?.value || '0') || 0;
        const unitPrice = parseFloat(tr.querySelector('.poa-unit-price')?.value || '0') || 0;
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

        const skuInput = tr.querySelector('.poa-sku');
        const nameInput = tr.querySelector('.poa-name');
        const unitInput = tr.querySelector('.poa-unit');
        const unitPriceInput = tr.querySelector('.poa-unit-price');

        if (skuInput) skuInput.value = sku;
        if (nameInput) nameInput.value = name;
        if (unitInput) unitInput.value = unit;
        if (unitPriceInput) unitPriceInput.value = String(unitPrice);

        poaRecalcRow(tr);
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
            tbody.innerHTML = '<tr id="poa-empty-row"><td colspan="8" class="text-center text-gray-400 py-6">Chưa có sản phẩm. Hãy tìm sản phẩm ở ô tìm kiếm phía trên.</td></tr>';
        }
    }

    function poaAddRow(row = {}) {
        const tbody = document.getElementById('poa-items');
        const empty = document.getElementById('poa-empty-row');
        if (empty) empty.remove();

        poaState.rowSeed += 1;
        const rid = poaState.rowSeed;
        const tr = document.createElement('tr');
        tr.setAttribute('data-row-id', String(rid));
        tr.className = 'border-b last:border-b-0';
        tr.innerHTML = `
            <td class="py-2 pr-2 text-gray-500 poa-no"></td>
            <td class="py-2 pr-2"><input class="poa-sku w-full border border-gray-200 rounded-lg px-2 py-1.5 bg-gray-50 text-gray-700" value="${poaEsc(row.sku || '')}" readonly></td>
            <td class="py-2 pr-2"><input class="poa-name w-full border border-gray-200 rounded-lg px-2 py-1.5 bg-gray-50 text-gray-700" value="${poaEsc(row.name || '')}" readonly></td>
            <td class="py-2 pr-2"><input class="poa-unit w-full border border-gray-200 rounded-lg px-2 py-1.5 bg-gray-50 text-gray-700" value="${poaEsc(row.unit || '')}" placeholder="Đơn vị" readonly></td>
            <td class="py-2 pr-2"><input type="number" min="0" step="1" class="poa-qty w-full border border-gray-200 rounded-lg px-2 py-1.5 text-right" value="${row.quantity != null ? poaEsc(row.quantity) : ''}" placeholder="0"></td>
            <td class="py-2 pr-2"><input type="number" min="0" step="1" class="poa-unit-price w-full border border-gray-200 rounded-lg px-2 py-1.5 text-right bg-gray-50 text-gray-700" value="${row.unit_price != null ? poaEsc(row.unit_price) : ''}" placeholder="0" readonly></td>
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
            const sku = (tr.querySelector('.poa-sku')?.value || '').trim();
            const name = (tr.querySelector('.poa-name')?.value || '').trim();
            const unit = (tr.querySelector('.poa-unit')?.value || '').trim();
            const quantity = parseFloat(tr.querySelector('.poa-qty')?.value || '0') || 0;
            const unitPrice = parseFloat(tr.querySelector('.poa-unit-price')?.value || '0') || 0;

            if (sku && quantity > 0) {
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

    function poaRenderSearchResults(rows) {
        const box = document.getElementById('poa-search-results');
        if (!rows.length) {
            box.classList.add('hidden');
            box.innerHTML = '';
            return;
        }

        box.innerHTML = rows.map(row => {
            const sku = poaEsc(row.sku || '');
            const name = poaEsc(row.name || '');
            const qty = poaEsc(poaInt(row.qty || 0));
            const unit = poaEsc(row.unit || '');
            const unitPrice = poaEsc(row.unit_price || 0);
            return `<button type="button" class="poa-pick-item w-full text-left px-3 py-2 hover:bg-gray-50 border-b last:border-b-0" data-sku="${sku}" data-name="${name}" data-unit="${unit}" data-price="${unitPrice}">
                <div class="text-sm font-medium text-gray-800">${name}</div>
                <div class="text-xs text-gray-500">SKU: ${sku} | ĐVT: ${unit || '-'} | Đơn giá: ${poaFormatNumber(unitPrice)} | Tồn: ${qty}</div>
            </button>`;
        }).join('');

        box.classList.remove('hidden');
    }

    async function poaSubmit() {
        const receiveShop = parseInt(document.getElementById('poa-receive-shop').value || '0', 10);
        const note = (document.getElementById('poa-note').value || '').trim();
        const items = poaCollectItems();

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

    function toggleMobileMenu() {
        const sidebar = document.querySelector('.sidebar-panel');
        const overlay = document.getElementById('mobile-menu-overlay');
        if (!sidebar || !overlay) return;
        sidebar.classList.toggle('open');
        overlay.classList.toggle('active');
    }

    function closeMobileMenu() {
        const sidebar = document.querySelector('.sidebar-panel');
        const overlay = document.getElementById('mobile-menu-overlay');
        if (!sidebar || !overlay) return;
        sidebar.classList.remove('open');
        overlay.classList.remove('active');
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
            };
            const sku = row.sku;

            const existing = Array.from(document.querySelectorAll('.poa-sku')).find(input => (input.value || '').trim() === sku);
            if (existing) {
                const tr = existing.closest('tr');
                const qty = tr?.querySelector('.poa-qty');
                if (qty) {
                    const oldQty = parseFloat(qty.value || '0') || 0;
                    qty.value = String(oldQty + 1);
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
        searchInput?.addEventListener('input', function () {
            const q = (this.value || '').trim();

            clearTimeout(poaState.searchTimer);
            poaState.searchTimer = setTimeout(async () => {
                if (q.length < 1) {
                    poaRenderSearchResults([]);
                    return;
                }

                try {
                    const rows = await poaSearchProducts(q);
                    poaRenderSearchResults(rows);
                } catch (_) {
                    poaRenderSearchResults([]);
                }
            }, 220);
        });

        document.getElementById('poa-items')?.addEventListener('input', function (e) {
            const input = e.target;
            if (!(input instanceof HTMLInputElement)) return;

            if (input.classList.contains('poa-qty')) {
                const tr = input.closest('tr');
                poaRecalcRow(tr);
            }
        });
    });
</script>

<?php tgs_pos_layout_footer(); ?>
