<?php

/**
 * GIAO DIỆN BÁN HÀNG — QUỐC KHÁNH 2/9
 *
 * Gồm ba thứ: một lớp ảnh nền làm chìm, CSS đổi tông đỏ — vàng sao, và vài hiệu
 * ứng động rất nhẹ ở mép màn hình.
 *
 * ── BA NGUYÊN TẮC PHẢI GIỮ ─────────────────────────────────────────────────
 *
 * 1. MỌI selector đều nằm dưới .pos-shop-theme--quoc-khanh. Tắt giao diện là
 *    sạch hoàn toàn, không sót một dòng CSS nào đi lạc sang site khác.
 *
 * 2. Nền phải CHÌM. Nhân viên nhìn màn này suốt ca để đọc mã hàng, số lượng và
 *    tiền — ảnh nổi lên là đọc số sai.
 *
 * 3. HIỆU ỨNG ĐỘNG PHẢI Ở MÉP, KHÔNG Ở CHỖ CÓ SỐ.
 *
 *    Đây là chỗ khác màn chờ. Màn chờ thì người ta đứng nhìn, động nhiều một
 *    chút cũng được. Màn bán hàng thì đang gõ số lượng và đọc tiền — cái gì
 *    nhúc nhích trong tầm mắt là hút mắt khỏi con số đang đọc. Nên chỉ có: dải
 *    cờ ở mép trên trôi rất chậm, và khối tổng tiền có vệt sáng quét qua. Không
 *    đụng tới bảng hàng, ô nhập hay thanh menu.
 *
 * Chuyển động chỉ dùng transform/background-position — không dùng thuộc tính
 * bắt trình duyệt tính lại bố cục, vì máy bán ở shop phần lớn yếu.
 *
 * @package tgs_pos
 */

defined('ABSPATH') || exit;

/*
 * Ảnh khổ ngang làm riêng cho màn bán hàng (giữa để trống, trang trí dồn ra
 * hai mép) — KHÔNG dùng ảnh của màn chờ. Ảnh màn chờ là khổ dọc cho một hộp
 * thoại giữa màn hình, kéo ra full màn thì trang trí đè vào giữa bảng hàng.
 *
 * Dùng bản .webp 40 KB, không dùng PNG gốc 1,3 MB.
 */
$tgs_quoc_khanh_bg = TMDPOS_PLUGIN_URL . 'assets/images/banner_ban_hang_quoc_khanh.webp';
?>

