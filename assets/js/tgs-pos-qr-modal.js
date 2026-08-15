/**
 * Modal khai báo QR trên giao diện POS.
 *
 * Ba việc:
 *   1. Bắt cú bấm vào mục menu "Cấu hình QR" để mở modal.
 *   2. Tự mở MỖI LẦN vào trang bán hàng khi shop chưa gửi ảnh QR.
 *   3. Gửi form bằng AJAX, có ảnh nên dùng FormData.
 */
(function ($) {
    'use strict';

    if (typeof tgsPosQrModal === 'undefined') {
        return;
    }

    /*
     * KHÔNG nhớ việc "đã đóng".
     *
     * Chưa gửi ảnh QR thì mỗi lần mở trang bán hàng là hỏi lại, kể cả vừa bấm
     * "Để sau" xong. Mục đích là mọi nhân viên trong ca đều phải biết có việc
     * này, nên lời nhắc phải lì. Bấm đóng chỉ để làm tiếp việc đang dở, không
     * phải để tắt hẳn lời nhắc.
     *
     * Gửi ảnh xong thì tự khắc hết hỏi - is_configured() bên PHP lo việc đó.
     */

    var $modal = $('#tgsQrModal');

    if (!$modal.length) {
        return;
    }

    /* ------------------------------------------------------------------
     * Đóng / mở
     * ------------------------------------------------------------------ */

    function openModal() {
        $modal.prop('hidden', false).attr('aria-hidden', 'false');
        $('body').css('overflow', 'hidden');
    }

    function closeModal() {
        $modal.prop('hidden', true).attr('aria-hidden', 'true');
        $('body').css('overflow', '');
    }

    $modal.on('click', '[data-qrm-close]', closeModal);

    $(document).on('keyup', function (e) {
        if (e.key === 'Escape' && !$modal.prop('hidden')) {
            closeModal();
        }
    });

    /* ------------------------------------------------------------------
     * Mục menu "Cấu hình QR"
     * ------------------------------------------------------------------ */

    /*
     * Menu POS được dựng hai kiểu: thanh trên cùng là <button data-modal-url>
     * (bình thường sẽ mở trang con trong khung iframe), còn menu bên trái là
     * <a href>. Bắt cả hai ở tầng document, giai đoạn capture, để chặn trước khi
     * bộ xử lý mở iframe của POS kịp chạy.
     */
    document.addEventListener('click', function (e) {
        var el = e.target.closest('[data-modal-url], a[href]');

        if (!el) {
            return;
        }

        var url = el.getAttribute('data-modal-url') || el.getAttribute('href');

        if (url !== tgsPosQrModal.sentinel) {
            return;
        }

        e.preventDefault();
        e.stopPropagation();
        openModal();
    }, true);

    /* ------------------------------------------------------------------
     * Tự mở khi chưa khai báo
     * ------------------------------------------------------------------ */

    $(function () {
        // Thêm ?tgs_qr=1 vào địa chỉ để ép modal hiện ra kể cả khi đã gửi ảnh rồi
        if (/[?&]tgs_qr=1\b/.test(window.location.search)) {
            setTimeout(openModal, 300);
            return;
        }

        // Đã gửi ảnh rồi thì thôi. Chưa gửi thì lần nào mở trang cũng hỏi lại.
        if (tgsPosQrModal.configured || !tgsPosQrModal.autoOpen) {
            return;
        }

        // Chờ một nhịp cho giao diện POS dựng xong, tránh modal nhảy ra giữa lúc
        // màn hình còn đang lắp ráp
        setTimeout(openModal, 700);
    });

    /* ------------------------------------------------------------------
     * Chọn ảnh + xem trước
     * ------------------------------------------------------------------ */

    var $file     = $('#tgsQrmImage');
    var $preview  = $('#tgsQrmPreview');
    var $msg      = $('#tgsQrmMsg');
    var $fileName = $('#tgsQrmFileName');

    function showMsg(type, text) {
        $msg.removeClass('is-error is-success').addClass('is-' + type).text(text).prop('hidden', false);
    }

    $file.on('change', function () {
        var file = this.files && this.files[0];

        if (!file) {
            return;
        }

        if (!/^image\//.test(file.type)) {
            showMsg('error', 'File vừa chọn không phải ảnh. Vui lòng chọn ảnh chụp mã QR.');
            $file.val('');
            return;
        }

        if (file.size > 8 * 1024 * 1024) {
            showMsg('error', 'Ảnh lớn hơn 8MB, vui lòng chụp lại hoặc giảm dung lượng ảnh.');
            $file.val('');
            return;
        }

        $msg.prop('hidden', true);
        $fileName.text('Đã chọn: ' + file.name).prop('hidden', false);

        var reader = new FileReader();
        reader.onload = function (ev) {
            $preview.html($('<img>', { src: ev.target.result, alt: 'Mã QR vừa chọn' }));
        };
        reader.readAsDataURL(file);
    });

    /* ------------------------------------------------------------------
     * Gửi form
     * ------------------------------------------------------------------ */

    $('#tgsQrmForm').on('submit', function (e) {
        e.preventDefault();

        var $submit = $('#tgsQrmSubmit');
        var form    = this;

        /*
         * Ảnh QR là thứ bắt buộc duy nhất. Chặn ngay ở đây cho nhân viên biết
         * liền, khỏi phải đợi một vòng lên máy chủ mới báo lỗi. Máy chủ vẫn kiểm
         * lại lần nữa - đây chỉ là để nhanh, không phải chốt chặn.
         *
         * Đã gửi ảnh từ trước rồi thì lần này sửa mấy ô chữ mà không chọn ảnh
         * mới vẫn cho lưu.
         */
        if (!tgsPosQrModal.configured && !(($file[0].files || []).length)) {
            showMsg('error', 'Bắt buộc phải tải lên ảnh mã QR. Bấm "Chọn ảnh mã QR" để chọn ảnh.');
            $file.trigger('focus');
            return;
        }

        // Có ảnh nên phải gửi bằng FormData, không serialize được
        var data = new FormData(form);
        data.append('action', 'tgs_pos_qr_front_save');
        data.append('nonce', tgsPosQrModal.nonce);

        var originalLabel = $submit.text();
        $submit.prop('disabled', true).text('Đang gửi...');
        $msg.prop('hidden', true);

        $.ajax({
            url: tgsPosQrModal.ajaxUrl,
            type: 'POST',
            data: data,
            processData: false,
            contentType: false
        }).done(function (res) {
            if (!res || !res.success) {
                showMsg('error', (res && res.data && res.data.message) || 'Không lưu được, vui lòng thử lại.');
                return;
            }

            showMsg('success', res.data.message);

            // Đổi modal sang trạng thái "đã gửi": lời nhắc biến mất, khối xác
            // nhận hiện ra, để nhân viên biết chắc là xong.
            $('#tgsQrmAlert').prop('hidden', true);
            $('#tgsQrmDone').prop('hidden', false);
            $('#tgsQrmDoneMeta').html(
                'Người gửi: <strong>' + escapeHtml(res.data.submitted_by) + '</strong> &middot; ' +
                escapeHtml(res.data.submitted_at)
            );

            if (res.data.qr_image_url) {
                $preview.html($('<img>', { src: res.data.qr_image_url, alt: 'Mã QR cửa hàng' }));
            }

            tgsPosQrModal.configured = true;
            originalLabel = 'Gửi lại';

            setTimeout(closeModal, 1600);
        }).fail(function () {
            showMsg('error', 'Mất kết nối. Kiểm tra mạng rồi bấm gửi lại.');
        }).always(function () {
            $submit.prop('disabled', false).text(originalLabel);
        });
    });

    /** Tên người gửi do người dùng đặt, không nhét thẳng vào HTML */
    function escapeHtml(str) {
        return $('<div>').text(str === undefined || str === null ? '' : str).html();
    }

})(jQuery);
