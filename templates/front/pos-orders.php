<?php
/**
 * POS Orders Page - bảng đơn hàng đơn giản
 */
if (!defined('ABSPATH')) {
    exit;
}

$nonce = wp_create_nonce('tmd_pos_nonce');
include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-layout-common.php';

tgs_pos_layout_header('POS Orders', 'orders');
?>

<!-- pb-10: chừa khoảng thở dưới cùng. Hộp thoại chiếm trọn màn hình nên
     phân trang nằm sát mép dưới, nhìn như bị cắt mất. -->
<div class="pos-page-shell flex-1 overflow-y-auto p-6 pb-10">
    <div class="pos-page-topbar">
        <div class="pos-page-title-wrap">
            <h1 class="pos-page-title">Lịch sử đơn hàng</h1>
        </div>
    </div>

    <?php
    tgs_pos_render_date_filter_card([
        'start_id'   => 'order-start-date',
        'end_id'     => 'order-end-date',
        'apply_id'   => 'order-apply-date',
        'reset_id'   => 'order-reset-date',
    ]);
    ?>

    <div class="pos-page-card bg-white rounded-xl shadow-sm border border-gray-200 p-4">
        <!-- Đối soát với file Excel HTsoft theo ĐÚNG những đơn đang lọc trên trang
             (khoảng ngày + ô lọc cột). Xem assets/js/pos-order-recon.js. -->
        <div class="flex justify-end mb-2">
            <button type="button" id="order-recon-btn" class="pos-btn pos-btn-sm pos-btn-outline"
                title="So các đơn đang hiện với file Excel xuất từ HTsoft để tìm chỗ lệch tiền">
                Công cụ đối soát lệch tiền nhanh
            </button>
        </div>
        <div class="overflow-x-auto pos-table-scroll-frame">
            <?php
            /*
             * data-mobile-cards="on": dưới 700px bảng này bày thành thẻ, mỗi
             * dòng một khối, mỗi ô một hàng có nhãn. Xem
             * assets/js/pos-mobile-subpage.js và pos-mobile-subpage.css.
             *
             * Bảng này bày được vì nó là bảng dữ liệu phẳng: không ô ghim
             * (sticky), không bề rộng cố định khai bằng bộ chọn có ID.
             */
            ?>
            <table class="min-w-full text-sm pos-smart-grid" id="orders-table" data-pos-smart-grid="1" data-excel-server="true"
                data-mobile-cards="on">
                <thead>
                    <tr class="text-left text-gray-600 border-b">
                        <!--
                            MỌI CỘT CÓ CHIỀU RỘNG KHỞI TẠO, TRỪ GHI CHÚ.

                            pos-smart-grid chia đều chỗ thừa cho mọi cột. Nghĩa là
                            cột "Số món" chứa đúng một chữ số cũng rộng bằng cột
                            "Ghi chú" chứa cả câu — rồi ghi chú bị cắt cụt trong khi
                            xung quanh toàn khoảng trắng.

                            Đặt px ban đầu cho những cột có bề rộng đoán trước được, để
                            phần dư dồn cả cho Ghi chú. Số px lấy theo đúng nội dung
                            dài nhất thực tế; người dùng vẫn kéo hoặc nhấn đúp để tự căn.
                        -->
                        <th class="py-2 px-2 text-center" data-grid-width="54">STT</th>
                        <!-- 168px: mã dài nhất thực tế là CNTESTAA00002Z (14 ký tự,
                             site chưa khai tgs_site_code nên dùng tiền tố CNTEST) cộng
                             thêm icon quà của phiếu tách. Mã dạng cũ HD1_LFLV4 ngắn hơn
                             nhiều, nhưng cột phải vừa cái dài nhất. -->
                        <th class="py-2 px-2 orders-th-id" data-grid-width="168">Mã đơn</th>
                        <th class="py-2 px-2 orders-th-id" data-grid-width="132">Khách hàng</th>
                        <th class="py-2 px-2 orders-th-id" data-grid-width="112">SĐT</th>
                        <!-- data-type="text": đây là HÌNH THỨC thanh toán, không phải
                             số tiền. Khai rõ để lưới không đoán nhầm sang cột tiền
                             rồi lọc theo kiểu số. Rộng nhất là "Tiền mặt + QR đi". -->
                        <th class="py-2 px-2" data-type="text" data-grid-width="128">Thanh toán</th>
                        <!-- 118px: đủ cho số lớn nhất thực tế (11.375.500đ) cộng dấu
                             sắp xếp. -->
                        <th class="py-2 px-2 text-right orders-th-money" data-grid-width="118">Tổng tiền</th>
                        <!-- Tiền THẬT đã thu (cộng mọi phiếu thu) và phần còn thiếu.
                             Trước đây phiếu thu luôn ghi bằng tổng đơn nên hai cột
                             này vô nghĩa; nay phiếu thu ghi đúng tiền vào két. -->
                        <th class="py-2 px-2 text-right orders-th-money" data-grid-width="118">Đã thu</th>
                        <!-- Sắp tới không cho nợ nữa: cột này gần như luôn 0đ.
                             Khởi tạo ở 58px; nhãn rút còn "Nợ" cho vừa và tiêu đề
                             đầy đủ nằm ở title. -->
                        <th class="py-2 px-2 text-right orders-col-debt" data-grid-width="58"
                            title="Còn nợ">Nợ</th>
                        <th class="py-2 px-2 text-right" data-grid-width="62">Số món</th>
                        <th class="py-2 px-2" data-grid-width="140">Ngày tạo</th>
                        <!-- Nguồn bán — đối chiếu với phần mềm cũ (khoá pos_sale_source
                             trong JSON local_ledger_advance_meta). Đặt độ rộng cố định
                             để phần dư vẫn dồn cho Ghi chú như cũ. -->
                        <th class="py-2 px-2" data-grid-width="112">Nguồn bán</th>
                        <!-- Cột dính "Bán tiếp" nằm ĐÈ lên mép phải bảng, mà Ghi chú
                             là cột ngay sát nó. Để mặc thì phần chữ cuối luôn bị che.
                             Không khai cố định: cột này nhận hết phần dư sau khi các
                             cột cố định đã lấy đủ. -->
                        <th class="py-2 px-2 orders-col-note">Ghi chú</th>
                        <!-- Chỉ có nghĩa khi trang này mở trong POS (modal iframe).
                             Mở thẳng bằng URL thì không có ai để nạp khách sang. -->
                        <th class="py-2 px-2 text-center js-sell-next-col orders-col-sticky" hidden
                            data-grid-width="86">Bán tiếp</th>
                    </tr>
                    <tr class="border-b">
                        <th class="py-2 px-2"></th>
                        <th class="py-2 px-2"><input type="text" data-col-filter="code" class="column-filter"
                                placeholder="Lọc mã"></th>
                        <th class="py-2 px-2"><input type="text" data-col-filter="customer" class="column-filter"
                                placeholder="Lọc khách"></th>
                        <th class="py-2 px-2"><input type="text" data-col-filter="phone" class="column-filter"
                                placeholder="Lọc SĐT"></th>
                        <!-- Hình thức thanh toán chỉ quanh đi quẩn lại vài loại nên
                             cho CHỌN thay vì gõ: gõ tay vừa chậm vừa dễ sai dấu.
                             Danh sách do JS đổ vào theo đúng các hình thức đang có
                             trong khoảng ngày đang xem. -->
                        <th class="py-2 px-2"><select data-col-filter="payment" class="column-filter"
                                id="order-filter-payment" aria-label="Lọc theo hình thức thanh toán">
                                <option value="">Tất cả</option>
                            </select></th>
                        <th class="py-2 px-2"><input type="text" data-col-filter="total" class="column-filter"
                                placeholder="Lọc tiền"></th>
                        <th class="py-2 px-2"></th>
                        <th class="py-2 px-2 orders-col-debt"></th>
                        <th class="py-2 px-2"><input type="text" data-col-filter="items" class="column-filter"
                                placeholder="Lọc số món"></th>
                        <th class="py-2 px-2"><input type="text" data-col-filter="created" class="column-filter"
                                placeholder="Lọc ngày"></th>
                        <!-- Nguồn bán chưa có bộ lọc — giữ ô trống để khớp hàng tiêu đề. -->
                        <th class="py-2 px-2"></th>
                        <th class="py-2 px-2"><input type="text" data-col-filter="note" class="column-filter"
                                placeholder="Lọc ghi chú"></th>
                        <!-- Ô trống cho cột "Bán tiếp" — phải nằm SAU ô lọc ghi chú để
                             khớp thứ tự hàng tiêu đề, nếu không mọi ô lọc lệch một cột. -->
                        <th class="py-2 px-2 js-sell-next-col orders-col-sticky" hidden></th>
                    </tr>
                </thead>
                <tbody id="order-table-body">
                    <tr id="order-empty-row">
                        <td colspan="13" class="text-center text-gray-400 py-8">Chưa có đơn hàng nào.</td>
                    </tr>
                </tbody>
                <tfoot id="orders-table-footer" class="sticky bottom-0 z-20 border-t-2 border-gray-200 bg-gray-50">
                    <tr class="text-sm font-semibold text-gray-700">
                        <td class="py-2 px-2 text-center orders-foot-count" id="orders-footer-count">0</td>
                        <td colspan="4" class="py-2 px-2"></td>
                        <td class="py-2 px-2 text-right orders-foot-money" id="orders-footer-total">0đ</td>
                        <td class="py-2 px-2 text-right orders-foot-money" id="orders-footer-paid">0đ</td>
                        <td class="py-2 px-2 text-right orders-col-debt" id="orders-footer-debt">0đ</td>
                        <td class="py-2 px-2 text-right orders-foot-count" id="orders-footer-items">0</td>
                        <!-- colspan=3: Ngày tạo + Nguồn bán + Ghi chú -->
                        <td colspan="3" class="py-2 px-2"></td>
                        <!-- Ô chân trang cho cột dính. Thiếu ô này thì hàng tổng ngắn
                             hơn hàng dữ liệu một cột, và cột dính mất nền ở chân bảng. -->
                        <td class="py-2 px-2 js-sell-next-col orders-col-sticky" hidden></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
