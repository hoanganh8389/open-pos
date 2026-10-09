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
            ['key' => 'dvt', 'label' => 'ĐVT CB'],
        ],
        'totals' => ['ton_dau', 'nhap', 'nhap_lai', 'nhap_nb', 'xuat_nb', 'xuat_ban', 'xuat_tra', 'xuat_dc', 'dc_signed', 'khac', 'ton_cuoi'],
    ],
    'cskh' => [
        'title' => 'Sổ chăm sóc khách hàng', 'action' => 'tgs_pos_cskh_report', 'count' => 'khách hàng', 'order_details' => true,
        'columns' => [
            ['key' => 'pbh', 'label' => 'Phiếu bán hàng'], ['key' => 'ma_htsoft', 'label' => 'Mã HTsoft'],
            ['key' => 'ngay', 'label' => 'Ngày'],
            ['key' => 'sku', 'label' => 'Mã hàng'], ['key' => 'ten', 'label' => 'Tên hàng'],
            ['key' => 'qty', 'label' => 'Số lượng', 'number' => true], ['key' => 'dvt', 'label' => 'ĐVT CB'],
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
            ['key' => 'ma_htsoft', 'label' => 'Mã HTsoft'],
            ['key' => 'ly_do', 'label' => 'Lý do'], ['key' => 'tra_lai', 'label' => 'Trả lại'],
            ['key' => 'qty', 'label' => 'SL ĐVT CB', 'number' => true], ['key' => 'dvt_cb', 'label' => 'ĐVT CB'],
            ['key' => 'gia', 'label' => 'ĐG CB', 'money' => true],
            ['key' => 'gia_dvt', 'label' => 'ĐG MR', 'money' => true], ['key' => 'ck', 'label' => 'Chiết khấu', 'money' => true],
            ['key' => 'tien', 'label' => 'Thành tiền', 'money' => true], ['key' => 'doanh_thu', 'label' => 'Doanh thu', 'money' => true],
            ['key' => 'thue', 'label' => 'Thuế', 'money' => true], ['key' => 'truoc_thue', 'label' => 'Trước thuế', 'money' => true],
            ['key' => 'gia_von', 'label' => 'Giá vốn', 'money' => true], ['key' => 'nv_ten', 'label' => 'Nhân viên'],
            ['key' => 'nv_ma', 'label' => 'Mã NV'], ['key' => 'kh_ten', 'label' => 'Khách hàng'], ['key' => 'kh_ma', 'label' => 'Mã KH'],
            ['key' => 'kh_dt', 'label' => 'Điện thoại'], ['key' => 'dvt', 'label' => 'ĐVT MR'], ['key' => 'sl_dvmr', 'label' => 'SL ĐVT MR', 'number' => true],
            ['key' => 'httt', 'label' => 'Thanh toán'], ['key' => 'so_lo', 'label' => 'Số lô'], ['key' => 'exp', 'label' => 'Hạn dùng'],
            ['key' => 'kenh', 'label' => 'Kênh'], ['key' => 'ghi_chu', 'label' => 'Ghi chú'],
        ],
        'totals' => ['qty', 'tien', 'doanh_thu', 'thue', 'truoc_thue'],
    ],
    'sales_summary' => [
        'title' => 'Tổng hợp bán hàng', 'action' => 'tgs_pos_sales_summary_report', 'count' => 'phiếu', 'kind' => true, 'order_details' => true,
        'columns' => [
            ['key' => 'pbh', 'label' => 'Phiếu bán hàng'], ['key' => 'ma_htsoft', 'label' => 'Mã HTsoft'],
            ['key' => 'ngay', 'label' => 'Ngày'], ['key' => 'ly_do', 'label' => 'Lý do'],
            ['key' => 'tra_lai', 'label' => 'Trả lại'], ['key' => 'km_thu_cong', 'label' => 'Thêm quà thủ công'],
            ['key' => 'kh_ma', 'label' => 'Mã KH'], ['key' => 'kh_ten', 'label' => 'Khách hàng'],
            ['key' => 'kh_dt', 'label' => 'Điện thoại'], ['key' => 'nv_ten', 'label' => 'Nhân viên'], ['key' => 'nv_ma', 'label' => 'Mã NV'],
            ['key' => 'httt', 'label' => 'Thanh toán'], ['key' => 'tong', 'label' => 'Tổng tiền', 'money' => true],
            ['key' => 'doanh_thu', 'label' => 'Doanh thu', 'money' => true], ['key' => 'da_tra', 'label' => 'Đã trả', 'money' => true],
            ['key' => 'con_no', 'label' => 'Còn nợ', 'money' => true], ['key' => 'kenh', 'label' => 'Kênh'], ['key' => 'ghi_chu', 'label' => 'Ghi chú'],
        ],
        'totals' => ['tong', 'doanh_thu', 'da_tra', 'con_no'],
    ],
];
$config = $report_config[$report_type] ?? $report_config['cskh'];
$is_ledger = ($report_type === 'ledger');
$is_cskh = ($report_type === 'cskh');
$is_sales = ($report_type === 'sales');
$is_sales_summary = ($report_type === 'sales_summary');
$uses_compact_sidebar = ($is_ledger || $is_cskh || $is_sales || $is_sales_summary);
$uses_neutral_sidebar = ($is_cskh || $is_sales || $is_sales_summary);
$report_branches = [];
$current_branch_label = '';
$current_blog_id = (int) get_current_blog_id();
if ($is_sales || $is_sales_summary) {
    $branch_ids = array_map('intval', array_keys((array) get_blogs_of_user(get_current_user_id())));
    if (class_exists('TGS_POS_Site_Permission')) {
        $permission_manager = TGS_POS_Site_Permission::get_instance();
        if ($permission_manager && method_exists($permission_manager, 'get_user_allowed_sites')) {
            $branch_ids = array_merge($branch_ids, $permission_manager->get_user_allowed_sites(get_current_user_id()));
        }
    }
    $branch_ids[] = $current_blog_id;
    $branch_ids = array_values(array_unique(array_filter($branch_ids)));
    if (class_exists('TGS_POS_Internal_Transfer_Service')) {
        $report_branches = TGS_POS_Internal_Transfer_Service::get_sites_info($branch_ids);
    }
    foreach ($branch_ids as $branch_id) {
        if (isset($report_branches[$branch_id])) continue;
        $details = get_blog_details($branch_id);
        $report_branches[$branch_id] = [
            'blog_id' => $branch_id,
            'code' => '',
            'name' => $details && !empty($details->blogname) ? $details->blogname : ('Chi nhánh #' . $branch_id),
        ];
    }
    uasort($report_branches, static function ($left, $right) use ($current_blog_id) {
        $left_is_current = (int) ($left['blog_id'] ?? 0) === $current_blog_id;
        $right_is_current = (int) ($right['blog_id'] ?? 0) === $current_blog_id;
        if ($left_is_current !== $right_is_current) {
            return $left_is_current ? -1 : 1;
        }
        return strnatcasecmp((string) ($left['code'] ?? ''), (string) ($right['code'] ?? ''));
    });
    foreach ($report_branches as $current_branch) {
        if ((int) ($current_branch['blog_id'] ?? 0) !== $current_blog_id) continue;
        $current_branch_code = trim((string) ($current_branch['code'] ?? ''));
        $current_branch_name = trim((string) ($current_branch['name'] ?? ''));
        $current_branch_label = trim(($current_branch_code !== '' ? $current_branch_code . ' - ' : '') . $current_branch_name);
        break;
    }
}
$config['columns'] = array_values(array_filter($config['columns'], static function ($column) {
    return ($column['key'] ?? '') !== 'kh_ma';
}));
include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-layout-common.php';
tgs_pos_layout_header($config['title'], $report_type);
?>
<style>#pos-bctk-search-btn { display: none !important; }</style>
<main class="pos-page-shell pos-report-layout pos-bctk-report flex-1 overflow-y-auto p-2 md:p-3<?php echo $uses_compact_sidebar ? ' is-density-compact' : ''; ?><?php echo $uses_neutral_sidebar ? ' is-neutral-sidebar' : ''; ?>" data-report-type="<?php echo esc_attr($report_type); ?>">
    <?php if (!$uses_compact_sidebar) : ?>
        <div class="pos-page-topbar">
            <div class="pos-page-title-wrap"><h1 class="pos-page-title"><?php echo esc_html($config['title']); ?></h1></div>
            <div class="pos-page-topbar-actions">
                <div class="pos-table-tools" data-pos-excel-tools="1" data-table-id="pos-bctk-table" data-export-filename="<?php echo esc_attr($report_type); ?>">
                    <button type="button" class="pos-btn pos-btn-sm pos-btn-primary pos-excel-export-btn">Xuất Excel</button>
                </div>
                <?php if ($is_sales) : ?>
                <button id="pos-bctk-reconcile" type="button" class="pos-btn pos-btn-sm pos-btn-secondary" title="Đối soát Trước thuế theo số phiếu với file Excel HTsoft">🔎 Trợ giúp đối soát</button>
                <?php endif; ?>
                <button id="pos-bctk-refresh" type="button" class="pos-btn pos-btn-sm pos-btn-secondary">Làm mới</button>
            </div>
        </div>
    <?php endif; ?>
    <?php if ($uses_compact_sidebar) : ?><div class="pos-ledger-workspace"><?php endif; ?>
    <section class="pos-page-card pos-filter-panel pos-report-filter-card" data-report-region="filters" data-pos-date-filter-card="1" data-start-id="pos-bctk-from" data-end-id="pos-bctk-to" data-reset-id="pos-bctk-reset">
        <?php if ($uses_compact_sidebar) : ?>
            <div class="pos-ledger-filter-title pos-report-filter-heading">
                <span>Tiêu chí tìm kiếm</span>
                <button type="button" data-bctk-filter-toggle aria-expanded="true" title="Thu gọn tiêu chí tìm kiếm">&#8249;</button>
            </div>
        <?php endif; ?>
        <div class="pos-filter-grid<?php echo !empty($config['kind']) ? ' has-extra' : ''; ?>">
            <label class="pos-filter-label">
                <span class="pos-filter-label-text">Từ ngày</span>
                <input id="pos-bctk-from" type="date" class="pos-filter-input" data-date-locale="vi" lang="vi">
            </label>
            <label class="pos-filter-label">
                <span class="pos-filter-label-text">Đến ngày</span>
                <input id="pos-bctk-to" type="date" class="pos-filter-input" data-date-locale="vi" lang="vi">
            </label>
            <?php if (!empty($config['kind'])) : ?>
                <label class="pos-filter-label pos-report-kind-filter">
                    <span class="pos-filter-label-text">Loại báo cáo</span>
                    <select id="pos-bctk-kind" class="pos-filter-input"><option value="sale">Bán hàng</option><option value="return">Trả hàng</option><option value="all">Tất cả</option></select>
                </label>
            <?php endif; ?>
            <?php if ($is_sales || $is_sales_summary) : ?>
                <div class="pos-report-branch-filter pos-htsoft-site-picker">
                    <select id="pos-bctk-branch" class="hidden" aria-hidden="true" tabindex="-1">
                        <?php foreach ($report_branches as $branch) :
                            $branch_id = (int) ($branch['blog_id'] ?? 0);
                            $branch_code = trim((string) ($branch['code'] ?? ''));
                            $branch_name = trim((string) ($branch['name'] ?? ''));
                            $branch_label = trim(($branch_code !== '' ? $branch_code . ' - ' : '') . $branch_name);
                        ?>
                            <option value="<?php echo esc_attr($branch_id); ?>"
                                <?php selected($branch_id, $current_blog_id); ?>
                                <?php disabled($branch_id !== $current_blog_id); ?>><?php echo esc_html($branch_label); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <div class="pos-htsoft-picker-block">
                        <div class="pos-htsoft-picker-head"><strong>Chi nhánh</strong><span id="pos-bctk-branch-selected"><?php echo esc_html($current_branch_label); ?></span></div>
                        <div class="pos-htsoft-picker-search">
                            <input type="search" id="pos-bctk-branch-search" placeholder="Tìm mã, tên chi nhánh..." autocomplete="off">
                        </div>
                        <div class="pos-htsoft-picker-list">
                            <?php foreach ($report_branches as $branch) :
                                $branch_id = (int) ($branch['blog_id'] ?? 0);
                                $branch_code = trim((string) ($branch['code'] ?? ''));
                                $branch_name = trim((string) ($branch['name'] ?? ''));
                                $branch_label = trim(($branch_code !== '' ? $branch_code . ' - ' : '') . $branch_name);
                            ?>
                                <?php $is_current_branch = $branch_id === $current_blog_id; ?>
                                <label class="pos-htsoft-picker-row<?php echo $is_current_branch ? ' is-current' : ' is-disabled'; ?>"
                                    data-branch-search="<?php echo esc_attr($branch_label); ?>"
                                    <?php if (!$is_current_branch) : ?>title="Chỉ được xem dữ liệu của chi nhánh hiện tại"<?php endif; ?>>
                                    <span><?php echo esc_html($branch_label); ?></span>
                                    <input type="radio" name="pos-bctk-branch-choice" value="<?php echo esc_attr($branch_id); ?>"
                                        data-branch-code="<?php echo esc_attr($branch_code !== '' ? $branch_code : $branch_id); ?>"
                                        data-branch-name="<?php echo esc_attr($branch_name); ?>"
                                        data-branch-label="<?php echo esc_attr($branch_label); ?>"
                                        <?php checked($is_current_branch); ?>
                                        <?php disabled(!$is_current_branch); ?>
                                        aria-label="<?php echo esc_attr($branch_label); ?>">
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
            <button id="pos-bctk-apply" type="button" class="pos-btn pos-btn-primary" data-report-action="apply" data-action-role="primary"><?php echo ($is_sales || $is_sales_summary) ? 'Tìm kiếm' : 'L&#7885;c'; ?></button>
            <?php if (!$is_sales && !$is_sales_summary) : ?>
                <button id="pos-bctk-reset" type="button" class="pos-btn pos-btn-secondary pos-today-btn" data-report-action="preset" data-action-role="preset">
                    <span class="pos-today-btn__label">H&#244;m nay</span>
                    <span class="pos-today-btn__state">&#8226; &#272;&#227; ch&#7885;n</span>
                </button>
                <label class="<?php echo $uses_compact_sidebar ? '' : 'hidden '; ?>pos-filter-label pos-report-filter-search">
                    <span class="pos-filter-label-text">Tìm kiếm</span>
                    <input id="pos-bctk-search" type="search" class="pos-filter-input" placeholder="<?php echo $is_ledger ? 'Mã hàng, tên hàng...' : 'Mã phiếu, mã hàng, khách hàng...'; ?>">
                </label>
            <?php endif; ?>
            <button id="pos-bctk-search-btn" type="button" class="pos-btn pos-btn-primary">Tìm kiếm</button>
        </div>
        <?php if ($is_ledger) : ?>
            <div class="pos-ledger-current-store">
                <span>Kho đang xem</span>
                <strong><?php echo esc_html((trim((string) get_option('tgs_shop_name', '')) !== '') ? get_option('tgs_shop_name') : get_bloginfo('name')); ?></strong>
            </div>
        <?php endif; ?>
        <?php if ($uses_compact_sidebar) : ?>
            <div class="pos-ledger-actions pos-report-actions" data-report-region="actions">
                <div class="pos-table-tools" data-action-role="export" data-pos-excel-tools="1" data-table-id="pos-bctk-table" data-export-filename="<?php echo esc_attr($report_type); ?>">
                    <button type="button" class="pos-btn pos-btn-sm pos-btn-primary pos-excel-export-btn" data-report-action="export" data-action-role="export">Xuất Excel</button>
                </div>
                <?php if ($is_sales) : ?>
                <button id="pos-bctk-reconcile" type="button" class="pos-btn pos-btn-sm pos-btn-secondary" data-report-action="reconcile" data-action-role="business" title="Đối soát Trước thuế theo số phiếu với file Excel HTsoft">🔎 Trợ giúp đối soát</button>
                <?php endif; ?>
                <button id="pos-bctk-refresh" type="button" class="pos-btn pos-btn-sm pos-btn-secondary" data-report-action="refresh" data-action-role="utility">Làm mới</button>
            </div>
        <?php endif; ?>
    </section>
    <section class="pos-bctk-table-card mt-2 overflow-hidden rounded-xl border border-slate-300 bg-white shadow-sm">
        <div class="pos-bctk-table-wrap overflow-auto">
            <table id="pos-bctk-table" class="w-full text-sm" data-excel-server="true"<?php echo $is_ledger ? ' data-grid-schema="ledger-compact-4"' : ($is_cskh ? ' data-grid-schema="cskh-compact-1"' : ($is_sales ? ' data-grid-schema="sales-compact-3"' : ($is_sales_summary ? ' data-grid-schema="sales-summary-compact-1"' : ''))); ?>>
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
                            <th class="px-2 py-1 pos-bctk-head-<?php echo esc_attr($column['key']); ?>" data-bctk-key="<?php echo esc_attr($column['key']); ?>"
                                <?php echo ($is_ledger && $column['key'] === 'sku') ? 'data-grid-type="code"' : ''; ?>
                                <?php echo ($uses_compact_sidebar && $column['key'] === 'ten') ? 'data-grid-grow="1"' : ''; ?>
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
        <?php if ($is_ledger) : ?>
            <div class="pos-ledger-legend" aria-label="Chú giải màu cột">
                <span><i class="is-ton-dau"></i>Tồn đầu</span>
                <span><i class="is-nhap"></i>Nhập</span>
                <span><i class="is-nhap-lai"></i>Nhập lại</span>
                <span><i class="is-nhap-nb"></i>Nhập nội bộ</span>
                <span><i class="is-xuat-nb"></i>Xuất nội bộ</span>
                <span><i class="is-xuat-ban"></i>Xuất bán</span>
                <span><i class="is-xuat-tra"></i>Xuất trả</span>
                <span><i class="is-xuat-dc"></i>Xuất điều chỉnh</span>
                <span><i class="is-ton-cuoi"></i>Tồn cuối</span>
            </div>
        <?php endif; ?>
    </section>
    <?php if ($uses_compact_sidebar) : ?></div><?php endif; ?>
