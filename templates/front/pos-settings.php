<?php
/**
 * POS Settings Page - đổi màu, bật/tắt âm thanh, bật/tắt quét camera
 */
if (!defined('ABSPATH'))
    exit;
include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-sidebar.php';
include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-layout-common.php';

tgs_pos_layout_header('POS Settings', 'settings');
?>

<div class="flex-1 overflow-y-auto p-6">
    <div class="flex items-center justify-between mb-4">
        <div class="flex items-center gap-3">
            <!-- Mobile Menu Toggle Button -->
            <button id="mobile-menu-toggle"
                class="w-10 h-10 bg-cyan-600 text-white rounded-lg flex items-center justify-center lg:hidden"
                style="background-color: var(--pos-accent);" onclick="toggleMobileMenu()">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24"
                    stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                </svg>
            </button>
            <h1 class="text-xl font-bold pos-accent mb-0">Cấu hình POS</h1>
        </div>
        <a href="<?php echo esc_url(home_url('pos')); ?>" class="text-sm text-gray-500 hover:text-gray-700">← Quay về
            POS</a>
    </div>

    <div class="bg-white rounded-xl shadow p-6 space-y-6 mb-6">
        <h2 class="text-lg font-bold text-gray-800 border-b pb-2">Giao diện</h2>
        <div>
            <h3 class="font-semibold text-gray-800 mb-2">Màu chủ đạo</h3>
            <input type="color" id="pos-color" class="w-20 h-10 p-0 border rounded">
        </div>
        <div class="flex items-center justify-between">
            <div>
                <h3 class="font-semibold text-gray-800">Quét camera</h3>
                <p class="text-sm text-gray-500">Cho phép mở camera quét barcode</p>
            </div>
            <label class="inline-flex items-center cursor-pointer">
                <input type="checkbox" id="pos-camera" class="sr-only">
                <span class="w-11 h-6 bg-gray-200 rounded-full relative">
                    <span class="dot absolute left-1 top-1 w-4 h-4 bg-white rounded-full transition"></span>
                </span>
            </label>
        </div>
    </div>

    <!-- Receipt Settings Section -->
    <div class="bg-white rounded-xl shadow p-6 space-y-6 mb-6">
        <h2 class="text-lg font-bold text-gray-800 border-b pb-2">Cấu hình hóa đơn</h2>

        <div>
            <h3 class="font-semibold text-gray-800 mb-2">Số điện thoại cửa hàng</h3>
            <input type="text" id="store-phone"
                class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-cyan-500 focus:border-transparent"
                placeholder="VD: 1900636605"
                value="<?php echo esc_attr(get_option('tgs_shop_phone', '1900636605')); ?>">
        </div>

        <div>
            <h3 class="font-semibold text-gray-800 mb-2">Website cửa hàng</h3>
            <input type="text" id="store-website"
                class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-cyan-500 focus:border-transparent"
                placeholder="VD: www.thegioisua.com"
                value="<?php echo esc_attr(get_option('tgs_shop_website', 'www.thegioisua.com')); ?>">
        </div>

        <div>
            <h3 class="font-semibold text-gray-800 mb-2">Giờ mở cửa</h3>
            <input type="text" id="store-hours"
                class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-cyan-500 focus:border-transparent"
                placeholder="VD: 8h - 22h" value="<?php echo esc_attr(get_option('tgs_shop_hours', '8h - 22h')); ?>">
        </div>

        <div>
            <h3 class="font-semibold text-gray-800 mb-2">URL Logo</h3>
            <p class="text-sm text-gray-500 mb-2">Để trống để sử dụng logo mặc định</p>
            <input type="text" id="store-logo"
                class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-cyan-500 focus:border-transparent"
                placeholder="https://example.com/logo.png"
                value="<?php echo esc_attr(get_option('tgs_shop_logo', 'https://quantri.thegioisua.com/wp-content/uploads/2026/01/logo.png')); ?>">
        </div>
    </div>

    <!-- Bank Settings Section -->
    <div class="bg-white rounded-xl shadow p-6 space-y-6 mb-6">
        <h2 class="text-lg font-bold text-gray-800 border-b pb-2">Cấu hình thanh toán QR (VietQR)</h2>
        <p class="text-sm text-gray-500">Nhập thông tin tài khoản ngân hàng để tạo mã QR thanh toán</p>

        <div>
            <h3 class="font-semibold text-gray-800 mb-2">Mã ngân hàng (Bank ID)</h3>
            <p class="text-xs text-gray-500 mb-2">VD: vcb, tcb, mb, acb, bidv, vietinbank, agribank...</p>
            <input type="text" id="bank-id"
                class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-cyan-500 focus:border-transparent"
                placeholder="VD: vcb" value="<?php echo esc_attr(get_option('tgs_bank_id', '')); ?>">
        </div>

        <div>
            <h3 class="font-semibold text-gray-800 mb-2">Số tài khoản</h3>
            <input type="text" id="bank-account-no"
                class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-cyan-500 focus:border-transparent"
                placeholder="VD: 1234567890" value="<?php echo esc_attr(get_option('tgs_bank_account_no', '')); ?>">
        </div>

        <div>
            <h3 class="font-semibold text-gray-800 mb-2">Tên chủ tài khoản</h3>
            <input type="text" id="bank-account-name"
                class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-cyan-500 focus:border-transparent"
                placeholder="VD: NGUYEN VAN A" value="<?php echo esc_attr(get_option('tgs_bank_account_name', '')); ?>">
        </div>
    </div>

    <div class="flex justify-end gap-3">
        <button id="pos-save" class="pos-accent-bg text-white rounded-lg px-6 py-2 text-sm font-medium">Lưu cấu
            hình</button>
    </div>
