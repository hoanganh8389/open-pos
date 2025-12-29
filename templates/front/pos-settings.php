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
</style>

<script>
    const colorInput = document.getElementById('pos-color');
    const soundInput = document.getElementById('pos-sound');
    const cameraInput = document.getElementById('pos-camera');
    const saveBtn = document.getElementById('pos-save');

    // Get toggle track elements
    const soundTrack = soundInput.nextElementSibling;
    const cameraTrack = cameraInput.nextElementSibling;

    // Add toggle-track class for styling
    soundTrack.classList.add('toggle-track');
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
        const sound = localStorage.getItem('tgs_pos_sound_enabled');
        const camera = localStorage.getItem('tgs_pos_camera_enabled');
        colorInput.value = color;
        // Default to true if not set
        soundInput.checked = sound === null ? true : sound === 'true';
        cameraInput.checked = camera === null ? true : camera === 'true';
        applyColor(color);
        // Apply visual state
        updateToggleVisual(soundInput, soundTrack);
        updateToggleVisual(cameraInput, cameraTrack);
    }

    function applyColor(c) {
        document.documentElement.style.setProperty('--pos-accent', c);
    }

    // Listen for checkbox changes to update visual
    soundInput.addEventListener('change', () => updateToggleVisual(soundInput, soundTrack));
    cameraInput.addEventListener('change', () => updateToggleVisual(cameraInput, cameraTrack));

    saveBtn.onclick = () => {
        localStorage.setItem('tgs_pos_theme_color', colorInput.value);
        localStorage.setItem('tgs_pos_sound_enabled', soundInput.checked ? 'true' : 'false');
        localStorage.setItem('tgs_pos_camera_enabled', cameraInput.checked ? 'true' : 'false');
        applyColor(colorInput.value);
        alert('Đã lưu cấu hình');
    };

    loadSettings();
</script>
<?php tgs_pos_layout_footer(); ?>