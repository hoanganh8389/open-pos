<?php
/**
 * POS Adjustment Export List Page
 */
if (!defined('ABSPATH')) {
    exit;
}

$nonce = wp_create_nonce('tmd_pos_nonce');
$auto_open_create = !empty($tgs_pos_adjustment_export_auto_open);
include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-layout-common.php';

tgs_pos_layout_header('POS Adjustment Export', 'adjustment_export');
?>

<main id="pos-adjustment-export-list" class="pos-page-shell pos-report-compact pos-operation-list">
    <div class="pos-report-workspace">
        <aside class="pos-page-card pos-filter-panel">
            <div class="pos-report-sidebar-title">
                <span>Xuất điều chỉnh</span>
                <button type="button" data-report-sidebar-toggle aria-label="Thu gọn tiêu chí" title="Thu gọn tiêu chí">‹</button>
            </div>
            <div class="pos-report-sidebar-summary">Theo dõi hàng xuất sử dụng, marketing và các lý do điều chỉnh khác.</div>
            <div class="pos-report-sidebar-actions">
                <button id="adj-open-create" type="button" class="pos-btn pos-btn-primary">+ Tạo phiếu mới</button>
                <div class="pos-table-tools" data-pos-excel-tools="1" data-table-id="adj-list-table"
                    data-export-filename="danh-sach-xuat-dieu-chinh">
                    <button type="button" class="pos-btn pos-btn-primary pos-excel-export-btn">Xuất Excel</button>
                </div>
            </div>
        </aside>

        <div class="pos-operation-main">
        <section class="pos-page-card pos-report-table-card">
        <div class="overflow-x-auto pos-table-scroll-frame">
            <table id="adj-list-table" class="min-w-full text-sm pos-smart-grid" data-pos-smart-grid="1"
                data-grid-schema="adjustment-export-list-compact-1" data-smart-grid-server="true" data-excel-server="true">
                <thead>
                    <tr class="border-b border-slate-200 text-left text-gray-700">
                        <th class="py-2 pr-2" data-filter-key="code">Mã phiếu</th>
                        <th class="py-2 pr-2" data-filter-key="reason" data-grid-grow="1">Lý do xuất</th>
                        <th class="py-2 pr-2" data-filter-key="status">Trạng thái</th>
                        <th class="py-2 pr-2 text-right" data-filter-key="items">SL dòng</th>
                        <th class="py-2 pr-2 text-right" data-filter-key="quantity">Tổng SL</th>
                        <th class="py-2 pr-2" data-filter-key="created">Ngày tạo</th>
                    </tr>
                </thead>
                <tbody id="adj-list-body">
                    <tr id="adj-list-empty">
                        <td colspan="6" class="py-6 text-center text-gray-400">Chưa có phiếu xuất điều chỉnh.</td>
                    </tr>
                </tbody>
            </table>
        </div>
        </section>
        <div id="adj-pagination"></div>
        </div>
    </div>

    <div id="adj-toast" class="fixed bottom-4 right-4 hidden rounded-lg px-4 py-3 text-sm text-white shadow-lg"></div>
</main>

