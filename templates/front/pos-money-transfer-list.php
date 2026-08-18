<?php
if (!defined('ABSPATH')) {
    exit;
}

$nonce = wp_create_nonce('tmd_pos_nonce');
include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-layout-common.php';

tgs_pos_layout_header('POS Money Transfer List', 'money_transfer');
?>

<div class="flex-1 overflow-y-auto p-4">
    <div class="mb-3 flex items-center justify-between">
        <div class="flex items-center gap-3">
            <h1 class="mb-0 text-xl font-bold pos-accent">Danh sách Chuyển quỹ</h1>
        </div>
        <a href="<?php echo esc_url(home_url('pos-money-transfer-create')); ?>"
            class="rounded-lg px-4 py-2 text-sm font-medium text-white">+ Tạo phiếu mới</a>
    </div>

    <div class="rounded-2xl border border-slate-300 bg-white p-3 shadow-sm shadow-slate-200/70">
        <div class="overflow-x-auto">
            <table id="mt-list-table" class="min-w-full text-sm" data-smart-grid-server="true" data-excel-server="true">
                <thead>
                    <tr class="border-b border-slate-200 text-left text-gray-700">
                        <th class="py-2 pr-2" data-filter-key="code">Mã phiếu</th>
                        <th class="py-2 pr-2" data-filter-key="from">Nơi đi</th>
                        <th class="py-2 pr-2" data-filter-key="to">Nơi đến</th>
                        <th class="py-2 pr-2 text-right" data-filter-key="amount">Số tiền</th>
                        <th class="py-2 pr-2" data-filter-key="status">Trạng thái</th>
                        <th class="py-2 pr-2" data-filter-key="date">Ngày chuyển</th>
                    </tr>
                </thead>
                <tbody id="mt-list-body">
                    <tr id="mt-list-empty">
                        <td colspan="6" class="py-6 text-center text-gray-400">Chưa có phiếu chuyển quỹ.</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <div id="mt-pagination"></div>
    </div>
</div>

<script>
const mtListNonce = '<?php echo esc_js($nonce); ?>';
const mtListAjaxUrl = '<?php echo esc_js(admin_url('admin-ajax.php')); ?>';

function mtListFmtMoney(value) {
    return Number(value || 0).toLocaleString('vi-VN') + 'đ';
}

let mtPagination = { page: 1, total: 0, total_pages: 1 };
let mtColumnFilters = {};

async function mtLoadList(page = 1) {
    const fd = new FormData();
    fd.append('action', 'tgs_pos_money_transfer_list');
    fd.append('nonce', mtListNonce);
    fd.append('page', String(page));
    fd.append('per_page', '50');
    fd.append('column_filters', JSON.stringify(mtColumnFilters));

    const response = await fetch(mtListAjaxUrl, {
        method: 'POST',
        body: fd,
        credentials: 'same-origin'
    });
    const json = await response.json();
    mtPagination = json.success
        ? { ...mtPagination, ...(json.data?.pagination || {}), page: Number(page) }
        : { page: 1, total: 0, total_pages: 1 };
    window.TGSPosPagination?.render('mt-pagination', mtPagination, mtLoadList);
    const tbody = document.getElementById('mt-list-body');

    if (!json.success || !Array.isArray(json.data?.rows) || !json.data.rows.length) {
        tbody.innerHTML =
            '<tr id="mt-list-empty"><td colspan="6" class="py-6 text-center text-gray-400">Chưa có phiếu chuyển quỹ.</td></tr>';
        return;
    }

    tbody.innerHTML = json.data.rows.map(function(row) {
        const actionText = row.is_editable
            ? '<div class="text-xs text-gray-500">Sửa phiếu</div>'
            : '';
        return `
            <tr class="cursor-pointer border-b border-slate-200 hover:bg-gray-50" data-href="${row.detail_url}">
                <td class="py-2 pr-2">
                    <div class="font-medium text-gray-900">${row.voucher_code || ''}</div>
                    ${actionText}
                </td>
                <td class="py-2 pr-2">${row.from_label || ''}</td>
                <td class="py-2 pr-2">${row.to_label || ''}</td>
                <td class="py-2 pr-2 text-right font-semibold">${mtListFmtMoney(row.amount || 0)}</td>
                <td class="py-2 pr-2"><span class="rounded-full px-2 py-0.5 text-xs ${row.status_class || 'bg-slate-100 text-slate-700'}">${row.status_label || ''}</span></td>
                <td class="py-2 pr-2">${row.voucher_date || ''}</td>
            </tr>
        `;
    }).join('');
}

document.getElementById('mt-list-table')?.addEventListener('pos:smart-grid-filter', function(event) {
    mtColumnFilters = event.detail?.filters || {};
    mtLoadList(1);
});
document.getElementById('mt-list-table')?.addEventListener('pos:excel-export-all', function(event) {
    event.detail.handled = true;
    (async () => {
        const rows = await window.TGSPosPagination.collectAll(async (page) => {
            const fd = new FormData();
            fd.append('action', 'tgs_pos_money_transfer_list');
            fd.append('nonce', mtListNonce);
            fd.append('page', String(page));
            fd.append('per_page', '50');
            fd.append('column_filters', JSON.stringify(mtColumnFilters));
            const response = await fetch(mtListAjaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' });
            const json = await response.json();
            if (!json?.success) throw new Error(json?.data?.message || 'Không lấy được danh sách chuyển quỹ.');
            return { rows: json.data?.rows || [], pagination: json.data?.pagination || {} };
        }, event.detail.onProgress);
        event.detail.resolve(rows.map((row, index) => [
            index + 1,
            row.voucher_code || '',
            row.from_label || '',
            row.to_label || '',
            mtListFmtMoney(row.amount || 0),
            row.status_label || '',
            row.voucher_date || '',
        ]));
    })().catch(event.detail.reject);
});

document.addEventListener('click', function(event) {
    const row = event.target.closest('tr[data-href]');
    if (!row) return;
    window.location.href = row.getAttribute('data-href');
});

document.addEventListener('DOMContentLoaded', function() {
    mtLoadList().catch(function() {});
});
</script>

<?php tgs_pos_layout_footer(); ?>
