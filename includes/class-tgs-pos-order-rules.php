<?php
// [2026-12-24 Võ Hoàng] G5 — luật kiểm đơn bản PHP, chép từ pos-core TS (react/packages/pos-core/src/orderRules.ts) (đóng góp)
/**
 * LUẬT KIỂM ĐƠN Ở WORDPRESS (kế hoạch KE-HOACH-DOC-LAP-KE-TOAN §4.4, chốt Q8; ADR G0 §2 ý 5).
 *
 * Bản chép 1-1 của checkOrderDraft() trong pos-core TS. Shop ở chế độ nguồn `local` (tgs_pos_source_mode): WP chạy luật này trên MỌI
 * đơn máy bán gửi lên, KHÔNG tin số máy tính (giá, thuế, tổng, tiền thối). Hai bản phải ra cùng kết quả trên bộ giỏ mẫu
 * tests/golden-carts/gio-mau.json (tests/test-gio-mau.php, GATE-8): lệch 1 đồng hoặc khác 1 mã lỗi là đỏ.
 *
 * Hàm thuần: không đọc CSDL, không gọi WP. Danh mục, quyền giảm tay, hình thức thu đi vào qua $ctx (lớp ghi đơn dựng từ bảng của shop).
 * Làm tròn tiền theo Math.round của JS (nửa lên), KHÔNG dùng round() của PHP (PHP làm tròn trước tới 15 chữ số, có số lệch 1 đồng).
 */

if (!defined('ABSPATH')) {
    exit;
}

final class TGS_POS_Order_Rules
{
    const MAX_LINES = 200;
    const MAX_QTY = 100000;
    /** Số phiếu kế toán (BH10 BH + yyMM + 6 số, BH11 TL…): đường POS không nhận (ADR G0 §5). */
    const KETOAN_CODE_PATTERN = '/^(BH|TL)\d{10}$/';