<div id="adj-create-modal" class="fixed inset-0 z-50 hidden items-center justify-center p-3">
    <div class="fixed inset-0 bg-black bg-opacity-40" data-close-create="1"></div>
    <div
        class="relative flex max-h-[90vh] w-full max-w-6xl flex-col overflow-hidden rounded-xl border border-slate-300 bg-slate-50 shadow-xl shadow-slate-300/40">
        <div class="flex items-center justify-between border-b border-slate-200 bg-white px-4 py-2">
            <div>
                <h3 class="text-base font-bold">Tạo phiếu xuất điều chỉnh mới</h3>
                <p class="text-xs text-gray-500">Xuất các hàng shop sử dụng nhưng không bán.</p>
            </div>
            <button type="button" class="inline-flex h-8 w-8 items-center justify-center text-gray-600 hover:text-black"
                data-close-create="1" aria-label="Đóng modal">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor"
                    aria-hidden="true">
                    <path fill-rule="evenodd"
                        d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z"
                        clip-rule="evenodd" />
                </svg>
            </button>
        </div>

        <div class="space-y-2 overflow-y-auto p-2">
            <div class="grid grid-cols-1 gap-2 lg:grid-cols-3">
                <div
                    class="rounded-lg border border-slate-300 bg-white p-2 shadow-sm shadow-slate-200/60 lg:col-span-2">
                    <div class="grid grid-cols-1 gap-1 md:grid-cols-2">
                        <div>
                            <label class="text-xs text-gray-600">Mã phiếu</label>
                            <input id="adj-code-preview" type="text"
                                class="adj-compact-field adj-field-text mt-0.5 w-full" readonly>
                        </div>
                        <div>
                            <label class="text-xs text-gray-600">Lý do xuất</label>
                            <select id="adj-reason-key" class="adj-compact-field adj-field-text mt-0.5 w-full">
                                <!-- Populate LIVE từ HTsoft (adjState.context.reason_options). 2 dòng dưới chỉ là fallback khi chưa tải được. -->
                                <option value="XSD1">XSD1 - Xuất sử dụng</option>
                                <option value="XMKT1">XMKT1 - Xuất Marketing / dùng thử</option>
                            </select>
                        </div>
                        <div class="md:col-span-2">
                            <label class="text-xs text-gray-600">Ghi chú</label>
                            <textarea id="adj-note" rows="2" class="adj-compact-field mt-0.5 w-full"
                                placeholder="Diễn giải lý do xuất..."></textarea>
                        </div>
                    </div>
                </div>

                <div
                    class="relative z-30 rounded-lg border border-slate-300 bg-white p-2 shadow-sm shadow-slate-200/60">
                    <label class="mb-0.5 block text-xs text-gray-600">Tìm sản phẩm</label>
                    <div class="relative">
                        <input id="adj-search" type="text" class="adj-compact-field adj-field-text w-full"
                            placeholder="Nhập mã hàng hoặc tên sản phẩm...">
                        <div id="adj-search-results"
                            class="absolute z-[120] mt-1 hidden max-h-72 w-full overflow-y-auto rounded-md border border-slate-300 bg-white shadow-lg shadow-slate-300/30">
                        </div>
                    </div>
                    <div id="adj-shop-caption" class="mt-1 text-xs text-gray-500"></div>
                </div>
            </div>

            <div class="relative z-10 rounded-lg border border-slate-300 bg-white p-2 shadow-sm shadow-slate-200/60">
                <div class="overflow-x-auto adj-table-scroll-frame">
                    <table class="adj-table-bordered adj-table-sticky-head min-w-full text-sm"
                        data-smart-grid-filters="false" data-smart-grid-sort="false">
                        <thead>
                            <tr class="text-left text-gray-700">
                                <th class="w-20">STT</th>
                                <th class="min-w-[180px]">Mã hàng</th>
                                <th class="min-w-[320px]">Tên hàng</th>
                                <th class="w-28 text-right">SL</th>
                                <th class="w-28">ĐVT</th>
                                <th class="w-16"></th>
                            </tr>
                        </thead>
                        <tbody id="adj-items">
                            <tr id="adj-empty-row">
                                <td colspan="6" class="py-2 text-center text-gray-400">Chưa có sản phẩm. Hãy tìm sản
                                    phẩm ở ô tìm kiếm phía trên.</td>
                            </tr>
                        </tbody>
                        <tfoot>
                            <tr class="font-semibold text-gray-700">
                                <td id="adj-total-lines-cell"></td>
                                <td></td>
                                <td></td>
                                <td class="text-right" id="adj-total-qty">0</td>
                                <td></td>
                                <td></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>

                <div
                    class="pos-form-actions mt-2 flex flex-col gap-1 border-t border-slate-200 pt-2 sm:flex-row sm:items-center sm:justify-between">
                    <div class="text-sm text-gray-600">Tổng số dòng SKU: <strong id="adj-total-lines">0</strong></div>
                    <button id="adj-submit" type="button" class="pos-btn pos-btn-primary">Tạo
                        phiếu xuất điều chỉnh</button>
                </div>
            </div>
        </div>
    </div>
</div>

