<?php
defined('ABSPATH') || exit;

$report_type = $report_type ?? 'cskh';
$report_config = [
    'cskh' => [
        'title' => 'Sổ chăm sóc khách hàng', 'action' => 'tgs_pos_cskh_report', 'count' => 'khách hàng',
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
        'title' => 'Báo cáo bán hàng', 'action' => 'tgs_pos_sales_report', 'count' => 'dòng hàng', 'kind' => true,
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
        'title' => 'Tổng hợp bán hàng', 'action' => 'tgs_pos_sales_summary_report', 'count' => 'phiếu', 'kind' => true,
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
include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-layout-common.php';
tgs_pos_layout_header($config['title'], $report_type);
?>
<main class="pos-bctk-report flex-1 overflow-y-auto p-2 md:p-3" data-report-type="<?php echo esc_attr($report_type); ?>">
    <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
        <h1 class="text-xl font-bold text-slate-900"><?php echo esc_html($config['title']); ?></h1>
        <button id="pos-bctk-refresh" type="button" class="rounded-lg bg-blue-600 px-3 py-1 text-sm font-semibold text-white shadow-sm hover:bg-blue-700">Làm mới</button>
    </div>
    <section class="rounded-xl border border-slate-300 bg-white p-2 shadow-sm">
        <div class="grid gap-2 md:grid-cols-[auto_auto_1fr_auto_auto] md:items-end">
            <label class="text-sm font-medium text-slate-700">Từ ngày<input id="pos-bctk-from" type="date" class="mt-1 rounded-lg border border-slate-300 px-2 py-1 text-sm"></label>
            <label class="text-sm font-medium text-slate-700">Đến ngày<input id="pos-bctk-to" type="date" class="mt-1 rounded-lg border border-slate-300 px-2 py-1 text-sm"></label>
            <?php if (!empty($config['kind'])) : ?><label class="text-sm font-medium text-slate-700">Loại báo cáo<select id="pos-bctk-kind" class="mt-1 rounded-lg border border-slate-300 px-2 py-1 text-sm"><option value="sale">Bán hàng</option><option value="return">Trả hàng</option><option value="all">Tất cả</option></select></label><?php endif; ?>
            <label class="text-sm font-medium text-slate-700">Tìm kiếm<input id="pos-bctk-search" type="search" placeholder="Mã phiếu, mã hàng, khách hàng..." class="mt-1 w-full rounded-lg border border-slate-300 px-2 py-1 text-sm"></label>
            <button id="pos-bctk-search-btn" type="button" class="rounded-lg border border-slate-300 bg-slate-50 px-3 py-1 text-sm font-semibold text-slate-700 hover:bg-slate-100">Tìm kiếm</button>
        </div>
    </section>
    <section class="mt-2 overflow-hidden rounded-xl border border-slate-300 bg-white shadow-sm">
        <div class="flex items-center justify-between border-b border-slate-300 bg-slate-50 px-2 py-1"><strong class="text-base text-slate-900"><?php echo esc_html($config['title']); ?></strong><span id="pos-bctk-count" class="text-sm text-slate-500">Chưa tải</span></div>
        <div class="overflow-x-auto"><table class="min-w-max w-full text-sm"><thead><tr><?php foreach ($config['columns'] as $column) : ?><th class="px-2 py-1"><?php echo esc_html($column['label']); ?></th><?php endforeach; ?></tr></thead><tbody id="pos-bctk-body"><tr><td colspan="<?php echo count($config['columns']); ?>" class="px-3 py-8 text-center text-slate-500">Đang tải dữ liệu...</td></tr></tbody><tfoot id="pos-bctk-foot" class="hidden border-t border-slate-300 bg-slate-50 font-semibold text-slate-800"></tfoot></table></div>
    </section>
</main>
<script type="application/json" id="pos-bctk-config"><?php echo wp_json_encode(['action' => $config['action'], 'columns' => $config['columns'], 'totals' => $config['totals'], 'count' => $config['count']]); ?></script>
<?php tgs_pos_layout_footer(); ?>
