<?php
if (!defined('ABSPATH')) {
    exit;
}

$mode = isset($tgs_pos_stock_mode) && $tgs_pos_stock_mode === 'stock_out' ? 'stock_out' : 'stock_in';
$title = isset($tgs_pos_stock_title) ? $tgs_pos_stock_title : ($mode === 'stock_out' ? 'Xuất kho' : 'Nhập kho');
$active_menu = isset($tgs_pos_stock_active) ? $tgs_pos_stock_active : ($mode === 'stock_out' ? 'stock_out' : 'stock_in');

include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-sidebar.php';
include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-layout-common.php';

tgs_pos_layout_header('POS ' . $title, $active_menu);
?>
<div class="flex-1 overflow-y-auto p-6">
    <div id="tgs-pos-stock-app"
        data-mode="<?php echo esc_attr($mode); ?>"
        data-title="<?php echo esc_attr($title); ?>"
        data-ajax-url="<?php echo esc_url(admin_url('admin-ajax.php')); ?>"
        data-nonce="<?php echo esc_attr(wp_create_nonce('tmd_pos_nonce')); ?>">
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
                    <h1 class="text-xl font-bold pos-accent mb-0">Tạo phiếu <?php echo esc_html($title); ?></h1>
                    <div class="text-xs text-gray-500">Chạy độc lập trong POS, ghi trực tiếp vào ledger của shop hiện tại.</div>
                </div>
            </div>
            <div class="flex gap-2">
                <?php if ($mode === 'stock_in'): ?>
                    <button type="button" id="tgsStockPickPurchaseBtn" class="px-3 py-2 rounded-lg text-sm border border-gray-300 bg-white text-gray-700 hover:bg-gray-50">
                        Lấy từ phiếu mua
                    </button>
                <?php endif; ?>
                <button type="button" id="tgsStockExportTemplateBtn" class="px-3 py-2 rounded-lg text-sm border border-gray-300 bg-white text-gray-700 hover:bg-gray-50">
                    Tải mẫu Excel
                </button>
                <button type="button" id="tgsStockImportExcelBtn" class="px-3 py-2 rounded-lg text-sm border border-gray-300 bg-white text-gray-700 hover:bg-gray-50">
                    Nhập từ Excel
                </button>
            </div>
        </div>

        <div class="grid grid-cols-1 xl:grid-cols-3 gap-4 mb-4">
            <div class="xl:col-span-2 bg-white rounded-xl shadow-sm border border-gray-200 p-4">
                <h2 class="text-sm font-semibold text-gray-700 mb-3">Thông tin phiếu</h2>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    <div>
                        <label class="text-xs text-gray-600">Mã phiếu</label>
                        <input id="tgsStockTicketCode" type="text" class="w-full mt-1 border border-gray-200 rounded-lg px-3 py-2 text-sm bg-gray-50" readonly>
                    </div>
                    <div>
                        <label class="text-xs text-gray-600">Ngày phiếu</label>
                        <input id="tgsStockTicketDate" type="text" data-date-locale="vi" class="w-full mt-1 border border-gray-200 rounded-lg px-3 py-2 text-sm" placeholder="yyyy-mm-dd">
                    </div>
                    <div>
                        <label class="text-xs text-gray-600">Mã chứng từ</label>
                        <input id="tgsStockCodeSource" type="text" class="w-full mt-1 border border-gray-200 rounded-lg px-3 py-2 text-sm" placeholder="Ví dụ: HĐN-001">
                    </div>
                    <div>
                        <label class="text-xs text-gray-600">Phân kho mặc định</label>
                        <input id="tgsStockWarehouseZone" type="text" class="w-full mt-1 border border-gray-200 rounded-lg px-3 py-2 text-sm" placeholder="Ví dụ: 08-NH">
                    </div>
                    <div class="<?php echo $mode === 'stock_in' ? '' : 'hidden'; ?>">
                        <label class="text-xs text-gray-600">Mã phiếu mua tham chiếu</label>
                        <input id="tgsStockPurchaseRefCode" type="text" class="w-full mt-1 border border-gray-200 rounded-lg px-3 py-2 text-sm bg-gray-50" readonly placeholder="Chọn từ phiếu mua nếu cần">
                        <input id="tgsStockPurchaseRefId" type="hidden" value="">
                    </div>
                    <div class="<?php echo $mode === 'stock_in' ? '' : 'hidden'; ?>">
                        <label class="text-xs text-gray-600">Supplier ID</label>
                        <input id="tgsStockSupplierId" type="number" min="0" class="w-full mt-1 border border-gray-200 rounded-lg px-3 py-2 text-sm" placeholder="Để trống nếu không gắn NCC">
                    </div>
                    <div class="md:col-span-2">
                        <label class="text-xs text-gray-600">Ghi chú</label>
                        <textarea id="tgsStockTicketNote" rows="2" class="w-full mt-1 border border-gray-200 rounded-lg px-3 py-2 text-sm" placeholder="Ghi chú phiếu"></textarea>
                    </div>
                </div>
            </div>

            <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4">
                <h2 class="text-sm font-semibold text-gray-700 mb-3">Tìm sản phẩm</h2>
                <div class="relative">
                    <input id="tgsStockProductSearch" type="text" class="w-full border border-gray-200 rounded-lg px-3 py-2 text-sm" placeholder="Nhập SKU hoặc tên sản phẩm...">
                    <div id="tgsStockSearchResults" class="hidden absolute z-10 w-full mt-1 bg-white border border-gray-200 rounded-lg shadow-lg max-h-72 overflow-y-auto"></div>
                </div>
                <p class="text-xs text-gray-500 mt-2">
                    <?php echo $mode === 'stock_in' ? 'Có thể thêm tay từng sản phẩm hoặc fill từ Excel / phiếu mua.' : 'Nếu là hàng tracking, dòng xuất sẽ cho chọn lot cụ thể hoặc tự bốc FEFO.'; ?>
                </p>
            </div>
        </div>

        <div id="tgsStockAlert" class="hidden mb-4 px-4 py-3 rounded-lg text-sm"></div>

        <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4">
            <div class="overflow-x-auto pos-table-scroll-frame">
                <table class="min-w-full text-sm pos-table-sticky-head">
                    <thead>
                        <tr class="text-left text-gray-600 border-b">
                            <th class="py-2 pr-2 w-12">#</th>
                            <th class="py-2 pr-2 min-w-[150px]">SKU</th>
                            <th class="py-2 pr-2 min-w-[240px]">Tên hàng</th>
                            <th class="py-2 pr-2 w-20">Đơn vị</th>
                            <th class="py-2 pr-2 w-24">Số lượng</th>
                            <th class="py-2 pr-2 w-28">Đơn giá</th>
                            <th class="py-2 pr-2 w-28">Phân kho</th>
                            <th class="py-2 pr-2 w-28">Mã lô</th>
                            <th class="py-2 pr-2 w-32">HSD</th>
                            <?php if ($mode === 'stock_out'): ?>
                                <th class="py-2 pr-2 min-w-[220px]">Lot xuất</th>
                            <?php endif; ?>
                            <th class="py-2 pr-2 min-w-[200px]">Ghi chú</th>
                            <th class="py-2 w-16"></th>
                        </tr>
                    </thead>
                    <tbody id="tgsStockItems">
                        <tr id="tgsStockEmptyRow">
                            <td colspan="<?php echo $mode === 'stock_out' ? '12' : '11'; ?>" class="text-center text-gray-400 py-6">
                                Chưa có sản phẩm. Hãy tìm sản phẩm ở ô phía trên hoặc import từ Excel.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 pt-4 border-t border-gray-100">
                <div class="text-sm text-gray-600">
                    Tổng số dòng: <strong id="tgsStockRowCount">0</strong>
                </div>
                <div class="flex gap-2">
                    <button id="tgsStockAddBlankRowBtn" type="button" class="px-4 py-2 rounded-lg border border-gray-300 text-sm font-medium bg-white text-gray-700 hover:bg-gray-50">
                        Thêm dòng trống
                    </button>
                    <button id="tgsStockSubmitBtn" type="button" class="px-4 py-2 rounded-lg text-white text-sm font-medium" style="background-color: var(--pos-accent);">
                        Lưu phiếu <?php echo esc_html($title); ?>
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<div id="tgsStockLotModal" class="hidden fixed inset-0 z-50 bg-black/40 px-4 py-8">
    <div class="mx-auto max-w-3xl bg-white rounded-2xl shadow-2xl overflow-hidden">
        <div class="px-5 py-4 border-b border-gray-200 flex items-center justify-between">
            <div>
                <h3 class="text-base font-semibold text-gray-900">Chọn lot để xuất</h3>
                <p id="tgsStockLotModalMeta" class="text-xs text-gray-500 mt-1"></p>
            </div>
            <button type="button" id="tgsStockLotModalClose" class="text-gray-500 hover:text-gray-700">Đóng</button>
        </div>
        <div class="p-5">
            <div class="grid grid-cols-1 md:grid-cols-3 gap-3 mb-4">
                <input id="tgsStockLotSearch" type="text" class="border border-gray-200 rounded-lg px-3 py-2 text-sm" placeholder="Tìm lot / barcode">
                <input id="tgsStockLotCodeFilter" type="text" class="border border-gray-200 rounded-lg px-3 py-2 text-sm" placeholder="Lọc mã lô">
                <input id="tgsStockLotExpFilter" type="text" data-date-locale="vi" class="border border-gray-200 rounded-lg px-3 py-2 text-sm" placeholder="Lọc HSD">
            </div>
            <div id="tgsStockLotList" class="max-h-[50vh] overflow-y-auto border border-gray-200 rounded-xl"></div>
        </div>
        <div class="px-5 py-4 border-t border-gray-200 flex items-center justify-between">
            <span class="text-sm text-gray-600" id="tgsStockLotSelectionSummary">Chưa chọn lot.</span>
            <button type="button" id="tgsStockLotApplyBtn" class="px-4 py-2 rounded-lg text-white text-sm font-medium" style="background-color: var(--pos-accent);">
                Áp dụng lot đã chọn
            </button>
        </div>
    </div>