<div id="adj-detail-modal" class="fixed inset-0 z-50 hidden items-center justify-center p-3">
    <div class="fixed inset-0 bg-black bg-opacity-40" data-close-detail="1"></div>
    <div
        class="relative flex max-h-[90vh] w-full max-w-5xl flex-col overflow-hidden rounded-xl border border-slate-300 bg-slate-50 shadow-xl shadow-slate-300/40">
        <div class="flex items-center justify-between border-b border-slate-200 bg-white px-4 py-2">
            <div>
                <h3 class="text-base font-bold" id="adj-detail-title">Chi tiết phiếu</h3>
                <p class="text-xs text-gray-500" id="adj-detail-subtitle"></p>
            </div>
            <button type="button" class="inline-flex h-8 w-8 items-center justify-center text-gray-600 hover:text-black"
                data-close-detail="1" aria-label="Đóng modal">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor"
                    aria-hidden="true">
                    <path fill-rule="evenodd"
                        d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z"
                        clip-rule="evenodd" />
                </svg>
            </button>
        </div>

        <div class="overflow-y-auto p-2" id="adj-detail-content">
            <div id="adj-detail-loading" class="py-3 text-center text-gray-500">Đang tải...</div>
            <div id="adj-detail-main" class="hidden">
                <div class="mb-2 grid grid-cols-1 gap-1 text-sm md:grid-cols-2">
                    <div><span class="font-semibold">Mã phiếu:</span> <span id="adj-d-code"></span></div>
                    <div><span class="font-semibold">Trạng thái:</span> <span id="adj-d-status"></span></div>
                    <div><span class="font-semibold">Lý do xuất:</span> <span id="adj-d-reason"></span></div>
                    <div><span class="font-semibold">Ngày tạo:</span> <span id="adj-d-created"></span></div>
                    <div class="md:col-span-2"><span class="font-semibold">Ghi chú:</span> <span id="adj-d-note"></span>
                    </div>
                </div>

                <div class="mb-2 flex justify-end">
                    <div class="pos-table-tools" data-pos-excel-tools="1" data-table-id="adj-detail-table" data-export-filename="chi-tiet-xuat-dieu-chinh">
                        <button type="button" class="pos-btn pos-btn-sm pos-btn-primary pos-excel-export-btn">Xuất Excel</button>
                    </div>
                </div>

                <div class="overflow-x-auto border border-slate-300 bg-white">
                    <table id="adj-detail-table" class="adj-table-bordered min-w-full text-sm">
                        <thead>
                            <tr class="text-left text-gray-700">
                                <th>STT</th>
                                <th>Mã hàng</th>
                                <th>Tên hàng</th>
                                <th class="text-right">SL</th>
                                <th>ĐVT</th>
                            </tr>
                        </thead>
                        <tbody id="adj-detail-items"></tbody>
                        <tfoot>
                            <tr class="font-semibold text-gray-700">
                                <td id="adj-detail-total-lines">Tổng: 0 dòng</td>
                                <td></td>
                                <td></td>
                                <td class="text-right" id="adj-detail-total-qty">0</td>
                                <td></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
.adj-compact-field {
    min-height: 22px;
    border: 1px solid #cbd5e1;
    border-radius: 6px;
    background: #f8fafc;
    padding: 6px 8px;
    line-height: 1.2;
    box-shadow: none;
    color: #0f172a;
}

.adj-field-text {
    font-size: 14px;
    font-weight: 500;
}

#adj-note,
#adj-code-preview,
#adj-reason-key,
#adj-search {
    font-size: 14px;
    font-weight: 500;
}

.adj-table-scroll-frame {
    max-height: min(50vh, 500px);
    overflow: auto;
}

.adj-table-bordered {
    border-collapse: separate;
    border-spacing: 0;
}

.adj-table-bordered th,
.adj-table-bordered td {
    padding: 4px;
    vertical-align: middle;
    border-right: 1px solid #cbd5e1;
    border-bottom: 1px solid #cbd5e1;
}

.adj-table-bordered th:first-child,
.adj-table-bordered td:first-child {
    border-left: 1px solid #cbd5e1;
}

.adj-table-bordered thead tr:first-child th {
    border-top: 1px solid #cbd5e1;
    background: #f1f5f9;
    color: #334155;
    font-weight: 700;
}

.adj-table-sticky-head thead tr:first-child th {
    position: sticky;
    top: 0;
    z-index: 10;
    background: #f1f5f9;
}

.adj-table-bordered tbody tr:nth-child(even) td {
    background: #fcfdff;
}

.adj-table-bordered tfoot td {
    background: #f8fafc;
    color: #334155;
}

#adj-empty-row td {
    height: 7.5rem;
    vertical-align: middle;
}

#adj-items input,
#adj-items select,
#adj-items textarea {
    min-height: 18px;
    padding: 0 !important;
    line-height: 1.2;
    border: 0 !important;
    background: transparent !important;
    box-shadow: none !important;
}

#adj-search-results .adj-pick-item:hover {
    background: #f8fafc;
}

#adj-items .adj-del {
    line-height: 1.1;
}

</style>


<script>
const adjNonce = '<?php echo esc_js($nonce); ?>';
const adjAjaxUrl = '<?php echo esc_js(admin_url('admin-ajax.php')); ?>';
const adjAutoOpenCreate = <?php echo $auto_open_create ? 'true' : 'false'; ?>;
const adjState = {
    rowSeed: 0,
    searchTimer: null,
    context: null,
};

function adjToast(message, type = 'success') {
    const box = document.getElementById('adj-toast');
    box.textContent = message || '';
    box.classList.remove('hidden');
    box.style.backgroundColor = type === 'error' ? '#dc2626' : '#059669';
    setTimeout(() => box.classList.add('hidden'), 2600);
}

function adjEsc(str) {
    return String(str || '').replace(/[&<>"']/g, (m) => ({
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#39;'
    } [m]));
}

function adjFmtNumber(value) {
    return Number(value || 0).toLocaleString('vi-VN');
}