    /**
     * @param array $draft phần OrderDraft: lines, payment, clientTotal, reservedCode?, shipCollect?, loyalty?
     * @param array $ctx   catalog [sku => [sku, taxRate|null, sellable, units => [[unit, ratio, price|null]]]], allowManual, cashMethods, minTotal
     * @return array{ok:bool, issues:array, lines:array, subtotal:float|int, taxTotal:float|int, total:float|int, change:float|int}
     */
    public static function check(array $draft, array $ctx)
    {
        $issues = [];
        $add = static function ($code, $line = null) use (&$issues) {
            $issues[] = is_array($line) ? ['code' => $code, 'lineId' => $line['lineId'] ?? null, 'sku' => $line['sku'] ?? null] : ['code' => $code];
        };
        $out_lines = [];
        $catalog = is_array($ctx['catalog'] ?? null) ? $ctx['catalog'] : [];
        $allow_manual = !empty($ctx['allowManual']);
        $cash_methods = array_values(array_filter((array) ($ctx['cashMethods'] ?? []), 'is_string'));
        $min_total = self::num($ctx['minTotal'] ?? 0) ? $ctx['minTotal'] : 0;

        $lines = isset($draft['lines']) && is_array($draft['lines']) && array_values($draft['lines']) === $draft['lines'] ? $draft['lines'] : [];
        if (!$lines || count($lines) > self::MAX_LINES) $add('EMPTY_ORDER');
        if (isset($draft['reservedCode']) && is_string($draft['reservedCode']) && preg_match(self::KETOAN_CODE_PATTERN, strtoupper(trim($draft['reservedCode'])))) $add('CODE_FROM_KETOAN');
        if (isset($draft['loyalty']) && is_array($draft['loyalty']) && isset($draft['loyalty']['redeem']) && is_array($draft['loyalty']['redeem']) && count($draft['loyalty']['redeem']) > 0) $add('VOUCHER_NOT_AVAILABLE');
        if (isset($draft['shipCollect']) && is_array($draft['shipCollect']) && self::num($draft['shipCollect']['amount'] ?? null) && $draft['shipCollect']['amount'] > 0) $add('SHIP_COLLECT_NOT_ALLOWED');

        foreach (array_slice($lines, 0, self::MAX_LINES) as $l) {
            if (!is_array($l)) {
                $add('QTY_INVALID', []);
                continue;
            }
            $qty = $l['unitQty'] ?? null;
            if (!self::num($qty) || $qty <= 0 || $qty > self::MAX_QTY) {
                $add('QTY_INVALID', $l);
                continue;
            }
            $sku = $l['sku'] ?? null;
            $item = is_string($sku) && isset($catalog[$sku]) && is_array($catalog[$sku]) ? $catalog[$sku] : null;
            if (!$item || empty($item['sellable'])) {
                $add('NOT_SELLABLE', $l);
                continue;
            }
            $unit = null;
            $want = self::unit_key(isset($l['unitName']) && is_scalar($l['unitName']) ? (string) $l['unitName'] : '');
            foreach ((array) ($item['units'] ?? []) as $u) {
                if (is_array($u) && self::unit_key((string) ($u['unit'] ?? '')) === $want) {
                    $unit = $u;
                    break;
                }
            }
            if (!$unit || !self::num($unit['ratio'] ?? null) || $unit['ratio'] <= 0) {
                $add('UNIT_UNKNOWN', $l);
                continue;
            }
            $gift = ($l['isGift'] ?? null) === true;
            $manual_gift = $gift && isset($l['giftKey']) && is_string($l['giftKey']) && strpos($l['giftKey'], 'tay:') === 0;
            $has_manual = isset($l['manualDiscount']) || $manual_gift;
            if ($has_manual && !$allow_manual) $add('MANUAL_DISCOUNT', $l);
            if ($has_manual && !(isset($l['manualReason']) && is_string($l['manualReason']) && trim($l['manualReason']) !== '')) $add('MANUAL_REASON_REQUIRED', $l);

            $tax_rate = array_key_exists('taxRate', $item) ? $item['taxRate'] : null;
            if ($gift) {
                $via_policy = self::policy_line($l['policyRef'] ?? null, 'gift');
                $via_promotion = self::num($l['promotionId'] ?? null) && $l['promotionId'] > 0;
                if (!$manual_gift && !$via_policy && !$via_promotion) $add('GIFT_WITHOUT_POLICY', $l);
                if (isset($l['manualDiscount']) || !self::is_zero($l['promoDiscount'] ?? 0)) $add('DISCOUNT_INVALID', $l);
                $out_lines[] = ['lineId' => $l['lineId'] ?? null, 'sku' => $sku, 'unitRatio' => $unit['ratio'], 'unitPrice' => 0, 'taxRate' => $tax_rate ?? 0,
                    'gross' => 0, 'net' => 0, 'tax' => 0, 'discount' => 0];
                continue;
            }

            if ($tax_rate === null) {
                $add('TAX_NOT_DECLARED', $l);
                continue;
            }
            $price = $unit['price'] ?? null;
            if ($price === null || !self::num($price) || $price <= 0) {
                $add('NO_PRICE', $l);
                continue;
            }
            $client = $l['clientUnitPrice'] ?? null;
            if (!self::num($client) || (float) $client !== (float) $price) $add('PRICE_CHANGED', $l);

            $promo = $l['promoDiscount'] ?? 0;
            $full_gross = self::js_round($price * $qty);
            $discount = null;
            if (isset($l['manualDiscount'])) {
                $d = is_array($l['manualDiscount']) ? $l['manualDiscount'] : [];
                $kind = $d['kind'] ?? null;
                $value = $d['value'] ?? null;
                $bad = !self::num($value) || $value < 0 || ($kind === 'percent' ? $value > 100 : $value > $full_gross);
                if ($bad || !self::is_zero($promo)) $add('DISCOUNT_INVALID', $l);
                if (!$bad) $discount = ['kind' => $kind === 'amount' ? 'amount' : 'percent', 'value' => $value];
            } elseif (!self::is_zero($promo)) {
                if (!self::num($promo) || $promo < 0 || $promo > $full_gross || !self::policy_line($l['policyRef'] ?? null, 'discount')) $add('DISCOUNT_INVALID', $l);
                else $discount = ['kind' => 'amount', 'value' => $promo];
            }
            if (isset($l['promoQty']) && (!self::num($l['promoQty']) || $l['promoQty'] < 0 || $l['promoQty'] > $qty * $unit['ratio'])) $add('PROMO_QTY_INVALID', $l);

            $m = self::money($price, $qty, $discount, $tax_rate);
            $out_lines[] = ['lineId' => $l['lineId'] ?? null, 'sku' => $sku, 'unitRatio' => $unit['ratio'], 'unitPrice' => $price, 'taxRate' => $tax_rate,
                'gross' => $m['gross'], 'net' => $m['net'], 'tax' => $m['tax'], 'discount' => $full_gross - $m['gross']];
        }

        $subtotal = 0;
        $tax_total = 0;
        foreach ($out_lines as $x) {
            $subtotal += $x['net'];
            $tax_total += $x['tax'];
        }
        $total = $subtotal + $tax_total;

        $client_total = $draft['clientTotal'] ?? null;
        if (!self::num($client_total) || (float) $client_total !== (float) $total) $add('TOTAL_MISMATCH');
        if ($min_total > 0 && $total < $min_total) $add('BELOW_MIN_TOTAL');

        $change = 0;
        $p = isset($draft['payment']) && is_array($draft['payment']) ? $draft['payment'] : [];
        $mode = $p['mode'] ?? null;
        if ($mode === 'cash') {
            if (!$cash_methods) $add('PAYMENT_METHOD_NOT_ALLOWED');
            if (!self::is_zero($p['debt'] ?? 0)) $add('DEBT_NOT_ALLOWED');
            $given = $p['cashGiven'] ?? null;
            if (!self::num($given) || $given < $total) $add('CASH_INSUFFICIENT');
            else $change = $given - $total;
        } elseif ($mode === 'split') {
            if (!self::is_zero($p['debt'] ?? 0)) $add('DEBT_NOT_ALLOWED');
            $parts = isset($p['parts']) && is_array($p['parts']) && array_values($p['parts']) === $p['parts'] ? $p['parts'] : [];
            $seen = [];
            $sum = 0;
            $bad = false;
            foreach ($parts as $part) {
                $method = is_array($part) ? ($part['method'] ?? null) : null;
                $amount = is_array($part) ? ($part['amount'] ?? null) : null;
                if (!in_array($method, $cash_methods, true)) $add('PAYMENT_METHOD_NOT_ALLOWED');
                $key = is_scalar($method) ? 's:' . $method : 'x';
                if (isset($seen[$key]) || !self::num($amount) || $amount <= 0) $bad = true;
                $seen[$key] = true;
                $sum += self::num($amount) ? $amount : 0;
            }
            if ($bad || !$parts || (float) $sum !== (float) $total) $add('PAYMENT_MISMATCH');
        } else {
            // QR, ghi nợ: chưa có ở chế độ local (QR / chuyển khoản là G8; luật TGS không nợ).
            $add('PAYMENT_METHOD_NOT_ALLOWED');
        }

        $issues = self::dedupe($issues);
        return ['ok' => !$issues, 'issues' => $issues, 'lines' => $out_lines, 'subtotal' => $subtotal, 'taxTotal' => $tax_total, 'total' => $total, 'change' => $change];
    }

