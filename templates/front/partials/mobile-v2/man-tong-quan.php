<?php
/**
 * MÀN 0a — TỔNG QUAN.
 *
 * Màn mở đầu ca. Trả lời ba câu nhân viên hỏi nhiều nhất trong ngày:
 *   hôm nay bán được bao nhiêu — bán được những gì — giờ bán tiếp ở đâu.
 *
 * ── SỐ LIỆU LẤY TỪ ĐÂU ────────────────────────────────────────────────────
 *
 * Đúng một nguồn: `tgs_pos_get_dashboard_stats`, cùng endpoint mà trang Tổng
 * quan đang dùng. KHÔNG viết truy vấn riêng cho màn này. Hai nguồn số liệu là
 * hai con số, và tới lúc chúng lệch nhau thì không ai biết tin cái nào — mà
 * đây lại là con số dùng để đối quỹ cuối ngày.
 *
 * "Kiểm hàng bán trong ngày" ở đây là XEM LẠI HÀNG ĐÃ BÁN (top_products của
 * chính endpoint trên), không phải đối chiếu tồn thực tế — việc đó là của
 * Báo cáo tồn kho, có luồng riêng.
 *
 * @package tgs_pos
 */

defined('ABSPATH') || exit;

$tgs_mv2_store = get_bloginfo('name');
?>
<header class="m-head" style="padding-left:14px">
    <div class="m-head__title" style="text-align:left">
        <?php echo esc_html($tgs_mv2_store); ?>
        <div style="font-size:11px;font-weight:500;color:var(--m-text-weak)"
            x-text="'Ca ' + getCurrentInvoiceMeta().workShift + ' · ' + cashierName"></div>
    </div>
    <button type="button" class="m-head__back" x-on:click="mobileGo('menu')" aria-label="Menu">
        <?php echo tgs_mv2_icon('menu'); ?>
    </button>
</header>

<?php
/*
 * Bắt sự kiện cuộn ngay trên thẻ, không gắn tay bằng JS: router dựng lại thân
 * màn mỗi lần đổi màn, nên listener gắn tay sẽ mất theo — hoặc tệ hơn, chồng
 * thêm một cái mỗi lần quay lại màn này.
 *
 * Ngưỡng 400px ≈ hơn một màn hình: cuộn nhẹ vài dòng thì chưa cần nút.
 */
