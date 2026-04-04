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
            <h1 class="text-xl font-bold pos-accent mb-0">Lịch sử đơn hàng gần đây</h1>
        </div>
        <a href="<?php echo esc_url(home_url('pos')); ?>" class="text-sm text-gray-500 hover:text-gray-700">← Quay về
            POS</a>
    </div>

    <!-- Search Bar -->
    <div class="bg-white rounded-xl shadow p-4 mb-4">
        <div class="flex items-center gap-3">
            <div class="relative flex-1">
                <div class="absolute left-3 top-1/2 transform -translate-y-1/2 text-gray-400">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24"
                        stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                    </svg>
                </div>
                <input type="text" id="order-search" placeholder="Tìm kiếm theo mã hóa đơn..."
                    class="w-full bg-gray-50 rounded-lg text-sm h-10 pl-10 pr-3 focus:outline-none focus:ring-2 focus:ring-cyan-400 border border-gray-200">
            </div>
            <select id="order-filter"
                class="border border-gray-200 rounded-lg px-3 py-2 text-sm bg-gray-50 focus:outline-none focus:ring-2 focus:ring-cyan-400">
                <option value="all">Tất cả</option>
                <option value="printed">Đã in</option>
                <option value="unprinted">Chưa in</option>
            </select>
        </div>
        <div id="order-loading" class="text-gray-500 text-sm mt-2 hidden flex items-center gap-2">
            <div class="spinner"></div>
            <span>Đang tải...</span>
        </div>
    </div>

    <!-- Note -->
    <div class="text-xs text-gray-500 mb-3 text-center">
        💡 Bấm vào hóa đơn để xem chi tiết
    </div>

    <!-- Orders Grid -->
    <div id="order-grid" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
        <!-- Cards will be rendered here -->
    </div>

    <!-- Empty State -->
    <div id="order-empty" class="hidden text-center py-12">
        <svg xmlns="http://www.w3.org/2000/svg" class="h-16 w-16 mx-auto text-gray-300 mb-3" fill="none"
            viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
        </svg>
        <p class="text-gray-400">Chưa có đơn hàng nào</p>
    </div>
</div>
</div>

