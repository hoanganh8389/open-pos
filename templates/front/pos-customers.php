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
        <div class="flex items-center gap-3">
            <!-- Mobile Menu Toggle Button -->
            <button id="mobile-menu-toggle"
                class="w-10 h-10 bg-cyan-600 text-white rounded-lg flex items-center justify-center lg:hidden"
                style="background-color: var(--pos-accent);" onclick="toggleMobileMenu()">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24"
                    stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                </svg>
            </button>
            <h1 class="text-xl font-bold pos-accent mb-0">Quản lý khách hàng</h1>
        </div>
        <a href="<?php echo esc_url(home_url('pos')); ?>" class="text-sm text-gray-500 hover:text-gray-700">← Quay về
            POS</a>
    </div>

    <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4 mb-4">
        <button id="cus-new-btn"
            class="w-full border border-gray-300 rounded-lg px-4 py-2 text-gray-700 text-sm hover:bg-gray-50">
            + Thêm khách hàng mới
        </button>

        <!-- Add Customer Form -->
        <div id="cus-form" class="hidden border-t mt-3 pt-3 grid grid-cols-1 md:grid-cols-2 gap-3">
            <input id="cus-name" class="border border-gray-200 rounded-lg px-3 py-2 text-sm" placeholder="Tên khách">
            <input id="cus-phone" class="border border-gray-200 rounded-lg px-3 py-2 text-sm"
                placeholder="Điện thoại *">
            <input id="cus-email" class="border border-gray-200 rounded-lg px-3 py-2 text-sm" placeholder="Email">
            <input id="cus-address" class="border border-gray-200 rounded-lg px-3 py-2 text-sm" placeholder="Địa chỉ">
            <input id="cus-note" class="border border-gray-200 rounded-lg px-3 py-2 md:col-span-2 text-sm"
                placeholder="Ghi chú">
            <div class="md:col-span-2 flex flex-col gap-1">
                <label for="cus-baby-birthdate" class="text-xs text-gray-600">
                    Ngày sinh của bé <span class="text-gray-400">(không bắt buộc)</span>
                </label>
                <div class="relative">
                    <input id="cus-baby-birthdate" type="text" inputmode="numeric" maxlength="10"
                        placeholder="dd/mm/yyyy"
                        oninput="this.value=(function(v){var d=String(v||'').replace(/\D/g,'').slice(0,8);if(d.length>4)return d.slice(0,2)+'/'+d.slice(2,4)+'/'+d.slice(4);if(d.length>2)return d.slice(0,2)+'/'+d.slice(2);return d;})(this.value)"
                        class="w-full border border-gray-200 rounded-lg px-3 py-2 pr-10 text-sm">
                    <button type="button" onclick="openBabyPicker()"
                        class="absolute right-1 top-1/2 -translate-y-1/2 p-1.5 rounded-md text-gray-400 hover:text-cyan-600 hover:bg-cyan-50"
                        title="Chọn ngày từ lịch">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24"
                            stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                        </svg>
                    </button>
                    <input id="cus-baby-birthdate-picker" type="date" tabindex="-1"
                        onchange="onBabyPickerChange(this.value)"
                        class="absolute opacity-0 pointer-events-none w-0 h-0">
                </div>
                <span class="text-[11px] text-gray-500">Dùng để gợi ý sản phẩm hợp lứa tuổi qua Zalo OA.</span>
            </div>
            <div class="md:col-span-2 flex gap-2">
                <button id="cus-save-btn"
                    class="pos-accent-bg text-white rounded-lg px-4 py-2 text-sm w-full hover:opacity-90">Lưu</button>
                <button id="cus-cancel-btn"
                    class="border border-gray-300 rounded-lg px-4 py-2 text-gray-700 text-sm w-full hover:bg-gray-50">Hủy</button>
            </div>
        </div>

    </div>

    <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4">
        <div class="overflow-x-auto pos-table-scroll-frame">
            <table class="min-w-full text-sm" id="customers-table">
                <thead>
                    <tr class="text-left text-gray-600 border-b">
                        <th class="py-2 px-2">Khách hàng</th>
                        <th class="py-2 px-2">SĐT</th>
                        <th class="py-2 px-2 text-right">Điểm</th>
                        <th class="py-2 px-2 text-right">Số đơn</th>
                        <th class="py-2 px-2">Email</th>
                        <th class="py-2 px-2">Địa chỉ</th>
                    </tr>
                    <tr class="border-b">
                        <th class="py-2 px-2"><input type="text" data-col-filter="name" class="column-filter" placeholder="Lọc tên"></th>
                        <th class="py-2 px-2"><input type="text" data-col-filter="phone" class="column-filter" placeholder="Lọc SĐT"></th>
                        <th class="py-2 px-2"><input type="text" data-col-filter="points" class="column-filter" placeholder="Lọc điểm"></th>
                        <th class="py-2 px-2"><input type="text" data-col-filter="orders" class="column-filter" placeholder="Lọc số đơn"></th>
                        <th class="py-2 px-2"><input type="text" data-col-filter="email" class="column-filter" placeholder="Lọc email"></th>
                        <th class="py-2 px-2"><input type="text" data-col-filter="address" class="column-filter" placeholder="Lọc địa chỉ"></th>
                    </tr>
                </thead>
                <tbody id="customer-table-body">
                    <tr id="cus-empty-row">
                        <td colspan="6" class="text-center text-gray-400 py-8">Chưa có khách hàng nào.</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Customer Orders History Modal -->
