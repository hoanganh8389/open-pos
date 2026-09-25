<?php
/**
 * POS Transfer Request List Page
 */
if (!defined('ABSPATH')) {
    exit;
}

$nonce = wp_create_nonce('tmd_pos_nonce');
$today = current_time('Y-m-d');
include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-layout-common.php';

tgs_pos_layout_header('POS Transfer Request List', 'transfer_request');
?>

<main id="pos-transfer-request-list" class="pos-page-shell pos-report-compact pos-operation-list">
    <div class="pos-report-workspace">
        <aside class="pos-page-card pos-filter-panel">
            <div class="pos-report-sidebar-title">
                <span>Phiếu điều chuyển</span>
                <button type="button" data-report-sidebar-toggle aria-label="Thu gọn tiêu chí" title="Thu gọn tiêu chí">‹</button>
            </div>
            <div class="pos-report-sidebar-summary">Theo dõi và tạo đề nghị điều chuyển hàng giữa các shop.</div>
            <div class="pos-filter-grid mt-3" aria-label="Lọc theo ngày tạo phiếu">
                <label>
                    <span>Từ ngày tạo</span>
                    <input type="date" id="poa-created-from" class="pos-filter-input w-full" autocomplete="off" value="<?php echo esc_attr($today); ?>">
                </label>
                <label>
                    <span>Đến ngày tạo</span>
                    <input type="date" id="poa-created-to" class="pos-filter-input w-full" autocomplete="off" value="<?php echo esc_attr($today); ?>">
                </label>
                <label class="pos-report-full-field">
                    <span>Trạng thái</span>
                    <select id="poa-status-filter" class="pos-filter-input w-full">
                        <option value="">Tất cả trạng thái</option>
                        <option value="pending">Chờ duyệt</option>
                        <option value="approved">Đã duyệt</option>
                        <option value="rejected">Từ chối</option>
                        <option value="cancelled">Đã hủy</option>
                        <option value="draft">Nháp</option>
                    </select>
                </label>
                <button type="button" id="poa-apply-created-filter" class="pos-btn pos-btn-primary">Lọc</button>
                <button type="button" id="poa-reset-created-filter" class="pos-btn pos-btn-secondary">Xóa lọc ngày</button>
            </div>
            <div class="pos-report-sidebar-actions">
                <a href="<?php echo esc_url(home_url('pos-transfer-request-create')); ?>" class="pos-btn pos-btn-primary">+ Tạo phiếu mới</a>
                <button type="button" id="poa-btn-resync" class="pos-btn pos-btn-secondary" title="Đọc lại trạng thái phiếu SO của shop từ HTsoft">↻ Đồng bộ lại SO</button>
                <button type="button" id="poa-btn-cleanup" class="pos-btn pos-btn-danger" title="Xóa vĩnh viễn toàn bộ phiếu đề nghị của shop này">🗑 Xóa toàn bộ (làm sạch)</button>
                <div id="poa-sync-status" class="text-xs text-gray-500 mt-1" aria-live="polite"></div>
                <div class="pos-table-tools" data-pos-excel-tools="1" data-table-id="poa-list-table"
                    data-export-filename="danh-sach-phieu-chuyen-hang">
                    <button type="button" class="pos-btn pos-btn-primary pos-excel-export-btn">Xuất Excel</button>
                </div>
            </div>
        </aside>

        <div class="pos-operation-main">
        <section class="pos-page-card pos-report-table-card">
        <div class="overflow-x-auto pos-table-scroll-frame">
            <table id="poa-list-table" class="min-w-full text-sm pos-smart-grid" data-pos-smart-grid="1"
                data-grid-schema="transfer-request-list-compact-2" data-smart-grid-server="true" data-excel-server="true">
                <thead>
                    <tr class="text-left text-gray-600 border-b">
                        <th class="py-2 pr-2" data-filter-key="code">Mã phiếu</th>
                        <th class="py-2 pr-2" data-filter-key="status">Trạng thái</th>
                        <th class="py-2 pr-2">Đẩy HTsoft</th>
                        <th class="py-2 pr-2" data-filter-key="from_shop" data-grid-grow="1">Shop gửi</th>
                        <th class="py-2 pr-2" data-filter-key="to_shop">Shop nhận</th>
                        <th class="py-2 pr-2" data-filter-key="items">SL dòng</th>
                        <th class="py-2 pr-2" data-filter-key="quantity">Tổng SL</th>
                        <th class="py-2 pr-2" data-filter-key="created">Ngày tạo</th>
                        <th class="py-2 pr-2 w-20 text-center">Sửa</th>
                    </tr>
                </thead>
                <tbody id="poa-list-body">
                    <tr id="poa-list-empty">
                        <td colspan="9" class="text-center text-gray-400 py-8">Chưa có phiếu chuyển hàng.</td>
                    </tr>
                </tbody>
            </table>
        </div>
        </section>
        <div id="poa-pagination"></div>
        </div>
    </div>
