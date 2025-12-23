<?php
/**
 * POS Settings Page - đổi màu, bật/tắt âm thanh, bật/tắt quét camera, cài đặt ngân hàng
 */
if (!defined('ABSPATH'))
    exit;
include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-sidebar.php';
include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-layout-common.php';

$nonce = wp_create_nonce('tmd_pos_nonce');

tgs_pos_layout_header('POS Settings', 'settings');
?>

<div class="flex-1 overflow-y-auto p-6">
    <div class="flex items-center justify-between mb-4">
        <h1 class="text-2xl font-bold pos-accent">Cấu hình POS</h1>
        <a href="<?php echo esc_url(home_url('pos')); ?>" class="text-sm text-gray-500 hover:text-gray-700">← Quay về
            POS</a>
    </div>

    <div class="bg-white rounded-xl shadow p-6 space-y-6">
        <div>
            <h3 class="font-semibold text-gray-800 mb-2">Màu chủ đạo</h3>
            <input type="color" id="pos-color" class="w-20 h-10 p-0 border rounded">
        </div>
        <div class="flex items-center justify-between">
            <div>
                <h3 class="font-semibold text-gray-800">Âm thanh</h3>
                <p class="text-sm text-gray-500">Bật/tắt tiếng beep trên POS</p>
            </div>
            <label class="inline-flex items-center cursor-pointer">
                <input type="checkbox" id="pos-sound" class="sr-only">
                <span class="w-11 h-6 bg-gray-200 rounded-full relative">
                    <span class="dot absolute left-1 top-1 w-4 h-4 bg-white rounded-full transition"></span>
                </span>
            </label>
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
        <div class="flex justify-end">
            <button id="pos-save" class="pos-accent-bg text-white rounded-lg px-4 py-2">Lưu</button>
        </div>
    </div>

    <!-- Bank Settings Section -->
    <div class="bg-white rounded-xl shadow p-6 space-y-6 mt-6">
        <div class="flex items-center justify-between border-b pb-4">
            <h2 class="text-xl font-bold text-gray-800">Cài đặt Chuyển khoản</h2>
            <span class="text-sm text-gray-500">Dùng cho thanh toán QR Bank</span>
        </div>

        <div>
            <label class="block font-semibold text-gray-800 mb-2">Mã ngân hàng (Bank ID)</label>
            <input type="text" id="bank-id" placeholder="VD: VCB, TCB, MB, BIDV..."
                class="w-full border border-gray-200 rounded-lg px-4 py-2 focus:outline-none focus:border-cyan-400">
            <p class="text-xs text-gray-400 mt-1">Tra cứu mã tại <a href="https://www.vietqr.io/danh-sach-ngan-hang"
                    target="_blank" class="text-cyan-500 hover:underline">VietQR</a></p>
        </div>

        <div>
            <label class="block font-semibold text-gray-800 mb-2">Số tài khoản</label>
            <input type="text" id="account-no" placeholder="VD: 1234567890"
                class="w-full border border-gray-200 rounded-lg px-4 py-2 focus:outline-none focus:border-cyan-400">
        </div>

        <div>
            <label class="block font-semibold text-gray-800 mb-2">Tên chủ tài khoản</label>
            <input type="text" id="account-name" placeholder="VD: NGUYEN VAN A"
                class="w-full border border-gray-200 rounded-lg px-4 py-2 focus:outline-none focus:border-cyan-400">
        </div>

        <div class="flex justify-end">
            <button id="bank-save" class="pos-accent-bg text-white rounded-lg px-4 py-2">Lưu thông tin ngân
                hàng</button>
        </div>
    </div>
</div>
</div>

<script>
    const colorInput = document.getElementById('pos-color');
    const soundInput = document.getElementById('pos-sound');
    const cameraInput = document.getElementById('pos-camera');
    const saveBtn = document.getElementById('pos-save');

    // Bank settings elements
    const bankIdInput = document.getElementById('bank-id');
    const accountNoInput = document.getElementById('account-no');
    const accountNameInput = document.getElementById('account-name');
    const bankSaveBtn = document.getElementById('bank-save');

    const ajaxUrl = '<?php echo esc_js(admin_url('admin-ajax.php')); ?>';
    const nonce = '<?php echo esc_js($nonce); ?>';

    function loadSettings() {
        const color = localStorage.getItem('tgs_pos_theme_color') || '#0891b2';
        const sound = localStorage.getItem('tgs_pos_sound_enabled');
        const camera = localStorage.getItem('tgs_pos_camera_enabled');
        colorInput.value = color;
        soundInput.checked = sound === null ? true : sound === 'true';
        cameraInput.checked = camera === null ? true : camera === 'true';
        applyColor(color);
    }

    function applyColor(c) {
        document.documentElement.style.setProperty('--pos-accent', c);
    }

    saveBtn.onclick = () => {
        localStorage.setItem('tgs_pos_theme_color', colorInput.value);
        localStorage.setItem('tgs_pos_sound_enabled', soundInput.checked ? 'true' : 'false');
        localStorage.setItem('tgs_pos_camera_enabled', cameraInput.checked ? 'true' : 'false');
        applyColor(colorInput.value);
        showPosToast('success', 'Đã lưu cấu hình');
    };

    // Load bank settings from server
    function loadBankSettings() {
        const fd = new FormData();
        fd.append('action', 'tgs_pos_get_bank_settings');
        fd.append('nonce', nonce);

        fetch(ajaxUrl, { method: 'POST', body: fd })
            .then(r => r.json())
            .then(data => {
                if (data.success && data.data) {
                    bankIdInput.value = data.data.bank_id || '';
                    accountNoInput.value = data.data.account_no || '';
                    accountNameInput.value = data.data.account_name || '';
                }
            })
            .catch(err => console.log('Lỗi load bank settings:', err));
    }

    // Save bank settings to server
    bankSaveBtn.onclick = () => {
        const fd = new FormData();
        fd.append('action', 'tgs_pos_save_bank_settings');
        fd.append('nonce', nonce);
        fd.append('bank_id', bankIdInput.value.trim().toUpperCase());
        fd.append('account_no', accountNoInput.value.trim());
        fd.append('account_name', accountNameInput.value.trim().toUpperCase());

        fetch(ajaxUrl, { method: 'POST', body: fd })
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    showPosToast('success', 'Đã lưu thông tin ngân hàng');
                } else {
                    showPosToast('error', data.data?.message || 'Lỗi khi lưu');
                }
            })
            .catch(() => showPosToast('error', 'Lỗi kết nối'));
    };

    loadSettings();
    loadBankSettings();
</script>
<?php tgs_pos_layout_footer(); ?>