<div id="customer-orders-modal" class="fixed inset-0 z-50 flex items-center justify-center p-4 hidden">
    <div class="fixed inset-0 bg-black bg-opacity-50" onclick="closeCustomerOrders()"></div>
    <div class="relative bg-white rounded-2xl w-full max-w-4xl max-h-[85vh] overflow-hidden flex flex-col">
        <div class="p-6 border-b">
            <h3 class="text-lg font-bold" id="customer-orders-title">Lịch sử đơn hàng</h3>
            <p class="text-sm text-gray-500 mt-1" id="customer-orders-subtitle"></p>
        </div>

        <div id="customer-orders-content" class="p-6 overflow-y-auto flex-1" style="max-height: 70vh;">
            <div id="customer-orders-summary" class="hidden grid grid-cols-1 md:grid-cols-3 gap-3 mb-4">
                <div class="rounded-lg border border-gray-200 bg-gray-50 px-4 py-3">
                    <div class="text-xs text-gray-500">Số đơn</div>
                    <div id="customer-summary-order-count" class="text-lg font-bold text-gray-800">0</div>
                </div>
                <div class="rounded-lg border border-gray-200 bg-gray-50 px-4 py-3">
                    <div class="text-xs text-gray-500">Tổng chi</div>
                    <div id="customer-summary-total-spent" class="text-lg font-bold text-cyan-600">0đ</div>
                </div>
                <div class="rounded-lg border border-gray-200 bg-gray-50 px-4 py-3">
                    <div class="text-xs text-gray-500">Điểm hiện có</div>
                    <div id="customer-summary-loyalty-points" class="text-lg font-bold text-amber-600">0</div>
                </div>
            </div>

            <!-- Loading -->
            <div id="customer-orders-loading" class="text-center text-gray-500 py-8">
                <div class="spinner mx-auto mb-2"></div>
                <span>Đang tải lịch sử...</span>
            </div>

            <!-- Orders List -->
            <div id="customer-orders-list" class="hidden overflow-x-auto border border-gray-100 rounded-lg">
                <table class="min-w-full text-sm" id="customer-orders-table">
                    <thead>
                        <tr class="text-left text-gray-600 border-b bg-gray-50">
                            <th class="py-2 px-3">Mã đơn</th>
                            <th class="py-2 px-3">Ngày tạo</th>
                            <th class="py-2 px-3">Trạng thái in</th>
                            <th class="py-2 px-3 text-right">Tổng tiền</th>
                        </tr>
                    </thead>
                    <tbody id="customer-orders-table-body"></tbody>
                </table>
            </div>

            <!-- Empty State -->
            <div id="customer-orders-empty" class="hidden text-center py-8 text-gray-400">
                Chưa có đơn hàng nào
            </div>
        </div>

        <div class="p-4 bg-gray-50 border-t">
            <button onclick="closeCustomerOrders()"
                class="w-full py-3 border border-gray-300 rounded-xl text-sm font-medium text-gray-700 hover:bg-gray-100">
                Đóng
            </button>
        </div>
    </div>
</div>

