<?php
/**
 * Modal LỊCH SỬ THANH TOÁN & THU THÊM — dùng chung cho mọi màn xem lại bill.
 *
 * ── VÌ SAO LÀ PARTIAL DÙNG CHUNG ────────────────────────────────────────────
 *
 * Bill được xem lại ở nhiều nơi: trang Đơn hàng, Sổ chăm sóc khách hàng, Báo
 * cáo bán hàng, Sổ kho… Mỗi trang tự chép một bộ nút thì sớm muộn cũng lệch
 * nhau — đúng thứ vừa xảy ra: trang Đơn hàng có "Lịch sử thanh toán" còn các
 * trang kia không có.
 *
 * Nhúng file này một lần ở cuối trang, rồi gọi:
 *     tgsOpenPaymentHistory(orderId)
 *
 * Không phụ thuộc biến JS của trang: nonce/ajaxUrl đọc từ posCommonConfig.
 *
 * @package tgs_pos
 */

if (!defined('ABSPATH')) {
    exit;
}

// Nhúng nhiều lần trong một trang thì chỉ dựng một bộ
if (defined('TGS_POS_PAYMENT_HISTORY_MODAL_RENDERED')) {
    return;
}
define('TGS_POS_PAYMENT_HISTORY_MODAL_RENDERED', true);
?>
<!-- z-index đặt thẳng bằng style: bản Tailwind của POS là file build sẵn, class
     kiểu z-[60] không có trong đó nên modal sẽ không có z-index và bị màn xem
     bill (z-50) đè lên. Số 1200 nằm trên mọi modal đang dùng trong POS. -->
<div id="tgs-payment-history-modal" class="fixed inset-0 items-center justify-center p-4 hidden"
    style="z-index: 1200;">
    <button type="button" class="fixed inset-0 bg-black bg-opacity-50" onclick="tgsClosePaymentHistory()"
        aria-label="Đóng lịch sử thanh toán"></button>
    <div class="relative bg-white rounded-2xl w-full max-w-lg max-h-[90vh] flex flex-col overflow-hidden shadow-2xl">
        <div class="px-5 py-4 border-b border-gray-200 flex items-center justify-between">
            <div>
                <h3 class="text-lg font-bold text-gray-900 mb-0">Lịch sử thanh toán</h3>
                <p class="text-xs text-gray-500 mt-0.5" id="tgs-payment-history-code">—</p>
            </div>
            <button type="button" onclick="tgsClosePaymentHistory()"
                class="w-9 h-9 rounded-full hover:bg-gray-100 text-gray-500 text-xl leading-none">✕</button>
        </div>

        <div class="px-5 py-3 grid grid-cols-3 gap-2 border-b border-gray-100 bg-gray-50 text-center">
            <div>
                <div class="text-[11px] text-gray-500">Tiền hàng</div>
                <div class="text-sm font-bold text-gray-900" id="tgs-payment-history-total">0đ</div>
            </div>
            <div>
                <div class="text-[11px] text-gray-500">Đã thu</div>
                <div class="text-sm font-bold text-emerald-700" id="tgs-payment-history-paid">0đ</div>
            </div>
            <div>
                <div class="text-[11px] text-gray-500">Còn nợ</div>
                <div class="text-sm font-bold" id="tgs-payment-history-debt">0đ</div>
            </div>
        </div>

        <div id="tgs-payment-history-body" class="flex-1 overflow-y-auto px-5 py-4 space-y-2"></div>

        <div id="tgs-payment-history-error"
            class="hidden mx-5 mb-2 px-4 py-2 bg-red-50 border border-red-200 rounded-lg text-sm text-red-700"></div>

        <!-- Ô thu thêm CHỈ hiện khi còn thiếu; thu dôi thì không có gì để thu -->
        <div id="tgs-payment-history-collect" class="hidden px-5 pb-5 pt-3 border-t border-gray-100 space-y-3">
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Số tiền thu thêm</label>
                    <input type="text" inputmode="numeric" id="tgs-payment-history-amount"
                        class="w-full border border-gray-300 rounded-lg text-sm px-3 py-2 h-10 text-right font-bold focus:outline-none focus:ring-2 focus:ring-indigo-400">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Hình thức</label>
                    <select id="tgs-payment-history-method"
                        class="w-full border border-gray-300 rounded-lg text-sm px-3 py-2 h-10 bg-white focus:outline-none focus:ring-2 focus:ring-indigo-400">
                        <option value="cash">Tiền mặt</option>
                        <option value="bank_transfer">Chuyển khoản</option>
                        <option value="card">Thẻ</option>
                    </select>
                </div>
            </div>
            <button type="button" id="tgs-payment-history-submit" onclick="tgsSubmitExtraPayment()"
                class="w-full h-11 bg-indigo-500 rounded-xl text-sm font-bold text-white hover:bg-indigo-600 disabled:opacity-50">
                Thu thêm của khách
            </button>
        </div>
    </div>
