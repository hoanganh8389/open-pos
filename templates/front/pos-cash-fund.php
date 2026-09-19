<?php
/**
 * TRANG QUẢN LÝ QUỸ KÉT (sổ quỹ tiền mặt của shop).
 *
 * Màn hình cố ý làm theo dáng SỔ SÁCH: một con số lớn duy nhất ở trên ("trong
 * két phải có bấy nhiêu"), rồi tới sổ theo ngày đầu ngày → phát sinh → cuối
 * ngày. Nhân viên bán hàng không đọc báo cáo, họ đối chiếu tiền trong tay.
 *
 * Số liệu tự động (doanh thu tiền mặt, hoàn khách, phiếu chuyển quỹ) hiện màu
 * xám-xanh và KHÔNG có nút sửa/xoá — để không ai tưởng là gõ tay được.
 *
 * @package tgs_pos
 */

if (!defined('ABSPATH')) {
    exit;
}
/*
 * ─── CỬA CHẶN KHI SỔ QUỸ ĐANG TẮT ───────────────────────────────────────────
 *
 * Ẩn menu thôi chưa đủ: link cũ còn nằm trong lịch sử trình duyệt, trong bookmark,
 * trong tin nhắn gửi nhau. Vào thẳng URL mà vẫn mở được thì coi như chưa tắt.
 *
 * Chặn ở đây, KHÔNG xoá trang và KHÔNG xoá dữ liệu — bật công tắc lên là trang
 * chạy lại nguyên vẹn. Xem tgs_pos_cash_fund_enabled().
 */
if (function_exists('tgs_pos_cash_fund_enabled') && !tgs_pos_cash_fund_enabled()) {
    include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-layout-common.php';
    tgs_pos_layout_header('POS Quản lý quỹ', 'cash_fund');
    ?>
    <div class="pos-page-shell max-w-xl mx-auto mt-16 px-6 text-center">
        <div class="mx-auto mb-4 h-16 w-16 rounded-full bg-gray-100 border-2 border-gray-300 flex items-center justify-center text-3xl">
            🔒</div>
        <div class="pos-page-topbar"><div class="pos-page-title-wrap"><h1 class="pos-page-title">Tính năng quản lý quỹ đang tạm tắt</h1></div></div>
        <p class="mt-3 text-sm text-gray-600 leading-relaxed">
            Phiên bản này chưa dùng đến sổ quỹ. Số liệu cũ <strong>vẫn còn nguyên</strong>,
            bật lại lúc nào cũng xem tiếp được.
        </p>
        <p class="mt-3 text-sm text-gray-600">
            Nghiệp vụ nộp tiền cuối ngày vẫn dùng menu <strong>Chuyển quỹ</strong>.
        </p>
        <div class="mt-6 flex items-center justify-center gap-3">
            <a href="<?php echo esc_url(home_url('pos-money-transfer')); ?>"
                class="px-4 py-2 rounded-lg bg-blue-600 text-white text-sm font-semibold hover:bg-blue-700">Sang
                Chuyển quỹ</a>
            <a href="<?php echo esc_url(home_url('pos')); ?>"
                class="px-4 py-2 rounded-lg border border-gray-300 text-gray-700 text-sm font-semibold hover:bg-gray-50">Về
                bán hàng</a>
        </div>
    </div>
    <?php
    tgs_pos_layout_footer();
    return;
}


$nonce = wp_create_nonce('tmd_pos_nonce');
include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-layout-common.php';

tgs_pos_layout_header('POS Quản lý quỹ', 'cash_fund');
?>

