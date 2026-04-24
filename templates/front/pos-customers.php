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

    <!-- Search Bar -->
    <div class="bg-white rounded-xl shadow p-4 mb-4">
        <div class="flex items-center gap-3 mb-3">
            <div class="relative flex-1">
                <div class="absolute left-3 top-1/2 transform -translate-y-1/2 text-gray-400">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24"
                        stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                    </svg>
                </div>
                <input type="text" id="cus-search" placeholder="Tìm kiếm theo tên hoặc SĐT..."
                    class="w-full bg-gray-50 rounded-lg text-sm h-10 pl-10 pr-3 focus:outline-none focus:ring-2 focus:ring-cyan-400 border border-gray-200">
            </div>
        </div>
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

        <div id="cus-loading" class="text-gray-500 text-sm mt-2 hidden flex items-center gap-2">
            <div class="spinner"></div>
            <span>Đang tải...</span>
        </div>
    </div>

    <!-- Note -->
    <div class="text-xs text-gray-500 mb-3 text-center">
        💡 Bấm vào khách hàng để xem lịch sử đơn hàng
    </div>

    <!-- Customers Grid -->
    <div id="customer-grid" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
        <!-- Cards will be rendered here -->
    </div>

    <!-- Empty State -->
    <div id="cus-empty" class="hidden text-center py-12">
        <svg xmlns="http://www.w3.org/2000/svg" class="h-16 w-16 mx-auto text-gray-300 mb-3" fill="none"
            viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z" />
        </svg>
        <p class="text-gray-400">Chưa có khách hàng nào</p>
    </div>
</div>

