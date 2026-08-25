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
 * ── Phạm vi: CHỈ MÁY BÀN, mọi bề ngang dưới 1280px ────────────────────────
 *
 * Neo vào body.pos-ux-pc nên điện thoại và máy tính bảng không dính. Hai khổ
 * đó đã có bản bày riêng tự áp theo cookie đo khổ màn (xem class-tgs-pos-shop-
 * theme.php) — chồng thêm luật vào là hỏng bản của chúng.
 *
 * Chặn trên ở 1279px là cố ý: từ 1280px trở lên thẻ thanh toán CHUYỂN SANG NỔI
 * (position: absolute) và dải footer chừa sẵn padding-right 322px cho nó. Đụng
 * vào lưới footer ở khoảng đó là thẻ nổi đè lên ô nhập ngay.
 *
 * Tệp này có HAI khối, chia theo mức độ chật:
 *
 *   1025–1279px   chỉ chia lại bề ngang. KHÔNG đổi cỡ chữ, không đổi chiều cao
 *                 hàng, không đụng bảng giỏ — giữ nguyên cao thấp thì khung
 *                 98vh không bị dồn.
 *
 *   ≤ 1024px      xếp lại hẳn phần đầu theo mức cần dùng, và có hạ cỡ chữ của
 *                 ba ô chỉ đọc. Khoảng này trước đây máy bàn không bao giờ rơi
 *                 vào (kéo hẹp quá 1024 là nhảy sang bản máy tính bảng); từ khi
 *                 phép đo xét thêm điều kiện máy chạm thì nó có thật, và không
 *                 xếp lại thì phần đầu xô nhau thành ba hàng lệch lạc.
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

/* ══════════════════════════════════════════════════════════════════════════
   MÁY BÀN KÉO RẤT HẸP (≤ 1024px) — XẾP LẠI PHẦN ĐẦU THEO MỨC CẦN DÙNG
   ──────────────────────────────────────────────────────────────────────────
   Khoảng này TRƯỚC ĐÂY không tồn tại với máy bàn: kéo hẹp quá 1024px là cookie
   đo khổ màn đổi sang 'tablet' và cả trang nhảy sang bản máy tính bảng. Từ khi
   phép đo xét thêm điều kiện MÁY CHẠM (do-kho-man.php), máy bàn ở lại bản máy
   bàn ở MỌI bề ngang — nên khoảng này phải tự lo.

   Không lo thì đúng cảnh shop đang gặp: sáu ô thông tin phiếu xô nhau thành ba
   hàng lệch lạc, ô tìm hàng bị đẩy xuống góc trái với một mảng trống to bên
   cạnh.

   ── XẾP THEO CÁI GÌ ───────────────────────────────────────────────────────

   Hết chỗ thì phải chọn, mà chọn theo TẦN SUẤT DÙNG chứ không theo thứ tự
   markup:

     1. TÌM SẢN PHẨM     — chạm vào liên tục suốt ca ⇒ một hàng riêng, trọn
                            bề ngang
     2. HÌNH THỨC TT ·
        NGUỒN BÁN        — đổi theo từng đơn ⇒ giữ nguyên dáng ô chọn, chia
                            đôi một hàng
     3. Số phiếu · Ngày ·
        Ca làm việc      — CHỈ ĐỌC, liếc khi cần ⇒ ép mảnh lại thành một dải
                            ba ô nhỏ

   Nhóm 3 giữ NHÃN chứ không giấu đi: bỏ nhãn thì "CNTESTAA09526" và
   "25/08/2026 21:59" thành hai chuỗi không ai biết là gì. Chỉ hạ cỡ chữ và bỏ
   viền ô — chúng không gõ được thì cũng không cần trông như ô gõ.

   Neo vào body.pos-ux-pc nên điện thoại và máy tính bảng không dính, y như
   khối ở trên.
   ══════════════════════════════════════════════════════════════════════════ */
