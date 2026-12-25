<?php
if (!defined('ABSPATH')) exit;
// [2026-12-25 Võ Hoàng] G8 — luật hoàn / đổi của kế toán bản PHP cho shop nguồn `local` (chốt anh Hoàng 25/12 ý 3) (đóng góp)
/**
 * Bản PHP của pos-core returnRules.ts (chép từ computeReturn của module pos kế toán — open-ketoan modules/pos/api/domain/returns.ts).
 * Hàm thuần, không I/O. Giỏ mẫu tests/golden-carts/tra-mau.json (TS sinh) giữ hai bên khớp từng đồng (tests/test-tra-mau.php).
 *
 * Đầu vào / đầu ra như TS (mảng thay đối tượng): check($input) → ['lines', 'refundTotal', 'net', 'tax', 'late', 'deadline', 'methodCode']
 * hoặc ['problem' => ['kind', 'reason', 'message', 'details'?]].
 */
final class TGS_POS_Return_Rules
{
    const KIND = ['TM' => 'cash', 'CK' => 'transfer', 'QR' => 'qr', 'POS' => 'card', 'VOUCHER' => 'voucher', 'CONGNO' => 'credit', 'DOI_TRU' => 'offset'];

    /** Làm tròn nửa xa số 0 (roundMoney). */
    public static function round_money($v)
    {
        $r = floor(abs($v) + 0.5);
        return $v < 0 ? -$r : $r;
    }

    public static function payment_kind($code)
    {
        return self::KIND[strtoupper((string) $code)] ?? 'transfer';
    }

    public static function is_offset($code)
    {
        return self::payment_kind($code) === 'offset' || strtolower((string) $code) === 'doi_tru';
    }

    /** Số như JS in ra (`${n}`): nguyên → không phần thập phân; lẻ → biểu diễn ngắn nhất. */
    public static function js_num($n)
    {
        if (is_int($n)) return (string) $n;
        if (is_float($n) && floor($n) === $n && abs($n) < 1e15) return (string) (int) $n;
        return (string) json_encode($n);
    }

    /** Dòng trả được (returnableRuleLines). */
    public static function returnable(array $lines, array $done)
    {
        $out = [];
        foreach ($lines as $l) {
            $d = $done[$l['lineId']] ?? ['qty' => 0, 'refund' => 0, 'net' => 0];
            $r = ['lineId' => $l['lineId'], 'sku' => $l['sku'], 'name' => $l['name'], 'unitName' => $l['unitName'], 'unitRatio' => $l['unitRatio'], 'isGift' => $l['isGift']];
            if (array_key_exists('promotionId', $l)) $r['promotionId'] = $l['promotionId'];
            if (array_key_exists('policyKey', $l)) $r['policyKey'] = $l['policyKey'];
            $r += ['soldQty' => $l['soldQty'], 'returnedQty' => $d['qty'], 'returnableQty' => !empty($l['loyaltyGift']) ? 0 : max(0, $l['soldQty'] - $d['qty']),
                'lineTotal' => $l['net'] + $l['tax'], 'refundedAmount' => $d['refund']];
            if (!empty($l['loyaltyGift'])) $r += ['loyaltyGift' => true, 'notReturnable' => 'LOYALTY_GIFT'];
            if (!empty($l['manualGift'])) $r['manualGift'] = true;
            if (!empty($l['isGift']) && !empty($l['giftKey'])) $r['giftKey'] = $l['giftKey'];
            $out[] = $r;
        }
        return $out;
    }

    private static function refund_of(array $l, $qty)
    {
        if (!($qty > 0)) return 0;
        if ($l['returnedQty'] + $qty >= $l['soldQty']) return $l['lineTotal'] - $l['refundedAmount'];
        return self::round_money(($l['lineTotal'] * $qty) / $l['soldQty']);
    }

    private static function split_of(array $line, array $done, $qty, $refund)
    {
        $net = $done['qty'] + $qty >= $line['soldQty'] ? $line['net'] - $done['net'] : self::round_money($refund / (1 + $line['taxRate'] / 100));
        return ['net' => $net, 'tax' => $refund - $net];
    }

    private static function utc_day($d)
    {
        return gmmktime(0, 0, 0, (int) substr($d, 5, 2), (int) substr($d, 8, 2), (int) substr($d, 0, 4));
    }

