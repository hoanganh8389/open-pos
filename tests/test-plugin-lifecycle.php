<?php
// [2026-12-22] PH-7: vòng đời plugin trên multisite tạm — cập nhật đè bản ZIP trước, tắt / bật toàn mạng giữ nguyên tuỳ chọn và bảng.
/**
 * Chỉ chạy trên WordPress multisite TẠM (gọi deactivate_plugins / activate_plugin toàn mạng).
 *
 *   POS_SECURITY_DISPOSABLE=1 php tests/test-plugin-lifecycle.php snapshot <tệp.json>   # chụp trạng thái
 *   POS_SECURITY_DISPOSABLE=1 php tests/test-plugin-lifecycle.php compare <tệp.json>    # so với ảnh chụp (sau khi chép bản ZIP mới đè lên)
 *   POS_SECURITY_DISPOSABLE=1 php tests/test-plugin-lifecycle.php cycle                 # tắt toàn mạng → kiểm → bật toàn mạng → kiểm
 *
 * Ảnh chụp: mọi bảng không phải lõi WordPress ở mọi site (tên + số dòng + cột), mọi tuỳ chọn site / mạng có tiền tố tgs_pos / tmd_pos / tgs_shop
 * (băm giá trị, bỏ transient), cờ bật toàn mạng. Không in giá trị tuỳ chọn.
 */
if (PHP_SAPI !== 'cli') exit;
if (getenv('POS_SECURITY_DISPOSABLE') !== '1') { fwrite(STDERR, "Chỉ chạy trên WordPress tạm: đặt POS_SECURITY_DISPOSABLE=1.\n"); exit(2); }
$_SERVER['HTTP_HOST'] = getenv('WP_HOST') ?: 'localhost';
$_SERVER['REQUEST_URI'] = '/';
$dir = __DIR__;
while ($dir !== dirname($dir) && !is_file($dir . '/wp-load.php')) $dir = dirname($dir);
ob_start();
require $dir . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
ob_end_clean();
if (!is_multisite()) { fwrite(STDERR, "Cần multisite.\n"); exit(2); }

const POS_PLUGIN = 'tgs_pos/bizgpt-pos.php';
$pass = 0; $fail = 0;
function check($name, $ok, $extra = '') { global $pass, $fail; if ($ok) { $pass++; echo "PASS $name\n"; } else { $fail++; echo "FAIL $name " . substr((string) $extra, 0, 400) . "\n"; } }

function pos_state() {
    global $wpdb;
    $state = ['network_active' => is_plugin_active_for_network(POS_PLUGIN), 'tables' => [], 'options' => [], 'site_options' => []];
    $like = ['tgs\\_pos%', 'tmd\\_pos%', 'tgs\\_shop%', 'tgs\\_global%'];
    foreach (get_sites(['fields' => 'ids', 'number' => 0]) as $blog) {
        $prefix = $wpdb->get_blog_prefix($blog);
        foreach ($wpdb->get_col('SHOW TABLES') as $t) {
            if (strpos($t, $prefix) !== 0) continue;
            $rest = substr($t, strlen($prefix));
            if ($blog === 1 && preg_match('/^\d+_/', $rest)) continue; // bảng của site con nằm trong vòng của site đó
            // Mọi bảng không phải lõi WordPress (bảng của POS, quản lý shop và plugin cùng mạng): không bảng nào được mất dòng.
            if (in_array($rest, ['terms', 'termmeta', 'term_taxonomy', 'term_relationships', 'posts', 'postmeta', 'links', 'comments', 'commentmeta', 'users', 'usermeta', 'sitemeta', 'site', 'signups', 'registration_log', 'blogs', 'blogmeta', 'options'], true)) continue;
            $state['tables'][$t] = [
                'rows' => (int) $wpdb->get_var("SELECT COUNT(*) FROM `{$t}`"),
                'cols' => md5(implode(',', $wpdb->get_col("SHOW COLUMNS FROM `{$t}`"))),
            ];
        }
        $opts = $wpdb->get_results("SELECT option_name, option_value FROM {$prefix}options WHERE (option_name LIKE 'tgs\\_pos%' OR option_name LIKE 'tmd\\_pos%' OR option_name LIKE 'tgs\\_shop%') AND option_name NOT LIKE '\\_transient%'", ARRAY_A);
        foreach ($opts as $o) $state['options'][$blog . ':' . $o['option_name']] = md5($o['option_value']);
    }
    foreach ($like as $l) {
        foreach ((array) $wpdb->get_results($wpdb->prepare("SELECT meta_key, meta_value FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s", $l), ARRAY_A) as $o) {
            $state['site_options'][$o['meta_key']] = md5($o['meta_value']);
        }
    }
    ksort($state['tables']); ksort($state['options']); ksort($state['site_options']);
    return $state;
}

