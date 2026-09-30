<?php
defined('ABSPATH') || exit;

include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-layout-common.php';

$page_title = 'Quản lý giao dịch thanh toán';
$today = wp_date('Y-m-d');
tgs_pos_layout_header($page_title, 'vtb_transactions');
?>
<main id="pos-vtb-transactions" class="pos-page-shell pos-ui-normalized pos-report-layout pos-report-page pos-vtb-report-compact px-2 py-2">
    <section class="pos-page-card pos-filter-panel pos-vtb-filter-card" data-report-region="filters">
        <div class="pos-report-filter-heading pos-report-filter-heading--standalone"><span>Tiêu chí tìm kiếm</span></div>
        <div class="pos-filter-grid pos-vtb-filter-grid">
            <label class="pos-filter-label">
                <span class="pos-filter-label-text">Từ ngày</span>
                <input id="pos-vtb-from" type="date" class="pos-filter-input" value="<?php echo esc_attr($today); ?>" max="<?php echo esc_attr($today); ?>">
            </label>
            <label class="pos-filter-label">
                <span class="pos-filter-label-text">Đến ngày</span>
                <input id="pos-vtb-to" type="date" class="pos-filter-input" value="<?php echo esc_attr($today); ?>" max="<?php echo esc_attr($today); ?>">
            </label>
            <label class="pos-filter-label">
                <span class="pos-filter-label-text">Số dòng / trang</span>
                <select id="pos-vtb-size" class="pos-filter-input">
                    <option value="10">10</option>
                    <option value="20">20</option>
                    <option value="50" selected>50</option>
                    <option value="100">100</option>
                </select>
            </label>
            <input type="hidden" id="pos-vtb-page" value="0">
            <div class="pos-vtb-filter-actions pos-report-actions" data-report-region="actions">
                <button type="button" id="pos-vtb-search" class="pos-btn pos-btn-primary" data-report-action="apply" data-action-role="primary">Tìm kiếm</button>
                <div class="pos-table-tools" data-action-role="export" data-pos-excel-tools="1" data-table-id="pos-vtb-table" data-export-filename="giao-dich-vietinbank">
                    <button type="button" class="pos-btn pos-btn-sm pos-btn-primary pos-excel-export-btn" data-report-action="export" data-action-role="export">Xuất Excel</button>
                </div>
                <button type="button" id="pos-vtb-refresh" class="pos-btn pos-btn-sm pos-btn-secondary" data-report-action="refresh" data-action-role="utility">Làm mới</button>
            </div>
        </div>
    </section>

    <section class="pos-page-card pos-vtb-summary-card">
        <div class="flex items-center justify-between gap-2">
            <strong id="pos-vtb-summary" class="text-sm text-slate-700" role="status" aria-live="polite">Đang tải giao dịch hôm nay...</strong>
        </div>
        <nav id="pos-vtb-pagination" class="pos-vtb-pagination" hidden></nav>
    </section>

    <section class="pos-page-card pos-report-table-card pos-vtb-table-card">
        <div class="pos-table-scroll-frame">
            <table id="pos-vtb-table" class="pos-table pos-smart-grid min-w-full text-sm" data-pos-smart-grid="1" data-grid-schema="vtb-transactions-v1">
                <colgroup>
                    <col style="width:180px"><col style="width:130px"><col style="width:160px"><col style="width:200px">
                    <col style="width:170px"><col style="width:150px"><col style="width:160px"><col style="width:140px">
                    <col style="width:140px"><col style="width:280px"><col style="width:120px"><col style="width:90px">
                </colgroup>
                <thead>
                    <tr class="bg-slate-100 text-left text-slate-700">
                        <th class="px-2 py-1" data-column-key="transaction-time">Thời gian giao dịch</th>
                        <th class="px-2 py-1 text-right" data-column-key="amount">Số tiền</th>
                        <th class="px-2 py-1" data-column-key="transaction-code" data-grid-type="text">Mã giao dịch</th>
                        <th class="px-2 py-1" data-column-key="customer">Thông tin khách hàng</th>
                        <th class="px-2 py-1" data-column-key="account">Số TK / Số thẻ</th>
                        <th class="px-2 py-1" data-column-key="virtual-account">Mã định danh tài khoản</th>
                        <th class="px-2 py-1" data-column-key="branch">Tên Chi nhánh</th>
                        <th class="px-2 py-1" data-column-key="terminal">Tên Điểm bán</th>
                        <th class="px-2 py-1" data-column-key="method" data-grid-type="text">Phương thức</th>
                        <th class="px-2 py-1" data-column-key="transaction-content" data-grid-type="text">Nội dung giao dịch</th>
                        <th class="px-2 py-1 text-center" data-column-key="status">Trạng thái</th>
                        <th class="px-2 py-1 text-center" data-column-key="detail">Chi tiết</th>
                    </tr>
                </thead>
                <tbody id="pos-vtb-body">
                    <tr><td colspan="12" class="px-3 py-8 text-center text-slate-500">Đang tải dữ liệu...</td></tr>
                </tbody>
                <tfoot id="pos-vtb-foot" class="bg-slate-50 font-semibold text-slate-800"></tfoot>
            </table>
        </div>
    </section>
</main>
<script type="application/json" id="pos-vtb-config"><?php echo wp_json_encode([
    'ajaxUrl' => admin_url('admin-ajax.php'),
    'nonce'    => wp_create_nonce('tgs_pos_vtb_list_transactions'),
]); ?></script>
<?php tgs_pos_layout_footer(); ?>
