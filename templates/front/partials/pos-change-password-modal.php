<?php

/**
 * MODAL ĐỔI MẬT KHẨU — bản dùng trong POS.
 *
 * Giao diện dựng lại theo phong cách POS, nhưng NGHIỆP VỤ thì gọi lại đúng
 * endpoint của trang chủ: `tgs_landing_change_password` trong
 * tgs_shop_management/functions/class-tgs-landing-page.php.
 *
 * Vì sao không chép luôn phần xử lý sang đây: quy tắc mật khẩu, việc so mật
 * khẩu cũ và việc đăng xuất sau khi đổi phải có MỘT nguồn duy nhất. Chép ra
 * bản thứ hai thì đến lúc siết quy tắc, POS sẽ vẫn cho đặt mật khẩu yếu mà
 * không ai để ý.
 *
 * Bản gốc dùng Bootstrap (`modal fade`, `data-bs-dismiss`) — POS không có
 * Bootstrap, nên chỉ markup là làm lại.
 *
 * Tự chứa: không cần trang chủ quản khai sẵn helper nào, không dùng Alpine.
 * Mở bằng `TGSChangePassword.open()`.
 *
 * @package tgs_pos
 */

defined('ABSPATH') || exit;

if (!is_user_logged_in()) {
    return;
}

// Trang có thể include cả layout-common lẫn partial này; nạp hai lần thì có hai
// modal cùng id, và document.getElementById luôn trả về cái đầu — cái đang
// hiện lại là cái thứ hai.
if (defined('TGS_POS_CHANGE_PASSWORD_MODAL_RENDERED')) {
    return;
}
define('TGS_POS_CHANGE_PASSWORD_MODAL_RENDERED', true);
?>

<div id="tgs-pos-password-modal" class="tgs-pos-password-modal" style="display:none;">
    <div class="tgs-pos-password-modal__backdrop" data-password-close="1"></div>

    <div class="tgs-pos-password-modal__dialog" role="dialog" aria-modal="true"
        aria-labelledby="tgs-pos-password-title">
        <div class="tgs-pos-password-modal__head">
            <div>
                <h3 id="tgs-pos-password-title" class="tgs-pos-password-modal__title">Đổi mật khẩu</h3>
                <p class="tgs-pos-password-modal__sub">
                    Đổi xong sẽ đăng xuất, cần đăng nhập lại bằng mật khẩu mới.
                </p>
            </div>
            <button type="button" class="tgs-pos-password-modal__x" data-password-close="1"
                aria-label="Đóng">✕</button>
        </div>

        <form id="tgs-pos-password-form" autocomplete="off">
            <div class="tgs-pos-password-modal__body">
                <label class="tgs-pos-password-field">
                    <span>Mật khẩu cũ</span>
                    <input type="password" id="tgs-pos-password-current" autocomplete="current-password" required>
                </label>
                <label class="tgs-pos-password-field">
                    <span>Mật khẩu mới</span>
                    <input type="password" id="tgs-pos-password-new" autocomplete="new-password" required>
                </label>
                <label class="tgs-pos-password-field">
                    <span>Xác nhận mật khẩu mới</span>
                    <input type="password" id="tgs-pos-password-confirm" autocomplete="new-password" required>
                </label>

                <p class="tgs-pos-password-hint">
                    Tối thiểu 8 ký tự, có chữ, số và ít nhất 1 ký tự đặc biệt.
                </p>

                <div id="tgs-pos-password-message" class="tgs-pos-password-msg" style="display:none;"
                    role="status"></div>
            </div>

            <div class="tgs-pos-password-modal__foot">
                <button type="button" class="tgs-pos-password-btn" data-password-close="1">Huỷ</button>
                <button type="submit" class="tgs-pos-password-btn tgs-pos-password-btn--primary"
                    id="tgs-pos-password-submit">Đổi mật khẩu</button>
            </div>
        </form>
    </div>
</div>

