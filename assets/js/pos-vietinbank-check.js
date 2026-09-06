(function ($) {
    'use strict';

    /**
     * VTBPoller — polling VietinBank API trong cửa sổ 5 phút QR.
     *
     * Khởi tạo sau khi QR modal hiện, gọi stop() khi staff bấm "Huỷ" hoặc khi
     * match / hết thời gian / mismatch / warning.
     *
     * Dùng window.tgsVtbCheck (được localize bởi PHP) để có ajaxUrl + nonce.
     */
    class VTBPoller {
        constructor(opts) {
            this.opts = Object.assign({
                payment_id:      0,
                bill_code:       '',
                expected_amount: 0,
                qr_expires_at_ts: 0,
                interval_ms:     3000,
                max_ticks:       100,  // safety net — tương đương ~5 phút @ 3s/lần
                onSuccess:       function () {},
                onAmountMismatch: function () {},
                onWarning:       function () {},
                onTimeout:       function () {},
                onCancelled:     function () {},
                onError:         function () {},
            }, opts || {});
            this.timer = null;
            this.tickCount = 0;
            this.stopped = false;
            this.reason = '';
            this.reportedAlerts = {};
        }

        start() {
            if (!this.opts.payment_id) {
                console.warn('[VTBPoller] missing payment_id');
                return;
            }
            this.tick();
            this.timer = setInterval(() => this.tick(), this.opts.interval_ms);
        }

        stop(reason) {
            if (this.stopped) return;
            this.stopped = true;
            if (this.timer) clearInterval(this.timer);
            this.timer = null;
            this.reason = reason || 'manual';
        }

        isExpired() {
            const now = Math.floor(Date.now() / 1000);
            const exp = Number(this.opts.qr_expires_at_ts || 0);
            // Nếu server không trả expires_ts hợp lệ (0 / NaN) → KHÔNG coi là
            // expired ngay, dựa vào max_ticks safety net (mặc định 100 ticks × 3s ≈ 5 phút).
            if (exp <= 0) return false;
            return now > exp;
        }

        reportAlertOnce(status, data) {
            const txnId = String((data && data.txn && data.txn.id) || 'unknown');
            const key = String(status || 'warning') + ':' + txnId;
            if (this.reportedAlerts[key]) return false;
            this.reportedAlerts[key] = true;
            return true;
        }

        tick() {
            if (this.stopped) return;
            this.tickCount++;

            // Hết hạn QR → dừng
            if (this.isExpired()) {
                console.log('[TGS-VTB] tick #' + this.tickCount + ' STOP | reason=qr_expired | payment_id=' + this.opts.payment_id);
                this.stop('timeout');
                this.opts.onTimeout();
                return;
            }

            // Safety net: tránh tick vô tận nếu expires_ts bị sai
            if (this.tickCount > this.opts.max_ticks) {
                console.log('[TGS-VTB] tick #' + this.tickCount + ' STOP | reason=safety_max_ticks | payment_id=' + this.opts.payment_id);
                this.stop('safety');
                this.opts.onTimeout();
                return;
            }

            const cfg = window.tgsVtbCheck || {};
            const t0 = Date.now();
            console.log('[TGS-VTB] tick #' + this.tickCount + ' START | payment_id=' + this.opts.payment_id
                + ' bill_code=' + this.opts.bill_code
                + ' expected_amount=' + this.opts.expected_amount);

            $.post(cfg.ajaxUrl || (window.ajaxurl || ''), {
                action:           'tgs_pos_vtb_check_payment',
                nonce:            cfg.nonce || '',
                payment_id:       this.opts.payment_id,
                bill_code:        this.opts.bill_code,
                expected_amount:  this.opts.expected_amount,
            })
            .done((resp) => {
                const dt = Date.now() - t0;
                if (!resp) {
                    console.warn('[TGS-VTB] tick #' + this.tickCount + ' empty response | elapsed=' + dt + 'ms');
                    return;
                }

                if (!resp.success) {
                    // Lỗi mạng / 401 / config thiếu → vẫn polling (server đã log).
                    if (resp.data && resp.data.message) {
                        console.warn('[TGS-VTB] tick #' + this.tickCount + ' FAIL | ' + resp.data.message + ' | elapsed=' + dt + 'ms');
                    } else {
                        console.warn('[TGS-VTB] tick #' + this.tickCount + ' FAIL | unknown | elapsed=' + dt + 'ms');
                    }
                    return;
                }

                const d = resp.data || {};
                console.log('[TGS-VTB] tick #' + this.tickCount + ' RESP | status=' + (d.status || '?')
                    + ' reason=' + (d.reason || '-')
                    + ' count=' + (d.count !== undefined ? d.count : '-')
                    + ' txn_id=' + ((d.txn && d.txn.id) ? d.txn.id.slice(0, 8) + '…' : '-')
                    + ' txn_amount=' + ((d.txn && d.txn.amount) || '-')
                    + ' elapsed=' + dt + 'ms');

                switch (d.status) {
                    case 'success':
                        this.stop('success');
                        this.opts.onSuccess(d.txn || {}, d);
                        break;
                    case 'amount_mismatch':
                        if (this.reportAlertOnce('amount_mismatch', d)) {
                            this.opts.onAmountMismatch(d.txn || {}, d.expected, d);
                        }
                        break;
                    case 'warning':
                        if (this.reportAlertOnce(d.reason || 'warning', d)) {
                            this.opts.onWarning(d.txn || {}, d);
                        }
                        break;
                    case 'stop':
                        // Server báo dừng (payment đã paid/expired) → im lặng.
                        this.stop('server_stop_' + (d.reason || 'unknown'));
                        break;
                    case 'continue':
                    default:
                        // Tiếp tục polling
                        break;
                }
            })
            .fail((xhr) => {
                const dt = Date.now() - t0;
                console.warn('[TGS-VTB] tick #' + this.tickCount + ' HTTP FAIL | status=' + (xhr.status || 0) + ' elapsed=' + dt + 'ms');
                if (this.opts.onError) {
                    this.opts.onError(xhr.status || 0, xhr.statusText || '');
                }
            });
        }
    }

    /**
     * Toast gọn — dùng class tgs-pos-vtb-toast (xem CSS). Fallback về alert()
     * nếu DOM chưa có container.
     */
    function showToast(level, msg) {
        const $box = $('.tgs-pos-vtb-toast');
        if (!$box.length) {
            console.log('[VTB ' + level + ']', msg);
            // alert(msg);  // bật nếu cần test
            return;
        }
        $box.removeClass('vtb-toast-success vtb-toast-warning vtb-toast-error vtb-toast-info')
            .addClass('vtb-toast-' + level + ' vtb-toast-show')
            .html('<span class="vtb-toast-icon"></span><span class="vtb-toast-msg"></span>')
            .find('.vtb-toast-msg').text(msg);

        // Auto-fade success sau 4 giây; warning/error thì giữ cho đến khi click X
        if (level === 'success' || level === 'info') {
            setTimeout(() => $box.removeClass('vtb-toast-show'), 4000);
        }
    }

    // Export cho template dùng
    window.VTBPoller = VTBPoller;
    window.showVtbToast = showToast;

})(jQuery);