    public static function days_between($business_date, $today)
    {
        return (int) round((self::utc_day($today) - self::utc_day($business_date)) / 86400);
    }

    public static function deadline_of($business_date, $days)
    {
        return gmdate('Y-m-d', self::utc_day($business_date) + (int) $days * 86400);
    }

    /** Quà vượt suất phải trả kèm (giftReturnsRequired). @return array<string, float|int> lineId → SL tối thiểu */
    public static function gift_returns_required(array $lines, array $qty, array $policy_skus)
    {
        $out = [];
        $group_of = static function ($l) {
            if (empty($l['isGift']) || !empty($l['loyaltyGift'])) return null;
            if (!empty($l['manualGift'])) return 't:';
            if (array_key_exists('promotionId', $l)) return 'p:' . self::js_num($l['promotionId']);
            if (!empty($l['policyKey'])) return 'k:' . $l['policyKey'];
            return null;
        };
        $groups = [];
        foreach ($lines as $l) {
            $g = $group_of($l);
            if ($g !== null && !in_array($g, $groups, true)) $groups[] = $g;
        }
        $q = static function ($id) use ($qty) { return $qty[$id] ?? 0; };
        foreach ($groups as $group) {
            $skus = ($group === 't:' || strpos($group, 'p:') === 0) ? null : ($policy_skus[substr($group, 2)] ?? null);
            $mains = array_values(array_filter($lines, static function ($l) use ($skus) { return empty($l['isGift']) && (!$skus || in_array($l['sku'], $skus, true)); }));
            $sold = 0;
            foreach ($mains as $l) $sold += $l['soldQty'];
            if ($sold <= 0) continue;
            $kept = 0;
            foreach ($mains as $l) $kept += $l['soldQty'] - $l['returnedQty'] - $q($l['lineId']);
            $gifts = array_values(array_filter($lines, static function ($l) use ($group_of, $group) { return $group_of($l) === $group; }));
            $gift_sold = 0;
            foreach ($gifts as $l) $gift_sold += $l['soldQty'];
            $entitled = $group === 't:' ? ($kept > 0 ? $gift_sold : 0) : floor(($gift_sold * max(0, $kept)) / $sold);
            $excess = 0;
            foreach ($gifts as $l) $excess += $l['soldQty'] - $l['returnedQty'] - $q($l['lineId']);
            $excess -= $entitled;
            foreach ($gifts as $g) {
                if ($excess <= 0) break;
                $take = min($g['soldQty'] - $g['returnedQty'] - $q($g['lineId']), $excess);
                if ($take > 0) $out[$g['lineId']] = $q($g['lineId']) + $take;
                $excess -= $take;
            }
        }
        return $out;
    }

    private static function cross_off_message($order_branch, $name)
    {
        $shop = $name !== null && $name !== '' && $name !== $order_branch ? $order_branch . ' (' . $name . ')' : $order_branch;
        return 'Đơn mua ở ' . $shop . ' — cửa hàng này không nhận trả / đổi hàng của cửa hàng khác, mời khách ra ' . $order_branch
            . ' hoặc bấm "Gửi yêu cầu trả / đổi khác shop" chờ kế toán trưởng duyệt';
    }

    private static function other_shop($order_branch, $order_tax, $here, $here_tax, $cross, $order_name)
    {
        if ($order_branch === $here) return null;
        if (is_array($cross) && !(!empty($cross['enabled']) && !in_array($here, (array) ($cross['offShops'] ?? []), true))) {
            $details = ['orderBranch' => $order_branch];
            if ($order_name !== null && $order_name !== '') $details['orderBranchName'] = $order_name;
            $details += ['cause' => 'CROSS_SHOP_OFF', 'branch' => $here, 'scope' => !empty($cross['enabled']) ? 'shop' : 'all', 'approvable' => true];
            return ['kind' => 'conflict', 'reason' => 'POS_RETURN_OTHER_SHOP', 'message' => self::cross_off_message($order_branch, $order_name), 'details' => $details];
        }
        $a = trim((string) ($order_tax ?? ''));
        $b = trim((string) ($here_tax ?? ''));
        $missing = array_merge($a !== '' ? [] : [$order_branch], $b !== '' ? [] : [$here]);
        if ($missing) {
            return ['kind' => 'conflict', 'reason' => 'POS_RETURN_OTHER_SHOP',
                'message' => 'Đơn của cửa hàng ' . $order_branch . ': chưa khai MST chi nhánh ' . implode(', ', $missing) . ' ở Danh mục chi nhánh — chỉ trả khác cửa hàng khi hai cửa hàng cùng mã số thuế',
                'details' => ['orderBranch' => $order_branch, 'cause' => 'TAX_CODE_MISSING', 'branches' => $missing]];
        }
        if ($a !== $b) {
            return ['kind' => 'conflict', 'reason' => 'POS_RETURN_OTHER_SHOP',
                'message' => 'Đơn của cửa hàng ' . $order_branch . ' khác mã số thuế với cửa hàng ' . $here . ' — mang về trả ở cửa hàng cùng MST',
                'details' => ['orderBranch' => $order_branch, 'cause' => 'TAX_CODE_DIFFERENT']];
        }
        return null;
    }

