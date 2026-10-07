<?php
/**
 * POS Viettel Tax Page - Danh sách gửi hóa đơn điện tử lên cục thuế
 * [TGS-VIETTEL-INVOICE::POS-INTEGRATION]
 */
if (!defined('ABSPATH')) {
    exit;
}

include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-layout-common.php';

tgs_pos_layout_header('DS Gửi Thuế', 'viettel_tax');

$nonce    = wp_create_nonce('tmd_pos_nonce');
$js_ver   = filemtime(TMDPOS_PLUGIN_PATH . 'assets/js/pos-viettel-tax.js');

/*
 * Thông tin cửa hàng cho phần "Xem bill" — lấy đúng các option mà màn bán hàng
 * dùng, để bill xem ở đây giống hệt bill in ngoài quầy.
 */
$bill_store_config = [
    'name'    => get_bloginfo('name'),
    'address' => get_option('tgs_shop_address', get_bloginfo('description')),
    'phone'   => get_option('tgs_shop_phone', '1900636605'),
    'website' => get_option('tgs_shop_website', 'www.thegioisua.com'),
    'hours'   => get_option('tgs_shop_hours', '7h - 21h30'),
    'logo'    => get_option('tgs_shop_logo', ''),
];
?>
<script>
    window.posBillStoreConfig = <?php echo wp_json_encode($bill_store_config); ?>;
</script>

<div id="tgs-pos-viettel-tax-page" class="pos-page-shell pos-viettel-report"
    x-data="initViettelTaxPage()"
    x-init="init()">

    <div class="pos-page-topbar">
        <div class="pos-page-title-wrap"><h1 class="pos-page-title">Danh sách gửi hóa đơn thuế</h1></div>
        <div class="pos-page-topbar-actions">
            <div class="pos-table-tools" data-pos-excel-tools="1" data-table-id="viettel-tax-table" data-export-filename="danh-sach-gui-thue">
                <button type="button" class="pos-btn pos-btn-sm pos-btn-primary pos-excel-export-btn">Xuất Excel</button>
            </div>
            <button type="button" x-on:click="fetchList()"
                :disabled="statusPanel.isLoading"
                class="pos-btn pos-btn-sm border border-blue-600 bg-white text-blue-600 hover:bg-blue-50 disabled:opacity-60">
                <span x-show="!statusPanel.isLoading">Làm mới</span>
                <span x-show="statusPanel.isLoading">Đang tải...</span>
            </button>
        </div>
    </div>

    <?php if (class_exists('TGS_Book_Close') && TGS_Book_Close::is_active()) : ?>
        <!-- ── CẢNH BÁO KHÓA SỔ ──────────────────────────────────────────── -->
        <div style="margin:8px 0;padding:10px 14px;border:1px solid #f0b4b6;background:#fcf0f1;border-radius:8px;color:#8a1f1f;font-weight:600;">
            🔒 Shop đã KHÓA SỔ đến <?php echo esc_html(TGS_Book_Close::label()); ?>.
            Phiếu tạo trước-hoặc-bằng thời điểm này KHÔNG gửi/đẩy lại thuế hay HTsoft được nữa (đang chốt dữ liệu đồng bộ).
        </div>
    <?php endif; ?>

    <!-- ── Toast ──────────────────────────────────────────────────────── -->
    <div x-show="toast.show" x-transition
        class="fixed rounded-xl px-5 py-3 text-sm font-medium"
        :style="toast.type === 'success'
            ? 'top:1rem;right:1rem;z-index:9999;max-width:380px;background:#059669;color:#fff;box-shadow:0 4px 20px rgba(0,0,0,0.25);border:1px solid #047857;'
            : 'top:1rem;right:1rem;z-index:9999;max-width:380px;background:#dc2626;color:#fff;box-shadow:0 4px 20px rgba(0,0,0,0.25);border:1px solid #b91c1c;'"
        x-cloak>
        <span x-text="toast.message"></span>
    </div>

    <!-- ── Filter bar (compact shared style) ──────────────────────────── -->
    <div class="pos-page-card pos-filter-panel pos-viettel-filter rounded-xl border border-slate-300 bg-white p-2 shadow-sm">
        <div class="pos-filter-grid pos-viettel-filter-grid">
            <label class="pos-filter-label pos-viettel-filter-field">
                <span class="pos-filter-label-text">Từ ngày</span>
                <input type="date" class="pos-filter-input" x-model="filterDraft.dateFrom" x-on:change="onDateRangeChange()">
            </label>

            <label class="pos-filter-label pos-viettel-filter-field">
                <span class="pos-filter-label-text">Đến ngày</span>
                <input type="date" class="pos-filter-input" x-model="filterDraft.dateTo" x-on:change="onDateRangeChange()">
            </label>

            <button type="button" class="pos-btn pos-btn-primary pos-viettel-filter-button"
                x-on:click="applyFilters()" :disabled="statusPanel.isLoading">
                Lọc theo ngày
            </button>
            <button type="button" class="pos-btn pos-btn-secondary pos-today-btn pos-viettel-filter-button"
                :class="{ 'is-active': isAppliedTodayFilter() }"
                :aria-pressed="isAppliedTodayFilter() ? 'true' : 'false'"
                x-on:click="applyTodayFilter()" :disabled="statusPanel.isLoading">
                <span class="pos-today-btn__label">Hôm nay</span>
                <span class="pos-today-btn__state">&#8226; Đã chọn</span>
            </button>
        </div>
    </div>

    <!--
        DẢI TỔNG HỢP — năm con số, một hàng.

        Bảng dưới trộn hai loại chứng từ và sáu trạng thái, nhìn bảng không trả
        lời được câu duy nhất kế toán cần: "còn gì chưa gửi". Đây là câu trả lời
        đó, đọc trong một dòng.

        Cố ý KHÔNG làm thẻ to nhiều dòng: màn này chính là cái bảng, mọi thứ
        thêm vào đều đẩy bảng xuống dưới màn hình.

        Ẩn khi đang tải hoặc không có chứng từ nào — dải toàn số 0 chỉ tổ chiếm chỗ.
    -->
    <div x-show="!statusPanel.isLoading && (statusPanel.items?.length || 0) > 0" x-cloak
        class="tax-summary">
        <template x-if="true">
            <div class="tax-summary__row">
                <!--
                    ĐÚNG BA TRẠNG THÁI, KHÔNG THÊM.

                    Chứng từ không phải gửi (đơn mã Z, hoàn hàng của bill Z) đã
                    bị loại khỏi danh sách ngay từ máy chủ — thêm một chip
                    "không cần gửi" nữa chỉ khiến quầy phải đọc rồi bỏ qua.
                    Xem tgs_pos/docs/bill-z-va-hang-tang.md
                -->
                <span class="tax-summary__chip tax-summary__chip--ok">
                    <b x-text="getTaxSummary().thanhCong"></b> đã gửi thành công
                </span>
                <span class="tax-summary__chip tax-summary__chip--todo"
                    title="Chưa gửi lên cơ quan thuế — quầy bấm Gửi lại được. Gồm cả phiếu điều chỉnh đang chờ.">
                    <b x-text="getTaxSummary().chuaGui"></b> chưa gửi
                </span>
                <span class="tax-summary__chip tax-summary__chip--err"
                    x-show="getTaxSummary().thatBai > 0"
                    title="Gửi hỏng, cần kiểm tra rồi gửi lại">
                    <b x-text="getTaxSummary().thatBai"></b> gửi thất bại
                </span>
            </div>
        </template>
    </div>

    <!-- ── Global message / action result ────────────────────────────── -->
    <div x-show="statusPanel.message" class="mb-4 rounded-xl border border-rose-300 bg-rose-50 px-4 py-3 text-sm text-rose-700" x-text="statusPanel.message" x-cloak></div>
    <div x-show="statusPanel.debugInfo" class="mb-4 rounded-xl border border-amber-300 bg-amber-50" x-cloak>
        <div class="border-b border-amber-200 px-4 py-2 text-xs font-semibold text-amber-800">Debug danh sách thuế POS</div>
        <pre class="mb-0 max-h-80 overflow-auto px-4 py-3 text-xs leading-5 text-amber-900 whitespace-pre-wrap break-all" x-text="statusPanel.debugInfo"></pre>
    </div>
    <div x-show="statusPanel.actionResult && !statusPanel.actionResult.saleLedgerId"
        class="mb-4 rounded-xl border px-4 py-3 text-sm"
        :class="statusPanel.actionResult?.type === 'success' ? 'border-emerald-300 bg-emerald-50 text-emerald-800' : 'border-rose-300 bg-rose-50 text-rose-800'" x-cloak>
        <div class="font-semibold" x-text="statusPanel.actionResult?.title || 'Kết quả thao tác'"></div>
        <div class="mt-1 whitespace-pre-wrap break-words" x-text="statusPanel.actionResult?.message || ''"></div>
    </div>

    <!-- ── Loading skeleton ───────────────────────────────────────────── -->
    <div x-show="statusPanel.isLoading" class="text-sm text-slate-500 py-6 text-center">
        Đang tải danh sách hóa đơn...
    </div>

    <!-- ── Empty state ────────────────────────────────────────────────── -->
    <template x-if="!statusPanel.isLoading && Array.isArray(statusPanel.items) && statusPanel.items.length === 0">
        <div class="rounded-2xl border border-dashed border-gray-300 bg-white p-10 text-center text-sm text-gray-500">
            Không có hóa đơn nào theo bộ lọc hiện tại.
        </div>
    </template>

    <!-- ── Invoice table ──────────────────────────────────────────────── -->
    <?php
    $viettel_tax_tbody_html = <<<'HTML'
<template x-for="item in (statusPanel.items || [])" :key="item.row_key || ('sale:' + item.sale_ledger_id)">
    <!-- Bấm vào dòng: đơn đã phát hành thì mở luôn PDF hoá đơn (các chị hay
         phải mở lại xem cho chắc), chưa phát hành thì mở chi tiết chứng từ.
         Các nút trong cột Thao tác tự chặn nổi bọt để giữ chức năng riêng. -->
    <tr class="cursor-pointer border-b border-gray-100 align-middle"
        x-on:click="openRowQuickView(item)"
        :title="canQuickViewPdf(item) ? 'Bấm để xem PDF hóa đơn' : 'Bấm để xem chi tiết chứng từ'">
        <td class="px-2 py-1">
            <span class="pos-viettel-textmark font-semibold"
                :class="item.document_type === 'return_adjustment' ? 'text-rose-700' : 'text-blue-700'"
                x-text="item.document_type_label || 'Hóa đơn bán'"></span>
        </td>
        <td class="px-2 py-1 font-semibold text-slate-900" x-text="item.local_ledger_code || '-'"></td>
        <td class="px-2 py-1 text-xs text-slate-600" x-text="item.updated_at || item.created_at || '-'"></td>
        <td class="px-2 py-1">
            <span class="pos-viettel-textmark font-semibold"
                :class="getStateClass(item.invoice_state)"
                x-text="getStateLabel(item.invoice_state)"></span>
        </td>
        <!--
            GHI CHÚ — chỗ nói QUAN HỆ GIỮA CÁC CHỨNG TỪ.

            Mã phiếu tự nó không cho biết gì: nhìn PHH-85075817 hay 26003.B0M12
            thì không biết nó điều chỉnh cho đơn nào, mà đó lại là câu kế toán
            hỏi đầu tiên khi đối chiếu. Cột này trả lời sẵn, khỏi mở từng phiếu.
        -->
        <td class="px-2 py-1 text-xs" :title="getRowNote(item)">
            <span x-show="getRowNote(item)" class="text-slate-600" x-text="getRowNote(item)"></span>
            <span x-show="!getRowNote(item)" class="text-slate-400">-</span>
        </td>
        <td class="px-2 py-1 text-xs">
            <span x-show="item.document_type !== 'return_adjustment' && Number(item.contains_under24_main_item) === 1"
                class="pos-viettel-textmark font-semibold text-amber-700">Có SP dưới 24 tháng</span>
            <span x-show="item.document_type !== 'return_adjustment' && Number(item.contains_under24_main_item) !== 1" class="text-slate-500">Chỉ SP trên 24 tháng</span>
            <span x-show="item.document_type === 'return_adjustment'" class="text-slate-400">-</span>
        </td>
        <!-- Cột Lỗi kiêm luôn chỗ báo "đơn có mã Z": hiện thẳng ra chữ, không
             bắt nhân viên rê chuột vào mới biết vì sao không gửi được. -->
        <td class="pos-viettel-error-cell px-2 py-1 text-xs"
            :class="isPromoOnlyRow(item) ? 'text-purple-800 font-semibold' : ((statusPanel.actionResult && Number(statusPanel.actionResult.saleLedgerId) === Number(item.sale_ledger_id)) ? (statusPanel.actionResult?.type === 'success' ? 'text-emerald-700' : 'text-rose-600') : (item.error_message ? 'text-rose-600' : 'text-slate-400'))"
            :title="isPromoOnlyRow(item) ? getPromoBlockMessage(item) : getFriendlyError(item, (statusPanel.actionResult && Number(statusPanel.actionResult.saleLedgerId) === Number(item.sale_ledger_id)) ? statusPanel.actionResult?.message : '')"
            x-text="isPromoOnlyRow(item) ? getPromoBlockShortLabel(item) : getFriendlyError(item, (statusPanel.actionResult && Number(statusPanel.actionResult.saleLedgerId) === Number(item.sale_ledger_id)) ? statusPanel.actionResult?.message : '')"></td>
    </tr>
</template>
HTML;

    $viettel_tax_colgroup_html = <<<'HTML'
