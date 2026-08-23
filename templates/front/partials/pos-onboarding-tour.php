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
<div id="tgs-activity-strip" class="tgs-strip">
    <span class="tgs-strip__dot" aria-hidden="true"></span>

    <div class="tgs-strip__body">
        <div class="tgs-strip__title">Hoạt động hôm nay của shop</div>

        <div class="tgs-strip__nums">
            <span class="tgs-strip__num">
                <b><?php echo esc_html(number_format_i18n((int) $tgs_sum['total']['orders'])); ?></b> đơn
            </span>
            <span class="tgs-strip__sep">·</span>
            <span class="tgs-strip__num">
                <b><?php echo esc_html(number_format_i18n($tgs_sum['hours'], 1)); ?></b> giờ dùng
            </span>
            <span class="tgs-strip__sep">·</span>
            <span class="tgs-strip__num">
                phủ ca <b><?php echo esc_html((int) $tgs_sum['shift_percent']); ?>%</b>
            </span>

            <?php
            /*
             * KHÔNG hiện "Hạng #N". Đây không phải cuộc đua — xem activity_band().
             * Mức tương tác nói đủ điều cần nói mà không đặt shop nào lên trên
             * shop nào.
             */
            $tgs_band = TGS_POS_Activity_Stats::activity_band($tgs_board, get_current_blog_id());
            ?>
            <span class="tgs-strip__badge tgs-strip__badge--<?php echo esc_attr($tgs_band['key']); ?>">
                <?php echo esc_html($tgs_band['label']); ?>
            </span>
        </div>

        <?php if ($tgs_goal['yesterday'] > 0 && !$tgs_goal['reached']) : ?>
            <div class="tgs-strip__hint">
                Cần thêm <b><?php echo esc_html(number_format_i18n((int) $tgs_goal['remaining'])); ?></b> đơn nữa là bằng hôm qua
            </div>
        <?php elseif ($tgs_goal['reached']) : ?>
            <div class="tgs-strip__hint tgs-strip__hint--ok">Đã bằng hoặc hơn hôm qua</div>
        <?php endif; ?>
    </div>

    <a class="tgs-strip__cta" href="<?php echo esc_url($tgs_log_url); ?>"
        data-compact-page-trigger="1"
        data-modal-title="Nhật ký hoạt động"
        data-modal-url="<?php echo esc_url($tgs_log_url); ?>">
        Xem nhật ký
    </a>

    <button type="button" class="tgs-strip__close" aria-label="Đóng">&times;</button>
</div>

<script>
(function () {
    var strip = document.getElementById('tgs-activity-strip');
    if (!strip) { return; }

    // Ten khac han ham dong() cua huong dan ben duoi: hai ham trung ten trong
    // cung mot file vua kho doc vua lam moi phep tim kiem chi nham cho
    function anDaiTomTat() { strip.classList.add('is-hidden'); }

    strip.querySelector('.tgs-strip__close').addEventListener('click', anDaiTomTat);
    strip.querySelector('.tgs-strip__cta').addEventListener('click', anDaiTomTat);

    // Trượt vào sau một nhịp: hiện sẵn lúc trang đang dựng thì mắt lướt qua mất
    window.setTimeout(function () { strip.classList.add('is-in'); }, 600);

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
                Shop có thể tự chọn <strong>giao diện bán hàng</strong> hợp với mình —
                đổi màu, đổi cách bày cho quầy nhìn dễ chịu và may mắn cả ngày.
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
            <?php // Không có nút bỏ qua: hướng dẫn chỉ 2 bước, đi hết cho biết đường ?>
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

    /*
     * ĐI HẾT HƯỚNG DẪN MỚI ĐÓNG ĐƯỢC.
     *
     * Hàm này CỐ Ý không có tham số "đóng suông". Trước đây bấm nền hoặc bấm
     * Esc là thoát, mà thoát kiểu đó vẫn ghi vết "đã xem" — shop không đọc gì
     * nhưng hệ thống coi như đã hướng dẫn xong, rồi cả tháng sau vẫn có shop
     * không biết là có trang nhật ký.
     *
     * Nay chỉ còn MỘT lối ra duy nhất: bấm hết hai bước. Muốn thêm lối tắt
     * thì phải sửa đúng chỗ này, không lỡ tay thêm được.
     */
    function dong() {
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

        if (typeof window.tgsPosOpenPageModal === 'function') {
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
        dong();
    });

    /*
     * KHÔNG gắn sự kiện đóng cho nền và cho phím Esc — xem chú thích ở dong().
     * Nền vẫn phủ kín màn nên mọi cú bấm ra ngoài đều rơi vào nền và không đi
     * đâu cả; shop chỉ có thể bấm nút trong hộp hướng dẫn.
     */

    window.addEventListener('resize', function () { if (!tour.hidden) { veBuoc(); } });

    /*
     * Chặn Esc ở thì bắt (capture) khi hướng dẫn đang mở.
     *
     * Màn bán hàng và các trang con đều bắt Esc để quay lại, nên nếu không
     * chặn thì shop bấm Esc sẽ đóng mất trang vừa được mở trong lúc hướng dẫn
     * vẫn đang chỉ vào đó — nhìn như phần mềm lỗi.
     */
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && !tour.hidden) {
            e.stopPropagation();
            e.preventDefault();
        }
    }, true);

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
 *
 * ── VÌ SAO TÔ ĐẬM MÀU ───────────────────────────────────────────────────
 *
 * Bản trước là viên thuốc trắng chữ xám, nằm lẫn vào nền trắng của màn bán
 * hàng — không ai để ý. Một thông báo không được nhìn thấy thì bằng không.
 * Nay nền đậm, chữ trắng, có chấm nhấp nháy và trượt vào sau một nhịp: mắt
 * bắt được chuyển động, mà vẫn tự tắt nên không phiền.
 */