function same_data($a, $b, $label) {
    check("$label: cùng tập bảng POS", array_keys($a['tables']) === array_keys($b['tables']), wp_json_encode(array_merge(array_diff(array_keys($a['tables']), array_keys($b['tables'])), array_diff(array_keys($b['tables']), array_keys($a['tables'])))));
    $rows = [];
    foreach ($a['tables'] as $t => $v) if (isset($b['tables'][$t]) && $b['tables'][$t]['rows'] !== $v['rows']) $rows[] = "$t {$v['rows']}→{$b['tables'][$t]['rows']}";
    check("$label: giữ số dòng mọi bảng POS", !$rows, implode('; ', $rows));
    $cols = [];
    foreach ($a['tables'] as $t => $v) if (isset($b['tables'][$t]) && $b['tables'][$t]['cols'] !== $v['cols']) $cols[] = $t;
    echo '# bảng đổi cột (migration có chủ ý nếu có): ' . ($cols ? implode(', ', $cols) : 'không') . "\n";
    $lost = array_diff_key($a['options'], $b['options']);
    check("$label: không mất tuỳ chọn POS của site", !$lost, implode(', ', array_keys($lost)));
    $changed = array_keys(array_diff_assoc(array_intersect_key($a['options'], $b['options']), $b['options']));
    check("$label: không đổi giá trị tuỳ chọn POS của site", !$changed, implode(', ', $changed));
    $lost_net = array_diff_key($a['site_options'], $b['site_options']);
    check("$label: không mất tuỳ chọn mạng", !$lost_net, implode(', ', array_keys($lost_net)));
    echo '# tuỳ chọn mới: ' . count(array_diff_key($b['options'], $a['options'])) . ' site, ' . count(array_diff_key($b['site_options'], $a['site_options'])) . " mạng\n";
}

$mode = $argv[1] ?? '';
if ($mode === 'snapshot') {
    $s = pos_state();
    file_put_contents($argv[2], wp_json_encode($s, JSON_PRETTY_PRINT));
    echo count($s['tables']) . ' bảng, ' . count($s['options']) . ' tuỳ chọn site, ' . count($s['site_options']) . " tuỳ chọn mạng\n";
    exit(0);
}
if ($mode === 'compare') {
    $before = json_decode(file_get_contents($argv[2]), true);
    $after = pos_state();
    check('sau cập nhật: vẫn bật toàn mạng', $after['network_active']);
    $data = get_plugin_data(WP_PLUGIN_DIR . '/' . POS_PLUGIN, false, false);
    check('sau cập nhật: đọc được thông tin plugin', ($data['Name'] ?? '') !== '', wp_json_encode($data));
    same_data($before, $after, 'cập nhật đè');
} elseif ($mode === 'cycle') {
    wp_set_current_user((int) get_user_by('login', get_super_admins()[0])->ID);
    $before = pos_state();
    check('trước: đang bật toàn mạng', $before['network_active']);
    deactivate_plugins(POS_PLUGIN, false, true);
    $off = pos_state();
    check('tắt toàn mạng: không còn bật', !is_plugin_active_for_network(POS_PLUGIN));
    same_data($before, $off, 'tắt toàn mạng');
    $r = activate_plugin(POS_PLUGIN, '', true);
    check('bật lại toàn mạng không lỗi', !is_wp_error($r), is_wp_error($r) ? $r->get_error_message() : '');
    $on = pos_state();
    check('bật lại: đang bật toàn mạng', $on['network_active']);
    same_data($before, $on, 'bật lại toàn mạng');
    foreach (get_sites(['fields' => 'ids', 'number' => 0]) as $blog) {
        switch_to_blog($blog);
        check("bật lại: site $blog vẫn thấy plugin hoạt động", is_plugin_active(POS_PLUGIN));
        restore_current_blog();
    }
} else {
    fwrite(STDERR, "Dùng: snapshot <tệp> | compare <tệp> | cycle\n");
    exit(2);
}
echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