    /** Math.round của JS cho số hữu hạn: nửa làm tròn lên (về +∞), không "làm tròn trước" như round() của PHP. */
    public static function js_round($x)
    {
        $f = floor($x);
        return ($x - $f >= 0.5) ? $f + 1 : $f;
    }

    /** Tiền dòng như pos-core lineAmounts: thành tiền sau giảm làm tròn, tiền chưa thuế tách từ số CHƯA làm tròn. */
    public static function money($price, $qty, $discount, $tax_rate)
    {
        $gross_full = self::js_round($price * $qty);
        $exact = $gross_full;
        if (is_array($discount)) {
            $d = $discount['kind'] === 'amount' ? $discount['value'] : ($gross_full * $discount['value']) / 100;
            $exact = $gross_full - min(max($d, 0), $gross_full);
        }
        $gross = self::js_round($exact);
        $net = self::js_round($exact / (1 + $tax_rate / 100));
        return ['gross' => $gross, 'net' => $net, 'tax' => $gross - $net];
    }

    /** Tên ĐVT so không phân biệt hoa thường, bỏ khoảng trắng hai đầu (units.ts unitKey). */
    public static function unit_key($unit)
    {
        $t = trim((string) $unit);
        if (function_exists('mb_strtolower')) return mb_strtolower($t, 'UTF-8');
        // Không có mbstring (php -n ở GATE-8): chữ hoa tiếng Việt → thường bằng bảng, rồi ASCII.
        return strtolower(strtr($t, self::VI_LOWER));
    }

