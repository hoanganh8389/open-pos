<?php

/**
 * GIAO DIỆN BÁN HÀNG — XANH LÁ
 *
 * Tông xanh lá cây trên nền trắng ngà, viền bo mềm. Nhẹ mắt hơn bản mặc định
 * cho ca dài, và là tông trung tính dùng được quanh năm — khác hai bản kia:
 * Trung Thu chỉ hợp một mùa, Cổ điển là để gợi lại phần mềm cũ.
 *
 * ── GIỮ NGUYÊN NHƯ MỌI GIAO DIỆN KHÁC ──────────────────────────────────────
 *
 * 1. MỌI selector nằm dưới .pos-shop-theme--xanh-la.
 * 2. Chỉ đổi NỀN, MÀU, VIỀN — không đụng bố cục.
 *
 * Trang trí ở mép làm bằng gradient chứ không dùng ảnh: không phải tải thêm
 * file nào, và không có gì để lỗi khi đường dẫn ảnh sai.
 *
 * @package tgs_pos
 */

defined('ABSPATH') || exit;
?>

<style>
    /* ── Khung ngoài: trắng ngà, hai góc xanh nhạt cho đỡ phẳng ───────────── */
    .pos-shop-theme--xanh-la {
        background:
            radial-gradient(560px 380px at 0% 100%, rgba(134, 190, 122, 0.22), transparent 70%),
            radial-gradient(520px 340px at 100% 0%, rgba(134, 190, 122, 0.16), transparent 70%),
            #F5FAF3;
    }

    .pos-shop-theme--xanh-la .pos-compact-panel {
        background: rgba(255, 255, 255, 0.94);
        border-color: #CFE6C7;
    }

    /* ── Thanh menu ───────────────────────────────────────────────────────── */
    .pos-shop-theme--xanh-la .pos-compact-menu__group-toggle {
        background: #FFFFFF;
        border-color: #CFE6C7;
        color: #2F6B33;
    }

    .pos-shop-theme--xanh-la .pos-compact-menu__group-toggle:hover {
        background: #EDF7EA;
        border-color: #9CCB90;
    }

    /* Nhóm đang mở: xanh đặc, để biết mình đang ở đâu */
    .pos-shop-theme--xanh-la .pos-compact-menu__group.is-open .pos-compact-menu__group-toggle {
        background: #2F6B33;
        border-color: #2F6B33;
        color: #FFFFFF;
    }

    .pos-shop-theme--xanh-la .pos-compact-menu__btn--promoted {
        background: #F1F8EF;
        border-color: #CFE6C7;
        color: #2F6B33;
    }

    .pos-shop-theme--xanh-la .pos-compact-menu__btn--promoted:hover {
        background: #E4F1E0;
        border-color: #9CCB90;
    }

    /*
     * Xóa giỏ vẫn trung tính, chỉ đỏ khi rê chuột — hành động phá hoại thì
     * không tô cùng tông với phần còn lại, nhưng cũng không để đỏ thường trực
     * ngay cạnh nút Thanh toán.
     */
    .pos-shop-theme--xanh-la .pos-compact-menu__btn--danger {
        background: #FFFFFF;
        border-color: #E5E7EB;
        color: #6B7280;
    }

    .pos-shop-theme--xanh-la .pos-compact-menu__btn--danger:hover {
        background: #FEF2F2;
        border-color: #FCA5A5;
        color: #B91C1C;
    }

    .pos-shop-theme--xanh-la .pos-compact-account {
        background: #FFFFFF;
        border-color: #CFE6C7;
    }

    .pos-shop-theme--xanh-la .pos-compact-account__avatar {
        background: #2F6B33;
    }

    /* ── Nhãn và ô nhập ───────────────────────────────────────────────────── */
    .pos-shop-theme--xanh-la .pos-compact-field__label {
        color: #2F6B33;
    }

    .pos-shop-theme--xanh-la .pos-compact-input,
    .pos-shop-theme--xanh-la .pos-compact-textarea,
    .pos-shop-theme--xanh-la .pos-compact-searchbox__input {
        border-color: #CFE6C7;
    }

    .pos-shop-theme--xanh-la .pos-compact-input:focus,
    .pos-shop-theme--xanh-la .pos-compact-textarea:focus,
    .pos-shop-theme--xanh-la .pos-compact-searchbox__input:focus {
        border-color: #57A05C;
        box-shadow: 0 0 0 3px rgba(87, 160, 92, 0.18);
    }

    /* ── Bảng hàng ────────────────────────────────────────────────────────── */
    .pos-shop-theme--xanh-la .pos-compact-table thead th {
        background: #EAF5E6;
        color: #26582A;
    }

    .pos-shop-theme--xanh-la .pos-compact-table tbody tr:nth-of-type(even) td {
        background: #FAFDF9;
    }

    .pos-shop-theme--xanh-la .pos-compact-table tbody tr:not(.pos-compact-table__empty-row):hover td {
        background: #EDF7EA;
    }

    .pos-shop-theme--xanh-la .pos-compact-table--footer td {
        background: #F1F8EF;
        color: #26582A;
    }

    /* ── Thẻ hoá đơn ──────────────────────────────────────────────────────── */
    .pos-shop-theme--xanh-la .pos-compact-tab {
        border-color: #CFE6C7;
        color: #2F6B33;
    }

    .pos-shop-theme--xanh-la .pos-compact-tab.is-active {
        background: #2F6B33;
        border-color: #2F6B33;
        color: #FFFFFF;
    }

    /* ── Khối tiền và nút chốt ────────────────────────────────────────────── */
    .pos-shop-theme--xanh-la .pos-compact-summary__line--grand {
        background: linear-gradient(135deg, #2F6B33 0%, #57A05C 100%);
    }

    .pos-shop-theme--xanh-la .pos-compact-submit {
        background: #2F6B33;
    }

    .pos-shop-theme--xanh-la .pos-compact-submit:hover {
        background: #275A2A;
    }

    /*
     * Nút "Xác nhận đổi trả" GIỮ NGUYÊN màu cam của bản gốc. Nó cố ý khác nút
     * Thanh toán để nhân viên không bấm nhầm — tô cho đồng bộ là xoá mất chỗ
     * khác nhau duy nhất giữa hai nút.
     */

    .pos-shop-theme--xanh-la .pos-compact-customer-action {
        background: #FFFFFF;
        border-color: #CFE6C7;
        color: #2F6B33;
    }

    .pos-shop-theme--xanh-la .pos-compact-customer-action:hover {
        background: #EDF7EA;
        border-color: #9CCB90;
    }
</style>
