<?php
// [2026-12-30 Võ Hoàng] G7 — bill Z của đơn shop nguồn `local`: bản PHP của pos-core billZ.ts (luật module pos kế toán) (đóng góp)
/**
 * BILL Z CỦA ĐƠN GHI GỐC Ở WP (shop nguồn `local`) — chép đúng luật module pos kế toán (open-ketoan origin/dev):
 *  - gift-check.ts: zGiftKeysOf, retagZ (NT-BH-121), khongVatCuaChinhSach + ganKhongVatHang (NT-BH-127 — chốt 16/12/2026 bỏ công tắc BH17,
 *    ô Xuất VAT ở BH18 quyết định ở mọi kênh: quà bỏ tích luôn sang bill Z, hàng bỏ tích không lên hoá đơn).
 *  - order.ts: dongLenHoaDon (cờ sendTax của dòng), isBillZLine, luật "bill Z chỉ quà 0đ" theo cài đặt BH17 billZMode và "quà Z phải kèm hàng
 *    mua" (NT-BH-019), splitBillZ (chỉ tách khi các dòng không lên hoá đơn cộng lại 0đ; mã bill Z = mã đơn + "Z").
 * Bản TS: react/packages/pos-core/src/billZ.ts. Đối chiếu: tests/test-z-mau.php trên tests/golden-carts/z-mau.json — lệch 1 cờ là đỏ.
 * Hàm thuần: không CSDL, không WordPress.
 */

if (!defined('ABSPATH')) {
    exit;
}

final class TGS_POS_Bill_Z
{
    const MODE_GIFT_ONLY = 'gift_only';
    const MODE_ANY = 'any';
    /** Chế độ bill Z (BH17 "bill Z nhận gì") cầu nối kéo về (GET /m/pos/bill-z-mode); chưa kéo bao giờ = gift_only (mặc định của kế toán). */
    const MODE_OPTION = 'tgs_pos_bill_z_mode';

    /** Truthy như JavaScript (false, null, 0, '', NAN là sai; mảng rỗng là đúng). */
    public static function truthy($v)
    {
        if ($v === null || $v === false || $v === '' || $v === 0) return false;
        if (is_float($v)) return $v != 0.0 && !is_nan($v);
        return true;
    }

    private static function skus($x)
    {
        if (!is_array($x)) return [];
        $out = [];
        foreach ($x as $s) {
            if (!is_scalar($s)) continue;
            $t = trim(is_bool($s) ? ($s ? 'true' : 'false') : (string) $s);
            if ($t !== '') $out[] = $t;
        }
        return $out;
    }

    /** khongVatCuaChinhSach: ['qua' => noVatGifts + zGifts cũ, 'hang' => noVatItems] (bỏ trùng, giữ thứ tự). */
    public static function no_vat_of_params($params)
    {
        $p = is_object($params) ? json_decode((string) json_encode($params), true) : $params;
        $p = is_array($p) ? $p : [];
        return [
            'qua' => array_values(array_unique(array_merge(self::skus($p['noVatGifts'] ?? null), self::skus($p['zGifts'] ?? null)))),
            'hang' => array_values(array_unique(self::skus($p['noVatItems'] ?? null))),
        ];
    }

    /** zGiftKeysOf: khoá "<chương trình>|<mã quà>" của quà bỏ tích Xuất VAT (xuatVat false / z), sắp xếp. */
    public static function z_gift_keys_of(array $gifts)
    {
        $out = [];
        foreach ($gifts as $g) {
            $g = is_object($g) ? json_decode((string) json_encode($g), true) : $g;
            if (!is_array($g)) continue;
            if ((array_key_exists('xuatVat', $g) && $g['xuatVat'] === false) || self::truthy($g['z'] ?? null)) $out[(string) $g['policyRef']['key'] . '|' . (string) $g['sku']] = true;
        }
        $keys = array_map('strval', array_keys($out));
        sort($keys, SORT_STRING);
        return $keys;
    }

    private static function starts($s, $p)
    {
        return is_string($s) && strpos($s, $p) === 0;
    }

