<?php
/**
 * POS Orders Page - bảng đơn hàng đơn giản
 */
if (!defined('ABSPATH')) {
    exit;
}

$nonce = wp_create_nonce('tmd_pos_nonce');
include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-layout-common.php';

tgs_pos_layout_header('POS Orders', 'orders');
?>

<div class="flex-1 overflow-y-auto p-6">
    <div class="flex items-center justify-between mb-4">
        <div class="flex items-center gap-3">
            <h1 class="text-xl font-bold pos-accent mb-0">Lịch sử đơn hàng</h1>
        </div>
    </div>

    <?php
    tgs_pos_render_date_filter_card([
        'start_id'   => 'order-start-date',
        'end_id'     => 'order-end-date',
        'apply_id'   => 'order-apply-date',
        'reset_id'   => 'order-reset-date',
    ]);
    ?>

    <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4">
        <div class="overflow-x-auto pos-table-scroll-frame">
            <table class="min-w-full text-sm" id="orders-table">
                <thead>
                    <tr class="text-left text-gray-600 border-b">
                        <th class="py-2 px-2 text-center">STT</th>
                        <th class="py-2 px-2">Mã đơn</th>
                        <th class="py-2 px-2">Khách hàng</th>
                        <th class="py-2 px-2">SĐT</th>
                        <!-- data-type="text": đây là HÌNH THỨC thanh toán, không phải
                             số tiền. Khai rõ để lưới không đoán nhầm sang cột tiền
                             rồi lọc theo kiểu số. -->
                        <th class="py-2 px-2" data-type="text">Thanh toán</th>
                        <th class="py-2 px-2 text-right">Tổng tiền</th>
                        <!-- Tiền THẬT đã thu (cộng mọi phiếu thu) và phần còn thiếu.
                             Trước đây phiếu thu luôn ghi bằng tổng đơn nên hai cột
                             này vô nghĩa; nay phiếu thu ghi đúng tiền vào két. -->
                        <th class="py-2 px-2 text-right">Đã thu</th>
                        <th class="py-2 px-2 text-right">Còn nợ</th>
                        <th class="py-2 px-2 text-right">Số món</th>
                        <th class="py-2 px-2">Ngày tạo</th>
                        <th class="py-2 px-2">Ghi chú</th>
                    </tr>
                    <tr class="border-b">
                        <th class="py-2 px-2"></th>
                        <th class="py-2 px-2"><input type="text" data-col-filter="code" class="column-filter"
                                placeholder="Lọc mã"></th>
                        <th class="py-2 px-2"><input type="text" data-col-filter="customer" class="column-filter"
                                placeholder="Lọc khách"></th>
                        <th class="py-2 px-2"><input type="text" data-col-filter="phone" class="column-filter"
                                placeholder="Lọc SĐT"></th>
                        <!-- Hình thức thanh toán chỉ quanh đi quẩn lại vài loại nên
                             cho CHỌN thay vì gõ: gõ tay vừa chậm vừa dễ sai dấu.
                             Danh sách do JS đổ vào theo đúng các hình thức đang có
                             trong khoảng ngày đang xem. -->
                        <th class="py-2 px-2"><select data-col-filter="payment" class="column-filter"
                                id="order-filter-payment" aria-label="Lọc theo hình thức thanh toán">
                                <option value="">Tất cả</option>
                            </select></th>
                        <th class="py-2 px-2"><input type="text" data-col-filter="total" class="column-filter"
                                placeholder="Lọc tiền"></th>
                        <th class="py-2 px-2"></th>
                        <th class="py-2 px-2"></th>
                        <th class="py-2 px-2"><input type="text" data-col-filter="items" class="column-filter"
                                placeholder="Lọc số món"></th>
                        <th class="py-2 px-2"><input type="text" data-col-filter="created" class="column-filter"
                                placeholder="Lọc ngày"></th>
                        <th class="py-2 px-2"><input type="text" data-col-filter="note" class="column-filter"
                                placeholder="Lọc ghi chú"></th>
                    </tr>
                </thead>
                <tbody id="order-table-body">
                    <tr id="order-empty-row">
                        <td colspan="11" class="text-center text-gray-400 py-8">Chưa có đơn hàng nào.</td>
                    </tr>
                </tbody>
                <tfoot id="orders-table-footer" class="sticky bottom-0 z-20 border-t-2 border-gray-200 bg-gray-50">
                    <tr class="text-sm font-semibold text-gray-700">
                        <td class="py-2 px-2 text-center" id="orders-footer-count">0</td>
                        <td colspan="4" class="py-2 px-2"></td>
                        <td class="py-2 px-2 text-right" id="orders-footer-total">0đ</td>
                        <td class="py-2 px-2 text-right" id="orders-footer-paid">0đ</td>
                        <td class="py-2 px-2 text-right" id="orders-footer-debt">0đ</td>
                        <td class="py-2 px-2 text-right" id="orders-footer-items">0</td>
                        <td colspan="2" class="py-2 px-2"></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
</div>

<div id="order-detail-modal" class="fixed inset-0 z-50 items-center justify-center p-4 hidden">
    <div class="fixed inset-0 bg-black bg-opacity-50" onclick="closeOrderDetail()"></div>
    <div class="relative bg-white rounded-2xl w-full max-w-lg max-h-[85vh] overflow-hidden flex flex-col">
        <div id="order-detail-content" class="overflow-y-auto flex-1">
            <div id="order-detail-loading" class="text-center text-gray-500 py-8">
                <div class="spinner mx-auto mb-2"></div>
                <span>Đang tải chi tiết...</span>
            </div>
            <!-- Nhắc phiếu liên quan ngay trên bill: nhân viên hay bấm Hoàn hàng
                 thẳng từ màn này, phải biết đơn còn phiếu tách mã Z hay không. -->
            <div id="order-detail-related"
                class="hidden mx-4 mt-3 rounded-lg border border-purple-300 bg-purple-50 px-3 py-2 text-xs text-purple-900"></div>
            <div id="order-detail-body" class="hidden"></div>
        </div>

        <div class="p-4 bg-gray-50 border-t flex gap-3">
            <button onclick="reprintOrder()" id="reprint-btn"
                class="flex-1 py-3 bg-cyan-500 rounded-xl text-sm font-medium text-white hover:bg-cyan-600">
                In lại
            </button>
            <button onclick="markCurrentOrderPrinted()" id="mark-printed-btn"
                class="flex-1 py-3 bg-amber-500 rounded-xl text-sm font-medium text-white hover:bg-amber-600 hidden">
                Đánh dấu đã in
            </button>
            <button onclick="tgsOpenPaymentHistory(Number((currentOrderDetail && currentOrderDetail.id) || 0))"
                id="detail-payments-btn"
                class="flex-1 py-3 bg-indigo-500 rounded-xl text-sm font-medium text-white hover:bg-indigo-600">
                Lịch sử thanh toán
            </button>
            <button onclick="openOrderNoteFromDetail()" id="detail-note-btn"
                class="flex-1 py-3 bg-slate-500 rounded-xl text-sm font-medium text-white hover:bg-slate-600">
                Ghi chú
            </button>
            <button onclick="openReturnModalFromDetail()" id="detail-return-btn"
                class="flex-1 py-3 bg-rose-500 rounded-xl text-sm font-medium text-white hover:bg-rose-600">
                Hoàn hàng
            </button>
            <button onclick="closeOrderDetail()"
                class="flex-1 py-3 border border-gray-300 rounded-xl text-sm font-medium text-gray-700 hover:bg-gray-100">
                Đóng
            </button>
        </div>
    </div>
