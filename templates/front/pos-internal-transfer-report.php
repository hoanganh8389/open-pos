<?php
/** Báo cáo dòng hàng chuyển kho nội bộ, chỉ đọc dữ liệu BTSoft. */
defined('ABSPATH') || exit;

include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-layout-common.php';
tgs_pos_layout_header('Báo cáo chuyển kho nội bộ', 'internal_transfer_report');

$nonce = wp_create_nonce('tmd_pos_nonce');
$today = current_time('Y-m-d');
?>

<main class="pos-page-shell pos-ui-normalized pos-report-page pos-report-compact px-2 py-2 itr-report" id="itr-report">
    <div class="pos-report-workspace">
        <aside class="pos-page-card pos-filter-panel">
            <div class="pos-report-sidebar-title"><span>Tiêu chí tìm kiếm</span><button type="button" data-report-sidebar-toggle aria-expanded="true">&#8249;</button></div>
            <div class="pos-filter-grid">
                <label class="pos-filter-label"><span class="pos-filter-label-text">Từ ngày</span><input id="itr-from" type="date" class="pos-filter-input" value="<?php echo esc_attr($today); ?>"></label>
                <label class="pos-filter-label"><span class="pos-filter-label-text">Đến ngày</span><input id="itr-to" type="date" class="pos-filter-input" value="<?php echo esc_attr($today); ?>"></label>
                <label class="pos-filter-label"><span class="pos-filter-label-text">Hướng</span><select id="itr-direction" class="pos-filter-input"><option value="all">Tất cả</option><option value="out">Xuất kho</option><option value="in">Nhập kho</option></select></label>
                <label class="pos-filter-label"><span class="pos-filter-label-text">Trạng thái</span><select id="itr-status" class="pos-filter-input"><option value="all">Tất cả</option><option value="pending">Chờ duyệt</option><option value="approved">Đã duyệt</option><option value="rejected">Đã hủy/từ chối</option></select></label>
                <button class="pos-btn pos-btn-primary" id="itr-apply" type="button">Lọc</button>
            </div>
            <div class="pos-report-sidebar-actions">
                <div class="pos-table-tools" data-pos-excel-tools="1" data-table-id="itr-table" data-export-filename="bao-cao-chuyen-kho-noi-bo"><button type="button" class="pos-btn pos-btn-sm pos-btn-primary pos-excel-export-btn">Xuất Excel</button></div>
                <button class="pos-btn pos-btn-sm pos-btn-secondary" id="itr-refresh" type="button">Làm mới</button>
            </div>
        </aside>

        <div class="pos-operation-main">
            <section class="pos-page-card pos-report-table-card itr-report__table-card">
                <div class="pos-table-scroll-frame">
                    <table class="pos-table pos-smart-grid min-w-full text-sm" id="itr-table" data-pos-smart-grid="1" data-smart-grid-stt="false" data-grid-schema="internal-transfer-report-1">
                        <thead><tr>
                            <th data-grid-key="stt" data-type="number">STT</th><th data-grid-key="date" data-type="date">Ngày chứng từ</th><th data-grid-key="code">Số phiếu</th><th data-grid-key="direction">Hướng</th><th data-grid-key="partner">Nơi đối ứng</th>
                            <th data-grid-key="sku">Mã hàng</th><th data-grid-key="name" data-grid-grow="1">Tên hàng</th><th data-grid-key="unit">ĐVT CB</th><th data-grid-key="qty" data-type="number" class="text-right">SL ĐVT CB</th>
                            <th data-grid-key="price" data-type="money" class="text-right">Đơn giá</th><th data-grid-key="amount" data-type="money" class="text-right">Thành tiền</th><th data-grid-key="document">Chứng từ</th><th data-grid-key="lot">Lô / HSD</th><th data-grid-key="note">Ghi chú</th><th data-grid-key="status">Trạng thái</th>
                        </tr></thead>
                        <tbody id="itr-body"><tr><td colspan="15" class="text-center text-gray-400 py-8">Đang tải dữ liệu...</td></tr></tbody>
                        <tfoot><tr><td id="itr-total-lines">0</td><td></td><td></td><td></td><td></td><td></td><td></td><td></td><td class="text-right" id="itr-total-quantity">0</td><td></td><td class="text-right" id="itr-total-amount">0 đ</td><td></td><td></td><td></td><td></td></tr></tfoot>
                    </table>
                </div>
            </section>
            <footer class="itr-report__footer"><span id="itr-result"></span><div id="itr-pager"></div></footer>
        </div>
    </div>
</main>