<!-- Order Detail Modal -->
<div id="order-detail-modal" class="fixed inset-0 z-50 flex items-center justify-center p-4 hidden">
    <div class="fixed inset-0 bg-black bg-opacity-50" onclick="closeOrderDetail()"></div>
    <div class="relative bg-white rounded-2xl w-full max-w-lg max-h-[85vh] overflow-hidden flex flex-col">
        <div id="order-detail-content" class="p-6 text-sm overflow-y-auto flex-1">
            <!-- Loading -->
            <div id="order-detail-loading" class="text-center text-gray-500 py-8">
                <div class="spinner mx-auto mb-2"></div>
                <span>Đang tải chi tiết...</span>
            </div>
            <!-- Receipt Content - rendered by JavaScript -->
            <div id="order-detail-body" class="hidden">
                <!-- Will be populated by renderReceiptContent() -->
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
    .spinner {
        width: 20px;
        height: 20px;
        border: 2px solid #e5e7eb;
        border-top-color: #F5A623;
        border-radius: 50%;
        animation: spin 0.6s linear infinite;
    }

    @keyframes spin {
        to {
            transform: rotate(360deg);
        }
    }

    /* Order Card Styles */
    .order-card {
        transition: all 0.2s ease;
    }

    .order-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.1), 0 8px 10px -6px rgba(0, 0, 0, 0.1);
    }

    .order-card:active {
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

<script src="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/js/pos-receipt-template.js'); ?>"></script>
<script>
    const ajaxUrl = '<?php echo admin_url('admin-ajax.php'); ?>';
    const nonce = '<?php echo esc_js($nonce); ?>';
    const storeConfig = {
        name: '<?php echo esc_js(get_bloginfo('name')); ?>',
        logo: '<?php echo esc_js(get_option('tgs_shop_logo', '')); ?>',
        defaultLogo: '<?php echo esc_js(TMDPOS_PLUGIN_URL . 'assets/images/logo.webp'); ?>',
        phone: '<?php echo esc_js(get_option('tgs_shop_phone', '1900636605')); ?>',
        website: '<?php echo esc_js(get_option('tgs_shop_website', 'www.thegioisua.com')); ?>',
        hours: '<?php echo esc_js(get_option('tgs_shop_hours', '7h - 21h30')); ?>'
    };
    let orders = [];
    let filter = 'all';
    let searchQuery = '';
    let currentOrderDetail = null;

    function formatNumber(num) {
        return Number(num || 0).toLocaleString('vi-VN');
    }

    function getPaymentMethodText(method) {
        const methods = {
            'cash': 'Tiền mặt',
            'transfer': 'Chuyển khoản',
            'qr': 'QR Code'
        };
        return methods[method] || 'Tiền mặt';
    }

    function getStatusBadge(order) {
        const isPrinted = order.printed === 1;
        const statusClass = isPrinted ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-600';
        const statusText = isPrinted ? 'Đã in' : 'Chưa in';
        return `<span class="inline-flex items-center px-2 py-1 rounded-full text-xs font-medium ${statusClass}">${statusText}</span>`;
    }

    function formatDateTime(dateStr) {
        if (!dateStr) return '';
        const date = new Date(dateStr);
        if (isNaN(date.getTime())) return dateStr;
        const d = date.getDate().toString().padStart(2, '0');
        const m = (date.getMonth() + 1).toString().padStart(2, '0');
        const y = date.getFullYear();
        const h = date.getHours().toString().padStart(2, '0');
        const min = date.getMinutes().toString().padStart(2, '0');
        const sec = date.getSeconds().toString().padStart(2, '0');
        return `${d}/${m}/${y} ${h}:${min}:${sec}`;
    }


    function renderReceiptContent(order) {
        const normalizedOrder = {
            ...order,
            created_at: formatDateTime(order.created_at),
            payment_method_label: order.payment_method_label || getPaymentMethodText(order.payment_method),
        };

        if (window.TGSReceiptTemplate && typeof window.TGSReceiptTemplate.generate === 'function') {
            return window.TGSReceiptTemplate.generate(normalizedOrder, storeConfig);
        }

        return '<div class="text-sm text-red-500">Không tải được mẫu hóa đơn.</div>';
    }

    function renderOrders() {
        const grid = document.getElementById('order-grid');
        const empty = document.getElementById('order-empty');
        grid.innerHTML = '';

        const filtered = orders.filter(o => {
            // Filter by status
            if (filter === 'printed' && o.printed !== 1) return false;
            if (filter === 'unprinted' && o.printed === 1) return false;

            // Filter by search query
            if (searchQuery && !o.code.toLowerCase().includes(searchQuery.toLowerCase())) return false;

            return true;
        });

        if (!filtered.length) {
            empty.classList.remove('hidden');
            return;
        }

        empty.classList.add('hidden');

        filtered.forEach(o => {
            const card = document.createElement('div');
            card.className = 'order-card bg-white rounded-xl shadow-sm border border-gray-200 p-4 cursor-pointer hover:border-cyan-400';
            card.onclick = () => viewOrderDetail(o.id);

            card.innerHTML = `
                <div class="flex items-start justify-between mb-3">
                    <div>
                        <div class="text-xs text-gray-500 mb-1">Mã hóa đơn</div>
                        <div class="text-base font-bold text-gray-900">${o.code || ''}</div>
                    </div>
                    <div class="text-right">
                        ${getStatusBadge(o)}
                    </div>
                </div>
                
                <div class="flex items-end justify-between">
                    <div>
                        <div class="text-xs text-gray-500 mb-1">Tổng tiền</div>
                        <div class="text-sm font-bold text-cyan-600">${formatNumber(o.total)}</div>
                    </div>
                    <div class="text-right">
                        <div class="text-xs text-gray-500 mb-1">Tạo lúc</div>
                        <div class="text-sm text-gray-700">${formatDateTime(o.created_at)}</div>
                    </div>

                </div>
            `;

            grid.appendChild(card);
        });
    }

    function loadOrders() {
        document.getElementById('order-loading').classList.remove('hidden');
        const fd = new FormData();
        fd.append('action', 'tgs_pos_list_orders');
        fd.append('nonce', nonce);
        fetch(ajaxUrl, {
            method: 'POST',
            body: fd
        }).then(r => r.json()).then(data => {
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

        fetch(ajaxUrl, {
            method: 'POST',
            body: fd
        }).then(r => r.json()).then(data => {
            document.getElementById('order-detail-loading').classList.add('hidden');

            if (data.success && data.data) {
                currentOrderDetail = data.data;
                document.getElementById('order-detail-body').innerHTML = renderReceiptContent(data.data);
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
        const printStyles = (window.TGSReceiptTemplate && typeof window.TGSReceiptTemplate.getPrintStyles === 'function') ?
            window.TGSReceiptTemplate.getPrintStyles() :
            '';
        printWindow.document.write(`
                <!DOCTYPE html>
                <html>
                <head>
                    <title>${currentOrderDetail.code || 'Hóa đơn'}</title>
                    <link href="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/css/pos-tailwind.css'); ?>" rel="stylesheet">
                    <style>
                        ${printStyles}
                    </style>
                </head>
                <body>
                    <div id="order-detail-body">
                        ${printContent}
                    </div>
                </body>
                </html>
            `);
        printWindow.document.close();
        setTimeout(() => {
            printWindow.print();
        }, 300);
    }

    // Event listeners
    document.getElementById('order-search').addEventListener('input', (e) => {
        searchQuery = e.target.value.trim();
        renderOrders();
    });

    document.getElementById('order-filter').onchange = (e) => {
        filter = e.target.value;
        renderOrders();
    };

    // Load orders on page load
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