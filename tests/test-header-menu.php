<?php
/**
 * [2026-11-25 Võ Hoàng] Kiểm menu đầu trang của máy bán React (đóng góp).
 *
 * Máy bán React dựng menu từ DỮ LIỆU (TGS_POS_Header_Menu::to_json → window.__POS_BOOT__.header) thay cho HTML partial màn cũ.
 * Chứng minh TƯƠNG ĐƯƠNG: với người quản trị (user 1) ở blog 2, menu JSON có đúng các nhóm, tiêu đề khối, mục (nhãn + url + thứ
 * tự + chấm "mới") như HTML partial pos-compact-menu.php của:
 *   - bản plugin đang bật (partial GỐC, chưa sửa — khi chạy từ worktree), và
 *   - partial của tệp đang kiểm (đã chuyển sang dùng TGS_POS_Header_Menu::model()).
 * Chỉ đọc, không ghi gì.
 *
 * LocalWP: php.exe -c %APPDATA%/Local/run/<site>/conf/php/php.ini <thư mục plugin>/tests/test-header-menu.php
 */
if (php_sapi_name() !== 'cli') exit;
$_SERVER['HTTP_HOST'] = getenv('WP_HOST') ?: 'thegioisua.local';
$_SERVER['REQUEST_URI'] = '/';
$dir = __DIR__;
while ($dir !== dirname($dir) && !is_file($dir . '/wp-load.php')) $dir = dirname($dir);
ob_start();
require $dir . '/wp-load.php';

$pass = 0; $fail = 0;
function check($name, $ok, $extra = '') { global $pass, $fail; if ($ok) { $pass++; echo "PASS $name\n"; } else { $fail++; echo "FAIL $name $extra\n"; } }

$BLOG = (int) (getenv('WP_BLOG') ?: 2);
if (is_multisite()) switch_to_blog($BLOG);
wp_set_current_user(1);

$PLUGIN = dirname(__DIR__);
require_once $PLUGIN . '/templates/front/partials/pos-sidebar.php';
if (!class_exists('TGS_POS_Header_Menu')) require_once $PLUGIN . '/includes/class-tgs-pos-header-menu.php';

/** In partial menu (như POS cũ / vỏ React cũ in) rồi rút ra dãy nhóm / khối / mục theo thứ tự. */
function legacy_sequence($partial_file) {
    $tgs_account_html = '';
    $tgs_touch_theme = false;
    ob_start();
    include $partial_file;
    $html = (string) ob_get_clean();
    $doc = new DOMDocument();
    libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="utf-8"?><div>' . $html . '</div>');
    libxml_clear_errors();
    $xp = new DOMXPath($doc);
    $seq = [];
    foreach ($xp->query('//div[contains(concat(" ", @class, " "), " pos-compact-menu__group ")]') as $g) {
        $key = $g->getAttribute('data-compact-menu-group');
        if ($key === 'account') continue;
        $toggle = $xp->query('.//button[contains(@class, "pos-compact-menu__group-toggle")]', $g)->item(0);
        $hl = strpos($toggle->getAttribute('class'), 'has-highlight') !== false ? 1 : 0;
        $items = $xp->query('.//div[contains(@class, "pos-compact-menu__group-items")]', $g)->item(0);
        $mega = strpos($items->getAttribute('class'), '--mega') !== false ? 1 : 0;
        $seq[] = "G|$key|" . trim($toggle->textContent) . "|hl=$hl|mega=$mega";
        foreach ($xp->query('.//*[contains(@class, "pos-compact-menu__subhead") or contains(@class, "pos-compact-menu__btn--child")]', $items) as $n) {
            $cls = $n->getAttribute('class');
            if (strpos($cls, 'pos-compact-menu__subhead') !== false) {
                $seq[] = 'S|' . trim($n->textContent);
                continue;
            }
            preg_match('/--pos-menu-item-index:\s*(\d+)/', $n->getAttribute('style'), $m);
            $nav = $n->nodeName === 'a';
            $url = $nav ? $n->getAttribute('href') : $n->getAttribute('data-modal-url');
            $label = $nav ? trim($n->textContent) : $n->getAttribute('data-modal-title');
            $seq[] = 'I|' . $label . '|' . $url . '|' . ($m[1] ?? '?') . '|hl=' . (strpos($cls, 'is-highlight') !== false ? 1 : 0) . '|nav=' . ($nav ? 1 : 0);
        }
    }
    return $seq;
}

function json_sequence(array $menu) {
    $seq = [];
    foreach ($menu['groups'] as $g) {
        $seq[] = 'G|' . $g['key'] . '|' . $g['label'] . '|hl=' . ($g['highlight'] ? 1 : 0) . '|mega=' . ($g['mega'] ? 1 : 0);
        foreach ($g['sections'] as $s) {
            if ($s['title'] !== '') $seq[] = 'S|' . $s['title'];
            foreach ($s['items'] as $it) {
                $seq[] = 'I|' . $it['label'] . '|' . $it['url'] . '|' . $it['index'] . '|hl=' . ($it['highlight'] ? 1 : 0) . '|nav=' . ($it['navigate'] ? 1 : 0);
            }
        }
    }
    return $seq;
}

