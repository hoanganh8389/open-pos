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
    <div class="relative bg-white rounded-2xl w-full max-w-4xl flex flex-col overflow-hidden shadow-2xl"
        style="max-height: 90vh;">
        <div class="px-5 py-4 border-b border-gray-200 flex items-center justify-between shrink-0">
            <div>
                <h3 class="text-lg font-bold text-gray-900 mb-0">Lịch sử thanh toán</h3>
                <p class="text-xs text-gray-500 mt-0.5" id="tgs-payment-history-code">—</p>
            </div>
            <button type="button" onclick="tgsClosePaymentHistory()"
                class="w-9 h-9 rounded-full hover:bg-gray-100 text-gray-500 text-xl leading-none">✕</button>
        </div>

        <div class="px-5 py-3 grid grid-cols-3 gap-2 border-b border-gray-100 bg-gray-50 text-center shrink-0">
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

        <!-- VÙNG CUỘN CHUNG: danh sách phiếu thu + ô thu thêm + bảng Đa HTTT + nút.
             Trước đây ô thu thêm nằm ngoài vùng cuộn nên khi mở Đa HTTT (dài) thì nút
             bị cắt, không kéo tới được. Gộp hết vào một vùng cuộn để luôn với tới. -->
        <div class="flex-1 overflow-y-auto min-h-0">
        <div id="tgs-payment-history-body" class="px-5 py-4 space-y-2"></div>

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
                        <option value="bank_transfer">QR VTB CT</option>
                        <option value="__multi__">Đa HTTT (chia nhỏ số tiền)</option>
                    </select>
                </div>
            </div>

            <!-- Panel Đa HTTT cho THU THÊM: chia đúng "Số tiền thu thêm" ra nhiều hình thức, không QR -->
            <div id="tgs-extra-multi-panel" class="hidden space-y-2 border-t border-gray-100 pt-3">
                <p class="text-[11px] text-gray-500 m-0">
                    Tick hình thức khách trả · phần còn lại tự dồn vào <strong>Tiền mặt</strong> ·
                    voucher có mệnh giá chỉ nhận bội số · có dòng <strong>QR VTB CT</strong> thì
                    bấm "Thu thêm" sẽ ra QR đúng số tiền dòng đó trước.
                </p>
                <div id="tgs-extra-multi-rows" class="space-y-1.5 overflow-y-auto pr-1" style="max-height: 14rem;"></div>
                <div class="flex items-center justify-between text-xs px-1">
                    <span class="text-gray-500">Đã nhập: <span id="tgs-extra-multi-entered" class="font-bold text-gray-800">0đ</span></span>
                    <span id="tgs-extra-multi-status" class="font-bold">—</span>
                </div>
            </div>

            <button type="button" id="tgs-payment-history-submit" onclick="tgsSubmitExtraPayment()"
                class="w-full h-11 bg-indigo-500 rounded-xl text-sm font-bold text-white hover:bg-indigo-600 disabled:opacity-50">
                Thu thêm của khách
            </button>
        </div>
        </div><!-- /VÙNG CUỘN CHUNG -->
    </div>
</div>

<!-- QR thu công nợ nằm trên modal lịch sử. Không bấm nền để đóng nhằm tránh xác nhận nhầm. -->
<div id="tgs-extra-payment-qr-modal" class="fixed inset-0 items-center justify-center p-4 hidden"
    style="z-index: 1300;">
    <div class="fixed inset-0 bg-black bg-opacity-60" aria-hidden="true"></div>
    <div class="relative bg-white rounded-2xl w-full max-w-md flex flex-col overflow-hidden shadow-2xl"
        style="max-height: 92vh;">
        <div class="px-5 py-4 border-b border-gray-200 flex items-center justify-between gap-3 shrink-0">
            <div>
                <h3 class="text-lg font-bold text-gray-900 mb-0">Quét mã chuyển khoản</h3>
                <p class="text-xs text-gray-500 mt-0.5" id="tgs-extra-payment-qr-order">—</p>
            </div>
            <button type="button" onclick="tgsCloseExtraPaymentQr()"
                class="w-9 h-9 rounded-full border border-gray-300 hover:bg-gray-100 text-gray-600 text-xl leading-none">×</button>
        </div>

        <div class="flex-1 min-h-0 overflow-y-auto px-5 py-4">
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

            <p id="tgs-extra-payment-qr-countdown"
                class="hidden mt-3 text-xs text-center text-gray-500">Mã QR có hiệu lực trong 5:00</p>
        </div>

        <div class="px-5 py-4 border-t border-gray-200 grid grid-cols-2 gap-3 shrink-0">
            <button type="button" onclick="tgsCloseExtraPaymentQr()"
                class="h-11 rounded-xl border border-gray-300 text-sm font-semibold text-gray-700 hover:bg-gray-50">Hủy</button>
            <button type="button" id="tgs-extra-payment-qr-regen" onclick="tgsRegenerateExtraPaymentQr()"
                class="hidden h-11 rounded-xl bg-amber-500 text-sm font-bold text-white hover:bg-amber-600">
                Tạo mã mới
            </button>
            <button type="button" id="tgs-extra-payment-qr-confirm" onclick="tgsConfirmExtraPaymentQr()" disabled
                class="h-11 rounded-xl bg-indigo-600 text-sm font-bold text-white hover:bg-indigo-700 disabled:opacity-50">
                Đã thanh toán
            </button>
        </div>
    </div>
</div>

<?php
/* ══════════════════════════════════════════════════════════════════════════
 * CÔNG CỤ TẠM (giai đoạn thử nghiệm) — SỬA HÌNH THỨC THANH TOÁN CỦA PHIẾU THU
 *
 * Bấm nhầm hình thức lúc bán, mà chữa bằng cách huỷ đơn bán lại thì mất luôn
 * dữ liệu đang cần xem. Nút "Sửa hình thức" ở mỗi dòng mở modal này.
 *
 * Ai đang đăng nhập POS cũng sửa được, kể cả shop — cố ý, xem phần "AI ĐƯỢC
 * SỬA" trong functions/ajax/class-tgs-pos-ajax-receipt-method.php. Ở đó cũng
 * ghi cách gỡ cả tính năng.
 *
 * Gỡ: xoá từ dòng này tới hết khối đánh dấu "HẾT CÔNG CỤ TẠM" bên dưới, cộng
 * thêm dòng nút "Sửa hình thức" trong render() (có chú thích đánh dấu).
 * ══════════════════════════════════════════════════════════════════════════ */
$tgs_receipt_method_options = class_exists('TGS_POS_Ajax_Receipt_Method')
    ? TGS_POS_Ajax_Receipt_Method::options()
    : [];

