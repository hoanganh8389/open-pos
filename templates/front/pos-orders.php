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
            <table class="min-w-full text-sm" id="orders-table" data-excel-server="true">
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
                        <!-- Chỉ có nghĩa khi trang này mở trong POS (modal iframe).
                             Mở thẳng bằng URL thì không có ai để nạp khách sang. -->
                        <th class="py-2 px-2 text-center js-sell-next-col" hidden>Bán tiếp</th>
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
                        <!-- Ô trống cho cột "Bán tiếp" — phải nằm SAU ô lọc ghi chú để
                             khớp thứ tự hàng tiêu đề, nếu không mọi ô lọc lệch một cột. -->
                        <th class="py-2 px-2 js-sell-next-col" hidden></th>
                    </tr>
                </thead>
                <tbody id="order-table-body">
                    <tr id="order-empty-row">
                        <td colspan="12" class="text-center text-gray-400 py-8">Chưa có đơn hàng nào.</td>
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
        <div id="orders-pagination"></div>
    </div>
</div>

<?php
include TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-order-detail-modal.php';
?>

<div id="return-modal" class="fixed inset-0 z-50 items-center justify-center p-4 hidden">
    <div class="fixed inset-0 bg-black bg-opacity-50" onclick="closeReturnModal()"></div>
    <div class="relative bg-white rounded-2xl flex flex-col overflow-hidden shadow-2xl"
        style="width:97vw;max-width:1600px;max-height:92vh;">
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
            class="hidden mx-5 mt-3 rounded-lg border border-purple-300 bg-purple-50 px-3 py-2 text-xs text-purple-900">
        </div>

        <div id="return-modal-body" class="flex-1 overflow-y-auto px-5 py-4 space-y-3"></div>

        <div id="return-modal-error"
            class="hidden mx-5 mb-2 px-4 py-2 bg-red-50 border border-red-200 rounded-lg text-sm text-red-700"></div>

        <div class="px-5 pb-5 pt-3 border-t border-gray-100 space-y-3">
            <!-- Tổng tiền hoàn: số cuối cùng nhân viên đối chiếu với tiền đưa lại khách -->
            <div class="flex items-center justify-between rounded-xl bg-rose-50 border border-rose-200 px-4 py-2">
                <span class="text-sm font-semibold text-rose-900">Tổng tiền hoàn khách</span>
                <span id="return-total-amount" class="text-xl font-extrabold text-rose-600">0đ</span>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Phương thức hoàn tiền</label>
                    <input type="hidden" id="return-payment-method" value="cash">
                    <div
                        class="w-full border border-gray-200 rounded-lg text-sm px-3 h-10 bg-gray-50 text-gray-700 font-semibold flex items-center gap-2">
                        <svg class="h-4 w-4 text-emerald-600" fill="none" viewBox="0 0 24 24" stroke="currentColor"
                            stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M3.75 8.25h16.5v7.5H3.75zM12 10.5a1.5 1.5 0 110 3 1.5 1.5 0 010-3z" />
                        </svg>
                        Tiền mặt
                    </div>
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
let ordersPagination = { page: 1, total: 0, total_pages: 1 };
let orderFilterTimer = null;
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
    return String(value || '')
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .replace(/\u0111/g, 'd')
        .replace(/\u0110/g, 'D')
        .toLowerCase()
        .trim();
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
function refreshPaymentFilterOptions(allValues = null) {
    const select = document.getElementById('order-filter-payment');
    if (!select) return;

    const sourceValues = Array.isArray(allValues)
        ? allValues
        : orders.map((order) => String(getColumnValue(order, 'payment') || '').trim());
    const values = [...new Set(sourceValues.filter(Boolean))]
        .sort((left, right) => left.localeCompare(right, 'vi'));

    const current = select.value;

    select.innerHTML = '<option value="">Tất cả</option>' +
        values.map((value) => `<option value="${escapeHtml(value)}">${escapeHtml(value)}</option>`).join('');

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
            if (key === 'total' || key === 'items') {
                const numericNeedle = String(value).replace(/\D+/g, '');
                return numericNeedle !== '' && String(getColumnValue(order, key)).replace(/\D+/g, '').includes(numericNeedle);
            }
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
        debtEl.className = 'py-2 px-2 text-right order-debt ' + (debt > 0 ?
            'order-debt--short' :
            (debt < 0 ? 'order-debt--extra' : 'order-debt--zero'));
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

/*
 * ═══════════════════════════════════════════════════════════════════════════
 * "BÁN TIẾP": NẠP KHÁCH CỦA ĐƠN NÀY SANG MÀN BÁN HÀNG
 * ═══════════════════════════════════════════════════════════════════════════
 *
 * Trang này chạy trong iframe khi mở từ POS. Bấm nút thì gửi postMessage ra
 * ngoài; POS đóng modal rồi tra lại hồ sơ khách theo SĐT.
 *
 * Cột chỉ hiện khi ĐANG nằm trong iframe — mở thẳng bằng URL thì chẳng có màn
 * bán hàng nào để nạp sang, để nút ở đó chỉ tổ bấm rồi không thấy gì xảy ra.
 */
const IS_EMBEDDED_IN_POS = window.parent && window.parent !== window;

/*
 * Đơn khách lẻ thì KHÔNG có nút.
 *
 * Phần lớn đơn ở quầy là khách lẻ, cột SĐT trống trơn. Hiện nút trên những
 * dòng đó thì nhân viên bấm, không có gì xảy ra, rồi bấm tiếp vì tưởng máy đơ.
 * Không có số để nạp thì đừng mời người ta bấm.
 */
function renderSellNextCell(order) {
    const phone = String(order.customer_phone || '').trim();
    if (phone === '') {
        return '<span class="text-gray-300" title="Đơn khách lẻ, không có số để nạp">-</span>';
    }

    return `<button type="button" class="sell-next-btn pos-btn pos-btn-sm pos-btn-primary"
                data-phone="${escapeHtml(phone)}"
                data-name="${escapeHtml(order.customer_name || '')}"
                title="Chọn khách này rồi quay lại màn bán hàng">Bán tiếp</button>`;
}

function initSellNextColumn() {
    if (!IS_EMBEDDED_IN_POS) return;

    // Bán tiếp và Hoàn đối trừ đều cần màn bán hàng ở ngoài mới có nghĩa
    const offsetBtn = document.getElementById('detail-offset-return-btn');
    if (offsetBtn) offsetBtn.hidden = false;

    document.querySelectorAll('.js-sell-next-col').forEach((cell) => {
        cell.hidden = false;
    });
}

document.addEventListener('click', function (event) {
    const btn = event.target.closest('.sell-next-btn');
    if (!btn) return;

    // Đừng để click lan lên dòng rồi mở luôn modal chi tiết bill
    event.preventDefault();
    event.stopPropagation();

    window.parent.postMessage({
        type: 'tgs_pos_sell_next',
        customer: {
            phone: btn.dataset.phone || '',
            name: btn.dataset.name || '',
        },
    }, window.location.origin);
});

function renderOrdersTable() {
    const tbody = document.getElementById('order-table-body');
    if (!tbody) return;

    if (isOrdersLoading) {
        tbody.innerHTML = `
                <tr id="order-loading">
                    <td colspan="12" class="py-8">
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
            '<tr id="order-empty-row"><td colspan="12" class="text-center text-gray-400 py-8">Chưa có đơn hàng nào.</td></tr>';
        updateOrdersFooter();
        return;
    }

    tbody.innerHTML = filteredOrders.map((order, idx) => {
        const promoGiftIcon = order.is_promo_split ?
            '<span class="ml-1 inline-flex align-middle text-sm" title="Phiếu khuyến mãi tách từ phiếu bán gốc" aria-label="Phiếu quà tặng">🎁</span>' :
            '';
        return `
                <tr class="border-b hover:bg-gray-50 cursor-pointer" data-order-id="${Number(order.id || 0)}">
                    <td class="py-1 px-1 text-center">${((Number(ordersPagination.page || 1) - 1) * 50) + idx + 1}</td>
                    <td class="py-1 px-1"><span class="inline-flex items-center">${escapeHtml(order.code || '')}${promoGiftIcon}</span></td>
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
                                class="order-note-btn inline-flex h-6 w-6 items-center justify-center rounded-full border border-gray-200 text-gray-500 hover:bg-gray-100 hover:text-gray-700 flex-shrink-0"
                                data-note="${escapeHtml(order.order_note || '')}"
                                title="${order.order_note ? 'Xem / sửa ghi chú' : 'Bổ sung ghi chú'}"
                                aria-label="${order.order_note ? 'Xem / sửa ghi chú' : 'Bổ sung ghi chú'}">
                                <svg xmlns="http://www.w3.org/2000/svg" class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                </svg>
                            </button>
                            ${order.order_note
                                ? `<span class="order-note-cell block min-w-0" title="${escapeHtml(order.order_note || '')}">${escapeHtml(truncateText(order.order_note || ''))}</span>`
                                : '<span class="text-gray-300">-</span>'}
                        </div>
                    </td>
                    <td class="py-1 px-1 text-center js-sell-next-col" hidden>${renderSellNextCell(order)}</td>
                </tr>
            `;
    }).join('');
    initSellNextColumn();
    updateOrdersFooter();
}

function renderOrdersPagination() {
    window.TGSPosPagination?.render('orders-pagination', ordersPagination, loadOrders);
}

async function loadOrders(page = 1) {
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
    fd.append('page', String(page));
    fd.append('per_page', '50');
    fd.append('date_filter', 'custom');
    fd.append('start_date', safeStart);
    fd.append('end_date', safeEnd);
    fd.append('column_filters', JSON.stringify(columnFilters));

    setLoading(true);
    try {
        const response = await fetch(ajaxUrl, {
            method: 'POST',
            body: fd
        });
        const data = await response.json();
        const payload = data && data.success ? data.data : {};
        orders = Array.isArray(payload.items) ? payload.items : [];
        ordersPagination = { ...ordersPagination, ...(payload.pagination || {}), page: Number(page) };
        refreshPaymentFilterOptions(payload.filter_options?.payments || null);
        applyColumnFilters();
    } catch (error) {
        orders = [];
        filteredOrders = [];
        ordersPagination = { page: 1, total: 0, total_pages: 1 };
        alert('Không tải được danh sách đơn hàng');
    } finally {
        isOrdersLoading = false;
        renderOrdersTable();
        renderOrdersPagination();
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

/** Dải nhắc phiếu cha ↔ phiếu tách mã Z ở màn xem lại bill */
function renderOrderDetailRelatedTickets(detail) {
    if (window.TGSOrderDetailModal) window.TGSOrderDetailModal.renderRelated(detail);
}

function viewOrderDetail(orderId) {
    const modal = document.getElementById('order-detail-modal');
    const title = document.getElementById('order-detail-title');
    modal.classList.remove('hidden');
    modal.classList.add('flex');
    if (title) title.textContent = 'Chi tiết phiếu bán hàng';
    document.getElementById('order-detail-loading').classList.remove('hidden');
    document.getElementById('order-detail-body').classList.add('hidden');

    fetchOrderDetailData(orderId).then((detail) => {
        const summary = orders.find((order) => Number(order.id || 0) === Number(orderId)) || {};
        currentOrderDetail = {
            ...detail,
            printed: Number(summary.printed || 0),
        };

        if (title) {
            title.textContent = `Chi tiết phiếu bán hàng${detail.code ? ` · ${detail.code}` : ''}`;
        }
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
    const title = document.getElementById('order-detail-title');
    if (title) title.textContent = 'Chi tiết phiếu bán hàng';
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
        // Tiền hoàn phải hiện ngay, và đổi theo từng lần gõ số lượng
        body.querySelectorAll('.return-qty-input').forEach((el) => {
            el.addEventListener('input', () => {
                const item = returnModalItems[Number(el.dataset.itemIdx)];
                if (item) clampReturnQtyInput(el, item);
                recalcReturnTotals();
            });
        });
        recalcReturnTotals();
        submitBtn.disabled = returnModalItems.every(item => Number(item.remaining_qty || 0) <= 0);
    } catch (err) {
        body.innerHTML = '';
        errEl.textContent = err.message;
        errEl.classList.remove('hidden');
    }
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


/*
 * ─── MODAL HOÀN HÀNG = PHIẾU BÁN CHIẾU NGƯỢC ────────────────────────────────
 *
 * Hoàn hàng là trả lại đúng thứ đã bán, nên bảng này dựng lại y hệt phiếu bán:
 * cùng ĐVT lúc bán (Vỉ_4 chứ không phải Hộp), cùng đơn giá, cùng chiết khấu.
 * Nhân viên chỉ được sửa MỘT cột — số lượng hoàn; mọi con số còn lại đi theo
 * phiếu bán đã lưu, không cho gõ tay.
 *
 * Bản cũ hiện "Bán: 4 | Còn lại: 4" theo ĐƠN VỊ NHỎ NHẤT: bán 1 vỉ mà bảng ghi
 * 4, không có giá, không có chiết khấu — nhân viên không đối chiếu được với
 * bill đang cầm trên tay, và rất dễ gõ nhầm 4 thành "4 vỉ".
 */
function fmtReturnMoney(n) {
    return (Math.round(Number(n) || 0)).toLocaleString('vi-VN');
}

function getReturnLineUnitPrice(item) {
    // Tiền thực trả cho trọn 1 ĐVT bán (sau CK, đã gồm thuế) — đây là số hoàn lại
    const byUnit = Number(item.unit_price_by_sale_unit || 0);
    if (byUnit > 0) return byUnit;
    return Number(item.unit_price || item.price || 0) * Math.max(1, Number(item.unit_ratio || 1));
}

function getReturnLineAmount(item, unitQty) {
    return getReturnLineUnitPrice(item) * (Number(unitQty) || 0);
}

function clampReturnQtyInput(input, item) {
    const max = Math.max(0, Number(item.remaining_unit_qty ?? item.remaining_qty ?? 0));
    const raw = parseFloat(input.value);
    let value = Number.isFinite(raw) ? raw : 0;
    let clamped = false;

    if (value < 0) { value = 0; clamped = true; }
    if (value > max) { value = max; clamped = true; }

    if (clamped) {
        input.value = String(value);
        const unit = String(item.unit_name || '').trim();
        showReturnQtyNotice(`Chỉ còn hoàn được ${max}${unit ? ' ' + unit : ''} của "${item.product_name || 'sản phẩm'}".`);
    }
    return value;
}

function showReturnQtyNotice(message) {
    const el = document.getElementById('return-modal-error');
    if (!el) return;
    el.textContent = message;
    el.classList.remove('hidden');
    clearTimeout(window.__tgsReturnQtyNoticeTimer);
    window.__tgsReturnQtyNoticeTimer = setTimeout(() => el.classList.add('hidden'), 3000);
}

function recalcReturnTotals() {
    let total = 0;
    returnModalItems.forEach((item, idx) => {
        const input = document.querySelector(`.return-qty-input[data-item-idx="${idx}"]`);
        const unitQty = input ? (parseFloat(input.value) || 0) : 0;
        const amount = getReturnLineAmount(item, unitQty);
        total += amount;
        const cell = document.querySelector(`[data-return-line-amount="${idx}"]`);
        if (cell) {
            cell.textContent = amount > 0 ? fmtReturnMoney(amount) : '—';
            cell.classList.toggle('text-rose-600', amount > 0);
            cell.classList.toggle('font-bold', amount > 0);
        }
    });
    const totalEl = document.getElementById('return-total-amount');
    if (totalEl) totalEl.textContent = fmtReturnMoney(total) + 'đ';
}

function renderReturnItems(items) {
    if (!items || !items.length) return '<p class="text-sm text-gray-400 text-center py-4">Không có sản phẩm nào.</p>';
    const allReturned = items.every(item => Number(item.remaining_unit_qty ?? item.remaining_qty ?? 0) <= 0);
    if (allReturned) return '<p class="text-sm text-amber-600 text-center py-4">Đơn này đã hoàn toàn bộ sản phẩm.</p>';

    /*
     * Chỉ điền sẵn số lượng khi đơn CÓ ĐÚNG MỘT dòng còn hoàn được — đúng tình
     * huống thường gặp (khách trả lại món vừa mua), bấm Xác nhận là xong.
     * Đơn nhiều dòng thì để 0: điền sẵn cả loạt là nhân viên phải nhớ xoá những
     * dòng không trả, quên một dòng là hoàn nhầm hàng và sinh luôn hoá đơn
     * điều chỉnh sai.
     */
    const returnable = items.filter(it => Number(it.remaining_unit_qty ?? it.remaining_qty ?? 0) > 0);
    const prefillIdx = returnable.length === 1 ? items.indexOf(returnable[0]) : -1;

    const rows = items.map((item, idx) => {
        const ratio = Math.max(1, Number(item.unit_ratio || 1));
        const unitName = String(item.unit_name || '').trim() || 'ĐVT';
        const soldUnit = Number(item.sold_unit_qty ?? (Number(item.sold_qty || 0) / ratio));
        const returnedUnit = Number(item.returned_unit_qty ?? (Number(item.returned_qty || 0) / ratio));
        const remainUnit = Math.max(0, Number(item.remaining_unit_qty ?? (soldUnit - returnedUnit)));
        const disabled = remainUnit <= 0 ? 'disabled' : '';
        const prefill = idx === prefillIdx ? Math.min(1, remainUnit) : 0;
        const listPrice = Number(item.list_unit_price_by_sale_unit || 0) || getReturnLineUnitPrice(item);
        const discount = Number(item.discount_amount || 0);
        const discountPct = Number(item.discount_percent || 0);

        // Số lẻ (0,5 vỉ) vẫn hiện đúng, số chẵn thì bỏ phần thập phân
        const num = (v) => (Math.abs(v - Math.round(v)) < 0.001 ? String(Math.round(v)) : String(v));

        return `
            <tr class="${remainUnit <= 0 ? 'opacity-50' : ''} border-b border-gray-100 last:border-b-0">
                <td class="px-1.5 py-2 text-center text-gray-500">${idx + 1}</td>
                <td class="px-1.5 py-2 text-gray-600 whitespace-nowrap">${escapeHtml(item.product_sku || '')}</td>
                <td class="px-1.5 py-2">
                    <div class="font-medium text-gray-900">${escapeHtml(item.product_name || 'Sản phẩm')}</div>
                    ${Number(item.is_gift || 0) ? '<span class="text-[11px] font-semibold text-emerald-700">Hàng tặng — hoàn 0đ</span>' : ''}
                    ${item.tax_excluded ? '<div class="text-[11px] font-semibold text-slate-600">Không gửi hoá đơn điều chỉnh — xử lý nội bộ</div>' : ''}
                </td>
                <td class="px-1.5 py-2 text-center whitespace-nowrap">
                    <span class="inline-block px-2 py-0.5 rounded-md bg-sky-50 text-sky-700 font-semibold">${escapeHtml(unitName)}</span>
                </td>
                <td class="px-1.5 py-2 text-right whitespace-nowrap text-gray-700">${fmtReturnMoney(listPrice)}</td>
                <td class="px-1.5 py-2 text-right whitespace-nowrap ${discount > 0 ? 'text-amber-700' : 'text-gray-400'}">
                    ${discount > 0 ? fmtReturnMoney(discount) + (discountPct > 0 ? `<div class="text-[11px]">(${discountPct}%)</div>` : '') : '—'}
                </td>
                <td class="px-1.5 py-2 text-center text-gray-700">${num(soldUnit)}</td>
                <td class="px-1.5 py-2 text-center ${returnedUnit > 0 ? 'text-amber-700 font-semibold' : 'text-gray-400'}">${num(returnedUnit)}</td>
                <td class="px-1.5 py-2 text-center font-semibold text-gray-900">${num(remainUnit)}</td>
                <td class="px-1.5 py-2 text-center">
                    <input type="number" min="0" max="${remainUnit}" step="1" value="${prefill}"
                        class="return-qty-input w-20 text-center border-2 border-rose-300 rounded-lg text-sm font-bold h-9 focus:outline-none focus:ring-2 focus:ring-rose-400"
                        data-item-idx="${idx}" ${disabled}>
                </td>
                <td class="px-1.5 py-2 text-right whitespace-nowrap" data-return-line-amount="${idx}">—</td>
            </tr>
        `;
    }).join('');

    return `
        <div class="overflow-x-auto -mx-1">
            <table class="w-full text-sm table-auto">
                <thead>
                    <tr class="bg-gray-50 text-gray-600 text-xs uppercase">
                        <th class="px-1.5 py-2 font-semibold whitespace-nowrap text-center">STT</th>
                        <th class="px-1.5 py-2 font-semibold whitespace-nowrap text-left">Mã hàng</th>
                        <th class="px-1.5 py-2 font-semibold text-left w-full">Tên hàng</th>
                        <th class="px-1.5 py-2 font-semibold whitespace-nowrap text-center">ĐVT</th>
                        <th class="px-1.5 py-2 font-semibold whitespace-nowrap text-right">Đơn giá</th>
                        <th class="px-1.5 py-2 font-semibold whitespace-nowrap text-right">CK</th>
                        <th class="px-1.5 py-2 font-semibold whitespace-nowrap text-center">Đã bán</th>
                        <th class="px-1.5 py-2 font-semibold whitespace-nowrap text-center">Đã hoàn</th>
                        <th class="px-1.5 py-2 font-semibold whitespace-nowrap text-center">Còn lại</th>
                        <th class="px-1.5 py-2 font-semibold whitespace-nowrap text-center text-rose-600">SL hoàn</th>
                        <th class="px-1.5 py-2 font-semibold whitespace-nowrap text-right">Tiền hoàn</th>
                    </tr>
                </thead>
                <tbody>${rows}</tbody>
            </table>
        </div>
        <p class="mt-2 text-xs text-gray-500">
            Đơn giá và chiết khấu lấy nguyên từ phiếu bán, không sửa được. Số lượng tính theo
            <strong>đúng ĐVT lúc bán</strong>.
        </p>
    `;
}

async function submitReturn() {
    const errEl = document.getElementById('return-modal-error');
    errEl.classList.add('hidden');
    const reason = document.getElementById('return-reason').value.trim();
    const returnItems = [];

    returnModalItems.forEach((item, idx) => {
        const qtyInput = document.querySelector(`.return-qty-input[data-item-idx="${idx}"]`);
        if (!qtyInput) return;
        const unitQty = clampReturnQtyInput(qtyInput, item);
        if (!(unitQty > 0)) return;

        /*
         * Ô nhập là ĐVT BÁN (1 vỉ), còn kho ghi sổ theo đơn vị nhỏ nhất (4 hộp)
         * — phải nhân lại tỷ lệ trước khi gửi, không thì hoàn 1 vỉ mà kho chỉ
         * trừ 1 hộp.
         */
        const ratio = Math.max(1, Number(item.unit_ratio || 1));
        returnItems.push({
            source_item_id: item.source_item_id,
            local_product_name_id: item.local_product_name_id,
            return_qty: unitQty * ratio,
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

    /*
     * ─── CHẾ ĐỘ ĐỐI TRỪ: KHÔNG TẠO PHIẾU Ở ĐÂY ──────────────────────────
     *
     * Chỉ chuyển danh sách hàng hoàn sang màn bán hàng. Phiếu hoàn và phiếu
     * bán mới được tạo CÙNG MỘT LÚC khi thanh toán.
     *
     * Tạo phiếu hoàn ngay tại đây rồi mới đi bán sẽ để lại phiếu hoàn mồ côi
     * mỗi lần nhân viên bỏ dở giữa chừng — mà bỏ dở là chuyện thường: khách
     * đổi ý, không tìm được hàng thay thế, hết tồn.
     */
    if (returnModalOffsetMode) {
        /*
         * Tiền hoàn tính lại từ ĐÚNG hàm đang vẽ ra cột "Tiền hoàn" trên màn
         * hình. Cộng tay ở đây là tự tạo cơ hội cho hai con số lệch nhau, mà
         * nhân viên thì đối chiếu bằng con số họ nhìn thấy.
         */
        let refundTotal = 0;
        returnModalItems.forEach((item, idx) => {
            const input = document.querySelector(`.return-qty-input[data-item-idx="${idx}"]`);
            const unitQty = input ? (parseFloat(input.value) || 0) : 0;
            refundTotal += getReturnLineAmount(item, unitQty);
        });

        window.parent.postMessage({
            type: 'tgs_pos_exchange_start',
            payload: {
                saleLedgerId: returnModalSaleLedgerId,
                exportLedgerId: 0,
                saleCode: (currentOrderDetail && currentOrderDetail.code) || '',
                returnItems: returnItems,
                refundTotal: Math.round(refundTotal),
                reason: reason,
            },
        }, window.location.origin);

        returnModalOffsetMode = false;
        closeReturnModal();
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

        /*
         * ─── HOÀN XONG LÀ XONG, THUẾ GỬI SAU ────────────────────────────────
         *
         * Trước đây hoàn xong là mở ngay màn xem trước hoá đơn điều chỉnh, bắt
         * nhân viên xử lý tại chỗ. Nhưng đó lại đúng là khâu hay hỏng nhất —
         * INVOICE_NULL, mã số thuế người mua sai, hoá đơn gốc chưa được CQT cấp
         * mã — và bắt xử lý mấy thứ đó trong lúc khách đang đứng chờ là ngược.
         *
         * Bỏ được vì MỌI lần hoàn đều đã ghi một dòng vào hàng đợi thuế (xem
         * upsert_queue trong class-tgs-viettel-invoice-return-adjustment.php,
         * kể cả nhánh blocked lẫn skipped). Không mất phiếu nào; kế toán vào
         * màn Gửi thuế xử lý sau, ở đó có sẵn xem lại, bỏ tích dòng, gửi lại.
         *
         * Kho và tiền đã xong tại đây — đó mới là việc của quầy.
         */
        const taxAdjustment = data?.data?.tax_adjustment || { status: 'not_required' };
        const taxStatus = taxAdjustment.status || 'not_required';
        const message = data?.data?.message || 'Đã hoàn hàng thành công.';

        notifyReturnDone(message, taxStatus, taxAdjustment);

    } catch (err) {
        errEl.textContent = err.message;
        errEl.classList.remove('hidden');
        submitBtn.disabled = false;
        submitBtn.textContent = 'Xác nhận hoàn';
    }
}

/**
 * Báo kết quả hoàn, và nói rõ hoá đơn điều chỉnh nằm ở đâu.
 *
 * Không im lặng, cũng không kéo nhân viên vào màn gửi thuế. Chỉ một câu cho
 * biết phiếu đang ở đâu để lát nữa kế toán tìm.
 */
function notifyReturnDone(message, taxStatus, taxAdjustment) {
    const NOTES = {
        not_required: 'Đơn này không có hoá đơn thuế để điều chỉnh.',
        skipped: 'Đơn này không có dòng nào đã kê thuế nên không cần hoá đơn điều chỉnh.',
        blocked: 'Hoá đơn điều chỉnh CHƯA gửi được — vào màn Gửi thuế để xem lý do và gửi lại.',
        error: 'Hoá đơn điều chỉnh CHƯA gửi được — vào màn Gửi thuế để xem lý do và gửi lại.',
    };

    const note = NOTES[taxStatus]
        || 'Hoá đơn điều chỉnh đã được xếp hàng — gửi ở màn Gửi thuế khi rảnh.';

    const detail = String((taxAdjustment && taxAdjustment.message) || '').trim();

    alert(message + '\n\n' + note + (detail !== '' ? '\n(' + detail + ')' : ''));
}


function initEvents() {
    document.querySelectorAll('[data-order-detail-close]').forEach((button) => {
        button.addEventListener('click', closeOrderDetail);
    });
    document.getElementById('reprint-btn')?.addEventListener('click', reprintOrder);
    document.getElementById('detail-payments-btn')?.addEventListener('click', () => {
        if (!currentOrderDetail || typeof window.tgsOpenPaymentHistory !== 'function') return;
        window.tgsOpenPaymentHistory(Number(currentOrderDetail.id || 0));
    });
    document.getElementById('detail-note-btn')?.addEventListener('click', openOrderNoteFromDetail);
    document.getElementById('detail-return-btn')?.addEventListener('click', openReturnModalFromDetail);
    document.getElementById('detail-offset-return-btn')?.addEventListener('click', openOffsetReturnFromDetail);

    document.querySelectorAll('.column-filter').forEach((input) => {
        const onFilterChanged = (event) => {
            const key = event.target.getAttribute('data-col-filter');
            if (!key || !(key in columnFilters)) return;
            columnFilters[key] = event.target.value || '';
            window.clearTimeout(orderFilterTimer);
            orderFilterTimer = window.setTimeout(() => loadOrders(1), 300);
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
    const returnBtn = document.getElementById('detail-return-btn');
    if (!returnBtn) return;

    if (returnBtn) {
        const hasReturn = !!currentOrderDetail && Number(currentOrderDetail.has_return || 0) > 0;
        const eligibility = getReturnEligibilityInfo(currentOrderDetail);
        const deadlineText = eligibility.deadline ? formatDateTime(eligibility.deadline) : '';

        /*
         * ─── ĐÃ HOÀN MỘT LẦN VẪN PHẢI CHO HOÀN TIẾP ─────────────────────────
         *
         * Bản cũ khoá nút ngay khi đơn có phiếu hoàn. Nhưng một đơn thường hoàn
         * làm nhiều đợt: hoàn hàng chính trước (có hoá đơn điều chỉnh, cần giải
         * trình), rồi mới hoàn mấy mã nội bộ không lên thuế. Khoá nút là chặn
         * luôn đợt sau, nhân viên không còn đường nào.
         *
         * Chỉ CÒN chặn khi hết hạn hoàn. Việc "còn gì để hoàn nữa không" đã có
         * bảng trong modal lo: dòng nào hết số thì ô nhập tự mờ, hết sạch thì
         * báo "Đơn này đã hoàn toàn bộ sản phẩm".
         */
        const canReturn = eligibility.eligible;

        returnBtn.disabled = !canReturn;
        returnBtn.textContent = canReturn
            ? (hasReturn ? 'Hoàn tiếp' : 'Hoàn hàng')
            : 'Quá hạn hoàn';
        returnBtn.title = canReturn
            ? (hasReturn
                ? `Đơn này đã có phiếu hoàn — vẫn hoàn tiếp được phần còn lại.${deadlineText ? ` Được hoàn đến hết ${deadlineText}.` : ''}`
                : (deadlineText ? `Được hoàn đến hết ${deadlineText}.` : ''))
            : (deadlineText
                ? `Chỉ được hoàn trong vòng 3 ngày làm việc, đến hết ${deadlineText}.`
                : 'Đơn đã quá hạn hoàn.');
        returnBtn.classList.toggle('opacity-50', !canReturn);
        returnBtn.classList.toggle('cursor-not-allowed', !canReturn);
        returnBtn.classList.toggle('hover:bg-rose-600', canReturn);
    }
}

/*
 * ═══════════════════════════════════════════════════════════════════════════
 * MODAL HOÀN CHẠY HAI CHẾ ĐỘ
 * ═══════════════════════════════════════════════════════════════════════════
 *
 *   false → hoàn thẳng: gọi tgs_pos_return_create, xong là xong.
 *   true  → đối trừ: KHÔNG tạo phiếu gì ở đây cả, chỉ gửi danh sách hàng hoàn
 *           sang màn bán hàng. Phiếu hoàn và phiếu bán mới được tạo CÙNG LÚC
 *           lúc thanh toán, để không có cửa nào tạo ra phiếu hoàn mồ côi khi
 *           nhân viên bỏ dở giữa chừng.
 */
let returnModalOffsetMode = false;

function openOffsetReturnFromDetail() {
    returnModalOffsetMode = true;
    openReturnModalFromDetail();
}

function openReturnModalFromDetail() {
    const orderId = Number((currentOrderDetail && currentOrderDetail.id) || 0);

    /*
     * ─── KHÔNG CHẶN ĐƠN ĐÃ TỪNG HOÀN ────────────────────────────────
     *
     * Ở đây từng có `if (has_return > 0) return;` — sót lại từ hồi nút bị
     * khoá sau lần hoàn đầu tiên. Khi mở cho hoàn nhiều đợt, nhãn nút đổi
     * thành "Hoàn tiếp" nhưng dòng chặn vẫn còn — mà nhãn đó CHỈ xuất hiện
     * đúng lúc has_return > 0. Nên nút "Hoàn tiếp" chưa bao giờ chạy được,
     * bấm vào im lặng tuyệt đối.
     *
     * Việc "còn gì để hoàn nữa không" đã có bảng trong modal lo: dòng nào
     * hết số thì ô nhập tự mờ, hết sạch thì báo đã hoàn toàn bộ.
     */

    const eligibility = getReturnEligibilityInfo(currentOrderDetail);
    if (!eligibility.eligible) {
        const deadlineText = eligibility.deadline ? formatDateTime(eligibility.deadline) : '';
        alert(deadlineText ?
            `Ch\u1ec9 \u0111\u01b0\u1ee3c ho\u00e0n h\u00e0ng trong v\u00f2ng 3 ng\u00e0y l\u00e0m vi\u1ec7c, \u0111\u1ebfn h\u1ebft ${deadlineText}.` :
            '\u0110\u01a1n n\u00e0y \u0111\u00e3 qu\u00e1 h\u1ea1n ho\u00e0n h\u00e0ng.');
        return;
    }

    // Thiếu mã đơn thì PHẢI nói, đừng lặp lại đúng cái bẫy im lặng ở trên
    if (orderId <= 0) {
        alert('Không xác định được phiếu bán hàng để hoàn. Tải lại trang rồi thử lại.');
        return;
    }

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

document.getElementById('orders-table')?.addEventListener('pos:excel-export-all', function(event) {
    event.detail.handled = true;
    (async () => {
        const startDate = document.getElementById('order-start-date').value;
        const endDate = document.getElementById('order-end-date').value;
        const safeStart = startDate <= endDate ? startDate : endDate;
        const safeEnd = startDate <= endDate ? endDate : startDate;
        const rows = await window.TGSPosPagination.collectAll(async (page) => {
            const fd = new FormData();
            fd.append('action', 'tgs_pos_list_orders');
            fd.append('nonce', nonce);
            fd.append('page', String(page));
            fd.append('per_page', '50');
            fd.append('date_filter', 'custom');
            fd.append('start_date', safeStart);
            fd.append('end_date', safeEnd);
            fd.append('column_filters', JSON.stringify(columnFilters));
            const response = await fetch(ajaxUrl, { method: 'POST', body: fd });
            const json = await response.json();
            if (!json?.success) throw new Error(json?.data?.message || 'Không lấy được dữ liệu đơn hàng.');
            return { rows: json.data?.items || [], pagination: json.data?.pagination || {} };
        }, event.detail.onProgress);
        event.detail.resolve(rows.map((order, index) => [
            index + 1,
            order.code || '',
            order.customer_name || 'Khách lẻ',
            order.customer_phone || order.user_login || '-',
            order.payment_display_text || order.payment_method_label || getPaymentMethodText(order.payment_method),
            `${formatNumber(order.total || 0)}đ`,
            `${formatNumber(order.paid_total || 0)}đ`,
            renderDebtText(order),
            formatNumber(order.item_count || 0),
            formatDateTime(order.created_at),
            order.order_note || '',
        ]));
    })().catch(event.detail.reject);
});

document.addEventListener('DOMContentLoaded', () => {
    initEvents();
    loadOrders();
});
</script>

<?php tgs_pos_layout_footer(); ?>
