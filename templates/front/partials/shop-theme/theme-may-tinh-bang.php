<?php

/**
 * GIAO DIỆN BÁN HÀNG — MÁY TÍNH BẢNG
 * =============================================================================
 *
 * ĐÂY LÀ BẢN ĐIỆN THOẠI NỚI RỘNG RA, KHÔNG PHẢI MỘT BỘ CSS KHÁC.
 *
 * Bản trước là bản PC phóng to: nút to hơn, chữ lớn hơn, còn cách bày vẫn là
 * bảng 13 cột. Mỗi lần đụng vào lại lòi ra một lỗi bày biện, mà bản điện thoại
 * thì đã đi qua rất nhiều vòng chỉnh trên máy thật — bảng hàng thành thẻ, dải
 * tiền ghim đáy màn, ô tìm khách ngay trong dải, nút xoá dòng đủ khổ chạm.
 *
 * Nên bản này nạp thẳng bản điện thoại rồi chỉ chỉnh phần khác đi:
 *
 *   1. include theme-dien-thoai.php  → toàn bộ cách bày đã chỉnh xong
 *   2. khối CSS bên dưới             → nới cho hợp màn rộng
 *
 * Khung mang CẢ HAI class (xem TGS_POS_Shop_Theme::themes):
 *
 *      pos-shop-theme--mobile   → luật của bản điện thoại ăn vào đây
 *      pos-shop-theme--tablet   → phần nới rộng, viết trong file này
 *
 * Sửa cách bày thì sửa bên bản điện thoại, cả hai máy cùng theo. Chép hẳn một
 * bộ CSS thứ hai thì sớm muộn hai máy cũng hiện hai kiểu khác nhau.
 *
 * ── KHÁC BẢN ĐIỆN THOẠI Ở ĐÂU ──────────────────────────────────────────────
 *
 *   • Khung trải hết bề ngang (tối đa 1024px) thay vì bó 480px
 *   • Thẻ hàng trong giỏ xếp HAI cột — màn rộng nhìn được nhiều dòng hơn
 *   • Dải tiền ghim đáy bày ngang: ô nhập một hàng, tổng tiền và nút một hàng
 *   • Chữ và ảnh sản phẩm lớn hơn một bậc; máy để trên quầy, mắt xa hơn
 *
 * @package tgs_pos
 */

defined('ABSPATH') || exit;

/*
 * Nạp bản điện thoại trước. Thứ tự quan trọng: luật ở file này phải đứng SAU
 * để đè được luật cùng độ mạnh của bản kia.
 */
require __DIR__ . '/theme-dien-thoai.php';
?>