</main>

<div id="poa-detail-modal" class="fixed inset-0 z-50 hidden items-center justify-center p-4">
    <div class="fixed inset-0 bg-black bg-opacity-40" data-close-modal="1"></div>
    <div class="poa-detail-dialog relative bg-white rounded-2xl w-full max-h-[90vh] overflow-hidden flex flex-col" style="width: min(96vw, 1440px); max-width: none; max-height: 92vh;">
        <div class="poa-detail-modal-header px-4 py-2 border-b flex items-center justify-between">
            <div>
                <h3 class="text-lg font-bold" id="poa-detail-title">Chi tiết phiếu</h3>
                <p class="text-xs text-gray-500 mt-1" id="poa-detail-subtitle"></p>
            </div>
            <button type="button" class="w-10 h-10 rounded-full inline-flex items-center justify-center text-gray-500 hover:text-gray-700 hover:bg-gray-100" data-close-modal="1" aria-label="Đóng modal">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                    <path fill-rule="evenodd" d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z" clip-rule="evenodd" />
                </svg>
            </button>
        </div>

        <div class="p-4 overflow-y-auto" id="poa-detail-content">
            <div id="poa-detail-loading" class="text-center text-gray-500 py-8">Đang tải...</div>
            <div id="poa-detail-main" class="hidden">
                <section class="poa-detail-info-panel mb-3">
                    <div class="poa-detail-info-heading">
                        <h4>Thông tin phiếu</h4>
                    </div>
                    <div id="poa-detail-info-body" class="poa-detail-info text-sm">
                        <div class="poa-detail-info-cell"><span>Mã phiếu</span><strong id="poa-d-code"></strong></div>
                        <div class="poa-detail-info-cell"><span>Ngày tạo</span><strong id="poa-d-created"></strong></div>
                        <div class="poa-detail-info-cell"><span>Chi nhánh gửi</span><strong id="poa-d-transfer"></strong></div>
                        <div class="poa-detail-info-cell"><span>Nơi nhận</span><strong id="poa-d-receive"></strong></div>
                        <div class="poa-detail-info-cell"><span>Nhân viên (HTsoft)</span><strong id="poa-d-employee">—</strong></div>
                        <div class="poa-detail-info-cell"><span>Khách hàng</span><strong id="poa-d-customer">—</strong></div>
                        <div class="poa-detail-info-cell"><span>Trạng thái</span><strong id="poa-d-status"></strong></div>
                        <div class="poa-detail-info-cell"><span>Lý do xuất</span><strong id="poa-d-reason">—</strong></div>
                        <div class="poa-detail-info-cell"><span>SO HTsoft</span><strong id="poa-d-so">—</strong></div>
                        <div class="poa-detail-info-cell poa-detail-info-empty" aria-hidden="true"></div>
                        <div class="poa-detail-info-cell poa-detail-info-full"><span>Duyệt bởi</span><strong id="poa-d-approved">—</strong></div>
                        <div class="poa-detail-info-cell poa-detail-info-full"><span>Ghi chú phiếu</span><strong id="poa-d-note">—</strong></div>
                        <div class="poa-detail-info-cell poa-detail-info-full"><span>Ghi chú từ HTsoft</span><strong id="poa-d-htnote">—</strong></div>
                    </div>
                </section>

                <div class="poa-detail-actions mb-2 flex justify-end items-center gap-2">
                    <button type="button" id="poa-edit-request" class="pos-btn pos-btn-sm pos-btn-secondary" disabled aria-disabled="true">✎ Sửa phiếu</button>
                    <button type="button" id="poa-repush-so" class="pos-btn pos-btn-sm pos-btn-primary hidden">⤴ Đẩy SO sang HTsoft</button>
                    <div class="pos-table-tools" data-pos-excel-tools="1" data-table-id="poa-detail-table" data-export-filename="chi-tiet-phieu-chuyen-hang">
                        <button type="button" class="pos-btn pos-btn-sm pos-btn-primary pos-excel-export-btn">Xuất Excel</button>
                    </div>
                </div>

                <div class="overflow-x-auto border border-gray-100 rounded-lg">
                    <table id="poa-detail-table" class="min-w-full text-sm">
                        <thead>
                            <tr class="text-left text-gray-600 border-b">
                                <th class="py-2 px-3">#</th>
                                <th class="py-2 px-3">SKU</th>
                                <th class="py-2 px-3">Tên sản phẩm</th>
                                <th class="py-2 px-3">ĐVT CB</th>
                                <th class="py-2 px-3 text-right">SL ĐVT CB</th>
                                <th class="py-2 px-3 text-right">Tồn lúc tạo</th>
                                <th class="py-2 px-3">Ghi chú</th>
                                <th class="py-2 px-3">Số lô</th>
                                <th class="py-2 px-3">Hạn dùng</th>
                            </tr>
                        </thead>
                        <tbody id="poa-detail-items"></tbody>
                        <tfoot>
                            <tr class="font-semibold text-gray-700">
                                <td class="py-2 px-3 text-right" id="poa-detail-total-lines">0</td>
                                <td class="py-2 px-3"></td>
                                <td class="py-2 px-3"></td>
                                <td class="py-2 px-3"></td>
                                <td class="py-2 px-3 text-right" id="poa-detail-total-qty">0</td>
                                <td class="py-2 px-3 text-right" id="poa-detail-total-stock">0</td>
                                <td class="py-2 px-3"></td>
                                <td class="py-2 px-3"></td>
                                <td class="py-2 px-3"></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
    .poa-detail-info-panel {
        overflow: hidden;
        border: 1px solid #c8d5e5;
        border-radius: 10px;
        background: #fff;
    }

    .poa-detail-info-heading {
        display: flex;
        align-items: center;
        justify-content: space-between;
        min-height: 30px;
        padding: 6px 9px;
        background: #eaf0f7;
        border-bottom: 1px solid #c8d5e5;
    }

    .poa-detail-info-heading h4 {
        margin: 0;
        color: #25364d;
        font-size: 13px;
        font-weight: 700;
    }

    .poa-detail-info {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .poa-detail-info-cell {
        display: grid;
        grid-template-columns: minmax(130px, 28%) minmax(0, 1fr);
        align-items: center;
        min-height: 27px;
        border-bottom: 1px solid #d7e0ec;
    }

    .poa-detail-info-cell:nth-child(odd):not(.poa-detail-info-full) {
        border-right: 1px solid #d7e0ec;
    }

    .poa-detail-info-empty {
        display: block;
    }

    .poa-detail-info-cell > span,
    .poa-detail-info-cell > strong {
        padding: 6px 8px;
    }

    .poa-detail-info-cell > span {
        align-self: stretch;
        display: flex;
        align-items: center;
        color: #64748b;
        font-size: 12px;
        font-weight: 600;
        border-right: 1px solid #d7e0ec;
    }

    .poa-detail-info-cell > strong {
        min-width: 0;
        color: #1e293b;
        font-size: 12px;
        font-weight: 600;
        overflow-wrap: anywhere;
    }

    .poa-detail-info-full {
        grid-column: 1 / -1;
        grid-template-columns: minmax(130px, 14%) minmax(0, 1fr);
    }

    .poa-detail-info-cell:last-child {
        border-bottom: 0;
    }

    .poa-detail-modal-header h3 {
        font-size: 16px;
        line-height: 1.25;
    }

    .poa-detail-modal-header button[data-close-modal] {
        width: 34px;
        height: 34px;
    }

    .poa-detail-actions .pos-btn {
        min-height: 40px;
        padding: 7px 10px;
        font-size: 13px;
        line-height: 1.25;
    }

    #poa-detail-table {
        font-size: 11px;
    }

    #poa-detail-table th,
    #poa-detail-table td {
        height: 27px;
        padding: 4px 6px;
    }

    #poa-edit-request:disabled {
        cursor: not-allowed;
        opacity: .45;
        color: #64748b;
        background: #f1f5f9;
        border-color: #cbd5e1;
        box-shadow: none;
    }

    .poa-state-badge {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 2px 8px;
        border: 1px solid var(--pos-ui-border, #b8c5d6);
        border-radius: 6px;
        color: #475569;
        background: var(--pos-ui-surface-soft, #f8fafc);
        font-size: 12px;
        font-weight: 500;
        white-space: nowrap;
    }

    .poa-state-badge::before {
        content: '';
        flex: 0 0 auto;
        width: 6px;
        height: 6px;
        border-radius: 999px;
        background: #9ca3af;
    }

    .poa-state--pending::before { background: var(--pos-ui-warning, #b45309); }
    .poa-state--approved::before { background: var(--pos-ui-success, #047857); }
    .poa-state--rejected::before,
    .poa-state--cancelled::before { background: var(--pos-ui-danger, #be123c); }
    .poa-state--converted::before { background: #0891b2; }
    .poa-state--pushed::before { background: #2563eb; }
    .poa-state--not-pushed::before,
    .poa-state--draft::before { background: #9ca3af; }

    @media (max-width: 767px) {
        .poa-detail-info {
            grid-template-columns: 1fr;
        }

        .poa-detail-info-empty {
            display: none;
        }

        .poa-detail-info-cell,
        .poa-detail-info-full {
            grid-column: auto;
            grid-template-columns: minmax(115px, 38%) minmax(0, 1fr);
            border-right: 0 !important;
        }
    }
</style>


<script>
    const poaListNonce = '<?php echo esc_js($nonce); ?>';
    const poaListAjaxUrl = '<?php echo esc_js(admin_url('admin-ajax.php')); ?>';

    function poaEsc(str) {
        return String(str || '').replace(/[&<>\"']/g, m => ({
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#39;'
        }[m]));
    }

    function poaFmtNumber(value) {
        return Number(value || 0).toLocaleString('vi-VN');
    }

    function poaFormatDateTime(value) {
        const raw = String(value || '').trim();
        if (!raw) {
            return '';
        }

        const match = raw.match(/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2}):(\d{2}))?/);
        if (!match) {
            return raw;
        }

        const [, year, month, day, hour = '00', minute = '00', second = '00'] = match;
        return `${day}/${month}/${year} (${hour}:${minute}:${second})`;
    }

    function poaStatusBadge(status) {
        const s = String(status || '').toLowerCase();
        const map = {
            pending: { label: 'Chờ duyệt', cls: 'poa-state--pending' },
            approved: { label: 'Đã duyệt', cls: 'poa-state--approved' },
            rejected: { label: 'Từ chối', cls: 'poa-state--rejected' },
            cancelled: { label: 'Đã hủy', cls: 'poa-state--cancelled' },
            converted: { label: 'Đã chuyển đổi', cls: 'poa-state--converted' },
            draft: { label: 'Nháp', cls: 'poa-state--draft' }
        };
        return map[s] || { label: s || 'Không rõ', cls: 'poa-state--draft' };
    }

    function poaPushBadge(row) {
        const pushed = String(row.htsoft_mdcode || '').trim() !== '' && String(row.htsoft_mdid || '').trim() !== '';
        return pushed
            ? '<span class="poa-state-badge poa-state--pushed">Đã đẩy</span>'
            : '<span class="poa-state-badge poa-state--not-pushed">Chưa đẩy</span>';
    }

    function poaReceiveBranchLabel(row) {
        const branch = [row?.htsoft_branch_to_code, row?.htsoft_branch_to_name]
            .map(value => String(value || '').trim())
            .filter(Boolean)
            .join(' - ');
        return branch || String(row?.receive_blog_name || '');
    }

    let poaPagination = { page: 1, total: 0, total_pages: 1 };
    let poaColumnFilters = {};

    function poaAppendCreatedDateFilters(fd) {
        fd.append('created_from', document.getElementById('poa-created-from')?.value || '');
        fd.append('created_to', document.getElementById('poa-created-to')?.value || '');
    }

    async function loadRequestList(page = 1) {
        const fd = new FormData();
        fd.append('action', 'tgs_pos_poa_list_requests');
        fd.append('nonce', poaListNonce);
        fd.append('page', String(page));
        fd.append('column_filters', JSON.stringify(poaColumnFilters));
        poaAppendCreatedDateFilters(fd);

        const res = await fetch(poaListAjaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' });
        const json = await res.json();
        poaPagination = json.success
            ? { ...poaPagination, ...(json.data?.pagination || {}), page: Number(page) }
            : { page: 1, total: 0, total_pages: 1 };
        window.TGSPosPagination?.render('poa-pagination', poaPagination, loadRequestList);

        const tbody = document.getElementById('poa-list-body');
        if (!json.success || !Array.isArray(json.data?.rows) || !json.data.rows.length) {
            tbody.innerHTML = '<tr id="poa-list-empty"><td colspan="9" class="text-center text-gray-400 py-8">Chưa có phiếu chuyển hàng.</td></tr>';
            return;
        }

        const rows = json.data.rows;
        tbody.innerHTML = rows.map((row) => {
            const st = poaStatusBadge(row.status);
            return `
                <tr class="border-b hover:bg-gray-50 cursor-pointer" data-po-id="${poaEsc(row.po_id)}">
                    <td class="py-1 px-1 font-medium">${poaEsc(row.po_code || '')}</td>
                    <td class="py-1 px-1"><span class="poa-state-badge ${st.cls}">${poaEsc(st.label)}</span></td>
                    <td class="py-1 px-1">${poaPushBadge(row)}</td>
                    <td class="py-1 px-1">${poaEsc(row.transfer_blog_name || row.request_blog_name || '')}</td>
                    <td class="py-1 px-1">${poaEsc(poaReceiveBranchLabel(row))}</td>
                    <td class="py-1 px-1 text-right">${poaFmtNumber(row.total_items || 0)}</td>
                    <td class="py-1 px-1 text-right">${poaFmtNumber(row.total_quantity || 0)}</td>
                    <td class="py-1 px-1">${poaEsc(poaFormatDateTime(row.created_at || ''))}</td>
                    <td class="py-1 px-1 text-center">${row.editable ? `<a class="poa-list-edit pos-btn pos-btn-sm pos-btn-secondary" href="<?php echo esc_js(home_url('pos-transfer-request-create')); ?>?edit_po_id=${encodeURIComponent(String(row.po_id || ''))}">Sửa</a>` : ''}</td>
                </tr>
            `;
        }).join('');
    }

    document.getElementById('poa-list-table')?.addEventListener('pos:smart-grid-filter', function(event) {
        poaColumnFilters = event.detail?.filters || {};
        const selectedStatus = document.getElementById('poa-status-filter')?.value || '';
        if (selectedStatus) poaColumnFilters.status = selectedStatus;
        loadRequestList(1);
    });
    document.getElementById('poa-apply-created-filter')?.addEventListener('click', function() {
        const from = document.getElementById('poa-created-from')?.value || '';
        const to = document.getElementById('poa-created-to')?.value || '';
        if (from && to && from > to) {
            alert('Từ ngày tạo không được lớn hơn đến ngày tạo.');
            return;
        }
        poaColumnFilters = { ...poaColumnFilters, status: document.getElementById('poa-status-filter')?.value || '' };
        loadRequestList(1);
    });
    document.getElementById('poa-reset-created-filter')?.addEventListener('click', function() {
        document.getElementById('poa-created-from').value = '';
        document.getElementById('poa-created-to').value = '';
        document.getElementById('poa-status-filter').value = '';
        poaColumnFilters = { ...poaColumnFilters, status: '' };
        loadRequestList(1);
    });
    document.getElementById('poa-list-table')?.addEventListener('pos:excel-export-all', function(event) {
        event.detail.handled = true;
        (async () => {
            const rows = await window.TGSPosPagination.collectAll(async (page) => {
                const fd = new FormData();
                fd.append('action', 'tgs_pos_poa_list_requests');
                fd.append('nonce', poaListNonce);
                fd.append('page', String(page));
                fd.append('column_filters', JSON.stringify(poaColumnFilters));
                poaAppendCreatedDateFilters(fd);
                const response = await fetch(poaListAjaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' });
                const json = await response.json();
                if (!json?.success) throw new Error(json?.data?.message || 'Không lấy được danh sách phiếu chuyển hàng.');
                return { rows: json.data?.rows || [], pagination: json.data?.pagination || {} };
            }, event.detail.onProgress);
            event.detail.resolve(rows.map((row, index) => [
                index + 1,
                row.po_code || '',
                poaStatusBadge(row.status).label,
                row.transfer_blog_name || row.request_blog_name || '',
                poaReceiveBranchLabel(row),
                poaFmtNumber(row.total_items || 0),
                poaFmtNumber(row.total_quantity || 0),
                poaFormatDateTime(row.created_at || ''),
            ]));
        })().catch(event.detail.reject);
    });

    function openDetailModal() {
        const modal = document.getElementById('poa-detail-modal');
        modal.classList.remove('hidden');
        modal.classList.add('flex');
    }

    function closeDetailModal() {
        const modal = document.getElementById('poa-detail-modal');
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    }

    async function openRequestDetail(poId) {
        openDetailModal();
        document.getElementById('poa-detail-loading').classList.remove('hidden');
        document.getElementById('poa-detail-main').classList.add('hidden');

        const fd = new FormData();
        fd.append('action', 'tgs_pos_poa_get_request_detail');
        fd.append('nonce', poaListNonce);
        fd.append('po_id', String(poId || 0));

        const res = await fetch(poaListAjaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' });
        const json = await res.json();

        if (!json.success) {
            document.getElementById('poa-detail-loading').textContent = json?.data?.message || 'Không tải được chi tiết phiếu.';
            return;
        }

        const h = json.data?.header || {};
        const items = Array.isArray(json.data?.items) ? json.data.items : [];
        const st = poaStatusBadge(h.status);

        document.getElementById('poa-detail-title').textContent = `Chi tiết phiếu ${h.po_code || ''}`;
        document.getElementById('poa-detail-subtitle').textContent = `PO ID: ${h.po_id || ''}`;
        document.getElementById('poa-d-code').textContent = h.po_code || '—';
        document.getElementById('poa-d-transfer').textContent = h.transfer_blog_name || h.request_blog_name || '';
        document.getElementById('poa-d-receive').textContent = poaReceiveBranchLabel(h) || '—';
        document.getElementById('poa-d-status').innerHTML = `<span class="poa-state-badge ${st.cls}">${poaEsc(st.label)}</span>`;
        document.getElementById('poa-d-created').textContent = poaFormatDateTime(h.created_at || '');
        document.getElementById('poa-d-note').textContent = h.note || '-';
        const staffName = String(h.htsoft_staff_name || h.created_by_name || '').trim();
        const staffId = String(h.htsoft_staff_id || '').trim();
        document.getElementById('poa-d-employee').textContent =
            [staffName, staffId ? `(${staffId})` : ''].filter(Boolean).join(' ') || '—';
        const customerCode = String(h.htsoft_kh_code || '').trim();
        const customerName = String(h.htsoft_kh_name || '').trim();
        document.getElementById('poa-d-customer').textContent =
            [customerCode, customerName].filter(Boolean).join(' — ') || '—';
        const reasonCode = String(h.htsoft_reason_code || '').trim();
        const reasonLabel = String(h.htsoft_reason_label || '').trim();
        document.getElementById('poa-d-reason').textContent =
            [reasonCode, reasonLabel].filter(Boolean).join(' — ') || '—';
        const soCode = String(h.htsoft_mdcode || '').trim();
        document.getElementById('poa-d-so').textContent = soCode || 'Chưa đẩy';
        // Cập nhật ngược từ HTsoft (mỗi lần vào trang tự quét).
        const appBy = String(h.htsoft_approved_by || '').trim();
        const appAt = poaFormatDateTime(h.htsoft_approved_date || '');
        document.getElementById('poa-d-approved').textContent =
            appBy ? (appBy + (appAt ? ' — ' + appAt : '')) : (Number(h.htsoft_approved) ? 'Đã duyệt' : 'Chưa duyệt');
        document.getElementById('poa-d-htnote').textContent = String(h.htsoft_note || '').trim() || '—';
        const repushBtn = document.getElementById('poa-repush-so');
        const editBtn = document.getElementById('poa-edit-request');
        if (editBtn) {
            const canEdit = h.editable === true || h.editable === 1 || h.editable === '1';
            editBtn.disabled = !canEdit;
            editBtn.setAttribute('aria-disabled', canEdit ? 'false' : 'true');
            editBtn.dataset.poId = canEdit ? String(h.po_id || '') : '';
            editBtn.title = canEdit
                ? 'Sửa phiếu'
                : 'Phiếu đã hết thời hạn hoặc không còn ở trạng thái cho phép sửa.';
        }
        if (repushBtn) {
            // Chỉ cho đẩy phiếu shop này khởi tạo, CHƯA có SO (không phải bản ghi mirror từ HTsoft).
            const isMirror = String(h.source_kind || '') === 'htsoft_so';
            if (!soCode && !isMirror) {
                repushBtn.classList.remove('hidden');
                repushBtn.dataset.poId = String(h.po_id || 0);
            } else {
                repushBtn.classList.add('hidden');
                repushBtn.removeAttribute('data-po-id');
            }
        }

        const tbody = document.getElementById('poa-detail-items');
        const totalQty = items.reduce((sum, it) => sum + (Number(it.quantity || 0) || 0), 0);
        const totalStock = items.reduce((sum, it) => sum + (Number(it.current_stock || 0) || 0), 0);
        tbody.innerHTML = items.map((it, idx) => `
            <tr class="border-b last:border-b-0">
                <td class="py-2 px-3 text-gray-500">${idx + 1}</td>
                <td class="py-2 px-3">${poaEsc(it.product_sku || '')}</td>
                <td class="py-2 px-3">${poaEsc(it.product_name || '')}</td>
                <td class="py-2 px-3">${poaEsc(it.unit || '')}</td>
                <td class="py-2 px-3 text-right">${poaFmtNumber(it.quantity || 0)}</td>
                <td class="py-2 px-3 text-right">${poaFmtNumber(it.current_stock || 0)}</td>
                <td class="py-2 px-3">${poaEsc(it.note || '')}</td>
                <td class="py-2 px-3">${poaEsc(it.lot_no || '')}</td>
                <td class="py-2 px-3">${poaEsc(poaFormatDateTime(it.exp_date || '').split(' ')[0] || '')}</td>
            </tr>
        `).join('') || '<tr><td colspan="9" class="py-4 text-center text-gray-400">Không có dòng sản phẩm.</td></tr>';

        document.getElementById('poa-detail-total-lines').textContent = String(items.length);
        document.getElementById('poa-detail-total-qty').textContent = poaFmtNumber(totalQty);
        document.getElementById('poa-detail-total-stock').textContent = poaFmtNumber(totalStock);
        document.getElementById('poa-detail-loading').classList.add('hidden');
        document.getElementById('poa-detail-main').classList.remove('hidden');
        document.querySelector('#poa-detail-modal [data-pos-excel-tools]')?.setAttribute(
            'data-export-filename',
            h.po_code || 'chi-tiet-phieu-chuyen-hang'
        );
        window.tgsPosTableExcelToolsInit?.(document.getElementById('poa-detail-modal'));
    }

    document.addEventListener('click', function (e) {
        if (e.target.closest('.poa-list-edit')) {
            return;
        }
        const row = e.target.closest('tr[data-po-id]');
        if (row) {
            e.preventDefault();
            const poId = parseInt(row.getAttribute('data-po-id') || '0', 10);
            if (poId > 0) {
                openRequestDetail(poId);
            }
            return;
        }

        if (e.target.closest('[data-close-modal="1"]')) {
            closeDetailModal();
        }
    });

    function poaSetSyncStatus(msg, kind) {
        const el = document.getElementById('poa-sync-status');
        if (!el) { return; }
        el.textContent = msg || '';
        el.className = 'text-xs mt-1 ' + (
            kind === 'error' ? 'text-rose-600'
            : kind === 'ok' ? 'text-green-600'
            : 'text-gray-500'
        );
    }

    // Đọc lại trạng thái phiếu SO của shop từ HTsoft (best-effort). silent=true khi tự chạy lúc vào trang.
    async function poaResyncSO(silent) {
        const btn = document.getElementById('poa-btn-resync');
        if (btn) { btn.disabled = true; }
        poaSetSyncStatus('Đang đồng bộ SO từ HTsoft...', 'info');
        try {
            const fd = new FormData();
            fd.append('action', 'tgs_pos_poa_resync_so');
            fd.append('nonce', poaListNonce);
            const res = await fetch(poaListAjaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' });
            const json = await res.json();
            if (!json.success) {
                poaSetSyncStatus(json?.data?.message || 'Không đồng bộ được SO.', 'error');
                return false;
            }
            poaSetSyncStatus(json?.data?.message || 'Đã đồng bộ SO.', 'ok');
            return true;
        } catch (err) {
            poaSetSyncStatus('Lỗi kết nối khi đồng bộ SO.', 'error');
            return false;
        } finally {
            if (btn) { btn.disabled = false; }
        }
    }

    // Xóa vĩnh viễn toàn bộ phiếu đề nghị của shop (yêu cầu mật khẩu Tgs@1234).
    async function poaDeleteAll() {
        const password = window.prompt('Nhập mật khẩu để XÓA VĨNH VIỄN toàn bộ phiếu đề nghị của shop này:');
        if (password === null) { return; }
        if (!password) { poaSetSyncStatus('Chưa nhập mật khẩu.', 'error'); return; }
        if (!window.confirm('Thao tác này XÓA VĨNH VIỄN, không thể khôi phục. Tiếp tục?')) { return; }

        const btn = document.getElementById('poa-btn-cleanup');
        if (btn) { btn.disabled = true; }
        poaSetSyncStatus('Đang xóa dữ liệu...', 'info');
        try {
            const fd = new FormData();
            fd.append('action', 'tgs_pos_poa_delete_all_requests');
            fd.append('nonce', poaListNonce);
            fd.append('password', password);
            const res = await fetch(poaListAjaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' });
            const json = await res.json();
            if (!json.success) {
                poaSetSyncStatus(json?.data?.message || 'Không xóa được dữ liệu.', 'error');
                return;
            }
            poaSetSyncStatus(json?.data?.message || 'Đã xóa dữ liệu.', 'ok');
            await loadRequestList(1);
        } catch (err) {
            poaSetSyncStatus('Lỗi kết nối khi xóa dữ liệu.', 'error');
        } finally {
            if (btn) { btn.disabled = false; }
        }
    }

    document.getElementById('poa-btn-resync')?.addEventListener('click', async function () {
        await poaResyncSO(false);
        await loadRequestList(poaPagination.page || 1);
    });
    document.getElementById('poa-btn-cleanup')?.addEventListener('click', poaDeleteAll);

    async function poaRepushSO(poId, btn) {
        if (!poId) { return; }
        if (!window.confirm('Đẩy phiếu này sang HTsoft thành SO (Chờ duyệt)?')) { return; }
        if (btn) { btn.disabled = true; btn.textContent = 'Đang đẩy...'; }
        try {
            const fd = new FormData();
            fd.append('action', 'tgs_pos_poa_repush_so');
            fd.append('nonce', poaListNonce);
            fd.append('po_id', String(poId));
            const res = await fetch(poaListAjaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' });
            const json = await res.json();
            if (!json.success) {
                alert(json?.data?.message || 'Không đẩy được SO.');
                return;
            }
            alert(json?.data?.message || 'Đã đẩy SO.');
            closeDetailModal();
            await poaResyncSO(true);
            await loadRequestList(poaPagination.page || 1);
        } catch (err) {
            alert('Lỗi kết nối khi đẩy SO.');
        } finally {
            if (btn) { btn.disabled = false; btn.textContent = '⤴ Đẩy SO sang HTsoft'; }
        }
    }

    document.getElementById('poa-repush-so')?.addEventListener('click', function () {
        poaRepushSO(parseInt(this.dataset.poId || '0', 10), this);
    });
    document.getElementById('poa-edit-request')?.addEventListener('click', function () {
        const poId = parseInt(this.dataset.poId || '0', 10);
        if (!poId) return;
        window.location.href = '<?php echo esc_js(home_url('pos-transfer-request-create')); ?>?edit_po_id=' + encodeURIComponent(String(poId));
    });

    document.addEventListener('DOMContentLoaded', async function () {
        // Mỗi lần vào trang: tự quét lại trạng thái SO của shop rồi mới render list.
        await poaResyncSO(true);
        loadRequestList();
    });
</script>

<?php tgs_pos_layout_footer(); ?>
