<?php
if (!defined('ABSPATH')) {
    exit;
}

$nonce = wp_create_nonce('tmd_pos_nonce');
$current_blog_id = get_current_blog_id();
$is_warehouse = TGS_POS_Stock_Max_Helper::is_warehouse_blog($current_blog_id);
$current_name = TGS_POS_Stock_Max_Helper::current_blog_name();

include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-sidebar.php';
include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-layout-common.php';

tgs_pos_layout_header('POS Stock Max Existing', 'stock_max_existing');
?>

<div class="flex-1 overflow-y-auto p-6">
    <div class="tgs-smr-app tgs-smr-existing-app" id="tgs-smr-existing-app" data-is-warehouse="<?php echo esc_attr($is_warehouse ? '1' : '0'); ?>">

        <!-- Header -->
        <div class="flex items-center justify-between mb-4">
            <div class="flex items-center gap-3">
                <button id="mobile-menu-toggle"
                    class="w-10 h-10 bg-cyan-600 text-white rounded-lg flex items-center justify-center lg:hidden"
                    style="background-color: var(--pos-accent);" onclick="toggleMobileMenu()">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                    </svg>
                </button>
                <div>
                    <h1 class="text-xl font-bold pos-accent mb-0">Đăng ký Max cho sản phẩm đã có mã hàng</h1>
                    <div class="text-xs text-gray-500"><?php echo esc_html($current_name); ?> · Blog ID <?php echo esc_html((string) $current_blog_id); ?></div>
                </div>
            </div>
            <div class="flex gap-2">
                <?php if (!$is_warehouse): ?>
                    <button type="button" class="px-3 py-2 rounded-lg text-sm text-white" style="background-color: var(--pos-accent);" id="smreOpenCreateBtn">
                        <i class="bx bx-plus-circle"></i> Tạo phiếu đăng ký
                    </button>
                <?php endif; ?>
                <button type="button" class="px-3 py-2 rounded-lg text-sm border border-gray-300 bg-white text-gray-700 hover:bg-gray-50" id="smreReloadBtn">
                    <i class="bx bx-refresh"></i> Tải lại
                </button>
            </div>
        </div>

        <!-- Tabs -->
        <div class="flex gap-2 mb-4 border-b border-gray-200">
            <button type="button" class="tgs-smr-tab active px-4 py-2 text-sm font-medium border-b-2 border-transparent hover:border-gray-300" data-smre-tab="requests">
                <i class="bx bx-list-ul"></i> Danh sách phiếu
            </button>
            <?php if (!$is_warehouse): ?>
                <button type="button" class="tgs-smr-tab px-4 py-2 text-sm font-medium border-b-2 border-transparent hover:border-gray-300" data-smre-tab="create">
                    <i class="bx bx-edit"></i> Tạo phiếu
                </button>
            <?php endif; ?>
            <button type="button" class="tgs-smr-tab px-4 py-2 text-sm font-medium border-b-2 border-transparent hover:border-gray-300 hidden" data-smre-tab="detail" id="smreDetailTab">
                <i class="bx bx-check-square"></i> Rà soát phiếu
            </button>
        </div>

        <!-- Panel: Danh sách phiếu -->
        <section class="tgs-smr-panel active" data-smre-panel="requests">
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4">
                <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4 mb-4">
                    <div>
                        <h5 class="text-base font-semibold text-gray-900">Phiếu cập nhật Max</h5>
                        <p class="text-sm text-gray-600 mt-1">
                            <?php echo $is_warehouse ? 'Kho xem phiếu shop con gửi lên, ưu tiên phiếu chờ duyệt ở đầu danh sách.' : 'Shop tạo và theo dõi trạng thái cập nhật Max của chính shop hiện tại.'; ?>
                        </p>
                    </div>
                    <div class="flex gap-2">
                        <input type="search" class="px-3 py-2 border border-gray-300 rounded-lg text-sm w-full md:w-64" id="smreRequestSearch" placeholder="Tìm mã phiếu, SKU, tên hàng, ghi chú...">
                        <select class="px-3 py-2 border border-gray-300 rounded-lg text-sm" id="smreRequestStatus">
                            <option value="">Tất cả trạng thái</option>
                            <option value="submitted">Chờ kho duyệt</option>
                            <option value="approved">Đã duyệt</option>
                            <option value="applied">Đã cập nhật max</option>
                            <option value="cancelled">Đã hủy</option>
                        </select>
                    </div>
                </div>
                <div class="tgs-smr-list" id="smreRequestList"></div>
            </div>
        </section>

        <!-- Panel: Tạo phiếu -->
        <?php if (!$is_warehouse): ?>
            <section class="tgs-smr-panel hidden" data-smre-panel="create">
                <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4">
                    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4 mb-4">
                        <div>
                            <h5 class="text-base font-semibold text-gray-900">Tạo phiếu đăng ký Max</h5>
                            <p class="text-sm text-gray-600 mt-1">Fill toàn bộ sản phẩm hoặc tìm nhanh theo SKU/tên hàng. Dòng trống hoặc Max mới không đổi sẽ tự bỏ qua khi tạo phiếu.</p>
                        </div>
                        <div class="flex gap-2">
                            <button type="button" class="px-3 py-2 rounded-lg text-sm border border-gray-300 bg-white text-gray-700 hover:bg-gray-50" id="smreFillAllBtn">
                                <i class="bx bx-grid-alt"></i> Fill toàn bộ sản phẩm
                            </button>
                            <button type="button" class="px-3 py-2 rounded-lg text-sm text-white" style="background-color: var(--pos-accent);" id="smreCreateSubmitBtn">
                                <i class="bx bx-send"></i> Tạo phiếu
                            </button>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Tiêu đề phiếu</label>
                            <input type="text" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm" id="smreCreateTitle" placeholder="VD: Đăng ký cập nhật max tháng này">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Ghi chú phiếu</label>
                            <input type="text" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm" id="smreCreateNote" placeholder="Ghi chú tổng quan cho kho">
                        </div>
                    </div>

                    <div class="flex gap-2 mb-4">
                        <div class="relative flex-1">
                            <i class="bx bx-search absolute left-3 top-1/2 transform -translate-y-1/2 text-gray-400"></i>
                            <input type="search" class="w-full pl-10 pr-3 py-2 border border-gray-300 rounded-lg text-sm" id="smreProductSearch" placeholder="Tìm SKU, tên hàng, barcode...">
                        </div>
                        <button type="button" class="px-3 py-2 rounded-lg text-sm border border-gray-300 bg-white text-gray-700 hover:bg-gray-50" id="smreSearchProductsBtn">
                            <i class="bx bx-search-alt"></i> Tìm
                        </button>
                        <span class="text-sm text-gray-500 py-2" id="smreProductCount">Chưa tải sản phẩm</span>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="min-w-full text-sm" id="smreProductTable">
                            <thead class="bg-gray-50 border-b">
                                <tr>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase">Mã hàng</th>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase">Tên hàng</th>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase">Max hiện tại</th>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase">Đang đo (ngày)</th>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase">Tốc bán/ngày</th>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase">Max mới</th>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase">Ghi chú dòng</th>
                                    <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase">Cảnh báo</th>
                                </tr>
                            </thead>
                            <tbody id="smreProductBody">
                                <tr><td colspan="8" class="text-center text-gray-400 py-6">Bấm Fill toàn bộ sản phẩm hoặc tìm SKU để bắt đầu.</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>
        <?php endif; ?>

        <!-- Panel: Rà soát phiếu -->
        <section class="tgs-smr-panel hidden" data-smre-panel="detail">
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6">
                <!-- Header với actions -->
                <div class="flex flex-col lg:flex-row lg:items-start lg:justify-between gap-4 mb-6 pb-4 border-b border-gray-200">
                    <div class="flex-1">
                        <h5 class="text-lg font-bold text-gray-900 mb-1" id="smreDetailTitle">Rà soát phiếu</h5>
                        <p class="text-sm text-gray-500" id="smreDetailMeta"></p>
                        <div class="flex gap-4 mt-2 text-sm" id="smreStats"></div>
                    </div>
                    <div class="flex flex-wrap gap-2" id="smreDetailActions"></div>
                </div>

                <!-- Ghi chú -->
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 mb-6" id="smreNotesContainer">
                    <div id="smreShopNoteContainer">
                        <label class="block text-sm font-semibold text-gray-700 mb-2">📝 Ghi chú shop</label>
                        <textarea class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-blue-500 focus:border-blue-500" id="smreDetailNote" rows="2" placeholder="Ghi chú của shop"></textarea>
                    </div>
                    <div id="smreWarehouseNoteContainer">
                        <label class="block text-sm font-semibold text-gray-700 mb-2">🏢 Ghi chú kho</label>
                        <textarea class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-blue-500 focus:border-blue-500 bg-gray-50" id="smreWarehouseNote" rows="2" placeholder="Kho ghi chú khi rà soát" readonly></textarea>
                    </div>
                </div>

                <!-- Bảng chi tiết -->
                <div class="mb-6">
                    <h6 class="text-sm font-semibold text-gray-700 mb-3">📦 Chi tiết sản phẩm</h6>
                    <div class="overflow-x-auto border border-gray-200 rounded-lg">
                        <table class="min-w-full text-sm" id="smreDetailTable">
                            <thead class="bg-gray-50 border-b border-gray-200">
                                <tr>
                                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider whitespace-nowrap">Mã hàng</th>
                                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Tên hàng</th>
                                    <th class="px-4 py-3 text-right text-xs font-semibold text-gray-600 uppercase tracking-wider whitespace-nowrap">Max lúc tạo</th>
                                    <th class="px-4 py-3 text-right text-xs font-semibold text-gray-600 uppercase tracking-wider whitespace-nowrap">Max hiện tại</th>
                                    <th class="px-4 py-3 text-right text-xs font-semibold text-gray-600 uppercase tracking-wider whitespace-nowrap">Max đề xuất</th>
                                    <th class="px-4 py-3 text-right text-xs font-semibold text-gray-600 uppercase tracking-wider whitespace-nowrap" id="smreWarehouseMaxCol" style="display: none;">Max kho chốt</th>
                                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Ghi chú shop</th>
                                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Ghi chú kho</th>
                                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Cảnh báo</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white divide-y divide-gray-100"></tbody>
                        </table>
                    </div>
                </div>

                <!-- Log thay đổi -->
                <div>
                    <h6 class="text-sm font-semibold text-gray-700 mb-3">📋 Lịch sử thay đổi</h6>
                    <div id="smreLogList" class="space-y-2 bg-gray-50 rounded-lg p-4"></div>
                </div>
            </div>
        </section>

        <div id="smreToast" class="hidden fixed bottom-4 right-4 px-4 py-3 rounded-lg text-sm text-white shadow-lg z-50"></div>
    </div>
