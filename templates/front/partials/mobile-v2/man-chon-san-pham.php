<?php
/**
 * MÀN 1b — CHỌN SẢN PHẨM.
 *
 * Đây là nơi DUY NHẤT của luồng có ô nhập mang id="barcode-search-input", và
 * cũng là nơi duy nhất nghe máy quét qua handleBarcodeKeydown(). Router dựng
 * màn bằng x-if nên khi rời màn này ô đó biến mất khỏi DOM — không có chuyện
 * hai ô cùng id cùng sống.
 *
 * Ba nút đáy màn gọi đúng những hàm của màn PC:
 *   Chọn          → thêm vào giỏ, ở lại đây chọn tiếp
 *   Chọn & thoát  → thêm rồi về giỏ
 *   Thoát         → bỏ, dọn sạch ô tìm
 *
 * Đi qua addSelectedCompactSearchProducts() nên vẫn qua đủ chọn lô, chọn HSD,
 * kẹp tồn theo đơn vị bán — y như bấm ở máy bàn.
 *
 * @package tgs_pos
 */

defined('ABSPATH') || exit;
?>
<?php tgs_mv2_head('Chọn sản phẩm', ['back' => 'mobileClosePicker()']); ?>

<div class="m-body">

    <?php tgs_mv2_ticket(false); ?>

    <div style="height:12px"></div>

    <div class="m-searchrow">
        <div class="m-search">
            <?php echo tgs_mv2_icon('search', 'm-search__icon'); ?>
            <input type="text" id="barcode-search-input" class="m-search__input"
                placeholder="Tên, SKU hoặc mã vạch..." x-model="keyword"
                autocomplete="off" autocorrect="off" autocapitalize="off" spellcheck="false"
                name="tgs-pos-search-<?php echo esc_attr(wp_generate_password(6, false)); ?>"
                x-on:keydown="handleBarcodeKeydown($event)"
                x-on:input="handleSearchInput($event)"
                x-on:focus="$event.target.select()">
            <button type="button" class="m-search__clear" x-show="keyword.length > 0" x-cloak
                x-on:click="keyword = ''; searchResults = []; clearCompactSearchSelection();"
                title="Xóa từ khóa">&times;</button>
        </div>
        <button type="button" class="m-scan" x-on:click="openBarcodeCapture()"
            title="Quét mã vạch bằng camera">
            <?php echo tgs_mv2_icon('scan'); ?>
        </button>
    </div>

    <?php
    /*
     * DẢI TỒN & GIÁ.
     *
     * Danh sách lên NGAY từ bộ nhớ nạp sẵn đầu ca, còn tồn và giá thật thì hỏi
     * server sau vài trăm ms. Phải nói rõ đang ở trạng thái nào, nếu không
     * nhân viên báo giá cho khách bằng một con số còn đang là tham khảo.
     */
    ?>
    <div class="m-fresh" x-show="searchResults.length > 0" x-cloak
        :class="searchStockSyncing ? 'is-syncing' : ''">
        <template x-if="searchStockSyncing">
            <span style="display:flex;align-items:center;gap:7px">
                <span class="m-fresh__spin"></span>
                Đang lấy tồn &amp; giá mới nhất — số đang hiện là tham khảo
            </span>
        </template>
        <template x-if="!searchStockSyncing">
            <span style="display:flex;align-items:center;gap:7px">
                <span class="m-fresh__tick">&#10003;</span>
                Tồn &amp; giá đã cập nhật
            </span>
        </template>
    </div>

    <?php // Đang tìm — nói rõ đang chờ cái gì, đừng để một khoảng trắng. ?>
    <div class="m-empty" x-show="isResolvingSearch" x-cloak>
        <div class="m-fresh__spin" style="color:var(--m-primary);width:22px;height:22px"></div>
        <div class="m-empty__desc" style="margin-top:10px"
            x-text="(window.posProductSimpleSearch && !window.posProductSimpleSearch.isProductsLoaded)
                ? 'Đang tải sản phẩm lần đầu, vui lòng đợi…'
                : 'Đang tìm sản phẩm…'"></div>
    </div>

    <div class="m-list" x-show="!isResolvingSearch">
        <template x-for="(product, index) in searchResults" :key="product.id || index">
            <div class="m-prod"
                :class="[
                    isCompactSearchRowSelected(index, product) ? 'is-picked' : '',
                    Number(product.stock_qty || 0) <= 0 ? 'is-out' : ''
                ]"
                role="button" tabindex="0"
                x-on:click.stop="mobileToggleRow(index, product, $event)">

                <span class="m-prod__check"><?php echo tgs_mv2_icon('check'); ?></span>

                <div class="m-prod__body">
                    <div class="m-prod__name" x-text="product.name"></div>
                    <div class="m-prod__sub">
                        <span x-text="product.sku || product.barcodeMain || '—'"></span>
                        <span x-text="' · ' + mobileUnitLabel(product)"></span>
                    </div>
                </div>

                <div class="m-prod__side">
                    <?php
                    /*
                     * Tồn quy về đúng ĐVT đang bày — xem chú thích dài ở
                     * man-ban-hang-pc.php. Dòng ngay dưới in đơn giá theo ĐVT
                     * lớn, nên con tồn cũng phải theo ĐVT lớn.
                     */
                    ?>
                    <div class="m-prod__stock" :class="Number(product.stock_qty || 0) <= 0 ? 'is-out' : ''"
                        x-html="'Tồn ' + formatSearchStock(product)"></div>
                    <div class="m-prod__price"
                        x-text="formatNumber(product.large_unit_price || product.price || 0) + ' đ'"></div>
                </div>
            </div>
        </template>

        <div class="m-empty" x-show="!isResolvingSearch && searchResults.length === 0 && keyword.length > 0" x-cloak>
            <div class="m-empty__art"><?php echo tgs_mv2_icon('search'); ?></div>
            <div class="m-empty__title">Không tìm thấy</div>
            <div class="m-empty__desc">Thử tìm bằng mã hàng hoặc quét mã vạch trên hộp.</div>
        </div>

        <div class="m-empty" x-show="!isResolvingSearch && keyword.length === 0" x-cloak>
            <div class="m-empty__art"><?php echo tgs_mv2_icon('scan'); ?></div>
            <div class="m-empty__title">Quét hoặc gõ để tìm</div>
            <div class="m-empty__desc">Gõ tên, mã hàng, hoặc bấm nút quét để dùng camera.</div>
        </div>
    </div>