</main>
<?php if (!empty($config['order_details'])) : ?>
    <?php
    // Các báo cáo có thể mở phiếu bán đều dùng chung giao diện hai khung:
    // hóa đơn bên trái và dữ liệu chi tiết phiếu bên phải.
    $tgs_order_detail_dual = ($is_sales || $is_sales_summary || $is_cskh);
    include TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-order-detail-modal.php';
    unset($tgs_order_detail_dual);
    // Modal hoàn dùng chung với màn Đơn hàng — xem đầu file partial
    include TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-return-modal.php';
    ?>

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

    <?php $receipt_template_path = TMDPOS_PLUGIN_PATH . 'assets/js/pos-receipt-template.js'; ?>
    <script src="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/js/pos-receipt-template.js'); ?>?ver=<?php echo esc_attr(file_exists($receipt_template_path) ? filemtime($receipt_template_path) : '1'); ?>"></script>
<?php endif; ?>

<?php if ($is_sales) : ?>
<!-- TRỢ GIÚP ĐỐI SOÁT: nhập file Excel HTsoft (số phiếu + trước thuế) → so với BTsoft theo từng số phiếu.
     Phát hiện: lệch tiền, phiếu chỉ có ở BTsoft (HTsoft thiếu), phiếu chỉ có ở HTsoft (BTsoft thiếu). -->
