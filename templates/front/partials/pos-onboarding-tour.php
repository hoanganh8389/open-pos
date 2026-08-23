<?php

/**
 * TÓM TẮT NHANH + HƯỚNG DẪN LẦN ĐẦU (mũi tên chỉ).
 *
 * ── HAI VIỆC, MỘT CHỖ ───────────────────────────────────────────────────────
 *
 *   1. Dải TÓM TẮT: mỗi lần tải màn bán hàng, hiện gọn số của shop hôm nay
 *      (đơn, giờ dùng, mức tương tác) kèm đường vào màn nhật ký.
 *   2. HƯỚNG DẪN LẦN ĐẦU: mũi tên chỉ vào hai nút mà shop hay không biết là
 *      có — "Giao diện bán hàng" và "Nhật ký hoạt động".
 *
 * ── VÌ SAO CHỈ HIỆN MỘT LẦN ─────────────────────────────────────────────────
 *
 * Hướng dẫn hiện mãi thì thành thứ người ta bấm cho xong mà không đọc, rồi
 * quen tay bỏ qua mọi thứ nhấp nháy — kể cả cảnh báo thật. Xem xong một lần
 * là ghi vết vào option CỦA SHOP (không phải của từng nhân viên): cả quầy
 * dùng chung một máy, hướng dẫn lại từ đầu cho mỗi người là phiền.
 *
 * @package tgs_pos
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('TGS_POS_Activity_Stats')) {
    return;
}

$tgs_tour_seen = (bool) get_option(TGS_POS_Onboarding::OPTION_SEEN, false);

$tgs_hom_nay = date('Y-m-d');
$tgs_sum = TGS_POS_Activity_Stats::my_summary($tgs_hom_nay, $tgs_hom_nay);
$tgs_goal = TGS_POS_Activity_Stats::today_goal();

$tgs_board = TGS_POS_Activity_Stats::leaderboard($tgs_hom_nay, $tgs_hom_nay);
$tgs_me = TGS_POS_Activity_Stats::my_row($tgs_board, get_current_blog_id());

$tgs_log_url = home_url('pos-activity-log');
$tgs_start_label = date('d/m/Y', strtotime(TGS_POS_Activity_Stats::ANNOUNCE_FROM));
?>

<!-- ══ DẢI TÓM TẮT ══════════════════════════════════════════════════════ -->
<div id="tgs-activity-strip" class="tgs-activity-strip">
    <div class="tgs-activity-strip__items">
        <span class="tgs-activity-strip__item">
            <span class="tgs-activity-strip__label">Hôm nay</span>
            <strong><?php echo esc_html(number_format_i18n((int) $tgs_sum['total']['orders'])); ?></strong> đơn
        </span>
        <span class="tgs-activity-strip__item">
            <span class="tgs-activity-strip__label">Đã dùng</span>
            <strong><?php echo esc_html(number_format_i18n($tgs_sum['hours'], 1)); ?></strong> giờ
        </span>
        <span class="tgs-activity-strip__item">
            <span class="tgs-activity-strip__label">Phủ ca</span>
            <strong><?php echo esc_html((int) $tgs_sum['shift_percent']); ?>%</strong>
        </span>
        <?php
        /*
         * KHÔNG hiện "Hạng #N". Đây không phải cuộc đua — xem activity_band().
         * Mức tương tác nói đủ điều cần nói mà không đặt shop nào lên trên
         * shop nào.
         */
        $tgs_band = TGS_POS_Activity_Stats::activity_band($tgs_board, get_current_blog_id());
        ?>
        <span class="tgs-activity-strip__item">
            <span class="tgs-activity-strip__label">Mức tương tác</span>
            <strong><?php echo esc_html($tgs_band['label']); ?></strong>
        </span>

        <?php if ($tgs_goal['yesterday'] > 0 && !$tgs_goal['reached']) : ?>
            <span class="tgs-activity-strip__item tgs-activity-strip__item--warn">
                Cần thêm <strong><?php echo esc_html(number_format_i18n((int) $tgs_goal['remaining'])); ?></strong> đơn để bằng hôm qua
            </span>
        <?php elseif ($tgs_goal['reached']) : ?>
            <span class="tgs-activity-strip__item tgs-activity-strip__item--ok">Đã bằng/vượt hôm qua</span>
        <?php endif; ?>
    </div>

    <a class="tgs-activity-strip__link" href="<?php echo esc_url($tgs_log_url); ?>"
        data-compact-page-trigger="1"
        data-modal-title="Nhật ký hoạt động"
        data-modal-url="<?php echo esc_url($tgs_log_url); ?>">
        Xem nhật ký hoạt động →
    </a>

    <button type="button" class="tgs-activity-strip__close" aria-label="Đóng">&times;</button>
