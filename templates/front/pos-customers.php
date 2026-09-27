<?php
/**
 * POS Customers Page - quan ly khach hang nhanh (dung TGS tables)
 */
if (!defined('ABSPATH')) {
    exit;
}

$nonce = wp_create_nonce('tmd_pos_nonce');
include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-layout-common.php';

tgs_pos_layout_header('POS Customers', 'customers');
?>

<div class="pos-page-shell">
    <div class="pos-page-topbar">
        <div class="pos-page-title-wrap">
            <h1 class="pos-page-title">Quản lý khách hàng</h1>
        </div>
        <div class="pos-page-topbar-actions pos-customers-topbar-actions flex items-center gap-2">
            <div class="pos-customers-month-stat" data-pos-excel-tools-leading="1" aria-live="polite">
                <span>Khách mới tháng này</span>
                <strong id="customers-new-this-month">-</strong>
            </div>
        </div>
    </div>

    <style>
    .pos-customers-month-stat {
        display: flex;
        align-items: baseline;
    }

    .pos-customers-month-stat {
        gap: 7px;
        margin-right: 4px;
        color: #475569;
        font-size: 13px;
        white-space: nowrap;
    }

    .pos-customers-month-stat strong {
        color: #0f172a;
        font-size: 18px;
        line-height: 1;
        font-weight: 800;
    }

    @media (max-width: 767px) {
        .pos-page-shell>.pos-page-topbar {
            flex-wrap: wrap;
        }

        .pos-customers-topbar-actions {
            width: 100%;
        }
    }
    </style>

    <?php
    tgs_pos_render_filter_table_card([
        'table_id' => 'customers-table',
        'table_class' => 'pos-table min-w-full text-sm',
        'columns' => [
            ['label' => 'Khách hàng', 'key' => 'name', 'placeholder' => 'Lọc tên'],
            ['label' => 'SĐT', 'key' => 'phone', 'placeholder' => 'Lọc SĐT'],
            ['label' => 'Tổng chi', 'key' => 'total', 'placeholder' => 'Lọc tổng chi', 'th_class' => 'pos-table-th-right'],
            ['label' => 'Số đơn', 'key' => 'orders', 'placeholder' => 'Lọc số đơn', 'th_class' => 'pos-table-th-right'],
            ['label' => 'Ngày mua lần đầu', 'key' => 'first_purchase', 'placeholder' => 'dd/mm/yyyy', 'type' => 'date'],
            ['label' => 'Email', 'key' => 'email', 'placeholder' => 'Lọc email'],
            ['label' => 'Địa chỉ', 'key' => 'address', 'placeholder' => 'Lọc địa chỉ'],
        ],
        'tbody_id' => 'customer-table-body',
        'empty_row_id' => 'cus-empty-row',
        'empty_colspan' => 7,
        'empty_text' => 'Chưa có khách hàng nào.',
    ]);
    ?>
    <div id="customers-pagination"></div>
</div>

<div id="customer-orders-modal" class="fixed inset-0 z-50 flex items-center justify-center p-4 hidden">
    <div class="fixed inset-0 bg-black bg-opacity-50" onclick="closeCustomerOrders()"></div>
    <div class="relative bg-white rounded-2xl w-full max-w-4xl max-h-[85vh] overflow-hidden flex flex-col">
        <div class="flex items-start justify-between gap-4 p-6 border-b">
            <div>
                <h3 class="text-lg font-bold" id="customer-orders-title">Lịch sử đơn hàng</h3>
                <p class="text-sm text-gray-500 mt-1" id="customer-orders-subtitle"></p>
            </div>
            <button type="button" onclick="closeCustomerOrders()"
                class="pos-btn pos-btn-secondary flex-shrink-0">
                Đóng
            </button>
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
    </div>
</div>

<?php
$tgs_order_detail_dual = true;
include TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-order-detail-modal.php';
unset($tgs_order_detail_dual);
include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-payment-history-modal.php';
$customer_receipt_template_path = TMDPOS_PLUGIN_PATH . 'assets/js/pos-receipt-template.js';
?>
<script src="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/js/pos-receipt-template.js'); ?>?ver=<?php echo esc_attr(file_exists($customer_receipt_template_path) ? filemtime($customer_receipt_template_path) : '1'); ?>"></script>

