<?php
/**
 * MÀN BÁN HÀNG — BẢN HAI CỘT CHO MÁY BÀN.
 *
 * Chỉ dùng khi shop bật "Chế độ bán hàng có hình ảnh" và đang ngồi máy bàn.
 * Trên khổ chạm vẫn là bộ màn đi từng bước như cũ.
 *
 * ── VÌ SAO MÁY BÀN PHẢI BÀY KHÁC ──────────────────────────────────────────
 *
 * Bộ màn đi từng bước sinh ra cho màn 390px, nơi mỗi lúc chỉ nhìn được một
 * việc. Máy bàn có 1400px nằm không: bắt người bán bấm sang màn khác để chọn
 * hàng rồi bấm về xem giỏ là phí đúng cái lợi thế duy nhất của khổ rộng.
 *
 * Nên ở đây bày hai cột — giỏ bên trái, lưới hàng có ảnh bên phải — như mấy
 * phần mềm bán hàng có ảnh vẫn làm. Bấm một ô hàng là thêm thẳng vào giỏ, thấy
 * ngay ở cột bên cạnh.
 *
 * ── KHÔNG CÓ LUỒNG BÁN THỨ HAI ────────────────────────────────────────────
 *
 * Mọi khối ở đây đều là partial dùng chung với bộ màn chạm:
 *   dòng hàng   → thanh-phan/dong-gio.php
 *   dải tiền    → thanh-phan/dai-tien.php
 *   thẻ phiếu   → tgs_mv2_ticket()
 *
 * Và ô tìm mang đúng id="barcode-search-input" như màn chọn hàng — router dựng
 * màn bằng x-if nên cả trang vẫn chỉ có MỘT ô mang id đó.
 *
 * @package tgs_pos
 */

defined('ABSPATH') || exit;
?>
<?php
/*
 * ─── ĐẦU MÀN DÙNG ĐÚNG THANH MENU CỦA MÁY BÀN ─────────────────────────────
 *
 * Không dùng nút ba gạch như bản điện thoại. Thanh menu của máy bàn đã được
 * xếp nhóm và đặt tên theo việc mà người bán quầy thật sự cần (Tổng quan, Bán
 * hàng, Kho & Phiếu, Báo cáo, Thiết lập…); chôn tất cả vào sau một nút ba gạch
 * là bắt người quen máy bàn học lại từ đầu, đổi lấy chỗ trống mà máy bàn không
 * thiếu.
 *
 * Dùng lại CHÍNH file partial mà màn máy bàn dùng — không chép sang bản thứ
 * hai, để thêm mục mới là cả hai nơi cùng có.
 *
 * $tgs_touch_theme = false → thẻ nhân viên in luôn trong menu, đúng như máy bàn.
 */
ob_start();
include TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-compact-account.php';
$tgs_account_html = ob_get_clean();
$tgs_touch_theme  = false;
?>
<header class="m-head m-head--wide m-head--menu">
    <div class="m-head__brand">
        <div class="m-head__title" style="text-align:left"><?php echo esc_html(get_bloginfo('name')); ?></div>
        <div class="m-head__sub"
            x-text="'Ca ' + getCurrentInvoiceMeta().workShift + ' · ' + cashierName"></div>
    </div>

    <?php include TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-compact-menu.php'; ?>
</header>

