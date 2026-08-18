<?php
/**
 * POS Return History Page
 */
if (!defined('ABSPATH')) {
    exit;
}

$nonce = wp_create_nonce('tmd_pos_nonce');
include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-layout-common.php';

tgs_pos_layout_header('POS Return History', 'return_history');
?>

<div class="flex-1 overflow-y-auto p-6">
    <div class="flex items-center justify-between mb-4">
        <div class="flex items-center gap-3">
            <h1 class="text-xl font-bold pos-accent mb-0">Lịch sử hoàn hàng</h1>
        </div>
    </div>

    <?php
    tgs_pos_render_date_filter_card([
        'start_id' => 'return-start-date',
        'end_id'   => 'return-end-date',
        'apply_id' => 'return-apply-date',
        'reset_id' => 'return-reset-date',
    ]);
    ?>

    <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4">
        <div class="overflow-x-auto pos-table-scroll-frame">
            <table class="min-w-full text-sm" id="return-history-table" data-excel-server="true">
                <thead>
                    <tr class="text-left text-gray-600 border-b">
                        <th class="py-2 px-2 text-center">STT</th>
                        <th class="py-2 px-2">Mã hoàn</th>
                        <th class="py-2 px-2">Đơn gốc</th>
                        <th class="py-2 px-2">Khách hàng</th>
                        <th class="py-2 px-2">SĐT</th>
                        <th class="py-2 px-2 text-right">Tổng tiền</th>
                        <th class="py-2 px-2 text-right">Số món</th>
                        <th class="py-2 px-2">Ngày tạo</th>
                        <th class="py-2 px-2">Lý do</th>
                    </tr>
                    <tr class="border-b">
                        <th class="py-2 px-2"></th>
                        <th class="py-2 px-2"><input type="text" data-col-filter="code" class="column-filter" placeholder="Lọc mã"></th>
                        <th class="py-2 px-2"><input type="text" data-col-filter="sale_code" class="column-filter" placeholder="Lọc đơn gốc"></th>
                        <th class="py-2 px-2"><input type="text" data-col-filter="customer" class="column-filter" placeholder="Lọc khách"></th>
                        <th class="py-2 px-2"><input type="text" data-col-filter="phone" class="column-filter" placeholder="Lọc SĐT"></th>
                        <th class="py-2 px-2"><input type="text" data-col-filter="total" class="column-filter" placeholder="Lọc tiền"></th>
                        <th class="py-2 px-2"><input type="text" data-col-filter="items" class="column-filter" placeholder="Lọc số món"></th>
                        <th class="py-2 px-2"><input type="text" data-col-filter="created" class="column-filter" placeholder="Lọc ngày"></th>
                        <th class="py-2 px-2"><input type="text" data-col-filter="reason" class="column-filter" placeholder="Lọc lý do"></th>
                    </tr>
                </thead>
                <tbody id="return-list-body">
                    <tr id="return-list-empty">
                        <td colspan="9" class="text-center text-gray-400 py-8">Chưa có phiếu hoàn hàng nào.</td>
                    </tr>
                </tbody>
                <tfoot id="return-table-footer" class="sticky bottom-0 z-20 border-t-2 border-gray-200 bg-gray-50">
                    <tr class="text-sm font-semibold text-gray-700">
                        <td class="py-2 px-2 text-center" id="return-footer-count">0</td>
                        <td colspan="4" class="py-2 px-2"></td>
                        <td class="py-2 px-2 text-right" id="return-footer-total">0đ</td>
                        <td class="py-2 px-2 text-right" id="return-footer-items">0</td>
                        <td colspan="2" class="py-2 px-2"></td>
                    </tr>
                </tfoot>
            </table>
        </div>
        <div id="return-pagination"></div>
    </div>
</div>

<div id="return-detail-modal" class="fixed inset-0 z-50 items-center justify-center p-4 hidden">
    <div class="fixed inset-0 bg-black bg-opacity-50" onclick="closeReturnDetail()"></div>
    <div class="relative bg-white rounded-2xl w-full max-w-lg max-h-[85vh] overflow-hidden flex flex-col">
        <div id="return-detail-content" class="overflow-y-auto flex-1">
            <div id="return-detail-loading" class="text-center text-gray-500 py-8">
                <div class="spinner mx-auto mb-2"></div>
                <span>Đang tải chi tiết...</span>
            </div>
            <div id="return-detail-body" class="hidden"></div>
        </div>

        <div class="p-4 bg-gray-50 border-t flex gap-3">
            <button onclick="closeReturnDetail()"
                class="flex-1 py-3 border border-gray-300 rounded-xl text-sm font-medium text-gray-700 hover:bg-gray-100">
                Đóng
            </button>
        </div>
    </div>
