<?php
// [2026-12-25 Võ Hoàng] G7 — WP tính lại khuyến mại của đơn shop nguồn `local` bằng luật Core bản PHP trước khi ghi sổ (đóng góp)
/**
 * KIỂM LẠI KHUYẾN MẠI KHI NHẬN ĐƠN (kế hoạch KE-HOACH-DOC-LAP-KE-TOAN G7). Hàm thuần: không CSDL, không đồng hồ (người gọi truyền vào).
 *
 * Máy bán shop `local` tính khuyến mại tại chỗ (pos-core promo-core). WP không tin số máy gửi:
 *  1. Bản chương trình: mọi dòng quà / dòng giảm mang policyRef phải có trong draft.policyRefs cùng bản, và bản đó (mã × bản × băm) còn
 *     ở bảng mạng (TGS_POS_Promo_Store::live_defs). Khác → 422 PROMO_CHANGED (máy tải lại bộ chương trình rồi tính lại).
 *  2. Tính lại bằng TGS_POS_Promo_Core::evaluate_policies — cùng thân máy gửi Core (coreEvaluateBody): dòng không quà, không giảm tay,
 *     SL × tỉ lệ ĐVT, đơn giá ÷ tỉ lệ làm tròn; policies = các mã trên đơn (kèm bản); giftChoice = mã quà đang có trên đơn theo chương trình
 *     (như Core giftChoiceOf); giờ / thứ theo đồng hồ máy chủ.
 *  3. Quà: như Core giftOverOf (NT-BH-100) — tặng thừa / sai món / chọn thừa → 422 PROMO_INVALID. Chặt hơn Core: quà của chương trình
 *     không áp được cho giỏ (Core bỏ qua, "không kết luận") cũng chặn — shop local không có Core đứng sau.
 *  4. Tiền giảm: tiền giảm theo chương trình của từng dòng ≤ tiền giảm tính lại của dòng đó (tổng các chương trình, như máy bán cộng).
 *     Chặt hơn Core (Core không kiểm lại tiền giảm của đơn có mạng) — shop local không có Core đứng sau nên WP phải kiểm. Lệch 1 đồng là chặn.
 *  5. Khách bắt buộc (NT-BH-133): chương trình áp được mà đơn thiếu trường khách → 422 PROMO_CUSTOMER_REQUIRED.
 * Trừ hạn mức làm riêng trong giao dịch ghi sổ (TGS_POS_Promo_Store::consume).
 */

if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/class-tgs-pos-promo-core.php';

final class TGS_POS_Promo_Check
{
    const CUSTOMER_FIELDS = ['phone', 'name', 'address', 'taxCode', 'email', 'birthday'];
    const CUSTOMER_LABEL = ['phone' => 'SĐT', 'name' => 'Tên khách', 'address' => 'Địa chỉ', 'taxCode' => 'MST', 'email' => 'Email', 'birthday' => 'Ngày sinh'];

    private static function r4($n)
    {
        return TGS_POS_Promo_Js::r4((float) $n);
    }

    /** Dòng quà theo chương trình Core (không quà tay / quà đổi điểm). */
    public static function is_program_gift(array $l)
    {
        if (empty($l['isGift']) || empty($l['policyRef']['key'])) return false;
        $gk = (string) ($l['giftKey'] ?? '');
        if (strpos($gk, 'tay:') === 0 || strpos($gk, 'lp:') === 0) return false;
        return !(class_exists('TGS_POS_Order_Rules') && method_exists('TGS_POS_Order_Rules', 'is_manual_gift') && TGS_POS_Order_Rules::is_manual_gift($l));
    }

    /** Dòng giảm theo chương trình (có promoDiscount > 0, không giảm tay). */
    public static function is_program_discount(array $l)
    {
        return empty($l['isGift']) && !isset($l['manualDiscount']) && (float) ($l['promoDiscount'] ?? 0) > 0;
    }