</div>

<?php
/*
 * ĐÁY MÀN: BA NÚT MỘT HÀNG, ĐÚNG BẢN VẼ.
 *
 *   Chọn         → thêm vào giỏ, ở lại đây chọn tiếp   (xanh, nút chính)
 *   Chọn & thoát → thêm rồi về giỏ                      (viền xanh lá)
 *   Thoát        → bỏ, dọn ô tìm                        (viền đỏ)
 *
 * Ba màu, ba việc khác hẳn nhau — cùng cách chia màu với màn máy bàn, nên nhân
 * viên đứng máy nào cũng đọc ra như nhau. Cỡ chữ và bề rộng từng nút chỉnh
 * trong css.php (.m-btn-row).
 */
?>
<div class="m-foot">
    <div class="m-btn-row">
        <button type="button" class="m-btn m-btn--primary"
            :disabled="mobilePickedCount() === 0"
            x-on:click="await mobilePickConfirm(false)">
            <?php echo tgs_mv2_icon('check', ''); ?>
            <span x-text="mobilePickedCount() > 0 ? 'Chọn (' + mobilePickedCount() + ')' : 'Chọn'"></span>
        </button>
        <button type="button" class="m-btn m-btn--success"
            :disabled="mobilePickedCount() === 0"
            x-on:click="await mobilePickConfirm(true)">
            <?php echo tgs_mv2_icon('check', ''); ?>
            <span>Chọn &amp; thoát</span>
        </button>
        <button type="button" class="m-btn m-btn--danger" x-on:click="mobileClosePicker()">
            <?php echo tgs_mv2_icon('close', ''); ?>
            <span>Thoát</span>
        </button>
    </div>
</div>