<style>
.quy-hero {
    background: linear-gradient(135deg, #0f766e 0%, #0891b2 100%);
    color: #fff;
    border-radius: 20px;
}

.quy-hero__amount {
    font-size: 40px;
    font-weight: 800;
    line-height: 1.1;
    letter-spacing: -0.5px;
}

.quy-card {
    background: #fff;
    border: 1px solid #e2e8f0;
    border-radius: 16px;
}

.quy-stat__value {
    font-size: 20px;
    font-weight: 800;
    line-height: 1.2;
}

/* Sổ sách: kẻ dòng mảnh, số căn phải, ngày hôm nay tô nhẹ */
.quy-book th,
.quy-book td {
    padding: 8px 10px;
    border-bottom: 1px solid #e2e8f0;
    white-space: nowrap;
}

.quy-book thead th {
    background: #f1f5f9;
    font-size: 11px;
    text-transform: uppercase;
    letter-spacing: 0.06em;
    color: #475569;
    position: sticky;
    top: 0;
    z-index: 1;
}

.quy-book tbody tr:hover {
    background: #f8fafc;
}

.quy-book tr.is-today {
    background: #ecfeff;
}

.quy-num {
    text-align: right;
    font-variant-numeric: tabular-nums;
    font-weight: 600;
}

.quy-num--muted {
    color: #94a3b8;
    font-weight: 500;
}

.quy-badge {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 4px 12px;
    border-radius: 999px;
    font-size: 12px;
    font-weight: 700;
}

.quy-badge--good {
    background: rgba(255, 255, 255, 0.22);
    color: #fff;
}

.quy-badge--warning {
    background: #fef3c7;
    color: #92400e;
}

.quy-badge--danger {
    background: #fee2e2;
    color: #991b1b;
}

.quy-type-option {
    display: block;
    border: 1.5px solid #e2e8f0;
    border-radius: 12px;
    padding: 10px 12px;
    cursor: pointer;
    transition: all .15s ease;
}

.quy-type-option:hover {
    border-color: #94a3b8;
    background: #f8fafc;
}

.quy-type-option.is-active {
    border-color: #0891b2;
    background: #ecfeff;
    box-shadow: 0 0 0 3px rgba(8, 145, 178, .12);
}

.quy-entry-row {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 12px;
    padding: 10px 12px;
    border: 1px solid #e2e8f0;
    border-radius: 12px;
}

.quy-entry-row + .quy-entry-row {
    margin-top: 8px;
}

/* ── Ô LỌC NGÀY ──────────────────────────────────────────────────────────
   Gom hai ô ngày vào một khối có viền, có nhãn, có nút chọn nhanh. Flatpickr
   sao chép class của input gốc sang ô hiển thị nên .quy-filter__input vẫn ăn. */
.quy-filter {
    display: flex;
    align-items: flex-end;
    gap: 8px;
    padding: 6px 8px;
    background: #fff;
    border: 1px solid #cbd5e1;
    border-radius: 12px;
}

.quy-filter__field {
    display: flex;
    flex-direction: column;
    gap: 2px;
}

.quy-filter__field label {
    font-size: 10px;
    font-weight: 700;
    letter-spacing: 0.04em;
    text-transform: uppercase;
    color: #64748b;
    margin: 0;
}

/* Neo theo cả thẻ input bên trong: flatpickr dựng thêm một ô hiển thị mới,
   ô đó không chắc mang lại class gốc. Cách này thì kiểu gì cũng ăn style. */
.quy-filter__field input,
.quy-filter__input {
    height: 34px;
    width: 132px;
    padding: 0 10px;
    border: 1px solid #cbd5e1;
    border-radius: 8px;
    font-size: 13px;
    font-weight: 600;
    color: #0f172a;
    background: #f8fafc;
}

.quy-filter__field input:focus,
.quy-filter__input:focus {
    outline: none;
    border-color: #0891b2;
    background: #fff;
    box-shadow: 0 0 0 3px rgba(8, 145, 178, .14);
}

.quy-filter__arrow {
    padding-bottom: 8px;
    color: #94a3b8;
}

.quy-filter__quick {
    display: flex;
    gap: 4px;
    padding-bottom: 1px;
}

.quy-filter__quick button {
    height: 34px;
    padding: 0 10px;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    background: #f8fafc;
    font-size: 12px;
    font-weight: 600;
    color: #475569;
}

.quy-filter__quick button:hover {
    background: #e2e8f0;
    color: #0f172a;
}

/* ── ĐÈN BÁO ĐANG TẢI ────────────────────────────────────────────────────
   Đổi ngày là tự lấy lại số liệu, nên phải có dấu hiệu máy đang chạy — không
   thì nhìn như bấm hụt. Chip này chiếm sẵn chỗ (visibility) để hàng nút không
   bị nhảy qua nhảy lại mỗi lần tải. */
.quy-loading {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    height: 34px;
    padding: 0 10px;
    border-radius: 8px;
    background: #ecfeff;
    color: #0e7490;
    font-size: 12px;
    font-weight: 600;
    white-space: nowrap;
    visibility: hidden;
}

.quy-loading.is-on {
    visibility: visible;
}

.quy-spinner {
    width: 13px;
    height: 13px;
    border: 2px solid #a5f3fc;
    border-top-color: #0891b2;
    border-radius: 999px;
    animation: quy-spin .7s linear infinite;
}

@keyframes quy-spin {
    to {
        transform: rotate(360deg);
    }
}

/* Đang tải thì làm mờ nhẹ số liệu cũ, để không ai đọc nhầm số của kỳ trước */
.quy-body.is-loading {
    opacity: .55;
    transition: opacity .15s ease;
    pointer-events: none;
}

.quy-modal {
    position: fixed;
    inset: 0;
    z-index: 1200;
    display: none;
    align-items: center;
    justify-content: center;
    padding: 16px;
}

.quy-modal.is-open {
    display: flex;
}
</style>

<div class="pos-page-shell flex-1 overflow-y-auto p-4" style="background:#f8fafc;">

    <div class="pos-page-topbar">
        <div class="pos-page-title-wrap">
            <div><h1 class="pos-page-title">Quản lý quỹ két</h1>
            <p class="mt-1 text-xs text-gray-500">
                Sổ tiền mặt của <?php echo esc_html(get_bloginfo('name')); ?> — không quản tiền chuyển khoản.
                Mở sổ từ <strong id="quy-open-date">—</strong>.
            </p>
        </div>
        </div>
        <div class="pos-page-topbar-actions flex flex-wrap items-center gap-2">
            <!-- Hai ô ngày dùng lịch tiếng Việt (flatpickr) mà khung POS đã nạp sẵn
                 cho mọi input[type=date]. Có nhãn hẳn hoi: trước đó là hai ô trắng
                 trơn, không ai đoán được ô nào là "từ", ô nào là "đến". -->
            <div class="quy-filter">
                <div class="quy-filter__field">
                    <label for="quy-from">Từ ngày</label>
                    <input type="date" id="quy-from" class="quy-filter__input">
                </div>
                <span class="quy-filter__arrow">→</span>
                <div class="quy-filter__field">
                    <label for="quy-to">Đến ngày</label>
                    <input type="date" id="quy-to" class="quy-filter__input">
                </div>
                <div class="quy-filter__quick">
                    <button type="button" onclick="quyQuickRange('today')">Hôm nay</button>
                    <button type="button" onclick="quyQuickRange('7')">7 ngày</button>
                    <button type="button" onclick="quyQuickRange('30')">30 ngày</button>
                </div>
                <!-- Không có nút "Xem": đổi ngày là tự lấy lại số liệu. Chỗ này
                     thay bằng đèn báo đang tải để biết máy đang chạy chứ không đứng. -->
                <span class="quy-loading" id="quy-loading" aria-live="polite">
                    <span class="quy-spinner"></span>Đang lấy dữ liệu…
                </span>
            </div>
            <button type="button" onclick="quyOpenEntryModal()"
                class="pos-btn pos-btn-primary">+ Ghi sổ quỹ</button>
            <button type="button" onclick="quyExport()"
                class="pos-btn pos-btn-primary pos-excel-export-btn">Xuất Excel</button>
            <button type="button" onclick="quyOpenSettingsModal()"
                class="pos-btn pos-btn-secondary">Cài đặt</button>
        </div>
    </div>

    <div id="quy-body" class="quy-body">

    <!-- Con số duy nhất nhân viên cần: trong két phải có bao nhiêu -->
    <div class="quy-hero mb-4 p-5">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <p class="mb-1 text-xs font-semibold uppercase tracking-wider" style="color:rgba(255,255,255,.75)">
                    Tiền mặt đang giữ trong két
                </p>
                <div class="quy-hero__amount"><span id="quy-balance">0</span>đ</div>
                <div class="mt-2">
                    <span class="quy-badge quy-badge--good" id="quy-status-badge">Đang tải...</span>
                </div>
                <p class="mt-2 text-xs" style="color:rgba(255,255,255,.8); max-width: 520px;" id="quy-status-note"></p>
            </div>
            <div class="text-right">
                <p class="mb-1 text-xs" style="color:rgba(255,255,255,.75)">Tiền mặt bán được hôm nay</p>
                <div class="text-2xl font-extrabold"><span id="quy-today-cash">0</span>đ</div>
                <p class="mt-1 text-[11px]" style="color:rgba(255,255,255,.7)">Tự cập nhật theo từng đơn bán</p>
                <button type="button" onclick="quyOpenTransferTab()"
                    class="mt-3 inline-block rounded-lg bg-white px-4 py-2 text-sm font-bold text-cyan-700 hover:bg-cyan-50"
                    style="text-decoration:none;border:none;cursor:pointer;">Tạo phiếu nộp ngân hàng ↗</button>
            </div>
        </div>
    </div>

    <div class="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
        <div class="pos-page-card quy-card p-3">
            <p class="text-[11px] font-semibold uppercase tracking-wide text-gray-500">Công ty cấp quỹ</p>
            <p class="quy-stat__value mt-1 text-gray-900"><span id="quy-company-float">0</span>đ</p>
            <p class="mt-1 text-[11px] text-gray-400">Trong kỳ đang xem</p>
        </div>
        <div class="pos-page-card quy-card p-3">
            <p class="text-[11px] font-semibold uppercase tracking-wide text-gray-500">Tiền mặt bán được</p>
            <p class="quy-stat__value mt-1 text-emerald-600"><span id="quy-sale-range">0</span>đ</p>
            <p class="mt-1 text-[11px] text-gray-400">Cộng tự động từ phiếu thu</p>
        </div>
        <div class="pos-page-card quy-card p-3">
            <p class="text-[11px] font-semibold uppercase tracking-wide text-gray-500">Đã nộp ngân hàng</p>
            <p class="quy-stat__value mt-1 text-cyan-700"><span id="quy-deposit-range">0</span>đ</p>
            <p class="mt-1 text-[11px] text-gray-400">Gồm cả phiếu chuyển quỹ</p>
        </div>
        <div class="pos-page-card quy-card p-3">
            <p class="text-[11px] font-semibold uppercase tracking-wide text-gray-500">Hoàn tiền khách</p>
            <p class="quy-stat__value mt-1 text-rose-600"><span id="quy-refund-range">0</span>đ</p>
            <p class="mt-1 text-[11px] text-gray-400">Phiếu chi của phiếu hoàn</p>
        </div>
    </div>

    <div class="pos-page-card quy-card mb-4 overflow-hidden">
        <div class="flex items-center justify-between border-b border-gray-200 px-4 py-3">
            <div>
                <h2 class="mb-0 text-sm font-bold text-gray-900">Sổ quỹ theo ngày</h2>
                <p class="text-[11px] text-gray-500">
                    <strong>Tồn đầu ngày</strong> là tiền còn lại từ hôm trước chuyển sang (chưa tính phát sinh trong ngày).
                    Tồn đầu ngày + thu − chi = tồn cuối ngày. Ngày không có giao dịch được bỏ qua.
                </p>
            </div>
            <span class="text-[11px] text-gray-400" id="quy-book-count"></span>
        </div>
        <div id="quy-before-open"
            class="hidden border-b border-amber-200 bg-amber-50 px-4 py-2 text-[11px] text-amber-900">
            Kỳ đang xem có những ngày <strong>trước ngày mở sổ</strong> — các ngày đó chỉ hiện các khoản ghi tay.
            Doanh thu tiền mặt của chúng không được cộng vào quỹ (tiền đó đã nộp ngân hàng từ trước khi mở sổ).
        </div>
        <div class="overflow-x-auto" style="max-height: 420px;">
            <!-- data-pos-excel-tools="off": khung POS tự gắn thanh "Xuất Excel"
                 cho mọi bảng, mà nút đó chỉ đổ đúng bảng đang thấy. Nút Xuất
                 Excel ở đầu trang mới là bản đầy đủ (sổ theo ngày + bút toán +
                 phiếu chuyển quỹ), nên tắt cái tự gắn đi cho khỏi hai nút. -->
            <table class="quy-book min-w-full text-sm" data-pos-excel-tools="off">
                <thead>
                    <tr>
                        <th class="text-left">Ngày</th>
                        <th class="text-right">Tồn đầu ngày</th>
                        <th class="text-right">Bán tiền mặt</th>
                        <th class="text-right">Thu tiền mặt</th>
                        <th class="text-right">Hoàn tiền mặt</th>
                        <th class="text-right">Nộp tiền ngân hàng</th>
                        <th class="text-right">Chi tiền mặt</th>
                        <th class="text-right">Tồn cuối ngày</th>
                    </tr>
                </thead>
                <tbody id="quy-book-body">
                    <tr>
                        <td colspan="8" class="py-8 text-center text-gray-400">Đang tải sổ quỹ...</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
        <div class="pos-page-card quy-card overflow-hidden">
            <div class="border-b border-gray-200 px-4 py-3">
                <h2 class="mb-0 text-sm font-bold text-gray-900">Lịch sử quỹ</h2>
                <p class="text-[11px] text-gray-500">Khoản shop tự nhập: công ty cấp quỹ, tiền tồn trong két, thu chi khác.</p>
            </div>
            <div class="p-3" id="quy-entries" style="max-height: 340px; overflow-y: auto;">
                <p class="py-6 text-center text-sm text-gray-400">Đang tải...</p>
            </div>
        </div>

        <div class="pos-page-card quy-card overflow-hidden">
            <div class="flex items-center justify-between border-b border-gray-200 px-4 py-3">
                <div>
                    <h2 class="mb-0 text-sm font-bold text-gray-900">Phiếu chuyển quỹ đi ngân hàng</h2>
                    <p class="text-[11px] text-gray-500">Lấy thẳng từ màn Chuyển quỹ — quỹ tự trừ, không cần ghi lại.</p>
                </div>
                <a href="<?php echo esc_url(home_url('pos-money-transfer')); ?>"
                    class="text-xs font-semibold text-cyan-700" style="text-decoration:none;">Xem tất cả</a>
            </div>
            <div class="p-3" id="quy-vouchers" style="max-height: 340px; overflow-y: auto;">
                <p class="py-6 text-center text-sm text-gray-400">Đang tải...</p>
            </div>
        </div>
    </div>

    </div><!-- /quy-body -->
</div>

<!-- ── MODAL GHI SỔ ────────────────────────────────────────────────────── -->
<div class="quy-modal" id="quy-entry-modal">
    <div class="absolute inset-0 bg-black bg-opacity-50" onclick="quyCloseEntryModal()"></div>
    <div class="relative w-full max-w-lg rounded-2xl bg-white shadow-2xl" style="max-height: 92vh; display:flex; flex-direction:column;">
        <div class="border-b border-gray-200 px-5 py-4">
            <h3 class="mb-0 text-lg font-bold text-gray-900">Ghi sổ quỹ</h3>
            <p class="text-xs text-gray-500">Chỉ ghi tiền mặt thật sự đi vào hoặc ra khỏi két.</p>
        </div>

        <div class="flex-1 overflow-y-auto px-5 py-4" style="min-height:0;">
            <p class="mb-2 text-xs font-bold uppercase tracking-wide text-gray-500">Loại khoản ghi</p>
            <div class="grid grid-cols-1 gap-2" id="quy-type-list"></div>

            <div class="mt-4 grid grid-cols-2 gap-3">
                <div>
                    <label class="mb-1 block text-sm font-medium text-gray-700">Số tiền</label>
                    <input type="text" inputmode="numeric" id="quy-amount"
                        class="h-11 w-full rounded-lg border border-gray-300 px-3 text-right text-lg font-bold"
                        placeholder="0" oninput="quyFormatAmount(this)">
                </div>
                <div>
                    <label class="mb-1 block text-sm font-medium text-gray-700">Ngày ghi sổ</label>
                    <input type="date" id="quy-entry-date" class="h-11 w-full rounded-lg border border-gray-300 px-3 text-sm">
                </div>
            </div>

            <div class="mt-2 grid grid-cols-4 gap-1">
                <?php foreach ([100000, 500000, 1000000, 5000000] as $preset) : ?>
                <button type="button" class="rounded-md border border-gray-200 py-1 text-xs font-semibold text-gray-700 hover:bg-gray-50"
                    onclick="quyAddPreset(<?php echo (int) $preset; ?>)">
                    +<?php echo esc_html(number_format($preset / 1000, 0, ',', '.')); ?>k
                </button>
                <?php endforeach; ?>
            </div>

            <div class="mt-4">
                <label class="mb-1 block text-sm font-medium text-gray-700">Diễn giải</label>
                <textarea id="quy-note" rows="2" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm"
                    placeholder="Ví dụ: Chị Hoa giao quỹ đầu tháng"></textarea>
            </div>

            <div id="quy-entry-hint" class="mt-3 hidden rounded-lg border border-amber-300 bg-amber-50 px-3 py-2 text-xs text-amber-900"></div>
            <div id="quy-entry-error" class="mt-3 hidden rounded-lg border border-red-300 bg-red-50 px-3 py-2 text-xs font-semibold text-red-700"></div>
        </div>

        <div class="flex gap-3 border-t border-gray-200 px-5 py-4">
            <button type="button" onclick="quyCloseEntryModal()"
                class="h-11 flex-1 rounded-xl border border-gray-300 text-sm font-medium text-gray-700 hover:bg-gray-50">Hủy</button>
            <button type="button" id="quy-entry-submit" onclick="quySubmitEntry()"
                class="h-11 flex-1 rounded-xl bg-cyan-600 text-sm font-bold text-white hover:bg-cyan-700">Ghi vào sổ</button>
        </div>
    </div>
</div>

<!-- ── MODAL CÀI ĐẶT ───────────────────────────────────────────────────── -->
<div class="quy-modal" id="quy-settings-modal">
    <div class="absolute inset-0 bg-black bg-opacity-50" onclick="quyCloseSettingsModal()"></div>
    <div class="relative w-full max-w-md rounded-2xl bg-white p-5 shadow-2xl">
        <h3 class="mb-1 text-lg font-bold text-gray-900">Cài đặt sổ quỹ</h3>
        <p class="mb-4 text-xs text-gray-500">Những mốc này chỉ dùng để nhắc nhở, không làm thay đổi số dư.</p>

        <label class="mb-1 block text-sm font-medium text-gray-700">Ngày mở sổ</label>
        <input type="date" id="quy-set-open-date" class="mb-1 h-11 w-full rounded-lg border border-gray-300 px-3 text-sm">
        <p class="mb-3 text-[11px] text-gray-500">
            Doanh thu tiền mặt chỉ được cộng tự động từ ngày này. Lùi ngày mở sổ về quá khứ sẽ kéo theo doanh thu
            của những ngày đó — chỉ làm khi tiền các ngày đó thật sự còn trong két.
        </p>

        <label class="mb-1 block text-sm font-medium text-gray-700">Nhắc khi giữ quá</label>
        <input type="text" inputmode="numeric" id="quy-set-alert-amount"
            class="mb-3 h-11 w-full rounded-lg border border-gray-300 px-3 text-right font-bold" oninput="quyFormatAmount(this)">

        <label class="mb-1 block text-sm font-medium text-gray-700">Nhắc khi quá số ngày chưa nộp</label>
        <input type="number" min="1" max="60" id="quy-set-alert-days"
            class="mb-4 h-11 w-full rounded-lg border border-gray-300 px-3 text-right font-bold">

        <div id="quy-settings-error" class="mb-3 hidden rounded-lg border border-red-300 bg-red-50 px-3 py-2 text-xs font-semibold text-red-700"></div>

        <div class="flex gap-3">
            <button type="button" onclick="quyCloseSettingsModal()"
                class="h-11 flex-1 rounded-xl border border-gray-300 text-sm font-medium text-gray-700 hover:bg-gray-50">Hủy</button>
            <button type="button" onclick="quySaveSettings()"
                class="h-11 flex-1 rounded-xl bg-cyan-600 text-sm font-bold text-white hover:bg-cyan-700">Lưu</button>
        </div>
    </div>
</div>

<script>
const quyNonce = '<?php echo esc_js($nonce); ?>';
const quyAjaxUrl = '<?php echo esc_js(admin_url('admin-ajax.php')); ?>';

let quyState = null;
let quySelectedType = 'company_float';

// Mở form tạo phiếu chuyển quỹ thành TAB POS MỚI (không đè tab hiện tại).
// Trang này chạy trong iframe của tab -> nhờ POS cha mở tab qua postMessage.
function quyOpenTransferTab() {
    const url = '<?php echo esc_js(home_url('pos-money-transfer-create')); ?>';
    try {
        if (window.parent && window.parent !== window) {
            window.parent.postMessage({ type: 'tgs_pos_open_page', title: 'Chuyển quỹ', url: url }, window.location.origin);
            return;
        }
    } catch (e) {}
    window.open(url, '_blank');
}

function quyFmt(value) {
    return Math.round(Number(value) || 0).toLocaleString('vi-VN');
}

function quyEsc(value) {
    return String(value === null || value === undefined ? '' : value)
        .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;').replace(/'/g, '&#039;');
}