<div class="m-pc">

    <?php // ═══ CỘT TRÁI: GIỎ HÀNG ═══════════════════════════════════════ ?>
    <section class="m-pc__cart">

        <div class="m-pc__scroll">
            <?php // Nhiều khách cùng lúc — cùng cơ chế với bộ màn chạm ?>
            <div class="m-tabs">
                <template x-for="(tab, index) in orderTabs" :key="tab.id">
                    <button type="button" class="m-tab" :class="activeTabId === tab.id ? 'is-on' : ''"
                        x-on:click="mobileSwitchTab(tab.id)">
                        <span x-text="mobileTabLabel(tab, index)"></span>
                        <span x-show="orderTabs.length > 1" class="m-tab__x"
                            x-on:click.stop="requestCloseTab(tab.id)">&times;</span>
                    </button>
                </template>
                <button type="button" class="m-tab m-tab--add" x-on:click="mobileAddTab()"
                    title="Mở giỏ cho khách khác">+</button>
            </div>

            <?php tgs_mv2_ticket(true); ?>

            <div class="m-ticket-more" x-show="mobileTicketOpen" x-cloak>
                <div class="m-field">
                    <label class="m-field__label">Hình thức thanh toán</label>
                    <select class="m-field__input" x-model="paymentMethod"
                        x-on:change="handleCompactPaymentMethodChange()">
                        <template x-for="option in getCompactPaymentOptions()" :key="option.value">
                            <option :value="option.value" x-text="option.label"></option>
                        </template>
                    </select>
                </div>
                <div class="m-field">
                    <label class="m-field__label">Nguồn bán</label>
                    <select class="m-field__input" :value="getCurrentInvoiceMeta().saleSource"
                        x-on:change="updateCurrentInvoiceMeta('saleSource', $event.target.value)">
                        <template x-for="option in compactSaleSourceOptions" :key="option">
                            <option :value="option" x-text="option"></option>
                        </template>
                    </select>
                </div>
            </div>

            <div style="height:10px"></div>

            <template x-if="!mobileHasCart()">
                <div class="m-empty">
                    <div class="m-empty__art"><?php echo tgs_mv2_icon('cart'); ?></div>
                    <div class="m-empty__title">Giỏ đang trống</div>
                    <div class="m-empty__desc">Bấm vào một mặt hàng bên phải để thêm vào giỏ.</div>
                </div>
            </template>

            <div class="m-list" x-show="mobileHasCart()">
                <?php TGS_POS_Mobile_V2::screen('thanh-phan/dong-gio'); ?>
            </div>

            <div style="height:10px"></div>

            <div class="m-rows">
                <button type="button" class="m-row" x-on:click="mobileGo('chon_khach')">
                    <span class="m-row__label">Khách hàng</span>
                    <span class="m-row__value" :class="mobileCustomerLabel() ? '' : 'is-empty'"
                        x-text="mobileCustomerLabel() || 'Chọn'"></span>
                    <span class="m-row__chev"><?php echo tgs_mv2_icon('chevron'); ?></span>
                </button>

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

            <div style="height:6px"></div>

            <div class="m-rows" x-show="mobileHasCart()">
                <button type="button" class="m-row m-row--danger" x-on:click="clearCart()">
                    <span class="m-row__label">Xóa toàn bộ giỏ</span>
                </button>
            </div>

            <div style="height:8px"></div>
        </div>

        <?php // Dải tiền ghim đáy CỘT TRÁI, không phải đáy màn ?>
        <div class="m-pc__pay">
            <?php TGS_POS_Mobile_V2::screen('thanh-phan/dai-tien'); ?>
        </div>
    </section>

    <?php // ═══ CỘT PHẢI: LƯỚI HÀNG ══════════════════════════════════════ ?>
    <section class="m-pc__pick">

        <div class="m-pc__pick-head">
            <div class="m-searchrow">
                <div class="m-search">
                    <?php echo tgs_mv2_icon('search', 'm-search__icon'); ?>
                    <input type="text" id="barcode-search-input" class="m-search__input"
                        placeholder="Tên, SKU hoặc mã vạch..." x-model="keyword"
                        autocomplete="off" autocorrect="off" autocapitalize="off" spellcheck="false"
                        name="tgs-pos-search-<?php echo esc_attr(wp_generate_password(6, false)); ?>"
                        <?php
                        /*
                         * Bàn phím: bốn mũi tên chạy trong lưới, Enter thêm ô
                         * đang trỏ. Phím khác trả về handleBarcodeKeydown() để
                         * máy quét và Enter-thêm-nhanh vẫn nguyên như cũ.
                         */
                        ?>
                        x-on:keydown="mobilePcKeydown($event)"
                        x-on:input="mobilePcSearchInput($event)"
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

            <?php // Cùng dải trạng thái tồn/giá của màn chọn hàng ?>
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
        </div>

        <div class="m-pc__scroll">
            <?php
            /*
             * Bấm MỘT lần là thêm vào giỏ.
             *
             * Khác màn chọn hàng của khổ chạm (tích nhiều rồi bấm "Chọn"): ở đây
             * lưới nằm ngay cạnh giỏ, thêm nhầm thì thấy ngay và xoá ngay — nên
             * bắt tích trước rồi mới thêm chỉ tổ thừa một nhịp.
             */
            ?>
            <div class="m-grid">
                <template x-for="(product, index) in mobilePcProducts()" :key="product.id || index">
                    <button type="button" class="m-cell"
                        :class="[
                            Number(product.stock_qty || 0) <= 0 ? 'is-out' : '',
                            mobilePcCursor === index ? 'is-cursor' : ''
                        ]"
                        x-on:click="mobilePcCursor = index; mobilePcCursorMoved = true; await mobilePcPick(product)">
                        <img class="m-cell__img" alt="" loading="lazy"
                            :src="product.image || '<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/images/default.png'); ?>'"
                            onerror="this.onerror=null;this.src='<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/images/default.png'); ?>'">
                        <span class="m-cell__name" x-text="product.name"></span>
                        <span class="m-cell__sub">
                            <span x-text="product.sku || product.barcodeMain || '—'"></span>
                            <span x-text="' · ' + mobileUnitLabel(product)"></span>
                        </span>
                        <span class="m-cell__foot">
                            <span class="m-cell__price"
                                x-text="formatNumber(product.large_unit_price || product.price || 0)"></span>
                            <span class="m-prod__stock" :class="Number(product.stock_qty || 0) <= 0 ? 'is-out' : ''"
                                x-text="'Tồn ' + formatNumber(product.stock_qty || 0)"></span>
                        </span>
                    </button>
                </template>
            </div>

            <div class="m-empty" x-show="mobilePcProducts().length === 0 && !isResolvingSearch" x-cloak>
                <div class="m-empty__art"><?php echo tgs_mv2_icon('search'); ?></div>
                <div class="m-empty__title">Không có mặt hàng nào</div>
                <div class="m-empty__desc">Gõ tên, mã hàng, hoặc quét mã vạch trên hộp.</div>
            </div>
        </div>
    </section>

</div>