    /** sameApprovedLines: dòng phiếu trả khớp yêu cầu đã duyệt (SL theo dòng × tình trạng, không thừa / thiếu). */
    public static function same_approved_lines(array $approved, array $draft)
    {
        $norm = static function ($ls) {
            $m = [];
            foreach ($ls as $l) {
                $k = $l['lineId'] . '|' . ($l['condition'] ?? 'good');
                $m[$k] = ($m[$k] ?? 0) + $l['qty'];
            }
            return $m;
        };
        $a = $norm($approved);
        $b = $norm($draft);
        if (count($a) !== count($b)) return false;
        foreach ($a as $k => $v) {
            if (!array_key_exists($k, $b) || abs($b[$k] - $v) > 1e-9) return false;
        }
        return true;
    }

    private static function fail($kind, $reason, $message, $details = null)
    {
        $p = ['kind' => $kind, 'reason' => $reason, 'message' => $message];
        if ($details !== null) $p['details'] = $details;
        return ['problem' => $p];
    }

    /** computeReturnRules. */
    public static function check(array $in)
    {
        $draft = $in['draft'];
        $order = $in['order'];
        $lines = $in['lines'];
        $done = (array) ($in['done'] ?? []);
        if (($order['status'] ?? '') !== 'completed') return self::fail('conflict', 'POS_ORDER_NOT_RETURNABLE', 'Chỉ trả hàng của đơn đã hoàn tất');
        $other = self::other_shop((string) $order['branchCode'], $order['branchTaxCode'] ?? null, (string) $in['branchCode'], $in['branchTaxCode'] ?? null,
            !empty($in['crossApproved']) ? null : ($in['crossShop'] ?? null), $order['branchName'] ?? null);
        if ($other) return ['problem' => $other];
        $tax_code = trim((string) ($order['buyerTaxCode'] ?? ''));
        if ($tax_code !== '') return self::fail('conflict', 'POS_RETURN_TAX_INVOICE', 'Đơn đã xuất hoá đơn cho MST ' . $tax_code . ' — máy bán không trả / đổi; kế toán lập phiếu trả BH11 kèm hoá đơn điều chỉnh', ['taxCode' => $tax_code]);
        if (trim((string) $draft['reason']) === '') return self::fail('validation', 'POS_RETURN_REASON', 'Thiếu lý do trả hàng');

        $method_code = null;
        if (!empty($in['exchange'])) {
            if (!self::is_offset($draft['refundMethod'])) return self::fail('validation', 'POS_REFUND_METHOD', 'Đổi hàng: tiền hàng trả phải là đối trừ (doi_tru)');
        } else {
            $m = null;
            foreach ((array) ($in['paymentMethods'] ?? []) as $x) {
                if ($x['code'] === $draft['refundMethod']) { $m = $x; break; }
            }
            $kind = $m ? self::payment_kind($m['code']) : null;
            if (!$m || ($kind !== 'cash' && $kind !== 'transfer')) {
                return self::fail('validation', 'POS_REFUND_METHOD', 'Trả tiền khách bằng tiền mặt hoặc chuyển khoản (mã ' . $draft['refundMethod'] . ' không dùng được)', ['method' => $draft['refundMethod']]);
            }
            $method_code = $m['code'];
        }

        $deadline = self::deadline_of($order['businessDate'], $in['days']);
        $late = self::days_between($order['businessDate'], $in['today']) > $in['days'];
        if ($late && empty($in['approved'])) {
            return self::fail('validation', 'POS_RETURN_EXPIRED', 'Quá hạn trả (hạn cuối ' . $deadline . '): gửi yêu cầu trả quá hạn, chờ kế toán trưởng duyệt rồi mới lập phiếu', ['deadline' => $deadline]);
        }

        $by_id = [];
        foreach ($lines as $l) $by_id[$l['lineId']] = $l;
        $avail = self::returnable($lines, $done);
        $avail_by_id = [];
        foreach ($avail as $l) $avail_by_id[$l['lineId']] = $l;
        $qty = [];
        $cond = [];
        foreach ($draft['lines'] as $x) {
            $id = $x['lineId'];
            $qty[$id] = ($qty[$id] ?? 0) + $x['qty'];
            $c = $x['condition'] ?? 'good';
            if (isset($cond[$id]) && $cond[$id] !== $c) return self::fail('validation', 'POS_RETURN_CONDITION', 'Dòng ' . $id . ': một phiếu trả chỉ một tình trạng cho mỗi dòng — phần lỗi lập phiếu trả riêng', ['lineId' => $id]);
            $cond[$id] = $c;
        }
        foreach ($qty as $line_id => $q) {
            $line_id = (string) $line_id;
            $a = $avail_by_id[$line_id] ?? null;
            if (!$a) return self::fail('validation', 'POS_RETURN_QTY', 'Dòng ' . $line_id . ' không có trong đơn', ['lineId' => $line_id]);
            if (!empty($a['loyaltyGift'])) return self::fail('validation', 'POS_RETURN_LOYALTY_GIFT', 'Dòng ' . $a['sku'] . ': quà đổi bằng điểm không trả được', ['lineId' => $line_id, 'sku' => $a['sku']]);
            if ($q > $a['returnableQty']) return self::fail('validation', 'POS_RETURN_QTY', 'Dòng ' . $a['sku'] . ': còn trả được ' . self::js_num($a['returnableQty']) . ', xin trả ' . self::js_num($q), ['lineId' => $line_id, 'returnableQty' => $a['returnableQty']]);
        }
        $need = self::gift_returns_required($avail, $qty, (array) ($in['policySkus'] ?? []));
        $missing = [];
        foreach ($need as $id => $n) {
            if (($qty[$id] ?? 0) < $n) $missing[] = ['lineId' => (string) $id, 'qty' => $n];
        }
        if ($missing) return self::fail('validation', 'POS_GIFT_REQUIRED', 'Trả hàng chính thì phải trả kèm quà vượt suất', ['gifts' => $missing]);
        if (in_array('bad', $cond, true) && empty($in['badWarehouse'])) {
            $issue = (string) ($in['badWarehouseIssue'] ?? '');
            return self::fail('validation', 'POS_RETURN_NO_BAD_WAREHOUSE',
                'Cửa hàng ' . $in['branchCode'] . ' chưa có kho hàng trả lại (loại KTL) cho hàng lỗi / hết hạn — kế toán khai kho ở Danh mục kho (DM18) rồi chọn ở Cài đặt bán hàng (BH17)' . ($issue !== '' ? ' (' . $issue . ')' : ''),
                ['branchCode' => $in['branchCode']]);
        }

        $out = [];
        $net = 0;
        $tax = 0;
        foreach ($qty as $line_id => $q) {
            $line_id = (string) $line_id;
            $l = $by_id[$line_id];
            $d = $done[$line_id] ?? ['qty' => 0, 'refund' => 0, 'net' => 0];
            $refund = self::refund_of($avail_by_id[$line_id], $q);
            $s = self::split_of($l, $d, $q, $refund);
            $c = $cond[$line_id] ?? 'good';
            $wh = $c === 'bad' ? ($in['badWarehouse'] ?? null) : (!empty($l['isGift']) ? ($in['giftWarehouse'] ?? null) : null);
            $row = array_merge($l, ['qty' => $q, 'refund' => $refund, 'refundNet' => $s['net'], 'refundTax' => $s['tax'], 'condition' => $c]);
            if ($wh) $row['warehouseCode'] = $wh;
            $out[] = $row;
            $net += $s['net'];
            $tax += $s['tax'];
        }
        return ['lines' => $out, 'refundTotal' => $net + $tax, 'net' => $net, 'tax' => $tax, 'late' => $late, 'deadline' => $deadline, 'methodCode' => $method_code];
    }
}
