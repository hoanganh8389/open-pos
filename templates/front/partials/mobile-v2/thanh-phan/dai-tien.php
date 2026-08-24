<?php
/**
 * DẢI TIỀN GHIM ĐÁY MÀN — tiền hàng, chiết khấu, tổng, khuyến mãi, nút chốt.
 *
 * Ghim đáy chứ không nằm cuối trang: tổng tiền là thứ nhân viên nhìn liên tục
 * trong lúc thêm hàng, mà cuộn xuống mới thấy thì mỗi lần thêm một món lại
 * phải cuộn một lần.
 *
 * Các con số lấy qua đúng hàm của màn PC — getTotalPrice /
 * getCombinedDiscountTotal / getTotalWithTax. Không cộng trừ gì ở đây.
 *
 * @package tgs_pos
 */

defined('ABSPATH') || exit;
?>
<div class="m-sum__line">
    <span x-text="'Tiền hàng · ' + formatNumber(getCompactCartQtyTotal() || 0) + ' sản phẩm'"></span>
    <strong x-text="formatNumber(getTotalPrice())"></strong>
</div>

<div class="m-sum__line m-sum__line--minus" x-show="getCombinedDiscountTotal() > 0" x-cloak>
    <span>Chiết khấu</span>
    <strong x-text="'−' + formatNumber(getCombinedDiscountTotal())"></strong>
</div>

<div class="m-grand">
    <span class="m-grand__label">Tổng thanh toán</span>
    <span class="m-grand__value" x-text="formatNumber(getTotalWithTax()) + ' đ'"></span>
</div>

<!--
    HÀNG KHUYẾN MÃI.

    Luôn hiện, kể cả khi không có chương trình nào — để "không có khuyến mãi"
    là một câu trả lời nhìn thấy được, chứ không phải một khoảng trống mà nhân
    viên phải tự đoán nghĩa.
-->
<button type="button" class="m-promo-row" x-on:click="mobileOpenPromotions()">
    <span>
        Khuyến mãi
        <span x-show="mobileHasUnseenPromotion()" x-cloak
            style="display:inline-block;width:7px;height:7px;border-radius:50%;background:var(--m-danger);margin-left:5px;vertical-align:2px"
            title="Có ưu đãi chưa xem"></span>
    </span>
    <span class="m-promo-row__right">
        <span class="m-promo-row__state"
            :class="mobilePromotionLabel() === 'Không có' ? 'is-empty' : ''"
            x-text="mobilePromotionLabel()"></span>
        <span class="m-rowlink__chev"><?php echo tgs_mv2_icon('chevron'); ?></span>
    </span>
</button>

<?php
/*
 * HAI NÚT CHỐT, KHÔNG PHẢI MỘT.
 *
 * Hoá đơn đang gánh một phiếu hoàn (đổi trả) đi ĐƯỜNG RIÊNG — số tiền đã chốt
 * sẵn và luôn tiền mặt, không qua bước chọn hình thức trả. Giữ đúng cách màn
 * PC làm; gộp làm một nút là hộp thu tiền hỏi số của phiếu bán thay vì phần
 * chênh, lỗi đã từng xảy ra.
 */
?>
<button type="button" class="m-btn m-btn--primary"
    x-show="hasPendingExchangeReturn()" x-cloak
    :disabled="!canStartCompactCheckout()"
    x-on:click="openExchangeConfirmModal()">
    Xác nhận hoàn kết hợp đổi trả
</button>

<button type="button" class="m-btn m-btn--primary"
    x-show="!hasPendingExchangeReturn()"
    :disabled="!canStartCompactCheckout()"
    x-on:click="mobileOpenPayment()">
    <span x-show="!isCompactCheckoutBusy()">Thanh toán</span>
    <span x-show="isCompactCheckoutBusy()" x-cloak
        x-text="isVerifyingCart ? 'Đang kiểm tra tồn…' : 'Đang xử lý…'"></span>
</button>
