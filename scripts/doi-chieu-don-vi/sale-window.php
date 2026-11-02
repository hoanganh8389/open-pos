<?php
/*
 * Đối chiếu khung giờ bán với TGS_POS_Sale_Guard (tgs_pos): chạy chính in_window / norm_time.
 *   php sale-window.php > sale-window.json
 */
define('ABSPATH', __DIR__);
require realpath(__DIR__ . '/../../..') . '/tgs_pos/includes/class-tgs-pos-sale-guard.php';

$windows = [['06:30', '22:15'], ['18:00', '02:00'], ['00:00', '00:00'], ['08:00', '08:01'], ['23:59', '00:00'], ['00:00', '23:59']];
$out = ['inWindow' => [], 'normTime' => []];
foreach ($windows as [$open, $close]) {
    $inside = [];
    for ($m = 0; $m < 1440; $m++) {
        $now = sprintf('%02d:%02d', intdiv($m, 60), $m % 60);
        if (TGS_POS_Sale_Guard::in_window($now, $open, $close)) {
            $inside[] = $now;
        }
    }
    $out['inWindow'][] = ['open' => $open, 'close' => $close, 'inside' => $inside];
}
foreach (['6:5', '06:05:00', ' 7:30', '24:00', '23:60', 'abc', '', '9', '12:7pm', '00:00'] as $t) {
    $out['normTime'][] = ['in' => $t, 'out' => TGS_POS_Sale_Guard::norm_time($t)];
}
echo json_encode($out);
