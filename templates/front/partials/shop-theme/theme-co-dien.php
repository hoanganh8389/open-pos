<?php

/**
 * GIAO DIỆN BÁN HÀNG — CỔ ĐIỂN (HTsoft)
 *
 * Dựng lại cảm giác của phần mềm cũ: nền xanh thép, khung vuông, viền mảnh ở
 * từng ô bảng, chữ nhỏ và dày. Nhiều nhân viên đã quen mắt với nó suốt nhiều
 * năm — cho họ chọn lại thì đỡ một lần phải làm quen.
 *
 * ── HAI NGUYÊN TẮC GIỮ NGUYÊN NHƯ MỌI GIAO DIỆN KHÁC ───────────────────────
 *
 * 1. MỌI selector nằm dưới .pos-shop-theme--co-dien. Tắt là sạch hoàn toàn,
 *    không sót một dòng nào đi lạc sang site khác hay sang giao diện khác.
 *
 * 2. Chỉ đổi NỀN, MÀU, VIỀN. Không đụng bố cục (grid, kích thước cột, thứ tự
 *    khối) — bố cục là thứ luồng bán hàng dựa vào, đổi ở đây là mỗi giao diện
 *    lại thành một bản POS phải kiểm thử riêng.
 *
 * Không dùng ảnh nền: bản gốc HTsoft cũng không có, và màn dày đặc số như thế
 * này thì thêm ảnh chỉ làm khó đọc.
 *
 * @package tgs_pos
 */

defined('ABSPATH') || exit;
?>

<style>
    /* ── Khung ngoài: nền xanh thép, viền khung như cửa sổ phần mềm cũ ────── */
    .pos-shop-theme--co-dien {
        background: #DCE9F7;
        font-size: 13px;
    }

    .pos-shop-theme--co-dien .pos-compact-panel {
        background: #F2F7FD;
        border: 1px solid #7FA8D4;
        border-radius: 4px;
        box-shadow: none;
    }

    .pos-shop-theme--co-dien .pos-compact-panel--table {
        background: #FFFFFF;
    }

    /* ── Thanh menu: nút phẳng, viền mảnh, chữ xanh — không nút bo tròn đặc ── */
    .pos-shop-theme--co-dien .pos-compact-menu__btn {
        background: #FFFFFF;
        border: 1px solid #7FA8D4;
        border-radius: 3px;
        color: #14508F;
        font-weight: 600;
        box-shadow: none;
    }

    .pos-shop-theme--co-dien .pos-compact-menu__btn:hover {
        background: #E4EEFA;
        border-color: #4C86C6;
    }

    .pos-shop-theme--co-dien .pos-compact-menu__group.is-open .pos-compact-menu__group-toggle {
        background: #CFE0F5;
        border-color: #4C86C6;
    }

    /*
     * Xóa giỏ vẫn là hành động phá hoại: giữ trung tính, chỉ đỏ khi rê chuột.
     * (Đây là lỗi đã mắc ở giao diện Trung Thu — tô đè nền lên mọi nút menu
     * làm chữ xám nằm trên nền đậm, đọc không ra.)
     */
    .pos-shop-theme--co-dien .pos-compact-menu__btn--danger {
        background: #FFFFFF;
        border-color: #C9D6E4;
        color: #6B7280;
    }

    .pos-shop-theme--co-dien .pos-compact-menu__btn--danger:hover {
        background: #FDEDED;
        border-color: #E39A9A;
        color: #B91C1C;
    }

    .pos-shop-theme--co-dien .pos-compact-account {
        background: #FFFFFF;
        border: 1px solid #7FA8D4;
        border-radius: 3px;
    }

    .pos-shop-theme--co-dien .pos-compact-account__avatar {
        background: #14508F;
        border-radius: 3px;
    }

    /* ── Ô nhập: vuông, viền mảnh ─────────────────────────────────────────── */
    .pos-shop-theme--co-dien .pos-compact-input,
    .pos-shop-theme--co-dien .pos-compact-textarea,
    .pos-shop-theme--co-dien .pos-compact-searchbox__input {
        border: 1px solid #9BB9DA;
        border-radius: 3px;
        background: #FFFFFF;
    }

    .pos-shop-theme--co-dien .pos-compact-input[readonly] {
        background: #EDF3FA;
    }

    .pos-shop-theme--co-dien .pos-compact-field__label {
        color: #14508F;
    }

    /* ── Bảng hàng: kẻ ô đầy đủ, đây là nét đặc trưng nhất của bản cũ ─────── */
    .pos-shop-theme--co-dien .pos-compact-table thead th {
        background: #CFE0F5;
        border: 1px solid #9BB9DA;
        color: #0F3E70;
    }

    .pos-shop-theme--co-dien .pos-compact-table tbody td {
        border: 1px solid #C9DAEE;
    }

    .pos-shop-theme--co-dien .pos-compact-table tbody tr:nth-of-type(even) td {
        background: #FFFFFF;
    }

    .pos-shop-theme--co-dien .pos-compact-table tbody tr:not(.pos-compact-table__empty-row):hover td {
        background: #E8F1FE;
    }

    .pos-shop-theme--co-dien .pos-compact-table--footer td {
        background: #EDF3FA;
        border: 1px solid #9BB9DA;
        color: #0F3E70;
    }

    /* ── Thẻ hoá đơn: kiểu tab vuông ──────────────────────────────────────── */
    .pos-shop-theme--co-dien .pos-compact-tab {
        border: 1px solid #7FA8D4;
        border-radius: 3px 3px 0 0;
        background: #E4EEFA;
        color: #14508F;
    }

    .pos-shop-theme--co-dien .pos-compact-tab.is-active {
        background: #14508F;
        border-color: #14508F;
        color: #FFFFFF;
    }

    /* ── Khối tiền: xanh đặc, vuông ───────────────────────────────────────── */
    .pos-shop-theme--co-dien .pos-compact-summary__line--grand {
        background: #1E5FBF;
        border-radius: 3px;
        color: #FFFFFF;
    }

    .pos-shop-theme--co-dien .pos-compact-submit {
        background: #4CA054;
        border-radius: 3px;
        box-shadow: none;
    }

    .pos-shop-theme--co-dien .pos-compact-submit:hover {
        background: #3F8B46;
    }

    /*
     * Nút xác nhận đổi trả giữ màu cam của bản gốc: nó cố ý khác nút Thanh toán
     * để nhân viên không bấm nhầm — đổi cho "đồng bộ" là xoá mất chỗ khác nhau
     * duy nhất giữa hai nút.
     */

    /* ── Ba nút dưới ô khách hàng ─────────────────────────────────────────── */
    .pos-shop-theme--co-dien .pos-compact-customer-action {
        background: #FFFFFF;
        border: 1px solid #7FA8D4;
        border-radius: 3px;
        color: #14508F;
    }

    .pos-shop-theme--co-dien .pos-compact-customer-action:hover {
        background: #E4EEFA;
    }
</style>