</div>

<div id="tgsStockExcelModal" class="hidden fixed inset-0 z-50 bg-black/40 px-4 py-8">
    <div class="mx-auto max-w-2xl bg-white rounded-2xl shadow-2xl overflow-hidden">
        <div class="px-5 py-4 border-b border-gray-200 flex items-center justify-between">
            <div>
                <h3 class="text-base font-semibold text-gray-900">Nhập sản phẩm từ Excel</h3>
                <p class="text-xs text-gray-500 mt-1">Thứ tự cột: SKU, tên hàng, phân kho, số lượng, đơn vị, mã lô, HSD, ghi chú.</p>
            </div>
            <button type="button" id="tgsStockExcelClose" class="text-gray-500 hover:text-gray-700">Đóng</button>
        </div>
        <div class="p-5 space-y-4">
            <input id="tgsStockExcelFile" type="file" accept=".xlsx,.xls,.csv" class="block w-full text-sm">
            <div id="tgsStockExcelSummary" class="hidden rounded-lg border border-gray-200 bg-gray-50 px-4 py-3 text-sm text-gray-700"></div>
            <div id="tgsStockExcelMissing" class="hidden rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900"></div>
        </div>
        <div class="px-5 py-4 border-t border-gray-200 flex items-center justify-between">
            <button type="button" id="tgsStockExcelCreateMissingBtn" class="px-4 py-2 rounded-lg border border-gray-300 text-sm font-medium bg-white text-gray-700 hover:bg-gray-50 hidden">
                Tạo nhanh SKU thiếu
            </button>
            <button type="button" id="tgsStockExcelApplyBtn" class="px-4 py-2 rounded-lg text-white text-sm font-medium" style="background-color: var(--pos-accent);">
                Đổ vào phiếu
            </button>
        </div>
    </div>