$menu = TGS_POS_Header_Menu::to_json();
$json = json_sequence($menu);
check('JSON có nhóm', count($menu['groups']) > 0, json_encode($menu));
check('JSON có mục', count(array_filter($json, function ($l) { return $l[0] === 'I'; })) > 5);

$sources = ['partial tệp đang kiểm' => $PLUGIN . '/templates/front/partials/pos-compact-menu.php'];
if (defined('TMDPOS_PLUGIN_PATH') && realpath(TMDPOS_PLUGIN_PATH) !== realpath($PLUGIN . '/')) {
    $sources['partial bản plugin đang bật (gốc)'] = TMDPOS_PLUGIN_PATH . 'templates/front/partials/pos-compact-menu.php';
}
foreach ($sources as $name => $file) {
    $legacy = legacy_sequence($file);
    $ok = $legacy === $json;
    $diff = '';
    if (!$ok) {
        $diff = "\n  legacy: " . implode("\n          ", $legacy) . "\n  json:   " . implode("\n          ", $json);
    }
    check("JSON = $name (" . count($legacy) . ' dòng)', $ok, $diff);
}

// POS cũ không đổi: HTML partial đã sửa = HTML partial gốc (bỏ khác biệt khoảng trắng).
function partial_html($file) {
    $tgs_account_html = '';
    $tgs_touch_theme = false;
    ob_start();
    include $file;
    return trim(preg_replace('/>\s+</', '><', preg_replace('/\s+/', ' ', (string) ob_get_clean())));
}
if (isset($sources['partial bản plugin đang bật (gốc)'])) {
    check('HTML partial đã sửa = partial gốc', partial_html($sources['partial tệp đang kiểm']) === partial_html($sources['partial bản plugin đang bật (gốc)']));
}

// Mục ẩn (không trong danh sách trắng / 'pos' / 'expiring') không có trong JSON.
$labels = [];
foreach ($menu['groups'] as $g) foreach ($g['sections'] as $s) foreach ($s['items'] as $it) $labels[$it['key']] = $it['label'];
check('Không có mục Bán hàng / Tồn kho (đã lọc)', !isset($labels['pos']) && !isset($labels['expiring']));
check('Nhãn đổi riêng menu gọn', ($labels['internal_transfers'] ?? '') === 'Phiếu chuyển kho' && !isset($labels['transfer_request']));
// [2026-12-02 Võ Hoàng] Nhóm CHUYỂN KHO: Phiếu chuyển kho → Phiếu xuất điều chỉnh → Nhật ký thay đổi (nhánh không có nhật ký: hai mục đầu) (đóng góp)
$wh = [];
foreach ($menu['groups'] as $g) if ($g['key'] === 'warehouse') foreach ($g['sections'] as $s) foreach ($s['items'] as $it) $wh[] = $it['label'];
$wh_want = ['Phiếu chuyển kho', 'Phiếu xuất điều chỉnh', 'Nhật ký thay đổi'];
if (!in_array('Nhật ký thay đổi', $wh, true)) array_pop($wh_want);
check('Thứ tự nhóm Chuyển kho', $wh === $wh_want, implode(' | ', $wh));
check('Quỹ theo công tắc', isset($labels['money_transfer']) === tgs_pos_money_section_enabled());

// Vỏ React gửi header trong BOOT.
// Bản plugin đang bật đã có lớp vỏ: nạp bản sao của tệp đang kiểm với tên đổi (hậu tố _WT), bỏ dòng ::init().
$shell_src = (string) file_get_contents($PLUGIN . '/includes/class-tgs-pos-react-shell.php');
$shell_src = preg_replace('/\bTGS_POS_React_Shell\b/', 'TGS_POS_React_Shell_WT', $shell_src);
$shell_src = preg_replace('/^TGS_POS_React_Shell_WT::init\(\);\s*$/m', '', $shell_src);
eval('?>' . $shell_src);
$chrome = (new ReflectionMethod('TGS_POS_React_Shell_WT', 'legacy_chrome'));
$chrome->setAccessible(true);
$c = $chrome->invoke(null);
check('BOOT.header.groups = to_json', ($c['header']['groups'] ?? null) === $menu['groups']);
check('BOOT.header có logoutUrl / profileUrl / logo', !empty($c['header']['logoutUrl']) && !empty($c['header']['profileUrl']) && !empty($c['header']['logoUrl']));

ob_end_flush();
echo "\n$pass PASS, $fail FAIL\n";
exit($fail ? 1 : 0);
