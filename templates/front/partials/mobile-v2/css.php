<?php
/**
 * Toàn bộ CSS của luồng màn chạm bản 2.
 *
 * MỌI luật đều nằm dưới `.pos-mobile-v2` — tắt bản này là sạch hoàn toàn,
 * không còn một dòng nào ăn sang màn PC. Đó là ranh giới, không phải quy ước
 * cho đẹp: bản màn chạm cũ từng làm hỏng bảng giỏ hàng của máy bàn vì một luật
 * viết thiếu tiền tố.
 *
 * Bộ token khai một chỗ duy nhất ở đầu file. Muốn đổi màu chủ đạo cho cả luồng
 * thì sửa đúng một dòng --m-primary.
 *
 * @package tgs_pos
 */

defined('ABSPATH') || exit;
?>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<style id="pos-mobile-v2-css">
/* ═══════════════════════════════════════════════════════════════════════════
   BỘ TOKEN — khai một chỗ, mọi màn dùng lại
   ═══════════════════════════════════════════════════════════════════════════ */
/*
 * Khai ở <body> chứ không ở khung.
 *
 * Các hộp thoại dùng chung với màn máy bàn (chia tiền, QR, kiểm giỏ, hoá đơn)
 * được in ở GỐC TRANG, nằm NGOÀI khung .pos-mobile-v2 — token khai trong khung
 * thì chúng không với tới. Khai ở body thì cả trang cùng một bộ màu.
 */
body.pos-theme-mobile-v2 {
    --m-primary: #0B63CE;
    --m-primary-dark: #0951AC;
    --m-primary-weak: #EAF1FE;
    --m-primary-line: #BBD3F6;
    --m-success: #12A150;
    --m-success-weak: #E8F7EE;
    --m-danger: #E5484D;
    --m-danger-weak: #FDECEC;
    --m-warn: #B45309;
    --m-warn-weak: #FEF3C7;

    --m-text: #111827;
    --m-text-weak: #6B7280;
    --m-text-faint: #9CA3AF;

    --m-bg: #F2F4F7;
    --m-card: #FFFFFF;
    --m-line: #E5E7EB;
    --m-line-soft: #F1F3F5;

    --m-radius: 12px;
    --m-radius-sm: 10px;
    --m-tap: 48px;
    --m-pad: 14px;
    --m-shadow: 0 1px 2px rgba(16, 24, 40, .05);
    --m-shadow-up: 0 -4px 16px rgba(16, 24, 40, .07);

    /* Chiều cao đầu màn — dùng cho vùng cuộn của thân, khai một chỗ để hai
       con số không bao giờ lệch nhau. */
    --m-head-h: 56px;

    /*
     * ─── TRỎ --pos-accent VỀ MÀU CỦA LUỒNG NÀY ───────────────────────────
     *
     * Hộp thoại dùng chung tô nút bằng class .bg-cyan-500, mà đầu trang có một
     * luật `background-color: var(--pos-accent) !important` áp lên class đó.
     * --pos-accent mặc định là #2B5BA8 — xanh navy, lệch hẳn tông của luồng
     * này, nên nút trong hộp thoại nhìn như của một phần mềm khác.
     *
     * Đổi MỘT biến ở đây thì mọi hộp thoại dùng chung tự hợp tông: không phải
     * đi đè từng nút, không phải rải thêm !important.
     */
    --pos-accent: var(--m-primary);
}

/* Dáng của khung. Token nằm ở <body> ngay trên. */
.pos-mobile-v2 {
    font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
    color: var(--m-text);
    background: var(--m-bg);
    -webkit-font-smoothing: antialiased;
    -webkit-tap-highlight-color: transparent;
}

/* Khung chiếm trọn màn, KHÔNG cuộn cả trang: chỉ thân màn cuộn.
   Cuộn cả trang thì dải nút đáy trôi mất — thứ luôn phải thấy.

   Chiều cao do JS đặt lại khi bàn phím ảo bật lên (mobileBindKeyboard trong
   pos-mobile-flow.js). `inset: 0` chỉ là giá trị lúc chưa có bàn phím. */
.pos-mobile-v2 {
    position: fixed;
    inset: 0;
    display: flex;
    flex-direction: column;
    overflow: hidden;
    z-index: 40;
}

/*
 * ─── ĐANG GÕ: DẢI TIỀN THU GỌN LẠI ───────────────────────────────────────
 *
 * Bàn phím ăn quá nửa màn. Giữ nguyên dải tiền cao gần 180px thì phần còn lại
 * để nhìn ô đang gõ chỉ còn vài dòng.
 *
 * Chỉ giấu phần CHI TIẾT (tiền hàng, chiết khấu, hàng khuyến mãi) — con số
 * tổng và nút chốt vẫn ở lại. Đó là hai thứ người ta liếc trong lúc gõ, và
 * giấu nút chốt đi thì gõ xong lại phải tắt bàn phím mới bấm được.
 */
.pos-mobile-v2.is-keyboard .m-foot .m-sum__line,
.pos-mobile-v2.is-keyboard .m-foot .m-promo-row {
    display: none;
}

.pos-mobile-v2.is-keyboard .m-foot .m-grand {
    margin-top: 0;
    padding: 8px 14px;
}

.pos-mobile-v2.is-keyboard .m-foot .m-grand__value {
    font-size: 17px;
}

.pos-mobile-v2 *,
.pos-mobile-v2 *::before,
.pos-mobile-v2 *::after {
    box-sizing: border-box;
}

.pos-mobile-v2 button,
.pos-mobile-v2 input,
.pos-mobile-v2 select,
.pos-mobile-v2 textarea {
    font-family: inherit;
    /*
     * ─── TUYỆT ĐỐI KHÔNG KHAI `color` Ở ĐÂY ─────────────────────────────────
     *
     * Luật này nhắm vào THẺ (.pos-mobile-v2 button = 0,1,1) nên nó thắng mọi
     * class đơn (.m-btn--primary = 0,1,0). Bản trước có `color: inherit` và
     * hậu quả là:
     *   • chữ trên nút xanh mất màu trắng, thành chữ đen trên nền xanh
     *   • nút chữ xanh ở đầu màn ("Menu", "+ Tạo mới") thành chữ đen
     * Sửa CSS ở class bao nhiêu lần cũng không ăn, vì luật thua từ đầu.
     *
     * Màu chữ để từng thành phần tự khai. Thẻ button không thừa kế màu của cha
     * theo mặc định trình duyệt, nên mọi nút trong luồng này đều phải khai
     * `color` tường minh — xem khối "màu chữ mặc định" ngay dưới.
     */
}

/*
 * Màu chữ mặc định cho các nút KHÔNG mang class .m-btn (thẻ phiếu, hàng menu,
 * hàng bấm sang màn khác…). Không có dòng này thì chúng rơi về màu mặc định
 * của trình duyệt cho thẻ button — một màu đen hơi khác màu chữ của cả trang,
 * đủ để nhìn ra là lệch mà không đủ để đoán vì sao.
 */
.pos-mobile-v2 .m-ticket,
.pos-mobile-v2 .m-row,
.pos-mobile-v2 .m-menu-item,
.pos-mobile-v2 .m-action,
.pos-mobile-v2 .m-promo-row,
.pos-mobile-v2 .m-quick__btn {
    color: var(--m-text);
}

/* iOS phóng to trang khi ô nhập có cỡ chữ < 16px. Bán hàng mà màn tự nhảy
   một nhịp mỗi lần chạm vào ô tìm là hỏng thao tác. */
.pos-mobile-v2 input,
.pos-mobile-v2 select,
.pos-mobile-v2 textarea {
    font-size: 16px;
    color: var(--m-text);
}

/* ═══════════════════════════════════════════════════════════════════════════
   MÀN — mỗi màn: đầu ghim / thân cuộn / đáy ghim
   ═══════════════════════════════════════════════════════════════════════════ */
.m-screen {
    position: absolute;
    inset: 0;
    display: flex;
    flex-direction: column;
    background: var(--m-bg);
}

.m-head {
    flex: 0 0 auto;
    height: var(--m-head-h);
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 0 8px 0 4px;
    background: var(--m-card);
    border-bottom: 1px solid var(--m-line);
}

.m-head__back,
.m-head__act {
    min-width: 44px;
    height: 44px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 4px;
    border: 0;
    background: transparent;
    color: var(--m-text);
    border-radius: var(--m-radius-sm);
    cursor: pointer;
    padding: 0 10px;
}

.m-head__back svg {
    width: 22px;
    height: 22px;
}

.m-head__act {
    color: var(--m-primary);
    font-size: 14px;
    font-weight: 600;
}

/* Nút phải dạng icon: màu chữ thường, không xanh — bản vẽ để nó lặng đi cho
   tiêu đề màn nổi lên. Nút phải dạng CHỮ ("+ Thêm", "+ Tạo mới") vẫn xanh. */
.m-head__act svg {
    width: 22px;
    height: 22px;
    color: var(--m-text);
}

/*
 * Nút phải dạng "viên thuốc" — nền xanh nhạt, bo tròn, đúng nút "+ Thêm" ở bản
 * vẽ màn giỏ. Chữ trơn không đủ ra dáng một nút trên khổ này: nó nằm sát mép,
 * không có mép bao nên không ai chắc chạm vào đâu mới ăn.
 */
.m-head__act--pill {
    height: 34px;
    min-width: 0;
    padding: 0 14px;
    border-radius: 999px;
    background: var(--m-primary-weak);
    font-size: 13px;
}

.m-head__act--pill:active {
    background: var(--m-primary-line);
}

.m-head__back:active,
.m-head__act:active {
    background: var(--m-line-soft);
}