</div>

<?php if ($mode === 'stock_in'): ?>
<div id="tgsStockPurchaseModal" class="hidden fixed inset-0 z-50 bg-black/40 px-4 py-8">
    <div class="mx-auto max-w-4xl bg-white rounded-2xl shadow-2xl overflow-hidden">
        <div class="px-5 py-4 border-b border-gray-200 flex items-center justify-between">
            <div>
                <h3 class="text-base font-semibold text-gray-900">Chọn phiếu mua để fill sản phẩm</h3>
                <p class="text-xs text-gray-500 mt-1">Phiếu mua chỉ dùng để copy dòng sản phẩm sang màn nhập kho POS.</p>
            </div>
            <button type="button" id="tgsStockPurchaseClose" class="text-gray-500 hover:text-gray-700">Đóng</button>
        </div>
        <div class="p-5 space-y-4">
            <div class="flex gap-2">
                <input id="tgsStockPurchaseSearch" type="text" class="flex-1 border border-gray-200 rounded-lg px-3 py-2 text-sm" placeholder="Tìm mã phiếu, NCC, mã chứng từ...">
                <button id="tgsStockPurchaseSearchBtn" type="button" class="px-4 py-2 rounded-lg border border-gray-300 text-sm font-medium bg-white text-gray-700 hover:bg-gray-50">
                    Tìm
                </button>
            </div>
            <div id="tgsStockPurchaseList" class="max-h-[56vh] overflow-y-auto border border-gray-200 rounded-xl"></div>
        </div>
    </div>
</div>
<?php endif; ?>

<div class="mobile-menu-overlay" id="mobile-menu-overlay" onclick="closeMobileMenu()"></div>

<style>
.pos-table-scroll-frame { max-height: min(62vh, 720px); overflow: auto; }
.pos-table-sticky-head thead tr:first-child th { position: sticky; top: 0; z-index: 20; background: #fff; }
.mobile-menu-overlay { display: none; position: fixed; inset: 0; background: rgba(0, 0, 0, 0.5); z-index: 40; }
.mobile-menu-overlay.active { display: block; }
@media (max-width: 1024px) {
    .sidebar-panel { position: fixed !important; left: 0; top: 0; height: 100vh; transform: translateX(-100%); transition: transform 0.3s ease; z-index: 50; }
    .sidebar-panel.open { transform: translateX(0); }
}
</style>

<script src="https://cdnjs.cloudflare.com/ajax/libs/xlsx/0.18.5/xlsx.full.min.js"></script>
<script src="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/js/pos-stock-entry.js'); ?>?ver=<?php echo filemtime(TMDPOS_PLUGIN_PATH . 'assets/js/pos-stock-entry.js'); ?>"></script>
<script>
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
