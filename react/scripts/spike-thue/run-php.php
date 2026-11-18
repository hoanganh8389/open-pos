<?php
/*
 * Spike 1: chạy các dòng mẫu qua ĐÚNG code PHP đang chạy (không chép lại công thức):
 *   - TGS_POS_Money::from_pos  — POS cũ quy giá gồm thuế về số lưu sổ (tgs_pos)
 *   - TGS_Viettel_Invoice_Flow_Service::api_line_amounts — số gửi hoá đơn Viettel
 * Không cần WordPress: chỉ giả vài hàm WP mà hai lớp này gọi.
 *
 *   php run-php.php cases.json > php-results.json
 */
define('ABSPATH', __DIR__);
function apply_filters($tag, $value) { return $value; }

$plugins = realpath(__DIR__ . '/../../..');
require $plugins . '/tgs_pos/functions/class-tgs-pos-money.php';
require $plugins . '/tgs-viettel-invoice/includes/class-tgs-viettel-invoice-flow-service.php';

$cases = json_decode(file_get_contents($argv[1]), true);
$out = [];
foreach ($cases as $c) {
    $qty = (float) $c['qty'];
    $tax = (float) $c['taxRate'];
    $gross_before = $c['unitPrice'] * $qty;
    // Chiết khấu % ở POS cũ: % trên tiền hàng (discount_to_amount 'percent'), quy về gồm thuế để đưa vào from_pos.
    $disc_gross = $c['discountPercent'] !== null
        ? $gross_before * $c['discountPercent'] / 100
        : (float) $c['discount'];

    $legacy = TGS_POS_Money::from_pos($qty, $c['unitPrice'], $disc_gross, $tax);
    $line = $legacy['line'];
    $paid = (int) round($line['thanh_tien']);          // số khách trả (bill)
    $book_net = (int) round($line['tien_hang_sau_ck']); // tiền hàng sổ sách (so_sach_without)
    $book_tax = $paid - $book_net;

    // Hoá đơn: đơn giá sau CK trước thuế, neo vào số khách trả (build_issue_payload_from_filtered).
    $inv = TGS_Viettel_Invoice_Flow_Service::api_line_amounts($qty, $line['don_gia_gui_thue'], $paid, $tax);

    $out[] = [
        'id'        => $c['id'],
        'paid'      => $paid,
        'bookNet'   => $book_net,
        'bookTax'   => $book_tax,
        'invUnit'   => $inv['unit_price'],
        'invNet'    => $inv['without_tax'],
        'invTax'    => $inv['tax_amount'],
        'invGross'  => $inv['with_tax'],
    ];
}
echo json_encode($out);