    /** retagZ: chỉ THÊM cờ zBill cho quà theo chương trình có trong $z_keys; không đụng quà tay / quà đổi điểm. @return array{lines: array, changed: bool} */
    public static function retag(array $lines, $z_keys)
    {
        if (!is_array($z_keys) || !$z_keys) return ['lines' => array_values($lines), 'changed' => false];
        $set = array_fill_keys(array_map('strval', $z_keys), true);
        $changed = false;
        $out = [];
        foreach ($lines as $l) {
            $ref = $l['policyRef'] ?? null;
            $gk = $l['giftKey'] ?? null;
            if (self::truthy($l['zBill'] ?? null) || !self::truthy($l['isGift'] ?? null) || !is_array($ref) || self::starts($gk, 'tay:') || self::starts($gk, 'lp:')
                || !isset($set[(string) ($ref['key'] ?? '') . '|' . (string) $l['sku']])) {
                $out[] = $l;
                continue;
            }
            $changed = true;
            $l['zBill'] = true;
            $out[] = $l;
        }
        return ['lines' => $out, 'changed' => $changed];
    }

    /** ganKhongVatHang: bỏ ô xuatVat máy gửi; dòng hàng bỏ tích theo chương trình → xuatVat false. @return array{lines: array, changed: bool} */
    public static function tag_no_vat_items(array $lines, array $policies, array $order_keys)
    {
        $changed = false;
        $out = [];
        foreach ($lines as $l) {
            if (array_key_exists('xuatVat', $l)) {
                if ($l['xuatVat'] !== null) $changed = true; // JSON không có undefined: null coi như vắng
                unset($l['xuatVat']);
            }
            $key = $l['policyRef']['key'] ?? null;
            $keys = self::truthy($key) ? [(string) $key] : array_map('strval', $order_keys);
            $off = false;
            if (!self::truthy($l['isGift'] ?? null)) {
                foreach ($keys as $k) {
                    if (isset($policies[$k]) && in_array((string) $l['sku'], (array) ($policies[$k]['hang'] ?? []), true)) { $off = true; break; }
                }
            }
            if ($off) {
                $changed = true;
                $l['xuatVat'] = false;
            }
            $out[] = $l;
        }
        return ['lines' => $out, 'changed' => $changed];
    }

    /** dongLenHoaDon: mặt hàng gửi thuế + khai thuế, dòng không bill Z, không bỏ tích Xuất VAT. */
    public static function line_send_tax(array $item, array $l)
    {
        return !empty($item['sendTax']) && (!array_key_exists('declareTax', $item) || $item['declareTax'] !== false)
            && !self::truthy($l['zBill'] ?? null) && !(array_key_exists('xuatVat', $l) && $l['xuatVat'] === false);
    }

    private static function is_z_line(array $p)
    {
        return (empty($p['item']['sendTax']) || self::truthy($p['line']['zBill'] ?? null)) && (float) $p['gross'] == 0.0;
    }

    public static function message_only_gift($sku, $gift)
    {
        return 'Bill Z chỉ được tặng quà 0đ — dòng ' . $sku . ' ' . ($gift ? 'còn thu tiền' : 'không phải quà');
    }

    const MESSAGE_NEED_MAIN = 'Tặng quà Z phải đi kèm hàng mua ở bill chính — thêm hàng khách mua trước khi tặng quà Z';

    /**
     * Luật bill Z trong computeOrder của kế toán. $priced: [['line' => dòng nháp, 'item' => ['sendTax', 'declareTax'?], 'gross', 'net']].
     * @return array|null ['code' => BILLZ_ONLY_GIFT|BILLZ_NEED_MAIN, 'lineId'?, 'message']
     */
    public static function problem(array $priced, $mode, $offline = false)
    {
        if ($offline) return null;
        foreach ($priced as $p) {
            $l = $p['line'];
            if (!self::truthy($l['zBill'] ?? null) || $mode === self::MODE_ANY) continue;
            $gift = self::truthy($l['isGift'] ?? null) || (($l['policyRef']['line'] ?? null) === 'gift') || self::truthy($l['giftKey'] ?? null);
            if (!$gift || (float) $p['gross'] != 0.0) return ['code' => 'BILLZ_ONLY_GIFT', 'lineId' => (string) $l['lineId'], 'message' => self::message_only_gift((string) $l['sku'], $gift)];
        }
        $has_z = false;
        $has_main = false;
        foreach ($priced as $p) {
            if (self::is_z_line($p)) $has_z = true;
            elseif ((float) $p['net'] > 0) $has_main = true;
        }
        if ($has_z && !$has_main) return ['code' => 'BILLZ_NEED_MAIN', 'message' => self::MESSAGE_NEED_MAIN];
        return null;
    }