<div id="customer-order-note-modal" class="fixed inset-0 z-50 hidden items-center justify-center p-4">
    <button type="button" class="fixed inset-0 bg-black bg-opacity-40" data-customer-note-close></button>
    <div class="relative w-full max-w-md overflow-hidden rounded-xl border border-slate-300 bg-white shadow-2xl">
        <div class="flex items-center justify-between border-b border-slate-300 bg-slate-50 px-5 py-4">
            <h3 class="text-base font-bold text-slate-900">Ghi chú đơn hàng</h3>
            <button type="button" class="pos-btn pos-btn-secondary" data-customer-note-close>Đóng</button>
        </div>
        <div class="px-5 py-4">
            <p class="mb-2 text-sm text-slate-500">Số HĐ: <strong id="customer-order-note-code">-</strong></p>
            <textarea id="customer-order-note-input" rows="4"
                class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
                placeholder="Nhập ghi chú cho đơn này..."></textarea>
        </div>
        <div class="flex gap-3 border-t border-slate-300 bg-slate-50 px-5 py-4">
            <button type="button" class="pos-btn pos-btn-secondary flex-1" data-customer-note-close>Hủy</button>
            <button type="button" id="customer-order-note-save" class="pos-btn pos-btn-primary flex-1">Lưu ghi chú</button>
        </div>
    </div>
</div>

<div id="customer-return-modal" class="fixed inset-0 z-50 hidden items-center justify-center p-4">
    <button type="button" class="fixed inset-0 bg-black bg-opacity-50" data-customer-return-close></button>
    <div class="relative flex w-full max-w-lg flex-col overflow-hidden rounded-xl border border-slate-300 bg-white shadow-2xl"
        style="max-height: 90vh;">
        <div class="flex items-center justify-between border-b border-slate-300 bg-slate-50 px-5 py-4">
            <div>
                <h3 class="text-lg font-bold text-slate-900">Hoàn hàng</h3>
                <p class="text-sm text-slate-500">Chọn sản phẩm và số lượng cần hoàn</p>
            </div>
            <button type="button" class="pos-btn pos-btn-secondary" data-customer-return-close>Đóng</button>
        </div>
        <div id="customer-return-body" class="flex-1 space-y-3 overflow-y-auto px-5 py-4"></div>
        <div id="customer-return-error"
            class="mx-5 mb-2 hidden rounded-lg border border-rose-300 bg-rose-50 px-4 py-2 text-sm text-rose-700"></div>
        <div class="space-y-3 border-t border-slate-300 bg-slate-50 px-5 py-4">
            <div class="grid grid-cols-2 gap-3">
                <label class="text-sm font-medium text-slate-700">Phương thức hoàn tiền
                    <select id="customer-return-payment" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                        <option value="cash">Tiền mặt</option>
                        <option value="bank_transfer">QR VTB CT</option>
                        <option value="card">Thẻ</option>
                    </select>
                </label>
                <label class="text-sm font-medium text-slate-700">Lý do hoàn
                    <textarea id="customer-return-reason" rows="1"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        placeholder="Nhập lý do..."></textarea>
                </label>
            </div>
            <div class="flex gap-3">
                <button type="button" class="pos-btn pos-btn-secondary flex-1" data-customer-return-close>Hủy</button>
                <button type="button" id="customer-return-submit" class="pos-btn pos-btn-primary flex-1" disabled>Xác nhận hoàn</button>
            </div>
        </div>
    </div>
</div>


<script>
const nonce = '<?php echo esc_js($nonce); ?>';
const ajaxUrl = '<?php echo admin_url('admin-ajax.php'); ?>';
let customers = [];
let currentCustomer = null;
    let isCustomersLoading = false;
    let customerStatsLoaded = false;
    let currentCustomerOrderDetail = null;
    let customerReturnItems = [];
    let customerReturnSaleLedgerId = 0;
    const customerOrderDetailCache = {};
    const customerOrderStoreConfig = <?php echo wp_json_encode([
        'name' => (trim((string) get_option('tgs_shop_name', '')) !== '') ? get_option('tgs_shop_name') : get_bloginfo('name'),
        'logo' => get_option('tgs_shop_logo', ''),
        'defaultLogo' => TMDPOS_PLUGIN_URL . 'assets/images/logo.webp',
        'phone' => get_option('tgs_shop_phone', '1900636605'),
        'website' => get_option('tgs_shop_website', 'www.thegioisua.com'),
        'address' => get_option('tgs_shop_address', ''),
        'hours' => get_option('tgs_shop_hours', '7h - 21h30'),
    ]); ?>;
