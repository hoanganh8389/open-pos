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
            return now > (this.opts.qr_expires_at_ts || 0);
        }

        tick() {
            if (this.stopped) return;
            this.tickCount++;

            // Hết hạn QR → dừng
            if (this.isExpired()) {
                this.stop('timeout');
                this.opts.onTimeout();
                return;
            }

            // Safety net: tránh tick vô tận nếu expires_ts bị sai
            if (this.tickCount > this.opts.max_ticks) {
                this.stop('safety');
                this.opts.onTimeout();
                return;
            }

            const cfg = window.tgsVtbCheck || {};
            $.post(cfg.ajaxUrl || (window.ajaxurl || ''), {
                action:           'tgs_pos_vtb_check_payment',
                nonce:            cfg.nonce || '',
                payment_id:       this.opts.payment_id,
                bill_code:        this.opts.bill_code,
                expected_amount:  this.opts.expected_amount,
            })
            .done((resp) => {
                if (!resp) return;

                if (!resp.success) {
                    // Lỗi mạng / 401 / config thiếu → vẫn polling (server đã log).
                    if (resp.data && resp.data.message) {
                        console.warn('[VTBPoller]', resp.data.message);
                    }
                    return;
                }

                const d = resp.data || {};
                switch (d.status) {
                    case 'success':
                        this.stop('success');
                        this.opts.onSuccess(d.txn || {}, d);
                        break;
                    case 'amount_mismatch':
                        this.stop('amount_mismatch');
                        this.opts.onAmountMismatch(d.txn || {}, d.expected, d);
                        break;
                    case 'warning':
                        this.stop('warning');
                        this.opts.onWarning(d.txn || {}, d);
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