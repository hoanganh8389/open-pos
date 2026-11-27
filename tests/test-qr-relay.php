<?php
/**
 * [2026-11-28 Võ Hoàng] Kiểm nhanh, không cần WordPress: TGS_POS_Qr_Gateway::notify() khi KHÔNG khai TGS_POS_API_URL trả
 * 'relay' (máy bán chuyển tiếp xác nhận sang kế toán) thay cho lỗi "Chưa cấu hình TGS_POS_API_URL"; có filter tiền kiểm thì
 * dùng kết quả filter như cũ. Chạy: php tests/test-qr-relay.php (đóng góp)
 */
if (php_sapi_name() !== 'cli') exit;
define('ABSPATH', __DIR__ . '/');
$GLOBALS['pre'] = null;
function apply_filters($tag, $value, ...$args) { return $tag === 'tgs_pos_qr_notify_pre' ? $GLOBALS['pre'] : $value; }
function wp_json_encode($v, $f = 0) { return json_encode($v, $f); }
function add_action(...$a) {}
function add_filter(...$a) {}
function wp_next_scheduled(...$a) { return true; }
function wp_schedule_event(...$a) {}
final class TTCK_API { public static function get_payload($id) { return ['order_id' => 'ord-1']; } }
final class TGS_POS_VietinBank_Check { public static function transaction_description($t) { return ''; } }
require dirname(__DIR__) . '/includes/class-tgs-pos-qr-gateway.php';

$pass = 0; $fail = 0;
function check($name, $ok, $extra = '') { global $pass, $fail; if ($ok) { $pass++; echo "PASS $name\n"; } else { $fail++; echo "FAIL $name $extra\n"; } }

$p = ['id' => 7, 'amount' => '200000', 'source_ref' => 'ord-1'];
$r = TGS_POS_Qr_Gateway::notify($p, null, ['by' => ['id' => '1', 'name' => 'Thu ngân']]);
check('không khai TGS_POS_API_URL → relay, không lỗi', $r['state'] === 'relay' && $r['message'] === '', json_encode($r));
check('không còn câu "Chưa cấu hình TGS_POS_API_URL"', strpos(json_encode($r, JSON_UNESCAPED_UNICODE), 'Chưa cấu hình') === false);

$GLOBALS['pre'] = ['state' => 'done', 'message' => ''];
$r = TGS_POS_Qr_Gateway::notify($p, null, null);
check('filter tiền kiểm vẫn thắng', $r['state'] === 'done', json_encode($r));

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