function quyVnDate(value) {
    const parts = String(value || '').split('-');
    return parts.length === 3 ? `${parts[2]}/${parts[1]}/${parts[0]}` : String(value || '');
}

/*
 * Ô ngày trong POS bị flatpickr thay bằng một ô hiển thị khác (altInput), ô
 * gốc bị ẩn đi. Gán thẳng input.value chỉ đổi ô ẩn — người dùng nhìn thấy ô
 * TRẮNG TRƠN dù dữ liệu đã có. Phải đi qua helper của khung để lịch cập nhật
 * theo. Không có helper (trang lỗi thư viện) thì lùi về gán thẳng.
 */
function quySetDate(inputId, value) {
    if (typeof window.posSetDateInputValue === 'function') {
        window.posSetDateInputValue(inputId, value);
        return;
    }

    const input = document.getElementById(inputId);
    if (input) input.value = value || '';
}

function quyGetDate(inputId) {
    const input = document.getElementById(inputId);
    return input ? input.value || '' : '';
}

/*
 * Cho GÕ TAY ngày, vẫn giữ nguyên cái lịch tiếng Việt.
 *
 * Khung POS tự gắn flatpickr cho mọi input[type=date] nhưng để allowInput:false
 * — tức chỉ bấm lịch chọn được, gõ thì ô trơ ra. Người quen sổ sách gõ nhanh
 * hơn bấm nhiều. Nên gỡ bản tự gắn rồi gắn lại đúng ô của trang này với
 * allowInput:true (giống cách trang Phiếu nội bộ đang làm).
 *
 * Ô gốc vẫn giữ Y-m-d để gửi lên server, ô nhìn thấy hiển thị d/m/Y.
 */
