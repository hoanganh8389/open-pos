<?php
/**
 * RÀ LỆCH GIÁ / THUẾ / ĐVT GIỮA POS VÀ HTsoft — CHỈ ĐỌC, không ghi gì.
 *
 * Chạy TRƯỚC khi bật cổng HTsoft (TGS_POS_HTsoft_Price_Guard) ở chế độ 'block':
 * shop nào gán bảng giá local lệch KHO.PRICEGROUPID bên HTsoft sẽ bị chặn mọi
 * đơn có mã lệch. Sửa cấu hình (gán bảng giá / khai giá công ty) trước.
 *
 *   php wp-content/plugins/tgs_pos/tools/audit-htsoft-gia.php                 # mọi shop BẬT đẩy
 *   php wp-content/plugins/tgs_pos/tools/audit-htsoft-gia.php --blog=5        # một shop
 *   php wp-content/plugins/tgs_pos/tools/audit-htsoft-gia.php --all           # cả shop tắt đẩy
 *   php wp-content/plugins/tgs_pos/tools/audit-htsoft-gia.php --limit=2000 --csv=/root/lech.csv
 *
 * So từng mã có giá ở ĐVT BÁN CHÍNH theo đúng cách cổng ra đơn so
 * (TGS_POS_HTsoft_Price_Guard::compare): giá gồm thuế theo ĐVT, thuế/KCT, ĐVT có trên HTsoft.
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
if (!class_exists('TGS_POS_HTsoft_Price_Guard') || !TGS_POS_HTsoft_Invoice_Push::ready()) {
    fwrite(STDERR, "Thiếu tgs_pos / tgs_htsoft_connector.\n");
    exit(1);
}

$limit = max(1, (int) ($opt['limit'] ?? 5000));
$blogs = isset($opt['blog']) ? [(int) $opt['blog']] : array_map('intval', get_sites(['number' => 1000, 'fields' => 'ids', 'deleted' => 0, 'archived' => 0]));
$csv   = isset($opt['csv']) && $opt['csv'] !== true ? fopen((string) $opt['csv'], 'w') : null;
if ($csv) {
    fwrite($csv, "\xEF\xBB\xBF");
    fputcsv($csv, ['blog_id', 'kho', 'bang_gia_local', 'sku', 'ten', 'dvt', 'loai', 'pos', 'htsoft']);
}

$ub   = $wpdb->base_prefix . 'global_htsoft_unit_base';
$skus = $wpdb->get_col("SELECT DISTINCT global_product_sku FROM {$ub} WHERE (is_deleted = 0 OR is_deleted IS NULL) ORDER BY global_product_sku LIMIT {$limit}");
$cat  = new ReflectionMethod('TGS_POS_HTsoft_Price_Guard', 'catalog');
$cat->setAccessible(true);
$catalog = [];
foreach (array_chunk($skus, 1000) as $ch) {
    $catalog += $cat->invoke(null, $ch);
}

printf("%-6s %-10s %-26s %7s %7s %7s  %s\n", 'blog', 'kho', 'bảng giá local', 'dòng', 'khớp', 'LỆCH', 'loại lệch');
$total_bad = 0;
foreach ($blogs as $blog_id) {
    switch_to_blog($blog_id);
    TGS_POS_Price_List::flush_cache();

    $push = TGS_POS_HTsoft_Invoice_Push::push_enabled();
    $kho  = TGS_POS_Site_Reader::code($blog_id);
    if ((!$push && empty($opt['all'])) || $kho === '') {
        restore_current_blog();
        continue;
    }

    $pricing = TGS_POS_Price_List::pricing_for_skus($skus);
    $lines   = [];
    foreach ($skus as $s) {
        $p = $pricing[$s] ?? null;
        if (!$p || empty($p['has_price']) || !$p['sale_unit'] || !isset($catalog[$s])) {
            continue;
        }
        $t = $catalog[$s]['is_kct'] ? 0 : (float) $catalog[$s]['tax'];
        // Bảng giá lưu giá GỒM thuế; đơn POS gửi giá TRƯỚC thuế / ĐVT nhỏ nhất.
        $lines[] = ['sku' => $s, 'price' => round((float) $p['price'] / (1 + $t / 100), 2),
                    'unit_name' => $p['sale_unit'], 'unit_ratio' => (float) $p['sale_unit_ratio']];
    }
    $lines = TGS_POS_HTsoft_Price_Guard::lines($lines);
    $bad   = [];
    $no_price_kho = false;
    foreach (array_chunk($lines, 400) as $chunk) {
        $ss   = array_values(array_unique(array_column($chunk, 'sku')));
        $ht   = TGS_POS_HTsoft_Invoice_Push::htsoft_prices($ss);
        $meta = TGS_POS_HTsoft_Invoice_Push::htsoft_meta($ss);
        if (!is_array($ht) || !is_array($meta)) {
            echo "  blog {$blog_id}: HTsoft không trả lời — bỏ qua lô\n";
            continue;
        }
        if (!$ht) {
            $no_price_kho = true; // cùng cách cổng ra đơn xử (cho bán, ghi nhật ký)
            break;
        }
        $bad = array_merge($bad, TGS_POS_HTsoft_Price_Guard::compare($chunk, $ht, $meta, $catalog));
    }

    if ($no_price_kho) {
        printf("%-6d %-10s %-26s  → KHO KHÔNG CÓ TRÊN HTsoft / chưa gán bảng giá (cổng cho bán, đẩy phiếu sẽ lỗi kho)%s\n",
            $blog_id, $kho, mb_substr(TGS_POS_Price_List::current_name(), 0, 26), $push ? '' : '  (đang TẮT đẩy)');
        restore_current_blog();
        continue;
    }

    $types = [];
    foreach ($bad as $m) {
        $types[$m['type']] = ($types[$m['type']] ?? 0) + 1;
        if ($csv) {
            fputcsv($csv, [$blog_id, $kho, TGS_POS_Price_List::current_name(), $m['sku'], $m['name'], $m['unit'], $m['type'],
                is_scalar($m['local']) ? $m['local'] : '', is_scalar($m['htsoft']) ? $m['htsoft'] : '']);
        }
    }
    $total_bad += count($bad);
    printf("%-6d %-10s %-26s %7d %7d %7d  %s%s\n", $blog_id, $kho, mb_substr(TGS_POS_Price_List::current_name(), 0, 26),
        count($lines), count($lines) - count($bad), count($bad), json_encode($types, JSON_UNESCAPED_UNICODE), $push ? '' : '  (đang TẮT đẩy)');

    restore_current_blog();
}

if ($csv) {
    fclose($csv);
    echo "\nChi tiết: {$opt['csv']}\n";
}
echo $total_bad ? "\nCÓ LỆCH — sửa cấu hình trước khi để cổng ở chế độ 'block' (hoặc bật 'log' để quan sát).\n" : "\nKhông có lệch.\n";
