<?php
// [2026-12-25 Võ Hoàng] G7 — luật khuyến mãi Core bản PHP: 12 khuôn Rule Contract + evaluatePolicies, chạy tại chỗ trên chương trình BH18 đã kéo về WP (đóng góp)
/**
 * CHÉP 1-1 từ react/packages/pos-core/src/promo-core (bản chép NGUYÊN VĂN Core bizcity-open-ketoan
 * apps/api/src/modules/system/rule-contracts @ 87b8bc1b2): types / sale-program / sale-promo-buy-x-get-y / sale-promo / sale-promo-v2 /
 * registry / evaluate. Chốt G7: chép luật Core (không dùng engine cũ của tgs_selling_policy).
 *
 * Không sửa luật ở đây. Core đổi → chép lại bản TS → sửa bản này cho khớp → chạy tests/test-km-mau.php (GATE-8): vectors của Core,
 * ca khuôn (tham số sai / thiếu / thừa) và ~1.000 giỏ BH18 phải ra ĐÚNG như TS (lệch 1 đồng, 1 mã, 1 chữ là đỏ).
 *
 *   parse($id, $params)               ≈ contract.params.safeParse (zod 4): ['ok' => bool, 'data' => mảng | null]
 *   evaluate / explain / treatment / window / publish_checks  ≈ các hàm của khuôn
 *   list_policies($defs, $q)          ≈ listLocalPolicies;  evaluate_policies($defs, $req, $opts) ≈ evaluateLocalPolicies
 *
 * Tham số thô nên giải mã bằng json_decode($s) (đối tượng = stdClass) để phân biệt {} với [] như zod; mảng PHP có khoá chữ cũng được
 * coi là đối tượng, mảng PHP danh sách (kể cả rỗng) là mảng JSON. Đầu vào evaluate (dòng, ngữ cảnh) nhận cả stdClass lẫn mảng.
 * Hàm thuần: không CSDL, không đồng hồ. Mọi phép làm khác JS (Math.round, `${n}`, toLocaleString, localeCompare, Date.parse) qua TGS_POS_Promo_Js.
 */

if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/class-tgs-pos-promo-js.php';

final class TGS_POS_Promo_Core
{
    const CONTRACTS = [
        'sale.promo.buy_x_get_y@1', 'sale.program.gift@1', 'sale.program.discount@1', 'sale.promo.tiered@1', 'sale.promo.order_discount@1',
        'sale.promo.order_gift@1', 'sale.promo.combo@1', 'sale.promo.cheapest_free@1', 'sale.promo.price_lines@2', 'sale.promo.buy_x_get_y@2',
        'sale.promo.order_gift@2', 'sale.promo.pool_combo@2',
    ];
    const EPS = 1e-9;
    const CUSTOMER_FIELDS = ['phone', 'name', 'address', 'taxCode', 'email', 'birthday'];

    /** @var array<string,array>|null */
    private static $schemas = null;

    // ── Tiện ích ────────────────────────────────────────────────────────────────────────────────────────────────────────

    /** stdClass → mảng kết hợp (đệ quy). */
    public static function to_array($v)
    {
        if (is_object($v)) $v = get_object_vars($v);
        if (is_array($v)) {
            foreach ($v as $k => $x) $v[$k] = self::to_array($x);
        }
        return $v;
    }

    private static function is_list(array $a)
    {
        $i = 0;
        foreach ($a as $k => $_) {
            if ($k !== $i++) return false;
        }
        return true;
    }

    /** Array.prototype.sort ổn định. */
    private static function stable_sort(array $a, callable $cmp)
    {
        $idx = [];
        foreach (array_values($a) as $i => $v) $idx[] = [$i, $v];
        usort($idx, static function ($x, $y) use ($cmp) {
            $c = $cmp($x[1], $y[1]);
            if ($c < 0) return -1;
            if ($c > 0) return 1;
            return $x[0] - $y[0];
        });
        return array_map(static function ($p) { return $p[1]; }, $idx);
    }

    private static function sum(array $list, callable $f)
    {
        $s = 0;
        foreach ($list as $x) $s = $s + $f($x);
        return $s;
    }

    private static function keys(array $lines)
    {
        $out = [];
        foreach ($lines as $l) $out[] = $l['lineKey'] ?? null;
        return $out;
    }

    /** [...new Set(list)] cho chuỗi. */
    private static function uniq(array $list)
    {
        $seen = [];
        $out = [];
        foreach ($list as $x) {
            $k = is_string($x) ? 's' . $x : json_encode($x);
            if (isset($seen[$k])) continue;
            $seen[$k] = true;
            $out[] = $x;
        }
        return $out;
    }

    private static function lk($l)
    {
        return 'k' . (string) ($l['lineKey'] ?? '');
    }

    // ── Khuôn tham số (zod 4) ───────────────────────────────────────────────────────────────────────────────────────────

    private static function s_str(array $o = [])
    {
        return ['t' => 'str'] + $o;
    }

    private static function s_num(array $o = [])
    {
        return ['t' => 'num'] + $o;
    }

    private static function s_arr(array $of, $min = null, $max = null, array $o = [])
    {
        return ['t' => 'arr', 'of' => $of, 'min' => $min, 'max' => $max] + $o;
    }

    private static function s_obj(array $shape, $strict = true, $refine = null, array $o = [])
    {
        return ['t' => 'obj', 'shape' => $shape, 'strict' => $strict, 'refine' => $refine] + $o;
    }

    private static function s_enum(array $vals, array $o = [])
    {
        return ['t' => 'enum', 'v' => $vals] + $o;
    }

    private static function opt(array $s)
    {
        $s['opt'] = true;
        return $s;
    }

    private static function nullish(array $s)
    {
        $s['opt'] = true;
        $s['nul'] = true;
        return $s;
    }

    private static function def(array $s, $v)
    {
        $s['hasdef'] = true;
        $s['def'] = $v;
        return $s;
    }

    private static function schemas()
    {
        if (self::$schemas !== null) return self::$schemas;
        $day = self::s_str(['re' => '/^\d{4}-\d{2}-\d{2}\z/']);
        $hhmm = self::s_str(['re' => '/^([01]\d|2[0-3]):[0-5]\d\z/']);
        $sku = self::s_str(['trim' => true, 'min' => 1, 'max' => 64]);
        $code = $sku;
        $money = self::s_num(['ge' => 0]);
        $pos = self::s_num(['gt' => 0]);
        $pct = self::s_num(['gt' => 0, 'le' => 100]);
        $item_id = self::s_str(['re' => '/^[0-9A-HJKMNP-TV-Z]{26}\z/']);

        // sale.promo.buy_x_get_y@1
        $target1 = self::s_obj(['sku' => $sku, 'itemId' => self::opt($item_id), 'qty' => $pos]);
        $bxgy1 = self::s_obj([
            'buy' => $target1, 'get' => $target1,
            'repeat' => self::def(['t' => 'bool'], true),
            'maxGiftQty' => self::opt($pos),
            'validFrom' => self::opt($day), 'validTo' => self::opt($day),
            'zGifts' => self::opt(self::s_arr($sku, null, 50)),
            'noVatGifts' => self::opt(self::s_arr($sku, null, 200)),
            'noVatItems' => self::opt(self::s_arr($sku, null, 200)),
        ]);

        // sale.program.* (z.object không strict: bỏ trường lạ)
        $pcommon = ['sku' => $sku, 'validFrom' => self::opt($day), 'validTo' => self::opt($day)];
        $pgift = self::s_obj($pcommon + [
            'buyQty' => self::def($pos, 1),
            'giftSku' => self::nullish($sku),
            'giftQty' => $pos,
            'repeat' => self::def(['t' => 'bool'], true),
            'maxGiftQty' => self::nullish($pos),
        ], false);
        $pdisc = self::s_obj($pcommon + [
            'discountPct' => self::nullish($pct),
            'discountAmount' => self::nullish($pos),
            'salePrice' => self::nullish($money),
        ], false, static function ($p) {
            $n = 0;
            foreach (['discountPct', 'discountAmount', 'salePrice'] as $k) if (isset($p[$k])) $n++;
            return $n === 1;
        });

        // khối chung @1 / @2
        $conditions = self::s_obj([
            'weekdays' => self::opt(self::s_arr(self::s_num(['int' => true, 'ge' => 1, 'le' => 7]), 1, 7)),
            'timeFrom' => self::opt($hhmm), 'timeTo' => self::opt($hhmm),
            'minOrderAmount' => self::opt($money),
            'couponCodes' => self::opt(self::s_arr($sku, 1, 500)),
            'birthdayMonth' => self::opt(['t' => 'bool']),
            'memberLevels' => self::opt(self::s_arr(self::s_str(['trim' => true, 'min' => 1, 'max' => 32]), 1, 50)),
            'birthdayScope' => self::opt(self::s_enum(['day', 'week', 'month'])),
            'orderTypes' => self::opt(self::s_arr(self::s_enum(['retail', 'wholesale', 'so']), 1, 3)),
            'channelKinds' => self::opt(self::s_arr(self::s_enum(['online', 'offline']), 1, 2)),
            'channels' => self::opt(self::s_arr(self::s_str(['trim' => true, 'min' => 1, 'max' => 32]), 1, 50)),
        ]);
        $account = self::s_str(['trim' => true, 're' => '/^[0-9A-Za-z]{3,20}\z/']);
        $accounts = self::s_obj(['discount' => self::opt($account), 'giftCogs' => self::opt($account)], true, static function ($a) {
            return TGS_POS_Promo_Js::truthy($a['discount'] ?? null) || TGS_POS_Promo_Js::truthy($a['giftCogs'] ?? null);
        });
        $common = [
            'validFrom' => self::opt($day), 'validTo' => self::opt($day),
            'priority' => self::def(self::s_num(['int' => true, 'ge' => -1000, 'le' => 1000]), 0),
            'exclusive' => self::def(['t' => 'bool'], false),
            'conditions' => self::opt($conditions),
            'legalCapPct' => self::def(self::s_num(['ge' => 0, 'le' => 100, 'nul' => true]), 50),
            'zGifts' => self::opt(self::s_arr($sku, null, 50)),
            'noVatGifts' => self::opt(self::s_arr($sku, null, 200)),
            'noVatItems' => self::opt(self::s_arr($sku, null, 200)),
            'requireCustomer' => self::opt(self::s_arr(self::s_enum(self::CUSTOMER_FIELDS), 1, count(self::CUSTOMER_FIELDS))),
            'accounts' => self::opt($accounts),
        ];

        $tiered = self::s_obj($common + [
            'skus' => self::s_arr($sku, 1, 500),
            'basis' => self::def(self::s_enum(['qty', 'amount']), 'qty'),
            'tiers' => self::s_arr(self::s_obj(['min' => $pos, 'pct' => self::nullish($pct), 'amountPerUnit' => self::nullish($pos), 'unitPrice' => self::nullish($money)]), 1, 20),
        ]);
        $odisc = self::s_obj($common + [
            'skus' => self::opt(self::s_arr($sku, null, 500)),
            'tiers' => self::s_arr(self::s_obj(['minOrder' => $money, 'pct' => self::nullish($pct), 'amount' => self::nullish($pos), 'maxDiscount' => self::nullish($pos)]), 1, 20),
        ]);
        $ogift = self::s_obj($common + [
            'skus' => self::opt(self::s_arr($sku, null, 500)),
            'tiers' => self::s_arr(self::s_obj(['minOrder' => $money, 'gifts' => self::s_arr(self::s_obj(['sku' => $sku, 'qty' => $pos]), 1, 20)]), 1, 20),
        ]);
        $combo = self::s_obj($common + [
            'items' => self::s_arr(self::s_obj(['sku' => $sku, 'qty' => $pos]), 1, 20),
            'comboPrice' => self::nullish($money),
            'discountPct' => self::nullish($pct),
            'discountAmount' => self::nullish($pos),
            'maxCombos' => self::nullish(self::s_num(['int' => true, 'gt' => 0])),
        ]);
        $cheap = self::s_obj($common + [
            'skus' => self::s_arr($sku, 1, 500),
            'buyQty' => self::s_num(['int' => true, 'ge' => 2, 'le' => 100]),
            'freeQty' => self::def(self::s_num(['int' => true, 'ge' => 1, 'le' => 100]), 1),
            'repeat' => self::def(['t' => 'bool'], true),
        ]);

        // @2
        $scope = self::s_obj([
            'skus' => self::opt(self::s_arr($sku, null, 500)),
            'groupCodes' => self::opt(self::s_arr($code, null, 200)),
            'brandCodes' => self::opt(self::s_arr($code, null, 200)),
        ]);
        $lot_filter = self::s_obj([
            'expWithinDays' => self::opt(self::s_num(['int' => true, 'ge' => 0, 'le' => 3650])),
            'expMonth' => self::opt(self::s_str(['re' => '/^\d{4}-(0[1-9]|1[0-2])\z/'])),
            'expYear' => self::opt(self::s_str(['re' => '/^\d{4}\z/'])),
            'lotNos' => self::opt(self::s_arr($code, 1, 50)),
        ], true, static function ($f) {
            return array_key_exists('expWithinDays', $f) || TGS_POS_Promo_Js::truthy($f['expMonth'] ?? null)
                || TGS_POS_Promo_Js::truthy($f['expYear'] ?? null) || !empty($f['lotNos']);
        });
        $way = ['pct' => self::nullish($pct), 'amountPerUnit' => self::nullish($pos), 'unitPrice' => self::nullish($money)];
        $plines = self::s_obj($common + [
            'scope' => self::opt($scope),
            'basis' => self::def(self::s_enum(['qty', 'amount']), 'qty'),
            'lines' => self::s_arr(self::s_obj(['sku' => $sku, 'itemId' => self::opt($item_id)] + $way + [
                'tiers' => self::opt(self::s_arr(self::s_obj(['min' => $pos] + $way + ['maxDiscount' => self::opt($money)]), 1, 20)),
                'maxQty' => self::opt($pos),
                'maxDiscount' => self::opt($money),
                'unit' => self::opt(self::s_obj(['name' => self::s_str(['trim' => true, 'min' => 1, 'max' => 32]), 'ratio' => $pos])),
                'lotFilter' => self::opt($lot_filter),
            ]), 1, 500),
        ]);
        $target2 = self::s_obj(['sku' => $sku, 'itemId' => self::opt($item_id), 'qty' => self::opt($pos), 'lotFilter' => self::opt($lot_filter)]);
        $buy = self::s_obj([
            'items' => self::def(self::s_arr($target2, null, 50), []),
            'mode' => self::def(self::s_enum(['any', 'all', 'each']), 'any'),
            'qty' => self::opt($pos),
        ]);
        $get = self::s_obj([
            'options' => self::s_arr(self::s_obj(['sku' => $sku, 'itemId' => self::opt($item_id), 'qty' => $pos]), 1, 20),
            'choose' => self::def(self::s_num(['int' => true, 'ge' => 1, 'le' => 20]), 1),
        ]);
        $bxgy2 = self::s_obj($common + [
            'scope' => self::opt($scope),
            'buy' => $buy, 'get' => $get,
            'combos' => self::opt(self::s_arr(self::s_obj(['buy' => $buy, 'get' => $get]), 1, 20)),
            'repeat' => self::def(['t' => 'bool'], true),
            'maxGiftQty' => self::opt($pos),
        ]);
        $ogift2 = self::s_obj($common + [
            'scope' => self::opt($scope),
            'tiers' => self::s_arr(self::s_obj(['minOrder' => $money, 'gifts' => self::s_arr(self::s_obj(['sku' => $sku, 'itemId' => self::opt($item_id), 'qty' => $pos]), 1, 20)]), 1, 20),
            'multiply' => self::def(['t' => 'bool'], false),
            'maxTimes' => self::opt(self::s_num(['int' => true, 'gt' => 0])),
            'choose' => self::opt(self::s_num(['int' => true, 'ge' => 1, 'le' => 20])),
            'lotFilter' => self::opt($lot_filter),
        ]);
        $pool = self::s_obj($common + [
            'skus' => self::s_arr($sku, 1, 500),
            'qtyTiers' => self::def(self::s_arr(self::s_obj(['min' => $pos, 'pct' => $pct]), null, 20), []),
            'combo' => self::opt(self::s_obj(['minDistinct' => self::s_num(['int' => true, 'ge' => 1, 'le' => 500]), 'pct' => $pct])),
            'only' => self::opt(self::s_enum(['qty', 'combo'])),
        ]);

        self::$schemas = [
            'sale.promo.buy_x_get_y@1' => $bxgy1,
            'sale.program.gift@1' => $pgift,
            'sale.program.discount@1' => $pdisc,
            'sale.promo.tiered@1' => $tiered,
            'sale.promo.order_discount@1' => $odisc,
            'sale.promo.order_gift@1' => $ogift,
            'sale.promo.combo@1' => $combo,
            'sale.promo.cheapest_free@1' => $cheap,
            'sale.promo.price_lines@2' => $plines,
            'sale.promo.buy_x_get_y@2' => $bxgy2,
            'sale.promo.order_gift@2' => $ogift2,
            'sale.promo.pool_combo@2' => $pool,
        ];
        return self::$schemas;
    }

