<?php
/** Modal chia thanh toán dành riêng cho mobile v2. */
defined('ABSPATH') || exit;
?>
<div class="m-sheet" x-show="showSplitPaymentModal" x-cloak x-transition.opacity>
    <button type="button" class="m-sheet__backdrop" aria-label="Đóng" x-on:click="closeSplitPaymentModal()"></button>

    <section class="m-sheet__panel m-split-sheet" role="dialog" aria-modal="true" aria-label="Đa hình thức thanh toán"
        x-on:click.stop>
        <header class="m-sheet__head">
            <div>
                <div class="m-sheet__title">Đa hình thức thanh toán</div>
                <div class="m-sheet__sub">
                    <span x-text="hasPendingExchangeReturn() ? 'Phần chênh cần thu thêm' : 'Tổng cần thanh toán'"></span>
                    <strong x-text="formatNumber(getSplitTargetTotal())"></strong>
                </div>
                <!-- Đơn đang đối trừ: dòng đối trừ (tiền mặt, bằng phiếu hoàn)
                     đã tự động chốt riêng ở server, chỉ chia phần chênh ở đây. -->
                <div class="m-sheet__sub" x-show="hasPendingExchangeReturn()" x-cloak style="color:var(--m-warn)">
                    Đã tự tính riêng <strong x-text="formatNumber(getPendingExchangeRefundTotal()) + 'đ'"></strong> tiền mặt đối trừ
                </div>
            </div>
            <button type="button" class="m-sheet__close" aria-label="Đóng" x-on:click="closeSplitPaymentModal()">
                <?php echo tgs_mv2_icon('close'); ?>
            </button>
        </header>

        <div class="m-sheet__body m-split-sheet__body">
            <div class="m-split-hint">Chọn các hình thức khách trả, sau đó nhập số tiền cho từng hình thức.</div>

            <div class="m-split-list">
                <template x-for="(row, idx) in splitPayments" :key="'mv2_split_' + row.method">
                    <div class="m-split-row" :class="row.active ? 'is-active' : ''">
                        <button type="button" class="m-split-row__method" x-on:click="toggleSplitRowActive(idx)">
                            <span class="m-split-row__check"><?php echo tgs_mv2_icon('check'); ?></span>
                            <span x-text="row.label"></span>
                        </button>
                        <input type="text" inputmode="numeric" class="m-split-row__amount" :disabled="!row.active"
                            :value="row.amount ? formatNumber(row.amount) : ''" placeholder="0"
                            x-on:input="updateCompactSplitAmount(idx, $event.target.value)">
                        <div class="m-split-row__note" x-show="row.active && isSplitVoucherMethod(row.method) && !getSplitRowError(idx)" x-cloak
                            x-text="getSplitVoucherCount(idx) + ' tờ'"></div>
                        <div class="m-split-row__error" x-show="row.active && getSplitRowError(idx)" x-cloak x-text="getSplitRowError(idx)"></div>
                    </div>
                </template>
            </div>

            <div class="m-split-total" :class="Math.abs(getSplitRemaining()) < 1 ? 'is-valid' : 'is-invalid'">
                <span>Đã nhập <strong x-text="formatNumber(getSplitTotal())"></strong></span>
                <strong x-text="Math.abs(getSplitRemaining()) < 1 ? 'Đã khớp tổng tiền' : (getSplitRemaining() > 0 ? 'Còn thiếu ' + formatNumber(getSplitRemaining()) : 'Thừa ' + formatNumber(Math.abs(getSplitRemaining())))"></strong>
            </div>
        </div>

        <footer class="m-sheet__foot m-btn-row">
            <button type="button" class="m-btn m-btn--outline" x-on:click="closeSplitPaymentModal()">Hủy</button>
            <button type="button" class="m-btn m-btn--primary" x-on:click="confirmCompactSplitPayment()">Xác nhận &amp; thanh toán</button>
        </footer>
    </section>
</div>
