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
$edit_po_id = isset($_GET['edit_po_id']) ? absint($_GET['edit_po_id']) : 0;
include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-layout-common.php';

tgs_pos_layout_header('POS Transfer Request Create', 'transfer_request');
?>

<div class="pos-page-shell flex-1 overflow-y-auto p-4">
    <div class="pos-page-topbar">
        <div class="pos-page-title-wrap">
            <h1 class="pos-page-title"><?php echo $edit_po_id ? 'Sửa phiếu đề nghị điều chuyển' : 'Tạo phiếu đề nghị điều chuyển'; ?></h1>
        </div>
        <div class="pos-page-topbar-actions"><a href="<?php echo esc_url(home_url('pos-transfer-request')); ?>" class="pos-btn pos-btn-secondary">← Danh sách phiếu</a></div>
    </div>

    <div class="poa-create-top grid grid-cols-1 gap-3 mb-3">
        <div class="poa-create-info pos-page-card bg-white rounded-xl shadow-sm border border-gray-200 p-3">
            <h2 class="text-sm font-semibold text-gray-700 mb-2">Thông tin phiếu</h2>
            <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-2">
                <div>
                    <label class="text-xs text-gray-600">Chi nhánh gửi (nguồn)</label>
                    <input id="poa-current-shop" type="text" class="w-full mt-0.5 border border-gray-200 rounded-lg px-2 py-1.5 text-sm bg-gray-50" readonly>
                </div>
                <div>
                    <label class="text-xs text-gray-600">Nhân viên (HTsoft)</label>
                    <input id="poa-nv" type="text" class="w-full mt-0.5 border border-gray-200 rounded-lg px-2 py-1.5 text-sm bg-gray-50" readonly placeholder="—">
                </div>
                <div>
                    <label class="text-xs text-gray-600">Gửi tới chi nhánh (HTsoft) <span class="text-rose-500">*</span></label>
                    <input id="poa-receive-branch" type="text" list="poa-branch-list" autocomplete="off"
                           class="w-full mt-0.5 border border-gray-200 rounded-lg px-2 py-1.5 text-sm"
                           placeholder="Gõ mã/tên chi nhánh (vd HOTGS, CNTEST, 26001Plus)...">
                    <datalist id="poa-branch-list"></datalist>
                    <input type="hidden" id="poa-receive-branch-srid">
                    <input type="hidden" id="poa-receive-branch-code">
                    <input type="hidden" id="poa-receive-branch-name">
                    <p class="text-[11px] mt-0.5">Đã chọn: <span id="poa-branch-picked" class="font-medium text-gray-700">— chưa chọn —</span></p>
                </div>
                <div>
                    <label class="text-xs text-gray-600">Khách hàng <span class="text-rose-500">*</span></label>
                    <div class="relative mt-0.5">
                        <input id="poa-kh-search" type="text" autocomplete="off"
                               class="w-full border border-gray-200 rounded-lg px-2 py-1.5 text-sm"
                               placeholder="Tìm khách theo tên / SĐT / mã...">
                        <div id="poa-kh-results" class="hidden absolute left-0 right-0 top-full z-40 bg-white border border-gray-200 rounded-lg shadow-lg max-h-60 overflow-auto mt-1"></div>
                    </div>
                    <input type="hidden" id="poa-kh-code">
                    <input type="hidden" id="poa-kh-name">
                    <p class="text-[11px] text-gray-500 mt-0.5">Đang chọn: <span id="poa-kh-picked" class="font-medium text-gray-700">— chưa chọn —</span></p>
                </div>
                <div>
                    <label class="text-xs text-gray-600">Lý do xuất</label>
                    <select id="poa-reason" class="w-full mt-0.5 border border-gray-200 rounded-lg px-2 py-1.5 text-sm bg-white">
                        <option value="XCKho">XCKho — Xuất chuyển kho</option>
                    </select>
                </div>
                <div class="md:col-span-2 xl:col-span-3">
                    <label class="text-xs text-gray-600">Ghi chú phiếu</label>
                    <textarea id="poa-note" rows="1" class="w-full mt-0.5 border border-gray-200 rounded-lg px-2 py-1.5 text-sm" placeholder="Ghi chú bổ sung (nếu có)"></textarea>
                </div>
            </div>
        </div>

        <div class="pos-page-card bg-white rounded-xl shadow-sm border border-gray-200 p-3 self-start">
            <div class="flex items-center justify-between gap-2 mb-2">
                <h2 class="text-sm font-semibold text-gray-700">Tìm sản phẩm</h2>
                <button id="poa-open-import" type="button" class="pos-btn pos-btn-secondary pos-btn-sm">⇧ Nhập Excel</button>
            </div>
            <div class="relative">
                <input id="poa-search" type="text" class="w-full border border-gray-200 rounded-lg px-3 py-2 text-sm"
                    placeholder="Nhập SKU hoặc tên sản phẩm...">
                <div id="poa-search-results" class="hidden absolute z-10 w-[min(680px,calc(100vw-2rem))] mt-1 bg-white border border-gray-200 rounded-lg shadow-lg max-h-72 overflow-y-auto"></div>
            </div>
            <label class="mt-2 inline-flex cursor-pointer items-center gap-2 text-sm text-gray-700">
                <input id="poa-allow-duplicate-sku" type="checkbox" class="h-4 w-4" checked>
                Cho phép trùng mã hàng <span class="text-xs text-gray-400">(dùng cho nhiều lô/HSD)</span>
            </label>
            <p class="text-xs text-gray-500 mt-1">Quét SKU/barcode khớp duy nhất để thêm nhanh.</p>
        </div>
    </div>

    <div class="pos-page-card bg-white rounded-xl shadow-sm border border-gray-200 p-3">
        <div class="overflow-x-auto pos-table-scroll-frame">
            <table class="min-w-full text-sm pos-table-sticky-head" data-smart-grid-filters="false" data-smart-grid-sort="false">
                <thead>
                    <tr class="text-left text-gray-600 border-b">
                        <th class="py-2 pr-2 w-14">#</th>
                        <th class="py-2 pr-2 min-w-[170px]">SKU</th>
                        <th class="py-2 pr-2 min-w-[300px]">Tên sản phẩm</th>
                        <th class="py-2 pr-2 w-20">ĐVT CB</th>
                        <th class="py-2 pr-2 w-20">Tồn</th>
                        <th class="py-2 pr-2 w-24">SL ĐVT CB</th>
                        <th class="py-2 pr-2 w-28">ĐG CB</th>
                        <th class="py-2 pr-2 w-32">Thành tiền</th>
                        <th class="py-2 pr-2 min-w-[140px]">Ghi chú</th>
                        <th class="py-2 pr-2 w-28">Số lô</th>
                        <th class="py-2 pr-2 w-32">Hạn dùng</th>
                        <th class="py-2 w-16"></th>
                    </tr>
                </thead>
                <tbody id="poa-items">
                    <tr id="poa-empty-row">
                        <td colspan="12" class="text-center text-gray-400 py-6">Chưa có sản phẩm. Hãy tìm sản phẩm ở ô tìm kiếm phía trên.</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="pos-form-actions flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 pt-4 border-t border-gray-100">
            <div class="text-sm text-gray-600">Tổng số dòng: <strong id="poa-total-items">0</strong></div>
            <button id="poa-submit" type="button" class="pos-btn pos-btn-primary"><?php echo $edit_po_id ? 'Lưu và đồng bộ HTsoft' : 'Tạo phiếu đề nghị điều chuyển'; ?></button>
        </div>
    </div>

    <div id="poa-toast" class="hidden fixed bottom-4 right-4 px-4 py-3 rounded-lg text-sm text-white shadow-lg"></div>
