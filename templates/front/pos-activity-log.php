<?php

/**
 * MÀN NHẬT KÝ & XẾP HẠNG — SHOP TỰ XEM SỐ CỦA MÌNH.
 *
 * Thứ tự trên màn cố ý theo thứ tự shop quan tâm:
 *   1. Mình đang đứng thứ mấy?      ← nhìn phát biết ngay
 *   2. Các shop khác thế nào?       ← thứ thúc đẩy mạnh nhất
 *   3. Mình đã làm những gì?        ← nhật ký chi tiết
 *
 * Lời nhắc "mọi thao tác đều được ghi" đặt ngay đầu, nói thẳng và đủ, không
 * doạ: shop biết rõ luật chơi thì mới công bằng.
 *
 * @package tgs_pos
 */

if (!defined('ABSPATH')) {
    exit;
}

include_once TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-layout-common.php';

tgs_pos_layout_header('POS Nhật ký hoạt động', 'activity_log');

$blog_id = get_current_blog_id();

/*
 * MẶC ĐỊNH LẤY TỪ ĐÚNG MỐC BẮT ĐẦU GHI, không lùi 6 ngày.
 *
 * Lùi 6 ngày thì ô "Từ ngày" rơi vào khoảng chưa hề có nhật ký, shop mở ra
 * thấy mấy ngày đầu trống trơn và tưởng phần mềm mất số liệu. Tính từ đúng
 * ngày bắt đầu ghi thì mọi shop được đo trên cùng một quãng — ai cũng khởi
 * đầu từ số không, không ai bị tính thêm mấy ngày chưa từng được ghi.
 */
$f_from = isset($_GET['from'])
    ? sanitize_text_field(wp_unslash($_GET['from']))
    : TGS_POS_Activity_Stats::ANNOUNCE_FROM;
$f_to = isset($_GET['to']) ? sanitize_text_field(wp_unslash($_GET['to'])) : current_time('Y-m-d');
$f_action = isset($_GET['act']) ? sanitize_key(wp_unslash($_GET['act'])) : '';

$board = TGS_POS_Activity_Stats::leaderboard($f_from, $f_to);
$me = TGS_POS_Activity_Stats::my_row($board, $blog_id);
$log = TGS_POS_Activity_Stats::my_log([
    'from' => $f_from,
    'to' => $f_to,
    'action' => $f_action,
]);

$labels = class_exists('TGS_POS_Activity_Logger')
    ? (array) TGS_POS_Activity_Logger::get_action_types()
    : [];

/*
 * SỐ RIÊNG CỦA SHOP lấy ở my_summary(), SỐ ĐỂ SO SÁNH lấy ở $board.
 * Hai nguồn tách bạch có chủ đích: $board cố ý không mang số đơn nữa nên
 * không thể lỡ tay đem số đơn của shop này đặt cạnh shop khác.
 */
$sum = TGS_POS_Activity_Stats::my_summary($f_from, $f_to);
$my_orders = (int) $sum['total']['orders'];
$my_events = (int) $sum['total']['events'];
$tong_shop = max(1, (int) $board['shop_count']);
?>

