<?php

/**
 * GIAO DIỆN BÁN HÀNG — MÁY TÍNH BẢNG
 *
 * Không phải "bản thu nhỏ của màn PC". Đây là màn hình CHẠM: ngón tay to hơn
 * con trỏ chuột nhiều lần, và nhân viên đứng bán chứ không ngồi.
 *
 * ── BỐN THỨ ĐỔI SO VỚI BẢN MẶC ĐỊNH ────────────────────────────────────────
 *
 * 1. MỌI THỨ BẤM ĐƯỢC ≥ 44px. Đây là mức tối thiểu để ngón tay bấm trúng mà
 *    không phải nhắm. Nút 32px của bản PC trên tablet là bấm ba lần trúng một.
 *
 * 2. Chữ to hơn một bậc (15px). Tablet để trên quầy, mắt xa hơn màn laptop.
 *
 * 3. Hàng trong bảng cao hơn, và giãn cách giữa các dòng rộng ra — chạm nhầm
 *    dòng bên cạnh là sửa số lượng của món khác.
 *
 * 4. Màn hẹp thì GIẤU BỚT CỘT, không thu nhỏ chữ. Ẩn theo data-cell-key nên
 *    luôn đúng cột dù sau này đảo thứ tự cột trong bảng.
 *
 * ── GIỮ NGUYÊN NHƯ MỌI GIAO DIỆN KHÁC ──────────────────────────────────────
 *
 * Mọi selector nằm dưới .pos-shop-theme--tablet. Chỉ đổi NỀN, MÀU, KÍCH THƯỚC —
 * không đụng cách bán, cách tính tiền, cách trừ kho.
 *
 * @package tgs_pos
 */

defined('ABSPATH') || exit;
?>

