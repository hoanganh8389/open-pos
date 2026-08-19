<?php

/**
 * GIAO DIỆN BÁN HÀNG — TRUNG THU
 *
 * Gồm đúng hai thứ: một lớp ảnh nền làm chìm, và CSS đổi tông màu các khối.
 *
 * ── HAI NGUYÊN TẮC PHẢI GIỮ ────────────────────────────────────────────────
 *
 * 1. MỌI selector đều nằm dưới .pos-shop-theme--trung-thu. Tắt giao diện là
 *    sạch hoàn toàn, không sót một dòng CSS nào đi lạc sang site khác.
 *
 * 2. Nền phải CHÌM. Đây là màn hình nhân viên nhìn suốt ca để đọc mã hàng, số
 *    lượng và tiền — ảnh nổi lên là đọc số sai. Ảnh để mờ và phủ thêm một lớp
 *    trắng, chữ vẫn đen trên nền sáng như bản mặc định.
 *
 * @package tgs_pos
 */

defined('ABSPATH') || exit;

/*
 * Dùng ảnh khổ ngang làm riêng cho màn bán hàng (giữa để trống, trang trí dồn
 * ra bốn góc) — KHÔNG dùng ảnh của màn chờ. Ảnh màn chờ là khổ dọc cho một hộp
 * thoại giữa màn hình, kéo ra full màn thì trang trí đè vào giữa bảng hàng.
 */
$tgs_trung_thu_bg = TMDPOS_PLUGIN_URL . 'assets/images/anh_nen_ban_hang.webp';
?>

