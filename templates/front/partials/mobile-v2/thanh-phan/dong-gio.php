<?php
/**
 * MỘT DÒNG HÀNG TRONG GIỎ — dùng chung cho màn bán hàng và màn giỏ hàng.
 *
 * Dựng thành một file vì hai màn đó đều bày dòng hàng, mà bày khác nhau thì
 * nhân viên tưởng là hai thứ khác nhau. Sửa cách bày dòng hàng là sửa ở đây,
 * đúng một chỗ.
 *
 * Mọi số liệu lấy qua đúng các hàm màn PC dùng cho bảng giỏ — không có phép
 * tính nào ở đây:
 *   getDisplayQtyByUnit / getDisplayPriceByUnit / getCompactCartLineTotal
 *   getCompactCartDiscountValue / isZeroValueGiftCartItem / isCartItemTaxMissing
 *
 * @package tgs_pos
 */

defined('ABSPATH') || exit;
?>
<template x-for="(item, index) in getCompactCartRows()"
    :key="item.displayKey || item.cartKey || item.productId || index">
    <div class="m-line">
        <img class="m-line__thumb" alt="" loading="lazy"
            :src="item.image || '<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/images/default.png'); ?>'"
            onerror="this.onerror=null;this.src='<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/images/default.png'); ?>'">

        <div class="m-line__body">
            <div class="m-line__top">
                <div class="m-line__name">
                    <!-- Nhãn ưu đãi đứng TRƯỚC tên: đọc là biết ngay dòng này
                         được tặng hay được giảm, khỏi dò xuống cột tiền. -->
                    <span x-show="isZeroValueGiftCartItem(item)" x-cloak
                        class="m-tag m-tag--gift">TẶNG</span>
                    <span x-show="!isZeroValueGiftCartItem(item) && getCompactCartDiscountValue(item) > 0"
                        x-cloak class="m-tag m-tag--sale"
                        x-text="'KM −' + formatNumber(getCompactCartDiscountValue(item))"></span>
                    <!-- Mã hàng chưa khai thuế suất: dòng này KHÔNG ra đơn được.
                         Báo ngay tại dòng, không đợi tới lúc bấm thanh toán. -->
                    <span x-show="isCartItemTaxMissing(item)" x-cloak
                        class="m-tag m-tag--miss"
                        title="Mã hàng chưa khai thuế suất — không ra đơn được">CHƯA KHAI THUẾ</span>
                    <span x-text="item.name"></span>
                </div>
                <button type="button" class="m-line__del" title="Xóa dòng"
                    x-on:click="removeCompactCartRow(item)">&times;</button>
            </div>

            <div class="m-line__sub">
                <span x-text="formatNumber(getDisplayPriceByUnit(item))"></span>
                <span x-text="' / ' + (getSelectedSaleUnit(item) || item.unit || '')"></span>
                <span x-show="Number(getDisplayStockByUnit(item)) >= 0"
                    x-text="' · Tồn ' + formatNumber(getDisplayStockByUnit(item))"></span>
            </div>

            <div class="m-line__note" x-show="item.note" x-cloak
                x-text="'Ghi chú: ' + item.note"></div>

            <div class="m-line__foot">
                <div class="m-qty">
                    <button type="button" class="m-qty__step"
                        :disabled="!canDecreaseCompactQty(item)"
                        x-on:click="decreaseCompactQty(item)">&minus;</button>
                    <span class="m-qty__val" x-text="formatNumber(getDisplayQtyByUnit(item))"></span>
                    <button type="button" class="m-qty__step"
                        :disabled="isPromotionGiftCartItem(item) && getDisplayQtyByUnit(item) >= getGiftRowMaxQty(item)"
                        x-on:click="increaseCompactQty(item)">+</button>
                </div>
                <div class="m-line__total" x-text="formatNumber(getCompactCartLineTotal(item))"></div>
            </div>

            <!-- Dòng quà: nói rõ được tặng tối đa bao nhiêu, để không phải bấm
                 "+" rồi đoán vì sao số không lên. -->
            <div x-show="isPromotionGiftCartItem(item) && getGiftRowMaxLabel(item)" x-cloak
                class="m-muted" style="margin-top:4px;font-size:11px"
                :title="getGiftRowMaxReason(item)" x-text="getGiftRowMaxLabel(item)"></div>
        </div>
    </div>
</template>