<style>
    /* ── Khung ngoài: xanh mòng két trên nền xám lạnh ────────────────────── */
    /*
     * BÓ BỀ NGANG VỀ ĐÚNG KHỔ MÁY TÍNH BẢNG — KỂ CẢ KHI MỞ TRÊN MÁY TÍNH.
     *
     * Giao diện này do shop CHỌN, không phải do màn hình quyết định. Mở trên
     * máy tính mà vẫn trải hết 1920px thì không xem thử được, cũng không dò lỗi
     * được trước khi giao máy cho nhân viên.
     *
     * 1024px = tablet nằm ngang. Trên máy tính bảng thật thì con số này không
     * có tác dụng gì, nên hai bên nhìn y hệt nhau.
     */
    .pos-shop-theme--tablet {
        max-width: 1024px;
        margin: 0 auto;
        background:
            radial-gradient(680px 420px at 100% 0%, rgba(13, 148, 136, 0.10), transparent 70%),
            #EEF3F6;
        font-size: 15px;

        /*
         * Khai làm "khung chứa" để luật giấu cột bên dưới đo BỀ NGANG CỦA CHÍNH
         * KHUNG NÀY, không đo bề ngang cửa sổ trình duyệt. Đo cửa sổ thì mở
         * trên máy tính 1920px sẽ không giấu cột nào, trong khi khung thật chỉ
         * rộng 1024px — 13 cột chen nhau, xem thử ra một thứ khác hẳn máy thật.
         */
        container-type: inline-size;
        container-name: pos-tablet;
    }

    /* Trên màn rộng thì viền lại cho ra dáng một chiếc máy, khỏi tưởng vỡ layout */
    @media (min-width: 1280px) {
        .pos-shop-theme--tablet {
            border-left: 1px solid #CBD9DE;
            border-right: 1px solid #CBD9DE;
            box-shadow: 0 0 0 1px rgba(15, 118, 110, 0.06), 0 18px 50px rgba(11, 71, 65, 0.14);
        }
    }

    .pos-shop-theme--tablet .pos-compact-panel {
        background: #FFFFFF;
        border-color: #CBD9DE;
        border-radius: 16px;
        animation: tb-vao 260ms ease-out both;
    }

    /* Vào màn một nhịp rất nhẹ — đủ để thấy các khối tách nhau, không phải hiệu ứng */
    @keyframes tb-vao {
        from { opacity: 0; transform: translateY(4px); }
        to   { opacity: 1; transform: none; }
    }

    /* ── Thanh menu: nút to, bấm bằng ngón cái ───────────────────────────── */
    .pos-shop-theme--tablet .pos-compact-menu__group-toggle {
        min-height: 46px;
        padding-left: 16px;
        padding-right: 16px;
        font-size: 15px;
        background: #0F766E;
        border-color: #0F766E;
        color: #FFFFFF;
    }

    .pos-shop-theme--tablet .pos-compact-menu__group.is-open .pos-compact-menu__group-toggle {
        background: #115E59;
        border-color: #115E59;
    }

    .pos-shop-theme--tablet .pos-compact-menu__btn--child {
        min-height: 44px;
        font-size: 15px;
        background: #F0FAF8;
        border-color: #B7E0DA;
        color: #0F5F59;
    }

    .pos-shop-theme--tablet .pos-compact-menu__btn--promoted {
        min-height: 46px;
        padding-left: 16px;
        padding-right: 16px;
        background: #F0FAF8;
        border-color: #B7E0DA;
        color: #0F5F59;
    }

    /*
     * Xóa giỏ giữ kiểu trung tính của bản gốc — hành động phá hoại thì không tô
     * cùng tông với phần còn lại. Chỉ nới cho đủ to để bấm.
     */
    .pos-shop-theme--tablet .pos-compact-menu__btn--danger {
        min-height: 46px;
        background: #FFFFFF;
        border-color: #E5E7EB;
        color: #6B7280;
    }

    .pos-shop-theme--tablet .pos-compact-menu__btn--danger:hover {
        background: #FEF2F2;
        border-color: #FCA5A5;
        color: #B91C1C;
    }

    .pos-shop-theme--tablet .pos-compact-account {
        min-height: 46px;
        border-color: #CBD9DE;
    }

    .pos-shop-theme--tablet .pos-compact-account__avatar {
        background: #0F766E;
    }

    /* ── Ô nhập: cao hơn, chữ to hơn ─────────────────────────────────────── */
    .pos-shop-theme--tablet .pos-compact-field__label {
        font-size: 12px;
        color: #0F5F59;
    }

    .pos-shop-theme--tablet .pos-compact-input,
    .pos-shop-theme--tablet .pos-compact-textarea,
    .pos-shop-theme--tablet .pos-compact-searchbox__input {
        min-height: 46px;
        font-size: 15px;
        border-color: #CBD9DE;
        border-radius: 12px;
    }

    .pos-shop-theme--tablet .pos-compact-input:focus,
    .pos-shop-theme--tablet .pos-compact-textarea:focus,
    .pos-shop-theme--tablet .pos-compact-searchbox__input:focus {
        border-color: #0F766E;
        box-shadow: 0 0 0 3px rgba(15, 118, 110, 0.18);
    }

    /* Ô tìm sản phẩm là ô gõ nhiều nhất — cho to hơn hẳn phần còn lại */
    .pos-shop-theme--tablet .pos-compact-searchbox__input {
        min-height: 52px;
        font-size: 16px;
    }

    /* ── Bảng hàng: hàng cao, chạm không nhầm dòng ───────────────────────── */
    .pos-shop-theme--tablet .pos-compact-table thead th {
        background: #E7F1F0;
        color: #0B4741;
        font-size: 13.5px;
        padding-top: 12px;
        padding-bottom: 12px;
    }

    .pos-shop-theme--tablet .pos-compact-table tbody td {
        padding-top: 12px;
        padding-bottom: 12px;
        font-size: 15px;
    }

    .pos-shop-theme--tablet .pos-compact-table tbody tr:nth-of-type(even) td {
        background: #F7FAFB;
    }

    .pos-shop-theme--tablet .pos-compact-table tbody tr:not(.pos-compact-table__empty-row):hover td {
        background: #E7F1F0;
    }

    /* Ô số lượng: hai nút +/- là chỗ chạm nhiều nhất trong cả màn hình */
    .pos-shop-theme--tablet .pos-compact-qty-cell button,
    .pos-shop-theme--tablet .pos-compact-qty-cell input {
        min-width: 44px;
        min-height: 44px;
        font-size: 15px;
    }

    .pos-shop-theme--tablet .pos-compact-table--footer td {
        background: #E7F1F0;
        color: #0B4741;
        font-size: 15px;
        padding-top: 12px;
        padding-bottom: 12px;
    }

    /* ── Thẻ hoá đơn ─────────────────────────────────────────────────────── */
    .pos-shop-theme--tablet .pos-compact-tab {
        min-height: 44px;
        padding-left: 18px;
        padding-right: 18px;
        font-size: 15px;
        border-color: #CBD9DE;
        color: #0F5F59;
    }

    .pos-shop-theme--tablet .pos-compact-tab.is-active {
        background: #0F766E;
        border-color: #0F766E;
        color: #FFFFFF;
    }

    /* ── Khối tiền và nút chốt ───────────────────────────────────────────── */
    .pos-shop-theme--tablet .pos-compact-summary__line--grand {
        background: linear-gradient(135deg, #0F766E 0%, #14B8A6 100%);
        box-shadow: 0 4px 14px rgba(15, 118, 110, 0.3);
        padding-top: 10px;
        padding-bottom: 11px;
    }

    .pos-shop-theme--tablet .pos-compact-summary__line--grand strong {
        font-size: 30px;
    }

    /* Nút chốt đơn: to nhất màn hình, không bao giờ phải nhắm mới bấm trúng */
    .pos-shop-theme--tablet .pos-compact-submit {
        min-height: 64px;
        font-size: 20px;
        border-radius: 14px;
    }

    .pos-shop-theme--tablet .pos-compact-customer-action {
        min-height: 46px;
        font-size: 15px;
        background: #F0FAF8;
        border-color: #B7E0DA;
        color: #0F5F59;
    }

    /*
     * Nút "Xác nhận đổi trả" GIỮ NGUYÊN màu cam của bản gốc. Nó cố ý khác nút
     * Thanh toán để nhân viên không bấm nhầm.
     */

    /* =========================================================
     * KHUNG HẸP DẦN — GIẤU CỘT, KHÔNG THU NHỎ CHỮ
     *
     * Đo bằng @container (bề ngang của chính khung POS) chứ không @media (bề
     * ngang cửa sổ): khung đã bó ở 1024px nên hai con số đó khác nhau hẳn khi
     * mở trên máy tính.
     *
     * Ẩn theo data-cell-key/data-column-key chứ không theo thứ tự cột: đảo cột
     * trong bảng sau này thì luật ẩn vẫn trúng đúng cột.
     *
     * Thứ tự hi sinh, ít quan trọng bỏ trước:
     *   940px : SL tồn, HSD      (tra được ở chỗ khác)
     *   820px : Thuế, CK(%)      (còn CK bằng tiền là đủ đọc)
     *   700px : STT, Ghi chú     (chỉ còn: mã, tên, SL, ĐVT, giá, CK, tiền)
     *
     * Trình duyệt quá cũ không hiểu @container thì không giấu cột nào — bảng
     * chật hơn nhưng vẫn bán được, không vỡ.
     * ======================================================= */

    @container pos-tablet (max-width: 940px) {

        .pos-shop-theme--tablet .pos-compact-table th[data-column-key="stock"],
        .pos-shop-theme--tablet .pos-compact-table td[data-cell-key="stock"],
        .pos-shop-theme--tablet .pos-compact-table th[data-column-key="expiry"],
        .pos-shop-theme--tablet .pos-compact-table td[data-cell-key="expiry"] {
            display: none;
        }
    }

    @container pos-tablet (max-width: 820px) {

        .pos-shop-theme--tablet .pos-compact-table th[data-column-key="tax"],
        .pos-shop-theme--tablet .pos-compact-table td[data-cell-key="tax"],
        .pos-shop-theme--tablet .pos-compact-table th[data-column-key="discount_percent"],
        .pos-shop-theme--tablet .pos-compact-table td[data-cell-key="discount_percent"] {
            display: none;
        }

        /* Đầu trang xếp dọc: logo + tên shop nằm trên, phần còn lại xuống dưới */
        .pos-shop-theme--tablet .pos-compact-panel--header {
            grid-template-columns: 1fr;
        }

        .pos-shop-theme--tablet .pos-compact-meta-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }

        .pos-shop-theme--tablet .pos-compact-summary__line--grand strong {
            font-size: 26px;
        }
    }

    @container pos-tablet (max-width: 700px) {

        .pos-shop-theme--tablet .pos-compact-table th[data-column-key="stt"],
        .pos-shop-theme--tablet .pos-compact-table td[data-cell-key="stt"],
        .pos-shop-theme--tablet .pos-compact-table th[data-column-key="note"],
        .pos-shop-theme--tablet .pos-compact-table td[data-cell-key="note"] {
            display: none;
        }

        /* Còn ít cột thì tên hàng ăn hết phần trống, khỏi cắt cụt */
        .pos-shop-theme--tablet .pos-compact-table td[data-cell-key="name"] {
            white-space: normal;
        }
    }

    /* Người đã tắt hiệu ứng: bỏ nhịp vào màn, giữ nguyên mọi thứ khác */
    @media (prefers-reduced-motion: reduce) {
        .pos-shop-theme--tablet .pos-compact-panel {
            animation: none !important;
        }
    }
</style>
