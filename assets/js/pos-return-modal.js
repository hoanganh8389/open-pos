/**
 * MODAL HOÀN HÀNG — MỘT BẢN DÙNG CHUNG.
 *
 * ─── VÌ SAO GỘP ─────────────────────────────────────────────────────────────
 *
 * Màn Đơn hàng và Sổ chăm sóc khách hàng đều cho xem lại bill rồi hoàn. Trước
 * đây mỗi màn tự dựng một modal: bản ở Đơn hàng mô phỏng đúng phiếu bán (ĐVT,
 * đơn giá, chiết khấu, số còn hoàn được, hạn hoàn), bản ở Sổ CSKH chỉ có mỗi ô
 * nhập số lượng. Cùng một việc, hai giao diện, hai bộ luật.
 *
 * Nay một bản. Màn nào cũng gọi TGSReturnModal.open().
 *
 * ─── CÁCH DÙNG ──────────────────────────────────────────────────────────────
 *
 *   TGSReturnModal.init({
 *     getOrderDetail: () => currentOrderDetail,   // bill đang mở
 *     closeOrderDetail: () => closeOrderDetail(), // đóng modal bill
 *     onDone: () => loadOrders(),                 // nạp lại bảng sau khi hoàn
 *   });
 *
 *   TGSReturnModal.open(saleLedgerId);                  // hoàn thường
 *   TGSReturnModal.open(saleLedgerId, { offset: true }); // hoàn đối trừ
 *
 * Chế độ đối trừ KHÔNG tạo phiếu ở đây — chỉ gửi danh sách hàng hoàn sang màn
 * bán hàng qua postMessage. Xem docs/HOAN-HANG-VA-DOI-TRU.md.
 */
