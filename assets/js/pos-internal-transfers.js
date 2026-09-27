/*
 * Màn hình "Phiếu nội bộ" của POS.
 *
 * Toàn bộ dữ liệu lấy qua AJAX và phân trang ở phía server — một shop có thể có
 * hàng nghìn phiếu, mỗi phiếu vài trăm mã hàng, không đổ hết ra trình duyệt.
 *
 * Tài liệu nghiệp vụ: docs/phieu-noi-bo.md
 */
(function () {
    'use strict';

    var cfg = window.posInternalTransferConfig || {};

    var state = {
        direction: 'all',
        status: 'all',
        search: '',
        dateFrom: '',
        dateTo: '',
        page: 1,
        perPage: 50,
        reqId: 0
    };

    var current = null;      // phiếu đang mở trong hộp thoại
    var toastTimer = null;

    /* ------------------------------------------------------------------ */
    /* Tiện ích                                                            */
    /* ------------------------------------------------------------------ */

    function $(id) {
        return document.getElementById(id);
    }

    function esc(value) {
        return String(value === null || value === undefined ? '' : value).replace(/[&<>"']/g, function (ch) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch];
        });
    }

    function num(value) {
        var n = Number(value || 0);
        // Số lượng lưu DECIMAL(15,3): bỏ phần .000 cho đỡ rối mắt.
        return n.toLocaleString('vi-VN', { maximumFractionDigits: 3 });
    }

    function money(value) {
        return Number(value || 0).toLocaleString('vi-VN', { maximumFractionDigits: 0 }) + ' đ';
    }

    function detailDate(value) {
        var raw = String(value || '').trim();
        if (!raw) return '—';

        var iso = raw.match(/^(\d{4})-(\d{2})-(\d{2})/);
        if (iso) return iso[3] + '/' + iso[2] + '/' + iso[1];

        var parsed = new Date(raw);
        return Number.isNaN(parsed.getTime())
            ? raw
            : parsed.toLocaleDateString('vi-VN');
    }

    /* ------------------------------------------------------------------ */
    /* Ô ngày                                                              */
    /* ------------------------------------------------------------------ */

    /*
     * Gắn flatpickr cho hai ô ngày: bấm lịch chọn được, mà gõ tay cũng được
     * (allowInput). Khung POS có sẵn flatpickr + gói tiếng Việt, nhưng nó chỉ
     * tự gắn cho input[type=date] với allowInput:false — nên ở đây tự gắn.
     *
     * Ô gốc luôn giữ Y-m-d để gửi lên server; ô người dùng nhìn thấy hiển thị
     * theo định dạng ngày cài trong WordPress.
     */
    function initDatePickers(onPicked) {
        var display = cfg.dateFormat || 'd/m/Y';

        document.querySelectorAll('.pit-date').forEach(function (input) {
            if (!window.flatpickr) {
                // CDN không tải được thì vẫn phải gõ tay được, đừng để ô chết.
                input.placeholder = display.toLowerCase().replace('y', 'yyyy');
                input.addEventListener('change', onPicked);
                return;
            }

            var locale = (window.flatpickr.l10ns &&
                (window.flatpickr.l10ns.vn || window.flatpickr.l10ns.vi)) || 'vn';

            var picker = window.flatpickr(input, {
                locale: locale,
                dateFormat: 'Y-m-d',
                altInput: true,
                altFormat: display,
                allowInput: true,
                disableMobile: true,
                onChange: onPicked,
                onClose: onPicked
            });

            // Ô hiển thị là thẻ mới do flatpickr dựng ra, chép lại gợi ý gõ tay
            // sang đó để nhân viên biết ô này gõ được chứ không chỉ bấm lịch.
            if (picker && picker.altInput && input.placeholder) {
                picker.altInput.placeholder = input.placeholder;
            }
        });
    }

    /**
     * Giá trị ISO của ô ngày.
     *
     * Có flatpickr thì input.value đã là Y-m-d. Không có thì tự đọc chữ người
     * dùng gõ — nhận 14/08/2026, 14-8-2026, 14082026 và 14/08 (năm nay).
     */
    function readDate(input) {
        if (input._flatpickr) {
            return input.value || '';
        }

        var value = input.value.trim();
        if (!value) return '';

        var parts = value.split(/[/.\- ]+/).filter(Boolean);
        var d, mo, y;

        if (parts.length >= 3) {
            d = +parts[0]; mo = +parts[1]; y = +parts[2];
        } else if (parts.length === 2) {
            d = +parts[0]; mo = +parts[1]; y = new Date().getFullYear();
        } else if (/^\d{6,8}$/.test(value)) {
            y = +value.slice(-4);
            var head = value.slice(0, -4);
            d = +head.slice(0, head.length > 3 ? 2 : 1);
            mo = +head.slice(head.length > 3 ? 2 : 1);
        } else {
            return '';
        }

        if (!d || !mo || !y) return '';
        if (y < 100) y += 2000;

        var probe = new Date(y, mo - 1, d);
        if (probe.getFullYear() !== y || probe.getMonth() !== mo - 1 || probe.getDate() !== d) {
            return ''; // 31/02 chẳng hạn
        }

        var pad = function (n) { return String(n).padStart(2, '0'); };
        return y + '-' + pad(mo) + '-' + pad(d);
    }

    function clearDate(input) {
        if (input._flatpickr) {
            input._flatpickr.clear();
        } else {
            input.value = '';
        }
    }

    /**
     * Đổ ngày vào ô.
     *
     * Có flatpickr thì phải đi qua setDate, gán thẳng .value chỉ đổi ô ẩn còn ô
     * người dùng nhìn thấy vẫn trống. Tham số false = đừng kích hoạt onChange,
     * nếu không nút chọn nhanh sẽ gọi tải lại tới hai lần.
     */
    function writeDate(input, isoDate) {
        if (!input) return;

        if (input._flatpickr) {
            input._flatpickr.setDate(isoDate || '', false, 'Y-m-d');
        } else {
            input.value = isoDate || '';
        }
    }

    function isoToday() {
        var now = new Date();
        var pad = function (n) { return String(n).padStart(2, '0'); };
        return now.getFullYear() + '-' + pad(now.getMonth() + 1) + '-' + pad(now.getDate());
    }

    /** Ngày ISO cách hôm nay `days` ngày (âm = lùi, dương = tiến). */
    function isoOffset(days) {
        var d = new Date();
        d.setDate(d.getDate() + days);
        var pad = function (n) { return String(n).padStart(2, '0'); };
        return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate());
    }

    function toast(message, tone) {
        var el = $('pit-toast');
        if (!el) return;

        el.textContent = message;
        el.className = 'pit-toast is-open' + (tone ? ' is-' + tone : '');
        clearTimeout(toastTimer);
        toastTimer = setTimeout(function () {
            el.className = 'pit-toast';
        }, tone === 'error' ? 7000 : 4000);
    }

    function post(action, payload) {
        var body = new FormData();
        body.append('action', action);
        body.append('nonce', cfg.nonce || '');
        Object.keys(payload || {}).forEach(function (key) {
            body.append(key, payload[key]);
        });

        return fetch(cfg.ajaxUrl, { method: 'POST', body: body, credentials: 'same-origin' })
            .then(function (response) {
                return response.json().catch(function () {
                    throw new Error('Máy chủ trả về dữ liệu không đọc được. Thử tải lại trang.');
                });
            })
            .then(function (json) {
                if (!json || !json.success) {
                    throw new Error((json && json.data && json.data.message) || 'Thao tác không thành công.');
                }
                return json.data;
            });
    }

    var ICON_IN = '<svg viewBox="0 0 20 20" fill="currentColor"><path d="M10 3a1 1 0 0 1 1 1v8.6l3.3-3.3a1 1 0 1 1 1.4 1.4l-5 5a1 1 0 0 1-1.4 0l-5-5a1 1 0 1 1 1.4-1.4L9 12.6V4a1 1 0 0 1 1-1Z"/></svg>';
    var ICON_OUT = '<svg viewBox="0 0 20 20" fill="currentColor"><path d="M10 17a1 1 0 0 1-1-1V7.4l-3.3 3.3a1 1 0 0 1-1.4-1.4l5-5a1 1 0 0 1 1.4 0l5 5a1 1 0 1 1-1.4 1.4L11 7.4V16a1 1 0 0 1-1 1Z"/></svg>';

    /* ------------------------------------------------------------------ */
    /* Hộp thoại xác nhận                                                  */
    /* ------------------------------------------------------------------ */

    /*
     * Thay cho confirm()/prompt() của trình duyệt. Trang này chạy trong iframe
     * "Tiện ích" nên popup hệ thống nhảy ra giữa màn hình, tách rời khỏi phiếu
     * đang thao tác và không tôn trọng giao diện POS.
     *
     * Trả về Promise: resolve chuỗi người dùng nhập (rỗng nếu không hỏi lý do),
     * hoặc null khi bấm quay lại / Esc.
     */
    // Modal TOÀN TRANG báo phiếu chuyển kho vừa đồng bộ (chỉ báo — dữ liệu đã tự cập nhật).
    function showSyncModal(info) {
        var created = (info && info.created) || 0;
        var updated = (info && info.updated) || 0;
        if (created + updated <= 0) return;
        var parts = [];
        if (created) parts.push(created + ' phiếu mới về');
        if (updated) parts.push(updated + ' phiếu vừa được sửa');
        var msg = $('pit-sync-modal-message');
        if (msg) msg.textContent = 'Vừa đồng bộ từ HTsoft: ' + parts.join(' · ') + '.';
        var box = $('pit-sync-modal');
        if (box) box.classList.add('is-open');
    }

    function closeSyncModal() {
        var box = $('pit-sync-modal');
        if (box) box.classList.remove('is-open');
    }

    function ask(options) {
        var opts = options || {};

        return new Promise(function (resolve) {
            var box = $('pit-ask');
            var input = $('pit-ask-input');
            var field = $('pit-ask-field');
            var error = $('pit-ask-error');
            var okBtn = $('pit-ask-ok');

            $('pit-ask-title').textContent = opts.title || 'Xác nhận';
            $('pit-ask-message').textContent = opts.message || '';
            okBtn.textContent = opts.confirmLabel || 'Xác nhận';
            okBtn.classList.toggle('pos-btn-danger', !!opts.danger);
            okBtn.classList.toggle('pos-btn-primary', !opts.danger);

            var needsReason = !!opts.reasonLabel;
            field.style.display = needsReason ? '' : 'none';
            $('pit-ask-label').textContent = opts.reasonLabel || '';
            input.value = '';
            input.placeholder = opts.reasonPlaceholder || '';
            error.textContent = '';
            error.classList.remove('is-shown');

            // Ô mật khẩu (dùng cho hủy phiếu). Khi bật -> resolve trả OBJECT {password[, reason]}.
            var needsPass = !!opts.passwordLabel;
            var passField = $('pit-ask-pass-field');
            var passInput = $('pit-ask-pass');
            var passError = $('pit-ask-pass-error');
            if (passField) { passField.style.display = needsPass ? '' : 'none'; }
            if (needsPass && passInput) {
                $('pit-ask-pass-label').textContent = opts.passwordLabel || 'Mật khẩu';
                passInput.value = '';
                passInput.placeholder = opts.passwordPlaceholder || '';
            }
            if (passError) { passError.textContent = ''; passError.classList.remove('is-shown'); }

            box.classList.add('is-open');
            setTimeout(function () {
                (needsPass && passInput ? passInput : (needsReason ? input : okBtn)).focus();
            }, 30);

            function cleanup() {
                box.classList.remove('is-open');
                okBtn.removeEventListener('click', onOk);
                input.removeEventListener('keydown', onKey);
                if (passInput) { passInput.removeEventListener('keydown', onPassKey); }
                document.removeEventListener('keydown', onEsc);
                closers.forEach(function (el) {
                    el.removeEventListener('click', onCancel);
                });
            }

            function onOk() {
                var value = input.value.trim();
                if (needsReason && !value) {
                    error.textContent = 'Nhập lý do thì mới gửi được.';
                    error.classList.add('is-shown');
                    input.focus();
                    return;
                }
                if (needsPass) {
                    var pass = passInput ? passInput.value : '';
                    if (!pass) {
                        passError.textContent = 'Nhập mật khẩu để hủy phiếu.';
                        passError.classList.add('is-shown');
                        passInput.focus();
                        return;
                    }
                    cleanup();
                    resolve({ password: pass, reason: value });
                    return;
                }
                cleanup();
                resolve(value);
            }

            function onPassKey(event) {
                if (event.key === 'Enter') { onOk(); }
            }

            function onCancel() {
                cleanup();
                resolve(null);
            }

            function onKey(event) {
                // Ctrl/Cmd+Enter để gửi, vì ô lý do là textarea nhiều dòng.
                if (event.key === 'Enter' && (event.ctrlKey || event.metaKey)) {
                    onOk();
                }
            }

            function onEsc(event) {
                if (event.key === 'Escape') {
                    event.stopPropagation();
                    onCancel();
                }
            }

            var closers = Array.prototype.slice.call(box.querySelectorAll('[data-pit-ask-close]'));
            okBtn.addEventListener('click', onOk);
            input.addEventListener('keydown', onKey);
            if (passInput) { passInput.addEventListener('keydown', onPassKey); }
            document.addEventListener('keydown', onEsc);
            closers.forEach(function (el) {
                el.addEventListener('click', onCancel);
            });
        });
    }

    /* ------------------------------------------------------------------ */
    /* Danh sách                                                           */
    /* ------------------------------------------------------------------ */

    function readFilters() {
        state.direction = 'all';
        state.status = 'all';
        state.search = '';
        state.dateFrom = readDate($('pit-f-from'));
        state.dateTo = readDate($('pit-f-to'));
    }

    function load(resetPage) {
        if (resetPage) {
            state.page = 1;
        }

        var reqId = ++state.reqId;
        state.loading = true;
        setLoading(true);

        post('tgs_pos_internal_transfer_list', {
            direction: state.direction,
            status: state.status,
            search: state.search,
            date_from: state.dateFrom,
            date_to: state.dateTo,
            page: state.page,
            per_page: state.perPage
        })
            .then(function (data) {
                // Bỏ qua kết quả cũ về sau kết quả mới (gõ nhanh trong ô tìm kiếm).
                if (reqId !== state.reqId) return;

                state.loading = false;
                setLoading(false);
                renderStats(data.summary || {});
                renderList(data.items || []);
                renderPager(data.pagination || {});
                // Auto-sync nền vừa kéo/sửa phiếu từ HTsoft → modal toàn trang báo cho nhân viên.
                if (data.auto_sync) {
                    showSyncModal(data.auto_sync);
                }
            })
            .catch(function (error) {
                if (reqId !== state.reqId) return;
                state.loading = false;
                setLoading(false);
                renderError(error.message);
            });
    }

    /*
     * Đang tải thì KHÔNG xoá danh sách đi nữa.
     *
     * Trước đây mỗi lần lọc là danh sách bị thay bằng chữ "Đang tải phiếu…",
     * màn hình trắng bốp rồi mới hiện lại — đổi ngày liên tục thì nhấp nháy
     * rất khó chịu. Giờ giữ nguyên kết quả cũ, chỉ làm mờ và quay đèn báo.
     * Lần đầu vào trang chưa có gì để giữ thì mới hiện chữ chờ.
     */
    function setLoading(isOn) {
        var chip = $('pit-loading');
        var list = $('pit-list');

        if (chip) chip.classList.toggle('is-on', isOn);
        if (!list) return;

        if (!isOn) {
            list.classList.remove('is-loading');
            return;
        }

        if (!list.children.length) {
            list.innerHTML = '<tr><td colspan="10" class="pit-table-empty">Đang tải phiếu…</td></tr>';
            return;
        }

        list.classList.add('is-loading');
    }

    function renderError(message) {
        $('pit-list').innerHTML = '<tr><td colspan="10" class="pit-table-empty pit-table-error">' +
            '<strong>Không tải được danh sách:</strong> ' + esc(message) + '</td></tr>';
        updateTableFooter([]);
        $('pit-pager').innerHTML = '';
    }

    function renderStats(summary) {
        function set(id, value) {
            var el = $(id);
            if (el) el.textContent = value;
        }

        var pending = (summary.in_pending || 0) + (summary.out_pending || 0);

        set('pit-stat-in-value', num(summary.in_total || 0));
        set('pit-stat-out-value', num(summary.out_total || 0));
        set('pit-stat-todo-value', num(pending));

        /*
         * Chỗ nhấn mạnh duy nhất: còn phiếu chờ thì ô "Đang chờ duyệt" chuyển
         * hổ phách. Không dựng thêm dải màu to phía trên nữa — đã thử và nó chỉ
         * lặp lại đúng con số này, làm trang dài ra chứ không nói thêm gì.
         */
        var todoCard = document.querySelector('[data-status="pending"]');
        if (todoCard) {
            todoCard.classList.toggle('is-alert', pending > 0);
        }
    }

    /** "Vĩnh Tường" + mã 2001 -> "Vĩnh Tường (2001)" */
    function partnerLabel(item) {
        return esc(item.partner_name) +
            (item.partner_code ? ' <span class="pit-code-tag">' + esc(item.partner_code) + '</span>' : '');
    }

    function renderList(items) {
        var host = $('pit-list');

        if (!items.length) {
            host.innerHTML = '<tr><td colspan="10" class="pit-table-empty">Không có phiếu phù hợp bộ lọc.</td></tr>';
            updateTableFooter([]);
            refreshSmartGrid();
            return;
        }

        host.innerHTML = items.map(rowHtml).join('');
        updateTableFooter(items);
        refreshSmartGrid();
    }

    function refreshSmartGrid() {
        if (typeof window.tgsPosSmartGridInit !== 'function') return;
        window.requestAnimationFrame(function () {
            window.tgsPosSmartGridInit($('pit-table')?.parentElement || document);
        });
    }

    function rowHtml(item, index) {
        var isIn = item.direction === 'in';

        return '<tr class="pit-table-row pit-row-' + (isIn ? 'in' : 'out') + '" data-direction="' +
            (isIn ? 'in' : 'out') + '" data-id="' + item.ledger_id + '" tabindex="0" title="Bấm để xem chi tiết phiếu">' +
            '<td class="pit-num pit-stt">' + (((state.page - 1) * state.perPage) + index + 1) + '</td>' +
            '<td><span class="pit-dir pit-dir-' + (isIn ? 'in' : 'out') + '">' +
                (isIn ? ICON_IN : ICON_OUT) + (isIn ? 'Nhận về' : 'Xuất đi') + '</span></td>' +
            '<td><span class="pit-code">' + esc(item.code) + '</span></td>' +
            '<td class="pit-flow" title="' + esc(item.flow + ': ' + item.partner_name) + '">' +
                '<span class="pit-partner-name">' + partnerLabel(item) + '</span>' +
                (item.partner_role ? '<span class="pit-partner-role">' + esc(item.partner_role) + '</span>' : '') + '</td>' +
            '<td>' + esc(item.ticket_date || '—') + '</td>' +
            '<td class="pit-num">' + num(item.line_count) + '</td>' +
            '<td class="pit-num">' + num(item.total_quantity) + '</td>' +
            '<td title="' + esc(item.code_source || '') + '">' + esc(item.code_source || '—') + '</td>' +
            '<td><span class="pit-badge pit-badge-' + esc(item.state_tone) + '">' + esc(item.state_label) + '</span></td>' +
            '<td class="pit-table-note" title="' + esc(item.note || '') + '">' + esc(item.note || '—') + '</td>' +
        '</tr>';
    }

    function updateTableFooter(items) {
        var totals = items.reduce(function (sum, item) {
            sum.lines += Number(item.line_count || 0);
            sum.quantity += Number(item.total_quantity || 0);
            return sum;
        }, { lines: 0, quantity: 0 });

        $('pit-foot-count').textContent = 'Tổng trang: ' + num(items.length) + ' phiếu';
        $('pit-foot-lines').textContent = num(totals.lines);
        $('pit-foot-quantity').textContent = num(totals.quantity);
    }

    function renderPager(pagination) {
        window.TGSPosPagination.render('pit-pager', pagination, function (page) {
            state.page = page;
            load(false);
        });
    }

    /* ------------------------------------------------------------------ */
    /* Chi tiết phiếu                                                      */
    /* ------------------------------------------------------------------ */

    function openDetailView() {
        $('pit-list-view').hidden = true;
        $('pit-detail-view').hidden = false;
        $('pit-detail-view').scrollTop = 0;
        window.scrollTo({ top: 0, behavior: 'auto' });
    }

    function closeDetailView() {
        $('pit-detail-view').hidden = true;
        $('pit-list-view').hidden = false;
        current = null;
    }

    function openDetail(ledgerId) {
        /*
         * Mở CHI TIẾT quan trọng hơn mở danh sách nhiều: xem danh sách chỉ là
         * lướt qua, còn mở đúng một phiếu ra xem là đang thật sự làm việc với
         * phiếu đó. Ghi ngay lúc bấm, không đợi tải xong — tải hỏng thì vẫn
         * phải biết có người vào xem.
         */
        if (window.tgsPosActivity) {
            window.tgsPosActivity.push('internal_transfer_detail_view', {
                order_id: Number(ledgerId) || 0,
                source: 'nut_chi_tiet'
            });
        }

        current = null;
        openDetailView();

        $('pit-m-title').textContent = 'Đang mở phiếu…';
        $('pit-m-subtitle').textContent = '';
        $('pit-m-body').innerHTML = '<div class="pit-placeholder"><strong>Đang tải chi tiết…</strong></div>';
        $('pit-m-actions').innerHTML = '';
        $('pit-m-msg').textContent = '';

        post('tgs_pos_internal_transfer_detail', { ledger_id: ledgerId })
            .then(function (data) {
                current = data.ticket;
                renderDetail(data.ticket, data.items || []);
            })
            .catch(function (error) {
                $('pit-m-title').textContent = 'Không mở được phiếu';
                $('pit-m-body').innerHTML = '<div class="pit-placeholder"><strong>Lỗi</strong>' + esc(error.message) + '</div>';
            });
    }

    function renderDetail(ticket, items) {
        var isIn = ticket.direction === 'in';

        var partner = ticket.partner_name + (ticket.partner_code ? ' · mã ' + ticket.partner_code : '');

        $('pit-m-title').textContent = (isIn ? 'Phiếu nhận hàng ' : 'Phiếu xuất hàng ') + ticket.code;
        $('pit-m-subtitle').textContent = ticket.flow + ': ' + partner +
            (ticket.partner_role ? ' (' + ticket.partner_role + ')' : '');

        var canEdit = !!ticket.can_edit_note;
        var showItemNotes = true;
        var showGeneralNote = canEdit || String(ticket.note || '').trim() !== '';
        var statusTone = ticket.state_tone === 'danger'
            ? 'danger'
            : (ticket.state_tone === 'warning' ? 'warning' : 'normal');

        var noteHtml = '';
        if (showGeneralNote) {
            noteHtml = '<div class="pit-note-box">' +
                '<label class="pit-summary-label" for="pit-note">Ghi chú chung</label>' +
                (canEdit
                    ? '<textarea id="pit-note" class="pos-control" rows="2" placeholder="Ví dụ: thiếu 1 thùng sữa, đã báo kho">' + esc(ticket.note) + '</textarea>'
                    : '<div class="pit-note-readonly" id="pit-note">' + esc(ticket.note) + '</div>') +
            '</div>';
        }

        var html =
            '<section class="pit-detail-info-block" aria-label="Thông tin phiếu">' +
                '<div class="pit-detail-summary">' +
                '<div class="pit-detail-partner">' +
                    '<div class="pit-summary-label">Nơi đối ứng</div>' +
                    '<div class="pit-summary-value">' + esc(partner + (ticket.partner_role ? ' · ' + ticket.partner_role : '')) + '</div>' +
                '</div>' +
                '<div class="pit-detail-stat"><span>Ngày phiếu</span><strong>' + esc(detailDate(ticket.ticket_date)) + '</strong></div>' +
                '<div class="pit-detail-stat"><span>Trạng thái</span><strong class="pit-detail-status is-' + statusTone + '">' + esc(ticket.state_label) + '</strong></div>' +
                '<div class="pit-detail-stat"><span>Số dòng hàng</span><strong>' + num(ticket.line_count) + '</strong></div>' +
                '<div class="pit-detail-stat"><span>Tổng số lượng</span><strong>' + num(ticket.total_quantity) + '</strong></div>' +
                '<div class="pit-detail-stat"><span>Giá trị</span><strong>' + esc(money(ticket.total_amount)) + '</strong></div>' +
                    '<div class="pit-detail-stat"><span>Chứng từ</span><strong>' + esc(ticket.code_source || '—') + '</strong></div>' +
                '</div>' +
                (noteHtml ? '<div class="pit-detail-message-row">' + noteHtml + '</div>' : '') +
            '</section>' +
            '<section class="pit-products-block" aria-label="Danh sách sản phẩm">' +
                '<div class="pit-items-toolbar">' +
                    '<div class="pit-items-heading">Danh sách hàng hóa <span>' + num(items.length) + ' dòng</span></div>' +
                '</div>' +
                '<div class="pit-items-wrap pos-table-scroll-frame">' +
                    '<table id="pit-detail-items-table" class="pit-items pos-table min-w-full text-sm pos-smart-grid" data-pos-smart-grid="1" ' +
                        'data-smart-grid-stt="false" data-grid-schema="internal-transfer-items-1" data-pos-excel-tools="off">' +
                        '<thead><tr>' +
                            '<th class="pos-table-th text-center" data-column-key="stt" data-grid-locked="true" style="width:44px">#</th>' +
                            '<th class="pos-table-th" data-column-key="sku">Mã hàng</th>' +
                            '<th class="pos-table-th" data-column-key="name">Tên hàng</th>' +
                            '<th class="pos-table-th" data-column-key="unit" style="width:70px">ĐVT</th>' +
                            '<th class="pos-table-th-right" data-column-key="quantity" data-type="number" style="width:90px">Số lượng</th>' +
                            '<th class="pos-table-th" data-column-key="lot-exp" style="width:110px">Lô / HSD</th>' +
                            (showItemNotes ? '<th class="pos-table-th" data-column-key="note" style="width:230px">Ghi chú dòng</th>' : '') +
                        '</tr></thead>' +
                        '<tbody id="pit-item-rows">' + itemRowsHtml(items, canEdit, showItemNotes) + '</tbody>' +
                        '<tfoot><tr class="pit-items-total">' +
                            '<td>' + num(items.length) + '</td>' +
                            '<td></td><td></td><td></td>' +
                            '<td class="pit-num">' + num(ticket.total_quantity) + '</td>' +
                            '<td></td>' +
                            (showItemNotes ? '<td></td>' : '') +
                        '</tr></tfoot>' +
                    '</table>' +
                '</div>' +
            '</section>';

        $('pit-m-body').innerHTML = html;
        renderDetailActions(ticket);

    }

    function itemRowsHtml(items, canEdit, showItemNotes) {
        if (!items.length) {
            return '<tr><td colspan="' + (showItemNotes ? 7 : 6) + '" style="text-align:center;color:#94a3b8;padding:1.5rem">Phiếu chưa có dòng hàng nào.</td></tr>';
        }

        return items.map(function (item, index) {
            var lot = [item.lot_code, item.exp_date ? 'HSD ' + item.exp_date : '']
                .filter(Boolean).join(' · ');
            if (!lot && item.lot_count > 0) {
                lot = item.lot_count + ' lô';
            }

            return '<tr>' +
                '<td>' + (index + 1) + '</td>' +
                '<td>' + esc(item.sku) + '</td>' +
                '<td class="pit-item-name" title="' + esc(item.name) + '">' + esc(item.name) + (item.is_gift ? '<span class="pit-gift">Tặng</span>' : '') + '</td>' +
                '<td>' + esc(item.unit) + '</td>' +
                '<td class="pit-num">' + num(item.quantity) + '</td>' +
                '<td>' + esc(lot || '—') + '</td>' +
                (showItemNotes ? '<td>' + (canEdit
                    ? '<input type="text" class="pit-item-note" data-item="' + item.item_id + '" value="' + esc(item.note) + '">'
                    : '<span class="pit-item-note-readonly">' + esc(item.note || '') + '</span>') + '</td>' : '') +
            '</tr>';
        }).join('');
    }

    function renderDetailActions(ticket) {
        var keep = ' data-pos-ui-keep="1"';
        var buttons = '';

        if (ticket.can_edit_note) {
            buttons += '<button type="button" class="pos-btn pos-btn-secondary" data-mact="save-notes"' + keep + '>Lưu ghi chú</button>';
        }
        if (ticket.can_reject) {
            buttons += '<button type="button" class="pos-btn pit-btn-cancel" data-mact="reject"' + keep + '>Hủy phiếu</button>';
        }
        if (ticket.can_restore) {
            buttons += '<button type="button" class="pos-btn pos-btn-primary" data-mact="restore"' + keep + '>Khôi phục</button>';
        }
        if (ticket.can_repush_htsoft) {
            buttons += '<button type="button" class="pos-btn pos-btn-secondary" data-mact="repush-htsoft"' + keep + '>Đẩy duyệt lên HTsoft</button>';
        }
        if (ticket.can_unapprove) {
            buttons += '<button type="button" class="pos-btn pos-btn-secondary" data-mact="unapprove"' + keep + '>Quay lại chờ duyệt</button>';
        }
        if (ticket.can_approve) {
            buttons += '<button type="button" class="pos-btn pos-btn-primary" data-mact="approve"' + keep + '>' +
                esc(ticket.action_label) + '</button>';
        }

        $('pit-m-actions').innerHTML = buttons;
        $('pit-m-msg').textContent = buttons ? '' : 'Phiếu này không cần thao tác thêm.';
        $('pit-detail-view').classList.toggle('is-passive', !buttons);
    }

    function collectNotes() {
        var notes = {};
        document.querySelectorAll('#pit-item-rows input[data-item]').forEach(function (input) {
            notes[input.dataset.item] = input.value;
        });
        return notes;
    }

    function saveNotes(silent) {
        if (!current) return Promise.resolve();

        var noteEl = $('pit-note');

        return post('tgs_pos_internal_transfer_save_notes', {
            ledger_id: current.ledger_id,
            note: noteEl ? noteEl.value : '',
            item_notes: JSON.stringify(collectNotes())
        }).then(function (data) {
            if (!silent) {
                toast(data.message || 'Đã lưu ghi chú.', 'ok');
            }
        });
    }

    /* ------------------------------------------------------------------ */
    /* Duyệt / hủy                                                         */
    /* ------------------------------------------------------------------ */

    function busy(on) {
        document.querySelectorAll('.pit-page .pos-btn, .pit-modal .pos-btn').forEach(function (button) {
            button.disabled = on;
        });
    }

    /** Thông tin ngắn về phiếu để nhắc lại trong hộp thoại xác nhận. */
    function ticketLine(ledgerId) {
        if (current && String(current.ledger_id) === String(ledgerId)) {
            return current.code + ' · ' + current.flow + ': ' + current.partner_name;
        }

        var host = document.querySelector('tr[data-id="' + ledgerId + '"]');
        if (!host) return '';

        var code = host.querySelector('.pit-code');
        var flow = host.querySelector('.pit-flow');
        return [code && code.textContent, flow && flow.textContent.replace(/\s+/g, ' ').trim()]
            .filter(Boolean).join(' · ');
    }

    function approve(ledgerId, fromDetail) {
        var host = document.querySelector('tr[data-id="' + ledgerId + '"]');
        var isOut = (current && String(current.ledger_id) === String(ledgerId) && current.direction === 'out') ||
            (host && host.dataset.direction === 'out');
        var line = ticketLine(ledgerId);

        ask({
            title: isOut ? 'Duyệt xuất hàng?' : 'Duyệt nhận hàng?',
            message: (line ? line + '\n\n' : '') + (isOut
                ? 'Sau khi duyệt, hàng bị trừ khỏi tồn kho của shop.'
                : 'Sau khi duyệt, hàng được cộng vào tồn kho của shop.'),
            confirmLabel: isOut ? 'Duyệt xuất hàng' : 'Duyệt nhận hàng'
        }).then(function (answer) {
            if (answer === null) return;

            busy(true);

            // Ghi chú đang gõ dở phải xuống DB trước khi duyệt, không thì mất.
            var before = fromDetail && current && current.can_edit_note
                ? saveNotes(true).catch(function () { /* mất ghi chú không được chặn duyệt */ })
                : Promise.resolve();

            return before
                .then(function () {
                    return post('tgs_pos_internal_transfer_approve', { ledger_id: ledgerId, note: '' });
                })
                .then(function (data) {
                    var message = data.message || 'Đã duyệt phiếu.';
                    if (data.warnings && data.warnings.length) {
                        message += '\n\n' + data.warnings.join('\n');
                    }
                    toast(message, data.warnings && data.warnings.length ? 'error' : 'ok');
                    if (fromDetail) closeDetailView();
                    load(false);
                })
                .catch(function (error) {
                    toast(error.message, 'error');
                })
                .then(function () {
                    busy(false);
                });
        });
    }

    function reject(ledgerId, fromDetail) {
        var line = ticketLine(ledgerId);

        ask({
            title: 'Hủy phiếu này?',
            message: (line ? line + '\n\n' : '')
                + 'Hủy sẽ chuyển CẢ phiếu cha + con sang trạng thái ĐÃ HỦY và đảo tồn kho về đúng '
                + '(kể cả phiếu đã duyệt). Nhập mật khẩu để xác nhận.',
            confirmLabel: 'Hủy phiếu',
            danger: true,
            passwordLabel: 'Mật khẩu hủy phiếu',
            passwordPlaceholder: 'Nhập mật khẩu…'
        }).then(function (answer) {
            if (answer === null) return;

            busy(true);

            return post('tgs_pos_internal_transfer_reject', {
                ledger_id: ledgerId,
                password: answer.password,
                reason: answer.reason || ''
            })
                .then(function (data) {
                    toast(data.message || 'Đã hủy phiếu.', 'ok');
                    if (fromDetail) closeDetailView();
                    load(false);
                })
                .catch(function (error) {
                    toast(error.message, 'error');
                })
                .then(function () {
                    busy(false);
                });
        });
    }

    function restore(ledgerId, fromModal) {
        var line = ticketLine(ledgerId);

        ask({
            title: 'Khôi phục phiếu này?',
            message: (line ? line + '\n\n' : '')
                + 'Khôi phục sẽ chuyển CẢ phiếu cha + con về trạng thái ĐÃ DUYỆT và cập nhật lại tồn kho. '
                + 'Nhập mật khẩu để xác nhận.',
            confirmLabel: 'Khôi phục',
            passwordLabel: 'Mật khẩu khôi phục',
            passwordPlaceholder: 'Nhập mật khẩu…'
        }).then(function (answer) {
            if (answer === null) return;

            busy(true);

            return post('tgs_pos_internal_transfer_restore', {
                ledger_id: ledgerId,
                password: answer.password
            })
                .then(function (data) {
                    toast(data.message || 'Đã khôi phục phiếu.', 'ok');
                    if (fromModal) closeModal();
                    load(false);
                })
                .catch(function (error) {
                    toast(error.message, 'error');
                })
                .then(function () {
                    busy(false);
                });
        });
    }

    function repushHtsoft(ledgerId) {
        busy(true);
        post('tgs_pos_internal_transfer_repush_htsoft', { ledger_id: ledgerId })
            .then(function (data) {
                toast(data.message || 'Đã đẩy duyệt lên HTsoft.', 'ok');
            })
            .catch(function (error) {
                toast(error.message, 'error');
            })
            .then(function () {
                busy(false);
            });
    }

    function unapprove(ledgerId, fromModal) {
        var line = ticketLine(ledgerId);

        ask({
            title: 'Quay lại chờ duyệt?',
            message: (line ? line + '\n\n' : '')
                + 'Phiếu (cha + con) sẽ về CHỜ DUYỆT, hàng tạm ra khỏi tồn kho shop. '
                + 'Nhập mật khẩu để xác nhận.',
            confirmLabel: 'Quay lại chờ duyệt',
            passwordLabel: 'Mật khẩu',
            passwordPlaceholder: 'Nhập mật khẩu…'
        }).then(function (answer) {
            if (answer === null) return;

            busy(true);

            return post('tgs_pos_internal_transfer_unapprove', {
                ledger_id: ledgerId,
                password: answer.password
            })
                .then(function (data) {
                    toast(data.message || 'Đã quay lại chờ duyệt.', 'ok');
                    if (fromModal) closeModal();
                    load(false);
                })
                .catch(function (error) {
                    toast(error.message, 'error');
                })
                .then(function () {
                    busy(false);
                });
        });
    }

    /* ------------------------------------------------------------------ */
    /* Gắn sự kiện                                                         */
    /* ------------------------------------------------------------------ */

    /**
     * Tô sáng nút chọn nhanh nào đang đúng với khoảng ngày trong hai ô.
     * Gõ tay hay bấm lịch ra đúng khoảng đó thì nút cũng phải sáng, chứ không
     * chỉ sáng khi bấm vào nó.
     */
    function syncQuickRange() {
        var today = isoToday();

        document.querySelectorAll('[data-range]').forEach(function (el) {
            var same = state.dateFrom === today && state.dateTo === today;
            el.classList.toggle('is-active', same);
        });
    }

    /** Tô sáng ô tổng hợp nào đang khớp với bộ lọc hiện tại. */
    function syncQuickCards() {
        document.querySelectorAll('[data-dir]').forEach(function (el) {
            var same = el.dataset.dir === state.direction &&
                (el.dataset.status || 'all') === state.status;
            el.classList.toggle('is-active', same);
        });
    }

    /*
     * Bấm ô tổng hợp đang sáng thì bỏ lọc, quay về xem tất cả. Trước đây bấm
     * "Hàng xuất đi" rồi là kẹt luôn, phải xóa hết bộ lọc mới ra được.
     */
    function applyQuickFilter(el) {
        var alreadyOn = el.classList.contains('is-active');

        state.direction = alreadyOn ? 'all' : (el.dataset.dir || 'all');
        state.status = alreadyOn ? 'all' : (el.dataset.status || 'all');

        syncQuickCards();
        load(true);
    }

    function bind() {
        document.querySelectorAll('[data-dir]').forEach(function (el) {
            el.addEventListener('click', function () {
                applyQuickFilter(el);
            });
        });

        initDatePickers(function () {
            readFilters();
            syncQuickRange();
        });

        $('pit-f-apply').addEventListener('click', function () {
            readFilters();
            syncQuickCards();
            syncQuickRange();
            load(true);
        });

        document.querySelector('.pit-filters').addEventListener('keydown', function (event) {
            if (event.key !== 'Enter') return;
            event.preventDefault();
            readFilters();
            syncQuickCards();
            syncQuickRange();
            load(true);
        });

        // Chọn nhanh khoảng ngày: đổ ngày vào hai ô rồi lọc luôn
        document.querySelectorAll('[data-range]').forEach(function (el) {
            el.addEventListener('click', function () {
                writeDate($('pit-f-from'), isoToday());
                writeDate($('pit-f-to'), isoToday());

                readFilters();
                syncQuickRange();
                load(true);
            });
        });


        $('pit-refresh').addEventListener('click', function () {
            load(false);
        });

        // Đồng bộ phiếu chuyển kho từ HTsoft: xem trước (dry) → xác nhận → chạy thật → tải lại.
        var syncBtn = $('pit-sync');
        if (syncBtn) {
            syncBtn.addEventListener('click', function () {
                syncBtn.disabled = true;
                var oldText = syncBtn.textContent;
                syncBtn.textContent = 'Đang kiểm tra…';
                post('tgs_pos_internal_transfer_sync', { dry: 1 })
                    .then(function (data) {
                        if (!data || data.source !== 'htsoft') {
                            toast((data && data.error) || 'Chưa đọc được HTsoft (kiểm tra kết nối / chi nhánh).', 'error');
                            return null;
                        }
                        var s = data.summary || {};
                        var willCreate = s.created || 0;
                        var willUpdate = s.updated || 0;
                        if (!willCreate && !willUpdate) {
                            toast('Không có phiếu chuyển kho mới cần đồng bộ.', 'ok');
                            return null;
                        }
                        var parts = [];
                        if (willCreate) parts.push('tạo ' + willCreate + ' phiếu');
                        if (willUpdate) parts.push('cập nhật ' + willUpdate + ' phiếu (kế toán vừa sửa)');
                        return ask({
                            title: 'Đồng bộ phiếu chuyển kho từ HTsoft',
                            message: 'Sẽ ' + parts.join(' + ') + ' (đầu xuất tự duyệt, đầu nhận chờ duyệt)'
                                + (s.skipped_old ? ', bỏ qua ' + s.skipped_old + ' phiếu cũ' : '') + '. Đồng bộ thật?',
                            confirmLabel: 'Đồng bộ'
                        }).then(function (answer) {
                            if (answer === null) return null;
                            syncBtn.textContent = 'Đang đồng bộ…';
                            return post('tgs_pos_internal_transfer_sync', { dry: 0 }).then(function (d2) {
                                var s2 = (d2 && d2.summary) || {};
                                toast('Đã đồng bộ: tạo ' + (s2.created || 0) + ', cập nhật ' + (s2.updated || 0) + ' phiếu.', 'ok');
                                load(true);
                            });
                        });
                    })
                    .catch(function (error) {
                        toast(error && error.message ? error.message : 'Lỗi đồng bộ.', 'error');
                    })
                    .then(function () {
                        syncBtn.disabled = false;
                        syncBtn.textContent = oldText;
                    });
            });
        }

        // ---- Nhật ký thay đổi (JSONL, 10 ngày) ----
        var logState = { rows: [], filter: 'all' };

        function logMatches(row) {
            if (logState.filter === 'all') return true;
            if (logState.filter === 'htsoft') return row.actor === 'htsoft';
            if (logState.filter === 'shop') return row.actor === 'shop';
            if (logState.filter === 'alert') return row.tone === 'red' || row.tone === 'amber';
            return true;
        }

        function renderLog() {
            var body = $('pit-log-body');
            if (!body) return;
            var rows = logState.rows.filter(logMatches);
            if (!rows.length) {
                body.innerHTML = '<div class="pit-log-empty">Chưa có nhật ký nào'
                    + (logState.filter !== 'all' ? ' ở bộ lọc này' : ' trong 10 ngày gần đây') + '.</div>';
                return;
            }
            logState.shown = rows;
            body.innerHTML = rows.map(function (r, idx) {
                var badge = r.actor
                    ? '<span class="pit-log-badge ' + esc(r.actor) + '">' + esc(r.actor_label) + '</span>'
                    : '';
                var dir = r.direction_label
                    ? '<span class="pit-log-dir">' + esc(r.direction_label) + '</span>' : '';
                var meta = [];
                if (r.pckcode) meta.push('Phiếu HTsoft <b>' + esc(r.pckcode) + '</b>');
                if (r.code) meta.push('Mã BT <b>' + esc(r.code) + '</b>');
                if (r.partner) meta.push('Nơi đối ứng <b>' + esc(r.partner) + '</b>');
                return '<div class="pit-log-item tone-' + esc(r.tone || 'gray') + '">'
                    + '<div class="pit-log-ico">' + esc(r.icon) + '</div>'
                    + '<div class="pit-log-main">'
                    + '<p class="pit-log-ttl">' + esc(r.title) + ' ' + badge + '</p>'
                    + '<div class="pit-log-meta">' + dir + ' ' + meta.join(' · ') + '</div>'
                    + (r.detail ? '<div class="pit-log-detail">' + esc(r.detail) + '</div>' : '')
                    + '<button type="button" class="pit-log-more" data-log-idx="' + idx + '">🔍 Chi tiết</button>'
                    + '<div class="pit-log-x" data-log-x="' + idx + '" hidden></div>'
                    + '</div>'
                    + '<div class="pit-log-when" title="' + esc(r.when_full) + '">' + esc(r.when) + '</div>'
                    + '</div>';
            }).join('');
        }

        // Chi tiết 1 dòng nhật ký: thay đổi trước → sau, dòng hàng, dấu vết HTsoft, bản ghi gốc (debug).
        function logNum(v) {
            var n = Number(v);
            if (!isFinite(n)) return esc(v == null ? '' : String(v));
            return n.toLocaleString('vi-VN', { maximumFractionDigits: 3 });
        }

        function logDetailHtml(r) {
            var html = '';
            var diff = Array.isArray(r.diff) ? r.diff : [];
            if (diff.length) {
                var kLabel = {
                    qty: ['Đổi số lượng', 'k-change'], add: ['Thêm dòng', 'k-add'], remove: ['Bỏ dòng', 'k-remove'],
                    price: ['Đổi đơn giá', 'k-change'], line_note: ['Đổi ghi chú dòng', 'k-change'],
                    note: ['Đổi ghi chú phiếu', 'k-change'], date: ['Đổi ngày chứng từ', 'k-change']
                };
                html += '<h5>Thay đổi (' + diff.length + ')</h5><table><thead><tr>'
                    + '<th>Loại</th><th>Mã hàng</th><th>Tên hàng</th><th>Trước</th><th>Sau</th></tr></thead><tbody>'
                    + diff.map(function (d) {
                        var lb = kLabel[d.k] || [d.k || '?', 'k-change'];
                        var isNum = d.k === 'qty' || d.k === 'price' || d.k === 'add' || d.k === 'remove';
                        var from = d.from == null ? '—' : (isNum ? logNum(d.from) : esc(d.from || '(trống)'));
                        var to = d.to == null ? '—' : (isNum ? logNum(d.to) : esc(d.to || '(trống)'));
                        if (d.k === 'add') from = '—';
                        if (d.k === 'remove') to = '0 (bỏ)';
                        return '<tr><td class="' + lb[1] + '">' + esc(lb[0]) + '</td>'
                            + '<td>' + esc(d.sku || '') + '</td><td>' + esc(d.name || '') + '</td>'
                            + '<td class="' + (isNum ? 'num ' : '') + 'old">' + from + '</td>'
                            + '<td class="' + (isNum ? 'num ' : '') + 'new">' + to + '</td></tr>';
                    }).join('')
                    + '</tbody></table>';
            }

            var items = Array.isArray(r.items) ? r.items : [];
            if (items.length) {
                var total = items.reduce(function (s, it) { return s + (Number(it.qty) || 0); }, 0);
                html += '<h5>Dòng hàng (' + (r.items_total || items.length) + ' dòng · tổng SL ' + logNum(total) + ')</h5>'
                    + '<table><thead><tr><th>#</th><th>Mã hàng</th><th>Tên hàng</th><th>SL</th></tr></thead><tbody>'
                    + items.map(function (it, i) {
                        return '<tr><td>' + (i + 1) + '</td><td>' + esc(it.sku) + '</td><td>' + esc(it.name || '')
                            + '</td><td class="num">' + logNum(it.qty) + '</td></tr>';
                    }).join('')
                    + '</tbody></table>';
            }

            var ht = r.ht || {};
            var trace = [
                ['Ngày chứng từ', ht.ngay], ['Lần lưu/sửa gần nhất (HTsoft)', ht.submited],
                ['Người lưu/sửa (HTsoft)', ht.submited_by],
                ['Trạng thái HTsoft', ht.approved ? 'Đã duyệt' : (ht.ngay ? 'Chưa duyệt' : '')],
                ['Duyệt lúc', ht.approved_at], ['Người duyệt', ht.approved_by],
                ['Mốc thay đổi dùng để đồng bộ', ht.lastchange], ['UPDATEDDATE (HTsoft)', ht.updated]
            ].filter(function (p) { return p[1]; });
            if (trace.length) {
                html += '<h5>Dấu vết HTsoft (nguyên nhân)</h5><div class="trace">'
                    + trace.map(function (p) { return '<span>' + esc(p[0]) + '</span><span>' + esc(p[1]) + '</span>'; }).join('')
                    + '</div>';
            }
            if (r.raw && r.raw.reason) {
                html += '<h5>Lý do</h5><div>' + esc(r.raw.reason) + '</div>';
            }
            if (!diff.length && !items.length && !trace.length) {
                html += '<div class="pit-log-empty" style="padding:8px">Bản ghi này chưa có chi tiết (ghi trước khi nâng cấp nhật ký).</div>';
            }
            var raw = JSON.stringify(r.raw || {}, null, 2);
            html += '<h5>Bản ghi gốc (JSONL) <button type="button" class="copy" data-log-copy>Sao chép</button></h5>'
                + '<pre>' + esc(raw) + '</pre>';
            return html;
        }

        var logBodyEl = $('pit-log-body');
        if (logBodyEl) {
            logBodyEl.addEventListener('click', function (event) {
                var copyBtn = event.target.closest('[data-log-copy]');
                if (copyBtn) {
                    var pre = copyBtn.closest('.pit-log-x').querySelector('pre');
                    if (pre && navigator.clipboard) {
                        navigator.clipboard.writeText(pre.textContent).then(function () { toast('Đã sao chép bản ghi.', 'ok'); });
                    }
                    return;
                }
                var btn = event.target.closest('[data-log-idx]');
                if (!btn) return;
                var idx = Number(btn.dataset.logIdx);
                var box = logBodyEl.querySelector('[data-log-x="' + idx + '"]');
                if (!box) return;
                if (box.hidden) {
                    box.innerHTML = logDetailHtml((logState.shown || [])[idx] || {});
                    box.hidden = false;
                    btn.textContent = '▲ Thu gọn';
                } else {
                    box.hidden = true;
                    btn.textContent = '🔍 Chi tiết';
                }
            });
        }

        function loadLog() {
            var body = $('pit-log-body');
            if (body) body.innerHTML = '<div class="pit-log-empty">Đang tải nhật ký…</div>';
            post('tgs_pos_transfer_log', { limit: 300 })
                .then(function (data) {
                    logState.rows = (data && data.rows) || [];
                    renderLog();
                })
                .catch(function (error) {
                    if (body) body.innerHTML = '<div class="pit-log-empty">Không tải được nhật ký: '
                        + esc(error && error.message ? error.message : 'lỗi') + '</div>';
                });
        }

        function openLogModal() {
            var box = $('pit-log-modal');
            if (!box) return;
            box.classList.add('is-open');
            loadLog();
        }

        function closeLogModal() {
            var box = $('pit-log-modal');
            if (box) box.classList.remove('is-open');
        }

        var logBtn = $('pit-log-open');
        if (logBtn) logBtn.addEventListener('click', openLogModal);

        var logReload = $('pit-log-reload');
        if (logReload) logReload.addEventListener('click', loadLog);

        document.querySelectorAll('[data-pit-log-close]').forEach(function (el) {
            el.addEventListener('click', closeLogModal);
        });

        var logFilters = $('pit-log-filters');
        if (logFilters) {
            logFilters.addEventListener('click', function (event) {
                var chip = event.target.closest('[data-log-filter]');
                if (!chip) return;
                logState.filter = chip.dataset.logFilter;
                logFilters.querySelectorAll('.pit-log-chip').forEach(function (c) {
                    c.classList.toggle('is-active', c === chip);
                });
                renderLog();
            });
        }

        // Vào bằng menu "Nhật ký chuyển kho" (link có #nhat-ky) → tự mở modal nhật ký.
        if ((location.hash || '').replace('#', '') === 'nhat-ky') {
            openLogModal();
        }

        $('pit-list').addEventListener('click', function (event) {
            var row = event.target.closest('tr[data-id]');
            if (!row) return;

            openDetail(row.dataset.id);
        });

        $('pit-list').addEventListener('keydown', function (event) {
            if (event.key !== 'Enter') return;
            var row = event.target.closest('tr[data-id]');
            if (!row) return;

            event.preventDefault();
            openDetail(row.dataset.id);
        });

        $('pit-m-actions').addEventListener('click', function (event) {
            var button = event.target.closest('[data-mact]');
            if (!button || !current) return;

            if (button.dataset.mact === 'save-notes') {
                saveNotes(false).catch(function (error) {
                    toast(error.message, 'error');
                });
            } else if (button.dataset.mact === 'approve') {
                approve(current.ledger_id, true);
            } else if (button.dataset.mact === 'reject') {
                reject(current.ledger_id, true);
            } else if (button.dataset.mact === 'restore') {
                restore(current.ledger_id, true);
            } else if (button.dataset.mact === 'unapprove') {
                unapprove(current.ledger_id, true);
            } else if (button.dataset.mact === 'repush-htsoft') {
                repushHtsoft(current.ledger_id);
            }
        });

        document.querySelectorAll('[data-pit-close]').forEach(function (el) {
            el.addEventListener('click', closeDetailView);
        });

        document.querySelectorAll('[data-pit-sync-close]').forEach(function (el) {
            el.addEventListener('click', closeSyncModal);
        });

        document.addEventListener('keydown', function (event) {
            if (event.key !== 'Escape') return;
            if (!$('pit-detail-view').hidden) {
                closeDetailView();
            }
            var lm = $('pit-log-modal');
            if (lm && lm.classList.contains('is-open')) {
                closeLogModal();
            }
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        bind();

        // Mặc định lọc CỬA SỔ ±3 ngày quanh hôm nay (lùi 3, tiến 3) — để thấy cả phiếu
        // vừa về lẫn phiếu ngày mai. Đặt sau khi khởi tạo flatpickr để input ISO + ô ngày đồng bộ.
        writeDate($('pit-f-from'), isoOffset(-3));
        writeDate($('pit-f-to'), isoOffset(3));

        readFilters();
        syncQuickCards();
        syncQuickRange();
        load(true);
    });
})();
