<?php
/**
 * POS Orders Page - xem danh sách đơn POS gần đây
 */
if (!defined('ABSPATH')) exit;
$nonce = wp_create_nonce('tmd_pos_nonce');
include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-sidebar.php';
include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-layout-common.php';

tgs_pos_layout_header('POS Orders', 'orders');
?>

        <div class="flex-1 overflow-y-auto p-6">
            <div class="flex items-center justify-between mb-4">
                <h1 class="text-2xl font-bold pos-accent">Đơn POS gần đây</h1>
                <a href="<?php echo esc_url(home_url('pos')); ?>" class="text-sm text-gray-500 hover:text-gray-700">← Quay về POS</a>
            </div>

            <div class="bg-white rounded-xl shadow p-4 mb-4 flex items-center gap-3">
                <button id="order-refresh" class="pos-accent-bg text-white rounded-lg px-4 py-2">Tải danh sách</button>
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

            <div class="bg-white rounded-xl shadow overflow-hidden">
                <table class="min-w-full text-sm">
                    <thead class="bg-gray-100">
                        <tr>
                            <th class="px-3 py-2 text-left">Mã HĐ</th>
                            <th class="px-3 py-2 text-center">Trạng thái</th>
                            <th class="px-3 py-2 text-right">Tổng tiền</th>
                            <th class="px-3 py-2 text-left">Tạo lúc</th>
                        </tr>
                    </thead>
                    <tbody id="order-table"></tbody>
                </table>
                <div id="order-empty" class="text-center text-gray-400 py-4 hidden">Chưa có đơn nào</div>
            </div>
        </div>
    </div>

    <script>
        const ajaxUrl = '<?php echo admin_url('admin-ajax.php'); ?>';
        const nonce = '<?php echo esc_js($nonce); ?>';
        let orders = [];
        let filter = 'all';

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
                tr.innerHTML = `<td class="px-3 py-2 font-medium">${o.code || ''}</td>
                                <td class="px-3 py-2 text-center">${o.status || ''}${o.printed === 1 ? ' · Đã in' : ''}</td>
                                <td class="px-3 py-2 text-right">${Number(o.total||0).toLocaleString('vi-VN')}</td>
                                <td class="px-3 py-2">${o.created_at || ''}</td>`;
                tbody.appendChild(tr);
            });
        }

        function loadOrders() {
            document.getElementById('order-loading').classList.remove('hidden');
            const fd = new FormData();
            fd.append('action','tgs_pos_list_orders');
            fd.append('nonce', nonce);
            fetch(ajaxUrl,{method:'POST',body:fd}).then(r=>r.json()).then(data=>{
                document.getElementById('order-loading').classList.add('hidden');
                orders = (data.success && Array.isArray(data.data)) ? data.data : [];
                renderOrders();
            }).catch(()=>{
                document.getElementById('order-loading').classList.add('hidden');
                alert('Không tải được danh sách');
            });
        }

        document.getElementById('order-refresh').onclick = loadOrders;
        document.getElementById('order-filter').onchange = (e) => { filter = e.target.value; renderOrders(); };
        loadOrders();
    </script>
<?php tgs_pos_layout_footer(); ?>

