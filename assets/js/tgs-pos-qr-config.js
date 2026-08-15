/**
 * Trang "Cấu hình QR" phía shop.
 *
 * Chỉ lo phần trải nghiệm: xem trước ảnh vừa chọn và chặn bấm Lưu hai lần.
 * Mọi việc kiểm tra thật vẫn nằm ở PHP - JS chỉ để nhân viên đỡ bấm nhầm.
 */
(function ($) {
    'use strict';

    $(function () {
        var $input   = $('#tgsQrImage');
        var $preview = $('#tgsQrPreview');
        var $form    = $('#tgsQrForm');
        var $submit  = $('#tgsQrSubmit');

        if (!$input.length) {
            return;
        }

        // Xem trước ngay khi chọn ảnh: nhân viên hay chọn nhầm ảnh khác trong
        // thư viện ảnh điện thoại, thấy trước thì sửa được luôn.
        $input.on('change', function () {
            var file = this.files && this.files[0];

            if (!file) {
                return;
            }

            if (!/^image\//.test(file.type)) {
                window.alert('File vừa chọn không phải ảnh. Vui lòng chọn ảnh chụp mã QR.');
                $input.val('');
                return;
            }

            if (file.size > 8 * 1024 * 1024) {
                window.alert('Ảnh lớn hơn 8MB, vui lòng chụp lại hoặc giảm dung lượng ảnh.');
                $input.val('');
                return;
            }

            var reader = new FileReader();

            reader.onload = function (e) {
                $preview.html($('<img>', {
                    src: e.target.result,
                    alt: 'Mã QR vừa chọn'
                }));
            };

            reader.readAsDataURL(file);

            $('.tgs-qr-file-label').contents().last().replaceWith(' Đã chọn: ' + file.name);
        });

        // Ảnh vài MB qua mạng shop có thể mất chục giây; khoá nút để khỏi có 3
        // bản ghi trùng vì nhân viên sốt ruột bấm liên tục.
        $form.on('submit', function () {
            $submit.prop('disabled', true)
                   .html('<span class="dashicons dashicons-update"></span> Đang lưu, vui lòng đợi...');
        });
    });
})(jQuery);
