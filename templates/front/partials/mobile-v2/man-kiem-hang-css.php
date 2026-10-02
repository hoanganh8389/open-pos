<?php
/**
 * CSS màn "Kiểm hàng" + khối "Kiểm hàng" ở màn Tổng quan (mobile-v2).
 *
 * Mọi class mang tiền tố msc- — không đụng CSS dùng chung của các màn khác.
 * In MỘT lần ngoài các <template x-if> của màn (xem vo-man.php).
 *
 * @package tgs_pos
 */

defined('ABSPATH') || exit;
?>
<style>
/* ── Khối Kiểm hàng ở màn Tổng quan ───────────────────────────────────── */
.pos-mobile-v2 .msc-home {
    margin: 14px 0 4px;
    padding: 12px;
    border-radius: 16px;
    background: linear-gradient(135deg, #FFF7E6, #FFFBF2);
    border: 1px solid #F8D38A;
}
.pos-mobile-v2 .msc-home__title { display: flex; align-items: center; gap: 8px; font-weight: 800; color: #8A4B00; font-size: 15px; }
.pos-mobile-v2 .msc-home__title svg { width: 20px; height: 20px; }
.pos-mobile-v2 .msc-home__desc { font-size: 12px; color: #9A6A1F; margin: 2px 0 10px; }
.pos-mobile-v2 .msc-home__btns { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; }
.pos-mobile-v2 .msc-home__btn {
    display: flex; flex-direction: column; align-items: flex-start; gap: 2px;
    padding: 12px; border-radius: 12px; border: 0; text-align: left;
    color: #fff; font-weight: 800; font-size: 14px; line-height: 1.25;
}
.pos-mobile-v2 .msc-home__btn small { font-weight: 500; font-size: 11px; opacity: .92; }
.pos-mobile-v2 .msc-home__btn--special { background: #F59E0B; }
.pos-mobile-v2 .msc-home__btn--full { background: var(--m-primary, #0B63CE); }

/* ── Màn Kiểm hàng ────────────────────────────────────────────────────── */
.pos-mobile-v2 .msc-body { padding-top: 0; }
.pos-mobile-v2 .msc-top {
    position: sticky; top: 0; z-index: 3;
    margin: 0 -14px 8px; padding: 10px 14px 8px;
    background: var(--m-bg, #F3F5F9);
}
.pos-mobile-v2 .msc-progress__text { display: flex; gap: 6px; align-items: baseline; font-size: 12px; color: var(--m-text-weak, #6B7280); }
.pos-mobile-v2 .msc-progress__text b { font-size: 15px; color: #0F172A; }
.pos-mobile-v2 .msc-progress__bar { height: 6px; margin: 6px 0 10px; border-radius: 99px; background: #E2E8F0; overflow: hidden; }
.pos-mobile-v2 .msc-progress__bar i { display: block; height: 100%; background: #16A34A; transition: width .25s; }

.pos-mobile-v2 .msc-search {
    display: flex; align-items: center; gap: 8px;
    padding: 0 6px 0 12px; border: 1px solid #CBD5E1; border-radius: 12px; background: #fff;
}
.pos-mobile-v2 .msc-search > svg { width: 18px; height: 18px; color: #94A3B8; flex: none; }
.pos-mobile-v2 .msc-search input {
    flex: 1; min-width: 0; height: 42px; border: 0; outline: 0; background: transparent; font-size: 15px;
}
.pos-mobile-v2 .msc-scan-btn {
    flex: none; width: 36px; height: 36px; border: 0; border-radius: 10px;
    background: var(--m-primary-weak, #EAF1FE); color: var(--m-primary, #0B63CE);
    display: inline-flex; align-items: center; justify-content: center;
}
.pos-mobile-v2 .msc-scan-btn svg { width: 20px; height: 20px; }

.pos-mobile-v2 .msc-chips { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 8px; }
.pos-mobile-v2 .msc-chips button {
    padding: 6px 12px; border-radius: 99px; border: 1px solid #CBD5E1; background: #fff;
    font-size: 13px; font-weight: 600; color: #334155;
}
.pos-mobile-v2 .msc-chips button.is-on { background: #0F172A; border-color: #0F172A; color: #fff; }
/* "Ẩn tồn 0" là công tắc riêng (chồng lên Tất cả/Chưa/Đã kiểm) -> màu khác cho khỏi nhầm */
.pos-mobile-v2 .msc-chips button.msc-chip-zero { border-style: dashed; }
.pos-mobile-v2 .msc-chips button.msc-chip-zero.is-on { background: #B45309; border-color: #B45309; border-style: solid; color: #fff; }

.pos-mobile-v2 .msc-group {
    margin: 12px 2px 6px; font-size: 12px; font-weight: 800; color: #475569;
    text-transform: uppercase; letter-spacing: .02em;
}

.pos-mobile-v2 .msc-row {
    display: flex; align-items: flex-start; gap: 10px;
    padding: 12px; margin-bottom: 8px; border-radius: 14px;
    background: #fff; border: 1px solid #E2E8F0;
}
.pos-mobile-v2 .msc-row.is-done { background: #F0FDF4; border-color: #86EFAC; }
.pos-mobile-v2 .msc-row__body { flex: 1; min-width: 0; }
.pos-mobile-v2 .msc-row__name { font-weight: 700; font-size: 14px; color: #0F172A; line-height: 1.3; }
.pos-mobile-v2 .msc-row__meta { font-size: 11.5px; color: #94A3B8; margin-top: 2px; word-break: break-all; }
.pos-mobile-v2 .msc-row__small { display: flex; flex-wrap: wrap; gap: 4px 10px; font-size: 12px; color: #64748B; margin-top: 4px; }
.pos-mobile-v2 .msc-moved { color: #B45309; font-weight: 600; }
.pos-mobile-v2 .msc-row__note {
    margin-top: 6px; padding: 5px 8px; border-radius: 8px;
    background: #FFFBEB; color: #92400E; font-size: 12px; white-space: pre-wrap;
}

/* Số / đơn vị / phần lẻ tách màu — đọc nhanh trước kệ */
.pos-mobile-v2 .msc-qty { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; margin-top: 6px; }
.pos-mobile-v2 .msc-qty b { font-size: 20px; font-weight: 900; color: #0F172A; line-height: 1; }
.pos-mobile-v2 .msc-qty b.is-neg { color: #DC2626; }
.pos-mobile-v2 .msc-qty__u {
    padding: 2px 8px; border-radius: 8px; background: #EEF2FF; color: #4338CA; font-weight: 800; font-size: 13px;
}
.pos-mobile-v2 .msc-qty__r {
    padding: 2px 8px; border-radius: 8px; background: #FFF7ED; color: #C2410C; font-weight: 800; font-size: 13px;
}
.pos-mobile-v2 .msc-qty--big b { font-size: 30px; }
.pos-mobile-v2 .msc-qty--big .msc-qty__u,
.pos-mobile-v2 .msc-qty--big .msc-qty__r { font-size: 15px; }

.pos-mobile-v2 .msc-check,
.pos-mobile-v2 .msc-note-btn {
    flex: none; width: 38px; height: 38px; border-radius: 12px;
    display: inline-flex; align-items: center; justify-content: center;
}
.pos-mobile-v2 .msc-check { border: 2px solid #CBD5E1; background: #fff; color: transparent; }
.pos-mobile-v2 .msc-check svg { width: 22px; height: 22px; }
.pos-mobile-v2 .msc-row.is-done .msc-check { border-color: #16A34A; background: #16A34A; color: #fff; }
.pos-mobile-v2 .msc-note-btn { border: 0; background: #F1F5F9; color: #64748B; position: relative; }
.pos-mobile-v2 .msc-note-btn svg { width: 18px; height: 18px; }
.pos-mobile-v2 .msc-note-btn.has-note { background: #FEF3C7; color: #B45309; }
.pos-mobile-v2 .msc-note-btn.has-note::after {
    content: ""; position: absolute; top: 6px; right: 6px; width: 7px; height: 7px; border-radius: 50%; background: #F59E0B;
}

.pos-mobile-v2 .msc-more { text-align: center; margin: 6px 0; }
.pos-mobile-v2 .msc-count { text-align: center; font-size: 12px; color: #94A3B8; margin-top: 4px; }
.pos-mobile-v2 .msc-loading { text-align: center; padding: 24px 0; color: #64748B; font-size: 13px; }
.pos-mobile-v2 .msc-error {
    display: flex; align-items: center; justify-content: space-between; gap: 8px;
    padding: 10px 12px; margin: 6px 0; border-radius: 10px; background: #FEF2F2; color: #B91C1C; font-size: 13px;
}
.pos-mobile-v2 .msc-error button { border: 0; background: #fff; color: #B91C1C; border-radius: 8px; padding: 4px 10px; font-weight: 700; }

@keyframes msc-spin { to { transform: rotate(360deg); } }
.pos-mobile-v2 .msc-spin { display: inline-flex; animation: msc-spin 0.9s linear infinite; }

/* Hộp quét / ghi chú: trượt từ đáy lên, phủ trên danh sách (danh sách giữ nguyên chỗ cuộn) */
.pos-mobile-v2 .msc-sheet { position: fixed; inset: 0; z-index: 1040; display: flex; align-items: flex-end; justify-content: center; }
.pos-mobile-v2 .msc-sheet--note { z-index: 1045; }
.pos-mobile-v2 .msc-sheet__bg { position: absolute; inset: 0; background: rgba(15, 23, 42, .45); }
.pos-mobile-v2 .msc-sheet__box {
    position: relative; width: 100%; max-width: 520px; max-height: 88vh; overflow-y: auto;
    padding: 14px 16px calc(14px + env(safe-area-inset-bottom)); border-radius: 18px 18px 0 0; background: #fff;
}
.pos-mobile-v2 .msc-sheet__head { display: flex; align-items: center; justify-content: space-between; margin-bottom: 10px; }
.pos-mobile-v2 .msc-sheet__head b { font-size: 15px; }
.pos-mobile-v2 .msc-sheet__head button { border: 0; background: #F1F5F9; border-radius: 10px; width: 34px; height: 34px; display: inline-flex; align-items: center; justify-content: center; }
.pos-mobile-v2 .msc-sheet__head svg { width: 18px; height: 18px; }
.pos-mobile-v2 .msc-sheet__acts { display: flex; gap: 8px; margin-top: 12px; }
.pos-mobile-v2 .msc-sheet__acts .m-btn { flex: 1; }
.pos-mobile-v2 .msc-inlist { margin-top: 8px; padding: 6px 10px; border-radius: 8px; background: #F1F5F9; color: #475569; font-size: 12.5px; font-weight: 600; }
.pos-mobile-v2 .msc-inlist.is-in { background: #ECFDF5; color: #047857; }
.pos-mobile-v2 .msc-note-text {
    width: 100%; margin-top: 10px; padding: 10px; border: 1px solid #CBD5E1; border-radius: 12px;
    font-size: 15px; resize: vertical;
}
</style>
<style>
/* ── Nút hướng dẫn ở khối Kiểm hàng + đường tắt trong màn Kiểm hàng ─────── */
.pos-mobile-v2 .msc-home__guide {
    display: flex; align-items: center; gap: 8px; width: 100%;
    margin-top: 8px; padding: 10px 12px; border-radius: 12px;
    border: 1px dashed #E0A64A; background: #fff; color: #8A4B00;
    font-weight: 700; font-size: 13.5px; text-align: left;
}
.pos-mobile-v2 .msc-home__guide span { flex: 1; }
.pos-mobile-v2 .msc-home__guide svg { width: 18px; height: 18px; flex: none; }
.pos-mobile-v2 .msc-guide-link {
    display: block; margin: -4px 0 8px auto; padding: 0; border: 0; background: none;
    color: var(--m-primary, #0B63CE); font-size: 12.5px; font-weight: 700;
}

/* ── Màn Hướng dẫn kiểm hàng ──────────────────────────────────────────── */
.pos-mobile-v2 .msg-body { font-size: 14px; line-height: 1.55; color: #1E293B; }
.pos-mobile-v2 .msg-body p { margin: 6px 0; }
.pos-mobile-v2 .msg-hero {
    margin: 8px 0 14px; padding: 14px; border-radius: 16px;
    background: linear-gradient(135deg, #0B63CE, #3B82F6); color: #fff;
}
.pos-mobile-v2 .msg-hero__title { font-size: 17px; font-weight: 800; margin-bottom: 4px; }
.pos-mobile-v2 .msg-hero p { margin: 0; opacity: .95; }
.pos-mobile-v2 .msg-sec {
    display: flex; gap: 12px; margin-bottom: 12px; padding: 14px;
    border-radius: 16px; background: #fff; border: 1px solid #E2E8F0;
}
.pos-mobile-v2 .msg-sec--warn { background: #FFFBEB; border-color: #FCD34D; }
.pos-mobile-v2 .msg-sec__num {
    flex: none; width: 30px; height: 30px; border-radius: 50%;
    display: inline-flex; align-items: center; justify-content: center;
    background: #0B63CE; color: #fff; font-weight: 800;
}
.pos-mobile-v2 .msg-sec--warn .msg-sec__num { background: #F59E0B; }
.pos-mobile-v2 .msg-sec__body { flex: 1; min-width: 0; }
.pos-mobile-v2 .msg-sec__body h4 { margin: 3px 0 6px; font-size: 16px; font-weight: 800; color: #0F172A; }
.pos-mobile-v2 .msg-choice { margin: 8px 0; padding: 10px 12px; border-radius: 12px; font-size: 14px; }
.pos-mobile-v2 .msg-choice span { display: block; margin-top: 3px; font-size: 13px; color: #475569; }
.pos-mobile-v2 .msg-choice--special { background: #FFF7E6; border-left: 4px solid #F59E0B; }
.pos-mobile-v2 .msg-choice--full { background: #EAF1FE; border-left: 4px solid #0B63CE; }
.pos-mobile-v2 .msg-tip { padding: 8px 10px; border-radius: 10px; background: #F1F5F9; font-size: 13px; color: #475569; }
.pos-mobile-v2 .msg-demo { margin: 8px 0; padding: 12px; border-radius: 12px; border: 1px solid #E2E8F0; background: #F8FAFC; }
.pos-mobile-v2 .msg-demo__name { font-weight: 700; }
.pos-mobile-v2 .msg-demo__small { font-size: 12px; color: #64748B; margin-top: 4px; }
.pos-mobile-v2 .msg-list, .pos-mobile-v2 .msg-steps { margin: 6px 0; padding-left: 20px; }
.pos-mobile-v2 .msg-list li, .pos-mobile-v2 .msg-steps li { margin: 5px 0; }
.pos-mobile-v2 .msg-steps li::marker { font-weight: 800; color: #0B63CE; }
.pos-mobile-v2 .msg-chip { padding: 1px 7px; border-radius: 7px; font-weight: 800; font-size: 12.5px; }
.pos-mobile-v2 .msg-chip--u { background: #EEF2FF; color: #4338CA; }
.pos-mobile-v2 .msg-chip--r { background: #FFF7ED; color: #C2410C; }
.pos-mobile-v2 .msg-ico {
    display: inline-flex; align-items: center; justify-content: center; vertical-align: middle;
    width: 26px; height: 26px; margin: 0 2px; border-radius: 8px; background: #F1F5F9; color: #475569;
}
.pos-mobile-v2 .msg-ico svg { width: 16px; height: 16px; }
.pos-mobile-v2 .msg-ico--check { background: #16A34A; color: #fff; }
</style>
<style>
/* ── Kiểm lại hôm qua ─────────────────────────────────────────────────── */
.pos-mobile-v2 .msc-home__yesterday {
    display: flex; align-items: center; gap: 8px; width: 100%;
    margin-top: 8px; padding: 10px 12px; border-radius: 12px;
    border: 1px solid #F59E0B; background: #FFF7E6; color: #92400E;
    font-weight: 700; font-size: 13.5px; text-align: left;
}
.pos-mobile-v2 .msc-home__yesterday svg { width: 18px; height: 18px; flex: none; }
.pos-mobile-v2 .msc-home__yesterday small { font-weight: 500; color: #A16207; }
.pos-mobile-v2 .msc-day {
    display: grid; grid-template-columns: 1fr 1fr; gap: 4px; margin-bottom: 8px;
    padding: 3px; border-radius: 12px; background: #E2E8F0;
}
.pos-mobile-v2 .msc-day button {
    height: 34px; border: 0; border-radius: 9px; background: transparent;
    font-weight: 700; font-size: 13.5px; color: #475569;
}
.pos-mobile-v2 .msc-day button.is-on { background: #fff; color: #B45309; box-shadow: 0 1px 2px rgba(0,0,0,.12); }
.pos-mobile-v2 .msg-choice--yesterday { background: #FFFBEB; border-left: 4px solid #D97706; }
</style>
<style>
/* ── Hộp hỏi "Kiểm lại hàng hôm qua?" ─────────────────────────────────── */
.pos-mobile-v2 .msc-ask { position: fixed; inset: 0; z-index: 1060; display: flex; align-items: center; justify-content: center; padding: 20px; }
.pos-mobile-v2 .msc-ask__bg { position: absolute; inset: 0; background: rgba(15, 23, 42, .5); }
.pos-mobile-v2 .msc-ask__box {
    position: relative; width: 100%; max-width: 360px; padding: 22px 18px 16px;
    border-radius: 20px; background: #fff; text-align: center;
    box-shadow: 0 20px 50px rgba(15, 23, 42, .25);
    animation: msc-ask-in .18s ease-out;
}
@keyframes msc-ask-in { from { transform: translateY(12px) scale(.97); opacity: 0; } to { transform: none; opacity: 1; } }
.pos-mobile-v2 .msc-ask__ico {
    width: 56px; height: 56px; margin: 0 auto 10px; border-radius: 16px;
    display: flex; align-items: center; justify-content: center;
    background: #FFF7E6; color: #D97706;
}
.pos-mobile-v2 .msc-ask__ico svg { width: 30px; height: 30px; }
.pos-mobile-v2 .msc-ask__title { font-size: 18px; font-weight: 800; color: #0F172A; }
.pos-mobile-v2 .msc-ask__date {
    display: inline-block; margin-top: 6px; padding: 4px 12px; border-radius: 99px;
    background: #FEF3C7; color: #92400E; font-weight: 800; font-size: 14px;
}
.pos-mobile-v2 .msc-ask__list { margin: 14px 0 0; padding: 0; list-style: none; text-align: left; }
.pos-mobile-v2 .msc-ask__list li {
    position: relative; margin: 8px 0; padding-left: 22px; font-size: 14px; line-height: 1.45; color: #334155;
}
.pos-mobile-v2 .msc-ask__list li::before {
    content: ""; position: absolute; left: 6px; top: 8px; width: 6px; height: 6px; border-radius: 50%; background: #F59E0B;
}
.pos-mobile-v2 .msc-ask__acts { display: grid; grid-template-columns: 1fr 1.4fr; gap: 8px; margin-top: 18px; }
.pos-mobile-v2 .msc-ask__acts button { height: 46px; border-radius: 12px; font-weight: 800; font-size: 15px; }
.pos-mobile-v2 .msc-ask__no { border: 1px solid #CBD5E1; background: #fff; color: #475569; }
.pos-mobile-v2 .msc-ask__ok { border: 0; background: #F59E0B; color: #fff; }
.pos-mobile-v2 .msc-ask__ok:active { background: #D97706; }
</style>
