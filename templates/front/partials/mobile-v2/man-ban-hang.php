<?php
/**
 * MÀN 1a — BÁN HÀNG.
 *
 * Cửa vào của cả luồng. Chỉ có ba thứ: đang ghi vào phiếu nào, tìm hàng ở đâu,
 * và giỏ đang có gì.
 *
 * Ô "Tìm theo tên, SKU" ở đây là một CÁI NÚT, không phải ô nhập. Chạm vào là
 * sang màn chọn hàng — nơi có ô nhập thật, mang id="barcode-search-input".
 * Cả trang chỉ được có đúng một ô mang id đó tại một thời điểm; để hai ô cùng
 * sống thì máy quét bắn vào ô đang ẩn.
 *
 * Máy quét cầm tay vẫn dùng được ngay ở màn này mà không cần ô nhập: bộ bắt
 * phím toàn trang trong pos-barcode.js gom ký tự khi KHÔNG có ô nào đang focus,
 * rồi tự thêm hàng vào giỏ.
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
                <span x-show="orderTabs.length > 1" class="m-tab__x"
                    x-on:click.stop="requestCloseTab(tab.id)">&times;</span>
            </button>
        </template>
        <button type="button" class="m-tab m-tab--add" x-on:click="mobileAddTab()"
            title="Mở giỏ cho khách khác" aria-label="Mở giỏ cho khách khác">+</button>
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
            <label class="m-field__label">Ghi chú hóa đơn</label>
            <textarea class="m-field__input" x-model="orderNote"
                x-on:input="handleCartNoteInput($event)"
                placeholder="Ghi chú cho cả hóa đơn..."></textarea>
        </div>
    </div>

    <div style="height:12px"></div>

    <?php // Ô tìm: chạm là sang màn chọn hàng. Nút quét mở thẳng camera. ?>
    <div class="m-searchrow">
        <button type="button" class="m-search" x-on:click="mobileOpenPicker()">
            <?php echo tgs_mv2_icon('search', 'm-search__icon'); ?>
            <span class="m-search__input" style="color:var(--m-text-faint);text-align:left">
                Tìm theo tên, SKU...
            </span>
        </button>
        <button type="button" class="m-scan" x-on:click="openBarcodeCapture()"
            title="Quét mã vạch bằng camera">
            <?php echo tgs_mv2_icon('scan'); ?>
        </button>
    </div>

    <div style="height:12px"></div>

    <?php // ─── Giỏ trống ─────────────────────────────────────────────── ?>
    <template x-if="!mobileHasCart()">
        <div class="m-empty">
            <div class="m-empty__art"><?php echo tgs_mv2_icon('box'); ?></div>
            <div class="m-empty__title">Chưa có sản phẩm</div>
            <div class="m-empty__desc">Quét mã vạch hoặc tìm theo tên để thêm vào giỏ.</div>
            <button type="button" class="m-btn m-btn--primary" x-on:click="mobileOpenPicker()">
                + Thêm sản phẩm
            </button>
        </div>
    </template>

    <?php
    /*
     * Giỏ đã có hàng — thường là giỏ khôi phục lại sau khi tải lại trang.
     * Bày ngay tại đây thay vì bắt bấm thêm một nút mới thấy: giỏ còn hàng mà
     * màn hiện trạng thái "chưa có sản phẩm" là kiểu nhầm dẫn tới bán thiếu.
     */
    ?>
    <template x-if="mobileHasCart()">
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
