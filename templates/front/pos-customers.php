<?php
/**
 * POS Customers Page - quan ly khach hang nhanh (dung TGS tables)
 */
if (!defined('ABSPATH')) {
    exit;
}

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
            ['label' => 'Tổng chi', 'key' => 'total', 'placeholder' => 'Lọc tổng chi', 'th_class' => 'pos-table-th-right'],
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
    <div class="flex items-center justify-between gap-3 px-4 py-3 bg-white border border-t-0 border-gray-200 rounded-b-xl">
        <div id="customers-pagination-summary" class="text-sm text-gray-500">0 khách hàng</div>
        <div class="flex items-center gap-2">
            <button id="customers-prev-page" type="button"
                class="px-3 py-2 border border-gray-300 rounded-lg text-sm text-gray-700 hover:bg-gray-50 disabled:opacity-50 disabled:cursor-not-allowed">
                Trước
            </button>
            <div id="customers-page-indicator" class="min-w-[96px] text-center text-sm font-medium text-gray-700">Trang 1/1</div>
            <button id="customers-next-page" type="button"
                class="px-3 py-2 border border-gray-300 rounded-lg text-sm text-gray-700 hover:bg-gray-50 disabled:opacity-50 disabled:cursor-not-allowed">
                Sau
            </button>
        </div>
    </div>
</div>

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

            <div id="customer-orders-loading" class="text-center text-lg text-gray-500 py-8">
                <div class="spinner mx-auto mb-2"></div>
                <span class="text-lg">Đang tải lịch sử...</span>
            </div>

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

<div class="mobile-menu-overlay" id="mobile-menu-overlay" onclick="closeMobileMenu()"></div>

