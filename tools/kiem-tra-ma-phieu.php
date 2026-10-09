<?php
/**
 * KIỂM TRA MÃ PHIẾU CỦA MỘT SHOP — CHỈ ĐỌC, không ghi gì.
 *
 * Dùng khi mã phiếu bán / hoàn ra không như mong đợi (đặt kế thừa 20504 mà đơn
 * lại ra 20578…). In ra: chế độ mã, bộ đếm, số kế thừa, mã kế tiếp, và MỌI mã
 * cùng dãy đang nằm trong sổ của shop từ một số trở lên — để thấy ngay số nào
 * đã bị chiếm, bởi phiếu gì, tạo lúc nào, đã lên HTsoft chưa.
 *
 *   php wp-content/plugins/tgs_pos/tools/kiem-tra-ma-phieu.php --blog=95
 *   php wp-content/plugins/tgs_pos/tools/kiem-tra-ma-phieu.php --blog=95 --from=20500
 *
 * Xem tgs_pos/docs/ma-phieu-hai-che-do.md.
 */

if (PHP_SAPI !== 'cli') {
    exit;
}

$opt = [];
foreach (array_slice($argv, 1) as $a) {
    if (preg_match('/^--([a-z_]+)(?:=(.*))?$/', $a, $m)) {
        $opt[$m[1]] = $m[2] ?? true;
    }
}

$cfg = (string) @file_get_contents(dirname(__DIR__, 4) . '/wp-config.php');
$def = function ($name, $fallback) use ($cfg) {
    return preg_match("/define\\(\\s*'" . $name . "'\\s*,\\s*'([^']*)'/", $cfg, $m) ? $m[1] : $fallback;
};
$_SERVER['HTTP_HOST']   = getenv('TGS_HOST') ?: $def('DOMAIN_CURRENT_SITE', 'localhost');
$_SERVER['REQUEST_URI'] = getenv('TGS_PATH') ?: $def('PATH_CURRENT_SITE', '/');
require dirname(__DIR__, 4) . '/wp-load.php';

global $wpdb;
$blog = (int) ($opt['blog'] ?? 0);
if ($blog <= 0 || !class_exists('TGS_POS_Sale_Code') || !method_exists('TGS_POS_Sale_Code', 'mode')) {
    fwrite(STDERR, "Dùng: php kiem-tra-ma-phieu.php --blog=<id shop> [--from=<số>]\n(hoặc tgs_pos trên máy này chưa phải bản có 2 chế độ mã)\n");
    exit(1);
}
if (is_multisite()) {
    switch_to_blog($blog);
}

$C = 'TGS_POS_Sale_Code';
$L = $wpdb->prefix . 'local_ledger';
$shop = $C::site_prefix();
$mode = $C::mode();
$marker = $C::sale_marker();
$opt_val = function ($name) use ($wpdb) {
    $v = $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name));
    return $v === null ? '(chưa có)' : $v;
};

echo "═══ SHOP #{$blog} — " . get_bloginfo('name') . " ═══\n";
echo "Mã shop (tgs_site_code, tối đa 5 ký tự): {$shop}\n";
echo 'Chế độ mã: ' . ($mode === 'htsoft' ? 'TUÂN THEO LỆ MÃ HTSOFT' : 'mã BTsoft') . " (mốc bán {$marker}, mốc hoàn " . $C::return_marker() . ")\n";
$push = class_exists('TGS_POS_HTsoft_Invoice_Push') && TGS_POS_HTsoft_Invoice_Push::push_enabled();
echo 'Cho đẩy HTsoft: ' . ($push ? 'BẬT' : 'tắt') . "\n\n";

echo "── PHIẾU BÁN ──\n";
echo '  Bộ đếm (số vừa cấp gần nhất) ' . $C::sale_seq_option() . ' = ' . $opt_val($C::sale_seq_option()) . "\n";
echo '  Số kế thừa admin đặt        ' . $C::sale_inherit_option() . ' = ' . $opt_val($C::sale_inherit_option()) . "\n";
echo '  Số cao nhất đang có trong sổ (đúng dãy) = ' . $C::highest_existing_sale_seq($shop, $marker) . "\n";
echo '  MÃ KẾ TIẾP sẽ hiện trên tab = ' . $C::peek() . "\n\n";

// Số đã giữ mà đơn chưa lưu (QR đang chờ, đơn bỏ ngang) — quá hạn / t=0 là sẽ cấp lại
if (method_exists($C, 'reservations')) {
    $resv = $C::reservations();
    echo '── SỐ ĐANG GIỮ / BỎ DỞ: ' . count($resv) . " ──\n";
    foreach ($resv as $seq => $row) {
        printf("  %-8d %s\n", $seq, (int) $row['t'] === 0 ? 'đơn hỏng đã trả số → cấp lại ngay'
            : 'giữ lúc ' . wp_date('d/m H:i:s', (int) $row['t']) . ' (' . (time() - (int) $row['t']) . ' giây trước)');
    }
    echo "\n";
}

