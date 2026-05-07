<?php
/**
 * POS Viettel Tax Page - Danh sách gửi hóa đơn điện tử lên cục thuế
 * [TGS-VIETTEL-INVOICE::POS-INTEGRATION]
 */
if (!defined('ABSPATH')) {
    exit;
}

include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-sidebar.php';
include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-layout-common.php';

tgs_pos_layout_header('DS Gửi Thuế', 'viettel_tax');

$nonce    = wp_create_nonce('tmd_pos_nonce');
$js_ver   = filemtime(TMDPOS_PLUGIN_PATH . 'assets/js/pos-viettel-tax.js');
?>

<div id="tgs-pos-viettel-tax-page" class="flex-1 overflow-y-auto p-6"
    x-data="initViettelTaxPage()"
    x-init="init()">

    <!-- ── Header ─────────────────────────────────────────────────────── -->
    <div class="flex flex-col gap-4 xl:flex-row xl:items-start xl:justify-between mb-6">
        <div class="flex items-center gap-3">
            <button id="mobile-menu-toggle"
                class="w-10 h-10 text-white rounded-lg flex items-center justify-center lg:hidden"
                style="background-color: var(--pos-accent);"
                onclick="toggleMobileMenu()">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                </svg>
            </button>
            <div>
                <h1 class="text-2xl font-bold pos-accent mb-1">Danh sách gửi hóa đơn thuế</h1>
                <p class="text-sm text-gray-500 mb-0">Theo dõi đơn thành công / lỗi / chưa gửi lên cục thuế điện tử Viettel.</p>
            </div>
        </div>
        <div class="flex items-center gap-3">
            <button type="button" x-ref="refreshBtn" x-on:click="fetchList()"
                :disabled="statusPanel.isLoading"
                class="rounded-xl border border-gray-200 px-4 py-2 text-sm font-semibold text-gray-600 hover:bg-gray-50 transition-colors disabled:opacity-60">
                <span x-show="!statusPanel.isLoading">🔄 Làm mới</span>
                <span x-show="statusPanel.isLoading">Đang tải...</span>
            </button>
            <a href="<?php echo esc_url(home_url('pos')); ?>" class="text-sm text-gray-500 hover:text-gray-700">← Quay về POS</a>
        </div>
    </div>

    <!-- ── Toast ──────────────────────────────────────────────────────── -->
    <div x-show="toast.show" x-transition
        class="fixed top-4 right-4 z-50 rounded-xl px-5 py-3 text-sm font-medium shadow-lg"
        :class="toast.type === 'success' ? 'bg-emerald-600 text-white' : 'bg-rose-600 text-white'"
        style="max-width: 380px;" x-cloak>
        <span x-text="toast.message"></span>
    </div>

    <!-- ── Filter bar ─────────────────────────────────────────────────── -->
    <div class="bg-white rounded-2xl shadow-sm border border-gray-200 p-5 mb-6 space-y-4">

        <!-- Date preset tabs -->
        <div>
            <p class="mb-2 text-xs font-semibold uppercase tracking-wide text-slate-500">Khoảng thời gian</p>
            <div class="flex flex-wrap gap-2 mb-3">
                <button type="button" x-on:click="setDatePreset('today')"
                    :style="statusPanel.datePreset === 'today' ? 'background:#0284c7;color:#fff;border-color:#0284c7;' : 'background:#fff;color:#475569;border-color:#cbd5e1;'"
                    class="px-4 py-2 text-sm rounded-full border font-medium transition-colors">Hôm nay</button>
                <button type="button" x-on:click="setDatePreset('yesterday')"
                    :style="statusPanel.datePreset === 'yesterday' ? 'background:#0284c7;color:#fff;border-color:#0284c7;' : 'background:#fff;color:#475569;border-color:#cbd5e1;'"
                    class="px-4 py-2 text-sm rounded-full border font-medium transition-colors">Hôm qua</button>
                <button type="button" x-on:click="setDatePreset('this_week')"
                    :style="statusPanel.datePreset === 'this_week' ? 'background:#0284c7;color:#fff;border-color:#0284c7;' : 'background:#fff;color:#475569;border-color:#cbd5e1;'"
                    class="px-4 py-2 text-sm rounded-full border font-medium transition-colors">Tuần này</button>
                <button type="button" x-on:click="setDatePreset('this_month')"
                    :style="statusPanel.datePreset === 'this_month' ? 'background:#0284c7;color:#fff;border-color:#0284c7;' : 'background:#fff;color:#475569;border-color:#cbd5e1;'"
                    class="px-4 py-2 text-sm rounded-full border font-medium transition-colors">Tháng này</button>
                <button type="button" x-on:click="setDatePreset('all')"
                    :style="statusPanel.datePreset === 'all' ? 'background:#374151;color:#fff;border-color:#374151;' : 'background:#fff;color:#475569;border-color:#cbd5e1;'"
                    class="px-4 py-2 text-sm rounded-full border font-medium transition-colors">Tất cả</button>
            </div>
            <!-- Date range inputs -->
            <div class="flex flex-wrap items-center gap-3">
                <div class="flex items-center gap-2">
                    <label class="text-xs text-slate-500 whitespace-nowrap">Từ ngày</label>
                    <input type="date" x-model="statusPanel.dateFrom" x-on:change="onDateRangeChange()"
                        class="rounded-lg border border-gray-300 px-3 py-1.5 text-sm text-slate-700 focus:outline-none">
                </div>
                <div class="flex items-center gap-2">
                    <label class="text-xs text-slate-500 whitespace-nowrap">Đến ngày</label>
                    <input type="date" x-model="statusPanel.dateTo" x-on:change="onDateRangeChange()"
                        class="rounded-lg border border-gray-300 px-3 py-1.5 text-sm text-slate-700 focus:outline-none">
                </div>
            </div>
        </div>
        <div>
            <p class="mb-2 text-xs font-semibold uppercase tracking-wide text-slate-500">Nhóm đơn theo độ tuổi sữa</p>
            <div class="flex flex-wrap gap-2">
                <button type="button" x-on:click="setAgeFilter('all')"
                    :style="statusPanel.ageFilter === 'all' ? 'background:#1e293b;color:#fff;border-color:#1e293b;' : 'background:#fff;color:#475569;border-color:#cbd5e1;'"
                    class="px-4 py-2 text-sm rounded-full border font-medium transition-colors">
                    Tất cả đơn (<span x-text="statusPanel.ageCounts?.all ?? 0"></span>)
                </button>
                <button type="button" x-on:click="setAgeFilter('under24')"
                    :style="statusPanel.ageFilter === 'under24' ? 'background:#f59e0b;color:#fff;border-color:#f59e0b;' : 'background:#fff;color:#b45309;border-color:#fcd34d;'"
                    class="px-4 py-2 text-sm rounded-full border font-medium transition-colors">
                    Có SP dưới 24 tháng (<span x-text="statusPanel.ageCounts?.under24 ?? 0"></span>)
                </button>
                <button type="button" x-on:click="setAgeFilter('over24')"
                    :style="statusPanel.ageFilter === 'over24' ? 'background:#0284c7;color:#fff;border-color:#0284c7;' : 'background:#fff;color:#0369a1;border-color:#7dd3fc;'"
                    class="px-4 py-2 text-sm rounded-full border font-medium transition-colors">
                    Chỉ SP trên 24 tháng (<span x-text="statusPanel.ageCounts?.over24 ?? 0"></span>)
                </button>
            </div>
        </div>

        <!-- Status tabs -->
        <div>
            <p class="mb-2 text-xs font-semibold uppercase tracking-wide text-slate-500">Trạng thái gửi thuế</p>
            <div class="flex flex-wrap gap-2">
                <button type="button" x-on:click="setStatusFilter('all')"
                    :style="statusPanel.filter === 'all' ? 'background:#374151;color:#fff;border-color:#374151;' : 'background:#fff;color:#475569;border-color:#cbd5e1;'"
                    class="px-4 py-2 text-sm rounded-full border transition-colors">
                    Tất cả (<span x-text="statusPanel.statusCounts?.all ?? 0"></span>)
                </button>
                <button type="button" x-on:click="setStatusFilter('success')"
                    :style="statusPanel.filter === 'success' ? 'background:#059669;color:#fff;border-color:#059669;' : 'background:#fff;color:#475569;border-color:#cbd5e1;'"
                    class="px-4 py-2 text-sm rounded-full border transition-colors">
                    Thành công (<span x-text="statusPanel.statusCounts?.success ?? 0"></span>)
                </button>
                <button type="button" x-on:click="setStatusFilter('failed')"
                    :style="statusPanel.filter === 'failed' ? 'background:#e11d48;color:#fff;border-color:#e11d48;' : 'background:#fff;color:#475569;border-color:#cbd5e1;'"
                    class="px-4 py-2 text-sm rounded-full border transition-colors">
                    Lỗi (<span x-text="statusPanel.statusCounts?.failed ?? 0"></span>)
                </button>
                <button type="button" x-on:click="setStatusFilter('unsent')"
                    :style="statusPanel.filter === 'unsent' ? 'background:#f59e0b;color:#fff;border-color:#f59e0b;' : 'background:#fff;color:#475569;border-color:#cbd5e1;'"
                    class="px-4 py-2 text-sm rounded-full border transition-colors">
                    Chưa gửi (<span x-text="statusPanel.statusCounts?.unsent ?? 0"></span>)
                </button>
            </div>
        </div>
    </div>

    <!-- ── Global message / action result ────────────────────────────── -->
    <div x-show="statusPanel.message" class="mb-4 rounded-xl border border-rose-300 bg-rose-50 px-4 py-3 text-sm text-rose-700" x-text="statusPanel.message" x-cloak></div>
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

    <!-- ── Invoice cards grid ─────────────────────────────────────────── -->
    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
        <template x-for="item in (statusPanel.items || [])" :key="item.sale_ledger_id">
            <div class="bg-white rounded-2xl shadow-sm border border-gray-200 p-5 flex flex-col gap-3">

                <!-- Card header: code + status badge -->
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <p class="text-base font-semibold text-slate-900 truncate"
                            x-text="item.local_ledger_code || ('Sale #' + item.sale_ledger_id)"></p>
                        <p class="text-xs text-slate-400 mt-0.5"
                            x-text="item.updated_at || item.created_at || '-'"></p>
                    </div>
                    <span class="flex-shrink-0 text-xs px-3 py-1 rounded-full border font-medium"
                        :class="getStateClass(item.invoice_state)"
                        x-text="getStateLabel(item.invoice_state)"></span>
                </div>

                <!-- Under-24 badge -->
                <div x-show="Number(item.contains_under24_main_item) === 1">
                    <span class="inline-flex items-center rounded-full border border-amber-300 bg-amber-50 px-3 py-1 text-xs font-medium text-amber-700">
                        Có SP dưới 24 tháng
                    </span>
                </div>

                <!-- HTTP codes -->
                <div class="grid grid-cols-2 gap-2 text-xs text-slate-600">
                    <div class="rounded-lg bg-slate-50 border border-slate-100 px-3 py-2">
                        Issue HTTP: <span class="font-semibold" x-text="item.issue_http_code || '-'"></span>
                    </div>
                    <div class="rounded-lg bg-slate-50 border border-slate-100 px-3 py-2">
                        CQT HTTP: <span class="font-semibold" x-text="item.cqt_http_code || '-'"></span>
                    </div>
                </div>

                <!-- Error message -->
                <p x-show="item.error_message" class="text-xs text-rose-600 leading-snug" x-text="item.error_message" x-cloak></p>

                <!-- Action buttons -->
                <div class="flex flex-wrap gap-2 mt-auto pt-1 border-t border-gray-100">
                    <button type="button" x-on:click="viewDetail(item)"
                        class="text-xs px-3 py-2 rounded-lg border border-slate-300 bg-white text-slate-700 hover:bg-slate-50 font-medium">
                        🔍 Xem chi tiết
                    </button>
                    <button type="button"
                        x-show="item.invoice_state !== 'done'"
                        x-on:click="retryInvoice(item)"
                        class="text-xs px-3 py-2 rounded-lg border border-rose-400 bg-rose-50 text-rose-700 hover:bg-rose-100 font-medium">
                        🔄 Gửi lại
                    </button>
                    <button type="button"
                        x-show="item.invoice_state === 'done' && item.invoice_no"
                        x-on:click="previewPdf(item)"
                        class="text-xs px-3 py-2 rounded-lg border border-sky-400 bg-sky-50 text-sky-700 hover:bg-sky-100 font-medium">
                        PDF xem nhanh
                    </button>
                    <button type="button"
                        x-show="item.invoice_state === 'done' && item.invoice_no"
                        x-on:click="sendEmail(item)"
                        :disabled="statusPanel.emailSendingSaleLedgerId === Number(item.sale_ledger_id)"
                        class="text-xs px-3 py-2 rounded-lg border border-emerald-400 bg-emerald-50 text-emerald-700 hover:bg-emerald-100 font-medium disabled:opacity-60">
                        <span x-show="statusPanel.emailSendingSaleLedgerId !== Number(item.sale_ledger_id)">✉ Gửi email</span>
                        <span x-show="statusPanel.emailSendingSaleLedgerId === Number(item.sale_ledger_id)">Đang gửi...</span>
                    </button>
                </div>

                <!-- Per-card action result -->
                <div x-show="statusPanel.actionResult && Number(statusPanel.actionResult.saleLedgerId) === Number(item.sale_ledger_id)"
                    class="rounded-lg border px-3 py-2 text-xs"
                    :class="statusPanel.actionResult?.type === 'success' ? 'border-emerald-300 bg-emerald-50 text-emerald-800' : 'border-rose-300 bg-rose-50 text-rose-800'" x-cloak>
                    <div class="font-semibold" x-text="statusPanel.actionResult?.title || 'Kết quả'"></div>
                    <div class="mt-1 whitespace-pre-wrap break-words" x-text="statusPanel.actionResult?.message || ''"></div>
                    <button type="button" x-on:click="viewDetail(item)"
                        class="mt-2 inline-flex items-center rounded-md border border-slate-300 bg-white px-2 py-1 text-[11px] font-medium text-slate-700 hover:bg-slate-50">
                        Xem log chi tiết
                    </button>
                </div>

            </div>
        </template>
    </div>

    <!-- ── PDF Preview Modal ──────────────────────────────────────────── -->
    <div x-show="pdfPreview.show" class="fixed inset-0 flex items-center justify-center p-4" style="z-index: 1090;" x-cloak>
        <div class="fixed inset-0 bg-black bg-opacity-60" x-on:click="closePdfPreview()"></div>
        <div class="relative bg-white rounded-2xl w-full max-w-5xl shadow-2xl overflow-hidden flex flex-col" style="height: 88vh;">
            <div class="px-6 py-4 border-b bg-slate-50 flex items-center justify-between gap-4">
                <div>
                    <h3 class="text-lg font-semibold text-slate-900">Xem file PDF hóa đơn</h3>
                    <p class="text-sm text-slate-600">
                        Sale ID: <span class="font-medium" x-text="pdfPreview.saleLedgerId || '-'"></span>
                        <span class="mx-2">·</span>
                        InvoiceNo: <span class="font-medium" x-text="pdfPreview.invoiceNo || '-'"></span>
                    </p>
                </div>
                <button type="button" x-on:click="closePdfPreview()" class="text-slate-400 hover:text-slate-700">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <div class="px-6 py-3 border-b bg-white">
                <div class="rounded-lg border px-3 py-2 text-sm whitespace-pre-wrap break-words"
                    :class="pdfPreview.pdfDataUrl ? 'border-emerald-300 bg-emerald-50 text-emerald-800' : 'border-rose-300 bg-rose-50 text-rose-800'"
                    x-text="pdfPreview.message || ''"></div>
            </div>

            <div class="flex-1 min-h-0 bg-slate-100 p-4 overflow-hidden">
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
                    class="w-full h-full rounded-xl bg-white border border-slate-200"></iframe>
            </div>

            <div class="px-6 py-4 border-t bg-slate-50 flex items-center justify-between gap-3">
                <div class="text-xs text-slate-500" x-show="pdfPreview.fileName">
                    File: <span class="font-medium" x-text="pdfPreview.fileName"></span>
                </div>
                <div class="flex items-center gap-2 ml-auto">
                    <a x-show="pdfPreview.pdfDataUrl"
                        :href="pdfPreview.pdfDataUrl"
                        :download="pdfPreview.fileName || 'invoice.pdf'"
                        class="px-4 py-2 rounded-lg border border-slate-300 text-sm font-medium text-slate-700 hover:bg-slate-100">
                        Tải PDF
                    </a>
                    <button type="button" x-on:click="closePdfPreview()"
                        class="px-4 py-2 rounded-lg bg-slate-800 text-sm font-medium text-white hover:bg-slate-900">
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
                <p class="text-sm text-gray-600 mt-1">Sale ID: <span class="font-medium" x-text="cqt.saleLedgerId || '-'"></span></p>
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

</div><!-- #tgs-pos-viettel-tax-page -->

<script src="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/js/pos-viettel-tax.js'); ?>?ver=<?php echo intval($js_ver); ?>"></script>
<?php
tgs_pos_layout_footer();
