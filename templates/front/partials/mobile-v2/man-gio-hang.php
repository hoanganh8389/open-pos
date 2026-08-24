<?php
/**
 * MÀN 1c — GIỎ HÀNG.
 *
 * Màn chốt của phần chọn hàng: sửa số lượng, xoá dòng, gắn khách, xem tiền.
 * Dải tiền ghim đáy nên tổng luôn thấy được trong lúc còn đang sửa giỏ.
 *
 * Khách hàng ở đây là MỘT HÀNG BẤM SANG MÀN KHÁC, không phải ô tìm nhúng tại
 * chỗ: ô tìm khách kéo theo dropdown kết quả, mà dropdown trên màn hẹp thì che
 * mất chính cái giỏ đang sửa.
 *
 * @package tgs_pos
 */

defined('ABSPATH') || exit;
?>
<?php
tgs_mv2_head('Giỏ hàng', [
    'back'   => "mobileGo('ban_hang', false)",
    'center' => false,
    'act'    => '+ Thêm',
    'act_do' => 'mobileOpenPicker()',
    'sub'    => "getCurrentInvoiceCodeDisplay() + ' · ' + getCurrentInvoiceMeta().workShift",
]);
?>

<div class="m-body">

    <template x-if="!mobileHasCart()">
        <div class="m-empty">
            <div class="m-empty__art"><?php echo tgs_mv2_icon('cart'); ?></div>
            <div class="m-empty__title">Giỏ đang trống</div>
            <div class="m-empty__desc">Thêm sản phẩm để tiếp tục bán.</div>
            <button type="button" class="m-btn m-btn--primary" x-on:click="mobileOpenPicker()">
                + Thêm sản phẩm
            </button>
        </div>
    </template>

    <div class="m-list" x-show="mobileHasCart()">
        <?php TGS_POS_Mobile_V2::screen('thanh-phan/dong-gio'); ?>
    </div>

    <div style="height:10px"></div>

    <?php // Khách hàng — bấm sang màn chọn khách ?>
    <button type="button" class="m-rowlink" x-on:click="mobileGo('chon_khach')">
        <span class="m-rowlink__label">Khách hàng</span>
        <span class="m-rowlink__value" :class="mobileCustomerLabel() ? '' : 'is-empty'"
            x-text="mobileCustomerLabel() || 'Chọn'"></span>
        <span class="m-rowlink__chev"><?php echo tgs_mv2_icon('chevron'); ?></span>
    </button>

    <div style="height:10px"></div>

    <?php // Ghi chú cả hoá đơn. Ghi chú TỪNG DÒNG nằm ngay ở dòng đó. ?>
    <div class="m-card m-card__pad">
        <label class="m-field__label">Ghi chú hóa đơn</label>
        <textarea class="m-field__input" x-model="orderNote"
            x-on:input="handleCartNoteInput($event)"
            placeholder="Ví dụ: giao chiều, khách hẹn quay lại..."></textarea>
    </div>

    <?php
    /*
     * "Xóa toàn bộ giỏ" cố ý bày NHẸ đi: chữ, không phải nút.
     *
     * Đây là thao tác không lấy lại được, và nó chỉ dùng khi khách bỏ cả đơn —
     * hiếm. Cho nó một nút trắng to bằng cả bề ngang thì nó nặng ngang nút
     * Thanh toán, mà hai việc đó không hề ngang nhau.
     */
    ?>
    <div style="height:6px"></div>

    <button type="button" class="m-textlink m-textlink--danger"
        x-show="mobileHasCart()" x-on:click="clearCart()">
        Xóa toàn bộ giỏ
    </button>

    <?php // Chừa chỗ cho dải tiền ghim đáy, không để nó đè lên nút cuối cùng ?>
    <div style="height:8px"></div>

</div>

<div class="m-foot">
    <?php TGS_POS_Mobile_V2::screen('thanh-phan/dai-tien'); ?>
</div>