function adjFormatDateTime(value) {
    const raw = String(value || '').trim();
    if (!raw) return '';

    const match = raw.match(/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2}):(\d{2}))?/);
    if (!match) return raw;

    const [, year, month, day, hour = '00', minute = '00', second = '00'] = match;
    return `${day}/${month}/${year} (${hour}:${minute}:${second})`;
}

function adjStatusBadge(status) {
    const s = String(status || '').toLowerCase();
    const map = {
        pending: {
            label: 'Chờ duyệt',
            cls: 'bg-amber-100 text-amber-700'
        },
        approved: {
            label: 'Đã duyệt',
            cls: 'bg-green-100 text-green-800'
        },
        rejected: {
            label: 'Từ chối',
            cls: 'bg-rose-100 text-rose-700'
        },
        cancelled: {
            label: 'Đã hủy',
            cls: 'bg-gray-100 text-gray-700'
        },
        converted: {
            label: 'Đã chuyển đổi',
            cls: 'bg-cyan-100 text-cyan-700'
        },
        draft: {
            label: 'Nháp',
            cls: 'bg-slate-100 text-slate-700'
        }
    };
    return map[s] || {
        label: s || 'Không rõ',
        cls: 'bg-gray-100 text-gray-700'
    };
}

function openCreateModal() {
    document.getElementById('adj-create-modal').classList.remove('hidden');
    document.getElementById('adj-create-modal').classList.add('flex');
}

function closeCreateModal() {
    document.getElementById('adj-create-modal').classList.add('hidden');
    document.getElementById('adj-create-modal').classList.remove('flex');
}

function openDetailModal() {
    document.getElementById('adj-detail-modal').classList.remove('hidden');
    document.getElementById('adj-detail-modal').classList.add('flex');
}

function closeDetailModal() {
    document.getElementById('adj-detail-modal').classList.add('hidden');
    document.getElementById('adj-detail-modal').classList.remove('flex');
}

function adjResetForm() {
    document.getElementById('adj-note').value = '';
    adjPopulateReasons();
    // Về lý do mặc định: XSD1 (xuất sử dụng) nếu có, không thì dòng đầu.
    const reasonSelect = document.getElementById('adj-reason-key');
    if (reasonSelect) {
        reasonSelect.value = (adjState.context?.reason_options?.XSD1 != null) ? 'XSD1' : (reasonSelect.options[0]?.value || '');
    }
    document.getElementById('adj-search').value = '';
    document.getElementById('adj-search-results').classList.add('hidden');
    document.getElementById('adj-search-results').innerHTML = '';
    document.getElementById('adj-items').innerHTML =
        '<tr id="adj-empty-row"><td colspan="6" class="py-2 text-center text-gray-400">Chưa có sản phẩm. Hãy tìm sản phẩm ở ô tìm kiếm phía trên.</td></tr>';
    adjState.rowSeed = 0;
    adjRecalcTotals();
    if (adjState.context?.code_preview) {
        document.getElementById('adj-code-preview').value = adjState.context.code_preview;
    }
}

function adjRecalcTotals() {
    const rows = document.querySelectorAll('#adj-items tr[data-row-id]');
    let totalQty = 0;

    rows.forEach((tr, idx) => {
        const no = tr.querySelector('.adj-no');
        if (no) no.textContent = String(idx + 1);
        totalQty += parseFloat(tr.querySelector('.adj-qty')?.value || '0') || 0;
    });

    document.getElementById('adj-total-lines').textContent = String(rows.length);
    document.getElementById('adj-total-lines-cell').textContent = String(rows.length);
    document.getElementById('adj-total-qty').textContent = adjFmtNumber(totalQty);

    const empty = document.getElementById('adj-empty-row');
    if (rows.length === 0 && !empty) {
        document.getElementById('adj-items').innerHTML =
            '<tr id="adj-empty-row"><td colspan="6" class="py-2 text-center text-gray-400">Chưa có sản phẩm. Hãy tìm sản phẩm ở ô tìm kiếm phía trên.</td></tr>';
    }
}

/**
 * Ô chọn ĐVT: nhiều ĐVT (Lon/Lốc/Thùng…) -> <select>; chỉ 1 ĐVT -> input readonly.
 * Mỗi option mang data-ratio = số ĐVT gốc trong 1 ĐVT bán (để quy đổi tồn).
 */