</div>

<!-- QR thu công nợ nằm trên modal lịch sử. Không bấm nền để đóng nhằm tránh xác nhận nhầm. -->
<div id="tgs-extra-payment-qr-modal" class="fixed inset-0 items-center justify-center p-4 hidden"
    style="z-index: 1300;">
    <div class="fixed inset-0 bg-black bg-opacity-60" aria-hidden="true"></div>
    <div class="relative bg-white rounded-2xl w-full max-w-md max-h-[94vh] flex flex-col overflow-hidden shadow-2xl">
        <div class="px-5 py-4 border-b border-gray-200 flex items-center justify-between gap-3">
            <div>
                <h3 class="text-lg font-bold text-gray-900 mb-0">Quét mã chuyển khoản</h3>
                <p class="text-xs text-gray-500 mt-0.5" id="tgs-extra-payment-qr-order">—</p>
            </div>
            <button type="button" onclick="tgsCloseExtraPaymentQr()"
                class="w-9 h-9 rounded-full border border-gray-300 hover:bg-gray-100 text-gray-600 text-xl leading-none">×</button>
        </div>

        <div class="overflow-y-auto px-5 py-4">
            <div id="tgs-extra-payment-qr-loading"
                class="h-72 rounded-xl bg-gray-50 border border-gray-200 flex flex-col items-center justify-center gap-3 text-sm text-gray-500">
                <span class="w-8 h-8 rounded-full border-4 border-gray-200 border-t-indigo-600 animate-spin"></span>
                Đang tạo mã QR...
            </div>

            <div id="tgs-extra-payment-qr-content" class="hidden">
                <div class="text-center mb-3">
                    <div class="text-xs text-gray-500">Số tiền xác nhận</div>
                    <div class="text-2xl font-extrabold text-indigo-700" id="tgs-extra-payment-qr-amount">0đ</div>
                </div>
                <div class="rounded-xl bg-gray-50 border border-gray-200 p-3 flex justify-center">
                    <img id="tgs-extra-payment-qr-image" class="block w-64 h-64 object-contain" alt="Mã QR chuyển khoản">
                </div>
                <div class="mt-4 rounded-xl bg-blue-50 border border-blue-100 px-4 py-3 space-y-1.5 text-sm text-gray-800">
                    <p class="m-0"><strong>Ngân hàng:</strong> <span id="tgs-extra-payment-qr-bank">—</span></p>
                    <p class="m-0"><strong>Số TK:</strong> <span id="tgs-extra-payment-qr-account">—</span></p>
                    <p class="m-0"><strong>Chủ TK:</strong> <span id="tgs-extra-payment-qr-holder">—</span></p>
                    <p class="m-0"><strong>Nội dung CK:</strong> <span id="tgs-extra-payment-qr-memo" class="font-bold">—</span></p>
                </div>
            </div>

            <div id="tgs-extra-payment-qr-error"
                class="hidden mt-3 px-4 py-2 bg-red-50 border border-red-200 rounded-lg text-sm text-red-700"></div>
        </div>

        <div class="px-5 py-4 border-t border-gray-200 grid grid-cols-2 gap-3">
            <button type="button" onclick="tgsCloseExtraPaymentQr()"
                class="h-11 rounded-xl border border-gray-300 text-sm font-semibold text-gray-700 hover:bg-gray-50">Hủy</button>
            <button type="button" id="tgs-extra-payment-qr-confirm" onclick="tgsConfirmExtraPaymentQr()" disabled
                class="h-11 rounded-xl bg-indigo-600 text-sm font-bold text-white hover:bg-indigo-700 disabled:opacity-50">
                Đã thanh toán
            </button>
        </div>
    </div>
