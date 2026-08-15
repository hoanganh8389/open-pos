<?php
defined('ABSPATH') || exit;

$report_type = $report_type ?? 'cskh';
$report_config = [
    'ledger' => [
        'title' => 'Sổ kho theo mặt hàng', 'action' => 'tgs_pos_stock_ledger_report', 'count' => 'mặt hàng',
        'columns' => [
            ['key' => 'sku', 'label' => 'Mã hàng'], ['key' => 'ten', 'label' => 'Tên hàng'],
            ['key' => 'ton_dau', 'label' => 'Tồn đầu', 'number' => true],
            ['key' => 'nhap', 'label' => 'Nhập', 'number' => true],
            ['key' => 'nhap_lai', 'label' => 'Nhập lại', 'number' => true],
            ['key' => 'nhap_nb', 'label' => 'Nhập nội bộ', 'number' => true],
            ['key' => 'xuat_nb', 'label' => 'Xuất nội bộ', 'number' => true],
            ['key' => 'xuat_ban', 'label' => 'Xuất bán', 'number' => true],
            ['key' => 'xuat_tra', 'label' => 'Xuất trả', 'number' => true],
            ['key' => 'xuat_dc', 'label' => 'Xuất điều chỉnh', 'number' => true],
            ['key' => 'dc_signed', 'label' => 'SL điều chỉnh (±)', 'number' => true],
            ['key' => 'khac', 'label' => 'Khác', 'number' => true],
            ['key' => 'ton_cuoi', 'label' => 'Tồn cuối', 'number' => true],
            ['key' => 'dvt', 'label' => 'ĐVT'],
        ],
        'totals' => ['ton_dau', 'nhap', 'nhap_lai', 'nhap_nb', 'xuat_nb', 'xuat_ban', 'xuat_tra', 'xuat_dc', 'dc_signed', 'khac', 'ton_cuoi'],
    ],
    'cskh' => [
        'title' => 'Sổ chăm sóc khách hàng', 'action' => 'tgs_pos_cskh_report', 'count' => 'khách hàng', 'order_details' => true,
        'columns' => [
            ['key' => 'pbh', 'label' => 'Phiếu bán hàng'], ['key' => 'ngay', 'label' => 'Ngày'],
            ['key' => 'sku', 'label' => 'Mã hàng'], ['key' => 'ten', 'label' => 'Tên hàng'],
            ['key' => 'qty', 'label' => 'Số lượng', 'number' => true], ['key' => 'dvt', 'label' => 'ĐVT'],
            ['key' => 'kh_ma', 'label' => 'Mã KH'], ['key' => 'kh_ten', 'label' => 'Tên khách hàng'],
            ['key' => 'kh_dt', 'label' => 'Điện thoại'], ['key' => 'kh_dchi', 'label' => 'Địa chỉ'],
            ['key' => 'kh_ns', 'label' => 'Ngày sinh'], ['key' => 'ghi_chu', 'label' => 'Ghi chú'],
        ],
        'totals' => ['qty'],
    ],
    'sales' => [
        'title' => 'Báo cáo bán hàng', 'action' => 'tgs_pos_sales_report', 'count' => 'dòng hàng', 'kind' => true, 'order_details' => true,
        'columns' => [
            ['key' => 'sku', 'label' => 'Mã hàng'], ['key' => 'ten', 'label' => 'Tên hàng'],
            ['key' => 'nhom', 'label' => 'Nhóm'], ['key' => 'ngay', 'label' => 'Ngày'], ['key' => 'pbh', 'label' => 'Phiếu'],
            ['key' => 'ly_do', 'label' => 'Lý do'], ['key' => 'tra_lai', 'label' => 'Trả lại'],
            ['key' => 'qty', 'label' => 'SL', 'number' => true], ['key' => 'gia', 'label' => 'Đơn giá', 'money' => true],
            ['key' => 'gia_dvt', 'label' => 'Giá ĐVT', 'money' => true], ['key' => 'ck', 'label' => 'Chiết khấu', 'money' => true],
            ['key' => 'tien', 'label' => 'Thành tiền', 'money' => true], ['key' => 'doanh_thu', 'label' => 'Doanh thu', 'money' => true],
            ['key' => 'thue', 'label' => 'Thuế', 'money' => true], ['key' => 'truoc_thue', 'label' => 'Trước thuế', 'money' => true],
            ['key' => 'gia_von', 'label' => 'Giá vốn', 'money' => true], ['key' => 'nv_ten', 'label' => 'Nhân viên'],
            ['key' => 'nv_ma', 'label' => 'Mã NV'], ['key' => 'kh_ten', 'label' => 'Khách hàng'], ['key' => 'kh_ma', 'label' => 'Mã KH'],
            ['key' => 'kh_dt', 'label' => 'Điện thoại'], ['key' => 'dvt', 'label' => 'ĐVT'], ['key' => 'sl_dvmr', 'label' => 'SL ĐVT', 'number' => true],
            ['key' => 'httt', 'label' => 'Thanh toán'], ['key' => 'so_lo', 'label' => 'Số lô'], ['key' => 'exp', 'label' => 'Hạn dùng'],
            ['key' => 'kenh', 'label' => 'Kênh'], ['key' => 'ghi_chu', 'label' => 'Ghi chú'],
        ],
        'totals' => ['qty', 'tien', 'doanh_thu', 'thue', 'truoc_thue'],
    ],
    'sales_summary' => [
        'title' => 'Tổng hợp bán hàng', 'action' => 'tgs_pos_sales_summary_report', 'count' => 'phiếu', 'kind' => true, 'order_details' => true,
        'columns' => [
            ['key' => 'pbh', 'label' => 'Phiếu bán hàng'], ['key' => 'ngay', 'label' => 'Ngày'], ['key' => 'ly_do', 'label' => 'Lý do'],
            ['key' => 'tra_lai', 'label' => 'Trả lại'], ['key' => 'kh_ma', 'label' => 'Mã KH'], ['key' => 'kh_ten', 'label' => 'Khách hàng'],
            ['key' => 'kh_dt', 'label' => 'Điện thoại'], ['key' => 'nv_ten', 'label' => 'Nhân viên'], ['key' => 'nv_ma', 'label' => 'Mã NV'],
            ['key' => 'httt', 'label' => 'Thanh toán'], ['key' => 'tong', 'label' => 'Tổng tiền', 'money' => true],
            ['key' => 'doanh_thu', 'label' => 'Doanh thu', 'money' => true], ['key' => 'da_tra', 'label' => 'Đã trả', 'money' => true],
            ['key' => 'con_no', 'label' => 'Còn nợ', 'money' => true], ['key' => 'kenh', 'label' => 'Kênh'], ['key' => 'ghi_chu', 'label' => 'Ghi chú'],
        ],
        'totals' => ['tong', 'doanh_thu', 'da_tra', 'con_no'],
    ],
];
$config = $report_config[$report_type] ?? $report_config['cskh'];
$config['columns'] = array_values(array_filter($config['columns'], static function ($column) {
    return ($column['key'] ?? '') !== 'kh_ma';
}));
include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-layout-common.php';
tgs_pos_layout_header($config['title'], $report_type);
?>
<main class="pos-bctk-report flex-1 overflow-y-auto p-2 md:p-3" data-report-type="<?php echo esc_attr($report_type); ?>">
    <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
        <h1 class="text-xl font-bold text-slate-900"><?php echo esc_html($config['title']); ?></h1>
        <div class="flex items-center gap-2">
            <div class="pos-table-tools" data-pos-excel-tools="1" data-table-id="pos-bctk-table" data-export-filename="<?php echo esc_attr($report_type); ?>">
                <button type="button" class="pos-btn pos-btn-sm pos-btn-primary pos-excel-export-btn">Xuất Excel</button>
            </div>
            <button id="pos-bctk-refresh" type="button" class="pos-btn pos-btn-sm border border-blue-600 bg-white text-blue-600 hover:bg-blue-50">Làm mới</button>
        </div>
    </div>
    <section class="pos-page-card pos-report-filter-card">
        <div class="pos-report-filter-grid<?php echo !empty($config['kind']) ? ' has-kind' : ''; ?>">
            <label class="pos-filter-label">
                <span class="pos-filter-label-text">Từ ngày</span>
                <input id="pos-bctk-from" type="date" class="pos-filter-input" data-date-locale="vi" lang="vi">
            </label>
            <label class="pos-filter-label">
                <span class="pos-filter-label-text">Đến ngày</span>
                <input id="pos-bctk-to" type="date" class="pos-filter-input" data-date-locale="vi" lang="vi">
            </label>
            <?php if (!empty($config['kind'])) : ?>
                <label class="pos-filter-label">
                    <span class="pos-filter-label-text">Loại báo cáo</span>
                    <select id="pos-bctk-kind" class="pos-filter-input"><option value="sale">Bán hàng</option><option value="return">Trả hàng</option><option value="all">Tất cả</option></select>
                </label>
            <?php endif; ?>
            <label class="pos-filter-label pos-report-filter-search">
                <span class="pos-filter-label-text">Tìm kiếm</span>
                <input id="pos-bctk-search" type="search" class="pos-filter-input" placeholder="Mã phiếu, mã hàng, khách hàng...">
            </label>
            <button id="pos-bctk-search-btn" type="button" class="pos-btn pos-btn-primary">Tìm kiếm</button>
        </div>
    </section>
    <section class="mt-2 overflow-hidden rounded-xl border border-slate-300 bg-white shadow-sm">
        <div class="pos-bctk-table-wrap overflow-auto">
            <table id="pos-bctk-table" class="w-full text-sm">
                <colgroup>
                    <col data-bctk-key="stt" style="width: var(--pos-bctk-col-stt);">
                    <?php foreach ($config['columns'] as $column) : ?>
                        <col data-bctk-key="<?php echo esc_attr($column['key']); ?>" style="width: var(--pos-bctk-col-<?php echo esc_attr($column['key']); ?>, var(--pos-bctk-col-default));">
                    <?php endforeach; ?>
                </colgroup>
                <thead>
                    <tr>
                        <th class="pos-bctk-stt px-2 py-1" data-bctk-key="stt" data-type="number">STT</th>
                        <?php foreach ($config['columns'] as $column) : ?>
                            <th class="px-2 py-1" data-bctk-key="<?php echo esc_attr($column['key']); ?>"
                                <?php echo !empty($column['money']) ? 'data-type="money"' : (!empty($column['number']) ? 'data-type="number"' : ''); ?>><?php echo esc_html($column['label']); ?></th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody id="pos-bctk-body">
                    <tr><td colspan="<?php echo count($config['columns']) + 1; ?>" class="px-3 py-8 text-center text-slate-500">Đang tải dữ liệu...</td></tr>
                </tbody>
                <tfoot id="pos-bctk-foot" class="hidden border-t border-slate-300 bg-slate-50 font-semibold text-slate-800"></tfoot>
            </table>
        </div>
    </section>