<style>
    /*
     * Lớp nền: cố định sau toàn bộ POS, không cuộn theo nội dung.
     * z-index 0 và các panel ở trên nó — không dùng số âm vì phần tử âm chui
     * xuống dưới nền của body và mất hút.
     */
    /*
     * Khung ngoài phải TRONG SUỐT: .pos-compact-shell có nền đặc riêng
     * (var(--pos-c-bg)), để nguyên thì nó phủ kín ảnh phía sau.
     */
    .pos-shop-theme--trung-thu {
        position: relative;
        isolation: isolate;
        background: transparent;
    }

    /*
     * MỘT lớp duy nhất: màn trắng chồng thẳng lên ảnh trong cùng một khai báo.
     *
     * Bản đầu tôi làm hai lớp — ảnh để opacity .28 rồi phủ thêm một lớp trắng
     * .72–.92 lên trên. Hai lớp mờ nhân vào nhau còn lại ~5%, nhìn như không có
     * ảnh. Gộp làm một thì con số nhìn thấy đúng bằng con số viết ra.
     */
    .pos-shop-theme--trung-thu::before {
        content: '';
        position: fixed;
        inset: 0;
        z-index: 0;
        pointer-events: none;
        /*
         * ĐẬM Ở TRÊN, NHẠT DẦN XUỐNG DƯỚI — không phải ngược lại.
         *
         * Khung POS chừa 10px viền quanh, và ở giao diện này viền đó để lộ ảnh.
         * Phần trên cùng của ảnh là chỗ đậm nhất (trời tím, trăng), nên dải 10px
         * phía trên biến thành một viền tím tách hẳn khỏi panel trắng — nhìn ra
         * như bố cục bị đẩy xuống, dù padding vẫn đều bốn phía.
         *
         * Phủ trắng mạnh ở đỉnh thì dải viền đó nhạt đi và liền với panel; phần
         * giữa và dưới — chỗ trống rộng nhất — vẫn để ảnh hiện rõ.
         */
        background-image:
            linear-gradient(180deg,
                rgba(255, 255, 255, 0.66) 0%,
                rgba(255, 255, 255, 0.40) 22%,
                rgba(255, 255, 255, 0.34) 100%),
            url('<?php echo esc_url($tgs_trung_thu_bg); ?>');
        background-size: cover;
        background-position: center;
    }

    /* Mọi khối của POS nằm TRÊN hai lớp nền */
    .pos-shop-theme--trung-thu > * {
        position: relative;
        z-index: 1;
    }

    /*
     * ĐỘ TRONG CỦA PANEL — chỗ phải cân nhắc nhất của cả giao diện.
     *
     * Panel phủ gần kín màn hình, nên panel đục bao nhiêu thì ảnh nền mất bấy
     * nhiêu. Bản đầu để 0.88/0.94: ảnh chỉ còn hở ở khe 8px giữa các panel,
     * nhìn ra như không có giao diện.
     *
     * Nhưng cũng không thể trong quá: nhân viên đọc mã hàng và tiền trên chính
     * mấy panel này cả ca. Nên chia hai mức:
     *
     *   - Panel thường (đầu trang, khách hàng): 0.72 — chữ to, ít số, cho thấy
     *     nền rõ hơn.
     *   - Panel bảng hàng: 0.86 — dày đặc số, ưu tiên đọc được.
     *
     * Không dùng backdrop-filter — máy bán ở shop phần lớn yếu, làm mờ nền theo
     * thời gian thực là cuộn bảng bị giật.
     */
    .pos-shop-theme--trung-thu .pos-compact-panel {
        background: rgba(255, 255, 255, 0.72);
        border-color: rgba(196, 181, 253, 0.6);
    }

    /*
     * BẢNG HÀNG — chỗ quyết định nhìn có ra giao diện hay không.
     *
     * Panel này phủ nguyên vùng giữa màn hình, tức là gần hết chỗ trống. Để nó
     * đục thì dù ảnh nền có tải đúng, người dùng vẫn chỉ thấy một mảng trắng và
     * kết luận là giao diện không chạy — đã xảy ra đúng như vậy.
     *
     * Nên đảo cách làm: PANEL để trong, còn nền đục chuyển xuống TỪNG DÒNG có
     * dữ liệu. Vùng trống (phần lớn thời gian) thì thấy ảnh, còn chỗ có số thì
     * vẫn có nền sáng để đọc.
     */
    .pos-shop-theme--trung-thu .pos-compact-panel--table {
        background: rgba(255, 255, 255, 0.5);
    }

    /* Hàng tiêu đề bảng: luôn đục, đây là mốc đọc cột */
    .pos-shop-theme--trung-thu .pos-compact-table thead th {
        background: rgba(247, 249, 252, 0.96);
    }

    /* Dòng có hàng: nền sáng để đọc mã và số tiền */
    .pos-shop-theme--trung-thu .pos-compact-table tbody tr td {
        background: rgba(255, 255, 255, 0.86);
    }

    /*
     * Dòng "Chưa có sản phẩm trong hoá đơn" thì KHÔNG tô — lúc đó không có số
     * nào để đọc, và đây đúng là lúc màn hình trống nhất, để lộ ảnh ra.
     */
    .pos-shop-theme--trung-thu .pos-compact-table tbody tr.pos-compact-table__empty-row td,
    .pos-shop-theme--trung-thu .pos-compact-table__empty {
        background: transparent;
    }

    /*
     * Tông tím sen — CHỈ cho các nút điều hướng chính (6 nhóm menu).
     *
     * KHÔNG tô cả .pos-compact-menu__btn: lớp đó còn có các biến thể mang bảng
     * màu riêng — Xóa giỏ (--danger, chữ xám nền trắng), Toàn cảnh (--light),
     * nút test (--tester), Kiểm tra gửi thuế (--promoted). Tô đè nền tím lên
     * mà giữ nguyên màu chữ của chúng thì chữ xám nằm trên nền tím, đọc không
     * ra — "Xóa giỏ" đã biến mất đúng như vậy.
     */
    .pos-shop-theme--trung-thu .pos-compact-menu__group-toggle {
        background: #7C3AED;
        border-color: #7C3AED;
        color: #fff;
    }

    .pos-shop-theme--trung-thu .pos-compact-menu__group-toggle:hover {
        background: #6D28D9;
        border-color: #6D28D9;
    }

    /* Kiểm tra gửi thuế: giữ kiểu nút nhạt, chỉ đổi sang tông tím */
    .pos-shop-theme--trung-thu .pos-compact-menu__btn--promoted {
        background: #F5F3FF;
        border-color: #DDD6FE;
        color: #6D28D9;
    }

    .pos-shop-theme--trung-thu .pos-compact-menu__btn--promoted:hover {
        background: #EDE9FE;
        border-color: #C4B5FD;
    }

    /*
     * Xóa giỏ là hành động phá hoại — giữ nguyên kiểu trung tính của bản gốc,
     * chỉ ép lại nền trắng cho chắc, phòng khi có rule nào khác tô đè.
     */
    .pos-shop-theme--trung-thu .pos-compact-menu__btn--danger {
        background: #FFFFFF;
        border-color: #E5E7EB;
        color: #6B7280;
    }

    .pos-shop-theme--trung-thu .pos-compact-menu__btn--danger:hover {
        background: #FEF2F2;
        border-color: #FCA5A5;
        color: #B91C1C;
    }

    .pos-shop-theme--trung-thu .pos-compact-menu__btn--child {
        background: #F5F3FF;
        border-color: #DDD6FE;
        color: #5B21B6;
    }

    .pos-shop-theme--trung-thu .pos-compact-account {
        background: rgba(255, 255, 255, 0.92);
        border-color: #DDD6FE;
    }

    .pos-shop-theme--trung-thu .pos-compact-account__avatar {
        background: #7C3AED;
    }

    /* Khối tổng tiền — điểm nhìn chính của màn hình, giữ đậm và rõ */
    .pos-shop-theme--trung-thu .pos-compact-summary__total,
    .pos-shop-theme--trung-thu .pos-compact-total-box {
        background: linear-gradient(135deg, #7C3AED 0%, #A855F7 100%);
    }

    .pos-shop-theme--trung-thu .pos-compact-customer-action {
        background: #FAF5FF;
        border-color: #D8B4FE;
        color: #6B21A8;
    }

    /* Hàng tổng của bảng hàng: hồng sen nhạt thay vàng nhạt mặc định */
    .pos-shop-theme--trung-thu .pos-compact-table tfoot,
    .pos-shop-theme--trung-thu .pos-compact-table tfoot td {
        background: rgba(250, 232, 255, 0.75);
    }

    /*
     * Máy yếu / người dùng đã tắt hiệu ứng: bỏ hẳn ảnh nền, chỉ giữ tông màu.
     * Ảnh nền là thứ trang trí, không đáng để màn bán hàng giật.
     */
    @media (prefers-reduced-motion: reduce) {
        .pos-shop-theme--trung-thu::before {
            display: none;
        }
    }

    /* Màn hẹp: ảnh nền cover trên khung dọc bị kéo méo, bỏ luôn cho gọn */
    @media (max-width: 767px) {
        .pos-shop-theme--trung-thu::before {
            display: none;
        }
    }
</style>
