<?php defined('ABSPATH') || exit; ?>
<div class="pos-manual-gift-modal" x-show="showManualGiftModal" x-cloak
    x-on:keydown.escape.window="closeManualGiftModal()" role="dialog" aria-modal="true"
    aria-labelledby="pos-manual-gift-title">
    <button type="button" class="pos-manual-gift-modal__backdrop" aria-label="Đóng"
        x-on:click="closeManualGiftModal()"></button>
    <div class="pos-manual-gift-modal__dialog" x-on:click.stop>
        <header>
            <div>
                <strong id="pos-manual-gift-title">Thêm quà thủ công</strong>
                <span x-text="manualGiftStep === 1 ? 'Bước 1/2 · Chọn sản phẩm quà' : 'Bước 2/2 · Chọn hàng bán tương ứng'"></span>
            </div>
            <button type="button" class="pos-manual-gift-modal__close" x-on:click="closeManualGiftModal()">×</button>
        </header>

        <div class="pos-manual-gift-modal__steps" aria-hidden="true">
            <i class="is-active"></i><i :class="manualGiftStep === 2 ? 'is-active' : ''"></i>
        </div>

        <div class="pos-manual-gift-modal__body" x-show="manualGiftStep === 1">
            <label class="pos-manual-gift-modal__label" for="pos-manual-gift-search">Tìm sản phẩm làm quà</label>
            <div class="pos-manual-promo__search">
                <input id="pos-manual-gift-search" type="search" x-model="manualGiftSearch"
                    x-on:input.debounce.220ms="searchManualGiftProducts()"
                    placeholder="Nhập SKU, barcode hoặc tên sản phẩm...">
                <span x-show="manualGiftSearching" x-cloak>Đang tìm...</span>
            </div>
            <div class="pos-manual-promo__results" x-show="manualGiftSearch.trim().length >= 2" x-cloak>
                <template x-for="product in manualGiftResults" :key="'manual_gift_' + (product.tgs_product_id || product.id)">
                    <button type="button" class="pos-manual-promo__product"
                        :disabled="Number(product.stock_qty ?? product.stockQty ?? 0) <= 0"
                        x-on:click="selectManualGiftProduct(product)">
                        <span><b x-text="product.sku || ''"></b><small x-text="product.name || ''"></small></span>
                        <em x-text="Number(product.stock_qty ?? product.stockQty ?? 0) > 0 ? ('Tồn ' + formatNumber(product.stock_qty ?? product.stockQty)) : 'Hết tồn'"></em>
                    </button>
                </template>
                <div class="pos-manual-promo__empty" x-show="!manualGiftSearching && manualGiftResults.length === 0">Không tìm thấy sản phẩm phù hợp.</div>
            </div>
            <div class="pos-manual-gift-modal__hint" x-show="manualGiftSearch.trim().length < 2">Nhập ít nhất 2 ký tự để tìm quà.</div>
        </div>

        <div class="pos-manual-gift-modal__body" x-show="manualGiftStep === 2" x-cloak>
            <div class="pos-manual-gift-modal__selected">
                <span>Quà đã chọn</span>
                <strong x-text="selectedManualGiftProduct?.sku || ''"></strong>
                <em x-text="selectedManualGiftProduct?.name || ''"></em>
            </div>
            <div class="pos-manual-gift-modal__label">Chọn dòng hàng bán được tặng kèm</div>
            <div class="pos-manual-gift-modal__parents">
                <template x-for="item in getManualGiftParentCandidates()" :key="'gift_parent_' + item.cartKey">
                    <button type="button" :class="manualGiftParentCartKey === item.cartKey ? 'is-selected' : ''"
                        x-on:click="manualGiftParentCartKey = item.cartKey">
                        <i></i>
                        <span><b x-text="item.sku || ''"></b><small x-text="item.name || ''"></small></span>
                        <em x-text="formatNumber(getDisplayQtyByUnit(item)) + ' ' + getSelectedSaleUnit(item)"></em>
                    </button>
                </template>
            </div>
        </div>

        <footer>
            <button type="button" class="pos-manual-gift-modal__secondary" x-on:click="manualGiftStep === 2 ? backToManualGiftSearch() : closeManualGiftModal()"
                x-text="manualGiftStep === 2 ? 'Quay lại' : 'Đóng'"></button>
            <button type="button" class="pos-manual-gift-modal__primary" x-show="manualGiftStep === 2"
                :disabled="!manualGiftParentCartKey || manualGiftAdding" x-on:click="confirmManualGiftProduct()"
                x-text="manualGiftAdding ? 'Đang thêm...' : 'Thêm vào giỏ'"></button>
        </footer>
    </div>
</div>