<script>
    const nonce = '<?php echo esc_js($nonce); ?>';
    const ajaxUrl = '<?php echo admin_url('admin-ajax.php'); ?>';
    let customers = [];
    let currentCustomer = null;
    let isCustomersLoading = false;
    let customerFilterDebounce = null;
    let customersPagination = {
        page: 1,
        per_page: 25,
        total_items: 0,
        total_pages: 1,
    };
    const columnFilters = {
        name: '',
        phone: '',
        total: '',
        orders: '',
        email: '',
        address: '',
    };

    function formatNumber(num) {
        return Number(num || 0).toLocaleString('vi-VN');
    }

    function setCustomersLoading(isLoading) {
        isCustomersLoading = !!isLoading;
        renderCustomers();
    }

    function renderCustomersPagination() {
        const summary = document.getElementById('customers-pagination-summary');
        const indicator = document.getElementById('customers-page-indicator');
        const prevBtn = document.getElementById('customers-prev-page');
        const nextBtn = document.getElementById('customers-next-page');
        const page = Number(customersPagination.page || 1);
        const totalPages = Number(customersPagination.total_pages || 1);
        const totalItems = Number(customersPagination.total_items || 0);

        if (summary) {
            if (!totalItems) {
                summary.textContent = '0 khách hàng';
            } else {
                const start = ((page - 1) * Number(customersPagination.per_page || 25)) + 1;
                const end = Math.min(start + customers.length - 1, totalItems);
                summary.textContent = `${formatNumber(totalItems)} khách hàng, hiển thị ${formatNumber(start)}-${formatNumber(end)}`;
            }
        }

        if (indicator) {
            indicator.textContent = `Trang ${formatNumber(page)}/${formatNumber(totalPages)}`;
        }

        if (prevBtn) prevBtn.disabled = isCustomersLoading || page <= 1;
        if (nextBtn) nextBtn.disabled = isCustomersLoading || page >= totalPages;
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
            renderCustomersPagination();
            return;
        }

        if (!customers.length) {
            tbody.innerHTML = '<tr id="cus-empty-row"><td colspan="6" class="text-center text-gray-400 py-8">Chưa có khách hàng nào.</td></tr>';
            renderCustomersPagination();
            return;
        }

        tbody.innerHTML = customers.map((customer, idx) => {
            const totalSpent = Number(customer.total_spent || 0);
            const orderCount = Number(customer.order_count || 0);
            return `
                <tr class="border-b hover:bg-gray-50 cursor-pointer" data-customer-idx="${idx}">
                    <td class="py-1 px-1">${customer.name || 'Khách hàng'}</td>
                    <td class="py-1 px-1">${customer.phone || '-'}</td>
                    <td class="py-1 px-1 text-right">${formatNumber(totalSpent)}đ</td>
                    <td class="py-1 px-1 text-right">${formatNumber(orderCount)}</td>
                    <td class="py-1 px-1">${customer.email || '-'}</td>
                    <td class="py-1 px-1">${customer.address || '-'}</td>
                </tr>
            `;
        }).join('');

        renderCustomersPagination();
    }

    function loadAllCustomers(page = 1) {
        setCustomersLoading(true);
        const fd = new FormData();
        fd.append('action', 'tgs_pos_search_customer');
        fd.append('query', '');
        fd.append('nonce', nonce);
        fd.append('get_all', '1');
        fd.append('page', String(page));
        fd.append('per_page', String(customersPagination.per_page || 25));
        fd.append('column_filters', JSON.stringify(columnFilters));

        fetch(ajaxUrl, {
            method: 'POST',
            body: fd
        }).then((response) => response.json()).then((data) => {
            const payload = data && data.success ? data.data : {};
            customers = Array.isArray(payload.items) ? payload.items : [];
            customersPagination = {
                ...customersPagination,
                ...(payload.pagination || {}),
            };
            renderCustomers();
        }).catch(() => {
            customers = [];
            customersPagination = {
                ...customersPagination,
                page: 1,
                total_items: 0,
                total_pages: 1,
            };
            renderCustomers();
        }).finally(() => {
            setCustomersLoading(false);
        });
    }

    function viewCustomerOrders(customer) {
        currentCustomer = customer;
        const modal = document.getElementById('customer-orders-modal');
        modal.classList.remove('hidden');

        document.getElementById('customer-orders-title').textContent = `Lịch sử đơn hàng - ${customer.name || 'Khách hàng'}`;
        document.getElementById('customer-orders-subtitle').textContent = customer.phone || '';
        document.getElementById('customer-orders-loading').classList.remove('hidden');
        document.getElementById('customer-orders-summary').classList.add('hidden');
        document.getElementById('customer-orders-list').classList.add('hidden');
        document.getElementById('customer-orders-empty').classList.add('hidden');

        let customerId = customer.id;
        if (typeof customerId === 'string' && customerId.startsWith('tgs_')) {
            customerId = parseInt(customerId.replace('tgs_', ''), 10);
        } else if (customer.tgs_person_id) {
            customerId = parseInt(customer.tgs_person_id, 10);
        }

        const fd = new FormData();
        fd.append('action', 'tgs_pos_get_customer_orders');
        fd.append('customer_id', customerId);
        fd.append('nonce', nonce);

        fetch(ajaxUrl, {
            method: 'POST',
            body: fd
        }).then((response) => response.json()).then((data) => {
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
        const totalSpent = safeOrders.reduce((sum, order) => sum + Number(order && order.total ? order.total : 0), 0);
        const loyaltyPoints = Number((customerInfo && customerInfo.loyalty_points) || (currentCustomer && currentCustomer.loyalty_points) || 0);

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

    document.querySelectorAll('input[data-col-filter]').forEach((input) => {
        input.addEventListener('input', (event) => {
            const key = event.target.getAttribute('data-col-filter');
            if (!key || !(key in columnFilters)) return;
            columnFilters[key] = event.target.value || '';
            if (customerFilterDebounce) {
                clearTimeout(customerFilterDebounce);
            }
            customerFilterDebounce = setTimeout(() => {
                loadAllCustomers(1);
            }, 250);
        });
    });

    document.getElementById('customer-table-body').addEventListener('click', (event) => {
        const row = event.target.closest('tr[data-customer-idx]');
        if (!row) return;
        const idx = Number(row.getAttribute('data-customer-idx') || -1);
        if (idx < 0 || idx >= customers.length) return;
        viewCustomerOrders(customers[idx]);
    });

    document.getElementById('customers-prev-page').addEventListener('click', () => {
        const targetPage = Number(customersPagination.page || 1) - 1;
        if (targetPage < 1) return;
        loadAllCustomers(targetPage);
    });

    document.getElementById('customers-next-page').addEventListener('click', () => {
        const targetPage = Number(customersPagination.page || 1) + 1;
        if (targetPage > Number(customersPagination.total_pages || 1)) return;
        loadAllCustomers(targetPage);
    });

    document.addEventListener('DOMContentLoaded', () => loadAllCustomers(1));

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
</script>
<?php tgs_pos_layout_footer(); ?>