@media (max-width: 1024px) {

    /*
     * ── 1. Ô tìm hàng NẰM CẠNH dãy thông tin, không xếp dọc ────────────
     *
     * Bản đầu mình cho ô tìm một hàng riêng trọn bề ngang. Sai: nó đẩy phần
     * đầu thành năm hàng, và ô tìm nằm chơ vơ một mình trông không giống chỗ
     * nó vẫn đứng ở bản rộng — shop mở lên thấy lạ ngay.
     *
     * Giữ hai cột như bản rộng, chỉ đổi tỉ lệ: ô tìm co được tới 240px (vẫn
     * gõ trọn một mã hàng dài), dãy thông tin lấy phần còn lại và tự xếp hai
     * tầng bên trong. Phần đầu còn ba hàng thay vì năm.
     */
    body.pos-ux-pc .pos-compact-toolbar {
        grid-template-columns: minmax(240px, 1fr) minmax(300px, 1.35fr);
        gap: 8px;
        align-items: start;
    }

    /*
     * Lưới 6 cột để chia được cả 3 (mỗi ô 2 cột) lẫn 2 (mỗi ô 3 cột) — một
     * lưới lo hai tầng, khỏi phải dựng hai vùng chứa.
     */
    body.pos-ux-pc .pos-compact-meta-grid {
        grid-template-columns: repeat(6, minmax(0, 1fr));
        gap: 6px 8px;
    }

    /* ── 2. Ba ô CHỈ ĐỌC: một dải mảnh ở tầng trên ─────────────────────── */
    body.pos-ux-pc .pos-compact-meta-grid > .pos-compact-field:nth-child(-n+3) {
        grid-column: span 2;
    }

    body.pos-ux-pc .pos-compact-meta-grid > .pos-compact-field:nth-child(-n+3)
        .pos-compact-field__label {
        font-size: 9px;
        letter-spacing: 0;
    }

    /* Bỏ dáng ô gõ: chúng readonly, trông như ô gõ chỉ mời người ta bấm vào
       rồi thắc mắc sao không sửa được. */
    body.pos-ux-pc .pos-compact-meta-grid > .pos-compact-field:nth-child(-n+3)
        .pos-compact-input {
        min-height: 24px;
        padding: 2px 6px;
        border-color: transparent;
        background: transparent;
        box-shadow: none;
        font-size: 12px;
        font-weight: 600;
    }

    /* ── 3. Hai ô CHỌN: giữ nguyên dáng, chia đôi tầng dưới ────────────── */
    body.pos-ux-pc .pos-compact-meta-grid > .pos-compact-field:nth-child(n+4) {
        grid-column: span 3;
    }

    /*
     * ── 4. Logo + tên shop GIỮ Ở CỘT TRÁI ──────────────────────────────
     *
     * Bản đầu mình ép phần đầu về một cột, tưởng là thoáng hơn. Thật ra nó đẻ
     * thêm nguyên một hàng cho mỗi thứ: logo một hàng, menu một hàng, rồi thẻ
     * nhân viên rớt xuống hàng thứ ba nằm lệch bên phải — nhìn rời rạc.
     *
     * Nhánh ≤1024px của tệp chính đã đặt cột trái 84px cho logo; giữ nguyên
     * thế, chỉ thu tên shop lại cho vừa.
     */
    body.pos-ux-pc .pos-compact-brand__title {
        font-size: 11px;
        line-height: 1.25;
    }

    /*
     * ── 5. THẺ NHÂN VIÊN: THÔI ĐẨY SÁT MÉP PHẢI ────────────────────────
     *
     * Bản rộng cho nó `margin-left: auto` với lý do đúng: bên trái là điều
     * hướng, bên phải là "mình đang là ai / thoát ra" — hai loại việc thì tách
     * hai đầu.
     *
     * Nhưng thanh menu là flex-wrap. Hết chỗ thì `auto` không đẩy nó sang phải
     * nữa mà ĐẨY NÓ XUỐNG HẲN MỘT HÀNG RIÊNG, nằm chơ vơ dính mép phải — ăn
     * nguyên một hàng của phần đầu để bày đúng một cái tên.
     *
     * Ở khổ này bỏ `auto`, cho nó xếp ngay sau nút cuối cùng. Mất cái ý "tách
     * hai đầu", nhưng đổi lại được một hàng — mà một hàng ở phần đầu là một
     * dòng hàng của bảng giỏ.
     */
    body.pos-ux-pc .pos-compact-menu__group--account {
        margin-left: 0;
    }

    /*
     * Bỏ dòng "NHÂN VIÊN PHỤ TRÁCH" phía trên tên.
     *
     * Nó là nhãn giải thích, đọc một lần rồi thôi — mà chính nó làm thẻ rộng
     * thêm gần 90px, đúng phần khiến thẻ không đủ chỗ xếp cùng hàng với menu.
     * Tên nhân viên vẫn còn nguyên, và bấm vào vẫn ra đủ đổi mật khẩu/đăng xuất.
     */
    body.pos-ux-pc .pos-compact-account__eyebrow {
        display: none;
    }
}

/* ══════════════════════════════════════════════════════════════════════════
   MÁY BÀN HẸP HẲN (≤ 899px) — Ô TÌM HÀNG XUỐNG DƯỚI CÙNG
   ──────────────────────────────────────────────────────────────────────────
   Tới khổ này hai cột không còn nghĩa gì: cột ô tìm chỉ còn hơn 300px, mà thứ
   bung ra từ nó là một BẢNG KẾT QUẢ sáu cột (mã hàng · tên · ĐVT · tồn · giá).
   Bảng đó rộng hơn cột chứa nó nên bị cắt cụt ngay ở mép phải — nhìn thấy mỗi
   mã hàng với nửa cái tên, đúng lúc đang cần chọn hàng.

   Nên ở đây xếp dọc, và ô tìm xuống DƯỚI CÙNG chứ không lên trên:

     • Bảng kết quả bung xuống, có trọn bề ngang và trọn phần màn còn lại phía
       dưới — không còn gì chắn.
     • Ô tìm nằm sát ngay trên bảng giỏ hàng, đúng nhịp tay: gõ mã → hàng rơi
       xuống bảng ngay bên dưới.
     • Dãy thông tin phiếu (số phiếu · ngày · ca · hình thức TT · nguồn bán)
       lên trên — chúng là thứ liếc một lần đầu ca rồi thôi.

   Đảo thứ tự bằng `order`, KHÔNG đổi markup: thứ tự trong HTML đang đúng cho
   bản rộng, mà bản rộng là bản 70 shop đang dùng.
   ══════════════════════════════════════════════════════════════════════════ */
@media (max-width: 899px) {

    body.pos-ux-pc .pos-compact-toolbar {
        grid-template-columns: minmax(0, 1fr);
        gap: 6px;
    }

    body.pos-ux-pc .pos-compact-toolbar > .pos-compact-field--search {
        order: 2;
    }

    body.pos-ux-pc .pos-compact-toolbar > .pos-compact-meta-grid {
        order: 1;
    }

    /*
     * Bảng kết quả: cho nó tràn hết bề ngang phần đầu.
     *
     * Ô tìm nằm trong lưới nên hộp thả xuống bị bó theo cột của nó; ở khổ này
     * cột đó chính là cả bề ngang, nên chỉ cần gỡ trần bề rộng là đủ.
     */
    body.pos-ux-pc .pos-compact-search-dropdown {
        width: 100%;
        min-width: 0;
    }
}
</style>