    public static function has_contract($id)
    {
        return is_string($id) && in_array($id, self::CONTRACTS, true);
    }

    /** contract.params.safeParse — ['ok' => bool, 'data' => tham số sau khuôn (mặc định điền, chuỗi đã trim) | null]. */
    public static function parse($id, $params)
    {
        $s = self::schemas()[$id] ?? null;
        if ($s === null) return ['ok' => false, 'data' => null];
        $r = self::zparse($s, true, $params);
        return $r[0] ? ['ok' => true, 'data' => $r[1]] : ['ok' => false, 'data' => null];
    }

    /** @return array{0:bool,1:mixed,2:bool} [hợp lệ, giá trị, có ghi khoá] */
    private static function zparse(array $s, $present, $v)
    {
        if (!$present) {
            if (!empty($s['hasdef'])) return [true, $s['def'], true];
            if (!empty($s['opt'])) return [true, null, false];
            return [false, null, false];
        }
        if ($v === null) {
            return !empty($s['nul']) ? [true, null, true] : [false, null, false];
        }
        switch ($s['t']) {
            case 'bool':
                return is_bool($v) ? [true, $v, true] : [false, null, false];
            case 'enum':
                return is_string($v) && in_array($v, $s['v'], true) ? [true, $v, true] : [false, null, false];
            case 'str':
                if (!is_string($v)) return [false, null, false];
                if (!empty($s['trim'])) $v = TGS_POS_Promo_Js::trim($v);
                if (isset($s['min']) || isset($s['max'])) {
                    $n = TGS_POS_Promo_Js::length($v);
                    if (isset($s['min']) && $n < $s['min']) return [false, null, false];
                    if (isset($s['max']) && $n > $s['max']) return [false, null, false];
                }
                if (isset($s['re']) && !preg_match($s['re'], $v)) return [false, null, false];
                return [true, $v, true];
            case 'num':
                if (!TGS_POS_Promo_Js::finite($v)) return [false, null, false];
                if (!empty($s['int']) && (floor($v) != $v || abs($v) > 9007199254740991)) return [false, null, false];
                if (isset($s['gt']) && !($v > $s['gt'])) return [false, null, false];
                if (isset($s['ge']) && !($v >= $s['ge'])) return [false, null, false];
                if (isset($s['le']) && !($v <= $s['le'])) return [false, null, false];
                return [true, $v, true];
            case 'arr':
                if (!is_array($v) || !self::is_list($v)) return [false, null, false];
                $n = count($v);
                if ($s['min'] !== null && $n < $s['min']) return [false, null, false];
                if ($s['max'] !== null && $n > $s['max']) return [false, null, false];
                $out = [];
                foreach ($v as $x) {
                    $r = self::zparse($s['of'], true, $x);
                    if (!$r[0]) return [false, null, false];
                    $out[] = $r[1];
                }
                return [true, $out, true];
            case 'obj':
                if (is_object($v)) $v = get_object_vars($v);
                elseif (!is_array($v) || self::is_list($v)) return [false, null, false];
                $out = [];
                foreach ($s['shape'] as $k => $sub) {
                    $has = array_key_exists($k, $v);
                    $r = self::zparse($sub, $has, $has ? $v[$k] : null);
                    if (!$r[0]) return [false, null, false];
                    if ($r[2]) $out[$k] = $r[1];
                }
                if ($s['strict']) {
                    foreach ($v as $k => $_) {
                        if (!array_key_exists((string) $k, $s['shape'])) return [false, null, false];
                    }
                }
                if ($s['refine'] !== null && !call_user_func($s['refine'], $out)) return [false, null, false];
                return [true, $out, true];
        }
        return [false, null, false];
    }

    // ── Dùng chung ──────────────────────────────────────────────────────────────────────────────────────────────────────

    private static function ok_qty($q)
    {
        return TGS_POS_Promo_Js::finite($q) && $q > 0;
    }

    private static function has_price($l)
    {
        return array_key_exists('price', $l) && TGS_POS_Promo_Js::finite($l['price']) && $l['price'] >= 0;
    }

    private static function gross($l)
    {
        return self::has_price($l) ? TGS_POS_Promo_Js::round($l['qty'] * $l['price']) : 0;
    }

    private static function empty_out(array $over = [])
    {
        return array_merge(['discounts' => [], 'gifts' => [], 'total' => 0, 'touched' => [], 'noPrice' => []], $over);
    }

    private static function in_scope(array $lines, $skus)
    {
        $out = [];
        foreach ($lines as $l) {
            if (!self::ok_qty($l['qty'] ?? null)) continue;
            if (is_array($skus) && count($skus) && !TGS_POS_Promo_Js::includes($skus, $l['sku'] ?? null)) continue;
            $out[] = $l;
        }
        return $out;
    }

    private static function live(array $lines)
    {
        return self::in_scope($lines, null);
    }

    private static function order_amount_of(array $lines)
    {
        foreach ($lines as $l) if (!self::has_price($l)) return null;
        return self::sum($lines, static function ($l) { return self::gross($l); });
    }

    private static function no_price_keys(array $lines)
    {
        $out = [];
        foreach ($lines as $l) if (!self::has_price($l)) $out[] = $l['lineKey'] ?? null;
        return $out;
    }

    private static function matches($t, $l)
    {
        if (TGS_POS_Promo_Js::truthy($t['itemId'] ?? null)) return ($l['itemId'] ?? null) === $t['itemId'];
        return ($l['sku'] ?? null) === ($t['sku'] ?? null);
    }

    private static function sum_amount(array $discounts)
    {
        return self::sum($discounts, static function ($d) { return $d['amount']; });
    }

    private static function lenient_truthy($ctx)
    {
        return is_array($ctx) && TGS_POS_Promo_Js::truthy($ctx['lenient'] ?? null);
    }

    private static function ascending(array $xs)
    {
        for ($i = 1, $n = count($xs); $i < $n; $i++) if (!($xs[$i] > $xs[$i - 1])) return false;
        return true;
    }

    private static function col(array $list, $k)
    {
        $out = [];
        foreach ($list as $x) $out[] = $x[$k] ?? null;
        return $out;
    }

    /** Chia `total` cho các dòng theo tỉ lệ tiền; phần dư cho dòng tiền lớn nhất (distribute). */
    public static function distribute($total, array $lines)
    {
        $base = [];
        foreach ($lines as $l) if ($l['gross'] > 0) $base[] = $l;
        $sum = self::sum($base, static function ($l) { return $l['gross']; });
        $t = min(max(0, TGS_POS_Promo_Js::round($total)), $sum);
        if (!$t || !$sum) return [];
        $out = [];
        foreach ($base as $l) $out[] = ['lineKey' => $l['lineKey'], 'sku' => $l['sku'], 'qty' => $l['qty'], 'amount' => floor(($t * $l['gross']) / $sum)];
        $rest = $t - self::sum($out, static function ($x) { return $x['amount']; });
        $order = self::stable_sort(array_keys($base), static function ($a, $b) use ($base) {
            $d = $base[$b]['gross'] - $base[$a]['gross'];
            if ($d) return $d;
            return TGS_POS_Promo_Js::locale_compare($base[$a]['lineKey'], $base[$b]['lineKey']);
        });
        foreach ($order as $i) {
            if ($rest <= 0) break;
            $room = $base[$i]['gross'] - $out[$i]['amount'];
            $add = min($room, $rest);
            $out[$i]['amount'] += $add;
            $rest -= $add;
        }
        return array_values(array_filter($out, static function ($x) { return $x['amount'] > 0; }));
    }

    /** Điều kiện chung (conditionsBlock). Trả lý do không đạt, hoặc null. */
    public static function conditions_block($c, $ctx, $order_amount)
    {
        if ($c === null || $c === false) return null;
        $ctx = is_array($ctx) ? $ctx : [];
        $lenient = ($ctx['lenient'] ?? null) === true;
        if (array_key_exists('minOrderAmount', $c)) {
            if ($order_amount === null) {
                if (!$lenient) return 'cần đơn giá các dòng để biết tổng đơn';
            } elseif ($order_amount < $c['minOrderAmount']) {
                return 'tổng đơn ' . TGS_POS_Promo_Js::vnd($order_amount) . ' chưa đủ ' . TGS_POS_Promo_Js::vnd($c['minOrderAmount']);
            }
        }
        if ($lenient) return null;
        $at = $ctx['at'] ?? null;
        $customer = $ctx['customer'] ?? null;
        if (isset($c['weekdays'])) {
            $wd = is_array($at) ? ($at['weekday'] ?? null) : null;
            if (!TGS_POS_Promo_Js::truthy($wd)) return 'chương trình theo thứ trong tuần — cần at.weekday';
            if (!TGS_POS_Promo_Js::includes($c['weekdays'], $wd)) {
                return 'chỉ áp ' . implode(', ', array_map(static function ($d) { return $d == 7 ? 'Chủ nhật' : 'thứ ' . TGS_POS_Promo_Js::str($d + 1); }, $c['weekdays']));
            }
        }
        $from = $c['timeFrom'] ?? null;
        $to = $c['timeTo'] ?? null;
        if (TGS_POS_Promo_Js::truthy($from) || TGS_POS_Promo_Js::truthy($to)) {
            $t = is_array($at) ? ($at['time'] ?? null) : null;
            if (!TGS_POS_Promo_Js::truthy($t)) return 'chương trình theo khung giờ — cần at.time';
            $overnight = TGS_POS_Promo_Js::truthy($from) && TGS_POS_Promo_Js::truthy($to) && TGS_POS_Promo_Js::cmp($to, $from) < 0;
            $ok = $overnight
                ? (TGS_POS_Promo_Js::cmp($t, $from) >= 0 || TGS_POS_Promo_Js::cmp($t, $to) <= 0)
                : !((TGS_POS_Promo_Js::truthy($from) && TGS_POS_Promo_Js::cmp($t, $from) < 0) || (TGS_POS_Promo_Js::truthy($to) && TGS_POS_Promo_Js::cmp($t, $to) > 0));
            if (!$ok) return 'chỉ áp ' . ($from ?? '00:00') . '–' . ($to ?? '23:59') . ($overnight ? ' (qua đêm)' : '');
        }
        if (isset($c['couponCodes'])) {
            $have = [];
            foreach (($ctx['coupons'] ?? []) as $x) $have[TGS_POS_Promo_Js::upper(TGS_POS_Promo_Js::trim($x))] = true;
            $hit = false;
            foreach ($c['couponCodes'] as $x) {
                if (isset($have[TGS_POS_Promo_Js::upper(TGS_POS_Promo_Js::trim($x))])) { $hit = true; break; }
            }
            if (!$hit) return 'cần mã giảm giá của chương trình';
        }
        $b = is_array($customer) ? ($customer['birthday'] ?? null) : null;
        $d = $ctx['docDate'] ?? null;
        if (TGS_POS_Promo_Js::truthy($c['birthdayMonth'] ?? null)) {
            if (!TGS_POS_Promo_Js::truthy($b)) return 'chương trình sinh nhật — cần ngày sinh của khách';
            if (!TGS_POS_Promo_Js::truthy($d) || TGS_POS_Promo_Js::slice($b, -5, -3) !== TGS_POS_Promo_Js::slice($d, 5, 7)) return 'không phải tháng sinh nhật của khách';
        }
        $scope = $c['birthdayScope'] ?? null;
        if (TGS_POS_Promo_Js::truthy($scope) && $scope !== 'month') {
            if (!TGS_POS_Promo_Js::truthy($b)) return 'chương trình sinh nhật — cần ngày sinh của khách';
            if (!TGS_POS_Promo_Js::truthy($d)) return 'chương trình sinh nhật — cần ngày chứng từ';
            $md = TGS_POS_Promo_Js::slice($b, -5);
            if ($scope === 'day' && $md !== TGS_POS_Promo_Js::slice($d, 5)) return 'không phải ngày sinh nhật của khách';
            if ($scope === 'week') {
                $this_year = TGS_POS_Promo_Js::slice($d, 0, 4) . '-' . $md;
                $wk = static function ($x) {
                    $t = TGS_POS_Promo_Js::date_ms($x);
                    if ($t === null) return null;
                    $wd = (TGS_POS_Promo_Js::utc_day($t) + 6) % 7;
                    return $t - $wd * 86400000;
                };
                $a = $wk($this_year);
                $bw = $wk($d);
                // NaN !== NaN: tuần của ngày chứng từ không đọc được cũng là "không phải tuần sinh nhật".
                if ($a === null || $bw === null || $a !== $bw) return 'không phải tuần sinh nhật của khách';
            }
        }
        if (isset($c['orderTypes'])) {
            $ot = $ctx['orderType'] ?? 'retail';
            if (!TGS_POS_Promo_Js::includes($c['orderTypes'], $ot)) {
                $map = ['retail' => 'bán lẻ', 'wholesale' => 'bán sỉ', 'so' => 'đặt hàng'];
                return 'chỉ áp đơn ' . implode(', ', array_map(static function ($x) use ($map) { return $map[$x]; }, $c['orderTypes']));
            }
        }
        $ch = self::channel_block($c, $ctx);
        if ($ch !== null) return $ch;
        if (isset($c['memberLevels'])) {
            $lv = is_array($customer) ? ($customer['memberLevel'] ?? null) : null;
            if (!TGS_POS_Promo_Js::truthy($lv) || !TGS_POS_Promo_Js::includes($c['memberLevels'], $lv)) return 'chỉ áp hạng ' . implode(', ', $c['memberLevels']);
        }
        return null;
    }