</div>

<?php
$tgs_order_detail_dual = true;
include TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-order-detail-modal.php';
unset($tgs_order_detail_dual);
// Modal hoàn dùng chung với Sổ chăm sóc khách hàng — xem đầu file partial
include TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-return-modal.php';
?>


<?php include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-payment-history-modal.php'; ?>

<div id="order-note-modal" class="fixed inset-0 z-50 items-center justify-center p-4 hidden">
    <div class="fixed inset-0 bg-black bg-opacity-40" onclick="closeOrderNoteModal()"></div>
    <div class="relative w-full max-w-md rounded-2xl bg-white shadow-2xl border border-gray-200 overflow-hidden">
        <div class="px-5 py-4 border-b border-gray-100 flex items-center justify-between">
            <h3 class="text-base font-bold text-gray-900 mb-0">Ghi chú đơn hàng</h3>
            <button type="button" onclick="closeOrderNoteModal()"
                class="w-8 h-8 rounded-full hover:bg-gray-100 text-gray-500 text-lg leading-none">×</button>
        </div>
        <div class="px-5 py-4">
            <p class="text-xs text-gray-500 mb-2">Số HĐ: <span id="order-note-modal-code"
                    class="font-semibold text-gray-700">—</span></p>
            <textarea id="order-note-modal-input" rows="4"
                class="w-full border border-gray-300 rounded-xl px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-cyan-400"
                placeholder="Nhập ghi chú cho đơn này..."></textarea>
            <p class="text-xs text-gray-400 mt-2 mb-0">Để trống rồi bấm Lưu nếu muốn xóa ghi chú.</p>
        </div>
        <div class="px-5 py-4 bg-gray-50 border-t border-gray-100 flex gap-3">
            <button type="button" onclick="closeOrderNoteModal()" id="order-note-cancel-btn"
                class="flex-1 py-2.5 border border-gray-300 rounded-xl text-sm font-medium text-gray-700 hover:bg-gray-100 disabled:opacity-50">
                Hủy
            </button>
            <button type="button" onclick="saveOrderNote()" id="order-note-save-btn"
                class="flex-1 py-2.5 bg-cyan-500 rounded-xl text-sm font-bold text-white hover:bg-cyan-600 disabled:opacity-50">
                Lưu ghi chú
            </button>
        </div>
    </div>
</div>


<style>
/* ─── CỘT "BÁN TIẾP" DÍNH BÊN PHẢI ────────────────────────────────────────
 *
 * Bảng này nhiều cột, và ở máy để 125% thì cột cuối trôi ra ngoài vùng nhìn —
 * nút Bán tiếp có đó mà nhân viên phải kéo ngang mới thấy, nên coi như không
 * có. Ghim nó vào mép phải khung cuộn.
 *
 * Dùng `position: sticky` chứ KHÔNG dùng `absolute`: absolute lấy mốc là khối
 * cha đã định vị, không phải mép vùng cuộn, nên ô sẽ đứng yên so với bảng chứ
 * không đi theo mắt người đọc. Sticky trong ô bảng thì bám đúng mép khung.
 *
 * Nền phải TỰ TÔ ở từng ngữ cảnh (đầu bảng / dòng / hover / chân bảng): ô dính
 * nổi lên trên các ô khác, nền trong suốt là chữ chồng lên nhau khi cuộn.
 */
#orders-table .orders-col-sticky {
    position: sticky;
    right: 0;
    background: #fff;
    box-shadow: -6px 0 8px -6px rgba(15, 23, 42, 0.18);
}

/* Ô dính ở THÂN bảng: trên các ô thường, dưới hàng tiêu đề và hàng tổng.
   Ba mức z này phải tách nhau, không thì lúc cuộn dọc ô nọ đè lên ô kia. */
#orders-table tbody .orders-col-sticky {
    z-index: 6;
}

#orders-table tbody tr:hover .orders-col-sticky {
    background: #f9fafb;
}

/* Hàng tiêu đề của lưới đã dính top rồi; thêm right vào là dính hai chiều.
   Nền phải !important vì pos-smart-grid tô nền tiêu đề bằng !important. */
#orders-table thead .orders-col-sticky {
    z-index: 26 !important;
    background: #eaf0f7 !important;
}

#orders-table tfoot .orders-col-sticky {
    z-index: 26;
    background: #f9fafb;
}

/* Sắp tới không cho nợ nữa nên cột này gần như luôn 0đ: bóp hết cỡ, chữ nhỏ,
   màu nhạt. Vẫn giữ cột vì các đơn nợ cũ còn nằm trong lịch sử. */
#orders-table .orders-col-debt {
    white-space: nowrap;
    font-size: 11px;
    padding-left: 4px !important;
    padding-right: 4px !important;
}

#orders-table thead .orders-col-debt {
    font-size: 11px;
}

/* ─── MÀU CHO TIÊU ĐỀ VÀ HÀNG TỔNG ───────────────────────────────────────
 *
 * Bảng toàn chữ xám trên nền xám thì mắt không có chỗ bám: tìm cột tiền phải
 * đếm từ trái sang. Ba nhóm cột được tô theo NGHĨA, không tô cho đẹp:
 *
 *   • tiền vào  (Tổng tiền, Đã thu) — xanh lá
 *   • tiền thiếu (Nợ)               — hổ phách
 *   • định danh (Mã đơn, Khách, SĐT) — chàm
 *
 * Nhạt thôi. Tiêu đề mà rực hơn dữ liệu thì lại thành thứ duy nhất nhìn thấy.
 */
#orders-table thead tr:first-child th {
    border-bottom: 2px solid #cbd5e1;
    letter-spacing: 0.01em;
}

#orders-table thead .orders-th-money {
    color: #047857 !important;
    background: #f0fdf4 !important;
}

#orders-table thead .orders-th-id {
    color: #3730a3 !important;
    background: #eef2ff !important;
}

#orders-table thead .orders-col-debt {
    color: #b45309 !important;
    background: #fffbeb !important;
}

/* Hàng tổng: đây là con số nhân viên đối chiếu cuối ca, phải đọc được ngay
   mà không cần dò. Nền đậm hơn thân bảng, số tiền cùng màu với tiêu đề cột
   của nó để mắt nối được hai đầu. */
#orders-table tfoot tr {
    background: #f1f5f9;
}

#orders-table tfoot td {
    border-top: 2px solid #94a3b8;
    font-size: 13px;
}

#orders-table tfoot .orders-foot-money {
    color: #047857;
    font-weight: 800;
}

#orders-table tfoot .orders-foot-count {
    color: #3730a3;
    font-weight: 800;
}

#orders-table tfoot .orders-col-debt {
    color: #b45309;
    font-weight: 700;
}