</div>

<div id="return-modal" class="fixed inset-0 z-50 items-center justify-center p-4 hidden">
    <div class="fixed inset-0 bg-black bg-opacity-50" onclick="closeReturnModal()"></div>
    <div class="relative bg-white rounded-2xl w-full max-w-lg max-h-[90vh] flex flex-col overflow-hidden shadow-2xl">
        <div class="px-5 py-4 border-b border-gray-200 flex items-center justify-between">
            <div>
                <h3 class="text-lg font-bold text-gray-900">Hoàn hàng</h3>
                <p class="text-xs text-gray-500 mt-0.5">Chọn sản phẩm và số lượng cần hoàn</p>
            </div>
            <button type="button" onclick="closeReturnModal()"
                class="w-9 h-9 rounded-full hover:bg-gray-100 text-gray-500 text-xl leading-none">✕</button>
        </div>

        <!-- Gợi ý phiếu liên quan: đơn có tách bill mã Z thì hoàn một phiếu
             thường chưa đủ. Chỉ NHẮC, nhân viên tự mở phiếu kia thao tác. -->
        <div id="return-modal-related"
            class="hidden mx-5 mt-3 rounded-lg border border-purple-300 bg-purple-50 px-3 py-2 text-xs text-purple-900"></div>

        <div id="return-modal-body" class="flex-1 overflow-y-auto px-5 py-4 space-y-3"></div>

        <div id="return-modal-error"
            class="hidden mx-5 mb-2 px-4 py-2 bg-red-50 border border-red-200 rounded-lg text-sm text-red-700"></div>

        <div class="px-5 pb-5 pt-3 border-t border-gray-100 space-y-3">
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Phương thức hoàn tiền</label>
                    <select id="return-payment-method"
                        class="w-full border border-gray-300 rounded-lg text-sm px-3 py-2 h-10 focus:outline-none focus:ring-2 focus:ring-rose-400 bg-white">
                        <option value="cash">Tiền mặt</option>
                        <option value="bank_transfer">Chuyển khoản</option>
                        <option value="card">Thẻ</option>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Lý do hoàn <span
                            class="text-gray-400 font-normal">(tùy chọn)</span></label>
                    <textarea id="return-reason" rows="1"
                        class="w-full border border-gray-300 rounded-lg text-sm px-3 py-2 focus:outline-none focus:ring-2 focus:ring-rose-400"
                        placeholder="Nhập lý do..."></textarea>
                </div>
            </div>
            <div class="flex gap-3">
                <button type="button" onclick="closeReturnModal()"
                    class="flex-1 h-11 border border-gray-300 rounded-xl text-sm font-medium text-gray-700 hover:bg-gray-50">
                    Hủy
                </button>
                <button type="button" id="return-submit-btn" onclick="submitReturn()" disabled
                    class="flex-1 h-11 bg-rose-500 rounded-xl text-sm font-medium text-white hover:bg-rose-600 disabled:opacity-50 disabled:cursor-not-allowed">
                    Xác nhận hoàn
                </button>
            </div>
        </div>
    </div>
</div>

<?php include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-payment-history-modal.php'; ?>

<div id="order-note-modal" class="fixed inset-0 z-50 items-center justify-center p-4 hidden">
    <div class="fixed inset-0 bg-black bg-opacity-40" onclick="closeOrderNoteModal()"></div>
    <div class="relative w-full max-w-md rounded-2xl bg-white shadow-2xl border border-gray-200 overflow-hidden">
        <div class="px-5 py-4 border-b border-gray-100 flex items-center justify-between">
            <h3 class="text-base font-bold text-gray-900 mb-0">Ghi chú đơn hàng</h3>
            <button type="button" onclick="closeOrderNoteModal()"
                class="w-8 h-8 rounded-full hover:bg-gray-100 text-gray-500 text-lg leading-none">×</button>
        </div>
        <div class="px-5 py-4">
            <p class="text-xs text-gray-500 mb-2">Số HĐ: <span id="order-note-modal-code"
                    class="font-semibold text-gray-700">—</span></p>
            <textarea id="order-note-modal-input" rows="4"
                class="w-full border border-gray-300 rounded-xl px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-cyan-400"
                placeholder="Nhập ghi chú cho đơn này..."></textarea>
            <p class="text-xs text-gray-400 mt-2 mb-0">Để trống rồi bấm Lưu nếu muốn xóa ghi chú.</p>
        </div>
        <div class="px-5 py-4 bg-gray-50 border-t border-gray-100 flex gap-3">
            <button type="button" onclick="closeOrderNoteModal()" id="order-note-cancel-btn"
                class="flex-1 py-2.5 border border-gray-300 rounded-xl text-sm font-medium text-gray-700 hover:bg-gray-100 disabled:opacity-50">
                Hủy
            </button>
            <button type="button" onclick="saveOrderNote()" id="order-note-save-btn"
                class="flex-1 py-2.5 bg-cyan-500 rounded-xl text-sm font-bold text-white hover:bg-cyan-600 disabled:opacity-50">
                Lưu ghi chú
            </button>
        </div>
    </div>
</div>


<style>
.pos-accent,
.text-cyan-600,
.text-cyan-700 {
    color: var(--pos-accent) !important;
}

.bg-cyan-500,
.bg-cyan-600 {
    background-color: var(--pos-accent) !important;
}

.focus\:ring-cyan-400:focus {
    border-color: var(--pos-accent) !important;
    box-shadow: 0 0 0 2px color-mix(in srgb, var(--pos-accent) 22%, transparent) !important;
}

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

/* Ô lọc dạng chọn: cùng khuôn với ô gõ, chỉ thêm con trỏ tay và chừa chỗ cho
   mũi tên của trình duyệt để chữ không bị mũi tên đè lên. */
select.column-filter {
    cursor: pointer;
    padding-right: 4px;
}

.column-filter:focus {
    border-color: var(--pos-accent);
    box-shadow: 0 0 0 2px color-mix(in srgb, var(--pos-accent) 20%, transparent);
    background: #fff;
}

/* ── CẢNH BÁO CÒN NỢ ─────────────────────────────────────────────────────
   Chọn ID + class để chắc chắn thắng luật `#orders-table td { color: … }`
   ngay bên dưới; luật đó có ID nên class Tailwind không bao giờ đè nổi. */
#orders-table td.order-debt--short {
    color: #b91c1c !important;
    font-weight: 700;
    background: #fef2f2 !important;
}

#orders-table td.order-debt--extra {
    color: #15803d !important;
    font-weight: 600;
    background: #f0fdf4 !important;
}

#orders-table td.order-debt--zero {
    color: #9ca3af !important;
}

