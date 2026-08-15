/**
 * Trang "Cấu hình QR" phía wp-admin.
 *
 * Chỉ lo phần trải nghiệm: xem trước ảnh vừa chọn và chặn bấm Lưu hai lần.
 * Mọi việc kiểm tra thật vẫn nằm ở PHP - JS chỉ để nhân viên đỡ bấm nhầm.
 */
(function ($) {
    'use strict';

    $(function () {
        var $form   = $('#tgsQrForm');
        var $submit = $('#tgsQrSubmit');

        if (!$form.length) {
            return;
        }

        /*
         * Hai ô ảnh hoạt động y hệt nhau nên mô tả một lần rồi lắp chung, khỏi
         * viết hai đoạn gần giống nhau rồi sau sửa sót một bên.
         */
        var BOXES = [
            { input: '#tgsQrImage',   preview: '#tgsQrPreview',   label: 'ảnh mã QR' },
            { input: '#tgsBillImage', preview: '#tgsBillPreview', label: 'ảnh phiếu bán hàng' }
        ];

        BOXES.forEach(function (cfg) {
            var $input   = $(cfg.input);
            var $preview = $(cfg.preview);

            if (!$input.length) {
                return;
            }

            // Xem trước ngay khi chọn ảnh: nhân viên hay chọn nhầm ảnh khác
            // trong thư viện ảnh điện thoại, thấy trước thì sửa được luôn.
            $input.on('change', function () {
                var file = this.files && this.files[0];

                if (!file) {
                    return;
                }

                if (!/^image\//.test(file.type)) {
                    window.alert('File vừa chọn không phải ảnh. Vui lòng chọn ' + cfg.label + '.');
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
                    $preview.html($('<img>', { src: e.target.result, alt: cfg.label }));
                };

                reader.readAsDataURL(file);
            });
        });

        // Ảnh vài MB qua mạng shop có thể mất chục giây; khoá nút để khỏi có 3
        // bản ghi trùng vì nhân viên sốt ruột bấm liên tục.
        $form.on('submit', function () {
            $submit.prop('disabled', true)
                   .html('<span class="dashicons dashicons-update"></span> Đang lưu, vui lòng đợi...');
        });
    });
})(jQuery);
