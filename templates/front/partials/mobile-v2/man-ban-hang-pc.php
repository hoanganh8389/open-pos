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
<?php
/*
 * Ẩn cả thanh menu khi đang "xem toàn giỏ".
 *
 * Chế độ đó để ĐỌC LẠI ĐƠN, không phải để đi đâu — mà thanh menu là hàng cao
 * nhất màn, giấu nó đi là được thêm nguyên một dòng hàng nữa.
 *
 * Dùng x-show chứ không CSS: thanh menu là anh em của .m-pc, class trạng thái
 * nằm trên .m-pc nên CSS không với ngược lên được.
 */
?>
<header class="m-head m-head--wide m-head--menu" x-show="!mobileCartWide">
    <div class="m-head__brand">
        <div class="m-head__title" style="text-align:left"><?php echo esc_html(get_bloginfo('name')); ?></div>
        <div class="m-head__sub"
            x-text="'Ca ' + getCurrentInvoiceMeta().workShift + ' · ' + cashierName"></div>
    </div>

    <?php include TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-compact-menu.php'; ?>
</header>

<div class="m-pc" :class="mobileCartWide ? 'is-cart-wide' : ''">

    <?php // ═══ CỘT TRÁI: GIỎ HÀNG ═══════════════════════════════════════ ?>
    <section class="m-pc__cart">

        <?php
        /*
         * ─── ĐẦU CỘT GIỎ: GHIM, KHÔNG CUỘN THEO DANH SÁCH HÀNG ───────────
         *
         * Hàng tab hoá đơn từng nằm trong vùng cuộn. Giỏ vài chục món là nó
         * trôi khỏi màn, muốn nhảy sang giỏ khách khác phải cuộn ngược lên đầu
         * rồi cuộn xuống lại — mà chuyển qua lại giữa hai giỏ là việc làm liên
         * tục lúc hai khách cùng đứng ở quầy.
         *
         * Giờ chỉ DANH SÁCH HÀNG cuộn. Cột giỏ thành ba tầng cố định:
         *      đầu   — tab hoá đơn, mã phiếu
         *      giữa  — danh sách hàng (phần duy nhất cuộn)
         *      đáy   — khách hàng, ghi chú, tiền, nút Thanh toán
         */
        ?>
        <div class="m-pc__head">
            <?php
            /*
             * ─── MỘT HÀNG: TAB HOÁ ĐƠN + MÃ PHIẾU ────────────────────────
             *
             * Trước đây thẻ phiếu là một khối hai dòng nằm dưới hàng tab, ăn
             * gần 60px ngay đầu cột giỏ — chỗ đắt nhất của màn, đẩy dòng hàng
             * đầu tiên tụt xuống.
             *
             * Mà số phiếu, ngày giờ, tên nhân viên là thứ để ĐỌC KHI CẦN, không
             * phải thứ nhìn liên tục; nó cũng thuộc về đúng cái tab đang mở.
             * Nên gộp vào cuối hàng tab thành một con chip: mã phiếu vẫn thấy
             * (các chị hay đọc mã cho khách), phần còn lại nằm trong khối bung.
             *
             * Hàng tab tự cuộn ngang khi mở nhiều giỏ, chip giữ nguyên bề rộng
             * ở mép phải — mở bao nhiêu giỏ cũng không xô chip xuống dòng.
             */
            ?>
            <div class="m-pc__ticketbar">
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
                </div>

                <?php
                /*
                 * Nút "+" NẰM NGOÀI vùng cuộn của hàng tab.
                 *
                 * Để trong thì mở tới giỏ thứ ba là nó trôi khỏi mép phải, phải
                 * cuộn ngang mới bấm được — mà mở giỏ mới là việc làm luôn tay
                 * lúc đông khách. Cái duy nhất được phép trôi là bản thân các
                 * tab.
                 */
                ?>
                <button type="button" class="m-tab m-tab--add" x-on:click="mobileAddTab()"
                    title="Mở giỏ cho khách khác">+</button>

                <?php
                /*
                 * XEM TOÀN GIỎ — trải cột giỏ ra hết bề ngang.
                 *
                 * Chỉ hiện khi trong giỏ ĐÃ CÓ hàng: giỏ trống mà bày nút này
                 * thì bấm vào chỉ được một khoảng trắng to.
                 *
                 * NHƯNG luôn hiện khi ĐANG trải rộng, dù giỏ đã rỗng.
                 *
                 * Điều kiện cũ chỉ nhìn cái giỏ, không nhìn trạng thái màn — và
                 * hai thứ đó rời nhau đúng lúc nguy hiểm nhất: đang trải rộng
                 * mà giỏ về rỗng (ra đơn xong, hoặc bấm "Xóa toàn bộ giỏ"). Lúc
                 * đó chế độ này đang ẩn thanh menu, nút thoát duy nhất lại vừa
                 * biến mất — người bán ngồi trước một màn trắng không lối ra,
                 * phải F5 mới thoát được.
                 *
                 * Một lối vào KHÔNG BAO GIỜ được ẩn cái lối ra của chính nó.
                 */
                ?>
                <button type="button" class="m-tab m-tab--wide"
                    :class="mobileCartWideHint() ? 'is-hint' : ''"
                    x-show="mobileHasCart() || mobileCartWide" x-cloak
                    x-on:click="mobileToggleCartWide()">
                    <?php echo tgs_mv2_icon('grid'); ?>
                    <span x-text="mobileCartWide ? 'Thu gọn' : 'Kiểm tra giỏ'"></span>
                </button>

            </div>

            <?php
            /*
             * ─── MÃ PHIẾU: MỘT DÒNG MẢNH RIÊNG ───────────────────────────
             *
             * Đã thử nhét vào cuối hàng tab cho gọn, nhưng KHÔNG VỪA: cột giỏ
             * rộng 420–460px, chip mã phiếu ăn ~135px, còn lại chia cho ba tab
             * thì mỗi tab chưa nổi 70px — tab đang mở bị cắt cụt, nút "+" trôi
             * khỏi mép. Bề ngang ở đây quá hẹp để hai thứ cùng tranh một hàng.
             *
             * Nên tách xuống dòng riêng, nhưng bày MỘT DÒNG chứ không phải khối
             * hai dòng như bản đầu: gộp mã phiếu · ca · giờ · nhân viên vào một
             * chuỗi mờ. Vẫn tiết kiệm được quá nửa chiều cao cũ, mà hàng tab
             * được trả lại trọn bề ngang.
             */
            ?>
            <button type="button" class="m-pc__ticketline"
                x-on:click="mobileTicketOpen = !mobileTicketOpen">
                <span class="m-pc__ticketline-code" x-text="getCurrentInvoiceCodeDisplay()"></span>
                <span class="m-pc__ticketline-meta"
                    x-text="'· Ca ' + (getCurrentInvoiceMeta().workShift || '—')
                        + ' · ' + getCompactInvoiceDateLabel()
                        + (cashierName ? ' · ' + cashierName : '')"></span>
                <span class="m-pc__chev"
                    :style="mobileTicketOpen ? 'transform:rotate(180deg)' : ''">
                    <?php echo tgs_mv2_icon('chevdown'); ?>
                </span>
            </button>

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
            </div>
        </div>

        <div class="m-pc__scroll">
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

            <div class="m-rows" x-show="mobileHasCart()">
                <button type="button" class="m-row m-row--danger" x-on:click="clearCart()">
                    <span class="m-row__label">Xóa toàn bộ giỏ</span>
                </button>
            </div>

            <div style="height:8px"></div>
        </div>

        <?php // Dải tiền ghim đáy CỘT TRÁI, không phải đáy màn ?>
        <div class="m-pc__pay">

            <?php
            /*
             * ─── KHÁCH HÀNG: GHIM CÙNG CHỖ VỚI GHI CHÚ ───────────────────
             *
             * Cùng một lý do: nằm trong vùng cuộn thì giỏ dài là trôi mất.
             *
             * Ghim ở ĐÁY chứ không đưa lên đầu cột, dù tên khách nghe như phần
             * đầu hoá đơn. Vì việc gắn khách thường xảy ra ở phút chót — quét
             * xong hết hàng, tính tiền rồi mới hỏi "chị có tích điểm không?".
             * Để cạnh nút Thanh toán là để đúng lúc tay đang ở đó.
             *
             * Dựng thẳng ở đây thay vì mượn .m-row: .m-row cao hơn 44px, hai
             * hàng ghim cộng lại là ăn mất một dòng hàng của vùng cuộn. Dáng
             * mảnh này khớp luôn với ô ghi chú ngay dưới.
             */
            ?>
            <?php
            /*
             * Nút sửa phải là THẺ ANH EM, không nằm trong nút khách hàng.
             *
             * Nút lồng trong nút là HTML không hợp lệ — trình duyệt tự gỡ thẻ
             * bên trong ra ngoài lúc dựng cây, và cái x-on:click gắn trên nó đi
             * theo sang chỗ khác. Bọc cả hai vào một hàng flex thay vì lồng.
             */
            ?>
            <div class="m-pc__custrow">
                <button type="button" class="m-pc__cust" x-on:click="mobileGo('chon_khach')">
                    <span class="m-pc__cust-icon"><?php echo tgs_mv2_icon('user'); ?></span>

                    <?php
                    /*
                     * Nhãn "Khách hàng" chỉ hiện khi CHƯA chọn ai.
                     *
                     * Chọn rồi thì nhãn đó không nói thêm gì — mà tên với SĐT
                     * đang phải chen nhau trong một cột 420px. Nhường chỗ cho
                     * hai thứ thật sự cần đọc.
                     */
                    ?>
                    <span class="m-pc__cust-label" x-show="!mobileCustomerLabel()">Khách hàng</span>

                    <span class="m-pc__cust-value" :class="mobileCustomerLabel() ? '' : 'is-empty'">
                        <span class="m-pc__cust-name" x-text="mobileCustomerLabel() || 'Chọn'"></span>
                        <?php
                        /*
                         * SĐT là thứ nhân viên đọc lại để xác nhận đúng người
                         * ("chị Thuỷ số cuối 250 đúng không ạ") — mà tên khách
                         * trùng nhau hàng loạt. In ra ngay tại hàng, khỏi phải
                         * mở màn chọn khách để soi.
                         */
                        ?>
                        <span class="m-pc__cust-phone" x-show="mobileCustomerPhone()" x-cloak
                            x-text="mobileCustomerPhone()"></span>
                    </span>

                    <span class="m-pc__chev"><?php echo tgs_mv2_icon('chevron'); ?></span>
                </button>

                <button type="button" class="m-pc__custedit"
                    x-show="hasIdentifiedCustomer()" x-cloak
                    x-on:click="mobileOpenCustomerEdit()"
                    title="Sửa tên, địa chỉ, MST, email của khách này">
                    <?php echo tgs_mv2_icon('note'); ?>
                </button>
            </div>

            <?php
            /*
             * ─── BA LỐI TRA NHANH ────────────────────────────────────────
             *
             * Cùng ba nút của bản máy bàn cũ, cùng ba hàm — openTodayOrdersScreen
             * / openCustomerCareScreen / openRevenueScreen — nên vẫn mở đúng ba
             * trang đã có (Đơn hàng, Sổ chăm sóc khách hàng, Tổng quan) trong hộp
             * thoại toàn màn. Không dựng màn thứ hai cho cùng một việc.
             *
             * ── VÌ SAO ĐẶT Ở ĐÂY ─────────────────────────────────────────
             *
             * Ngay dưới hàng "Khách hàng": hai trong ba nút là việc của khách, và
             * đó đúng chỗ bản máy bàn cũ đặt chúng (ngay dưới ô tìm khách) — người
             * quen máy cũ không phải học lại.
             *
             * KHÔNG nhét vào thanh menu trên đầu, dù nghe gọn hơn: menu đã có sẵn
             * cả ba trang đó rồi, mà đường menu là hai ba nhịp bấm — đúng cái mà
             * ba nút này sinh ra để rút ngắn. Thêm vào menu là thêm một bản sao
             * của thứ đã có, không phải thêm một lối tắt.
             *
             * KHÔNG đặt ở lưới hàng bên phải: chỗ đó đang trả lời câu hỏi về
             * HÀNG (bán chạy, tồn lâu). Trộn ba nút về khách và doanh thu vào là
             * hai mạch đọc khác nhau chen nhau.
             *
             * Chỉ một hàng 30px — đổi lấy việc bớt hai nhịp bấm cho ba câu hỏi
             * nhân viên hỏi vài lần mỗi ca.
             */
            ?>
            <div class="m-pc__quick">
                <button type="button" class="m-pc__quick-btn"
                    x-on:click="openTodayOrdersScreen()"
                    title="Xem lại các đơn đã bán trong ngày">Khách mua hôm nay</button>
                <?php
                /*
                 * LUÔN bấm được, không phụ thuộc đã chọn khách hay chưa — giữ
                 * đúng hành vi bản cũ. Có SĐT thì sổ chăm sóc lọc sẵn theo khách
                 * đó; chưa có thì mở nguyên sổ, vẫn tra tay được ngay trong đó.
                 */
                ?>
                <button type="button" class="m-pc__quick-btn"
                    x-on:click="openCustomerCareScreen()"
                    :title="hasIdentifiedCustomer()
                        ? 'Xem lịch sử mua của khách đang chọn'
                        : 'Mở sổ chăm sóc khách hàng'">Lịch sử khách mua</button>
                <button type="button" class="m-pc__quick-btn"
                    x-on:click="openRevenueScreen()"
                    title="Xem doanh thu, tiền mặt và phiếu chi trong ngày">Xem doanh thu</button>
            </div>

            <?php
            /*
             * ─── GHI CHÚ HOÁ ĐƠN: GHIM, KHÔNG CHO CUỘN MẤT ───────────────
             *
             * Trước đây nó là một hàng nằm dưới danh sách hàng, trong vùng
             * cuộn. Giỏ vài món thì còn thấy; giỏ chục món là nó trôi xuống
             * dưới đáy, phải cuộn xuống mới ghi được — mà lúc đó nhân viên
             * đang nhìn tổng tiền để đọc cho khách, không ai cuộn ngược lên.
             * Kết quả là ghi chú bị bỏ quên.
             *
             * Đặt ngay trên dải tiền: đây là chỗ mắt dừng lại trước khi bấm
             * Thanh toán, cũng đúng lúc người bán nhớ ra cần ghi gì ("giao
             * chiều", "khách hẹn quay lại").
             *
             * Bình thường CAO MỘT DÒNG cho đỡ tốn chỗ, nở ra khi đang gõ hoặc
             * khi đã có chữ — không thì ghi chú dài bị giấu mất phần đuôi.
             */
            ?>
            <div class="m-pc__note">
                <span class="m-pc__note-icon"><?php echo tgs_mv2_icon('note'); ?></span>
                <textarea class="m-pc__note-input" rows="1"
                    :class="orderNote ? 'is-filled' : ''"
                    x-model="orderNote"
                    x-on:input="handleCartNoteInput($event)"
                    placeholder="Ghi chú hóa đơn — ví dụ: giao chiều, khách hẹn quay lại..."></textarea>
            </div>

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
                        x-on:click="keyword = ''; searchResults = []; clearCompactSearchSelection(); mobileTopEnsure();"
                        title="Xóa từ khóa">&times;</button>
                </div>
                <button type="button" class="m-scan" x-on:click="openBarcodeCapture()"
                    title="Quét mã vạch bằng camera">
                    <?php echo tgs_mv2_icon('scan'); ?>
                </button>
            </div>

            <?php
            /*
             * ─── DẢI LỌC HÀNG BÁN CHẠY ───────────────────────────────────
             *
             * Chỉ hiện khi ô tìm TRỐNG. Đang tìm mà vẫn bày dải này thì nó nói
             * dối: lưới bên dưới lúc đó là kết quả tìm, không phải hàng bán
             * chạy, mà nút "Hôm nay" vẫn đang sáng.
             *
             * Ba mốc lấy thẳng từ mobileTopPeriods trong pos-mobile-flow.js —
             * không chép nhãn ra đây, để thêm bớt mốc là sửa đúng một chỗ và mã
             * gửi lên server không bao giờ lệch với nhãn đang sáng.
             */
            ?>
            <div class="m-toprow" x-show="!mobilePcSearching()" x-cloak>
                <span class="m-toprow__title">
                    <?php echo tgs_mv2_icon('chart'); ?>
                    Bán chạy
                </span>

                <div class="m-toprow__pills">
                    <template x-for="period in mobileTopPeriods" :key="period.key">
                        <button type="button" class="m-toppill"
                            :class="mobileTopPeriod === period.key ? 'is-on' : ''"
                            x-on:click="mobileTopSetPeriod(period.key)"
                            x-text="period.label"></button>
                    </template>
                </div>

                <?php
                /*
                 * ─── NHÓM THỨ HAI: HÀNG NẰM IM ───────────────────────────
                 *
                 * Cùng một dải, cùng một lưới, nhưng đọc ngược lại. Để chung
                 * chỗ chứ không dựng thêm một khối riêng: cả hai đều là câu hỏi
                 * lúc quầy vắng, mà chỗ trống trên màn bán hàng chỉ có một.
                 *
                 * Tô cam để mắt tách được ngay hai nhóm — bấm nhầm sang nhóm
                 * kia rồi đọc số theo nghĩa của nhóm này là hiểu ngược hẳn.
                 */
                ?>
                <span class="m-toprow__title m-toprow__title--warn">
                    <?php echo tgs_mv2_icon('warn'); ?>
                    Tồn lâu
                </span>

                <div class="m-toprow__pills">
                    <template x-for="period in mobileTopIdlePeriods" :key="period.key">
                        <button type="button" class="m-toppill m-toppill--warn"
                            :class="mobileTopPeriod === period.key ? 'is-on' : ''"
                            x-on:click="mobileTopSetPeriod(period.key)"
                            x-text="period.label"></button>
                    </template>
                </div>

                <span class="m-toprow__note" x-show="mobileTopLoading">Đang lấy số…</span>
                <span class="m-toprow__note" x-show="!mobileTopLoading"
                    x-text="mobileTopNote()"></span>

                <button type="button" class="m-toprow__refresh" title="Lấy lại số mới nhất"
                    :class="mobileTopLoading ? 'is-busy' : ''"
                    x-on:click="mobileTopEnsure({ force: true })">
                    <?php echo tgs_mv2_icon('refresh'); ?>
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
                        <?php
                        /*
                         * Hạng in ĐÈ lên góc ảnh, không chiếm một dòng riêng:
                         * lưới này đã kín chữ, thêm một dòng nữa là mỗi ô cao
                         * thêm và màn bớt đi cả một hàng.
                         */
                        ?>
                        <span class="m-cell__rank" x-show="!mobilePcSearching()" x-cloak
                            :class="index < 3 ? (mobileTopIsIdle() ? 'is-warn' : 'is-top') : ''"
                            x-text="index + 1"></span>
                        <img class="m-cell__img" alt="" loading="lazy"
                            :src="product.image || '<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/images/default.png'); ?>'"
                            onerror="this.onerror=null;this.src='<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/images/default.png'); ?>'">
                        <span class="m-cell__name" x-text="product.name"></span>
                        <span class="m-cell__sub">
                            <span x-text="product.sku || product.barcodeMain || '—'"></span>
                            <span x-text="' · ' + mobileUnitLabel(product)"></span>
                        </span>

                        <?php
                        /*
                         * Dòng số — thứ biến cái lưới này thành báo cáo.
                         *
                         * "Đã bán 16" ở nhóm bán chạy, "5 ngày chưa bán" ở nhóm
                         * tồn lâu. Cùng một chỗ trên ô, cùng một dáng con chip,
                         * chỉ đổi màu: mắt tìm số ở đúng một vị trí dù đang xem
                         * nhóm nào.
                         *
                         * mobileTopCellNote() trả chuỗi rỗng khi đang tìm kiếm —
                         * kết quả tìm không mang qty_sold, in ra sẽ thành "Đã
                         * bán 0" cho mọi mặt hàng.
                         */
                        ?>
                        <span class="m-cell__sold"
                            :class="mobileTopIsIdle() ? 'is-idle' : ''"
                            x-show="!mobilePcSearching() && mobileTopCellNote(product)" x-cloak
                            x-text="mobileTopCellNote(product)"></span>
                        <?php
                        /*
                         * ─── TỒN PHẢI QUY VỀ ĐÚNG ĐVT ĐANG BÀY ───────────
                         *
                         * `stock_qty` là tồn theo ĐƠN VỊ CƠ BẢN (hộp, lon).
                         * Nhưng ngay cạnh nó, ĐVT và đơn giá lại đang bày theo
                         * ĐVT LỚN (large_unit / large_unit_price) — Vi_4, Lốc,
                         * Thùng. In thẳng stock_qty ra là ghép hai đơn vị khác
                         * nhau trên cùng một dòng:
                         *
                         *     40.000 / Vi_4   ·   Tồn 176      ← 176 HỘP
                         *     bảng giỏ cùng lúc đó ghi Tồn 44  ← 44 VỈ
                         *
                         * Người bán đọc ra "còn 176 vỉ" rồi hứa với khách một
                         * con số gấp bốn lần hàng thật.
                         *
                         * formatSearchStock() là hàm màn máy bàn cũ vẫn dùng ở
                         * cột Tồn của bảng tìm kiếm: chia theo large_unit_ratio,
                         * và còn in luôn phần lẻ dạng "44 (+2 hộp)". Gọi lại
                         * đúng hàm đó để hai giao diện không ra hai con số.
                         *
                         * Phải x-html chứ không x-text: phần lẻ được bọc trong
                         * <span class="pos-stock-remainder"> để tô màu.
                         */
                        ?>
                        <span class="m-cell__foot">
                            <span class="m-cell__price"
                                x-text="formatNumber(product.large_unit_price || product.price || 0)"></span>
                            <span class="m-prod__stock" :class="Number(product.stock_qty || 0) <= 0 ? 'is-out' : ''"
                                x-html="'Tồn ' + formatSearchStock(product)"></span>
                        </span>
                    </button>
                </template>
            </div>

            <?php
            /*
             * ─── BA KHỐI RỖNG, KHÔNG PHẢI MỘT ────────────────────────────
             *
             * "Không có mặt hàng nào — gõ tên, mã hàng, hoặc quét mã vạch" là
             * câu đúng khi TÌM KHÔNG RA. Bày đúng câu đó cho một quầy chưa bán
             * gì hôm nay là bắt người bán đi tìm lỗi ở chỗ không có lỗi, mà lại
             * giấu mất câu trả lời thật: chưa có đơn nào.
             */
            ?>
            <div class="m-empty"
                x-show="mobilePcSearching() && mobilePcProducts().length === 0 && !isResolvingSearch"
                x-cloak>
                <div class="m-empty__art"><?php echo tgs_mv2_icon('search'); ?></div>
                <div class="m-empty__title">Không có mặt hàng nào</div>
                <div class="m-empty__desc">Gõ tên, mã hàng, hoặc quét mã vạch trên hộp.</div>
            </div>

            <div class="m-empty" x-show="!mobilePcSearching() && mobileTopError" x-cloak>
                <div class="m-empty__art"><?php echo tgs_mv2_icon('warn'); ?></div>
                <div class="m-empty__title">Chưa lấy được số bán</div>
                <div class="m-empty__desc" x-text="mobileTopError"></div>
                <button type="button" class="m-btn m-btn--outline"
                    style="max-width:220px;margin:12px auto 0"
                    x-on:click="mobileTopEnsure({ force: true })">Thử lại</button>
            </div>

            <div class="m-empty"
                x-show="!mobilePcSearching() && !mobileTopError && !mobileTopLoading && mobileTopList().length === 0"
                x-cloak>
                <div class="m-empty__art"><?php echo tgs_mv2_icon('chart'); ?></div>
                <div class="m-empty__title"
                    x-text="mobileTopIsIdle()
                        ? 'Không có hàng nào nằm im quá ' + mobileTopPeriodLabel().toLowerCase()
                        : (mobileTopPeriod === 'today'
                            ? 'Hôm nay chưa bán mặt hàng nào'
                            : 'Chưa có đơn nào trong ' + mobileTopPeriodLabel().toLowerCase())"></div>
                <div class="m-empty__desc"
                    x-text="mobileTopIsIdle()
                        ? 'Mọi mã còn tồn đều đã bán được trong kỳ này.'
                        : 'Gõ tên hoặc quét mã vạch để bắt đầu bán.'"></div>
            </div>
        </div>
    </section>