    /**
     * @param array $draft OrderDraft
     * @param array $ratio lineId → tỉ lệ ĐVT (kết quả luật G5)
     * @param array $defs  bản đang chạy (TGS_POS_Promo_Store::live_defs)
     * @param array $ctx   branch, docDate, at {time, weekday}, availability (mã → []|skip|info), channelKind (mã kênh → online|offline),
     *                     with_classes / with_lots [2026-12-30] (điền nhóm / nhãn / lô — TGS_POS_Promo_Store::context_opts)
     * @return array|null null = đạt; không thì ['code', 'message', 'status', 'details']
     */
    public static function check(array $draft, array $ratio, array $defs, array $ctx)
    {
        $lines = array_values(array_filter((array) ($draft['lines'] ?? []), 'is_array'));
        $gifts = [];
        $disc = [];
        $used = [];
        foreach ($lines as $l) {
            $g = self::is_program_gift($l);
            $d = self::is_program_discount($l);
            if (!$g && !$d) continue;
            $ref = is_array($l['policyRef'] ?? null) ? $l['policyRef'] : null;
            if (!$ref || !is_string($ref['key'] ?? null) || $ref['key'] === '') {
                // Dòng giảm không mang chương trình: luật G5 đã chặn (DISCOUNT_INVALID); để chắc, coi là sai.
                return self::fail('PROMO_INVALID', 'Dòng ' . ($l['sku'] ?? '') . ' có tiền giảm mà không gắn chương trình khuyến mại.', ['kind' => 'discount', 'items' => [['lineId' => (string) ($l['lineId'] ?? ''), 'sku' => (string) ($l['sku'] ?? '')]]]);
            }
            $used[$ref['key']] = (int) ($ref['version'] ?? 0);
            if ($g) $gifts[] = $l;
            if ($d) $disc[] = $l;
        }
        if (!$used) return null;

        // 1. Bản chương trình.
        $sent = [];
        foreach ((array) ($draft['policyRefs'] ?? []) as $p) {
            if (is_array($p) && is_string($p['key'] ?? null)) $sent[$p['key']] = ['version' => (int) ($p['version'] ?? 0), 'hash' => (string) ($p['hash'] ?? '')];
        }
        $have = [];
        foreach ($defs as $d) {
            $d = (array) $d;
            $have[$d['policyKey'] . '@' . (int) $d['version']] = (string) $d['contentHash'];
        }
        $changed = [];
        ksort($used, SORT_STRING);
        foreach ($used as $key => $ver) {
            $s = $sent[$key] ?? null;
            $h = $have[$key . '@' . $ver] ?? null;
            if (!$s || $s['version'] !== $ver || $h === null || $s['hash'] !== $h) $changed[] = ['key' => $key, 'version' => $ver];
        }
        if ($changed) {
            return self::fail('PROMO_CHANGED', 'Chương trình khuyến mại đã đổi bản hoặc không còn: ' . implode(', ', array_column($changed, 'key')) . ' — máy tải lại chương trình, tính lại khuyến mại rồi thanh toán lại.', ['items' => $changed]);
        }

        // 2. Tính lại.
        $choice = [];
        foreach ($gifts as $l) {
            if ((float) $l['unitQty'] <= 0) continue;
            $choice[$l['policyRef']['key']][(string) $l['sku']] = true;
        }
        $gc = [];
        foreach ($choice as $k => $m) { $s = array_keys($m); sort($s, SORT_STRING); $gc[$k] = array_map('strval', $s); }
        $c = is_array($draft['customer'] ?? null) ? $draft['customer'] : [];
        $req = ['docDate' => (string) $ctx['docDate'], 'branchCode' => (string) $ctx['branch'], 'at' => $ctx['at'], 'orderType' => 'retail', 'lines' => []];
        if (!empty($ctx['channel'])) {
            $req['channel'] = (string) $ctx['channel'];
            if (!empty($ctx['channelKind'])) $req['channelKind'] = (string) $ctx['channelKind'];
        } else {
            $req['channel'] = 'pos';
        }
        $cust = [];
        if (!empty($c['birthday']) && is_string($c['birthday'])) $cust['birthday'] = $c['birthday'];
        if (!empty($c['memberLevel']) && is_string($c['memberLevel'])) $cust['memberLevel'] = $c['memberLevel'];
        if ($cust) $req['customer'] = $cust;
        if ($gc) $req['giftChoice'] = $gc;
        $pol = [];
        foreach ($used as $k => $v) $pol[] = ['key' => (string) $k, 'version' => $v];
        $req['policies'] = $pol;
        foreach ($lines as $l) {
            if (!empty($l['isGift']) || isset($l['manualDiscount']) || (float) ($l['unitQty'] ?? 0) <= 0) continue;
            $r = (float) ($ratio[(string) $l['lineId']] ?? 1);
            $req['lines'][] = ['lineKey' => (string) $l['lineId'], 'sku' => (string) $l['sku'], 'qty' => (float) $l['unitQty'] * $r, 'price' => TGS_POS_Promo_Js::round((int) $l['clientUnitPrice'] / $r)];
        }
        $av = (array) ($ctx['availability'] ?? []);
        $ev = TGS_POS_Promo_Core::evaluate_policies($defs, $req, ['availability' => static function ($def) use ($av) {
            $k = is_array($def) ? ($def['policyKey'] ?? '') : '';
            return $av[$k] ?? [];
        }] + self::context_opts($ctx));

        // 3. Quà (giftOverOf của Core).
        $over = self::gift_over($gifts, $ratio, $ev);
        // Chặt hơn Core: Core "không kết luận" khi chương trình bị bỏ qua (Core còn các lớp kiểm khác phía sau). Shop local không có Core đứng
        // sau → quà của chương trình KHÔNG áp được cho giỏ này (chưa đủ điều kiện, sai chi nhánh / kênh / giờ, hết hạn mức BH12…) là sai.
        $applied = [];
        foreach ($ev['applied'] as $a) $applied[$a['policyRef']['key']] = true;
        foreach ((array) ($ev['pendingChoices'] ?? []) as $p) $applied[$p['key']] = true;
        foreach ($gifts as $l) {
            $k = (string) $l['policyRef']['key'];
            if (isset($applied[$k]) || (float) $l['unitQty'] <= 0) continue;
            $why = 'chương trình không áp được cho giỏ này';
            foreach ($ev['skipped'] as $sk) if ($sk['key'] === $k) { $why = 'chương trình không áp được: ' . $sk['reason']; break; }
            $over[] = ['key' => $k, 'sku' => (string) $l['sku'], 'sent' => self::r4((float) $l['unitQty'] * (float) ($ratio[(string) $l['lineId']] ?? 1)), 'entitled' => 0, 'why' => $why];
        }
        if ($over) {
            $txt = implode('; ', array_map(static function ($o) { return $o['key'] . ' — ' . $o['sku'] . ': ' . $o['why']; }, $over));
            return self::fail('PROMO_INVALID', 'Quà khuyến mại không khớp chương trình: ' . $txt . '. Máy tính lại khuyến mại rồi thanh toán lại.', ['kind' => 'gift', 'items' => $over]);
        }

        // 4. Tiền giảm từng dòng ≤ tiền giảm tính lại.
        $calc = [];
        foreach ($ev['discounts'] as $d) $calc[(string) $d['lineKey']] = ($calc[(string) $d['lineKey']] ?? 0) + $d['amount'];
        $bad = [];
        foreach ($disc as $l) {
            $sentAmt = (int) $l['promoDiscount'];
            $max = (int) TGS_POS_Promo_Js::round($calc[(string) $l['lineId']] ?? 0);
            if ($sentAmt > $max) $bad[] = ['lineId' => (string) $l['lineId'], 'sku' => (string) $l['sku'], 'sent' => $sentAmt, 'entitled' => $max, 'key' => (string) $l['policyRef']['key']];
        }
        if ($bad) {
            $txt = implode('; ', array_map(static function ($b) { return $b['sku'] . ' giảm ' . TGS_POS_Promo_Js::vnd($b['sent']) . 'đ, chương trình chỉ cho ' . TGS_POS_Promo_Js::vnd($b['entitled']) . 'đ'; }, $bad));
            return self::fail('PROMO_INVALID', 'Tiền giảm khuyến mại không khớp chương trình: ' . $txt . '. Máy tính lại khuyến mại rồi thanh toán lại.', ['kind' => 'discount', 'items' => $bad]);
        }

        // 5. Khách bắt buộc của chương trình có dòng trên đơn.
        $miss = [];
        foreach ($ev['applied'] as $a) {
            $k = $a['policyRef']['key'];
            if (!isset($used[$k]) || empty($a['requireCustomer'])) continue;
            $m = [];
            foreach (array_unique($a['requireCustomer']) as $f) {
                if (in_array($f, self::CUSTOMER_FIELDS, true) && trim((string) ($c[$f] ?? '')) === '') $m[] = $f;
            }
            if ($m) $miss[] = ['key' => $k, 'missing' => $m];
        }
        if ($miss) {
            $txt = implode('; ', array_map(static function ($x) { return $x['key'] . ' cần ' . implode(', ', array_map(static function ($f) { return self::CUSTOMER_LABEL[$f]; }, $x['missing'])); }, $miss));
            return self::fail('PROMO_CUSTOMER_REQUIRED', 'Chương trình yêu cầu đủ thông tin khách: ' . $txt . '. Chọn hoặc bổ sung khách rồi thanh toán lại.', ['items' => $miss]);
        }
        return null;
    }

