<?php
/**
 * MÀN 1f — THANH TOÁN & XÁC NHẬN.
 *
 * Đây chính là hộp thu tiền của màn PC, trải ra thành một màn. Nó dùng CÙNG
 * state: cashInputValue, cashChangeValue, paymentMethod — nên số nhân viên gõ
 * ở đây đi thẳng vào phiếu thu, không qua một bản sao nào.
 *
 * Nút "Hoàn tất đơn" gọi mobileConfirmPayment() → submitOrder(). Đi qua
 * submitOrder() chứ không gọi tắt: đó là chỗ đặt cổng đối trừ đổi trả, cổng mã
 * hàng chưa khai thuế suất, cổng đối chiếu lại tồn & giá, và nhánh chia tiền
 * nhiều hình thức. Gọi tắt là bỏ hết.
 *
 * Cổng thuế (màn 1g) tự bật SAU khi đơn đã lưu — đó là hộp thoại
 * viettelItemReview có sẵn, in ở gốc trang và đã được bày lại cho khổ hẹp
 * trong css.php. Không dựng bản thứ hai: hai bản chặn là có ngày hai bản chặn
 * khác nhau.
 *
 * @package tgs_pos
 */

defined('ABSPATH') || exit;
?>
<?php
tgs_mv2_head('Thanh toán', [
    'sub' => "'Bước 2/2 · ' + getCurrentInvoiceCodeDisplay()",
]);
?>

