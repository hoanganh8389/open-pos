<?php
/**
 * ĐỔI MÃ MỘT PHIẾU BÁN ĐÃ LƯU (kèm bill Z + tiêu đề các phiếu con) — dùng để sửa
 * các đơn bị cấp số sai dãy. Mặc định CHỈ CHẠY THỬ (in ra sẽ đổi gì, không ghi);
 * thêm --apply mới ghi thật.
 *
 * Bối cảnh: 09/10/2026 shop Bảo Hà (#95) đặt kế thừa 20505 nhưng 3 đơn đầu ra
 * 26001AA20578–20580 vì phiếu THU cũ mang mã 26001AA20500–20577 chiếm chỗ (đã
 * sửa: trùng mã chỉ xét trong cùng loại phiếu — xem docs/ma-phieu-hai-che-do.md).
 *
 *   # xem trước
 *   php wp-content/plugins/tgs_pos/tools/doi-ma-phieu-ban.php --blog=95 --map=26001AA20578:26001AA20505,26001AA20579:26001AA20506,26001AA20580:26001AA20507
 *   # ghi thật + đặt lại bộ đếm / số kế thừa
 *   php … --blog=95 --map=… --counter=20507 --inherit=20504 --apply
 *
 * ĐỔI NHỮNG GÌ (trong sổ của shop):
 *   • phiếu bán (loại 10): mã + tiêu đề
 *   • bill Z của nó (phiếu bán con): mã = mã mới + "Z", tiêu đề
 *   • mọi phiếu con / cháu (phiếu thu, phiếu xuất, phiếu hoàn…): thay mã cũ → mã mới
 *     trong TIÊU ĐỀ (mã của chính các phiếu đó giữ nguyên)
 *   • bảng hoá đơn Viettel của shop (local_viettel_invoice.local_ledger_code)
 * KHÔNG đổi được: bill đã in, và ghi chú / mã chứng từ trên HOÁ ĐƠN ĐÃ PHÁT HÀNH ở
 * Viettel (công cụ sẽ cảnh báo đơn nào đã phát hành).
 * TỪ CHỐI khi: đơn đã lên HTsoft; mã đích đã thuộc một phiếu bán khác.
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
$apply = !empty($opt['apply']);
$pairs = [];
foreach (array_filter(explode(',', (string) ($opt['map'] ?? ''))) as $one) {
    $p = array_map('trim', explode(':', strtoupper($one)));
    if (count($p) === 2 && $p[0] !== '' && $p[1] !== '') {
        $pairs[$p[0]] = $p[1];
    }
}
if ($blog <= 0 || !$pairs || !class_exists('TGS_POS_Sale_Code') || !method_exists('TGS_POS_Sale_Code', 'own_series_seq')) {
    fwrite(STDERR, "Dùng: php doi-ma-phieu-ban.php --blog=<id> --map=CU1:MOI1,CU2:MOI2 [--counter=N] [--inherit=N] [--apply]\n");
    exit(1);
}
if (is_multisite()) {
    switch_to_blog($blog);
}

$C = 'TGS_POS_Sale_Code';
$L = $wpdb->prefix . 'local_ledger';
$V = $wpdb->prefix . 'local_viettel_invoice';
$has_v = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $V)) === $V;

echo '═══ SHOP #' . $blog . ' — ' . get_bloginfo('name') . ' — ' . ($apply ? 'GHI THẬT' : 'CHẠY THỬ (chưa ghi gì; thêm --apply để ghi)') . " ═══\n";

// ── Kiểm tra trước, sai một cặp là dừng cả lượt ──
$plan = [];
$problems = [];
foreach ($pairs as $old => $new) {
    $sale = $wpdb->get_row($wpdb->prepare(
        "SELECT local_ledger_id id, local_ledger_code code, local_ledger_title title, local_ledger_advance_meta adv, created_at
           FROM {$L} WHERE local_ledger_code = %s AND local_ledger_type = 10 AND (local_ledger_parent_id IS NULL OR local_ledger_parent_id = 0)
            AND (is_deleted = 0 OR is_deleted IS NULL)",
        $old
    ), ARRAY_A);
    if (!$sale) {
        $problems[] = "{$old}: không tìm thấy phiếu bán mang mã này.";
        continue;
    }
    if ($C::own_series_seq($new) <= 0) {
        $problems[] = "{$new}: không thuộc dãy mã đang dùng của shop (" . $C::site_prefix() . $C::sale_marker() . '…).';
    }
    $clash = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$L} WHERE local_ledger_code IN (%s, %s) AND local_ledger_type = 10 AND local_ledger_id <> %d",
        $new, $new . 'Z', $sale['id']
    ));
    // Mã đích đang thuộc một phiếu KHÁC cũng nằm trong danh sách đổi thì không tính là trùng
    if ($clash > 0 && !isset($pairs[$new])) {
        $problems[] = "{$old} → {$new}: mã đích đã thuộc một phiếu bán khác.";
    }
    $adv = json_decode((string) $sale['adv'], true);
    if (is_array($adv) && !empty($adv['htsoft']['bhdcode'])) {
        $problems[] = "{$old}: đơn đã lên HTsoft (mã {$adv['htsoft']['bhdcode']}) — không đổi ở đây.";
    }
    $inv = $has_v ? $wpdb->get_row($wpdb->prepare(
        "SELECT invoice_state, viettel_invoice_no FROM {$V} WHERE sale_ledger_id = %d ORDER BY local_viettel_invoice_id DESC LIMIT 1",
        $sale['id']
    ), ARRAY_A) : null;
    $plan[] = ['sale' => $sale, 'old' => $old, 'new' => $new, 'inv' => $inv];
}
if (count(array_unique(array_values($pairs))) !== count($pairs)) {
    $problems[] = 'Hai mã cũ cùng trỏ về một mã mới.';
}
if ($problems) {
    echo "KHÔNG LÀM ĐƯỢC:\n  - " . implode("\n  - ", $problems) . "\n";
    exit(1);
}

$now = current_time('mysql');
$swap = static function ($text, $old, $new) {
    // Thay cả "…20578Z" (bill Z) lẫn "…20578": chuỗi con nên một lần thay là đủ
    return str_replace($old, $new, (string) $text);
};

if ($apply) {
    $wpdb->query('START TRANSACTION');
}
try {
    $kids_of = static function ($sale_id) use ($wpdb, $L) {
        return $wpdb->get_results($wpdb->prepare(
            "SELECT c.local_ledger_id id, c.local_ledger_code code, c.local_ledger_type t, c.local_ledger_title title
               FROM {$L} c
              WHERE c.local_ledger_parent_id = %d
                 OR c.local_ledger_parent_id IN (SELECT x.local_ledger_id FROM (SELECT local_ledger_id FROM {$L} WHERE local_ledger_parent_id = %d) x)",
            $sale_id, $sale_id
        ), ARRAY_A) ?: [];
    };

    // ── IN KẾ HOẠCH (cả chạy thử lẫn ghi thật) ──
    foreach ($plan as $pl) {
        $sale_id = (int) $pl['sale']['id'];
        echo "\n{$pl['old']} → {$pl['new']}   (phiếu #{$sale_id}, tạo {$pl['sale']['created_at']})\n";
        if ($pl['inv'] && in_array($pl['inv']['invoice_state'], ['done', 'issued'], true)) {
            echo "   ⚠ ĐÃ PHÁT HÀNH hoá đơn Viettel số {$pl['inv']['viettel_invoice_no']} — ghi chú / mã chứng từ trên hoá đơn đó vẫn là {$pl['old']} (không đổi được từ đây).\n";
        } elseif ($pl['inv']) {
            echo "   hoá đơn Viettel: trạng thái {$pl['inv']['invoice_state']} (chưa phát hành) — lần gửi sau sẽ dùng mã mới.\n";
        } else {
            echo "   chưa có bản ghi hoá đơn Viettel.\n";
        }
        foreach ($kids_of($sale_id) as $k) {
            $is_z = (int) $k['t'] === 10 && strtoupper((string) $k['code']) === $pl['old'] . 'Z';
            echo '   ' . str_pad('#' . $k['id'] . ' loại ' . $k['t'], 16)
                . ($is_z ? "bill Z: {$pl['old']}Z → {$pl['new']}Z" : 'tiêu đề: ' . $swap($k['title'], $pl['old'], $pl['new'])) . "\n";
        }
    }

    // ── GHI: hai bước qua mã TẠM để các cặp đổi chéo nhau (A→B, B→C) không đụng nhau ──
    if ($apply) {
        foreach ($plan as $i => $pl) {
            $plan[$i]['tmp'] = 'TMPDOI' . $pl['sale']['id'] . 'X';
        }
        foreach ([['old', 'tmp'], ['tmp', 'new']] as $keys) {
            foreach ($plan as $pl) {
                $from = $pl[$keys[0]];
                $to = $pl[$keys[1]];
                $sale_id = (int) $pl['sale']['id'];
                $title = (string) $wpdb->get_var($wpdb->prepare("SELECT local_ledger_title FROM {$L} WHERE local_ledger_id = %d", $sale_id));
                $wpdb->update($L, ['local_ledger_code' => $to, 'local_ledger_title' => $swap($title, $from, $to), 'updated_at' => $now], ['local_ledger_id' => $sale_id]);
                if ($has_v) {
                    $wpdb->query($wpdb->prepare("UPDATE {$V} SET local_ledger_code = %s WHERE sale_ledger_id = %d AND local_ledger_code = %s", $to, $sale_id, $from));
                }
                foreach ($kids_of($sale_id) as $k) {
                    $data = ['local_ledger_title' => $swap($k['title'], $from, $to), 'updated_at' => $now];
                    if ((int) $k['t'] === 10 && strtoupper((string) $k['code']) === $from . 'Z') {
                        $data['local_ledger_code'] = $to . 'Z';
                        if ($has_v) {
                            $wpdb->query($wpdb->prepare("UPDATE {$V} SET local_ledger_code = %s WHERE sale_ledger_id = %d AND local_ledger_code = %s", $to . 'Z', (int) $k['id'], $from . 'Z'));
                        }
                    }
                    $wpdb->update($L, $data, ['local_ledger_id' => (int) $k['id']]);
                }
            }
        }
    }

    if (isset($opt['inherit'])) {
        echo "\nSố kế thừa phiếu bán: " . get_option($C::sale_inherit_option(), '(chưa có)') . ' → ' . (int) $opt['inherit'] . "\n";
        if ($apply) {
            update_option($C::sale_inherit_option(), (int) $opt['inherit'], false);
        }
    }
    if (isset($opt['counter'])) {
        echo 'Bộ đếm phiếu bán: ' . get_option($C::sale_seq_option(), '(chưa có)') . ' → ' . (int) $opt['counter'] . "\n";
        if ($apply) {
            update_option($C::sale_seq_option(), (string) (int) $opt['counter'], false);
            wp_cache_delete($C::sale_seq_option(), 'options');
        }
    }
    if ($apply) {
        $wpdb->query('COMMIT');
        echo "\nĐÃ GHI. Mã kế tiếp sẽ hiện trên tab: " . $C::peek() . "\n";
    } else {
        echo "\nChưa ghi gì. Xem ổn thì chạy lại kèm --apply.\n";
    }
} catch (\Throwable $e) {
    if ($apply) {
        $wpdb->query('ROLLBACK');
    }
    fwrite(STDERR, 'LỖI — đã hoàn tác: ' . $e->getMessage() . "\n");
    exit(1);
}

if (is_multisite()) {
    restore_current_blog();
}