</div>


<style>
    .pos-accent,
    .text-cyan-600,
    .text-cyan-700 {
        color: var(--pos-accent) !important;
    }

    .bg-cyan-500,
    .bg-cyan-600 {
        background-color: var(--pos-accent) !important;
    }

    .spinner {
        width: 20px;
        height: 20px;
        border: 2px solid #e5e7eb;
        border-top-color: var(--pos-accent);
        border-radius: 50%;
        animation: spin 0.6s linear infinite;
    }

    @keyframes spin {
        to {
            transform: rotate(360deg);
        }
    }

    .column-filter {
        width: 100%;
        border: 1px solid #e5e7eb;
        border-radius: 8px;
        padding: 7px 9px;
        font-size: 13px;
        font-weight: 500;
        color: #4b5563;
        background: #f9fafb;
        outline: none;
    }

    .column-filter:focus {
        border-color: var(--pos-accent);
        box-shadow: 0 0 0 2px color-mix(in srgb, var(--pos-accent) 20%, transparent);
        background: #fff;
    }

    #return-history-table th,
    #return-history-table td {
        font-size: 13px;
        font-weight: 500;
        color: #4b5563;
    }

    #return-history-table thead th {
        color: #4b5563;
    }

    .return-reason-cell {
        max-width: 220px;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .pos-table-scroll-frame {
        max-height: min(62vh, 700px);
        overflow: auto;
    }

    .pos-table-scroll-frame thead tr:first-child th {
        position: sticky;
        top: 0;
        z-index: 30;
        background: #fff;
    }

    .pos-table-scroll-frame thead tr:nth-child(2) th {
        position: sticky;
        top: 29px;
        z-index: 29;
        background: #fff;
    }

    .pos-table-scroll-frame tfoot {
        position: sticky;
        bottom: 0;
        z-index: 28;
    }

    .pos-table-scroll-frame tfoot td {
        background: #f9fafb;
        box-shadow: 0 -1px 0 #e5e7eb;
    }

    .return-detail-section + .return-detail-section {
        border-top: 1px dashed #e5e7eb;
    }

    .return-detail-label {
        font-size: 12px;
        color: #6b7280;
        margin-bottom: 2px;
    }

    .return-detail-value {
        font-size: 14px;
        color: #111827;
        font-weight: 600;
    }

    .return-detail-item + .return-detail-item {
        border-top: 1px dashed #e5e7eb;
    }

</style>

<script>
    const returnHistoryNonce = '<?php echo esc_js($nonce); ?>';
    const returnHistoryAjaxUrl = '<?php echo esc_js(admin_url('admin-ajax.php')); ?>';

    let returnRows = [];
    let filteredReturnRows = [];
    let returnDetailCache = {};
    let currentReturnDetail = null;
    let isReturnListLoading = false;
    let returnFilterTimer = null;

    const returnColumnFilters = {
        code: '',
        sale_code: '',
        customer: '',
        phone: '',
        total: '',
        items: '',
        created: '',
        reason: '',
    };

    function returnEsc(value) {
        return String(value ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function returnFormatNumber(value) {
        return Number(value || 0).toLocaleString('vi-VN');
    }

    function returnFormatMoney(value) {
        return `${returnFormatNumber(Math.round(Number(value || 0)))}đ`;
    }

    function returnFormatDateTime(value) {
        const raw = String(value || '').trim();
        if (!raw) return '';
        const normalized = raw.includes('T') ? raw : raw.replace(' ', 'T');
        const date = new Date(normalized);
        if (Number.isNaN(date.getTime())) return raw;

        const day = String(date.getDate()).padStart(2, '0');
        const month = String(date.getMonth() + 1).padStart(2, '0');
        const year = date.getFullYear();
        const hours = String(date.getHours()).padStart(2, '0');
        const minutes = String(date.getMinutes()).padStart(2, '0');
        return `${day}/${month}/${year} ${hours}:${minutes}`;
    }

    function returnGetTodayIso() {
        const now = new Date();
        const year = now.getFullYear();
        const month = String(now.getMonth() + 1).padStart(2, '0');
        const day = String(now.getDate()).padStart(2, '0');
        return `${year}-${month}-${day}`;
    }

    function returnNormalizeText(value) {
        return String(value || '')
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .replace(/\u0111/g, 'd')
            .replace(/\u0110/g, 'D')
            .toLowerCase()
            .trim();
    }

    function returnTruncateText(value, maxLength = 42) {
        const normalized = String(value || '').trim();
        if (normalized.length <= maxLength) return normalized;
        return `${normalized.slice(0, Math.max(0, maxLength - 1)).trimEnd()}…`;
    }

    function returnGetRange() {
        const startDate = String(document.getElementById('return-start-date')?.value || '').trim();
        const endDate = String(document.getElementById('return-end-date')?.value || '').trim();

        if (!/^\d{4}-\d{2}-\d{2}$/.test(startDate) || !/^\d{4}-\d{2}-\d{2}$/.test(endDate)) {
            return null;
        }

        return startDate <= endDate
            ? { start: startDate, end: endDate }
            : { start: endDate, end: startDate };
    }

    function returnGetColumnValue(row, key) {
        if (key === 'code') return row.code || '';
        if (key === 'sale_code') return row.sale_code || '';
        if (key === 'customer') return row.customer_name || 'Khách lẻ';
        if (key === 'phone') return row.customer_phone || '';
        if (key === 'total') return returnFormatMoney(row.total_amount || 0);
        if (key === 'items') return String(row.item_count || 0);
        if (key === 'created') return returnFormatDateTime(row.created_at);
        if (key === 'reason') return row.reason || '';
        return '';
    }

    function applyReturnColumnFilters() {
        const range = returnGetRange();

        filteredReturnRows = returnRows.filter((row) => {
            const createdDate = String(row.created_at || '').slice(0, 10);
            const matchesDate = !range || (createdDate >= range.start && createdDate <= range.end);
            if (!matchesDate) return false;

            return Object.entries(returnColumnFilters).every(([key, value]) => {
                const keyword = returnNormalizeText(value);
                if (!keyword) return true;
                if (key === 'total' || key === 'items') {
                    const numericNeedle = String(value).replace(/\D+/g, '');
                    return numericNeedle !== '' && String(returnGetColumnValue(row, key)).replace(/\D+/g, '').includes(numericNeedle);
                }
                return returnNormalizeText(returnGetColumnValue(row, key)).includes(keyword);
            });
        });
    }

    function updateReturnFooter() {
        const countEl = document.getElementById('return-footer-count');
        const totalEl = document.getElementById('return-footer-total');
        const itemsEl = document.getElementById('return-footer-items');
        if (!countEl || !totalEl || !itemsEl) return;

        const summary = filteredReturnRows.reduce((acc, row) => {
            acc.total += Number(row.total_amount || 0);
            acc.items += Number(row.item_count || 0);
            return acc;
        }, { total: 0, items: 0 });

        countEl.textContent = returnFormatNumber(filteredReturnRows.length);
        totalEl.textContent = returnFormatMoney(summary.total);
        itemsEl.textContent = returnFormatNumber(summary.items);
    }

    let returnPagination = { page: 1, total: 0, total_pages: 1 };

    function renderReturnPagination() {
        window.TGSPosPagination?.render('return-pagination', returnPagination, loadReturnList);
    }

    function renderReturnTable() {
        const tbody = document.getElementById('return-list-body');
        if (!tbody) return;

        if (isReturnListLoading) {
            tbody.innerHTML = `
                <tr id="return-loading-row">
                    <td colspan="9" class="py-8">
                        <div class="flex items-center justify-center gap-2 text-gray-500 text-sm">
                            <div class="spinner"></div>
                            <span>Đang tải...</span>
                        </div>
                    </td>
                </tr>
            `;
            updateReturnFooter();
            return;
        }

        if (!filteredReturnRows.length) {
            tbody.innerHTML = '<tr id="return-list-empty"><td colspan="9" class="text-center text-gray-400 py-8">Chưa có phiếu hoàn hàng nào.</td></tr>';
            updateReturnFooter();
            return;
        }

        tbody.innerHTML = filteredReturnRows.map((row, idx) => `
            <tr class="border-b hover:bg-gray-50 cursor-pointer" data-return-id="${Number(row.id || 0)}">
                <td class="py-1 px-1 text-center">${((Number(returnPagination.page || 1) - 1) * 50) + idx + 1}</td>
                <td class="py-1 px-1">${returnEsc(row.code || '')}</td>
                <td class="py-1 px-1">${returnEsc(row.sale_code || '-')}</td>
                <td class="py-1 px-1">${returnEsc(row.customer_name || 'Khách lẻ')}</td>
                <td class="py-1 px-1">${returnEsc(row.customer_phone || '-')}</td>
                <td class="py-1 px-1 text-right">${returnFormatMoney(row.total_amount || 0)}</td>
                <td class="py-1 px-1 text-right">${returnFormatNumber(row.item_count || 0)}</td>
                <td class="py-1 px-1">${returnEsc(returnFormatDateTime(row.created_at))}</td>
                <td class="py-1 px-1">
                    <span class="return-reason-cell block" title="${returnEsc(row.reason || '')}">${returnEsc(returnTruncateText(row.reason || '-'))}</span>
                </td>
            </tr>
        `).join('');

        updateReturnFooter();
    }

    async function loadReturnList(page = 1) {
        isReturnListLoading = true;
        renderReturnTable();

        try {
            const fd = new FormData();
            fd.append('action', 'tgs_pos_list_return_orders');
            fd.append('nonce', returnHistoryNonce);
            fd.append('page', String(page));
            fd.append('per_page', '50');
            fd.append('column_filters', JSON.stringify(returnColumnFilters));
            const range = returnGetRange();
            if (range) {
                fd.append('start_date', range.start);
                fd.append('end_date', range.end);
            }

            const response = await fetch(returnHistoryAjaxUrl, {
                method: 'POST',
                body: fd,
                credentials: 'same-origin',
            });
            const json = await response.json();
            returnRows = json && json.success && Array.isArray(json.data?.items) ? json.data.items : [];
            returnPagination = json && json.success
                ? { ...returnPagination, ...(json.data?.pagination || {}), page: Number(page) }
                : { page: 1, total: 0, total_pages: 1 };
            applyReturnColumnFilters();
        } catch (error) {
            returnRows = [];
            filteredReturnRows = [];
            returnPagination = { page: 1, total: 0, total_pages: 1 };
        } finally {
            isReturnListLoading = false;
            renderReturnTable();
            renderReturnPagination();
        }
    }

    function closeReturnDetail() {
        const modal = document.getElementById('return-detail-modal');
        if (!modal) return;
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    }

    function openReturnDetailModal() {
        const modal = document.getElementById('return-detail-modal');
        if (!modal) return;
        modal.classList.remove('hidden');
        modal.classList.add('flex');
    }

    function setReturnDetailLoading(isLoading) {
        const loadingEl = document.getElementById('return-detail-loading');
        const bodyEl = document.getElementById('return-detail-body');
        if (loadingEl) loadingEl.classList.toggle('hidden', !isLoading);
        if (bodyEl) bodyEl.classList.toggle('hidden', isLoading);
    }

    function renderReturnDetail(payload) {
        const header = payload?.header || {};
        const items = Array.isArray(payload?.items) ? payload.items : [];
        const bodyEl = document.getElementById('return-detail-body');
        if (!bodyEl) return;

        const customerName = header.customer_name || 'Khách lẻ';
        const customerPhone = header.customer_phone || '-';
        const cashierName = header.cashier_name || '-';
        const reasonText = header.reason || 'Không có lý do hoàn hàng.';
        const itemsHtml = items.length
            ? items.map((item) => {
                const qty = Number(item.quantity || 0);
                const displayQty = Number(item.display_quantity ?? item.unit_quantity ?? qty);
                const unitName = String(item.unit_name || '').trim();
                const unitPriceAfterTax = Number(item.unit_price_after_tax ?? item.price_after_tax ?? item.price ?? 0);
                const displayUnitPriceAfterTax = Number(item.display_unit_price_after_tax ?? unitPriceAfterTax);
                const lineTotalAfterTax = Number(item.line_total_after_tax ?? (qty * unitPriceAfterTax));
                const qtyText = `×${returnFormatNumber(displayQty)}${unitName ? ' ' + unitName : ''}`;
                return `
                    <div class="return-detail-item py-3">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <div class="text-sm font-semibold text-gray-900">${returnEsc(item.product_name || 'Sản phẩm')}</div>
                                <div class="text-sm text-gray-500">${returnEsc(item.product_sku || '-')}</div>
                                <div class="text-sm text-gray-500">${returnEsc(qtyText)}</div>
                            </div>
                            <div class="text-right shrink-0">
                                <div class="text-sm text-gray-700">${returnFormatMoney(displayUnitPriceAfterTax)}</div>
                                <div class="text-sm font-semibold text-gray-900">${returnFormatMoney(lineTotalAfterTax)}</div>
                            </div>
                        </div>
                    </div>
                `;
            }).join('')
            : '<div class="text-center text-gray-400 py-8">Không có sản phẩm trong phiếu hoàn này.</div>';

        bodyEl.innerHTML = `
            <div class="p-5">
                <div class="text-center pb-4 border-b border-gray-200">
                    <div class="text-2xl font-bold text-gray-900">${returnEsc(header.code || 'Phiếu hoàn')}</div>
                    <div class="text-sm text-gray-500 mt-1">${returnEsc(returnFormatDateTime(header.created_at))}</div>
                </div>

                <div class="return-detail-section py-4">
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <div class="return-detail-label">Đơn gốc</div>
                            <div class="return-detail-value">${returnEsc(header.sale_code || '-')}</div>
                        </div>
                        <div>
                            <div class="return-detail-label">Thu ngân</div>
                            <div class="return-detail-value">${returnEsc(cashierName)}</div>
                        </div>
                        <div>
                            <div class="return-detail-label">Khách hàng</div>
                            <div class="return-detail-value">${returnEsc(customerName)}</div>
                        </div>
                        <div>
                            <div class="return-detail-label">SĐT</div>
                            <div class="return-detail-value">${returnEsc(customerPhone)}</div>
                        </div>
                    </div>
                </div>

                <div class="return-detail-section py-4">
                    <div class="text-sm font-semibold text-gray-900 mb-2">Sản phẩm hoàn</div>
                    ${itemsHtml}
                </div>

                <div class="return-detail-section py-4">
                    <div class="flex items-center justify-between text-sm py-1">
                        <span class="font-semibold text-gray-900">Số món:</span>
                        <span class="text-gray-900">${returnFormatNumber(header.item_count || items.length)}</span>
                    </div>
                    <div class="flex items-center justify-between text-sm py-1">
                        <span class="font-semibold text-gray-900">Tổng tiền:</span>
                        <span class="text-lg font-bold text-gray-900">${returnFormatMoney(header.total_amount || 0)}</span>
                    </div>
                    <div class="flex items-start justify-between gap-4 text-sm py-1">
                        <span class="font-semibold text-gray-900">Lý do:</span>
                        <span class="text-right text-gray-700">${returnEsc(reasonText)}</span>
                    </div>
                </div>
            </div>
        `;

        currentReturnDetail = payload;
        setReturnDetailLoading(false);
    }

    async function viewReturnDetail(returnId) {
        const normalizedId = Number(returnId || 0);
        if (normalizedId <= 0) return;

        openReturnDetailModal();
        setReturnDetailLoading(true);

        if (returnDetailCache[normalizedId]) {
            renderReturnDetail(returnDetailCache[normalizedId]);
            return;
        }

        try {
            const fd = new FormData();
            fd.append('action', 'tgs_pos_get_return_detail');
            fd.append('nonce', returnHistoryNonce);
            fd.append('return_id', String(normalizedId));

            const response = await fetch(returnHistoryAjaxUrl, {
                method: 'POST',
                body: fd,
                credentials: 'same-origin',
            });
            const json = await response.json();

            if (!json.success || !json.data) {
                throw new Error(json?.data?.message || 'Không tải được chi tiết phiếu hoàn.');
            }

            returnDetailCache[normalizedId] = json.data;
            renderReturnDetail(json.data);
        } catch (error) {
            const bodyEl = document.getElementById('return-detail-body');
            if (bodyEl) {
                bodyEl.innerHTML = `<div class="p-6 text-sm text-red-500">${returnEsc(error.message || 'Không tải được chi tiết phiếu hoàn.')}</div>`;
            }
            setReturnDetailLoading(false);
        }
    }

    function initReturnHistoryEvents() {
        document.querySelectorAll('.column-filter').forEach((input) => {
            input.addEventListener('input', (event) => {
                const key = event.target.getAttribute('data-col-filter');
                if (!key || !(key in returnColumnFilters)) return;
                returnColumnFilters[key] = event.target.value || '';
                window.clearTimeout(returnFilterTimer);
                returnFilterTimer = window.setTimeout(() => loadReturnList(1), 300);
            });
        });

        const applyButton = document.getElementById('return-apply-date');
        if (applyButton) {
            applyButton.addEventListener('click', () => {
                loadReturnList();
            });
        }

        const resetButton = document.getElementById('return-reset-date');
        if (resetButton) {
            resetButton.addEventListener('click', () => {
                const today = window.posGetTodayIso ? window.posGetTodayIso() : returnGetTodayIso();
                if (window.posSetDateInputValue) {
                    window.posSetDateInputValue('return-start-date', today);
                    window.posSetDateInputValue('return-end-date', today);
                } else {
                    const startInput = document.getElementById('return-start-date');
                    const endInput = document.getElementById('return-end-date');
                    if (startInput) startInput.value = today;
                    if (endInput) endInput.value = today;
                }
                if (window.posRefreshTodayButtons) window.posRefreshTodayButtons();
                loadReturnList();
            });
        }

        const listBody = document.getElementById('return-list-body');
        if (listBody) {
            listBody.addEventListener('click', (event) => {
                const row = event.target.closest('tr[data-return-id]');
                if (!row) return;
                const id = Number(row.getAttribute('data-return-id') || 0);
                if (id <= 0) return;
                event.preventDefault();
                viewReturnDetail(id);
            });
        }

        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                closeReturnDetail();
            }
        });
    }

    (function seedReturnDateInputs() {
        const today = window.posGetTodayIso ? window.posGetTodayIso() : returnGetTodayIso();
        const startInput = document.getElementById('return-start-date');
        const endInput = document.getElementById('return-end-date');

        if (startInput && !startInput.value) {
            if (window.posSetDateInputValue) {
                window.posSetDateInputValue(startInput, today);
            } else {
                startInput.value = today;
            }
        }

        if (endInput && !endInput.value) {
            if (window.posSetDateInputValue) {
                window.posSetDateInputValue(endInput, today);
            } else {
                endInput.value = today;
            }
        }

        if (window.posRefreshTodayButtons) window.posRefreshTodayButtons();
    })();

    document.getElementById('return-history-table')?.addEventListener('pos:excel-export-all', function(event) {
        event.detail.handled = true;
        (async () => {
            const rows = await window.TGSPosPagination.collectAll(async (page) => {
                const fd = new FormData();
                fd.append('action', 'tgs_pos_list_return_orders');
                fd.append('nonce', returnHistoryNonce);
                fd.append('page', String(page));
                fd.append('per_page', '50');
                fd.append('column_filters', JSON.stringify(returnColumnFilters));
                const range = returnGetRange();
                if (range) {
                    fd.append('start_date', range.start);
                    fd.append('end_date', range.end);
                }
                const response = await fetch(returnHistoryAjaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' });
                const json = await response.json();
                if (!json?.success) throw new Error(json?.data?.message || 'Không lấy được dữ liệu hoàn hàng.');
                return { rows: json.data?.items || [], pagination: json.data?.pagination || {} };
            }, event.detail.onProgress);
            event.detail.resolve(rows.map((row, index) => [
                index + 1,
                row.code || '',
                row.sale_code || '-',
                row.customer_name || 'Khách lẻ',
                row.customer_phone || '-',
                returnFormatMoney(row.total_amount || 0),
                returnFormatNumber(row.item_count || 0),
                returnFormatDateTime(row.created_at),
                row.reason || '-',
            ]));
        })().catch(event.detail.reject);
    });

    document.addEventListener('DOMContentLoaded', () => {
        initReturnHistoryEvents();
        loadReturnList();
    });
</script>

<?php tgs_pos_layout_footer(); ?>
