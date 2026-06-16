<?php
/**
 * POS Return History Page - Lich su hoan hang
 */
if (!defined('ABSPATH')) {
    exit;
}

$nonce = wp_create_nonce('tmd_pos_nonce');
include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-sidebar.php';
include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-layout-common.php';

tgs_pos_layout_header('POS Return History', 'return_history');
?>

<div class="pos-page-shell">
    <?php tgs_pos_render_page_topbar('Lịch sử hoàn hàng'); ?>

    <?php
    tgs_pos_render_date_filter_card([
        'start_id' => 'return-start-date',
        'end_id' => 'return-end-date',
        'apply_id' => 'return-apply-date',
        'reset_id' => 'return-reset-date',
    ]);
    ?>

    <?php
    tgs_pos_render_filter_table_card([
        'table_id' => 'return-table',
        'table_class' => 'pos-table min-w-full text-sm',
        'columns' => [
            ['label' => 'Mã hoàn', 'key' => 'code', 'placeholder' => 'Lọc mã hoàn'],
            ['label' => 'Mã đơn gốc', 'key' => 'sale_code', 'placeholder' => 'Lọc mã đơn gốc'],
            ['label' => 'Khách hàng', 'key' => 'customer', 'placeholder' => 'Lọc khách'],
            ['label' => 'SĐT', 'key' => 'phone', 'placeholder' => 'Lọc SĐT'],
            ['label' => 'Thu ngân', 'key' => 'cashier', 'placeholder' => 'Lọc thu ngân'],
            ['label' => 'SL dòng', 'key' => 'items', 'placeholder' => 'Lọc SL', 'th_class' => 'pos-table-th-right'],
            ['label' => 'Tổng hoàn', 'key' => 'total', 'placeholder' => 'Lọc tổng hoàn', 'th_class' => 'pos-table-th-right'],
            ['label' => 'Lý do', 'key' => 'reason', 'placeholder' => 'Lọc lý do'],
            ['label' => 'Ngày hoàn', 'key' => 'created', 'placeholder' => 'Lọc ngày'],
        ],
        'tbody_id' => 'return-list-body',
        'empty_row_id' => 'return-list-empty',
        'empty_colspan' => 9,
        'empty_text' => 'Chưa có phiếu hoàn hàng.',
    ]);
    ?>
</div>

<div id="return-detail-modal" class="fixed inset-0 z-50 hidden items-center justify-center p-4">
    <div class="fixed inset-0 bg-black bg-opacity-40" data-close-modal="1"></div>
    <div class="relative bg-white rounded-2xl w-full max-w-4xl max-h-[90vh] overflow-hidden flex flex-col">
        <div class="px-6 py-4 border-b flex items-center justify-between">
            <div>
                <h3 class="text-lg font-bold" id="return-detail-title">Chi tiết phiếu hoàn</h3>
                <p class="text-xs text-gray-500 mt-1" id="return-detail-subtitle"></p>
            </div>
            <button type="button" class="w-10 h-10 rounded-full inline-flex items-center justify-center text-gray-500 hover:text-gray-700 hover:bg-gray-100" data-close-modal="1" aria-label="Đóng modal">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                    <path fill-rule="evenodd" d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z" clip-rule="evenodd" />
                </svg>
            </button>
        </div>

        <div class="p-6 overflow-y-auto" id="return-detail-content">
            <div id="return-detail-loading" class="text-center text-gray-500 py-8">Đang tải...</div>
            <div id="return-detail-main" class="hidden">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-3 mb-4 text-sm">
                    <div><span class="font-semibold">Mã đơn gốc:</span> <span id="ret-d-sale"></span></div>
                    <div><span class="font-semibold">Khách hàng:</span> <span id="ret-d-customer"></span></div>
                    <div><span class="font-semibold">Thu ngân:</span> <span id="ret-d-cashier"></span></div>
                    <div><span class="font-semibold">Tổng hoàn:</span> <span id="ret-d-total"></span></div>
                    <div><span class="font-semibold">Ngày hoàn:</span> <span id="ret-d-created"></span></div>
                    <div><span class="font-semibold">SL dòng:</span> <span id="ret-d-count"></span></div>
                    <div class="md:col-span-2"><span class="font-semibold">Lý do:</span> <span id="ret-d-reason"></span></div>
                </div>

                <div class="overflow-x-auto border border-gray-100 rounded-lg">
                    <table class="min-w-full text-sm">
                        <thead>
                            <tr class="text-left text-gray-600 border-b">
                                <th class="py-2 px-3">#</th>
                                <th class="py-2 px-3">SKU</th>
                                <th class="py-2 px-3">Tên sản phẩm</th>
                                <th class="py-2 px-3">Số lượng</th>
                                <th class="py-2 px-3">Đơn giá</th>
                                <th class="py-2 px-3">Thành tiền</th>
                            </tr>
                        </thead>
                        <tbody id="return-detail-items"></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="mobile-menu-overlay" id="mobile-menu-overlay" onclick="closeMobileMenu()"></div>