function quyEnableDateTyping() {
    const ids = ['quy-from', 'quy-to', 'quy-entry-date', 'quy-set-open-date'];

    if (!window.flatpickr) {
        // CDN chết thì ô ngày mặc định của trình duyệt vẫn gõ được — chỉ cần
        // gắn thêm sự kiện đổi ngày để nó vẫn tự tải lại.
        ['quy-from', 'quy-to'].forEach((id) => {
            const input = document.getElementById(id);
            if (input) input.addEventListener('change', quyOnRangeChanged);
        });
        return;
    }

    const locale = (window.flatpickr.l10ns
        && (window.flatpickr.l10ns.vn || window.flatpickr.l10ns.vi)) || 'vn';

    ids.forEach((id) => {
        const input = document.getElementById(id);
        if (!input) return;

        // Gỡ bản khung POS gắn sẵn, không thì thành hai lịch chồng nhau
        if (input._flatpickr) {
            input._flatpickr.destroy();
        }

        const isRangeInput = id === 'quy-from' || id === 'quy-to';

        const picker = window.flatpickr(input, {
            locale: locale,
            dateFormat: 'Y-m-d',
            altInput: true,
            altFormat: 'd/m/Y',
            allowInput: true,
            disableMobile: true,
            // Chọn xong ngày là tự tải lại luôn
            onChange: isRangeInput ? quyOnRangeChanged : undefined,
        });

        if (!picker || !picker.altInput) return;

        picker.altInput.setAttribute('placeholder', 'dd/mm/yyyy');

        if (!isRangeInput) return;

        // Gõ tay xong bấm Enter: chốt ngày ngay, onChange lo việc tải lại
        picker.altInput.addEventListener('keydown', (event) => {
            if (event.key !== 'Enter') return;
            event.preventDefault();
            picker.setDate(picker.altInput.value, true, 'd/m/Y');
            picker.close();
        });
    });
}

