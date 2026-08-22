<?php

/**
 * GIAO DIỆN BÁN HÀNG — ĐIỆN THOẠI
 *
 * ── NGUYÊN TẮC: MÀN HÌNH LÀ CỦA GIỎ HÀNG ───────────────────────────────────
 *
 * Màn điện thoại cao chưa tới 700px. Bản PC bày sẵn ra hết: 6 nhóm menu, 5 ô
 * thông tin phiếu, 6 ô thông tin khách — cộng lại chiếm gần trọn màn, đẩy giỏ
 * hàng xuống đáy. Mà nhân viên nhìn giỏ suốt ca, còn mấy khối kia mở ra dùng
 * vài giây rồi thôi.
 *
 * Nên chia làm hai loại:
 *
 *   LUÔN THẤY  — ô tìm sản phẩm, giỏ hàng, tổng tiền, nút Thanh toán, ô khách.
 *   GẬP LẠI    — menu chức năng, thông tin phiếu, thông tin khách chi tiết.
 *
 * Ba khối gập dùng thẻ <details> in từ pos-layout-tailwind.php và CHỈ in cho
 * giao diện này (xem $tgs_fold_open ở đó). Không thêm một dòng JS nào — thẻ HTML
 * tự đóng mở, bấm được cả khi JS chưa kịp chạy.
 *
 * ── VÌ SAO PHẢI TỰ KHAI LẠI TỪNG MẢNH BỐ CỤC ───────────────────────────────
 *
 * Các luật thu gọn sẵn có của POS nằm trong @media (max-width: 767px) — đo BỀ
 * NGANG CỬA SỔ. Giao diện này do shop CHỌN chứ không do màn hình quyết định, và
 * còn phải xem thử được trên máy tính, nên khung tự bó về 480px và mọi luật bày
 * lại ở đây KHÔNG bọc @media.
 *
 * ── GIỮ NGUYÊN NHƯ MỌI GIAO DIỆN KHÁC ──────────────────────────────────────
 *
 * Mọi selector nằm dưới .pos-shop-theme--mobile. Chỉ đổi cách BÀY, không đụng
 * cách bán, cách tính tiền, cách trừ kho.
 *
 * @package tgs_pos
 */

defined('ABSPATH') || exit;
?>

