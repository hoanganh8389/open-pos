<?php
/**
 * MÀN 1a — BÁN HÀNG.
 *
 * Cửa vào của cả luồng. Chỉ có ba thứ: đang ghi vào phiếu nào, tìm hàng ở đâu,
 * và giỏ đang có gì.
 *
 * Ô tìm thật nằm ngay trên màn này và kết quả thay vùng giỏ trong lúc đang tìm.
 * Quét camera/máy quét cầm tay và nhập thủ công đều đi qua cùng một luồng tìm;
 * thêm xong thì từ khóa được dọn và giỏ hiện trở lại.
 *
 * @package tgs_pos
 */

defined('ABSPATH') || exit;
?>
<?php
tgs_mv2_head('Bán hàng', [
    'back'     => "mobileGo('tong_quan')",
    'center'   => false,
    'act'      => 'Menu chức năng',
    'act_icon' => 'menu',
    'act_do'   => "mobileGo('menu')",
]);
?>

<div class="m-body">

    <?php
    /*
     * NHIỀU GIỎ CÙNG LÚC — mỗi giỏ một khách.
     *
     * Máy bàn có sẵn việc này (tab hoá đơn). Trên điện thoại nó CẦN HƠN chứ
     * không phải ít hơn: khách A đang đi lấy thêm hàng, khách B muốn trả tiền
     * ngay — không có giỏ thứ hai thì phải bảo một trong hai người đợi.
     *
     * Dải này LUÔN hiện, kể cả khi mới có một giỏ. Bản trước chỉ hiện khi đã có
     * từ hai giỏ trở lên, mà nút mở giỏ mới lại nằm trong chính dải đó — thành
     * ra không có đường nào mở giỏ thứ hai.
     *
     * Chỉ đặt ở màn bán hàng và màn giỏ. Các màn khác (chọn hàng, chọn khách,
     * khuyến mãi, thu tiền) là đang GIỮA MỘT VIỆC — đổi giỏ ngang chừng ở đó là
     * cách nhanh nhất để thu tiền của nhầm khách.
     */
    ?>
    <div class="m-tabs">
        <template x-for="(tab, index) in orderTabs" :key="tab.id">
            <button type="button" class="m-tab" :class="activeTabId === tab.id ? 'is-on' : ''"
                x-on:click="mobileSwitchTab(tab.id)">
                <span x-text="mobileTabLabel(tab, index)"></span>
                <span class="pos-qr-tab-badge" x-show="qrTabBadge(tab)" x-cloak
                    :class="qrTabPending(tab) && qrTabPending(tab).status === 'paid' ? 'is-paid' : ''"
                    x-text="qrTabBadge(tab)"></span>
                <span x-show="orderTabs.length > 1" class="m-tab__x"
                    x-on:click.stop="requestCloseTab(tab.id)">&times;</span>
            </button>
        </template>
        <button type="button" class="m-tab m-tab--add" x-on:click="mobileAddTab()"
            title="Mở giỏ cho khách khác" aria-label="Mở giỏ cho khách khác">+</button>
    </div>
    <div class="pos-qr-tab-bar" x-show="qrTabPending() && !showQRModal" x-cloak
        :class="qrTabPending() && qrTabPending().status === 'paid' ? 'is-paid' : ''">
        <span x-text="qrTabPending() && qrTabPending().status === 'paid'
            ? '✓ Khách đã chuyển khoản — bấm Hoàn tất.'
            : (qrTabIsExpired(qrTabPending()) ? '⌛ QR đã hết hạn.' : '⏳ Đang chờ khách chuyển khoản.')"></span>
        <button type="button" x-on:click="qrTabPending() && qrTabPending().status === 'paid' ? qrTabComplete() : qrTabOpen()"
            x-text="qrTabPending() && qrTabPending().status === 'paid' ? 'Hoàn tất' : 'Mở QR'"></button>
    </div>

    <?php tgs_mv2_ticket(true); ?>

    <?php
    /*
     * Chi tiết phiếu — mở ra khi chạm vào dải trên.
     *
     * Ba ô này ĐỔI ĐƯỢC và có người đổi thật: hình thức thanh toán và nguồn bán
     * thay theo từng khách. Ngày và ca thì chỉ để đối chiếu nên để chỉ đọc.
     */
    ?>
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
        <div class="m-field">
            <label class="m-field__label">Lý do xuất</label>
            <!-- Nút + danh sách riêng, không phải <select> — xem chú thích ở
                 bản PC (pos-layout-tailwind.php) vì sao. -->
            <div class="pos-export-reason">
                <button type="button" class="m-field__input pos-export-reason__trigger"
                    x-on:click="toggleExportReasonMenu()"
                    x-on:keydown="handleExportReasonKeydown($event)"
                    x-text="getCurrentInvoiceMeta().exportReason || 'Chọn'"></button>
                <div class="pos-export-reason__list" x-show="showExportReasonMenu" x-cloak
                    x-on:click.away="showExportReasonMenu = false">
                    <template x-for="(option, index) in compactExportReasonOptions" :key="option.code">
                        <button type="button" class="pos-export-reason__item"
                            :class="{ 'is-highlighted': exportReasonHighlight === index }"
                            x-on:mouseenter="exportReasonHighlight = index"
                            x-on:click="selectExportReason(option.code)">
                            <span class="pos-export-reason__item-code" x-text="option.code"></span>
                            <span class="pos-export-reason__item-label" x-text="option.label"></span>
                        </button>
                    </template>
                </div>
            </div>
        </div>
        <div class="m-field">
            <label class="m-label" style="margin-bottom:8px">Ghi chú hóa đơn</label>
            <textarea class="m-field__input" x-model="orderNote"
                x-on:input="handleCartNoteInput($event)"
                placeholder="Ghi chú cho cả hóa đơn..."></textarea>
        </div>
    </div>

    <div style="height:12px"></div>

    <?php // Tìm và quét ngay trên màn bán hàng, không mở màn chọn riêng. ?>
    <div class="m-searchrow">
        <div class="m-search">
            <?php echo tgs_mv2_icon('search', 'm-search__icon'); ?>
            <input type="text" id="barcode-search-input" class="m-search__input"
                placeholder="Tìm theo tên, SKU hoặc mã vạch..." x-model="keyword"
                autocomplete="off" autocorrect="off" autocapitalize="off" spellcheck="false"
                name="tgs-pos-search-<?php echo esc_attr(wp_generate_password(6, false)); ?>"
                x-on:keydown="handleBarcodeKeydown($event)"
                x-on:input="handleSearchInput($event)">
            <button type="button" class="m-search__clear" x-show="keyword.length > 0" x-cloak
                x-on:click="keyword = ''; searchResults = []; clearCompactSearchSelection(); $nextTick(() => document.getElementById('barcode-search-input')?.focus())"
                title="Xóa từ khóa">&times;</button>
        </div>
        <button type="button" class="m-scan" x-on:click="openBarcodeCapture()"
            title="Quét mã vạch bằng camera">
            <?php echo tgs_mv2_icon('scan'); ?>
        </button>
    </div>

    <div style="height:12px"></div>

    <?php // Kết quả chiếm đúng vùng giỏ khi đang tìm. Chạm một dòng là thêm thẳng. ?>
    <div class="m-fresh" x-show="keyword.trim().length >= 2 && searchResults.length > 0" x-cloak
        :class="searchStockSyncing ? 'is-syncing' : ''">
        <template x-if="searchStockSyncing">
            <span style="display:flex;align-items:center;gap:7px">
                <span class="m-fresh__spin"></span>
                Đang lấy tồn &amp; giá mới nhất
            </span>
        </template>
        <template x-if="!searchStockSyncing">
            <span style="display:flex;align-items:center;gap:7px">
                <span class="m-fresh__tick">&#10003;</span>
                Tồn &amp; giá đã cập nhật
            </span>
        </template>
    </div>

    <div class="m-empty" x-show="keyword.trim().length >= 2 && isResolvingSearch" x-cloak>
        <div class="m-fresh__spin" style="color:var(--m-primary);width:22px;height:22px"></div>
        <div class="m-empty__desc" style="margin-top:10px">Đang tìm sản phẩm…</div>
    </div>

    <div class="m-list" x-show="keyword.trim().length >= 2 && !isResolvingSearch" x-cloak>
        <template x-for="(product, index) in searchResults" :key="product.id || index">
            <button type="button" class="m-prod"
                :class="Number(product.stock_qty || 0) <= 0 ? 'is-out' : ''"
                x-on:click.stop="await mobilePickInlineSearchProduct(product)">
                <div class="m-prod__body">
                    <div class="m-prod__name" x-text="product.name"></div>
                    <div class="m-prod__sub">
                        <span x-text="product.sku || product.barcodeMain || '—'"></span>
                        <span x-text="' · ' + mobileUnitLabel(product)"></span>
                    </div>
                </div>
                <div class="m-prod__side">
                    <div class="m-prod__stock" :class="Number(product.stock_qty || 0) <= 0 ? 'is-out' : ''"
                        x-html="'Tồn ' + formatSearchStock(product)"></div>
                    <div class="m-prod__price"
                        x-text="formatNumber(product.large_unit_price || product.price || 0) + ' đ'"></div>
                </div>
            </button>
        </template>

        <div class="m-empty" x-show="searchResults.length === 0" x-cloak>
            <div class="m-empty__art"><?php echo tgs_mv2_icon('search'); ?></div>
            <div class="m-empty__title">Không tìm thấy</div>
            <div class="m-empty__desc">Thử tìm bằng mã hàng, tên sản phẩm hoặc quét lại mã vạch.</div>
        </div>
    </div>

    <?php // Không tìm kiếm: vùng này trở lại hiển thị giỏ hàng. ?>
    <div class="m-empty" x-show="keyword.trim().length < 2 && !mobileHasCart()">
        <div class="m-empty__art"><?php echo tgs_mv2_icon('box'); ?></div>
        <div class="m-empty__title">Chưa có sản phẩm</div>
        <div class="m-empty__desc">Quét mã vạch hoặc tìm theo tên để thêm vào giỏ.</div>
    </div>

    <template x-if="keyword.trim().length < 2 && mobileHasCart()">
        <div class="m-list">
            <?php TGS_POS_Mobile_V2::screen('thanh-phan/dong-gio'); ?>
        </div>
    </template>

</div>

<div class="m-foot">
    <template x-if="!mobileHasCart()">
        <button type="button" class="m-btn m-btn--ghost" disabled>
            Chọn sản phẩm để tiếp tục
        </button>
    </template>

    <template x-if="mobileHasCart()">
        <button type="button" class="m-btn m-btn--primary" x-on:click="mobileGo('gio_hang')">
            <span x-text="'Xem giỏ hàng · ' + formatNumber(getTotalWithTax()) + ' đ'"></span>
        </button>
    </template>
</div>