/* Dòng tổng ở chân bảng có nền riêng nên phải khai lại, nếu không ô tổng
   "còn nợ" lại xám trong khi từng dòng đã đỏ. */
#orders-table tfoot td.order-debt--short {
    color: #b91c1c !important;
    font-weight: 700;
}

#orders-table tfoot td.order-debt--extra {
    color: #15803d !important;
    font-weight: 700;
}

#orders-table th,
#orders-table td {
    font-size: 13px;
    font-weight: 500;
    color: #4b5563;
}

#orders-table thead th {
    color: #4b5563;
}

.order-note-cell {
    max-width: 220px;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.order-page-toast {
    position: fixed;
    left: 50%;
    bottom: 32px;
    z-index: 90;
    transform: translate(-50%, 16px);
    max-width: min(90vw, 420px);
    padding: 12px 20px;
    border-radius: 12px;
    background: #059669;
    color: #fff;
    font-size: 14px;
    font-weight: 600;
    box-shadow: 0 12px 32px rgba(15, 23, 42, 0.24);
    opacity: 0;
    pointer-events: none;
    transition: opacity 0.18s ease, transform 0.18s ease;
}

.order-page-toast.is-error {
    background: #dc2626;
}

.order-page-toast.is-visible {
    opacity: 1;
    transform: translate(-50%, 0);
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
    top: 29px;
    z-index: 29;
    background: #fff;
}

.pos-table-scroll-frame tfoot {
    position: sticky;
    bottom: 0;
    z-index: 28;
}

.pos-table-scroll-frame tfoot td {
    background: #f9fafb;
    box-shadow: 0 -1px 0 #e5e7eb;
}

</style>

<?php
// Bám filemtime: trước đây thẻ script này không có ?ver= nên sửa mẫu hóa đơn
// xong trang Đơn hàng vẫn chạy bản cache cũ.
$tgs_receipt_tpl_path = TMDPOS_PLUGIN_PATH . 'assets/js/pos-receipt-template.js';
$tgs_receipt_tpl_ver = file_exists($tgs_receipt_tpl_path) ? filemtime($tgs_receipt_tpl_path) : '1';
?>
<script
    src="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/js/pos-receipt-template.js'); ?>?ver=<?php echo esc_attr($tgs_receipt_tpl_ver); ?>">
</script>
<script>
const ajaxUrl = '<?php echo admin_url('admin-ajax.php'); ?>';
const nonce = '<?php echo esc_js($nonce); ?>';
const storeConfig = {
    name: '<?php echo esc_js(get_bloginfo('name')); ?>',
    logo: '<?php echo esc_js(get_option('tgs_shop_logo', '')); ?>',
    defaultLogo: '<?php echo esc_js(TMDPOS_PLUGIN_URL . 'assets/images/logo.webp'); ?>',
    phone: '<?php echo esc_js(get_option('tgs_shop_phone', '1900636605')); ?>',
    website: '<?php echo esc_js(get_option('tgs_shop_website', 'www.thegioisua.com')); ?>',
    address: '<?php echo esc_js(get_option('tgs_shop_address', '')); ?>',
    hours: '<?php echo esc_js(get_option('tgs_shop_hours', '7h - 21h30')); ?>'
};

let orders = [];
let filteredOrders = [];
let currentOrderDetail = null;
let returnModalSaleLedgerId = null;
let returnModalItems = [];
let isOrdersLoading = false;
const returnAllowedWorkingDays = 3;
const returnWorkingWeekdays = [1, 2, 3, 4, 5, 6];
const orderDetailCache = {};
const columnFilters = {
    code: '',
    customer: '',
    phone: '',
    note: '',
    payment: '',
    total: '',
    items: '',
    created: '',
};

function escapeHtml(value) {
    return String(value ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

function formatNumber(num) {
    return Number(num || 0).toLocaleString('vi-VN');
}

function truncateText(value, maxLength = 42) {
    const normalized = String(value || '').trim();
    if (normalized.length <= maxLength) return normalized;
    return `${normalized.slice(0, Math.max(0, maxLength - 1)).trimEnd()}…`;
}

function formatDateTime(dateStr) {
    if (!dateStr) return '';
    const normalized = typeof dateStr === 'string' ? dateStr.replace(' ', 'T') : dateStr;
    const date = new Date(normalized);
    if (Number.isNaN(date.getTime())) return String(dateStr);
    const d = String(date.getDate()).padStart(2, '0');
    const m = String(date.getMonth() + 1).padStart(2, '0');
    const y = date.getFullYear();
    const h = String(date.getHours()).padStart(2, '0');
    const min = String(date.getMinutes()).padStart(2, '0');
    return `${d}/${m}/${y} ${h}:${min}`;
}

function parseLocalDateTime(dateStr) {
    if (!dateStr) return null;
    const normalized = typeof dateStr === 'string' ? dateStr.replace(' ', 'T') : dateStr;
    const date = new Date(normalized);
    return Number.isNaN(date.getTime()) ? null : date;
}

function getReturnDeadline(dateStr) {
    const saleDate = parseLocalDateTime(dateStr);
    if (!saleDate) return null;

    const deadline = new Date(
        saleDate.getFullYear(),
        saleDate.getMonth(),
        saleDate.getDate(),
        0,
        0,
        0,
        0
    );

    let addedDays = 0;
    while (addedDays < returnAllowedWorkingDays) {
        deadline.setDate(deadline.getDate() + 1);
        if (returnWorkingWeekdays.includes(deadline.getDay())) {
            addedDays++;
        }
    }

    deadline.setHours(23, 59, 59, 999);
    return deadline;
}

function getReturnEligibilityInfo(orderDetail) {
    if (!orderDetail || !orderDetail.created_at) {
        return {
            eligible: false,
            deadline: null
        };
    }

    const deadline = getReturnDeadline(orderDetail.created_at);
    if (!deadline) {
        return {
            eligible: false,
            deadline: null
        };
    }

    return {
        eligible: Date.now() <= deadline.getTime(),
        deadline,
    };
}

function getPaymentMethodText(method) {
    const methods = {
        cash: 'Tiền mặt',
        transfer: 'Chuyển khoản',
        qr: 'QR CODE',
        card: 'Thẻ',
        split: 'Hỗn hợp',
        bank_transfer: 'Chuyển khoản',
    };
    return methods[String(method || '').toLowerCase()] || 'Tiền mặt';
}

function getTodayIso() {
    const now = new Date();
    const y = now.getFullYear();
    const m = String(now.getMonth() + 1).padStart(2, '0');
    const d = String(now.getDate()).padStart(2, '0');
    return `${y}-${m}-${d}`;
}

function setLoading(isLoading) {
    isOrdersLoading = !!isLoading;
    renderOrdersTable();
}

function normalizeText(value) {
    return String(value || '').toLowerCase().trim();
}

function getColumnValue(order, key) {
    if (key === 'code') return order.code || '';
    if (key === 'customer') return order.customer_name || 'Khách lẻ';
    if (key === 'phone') return order.customer_phone || order.user_login || '';
    if (key === 'note') return order.order_note || '';
    if (key === 'payment') return order.payment_display_text || order.payment_method_label || getPaymentMethodText(order
        .payment_method);
    if (key === 'total') return `${formatNumber(order.total || 0)}đ`;
    if (key === 'paid') return `${formatNumber(order.paid_total || 0)}đ`;
    if (key === 'debt') return renderDebtText(order);
    if (key === 'items') return String(order.item_count || 0);
    if (key === 'created') return formatDateTime(order.created_at);
    return '';
}

let noteEditingOrderId = 0;
let isSavingOrderNote = false;

function openOrderNoteModal(orderId, note) {
    const modal = document.getElementById('order-note-modal');
    const input = document.getElementById('order-note-modal-input');
    const codeEl = document.getElementById('order-note-modal-code');
    if (!modal || !input) return;

    const id = Number(orderId || 0);
    if (id <= 0) {
        alert('Không tìm thấy phiếu để ghi chú');
        return;
    }

    noteEditingOrderId = id;
    input.value = String(note || '');
    if (codeEl) {
        const summary = orders.find((order) => Number(order.id || 0) === id);
        codeEl.textContent = summary?.code || currentOrderDetail?.code || ('#' + id);
    }

    modal.classList.remove('hidden');
    modal.classList.add('flex');
    input.focus();
    input.setSelectionRange(input.value.length, input.value.length);
}

// force = true dùng cho luồng lưu thành công: lúc đó cờ isSavingOrderNote
// vẫn đang bật (chỉ tắt ở finally) nên nếu không bỏ qua chốt chặn thì
// modal sẽ không bao giờ tự đóng.
function closeOrderNoteModal(force = false) {
    if (isSavingOrderNote && !force) return;
    const modal = document.getElementById('order-note-modal');
    if (!modal) return;
    noteEditingOrderId = 0;
    modal.classList.add('hidden');
    modal.classList.remove('flex');
}

let orderToastTimer = null;

function showOrderToast(message, type = 'success') {
    let toast = document.getElementById('order-page-toast');
    if (!toast) {
        toast = document.createElement('div');
        toast.id = 'order-page-toast';
        toast.className = 'order-page-toast';
        document.body.appendChild(toast);
    }

    toast.textContent = message;
    toast.classList.toggle('is-error', type === 'error');
    toast.classList.add('is-visible');

    clearTimeout(orderToastTimer);
    orderToastTimer = setTimeout(() => {
        toast.classList.remove('is-visible');
    }, 2600);
}

function setOrderNoteSaving(saving) {
    isSavingOrderNote = saving;
    const saveBtn = document.getElementById('order-note-save-btn');
    const cancelBtn = document.getElementById('order-note-cancel-btn');
    if (saveBtn) {
        saveBtn.disabled = saving;
        saveBtn.textContent = saving ? 'Đang lưu...' : 'Lưu ghi chú';
    }
    if (cancelBtn) cancelBtn.disabled = saving;
}

async function saveOrderNote() {
    const input = document.getElementById('order-note-modal-input');
    const orderId = Number(noteEditingOrderId || 0);
    if (!input || orderId <= 0 || isSavingOrderNote) return;

    setOrderNoteSaving(true);
    try {
        const fd = new FormData();
        fd.append('action', 'tgs_pos_update_order_note');
        fd.append('nonce', nonce);
        fd.append('ledger_id', String(orderId));
        fd.append('order_note', input.value || '');

        const response = await fetch(ajaxUrl, {
            method: 'POST',
            body: fd
        });
        const data = await response.json();

        if (!data?.success) {
            showOrderToast(data?.data?.message || 'Không lưu được ghi chú', 'error');
            return;
        }

        const savedNote = String(data.data?.order_note ?? '');

        // Đồng bộ lại các bản sao đang giữ trong trang để khỏi phải tải lại.
        const summary = orders.find((order) => Number(order.id || 0) === orderId);
        if (summary) summary.order_note = savedNote;
        if (orderDetailCache[orderId]) orderDetailCache[orderId].order_note = savedNote;
        if (currentOrderDetail && Number(currentOrderDetail.id || 0) === orderId) {
            currentOrderDetail.order_note = savedNote;
        }

        applyColumnFilters();
        renderOrdersTable();
        closeOrderNoteModal(true);
        showOrderToast(savedNote ? 'Đã lưu ghi chú đơn hàng' : 'Đã xóa ghi chú đơn hàng');
    } catch (error) {
        console.error('Lỗi lưu ghi chú đơn hàng:', error);
        showOrderToast('Lỗi kết nối khi lưu ghi chú', 'error');
    } finally {
        setOrderNoteSaving(false);
    }
}

/**
 * Đổ danh sách hình thức thanh toán vào ô chọn.
 *
 * Lấy đúng những hình thức CÓ THẬT trong khoảng ngày đang xem, thay vì liệt kê
 * cứng: đơn kết hợp hiện đúng chuỗi ghép ("Tiền mặt + Chuyển khoản"), và shop
 * nào không dùng thẻ thì không phải nhìn thấy lựa chọn thừa.
 *
 * Đang lọc dở mà tải lại danh sách thì GIỮ nguyên lựa chọn, trừ khi hình thức
 * đó không còn dòng nào — lúc ấy mới quay về "Tất cả", nếu không bảng trống
 * trơn mà không hiểu vì sao.
 */
function refreshPaymentFilterOptions() {
    const select = document.getElementById('order-filter-payment');
    if (!select) return;

    const values = [...new Set(
        orders.map((order) => String(getColumnValue(order, 'payment') || '').trim()).filter(Boolean)
    )].sort((left, right) => left.localeCompare(right, 'vi'));

    const current = select.value;

    select.innerHTML = '<option value="">Tất cả</option>'
        + values.map((value) => `<option value="${escapeHtml(value)}">${escapeHtml(value)}</option>`).join('');

    if (values.includes(current)) {
        select.value = current;
    } else {
        select.value = '';
        columnFilters.payment = '';
    }
}

function applyColumnFilters() {
    filteredOrders = orders.filter((order) => {
        return Object.entries(columnFilters).every(([key, value]) => {
            const needle = normalizeText(value);
            if (!needle) return true;
            return normalizeText(getColumnValue(order, key)).includes(needle);
        });
    });
}

function updateOrdersFooter() {
    const countEl = document.getElementById('orders-footer-count');
    const totalEl = document.getElementById('orders-footer-total');
    const itemsEl = document.getElementById('orders-footer-items');
    if (!countEl || !totalEl || !itemsEl) return;

    const summary = filteredOrders.reduce((acc, order) => {
        acc.total += Number(order.total || 0);
        acc.paid += Number(order.paid_total || 0);
        acc.debt += Number(order.debt_total || 0);
        acc.items += Number(order.item_count || 0);
        return acc;
    }, {
        total: 0,
        paid: 0,
        debt: 0,
        items: 0
    });

    countEl.textContent = formatNumber(filteredOrders.length);
    totalEl.textContent = `${formatNumber(summary.total)}đ`;
    itemsEl.textContent = formatNumber(summary.items);

    const paidEl = document.getElementById('orders-footer-paid');
    const debtEl = document.getElementById('orders-footer-debt');
    if (paidEl) {
        paidEl.textContent = `${formatNumber(summary.paid)}đ`;
    }
    if (debtEl) {
        const debt = Math.round(summary.debt);
        debtEl.textContent = debt < 0 ? `+${formatNumber(Math.abs(debt))}đ` : `${formatNumber(debt)}đ`;
        // Dùng đúng bộ class như từng dòng, để tổng và dòng không nói hai màu
        debtEl.className = 'py-2 px-2 text-right order-debt ' + (debt > 0
            ? 'order-debt--short'
            : (debt < 0 ? 'order-debt--extra' : 'order-debt--zero'));
    }
}

/*
 * Cột "Còn nợ" đọc theo ba trạng thái, mỗi trạng thái một màu để nhìn lướt
 * là biết ngay đơn nào cần xử lý:
 *   = 0  → thu đủ, xanh xám
 *   > 0  → khách còn thiếu, đỏ (phải thu thêm)
 *   < 0  → thu dôi do làm tròn hoặc khách bo, xanh lá (công ty hưởng)
 */
function renderDebtText(order) {
    const debt = Math.round(Number(order.debt_total || 0));

    if (debt > 0) {
        return `${formatNumber(debt)}đ`;
    }

    if (debt < 0) {
        return `+${formatNumber(Math.abs(debt))}đ`;
    }

    return '0đ';
}

/*
 * Màu cột "Còn nợ" là CẢNH BÁO, không phải trang trí:
 *
 *   thiếu (> 0)  đỏ, nền đỏ nhạt   — khách còn nợ, phải đi đòi
 *   thừa  (< 0)  xanh lá nhạt      — thu dôi, không mất gì, chỉ để biết
 *   khớp  (= 0)  xám mờ            — không có gì phải xem
 *
 * Dùng class riêng chứ không dùng class Tailwind: luật `#orders-table td`
 * của trang có ID nên luôn thắng class, viết text-red-600 vào đây là bị nó
 * nhuộm xám lại hết — đúng cảnh "màu nào cũng như màu nào".
 */
function renderDebtClass(order) {
    const debt = Math.round(Number(order.debt_total || 0));

    if (debt > 0) return 'order-debt order-debt--short';
    if (debt < 0) return 'order-debt order-debt--extra';

    return 'order-debt order-debt--zero';
}

function renderOrdersTable() {
    const tbody = document.getElementById('order-table-body');
    if (!tbody) return;

    if (isOrdersLoading) {
        tbody.innerHTML = `
                <tr id="order-loading">
                    <td colspan="11" class="py-8">
                        <div class="flex items-center justify-center gap-2 text-gray-500 text-sm">
                            <div class="spinner"></div>
                            <span>Đang tải...</span>
                        </div>
                    </td>
                </tr>
            `;
        updateOrdersFooter();
        return;
    }

    if (!filteredOrders.length) {
        tbody.innerHTML =
            '<tr id="order-empty-row"><td colspan="11" class="text-center text-gray-400 py-8">Chưa có đơn hàng nào.</td></tr>';
        updateOrdersFooter();
        return;
    }

    tbody.innerHTML = filteredOrders.map((order, idx) => {
        return `
                <tr class="border-b hover:bg-gray-50 cursor-pointer" data-order-id="${Number(order.id || 0)}">
                    <td class="py-1 px-1 text-center">${idx + 1}</td>
                    <td class="py-1 px-1">${escapeHtml(order.code || '')}</td>
                    <td class="py-1 px-1">${escapeHtml(order.customer_name || 'Khách lẻ')}</td>
                    <td class="py-1 px-1">${escapeHtml(order.customer_phone || order.user_login || '-')}</td>
                    <td class="py-1 px-1">${escapeHtml(order.payment_display_text || order.payment_method_label || getPaymentMethodText(order.payment_method))}</td>
                    <td class="py-1 px-1 text-right">${formatNumber(order.total || 0)}đ</td>
                    <td class="py-1 px-1 text-right font-semibold text-emerald-700">${formatNumber(order.paid_total || 0)}đ</td>
                    <td class="py-1 px-1 text-right ${renderDebtClass(order)}">${renderDebtText(order)}</td>
                    <td class="py-1 px-1 text-right">${formatNumber(order.item_count || 0)}</td>
                    <td class="py-1 px-1">${escapeHtml(formatDateTime(order.created_at))}</td>
                    <td class="py-1 px-1">
                        <div class="flex items-center gap-2 min-w-0">
                            <button
                                type="button"
                                class="order-note-btn inline-flex h-7 w-7 items-center justify-center rounded-full border border-gray-200 text-gray-500 hover:bg-gray-100 hover:text-gray-700 flex-shrink-0"
                                data-note="${escapeHtml(order.order_note || '')}"
                                title="${order.order_note ? 'Xem / sửa ghi chú' : 'Bổ sung ghi chú'}"
                                aria-label="${order.order_note ? 'Xem / sửa ghi chú' : 'Bổ sung ghi chú'}">
                                <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                </svg>
                            </button>
                            ${order.order_note
                                ? `<span class="order-note-cell block min-w-0" title="${escapeHtml(order.order_note || '')}">${escapeHtml(truncateText(order.order_note || ''))}</span>`
                                : '<span class="text-gray-300">-</span>'}
                        </div>
                    </td>
                </tr>
            `;
    }).join('');
    updateOrdersFooter();
}

async function loadOrders() {
    const startDate = document.getElementById('order-start-date').value;
    const endDate = document.getElementById('order-end-date').value;

    if (!startDate || !endDate) {
        alert('Vui lòng chọn đủ Từ ngày và Đến ngày');
        return;
    }

    const safeStart = startDate <= endDate ? startDate : endDate;
    const safeEnd = startDate <= endDate ? endDate : startDate;

    const fd = new FormData();
    fd.append('action', 'tgs_pos_list_orders');
    fd.append('nonce', nonce);
    fd.append('page', '1');
    fd.append('per_page', '500');
    fd.append('date_filter', 'custom');
    fd.append('start_date', safeStart);
    fd.append('end_date', safeEnd);

    setLoading(true);
    try {
        const response = await fetch(ajaxUrl, {
            method: 'POST',
            body: fd
        });
        const data = await response.json();
        const payload = data && data.success ? data.data : {};
        orders = Array.isArray(payload.items) ? payload.items : [];
        refreshPaymentFilterOptions();
        applyColumnFilters();
    } catch (error) {
        orders = [];
        filteredOrders = [];
        alert('Không tải được danh sách đơn hàng');
    } finally {
        isOrdersLoading = false;
        renderOrdersTable();
    }
}

async function fetchOrderDetailData(orderId, forceReload = false) {
    if (!forceReload && orderDetailCache[orderId]) {
        return orderDetailCache[orderId];
    }

    const fd = new FormData();
    fd.append('action', 'tgs_pos_get_order_detail');
    fd.append('order_id', String(orderId));
    fd.append('nonce', nonce);

    const response = await fetch(ajaxUrl, {
        method: 'POST',
        body: fd
    });
    const data = await response.json();

    if (!data.success || !data.data) {
        throw new Error(data?.data?.message || 'Không tải được chi tiết đơn hàng');
    }

    orderDetailCache[orderId] = data.data;
    return data.data;
}

function renderReceiptContent(order) {
    // Chỉ truyền nhãn của cổng thanh toán (đã viết hoa chữ đầu sẵn). Không
    // dùng getPaymentMethodText() ở đây vì hàm đó trả chữ IN HOA cho bảng
    // danh sách đơn — bill thì để module tự đặt nhãn cho đồng bộ với các
    // dòng khác trên bill.
    const normalizedOrder = {
        ...order,
        payment_method_label: order.payment_method_label || '',
    };

    if (window.TGSReceiptTemplate && typeof window.TGSReceiptTemplate.generate === 'function') {
        return window.TGSReceiptTemplate.generate(normalizedOrder, storeConfig);
    }

    return '<div class="text-sm text-red-500 p-4">Không tải được mẫu hóa đơn.</div>';
}

function updateOrderDetailActions() {
    const markBtn = document.getElementById('mark-printed-btn');
    const returnBtn = document.getElementById('detail-return-btn');
    if (!markBtn && !returnBtn) return;

    if (markBtn) {
        if (!currentOrderDetail || Number(currentOrderDetail.printed || 0) === 1) {
            markBtn.classList.add('hidden');
        } else {
            markBtn.classList.remove('hidden');
        }
    }

    if (returnBtn) {
        const hasReturn = !!currentOrderDetail && Number(currentOrderDetail.has_return || 0) > 0;
        returnBtn.disabled = hasReturn;
        returnBtn.textContent = hasReturn ? 'Đã hoàn hàng' : 'Hoàn hàng';
        returnBtn.classList.toggle('opacity-50', hasReturn);
        returnBtn.classList.toggle('cursor-not-allowed', hasReturn);
        returnBtn.classList.toggle('hover:bg-rose-600', !hasReturn);
    }
}

/** Dải nhắc phiếu cha ↔ phiếu tách mã Z ở màn xem lại bill */
function renderOrderDetailRelatedTickets(detail) {
    const box = document.getElementById('order-detail-related');
    if (!box) return;

    const child = detail && detail.promo_split ? detail.promo_split : null;
    const parent = detail && detail.parent_sale ? detail.parent_sale : null;

    if (!child && !parent) {
        box.classList.add('hidden');
        box.innerHTML = '';
        return;
    }

    const parts = [];
    if (child) {
        parts.push(
            '<div><span class="font-bold">Đơn này có phiếu khuyến mãi tách riêng:</span> ' +
            '<span class="font-mono font-semibold">' + escapeHtml(child.sale_code || '') + '</span>' +
            ' — hoàn hàng thì nhớ xem cả phiếu đó.</div>'
        );
    }
    if (parent) {
        parts.push(
            '<div><span class="font-bold">Đây là phiếu khuyến mãi (mã Z).</span> Phiếu bán gốc là ' +
            '<span class="font-mono font-semibold">' + escapeHtml(parent.sale_code || '') + '</span>.</div>'
        );
    }

    box.innerHTML = parts.join('');
    box.classList.remove('hidden');
}

function viewOrderDetail(orderId) {
    const modal = document.getElementById('order-detail-modal');
    modal.classList.remove('hidden');
    modal.classList.add('flex');
    document.getElementById('order-detail-loading').classList.remove('hidden');
    document.getElementById('order-detail-body').classList.add('hidden');

    fetchOrderDetailData(orderId).then((detail) => {
        const summary = orders.find((order) => Number(order.id || 0) === Number(orderId)) || {};
        currentOrderDetail = {
            ...detail,
            printed: Number(summary.printed || 0),
        };

        document.getElementById('order-detail-body').innerHTML = renderReceiptContent(detail);
        document.getElementById('order-detail-loading').classList.add('hidden');
        document.getElementById('order-detail-body').classList.remove('hidden');
        renderOrderDetailRelatedTickets(detail);
        updateOrderDetailActions();
    }).catch((err) => {
        document.getElementById('order-detail-loading').classList.add('hidden');
        alert(err.message || 'Không tải được chi tiết đơn hàng');
    });
}

function openOrderNoteFromDetail() {
    if (!currentOrderDetail) return;
    const orderId = Number(currentOrderDetail.id || 0);
    const summary = orders.find((order) => Number(order.id || 0) === orderId);
    openOrderNoteModal(orderId, currentOrderDetail.order_note ?? summary?.order_note ?? '');
}

function closeOrderDetail() {
    const modal = document.getElementById('order-detail-modal');
    modal.classList.add('hidden');
    modal.classList.remove('flex');
    const relatedBox = document.getElementById('order-detail-related');
    if (relatedBox) {
        relatedBox.classList.add('hidden');
        relatedBox.innerHTML = '';
    }
    currentOrderDetail = null;
    updateOrderDetailActions();
}

function printOrderFromDetail(detail) {
    if (!detail) return;

    const printContent = renderReceiptContent(detail);
    if (window.TGSReceiptTemplate && typeof window.TGSReceiptTemplate.printHtmlContent === 'function') {
        window.TGSReceiptTemplate.printHtmlContent(printContent, {
            title: detail.code || 'Hóa đơn'
        }).then((didPrint) => {
            if (!didPrint) {
                alert('Trình duyệt đang chặn cửa sổ in. Hãy cho phép popup rồi thử lại.');
            }
        });
        return;
    }

    const printWindow = window.open('', '_blank', 'width=400,height=600');
    if (!printWindow) {
        alert('Trình duyệt đang chặn cửa sổ in. Hãy cho phép popup rồi thử lại.');
        return;
    }

    printWindow.document.write(
        `<!DOCTYPE html><html><head><meta charset="utf-8"><title>${detail.code || 'Hóa đơn'}</title></head><body>${printContent}</body></html>`
        );
    printWindow.document.close();
    setTimeout(() => printWindow.print(), 300);
}

function reprintOrder() {
    if (!currentOrderDetail) return;
    printOrderFromDetail(currentOrderDetail);
}

async function markOrderPrinted(orderId) {
    const fd = new FormData();
    fd.append('action', 'tgs_pos_mark_order_printed');
    fd.append('nonce', nonce);
    fd.append('ledger_id', String(orderId));

    const response = await fetch(ajaxUrl, {
        method: 'POST',
        body: fd
    });
    const data = await response.json();
    if (!data.success) {
        throw new Error(data?.data?.message || 'Không thể đánh dấu đã in');
    }

    orders = orders.map((order) => Number(order.id || 0) === Number(orderId) ? {
        ...order,
        printed: 1
    } : order);
    applyColumnFilters();
    renderOrdersTable();
}

function markCurrentOrderPrinted() {
    if (!currentOrderDetail || !currentOrderDetail.id || Number(currentOrderDetail.printed || 0) === 1) return;
    markOrderPrinted(currentOrderDetail.id).then(() => {
        currentOrderDetail = {
            ...currentOrderDetail,
            printed: 1
        };
        updateOrderDetailActions();
    }).catch((error) => {
        alert(error.message || 'Không thể đánh dấu đã in');
    });
}

async function openReturnModal(saleLedgerId) {
    returnModalSaleLedgerId = saleLedgerId;
    returnModalItems = [];
    const modal = document.getElementById('return-modal');
    const body = document.getElementById('return-modal-body');
    const errEl = document.getElementById('return-modal-error');
    const submitBtn = document.getElementById('return-submit-btn');
    errEl.classList.add('hidden');
    submitBtn.disabled = true;
    submitBtn.textContent = 'Xác nhận hoàn';
    body.innerHTML =
        '<div class="text-center text-gray-500 py-6"><div class="spinner mx-auto mb-2"></div><span>Đang tải dữ liệu...</span></div>';
    modal.classList.remove('hidden');
    modal.classList.add('flex');

    try {
        const fd = new FormData();
        fd.append('action', 'tgs_pos_prepare_return_order');
        fd.append('nonce', nonce);
        fd.append('blog_id', String(window.posTailwindConfig?.blogId || ''));
        fd.append('sale_ledger_id', String(saleLedgerId));
        const res = await fetch(ajaxUrl, {
            method: 'POST',
            body: fd
        });
        const data = await res.json();
        if (!data.success) throw new Error(data?.data?.message || 'Không tải được dữ liệu đơn');
        returnModalItems = data.data.items || [];
        renderReturnRelatedTickets(data.data);
        body.innerHTML = renderReturnItems(returnModalItems);
        submitBtn.disabled = returnModalItems.every(item => Number(item.remaining_qty || 0) <= 0);
    } catch (err) {
        body.innerHTML = '';
        errEl.textContent = err.message;
        errEl.classList.remove('hidden');
    }
}

function openReturnModalFromDetail() {
    const orderId = Number((currentOrderDetail && currentOrderDetail.id) || 0);
    if (Number((currentOrderDetail && currentOrderDetail.has_return) || 0) > 0) return;
    if (orderId <= 0) return;
    closeOrderDetail();
    openReturnModal(orderId);
}

/**
 * Dải nhắc phiếu cha ↔ phiếu tách mã Z ở đầu modal hoàn.
 * Đơn tách bill mà chỉ hoàn một phiếu là sót hàng, nên nhắc ngay chỗ thao tác.
 */
function renderReturnRelatedTickets(payload) {
    const box = document.getElementById('return-modal-related');
    if (!box) return;

    const child = payload?.promo_split || null;
    const parent = payload?.parent_sale || null;

    if (!child && !parent) {
        box.classList.add('hidden');
        box.innerHTML = '';
        return;
    }

    const parts = [];
    if (child) {
        parts.push(
            '<div><span class="font-bold">Đơn này có phiếu khuyến mãi tách riêng:</span> ' +
            '<span class="font-mono font-semibold">' + escapeHtml(child.sale_code || '') + '</span>' +
            ' — nếu khách trả lại cả hàng tặng thì mở phiếu đó hoàn thêm.</div>'
        );
    }
    if (parent) {
        parts.push(
            '<div><span class="font-bold">Đây là phiếu khuyến mãi (mã Z).</span> Phiếu bán gốc là ' +
            '<span class="font-mono font-semibold">' + escapeHtml(parent.sale_code || '') + '</span>' +
            ' — cân nhắc hoàn cả phiếu gốc nếu khách trả hàng chính.</div>'
        );
    }

    box.innerHTML = parts.join('');
    box.classList.remove('hidden');
}

function closeReturnModal() {
    const relatedBox = document.getElementById('return-modal-related');
    if (relatedBox) {
        relatedBox.classList.add('hidden');
        relatedBox.innerHTML = '';
    }
    document.getElementById('return-modal').classList.add('hidden');
    document.getElementById('return-modal').classList.remove('flex');
    document.getElementById('return-modal-error').classList.add('hidden');
    document.getElementById('return-modal-error').textContent = '';
    returnModalSaleLedgerId = null;
    returnModalItems = [];
}

function renderReturnItems(items) {
    if (!items || !items.length) return '<p class="text-sm text-gray-400 text-center py-4">Không có sản phẩm nào.</p>';
    const allReturned = items.every(item => Number(item.remaining_qty || 0) <= 0);
    if (allReturned) return '<p class="text-sm text-amber-600 text-center py-4">Đơn này đã hoàn toàn bộ sản phẩm.</p>';

    return items.map((item, idx) => {
        const remaining = Number(item.remaining_qty || 0);
        const disabled = remaining <= 0 ? 'disabled' : '';
        return `
                <div class="border rounded-lg p-3 ${remaining <= 0 ? 'opacity-50' : ''}">
                    <div class="flex items-start justify-between gap-2 mb-2">
                        <div class="min-w-0">
                            <div class="font-medium text-sm text-gray-900 truncate">${escapeHtml(item.product_name || 'Sản phẩm')}</div>
                            <div class="text-xs text-gray-500">Bán: ${item.sold_qty} | Đã hoàn: ${item.returned_qty} | Còn lại: <strong>${remaining}</strong></div>
                        </div>
                        <div>
                            <label class="text-xs text-gray-500">Số lượng hoàn</label>
                            <input type="number" min="0" max="${remaining}" value="0"
                                class="return-qty-input block w-20 text-center border border-gray-300 rounded-lg text-sm h-9 mt-0.5"
                                data-item-idx="${idx}" ${disabled}>
                        </div>
                    </div>
                </div>
            `;
    }).join('');
}

async function submitReturn() {
    const errEl = document.getElementById('return-modal-error');
    errEl.classList.add('hidden');
    const reason = document.getElementById('return-reason').value.trim();
    const returnItems = [];

    returnModalItems.forEach((item, idx) => {
        const qtyInput = document.querySelector(`.return-qty-input[data-item-idx="${idx}"]`);
        if (!qtyInput) return;
        const qty = parseInt(qtyInput.value || '0', 10);
        if (qty <= 0) return;
        returnItems.push({
            source_item_id: item.source_item_id,
            local_product_name_id: item.local_product_name_id,
            return_qty: qty,
            price: item.price || 0,
            is_tracking: item.is_tracking || 0,
            lot_ids_to_return: [],
        });
    });

    if (!returnItems.length) {
        errEl.textContent = 'Vui lòng nhập số lượng hoàn cho ít nhất 1 sản phẩm.';
        errEl.classList.remove('hidden');
        return;
    }

    const submitBtn = document.getElementById('return-submit-btn');
    submitBtn.disabled = true;
    submitBtn.textContent = 'Đang xử lý...';

    try {
        const fd = new FormData();
        fd.append('action', 'tgs_pos_commit_return_order');
        fd.append('nonce', nonce);
        fd.append('blog_id', String(window.posTailwindConfig?.blogId || ''));
        fd.append('sale_ledger_id', String(returnModalSaleLedgerId));
        fd.append('return_items', JSON.stringify(returnItems));
        fd.append('reason', reason);
        fd.append('idempotency_key', 'ret_' + returnModalSaleLedgerId + '_' + Date.now());
        var paymentMethodInput = document.getElementById('return-payment-method');
        fd.append('payment_method', (paymentMethodInput && paymentMethodInput.value) || 'cash');

        const res = await fetch(ajaxUrl, {
            method: 'POST',
            body: fd
        });
        const data = await res.json();
        if (!data.success) throw new Error(data?.data?.message || 'Hoàn hàng thất bại');

        closeReturnModal();
        const taxAdjustment = data?.data?.tax_adjustment || { status: 'not_required' };
        const taxStatus = taxAdjustment.status || 'not_required';
        const message = data?.data?.message || 'Đã hoàn hàng thành công.';
        if (taxStatus !== 'not_required' && window.TGSReturnTaxPreview?.open) {
            await window.TGSReturnTaxPreview.open(taxAdjustment);
        } else if (taxStatus === 'error' || taxStatus === 'blocked') {
            alert(message + '\n\nLưu ý: kho và tiền đã hoàn thành; kế toán cần xử lý trạng thái hóa đơn nêu trên.');
        } else if (taxStatus !== 'preview_required') {
            alert(message);
        }
    } catch (err) {
        errEl.textContent = err.message;
        errEl.classList.remove('hidden');
        submitBtn.disabled = false;
        submitBtn.textContent = 'Xác nhận hoàn';
    }
}

function initEvents() {
    document.querySelectorAll('.column-filter').forEach((input) => {
        const onFilterChanged = (event) => {
            const key = event.target.getAttribute('data-col-filter');
            if (!key || !(key in columnFilters)) return;
            columnFilters[key] = event.target.value || '';
            applyColumnFilters();
            renderOrdersTable();
        };

        // Ô chọn không bắn 'input' trên mọi trình duyệt nên phải nghe 'change'
        input.addEventListener('input', onFilterChanged);
        if (input.tagName === 'SELECT') {
            input.addEventListener('change', onFilterChanged);
        }
    });

    document.getElementById('order-apply-date').addEventListener('click', () => {
        loadOrders();
    });

    document.getElementById('order-reset-date').addEventListener('click', () => {
        const today = window.posGetTodayIso ? window.posGetTodayIso() : getTodayIso();
        window.posSetDateInputValue ? window.posSetDateInputValue('order-start-date', today) : (document
            .getElementById('order-start-date').value = today);
        window.posSetDateInputValue ? window.posSetDateInputValue('order-end-date', today) : (document
            .getElementById('order-end-date').value = today);
        if (window.posRefreshTodayButtons) window.posRefreshTodayButtons();
        loadOrders();
    });

    document.getElementById('order-table-body').addEventListener('click', (event) => {
        const noteBtn = event.target.closest('.order-note-btn');
        if (noteBtn) {
            event.preventDefault();
            event.stopPropagation();
            const noteRow = noteBtn.closest('tr[data-order-id]');
            openOrderNoteModal(
                Number(noteRow?.getAttribute('data-order-id') || 0),
                noteBtn.getAttribute('data-note') || ''
            );
            return;
        }

        const row = event.target.closest('tr[data-order-id]');
        if (!row) return;
        const id = Number(row.getAttribute('data-order-id') || 0);
        if (id <= 0) return;
        event.preventDefault();
        viewOrderDetail(id);
    });

    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape') return;

        // Modal ghi chú nằm trên modal chi tiết: Esc chỉ đóng lớp trên cùng.
        const noteModal = document.getElementById('order-note-modal');
        if (noteModal && !noteModal.classList.contains('hidden')) {
            closeOrderNoteModal();
            return;
        }

        closeOrderDetail();
    });
}

function updateOrderDetailActions() {
    const markBtn = document.getElementById('mark-printed-btn');
    const returnBtn = document.getElementById('detail-return-btn');
    if (!markBtn && !returnBtn) return;

    if (markBtn) {
        if (!currentOrderDetail || Number(currentOrderDetail.printed || 0) === 1) {
            markBtn.classList.add('hidden');
        } else {
            markBtn.classList.remove('hidden');
        }
    }

    if (returnBtn) {
        const hasReturn = !!currentOrderDetail && Number(currentOrderDetail.has_return || 0) > 0;
        const eligibility = getReturnEligibilityInfo(currentOrderDetail);
        const canReturn = !hasReturn && eligibility.eligible;
        const deadlineText = eligibility.deadline ? formatDateTime(eligibility.deadline) : '';

        returnBtn.disabled = !canReturn;
        returnBtn.textContent = hasReturn ? '\u0110\u00e3 ho\u00e0n h\u00e0ng' : (canReturn ? 'Ho\u00e0n h\u00e0ng' :
            'Qu\u00e1 h\u1ea1n ho\u00e0n');
        returnBtn.title = hasReturn ?
            '\u0110\u01a1n n\u00e0y \u0111\u00e3 c\u00f3 phi\u1ebfu ho\u00e0n.' :
            (canReturn ?
                (deadlineText ? `\u0110\u01b0\u1ee3c ho\u00e0n \u0111\u1ebfn h\u1ebft ${deadlineText}.` : '') :
                (deadlineText ?
                    `Ch\u1ec9 \u0111\u01b0\u1ee3c ho\u00e0n trong v\u00f2ng 3 ng\u00e0y l\u00e0m vi\u1ec7c, \u0111\u1ebfn h\u1ebft ${deadlineText}.` :
                    '\u0110\u01a1n \u0111\u00e3 qu\u00e1 h\u1ea1n ho\u00e0n.'));
        returnBtn.classList.toggle('opacity-50', !canReturn);
        returnBtn.classList.toggle('cursor-not-allowed', !canReturn);
        returnBtn.classList.toggle('hover:bg-rose-600', canReturn);
    }
}

function openReturnModalFromDetail() {
    const orderId = Number((currentOrderDetail && currentOrderDetail.id) || 0);
    if (Number((currentOrderDetail && currentOrderDetail.has_return) || 0) > 0) return;

    const eligibility = getReturnEligibilityInfo(currentOrderDetail);
    if (!eligibility.eligible) {
        const deadlineText = eligibility.deadline ? formatDateTime(eligibility.deadline) : '';
        alert(deadlineText ?
            `Ch\u1ec9 \u0111\u01b0\u1ee3c ho\u00e0n h\u00e0ng trong v\u00f2ng 3 ng\u00e0y l\u00e0m vi\u1ec7c, \u0111\u1ebfn h\u1ebft ${deadlineText}.` :
            '\u0110\u01a1n n\u00e0y \u0111\u00e3 qu\u00e1 h\u1ea1n ho\u00e0n h\u00e0ng.');
        return;
    }

    if (orderId <= 0) return;
    closeOrderDetail();
    openReturnModal(orderId);
}

(function() {
    var today = window.posGetTodayIso ? window.posGetTodayIso() : getTodayIso();
    var el = document.getElementById('order-start-date');
    if (el) {
        if (window.posSetDateInputValue) {
            window.posSetDateInputValue(el, today);
        } else {
            el.value = today;
        }
    }
    el = document.getElementById('order-end-date');
    if (el) {
        if (window.posSetDateInputValue) {
            window.posSetDateInputValue(el, today);
        } else {
            el.value = today;
        }
    }
    if (window.posRefreshTodayButtons) window.posRefreshTodayButtons();
})();

document.addEventListener('DOMContentLoaded', () => {
    initEvents();
    loadOrders();
});
</script>

<?php tgs_pos_layout_footer(); ?>
