<?php
defined('ABSPATH') || exit;
include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-layout-common.php';
$page_title = 'Báo cáo doanh số theo ngày';
tgs_pos_layout_header($page_title, 'daily_sales_report');
?>
<main id="pos-daily-sales-report" class="pos-page-shell pos-ui-normalized pos-report-layout pos-report-page pos-report-compact px-2 py-2">
    <div class="pos-report-workspace">
    <section class="pos-page-card pos-filter-panel pos-category-sales-filter" data-report-region="filters">
        <div class="pos-report-sidebar-title pos-report-filter-heading"><span>Tiêu chí tìm kiếm</span><button type="button" data-report-sidebar-toggle aria-expanded="true">&#8249;</button></div>
        <div class="pos-filter-grid pos-category-sales-filter-grid">
            <label class="pos-filter-label"><span class="pos-filter-label-text">Chọn tháng</span><select id="pos-daily-sales-month" class="pos-filter-input"></select></label>
            <label class="pos-filter-label"><span class="pos-filter-label-text">Chọn năm</span><select id="pos-daily-sales-year" class="pos-filter-input"></select></label>
            <div class="pos-category-picker pos-category-picker--inline">
                <div id="pos-daily-sales-category-toggle" class="pos-filter-input pos-category-picker__toggle" aria-expanded="true">
                    <span>Danh mục</span><span id="pos-daily-sales-category-count" class="pos-category-picker__count">Chưa chọn</span>
                    <input type="checkbox" id="pos-daily-sales-category-all" class="pos-category-picker__select-all" aria-label="Chọn hoặc bỏ chọn tất cả danh mục">
                </div>
                <div id="pos-daily-sales-category-menu" class="pos-category-picker__menu">
                    <input type="search" id="pos-daily-sales-category-search" class="pos-filter-input pos-category-picker__search" placeholder="Tìm tên danh mục..." autocomplete="off">
                    <div id="pos-daily-sales-category-tree" class="pos-category-picker__tree"><span class="text-sm text-slate-500">Đang tải danh mục...</span></div>
                </div>
            </div>
            <button type="button" id="pos-daily-sales-apply" class="pos-btn pos-btn-primary" data-report-action="apply" data-action-role="primary">Lọc theo tháng</button>
        </div>
        <div class="pos-report-sidebar-actions pos-report-actions" data-report-region="actions"><div class="pos-table-tools" data-action-role="export" data-pos-excel-tools="1" data-table-id="pos-daily-sales-table" data-export-filename="bao-cao-doanh-so-theo-ngay"><button type="button" class="pos-btn pos-btn-sm pos-btn-primary pos-excel-export-btn" data-report-action="export" data-action-role="export">Xuất Excel</button></div><button type="button" id="pos-daily-sales-refresh" class="pos-btn pos-btn-sm pos-btn-secondary" data-report-action="refresh" data-action-role="utility">Làm mới</button></div>
    </section>

    <section class="pos-page-card pos-category-sales-table-card">
        <div class="pos-table-scroll-frame">
            <table id="pos-daily-sales-table" class="pos-table pos-smart-grid min-w-full text-sm" data-pos-smart-grid="1" data-grid-schema="daily-sales-compact-1">
                <colgroup><col style="width:70px"><col style="width:160px"><col style="width:190px"><col style="width:190px"><col style="width:130px"></colgroup>
                <thead><tr><th data-grid-key="stt" data-type="number">STT</th><th data-grid-key="date" data-type="date">Ngày</th><th data-grid-key="qty" data-type="number">Số lượng</th><th data-grid-key="revenue" data-type="money">Doanh thu</th><th data-grid-key="ratio" data-type="number">Tỉ trọng</th></tr></thead>
                <tbody id="pos-daily-sales-body"><tr><td colspan="5" class="px-3 py-8 text-center text-slate-500">Đang tải dữ liệu...</td></tr></tbody>
                <tfoot id="pos-daily-sales-foot"></tfoot>
            </table>
        </div>
    </section>
    </div>
</main>
<script type="application/json" id="pos-daily-sales-config"><?php echo wp_json_encode(['ajaxUrl' => admin_url('admin-ajax.php'), 'nonce' => wp_create_nonce('tmd_pos_nonce')]); ?></script>
<?php tgs_pos_layout_footer(); ?>