<script>
    const rnNonce = '<?php echo esc_js($nonce); ?>';
    const rnAjaxUrl = '<?php echo esc_js(admin_url('admin-ajax.php')); ?>';

    let returnRows = [];
    let filteredReturnRows = [];
    let isReturnListLoading = false;
    const returnColumnFilters = {
        code: '',
        sale_code: '',
        customer: '',
        phone: '',
        cashier: '',
        items: '',
        total: '',
        reason: '',
        created: '',
    };

    function rnEsc(str) {
        return String(str || '').replace(/[&<>"']/g, function (m) {
            return {
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#39;'
            }[m];
        });
    }

    function rnFmtNum(val) {
        return Number(val || 0).toLocaleString('vi-VN');
    }

    function rnFmtDate(val) {
        const raw = String(val || '').trim();
        if (!raw) return '';
        const date = new Date(raw.replace(' ', 'T'));
        if (Number.isNaN(date.getTime())) return raw;
        const d = String(date.getDate()).padStart(2, '0');
        const m = String(date.getMonth() + 1).padStart(2, '0');
        const y = date.getFullYear();
        const h = String(date.getHours()).padStart(2, '0');
        const min = String(date.getMinutes()).padStart(2, '0');
        return d + '/' + m + '/' + y + ' ' + h + ':' + min;
    }

    function rnGetTodayIso() {
        const now = new Date();
        const y = now.getFullYear();
        const m = String(now.getMonth() + 1).padStart(2, '0');
        const d = String(now.getDate()).padStart(2, '0');
        return y + '-' + m + '-' + d;
    }

    function rnSetLoading(isLoading) {
        isReturnListLoading = !!isLoading;
        rnRenderRows();
    }

    function rnNormalizeText(value) {
        return String(value || '').toLowerCase().trim();
    }

    function rnGetColumnValue(row, key) {
        if (key === 'code') return row.code || '';
        if (key === 'sale_code') return row.sale_code || '';
        if (key === 'customer') return row.customer_name || 'Khách lẻ';
        if (key === 'phone') return row.customer_phone || '';
        if (key === 'cashier') return row.cashier_name || '';
        if (key === 'items') return String(row.item_count || 0);
        if (key === 'total') return rnFmtNum(row.total_amount || 0) + 'đ';
        if (key === 'reason') return row.reason || '';
        if (key === 'created') return rnFmtDate(row.created_at);
        return '';
    }

    function rnApplyColumnFilters() {
        filteredReturnRows = returnRows.filter(function (row) {
            return Object.keys(returnColumnFilters).every(function (key) {
                const keyword = rnNormalizeText(returnColumnFilters[key]);
                if (!keyword) return true;
                return rnNormalizeText(rnGetColumnValue(row, key)).includes(keyword);
            });
        });
    }

    function rnApplyDateFilter() {
        const startDate = document.getElementById('return-start-date').value;
        const endDate = document.getElementById('return-end-date').value;
        if (!startDate || !endDate) {
            filteredReturnRows = returnRows.slice();
            return;
        }

        const start = startDate <= endDate ? startDate : endDate;
        const end = startDate <= endDate ? endDate : startDate;

        filteredReturnRows = returnRows.filter(function (row) {
            const created = String(row.created_at || '').slice(0, 10);
            if (!created || created.length !== 10) return false;
            return created >= start && created <= end;
        });
    }

    function rnRenderRows() {
        const tbody = document.getElementById('return-list-body');
        if (!tbody) return;

        if (isReturnListLoading) {
            tbody.innerHTML = `
                <tr id="return-loading">
                    <td colspan="9" class="py-8">
                        <div class="flex items-center justify-center gap-2 text-gray-500 text-sm">
                            <div class="spinner"></div>
                            <span>Đang tải...</span>
                        </div>
                    </td>
                </tr>
            `;
            return;
        }

        let rowsForRender = filteredReturnRows.slice();
        rowsForRender = rowsForRender.filter(function (row) {
            return Object.keys(returnColumnFilters).every(function (key) {
                const keyword = rnNormalizeText(returnColumnFilters[key]);
                if (!keyword) return true;
                return rnNormalizeText(rnGetColumnValue(row, key)).includes(keyword);
            });
        });

        if (!rowsForRender.length) {
            tbody.innerHTML = '<tr id="return-list-empty"><td colspan="9" class="text-center text-gray-400 py-8">Chưa có phiếu hoàn hàng.</td></tr>';
            return;
        }

        tbody.innerHTML = rowsForRender.map(function (row) {
            return '<tr class="border-b hover:bg-gray-50 cursor-pointer" data-rid="' + row.id + '">'
                + '<td class="py-1 px-1">' + rnEsc(row.code) + '</td>'
                + '<td class="py-1 px-1">' + rnEsc(row.sale_code || '-') + '</td>'
                + '<td class="py-1 px-1">' + rnEsc(row.customer_name || 'Khách lẻ') + '</td>'
                + '<td class="py-1 px-1">' + rnEsc(row.customer_phone || '-') + '</td>'
                + '<td class="py-1 px-1">' + rnEsc(row.cashier_name || '-') + '</td>'
                + '<td class="py-1 px-1 text-right">' + rnFmtNum(row.item_count) + '</td>'
                + '<td class="py-1 px-1 text-right">' + rnFmtNum(row.total_amount) + 'đ</td>'
                + '<td class="py-1 px-1 max-w-[220px] truncate" title="' + rnEsc(row.reason || '-') + '">' + rnEsc(row.reason || '-') + '</td>'
                + '<td class="py-1 px-1">' + rnFmtDate(row.created_at) + '</td>'
                + '</tr>';
        }).join('');
    }

    async function loadReturnList() {
        rnSetLoading(true);
        try {
            const fd = new FormData();
            fd.append('action', 'tgs_pos_list_return_orders');
            fd.append('nonce', rnNonce);

            const res = await fetch(rnAjaxUrl, {
                method: 'POST',
                body: fd,
                credentials: 'same-origin'
            });
            const json = await res.json();
            returnRows = (json.success && Array.isArray(json.data?.items)) ? json.data.items : [];
            rnApplyDateFilter();
        } catch (error) {
            returnRows = [];
            filteredReturnRows = [];
        } finally {
            rnSetLoading(false);
        }
    }

    function openReturnDetail(returnId) {
        const modal = document.getElementById('return-detail-modal');
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        document.getElementById('return-detail-loading').classList.remove('hidden');
        document.getElementById('return-detail-main').classList.add('hidden');

        const fd = new FormData();
        fd.append('action', 'tgs_pos_get_return_detail');
        fd.append('nonce', rnNonce);
        fd.append('return_id', String(returnId));

        fetch(rnAjaxUrl, {
            method: 'POST',
            body: fd,
            credentials: 'same-origin'
        })
            .then(function (r) {
                return r.json();
            })
            .then(function (json) {
                if (!json.success) {
                    document.getElementById('return-detail-loading').textContent = json?.data?.message || 'Không tải được chi tiết.';
                    return;
                }

                const h = json.data?.header || {};
                const items = Array.isArray(json.data?.items) ? json.data.items : [];
                document.getElementById('return-detail-title').textContent = 'Chi tiết phiếu ' + (h.code || '');
                document.getElementById('return-detail-subtitle').textContent = 'ID: ' + (h.id || '');
                document.getElementById('ret-d-sale').textContent = h.sale_code || '-';
                document.getElementById('ret-d-customer').textContent = (h.customer_name || 'Khách lẻ') + (h.customer_phone ? ' - ' + h.customer_phone : '');
                document.getElementById('ret-d-cashier').textContent = h.cashier_name || '-';
                document.getElementById('ret-d-total').innerHTML = '<span class="font-bold text-rose-600">' + rnFmtNum(h.total_amount) + 'đ</span>';
                document.getElementById('ret-d-created').textContent = rnFmtDate(h.created_at);
                document.getElementById('ret-d-count').textContent = rnFmtNum(h.item_count || items.length);
                document.getElementById('ret-d-reason').textContent = h.reason || '-';

                const tbody = document.getElementById('return-detail-items');
                tbody.innerHTML = items.map(function (it, idx) {
                    return '<tr class="border-b last:border-b-0">'
                        + '<td class="py-2 px-3 text-gray-500">' + (idx + 1) + '</td>'
                        + '<td class="py-2 px-3">' + rnEsc(it.product_sku || '') + '</td>'
                        + '<td class="py-2 px-3">' + rnEsc(it.product_name || '') + '</td>'
                        + '<td class="py-2 px-3 text-right">' + rnFmtNum(it.quantity) + '</td>'
                        + '<td class="py-2 px-3 text-right">' + rnFmtNum(it.price) + 'đ</td>'
                        + '<td class="py-2 px-3 text-right">' + rnFmtNum(it.quantity * it.price) + 'đ</td>'
                        + '</tr>';
                }).join('') || '<tr><td colspan="6" class="py-4 text-center text-gray-400">Không có dòng sản phẩm.</td></tr>';

                document.getElementById('return-detail-loading').classList.add('hidden');
                document.getElementById('return-detail-main').classList.remove('hidden');
            });
    }

    function closeReturnDetail() {
        const modal = document.getElementById('return-detail-modal');
        modal.classList.add('hidden');
        modal.classList.remove('flex');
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

    function bindReturnFilters() {
        document.querySelectorAll('input[data-col-filter]').forEach(function (input) {
            input.addEventListener('input', function (event) {
                const key = event.target.getAttribute('data-col-filter');
                if (!key || !(key in returnColumnFilters)) return;
                returnColumnFilters[key] = event.target.value || '';
                rnRenderRows();
            });
        });

        document.getElementById('return-apply-date').addEventListener('click', function () {
            rnApplyDateFilter();
            rnRenderRows();
        });

        document.getElementById('return-reset-date').addEventListener('click', function () {
            const today = rnGetTodayIso();
            document.getElementById('return-start-date').value = today;
            document.getElementById('return-end-date').value = today;
            rnApplyDateFilter();
            rnRenderRows();
        });
    }

    document.addEventListener('click', function (e) {
        const row = e.target.closest('tr[data-rid]');
        if (row) {
            e.preventDefault();
            const rid = parseInt(row.getAttribute('data-rid') || '0', 10);
            if (rid > 0) openReturnDetail(rid);
            return;
        }

        if (e.target.closest('[data-close-modal="1"]')) {
            closeReturnDetail();
        }
    });

    (function () {
        var el = document.getElementById('return-start-date');
        if (el) el.value = rnGetTodayIso();
        el = document.getElementById('return-end-date');
        if (el) el.value = rnGetTodayIso();
    })();

    document.addEventListener('DOMContentLoaded', function () {
        bindReturnFilters();
        loadReturnList();
    });
</script>

<?php tgs_pos_layout_footer(); ?>