function adjUnitCellHtml(units, fallbackUnit) {
    const list = Array.isArray(units) ? units.filter((u) => u && u.unit) : [];
    if (list.length <= 1) {
        const u = list[0] || {};
        const unitName = u.unit || fallbackUnit || '';
        const ratio = Number(u.ratio) > 0 ? Number(u.ratio) : 1;
        return `<input class="adj-unit w-full text-gray-700" value="${adjEsc(unitName)}" data-ratio="${ratio}" readonly>`;
    }
    const options = list.map((u) => {
        const unitName = adjEsc(u.unit);
        const ratio = Number(u.ratio) > 0 ? Number(u.ratio) : 1;
        const sel = Number(u.is_default) === 1 ? ' selected' : '';
        return `<option value="${unitName}" data-ratio="${ratio}"${sel}>${unitName}</option>`;
    }).join('');
    return `<select class="adj-unit w-full text-gray-700">${options}</select>`;
}

function adjAddRow(row = {}) {
    const tbody = document.getElementById('adj-items');
    const empty = document.getElementById('adj-empty-row');
    if (empty) empty.remove();

    adjState.rowSeed += 1;
    const rid = adjState.rowSeed;
    const tr = document.createElement('tr');
    tr.setAttribute('data-row-id', String(rid));
    tr.className = 'border-b last:border-b-0';
    tr.innerHTML = `
            <td class="adj-no text-gray-500"></td>
            <td><input class="adj-sku w-full text-gray-700" value="${adjEsc(row.sku || '')}" readonly></td>
            <td><input class="adj-name w-full text-gray-700" value="${adjEsc(row.name || '')}" readonly></td>
            <td><input type="number" min="0" step="1" class="adj-qty w-full text-right" value="${row.quantity != null ? adjEsc(row.quantity) : ''}" placeholder="0"></td>
            <td>${adjUnitCellHtml(row.units, row.unit)}</td>
            <td class="text-center"><button type="button" class="adj-del text-red-500 hover:text-red-700">Xóa</button></td>
        `;

    tbody.appendChild(tr);
    adjRecalcTotals();
}

function adjCollectItems() {
    const rows = document.querySelectorAll('#adj-items tr[data-row-id]');
    const items = [];
    rows.forEach((tr) => {
        const sku = (tr.querySelector('.adj-sku')?.value || '').trim();
        const name = (tr.querySelector('.adj-name')?.value || '').trim();
        const unitEl = tr.querySelector('.adj-unit');
        const unit = (unitEl?.value || '').trim();
        let ratio = 1;
        if (unitEl && unitEl.tagName === 'SELECT') {
            const opt = unitEl.options[unitEl.selectedIndex];
            ratio = Number(opt?.getAttribute('data-ratio')) || 1;
        } else if (unitEl) {
            ratio = Number(unitEl.getAttribute('data-ratio')) || 1;
        }
        const quantity = parseFloat(tr.querySelector('.adj-qty')?.value || '0') || 0;

        if (sku && quantity > 0) {
            items.push({
                sku,
                name,
                unit,
                unit_ratio: ratio > 0 ? ratio : 1,
                quantity
            });
        }
    });
    return items;
}

async function adjLoadContext() {
    const fd = new FormData();
    fd.append('action', 'tgs_pos_adj_export_get_context');
    fd.append('nonce', adjNonce);

    const res = await fetch(adjAjaxUrl, {
        method: 'POST',
        body: fd,
        credentials: 'same-origin'
    });
    const json = await res.json();
    if (!json.success) {
        throw new Error(json?.data?.message || 'Không thể tải thông tin shop.');
    }

    adjState.context = json.data || {};
    adjPopulateReasons();
    document.getElementById('adj-code-preview').value = adjState.context.code_preview || '';
    document.getElementById('adj-shop-caption').textContent = [adjState.context.current_shop_name || '', adjState
        .context.current_shop_address || ''
    ].filter(Boolean).join(' - ');
}

/**
 * Đổ danh sách "Lý do xuất" từ HTsoft (context.reason_options = { CODE: nhãn }). Value option = MÃ HTsoft
 * (XSD1/XMKT1/XDC…) để đẩy đúng. Không có dữ liệu -> giữ nguyên fallback tĩnh trong HTML.
 */
function adjPopulateReasons() {
    const select = document.getElementById('adj-reason-key');
    const reasons = adjState.context?.reason_options;
    if (!select || !reasons || typeof reasons !== 'object') {
        return;
    }
    const entries = Object.keys(reasons);
    if (!entries.length) {
        return;
    }
    const prev = select.value;
    select.innerHTML = entries.map((code) => {
        const label = String(reasons[code] || '').trim();
        // Hiện MÃ LÝ DO trước (như HTsoft: "Mã lý do | Lý do") — vd "XSD1 - Xuất sử dụng...".
        const text = label !== '' ? `${code} - ${label}` : code;
        return `<option value="${adjEsc(code)}">${adjEsc(text)}</option>`;
    }).join('');
    // Giữ lựa chọn cũ nếu còn; nếu không, ưu tiên XSD1 (xuất sử dụng), rồi tới dòng đầu.
    if (prev && reasons[prev] != null) {
        select.value = prev;
    } else if (reasons.XSD1 != null) {
        select.value = 'XSD1';
    }
}

