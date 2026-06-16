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

<div class="pos-page-shell">
    <?php tgs_pos_render_page_topbar('Quản lý khách hàng'); ?>

    <?php
    tgs_pos_render_filter_table_card([
        'table_id' => 'customers-table',
        'table_class' => 'pos-table min-w-full text-sm',
        'columns' => [
            ['label' => 'Khách hàng', 'key' => 'name', 'placeholder' => 'Lọc tên'],
            ['label' => 'SĐT', 'key' => 'phone', 'placeholder' => 'Lọc SĐT'],
            ['label' => 'Điểm', 'key' => 'points', 'placeholder' => 'Lọc điểm', 'th_class' => 'pos-table-th-right'],
            ['label' => 'Số đơn', 'key' => 'orders', 'placeholder' => 'Lọc số đơn', 'th_class' => 'pos-table-th-right'],
            ['label' => 'Email', 'key' => 'email', 'placeholder' => 'Lọc email'],
            ['label' => 'Địa chỉ', 'key' => 'address', 'placeholder' => 'Lọc địa chỉ'],
        ],
        'tbody_id' => 'customer-table-body',
        'empty_row_id' => 'cus-empty-row',
        'empty_colspan' => 6,
        'empty_text' => 'Chưa có khách hàng nào.',
    ]);
    ?>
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
            <div id="customer-orders-loading" class="text-center text-lg text-gray-500 py-8">
                <div class="spinner mx-auto mb-2"></div>
                <span class="text-lg">Đang tải lịch sử...</span>
            </div>

            <!-- Orders List -->
            <div id="customer-orders-list" class="hidden overflow-x-auto border border-gray-100 rounded-lg">
                <table class="pos-table min-w-full text-sm" id="customer-orders-table">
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
            <div id="customer-orders-empty" class="hidden text-lg text-center py-8 text-gray-400">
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
                    <td class="py-1 px-1">${c.name || 'Khách hàng'}</td>
                    <td class="py-1 px-1">${c.phone || '-'}</td>
                    <td class="py-1 px-1 text-right">${formatNumber(points)}</td>
                    <td class="py-1 px-1 text-right">${formatNumber(orderCount)}</td>
                    <td class="py-1 px-1">${c.email || '-'}</td>
                    <td class="py-1 px-1">${c.address || '-'}</td>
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