    // [2026-12-30 Võ Hoàng] G7 — khoá quà Z (bill Z) như checkGifts của kế toán: tính lại quà đúng bản chương trình trên đơn (đóng góp)
    /**
     * Khoá "<chương trình>|<mã quà>" của quà bỏ tích Xuất VAT mà luật Core tính ra cho đúng giỏ — như checkGifts + zGiftKeysOf của kế toán
     * (modules/pos/api/gift-check.ts): dòng kiểm = checkLinesOfDraft (SL × unitRatio của dòng nháp, giá ÷ unitRatio làm tròn 4 số); không có quà theo chương trình → [];
     * không có hàng mua → null (không kết luận); policies = mã các chương trình có quà (≤ 50, kèm bản trên đơn); giftChoice = mã quà trên đơn.
     * Như kế toán: không gửi loại kênh, không mã giảm giá. Luật lỗi → null.
     * @param array $ctx branch, docDate, channel, at, availability
     * @return string[]|null
     */
    public static function z_gift_keys(array $draft, array $defs, array $ctx)
    {
        $sent = [];
        $buy = [];
        foreach ((array) ($draft['lines'] ?? []) as $l) {
            if (!is_array($l)) continue;
            // Như kế toán checkLinesOfDraft: tỉ lệ = unitRatio của dòng nháp (máy bán không gửi → 1), không phải tỉ lệ ĐVT của danh mục.
            $r = isset($l['unitRatio']) && is_numeric($l['unitRatio']) && (float) $l['unitRatio'] > 0 ? (float) $l['unitRatio'] : 1.0;
            $qty = self::r4((float) ($l['unitQty'] ?? 0) * $r);
            if (!empty($l['isGift'])) {
                if (self::is_program_gift($l) && $qty > 0) $sent[(string) $l['policyRef']['key']][(string) $l['sku']] = true;
                continue;
            }
            if ($qty > 0) $buy[] = ['lineKey' => (string) $l['lineId'], 'sku' => (string) $l['sku'], 'qty' => $qty, 'price' => max(0, self::r4((float) ($l['clientUnitPrice'] ?? 0) / $r))];
        }
        if (!$sent) return [];
        if (!$buy) return null;
        $versions = [];
        foreach ((array) ($draft['policyRefs'] ?? []) as $p) {
            if (is_array($p) && is_string($p['key'] ?? null) && !empty($p['version'])) $versions[$p['key']] = (int) $p['version'];
        }
        $choice = [];
        $pol = [];
        foreach (array_slice(array_keys($sent), 0, 50) as $k) {
            $k = (string) $k;
            $pol[] = isset($versions[$k]) ? ['key' => $k, 'version' => $versions[$k]] : ['key' => $k];
        }
        foreach ($sent as $k => $m) { $s = array_map('strval', array_keys($m)); sort($s, SORT_STRING); $choice[(string) $k] = $s; }
        $req = ['docDate' => (string) $ctx['docDate'], 'branchCode' => (string) $ctx['branch'], 'lines' => $buy, 'orderType' => 'retail', 'policies' => $pol, 'giftChoice' => $choice];
        if (!empty($ctx['channel'])) $req['channel'] = (string) $ctx['channel'];
        if (!empty($ctx['at'])) $req['at'] = $ctx['at'];
        $av = (array) ($ctx['availability'] ?? []);
        try {
            $ev = TGS_POS_Promo_Core::evaluate_policies($defs, $req, ['availability' => static function ($def) use ($av) {
                $k = is_array($def) ? ($def['policyKey'] ?? '') : '';
                return $av[$k] ?? [];
            }] + self::context_opts($ctx));
        } catch (Throwable $e) {
            return null; // như kế toán: luật không tính được → không gắn thêm, không chặn bán
        }
        return class_exists('TGS_POS_Bill_Z') ? TGS_POS_Bill_Z::z_gift_keys_of((array) ($ev['gifts'] ?? [])) : [];
    }

