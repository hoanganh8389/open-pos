<?php

/**
 * MÁY BÀN NHƯNG CỬA SỔ HẸP — dọn lại cách bày cho đỡ xô đẩy.
 *
 * ── Vì sao cần riêng một tệp ───────────────────────────────────────────────
 *
 * Nhiều shop cắm hai màn, hoặc kéo cửa sổ POS nhỏ lại để còn chỗ cho Excel /
 * phần mềm cũ bên cạnh. Bề ngang lúc đó rơi vào khoảng 1025–1279px, và đúng
 * khoảng này các luật cũ tạo ra một cảnh rất rối:
 *
 *   - Dãy thông tin phiếu có 5 ô (số phiếu · ngày · ca · hình thức TT · nguồn
 *     bán) bị ép còn 3 cột, nên 2 ô cuối rớt xuống hàng dưới và chừa một khoảng
 *     trống to bên phải. Đó là cái "xô đẩy" shop nhìn thấy.
 *   - Ô Ghi chú tổng bị bóp còn khoảng 70px: nhãn "GHI CHÚ TỔNG" xuống ba dòng,
 *     ô nhập hẹp đến mức không đọc nổi chữ mình vừa gõ.
 *
 * ── Phạm vi: CHỈ MÁY BÀN, CHỈ 1025–1279px ─────────────────────────────────
 *
 * Neo vào body.pos-ux-pc nên điện thoại và máy tính bảng không dính. Hai khổ
 * đó đã có bản bày riêng tự áp theo cookie đo khổ màn (xem class-tgs-pos-shop-
 * theme.php) — chồng thêm luật vào là hỏng bản của chúng.
 *
 * Chặn trên ở 1279px cũng là cố ý: từ 1280px trở lên thẻ thanh toán CHUYỂN
 * SANG NỔI (position: absolute) và dải footer chừa sẵn padding-right 322px cho
 * nó. Đụng vào lưới footer ở khoảng đó là thẻ nổi đè lên ô nhập ngay.
 *
 * KHÔNG đổi kích thước chữ của ô nhập, không đổi chiều cao hàng, không đụng
 * bảng giỏ hàng — chỉ chia lại bề ngang. Cao thấp giữ nguyên thì khung 100vh
 * không bị dồn.
 *
 * @package tgs_pos
 */

if (!defined('ABSPATH')) {
    exit;
}
?>
<style>
@media (min-width: 1025px) and (max-width: 1279px) {

    /* ── 1. Dãy thông tin phiếu: giữ đủ 5 ô trên MỘT hàng ─────────────── */

    /*
     * Chặn trần ô tìm hàng ở 280px. Trước đây nó ăn tới 0.9fr (gần nửa bề
     * ngang) nên 5 ô bên phải không đủ chỗ, mới phải rớt xuống hàng hai.
     * 280px vẫn đủ gõ trọn một mã hàng dài nhất (VTTB01008…).
     */
    body.pos-ux-pc .pos-compact-toolbar {
        grid-template-columns: minmax(190px, 280px) minmax(0, 1fr);
        gap: 8px;
    }

    body.pos-ux-pc .pos-compact-meta-grid {
        grid-template-columns: repeat(5, minmax(0, 1fr));
        gap: 6px;
    }

    /*
     * NHÃN KHÔNG ĐƯỢC XUỐNG DÒNG.
     *
     * Đây mới là gốc của cảm giác xô đẩy: một nhãn xuống hai dòng thì cả hàng
     * cao thêm, các ô bên cạnh bị đẩy lệch xuống, và mắt đọc thấy so le. Ép
     * một dòng thì dù chật, mọi ô vẫn thẳng hàng.
     *
     * Giảm giãn chữ và cỡ nhãn (KHÔNG giảm cỡ chữ trong ô) để nhãn dài nhất —
     * "SỐ PHIẾU XUẤT" — vẫn nằm gọn trong cột hẹp nhất.
     */
    body.pos-ux-pc .pos-compact-toolbar .pos-compact-field__label,
    body.pos-ux-pc .pos-compact-note-head .pos-compact-field__label {
        white-space: nowrap;
        letter-spacing: 0.01em;
        font-size: 10.5px;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    /* ── 2. Ô ghi chú tổng: trả lại chỗ thở ──────────────────────────── */

    /*
     * Cột phải của footer từ 280px lên 360px, và thẻ tổng tiền bên trong thu
     * từ 200px còn 180px. Ô ghi chú nhờ đó từ ~70px lên ~170px — vẫn hẹp,
     * nhưng đọc được chữ vừa gõ thay vì mỗi dòng một chữ.
     *
     * Lấy 80px này từ khối khách hàng bên trái, chỗ đó ở khổ 1025–1279 vẫn
     * còn dư (bốn ô Tên/Địa chỉ/MST/Email đang xếp lưới 2×2).
     */
    body.pos-ux-pc .pos-compact-panel--footer {
        grid-template-columns: minmax(0, 1fr) minmax(320px, 360px);
    }

    body.pos-ux-pc .pos-compact-summary {
        grid-template-columns: minmax(0, 1fr) 180px;
    }

    /*
     * Nút mở rộng chỉ còn biểu tượng. Chữ "Mở rộng" chiếm gần 50px của đúng
     * chỗ đang thiếu, mà thuộc tính title vẫn hiện chú thích khi rê chuột.
     */
    body.pos-ux-pc .pos-compact-note-expand span {
        display: none;
    }

    body.pos-ux-pc .pos-compact-note-expand {
        padding: 4px 6px;
    }
}
</style>
