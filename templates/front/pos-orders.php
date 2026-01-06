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
        <h1 class="text-xl font-bold pos-accent">Đơn POS gần đây</h1>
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

<!-- Order Detail Modal -->
<div id="order-detail-modal" class="fixed inset-0 z-50 flex items-center justify-center p-4 hidden">
    <div class="fixed inset-0 bg-black bg-opacity-50" onclick="closeOrderDetail()"></div>
    <div class="relative bg-white rounded-2xl w-full max-w-sm max-h-[85vh] overflow-hidden flex flex-col">
        <div id="order-detail-content" class="p-6 text-sm overflow-y-auto flex-1">
            <!-- Loading -->
            <div id="order-detail-loading" class="text-center text-gray-500 py-8">
                <div class="spinner mx-auto mb-2"></div>
                <span>Đang tải chi tiết...</span>
            </div>
            <!-- Content will be injected here -->
            <div id="order-detail-body" class="hidden"></div>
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
</style>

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
        document.getElementById('order-detail-modal').classList.remove('hidden');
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
                renderOrderDetail(data.data);
                document.getElementById('order-detail-body').classList.remove('hidden');
            } else {
                document.getElementById('order-detail-body').innerHTML = '<p class="text-center text-red-500 py-4">Không tải được chi tiết đơn hàng</p>';
                document.getElementById('order-detail-body').classList.remove('hidden');
            }
        }).catch(() => {
            document.getElementById('order-detail-loading').classList.add('hidden');
            document.getElementById('order-detail-body').innerHTML = '<p class="text-center text-red-500 py-4">Lỗi kết nối</p>';
            document.getElementById('order-detail-body').classList.remove('hidden');
        });
    }

    function renderOrderDetail(order) {
        const receiptNo = order.code || '';
        const receiptDate = order.created_at || '';
        const customerName = order.customer_name || 'Khách lẻ';
        const customerPhone = order.customer_phone || '';
        const items = order.items || [];
        const total = order.total || 0;

        let itemsHtml = '';
        items.forEach(item => {
            let lotDetailsHtml = '';
            if (item.lot_details && item.lot_details.length > 0) {
                item.lot_details.forEach(lot => {
                    lotDetailsHtml += `<div class="text-xs text-gray-500 font-mono">${lot.barcode || ''}${lot.exp_date ? ' - HSD: ' + lot.exp_date : ''}</div>`;
                });
            } else if (item.lot_barcodes && item.lot_barcodes.length > 0) {
                item.lot_barcodes.forEach(code => {
                    lotDetailsHtml += `<div class="text-xs text-gray-500 font-mono">${code}</div>`;
                });
            }

            itemsHtml += `<tr class="border-b border-dashed">
                    <td class="p-2">
                        <div class="font-medium">${item.name || ''}</div>
                        ${lotDetailsHtml ? '<div class="mt-1 space-y-0.5">' + lotDetailsHtml + '</div>' : ''}
                    </td>
                    <td class="text-center p-2">${item.qty || 0}</td>
                    <td class="text-right p-2 font-medium">${formatNumber((item.qty || 0) * (item.price || 0))}</td>
                </tr>`;
        });

        const qrUrl = `https://api.qrserver.com/v1/create-qr-code/?size=100x100&data=${encodeURIComponent(receiptNo)}`;

        document.getElementById('order-detail-body').innerHTML = `
                <div class="text-center mb-4">
                    <h3 class="text-lg font-bold">HÓA ĐƠN BÁN HÀNG</h3>
                    <p class="text-xs text-gray-500">Số HĐ: ${receiptNo}</p>
                    <p class="text-xs text-gray-500">${receiptDate}</p>
                    <div class="mt-3">
                        <img src="${qrUrl}" alt="QR Code" class="mx-auto w-24 h-24" />
                        <p class="text-xs text-gray-400 mt-1">Quét mã để tra cứu</p>
                    </div>
                </div>

                <div class="mb-4 text-xs">
                    <p>Khách hàng: ${customerName}</p>
                    ${customerPhone ? '<p>SĐT: ' + customerPhone + '</p>' : ''}
                </div>

                <hr class="border-dashed m-0">

                <table class="w-full text-xs mb-3">
                    <thead>
                        <tr class="border-b">
                            <th class="text-left py-2">Đơn giá</th>
                            <th class="text-center py-2">SL</th>
                            <th class="text-right py-2">Thành tiền</th>
                        </tr>
                    </thead>
                    <tbody>${itemsHtml}</tbody>
                </table>

                <div class="space-y-1 text-sm">
                    <div class="flex justify-between font-bold text-base">
                        <span>Tổng thanh toán:</span>
                        <span>${formatNumber(total)}</span>
                    </div>
                </div>

                <div class="text-center mt-6 text-xs text-gray-500">
                    <p class="italic">Cảm ơn và hẹn gặp lại!</p>
                </div>
            `;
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
                    <style>
                        * { margin: 0; padding: 0; box-sizing: border-box; }
                        body { 
                            font-family: 'Segoe UI', Arial, sans-serif; 
                            padding: 15px; 
                            font-size: 12px;
                            max-width: 80mm;
                            margin: 0 auto;
                        }
                        table { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
                        th { text-align: left; padding: 6px 4px; border-bottom: 1px solid #333; }
                        td { padding: 6px 4px; vertical-align: top; }
                        .text-center { text-align: center; }
                        .text-right { text-align: right; }
                        .text-left { text-align: left; }
                        .font-bold { font-weight: bold; }
                        .font-medium { font-weight: 500; }
                        .text-lg { font-size: 16px; }
                        .text-xs { font-size: 10px; }
                        .text-sm { font-size: 11px; }
                        .text-gray-500 { color: #666; }
                        .text-gray-400 { color: #999; }
                        .mb-4 { margin-bottom: 16px; }
                        .mb-3 { margin-bottom: 12px; }
                        .mt-6 { margin-top: 24px; }
                        .mt-3 { margin-top: 12px; }
                        .mt-1 { margin-top: 4px; }
                        .p-2 { padding: 8px; }
                        hr { border: none; border-top: 1px dashed #ccc; margin: 8px 0; }
                        .border-b { border-bottom: 1px solid #eee; }
                        .border-dashed { border-style: dashed !important; }
                        img { max-width: 100px; height: auto; display: block; margin: 0 auto; }
                        .space-y-1 > * + * { margin-top: 4px; }
                        .space-y-0\\.5 > * + * { margin-top: 2px; }
                        .flex { display: flex; }
                        .justify-between { justify-content: space-between; }
                        .italic { font-style: italic; }
                        .font-mono { font-family: 'Courier New', monospace; font-size: 9px; }
                        @media print {
                            body { padding: 0; }
                        }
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
</script>
<?php tgs_pos_layout_footer(); ?>