</div>

<script>
(function () {
    if (window.tgsOpenPaymentHistory) {
        return;
    }

    var currentPayload = null;
    var qrState = null;

    function config() {
        return window.posCommonConfig || window.posTailwindConfig || {};
    }

    function ajaxUrl() {
        return config().ajaxUrl || '/wp-admin/admin-ajax.php';
    }

    function nonce() {
        return config().nonce || '';
    }

    function fmt(number) {
        var rounded = Math.round(Number(number) || 0);
        return rounded.toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    }

    function esc(value) {
        return String(value === null || value === undefined ? '' : value)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#039;');
    }

    function fmtTime(value) {
        var raw = String(value || '').trim();
        if (!raw) return '';
        var parsed = new Date(raw.replace(' ', 'T'));
        if (isNaN(parsed.getTime())) return raw;
        var pad = function (n) { return String(n).padStart(2, '0'); };
        return pad(parsed.getDate()) + '/' + pad(parsed.getMonth() + 1) + '/' + parsed.getFullYear()
            + ' ' + pad(parsed.getHours()) + ':' + pad(parsed.getMinutes());
    }

    function el(id) {
        return document.getElementById(id);
    }

    function readAmount() {
        return Number(String(el('tgs-payment-history-amount').value || '').replace(/\D/g, ''));
    }

    function showHistoryError(message) {
        var errEl = el('tgs-payment-history-error');
        errEl.textContent = message;
        errEl.classList.remove('hidden');
    }

    function newRequestKey() {
        return 'extra_' + Number(currentPayload && currentPayload.order_id || 0) + '_'
            + Date.now() + '_' + Math.random().toString(36).slice(2, 10);
    }

    function render(payload) {
        currentPayload = payload;

        el('tgs-payment-history-code').textContent = payload.sale_code || '';
        el('tgs-payment-history-total').textContent = fmt(payload.order_total) + 'đ';
        el('tgs-payment-history-paid').textContent = fmt(payload.paid_total) + 'đ';

        /*
         * Còn nợ đọc theo ba trạng thái:
         *   > 0 khách còn thiếu (đỏ) · < 0 thu dôi do làm tròn/khách bo (xanh)
         *   = 0 khớp
         */
        var debt = Math.round(Number(payload.debt_total) || 0);
        var debtEl = el('tgs-payment-history-debt');
        debtEl.textContent = (debt < 0 ? '+' + fmt(Math.abs(debt)) : fmt(debt)) + 'đ';
        debtEl.className = 'text-sm font-bold ' + (debt > 0 ? 'text-red-600' : (debt < 0 ? 'text-emerald-600' : 'text-gray-400'));

        var payments = Array.isArray(payload.payments) ? payload.payments : [];
        el('tgs-payment-history-body').innerHTML = payments.length === 0
            ? '<p class="text-sm text-gray-400 text-center py-4">Đơn này chưa có phiếu thu nào.</p>'
            : payments.map(function (item) {
                return '<div class="border rounded-lg px-3 py-2 flex items-start justify-between gap-3">'
                    + '<div class="min-w-0">'
                    + '<div class="text-sm font-semibold text-gray-900">' + esc(item.method_label)
                    + (item.is_extra ? ' <span class="ml-1 text-[10px] font-bold text-indigo-700 bg-indigo-100 border border-indigo-300 rounded px-1.5 py-0.5">THU THÊM</span>' : '')
                    + '</div>'
                    + '<div class="text-xs text-gray-500 font-mono">' + esc(item.code) + '</div>'
                    + '<div class="text-xs text-gray-400">' + esc(fmtTime(item.created_at))
                    + (item.cashier_name ? ' · ' + esc(item.cashier_name) : '') + '</div>'
                    + '</div>'
                    + '<div class="text-sm font-bold text-emerald-700 flex-shrink-0">' + fmt(item.amount) + 'đ</div>'
                    + '</div>';
            }).join('');

        var collectBox = el('tgs-payment-history-collect');
        var amountInput = el('tgs-payment-history-amount');
        if (debt > 0) {
            collectBox.classList.remove('hidden');
            amountInput.value = fmt(debt);
        } else {
            collectBox.classList.add('hidden');
            amountInput.value = '';
        }
    }

    window.tgsOpenPaymentHistory = async function (orderId) {
        var id = Number(orderId || 0);
        if (!id) return;

        var modal = el('tgs-payment-history-modal');
        var body = el('tgs-payment-history-body');
        var errEl = el('tgs-payment-history-error');

        errEl.classList.add('hidden');
        body.innerHTML = '<p class="text-center text-gray-500 py-6">Đang tải...</p>';
        modal.classList.remove('hidden');
        modal.classList.add('flex');

        try {
            var fd = new FormData();
            fd.append('action', 'tgs_pos_get_order_payments');
            fd.append('nonce', nonce());
            fd.append('order_id', String(id));

            var res = await fetch(ajaxUrl(), { method: 'POST', body: fd, credentials: 'same-origin' });
            var data = await res.json();
            if (!data || !data.success) {
                throw new Error((data && data.data && data.data.message) || 'Không tải được lịch sử thanh toán');
            }

            render(data.data);
        } catch (error) {
            body.innerHTML = '';
            errEl.textContent = error.message;
            errEl.classList.remove('hidden');
        }
    };

    window.tgsClosePaymentHistory = function () {
        window.tgsCloseExtraPaymentQr();
        var modal = el('tgs-payment-history-modal');
        modal.classList.add('hidden');
        modal.classList.remove('flex');
        el('tgs-payment-history-error').classList.add('hidden');
        currentPayload = null;
    };

    async function saveExtraPayment(amount, method, paymentRequest) {
        if (!currentPayload) return false;

        var btn = el('tgs-payment-history-submit');
        var errEl = el('tgs-payment-history-error');
        errEl.classList.add('hidden');
        btn.disabled = true;
        btn.textContent = 'Đang lưu...';

        try {
            var fd = new FormData();
            fd.append('action', 'tgs_pos_add_order_payment');
            fd.append('nonce', nonce());
            fd.append('order_id', String(currentPayload.order_id));
            fd.append('amount', String(amount));
            fd.append('method', method);
            if (paymentRequest) {
                fd.append('payment_request_id', String(paymentRequest.payment_id));
                fd.append('request_key', String(paymentRequest.request_key));
            }

            var res = await fetch(ajaxUrl(), { method: 'POST', body: fd, credentials: 'same-origin' });
            var data = await res.json();
            if (!data || !data.success) {
                throw new Error((data && data.data && data.data.message) || 'Không thu thêm được');
            }

            render(data.data.payments);
            if (typeof window.loadOrders === 'function') {
                window.loadOrders();
            }
            return true;
        } catch (error) {
            errEl.textContent = error.message;
            errEl.classList.remove('hidden');
            throw error;
        } finally {
            btn.disabled = false;
            btn.textContent = 'Thu thêm của khách';
        }
    }

    window.tgsOpenExtraPaymentQr = async function () {
        if (!currentPayload) return;

        var amount = readAmount();
        var debt = Math.round(Number(currentPayload.debt_total) || 0);
        if (!amount || amount <= 0) {
            showHistoryError('Nhập số tiền chuyển khoản.');
            return;
        }
        if (amount > debt) {
            showHistoryError('Số tiền chuyển khoản không được vượt quá công nợ còn lại.');
            return;
        }

        var modal = el('tgs-extra-payment-qr-modal');
        var errorBox = el('tgs-extra-payment-qr-error');
        var confirmButton = el('tgs-extra-payment-qr-confirm');
        var requestKey = newRequestKey();
        qrState = null;
        errorBox.classList.add('hidden');
        el('tgs-extra-payment-qr-content').classList.add('hidden');
        el('tgs-extra-payment-qr-loading').classList.remove('hidden');
        el('tgs-extra-payment-qr-order').textContent = currentPayload.sale_code || '';
        confirmButton.disabled = true;
        confirmButton.textContent = 'Đã thanh toán';
        modal.classList.remove('hidden');
        modal.classList.add('flex');

        try {
            var fd = new FormData();
            fd.append('action', 'tgs_pos_create_order_payment_qr');
            fd.append('nonce', nonce());
            fd.append('order_id', String(currentPayload.order_id));
            fd.append('amount', String(amount));
            fd.append('request_key', requestKey);

            var res = await fetch(ajaxUrl(), { method: 'POST', body: fd, credentials: 'same-origin' });
            var data = await res.json();
            if (!data || !data.success || !data.data || !data.data.qr_url) {
                throw new Error((data && data.data && data.data.message) || 'Không tạo được mã QR chuyển khoản.');
            }

            qrState = data.data;
            var info = qrState.gateway_info || {};
            el('tgs-extra-payment-qr-amount').textContent = fmt(qrState.amount) + 'đ';
            el('tgs-extra-payment-qr-image').src = qrState.qr_url;
            el('tgs-extra-payment-qr-bank').textContent = info.bank_name || info.bank_id || '—';
            el('tgs-extra-payment-qr-account').textContent = info.account_number || '—';
            el('tgs-extra-payment-qr-holder').textContent = info.account_name || '—';
            el('tgs-extra-payment-qr-memo').textContent = info.content || '—';
            el('tgs-extra-payment-qr-loading').classList.add('hidden');
            el('tgs-extra-payment-qr-content').classList.remove('hidden');
            confirmButton.disabled = false;
        } catch (error) {
            el('tgs-extra-payment-qr-loading').classList.add('hidden');
            errorBox.textContent = error.message;
            errorBox.classList.remove('hidden');
        }
    };

    window.tgsCloseExtraPaymentQr = function () {
        var modal = el('tgs-extra-payment-qr-modal');
        if (!modal) return;
        modal.classList.add('hidden');
        modal.classList.remove('flex');
        qrState = null;
    };

    window.tgsConfirmExtraPaymentQr = async function () {
        if (!qrState) return;

        var confirmButton = el('tgs-extra-payment-qr-confirm');
        var errorBox = el('tgs-extra-payment-qr-error');
        confirmButton.disabled = true;
        confirmButton.textContent = 'Đang xác nhận...';
        errorBox.classList.add('hidden');

        try {
            await saveExtraPayment(Number(qrState.amount || 0), 'bank_transfer', qrState);
            window.tgsCloseExtraPaymentQr();
        } catch (error) {
            errorBox.textContent = error.message;
            errorBox.classList.remove('hidden');
            confirmButton.disabled = false;
            confirmButton.textContent = 'Đã thanh toán';
        }
    };

    window.tgsSubmitExtraPayment = async function () {
        if (!currentPayload) return;

        var amount = readAmount();
        var method = el('tgs-payment-history-method').value || 'cash';
        el('tgs-payment-history-error').classList.add('hidden');

        if (!amount || amount <= 0) {
            showHistoryError('Nhập số tiền thu thêm.');
            return;
        }

        if (method === 'bank_transfer') {
            await window.tgsOpenExtraPaymentQr();
            return;
        }

        try {
            await saveExtraPayment(amount, method, null);
        } catch (error) {
            // saveExtraPayment already shows the actionable error.
        }
    };

    el('tgs-payment-history-method').addEventListener('change', function (event) {
        if (event.target.value === 'bank_transfer') {
            window.tgsOpenExtraPaymentQr();
        }
    });
})();
</script>
