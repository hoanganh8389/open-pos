<?php
/**
 * POS Customers Page - quản lý khách hàng nhanh (dùng TGS tables)
 */
if (!defined('ABSPATH'))
    exit;
$nonce = wp_create_nonce('tmd_pos_nonce');
include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-sidebar.php';
include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-layout-common.php';

tgs_pos_layout_header('POS Customers', 'customers');
?>

<div class="flex-1 overflow-y-auto p-6">
    <div class="flex items-center justify-between mb-4">
        <h1 class="text-xl font-bold pos-accent">Quản lý khách hàng</h1>
        <a href="<?php echo esc_url(home_url('pos')); ?>" class="text-sm text-gray-500 hover:text-gray-700">← Quay về
            POS</a>
    </div>

    <div class="bg-white rounded-xl shadow p-4 mb-4 flex flex-col gap-3">
        <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
            <input id="cus-search" type="text" placeholder="Tìm theo tên hoặc SĐT"
                class="border rounded-lg px-3 py-2 text-base">
            <button id="cus-search-btn"
                class="pos-accent-bg text-white rounded-lg px-4 py-2 text-sm text-base">Tìm</button>
            <button id="cus-new-btn" class="border rounded-lg px-4 py-2 text-gray-700 text-base">Thêm khách</button>
        </div>
        <div id="cus-form" class="hidden border-t pt-3 grid grid-cols-1 md:grid-cols-2 gap-3">
            <input id="cus-name" class="border rounded-lg px-3 py-2" placeholder="Tên khách">
            <input id="cus-phone" class="border rounded-lg px-3 py-2" placeholder="Điện thoại *">
            <input id="cus-email" class="border rounded-lg px-3 py-2" placeholder="Email">
            <input id="cus-address" class="border rounded-lg px-3 py-2" placeholder="Địa chỉ">
            <input id="cus-note" class="border rounded-lg px-3 py-2 md:col-span-2" placeholder="Ghi chú">
            <div class="md:col-span-2 flex gap-2">
                <button id="cus-save-btn" class="pos-accent-bg text-white rounded-lg px-4 py-2 text-sm">Lưu</button>
                <button id="cus-cancel-btn" class="border rounded-lg px-4 py-2 text-gray-700 text-sm">Hủy</button>
            </div>
        </div>
    </div>

    <div class="bg-white rounded-xl shadow overflow-hidden">
        <table class="min-w-full text-sm">
            <thead class="bg-gray-100">
                <tr>
                    <th class="px-3 py-2 text-left">Tên</th>
                    <th class="px-3 py-2 text-left">SĐT</th>
                    <th class="px-3 py-2 text-left">Email</th>
                    <th class="px-3 py-2 text-left">Địa chỉ</th>
                </tr>
            </thead>
            <tbody id="cus-table"></tbody>
        </table>
        <div id="cus-empty" class="text-center text-gray-400 py-4 hidden">Không có dữ liệu</div>
    </div>
</div>
</div>

<script>
    const nonce = '<?php echo esc_js($nonce); ?>';
    const ajaxUrl = '<?php echo admin_url('admin-ajax.php'); ?>';
    let results = [];

    function renderTable() {
        const tbody = document.getElementById('cus-table');
        const empty = document.getElementById('cus-empty');
        tbody.innerHTML = '';
        if (!results.length) { empty.classList.remove('hidden'); return; }
        empty.classList.add('hidden');
        results.forEach(r => {
            const tr = document.createElement('tr');
            tr.className = 'border-b hover:bg-gray-50';
            tr.innerHTML = `<td class="px-3 py-2 font-medium">${r.name || ''}</td>
                                <td class="px-3 py-2">${r.phone || ''}</td>
                                <td class="px-3 py-2">${r.email || ''}</td>
                                <td class="px-3 py-2">${r.address || ''}</td>`;
            tbody.appendChild(tr);
        });
    }

    function loadAllCustomers() {
        const fd = new FormData();
        fd.append('action', 'tgs_pos_search_customer');
        fd.append('query', ''); // Empty query to get all
        fd.append('nonce', nonce);
        fd.append('get_all', '1'); // Flag to get all customers
        fetch(ajaxUrl, { method: 'POST', body: fd }).then(r => r.json()).then(data => {
            results = (data.success && Array.isArray(data.data)) ? data.data : [];
            renderTable();
        }).catch(() => { results = []; renderTable(); });
    }

    function searchCustomers() {
        const q = document.getElementById('cus-search').value.trim();
        if (q.length < 2) {
            // Nếu không có query, load lại tất cả
            loadAllCustomers();
            return;
        }
        const fd = new FormData();
        fd.append('action', 'tgs_pos_search_customer');
        fd.append('query', q);
        fd.append('nonce', nonce);
        fetch(ajaxUrl, { method: 'POST', body: fd }).then(r => r.json()).then(data => {
            results = (data.success && Array.isArray(data.data)) ? data.data : [];
            renderTable();
        }).catch(() => { results = []; renderTable(); });
    }

    function saveCustomer() {
        const phone = document.getElementById('cus-phone').value.trim();
        if (!phone) { alert('Vui lòng nhập SĐT'); return; }
        const fd = new FormData();
        fd.append('action', 'tgs_pos_save_customer');
        fd.append('nonce', nonce);
        fd.append('name', document.getElementById('cus-name').value);
        fd.append('phone', phone);
        fd.append('address', document.getElementById('cus-address').value);
        fd.append('email', document.getElementById('cus-email').value);
        fd.append('note', document.getElementById('cus-note').value);
        fetch(ajaxUrl, { method: 'POST', body: fd }).then(r => r.json()).then(data => {
            if (data.success) { alert('Đã lưu'); loadAllCustomers(); toggleForm(false); }
            else { alert(data.data?.message || 'Lỗi'); }
        }).catch(() => alert('Lỗi kết nối'));
    }

    function toggleForm(show) {
        document.getElementById('cus-form').classList.toggle('hidden', !show);
    }

    // Load tất cả khách hàng khi trang mở
    document.addEventListener('DOMContentLoaded', loadAllCustomers);

    document.getElementById('cus-search-btn').onclick = searchCustomers;
    document.getElementById('cus-search').onkeydown = (e) => { if (e.key === 'Enter') searchCustomers(); };
    document.getElementById('cus-new-btn').onclick = () => { toggleForm(true); };
    document.getElementById('cus-cancel-btn').onclick = () => { toggleForm(false); };
    document.getElementById('cus-save-btn').onclick = saveCustomer;
</script>
<?php tgs_pos_layout_footer(); ?>