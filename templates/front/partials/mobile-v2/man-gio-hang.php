<?php
/**
 * MÀN 1c — GIỎ HÀNG.
 *
 * Màn chốt của phần chọn hàng: sửa số lượng, xoá dòng, gắn khách, xem tiền.
 * Dải tiền ghim đáy nên tổng luôn thấy được trong lúc còn đang sửa giỏ.
 *
 * Màn này chỉ dành cho sản phẩm. Khách hàng và ghi chú được xử lý tập trung ở
 * bước Thanh toán để người bán không phải chỉnh cùng một thông tin ở hai nơi.
 *
 * @package tgs_pos
 */

defined('ABSPATH') || exit;
?>
<?php
tgs_mv2_head('Giỏ hàng', [
    'back'      => "mobileGo('ban_hang', false)",
    'center'    => false,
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
            <div class="m-empty__desc">Quay lại màn Bán hàng để tìm hoặc quét sản phẩm.</div>
        </div>
    </template>

    <div class="m-list" x-show="mobileHasCart()">
        <?php TGS_POS_Mobile_V2::screen('thanh-phan/dong-gio'); ?>
    </div>

    <div style="height:10px"></div>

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