<style>
    .itr-report__table-card { overflow: hidden; min-height: 0; }
    #itr-table { font-size: 12px; white-space: nowrap; } #itr-table th, #itr-table td { padding: 6px 8px; vertical-align: middle; } #itr-table tfoot { font-weight: 700; background: #eef4fb; }
    .itr-note { max-width: 220px; overflow: hidden; text-overflow: ellipsis; }.itr-state { display: inline-flex; align-items: center; padding: 2px 7px; border: 1px solid #b9c9dd; border-radius: 6px; color: #475569; background: #f8fafc; }
    .itr-state--approved { color: #047857; }.itr-state--pending { color: #b45309; }.itr-state--rejected { color: #be123c; }
    .itr-report__footer { display:flex; align-items:center; justify-content:space-between; gap:12px; padding:8px 4px; color:#64748b; font-size:11px; }.itr-report__footer button { min-width:30px; height:28px; border:1px solid #b9c9dd; border-radius:6px; background:#fff; color:#2458a6; }.itr-report__footer button:disabled { opacity:.45; cursor:not-allowed; }
    body.pos-ui-v2 #itr-report .pos-report-sidebar-actions { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); }
    body.pos-ui-v2 #itr-report .pos-report-sidebar-actions .pos-table-tools { display: contents; }
    body.pos-ui-v2 #itr-report .pos-report-sidebar-actions .pos-excel-export-btn { grid-column: 1 / -1; }
    body.pos-ui-v2 #itr-report .pos-report-sidebar-actions :is(.pos-grid-reset-btn, #itr-refresh) { min-width: 0; }
</style>

<script>
(() => {
    const ajaxUrl = <?php echo wp_json_encode(admin_url('admin-ajax.php')); ?>;
    const nonce = <?php echo wp_json_encode($nonce); ?>;
    const el = id => document.getElementById(id);
    const state = { page: 1, pages: 1, rows: [], loading: false };
    const esc = value => String(value ?? '').replace(/[&<>'"]/g, char => ({ '&':'&amp;', '<':'&lt;', '>':'&gt;', "'":'&#039;', '"':'&quot;' })[char]);
    const number = value => new Intl.NumberFormat('vi-VN', { maximumFractionDigits: 2 }).format(Number(value || 0));
    const money = value => number(value) + ' đ';
    const filters = () => ({ date_from: el('itr-from').value, date_to: el('itr-to').value, direction: el('itr-direction').value, status: el('itr-status').value });
    const stateClass = key => key === 'approved' ? 'itr-state--approved' : (key === 'pending' || key === 'half' ? 'itr-state--pending' : (key === 'rejected' ? 'itr-state--rejected' : ''));
    function render(data) {
        state.rows = Array.isArray(data.rows) ? data.rows : [];
        const totals = data.totals || {};
        const pager = data.pagination || {};
        state.page = Number(pager.page || state.page); state.pages = Number(pager.pages || 1);
        el('itr-body').innerHTML = state.rows.length ? state.rows.map((row, index) => {
            const lot = [row.lot_code, row.exp_date].filter(Boolean).join(' / ');
            const note = [row.ticket_note, row.item_note].filter(Boolean).join(' · ');
            return `<tr><td>${(Number(pager.from || 1) + index)}</td><td>${esc(row.ticket_date)}</td><td>${esc(row.code)}</td><td>${esc(row.direction_label)}</td><td>${esc(row.partner)}</td><td>${esc(row.sku)}</td><td>${esc(row.name)}</td><td>${esc(row.unit)}</td><td class="text-right">${number(row.quantity)}</td><td class="text-right">${money(row.price)}</td><td class="text-right">${money(row.amount)}</td><td>${esc(row.document_code || '—')}</td><td>${esc(lot || '—')}</td><td class="itr-note" title="${esc(note)}">${esc(note || '—')}</td><td><span class="itr-state ${stateClass(row.state)}">${esc(row.state_label)}</span></td></tr>`;
        }).join('') : '<tr><td colspan="15" class="text-center text-gray-400 py-8">Không có dữ liệu chuyển kho BTSoft trong khoảng đã chọn.</td></tr>';
        el('itr-total-lines').textContent = number(totals.lines);
        el('itr-total-quantity').textContent = number(totals.quantity);
        el('itr-total-amount').textContent = money(totals.amount);
        el('itr-result').textContent = `Hiển thị ${number(pager.from)}–${number(pager.to)} / ${number(pager.total)} phiếu`;
        el('itr-pager').innerHTML = `<button type="button" data-page="${state.page - 1}" ${state.page <= 1 ? 'disabled' : ''}>‹</button> <strong>${state.page}/${state.pages}</strong> <button type="button" data-page="${state.page + 1}" ${state.page >= state.pages ? 'disabled' : ''}>›</button>`;
        if (window.tgsPosSmartGridInit) window.tgsPosSmartGridInit(el('itr-report'));
    }
    async function load(page = 1) {
        if (state.loading) return; state.loading = true;
        el('itr-result').textContent = 'Đang tải dữ liệu BTSoft...';
        const form = new FormData(); form.append('action', 'tgs_pos_internal_transfer_report'); form.append('nonce', nonce); form.append('page', page); form.append('per_page', '50');
        Object.entries(filters()).forEach(([key, value]) => form.append(key, value));
        try { const json = await fetch(ajaxUrl, { method: 'POST', body: form, credentials: 'same-origin' }).then(response => response.json()); if (!json.success) throw new Error(json?.data?.message || 'Không tải được báo cáo.'); render(json.data || {}); }
        catch (error) { el('itr-body').innerHTML = `<tr><td colspan="15" class="text-center text-rose-600 py-8">${esc(error.message)}</td></tr>`; el('itr-result').textContent = ''; }
        finally { state.loading = false; }
    }
    if (window.TGSPosTabSync) {
        window.TGSPosTabSync.register(() => load(state.page));
    }
    el('itr-apply').addEventListener('click', () => load(1)); el('itr-refresh').addEventListener('click', () => load(state.page)); el('itr-pager').addEventListener('click', event => { const button = event.target.closest('button[data-page]'); if (button) load(Number(button.dataset.page)); });
    load(1);
})();
</script>
<?php tgs_pos_layout_footer(); ?>