async function adjSearchProducts(keyword) {
    const fd = new FormData();
    fd.append('action', 'tgs_pos_adj_export_search_products');
    fd.append('nonce', adjNonce);
    fd.append('query', keyword || '');
    fd.append('limit', '20');

    const res = await fetch(adjAjaxUrl, {
        method: 'POST',
        body: fd,
        credentials: 'same-origin'
    });
    const json = await res.json();
    if (!json.success) {
        throw new Error(json?.data?.message || 'Không thể tìm kiếm sản phẩm.');
    }
    return Array.isArray(json.data?.rows) ? json.data.rows : [];
}

function adjSearchState(type, message) {
    const box = document.getElementById('adj-search-results');
    if (!box) return;

    const icon = type === 'loading'
        ? '<svg class="h-4 w-4 shrink-0 animate-spin text-slate-500" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path></svg>'
        : '<svg class="h-4 w-4 shrink-0 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor"><circle cx="11" cy="11" r="7" stroke-width="2"></circle><path d="m20 20-4-4" stroke-width="2" stroke-linecap="round"></path></svg>';

    box.innerHTML = `<div class="flex items-center gap-2 px-3 py-2 text-sm text-slate-500" role="status">${icon}<span>${adjEsc(message)}</span></div>`;
    box.classList.remove('hidden');
}

function adjRenderSearchResults(rows) {
    const box = document.getElementById('adj-search-results');
    if (!rows.length) {
        adjSearchState('empty', 'Không tìm thấy sản phẩm phù hợp');
        return;
    }

    box.innerHTML = rows.map((row) => {
        const sku = adjEsc(row.sku || '');
        const name = adjEsc(row.name || '');
        const unit = adjEsc(row.unit || '');
        const qty = adjEsc(row.qty || 0);
        const units = adjEsc(JSON.stringify(Array.isArray(row.units) ? row.units : []));
        return `<button type="button" class="adj-pick-item w-full border-b border-slate-200 px-2 py-1 text-left last:border-b-0 hover:bg-gray-50" data-sku="${sku}" data-name="${name}" data-unit="${unit}" data-units="${units}">
                <div class="text-sm font-medium text-gray-800">${name}</div>
                <div class="text-xs text-gray-500">Mã hàng: ${sku} | ĐVT: ${unit || '-'} | Tồn: ${adjFmtNumber(qty)}</div>
            </button>`;
    }).join('');

    box.classList.remove('hidden');
}

let adjPagination = { page: 1, total: 0, total_pages: 1 };
let adjColumnFilters = {};

async function adjLoadList(page = 1) {
    const fd = new FormData();
    fd.append('action', 'tgs_pos_adj_export_list_requests');
    fd.append('nonce', adjNonce);
    fd.append('page', String(page));
    fd.append('column_filters', JSON.stringify(adjColumnFilters));

    const res = await fetch(adjAjaxUrl, {
        method: 'POST',
        body: fd,
        credentials: 'same-origin'
    });
    const json = await res.json();
    adjPagination = json.success
        ? { ...adjPagination, ...(json.data?.pagination || {}), page: Number(page) }
        : { page: 1, total: 0, total_pages: 1 };
    window.TGSPosPagination?.render('adj-pagination', adjPagination, adjLoadList);

    const tbody = document.getElementById('adj-list-body');
    if (!json.success || !Array.isArray(json.data?.rows) || !json.data.rows.length) {
        tbody.innerHTML =
            '<tr id="adj-list-empty"><td colspan="6" class="py-6 text-center text-gray-400">Chưa có phiếu xuất điều chỉnh.</td></tr>';
        return;
    }

    tbody.innerHTML = json.data.rows.map((row) => {
        const st = adjStatusBadge(row.status);
        return `
                <tr class="cursor-pointer border-b border-slate-200 hover:bg-gray-50" data-po-id="${adjEsc(row.po_id)}">
                    <td class="py-2 pr-2 font-medium">${adjEsc(row.po_code || '')}</td>
                    <td class="py-2 pr-2">${adjEsc(row.export_reason_label || '')}</td>
                    <td class="py-2 pr-2"><span class="rounded-full px-2 py-0.5 text-xs ${st.cls}">${st.label}</span></td>
                    <td class="py-2 pr-2 text-right">${adjFmtNumber(row.total_items || 0)}</td>
                    <td class="py-2 pr-2 text-right">${adjFmtNumber(row.total_quantity || 0)}</td>
                    <td class="py-2 pr-2">${adjEsc(adjFormatDateTime(row.created_at || ''))}</td>
                </tr>
            `;
    }).join('');
}