let customerFilterDebounce = null;
let customersPagination = {
    page: 1,
    per_page: 50,
    total_items: 0,
    total_pages: 1,
};
const columnFilters = {
    name: '',
    phone: '',
    total: '',
    orders: '',
    first_purchase: '',
    email: '',
    address: '',
};

function formatNumber(num) {
    return Number(num || 0).toLocaleString('vi-VN');
}

function formatCustomerDate(value) {
    const match = String(value || '').trim().match(/^(\d{4})-(\d{2})-(\d{2})/);
    return match ? `${match[3]}/${match[2]}/${match[1]}` : '-';
}

function formatCustomerDateTime(value) {
    return window.posFormatDateTime ? window.posFormatDateTime(value) : String(value || '-');
}

function renderCustomerStats(stats) {
    const element = document.getElementById('customers-new-this-month');
    if (!element) return;
    element.textContent = formatNumber(stats && stats.new_customers_current_month);
}

function setCustomersLoading(isLoading) {
    isCustomersLoading = !!isLoading;
    renderCustomers();
}

function renderCustomersPagination() {
    window.TGSPosPagination?.render('customers-pagination', customersPagination, loadAllCustomers);
}

function renderCustomers() {
    const tbody = document.getElementById('customer-table-body');
    if (!tbody) return;

    if (isCustomersLoading) {
        tbody.innerHTML = `
                <tr id="cus-loading-row">
                    <td colspan="7" class="py-8">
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
        tbody.innerHTML =
            '<tr id="cus-empty-row"><td colspan="7" class="text-center text-gray-400 py-8">Chưa có khách hàng nào.</td></tr>';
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
                    <td class="py-1 px-1 whitespace-nowrap">${formatCustomerDate(customer.first_purchase_at)}</td>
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
    fd.append('per_page', '50');
    fd.append('column_filters', JSON.stringify(columnFilters));
    if (!customerStatsLoaded) {
        fd.append('include_stats', '1');
    }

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
        if (payload.stats) {
            renderCustomerStats(payload.stats);
            customerStatsLoaded = true;
        }
        renderCustomers();
    }).catch(() => {
        customers = [];
        customersPagination = {
            ...customersPagination,
            page: 1,
            total_items: 0,
            total_pages: 1,
        };
        if (!customerStatsLoaded) renderCustomerStats({});
        renderCustomers();
    }).finally(() => {
        setCustomersLoading(false);
    });
}

function viewCustomerOrders(customer) {
    currentCustomer = customer;
    const modal = document.getElementById('customer-orders-modal');
    modal.classList.remove('hidden');

    document.getElementById('customer-orders-title').textContent =
        `Lịch sử đơn hàng - ${customer.name || 'Khách hàng'}`;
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
    const loyaltyPoints = Number((customerInfo && customerInfo.loyalty_points) || (currentCustomer && currentCustomer
        .loyalty_points) || 0);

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
        const promoGiftIcon = order.is_promo_split
            ? '<span class="ml-1 inline-flex align-middle text-sm" title="Phiếu khuyến mãi tách từ phiếu bán gốc" aria-label="Phiếu quà tặng">🎁</span>'
            : '';
        return `
                <tr class="border-b hover:bg-blue-50 cursor-pointer" data-order-id="${Number(order.id || 0)}"
                    tabindex="0" role="button" title="Bấm để xem chi tiết phiếu">
                    <td class="py-2 px-3"><span class="inline-flex items-center">${escapeCustomerHtml(order.code || '')}${promoGiftIcon}</span></td>
                    <td class="py-2 px-3">${formatCustomerDateTime(order.created_at)}</td>
                    <td class="py-2 px-3 text-right">${formatNumber(order.total || 0)}đ</td>
                </tr>
            `;
    }).join('');

    list.classList.remove('hidden');
}

function renderCustomerOrderRelatedTickets(detail) {
    if (window.TGSOrderDetailModal) window.TGSOrderDetailModal.renderRelated(detail);
}

function escapeCustomerHtml(value) {
    return String(value == null ? '' : value)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

function getCustomerReturnDeadline(createdAt) {
    const saleDate = new Date(String(createdAt || '').replace(' ', 'T'));
    if (Number.isNaN(saleDate.getTime())) return null;
    const deadline = new Date(saleDate.getFullYear(), saleDate.getMonth(), saleDate.getDate());
    let addedDays = 0;
    while (addedDays < 3) {
        deadline.setDate(deadline.getDate() + 1);
        // Shop bán cả tuần, kể cả Chủ nhật (0) — hạn hoàn tính đủ 7 ngày/tuần.
        if ([0, 1, 2, 3, 4, 5, 6].includes(deadline.getDay())) addedDays++;
    }
    deadline.setHours(23, 59, 59, 999);
    return deadline;
}

function updateCustomerOrderActions() {
    const returnButton = document.getElementById('detail-return-btn');
    if (!returnButton) return;
    const hasReturn = Number(currentCustomerOrderDetail?.has_return || 0) > 0;
    const deadline = currentCustomerOrderDetail
        ? getCustomerReturnDeadline(currentCustomerOrderDetail.created_at)
        : null;
    const expired = !deadline || Date.now() > deadline.getTime();
    /*
     * Đã hoàn một lần VẪN cho hoàn tiếp: đơn thường hoàn nhiều đợt (hàng chính
     * trước, mã nội bộ không lên thuế sau). Chỉ chặn khi hết hạn; còn gì để
     * hoàn nữa hay không thì bảng trong modal tự lo.
     */
    returnButton.disabled = !currentCustomerOrderDetail || expired;
    returnButton.textContent = expired ? 'Hết hạn hoàn' : (hasReturn ? 'Hoàn tiếp' : 'Hoàn hàng');
    returnButton.classList.toggle('opacity-50', returnButton.disabled);
    returnButton.classList.toggle('cursor-not-allowed', returnButton.disabled);
}

async function openCustomerOrderDetail(orderId) {
    const modal = document.getElementById('order-detail-modal');
    const loading = document.getElementById('order-detail-loading');
    const body = document.getElementById('order-detail-body');
    const record = document.getElementById('order-detail-record');
    const dualContent = document.getElementById('order-detail-dual-content');
    const title = document.getElementById('order-detail-title');
    if (!modal || !loading || !body || orderId <= 0) return;

    modal.classList.remove('hidden');
    modal.classList.add('flex');
    if (window.TGSOrderDetailModal?.resetPanes) window.TGSOrderDetailModal.resetPanes();
    title.textContent = record ? 'Hóa đơn và chi tiết phiếu' : 'Chi tiết phiếu bán hàng';
    loading.textContent = 'Đang tải chi tiết...';
    loading.classList.remove('hidden', 'text-rose-600');
    body.classList.add('hidden');
    body.innerHTML = '';
    if (record) {
        record.classList.add('hidden');
        record.innerHTML = '';
    }
    if (dualContent) dualContent.classList.add('hidden');
    renderCustomerOrderRelatedTickets(null);
    currentCustomerOrderDetail = null;
    updateCustomerOrderActions();

    try {
        // Luôn tải mới: bill có thể vừa bị sửa dòng hàng ở màn báo cáo VAT (bc-tk).
        let detail = null;
        if (!detail) {
            const fd = new FormData();
            fd.append('action', 'tgs_pos_get_order_detail');
            fd.append('nonce', nonce);
            fd.append('order_id', String(orderId));
            const response = await fetch(ajaxUrl, { method: 'POST', body: fd });
            const result = await response.json();
            if (!result.success || !result.data) {
                throw new Error(result.data?.message || 'Không tải được chi tiết phiếu.');
            }
            detail = result.data;
            customerOrderDetailCache[orderId] = detail;
        }

        if (!window.TGSReceiptTemplate || typeof window.TGSReceiptTemplate.generate !== 'function') {
            throw new Error('Không tải được mẫu phiếu bán hàng.');
        }
        title.textContent = `${record ? 'Hóa đơn và chi tiết phiếu' : 'Chi tiết phiếu bán hàng'}${detail.code ? ` · ${detail.code}` : ''}`;
        currentCustomerOrderDetail = detail;
        body.innerHTML = window.TGSReceiptTemplate.generate(detail, customerOrderStoreConfig);
        if (record && window.TGSOrderDetailModal?.renderRecord) {
            record.innerHTML = window.TGSOrderDetailModal.renderRecord(detail);
            record.classList.remove('hidden');
        }
        if (dualContent) dualContent.classList.remove('hidden');
        renderCustomerOrderRelatedTickets(detail);
        updateCustomerOrderActions();
        loading.classList.add('hidden');
        body.classList.remove('hidden');
    } catch (error) {
        loading.textContent = error.message || 'Không tải được chi tiết phiếu.';
        loading.classList.add('text-rose-600');
    }
}

function closeOrderDetail() {
    const modal = document.getElementById('order-detail-modal');
    if (!modal) return;
    modal.classList.add('hidden');
    modal.classList.remove('flex');
    renderCustomerOrderRelatedTickets(null);
    currentCustomerOrderDetail = null;
    updateCustomerOrderActions();
}

function reprintCustomerOrder() {
    if (!currentCustomerOrderDetail || !window.TGSReceiptTemplate) return;
    const content = window.TGSReceiptTemplate.generate(currentCustomerOrderDetail, customerOrderStoreConfig);
    window.TGSReceiptTemplate.printHtmlContent(content, {
        title: currentCustomerOrderDetail.code || 'Hóa đơn',
    }).then((didPrint) => {
        if (!didPrint) alert('Trình duyệt đang chặn cửa sổ in. Hãy cho phép popup rồi thử lại.');
    });
}

function openCustomerOrderNote() {
    if (!currentCustomerOrderDetail) return;
    document.getElementById('customer-order-note-code').textContent = currentCustomerOrderDetail.code || '-';
    document.getElementById('customer-order-note-input').value = currentCustomerOrderDetail.order_note || '';
    const modal = document.getElementById('customer-order-note-modal');
    modal.classList.remove('hidden');
    modal.classList.add('flex');
    document.getElementById('customer-order-note-input').focus();
}

function closeCustomerOrderNote() {
    const modal = document.getElementById('customer-order-note-modal');
    modal.classList.add('hidden');
    modal.classList.remove('flex');
}

async function saveCustomerOrderNote() {
    if (!currentCustomerOrderDetail) return;
    const saveButton = document.getElementById('customer-order-note-save');
    saveButton.disabled = true;
    saveButton.textContent = 'Đang lưu...';
    try {
        const fd = new FormData();
        fd.append('action', 'tgs_pos_update_order_note');
        fd.append('nonce', nonce);
        fd.append('ledger_id', String(currentCustomerOrderDetail.id || 0));
        fd.append('order_note', document.getElementById('customer-order-note-input').value || '');
        const response = await fetch(ajaxUrl, { method: 'POST', body: fd });
        const result = await response.json();
        if (!result.success) throw new Error(result.data?.message || 'Không lưu được ghi chú.');
        currentCustomerOrderDetail.order_note = String(result.data?.order_note || '');
        customerOrderDetailCache[currentCustomerOrderDetail.id] = currentCustomerOrderDetail;
        document.getElementById('order-detail-body').innerHTML = window.TGSReceiptTemplate.generate(
            currentCustomerOrderDetail,
            customerOrderStoreConfig
        );
        const record = document.getElementById('order-detail-record');
        if (record && window.TGSOrderDetailModal?.renderRecord) {
            record.innerHTML = window.TGSOrderDetailModal.renderRecord(currentCustomerOrderDetail);
        }
        closeCustomerOrderNote();
    } catch (error) {
        alert(error.message || 'Không lưu được ghi chú.');
    } finally {
        saveButton.disabled = false;
        saveButton.textContent = 'Lưu ghi chú';
    }
}

function renderCustomerReturnItems(items) {
    if (!items.length) return '<p class="py-4 text-center text-sm text-slate-500">Không có sản phẩm nào.</p>';
    return items.map((item, index) => {
        const remaining = Number(item.remaining_qty || 0);
        return `<div class="rounded-lg border border-slate-300 p-3 ${remaining <= 0 ? 'opacity-50' : ''}">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <div class="truncate text-sm font-medium text-slate-900">${escapeCustomerHtml(item.product_name || 'Sản phẩm')}</div>
                    <div class="text-sm text-slate-500">Bán: ${formatNumber(item.sold_qty)} | Đã hoàn: ${formatNumber(item.returned_qty)} | Còn lại: <strong>${formatNumber(remaining)}</strong></div>
                </div>
                <label class="text-sm text-slate-500">Số lượng hoàn
                    <input type="number" min="0" max="${remaining}" value="0" data-customer-return-index="${index}"
                        class="mt-1 block w-24 rounded-lg border border-slate-300 px-2 py-2 text-right text-sm"
                        ${remaining <= 0 ? 'disabled' : ''}>
                </label>
            </div>
        </div>`;
    }).join('');
}

function closeCustomerReturnModal() {
    const modal = document.getElementById('customer-return-modal');
    modal.classList.add('hidden');
    modal.classList.remove('flex');
    customerReturnItems = [];
    customerReturnSaleLedgerId = 0;
}

async function openCustomerReturnModal() {
    const returnButton = document.getElementById('detail-return-btn');
    if (!currentCustomerOrderDetail || returnButton?.disabled) return;
    const detail = currentCustomerOrderDetail;
    customerReturnSaleLedgerId = Number(detail.id || 0);
    const modal = document.getElementById('customer-return-modal');
    const body = document.getElementById('customer-return-body');
    const errorBox = document.getElementById('customer-return-error');
    const submitButton = document.getElementById('customer-return-submit');
    closeOrderDetail();
    errorBox.classList.add('hidden');
    body.innerHTML = '<p class="py-6 text-center text-slate-500">Đang tải dữ liệu...</p>';
    submitButton.disabled = true;
    modal.classList.remove('hidden');
    modal.classList.add('flex');

    try {
        const fd = new FormData();
        fd.append('action', 'tgs_pos_prepare_return_order');
        fd.append('nonce', nonce);
        fd.append('blog_id', '<?php echo esc_js((string) get_current_blog_id()); ?>');
        fd.append('sale_ledger_id', String(customerReturnSaleLedgerId));
        fd.append('mode', 'plain'); // hoàn thường — máy chủ chặn chức vụ Nhân viên
        const response = await fetch(ajaxUrl, { method: 'POST', body: fd });
        const result = await response.json();
        if (!result.success) throw new Error(result.data?.message || 'Không tải được dữ liệu đơn.');
        customerReturnItems = Array.isArray(result.data?.items) ? result.data.items : [];
        body.innerHTML = renderCustomerReturnItems(customerReturnItems);
        submitButton.disabled = customerReturnItems.every((item) => Number(item.remaining_qty || 0) <= 0);
    } catch (error) {
        body.innerHTML = '';
        errorBox.textContent = error.message || 'Không tải được dữ liệu đơn.';
        errorBox.classList.remove('hidden');
    }
}

async function submitCustomerReturn() {
    const errorBox = document.getElementById('customer-return-error');
    const submitButton = document.getElementById('customer-return-submit');
    const selected = [];
    customerReturnItems.forEach((item, index) => {
        const input = document.querySelector(`[data-customer-return-index="${index}"]`);
        const quantity = input ? parseInt(input.value || '0', 10) : 0;
        if (quantity <= 0) return;
        selected.push({
            source_item_id: item.source_item_id,
            local_product_name_id: item.local_product_name_id,
            return_qty: quantity,
            price: item.price || 0,
            is_tracking: item.is_tracking || 0,
            lot_ids_to_return: [],
        });
    });
    if (!selected.length) {
        errorBox.textContent = 'Vui lòng nhập số lượng hoàn cho ít nhất một sản phẩm.';
        errorBox.classList.remove('hidden');
        return;
    }

    submitButton.disabled = true;
    submitButton.textContent = 'Đang xử lý...';
    try {
        const fd = new FormData();
        fd.append('action', 'tgs_pos_commit_return_order');
        fd.append('nonce', nonce);
        fd.append('blog_id', '<?php echo esc_js((string) get_current_blog_id()); ?>');
        fd.append('sale_ledger_id', String(customerReturnSaleLedgerId));
        fd.append('return_items', JSON.stringify(selected));
        fd.append('reason', document.getElementById('customer-return-reason').value.trim());
        fd.append('payment_method', document.getElementById('customer-return-payment').value || 'cash');
        fd.append('idempotency_key', `ret_${customerReturnSaleLedgerId}_${Date.now()}`);
        const response = await fetch(ajaxUrl, { method: 'POST', body: fd });
        const result = await response.json();
        if (!result.success) throw new Error(result.data?.message || 'Hoàn hàng thất bại.');
        delete customerOrderDetailCache[customerReturnSaleLedgerId];
        closeCustomerReturnModal();
        const taxAdjustment = result.data?.tax_adjustment || { status: 'not_required' };
        const taxStatus = taxAdjustment.status || 'not_required';
        const message = result.data?.message || 'Đã hoàn hàng thành công.';
        // Thuế gửi sau ở màn Gửi thuế — xem giải thích đầy đủ trong pos-orders.php
        alert(message + "\n\n" + ((taxStatus === "error" || taxStatus === "blocked")
            ? "Hoá đơn điều chỉnh CHƯA gửi được — vào màn Gửi thuế để xem lý do và gửi lại. Kho và tiền đã hoàn xong."
            : "Hoá đơn điều chỉnh đã được xếp hàng — vào màn Gửi thuế để gửi khi rảnh. Kho và tiền đã hoàn xong."));
        if (currentCustomer) viewCustomerOrders(currentCustomer);
    } catch (error) {
        errorBox.textContent = error.message || 'Hoàn hàng thất bại.';
        errorBox.classList.remove('hidden');
    } finally {
        submitButton.disabled = false;
        submitButton.textContent = 'Xác nhận hoàn';
    }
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

document.getElementById('customer-orders-table-body').addEventListener('click', (event) => {
    const row = event.target.closest('tr[data-order-id]');
    if (!row) return;
    openCustomerOrderDetail(Number(row.getAttribute('data-order-id') || 0));
});

document.getElementById('customer-orders-table-body').addEventListener('keydown', (event) => {
    if (event.key !== 'Enter' && event.key !== ' ') return;
    const row = event.target.closest('tr[data-order-id]');
    if (!row) return;
    event.preventDefault();
    openCustomerOrderDetail(Number(row.getAttribute('data-order-id') || 0));
});

document.querySelectorAll('[data-order-detail-close]').forEach((button) => {
    button.addEventListener('click', closeOrderDetail);
});
document.querySelectorAll('[data-order-pane-toggle]').forEach((button) => {
    button.addEventListener('click', () => {
        if (window.TGSOrderDetailModal?.togglePane) {
            window.TGSOrderDetailModal.togglePane(button.getAttribute('data-order-pane-toggle'));
        }
    });
});

document.getElementById('reprint-btn')?.addEventListener('click', reprintCustomerOrder);
document.getElementById('detail-payments-btn')?.addEventListener('click', () => {
    if (!currentCustomerOrderDetail || typeof window.tgsOpenPaymentHistory !== 'function') return;
    window.tgsOpenPaymentHistory(Number(currentCustomerOrderDetail.id || 0));
});
document.getElementById('detail-note-btn')?.addEventListener('click', openCustomerOrderNote);
document.getElementById('detail-return-btn')?.addEventListener('click', openCustomerReturnModal);
document.getElementById('customer-order-note-save')?.addEventListener('click', saveCustomerOrderNote);
document.getElementById('customer-return-submit')?.addEventListener('click', submitCustomerReturn);
document.querySelectorAll('[data-customer-note-close]').forEach((button) => {
    button.addEventListener('click', closeCustomerOrderNote);
});
document.querySelectorAll('[data-customer-return-close]').forEach((button) => {
    button.addEventListener('click', closeCustomerReturnModal);
});

const customersTable = document.getElementById('customers-table');
if (customersTable) customersTable.dataset.excelServer = 'true';
customersTable?.addEventListener('pos:excel-export-all', function(event) {
    event.detail.handled = true;
    (async () => {
        const rows = await window.TGSPosPagination.collectAll(async (page) => {
            const fd = new FormData();
            fd.append('action', 'tgs_pos_search_customer');
            fd.append('query', '');
            fd.append('nonce', nonce);
            fd.append('get_all', '1');
            fd.append('page', String(page));
            fd.append('per_page', '50');
            fd.append('column_filters', JSON.stringify(columnFilters));
            const response = await fetch(ajaxUrl, { method: 'POST', body: fd });
            const json = await response.json();
            if (!json?.success) throw new Error(json?.data?.message || 'Không lấy được dữ liệu khách hàng.');
            return { rows: json.data?.items || [], pagination: json.data?.pagination || {} };
        }, event.detail.onProgress);
        event.detail.resolve(rows.map((customer, index) => [
            index + 1,
            customer.name || 'Khách hàng',
            customer.phone || '-',
            `${formatNumber(customer.total_spent || 0)}đ`,
            formatNumber(customer.order_count || 0),
            formatCustomerDate(customer.first_purchase_at),
            customer.email || '-',
            customer.address || '-',
        ]));
    })().catch(event.detail.reject);
});

document.addEventListener('DOMContentLoaded', () => loadAllCustomers(1));
</script>
<?php tgs_pos_layout_footer(); ?>
