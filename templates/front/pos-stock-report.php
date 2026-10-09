<?php

defined('ABSPATH') || exit;
include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-layout-common.php';

tgs_pos_layout_header('Tồn kho', 'stock_report');
?>
<main class="pos-page-shell pos-report-layout pos-stock-report is-density-compact flex-1 overflow-y-auto p-2 md:p-3">
    <div class="pos-stock-workspace">
    <section class="pos-page-card pos-filter-panel pos-report-filter-card" data-report-region="filters">
        <div class="pos-stock-filter-title pos-report-filter-heading">
            <span>Tiêu chí tìm kiếm</span>
            <button id="pos-stock-filter-toggle" type="button" aria-expanded="true" title="Thu gọn tiêu chí tìm kiếm">&#8249;</button>
        </div>
        <div class="hidden">
            <label class="pos-filter-label pos-report-filter-search">
                <span class="pos-filter-label-text">Tìm mã hàng hoặc tên hàng</span>
                <input id="pos-stock-search" type="search" class="pos-filter-input" placeholder="Nhập để lọc...">
            </label>
            <button id="pos-stock-search-btn" type="button" class="pos-btn pos-btn-primary">Tìm kiếm</button>
        </div>
        <div class="pos-group-filter">
            <div class="pos-group-filter__title">
                <span>Nhóm hàng</span>
                <span id="pos-stock-groups-selected-count" class="pos-group-filter__selected-count">Chưa chọn</span>
                <input type="checkbox" id="pos-stock-groups-select-all" class="pos-group-filter__select-all" aria-label="Chọn hoặc bỏ chọn tất cả nhóm hàng">
            </div>
            <div class="pos-group-filter__menu">
                <input type="search" id="pos-stock-groups-search" class="pos-filter-input pos-group-filter__search" placeholder="Tìm tên nhóm hàng..." autocomplete="off">
                <div id="pos-stock-groups" class="pos-group-filter-options"></div>
            </div>
        </div>
        <div id="pos-stock-count" class="pos-stock-result-count">Chưa tải</div>
        <!--
            KIỂM ĐẶC BIỆT: chỉ các mã CÓ PHÁT SINH ở sổ kho trong kỳ (mặc định hôm
            nay) — cùng cách tính với màn "Sổ kho theo mặt hàng": có bất kỳ dòng
            nhập / xuất / điều chỉnh… nào giữa tồn đầu và tồn cuối. Mã không phát
            sinh thì hôm đó không cần kiểm. Dùng khi bận, không kiểm hết được.
        -->
        <div class="pos-stock-special" data-report-region="special">
            <div class="pos-stock-special__title">Kiểm đặc biệt <small>mã có phát sinh ở sổ kho</small></div>
            <div class="pos-stock-special__dates">
                <input type="date" id="pos-stock-special-from" class="pos-filter-input" aria-label="Từ ngày">
                <span>→</span>
                <input type="date" id="pos-stock-special-to" class="pos-filter-input" aria-label="Đến ngày">
            </div>
            <button id="pos-stock-special-btn" type="button" class="pos-btn pos-btn-sm pos-stock-special-btn" data-report-action="special" data-action-role="business" data-pos-ui-keep="1"
                title="Lọc bảng + xuất Excel danh sách kiểm: chỉ các mã có nhập / xuất / điều chỉnh trong kỳ">Kiểm đặc biệt</button>
        </div>
        <div class="pos-stock-actions pos-report-actions" data-report-region="actions">
            <button id="pos-stock-export-short" type="button" class="pos-btn pos-btn-sm pos-btn-primary pos-stock-export-short" data-report-action="stocktake" data-action-role="business" title="Danh sách kiểm TOÀN BỘ mã của cửa hàng: STT, Mã hàng, Tên hàng, SL (ĐVT nhỏ nhất), SL theo ĐVT bán">Kiểm tổng cửa hàng</button>
            <div class="pos-table-tools" data-action-role="export" data-pos-excel-tools="1" data-table-id="pos-stock-table" data-export-filename="bao-cao-ton-kho">
                <button type="button" class="pos-btn pos-btn-sm pos-btn-secondary pos-excel-export-btn" data-report-action="export" data-action-role="export" data-pos-ui-keep="1" title="Xuất MỌI cột của báo cáo — không khuyến khích, dùng Kiểm tổng / Kiểm đặc biệt để đi kiểm">Xuất đầy đủ</button>
            </div>
            <button id="pos-stock-refresh" type="button" class="pos-btn pos-btn-sm pos-btn-secondary" data-report-action="refresh" data-action-role="utility">Làm mới</button>
        </div>
    </section>

    <section class="pos-stock-table-card mt-2 overflow-hidden rounded-xl border border-slate-300 bg-white shadow-sm">
        <!-- Đang ở chế độ Kiểm đặc biệt: bảng chỉ còn các mã có phát sinh -->
        <div id="pos-stock-special-bar" class="pos-stock-special-bar" hidden></div>
        <div class="pos-stock-table-wrap overflow-auto">
            <table id="pos-stock-table" class="w-full text-sm" data-grid-schema="stock-compact-2">
                <colgroup>
                    <col data-stock-key="stt" style="width: var(--pos-stock-col-stt);">
                    <col data-stock-key="sku" style="width: var(--pos-stock-col-sku);">
                    <col data-stock-key="name" style="width: var(--pos-stock-col-name);">
                    <col data-stock-key="alias" style="width: var(--pos-stock-col-alias);">
                    <col data-stock-key="qty" style="width: var(--pos-stock-col-qty);">
                    <col data-stock-key="sale_qty" style="width: var(--pos-stock-col-sale_qty);">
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
                        <th class="px-2 py-1" data-grid-grow="1">Tên hàng</th>
                        <th class="px-2 py-1">Alias</th>
                        <th class="px-2 py-1 text-right" data-type="number" title="Tồn tính theo đơn vị NHỎ NHẤT (hộp, lon, gói…) — cùng đơn vị với cột ĐVT CB">Số lượng (ĐVT nhỏ nhất)</th>
                        <th class="px-2 py-1" data-type="text" title="Tồn quy ra đơn vị BÁN chính (như cột Tồn khi tìm sản phẩm ở màn bán hàng) — phần không đủ 1 đơn vị bán ghi là lẻ theo đơn vị nhỏ nhất">SL theo ĐVT bán</th>
                        <th class="px-2 py-1 text-right" data-type="money">ĐG CB</th>
                        <th class="px-2 py-1 text-right" data-type="money">Thành tiền</th>
                        <th class="px-2 py-1 text-right" data-type="number">SL đi đường</th>
                        <th class="px-2 py-1 text-right" data-type="number">Tồn max</th>
                        <th class="px-2 py-1 text-right" data-type="number">SL cần nhập</th>
                        <th class="px-2 py-1">ĐVT CB</th>
                    </tr>
                </thead>
                <tbody id="pos-stock-body">
                    <tr><td colspan="12" class="px-3 py-10 text-center text-slate-500">Đang tải dữ liệu...</td></tr>
                </tbody>
                <tfoot id="pos-stock-foot" class="hidden border-t border-slate-300 bg-slate-50 font-semibold text-slate-800"></tfoot>
            </table>
        </div>
    </section>
    </div>
</main>
<?php tgs_pos_layout_footer(); ?>