/* Nút "Bán tiếp": chữ xanh, không nền. Nền đặc ở cột cuối mỗi dòng kéo hết sự
   chú ý khỏi thứ nhân viên đang thật sự đọc — mã đơn, tiền, ghi chú. Nhưng chữ
   phải còn đó: mũi tên suông thì không ai đoán ra nút làm gì. */
.sell-next-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 3px;
    padding: 3px 5px;
    border-radius: 6px;
    border: 0;
    background: transparent;
    color: #0e7490;
    font-size: 12px;
    font-weight: 700;
    line-height: 1;
    white-space: nowrap;
    cursor: pointer;
    transition: color 0.15s ease, background 0.15s ease;
}

.sell-next-btn svg {
    width: 13px;
    height: 13px;
    flex: 0 0 13px;
}

.sell-next-btn:hover {
    color: #155e75;
    background: #ecfeff;
}

/* Chừa chỗ cho phần chữ cuối khỏi chui xuống dưới cột dính bên phải. */
#orders-table tbody .orders-col-note {
    padding-right: 14px !important;
}

.pos-accent,
.text-cyan-600,
.text-cyan-700 {
    color: var(--pos-accent) !important;
}


.focus\:ring-cyan-400:focus {
    border-color: var(--pos-accent) !important;
    box-shadow: 0 0 0 2px color-mix(in srgb, var(--pos-accent) 22%, transparent) !important;
}

.spinner {
    width: 20px;
    height: 20px;
    border: 2px solid #e5e7eb;
    border-top-color: var(--pos-accent);
    border-radius: 50%;
    animation: spin 0.6s linear infinite;
}

@keyframes spin {
    to {
        transform: rotate(360deg);
    }
}

.column-filter {
    width: 100%;
    border: 1px solid #e5e7eb;
    border-radius: 8px;
    padding: 7px 9px;
    font-size: 13px;
    font-weight: 500;
    color: #4b5563;
    background: #f9fafb;
    outline: none;
}

/* Ô lọc dạng chọn: cùng khuôn với ô gõ, chỉ thêm con trỏ tay và chừa chỗ cho
   mũi tên của trình duyệt để chữ không bị mũi tên đè lên. */
select.column-filter {
    cursor: pointer;
    padding-right: 4px;
}

.column-filter:focus {
    border-color: var(--pos-accent);
    box-shadow: 0 0 0 2px color-mix(in srgb, var(--pos-accent) 20%, transparent);
    background: #fff;
}

/* ── CẢNH BÁO CÒN NỢ ─────────────────────────────────────────────────────
   Chọn ID + class để chắc chắn thắng luật `#orders-table td { color: … }`
   ngay bên dưới; luật đó có ID nên class Tailwind không bao giờ đè nổi. */
#orders-table td.order-debt--short {
    color: #b91c1c !important;
    font-weight: 700;
    background: #fef2f2 !important;
}

#orders-table td.order-debt--extra {
    color: #15803d !important;
    font-weight: 600;
    background: #f0fdf4 !important;
}

#orders-table td.order-debt--zero {
    color: #9ca3af !important;
}

/* Dòng tổng ở chân bảng có nền riêng nên phải khai lại, nếu không ô tổng
   "còn nợ" lại xám trong khi từng dòng đã đỏ. */
#orders-table tfoot td.order-debt--short {
    color: #b91c1c !important;
    font-weight: 700;
}

#orders-table tfoot td.order-debt--extra {
    color: #15803d !important;
    font-weight: 700;
}

#orders-table th,
#orders-table td {
    font-size: 13px;
    font-weight: 500;
    color: #4b5563;
}

#orders-table thead th {
    color: #4b5563;
}

/*
 * Ghi chú cắt theo ĐÚNG bề rộng cột đang có, không cắt theo số ký tự.
 *
 * Trước đây cắt hai lần: JS cắt cứng 42 ký tự rồi CSS lại chặn 220px. Cột có
 * nới rộng ra bao nhiêu cũng vô ích — vẫn "…" ở đúng chữ thứ 42, phần còn lại
 * là khoảng trắng. Nay chỉ CSS cắt, mà cắt ngay tại mép ô thật.
 */