</div>
</div>

<style>
    /* Toggle switch styles */
    .toggle-track {
        transition: background-color 0.2s ease;
    }

    .toggle-track.active {
        background-color: #0891b2 !important;
    }

    .toggle-track .dot {
        transition: transform 0.2s ease;
    }

    .toggle-track.active .dot {
        transform: translateX(20px);
    }

    /* Mobile Menu Overlay */
    .mobile-menu-overlay {
        display: none;
        position: fixed;
        inset: 0;
        background: rgba(0, 0, 0, 0.5);
        z-index: 40;
    }

    .mobile-menu-overlay.active {
        display: block;
    }

    /* Mobile sidebar styles */
    @media (max-width: 1024px) {
        .sidebar-panel {
            position: fixed !important;
            left: 0;
            top: 0;
            height: 100vh;
            transform: translateX(-100%);
            transition: transform 0.3s ease;
            z-index: 50;
        }

        .sidebar-panel.open {
            transform: translateX(0);
        }

        #mobile-menu-toggle {
            display: flex !important;
        }
    }

    @media (min-width: 1025px) {
        #mobile-menu-toggle {
            display: none !important;
        }
    }
</style>

<!-- Mobile Menu Overlay -->
<div class="mobile-menu-overlay" id="mobile-menu-overlay" onclick="closeMobileMenu()"></div>

<script>
    const ajaxUrl = '<?php echo admin_url('admin-ajax.php'); ?>';
    const nonce = '<?php echo wp_create_nonce('tgs_pos_nonce'); ?>';

    const colorInput = document.getElementById('pos-color');
    const cameraInput = document.getElementById('pos-camera');
    const saveBtn = document.getElementById('pos-save');

    // Receipt settings inputs
    const storePhoneInput = document.getElementById('store-phone');
    const storeWebsiteInput = document.getElementById('store-website');
    const storeHoursInput = document.getElementById('store-hours');
    const storeLogoInput = document.getElementById('store-logo');

    // Bank settings inputs
    const bankIdInput = document.getElementById('bank-id');
    const bankAccountNoInput = document.getElementById('bank-account-no');
    const bankAccountNameInput = document.getElementById('bank-account-name');

    // Get toggle track elements
    const cameraTrack = cameraInput.nextElementSibling;

    // Add toggle-track class for styling
    cameraTrack.classList.add('toggle-track');

    function updateToggleVisual(checkbox, track) {
        if (checkbox.checked) {
            track.classList.add('active');
        } else {
            track.classList.remove('active');
        }
    }

    function loadSettings() {
        const color = localStorage.getItem('tgs_pos_theme_color') || '#0891b2';
        const camera = localStorage.getItem('tgs_pos_camera_enabled');
        colorInput.value = color;
        // Default to true if not set
        cameraInput.checked = camera === null ? true : camera === 'true';
        applyColor(color);
        // Apply visual state
        updateToggleVisual(cameraInput, cameraTrack);
    }

    function applyColor(c) {
        document.documentElement.style.setProperty('--pos-accent', c);
    }

    // Listen for checkbox changes to update visual
    cameraInput.addEventListener('change', () => updateToggleVisual(cameraInput, cameraTrack));

    saveBtn.onclick = async () => {
        // Save local settings to localStorage
        localStorage.setItem('tgs_pos_theme_color', colorInput.value);
        localStorage.setItem('tgs_pos_camera_enabled', cameraInput.checked ? 'true' : 'false');
        applyColor(colorInput.value);

        // Save receipt settings to database via AJAX
        saveBtn.disabled = true;
        saveBtn.textContent = 'Đang lưu...';

        try {
            const formData = new FormData();
            formData.append('action', 'tgs_pos_save_receipt_settings');
            formData.append('tgs_nonce', nonce);
            formData.append('store_phone', storePhoneInput.value);
            formData.append('store_website', storeWebsiteInput.value);
            formData.append('store_hours', storeHoursInput.value);
            formData.append('store_logo', storeLogoInput.value);
            formData.append('bank_id', bankIdInput.value);
            formData.append('bank_account_no', bankAccountNoInput.value);
            formData.append('bank_account_name', bankAccountNameInput.value);

            const response = await fetch(ajaxUrl, {
                method: 'POST',
                body: formData
            });

            const result = await response.json();

            if (result.success) {
                alert('Đã lưu cấu hình thành công!');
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

    loadSettings();

    // Mobile menu functions
    function toggleMobileMenu() {
        const sidebar = document.querySelector('.sidebar-panel');
        const overlay = document.getElementById('mobile-menu-overlay');
        sidebar.classList.toggle('open');
        overlay.classList.toggle('active');
    }

    function closeMobileMenu() {
        const sidebar = document.querySelector('.sidebar-panel');
        const overlay = document.getElementById('mobile-menu-overlay');
        sidebar.classList.remove('open');
        overlay.classList.remove('active');
    }
</script>
<?php tgs_pos_layout_footer(); ?>