    /** Điều kiện kênh bán (channelBlock). */
    public static function channel_block($c, $ctx)
    {
        $kinds = $c['channelKinds'] ?? null;
        $chs = $c['channels'] ?? null;
        if (!$c || (empty($kinds) && empty($chs))) return null;
        $raw = is_array($ctx) ? ($ctx['channel'] ?? null) : null;
        $code = $raw === null ? null : TGS_POS_Promo_Js::upper(TGS_POS_Promo_Js::trim($raw));
        $kind = is_array($ctx) ? ($ctx['channelKind'] ?? null) : null;
        if (!empty($kinds)) {
            if ($kind !== 'online' && $kind !== 'offline') return 'chương trình theo kênh bán — đơn chưa xác định kênh (online / offline)';
            if (!TGS_POS_Promo_Js::includes($kinds, $kind)) {
                return 'chỉ áp kênh ' . implode(', ', array_map(static function ($k) { return $k === 'online' ? 'online' : 'tại cửa hàng (offline)'; }, $kinds));
            }
        }
        if (!empty($chs)) {
            if (!TGS_POS_Promo_Js::truthy($code)) return 'chương trình theo kênh bán — đơn chưa có mã kênh';
            $hit = false;
            foreach ($chs as $x) if (TGS_POS_Promo_Js::upper(TGS_POS_Promo_Js::trim($x)) === $code) { $hit = true; break; }
            if (!$hit) return 'chỉ áp kênh ' . implode(', ', $chs);
        }
        return null;
    }

    private static function line_discount($l, $w)
    {
        return self::discount_of($l['qty'], $l['price'] ?? null, $w, self::gross($l));
    }

    private static function discount_of($qty, $price, $w, $g = null)
    {
        if ($g === null) $g = TGS_POS_Promo_Js::round($qty * $price);
        if (isset($w['pct'])) $raw = TGS_POS_Promo_Js::round(($g * $w['pct']) / 100);
        elseif (isset($w['amountPerUnit'])) $raw = TGS_POS_Promo_Js::round($qty * $w['amountPerUnit']);
        else $raw = $g - TGS_POS_Promo_Js::round($qty * ($w['unitPrice'] ?? 0));
        return min($g, max(0, $raw));
    }

    private static function way_count($o)
    {
        $n = 0;
        foreach (['pct', 'amountPerUnit', 'unitPrice'] as $k) if (isset($o[$k])) $n++;
        return $n;
    }

    // ── sale.promo.buy_x_get_y@1 ────────────────────────────────────────────────────────────────────────────────────────

    private static function ev_bxgy1($p, $in)
    {
        $bought = 0;
        foreach ($in['lines'] ?? [] as $l) {
            if (!self::matches($p['buy'], $l)) continue;
            $q = $l['qty'] ?? null;
            $bought = $bought + (self::ok_qty($q) ? $q : 0);
        }
        $bought = TGS_POS_Promo_Js::r4($bought);
        $times = $p['repeat'] ? floor($bought / $p['buy']['qty'] + self::EPS) : ($bought >= $p['buy']['qty'] - self::EPS ? 1 : 0);
        $raw = TGS_POS_Promo_Js::r4($times * $p['get']['qty']);
        $gq = array_key_exists('maxGiftQty', $p) ? min($raw, $p['maxGiftQty']) : $raw;
        $gift = ['sku' => $p['get']['sku']];
        if (TGS_POS_Promo_Js::truthy($p['get']['itemId'] ?? null)) $gift['itemId'] = $p['get']['itemId'];
        $gift['qty'] = $gq;
        return ['bought' => $bought, 'times' => $times, 'gifts' => $gq > 0 ? [$gift] : []];
    }

    // ── sale.program.* ──────────────────────────────────────────────────────────────────────────────────────────────────

    private static function ev_pgift($p, $in)
    {
        $bought = 0;
        foreach ($in['lines'] ?? [] as $l) {
            if (($l['sku'] ?? null) === $p['sku'] && self::ok_qty($l['qty'] ?? null)) $bought = $bought + $l['qty'];
        }
        $bought = TGS_POS_Promo_Js::r4($bought);
        $times = $p['repeat'] ? floor($bought / $p['buyQty'] + self::EPS) : ($bought >= $p['buyQty'] - self::EPS ? 1 : 0);
        $raw = TGS_POS_Promo_Js::r4($times * $p['giftQty']);
        $qty = isset($p['maxGiftQty']) ? min($raw, $p['maxGiftQty']) : $raw;
        $sku = TGS_POS_Promo_Js::truthy($p['giftSku'] ?? null) ? $p['giftSku'] : $p['sku'];
        return ['bought' => $bought, 'times' => $times, 'gifts' => $qty > 0 ? [['sku' => $sku, 'qty' => $qty]] : []];
    }

    private static function ev_pdisc($p, $in)
    {
        $discounts = [];
        $no_price = [];
        foreach ($in['lines'] ?? [] as $l) {
            if (($l['sku'] ?? null) !== $p['sku'] || !self::ok_qty($l['qty'] ?? null)) continue;
            if (!array_key_exists('price', $l) || !TGS_POS_Promo_Js::finite($l['price']) || $l['price'] < 0) { $no_price[] = $l['lineKey'] ?? null; continue; }
            $g = TGS_POS_Promo_Js::round($l['qty'] * $l['price']);
            if (isset($p['discountPct'])) $raw = TGS_POS_Promo_Js::round(($g * $p['discountPct']) / 100);
            elseif (isset($p['discountAmount'])) $raw = TGS_POS_Promo_Js::round($l['qty'] * $p['discountAmount']);
            else $raw = $g - TGS_POS_Promo_Js::round($l['qty'] * ($p['salePrice'] ?? 0));
            $amount = min($g, max(0, $raw));
            if ($amount > 0) $discounts[] = ['lineKey' => $l['lineKey'], 'sku' => $l['sku'], 'qty' => $l['qty'], 'amount' => $amount];
        }
        return ['discounts' => $discounts, 'total' => self::sum_amount($discounts), 'noPrice' => $no_price];
    }

    // ── sale.promo.*@1 ──────────────────────────────────────────────────────────────────────────────────────────────────

    private static function ev_tiered($p, $in)
    {
        $lines = $in['lines'] ?? [];
        $ctx = $in['context'] ?? null;
        $all = self::live($lines);
        $group = self::in_scope($lines, $p['skus']);
        $blocked = self::conditions_block($p['conditions'] ?? null, $ctx, self::order_amount_of($all));
        if ($blocked !== null) return self::empty_out(['blocked' => $blocked]);
        $qty_basis = $p['basis'] === 'qty';
        if (!$qty_basis && self::order_amount_of($group) === null) {
            return self::lenient_truthy($ctx) ? self::empty_out(['indeterminate' => true])
                : self::empty_out(['blocked' => 'bậc theo tiền — cần đơn giá các dòng', 'noPrice' => self::no_price_keys($group)]);
        }
        $base = $qty_basis ? TGS_POS_Promo_Js::r4(self::sum($group, static function ($l) { return $l['qty']; })) : self::sum($group, static function ($l) { return self::gross($l); });
        $tier = null;
        foreach (array_reverse($p['tiers']) as $t) if ($base >= $t['min'] - 1e-9) { $tier = $t; break; }
        if ($tier === null) {
            $f = static function ($n) use ($qty_basis) { return $qty_basis ? TGS_POS_Promo_Js::str($n) : TGS_POS_Promo_Js::vnd($n); };
            return self::empty_out(['blocked' => 'mới ' . $f($base) . ', bậc thấp nhất từ ' . $f($p['tiers'][0]['min']), 'detail' => ['base' => $base]]);
        }
        $discounts = [];
        $no_price = [];
        foreach ($group as $l) {
            if (!self::has_price($l)) { $no_price[] = $l['lineKey']; continue; }
            $amount = self::line_discount($l, $tier);
            if ($amount > 0) $discounts[] = ['lineKey' => $l['lineKey'], 'sku' => $l['sku'], 'qty' => $l['qty'], 'amount' => $amount];
        }
        return ['discounts' => $discounts, 'gifts' => [], 'total' => self::sum_amount($discounts), 'touched' => self::keys($group), 'noPrice' => $no_price, 'detail' => ['base' => $base, 'tierMin' => $tier['min']]];
    }

    private static function ev_odisc($p, $in)
    {
        $lines = $in['lines'] ?? [];
        $ctx = $in['context'] ?? null;
        $scope = self::in_scope($lines, $p['skus'] ?? null);
        $amount = self::order_amount_of($scope);
        if ($amount === null) {
            return self::lenient_truthy($ctx) ? self::empty_out(['indeterminate' => true])
                : self::empty_out(['blocked' => 'cần đơn giá các dòng để tính tổng đơn', 'noPrice' => self::no_price_keys($scope)]);
        }
        $blocked = self::conditions_block($p['conditions'] ?? null, $ctx, self::order_amount_of(self::live($lines)));
        if ($blocked !== null) return self::empty_out(['blocked' => $blocked]);
        $tier = null;
        foreach (array_reverse($p['tiers']) as $t) if ($amount >= $t['minOrder']) { $tier = $t; break; }
        if ($tier === null) return self::empty_out(['blocked' => 'tổng đơn ' . TGS_POS_Promo_Js::vnd($amount) . ' chưa đủ ' . TGS_POS_Promo_Js::vnd($p['tiers'][0]['minOrder']), 'detail' => ['orderAmount' => $amount]]);
        $total = isset($tier['pct']) ? TGS_POS_Promo_Js::round(($amount * $tier['pct']) / 100) : ($tier['amount'] ?? 0);
        if (isset($tier['maxDiscount'])) $total = min($total, $tier['maxDiscount']);
        $parts = [];
        foreach ($scope as $l) $parts[] = ['lineKey' => $l['lineKey'], 'sku' => $l['sku'], 'qty' => $l['qty'], 'gross' => self::gross($l)];
        $discounts = self::distribute($total, $parts);
        return ['discounts' => $discounts, 'gifts' => [], 'total' => self::sum_amount($discounts), 'touched' => self::keys($scope), 'noPrice' => [], 'detail' => ['orderAmount' => $amount, 'tierMin' => $tier['minOrder']]];
    }

    private static function ev_ogift($p, $in)
    {
        $lines = $in['lines'] ?? [];
        $ctx = $in['context'] ?? null;
        $scope = self::in_scope($lines, $p['skus'] ?? null);
        $amount = self::order_amount_of($scope);
        if ($amount === null) {
            return self::lenient_truthy($ctx) ? self::empty_out(['indeterminate' => true])
                : self::empty_out(['blocked' => 'cần đơn giá các dòng để tính tổng đơn', 'noPrice' => self::no_price_keys($scope)]);
        }
        $blocked = self::conditions_block($p['conditions'] ?? null, $ctx, self::order_amount_of(self::live($lines)));
        if ($blocked !== null) return self::empty_out(['blocked' => $blocked]);
        $tier = null;
        foreach (array_reverse($p['tiers']) as $t) if ($amount >= $t['minOrder']) { $tier = $t; break; }
        if ($tier === null) return self::empty_out(['blocked' => 'tổng đơn ' . TGS_POS_Promo_Js::vnd($amount) . ' chưa đủ ' . TGS_POS_Promo_Js::vnd($p['tiers'][0]['minOrder']), 'detail' => ['orderAmount' => $amount]]);
        $gifts = [];
        foreach ($tier['gifts'] as $g) $gifts[] = ['sku' => $g['sku'], 'qty' => $g['qty']];
        return ['discounts' => [], 'gifts' => $gifts, 'total' => 0, 'touched' => self::keys($scope), 'noPrice' => [], 'detail' => ['orderAmount' => $amount, 'tierMin' => $tier['minOrder']]];
    }

