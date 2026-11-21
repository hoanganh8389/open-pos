<?php
/**
 * Kiểm TGS_POS_Engine_Switch (S002-14) không cần WordPress: giả lập option + hook.
 *   php tests/test-engine-switch.php
 */
// [2026-11-21 10:00 PM Johnny Chu - Chu Hoàng Anh] S002-14 — test nhật ký đổi máy bán.

define('ABSPATH', __DIR__ . '/');
$GLOBALS['opt'] = [];
$GLOBALS['hooks'] = [];
$GLOBALS['net'] = false;
function add_action($h, $cb, $p = 10, $n = 1) { $GLOBALS['hooks'][$h][] = [$cb, $n]; }
function do_action_ref($h, ...$a) { foreach ($GLOBALS['hooks'][$h] ?? [] as [$cb, $n]) { $cb(...array_slice($a, 0, $n)); } }
function apply_filters($h, $v) { return $v; }
function get_option($k, $d = false) { return array_key_exists($k, $GLOBALS['opt']) ? $GLOBALS['opt'][$k] : $d; }
function get_blog_option($b, $k, $d = false) { return get_option($k, $d); }
function update_option($k, $v, $autoload = null) {
    $had = array_key_exists($k, $GLOBALS['opt']); $old = $GLOBALS['opt'][$k] ?? null;
    if ($had && $old === $v) return false;
    $GLOBALS['opt'][$k] = $v;
    $had ? do_action_ref('update_option_' . $k, $old, $v, $k) : do_action_ref('add_option_' . $k, $k, $v);
    return true;
}
function current_time($t) { return '2026-11-21 22:00:00'; }
function is_network_admin() { return $GLOBALS['net']; }
class FakeUser { public $user_login = 'admin-a'; function exists() { return true; } }
function wp_get_current_user() { return new FakeUser(); }

require __DIR__ . '/../includes/class-tgs-pos-engine-switch.php';

$ok = 0; $fail = 0;
function check($name, $cond) { global $ok, $fail; if ($cond) { $ok++; } else { $fail++; echo "SAI: {$name}\n"; } }
$R = new ReflectionClass('TGS_POS_Engine_Switch');
$set = function ($k, $v) use ($R) { $p = $R->getProperty($k); $p->setAccessible(true); $p->setValue(null, $v); };

check('mặc định = legacy', TGS_POS_Engine_Switch::engine() === 'legacy');
check('chưa có nhật ký', TGS_POS_Engine_Switch::log() === []);

// lần đầu bật react từ Quản trị mạng (option chưa có → add_option)
$GLOBALS['net'] = true;
update_option('tgs_pos_engine', 'react');
$l = TGS_POS_Engine_Switch::log();
check('add: 1 dòng', count($l) === 1);
check('add: legacy → react', $l[0]['from'] === 'legacy' && $l[0]['to'] === 'react');
check('add: nguồn network', $l[0]['source'] === 'network');
check('engine = react', TGS_POS_Engine_Switch::engine() === 'react');

// admin shop chuyển về POS cũ, có lý do
$GLOBALS['net'] = false;
$set('source', 'site'); $set('reason', 'kế toán bảo trì');
update_option('tgs_pos_engine', 'legacy');
$set('source', ''); $set('reason', '');
$l = TGS_POS_Engine_Switch::log();
check('update: 2 dòng, mới nhất trước', count($l) === 2 && $l[0]['to'] === 'legacy');
check('update: nguồn site + lý do', $l[0]['source'] === 'site' && $l[0]['reason'] === 'kế toán bảo trì');
check('update: người đổi', $l[0]['user'] === 'admin-a');

// lưu cùng giá trị → không ghi
update_option('tgs_pos_engine', 'legacy');
check('không đổi → không ghi', count(TGS_POS_Engine_Switch::log()) === 2);

// giá trị lạ coi là legacy: legacy → 'abc' không phải lần đổi
update_option('tgs_pos_engine', 'abc');
check('giá trị lạ = legacy, không ghi', count(TGS_POS_Engine_Switch::log()) === 2);
check('engine giá trị lạ = legacy', TGS_POS_Engine_Switch::engine() === 'legacy');

// giữ 50 dòng
for ($i = 0; $i < 60; $i++) { update_option('tgs_pos_engine', $i % 2 ? 'legacy' : 'react'); }
check('giữ tối đa 50', count(TGS_POS_Engine_Switch::log()) === 50);
check('nguồn khác', TGS_POS_Engine_Switch::log()[0]['source'] === 'other');

echo "engine-switch-test: {$ok} đạt, {$fail} sai\n";
exit($fail ? 1 : 0);