<div id="pos-recon-modal" class="fixed inset-0 z-50 hidden items-center justify-center p-4" role="dialog" aria-modal="true">
    <button type="button" class="fixed inset-0 bg-black bg-opacity-50" data-recon-close aria-label="Đóng"></button>
    <div class="relative flex w-full max-w-4xl max-h-[90vh] flex-col overflow-hidden rounded-xl border border-slate-300 bg-white shadow-2xl">
        <div class="flex items-center justify-between border-b border-slate-300 bg-slate-50 px-5 py-3">
            <div>
                <h3 class="text-base font-bold text-slate-900">🔎 Trợ giúp đối soát Trước thuế (BTsoft ↔ HTsoft)</h3>
                <p class="text-xs text-slate-500">So <b>tổng "Trước thuế" theo từng số phiếu</b> giữa báo cáo BTsoft (đang xem) và file Excel HTsoft.</p>
            </div>
            <button type="button" class="pos-btn pos-btn-secondary pos-btn-sm" data-recon-close>Đóng</button>
        </div>
        <div class="border-b border-slate-200 px-5 py-3 space-y-2">
            <div class="flex flex-wrap items-center gap-2 text-sm">
                <label class="font-medium text-slate-700">1. Chọn file Excel HTsoft:</label>
                <input id="pos-recon-file" type="file" accept=".xlsx,.xls" class="text-sm">
            </div>
            <div id="pos-recon-map" class="flex flex-wrap items-center gap-3 text-sm hidden">
                <div class="flex items-center gap-1">
                    <label class="text-slate-700">Tab (sheet):</label>
                    <select id="pos-recon-sheet" class="pos-filter-input"></select>
                </div>
                <div class="flex items-center gap-1">
                    <label class="text-slate-700">Cột Số phiếu:</label>
                    <select id="pos-recon-col-code" class="pos-filter-input"></select>
                </div>
                <div class="flex items-center gap-1">
                    <label class="text-slate-700">Cột Trước thuế:</label>
                    <select id="pos-recon-col-amt" class="pos-filter-input"></select>
                </div>
                <button type="button" id="pos-recon-run" class="pos-btn pos-btn-primary pos-btn-sm">Đối soát</button>
            </div>
            <div id="pos-recon-summary" class="text-sm text-slate-600 hidden"></div>
        </div>
        <div id="pos-recon-result" class="flex-1 overflow-auto px-5 py-3 text-sm"></div>
    </div>