<div class="m-body">

    <?php // ─── Tóm tắt tiền ──────────────────────────────────────────── ?>
    <div class="m-card m-pay-recap">
        <div class="m-sum__line">
            <span x-text="'Tiền hàng (' + formatNumber(getCompactCartQtyTotal() || 0) + ' sản phẩm)'"></span>
            <strong x-text="formatNumber(getTotalPrice())"></strong>
        </div>
        <div class="m-sum__line m-sum__line--minus" x-show="getCombinedDiscountTotal() > 0" x-cloak>
            <span>Khuyến mãi &amp; chiết khấu</span>
            <strong x-text="'−' + formatNumber(getCombinedDiscountTotal())"></strong>
        </div>
        <div class="m-pay-due">
            <span>Khách phải trả</span>
            <strong x-text="formatNumber(getTotalWithTax())"></strong>
        </div>
    </div>

    <div style="height:10px"></div>

    <?php // Chọn khách ngay tại bước thanh toán, không mở màn con. ?>
    <div class="m-card m-checkout-customer" style="overflow:hidden;padding:0">
        <div class="m-card__pad" style="padding-bottom:8px">
            <div class="m-checkout-customer__head">
                <div class="m-label">Khách hàng <span style="color:var(--m-danger)">*</span></div>
                <button type="button" class="m-checkout-customer__new"
                    x-on:click="openCustomerModalFromSearch()">+ Khách mới</button>
            </div>
            <div class="m-muted" style="margin-top:3px" x-show="!mobileHasConfirmedCustomer()" x-cloak>
                Chọn Khách lẻ hoặc tìm khách bằng số điện thoại.
            </div>
        </div>

        <button type="button" class="m-cust"
            :class="mobileHasConfirmedCustomer() && isGuestCustomer(selectedCustomer) ? 'is-picked' : ''"
            x-on:click="mobileCheckoutPickGuest()">
            <span class="m-cust__ava">K</span>
            <span class="m-cust__body">
                <span class="m-cust__name">Khách lẻ</span>
                <span class="m-cust__meta">Không lưu thông tin</span>
            </span>
            <span class="m-cust__pick"><?php echo tgs_mv2_icon('check'); ?></span>
        </button>

        <div class="m-card__pad" style="padding-top:10px">
            <div class="m-search">
                <?php echo tgs_mv2_icon('search', 'm-search__icon'); ?>
                <input type="tel" inputmode="tel" class="m-search__input" placeholder="Nhập số điện thoại khách"
                    x-model="customerSearch" x-ref="customerSearchInput" autocomplete="off"
                    x-on:input.debounce.300ms="searchCustomer()"
                    x-on:keydown.enter.prevent="await mobileCheckoutCustomerSearchEnter()">
                <div x-show="isSearchingCustomer" x-cloak class="m-fresh__spin" style="color:var(--m-primary)"></div>
                <button type="button" class="m-search__clear" x-show="customerSearch.length > 0 && !isSearchingCustomer"
                    x-cloak x-on:click="mobileCheckoutClearCustomerSearch()" title="Xóa số điện thoại">&times;</button>
            </div>
        </div>

        <template x-if="mobileHasConfirmedCustomer() && !isGuestCustomer(selectedCustomer)">
            <div class="m-cust is-picked">
                <span class="m-cust__ava" x-text="mobileInitials(selectedCustomer?.name)"></span>
                <span class="m-cust__body">
                    <span class="m-cust__name" x-text="selectedCustomer?.name || 'Khách hàng'"></span>
                    <span class="m-cust__meta" x-text="mobileCustomerMeta(selectedCustomer)"></span>
                </span>
                <span class="m-cust__pick"><?php echo tgs_mv2_icon('check'); ?></span>
            </div>
        </template>

        <div x-show="customerSearch.length >= 2" x-cloak>
            <template x-for="customer in customerResults" :key="customer.id">
                <button type="button" class="m-cust"
                    :class="mobileHasConfirmedCustomer() && !isGuestCustomer(selectedCustomer) && selectedCustomer?.id === customer.id ? 'is-picked' : ''"
                    x-on:click="mobileCheckoutPickCustomer(customer)">
                    <span class="m-cust__ava" x-text="mobileInitials(customer.name)"></span>
                    <span class="m-cust__body">
                        <span class="m-cust__name" x-text="customer.name || 'Khách hàng'"></span>
                        <span class="m-cust__meta" x-text="mobileCustomerMeta(customer)"></span>
                    </span>
                    <span class="m-cust__pick"><?php echo tgs_mv2_icon('check'); ?></span>
                </button>
            </template>

            <div class="m-muted" style="padding:10px 14px 14px;text-align:center"
                x-show="!isSearchingCustomer && customerResults.length === 0 && !mobileCheckoutSearchMatchesSelectedCustomer()">
                Không tìm thấy khách theo số điện thoại này.
            </div>
        </div>
    </div>

    <div style="height:10px"></div>

    <?php // ─── Hình thức thanh toán ──────────────────────────────────── ?>
    <div class="m-card m-card__pad">
        <div class="m-label" style="margin-bottom:8px">Hình thức</div>
        <div class="m-seg">
            <template x-for="option in mobilePaymentOptions()" :key="option.value">
                <button type="button" class="m-seg__btn" :class="paymentMethod === option.value ? 'is-on' : ''"
                    x-on:click="mobileSetPaymentMethod(option.value)" x-text="option.label"></button>
            </template>
        </div>

        <?php
        /*
         * Ô "Khách đưa" chỉ có nghĩa với tiền mặt.
         *
         * Với chuyển khoản / quẹt mã, số khách đưa là đúng bằng tiền hoá đơn —
         * để ô đó đứng đây thì có ngày nó giữ lại con số của một đơn tiền mặt
         * trước đó rồi in ra bill "tiền trả lại 468.000" cho một đơn chuyển
         * khoản. Lỗi này đã xảy ra một lần.
         */
        ?>
        <template x-if="mobileIsCash()">
            <div style="margin-top:14px">
                <div class="m-label" style="margin-bottom:6px">Khách đưa</div>
                <input type="text" inputmode="numeric" class="m-cash-input" x-ref="cashInputField"
                    :value="cashInputValue" x-on:input="handleCashInputChange($event)"
                    x-on:focus="$event.target.select()" <?php
                    /*
                     * Enter trong ô tiền = chốt đơn, giống máy bàn.
                     *
                     * blur() trước để bàn phím ảo thu lại — không thì hộp hoá
                     * đơn hiện ra sau đó bị bàn phím che mất một nửa.
                     */
                    ?> x-on:keydown.enter.prevent="$event.target.blur(); await mobileConfirmPayment()">

                <div class="m-quick">
                    <template x-for="amount in mobileCashQuickPicks()" :key="'mv2_cash_' + amount">
                        <button type="button" class="m-quick__btn" x-on:click="mobileApplyCashPick(amount)"
                            x-text="formatNumber(amount)"></button>
                    </template>
                </div>

                <div class="m-change">
                    <span>Tiền trả lại khách</span>
                    <strong x-text="formatNumber(getCashChangeAmount())"></strong>
                </div>

                <div class="m-muted" style="margin-top:8px;color:var(--m-danger)" x-show="getCashValidationError()"
                    x-cloak x-text="getCashValidationError()"></div>
            </div>
        </template>

        <?php
        /*
         * Chia tiền nhiều hình thức đi ĐƯỜNG RIÊNG: hộp chia tiền của màn PC.
         * Nó có phần đối chiếu từng dòng tiền và phần QR, dựng lại ở đây thì
         * thành hai bản luật chia tiền.
         */
        ?>
        <template x-if="paymentMethod === 'split'">
            <div style="margin-top:14px">
                <div class="m-muted">
                    Chia tiền cho nhiều hình thức — mở bảng chia để nhập từng dòng.
                </div>
                <button type="button" class="m-btn m-btn--outline" style="margin-top:10px"
                    x-on:click="openSplitPaymentModal()">
                    Mở bảng chia tiền
                </button>
            </div>
        </template>
    </div>

    <div style="height:10px"></div>

    <?php // Ghi chú — sửa được ngay tại bước chốt, không phải quay lại giỏ ?>
    <div class="m-card m-card__pad">
        <label class="m-label" style="margin-bottom:8px">Ghi chú hóa đơn</label>
        <textarea class="m-field__input" x-model="orderNote" x-on:input="handleCartNoteInput($event)"
            placeholder="Ghi chú hóa đơn..."></textarea>
    </div>

</div>

<div class="m-foot" style="display:flex;gap:8px;">
    <button type="button" class="m-btn m-btn--primary" style="flex:1;"
        :disabled="!mobileHasConfirmedCustomer() || !canStartCompactCheckout()"
        x-on:click="await mobileConfirmPayment()">
        <span x-show="!mobileHasConfirmedCustomer()">Vui lòng chọn khách</span>
        <span x-show="mobileHasConfirmedCustomer() && !isCompactCheckoutBusy()">Hoàn tất đơn</span>
        <span x-show="mobileHasConfirmedCustomer() && isCompactCheckoutBusy()" x-cloak
            x-text="isVerifyingCart ? 'Đang kiểm tra tồn…' : 'Đang tạo đơn…'"></span>
    </button>
    <!-- GHI (THU SAU) — bán nợ: tạo đơn + đẩy HTsoft, KHÔNG sinh phiếu thu. Thu sau ở Lịch sử. -->
    <button type="button" class="m-btn" style="flex:0 0 auto;"
        x-show="!hasPendingExchangeReturn()"
        :disabled="!mobileHasConfirmedCustomer() || !canStartCompactCheckout() || isCompactCheckoutBusy()"
        title="Ghi phiếu bán nợ — thu tiền của khách sau"
        x-on:click="await ghiThuSau()">
        Ghi (thu sau)
    </button>
</div>