</div>

<script>
(function () {
    var strip = document.getElementById('tgs-activity-strip');
    if (!strip) { return; }

    // Ten khac han ham dong() cua huong dan ben duoi: hai ham trung ten trong
    // cung mot file vua kho doc vua lam moi phep tim kiem chi nham cho
    function anDaiTomTat() { strip.classList.add('is-hidden'); }

    strip.querySelector('.tgs-activity-strip__close').addEventListener('click', anDaiTomTat);

    // Tự tắt sau một lúc: đây là tóm tắt lúc mở màn, không phải thứ cần đứng mãi
    window.setTimeout(anDaiTomTat, 15000);
})();
</script>

<?php if (!$tgs_tour_seen) : ?>
<!-- ══ HƯỚNG DẪN LẦN ĐẦU ════════════════════════════════════════════════ -->
<div id="tgs-tour" class="tgs-tour" hidden>
    <div class="tgs-tour__backdrop"></div>

    <div class="tgs-tour__box" role="dialog" aria-modal="true">
        <div class="tgs-tour__arrow" aria-hidden="true"></div>

        <div class="tgs-tour__step" data-step="1">
            <h3>Giao diện bán hàng</h3>
            <p>
                Phần mềm có nhiều <strong>giao diện bán hàng</strong> khác nhau. Nhiều shop
                chưa biết là có tính năng này.
            </p>
            <p class="tgs-tour__note tgs-tour__note--calm">
                Bấm tiếp để mở trang chọn giao diện — <strong>shop tự xem và tự chọn</strong>,
                hệ thống không đổi giúp gì cả.
            </p>
        </div>

        <div class="tgs-tour__step" data-step="2" hidden>
            <h3>Nhật ký hoạt động</h3>
            <p>
                Ở đây shop xem lại <strong>toàn bộ hoạt động của mình</strong>: số đơn, số giờ đã
                dùng phần mềm, khung giờ đông nhất, và hoạt động chung của các shop khác.
            </p>
            <p class="tgs-tour__note">
                Số liệu này được dùng để <strong>báo cáo hoạt động của shop với ban lãnh đạo,
                tính từ ngày <?php echo esc_html($tgs_start_label); ?></strong>.
            </p>
        </div>

        <div class="tgs-tour__foot">
            <span class="tgs-tour__dots">
                <i class="is-on" data-dot="1"></i><i data-dot="2"></i>
            </span>
            <button type="button" class="tgs-tour__btn" id="tgs-tour-next">Tiếp theo</button>
        </div>
    </div>
</div>

