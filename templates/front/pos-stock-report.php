<?php

defined('ABSPATH') || exit;
include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-layout-common.php';

tgs_pos_layout_header('Tồn kho', 'stock_report');
?>
<main class="pos-stock-report flex-1 overflow-y-auto p-2 md:p-3">
    <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
        <div>
            <h1 class="text-xl font-bold text-slate-900">Tồn kho theo mặt hàng</h1>
        </div>
        <div class="flex items-center gap-2">
            <div class="pos-table-tools" data-pos-excel-tools="1" data-table-id="pos-stock-table" data-export-filename="bao-cao-ton-kho">
                <button type="button" class="pos-btn pos-btn-sm pos-btn-primary pos-excel-export-btn">Xuất Excel</button>
            </div>
            <button id="pos-stock-refresh" type="button" class="pos-btn pos-btn-sm border border-blue-600 bg-white text-blue-600 hover:bg-blue-50">Làm mới</button>
        </div>
    </div>

    <section class="pos-page-card pos-report-filter-card">
        <div class="hidden pos-report-filter-grid is-search-only">
            <label class="pos-filter-label pos-report-filter-search">
                <span class="pos-filter-label-text">Tìm mã hàng hoặc tên hàng</span>
                <input id="pos-stock-search" type="search" class="pos-filter-input" placeholder="Nhập để lọc...">
            </label>
            <button id="pos-stock-search-btn" type="button" class="pos-btn pos-btn-primary">Tìm kiếm</button>
        </div>
        <div class="pos-group-filter">
            <span class="pos-filter-label-text">Nhóm hàng (chọn được nhiều)</span>
            <div id="pos-stock-groups" class="pos-group-filter-options"></div>
        </div>
    </section>

    <section class="mt-2 overflow-hidden rounded-xl border border-slate-300 bg-white shadow-sm">
        <div class="flex items-center justify-between border-b border-slate-300 bg-slate-50 px-2 py-1">
            <strong class="text-base text-slate-900">Danh sách tồn kho</strong>
            <span id="pos-stock-count" class="text-sm text-slate-500">Chưa tải</span>
        </div>
        <div class="pos-stock-table-wrap overflow-auto">
            <table id="pos-stock-table" class="w-full text-sm">
                <colgroup>
                    <col data-stock-key="stt" style="width: var(--pos-stock-col-stt);">
                    <col data-stock-key="sku" style="width: var(--pos-stock-col-sku);">
                    <col data-stock-key="name" style="width: var(--pos-stock-col-name);">
                    <col data-stock-key="alias" style="width: var(--pos-stock-col-alias);">
                    <col data-stock-key="qty" style="width: var(--pos-stock-col-qty);">
                    <col data-stock-key="price" style="width: var(--pos-stock-col-price);">
                    <col data-stock-key="amount" style="width: var(--pos-stock-col-amount);">
                    <col data-stock-key="in_transit" style="width: var(--pos-stock-col-in_transit);">
                    <col data-stock-key="max" style="width: var(--pos-stock-col-max);">
                    <col data-stock-key="need" style="width: var(--pos-stock-col-need);">
                    <col data-stock-key="unit" style="width: var(--pos-stock-col-unit);">
                </colgroup>
                <thead class="bg-slate-100 text-left text-slate-700">
                    <tr>
                        <th class="px-2 py-1" data-type="number">STT</th>
                        <th class="px-2 py-1">Mã hàng</th>
                        <th class="px-2 py-1">Tên hàng</th>
                        <th class="px-2 py-1">Alias</th>
                        <th class="px-2 py-1 text-right" data-type="number">Số lượng</th>
                        <th class="px-2 py-1 text-right" data-type="money">Đơn giá</th>
                        <th class="px-2 py-1 text-right" data-type="money">Thành tiền</th>
                        <th class="px-2 py-1 text-right" data-type="number">SL đi đường</th>
                        <th class="px-2 py-1 text-right" data-type="number">Tồn max</th>
                        <th class="px-2 py-1 text-right" data-type="number">SL cần nhập</th>
                        <th class="px-2 py-1">ĐVT</th>
                    </tr>
                </thead>
                <tbody id="pos-stock-body">
                    <tr><td colspan="11" class="px-3 py-10 text-center text-slate-500">Đang tải dữ liệu...</td></tr>
                </tbody>
                <tfoot id="pos-stock-foot" class="hidden border-t border-slate-300 bg-slate-50 font-semibold text-slate-800"></tfoot>
            </table>
        </div>
    </section>
</main>
<?php tgs_pos_layout_footer(); ?>