<style>
    /* =========================================================
     * 1. KHUNG
     * ======================================================= */

    /*
     * BẢNG MÀU KHAI MỘT CHỖ.
     *
     * Bản đầu mỗi khối tự chọn màu: mã hàng tím, thành tiền tím, thẻ hoá đơn
     * tím, nút "Toàn cảnh" xanh dương, nhãn ô nhập tím nhạt… bốn năm tông cùng
     * tranh nhau, nhìn rối mà không chỗ nào nổi lên.
     *
     * Nay còn ĐÚNG MỘT màu nhấn (tím #4F46E5), và chỉ dùng cho bốn chỗ: thẻ hoá
     * đơn đang mở, mã hàng, thành tiền, nút Thanh toán. Mọi thứ còn lại là mực
     * đen, xám phụ và nét kẻ.
     */
    .pos-shop-theme--mobile {
        --m-bg: #E9ECF3;
        --m-surface: #FFFFFF;
        /*
         * Nét kẻ đậm hơn hẳn bản đầu (#EAECF0 → #D0D5DD).
         *
         * Điện thoại cầm tay, ngoài sáng: nét kẻ quá nhạt là các khối dính vào
         * nhau thành một mảng trắng, không biết đâu là ranh giới giữa giỏ hàng
         * và khối khách hàng.
         */
        --m-line: #D0D5DD;
        --m-line-soft: #E4E7EC;
        --m-ink: #101828;
        --m-muted: #475467;
        /*
         * Ô NHẬP CÓ NỀN RIÊNG, KHÔNG TRẮNG NHƯ THẺ.
         *
         * Bản đầu thẻ trắng, ô nhập cũng trắng, nút cũng trắng — cả màn hình
         * một màu, phân biệt được với nhau chỉ nhờ mấy nét kẻ mảnh. Nhìn vào
         * không biết chỗ nào gõ được, chỗ nào bấm được.
         *
         * Nay chia ba tầng rõ ràng:
         *   nền trang  xám đậm   (--m-bg)
         *   thẻ        trắng     (--m-surface)
         *   ô nhập     xám nhạt  (--m-field)  ← lõm xuống so với thẻ
         */
        --m-field: #F1F3F7;
        --m-accent: #4F46E5;
        /* Bậc đậm của CHÍNH màu nhấn — dùng cho trạng thái đang mở / đang bấm */
        --m-accent-dark: #4338CA;
        --m-accent-soft: #EEF0FF;
        /*
         * Chiều cao dải tiền ghim đáy màn. Khung chừa đúng chừng này ở dưới
         * cùng, nếu không thì phần cuối nội dung nằm khuất sau dải, cuộn hết cỡ
         * cũng không đọc được.
         */
        --m-pay-h: 252px;

        max-width: 480px;
        margin: 0 auto;
        padding: 8px 8px 0;
        /*
         * KHÔNG BỊ KÉO CAO BẰNG KHUNG CHA.
         *
         * Khung POS là con của một khối flex cao 98vh. Mặc định flex kéo con
         * cao bằng cha, nên dù đặt height: auto thì khung vẫn bị chốt ở 98vh:
         * phần nội dung dài hơn tràn ra NGOÀI hộp, và cái padding-bottom chừa
         * chỗ cho dải tiền nằm lại ở mốc 98vh — tức là nằm giữa nội dung, không
         * còn tác dụng gì. Đó là lý do cuộn tới cuối vẫn không thấy khối khách
         * hàng: nó bị dải tiền che, mà không cuộn thêm được nữa.
         */
        align-self: flex-start;
        /*
         * Cao theo nội dung, cho tràn ra ngoài để CẢ TRANG cuộn như một trang
         * web trên điện thoại. Bản gốc khoá height:100% + overflow:hidden cho
         * màn rộng (mỗi vùng tự cuộn bên trong), để nguyên thì phần dưới bị cắt.
         */
        height: auto;
        min-height: 100%;
        overflow: visible;
        font-size: 14px;
        /*
         * Nền xám rất nhạt, phẳng. Bản đầu để một vệt tím lớn ở góc — nền càng
         * đậm màu thì mấy tấm thẻ trắng bên trên càng chìm, mà thẻ mới là chỗ
         * có chữ.
         */
        background: var(--m-bg);
    }

    /*
     * Chỗ trống cuối trang, chừa đúng bằng chiều cao dải tiền.
     *
     * Làm bằng một phần tử thật chứ không bằng padding của khung: phần tử nằm
     * TRONG luồng nội dung nên cuộn tới nó là cuộn qua được dải tiền, bất kể
     * khung có bị flex kéo cao hay không.
     */
    .pos-shop-theme--mobile .pos-compact-shell__grid::after {
        content: "";
        display: block;
        height: var(--m-pay-h);
    }

    /* Màn rộng: viền hai bên cho ra dáng một chiếc máy, khỏi tưởng vỡ layout */
    @media (min-width: 768px) {
        .pos-shop-theme--mobile {
            border-left: 1px solid #DCDCF0;
            border-right: 1px solid #DCDCF0;
            box-shadow: 0 0 0 1px rgba(79, 70, 229, 0.06), 0 18px 50px rgba(49, 46, 129, 0.14);
        }
    }

    .pos-shop-theme--mobile .pos-compact-shell__grid {
        grid-template-rows: auto auto auto;
        gap: 8px;
        height: auto;
    }

    .pos-shop-theme--mobile .pos-compact-panel {
        background: var(--m-surface);
        border-color: var(--m-line);
        border-radius: 12px;
        box-shadow: 0 1px 3px rgba(16, 24, 40, 0.10);
    }

    /* =========================================================
     * 2. KHỐI GẬP — xương sống của giao diện này
     *
     * Một hàng cao 44px: nhãn bên trái, gợi ý mờ + mũi tên bên phải. Mở ra thì
     * nền nhãn đổi màu và mũi tên quay xuống, để biết đang mở khối nào.
     * ======================================================= */

    /*
     * Khối gập là thứ để BẤM, nên để nền trắng như thẻ và có viền rõ — khác
     * hẳn ô nhập (nền xám, lõm xuống). Nhìn là phân được: xám thì gõ, trắng có
     * mũi tên thì bấm.
     */
    /*
     * Khối gập là thứ để BẤM nên lấy nền xám; ô nhập là thứ để GÕ nên nền
     * trắng viền đậm. Đây là chỗ dễ làm ngược — bản trước tôi để ngược đúng
     * như vậy, và ô tìm sản phẩm bị nhìn nhầm thành ô khoá.
     */
    .pos-shop-theme--mobile .pos-m-fold {
        border: 1px solid var(--m-line);
        border-radius: 10px;
        background: var(--m-field);
        overflow: hidden;
    }

    .pos-shop-theme--mobile .pos-m-fold + .pos-m-fold {
        margin-top: 6px;
    }

    .pos-shop-theme--mobile .pos-m-fold__head {
        display: flex;
        align-items: center;
        gap: 8px;
        min-height: 42px;
        padding: 0 10px;
        cursor: pointer;
        list-style: none;
        user-select: none;
    }

    /* Bỏ tam giác mặc định (Chrome/Safari mỗi bên vẽ một kiểu) */
    .pos-shop-theme--mobile .pos-m-fold__head::-webkit-details-marker {
        display: none;
    }

    .pos-shop-theme--mobile .pos-m-fold__label {
        flex: 0 0 auto;
        font-size: 13px;
        font-weight: 600;
        color: var(--m-ink);
    }

    .pos-shop-theme--mobile .pos-m-fold__hint {
        flex: 1 1 auto;
        min-width: 0;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
        text-align: right;
        font-size: 11.5px;
        color: var(--m-muted);
    }

    /* Mũi tên vẽ bằng CSS, không dùng ảnh hay icon font */
    .pos-shop-theme--mobile .pos-m-fold__head::after {
        content: "";
        flex: 0 0 auto;
        width: 8px;
        height: 8px;
        margin-left: 2px;
        border-right: 2px solid #6D6AB8;
        border-bottom: 2px solid #6D6AB8;
        transform: rotate(45deg) translate(-2px, -2px);
        transition: transform 0.15s ease;
    }

    .pos-shop-theme--mobile .pos-m-fold[open] .pos-m-fold__head::after {
        transform: rotate(225deg) translate(-2px, -2px);
    }

    .pos-shop-theme--mobile .pos-m-fold[open] .pos-m-fold__head {
        background: var(--m-accent-soft);
    }

    .pos-shop-theme--mobile .pos-m-fold[open] .pos-m-fold__hint {
        visibility: hidden;
    }

    .pos-shop-theme--mobile .pos-m-fold__body {
        padding: 8px;
        border-top: 1px solid var(--m-line);
    }

    /* =========================================================
     * 3. ĐẦU TRANG: LOGO + TÊN SHOP MỘT HÀNG
     *
     * Bản gốc chia 2 cột 150px + phần còn lại, logo chiếm trọn bề ngang cột đó
     * — trên khổ 480px là gần một phần ba màn hình chỉ để đựng logo.
     * ======================================================= */

    .pos-shop-theme--mobile .pos-compact-panel--header {
        grid-template-columns: minmax(0, 1fr);
        gap: 6px;
        padding: 8px;
    }

    /*
     * BA Ô MỘT HÀNG: LOGO · TÊN SHOP · THẺ NHÂN VIÊN.
     *
     * Thẻ nhân viên được PHP in thẳng vào đây cho giao diện này (bản PC vẫn in
     * ở cuối thanh menu) — nhìn phát biết đang đăng nhập bằng ai, và đăng xuất
     * / đổi mật khẩu chỉ một chạm, không phải mở khối menu ra.
     */
    .pos-shop-theme--mobile .pos-compact-brand {
        grid-template-columns: 46px minmax(0, 1fr) auto;
        align-items: center;
        gap: 10px;
    }

    .pos-shop-theme--mobile .pos-compact-brand__logo-wrap {
        max-width: 46px;
    }

    .pos-shop-theme--mobile .pos-compact-brand__title {
        font-size: 14.5px;
        text-align: left;
    }

    /* =========================================================
     * 4. MENU — nằm trong khối gập, mở ra là lưới 2 cột
     *
     * KHÔNG dùng thanh cuộn ngang: menu con của mỗi nhóm là khối định vị tuyệt
     * đối, nằm trong vùng có overflow là bị cắt mất.
     * ======================================================= */

    .pos-shop-theme--mobile .pos-compact-menu {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 6px;
    }

    /*
     * NHÓM MENU PHẢI XẾP DỌC.
     *
     * Bản gốc để nhóm là inline-flex NẰM NGANG — hợp với bản PC vì menu con là
     * khối nổi, không nằm trong luồng. Khi đã kéo menu con vào trong luồng thì
     * nằm ngang thành ra: nút nhóm chiếm trọn bề ngang (width: 100%), menu con
     * bị đẩy sang phải và ép còn 0 bề ngang — chữ biến mất, nhưng CHIỀU CAO vẫn
     * còn nên giữa các nút hở ra những mảng trống lớn. Đúng cái ảnh chụp.
     */
    .pos-shop-theme--mobile .pos-compact-menu .pos-compact-menu__group {
        display: flex;
        flex-direction: column;
        align-items: stretch;
        min-width: 0;
        width: 100%;
    }

    .pos-shop-theme--mobile .pos-compact-menu .pos-compact-menu__group-toggle,
    .pos-shop-theme--mobile .pos-compact-menu__btn--promoted {
        width: 100%;
        min-height: 44px;
        justify-content: flex-start;
        padding-left: 10px;
        padding-right: 10px;
        font-size: 13px;
        white-space: nowrap;
    }

    .pos-shop-theme--mobile .pos-compact-menu .pos-compact-menu__group-toggle {
        background: var(--m-accent);
        border-color: var(--m-accent);
        color: #FFFFFF;
    }

    .pos-shop-theme--mobile .pos-compact-menu .pos-compact-menu__group.is-open .pos-compact-menu__group-toggle {
        background: var(--m-accent-dark);
        border-color: var(--m-accent-dark);
    }

    .pos-shop-theme--mobile .pos-compact-menu__btn--promoted,
    .pos-shop-theme--mobile .pos-compact-menu__btn--child {
        background: var(--m-accent-soft);
        border-color: #DCDDF8;
        color: #3730A3;
    }

    .pos-shop-theme--mobile .pos-compact-menu__btn--child {
        min-height: 44px;
        width: 100%;
        justify-content: flex-start;
    }

    /*
     * MENU CON XỔ XUỐNG THEO DÒNG, KHÔNG THẢ NỔI.
     *
     * Bản PC thả menu con dạng khối nổi (position: absolute) neo dưới nút nhóm.
     * Trên điện thoại nó hỏng ngay: khối nổi rộng tối thiểu 230px trong khi cột
     * chỉ hơn 200px, nên nó tràn sang nút bên cạnh và đè lên thẻ nhân viên; lại
     * còn bị khối gập (overflow: hidden) cắt mất phần dưới — đúng cái ảnh chụp.
     *
     * Nay cho nó nằm hẳn trong luồng: bấm nhóm nào thì nhóm đó nở ra chiếm trọn
     * hàng, các mục con xếp dọc bên dưới, phần còn lại của menu bị đẩy xuống.
     * Đây cũng là cách mọi ứng dụng điện thoại làm menu nhiều tầng.
     */
    .pos-shop-theme--mobile .pos-compact-menu .pos-compact-menu__group-items {
        /*
         * Đóng thì ẨN HẲN, không chỉ giấu.
         *
         * Bản gốc giấu menu con bằng visibility: hidden — hợp với khối nổi vì
         * nó không chiếm chỗ của ai. Nhưng khi đã kéo vào trong luồng thì
         * "giấu" vẫn CHIẾM CHỖ: dưới mỗi nhóm đóng hở ra một mảng trống bằng cả
         * danh sách con.
         */
        display: none;
        position: static;
        width: auto;
        min-width: 0;
        max-width: none;
        max-height: none;
        margin-top: 6px;
        padding: 0;
        border: 0;
        background: transparent;
        box-shadow: none;
        transition: none;
    }

    .pos-shop-theme--mobile .pos-compact-menu .pos-compact-menu__group.is-open .pos-compact-menu__group-items {
        display: grid;
        gap: 6px;
        width: 100%;
    }

    /* Nhóm đang mở chiếm trọn hàng để danh sách con có đủ chỗ */
    .pos-shop-theme--mobile .pos-compact-menu .pos-compact-menu__group.is-open {
        grid-column: 1 / -1;
    }

    /*
     * THẺ NHÂN VIÊN — Ô THỨ BA CỦA HÀNG ĐẦU TRANG.
     *
     * Phải khai riêng vì khối này mang class .pos-compact-menu__group, trùng
     * class với các nhóm trong thanh menu. Mấy nhóm đó bị bắt xếp dọc và rộng
     * 100% (để menu con xổ xuống được) — dính nhầm luật đó thì thẻ nhảy xuống
     * một hàng riêng, chiếm hết bề ngang và nằm TRÊN cả logo.
     *
     * Nay các luật kia đã bó trong .pos-compact-menu, còn thẻ này neo cứng vào
     * ô thứ ba của hàng đầu.
     */
    .pos-shop-theme--mobile .pos-compact-brand .pos-compact-menu__group--account {
        position: relative;
        grid-row: 1;
        grid-column: 3;
        display: block;
        width: auto;
        margin-left: 0;
    }

    .pos-shop-theme--mobile .pos-compact-brand .pos-compact-account {
        width: auto;
        max-width: 132px;
        min-height: 42px;
        padding-right: 10px;
        border-color: var(--m-line);
        background: var(--m-surface);
    }

    /* Dòng "NHÂN VIÊN PHỤ TRÁCH" bỏ đi — chật chỗ mà không thêm thông tin */
    .pos-shop-theme--mobile .pos-compact-brand .pos-compact-account__eyebrow {
        display: none;
    }

    .pos-shop-theme--mobile .pos-compact-brand .pos-compact-account__name {
        font-size: 12.5px;
        font-weight: 700;
        color: var(--m-ink);
    }

    .pos-shop-theme--mobile .pos-compact-account__avatar {
        background: var(--m-accent);
    }

    /*
     * Menu con của thẻ nhân viên: thả xuống ngay dưới, neo mép phải.
     *
     * ĐÓNG THÌ ẨN HẲN (display: none), không dùng cách giấu của bản gốc.
     *
     * Bản gốc giấu bằng visibility: hidden kèm `transition: visibility 0s linear
     * 0.75s` — giữ khối còn đó thêm 0.75 giây cho chuột kịp rê từ nút xuống
     * menu. Trên điện thoại không có chuột để rê, mà cái độ trễ đó lại lộ ra
     * thành một khung trắng rỗng nhấp nháy mỗi lần đóng/mở: khung thì hiện ngay
     * (nền và viền là của khối), còn các mục bên trong phải đợi hết 0.75s.
     */
    .pos-shop-theme--mobile .pos-compact-brand .pos-compact-menu__group-items {
        display: none;
        position: absolute;
        top: calc(100% + 6px);
        right: 0;
        left: auto;
        z-index: 60;
        width: max-content;
        min-width: 190px;
        padding: 8px;
        border: 1px solid var(--m-line);
        border-radius: 12px;
        background: var(--m-surface);
        box-shadow: 0 12px 28px rgba(16, 24, 40, 0.18);
        transition: none;
    }

    .pos-shop-theme--mobile .pos-compact-brand .pos-compact-menu__group.is-open .pos-compact-menu__group-items {
        display: grid;
        gap: 6px;
        visibility: visible;
    }

    .pos-shop-theme--mobile .pos-compact-brand .pos-compact-menu__btn--child {
        width: 100%;
        min-height: 44px;
        justify-content: flex-start;
        white-space: nowrap;
    }

    /*
     * Xóa giỏ giữ kiểu trung tính của bản gốc — nút phá hoại không tô cùng tông
     * với phần còn lại.
     */
    .pos-shop-theme--mobile .pos-compact-menu__btn--danger {
        min-height: 44px;
        background: var(--m-field);
        border-color: var(--m-line-soft);
        color: var(--m-muted);
    }

    .pos-shop-theme--mobile .pos-compact-menu__btn--danger:hover {
        background: #FEF2F2;
        border-color: #FCA5A5;
        color: #B91C1C;
    }

    /* =========================================================
     * 5. Ô TÌM SẢN PHẨM — luôn thấy, to nhất khu vực trên
     * ======================================================= */

    .pos-shop-theme--mobile .pos-compact-toolbar {
        grid-template-columns: minmax(0, 1fr);
        gap: 6px;
    }

    .pos-shop-theme--mobile .pos-compact-field__label {
        color: var(--m-muted);
        font-size: 10.5px;
        font-weight: 600;
        letter-spacing: 0.05em;
    }

    /*
     * Ô NHẬP: NỀN TRẮNG, VIỀN ĐẬM RÕ.
     *
     * Bản trước tô nền xám cho ô nhập để tách khỏi thẻ trắng. Nhưng xám nhạt
     * trên điện thoại đọc ra là "ô bị khoá" — nhân viên nhìn ô tìm sản phẩm mà
     * tưởng chưa dùng được. Ô để GÕ thì phải trắng và viền rõ; nền xám nhường
     * cho mấy khối để BẤM (khối gập, nút phụ).
     */
    .pos-shop-theme--mobile .pos-compact-input,
    .pos-shop-theme--mobile .pos-compact-textarea,
    .pos-shop-theme--mobile .pos-compact-searchbox__input,
    .pos-shop-theme--mobile .pos-compact-customer-search__input {
        background: var(--m-surface);
        border: 1.5px solid #98A2B3;
        border-radius: 10px;
        color: var(--m-ink);
        /*
         * 16px KHÔNG phải để cho to đẹp: Safari trên iPhone tự phóng cả trang
         * khi bấm vào ô nhập có chữ nhỏ hơn 16px, phóng xong không trả về —
         * nhân viên phải tự vuốt thu lại giữa lúc đang bán.
         */
        font-size: 16px;
        min-height: 44px;
    }

    .pos-shop-theme--mobile .pos-compact-searchbox__input {
        min-height: 46px;
    }

    /* Đang gõ: ô sáng lên trắng + viền màu nhấn, thấy rõ mình đang ở ô nào */
    .pos-shop-theme--mobile .pos-compact-input:focus,
    .pos-shop-theme--mobile .pos-compact-textarea:focus,
    .pos-shop-theme--mobile .pos-compact-searchbox__input:focus,
    .pos-shop-theme--mobile .pos-compact-customer-search__input:focus {
        background: var(--m-surface);
        border-color: var(--m-accent);
        box-shadow: 0 0 0 3px rgba(79, 70, 229, 0.16);
    }

    /* Ô tìm sản phẩm là việc chính của cả màn — viền màu nhấn, thấy ngay */
    .pos-shop-theme--mobile .pos-compact-searchbox__input {
        border-color: var(--m-accent);
        font-weight: 600;
    }

    /*
     * Chữ mờ: opacity 1 và màu đủ đậm.
     *
     * Trình duyệt tự làm nhạt placeholder thêm một lần nữa; cộng với nền xám
     * của bản trước thì dòng "SKU / barcode / tên sản phẩm" mờ tới mức nhìn
     * như ô đang bị khoá.
     */
    .pos-shop-theme--mobile .pos-compact-input::placeholder,
    .pos-shop-theme--mobile .pos-compact-textarea::placeholder,
    .pos-shop-theme--mobile .pos-compact-searchbox__input::placeholder,
    .pos-shop-theme--mobile .pos-compact-customer-search__input::placeholder {
        color: #98A2B3;
        opacity: 1;
    }

    /* Dãy ô trong khối gập "Thông tin phiếu": 2 cột */
    .pos-shop-theme--mobile .pos-compact-meta-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 6px;
    }

    /* =========================================================
     * 6. BẢNG GỢI Ý SẢN PHẨM → DANH SÁCH CÓ ẢNH
     *
     * Bảng gốc 6 cột rộng ~948px; trên khổ 480px nó tràn ra ngoài rồi bị cắt
     * (overflow-x: hidden) nên mất luôn cột giá. Nhét 6 cột vào 480px cũng
     * không cứu được: mỗi cột còn hơn 70px, tên hàng cụt ngủn.
     *
     *     [ảnh]  Tên sản phẩm
     *            Mã hàng            Đơn giá
     *            ĐVT · Tồn
     *
     * Ảnh do PHP in ra và CHỈ in cho giao diện này — ẩn bằng CSS thì trình duyệt
     * vẫn tải, mà ảnh nằm trên domain khác nên phần lớn trả về ERR_BLOCKED.
     * ======================================================= */

    .pos-shop-theme--mobile .pos-compact-search-dropdown {
        width: 100%;
        min-width: 0;
        max-width: 100%;
    }

    .pos-shop-theme--mobile .pos-compact-table--search thead,
    .pos-shop-theme--mobile .pos-compact-table--search colgroup,
    .pos-shop-theme--mobile .pos-compact-table--search col {
        display: none;
    }

    /*
     * BỀ RỘNG CỦA CHÍNH THẺ <table> PHẢI ÉP LẠI BẰNG !important.
     *
     * Bản gốc ghim bảng ở ~948px:
     *
     *     .pos-compact-table--search {
     *         width: var(--pos-search-table-width) !important;
     *         table-layout: fixed !important;
     *     }
     *
     * Không ép lại thì bảng vẫn rộng 948px trong khi khung chỉ 480px và khối
     * bao có overflow-x: hidden — cột bên phải (ĐƠN GIÁ, TỒN) nằm ngoài vùng
     * nhìn thấy và bị cắt sạch. Nhìn ra như "mất giá, mất tồn", trong khi ô vẫn
     * ở đó, chỉ là nằm ngoài màn.
     *
     * Đây là lần thứ ba dính !important của bảng này (trước đó là bề rộng từng
     * ô và nền dòng đang trỏ tới) — nên có test riêng canh cả ba.
     */
    .pos-shop-theme--mobile .pos-compact-table--search,
    .pos-shop-theme--mobile .pos-compact-table--search tbody {
        display: block;
        width: 100% !important;
        min-width: 0 !important;
        max-width: 100% !important;
        table-layout: auto !important;
    }

    /*
     * Ba hàng, hai cột:
     *
     *     [ảnh]  Tên sản phẩm
     *            Mã hàng            Đơn giá
     *            ĐVT                Tồn: n
     *
     * Ô nào cũng phải KHAI RÕ hàng và cột. Để lưới tự xếp thì nó xếp theo thứ
     * tự trong bảng (STT → mã → tên → ĐVT → tồn → giá), ra một mớ lộn xộn: tên
     * hàng tụt xuống dưới mã, còn giá và tồn bị đẩy ra ngoài — đúng cái ảnh chụp.
     */
    .pos-shop-theme--mobile .pos-compact-table--search tbody tr {
        display: grid;
        grid-template-columns: minmax(0, 1fr) auto;
        grid-template-rows: auto auto auto;
        align-items: center;
        gap: 0 10px;
        padding: 8px 10px;
        border-bottom: 1px solid var(--m-line-soft);
    }

    /* Dòng cuối không kẻ — nét kẻ cuối danh sách nhìn thừa ra một vạch */
    .pos-shop-theme--mobile .pos-compact-table--search tbody tr:last-child {
        border-bottom: 0;
    }

    /*
     * Bề rộng cứng của bảng gốc phải VÔ HIỆU BẰNG !important.
     *
     * Bản gốc ghim từng ô theo biến CSS: width/min-width/max-width đều kèm
     * !important (xem .pos-compact-table--search td:nth-child(n) trong
     * pos-layout-tailwind.php). Không ghi đè bằng !important thì mỗi ô vẫn là
     * một khối cứng — nhìn ra mấy mảng xám lệch nhau, đúng ảnh chụp.
     */
    .pos-shop-theme--mobile .pos-compact-table--search tbody td {
        display: block;
        width: auto !important;
        min-width: 0 !important;
        max-width: none !important;
        padding: 0;
        border: 0;
        white-space: normal;
        background: transparent;
        /*
         * Bản gốc kẻ một vạch xanh 3px vào MỌI ô của dòng đang trỏ tới
         * (box-shadow: inset 3px 0 0 #2563eb). Ở bố cục lưới thì mỗi ô là một
         * khối riêng nên ra ba bốn vạch xanh rải rác giữa hàng. Tắt hẳn, vạch
         * đánh dấu chuyển xuống mức HÀNG.
         */
        box-shadow: none !important;
    }

    /*
     * ẢNH VÀ TÊN NẰM CHUNG MỘT Ô, KHÔNG TÁCH CỘT.
     *
     * Bản trước tách ảnh sang cột riêng bằng display: contents. Trên máy thật
     * nó hỏng: hàng nào tên dài (xuống hai dòng) thì ảnh tụt mất chỗ, chữ dồn
     * sang trái — mỗi hàng lệch một kiểu.
     *
     * Nay ảnh và tên đi cặp trong cùng một ô, xếp ngang bằng flex: ảnh luôn
     * đứng bên trái với khổ cố định, tên bám ngay cạnh ảnh, dài mấy dòng cũng
     * không xê dịch.
     */
    .pos-shop-theme--mobile .pos-compact-table--search tbody td[data-search-key="name"] {
        grid-row: 1;
        grid-column: 1 / -1;
        display: flex;
        align-items: center;
        justify-content: flex-start;
        gap: 10px;
        text-align: left;
    }

    /* Tên hàng: bám ngay cạnh ảnh, ăn hết chỗ còn lại của dòng */
    .pos-shop-theme--mobile .pos-compact-table--search tbody td[data-search-key="name"] > span {
        flex: 1 1 auto;
        min-width: 0;
        font-size: 14px;
        font-weight: 700;
        line-height: 1.25;
        color: var(--m-ink);
        text-align: left;
    }

    /*
     * Ảnh mẫu hộp sữa cho hàng chưa có ảnh — đặt làm NỀN của thẻ img.
     *
     * Chỉ dựa vào onerror thì chưa đủ: ảnh sản phẩm nằm trên domain khác, lúc
     * bị chặn thì trình duyệt vẽ biểu tượng ảnh vỡ trước khi kịp đổi nguồn. Để
     * ảnh mẫu làm nền thì chỗ đó luôn có hộp sữa, ảnh thật về sau sẽ phủ lên.
     */
    .pos-shop-theme--mobile .pos-search-thumb {
        /* Khung ảnh CỐ ĐỊNH: không co, không giãn — hàng nào cũng đúng khổ này */
        flex: 0 0 52px;
        width: 52px;
        height: 52px;
        object-fit: contain;
        border: 1px solid var(--m-line);
        border-radius: 10px;
        background-color: #FFFFFF;
        background-image: url('<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/images/default.png'); ?>');
        background-size: contain;
        background-position: center;
        background-repeat: no-repeat;
    }

    /* Dòng 2: MÃ HÀNG (nhân viên dò theo mã là chính) và ĐƠN GIÁ */
    .pos-shop-theme--mobile .pos-compact-table--search tbody td[data-search-key="sku"] {
        grid-row: 2;
        grid-column: 2;
        font-size: 13px;
        font-weight: 700;
        color: var(--m-accent-dark);
        justify-self: start;
        /* Lùi vào bằng bề ngang ảnh + khe, để thẳng hàng với tên */
        padding-left: 62px;
        text-align: left;
        letter-spacing: 0.01em;
    }

    .pos-shop-theme--mobile .pos-compact-table--search tbody td[data-search-key="price"] {
        grid-row: 2;
        grid-column: 3;
        font-size: 15.5px;
        font-weight: 800;
        color: #111827;
        justify-self: end;
        text-align: right;
        white-space: nowrap;
    }

    /* Dòng 3: ĐVT bên trái, tồn bên phải */
    .pos-shop-theme--mobile .pos-compact-table--search tbody td[data-search-key="unit"] {
        grid-row: 3;
        grid-column: 2;
        font-size: 12px;
        color: #8A90A8;
        justify-self: start;
        /* Lùi vào bằng bề ngang ảnh + khe, để thẳng hàng với tên */
        padding-left: 62px;
        text-align: left;
    }

    .pos-shop-theme--mobile .pos-compact-table--search tbody td[data-search-key="stock"] {
        grid-row: 3;
        grid-column: 3;
        font-size: 12px;
        color: #8A90A8;
        justify-self: end;
        text-align: right;
        white-space: nowrap;
    }

    /* Nhãn cho hai dòng dưới, để không phải đoán con số là gì */
    .pos-shop-theme--mobile .pos-compact-table--search tbody td[data-search-key="unit"]::before {
        content: "ĐVT: ";
        color: #9CA3C4;
    }

    .pos-shop-theme--mobile .pos-compact-table--search tbody td[data-search-key="stock"]::before {
        content: "Tồn: ";
        color: #9CA3C4;
    }

    /* STT bỏ đi: danh sách gợi ý chỉ vài dòng, đánh số không giúp gì */
    .pos-shop-theme--mobile .pos-compact-table--search tbody td[data-search-key="stt"] {
        display: none;
    }

    /*
     * Hàng đang chọn / đang trỏ tới: tô CẢ THẺ.
     *
     * Bản gốc tô nền từng ô (tr.is-highlighted td) — ở bố cục lưới thì chỉ mấy
     * ô có chữ được tô, ra những mảng xanh lệch nhau. Tắt nền ô, tô nền hàng.
     */
    .pos-shop-theme--mobile .pos-compact-table--search tbody tr.is-highlighted td,
    .pos-shop-theme--mobile .pos-compact-table--search tbody tr.is-selected td,
    .pos-shop-theme--mobile .pos-compact-table--search tbody tr:hover td {
        /* Bản gốc tô nền ô kèm !important — không ép lại thì thua */
        background: transparent !important;
    }

    .pos-shop-theme--mobile .pos-compact-table--search tbody tr.is-highlighted,
    .pos-shop-theme--mobile .pos-compact-table--search tbody tr.is-selected,
    .pos-shop-theme--mobile .pos-compact-table--search tbody tr:hover {
        background: #F1F0FE;
    }

    .pos-shop-theme--mobile .pos-compact-table--search tbody tr.is-highlighted,
    .pos-shop-theme--mobile .pos-compact-table--search tbody tr.is-selected {
        box-shadow: inset 3px 0 0 #4F46E5;
    }

    /* =========================================================
     * 7. GIỎ HÀNG → THẺ
     *
     * ⚠ NHẮM VÀO #pos-compact-cart-table, KHÔNG nhắm .pos-compact-table.
     * Bảng gợi ý cũng mang class đó; nhắm theo class là mỗi ô của kết quả tìm
     * kiếm bị xuống một dòng riêng — đã hỏng đúng như vậy một lần.
     * ======================================================= */

    /*
     * THẺ HOÁ ĐƠN VÀ CỤM NÚT PHẢI TÁCH LÀM HAI HÀNG.
     *
     * Bản gốc xếp chung một hàng ngang: thẻ hoá đơn bên trái, "Toàn cảnh /
     * Xóa giỏ" bên phải. Trên khổ 480px mở tới hoá đơn thứ ba là hai cụm xô vào
     * nhau — thẻ chui xuống dưới nút, nút rớt xuống dòng. Cho mỗi cụm một hàng
     * riêng, dãy thẻ tự cuộn ngang khi nhiều hoá đơn.
     */
    .pos-shop-theme--mobile .pos-compact-tabs {
        flex-direction: row;
        flex-wrap: wrap;
        align-items: center;
        gap: 6px;
        padding: 8px 10px 0;
    }

    /*
     * DÃY THẺ HOÁ ĐƠN XUỐNG DÒNG, KHÔNG CUỘN NGANG.
     *
     * Bản trước cho dãy thẻ cuộn ngang. Trên điện thoại thanh cuộn ngang gần
     * như vô hình: mở tới hoá đơn thứ tư là thẻ thứ tư nằm ngoài mép màn, không
     * có dấu hiệu gì cho biết còn thẻ nữa ở bên phải — nhân viên tưởng mất hoá
     * đơn. Cho nó xuống dòng: bao nhiêu hoá đơn cũng thấy hết, chỉ tốn thêm
     * chiều cao mà chiều cao thì cuộn dọc được.
     */
    .pos-shop-theme--mobile .pos-compact-tabs__list {
        flex: 1 1 100%;
        min-width: 0;
        flex-wrap: wrap;
        overflow-x: visible;
        gap: 6px;
        padding-bottom: 0;
    }

    .pos-shop-theme--mobile .pos-compact-tabs__actions {
        flex: 1 1 100%;
        display: flex;
        justify-content: flex-end;
        gap: 6px;
    }

    .pos-shop-theme--mobile .pos-compact-tab {
        flex: 0 0 auto;
        min-height: 42px;
        padding: 0 12px;
        font-size: 13px;
        border-color: var(--m-line);
        color: var(--m-muted);
        white-space: nowrap;
    }

    .pos-shop-theme--mobile .pos-compact-tab.is-active {
        background: var(--m-accent);
        border-color: var(--m-accent);
        color: #FFFFFF;
    }

    /*
     * Hai nút "Toàn cảnh" và "Xóa giỏ" là chức năng phụ — để nguyên kiểu nổi
     * của bản PC thì chúng to và xanh hơn cả thẻ hoá đơn đang mở. Rút về dạng
     * viền xám, chữ nhỏ.
     */
    .pos-shop-theme--mobile .pos-compact-focus-btn {
        min-height: 42px;
        max-width: 100%;
        padding: 0 12px;
        font-size: 12px;
        border-color: var(--m-line-soft);
        color: var(--m-muted);
        background: var(--m-field);
    }

    /*
     * BỎ QUẦNG SÁNG NHẤP NHÁY QUANH NÚT.
     *
     * Bản gốc vẽ một quầng nở ra 9px quanh nút (::before, nhịp 2.4s) để mời gọi
     * người dùng thử tính năng mới. Trên khổ 390px thì 9px đó tràn sang nút
     * "Xóa giỏ" ngay cạnh và lên cả dãy thẻ hoá đơn phía trên — nhìn ra thành
     * một mảng xanh nhòe đè lên hàng khác, tưởng vỡ giao diện.
     */
    .pos-shop-theme--mobile .pos-compact-focus-btn::before {
        display: none;
    }

    /*
     * Đang bật toàn cảnh: chữ đổi thành "Thoát toàn cảnh" — dài gấp rưỡi. Cho
     * nó co lại và cắt bằng dấu ba chấm thay vì đẩy nút "Xóa giỏ" ra khỏi màn.
     */
    .pos-shop-theme--mobile .pos-compact-focus-btn.is-on {
        background: var(--m-accent);
        border-color: var(--m-accent);
        color: #FFFFFF;
    }

    .pos-shop-theme--mobile .pos-compact-focus-btn > span {
        min-width: 0;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .pos-shop-theme--mobile .pos-compact-focus-btn svg {
        flex: 0 0 auto;
    }

    /* Cụm nút không được cao hơn khổ chạm, và không tràn ra ngoài hàng */
    .pos-shop-theme--mobile .pos-compact-tabs__actions > * {
        min-width: 0;
    }

    /*
     * TOÀN CẢNH BẬT THÌ GIẤU LUÔN HAI KHỐI GẬP.
     *
     * Toàn cảnh là thu gọn phần đầu để nhìn giỏ hàng. Bản gốc giấu logo, menu
     * và dãy ô thông tin phiếu — nhưng trên điện thoại hai thứ sau nằm TRONG
     * khối gập, nên chỉ ruột bị giấu: hai thanh "Menu chức năng" và "Thông tin
     * phiếu" vẫn nằm đó, bấm vào mở ra một khoảng trống rỗng.
     *
     * Khối gập của menu là con trực tiếp của .pos-compact-header-main, còn khối
     * gập thông tin phiếu là con trực tiếp của .pos-compact-toolbar — không cần
     * :has() để phân biệt.
     */
    .pos-shop-theme--mobile.is-focus-mode .pos-compact-header-main > .pos-m-fold,
    .pos-shop-theme--mobile.is-focus-mode .pos-compact-toolbar > .pos-m-fold {
        display: none;
    }

    .pos-shop-theme--mobile .pos-compact-panel--table {
        max-height: none;
    }

    /*
     * Dòng tổng hợp dưới bảng (Mã hàng · tổng SL · tổng tiền) bỏ hẳn.
     *
     * Nó là một hàng bảng 13 cột: bày dọc trên điện thoại thì ra một chuỗi ô
     * rỗng kẻ sọc — đúng mấy vạch trống ở ảnh chụp. Mà mọi con số của nó đã nằm
     * trong thanh tổng tiền dính đáy màn rồi.
     */
    .pos-shop-theme--mobile .pos-compact-table-footer-wrap {
        display: none;
    }

    .pos-shop-theme--mobile #pos-compact-cart-table thead,
    .pos-shop-theme--mobile #pos-compact-cart-table colgroup,
    .pos-shop-theme--mobile #pos-compact-cart-table col {
        display: none;
    }

    .pos-shop-theme--mobile #pos-compact-cart-table,
    .pos-shop-theme--mobile #pos-compact-cart-table tbody {
        display: block;
        width: 100%;
    }

    /*
     * MỖI MÓN MỘT THẺ, BÀY THÀNH LƯỚI HAI CỘT:
     *
     *     [ảnh]  Bimbosan 1 400g
     *            100861007
     *            ──────────────────────────
     *            SL  [− 1 +]        ĐVT  Lon
     *            ĐƠN GIÁ 450.000    CK    0
     *            ──────────────────────────
     *            THÀNH TIỀN         450.000
     *
     * Ô nào cũng khai rõ hàng/cột. Để lưới tự xếp thì nó xếp theo thứ tự trong
     * bảng, ra một cột dài lê thê — thẻ cao gấp đôi mà vẫn ít thông tin.
     */
    .pos-shop-theme--mobile #pos-compact-cart-table tbody tr {
        display: grid;
        grid-template-columns: minmax(0, 1fr) auto;
        align-items: center;
        gap: 1px 10px;
        margin: 0 10px 10px;
        padding: 10px 12px;
        border: 1px solid var(--m-line);
        border-radius: 12px;
        background: var(--m-surface);
        box-shadow: 0 1px 3px rgba(16, 24, 40, 0.10);
    }

    .pos-shop-theme--mobile #pos-compact-cart-table tbody td {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        width: auto;
        padding: 2px 0;
        border: 0;
        text-align: right;
        white-space: normal;
    }

    /* Nhãn từng dòng trong thẻ — thay cho hàng tiêu đề đã ẩn */
    .pos-shop-theme--mobile #pos-compact-cart-table tbody td::before {
        flex: 0 0 auto;
        color: var(--m-muted);
        font-size: 10.5px;
        font-weight: 600;
        text-align: left;
        text-transform: uppercase;
        letter-spacing: 0.05em;
    }

    .pos-shop-theme--mobile #pos-compact-cart-table tbody td[data-cell-key="sku"]::before {
        content: "Mã hàng";
    }

    .pos-shop-theme--mobile #pos-compact-cart-table tbody td[data-cell-key="price"]::before {
        content: "Đơn giá";
    }

    .pos-shop-theme--mobile #pos-compact-cart-table tbody td[data-cell-key="discount_value"]::before {
        content: "Chiết khấu";
    }

    .pos-shop-theme--mobile #pos-compact-cart-table tbody td[data-cell-key="total"]::before {
        content: "Thành tiền";
    }

    /* Dòng 1: ảnh + tên hàng (kèm nhãn TẶNG / KM nếu có) */
    .pos-shop-theme--mobile #pos-compact-cart-table tbody td[data-cell-key="name"] {
        grid-row: 1;
        /* Cột 1 thôi — cột 2 của hàng này là chỗ của nút X xoá dòng */
        grid-column: 1;
        display: flex;
        align-items: center;
        justify-content: flex-start;
        justify-self: stretch;
        text-align: left;
        gap: 10px;
        padding-bottom: 2px;
        font-size: 14px;
        font-weight: 700;
        line-height: 1.25;
        text-align: left;
        color: var(--m-ink);
    }

    /*
     * Tên hàng dài thì cắt ở dòng thứ hai. Không cắt thì một cái tên bốn dòng
     * đẩy hết phần số xuống dưới màn — mà phần số mới là thứ để thu tiền.
     */
    .pos-shop-theme--mobile #pos-compact-cart-table tbody td[data-cell-key="name"] > span:last-child {
        display: -webkit-box;
        -webkit-line-clamp: 2;
        -webkit-box-orient: vertical;
        overflow: hidden;
    }

    /*
     * Ảnh mẫu hộp sữa làm NỀN cho hàng chưa có ảnh — chỉ dựa vào onerror thì
     * trình duyệt kịp vẽ biểu tượng ảnh vỡ trước khi đổi nguồn.
     */
    .pos-shop-theme--mobile .pos-cart-thumb {
        flex: 0 0 auto;
        width: 56px;
        height: 56px;
        object-fit: contain;
        border: 1px solid #EEEDFB;
        border-radius: 10px;
        background-color: #FFFFFF;
        background-image: url('<?php echo esc_url(TMDPOS_PLUGIN_URL . 'assets/images/default.png'); ?>');
        background-size: contain;
        background-position: center;
        background-repeat: no-repeat;
    }

    /*
     * BỐN HÀNG, KHÔNG PHẢI BẢY.
     *
     *     [ảnh]  Tên sản phẩm
     *            100861007                 Lon
     *            [−  2  +]             450.000
     *                                    CK  0
     *            ─────────────────────────────
     *            THÀNH TIỀN            900.000
     *
     * Mã hàng, tên, đơn giá, chiết khấu — bốn thứ quan trọng nhất — đều nằm
     * trong tầm mắt mà thẻ chỉ cao bằng hai phần ba bản trước.
     */

    /* Dòng 2: mã hàng bên trái, ĐVT bên phải */
    .pos-shop-theme--mobile #pos-compact-cart-table tbody td[data-cell-key="sku"] {
        grid-row: 2;
        grid-column: 1;
        justify-content: flex-start;
        font-size: 12.5px;
        font-weight: 700;
        color: var(--m-accent);
        text-align: left;
    }

    .pos-shop-theme--mobile #pos-compact-cart-table tbody td[data-cell-key="unit"] {
        grid-row: 2;
        grid-column: 2;
        justify-content: flex-end;
        font-size: 12.5px;
        font-weight: 600;
        color: var(--m-muted);
    }

    /* Ô chọn ĐVT: viền rõ, bo góc, không lẫn vào nền thẻ */
    .pos-shop-theme--mobile #pos-compact-cart-table .pos-compact-unit-wrap {
        width: auto;
        min-width: 0;
    }

    .pos-shop-theme--mobile #pos-compact-cart-table .pos-compact-editable-select {
        width: auto;
        min-width: 76px;
        height: 34px;
        padding: 4px 22px 4px 10px;
        border: 1px solid var(--m-line);
        border-radius: 8px;
        background-color: var(--m-field);
        font-size: 12.5px;
    }

    /* Dòng 3: nút số lượng bên trái, đơn giá bên phải */
    .pos-shop-theme--mobile #pos-compact-cart-table tbody td[data-cell-key="qty"] {
        grid-row: 3;
        grid-column: 1;
        justify-content: flex-start;
        padding-top: 6px;
    }

    .pos-shop-theme--mobile #pos-compact-cart-table tbody td[data-cell-key="price"] {
        grid-row: 3;
        grid-column: 2;
        padding-top: 6px;
        font-size: 15px;
        font-weight: 700;
    }

    /* Dòng 4: chiết khấu, nép dưới đơn giá */
    .pos-shop-theme--mobile #pos-compact-cart-table tbody td[data-cell-key="discount_value"] {
        grid-row: 4;
        grid-column: 2;
        font-size: 12px;
        font-weight: 600;
        color: var(--m-muted);
    }

    /* Thành tiền là con số quyết định — hàng riêng, to và đậm hơn hẳn */
    .pos-shop-theme--mobile #pos-compact-cart-table tbody td[data-cell-key="total"] {
        grid-row: 5;
        grid-column: 1 / -1;
        padding-top: 6px;
        margin-top: 4px;
        border-top: 1px solid var(--m-line-soft);
        font-size: 16.5px;
        font-weight: 800;
        color: var(--m-accent);
    }

    /* Nhãn của bốn ô giữa: xám nhạt, chữ nhỏ — số mới là thứ cần đọc */
    /*
     * Ô số lượng và ô ĐVT KHÔNG khai nhãn.
     *
     * Hai nút − + đã nói rõ đó là số lượng; một chữ "Lon" đứng cạnh mã hàng
     * cũng không cần nhãn "ĐVT". Bớt hai nhãn là bớt hai dòng chữ hoa xám trong
     * một thẻ chỉ cao hơn 100px.
     */
    .pos-shop-theme--mobile #pos-compact-cart-table tbody td[data-cell-key="price"]::before,
    .pos-shop-theme--mobile #pos-compact-cart-table tbody td[data-cell-key="discount_value"]::before {
        color: var(--m-muted);
        font-size: 10.5px;
    }

    /* Giá trị của bốn ô giữa: mực đen, đậm vừa — đọc là chính */
    .pos-shop-theme--mobile #pos-compact-cart-table tbody td[data-cell-key="unit"],
    .pos-shop-theme--mobile #pos-compact-cart-table tbody td[data-cell-key="price"],
    .pos-shop-theme--mobile #pos-compact-cart-table tbody td[data-cell-key="discount_value"] {
        font-size: 13.5px;
        font-weight: 600;
        color: var(--m-ink);
    }

    /*
     * NÚT CỘNG/TRỪ SỐ LƯỢNG.
     *
     * Bản gốc chia ô thành lưới 20px | 1fr | 20px — hai nút chỉ rộng 20px. Đặt
     * min-width cho nút cũng vô ích vì bề rộng do CỘT của lưới quyết định: nút
     * bị bóp lại, dấu "+" mất nét ngang, nhìn thành hai dấu trừ. Phải nới chính
     * cột của lưới.
     */
    /*
     * NÚT CỘNG / TRỪ SỐ LƯỢNG — dựng lại hẳn.
     *
     * Bản gốc chia ô thành lưới 20px | 1fr | 20px và cho khối cao 100% ô. Trên
     * điện thoại nó hỏng hai kiểu cùng lúc: nút rộng 20px nên dấu "+" mất nét
     * ngang (nhìn thành hai dấu trừ), và height:100% kéo khối giãn theo chiều
     * cao thẻ.
     *
     * Nay là một khối inline-grid ba ô vuông 42px, cao đúng 42px, không phụ
     * thuộc chiều cao ô chứa. Đặt min-width cho riêng cái nút là không đủ —
     * bề rộng do CỘT của lưới quyết định.
     */
    .pos-shop-theme--mobile .pos-compact-qty-control {
        display: inline-grid;
        grid-template-columns: 42px 52px 42px;
        align-items: stretch;
        width: auto;
        height: 42px;
        min-height: 42px;
        border: 1px solid var(--m-line);
        border-radius: 10px;
        overflow: hidden;
        background: var(--m-surface);
    }

    .pos-shop-theme--mobile .pos-compact-qty-step {
        display: flex;
        align-items: center;
        justify-content: center;
        min-width: 42px;
        min-height: 42px;
        padding: 0;
        border: 0;
        background: var(--m-field);
        color: var(--m-accent);
        font-size: 20px;
        font-weight: 700;
        line-height: 1;
    }

    .pos-shop-theme--mobile .pos-compact-qty-step:hover:not(:disabled) {
        background: var(--m-accent-soft);
    }

    .pos-shop-theme--mobile .pos-compact-qty-display {
        display: flex;
        align-items: center;
        justify-content: center;
        min-height: 42px;
        font-size: 15px;
        font-weight: 700;
        color: var(--m-ink);
    }

    /* Ô nhập tay số lượng (bấm vào con số): cùng khổ với khối nút */
    .pos-shop-theme--mobile .pos-compact-qty-input {
        width: 136px;
        height: 42px;
        font-size: 16px;
        text-align: center;
        border: 1px solid var(--m-accent);
        border-radius: 10px;
    }

    /*
     * Giấu bớt: STT, SL tồn, thuế, CK%, HSD, ghi chú.
     *
     * Không phải chúng vô dụng — mà trên màn này chúng đẩy những con số dùng để
     * thu tiền xuống dưới màn hình. Cần tra thì mở trên máy tính.
     */
    .pos-shop-theme--mobile #pos-compact-cart-table tbody td[data-cell-key="stt"],
    .pos-shop-theme--mobile #pos-compact-cart-table tbody td[data-cell-key="stock"],
    .pos-shop-theme--mobile #pos-compact-cart-table tbody td[data-cell-key="tax"],
    .pos-shop-theme--mobile #pos-compact-cart-table tbody td[data-cell-key="discount_percent"],
    .pos-shop-theme--mobile #pos-compact-cart-table tbody td[data-cell-key="expiry"] {
        display: none;
    }

    /*
     * Ô GHI CHÚ Ở LẠI — VÌ NÚT X XOÁ DÒNG NẰM TRONG ĐÓ.
     *
     * Bản trước giấu cả ô này cùng nhóm "ít dùng", và thế là mất luôn cách xoá
     * một dòng khỏi giỏ: bấm nhầm một món trên điện thoại thì chỉ còn nước Xoá
     * giỏ rồi gõ lại từ đầu. Nay giữ ô lại, giấu phần chữ ghi chú, để riêng cái
     * nút X ở góc trên phải thẻ — ngang hàng tên món nó sắp xoá.
     */
    .pos-shop-theme--mobile #pos-compact-cart-table tbody td[data-cell-key="note"] {
        grid-row: 1;
        grid-column: 2;
        justify-self: end;
        display: flex;
        justify-content: flex-end;
        padding: 0;
    }

    .pos-shop-theme--mobile #pos-compact-cart-table tbody td[data-cell-key="note"] > div {
        gap: 0;
    }

    /* Chữ ghi chú thì giấu: trên khổ này nó chiếm mất chỗ của tên món */
    .pos-shop-theme--mobile #pos-compact-cart-table tbody td[data-cell-key="note"] span {
        display: none;
    }

    /* Bản gốc 18px — vừa cho chuột, không đủ cho ngón tay */
    .pos-shop-theme--mobile .pos-compact-row-remove {
        width: 42px;
        min-width: 42px;
        height: 42px;
        min-height: 42px;
        border-radius: 12px;
        border-color: #FDA29B;
        background: #FEF3F2;
        color: #B42318;
        font-size: 24px;
    }

    /* Nút +/- số lượng: chỗ chạm nhiều nhất, cho to hẳn */
    .pos-shop-theme--mobile .pos-compact-qty-cell button {
        min-width: 42px;
        min-height: 42px;
        font-size: 18px;
    }

    .pos-shop-theme--mobile .pos-compact-qty-cell input {
        min-height: 42px;
        font-size: 16px;
    }

    /* Dòng "chưa có sản phẩm": một dòng chữ giữa khung, không viền thẻ */
    .pos-shop-theme--mobile #pos-compact-cart-table tbody tr.pos-compact-table__empty-row {
        display: block;
        margin: 0;
        padding: 0;
        border: 0;
        box-shadow: none;
        background: transparent;
        text-align: center;
    }

    .pos-shop-theme--mobile #pos-compact-cart-table tbody tr.pos-compact-table__empty-row td {
        display: block;
        padding: 18px 12px;
        text-align: center;
        color: #6B7280;
    }

    /* =========================================================
     * 8. KHÁCH HÀNG
     *
     * Ô tìm khách luôn thấy (khách quen là gõ ngay), ba nút phụ thu thành chip,
     * còn 6 ô thông tin chi tiết nằm trong khối gập.
     * ======================================================= */

    .pos-shop-theme--mobile .pos-compact-panel--footer {
        grid-template-columns: minmax(0, 1fr);
        padding: 8px;
        gap: 6px;
    }

    .pos-shop-theme--mobile .pos-compact-customer__grid {
        grid-template-columns: minmax(0, 1fr);
        gap: 6px;
    }

    .pos-shop-theme--mobile .pos-compact-customer__details {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 6px;
    }

    .pos-shop-theme--mobile .pos-compact-customer__actions--inline {
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 6px;
    }

    .pos-shop-theme--mobile .pos-compact-customer-action {
        min-height: 42px;
        padding: 4px 6px;
        font-size: 11.5px;
        line-height: 1.2;
        background: var(--m-field);
        border-color: var(--m-line-soft);
        color: var(--m-muted);
    }

    /* =========================================================
     * 9. DẢI TIỀN + NÚT THANH TOÁN — GHIM CỨNG ĐÁY MÀN
     *
     * position: sticky ở bản trước KHÔNG dính được. Khối này là con cuối cùng
     * của khung, mép dưới của cha trùng luôn mép dưới của nó, nên chẳng còn
     * quãng nào để nó trượt — kết quả là nó chỉ nằm ở cuối trang, cuộn lên xem
     * giỏ hàng là mất hút. Mà tiền hàng, chiết khấu, tổng và nút Thanh toán là
     * bốn thứ nhân viên liếc liên tục lúc thu tiền.
     *
     * Nay ghim cứng vào đáy MÀN (fixed), bó đúng khổ khung 480px và canh giữa.
     *
     * Bày lại cho thấp hết mức — dải này ăn màn của giỏ hàng:
     *
     *     Hình thức TT [ Tiền mặt ▾ ]            (Thu gọn)
     *     Tiền hàng 450.000   |   Chiết khấu 0
     *     TỔNG THANH TOÁN            450.000 đ
     *     [ Khuyến mãi 2 ][     THANH TOÁN     ]
     * ======================================================= */

    .pos-shop-theme--mobile .pos-compact-summary__totals {
        position: fixed;
        left: 50%;
        right: auto;
        bottom: 0;
        transform: translateX(-50%);
        width: min(480px, 100%);
        max-width: 100%;
        max-height: 72vh;
        /*
         * overflow PHẢI để visible: danh sách khách hiện ra khi gõ là khối định
         * vị tuyệt đối, cho dải tự cuộn thì nó bị cắt cụt ngay mép trên.
         */
        overflow: visible;
        z-index: 30;

        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 6px;
        padding: 8px;
        margin: 0;
        background: var(--m-surface);
        border: 0;
        border-top: 1px solid var(--m-line);
        border-radius: 0;
        box-shadow: 0 -6px 18px rgba(49, 46, 129, 0.12);
        animation: dt-thanh-len 240ms ease-out both;
    }

    /*
     * Khung hình đã canh giữa bằng translateX(-50%) nên hiệu ứng phải giữ lấy
     * phép dịch đó ở cả hai đầu; viết transform: none như bản trước là dải nhảy
     * sang phải nửa khổ ngay khi chạy xong.
     */
    @keyframes dt-thanh-len {
        from { transform: translate(-50%, 10px); opacity: 0; }
        to   { transform: translateX(-50%); opacity: 1; }
    }

    /*
     * THỨ TỰ BÀY TRONG DẢI — không theo thứ tự thẻ trong HTML.
     *
     *     [Khuyến mãi 13]                          [Thu gọn]
     *     [👤 tên hoặc SĐT khách   ] [ Tiền mặt ▾ ]
     *     Tiền hàng 489.000        |  Chiết khấu 0
     *     TỔNG THANH TOÁN               489.000 đ
     *     [            THANH TOÁN                 ]
     *
     * Dải ghim đáy nên mỗi dòng thêm vào là một dòng giỏ hàng mất đi — hai ô
     * nhập ghép chung một hàng, và nút Thanh toán được trọn hàng cuối.
     */
    .pos-shop-theme--mobile .pos-compact-summary__totals > .pos-compact-menu__btn { order: 1; }
    .pos-shop-theme--mobile .pos-compact-summary__totals .pos-pay-tools { order: 2; }
    .pos-shop-theme--mobile .pos-compact-summary__totals .customer-search-container { order: 3; }
    .pos-shop-theme--mobile .pos-compact-summary__totals .pos-compact-field--payment { order: 4; }
    .pos-shop-theme--mobile .pos-compact-summary__totals .pos-pay-detail { order: 5; }
    .pos-shop-theme--mobile .pos-compact-summary__line--grand { order: 6; }
    .pos-shop-theme--mobile .pos-compact-summary__totals .pos-offset-strip { order: 7; }
    .pos-shop-theme--mobile .pos-compact-submit { order: 8; }

    /* Ô tìm khách và ô Hình thức TT chia nhau một hàng */
    .pos-shop-theme--mobile .pos-compact-summary__totals .customer-search-container {
        flex: 1 1 56%;
        min-width: 0;
        margin: 0;
        padding: 0;
    }

    /* Nhãn "Khách hàng" bỏ đi — cái hình người trong ô đã nói rồi, mà dải này
       đang phải tiết kiệm từng dòng một */
    .pos-shop-theme--mobile .pos-compact-summary__totals .customer-search-container > .pos-compact-field__label {
        display: none;
    }

    .pos-shop-theme--mobile .pos-compact-summary__totals .pos-compact-customer-search__input {
        min-height: 42px;
    }

    /*
     * Danh sách khách MỞ NGƯỢC LÊN TRÊN. Dải đã nằm sát đáy màn, mở xuống dưới
     * là chui hết ra ngoài màn hình.
     */
    .pos-shop-theme--mobile .pos-compact-summary__totals .pos-compact-customer-dropdown {
        top: auto;
        bottom: calc(100% + 6px);
        max-height: 46vh;
    }

    .pos-shop-theme--mobile .pos-compact-summary__totals .pos-compact-field--payment {
        flex: 1 1 40%;
        min-width: 0;
        display: flex;
        align-items: center;
        gap: 8px;
        margin: 0;
        padding: 0;
        border: 0;
    }

    /* Nhãn nằm ngang, và chỉ hiện khi còn chỗ — ô chọn quan trọng hơn cái nhãn */
    .pos-shop-theme--mobile .pos-compact-summary__totals .pos-compact-field--payment .pos-compact-field__label {
        display: none;
    }

    .pos-shop-theme--mobile .pos-compact-summary__totals .pos-compact-field--payment .pos-compact-input {
        flex: 1 1 auto;
        min-width: 0;
        min-height: 42px;
        font-weight: 700;
    }

    /* Chip "Thu gọn" vẫn giữ: bàn phím bật lên thì cần hạ dải xuống cho thấp */
    .pos-shop-theme--mobile .pos-compact-summary__totals .pos-pay-tools {
        flex: 1 1 auto;
        justify-content: flex-end;
        margin: 0;
    }

    /* Tiền hàng và Chiết khấu chia đôi một hàng, khỏi tốn hai dòng */
    .pos-shop-theme--mobile .pos-compact-summary__totals .pos-pay-detail {
        flex: 1 1 calc(50% - 3px);
        min-width: 0;
        margin: 0;
        padding: 0 2px;
        font-size: 12.5px;
    }

    .pos-shop-theme--mobile .pos-compact-summary__totals .pos-pay-detail strong {
        font-size: 13.5px;
    }

    .pos-shop-theme--mobile .pos-compact-summary__line--grand {
        flex: 1 1 100%;
        margin: 0;
        padding: 7px 12px 8px;
        border-radius: 10px;
        background: var(--m-accent);
        box-shadow: 0 4px 12px rgba(79, 70, 229, 0.24);
    }

    .pos-shop-theme--mobile .pos-compact-summary__line--grand strong {
        font-size: 23px;
    }

    /* Dải đối trừ chiếm nguyên một hàng: đó là mấy con số phải đọc kỹ */
    .pos-shop-theme--mobile .pos-compact-summary__totals .pos-offset-strip {
        flex: 1 1 100%;
        margin: 0;
    }

    /*
     * Hàng cuối: Khuyến mãi bó đúng bề ngang nó cần, Thanh toán ăn hết phần
     * còn lại. Thanh toán là nút bấm nhiều nhất cả ca, trên điện thoại nó phải
     * to và nằm chỗ ngón cái với tới.
     */
    /*
     * Khuyến mãi lên hàng trên cùng, cạnh chip "Thu gọn": nó là việc thỉnh
     * thoảng mới làm, không đáng chiếm chỗ của nút Thanh toán.
     */
    .pos-shop-theme--mobile .pos-compact-summary__totals > .pos-compact-menu__btn {
        flex: 0 0 auto;
        /* Vẫn phải đủ 42px như mọi thứ bấm được khác — ngón tay không nhỏ lại
           chỉ vì cái nút được xếp xuống hàng phụ */
        min-height: 42px;
        margin: 0;
        padding: 4px 12px;
        font-size: 13px;
        white-space: nowrap;
    }

    /*
     * NÚT THANH TOÁN ĂN TRỌN HÀNG CUỐI.
     *
     * Bản trước chia hàng với nút Khuyến mãi nên còn chưa tới hai phần ba bề
     * ngang — nút bấm nhiều nhất cả ca mà lại nhỏ hơn cả dòng tổng tiền.
     */
    .pos-shop-theme--mobile .pos-compact-submit {
        flex: 1 1 100%;
        min-width: 0;
        min-height: 64px;
        margin: 0;
        padding: 10px 12px;
        font-size: 22px;
        font-weight: 800;
        letter-spacing: 0.2px;
    }

    /*
     * "Thu gọn" vẫn phải thu được thật.
     *
     * Bản gốc hạ nút xuống 44px khi thu gọn, nhưng luật đó nằm trước luật ở đây
     * nên bị luật 64px này đè — bấm Thu gọn mà dải vẫn cao y nguyên. Khai lại
     * cho đúng trạng thái thu gọn: thấp hơn, nhưng vẫn đủ khổ chạm.
     */
    .pos-shop-theme--mobile .pos-compact-summary__totals.is-mini .pos-compact-submit {
        min-height: 48px;
        font-size: 17px;
    }

    /* Nút hoàn kết hợp đổi trả chữ dài gấp ba, hạ cỡ chữ cho vừa một hàng */
    .pos-shop-theme--mobile .pos-compact-submit--offset {
        font-size: 15px;
    }

    /* =========================================================
     * 10a. GỠ LỀ HAI BÊN CỦA CHỦ ĐỀ WORDPRESS
     *
     * Trang POS tự dựng <html>/<head>/<body> nhưng vẫn gọi wp_head(), nên chủ
     * đề đang bật (Twenty Twenty-Five) chèn theo bộ style toàn cục của nó —
     * trong đó có lề trái/phải cỡ 24–32px mỗi bên (theme.json: spacing 50).
     *
     * Trên máy tính để bàn thì mất chừng đó không ai để ý. Trên máy tính bảng
     * 820px thì đó là gần một phần mười màn hình, và nhìn ra là "giao diện bị
     * bó lại, không trải hết".
     *
     * Chỉ gỡ trên màn chạm (class này chỉ có ở hai giao diện đó) — giao diện
     * máy quầy giữ nguyên như đang chạy.
     * ======================================================= */

    body.pos-theme-mobile,
    body.pos-theme-mobile .wp-site-blocks {
        padding-left: 0 !important;
        padding-right: 0 !important;
        max-width: none !important;
    }

    body.pos-theme-mobile #pos-tailwind-app {
        width: 100%;
    }

    /* =========================================================
     * 10b. MÀN KIỂM HÀNG TRƯỚC KHI GỬI THUẾ — BỎ TỜ HOÁ ĐƠN BÊN PHẢI
     *
     * Màn đó chia hai: bên trái là danh sách hàng để tích, bên phải là tờ hoá
     * đơn xem trước. Bên trái chốt cứng 420px, nên trên máy tính bảng 820px thì
     * tờ hoá đơn còn chưa tới 400px: mỗi ô bảng gãy làm ba dòng, tiêu đề "HOÁ
     * ĐƠN GIÁ TRỊ GIA TĂNG" xuống dòng từng chữ — đọc không ra gì.
     *
     * Mà tờ đó chỉ để XEM THAM KHẢO, không lưu, không quyết định gì; việc phải
     * làm ở màn này là tích chọn hàng bên trái. Nên trên màn chạm bỏ hẳn nó,
     * nhường trọn bề ngang cho danh sách hàng. Cần soi tờ hoá đơn thì mở trên
     * máy tính.
     *
     * Hộp thoại này in ở GỐC TRANG, ngoài khung POS — neo vào class ở <body>.
     * ======================================================= */

    body.pos-theme-mobile .pos-tax-review__preview {
        display: none;
    }

    body.pos-theme-mobile .pos-tax-review__check {
        width: auto !important;
        flex: 1 1 auto;
        border-right: 0;
    }

    /* =========================================================
     * 11. HỘP THOẠI CHỌN KHUYẾN MÃI — BÀY NHƯ DANH SÁCH GỢI Ý
     *
     * Hộp thoại in ở GỐC TRANG, ngoài khung POS, nên phần này neo vào class ở
     * <body> (pos-theme-mobile) chứ không phải class của khung.
     *
     * Bảng gốc 10 cột, trên khổ điện thoại phải cuộn ngang mới đọc hết — mà
     * đây là lúc nhân viên đang chọn quà cho khách đứng đợi. Bày lại y như danh
     * sách gợi ý sản phẩm, mỗi dòng một thẻ, không cuộn ngang:
     *
     *     [✓] TẶNG 2   (Z) Yến sào Ban Mai - Tổ yến chưng…
     *                  201031015Z                       0đ
     *                  Lọ · tặng 2 · tồn 204
     * ======================================================= */

    body.pos-theme-mobile .pos-compact-promo-modal {
        padding: 0;
    }

    /* Hộp thoại chiếm trọn màn: chọn quà là việc cần cả màn để làm */
    body.pos-theme-mobile .pos-compact-promo-modal .pos-compact-search-modal__dialog {
        width: 100%;
        max-width: 480px;
        height: 100%;
        max-height: 100%;
        border-radius: 0;
    }

    body.pos-theme-mobile .pos-compact-promo-modal .pos-promo-table-wrap {
        overflow-x: hidden;
    }

    body.pos-theme-mobile .pos-compact-promo-modal .pos-compact-table--promo thead,
    body.pos-theme-mobile .pos-compact-promo-modal .pos-compact-table--promo colgroup,
    body.pos-theme-mobile .pos-compact-promo-modal .pos-compact-table--promo col {
        display: none;
    }

    body.pos-theme-mobile .pos-compact-promo-modal .pos-compact-table--promo,
    body.pos-theme-mobile .pos-compact-promo-modal .pos-compact-table--promo tbody {
        display: block;
        width: 100% !important;
        min-width: 0 !important;
        max-width: 100% !important;
        table-layout: auto !important;
    }

    /* Mỗi dòng khuyến mãi là một thẻ: ô tick bên trái, thông tin bên phải */
    /*
     * NĂM CỘT, KHÔNG PHẢI BA.
     *
     * Bản trước ba cột, rồi nhét cả ĐVT · SL tặng · tồn vào chung MỘT ô lưới và
     * đẩy chúng ra khỏi nhau bằng margin-left cố định. Các ô cùng một chỗ trên
     * lưới thì CHỒNG LÊN NHAU — chỉ cần một hàng có ĐVT dài hơn ("Hộp lớn") là
     * chữ đè chữ. Nay mỗi mảnh một cột thật, dài ngắn thế nào cũng tự tránh.
     *
     *   c1: ô tick   c2: ĐVT   c3: SL tặng   c4: tồn (co giãn)   c5: số tiền
     */
    body.pos-theme-mobile .pos-compact-promo-modal .pos-compact-table--promo tbody tr {
        display: grid;
        grid-template-columns: 30px auto auto minmax(0, 1fr) auto;
        align-items: center;
        gap: 2px 8px;
        padding: 10px 12px;
        border-bottom: 1px solid #E4E7EC;
    }

    body.pos-theme-mobile .pos-compact-promo-modal .pos-compact-table--promo tbody td {
        display: block;
        width: auto !important;
        min-width: 0 !important;
        max-width: none !important;
        padding: 0;
        border: 0;
        white-space: normal;
        text-align: left;
    }

    /* Ô tick: cột 1, cao trọn thẻ, to đủ để chạm */
    body.pos-theme-mobile .pos-compact-promo-modal .pos-compact-table--promo tbody td[data-promo-key="chon"] {
        grid-row: 1 / -1;
        grid-column: 1;
        justify-self: start;
    }

    body.pos-theme-mobile .pos-compact-promo-modal .pos-compact-table--promo tbody td[data-promo-key="chon"] input {
        width: 22px;
        height: 22px;
    }

    /* Hàng 1: nhãn ưu đãi + tên hàng đi liền nhau */
    body.pos-theme-mobile .pos-compact-promo-modal .pos-compact-table--promo tbody td[data-promo-key="loai"] {
        grid-row: 1;
        grid-column: 2 / 5;
        justify-self: start;
    }

    body.pos-theme-mobile .pos-compact-promo-modal .pos-compact-table--promo tbody td[data-promo-key="ten"] {
        grid-row: 2;
        grid-column: 2 / 5;
        justify-self: start;
        font-size: 13.5px;
        font-weight: 700;
        line-height: 1.3;
        color: #101828;
    }

    /* Hàng 1 bên phải: mã hàng — mốc dò hàng, để đậm màu nhấn */
    body.pos-theme-mobile .pos-compact-promo-modal .pos-compact-table--promo tbody td[data-promo-key="sku"] {
        grid-row: 1;
        grid-column: 5;
        justify-self: end;
        font-size: 12.5px;
        font-weight: 700;
        color: #4F46E5;
    }

    /* Hàng 3: ĐVT · tặng · tồn — ba cột riêng, đọc như một dòng chú thích */
    body.pos-theme-mobile .pos-compact-promo-modal .pos-compact-table--promo tbody td[data-promo-key="dvt"],
    body.pos-theme-mobile .pos-compact-promo-modal .pos-compact-table--promo tbody td[data-promo-key="sl_tang"],
    body.pos-theme-mobile .pos-compact-promo-modal .pos-compact-table--promo tbody td[data-promo-key="sl_ton"] {
        grid-row: 3;
        justify-self: start;
        width: auto !important;
        font-size: 12px;
        white-space: nowrap;
        color: #667085;
    }

    body.pos-theme-mobile .pos-compact-promo-modal .pos-compact-table--promo tbody td[data-promo-key="dvt"] {
        grid-column: 2;
    }

    body.pos-theme-mobile .pos-compact-promo-modal .pos-compact-table--promo tbody td[data-promo-key="sl_tang"] {
        grid-column: 3;
    }

    body.pos-theme-mobile .pos-compact-promo-modal .pos-compact-table--promo tbody td[data-promo-key="sl_ton"] {
        grid-column: 4 / -1;
    }

    body.pos-theme-mobile .pos-compact-promo-modal .pos-compact-table--promo tbody td[data-promo-key="sl_tang"]::before {
        content: "· tặng ";
    }

    body.pos-theme-mobile .pos-compact-promo-modal .pos-compact-table--promo tbody td[data-promo-key="sl_ton"]::before {
        content: "· tồn ";
    }

    /* Giá khuyến mãi: con số quyết định, nằm bên phải hàng 2 */
    body.pos-theme-mobile .pos-compact-promo-modal .pos-compact-table--promo tbody td[data-promo-key="gia_km"] {
        grid-row: 2;
        grid-column: 5;
        justify-self: end;
        font-size: 14.5px;
        font-weight: 800;
        color: #101828;
    }

    /*
     * Giá bán lẻ và cột "Đã chọn" giấu đi: giá lẻ đã có trong giỏ, còn số đã
     * chọn thì ô tick bên trái đã nói. Trên màn này chúng chỉ đẩy tên hàng
     * xuống dưới tầm mắt.
     */
    body.pos-theme-mobile .pos-compact-promo-modal .pos-compact-table--promo tbody td[data-promo-key="gia_le"],
    body.pos-theme-mobile .pos-compact-promo-modal .pos-compact-table--promo tbody td[data-promo-key="da_chon"] {
        display: none;
    }

    /*
     * Bỏ dòng "Enter để tiến hành thanh toán".
     *
     * Điện thoại không có bàn phím cứng để bấm Enter, mà dải đó chiếm nguyên
     * một hàng ngay trên hai nút — đẩy nút "Đóng" ra khỏi tầm nhìn. Bản gốc đã
     * ẩn nó dưới 640px (class sm:flex của Tailwind), nhưng khi xem thử trên máy
     * tính thì cửa sổ vẫn rộng nên nó hiện lại.
     */
    body.pos-theme-mobile .pos-compact-promo-modal .pos-compact-search-modal__footer > span:first-child {
        display: none !important;
    }

    /* Hai nút chia đôi hàng dưới, "Đóng" luôn thấy */
    body.pos-theme-mobile .pos-compact-promo-modal .pos-compact-search-modal__footer > div {
        flex: 1 1 100%;
        display: flex;
        gap: 8px;
    }

    body.pos-theme-mobile .pos-compact-promo-modal .pos-compact-search-modal__footer > div > button {
        flex: 1 1 0;
        justify-content: center;
    }

    /*
     * DÒNG "KHÔNG CÓ GÌ" PHẢI TRÙM CẢ HÀNG.
     *
     * Hai bảng này đã bày lại thành thẻ: mỗi hàng là một lưới 5 cột hẹp. Ô báo
     * rỗng vốn là một ô colspan="10" trải hết bảng, nay rơi vào đúng một cột
     * con con — chữ bị bẻ dọc, mỗi dòng một chữ cái, nhìn như giao diện vỡ. Đó
     * chính là cái ảnh chụp lúc đơn chưa có khuyến mãi nào.
     */
    body.pos-theme-mobile .pos-compact-promo-modal .pos-compact-table--promo tbody td.pos-compact-table__empty,
    .pos-shop-theme--mobile .pos-compact-table--search tbody td.pos-compact-table__empty {
        grid-column: 1 / -1;
        justify-self: stretch;
        width: auto !important;
        min-width: 0 !important;
        max-width: none !important;
        padding: 18px 12px;
        text-align: center;
        white-space: normal;
        color: #6B7280;
    }

    /* Ô lọc và hàng nút: cùng khổ chạm với phần còn lại của giao diện */
    body.pos-theme-mobile .pos-compact-promo-modal .pos-promo-search__input {
        min-height: 44px;
        font-size: 16px;
    }

    body.pos-theme-mobile .pos-compact-promo-modal .pos-compact-search-modal__footer {
        flex-wrap: wrap;
        gap: 8px;
        padding: 10px;
    }

    body.pos-theme-mobile .pos-compact-promo-modal .pos-compact-search-modal__footer button {
        min-height: 52px;
        font-size: 15px;
        font-weight: 700;
    }

    /* =========================================================
     * 10. MÀN RẤT HẸP (≤ 360px)
     * ======================================================= */

    @media (max-width: 360px) {
        .pos-shop-theme--mobile .pos-compact-menu {
            grid-template-columns: minmax(0, 1fr);
        }

        .pos-shop-theme--mobile .pos-compact-meta-grid,
        .pos-shop-theme--mobile .pos-compact-customer__details {
            grid-template-columns: minmax(0, 1fr);
        }

        .pos-shop-theme--mobile #pos-compact-cart-table tbody td[data-cell-key="unit"] {
            display: none;
        }

        .pos-shop-theme--mobile .pos-compact-summary__line--grand strong {
            font-size: 23px;
        }
    }

    @media (prefers-reduced-motion: reduce) {

        .pos-shop-theme--mobile .pos-compact-summary__totals,
        .pos-shop-theme--mobile .pos-m-fold__head::after {
            animation: none !important;
            transition: none !important;
        }
    }
</style>
