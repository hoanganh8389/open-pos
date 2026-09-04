<?php

/**
 * POS Settings Page - Cấu hình hóa đơn: tên cửa hàng, số điện thoại, giờ mở cửa
 */
if (!defined('ABSPATH'))
    exit;
include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-layout-common.php';

tgs_pos_layout_header('Cấu hình hóa đơn', 'settings');
?>

<div class="pos-page-shell flex-1 overflow-y-auto p-6">
    <div class="pos-page-topbar">
        <div class="pos-page-title-wrap">
            <h1 class="pos-page-title">Cấu hình hóa đơn</h1>
        </div>
    </div>

    <!-- Cấu hình hóa đơn: thông tin cửa hàng in lên phiếu bán hàng.
         Tên cửa hàng để trống thì tự lấy tên WordPress (blogname). -->
    <div class="pos-page-card bg-white rounded-xl shadow p-6 space-y-6 mb-6">
        <h2 class="text-lg font-bold text-gray-800 border-b pb-2">Thông tin cửa hàng</h2>
        <p class="text-sm text-gray-500 -mt-2">Tên / số điện thoại / giờ mở cửa hiển thị trên phiếu bán hàng và hóa đơn.</p>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
                <h3 class="text-sm font-semibold text-gray-700 mb-1.5">Tên cửa hàng</h3>
                <input type="text" id="store-name"
                    class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-cyan-500 focus:border-transparent"
                    placeholder="<?php echo esc_attr(get_bloginfo('name')); ?>"
                    value="<?php echo esc_attr(get_option('tgs_shop_name', '')); ?>">
                <p class="text-xs text-gray-400 mt-1 mb-0">Để trống để dùng tên WordPress hiện tại.</p>
            </div>
            <div>
                <h3 class="text-sm font-semibold text-gray-700 mb-1.5">Số điện thoại cửa hàng</h3>
                <input type="text" id="store-phone"
                    class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-cyan-500 focus:border-transparent"
                    placeholder="VD: 1900636605"
                    value="<?php echo esc_attr(get_option('tgs_shop_phone', '1900636605')); ?>">
            </div>
            <div>
                <h3 class="text-sm font-semibold text-gray-700 mb-1.5">Giờ mở cửa</h3>
                <input type="text" id="store-hours"
                    class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-cyan-500 focus:border-transparent"
                    placeholder="VD: 7h - 21h30" value="<?php echo esc_attr(get_option('tgs_shop_hours', '7h - 21h30')); ?>">
            </div>
        </div>

        <input type="hidden" id="store-website"
            value="<?php echo esc_attr(get_option('tgs_shop_website', 'www.thegioisua.com')); ?>">
        <input type="hidden" id="store-logo"
            value="<?php echo esc_attr(get_option('tgs_shop_logo', TMDPOS_PLUGIN_URL . 'assets/images/logo.webp')); ?>">
    </div>

    <div class="flex justify-end gap-3">
        <button id="pos-save" class="pos-accent-bg text-white rounded-lg px-6 py-2 text-sm font-medium">Lưu cấu
            hình</button>
    </div>
</div>
</div>

<script>
    const ajaxUrl = '<?php echo admin_url('admin-ajax.php'); ?>';
    const nonce = '<?php echo wp_create_nonce('tgs_pos_nonce'); ?>';

    const storeNameInput = document.getElementById('store-name');
    const storePhoneInput = document.getElementById('store-phone');
    const storeWebsiteInput = document.getElementById('store-website');
    const storeHoursInput = document.getElementById('store-hours');
    const storeLogoInput = document.getElementById('store-logo');
    const saveBtn = document.getElementById('pos-save');

    saveBtn.onclick = async () => {
        saveBtn.disabled = true;
        saveBtn.textContent = 'Đang lưu...';

        try {
            const formData = new FormData();
            formData.append('action', 'tgs_pos_save_receipt_settings');
            formData.append('tgs_nonce', nonce);
            formData.append('store_name', storeNameInput ? storeNameInput.value.trim() : '');
            formData.append('store_phone', storePhoneInput ? storePhoneInput.value : '');
            formData.append('store_website', storeWebsiteInput ? storeWebsiteInput.value : '');
            formData.append('store_hours', storeHoursInput ? storeHoursInput.value : '');
            formData.append('store_logo', storeLogoInput ? storeLogoInput.value : '');

            const response = await fetch(ajaxUrl, {
                method: 'POST',
                body: formData
            });

            const result = await response.json();

            if (result.success) {
                // Đang mở trong modal của màn POS → báo cho trang cha. Trang cha
                // đóng modal này và mở modal xác nhận CHUNG của POS (giữa màn
                // hình), có dòng "Trang sẽ được tải lại ngay để áp dụng thông
                // tin mới", rồi tải lại POS — không dùng alert của trình duyệt.
                if (window.parent && window.parent !== window) {
                    try {
                        window.parent.postMessage({ type: 'tgs_pos_settings_saved' }, window.location.origin);
                    } catch (e) {
                        console.warn('Cannot notify POS after saving settings', e);
                        alert('Đã lưu cấu hình thành công!');
                    }
                } else {
                    // Mở thẳng URL (không có màn POS cha) thì không tải lại gì.
                    alert('Đã lưu cấu hình thành công!');
                }
            } else {
                alert('Lỗi khi lưu: ' + (result.data?.message || 'Unknown error'));
            }
        } catch (error) {
            console.error('Save error:', error);
            alert('Lỗi kết nối khi lưu cấu hình');
        } finally {
            saveBtn.disabled = false;
            saveBtn.textContent = 'Lưu cấu hình';
        }
    };
</script>
<?php tgs_pos_layout_footer(); ?>