</div>

<?php
/*
 * ─── HỘP SỬA NHANH THÔNG TIN KHÁCH ───────────────────────────────────────
 *
 * Bốn ô của bản máy bàn cũ (tên · địa chỉ · MST · email), nhưng bày lại cho
 * đúng cách người ta dùng nó.
 *
 * ── VÌ SAO KHÔNG CHÉP NGUYÊN KIỂU SỬA TỪNG Ô CỦA BẢN CŨ ─────────────────
 *
 * Bản cũ cho mỗi ô một nút "Sửa" riêng: bấm Sửa → gõ → bấm Lưu, cho từng ô.
 * Ở đó hợp lý, vì bốn ô nằm hở ngay trên màn bán hàng và phải khoá lại kẻo gõ
 * nhầm vào giữa lúc bán. Trong một hộp mở ra để sửa thì không còn lý do đó
 * nữa — mà sửa hai ô phải bấm sáu nhịp.
 *
 * Nên ở đây bốn ô gõ thẳng, một nút Lưu. Đường LƯU vẫn là đúng
 * saveCompactCustomerField() của bản cũ, gọi lần lượt cho những ô đã đổi — xem
 * mobileSaveCustomerEdits() trong pos-mobile-flow.js.
 *
 * ── SĐT CHỈ ĐỌC ────────────────────────────────────────────────────────
 *
 * Đường lưu kia lấy SĐT làm khoá để tìm bản ghi khách; cho sửa ở đây thì hoặc
 * là ghi sang người khác, hoặc là mất dấu bản ghi cũ. Đổi số là việc của trang
 * quản lý khách hàng, không phải của một hộp sửa nhanh giữa ca bán.
 *
 * Khung hộp mượn đúng khuôn hộp thoại dùng chung của màn máy bàn
 * (.fixed.inset-0 > .relative) để bộ luật bày hộp thoại trong css.php lo được
 * cả cái này — không phải dựng thêm một khuôn hộp thứ hai.
 */