<style>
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

    #customers-table th,
    #customers-table td {
        font-size: 13px;
        font-weight: 500;
        color: #4b5563;
    }

    #customer-orders-table th,
    #customer-orders-table td {
        font-size: 13px;
        font-weight: 500;
        color: #4b5563;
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
        top: 38px;
        z-index: 29;
        background: #fff;
    }

    /* Mobile Menu Overlay */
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

    /* Mobile sidebar styles */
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

<!-- Mobile Menu Overlay -->
<div class="mobile-menu-overlay" id="mobile-menu-overlay" onclick="closeMobileMenu()"></div>
</div>

<script>
    const nonce = '<?php echo esc_js($nonce); ?>';
    const ajaxUrl = '<?php echo admin_url('admin-ajax.php'); ?>';
    let customers = [];
    let filteredCustomers = [];
    let currentCustomer = null;
    let isCustomersLoading = false;
    const columnFilters = {
        name: '',
        phone: '',
        email: '',
        address: '',
        points: '',
        orders: '',
    };

    function formatNumber(num) {
        return Number(num || 0).toLocaleString('vi-VN');
    }

    function normalizeText(value) {
        return String(value || '').toLowerCase().trim();
    }

    function getColumnValue(customer, key) {
        if (key === 'name') return customer.name || 'Khách hàng';
        if (key === 'phone') return customer.phone || '';
        if (key === 'email') return customer.email || '';
        if (key === 'address') return customer.address || '';
        if (key === 'points') return String(parseInt(customer.loyalty_points || 0, 10));
        if (key === 'orders') return String(parseInt(customer.order_count || 0, 10));
        return '';
    }

    function applyColumnFilters() {
        filteredCustomers = customers.filter((customer) => {
            return Object.entries(columnFilters).every(([key, value]) => {
                const needle = normalizeText(value);
                if (!needle) return true;
                return normalizeText(getColumnValue(customer, key)).includes(needle);
            });
        });
    }

    function setCustomersLoading(isLoading) {
        isCustomersLoading = !!isLoading;
        renderCustomers();
    }

    function renderCustomers() {
        const tbody = document.getElementById('customer-table-body');
        if (!tbody) return;

        if (isCustomersLoading) {
            tbody.innerHTML = `
                <tr id="cus-loading-row">
                    <td colspan="6" class="py-8">
                        <div class="flex items-center justify-center gap-2 text-gray-500 text-sm">
                            <div class="spinner"></div>
                            <span>Đang tải...</span>
                        </div>
                    </td>
                </tr>
            `;
            return;
        }

        if (!filteredCustomers.length) {
            tbody.innerHTML = '<tr id="cus-empty-row"><td colspan="6" class="text-center text-gray-400 py-8">Chưa có khách hàng nào.</td></tr>';
            return;
        }

        tbody.innerHTML = filteredCustomers.map((c, idx) => {
            const points = parseInt(c.loyalty_points || 0, 10);
            const orderCount = parseInt(c.order_count || 0, 10);
            return `
                <tr class="border-b hover:bg-gray-50 cursor-pointer" data-customer-idx="${idx}">
                    <td class="py-2 px-2">${c.name || 'Khách hàng'}</td>
                    <td class="py-2 px-2">${c.phone || '-'}</td>
                    <td class="py-2 px-2 text-right">${formatNumber(points)}</td>
                    <td class="py-2 px-2 text-right">${formatNumber(orderCount)}</td>
                    <td class="py-2 px-2">${c.email || '-'}</td>
                    <td class="py-2 px-2">${c.address || '-'}</td>
                </tr>
            `;
        }).join('');
    }

    function loadAllCustomers() {
        setCustomersLoading(true);
        const fd = new FormData();
        fd.append('action', 'tgs_pos_search_customer');
        fd.append('query', '');
        fd.append('nonce', nonce);
        fd.append('get_all', '1');
        fetch(ajaxUrl, {
            method: 'POST',
            body: fd
        }).then(r => r.json()).then(data => {
            customers = (data.success && Array.isArray(data.data)) ? data.data : [];
            applyColumnFilters();
            renderCustomers();
        }).catch(() => {
            customers = [];
            filteredCustomers = [];
            renderCustomers();
        }).finally(() => {
            setCustomersLoading(false);
        });
    }

    function viewCustomerOrders(customer) {
        currentCustomer = customer;
        const modal = document.getElementById('customer-orders-modal');
        modal.classList.remove('hidden');

        // Update modal title
        document.getElementById('customer-orders-title').textContent = `Lịch sử đơn hàng - ${customer.name || 'Khách hàng'}`;
        document.getElementById('customer-orders-subtitle').textContent = customer.phone || '';

        // Show loading
        document.getElementById('customer-orders-loading').classList.remove('hidden');
        document.getElementById('customer-orders-summary').classList.add('hidden');
        document.getElementById('customer-orders-list').classList.add('hidden');
        document.getElementById('customer-orders-empty').classList.add('hidden');

        // Parse customer ID (remove 'tgs_' prefix)
        let customerId = customer.id;
        if (typeof customerId === 'string' && customerId.startsWith('tgs_')) {
            customerId = parseInt(customerId.replace('tgs_', ''));
        } else if (customer.tgs_person_id) {
            customerId = parseInt(customer.tgs_person_id);
        }

        // Fetch orders
        const fd = new FormData();
        fd.append('action', 'tgs_pos_get_customer_orders');
        fd.append('customer_id', customerId);
        fd.append('nonce', nonce);

        fetch(ajaxUrl, {
            method: 'POST',
            body: fd
        }).then(r => r.json()).then(data => {
            document.getElementById('customer-orders-loading').classList.add('hidden');

            if (data.success && data.data && Array.isArray(data.data.data)) {
                renderCustomerOrders(data.data.data, data.data.customer || {});
            } else {
                document.getElementById('customer-orders-empty').classList.remove('hidden');
            }
        }).catch((err) => {
            document.getElementById('customer-orders-loading').classList.add('hidden');
            alert('Lỗi kết nối: ' + (err.message || err));
        });
    }

    function renderCustomerOrders(orders, customerInfo) {
        const summary = document.getElementById('customer-orders-summary');
        const list = document.getElementById('customer-orders-list');
        const tbody = document.getElementById('customer-orders-table-body');
        if (!list || !tbody || !summary) return;

        const safeOrders = Array.isArray(orders) ? orders : [];
        const orderCount = safeOrders.length;
        const totalSpent = safeOrders.reduce((sum, order) => sum + Number(order?.total || 0), 0);
        const loyaltyPoints = Number(customerInfo?.loyalty_points || currentCustomer?.loyalty_points || 0);

        document.getElementById('customer-summary-order-count').textContent = formatNumber(orderCount);
        document.getElementById('customer-summary-total-spent').textContent = formatNumber(totalSpent) + 'đ';
        document.getElementById('customer-summary-loyalty-points').textContent = formatNumber(loyaltyPoints);

        summary.classList.remove('hidden');

        if (!safeOrders.length) {
            list.classList.add('hidden');
            document.getElementById('customer-orders-empty').classList.remove('hidden');
            return;
        }

        tbody.innerHTML = safeOrders.map((order) => {
            const isPrinted = Number(order.printed || 0) === 1;
            const statusClass = isPrinted ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-600';
            const statusText = isPrinted ? 'Đã in' : 'Chưa in';

            return `
                <tr class="border-b hover:bg-gray-50">
                    <td class="py-2 px-3">${order.code || ''}</td>
                    <td class="py-2 px-3">${order.created_at || ''}</td>
                    <td class="py-2 px-3"><span class="inline-flex items-center px-2 py-1 rounded-full text-xs font-medium ${statusClass}">${statusText}</span></td>
                    <td class="py-2 px-3 text-right">${formatNumber(order.total || 0)}đ</td>
                </tr>
            `;
        }).join('');

        list.classList.remove('hidden');
    }

    function closeCustomerOrders() {
        document.getElementById('customer-orders-modal').classList.add('hidden');
        document.getElementById('customer-orders-summary').classList.add('hidden');
        document.getElementById('customer-orders-list').classList.add('hidden');
        document.getElementById('customer-orders-empty').classList.add('hidden');
        currentCustomer = null;
    }

    function parseBabyBirthdate(value) {
        var raw = String(value || '').trim();
        if (!raw) return { value: '', error: '' };
        var m = raw.match(/^(\d{2})\/(\d{2})\/(\d{4})$/);
        if (!m) return { value: '', error: 'Ngày sinh phải theo dd/mm/yyyy' };
        var day = parseInt(m[1], 10), month = parseInt(m[2], 10), year = parseInt(m[3], 10);
        var d = new Date(year, month - 1, day);
        if (d.getFullYear() !== year || d.getMonth() !== month - 1 || d.getDate() !== day) {
            return { value: '', error: 'Ngày sinh không tồn tại' };
        }
        if (d.getTime() > Date.now()) {
            return { value: '', error: 'Ngày sinh không được trong tương lai' };
        }
        return { value: year + '-' + m[2] + '-' + m[1], error: '' };
    }

    function openBabyPicker() {
        var picker = document.getElementById('cus-baby-birthdate-picker');
        var parsed = parseBabyBirthdate(document.getElementById('cus-baby-birthdate').value);
        if (parsed.value) picker.value = parsed.value;
        if (typeof picker.showPicker === 'function') {
            try { picker.showPicker(); return; } catch (e) {}
        }
        picker.focus();
        picker.click();
    }

    function onBabyPickerChange(iso) {
        if (!iso) return;
        var m = String(iso).match(/^(\d{4})-(\d{2})-(\d{2})/);
        if (!m) return;
        document.getElementById('cus-baby-birthdate').value = m[3] + '/' + m[2] + '/' + m[1];
    }

    function saveCustomer() {
        const phone = document.getElementById('cus-phone').value.trim();
        if (!phone) {
            alert('Vui lòng nhập SĐT');
            return;
        }
        const babyParsed = parseBabyBirthdate(document.getElementById('cus-baby-birthdate').value);
        if (babyParsed.error) {
            alert(babyParsed.error);
            return;
        }
        const fd = new FormData();
        fd.append('action', 'tgs_pos_save_customer');
        fd.append('nonce', nonce);
        fd.append('name', document.getElementById('cus-name').value);
        fd.append('phone', phone);
        fd.append('address', document.getElementById('cus-address').value);
        fd.append('email', document.getElementById('cus-email').value);
        fd.append('note', document.getElementById('cus-note').value);
        fd.append('baby_birthdate', babyParsed.value);
        fetch(ajaxUrl, {
            method: 'POST',
            body: fd
        }).then(r => r.json()).then(data => {
            if (data.success) {
                alert('Đã lưu');
                loadAllCustomers();
                toggleForm(false);
                // Clear form
                document.getElementById('cus-name').value = '';
                document.getElementById('cus-phone').value = '';
                document.getElementById('cus-email').value = '';
                document.getElementById('cus-address').value = '';
                document.getElementById('cus-note').value = '';
                document.getElementById('cus-baby-birthdate').value = '';
            } else {
                alert(data.data?.message || 'Lỗi');
            }
        }).catch(() => alert('Lỗi kết nối'));
    }

    function toggleForm(show) {
        document.getElementById('cus-form').classList.toggle('hidden', !show);
    }

    // Event listeners
    document.querySelectorAll('input[data-col-filter]').forEach((input) => {
        input.addEventListener('input', (event) => {
            const key = event.target.getAttribute('data-col-filter');
            if (!key || !(key in columnFilters)) return;
            columnFilters[key] = event.target.value || '';
            applyColumnFilters();
            renderCustomers();
        });
    });

    document.getElementById('cus-new-btn').onclick = () => {
        const form = document.getElementById('cus-form');
        form.classList.toggle('hidden');
    };

    document.getElementById('cus-cancel-btn').onclick = () => {
        toggleForm(false);
    };
    document.getElementById('cus-save-btn').onclick = saveCustomer;

    document.getElementById('customer-table-body').addEventListener('click', (event) => {
        const row = event.target.closest('tr[data-customer-idx]');
        if (!row) return;
        const idx = Number(row.getAttribute('data-customer-idx') || -1);
        if (idx < 0 || idx >= filteredCustomers.length) return;
        viewCustomerOrders(filteredCustomers[idx]);
    });

    // Load customers on page load
    document.addEventListener('DOMContentLoaded', loadAllCustomers);

    // Mobile menu functions
    function toggleMobileMenu() {
        const sidebar = document.querySelector('.sidebar-panel');
        const overlay = document.getElementById('mobile-menu-overlay');
        sidebar.classList.toggle('open');
        overlay.classList.toggle('active');
    }

    function closeMobileMenu() {
        const sidebar = document.querySelector('.sidebar-panel');
        const overlay = document.getElementById('mobile-menu-overlay');
        sidebar.classList.remove('open');
        overlay.classList.remove('active');
    }
</script>
<?php tgs_pos_layout_footer(); ?>