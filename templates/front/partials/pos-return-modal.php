<?php

/**
 * MODAL HOÀN HÀNG — DÙNG CHUNG cho mọi màn có xem lại bill.
 *
 * Trước đây màn Đơn hàng và Sổ chăm sóc khách hàng mỗi nơi tự dựng một modal
 * hoàn riêng: một bên mô phỏng đúng phiếu bán (ĐVT, đơn giá, chiết khấu, số còn
 * hoàn được), bên kia chỉ có ô nhập số lượng trống trơn. Cùng một việc mà nhân
 * viên thấy hai giao diện khác nhau, và mỗi lần sửa nghiệp vụ hoàn là phải nhớ
 * sửa hai chỗ — chắc chắn có lần quên.
 *
 * Nay một bản duy nhất. Logic ở assets/js/pos-return-modal.js.
 *
 * @package tgs_pos
 */

defined('ABSPATH') || exit;
?>

<div id="return-modal" class="fixed inset-0 z-50 items-center justify-center p-4 hidden">
    <div class="fixed inset-0 bg-black bg-opacity-50" onclick="TGSReturnModal.close()"></div>
    <div class="relative bg-white rounded-2xl flex flex-col overflow-hidden shadow-2xl"
        style="width:97vw;max-width:1600px;max-height:92vh;">
        <!--
            Tiêu đề đổi theo loại hoàn. Hai luồng nhìn giống hệt nhau ở bước
            chọn hàng, nên nếu tiêu đề cũng như nhau thì nhân viên bấm nhầm nút
            xong không có cách nào biết — đến lúc nhận ra thì phiếu đã tạo.
        -->
        <div class="px-5 py-4 border-b border-gray-200 flex items-start justify-between gap-3">
            <div>
                <h3 id="return-modal-title" class="text-lg font-bold text-gray-900">Hoàn hàng</h3>
                <p id="return-modal-subtitle" class="text-xs text-gray-500 mt-0.5">Chọn sản phẩm và số lượng cần hoàn</p>
            </div>
            <button type="button" onclick="TGSReturnModal.close()"
                class="w-9 h-9 flex-shrink-0 rounded-full hover:bg-gray-100 text-gray-500 text-xl leading-none">✕</button>
        </div>

        <!--
            Thông tin cơ bản của lần hoàn này, đọc như đầu phiếu bán: hoàn cho
            phiếu nào, của khách nào, ai đứng hoàn, lúc mấy giờ. Nhân viên đối
            chiếu ngay tại chỗ, và khi có tranh cãi thì đây là thứ họ chụp lại.
        -->
        <div id="return-modal-meta"
            class="hidden mx-5 mt-3 grid gap-x-5 gap-y-1.5 rounded-lg border border-gray-200 bg-gray-50 px-4 py-2.5 text-xs"
            style="grid-template-columns:repeat(auto-fit,minmax(190px,1fr));"></div>

        <!-- Gợi ý phiếu liên quan: đơn có tách bill mã Z thì hoàn một phiếu
             thường chưa đủ. Chỉ NHẮC, nhân viên tự mở phiếu kia thao tác. -->
        <div id="return-modal-related"
            class="hidden mx-5 mt-3 rounded-lg border border-purple-300 bg-purple-50 px-3 py-2 text-xs text-purple-900">
        </div>

        <div id="return-modal-body" class="flex-1 overflow-y-auto px-5 py-4 space-y-3"></div>

        <div id="return-modal-error"
            class="hidden mx-5 mb-2 px-4 py-2 bg-red-50 border border-red-200 rounded-lg text-sm text-red-700"></div>

        <div class="px-5 pb-5 pt-3 border-t border-gray-100 space-y-3">
            <!-- Tổng tiền hoàn: số cuối cùng nhân viên đối chiếu với tiền đưa lại khách -->
            <div class="flex items-center justify-between rounded-xl bg-rose-50 border border-rose-200 px-4 py-2">
                <span class="text-sm font-semibold text-rose-900">Tổng tiền hoàn khách</span>
                <span id="return-total-amount" class="text-xl font-extrabold text-rose-600">0đ</span>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Phương thức hoàn tiền</label>
                    <input type="hidden" id="return-payment-method" value="cash">
                    <div
                        class="w-full border border-gray-200 rounded-lg text-sm px-3 h-10 bg-gray-50 text-gray-700 font-semibold flex items-center gap-2">
                        <svg class="h-4 w-4 text-emerald-600" fill="none" viewBox="0 0 24 24" stroke="currentColor"
                            stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M3.75 8.25h16.5v7.5H3.75zM12 10.5a1.5 1.5 0 110 3 1.5 1.5 0 010-3z" />
                        </svg>
                        Tiền mặt
                    </div>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Lý do hoàn <span
                            class="text-gray-400 font-normal">(tùy chọn)</span></label>
                    <textarea id="return-reason" rows="1"
                        class="w-full border border-gray-300 rounded-lg text-sm px-3 py-2 focus:outline-none focus:ring-2 focus:ring-rose-400"
                        placeholder="Nhập lý do..."></textarea>
                </div>
            </div>
            <div class="flex gap-3">
                <button type="button" onclick="TGSReturnModal.close()"
                    class="flex-1 h-11 border border-gray-300 rounded-xl text-sm font-medium text-gray-700 hover:bg-gray-50">
                    Hủy
                </button>
                <button type="button" id="return-submit-btn" onclick="TGSReturnModal.submit()" disabled
                    class="flex-1 h-11 bg-rose-500 rounded-xl text-sm font-medium text-white hover:bg-rose-600 disabled:opacity-50 disabled:cursor-not-allowed">
                    Xác nhận hoàn
                </button>
            </div>
        </div>
    </div>
</div>