.tgs-strip {
    position: fixed;
    left: 50%;
    bottom: 18px;
    transform: translateX(-50%) translateY(24px);
    opacity: 0;
    z-index: 60;

    display: flex;
    align-items: center;
    gap: 12px;
    max-width: min(720px, calc(100vw - 20px));
    padding: 10px 12px 10px 16px;
    border-radius: 14px;

    background: linear-gradient(135deg, #4f46e5 0%, #7c3aed 100%);
    color: #fff;
    box-shadow: 0 18px 40px rgba(79, 70, 229, 0.45);
    transition: opacity .35s ease, transform .35s ease;
}

.tgs-strip.is-in {
    opacity: 1;
    transform: translateX(-50%) translateY(0);
}

.tgs-strip.is-hidden {
    opacity: 0;
    pointer-events: none;
    transform: translateX(-50%) translateY(24px);
}

/* Chấm nhấp nháy: mắt bắt chuyển động nhanh hơn bắt chữ */
.tgs-strip__dot {
    flex: 0 0 auto;
    width: 9px;
    height: 9px;
    border-radius: 999px;
    background: #a7f3d0;
    box-shadow: 0 0 0 0 rgba(167, 243, 208, 0.7);
    animation: tgsStripPulse 2s infinite;
}

@keyframes tgsStripPulse {
    0% { box-shadow: 0 0 0 0 rgba(167, 243, 208, 0.7); }
    70% { box-shadow: 0 0 0 9px rgba(167, 243, 208, 0); }
    100% { box-shadow: 0 0 0 0 rgba(167, 243, 208, 0); }
}

.tgs-strip__body {
    min-width: 0;
}

.tgs-strip__title {
    font-size: 11px;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 0.06em;
    color: rgba(255, 255, 255, 0.72);
    margin-bottom: 2px;
}

.tgs-strip__nums {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 6px;
    font-size: 14px;
    line-height: 1.35;
}

.tgs-strip__num b {
    font-weight: 800;
    font-size: 15px;
}

.tgs-strip__sep {
    color: rgba(255, 255, 255, 0.45);
}

.tgs-strip__badge {
    margin-left: 2px;
    padding: 2px 9px;
    border-radius: 999px;
    font-size: 12px;
    font-weight: 800;
    background: rgba(255, 255, 255, 0.2);
    border: 1px solid rgba(255, 255, 255, 0.35);
    white-space: nowrap;
}

.tgs-strip__badge--high { background: #10b981; border-color: #10b981; }
.tgs-strip__badge--mid { background: rgba(255, 255, 255, 0.22); }
.tgs-strip__badge--low { background: #f59e0b; border-color: #f59e0b; }
.tgs-strip__badge--none { background: #ef4444; border-color: #ef4444; }

.tgs-strip__hint {
    margin-top: 3px;
    font-size: 12.5px;
    color: #fde68a;
}

.tgs-strip__hint--ok {
    color: #a7f3d0;
}

.tgs-strip__cta {
    flex: 0 0 auto;
    padding: 9px 14px;
    border-radius: 10px;
    background: #fff;
    color: #4338ca;
    font-weight: 800;
    font-size: 13.5px;
    text-decoration: none;
    white-space: nowrap;
}

.tgs-strip__cta:hover {
    background: #eef2ff;
}

.tgs-strip__close {
    flex: 0 0 auto;
    border: 0;
    background: transparent;
    color: rgba(255, 255, 255, 0.65);
    font-size: 20px;
    line-height: 1;
    cursor: pointer;
    padding: 0 2px;
}

.tgs-strip__close:hover {
    color: #fff;
}

/*
 * Màn hẹp: bám sát hai mép và cho xuống dòng. Giữ viên thuốc hẹp ở điện thoại
 * thì chữ vỡ vụn thành nhiều dòng một chữ.
 */
@media (max-width: 700px) {
    .tgs-strip {
        left: 10px;
        right: 10px;
        max-width: none;
        transform: translateY(24px);
        flex-wrap: wrap;
        gap: 8px 10px;
    }

    .tgs-strip.is-in { transform: translateY(0); }
    .tgs-strip.is-hidden { transform: translateY(24px); }

    .tgs-strip__cta {
        flex: 1 1 auto;
        text-align: center;
    }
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
