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

<div class="m-body">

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
                <i>Chuyển khoản</i>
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
        <h3>Hàng đã bán hôm nay</h3>
        <button type="button" x-on:click="mobileLoadStats()"
            :disabled="mobileStatsLoading"
            x-text="mobileStatsLoading ? 'Đang tải…' : 'Tải lại'"></button>
    </div>

    <div class="m-card" style="overflow:hidden;padding:0" x-show="mobileSoldToday().length > 0" x-cloak>
        <template x-for="(p, i) in mobileSoldToday()" :key="p._dashboard_key || i">
            <div class="m-top">
                <span class="m-top__rank" x-text="i + 1"></span>
                <span class="m-top__body">
                    <span class="m-top__name" x-text="p.product_name"></span>
                    <span class="m-top__meta"
                        x-text="p.product_sku + ' · ' + formatNumber(p.revenue) + ' đ · còn ' + formatNumber(p.ending_inventory)"></span>
                </span>
                <span class="m-top__qty" x-text="formatNumber(p.qty_sold)"></span>
            </div>
        </template>
    </div>

    <div class="m-muted" style="margin-top:8px;text-align:center"
        x-show="mobileSoldTodayCount() > mobileSoldToday().length" x-cloak
        x-text="'Còn ' + (mobileSoldTodayCount() - mobileSoldToday().length) + ' mặt hàng nữa — xem đầy đủ ở Đơn hôm nay.'"></div>

    <div class="m-empty" x-show="!mobileStatsLoading && mobileSoldToday().length === 0" x-cloak>
        <div class="m-empty__art"><?php echo tgs_mv2_icon('box'); ?></div>
        <div class="m-empty__title">Chưa bán được gì hôm nay</div>
        <div class="m-empty__desc">Bắt đầu ca bằng cách mở màn bán hàng.</div>
    </div>

    <div style="height:8px"></div>

</div>

<div class="m-foot">
    <button type="button" class="m-btn m-btn--primary" x-on:click="mobileGoSell()">
        <?php echo tgs_mv2_icon('cart', ''); ?>
        <span>Bán hàng</span>
    </button>
</div>