// HÌNH THỨC THANH TOÁN ĐỒNG BỘ (show_pos=1) cho panel Đa HTTT thu-thêm — CÙNG NGUỒN
// với phiếu bán (xem pos-layout-tailwind.php $tgs_htsoft_pms). Modal này là partial dùng
// chung (trang Đơn hàng không có posTailwindConfig.htsoftPaymentMethods) nên tự nạp ở đây.
$tgs_ph_htsoft_pms = [];
if (isset($wpdb)) {
    $__ph_pm_t = $wpdb->base_prefix . 'htsoft_hinhthuctt'; // global: chung toàn network
    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $__ph_pm_t)) === $__ph_pm_t) {
        foreach ((array) $wpdb->get_results(
            "SELECT HTTTID, HTTTTEN, NHID FROM {$__ph_pm_t}
              WHERE show_pos=1 AND HTTTTEN NOT IN (N'Tiền mặt', N'QR VTB CT', N'Đa HTTT')
              ORDER BY SortOrder, HTTTTEN",
            ARRAY_A
        ) as $__ph_pm) {
            $tgs_ph_htsoft_pms[] = [
                'value' => 'httt_' . $__ph_pm['HTTTID'],
                'label' => (string) $__ph_pm['HTTTTEN'],
                'nhid'  => (string) ($__ph_pm['NHID'] ?? ''),
            ];
        }
    }
}
?>
<script>
    /* Danh sách hình thức cho panel "Đa HTTT" — cùng nguồn với ô chọn ở trên. */
    window.tgsReceiptMethodOptions = <?php echo wp_json_encode(array_values(array_map(static function ($o) {
        return [
            'key' => (string) ($o['key'] ?? ''),
            'label' => (string) ($o['label'] ?? ''),
            'receipt' => (string) ($o['receipt'] ?? ($o['key'] ?? '')),
        ];
    }, $tgs_receipt_method_options))); ?>;
    /* HTTT đồng bộ (show_pos) cho panel Đa HTTT thu-thêm — khớp phiếu bán. */
    window.tgsExtraHtsoftPaymentMethods = <?php echo wp_json_encode($tgs_ph_htsoft_pms); ?>;
</script>
<div id="tgs-receipt-method-modal" class="fixed inset-0 items-center justify-center p-4 hidden"
    style="z-index: 1400;">
    <div class="fixed inset-0 bg-black bg-opacity-60" aria-hidden="true"></div>
    <div class="relative bg-white rounded-2xl w-full max-w-md flex flex-col shadow-2xl overflow-hidden"
        style="max-height: 90vh;">
        <div class="px-5 py-4 border-b border-gray-200">
            <h3 class="text-base font-bold text-gray-900 mb-0">Sửa hình thức thanh toán</h3>
            <p class="text-xs text-gray-500 mt-0.5" id="tgs-receipt-method-info">—</p>
        </div>

        <div class="px-5 py-4 space-y-3 overflow-y-auto" style="flex: 1 1 auto; min-height: 0;">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Hình thức mới</label>
                <!-- GỌN như phiếu bán: Tiền mặt / QR VTB CT / Đa HTTT. Muốn đổi sang HTTT
                     cụ thể (POS VTB CN…) hay tách nhiều loại thì vào "Đa HTTT". -->
                <select id="tgs-receipt-method-select"
                    class="w-full border border-gray-300 rounded-lg text-sm px-3 py-2 h-10 bg-white focus:outline-none focus:ring-2 focus:ring-indigo-400">
                    <option value="cash" data-receipt="cash">Tiền mặt</option>
                    <option value="bank_transfer" data-receipt="bank_transfer">QR VTB CT</option>
                    <option value="__multi__">Đa HTTT (chia nhỏ số tiền)</option>
                </select>
            </div>

            <!-- Panel Đa HTTT: chia đúng số tiền phiếu thu ra nhiều hình thức, không QR -->
            <div id="tgs-receipt-multi-panel" class="hidden space-y-2">
                <p class="text-[11px] text-gray-500 m-0">
                    Tick hình thức khách trả · số tiền còn lại tự dồn vào <strong>Tiền mặt</strong> ·
                    voucher có mệnh giá chỉ nhận bội số.
                </p>
                <div id="tgs-receipt-multi-rows" class="space-y-1.5 overflow-y-auto pr-1" style="max-height: 16rem;"></div>
                <div class="flex items-center justify-between text-xs px-1">
                    <span class="text-gray-500">Đã nhập: <span id="tgs-receipt-multi-entered" class="font-bold text-gray-800">0đ</span></span>
                    <span id="tgs-receipt-multi-status" class="font-bold">—</span>
                </div>
            </div>

            <p id="tgs-receipt-method-note"
                class="text-[11px] text-amber-700 bg-amber-50 border border-amber-200 rounded-lg px-3 py-2 m-0">
                Đổi hình thức là đổi số của báo cáo (quỹ tiền mặt, chuyển khoản, voucher).
                Số tiền phiếu thu giữ nguyên.
            </p>
            <div id="tgs-receipt-method-error"
                class="hidden px-3 py-2 bg-red-50 border border-red-200 rounded-lg text-sm text-red-700"></div>
        </div>

        <div class="px-5 py-4 border-t border-gray-200 grid grid-cols-2 gap-3">
            <button type="button" onclick="tgsCloseReceiptMethodEdit()"
                class="h-11 rounded-xl border border-gray-300 text-sm font-semibold text-gray-700 hover:bg-gray-50">Hủy</button>
            <button type="button" id="tgs-receipt-method-save" onclick="tgsSaveReceiptMethod()"
                class="h-11 rounded-xl bg-indigo-600 text-sm font-bold text-white hover:bg-indigo-700 disabled:opacity-50">
                Lưu
            </button>
        </div>
    </div>
</div>
<!-- HẾT CÔNG CỤ TẠM (phần khung) -->

