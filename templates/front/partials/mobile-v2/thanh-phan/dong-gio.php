<?php
/**
 * MỘT DÒNG HÀNG TRONG GIỎ — dùng chung cho màn bán hàng và màn giỏ hàng.
 *
 * Dựng thành một file vì hai màn đó đều bày dòng hàng, mà bày khác nhau thì
 * nhân viên tưởng là hai thứ khác nhau. Sửa cách bày dòng hàng là sửa ở đây,
 * đúng một chỗ.
 *
 * Mọi số liệu VÀ mọi thao tác sửa dòng đều đi qua đúng hàm mà bảng giỏ của máy
 * bàn dùng — không có phép tính nào ở đây:
 *   getDisplayQtyByUnit / getDisplayPriceByUnit / getCompactCartLineTotal
 *   getCompactCartDiscountValue / isZeroValueGiftCartItem / isCartItemTaxMissing
 *   isCompactSaleUnitEditable / getCompactSaleUnitOptions / changeSaleUnit
 *
 * @package tgs_pos
 */

defined('ABSPATH') || exit;
?>
<template x-for="(item, index) in getCompactCartRows()"
    :key="item.displayKey || item.cartKey || item.productId || index">
    <div class="m-line">
        <?php
        /*
         * SỐ THỨ TỰ — cùng vai với cột STT của bảng giỏ máy bàn.
         *
         * Giỏ chục món thì "món thứ mấy" là cách duy nhất để đọc đối chiếu với
         * khách và với hàng trên quầy: tên hàng ở shop này gần trùng nhau hàng
         * loạt, chỉ tay vào dòng thì cũng phải gọi được tên vị trí của nó.
         */
        ?>
        <span class="m-line__no" x-text="index + 1"></span>

        <img class="m-line__thumb" alt="" loading="lazy"
            :src="item.image || '<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/images/default.png'); ?>'"
            onerror="this.onerror=null;this.src='<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/images/default.png'); ?>'">

        <div class="m-line__body">
            <div class="m-line__top">
                <div class="m-line__name" :title="item.name">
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

            <?php
            /*
             * MÃ HÀNG — đứng riêng một dòng, ngay dưới tên.
             *
             * Tên hàng ở đây gần giống nhau hàng loạt ("SUDD Bio Grow Plus+
             * 110ml" cạnh "SUDD Bio Grow Plus+ 180ml"), nên khi đối chiếu giỏ
             * với hàng thật hay với phiếu, thứ nhân viên tra là mã chứ không
             * phải tên. Lưới hàng bên phải đã in mã; giỏ mà không in thì vừa
             * thêm xong đã không kiểm lại được vào cái gì.
             *
             * Cùng thứ tự ưu tiên với bảng giỏ của máy bàn
             * (pos-layout-tailwind.php) để hai máy đọc ra cùng một mã.
             */
            ?>
            <div class="m-line__code"
                x-text="item.sku || item.barcodeMain || item.productId || '—'"></div>

            <div class="m-line__sub">
                <?php
                /*
                 * Dòng quà in chữ "Tặng" thay cho số 0.
                 *
                 * Bày y như dòng bán thì nó ra "0 / Lọ", và người đọc phải tự
                 * suy số 0 đó là giá. Chữ nói thẳng ra thì khỏi phải suy.
                 */
                ?>
                <span x-show="isZeroValueGiftCartItem(item)" x-cloak
                    style="color:var(--m-success);font-weight:600">Tặng ·</span>
                <span x-show="!isZeroValueGiftCartItem(item)"
                    x-text="formatNumber(getDisplayPriceByUnit(item)) + ' /'"></span>

                <?php
                /*
                 * Ô CHỌN ĐƠN VỊ TÍNH — cùng bộ hàm với bảng giỏ của máy bàn.
                 *
                 * Luôn in ra ô chọn rồi KHOÁ khi mã hàng chỉ có một ĐVT, thay vì
                 * dựng hai nhánh hiện/ẩn. Hai nhánh thì sớm muộn một nhánh được
                 * sửa còn nhánh kia bị quên, và người bán ở hai máy thấy hai
                 * kiểu. Trạng thái khoá đã được CSS trả về đúng dáng chữ thường.
                 */
                ?>
                <span class="m-unit">
                    <select class="m-unit__select"
                        :disabled="!isCompactSaleUnitEditable(item)"
                        :value="getSelectedSaleUnit(item)"
                        x-on:change="changeSaleUnit(item, $event.target.value)"
                        :title="isCompactSaleUnitEditable(item) ? 'Đổi đơn vị tính' : ''">
                        <template x-for="option in getCompactSaleUnitOptions(item)"
                            :key="String(option.unit) + '_' + String(option.ratio)">
                            <option :value="option.unit" x-text="option.unit"></option>
                        </template>
                    </select>
                </span>

                <span x-show="Number(getDisplayStockByUnit(item)) >= 0"
                    x-text="'· Tồn ' + formatNumber(getDisplayStockByUnit(item))"></span>
            </div>

            <div class="m-line__note" x-show="item.note" x-cloak
                x-text="'Ghi chú: ' + item.note"></div>

            <div class="m-line__foot">
                <?php
                /*
                 * ─── SỐ LƯỢNG: BẤM VÀO LÀ GÕ THẲNG ──────────────────────
                 *
                 * Bản đầu chỉ có một thẻ <span> in ra con số — muốn 21 lốc thì
                 * bấm "+" hai mươi lần. Ở quầy sỉ đó không phải chuyện hiếm.
                 *
                 * Dùng LẠI nguyên bộ máy gõ số của bảng giỏ máy bàn:
                 *   startCompactQtyEdit / isCompactQtyEditing / compactQtyDraft
                 *   commitCompactQtyEdit / cancelCompactQtyEdit
                 *   handleCompactQtyEditEnter / navigateCompactQtyEdit
                 *
                 * Không viết đường đặt số thứ hai: commitCompactQtyEdit() không
                 * chỉ gán số — nó quy đổi theo ĐVT đang chọn, tách riêng dòng
                 * quà (trần khuyến mãi), tách riêng dòng HTsoft, và bắt lại
                 * nhánh chọn lô cho mã theo dõi lot khi TĂNG số. Chép lại bốn
                 * nhánh đó là chép lỗi.
                 *
                 * class `pos-compact-qty-input` phải giữ: startCompactQtyEdit()
                 * tìm ô bằng đúng document.querySelector(".pos-compact-qty-input")
                 * để tự đưa con trỏ vào và bôi đen sẵn. Bỏ class là bấm vào số
                 * xong vẫn phải bấm thêm một nhịp nữa mới gõ được. Luồng này
                 * không dựng bảng giỏ của máy bàn nên trong trang chỉ có MỘT ô
                 * mang class đó.
                 */
                ?>
                <div class="m-qty">
                    <button type="button" class="m-qty__step"
                        :disabled="!canDecreaseCompactQty(item)"
                        x-on:click="decreaseCompactQty(item)">&minus;</button>

                    <template x-if="!isCompactQtyEditing(item)">
                        <span class="m-qty__val" title="Bấm để gõ thẳng số lượng"
                            x-on:click="startCompactQtyEdit(item)"
                            x-text="formatNumber(getDisplayQtyByUnit(item))"></span>
                    </template>

                    <template x-if="isCompactQtyEditing(item)">
                        <input type="text" inputmode="numeric"
                            class="m-qty__input pos-compact-qty-input"
                            x-model="compactQtyDraft"
                            x-on:keydown.arrow-up.prevent="navigateCompactQtyEdit(item, -1, $event)"
                            x-on:keydown.arrow-down.prevent="navigateCompactQtyEdit(item, 1, $event)"
                            x-on:keydown.enter.prevent="handleCompactQtyEditEnter(item, $event)"
                            x-on:keydown.escape.prevent="cancelCompactQtyEdit()"
                            x-on:blur="commitCompactQtyEdit(item)">
                    </template>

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