/** Chọn nhanh khoảng ngày rồi xem luôn — đỡ phải bấm lịch hai lần. */
function quyQuickRange(kind) {
    const today = (quyState && quyState.today) || new Date().toISOString().slice(0, 10);
    const days = kind === '7' ? 6 : (kind === '30' ? 29 : 0);

    const from = new Date(today + 'T00:00:00');
    from.setDate(from.getDate() - days);

    quySetDate('quy-from', from.toISOString().slice(0, 10));
    quySetDate('quy-to', today);
    quyReload();
}

/*
 * Đổi ngày là tự lấy lại số liệu, KHÔNG có nút "Xem".
 *
 * Hoãn một nhịp ngắn vì chọn khoảng ngày thường là hai thao tác liền nhau (từ
 * ngày rồi đến ngày) — gọi ngay hai lần là phí một vòng.
 *
 * Chọn "từ ngày" vượt quá "đến ngày" thì kéo "đến ngày" theo, chứ để server tự
 * cắt thì con số nhảy một kiểu khác với cái người ta vừa bấm.
 */
let quyRangeTimer = null;

function quyOnRangeChanged() {
    const from = quyGetDate('quy-from');
    const to = quyGetDate('quy-to');

    if (from && to && from > to) {
        quySetDate('quy-to', from);
    }

    window.clearTimeout(quyRangeTimer);
    quyRangeTimer = window.setTimeout(() => quyReload(), 250);
}