<style>
    /* =========================================================
     * 1. KHUNG — TRẢI HẾT BỀ NGANG
     *
     * Bản điện thoại bó khung ở 480px và canh giữa: đúng cho màn 390px, nhưng
     * trên máy tính bảng 1024px thì thành một cột hẹp giữa màn, hai bên bỏ
     * trống hơn nửa màn hình.
     *
     * 1024px = máy tính bảng nằm ngang. Trên máy thật con số này không cắt gì
     * cả; nó chỉ có tác dụng khi mở xem thử trên máy tính màn rộng, để còn dò
     * lỗi trước khi giao máy cho nhân viên.
     * ======================================================= */

    .pos-shop-theme--tablet {
        max-width: 1024px;
        padding: 12px 12px 0;
        font-size: 15px;

        /*
         * Dải tiền bên dưới thấp hơn bản điện thoại (ô nhập dồn được vào một
         * hàng), nên chỗ chừa ở cuối trang cũng rút lại theo.
         */
        --m-pay-h: 208px;
    }

    /*
     * Máy tính bảng CHÍNH LÀ cái máy, không cần vẽ thêm viền cho ra dáng máy.
     * Bản điện thoại vẽ viền hai bên từ 768px trở lên để lúc xem thử trên máy
     * tính không tưởng là vỡ layout — ở đây thì thừa.
     */
    @media (min-width: 768px) {
        .pos-shop-theme--tablet {
            border-left: 0;
            border-right: 0;
            box-shadow: none;
        }
    }

    /* =========================================================
     * 2. GIỎ HÀNG — THẺ XẾP HAI CỘT
     *
     * Màn rộng gấp đôi thì nhìn được gấp đôi số dòng mà không phải cuộn. Mỗi
     * thẻ vẫn y nguyên cách bày của bản điện thoại, chỉ là hai thẻ một hàng.
     * ======================================================= */

    .pos-shop-theme--tablet #pos-compact-cart-table tbody {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 10px;
        padding: 0 10px 10px;
    }

    .pos-shop-theme--tablet #pos-compact-cart-table tbody tr {
        margin: 0;
    }

    /* Dòng "chưa có sản phẩm" trải cả hai cột, không nép vào nửa trái */
    .pos-shop-theme--tablet #pos-compact-cart-table tbody tr.pos-compact-table__empty-row {
        grid-column: 1 / -1;
    }

    /* Chữ và ảnh lớn hơn một bậc: máy để trên quầy, mắt xa hơn màn điện thoại */
    .pos-shop-theme--tablet #pos-compact-cart-table tbody td[data-cell-key="name"] {
        font-size: 15px;
    }

    .pos-shop-theme--tablet .pos-cart-thumb,
    .pos-shop-theme--tablet .pos-search-thumb {
        flex: 0 0 60px;
        width: 60px;
        height: 60px;
    }

    /* Ba dòng chữ dưới ảnh lùi vào cho thẳng hàng với khổ ảnh mới */
    .pos-shop-theme--tablet .pos-compact-table--search tbody td[data-search-key="sku"],
    .pos-shop-theme--tablet .pos-compact-table--search tbody td[data-search-key="unit"] {
        padding-left: 70px;
    }

    /* =========================================================
     * 3. DẢI TIỀN GHIM ĐÁY — BÀY NGANG
     *
     *     [Khuyến mãi]                                    [Thu gọn]
     *     [👤 khách hàng ] [Tiền mặt ▾] [Tiền hàng] [Chiết khấu]
     *     [ TỔNG THANH TOÁN      ] [      THANH TOÁN       ]
     *
     * Bản điện thoại xếp năm hàng vì bề ngang chỉ có 480px. Ở đây bốn ô nhập
     * và hai con số dồn được vào một hàng, dải thấp đi gần một phần ba — phần
     * đó trả lại cho giỏ hàng.
     * ======================================================= */

    .pos-shop-theme--tablet .pos-compact-summary__totals {
        width: min(1024px, 100%);
        gap: 8px;
        padding: 10px 12px;
    }

    .pos-shop-theme--tablet .pos-compact-summary__totals .customer-search-container {
        flex: 1 1 36%;
    }

    .pos-shop-theme--tablet .pos-compact-summary__totals .pos-compact-field--payment {
        flex: 1 1 24%;
    }

    .pos-shop-theme--tablet .pos-compact-summary__totals .pos-pay-detail {
        flex: 1 1 16%;
        font-size: 13px;
    }

    .pos-shop-theme--tablet .pos-compact-summary__totals .pos-pay-detail strong {
        font-size: 15px;
    }

    /* Tổng tiền và nút chốt đơn chia nhau hàng cuối */
    .pos-shop-theme--tablet .pos-compact-summary__line--grand {
        flex: 1 1 56%;
        padding: 8px 14px 9px;
    }

    .pos-shop-theme--tablet .pos-compact-summary__line--grand strong {
        font-size: 28px;
    }

    .pos-shop-theme--tablet .pos-compact-submit {
        flex: 1 1 40%;
        min-height: 68px;
        font-size: 23px;
    }

    /* Dải đối trừ là mấy con số phải đọc kỹ — giữ nguyên một hàng riêng */
    .pos-shop-theme--tablet .pos-compact-summary__totals .pos-offset-strip {
        flex: 1 1 100%;
    }

    /* =========================================================
     * 4. PHẦN ĐẦU TRANG VÀ MENU
     * ======================================================= */

    /* Khối gập: cao hơn cho dễ chạm, chữ lớn hơn */
    .pos-shop-theme--tablet .pos-m-fold__head {
        min-height: 50px;
    }

    .pos-shop-theme--tablet .pos-m-fold__label {
        font-size: 14.5px;
    }

    /* Menu ba cột: tên nhóm dài, hai cột thì chữ bị cắt */
    .pos-shop-theme--tablet .pos-compact-menu {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }

    /* Ô thông tin phiếu và thông tin khách: ba cột thay vì một */
    .pos-shop-theme--tablet .pos-compact-meta-grid,
    .pos-shop-theme--tablet .pos-compact-customer__details {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }

    /* Ô tìm sản phẩm: việc chính của cả màn, cho cao hơn nữa */
    .pos-shop-theme--tablet .pos-compact-searchbox__input {
        min-height: 56px;
        font-size: 17px;
    }

    /* =========================================================
     * 5. HỘP THOẠI
     *
     * Bản điện thoại cho hộp thoại chiếm trọn màn (480px, không bo góc) vì màn
     * bé thì nửa vời chỉ tổ chật. Màn rộng thì trả nó về dạng hộp thoại thật,
     * đứng giữa, có bo góc — phần màn còn lại vẫn thấy được giỏ hàng.
     * ======================================================= */

    body.pos-theme-tablet .pos-compact-promo-modal .pos-compact-search-modal__dialog {
        max-width: 780px;
        height: auto;
        max-height: 88vh;
        border-radius: 16px;
    }

    /* Thẻ khuyến mãi cũng xếp hai cột cho đỡ phải cuộn */
    body.pos-theme-tablet .pos-compact-promo-modal .pos-compact-table--promo tbody {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 8px;
        padding: 8px;
    }

    body.pos-theme-tablet .pos-compact-promo-modal .pos-compact-table--promo tbody tr {
        border: 1px solid #E4E7EC;
        border-radius: 12px;
    }

    /* Dòng báo rỗng trải cả hai cột */
    body.pos-theme-tablet .pos-compact-promo-modal .pos-compact-table--promo tbody tr:has(td.pos-compact-table__empty) {
        grid-column: 1 / -1;
        border: 0;
    }
</style>
