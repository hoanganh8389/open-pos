<?php
defined('ABSPATH') || exit;

include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-layout-common.php';
$page_title = 'Báo cáo bán hàng theo danh mục';
tgs_pos_layout_header($page_title, 'category_sales_report');
?>
<main id="pos-category-sales-report" class="pos-page-shell pos-ui-normalized pos-report-layout pos-report-page pos-report-compact px-2 py-2" data-category-report="1">
    <div class="pos-report-workspace">
    <section class="pos-page-card pos-filter-panel pos-category-sales-filter" data-report-region="filters">
        <div class="pos-report-sidebar-title pos-report-filter-heading"><span>Tiêu chí tìm kiếm</span><button type="button" data-report-sidebar-toggle aria-expanded="true">&#8249;</button></div>
        <div class="pos-filter-grid pos-category-sales-filter-grid">
            <label class="pos-filter-label"><span class="pos-filter-label-text">Từ ngày</span><input id="pos-category-sales-from" type="date" class="pos-filter-input"></label>
            <label class="pos-filter-label"><span class="pos-filter-label-text">Đến ngày</span><input id="pos-category-sales-to" type="date" class="pos-filter-input"></label>
            <label class="pos-filter-label pos-report-full-field"><span class="pos-filter-label-text">Kiểu hiển thị</span>
                <select id="pos-category-sales-display" class="pos-filter-input">
                    <option value="all">Hiển thị tất cả</option>
                    <option value="qty">Hiển thị số lượng</option>
                    <option value="revenue">Hiển thị doanh thu</option>
                </select>
            </label>
            <div class="pos-category-picker pos-category-picker--inline">
                <div id="pos-category-sales-category-toggle" class="pos-filter-input pos-category-picker__toggle" aria-expanded="true">
                    <span>Danh mục</span>
                    <span id="pos-category-sales-category-count" class="pos-category-picker__count">Chưa chọn</span>
                    <input type="checkbox" id="pos-category-sales-category-all" class="pos-category-picker__select-all" aria-label="Chọn hoặc bỏ chọn tất cả danh mục">
                </div>
                <div id="pos-category-sales-category-menu" class="pos-category-picker__menu">
                    <input type="search" id="pos-category-sales-category-search" class="pos-filter-input pos-category-picker__search" placeholder="Tìm tên danh mục..." autocomplete="off">
                    <div id="pos-category-sales-category-tree" class="pos-category-picker__tree"><span class="text-sm text-slate-500">Đang tải danh mục...</span></div>
                </div>
            </div>
            <button type="button" id="pos-category-sales-apply" class="pos-btn pos-btn-primary" data-report-action="apply" data-action-role="primary">Lọc theo ngày</button>
        </div>
        <div class="pos-report-sidebar-actions pos-report-actions" data-report-region="actions"><div class="pos-table-tools" data-action-role="export" data-pos-excel-tools="1" data-table-id="pos-category-sales-table" data-export-filename="bao-cao-ban-hang-theo-danh-muc"><button type="button" class="pos-btn pos-btn-sm pos-btn-primary pos-excel-export-btn" data-report-action="export" data-action-role="export">Xuất Excel</button></div><button type="button" id="pos-category-sales-refresh" class="pos-btn pos-btn-sm pos-btn-secondary" data-report-action="refresh" data-action-role="utility">Làm mới</button></div>
    </section>

    <section class="pos-page-card pos-category-sales-table-card">
        <div class="pos-table-scroll-frame">
            <table id="pos-category-sales-table" class="pos-table pos-smart-grid min-w-full text-sm" data-pos-smart-grid="1" data-grid-schema="category-sales-compact-1">
                <colgroup><col style="width:56px"><col style="width:150px"><col style="width:360px"><col class="category-col-qty" style="width:150px"><col class="category-col-revenue" style="width:190px"></colgroup>
                <thead><tr><th data-grid-key="stt" data-type="number">STT</th><th data-grid-key="sku">Mã hàng</th><th data-grid-key="ten" data-grid-grow="1">Tên hàng</th><th class="category-col-qty" data-grid-key="qty" data-type="number">Số lượng</th><th class="category-col-revenue" data-grid-key="doanh_thu" data-type="money">Doanh thu</th></tr></thead>
                <tbody id="pos-category-sales-body"><tr><td colspan="5" class="px-3 py-8 text-center text-slate-500">Đang tải dữ liệu...</td></tr></tbody>
                <tfoot id="pos-category-sales-foot"></tfoot>
            </table>
        </div>
    </section>
    </div>
</main>
<script type="application/json" id="pos-category-sales-config"><?php echo wp_json_encode(['ajaxUrl' => admin_url('admin-ajax.php'), 'nonce' => wp_create_nonce('tmd_pos_nonce')]); ?></script>
<?php tgs_pos_layout_footer(); ?>
