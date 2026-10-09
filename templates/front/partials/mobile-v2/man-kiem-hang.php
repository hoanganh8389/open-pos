<?php
/**
 * MÀN KIỂM HÀNG — Kiểm đặc biệt / Kiểm tổng cửa hàng (điện thoại).
 *
 * Cùng dữ liệu với Báo cáo tồn kho máy tính, bày gọn cho màn 390px: chỉ giữ
 * thứ cần khi đứng trước kệ — tên, mã, SL THEO ĐVT BÁN (to nhất), SL nhỏ nhất,
 * phát sinh gì (kiểm đặc biệt). Không xuất Excel.
 *
 * Công cụ phụ: nút tích "đã kiểm" + ghi chú từng mã (lưu máy chủ, chung cho
 * mọi máy của shop trong ngày); nút quét barcode xem tồn một mã trong HỘP RIÊNG
 * — danh sách phía sau không tải lại, không nhảy.
 *
 * Logic: assets/js/pos-mobile-stock-check.js. CSS: man-kiem-hang-css.php.
 *
 * @package tgs_pos
 */

defined('ABSPATH') || exit;
?>
<header class="m-head m-head--center">
    <button type="button" class="m-head__back" x-on:click="mobileGo('tong_quan')" aria-label="Quay lại">
        <?php echo tgs_mv2_icon('back'); ?>
    </button>
    <div class="m-head__title">
        <span x-text="mscTitle()"></span>
        <span class="m-head__sub" x-text="mscSub()"></span>
    </div>
    <button type="button" class="m-head__act" x-on:click="mscLoad()" :disabled="mscLoading"
        aria-label="Làm mới" title="Làm mới — lấy tồn mới nhất">
        <span :class="mscLoading ? 'msc-spin' : ''"><?php echo tgs_mv2_icon('refresh'); ?></span>
    </button>
</header>