// --meta=<mã>: in nguyên phần htsoft trong advance_meta của một phiếu (ai ghi mã HTsoft, lúc nào)
if (!empty($opt['meta']) && $opt['meta'] !== true) {
    foreach ((array) $wpdb->get_results($wpdb->prepare(
        "SELECT local_ledger_id id, local_ledger_code code, created_at, JSON_EXTRACT(local_ledger_advance_meta, '$.htsoft') ht
           FROM {$L} WHERE local_ledger_code = %s", strtoupper((string) $opt['meta'])), ARRAY_A) as $r) {
        echo "── META HTSOFT của #{$r['id']} {$r['code']} (tạo {$r['created_at']}) ──\n  " . ($r['ht'] ?: '(không có)') . "\n\n";
    }
}

echo "── PHIẾU HOÀN ──\n";
echo '  Bộ đếm ' . $C::return_seq_option() . ' = ' . $opt_val($C::return_seq_option()) . "\n";
echo '  Số kế thừa ' . $C::return_inherit_option() . ' = ' . $opt_val($C::return_inherit_option()) . "\n";
echo '  Số cao nhất đang có trong sổ = ' . $C::highest_existing_return_seq($shop, $C::return_marker()) . "\n";
echo '  MÃ KẾ TIẾP = ' . $C::peek_return_code() . "\n\n";

// Mọi mã cùng dãy phiếu bán đang nằm trong sổ, từ --from trở lên
$inherit = (int) $C::inherited_start();
$from = isset($opt['from']) ? (int) $opt['from'] : max(0, $inherit - 3);
$rows = $wpdb->get_results($wpdb->prepare(
    "SELECT local_ledger_id id, local_ledger_code code, local_ledger_type t, local_ledger_parent_id pid,
            created_at, is_deleted, user_id, LEFT(COALESCE(local_ledger_title, ''), 60) title,
            JSON_UNQUOTE(JSON_EXTRACT(local_ledger_advance_meta, '$.htsoft.bhdcode')) ht
       FROM {$L} WHERE local_ledger_code LIKE %s ORDER BY local_ledger_id",
    $wpdb->esc_like($shop) . '%'
), ARRAY_A) ?: [];

$hit = [];
foreach ($rows as $r) {
    $code = strtoupper(trim((string) $r['code']));
    $base = substr($code, -1) === 'Z' ? substr($code, 0, -1) : $code;
    $seq = $C::own_series_seq($base);
    if ($seq > 0 && $seq >= $from) {
        $r['seq'] = $seq;
        $hit[] = $r;
    }
}
echo "── MÃ CÙNG DÃY {$shop}{$marker}… ĐANG CÓ TRONG SỔ, từ số {$from} trở lên: " . count($hit) . " phiếu ──\n";
if (!$hit) {
    echo "  (không có phiếu nào — dãy số từ {$from} trở lên còn trống)\n";
} else {
    $seqs = array_values(array_unique(array_column($hit, 'seq')));
    sort($seqs);
    echo '  Dải số bị chiếm: ' . min($seqs) . ' → ' . max($seqs) . ' (' . count($seqs) . " số)\n";
    $by_day = [];
    foreach ($hit as $r) {
        $by_day[substr((string) $r['created_at'], 0, 10)] = ($by_day[substr((string) $r['created_at'], 0, 10)] ?? 0) + 1;
    }
    echo '  Theo ngày tạo: ';
    foreach ($by_day as $d => $n) {
        echo "{$d}: {$n} phiếu · ";
    }
    echo "\n";
    $show = count($hit) > 40 ? array_merge(array_slice($hit, 0, 15), [null], array_slice($hit, -20)) : $hit;
    printf("  %-8s %-16s %-5s %-7s %-20s %-5s %-14s %s\n", 'id', 'mã', 'loại', 'cha', 'tạo lúc', 'xoá', 'lên HTsoft', 'tiêu đề');
    foreach ($show as $r) {
        if ($r === null) {
            echo "  … (bỏ bớt phần giữa) …\n";
            continue;
        }
        printf("  %-8d %-16s %-5d %-7s %-20s %-5s %-14s %s\n", $r['id'], $r['code'], $r['t'], $r['pid'] ?: '-',
            $r['created_at'], (int) $r['is_deleted'] === 1 ? 'XOÁ' : '', ($r['ht'] && $r['ht'] !== 'null') ? $r['ht'] : '-', $r['title']);
    }
}

echo "\n── 15 phiếu bán mới nhất của shop (mọi dạng mã) ──\n";
foreach ((array) $wpdb->get_results(
    "SELECT local_ledger_id id, local_ledger_code code, created_at, local_ledger_parent_id pid
       FROM {$L} WHERE local_ledger_type = 10 ORDER BY local_ledger_id DESC LIMIT 15", ARRAY_A) as $r) {
    printf("  %-8d %-16s %s %s\n", $r['id'], $r['code'], $r['created_at'], $r['pid'] ? '(bill Z của #' . $r['pid'] . ')' : '');
}

if (is_multisite()) {
    restore_current_blog();
}
