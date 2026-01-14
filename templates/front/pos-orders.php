<?php
/**
 * POS Orders Page - xem danh sách đơn POS gần đây
 */
if (!defined('ABSPATH'))
    exit;
$nonce = wp_create_nonce('tmd_pos_nonce');
include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-sidebar.php';
include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-layout-common.php';

tgs_pos_layout_header('POS Orders', 'orders');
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
            <h1 class="text-xl font-bold pos-accent mb-0">Đơn POS gần đây</h1>
        </div>
        <a href="<?php echo esc_url(home_url('pos')); ?>" class="text-sm text-gray-500 hover:text-gray-700">← Quay về
            POS</a>
    </div>

    <div class="bg-white rounded-xl shadow p-4 mb-4 flex items-center gap-3 justify-between">
        <button id="order-refresh"
            class="flex items-center gap-1 justify-between pos-accent-bg text-white rounded-lg px-3 py-2 text-sm"> <svg
                fill="#fff" version="1.1" id="Capa_1" class="w-2 h-2" xmlns="http://www.w3.org/2000/svg"
                xmlns:xlink="http://www.w3.org/1999/xlink" viewBox="0 0 458.228 458.229" xml:space="preserve">
                <g id="SVGRepo_bgCarrier" stroke-width="0"></g>
                <g id="SVGRepo_tracerCarrier" stroke-linecap="round" stroke-linejoin="round"></g>
                <g id="SVGRepo_iconCarrier">
                    <g>
                        <path
                            d="M405.958,81.303c-15.021-17.78-32.731-33.265-52.6-45.852C316.754,12.259,274.402,0,230.884,0 C169.685,0,112.149,23.832,68.875,67.106C25.601,110.38,1.769,167.916,1.769,229.114S25.601,347.85,68.875,391.123 c43.274,43.273,100.81,67.105,162.009,67.105c47.021,0,92.212-14.145,130.688-40.906c37.567-26.131,66.195-62.395,82.788-104.87 l-52.094-20.351c-26.149,66.943-89.498,110.199-161.384,110.199c-95.496,0-173.188-77.691-173.188-173.188 S135.387,55.925,230.883,55.925c48.337,0,93.034,19.639,125.137,53.303l-60.872,34.043l79.391,47.296l79.392,47.299l1.263-92.403 l1.267-92.403L405.958,81.303z">
                        </path>
                    </g>
                </g>
            </svg>Tải danh sách</button>
        <div class="flex items-center gap-2 text-sm">
            <span>Lọc:</span>
            <select id="order-filter" class="border rounded px-2 py-1 text-sm">
                <option value="all">Tất cả</option>
                <option value="printed">Đã in</option>
                <option value="unprinted">Chưa in</option>
            </select>
        </div>
        <div id="order-loading" class="text-gray-500 hidden">Đang tải...</div>
    </div>

    <!-- Scrollable table wrapper -->
    <div class="bg-white rounded-xl shadow overflow-hidden">
        <div class="overflow-x-auto orders-table-wrapper">
            <table class="min-w-full text-sm">
                <thead class="bg-gray-100">
                    <tr>
                        <th class="px-3 py-2 text-left whitespace-nowrap">Mã HĐ</th>
                        <th class="px-3 py-2 text-center whitespace-nowrap">Trạng thái</th>
                        <th class="px-3 py-2 text-right whitespace-nowrap">Tổng tiền</th>
                        <th class="px-3 py-2 text-left whitespace-nowrap">Tạo lúc</th>
                        <th class="px-3 py-2 text-center whitespace-nowrap">Thao tác</th>
                    </tr>
                </thead>
                <tbody id="order-table"></tbody>
            </table>
        </div>
        <div id="order-empty" class="text-center text-gray-400 py-4 hidden">Chưa có đơn nào</div>
    </div>
</div>
</div>

