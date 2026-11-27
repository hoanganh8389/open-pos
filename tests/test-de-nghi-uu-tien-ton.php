<?php
/**
 * [2026-11-27 Võ Hoàng] Kiểm "Tạo phiếu đề nghị điều chuyển" — tìm hàng ưu tiên hàng còn tồn (đóng góp):
 * TGS_POS_Ajax_PO_Request::stock_first — còn tồn lên trước (tồn nhiều trước), hết tồn giữ thứ tự khớp tìm, cắt theo limit.
 * Chạy độc lập, không cần WordPress: php tests/test-de-nghi-uu-tien-ton.php
 */
if (php_sapi_name() !== 'cli') exit;
define('ABSPATH', __DIR__ . '/');
function add_action() {}
function add_filter() {}
function register_activation_hook() {}
function plugin_dir_path($f) { return dirname($f) . "/"; }
require __DIR__ . '/../functions/ajax/class-tgs-pos-ajax-po-request.php';

$fail = 0;
function check($name, $ok) { global $fail; echo ($ok ? '✔ ' : '✘ ') . $name . "\n"; if (!$ok) $fail++; }

$rows = [
    ['sku' => 'A', 'qty' => 0], ['sku' => 'B', 'qty' => 5], ['sku' => 'C', 'qty' => 0],
    ['sku' => 'D', 'qty' => 12], ['sku' => 'E', 'qty' => 5], ['sku' => 'F', 'qty' => 0.5],
];
$out = TGS_POS_Ajax_PO_Request::stock_first($rows, 20);
check('còn tồn trước, tồn nhiều trước; cùng tồn giữ thứ tự tìm; hết tồn sau theo thứ tự tìm', array_column($out, 'sku') === ['D', 'B', 'E', 'F', 'A', 'C']);
check('không còn khoá nội bộ __i', !array_key_exists('__i', $out[0]));
check('cắt theo limit sau khi xếp (hàng có tồn ở vị trí sau vẫn hiện)', array_column(TGS_POS_Ajax_PO_Request::stock_first($rows, 2), 'sku') === ['D', 'B']);
check('tồn dạng chuỗi', array_column(TGS_POS_Ajax_PO_Request::stock_first([['sku' => 'x', 'qty' => '0'], ['sku' => 'y', 'qty' => '3']], 5), 'sku') === ['y', 'x']);
check('danh sách rỗng', TGS_POS_Ajax_PO_Request::stock_first([], 5) === []);
exit($fail ? 1 : 0);
