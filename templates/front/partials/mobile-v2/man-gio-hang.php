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
    'back'      => "mobileGo('ban_hang', false)",
    'center'    => false,
    'act'       => '+ Thêm',
    'act_style' => 'pill',
    'act_do'    => 'mobileOpenPicker()',
    // Số phiếu · ca · người bán — đúng dòng phụ của bản vẽ
    'sub'       => "getCurrentInvoiceCodeDisplay() + ' · Ca ' + getCurrentInvoiceMeta().workShift"
                   . " + (cashierName ? ' · ' + cashierName : '')",
]);
?>

<div class="m-body">

    <?php
    /*
     * Dải chọn giỏ, giống màn bán hàng. Đây là hai màn duy nhất có nó — xem lý
     * do ở man-ban-hang.php.
     */
    ?>
    <div class="m-tabs" x-show="orderTabs.length > 1" x-cloak>
        <template x-for="(tab, index) in orderTabs" :key="tab.id">
            <button type="button" class="m-tab" :class="activeTabId === tab.id ? 'is-on' : ''"
                x-on:click="mobileSwitchTab(tab.id)">
                <span x-text="mobileTabLabel(tab, index)"></span>
            </button>
        </template>
        <button type="button" class="m-tab m-tab--add" x-on:click="mobileAddTab()"
            title="Mở giỏ cho khách khác" aria-label="Mở giỏ cho khách khác">+</button>
    </div>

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

    <?php
    /*
     * KHÁCH HÀNG + GHI CHÚ GOM VÀO MỘT KHỐI.
     *
     * Ba thứ này trước đây nằm rời: một thẻ Khách hàng, một dòng chữ "+ Thêm ghi
     * chú", một dòng chữ "Xóa toàn bộ giỏ" — thả trôi giữa vùng nền xám. Mỗi cái
     * một dáng, không cái nào ra dáng gì, và mắt không biết chúng có liên quan
     * tới nhau không.
     *
     * Gom thành khối hàng có đường kẻ ngăn: đọc một lượt là hết những gì còn
     * chỉnh được cho hoá đơn này.
     */
    ?>
    <div class="m-rows">
        <button type="button" class="m-row" x-on:click="mobileGo('chon_khach')">
            <span class="m-row__label">Khách hàng</span>
            <span class="m-row__value" :class="mobileCustomerLabel() ? '' : 'is-empty'"
                x-text="mobileCustomerLabel() || 'Chọn'"></span>
            <span class="m-row__chev"><?php echo tgs_mv2_icon('chevron'); ?></span>
        </button>

        <?php
        /*
         * Ghi chú mở ra ngay trong khối, không nhảy sang màn khác: nó thường
         * được gõ trong lúc còn đang nhìn giỏ hàng.
         *
         * Đơn đã có ghi chú thì ô TỰ MỞ — gấp lại thì chữ vừa gõ biến mất khỏi
         * màn, và người bán không có cách nào biết đơn này đang mang ghi chú gì.
         */
        ?>
        <button type="button" class="m-row" x-on:click="mobileToggleNote()">
            <span class="m-row__label">Ghi chú hóa đơn</span>
            <span class="m-row__value" :class="orderNote ? '' : 'is-empty'"
                x-text="orderNote ? 'Đang có' : 'Thêm'"></span>
            <span class="m-row__chev"
                :style="(mobileNoteOpen || orderNote) ? 'transform:rotate(90deg)' : ''">
                <?php echo tgs_mv2_icon('chevron'); ?>
            </span>
        </button>

        <div class="m-row__panel" x-show="mobileNoteOpen || orderNote" x-cloak>
            <textarea class="m-field__input" x-model="orderNote"
                x-on:input="handleCartNoteInput($event)"
                placeholder="Ví dụ: giao chiều, khách hẹn quay lại..."></textarea>
        </div>
    </div>

    <?php
    /*
     * "Xóa toàn bộ giỏ" đứng RIÊNG một khối.
     *
     * Không gộp chung với hai hàng trên: đó là hai hàng để chỉnh sửa, còn đây là
     * thao tác không lấy lại được. Đứng riêng thì không ai trượt tay từ "Ghi chú"
     * xuống mất cả giỏ.
     */
    ?>
    <div class="m-rows" style="margin-top:10px" x-show="mobileHasCart()">
        <button type="button" class="m-row m-row--danger" x-on:click="clearCart()">
            <span class="m-row__label">Xóa toàn bộ giỏ</span>
        </button>
    </div>

    <?php // Chừa chỗ cho dải tiền ghim đáy, không để nó đè lên nút cuối cùng ?>
    <div style="height:8px"></div>

</div>

<div class="m-foot">
    <?php TGS_POS_Mobile_V2::screen('thanh-phan/dai-tien'); ?>
</div>