    /** Chữ hoa có dấu tiếng Việt → chữ thường (cùng kết quả toLowerCase của JS cho tên ĐVT). */
    const VI_LOWER = ['À' => 'à', 'Á' => 'á', 'Ả' => 'ả', 'Ã' => 'ã', 'Ạ' => 'ạ', 'Ă' => 'ă', 'Ằ' => 'ằ', 'Ắ' => 'ắ', 'Ẳ' => 'ẳ', 'Ẵ' => 'ẵ', 'Ặ' => 'ặ', 'Â' => 'â', 'Ầ' => 'ầ', 'Ấ' => 'ấ', 'Ẩ' => 'ẩ', 'Ẫ' => 'ẫ', 'Ậ' => 'ậ', 'Đ' => 'đ', 'È' => 'è', 'É' => 'é', 'Ẻ' => 'ẻ', 'Ẽ' => 'ẽ', 'Ẹ' => 'ẹ', 'Ê' => 'ê', 'Ề' => 'ề', 'Ế' => 'ế', 'Ể' => 'ể', 'Ễ' => 'ễ', 'Ệ' => 'ệ', 'Ì' => 'ì', 'Í' => 'í', 'Ỉ' => 'ỉ', 'Ĩ' => 'ĩ', 'Ị' => 'ị', 'Ò' => 'ò', 'Ó' => 'ó', 'Ỏ' => 'ỏ', 'Õ' => 'õ', 'Ọ' => 'ọ', 'Ô' => 'ô', 'Ồ' => 'ồ', 'Ố' => 'ố', 'Ổ' => 'ổ', 'Ỗ' => 'ỗ', 'Ộ' => 'ộ', 'Ơ' => 'ơ', 'Ờ' => 'ờ', 'Ớ' => 'ớ', 'Ở' => 'ở', 'Ỡ' => 'ỡ', 'Ợ' => 'ợ', 'Ù' => 'ù', 'Ú' => 'ú', 'Ủ' => 'ủ', 'Ũ' => 'ũ', 'Ụ' => 'ụ', 'Ư' => 'ư', 'Ừ' => 'ừ', 'Ứ' => 'ứ', 'Ử' => 'ử', 'Ữ' => 'ữ', 'Ự' => 'ự', 'Ỳ' => 'ỳ', 'Ý' => 'ý', 'Ỷ' => 'ỷ', 'Ỹ' => 'ỹ', 'Ỵ' => 'ỵ'];

    private static function num($v)
    {
        return (is_int($v) || is_float($v)) && is_finite((float) $v);
    }

    private static function is_zero($v)
    {
        return (is_int($v) || is_float($v)) && $v == 0;
    }

    private static function policy_line($ref, $kind)
    {
        return is_array($ref) && ($ref['line'] ?? null) === $kind && isset($ref['key']) && is_string($ref['key']) && trim($ref['key']) !== '';
    }

    private static function dedupe(array $issues)
    {
        $seen = [];
        $out = [];
        foreach ($issues as $i) {
            $k = $i['code'] . '|' . (isset($i['lineId']) && is_scalar($i['lineId']) ? (string) $i['lineId'] : '');
            if (isset($seen[$k])) continue;
            $seen[$k] = true;
            $out[] = $i;
        }
        return $out;
    }
}