window.TGSReturnModal = (function () {
    'use strict';

    let cfg = {
        getOrderDetail: () => null,
        closeOrderDetail: () => {},
        onDone: () => {},
    };

    let returnModalSaleLedgerId = null;
    /*
     * Ảnh chụp bill tại thời điểm mở modal.
     *
     * KHÔNG đọc cfg.getOrderDetail() lúc cần: hai màn đều gọi closeOrderDetail()
     * TRƯỚC khi mở modal hoàn, mà hàm đó gán currentOrderDetail = null. Đọc sau
     * là đọc phải null — dải thông tin từng hiện "Phiếu bán gốc: #1259", "Ngày
     * bán: —" vì đúng lỗi này.
     */
    let returnModalDetail = {};
    let returnModalItems = [];
    let returnModalOffsetMode = false;
    let returnQtyNoticeTimer = null;

    /*
     * Ba helper này cố ý CHÉP LẠI thay vì dùng của trang chủ quản: hai trang
     * đang dùng đặt tên khác nhau (escapeHtml / esc), và module phải chạy được
     * ở bất kỳ trang nào mà không cần trang đó khai sẵn gì.
     */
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

    function parseLocalDateTime(dateStr) {
        if (!dateStr) return null;
        const normalized = typeof dateStr === 'string' ? dateStr.replace(' ', 'T') : dateStr;
        const date = new Date(normalized);
        return Number.isNaN(date.getTime()) ? null : date;
    }

    function formatDateTime(dateStr) {
        if (!dateStr) return '';
        const date = parseLocalDateTime(dateStr);
        if (!date) return String(dateStr);
        const dd = String(date.getDate()).padStart(2, '0');
        const mm = String(date.getMonth() + 1).padStart(2, '0');
        const hh = String(date.getHours()).padStart(2, '0');
        const mi = String(date.getMinutes()).padStart(2, '0');
        return `${dd}/${mm}/${date.getFullYear()} ${hh}:${mi}`;
    }

    const ajaxUrl = (window.posTailwindConfig && window.posTailwindConfig.ajaxUrl)
        || (window.posCommonConfig && window.posCommonConfig.ajaxUrl)
        || '/wp-admin/admin-ajax.php';

    const nonce = (window.posTailwindConfig && window.posTailwindConfig.nonce)
        || (window.posCommonConfig && window.posCommonConfig.nonce)
        || '';

    /*
     * HẠN HOÀN: 3 NGÀY kể từ ngày bán. Shop bán cả tuần (kể cả Chủ nhật) nên
     * "ngày làm việc" ở đây là mọi ngày trong tuần — thực chất là 3 ngày lịch.
     *
     * Trước đây hai hằng số này chỉ khai ở pos-orders.php (biến toàn cục cấp
     * trang), còn getReturnDeadline() bên dưới đọc chúng qua chuỗi scope của
     * trình duyệt — hoạt động đúng trên đúng MỘT trang. Bất kỳ trang nào khác
     * nạp module này (Báo cáo bán hàng, Tổng hợp bán hàng qua pos-bctk-reports.js)
     * mà không tự khai lại hai biến này thì gặp ReferenceError ngay khi có bill
     * thật (có created_at) — lỗi bị nuốt trong .catch() của promise tải chi
     * tiết, nút hoàn kẹt ở trạng thái "Quá hạn hoàn" mặc định lúc chưa có dữ
     * liệu, dù đơn còn hạn hoàn thật.
     *
     * Khai ở NGAY TRONG module để mọi trang gọi TGSReturnModal đều dùng đúng
     * một luật, không phải tự nhớ khai biến toàn cục.
     */
    const returnAllowedWorkingDays = 3;
    // Shop bán cả tuần, kể cả Chủ nhật (0) — hạn hoàn tính đủ 7 ngày/tuần,
    // khớp get_return_deadline_for_sale() ở PHP (class-tgs-pos-ajax-return.php /
    // class-tgs-pos-exchange-return-service.php) — chỗ THẬT SỰ chặn hoàn quá hạn.
    const returnWorkingWeekdays = [0, 1, 2, 3, 4, 5, 6];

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
    /*
     * Tiêu đề nói RÕ đang làm loại hoàn nào.
     *
     * Hai luồng dùng chung y hệt bảng chọn hàng, nên bấm nhầm nút xong nhìn vào
     * màn hình không có gì phân biệt. Với luồng đổi trả còn phải nói thêm là
     * đây mới là bước 1 — hoàn xong chưa xong việc, còn phải chọn hàng mới.
     */
    /*
     * Nhãn + tooltip của HAI nút hoàn trên modal bill.
     *
     * Trước đây màn Đơn hàng và Sổ CSKH mỗi nơi tự ghép chuỗi này, nên đổi chữ
     * ở một chỗ là hai màn nói khác nhau ngay. Nút nào cũng phải nói ĐIỀU SẼ
     * XẢY RA: "đối trừ" là chữ của kế toán, người đứng quầy đọc xong vẫn phải
     * hỏi lại — nên nhãn ghi thẳng "kết hợp đổi trả".
     */
    function describeReturnButtons(detail) {
        const eligibility = getReturnEligibilityInfo(detail);
        const hasReturn = Number((detail && detail.has_return) || 0) > 0;
        const when = eligibility.deadline ? formatDateTime(eligibility.deadline) : '';
        const ok = !!eligibility.eligible;

        const overdue = when
            ? 'Chỉ được hoàn trong vòng 3 ngày làm việc, đến hết ' + when + '.'
            : 'Đơn đã quá hạn hoàn.';
        const within = when ? 'Được hoàn đến hết ' + when + '.' : '';

        return {
            eligible: ok,
            deadlineText: when,
            plain: {
                label: ok ? (hasReturn ? 'Hoàn tiếp (không đổi trả)' : 'Hoàn hàng (không đổi trả)')
                          : 'Quá hạn hoàn',
                title: ok
                    ? (hasReturn
                        ? 'Đơn này đã có phiếu hoàn — vẫn hoàn tiếp được phần còn lại. ' + within
                        : 'Trả hàng, trả tiền khách, kết thúc. ' + within).trim()
                    : overdue,
            },
            offset: {
                label: 'Hoàn hàng kết hợp đổi trả',
                title: ok
                    ? 'Trả hàng rồi bán tiếp ngay trên màn bán hàng, chỉ thu hoặc trả phần chênh lệch. ' + within
                    : overdue,
            },
        };
    }

    function submitLabel() {
        /*
         * Ở luồng đổi trả, bấm nút CHƯA tạo phiếu gì — chỉ chuyển hàng hoàn
         * sang màn bán hàng. Ghi "Xác nhận hoàn" ở đó là nói sai việc vừa xảy
         * ra. Để một hàm duy nhất quyết định nhãn, tránh hai chỗ đặt lệch nhau.
         */
        return returnModalOffsetMode ? 'Tiếp tục: chọn hàng đổi' : 'Xác nhận hoàn';
    }

    function renderReturnHeader() {
        const titleEl = document.getElementById('return-modal-title');
        const subEl = document.getElementById('return-modal-subtitle');
        if (titleEl) {
            titleEl.textContent = returnModalOffsetMode
                ? 'Hoàn hàng kết hợp đổi trả — Bước 1/2: chọn hàng hoàn'
                : 'Hoàn hàng (không đổi trả)';
        }
        if (subEl) {
            subEl.textContent = returnModalOffsetMode
                ? 'Chọn hàng khách trả lại. Bước sau chọn hàng mới ngay trên màn bán hàng, chỉ thu hoặc trả phần chênh lệch.'
                : 'Chọn hàng khách trả lại. Trả tiền khách và kết thúc, không bán thêm gì.';
        }
    }

    /*
     * Dải thông tin cơ bản, đọc như đầu một phiếu bán: hoàn cho phiếu nào, của
     * khách nào, ai đứng hoàn, lúc mấy giờ. Giờ lấy lúc MỞ modal — là lúc nhân
     * viên bắt đầu thao tác — nên có thể lệch vài phút với giờ ghi vào phiếu.
     */
    function renderReturnMeta() {
        const box = document.getElementById('return-modal-meta');
        if (!box) return;

        const detail = returnModalDetail || {};
        const staff = (window.tgsPosCurrentUser && window.tgsPosCurrentUser.name) || '';
        const customer = detail.customer_name || 'Khách lẻ';
        const phone = detail.customer_phone || '';

        const rows = [
            // Mã phiếu là thứ nhân viên đọc cho khách và tra lại sau, không phải id
            ['Phiếu bán gốc', detail.code || '#' + returnModalSaleLedgerId],
            ['Khách hàng', customer + (phone ? ' · ' + phone : '')],
            ['Ngày bán', detail.created_at ? formatDateTime(detail.created_at) : '—'],
            ['Nhân viên bán', detail.cashier_name || '—'],
            ['Nhân viên hoàn', staff || '—'],
            ['Thời điểm hoàn', formatDateTime(new Date())],
        ];

        box.innerHTML = rows.map(([label, value]) =>
            '<div class="flex items-baseline gap-2">'
            + '<span class="text-gray-500 flex-shrink-0">' + escapeHtml(label) + ':</span>'
            + '<span class="font-semibold text-gray-900 truncate" title="' + escapeHtml(value) + '">'
            + escapeHtml(value) + '</span></div>'
        ).join('');
        box.classList.remove('hidden');
    }

    async function openReturnModal(saleLedgerId, detail) {
        returnModalSaleLedgerId = saleLedgerId;
        returnModalDetail = detail || cfg.getOrderDetail() || {};
        returnModalItems = [];
        const modal = document.getElementById('return-modal');
        const body = document.getElementById('return-modal-body');
        const errEl = document.getElementById('return-modal-error');
        const submitBtn = document.getElementById('return-submit-btn');
        errEl.classList.add('hidden');
        submitBtn.disabled = true;
        submitBtn.textContent = submitLabel();
        body.innerHTML =
            '<div class="text-center text-gray-500 py-6"><div class="spinner mx-auto mb-2"></div><span>Đang tải dữ liệu...</span></div>';
        renderReturnHeader();
        renderReturnMeta();
        modal.classList.remove('hidden');
        modal.classList.add('flex');

        try {
            const fd = new FormData();
            fd.append('action', 'tgs_pos_prepare_return_order');
            fd.append('nonce', nonce);
            fd.append('blog_id', String(window.posTailwindConfig?.blogId || ''));
            fd.append('sale_ledger_id', String(saleLedgerId));
            // plain = "Hoàn hàng (không đổi trả)" — máy chủ chặn chức vụ Nhân viên
            fd.append('mode', returnModalOffsetMode ? 'offset' : 'plain');
            const res = await fetch(ajaxUrl, {
                method: 'POST',
                body: fd
            });
            const data = await res.json();
            if (!data.success && data?.data?.code === 'return_forbidden') {
                body.innerHTML = renderReturnForbidden(data.data.message);
                return;
            }
            if (!data.success) throw new Error(data?.data?.message || 'Không tải được dữ liệu đơn');
            returnModalItems = data.data.items || [];
            /*
             * Mã phiếu lấy lại từ server. Bill trên màn hình có thể đã cũ, còn
             * sale_code là thứ vừa đọc thẳng từ wp_local_ledger — hoàn là việc
             * không được phép nhầm phiếu.
             */
            if (data.data.sale_code) {
                returnModalDetail = Object.assign({}, returnModalDetail, { code: data.data.sale_code });
                renderReturnMeta();
            }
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
    /** Thẻ báo "không có quyền hoàn" — chức vụ Nhân viên (xem class-tgs-pos-return-permission.php). */
    function renderReturnForbidden(message) {
        const esc = (s) => String(s || '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
        return '<div style="display:flex;gap:14px;align-items:flex-start;margin:8px 0;padding:18px 20px;border:1px solid #FCD34D;border-radius:14px;background:#FFFBEB;color:#92400E">'
            + '<div style="flex:0 0 auto;width:40px;height:40px;border-radius:50%;background:#FEF3C7;display:flex;align-items:center;justify-content:center;font-size:20px">🔒</div>'
            + '<div><div style="font-weight:800;font-size:15px;margin-bottom:4px">Bạn không có quyền hoàn hàng</div>'
            + '<div style="font-size:14px;line-height:1.5">' + esc(message || 'Chức năng này dành cho kế toán, vui lòng liên hệ admin nếu cần gấp.') + '</div></div></div>';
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
        // Tròn đồng ở mức dòng — tiền hoàn = tiền/ĐVT bán (đã tròn) × SL hoàn, khớp
        // THÀNH TIỀN lúc bán (không lẻ đồng).
        return Math.round(getReturnLineUnitPrice(item) * (Number(unitQty) || 0));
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
                    // Mã phiếu bán GỐC (để ghi chú đơn đối trừ hiện mã, không phải id).
                    // returnModalDetail.code là mã tin cậy (set từ sale_code, xem trên),
                    // cũng là mã đang hiện ở dòng "Phiếu bán gốc" của modal.
                    saleCode: String(
                        returnModalDetail.code
                        || (cfg.getOrderDetail() && cfg.getOrderDetail().code)
                        || ''
                    ).trim(),
                    returnItems: returnItems,
                    refundTotal: Math.round(refundTotal),
                    reason: reason,
                    /*
                     * Khách của phiếu bán gốc đi kèm sang màn bán hàng để nạp
                     * sẵn vào hoá đơn đổi — nhân viên khỏi gõ lại SĐT vừa đọc
                     * ngay trên đầu modal này, và phiếu bán mới mới có khách
                     * để gửi ZNS. Khách lẻ thì phone rỗng, bên kia tự bỏ qua.
                     */
                    customer: {
                        phone: String(returnModalDetail.customer_phone || '').trim(),
                        name: String(returnModalDetail.customer_name || '').trim(),
                    },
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
             * ─── KHO/TIỀN XONG RỒI MỚI TỚI THUẾ ─────────────────────────────────
             *
             * Tới đây phiếu hoàn, hoàn kho và phiếu chi đã ghi sổ xong. Hộp thuế
             * bên dưới có đóng ngang, mất mạng hay Viettel từ chối thì sổ vẫn
             * đúng — đó là lý do nó đứng SAU, không phải trước.
             *
             * Mọi lần hoàn đều đã ghi một dòng vào hàng đợi thuế (upsert_queue
             * trong class-tgs-viettel-invoice-return-adjustment.php, kể cả nhánh
             * blocked lẫn skipped), nên đóng hộp không làm mất phiếu nào: vào
             * Thiết lập → Kiểm tra gửi thuế gửi lại lúc nào cũng được.
             *
             * Xem docs/hoan-hang-va-hoa-don-dieu-chinh.md
             */
            const taxAdjustment = data?.data?.tax_adjustment || { status: 'not_required' };
            const taxStatus = taxAdjustment.status || 'not_required';
            const message = data?.data?.message || 'Đã hoàn hàng thành công.';

            notifyReturnDone(message, taxStatus, taxAdjustment);

            // Bảng của trang chủ quản phải nạp lại: tồn và trạng thái đơn vừa đổi
            cfg.onDone();

        } catch (err) {
            errEl.textContent = err.message;
            errEl.classList.remove('hidden');
            submitBtn.disabled = false;
            submitBtn.textContent = submitLabel();
        }
    }
    /**
     * Báo kết quả hoàn, rồi mở luôn màn xem trước hoá đơn điều chỉnh.
     *
     * ── VÌ SAO KHÔNG CÒN CHỈ LÀ MỘT alert() ─────────────────────────────────
     *
     * Bản trước chỉ nói "phiếu điều chỉnh đã được xếp hàng, kế toán gửi sau".
     * Đúng về mặt dữ liệu — không phiếu nào bị mất — nhưng nằm im ở màn Gửi
     * thuế thì thực tế là KHÔNG AI NHỚ RA. Người vừa hoàn hàng là người biết rõ
     * đơn đó nhất; để tới lúc kế toán mở màn Gửi thuế thì đã mất ngữ cảnh.
     *
     * Nay mở thẳng tờ hoá đơn điều chỉnh ra ngay sau khi hoàn: gửi được thì gửi
     * luôn, không gửi được thì ít nhất người làm biết là có một việc đang treo
     * và treo vì lý do gì.
     *
     * "Không có gì để điều chỉnh" (bill Z, dòng chưa từng kê thuế) thì KHÔNG mở
     * hộp — chỉ một dòng thông báo. Ngày nào cũng gặp, bắt bấm Đóng một hộp
     * rỗng là thêm thao tác vô ích.
     */
    function notifyReturnDone(message, taxStatus, taxAdjustment) {
        const NOTES = {
            not_required: 'Đơn này không có hoá đơn thuế để điều chỉnh.',
            skipped: 'Đơn này không có dòng nào đã kê thuế nên không cần hoá đơn điều chỉnh.',
        };

        const canPreview = taxStatus !== 'not_required'
            && taxStatus !== 'skipped'
            && typeof window.TGSReturnTaxPreview?.open === 'function';

        if (canPreview) {
            window.TGSReturnTaxPreview.open(taxAdjustment);
            return;
        }

        const note = NOTES[taxStatus]
            || 'Hoá đơn điều chỉnh đã được xếp hàng — gửi ở màn Gửi thuế khi rảnh.';

        const detail = String((taxAdjustment && taxAdjustment.message) || '').trim();

        alert(message + '\n\n' + note + (detail !== '' ? '\n(' + detail + ')' : ''));
    }

    /*
     * Modal tự lo phím Esc của mình. Để trang chủ quản lo thì mỗi trang phải
     * nhớ nối lại một lần — và màn Sổ CSKH đã từng quên đúng chỗ này.
     */
    document.addEventListener('keydown', function (event) {
        if (event.key !== 'Escape') return;
        const modal = document.getElementById('return-modal');
        if (modal && !modal.classList.contains('hidden')) {
            closeReturnModal();
        }
    });

    return {
        init(options) {
            cfg = Object.assign({}, cfg, options || {});
        },
        open(saleLedgerId, options) {
            returnModalOffsetMode = !!(options && options.offset);
            return openReturnModal(saleLedgerId, options && options.detail);
        },
        close: closeReturnModal,
        submit: submitReturn,
        getEligibility: getReturnEligibilityInfo,
        describeButtons: describeReturnButtons,
        formatDateTime,
    };
})();