?>
<div class="m-body" x-on:scroll="mobileScrolledDown = $event.target.scrollTop > 400">

    <?php // ─── Doanh thu trong ngày ──────────────────────────────────── ?>
    <div class="m-hero">
        <div class="m-hero__eyebrow">Doanh thu hôm nay</div>
        <div class="m-hero__value"
            x-text="mobileStatsLoading && !mobileStats ? '…' : formatNumber(mobileStat('total_revenue')) + ' đ'"></div>
        <div class="m-hero__sub" x-text="mobileStat('total_orders') + ' đơn đã bán'"></div>

        <div class="m-hero__row">
            <div class="m-hero__cell">
                <b x-text="formatNumber(mobileStat('cash_revenue'))"></b>
                <i>Tiền mặt</i>
            </div>
            <div class="m-hero__cell">
                <b x-text="formatNumber(mobileStat('transfer_revenue'))"></b>
                <i>QR VTB CT</i>
            </div>
        </div>
    </div>

    <?php
    /*
     * BỐN Ô CHI TIẾT.
     *
     * "Thực thu vs tiền hàng" là ô quan trọng nhất trong đây và cũng là ô ít
     * người để ý nhất: lệch âm nghĩa là đang có đơn khách còn nợ. Nên nó được
     * tô đỏ khi khác 0, chứ không nằm im như ba ô kia.
     */
    ?>
    <div class="m-stats">
        <div class="m-stat">
            <div class="m-stat__label">Số đơn</div>
            <div class="m-stat__value" x-text="formatNumber(mobileStat('total_orders'))"></div>
        </div>
        <div class="m-stat">
            <div class="m-stat__label">Đơn có khuyến mãi</div>
            <div class="m-stat__value" x-text="formatNumber(mobileStat('promo_orders'))"></div>
        </div>
        <div class="m-stat">
            <div class="m-stat__label">Hoàn hàng</div>
            <div class="m-stat__value" :class="mobileStat('return_orders') > 0 ? 'is-danger' : ''"
                x-text="formatNumber(mobileStat('return_orders')) + ' đơn'"></div>
        </div>
        <div class="m-stat">
            <div class="m-stat__label">Chênh thực thu</div>
            <div class="m-stat__value" :class="mobileStat('collected_diff') !== 0 ? 'is-danger' : ''"
                x-text="(mobileStat('collected_diff') > 0 ? '+' : '') + formatNumber(mobileStat('collected_diff'))"></div>
        </div>
    </div>

    <div class="m-muted" style="margin-top:10px;text-align:center;color:var(--m-danger)"
        x-show="mobileStatsError" x-cloak x-text="mobileStatsError"></div>

    <?php
    /*
     * KIỂM HÀNG — đặt TRÊN Tác vụ cho nổi: đầu ca / cuối ca nhân viên mở máy là
     * thấy ngay. Kiểm đặc biệt = chỉ mã có phát sinh ở sổ kho hôm nay (bận không
     * kiểm hết được); Kiểm tổng = toàn bộ mã của shop. Cùng dữ liệu với Báo cáo
     * tồn kho máy tính. Màn: man-kiem-hang.php.
     */
    ?>
    <div class="msc-home">
        <div class="msc-home__title"><?php echo tgs_mv2_icon('box'); ?> Kiểm hàng</div>
        <div class="msc-home__desc">Đếm tồn thực tế ở kệ — tích đã kiểm, ghi chú, quét mã xem tồn.</div>
        <div class="msc-home__btns">
            <button type="button" class="msc-home__btn msc-home__btn--special" x-on:click="mscOpen('special')">
                Kiểm đặc biệt
                <small>Mã có nhập / xuất / bán hôm nay</small>
            </button>
            <button type="button" class="msc-home__btn msc-home__btn--full" x-on:click="mscOpen('full')">
                Kiểm tổng cửa hàng
                <small>Toàn bộ mã hàng của shop</small>
            </button>
        </div>
        <button type="button" class="msc-home__yesterday" x-on:click="mscOpen('special', 'yesterday')">
            <?php echo tgs_mv2_icon('refresh'); ?>
            <span>Kiểm lại hàng <b>hôm qua</b> <small>(hôm qua bận chưa kiểm)</small></span>
        </button>
        <button type="button" class="msc-home__guide" x-on:click="mobileGo('huong_dan_kiem')">
            <?php echo tgs_mv2_icon('receipt'); ?>
            <span>Hướng dẫn kiểm hàng</span>
            <?php echo tgs_mv2_icon('chevron'); ?>
        </button>
    </div>

    <?php // ─── Tác vụ ────────────────────────────────────────────────── ?>
    <div class="m-section-head"><h3>Tác vụ</h3></div>

    <div class="m-actions">
        <button type="button" class="m-action m-action--wide m-action--go"
            x-on:click="mobileGoSell()">
            <span class="m-action__ico"><?php echo tgs_mv2_icon('cart'); ?></span>
            <span>
                <span class="m-action__name">Bán hàng</span>
                <span class="m-action__desc"
                    x-text="mobileHasCart()
                        ? 'Đang có giỏ dở — ' + formatNumber(getTotalWithTax()) + ' đ'
                        : 'Mở phiếu mới và bắt đầu bán'"></span>
            </span>
        </button>

        <button type="button" class="m-action" x-on:click="openTodayOrdersScreen()">
            <span class="m-action__ico"><?php echo tgs_mv2_icon('receipt'); ?></span>
            <span class="m-action__name">Đơn hôm nay</span>
            <span class="m-action__desc">Xem lại và in lại bill</span>
        </button>

        <button type="button" class="m-action" x-on:click="mobileGo('menu')">
            <span class="m-action__ico"><?php echo tgs_mv2_icon('grid'); ?></span>
            <span class="m-action__name">Tất cả chức năng</span>
            <span class="m-action__desc">Kho, phiếu, báo cáo</span>
        </button>
    </div>

    <?php // ─── Hàng đã bán trong ngày ────────────────────────────────── ?>
    <div class="m-section-head">
        <h3 x-text="mobileSoldToday().length > 0
            ? 'Hàng đã bán hôm nay (' + mobileSoldToday().length + ')'
            : 'Hàng đã bán hôm nay'"></h3>
        <button type="button" x-on:click="mobileLoadStats()"
            :disabled="mobileStatsLoading"
            x-text="mobileStatsLoading ? 'Đang tải…' : 'Tải lại'"></button>
    </div>

    <?php
    /*
     * GOM THEO NHÓM HÀNG — giống bảng trên máy tính.
     *
     * Đi kiểm hàng là đi theo kệ, mà kệ xếp theo nhóm. Danh sách phẳng bắt
     * người ta nhảy qua nhảy lại giữa các kệ; gom lại thì kiểm xong một kệ mới
     * sang kệ khác. Nhãn nhóm và thứ tự nhóm lấy đúng của bảng máy tính để hai
     * bên đọc ra như nhau.
     *
     * Tên hàng XUỐNG DÒNG cho đủ, không cắt bằng "…": "Rong biển em bé cười hạt
     * hướng dương vị…" là thứ không cầm đi đối chiếu trên kệ được, mà đó đúng là
     * việc người ta mở khối này ra để làm.
     *
     * Số ĐÃ BÁN và số TỒN tách thành hai thẻ màu — đọc lướt là ra ngay.
     */
    ?>
    <template x-for="g in mobileSoldGroups()" :key="'mv2_group_' + g.label">
        <div style="margin-bottom:14px">
            <div class="m-group-head">
                <span x-text="g.label"></span>
                <span class="m-group-head__qty"
                    x-text="formatNumber(g.items.length) + ' mã · bán ' + formatNumber(g.qty)"></span>
            </div>

            <div class="m-card" style="overflow:hidden;padding:0">
                <template x-for="(p, i) in g.items" :key="p.product_sku || i">
                    <div class="m-top">
                        <span class="m-top__rank" x-text="i + 1"></span>
                        <div class="m-top__body">
                            <div class="m-top__name" x-text="p.product_name"></div>
                            <div class="m-top__meta"
                                x-text="p.product_sku + ' · ' + formatNumber(p.revenue) + ' đ'"></div>
                            <div class="m-top__chips">
                                <span class="m-chip m-chip--sold"
                                    x-text="'Đã bán ' + formatNumber(p.qty_sold)"></span>
                                <span class="m-chip"
                                    :class="Number(p.ending_inventory || 0) > 0 ? 'm-chip--stock' : 'm-chip--out'"
                                    x-text="Number(p.ending_inventory || 0) > 0
                                        ? 'Tồn ' + formatNumber(p.ending_inventory)
                                        : 'Hết tồn'"></span>
                            </div>
                        </div>
                    </div>
                </template>
            </div>
        </div>
    </template>

    <div class="m-empty" x-show="!mobileStatsLoading && mobileSoldToday().length === 0" x-cloak>
        <div class="m-empty__art"><?php echo tgs_mv2_icon('box'); ?></div>
        <div class="m-empty__title">Chưa bán được gì hôm nay</div>
        <div class="m-empty__desc">Bắt đầu ca bằng cách mở màn bán hàng.</div>
    </div>

    <div style="height:8px"></div>

    <?php
    /*
     * NÚT LÊN ĐẦU.
     *
     * `position: sticky` và nằm CUỐI vùng cuộn, thay vì ghim tuyệt đối theo một
     * con số đo từ đáy màn. Dải nút đáy mỗi màn một chiều cao; ghim bằng số đo
     * thì hôm nay vừa, mai đổi nhãn nút là nó đè lên nhau.
     */
    ?>
    <div class="m-totop" x-show="mobileScrolledDown" x-cloak>
        <button type="button" class="m-totop__btn" x-on:click="mobileScrollTop()"
            aria-label="Lên đầu trang">
            <?php echo tgs_mv2_icon('back'); ?>
            <span>Lên đầu</span>
        </button>
    </div>

</div>

<div class="m-foot">
    <button type="button" class="m-btn m-btn--primary" x-on:click="mobileGoSell()">
        <?php echo tgs_mv2_icon('cart', ''); ?>
        <span>Bán hàng</span>
    </button>
</div>
