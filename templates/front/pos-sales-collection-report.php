<?php

defined('ABSPATH') || exit;

include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-layout-common.php';

$page_title = 'Báo cáo thu tiền bán hàng';
tgs_pos_layout_header($page_title, 'sales_collection_report');
$columns = [
    ['key' => 'receipt_code', 'label' => 'Số phiếu thu tiền'],
    ['key' => 'receipt_date', 'label' => 'Ngày thu tiền', 'type' => 'date'],
    ['key' => 'sale_code', 'label' => 'Số phiếu bán hàng'],
    ['key' => 'ma_htsoft', 'label' => 'Mã HTsoft'],
    ['key' => 'sale_date', 'label' => 'Ngày phiếu bán hàng', 'type' => 'date'],
    ['key' => 'sale_total', 'label' => 'Tổng tiền', 'type' => 'money'],
    ['key' => 'paid_amount', 'label' => 'Số tiền đã thanh toán', 'type' => 'money'],
    ['key' => 'customer_code', 'label' => 'Mã khách hàng'],
    ['key' => 'customer_name', 'label' => 'Tên khách hàng'],
    ['key' => 'branch_code', 'label' => 'Chi nhánh'],
    ['key' => 'bank', 'label' => 'Ngân hàng'],
    ['key' => 'payment_method', 'label' => 'Hình thức TT'],
    ['key' => 'sale_branch_code', 'label' => 'Mã CN phiếu bán'],
    ['key' => 'reason_code', 'label' => 'Lý do thu'],
    ['key' => 'receipt_note', 'label' => 'Ghi chú phiếu thu'],
    ['key' => 'receipt_type', 'label' => 'Loại phiếu'],
    ['key' => 'created_by', 'label' => 'User tạo PTT'],
];
?>
<main id="pos-sales-collection-report" class="pos-page-shell pos-ui-normalized pos-report-layout pos-report-page pos-report-compact px-2 py-2">
    <div class="pos-report-workspace">
    <section class="pos-page-card pos-filter-panel pos-report-filter-card" data-report-region="filters">
        <div class="pos-report-sidebar-title pos-report-filter-heading"><span>Tiêu chí tìm kiếm</span><button type="button" data-report-sidebar-toggle aria-expanded="true">&#8249;</button></div>
        <div class="pos-filter-grid">
            <label class="pos-filter-label">
                <span class="pos-filter-label-text">Từ ngày</span>
                <input id="pos-sales-collection-from" type="date" class="pos-filter-input" data-date-locale="vi" lang="vi">
            </label>
            <label class="pos-filter-label">
                <span class="pos-filter-label-text">Đến ngày</span>
                <input id="pos-sales-collection-to" type="date" class="pos-filter-input" data-date-locale="vi" lang="vi">
            </label>
            <button id="pos-sales-collection-apply" type="button" class="pos-btn pos-btn-primary" data-report-action="apply" data-action-role="primary">Lọc theo ngày</button>
        </div>
        <div class="pos-report-sidebar-actions pos-report-actions" data-report-region="actions">
            <div class="pos-table-tools" data-action-role="export" data-pos-excel-tools="1" data-table-id="pos-sales-collection-table" data-export-filename="bao-cao-thu-tien-ban-hang"><button type="button" class="pos-btn pos-btn-sm pos-btn-primary pos-excel-export-btn" data-report-action="export" data-action-role="export">Xuất Excel</button></div>
            <button type="button" id="pos-sales-collection-refresh" class="pos-btn pos-btn-sm pos-btn-secondary" data-report-action="refresh" data-action-role="utility">Làm mới</button>
        </div>
    </section>

    <section class="pos-page-card pos-report-table-card">
        <div class="pos-table-scroll-frame">
            <table id="pos-sales-collection-table" class="pos-table pos-smart-grid min-w-full text-sm" data-pos-smart-grid="1" data-smart-grid-filters="true" data-smart-grid-stt="true" data-grid-schema="sales-collection-compact-1" data-excel-server="true">
                <colgroup>
                    <col style="width: 70px">
                    <?php foreach ($columns as $column) : ?>
                        <col data-grid-key="<?php echo esc_attr($column['key']); ?>" style="width: <?php echo in_array($column['key'], ['receipt_note', 'receipt_type', 'customer_name'], true) ? '190px' : '145px'; ?>">
                    <?php endforeach; ?>
                </colgroup>
                <thead>
                    <tr>
                        <th data-grid-key="stt" data-type="number">STT</th>
                        <?php foreach ($columns as $column) : ?>
                            <th data-grid-key="<?php echo esc_attr($column['key']); ?>" data-label="<?php echo esc_attr($column['label']); ?>" data-type="<?php echo esc_attr($column['type'] ?? 'text'); ?>"<?php echo $column['key'] === 'customer_name' ? ' data-grid-grow="1"' : ''; ?>>
                                <?php echo esc_html($column['label']); ?>
                            </th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody id="pos-sales-collection-body">
                    <tr><td colspan="<?php echo count($columns) + 1; ?>" class="px-3 py-8 text-center text-slate-500">Đang tải dữ liệu...</td></tr>
                </tbody>
                <tfoot id="pos-sales-collection-foot"></tfoot>
            </table>
        </div>
    </section>
    </div>
</main>
<script type="application/json" id="pos-sales-collection-config"><?php echo wp_json_encode([
    'ajaxUrl' => admin_url('admin-ajax.php'),
    'nonce' => wp_create_nonce('tmd_pos_nonce'),
    'today' => current_time('Y-m-d'),
    'columns' => $columns,
]); ?></script>
<?php tgs_pos_layout_footer(); ?>