function quyParseAmount(value) {
    return Number(String(value || '').replace(/\D/g, '')) || 0;
}

function quyFormatAmount(input) {
    const raw = quyParseAmount(input.value);
    input.value = raw ? raw.toLocaleString('vi-VN') : '';
}

function quyAddPreset(amount) {
    const input = document.getElementById('quy-amount');
    input.value = (quyParseAmount(input.value) + amount).toLocaleString('vi-VN');
}

async function quyPost(action, extra) {
    const fd = new FormData();
    fd.append('action', action);
    fd.append('nonce', quyNonce);
    fd.append('from', quyGetDate('quy-from'));
    fd.append('to', quyGetDate('quy-to'));
    Object.keys(extra || {}).forEach((key) => fd.append(key, extra[key]));

    const res = await fetch(quyAjaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' });
    const json = await res.json();
    if (!json || !json.success) {
        throw new Error((json && json.data && json.data.message) || 'Không thực hiện được thao tác.');
    }
    return json.data;
}

/* ── VẼ MÀN HÌNH ─────────────────────────────────────────────────────── */

function quyRender(state) {
    quyState = state;

    quySetDate('quy-from', state.from);
    quySetDate('quy-to', state.to);
    document.getElementById('quy-open-date').textContent = quyVnDate(state.open_date);

    document.getElementById('quy-balance').textContent = quyFmt(state.balance);
    document.getElementById('quy-today-cash').textContent = quyFmt(state.summary.cash_sale_today);
    document.getElementById('quy-company-float').textContent = quyFmt(state.summary.company_float);
    document.getElementById('quy-sale-range').textContent = quyFmt(state.summary.cash_sale_range);
    document.getElementById('quy-deposit-range').textContent = quyFmt(state.summary.deposit_range);
    document.getElementById('quy-refund-range').textContent = quyFmt(state.summary.refund_range);

    const badge = document.getElementById('quy-status-badge');
    badge.textContent = state.status.label;
    badge.className = 'quy-badge quy-badge--' + (state.status.tone || 'good');
    document.getElementById('quy-status-note').textContent = state.status.note || '';

    quyRenderBook(state);
    quyRenderEntries(state);
    quyRenderVouchers(state);
}

function quyRenderBook(state) {
    const body = document.getElementById('quy-book-body');
    const rows = Array.isArray(state.book) ? state.book : [];

    document.getElementById('quy-book-count').textContent = rows.length
        ? `${rows.length} ngày có phát sinh`
        : '';

    document.getElementById('quy-before-open').classList.toggle('hidden', !Number(state.before_open));

    if (!rows.length) {
        body.innerHTML = '<tr><td colspan="8" class="py-8 text-center text-gray-400">'
            + 'Kỳ này chưa có giao dịch tiền mặt nào.</td></tr>';
        return;
    }

    body.innerHTML = rows.map((row) => {
        const cell = (value, cls) => value > 0
            ? `<td class="quy-num ${cls || ''}">${quyFmt(value)}</td>`
            : '<td class="quy-num quy-num--muted">—</td>';

        return `
            <tr class="${row.date === state.today ? 'is-today' : ''}">
                <td class="font-semibold text-gray-800">
                    ${quyVnDate(row.date)}${row.date === state.today ? ' <span class="text-[10px] font-bold text-cyan-700">HÔM NAY</span>' : ''}
                </td>
                <td class="quy-num text-gray-500">${quyFmt(row.opening)}</td>
                ${cell(row.cash_sale, 'text-emerald-600')}
                ${cell(row.manual_in, 'text-emerald-600')}
                ${cell(row.cash_refund, 'text-rose-600')}
                ${cell(row.deposit, 'text-cyan-700')}
                ${cell(row.manual_out, 'text-rose-600')}
                <td class="quy-num text-gray-900">${quyFmt(row.closing)}</td>
            </tr>
        `;
    }).join('');
}

function quyRenderEntries(state) {
    const box = document.getElementById('quy-entries');
    const entries = Array.isArray(state.entries) ? state.entries : [];
    const before = Array.isArray(state.entries_before) ? state.entries_before : [];

    if (!entries.length && !before.length) {
        box.innerHTML = '<p class="py-6 text-center text-sm text-gray-400">'
            + 'Chưa có khoản nào. Bấm "Ghi sổ quỹ" để nhập quỹ công ty cấp hoặc tiền đang tồn trong két.</p>';
        return;
    }

    let html = entries.length
        ? quyEntryRows(entries)
        : '<p class="py-4 text-center text-sm text-gray-400">Kỳ này chưa có khoản nào.</p>';

    /*
     * Bút toán ghi cho ngày trước kỳ không nằm trong sổ theo ngày, nhưng lại
     * gộp vào ô "Tồn đầu ngày" của dòng đầu tiên. Phải bày ra, không thì con
     * số tồn đầu ngày trông như từ trên trời rơi xuống.
     */
    if (before.length) {
        html += `
            <div class="mt-4 border-t border-dashed border-gray-300 pt-3">
                <p class="mb-2 text-[11px] font-bold uppercase tracking-wide text-gray-500">
                    Ghi cho ngày trước kỳ đang xem — đã nằm trong "Tồn đầu ngày"
                    (${quyFmt(state.opening_balance)}đ)
                </p>
                ${quyEntryRows(before)}
            </div>
        `;
    }

    box.innerHTML = html;
}

function quyEntryRows(entries) {
    return entries.map((entry) => {
        const isOut = Number(entry.direction) === 2;
        return `
            <div class="quy-entry-row">
                <div class="min-w-0">
                    <div class="text-sm font-semibold text-gray-900">${quyEsc(entry.type_label)}</div>
                    <div class="text-[11px] text-gray-500">
                        ${quyVnDate(entry.entry_date)} · ${quyEsc(entry.entry_code)}${entry.user_name ? ' · ' + quyEsc(entry.user_name) : ''}
                    </div>
                    ${entry.note ? `<div class="mt-1 text-xs text-gray-600">${quyEsc(entry.note)}</div>` : ''}
                </div>
                <div class="flex flex-shrink-0 items-center gap-3">
                    <div class="text-sm font-bold ${isOut ? 'text-rose-600' : 'text-emerald-600'}">
                        ${isOut ? '-' : '+'}${quyFmt(entry.amount)}đ
                    </div>
                    <button type="button" title="Xoá khoản này"
                        class="h-7 w-7 rounded-full text-gray-400 hover:bg-red-50 hover:text-red-600"
                        onclick="quyDeleteEntry(${Number(entry.entry_id)}, '${quyEsc(entry.entry_code)}')">✕</button>
                </div>
            </div>
        `;
    }).join('');
}

function quyRenderVouchers(state) {
    const box = document.getElementById('quy-vouchers');
    const vouchers = Array.isArray(state.vouchers) ? state.vouchers : [];

    if (!vouchers.length) {
        box.innerHTML = '<p class="py-6 text-center text-sm text-gray-400">'
            + 'Kỳ này chưa có phiếu chuyển quỹ nào.</p>';
        return;
    }

    box.innerHTML = vouchers.map((voucher) => `
        <div class="quy-entry-row">
            <div class="min-w-0">
                <div class="text-sm font-semibold text-gray-900">${quyEsc(voucher.code)}</div>
                <div class="text-[11px] text-gray-500">${quyVnDate(voucher.date)} · Tự động trừ quỹ</div>
                ${voucher.note ? `<div class="mt-1 text-xs text-gray-600">${quyEsc(voucher.note)}</div>` : ''}
            </div>
            <div class="text-sm font-bold text-cyan-700 flex-shrink-0">-${quyFmt(voucher.amount)}đ</div>
        </div>
    `).join('');
}

/* ── MODAL GHI SỔ ────────────────────────────────────────────────────── */

function quyRenderTypeOptions() {
    const box = document.getElementById('quy-type-list');
    const types = (quyState && quyState.entry_types) || {};

    box.innerHTML = Object.keys(types).map((key) => {
        const type = types[key];
        const isOut = Number(type.direction) === 2;
        return `
            <label class="quy-type-option ${key === quySelectedType ? 'is-active' : ''}" data-quy-type="${key}">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-sm font-bold text-gray-900">${quyEsc(type.label)}</span>
                    <span class="text-[11px] font-bold ${isOut ? 'text-rose-600' : 'text-emerald-600'}">
                        ${isOut ? 'RA QUỸ' : 'VÀO QUỸ'}
                    </span>
                </div>
                <div class="mt-0.5 text-[11px] text-gray-500">${quyEsc(type.hint || '')}</div>
            </label>
        `;
    }).join('');

    box.querySelectorAll('[data-quy-type]').forEach((el) => {
        el.addEventListener('click', () => {
            quySelectedType = el.getAttribute('data-quy-type');
            quyRenderTypeOptions();
            quyUpdateEntryHint();
        });
    });
}

/*
 * Nhắc tại chỗ những chỗ dễ ghi trùng: doanh thu hôm nay hệ thống đã tự cộng,
 * và khoản nộp ngân hàng có phiếu chuyển quỹ thì cũng đã tự trừ.
 */
function quyUpdateEntryHint() {
    const hint = document.getElementById('quy-entry-hint');
    let message = '';

    if (quySelectedType === 'opening_cash') {
        message = 'Chỉ nhập tiền bán các NGÀY TRƯỚC còn trong két. Doanh thu tiền mặt hôm nay hệ thống đã tự cộng rồi.';
    } else if (quySelectedType === 'bank_deposit') {
        message = 'Nếu bạn đã tạo phiếu Chuyển quỹ cho khoản này thì quỹ đã tự trừ — không cần ghi thêm ở đây.';
    }

    hint.textContent = message;
    hint.classList.toggle('hidden', message === '');
}

function quyOpenEntryModal() {
    document.getElementById('quy-entry-error').classList.add('hidden');
    document.getElementById('quy-amount').value = '';
    document.getElementById('quy-note').value = '';
    quySetDate('quy-entry-date', (quyState && quyState.today) || '');

    quyRenderTypeOptions();
    quyUpdateEntryHint();
    document.getElementById('quy-entry-modal').classList.add('is-open');
    setTimeout(() => document.getElementById('quy-amount').focus(), 50);
}

function quyCloseEntryModal() {
    document.getElementById('quy-entry-modal').classList.remove('is-open');
}

async function quySubmitEntry() {
    const btn = document.getElementById('quy-entry-submit');
    const errEl = document.getElementById('quy-entry-error');
    const amount = quyParseAmount(document.getElementById('quy-amount').value);

    errEl.classList.add('hidden');

    if (amount <= 0) {
        errEl.textContent = 'Nhập số tiền lớn hơn 0.';
        errEl.classList.remove('hidden');
        return;
    }

    // Tờ nhỏ nhất còn lưu hành là 1.000đ nên tiền đếm trong két luôn chia hết
    // cho 1.000 — số lẻ hơn là gõ nhầm. Chặn ngay tại đây cho nhanh, server
    // vẫn kiểm lại lần nữa.
    if (amount % 1000 !== 0) {
        errEl.textContent = `Tiền mặt phải chia hết cho 1.000. Số ${amount.toLocaleString('vi-VN')} có lẻ — kiểm tra lại.`;
        errEl.classList.remove('hidden');
        return;
    }

    btn.disabled = true;
    btn.textContent = 'Đang ghi...';

    try {
        const data = await quyPost('tgs_pos_cash_fund_add_entry', {
            entry_type: quySelectedType,
            amount: String(amount),
            entry_date: quyGetDate('quy-entry-date'),
            note: document.getElementById('quy-note').value || '',
        });
        quyRender(data.state);
        quyCloseEntryModal();
    } catch (error) {
        errEl.textContent = error.message;
        errEl.classList.remove('hidden');
    } finally {
        btn.disabled = false;
        btn.textContent = 'Ghi vào sổ';
    }
}

async function quyDeleteEntry(entryId, code) {
    if (!window.confirm(`Xoá khoản ${code}? Số dư quỹ sẽ được tính lại.`)) {
        return;
    }

    try {
        const data = await quyPost('tgs_pos_cash_fund_delete_entry', { entry_id: String(entryId) });
        quyRender(data.state);
    } catch (error) {
        window.alert(error.message);
    }
}

/* ── MODAL CÀI ĐẶT ───────────────────────────────────────────────────── */

function quyOpenSettingsModal() {
    if (!quyState) return;

    document.getElementById('quy-settings-error').classList.add('hidden');
    quySetDate('quy-set-open-date', quyState.open_date);
    document.getElementById('quy-set-alert-amount').value = Number(quyState.settings.alert_amount || 0).toLocaleString('vi-VN');
    document.getElementById('quy-set-alert-days').value = quyState.settings.alert_days || 3;
    document.getElementById('quy-settings-modal').classList.add('is-open');
}

function quyCloseSettingsModal() {
    document.getElementById('quy-settings-modal').classList.remove('is-open');
}

async function quySaveSettings() {
    const errEl = document.getElementById('quy-settings-error');
    errEl.classList.add('hidden');

    try {
        const data = await quyPost('tgs_pos_cash_fund_save_settings', {
            open_date: quyGetDate('quy-set-open-date'),
            alert_amount: String(quyParseAmount(document.getElementById('quy-set-alert-amount').value)),
            alert_days: String(document.getElementById('quy-set-alert-days').value || 3),
        });
        quyRender(data.state);
        quyCloseSettingsModal();
    } catch (error) {
        errEl.textContent = error.message;
        errEl.classList.remove('hidden');
    }
}

/* ── TẢI & LÀM MỚI ───────────────────────────────────────────────────── */

/*
 * Số thứ tự yêu cầu: đổi ngày liên tục thì có nhiều lượt tải chạy song song,
 * lượt cũ về sau lượt mới sẽ vẽ đè số liệu của kỳ đã cũ. Chỉ lượt mới nhất
 * được phép vẽ.
 */
let quyRequestSeq = 0;

function quySetLoading(isOn, isSilent) {
    document.getElementById('quy-loading').classList.toggle('is-on', isOn);

    const body = document.getElementById('quy-body');

    // Tắt thì luôn gỡ lớp mờ. Nếu chỉ toggle theo isSilent, một lượt nền chen
    // vào giữa lượt người dùng sẽ tắt đèn mà bỏ quên lớp mờ -> màn hình xám
    // vĩnh viễn, bấm không được gì.
    if (!isOn) {
        body.classList.remove('is-loading');
        return;
    }

    // Lượt tự làm mới mỗi phút KHÔNG làm mờ màn hình — đang đọc dở mà cứ mỗi
    // phút nhấp nháy một lần thì rất khó chịu.
    if (!isSilent) {
        body.classList.add('is-loading');
    }
}

async function quyReload(options) {
    const isSilent = !!(options && options.silent);
    const seq = ++quyRequestSeq;

    quySetLoading(true, isSilent);

    try {
        const data = await quyPost('tgs_pos_cash_fund_state', {});

        // Đã có lượt mới hơn chạy sau mình -> bỏ kết quả này đi
        if (seq !== quyRequestSeq) return;

        quyRender(data);
    } catch (error) {
        if (seq !== quyRequestSeq) return;
        document.getElementById('quy-book-body').innerHTML =
            `<tr><td colspan="8" class="py-8 text-center text-red-600">${quyEsc(error.message)}</td></tr>`;
    } finally {
        if (seq === quyRequestSeq) quySetLoading(false, isSilent);
    }
}

function quyExport() {
    const params = new URLSearchParams({
        action: 'tgs_pos_cash_fund_export',
        nonce: quyNonce,
        from: quyGetDate('quy-from'),
        to: quyGetDate('quy-to'),
    });
    window.location.href = `${quyAjaxUrl}?${params.toString()}`;
}

document.addEventListener('keydown', function (event) {
    if (event.key !== 'Escape') return;
    quyCloseEntryModal();
    quyCloseSettingsModal();
});

document.addEventListener('DOMContentLoaded', function () {
    // Gắn lại lịch TRƯỚC khi tải dữ liệu: quyRender còn đổ ngày vào ô,
    // đổ vào bản lịch cũ vừa bị gỡ thì lại trắng ô như trước.
    quyEnableDateTyping();
    quyReload();

    // Doanh thu tiền mặt phải nhích theo từng đơn bán ngay trong ca, nên tự
    // làm mới định kỳ; quay lại tab cũng làm mới luôn cho khỏi nhìn số cũ.
    // Hai lượt này chạy ngầm: chỉ quay đèn báo, không làm mờ màn hình.
    setInterval(function () {
        if (!document.hidden) quyReload({ silent: true });
    }, 60000);

    window.addEventListener('focus', function () {
        quyReload({ silent: true });
    });
});
</script>

<?php tgs_pos_layout_footer(); ?>