<div class="m-body msc-body" x-init="mscEnsure()">

    <?php // ─── Tiến độ + ô tìm + lọc — dính trên đầu khi cuộn ─────────── ?>
    <div class="msc-top">
        <?php // Kiểm đặc biệt: chọn danh sách phát sinh HÔM NAY hay HÔM QUA (hôm qua bận chưa kiểm) ?>
        <div class="msc-day" x-show="mscMode === 'special'">
            <button type="button" :class="!mscIsYesterday() ? 'is-on' : ''" x-on:click="mscSetDay('today')">Hôm nay</button>
            <button type="button" :class="mscIsYesterday() ? 'is-on' : ''" x-on:click="mscSetDay('yesterday')">Hôm qua</button>
        </div>
        <div class="msc-progress">
            <div class="msc-progress__text">
                <b x-text="mscProgress().done + '/' + mscProgress().total"></b>
                <span x-text="mscMode === 'special' ? 'mã có phát sinh ' + mscDayText() + ' đã kiểm' : 'mã đã kiểm'"></span>
            </div>
            <div class="msc-progress__bar"><i :style="'width:' + mscProgress().pct + '%'"></i></div>
            <button type="button" class="msc-guide-link" x-on:click="mobileGo('huong_dan_kiem')">Xem hướng dẫn kiểm hàng ›</button>
        </div>

        <div class="msc-search">
            <?php echo tgs_mv2_icon('search'); ?>
            <input type="search" x-model="mscSearch" x-on:input="mscResetLimit()"
                placeholder="Tìm mã, tên, mã vạch…" autocomplete="off" enterkeyhint="search">
            <button type="button" class="msc-scan-btn" x-on:click="mscStartScan()" aria-label="Quét barcode xem tồn">
                <?php echo tgs_mv2_icon('scan'); ?>
            </button>
        </div>

        <div class="msc-chips">
            <button type="button" :class="mscFilter === 'all' ? 'is-on' : ''" x-on:click="mscFilter = 'all'; mscResetLimit()">Tất cả</button>
            <button type="button" :class="mscFilter === 'todo' ? 'is-on' : ''" x-on:click="mscFilter = 'todo'; mscResetLimit()">Chưa kiểm</button>
            <button type="button" :class="mscFilter === 'done' ? 'is-on' : ''" x-on:click="mscFilter = 'done'; mscResetLimit()">Đã kiểm</button>
            <button type="button" class="msc-chip-zero" :class="mscHideZero ? 'is-on' : ''" x-on:click="mscHideZero = !mscHideZero; mscResetLimit()"
                x-text="(mscHideZero ? '✓ ' : '') + 'Ẩn tồn 0' + (mscZeroCount() ? ' (' + mscZeroCount() + ')' : '')"></button>
        </div>
    </div>

    <div class="msc-error" x-show="mscError" x-cloak>
        <span x-text="mscError"></span>
        <button type="button" x-on:click="mscLoad()">Thử lại</button>
    </div>

    <div class="m-empty" x-show="!mscLoading && !mscError && mscRows.length === 0 && !mscSearch.trim()" x-cloak>
        <div class="m-empty__art"><?php echo tgs_mv2_icon('check'); ?></div>
        <div class="m-empty__title" x-text="mscMode === 'special' ? 'Không có mã nào phát sinh ' + mscDayText() : 'Chưa có dữ liệu tồn'"></div>
        <div class="m-empty__desc" x-text="mscMode === 'special' ? 'Không nhập / xuất / bán mã nào — không cần kiểm đặc biệt.' : ''"></div>
    </div>

    <div class="msc-loading" x-show="mscLoading && mscRows.length === 0" x-cloak>Đang lấy tồn mới nhất…</div>

    <?php // ─── Danh sách ─────────────────────────────────────────────── ?>
    <template x-for="item in mscVisible()" :key="'msc_' + item.r.sku">
        <div>
            <div class="msc-group" x-show="item.head" x-text="item.head"></div>
            <div class="msc-row" :class="mscIsDone(item.r.sku) ? 'is-done' : ''">
                <button type="button" class="msc-check" x-on:click="mscToggle(item.r.sku)"
                    :aria-label="mscIsDone(item.r.sku) ? 'Bỏ đánh dấu đã kiểm' : 'Đánh dấu đã kiểm'">
                    <?php echo tgs_mv2_icon('check'); ?>
                </button>
                <div class="msc-row__body">
                    <div class="msc-row__name" x-text="item.r.name"></div>
                    <div class="msc-row__meta" x-text="item.r.sku + (item.r.alias ? ' · ' + item.r.alias : '')"></div>
                    <div class="msc-qty">
                        <b :class="item.r.sale_qty_parts && item.r.sale_qty_parts.neg ? 'is-neg' : ''"
                            x-text="item.r.sale_qty_parts ? item.r.sale_qty_parts.n : mscFmt(item.r.qty)"></b>
                        <template x-if="item.r.sale_qty_parts && item.r.sale_qty_parts.u">
                            <span class="msc-qty__u" x-text="item.r.sale_qty_parts.u"></span>
                        </template>
                        <template x-if="item.r.sale_qty_parts && item.r.sale_qty_parts.r">
                            <span class="msc-qty__r" x-text="'+' + item.r.sale_qty_parts.r + ' ' + (item.r.sale_qty_parts.ru || '') + ' lẻ'"></span>
                        </template>
                    </div>
                    <div class="msc-row__small">
                        <span x-text="'SL nhỏ nhất: ' + mscFmt(item.r.qty) + ' ' + (item.r.unit || '')"></span>
                        <template x-if="mscMovedOf(item.r.sku)">
                            <span class="msc-moved" x-text="mscMovedOf(item.r.sku)"></span>
                        </template>
                    </div>
                    <div class="msc-row__note" x-show="mscNoteOf(item.r.sku)" x-text="'📝 ' + mscNoteOf(item.r.sku)"></div>
                </div>
                <button type="button" class="msc-note-btn" :class="mscNoteOf(item.r.sku) ? 'has-note' : ''"
                    x-on:click="mscOpenNote(item.r.sku, item.r.name)" aria-label="Ghi chú">
                    <?php echo tgs_mv2_icon('note'); ?>
                </button>
            </div>
        </div>
    </template>

    <div class="msc-more" x-show="mscFiltered().length > mscLimit" x-cloak>
        <button type="button" class="m-btn" x-on:click="mscMore()"
            x-text="'Xem thêm (' + (mscFiltered().length - mscLimit) + ' mã nữa)'"></button>
    </div>
    <div class="msc-count" x-show="mscRows.length || mscSearch.trim()" x-cloak
        x-text="'Đang hiện ' + Math.min(mscLimit, mscFiltered().length) + ' / ' + mscFiltered().length + ' mã'"></div>
    <div style="height:12px"></div>
</div>

<div class="m-foot">
    <button type="button" class="m-btn m-btn--primary" x-on:click="mscStartScan()">
        <?php echo tgs_mv2_icon('scan', ''); ?>
        <span>Quét barcode xem tồn</span>
    </button>
</div>