    /** splitBillZ: dòng có sendTax / amount / taxAmount → ['main' => [...], 'z' => [...]]. */
    public static function split(array $lines)
    {
        $z = [];
        $sum = 0.0;
        foreach ($lines as $l) {
            if (empty($l['sendTax'])) { $z[] = $l; $sum += (float) $l['amount'] + (float) $l['taxAmount']; }
        }
        if (!$z || $sum != 0.0) return ['main' => array_values($lines), 'z' => []];
        return ['main' => array_values(array_filter($lines, static function ($l) { return !empty($l['sendTax']); })), 'z' => $z];
    }

    private static function item_of(array $l)
    {
        $item = ['sendTax' => !empty($l['itemSendTax'])];
        if (array_key_exists('itemDeclareTax', $l) && $l['itemDeclareTax'] === false) $item['declareTax'] = false;
        return $item;
    }

    /**
     * Cả bước bill Z (applyBillZ của pos-core). $in: lines (dòng nháp + itemSendTax, itemDeclareTax?, gross, net, tax), zKeys (mảng | null),
     * policies (mã → ['qua', 'hang']), orderKeys, billZMode, offline?.
     * @return array ['ok' => false, 'problem' => …] | ['ok' => true, 'lines' => [[lineId, zBill, xuatVat, sendTax]], 'main' => [lineId], 'z' => [lineId], 'tagged' => dòng nháp đã gắn]
     */
    public static function apply(array $in)
    {
        $mode = ($in['billZMode'] ?? '') === self::MODE_ANY ? self::MODE_ANY : self::MODE_GIFT_ONLY;
        $offline = !empty($in['offline']);
        $priced = static function (array $ls) {
            return array_map(static function ($l) { return ['line' => $l, 'item' => self::item_of($l), 'gross' => $l['gross'], 'net' => $l['net']]; }, $ls);
        };
        $lines = array_values((array) $in['lines']);
        $p = self::problem($priced($lines), $mode, $offline);
        if ($p) return ['ok' => false, 'problem' => $p];
        $z = self::retag($lines, $in['zKeys'] ?? null);
        $kv = self::tag_no_vat_items($z['lines'], (array) ($in['policies'] ?? []), (array) ($in['orderKeys'] ?? []));
        $p = self::problem($priced($kv['lines']), $mode, $offline);
        if ($p) return ['ok' => false, 'problem' => $p];
        $out = [];
        foreach ($kv['lines'] as $l) {
            $out[] = ['lineId' => (string) $l['lineId'], 'zBill' => self::truthy($l['zBill'] ?? null), 'xuatVat' => !(array_key_exists('xuatVat', $l) && $l['xuatVat'] === false),
                'sendTax' => self::line_send_tax(self::item_of($l), $l), 'amount' => $l['net'], 'taxAmount' => $l['tax']];
        }
        $split = self::split($out);
        $ids = static function ($ls) { return array_map(static function ($l) { return $l['lineId']; }, $ls); };
        return [
            'ok' => true,
            'lines' => array_map(static function ($l) { return ['lineId' => $l['lineId'], 'zBill' => $l['zBill'], 'xuatVat' => $l['xuatVat'], 'sendTax' => $l['sendTax']]; }, $out),
            'main' => $ids($split['main']), 'z' => $ids($split['z']), 'tagged' => $kv['lines'],
        ];
    }

    /** Chế độ bill Z đã kéo về (mạng); chưa kéo / giá trị lạ = gift_only. */
    public static function mode()
    {
        $v = function_exists('get_site_option') ? get_site_option(self::MODE_OPTION, '') : '';
        return $v === self::MODE_ANY ? self::MODE_ANY : self::MODE_GIFT_ONLY;
    }

    /** Cầu nối ghi chế độ bill Z (GET /m/pos/bill-z-mode của kế toán). Giá trị khác 'gift_only' / 'any' → bỏ, trả false. */
    public static function store_mode($mode)
    {
        if ($mode !== self::MODE_ANY && $mode !== self::MODE_GIFT_ONLY) return false;
        if (get_site_option(self::MODE_OPTION, '') !== $mode) update_site_option(self::MODE_OPTION, $mode);
        return true;
    }
}

if (!function_exists('tgs_pos_store_bill_z_mode')) {
    /** Cầu nối gọi (function_exists) sau khi đọc GET /api/v1/m/pos/bill-z-mode. */
    function tgs_pos_store_bill_z_mode($mode)
    {
        return TGS_POS_Bill_Z::store_mode($mode);
    }
}