    private static function ev_combo($p, $in)
    {
        $lines = $in['lines'] ?? [];
        $ctx = $in['context'] ?? null;
        $skus = self::col($p['items'], 'sku');
        $scope = self::in_scope($lines, $skus);
        $blocked = self::conditions_block($p['conditions'] ?? null, $ctx, self::order_amount_of(self::live($lines)));
        if ($blocked !== null) return self::empty_out(['blocked' => $blocked]);
        if (self::order_amount_of($scope) === null) {
            return self::lenient_truthy($ctx) ? self::empty_out(['indeterminate' => true])
                : self::empty_out(['blocked' => 'combo — cần đơn giá các dòng', 'noPrice' => self::no_price_keys($scope)]);
        }
        $of = static function ($s) use ($scope) {
            return array_values(array_filter($scope, static function ($l) use ($s) { return $l['sku'] === $s; }));
        };
        $qty_of = static function ($s) use ($of) { return TGS_POS_Promo_Js::r4(self::sum($of($s), static function ($l) { return $l['qty']; })); };
        $times = TGS_POS_Promo_Js::min_of(array_map(static function ($i) use ($qty_of) { return floor($qty_of($i['sku']) / $i['qty'] + 1e-9); }, $p['items']));
        if (isset($p['maxCombos'])) $times = min($times, $p['maxCombos']);
        if ($times <= 0) {
            return self::empty_out(['blocked' => 'chưa đủ một bộ (' . implode(' + ', array_map(static function ($i) { return TGS_POS_Promo_Js::str($i['qty']) . ' ' . $i['sku']; }, $p['items'])) . ')', 'detail' => ['times' => 0]]);
        }
        $unit = static function ($s) use ($of) {
            $ls = $of($s);
            $q = self::sum($ls, static function ($l) { return $l['qty']; });
            return $q ? self::sum($ls, static function ($l) { return self::gross($l); }) / $q : 0;
        };
        $combo_gross = TGS_POS_Promo_Js::round(self::sum($p['items'], static function ($i) use ($unit) { return $i['qty'] * $unit($i['sku']); }));
        if (isset($p['comboPrice'])) $per = $combo_gross - $p['comboPrice'];
        elseif (isset($p['discountPct'])) $per = TGS_POS_Promo_Js::round(($combo_gross * $p['discountPct']) / 100);
        else $per = $p['discountAmount'] ?? 0;
        $total = min($times * $combo_gross, max(0, $times * $per));
        if ($total <= 0) {
            return self::empty_out(['blocked' => 'giá bộ ' . TGS_POS_Promo_Js::vnd($p['comboPrice'] ?? 0) . ' không thấp hơn giá lẻ ' . TGS_POS_Promo_Js::vnd($combo_gross), 'detail' => ['times' => $times, 'comboGross' => $combo_gross]]);
        }
        $parts = [];
        foreach ($p['items'] as $i) {
            $need = $i['qty'] * $times;
            foreach ($of($i['sku']) as $l) {
                if ($need <= 1e-9) break;
                $take = min($l['qty'], $need);
                $need = TGS_POS_Promo_Js::r4($need - $take);
                $parts[] = ['lineKey' => $l['lineKey'], 'sku' => $l['sku'], 'qty' => $take, 'gross' => TGS_POS_Promo_Js::round($take * $l['price'])];
            }
        }
        $merged = [];
        foreach ($parts as $x) {
            $k = self::lk($x);
            if (isset($merged[$k])) {
                $merged[$k]['qty'] = TGS_POS_Promo_Js::r4($merged[$k]['qty'] + $x['qty']);
                $merged[$k]['gross'] += $x['gross'];
            } else {
                $merged[$k] = $x;
            }
        }
        $discounts = [];
        foreach (self::distribute($total, array_values($merged)) as $d) {
            foreach ($scope as $l) if ($l['lineKey'] === $d['lineKey']) { $d['qty'] = $l['qty']; break; }
            $discounts[] = $d;
        }
        return ['discounts' => $discounts, 'gifts' => [], 'total' => self::sum_amount($discounts), 'touched' => self::col(array_values($merged), 'lineKey'), 'noPrice' => [], 'detail' => ['times' => $times, 'comboGross' => $combo_gross]];
    }

    private static function ev_cheap($p, $in)
    {
        $lines = $in['lines'] ?? [];
        $ctx = $in['context'] ?? null;
        $group = self::in_scope($lines, $p['skus']);
        $blocked = self::conditions_block($p['conditions'] ?? null, $ctx, self::order_amount_of(self::live($lines)));
        if ($blocked !== null) return self::empty_out(['blocked' => $blocked]);
        if (self::order_amount_of($group) === null) {
            return self::lenient_truthy($ctx) ? self::empty_out(['indeterminate' => true])
                : self::empty_out(['blocked' => 'món rẻ nhất — cần đơn giá các dòng', 'noPrice' => self::no_price_keys($group)]);
        }
        $units = [];
        foreach ($group as $l) {
            $n = (int) floor($l['qty'] + 1e-9);
            for ($k = 0; $k < $n; $k++) $units[] = ['lineKey' => $l['lineKey'], 'price' => $l['price']];
        }
        $nu = count($units);
        $times = $p['repeat'] ? floor($nu / $p['buyQty']) : ($nu >= $p['buyQty'] ? 1 : 0);
        $free = min($nu, $times * $p['freeQty']);
        if (!$free) return self::empty_out(['blocked' => 'mới ' . $nu . ' món, cần ' . TGS_POS_Promo_Js::str($p['buyQty']), 'detail' => ['units' => $nu]]);
        $units = self::stable_sort($units, static function ($a, $b) {
            $d = $a['price'] - $b['price'];
            if ($d) return $d;
            return TGS_POS_Promo_Js::locale_compare($a['lineKey'], $b['lineKey']);
        });
        $group_gross = self::sum($group, static function ($l) { return self::gross($l); });
        $limit = $p['legalCapPct'] === null ? INF : floor(($group_gross * $p['legalCapPct']) / 100);
        $by = [];
        $given = 0;
        $free_units = 0;
        foreach (array_slice($units, 0, (int) $free) as $u) {
            $v = TGS_POS_Promo_Js::round($u['price']);
            if ($given + $v > $limit) break;
            $given += $v;
            $free_units += 1;
            $k = self::lk($u);
            $by[$k] = ($by[$k] ?? 0) + $v;
        }
        $discounts = [];
        foreach ($group as $l) {
            $k = self::lk($l);
            if (!isset($by[$k])) continue;
            $discounts[] = ['lineKey' => $l['lineKey'], 'sku' => $l['sku'], 'qty' => $l['qty'], 'amount' => min(self::gross($l), $by[$k])];
        }
        $detail = ['units' => $nu, 'free' => $free_units];
        if ($free_units < $free) $detail['cappedFrom'] = $free;
        return ['discounts' => $discounts, 'gifts' => [], 'total' => self::sum_amount($discounts), 'touched' => self::keys($group), 'noPrice' => [], 'selfCapped' => true, 'detail' => $detail];
    }

    // ── @2 ──────────────────────────────────────────────────────────────────────────────────────────────────────────────

    /** scopeLines: ['lines' => dòng trong phạm vi, 'unknown' => dòng chưa biết nhóm / nhãn]. */
    public static function scope_lines($scope, array $lines)
    {
        $live = self::live($lines);
        $skus = $scope['skus'] ?? [];
        $groups = $scope['groupCodes'] ?? [];
        $brands = $scope['brandCodes'] ?? [];
        if (!count($skus) && !count($groups) && !count($brands)) return ['lines' => $live, 'unknown' => []];
        $out = [];
        $unknown = [];
        foreach ($live as $l) {
            if (TGS_POS_Promo_Js::includes($skus, $l['sku'] ?? null)) { $out[] = $l; continue; }
            if (!count($groups) && !count($brands)) continue;
            if ((count($groups) && !array_key_exists('groupCodes', $l)) || (count($brands) && !array_key_exists('brandCode', $l))) { $unknown[] = $l['lineKey']; continue; }
            $g = !count($groups);
            if (!$g) foreach (($l['groupCodes'] ?? []) as $x) if (TGS_POS_Promo_Js::includes($groups, $x)) { $g = true; break; }
            $b = !count($brands) || (($l['brandCode'] ?? null) !== null && TGS_POS_Promo_Js::includes($brands, $l['brandCode']));
            if ($g && $b) $out[] = $l;
        }
        return ['lines' => $out, 'unknown' => $unknown];
    }

    private static function unknown_out($ctx, array $unknown)
    {
        return self::lenient_truthy($ctx) ? self::empty_out(['indeterminate' => true])
            : self::empty_out(['blocked' => 'phạm vi theo nhóm / nhãn — chưa biết nhóm / nhãn của ' . count($unknown) . ' dòng (bộ tính tra danh mục)', 'detail' => ['unknown' => $unknown]]);
    }

    private static function day_no($d)
    {
        $ms = TGS_POS_Promo_Js::date_ms($d);
        return $ms === null ? null : floor($ms / 86400000);
    }

    public static function lot_matches($lot, $f, $doc_date)
    {
        $no = $lot['lotNo'] ?? null;
        $exp = $lot['expDate'] ?? null;
        if (!TGS_POS_Promo_Js::truthy($no) && !TGS_POS_Promo_Js::truthy($exp)) return false;
        if (!empty($f['lotNos']) && !TGS_POS_Promo_Js::includes($f['lotNos'], $no)) return false;
        if (TGS_POS_Promo_Js::truthy($f['expYear'] ?? null) && ($exp === null ? null : TGS_POS_Promo_Js::slice($exp, 0, 4)) !== $f['expYear']) return false;
        if (TGS_POS_Promo_Js::truthy($f['expMonth'] ?? null) && ($exp === null ? null : TGS_POS_Promo_Js::slice($exp, 0, 7)) !== $f['expMonth']) return false;
        if (array_key_exists('expWithinDays', $f)) {
            if (!TGS_POS_Promo_Js::truthy($exp) || !TGS_POS_Promo_Js::truthy($doc_date)) return false;
            $a = self::day_no($exp);
            $b = self::day_no($doc_date);
            // NaN: mọi phép so đều sai → không loại (như JS).
            if ($a !== null && $b !== null) {
                $left = $a - $b;
                if ($left < 0 || $left > $f['expWithinDays']) return false;
            }
        }
        return true;
    }

    public static function lot_share($l, $f, $doc_date)
    {
        if (!isset($l['lots']) || $l['lots'] === false) return null;
        $lots = [];
        foreach ($l['lots'] as $x) if (($x['qty'] ?? 0) > 0 && self::lot_matches($x, $f, $doc_date)) $lots[] = $x;
        return ['qty' => TGS_POS_Promo_Js::r4(min($l['qty'], self::sum($lots, static function ($x) { return $x['qty']; }))), 'lots' => $lots];
    }

    private static function ev_plines($p, $in)
    {
        $lines = $in['lines'] ?? [];
        $ctx = $in['context'] ?? null;
        $doc_date = is_array($ctx) ? ($ctx['docDate'] ?? null) : null;
        $blocked = self::conditions_block($p['conditions'] ?? null, $ctx, self::order_amount_of(self::live($lines)));
        if ($blocked !== null) return self::empty_out(['blocked' => $blocked]);
        $sc = self::scope_lines($p['scope'] ?? null, $lines);
        if ($sc['unknown']) return self::unknown_out($ctx, $sc['unknown']);
        $owner = [];
        foreach ($sc['lines'] as $l) {
            foreach ($p['lines'] as $i => $e) if (self::matches($e, $l)) { $owner[self::lk($l)] = $i; break; }
        }
        $hit = array_values(array_filter($sc['lines'], static function ($l) use ($owner) { return isset($owner[self::lk($l)]); }));
        if (!$hit) return self::empty_out(['blocked' => 'giỏ không có mã nào của chương trình']);
        if (self::order_amount_of($hit) === null && self::lenient_truthy($ctx)) return self::empty_out(['indeterminate' => true]);
        $lot_unknown = [];
        foreach ($hit as $l) {
            $e = $p['lines'][$owner[self::lk($l)]];
            if (TGS_POS_Promo_Js::truthy($e['lotFilter'] ?? null) && !isset($l['lots'])) $lot_unknown[] = $l['lineKey'];
        }
        if ($lot_unknown) {
            return self::lenient_truthy($ctx) ? self::empty_out(['indeterminate' => true])
                : self::empty_out(['blocked' => 'chương trình theo lô / hạn dùng — chưa biết lô của ' . count($lot_unknown) . ' dòng (bộ tính dự phân lô theo chi nhánh)', 'detail' => ['lotUnknown' => $lot_unknown]]);
        }
        $discounts = [];
        $no_price = self::no_price_keys($hit);
        $entries = [];
        foreach ($p['lines'] as $i => $e) {
            $share = [];
            $ls = [];
            foreach ($hit as $l) {
                if ($owner[self::lk($l)] !== $i || !self::has_price($l)) continue;
                if (!isset($e['lotFilter'])) { $ls[] = $l; continue; }
                $sh = self::lot_share($l, $e['lotFilter'], $doc_date);
                if ($sh === null || $sh['qty'] <= self::EPS) continue;
                $share[self::lk($l)] = $sh['lots'];
                $l['qty'] = $sh['qty'];
                $ls[] = $l;
            }
            if (!$ls) continue;
            $qty_basis = $p['basis'] === 'qty';
            $base = $qty_basis ? TGS_POS_Promo_Js::r4(self::sum($ls, static function ($l) { return $l['qty']; }))
                : self::sum($ls, static function ($l) { return TGS_POS_Promo_Js::round($l['qty'] * $l['price']); });
            $k = $e['unit']['ratio'] ?? 1;
            $tier = null;
            if (isset($e['tiers'])) {
                foreach (array_reverse($e['tiers']) as $t) if ($base >= ($qty_basis ? $t['min'] * $k : $t['min']) - self::EPS) { $tier = $t; break; }
            }
            $w0 = isset($e['tiers']) ? $tier : $e;
            $w = $w0;
            if ($w0 !== null && $k != 1) {
                $w = [
                    'pct' => $w0['pct'] ?? null,
                    'amountPerUnit' => isset($w0['amountPerUnit']) ? $w0['amountPerUnit'] / $k : ($w0['amountPerUnit'] ?? null),
                    'unitPrice' => isset($w0['unitPrice']) ? $w0['unitPrice'] / $k : ($w0['unitPrice'] ?? null),
                ];
            }
            $entry = ['sku' => $e['sku'], 'base' => $base];
            if ($tier !== null) $entry['tierMin'] = $tier['min'];
            if (isset($e['unit'])) { $entry['unit'] = $e['unit']['name']; $entry['ratio'] = $k; }
            $entries[] = $entry;
            if ($w === null || self::way_count($w) === 0) continue;
            $room = isset($e['maxQty']) ? $e['maxQty'] * $k : INF;
            $cash = $tier['maxDiscount'] ?? ($e['maxDiscount'] ?? INF);
            foreach ($ls as $l) {
                if ($room <= self::EPS || $cash <= 0) break;
                $q = min($l['qty'], $room);
                $room = TGS_POS_Promo_Js::r4($room - $q);
                $amount = min($cash, self::discount_of($q, $l['price'], $w));
                $cash -= $amount;
                if ($amount > 0) {
                    $d = ['lineKey' => $l['lineKey'], 'sku' => $l['sku'], 'qty' => $l['qty'], 'amount' => $amount];
                    if (array_key_exists(self::lk($l), $share)) $d['lots'] = $share[self::lk($l)];
                    $discounts[] = $d;
                }
            }
        }
        $total = self::sum_amount($discounts);
        $touched = self::keys($hit);
        if (!$discounts) return self::empty_out(['blocked' => 'chưa dòng nào đạt mức giảm của chương trình', 'noPrice' => $no_price, 'detail' => ['entries' => $entries]]);
        return ['discounts' => $discounts, 'gifts' => [], 'total' => $total, 'touched' => $touched, 'noPrice' => $no_price, 'detail' => ['entries' => $entries]];
    }