?>
<div class="fixed inset-0 flex items-center justify-center p-4" style="z-index:1090"
    x-show="mobileCustEdit" x-cloak
    x-on:keydown.window.escape="mobileCustEdit = false">

    <div class="absolute inset-0 bg-black bg-opacity-50" x-on:click="mobileCustEdit = false"></div>

    <div class="relative bg-white rounded-2xl w-full max-w-md m-custedit">
        <div class="m-custedit__head">
            <div class="m-custedit__title">Sửa thông tin khách</div>
            <div class="m-custedit__sub">
                <span>SĐT</span>
                <strong x-text="mobileCustomerPhone() || '—'"></strong>
                <span class="m-custedit__lock">· không đổi được ở đây</span>
            </div>
        </div>

        <div class="m-custedit__body">
            <div class="m-field">
                <label class="m-field__label">Tên khách</label>
                <input type="text" class="m-field__input"
                    :value="compactCustomerDrafts.name"
                    x-on:input="compactCustomerDrafts.name = $event.target.value"
                    x-on:keydown.enter.prevent="mobileSaveCustomerEdits()">
            </div>
            <div class="m-field">
                <label class="m-field__label">Địa chỉ</label>
                <input type="text" class="m-field__input"
                    :value="compactCustomerDrafts.address"
                    x-on:input="compactCustomerDrafts.address = $event.target.value"
                    x-on:keydown.enter.prevent="mobileSaveCustomerEdits()">
            </div>
            <div class="m-field">
                <label class="m-field__label">MST</label>
                <input type="text" class="m-field__input"
                    :value="compactCustomerDrafts.tax_code"
                    x-on:input="compactCustomerDrafts.tax_code = $event.target.value"
                    x-on:keydown.enter.prevent="mobileSaveCustomerEdits()">
            </div>
            <div class="m-field">
                <label class="m-field__label">Email</label>
                <input type="text" class="m-field__input"
                    :value="compactCustomerDrafts.email"
                    x-on:input="compactCustomerDrafts.email = $event.target.value"
                    x-on:keydown.enter.prevent="mobileSaveCustomerEdits()">
            </div>
        </div>

        <div class="m-custedit__foot">
            <button type="button" class="m-btn m-btn--outline"
                x-on:click="mobileCustEdit = false">Đóng</button>
            <button type="button" class="m-btn m-btn--primary"
                :disabled="mobileCustEditSaving"
                x-on:click="mobileSaveCustomerEdits()">
                <span x-show="!mobileCustEditSaving">Lưu</span>
                <span x-show="mobileCustEditSaving" x-cloak>Đang lưu…</span>
            </button>
        </div>
    </div>
</div>