<!-- Customer Orders History Modal -->
<div id="customer-orders-modal" class="fixed inset-0 z-50 flex items-center justify-center p-4 hidden">
    <div class="fixed inset-0 bg-black bg-opacity-50" onclick="closeCustomerOrders()"></div>
    <div class="relative bg-white rounded-2xl w-full max-w-2xl max-h-[85vh] overflow-hidden flex flex-col">
        <div class="p-6 border-b">
            <h3 class="text-lg font-bold" id="customer-orders-title">Lịch sử đơn hàng</h3>
            <p class="text-sm text-gray-500 mt-1" id="customer-orders-subtitle"></p>
        </div>

        <div id="customer-orders-content" class="p-6 overflow-y-auto flex-1" style="max-height: 70vh;">
            <!-- Loading -->
            <div id="customer-orders-loading" class="text-center text-gray-500 py-8">
                <div class="spinner mx-auto mb-2"></div>
                <span>Đang tải lịch sử...</span>
            </div>

            <!-- Orders List -->
            <div id="customer-orders-list" class="hidden space-y-3">
                <!-- Will be populated by JavaScript -->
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

    /* Customer Card Styles */
    .customer-card {
        transition: all 0.2s ease;
    }

    .customer-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.1), 0 8px 10px -6px rgba(0, 0, 0, 0.1);
    }

    .customer-card:active {
        transform: translateY(0);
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
    let searchQuery = '';
    let currentCustomer = null;

    function formatNumber(num) {
        return Number(num || 0).toLocaleString('vi-VN');
    }

    function renderCustomers() {
        const grid = document.getElementById('customer-grid');
        const empty = document.getElementById('cus-empty');
        grid.innerHTML = '';

        const filtered = customers.filter(c => {
            if (!searchQuery) return true;
            const query = searchQuery.toLowerCase();
            return (c.name || '').toLowerCase().includes(query) ||
                (c.phone || '').toLowerCase().includes(query);
        });

        if (!filtered.length) {
            empty.classList.remove('hidden');
            return;
        }

        empty.classList.add('hidden');

        filtered.forEach(c => {
            const card = document.createElement('div');
            card.className = 'customer-card bg-white rounded-xl shadow-sm border border-gray-200 p-4 cursor-pointer hover:border-cyan-400';
            card.onclick = () => viewCustomerOrders(c);

            const points = parseInt(c.loyalty_points || 0);
            const orderCount = parseInt(c.order_count || 0);

            card.innerHTML = `
                <div class="flex items-start justify-between mb-3">
                    <div class="flex-1">
                        <div class="text-base font-bold text-gray-900 mb-1">${c.name || 'Khách hàng'}</div>
                        <div class="text-sm text-gray-600">${c.phone || ''}</div>
                        ${c.email ? `<div class="text-xs text-gray-500 mt-1">${c.email}</div>` : ''}
                    </div>
                    <div class="text-right">
                        <div class="text-xs text-gray-500">Điểm tích lũy</div>
                        <div class="text-base font-bold text-yellow-600">${formatNumber(points)}</div>
                    </div>
                </div>
                
                <div class="flex items-center justify-between pt-3 border-t border-gray-100">
                    <div>
                        <div class="text-xs text-gray-500">Tổng đơn hàng</div>
                        <div class="text-sm font-medium text-gray-700">${orderCount} đơn</div>
                    </div>
                    <button class="text-xs text-cyan-600 hover:text-cyan-700 font-medium">
                        Xem tất cả →
                    </button>
                </div>
            `;

            grid.appendChild(card);
        });
    }

    function loadAllCustomers() {
        document.getElementById('cus-loading').classList.remove('hidden');
        const fd = new FormData();
        fd.append('action', 'tgs_pos_search_customer');
        fd.append('query', '');
        fd.append('nonce', nonce);
        fd.append('get_all', '1');
        fetch(ajaxUrl, {
            method: 'POST',
            body: fd
        }).then(r => r.json()).then(data => {
            document.getElementById('cus-loading').classList.add('hidden');
            customers = (data.success && Array.isArray(data.data)) ? data.data : [];
            renderCustomers();
        }).catch(() => {
            document.getElementById('cus-loading').classList.add('hidden');
            customers = [];
            renderCustomers();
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
            console.log('[Customer Orders] Response:', data);
            document.getElementById('customer-orders-loading').classList.add('hidden');

            if (data.success && data.data && data.data.data && data.data.data.length > 0) {
                console.log('[Customer Orders] Found orders:', data.data.data.length);
                renderCustomerOrders(data.data.data);
            } else {
                console.log('[Customer Orders] No orders found. Debug:', data.debug || data.data?.debug);
                document.getElementById('customer-orders-empty').classList.remove('hidden');
            }
        }).catch((err) => {
            document.getElementById('customer-orders-loading').classList.add('hidden');
            console.error('[Customer Orders] Fetch error:', err);
            alert('Lỗi kết nối: ' + (err.message || err));
        });
    }

    function renderCustomerOrders(orders) {
        const list = document.getElementById('customer-orders-list');
        list.innerHTML = '';
        list.classList.remove('hidden');

        orders.forEach(order => {
            const orderCard = document.createElement('div');
            orderCard.className = 'border border-gray-200 rounded-lg p-3 hover:border-cyan-400 transition-colors';

            const isPrinted = order.printed === 1;
            const statusClass = isPrinted ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-600';
            const statusText = isPrinted ? 'Đã in' : 'Chưa in';

            orderCard.innerHTML = `
                <div class="flex items-start justify-between mb-2">
                    <div>
                        <div class="text-sm font-bold text-gray-900">${order.code || ''}</div>
                        <div class="text-xs text-gray-500 mt-1">${order.created_at || ''}</div>
                    </div>
                    <span class="inline-flex items-center px-2 py-1 rounded-full text-xs font-medium ${statusClass}">${statusText}</span>
                </div>
                <div class="flex items-center justify-between">
                    <div class="text-xs text-gray-500">Tổng tiền</div>
                    <div class="text-sm font-bold text-cyan-600">${formatNumber(order.total)}</div>
                </div>
            `;

            list.appendChild(orderCard);
        });
    }

    function closeCustomerOrders() {
        document.getElementById('customer-orders-modal').classList.add('hidden');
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
    document.getElementById('cus-search').addEventListener('input', (e) => {
        searchQuery = e.target.value.trim();
        renderCustomers();
    });

    document.getElementById('cus-new-btn').onclick = () => {
        const form = document.getElementById('cus-form');
        form.classList.toggle('hidden');
    };

    document.getElementById('cus-cancel-btn').onclick = () => {
        toggleForm(false);
    };
    document.getElementById('cus-save-btn').onclick = saveCustomer;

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