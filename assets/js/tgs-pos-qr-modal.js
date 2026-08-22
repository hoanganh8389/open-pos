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
     * LỜI NHẮC, KHÔNG PHẢI CHỐT CHẶN.
     *
     * Bản trước khoá cứng cho tới khi gửi đủ ảnh. Đứng ở quầy mà chưa kịp chụp
     * ảnh QR thì cả cửa hàng dừng bán — cái giá đó lớn hơn việc thu ảnh chậm
     * vài hôm. Nay đóng được bằng nút ×, nút "Để sau", bấm nền hoặc Esc.
     *
     * VẪN HỎI LẠI MỖI LẦN MỞ TRANG, kể cả vừa bấm "Để sau" xong. Đóng là để làm
     * tiếp việc đang dở, không phải để tắt hẳn lời nhắc — xem
     * docs/thu-thap-qr-shop.md. Đừng thêm sessionStorage để nhớ "đã đóng".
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

        // Đã gửi đủ rồi thì thôi.
        if (tgsPosQrModal.configured || !tgsPosQrModal.autoOpen) {
            return;
        }

        // Chờ một nhịp cho màn bán hàng dựng xong rồi mới nhắc
        setTimeout(openModal, 700);
    });

    /* ------------------------------------------------------------------
     * Chọn ảnh + xem trước
     * ------------------------------------------------------------------ */

    var $msg = $('#tgsQrmMsg');

    function showMsg(type, text) {
        $msg.removeClass('is-error is-success').addClass('is-' + type).text(text).prop('hidden', false);
    }

    /*
     * Hai ô ảnh hoạt động y hệt nhau nên mô tả một lần rồi lắp chung, khỏi viết
     * hai đoạn gần giống nhau rồi sau sửa sót một bên.
     *   box     - khung ngoài, dùng để đổi màu viền + chữ "Đã có"
     *   input   - ô chọn file
     *   preview - chỗ hiện ảnh
     *   label   - nhãn để báo đang thiếu ảnh nào
     */
    var BOXES = [
        { box: '#tgsQrmBoxQr',   input: '#tgsQrmImage',     preview: '#tgsQrmPreview',     label: 'ảnh mã QR' },
        { box: '#tgsQrmBoxBill', input: '#tgsQrmBillImage', preview: '#tgsQrmPreviewBill', label: 'ảnh phiếu bán hàng' }
    ];

    BOXES.forEach(function (cfg) {
        var $box     = $(cfg.box);
        var $input   = $(cfg.input);
        var $preview = $(cfg.preview);

        // Đã có ảnh từ lần gửi trước thì coi như ô này xong rồi
        cfg.done = $box.hasClass('is-done');

        $input.on('change', function () {
            var file = this.files && this.files[0];

            if (!file) {
                return;
            }

            if (!/^image\//.test(file.type)) {
                showMsg('error', 'File vừa chọn không phải ảnh. Vui lòng chọn ' + cfg.label + '.');
                $input.val('');
                return;
            }

            if (file.size > 8 * 1024 * 1024) {
                showMsg('error', 'Ảnh lớn hơn 8MB, vui lòng chụp lại hoặc giảm dung lượng ảnh.');
                $input.val('');
                return;
            }

            $msg.prop('hidden', true);

            var reader = new FileReader();
            reader.onload = function (ev) {
                $preview.html($('<img>', { src: ev.target.result, alt: cfg.label }));
            };
            reader.readAsDataURL(file);

            cfg.done = true;
            $box.addClass('is-done');
            $box.find('[data-role="state"]').text('Đã chọn');
            $box.find('[data-role="filename"]').text(file.name).prop('hidden', false);
        });
    });

    /* ------------------------------------------------------------------
     * Gửi form
     * ------------------------------------------------------------------ */

    $('#tgsQrmForm').on('submit', function (e) {
        e.preventDefault();

        var $submit = $('#tgsQrmSubmit');
        var form    = this;

        /*
         * Kiểm tại chỗ cho nhân viên biết liền, khỏi đợi một vòng lên máy chủ.
         * Máy chủ vẫn kiểm lại lần nữa - đây chỉ để nhanh, không phải chốt chặn.
         */
        var missing = [];

        BOXES.forEach(function (cfg) {
            if (!cfg.done) {
                missing.push(cfg.label);
            }
        });

        if (!$.trim($('#tgsQrmSubName').val())) { missing.push('họ tên người điền'); }
        if (!$.trim($('#tgsQrmPhone').val()))   { missing.push('số điện thoại'); }
        if (!$.trim($('#tgsQrmRole').val()))    { missing.push('chức vụ tại cửa hàng'); }

        if (missing.length) {
            showMsg('error', 'Còn thiếu: ' + missing.join(', ') + '.');
            return;
        }

        // Bước cam kết - nháy đỏ ô tick cho thấy còn thiếu bước này
        var $confirm = $('#tgsQrmConfirm');

        if (!$confirm.is(':checked')) {
            var $wrap = $('.tgs-qrm__confirm').addClass('is-invalid');
            setTimeout(function () { $wrap.removeClass('is-invalid'); }, 1200);
            showMsg('error', 'Vui lòng tích vào ô cam kết các thông tin trên là đúng.');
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

            tgsPosQrModal.configured = true;
            originalLabel = 'Gửi lại';

            /*
             * Gửi xong thì đóng luôn. Không tải lại trang nữa — bản trước phải
             * tải lại vì màn hình lúc đó dựng ra ở trạng thái khoá, không có nút
             * đóng nào; giờ nút đóng lúc nào cũng có.
             *
             * Tải lại giữa lúc bán là xoá sạch giỏ hàng đang gõ dở.
             */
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