<script>
(function () {
    if (window.tgsOpenPaymentHistory) {
        return;
    }

    var currentPayload = null;
    var qrState = null;
    var qrCountdownTimer = null;
    var qrExpiresAtTs = 0;
    var qrServerNowTs = 0;
    var qrClientBaseTs = 0;
    // true khi modal QR đang phục vụ DÒNG chuyển khoản của một cụm "Đa HTTT"
    // thu thêm (xác nhận xong thì gọi saveExtraPaymentMulti, không phải saveExtraPayment).
    var extraMultiQrMode = false;

    /*
     * "Hình thức" thu thêm phải đi sát với các cổng QR shop đã cấu hình
     * (ttck_up_<bank_id>, tên hiển thị đúng như menu HÌNH THỨC TT chính) chứ
     * không phải một mục "QR VTB CT" chung chung — thu đúng vào đúng số TK
     * shop đã khai, không phải TK đầu tiên bốc ngẫu nhiên.
     *
     * "Đa HTTT" thu thêm: chia đúng số tiền thu thêm ra nhiều hình thức. Dòng
     * "QR VTB CT" trong cụm VẪN đi qua QR động (tiền thật của khách đang vào)
     * — xem extraMulti* + saveExtraPaymentMulti + tgsConfirmExtraPaymentQr.
     */
    var gatewaysCache = null;
    var gatewaysPromise = null;
    var selectedGatewayId = '';

    function config() {
        return window.posCommonConfig || window.posTailwindConfig || {};
    }

    /* ─── Đếm ngược hạn dùng mã QR thu thêm (5 phút) ─────────────────────── */
    function stopExtraQrCountdown() {
        if (qrCountdownTimer) { clearInterval(qrCountdownTimer); qrCountdownTimer = null; }
    }

    function markExtraQrExpired() {
        stopExtraQrCountdown();
        var cd = el('tgs-extra-payment-qr-countdown');
        if (cd) { cd.textContent = 'Mã QR đã hết hạn'; cd.className = 'mt-3 text-xs text-center text-red-600 font-semibold'; }
        el('tgs-extra-payment-qr-image').style.visibility = 'hidden';
        el('tgs-extra-payment-qr-confirm').disabled = true;
        el('tgs-extra-payment-qr-regen').classList.remove('hidden');
    }

    function tickExtraQrCountdown() {
        var nowEst = qrServerNowTs + (Date.now() / 1000 - qrClientBaseTs);
        var left = Math.max(0, Math.round(qrExpiresAtTs - nowEst));
        var cd = el('tgs-extra-payment-qr-countdown');
        if (left <= 0) { markExtraQrExpired(); return; }
        if (cd) {
            cd.textContent = 'Mã QR có hiệu lực trong ' + Math.floor(left / 60) + ':' + String(left % 60).padStart(2, '0');
            cd.className = 'mt-3 text-xs text-center text-gray-500';
        }
    }

    function startExtraQrCountdown(state) {
        stopExtraQrCountdown();
        var nowClient = Date.now() / 1000;
        qrServerNowTs = Number(state && state.qr_server_now_ts) > 0 ? Number(state.qr_server_now_ts) : nowClient;
        qrExpiresAtTs = Number(state && state.qr_expires_at_ts) > 0
            ? Number(state.qr_expires_at_ts)
            : qrServerNowTs + Number(config().qrCountdownSeconds || 300);
        qrClientBaseTs = nowClient;

        el('tgs-extra-payment-qr-image').style.visibility = '';
        el('tgs-extra-payment-qr-regen').classList.add('hidden');
        el('tgs-extra-payment-qr-countdown').classList.remove('hidden');
        tickExtraQrCountdown();
        qrCountdownTimer = setInterval(tickExtraQrCountdown, 1000);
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

    /** Danh sách cổng QR shop đã cấu hình — cùng nguồn với menu HÌNH THỨC TT chính. */
    function fetchGateways() {
        if (gatewaysCache) return Promise.resolve(gatewaysCache);
        if (gatewaysPromise) return gatewaysPromise;

        var fd = new FormData();
        fd.append('action', 'tgs_pos_get_payment_gateways');
        fd.append('nonce', nonce());

        gatewaysPromise = fetch(ajaxUrl(), { method: 'POST', body: fd, credentials: 'same-origin' })
            .then(function (res) { return res.json(); })
            .then(function (data) {
                gatewaysCache = (data && data.success && Array.isArray(data.data)) ? data.data : [];
                return gatewaysCache;
            })
            .catch(function () {
                gatewaysCache = [];
                return gatewaysCache;
            })
            .finally(function () { gatewaysPromise = null; });

        return gatewaysPromise;
    }

    /** Mệnh giá voucher — khớp TGS_POS_Payment_Method::catalog() và SPLIT_VOUCHER_DENOMS. */
    var EXTRA_PAYMENT_VOUCHER_DENOMS = { voucher_20k: 20000, voucher_37k: 37000 };

    /* ══════════════════════════════════════════════════════════════════════
     * "ĐA HTTT" CHO THU THÊM — chia đúng "Số tiền thu thêm" ra nhiều hình thức.
     *
     * Khác panel "Sửa hình thức → Đa HTTT" (khối CÔNG CỤ TẠM bên dưới) ở chỗ:
     * đây TẠO MỚI toàn bộ phiếu thu, tổng = số tiền đang muốn thu thêm; không
     * có phiếu gốc để sửa, không ra QR động. Backend:
     * tgs_pos_add_order_payment_multi (class-tgs-pos-ajax-order.php).
     * ══════════════════════════════════════════════════════════════════════ */
    var EXTRA_MULTI_KEY = '__multi__';
    /*
     * Danh mục cho panel Đa HTTT thu-thêm = ĐÚNG NGUỒN với bảng chia ở phiếu bán:
     * Tiền mặt + QR VTB CT + các HÌNH THỨC ĐỒNG BỘ (show_pos) từ danh mục HTsoft
     * (posTailwindConfig.htsoftPaymentMethods, key 'httt_<HTTTID>') + voucher. KHÔNG có Thẻ.
     * Nhờ vậy hình thức khớp danh mục để đẩy chuẩn vào HTsoft. Xem getSplitBaseMethodOptions()
     * ở pos-split-payment.js.
     */
    function getExtraMultiMethods() {
        // Ưu tiên list tự nạp của modal (trang Đơn hàng không có posTailwindConfig);
        // fallback về config phiếu bán nếu có.
        var pms = Array.isArray(window.tgsExtraHtsoftPaymentMethods) && window.tgsExtraHtsoftPaymentMethods.length
            ? window.tgsExtraHtsoftPaymentMethods
            : ((window.posTailwindConfig && Array.isArray(window.posTailwindConfig.htsoftPaymentMethods))
                ? window.posTailwindConfig.htsoftPaymentMethods : []);
        var list = [
            { key: 'cash', label: 'Tiền mặt' },
            { key: 'bank_transfer', label: 'QR VTB CT' }
        ];
        pms.forEach(function (pm) {
            if (pm && pm.value) {
                list.push({ key: String(pm.value), label: pm.label || String(pm.value) });
            }
        });
        list.push({ key: 'voucher', label: 'Voucher' });
        list.push({ key: 'voucher_20k', label: 'Voucher 20K - TGS Dokma' });
        list.push({ key: 'voucher_37k', label: 'Voucher 37K - TGS Dokma' });
        var seen = {};
        return list.filter(function (m) {
            if (seen[m.key]) { return false; }
            seen[m.key] = true;
            return true;
        });
    }
    var extraMultiRows = []; // [{ key, label, active, amount }]

    function extraMultiTotal() {
        return Math.max(0, Math.round(readAmount()));
    }
    function extraIsBalanceRow(key) {
        return key === 'cash';
    }

    function buildExtraMultiRows() {
        var total = extraMultiTotal();
        extraMultiRows = getExtraMultiMethods().map(function (m) {
            return {
                key: m.key,
                label: m.label,
                active: extraIsBalanceRow(m.key),
                amount: extraIsBalanceRow(m.key) ? total : 0
            };
        });
    }

    function extraMultiSum(exceptKey) {
        return extraMultiRows.reduce(function (s, r) {
            if (!r.active || r.key === exceptKey) return s;
            return s + Math.max(0, Math.round(Number(r.amount) || 0));
        }, 0);
    }

    /* Dồn phần còn lại về dòng Tiền mặt để tổng luôn khớp. */
    function rebalanceExtraMulti() {
        var bal = extraMultiRows.find(function (r) { return extraIsBalanceRow(r.key); });
        if (!bal || !bal.active) return;
        bal.amount = Math.max(0, extraMultiTotal() - extraMultiSum('cash'));
    }

    /* Hỏi lại khi tích "Chuyển khoản" (TK công ty tổng NHCT09 – TMĐT). Dùng hàm chung nếu đã có. */
    function confirmCompanyTransfer(label) {
        if (typeof window.tgsConfirmCompanyTransfer === 'function') return window.tgsConfirmCompanyTransfer(label);
        if (String(label || '').trim().toLowerCase() !== 'chuyển khoản') return true;
        return window.confirm(
            '⚠ CHUYỂN KHOẢN = TIỀN VÀO TÀI KHOẢN CÔNG TY TỔNG\n'
            + 'NHCT09 · Vietinbank CN Hà Tây, HN (TMĐT)\n\n'
            + 'CHỈ chọn cho đơn THƯƠNG MẠI ĐIỆN TỬ (khách chuyển thẳng về tài khoản công ty).\n'
            + 'Khách quét QR tại shop → chọn "QR VTB CT", KHÔNG chọn ô này.\n\n'
            + 'Bấm OK nếu đúng là đơn thương mại điện tử.'
        );
    }

    function renderExtraMultiRows() {
        var box = el('tgs-extra-multi-rows');
        if (!box) return;
        box.innerHTML = extraMultiRows.map(function (r, i) {
            var denom = EXTRA_PAYMENT_VOUCHER_DENOMS[r.key] || 0;
            var hint = denom ? ' <span class="text-[10px] text-gray-400">×' + fmt(denom) + '</span>' : '';
            return '<label class="flex items-center gap-2 border rounded-lg px-2.5 py-1.5 '
                + (r.active ? 'border-indigo-300 bg-indigo-50' : 'border-gray-200') + '">'
                + '<input type="checkbox" data-xm-toggle="' + i + '" ' + (r.active ? 'checked' : '')
                + ' class="w-4 h-4 text-indigo-600 rounded">'
                + '<span class="flex-1 text-xs text-gray-800 truncate">' + esc(r.label) + hint + '</span>'
                + '<input type="text" inputmode="numeric" data-xm-amount="' + i + '" '
                + (r.active ? '' : 'disabled ')
                + 'value="' + (r.active ? fmt(r.amount) : '') + '" '
                + 'class="w-28 border border-gray-300 rounded-md text-sm px-2 py-1 h-8 text-right font-semibold '
                + 'focus:outline-none focus:ring-2 focus:ring-indigo-400 disabled:bg-gray-100">'
                + '</label>';
        }).join('');

        box.querySelectorAll('[data-xm-toggle]').forEach(function (cb) {
            cb.addEventListener('change', function () {
                var i = Number(cb.dataset.xmToggle);
                var r = extraMultiRows[i];
                if (!r) return;
                if (cb.checked && !confirmCompanyTransfer(r.label)) { cb.checked = false; return; }
                if (cb.checked) {
                    r.active = true;
                    var denom = EXTRA_PAYMENT_VOUCHER_DENOMS[r.key] || 0;
                    var remain = Math.max(0, extraMultiTotal() - extraMultiSum(r.key));
                    r.amount = denom ? Math.floor(remain / denom) * denom : remain;
                } else {
                    r.active = false;
                    r.amount = 0;
                }
                if (!extraIsBalanceRow(r.key)) rebalanceExtraMulti();
                renderExtraMultiRows();
                recomputeExtraMulti();
            });
        });

        box.querySelectorAll('[data-xm-amount]').forEach(function (inp) {
            inp.addEventListener('input', function () {
                var i = Number(inp.dataset.xmAmount);
                var r = extraMultiRows[i];
                if (!r) return;
                var v = Math.max(0, Math.min(extraMultiTotal(),
                    Number(String(inp.value || '').replace(/\D/g, '')) || 0));
                r.amount = v;
                r.active = true;
                if (!extraIsBalanceRow(r.key)) rebalanceExtraMulti();
                recomputeExtraMulti();
                // Cập nhật lại ô Tiền mặt sau rebalance mà không cướp con trỏ
                var bal = extraMultiRows.find(function (x) { return extraIsBalanceRow(x.key); });
                if (bal && !extraIsBalanceRow(r.key)) {
                    var balInput = box.querySelector('[data-xm-amount="' + extraMultiRows.indexOf(bal) + '"]');
                    if (balInput) balInput.value = fmt(bal.amount);
                }
            });
        });
    }

    function recomputeExtraMulti() {
        var entered = extraMultiRows.reduce(function (s, r) {
            return r.active ? s + Math.max(0, Math.round(Number(r.amount) || 0)) : s;
        }, 0);
        el('tgs-extra-multi-entered').textContent = fmt(entered) + 'đ';

        var st = el('tgs-extra-multi-status');
        var diff = entered - extraMultiTotal();
        if (diff === 0) {
            st.textContent = 'Đã khớp';
            st.className = 'font-bold text-emerald-600';
        } else if (diff > 0) {
            st.textContent = 'Thừa ' + fmt(diff) + 'đ';
            st.className = 'font-bold text-red-600';
        } else {
            st.textContent = 'Còn thiếu ' + fmt(-diff) + 'đ';
            st.className = 'font-bold text-amber-600';
        }
    }

    function extraMultiValidationError() {
        var active = extraMultiRows.filter(function (r) { return r.active; });
        if (active.length < 1) {
            return 'Đa HTTT cần ít nhất 1 hình thức được tick.';
        }
        var sum = 0;
        for (var i = 0; i < active.length; i++) {
            var r = active[i];
            var amt = Math.max(0, Math.round(Number(r.amount) || 0));
            if (amt <= 0) return r.label + ': chưa nhập số tiền.';
            var denom = EXTRA_PAYMENT_VOUCHER_DENOMS[r.key] || 0;
            if (denom && amt % denom !== 0) {
                return r.label + ': phải là bội số của ' + fmt(denom) + 'đ.';
            }
            sum += amt;
        }
        if (sum !== extraMultiTotal()) {
            return 'Tổng các hình thức (' + fmt(sum) + 'đ) phải đúng bằng số tiền thu thêm ('
                + fmt(extraMultiTotal()) + 'đ).';
        }
        return '';
    }

    function syncExtraMultiPanel() {
        var panel = el('tgs-extra-multi-panel');
        var select = el('tgs-payment-history-method');
        if (!panel || !select) return;
        var isMulti = select.value === EXTRA_MULTI_KEY;
        panel.classList.toggle('hidden', !isMulti);
        if (isMulti) {
            buildExtraMultiRows();
            rebalanceExtraMulti();
            renderExtraMultiRows();
            recomputeExtraMulti();
        }
    }

    /** Dòng "QR VTB CT" đang tick (nếu có) — dòng này phải đi qua QR động. */
    function extraMultiTransferLine() {
        return extraMultiRows.find(function (r) {
            return r.active && r.key === 'bank_transfer' && Math.round(Number(r.amount) || 0) > 0;
        }) || null;
    }

    /**
     * @param {object|null} paymentRequest  qrState khi dòng CK vừa được khách
     *        quét xác nhận; null khi cụm không có dòng chuyển khoản.
     */
    async function saveExtraPaymentMulti(paymentRequest) {
        if (!currentPayload) return false;

        var btn = el('tgs-payment-history-submit');
        var errEl = el('tgs-payment-history-error');
        errEl.classList.add('hidden');
        btn.disabled = true;
        btn.textContent = 'Đang lưu...';

        var ok = false;
        try {
            var fd = new FormData();
            fd.append('action', 'tgs_pos_add_order_payment_multi');
            fd.append('nonce', nonce());
            fd.append('order_id', String(currentPayload.order_id));
            fd.append('lines', JSON.stringify(
                extraMultiRows.filter(function (r) { return r.active; })
                    .map(function (r) { return { method: r.key, amount: Math.round(Number(r.amount) || 0), label: r.label }; })
            ));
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
            ok = true;
        } catch (error) {
            errEl.textContent = error.message;
            errEl.classList.remove('hidden');
        } finally {
            btn.disabled = false;
            btn.textContent = 'Thu thêm của khách';
        }
        return ok;
    }

    /**
     * Nạp select "Hình thức" thu thêm GỌN như ô Hình thức TT ở phiếu bán:
     * chỉ Tiền mặt / QR VTB CT / Đa HTTT. "QR VTB CT" = cổng QR động (như
     * phiếu bán); chưa bật cổng nào thì chuyển khoản thủ công (bank_transfer).
     * Muốn chọn hình thức đa dạng thì vào "Đa HTTT" (chia nhỏ số tiền).
     */
    function populateMethodSelect(gateways) {
        var select = el('tgs-payment-history-method');
        if (!select) return;

        var current = select.value;
        var html = '<option value="cash">Tiền mặt</option>';

        if (Array.isArray(gateways) && gateways.length > 0) {
            // QR VTB CT = cổng QR mặc định (dòng đầu) -> QR động, giống phiếu bán.
            html += '<option value="' + esc(gateways[0].id) + '">QR VTB CT</option>';
        } else {
            html += '<option value="bank_transfer">QR VTB CT</option>';
        }

        html += '<option value="' + EXTRA_MULTI_KEY + '">Đa HTTT (chia nhỏ số tiền)</option>';
        select.innerHTML = html;

        var hasCurrent = Array.prototype.some.call(select.options, function (opt) {
            return opt.value === current;
        });
        if (hasCurrent) {
            select.value = current;
        }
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
                    // Ghi chú phiếu thu (vd "Phiếu thu đối trừ cho phiếu hoàn ...") —
                    // chỉ hiện khi có, không để dòng trống chen vào mọi phiếu.
                    + (item.note ? '<div class="text-xs text-gray-500 italic mt-0.5">' + esc(item.note) + '</div>' : '')
                    + '</div>'
                    + '<div class="flex-shrink-0 text-right">'
                    + '<div class="text-sm font-bold text-emerald-700">' + fmt(item.amount) + 'đ</div>'
                    /*
                     * CÔNG CỤ TẠM: nút sửa hình thức. Gỡ nguyên dòng dưới là xong.
                     *
                     * Để nút chìm (chữ nhỏ gạch chân) thì shop không thấy —
                     * mà chính shop mới là người phát hiện phiếu ghi nhầm.
                     * Nên cho nó ra dáng nút hẳn, viền xanh, có icon bút.
                     */
                    + '<button type="button" class="mt-1.5 inline-flex items-center gap-1 px-2.5 h-7 rounded-lg border border-indigo-300 bg-indigo-50 text-[12px] font-bold text-indigo-700 hover:bg-indigo-100" onclick="tgsOpenReceiptMethodEdit(' + Number(item.receipt_id || 0) + ')"><span aria-hidden="true">✎</span> Sửa hình thức</button>'
                    + '</div>'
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

        // Panel Đa HTTT (nếu đang chọn) dựng lại theo số tiền thu thêm mới.
        syncExtraMultiPanel();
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
        selectedGatewayId = '';
        fetchGateways().then(populateMethodSelect);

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
        // CÔNG CỤ TẠM: gọi có điều kiện để gỡ khối kia đi thì chỗ này vẫn chạy
        if (typeof window.tgsCloseReceiptMethodEdit === 'function') {
            window.tgsCloseReceiptMethodEdit();
        }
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

    window.tgsOpenExtraPaymentQr = async function (overrideAmount) {
        if (!currentPayload) return;

        // Đa HTTT truyền vào ĐÚNG số tiền của dòng "QR VTB CT"; thu thêm một
        // hình thức thì lấy số ở ô "Số tiền thu thêm".
        var amount = (overrideAmount != null && Number(overrideAmount) > 0)
            ? Math.round(Number(overrideAmount))
            : readAmount();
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
        stopExtraQrCountdown();
        errorBox.classList.add('hidden');
        el('tgs-extra-payment-qr-content').classList.add('hidden');
        el('tgs-extra-payment-qr-loading').classList.remove('hidden');
        el('tgs-extra-payment-qr-order').textContent = currentPayload.sale_code || '';
        el('tgs-extra-payment-qr-countdown').classList.add('hidden');
        el('tgs-extra-payment-qr-regen').classList.add('hidden');
        el('tgs-extra-payment-qr-image').style.visibility = '';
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
            if (selectedGatewayId) {
                fd.append('gateway_id', selectedGatewayId);
            }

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
            startExtraQrCountdown(qrState);
        } catch (error) {
            el('tgs-extra-payment-qr-loading').classList.add('hidden');
            errorBox.textContent = error.message;
            errorBox.classList.remove('hidden');
        }
    };

    window.tgsCloseExtraPaymentQr = function () {
        var modal = el('tgs-extra-payment-qr-modal');
        if (!modal) return;
        stopExtraQrCountdown();
        modal.classList.add('hidden');
        modal.classList.remove('flex');
        qrState = null;
        extraMultiQrMode = false;
    };

    window.tgsRegenerateExtraPaymentQr = function () {
        // Sinh lại QR: Đa HTTT giữ đúng số tiền dòng CK; thu thêm một hình thức
        // đọc lại số ở ô nhập.
        if (extraMultiQrMode) {
            var t = extraMultiTransferLine();
            window.tgsOpenExtraPaymentQr(t ? t.amount : 0);
            return;
        }
        window.tgsOpenExtraPaymentQr();
    };

    window.tgsConfirmExtraPaymentQr = async function () {
        if (!qrState) return;

        var errorBox = el('tgs-extra-payment-qr-error');

        // Mã QR đã hết hạn 5 phút: chặn, buộc bấm "Tạo mã mới".
        var nowEst = qrServerNowTs + (Date.now() / 1000 - qrClientBaseTs);
        if (qrExpiresAtTs > 0 && nowEst >= qrExpiresAtTs) {
            markExtraQrExpired();
            errorBox.textContent = 'Mã QR đã hết hạn. Bấm "Tạo mã mới" để thu thêm.';
            errorBox.classList.remove('hidden');
            return;
        }

        var confirmButton = el('tgs-extra-payment-qr-confirm');
        confirmButton.disabled = true;
        confirmButton.textContent = 'Đang xác nhận...';
        errorBox.classList.add('hidden');

        try {
            if (extraMultiQrMode) {
                // Cụm Đa HTTT: dòng CK vừa được xác nhận → lưu CẢ cụm phiếu thu,
                // kèm payment_request_id/request_key để backend chốt QR đúng dòng CK.
                var okMulti = await saveExtraPaymentMulti(qrState);
                if (okMulti) {
                    window.tgsCloseExtraPaymentQr();
                } else {
                    errorBox.textContent = el('tgs-payment-history-error').textContent || 'Lưu Đa HTTT thất bại.';
                    errorBox.classList.remove('hidden');
                    confirmButton.disabled = false;
                    confirmButton.textContent = 'Đã thanh toán';
                }
                return;
            }

            // Gửi đúng khoá đã chọn (cổng QR cụ thể ttck_up_<bank_id>, hoặc
            // "bank_transfer" chung nếu shop chưa cấu hình cổng nào) — để phiếu
            // thu lưu đúng "chuẩn" hình thức, không phải nhãn gộp chung chung.
            await saveExtraPayment(Number(qrState.amount || 0), selectedGatewayId || 'bank_transfer', qrState);
            window.tgsCloseExtraPaymentQr();
        } catch (error) {
            errorBox.textContent = error.message;
            errorBox.classList.remove('hidden');
            confirmButton.disabled = false;
            confirmButton.textContent = 'Đã thanh toán';
        }
    };

    /** "QR VTB CT" cũ (không cổng) hoặc một cổng QR cụ thể đã cấu hình (ttck_up_<bank_id>). */
    function isQrMethod(value) {
        return value === 'bank_transfer' || String(value || '').indexOf('ttck_up_') === 0;
    }

    window.tgsSubmitExtraPayment = async function () {
        if (!currentPayload) return;

        var amount = readAmount();
        var method = el('tgs-payment-history-method').value || 'cash';
        el('tgs-payment-history-error').classList.add('hidden');

        if (!amount || amount <= 0) {
            showHistoryError('Nhập số tiền thu thêm.');
            return;
        }

        // Đa HTTT: chia đúng số tiền thu thêm ra nhiều hình thức.
        if (method === EXTRA_MULTI_KEY) {
            var loi = extraMultiValidationError();
            if (loi) {
                showHistoryError(loi);
                return;
            }
            var debtNow = Math.round(Number(currentPayload.debt_total) || 0);
            if (extraMultiTotal() - debtNow >= 1) {
                showHistoryError('Số tiền thu thêm không được vượt quá công nợ (' + fmt(debtNow) + 'đ).');
                return;
            }

            // Có dòng "QR VTB CT" → tiền thật đang vào, phải qua QR động cho
            // ĐÚNG số tiền dòng đó; khách quét xong (tgsConfirmExtraPaymentQr) mới
            // lưu cả cụm. Không có dòng CK thì lưu thẳng.
            var transferLine = extraMultiTransferLine();
            if (transferLine) {
                extraMultiQrMode = true;
                selectedGatewayId = '';
                await window.tgsOpenExtraPaymentQr(transferLine.amount);
                return;
            }

            await saveExtraPaymentMulti(null);
            return;
        }

        // Voucher mệnh giá cố định: số tiền phải là bội số, giống luật ở Đa hình thức thanh toán.
        var denom = EXTRA_PAYMENT_VOUCHER_DENOMS[method] || 0;
        if (denom > 0 && amount % denom !== 0) {
            showHistoryError('Số tiền phải là bội số của ' + fmt(denom) + 'đ.');
            return;
        }

        if (isQrMethod(method)) {
            selectedGatewayId = method.indexOf('ttck_up_') === 0 ? method : '';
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
        var value = event.target.value;
        syncExtraMultiPanel();
        if (isQrMethod(value)) {
            selectedGatewayId = value.indexOf('ttck_up_') === 0 ? value : '';
            window.tgsOpenExtraPaymentQr();
        }
    });

    // Sửa "Số tiền thu thêm" khi đang ở Đa HTTT → dựng lại panel theo tổng mới.
    el('tgs-payment-history-amount').addEventListener('input', function () {
        if (el('tgs-payment-history-method').value === EXTRA_MULTI_KEY) {
            syncExtraMultiPanel();
        }
    });

    /* ══════════════════════════════════════════════════════════════════════
     * CÔNG CỤ TẠM (giai đoạn thử nghiệm) — SỬA HÌNH THỨC THANH TOÁN
     *
     * Gỡ: xoá nguyên khối này tới dấu "HẾT CÔNG CỤ TẠM" bên dưới.
     * ══════════════════════════════════════════════════════════════════════ */

    var editingReceiptId = 0;
    var editingAmount = 0;

    /* ─── Panel "Đa HTTT": chia số tiền phiếu thu ra nhiều hình thức ─────── */
    var MULTI_KEY = '__multi__';
    var MULTI_VOUCHER_DENOMS = { voucher_20k: 20000, voucher_37k: 37000 };
    var multiRows = []; // [{ key, label, active, amount }]

    function multiOptions() {
        // Dùng CHUNG danh mục đồng bộ với panel thu-thêm & phiếu bán (bỏ Thẻ).
        return getExtraMultiMethods();
    }

    function isBalanceRow(key) {
        return key === 'cash';
    }

    function buildMultiRows() {
        var opts = multiOptions();
        multiRows = opts.map(function (o) {
            return { key: o.key, label: o.label, active: isBalanceRow(o.key), amount: isBalanceRow(o.key) ? editingAmount : 0 };
        });
        // Không có dòng cash trong danh sách (hiếm) → thêm một dòng cân bằng
        if (!multiRows.some(function (r) { return isBalanceRow(r.key); })) {
            multiRows.unshift({ key: 'cash', label: 'Tiền mặt', active: true, amount: editingAmount });
        }
    }

    function multiSum(exceptKey) {
        return multiRows.reduce(function (s, r) {
            if (!r.active || r.key === exceptKey) return s;
            return s + Math.max(0, Math.round(Number(r.amount) || 0));
        }, 0);
    }

    /* Dồn phần còn lại về dòng cân bằng (cash) để tổng luôn khớp. */
    function rebalanceMulti() {
        var bal = multiRows.find(function (r) { return isBalanceRow(r.key); });
        if (!bal || !bal.active) return;
        bal.amount = Math.max(0, editingAmount - multiSum('cash'));
    }

    function renderMultiRows() {
        var box = el('tgs-receipt-multi-rows');
        if (!box) return;
        box.innerHTML = multiRows.map(function (r, i) {
            var denom = MULTI_VOUCHER_DENOMS[r.key] || 0;
            var hint = denom ? ' <span class="text-[10px] text-gray-400">×' + fmt(denom) + '</span>' : '';
            return '<label class="flex items-center gap-2 border rounded-lg px-2.5 py-1.5 '
                + (r.active ? 'border-indigo-300 bg-indigo-50' : 'border-gray-200') + '">'
                + '<input type="checkbox" data-multi-toggle="' + i + '" ' + (r.active ? 'checked' : '')
                + ' class="w-4 h-4 text-indigo-600 rounded">'
                + '<span class="flex-1 text-xs text-gray-800 truncate">' + esc(r.label) + hint + '</span>'
                + '<input type="text" inputmode="numeric" data-multi-amount="' + i + '" '
                + (r.active ? '' : 'disabled ')
                + 'value="' + (r.active ? fmt(r.amount) : '') + '" '
                + 'class="w-28 border border-gray-300 rounded-md text-sm px-2 py-1 h-8 text-right font-semibold '
                + 'focus:outline-none focus:ring-2 focus:ring-indigo-400 disabled:bg-gray-100">'
                + '</label>';
        }).join('');

        box.querySelectorAll('[data-multi-toggle]').forEach(function (cb) {
            cb.addEventListener('change', function () {
                var i = Number(cb.dataset.multiToggle);
                var r = multiRows[i];
                if (!r) return;
                if (cb.checked && !confirmCompanyTransfer(r.label)) { cb.checked = false; return; }
                if (cb.checked) {
                    r.active = true;
                    var denom = MULTI_VOUCHER_DENOMS[r.key] || 0;
                    var remain = Math.max(0, editingAmount - multiSum(r.key));
                    r.amount = denom ? Math.floor(remain / denom) * denom : remain;
                } else {
                    r.active = false;
                    r.amount = 0;
                }
                if (!isBalanceRow(r.key)) rebalanceMulti();
                renderMultiRows();
                recomputeMulti();
            });
        });

        box.querySelectorAll('[data-multi-amount]').forEach(function (inp) {
            inp.addEventListener('input', function () {
                var i = Number(inp.dataset.multiAmount);
                var r = multiRows[i];
                if (!r) return;
                var v = Math.max(0, Math.min(editingAmount, Number(String(inp.value || '').replace(/\D/g, '')) || 0));
                r.amount = v;
                r.active = true;
                if (!isBalanceRow(r.key)) rebalanceMulti();
                recomputeMulti();
                // Cập nhật lại ô cash sau rebalance mà không cướp con trỏ khỏi ô đang gõ
                var bal = multiRows.find(function (x) { return isBalanceRow(x.key); });
                if (bal && !isBalanceRow(r.key)) {
                    var balInput = box.querySelector('[data-multi-amount="' + multiRows.indexOf(bal) + '"]');
                    if (balInput) balInput.value = fmt(bal.amount);
                }
            });
        });
    }

    function recomputeMulti() {
        var entered = multiRows.reduce(function (s, r) {
            return r.active ? s + Math.max(0, Math.round(Number(r.amount) || 0)) : s;
        }, 0);
        el('tgs-receipt-multi-entered').textContent = fmt(entered) + 'đ';

        var st = el('tgs-receipt-multi-status');
        var diff = entered - editingAmount;
        if (diff === 0) {
            st.textContent = 'Đã khớp tổng tiền';
            st.className = 'font-bold text-emerald-600';
        } else if (diff > 0) {
            st.textContent = 'Thừa ' + fmt(diff) + 'đ';
            st.className = 'font-bold text-red-600';
        } else {
            st.textContent = 'Còn thiếu ' + fmt(-diff) + 'đ';
            st.className = 'font-bold text-amber-600';
        }
    }

    function multiValidationError() {
        var active = multiRows.filter(function (r) { return r.active; });
        if (active.length < 1) {
            return 'Đa HTTT cần ít nhất 1 hình thức được tick.';
        }
        var sum = 0;
        for (var i = 0; i < active.length; i++) {
            var r = active[i];
            var amt = Math.max(0, Math.round(Number(r.amount) || 0));
            if (amt <= 0) return r.label + ': chưa nhập số tiền.';
            var denom = MULTI_VOUCHER_DENOMS[r.key] || 0;
            if (denom && amt % denom !== 0) {
                return r.label + ': phải là bội số của ' + fmt(denom) + 'đ.';
            }
            sum += amt;
        }
        if (sum !== editingAmount) {
            return 'Tổng các hình thức (' + fmt(sum) + 'đ) phải đúng bằng số tiền phiếu thu (' + fmt(editingAmount) + 'đ).';
        }
        return '';
    }

    function syncMultiPanel() {
        var isMulti = el('tgs-receipt-method-select').value === MULTI_KEY;
        el('tgs-receipt-multi-panel').classList.toggle('hidden', !isMulti);
        el('tgs-receipt-method-note').classList.toggle('hidden', isMulti);
        if (isMulti) {
            buildMultiRows();
            rebalanceMulti();
            renderMultiRows();
            recomputeMulti();
        }
    }

    function findPayment(receiptId) {
        var list = (currentPayload && currentPayload.payments) || [];
        for (var i = 0; i < list.length; i++) {
            if (Number(list[i].receipt_id) === Number(receiptId)) {
                return list[i];
            }
        }
        return null;
    }

    /*
     * Chọn sẵn đúng hình thức phiếu đang là.
     *
     * Dò theo thứ tự từ chính xác nhất tới chung nhất:
     *   1. method_source — khoá CHI TIẾT đã lưu (cổng QR cụ thể ttck_up_<bank_id>,
     *      voucher_20k…), có ở phiếu tạo/sửa sau khi tính năng này ra đời.
     *   2. ttck_up_<bank_id> dựng từ bank_id đã lưu — phiếu QR tạo TRƯỚC khi có
     *      method_source vẫn có bank_id, nên vẫn khớp đúng cổng.
     *   3. method — khoá đã gộp ('bank_transfer', 'voucher'); khớp đúng value
     *      hoặc khớp data-receipt của lựa chọn đầu tiên cùng nhóm (phiếu quá cũ,
     *      không còn cách nào biết chính xác cổng nào — chấp nhận đoán).
     */
    function preselectMethod(item) {
        var select = el('tgs-receipt-method-select');
        var candidates = [
            String((item && item.method_source) || '').toLowerCase(),
            item && item.bank_id ? ('ttck_up_' + String(item.bank_id).toLowerCase()) : '',
        ].filter(Boolean);

        for (var c = 0; c < candidates.length; c++) {
            for (var i = 0; i < select.options.length; i++) {
                if (select.options[i].value.toLowerCase() === candidates[c]) {
                    select.selectedIndex = i;
                    return;
                }
            }
        }

        var wanted = String((item && item.method) || '').toLowerCase();
        for (var k = 0; k < select.options.length; k++) {
            if (select.options[k].value.toLowerCase() === wanted) {
                select.selectedIndex = k;
                return;
            }
        }
        for (var j = 0; j < select.options.length; j++) {
            if (String(select.options[j].dataset.receipt || '').toLowerCase() === wanted) {
                select.selectedIndex = j;
                return;
            }
        }
        select.selectedIndex = 0;
    }

    window.tgsOpenReceiptMethodEdit = function (receiptId) {
        var item = findPayment(receiptId);
        if (!item) return;

        editingReceiptId = Number(receiptId);
        editingAmount = Math.max(0, Math.round(Number(item.amount) || 0));
        el('tgs-receipt-method-info').textContent =
            item.code + ' · ' + fmt(item.amount) + 'đ · đang là ' + (item.method_label || '');
        preselectMethod(item);
        el('tgs-receipt-method-error').classList.add('hidden');
        syncMultiPanel();

        var modal = el('tgs-receipt-method-modal');
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        el('tgs-receipt-method-select').focus();
    };

    window.tgsCloseReceiptMethodEdit = function () {
        var modal = el('tgs-receipt-method-modal');
        modal.classList.add('hidden');
        modal.classList.remove('flex');
        editingReceiptId = 0;
        editingAmount = 0;
        multiRows = [];
        el('tgs-receipt-multi-panel').classList.add('hidden');
        el('tgs-receipt-method-note').classList.remove('hidden');
    };

    window.tgsSaveReceiptMethod = async function () {
        if (!editingReceiptId || !currentPayload) return;

        var orderId = Number(currentPayload.order_id || 0);
        var method = el('tgs-receipt-method-select').value;
        var errEl = el('tgs-receipt-method-error');
        var btn = el('tgs-receipt-method-save');
        var isMulti = method === MULTI_KEY;

        errEl.classList.add('hidden');

        if (isMulti) {
            var loi = multiValidationError();
            if (loi) {
                errEl.textContent = loi;
                errEl.classList.remove('hidden');
                return;
            }
        }

        btn.disabled = true;
        btn.textContent = 'Đang lưu...';

        try {
            var fd = new FormData();
            fd.append('nonce', nonce());
            fd.append('receipt_id', String(editingReceiptId));

            if (isMulti) {
                fd.append('action', 'tgs_pos_split_receipt_method');
                fd.append('lines', JSON.stringify(
                    multiRows.filter(function (r) { return r.active; })
                        .map(function (r) { return { method: r.key, amount: Math.round(Number(r.amount) || 0), label: r.label }; })
                ));
            } else {
                fd.append('action', 'tgs_pos_update_receipt_method');
                fd.append('method', method);
            }

            var res = await fetch(ajaxUrl(), { method: 'POST', body: fd, credentials: 'same-origin' });
            var data = await res.json();
            if (!data || !data.success) {
                throw new Error((data && data.data && data.data.message) || 'Không lưu được hình thức.');
            }

            window.tgsCloseReceiptMethodEdit();

            // Tải lại lịch sử để thấy ngay nhãn mới, rồi làm mới màn đơn hàng
            await window.tgsOpenPaymentHistory(orderId);
            if (typeof window.loadOrders === 'function') {
                window.loadOrders();
            }
        } catch (error) {
            errEl.textContent = error.message;
            errEl.classList.remove('hidden');
        } finally {
            btn.disabled = false;
            btn.textContent = 'Lưu';
        }
    };

    // Đổi lựa chọn → bật/tắt panel Đa HTTT
    el('tgs-receipt-method-select').addEventListener('change', syncMultiPanel);

    // Enter ở ô chọn = bấm Lưu (bỏ qua khi đang ở panel Đa HTTT để không lưu hụt)
    el('tgs-receipt-method-select').addEventListener('keydown', function (event) {
        if (event.key === 'Enter') {
            event.preventDefault();
            window.tgsSaveReceiptMethod();
        }
    });

    /* ══ HẾT CÔNG CỤ TẠM ══════════════════════════════════════════════════ */
})();
</script>
