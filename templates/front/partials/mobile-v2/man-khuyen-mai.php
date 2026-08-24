<?php
/**
 * MÀN 1e — KHUYẾN MÃI & CHIẾT KHẤU.
 *
 * Cùng dữ liệu với bảng khuyến mãi của màn PC — promotionSelectionRows, sinh
 * ra bởi engine trong pos-promotion.js. Khác duy nhất ở cách bày: bảng 10 cột
 * của máy bàn đổi thành thẻ, mỗi thẻ nói ba điều — ưu đãi gì, cho hàng nào,
 * giảm bao nhiêu.
 *
 * Tick vào thẻ gọi thẳng togglePromotionSelectionRow() — cùng một hàm, cùng
 * mọi ràng buộc (hết tồn thì không tick được, trùng sản phẩm thì khoá).
 * KHÔNG có phép tính giảm giá nào trong file này.
 *
 * @package tgs_pos
 */

defined('ABSPATH') || exit;
?>
<?php tgs_mv2_head('Khuyến mãi'); ?>

<div class="m-body">

    <?php
    /*
     * Mở màn là hỏi lại tồn & chương trình. Trong lúc đang hỏi, nút "Áp dụng"
     * ở đáy bị mờ — nếu không nói ra thì nhân viên tưởng máy treo.
     */
    ?>
    <div class="m-fresh is-syncing" x-show="isCheckingPromotions || isPromotionCheckQueued" x-cloak>
        <span class="m-fresh__spin"></span>
        Đang cập nhật tồn &amp; chương trình…
    </div>

    <?php
    /*
     * Kết quả của cú tick vừa rồi — hiện ngay đầu màn.
     *
     * Toast ở góc màn hình bị bàn phím ảo và dải đáy che mất, tick xong không
     * biết đã ăn ưu đãi hay bị chặn. Đây là chỗ luôn nhìn thấy.
     */
    ?>
    <div x-show="promotionSelectionNotice" x-cloak class="m-card m-card__pad"
        :style="promotionSelectionNotice && promotionSelectionNotice.action === 'applied'
            ? 'border-color:var(--m-success);background:var(--m-success-weak)'
            : 'border-color:var(--m-warn);background:var(--m-warn-weak)'"
        style="margin-bottom:10px">
        <div style="font-size:13px;font-weight:700" x-text="getPromotionSelectionNoticeTitle()"></div>
        <div class="m-muted" style="margin-top:2px" x-text="getPromotionSelectionNoticeDetail()"></div>
        <div style="display:flex;gap:8px;margin-top:8px">
            <button type="button" class="m-btn m-btn--outline" style="min-height:36px;font-size:13px"
                x-show="promotionSelectionNotice && promotionSelectionNotice.action === 'removed'"
                x-on:click="undoPromotionSelectionNotice()">Chọn lại</button>
            <button type="button" class="m-btn m-btn--ghost" style="min-height:36px;font-size:13px"
                x-on:click="dismissPromotionSelectionNotice()">Bỏ qua</button>
        </div>
    </div>

    <?php // Bộ lọc chỉ hiện khi danh sách đủ dài để cần lọc ?>
    <div class="m-search" x-show="promotionSelectionRows.length > 6" x-cloak
        style="margin-bottom:12px">
        <?php echo tgs_mv2_icon('search', 'm-search__icon'); ?>
        <input type="text" class="m-search__input" placeholder="Lọc theo mã hàng hoặc tên hàng..."
            x-model="promotionSearchKeyword">
        <button type="button" class="m-search__clear" x-show="promotionSearchKeyword !== ''" x-cloak
            x-on:click="clearPromotionSearch()">&times;</button>
    </div>

    <div class="m-label" style="margin:0 2px 8px">Áp dụng được</div>

    <div class="m-list">
        <template x-for="row in getVisiblePromotionSelectionRows()" :key="'mv2_promo_' + row.rowKey">
            <div class="m-promo"
                :class="[
                    row.selected ? 'is-picked' : '',
                    (row.outOfStock || row.disabled) ? 'is-off' : ''
                ]"
                :title="row.outOfStock
                    ? 'Hết tồn — không xuất quà được'
                    : (row.disabled ? 'Trùng sản phẩm với khuyến mãi đã chọn' : '')"
                x-on:click="togglePromotionSelectionRow(row.rowKey)">

                <span class="m-prod__check" :class="row.selected ? '' : ''"
                    :style="row.selected
                        ? 'background:var(--m-primary);border-color:var(--m-primary);color:#fff'
                        : ''"><?php echo tgs_mv2_icon('check'); ?></span>

                <div class="m-promo__body">
                    <div class="m-promo__name">
                        <span class="m-tag"
                            :class="row.rowType === 'gift' ? 'm-tag--gift' : 'm-tag--sale'"
                            x-text="row.outOfStock ? 'HẾT TỒN' : getPromotionSelectionRowTypeLabel(row)"></span>
                        <span x-text="row.productName"></span>
                    </div>
                    <div class="m-promo__desc">
                        <span x-text="row.sku"></span>
                        <span x-show="row.unitName" x-text="' · ' + row.unitName"></span>
                        <span x-show="row.rowType === 'gift'"
                            x-text="' · Tồn ' + formatNumber(getPromotionSelectionRowDisplayStock(row))"></span>
                        <span x-show="row.rowType !== 'gift' && row.retailPrice > 0"
                            x-text="' · Giá lẻ ' + formatNumber(row.retailPrice)"></span>
                    </div>
                    <div class="m-promo__desc" x-show="row.rowType === 'gift' && getGiftGroupLabel(row)" x-cloak
                        x-text="getGiftGroupLabel(row)"></div>
                </div>

                <div class="m-promo__amt" :class="row.rowType === 'gift' ? 'is-gift' : ''"
                    x-text="mobilePromoRowAmount(row)"></div>
            </div>
        </template>

        <div class="m-empty" x-show="promotionSelectionRows.length === 0">
            <div class="m-empty__art"><?php echo tgs_mv2_icon('gift'); ?></div>
            <div class="m-empty__title">Không có khuyến mãi</div>
            <div class="m-empty__desc">Giỏ hàng này chưa khớp chương trình nào đang chạy.</div>
        </div>

        <?php
        /*
         * Có khuyến mãi nhưng bộ lọc không khớp — phải nói khác hẳn trường hợp
         * trên. Bày giống nhau thì nhân viên tưởng đơn hết ưu đãi và bỏ qua.
         */
        ?>
        <div class="m-empty"
            x-show="promotionSelectionRows.length > 0 && getVisiblePromotionSelectionRows().length === 0" x-cloak>
            <div class="m-empty__title">Không có dòng nào khớp bộ lọc</div>
            <button type="button" class="m-btn m-btn--outline" x-on:click="clearPromotionSearch()">
                Xóa bộ lọc
            </button>
        </div>
    </div>

    <div class="m-card m-card__pad" style="margin-top:10px;border-color:var(--m-warn)"
        x-show="hasPromotionPendingActions()" x-cloak>
        <div style="display:flex;gap:8px;align-items:flex-start">
            <span style="color:var(--m-warn);flex:0 0 auto"><?php echo tgs_mv2_icon('warn', ''); ?></span>
            <span class="m-muted">Cần chọn đủ quà / HSD / mã định danh thì mới thanh toán được.</span>
        </div>
    </div>

</div>

<div class="m-foot">
    <div class="m-sum__line" style="font-size:14px">
        <span>Tổng giảm</span>
        <strong style="color:var(--m-primary)"
            x-text="getCombinedDiscountTotal() > 0 ? '−' + formatNumber(getCombinedDiscountTotal()) : '0'"></strong>
    </div>
    <button type="button" class="m-btn m-btn--primary"
        :disabled="isCheckingPromotions || isPromotionCheckQueued"
        x-on:click="mobileBack()">
        Áp dụng
    </button>
</div>