<?php // ─── HỘP QUÉT: tồn một mã, danh sách phía sau đứng yên ─────────── ?>
<div class="msc-sheet" x-show="mscScan.open" x-cloak>
    <div class="msc-sheet__bg" x-on:click="mscCloseScan()"></div>
    <div class="msc-sheet__box">
        <div class="msc-sheet__head">
            <b>Tồn kho theo mã quét</b>
            <button type="button" x-on:click="mscCloseScan()" aria-label="Đóng"><?php echo tgs_mv2_icon('close'); ?></button>
        </div>
        <div class="msc-loading" x-show="mscScan.loading">Đang lấy tồn mới nhất…</div>
        <div class="msc-error" x-show="!mscScan.loading && mscScan.error">
            <span x-text="mscScan.error"></span>
        </div>
        <template x-if="!mscScan.loading && mscScan.row">
            <div class="msc-sheet__body">
                <div class="msc-row__name" x-text="mscScan.row.name"></div>
                <div class="msc-row__meta" x-text="mscScan.row.sku + (mscScan.row.alias ? ' · ' + mscScan.row.alias : '')"></div>
                <div class="msc-qty msc-qty--big">
                    <b :class="mscScan.row.sale_qty_parts.neg ? 'is-neg' : ''" x-text="mscScan.row.sale_qty_parts.n"></b>
                    <template x-if="mscScan.row.sale_qty_parts.u">
                        <span class="msc-qty__u" x-text="mscScan.row.sale_qty_parts.u"></span>
                    </template>
                    <template x-if="mscScan.row.sale_qty_parts.r">
                        <span class="msc-qty__r" x-text="'+' + mscScan.row.sale_qty_parts.r + ' ' + (mscScan.row.sale_qty_parts.ru || '') + ' lẻ'"></span>
                    </template>
                </div>
                <div class="msc-row__small" x-text="'SL nhỏ nhất: ' + mscFmt(mscScan.row.qty) + ' ' + (mscScan.row.unit || '')"></div>
                <div class="msc-inlist" :class="mscScanInList() ? 'is-in' : ''"
                    x-text="mscMode === 'special'
                        ? (mscScanInList() ? '✓ Có trong danh sách kiểm đặc biệt ' + mscDayText() : 'Không có trong danh sách kiểm đặc biệt ' + mscDayText())
                        : (mscScanInList() ? '✓ Có trong danh sách kiểm' : 'Mã này chưa có dòng tồn nào ở shop')"></div>
                <div class="msc-row__note" x-show="mscNoteOf(mscScan.row.sku)" x-text="'📝 ' + mscNoteOf(mscScan.row.sku)"></div>
                <div class="msc-sheet__acts">
                    <button type="button" class="m-btn" :class="mscIsDone(mscScan.row.sku) ? '' : 'm-btn--primary'"
                        x-on:click="mscToggle(mscScan.row.sku)"
                        x-text="mscIsDone(mscScan.row.sku) ? '✓ Đã kiểm — bấm để bỏ' : 'Đánh dấu đã kiểm'"></button>
                    <button type="button" class="m-btn" x-on:click="mscOpenNote(mscScan.row.sku, mscScan.row.name)">Ghi chú</button>
                </div>
            </div>
        </template>
        <div class="msc-sheet__acts">
            <button type="button" class="m-btn" x-on:click="mscCloseScan(); mscStartScan()">
                <?php echo tgs_mv2_icon('scan', ''); ?> <span>Quét mã khác</span>
            </button>
        </div>
    </div>
</div>

<?php // ─── HỘP GHI CHÚ ──────────────────────────────────────────────── ?>
<div class="msc-sheet msc-sheet--note" x-show="mscNote.open" x-cloak>
    <div class="msc-sheet__bg" x-on:click="mscNote.open = false"></div>
    <div class="msc-sheet__box">
        <div class="msc-sheet__head">
            <b>Ghi chú kiểm hàng</b>
            <button type="button" x-on:click="mscNote.open = false" aria-label="Đóng"><?php echo tgs_mv2_icon('close'); ?></button>
        </div>
        <div class="msc-row__name" x-text="mscNote.name"></div>
        <div class="msc-row__meta" x-text="mscNote.sku"></div>
        <textarea id="msc-note-text" class="msc-note-text" rows="4" x-model="mscNote.text" maxlength="500"
            placeholder="VD: đếm được 1 thùng ở kệ, vào kho tìm thêm 1 thùng nữa…"></textarea>
        <div class="msc-sheet__acts">
            <button type="button" class="m-btn" :disabled="mscNote.saving" x-on:click="mscSaveNote(false)">Lưu ghi chú</button>
            <button type="button" class="m-btn m-btn--primary" :disabled="mscNote.saving" x-on:click="mscSaveNote(true)">Lưu &amp; đã kiểm</button>
        </div>
    </div>
</div>
