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
    /** Lý do giảm tay / quà tay / hạ quà: tối đa 200 ký tự (UTF-16 như JS) sau khi bỏ khoảng trắng hai đầu — như kế toán schema.ts. */
    const REASON_MAX = 200;
    const MANUAL_GIFT_PREFIX = 'tay:';

    // [2026-12-24 Võ Hoàng] G5 — câu báo theo mã luật, CÙNG bảng RULE_MESSAGES của pos-core (tests/golden-carts/cau-bao.json giữ khớp) (đóng góp)
    const MESSAGES = [
        'EMPTY_ORDER' => 'Đơn chưa có hàng.',
        'QTY_INVALID' => 'Số lượng không hợp lệ',
        'NOT_SELLABLE' => 'Mã không bán được ở cửa hàng',
        'TAX_NOT_DECLARED' => 'Mã chưa khai thuế suất',
        'UNIT_UNKNOWN' => 'Đơn vị tính không có trong danh mục',
        'NO_PRICE' => 'Mã chưa có giá bán',
        'PRICE_CHANGED' => 'Giá đã đổi — tải lại danh mục',
        'GIFT_WITHOUT_POLICY' => 'Quà không thuộc chương trình',
        'MANUAL_DISCOUNT' => 'Tài khoản này chưa được giảm tay / tặng quà ngoài chương trình khuyến mại — nhờ người có quyền, hoặc bỏ dòng đó',
        'MANUAL_REASON_REQUIRED' => 'Giảm tay / quà tay cần lý do',
        'MANUAL_REASON_TOO_LONG' => 'Lý do tối đa 200 ký tự',
        'GIFT_SHORT_REASON_REQUIRED' => 'Hạ quà dưới mức chương trình cần lý do',
        'DISCOUNT_INVALID' => 'Tiền giảm không hợp lệ',
        'PROMO_QTY_INVALID' => 'Số lượng khuyến mãi không hợp lệ',
        'TOTAL_MISMATCH' => 'Tổng tiền máy tính khác tổng cửa hàng tính lại — tải lại danh mục.',
        'BELOW_MIN_TOTAL' => 'Đơn dưới giá trị tối thiểu.',
        'PAYMENT_METHOD_NOT_ALLOWED' => 'Hình thức thu này chưa dùng được ở chế độ bán độc lập.',
        'CASH_INSUFFICIENT' => 'Tiền khách đưa chưa đủ.',
        'PAYMENT_MISMATCH' => 'Các phần thanh toán không khớp tổng đơn.',
        'DEBT_NOT_ALLOWED' => 'Cửa hàng chưa bật bán ghi nợ tại máy bán (BH17) — khách phải trả đủ.',
        'DEBT_MISMATCH' => 'Ghi nợ thì tiền khách trả + nợ phải bằng số phải trả.',
        'DEBT_NEED_CUSTOMER' => 'Ghi nợ phải có khách: nhập tên + SĐT người nợ.',
        'VOUCHER_NOT_AVAILABLE' => 'Voucher / đổi điểm tạm chưa dùng được ở chế độ bán độc lập.',
        'SHIP_COLLECT_NOT_ALLOWED' => 'Chưa thu hộ tiền ship ở chế độ bán độc lập.',
        'CODE_FROM_KETOAN' => 'Số phiếu của phần mềm kế toán không dùng ở đây.',
    ];

    /** Câu báo cho một lỗi luật (cùng cách ghép với pos-core ruleMessage). */
    public static function message($code, $sku = '')
    {
        $text = self::MESSAGES[$code] ?? 'Đơn không hợp lệ.';
        $sku = (string) $sku;
        if ($sku !== '' && substr($text, -1) !== '.') return $text . ': ' . $sku . '.';
        return substr($text, -1) === '.' ? $text : $text . '.';
    }

    /** Quà tay (như kế toán isManualGift): quà giftKey `tay:…`, không policyRef / promotionId. */
    public static function is_manual_gift(array $l)
    {
        return ($l['isGift'] ?? null) === true && isset($l['giftKey']) && is_string($l['giftKey']) && strpos($l['giftKey'], self::MANUAL_GIFT_PREFIX) === 0
            && !isset($l['policyRef']) && !isset($l['promotionId']);
    }

    /** Giảm tay (như kế toán isManualDiscount): dòng hàng có tiền / % giảm nhập tay > 0. */
    public static function is_manual_discount(array $l)
    {
        return ($l['isGift'] ?? null) !== true && isset($l['manualDiscount']) && is_array($l['manualDiscount'])
            && self::num($l['manualDiscount']['value'] ?? null) && $l['manualDiscount']['value'] > 0;
    }

    /** Lý do bỏ khoảng trắng hai đầu như String.prototype.trim của JS ('' = chưa có). */
    public static function reason_of($v)
    {
        if (!is_string($v)) return '';
        $ws = '[\t\n\x0B\f\r \x{00A0}\x{1680}\x{2000}-\x{200A}\x{2028}\x{2029}\x{202F}\x{205F}\x{3000}\x{FEFF}]';
        $t = preg_replace('/^' . $ws . '+|' . $ws . '+$/u', '', $v);
        return $t === null ? trim($v) : $t;
    }

    /** Độ dài chuỗi UTF-8 theo đơn vị UTF-16 (String.length của JS) — chạy được cả khi không có mbstring (php -n). */
    public static function js_length($s)
    {
        $s = (string) $s;
        $cp = preg_match_all('/./su', $s);
        if ($cp === false) return strlen($s);
        return $cp + (int) preg_match_all('/[\x{10000}-\x{10FFFF}]/u', $s);
    }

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
        // [2026-12-25 Võ Hoàng] G8: hình thức thu ngay khác tiền mặt (CK, thẻ) + hình thức QR chờ tiền — như pos-core payMethods / qrMethods (đóng góp)
        $pay_methods = array_values(array_filter((array) ($ctx['payMethods'] ?? []), 'is_string'));
        $qr_methods = array_values(array_filter((array) ($ctx['qrMethods'] ?? []), 'is_string'));
        $min_total = self::num($ctx['minTotal'] ?? 0) ? $ctx['minTotal'] : 0;
        $allow_debt = !empty($ctx['allowDebt']); // [2026-12-25 Võ Hoàng] G8: công tắc BH17 sellOnCredit đã kéo về (đóng góp)

        $lines = isset($draft['lines']) && is_array($draft['lines']) && array_values($draft['lines']) === $draft['lines'] ? $draft['lines'] : [];
        if (!$lines || count($lines) > self::MAX_LINES) $add('EMPTY_ORDER');
        if (isset($draft['reservedCode']) && is_string($draft['reservedCode']) && preg_match(self::KETOAN_CODE_PATTERN, strtoupper(trim($draft['reservedCode'])))) $add('CODE_FROM_KETOAN');
        if (isset($draft['loyalty']) && is_array($draft['loyalty']) && isset($draft['loyalty']['redeem']) && is_array($draft['loyalty']['redeem']) && count($draft['loyalty']['redeem']) > 0) $add('VOUCHER_NOT_AVAILABLE');
        if (isset($draft['shipCollect']) && is_array($draft['shipCollect']) && self::num($draft['shipCollect']['amount'] ?? null) && $draft['shipCollect']['amount'] > 0) $add('SHIP_COLLECT_NOT_ALLOWED');
        // Hạ quà chương trình dưới mức: bắt lý do, KHÔNG cần quyền (NT-BH-087 C6, chốt 04/12).
        $ents = isset($draft['giftEntitlements']) && is_array($draft['giftEntitlements']) && array_values($draft['giftEntitlements']) === $draft['giftEntitlements'] ? $draft['giftEntitlements'] : [];
        foreach ($ents as $g) {
            if (!is_array($g) || !self::num($g['given'] ?? null) || !self::num($g['entitled'] ?? null) || $g['given'] >= $g['entitled']) continue;
            $r = self::reason_of($g['reason'] ?? null);
            $sku = isset($g['sku']) && is_string($g['sku']) ? $g['sku'] : '';
            if ($r === '') $issues[] = ['code' => 'GIFT_SHORT_REASON_REQUIRED', 'sku' => $sku];
            elseif (self::js_length($r) > self::REASON_MAX) $issues[] = ['code' => 'MANUAL_REASON_TOO_LONG', 'sku' => $sku];
        }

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
            $manual_gift = self::is_manual_gift($l);
            $has_manual = $manual_gift || self::is_manual_discount($l);
            if ($has_manual && !$allow_manual) $add('MANUAL_DISCOUNT', $l);
            if ($has_manual && self::reason_of($l['manualReason'] ?? null) === '') $add('MANUAL_REASON_REQUIRED', $l);
            if (self::js_length(self::reason_of($l['manualReason'] ?? null)) > self::REASON_MAX) $add('MANUAL_REASON_TOO_LONG', $l);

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
        $qr_amount = 0;
        $qr_parts = [];
        $p = isset($draft['payment']) && is_array($draft['payment']) ? $draft['payment'] : [];
        $mode = $p['mode'] ?? null;
        // G8: ghi nợ (như kế toán order.ts: POS_DEBT_OFF / POS_DEBT_MISMATCH / POS_DEBT_NEED_CUSTOMER).
        $raw_debt = $mode === 'cash' || $mode === 'split' ? ($p['debt'] ?? 0) : 0;
        $debt = 0;
        if (!self::is_zero($raw_debt)) {
            if (!$allow_debt) $add('DEBT_NOT_ALLOWED');
            elseif (!self::num($raw_debt) || $raw_debt < 0 || $raw_debt > $total) $add('DEBT_MISMATCH');
            else {
                $debt = $raw_debt;
                if (($draft['debtorReady'] ?? null) !== true) $add('DEBT_NEED_CUSTOMER');
            }
        }
        if ($mode === 'cash') {
            if (!$cash_methods) $add('PAYMENT_METHOD_NOT_ALLOWED');
            $pay = $total - $debt;
            $given = $p['cashGiven'] ?? null;
            if (!self::num($given) || $given < $pay) $add('CASH_INSUFFICIENT');
            elseif ($debt > 0 && (float) $given !== (float) $pay) $add('DEBT_MISMATCH');
            else $change = $given - $pay;
        } elseif ($mode === 'split') {
            $parts = isset($p['parts']) && is_array($p['parts']) && array_values($p['parts']) === $p['parts'] ? $p['parts'] : [];
            $seen = [];
            $sum = 0;
            $bad = false;
            foreach ($parts as $part) {
                $method = is_array($part) ? ($part['method'] ?? null) : null;
                $amount = is_array($part) ? ($part['amount'] ?? null) : null;
                $is_qr = in_array($method, $qr_methods, true);
                if (!in_array($method, $cash_methods, true) && !in_array($method, $pay_methods, true) && !$is_qr) $add('PAYMENT_METHOD_NOT_ALLOWED');
                $key = is_scalar($method) ? 's:' . $method : 'x';
                if (isset($seen[$key]) || !self::num($amount) || $amount <= 0) $bad = true;
                $seen[$key] = true;
                $sum += self::num($amount) ? $amount : 0;
                if ($is_qr && self::num($amount) && $amount > 0) $qr_parts[] = ['method' => $method, 'amount' => $amount];
            }
            if ($bad || !$parts || (float) ($sum + $debt) !== (float) $total) $add('PAYMENT_MISMATCH');
            foreach ($qr_parts as $x) $qr_amount += $x['amount'];
        } elseif ($mode === 'qr' && $qr_methods) {
            // G8: trả hết bằng QR (như kế toán: hình thức QR đầu danh mục, đơn chờ trả tiền).
            $qr_amount = $total;
            $qr_parts = $total > 0 ? [['method' => $qr_methods[0], 'amount' => $total]] : [];
        } else {
            // Hình thức khác (đổi điểm, công nợ trả sau…): chưa có ở chế độ local.
            $add('PAYMENT_METHOD_NOT_ALLOWED');
        }

        $issues = self::dedupe($issues);
        return ['ok' => !$issues, 'issues' => $issues, 'lines' => $out_lines, 'subtotal' => $subtotal, 'taxTotal' => $tax_total, 'total' => $total, 'change' => $change, 'qrAmount' => $qr_amount, 'qrParts' => $qr_parts, 'debt' => $debt];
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

    /** G8: khách đủ để ghi nợ (= debtorReady của pos-core): tên bỏ khoảng trắng không rỗng và có SĐT. */
    public static function debtor_ready($name, $phone)
    {
        return is_string($name) && trim($name) !== '' && is_string($phone) && $phone !== '';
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
            $k = $i['code'] . '|' . (isset($i['lineId']) && is_scalar($i['lineId']) ? (string) $i['lineId'] : '') . '|' . (isset($i['sku']) && is_scalar($i['sku']) ? (string) $i['sku'] : '');
            if (isset($seen[$k])) continue;
            $seen[$k] = true;
            $out[] = $i;
        }
        return $out;
    }
}
