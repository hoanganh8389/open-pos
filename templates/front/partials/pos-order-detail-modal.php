<?php
if (!defined('ABSPATH')) {
    exit;
}

$is_dual_detail = !empty($tgs_order_detail_dual);
?>
<div id="order-detail-modal" class="fixed inset-0 z-50 hidden items-center justify-center p-4"
    role="dialog" aria-modal="true" aria-labelledby="order-detail-title">
    <button type="button" class="fixed inset-0 bg-black bg-opacity-50" data-order-detail-close
        aria-label="Đóng chi tiết phiếu"></button>
    <div class="order-detail-dialog relative flex w-full <?php echo $is_dual_detail ? 'is-dual' : 'max-w-lg'; ?> flex-col overflow-hidden rounded-xl border border-slate-300 bg-white shadow-2xl"
        style="max-height: 90vh;<?php echo $is_dual_detail ? ' max-width: 96vw;' : ''; ?>">
        <div class="order-detail-header flex items-center justify-between gap-3 border-b border-slate-300 bg-slate-50 px-4 py-3">
            <h2 id="order-detail-title" class="text-base font-bold text-slate-900">Chi tiết phiếu bán hàng</h2>
            <button type="button" class="pos-btn pos-btn-secondary flex-shrink-0" data-order-detail-close>Đóng</button>
        </div>
        <div class="order-detail-scroll flex-1 overflow-y-auto">
            <div id="order-detail-loading" class="px-4 py-10 text-center text-slate-500">Đang tải chi tiết...</div>
            <div id="order-detail-related"
                class="hidden mx-4 mt-3 rounded-lg border border-purple-300 bg-purple-50 px-3 py-2 text-xs text-purple-900"></div>
            <?php if ($is_dual_detail) : ?>
                <div id="order-detail-dual-content" class="order-detail-dual-content hidden">
                    <section class="order-detail-pane order-detail-receipt-pane">
                        <h3><span>Chi tiết hóa đơn</span><button type="button" data-order-pane-toggle="receipt" aria-expanded="true">Ẩn</button></h3>
                        <div id="order-detail-body" class="hidden"></div>
                    </section>
                    <section class="order-detail-pane order-detail-record-pane">
                        <h3><span>Chi tiết phiếu</span><button type="button" data-order-pane-toggle="record" aria-expanded="true">Ẩn</button></h3>
                        <div id="order-detail-record" class="hidden"></div>
                    </section>
                </div>
            <?php else : ?>
                <div id="order-detail-body" class="hidden"></div>
            <?php endif; ?>
        </div>
        <div class="order-detail-actions flex flex-wrap gap-2 border-t border-slate-300 bg-slate-50 p-4">
            <button type="button" id="reprint-btn"
                class="flex-1 min-w-[110px] rounded-xl bg-cyan-500 py-3 text-sm font-medium text-white hover:bg-cyan-600">In lại</button>
            <button type="button" id="detail-payments-btn"
                class="flex-1 min-w-[110px] rounded-xl bg-indigo-500 py-3 text-sm font-medium text-white hover:bg-indigo-600">Lịch sử thanh toán</button>
            <button type="button" id="detail-note-btn"
                class="flex-1 min-w-[110px] rounded-xl bg-slate-500 py-3 text-sm font-medium text-white hover:bg-slate-600">Ghi chú</button>
            <!--
                "Hoàn hàng (không đổi trả)" hiện lại ở mọi màn xem lại bill.
                Điều kiện hạn hoàn dùng CHUNG module TGSReturnModal với nút
                "kết hợp đổi trả" (3 ngày, shop bán cả tuần nên Chủ nhật vẫn
                tính là ngày hoàn được). Trạng thái bật/tắt + nhãn do JS từng
                trang cập nhật (updateOrderDetailActions ở pos-orders.php,
                updateCustomerOrderActions ở pos-customers.php, updateOrderActions
                ở pos-bctk-reports.js).
            -->
            <button type="button" id="detail-return-btn"
                class="flex-1 min-w-[110px] rounded-xl bg-rose-500 py-3 text-sm font-medium text-white hover:bg-rose-600">Hoàn hàng (không đổi trả)</button>
            <!--
                HAI loại hoàn, cố ý tách thành hai nút chứ không nhét vào một
                nút rồi hỏi lại:

                  • Hoàn hàng (không đổi trả)   — trả hàng, trả tiền, xong.
                  • Hoàn hàng kết hợp đổi trả   — trả hàng rồi bán tiếp ngay,
                                                  chỉ thu/trả phần chênh lệch.

                Nhãn ghi thẳng "kết hợp đổi trả" chứ không ghi "đối trừ": đối
                trừ là chữ của kế toán, nửa số người đứng quầy đọc xong vẫn
                phải hỏi lại. Nhãn nút phải nói ĐIỀU SẼ XẢY RA.

                Mặc định ẨN (`hidden`): mỗi trang tự bỏ thuộc tính này khi có
                giỏ/màn bán hàng để nhận hàng hoàn (JS của từng trang quyết
                định, xem pos-orders.php và pos-bctk-reports.js).
            -->
            <button type="button" id="detail-offset-return-btn" hidden
                class="flex-1 min-w-[110px] rounded-xl bg-amber-500 py-3 text-sm font-medium text-white hover:bg-amber-600">Hoàn hàng kết hợp đổi trả</button>
        </div>
    </div>
</div>