document.getElementById('adj-list-table')?.addEventListener('pos:smart-grid-filter', function(event) {
    adjColumnFilters = event.detail?.filters || {};
    adjLoadList(1);
});
document.getElementById('adj-list-table')?.addEventListener('pos:excel-export-all', function(event) {
    event.detail.handled = true;
    (async () => {
        const rows = await window.TGSPosPagination.collectAll(async (page) => {
            const fd = new FormData();
            fd.append('action', 'tgs_pos_adj_export_list_requests');
            fd.append('nonce', adjNonce);
            fd.append('page', String(page));
            fd.append('column_filters', JSON.stringify(adjColumnFilters));
            const response = await fetch(adjAjaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' });
            const json = await response.json();
            if (!json?.success) throw new Error(json?.data?.message || 'Không lấy được danh sách xuất điều chỉnh.');
            return { rows: json.data?.rows || [], pagination: json.data?.pagination || {} };
        }, event.detail.onProgress);
        event.detail.resolve(rows.map((row, index) => [
            index + 1,
            row.po_code || '',
            row.export_reason_label || '',
            adjStatusBadge(row.status).label,
            adjFmtNumber(row.total_items || 0),
            adjFmtNumber(row.total_quantity || 0),
            adjFormatDateTime(row.created_at || ''),
        ]));
    })().catch(event.detail.reject);
});

async function adjOpenDetail(poId) {
    openDetailModal();
    document.getElementById('adj-detail-loading').classList.remove('hidden');
    document.getElementById('adj-detail-main').classList.add('hidden');

    const fd = new FormData();
    fd.append('action', 'tgs_pos_adj_export_get_request_detail');
    fd.append('nonce', adjNonce);
    fd.append('po_id', String(poId || 0));

    const res = await fetch(adjAjaxUrl, {
        method: 'POST',
        body: fd,
        credentials: 'same-origin'
    });
    const json = await res.json();
    if (!json.success) {
        document.getElementById('adj-detail-loading').textContent = json?.data?.message ||
            'Không tải được chi tiết phiếu.';
        return;
    }

    const h = json.data?.header || {};
    const items = Array.isArray(json.data?.items) ? json.data.items : [];
    const st = adjStatusBadge(h.status);

    document.getElementById('adj-detail-title').textContent = `Chi tiết phiếu ${h.po_code || ''}`;
    document.getElementById('adj-detail-subtitle').textContent = `PO ID: ${h.po_id || ''}`;
    document.getElementById('adj-d-code').textContent = h.po_code || '';
    document.getElementById('adj-d-status').innerHTML =
        `<span class="rounded-full px-2 py-0.5 text-xs ${st.cls}">${st.label}</span>`;
    document.getElementById('adj-d-reason').textContent = h.export_reason_label || '';
    document.getElementById('adj-d-created').textContent = adjFormatDateTime(h.created_at || '');
    document.getElementById('adj-d-note').textContent = h.note || '-';

    const detailTotalQty = items.reduce((sum, it) => sum + (Number(it.quantity || 0) || 0), 0);
    document.getElementById('adj-detail-items').innerHTML = items.map((it, idx) => `
            <tr class="border-b border-slate-200 last:border-b-0">
                <td class="text-gray-500">${idx + 1}</td>
                <td>${adjEsc(it.product_sku || '')}</td>
                <td>${adjEsc(it.product_name || '')}</td>
                <td class="text-right">${adjFmtNumber(it.quantity || 0)}</td>
                <td>${adjEsc(it.unit || '')}</td>
            </tr>
        `).join('') || '<tr><td colspan="5" class="py-2 text-center text-gray-400">Không có dòng sản phẩm.</td></tr>';

    document.getElementById('adj-detail-total-lines').textContent = `Tổng: ${items.length} dòng`;
    document.getElementById('adj-detail-total-qty').textContent = adjFmtNumber(detailTotalQty);
    document.getElementById('adj-detail-loading').classList.add('hidden');
    document.getElementById('adj-detail-main').classList.remove('hidden');
    document.querySelector('#adj-detail-modal [data-pos-excel-tools]')?.setAttribute(
        'data-export-filename',
        h.po_code || 'chi-tiet-xuat-dieu-chinh'
    );
    window.tgsPosTableExcelToolsInit?.(document.getElementById('adj-detail-modal'));
}

async function adjSubmit() {
    const reasonKey = document.getElementById('adj-reason-key').value || 'XSD1';
    const note = (document.getElementById('adj-note').value || '').trim();
    const items = adjCollectItems();

    if (!items.length) {
        adjToast('Vui lòng thêm ít nhất 1 sản phẩm hợp lệ.', 'error');
        return;
    }

    const btn = document.getElementById('adj-submit');
    btn.disabled = true;
    btn.style.opacity = '0.65';

    try {
        const fd = new FormData();
        fd.append('action', 'tgs_pos_adj_export_create_request');
        fd.append('nonce', adjNonce);
        fd.append('reason_key', reasonKey);
        fd.append('note', note);
        fd.append('items', JSON.stringify(items));

        const res = await fetch(adjAjaxUrl, {
            method: 'POST',
            body: fd,
            credentials: 'same-origin'
        });
        const json = await res.json();
        if (!json.success) {
            throw new Error(json?.data?.message || 'Không thể tạo phiếu xuất điều chỉnh.');
        }

        adjToast(`Đã tạo phiếu ${json.data?.po_code || ''}`.trim(), 'success');
        closeCreateModal();
        adjResetForm();
        await adjLoadContext();
        await adjLoadList();
    } catch (err) {
        adjToast(err.message || 'Có lỗi xảy ra.', 'error');
    } finally {
        btn.disabled = false;
        btn.style.opacity = '1';
    }
}

document.addEventListener('click', function(e) {
    const row = e.target.closest('tr[data-po-id]');
    if (row) {
        e.preventDefault();
        const poId = parseInt(row.getAttribute('data-po-id') || '0', 10);
        if (poId > 0) {
            adjOpenDetail(poId);
        }
        return;
    }

    const delBtn = e.target.closest('.adj-del');
    if (delBtn) {
        e.preventDefault();
        delBtn.closest('tr')?.remove();
        adjRecalcTotals();
        return;
    }

    const pickBtn = e.target.closest('.adj-pick-item');
    if (pickBtn) {
        e.preventDefault();
        let units = [];
        try {
            units = JSON.parse(pickBtn.getAttribute('data-units') || '[]');
        } catch (_) {
            units = [];
        }
        const rowData = {
            sku: pickBtn.getAttribute('data-sku') || '',
            name: pickBtn.getAttribute('data-name') || '',
            unit: pickBtn.getAttribute('data-unit') || '',
            units: Array.isArray(units) ? units : [],
        };

        const existing = Array.from(document.querySelectorAll('.adj-sku')).find((input) => (input.value || '')
            .trim() === rowData.sku);
        if (existing) {
            const tr = existing.closest('tr');
            const qty = tr?.querySelector('.adj-qty');
            if (qty) {
                const oldQty = parseFloat(qty.value || '0') || 0;
                qty.value = String(oldQty + 1);
                qty.focus();
                qty.select();
            }
            adjRecalcTotals();
        } else {
            adjAddRow({
                ...rowData,
                quantity: 1
            });
        }

        document.getElementById('adj-search').value = '';
        document.getElementById('adj-search-results').classList.add('hidden');
        return;
    }

    if (e.target.closest('[data-close-create="1"]')) {
        closeCreateModal();
        return;
    }

    if (e.target.closest('[data-close-detail="1"]')) {
        closeDetailModal();
        return;
    }

    const box = document.getElementById('adj-search-results');
    const input = document.getElementById('adj-search');
    if (box && input && !box.contains(e.target) && e.target !== input) {
        box.classList.add('hidden');
    }
});

document.addEventListener('DOMContentLoaded', async function() {
    try {
        await adjLoadContext();
        adjResetForm();
        await adjLoadList();
    } catch (err) {
        adjToast(err.message || 'Không thể tải dữ liệu.', 'error');
    }

    document.getElementById('adj-open-create')?.addEventListener('click', function() {
        adjResetForm();
        openCreateModal();
    });

    document.getElementById('adj-submit')?.addEventListener('click', adjSubmit);

    document.getElementById('adj-search')?.addEventListener('input', function() {
        const q = (this.value || '').trim();
        clearTimeout(adjState.searchTimer);
        adjState.searchTimer = setTimeout(async () => {
            if (q.length < 1) {
                document.getElementById('adj-search-results')?.classList.add('hidden');
                document.getElementById('adj-search-results').innerHTML = '';
                return;
            }

            adjSearchState('loading', 'Đang tìm...');
            try {
                const rows = await adjSearchProducts(q);
                if ((document.getElementById('adj-search')?.value || '').trim() !== q) return;
                adjRenderSearchResults(rows);
            } catch (_) {
                if ((document.getElementById('adj-search')?.value || '').trim() !== q) return;
                adjSearchState('error', 'Không thể tìm kiếm, vui lòng thử lại');
            }
        }, 220);
    });

    document.getElementById('adj-items')?.addEventListener('input', function(e) {
        const input = e.target;
        if (!(input instanceof HTMLInputElement)) return;
        if (input.classList.contains('adj-qty')) {
            adjRecalcTotals();
        }
    });

    if (adjAutoOpenCreate) {
        openCreateModal();
    }
});
</script>

<?php tgs_pos_layout_footer(); ?>