<colgroup>
    <col style="width: 120px;">
    <col style="width: 140px;">
    <col style="width: 150px;">
    <col style="width: 110px;">
    <col style="width: 200px;">
    <col style="width: 150px;">
    <col style="width: 220px;">
</colgroup>
HTML;

    tgs_pos_render_filter_table_card([
        'card_class' => 'pos-viettel-table-card mt-2 overflow-hidden rounded-xl border border-slate-300 bg-white shadow-sm',
        'table_wrap_class' => 'pos-viettel-table-wrap overflow-auto',
        'table_class' => 'pos-viettel-table w-full text-sm',
        'table_id' => 'viettel-tax-table',
        // Đổi schema = bỏ bề ngang cột đã lưu của bố cục cũ (xem storageKey()
        // trong pos-smart-grid.js). Không đổi thì máy nào từng mở trang này
        // vẫn giữ cột Thao tác hẹp và bị cắt nút.
        'smart_grid_schema' => '3',
        'excel_tools' => false,
        'excel_filename' => 'danh-sach-gui-thue',
        // Dưới 700px bày thành thẻ. Bảng này cần thêm mấy luật gỡ ở cuối file
        // Các thao tác được đặt trong modal chi tiết, không còn cột riêng trong bảng.
        'mobile_cards' => true,
        'header_row_class' => 'pos-viettel-head-row',
        'render_filter_row' => false,
        'colgroup_html' => $viettel_tax_colgroup_html,
        'columns' => [
            ['label' => 'Loại chứng từ', 'th_class' => 'pos-viettel-th'],
            ['label' => 'Mã chứng từ', 'th_class' => 'pos-viettel-th'],
            ['label' => 'Thời gian', 'th_class' => 'pos-viettel-th'],
            ['label' => 'Trạng thái', 'th_class' => 'pos-viettel-th'],
            ['label' => 'Ghi chú', 'th_class' => 'pos-viettel-th'],
            ['label' => 'Nhóm tuổi sữa', 'th_class' => 'pos-viettel-th'],
            ['label' => 'Lỗi', 'th_class' => 'pos-viettel-th'],
        ],
        'tbody_html' => $viettel_tax_tbody_html,
        'render_empty_row' => false,
    ]);
    ?>

    <!-- ── Item Review Modal (trước khi gửi lại / retry) ──────────────── -->
    <div x-show="itemReview.showModal" class="fixed inset-0 flex flex-col" style="z-index:1080;" x-cloak
        x-on:keydown.window.enter="handleItemReviewEnter($event)" tabindex="-1">
        <!-- Overlay -->
        <div class="absolute inset-0 bg-black bg-opacity-70" style="z-index:-1;"></div>

        <!-- HỎI LẠI TRƯỚC KHI CHUYỂN MỘT DÒNG QUA BILL KHÁC -->
        <div x-show="moveConfirm.show" x-cloak class="absolute inset-0 flex items-center justify-center px-4"
            style="z-index:20;">
            <div class="absolute inset-0" style="background:rgba(15,23,42,0.62);"
                x-on:click="cancelMoveReviewLine()"></div>
            <div class="relative w-full max-w-md rounded-2xl bg-white overflow-hidden"
                style="box-shadow:0 25px 60px -12px rgba(0,0,0,0.55);">
                <div class="px-5 py-3 border-b"
                    :class="moveConfirm.direction === 'to_promo' ? 'bg-purple-50 border-purple-200' : 'bg-blue-50 border-blue-200'">
                    <p class="text-base font-bold"
                        :class="moveConfirm.direction === 'to_promo' ? 'text-purple-900' : 'text-blue-900'"
                        x-text="moveConfirm.direction === 'to_promo' ? 'Bỏ gửi thuế sản phẩm này?' : 'Đưa sản phẩm này lên bill chính?'"></p>
                </div>
                <div class="px-5 py-4 space-y-3">
                    <div class="rounded-xl border border-gray-200 bg-gray-50 px-3 py-2">
                        <p class="text-sm font-semibold text-gray-800"
                            x-text="moveConfirm.item?.name || ('Item #' + (moveConfirm.item?.item_id || ''))"></p>
                        <p class="text-xs text-gray-500 font-mono"
                            x-text="(moveConfirm.item?.sku || '') + ' · SL ' + (window.tgsFmtNum ? window.tgsFmtNum(moveConfirm.item?.quantity || 0) : (moveConfirm.item?.quantity || 0))"></p>
                    </div>
                    <p class="text-sm text-gray-700" x-show="moveConfirm.direction === 'to_promo'">
                        Dòng này sẽ <strong>rời khỏi bill chính</strong> và chuyển sang <strong>bill Z</strong>
                        để xử lý nội bộ — không khai lên cơ quan thuế.
                    </p>
                    <p class="text-sm text-gray-700" x-show="moveConfirm.direction === 'to_main'">
                        Dòng này sẽ quay lại <strong>bill chính</strong> và <strong>được khai lên hoá đơn thuế</strong>.
                    </p>
                    <p class="text-xs text-gray-500">
                        Bấm xác nhận là hệ thống chuyển ngay trong sổ, không phải chờ tới lúc gửi thuế.
                    </p>
                    <p x-show="moveConfirm.error" x-cloak
                        class="text-sm text-red-600 bg-red-50 border border-red-200 rounded-lg px-3 py-2"
                        x-text="moveConfirm.error"></p>
                </div>
                <div class="px-5 py-3 bg-gray-50 border-t border-gray-200 flex items-center justify-end gap-2">
                    <button type="button" x-on:click="cancelMoveReviewLine()" :disabled="moveConfirm.isSaving"
                        class="px-4 py-2 rounded-xl border border-gray-300 bg-white text-sm font-semibold text-gray-700 hover:bg-gray-100 disabled:opacity-50">
                        Huỷ
                    </button>
                    <button type="button" x-on:click="confirmMoveReviewLine()" :disabled="moveConfirm.isSaving"
                        class="px-4 py-2 rounded-xl text-sm font-bold text-white disabled:opacity-60"
                        :class="moveConfirm.direction === 'to_promo' ? 'bg-purple-600 hover:bg-purple-700' : 'bg-blue-600 hover:bg-blue-700'"
                        x-text="moveConfirm.isSaving ? 'Đang chuyển…' : (moveConfirm.direction === 'to_promo' ? 'Chuyển sang bill Z' : 'Đưa lên bill chính')"></button>
                </div>
            </div>
        </div>

        <!-- Full-height shell -->
        <div class="relative flex flex-col h-full">

            <!-- ── HEADER ── -->
            <div class="flex-shrink-0 flex items-center justify-between px-5 py-3 gap-4" style="background:linear-gradient(135deg,#1e3a5f,#2563eb);">
                <div class="flex items-center gap-3 min-w-0">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 text-yellow-300 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2" />
                    </svg>
                    <div>
                        <p class="text-sm font-bold text-white">Kiểm tra hàng trước khi gửi lại</p>
                        <p class="text-xs text-blue-200">Đơn: <span class="font-semibold text-white" x-text="itemReview.saleCode || 'Chưa có mã đơn'"></span><span class="opacity-70 ml-2">✓ Gửi lên &nbsp;✗ Bỏ qua</span></p>
                    </div>
                </div>
                <span class="flex-shrink-0 text-xs text-blue-200 bg-blue-900/40 border border-blue-700/40 rounded-full px-3 py-1 flex items-center gap-1.5">
                    <span class="inline-block h-1.5 w-1.5 rounded-full bg-green-400 animate-pulse"></span>Preview thời gian thực
                </span>
            </div>

            <!-- ── BODY: left checklist + right preview ── -->
            <div class="flex-1 flex min-h-0 overflow-hidden">

                <!-- LEFT: item checklist -->
                <div class="flex-shrink-0 bg-white flex flex-col overflow-y-auto border-r border-gray-200" style="width:420px;"
                     x-on:change="if(window.tgsCalcInvoicePreview){ itemReview._preview = window.tgsCalcInvoicePreview(itemReview.giftItems||[], itemReview.mainItems||[], itemReview.under24MainSkus||[]); }">
                    <div class="px-4 py-4 space-y-3">

                <div x-show="itemReview.isLoading" class="flex items-center justify-center py-8 gap-3 text-gray-500">
                    <svg class="animate-spin h-5 w-5 text-blue-500" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"></path>
                    </svg>
                    <span class="text-sm">Đang tải danh sách sản phẩm...</span>
                </div>

                <template x-if="!itemReview.isLoading">
                    <div class="space-y-3">

                        <!-- ─── Thông tin khách hàng ─── -->
                        <div class="rounded-xl border border-sky-200 bg-sky-50 overflow-hidden">
                            <button type="button"
                                x-on:click="itemReview.showCustomerForm = !itemReview.showCustomerForm"
                                class="w-full flex items-center justify-between gap-2 px-3 py-2.5 text-left hover:bg-sky-100/50 transition-colors">
                                <div class="flex items-center gap-2 min-w-0">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 text-sky-600 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                                    </svg>
                                    <span class="text-sm font-semibold text-sky-800">Khách xuất hoá đơn</span>
                                    <span class="text-xs text-sky-700 truncate max-w-[200px]"
                                        x-text="[itemReview.customerForm.customer_name, itemReview.customerForm.phone, itemReview.customerForm.tax_code].filter(Boolean).join(' · ') || 'Khách lẻ — bấm để điền'"></span>
                                </div>
                                <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 text-sky-500 flex-shrink-0 transition-transform"
                                    :class="itemReview.showCustomerForm ? 'rotate-180' : ''" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" />
                                </svg>
                            </button>

                            <div x-show="itemReview.showCustomerForm" data-tax-buyer-form
                                class="px-3 pb-3 space-y-2">
                                <style>
                                /*
                                 * Ô tra mã số thuế — khai class riêng thay vì ghép class Tailwind.
                                 *
                                 * Bộ Tailwind của POS là bản build TĨNH, mà `border-sky-300`,
                                 * `hover:bg-sky-700`, `disabled:bg-slate-300` đều KHÔNG có trong đó
                                 * — ghép vào thì trên màn hình không có tác dụng gì.
                                 */
                                .tax-lookup__input { border: 1px solid #bae6fd; }
                                .tax-lookup__input:focus { border-color: #0ea5e9; outline: 0; box-shadow: 0 0 0 1px #0ea5e9; }
                                .tax-lookup__input.is-invalid { border-color: #f87171; }
                                /*
                                 * Ô lấy theo mã số thuế — đã khoá. Phải NHÌN LÀ BIẾT không gõ
                                 * được, nếu không nhân viên bấm vào gõ, không thấy chữ hiện ra,
                                 * tưởng máy treo.
                                 */
                                /*
                                 * Vế `body.pos-theme-mobile-v2` là bắt buộc: luồng màn chạm khai
                                 * `.pos-mobile-v2 input { color: var(--m-text) }` — ưu tiên (0,1,1),
                                 * thắng `.tax-locked__input` (0,1,0). Thiếu nó thì trên điện thoại
                                 * chữ trong ô khoá vẫn đen như ô thường.
                                 */
                                .tax-locked__input,
                                body.pos-theme-mobile-v2 .tax-locked__input { background: #f1f5f9; color: #334155; cursor: not-allowed; }
                                /*
                                 * Nhãn đeo chip ("* BẮT BUỘC…", "🔒 theo mã số thuế"): khổ hẹp phải
                                 * cho xuống dòng, không thì chip tràn ra ngoài khung và bị cắt.
                                 */
                                .tax-field__label { flex-wrap: wrap; }
                                .tax-locked__input:focus { border-color: #94a3b8; outline: 0; box-shadow: none; }
                                .tax-locked__tag {
                                    border: 1px solid #e2e8f0; border-radius: 4px; background: #f8fafc;
                                    padding: 1px 6px; color: #475569; font-size: 11px; font-weight: 600;
                                    white-space: nowrap;
                                }
                                .tax-lookup__btn {
                                    flex-shrink: 0; border: 0; border-radius: 8px; background: #0284c7;
                                    padding: 6px 12px; color: #fff; font-size: 12px; font-weight: 600;
                                    white-space: nowrap; cursor: pointer;
                                }
                                .tax-lookup__btn:hover { background: #0369a1; }
                                .tax-lookup__btn:disabled { background: #cbd5e1; cursor: not-allowed; }
                                </style>

                                <!--
                                    MÃ SỐ THUẾ — gõ xong rời ô là tự tra tên công ty + địa chỉ.

                                    Nguồn: api.vietqr.io, tổng hợp từ Trang thông tin điện tử của
                                    Tổng cục Thuế. Xem functions/ajax/class-tgs-pos-ajax-tax-lookup.php

                                    Tra xong VẪN SỬA ĐƯỢC mọi ô bên dưới: hàm điền chỉ ghi đè ô còn
                                    trống hoặc ô do chính lần tra trước điền vào.
                                -->
                                <div>
                                    <label class="block text-xs font-medium text-sky-700 mb-0.5">Mã số thuế</label>
                                    <div class="flex gap-1.5">
                                        <input type="text" data-tax-field="tax_code"
                                            x-model="itemReview.customerForm.tax_code"
                                            x-on:blur="lookupTaxCode()"
                                            x-on:keydown.enter.prevent="lookupTaxCode()"
                                            x-on:input="clearTaxBuyerFieldError('tax_code')"
                                            placeholder="10 số · 12 số nếu là căn cước · 13 số nếu là chi nhánh"
                                            :class="(taxLookup.error || itemReview.messageField === 'tax_code') ? 'is-invalid' : ''"
                                            class="tax-lookup__input flex-1 min-w-0 rounded-lg px-2.5 py-1.5 text-sm bg-white">
                                        <button type="button" x-on:click="lookupTaxCode(true)"
                                            :disabled="taxLookup.loading" class="tax-lookup__btn"
                                            x-text="taxLookup.loading ? 'Đang tra...' : 'Tra cứu'"></button>
                                    </div>

                                    <!-- Sai định dạng, hoặc mã không tồn tại -->
                                    <p x-show="taxLookup.error" x-cloak
                                        class="mt-1 mb-0 text-xs font-medium text-red-600" x-text="taxLookup.error"></p>

                                    <!-- Bấm gửi mà mã sai định dạng: báo tại chỗ -->
                                    <p x-show="itemReview.messageField === 'tax_code' && !taxLookup.error" x-cloak
                                        class="mt-1 mb-0 text-xs font-semibold text-red-600"
                                        x-text="itemReview.message"></p>

                                    <!-- Tra ra rồi: nói rõ đã lấy được đơn vị nào -->
                                    <p x-show="taxLookup.found && !taxLookup.error" x-cloak
                                        class="mt-1 mb-0 text-xs text-emerald-700">
                                        <span x-text="taxLookup.info?.company_name || ''"></span>
                                        <span class="text-emerald-600/70"
                                            x-text="taxLookup.fromCache ? ' · đã lưu sẵn' : ' · theo Tổng cục Thuế'"></span>
                                    </p>

                                    <!--
                                        Doanh nghiệp đã đóng mã số thuế vẫn tra ra và vẫn cho điền,
                                        nhưng phải báo TRƯỚC khi bấm gửi, không phải sau.
                                    -->
                                    <p x-show="taxLookup.warning" x-cloak
                                        class="mt-1 mb-0 text-xs font-medium text-amber-700"
                                        x-text="taxLookup.warning"></p>

                                    <!--
                                        Tra ra doanh nghiệp ⇒ Tên công ty + Địa chỉ bị KHOÁ. Nói ngay
                                        dưới ô mã số thuế rằng đường sửa nằm ở CHÍNH Ô NÀY.
                                    -->
                                    <p x-show="taxHasLockedField()" x-cloak
                                        class="mt-1 mb-0 text-xs text-slate-600">
                                        🔒 Tên công ty &amp; Địa chỉ lấy theo mã số thuế, không sửa tay được.
                                        Sai thì <strong>gõ lại mã số thuế</strong> ở ô trên.
                                    </p>
                                </div>
                                <!--
                                    TÊN KHÁCH HÀNG — bắt buộc ngay khi có mã số thuế.

                                    Ô này đổ dòng "Họ tên người mua" của hoá đơn. Bỏ trống thì bản xem
                                    trước lặng lẽ rơi về tên khách lưu trong đơn, nhân viên thấy có tên
                                    nên tưởng đã điền — mà lúc gửi thì hoá đơn ăn theo tên cũ trong sổ.
                                    Xem taxBuyerRequirement().
                                -->
                                <div>
                                    <label class="tax-field__label flex items-center gap-1.5 text-xs font-medium text-sky-700 mb-0.5">
                                        <span>Tên khách hàng</span>
                                        <span x-show="taxRequiredFields().customer_name" x-cloak
                                            class="text-xs font-bold text-red-600 bg-red-50 border border-red-200 rounded px-1.5 py-0.5">*
                                            BẮT BUỘC khi có mã số thuế</span>
                                    </label>
                                    <input type="text" data-tax-field="customer_name"
                                        x-model="itemReview.customerForm.customer_name"
                                        x-on:input="clearTaxBuyerFieldError('customer_name')"
                                        :class="itemReview.messageField === 'customer_name'
                                            ? 'border-red-500 ring-1 ring-red-400 bg-red-50'
                                            : 'border-sky-300 focus:border-sky-500 focus:ring-1 focus:ring-sky-500 bg-white'"
                                        class="w-full rounded-lg border px-2.5 py-1.5 text-sm">
                                    <p x-show="itemReview.messageField === 'customer_name'" x-cloak
                                        class="mt-1 mb-0 text-xs font-semibold text-red-600"
                                        x-text="itemReview.message"></p>
                                </div>
                                <div>
                                    <label class="tax-field__label flex items-center gap-1.5 text-xs font-medium text-sky-700 mb-0.5">
                                        <span>Tên công ty</span>
                                        <span x-show="taxLockedFields().company_name" x-cloak
                                            class="tax-locked__tag">🔒 theo mã số thuế</span>
                                    </label>
                                    <input type="text" x-model="itemReview.customerForm.company_name"
                                        :readonly="taxLockedFields().company_name"
                                        :class="taxLockedFields().company_name ? 'tax-locked__input' : ''"
                                        class="w-full rounded-lg border border-sky-300 px-2.5 py-1.5 text-sm focus:border-sky-500 focus:ring-1 focus:ring-sky-500 bg-white">
                                </div>
                                <!--
                                    ĐỊA CHỈ — bắt buộc ngay khi có mã số thuế.

                                    Nhãn "BẮT BUỘC" hiện ngay lúc gõ mã, không đợi bấm gửi. Cùng bộ
                                    quy tắc với màn bán hàng — xem taxBuyerRequirement() trong
                                    assets/js/pos-tax-lookup.js
                                -->
                                <div>
                                    <label class="tax-field__label flex items-center gap-1.5 text-xs font-medium text-sky-700 mb-0.5">
                                        <span>Địa chỉ</span>
                                        <span x-show="taxRequiredFields().address && !taxLockedFields().address"
                                            x-cloak
                                            class="text-xs font-bold text-red-600 bg-red-50 border border-red-200 rounded px-1.5 py-0.5">*
                                            BẮT BUỘC khi có mã số thuế</span>
                                        <span x-show="taxLockedFields().address" x-cloak
                                            class="tax-locked__tag">🔒 theo mã số thuế</span>
                                    </label>
                                    <input type="text" data-tax-field="address"
                                        x-model="itemReview.customerForm.address"
                                        x-on:input="clearTaxBuyerFieldError('address')"
                                        :readonly="taxLockedFields().address"
                                        :class="itemReview.messageField === 'address'
                                            ? 'border-red-500 ring-1 ring-red-400 bg-red-50'
                                            : (taxLockedFields().address
                                                ? 'border-sky-300 tax-locked__input'
                                                : 'border-sky-300 focus:border-sky-500 focus:ring-1 focus:ring-sky-500 bg-white')"
                                        class="w-full rounded-lg border px-2.5 py-1.5 text-sm">
                                    <p x-show="itemReview.messageField === 'address'" x-cloak
                                        class="mt-1 mb-0 text-xs font-semibold text-red-600"
                                        x-text="itemReview.message"></p>
                                </div>
                                <div class="flex gap-2">
                                    <div class="flex-1">
                                        <label class="block text-xs font-medium text-sky-700 mb-0.5">Số điện thoại</label>
                                        <input type="text" x-model="itemReview.customerForm.phone"
                                            class="w-full rounded-lg border border-sky-300 px-2.5 py-1.5 text-sm focus:border-sky-500 focus:ring-1 focus:ring-sky-500 bg-white">
                                    </div>
                                    <div class="flex-1">
                                        <label class="tax-field__label flex items-center gap-1.5 text-xs font-medium text-sky-700 mb-0.5">
                                            <span>Email</span>
                                            <!-- Mã căn cước 12 số: email là đường duy nhất khách nhận hoá đơn -->
                                            <span x-show="taxRequiredFields().email" x-cloak
                                                class="text-xs font-bold text-red-600 bg-red-50 border border-red-200 rounded px-1.5 py-0.5">*
                                                BẮT BUỘC</span>
                                        </label>
                                        <input type="email" data-tax-field="email"
                                            x-model="itemReview.customerForm.email"
                                            x-on:input="clearTaxBuyerFieldError('email')"
                                            :class="itemReview.messageField === 'email'
                                                ? 'border-red-500 ring-1 ring-red-400 bg-red-50'
                                                : 'border-sky-300 focus:border-sky-500 focus:ring-1 focus:ring-sky-500 bg-white'"
                                            class="w-full rounded-lg border px-2.5 py-1.5 text-sm">
                                        <p x-show="itemReview.messageField === 'email'" x-cloak
                                            class="mt-1 mb-0 text-xs font-semibold text-red-600"
                                            x-text="itemReview.message"></p>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Cảnh báo nguy hiểm: có SP chính dưới 24 tháng -->
                        <div x-show="itemReview.hasUnder24Main" class="rounded-xl border-2 border-red-400 bg-red-50 px-4 py-3 flex gap-3">
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 text-red-600 flex-shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z" />
                            </svg>
                            <div>
                                <p class="text-sm font-bold text-red-800">⚠ Đơn hàng có sản phẩm chính dưới 24 tháng tuổi!</p>
                                <p class="text-xs text-red-700 mt-1">Cần kiểm tra kỹ các hàng trước khi gửi lại lên cục thuế.</p>
                                <template x-if="Array.isArray(itemReview.under24MainSkus) && itemReview.under24MainSkus.length > 0">
                                    <div class="mt-2 flex flex-wrap gap-1.5">
                                        <template x-for="sku in itemReview.under24MainSkus" :key="sku">
                                            <span class="px-2 py-0.5 text-xs bg-white border border-red-300 text-red-800 rounded font-mono" x-text="sku"></span>
                                        </template>
                                    </div>
                                </template>
                            </div>
                        </div>

                        <!-- ─── HAI BILL CỦA ĐƠN NÀY ───
                             Giống hệt màn kiểm tra lúc bán: chỉ để XEM LẠI, không tick.
                             Mặt hàng nào được kèm hoá đơn là do bộ phận cấu hình chính
                             sách quyết định, không phải quyết định ở màn gửi lại. -->
                        <div class="rounded-xl border border-gray-200 bg-gray-50 px-3 py-2 flex items-center gap-2">
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 text-gray-500 flex-shrink-0"
                                fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round"
                                    d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                            </svg>
                            <p class="text-xs text-gray-600">
                                Đơn này gồm <strong class="text-gray-900" x-text="getReviewBillCount()"></strong> bill
                                <span x-show="getReviewPromoBillCount() > 0">— hàng mã Z nằm ở bill riêng</span>
                            </p>
                        </div>

                        <!-- BILL 1: gửi lên thuế -->
                        <div class="rounded-xl border-2 border-blue-300 bg-white overflow-hidden">
                            <div class="px-3 py-2 bg-blue-50 border-b border-blue-200 flex items-center justify-between gap-2">
                                <div class="min-w-0">
                                    <p class="text-sm font-bold text-blue-900 flex items-center gap-1.5">
                                        <span class="inline-block h-2 w-2 rounded-full bg-blue-600"></span>
                                        Bill gửi cơ quan thuế
                                    </p>
                                    <p class="text-xs text-blue-700 font-mono truncate" x-text="itemReview.sale_code || ''"></p>
                                </div>
                                <span class="flex-shrink-0 text-xs font-bold text-white bg-blue-600 rounded-full px-2.5 py-0.5"
                                    x-text="getReviewTaxSendCount() === getReviewTaxBillCount() ? getReviewTaxBillCount() + ' dòng' : getReviewTaxSendCount() + '/' + getReviewTaxBillCount() + ' dòng gửi'"></span>
                            </div>
                            <div class="divide-y divide-gray-100">
                                <template x-for="it in (itemReview.taxBillItems || [])" :key="'tax_' + it.item_id">
                                    <button type="button" x-on:click="askMoveReviewLine(it, 'to_promo')"
                                        :title="canToggleReviewTaxLine(it) ? 'Bấm để chuyển dòng này sang bill Z (xử lý nội bộ)' : getReviewLineLockNote(it)"
                                        class="w-full text-left px-3 py-2 hover:bg-blue-50/60 flex items-start gap-2">
                                        <!-- Dấu theo TRẠNG THÁI: ✓ có khai thuế · ✗ không khai.
                                             Ổ khoá tách riêng cho biết dòng nào bấm đổi được. -->
                                        <span class="flex-shrink-0 mt-0.5 text-base font-bold leading-none"
                                            :class="it.excluded ? 'text-rose-500' : 'text-blue-600'"
                                            x-text="it.excluded ? '✗' : '✓'"></span>
                                        <span x-show="!canToggleReviewTaxLine(it)"
                                            class="flex-shrink-0 mt-0.5 text-[11px] leading-none text-gray-400">🔒</span>
                                        <span class="min-w-0 flex-1">
                                            <span class="block text-sm text-gray-800 truncate"
                                                x-text="it.name || ('Item #' + it.item_id)"></span>
                                            <span class="block text-xs text-gray-500 font-mono"
                                                x-text="(it.sku || '') + ' · SL ' + (window.tgsFmtNum ? window.tgsFmtNum(it.quantity) : it.quantity)"></span>
                                        </span>
                                        <span x-show="it.is_gift"
                                            class="flex-shrink-0 text-[10px] font-bold text-emerald-700 bg-emerald-100 border border-emerald-300 rounded px-1.5 py-0.5">TẶNG 0đ</span>
                                    </button>
                                </template>
                                <div x-show="getReviewTaxBillCount() === 0" class="px-3 py-4 text-center">
                                    <p class="text-sm font-semibold text-gray-700">Không có dòng nào phải gửi thuế</p>
                                    <p class="text-xs text-gray-500 mt-1">Cả đơn nằm ở bill Z, xử lý nội bộ.
                                        Bill chính vẫn được lưu trong sổ.</p>
                                </div>
                            </div>
                        </div>

                        <!-- BILL 2: hàng mã Z -->
                        <div x-show="getReviewPromoBillCount() > 0" x-cloak
                            class="rounded-xl border-2 border-purple-300 bg-white overflow-hidden">
                            <div class="px-3 py-2 bg-purple-50 border-b border-purple-200 flex items-center justify-between gap-2">
                                <div class="min-w-0">
                                    <p class="text-sm font-bold text-purple-900 flex items-center gap-1.5">
                                        <span class="inline-block h-2 w-2 rounded-full bg-purple-600"></span>
                                        Bill khuyến mãi (mã Z) — KHÔNG gửi thuế
                                    </p>
                                    <p class="text-xs text-purple-700 font-mono truncate"
                                        x-text="itemReview.promoSplit ? itemReview.promoSplit.sale_code : (getReviewTaxSendCount() === 0 ? 'Đơn toàn hàng mã Z — không gửi thuế' : 'Chưa tách phiếu (đơn cũ)')"></p>
                                </div>
                                <span class="flex-shrink-0 text-xs font-bold text-white bg-purple-600 rounded-full px-2.5 py-0.5"
                                    x-text="getReviewPromoBillCount() + ' dòng'"></span>
                            </div>
                            <div class="divide-y divide-gray-100">
                                <template x-for="it in (itemReview.promoBillItems || [])" :key="'promo_' + it.item_id">
                                    <!-- MỘT CHIỀU: mọi dòng ở bill Z đều KHOÁ, không kéo lại bill
                                         chính ở đây. Bấm vào chỉ hiện lời nhắc nhờ kế toán. -->
                                    <button type="button" x-on:click="askMoveReviewLine(it, 'to_main')"
                                        :title="getReviewLineLockNote({ ...it, lockReason: it.lockReason || 'moved' })"
                                        class="w-full text-left px-3 py-2 flex items-start gap-2 bg-purple-50 hover:bg-purple-100">
                                        <span class="flex-shrink-0 mt-0.5 text-base font-bold leading-none text-rose-500">✗</span>
                                        <span class="flex-shrink-0 mt-0.5 text-[11px] leading-none text-gray-400">🔒</span>
                                        <span class="min-w-0 flex-1">
                                            <span class="block text-sm text-gray-800 truncate"
                                                x-text="it.name || ('Item #' + it.item_id)"></span>
                                            <span class="block text-xs text-gray-500 font-mono"
                                                x-text="(it.sku || '') + ' · SL ' + (window.tgsFmtNum ? window.tgsFmtNum(it.quantity) : it.quantity)"></span>
                                        </span>
                                        <span x-show="it.is_under24_promo_danger"
                                            class="flex-shrink-0 text-[10px] font-bold text-rose-700 bg-rose-100 border border-rose-300 rounded px-1.5 py-0.5">QUÀ SỮA &lt;24TH</span>
                                        <!-- Chỉ mã Z mới có chuyện "chưa tách". -->
                                        <span x-show="it.lockReason === 'z' && !it.is_under24_promo_danger && !it.from_split_ticket && getReviewTaxSendCount() > 0"
                                            class="flex-shrink-0 text-[10px] font-bold text-amber-700 bg-amber-100 border border-amber-300 rounded px-1.5 py-0.5">CHƯA TÁCH</span>
                                        <span x-show="it.lockReason === 'moved'"
                                            class="flex-shrink-0 text-[10px] font-bold text-slate-600 bg-slate-100 border border-slate-300 rounded px-1.5 py-0.5">NV CHUYỂN</span>
                                    </button>
                                </template>
                            </div>
                            <p class="px-3 py-2 text-xs text-purple-700 bg-purple-50/60 border-t border-purple-200">
                                Phiếu này vẫn in bill cho khách và vẫn nằm trong sổ, chỉ không kèm lên hoá đơn thuế.
                                <strong>Không đưa dòng nào từ bill Z về bill chính ở đây được</strong> — dù hệ thống
                                tự tách hay <strong>NV CHUYỂN</strong>. Cần khai lại lên hoá đơn thuế thì báo
                                <strong>kế toán chỉnh sổ</strong>.
                            </p>
                        </div>

                        <!-- CHẶN: còn mã Z nằm chung phiếu gửi thuế -->
                        <div x-show="hasReviewUnsplitPromoItems() && getReviewTaxSendCount() > 0" x-cloak
                            class="rounded-xl border-2 border-red-400 bg-red-50 px-4 py-3">
                            <p class="text-sm font-bold text-red-900">⚠ Có mã hàng đuôi Z chưa được tách khỏi phiếu này</p>
                            <p class="text-xs text-red-800 mt-1">
                                <span x-text="getReviewUnsplitPromoLabel()"></span>
                                — không gửi lên cơ quan thuế được. Cần bộ phận cấu hình chính sách xử lý mã hàng
                                rồi mới gửi lại.
                            </p>
                        </div>

                        <!-- Đơn TOÀN mã Z -->
                        <div x-show="itemReview.isPromoSplitSale || (getReviewTaxSendCount() === 0 && getReviewPromoBillCount() > 0)"
                            x-cloak class="rounded-xl border-2 border-purple-400 bg-purple-50 px-4 py-3">
                            <p class="text-sm font-bold text-purple-900">Đơn hàng mã Z — không cần qua thuế</p>
                            <p class="text-xs text-purple-800 mt-1">
                                Toàn bộ đơn là hàng mã Z nên không phát hành hoá đơn.
                            </p>
                        </div>

                        <!-- Bước xác nhận: CHỈ hỏi lại khi có hàng dưới 24 tháng -->
                        <div x-show="itemReview.confirmStep" x-cloak
                            class="rounded-xl border-2 border-orange-400 bg-orange-50 px-4 py-4">
                            <p class="text-sm font-bold text-orange-900 flex items-center gap-2">
                                <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 flex-shrink-0" fill="none"
                                    viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round"
                                        d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z" />
                                </svg>
                                Đơn có sản phẩm dưới 24 tháng — kiểm tra lại rồi Enter lần nữa
                            </p>
                            <p class="mt-2 text-xs text-orange-800">
                                Hoá đơn gửi lại vẫn chỉ gồm <strong x-text="getReviewTaxSendCount()"></strong> dòng của
                                bill thuế; hàng mã Z không kèm theo.
                            </p>
                        </div>

                        <!-- Lỗi thiếu ô đã dán ngay dưới đúng ô rồi; đây chỉ lo lỗi chung. -->
                        <div x-show="itemReview.message && !itemReview.messageField" class="text-sm text-red-600 bg-red-50 border border-red-200 rounded-lg px-3 py-2" x-text="itemReview.message"></div>

                    </div>
                </template>
                    </div>
                </div><!-- /LEFT -->

                <!-- RIGHT: invoice preview -->
                <div class="flex-1 bg-gray-100 overflow-y-auto">
                    <div class="p-5">
                        <div class="flex items-center gap-2 mb-4">
                            <div class="h-px flex-1 bg-gray-300"></div>
                            <span class="text-xs text-gray-500 bg-white px-3 py-1 rounded-full border border-gray-300 shadow-sm whitespace-nowrap">PREVIEW — Hóa đơn dự kiến gửi lên CQT</span>
                            <div class="h-px flex-1 bg-gray-300"></div>
                        </div>

                        <!-- Invoice paper -->
                        <div class="bg-white shadow-lg border border-gray-400 relative overflow-hidden mx-auto" style="max-width:860px;font-family:'Manrope',sans-serif;">
                            <!-- Watermark -->
                            <div class="absolute inset-0 flex items-center justify-center pointer-events-none select-none" style="z-index:0;opacity:0.05;">
                                <img src="<?php echo esc_url(content_url('plugins/tgs-viettel-invoice/logo-bg-tgs.png')); ?>" alt="" style="width:55%;max-width:380px;" onerror="this.style.display='none'">
                            </div>
                            <!-- Loading overlay -->
                            <div x-show="itemReview.isLoading" class="absolute inset-0 bg-white flex items-center justify-center" style="z-index:10;">
                                <div class="flex items-center gap-3 text-blue-500">
                                    <svg class="animate-spin h-6 w-6" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"></path></svg>
                                    <span style="font-size:13px;">Đang tải dữ liệu hóa đơn...</span>
                                </div>
                            </div>

                            <div class="relative p-5" style="z-index:1;">
                                <!-- Row 1: Logo | Title | Ký hiệu/Số -->
                                <div style="display:flex;align-items:flex-start;gap:12px;margin-bottom:10px;">
                                    <div style="flex-shrink:0;width:110px;">
                                        <img src="<?php echo esc_url(content_url('plugins/tgs-viettel-invoice/logo-top.png')); ?>" alt="Logo" style="max-height:48px;max-width:110px;object-fit:contain;" onerror="this.style.display='none'">
                                    </div>
                                    <div style="flex:1;text-align:center;">
                                        <p style="font-size:17px;font-weight:700;text-transform:uppercase;letter-spacing:0.5px;margin:0;">HÓA ĐƠN GIÁ TRỊ GIA TĂNG</p>
                                        <p style="font-size:11px;font-style:italic;color:#555;margin:2px 0;">(Bản thể hiện của hóa đơn điện tử)</p>
                                        <p style="font-size:11px;margin:2px 0;" x-text="window.tgsFmtInvoiceDate ? window.tgsFmtInvoiceDate(itemReview.sale_date) : ''"></p>
                                        <p style="font-size:10px;color:#d97706;margin:2px 0;">Mã CQT: [PREVIEW — chưa phát hành]</p>
                                    </div>
                                    <div style="flex-shrink:0;text-align:right;font-size:11px;width:150px;">
                                        <p style="margin:0;">Ký hiệu: <strong>1C26MPT</strong></p>
                                        <p style="margin:2px 0;">Số: <strong>--</strong></p>
                                        <p x-show="itemReview.sale_code" style="font-size:10px;color:#6b7280;margin:0;">Ref: <span x-text="itemReview.sale_code"></span></p>
                                    </div>
                                </div>

                                <!-- Seller info -->
                                <table style="width:100%;border-collapse:collapse;font-size:11px;margin-bottom:5px;">
                                    <tr><td style="border:1px solid #555;padding:5px 7px;">
                                        <strong style="text-transform:uppercase;">Đơn vị bán hàng: <?php echo esc_html(get_bloginfo('name')); ?></strong><br>
                                        Mã số thuế: <?php echo esc_html(get_option('tgs_shop_tax_code', '---')); ?><br>
                                        Địa chỉ: <?php echo esc_html(get_option('tgs_shop_address', '')); ?><br>
                                        Điện thoại: <?php echo esc_html(get_option('tgs_shop_phone', '')); ?>
                                    </td></tr>
                                </table>

                                <!-- Buyer info -->
                                <table style="width:100%;border-collapse:collapse;font-size:11px;margin-bottom:5px;">
                                    <tr><td style="border:1px solid #555;padding:5px 7px;">
                                        <div style="display:grid;grid-template-columns:1fr 1fr;gap:2px 16px;">
                                            <div>Họ tên người mua: <strong x-text="taxPreviewBuyerName()"></strong></div>
                                            <div>Tên đơn vị: <span x-text="window.tgsIsRetailBuyer((itemReview.customerForm?.customer_name || itemReview.customer?.name || ''), (itemReview.customerForm?.tax_code || itemReview.customer?.tax_code || '')) ? 'Bán cho người tiêu dùng' : (itemReview.customerForm?.company_name || itemReview.customer?.company_name || '')"></span></div>
                                            <div>Mã số thuế: <span x-text="itemReview.customerForm?.tax_code || itemReview.customer?.tax_code || ''"></span></div>
                                            <div>Địa chỉ: <span x-text="itemReview.customerForm?.address || itemReview.customer?.address || ''"></span></div>
                                            <div>Điện thoại: <span x-text="itemReview.customerForm?.phone || itemReview.customer?.phone || ''"></span></div>
                                            <div>Email: <span x-text="itemReview.customerForm?.email || itemReview.customer?.email || ''"></span></div>
                                        </div>
                                    </td></tr>
                                </table>

                                <!-- Items table -->
                                <table style="width:100%;border-collapse:collapse;font-size:11px;margin-bottom:5px;">
                                    <thead>
                                        <tr style="background:#f3f4f6;">
                                            <th style="border:1px solid #555;padding:4px 5px;text-align:center;width:26px;">STT</th>
                                            <th style="border:1px solid #555;padding:4px 5px;text-align:left;">Tên hàng hóa, dịch vụ</th>
                                            <th style="border:1px solid #555;padding:4px 5px;text-align:center;width:46px;">ĐVT</th>
                                            <th style="border:1px solid #555;padding:4px 5px;text-align:center;width:34px;">SL</th>
                                            <th style="border:1px solid #555;padding:4px 5px;text-align:right;width:88px;">Đơn giá</th>
                                            <th style="border:1px solid #555;padding:4px 5px;text-align:right;width:88px;">Thành tiền</th>
                                            <th style="border:1px solid #555;padding:4px 5px;text-align:center;width:50px;">Thuế suất</th>
                                            <th style="border:1px solid #555;padding:4px 5px;text-align:right;width:78px;">Tiền thuế</th>
                                            <th style="border:1px solid #555;padding:4px 5px;text-align:right;width:88px;">TT sau thuế</th>
                                        </tr>
                                        <tr style="font-size:9px;color:#999;text-align:center;">
                                            <td style="border:1px solid #bbb;padding:1px;">1</td><td style="border:1px solid #bbb;padding:1px;">2</td>
                                            <td style="border:1px solid #bbb;padding:1px;">3</td><td style="border:1px solid #bbb;padding:1px;">4</td>
                                            <td style="border:1px solid #bbb;padding:1px;">5</td><td style="border:1px solid #bbb;padding:1px;">6=4×5</td>
                                            <td style="border:1px solid #bbb;padding:1px;">7</td><td style="border:1px solid #bbb;padding:1px;">8=6×7</td>
                                            <td style="border:1px solid #bbb;padding:1px;">9=6+8</td>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <template x-if="(itemReview._preview?.lines?.length || 0) > 0">
                                            <template x-for="line in (itemReview._preview?.lines || [])" :key="line.lineNumber">
                                                <tr :style="line.is_gift ? 'background:#f0fdf4;' : ''">
                                                    <td style="border-bottom:1px solid #e5e7eb;padding:4px 5px;text-align:center;" x-text="line.lineNumber"></td>
                                                    <td style="border-bottom:1px solid #e5e7eb;padding:4px 5px;"><span x-text="line.name"></span><div x-show="line.discountText" style="font-size:10px;color:#d97706;" x-text="line.discountText"></div><span x-show="line.is_gift" style="font-size:10px;color:#059669;margin-left:4px;">(KM)</span></td>
                                                    <td style="border-bottom:1px solid #e5e7eb;padding:4px 5px;text-align:center;" x-text="line.unit || ''"></td>
                                                    <td style="border-bottom:1px solid #e5e7eb;padding:4px 5px;text-align:center;" x-text="line.qty"></td>
                                                    <td style="border-bottom:1px solid #e5e7eb;padding:4px 5px;text-align:right;" x-text="window.tgsFmtNum(line.unitPrice)"></td>
                                                    <td style="border-bottom:1px solid #e5e7eb;padding:4px 5px;text-align:right;" x-text="window.tgsFmtNum(line.lineWithout)"></td>
                                                    <td style="border-bottom:1px solid #e5e7eb;padding:4px 5px;text-align:center;" x-text="line.taxPct === null ? 'Chưa khai' : (line.taxPct === 'KCT' ? 'KCT' : line.taxPct + '%')"></td>
                                                    <td style="border-bottom:1px solid #e5e7eb;padding:4px 5px;text-align:right;" x-text="window.tgsFmtNum(line.taxAmt)"></td>
                                                    <td style="border-bottom:1px solid #e5e7eb;padding:4px 5px;text-align:right;" x-text="window.tgsFmtNum(line.lineWith)"></td>
                                                </tr>
                                            </template>
                                        </template>
                                        <template x-if="!(itemReview._preview?.lines?.length)">
                                            <tr><td colspan="9" style="padding:14px;text-align:center;color:#9ca3af;font-style:italic;font-size:11px;">(Tất cả hàng bị bỏ qua — hóa đơn sẽ không có nội dung)</td></tr>
                                        </template>
                                    </tbody>
                                    <tfoot>
                                        <tr style="font-weight:600;">
                                            <td colspan="5" style="border-top:1px solid #555;padding:5px;text-align:right;">Cộng tiền hàng hóa, dịch vụ:</td>
                                            <td style="border-top:1px solid #555;padding:5px;text-align:right;" x-text="window.tgsFmtNum(itemReview._preview?.sumWithout || 0)"></td>
                                            <td style="border-top:1px solid #555;"></td>
                                            <td style="border-top:1px solid #555;padding:5px;text-align:right;" x-text="window.tgsFmtNum(itemReview._preview?.sumTax || 0)"></td>
                                            <td style="border-top:1px solid #555;"></td>
                                        </tr>
                                        <tr style="font-weight:700;font-size:12px;">
                                            <td colspan="8" style="padding:5px;text-align:right;">Tổng cộng tiền thanh toán:</td>
                                            <td style="padding:5px;text-align:right;color:#1e40af;" x-text="window.tgsFmtNum(itemReview._preview?.sumWith || 0)"></td>
                                        </tr>
                                    </tfoot>
                                </table>

                                <!-- Tax breakdown -->
                                <template x-if="(itemReview._preview?.taxBreakdowns || []).length > 0">
                                    <div style="display:flex;flex-direction:column;flex-wrap:wrap;gap:4px;font-size:11px;padding:6px 0;border-top:1px solid #e5e7eb;margin-bottom:10px;">
                                        <template x-for="bd in itemReview._preview.taxBreakdowns" :key="bd.taxPct">
                                            <div>
                                                Tổng tiền hàng chịu thuế GTGT <span x-text="bd.taxPct === null ? 'chưa khai' : (bd.taxPct === 'KCT' ? 'KCT (không chịu thuế)' : bd.taxPct + '%')"></span>: <strong x-text="window.tgsFmtNum(bd.taxableAmount || 0)"></strong>
                                                &nbsp;·&nbsp; Tiền thuế GTGT: <strong x-text="window.tgsFmtNum(bd.taxAmount || 0)"></strong>
                                            </div>
                                        </template>
                                    </div>
                                </template>
                                <template x-if="!(itemReview._preview?.taxBreakdowns || []).length">
                                    <div style="display:flex;flex-direction:column;flex-wrap:wrap;gap:4px;font-size:11px;padding:6px 0;border-top:1px solid #e5e7eb;margin-bottom:10px;">
                                        <div>Tổng tiền hàng: <strong x-text="window.tgsFmtNum(itemReview._preview?.sumWithout || 0)"></strong></div>
                                        <div>Tiền thuế: <strong x-text="window.tgsFmtNum(itemReview._preview?.sumTax || 0)"></strong></div>
                                    </div>
                                </template>

                                <!-- Signature row -->
                                <div style="display:flex;justify-content:space-between;font-size:11px;border-top:1px solid #e5e7eb;padding-top:8px;color:#6b7280;">
                                    <span>Người mua hàng<br><em style="color:#9ca3af;">(Ký, họ tên)</em></span>
                                    <span style="text-align:center;">Người bán hàng<br><em style="color:#d97706;">Chữ ký số: [PREVIEW — chưa phát hành]</em></span>
                                </div>
                            </div>
                        </div><!-- /invoice paper -->

                        <p class="text-center text-xs text-gray-400 mt-4 italic">Preview tham khảo — không lưu backend · Hóa đơn thực được phát hành sau khi bấm xác nhận gửi lại</p>
                    </div>
                </div><!-- /RIGHT -->

            </div><!-- /BODY -->

            <!-- ── FOOTER ── -->
            <div class="flex-shrink-0 flex items-center justify-between px-5 py-3 border-t bg-white gap-2">
                <span class="hidden sm:flex items-center gap-2 rounded-xl border-2 border-blue-500 bg-blue-50 px-3 py-1.5">
                    <kbd class="px-2.5 py-1 rounded-lg bg-blue-600 text-white font-sans text-sm font-extrabold shadow-sm">Enter</kbd>
                    <span class="text-sm font-bold text-blue-900"
                        x-text="getReviewTaxSendCount() === 0 ? 'đơn toàn mã Z — không thuộc diện gửi thuế' : (hasReviewUnsplitPromoItems() ? 'không gửi được — đơn còn mã Z' : 'để gửi lại lên cơ quan thuế')"></span>
                </span>
                <div class="flex flex-wrap gap-2 ml-auto">
                    <button type="button" x-on:click="closeItemReview()" :disabled="itemReview.isSaving"
                        class="px-4 py-2 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 hover:bg-gray-100 disabled:opacity-60">
                        Hủy
                    </button>
                    <button type="button" x-show="itemReview.confirmStep" x-on:click="itemReview.confirmStep = false" :disabled="itemReview.isSaving"
                        class="px-4 py-2 border border-orange-300 bg-orange-50 rounded-lg text-sm font-medium text-orange-700 hover:bg-orange-100 disabled:opacity-60">
                        Quay lại điều chỉnh
                    </button>
                    <button type="button" x-show="!itemReview.isLoading" x-on:click="proceedItemReview()" :disabled="itemReview.isSaving"
                        :disabled="itemReview.isSaving || hasReviewUnsplitPromoItems() || getReviewTaxSendCount() === 0"
                        :style="itemReview.confirmStep ? 'background:#ea580c;' : 'background:#2563eb;'"
                        class="px-4 py-2 rounded-lg text-sm font-semibold text-white hover:opacity-90 disabled:opacity-60 flex items-center gap-2">
                        <svg x-show="itemReview.isSaving" class="animate-spin h-4 w-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"></path>
                        </svg>
                        <span x-show="itemReview.isSaving">Đang xử lý...</span>
                        <span x-show="!itemReview.isSaving && itemReview.confirmStep">Đã kiểm tra — gửi lại lên
                            thuế</span>
                        <span
                            x-show="!itemReview.isSaving && !itemReview.confirmStep && !hasReviewUnsplitPromoItems()">Gửi
                            lại lên cơ quan thuế →</span>
                        <!-- Còn mã Z: nút bị khoá, nói luôn lý do trên mặt nút -->
                        <span x-show="!itemReview.isSaving && !itemReview.confirmStep && hasReviewUnsplitPromoItems()"
                            x-cloak>Đơn còn mã Z — không gửi được</span>
                    </button>
                </div>
            </div>

        </div><!-- /full-height shell -->
    </div>
    <!-- ── Item Review Modal END ──────────────────────────────────────── -->

    <!-- ── PDF Preview Modal ──────────────────────────────────────────── -->
    <div x-show="pdfPreview.show" class="fixed inset-0 flex items-center justify-center p-1" style="z-index: 1090;" x-cloak>
        <div class="fixed inset-0 bg-black bg-opacity-60" x-on:click="closePdfPreview()"></div>
        <div class="relative bg-white rounded-xl w-full h-full shadow-2xl overflow-hidden flex flex-col"
            style="max-width: none;">
            <div class="px-3 sm:px-4 py-2 border-b bg-slate-50 flex items-center justify-between gap-3">
                <div class="min-w-0 flex flex-wrap items-center gap-x-4 gap-y-0.5">
                    <h3 class="text-base font-semibold text-slate-900 whitespace-nowrap">Xem file PDF hóa đơn</h3>
                    <p class="text-xs sm:text-sm text-slate-600 truncate">
                        Mã đơn: <span class="font-medium" x-text="pdfPreview.saleCode || '-'"></span>
                        <span class="mx-2">·</span>
                        Số hóa đơn: <span class="font-medium" x-text="pdfPreview.invoiceNo || '-'"></span>
                    </p>
                </div>
                <button type="button" x-on:click="closePdfPreview()" class="text-slate-400 hover:text-slate-700">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <div class="flex-1 min-h-0 bg-slate-100 p-1 sm:p-2 overflow-hidden">
                <div x-show="pdfPreview.isLoading" class="h-full flex items-center justify-center text-slate-500 text-sm">
                    Đang tải file PDF từ Viettel...
                </div>
                <div x-show="!pdfPreview.isLoading && !pdfPreview.pdfDataUrl" class="h-full flex items-center justify-center">
                    <div class="max-w-lg rounded-xl border border-rose-300 bg-white p-6 text-center shadow-sm">
                        <p class="text-sm font-semibold text-rose-700">Không thể hiển thị PDF</p>
                        <p class="mt-2 text-sm text-slate-600 whitespace-pre-wrap break-words" x-text="pdfPreview.message || 'Lỗi khi gọi API lấy PDF.'"></p>
                    </div>
                </div>
                <iframe x-show="!pdfPreview.isLoading && pdfPreview.pdfDataUrl"
                    :src="pdfPreview.pdfDataUrl"
                    class="w-full h-full rounded-lg bg-white border border-slate-200"></iframe>
            </div>

            <div class="px-3 sm:px-4 py-2 border-t bg-slate-50 flex items-center justify-between gap-3">
                <div class="text-xs text-slate-500" x-show="pdfPreview.fileName">
                    File: <span class="font-medium" x-text="pdfPreview.fileName"></span>
                </div>
                <div class="flex items-center gap-2 ml-auto">
                    <a x-show="pdfPreview.pdfDataUrl"
                        :href="pdfPreview.pdfDataUrl"
                        :download="pdfPreview.fileName || 'invoice.pdf'"
                        class="px-3 py-1.5 rounded-lg border border-slate-300 text-sm font-medium text-slate-700 hover:bg-slate-100">
                        Tải PDF
                    </a>
                    <button type="button" x-on:click="closePdfPreview()"
                        class="px-3 py-1.5 rounded-lg bg-slate-800 text-sm font-medium text-white hover:bg-slate-900">
                        Đóng
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- ── CQT Detail Modal ───────────────────────────────────────────── -->
    <div x-show="cqt.showModal" class="fixed inset-0 flex items-center justify-center p-4" style="z-index: 1080;" x-cloak>
        <div class="fixed inset-0 bg-black bg-opacity-50" x-on:click="closeCqtModal()"></div>
        <div class="relative bg-white rounded-2xl w-full max-w-xl shadow-xl overflow-hidden">
            <div class="px-6 py-4 border-b bg-gray-50">
                <h3 class="text-lg font-semibold text-gray-900">Chi tiết hóa đơn điện tử</h3>
                <p class="text-sm text-gray-600 mt-1">Mã đơn: <span class="font-medium" x-text="cqt.saleCode || '-'"></span></p>
            </div>

            <div class="p-6 space-y-4 overflow-y-auto" style="max-height: 65vh;">
                <div class="rounded-lg border border-slate-200 bg-slate-50 px-4 py-3 text-sm text-slate-700">
                    Xem trạng thái &amp; lịch sử gửi hóa đơn của đơn hàng này.
                </div>

                <!-- Latest invoice snapshot -->
                <div class="rounded-lg border border-gray-200 bg-white px-4 py-3">
                    <div class="flex items-center justify-between gap-3">
                        <p class="text-sm font-semibold text-gray-800">Trạng thái gần nhất</p>
                        <button type="button" x-on:click="fetchCqtLogs()" :disabled="cqt.isLoadingLogs"
                            class="text-xs px-2 py-1 border border-gray-300 rounded text-gray-600 hover:bg-gray-100 disabled:opacity-60">
                            Làm mới log
                        </button>
                    </div>

                    <div x-show="cqt.isLoadingLogs" class="mt-2 text-xs text-gray-500">Đang tải log...</div>

                    <template x-if="cqt.latestInvoice">
                        <div class="mt-3 grid grid-cols-1 sm:grid-cols-2 gap-2 text-sm">
                            <div class="rounded border border-gray-100 bg-gray-50 px-3 py-2">
                                <span class="text-gray-500">State:</span>
                                <span class="ml-1 inline-flex items-center px-2 py-0.5 text-xs rounded-full border"
                                    :class="getStateClass(cqt.latestInvoice.invoice_state)"
                                    x-text="getStateLabel(cqt.latestInvoice.invoice_state)"></span>
                            </div>
                            <div class="rounded border border-gray-100 bg-gray-50 px-3 py-2">
                                <span class="text-gray-500">Transaction:</span>
                                <span class="font-medium ml-1 text-xs break-all" x-text="cqt.latestInvoice.issue_transaction_uuid || '-'"></span>
                            </div>
                            <div class="rounded border border-gray-100 bg-gray-50 px-3 py-2">
                                <span class="text-gray-500">Issue HTTP:</span>
                                <span class="font-medium ml-1" x-text="cqt.latestInvoice.issue_http_code || '-'"></span>
                            </div>
                            <div class="rounded border border-gray-100 bg-gray-50 px-3 py-2">
                                <span class="text-gray-500">CQT HTTP:</span>
                                <span class="font-medium ml-1" x-text="cqt.latestInvoice.cqt_http_code || '-'"></span>
                            </div>
                        </div>
                    </template>

                    <template x-if="!cqt.latestInvoice && !cqt.isLoadingLogs">
                        <p class="mt-2 text-xs text-gray-500">Chưa có log trước đó cho đơn này.</p>
                    </template>
                </div>

                <div x-show="cqt.statusMessage" class="text-sm text-red-600" x-text="cqt.statusMessage" x-cloak></div>

                <!-- Dev logs -->
                <div class="rounded-lg border border-gray-200 bg-gray-50 overflow-hidden">
                    <button type="button" x-on:click="cqt.showDevLogs = !cqt.showDevLogs"
                        class="w-full px-4 py-3 text-left text-sm font-semibold text-gray-700 hover:bg-gray-100 flex items-center justify-between">
                        <span>Nhật ký kỹ thuật (dev)</span>
                        <span x-text="cqt.showDevLogs ? 'Ẩn' : 'Hiện'"></span>
                    </button>

                    <div x-show="cqt.showDevLogs" class="px-4 pb-4 space-y-2 max-h-64 overflow-y-auto">
                        <template x-if="!Array.isArray(cqt.logs) || cqt.logs.length === 0">
                            <p class="text-xs text-gray-500">Chưa có bản ghi log.</p>
                        </template>
                        <template x-for="log in (cqt.logs || [])" :key="log.local_viettel_invoice_log_id">
                            <div class="rounded border border-gray-200 bg-white p-3">
                                <div class="flex items-center justify-between gap-2">
                                    <div class="text-xs text-gray-500" x-text="log.created_at || '-'"></div>
                                    <span class="text-xs px-2 py-0.5 rounded border"
                                        :class="log.error_message ? 'border-red-300 text-red-700 bg-red-50' : 'border-emerald-300 text-emerald-700 bg-emerald-50'"
                                        x-text="log.error_message ? 'Lỗi' : 'OK'"></span>
                                </div>
                                <div class="mt-2 text-sm text-gray-800">
                                    <span class="font-medium" x-text="log.step_name || log.action_name || 'step'"></span>
                                    <span class="text-gray-500"> · HTTP </span>
                                    <span class="font-medium" x-text="log.http_code || '-'"></span>
                                </div>
                                <div x-show="log.endpoint" class="mt-1 text-xs text-gray-400 break-all" x-text="log.endpoint" x-cloak></div>
                                <div x-show="log.error_message" class="mt-1 text-xs text-red-600" x-text="log.error_message" x-cloak></div>
                                <div x-show="log.response_payload" class="mt-2" x-cloak>
                                    <div class="text-xs text-gray-500 mb-1">Response từ Viettel:</div>
                                    <pre class="text-xs bg-gray-50 border border-gray-200 rounded p-2 overflow-x-auto whitespace-pre-wrap break-all max-h-40 overflow-y-auto"
                                        x-text="log.response_payload"></pre>
                                </div>
                            </div>
                        </template>
                    </div>
                </div>
            </div>

            <div class="px-6 py-4 border-t bg-gray-50 flex justify-end">
                <button type="button" x-on:click="closeCqtModal()"
                    class="px-5 py-2 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 hover:bg-gray-100">
                    Đóng
                </button>
            </div>
        </div>
    </div>

    <!-- ─── XEM LẠI BILL HÀNG ───
         Dùng lại đúng mẫu bill của POS (TGSReceiptTemplate) để nhân viên đối
         chiếu hàng hoá ngay trên màn gửi thuế, khỏi phải mở sang trang Đơn hàng. -->
    <div x-show="billModal.show" x-cloak class="fixed inset-0 flex items-center justify-center p-4"
        style="z-index: 1092;" role="dialog" aria-modal="true">
        <button type="button" class="fixed inset-0 bg-black bg-opacity-50" x-on:click="closeSaleBill()"
            aria-label="Đóng bill"></button>
        <div class="relative flex w-full max-w-md flex-col overflow-hidden rounded-xl border border-slate-300 bg-white shadow-2xl"
            style="max-height: 90vh;">
            <div class="flex items-center justify-between border-b border-slate-300 bg-slate-50 px-4 py-3">
                <div class="min-w-0">
                    <h2 class="text-base font-bold text-slate-900">Bill hàng</h2>
                    <p class="text-xs text-slate-500 font-mono truncate" x-text="billModal.saleCode || ''"></p>
                </div>
                <button type="button" class="pos-btn pos-btn-secondary" x-on:click="closeSaleBill()">Đóng</button>
            </div>

            <div x-show="billModal.promoNote" x-cloak
                class="mx-4 mt-3 rounded-lg border border-purple-300 bg-purple-50 px-3 py-2 text-xs text-purple-900"
                x-text="billModal.promoNote"></div>

            <div class="min-h-0 flex-1 overflow-y-auto px-4 py-3">
                <div x-show="billModal.isLoading" class="py-10 text-center text-slate-500">Đang tải bill...</div>
                <div x-show="billModal.error" x-cloak class="py-10 text-center text-rose-600" x-text="billModal.error">
                </div>
                <div x-show="!billModal.isLoading && !billModal.error" x-html="billModal.html"></div>
            </div>

            <div class="flex items-center justify-end gap-2 border-t border-slate-200 bg-slate-50 px-4 py-3">
                <button type="button" class="pos-btn pos-btn-secondary" x-on:click="printSaleBill()"
                    :disabled="billModal.isLoading || !!billModal.error">In bill</button>
            </div>
        </div>
    </div>

    <div x-show="ledgerDetail.show" x-cloak
        class="fixed inset-0 flex items-center justify-center p-4"
        style="z-index: 1090;" role="dialog" aria-modal="true"
        aria-labelledby="viettel-ledger-detail-title">
        <button type="button" class="fixed inset-0 bg-black bg-opacity-50"
            x-on:click="closeLedgerDetail()" aria-label="Đóng chi tiết chứng từ"></button>
        <div class="relative flex w-full max-w-lg flex-col overflow-hidden rounded-xl border border-slate-300 bg-white shadow-2xl"
            style="max-height: 90vh;">
            <div class="flex items-center justify-between border-b border-slate-300 bg-slate-50 px-4 py-3">
                <h2 id="viettel-ledger-detail-title" class="text-base font-bold text-slate-900"
                    x-text="ledgerDetail.title"></h2>
                <button type="button" class="pos-btn pos-btn-secondary" x-on:click="closeLedgerDetail()">Đóng</button>
            </div>
            <div class="min-h-0 flex-1 overflow-y-auto">
                <div x-show="ledgerDetail.isLoading" class="px-4 py-10 text-center text-slate-500">
                    Đang tải chi tiết...
                </div>
                <div x-show="ledgerDetail.error" class="px-4 py-10 text-center text-rose-600"
                    x-text="ledgerDetail.error"></div>
                <div x-show="!ledgerDetail.isLoading && !ledgerDetail.error"
                    x-html="ledgerDetail.html"></div>
            </div>
            <!-- Ghi chú: hóa đơn này đã được thay thế bằng số mới (nhập tay từ Viettel). -->
            <div x-show="ledgerDetail.item && ledgerDetail.item.replaced_from_no" x-cloak
                class="mx-4 mt-3 rounded-lg border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-800">
                ⚠ Hóa đơn này đã <strong>thay thế</strong> cho hóa đơn
                <strong x-text="ledgerDetail.item ? ledgerDetail.item.replaced_from_no : ''"></strong>.
            </div>
            <div class="flex flex-wrap items-center justify-end gap-2 border-t border-slate-300 bg-slate-50 p-4">
                <button type="button" x-show="ledgerDetail.item && ledgerDetail.item.document_type !== 'return_adjustment' && ledgerDetail.item.invoice_state === 'done' && ledgerDetail.item.invoice_no"
                    x-on:click="previewPdf(ledgerDetail.item)" class="pos-btn pos-btn-secondary text-sky-700">PDF xem nhanh</button>
                <button type="button" x-show="ledgerDetail.item && ledgerDetail.item.document_type !== 'return_adjustment' && ledgerDetail.item.invoice_state !== 'done'"
                    x-on:click="retryInvoiceFromLedgerDetail()"
                    :title="ledgerDetail.item && isPromoOnlyRow(ledgerDetail.item) ? getPromoBlockMessage(ledgerDetail.item) : 'Gửi lại hóa đơn lên cơ quan thuế'"
                    class="pos-btn pos-btn-secondary"
                    :class="ledgerDetail.item && isPromoOnlyRow(ledgerDetail.item) ? 'text-purple-700' : 'text-rose-700'">
                    <span x-text="ledgerDetail.item && isPromoOnlyRow(ledgerDetail.item) ? 'Không gửi được' : 'Gửi lại'"></span>
                </button>
                <!-- TRA SỐ VIETTEL: đơn phát hành hụt (Viettel chưa trả số hóa đơn) → tra theo mã giao dịch cũ,
                     KHÔNG tạo hóa đơn mới (tránh trùng), lấy số rồi gửi CQT. Chỉ hiện khi lỗi + chưa có số. -->
                <button type="button"
                    x-show="ledgerDetail.item && ledgerDetail.item.document_type !== 'return_adjustment' && ledgerDetail.item.invoice_state !== 'done' && !ledgerDetail.item.invoice_no && !isPromoOnlyRow(ledgerDetail.item)"
                    x-on:click="recoverInvoiceNoFromLedgerDetail()"
                    title="Đơn chưa được cấp số: tra số hóa đơn theo mã giao dịch cũ rồi gửi cơ quan thuế (KHÔNG tạo hóa đơn mới)."
                    class="pos-btn pos-btn-secondary text-amber-700">Tra số Viettel</button>
                <!-- TRA VIETTEL ĐỀN BÙ: đơn huỷ gửi thuế / chưa gửi mà hoá đơn đã lập bù trên Viettel → nhập SỐ HOÁ ĐƠN,
                     máy tra số đó trên Viettel, có thật thì gắn vào đơn + chốt "Thành công". KHÔNG gửi lại. -->
                <button type="button"
                    x-show="ledgerDetail.item && ledgerDetail.item.document_type !== 'return_adjustment' && ledgerDetail.item.invoice_state !== 'done' && !ledgerDetail.item.invoice_no && !isPromoOnlyRow(ledgerDetail.item)"
                    x-on:click="compensateInvoiceNoFromLedgerDetail()"
                    title="Hóa đơn đã lập bù trên Viettel: nhập số hóa đơn, máy tra trên Viettel rồi gắn vào đơn (đơn thành đã gửi thuế). KHÔNG gửi lại hóa đơn."
                    class="pos-btn pos-btn-secondary text-emerald-700">Tra Viettel đền bù</button>
                <!-- GỬI EMAIL (portal Viettel): gửi hóa đơn tới 1+ email BẤT KỲ, dùng chính hệ thống Viettel nên
                     đúng định dạng hóa đơn chính thức. Mở modal thêm/xóa địa chỉ. Cần bật + cấu hình tài khoản
                     portal ở "Cài đặt gửi mail" → mục 3. -->
                <button type="button" x-show="ledgerDetail.item && ledgerDetail.item.document_type !== 'return_adjustment' && ledgerDetail.item.invoice_state === 'done' && ledgerDetail.item.invoice_no"
                    x-on:click="openEmailModal(ledgerDetail.item)"
                    :disabled="statusPanel.emailSendingSaleLedgerId === Number(ledgerDetail.item ? ledgerDetail.item.sale_ledger_id : 0)"
                    title="Gửi hóa đơn qua email tới 1 hoặc nhiều địa chỉ (portal Viettel — đúng định dạng hóa đơn chính thức)."
                    class="pos-btn pos-btn-secondary text-emerald-700">
                    <span x-show="statusPanel.emailSendingSaleLedgerId !== Number(ledgerDetail.item ? ledgerDetail.item.sale_ledger_id : 0)">Gửi email</span>
                    <span x-show="statusPanel.emailSendingSaleLedgerId === Number(ledgerDetail.item ? ledgerDetail.item.sale_ledger_id : 0)">Đang gửi...</span>
                </button>
                <!-- NHẬP HĐ THAY THẾ: kế toán đã lập hóa đơn thay thế trên portal Viettel → nhập số mới
                     (có mật khẩu) để gắn vào phiếu, đẩy VAT/data VAT sẽ dùng đúng số mới. -->
                <button type="button" x-show="ledgerDetail.item && ledgerDetail.item.document_type !== 'return_adjustment' && ledgerDetail.item.invoice_state === 'done' && ledgerDetail.item.invoice_no"
                    x-on:click="importReplacement(ledgerDetail.item)"
                    title="Kế toán đã lập hóa đơn thay thế trên Viettel — nhập số hóa đơn mới để gắn vào phiếu (đẩy VAT/data VAT dùng số mới)."
                    class="pos-btn pos-btn-secondary text-indigo-700">Nhập HĐ thay thế</button>
                <!-- CẬP NHẬT NGÀY HĐ: khi HĐ thay thế lập sang ngày hôm sau, đổi ngày hóa đơn (chỉ ngày hiển thị,
                     KHÔNG đổi ngày tạo phiếu bán) để đẩy HTsoft VAT + DATA VAT khớp ngày HĐ thật. Có mật khẩu. -->
                <button type="button" x-show="ledgerDetail.item && ledgerDetail.item.document_type !== 'return_adjustment' && ledgerDetail.item.invoice_state === 'done' && ledgerDetail.item.invoice_no"
                    x-on:click="updateInvoiceDate(ledgerDetail.item)"
                    title="Đổi NGÀY hóa đơn (chỉ ngày hiển thị) — dùng khi HĐ thay thế lập sang ngày khác. Đẩy lại VAT/DATA VAT để đồng bộ ngày."
                    class="pos-btn pos-btn-secondary text-amber-700">Cập nhật ngày HĐ</button>
                <button type="button" x-show="ledgerDetail.item && ledgerDetail.item.document_type !== 'return_adjustment'"
                    x-on:click="viewDetail(ledgerDetail.item); closeLedgerDetail()" class="pos-btn pos-btn-secondary text-blue-700">Kiểm tra tính năng</button>
                <button type="button" x-show="ledgerDetail.item && ledgerDetail.item.document_type === 'return_adjustment'"
                    x-on:click="openReturnAdjustment(ledgerDetail.item); closeLedgerDetail()"
                    :disabled="statusPanel.returnLoadingQueueId === Number(ledgerDetail.item ? ledgerDetail.item.queue_id : 0)"
                    class="pos-btn pos-btn-secondary text-rose-700">
                    <span x-show="statusPanel.returnLoadingQueueId !== Number(ledgerDetail.item ? ledgerDetail.item.queue_id : 0)"
                        x-text="ledgerDetail.item ? (ledgerDetail.item.invoice_state === 'done' ? 'Xem chi tiết' : (ledgerDetail.item.invoice_state === 'error' ? 'Kiểm tra & gửi lại' : (ledgerDetail.item.invoice_state === 'blocked' ? 'Kiểm tra hóa đơn gốc' : 'Xem preview'))) : ''"></span>
                    <span x-show="statusPanel.returnLoadingQueueId === Number(ledgerDetail.item ? ledgerDetail.item.queue_id : 0)">Đang tải...</span>
                </button>
                <!-- Xem PDF hóa đơn ĐIỀU CHỈNH thực tế từ Viettel (chỉ khi đã phát hành CQT). -->
                <button type="button"
                    x-show="ledgerDetail.item && ledgerDetail.item.document_type === 'return_adjustment' && ledgerDetail.item.invoice_state === 'done'"
                    x-on:click="previewAdjustmentPdf(ledgerDetail.item)" class="pos-btn pos-btn-secondary text-sky-700">Xem PDF điều chỉnh</button>
            </div>
        </div>
    </div>

    <!-- ── MODAL: Gửi email hóa đơn (nhiều địa chỉ) qua portal Viettel ──────── -->
    <div x-show="emailModal.open" x-cloak
        class="fixed inset-0 flex items-center justify-center p-4"
        style="z-index:1100;background:rgba(15,23,42,.55);"
        x-on:click.self="closeEmailModal()"
        x-on:keydown.escape.window="closeEmailModal()">
        <div class="w-full max-w-md rounded-xl bg-white shadow-2xl">
            <div class="flex items-center justify-between border-b border-slate-200 px-5 py-3.5">
                <div class="flex items-center gap-2 font-semibold text-slate-800">
                    <i class="bx bx-envelope text-emerald-600 text-xl"></i>
                    <span>Gửi hóa đơn qua email</span>
                </div>
                <button type="button" class="text-slate-400 hover:text-slate-700 text-2xl leading-none"
                    x-on:click="closeEmailModal()" :disabled="emailModal.sending">&times;</button>
            </div>

            <div class="px-5 py-4">
                <p class="mb-1 text-sm text-slate-500">
                    Hóa đơn <span class="font-semibold text-slate-700" x-text="emailModal.code"></span> —
                    gửi tới một hoặc nhiều địa chỉ (qua hệ thống Viettel, đúng định dạng hóa đơn chính thức).
                </p>

                <div class="mt-3 space-y-2">
                    <template x-for="(email, i) in emailModal.emails" :key="i">
                        <div class="flex items-center gap-2">
                            <i class="bx bx-at text-slate-400 text-lg"></i>
                            <input type="email" x-model="emailModal.emails[i]"
                                :disabled="emailModal.sending"
                                placeholder="ten@email.com"
                                x-on:keydown.enter.prevent="addEmailRow()"
                                class="flex-1 rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:ring-1 focus:ring-emerald-500 outline-none">
                            <button type="button"
                                x-show="emailModal.emails.length > 1"
                                x-on:click="removeEmailRow(i)" :disabled="emailModal.sending"
                                title="Xóa dòng này"
                                class="flex h-8 w-8 items-center justify-center rounded-lg text-rose-500 hover:bg-rose-50">
                                <i class="bx bx-trash text-lg"></i>
                            </button>
                        </div>
                    </template>
                </div>

                <button type="button" x-on:click="addEmailRow()" :disabled="emailModal.sending"
                    class="mt-2 inline-flex items-center gap-1 text-sm font-medium text-emerald-700 hover:text-emerald-800">
                    <i class="bx bx-plus-circle text-base"></i> Thêm email
                </button>

                <div x-show="emailModal.error" x-cloak
                    class="mt-3 rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-sm text-rose-700"
                    x-text="emailModal.error"></div>
            </div>

            <div class="flex items-center justify-end gap-2 border-t border-slate-200 px-5 py-3.5">
                <button type="button" class="pos-btn pos-btn-secondary" x-on:click="closeEmailModal()"
                    :disabled="emailModal.sending">Hủy</button>
                <button type="button" class="pos-btn pos-btn-primary" x-on:click="submitEmailModal()"
                    :disabled="emailModal.sending">
                    <span x-show="!emailModal.sending"><i class="bx bx-send"></i> Gửi email</span>
                    <span x-show="emailModal.sending" x-cloak>Đang gửi...</span>
                </button>
            </div>
        </div>
    </div>

</div><!-- #tgs-pos-viettel-tax-page -->

<style>
    /* ── Dải tổng hợp: một hàng chip nhỏ, không phải thẻ thống kê ─────────── */
    .tax-summary {
        margin-bottom: 12px;
    }

    .tax-summary__row {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
    }

    .tax-summary__chip {
        display: inline-flex;
        align-items: baseline;
        gap: 5px;
        padding: 5px 11px;
        border: 1px solid #e2e8f0;
        border-radius: 999px;
        background: #f8fafc;
        font-size: 12.5px;
        color: #475569;
        white-space: nowrap;
    }

    .tax-summary__chip b {
        font-size: 14px;
        font-weight: 800;
        color: #0f172a;
    }

    .tax-summary__chip--ok {
        border-color: #a7f3d0;
        background: #ecfdf5;
        color: #047857;
    }

    .tax-summary__chip--ok b { color: #047857; }

    /* Việc quầy tự làm được — để nổi hơn hai nhóm còn lại */
    .tax-summary__chip--todo {
        border-color: #fcd34d;
        background: #fffbeb;
        color: #92400e;
    }

    .tax-summary__chip--todo b { color: #b45309; }

    .tax-summary__chip--err {
        border-color: #fecaca;
        background: #fef2f2;
        color: #b91c1c;
    }

    .tax-summary__chip--err b { color: #b91c1c; }

    /* Chờ hoá đơn gốc — quầy không tự lo được, nên KHÔNG tô như việc phải làm */
    .tax-summary__chip--wait {
        border-color: #ddd6fe;
        background: #f5f3ff;
        color: #6d28d9;
    }

    .tax-summary__chip--wait b { color: #6d28d9; }

#tgs-pos-viettel-tax-page.pos-viettel-report {
    padding: 0.5rem 0.75rem 0.75rem;
}
#tgs-pos-viettel-tax-page .pos-viettel-filter {
    margin-bottom: 0.5rem;
}
#tgs-pos-viettel-tax-page .pos-viettel-filter-button {
    width: 100%;
    margin-top: 0;
}
#tgs-pos-viettel-tax-page .pos-viettel-textmark {
    display: inline;
    max-width: 100%;
    border: 0;
    background: transparent;
    padding: 0;
    white-space: nowrap;
}
#tgs-pos-viettel-tax-page .pos-viettel-action-link {
    display: inline;
    height: auto;
    border: 0;
    background: transparent;
    padding: 0;
    font-size: 12px;
    font-weight: 700;
    line-height: 1.25;
    white-space: nowrap;
    cursor: pointer;
}
#tgs-pos-viettel-tax-page .pos-viettel-action-link:hover {
    text-decoration: underline;
}
#tgs-pos-viettel-tax-page .pos-viettel-action-link:disabled {
    cursor: not-allowed;
    text-decoration: none;
}
#tgs-pos-viettel-tax-page .pos-viettel-table-wrap {
    max-height: calc(100vh - 210px);
    min-height: 300px;
}
#tgs-pos-viettel-tax-page .pos-viettel-table {
    /* 54 (STT lưới tự chèn) + 120 + 140 + 150 + 110 + 150 + 220. */
    width: 944px;
    min-width: 944px;
    table-layout: fixed;
}
#tgs-pos-viettel-tax-page .pos-viettel-table th,
#tgs-pos-viettel-tax-page .pos-viettel-table td {
    overflow: hidden;
    padding-top: 5px;
    padding-bottom: 5px;
    line-height: 1.25;
    text-overflow: ellipsis;
    vertical-align: middle;
    white-space: nowrap;
}
#tgs-pos-viettel-tax-page .pos-viettel-table tbody tr {
    height: 39px;
}
#tgs-pos-viettel-tax-page .pos-viettel-table .pos-viettel-error-cell {
    max-width: 260px;
}
#tgs-pos-viettel-tax-page .pos-viettel-table p,
#tgs-pos-viettel-tax-page .pos-viettel-table div,
#tgs-pos-viettel-tax-page .pos-viettel-table span {
    max-width: 100%;
}
#tgs-pos-viettel-tax-page .pos-viettel-table td > p,
#tgs-pos-viettel-tax-page .pos-viettel-table td > div:not(.flex) {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
#tgs-pos-viettel-tax-page .pos-viettel-table .flex {
    flex-wrap: nowrap;
    overflow: visible;
}
#tgs-pos-viettel-tax-page .pos-viettel-table .pos-btn {
    height: 28px;
    padding: 0 9px;
    font-size: 12px;
    white-space: nowrap;
}
@media (max-width: 900px) {
    #tgs-pos-viettel-tax-page .pos-viettel-filter-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

/*
 * ═══════════════════════════════════════════════════════════════════════════
 * LỚP ĐIỆN THOẠI — PHẢI ĐẶT CUỐI FILE
 * ═══════════════════════════════════════════════════════════════════════════
 *
 * @media KHÔNG cộng thêm độ ưu tiên. Khối này gỡ mấy luật khai bằng bộ chọn
 * có ID ở trên, mà chúng cùng độ ưu tiên với nó — nên thắng thua quyết bởi
 * THỨ TỰ VIẾT. Đặt khối này lên trên là nó bị đè, và mọi thứ trông y như chưa
 * sửa gì: hàng vẫn khoá 39px, chữ vẫn chồng chữ.
 *
 * Thêm luật gỡ mới thì thêm vào đây, đừng chèn ngược lên trên.
 */
@media (max-width: 700px) {
    #tgs-pos-viettel-tax-page .pos-viettel-table {
        width: 100%;
        min-width: 0;
    }

    /*
     * HAI LUẬT DƯỚI ĐÂY LÀ THỨ THẬT SỰ LÀM CHỮ CHỒNG CHỮ.
     *
     *   tbody tr { height: 39px }  — khoá cứng chiều cao một hàng
     *   td { white-space: nowrap } — cấm xuống dòng
     *
     * Bày thành thẻ thì một hàng phải cao bằng bảy dòng thông tin xếp dọc. Bị
     * khoá ở 39px thì nội dung tràn ra ngoài hàng và đè lên hàng kế tiếp —
     * đúng cảnh các nhãn LOẠI CHỨNG TỪ / MÃ CHỨNG TỪ / THAO TÁC chồng lên nhau.
     *
     * Phải gỡ ở ĐÂY chứ không gỡ được ở CSS chung: cả hai khai bằng bộ chọn có
     * ID (1,1,1), còn lớp điện thoại dùng chung chỉ (0,2,1).
     */
    #tgs-pos-viettel-tax-page .pos-viettel-table tbody tr {
        height: auto;
    }

    #tgs-pos-viettel-tax-page .pos-viettel-table th,
    #tgs-pos-viettel-tax-page .pos-viettel-table td {
        overflow: visible;
        white-space: normal;
        text-overflow: clip;
        max-width: none;
        vertical-align: baseline;
    }

    /* Ô lỗi bỏ trần 260px, cho chữ chạy hết bề ngang thẻ */
    #tgs-pos-viettel-tax-page .pos-viettel-table .pos-viettel-error-cell {
        max-width: none;
    }
}