<!-- Order Detail Modal with Alpine.js -->
<div id="order-detail-modal" class="fixed inset-0 z-50 flex items-center justify-center p-4 hidden" x-data="{
        // Store info
        storeName: '<?php echo esc_js(get_bloginfo('name')); ?>',
        storeLogo: '<?php echo esc_js(get_option('tgs_shop_logo', '')); ?>',
        storePhone: '<?php echo esc_js(get_option('tgs_shop_phone', '')); ?>',
        storeWebsite: '<?php echo esc_js(get_option('tgs_shop_website', '')); ?>',
        storeHours: '<?php echo esc_js(get_option('tgs_shop_hours', '')); ?>',
        
        // Order data
        receiptNo: '',
        receiptDate: '',
        cashierName: '',
        paymentMethod: 'cash',
        cashAmount: 0,
        orderItems: [],
        
        // Helper methods required by pos-receipt-template.php
        formatNumber(num) {
            return Number(num || 0).toLocaleString('vi-VN');
        },
        
        getReceiptItems() {
            return this.orderItems.map(item => ({
                productId: item.id || item.local_product_name_id,
                name: item.name,
                qty: item.qty,
                price: item.price,
                tax: item.tax || 0,
                barcodeMain: item.barcode_main || '',
                isTracking: item.lot_details && item.lot_details.length > 0,
                lotDetails: item.lot_details || [],
                lotBarcodes: item.lot_barcodes || []
            }));
        },
        
        getReceiptTotalItemCount() {
            return this.orderItems.reduce((sum, item) => sum + (item.qty || 0), 0);
        },
        
        getReceiptTotalWithTax() {
            return this.orderItems.reduce((sum, item) => {
                const qty = item.qty || 0;
                const price = item.price || 0;
                const tax = item.tax || 0;
                return sum + Math.round(qty * price * (1 + tax / 100));
            }, 0);
        },
        
        getPaymentMethodText() {
            const methods = { 'cash': 'Tiền mặt', 'transfer': 'Chuyển khoản', 'qr': 'QR Code' };
            return methods[this.paymentMethod] || 'Tiền mặt';
        },
        
        getReceiptChange() {
            return this.cashAmount - this.getReceiptTotalWithTax();
        },
        
        // Load order data
        loadOrder(order) {
            this.receiptNo = order.code || '';
            this.receiptDate = order.created_at || '';
            this.cashierName = order.cashier_name || '';
            this.paymentMethod = order.payment_method || 'cash';
            this.orderItems = order.items || [];
        }
    }">
    <div class="fixed inset-0 bg-black bg-opacity-50" onclick="closeOrderDetail()"></div>
    <div class="relative bg-white rounded-2xl w-full max-w-lg max-h-[85vh] overflow-hidden flex flex-col">
        <div id="order-detail-content" class="p-6 text-sm overflow-y-auto flex-1">
            <!-- Loading -->
            <div id="order-detail-loading" class="text-center text-gray-500 py-8">
                <div class="spinner mx-auto mb-2"></div>
                <span>Đang tải chi tiết...</span>
            </div>
            <!-- Receipt Content - using shared template -->
            <div id="order-detail-body" class="hidden">
                <?php include TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-receipt-template.php'; ?>
            </div>
        </div>

        <div class="p-4 bg-gray-50 border-t flex gap-3">
            <button onclick="reprintOrder()" id="reprint-btn"
                class="flex-1 py-3 bg-cyan-500 rounded-xl text-sm font-medium text-white hover:bg-cyan-600">
                In lại
            </button>
            <button onclick="closeOrderDetail()"
                class="flex-1 py-3 border border-gray-300 rounded-xl text-sm font-medium text-gray-700 hover:bg-gray-100">
                Đóng
            </button>
        </div>
    </div>
</div>