    private static function ev_combos($p, $in)
    {
        $lines = $in['lines'] ?? [];
        $ctx = $in['context'] ?? null;
        $blocked = self::conditions_block($p['conditions'] ?? null, $ctx, self::order_amount_of(self::live($lines)));
        if ($blocked !== null) return self::empty_out(['blocked' => $blocked]);
        $gifts = [];
        $touched = [];
        $reasons = [];
        $combos = [];
        $has_ctx = array_key_exists('context', $in) && $in['context'] !== null;
        foreach (($p['combos'] ?? []) as $i => $c) {
            $choice = [];
            foreach ((is_array($ctx) ? ($ctx['giftChoice'] ?? []) : []) as $s) {
                foreach ($c['get']['options'] as $o) if ($o['sku'] === TGS_POS_Promo_Js::trim($s)) { $choice[] = $s; break; }
            }
            $q = $p;
            $q['buy'] = $c['buy'];
            $q['get'] = $c['get'];
            unset($q['combos'], $q['conditions']);
            $in2 = $in;
            if ($has_ctx) { $in2['context'] = is_array($ctx) ? $ctx : []; $in2['context']['giftChoice'] = $choice; }
            $one = self::ev_bxgy2($q, $in2);
            if (isset($one['pendingChoice'])) {
                $one['touched'] = self::uniq(array_merge($touched, $one['touched']));
                $one['detail'] = ($one['detail'] ?? []);
                $one['detail']['combo'] = $i + 1;
                return $one;
            }
            if (!empty($one['indeterminate'])) return $one;
            foreach ($one['touched'] as $k) $touched[] = $k;
            $touched = self::uniq($touched);
            foreach ($one['gifts'] as $g) $gifts[] = $g;
            if (isset($one['blocked'])) $reasons[] = 'combo ' . ($i + 1) . ': ' . $one['blocked'];
            $combos[] = ['combo' => $i + 1] + ($one['detail'] ?? []);
        }
        if (!$gifts) {
            $why = implode('; ', $reasons);
            return self::empty_out(['blocked' => $why !== '' ? $why : 'chưa đủ điều kiện mua của combo nào', 'detail' => ['combos' => $combos]]);
        }
        return ['discounts' => [], 'gifts' => $gifts, 'total' => 0, 'touched' => $touched, 'noPrice' => [], 'detail' => ['combos' => $combos]];
    }

    private static function ev_bxgy2($p, $in)
    {
        if (isset($p['combos']) && count($p['combos']) > 1) return self::ev_combos($p, $in);
        $lines = $in['lines'] ?? [];
        $ctx = $in['context'] ?? null;
        $doc_date = is_array($ctx) ? ($ctx['docDate'] ?? null) : null;
        $blocked = self::conditions_block($p['conditions'] ?? null, $ctx, self::order_amount_of(self::live($lines)));
        if ($blocked !== null) return self::empty_out(['blocked' => $blocked]);
        $sc = self::scope_lines($p['scope'] ?? null, $lines);
        if ($sc['unknown']) return self::unknown_out($ctx, $sc['unknown']);
        $items = $p['buy']['items'];
        $buy_lines = $sc['lines'];
        if (count($items)) {
            $buy_lines = array_values(array_filter($sc['lines'], static function ($l) use ($items) {
                foreach ($items as $t) if (self::matches($t, $l)) return true;
                return false;
            }));
        }
        $lot_of = static function ($l) use ($items) {
            foreach ($items as $t) if (self::matches($t, $l)) return $t['lotFilter'] ?? null;
            return null;
        };
        $lot_unknown = [];
        foreach ($buy_lines as $l) if (TGS_POS_Promo_Js::truthy($lot_of($l)) && !isset($l['lots'])) $lot_unknown[] = $l['lineKey'];
        if ($lot_unknown) {
            return self::lenient_truthy($ctx) ? self::empty_out(['indeterminate' => true])
                : self::empty_out(['blocked' => 'chương trình theo lô / hạn dùng — chưa biết lô của ' . count($lot_unknown) . ' dòng hàng mua (bộ tính dự phân lô theo chi nhánh)', 'detail' => ['lotUnknown' => $lot_unknown]]);
        }
        $buy_lots = [];
        $eff = [];
        $by_lot = false;
        foreach ($buy_lines as $l) {
            $f = $lot_of($l);
            if (TGS_POS_Promo_Js::truthy($f)) $by_lot = true;
            if (!TGS_POS_Promo_Js::truthy($f)) { $eff[self::lk($l)] = $l['qty']; continue; }
            $sh = self::lot_share($l, $f, $doc_date);
            if ($sh['qty'] > self::EPS) $buy_lots[] = ['lineKey' => $l['lineKey'], 'lots' => $sh['lots']];
            $eff[self::lk($l)] = $sh['qty'];
        }
        $qty_of = static function ($t) use ($buy_lines, $eff) {
            $s = 0;
            foreach ($buy_lines as $l) if (self::matches($t, $l)) $s = $s + $eff[self::lk($l)];
            return TGS_POS_Promo_Js::r4($s);
        };
        $bought = TGS_POS_Promo_Js::r4(self::sum($buy_lines, static function ($l) use ($eff) { return $eff[self::lk($l)]; }));
        $mode = $p['buy']['mode'];
        if ($mode === 'all') {
            $times = TGS_POS_Promo_Js::min_of(array_map(static function ($t) use ($qty_of) { return floor($qty_of($t) / ($t['qty'] ?? 1) + self::EPS); }, $items));
        } elseif ($mode === 'each') {
            $times = self::sum($items, static function ($t) use ($qty_of) { return floor($qty_of($t) / ($t['qty'] ?? 1) + self::EPS); });
        } else {
            $times = floor($bought / ($p['buy']['qty'] ?? 1) + self::EPS);
        }
        if (!$p['repeat']) $times = min($times, 1);
        if (!is_finite((float) $times) || $times <= 0) {
            if ($mode === 'all' || $mode === 'each') {
                $need = implode($mode === 'all' ? ' và ' : ' hoặc ', array_map(static function ($t) { return TGS_POS_Promo_Js::str($t['qty'] ?? 1) . ' ' . $t['sku']; }, $items));
            } else {
                $need = TGS_POS_Promo_Js::str($p['buy']['qty'] ?? 1) . ' trong ' . (count($items) ? implode(', ', self::col($items, 'sku')) : 'phạm vi');
            }
            return self::empty_out(['blocked' => 'chưa đủ điều kiện mua (' . $need . '); mới mua ' . TGS_POS_Promo_Js::str($bought) . ($by_lot ? ' (chỉ tính hàng thuộc lô / HSD của chương trình)' : ''), 'detail' => ['bought' => $bought, 'times' => 0]]);
        }
        $touched = [];
        foreach ($buy_lines as $l) if ($eff[self::lk($l)] > self::EPS) $touched[] = $l['lineKey'];
        $max = $p['maxGiftQty'] ?? INF;
        $cap = static function (array $list) use ($max) {
            $room = $max;
            $out = [];
            foreach ($list as $g) {
                $q = TGS_POS_Promo_Js::r4(min($g['qty'], $room));
                if ($q <= 0) break;
                $g['qty'] = $q;
                $out[] = $g;
                $room = TGS_POS_Promo_Js::r4($room - $q);
            }
            return $out;
        };
        $per = static function ($o) use ($times) {
            $g = ['sku' => $o['sku']];
            if (TGS_POS_Promo_Js::truthy($o['itemId'] ?? null)) $g['itemId'] = $o['itemId'];
            $g['qty'] = TGS_POS_Promo_Js::r4($times * $o['qty']);
            return $g;
        };
        $opts = $p['get']['options'];
        $choose = $p['get']['choose'];
        $detail = ['bought' => $bought, 'times' => $times];
        if ($buy_lots) $detail['buyLots'] = $buy_lots;
        if (count($opts) <= $choose) return ['discounts' => [], 'gifts' => $cap(array_map($per, $opts)), 'total' => 0, 'touched' => $touched, 'noPrice' => [], 'detail' => $detail];
        $chosen = self::chosen($ctx);
        $pending = static function ($problem = null) use ($ctx, $touched, $detail, $choose, $times, $opts, $cap, $per) {
            if (self::lenient_truthy($ctx)) return self::empty_out(['indeterminate' => true]);
            $pc = ['choose' => $choose, 'times' => $times, 'options' => array_map(static function ($o) use ($cap, $per) { $c = $cap([$per($o)]); return $c ? $c[0] : null; }, $opts)];
            if ($problem !== null && $problem !== '') $pc['problem'] = $problem;
            return self::empty_out(['touched' => $touched, 'detail' => $detail]) + ['pendingChoice' => $pc];
        };
        if (!$chosen) return $pending();
        $wrong = [];
        foreach ($chosen as $s) {
            $in_opts = false;
            foreach ($opts as $o) if ($o['sku'] === $s) { $in_opts = true; break; }
            if (!$in_opts) $wrong[] = $s;
        }
        if ($wrong) return $pending(implode(', ', $wrong) . ' không có trong danh sách quà của chương trình');
        if (count($chosen) != $choose) return $pending('phải chọn ' . TGS_POS_Promo_Js::str($choose) . ' món quà, đang chọn ' . count($chosen));
        $sel = array_values(array_filter($opts, static function ($o) use ($chosen) { return in_array($o['sku'], $chosen, true); }));
        return ['discounts' => [], 'gifts' => $cap(array_map($per, $sel)), 'total' => 0, 'touched' => $touched, 'noPrice' => [], 'detail' => $detail];
    }

    /** [...new Set((ctx.giftChoice ?? []).map(trim).filter(Boolean))]. */
    private static function chosen($ctx)
    {
        $out = [];
        foreach ((is_array($ctx) ? ($ctx['giftChoice'] ?? []) : []) as $x) {
            $t = TGS_POS_Promo_Js::trim($x);
            if ($t !== '') $out[] = $t;
        }
        return self::uniq($out);
    }

    private static function ev_ogift2($p, $in)
    {
        $lines = $in['lines'] ?? [];
        $ctx = $in['context'] ?? null;
        $doc_date = is_array($ctx) ? ($ctx['docDate'] ?? null) : null;
        $sc = self::scope_lines($p['scope'] ?? null, $lines);
        if ($sc['unknown']) return self::unknown_out($ctx, $sc['unknown']);
        $amount0 = self::order_amount_of($sc['lines']);
        if ($amount0 === null) {
            return self::lenient_truthy($ctx) ? self::empty_out(['indeterminate' => true])
                : self::empty_out(['blocked' => 'cần đơn giá các dòng để tính tổng đơn', 'noPrice' => self::no_price_keys($sc['lines'])]);
        }
        $blocked = self::conditions_block($p['conditions'] ?? null, $ctx, self::order_amount_of(self::live($lines)));
        if ($blocked !== null) return self::empty_out(['blocked' => $blocked]);
        $counted = $sc['lines'];
        if (isset($p['lotFilter'])) {
            $lot_unknown = [];
            foreach ($sc['lines'] as $l) if (!isset($l['lots'])) $lot_unknown[] = $l['lineKey'];
            if ($lot_unknown) {
                return self::lenient_truthy($ctx) ? self::empty_out(['indeterminate' => true])
                    : self::empty_out(['blocked' => 'chương trình theo lô / hạn dùng — chưa biết lô của ' . count($lot_unknown) . ' dòng (bộ tính dự phân lô theo chi nhánh)', 'detail' => ['lotUnknown' => $lot_unknown]]);
            }
            $counted = [];
            foreach ($sc['lines'] as $l) {
                $sh = self::lot_share($l, $p['lotFilter'], $doc_date);
                if ($sh['qty'] > self::EPS) { $l['qty'] = $sh['qty']; $counted[] = $l; }
            }
        }
        $amount = isset($p['lotFilter']) ? self::order_amount_of($counted) : $amount0;
        $tier = null;
        foreach (array_reverse($p['tiers']) as $t) if ($amount >= $t['minOrder']) { $tier = $t; break; }
        if ($tier === null) return self::empty_out(['blocked' => 'tổng đơn ' . TGS_POS_Promo_Js::vnd($amount) . ' chưa đủ ' . TGS_POS_Promo_Js::vnd($p['tiers'][0]['minOrder']), 'detail' => ['orderAmount' => $amount]]);
        $times = $p['multiply'] && $tier['minOrder'] > 0 ? floor($amount / $tier['minOrder']) : 1;
        if ($p['multiply'] && array_key_exists('maxTimes', $p)) $times = min($times, $p['maxTimes']);
        $per = static function ($g) use ($times) {
            $o = ['sku' => $g['sku']];
            if (TGS_POS_Promo_Js::truthy($g['itemId'] ?? null)) $o['itemId'] = $g['itemId'];
            $o['qty'] = TGS_POS_Promo_Js::r4($g['qty'] * $times);
            return $o;
        };
        $touched = self::keys($counted);
        $detail = ['orderAmount' => $amount, 'tierMin' => $tier['minOrder'], 'times' => $times];
        if (array_key_exists('choose', $p) && count($tier['gifts']) > $p['choose']) {
            $chosen = self::chosen($ctx);
            $choose = $p['choose'];
            $pending = static function ($problem = null) use ($ctx, $touched, $detail, $choose, $times, $tier, $per) {
                if (self::lenient_truthy($ctx)) return self::empty_out(['indeterminate' => true]);
                $pc = ['choose' => $choose, 'times' => $times, 'options' => array_map($per, $tier['gifts'])];
                if ($problem !== null && $problem !== '') $pc['problem'] = $problem;
                return self::empty_out(['touched' => $touched, 'detail' => $detail]) + ['pendingChoice' => $pc];
            };
            if (!$chosen) return $pending();
            $wrong = [];
            foreach ($chosen as $s) {
                $ok = false;
                foreach ($tier['gifts'] as $g) if ($g['sku'] === $s) { $ok = true; break; }
                if (!$ok) $wrong[] = $s;
            }
            if ($wrong) return $pending(implode(', ', $wrong) . ' không có trong danh sách quà của bậc đạt được');
            if (count($chosen) != $choose) return $pending('phải chọn ' . TGS_POS_Promo_Js::str($choose) . ' món quà, đang chọn ' . count($chosen));
            $sel = array_values(array_filter($tier['gifts'], static function ($g) use ($chosen) { return in_array($g['sku'], $chosen, true); }));
            return ['discounts' => [], 'gifts' => array_map($per, $sel), 'total' => 0, 'touched' => $touched, 'noPrice' => [], 'detail' => $detail];
        }
        return ['discounts' => [], 'gifts' => array_map($per, $tier['gifts']), 'total' => 0, 'touched' => $touched, 'noPrice' => [], 'detail' => $detail];
    }

