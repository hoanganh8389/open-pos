<?php
/**
 * HỘP HỎI "KIỂM LẠI HÀNG HÔM QUA?" — thay window.confirm (xấu, ghi "localhost cho biết").
 *
 * In MỘT lần ngoài các <template x-if> của màn (vo-man.php) để dùng được cả ở
 * màn Tổng quan lẫn màn Kiểm hàng. Trạng thái: mscAsk (pos-mobile-stock-check.js).
 *
 * @package tgs_pos
 */

defined('ABSPATH') || exit;
?>
<div class="msc-ask" x-show="mscAsk.open" x-cloak x-on:keydown.escape.window="mscAsk.open = false">
    <div class="msc-ask__bg" x-on:click="mscAsk.open = false"></div>
    <div class="msc-ask__box" role="dialog" aria-modal="true" aria-labelledby="msc-ask-title">
        <div class="msc-ask__ico">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <rect x="3" y="4" width="18" height="17" rx="3"/><path d="M8 2v4M16 2v4M3 10h18"/><path d="M9 15l2 2 4-4"/>
            </svg>
        </div>
        <div class="msc-ask__title" id="msc-ask-title">Kiểm lại hàng hôm qua?</div>
        <div class="msc-ask__date" x-text="mscYesterdayLabel()"></div>
        <ul class="msc-ask__list">
            <li>Danh sách là các mã có <b>nhập, xuất, bán hôm qua</b>.</li>
            <li>Số tồn hiện là <b>số mới nhất bây giờ</b> — cứ đếm và so như bình thường.</li>
        </ul>
        <div class="msc-ask__acts">
            <button type="button" class="msc-ask__no" x-on:click="mscAsk.open = false">Để sau</button>
            <button type="button" class="msc-ask__ok" x-on:click="mscAskOk()">Kiểm hàng hôm qua</button>
        </div>
    </div>
</div>