</style>

<script>
/* ── Invoice preview helpers (mirrors pos-layout-tailwind.php) ── */
/* Số chữ số thập phân của đơn giá do phía Viettel cấu hình, KHÔNG cố định —
   lấy thẳng từ nơi giữ luật để xem trước không lệch với payload gửi đi. */
window.tgsInvoiceUnitPriceDecimals = <?php echo (int) (class_exists('TGS_Viettel_Invoice_Flow_Service')
    ? TGS_Viettel_Invoice_Flow_Service::unit_price_decimals()
    : 0); ?>;
/* Số chữ số của TIỀN DÒNG (Thành tiền trước thuế, Tiền thuế) — mặc định 0, tức
   luôn tròn đồng, KHÁC với số chữ số của đơn giá ở trên.
   Xem TGS_Viettel_Invoice_Flow_Service::LINE_AMOUNT_DECIMALS. */
window.tgsInvoiceLineAmountDecimals = <?php echo (int) (class_exists('TGS_Viettel_Invoice_Flow_Service')
    ? TGS_Viettel_Invoice_Flow_Service::line_amount_decimals()
    : 0); ?>;

// Tối đa 2 số lẻ cho ĐƠN GIÁ; tiền dòng đã tròn đồng sẵn từ apiLineAmounts nên
// hiện ra vẫn là số nguyên, không thừa số 0.
window.tgsFmtNum = function(n) { return (parseFloat(n) || 0).toLocaleString('vi-VN', { minimumFractionDigits: 0, maximumFractionDigits: 2 }); };
window.tgsFmtInvoiceDate = function(s) {
    var d = s ? new Date(s) : new Date();
    if (isNaN(d.getTime())) d = new Date();
    return 'Ngày ' + d.getDate() + ' tháng ' + (d.getMonth() + 1) + ' năm ' + d.getFullYear();
};
window.tgsCalcInvoicePreview = function(giftItems, mainItems, under24MainSkus) {
    var u24 = {};
    if (Array.isArray(under24MainSkus)) { for (var i = 0; i < under24MainSkus.length; i++) u24[under24MainSkus[i]] = true; }
    /*
     * ⚠️ Bản xem trước phải ra ĐÚNG số sẽ gửi đi — dựng lại y hệt
     * TGS_Viettel_Invoice_Flow_Service::build_issue_payload_from_filtered():
     * tiền hàng sau CK = SL × giá gốc − CK cả dòng; đơn giá gửi thuế = chia SL;
     * tiền dòng gồm thuế làm tròn từ (sau CK × (1 + thuế%)); thuế là phần hiệu.
     * KHÔNG đọc price_after_discount (bẫy 7.1) hay discount_value (cột ngừng dùng).
     */
    function lineAfterDiscount(it, qty) {
        if (it.is_gift) return 0;
        var gross = qty * (parseFloat(it.price) || 0);
        var discountAmount = parseFloat(it.discount_amount) || 0;
        return Math.max(0, gross - discountAmount);
    }
    function unitPrice(it) {
        var qty = parseFloat(it.quantity) || 0;
        return qty > 0 ? lineAfterDiscount(it, qty) / qty : 0;
    }
    /*
     * ─── TIỀN HÀNG DỰNG LẠI TỪ ĐƠN GIÁ ĐÃ KHAI, RỒI TRÒN ĐỒNG ───────────
     *
     * Viettel đối chiếu unitPrice × quantity == itemTotalAmountWithoutTax,
     * lệch cả đồng là trả 400 IVI_TOTAL_A_WITHOUT_TAX_AND_UP_QUAN_NOT_COMPARED
     * (chênh do làm tròn về đồng thì được). Đơn giá bị cắt còn N số lẻ nên
     * tiền hàng của dòng phải tính LẠI TỪ đơn giá đã làm tròn, rồi LÀM TRÒN
     * ĐỒNG — kế toán không nhận thập phân ở cột Thành tiền và cột Thuế.
     *
     * Thành tiền (gồm thuế) giữ nguyên bằng số khách trả, phần lệch dồn hết
     * vào tiền thuế. Dòng 0%/KCT không có chỗ dồn nên bám theo tiền hàng.
     *
     * Giống hệt TGS_Viettel_Invoice_Flow_Service::api_line_amounts() — xem
     * chú thích ở đó. Hai bên lệch nhau là xem trước một đằng, gửi đi một nẻo.
     */
    function apiUnitPrice(v, lamTronLen) {
        var p = Math.pow(10, window.tgsInvoiceUnitPriceDecimals || 0);
        var x = Math.max(0, parseFloat(v) || 0) * p;
        // round() ở mức 6 chữ số trước khi ceil: phần lẻ nhị phân không được
        // đẩy một đơn giá vốn đã chẵn lên thêm một đồng.
        return (lamTronLen ? Math.ceil(Math.round(x * 1e6) / 1e6) : Math.round(x)) / p;
    }
    /* Làm tròn về đúng N số thập phân — JS không có round(x, n) sẵn. */
    function roundTo(x, decimals) {
        var f = Math.pow(10, decimals || 0);
        return Math.round(x * f) / f;
    }
    /* Nhích đơn giá cho tích tròn đúng số chữ số của TIỀN DÒNG — giống
       nan_don_gia_cho_tron_dong() bên PHP, và cũng CHỈ chạy khi tiền dòng
       không được làm tròn về đồng. Xem chú thích đầy đủ ở bản PHP. */
    function nanGia(price, qty, uuTienLen) {
        var decimals = window.tgsInvoiceUnitPriceDecimals || 0,
            tienLe = window.tgsInvoiceLineAmountDecimals || 0;
        // Tiền dòng tròn đồng thì tích đã được làm tròn ở apiLineAmounts, không
        // nắn nữa — nắn ở đó là ép đơn giá về số nguyên. Xem bản PHP.
        if (tienLe === 0) return price;
        var tich = price * qty;
        if (!(qty > 0) || Math.abs(tich - roundTo(tich, tienLe)) < 1e-6) return price;
        var f = Math.pow(10, decimals), n0 = Math.round(price * f);
        for (var i = 1; i <= 200; i++) {
            var ung = uuTienLen ? [n0 + i] : [n0 + i, n0 - i];
            for (var k = 0; k < ung.length; k++) {
                if (ung[k] < 0) continue;
                var thu = ung[k] * qty / f;
                if (Math.abs(thu - roundTo(thu, tienLe)) < 1e-6) return ung[k] / f;
            }
        }
        return price;
    }
    function apiLineAmounts(qty, rawPrice, paidWithTax, taxPct) {
        var q = Math.max(0, qty), coThue = parseFloat(taxPct) > 0,
            tienLe = window.tgsInvoiceLineAmountDecimals || 0;
        var price = nanGia(apiUnitPrice(rawPrice, !coThue), q, !coThue);
        /* Thành tiền trước thuế LÀM TRÒN ĐỒNG (kế toán yêu cầu không để thập
           phân): 87.962,96 × 5 = 439.814,80 → khai 439.815; thuế là phần hiệu. */
        var lw = Math.max(0, roundTo(price * q, tienLe));
        if (!coThue) return { price: price, without: lw, withTax: lw, tax: 0 };
        var lwt = Math.max(Math.max(0, Math.round(paidWithTax)), lw);
        return { price: price, without: lw, withTax: lwt, tax: roundTo(lwt - lw, tienLe) };
    }
    function lineWithTax(it, qty, taxPct) {
        /*
         * Phải ra ĐÚNG số tiền của dòng lúc bán:
         *     thành tiền = làm tròn(tiền hàng sau CK + TIỀN THUẾ ĐÃ LƯU)
         *
         * Tính lại thuế từ thuế suất thì lệch 1đ mỗi khi chiết khấu có phần lẻ
         * (450.000 giảm còn 430.000 → xem trước ra 429.999). Dòng cũ chưa lưu
         * tiền thuế thì mới tính lại như trước.
         *
         * GIỐNG HỆT bản ở pos-layout-tailwind.php (xem trước lúc bán) — hai màn
         * cùng dựng một hoá đơn thì không được ra hai con số.
         */
        // NEO vào THÀNH TIỀN BÁN (làm tròn ở ĐVT bán) — Y HỆT PHP sale_line_total /
        // build_lines, để xem trước = số sẽ phát hành. Trước đây neo (sau CK + thuế đã
        // lưu) lệch 1đ khi giá gồm thuế không chia chẵn cho (1+thuế%).
        var storedTax = Math.max(0, parseFloat(it.tax_amount) || 0);
        var tax = Math.max(0, parseFloat(taxPct) || 0);
        if (storedTax <= 0 && tax > 0) {
            // Đơn cũ chưa lưu tiền thuế → giữ cách cũ (không regression).
            return Math.round(lineAfterDiscount(it, qty) * (1 + tax / 100));
        }
        var price = Math.max(0, parseFloat(it.price) || 0);
        var ck    = Math.max(0, parseFloat(it.discount_amount) || 0);
        var rate  = parseFloat(it.unit_ratio) || 1;
        if (rate <= 0) rate = 1;
        var consumer = Math.round(price * qty - ck + storedTax);
        var dgSale   = Math.round(price * rate * (1 + tax / 100));
        var saleQty  = rate !== 0 ? qty / rate : qty;
        var ckSale   = Math.max(0, Math.round(dgSale * saleQty - consumer));
        return Math.max(0, dgSale * saleQty - ckSale);
    }
    function lineDiscountText(it) {
        var dv = parseFloat(it.discount_value) || 0;
        var da = parseFloat(it.discount_amount) || 0;
        var dt = it.discount_type || 'percent';
        if (dt === 'percent' && dv > 0) return 'CK ' + String(dv).replace(/\.0+$/, '') + '%' + (da > 0 ? ' (' + window.tgsFmtNum(da) + 'đ)' : '');
        if (da > 0) return 'CK ' + window.tgsFmtNum(da) + 'đ';
        if (dv > 0) return 'CK ' + window.tgsFmtNum(dv) + 'đ';
        return '';
    }
    var aG = (giftItems || []).filter(function(x) { return !x.excluded; });
    var aM = (mainItems || []).filter(function(x) { return !x.excluded; });
    var sorted = aM.filter(function(x) { return !u24[x.sku]; })
        .concat(aG.filter(function(x) { return unitPrice(x) > 0; }))
        .concat(aG.filter(function(x) { return unitPrice(x) <= 0; }))
        .concat(aM.filter(function(x) { return !!u24[x.sku]; }));
    var sw = 0, st = 0, swt = 0, breakdownMap = {};
    var lines = sorted.map(function(it, idx) {
        var parsedTax = parseFloat(it.tax_percent), taxMissing = it.tax_percent === null || it.tax_percent === '' || isNaN(parsedTax);
        var qty = parseFloat(it.quantity) || 0, tp = taxMissing ? null : parsedTax;
        var amt = apiLineAmounts(qty, unitPrice(it), lineWithTax(it, qty, taxMissing ? 0 : tp), taxMissing ? 0 : tp);
        var up = amt.price, lw = amt.without, lwt = amt.withTax, ta = amt.tax;
        sw += lw; st += ta; swt += lwt;
        var bk = taxMissing ? 'missing' : String(tp);
        if (!breakdownMap[bk]) { breakdownMap[bk] = { taxPct: tp, taxableAmount: 0, taxAmount: 0 }; }
        breakdownMap[bk].taxableAmount += lw;
        breakdownMap[bk].taxAmount += ta;
        return { lineNumber: idx + 1, name: it.name || ('Item #' + it.item_id), unit: it.unit_name || '', qty: qty, unitPrice: up, discountText: lineDiscountText(it), lineWithout: lw, taxPct: tp, taxAmt: ta, lineWith: lwt, is_gift: !!it.is_gift };
    });
    var breakdowns = Object.keys(breakdownMap).sort().map(function(k) { return breakdownMap[k]; });
    return { lines: lines, sumWithout: sw, sumTax: st, sumWith: swt, taxBreakdowns: breakdowns };
};
</script>
<?php $receipt_template_path = TMDPOS_PLUGIN_PATH . 'assets/js/pos-receipt-template.js'; ?>
<script>
window.posViettelTaxOrderConfig = <?php echo wp_json_encode([
    'store' => [
        'name' => get_bloginfo('name'),
        'logo' => get_option('tgs_shop_logo', ''),
        'defaultLogo' => TMDPOS_PLUGIN_URL . 'assets/images/logo.webp',
        'phone' => get_option('tgs_shop_phone', '1900636605'),
        'website' => get_option('tgs_shop_website', 'www.thegioisua.com'),
        'address' => get_option('tgs_shop_address', ''),
        'hours' => get_option('tgs_shop_hours', '7h - 21h30'),
    ],
]); ?>;
</script>
<script src="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/js/pos-receipt-template.js'); ?>?ver=<?php echo esc_attr(file_exists($receipt_template_path) ? filemtime($receipt_template_path) : '1'); ?>"></script>
<!-- Nạp TRƯỚC pos-viettel-tax.js: component spread window.posTaxLookupMethods lúc dựng -->
<script src="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/js/pos-tax-lookup.js'); ?>?ver=<?php echo (int) filemtime(TMDPOS_PLUGIN_PATH . 'assets/js/pos-tax-lookup.js'); ?>"></script>
<script src="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/js/pos-viettel-tax.js'); ?>?ver=<?php echo intval($js_ver); ?>"></script>
<?php
tgs_pos_layout_footer();
