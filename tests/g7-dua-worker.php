<?php
if (PHP_SAPI !== 'cli') exit;
// [2026-12-30 Võ Hoàng] G7 — tiến trình gửi đơn riêng cho ca hai đơn tranh suất / lượt cuối (test-g7-bill-z-luot.php mở hai tiến trình) (đóng góp)
/**
 * php g7-dua-worker.php <site> <user> <tệp nháp JSON> <giờ bắt đầu (microtime)>
 * Nạp WP (g5-test-lib), đợi tới giờ hẹn (cả hai tiến trình cùng bắt đầu), gọi REST POST /tgs-pos/v1/pos/orders, in một dòng JSON kết quả.
 */
require __DIR__ . '/g5-test-lib.php';

[, $site, $user, $file, $at] = $argv + [null, 0, 0, '', 0];
switch_to_blog((int) $site);
wp_set_current_user((int) $user);
$draft = json_decode((string) file_get_contents($file), true);
while (microtime(true) < (float) $at) usleep(1000);
$t0 = microtime(true);
[$st, $body] = g5_rest('POST', '/pos/orders', $draft, ['X-Device-Id' => 'MAY-G7D']);
echo wp_json_encode([
    'status' => $st, 'code' => $body['code'] ?? null, 'number' => $body['data']['order']['code'] ?? null,
    'details' => $body['error']['details'] ?? null, 'message' => $body['message'] ?? null,
    'start' => $t0, 'end' => microtime(true),
], JSON_UNESCAPED_UNICODE) . "\n";
exit(0);