    /** giftOverOf của Core (modules/pos/api/domain/gift-check.ts): quà gửi theo chương trình × mã (ĐVT nhỏ nhất) so với Core tính lại. */
    public static function gift_over(array $gifts, array $ratio, array $ev)
    {
        $sent = [];
        foreach ($gifts as $l) {
            $q = self::r4((float) $l['unitQty'] * (float) ($ratio[(string) $l['lineId']] ?? 1));
            if ($q <= 0) continue;
            $k = (string) $l['policyRef']['key'];
            $s = (string) $l['sku'];
            $sent[$k][$s] = self::r4(($sent[$k][$s] ?? 0) + $q);
        }
        $applied = [];
        foreach ($ev['applied'] as $a) $applied[$a['policyRef']['key']] = true;
        $ent = [];
        foreach ($ev['gifts'] as $g) $ent[$g['policyRef']['key'] . '|' . $g['sku']] = self::r4(($ent[$g['policyRef']['key'] . '|' . $g['sku']] ?? 0) + $g['qty']);
        $keys = array_keys($sent);
        usort($keys, ['TGS_POS_Promo_Js', 'locale_compare']);
        $out = [];
        foreach ($keys as $key) {
            $by = $sent[$key];
            $skus = array_keys($by);
            usort($skus, ['TGS_POS_Promo_Js', 'locale_compare']);
            $pc = null;
            foreach ((array) ($ev['pendingChoices'] ?? []) as $p) if ($p['key'] === $key && !empty($p['problem'])) { $pc = $p; break; }
            if ($pc) {
                $opt = [];
                foreach ($pc['options'] as $o) $opt[$o['sku']] = $o['qty'];
                $in = array_filter($skus, static function ($s) use ($opt) { return isset($opt[$s]); });
                $wrong = (bool) preg_match('/không có trong danh sách quà/u', (string) $pc['problem']);
                $why = $pc['problem'] . ' (được chọn ' . TGS_POS_Promo_Js::str($pc['choose']) . ' món)';
                foreach ($skus as $sku) {
                    $e = $opt[$sku] ?? 0;
                    $qty = $by[$sku];
                    if (($wrong && !isset($opt[$sku])) || count($in) > $pc['choose']) $out[] = ['key' => $key, 'sku' => $sku, 'sent' => $qty, 'entitled' => $e, 'why' => $why];
                    elseif (isset($opt[$sku]) && $qty > $e + 1e-9) $out[] = ['key' => $key, 'sku' => $sku, 'sent' => $qty, 'entitled' => $e, 'why' => 'tặng ' . TGS_POS_Promo_Js::str($qty) . ', chương trình chỉ cho ' . TGS_POS_Promo_Js::str($e)];
                }
                continue;
            }
            if (!isset($applied[$key])) continue;
            foreach ($skus as $sku) {
                $e = $ent[$key . '|' . $sku] ?? 0;
                $qty = $by[$sku];
                if ($qty > $e + 1e-9) $out[] = ['key' => $key, 'sku' => $sku, 'sent' => $qty, 'entitled' => $e, 'why' => $e > 0 ? 'tặng ' . TGS_POS_Promo_Js::str($qty) . ', chương trình chỉ cho ' . TGS_POS_Promo_Js::str($e) : 'mã quà không thuộc kết quả chương trình'];
            }
        }
        return $out;
    }

    // [2026-12-30 Võ Hoàng] G7 — điền nhóm / nhãn / lô của dòng như Core (withClasses / withLots) khi người gọi có dữ liệu cầu nối đã kéo (đóng góp)
    /** $ctx['with_classes'] / $ctx['with_lots']: callable(array $lines): array — không có → chương trình nhóm / nhãn / lô "không kết luận" như cũ. */
    private static function context_opts(array $ctx)
    {
        $o = [];
        foreach (['with_classes', 'with_lots'] as $k) if (isset($ctx[$k]) && is_callable($ctx[$k])) $o[$k] = $ctx[$k];
        return $o;
    }

    private static function fail($code, $message, $details)
    {
        return ['code' => $code, 'message' => $message, 'status' => 422, 'details' => $details];
    }
}
