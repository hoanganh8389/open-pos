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

    <!-- Cỡ chữ & phông chữ: lưu THEO MÁY (assets/js/pos-font-scale.js), bấm là áp ngay, không cần Lưu. -->
    <div class="pos-page-card bg-white rounded-xl shadow p-6 space-y-5 mb-6" id="tgs-font-card">
        <h2 class="text-lg font-bold text-gray-800 border-b pb-2">Cỡ chữ &amp; phông chữ</h2>
        <p class="text-sm text-gray-500 -mt-2">Chỉ áp dụng cho <b>máy này</b>. Bấm chọn là đổi ngay để xem thử, không cần bấm Lưu.</p>
        <div>
            <h3 class="text-sm font-semibold text-gray-700 mb-2">Cỡ chữ</h3>
            <div class="flex flex-wrap gap-2" data-font-group="scale"></div>
        </div>
        <div>
            <h3 class="text-sm font-semibold text-gray-700 mb-2">Kiểu chữ</h3>
            <div class="flex flex-wrap gap-2" data-font-group="family"></div>
        </div>
        <div class="flex flex-wrap items-center gap-4">
            <label class="inline-flex items-center gap-2 text-sm text-gray-700 cursor-pointer">
                <input type="checkbox" id="tgs-font-bold" class="w-4 h-4"> Chữ đậm hơn (dễ đọc)
            </label>
            <button type="button" id="tgs-font-reset" class="px-3 py-1.5 text-sm rounded-lg border border-gray-300 bg-white">Về mặc định</button>
        </div>
        <p class="text-sm text-gray-700 bg-gray-50 rounded-lg p-3 mb-0">Xem thử: <b>Sữa chua VNM ít đường 100g</b> — 1.250.000đ · 0367386350</p>
    </div>
    <style>
        .tgs-font-opt { padding: 8px 14px; border-radius: 10px; border: 1px solid #cbd5e1; background: #fff; font-size: 14px; cursor: pointer; }
        .tgs-font-opt.is-on { border-color: #2563eb; background: #eff6ff; color: #1d4ed8; font-weight: 700; box-shadow: 0 0 0 2px #bfdbfe; }
    </style>
    <script>
        (function () {
            var F = window.tgsPosFont;
            var card = document.getElementById('tgs-font-card');
            if (!F || F.isMobile) { card.style.display = 'none'; return; } // điện thoại/máy tính bảng: không dùng
            var NAMES = { '0.9': 'Nhỏ 90%', '1': 'Chuẩn 100%', '1.1': 'To 110%', '1.25': 'Rất to 125%', '1.4': 'Cực to 140%' };
            var gScale = card.querySelector('[data-font-group="scale"]');
            var gFam = card.querySelector('[data-font-group="family"]');
            var bold = document.getElementById('tgs-font-bold');
            function btn(group, text, onClick, style) {
                var b = document.createElement('button');
                b.type = 'button'; b.className = 'tgs-font-opt'; b.textContent = text;
                if (style) { b.style.fontFamily = style; }
                b.addEventListener('click', function () { onClick(); render(); });
                group.appendChild(b); return b;
            }
            var scaleBtns = F.SCALES.map(function (z) { var b = btn(gScale, NAMES[String(z)] || (z * 100 + '%'), function () { F.set({ scale: z }); }); b.dataset.v = z; return b; });
            var famBtns = Object.keys(F.FONTS).map(function (k) { var b = btn(gFam, F.FONTS[k].label, function () { F.set({ family: k }); }, F.FONTS[k].css); b.dataset.v = k; return b; });
            bold.addEventListener('change', function () { F.set({ bold: bold.checked }); });
            document.getElementById('tgs-font-reset').addEventListener('click', function () { F.set({ scale: 1, family: 'default', bold: false }); render(); });
            function render() {
                var s = F.get();
                scaleBtns.forEach(function (b) { b.classList.toggle('is-on', +b.dataset.v === s.scale); });
                famBtns.forEach(function (b) { b.classList.toggle('is-on', b.dataset.v === s.family); });
                bold.checked = s.bold;
            }
            render();
        })();
    </script>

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
