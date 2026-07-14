<?php

/**
 * POS Settings Page - đổi màu, bật/tắt âm thanh, bật/tắt quét camera
 */
if (!defined('ABSPATH'))
    exit;
include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-sidebar.php';
include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-layout-common.php';

$current_theme_color = function_exists('tgs_pos_get_theme_accent') ? tgs_pos_get_theme_accent() : '#2B5BA8';
$reset_theme_color = function_exists('tgs_pos_get_theme_accent_default') ? tgs_pos_get_theme_accent_default() : '#2B5BA8';
$current_layout_mode = get_option('tgs_pos_layout_mode', 'classic');

tgs_pos_layout_header('POS Settings', 'settings');
?>

<div class="flex-1 overflow-y-auto p-6">
    <div class="flex items-center justify-between mb-4">
        <div class="flex items-center gap-3">
            <!-- Mobile Menu Toggle Button -->
            <button id="mobile-menu-toggle"
                class="w-10 h-10 bg-cyan-600 text-white rounded-lg flex items-center justify-center lg:hidden"
                style="background-color: var(--pos-accent, #2B5BA8);" onclick="toggleMobileMenu()">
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
            <h3 class="text-sm font-semibold text-gray-700 mb-1.5">Màu chủ đạo</h3>
            <div class="flex items-center gap-3">
                <input type="color" id="pos-color" class="w-20 h-10 p-0 border rounded"
                    value="<?php echo esc_attr($current_theme_color); ?>"
                    data-default-color="<?php echo esc_attr($current_theme_color); ?>"
                    data-reset-color="<?php echo esc_attr($reset_theme_color); ?>">
                <button type="button" id="pos-color-reset"
                    class="px-3 py-2 text-sm font-medium text-gray-700 border border-gray-300 rounded-lg hover:bg-gray-50 transition-colors">
                    Màu mặc định
                </button>
            </div>
        </div>
        <div>
            <h3 class="text-sm font-semibold text-gray-700 mb-1.5">Layout POS</h3>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                <label class="flex items-start gap-3 rounded-lg border border-gray-200 px-4 py-3 cursor-pointer hover:bg-gray-50">
                    <input type="radio" name="pos-layout-mode" value="compact" class="mt-1"
                        <?php checked($current_layout_mode, 'compact'); ?>>
                    <div>
                        <div class="text-sm font-semibold text-gray-800">Layout mới</div>
                        <div class="text-xs text-gray-500">Giao diện 3 hàng, bảng Excel compact.</div>
                    </div>
                </label>
                <label class="flex items-start gap-3 rounded-lg border border-gray-200 px-4 py-3 cursor-pointer hover:bg-gray-50">
                    <input type="radio" name="pos-layout-mode" value="classic" class="mt-1"
                        <?php checked($current_layout_mode, 'classic'); ?>>
                    <div>
                        <div class="text-sm font-semibold text-gray-800">Layout cũ</div>
                        <div class="text-xs text-gray-500">Giao diện 3 cột truyền thống.</div>
                    </div>
                </label>
            </div>
        </div>
        <div class="flex items-center justify-between">
            <div>
                <h3 class="text-sm font-semibold text-gray-700">Quét camera</h3>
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

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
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

    <!-- Viettel Invoice Shop Settings -->
    <div class="bg-white rounded-xl shadow p-6 space-y-6 mb-6">
        <h2 class="text-lg font-bold text-gray-800 border-b pb-2">Thông tin xuất hóa đơn điện tử</h2>
        <p class="text-xs text-gray-500 -mt-4">Thông tin bên bán khi xuất hóa đơn lên cục thuế (Viettel VInvoice).</p>

        <?php
        $vi_settings = [];
        if (class_exists('TGS_Viettel_Invoice_Plugin')) {
            $vi_settings = TGS_Viettel_Invoice_Plugin::get_settings();
        }
        ?>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
                <h3 class="text-sm font-semibold text-gray-700 mb-1.5">Tên công ty</h3>
                <input type="text" id="vi_company_name"
                    class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-cyan-500 focus:border-transparent"
                    placeholder="Công ty TNHH..."
                    value="<?php echo esc_attr($vi_settings['company_name'] ?? ''); ?>">
            </div>
            <div>
                <h3 class="text-sm font-semibold text-gray-700 mb-1.5">Mã số thuế (supplierTaxCode)</h3>
                <input type="text" id="vi_supplier_tax_code"
                    class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-cyan-500 focus:border-transparent"
                    placeholder="VD: 0100109106-507"
                    value="<?php echo esc_attr($vi_settings['supplier_tax_code'] ?? ''); ?>">
            </div>
            <div>
                <h3 class="text-sm font-semibold text-gray-700 mb-1.5">Địa chỉ</h3>
                <input type="text" id="vi_company_address"
                    class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-cyan-500 focus:border-transparent"
                    placeholder="VD: Số 1, Đường ABC, Quận XYZ"
                    value="<?php echo esc_attr($vi_settings['company_address'] ?? ''); ?>">
            </div>
            <div>
                <h3 class="text-sm font-semibold text-gray-700 mb-1.5">Điện thoại</h3>
                <input type="text" id="vi_company_phone"
                    class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-cyan-500 focus:border-transparent"
                    placeholder="VD: 1900636605"
                    value="<?php echo esc_attr($vi_settings['company_phone'] ?? ''); ?>">
            </div>
        </div>
    </div>

    <!-- Category Filter Settings Section -->
    <div class="bg-white rounded-xl shadow p-6 space-y-6 mb-6" x-data="categoryFilterSettings()"
        x-init="window.categoryFilterComponent = $data; loadCategories(); loadSelectedCategories();">
        <h2 class="text-lg font-bold text-gray-800 border-b pb-2">Danh mục hiển thị</h2>
        <p class="text-sm text-gray-500">Chọn danh mục cấp 1 và 2 muốn hiển thị trong POS. Mặc định hiển thị tất cả.</p>

        <!-- Loading state -->
        <div x-show="loading" class="text-center py-4">
            <div class="inline-block animate-spin rounded-full h-8 w-8 border-b-2 border-cyan-600"></div>
            <p class="text-sm text-gray-500 mt-2">Đang tải danh mục...</p>
        </div>

        <!-- Category tree -->
        <div x-show="!loading" class="space-y-2 max-h-96 overflow-y-auto border rounded-lg p-4">
            <!-- Select All checkbox -->
            <label class="flex items-center gap-2 p-2 hover:bg-gray-50 rounded cursor-pointer">
                <input type="checkbox" :checked="isAllSelected()" @change="toggleSelectAll($event.target.checked)"
                    class="w-4 h-4 text-cyan-600 rounded focus:ring-2 focus:ring-cyan-500">
                <span class="text-sm font-semibold text-gray-700">Chọn tất cả danh mục</span>
            </label>

            <div class="border-t pt-2 mt-2"></div>

            <!-- Level 1 categories -->
            <template x-for="cat1 in categories" :key="cat1.path">
                <div class="space-y-1">
                    <!-- Level 1 checkbox -->
                    <label class="flex items-center gap-2 hover:bg-cyan-50 rounded cursor-pointer">
                        <input type="checkbox" :value="cat1.path" :checked="selectedCategories.includes(cat1.path)"
                            @change="toggleCategory(cat1.path, $event.target.checked)"
                            class="w-4 h-4 text-cyan-600 rounded focus:ring-2 focus:ring-cyan-500">
                        <span class="font-medium text-gray-800 flex items-center gap-2">
                            <span>📁</span>
                            <span class="text-sm" x-text="cat1.name"></span>
                        </span>
                        <!-- Toggle expand button -->
                        <button x-show="cat1.children && cat1.children.length > 0"
                            @click.prevent="toggleExpand(cat1.path)" class="ml-auto text-gray-400 hover:text-gray-600">
                            <svg class="w-4 h-4 transition-transform"
                                :class="expandedCategories.includes(cat1.path) ? 'rotate-90' : ''" fill="none"
                                stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7">
                                </path>
                            </svg>
                        </button>
                    </label>

                    <!-- Level 2 categories (children) -->
                    <div x-show="expandedCategories.includes(cat1.path) && cat1.children && cat1.children.length > 0"
                        x-transition class="ml-6 space-y-1 border-l-2 border-gray-200 pl-4">
                        <template x-for="cat2 in cat1.children" :key="cat2.path">
                            <label class="flex items-center gap-2 p-2 hover:bg-cyan-50 rounded cursor-pointer">
                                <input type="checkbox" :value="cat2.path"
                                    :checked="selectedCategories.includes(cat2.path)"
                                    @change="toggleCategory(cat2.path, $event.target.checked)"
                                    class="w-4 h-4 text-cyan-600 rounded focus:ring-2 focus:ring-cyan-500">
                                <span class="text-sm text-gray-700 flex items-center gap-2">
                                    <span>📄</span>
                                    <span x-text="cat2.name"></span>
                                </span>
                            </label>
                        </template>
                    </div>
                </div>
            </template>
        </div>

        <!-- Selected count -->
        <div x-show="!loading" class="text-sm text-gray-600">
            <span
                x-text="selectedCategories.length === 0 ? 'Hiển thị tất cả danh mục' : `Đã chọn ${selectedCategories.length} danh mục`"></span>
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
        background-color: var(--pos-accent, #2B5BA8) !important;
    }

    .toggle-track .dot {
        transition: transform 0.2s ease;
    }

    .toggle-track.active .dot {
        transform: translateX(15px);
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

    // Định nghĩa component function trong global scope
    // Alpine sẽ tìm function này khi mount component
    function categoryFilterSettings() {

        const obj = {
            loading: true,
            categories: [],
            selectedCategories: [],
            expandedCategories: [],

            init() {
                // Sử dụng $nextTick để đảm bảo Alpine đã mount xong
                this.$nextTick(() => {
                    this.loadCategories();
                    this.loadSelectedCategories();
                });
            },

            async loadCategories() {
                try {
                    const formData = new FormData();
                    formData.append('action', 'tgs_pos_get_categories');
                    formData.append('nonce', nonce);

                    const response = await fetch(ajaxUrl, {
                        method: 'POST',
                        body: formData
                    });

                    const result = await response.json();

                    if (result.success && Array.isArray(result.data)) {
                        // Filter only level 1 and 2 categories
                        this.categories = result.data.map(cat1 => ({
                            ...cat1,
                            children: (cat1.children || []).filter(cat2 => {
                                // Only keep level 2, exclude deeper levels
                                return true;
                            }).map(cat2 => ({
                                ...cat2,
                                children: [] // Remove level 3+
                            }))
                        }));
                    }
                } catch (error) {
                    console.error('Error loading categories:', error);
                } finally {
                    this.loading = false;
                }
            },

            async loadSelectedCategories() {
                try {
                    const formData = new FormData();
                    formData.append('action', 'tgs_pos_get_selected_categories');
                    formData.append('nonce', nonce);

                    const response = await fetch(ajaxUrl, {
                        method: 'POST',
                        body: formData
                    });

                    const result = await response.json();

                    if (result.success && Array.isArray(result.data)) {
                        this.selectedCategories = result.data;
                    }
                } catch (error) {
                    console.error('Error loading selected categories:', error);
                }
            },

            toggleCategory(path, checked) {
                if (checked) {
                    // Thêm category vào selected
                    if (!this.selectedCategories.includes(path)) {
                        this.selectedCategories.push(path);
                    }
                } else {
                    // Bỏ tick category
                    this.selectedCategories = this.selectedCategories.filter(p => p !== path);
                }
            },

            toggleExpand(path) {
                if (this.expandedCategories.includes(path)) {
                    this.expandedCategories = this.expandedCategories.filter(p => p !== path);
                } else {
                    this.expandedCategories.push(path);
                }
            },

            isAllSelected() {
                if (this.categories.length === 0) return false;

                // Count all categories (level 1 + level 2)
                const allPaths = [];
                this.categories.forEach(cat1 => {
                    allPaths.push(cat1.path);
                    if (cat1.children && cat1.children.length > 0) {
                        cat1.children.forEach(cat2 => {
                            allPaths.push(cat2.path);
                        });
                    }
                });

                // Check if all are selected
                const selectedCount = allPaths.filter(p => this.selectedCategories.includes(p)).length;
                return selectedCount === allPaths.length && allPaths.length > 0;
            },

            toggleSelectAll(checked) {
                if (checked) {
                    // Select all level 1 AND level 2 categories
                    const allPaths = [];
                    this.categories.forEach(cat1 => {
                        allPaths.push(cat1.path);
                        if (cat1.children && cat1.children.length > 0) {
                            cat1.children.forEach(cat2 => {
                                allPaths.push(cat2.path);
                            });
                        }
                    });
                    this.selectedCategories = allPaths;
                } else {
                    // Deselect all
                    this.selectedCategories = [];
                }
            },

            getSelectedCategories() {
                return this.selectedCategories;
            }
        };

        return obj;
    }


    const colorInput = document.getElementById('pos-color');
    const resetColorBtn = document.getElementById('pos-color-reset');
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

    // Viettel invoice shop inputs
    const viCompanyNameInput = document.getElementById('vi_company_name');
    const viSupplierTaxCodeInput = document.getElementById('vi_supplier_tax_code');
    const viCompanyAddressInput = document.getElementById('vi_company_address');
    const viCompanyPhoneInput = document.getElementById('vi_company_phone');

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
        const color = localStorage.getItem('tgs_pos_theme_color') || colorInput.dataset.defaultColor || '#2B5BA8';
        const camera = localStorage.getItem('tgs_pos_camera_enabled');
        colorInput.value = color;
        // Default to true if not set
        cameraInput.checked = camera === null ? true : camera === 'true';
        applyColor(color);
        // Apply visual state
        updateToggleVisual(cameraInput, cameraTrack);
    }

    function applyColor(c) {
        document.documentElement.style.setProperty('--pos-accent', c || colorInput.dataset.defaultColor || '#2B5BA8');
    }

    function commitThemeColor(themeColor) {
        colorInput.value = themeColor;
        colorInput.dataset.defaultColor = themeColor;
        localStorage.setItem('tgs_pos_theme_color', themeColor);
        applyColor(themeColor);
    }

    async function saveThemeColor(themeColor) {
        const formData = new FormData();
        formData.append('action', 'tgs_pos_save_theme_color');
        formData.append('tgs_nonce', nonce);
        formData.append('theme_color', themeColor);

        const response = await fetch(ajaxUrl, {
            method: 'POST',
            body: formData
        });

        return response.json();
    }

    async function resetColorToDefault() {
        if (!window.confirm('Về mặc định không?')) {
            return;
        }

        const resetColor = colorInput.dataset.resetColor || '#2B5BA8';

        resetColorBtn.disabled = true;
        resetColorBtn.textContent = 'Đang đặt lại...';

        try {
            const result = await saveThemeColor(resetColor);

            if (!result.success) {
                throw new Error(result.data?.message || 'Không thể cập nhật màu mặc định');
            }

            commitThemeColor(resetColor);
            alert('Đã về màu mặc định.');
        } catch (error) {
            alert(error.message || 'Không thể cập nhật màu mặc định.');
        } finally {
            resetColorBtn.disabled = false;
            resetColorBtn.textContent = 'Màu mặc định';
        }
    }

    // Listen for checkbox changes to update visual
    cameraInput.addEventListener('change', () => updateToggleVisual(cameraInput, cameraTrack));
    resetColorBtn.addEventListener('click', resetColorToDefault);

    saveBtn.onclick = async () => {
        const themeColor = colorInput.value || colorInput.dataset.defaultColor || '#2B5BA8';
    const previousThemeColor = localStorage.getItem('tgs_pos_theme_color') || colorInput.dataset.defaultColor || '#2B5BA8';
        const layoutModeInput = document.querySelector('input[name="pos-layout-mode"]:checked');
        const layoutMode = layoutModeInput ? layoutModeInput.value : 'classic';

        localStorage.setItem('tgs_pos_camera_enabled', cameraInput.checked ? 'true' : 'false');
        applyColor(themeColor);

        // Get selected categories from Alpine component
        const selectedCategories = window.categoryFilterComponent ? window.categoryFilterComponent.selectedCategories : [];

        // Deduplicate: loại bỏ các path trùng lặp (GIỮ NGUYÊN backslash)
        const uniqueCategories = [...new Set(selectedCategories)];

        // Save receipt settings to database via AJAX
        saveBtn.disabled = true;
        saveBtn.textContent = 'Đang lưu...';

        try {
            const formData = new FormData();
            formData.append('action', 'tgs_pos_save_receipt_settings');
            formData.append('tgs_nonce', nonce);
            formData.append('theme_color', themeColor);
            formData.append('layout_mode', layoutMode);
            formData.append('store_phone', storePhoneInput.value);
            formData.append('store_website', storeWebsiteInput.value);
            formData.append('store_hours', storeHoursInput.value);
            formData.append('store_logo', storeLogoInput.value);
            formData.append('bank_id', bankIdInput ? bankIdInput.value : '');
            formData.append('bank_account_no', bankAccountNoInput ? bankAccountNoInput.value : '');
            formData.append('bank_account_name', bankAccountNameInput ? bankAccountNameInput.value : '');
            formData.append('selected_categories', JSON.stringify(uniqueCategories));
            formData.append('vi_company_name', viCompanyNameInput ? viCompanyNameInput.value : '');
            formData.append('vi_supplier_tax_code', viSupplierTaxCodeInput ? viSupplierTaxCodeInput.value : '');
            formData.append('vi_company_address', viCompanyAddressInput ? viCompanyAddressInput.value : '');
            formData.append('vi_company_phone', viCompanyPhoneInput ? viCompanyPhoneInput.value : '');

            const response = await fetch(ajaxUrl, {
                method: 'POST',
                body: formData
            });

                            commitThemeColor(themeColor);
            const result = await response.json();

                            applyColor(previousThemeColor);
            if (result.success) {
                alert('Đã lưu cấu hình thành công!');
            } else {
                        applyColor(previousThemeColor);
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