    private static function ev_pool($p, $in)
    {
        $lines = $in['lines'] ?? [];
        $ctx = $in['context'] ?? null;
        $blocked = self::conditions_block($p['conditions'] ?? null, $ctx, self::order_amount_of(self::live($lines)));
        if ($blocked !== null) return self::empty_out(['blocked' => $blocked]);
        $ls = self::in_scope($lines, $p['skus']);
        // in_scope coi mảng skus rỗng là "mọi dòng"; skus của pool có min(1) nên không rỗng.
        if (!$ls) return self::empty_out(['blocked' => 'giỏ không có mã nào của combo']);
        $no_price = self::no_price_keys($ls);
        if ($no_price && self::lenient_truthy($ctx)) return self::empty_out(['indeterminate' => true]);
        $priced = array_values(array_filter($ls, static function ($l) { return self::has_price($l); }));
        $distinct = count(self::uniq(self::col($ls, 'sku')));
        $touched = self::keys($ls);
        $discounts = [];
        $pct_off = static function ($l, $pct) {
            $g = TGS_POS_Promo_Js::round($l['qty'] * $l['price']);
            return min($g, TGS_POS_Promo_Js::round(($g * $pct) / 100));
        };
        $only = $p['only'] ?? null;
        $combo = $p['combo'] ?? null;
        $combo_on = $only !== 'qty' && ($combo !== null && $distinct >= $combo['minDistinct']);
        if ($combo_on) {
            foreach ($priced as $l) {
                $amount = $pct_off($l, $combo['pct']);
                if ($amount > 0) $discounts[] = ['lineKey' => $l['lineKey'], 'sku' => $l['sku'], 'qty' => $l['qty'], 'amount' => $amount];
            }
        } elseif ($only !== 'combo') {
            $tiers = self::stable_sort($p['qtyTiers'], static function ($a, $b) { return $a['min'] - $b['min']; });
            foreach (self::uniq(self::col($priced, 'sku')) as $s) {
                $q = 0;
                foreach ($ls as $l) if ($l['sku'] === $s) $q = $q + $l['qty'];
                $q = TGS_POS_Promo_Js::r4($q);
                $tier = null;
                foreach (array_reverse($tiers) as $t) if ($q >= $t['min'] - self::EPS) { $tier = $t; break; }
                if ($tier === null) continue;
                foreach ($priced as $l) {
                    if ($l['sku'] !== $s) continue;
                    $amount = $pct_off($l, $tier['pct']);
                    if ($amount > 0) $discounts[] = ['lineKey' => $l['lineKey'], 'sku' => $l['sku'], 'qty' => $l['qty'], 'amount' => $amount];
                }
            }
        }
        $total = self::sum_amount($discounts);
        $detail = ['distinct' => $distinct, 'combo' => $combo_on];
        if (!$discounts) {
            if ($only === 'qty' || $combo === null) $why = 'chưa mã nào đạt bậc số lượng';
            elseif ($only === 'combo') $why = 'mới ' . $distinct . ' mã khác nhau, cần ' . TGS_POS_Promo_Js::str($combo['minDistinct']);
            else $why = 'mới ' . $distinct . ' mã khác nhau, cần ' . TGS_POS_Promo_Js::str($combo['minDistinct']) . '; chưa mã nào đạt bậc số lượng';
            return self::empty_out(['blocked' => $why, 'touched' => $touched, 'noPrice' => $no_price, 'detail' => $detail]);
        }
        return ['discounts' => $discounts, 'gifts' => [], 'total' => $total, 'touched' => $touched, 'noPrice' => $no_price, 'detail' => $detail];
    }

    // ── Mặt khuôn: evaluate / explain / treatment / window / publish_checks ────────────────────────────────────────────

    /** contract.evaluate(params đã qua khuôn, input). */
    public static function evaluate($id, $p, $input)
    {
        $in = self::to_array($input);
        if (!is_array($in)) $in = [];
        if (isset($in['lines']) && !is_array($in['lines'])) $in['lines'] = [];
        switch ($id) {
            case 'sale.promo.buy_x_get_y@1': return self::ev_bxgy1($p, $in);
            case 'sale.program.gift@1': return self::ev_pgift($p, $in);
            case 'sale.program.discount@1': return self::ev_pdisc($p, $in);
            case 'sale.promo.tiered@1': return self::ev_tiered($p, $in);
            case 'sale.promo.order_discount@1': return self::ev_odisc($p, $in);
            case 'sale.promo.order_gift@1': return self::ev_ogift($p, $in);
            case 'sale.promo.combo@1': return self::ev_combo($p, $in);
            case 'sale.promo.cheapest_free@1': return self::ev_cheap($p, $in);
            case 'sale.promo.price_lines@2': return self::ev_plines($p, $in);
            case 'sale.promo.buy_x_get_y@2': return self::ev_bxgy2($p, $in);
            case 'sale.promo.order_gift@2': return self::ev_ogift2($p, $in);
            case 'sale.promo.pool_combo@2': return self::ev_pool($p, $in);
        }
        throw new InvalidArgumentException('chưa có Rule Contract ' . $id);
    }

    private static function gift_list($o)
    {
        return implode(', ', array_map(static function ($g) { return TGS_POS_Promo_Js::str($g['qty']) . ' ' . $g['sku']; }, $o['gifts']));
    }

    const TITLES = [
        'sale.promo.tiered@1' => 'Giảm theo bậc', 'sale.promo.order_discount@1' => 'Giảm tổng đơn', 'sale.promo.order_gift@1' => 'Quà tổng đơn',
        'sale.promo.combo@1' => 'Combo', 'sale.promo.cheapest_free@1' => 'Món rẻ nhất',
        'sale.promo.price_lines@2' => 'Giá riêng từng mã', 'sale.promo.buy_x_get_y@2' => 'Mua tặng quà', 'sale.promo.order_gift@2' => 'Quà tổng đơn',
        'sale.promo.pool_combo@2' => 'Combo bộ sản phẩm',
    ];

    /** contract.explain(params, output). */
    public static function explain($id, $p, $o)
    {
        $s = 'TGS_POS_Promo_Js::str';
        switch ($id) {
            case 'sale.promo.buy_x_get_y@1':
                return $o['gifts']
                    ? 'Mua ' . $s($p['buy']['qty']) . ' ' . $p['buy']['sku'] . ' tặng ' . $s($p['get']['qty']) . ' ' . $p['get']['sku'] . ($p['repeat'] ? '' : ' (một lần)') . ': mua ' . $s($o['bought']) . ' → ' . $s($o['times']) . ' lần → tặng ' . $s($o['gifts'][0]['qty']) . ' ' . $p['get']['sku']
                    : 'Mua ' . $s($p['buy']['qty']) . ' ' . $p['buy']['sku'] . ' tặng ' . $s($p['get']['qty']) . ' ' . $p['get']['sku'] . ': mới mua ' . $s($o['bought']) . ' ' . $p['buy']['sku'] . ', chưa đủ điều kiện';
            case 'sale.program.gift@1':
                $gift = TGS_POS_Promo_Js::truthy($p['giftSku'] ?? null) ? $p['giftSku'] : $p['sku'];
                return $o['gifts']
                    ? 'Mua ' . $s($p['buyQty']) . ' ' . $p['sku'] . ' tặng ' . $s($p['giftQty']) . ' ' . $gift . ($p['repeat'] ? '' : ' (một lần)') . ': mua ' . $s($o['bought']) . ' → ' . $s($o['times']) . ' lần → tặng ' . $s($o['gifts'][0]['qty']) . ' ' . $gift
                    : 'Mua ' . $s($p['buyQty']) . ' ' . $p['sku'] . ' tặng ' . $s($p['giftQty']) . ' ' . $gift . ': mới mua ' . $s($o['bought']) . ' ' . $p['sku'] . ', chưa đủ điều kiện';
            case 'sale.program.discount@1':
                if (isset($p['discountPct'])) $how = 'giảm ' . $s($p['discountPct']) . ' %';
                elseif (isset($p['discountAmount'])) $how = 'giảm ' . TGS_POS_Promo_Js::vnd($p['discountAmount']) . ' / đơn vị';
                else $how = 'giá chương trình ' . TGS_POS_Promo_Js::vnd($p['salePrice'] ?? 0) . ' / đơn vị';
                if ($o['total'] > 0) return $p['sku'] . ' ' . $how . ': giảm ' . TGS_POS_Promo_Js::vnd($o['total']) . ' trên ' . count($o['discounts']) . ' dòng';
                if ($o['noPrice']) return $p['sku'] . ' ' . $how . ': dòng ' . implode(', ', $o['noPrice']) . ' thiếu đơn giá — không tính được tiền giảm';
                return $p['sku'] . ' ' . $how . ': không có dòng được giảm';
        }
        $title = self::TITLES[$id] ?? $id;
        $v2 = substr($id, -2) === '@2';
        if (!empty($o['indeterminate'])) return $title . ': không tính được (' . ($v2 ? 'thiếu dữ liệu' : 'thiếu đơn giá') . ')';
        if ($v2 && isset($o['pendingChoice'])) {
            $pc = $o['pendingChoice'];
            return $title . ': chờ chọn ' . $s($pc['choose']) . ' quà trong ' . implode(', ', array_map(static function ($x) { return $x['sku'] ?? ''; }, $pc['options']))
                . (TGS_POS_Promo_Js::truthy($pc['problem'] ?? null) ? ' — ' . $pc['problem'] : '');
        }
        if (TGS_POS_Promo_Js::truthy($o['blocked'] ?? null)) return $title . ': ' . $o['blocked'];
        if ($o['gifts']) return $title . ': tặng ' . self::gift_list($o);
        return $title . ': giảm ' . TGS_POS_Promo_Js::vnd($o['total']) . ' trên ' . count($o['discounts']) . ' dòng';
    }

    /** contract.treatment(output). */
    public static function treatment($id, $o)
    {
        $gift = ['on' => 'gift', 'reasonCode' => 'XTA1.4', 'confirmed' => false];
        $disc = ['on' => 'discount', 'reasonCode' => 'GGHB', 'confirmed' => false];
        if ($id === 'sale.promo.buy_x_get_y@1' || $id === 'sale.program.gift@1') return $o['gifts'] ? [$gift] : [];
        if ($id === 'sale.program.discount@1') return $o['total'] > 0 ? [$disc] : [];
        $out = [];
        if ($o['gifts']) $out[] = $gift;
        if ($o['total'] > 0) $out[] = $disc;
        return $out;
    }

    /** contract.window(params) — khoá vắng (undefined) thì bỏ. */
    public static function window($id, $p)
    {
        $w = [];
        if (array_key_exists('validFrom', $p)) $w['from'] = $p['validFrom'];
        if (array_key_exists('validTo', $p)) $w['to'] = $p['validTo'];
        return $w;
    }

    private static function date_issues($p, $msg = 'Ngày kết thúc trước ngày bắt đầu')
    {
        $f = $p['validFrom'] ?? null;
        $t = $p['validTo'] ?? null;
        return TGS_POS_Promo_Js::truthy($f) && TGS_POS_Promo_Js::truthy($t) && TGS_POS_Promo_Js::cmp($t, $f) < 0 ? [['path' => 'validTo', 'message' => $msg]] : [];
    }

    private static function time_issues($p)
    {
        $c = $p['conditions'] ?? null;
        $f = is_array($c) ? ($c['timeFrom'] ?? null) : null;
        $t = is_array($c) ? ($c['timeTo'] ?? null) : null;
        return TGS_POS_Promo_Js::truthy($f) && TGS_POS_Promo_Js::truthy($t) && $t === $f ? [['path' => 'conditions.timeTo', 'message' => 'Giờ kết thúc trùng giờ bắt đầu']] : [];
    }

    private static function dup_issue(array $list, $path, $what)
    {
        $keys = array_map(static function ($t) { return isset($t['itemId']) ? $t['itemId'] : 'sku:' . $t['sku']; }, $list);
        return count(self::uniq($keys)) !== count($list) ? [['path' => $path, 'message' => 'Một mã chỉ khai một lần trong ' . $what]] : [];
    }