.m-head__title {
    flex: 1 1 auto;
    min-width: 0;
    font-size: 17px;
    font-weight: 700;
    letter-spacing: -.01em;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

/* Màn phụ căn giữa tiêu đề như thiết kế; màn gốc căn trái. */
.m-head--center .m-head__title {
    text-align: center;
}

/*
 * ─── HAI CHỖ DUY NHẤT CÒN CẮT CHỮ, VÀ VÌ SAO ─────────────────────────────
 *
 * Đầu màn có chiều cao cố định (dải nút ← và nút phải phải luôn nằm đúng chỗ
 * để ngón cái tìm được). Cho tiêu đề xuống dòng là cả màn xô xuống theo.
 *
 * Chấp nhận được vì ở đây KHÔNG có dữ liệu nào chỉ xuất hiện một lần: tiêu đề
 * là chữ cố định do mình đặt, còn dòng phụ chỉ nhắc lại số phiếu — thứ đã hiện
 * đầy đủ ở thẻ phiếu ngay dưới. Mọi chỗ hiện tên hàng, tên khách, ghi chú đều
 * xuống dòng cho đủ, không cắt.
 */

/* Dòng phụ dưới tiêu đề: số phiếu, ca làm việc… */
.m-head__sub {
    display: block;
    font-size: 11px;
    font-weight: 500;
    color: var(--m-text-weak);
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.m-body {
    flex: 1 1 auto;
    min-height: 0;
    overflow-y: auto;
    -webkit-overflow-scrolling: touch;
    overscroll-behavior: contain;
    padding: 12px;
    /*
     * Chừa chỗ cho dải đáy khi trình duyệt tự kéo một ô vào tầm nhìn. Không có
     * dòng này thì ô vừa gõ bị dải tiền che mất một nửa.
     */
    scroll-padding-bottom: 120px;
    scroll-padding-top: 12px;
}

.m-foot {
    flex: 0 0 auto;
    padding: 12px 12px calc(12px + env(safe-area-inset-bottom, 0px));
    background: var(--m-card);
    border-top: 1px solid var(--m-line);
    box-shadow: var(--m-shadow-up);
}

/* ═══════════════════════════════════════════════════════════════════════════
   THÀNH PHẦN CHUNG
   ═══════════════════════════════════════════════════════════════════════════ */
.m-card {
    background: var(--m-card);
    border: 1px solid var(--m-line);
    border-radius: var(--m-radius);
    box-shadow: var(--m-shadow);
}

.m-card+.m-card {
    margin-top: 10px;
}

.m-card__pad {
    padding: var(--m-pad);
}

.m-label {
    font-size: 11px;
    font-weight: 600;
    letter-spacing: .06em;
    text-transform: uppercase;
    color: var(--m-text-faint);
}

.m-checkout-customer__head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
}

.m-checkout-customer__new {
    min-height: 34px;
    padding: 0 12px;
    border: 1px solid var(--m-primary-line);
    border-radius: 10px;
    background: var(--m-primary-weak);
    color: var(--m-primary);
    font-size: 13px;
    font-weight: 700;
    white-space: nowrap;
}

.m-checkout-customer__new:active {
    background: var(--m-primary-line);
}

.m-muted {
    color: var(--m-text-weak);
    font-size: 13px;
}

/* ── Modal riêng của mobile ────────────────────────────────────────────── */
.pos-mobile-v2 .m-sheet {
    position: fixed;
    z-index: 70;
    inset: 0;
    display: flex;
    align-items: flex-end;
    background: rgba(17, 24, 39, .42);
}

.pos-mobile-v2 .m-sheet__backdrop {
    position: absolute;
    inset: 0;
    width: 100%;
    border: 0;
    background: transparent;
}

.pos-mobile-v2 .m-sheet__panel {
    position: relative;
    z-index: 1;
    display: flex;
    flex-direction: column;
    width: 100%;
    max-height: calc(100svh - 12px);
    border-radius: 18px 18px 0 0;
    background: var(--m-card);
    box-shadow: var(--m-shadow-up);
    overflow: hidden;
}

.pos-mobile-v2 .m-sheet__head {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 12px;
    padding: 16px;
    border-bottom: 1px solid var(--m-line);
}

.pos-mobile-v2 .m-sheet__title {
    color: var(--m-text);
    font-size: 18px;
    font-weight: 800;
    line-height: 1.25;
}

.pos-mobile-v2 .m-sheet__sub {
    margin-top: 3px;
    color: var(--m-text-weak);
    font-size: 13px;
}

.pos-mobile-v2 .m-sheet__sub strong {
    color: var(--m-primary);
    font-size: 16px;
}

.pos-mobile-v2 .m-sheet__close {
    display: inline-flex;
    flex: 0 0 38px;
    align-items: center;
    justify-content: center;
    width: 38px;
    height: 38px;
    padding: 0;
    border: 0;
    border-radius: 10px;
    background: var(--m-line-soft);
    color: var(--m-text-weak);
}

.pos-mobile-v2 .m-sheet__close svg {
    width: 20px;
    height: 20px;
}

.pos-mobile-v2 .m-sheet__body {
    padding: 16px;
    overflow-y: auto;
}

.pos-mobile-v2 .m-sheet__foot {
    display: flex;
    gap: 8px;
    padding: 12px 16px calc(12px + env(safe-area-inset-bottom));
    border-top: 1px solid var(--m-line);
    background: var(--m-card);
}

.pos-mobile-v2 .m-sheet__foot .m-btn {
    flex: 1 1 0;
    min-width: 0;
}

.pos-mobile-v2 .m-required {
    color: var(--m-danger);
}

.pos-mobile-v2 .m-field+.m-field {
    margin-top: 14px;
}

.pos-mobile-v2 .m-field__hint {
    margin-top: 5px;
    color: var(--m-text-weak);
    font-size: 12px;
}

.pos-mobile-v2 .m-field__error {
    margin-top: 5px;
    color: var(--m-danger);
    font-size: 12px;
    font-weight: 600;
}

.pos-mobile-v2 .m-field__optional {
    color: var(--m-text-faint);
    font-weight: 500;
    text-transform: none;
    letter-spacing: 0;
}

.pos-mobile-v2 .m-date-field {
    position: relative;
}

.pos-mobile-v2 .m-date-field .m-field__input {
    padding-right: 46px;
}

.pos-mobile-v2 .m-date-field__pick {
    position: absolute;
    top: 50%;
    right: 6px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 36px;
    height: 36px;
    padding: 0;
    border: 0;
    border-radius: 8px;
    background: transparent;
    color: var(--m-primary);
    transform: translateY(-50%) rotate(90deg);
}

.pos-mobile-v2 .m-date-field__pick svg {
    width: 19px;
    height: 19px;
}

.pos-mobile-v2 .m-date-field__native {
    position: absolute;
    width: 0;
    height: 0;
    opacity: 0;
    pointer-events: none;
}

.pos-mobile-v2 .m-existing-customer {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    margin-top: 14px;
    padding: 11px;
    border: 1px solid var(--m-warn);
    border-radius: var(--m-radius-sm);
    background: var(--m-warn-weak);
}

.pos-mobile-v2 .m-existing-customer strong,
.pos-mobile-v2 .m-existing-customer span {
    display: block;
}

.pos-mobile-v2 .m-existing-customer strong {
    color: var(--m-warn);
    font-size: 13px;
}

.pos-mobile-v2 .m-existing-customer span {
    margin-top: 2px;
    color: var(--m-text-weak);
    font-size: 12px;
}

.pos-mobile-v2 .m-existing-customer__actions {
    display: flex;
    flex: 0 0 auto;
    gap: 6px;
}

.pos-mobile-v2 .m-existing-customer .m-btn {
    flex: 0 0 auto;
    width: auto;
    min-height: 36px;
    padding: 0 10px;
    font-size: 12px;
}

.pos-mobile-v2 .m-sheet__details {
    margin-top: 16px;
    border-top: 1px solid var(--m-line);
}

.pos-mobile-v2 .m-sheet__details summary {
    padding: 14px 0;
    color: var(--m-text-weak);
    font-size: 13px;
    font-weight: 700;
    cursor: pointer;
}

.pos-mobile-v2 .m-sheet__details[open] summary {
    color: var(--m-primary);
}

.pos-mobile-v2 .m-sheet__details textarea {
    min-height: 72px;
    resize: vertical;
}

.pos-mobile-v2 .m-split-sheet {
    max-height: min(88svh, 720px);
}

.pos-mobile-v2 .m-split-sheet__body {
    padding-top: 12px;
}

.pos-mobile-v2 .m-split-hint {
    padding: 10px 12px;
    border-radius: var(--m-radius-sm);
    background: var(--m-primary-weak);
    color: var(--m-primary-dark);
    font-size: 13px;
    line-height: 1.4;
}

.pos-mobile-v2 .m-split-list {
    margin-top: 12px;
}

.pos-mobile-v2 .m-split-row {
    display: grid;
    grid-template-columns: minmax(0, 1fr) 116px;
    gap: 8px;
    padding: 9px;
    border: 1px solid var(--m-line);
    border-radius: var(--m-radius-sm);
    background: #fff;
}

.pos-mobile-v2 .m-split-row+.m-split-row {
    margin-top: 8px;
}

.pos-mobile-v2 .m-split-row.is-active {
    border-color: var(--m-primary-line);
    background: var(--m-primary-weak);
}

.pos-mobile-v2 .m-split-row__method {
    display: flex;
    align-items: center;
    min-width: 0;
    gap: 9px;
    padding: 0;
    border: 0;
    background: transparent;
    color: var(--m-text);
    font-size: 14px;
    font-weight: 700;
    text-align: left;
}

.pos-mobile-v2 .m-split-row__check {
    display: inline-flex;
    flex: 0 0 22px;
    align-items: center;
    justify-content: center;
    width: 22px;
    height: 22px;
    border: 1.5px solid var(--m-line);
    border-radius: 7px;
    color: transparent;
}

.pos-mobile-v2 .m-split-row.is-active .m-split-row__check {
    border-color: var(--m-primary);
    background: var(--m-primary);
    color: #fff;
}

.pos-mobile-v2 .m-split-row__check svg {
    width: 15px;
    height: 15px;
}

.pos-mobile-v2 .m-split-row__amount {
    width: 100%;
    min-height: 42px;
    padding: 0 10px;
    border: 1px solid var(--m-line);
    border-radius: 8px;
    background: #fff;
    color: var(--m-text);
    font-size: 15px;
    font-weight: 800;
    text-align: right;
}

.pos-mobile-v2 .m-split-row__amount:disabled {
    background: var(--m-line-soft);
    color: var(--m-text-faint);
}

.pos-mobile-v2 .m-split-row__note,
.pos-mobile-v2 .m-split-row__error {
    grid-column: 1 / -1;
    padding-left: 31px;
    font-size: 12px;
    font-weight: 600;
}

.pos-mobile-v2 .m-split-row__note {
    color: var(--m-primary);
}

.pos-mobile-v2 .m-split-row__error {
    color: var(--m-danger);
}

.pos-mobile-v2 .m-split-total {
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    gap: 10px;
    margin-top: 14px;
    padding: 10px 2px 0;
    color: var(--m-text-weak);
    font-size: 13px;
}

.pos-mobile-v2 .m-split-total>strong {
    text-align: right;
}

.pos-mobile-v2 .m-split-total.is-valid>strong {
    color: var(--m-success);
}

.pos-mobile-v2 .m-split-total.is-invalid>strong {
    color: var(--m-danger);
}

/* Modal dùng chung với màn PC: khi mở từ luồng mobile thì đổi thành bottom-sheet
   cùng token, khoảng đệm và nút thao tác của mobile v2. */
@media (max-width: 767px) {
    body.pos-theme-mobile-v2 .m-mobile-modal {
        align-items: flex-end;
        padding: 0;
    }

    body.pos-theme-mobile-v2 .m-mobile-modal__backdrop {
        background: rgba(17, 24, 39, .42);
    }

    body.pos-theme-mobile-v2 .m-mobile-modal__panel {
        width: 100%;
        max-width: none;
        max-height: calc(100svh - 12px) !important;
        margin: 0;
        border-radius: 18px 18px 0 0;
        box-shadow: var(--m-shadow-up);
        background: var(--m-card);
    }

    body.pos-theme-mobile-v2 .m-mobile-modal__head {
        position: sticky;
        top: 0;
        z-index: 1;
        min-height: 60px;
        margin: 0;
        padding: 14px 16px;
        border-color: var(--m-line);
        background: var(--m-card);
    }

    body.pos-theme-mobile-v2 .m-mobile-modal__head h2,
    body.pos-theme-mobile-v2 .m-mobile-modal__head h3 {
        color: var(--m-text);
        font-size: 18px;
        line-height: 1.25;
    }

    body.pos-theme-mobile-v2 .m-mobile-modal__x,
    body.pos-theme-mobile-v2 .m-mobile-modal__close {
        min-width: 38px;
        min-height: 38px;
        border-radius: 10px;
        color: var(--m-text-weak);
    }

    body.pos-theme-mobile-v2 .m-mobile-modal__body {
        padding: 16px;
    }

    body.pos-theme-mobile-v2 .m-mobile-modal__body input:not([type="date"]) {
        min-height: 44px;
        border-color: var(--m-line);
        border-radius: var(--m-radius-sm);
        font-size: 16px;
    }

    body.pos-theme-mobile-v2 .m-mobile-modal__foot {
        position: sticky;
        bottom: 0;
        z-index: 1;
        margin: 0;
        padding: 12px 16px calc(12px + env(safe-area-inset-bottom));
        border-color: var(--m-line);
        background: var(--m-card);
    }

    body.pos-theme-mobile-v2 .m-mobile-modal__btn {
        min-height: 48px;
        border-radius: var(--m-radius-sm);
        font-size: 15px;
        font-weight: 700;
    }

    body.pos-theme-mobile-v2 .m-mobile-modal__btn--secondary {
        border-color: var(--m-line);
        background: #fff;
        color: var(--m-text-weak);
    }

    body.pos-theme-mobile-v2 .m-mobile-modal__btn--primary {
        background: var(--m-primary) !important;
        color: #fff;
    }

    body.pos-theme-mobile-v2 .m-mobile-modal__panel--split {
        display: flex;
        flex-direction: column;
        padding: 0 !important;
        overflow: hidden !important;
    }

    body.pos-theme-mobile-v2 .m-mobile-modal--split .m-mobile-modal__panel>p,
    body.pos-theme-mobile-v2 .m-mobile-modal--split .m-mobile-modal__panel>.grid,
    body.pos-theme-mobile-v2 .m-mobile-modal--split .m-mobile-modal__panel>.flex.items-center.justify-end {
        margin-left: 14px;
        margin-right: 14px;
    }

    body.pos-theme-mobile-v2 .m-mobile-modal--split .m-mobile-modal__panel>p {
        margin-top: 12px;
        margin-bottom: 0;
        padding: 10px 12px;
        border-radius: var(--m-radius-sm);
    }

    body.pos-theme-mobile-v2 .m-mobile-modal--split .m-mobile-modal__panel>.grid {
        max-height: 42vh;
        overflow-y: auto;
    }

    body.pos-theme-mobile-v2 .m-mobile-modal--split input[type="text"] {
        min-height: 42px;
        border-radius: var(--m-radius-sm);
        font-size: 16px;
    }

    body.pos-theme-mobile-v2 .m-mobile-modal--split .m-mobile-modal__foot {
        margin-top: auto;
    }
}

/* ── Nút ───────────────────────────────────────────────────────────────── */
/*
 * Cỡ lấy theo bản thiết kế: nút chốt của mỗi màn cao 52px, chữ 16px. Trước đây
 * để 48/15 — trên máy thì "đúng thông số" nhưng đứng cạnh bản vẽ là thấy ngay
 * nó lép. Nút là thứ ngón tay tìm tới, thà to hơn một nhịp.
 */
.m-btn {
    width: 100%;
    min-height: 52px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    padding: 0 16px;
    border: 1px solid transparent;
    border-radius: var(--m-radius-sm);
    font-size: 16px;
    font-weight: 600;
    line-height: 1.2;
    cursor: pointer;
    background: var(--m-card);
    color: var(--m-text);
    transition: background .12s ease;
}

.m-btn:active {
    transform: translateY(.5px);
}

/*
 * NÚT TẮT LÀ NÚT XÁM, KHÔNG PHẢI NÚT XANH MỜ.
 *
 * Làm mờ nút màu (opacity) cho ra một thứ xanh nhợt — nhìn như sai màu chứ
 * không đọc ra là "chưa bấm được". Bản thiết kế cho nó hẳn một dáng riêng:
 * nền xám, chữ xám, không viền. Nhìn là biết đang chờ mình làm gì đó.
 */
.m-btn[disabled],
.m-btn[disabled]:active {
    background: var(--m-line-soft) !important;
    color: var(--m-text-faint) !important;
    border-color: transparent !important;
    box-shadow: none;
    opacity: 1;
    cursor: not-allowed;
    transform: none;
}

.m-btn--primary {
    background: var(--m-primary);
    color: #fff;
    font-weight: 700;
}

.m-btn--primary:active {
    background: var(--m-primary-dark);
}

.m-btn--ghost {
    background: var(--m-line-soft);
    color: var(--m-text-faint);
    border-color: transparent;
}

.m-btn--outline {
    background: #fff;
    border-color: var(--m-line);
}

.m-btn--success {
    background: #fff;
    border-color: var(--m-success);
    color: var(--m-success);
}

.m-btn--danger {
    background: #fff;
    border-color: var(--m-danger);
    color: var(--m-danger);
}

/*
 * BA NÚT MỘT HÀNG — đúng bản vẽ màn chọn hàng.
 *
 * Khổ 390px trừ lề còn ~366px cho ba nút và hai khe. Nhãn dài nhất là
 * "Chọn & thoát", nên cả hàng dùng chữ 13px, icon 14px và khe hẹp; nút giữa
 * được chia rộng hơn hai nút kia. Không cho bẻ dòng: nhãn hai dòng làm ba nút
 * cao thấp so le, nhìn như hỏng.
 */
.m-btn-row {
    display: flex;
    gap: 8px;
}

.m-btn-row .m-btn {
    flex: 1 1 0;
    min-width: 0;
    min-height: 48px;
    padding: 0 6px;
    gap: 5px;
    font-size: 13px;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.m-btn-row .m-btn svg {
    width: 14px;
    height: 14px;
}

/* Nút giữa mang nhãn dài nhất — chia cho nó phần rộng hơn */
.m-btn-row .m-btn--success {
    flex-grow: 1.25;
}

/* Icon trong nút: khai một chỗ để ba nút ở đáy màn chọn hàng không mỗi nút
   một cỡ. flex:0 0 auto để icon không bị bóp khi nhãn dài. */
.m-btn svg,
.m-head__back svg,
.m-ticket__chev svg,
.m-row__chev svg,
.m-menu-item__chev svg,
.m-cust__pick svg,
.m-prod__check svg {
    flex: 0 0 auto;
}

.m-btn svg {
    width: 17px;
    height: 17px;
}

.m-ticket__chev svg,
.m-row__chev svg,
.m-menu-item__chev svg {
    width: 18px;
    height: 18px;
    display: block;
}

.m-ticket__chev {
    display: flex;
    transition: transform .15s ease;
}

/* ── Ô tìm ─────────────────────────────────────────────────────────────── */
.m-searchrow {
    display: flex;
    gap: 8px;
    align-items: stretch;
}

/*
 * Ô tìm: NỀN TRẮNG, viền mảnh — đúng bản vẽ.
 *
 * Bản trước để nền xám cùng tông với nền màn, nên ô tìm chìm lẫn vào trang,
 * không còn ra dáng một chỗ để gõ vào. Nền trắng trên nền xám mới tách bạch
 * được "vùng nhập" với "vùng đọc".
 */
.m-search {
    flex: 1 1 auto;
    min-width: 0;
    position: relative;
    display: flex;
    align-items: center;
    background: var(--m-card);
    border: 1px solid var(--m-line);
    border-radius: var(--m-radius-sm);
    height: var(--m-tap);
    padding: 0 12px;
}

.m-search:focus-within {
    border-color: var(--m-primary);
    box-shadow: 0 0 0 3px var(--m-primary-weak);
}

.m-search__icon {
    flex: 0 0 auto;
    width: 18px;
    height: 18px;
    color: var(--m-text-faint);
}

.m-search__input {
    flex: 1 1 auto;
    min-width: 0;
    border: 0;
    outline: 0;
    background: transparent;
    padding: 0 8px;
}

.m-search__input::placeholder {
    color: var(--m-text-faint);
}

/* Ô tìm ở màn bán hàng là <button> chứ không phải <input> (xem man-ban-hang.php).
   Trình duyệt căn giữa chữ trong button, phải trả về căn trái cho giống ô nhập
   thật ở màn chọn hàng — hai màn mà ô tìm nhìn khác nhau là thấy ngay. */
button.m-search {
    text-align: left;
    cursor: text;
}

button.m-search .m-search__input {
    text-align: left;
}

.m-search__clear {
    flex: 0 0 auto;
    width: 26px;
    height: 26px;
    border: 0;
    border-radius: 50%;
    background: transparent;
    color: var(--m-text-faint);
    cursor: pointer;
}

.m-scan {
    flex: 0 0 auto;
    width: var(--m-tap);
    height: var(--m-tap);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border: 1px solid var(--m-primary-line);
    border-radius: var(--m-radius-sm);
    background: var(--m-primary-weak);
    color: var(--m-primary);
    cursor: pointer;
}

.m-scan svg {
    width: 20px;
    height: 20px;
}

/* ── Trạng thái rỗng ───────────────────────────────────────────────────── */
.m-empty {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    text-align: center;
    padding: 40px 24px;
    gap: 6px;
}

.m-empty__art {
    width: 72px;
    height: 72px;
    border-radius: 18px;
    background: #E8ECF3;
    display: flex;
    align-items: center;
    justify-content: center;
    color: var(--m-text-faint);
    margin-bottom: 10px;
}

.m-empty__art svg {
    width: 34px;
    height: 34px;
}

.m-empty__title {
    font-size: 16px;
    font-weight: 700;
}

.m-empty__desc {
    font-size: 13px;
    color: var(--m-text-weak);
    max-width: 250px;
    line-height: 1.5;
}

.m-empty .m-btn {
    width: auto;
    margin-top: 16px;
    min-height: 46px;
    padding: 0 26px;
    font-size: 15px;
}

/* ═══════════════════════════════════════════════════════════════════════════
   ĐẦU PHIẾU (số phiếu · ngày · ca · TT)
   ═══════════════════════════════════════════════════════════════════════════ */
.m-ticket {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 9px 12px;
    background: var(--m-card);
    border: 1px solid var(--m-line);
    border-radius: var(--m-radius);
    box-shadow: var(--m-shadow);
    width: 100%;
    text-align: left;
    cursor: pointer;
}

.m-ticket__body {
    flex: 1 1 auto;
    min-width: 0;
}

.m-ticket__eyebrow {
    display: block;
    font-size: 10px;
    font-weight: 600;
    letter-spacing: .07em;
    text-transform: uppercase;
    color: var(--m-text-faint);
    margin-bottom: 2px;
}

/* display:block vì hai dòng này là <span>, không phải <div> — phải vậy mới nằm
   trong <button> hợp lệ. Xem chú thích ở tgs_mv2_ticket() trong vo-man.php.
   Màu chữ ĐEN, không xanh: xanh trong luồng này là màu của thứ bấm được. */
.m-ticket__code {
    display: block;
    font-size: 14px;
    font-weight: 700;
    color: var(--m-text);
    letter-spacing: -.01em;
    line-height: 1.35;
    word-break: break-word;
}

.m-ticket__chev {
    flex: 0 0 auto;
    color: var(--m-text-faint);
}

/* Khối chi tiết phiếu mở ra khi chạm vào dải trên */
.m-ticket-more {
    margin-top: -2px;
    border: 1px solid var(--m-line);
    border-top: 0;
    border-radius: 0 0 var(--m-radius) var(--m-radius);
    background: var(--m-card);
    padding: 10px 12px 12px;
    display: grid;
    gap: 10px;
}

.m-field__label {
    display: block;
    font-size: 11px;
    font-weight: 600;
    color: var(--m-text-weak);
    margin-bottom: 4px;
}

.m-field__input,
.m-field select,
.m-field textarea {
    width: 100%;
    min-height: 42px;
    border: 1px solid var(--m-line);
    border-radius: var(--m-radius-sm);
    background: #fff;
    padding: 8px 10px;
    outline: 0;
}

.m-field__input:focus,
.m-field select:focus,
.m-field textarea:focus {
    border-color: var(--m-primary);
    box-shadow: 0 0 0 3px var(--m-primary-weak);
}

.m-field__input[readonly] {
    background: var(--m-line-soft);
    color: var(--m-text-weak);
}

.m-field textarea {
    min-height: 74px;
    resize: vertical;
}

/*
 * Ô LÝ DO XUẤT — nút + danh sách riêng, không phải <select>.
 *
 * Đóng: chỉ hiện MÃ. Mở: mỗi dòng hiện đủ MÃ + TÊN, không cắt — một
 * <select> native không tách được hai kiểu hiện thị đó (xem chú thích ở
 * bản PC, pos-layout-tailwind.php).
 */
.pos-export-reason {
    position: relative;
    min-width: 0;
}

.pos-export-reason__trigger {
    display: block;
    width: 100%;
    text-align: left;
    cursor: pointer;
    text-overflow: ellipsis;
    white-space: nowrap;
    overflow: hidden;
}

.pos-export-reason__list {
    position: absolute;
    top: calc(100% + 4px);
    left: 0;
    z-index: 50;
    min-width: 280px;
    max-width: min(420px, 92vw);
    max-height: 300px;
    overflow-y: auto;
    background: var(--m-card);
    border: 1px solid var(--m-line);
    border-radius: var(--m-radius-sm);
    box-shadow: 0 12px 28px rgba(15, 23, 42, 0.18);
    padding: 4px;
}

.pos-export-reason__item {
    display: flex;
    align-items: baseline;
    gap: 8px;
    width: 100%;
    text-align: left;
    padding: 7px 8px;
    border-radius: 6px;
    background: transparent;
    border: none;
    cursor: pointer;
    font-size: 13px;
    line-height: 1.35;
}

.pos-export-reason__item:hover,
.pos-export-reason__item:active,
.pos-export-reason__item.is-highlighted {
    background: var(--m-primary-weak);
}

.pos-export-reason__item-code {
    font-weight: 700;
    flex-shrink: 0;
    min-width: 58px;
}

.pos-export-reason__item-label {
    color: var(--m-text-weak);
    white-space: normal;
}

/* ═══════════════════════════════════════════════════════════════════════════
   DẢI "TỒN & GIÁ" — nói rõ số đang xem là tham khảo hay đã chốt
   ═══════════════════════════════════════════════════════════════════════════ */
.m-fresh {
    display: flex;
    align-items: center;
    gap: 7px;
    margin: 10px 0 8px;
    padding: 7px 10px;
    border-radius: 999px;
    font-size: 12px;
    font-weight: 500;
    background: var(--m-success-weak);
    color: #0F7A3D;
}

.m-fresh.is-syncing {
    background: var(--m-warn-weak);
    color: var(--m-warn);
}

.m-fresh__tick {
    width: 16px;
    height: 16px;
    border-radius: 50%;
    background: var(--m-success);
    color: #fff;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 10px;
    font-weight: 700;
}

.m-fresh__spin {
    width: 13px;
    height: 13px;
    border-radius: 50%;
    border: 2px solid currentColor;
    border-top-color: transparent;
    animation: m-spin .7s linear infinite;
}

@keyframes m-spin {
    to {
        transform: rotate(360deg);
    }
}

/* ═══════════════════════════════════════════════════════════════════════════
   DÒNG SẢN PHẨM Ở MÀN CHỌN
   ═══════════════════════════════════════════════════════════════════════════ */
.m-list {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.m-prod {
    /* Chạm giữ trên một dòng hay bôi đen chữ rồi bung menu copy của trình
       duyệt, che mất danh sách. Dòng này để chọn hàng, không để đọc-chép. */
    -webkit-user-select: none;
    user-select: none;
    display: flex;
    align-items: flex-start;
    gap: 10px;
    padding: 11px 12px;
    background: var(--m-card);
    border: 1px solid var(--m-line);
    border-radius: var(--m-radius);
    box-shadow: var(--m-shadow);
    cursor: pointer;
}

/* Kết quả nhúng ở màn Bán hàng dùng <button> để có ngữ nghĩa chạm đúng; reset
   kiểu mặc định của trình duyệt để nó vẫn giống dòng sản phẩm cũ. */
button.m-prod {
    width: 100%;
    color: inherit;
    font: inherit;
    text-align: left;
}

.m-prod.is-picked {
    border-color: var(--m-primary);
    background: #F7FAFF;
    box-shadow: 0 0 0 1px var(--m-primary);
}

.m-prod.is-out {
    opacity: .55;
}

.m-prod__check {
    flex: 0 0 auto;
    width: 22px;
    height: 22px;
    margin-top: 2px;
    border-radius: 50%;
    border: 2px solid var(--m-line);
    display: flex;
    align-items: center;
    justify-content: center;
    color: transparent;
}

.m-prod.is-picked .m-prod__check {
    background: var(--m-primary);
    border-color: var(--m-primary);
    color: #fff;
}

.m-prod__check svg {
    width: 13px;
    height: 13px;
}

.m-prod__body {
    flex: 1 1 auto;
    min-width: 0;
}

/* Tên hàng hiện ĐỦ, xuống dòng bao nhiêu cũng được. Cắt bằng "…" thì hai mã
   khác nhau trông y hệt nhau — đúng chỗ dễ bán nhầm nhất. */
.m-prod__name {
    font-size: 14px;
    font-weight: 600;
    line-height: 1.35;
    word-break: break-word;
}

.m-prod__sub {
    margin-top: 2px;
    font-size: 12px;
    color: var(--m-text-weak);
}

.m-prod__side {
    flex: 0 0 auto;
    text-align: right;
}

/* Tồn phải đọc được từ xa: đây là con số quyết định có bán được hay không,
   không phải chú thích. Hết tồn thì đỏ hẳn. */
.m-prod__stock {
    display: inline-block;
    padding: 2px 8px;
    border-radius: 999px;
    background: var(--m-line-soft);
    font-size: 12px;
    font-weight: 700;
    color: var(--m-text-weak);
    white-space: nowrap;
}

.m-prod__stock.is-out {
    background: var(--m-danger-weak);
    color: var(--m-danger);
}

.m-prod__price {
    margin-top: 2px;
    font-size: 15px;
    font-weight: 700;
    color: var(--m-primary);
    white-space: nowrap;
}

/* ═══════════════════════════════════════════════════════════════════════════
   DÒNG HÀNG TRONG GIỎ
   ═══════════════════════════════════════════════════════════════════════════ */
.m-line {
    display: flex;
    gap: 10px;
    padding: 11px 12px;
    background: var(--m-card);
    border: 1px solid var(--m-line);
    border-radius: var(--m-radius);
    box-shadow: var(--m-shadow);
}

/*
 * Dòng vừa thêm nháy lên một cái rồi tắt.
 *
 * Chỉ MỘT lượt, không lặp: đây là câu trả lời "món này vừa vào giỏ", nói xong
 * là thôi. Nhấp nháy kéo dài ngay trên bảng số tiền thì thành thứ phải chịu
 * đựng chứ không còn là thông tin.
 */
.m-line--moi {
    animation: tgs-mv2-dong-moi 1.1s ease-out 1;
}

@keyframes tgs-mv2-dong-moi {
    0% {
        background: var(--m-primary-weak);
        border-color: var(--m-primary);
    }

    100% {
        background: var(--m-card);
        border-color: var(--m-line);
    }
}

@media (prefers-reduced-motion: reduce) {
    .m-line--moi {
        animation: none;
    }
}

.m-line__thumb {
    flex: 0 0 auto;
    width: 46px;
    height: 46px;
    border-radius: var(--m-radius-sm);
    background: #E8ECF3;
    object-fit: cover;
}

.m-line__body {
    flex: 1 1 auto;
    min-width: 0;
}

.m-line__top {
    display: flex;
    align-items: flex-start;
    gap: 8px;
}

.m-line__name {
    flex: 1 1 auto;
    min-width: 0;
    font-size: 14px;
    font-weight: 600;
    line-height: 1.35;
}

.m-line__del {
    flex: 0 0 auto;
    width: 28px;
    height: 28px;
    margin: -4px -4px 0 0;
    border: 0;
    background: transparent;
    color: var(--m-text-faint);
    font-size: 18px;
    line-height: 1;
    cursor: pointer;
}

/*
 * Mã hàng: chữ số đều nhau (tabular-nums) và giãn nhẹ, vì mã được đọc theo
 * từng chữ số chứ không đọc thành từ — dính sát nhau là dò nhầm.
 */
.m-line__code {
    margin-top: 2px;
    font-size: 12px;
    color: var(--m-text-weak);
    font-variant-numeric: tabular-nums;
    letter-spacing: .2px;
    word-break: break-all;
}

.m-line__sub {
    margin-top: 3px;
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 4px;
    font-size: 12px;
    color: var(--m-text-weak);
}

/*
 * ─── ĐỔI ĐƠN VỊ TÍNH NGAY TRÊN DÒNG HÀNG ─────────────────────────────────
 *
 * Máy bàn cho đổi ĐVT bằng một ô chọn ngay trong bảng giỏ (cột ĐVT). Bản màn
 * chạm phải có, nếu không thì bán Lốc / Thùng đều phải chạy về máy quầy.
 *
 * Dùng ĐÚNG bộ hàm của máy bàn — getCompactSaleUnitOptions / changeSaleUnit /
 * isCompactSaleUnitEditable — nên quy đổi số lượng, kẹp tồn và tính lại giá
 * vẫn là một bộ luật duy nhất.
 *
 * Mã hàng chỉ có một ĐVT thì ô chọn tự khoá và bày như chữ thường: một ô chọn
 * mở ra chỉ để thấy đúng một dòng là một lần bấm phí.
 */
.m-unit {
    display: inline-flex;
    align-items: center;
}

.pos-mobile-v2 .m-unit__select {
    -webkit-appearance: none;
    appearance: none;
    height: 24px;
    min-height: 0;
    padding: 0 20px 0 8px;
    border: 1px solid var(--m-primary-line);
    border-radius: 6px;
    background: var(--m-primary-weak) url("data:image/svg+xml;charset=UTF-8,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%230B63CE' stroke-width='3' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M6 9l6 6 6-6'/%3E%3C/svg%3E") no-repeat right 6px center;
    background-size: 9px;
    font-size: 12px;
    font-weight: 700;
    line-height: 1;
    color: var(--m-primary);
    cursor: pointer;
}

/* Chỉ một ĐVT: bỏ hết dáng ô chọn, trả về đúng một dòng chữ như cũ. */
.pos-mobile-v2 .m-unit__select:disabled {
    height: auto;
    padding: 0;
    border-color: transparent;
    background: none;
    font-weight: 400;
    color: var(--m-text-weak);
    -webkit-text-fill-color: var(--m-text-weak);
    opacity: 1;
    cursor: default;
}

.m-line__note {
    margin-top: 3px;
    font-size: 12px;
    font-weight: 500;
    color: var(--m-primary);
    line-height: 1.4;
    word-break: break-word;
}

.m-line__foot {
    margin-top: 8px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
}

.m-line__total {
    font-size: 15px;
    font-weight: 700;
    white-space: nowrap;
}

.m-tag {
    display: inline-block;
    padding: 1px 6px;
    margin-right: 5px;
    border-radius: 5px;
    font-size: 10px;
    font-weight: 700;
    letter-spacing: .02em;
    vertical-align: 1px;
}

.m-tag--gift {
    background: var(--m-success-weak);
    color: #0F7A3D;
}

.m-tag--sale {
    background: var(--m-warn-weak);
    color: var(--m-warn);
}

.m-tag--miss {
    background: var(--m-danger-weak);
    color: var(--m-danger);
}

/* ── Bộ +/− ───────────────────────────────────────────────────────────── */
.m-qty {
    display: inline-flex;
    align-items: center;
    border: 1px solid var(--m-line);
    border-radius: 999px;
    overflow: hidden;
    background: #fff;
}

.m-qty__step {
    width: 34px;
    height: 32px;
    border: 0;
    background: transparent;
    color: var(--m-primary);
    font-size: 19px;
    line-height: 1;
    font-weight: 600;
    cursor: pointer;
}

.m-qty__step[disabled] {
    color: var(--m-text-faint);
    cursor: not-allowed;
}

/* Con số bấm được: con trỏ chữ I nói ra rằng đây là chỗ gõ, không phải nhãn */
.m-qty__val {
    min-width: 34px;
    text-align: center;
    font-size: 14px;
    font-weight: 700;
    border: 0;
    outline: 0;
    background: transparent;
    padding: 0 2px;
    cursor: text;
}

.m-qty__val:hover {
    background: var(--m-line-soft);
}

/*
 * Ô gõ số lượng.
 *
 * Phải khai đè `.pos-compact-qty-input` của bảng giỏ máy bàn — thẻ này mang cả
 * hai class (xem chú thích ở dong-gio.php), mà bản kia khai `width: 100%` cho ô
 * nằm trong một ô bảng. Ở đây nó nằm trong viên thuốc −/+ nên 100% là phá khung.
 *
 * KHÔNG khai font-size ở đây: luật `.pos-mobile-v2 input { font-size: 16px }`
 * sinh ra để iOS đừng phóng to trang mỗi lần chạm vào ô nhập, và trên điện
 * thoại thì đúng là phải giữ 16px. Máy bàn không có chuyện đó nên hạ xuống 14px
 * ở luật riêng bên dưới, cho khớp con số lúc chưa gõ.
 */
.pos-mobile-v2 .m-qty__input {
    width: 46px;
    min-width: 0;
    padding: 0 2px;
    border: 0;
    border-radius: 0;
    outline: 0;
    box-shadow: none;
    text-align: center;
    font-weight: 700;
    background: var(--m-warn-weak);
    color: var(--m-text);
}

.pos-mobile-v2--pc .m-qty__input {
    width: 44px;
    font-size: 14px;
}

/* Xem toàn giỏ: bộ −/+ co lại còn 26px, ô gõ co theo cho khỏi lệch hàng */
.pos-mobile-v2--pc .m-pc.is-cart-wide .m-qty__input {
    width: 34px;
    font-size: 13px;
}

/* ══════════════════════════════════════════════════════════════════════════
   KHỐI HÀNG — nhiều hàng bấm được nằm chung một thẻ, ngăn nhau bằng đường kẻ
   ──────────────────────────────────────────────────────────────────────────
   Dùng cho những thứ "còn chỉnh được" của hoá đơn: khách hàng, ghi chú…
   Thả rời từng cái ra nền xám thì mỗi cái một dáng, không cái nào ra dáng gì,
   và mắt không biết chúng có liên quan tới nhau không.
   ══════════════════════════════════════════════════════════════════════════ */
.m-rows {
    background: var(--m-card);
    border: 1px solid var(--m-line);
    border-radius: var(--m-radius);
    box-shadow: var(--m-shadow);
    overflow: hidden;
}

.m-row {
    width: 100%;
    display: flex;
    align-items: center;
    gap: 10px;
    min-height: var(--m-tap);
    padding: 10px 12px;
    background: transparent;
    border: 0;
    border-top: 1px solid var(--m-line-soft);
    text-align: left;
    cursor: pointer;
    color: var(--m-text);
}

/* Hàng đầu không kẻ trên. :first-of-type vì Alpine chèn <template> vào giữa —
   cùng lý do đã ghi ở .m-top. */
.m-rows>.m-row:first-of-type {
    border-top: 0;
}

.m-row:active {
    background: var(--m-line-soft);
}

.m-row__label {
    flex: 0 0 auto;
    font-size: 14px;
    font-weight: 600;
}

.m-row__value {
    flex: 1 1 auto;
    min-width: 0;
    text-align: right;
    font-size: 14px;
    color: var(--m-primary);
    font-weight: 600;
    line-height: 1.35;
    word-break: break-word;
}

.m-row__value.is-empty {
    color: var(--m-text-faint);
    font-weight: 500;
}

.m-row__chev {
    flex: 0 0 auto;
    display: flex;
    color: var(--m-text-faint);
    transition: transform .15s ease;
}

/* Thao tác không lấy lại được: chữ đỏ, không mũi tên, không giá trị bên phải */
.m-row--danger .m-row__label {
    color: var(--m-danger);
}

/* Khối mở ra ngay dưới một hàng (ô ghi chú) */
.m-row__panel {
    padding: 12px;
    border-top: 1px solid var(--m-line-soft);
}

/* ═══════════════════════════════════════════════════════════════════════════
   DẢI TIỀN Ở ĐÁY
   ═══════════════════════════════════════════════════════════════════════════ */
.m-sum__line {
    display: flex;
    align-items: baseline;
    justify-content: space-between;
    gap: 12px;
    font-size: 13px;
    padding: 3px 2px;
}

.m-sum__line span {
    color: var(--m-text-weak);
}

.m-sum__line strong {
    font-weight: 600;
}

.m-sum__line--minus strong {
    color: var(--m-primary);
}

.m-grand {
    margin-top: 8px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 12px 14px;
    border-radius: var(--m-radius-sm);
    background: var(--m-primary);
    color: #fff;
}

.m-grand__label {
    font-size: 11px;
    font-weight: 700;
    letter-spacing: .06em;
    text-transform: uppercase;
    opacity: .92;
}

.m-grand__value {
    font-size: 20px;
    font-weight: 800;
    letter-spacing: -.02em;
}

/* ═══════════════════════════════════════════════════════════════════════════
   DẢI ĐỐI TRỪ — hoá đơn đang gánh một phiếu hoàn
   ───────────────────────────────────────────────────────────────────────────
   Nền vàng nhạt, viền vàng: KHÔNG dùng màu chủ đạo và cũng không dùng đỏ.

   Màu chủ đạo thì nó chìm vào dải TỔNG THANH TOÁN ngay trên, mà hai khối này
   nói hai con số khác nhau — chìm vào nhau là nguồn gốc của việc thu nhầm.
   Đỏ thì đọc ra là lỗi, trong khi đây là một tình huống bán hàng bình thường.
   Vàng = "để ý, hoá đơn này khác thường", đúng nghĩa cần nói.
   ═══════════════════════════════════════════════════════════════════════════ */
.m-offset {
    margin-top: 8px;
    padding: 8px 10px;
    border: 1px solid var(--m-warn-line, #FDE68A);
    border-radius: var(--m-radius-sm);
    background: var(--m-warn-weak);
}

.m-offset__head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    margin-bottom: 5px;
}

.m-offset__title {
    font-size: 12px;
    font-weight: 800;
    letter-spacing: .01em;
    color: var(--m-warn);
}

/* Đường thoát: dáng chữ có gạch chân, không dáng nút — nó là việc HIẾM làm,
   để nó trông như nút thì nó tranh mắt với nút chốt ngay bên dưới. */
.m-offset__drop {
    flex: 0 0 auto;
    padding: 0;
    border: 0;
    background: none;
    font-size: 11.5px;
    font-weight: 600;
    color: var(--m-text-weak);
    text-decoration: underline;
    cursor: pointer;
}

.m-offset__drop:hover {
    color: var(--m-danger);
}

.m-offset__line {
    display: flex;
    align-items: baseline;
    justify-content: space-between;
    gap: 10px;
    padding: 1px 0;
    font-size: 12px;
    color: var(--m-text-weak);
}

/* Mã phiếu hoàn đọc theo từng chữ số — xem .m-line__code */
.m-offset__line strong {
    font-weight: 700;
    color: var(--m-text);
    font-variant-numeric: tabular-nums;
    letter-spacing: .2px;
}

.m-offset__minus {
    color: var(--m-success) !important;
}

/*
 * Dòng kết quả: con số nhân viên thật sự đọc.
 *
 * Kẻ một vạch phân cách phía trên và in đậm hơn hẳn hai dòng trên — hai dòng
 * kia là số liệu, dòng này là việc phải làm.
 */
.m-offset__result {
    margin-top: 5px;
    padding-top: 5px;
    border-top: 1px dashed var(--m-warn-line, #FDE68A);
    display: flex;
    align-items: baseline;
    justify-content: space-between;
    gap: 10px;
    font-size: 13px;
    font-weight: 700;
    color: var(--m-text);
}

.m-offset__result strong {
    font-size: 15px;
    font-weight: 800;
}

/* Thu thêm và trả lại là hai việc ngược nhau — phải khác màu, không chỉ khác
   chữ: lúc quầy đông thì mắt bắt màu trước khi kịp đọc. */
.m-offset__result.is-collect strong {
    color: var(--m-warn);
}

.m-offset__result.is-refund strong {
    color: var(--m-danger);
}

.m-offset__note {
    margin-top: 4px;
    font-size: 11px;
    color: var(--m-text-weak);
    line-height: 1.4;
}

/* Câu nói vì sao nút đang xám: đậm hơn câu nhắc tiền mặt, vì nó là thứ đang
   CHẶN người dùng chứ không phải một lời dặn đọc cho biết. */
.m-offset__note--warn {
    font-weight: 700;
    color: var(--m-warn);
}

.m-promo-row {
    margin-top: 8px;
    width: 100%;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    min-height: 48px;
    padding: 0 14px;
    border: 1px solid var(--m-line);
    border-radius: var(--m-radius-sm);
    background: #fff;
    font-size: 14px;
    font-weight: 600;
    cursor: pointer;
}

.m-promo-row__right {
    display: flex;
    align-items: center;
    gap: 4px;
    min-width: 0;
}

.m-promo-row__state {
    font-size: 13px;
    color: var(--m-primary);
    font-weight: 600;
}

.m-promo-row__state.is-empty {
    color: var(--m-text-faint);
    font-weight: 500;
}

/*
 * ─── KHE HỞ TRÊN NÚT CHỐT — CHỈ CHO NÚT ĐỨNG MỘT MÌNH ────────────────────
 *
 * Bản trước viết `.m-foot .m-btn--primary { margin-top: 8px }`. Nó vơ luôn cả
 * nút xanh nằm TRONG hàng ba nút của màn chọn hàng: hàng đó là flex, các nút
 * kéo dãn bằng nhau, nên nút bị đẩy xuống 8px thành ra thấp hơn hai nút bên
 * cạnh đúng 8px. Nhìn ra ngoài là "ba nút lệch chiều cao" mà sờ vào CSS của
 * nút thì chẳng thấy gì sai.
 *
 * Nay chỉ nhắm đúng hai chỗ cần: nút ngay sau hàng khuyến mãi, và nút thứ hai
 * đứng ngay sau một nút khác. Dấu `>` giữ nó không với vào trong hàng nút.
 */
.m-foot>.m-promo-row+.m-btn,
.m-foot>.m-btn+.m-btn {
    margin-top: 8px;
}

/* ═══════════════════════════════════════════════════════════════════════════
   MÀN CHỌN KHÁCH
   ═══════════════════════════════════════════════════════════════════════════ */
.m-cust {
    width: 100%;
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 12px;
    background: var(--m-card);
    border: 0;
    border-bottom: 1px solid var(--m-line-soft);
    color: inherit;
    font: inherit;
    text-align: left;
    cursor: pointer;
}

.m-cust:first-of-type {
    border-radius: var(--m-radius) var(--m-radius) 0 0;
}

.m-cust:last-of-type {
    border-radius: 0 0 var(--m-radius) var(--m-radius);
    border-bottom: 0;
}

.m-cust__ava {
    flex: 0 0 auto;
    width: 38px;
    height: 38px;
    border-radius: 50%;
    background: var(--m-primary-weak);
    color: var(--m-primary);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 13px;
    font-weight: 700;
}

.m-cust__body {
    flex: 1 1 auto;
    min-width: 0;
}

.m-cust__name {
    font-size: 14px;
    font-weight: 600;
}

.m-cust__meta {
    margin-top: 1px;
    font-size: 12px;
    color: var(--m-text-weak);
    line-height: 1.4;
    word-break: break-word;
}

.m-cust__pick {
    flex: 0 0 auto;
    width: 22px;
    height: 22px;
    border-radius: 50%;
    border: 2px solid var(--m-line);
    display: flex;
    align-items: center;
    justify-content: center;
    color: transparent;
}

.m-cust.is-picked .m-cust__pick {
    background: var(--m-primary);
    border-color: var(--m-primary);
    color: #fff;
}

.m-cust__pick svg {
    width: 13px;
    height: 13px;
}

/* ═══════════════════════════════════════════════════════════════════════════
   MÀN KHUYẾN MÃI
   ═══════════════════════════════════════════════════════════════════════════ */
.m-promo {
    display: flex;
    align-items: flex-start;
    gap: 10px;
    padding: 12px;
    background: var(--m-card);
    border: 1px solid var(--m-line);
    border-radius: var(--m-radius);
    box-shadow: var(--m-shadow);
    cursor: pointer;
}

.m-promo.is-picked {
    border-color: var(--m-primary);
    background: #F7FAFF;
    box-shadow: 0 0 0 1px var(--m-primary);
}

.m-promo.is-off {
    opacity: .5;
}

.m-promo__body {
    flex: 1 1 auto;
    min-width: 0;
}

.m-promo__name {
    font-size: 14px;
    font-weight: 600;
    line-height: 1.35;
}

.m-promo__desc {
    margin-top: 3px;
    font-size: 12px;
    color: var(--m-text-weak);
    line-height: 1.45;
}

.m-promo__amt {
    flex: 0 0 auto;
    font-size: 14px;
    font-weight: 700;
    color: var(--m-primary);
    white-space: nowrap;
}

.m-promo__amt.is-gift {
    color: var(--m-success);
}

/* ═══════════════════════════════════════════════════════════════════════════
   MÀN THU TIỀN
   ═══════════════════════════════════════════════════════════════════════════ */
.m-pay-recap {
    padding: var(--m-pad);
}

.m-pay-recap .m-sum__line {
    font-size: 14px;
}

.m-pay-due {
    margin-top: 10px;
    padding-top: 10px;
    border-top: 1px dashed var(--m-line);
    display: flex;
    align-items: baseline;
    justify-content: space-between;
}

.m-pay-due span {
    font-size: 14px;
    font-weight: 700;
}

.m-pay-due strong {
    font-size: 22px;
    font-weight: 800;
    letter-spacing: -.02em;
}

/* Danh mục hình thức thanh toán do từng shop khai, có shop bốn năm mục và nhãn
   dài ("Chuyển khoản", "Quét mã QR"…). Bốn nút chia đều trên khổ 390px thì chữ
   bị bóp tới mức không đọc nổi — cho xuống hàng, mỗi hàng tối đa hai nút. */
.m-seg {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
}

.m-seg__btn {
    flex: 1 1 calc(50% - 4px);
    min-width: 0;
    min-height: 46px;
    padding: 0 10px;
    border: 1px solid var(--m-line);
    border-radius: var(--m-radius-sm);
    background: var(--m-line-soft);
    color: var(--m-text-weak);
    font-size: 14px;
    font-weight: 600;
    line-height: 1.25;
    cursor: pointer;
}

.m-seg__btn.is-on {
    background: #fff;
    border-color: var(--m-primary);
    color: var(--m-primary);
    box-shadow: 0 0 0 1px var(--m-primary);
}

.m-cash-input {
    width: 100%;
    min-height: 52px;
    border: 1px solid var(--m-primary);
    border-radius: var(--m-radius-sm);
    background: #fff;
    padding: 8px 12px;
    font-size: 20px;
    font-weight: 700;
    outline: 0;
}

.m-cash-input:focus {
    box-shadow: 0 0 0 3px var(--m-primary-weak);
}

.m-change {
    margin-top: 10px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 10px 12px;
    border-radius: var(--m-radius-sm);
    background: var(--m-primary-weak);
}

.m-change span {
    font-size: 13px;
    font-weight: 600;
    color: var(--m-primary);
}

.m-change strong {
    font-size: 16px;
    font-weight: 800;
    color: var(--m-primary);
}

.m-quick {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    margin-top: 10px;
}

.m-quick__btn {
    flex: 1 1 auto;
    min-height: 40px;
    padding: 0 12px;
    border: 1px solid var(--m-line);
    border-radius: 999px;
    background: #fff;
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
}

/* ═══════════════════════════════════════════════════════════════════════════
   MÀN TỔNG QUAN
   ═══════════════════════════════════════════════════════════════════════════ */
.m-hero {
    padding: 16px;
    border-radius: var(--m-radius);
    background: linear-gradient(135deg, var(--m-primary) 0%, #2E7BE0 100%);
    color: #fff;
}

.m-hero__eyebrow {
    font-size: 11px;
    font-weight: 600;
    letter-spacing: .07em;
    text-transform: uppercase;
    opacity: .85;
}

.m-hero__value {
    margin-top: 4px;
    font-size: 28px;
    font-weight: 800;
    letter-spacing: -.02em;
}

.m-hero__sub {
    margin-top: 2px;
    font-size: 12px;
    opacity: .88;
}

.m-hero__row {
    margin-top: 14px;
    display: flex;
    gap: 10px;
}

.m-hero__cell {
    flex: 1 1 0;
    background: rgba(255, 255, 255, .14);
    border-radius: var(--m-radius-sm);
    padding: 9px 10px;
}

.m-hero__cell b {
    display: block;
    font-size: 16px;
    font-weight: 700;
}

.m-hero__cell i {
    font-style: normal;
    font-size: 11px;
    opacity: .85;
}

.m-stats {
    margin-top: 10px;
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 10px;
}

.m-stat {
    padding: 12px;
    background: var(--m-card);
    border: 1px solid var(--m-line);
    border-radius: var(--m-radius);
    box-shadow: var(--m-shadow);
}

.m-stat__label {
    font-size: 11px;
    font-weight: 600;
    color: var(--m-text-weak);
}

.m-stat__value {
    margin-top: 3px;
    font-size: 18px;
    font-weight: 700;
    letter-spacing: -.01em;
}

.m-stat__value.is-danger {
    color: var(--m-danger);
}

.m-section-head {
    margin: 16px 2px 8px;
    display: flex;
    align-items: baseline;
    justify-content: space-between;
}

.m-section-head h3 {
    font-size: 14px;
    font-weight: 700;
    margin: 0;
}

.m-section-head button {
    border: 0;
    background: transparent;
    padding: 0;
    font-size: 13px;
    font-weight: 600;
    color: var(--m-primary);
    cursor: pointer;
}

/* ══════════════════════════════════════════════════════════════════════════
   NÚT LÊN ĐẦU
   ──────────────────────────────────────────────────────────────────────────
   `sticky` ở cuối vùng cuộn: nó tự dính đáy khung nhìn trong lúc cuộn, mà
   không cần biết dải nút đáy cao bao nhiêu. Ghim tuyệt đối theo số đo thì
   hôm nay vừa, mai đổi nhãn nút đáy là hai thứ đè lên nhau.

   Khung bọc để `pointer-events: none` — chạm vào khoảng trống bên trái nút vẫn
   xuyên xuống nội dung bên dưới, chỉ mình cái nút ăn chạm.
   ══════════════════════════════════════════════════════════════════════════ */
.m-totop {
    position: sticky;
    bottom: 6px;
    display: flex;
    justify-content: flex-end;
    pointer-events: none;
}

.m-totop__btn {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    min-height: 40px;
    padding: 0 14px;
    border: 1px solid var(--m-line);
    border-radius: 999px;
    background: var(--m-card);
    box-shadow: 0 4px 14px rgba(16, 24, 40, .16);
    font-size: 13px;
    font-weight: 700;
    color: var(--m-primary);
    cursor: pointer;
    pointer-events: auto;
}

/* Mũi tên "quay lại" xoay đứng lên thành mũi tên "lên trên" — đỡ phải nuôi
   thêm một hình vẽ chỉ khác mỗi góc quay. */
.m-totop__btn svg {
    width: 16px;
    height: 16px;
    transform: rotate(90deg);
}


/* Dòng tiêu đề của một nhóm hàng ở màn tổng quan */
.m-group-head {
    display: flex;
    align-items: baseline;
    justify-content: space-between;
    gap: 10px;
    margin: 0 2px 6px;
    font-size: 11px;
    font-weight: 700;
    letter-spacing: .05em;
    text-transform: uppercase;
    color: var(--m-text-weak);
    word-break: break-word;
}

.m-group-head__qty {
    flex: 0 0 auto;
    font-size: 11px;
    font-weight: 600;
    color: var(--m-text-faint);
    text-transform: none;
    letter-spacing: 0;
}


.m-top {
    display: flex;
    align-items: flex-start;
    gap: 10px;
    padding: 12px;
    background: var(--m-card);
    border-bottom: 1px solid var(--m-line-soft);
}

/*
 * :first-of-type chứ KHÔNG :first-child.
 *
 * Alpine dựng danh sách bằng <template x-for>, và thẻ <template> đó là con đầu
 * tiên của khối — nên :first-child không bao giờ trúng dòng nào, bo góc và ô
 * số thứ tự màu xanh đều mất mà chẳng có lỗi nào báo. :first-of-type tính theo
 * loại thẻ (div) nên bỏ qua <template>.
 */
.m-top:first-of-type {
    border-radius: var(--m-radius) var(--m-radius) 0 0;
}

.m-top:last-of-type {
    border-radius: 0 0 var(--m-radius) var(--m-radius);
    border-bottom: 0;
}

.m-top__rank {
    flex: 0 0 auto;
    width: 24px;
    height: 24px;
    margin-top: 1px;
    border-radius: 7px;
    background: var(--m-line-soft);
    color: var(--m-text-weak);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 12px;
    font-weight: 700;
}

.m-top:first-of-type .m-top__rank {
    background: var(--m-primary);
    color: #fff;
}

.m-top__body {
    flex: 1 1 auto;
    min-width: 0;
}

/* Tên hàng XUỐNG DÒNG cho đủ — không cắt. Xem chú thích ở man-tong-quan.php. */
.m-top__name {
    font-size: 14px;
    font-weight: 600;
    line-height: 1.4;
    word-break: break-word;
}

.m-top__meta {
    margin-top: 2px;
    font-size: 12px;
    color: var(--m-text-weak);
}

.m-top__chips {
    margin-top: 7px;
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
}

/* Thẻ số: đọc lướt là ra, khỏi dò giữa một dòng chữ xám */
.m-chip {
    display: inline-block;
    padding: 3px 9px;
    border-radius: 999px;
    font-size: 12px;
    font-weight: 700;
    line-height: 1.4;
    white-space: nowrap;
}

.m-chip--sold {
    background: var(--m-primary-weak);
    color: var(--m-primary);
}

.m-chip--stock {
    background: var(--m-success-weak);
    color: #0F7A3D;
}

.m-chip--out {
    background: var(--m-danger-weak);
    color: var(--m-danger);
}

.m-actions {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 10px;
}

.m-action {
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    gap: 8px;
    padding: 14px 12px;
    background: var(--m-card);
    border: 1px solid var(--m-line);
    border-radius: var(--m-radius);
    box-shadow: var(--m-shadow);
    text-align: left;
    cursor: pointer;
}

.m-action--wide {
    grid-column: span 2;
    flex-direction: row;
    align-items: center;
}

.m-action__ico {
    width: 36px;
    height: 36px;
    border-radius: var(--m-radius-sm);
    background: var(--m-primary-weak);
    color: var(--m-primary);
    display: flex;
    align-items: center;
    justify-content: center;
}

.m-action__ico svg {
    width: 19px;
    height: 19px;
}

.m-action__name {
    font-size: 14px;
    font-weight: 600;
}

.m-action__desc {
    font-size: 11px;
    color: var(--m-text-weak);
}

.m-action--go .m-action__ico {
    background: var(--m-primary);
    color: #fff;
}

/* ═══════════════════════════════════════════════════════════════════════════
   MÀN MENU TÁC VỤ
   ═══════════════════════════════════════════════════════════════════════════ */
.m-menu-sec {
    margin-bottom: 14px;
}

.m-menu-sec__title {
    margin: 0 2px 7px;
    font-size: 11px;
    font-weight: 700;
    letter-spacing: .07em;
    text-transform: uppercase;
    color: var(--m-text-faint);
}

.m-menu-item {
    width: 100%;
    display: flex;
    align-items: center;
    gap: 11px;
    min-height: var(--m-tap);
    padding: 10px 12px;
    background: var(--m-card);
    border: 0;
    border-bottom: 1px solid var(--m-line-soft);
    text-align: left;
    cursor: pointer;
}

.m-menu-sec .m-menu-item:first-of-type {
    border-radius: var(--m-radius) var(--m-radius) 0 0;
}

.m-menu-sec .m-menu-item:last-of-type {
    border-radius: 0 0 var(--m-radius) var(--m-radius);
    border-bottom: 0;
}

.m-menu-item__ico {
    flex: 0 0 auto;
    width: 32px;
    height: 32px;
    border-radius: 9px;
    background: var(--m-primary-weak);
    color: var(--m-primary);
    display: flex;
    align-items: center;
    justify-content: center;
}

.m-menu-item__ico svg {
    width: 17px;
    height: 17px;
}

.m-menu-item__name {
    flex: 1 1 auto;
    min-width: 0;
    font-size: 14px;
    font-weight: 500;
}

.m-menu-item__chev {
    flex: 0 0 auto;
    color: var(--m-text-faint);
}

.m-user {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 14px;
    background: var(--m-card);
    border: 1px solid var(--m-line);
    border-radius: var(--m-radius);
    margin-bottom: 14px;
}

.m-user__ava {
    width: 42px;
    height: 42px;
    border-radius: 50%;
    background: var(--m-primary);
    color: #fff;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 15px;
    font-weight: 700;
}

.m-user__body {
    flex: 1 1 auto;
    min-width: 0;
}

.m-user__name {
    font-size: 15px;
    font-weight: 700;
}

.m-user__shop {
    font-size: 12px;
    color: var(--m-text-weak);
}

/* ═══════════════════════════════════════════════════════════════════════════
   TAB HOÁ ĐƠN — nhiều khách cùng lúc
   ═══════════════════════════════════════════════════════════════════════════ */
.m-tabs {
    display: flex;
    align-items: center;
    gap: 6px;
    margin-bottom: 10px;
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
    scrollbar-width: none;
}

.m-tabs::-webkit-scrollbar {
    display: none;
}

.m-tab {
    flex: 0 0 auto;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    height: 32px;
    padding: 0 12px;
    border: 1px solid var(--m-line);
    border-radius: 999px;
    background: #fff;
    font-size: 13px;
    font-weight: 600;
    color: var(--m-text-weak);
    cursor: pointer;
}

.m-tab.is-on {
    background: var(--m-primary);
    border-color: var(--m-primary);
    color: #fff;
}

/* Nhãn là tên khách nên dài ngắn thất thường — kẹp lại kẻo một giỏ đẩy hết
   dải sang phải. Tên đầy đủ vẫn đọc được ở hàng Khách hàng trong giỏ. */
.m-tab>span:first-child {
    max-width: 140px;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.m-tab__x {
    opacity: .7;
    font-size: 15px;
    line-height: 1;
}

.m-tab--add {
    width: 32px;
    padding: 0;
    justify-content: center;
    font-size: 17px;
}

/* ═══════════════════════════════════════════════════════════════════════════
   MÁY TÍNH BẢNG — cùng bộ màn, chỉ nới bề ngang
   ═══════════════════════════════════════════════════════════════════════════ */
.pos-mobile-v2--tablet {
    --m-head-h: 60px;
    --m-tap: 52px;
}

/*
 * ─── CANH GIỮA: ĐỆM HAI BÊN, KHÔNG PHẢI max-width ────────────────────────
 *
 * Bản trước kẹp `max-width: 720px` cho .m-body và cho TỪNG THẺ CON của .m-foot.
 * Hai chỗ đó không cùng một mốc: .m-body có đệm 12px nên phần nội dung thật chỉ
 * còn 696px, trong khi thẻ con của .m-foot được trọn 720px. Lệch 24px — vừa đủ
 * để nhìn ra là hai khối không thẳng hàng.
 *
 * Cách này canh theo MỘT mốc duy nhất: cả ba dải (đầu màn, thân, đáy) vẫn trải
 * hết bề ngang — nền trắng liền mạch như một thanh — nhưng nội dung bên trong
 * đều nằm trong đúng một cột 720px giữa màn.
 *
 * `max()` để trên khổ hẹp nó rơi về đệm 12px như thường, khỏi phải thêm một
 * ngưỡng @media nữa.
 */
.pos-mobile-v2--tablet .m-head,
.pos-mobile-v2--tablet .m-body,
.pos-mobile-v2--tablet .m-foot {
    padding-left: max(12px, calc((100% - 720px) / 2));
    padding-right: max(12px, calc((100% - 720px) / 2));
}

.pos-mobile-v2--tablet .m-head__title {
    font-size: 19px;
}

.pos-mobile-v2--tablet .m-list {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 10px;
}

.pos-mobile-v2--tablet .m-stats {
    grid-template-columns: repeat(4, 1fr);
}

.pos-mobile-v2--tablet .m-actions {
    grid-template-columns: repeat(3, 1fr);
}

.pos-mobile-v2--tablet .m-action--wide {
    grid-column: span 3;
}

.pos-mobile-v2--tablet .m-grand__value {
    font-size: 24px;
}

/* ═══════════════════════════════════════════════════════════════════════════
   MÁY BÀN — "CHẾ ĐỘ BÁN HÀNG CÓ HÌNH ẢNH"
   ───────────────────────────────────────────────────────────────────────────
   Chỉ bật khi shop tự chọn ở menu (option tgs_pos_touch_on_pc). Cùng bộ màn,
   cùng bộ luật — chỉ nới ra cho vừa màn rộng.

   Vì sao có người muốn dùng nó trên máy quầy: bảng mười ba cột đọc nhanh nhưng
   phải BIẾT ĐỌC. Thẻ có ảnh hàng, chữ to, đi từng bước thì nhân viên mới vào
   làm được ngay. Đây là lựa chọn của từng shop, không phải chuẩn mới.

   Nguyên tắc nới: KHÔNG kéo dài cả màn ra. Mắt đọc một cột quá rộng thì mỏi và
   hay lạc dòng; phần thừa để làm nền, đúng như mấy phần mềm bán hàng có ảnh vẫn
   làm. Cột rộng 1040px, rộng hơn máy tính bảng vừa đủ để thẻ hàng xếp ba cột.
   ═══════════════════════════════════════════════════════════════════════════ */
.pos-mobile-v2--pc {
    --m-head-h: 62px;
    --m-tap: 46px;
}

/* Nền hai bên tối hơn một chút để cột giữa nổi lên như một khung làm việc */
.pos-mobile-v2--pc .m-screen {
    background: #E8EBF0;
}

.pos-mobile-v2--pc .m-head,
.pos-mobile-v2--pc .m-body,
.pos-mobile-v2--pc .m-foot {
    padding-left: max(16px, calc((100% - 1040px) / 2));
    padding-right: max(16px, calc((100% - 1040px) / 2));
}

/* Chuột thì bấm chính xác hơn ngón tay — chữ giữ cỡ đọc, nút bớt cao lại */
.pos-mobile-v2--pc .m-head__title {
    font-size: 20px;
}

.pos-mobile-v2--pc .m-btn {
    min-height: 46px;
    font-size: 15px;
}

.pos-mobile-v2--pc .m-btn-row .m-btn {
    min-height: 44px;
    font-size: 14px;
}

.pos-mobile-v2--pc .m-row {
    min-height: 46px;
}

/* Ba cột thẻ hàng: 1040px chia ba vẫn còn ~330px một thẻ, đủ cho tên hai dòng */
.pos-mobile-v2--pc .m-list {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 12px;
}

.pos-mobile-v2--pc .m-stats {
    grid-template-columns: repeat(4, 1fr);
}

.pos-mobile-v2--pc .m-actions {
    grid-template-columns: repeat(4, 1fr);
}

.pos-mobile-v2--pc .m-action--wide {
    grid-column: span 4;
}

/* Ảnh hàng to hơn — đây chính là thứ người ta chọn chế độ này để nhìn */
.pos-mobile-v2--pc .m-line__thumb {
    width: 60px;
    height: 60px;
}

.pos-mobile-v2--pc .m-grand {
    padding: 14px 16px;
}

.pos-mobile-v2--pc .m-grand__value {
    font-size: 26px;
}

/*
 * Con trỏ chuột: máy bàn có di chuột, cho thấy dòng nào đang trỏ tới. Trên màn
 * chạm không có trạng thái này nên không khai ở chỗ khác.
 */
.pos-mobile-v2--pc .m-prod:hover,
.pos-mobile-v2--pc .m-cust:hover,
.pos-mobile-v2--pc .m-row:hover,
.pos-mobile-v2--pc .m-promo:hover {
    background: #F7FAFF;
}

/* ───────────────────────────────────────────────────────────────────────────
   MÀN HAI CỘT: GIỎ TRÁI — LƯỚI HÀNG PHẢI
   ───────────────────────────────────────────────────────────────────────────
   Chỉ có ở khổ máy bàn. Trải HẾT bề ngang, không kẹp vào cột 1040px như các
   màn một cột: ở đây bề rộng thừa dùng để bày thêm hàng, không phải để làm nền.
   ─────────────────────────────────────────────────────────────────────────── */
/*
 * Đầu màn của bố cục hai cột trải hết bề ngang.
 *
 * Luật canh giữa 1040px ở trên viết cho các màn MỘT cột; ở đây nội dung đã dùng
 * hết màn nên kẹp đầu màn lại thì tiêu đề với nút Menu thụt vào giữa trong khi
 * hai cột chạy sát mép — nhìn như lệch.
 */
.pos-mobile-v2--pc .m-head--wide {
    padding-left: 14px;
    padding-right: 14px;
}

/*
 * Đầu màn mang nguyên thanh menu của máy bàn: cao theo nội dung, không khoá ở
 * 62px như đầu màn một dòng. Menu tự xuống dòng khi cửa sổ hẹp lại.
 */
.pos-mobile-v2--pc .m-head--menu {
    height: auto;
    min-height: var(--m-head-h);
    align-items: center;
    gap: 14px;
    padding-top: 8px;
    padding-bottom: 8px;
}

.pos-mobile-v2--pc .m-head--menu .m-head__brand {
    flex: 0 0 auto;
    min-width: 0;
    max-width: 220px;
}

.pos-mobile-v2--pc .m-head--menu .m-head__title {
    font-size: 16px;
}

/* Thanh menu chiếm phần còn lại, tự xuống dòng — CSS của nó nằm ở
   pos-layout-tailwind.php, chỗ này chỉ lo chỗ đứng. */
.pos-mobile-v2--pc .m-head--menu .pos-compact-menu {
    flex: 1 1 auto;
    min-width: 0;
}

.m-pc {
    flex: 1 1 auto;
    min-height: 0;
    display: grid;
    /* Giỏ đủ rộng để tên hàng không gãy vụn; phần còn lại cho lưới hàng */
    grid-template-columns: minmax(420px, 460px) 1fr;
    gap: 12px;
    padding: 12px;
    background: #E8EBF0;
}

.m-pc__cart,
.m-pc__pick {
    min-height: 0;
    display: flex;
    flex-direction: column;
    background: var(--m-bg);
    border: 1px solid var(--m-line);
    border-radius: var(--m-radius);
    overflow: hidden;
}

/*
 * Đầu cột giỏ ghim: tab hoá đơn và mã phiếu luôn thấy, dù giỏ dài bao nhiêu.
 * Đệm dưới nhỏ hơn ba cạnh kia vì dòng mã phiếu đã tự có margin-bottom 8px.
 */
.m-pc__head {
    flex: 0 0 auto;
    padding: 12px 12px 4px;
    background: var(--m-card);
    border-bottom: 1px solid var(--m-line);
}

/* Mỗi cột tự cuộn phần thân của nó — không để cả trang cuộn theo */
.m-pc__scroll {
    flex: 1 1 auto;
    min-height: 0;
    overflow-y: auto;
    overscroll-behavior: contain;
    padding: 12px;
}

/* Dải tiền ghim đáy CỘT TRÁI, luôn thấy dù giỏ dài bao nhiêu */
.m-pc__pay {
    flex: 0 0 auto;
    padding: 12px;
    background: var(--m-card);
    border-top: 1px solid var(--m-line);
}

/*
 * ─── HÀNG KHÁCH HÀNG GHIM ────────────────────────────────────────────────
 *
 * Cùng dáng mảnh với ô ghi chú ngay dưới: hai hàng ghim phải trông như một
 * khối, không phải hai kiểu nút khác nhau chồng lên nhau.
 */
.m-pc__cust {
    display: flex;
    align-items: center;
    gap: 8px;
    width: 100%;
    margin-bottom: 8px;
    padding: 7px 10px;
    border: 1px solid var(--m-line);
    border-radius: var(--m-radius);
    background: var(--m-bg);
    font-size: 13px;
    color: var(--m-text);
    cursor: pointer;
    text-align: left;
}

.m-pc__cust:hover {
    border-color: var(--m-primary);
    background: var(--m-card);
}

/*
 * ─── HÀNG KHÁCH: Ô KHÁCH + NÚT SỬA ───────────────────────────────────────
 *
 * Nút sửa đứng riêng cạnh ô khách chứ không nằm trong nó — nút lồng trong nút
 * là HTML không hợp lệ (xem chú thích ở man-ban-hang-pc.php). Bọc cả hai vào
 * một hàng flex thì vẫn đọc ra là MỘT khối, mà cây DOM vẫn đúng.
 *
 * Lề dưới chuyển lên hàng bọc: để trên ô khách thì nút sửa cao hơn ô 6px.
 */
.m-pc__custrow {
    display: flex;
    align-items: stretch;
    gap: 6px;
    margin-bottom: 6px;
}

.m-pc__custrow .m-pc__cust {
    flex: 1 1 auto;
    min-width: 0;
    margin-bottom: 0;
}

.m-pc__custedit {
    flex: 0 0 auto;
    width: 32px;
    display: flex;
    align-items: center;
    justify-content: center;
    border: 1px solid var(--m-line);
    border-radius: var(--m-radius);
    background: var(--m-bg);
    color: var(--m-text-faint);
    cursor: pointer;
}

.m-pc__custedit:hover {
    border-color: var(--m-primary);
    background: var(--m-card);
    color: var(--m-primary);
}

.m-pc__custedit svg {
    width: 15px;
    height: 15px;
    display: block;
}

/*
 * Tên và SĐT trên MỘT dòng, canh phải, tên co lại trước.
 *
 * Xếp hai dòng thì hàng khách cao thêm 16px — vừa siết cả khối đáy xong, đừng
 * lấy lại ngay. Mà SĐT là chuỗi số dài cố định (10 ký tự), tên mới là thứ dài
 * ngắn tuỳ người: cho tên cắt bớt, giữ nguyên số.
 */
.m-pc__cust-name {
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

/* Số đọc theo TỪNG CHỮ SỐ nên phải đều nhau và giãn nhẹ — dính sát là đọc nhầm,
   mà nhân viên hay đọc lại số cuối cho khách xác nhận. */
.m-pc__cust-phone {
    flex: 0 0 auto;
    font-weight: 600;
    color: var(--m-text-weak);
    font-variant-numeric: tabular-nums;
    letter-spacing: .2px;
}

.m-pc__cust-phone::before {
    content: "·";
    margin: 0 5px;
    color: var(--m-text-faint);
}

.m-pc__cust-icon {
    flex: 0 0 auto;
    display: flex;
    color: var(--m-text-faint);
}

.m-pc__cust-icon svg {
    width: 15px;
    height: 15px;
    display: block;
}

.m-pc__cust-label {
    flex: 0 0 auto;
    color: var(--m-text-weak);
}

/* Tên khách dài thì cắt bớt tên — đừng đẩy mũi tên ra khỏi mép hàng */
.m-pc__cust-value {
    flex: 1 1 auto;
    min-width: 0;
    /* flex chứ không còn là một chuỗi chữ: bên trong là tên + SĐT, hai cỡ chữ
       và hai luật cắt khác nhau. `justify-content: flex-end` thay cho
       `text-align: right` cũ. */
    display: flex;
    align-items: baseline;
    justify-content: flex-end;
    font-weight: 600;
    color: var(--m-primary);
    overflow: hidden;
    white-space: nowrap;
}

.m-pc__cust-value.is-empty {
    color: var(--m-text-faint);
    font-weight: 500;
}

/*
 * ─── BA LỐI TRA NHANH ────────────────────────────────────────────────────
 *
 * Một hàng ba nút chia đều, mảnh và mờ: đây là lối tra cứu, không phải bước
 * trong luồng bán. Tô đậm bằng màu hay bằng nền thì chúng tranh mắt với nút
 * Thanh toán nằm ngay dưới — mà nút đó mới là việc chính của cả cột này.
 *
 * Chữ 11.5px và cho phép cắt bớt: "Khách mua hôm nay" là nhãn dài nhất, cột giỏ
 * hẹp nhất là 420px nên mỗi nút được ~132px. Đủ, nhưng không dư — nên khai
 * ellipsis để hẹp hơn nữa thì cụt chữ chứ không xô nhau xuống dòng.
 */
.m-pc__quick {
    display: flex;
    gap: 6px;
    margin-bottom: 8px;
}

.m-pc__quick-btn {
    flex: 1 1 0;
    min-width: 0;
    min-height: 30px;
    padding: 0 6px;
    border: 1px solid var(--m-line);
    border-radius: var(--m-radius);
    background: var(--m-bg);
    font-size: 11.5px;
    font-weight: 600;
    color: var(--m-text-weak);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    cursor: pointer;
}

.m-pc__quick-btn:hover {
    border-color: var(--m-primary);
    background: var(--m-card);
    color: var(--m-primary);
}

/* ══════════════════════════════════════════════════════════════════════════
   HỘP SỬA NHANH THÔNG TIN KHÁCH
   ──────────────────────────────────────────────────────────────────────────
   Khung hộp mượn khuôn hộp thoại dùng chung (.fixed.inset-0 > .relative), nên
   ở đây chỉ lo phần ruột: đầu hộp, bốn ô, hàng nút.
   ══════════════════════════════════════════════════════════════════════════ */
.m-custedit__head {
    padding: 14px 16px 10px;
    border-bottom: 1px solid var(--m-line);
}

.m-custedit__title {
    font-size: 15px;
    font-weight: 700;
    color: var(--m-text);
}

/*
 * SĐT in ngay ở đầu hộp, kèm câu "không đổi được ở đây".
 *
 * Không có nó thì người dùng đi tìm ô SĐT giữa bốn ô kia, không thấy, rồi đoán
 * là hộp bị thiếu. Nói ra một câu rẻ hơn nhiều so với một ô bị khoá — ô khoá
 * vẫn mời người ta bấm vào.
 */
.m-custedit__sub {
    margin-top: 3px;
    display: flex;
    align-items: baseline;
    gap: 5px;
    font-size: 12px;
    color: var(--m-text-weak);
}

.m-custedit__sub strong {
    font-weight: 700;
    color: var(--m-text);
    font-variant-numeric: tabular-nums;
    letter-spacing: .2px;
}

.m-custedit__lock {
    color: var(--m-text-faint);
}

.m-custedit__body {
    padding: 12px 16px;
    display: flex;
    flex-direction: column;
    gap: 10px;
}

.m-custedit__foot {
    display: flex;
    gap: 8px;
    padding: 0 16px 16px;
}

/* Nút Đóng hẹp hơn nút Lưu: hai nút bằng nhau thì mắt phải đọc chữ mới biết
   cái nào là việc chính. */
.m-custedit__foot .m-btn {
    flex: 1 1 0;
    min-width: 0;
}

.m-custedit__foot .m-btn--outline {
    flex: 0 0 100px;
}

/* ══════════════════════════════════════════════════════════════════════════
   KHỐI ĐÁY CỘT GIỎ: SIẾT LẠI CHO GỌN
   ──────────────────────────────────────────────────────────────────────────
   Khối này lớn dần theo từng lần thêm việc: hàng khách, ba lối tra nhanh, ô
   ghi chú, hai dòng tiền, dải TỔNG, hàng khuyến mãi, nút chốt — bảy tầng, cộng
   lại hơn 350px. Nó GHIM ở đáy, nên 350px đó trừ thẳng vào vùng cuộn danh sách
   hàng: giỏ mười món mà chỉ nhìn được ba dòng.

   Mỗi tầng ở đây đều được vẽ cho NGÓN TAY trên khổ 390px — nút 48px, đệm 12px,
   chữ 14px. Máy bàn dùng chuột: con trỏ chuột nhắm trúng một hàng cao 38px dễ
   như hàng 48px, mà 10px chênh lệch nhân với bảy tầng là gần một dòng hàng nữa.

   Nên siết đều tay, KHÔNG bỏ bớt thứ gì và KHÔNG giấu gì sau một nút bung: mọi
   thứ ở đây đều là thứ liếc trong lúc bán. Chỉ hai chỗ giữ nguyên cỡ:

     • nút Thanh toán — việc chính của cả cột
     • số TỔNG THANH TOÁN — con số đọc cho khách nghe, dù có nhỏ đi vẫn phải là
       chữ to nhất khối

   Chỉ áp cho MÁY BÀN (.m-pc__pay chỉ có trong màn hai cột). Khổ chạm giữ
   nguyên cỡ ngón tay.
   ══════════════════════════════════════════════════════════════════════════ */
.m-pc__pay {
    padding: 10px;
}

.m-pc__cust {
    padding: 5px 10px;
    margin-bottom: 6px;
}

.m-pc__quick {
    margin-bottom: 6px;
}

.m-pc__quick-btn {
    min-height: 26px;
}

/* Ô ghi chú siết ngay tại luật gốc của nó, không viết đè ở đây: luật gốc nằm
   BÊN DƯỚI khối này nên đè ngược lên là thua — cùng độ ưu tiên thì luật đứng
   sau thắng. */

/* Hai dòng tiền lẻ: chữ nhỏ lại, gần như dính nhau. Chúng là số phụ — số chính
   nằm ở dải TỔNG ngay dưới, và mắt nhảy thẳng xuống đó. */
.m-pc__pay .m-sum__line {
    padding: 1px 2px;
    font-size: 12px;
}

/*
 * Dải TỔNG: bớt đệm và bớt cỡ chữ, nhưng vẫn là chữ to nhất khối.
 *
 * 26px trên nền màu đặc, đệm 14px trên dưới — nó đang là một cái băng rôn cao
 * 67px. Xuống 21px/8px vẫn đọc được từ đầu quầy bên kia, mà tiết kiệm được gần
 * một phần ba chiều cao của tầng nặng nhất khối.
 */
.pos-mobile-v2--pc .m-grand {
    margin-top: 6px;
    padding: 8px 14px;
}

.pos-mobile-v2--pc .m-grand__label {
    font-size: 10px;
}

.pos-mobile-v2--pc .m-grand__value {
    font-size: 21px;
}

/* Hàng khuyến mãi: 48px là cỡ ngón tay. Chuột không cần ngần ấy. */
.m-pc__pay .m-promo-row {
    margin-top: 6px;
    min-height: 38px;
    padding: 0 12px;
    font-size: 13px;
}

/* Nút chốt: hạ nhẹ, vẫn là khối cao nhất và rộng nhất khối đáy — phải nhìn ra
   ngay đâu là việc cuối cùng phải làm. */
.m-pc__pay>.m-btn {
    min-height: 42px;
}

/*
 * ─── Ô GHI CHÚ GHIM TRÊN DẢI TIỀN ────────────────────────────────────────
 *
 * Cao một dòng khi rỗi, nở ra khi đang gõ hoặc khi đã có chữ. Ghi chú ở đây
 * thường chỉ vài từ, nhưng lúc dài thì phải đọc được hết — giấu mất đuôi ghi
 * chú còn tệ hơn không có ô.
 */
.m-pc__note {
    display: flex;
    align-items: flex-start;
    gap: 8px;
    /* Siết cùng nhịp với cả khối đáy — xem "KHỐI ĐÁY CỘT GIỎ: SIẾT LẠI CHO
       GỌN" ở trên. */
    margin-bottom: 8px;
    padding: 5px 10px;
    border: 1px solid var(--m-line);
    border-radius: var(--m-radius);
    background: var(--m-bg);
}

.m-pc__note:focus-within {
    border-color: var(--m-primary);
    background: var(--m-card);
}

.m-pc__note-icon {
    flex: 0 0 auto;
    display: flex;
    color: var(--m-text-faint);
    padding-top: 2px;
}

.m-pc__note-icon svg {
    width: 15px;
    height: 15px;
    display: block;
}

/*
 * PHẢI VIẾT `.m-pc .m-pc__note-input`, KHÔNG ĐƯỢC ĐỂ MỘT CLASS.
 *
 * Luật chung `.pos-mobile-v2 textarea { font-size: 16px }` là một class + một
 * thẻ (0,1,1) nên nó thắng mọi class đơn (0,1,0). Thêm `.m-pc` cho thành
 * (0,2,0) mới đè được. Cỡ 16px kia sinh ra để iOS đừng phóng trang khi chạm
 * vào ô nhập — màn máy bàn không có chuyện đó, nên ở đây để 13px cho gọn.
 */
.m-pc .m-pc__note-input {
    flex: 1 1 auto;
    min-width: 0;
    height: 20px;
    border: 0;
    background: transparent;
    padding: 0;
    font-size: 13px;
    line-height: 20px;
    resize: none;
    outline: none;
    transition: height .12s ease;
}

.m-pc .m-pc__note-input:focus,
.m-pc .m-pc__note-input.is-filled {
    height: 48px;
}

/* Ô tìm ghim đỉnh cột phải, cuộn lưới hàng vẫn gõ tìm được */
.m-pc__pick-head {
    flex: 0 0 auto;
    padding: 12px 12px 0;
    background: var(--m-card);
    border-bottom: 1px solid var(--m-line);
}

.m-pc__pick-head .m-fresh {
    margin-bottom: 12px;
}

.m-pc__pick .m-pc__scroll {
    background: var(--m-bg);
}

/*
 * ─── DẢI PHIẾU: TAB HOÁ ĐƠN + CHIP MÃ PHIẾU TRÊN CÙNG MỘT HÀNG ───────────
 *
 * Hàng tab co giãn và tự cuộn ngang; chip giữ nguyên bề rộng ở mép phải. Nhờ
 * vậy mở tới giỏ thứ năm thì phần tab cuộn trong lòng nó, chứ không đẩy chip
 * xuống dòng rồi lại ăn thêm một hàng của cột giỏ.
 */
.m-pc__ticketbar {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-bottom: 10px;
}

.m-pc__ticketbar .m-tabs {
    flex: 1 1 auto;
    min-width: 0;
    margin-bottom: 0;
}

/*
 * ─── TAB CO LẠI KHI MỞ NHIỀU GIỎ, KIỂU TAB TRÌNH DUYỆT ───────────────────
 *
 * Mặc định tab là `flex: 0 0 auto` — giữ nguyên bề rộng, tràn thì cuộn ngang.
 * Ở khổ chạm thế là đúng. Nhưng cột giỏ máy bàn chỉ rộng chừng 500px và còn
 * phải chia cho chip mã phiếu, nên mới tới giỏ thứ ba đã tràn: tab đang mở bị
 * cắt cụt ở mép, các giỏ khác thì phải cuộn mới thấy.
 *
 * Cho tab CO LẠI thay vì tràn. Mở càng nhiều giỏ thì tab càng hẹp, nhưng lúc
 * nào cũng thấy đủ mọi giỏ đang mở — giống hệt cách trình duyệt xếp tab, nên
 * không phải học gì thêm.
 *
 * Vẫn giữ `min-width` để tab không teo thành một vạch không bấm nổi; quá số đó
 * thì mới trở lại cuộn ngang.
 */
.m-pc__ticketbar .m-tab {
    flex: 1 1 auto;
    min-width: 72px;
    max-width: 150px;
}

.m-pc__ticketbar .m-tab--add {
    flex: 0 0 auto;
    min-width: 32px;
    max-width: 32px;
}

/* Nhãn là tên khách — hẹp thì cắt bớt tên, đừng đẩy dấu × ra ngoài mép tab. */
.m-pc__ticketbar .m-tab>span:first-child {
    max-width: none;
    min-width: 0;
}

/*
 * ─── DÒNG MÃ PHIẾU ───────────────────────────────────────────────────────
 *
 * Một dòng mảnh, mờ, trải hết bề ngang: mã phiếu đậm ở đầu (thứ hay phải đọc
 * cho khách), phần ca · giờ · nhân viên nhạt theo sau và cắt bớt khi hẹp.
 * Cao chừng 28px, bằng non nửa khối hai dòng ban đầu.
 */
.m-pc__ticketline {
    display: flex;
    align-items: center;
    gap: 5px;
    width: 100%;
    margin-bottom: 8px;
    padding: 5px 10px;
    border: 1px solid var(--m-line);
    border-radius: var(--m-radius);
    background: var(--m-card);
    font-size: 12px;
    color: var(--m-text-weak);
    cursor: pointer;
    text-align: left;
}

.m-pc__ticketline:hover {
    border-color: var(--m-primary);
}

.m-pc__ticketline-code {
    flex: 0 0 auto;
    font-weight: 700;
    color: var(--m-text);
    /* Mã đọc theo từng chữ số, không đọc thành từ — xem .m-line__code */
    font-variant-numeric: tabular-nums;
    letter-spacing: .2px;
}

/* Phần phụ: hẹp thì cắt bớt phần này chứ đừng đụng vào mã phiếu */
.m-pc__ticketline-meta {
    flex: 1 1 auto;
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

/* Dùng chung cho dòng mã phiếu và hàng khách hàng */
.m-pc__chev {
    flex: 0 0 auto;
    display: flex;
    transition: transform .15s ease;
}

.m-pc__chev svg {
    width: 15px;
    height: 15px;
    display: block;
}

.m-pc__cust .m-pc__chev {
    color: var(--m-text-faint);
}

/*
 * Khối bung giờ đứng RIÊNG, không còn dính đáy thẻ phiếu như ở khổ chạm — nên
 * trả lại viền trên và bo đủ bốn góc. Không sửa .m-ticket-more gốc: bộ màn chạm
 * vẫn dùng nó ở dạng dính liền.
 */
.m-pc .m-ticket-more {
    margin-top: 0;
    border-top: 1px solid var(--m-line);
    border-radius: var(--m-radius);
}


/* Giỏ ở cột hẹp thì xếp một hàng một dòng, đừng chia hai cột nữa */
.pos-mobile-v2--pc .m-pc__cart .m-list {
    grid-template-columns: 1fr;
}

/*
 * ─── XEM TOÀN GIỎ: CỘT GIỎ TRẢI HẾT BỀ NGANG ─────────────────────────────
 *
 * Giỏ dài chục món thì vùng cuộn của cột trái chỉ còn vài dòng — nó bị kẹp
 * giữa phần đầu ghim và dải tiền ghim. Đọc lại cả đơn cho khách nghe mà cuộn
 * từng nấc thì chậm và dễ sót món.
 *
 * KHÔNG dựng hộp thoại riêng cho việc này, dù nghe hợp lý hơn:
 *
 *   • Hộp thoại phải có bộ nút sửa dòng của riêng nó, hoặc nhúng lại đúng
 *     dong-gio.php. Cái đầu là hai nơi sửa giỏ — thứ luồng này tránh từ đầu.
 *   • Trải tại chỗ thì dải tiền và nút Thanh toán VẪN thấy. Xem xong chốt luôn,
 *     không phải đóng hộp thoại rồi mới bấm được.
 *   • Đúng một class bật/tắt, không thêm một dòng markup nào.
 *
 * Lưới hàng bị ẩn hẳn (display:none) chứ không chỉ co lại: để nó còn đó thì
 * trình duyệt vẫn dựng và vẫn tải ảnh cho cả trăm ô đang khuất.
 */
.m-pc.is-cart-wide {
    grid-template-columns: 1fr;
}

.m-pc.is-cart-wide .m-pc__pick {
    display: none;
}

/*
 * Nút "+" mở giỏ cho khách khác: ẩn khi đang xem toàn giỏ.
 *
 * Chế độ này để ĐỌC LẠI một đơn rồi chốt, không phải để mở đơn thứ hai — mà
 * nút "+" đứng sát ngay nút "Thu gọn". Bấm trượt một cái là nhảy sang giỏ
 * trống, người bán tưởng vừa mất cả đơn đang đọc dở.
 *
 * Thu gọn lại là nó có ngay, nên không mất đường mở giỏ mới.
 */
.m-pc.is-cart-wide .m-tab--add {
    display: none;
}

/*
 * Lưới dòng hàng: mỗi ô rộng tối thiểu 420px — màn 1920 ra 4 cột, màn 1366 ra
 * 3 cột. Dưới 420px thì bộ +/− và tiền dòng bị ép vào tên hàng, đọc ra là một
 * mớ chữ dính nhau chứ không còn là bảng.
 */
.pos-mobile-v2--pc .m-pc.is-cart-wide .m-pc__cart .m-list {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(420px, 1fr));
    gap: 8px;
}

/*
 * ─── DÒNG HÀNG KHI XEM TOÀN GIỎ: BÀY NGANG, CAO ~56px ────────────────────
 *
 * Dáng thường của .m-line xếp DỌC: ảnh 46px một bên, bên kia là tên, mã, giá,
 * rồi hàng +/− và tiền nằm dưới cùng. Ở cột giỏ rộng 460px thì đó là cách duy
 * nhất đủ chỗ.
 *
 * Nhưng khi trải hết bề ngang, mỗi ô đã rộng 450px mà VẪN cao 150px: màn 1080
 * bày nổi hai hàng, tức 8 món — bấm "Kiểm tra giỏ" xong vẫn phải cuộn y như
 * lúc chưa bấm. Bề ngang thì thừa, chiều cao thì thiếu.
 *
 * Nên ở chế độ này xếp lại thành hai hàng ngang:
 *
 *     1 [ảnh] KM −50.000 Bimbosan 1 400g                            ×
 *             100861007 · 450.000 /Lon · Tồn 107      [− 2 +]  850.000
 *
 * Vẫn đủ ba thứ để đối chiếu với khách (số thứ tự, tên, mã), đủ hai thứ để sửa
 * (bộ +/− và nút xoá), mà cao chưa tới một phần ba dáng cũ.
 *
 * ── VÌ SAO KHÔNG SỬA MARKUP ───────────────────────────────────────────────
 *
 * dong-gio.php là MỘT file dùng chung cho cả khổ chạm lẫn máy bàn. Thêm một
 * nhánh markup riêng cho chế độ này là mở đường cho hai cách bày dòng hàng rồi
 * sớm muộn hai cách tính. Nên chỉ xếp lại bằng CSS: `display: contents` ở
 * .m-line__body và .m-line__top làm mấy khối bên trong chúng trở thành ô của
 * lưới .m-line, hộp bao biến mất mà không mất một thẻ nào.
 */
.pos-mobile-v2--pc .m-pc.is-cart-wide .m-line {
    display: grid;
    grid-template-columns: 32px auto minmax(0, 1fr) auto 20px;
    grid-template-areas:
        "anh ten ten  ten  xoa"
        "anh ma  phu  chot xoa";
    align-items: center;
    column-gap: 7px;
    row-gap: 2px;
    padding: 7px 10px;
}

.pos-mobile-v2--pc .m-pc.is-cart-wide .m-line__body,
.pos-mobile-v2--pc .m-pc.is-cart-wide .m-line__top {
    display: contents;
}

.pos-mobile-v2--pc .m-pc.is-cart-wide .m-line__thumb {
    grid-area: anh;
    width: 32px;
    height: 32px;
}

/*
 * Tên hàng ăn TRỌN hàng trên — cả phần đứng trên bộ +/−.
 *
 * Nhét tên vào đúng cột hẹp của mã hàng thì tên nào cũng gãy ba bốn dòng, mất
 * sạch chỗ vừa tiết kiệm được. Cho nó cả bề ngang thì hầu hết tên gọn một
 * dòng; tên dài lắm mới xuống dòng thứ hai rồi dừng ở đó — dài hơn nữa thì rê
 * chuột vào đọc đủ (thuộc tính title ở dong-gio.php).
 */
.pos-mobile-v2--pc .m-pc.is-cart-wide .m-line__name {
    grid-area: ten;
    font-size: 13px;
    line-height: 1.3;
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
}

.pos-mobile-v2--pc .m-pc.is-cart-wide .m-line__code {
    grid-area: ma;
    margin-top: 0;
    font-size: 11px;
    white-space: nowrap;
    word-break: normal;
}

/* Dấu chấm nối mã hàng sang cụm giá — hai ô lưới rời nhau, không có nó thì đọc
   ra như hai mẩu tin không liên quan */
.pos-mobile-v2--pc .m-pc.is-cart-wide .m-line__code::after {
    content: " ·";
    color: var(--m-text-faint);
}

.pos-mobile-v2--pc .m-pc.is-cart-wide .m-line__sub {
    grid-area: phu;
    margin-top: 0;
    flex-wrap: nowrap;
    min-width: 0;
    overflow: hidden;
    font-size: 11px;
}

.pos-mobile-v2--pc .m-pc.is-cart-wide .m-line__foot {
    grid-area: chot;
    margin-top: 0;
    justify-content: flex-end;
    gap: 8px;
}

.pos-mobile-v2--pc .m-pc.is-cart-wide .m-line__total {
    font-size: 14px;
}

/* Bộ +/− co lại vừa hàng 32px, vẫn còn 26px bề ngang cho mỗi nút — đủ để bấm
   chuột không trượt, chỉ nhỏ hơn cỡ ngón tay của khổ chạm (34px) */
.pos-mobile-v2--pc .m-pc.is-cart-wide .m-qty__step {
    width: 26px;
    height: 24px;
    font-size: 16px;
}

.pos-mobile-v2--pc .m-pc.is-cart-wide .m-qty__val {
    min-width: 26px;
    font-size: 13px;
}

/* Nút xoá dồn hẳn ra mép phải, cao bằng cả hai hàng */
.pos-mobile-v2--pc .m-pc.is-cart-wide .m-line__del {
    grid-area: xoa;
    width: 20px;
    height: 20px;
    margin: 0;
    font-size: 16px;
}

/* Ghi chú dòng và dòng "tặng tối đa" xuống hàng riêng, thụt vào ngang tên */
.pos-mobile-v2--pc .m-pc.is-cart-wide .m-line__note,
.pos-mobile-v2--pc .m-pc.is-cart-wide .m-line__body>.m-muted {
    grid-column: 3 / -1;
    margin-top: 0;
}

/*
 * ─── KHỐI ĐÁY KHI XEM TOÀN GIỎ: MỘT DẢI NGANG ────────────────────────────
 *
 * Bản trước kẹp khối đáy lại 460px rồi dồn sang phải, cho khỏi thành cái băng
 * rôn dài 1900px. Đúng về bề ngang nhưng hỏng về CHIỀU CAO: bảy hàng xếp chồng
 * — khách hàng, ghi chú, tiền hàng, chiết khấu, tổng, khuyến mãi, nút chốt —
 * ăn gần 350px, tức hơn một phần ba màn, trong khi bên trái là một mảng trắng
 * rộng 1400px không dùng vào việc gì.
 *
 * Bấm "Kiểm tra giỏ" là để NHÌN ĐƯỢC NHIỀU DÒNG HÀNG HƠN. Cái khối đáy đó lấy
 * mất đúng thứ vừa xin được.
 *
 * Nên ở chế độ này bày tất cả thành MỘT DẢI NGANG cao ~56px, dùng chính chỗ
 * trống bên trái:
 *
 *   [👤 Khách lẻ] [✎ ghi chú ........] [Tiền hàng] [CK] [TỔNG] [KM] [Thanh toán]
 *
 * Vẫn đủ cả bảy thứ, không giấu cái nào, mà trả lại ~290px cho danh sách hàng.
 *
 * Máy hẹp (dưới ~1400px) thì flex-wrap cho xuống dòng chứ không cắt cụt: dải
 * cao thành hai hàng vẫn còn gọn hơn hẳn bảy hàng.
 */
.m-pc.is-cart-wide .m-pc__pay {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px;
    padding: 8px 12px;
}

/* Khe hở dọc của dáng xếp chồng: ở dải ngang nó thành lệch hàng */
.m-pc.is-cart-wide .m-pc__pay>* {
    margin: 0;
}

/*
 * Ba lối tra nhanh: giấu đi khi đang xem toàn giỏ.
 *
 * Chế độ đó để ĐỌC LẠI ĐƠN rồi chốt — không ai đang đọc dở một đơn mười món
 * lại bấm sang xem doanh thu. Mà dải đáy lúc này là một hàng ngang đã có bảy
 * khối; nhét thêm ba nút nữa là đẩy nút Thanh toán xuống dòng hai trên mọi màn
 * dưới 1600px. Thu gọn lại là chúng có ngay.
 */
.m-pc.is-cart-wide .m-pc__quick {
    display: none;
}

.m-pc.is-cart-wide .m-pc__cust {
    flex: 0 1 220px;
}

.m-pc.is-cart-wide .m-pc__note {
    flex: 1 1 160px;
}

/*
 * Ô ghi chú KHÔNG nở ra 48px như lúc xếp dọc.
 *
 * Nở thì cả dải cao thêm 28px, mà dải này ghim đáy nên 28px đó trừ thẳng vào
 * danh sách hàng — đúng thứ vừa giành lại được. Ở dáng ngang ô đã rộng 400–600px,
 * một dòng chứa non trăm chữ, thừa cho "giao chiều, khách hẹn quay lại".
 */
.m-pc.is-cart-wide .m-pc__note-input:focus,
.m-pc.is-cart-wide .m-pc__note-input.is-filled {
    height: 20px;
}

/* Hai dòng tiền lẻ chỉ chiếm đúng bề ngang chữ của nó, không kéo dãn */
.m-pc.is-cart-wide .m-sum__line {
    flex: 0 0 auto;
    gap: 8px;
    padding: 0 4px;
    white-space: nowrap;
}

/* Xem toàn giỏ: dải đáy là một HÀNG NGANG, dải đối trừ phải chịu kẹp bề ngang
   như mọi khối khác, không thì một mình nó kéo cả hàng xuống dòng hai. */
.m-pc.is-cart-wide .m-offset {
    flex: 0 0 auto;
    max-width: 300px;
}

.m-pc.is-cart-wide .m-grand {
    flex: 0 0 auto;
    padding: 9px 14px;
}

.m-pc.is-cart-wide .m-grand__value {
    font-size: 20px;
}

.m-pc.is-cart-wide .m-promo-row {
    flex: 0 0 auto;
    width: auto;
    min-height: 42px;
    padding: 0 12px;
}

/*
 * Nút chốt: rộng vừa đủ, không kéo dài cả dải.
 *
 * .m-btn khai `width: 100%` cho dáng xếp dọc; để nguyên ở đây thì một mình nó
 * đẩy mọi thứ khác xuống dòng.
 */
.m-pc.is-cart-wide .m-pc__pay>.m-btn {
    flex: 0 0 auto;
    width: auto;
    /* Máy hẹp làm nút rớt xuống dòng hai: dồn phải để nó nằm ngay dưới cụm tiền,
       không lạc sang mép trái nơi mắt không tìm */
    margin-left: auto;
    min-width: 190px;
    min-height: 44px;
}

/* "Xóa toàn bộ giỏ" — một vệt đỏ dài cả màn vừa xấu vừa dễ bấm nhầm */
.m-pc.is-cart-wide .m-pc__scroll>.m-rows {
    max-width: 460px;
    margin-left: auto;
}

/* Dòng mã phiếu trải hết bề ngang thì chữ và mũi tên xa nhau cả màn */
.m-pc.is-cart-wide .m-pc__ticketline {
    max-width: 560px;
}

/*
 * Nút bật/tắt: CÓ CHỮ, không chỉ mỗi biểu tượng.
 *
 * Bản đầu để mỗi cái icon lưới cho gọn. Nhưng đây là chức năng mới và không ai
 * đoán ra bốn ô vuông nghĩa là "xem cả giỏ" — người bán ở quầy không có thời
 * gian rê chuột chờ tooltip. Chữ tốn chỗ hơn nhưng đọc là biết.
 */
.m-pc__ticketbar .m-tab--wide {
    /* Gỡ luật co/kẹp của .m-tab ở trên: nút này không phải một tab hoá đơn,
       cắt cụt chữ của nó là mất đúng thứ vừa thêm vào. */
    flex: 0 0 auto;
    max-width: none;
    gap: 5px;
    padding: 0 10px;
    white-space: nowrap;
}

.m-pc__ticketbar .m-tab--wide svg {
    width: 15px;
    height: 15px;
    flex: 0 0 auto;
}

/*
 * ─── NHÁY BIỂU TƯỢNG KHI GIỎ ĐÃ DÀI ──────────────────────────────────────
 *
 * Nháy ĐÚNG biểu tượng, không nháy cả nút: nút nằm ngay trên danh sách hàng,
 * cho cả khối nhấp nháy là kéo mắt khỏi mấy con số ngay bên dưới. Một hình
 * 15px thì đủ để nhận ra ở tầm nhìn ngoài mà không chen vào lúc đang đọc.
 *
 * Mờ dần rồi rõ lại chứ KHÔNG tắt hẳn — tắt hẳn thì thành cái đèn báo lỗi.
 * Nhịp 1.8 giây, chậm hơn hẳn nhịp bấm tay, nên đọc ra là "có gì đó ở đây"
 * chứ không phải "có chuyện gấp".
 *
 * Chỉ chạy opacity và transform, hai thứ trình duyệt lo được trên card đồ hoạ.
 * Điều kiện bật nằm ở mobileCartWideHint() — giỏ từ 5 dòng và chưa ai bấm bao
 * giờ; bấm một lần là tắt vĩnh viễn trên máy đó.
 */
.m-pc__ticketbar .m-tab--wide.is-hint svg {
    animation: tgs-mv2-nhay 1.8s ease-in-out infinite;
    transform-origin: center;
}

@keyframes tgs-mv2-nhay {

    0%,
    100% {
        opacity: 1;
        transform: scale(1);
    }

    50% {
        opacity: .45;
        transform: scale(1.18);
    }
}

/* Viền nhạt cho cái nút cũng hơi nổi lên, đủ để mắt bắt được cả cụm */
.m-pc__ticketbar .m-tab--wide.is-hint {
    border-color: var(--m-primary);
    color: var(--m-primary);
}

@media (prefers-reduced-motion: reduce) {
    .m-pc__ticketbar .m-tab--wide.is-hint svg {
        animation: none;
    }
}

/* Đang bật thì nút tô đậm — để biết vì sao lưới hàng biến mất */
.pos-mobile-v2 .m-pc.is-cart-wide .m-tab--wide {
    background: var(--m-primary);
    border-color: var(--m-primary);
    color: #fff;
}

/* ── Ô hàng trong lưới ─────────────────────────────────────────────────── */
.m-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(168px, 1fr));
    gap: 10px;
}

.m-cell {
    /* Hạng của hàng bán chạy in đè lên góc ảnh — xem .m-cell__rank */
    position: relative;
    display: flex;
    flex-direction: column;
    gap: 4px;
    padding: 10px;
    background: var(--m-card);
    border: 1px solid var(--m-line);
    border-radius: var(--m-radius);
    box-shadow: var(--m-shadow);
    text-align: left;
    cursor: pointer;
    color: var(--m-text);
}

.m-cell:hover {
    border-color: var(--m-primary);
    box-shadow: 0 0 0 1px var(--m-primary);
}

/* Ô đang được bàn phím trỏ tới — đậm hơn hover để phân biệt với chuột đi ngang */
.m-cell.is-cursor {
    border-color: var(--m-primary);
    box-shadow: 0 0 0 2px var(--m-primary);
    background: #F7FAFF;
}

.m-cell:active {
    transform: translateY(.5px);
}

/* Hết tồn vẫn bấm được — có shop bán âm rồi nhập bù. Chỉ làm nhạt để cảnh báo. */
.m-cell.is-out {
    opacity: .6;
}

.m-cell__img {
    width: 100%;
    aspect-ratio: 1 / 1;
    object-fit: cover;
    border-radius: var(--m-radius-sm);
    background: #E8ECF3;
}

.m-cell__name {
    font-size: 13px;
    font-weight: 600;
    line-height: 1.35;
    /* Kẹp hai dòng để mọi ô cao bằng nhau — lưới so le nhìn rất rối. Tên đầy
       đủ vẫn đọc được ở dòng hàng trong giỏ sau khi thêm. */
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
}

.m-cell__sub {
    font-size: 11px;
    color: var(--m-text-weak);
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.m-cell__foot {
    margin-top: auto;
    display: flex;
    align-items: baseline;
    justify-content: space-between;
    gap: 6px;
    padding-top: 4px;
}

.m-cell__price {
    font-size: 14px;
    font-weight: 700;
    color: var(--m-primary);
}

/* ═══════════════════════════════════════════════════════════════════════════
   DẢI LỌC HÀNG BÁN CHẠY — thay lưới danh mục lúc ô tìm còn trống
   ═══════════════════════════════════════════════════════════════════════════ */
/*
 * Một hàng mảnh ngay dưới ô tìm: nhãn "Bán chạy", ba nút mốc thời gian, một
 * dòng nhắc mờ, nút lấy lại số.
 *
 * Cao 30px và KHÔNG bọc trong thẻ có viền: khối này ngồi trong phần đầu GHIM
 * của cột phải, mà phần đầu càng cao thì lưới hàng càng ngắn — đúng thứ nó
 * sinh ra để lấp đầy.
 */
.m-toprow {
    display: flex;
    align-items: center;
    gap: 8px;
    margin: 10px 0;
    min-width: 0;
}

.m-toprow__title {
    flex: 0 0 auto;
    display: inline-flex;
    align-items: center;
    gap: 5px;
    font-size: 12px;
    font-weight: 700;
    letter-spacing: .02em;
    color: var(--m-text-weak);
}

.m-toprow__title svg {
    width: 14px;
    height: 14px;
}

/*
 * Nhãn nhóm thứ hai: tô cam và có vạch ngăn ở bên trái.
 *
 * Hai nhóm nằm sát nhau trên cùng một dải mà đọc ngược nghĩa nhau — bán chạy là
 * hàng đang chạy, tồn lâu là hàng nằm im. Không tách bằng màu và vạch thì năm
 * cái nút trông như một dãy liền, bấm nhầm sang nhóm kia rồi đọc số theo nghĩa
 * của nhóm này là hiểu ngược hẳn.
 */
.m-toprow__title--warn {
    margin-left: 4px;
    padding-left: 12px;
    border-left: 1px solid var(--m-line);
    color: var(--m-warn);
}

.m-toprow__pills {
    flex: 0 0 auto;
    display: flex;
    gap: 4px;
}

/* Nút mốc — dáng viên thuốc, cùng họ với tab hoá đơn bên cột giỏ */
.m-toppill {
    padding: 4px 11px;
    border: 1px solid var(--m-line);
    border-radius: 999px;
    background: var(--m-card);
    font-size: 12px;
    font-weight: 600;
    color: var(--m-text-weak);
    white-space: nowrap;
    cursor: pointer;
}

.m-toppill:hover {
    border-color: var(--m-primary);
    color: var(--m-primary);
}

.m-toppill.is-on {
    background: var(--m-primary);
    border-color: var(--m-primary);
    color: #fff;
}

.m-toppill--warn:hover {
    border-color: var(--m-warn);
    color: var(--m-warn);
}

.m-toppill--warn.is-on {
    background: var(--m-warn);
    border-color: var(--m-warn);
    color: #fff;
}

/* Dòng nhắc bị cắt trước tiên khi hẹp: nó là thứ duy nhất ở đây đọc một lần
   rồi thôi, ba nút mốc thì phải luôn bấm được */
.m-toprow__note {
    flex: 1 1 auto;
    min-width: 0;
    font-size: 11px;
    color: var(--m-text-faint);
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.m-toprow__refresh {
    flex: 0 0 auto;
    width: 28px;
    height: 28px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border: 1px solid var(--m-line);
    border-radius: 8px;
    background: var(--m-card);
    color: var(--m-text-weak);
    cursor: pointer;
}

.m-toprow__refresh:hover {
    border-color: var(--m-primary);
    color: var(--m-primary);
}

.m-toprow__refresh svg {
    width: 14px;
    height: 14px;
}

/* Đang lấy số thì quay — trả lời "bấm rồi, đang chạy" ngay tại nút vừa bấm,
   chứ không bắt người ta nhìn đi chỗ khác tìm dấu hiệu */
.m-toprow__refresh.is-busy svg {
    animation: tgs-mv2-xoay 1s linear infinite;
}

@keyframes tgs-mv2-xoay {
    to {
        transform: rotate(360deg);
    }
}

@media (prefers-reduced-motion: reduce) {
    .m-toprow__refresh.is-busy svg {
        animation: none;
    }
}

/*
 * ─── HẠNG IN ĐÈ GÓC ẢNH ──────────────────────────────────────────────────
 *
 * Không viết "#1": dấu # đọc ra là "mã", mà ô này đã có một mã hàng thật ở
 * ngay dưới. Chỉ con số, đặt góc trái trên — chỗ mắt bắt đầu quét mỗi ô.
 *
 * Đè lên ảnh chứ không chiếm một dòng riêng: lưới này đã kín chữ, thêm một
 * dòng là mỗi ô cao thêm và cả màn bớt đi một hàng.
 *
 * Ba hạng đầu tô màu chủ đạo, còn lại xám khói: người bán cần biết "mấy món
 * đầu là gì", không cần phân biệt hạng 17 với hạng 18.
 */
.m-cell__rank {
    position: absolute;
    top: 6px;
    left: 6px;
    z-index: 1;
    min-width: 20px;
    height: 20px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 0 5px;
    border-radius: 999px;
    background: rgba(17, 24, 39, .60);
    color: #fff;
    font-size: 11px;
    font-weight: 700;
    font-variant-numeric: tabular-nums;
}

.m-cell__rank.is-top {
    background: var(--m-primary);
}

/* Ba mã đầu của nhóm tồn lâu: cam, không phải màu chủ đạo. Hạng 1 ở đây nghĩa
   là "đọng vốn nhiều nhất", tô cùng màu với top bán chạy là khen nhầm chỗ. */
.m-cell__rank.is-warn {
    background: var(--m-warn);
}

/*
 * Phần tồn lẻ ("44 (+2 hộp)") do formatSearchStock() sinh ra.
 *
 * Bản gốc trong pos-layout-tailwind.php tô cam cứng #ea580c. Ở đây kéo về token
 * của luồng màn chạm để nó đi theo bộ màu của giao diện đang bật — shop dùng
 * tông đỏ mà chen một vệt cam lạ thì đọc ra như lỗi hiển thị.
 */
.pos-mobile-v2 .pos-stock-remainder {
    color: var(--m-warn);
    font-weight: 700;
    font-size: .9em;
    white-space: nowrap;
}

/*
 * ─── DÒNG SỐ TRÊN Ô HÀNG ─────────────────────────────────────────────────
 *
 * Bản đầu để chữ xanh 11px không nền. Nó CHÌM: ô hàng đã có bốn dòng chữ (tên
 * hai dòng, mã hàng, giá, tồn) và một tấm ảnh màu, một dòng chữ nhỏ nữa chỉ là
 * dòng thứ năm — mà đây lại là con số duy nhất giải thích vì sao mặt hàng này
 * đứng ở đây.
 *
 * Nay là một con chip có nền, cùng dáng với chip "Tồn" ở chân ô nên không phải
 * học thêm ký hiệu mới. Nền nhạt chứ không đặc: nó phải nổi hơn chữ thường,
 * nhưng vẫn thua tên hàng và giá — hai thứ mắt tìm trước khi bấm.
 *
 * align-self: flex-start để chip chỉ rộng bằng chữ; ô hàng là flex cột nên bỏ
 * dòng này là nó kéo dài hết bề ngang thành một thanh màu.
 */
.m-cell__sold {
    align-self: flex-start;
    max-width: 100%;
    padding: 2px 8px;
    border-radius: 999px;
    background: var(--m-success-weak);
    color: #0F7A3D;
    font-size: 12px;
    font-weight: 800;
    font-variant-numeric: tabular-nums;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

/* Nhóm tồn lâu: cùng con chip, đổi sang cam. Xanh lá ở đây đọc ra là "ổn", mà
   hàng nằm im một tuần thì không ổn. */
.m-cell__sold.is-idle {
    background: var(--m-warn-weak);
    color: var(--m-warn);
}

/* ═══════════════════════════════════════════════════════════════════════════
   CÁC HỘP THOẠI DÙNG CHUNG VỚI MÀN PC
   ───────────────────────────────────────────────────────────────────────────
   Chọn lô, chọn HSD, kiểm giỏ, xác nhận, hoá đơn và CỔNG THUẾ vẫn là đúng
   những hộp thoại của màn PC — không dựng bản thứ hai, vì dựng bản thứ hai là
   có ngày hai bản chặn khác nhau. Ở đây chỉ bày lại cho vừa khổ hẹp.
   ═══════════════════════════════════════════════════════════════════════════ */
/*
 * ─── KHUNG HỘP THOẠI ─────────────────────────────────────────────────────
 *
 * Mọi hộp thoại dùng chung theo cùng một khuôn: thẻ ngoài `.fixed.inset-0`,
 * lớp phủ đen, rồi `.relative.bg-white` là hộp. Bám vào khuôn đó thì một luật
 * lo được cả chia tiền, QR, chọn lô, chọn HSD, hoá đơn…
 *
 * Không dùng !important: `body.pos-theme-mobile-v2 .fixed.inset-0 > .relative`
 * đã đủ nặng để thắng `max-w-4xl` của Tailwind.
 */
/*
 * `:not(.pos-theme-mobile-v2-pc)` — CHỈ KHỔ HẸP.
 *
 * Ép `max-width: 100%` là để hộp thoại vẽ cho chuột (max-w-lg = 512px) không
 * nằm lọt thỏm giữa màn 390px. Trên MÁY BÀN thì đúng ngược lại: nó thổi hộp
 * hoá đơn 512px ra thành một tấm dài gần 1900px, chữ bill nằm giữa một biển
 * trắng. Máy bàn giữ nguyên khổ gốc của từng hộp.
 */
body.pos-theme-mobile-v2:not(.pos-theme-mobile-v2-pc) .fixed.inset-0>.relative,
body.pos-theme-mobile-v2:not(.pos-theme-mobile-v2-pc) [class*="__dialog"] {
    width: 100%;
    max-width: 100%;
    border-radius: 16px;
}

/*
 * ─── NÚT TRONG HỘP THOẠI ─────────────────────────────────────────────────
 *
 * Chúng vốn vẽ cho chuột: cao ~38px, bo 12px, chữ 13px. Đứng cạnh nút 52px của
 * luồng này thì lạc hẳn — mà người dùng không phân biệt "hộp thoại cũ" với
 * "màn mới", họ chỉ thấy một phần mềm bày hai kiểu.
 *
 * Kéo về cùng cỡ chạm và cùng bo góc. Màu thì đã lo bằng --pos-accent ở trên.
 */
body.pos-theme-mobile-v2 .fixed.inset-0>.relative button {
    min-height: 46px;
    border-radius: var(--m-radius-sm);
    font-size: 14px;
    font-weight: 600;
}

/* Nút đóng hình chữ ✕ ở góc: giữ vuông, đừng kéo dài thành một thanh */
body.pos-theme-mobile-v2 .fixed.inset-0>.relative button.absolute,
body.pos-theme-mobile-v2 .fixed.inset-0>.relative button[class*="text-gray-4"] {
    min-height: 40px;
}

/* Hàng nút ba cái trên khổ 390px: cho xuống dòng thay vì bóp chữ.
   Máy bàn không bao giờ chật tới mức đó — bẻ dòng ở đó chỉ làm hàng nút xộc
   xệch. */
body.pos-theme-mobile-v2:not(.pos-theme-mobile-v2-pc) .fixed.inset-0>.relative .flex.gap-2,
body.pos-theme-mobile-v2:not(.pos-theme-mobile-v2-pc) .fixed.inset-0>.relative .flex.gap-3 {
    flex-wrap: wrap;
}

/* iOS phóng to trang khi ô nhập nhỏ hơn 16px — kể cả ô trong hộp thoại cũ.
   Đây là chuyện của trình duyệt cảm ứng; máy bàn không có, mà 16px/44px ở đó
   làm mọi ô nhập trong hộp thoại phình lên trông rất thô. */
body.pos-theme-mobile-v2:not(.pos-theme-mobile-v2-pc) .fixed.inset-0>.relative input,
body.pos-theme-mobile-v2:not(.pos-theme-mobile-v2-pc) .fixed.inset-0>.relative select,
body.pos-theme-mobile-v2:not(.pos-theme-mobile-v2-pc) .fixed.inset-0>.relative textarea {
    font-size: 16px;
    min-height: 44px;
}

/* ══════════════════════════════════════════════════════════════════════════
   DẢI BÁO — ĐẨY XUỐNG DƯỚI ĐẦU MÀN
   ──────────────────────────────────────────────────────────────────────────
   Dải báo ("Đã thêm …") vốn ghim ở góc trên bên phải. Trên máy bàn góc đó
   trống; trên điện thoại nó đè đúng lên nút ← và nút hành động của đầu màn.
   Thêm một món xong là mất đường quay lại cho tới khi dải báo tự tắt.

   Đẩy xuống ngay dưới đầu màn: nó che nội dung — thứ đọc lại được — thay vì
   che điều hướng.

   !important ở đây là bắt buộc, không phải lười: Bootstrap sinh các lớp tiện
   ích (.top-0, .end-0, .p-3) KÈM SẴN !important, không có cách nào thắng bằng
   độ ưu tiên.
   ══════════════════════════════════════════════════════════════════════════ */
body.pos-theme-mobile-v2 .toast-container {
    top: calc(var(--m-head-h) + 8px) !important;
    left: 12px !important;
    right: 12px !important;
    bottom: auto !important;
    padding: 0 !important;
    pointer-events: none;
}

body.pos-theme-mobile-v2 .toast-container .toast {
    width: 100%;
    max-width: 100%;
    border-radius: var(--m-radius);
    font-size: 14px;
    box-shadow: 0 6px 20px rgba(16, 24, 40, .18);
    pointer-events: auto;
}

body.pos-theme-mobile-v2 .toast-container .toast-body {
    font-size: 14px;
    line-height: 1.4;
}

/* ══════════════════════════════════════════════════════════════════════════
   CỔNG THUẾ (viettelItemReview) — MÀN 1g
   ──────────────────────────────────────────────────────────────────────────
   Cùng một hộp thoại với máy bàn, cùng một bộ luật chặn. Chỉ bày lại cho khổ
   hẹp: hai khung trái/phải xếp thành một cột, đầu hộp trắng như bản vẽ, tờ
   hoá đơn gấp lại được.
   ══════════════════════════════════════════════════════════════════════════ */

/*
 * ĐẦU HỘP: ẩn hẳn cái của máy bàn, dùng cái dựng riêng cho khổ hẹp.
 *
 * Đã thử bày lại cái cũ bằng CSS — đổi nền, đổi màu từng lớp chữ, giấu bớt hai
 * khối. Kết quả: mã đơn trắng trên nền trắng, biến mất mà không hiểu vì sao.
 * Đầu hộp đó nhét bốn thứ vào một hàng ngang; sửa nó bằng CSS là đoán mò.
 *
 * Markup thay thế nằm ở pos-layout-tailwind.php (.pos-tax-review__head-m),
 * chỉ in ra cho luồng này.
 */
body.pos-theme-mobile-v2 .pos-tax-review__head {
    display: none;
}

/*
 * Hộp cổng thuế chiếm TRỌN màn, không phải một thẻ nổi giữa trang — nên không
 * bo góc. Luật bo góc chung cho hộp thoại ở trên sẽ cắt bốn góc và để lộ lớp
 * phủ đen phía sau.
 */
body.pos-theme-mobile-v2 .pos-tax-review__shell {
    border-radius: 0;
    background: var(--m-card);

    /*
     * ─── BỎ HẲN KHỎI DÒNG FLEX ───────────────────────────────────────────
     *
     * Khung này vốn là flex item trong một cột (.fixed.inset-0.flex.flex-col),
     * và flex item mặc định mang `min-height: auto` — **không co nhỏ hơn nội
     * dung của chính nó**. Cái `h-full` viết trên thẻ bị luật đó kẹp lại: đơn
     * ít dòng thì vừa màn, đơn 7 dòng thì khung PHÌNH vượt màn hình, khối kiểm
     * hàng bên trong không bao giờ bị bó lại, và `overflow-y: auto` của nó
     * chẳng có gì để cuộn.
     *
     * Thử chữa bằng `min-height: 0` — vẫn phình. Nên bỏ hẳn nó khỏi dòng flex:
     * `position: absolute` + bốn cạnh dính 0 thì chiều cao do BỐN CẠNH quyết,
     * không còn luật min-height:auto nào áp vào nữa. Đây đúng là khuôn mà các
     * màn bán hàng dùng (.m-screen) — và chúng cuộn tốt.
     *
     * Thẻ cha đã là `position: fixed; inset: 0` nên nó chính là khung chứa.
     */
    position: absolute;
    top: 0;
    right: 0;
    bottom: 0;
    left: 0;
    height: auto;
    min-height: 0;
}

body.pos-theme-mobile-v2 .pos-tax-review__head-m {
    flex: 0 0 auto;
    padding: 12px 14px;
    background: var(--m-card);
    border-bottom: 1px solid var(--m-line);
}

body.pos-theme-mobile-v2 .pos-tax-review__head-m-title {
    font-size: 15px;
    font-weight: 700;
    line-height: 1.3;
    color: var(--m-text);
}

body.pos-theme-mobile-v2 .pos-tax-review__head-m-code {
    margin-top: 3px;
    display: flex;
    align-items: baseline;
    gap: 6px;
    font-size: 12px;
    color: var(--m-text-weak);
}

body.pos-theme-mobile-v2 .pos-tax-review__head-m-code strong {
    font-size: 14px;
    font-weight: 700;
    color: var(--m-primary);
    letter-spacing: -.01em;
}

/*
 * ─── TỜ HOÁ ĐƠN: MỘT TẤM PHỦ TOÀN MÀN ────────────────────────────────────
 *
 * Cùng MỘT thẻ đóng hai vai, không dựng hai bản:
 *
 *   .is-collapsed — nằm trong luồng, chỉ hiện dải bấm "Xem chi tiết"
 *   .is-sheet     — bung ra phủ kín màn, cuộn thoải mái cả dọc lẫn ngang
 *
 * Vì sao phải phủ kín màn: tờ hoá đơn dựng theo khổ giấy A4 — rộng hơn màn, và
 * dài hơn phần màn còn lại sau khi trừ đầu hộp với dải nút. Mở tại chỗ thì phải
 * cuộn nó trong một khung cao chừng ba dòng, vừa cuộn vừa đoán đang ở đâu trong
 * tờ hoá đơn. Mà đây đúng là thứ phải đọc trước khi bấm gửi cục thuế.
 *
 * z-index 1080 > 1075 của chính hộp cổng thuế, nên tấm phủ nằm trên cả dải nút
 * "Gửi thuế & in bill" — cố ý: đang đọc hoá đơn thì không nên bấm gửi được.
 */
body.pos-theme-mobile-v2 .pos-tax-review__preview.is-collapsed .pos-tax-review__paper {
    display: none;
}

body.pos-theme-mobile-v2 .pos-tax-review__preview.is-collapsed {
    background: var(--m-card);
}

/*
 * ─── position: absolute, KHÔNG PHẢI fixed ────────────────────────────────
 *
 * Bản trước dùng `fixed` và không cuộn được. `fixed` trông thì gọn nhưng nó
 * phụ thuộc vào việc KHÔNG có tổ tiên nào tạo khung chứa mới — chỉ cần một
 * `transform`, `filter` hay `contain` ở đâu đó trên chuỗi là nó âm thầm neo
 * vào thẻ đó rồi bị cắt theo overflow của thẻ đó.
 *
 * `absolute` + khung cha `.pos-tax-review__shell` (đã có class `relative`) là
 * ĐÚNG khuôn mà các màn bán hàng đang dùng (.m-screen) — và những màn đó cuộn
 * tốt. Dùng lại khuôn đã chạy thay vì tự nghĩ khuôn mới.
 *
 * Thẻ này nằm trong .pos-tax-review__panes vốn có overflow riêng, nhưng khung
 * chứa của nó là .pos-tax-review__shell — nằm TRÊN thẻ cắt — nên nó thoát ra
 * ngoài vùng cắt đó.
 *
 * height/width 100% khai kèm: có trình duyệt cũ chưa nhận `inset` viết gộp.
 */
body.pos-theme-mobile-v2 .pos-tax-review__preview.is-sheet {
    position: absolute;
    top: 0;
    right: 0;
    bottom: 0;
    left: 0;
    width: 100%;
    height: 100%;
    z-index: 20;
    background: var(--m-bg);
    /* !important cùng lý do với .pos-tax-review__panes: thẻ này cũng mang class
       tiện ích overflow của bộ CSS khác. */
    overflow: auto !important;
    /* cả hai chiều — khổ A4 rộng hơn màn */
    overscroll-behavior: contain;
    /*
     * `auto` chứ không phải `pan-x pan-y`: nó mở luôn cả chụm ngón để phóng to.
     * Tờ hoá đơn khổ A4 trên màn 6 inch thì phóng to là cách đọc tự nhiên nhất,
     * và đây là thứ phải đọc kỹ trước khi gửi cục thuế.
     *
     * Cũng cần để thoát khỏi `#pos-tailwind-app { touch-action: pan-y }` — xem
     * chú thích dài ở .pos-tax-review__panes.
     */
    touch-action: auto;
    padding-bottom: calc(24px + env(safe-area-inset-bottom, 0px));
}

/*
 * Dải bấm: lúc gấp là một hàng trong luồng, lúc mở là thanh tiêu đề của tấm
 * phủ. `position: sticky` lo cả hai vai — mở ra thì nó dính đỉnh tấm phủ, cuộn
 * xuống tới đâu vẫn còn nút Đóng.
 */
body.pos-theme-mobile-v2 .pos-tax-review__peek {
    position: sticky;
    top: 0;
    left: 0;
    z-index: 2;
    width: 100%;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    min-height: 52px;
    padding: 0 14px;
    background: var(--m-card);
    border: 0;
    border-bottom: 1px solid var(--m-line);
    cursor: pointer;
}

body.pos-theme-mobile-v2 .pos-tax-review__preview.is-sheet .pos-tax-review__peek {
    box-shadow: 0 2px 8px rgba(16, 24, 40, .08);
}

body.pos-theme-mobile-v2 .pos-tax-review__peek-title {
    font-size: 15px;
    font-weight: 700;
    color: var(--m-text);
}

body.pos-theme-mobile-v2 .pos-tax-review__peek-act {
    display: flex;
    align-items: center;
    gap: 4px;
    font-size: 14px;
    font-weight: 600;
    color: var(--m-primary);
}

body.pos-theme-mobile-v2 .pos-tax-review__peek-act svg {
    width: 17px;
    height: 17px;
}

/* Tờ hoá đơn giữ nguyên bề ngang giấy, không bóp lại — bóp thì chữ nát hết.
   Người đọc kéo ngang, đó là cách đọc một tờ A4 trên màn hẹp. */
body.pos-theme-mobile-v2 .pos-tax-review__preview.is-sheet .pos-tax-review__paper {
    min-width: 680px;
    padding: 14px;
}

/* Dải nút đáy: giữ nền trắng và luôn nằm trên cùng, đừng để nội dung trượt đè */
/*
 * Dải nút đáy của cổng thuế.
 *
 * Nhãn nút chính đổi theo bước ("Gửi thuế & in bill" → "Đã kiểm tra — gửi thuế
 * & in bill"), dài ngắn không đoán trước được. Xếp ngang thì có bước vừa, có
 * bước tràn. Xếp DỌC thì bước nào cũng vừa, và nút chính luôn nằm đúng một chỗ
 * — ngón cái không phải đi tìm.
 *
 * `column-reverse` để nút chính (đứng sau trong markup) lên trên, nút Hủy
 * xuống dưới: thứ hay bấm thì gần tầm ngón hơn.
 */
body.pos-theme-mobile-v2 .pos-tax-review__panes~div {
    flex: 0 0 auto;
    flex-direction: column-reverse;
    align-items: stretch;
    gap: 8px;
    padding: 10px 12px calc(10px + env(safe-area-inset-bottom, 0px));
    background: var(--m-card);
}

body.pos-theme-mobile-v2 .pos-tax-review__panes~div button {
    width: 100%;
}

/*
 * ─── VÙNG CUỘN ───────────────────────────────────────────────────────────
 *
 * Hai khung trái/phải xếp thành một cột, và CHÍNH KHỐI NÀY là thứ cuộn — không
 * phải cả trang. Người bán cuộn trong vùng kiểm hàng, còn đầu hộp và dải nút
 * đáy đứng yên.
 *
 * `background` phải khai: hai khung con chỉ cao bằng nội dung, phần cột còn
 * thừa không có nền nào cả và lớp phủ đen của hộp thoại lộ ra — đúng mảng đen
 * xấu khi gấp tờ hoá đơn lại.
 *
 * `padding-bottom` để dòng cuối không nằm khuất dưới dải nút.
 */
body.pos-theme-mobile-v2 .pos-tax-review__panes {
    flex: 1 1 auto;
    min-height: 0;
    flex-direction: column;
    /*
     * ─── !important Ở ĐÂY LÀ BẮT BUỘC ────────────────────────────────────
     *
     * Thẻ này mang class Tailwind `overflow-hidden`. Ngoài Tailwind, trang còn
     * nạp một bộ tiện ích Bootstrap (core.css) khai:
     *
     *     .overflow-hidden { overflow: hidden !important; }
     *
     * `!important` thì không độ ưu tiên nào thắng nổi — DevTools gạch ngang
     * dòng `overflow-y: auto` của ta. Bố cục đúng, chiều cao đúng, touch-action
     * đúng, mà khối vẫn không phải là khối cuộn.
     *
     * Đây là lần thứ hai cùng một kiểu bẫy (xem dải báo ở mục 17): muốn thắng
     * một luật đã mang sẵn !important thì phải !important, rồi dựa vào độ ưu
     * tiên cao hơn để phân thắng bại.
     */
    overflow-y: auto !important;
    overscroll-behavior: contain;
    background: var(--m-card);
    padding-bottom: 16px;

    /*
     * KHÔNG cần khai `touch-action` ở đây.
     *
     * Đầu trang có `#pos-tailwind-app { touch-action: pan-y }` siết cử chỉ chạm
     * cho cả cây con — nhưng `pan-y` vốn đã cho vuốt DỌC, mà khối này chỉ cuộn
     * dọc. Đã thử khai `touch-action: auto` ở đây trong lúc truy lỗi; gỡ ra rồi
     * vẫn vuốt tốt, nên nó là dòng thừa.
     *
     * Chỗ THẬT SỰ cần là tấm phủ tờ hoá đơn — nó kéo NGANG và phóng to, hai thứ
     * `pan-y` chặn.
     */
}

body.pos-theme-mobile-v2 .pos-tax-review__check {
    width: 100% !important;
    /* đè style="width:420px" viết thẳng trên thẻ */
    flex: 0 0 auto;
    overflow: visible;
    border-right: 0;
    border-bottom: 1px solid #E5E7EB;
}

body.pos-theme-mobile-v2 .pos-tax-review__preview {
    flex: 0 0 auto;
    /*
     * `visible` để khung này cao bằng nội dung và để KHỐI CHA cuộn — chỉ đúng
     * lúc đang gấp. Lúc mở thành tấm phủ thì luật .is-sheet ở trên đè lại
     * thành `auto` (độ ưu tiên cao hơn), và chính nó tự cuộn.
     */
    overflow: visible;
}

/* Tờ hoá đơn xem trước rộng theo khổ giấy A4 — cho nó cuộn ngang trong khung
   của nó, đừng bóp lại: bóp thì chữ nhỏ tới mức không đọc nổi, mà đây đúng là
   thứ nhân viên phải đọc trước khi bấm gửi. */
body.pos-theme-mobile-v2 .pos-tax-review__preview table,
body.pos-theme-mobile-v2 .tgs-review-table-wrap,
body.pos-theme-mobile-v2 .pos-compact-table-wrap,
body.pos-theme-mobile-v2 .pos-promo-table-wrap {
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
}

/* Dải nút đáy của hộp thuế: hai nút chia đôi bề ngang, cao đủ để chạm. */
body.pos-theme-mobile-v2 .pos-tax-review__panes~.flex-shrink-0 button,
body.pos-theme-mobile-v2 .pos-tax-review__panes+div button {
    min-height: 46px;
}

/* ══════════════════════════════════════════════════════════════════════════
   MÁY BÀN: TRẢ LẠI BỐ CỤC HAI KHUNG CHO CỔNG THUẾ
   ──────────────────────────────────────────────────────────────────────────
   Cả mục "CỔNG THUẾ" ở trên viết cho khổ 390px: gộp hai khung thành một cột,
   thay đầu hộp, gấp tờ hoá đơn lại sau một dải "Xem chi tiết". Đúng cho điện
   thoại — nhưng nó nhận cả MÁY BÀN, nơi màn rộng 1900px và tờ hoá đơn thừa sức
   nằm cạnh danh sách kiểm.

   Hậu quả nhìn thấy: màn kiểm thuế trên máy bàn chỉ còn một cột danh sách với
   một dải "Preview hóa đơn ›" — nhân viên phải bấm thêm một nhịp rồi đọc hoá
   đơn trong một tấm phủ, trong khi bản máy bàn cũ bày sẵn cả tờ ngay bên phải.

   Ở đây trả lại đúng bố cục cũ. KHÔNG sửa mục trên thành `:not(...)` cho từng
   luật: mục đó là một khối liền mạch của khổ hẹp, xé lẻ ra thì đọc mất mạch;
   gom phần trả lại vào MỘT chỗ thì mở ra là thấy hết những gì máy bàn khác đi.
   ══════════════════════════════════════════════════════════════════════════ */

/* Đầu hộp: dùng lại dải xanh của máy bàn, bỏ dải trắng dựng cho khổ hẹp */
body.pos-theme-mobile-v2-pc .pos-tax-review__head {
    display: flex;
}

body.pos-theme-mobile-v2-pc .pos-tax-review__head-m {
    display: none;
}

/* Hai khung về lại trái/phải; mỗi khung tự cuộn, khối cha không cuộn.
   !important đối lại !important của luật khổ hẹp — xem chú thích ở đó. */
body.pos-theme-mobile-v2-pc .pos-tax-review__panes {
    flex-direction: row;
    overflow: hidden !important;
    padding-bottom: 0;
}

/* Khung kiểm hàng: đúng 420px như bản vẽ máy bàn, kẻ dọc ngăn với tờ hoá đơn */
body.pos-theme-mobile-v2-pc .pos-tax-review__check {
    width: 420px !important;
    flex: 0 0 420px;
    overflow-y: auto;
    border-right: 1px solid #E5E7EB;
    border-bottom: 0;
}

/*
 * Tờ hoá đơn: bỏ hẳn trò gấp/mở của khổ hẹp, bày thẳng ở khung phải.
 *
 * Phải viết cả `.is-collapsed` lẫn `.is-sheet`: hai class đó do Alpine gắn theo
 * `mobileTaxSheetOpen`, và cờ đó vẫn tồn tại trên máy bàn. Ẩn dải bấm đi thì
 * người dùng không mở được nữa, nhưng đừng để bố cục phụ thuộc vào việc "chắc
 * không ai bấm".
 */
body.pos-theme-mobile-v2-pc .pos-tax-review__preview,
body.pos-theme-mobile-v2-pc .pos-tax-review__preview.is-collapsed,
body.pos-theme-mobile-v2-pc .pos-tax-review__preview.is-sheet {
    position: static;
    flex: 1 1 auto;
    width: auto;
    height: auto;
    z-index: auto;
    background: #F3F4F6;
    overflow-y: auto !important;
    overflow-x: auto;
    padding-bottom: 0;
}

body.pos-theme-mobile-v2-pc .pos-tax-review__preview.is-collapsed .pos-tax-review__paper {
    display: block;
}

body.pos-theme-mobile-v2-pc .pos-tax-review__preview.is-sheet .pos-tax-review__paper {
    min-width: 0;
    padding: 20px;
}

/* Dải "Preview hóa đơn › Xem chi tiết" chỉ có nghĩa khi tờ hoá đơn đang bị gấp */
body.pos-theme-mobile-v2-pc .pos-tax-review__peek {
    display: none;
}

/* Dải nút đáy: một hàng ngang như cũ — nhắc phím tắt bên trái, hai nút bên
   phải. Xếp dọc là kiểu của khổ hẹp, ở đây chỉ tổ ăn ba dòng chiều cao. */
body.pos-theme-mobile-v2-pc .pos-tax-review__panes~div {
    flex-direction: row;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    padding: 12px 20px;
}

body.pos-theme-mobile-v2-pc .pos-tax-review__panes~div button {
    width: auto;
}

body.pos-theme-mobile-v2 {
    font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
}

/* Hộp thu tiền mặt của màn PC KHÔNG dùng ở luồng này: màn "Thanh toán" đã hỏi
   tiền khách đưa rồi. mobileConfirmPayment() vẫn cho submitOrder() mở nó lên
   để đi qua đủ cổng, nhưng chốt ngay trong cùng một nhịp — ẩn để không loé. */
body.pos-theme-mobile-v2 #pos-cash-input-modal {
    display: none !important;
}

<?php
/* ═══════════════════════════════════════════════════════════════════════════
   ẢNH NỀN CỦA GIAO DIỆN SHOP (Quốc Khánh, Trung Thu…)
   ═══════════════════════════════════════════════════════════════════════════ */
$tgs_mv2_co_theme=class_exists('TGS_POS_Shop_Theme');
$tgs_mv2_bg=$tgs_mv2_co_theme ? TGS_POS_Shop_Theme::bg_url() : '';
$tgs_mv2_tokens=$tgs_mv2_co_theme ? TGS_POS_Shop_Theme::mv2_tokens() : [];

if ($tgs_mv2_tokens) : ?>

/*
 * ─── TÔNG MÀU CỦA GIAO DIỆN ──────────────────────────────────────────────
 *
 * Đổi đúng bốn token màu chủ đạo, không đụng tới màu ĐỎ báo lỗi / XANH LÁ báo
 * thành công — hai màu đó mang nghĩa cố định, đổi theo mùa là mất luôn nghĩa.
 *
 * Khai ở body chứ không ở khung: các hộp thoại dùng chung (chia tiền, hoá đơn,
 * cổng thuế) in ở gốc trang, ngoài khung .pos-mobile-v2.
 */
body.pos-theme-mobile-v2 {
    <?php

    /*
 * Đổi CẢ HAI bộ token, không chỉ bộ của luồng này:
 *
 *   --m-*      luồng màn chạm (nút, số tiền, thẻ hàng)
 *   --pos-c-*  bản cổ điển
 *
 * Cần bộ thứ hai vì THANH MENU là thành phần dùng chung — chính file
 * pos-compact-menu.php mà bản cổ điển dùng — và nút của nó tô bằng
 * `var(--pos-c-primary)`, khai ở :root với màu xanh #2563EB. Chỉ đổi --m-primary
 * thì cả màn ngả đỏ mà riêng hàng menu trên cùng vẫn xanh, nhìn như hai phần
 * mềm dán vào nhau.
 *
 * Khai ở body nên thắng được :root mà không phải !important, và chỉ ăn trong
 * phạm vi luồng này.
 */
    foreach ([ 'primary'=> ['--m-primary', '--pos-c-primary'],
        'primary_dark'=> ['--m-primary-dark', '--pos-c-primary-dark'],
        'primary_weak'=> ['--m-primary-weak'],
        'primary_line'=> ['--m-primary-line'],
        'card'=> ['--m-card', '--pos-c-card'],
        'canvas'=> ['--m-bg', '--pos-c-bg'],
        ] as $tgs_k=> $tgs_vars) : if (empty($tgs_mv2_tokens[$tgs_k])) {
        continue;
    }

    foreach ($tgs_vars as $tgs_var) : ?><?php echo $tgs_var;
    ?>: <?php echo esc_attr($tgs_mv2_tokens[$tgs_k]);
    ?>;
    <?php endforeach;
    endforeach;
    ?>
}

/*
 * ─── HAI NÚT MENU PHỤ VÀ CÁC MỤC TRONG DANH SÁCH XỔ ──────────────────────
 *
 * "Nhật ký hoạt động", "Giao diện bán hàng" và mọi mục con trong menu xổ xuống
 * tô bằng mã màu XANH GHI THẲNG trong pos-layout-tailwind.php, không qua token
 * nào — nên đổi --pos-c-primary ở trên không với tới chúng. Sáu nút nhóm đã đỏ
 * mà hai nút này còn xanh thì hàng menu nhìn như vá.
 *
 * Chỉ tô ba lớp NÀY. KHÔNG tô cả .pos-compact-menu__btn: lớp đó còn có Xóa giỏ
 * (--danger, chữ xám nền trắng), Toàn cảnh (--light), nút test (--tester) —
 * chúng mang bảng màu riêng, đè nền lên mà giữ nguyên màu chữ là chữ xám nằm
 * trên nền đỏ. Bản cổ điển cũng dừng đúng ở ranh giới này.
 */
body.pos-theme-mobile-v2 .pos-compact-menu__btn--promoted,
body.pos-theme-mobile-v2 .pos-compact-menu__btn--child {
    background: var(--m-primary-weak);
    border-color: var(--m-primary-line);
    color: var(--m-primary-dark);
}

body.pos-theme-mobile-v2 .pos-compact-menu__btn--promoted:hover,
body.pos-theme-mobile-v2 .pos-compact-menu__btn--child:hover {
    background: color-mix(in srgb, var(--m-primary) 12%, #fff);
    border-color: var(--m-primary);
}

/* Bóng đổ của mục con cũng đang xanh — kéo về tông chung */
body.pos-theme-mobile-v2 .pos-compact-menu__btn--child {
    box-shadow: 0 5px 14px color-mix(in srgb, var(--m-primary) 14%, transparent);
}

<?php if ( !empty($tgs_mv2_tokens['strip'][0]) && !empty($tgs_mv2_tokens['strip'][1])) : ?>

/*
 * ─── DẢI CỜ Ở MÉP TRÊN ───────────────────────────────────────────────────
 *
 * Vẽ bằng gradient lặp, cao 3px, trôi ngang một vòng 24 giây. Bê nguyên cách
 * làm của bản cổ điển, kể cả lý do đặt nó ở MÉP: nhìn thấy khi đưa mắt lên,
 * nhưng không nhúc nhích trong tầm mắt lúc đang đọc số.
 *
 * Chỉ chạy background-position — không đụng thuộc tính bắt trình duyệt tính
 * lại bố cục. Máy bán ở shop phần lớn yếu.
 */
.pos-mobile-v2::after {
    content: '';
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    height: 3px;
    z-index: 60;
    /* trên vỏ (z-index 40), dưới hộp thoại */
    pointer-events: none;
    background-image: repeating-linear-gradient(90deg,
            <?php echo esc_attr($tgs_mv2_tokens['strip'][0]); ?> 0px,
            <?php echo esc_attr($tgs_mv2_tokens['strip'][0]); ?> 46px,
            <?php echo esc_attr($tgs_mv2_tokens['strip'][1]); ?> 46px,
            <?php echo esc_attr($tgs_mv2_tokens['strip'][1]); ?> 78px);
    background-size: 156px 100%;
    animation: tgs-mv2-dai-co 24s linear infinite;
}

@keyframes tgs-mv2-dai-co {
    to {
        background-position: 156px 0;
    }
}

/* Đặt cuối file để thắng các luật chung của modal PC bên trên. */
@media (max-width: 767px) {
    body.pos-theme-mobile-v2 .m-mobile-modal {
        align-items: flex-end !important;
        padding: 0 !important;
    }

    body.pos-theme-mobile-v2 .m-mobile-modal>.m-mobile-modal__panel {
        width: 100% !important;
        max-width: none !important;
        margin: 0 !important;
        border-radius: 18px 18px 0 0 !important;
    }

    body.pos-theme-mobile-v2 .m-mobile-modal .m-mobile-modal__foot {
        flex-wrap: nowrap !important;
    }
}

/* Trang tiện ích mở trong iframe: mobile chỉ cần tên trang và nút quay lại. */
@media (max-width: 767px) {
    body.pos-theme-mobile-v2 .pos-compact-page-modal--responsive {
        z-index: 1200;
        padding: 0 !important;
    }

    body.pos-theme-mobile-v2 .pos-compact-page-modal--responsive .pos-compact-page-modal__dialog {
        width: 100% !important;
        height: 100dvh !important;
        border: 0 !important;
        border-radius: 0 !important;
    }

    body.pos-theme-mobile-v2 .pos-compact-page-modal--responsive .pos-compact-page-modal__header {
        min-height: 56px;
        padding: 8px 12px;
        background: var(--m-card);
        border-color: var(--m-line);
    }

    body.pos-theme-mobile-v2 .pos-compact-page-modal--responsive .pos-compact-page-modal__eyebrow,
    body.pos-theme-mobile-v2 .pos-compact-page-modal--responsive .pos-compact-page-modal__hint {
        display: none;
    }

    body.pos-theme-mobile-v2 .pos-compact-page-modal--responsive .pos-compact-page-modal__name {
        overflow: hidden;
        color: var(--m-text);
        font-size: 16px;
        font-weight: 800;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    body.pos-theme-mobile-v2 .pos-compact-page-modal--responsive .pos-compact-page-modal__close {
        flex: 0 0 40px;
        width: 40px;
        min-height: 40px;
        padding: 0;
        border-radius: 10px;
        background: var(--m-primary-weak);
        color: var(--m-primary);
        box-shadow: none;
    }

    body.pos-theme-mobile-v2 .pos-compact-page-modal--responsive .pos-compact-page-modal__close-label {
        display: none;
    }

    body.pos-theme-mobile-v2 .pos-compact-page-modal--responsive .pos-compact-page-modal__close svg {
        width: 20px;
        height: 20px;
    }

    body.pos-theme-mobile-v2 .pos-compact-page-modal--responsive .pos-compact-page-modal__body {
        background: var(--m-bg);
    }
}

<?php endif;
?><?php if ( !empty($tgs_mv2_tokens['grand'])) : ?>

/*
 * ─── KHỐI TỔNG THANH TOÁN: NỀN CHUYỂN MÀU + MỘT VỆT SÁNG QUÉT QUA ────────
 *
 * Đây là con số người bán đọc cho khách, nên vệt sáng phải đi QUA rồi ĐỨNG
 * YÊN, không nhấp nháy thường trực. Giữ đúng nhịp của bản cổ điển: quét xong ở
 * 55% của vòng 6 giây rồi nằm im tới hết — gần một nửa thời gian màn hoàn toàn
 * tĩnh.
 *
 * Vệt chỉ phủ trắng 0.22, không đủ để làm chìm chữ ở bất kỳ khoảnh khắc nào.
 */
.pos-mobile-v2 .m-grand {
    background: <?php echo esc_attr($tgs_mv2_tokens['grand']);
    ?>;
    position: relative;
    overflow: hidden;
}

.pos-mobile-v2 .m-grand::after {
    content: '';
    position: absolute;
    top: 0;
    bottom: 0;
    width: 45%;
    pointer-events: none;
    background: linear-gradient(100deg,
            transparent 0%, rgba(255, 255, 255, .22) 50%, transparent 100%);
    transform: translateX(-160%);
    animation: tgs-mv2-quet-sang 6s ease-in-out infinite;
}

@keyframes tgs-mv2-quet-sang {
    0% {
        transform: translateX(-160%);
    }

    55% {
        transform: translateX(320%);
    }

    100% {
        transform: translateX(320%);
    }
}

<?php endif;
?>

/*
 * Máy nào khai "bớt chuyển động" thì tắt hẳn cả hai. Bản cổ điển chưa có phần
 * này; ở đây thêm vì nó gần như miễn phí, mà người bị chóng mặt vì chuyển động
 * thì đứng bán cả ca chứ không xem một lát.
 */
@media (prefers-reduced-motion: reduce) {

    .pos-mobile-v2::after,
    .pos-mobile-v2 .m-grand::after {
        animation: none;
    }
}

<?php endif;
?><?php if ($tgs_mv2_bg===''&& !empty($tgs_mv2_tokens['wash'])) : ?>

/*
 * ─── NỀN VẼ BẰNG GRADIENT (giao diện không có ảnh) ───────────────────────
 *
 * Vài vệt sáng ở góc, đủ để khung không phẳng lì. Không phải tải thêm file
 * nào, và không có đường dẫn ảnh nào để sai.
 *
 * Vẫn phải gỡ nền đặc của các lớp nằm giữa, y như nhánh có ảnh — không thì
 * chúng phủ kín và vệt sáng thành vô nghĩa.
 */
.pos-mobile-v2 {
    background-image: <?php echo $tgs_mv2_tokens['wash'];
    ?>;
}

.pos-mobile-v2 .m-screen,
.pos-mobile-v2--pc .m-screen,
.pos-mobile-v2 .m-pc,
.pos-mobile-v2 .m-body,
.pos-mobile-v2 .m-pc__pick .m-pc__scroll {
    background: transparent;
}

.pos-mobile-v2 .m-pc__cart {
    background: rgba(255, 255, 255, .70);
}

.pos-mobile-v2 .m-pc__pick {
    background: rgba(255, 255, 255, .34);
}

<?php endif;
?><?php if ($tgs_mv2_bg !=='') : ?>

/*
 * ─── ẢNH NỀN ─────────────────────────────────────────────────────────────
 *
 * Giữ đúng ba nguyên tắc mà bản bày cổ điển đã đặt ra (xem đầu
 * theme-quoc-khanh.php), vì lý do của chúng không đổi theo cách bày:
 *
 *   1. NỀN PHẢI CHÌM. Nhân viên nhìn màn này suốt ca để đọc mã hàng và tiền —
 *      ảnh nổi lên là đọc số sai.
 *   2. MỘT lớp phủ duy nhất, khai chồng thẳng lên ảnh trong cùng một
 *      background-image. Tách thành hai lớp mờ chồng nhau thì chúng nhân vào
 *      nhau và ảnh gần như biến mất — lỗi đã mắc một lần ở bản Trung Thu.
 *   3. KHÔNG hiệu ứng động. Bản cổ điển có dải cờ trôi ở mép trên; ở đây mép
 *      trên là thanh menu và hàng tab hoá đơn, chỗ tay đang bấm.
 *
 * Ảnh gắn lên VỎ, không gắn lên từng màn: các màn chồng lên nhau bằng
 * `position: absolute; inset: 0`, gắn từng màn là mỗi lần đổi màn ảnh lại nhảy
 * một nhịp.
 */
.pos-mobile-v2 {
    /*
     * ⚠ Mấy con số phủ này đi theo độ sáng của ẢNH. Đổi ảnh là phải chỉnh lại.
     *
     * Đã đi qua hai lần sai để tới con số này:
     *
     *   0.88–0.93 — quá dày, nhìn như chưa gắn gì.
     *   0.30–0.58 — bằng bản cổ điển, nhưng ở cách bày MỚI thì hỏng: ảnh vẽ
     *     cho bản cũ, chỗ giữa để trống vì bản cũ có bảng hàng thưa ở giữa. Cách
     *     bày mới nhét lưới thẻ hàng vào đúng chỗ đó, nên Tháp Rùa nằm sau các
     *     thẻ và bị chúng cắt vụn — nhận ra là cái gì mà lại không đọc được, kiểu
     *     khó chịu nhất.
     *
     * Nên ở đây phủ dày hơn bản cổ điển: đủ để ảnh chỉ còn là một mảng màu ám,
     * không còn là một VẬT có hình thù đi tranh chỗ với thẻ hàng. Phần làm người
     * ta nhận ra bộ giao diện đã chuyển sang tông màu ở khối trên.
     */
    background-image:
        linear-gradient(180deg,
            rgba(255, 255, 255, .74) 0%,
            rgba(255, 255, 255, .70) 55%,
            rgba(255, 255, 255, .58) 100%),
        url('<?php echo esc_url($tgs_mv2_bg); ?>');
    background-size: cover, cover;
    background-position: center, center;
    background-repeat: no-repeat, no-repeat;
}

/*
 * Gỡ nền đặc của các lớp nằm giữa vỏ và nội dung. Không gỡ thì ảnh bị chính
 * mấy lớp này phủ kín, và công gắn ảnh ở trên thành vô nghĩa.
 */
.pos-mobile-v2 .m-screen,
.pos-mobile-v2--pc .m-screen,
.pos-mobile-v2 .m-pc,
.pos-mobile-v2 .m-pc__pick .m-pc__scroll {
    background: transparent;
}

/*
 * HAI CỘT ĐỤC KHÁC NHAU, VÌ CHÚNG GÁNH VIỆC KHÁC NHAU.
 *
 *   • CỘT GIỎ (trái) — 0.88. Chỗ có số lượng, đơn giá, tổng tiền, đọc liên
 *     tục. Gần như phẳng hẳn.
 *   • LƯỚI HÀNG (phải) — 0.55. Thẻ hàng vốn trắng đặc nên chữ không hề bị lấn;
 *     ảnh chỉ ló ra ở khe giữa các thẻ, đủ để thấy sắc màu của dịp lễ mà không
 *     ai phải đọc chữ đè lên nó.
 */
.pos-mobile-v2 .m-pc__cart {
    background: rgba(255, 255, 255, .88);
}

.pos-mobile-v2 .m-pc__pick {
    background: rgba(255, 255, 255, .38);
}

/* Ô tìm ghim đỉnh cột phải: đục hơn phần lưới để chữ trong ô không bị nền lấn */
.pos-mobile-v2 .m-pc__pick-head {
    background: rgba(255, 255, 255, .88);
}

/* Thân màn ở khổ điện thoại — để ảnh hiện giữa các thẻ */
.pos-mobile-v2 .m-body {
    background: transparent;
}

/*
 * Thẻ hàng, dải tiền, đầu cột, ô nhập giữ TRẮNG ĐẶC. Đó là các mặt phẳng để
 * đọc số; ảnh chạy phía sau chữ là mất luôn cái lợi của việc bày rõ ràng.
 */
<?php endif;
?>

/* Luôn in phần này: shop không có token trang trí vẫn cần modal tiện ích mobile. */
@media (max-width: 767px) {
    body.pos-theme-mobile-v2 .pos-compact-page-modal--responsive {
        z-index: 1200;
        padding: 0 !important;
    }

    body.pos-theme-mobile-v2 .pos-compact-page-modal--responsive .pos-compact-page-modal__dialog {
        width: 100% !important;
        height: 100dvh !important;
        border: 0 !important;
        border-radius: 0 !important;
    }

    body.pos-theme-mobile-v2 .pos-compact-page-modal--responsive .pos-compact-page-modal__header {
        min-height: 56px;
        padding: 8px 12px;
        background: var(--m-card);
        border-color: var(--m-line);
    }

    body.pos-theme-mobile-v2 .pos-compact-page-modal--responsive .pos-compact-page-modal__eyebrow,
    body.pos-theme-mobile-v2 .pos-compact-page-modal--responsive .pos-compact-page-modal__hint,
    body.pos-theme-mobile-v2 .pos-compact-page-modal--responsive .pos-compact-page-modal__close-label {
        display: none;
    }

    body.pos-theme-mobile-v2 .pos-compact-page-modal--responsive .pos-compact-page-modal__name {
        overflow: hidden;
        color: var(--m-text);
        font-size: 16px;
        font-weight: 800;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    body.pos-theme-mobile-v2 .pos-compact-page-modal--responsive .pos-compact-page-modal__close {
        flex: 0 0 40px;
        justify-content: center;
        align-items: center;
        width: 40px;
        min-height: 40px;
        padding: 0;
        border-radius: 10px;
        background: var(--m-primary-weak);
        color: var(--m-primary);
        box-shadow: none;
    }

    body.pos-theme-mobile-v2 .pos-compact-page-modal--responsive .pos-compact-page-modal__close svg {
        width: 20px;
        height: 20px;
    }

    body.pos-theme-mobile-v2 .pos-compact-page-modal--responsive .pos-compact-page-modal__body {
        background: var(--m-bg);
    }
}
</style>