<style>
    .tgs-pos-password-modal {
        position: fixed;
        inset: 0;
        z-index: 1200;
        align-items: center;
        justify-content: center;
        padding: 16px;
    }

    .tgs-pos-password-modal__backdrop {
        position: absolute;
        inset: 0;
        background: rgba(2, 6, 23, 0.45);
    }

    .tgs-pos-password-modal__dialog {
        position: relative;
        width: min(440px, 100%);
        background: #fff;
        border-radius: 14px;
        box-shadow: 0 24px 60px rgba(15, 23, 42, 0.3);
        overflow: hidden;
    }

    .tgs-pos-password-modal__head {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 12px;
        padding: 14px 16px;
        border-bottom: 1px solid #e5e7eb;
    }

    .tgs-pos-password-modal__title {
        margin: 0;
        font-size: 16px;
        font-weight: 700;
        color: #0f172a;
    }

    .tgs-pos-password-modal__sub {
        margin: 3px 0 0;
        font-size: 11.5px;
        color: #64748b;
    }

    .tgs-pos-password-modal__x {
        flex: 0 0 auto;
        width: 30px;
        height: 30px;
        border: 0;
        border-radius: 999px;
        background: transparent;
        color: #64748b;
        font-size: 15px;
        line-height: 1;
        cursor: pointer;
    }

    .tgs-pos-password-modal__x:hover {
        background: #f1f5f9;
    }

    .tgs-pos-password-modal__body {
        display: grid;
        gap: 10px;
        padding: 16px;
    }

    .tgs-pos-password-field {
        display: grid;
        gap: 4px;
    }

    .tgs-pos-password-field span {
        font-size: 12px;
        font-weight: 600;
        color: #334155;
    }

    .tgs-pos-password-field input {
        height: 38px;
        padding: 0 10px;
        border: 1px solid #cbd5e1;
        border-radius: 8px;
        font-size: 13.5px;
        color: #0f172a;
    }

    .tgs-pos-password-field input:focus {
        outline: none;
        border-color: var(--pos-accent, #0891b2);
        box-shadow: 0 0 0 2px color-mix(in srgb, var(--pos-accent, #0891b2) 22%, transparent);
    }

    .tgs-pos-password-hint {
        margin: 0;
        font-size: 11.5px;
        color: #64748b;
    }

    .tgs-pos-password-msg {
        padding: 8px 10px;
        border-radius: 8px;
        font-size: 12.5px;
        font-weight: 600;
    }

    .tgs-pos-password-msg.is-error {
        background: #fef2f2;
        border: 1px solid #fecaca;
        color: #b91c1c;
    }

    .tgs-pos-password-msg.is-ok {
        background: #f0fdf4;
        border: 1px solid #bbf7d0;
        color: #15803d;
    }

    .tgs-pos-password-modal__foot {
        display: flex;
        gap: 10px;
        padding: 0 16px 16px;
    }

    .tgs-pos-password-btn {
        flex: 1;
        height: 40px;
        border: 1px solid #cbd5e1;
        border-radius: 10px;
        background: #fff;
        font-size: 13.5px;
        font-weight: 600;
        color: #334155;
        cursor: pointer;
    }

    .tgs-pos-password-btn:hover {
        background: #f8fafc;
    }

    .tgs-pos-password-btn--primary {
        border-color: var(--pos-accent, #0891b2);
        background: var(--pos-accent, #0891b2);
        color: #fff;
    }

    .tgs-pos-password-btn--primary:disabled {
        opacity: 0.6;
        cursor: not-allowed;
    }
</style>

<script>
    window.TGSChangePassword = (function () {
        'use strict';

        var AJAX_URL = <?php echo wp_json_encode(admin_url('admin-ajax.php')); ?>;
        var NONCE = <?php echo wp_json_encode(wp_create_nonce('tgs_landing_change_password')); ?>;
        var FALLBACK = <?php echo wp_json_encode(home_url('/')); ?>;

        var modal = document.getElementById('tgs-pos-password-modal');
        var form = document.getElementById('tgs-pos-password-form');
        var submitBtn = document.getElementById('tgs-pos-password-submit');
        var msgBox = document.getElementById('tgs-pos-password-message');
        var fields = ['current', 'new', 'confirm'].map(function (k) {
            return document.getElementById('tgs-pos-password-' + k);
        });

        if (!modal || !form) {
            return { open: function () {}, close: function () {} };
        }

        function say(text, kind) {
            if (!text) {
                msgBox.style.display = 'none';
                msgBox.textContent = '';
                return;
            }
            msgBox.textContent = text;
            msgBox.className = 'tgs-pos-password-msg ' + (kind === 'ok' ? 'is-ok' : 'is-error');
            msgBox.style.display = 'block';
        }

        function open() {
            fields.forEach(function (input) { if (input) input.value = ''; });
            say('');
            submitBtn.disabled = false;
            submitBtn.textContent = 'Đổi mật khẩu';
            modal.style.display = 'flex';
            if (fields[0]) fields[0].focus();
        }

        function close() {
            modal.style.display = 'none';
            // Không giữ lại mật khẩu đã gõ trong DOM sau khi đóng
            fields.forEach(function (input) { if (input) input.value = ''; });
            say('');
        }

        modal.addEventListener('click', function (event) {
            if (event.target.closest('[data-password-close]')) close();
        });

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && modal.style.display !== 'none') close();
        });

        form.addEventListener('submit', function (event) {
            event.preventDefault();
            say('');

            var data = new FormData();
            data.append('action', 'tgs_landing_change_password');
            data.append('nonce', NONCE);
            data.append('current_password', fields[0].value);
            data.append('new_password', fields[1].value);
            data.append('confirm_password', fields[2].value);

            submitBtn.disabled = true;
            submitBtn.textContent = 'Đang đổi…';

            fetch(AJAX_URL, { method: 'POST', body: data, credentials: 'same-origin' })
                .then(function (res) { return res.text(); })
                .then(function (raw) {
                    var payload = null;
                    try { payload = raw ? JSON.parse(raw) : null; } catch (err) { payload = null; }

                    /*
                     * admin-ajax trả "0"/"-1" khi action chưa được đăng ký — tức
                     * là plugin tgs_shop_management đang tắt. Báo đúng nguyên
                     * nhân, đừng để nhân viên tưởng mình gõ sai mật khẩu.
                     */
                    if (payload === null) {
                        throw new Error('Chưa gọi được chức năng đổi mật khẩu. Kiểm tra plugin TGS Shop Management.');
                    }

                    if (payload.success) {
                        say((payload.data && payload.data.message) || 'Đổi mật khẩu thành công.', 'ok');
                        // Server đã đăng xuất phiên rồi, ở lại đây là ngồi trên
                        // một màn hình không còn quyền gì.
                        setTimeout(function () {
                            var to = (payload.data && payload.data.redirect) || FALLBACK;
                            (window.top || window).location.href = to;
                        }, 1200);
                        return;
                    }

                    throw new Error((payload.data && payload.data.message) || 'Không đổi được mật khẩu.');
                })
                .catch(function (err) {
                    say(err.message || 'Lỗi kết nối. Vui lòng thử lại.', 'error');
                    submitBtn.disabled = false;
                    submitBtn.textContent = 'Đổi mật khẩu';
                });
        });

        return { open: open, close: close };
    }());
</script>