<script>
(function () {
    'use strict';

    var tour = document.getElementById('tgs-tour');
    if (!tour) { return; }

    var box = tour.querySelector('.tgs-tour__box');
    var arrow = tour.querySelector('.tgs-tour__arrow');
    var btn = document.getElementById('tgs-tour-next');
    var buoc = 1;

    /*
     * Neo vào ĐÚNG nút đang có trên màn.
     *
     * Hai nút này nằm trong menu gọn, mà menu gọn xếp lại theo bề ngang màn
     * hình — nên phải đo vị trí thật lúc chạy, không đặt toạ độ cứng.
     */
    function neo(selector) {
        var el = document.querySelector(selector);
        if (!el) { return null; }

        var r = el.getBoundingClientRect();
        if (r.width === 0 && r.height === 0) { return null; }

        return r;
    }

    function veBuoc() {
        var moc = buoc === 1
            ? neo('[data-compact-page-trigger][data-modal-url*="pos-shop-theme"]')
            : neo('[data-compact-page-trigger][data-modal-url*="pos-activity-log"]');

        tour.querySelectorAll('.tgs-tour__step').forEach(function (s) {
            s.hidden = (Number(s.dataset.step) !== buoc);
        });
        tour.querySelectorAll('[data-dot]').forEach(function (d) {
            d.classList.toggle('is-on', Number(d.dataset.dot) === buoc);
        });
        btn.textContent = buoc === 1 ? 'Mở trang giao diện' : 'Đã hiểu, mở nhật ký';

        if (!moc) {
            // Không tìm thấy nút thì vẫn hiện hộp, chỉ bỏ mũi tên — đừng chết câm
            arrow.style.display = 'none';
            box.style.top = '50%';
            box.style.left = '50%';
            box.style.transform = 'translate(-50%, -50%)';
            return;
        }

        arrow.style.display = '';
        box.style.transform = '';

        var top = moc.bottom + 18;
        var left = Math.max(12, Math.min(moc.left, window.innerWidth - 360));

        box.style.top = top + 'px';
        box.style.left = left + 'px';
        arrow.style.left = Math.max(16, moc.left - left + (moc.width / 2)) + 'px';

        // Tô sáng đúng nút đang được chỉ
        document.querySelectorAll('.tgs-tour-spot').forEach(function (e) {
            e.classList.remove('tgs-tour-spot');
        });
        var el = buoc === 1
            ? document.querySelector('[data-compact-page-trigger][data-modal-url*="pos-shop-theme"]')
            : document.querySelector('[data-compact-page-trigger][data-modal-url*="pos-activity-log"]');
        if (el) { el.classList.add('tgs-tour-spot'); }
    }

    function dong(moTiep) {
        tour.hidden = true;
        document.querySelectorAll('.tgs-tour-spot').forEach(function (e) {
            e.classList.remove('tgs-tour-spot');
        });

        // Ghi vết cho SHOP: xem xong một lần là thôi, không hỏi lại
        try {
            var fd = new FormData();
            fd.append('action', 'tgs_pos_tour_seen');
            fd.append('nonce', (window.posTailwindConfig || {}).nonce || '');

            if (navigator.sendBeacon) {
                navigator.sendBeacon((window.posTailwindConfig || {}).ajaxUrl || '/wp-admin/admin-ajax.php', fd);
            } else {
                fetch((window.posTailwindConfig || {}).ajaxUrl || '/wp-admin/admin-ajax.php',
                    { method: 'POST', body: fd, credentials: 'same-origin', keepalive: true }).catch(function () {});
            }
        } catch (e) {}

        if (moTiep && typeof window.tgsPosOpenPageModal === 'function') {
            window.tgsPosOpenPageModal('Nhật ký hoạt động',
                <?php echo wp_json_encode($tgs_log_url); ?>, 'huong_dan');
        }
    }

    btn.addEventListener('click', function () {
        if (buoc === 1) {
            /*
             * Mở trang chọn giao diện cho shop TỰ XEM. Cố ý không đổi giúp:
             * đổi hộ là quyết thay shop, mà mỗi quầy một thói quen. Hướng dẫn
             * chỉ để shop biết là CÓ tính năng đó.
             */
            if (typeof window.tgsPosOpenPageModal === 'function') {
                window.tgsPosOpenPageModal('Giao diện bán hàng',
                    <?php echo wp_json_encode(home_url('pos-shop-theme')); ?>, 'huong_dan');
            }

            buoc = 2;
            veBuoc();
            return;
        }
        dong(true);
    });

    tour.querySelector('.tgs-tour__backdrop').addEventListener('click', function () { dong(false); });

    document.addEventListener('keyup', function (e) {
        if (e.key === 'Escape' && !tour.hidden) { dong(false); }
    });

    window.addEventListener('resize', function () { if (!tour.hidden) { veBuoc(); } });

    // Chờ một nhịp cho menu dựng xong rồi mới đo vị trí nút
    window.setTimeout(function () {
        tour.hidden = false;
        veBuoc();
    }, 900);
})();
</script>
<?php endif; ?>

<style>
/* ── Dải tóm tắt ─────────────────────────────────────────────────────── */
/*
 * NỔI LÊN TRÊN, KHÔNG NẰM TRONG LUỒNG.
 *
 * Bản đầu để dải này là một khối thường ngay trong vỏ màn bán hàng — mà vỏ đó
 * là flex cao đúng một màn hình, nên thêm một hàng là mọi thứ bên trên bị bóp
 * lại: menu xuống dòng, bảng hàng co hết. Đã dính đúng lỗi đó.
 *
 * position: fixed thì thêm bao nhiêu cũng không đụng tới layout đang chạy.
 */