    /** contract.publishChecks(params). */
    public static function publish_checks($id, $p)
    {
        $s = 'TGS_POS_Promo_Js::str';
        $out = [];
        switch ($id) {
            case 'sale.promo.buy_x_get_y@1':
                $out = self::date_issues($p, 'Ngày kết thúc chiến dịch trước ngày bắt đầu');
                if (array_key_exists('maxGiftQty', $p) && $p['maxGiftQty'] < $p['get']['qty']) $out[] = ['path' => 'maxGiftQty', 'message' => 'Trần quà ' . $s($p['maxGiftQty']) . ' nhỏ hơn số quà một lần (' . $s($p['get']['qty']) . ') — chính sách không bao giờ tặng được'];
                return $out;
            case 'sale.program.gift@1':
                $out = self::date_issues($p);
                if (isset($p['maxGiftQty']) && $p['maxGiftQty'] < $p['giftQty']) $out[] = ['path' => 'maxGiftQty', 'message' => 'Trần quà ' . $s($p['maxGiftQty']) . ' nhỏ hơn số quà một lần (' . $s($p['giftQty']) . ')'];
                return $out;
            case 'sale.program.discount@1':
                return self::date_issues($p);
        }
        $out = array_merge(self::date_issues($p), self::time_issues($p));
        switch ($id) {
            case 'sale.promo.tiered@1':
                if (!self::ascending(self::col($p['tiers'], 'min'))) $out[] = ['path' => 'tiers', 'message' => 'Các bậc phải tăng dần, không trùng mức'];
                foreach ($p['tiers'] as $i => $t) if (self::way_count($t) !== 1) $out[] = ['path' => 'tiers.' . $i, 'message' => 'Mỗi bậc chọn đúng một cách giảm: pct, amountPerUnit hoặc unitPrice'];
                break;
            case 'sale.promo.order_discount@1':
                if (!self::ascending(self::col($p['tiers'], 'minOrder'))) $out[] = ['path' => 'tiers', 'message' => 'Các bậc tổng đơn phải tăng dần, không trùng mức'];
                foreach ($p['tiers'] as $i => $t) if ((isset($t['pct']) ? 1 : 0) + (isset($t['amount']) ? 1 : 0) !== 1) $out[] = ['path' => 'tiers.' . $i, 'message' => 'Mỗi bậc chọn đúng một cách giảm: pct hoặc amount'];
                break;
            case 'sale.promo.order_gift@1':
                if (!self::ascending(self::col($p['tiers'], 'minOrder'))) $out[] = ['path' => 'tiers', 'message' => 'Các bậc tổng đơn phải tăng dần, không trùng mức'];
                break;
            case 'sale.promo.combo@1':
                if ((isset($p['comboPrice']) ? 1 : 0) + (isset($p['discountPct']) ? 1 : 0) + (isset($p['discountAmount']) ? 1 : 0) !== 1) $out[] = ['path' => 'comboPrice', 'message' => 'Chọn đúng một cách: giá bộ, giảm % hoặc giảm tiền mỗi bộ'];
                if (count(self::uniq(self::col($p['items'], 'sku'))) !== count($p['items'])) $out[] = ['path' => 'items', 'message' => 'Một mã chỉ khai một lần trong bộ'];
                break;
            case 'sale.promo.cheapest_free@1':
                if ($p['freeQty'] >= $p['buyQty']) $out[] = ['path' => 'freeQty', 'message' => 'Số món tặng phải nhỏ hơn số món mua'];
                break;
            case 'sale.promo.price_lines@2':
                $out = array_merge($out, self::dup_issue($p['lines'], 'lines', 'chương trình'));
                foreach ($p['lines'] as $i => $e) {
                    if (isset($e['tiers'])) {
                        if (self::way_count($e) > 0) $out[] = ['path' => 'lines.' . $i, 'message' => $e['sku'] . ': đã khai bậc thì không khai thêm cách giảm của dòng'];
                        if (!self::ascending(self::col($e['tiers'], 'min'))) $out[] = ['path' => 'lines.' . $i . '.tiers', 'message' => $e['sku'] . ': các bậc phải tăng dần, không trùng mức'];
                        foreach ($e['tiers'] as $j => $t) if (self::way_count($t) !== 1) $out[] = ['path' => 'lines.' . $i . '.tiers.' . $j, 'message' => $e['sku'] . ': mỗi bậc chọn đúng một cách giảm: pct, amountPerUnit hoặc unitPrice'];
                    } elseif (self::way_count($e) !== 1) {
                        $out[] = ['path' => 'lines.' . $i, 'message' => $e['sku'] . ': chọn đúng một cách giảm (pct, amountPerUnit, unitPrice) hoặc khai bậc'];
                    }
                }
                break;
            case 'sale.promo.buy_x_get_y@2':
                $items = $p['buy']['items'];
                $out = array_merge($out, self::dup_issue($items, 'buy.items', 'phần mua'), self::dup_issue($p['get']['options'], 'get.options', 'danh sách quà'));
                if ($p['buy']['mode'] === 'any' && !array_key_exists('qty', $p['buy'])) $out[] = ['path' => 'buy.qty', 'message' => 'Kiểu "mua bất kỳ" cần tổng số lượng phải mua'];
                if ($p['buy']['mode'] !== 'any' && !count($items)) $out[] = ['path' => 'buy.items', 'message' => 'Kiểu "mua đủ từng mã" / "mỗi mã tính riêng" cần danh sách mã phải mua'];
                if ($p['buy']['mode'] !== 'any') foreach ($items as $i => $t) if (!array_key_exists('qty', $t)) $out[] = ['path' => 'buy.items.' . $i . '.qty', 'message' => $t['sku'] . ': kiểu "mua đủ từng mã" cần số lượng của mã'];
                $sc = $p['scope'] ?? [];
                if (!count($items) && !(!empty($sc['skus']) || !empty($sc['groupCodes']) || !empty($sc['brandCodes']))) $out[] = ['path' => 'buy.items', 'message' => 'Chưa khai mã phải mua hoặc phạm vi (nhóm / nhãn)'];
                if ($p['get']['choose'] > count($p['get']['options'])) $out[] = ['path' => 'get.choose', 'message' => 'Số quà được chọn (' . $s($p['get']['choose']) . ') lớn hơn số quà khai (' . count($p['get']['options']) . ')'];
                if (array_key_exists('maxGiftQty', $p) && $p['maxGiftQty'] < TGS_POS_Promo_Js::min_of(self::col($p['get']['options'], 'qty'))) $out[] = ['path' => 'maxGiftQty', 'message' => 'Trần quà nhỏ hơn số quà một lần — chính sách không bao giờ tặng đủ'];
                break;
            case 'sale.promo.order_gift@2':
                if (!self::ascending(self::col($p['tiers'], 'minOrder'))) $out[] = ['path' => 'tiers', 'message' => 'Các bậc tổng đơn phải tăng dần, không trùng mức'];
                $nonpos = false;
                foreach ($p['tiers'] as $t) if ($t['minOrder'] <= 0) $nonpos = true;
                if ($p['multiply'] && $nonpos) $out[] = ['path' => 'tiers', 'message' => 'Nhân bội số cần ngưỡng tổng đơn > 0 ở mọi bậc'];
                if (!$p['multiply'] && array_key_exists('maxTimes', $p)) $out[] = ['path' => 'maxTimes', 'message' => 'Số lần tối đa chỉ dùng khi bật nhân bội số'];
                break;
            case 'sale.promo.pool_combo@2':
                if (count(self::uniq($p['skus'])) !== count($p['skus'])) $out[] = ['path' => 'skus', 'message' => 'Một mã chỉ khai một lần trong pool'];
                if (!self::ascending(self::col($p['qtyTiers'], 'min'))) $out[] = ['path' => 'qtyTiers', 'message' => 'Các bậc số lượng phải tăng dần, không trùng mức'];
                $combo = $p['combo'] ?? null;
                $only = $p['only'] ?? null;
                if ($combo === null && !count($p['qtyTiers'])) $out[] = ['path' => 'combo', 'message' => 'Khai quy tắc combo hoặc ít nhất một bậc số lượng'];
                if ($only === 'qty' && !count($p['qtyTiers'])) $out[] = ['path' => 'qtyTiers', 'message' => 'Chọn "chỉ theo số lượng" thì phải khai ít nhất một bậc số lượng'];
                if ($only === 'combo' && $combo === null) $out[] = ['path' => 'combo', 'message' => 'Chọn "chỉ theo combo" thì phải khai quy tắc combo'];
                if ($combo !== null && $combo['minDistinct'] > count($p['skus'])) $out[] = ['path' => 'combo.minDistinct', 'message' => 'Số mã khác nhau tối thiểu (' . $s($combo['minDistinct']) . ') lớn hơn số mã trong pool (' . count($p['skus']) . ')'];
                break;
        }
        return $out;
    }

    // ── Bộ tính theo chính sách (evaluate.ts) ───────────────────────────────────────────────────────────────────────────

    private static function scope_of($s0)
    {
        $s = is_array($s0) ? $s0 : (is_object($s0) ? get_object_vars($s0) : []);
        $arr = static function ($v) {
            if (!is_array($v) || !self::is_list($v)) return null;
            return array_values(array_filter($v, static function ($x) { return is_string($x) && $x !== ''; }));
        };
        return ['branchCodes' => $arr($s['branchCodes'] ?? null), 'channels' => $arr($s['channels'] ?? null)];
    }

    private static function covers_window($w, $at)
    {
        $f = $w['from'] ?? null;
        $t = $w['to'] ?? null;
        return (!TGS_POS_Promo_Js::truthy($f) || TGS_POS_Promo_Js::cmp($f, $at) <= 0) && (!TGS_POS_Promo_Js::truthy($t) || TGS_POS_Promo_Js::cmp($t, $at) >= 0);
    }

    private static function covers_effective($d, $at)
    {
        $f = $d['effectiveFrom'] ?? null;
        $t = $d['effectiveTo'] ?? null;
        return (!TGS_POS_Promo_Js::truthy($f) || TGS_POS_Promo_Js::cmp($f, $at) <= 0) && (!TGS_POS_Promo_Js::truthy($t) || TGS_POS_Promo_Js::cmp($t, $at) >= 0);
    }

    private static function published_at(array $defs, $at, $prefix)
    {
        $best = [];
        foreach ($defs as $d) {
            if (is_object($d)) $d = get_object_vars($d);
            if (!is_array($d) || !is_string($d['policyKey'] ?? null) || !is_string($d['ruleContract'] ?? null) || strpos($d['ruleContract'], $prefix) !== 0) continue;
            $v = $d['version'] ?? null;
            if (!(is_int($v) || (is_float($v) && floor($v) == $v && is_finite($v))) || !self::covers_effective($d, $at)) continue;
            $k = 'k' . $d['policyKey'];
            if (!isset($best[$k]) || $v > $best[$k]['version']) $best[$k] = $d;
        }
        return self::stable_sort(array_values($best), static function ($a, $b) { return TGS_POS_Promo_Js::cmp($a['policyKey'], $b['policyKey']); });
    }

    /** listLocalPolicies: bản phủ ngày + cửa sổ chiến dịch trong nội dung; lọc chi nhánh / kênh khi nêu. $q = ['at', 'domain'?, 'branch'?, 'channel'?]. */
    public static function list_policies(array $defs, array $q)
    {
        $items = [];
        $domain = $q['domain'] ?? null;
        foreach (self::published_at($defs, $q['at'], TGS_POS_Promo_Js::truthy($domain) ? $domain . '.' : '') as $e) {
            $scope = self::scope_of($e['scope'] ?? null);
            if (TGS_POS_Promo_Js::truthy($q['branch'] ?? null) && !empty($scope['branchCodes']) && !in_array($q['branch'], $scope['branchCodes'], true)) continue;
            if (TGS_POS_Promo_Js::truthy($q['channel'] ?? null) && !empty($scope['channels']) && !in_array($q['channel'], $scope['channels'], true)) continue;
            $store = $e['store'] ?? 'inline';
            $view = [
                'policyKey' => $e['policyKey'], 'policyId' => $e['policyId'] ?? null, 'version' => $e['version'], 'ruleContract' => $e['ruleContract'],
                'ownerModule' => $e['ownerModule'] ?? '', 'store' => $store, 'scope' => $scope, 'effectiveFrom' => $e['effectiveFrom'] ?? null,
                'effectiveTo' => $e['effectiveTo'] ?? null, 'contentHash' => $e['contentHash'] ?? null, 'params' => null, 'def' => $e,
            ];
            if (self::has_contract($e['ruleContract'])) {
                $content = $e['params'] ?? null;
                if ($content === null) {
                    if ($store === 'inline') $view['problem'] = 'bản không có nội dung';
                } else {
                    $parsed = self::parse($e['ruleContract'], $content);
                    if (!$parsed['ok']) {
                        $view['problem'] = 'nội dung không đúng khuôn của Rule Contract';
                    } else {
                        if (!self::covers_window(self::window($e['ruleContract'], $parsed['data']), $q['at'])) continue;
                        $view['params'] = $parsed['data'];
                    }
                }
            } elseif ($store === 'inline') {
                $view['problem'] = 'chưa có Rule Contract ' . $e['ruleContract'];
            }
            $items[] = $view;
        }
        return $items;
    }

    private static function has_lot_filter($params)
    {
        if (!is_array($params)) return false;
        foreach ($params as $k => $v) {
            if ($k === 'lotFilter') {
                if (is_array($v) || TGS_POS_Promo_Js::truthy($v)) return true;
            } elseif (self::has_lot_filter($v)) {
                return true;
            }
        }
        return false;
    }

    // [2026-12-30 Võ Hoàng] G7 — điền nhóm / nhãn và dự phân lô cho dòng như Core (withClasses / withLots @ 6d487c523), dữ liệu cầu nối kéo về (đóng góp)
    /** Bộ chương trình có cần nhóm / nhãn (phạm vi @2) và lô (lọc lô / HSD) không — như needClasses / hasLotFilter của evaluatePolicies. */
    public static function context_needs(array $defs)
    {
        $out = ['classes' => false, 'lots' => false, 'groups' => [], 'brands' => []];
        foreach ($defs as $d) {
            $d = self::to_array($d);
            $rc = (string) ($d['ruleContract'] ?? '');
            $p = $d['params'] ?? null;
            if (substr($rc, -2) !== '@2' || !is_array($p)) continue;
            $sc = is_array($p['scope'] ?? null) ? $p['scope'] : [];
            foreach ((array) ($sc['groupCodes'] ?? []) as $g) if (is_string($g)) { $out['groups'][$g] = true; $out['classes'] = true; }
            foreach ((array) ($sc['brandCodes'] ?? []) as $b) if (is_string($b)) { $out['brands'][$b] = true; $out['classes'] = true; }
            if (self::has_lot_filter($p)) $out['lots'] = true;
        }
        $out['groups'] = array_keys($out['groups']);
        $out['brands'] = array_keys($out['brands']);
        return $out;
    }

    /** Nhóm của mặt hàng kèm mọi nhóm cha — dừng khi vòng lặp hoặc đủ 20 cấp (chain của Core). Bản TS: classChain. */
    public static function class_chain($group, array $parent)
    {
        $out = [];
        $c = is_string($group) && $group !== '' ? $group : null;
        while ($c !== null && $c !== '' && !in_array($c, $out, true) && count($out) < 20) {
            $out[] = $c;
            $c = array_key_exists($c, $parent) && is_string($parent[$c]) ? $parent[$c] : null;
        }
        return $out;
    }

    /** Bảng tra mã → ['g' => nhóm kèm cha, 'b' => nhãn] (classLookup của bản TS). */
    public static function class_lookup(array $group_of, array $brand_of, array $parent)
    {
        $skus = array_values(array_unique(array_merge(array_map('strval', array_keys($group_of)), array_map('strval', array_keys($brand_of)))));
        usort($skus, static function ($a, $b) { return strcmp($a, $b); });
        $out = [];
        foreach ($skus as $sku) {
            $out[$sku] = ['g' => self::class_chain($group_of[$sku] ?? null, $parent), 'b' => isset($brand_of[$sku]) && is_string($brand_of[$sku]) ? $brand_of[$sku] : null];
        }
        return $out;
    }

