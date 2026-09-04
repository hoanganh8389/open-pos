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

<?php
/*
 * ─── DẢI ĐỐI TRỪ — chỉ hiện khi hoá đơn đang gánh một phiếu hoàn ─────────
 *
 * Bản chất vẫn là HAI phiếu: một phiếu hoàn và một phiếu bán mới. Dải này
 * không tạo ra phiếu thứ ba, nó chỉ trả lời câu duy nhất nhân viên cần biết
 * lúc đứng quầy: rốt cuộc thu thêm bao nhiêu, hay trả lại khách bao nhiêu.
 *
 * ── VÌ SAO PHẢI CÓ Ở ĐÂY ────────────────────────────────────────────────
 *
 * Thiếu nó thì màn bán hàng chỉ còn "TỔNG THANH TOÁN 450.000" — đúng cho hàng
 * bán mới, nhưng SAI với thứ nhân viên sắp làm: khách chỉ đưa thêm 431.000.
 * Nhân viên đọc con số to nhất trên màn rồi thu nhầm 19.000, mà tới lúc bấm
 * xác nhận mới thấy số thật thì tiền đã cầm trên tay.
 *
 * Luôn hiện, không phải bấm gì — giấu sau một nút bung thì đúng lúc cần nhất
 * lại không thấy.
 *
 * Dùng ĐÚNG bộ hàm của màn máy bàn (pos-exchange-return.js), không tính lại:
 * getPendingExchangeDifference() đã lo dấu (dương = khách trả thêm).
 */
?>
<div class="m-offset" x-show="hasPendingExchangeReturn()" x-cloak>
    <div class="m-offset__head">
        <span class="m-offset__title">Hoàn hàng kết hợp đổi trả</span>
        <?php
        /*
         * "Bỏ phần hoàn" phải nằm ngay đây, không chôn trong menu.
         *
         * Quét nhầm một dòng hoàn là chuyện xảy ra thật, và lúc đó đường thoát
         * duy nhất phải ở ngay cạnh chỗ vừa thấy mình nhầm.
         */
        ?>
        <button type="button" class="m-offset__drop"
            x-on:click="cancelPendingExchangeReturn()"
            title="Bỏ phần hoàn, quay lại bán hàng bình thường">Bỏ phần hoàn</button>
    </div>

    <div class="m-offset__line">
        <span>Phiếu hoàn <strong x-text="pendingExchangeSaleCode()"></strong></span>
        <strong class="m-offset__minus"
            x-text="'−' + formatNumber(getPendingExchangeRefundTotal())"></strong>
    </div>
    <div class="m-offset__line">
        <span>Hàng bán mới</span>
        <strong x-text="formatNumber(getTotalWithTax())"></strong>
    </div>

    <div class="m-offset__result"
        :class="getPendingExchangeDifference() >= 0 ? 'is-collect' : 'is-refund'">
        <span x-text="getPendingExchangeDifference() >= 0 ? 'Khách trả thêm' : 'Trả lại khách'"></span>
        <strong x-text="formatNumber(Math.abs(getPendingExchangeDifference())) + ' đ'"></strong>
    </div>

    <?php
    /*
     * Phần chênh thu theo ĐÚNG hình thức đang chọn ở ô "Hình thức thanh toán"
     * phía trên (tiền mặt / một cổng QR / Đa HTTT) — không còn ép cứng tiền
     * mặt như trước. Dòng đối trừ (đúng bằng phiếu hoàn) mới là phần luôn
     * tiền mặt, tự chốt ở server, không hiện lựa chọn ở đây.
     */
    ?>
    <div class="m-offset__line" x-show="getPendingExchangeDifference() > 0" x-cloak>
        <span>Thu qua</span>
        <strong x-text="getExchangeExtraMethodLabel()"></strong>
    </div>
    <div class="m-offset__note">Phiếu đối trừ luôn <strong>tiền mặt</strong>, đúng bằng phiếu hoàn.</div>

    <?php
    /*
     * Luồng đối trừ không chi tiền mặt lại cho khách — chỉ thu thêm hoặc thu
     * đủ. Thiếu bù thì bắt bổ sung hàng, giống hệt màn máy bàn (xem
     * hasExchangeRefundShortfall() trong pos-exchange-return.js — dùng CHUNG,
     * không tính lại ở đây).
     */
    ?>
    <div class="m-offset__note m-offset__note--warn" x-show="hasExchangeRefundShortfall()" x-cloak>
        Hàng bán mới chưa đủ bù phiếu hoàn. Chọn thêm hàng cho đủ, hoặc bấm
        "Bỏ phần hoàn" để huỷ.
    </div>

    <?php
    /*
     * ─── NÓI RA VÌ SAO NÚT ĐANG XÁM ─────────────────────────────────────
     *
     * canStartCompactCheckout() đòi giỏ có ít nhất một dòng — luật chung của
     * cả hai giao diện, không phải chuyện riêng của luồng đối trừ. Nhưng ở đây
     * nó rơi vào đúng một khoảnh khắc dễ hiểu lầm: bước 1 vừa xong, màn bán
     * hàng mở ra với giỏ TRỐNG và một nút xám không giải thích gì.
     *
     * Nhân viên đứng nhìn, không biết mình thiếu gì, rồi bấm mãi vào một nút
     * không bấm được. Một câu là xong.
     */
    ?>
    <div class="m-offset__note m-offset__note--warn" x-show="!mobileHasCart()" x-cloak>
        Chưa chọn hàng đổi — thêm ít nhất một mặt hàng vào giỏ rồi mới xác nhận được.
    </div>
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
        <span class="m-row__chev"><?php echo tgs_mv2_icon('chevron'); ?></span>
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
    :disabled="!canStartCompactCheckout() || hasExchangeRefundShortfall()"
    x-on:click="mobileOpenExchangeConfirm()">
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