</div>

<div id="poa-import-modal" class="fixed inset-0 z-50 hidden items-center justify-center p-4" aria-hidden="true">
    <div class="fixed inset-0 bg-slate-950/40" data-poa-import-close="1"></div>
    <section class="relative z-10 flex w-full max-w-6xl max-h-[90vh] flex-col overflow-hidden rounded-xl bg-white shadow-2xl" role="dialog" aria-modal="true" aria-labelledby="poa-import-title">
        <header class="flex items-center justify-between border-b px-5 py-3">
            <div>
                <h2 id="poa-import-title" class="text-base font-semibold text-slate-800">Nhập sản phẩm từ Excel</h2>
                <p class="mt-0.5 text-xs text-slate-500">Chỉ nhận dòng có Mã hàng và Số lượng. Đơn vị, đơn giá, CK và thuế lấy theo danh mục hiện tại.</p>
            </div>
            <button type="button" class="text-2xl leading-none text-slate-400 hover:text-slate-700" data-poa-import-close="1" aria-label="Đóng">×</button>
        </header>
        <div class="grid gap-3 overflow-y-auto p-5 lg:grid-cols-[260px_minmax(0,1fr)]">
            <aside class="space-y-3 rounded-lg border border-slate-200 bg-slate-50 p-3">
                <button id="poa-download-import-template" type="button" class="pos-btn pos-btn-secondary w-full">⇩ Tải mẫu nhập liệu</button>
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-700" for="poa-import-file">Chọn file Excel</label>
                    <input id="poa-import-file" type="file" accept=".xls,.xlsx,.csv,application/vnd.ms-excel,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,text/csv" class="block w-full text-xs">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-slate-700" for="poa-import-sheet">Sheet dữ liệu</label>
                    <select id="poa-import-sheet" class="w-full rounded-lg border border-slate-300 px-2 py-1.5 text-sm" disabled></select>
                </div>
                <label class="flex items-center gap-2 text-xs text-slate-700"><input id="poa-import-allow-duplicates" type="checkbox" checked> Giữ riêng dòng trùng mã hàng</label>
                <p id="poa-import-status" class="min-h-10 text-xs leading-5 text-slate-500" aria-live="polite">Tải file để xem trước dữ liệu.</p>
            </aside>
            <div class="min-w-0 overflow-auto rounded-lg border border-slate-200">
                <table class="min-w-full text-xs">
                    <thead class="sticky top-0 bg-slate-100 text-left text-slate-600"><tr><th class="px-2 py-2">Dòng</th><th class="px-2 py-2">Mã hàng</th><th class="px-2 py-2">Tên hàng</th><th class="px-2 py-2 text-right">Số lượng</th><th class="px-2 py-2">Đơn vị</th><th class="px-2 py-2 text-right">Đơn giá</th><th class="px-2 py-2">Ghi chú</th><th class="px-2 py-2">Kiểm tra</th></tr></thead>
                    <tbody id="poa-import-preview"><tr><td colspan="8" class="px-3 py-8 text-center text-slate-400">Chưa có dữ liệu để xem trước.</td></tr></tbody>
                </table>
            </div>
        </div>
        <footer class="flex items-center justify-end gap-2 border-t px-5 py-3">
            <button type="button" class="pos-btn pos-btn-secondary" data-poa-import-close="1">Hủy bỏ</button>
            <button id="poa-confirm-import" type="button" class="pos-btn pos-btn-primary" disabled>Đồng ý nhập</button>
        </footer>
    </section>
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
    .poa-create-top { grid-template-columns: minmax(0, 1fr); }
    @media (min-width: 1024px) {
        .poa-create-top { grid-template-columns: minmax(0, 3fr) minmax(0, 2fr); }
    }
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
    #poa-import-modal:not(.hidden) { display: flex; }
    .poa-import-row-error { background: #fff1f2; color: #9f1239; }

</style>


<script>
    const poaNonce = '<?php echo esc_js($nonce); ?>';
    const poaAjaxUrl = '<?php echo esc_js(admin_url('admin-ajax.php')); ?>';
    const poaEditId = <?php echo (int) $edit_po_id; ?>;
    const poaState = {
        currentBlogId: 0,
        rowSeed: 0,
        searchTimer: null,
        searchRequestId: 0,
        searchRows: [],
        searchIndex: -1,
        importWorkbook: null,
        importRows: [],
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
        const tr = input.closest('tr');
        const sku = (tr?.querySelector('.poa-sku')?.textContent || '').trim();
        const otherQty = sku ? Array.from(document.querySelectorAll('#poa-items tr[data-row-id]'))
            .filter(row => row !== tr && (row.querySelector('.poa-sku')?.textContent || '').trim() === sku)
            .reduce((total, row) => total + (Number(row.querySelector('.poa-qty')?.value) || 0), 0) : 0;
        const maximum = Math.max(0, stock - otherQty);
        const value = Math.max(0, Number(input.value || 0) || 0);
        if (value > maximum) {
            input.value = String(maximum);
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
            tbody.innerHTML = '<tr id="poa-empty-row"><td colspan="12" class="text-center text-gray-400 py-6">Chưa có sản phẩm. Hãy tìm sản phẩm ở ô tìm kiếm phía trên.</td></tr>';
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
            <td class="py-2 pr-2"><input type="text" class="poa-line-note w-full border border-gray-200 rounded-lg px-2 py-1.5" value="${poaEsc(row.note || '')}" placeholder="Ghi chú"></td>
            <td class="py-2 pr-2"><input type="text" class="poa-lot-no w-full border border-gray-200 rounded-lg px-2 py-1.5" value="${poaEsc(row.lot_no || '')}" maxlength="100" placeholder="Số lô"></td>
            <td class="py-2 pr-2"><input type="date" class="poa-exp-date w-full border border-gray-200 rounded-lg px-2 py-1.5" value="${poaEsc(row.exp_date || '')}"></td>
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
            const note = (tr.querySelector('.poa-line-note')?.value || '').trim();
            const lot_no = (tr.querySelector('.poa-lot-no')?.value || '').trim();
            const exp_date = (tr.querySelector('.poa-exp-date')?.value || '').trim();

            if (sku && quantity > 0 && poaValidateQty(qtyInput)) {
                items.push({ sku, name, unit, unit_price: unitPrice, amount: quantity * unitPrice, quantity, note, lot_no, exp_date });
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

    function poaIsExactProductCode(row, keyword) {
        const query = String(keyword || '').trim().toUpperCase();
        if (!query) return false;
        return [row?.sku, row?.barcode_main]
            .some(code => String(code || '').trim().toUpperCase() === query);
    }

    function poaPickProduct(row) {
        const sku = String(row?.sku || '').trim();
        const stock = Math.max(0, Number(row?.qty ?? row?.stock_qty ?? 0) || 0);
        if (!sku) return false;
        if (stock <= 0) {
            poaToast('Sản phẩm này hiện đã hết tồn, không thể điều chuyển.', 'error');
            return false;
        }

        const normalizedRow = { ...row, sku, qty: stock };
        const existingRows = Array.from(document.querySelectorAll('#poa-items tr[data-row-id]'))
            .filter(tr => (tr.querySelector('.poa-sku')?.textContent || '').trim() === sku);
        const existingQty = existingRows.reduce((total, tr) => total + (Number(tr.querySelector('.poa-qty')?.value) || 0), 0);
        const allowDuplicateSku = document.getElementById('poa-allow-duplicate-sku')?.checked;
        if (existingQty + 1 > stock) {
            poaToast('Tổng số lượng của các dòng cùng mã hàng đã đạt mức tồn hiện tại.', 'error');
            return false;
        }
        if (existingRows.length && !allowDuplicateSku) {
            const existing = existingRows[0].querySelector('.poa-sku');
            const tr = existing.closest('tr');
            const qty = tr?.querySelector('.poa-qty');
            const oldQty = parseFloat(qty?.value || '0') || 0;
            qty.value = String(oldQty + 1);
            poaApplyProductToRow(tr, normalizedRow);
            qty.focus();
            qty.select();
        } else {
            poaAddRow({ ...normalizedRow, quantity: 1 });
        }

        document.getElementById('poa-search-results')?.classList.add('hidden');
        document.getElementById('poa-search').value = '';
        return true;
    }

    function poaHandleProductSearch(rows, keyword) {
        const exactMatches = (rows || []).filter(row => poaIsExactProductCode(row, keyword));
        if (exactMatches.length === 1) {
            poaRenderSearchResults([]);
            poaPickProduct(exactMatches[0]);
            return;
        }
        poaRenderSearchResults(rows);
    }

    function poaImportHeader(value) {
        return String(value || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '')
            .toLowerCase().replace(/[^a-z0-9]/g, '');
    }

    function poaImportNumber(value) {
        const raw = String(value ?? '').trim().replace(/\s/g, '');
        if (!raw) return 0;
        const normalized = raw.includes(',') && raw.includes('.')
            ? raw.replace(/\./g, '').replace(',', '.')
            : raw.replace(',', '.');
        return Number(normalized) || 0;
    }

    function poaImportDate(value) {
        const raw = String(value || '').trim();
        const match = raw.match(/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/);
        if (match) return `${match[3]}-${String(match[2]).padStart(2, '0')}-${String(match[1]).padStart(2, '0')}`;
        return /^\d{4}-\d{2}-\d{2}$/.test(raw) ? raw : '';
    }

    function poaSetImportStatus(message, type = '') {
        const status = document.getElementById('poa-import-status');
        if (!status) return;
        status.textContent = message || '';
        status.className = `min-h-10 text-xs leading-5 ${type === 'error' ? 'text-rose-600' : type === 'success' ? 'text-emerald-700' : 'text-slate-500'}`;
    }

    function poaRenderImportPreview() {
        const body = document.getElementById('poa-import-preview');
        const confirm = document.getElementById('poa-confirm-import');
        const rows = poaState.importRows || [];
        if (confirm) confirm.disabled = !rows.length || rows.some(row => row.error);
        if (!body) return;
        if (!rows.length) {
            body.innerHTML = '<tr><td colspan="8" class="px-3 py-8 text-center text-slate-400">Chưa có dòng nhập hợp lệ.</td></tr>';
            return;
        }
        body.innerHTML = rows.map(row => `<tr class="border-t ${row.error ? 'poa-import-row-error' : ''}">
            <td class="px-2 py-1.5">${poaEsc(row.row_number)}</td><td class="px-2 py-1.5 font-medium">${poaEsc(row.sku)}</td>
            <td class="px-2 py-1.5">${poaEsc(row.name)}</td><td class="px-2 py-1.5 text-right">${poaEsc(poaFormatNumber(row.quantity))}</td>
            <td class="px-2 py-1.5">${poaEsc(row.unit)}</td><td class="px-2 py-1.5 text-right">${poaEsc(poaFormatNumber(row.unit_price))}</td>
            <td class="px-2 py-1.5">${poaEsc(row.note)}</td><td class="px-2 py-1.5">${poaEsc(row.error || 'Sẵn sàng nhập')}</td></tr>`).join('');
    }

    function poaReadImportSheet(sheetName) {
        const workbook = poaState.importWorkbook;
        if (!workbook || !window.XLSX || !workbook.Sheets[sheetName]) return;
        const matrix = window.XLSX.utils.sheet_to_json(workbook.Sheets[sheetName], { header: 1, raw: false, defval: '' });
        const headers = (matrix[0] || []).map(poaImportHeader);
        const column = (names) => headers.findIndex(header => names.includes(header));
        const cols = {
            sku: column(['mahang', 'sku', 'mahanghoa', 'barcode']), name: column(['tenhang', 'tensanpham', 'tenhh']),
            quantity: column(['soluong', 'sl']), unit: column(['donvi', 'dvt', 'dvtcb']),
            unit_price: column(['dongia', 'dg', 'dongiacb']), note: column(['ghichu', 'note']),
            lot_no: column(['solo', 'lotno']), exp_date: column(['handung', 'hsd', 'expdate'])
        };
        if (cols.sku < 0 || cols.quantity < 0) {
            poaState.importRows = [];
            poaSetImportStatus('Mẫu phải có hai cột: Mã hàng và Số lượng.', 'error');
            poaRenderImportPreview();
            return;
        }
        poaState.importRows = matrix.slice(1).map((cells, index) => {
            const get = (key) => cols[key] >= 0 ? String(cells[cols[key]] ?? '').trim() : '';
            const sku = get('sku');
            const quantity = poaImportNumber(get('quantity'));
            const row = { row_number: index + 2, sku, name: get('name'), quantity, unit: get('unit'), unit_price: poaImportNumber(get('unit_price')), note: get('note'), lot_no: get('lot_no'), exp_date: poaImportDate(get('exp_date')), error: '' };
            if (!sku && !row.name && !quantity) return null;
            if (!sku) row.error = 'Thiếu Mã hàng';
            else if (quantity <= 0) row.error = 'Số lượng phải lớn hơn 0';
            return row;
        }).filter(Boolean);
        const invalid = poaState.importRows.filter(row => row.error).length;
        poaSetImportStatus(invalid ? `Có ${invalid}/${poaState.importRows.length} dòng lỗi. Sửa file rồi đọc lại.` : `Đã đọc ${poaState.importRows.length} dòng. Bấm Đồng ý nhập để đối chiếu tồn kho.`, invalid ? 'error' : 'success');
        poaRenderImportPreview();
    }

    async function poaImportRowsToGrid() {
        const button = document.getElementById('poa-confirm-import');
        const sourceRows = poaState.importRows.filter(row => !row.error);
        if (!sourceRows.length) return;
        button.disabled = true;
        poaSetImportStatus('Đang đối chiếu mã hàng và tồn kho...', '');
        try {
            const productCache = new Map();
            const resolved = [];
            const failures = [];
            for (const item of sourceRows) {
                const key = item.sku.toUpperCase();
                if (!productCache.has(key)) {
                    const matches = (await poaSearchProducts(item.sku)).filter(row => poaIsExactProductCode(row, item.sku));
                    productCache.set(key, matches.length === 1 ? matches[0] : null);
                }
                const product = productCache.get(key);
                if (!product) { failures.push(`Dòng ${item.row_number}: không tìm được một sản phẩm khớp chính xác mã ${item.sku}.`); continue; }
                resolved.push({ item, product });
            }
            const requested = {};
            document.querySelectorAll('#poa-items .poa-qty').forEach(input => {
                const sku = input.closest('tr')?.querySelector('.poa-sku')?.textContent.trim() || '';
                requested[sku] = (requested[sku] || 0) + (Number(input.value) || 0);
            });
            resolved.forEach(({ item, product }) => { requested[product.sku] = (requested[product.sku] || 0) + item.quantity; });
            const stockFailures = [...new Map(resolved.map(({ product }) => [product.sku, product])).values()]
                .filter(product => (requested[product.sku] || 0) > Math.max(0, Number(product.qty ?? product.stock_qty ?? 0) || 0))
                .map(product => `${product.sku}: yêu cầu ${poaFormatNumber(requested[product.sku])}, tồn ${poaFormatNumber(Math.max(0, Number(product.qty ?? product.stock_qty ?? 0) || 0))}.`);
            if (failures.length || stockFailures.length) {
                throw new Error([...failures, ...stockFailures].slice(0, 5).join(' '));
            }
            const allowDuplicates = document.getElementById('poa-import-allow-duplicates')?.checked;
            const lines = allowDuplicates ? resolved : Object.values(resolved.reduce((carry, current) => {
                const key = current.product.sku;
                if (!carry[key]) carry[key] = current;
                else { carry[key].item.quantity += current.item.quantity; carry[key].item.note = [carry[key].item.note, current.item.note].filter(Boolean).join('; '); }
                return carry;
            }, {}));
            lines.forEach(({ item, product }) => poaAddRow({ ...product, quantity: item.quantity, note: item.note, lot_no: item.lot_no, exp_date: item.exp_date }));
            document.getElementById('poa-import-modal').classList.add('hidden');
            document.getElementById('poa-import-modal').setAttribute('aria-hidden', 'true');
            poaToast(`Đã nhập ${lines.length} dòng sản phẩm từ Excel.`, 'success');
        } catch (error) {
            poaSetImportStatus(error.message || 'Không thể nhập dữ liệu Excel.', 'error');
            poaToast(error.message || 'Không thể nhập dữ liệu Excel.', 'error');
        } finally {
            poaRenderImportPreview();
        }
    }

    function poaDownloadImportTemplate() {
        if (!window.XLSX) { poaToast('Thư viện Excel chưa sẵn sàng, vui lòng tải lại trang.', 'error'); return; }
        const rows = [['Mã hàng', 'Tên hàng', 'Số lượng', 'Đơn vị', 'Đơn giá', 'CK(%)', 'Thuế(%)', 'Ghi chú'], ['', '', 1, '', '', '', '', '']];
        const workbook = window.XLSX.utils.book_new();
        window.XLSX.utils.book_append_sheet(workbook, window.XLSX.utils.aoa_to_sheet(rows), 'Nhap lieu');
        window.XLSX.writeFile(workbook, 'mau-nhap-lieu-phieu-dieu-chuyen.xlsx');
    }

    async function poaLoadEditRequest() {
        if (poaEditId <= 0) return;
        const fd = new FormData();
        fd.append('action', 'tgs_pos_poa_get_request_detail');
        fd.append('nonce', poaNonce);
        fd.append('po_id', String(poaEditId));
        const response = await fetch(poaAjaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' });
        const json = await response.json();
        if (!json?.success || !json.data?.header?.editable) {
            throw new Error(json?.data?.message || 'Phiếu không còn đủ điều kiện để sửa.');
        }
        const header = json.data.header;
        document.getElementById('poa-receive-branch-srid').value = header.htsoft_srid_to || '';
        document.getElementById('poa-receive-branch-code').value = header.htsoft_branch_to_code || '';
        document.getElementById('poa-receive-branch-name').value = header.htsoft_branch_to_name || '';
        document.getElementById('poa-receive-branch').value = [header.htsoft_branch_to_code, header.htsoft_branch_to_name].filter(Boolean).join(' - ');
        poaResolveBranch();
        document.getElementById('poa-kh-code').value = header.htsoft_kh_code || '';
        document.getElementById('poa-kh-name').value = header.htsoft_kh_name || '';
        document.getElementById('poa-kh-search').value = [header.htsoft_kh_code, header.htsoft_kh_name].filter(Boolean).join(' — ');
        document.getElementById('poa-kh-picked').textContent = document.getElementById('poa-kh-search').value || '— chưa chọn —';
        document.getElementById('poa-reason').value = header.htsoft_reason_code || 'XCKho';
        document.getElementById('poa-note').value = header.note || '';
        const rows = Array.isArray(json.data.items) ? json.data.items : [];
        for (const item of rows) {
            let product = null;
            try { product = (await poaSearchProducts(item.product_sku || '')).find(row => poaIsExactProductCode(row, item.product_sku || '')) || null; } catch (_) {}
            poaAddRow({ ...(product || {}), sku: item.product_sku || '', name: item.product_name || product?.name || '',
                qty: Number(item.current_stock || product?.qty || 0), quantity: Number(item.quantity || 0),
                note: item.note || '', lot_no: item.lot_no || '', exp_date: item.exp_date || '' });
        }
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
            fd.append('action', poaEditId > 0 ? 'tgs_pos_poa_update_request' : 'tgs_pos_poa_create_request');
            fd.append('nonce', poaNonce);
            if (poaEditId > 0) fd.append('po_id', String(poaEditId));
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
            poaToast(poaEditId > 0 ? (data.message || 'Đã cập nhật phiếu.') : `Đã tạo phiếu ${data.po_code || ''}`.trim(), 'success');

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
            poaPickProduct(row);
            return;
        }

        const box = document.getElementById('poa-search-results');
        const input = document.getElementById('poa-search');
        if (box && input && !box.contains(e.target) && e.target !== input) {
            box.classList.add('hidden');
        }
    });

    document.addEventListener('DOMContentLoaded', async function () {
        const importModal = document.getElementById('poa-import-modal');
        const importFile = document.getElementById('poa-import-file');
        const importSheet = document.getElementById('poa-import-sheet');
        const allowDuplicateSku = document.getElementById('poa-allow-duplicate-sku');
        const importAllowDuplicates = document.getElementById('poa-import-allow-duplicates');
        document.getElementById('poa-open-import')?.addEventListener('click', function () {
            if (importAllowDuplicates) importAllowDuplicates.checked = Boolean(allowDuplicateSku?.checked);
            importModal?.classList.remove('hidden');
            importModal?.setAttribute('aria-hidden', 'false');
        });
        importAllowDuplicates?.addEventListener('change', function () {
            if (allowDuplicateSku) allowDuplicateSku.checked = this.checked;
        });
        document.querySelectorAll('[data-poa-import-close]').forEach(button => button.addEventListener('click', function () {
            importModal?.classList.add('hidden');
            importModal?.setAttribute('aria-hidden', 'true');
        }));
        document.getElementById('poa-download-import-template')?.addEventListener('click', poaDownloadImportTemplate);
        importFile?.addEventListener('change', async function () {
            const file = this.files?.[0];
            poaState.importRows = [];
            poaRenderImportPreview();
            if (!file) return;
            if (!window.XLSX) { poaSetImportStatus('Thư viện Excel chưa sẵn sàng. Vui lòng tải lại trang.', 'error'); return; }
            try {
                poaSetImportStatus('Đang đọc file Excel...', '');
                poaState.importWorkbook = window.XLSX.read(await file.arrayBuffer(), { type: 'array', cellDates: false });
                const sheets = poaState.importWorkbook.SheetNames || [];
                importSheet.innerHTML = sheets.map(name => `<option value="${poaEsc(name)}">${poaEsc(name)}</option>`).join('');
                importSheet.disabled = sheets.length === 0;
                if (!sheets.length) throw new Error('File Excel không có sheet dữ liệu.');
                poaReadImportSheet(sheets[0]);
            } catch (error) {
                poaState.importWorkbook = null;
                importSheet.innerHTML = '';
                importSheet.disabled = true;
                poaSetImportStatus(error.message || 'Không thể đọc file Excel.', 'error');
                poaRenderImportPreview();
            }
        });
        importSheet?.addEventListener('change', function () { poaReadImportSheet(this.value); });
        document.getElementById('poa-confirm-import')?.addEventListener('click', poaImportRowsToGrid);

        try {
            await poaLoadShops();
            await poaLoadEditRequest();
        } catch (err) {
            poaToast(err.message || 'Không thể tải phiếu.', 'error');
            if (poaEditId > 0) document.getElementById('poa-submit').disabled = true;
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
                    poaHandleProductSearch(rows, q);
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