<style>
    /*
     * Khung ngoài phải TRONG SUỐT: .pos-compact-shell có nền đặc riêng
     * (var(--pos-c-bg)), để nguyên thì nó phủ kín ảnh phía sau.
     */
    .pos-shop-theme--quoc-khanh {
        position: relative;
        isolation: isolate;
        background: transparent;
    }

    /*
     * MỘT lớp duy nhất: màn sáng chồng thẳng lên ảnh trong cùng một khai báo.
     * Không tách thành hai lớp mờ chồng nhau — hai lớp nhân vào nhau thì ảnh
     * gần như biến mất (đã mắc đúng lỗi này ở bản Trung Thu).
     *
     * ── LỚP PHỦ RẤT NHẸ, VÀ ĐẬM DẦN XUỐNG DƯỚI ─────────────────────────────
     *
     * Bản ảnh đầu tiên là nền đỏ đặc nên phải phủ trắng 0.72 ở đỉnh. Ảnh hiện
     * tại (bản thiết kế lại) ngược hẳn: nền kem rất nhạt, chỉ có dải sóng đỏ ở
     * ĐÁY. Giữ nguyên con số cũ là phủ trắng lên một tấm vốn đã trắng — ảnh coi
     * như biến mất, đúng cái lỗi đang tránh.
     *
     * Nên đảo lại: đỉnh gần như không phủ (0.20), đậm dần xuống đáy (0.46) —
     * chỗ duy nhất cần dịu bớt là dải sóng đỏ, mà đó cũng là chỗ có khối tổng
     * tiền và nút Thanh toán nằm đè lên.
     *
     * ⚠ Thay ảnh nền là phải xem lại mấy con số này: chúng đi theo độ sáng của
     * đúng tấm ảnh đang dùng, không phải hằng số dùng chung.
     */
    .pos-shop-theme--quoc-khanh::before {
        content: '';
        position: fixed;
        inset: 0;
        z-index: 0;
        pointer-events: none;
        background-image:
            linear-gradient(180deg,
                rgba(255, 250, 245, 0.20) 0%,
                rgba(255, 250, 245, 0.24) 55%,
                rgba(255, 250, 245, 0.46) 100%),
            url('<?php echo esc_url($tgs_quoc_khanh_bg); ?>');
        background-size: cover;
        background-position: center;
    }

    /* Mọi khối của POS nằm TRÊN lớp nền */
    .pos-shop-theme--quoc-khanh > * {
        position: relative;
        z-index: 1;
    }

    /*
     * DẢI CỜ Ở MÉP TRÊN — hiệu ứng động duy nhất chạy thường trực.
     *
     * Vẽ bằng gradient lặp (đỏ / vàng sao), cao 3px, trôi ngang rất chậm: một
     * vòng 24 giây. Nằm sát mép trên cùng, ngoài vùng có số, nên nhìn thấy khi
     * đưa mắt lên nhưng không chen vào lúc đang đọc bảng hàng.
     */
    .pos-shop-theme--quoc-khanh::after {
        content: '';
        position: fixed;
        top: 0;
        left: 0;
        right: 0;
        height: 3px;
        z-index: 2;
        pointer-events: none;
        background-image: repeating-linear-gradient(90deg,
                #C1121F 0px, #C1121F 46px,
                #F4A521 46px, #F4A521 78px);
        background-size: 156px 100%;
        animation: qkb-dai-co 24s linear infinite;
    }

    @keyframes qkb-dai-co {
        to { background-position: 156px 0; }
    }

    /*
     * ĐỘ TRONG CỦA PANEL — panel phủ gần kín màn hình, nên panel đục bao nhiêu
     * thì ảnh nền mất bấy nhiêu. Chia hai mức như bản Trung Thu:
     *   - Panel thường: 0.74 — chữ to, ít số.
     *   - Panel bảng hàng: 0.5 — dày đặc số, nhưng nền đọc chuyển xuống từng
     *     dòng có dữ liệu chứ không tô cả mảng.
     */
    .pos-shop-theme--quoc-khanh .pos-compact-panel {
        background: rgba(255, 255, 255, 0.74);
        border-color: rgba(224, 122, 95, 0.45);
    }

    .pos-shop-theme--quoc-khanh .pos-compact-panel--table {
        background: rgba(255, 255, 255, 0.5);
    }

    /* Hàng tiêu đề bảng: luôn đục, đây là mốc đọc cột */
    .pos-shop-theme--quoc-khanh .pos-compact-table thead th {
        background: rgba(255, 244, 238, 0.96);
        color: #8F1116;
    }

    /* Dòng có hàng: nền sáng để đọc mã và số tiền */
    .pos-shop-theme--quoc-khanh .pos-compact-table tbody tr td {
        background: rgba(255, 255, 255, 0.88);
    }

    /*
     * Dòng "Chưa có sản phẩm trong hoá đơn" thì KHÔNG tô — lúc đó không có số
     * nào để đọc, và đây đúng là lúc màn hình trống nhất, để lộ ảnh ra.
     */
    .pos-shop-theme--quoc-khanh .pos-compact-table tbody tr.pos-compact-table__empty-row td,
    .pos-shop-theme--quoc-khanh .pos-compact-table__empty {
        background: transparent;
    }

    .pos-shop-theme--quoc-khanh .pos-compact-table tbody tr:not(.pos-compact-table__empty-row):hover td {
        background: rgba(255, 240, 232, 0.94);
    }

    /* Hàng tổng của bảng hàng */
    .pos-shop-theme--quoc-khanh .pos-compact-table tfoot,
    .pos-shop-theme--quoc-khanh .pos-compact-table tfoot td {
        background: rgba(255, 232, 214, 0.82);
        color: #8F1116;
    }

    /*
     * Tông đỏ — CHỈ cho các nút điều hướng chính (6 nhóm menu).
     *
     * KHÔNG tô cả .pos-compact-menu__btn: lớp đó còn có các biến thể mang bảng
     * màu riêng — Xóa giỏ (--danger, chữ xám nền trắng), Toàn cảnh (--light),
     * nút test (--tester), Kiểm tra gửi thuế (--promoted). Tô đè nền đỏ lên mà
     * giữ nguyên màu chữ của chúng thì chữ xám nằm trên nền đỏ, đọc không ra.
     */
    .pos-shop-theme--quoc-khanh .pos-compact-menu__group-toggle {
        background: #C1121F;
        border-color: #C1121F;
        color: #fff;
    }

    .pos-shop-theme--quoc-khanh .pos-compact-menu__group-toggle:hover {
        background: #A00F1A;
        border-color: #A00F1A;
    }

    .pos-shop-theme--quoc-khanh .pos-compact-menu__group.is-open .pos-compact-menu__group-toggle {
        background: #8F1116;
        border-color: #8F1116;
    }

    .pos-shop-theme--quoc-khanh .pos-compact-menu__btn--promoted {
        background: #FFF5EE;
        border-color: #F6C9A8;
        color: #B01118;
    }

    .pos-shop-theme--quoc-khanh .pos-compact-menu__btn--promoted:hover {
        background: #FFEADC;
        border-color: #EDA97F;
    }

    /*
     * Xóa giỏ là hành động phá hoại — giữ nguyên kiểu trung tính của bản gốc.
     *
     * Ở giao diện đỏ thì việc này còn quan trọng hơn mọi bản khác: nút nguy
     * hiểm mà cũng đỏ như nút bình thường thì nó chìm nghỉm, mất luôn tác dụng
     * cảnh báo.
     */
    .pos-shop-theme--quoc-khanh .pos-compact-menu__btn--danger {
        background: #FFFFFF;
        border-color: #E5E7EB;
        color: #6B7280;
    }

    .pos-shop-theme--quoc-khanh .pos-compact-menu__btn--danger:hover {
        background: #FEF2F2;
        border-color: #FCA5A5;
        color: #B91C1C;
    }

    .pos-shop-theme--quoc-khanh .pos-compact-menu__btn--child {
        background: #FFF5EE;
        border-color: #F6C9A8;
        color: #8F1116;
    }

    .pos-shop-theme--quoc-khanh .pos-compact-account {
        background: rgba(255, 255, 255, 0.93);
        border-color: #F6C9A8;
    }

    .pos-shop-theme--quoc-khanh .pos-compact-account__avatar {
        background: #C1121F;
    }

    /* ── Nhãn và ô nhập ───────────────────────────────────────────────────── */
    .pos-shop-theme--quoc-khanh .pos-compact-field__label {
        color: #8F1116;
    }

    .pos-shop-theme--quoc-khanh .pos-compact-input:focus,
    .pos-shop-theme--quoc-khanh .pos-compact-textarea:focus,
    .pos-shop-theme--quoc-khanh .pos-compact-searchbox__input:focus {
        border-color: #D9433C;
        box-shadow: 0 0 0 3px rgba(217, 67, 60, 0.16);
    }

    /* ── Thẻ hoá đơn ──────────────────────────────────────────────────────── */
    .pos-shop-theme--quoc-khanh .pos-compact-tab.is-active {
        background: #C1121F;
        border-color: #C1121F;
        color: #FFFFFF;
    }

    /*
     * KHỐI TỔNG TIỀN — điểm nhìn chính của màn hình.
     *
     * Chỗ duy nhất còn lại được phép động, và cũng chỉ là một vệt sáng quét qua
     * mỗi 6 giây. Số tiền đứng yên, chỉ có nền sau nó sáng lướt — đọc được suốt
     * quá trình, không có khoảnh khắc nào chữ bị chìm.
     */
    .pos-shop-theme--quoc-khanh .pos-compact-summary__total,
    .pos-shop-theme--quoc-khanh .pos-compact-total-box,
    .pos-shop-theme--quoc-khanh .pos-compact-summary__line--grand {
        background: linear-gradient(135deg, #C1121F 0%, #E0492E 55%, #F4A521 100%);
        position: relative;
        overflow: hidden;
    }

    .pos-shop-theme--quoc-khanh .pos-compact-summary__total::after,
    .pos-shop-theme--quoc-khanh .pos-compact-total-box::after,
    .pos-shop-theme--quoc-khanh .pos-compact-summary__line--grand::after {
        content: '';
        position: absolute;
        top: 0;
        bottom: 0;
        width: 45%;
        pointer-events: none;
        background: linear-gradient(100deg,
                transparent 0%, rgba(255, 255, 255, 0.28) 50%, transparent 100%);
        transform: translateX(-160%);
        animation: qkb-quet-sang 6s ease-in-out infinite;
    }

    /*
     * Quét xong ở 55% rồi ĐỨNG YÊN tới hết vòng: hai phần ba thời gian màn hình
     * hoàn toàn tĩnh. Chạy liên tục không nghỉ thì thành một thứ nhấp nháy
     * thường trực ngay cạnh con số quan trọng nhất.
     */
    @keyframes qkb-quet-sang {
        0%   { transform: translateX(-160%); }
        55%  { transform: translateX(320%); }
        100% { transform: translateX(320%); }
    }

    .pos-shop-theme--quoc-khanh .pos-compact-submit {
        background: #C1121F;
    }

    .pos-shop-theme--quoc-khanh .pos-compact-submit:hover {
        background: #A00F1A;
    }

    /*
     * Nút "Xác nhận đổi trả" GIỮ NGUYÊN màu cam của bản gốc. Nó cố ý khác nút
     * Thanh toán để nhân viên không bấm nhầm — tô cho đồng bộ là xoá mất chỗ
     * khác nhau duy nhất giữa hai nút.
     */

    .pos-shop-theme--quoc-khanh .pos-compact-customer-action {
        background: #FFF5EE;
        border-color: #F6C9A8;
        color: #8F1116;
    }

    .pos-shop-theme--quoc-khanh .pos-compact-customer-action:hover {
        background: #FFEADC;
        border-color: #EDA97F;
    }

    /*
     * Máy yếu / người dùng đã tắt hiệu ứng: bỏ hẳn ảnh nền và mọi chuyển động,
     * chỉ giữ tông màu. Trang trí không đáng để màn bán hàng giật, và có người
     * thật sự bị chóng mặt vì chuyển động.
     */
    @media (prefers-reduced-motion: reduce) {

        .pos-shop-theme--quoc-khanh::before,
        .pos-shop-theme--quoc-khanh::after {
            display: none;
        }

        .pos-shop-theme--quoc-khanh .pos-compact-summary__total::after,
        .pos-shop-theme--quoc-khanh .pos-compact-total-box::after,
        .pos-shop-theme--quoc-khanh .pos-compact-summary__line--grand::after {
            display: none;
        }
    }

    /* Màn hẹp: ảnh nền cover trên khung dọc bị kéo méo, bỏ luôn cho gọn */
    @media (max-width: 767px) {
        .pos-shop-theme--quoc-khanh::before {
            display: none;
        }
    }
</style>