.order-note-cell {
    flex: 1 1 auto;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.order-page-toast {
    position: fixed;
    left: 50%;
    bottom: 32px;
    z-index: 90;
    transform: translate(-50%, 16px);
    max-width: min(90vw, 420px);
    padding: 12px 20px;
    border-radius: 12px;
    background: #059669;
    color: #fff;
    font-size: 14px;
    font-weight: 600;
    box-shadow: 0 12px 32px rgba(15, 23, 42, 0.24);
    opacity: 0;
    pointer-events: none;
    transition: opacity 0.18s ease, transform 0.18s ease;
}

.order-page-toast.is-error {
    background: #dc2626;
}

.order-page-toast.is-visible {
    opacity: 1;
    transform: translate(-50%, 0);
}

.pos-table-scroll-frame {
    max-height: min(62vh, 700px);
    overflow: auto;
}

.pos-table-scroll-frame thead tr:first-child th {
    position: sticky;
    top: 0;
    z-index: 30;
    background: #fff;
}

.pos-table-scroll-frame thead tr:nth-child(2) th {
    position: sticky;
    top: 29px;
    z-index: 29;
    background: #fff;
}

.pos-table-scroll-frame tfoot {
    position: sticky;
    bottom: 0;
    z-index: 28;
}

.pos-table-scroll-frame tfoot td {
    background: #f9fafb;
    box-shadow: 0 -1px 0 #e5e7eb;
}
</style>

<?php
// Bám filemtime: trước đây thẻ script này không có ?ver= nên sửa mẫu hóa đơn
// xong trang Đơn hàng vẫn chạy bản cache cũ.
$tgs_receipt_tpl_path = TMDPOS_PLUGIN_PATH . 'assets/js/pos-receipt-template.js';
$tgs_receipt_tpl_ver = file_exists($tgs_receipt_tpl_path) ? filemtime($tgs_receipt_tpl_path) : '1';
?>
<script
    src="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/js/pos-receipt-template.js'); ?>?ver=<?php echo esc_attr($tgs_receipt_tpl_ver); ?>">
</script>
<?php
$tgs_order_recon_path = TMDPOS_PLUGIN_PATH . 'assets/js/pos-order-recon.js';
$tgs_order_recon_ver = file_exists($tgs_order_recon_path) ? filemtime($tgs_order_recon_path) : '1';
?>
<script
    src="<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/js/pos-order-recon.js'); ?>?ver=<?php echo esc_attr($tgs_order_recon_ver); ?>">
</script>
<script>
const ajaxUrl = '<?php echo admin_url('admin-ajax.php'); ?>';
const nonce = '<?php echo esc_js($nonce); ?>';
const storeConfig = {
    name: '<?php echo esc_js((trim((string) get_option('tgs_shop_name', '')) !== '') ? get_option('tgs_shop_name') : get_bloginfo('name')); ?>',
    logo: '<?php echo esc_js(get_option('tgs_shop_logo', '')); ?>',
    defaultLogo: '<?php echo esc_js(TMDPOS_PLUGIN_URL . 'assets/images/logo.webp'); ?>',
    phone: '<?php echo esc_js(get_option('tgs_shop_phone', '1900636605')); ?>',
    website: '<?php echo esc_js(get_option('tgs_shop_website', 'www.thegioisua.com')); ?>',
    address: '<?php echo esc_js(get_option('tgs_shop_address', '')); ?>',
    hours: '<?php echo esc_js(get_option('tgs_shop_hours', '7h - 21h30')); ?>'
};

let orders = [];
let filteredOrders = [];
let ordersPagination = { page: 1, total: 0, total_pages: 1 };
let orderFilterTimer = null;
let currentOrderDetail = null;
let isOrdersLoading = false;
// Hạn hoàn (3 ngày làm việc) nay khai trong chính pos-return-modal.js — dùng
// chung cho mọi trang gọi TGSReturnModal, không khai riêng ở đây nữa.
const orderDetailCache = {};
const columnFilters = {
    code: '',
    customer: '',
    phone: '',
    note: '',
    payment: '',
    total: '',
    items: '',
    created: '',
};

function escapeHtml(value) {
    return String(value ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

function formatNumber(num) {
    return Number(num || 0).toLocaleString('vi-VN');
}

function formatDateTime(dateStr) {
    if (!dateStr) return '';
    const normalized = typeof dateStr === 'string' ? dateStr.replace(' ', 'T') : dateStr;
    const date = new Date(normalized);
    if (Number.isNaN(date.getTime())) return String(dateStr);
    const d = String(date.getDate()).padStart(2, '0');
    const m = String(date.getMonth() + 1).padStart(2, '0');
    const y = date.getFullYear();
    const h = String(date.getHours()).padStart(2, '0');
    const min = String(date.getMinutes()).padStart(2, '0');
    return `${d}/${m}/${y} ${h}:${min}`;
}

function parseLocalDateTime(dateStr) {
    if (!dateStr) return null;
    const normalized = typeof dateStr === 'string' ? dateStr.replace(' ', 'T') : dateStr;
    const date = new Date(normalized);
    return Number.isNaN(date.getTime()) ? null : date;
}



function getPaymentMethodText(method) {
    const methods = {
        cash: 'Tiền mặt',
        transfer: 'QR VTB CT',
        qr: 'QR CODE',
        card: 'Thẻ',
        split: 'Hỗn hợp',
        bank_transfer: 'QR VTB CT',
        // Voucher giấy — xem includes/class-tgs-pos-payment-method.php
        voucher: 'Voucher',
        voucher_20k: 'Voucher 20K - TGS Dokma',
        voucher_37k: 'Voucher 37K - TGS Dokma',
    };
    return methods[String(method || '').toLowerCase()] || 'Tiền mặt';
}

function getTodayIso() {
    const now = new Date();
    const y = now.getFullYear();
    const m = String(now.getMonth() + 1).padStart(2, '0');
    const d = String(now.getDate()).padStart(2, '0');
    return `${y}-${m}-${d}`;
}

function setLoading(isLoading) {
    isOrdersLoading = !!isLoading;
    renderOrdersTable();
}

function normalizeText(value) {
    return String(value || '')
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .replace(/\u0111/g, 'd')
        .replace(/\u0110/g, 'D')
        .toLowerCase()
        .trim();
}

function getColumnValue(order, key) {
    if (key === 'code') return order.code || '';
    if (key === 'customer') return order.customer_name || 'Khách lẻ';
    if (key === 'phone') return order.customer_phone || order.user_login || '';
    if (key === 'note') return order.order_note || '';
    if (key === 'payment') return order.payment_display_text || order.payment_method_label || getPaymentMethodText(order
        .payment_method);
    if (key === 'total') return `${formatNumber(order.total || 0)}đ`;
    if (key === 'paid') return `${formatNumber(order.paid_total || 0)}đ`;
    if (key === 'debt') return renderDebtText(order);
    if (key === 'items') return String(order.item_count || 0);
    if (key === 'created') return formatDateTime(order.created_at);
    return '';
}

let noteEditingOrderId = 0;
let isSavingOrderNote = false;

function openOrderNoteModal(orderId, note) {
    const modal = document.getElementById('order-note-modal');
    const input = document.getElementById('order-note-modal-input');
    const codeEl = document.getElementById('order-note-modal-code');
    if (!modal || !input) return;

    const id = Number(orderId || 0);
    if (id <= 0) {
        alert('Không tìm thấy phiếu để ghi chú');
        return;
    }

    noteEditingOrderId = id;
    input.value = String(note || '');
    if (codeEl) {
        const summary = orders.find((order) => Number(order.id || 0) === id);
        codeEl.textContent = summary?.code || currentOrderDetail?.code || ('#' + id);
    }

    modal.classList.remove('hidden');
    modal.classList.add('flex');
    input.focus();
    input.setSelectionRange(input.value.length, input.value.length);
}

// force = true dùng cho luồng lưu thành công: lúc đó cờ isSavingOrderNote
// vẫn đang bật (chỉ tắt ở finally) nên nếu không bỏ qua chốt chặn thì
// modal sẽ không bao giờ tự đóng.
function closeOrderNoteModal(force = false) {
    if (isSavingOrderNote && !force) return;
    const modal = document.getElementById('order-note-modal');
    if (!modal) return;
    noteEditingOrderId = 0;
    modal.classList.add('hidden');
    modal.classList.remove('flex');
}

let orderToastTimer = null;

function showOrderToast(message, type = 'success') {
    let toast = document.getElementById('order-page-toast');
    if (!toast) {
        toast = document.createElement('div');
        toast.id = 'order-page-toast';
        toast.className = 'order-page-toast';
        document.body.appendChild(toast);
    }

    toast.textContent = message;
    toast.classList.toggle('is-error', type === 'error');
    toast.classList.add('is-visible');

    clearTimeout(orderToastTimer);
    orderToastTimer = setTimeout(() => {
        toast.classList.remove('is-visible');
    }, 2600);
}

function setOrderNoteSaving(saving) {
    isSavingOrderNote = saving;
    const saveBtn = document.getElementById('order-note-save-btn');
    const cancelBtn = document.getElementById('order-note-cancel-btn');
    if (saveBtn) {
        saveBtn.disabled = saving;
        saveBtn.textContent = saving ? 'Đang lưu...' : 'Lưu ghi chú';
    }
    if (cancelBtn) cancelBtn.disabled = saving;
}

async function saveOrderNote() {
    const input = document.getElementById('order-note-modal-input');
    const orderId = Number(noteEditingOrderId || 0);
    if (!input || orderId <= 0 || isSavingOrderNote) return;

    setOrderNoteSaving(true);
    try {
        const fd = new FormData();
        fd.append('action', 'tgs_pos_update_order_note');
        fd.append('nonce', nonce);
        fd.append('ledger_id', String(orderId));
        fd.append('order_note', input.value || '');

        const response = await fetch(ajaxUrl, {
            method: 'POST',
            body: fd
        });
        const data = await response.json();

        if (!data?.success) {
            showOrderToast(data?.data?.message || 'Không lưu được ghi chú', 'error');
            return;
        }

        const savedNote = String(data.data?.order_note ?? '');

        // Đồng bộ lại các bản sao đang giữ trong trang để khỏi phải tải lại.
        const summary = orders.find((order) => Number(order.id || 0) === orderId);
        if (summary) summary.order_note = savedNote;
        if (orderDetailCache[orderId]) orderDetailCache[orderId].order_note = savedNote;
        if (currentOrderDetail && Number(currentOrderDetail.id || 0) === orderId) {
            currentOrderDetail.order_note = savedNote;
            const record = document.getElementById('order-detail-record');
            if (record && window.TGSOrderDetailModal?.renderRecord) {
                record.innerHTML = window.TGSOrderDetailModal.renderRecord(currentOrderDetail);
            }
        }

        applyColumnFilters();
        renderOrdersTable();
        closeOrderNoteModal(true);
        showOrderToast(savedNote ? 'Đã lưu ghi chú đơn hàng' : 'Đã xóa ghi chú đơn hàng');
    } catch (error) {
        console.error('Lỗi lưu ghi chú đơn hàng:', error);
        showOrderToast('Lỗi kết nối khi lưu ghi chú', 'error');
    } finally {
        setOrderNoteSaving(false);
    }
}

/**
 * Đổ danh sách hình thức thanh toán vào ô chọn.
 *
 * Lấy đúng những hình thức CÓ THẬT trong khoảng ngày đang xem, thay vì liệt kê
 * cứng: đơn kết hợp hiện đúng chuỗi ghép ("Tiền mặt + QR VTB CT"), và shop
 * nào không dùng thẻ thì không phải nhìn thấy lựa chọn thừa.
 *
 * Đang lọc dở mà tải lại danh sách thì GIỮ nguyên lựa chọn, trừ khi hình thức
 * đó không còn dòng nào — lúc ấy mới quay về "Tất cả", nếu không bảng trống
 * trơn mà không hiểu vì sao.
 */
function refreshPaymentFilterOptions(allValues = null) {
    const select = document.getElementById('order-filter-payment');
    if (!select) return;

    const sourceValues = Array.isArray(allValues)
        ? allValues
        : orders.map((order) => String(getColumnValue(order, 'payment') || '').trim());
    const values = [...new Set(sourceValues.filter(Boolean))]
        .sort((left, right) => left.localeCompare(right, 'vi'));

    const current = select.value;

    select.innerHTML = '<option value="">Tất cả</option>' +
        values.map((value) => `<option value="${escapeHtml(value)}">${escapeHtml(value)}</option>`).join('');

    if (values.includes(current)) {
        select.value = current;
    } else {
        select.value = '';
        columnFilters.payment = '';
    }
}

function applyColumnFilters() {
    filteredOrders = orders.filter((order) => {
        return Object.entries(columnFilters).every(([key, value]) => {
            const needle = normalizeText(value);
            if (!needle) return true;
            if (key === 'total' || key === 'items') {
                const numericNeedle = String(value).replace(/\D+/g, '');
                return numericNeedle !== '' && String(getColumnValue(order, key)).replace(/\D+/g, '').includes(numericNeedle);
            }
            return normalizeText(getColumnValue(order, key)).includes(needle);
        });
    });
}

function updateOrdersFooter() {
    const countEl = document.getElementById('orders-footer-count');
    const totalEl = document.getElementById('orders-footer-total');
    const itemsEl = document.getElementById('orders-footer-items');
    if (!countEl || !totalEl || !itemsEl) return;

    const summary = filteredOrders.reduce((acc, order) => {
        acc.total += Number(order.total || 0);
        acc.paid += Number(order.paid_total || 0);
        acc.debt += Number(order.debt_total || 0);
        acc.items += Number(order.item_count || 0);
        return acc;
    }, {
        total: 0,
        paid: 0,
        debt: 0,
        items: 0
    });

    countEl.textContent = formatNumber(filteredOrders.length);
    totalEl.textContent = `${formatNumber(summary.total)}đ`;
    itemsEl.textContent = formatNumber(summary.items);

    const paidEl = document.getElementById('orders-footer-paid');
    const debtEl = document.getElementById('orders-footer-debt');
    if (paidEl) {
        paidEl.textContent = `${formatNumber(summary.paid)}đ`;
    }
    if (debtEl) {
        const debt = Math.round(summary.debt);
        debtEl.textContent = debt < 0 ? `+${formatNumber(Math.abs(debt))}đ` : `${formatNumber(debt)}đ`;
        // Dùng đúng bộ class như từng dòng, để tổng và dòng không nói hai màu
        debtEl.className = 'py-2 px-2 text-right order-debt ' + (debt > 0 ?
            'order-debt--short' :
            (debt < 0 ? 'order-debt--extra' : 'order-debt--zero'));
    }
}

/*
 * Cột "Còn nợ" đọc theo ba trạng thái, mỗi trạng thái một màu để nhìn lướt
 * là biết ngay đơn nào cần xử lý:
 *   = 0  → thu đủ, xanh xám
 *   > 0  → khách còn thiếu, đỏ (phải thu thêm)
 *   < 0  → thu dôi do làm tròn hoặc khách bo, xanh lá (công ty hưởng)
 */
function renderDebtText(order) {
    const debt = Math.round(Number(order.debt_total || 0));

    if (debt > 0) {
        return `${formatNumber(debt)}đ`;
    }

    if (debt < 0) {
        return `+${formatNumber(Math.abs(debt))}đ`;
    }

    return '0đ';
}

/*
 * Màu cột "Còn nợ" là CẢNH BÁO, không phải trang trí:
 *
 *   thiếu (> 0)  đỏ, nền đỏ nhạt   — khách còn nợ, phải đi đòi
 *   thừa  (< 0)  xanh lá nhạt      — thu dôi, không mất gì, chỉ để biết
 *   khớp  (= 0)  xám mờ            — không có gì phải xem
 *
 * Dùng class riêng chứ không dùng class Tailwind: luật `#orders-table td`
 * của trang có ID nên luôn thắng class, viết text-red-600 vào đây là bị nó
 * nhuộm xám lại hết — đúng cảnh "màu nào cũng như màu nào".
 */
function renderDebtClass(order) {
    const debt = Math.round(Number(order.debt_total || 0));

    if (debt > 0) return 'order-debt order-debt--short';
    if (debt < 0) return 'order-debt order-debt--extra';

    return 'order-debt order-debt--zero';
}

/*
 * ═══════════════════════════════════════════════════════════════════════════
 * "BÁN TIẾP": NẠP KHÁCH CỦA ĐƠN NÀY SANG MÀN BÁN HÀNG
 * ═══════════════════════════════════════════════════════════════════════════
 *
 * Trang này chạy trong iframe khi mở từ POS. Bấm nút thì gửi postMessage ra
 * ngoài; POS đóng modal rồi tra lại hồ sơ khách theo SĐT.
 *
 * Cột chỉ hiện khi ĐANG nằm trong iframe — mở thẳng bằng URL thì chẳng có màn
 * bán hàng nào để nạp sang, để nút ở đó chỉ tổ bấm rồi không thấy gì xảy ra.
 */
const IS_EMBEDDED_IN_POS = window.parent && window.parent !== window;

/*
 * Đơn khách lẻ thì KHÔNG có nút.
 *
 * Phần lớn đơn ở quầy là khách lẻ, cột SĐT trống trơn. Hiện nút trên những
 * dòng đó thì nhân viên bấm, không có gì xảy ra, rồi bấm tiếp vì tưởng máy đơ.
 * Không có số để nạp thì đừng mời người ta bấm.
 */
function renderSellNextCell(order) {
    const phone = String(order.customer_phone || '').trim();
    if (phone === '') {
        return '<span class="text-gray-300" title="Đơn khách lẻ, không có số để nạp">-</span>';
    }

    /*
     * Chữ "Bán tiếp" màu xanh, KHÔNG nền.
     *
     * Nền xanh đặc ở cột cuối mỗi dòng kéo hết sự chú ý khỏi thứ nhân viên
     * đang đọc. Nhưng chỉ để mũi tên suông thì lại không ai đoán ra nó làm gì.
     * Chữ + màu là đủ nổi để biết đơn này bán lại được, mà không đập vào mắt.
     */
    return `<button type="button" class="sell-next-btn"
                data-phone="${escapeHtml(phone)}"
                data-name="${escapeHtml(order.customer_name || '')}"
                title="Chọn khách này rồi quay lại màn bán hàng">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"
                    stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M5 12h13M13 6l6 6-6 6" />
                </svg>
                <span>Bán tiếp</span>
            </button>`;
}

function initSellNextColumn() {
    if (!IS_EMBEDDED_IN_POS) return;

    // Bán tiếp và Hoàn đối trừ đều cần màn bán hàng ở ngoài mới có nghĩa
    const offsetBtn = document.getElementById('detail-offset-return-btn');
    if (offsetBtn) offsetBtn.hidden = false;

    document.querySelectorAll('.js-sell-next-col').forEach((cell) => {
        cell.hidden = false;
    });
}

document.addEventListener('click', function (event) {
    const btn = event.target.closest('.sell-next-btn');
    if (!btn) return;

    // Đừng để click lan lên dòng rồi mở luôn modal chi tiết bill
    event.preventDefault();
    event.stopPropagation();

    window.parent.postMessage({
        type: 'tgs_pos_sell_next',
        customer: {
            phone: btn.dataset.phone || '',
            name: btn.dataset.name || '',
        },
    }, window.location.origin);
});

function renderOrdersTable() {
    const tbody = document.getElementById('order-table-body');
    if (!tbody) return;

    if (isOrdersLoading) {
        tbody.innerHTML = `
                <tr id="order-loading">
                    <td colspan="13" class="py-8">
                        <div class="flex items-center justify-center gap-2 text-gray-500 text-sm">
                            <div class="spinner"></div>
                            <span>Đang tải...</span>
                        </div>
                    </td>
                </tr>
            `;
        updateOrdersFooter();
        return;
    }

    if (!filteredOrders.length) {
        tbody.innerHTML =
            '<tr id="order-empty-row"><td colspan="13" class="text-center text-gray-400 py-8">Chưa có đơn hàng nào.</td></tr>';
        updateOrdersFooter();
        return;
    }

    tbody.innerHTML = filteredOrders.map((order, idx) => {
        const promoGiftIcon = order.is_promo_split ?
            '<span class="ml-1 inline-flex align-middle text-sm" title="Phiếu khuyến mãi tách từ phiếu bán gốc" aria-label="Phiếu quà tặng">🎁</span>' :
            '';
        return `
                <tr class="border-b hover:bg-gray-50 cursor-pointer" data-order-id="${Number(order.id || 0)}">
                    <td class="py-1 px-1 text-center">${idx + 1}</td>
                    <td class="py-1 px-1">
                        <span class="inline-flex items-center">${escapeHtml(order.code || '')}${promoGiftIcon}</span>
                        ${order.ma_htsoft ? `<div class="text-[11px] text-sky-600 leading-tight" title="Mã phiếu trên HTsoft">HT: ${escapeHtml(order.ma_htsoft)}</div>` : ''}
                    </td>
                    <td class="py-1 px-1">${escapeHtml(order.customer_name || 'Khách lẻ')}</td>
                    <td class="py-1 px-1">${escapeHtml(order.customer_phone || order.user_login || '-')}</td>
                    <td class="py-1 px-1">${escapeHtml(order.payment_display_text || order.payment_method_label || getPaymentMethodText(order.payment_method))}</td>
                    <td class="py-1 px-1 text-right">${formatNumber(order.total || 0)}đ</td>
                    <td class="py-1 px-1 text-right font-semibold text-emerald-700">${formatNumber(order.paid_total || 0)}đ</td>
                    <td class="py-1 px-1 text-right orders-col-debt ${renderDebtClass(order)}">${renderDebtText(order)}</td>
                    <td class="py-1 px-1 text-right">${formatNumber(order.item_count || 0)}</td>
                    <td class="py-1 px-1">${escapeHtml(formatDateTime(order.created_at))}</td>
                    <td class="py-1 px-1">${escapeHtml(order.sale_source || '-')}</td>
                    <td class="py-1 px-1 orders-col-note">
                        <div class="flex items-center gap-2 min-w-0">
                            <button
                                type="button"
                                class="order-note-btn inline-flex h-6 w-6 items-center justify-center rounded-full border border-gray-200 text-gray-500 hover:bg-gray-100 hover:text-gray-700 flex-shrink-0"
                                data-note="${escapeHtml(order.order_note || '')}"
                                title="${order.order_note ? 'Xem / sửa ghi chú' : 'Bổ sung ghi chú'}"
                                aria-label="${order.order_note ? 'Xem / sửa ghi chú' : 'Bổ sung ghi chú'}">
                                <svg xmlns="http://www.w3.org/2000/svg" class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                </svg>
                            </button>
                            ${order.order_note
                                ? `<span class="order-note-cell min-w-0" title="${escapeHtml(order.order_note || '')}">${escapeHtml(order.order_note || '')}</span>`
                                : '<span class="text-gray-300">-</span>'}
                        </div>
                    </td>
                    <td class="py-1 px-1 text-center js-sell-next-col orders-col-sticky" hidden>${renderSellNextCell(order)}</td>
                </tr>
            `;
    }).join('');
    initSellNextColumn();
    updateOrdersFooter();
    if (typeof window.tgsPosSmartGridInit === 'function') {
        window.tgsPosSmartGridInit(document.getElementById('orders-table')?.parentElement || document);
    }
}

async function loadOrders(page = 1) {
    const startDate = document.getElementById('order-start-date').value;
    const endDate = document.getElementById('order-end-date').value;

    if (!startDate || !endDate) {
        alert('Vui lòng chọn đủ Từ ngày và Đến ngày');
        return;
    }

    const safeStart = startDate <= endDate ? startDate : endDate;
    const safeEnd = startDate <= endDate ? endDate : startDate;

    setLoading(true);
    try {
        let firstPayload = null;
        orders = await window.TGSPosPagination.collectAll(async (currentPage) => {
            const fd = new FormData();
            fd.append('action', 'tgs_pos_list_orders');
            fd.append('nonce', nonce);
            fd.append('page', String(currentPage));
            fd.append('per_page', '50');
            fd.append('date_filter', 'custom');
            fd.append('start_date', safeStart);
            fd.append('end_date', safeEnd);
            fd.append('column_filters', JSON.stringify(columnFilters));

            const response = await fetch(ajaxUrl, { method: 'POST', body: fd });
            const data = await response.json();
            if (!data || !data.success) throw new Error('KhÃ´ng táº£i Ä‘Æ°á»£c danh sÃ¡ch Ä‘Æ¡n hÃ ng');
            firstPayload = firstPayload || data.data || {};
            return { rows: data.data?.items || [], pagination: data.data?.pagination || {} };
        });
        ordersPagination = { page: 1, total: orders.length, total_pages: 1, per_page: orders.length || 50 };
        refreshPaymentFilterOptions(firstPayload?.filter_options?.payments || null);
        applyColumnFilters();
    } catch (error) {
        orders = [];
        filteredOrders = [];
        ordersPagination = { page: 1, total: 0, total_pages: 1 };
        alert('Không tải được danh sách đơn hàng');
    } finally {
        isOrdersLoading = false;
        renderOrdersTable();
    }
}

async function fetchOrderDetailData(orderId, forceReload = false) {
    if (!forceReload && orderDetailCache[orderId]) {
        return orderDetailCache[orderId];
    }

    const fd = new FormData();
    fd.append('action', 'tgs_pos_get_order_detail');
    fd.append('order_id', String(orderId));
    fd.append('nonce', nonce);

    const response = await fetch(ajaxUrl, {
        method: 'POST',
        body: fd
    });
    const data = await response.json();

    if (!data.success || !data.data) {
        throw new Error(data?.data?.message || 'Không tải được chi tiết đơn hàng');
    }

    orderDetailCache[orderId] = data.data;
    return data.data;
}

function renderReceiptContent(order) {
    // Chỉ truyền nhãn của cổng thanh toán (đã viết hoa chữ đầu sẵn). Không
    // dùng getPaymentMethodText() ở đây vì hàm đó trả chữ IN HOA cho bảng
    // danh sách đơn — bill thì để module tự đặt nhãn cho đồng bộ với các
    // dòng khác trên bill.
    const normalizedOrder = {
        ...order,
        payment_method_label: order.payment_method_label || '',
    };

    if (window.TGSReceiptTemplate && typeof window.TGSReceiptTemplate.generate === 'function') {
        return window.TGSReceiptTemplate.generate(normalizedOrder, storeConfig);
    }

    return '<div class="text-sm text-red-500 p-4">Không tải được mẫu hóa đơn.</div>';
}

/** Dải nhắc phiếu cha ↔ phiếu tách mã Z ở màn xem lại bill */
function renderOrderDetailRelatedTickets(detail) {
    if (window.TGSOrderDetailModal) window.TGSOrderDetailModal.renderRelated(detail);
}

function viewOrderDetail(orderId) {
    const modal = document.getElementById('order-detail-modal');
    const title = document.getElementById('order-detail-title');
    const body = document.getElementById('order-detail-body');
    const record = document.getElementById('order-detail-record');
    const dualContent = document.getElementById('order-detail-dual-content');
    modal.classList.remove('hidden');
    modal.classList.add('flex');
    if (window.TGSOrderDetailModal?.resetPanes) window.TGSOrderDetailModal.resetPanes();
    if (title) title.textContent = record ? 'Hóa đơn và chi tiết phiếu' : 'Chi tiết phiếu bán hàng';
    document.getElementById('order-detail-loading').classList.remove('hidden');
    body.classList.add('hidden');
    body.innerHTML = '';
    if (record) {
        record.classList.add('hidden');
        record.innerHTML = '';
    }
    if (dualContent) dualContent.classList.add('hidden');

    // Luôn tải mới: bill có thể vừa bị sửa ở màn khác (báo cáo VAT của bc-tk
    // can thiệp thẳng dòng hàng), cache cũ sẽ hiện số liệu sai.
    fetchOrderDetailData(orderId, true).then((detail) => {
        const summary = orders.find((order) => Number(order.id || 0) === Number(orderId)) || {};
        currentOrderDetail = {
            ...detail,
            printed: Number(summary.printed || 0),
        };

        if (title) {
            title.textContent = `${record ? 'Hóa đơn và chi tiết phiếu' : 'Chi tiết phiếu bán hàng'}${detail.code ? ` · ${detail.code}` : ''}`;
        }
        body.innerHTML = renderReceiptContent(detail);
        if (record && window.TGSOrderDetailModal?.renderRecord) {
            record.innerHTML = window.TGSOrderDetailModal.renderRecord(detail);
            record.classList.remove('hidden');
        }
        if (dualContent) dualContent.classList.remove('hidden');
        document.getElementById('order-detail-loading').classList.add('hidden');
        body.classList.remove('hidden');
        renderOrderDetailRelatedTickets(detail);
        updateOrderDetailActions();
    }).catch((err) => {
        document.getElementById('order-detail-loading').classList.add('hidden');
        alert(err.message || 'Không tải được chi tiết đơn hàng');
    });
}

function openOrderNoteFromDetail() {
    if (!currentOrderDetail) return;
    const orderId = Number(currentOrderDetail.id || 0);
    const summary = orders.find((order) => Number(order.id || 0) === orderId);
    openOrderNoteModal(orderId, currentOrderDetail.order_note ?? summary?.order_note ?? '');
}

function closeOrderDetail() {
    const modal = document.getElementById('order-detail-modal');
    modal.classList.add('hidden');
    modal.classList.remove('flex');
    const relatedBox = document.getElementById('order-detail-related');
    if (relatedBox) {
        relatedBox.classList.add('hidden');
        relatedBox.innerHTML = '';
    }
    currentOrderDetail = null;
    const title = document.getElementById('order-detail-title');
    if (title) title.textContent = 'Chi tiết phiếu bán hàng';
    updateOrderDetailActions();
}

function printOrderFromDetail(detail) {
    if (!detail) return;

    const printContent = renderReceiptContent(detail);
    if (window.TGSReceiptTemplate && typeof window.TGSReceiptTemplate.printHtmlContent === 'function') {
        window.TGSReceiptTemplate.printHtmlContent(printContent, {
            title: detail.code || 'Hóa đơn'
        }).then((didPrint) => {
            if (!didPrint) {
                alert('Trình duyệt đang chặn cửa sổ in. Hãy cho phép popup rồi thử lại.');
            }
        });
        return;
    }

    const printWindow = window.open('', '_blank', 'width=400,height=600');
    if (!printWindow) {
        alert('Trình duyệt đang chặn cửa sổ in. Hãy cho phép popup rồi thử lại.');
        return;
    }

    printWindow.document.write(
        `<!DOCTYPE html><html><head><meta charset="utf-8"><title>${detail.code || 'Hóa đơn'}</title></head><body>${printContent}</body></html>`
    );
    printWindow.document.close();
    setTimeout(() => printWindow.print(), 300);
}

function reprintOrder() {
    if (!currentOrderDetail) return;
    printOrderFromDetail(currentOrderDetail);
}















/*
 * Nối module hoàn dùng chung vào trang này: nó cần biết bill nào đang mở, cách
 * đóng bill, và làm gì sau khi hoàn xong.
 *
 * GỌI TRONG DOMContentLoaded, KHÔNG gọi ở top-level: pos-return-modal.js nạp
 * bằng `defer` nên chạy SAU khối inline này. Gọi thẳng ở đây thì TGSReturnModal
 * còn chưa tồn tại, ném ReferenceError và giết luôn cả khối script — mất cả
 * loadOrders() lẫn initEvents(), trang trắng trơn "Chưa có đơn hàng nào".
 */
function initReturnModal() {
    if (!window.TGSReturnModal) return;
    TGSReturnModal.init({
        getOrderDetail: () => currentOrderDetail,
        closeOrderDetail: () => closeOrderDetail(),
        onDone: () => loadOrders(),
    });
}

function initEvents() {
    document.querySelectorAll('[data-order-detail-close]').forEach((button) => {
        button.addEventListener('click', closeOrderDetail);
    });
    document.querySelectorAll('[data-order-pane-toggle]').forEach((button) => {
        button.addEventListener('click', () => {
            if (window.TGSOrderDetailModal?.togglePane) {
                window.TGSOrderDetailModal.togglePane(button.getAttribute('data-order-pane-toggle'));
            }
        });
    });
    document.getElementById('reprint-btn')?.addEventListener('click', reprintOrder);
    document.getElementById('detail-payments-btn')?.addEventListener('click', () => {
        if (!currentOrderDetail || typeof window.tgsOpenPaymentHistory !== 'function') return;
        window.tgsOpenPaymentHistory(Number(currentOrderDetail.id || 0));
    });
    document.getElementById('detail-note-btn')?.addEventListener('click', openOrderNoteFromDetail);
    document.getElementById('detail-return-btn')?.addEventListener('click', openReturnModalFromDetail);
    document.getElementById('detail-offset-return-btn')?.addEventListener('click', openOffsetReturnFromDetail);

    document.querySelectorAll('.column-filter').forEach((input) => {
        const onFilterChanged = (event) => {
            const key = event.target.getAttribute('data-col-filter');
            if (!key || !(key in columnFilters)) return;
            columnFilters[key] = event.target.value || '';
            window.clearTimeout(orderFilterTimer);
            orderFilterTimer = window.setTimeout(() => loadOrders(1), 300);
        };

        // Ô chọn không bắn 'input' trên mọi trình duyệt nên phải nghe 'change'
        input.addEventListener('input', onFilterChanged);
        if (input.tagName === 'SELECT') {
            input.addEventListener('change', onFilterChanged);
        }
    });

    document.getElementById('order-apply-date').addEventListener('click', () => {
        loadOrders();
    });

    // Công cụ đối soát lệch tiền: so ĐÚNG những đơn đang lọc với file Excel HTsoft
    document.getElementById('order-recon-btn')?.addEventListener('click', () => {
        if (!window.TGSOrderRecon) {
            alert('Công cụ đối soát chưa tải xong, vui lòng tải lại trang.');
            return;
        }
        const filterLabels = {
            code: 'Mã đơn', customer: 'Khách hàng', phone: 'SĐT', payment: 'Thanh toán',
            total: 'Tổng tiền', items: 'Số món', created: 'Ngày tạo', note: 'Ghi chú',
        };
        window.TGSOrderRecon.open({
            // Tải lại theo bộ lọc hiện tại rồi mới so — không so với bảng đã cũ
            refresh: async () => {
                await loadOrders(1);
                return filteredOrders.slice();
            },
            describe: () => {
                const start = document.getElementById('order-start-date').value;
                const end = document.getElementById('order-end-date').value;
                return {
                    start: start <= end ? start : end,
                    end: start <= end ? end : start,
                    count: filteredOrders.length,
                    filters: Object.entries(columnFilters)
                        .filter(([, value]) => String(value || '').trim() !== '')
                        .map(([key, value]) => ({ label: filterLabels[key] || key, value: String(value) })),
                };
            },
            openOrder: (id) => { if (id > 0) viewOrderDetail(id); },
        });
    });

    document.getElementById('order-reset-date').addEventListener('click', () => {
        const today = window.posGetTodayIso ? window.posGetTodayIso() : getTodayIso();
        window.posSetDateInputValue ? window.posSetDateInputValue('order-start-date', today) : (document
            .getElementById('order-start-date').value = today);
        window.posSetDateInputValue ? window.posSetDateInputValue('order-end-date', today) : (document
            .getElementById('order-end-date').value = today);
        if (window.posRefreshTodayButtons) window.posRefreshTodayButtons();
        loadOrders();
    });

    document.getElementById('order-table-body').addEventListener('click', (event) => {
        const noteBtn = event.target.closest('.order-note-btn');
        if (noteBtn) {
            event.preventDefault();
            event.stopPropagation();
            const noteRow = noteBtn.closest('tr[data-order-id]');
            openOrderNoteModal(
                Number(noteRow?.getAttribute('data-order-id') || 0),
                noteBtn.getAttribute('data-note') || ''
            );
            return;
        }

        const row = event.target.closest('tr[data-order-id]');
        if (!row) return;
        const id = Number(row.getAttribute('data-order-id') || 0);
        if (id <= 0) return;
        event.preventDefault();
        viewOrderDetail(id);
    });

    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape') return;

        // Modal ghi chú nằm trên modal chi tiết: Esc chỉ đóng lớp trên cùng.
        const noteModal = document.getElementById('order-note-modal');
        if (noteModal && !noteModal.classList.contains('hidden')) {
            closeOrderNoteModal();
            return;
        }

        closeOrderDetail();
    });
}

function updateOrderDetailActions() {
    const returnBtn = document.getElementById('detail-return-btn');
    if (!returnBtn) return;

    if (returnBtn) {
        const eligibility = TGSReturnModal.getEligibility(currentOrderDetail);

        /*
         * ─── ĐÃ HOÀN MỘT LẦN VẪN PHẢI CHO HOÀN TIẾP ─────────────────────────
         *
         * Bản cũ khoá nút ngay khi đơn có phiếu hoàn. Nhưng một đơn thường hoàn
         * làm nhiều đợt: hoàn hàng chính trước (có hoá đơn điều chỉnh, cần giải
         * trình), rồi mới hoàn mấy mã nội bộ không lên thuế. Khoá nút là chặn
         * luôn đợt sau, nhân viên không còn đường nào.
         *
         * Chỉ CÒN chặn khi hết hạn hoàn. Việc "còn gì để hoàn nữa không" đã có
         * bảng trong modal lo: dòng nào hết số thì ô nhập tự mờ, hết sạch thì
         * báo "Đơn này đã hoàn toàn bộ sản phẩm".
         */
        const canReturn = eligibility.eligible;

        // Nhãn và tooltip do module hoàn quyết định — xem describeReturnButtons()
        const labels = TGSReturnModal.describeButtons(currentOrderDetail);

        returnBtn.disabled = !canReturn;
        returnBtn.textContent = labels.plain.label;
        returnBtn.title = labels.plain.title;

        const offsetBtn = document.getElementById('detail-offset-return-btn');
        if (offsetBtn) {
            /* Quá hạn thì chỉ giữ nút "Quá hạn hoàn", không để nút đổi trả
             * xuất hiện như một lựa chọn còn dùng được. */
            offsetBtn.hidden = !IS_EMBEDDED_IN_POS || !canReturn;
            offsetBtn.disabled = !canReturn;
            offsetBtn.textContent = labels.offset.label;
            offsetBtn.title = labels.offset.title;
            offsetBtn.classList.toggle('opacity-50', !canReturn);
            offsetBtn.classList.toggle('cursor-not-allowed', !canReturn);
        }
        returnBtn.classList.toggle('opacity-50', !canReturn);
        returnBtn.classList.toggle('cursor-not-allowed', !canReturn);
        returnBtn.classList.toggle('hover:bg-rose-600', canReturn);
    }
}

/*
 * ═══════════════════════════════════════════════════════════════════════════
 * MODAL HOÀN CHẠY HAI CHẾ ĐỘ
 * ═══════════════════════════════════════════════════════════════════════════
 *
 *   false → hoàn thẳng: gọi tgs_pos_return_create, xong là xong.
 *   true  → đối trừ: KHÔNG tạo phiếu gì ở đây cả, chỉ gửi danh sách hàng hoàn
 *           sang màn bán hàng. Phiếu hoàn và phiếu bán mới được tạo CÙNG LÚC
 *           lúc thanh toán, để không có cửa nào tạo ra phiếu hoàn mồ côi khi
 *           nhân viên bỏ dở giữa chừng.
 */

function openOffsetReturnFromDetail() {
    openReturnModalFromDetail({ offset: true });
}

function openReturnModalFromDetail(options) {
    const orderId = Number((currentOrderDetail && currentOrderDetail.id) || 0);

    /*
     * ─── KHÔNG CHẶN ĐƠN ĐÃ TỪNG HOÀN ────────────────────────────────
     *
     * Ở đây từng có `if (has_return > 0) return;` — sót lại từ hồi nút bị
     * khoá sau lần hoàn đầu tiên. Khi mở cho hoàn nhiều đợt, nhãn nút đổi
     * thành "Hoàn tiếp" nhưng dòng chặn vẫn còn — mà nhãn đó CHỈ xuất hiện
     * đúng lúc has_return > 0. Nên nút "Hoàn tiếp" chưa bao giờ chạy được,
     * bấm vào im lặng tuyệt đối.
     *
     * Việc "còn gì để hoàn nữa không" đã có bảng trong modal lo: dòng nào
     * hết số thì ô nhập tự mờ, hết sạch thì báo đã hoàn toàn bộ.
     */

    const eligibility = TGSReturnModal.getEligibility(currentOrderDetail);
    if (!eligibility.eligible) {
        const deadlineText = eligibility.deadline ? formatDateTime(eligibility.deadline) : '';
        alert(deadlineText ?
            `Ch\u1ec9 \u0111\u01b0\u1ee3c ho\u00e0n h\u00e0ng trong v\u00f2ng 3 ng\u00e0y l\u00e0m vi\u1ec7c, \u0111\u1ebfn h\u1ebft ${deadlineText}.` :
            '\u0110\u01a1n n\u00e0y \u0111\u00e3 qu\u00e1 h\u1ea1n ho\u00e0n h\u00e0ng.');
        return;
    }

    // Thiếu mã đơn thì PHẢI nói, đừng lặp lại đúng cái bẫy im lặng ở trên
    if (orderId <= 0) {
        alert('Không xác định được phiếu bán hàng để hoàn. Tải lại trang rồi thử lại.');
        return;
    }

    // Chụp lại bill TRƯỚC khi đóng: closeOrderDetail() gán currentOrderDetail = null
    const detail = currentOrderDetail;
    closeOrderDetail();
    TGSReturnModal.open(orderId, Object.assign({ detail: detail }, options || {}));
}

(function() {
    var today = window.posGetTodayIso ? window.posGetTodayIso() : getTodayIso();
    var el = document.getElementById('order-start-date');
    if (el) {
        if (window.posSetDateInputValue) {
            window.posSetDateInputValue(el, today);
        } else {
            el.value = today;
        }
    }
    el = document.getElementById('order-end-date');
    if (el) {
        if (window.posSetDateInputValue) {
            window.posSetDateInputValue(el, today);
        } else {
            el.value = today;
        }
    }
    if (window.posRefreshTodayButtons) window.posRefreshTodayButtons();
})();

document.getElementById('orders-table')?.addEventListener('pos:excel-export-all', function(event) {
    event.detail.handled = true;
    (async () => {
        const startDate = document.getElementById('order-start-date').value;
        const endDate = document.getElementById('order-end-date').value;
        const safeStart = startDate <= endDate ? startDate : endDate;
        const safeEnd = startDate <= endDate ? endDate : startDate;
        const rows = await window.TGSPosPagination.collectAll(async (page) => {
            const fd = new FormData();
            fd.append('action', 'tgs_pos_list_orders');
            fd.append('nonce', nonce);
            fd.append('page', String(page));
            fd.append('per_page', '50');
            fd.append('date_filter', 'custom');
            fd.append('start_date', safeStart);
            fd.append('end_date', safeEnd);
            fd.append('column_filters', JSON.stringify(columnFilters));
            const response = await fetch(ajaxUrl, { method: 'POST', body: fd });
            const json = await response.json();
            if (!json?.success) throw new Error(json?.data?.message || 'Không lấy được dữ liệu đơn hàng.');
            return { rows: json.data?.items || [], pagination: json.data?.pagination || {} };
        }, event.detail.onProgress);
        event.detail.resolve(rows.map((order, index) => [
            index + 1,
            order.code || '',
            order.customer_name || 'Khách lẻ',
            order.customer_phone || order.user_login || '-',
            order.payment_display_text || order.payment_method_label || getPaymentMethodText(order.payment_method),
            `${formatNumber(order.total || 0)}đ`,
            `${formatNumber(order.paid_total || 0)}đ`,
            renderDebtText(order),
            formatNumber(order.item_count || 0),
            formatDateTime(order.created_at),
            order.order_note || '',
        ]));
    })().catch(event.detail.reject);
});

/**
 * Deep-link từ màn báo cáo VAT (tgs-bc-tk): ?open_code=<mã phiếu>&open_date=YYYY-MM-DD
 * → đặt khoảng ngày + lọc theo mã, tải danh sách rồi bung sẵn chi tiết đơn đó.
 */
async function maybeDeepLinkOpenOrder() {
    let params;
    try { params = new URLSearchParams(window.location.search); } catch (e) { params = null; }
    const openCode = params ? (params.get('open_code') || '').trim() : '';
    if (!openCode) { loadOrders(); return; }

    const openDate = params ? (params.get('open_date') || '').trim() : '';
    if (/^\d{4}-\d{2}-\d{2}$/.test(openDate)) {
        if (window.posSetDateInputValue) {
            window.posSetDateInputValue('order-start-date', openDate);
            window.posSetDateInputValue('order-end-date', openDate);
        } else {
            document.getElementById('order-start-date').value = openDate;
            document.getElementById('order-end-date').value = openDate;
        }
        if (window.posRefreshTodayButtons) window.posRefreshTodayButtons();
    }

    columnFilters.code = openCode;
    const codeInput = document.querySelector('.column-filter[data-col-filter="code"]');
    if (codeInput) codeInput.value = openCode;

    await loadOrders(1);

    const hit = (orders || []).find(
        (o) => String(o.code || '').trim().toUpperCase() === openCode.toUpperCase()
    );
    if (hit) {
        viewOrderDetail(Number(hit.id || 0));
    } else {
        alert('Không tìm thấy đơn ' + openCode + ' trong khoảng ngày đã chọn.');
    }
}

if (window.TGSPosTabSync) {
    window.TGSPosTabSync.register(() => loadOrders(1));
}

document.addEventListener('DOMContentLoaded', () => {
    initReturnModal();
    initEvents();
    maybeDeepLinkOpenOrder();
});
</script>

<?php tgs_pos_layout_footer(); ?>