.tgs-activity-strip {
    position: fixed;
    left: 50%;
    bottom: 14px;
    transform: translateX(-50%);
    z-index: 60;
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: center;
    gap: 10px 18px;
    max-width: min(760px, calc(100vw - 24px));
    padding: 8px 14px;
    border: 1px solid #e2e8f0;
    border-radius: 999px;
    background: rgba(255, 255, 255, 0.97);
    box-shadow: 0 10px 28px rgba(2, 6, 23, 0.16);
    font-size: 13px;
    transition: opacity .25s ease, transform .25s ease;
}

.tgs-activity-strip.is-hidden {
    opacity: 0;
    pointer-events: none;
    transform: translateX(-50%) translateY(12px);
}

.tgs-activity-strip__close {
    border: 0;
    background: transparent;
    color: #94a3b8;
    font-size: 20px;
    line-height: 1;
    cursor: pointer;
    padding: 0 2px;
}

.tgs-activity-strip__close:hover {
    color: #0f172a;
}

.tgs-activity-strip__items {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 6px 18px;
}

.tgs-activity-strip__item {
    color: #0f172a;
    white-space: nowrap;
}

.tgs-activity-strip__item strong {
    font-weight: 800;
}

.tgs-activity-strip__label {
    color: #64748b;
    font-size: 11px;
    text-transform: uppercase;
    letter-spacing: 0.03em;
    font-weight: 700;
}

.tgs-activity-strip__item--warn {
    color: #b45309;
}

.tgs-activity-strip__item--ok {
    color: #047857;
    font-weight: 700;
}

.tgs-activity-strip__link {
    color: #4338ca;
    font-weight: 700;
    text-decoration: none;
    white-space: nowrap;
}

.tgs-activity-strip__link:hover {
    text-decoration: underline;
}

/* ── Hướng dẫn lần đầu ───────────────────────────────────────────────── */
.tgs-tour {
    position: fixed;
    inset: 0;
    z-index: 9000;
}

.tgs-tour__backdrop {
    position: absolute;
    inset: 0;
    background: rgba(2, 6, 23, 0.45);
}

.tgs-tour__box {
    position: absolute;
    width: min(340px, calc(100vw - 24px));
    background: #fff;
    border-radius: 14px;
    padding: 16px 16px 12px;
    box-shadow: 0 24px 48px rgba(2, 6, 23, 0.35);
}

.tgs-tour__arrow {
    position: absolute;
    top: -9px;
    width: 18px;
    height: 18px;
    background: #fff;
    transform: rotate(45deg);
    border-radius: 3px;
}

.tgs-tour__box h3 {
    margin: 0 0 6px;
    font-size: 16px;
    font-weight: 800;
    color: #0f172a;
}

.tgs-tour__box p {
    margin: 0 0 8px;
    font-size: 13.5px;
    line-height: 1.5;
    color: #334155;
}

.tgs-tour__note--calm {
    background: #eef2ff !important;
    border-color: #c7d2fe !important;
    color: #3730a3 !important;
}

.tgs-tour__note {
    background: #fffbeb;
    border: 1px solid #fde68a;
    border-radius: 8px;
    padding: 8px 10px;
    color: #92400e !important;
    font-size: 12.5px !important;
}

.tgs-tour__foot {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    margin-top: 10px;
}

.tgs-tour__dots {
    display: inline-flex;
    gap: 5px;
}

.tgs-tour__dots i {
    width: 7px;
    height: 7px;
    border-radius: 999px;
    background: #cbd5e1;
}

.tgs-tour__dots i.is-on {
    background: #4338ca;
    width: 18px;
}

.tgs-tour__btn {
    border: 0;
    border-radius: 10px;
    background: #4338ca;
    color: #fff;
    font-weight: 700;
    font-size: 13.5px;
    padding: 9px 16px;
    cursor: pointer;
}

/* Nút đang được chỉ phải nổi lên trên lớp phủ, không thì mũi tên chỉ vào bóng tối */
.tgs-tour-spot {
    position: relative;
    z-index: 9001;
    box-shadow: 0 0 0 4px rgba(99, 102, 241, 0.55), 0 0 0 9999px rgba(0, 0, 0, 0);
    border-radius: 10px;
}
</style>
