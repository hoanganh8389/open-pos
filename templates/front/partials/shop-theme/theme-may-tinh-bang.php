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
         * TÔNG XANH MÒNG KÉT — CHẤT RIÊNG CỦA MÁY TÍNH BẢNG.
         *
         * Cả bản này lấy màu từ mấy biến của bản điện thoại, nên chỉ cần khai
         * lại đúng bốn biến là toàn bộ màn đổi tông: dòng tổng tiền, viền ô
         * đang gõ, nền khối gập, thẻ hoá đơn đang mở… không phải sửa từng chỗ.
         *
         * Để nguyên tông tím của bản điện thoại thì hai máy nhìn y hệt nhau,
         * nhân viên đứng quầy không phân biệt được mình đang ở máy nào.
         */
        --m-accent: #0F766E;
        --m-accent-dark: #0B5D57;
        --m-accent-soft: #E3EFEE;
        --m-bg: #EDF3F4;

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

    .pos-shop-theme--tablet .pos-compact-summary__totals .pos-pay-detail {
        font-size: 13px;
    }

    .pos-shop-theme--tablet .pos-compact-summary__totals .pos-pay-detail strong {
        font-size: 15px;
    }

    .pos-shop-theme--tablet .pos-compact-summary__line--grand {
        padding: 8px 14px 9px;
    }

    .pos-shop-theme--tablet .pos-compact-summary__line--grand strong {
        font-size: 28px;
    }

    .pos-shop-theme--tablet .pos-compact-submit {
        min-height: 68px;
        font-size: 23px;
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
     * 4b. HÀNG TRÊN — Ô TÌM TRƯỚC, THÔNG TIN PHIẾU MỞ SẴN, MENU XUỐNG DƯỚI
     *
     * Trên điện thoại thứ tự là: menu → ô tìm → thông tin phiếu (gập). Màn rộng
     * thì đảo lại cho hợp việc:
     *
     *     [ TÌM SẢN PHẨM .................................... ]
     *     [ Số phiếu | Ngày xuất | Ca làm việc | Nguồn bán ]   ← mở sẵn
     *     [ Menu chức năng ▾ ]
     *
     * Ô tìm là việc làm liên tục nên lên trên cùng; thông tin phiếu bày ba cột
     * vừa một hàng nên không gập nữa (xem $mo_san_tren_tablet ở layout); menu
     * thỉnh thoảng mới mở thì xuống dưới.
     * ======================================================= */

    .pos-shop-theme--tablet .pos-compact-header-main {
        display: flex;
        flex-direction: column;
        gap: 8px;
    }

    .pos-shop-theme--tablet .pos-compact-header-main > .pos-compact-toolbar {
        order: 1;
    }

    .pos-shop-theme--tablet .pos-compact-header-main > .pos-m-fold {
        order: 2;
    }

    /* Khối mở sẵn: không có mũi tên, tên khối thành một dòng nhãn nhỏ */
    .pos-shop-theme--tablet .pos-m-fold--mo .pos-m-fold__head {
        min-height: 0;
        padding: 8px 12px 0;
        cursor: default;
    }

    .pos-shop-theme--tablet .pos-m-fold--mo .pos-m-fold__head::after {
        display: none;
    }

    .pos-shop-theme--tablet .pos-m-fold--mo .pos-m-fold__label {
        font-size: 11px;
        font-weight: 700;
        color: var(--m-muted);
        text-transform: uppercase;
        letter-spacing: 0.05em;
    }

    .pos-shop-theme--tablet .pos-m-fold--mo .pos-m-fold__body {
        border-top: 0;
    }

    /* =========================================================
     * 4c. DẢI TIỀN — ĐẶT CỨNG TỪNG Ô, KHÔNG ĐỂ TỰ XÔ NHAU
     *
     *     [Khuyến mãi]                                   [Thu gọn]
     *     [ 👤 SĐT khách ] [Tiền mặt ▾] [Tiền hàng] [Chiết khấu]
     *     [ TỔNG THANH TOÁN        ] [     THANH TOÁN     ]
     *
     * Bản điện thoại xếp bằng flex và để các ô tự xuống dòng — trên khổ 480px
     * thì luôn đúng vì ô nào cũng gần trọn hàng. Màn 1024px thì mỗi ô một bề
     * ngang khác nhau, tự xô nhau ra thành sáu ô nằm lộn xộn hai hàng. Lưới 12
     * cột thì ô nào ở đâu là do mình đặt.
     * ======================================================= */

    .pos-shop-theme--tablet .pos-compact-summary__totals {
        display: grid;
        grid-template-columns: repeat(12, minmax(0, 1fr));
        align-items: center;
        gap: 8px 10px;
    }

    .pos-shop-theme--tablet .pos-compact-summary__totals > .pos-compact-menu__btn {
        grid-column: 1 / 4;
        grid-row: 1;
    }

    .pos-shop-theme--tablet .pos-compact-summary__totals .pos-pay-tools {
        grid-column: 10 / -1;
        grid-row: 1;
    }

    /*
     * Ô SĐT khách rộng nhất hàng: nhân viên gõ số điện thoại ở đây, mà số điện
     * thoại thì phải đọc lại được cả dãy để đối chiếu với khách.
     */
    .pos-shop-theme--tablet .pos-compact-summary__totals .customer-search-container {
        grid-column: 1 / 6;
        grid-row: 2;
    }

    .pos-shop-theme--tablet .pos-compact-summary__totals .pos-compact-field--payment {
        grid-column: 6 / 9;
        grid-row: 2;
    }

    /*
     * Hai dòng tiền là hai thẻ giống hệt nhau nên phải đếm theo thứ tự thẻ mới
     * tách được: thẻ div thứ 4 là "Tiền hàng", thứ 5 là "Chiết khấu" (trước
     * chúng là ô tìm khách, ô Hình thức TT và cụm nút Thu gọn).
     */
    .pos-shop-theme--tablet .pos-compact-summary__totals .pos-pay-detail:nth-of-type(4) {
        grid-column: 9 / 11;
        grid-row: 2;
    }

    .pos-shop-theme--tablet .pos-compact-summary__totals .pos-pay-detail:nth-of-type(5) {
        grid-column: 11 / -1;
        grid-row: 2;
    }

    .pos-shop-theme--tablet .pos-compact-summary__line--grand {
        grid-column: 1 / 8;
        grid-row: 3;
    }

    .pos-shop-theme--tablet .pos-compact-submit {
        grid-column: 8 / -1;
        grid-row: 3;
    }

    .pos-shop-theme--tablet .pos-compact-summary__totals .pos-offset-strip {
        grid-column: 1 / -1;
        grid-row: 4;
    }

    /* =========================================================
     * 4d. MÁY TÍNH BẢNG DỰNG ĐỨNG — VỀ LẠI MỘT CỘT
     *
     * Hai cột chỉ đáng khi mỗi cột còn đủ chỗ cho một thẻ hàng đọc được. iPad
     * dựng đứng rộng 820px: chia đôi còn ~390px một cột, hẹp hơn cả màn điện
     * thoại — tên hàng gãy làm ba dòng ("Bimbos / 1 400g"), nhãn khuyến mãi
     * chen vào giữa. Dưới 900px thì một cột vẫn hơn.
     * ======================================================= */

    @media (max-width: 899px) {

        .pos-shop-theme--tablet #pos-compact-cart-table tbody,
        body.pos-theme-tablet .pos-compact-promo-modal .pos-compact-table--promo tbody {
            grid-template-columns: minmax(0, 1fr);
        }

        /* Dải tiền cũng vậy: 12 cột trên khổ hẹp thì mỗi ô còn hơn 60px */
        .pos-shop-theme--tablet .pos-compact-summary__totals .customer-search-container {
            grid-column: 1 / 7;
        }

        .pos-shop-theme--tablet .pos-compact-summary__totals .pos-compact-field--payment {
            grid-column: 7 / -1;
        }

        .pos-shop-theme--tablet .pos-compact-summary__totals .pos-pay-detail:nth-of-type(4) {
            grid-column: 1 / 7;
            grid-row: 3;
        }

        .pos-shop-theme--tablet .pos-compact-summary__totals .pos-pay-detail:nth-of-type(5) {
            grid-column: 7 / -1;
            grid-row: 3;
        }

        .pos-shop-theme--tablet .pos-compact-summary__line--grand {
            grid-row: 4;
        }

        .pos-shop-theme--tablet .pos-compact-submit {
            grid-row: 4;
        }

        .pos-shop-theme--tablet .pos-compact-summary__totals .pos-offset-strip {
            grid-row: 5;
        }
    }

    /* =========================================================
     * 4e. MÀU — ĐỦ ĐỂ PHÂN BIỆT KHỐI, KHÔNG THÀNH SẶC SỠ
     *
     * Cả màn đang là thẻ trắng trên nền xám: đúng nhưng nhạt, nhìn lâu không
     * biết khối nào là khối nào. Thêm đúng vài chỗ có màu, toàn bộ lấy từ biến
     * tông của bản này nên không lệch nhau.
     * ======================================================= */

    .pos-shop-theme--tablet .pos-compact-panel {
        border-color: #CBD9DE;
    }

    /* Khối thông tin phiếu (mở sẵn): nền tông nhạt, tách khỏi thẻ trắng bên trên */
    .pos-shop-theme--tablet .pos-m-fold--mo {
        background: var(--m-accent-soft);
        border-color: #BFDCD8;
    }

    /* Nhãn của từng ô: xanh thẫm thay vì xám, đọc ra là nhãn chứ không phải dữ liệu */
    .pos-shop-theme--tablet .pos-compact-field__label {
        color: #0F5F59;
    }

    /* Hàng tiêu đề của bảng gợi ý và thẻ hoá đơn đang mở: cùng một tông */
    .pos-shop-theme--tablet .pos-compact-tab {
        border-color: #CBD9DE;
    }

    /* =========================================================
     * 5. HỘP THOẠI
     *
     * Bản điện thoại cho hộp thoại chiếm trọn màn (480px, không bo góc) vì màn
     * bé thì nửa vời chỉ tổ chật. Màn rộng thì trả nó về dạng hộp thoại thật,
     * đứng giữa, có bo góc — phần màn còn lại vẫn thấy được giỏ hàng.
     * ======================================================= */

    /*
     * HÀNG NÚT PHẢI LUÔN THẤY.
     *
     * Bản điện thoại cho hộp thoại cao đúng 100% màn, và bên trong bản gốc đã
     * xếp sẵn: vùng bảng co giãn, hàng nút bám đáy. Đổi sang cao "theo nội
     * dung" mà quên xếp lại thì vùng bảng cứ dài ra theo số dòng khuyến mãi,
     * đẩy hàng nút xuống dưới mép hộp — hộp cắt mất, nhìn ra là một danh sách
     * dài không có nút nào để bấm, đúng ảnh chụp.
     *
     * Nên khai lại tường minh: hộp là cột dọc, vùng bảng là phần co giãn và tự
     * cuộn, hàng nút không co.
     */
    body.pos-theme-tablet .pos-compact-promo-modal .pos-compact-search-modal__dialog {
        display: flex;
        flex-direction: column;
        max-width: 780px;
        height: auto;
        max-height: 88vh;
        border-radius: 16px;
    }

    /*
     * Phan co gian la __body (khoi boc ca dai thong bao, o loc va bang), khong
     * phai rieng bang. Dat nham vao bang thi dai thong bao "Da ap dung gia
     * khuyen mai" van day duoc hang nut xuong duoi mep hop.
     */
    body.pos-theme-tablet .pos-compact-promo-modal .pos-compact-search-modal__body {
        flex: 1 1 auto;
        min-height: 0;
        overflow-y: auto;
    }

    body.pos-theme-tablet .pos-compact-promo-modal .pos-compact-search-modal__header,
    body.pos-theme-tablet .pos-compact-promo-modal .pos-compact-search-modal__footer {
        flex: 0 0 auto;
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