<style>
    @media (max-width: 1024px) {
        .orders-table-wrapper {
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
        }

        .orders-table-wrapper table {
            min-width: 600px;
        }
    }

    .spinner {
        width: 20px;
        height: 20px;
        border: 2px solid #e5e7eb;
        border-top-color: #06b6d4;
        border-radius: 50%;
        animation: spin 0.6s linear infinite;
    }

    @keyframes spin {
        to {
            transform: rotate(360deg);
        }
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

<script>
    const ajaxUrl = '<?php echo admin_url('admin-ajax.php'); ?>';
    const nonce = '<?php echo esc_js($nonce); ?>';
    let orders = [];
    let filter = 'all';
    let currentOrderDetail = null;

    function formatNumber(num) {
        return Number(num || 0).toLocaleString('vi-VN');
    }

    function renderOrders() {
        const tbody = document.getElementById('order-table');
        const empty = document.getElementById('order-empty');
        tbody.innerHTML = '';
        const filtered = orders.filter(o => {
            if (filter === 'printed') return o.printed === 1;
            if (filter === 'unprinted') return o.printed !== 1;
            return true;
        });
        if (!filtered.length) { empty.classList.remove('hidden'); return; }
        empty.classList.add('hidden');
        filtered.forEach(o => {
            const tr = document.createElement('tr');
            tr.className = 'border-b';
            tr.innerHTML = `<td class="px-3 py-2 font-medium whitespace-nowrap">${o.code || ''}</td>
                                <td class="px-3 py-2 text-center whitespace-nowrap">${o.status || ''}${o.printed === 1 ? ' · Đã in' : ''}</td>
                                <td class="px-3 py-2 text-right whitespace-nowrap">${formatNumber(o.total)}</td>
                                <td class="px-3 py-2 whitespace-nowrap">${o.created_at || ''}</td>
                                <td class="px-3 py-2 text-center whitespace-nowrap">
                                    <button onclick="viewOrderDetail(${o.id})" class="text-cyan-600 hover:text-cyan-800 font-medium text-sm">Chi tiết</button>
                                </td>`;
            tbody.appendChild(tr);
        });
    }

    function loadOrders() {
        document.getElementById('order-loading').classList.remove('hidden');
        const fd = new FormData();
        fd.append('action', 'tgs_pos_list_orders');
        fd.append('nonce', nonce);
        fetch(ajaxUrl, { method: 'POST', body: fd }).then(r => r.json()).then(data => {
            document.getElementById('order-loading').classList.add('hidden');
            orders = (data.success && Array.isArray(data.data)) ? data.data : [];
            renderOrders();
        }).catch(() => {
            document.getElementById('order-loading').classList.add('hidden');
            alert('Không tải được danh sách');
        });
    }

    function viewOrderDetail(orderId) {
        const modal = document.getElementById('order-detail-modal');
        modal.classList.remove('hidden');
        document.getElementById('order-detail-loading').classList.remove('hidden');
        document.getElementById('order-detail-body').classList.add('hidden');

        const fd = new FormData();
        fd.append('action', 'tgs_pos_get_order_detail');
        fd.append('order_id', orderId);
        fd.append('nonce', nonce);

        fetch(ajaxUrl, { method: 'POST', body: fd }).then(r => r.json()).then(data => {
            document.getElementById('order-detail-loading').classList.add('hidden');

            if (data.success && data.data) {
                currentOrderDetail = data.data;

                // Get Alpine.js component and load order data
                try {
                    const alpineComponent = Alpine.$data(modal);
                    if (alpineComponent && alpineComponent.loadOrder) {
                        alpineComponent.loadOrder(data.data);
                    } else {
                        console.error('Alpine component or loadOrder method not found');
                    }
                } catch (alpineError) {
                    console.error('Error loading Alpine data:', alpineError);
                }

                document.getElementById('order-detail-body').classList.remove('hidden');
            } else {
                alert('Không tải được chi tiết đơn hàng');
            }
        }).catch((err) => {
            document.getElementById('order-detail-loading').classList.add('hidden');
            console.error('Fetch error:', err);
            alert('Lỗi kết nối: ' + (err.message || err));
        });
    }

    function closeOrderDetail() {
        document.getElementById('order-detail-modal').classList.add('hidden');
        currentOrderDetail = null;
    }

    function reprintOrder() {
        if (!currentOrderDetail) return;

        const printContent = document.getElementById('order-detail-body').innerHTML;
        const printWindow = window.open('', '_blank', 'width=400,height=600');
        printWindow.document.write(`
                <!DOCTYPE html>
                <html>
                <head>
                    <title>${currentOrderDetail.code || 'Hóa đơn'}</title>
                    <link href="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/css/pos-tailwind.css'); ?>" rel="stylesheet">
                    <style>
                        body { 
                            font-family: 'Courier New', monospace; 
                            padding: 15px; 
                            font-size: 12px;
                            max-width: 80mm;
                            margin: 0 auto;
                        }
                        @media print { body { padding: 0; } }
                    </style>
                </head>
                <body>
                    ${printContent}
                </body>
                </html>
            `);
        printWindow.document.close();
        printWindow.print();
    }

    document.getElementById('order-refresh').onclick = loadOrders;
    document.getElementById('order-filter').onchange = (e) => { filter = e.target.value; renderOrders(); };
    loadOrders();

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