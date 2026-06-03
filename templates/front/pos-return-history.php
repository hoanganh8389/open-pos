<?php
/**
 * POS Return History Page - Lịch sử hoàn hàng
 */
if (!defined('ABSPATH')) {
    exit;
}

$nonce = wp_create_nonce('tmd_pos_nonce');
include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-sidebar.php';
include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-layout-common.php';

tgs_pos_layout_header('POS Return History', 'return_history');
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
            <h1 class="text-xl font-bold pos-accent mb-0">Lịch sử hoàn hàng</h1>
        </div>
    </div>

    <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4">
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead>
                    <tr class="text-left text-gray-600 border-b">
                        <th class="py-2 pr-2">Mã hoàn</th>
                        <th class="py-2 pr-2">Mã đơn gốc</th>
                        <th class="py-2 pr-2">Khách hàng</th>
                        <th class="py-2 pr-2">Thu ngân</th>
                        <th class="py-2 pr-2">SL dòng</th>
                        <th class="py-2 pr-2">Tổng hoàn</th>
                        <th class="py-2 pr-2">Lý do</th>
                        <th class="py-2 pr-2">Ngày hoàn</th>
                    </tr>
                </thead>
                <tbody id="return-list-body">
                    <tr id="return-list-empty">
                        <td colspan="8" class="text-center text-gray-400 py-8">Chưa có phiếu hoàn hàng.</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Detail Modal -->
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
                            <tr class="text-left text-gray-600 border-b bg-gray-50">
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

<style>
    .mobile-menu-overlay {
        display: none;
        position: fixed;
        inset: 0;
        background: rgba(0, 0, 0, 0.5);
        z-index: 40;
    }
    .mobile-menu-overlay.active { display: block; }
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
        .sidebar-panel.open { transform: translateX(0); }
        #mobile-menu-toggle { display: flex !important; }
    }
    @media (min-width: 1025px) { #mobile-menu-toggle { display: none !important; } }
</style>

<script>
    const rnNonce = '<?php echo esc_js($nonce); ?>';
    const rnAjaxUrl = '<?php echo esc_js(admin_url('admin-ajax.php')); ?>';

    function rnEsc(str) {
        return String(str || '').replace(/[&<>\"']/g, m => ({ '&': '&', '<': '<', '>': '>', '"': '"', "'": '&#39;' }[m]));
    }

    function rnFmtNum(val) { return Number(val || 0).toLocaleString('vi-VN'); }

    function rnFmtDate(val) {
        var raw = String(val || '').trim();
        if (!raw) return '';
        var m = raw.match(/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2}):(\d{2}))?/);
        if (!m) return raw;
        return m[3] + '/' + m[2] + '/' + m[1] + ' (' + (m[4]||'00') + ':' + (m[5]||'00') + ':' + (m[6]||'00') + ')';
    }

    async function loadReturnList() {
        var fd = new FormData();
        fd.append('action', 'tgs_pos_list_return_orders');
        fd.append('nonce', rnNonce);
        var res = await fetch(rnAjaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' });
        var json = await res.json();
        var tbody = document.getElementById('return-list-body');
        if (!json.success || !Array.isArray(json.data?.items) || !json.data.items.length) {
            tbody.innerHTML = '<tr id="return-list-empty"><td colspan="8" class="text-center text-gray-400 py-8">Chưa có phiếu hoàn hàng.</td></tr>';
            return;
        }
        tbody.innerHTML = json.data.items.map(function(row) {
            return '<tr class="border-b hover:bg-gray-50 cursor-pointer" data-rid="' + row.id + '">'
                + '<td class="py-2 pr-2 font-medium">' + rnEsc(row.code) + '</td>'
                + '<td class="py-2 pr-2">' + rnEsc(row.sale_code || '-') + '</td>'
                + '<td class="py-2 pr-2">' + rnEsc(row.customer_name) + '</td>'
                + '<td class="py-2 pr-2">' + rnEsc(row.cashier_name) + '</td>'
                + '<td class="py-2 pr-2">' + rnFmtNum(row.item_count) + '</td>'
                + '<td class="py-2 pr-2 font-medium text-rose-600">' + rnFmtNum(row.total_amount) + 'đ</td>'
                + '<td class="py-2 pr-2 max-w-[120px] truncate" title="' + rnEsc(row.reason || '') + '">' + rnEsc(row.reason || '-') + '</td>'
                + '<td class="py-2 pr-2">' + rnFmtDate(row.created_at) + '</td>'
                + '</tr>';
        }).join('');
    }

    function openReturnDetail(returnId) {
        var modal = document.getElementById('return-detail-modal');
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        document.getElementById('return-detail-loading').classList.remove('hidden');
        document.getElementById('return-detail-main').classList.add('hidden');
        var fd = new FormData();
        fd.append('action', 'tgs_pos_get_return_detail');
        fd.append('nonce', rnNonce);
        fd.append('return_id', String(returnId));
        fetch(rnAjaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' })
            .then(function(r) { return r.json(); })
            .then(function(json) {
                if (!json.success) {
                    document.getElementById('return-detail-loading').textContent = json?.data?.message || 'Không tải được chi tiết.';
                    return;
                }
                var h = json.data?.header || {};
                var items = Array.isArray(json.data?.items) ? json.data.items : [];
                document.getElementById('return-detail-title').textContent = 'Chi tiết phiếu ' + (h.code || '');
                document.getElementById('return-detail-subtitle').textContent = 'ID: ' + (h.id || '');
                document.getElementById('ret-d-sale').textContent = h.sale_code || '-';
                document.getElementById('ret-d-customer').textContent = (h.customer_name || 'Khách lẻ') + (h.customer_phone ? ' - ' + h.customer_phone : '');
                document.getElementById('ret-d-cashier').textContent = h.cashier_name || '-';
                document.getElementById('ret-d-total').innerHTML = '<span class="font-bold text-rose-600">' + rnFmtNum(h.total_amount) + 'đ</span>';
                document.getElementById('ret-d-created').textContent = rnFmtDate(h.created_at);
                document.getElementById('ret-d-count').textContent = rnFmtNum(h.item_count || items.length);
                document.getElementById('ret-d-reason').textContent = h.reason || '-';
                var tbody = document.getElementById('return-detail-items');
                tbody.innerHTML = items.map(function(it, idx) {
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
        var modal = document.getElementById('return-detail-modal');
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    }

    function toggleMobileMenu() {
        var sidebar = document.querySelector('.sidebar-panel');
        var overlay = document.getElementById('mobile-menu-overlay');
        if (!sidebar || !overlay) return;
        sidebar.classList.toggle('open');
        overlay.classList.toggle('active');
    }

    function closeMobileMenu() {
        var sidebar = document.querySelector('.sidebar-panel');
        var overlay = document.getElementById('mobile-menu-overlay');
        if (!sidebar || !overlay) return;
        sidebar.classList.remove('open');
        overlay.classList.remove('active');
    }

    document.addEventListener('click', function(e) {
        var row = e.target.closest('tr[data-rid]');
        if (row) {
            e.preventDefault();
            var rid = parseInt(row.getAttribute('data-rid') || '0', 10);
            if (rid > 0) openReturnDetail(rid);
            return;
        }
        if (e.target.closest('[data-close-modal="1"]')) {
            closeReturnDetail();
        }
    });

    document.addEventListener('DOMContentLoaded', function() { loadReturnList(); });
</script>

<?php tgs_pos_layout_footer(); ?>