</div>

<!-- Modal Chi tiết tốc độ bán -->
<div id="smreSellSpeedModal" class="hidden fixed inset-0 bg-black bg-opacity-50 z-50 flex items-center justify-center">
    <div class="bg-white rounded-xl shadow-xl max-w-3xl w-full mx-4 max-h-[90vh] overflow-hidden flex flex-col">
        <div class="flex items-center justify-between p-4 border-b border-gray-200">
            <h3 class="text-lg font-bold text-gray-900" id="smreSellSpeedModalTitle">Chi tiết tốc độ bán</h3>
            <button type="button" class="text-gray-400 hover:text-gray-600" id="smreSellSpeedModalClose">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                </svg>
            </button>
        </div>
        <div class="p-6 overflow-y-auto flex-1">
            <div class="grid grid-cols-3 gap-4 mb-6">
                <div class="bg-blue-50 rounded-lg p-4">
                    <div class="text-xs text-gray-600 mb-1">Tổng bán</div>
                    <div class="text-2xl font-bold text-blue-600" id="smreSellSpeedTotal">0</div>
                </div>
                <div class="bg-green-50 rounded-lg p-4">
                    <div class="text-xs text-gray-600 mb-1">Trung bình/ngày</div>
                    <div class="text-2xl font-bold text-green-600" id="smreSellSpeedAvg">0</div>
                </div>
                <div class="bg-purple-50 rounded-lg p-4">
                    <div class="text-xs text-gray-600 mb-1">Đang đo</div>
                    <div class="text-2xl font-bold text-purple-600" id="smreSellSpeedWindow">7 ngày</div>
                </div>
            </div>
            <h4 class="text-sm font-semibold text-gray-700 mb-3">📊 Bán theo ngày</h4>
            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="bg-gray-50 border-b">
                        <tr>
                            <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase">Ngày</th>
                            <th class="px-3 py-2 text-right text-xs font-medium text-gray-500 uppercase">Số lượng bán</th>
                        </tr>
                    </thead>
                    <tbody id="smreSellSpeedDays" class="divide-y divide-gray-100"></tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="mobile-menu-overlay" id="mobile-menu-overlay" onclick="closeMobileMenu()"></div>

<style>
/* Override font size for this page only */
html {
    font-size: 14px !important;
}

.tgs-smr-tab.active {
    color: var(--pos-accent);
    border-bottom-color: var(--pos-accent);
}
.tgs-smr-panel {
    display: none;
}
.tgs-smr-panel.active {
    display: block;
}
#smreToast.show {
    display: block !important;
    background-color: #059669;
}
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
}
</style>

<script>
const smrNonce = '<?php echo esc_js($nonce); ?>';
const smrAjaxUrl = '<?php echo esc_js(admin_url('admin-ajax.php')); ?>';

function toggleMobileMenu() {
    const sidebar = document.querySelector('.sidebar-panel');
    const overlay = document.getElementById('mobile-menu-overlay');
    if (sidebar) sidebar.classList.add('open');
    if (overlay) overlay.classList.add('active');
}

function closeMobileMenu() {
    const sidebar = document.querySelector('.sidebar-panel');
    const overlay = document.getElementById('mobile-menu-overlay');
    if (sidebar) sidebar.classList.remove('open');
    if (overlay) overlay.classList.remove('active');
}
</script>

<?php tgs_pos_layout_footer(); ?>