</div>
<?php endif; ?>
<script type="application/json" id="pos-bctk-config"><?php echo wp_json_encode([
    'reportType' => $report_type,
    'action' => $config['action'],
    'columns' => $config['columns'],
    'totals' => $config['totals'],
    'count' => $config['count'],
    'orderDetails' => !empty($config['order_details']),
    // Drill-down: ở "Sổ kho theo mặt hàng" bấm 1 dòng -> mở Thẻ kho chi tiết đã điền sẵn mã.
    'stockCardUrl' => ($report_type === 'ledger') ? home_url('pos-stock-card') : '',
    'blogId' => get_current_blog_id(),
    'currentBlogId' => get_current_blog_id(),
    'store' => [
        'name' => (trim((string) get_option('tgs_shop_name', '')) !== '') ? get_option('tgs_shop_name') : get_bloginfo('name'),
        'logo' => get_option('tgs_shop_logo', ''),
        'defaultLogo' => TMDPOS_PLUGIN_URL . 'assets/images/logo.webp',
        'phone' => get_option('tgs_shop_phone', '1900636605'),
        'website' => get_option('tgs_shop_website', 'www.thegioisua.com'),
        'address' => get_option('tgs_shop_address', ''),
        'hours' => get_option('tgs_shop_hours', '7h - 21h30'),
    ],
]); ?></script>
<?php tgs_pos_layout_footer(); ?>