</main>
<?php if (!empty($config['order_details'])) : ?>
    <div id="order-detail-modal" class="fixed inset-0 z-50 hidden items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="order-detail-title">
        <button type="button" class="fixed inset-0 bg-black bg-opacity-50" data-order-detail-close aria-label="Đóng chi tiết phiếu"></button>
        <div class="relative flex w-full max-w-lg flex-col overflow-hidden rounded-xl border border-slate-300 bg-white shadow-2xl" style="max-height: 90vh;">
            <div class="flex items-center justify-between border-b border-slate-300 bg-slate-50 px-4 py-3">
                <h2 id="order-detail-title" class="text-base font-bold text-slate-900">Chi tiết phiếu bán hàng</h2>
                <button type="button" class="pos-btn pos-btn-secondary" data-order-detail-close>Đóng</button>
            </div>
            <div class="flex-1 overflow-y-auto">
                <div id="order-detail-loading" class="px-4 py-10 text-center text-slate-500">Đang tải chi tiết...</div>
                <!-- Nhắc phiếu cha ↔ phiếu tách mã Z, giống màn Đơn hàng -->
                <div id="order-detail-related"
                    class="hidden mx-4 mt-3 rounded-lg border border-purple-300 bg-purple-50 px-3 py-2 text-xs text-purple-900"></div>
                <div id="order-detail-body" class="hidden"></div>
            </div>
            <!-- Bộ nút phải GIỐNG trang Đơn hàng: cùng một tờ bill thì thao tác
                 phải như nhau, không thì nhân viên phải nhớ "trang này có nút
                 kia, trang kia không có". -->
            <div class="flex flex-wrap gap-2 border-t border-slate-300 bg-slate-50 p-4">
                <button type="button" id="reprint-btn" class="flex-1 min-w-[110px] rounded-xl bg-cyan-500 py-3 text-sm font-medium text-white hover:bg-cyan-600">In lại</button>
                <button type="button" id="mark-printed-btn" class="hidden flex-1 min-w-[110px] rounded-xl bg-amber-500 py-3 text-sm font-medium text-white hover:bg-amber-600">Đánh dấu đã in</button>
                <button type="button" id="detail-payments-btn" class="flex-1 min-w-[110px] rounded-xl bg-indigo-500 py-3 text-sm font-medium text-white hover:bg-indigo-600">Lịch sử thanh toán</button>
                <button type="button" id="detail-note-btn" class="flex-1 min-w-[110px] rounded-xl bg-slate-500 py-3 text-sm font-medium text-white hover:bg-slate-600">Ghi chú</button>
                <button type="button" id="detail-return-btn" class="flex-1 min-w-[110px] rounded-xl bg-rose-500 py-3 text-sm font-medium text-white hover:bg-rose-600">Hoàn hàng</button>
                <button type="button" class="flex-1 min-w-[110px] rounded-xl border border-slate-300 py-3 text-sm font-medium text-slate-700 hover:bg-slate-100" data-order-detail-close>Đóng</button>
            </div>
        </div>
    </div>

    <?php include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-payment-history-modal.php'; ?>

    <div id="report-order-note-modal" class="fixed inset-0 z-50 hidden items-center justify-center p-4" role="dialog" aria-modal="true">
        <button type="button" class="fixed inset-0 bg-black bg-opacity-40" data-order-note-close aria-label="Đóng ghi chú"></button>
        <div class="relative w-full max-w-md overflow-hidden rounded-xl border border-slate-300 bg-white shadow-2xl">
            <div class="flex items-center justify-between border-b border-slate-300 bg-slate-50 px-5 py-4">
                <h3 class="text-base font-bold text-slate-900">Ghi chú đơn hàng</h3>
                <button type="button" class="pos-btn pos-btn-secondary" data-order-note-close>Đóng</button>
            </div>
            <div class="px-5 py-4">
                <p class="mb-2 text-sm text-slate-500">Số HĐ: <strong id="report-order-note-code" class="text-slate-700">-</strong></p>
                <textarea id="report-order-note-input" rows="4" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" placeholder="Nhập ghi chú cho đơn này..."></textarea>
            </div>
            <div class="flex gap-3 border-t border-slate-300 bg-slate-50 px-5 py-4">
                <button type="button" id="report-order-note-cancel" class="pos-btn pos-btn-secondary flex-1" data-order-note-close>Hủy</button>
                <button type="button" id="report-order-note-save" class="pos-btn pos-btn-primary flex-1">Lưu ghi chú</button>
            </div>
        </div>
    </div>

    <div id="report-return-modal" class="fixed inset-0 z-50 hidden items-center justify-center p-4" role="dialog" aria-modal="true">
        <button type="button" class="fixed inset-0 bg-black bg-opacity-50" data-return-close aria-label="Đóng hoàn hàng"></button>
        <div class="relative flex w-full max-w-lg flex-col overflow-hidden rounded-xl border border-slate-300 bg-white shadow-2xl" style="max-height: 90vh;">
            <div class="flex items-center justify-between border-b border-slate-300 bg-slate-50 px-5 py-4">
                <div>
                    <h3 class="text-lg font-bold text-slate-900">Hoàn hàng</h3>
                    <p class="text-sm text-slate-500">Chọn sản phẩm và số lượng cần hoàn</p>
                </div>
                <button type="button" class="pos-btn pos-btn-secondary" data-return-close>Đóng</button>
            </div>
            <div id="report-return-body" class="flex-1 space-y-3 overflow-y-auto px-5 py-4"></div>
            <div id="report-return-error" class="mx-5 mb-2 hidden rounded-lg border border-rose-300 bg-rose-50 px-4 py-2 text-sm text-rose-700"></div>
            <div class="space-y-3 border-t border-slate-300 bg-slate-50 px-5 py-4">
                <div class="grid grid-cols-2 gap-3">
                    <label class="text-sm font-medium text-slate-700">Phương thức hoàn tiền
                        <select id="report-return-payment" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                            <option value="cash">Tiền mặt</option>
                            <option value="bank_transfer">Chuyển khoản</option>
                            <option value="card">Thẻ</option>
                        </select>
                    </label>
                    <label class="text-sm font-medium text-slate-700">Lý do hoàn
                        <textarea id="report-return-reason" rows="1" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" placeholder="Nhập lý do..."></textarea>
                    </label>
                </div>
                <div class="flex gap-3">
                    <button type="button" class="pos-btn pos-btn-secondary flex-1" data-return-close>Hủy</button>
                    <button type="button" id="report-return-submit" class="pos-btn pos-btn-primary flex-1" disabled>Xác nhận hoàn</button>
                </div>
            </div>
        </div>
    </div>
    <?php $receipt_template_path = TMDPOS_PLUGIN_PATH . 'assets/js/pos-receipt-template.js'; ?>
    <script src="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/js/pos-receipt-template.js'); ?>?ver=<?php echo esc_attr(file_exists($receipt_template_path) ? filemtime($receipt_template_path) : '1'); ?>"></script>
<?php endif; ?>
<script type="application/json" id="pos-bctk-config"><?php echo wp_json_encode([
    'action' => $config['action'],
    'columns' => $config['columns'],
    'totals' => $config['totals'],
    'count' => $config['count'],
    'orderDetails' => !empty($config['order_details']),
    'blogId' => get_current_blog_id(),
    'store' => [
        'name' => get_bloginfo('name'),
        'logo' => get_option('tgs_shop_logo', ''),
        'defaultLogo' => TMDPOS_PLUGIN_URL . 'assets/images/logo.webp',
        'phone' => get_option('tgs_shop_phone', '1900636605'),
        'website' => get_option('tgs_shop_website', 'www.thegioisua.com'),
        'address' => get_option('tgs_shop_address', ''),
        'hours' => get_option('tgs_shop_hours', '7h - 21h30'),
    ],
]); ?></script>
<?php tgs_pos_layout_footer(); ?>