<div class="flex-1 overflow-y-auto p-6">
    <div class="flex items-center justify-between mb-4">
        <h1 class="text-xl font-bold pos-accent mb-0">Nhật ký hoạt động</h1>
    </div>

    <!--
        NÓI THẲNG TỪ ĐẦU. Shop biết rõ luật chơi thì mới công bằng, và biết
        rồi thì con số phía dưới mới có sức nặng.
    -->
    <div class="rounded-xl border border-amber-300 bg-amber-50 p-4 mb-5">
        <p class="text-sm text-amber-900 mb-2">
            <strong>Mọi thao tác trên phần mềm đều được ghi lại</strong> kể từ ngày
            <strong><?php echo esc_html(date('d/m/Y', strtotime(TGS_POS_Activity_Stats::ANNOUNCE_FROM))); ?></strong>:
            đăng nhập, tìm sản phẩm, tạo đơn, xem báo cáo, mở lại đơn cũ…
        </p>
        <p class="text-sm text-amber-900 mb-0">
            Ban lãnh đạo dùng số liệu này để nắm mức độ sử dụng phần mềm mới trong giai
            đoạn chạy song song với phần mềm cũ. Số của shop mình hiện ngay dưới đây,
            cùng hoạt động chung của các shop khác — không có gì giấu.
        </p>
    </div>

    <?php
    /*
     * Dùng form GET thường, KHÔNG dùng tgs_pos_render_date_filter_card.
     *
     * Cái card kia lọc bằng JS trên dữ liệu đã tải sẵn; màn này thì đổi ngày
     * là phải quét lại file nhật ký ở server. Đặt cả hai lên cùng một màn thì
     * có hai bộ chọn ngày, và người dùng không đoán được cái nào ăn.
     */
    ?>
    <form method="get" class="flex flex-wrap items-end gap-3 mb-5">
        <div>
            <label class="block text-xs font-semibold text-gray-500 uppercase mb-1">Từ ngày</label>
            <?php // Chặn ngay ở ô nhập: chọn trước mốc thì kết quả trống, shop tưởng lỗi ?>
            <input type="date" name="from" value="<?php echo esc_attr($f_from); ?>"
                min="<?php echo esc_attr(TGS_POS_Activity_Stats::LOG_START); ?>"
                max="<?php echo esc_attr(current_time('Y-m-d')); ?>"
                class="border border-gray-300 rounded-lg px-3 h-10 text-sm">
        </div>
        <div>
            <label class="block text-xs font-semibold text-gray-500 uppercase mb-1">Đến ngày</label>
            <input type="date" name="to" value="<?php echo esc_attr($f_to); ?>"
                min="<?php echo esc_attr(TGS_POS_Activity_Stats::LOG_START); ?>"
                max="<?php echo esc_attr(current_time('Y-m-d')); ?>"
                class="border border-gray-300 rounded-lg px-3 h-10 text-sm">
        </div>
        <div>
            <label class="block text-xs font-semibold text-gray-500 uppercase mb-1">Loại thao tác</label>
            <select name="act" class="border border-gray-300 rounded-lg px-3 h-10 text-sm bg-white">
                <option value="">Tất cả</option>
                <?php foreach ($labels as $key => $label) : ?>
                    <option value="<?php echo esc_attr($key); ?>" <?php selected($f_action, $key); ?>>
                        <?php echo esc_html($label); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <button type="submit" class="h-10 px-5 rounded-lg bg-indigo-600 text-white text-sm font-bold hover:bg-indigo-700">
            Xem
        </button>
    </form>

    <!-- ── 1. SỐ CỦA SHOP MÌNH ───────────────────────────────────────────
        KHÔNG hiện thứ hạng. Một con số "#2/70" biến việc dùng phần mềm thành
        cuộc đua, và shop cuối bảng thì nản chứ không cố thêm. Mức tương tác
        nói đúng điều cần nói mà không đặt shop nào lên trên shop nào.
    -->
    <?php $band = TGS_POS_Activity_Stats::activity_band($board, $blog_id); ?>
    <div class="grid gap-4 mb-6" style="grid-template-columns:repeat(auto-fit,minmax(190px,1fr));">
        <div class="rounded-xl border-2 p-4 border-<?php echo esc_attr($band['color']); ?>-300 bg-<?php echo esc_attr($band['color']); ?>-50">
            <div class="text-[11px] font-bold uppercase tracking-wide text-gray-500">Mức tương tác của shop</div>
            <div class="text-2xl font-extrabold text-<?php echo esc_attr($band['color']); ?>-800 mt-1">
                <?php echo esc_html($band['label']); ?>
            </div>
            <div class="text-xs text-gray-600 mt-1"><?php echo esc_html($band['hint']); ?></div>
        </div>

        <div class="rounded-xl border-2 border-indigo-300 bg-indigo-50 p-4">
            <div class="text-[11px] font-bold uppercase tracking-wide text-indigo-700">Đơn đã tạo</div>
            <div class="text-3xl font-extrabold text-indigo-800"><?php echo esc_html(number_format_i18n($my_orders)); ?></div>
            <div class="text-xs text-indigo-700">
                <?php // Không đặt cạnh số đơn shop khác — xem đầu leaderboard() ?>
                trong khoảng ngày đã chọn
            </div>
        </div>

        <div class="rounded-xl border-2 border-gray-200 bg-white p-4">
            <div class="text-[11px] font-bold uppercase tracking-wide text-gray-500">Lượt thao tác</div>
            <div class="text-3xl font-extrabold text-gray-800">
                <?php echo esc_html(number_format_i18n($my_events)); ?>
            </div>
            <div class="text-xs text-gray-500">mọi thao tác đã ghi trong khoảng này</div>
        </div>

        <div class="rounded-xl border-2 border-gray-200 bg-white p-4">
            <div class="text-[11px] font-bold uppercase tracking-wide text-gray-500">Đơn gần nhất</div>
            <div class="text-lg font-bold text-gray-800 mt-2">
                <?php
                $last = (string) $sum['last_order_at'];
                echo esc_html($last !== '' ? date('d/m H:i', strtotime($last)) : 'Chưa có');
                ?>
            </div>
            <div class="text-xs text-gray-500">tạo trên phần mềm mới</div>
        </div>
    </div>

    <?php
    $goal = TGS_POS_Activity_Stats::today_goal();
    ?>

    <!-- ── MỤC TIÊU HÔM NAY ──────────────────────────────────────────────
        Lấy HÔM QUA làm mốc chứ không phải một con số cố định: mỗi shop một
        quy mô, áp chung một mốc thì shop nhỏ không bao giờ với tới còn shop
        lớn thì đạt từ sáng. So với chính mình hôm qua là công bằng cho mọi shop.
    -->
    <div class="rounded-xl border-2 <?php echo $goal['reached'] ? 'border-emerald-400 bg-emerald-50' : 'border-indigo-300 bg-indigo-50'; ?> p-4 mb-6">
        <div class="flex flex-wrap items-center justify-between gap-3 mb-2">
            <h2 class="text-base font-bold mb-0 <?php echo $goal['reached'] ? 'text-emerald-800' : 'text-indigo-800'; ?>">
                Mục tiêu hôm nay
            </h2>
            <span class="text-sm <?php echo $goal['reached'] ? 'text-emerald-700' : 'text-indigo-700'; ?>">
                Hôm nay <strong><?php echo esc_html(number_format_i18n($goal['today'])); ?></strong> đơn
                · Hôm qua <strong><?php echo esc_html(number_format_i18n($goal['yesterday'])); ?></strong> đơn
            </span>
        </div>

        <div class="h-3 rounded-full bg-white/70 overflow-hidden mb-2">
            <div class="h-full <?php echo $goal['reached'] ? 'bg-emerald-500' : 'bg-indigo-500'; ?>"
                style="width:<?php echo (int) $goal['percent']; ?>%"></div>
        </div>

        <p class="text-sm mb-0 <?php echo $goal['reached'] ? 'text-emerald-800' : 'text-indigo-900'; ?>">
            <?php if ($goal['yesterday'] === 0 && $goal['today'] === 0) : ?>
                Hôm qua shop chưa tạo đơn nào trên phần mềm mới, nên chưa có mốc để so.
                <strong>Tạo đơn đầu tiên hôm nay để bắt đầu có mốc.</strong>
            <?php elseif ($goal['reached']) : ?>
                <strong>Đã bằng hoặc vượt hôm qua.</strong>
                Giữ nhịp này là shop nằm trong nhóm dùng phần mềm đều nhất.
            <?php else : ?>
                Cần thêm <strong><?php echo esc_html(number_format_i18n($goal['remaining'])); ?> đơn</strong>
                nữa để bằng hôm qua.
            <?php endif; ?>
        </p>
    </div>

    <?php if ($my_orders === 0) : ?>
        <div class="rounded-xl border border-red-300 bg-red-50 p-4 mb-6">
            <p class="text-sm text-red-800 mb-0">
                <strong>Shop chưa tạo đơn nào trên phần mềm mới trong khoảng này.</strong>
                Số này đang được báo cáo lên cấp trên. Nếu shop vẫn đang bán bằng phần mềm cũ,
                hãy nhập song song để số liệu phản ánh đúng.
            </p>
        </div>
    <?php endif; ?>

    <!-- ── MỞ PHẦN MỀM SUỐT CA ──────────────────────────────────────────
        Thanh tiến độ phủ ca: đề nghị mở phần mềm từ đầu giờ làm đến hết ca.
        Đây là mốc ĐỀ NGHỊ, không phải luật — nên câu chữ nói rõ như vậy.
    -->
    <?php
    $phu = (int) $sum['shift_percent'];
    $mau_phu = $phu >= 80 ? 'emerald' : ($phu >= 50 ? 'amber' : 'red');
    ?>
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4 mb-6">
        <div class="flex flex-wrap items-center justify-between gap-2 mb-1">
            <h2 class="text-base font-bold text-gray-800 mb-0">Mở phần mềm suốt ca</h2>
            <span class="text-sm text-gray-600">
                Ca đề nghị:
                <strong><?php echo esc_html(sprintf('%02d:00 – %02d:59', TGS_POS_Activity_Stats::SHIFT_START, TGS_POS_Activity_Stats::SHIFT_END)); ?></strong>
            </span>
        </div>

        <div class="grid gap-4 mt-3" style="grid-template-columns:repeat(auto-fit,minmax(200px,1fr));">
            <div>
                <div class="flex items-baseline justify-between mb-1">
                    <span class="text-xs font-bold uppercase text-gray-500">Giờ có dùng trong ca</span>
                    <span class="text-sm font-bold text-<?php echo esc_attr($mau_phu); ?>-700">
                        <?php echo esc_html($sum['shift_hours_covered']); ?>/<?php echo esc_html($sum['shift_hours_total']); ?> giờ
                    </span>
                </div>
                <div class="h-3 rounded-full bg-gray-100 overflow-hidden">
                    <div class="h-full bg-<?php echo esc_attr($mau_phu); ?>-500" style="width:<?php echo (int) max(2, $phu); ?>%"></div>
                </div>
                <p class="text-xs text-gray-500 mt-1 mb-0"><?php echo esc_html($phu); ?>% khung giờ trong ca có thao tác</p>
            </div>

            <div>
                <div class="text-xs font-bold uppercase text-gray-500 mb-1">Thời lượng dùng (ước lượng)</div>
                <div class="text-2xl font-extrabold text-gray-800">
                    <?php echo esc_html(number_format_i18n($sum['hours'], 1)); ?> giờ
                </div>
                <p class="text-xs text-gray-500 mb-0">
                    cộng dồn cả khoảng đang xem
                </p>
            </div>

            <div>
                <div class="text-xs font-bold uppercase text-gray-500 mb-1">Đề nghị</div>
                <p class="text-sm text-gray-700 mb-0">
                    Mở phần mềm <strong>từ đầu giờ làm đến hết ca</strong> và nhập đơn song song.
                    Giờ nào không có thao tác sẽ hiện là khoảng trống trong báo cáo gửi cấp trên.
                </p>
            </div>
        </div>
    </div>

    <!-- ── KHUNG GIỜ HOẠT ĐỘNG ───────────────────────────────────────── -->
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4 mb-6">
        <div class="flex flex-wrap items-center justify-between gap-2 mb-1">
            <h2 class="text-base font-bold text-gray-800 mb-0">Khung giờ hoạt động</h2>
            <?php if ($sum['peak_hour'] !== null) : ?>
                <span class="text-sm text-gray-600">
                    Đông nhất: <strong class="text-indigo-700"><?php echo esc_html(sprintf('%02d:00', $sum['peak_hour'])); ?></strong>
                </span>
            <?php endif; ?>
        </div>
        <p class="text-xs text-gray-500 mb-4">
            Cột đậm là số đơn, nền nhạt là tổng thao tác. Biết giờ nào đông thì bố trí người cho đúng lúc.
        </p>

        <?php
        // Chỉ vẽ khung giờ cửa hàng thật sự mở, 24 cột thì nửa số cột luôn trống
        $gio_dau = 6;
        $gio_cuoi = 23;

        $max_ev = 1;
        for ($h = $gio_dau; $h <= $gio_cuoi; $h++) {
            $max_ev = max($max_ev, $sum['by_hour'][$h]['events']);
        }
        ?>

        <div class="flex items-end gap-1 overflow-x-auto" style="height:150px;">
            <?php for ($h = $gio_dau; $h <= $gio_cuoi; $h++) :
                $ev = (int) $sum['by_hour'][$h]['events'];
                $od = (int) $sum['by_hour'][$h]['orders'];
                $cao_ev = (int) round($ev / $max_ev * 110);
                $cao_od = $ev > 0 ? (int) round($od / $max_ev * 110) : 0;
                $dinh = ($sum['peak_hour'] === $h);
                ?>
                <div class="flex-1 flex flex-col items-center justify-end" style="min-width:26px;"
                    title="<?php echo esc_attr(sprintf('%02d:00 — %d đơn, %d thao tác', $h, $od, $ev)); ?>">
                    <?php if ($od > 0) : ?>
                        <span class="text-[10px] font-bold <?php echo $dinh ? 'text-indigo-700' : 'text-gray-500'; ?>">
                            <?php echo esc_html($od); ?>
                        </span>
                    <?php endif; ?>

                    <div class="w-full rounded-t relative" style="height:<?php echo max(2, $cao_ev); ?>px;background:#e5e7eb;">
                        <?php if ($cao_od > 0) : ?>
                            <div class="w-full rounded-t absolute bottom-0 <?php echo $dinh ? 'bg-indigo-600' : 'bg-indigo-400'; ?>"
                                style="height:<?php echo max(2, $cao_od); ?>px;"></div>
                        <?php endif; ?>
                    </div>

                    <span class="text-[10px] mt-1 <?php echo $dinh ? 'font-bold text-indigo-700' : 'text-gray-400'; ?>">
                        <?php echo esc_html($h); ?>
                    </span>
                </div>
            <?php endfor; ?>
        </div>

        <?php if ($sum['total']['events'] === 0) : ?>
            <p class="text-sm text-gray-400 text-center mt-3 mb-0">Chưa có thao tác nào trong khoảng này.</p>
        <?php endif; ?>
    </div>

    <!-- ── TỪNG NGÀY ─────────────────────────────────────────────────── -->
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4 mb-6">
        <h2 class="text-base font-bold text-gray-800 mb-1">Từng ngày</h2>
        <p class="text-xs text-gray-500 mb-3">
            Mở lúc mấy giờ, thao tác cuối lúc nào, dùng bao lâu. Ngày trống là ngày
            phần mềm không được mở lần nào.
        </p>

        <div class="overflow-x-auto pos-table-scroll-frame">
            <table class="min-w-full text-sm">
                <thead>
                    <tr class="text-left text-gray-600 border-b">
                        <th class="py-2 px-2 w-28">Ngày</th>
                        <th class="py-2 px-2 w-20 text-right">Đơn</th>
                        <th class="py-2 px-2 w-24 text-right">Thao tác</th>
                        <th class="py-2 px-2 w-24">Mở lúc</th>
                        <th class="py-2 px-2 w-24">Cuối lúc</th>
                        <th class="py-2 px-2 w-28 text-right">Thời lượng</th>
                        <th class="py-2 px-2">Phủ ca</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach (array_reverse($sum['by_day'], true) as $ymd => $ngay) :
                        $co = (int) $ngay['hours_active'];
                        $pct = (int) round($co / max(1, $sum['shift_hours_total']) * 100);
                        $trong = ((int) $ngay['events'] === 0);
                        ?>
                        <tr class="border-b border-gray-100 <?php echo $trong ? 'bg-red-50/40' : ''; ?>">
                            <td class="py-2 px-2 font-semibold whitespace-nowrap">
                                <?php echo esc_html(date('d/m', strtotime($ymd))); ?>
                                <span class="text-xs font-normal text-gray-400">
                                    <?php
                                    $thu = ['CN', 'T2', 'T3', 'T4', 'T5', 'T6', 'T7'];
                                    echo esc_html($thu[(int) date('w', strtotime($ymd))]);
                                    ?>
                                </span>
                            </td>
                            <td class="py-2 px-2 text-right font-bold <?php echo $ngay['orders'] > 0 ? 'text-indigo-700' : 'text-gray-300'; ?>">
                                <?php echo esc_html(number_format_i18n((int) $ngay['orders'])); ?>
                            </td>
                            <td class="py-2 px-2 text-right text-gray-500"><?php echo esc_html(number_format_i18n((int) $ngay['events'])); ?></td>
                            <td class="py-2 px-2 <?php echo $trong ? 'text-gray-300' : ''; ?>"><?php echo esc_html($ngay['first_at'] !== '' ? $ngay['first_at'] : '—'); ?></td>
                            <td class="py-2 px-2 <?php echo $trong ? 'text-gray-300' : ''; ?>"><?php echo esc_html($ngay['last_at'] !== '' ? $ngay['last_at'] : '—'); ?></td>
                            <td class="py-2 px-2 text-right font-semibold <?php echo $trong ? 'text-gray-300' : 'text-gray-700'; ?>">
                                <?php
                                $m = (int) $ngay['minutes'];
                                echo esc_html($m > 0 ? ($m >= 60 ? floor($m / 60) . 'h' . str_pad($m % 60, 2, '0', STR_PAD_LEFT) : $m . ' phút') : '—');
                                ?>
                            </td>
                            <td class="py-2 px-2">
                                <div class="flex items-center gap-2">
                                    <div class="flex-1 h-2 rounded bg-gray-100 overflow-hidden" style="min-width:60px;">
                                        <div class="h-full <?php echo $pct >= 80 ? 'bg-emerald-500' : ($pct >= 50 ? 'bg-amber-500' : 'bg-red-400'); ?>"
                                            style="width:<?php echo (int) $pct; ?>%"></div>
                                    </div>
                                    <span class="text-xs text-gray-500 w-14 text-right">
                                        <?php echo esc_html($co); ?>/<?php echo esc_html($sum['shift_hours_total']); ?>h
                                    </span>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>

                    <?php if (empty($sum['by_day'])) : ?>
                        <tr><td colspan="7" class="py-6 text-center text-gray-400">Chưa có ngày nào trong khoảng này.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- ── 2. CÁC SHOP KHÁC ──────────────────────────────────────────────
        KHÔNG phải bảng xếp hạng. Không cột "Hạng", không dấu #, không huy
        chương cho top 3 — đây là bức tranh chung để shop tự định vị, không
        phải bảng thi đấu.

        Với hơn 70 shop, liệt kê hết là một danh sách dài không ai đọc. Hiện
        15 dòng đầu, ghim dòng của shop mình nếu nằm ngoài, và có nút mở rộng
        cho ai muốn xem đủ.
    -->
    <?php
    $tat_ca = isset($_GET['xem_het']);
    $hien = $tat_ca ? $board['rows'] : array_slice($board['rows'], 0, 15);
    $con_lai = count($board['rows']) - count($hien);

    $trong_danh_sach = false;
    foreach ($hien as $r) {
        if ((int) $r['blog_id'] === $blog_id) {
            $trong_danh_sach = true;
            break;
        }
    }
    ?>
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4 mb-6">
        <div class="flex flex-wrap items-center justify-between gap-2 mb-1">
            <h2 class="text-base font-bold text-gray-800 mb-0">
                Các shop khác đang hoạt động trên phần mềm mới
            </h2>
            <span class="text-xs text-gray-400">
                cập nhật <?php echo esc_html(date('H:i', strtotime($board['built_at']))); ?>
            </span>
        </div>

        <p class="text-xs text-gray-500 mb-3">
            <?php echo esc_html(number_format_i18n((int) $board['shop_count'])); ?> shop có hoạt động
            trong khoảng này. Ở đây chỉ so <strong>số giờ dùng phần mềm</strong> và
            <strong>lượt thao tác</strong> — không so số đơn, vì shop đông khách hay
            vắng khách là chuyện của địa bàn, không phải chuyện shop chăm hay lười.
            Nhật ký chi tiết vẫn là việc riêng của mỗi shop.
        </p>

        <div class="overflow-x-auto pos-table-scroll-frame">
            <table class="min-w-full text-sm">
                <thead>
                    <tr class="text-left text-gray-600 border-b">
                        <th class="py-2 px-2 w-20">Mã shop</th>
                        <th class="py-2 px-2">Shop</th>
                        <th class="py-2 px-2 w-24 text-right">Giờ dùng</th>
                        <th class="py-2 px-2 w-28 text-right">Lượt thao tác</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    // Thanh dài ngắn theo GIỜ DÙNG, không theo số đơn
                    $max_minutes = max(1, (int) ($board['rows'][0]['minutes'] ?? 1));

                    foreach ($hien as $row) :
                        $la_minh = ((int) $row['blog_id'] === $blog_id);
                        $pct = (int) round(($row['minutes'] / $max_minutes) * 100);
                        ?>
                        <tr class="border-b border-gray-100 <?php echo $la_minh ? 'bg-indigo-50' : ''; ?>">
                            <td class="py-2 px-2 font-semibold"><?php echo esc_html($row['site_code'] !== '' ? $row['site_code'] : '—'); ?></td>
                            <td class="py-2 px-2">
                                <?php echo esc_html($row['name']); ?>
                                <?php if ($la_minh) : ?>
                                    <span class="ml-1 text-[10px] font-bold text-indigo-700 bg-indigo-100 border border-indigo-300 rounded px-1.5 py-0.5">SHOP MÌNH</span>
                                <?php endif; ?>
                                <div class="mt-1 h-1.5 rounded bg-gray-100 overflow-hidden">
                                    <div class="h-full <?php echo $la_minh ? 'bg-indigo-500' : 'bg-gray-300'; ?>"
                                        style="width:<?php echo (int) max(2, $pct); ?>%"></div>
                                </div>
                            </td>
                            <td class="py-2 px-2 text-right font-bold"><?php echo esc_html(number_format_i18n($row['hours'], 1)); ?></td>
                            <td class="py-2 px-2 text-right text-gray-500"><?php echo esc_html(number_format_i18n($row['events'])); ?></td>
                        </tr>
                    <?php endforeach; ?>

                    <?php if ($me && !$trong_danh_sach) : ?>
                        <tr class="bg-indigo-50 border-t-2 border-indigo-200">
                            <td class="py-2 px-2 font-semibold"><?php echo esc_html($me['site_code']); ?></td>
                            <td class="py-2 px-2">
                                <?php echo esc_html($me['name']); ?>
                                <span class="ml-1 text-[10px] font-bold text-indigo-700 bg-indigo-100 border border-indigo-300 rounded px-1.5 py-0.5">SHOP MÌNH</span>
                            </td>
                            <td class="py-2 px-2 text-right font-bold"><?php echo esc_html(number_format_i18n($me['hours'], 1)); ?></td>
                            <td class="py-2 px-2 text-right text-gray-500"><?php echo esc_html(number_format_i18n($me['events'])); ?></td>
                        </tr>
                    <?php endif; ?>

                    <?php if (empty($board['rows'])) : ?>
                        <tr><td colspan="4" class="py-6 text-center text-gray-400">
                            Chưa shop nào có hoạt động trong khoảng này.
                        </td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?php if (!$tat_ca && $con_lai > 0) : ?>
            <p class="text-xs mt-3 mb-0">
                <a class="text-indigo-600 font-semibold hover:underline"
                    href="<?php echo esc_url(add_query_arg('xem_het', 1)); ?>">
                    Xem đủ <?php echo esc_html(number_format_i18n((int) $board['shop_count'])); ?> shop
                    (còn <?php echo esc_html(number_format_i18n($con_lai)); ?>) →
                </a>
            </p>
        <?php elseif ($tat_ca) : ?>
            <p class="text-xs mt-3 mb-0">
                <a class="text-gray-500 hover:underline" href="<?php echo esc_url(remove_query_arg('xem_het')); ?>">
                    Thu gọn danh sách
                </a>
            </p>
        <?php endif; ?>
    </div>

    <!-- ── 3. NHẬT KÝ CỦA SHOP MÌNH ──────────────────────────────────── -->
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4">
        <h2 class="text-base font-bold text-gray-800 mb-1">Nhật ký của shop</h2>
        <p class="text-xs text-gray-500 mb-3">
            <?php echo esc_html(number_format_i18n($log['total'])); ?> thao tác trong khoảng đã chọn.
            Đây là đúng những gì được ghi lại và báo cáo lên.
        </p>

        <?php if (!empty($log['counts'])) : ?>
            <div class="flex flex-wrap gap-2 mb-4">
                <?php foreach (array_slice($log['counts'], 0, 12, true) as $key => $n) : ?>
                    <span class="text-xs rounded-full border border-gray-200 bg-gray-50 px-3 py-1">
                        <?php echo esc_html($labels[$key] ?? $key); ?>
                        <strong class="ml-1 text-gray-800"><?php echo esc_html(number_format_i18n($n)); ?></strong>
                    </span>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <div class="overflow-x-auto pos-table-scroll-frame">
            <table class="min-w-full text-sm">
                <thead>
                    <tr class="text-left text-gray-600 border-b">
                        <th class="py-2 px-2 w-36">Thời gian</th>
                        <th class="py-2 px-2 w-40">Nhân viên</th>
                        <th class="py-2 px-2 w-52">Thao tác</th>
                        <th class="py-2 px-2 w-28">Thiết bị</th>
                        <th class="py-2 px-2">Chi tiết</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($log['rows'] as $row) : ?>
                        <tr class="border-b border-gray-100">
                            <td class="py-2 px-2 whitespace-nowrap"><?php echo esc_html((string) ($row['timestamp'] ?? '')); ?></td>
                            <td class="py-2 px-2"><?php echo esc_html((string) ($row['display_name'] ?? $row['user_login'] ?? '')); ?></td>
                            <td class="py-2 px-2">
                                <span class="inline-block rounded bg-gray-100 border border-gray-200 px-2 py-0.5 text-xs font-semibold">
                                    <?php echo esc_html((string) ($row['action_label'] ?? $row['action'] ?? '')); ?>
                                </span>
                            </td>
                            <td class="py-2 px-2 text-gray-500"><?php echo esc_html((string) ($row['device_label'] ?? '')); ?></td>
                            <td class="py-2 px-2 text-gray-500">
                                <?php
                                $bits = [];
                                foreach ((array) ($row['data'] ?? []) as $k => $v) {
                                    if (is_scalar($v) && (string) $v !== '' && (string) $v !== '0') {
                                        $bits[] = $k . ': ' . $v;
                                    }
                                }
                                echo esc_html($bits ? implode(' · ', $bits) : '—');
                                ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>

                    <?php if (empty($log['rows'])) : ?>
                        <tr><td colspan="5" class="py-6 text-center text-gray-400">
                            Chưa có thao tác nào được ghi trong khoảng này.
                        </td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php tgs_pos_layout_footer(); ?>