    /** withClasses của Core: dòng đã có nhóm / nhãn giữ nguyên; mã không có → [] / null. Bản TS: fillClasses. */
    public static function fill_classes(array $lines, array $lookup)
    {
        $out = [];
        foreach ($lines as $l) {
            $l = self::to_array($l);
            $sku = (string) ($l['sku'] ?? '');
            $hit = array_key_exists($sku, $lookup) ? $lookup[$sku] : null;
            if (!isset($l['groupCodes'])) $l['groupCodes'] = $hit ? array_values((array) $hit['g']) : [];
            if (!array_key_exists('brandCode', $l)) $l['brandCode'] = $hit ? $hit['b'] : null;
            $out[] = $l;
        }
        return $out;
    }

    /**
     * withLots của Core: dự phân lô theo thứ tự lô đã xếp; nhiều dòng cùng mã lấy nối tiếp; thiếu tồn lô = lô trống; dòng đã có lô giữ nguyên;
     * không có chi nhánh → không điền. $pool: [['sku', 'lotNo', 'expDate', 'qty'], …]. Bản TS: fillLots.
     */
    public static function fill_lots(array $lines, $branch, array $pool)
    {
        if (!is_string($branch) || $branch === '') return $lines;
        $by = [];
        foreach ($pool as $p) {
            $p = self::to_array($p);
            $by[(string) $p['sku']][] = ['lotNo' => (string) $p['lotNo'], 'expDate' => isset($p['expDate']) && is_string($p['expDate']) ? $p['expDate'] : null, 'avail' => (float) $p['qty']];
        }
        $out = [];
        foreach ($lines as $l) {
            $l = self::to_array($l);
            if (isset($l['lots'])) { $out[] = $l; continue; }
            $lots = [];
            $left = $l['qty'];
            $sku = (string) ($l['sku'] ?? '');
            if (isset($by[$sku])) {
                foreach ($by[$sku] as &$a) {
                    if ($left <= 0) break;
                    $take = TGS_POS_Promo_Js::r4(min($left, $a['avail']));
                    if ($take <= 0) continue;
                    $lots[] = ['lotNo' => $a['lotNo'], 'expDate' => $a['expDate'], 'qty' => $take];
                    $a['avail'] = TGS_POS_Promo_Js::r4($a['avail'] - $take);
                    $left = TGS_POS_Promo_Js::r4($left - $take);
                }
                unset($a);
            }
            if ($left > 0) $lots[] = ['lotNo' => '', 'expDate' => null, 'qty' => $left];
            $l['lots'] = $lots;
            $out[] = $l;
        }
        return $out;
    }

    /**
     * evaluatePolicies của Core trên định nghĩa tại chỗ (evaluateLocalPolicies). Ném InvalidArgumentException khi docDate sai khuôn.
     * $opts: 'availability' => callable($def, ['branchCode' =>, 'docDate' =>]) → [] | ['skip' => lý do] | ['info' => ['quota' => …]];
     *        'with_classes' / 'with_lots' => callable(array $lines): array.
     */
    public static function evaluate_policies(array $defs, $req, array $opts = [])
    {
        $req = self::to_array($req);
        $doc_date = $req['docDate'] ?? null;
        if (!is_string($doc_date) || !preg_match('/^\d{4}-\d{2}-\d{2}\z/', $doc_date)) {
            throw new InvalidArgumentException('docDate "' . (is_scalar($doc_date) ? (string) $doc_date : '') . '" sai khuôn YYYY-MM-DD');
        }
        $req_lines = is_array($req['lines'] ?? null) ? $req['lines'] : [];
        $items = self::list_policies($defs, ['at' => $doc_date, 'domain' => 'sale']);
        $wanted = !empty($req['policies']) && is_array($req['policies']) ? $req['policies'] : null;
        $applied = [];
        $skipped = [];
        $gifts = [];
        $discounts = [];
        $branch = $req['branchCode'] ?? null;
        $channel = $req['channel'] ?? null;

        if ($wanted !== null) {
            foreach ($wanted as $w) {
                $hit = null;
                foreach ($items as $i) if ($i['policyKey'] === ($w['key'] ?? null)) { $hit = $i; break; }
                $has_v = array_key_exists('version', $w) && $w['version'] !== null;
                $sk = ['key' => $w['key'] ?? null];
                if ($has_v) $sk['version'] = $w['version'];
                if ($hit === null) {
                    $skipped[] = $sk + ['reason' => 'không có chính sách đang hiệu lực mang mã này tại ngày chứng từ'];
                } elseif ($has_v && $hit['version'] != $w['version']) {
                    $skipped[] = $sk + ['reason' => 'bản ' . TGS_POS_Promo_Js::str($w['version']) . ' không phủ ngày chứng từ; bản hiệu lực là ' . TGS_POS_Promo_Js::str($hit['version'])];
                }
            }
        }
        $context = ['docDate' => $doc_date];
        foreach (['at', 'customer', 'coupons'] as $k) {
            if (array_key_exists($k, $req) && $req[$k] !== null && $req[$k] !== false) $context[$k] = $req[$k];
        }
        foreach (['orderType', 'channel', 'channelKind'] as $k) {
            if (TGS_POS_Promo_Js::truthy($req[$k] ?? null)) $context[$k] = $req[$k];
        }
        $need_classes = false;
        $need_lots = false;
        foreach ($items as $i) {
            if (substr($i['ruleContract'], -2) !== '@2' || !is_array($i['params'])) continue;
            $sc = $i['params']['scope'] ?? [];
            if (count($sc['groupCodes'] ?? []) + count($sc['brandCodes'] ?? []) > 0) $need_classes = true;
            if (self::has_lot_filter($i['params'])) $need_lots = true;
        }
        $classed = $need_classes && isset($opts['with_classes']) ? self::to_array(call_user_func($opts['with_classes'], $req_lines)) : $req_lines;
        $lines = $need_lots && isset($opts['with_lots']) ? self::to_array(call_user_func($opts['with_lots'], $classed)) : $classed;
        $pending_choices = [];
        $param_of = static function ($i) { return is_array($i['params']) ? $i['params'] : []; };
        $ordered = self::stable_sort($items, static function ($a, $b) use ($param_of) {
            $pa = $param_of($a)['priority'] ?? 0;
            $pb = $param_of($b)['priority'] ?? 0;
            $d = $pb - $pa;
            if ($d) return $d;
            return TGS_POS_Promo_Js::locale_compare($a['policyKey'], $b['policyKey']);
        });
        $taken = [];
        $cap_of = [];
        foreach ($ordered as $i) {
            $key = $i['policyKey'];
            $ver = $i['version'];
            if ($wanted !== null) {
                $want = false;
                foreach ($wanted as $w) {
                    if (($w['key'] ?? null) === $key && (!array_key_exists('version', $w) || $w['version'] === null || $w['version'] == $ver)) { $want = true; break; }
                }
                if (!$want) continue;
            }
            $sc = $i['scope'];
            $reason = null;
            if (isset($i['problem'])) $reason = $i['problem'];
            elseif ($i['params'] === null) $reason = 'nội dung không có ở sổ đăng ký (ở module chủ) — chưa tính được';
            elseif (!empty($sc['branchCodes']) && !TGS_POS_Promo_Js::truthy($branch)) $reason = 'chính sách giới hạn chi nhánh — cần branchCode';
            elseif (!empty($sc['branchCodes']) && !in_array($branch, $sc['branchCodes'], true)) $reason = 'ngoài phạm vi chi nhánh';
            elseif (!empty($sc['channels']) && !TGS_POS_Promo_Js::truthy($channel)) $reason = 'chính sách giới hạn kênh — cần channel';
            elseif (!empty($sc['channels']) && !in_array($channel, $sc['channels'], true)) $reason = 'ngoài phạm vi kênh';
            if ($reason !== null) { $skipped[] = ['key' => $key, 'version' => $ver, 'reason' => $reason]; continue; }
            $avail = isset($opts['availability']) ? call_user_func($opts['availability'], $i['def'], ['branchCode' => $branch, 'docDate' => $doc_date]) : [];
            $avail = is_array($avail) ? self::to_array($avail) : [];
            if (TGS_POS_Promo_Js::truthy($avail['skip'] ?? null)) { $skipped[] = ['key' => $key, 'version' => $ver, 'reason' => $avail['skip']]; continue; }
            $id = $i['ruleContract'];
            $p = $i['params'];
            $free = [];
            foreach ($lines as $l) if (!isset($taken[self::lk($l)])) $free[] = $l;
            $choice = $req['giftChoice'][$key] ?? null;
            $ctx = $context;
            if ($choice !== null && $choice !== false) $ctx['giftChoice'] = $choice;
            $result = self::evaluate($id, $p, ['lines' => $free, 'context' => $ctx]);
            if (isset($result['pendingChoice'])) {
                $pc = $result['pendingChoice'];
                $pending_choices[] = ['key' => $key, 'version' => $ver] + $pc;
                $skipped[] = ['key' => $key, 'version' => $ver, 'reason' => $pc['problem'] ?? ('chờ chọn ' . TGS_POS_Promo_Js::str($pc['choose']) . ' món quà')];
                continue;
            }
            if (!empty($result['indeterminate'])) { $skipped[] = ['key' => $key, 'version' => $ver, 'reason' => self::explain($id, $p, $result)]; continue; }
            $gift = $result['gifts'] ?? [];
            $disc = $result['discounts'] ?? [];
            if (!$gift && !$disc) {
                $by = [];
                foreach ($req_lines as $l) if (isset($taken[self::lk($l)])) $by[] = $taken[self::lk($l)];
                $by = self::uniq($by);
                $skipped[] = ['key' => $key, 'version' => $ver, 'reason' => self::explain($id, $p, $result) . ($by ? ' (dòng đã được chương trình áp riêng ' . implode(', ', $by) . ' dùng)' : '')];
                continue;
            }
            $pp = $param_of($i);
            if (TGS_POS_Promo_Js::truthy($pp['exclusive'] ?? null)) {
                $tk = array_key_exists('touched', $result) ? $result['touched'] : self::col($disc, 'lineKey');
                foreach ($tk as $lk) $taken['k' . (string) $lk] = $key;
            }
            if (array_key_exists('legalCapPct', $pp) && empty($result['selfCapped'])) $cap_of['k' . $key] = $pp['legalCapPct'];
            $ref = ['key' => $key, 'version' => $ver, 'hash' => $i['contentHash'], 'policyId' => $i['policyId']];
            $a = ['policyRef' => $ref, 'ruleContract' => $id, 'result' => $result, 'explain' => self::explain($id, $p, $result), 'treatment' => self::treatment($id, $result)];
            if (TGS_POS_Promo_Js::truthy($avail['info']['quota'] ?? null)) $a['quota'] = $avail['info']['quota'];
            $rc = $p['requireCustomer'] ?? null;
            if (is_array($rc) && count($rc)) $a['requireCustomer'] = array_map(static function ($x) { return TGS_POS_Promo_Js::str($x); }, $rc);
            $applied[] = $a;
            $list_of = static function ($k) use ($p) {
                $v = $p[$k] ?? null;
                return is_array($v) ? array_map(static function ($x) { return TGS_POS_Promo_Js::str($x); }, $v) : [];
            };
            $no_vat_gifts = array_merge($list_of('zGifts'), $list_of('noVatGifts'));
            $no_vat_items = $list_of('noVatItems');
            foreach ($gift as $g) {
                $row = $g + ['isGift' => true];
                if (in_array($g['sku'], $no_vat_gifts, true)) { $row['z'] = true; $row['xuatVat'] = false; }
                $row['policyRef'] = ['key' => $key, 'version' => $ver, 'line' => 'gift'];
                $gifts[] = $row;
            }
            $plan_of = [];
            foreach ($lines as $l) $plan_of[self::lk($l)] = $l['lots'] ?? null;
            foreach ($disc as $x) {
                $row = $x;
                if (isset($x['lots']) && isset($plan_of[self::lk($x)])) $row['plan'] = $plan_of[self::lk($x)];
                if (in_array($x['sku'], $no_vat_items, true)) $row['xuatVat'] = false;
                $row['policyRef'] = ['key' => $key, 'version' => $ver, 'line' => 'discount'];
                $discounts[] = $row;
            }
        }
        $capped = [];
        $gross_of = [];
        foreach ($req_lines as $l) {
            $gross_of[self::lk($l)] = array_key_exists('price', $l) ? TGS_POS_Promo_Js::round(($l['qty'] ?? 0) * ($l['price'] ?? 0)) : null;
        }
        foreach (self::uniq(self::col($discounts, 'lineKey')) as $lk) {
            $idx = [];
            foreach ($discounts as $n => $d) {
                $ck = 'k' . $d['policyRef']['key'];
                if ($d['lineKey'] === $lk && array_key_exists($ck, $cap_of) && $cap_of[$ck] !== null) $idx[] = $n;
            }
            $g = $gross_of['k' . (string) $lk] ?? null;
            if (!$idx || $g === null) continue;
            $pct = TGS_POS_Promo_Js::min_of(array_map(static function ($n) use ($discounts, $cap_of) { return $cap_of['k' . $discounts[$n]['policyRef']['key']]; }, $idx));
            $over = self::sum($idx, static function ($n) use ($discounts) { return $discounts[$n]['amount']; }) - floor(($g * $pct) / 100);
            foreach (array_reverse($idx) as $n) {
                if ($over <= 0) break;
                $cut = min($discounts[$n]['amount'], $over);
                $capped[] = ['lineKey' => $lk, 'key' => $discounts[$n]['policyRef']['key'], 'before' => $discounts[$n]['amount'], 'after' => $discounts[$n]['amount'] - $cut, 'capPct' => $pct];
                $discounts[$n]['amount'] -= $cut;
                $over -= $cut;
            }
        }
        $final = array_values(array_filter($discounts, static function ($d) { return $d['amount'] > 0; }));
        $refs = array_map(static function ($a) { return $a['policyRef']; }, $applied);
        $out = ['docDate' => $doc_date, 'applied' => $applied, 'skipped' => $skipped, 'policyRefs' => $refs, 'gifts' => $gifts, 'discounts' => $final];
        if ($capped) $out['capped'] = $capped;
        if ($pending_choices) $out['pendingChoices'] = $pending_choices;
        return $out;
    }
}
