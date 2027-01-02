<?php
// [2027-01-02 Võ Hoàng] G10 — voucher / đổi điểm ở shop nguồn `local`: kế toán vẫn là nguồn duy nhất, kiểm + trừ ngay lúc bán qua cầu nối (đóng góp)
/**
 * VOUCHER / ĐIỂM Ở SHOP NGUỒN `local` (kế hoạch KE-HOACH-DOC-LAP-KE-TOAN G10, chốt Q6; Khánh — chủ module voucher / điểm — đã được báo).
 *
 * Kế toán vẫn là NGUỒN DUY NHẤT của voucher / điểm: WP KHÔNG lưu số dư voucher / điểm. Đơn của shop `local` có voucher TGS / hãng
 * (`vouchers`), đổi điểm (`loyalty.redeem`) hoặc voucher đổi điểm (mã giảm giá không thuộc chương trình BH18 nào đã kéo về) thì:
 *   1. WP kiểm mọi thứ của mình như đơn thường (giá, thuế, ĐVT, quyền giảm tay, khuyến mại, hạn mức, tồn, số phiếu) — trừ phần tiền do
 *      voucher / điểm quyết định (tổng sau voucher, tiền khách trả, quà đổi điểm `lp:`), phần đó kế toán tính;
 *   2. gửi NGAY đơn sang kế toán qua cầu nối (bộ lọc `tgs_pos_local_ketoan_order`, phiên thu ngân = người đang bán, Idempotency-Key
 *      `pos-order:<id>` — cùng khoá hộp thư đi G6). Kế toán kiểm + trừ voucher / điểm trong CÙNG giao dịch ghi đơn (khoá theo mã voucher),
 *      nên hai đơn không dùng trùng một mã; gửi lại cùng id thì kế toán trả đơn cũ, không trừ hai lần;
 *   3. kế toán nhận → WP ghi đơn theo số tiền kế toán tính (dòng, tổng, voucher đã trừ, điểm) + dòng hộp thư đã `sent` kèm biên nhận
 *      (không gửi lần hai). Kế toán từ chối → WP không ghi, trả đúng câu của kế toán. Kế toán không trả lời / lỗi / mất mạng / cầu nối tắt →
 *      chặn, câu báo rõ, như trước G10.
 * Không dùng được: máy mất mạng (G9a, đơn `offlineCreatedAt`), đổi hàng, ghi nợ, phần QR chờ tiền — chặn kèm câu báo.
 * Điểm TÍCH của đơn (kể cả đơn bán lúc kế toán sập) do kế toán cộng khi đơn tới kế toán (module loyalty, một lần theo đơn) — không đổi.
 *
 * CÔNG TẮC (đường lùi, chỉ quản trị mạng): mặc định BẬT cho shop `local`. Tắt riêng một shop: `wp tgs-pos local-voucher disable --shop=<id>`
 * (site option `tgs_pos_local_voucher_off`); tắt cả mạng: wp-config define('TGS_POS_LOCAL_VOUCHER', false). Tắt → chặn voucher / điểm như
 * trước G10. Chuyển shop về `ketoan` → máy bán gọi kế toán thẳng như cũ.
 *
 * P-0: không gọi tsm; cầu nối (lớp trên) chỉ qua bộ lọc — không có cầu nối thì coi như kế toán không trả lời (chặn voucher / điểm, vẫn bán).
 */

if (!defined('ABSPATH')) {
    exit;
}

final class TGS_POS_Local_Voucher
{
    const OFF_OPTION = 'tgs_pos_local_voucher_off';
    const LOG = 'tgs_pos_local_voucher_log';
    const LOG_KEEP = 100;
    const FILTER = 'tgs_pos_local_ketoan_order';
    /** Bộ lọc cầu nối: blog đã nối kế toán + không tạm dừng (gửi được ngay). Không có cầu nối → false: chặn trước khi giữ số. */
    const READY = 'tgs_pos_local_ketoan_ready';

    /** Câu báo (máy bán dùng cùng câu — react/src/api/client.ts). */
    const MSG_OFF = 'Voucher / điểm thành viên tạm chưa dùng được khi cửa hàng bán độc lập (đơn ghi ở website). Bán không voucher / điểm.';
    const MSG_DOWN = 'Voucher / điểm cần kết nối kế toán: kế toán đang không trả lời. Bỏ voucher / điểm để bán, hoặc thử lại sau.';
    const MSG_OFFLINE = 'Mất mạng: không dùng voucher / đổi điểm được (kế toán phải kiểm mã) — bỏ ra rồi thanh toán.';
    const MSG_EXCHANGE = 'Đổi hàng ở chế độ bán độc lập chưa dùng voucher / điểm — bỏ voucher / điểm khỏi đơn đổi.';
    const MSG_FORBIDDEN = 'Thu ngân chưa có quyền dùng voucher / điểm ở kế toán — báo quản lý. Bỏ voucher / điểm để bán.';
    const MSG_PAYMENT = 'Đơn dùng voucher / điểm ở chế độ bán độc lập: thu tiền mặt, chuyển khoản hoặc thẻ (không QR chờ tiền, không ghi nợ).';

    /** Lỗi luật WP bỏ qua cho đơn voucher / điểm: phần tiền do kế toán tính (tổng sau voucher, tiền khách trả, quà đổi điểm). */
    const KETOAN_PRICED = ['TOTAL_MISMATCH', 'CASH_INSUFFICIENT', 'PAYMENT_MISMATCH', 'VOUCHER_NOT_AVAILABLE'];

    public static function init()
    {
        if (defined('WP_CLI') && WP_CLI && class_exists('WP_CLI')) {
            WP_CLI::add_command('tgs-pos local-voucher', [__CLASS__, 'cli']);
        }
    }

    /** Công tắc của shop: bật khi shop `local`, không bị tắt riêng, hằng mạng không tắt. */
    public static function enabled($blog_id = null)
    {
        $blog_id = $blog_id === null ? (int) get_current_blog_id() : (int) $blog_id;
        if (defined('TGS_POS_LOCAL_VOUCHER') && TGS_POS_LOCAL_VOUCHER === false) return false;
        if (!class_exists('TGS_POS_Source_Mode') || !TGS_POS_Source_Mode::is_local($blog_id)) return false;
        return !isset(self::off_list()[$blog_id]);
    }

    private static function off_list()
    {
        $v = get_site_option(self::OFF_OPTION, []);
        return is_array($v) ? $v : [];
    }

    /** Chỉ quản trị mạng (một site: manage_options); WP-CLI = người vận hành máy chủ. */
    public static function can_manage($user_id = null)
    {
        if (defined('WP_CLI') && WP_CLI) return true;
        $user_id = $user_id === null ? (int) get_current_user_id() : (int) $user_id;
        if ($user_id <= 0) return false;
        return is_multisite() ? is_super_admin($user_id) : user_can($user_id, 'manage_options');
    }

    /** @return true|WP_Error */
    public static function set($blog_id, $on, $user_id = null)
    {
        $blog_id = (int) $blog_id;
        if (!self::can_manage($user_id)) return new WP_Error('tgs_pos_local_voucher_forbidden', 'Chỉ quản trị mạng được bật / tắt voucher / điểm của shop', ['status' => 403]);
        if ($blog_id <= 0 || (is_multisite() && !get_site($blog_id))) return new WP_Error('tgs_pos_local_voucher_no_blog', 'Không có shop #' . $blog_id, ['status' => 404]);
        $off = self::off_list();
        $was = !isset($off[$blog_id]);
        if ((bool) $on === $was) return true;
        if ($on) unset($off[$blog_id]);
        else $off[$blog_id] = ['at' => current_time('mysql'), 'by' => (int) ($user_id ?? get_current_user_id())];
        update_site_option(self::OFF_OPTION, $off);
        $log = get_site_option(self::LOG, []);
        $log = is_array($log) ? $log : [];
        array_unshift($log, ['blog' => $blog_id, 'on' => (bool) $on, 'by' => (int) ($user_id ?? get_current_user_id()), 'at' => current_time('mysql')]);
        update_site_option(self::LOG, array_slice($log, 0, self::LOG_KEEP));
        return true;
    }

    /**
     * Voucher / điểm của shop local (chỉ quản trị mạng). Mặc định bật khi shop ở nguồn `local`.
     *
     * ## OPTIONS
     * <status|enable|disable>
     * --shop=<id>
     *
     * @when after_wp_load
     */
    public static function cli($args, $assoc)
    {
        $act = (string) ($args[0] ?? 'status');
        $blog = (int) ($assoc['shop'] ?? 0);
        if ($blog <= 0) WP_CLI::error('Thiếu --shop=<id blog>.');
        if ($act === 'enable' || $act === 'disable') {
            $r = self::set($blog, $act === 'enable');
            if (is_wp_error($r)) WP_CLI::error($r->get_error_message());
        } elseif ($act !== 'status') {
            WP_CLI::error('Dùng: status | enable | disable');
        }
        $mode = class_exists('TGS_POS_Source_Mode') ? TGS_POS_Source_Mode::get($blog) : 'ketoan';
        $state = defined('TGS_POS_LOCAL_VOUCHER') && TGS_POS_LOCAL_VOUCHER === false ? 'tắt cả mạng (hằng TGS_POS_LOCAL_VOUCHER)' : (isset(self::off_list()[$blog]) ? 'tắt riêng shop' : 'bật');
        WP_CLI::line(sprintf('Shop #%d · nguồn %s · voucher / điểm ở shop local: %s%s', $blog, $mode, $state, $mode === 'local' ? '' : ' (shop không ở nguồn local: máy bán gọi kế toán thẳng)'));
    }

    /* ------------------------------------------------------------------ */
    /* Đơn                                                                 */
    /* ------------------------------------------------------------------ */

    /** Mã giảm giá của đơn (promotionSelections kind coupon), chữ hoa, không trùng — như kế toán couponCodes. */
    public static function coupons(array $draft)
    {
        $out = [];
        foreach ((array) ($draft['promotionSelections'] ?? []) as $x) {
            if (is_array($x) && ($x['kind'] ?? null) === 'coupon' && is_scalar($x['code'] ?? null)) {
                $c = strtoupper(trim((string) $x['code']));
                if ($c !== '') $out[$c] = true;
            }
        }
        return array_keys($out);
    }

    /** Mã giảm giá chung của các chương trình BH18 đã kéo về (ô "Mã giảm giá") — G7 tự tính, không phải voucher đổi điểm. */
    public static function policy_coupons($date)
    {
        if (!class_exists('TGS_POS_Promo_Store')) return [];
        $out = [];
        foreach (TGS_POS_Promo_Store::live_defs($date) as $d) {
            $p = json_decode((string) wp_json_encode($d['params'] ?? null), true);
            foreach ((array) ($p['conditions']['couponCodes'] ?? []) as $c) {
                if (is_scalar($c)) $out[strtoupper(trim((string) $c))] = true;
            }
        }
        return $out;
    }

    /** Đơn có voucher TGS / hãng, đổi điểm, hoặc voucher đổi điểm (mã giảm giá không thuộc chương trình nào) — phần kế toán phải kiểm. */
    public static function need(array $draft, $date)
    {
        if (!empty($draft['vouchers']) && is_array($draft['vouchers'])) return true;
        if (!empty($draft['loyalty']['redeem']) && is_array($draft['loyalty']['redeem'])) return true;
        $coupons = self::coupons($draft);
        if (!$coupons) return false;
        $policy = self::policy_coupons($date);
        foreach ($coupons as $c) if (!isset($policy[$c])) return true;
        return false;
    }

    /** Dòng quà đổi điểm (giftKey `lp:…`, như kế toán loyaltyGiftIndex). */
    public static function loyalty_gift($line)
    {
        return is_array($line) && ($line['isGift'] ?? null) === true && is_string($line['giftKey'] ?? null) && strpos($line['giftKey'], 'lp:') === 0;
    }

    /**
     * Bỏ các lỗi luật thuộc phần kế toán tính (KETOAN_PRICED; GIFT_WITHOUT_POLICY của dòng quà đổi điểm) — kết quả luật còn lại quyết định.
     * Cùng cách máy bán (react/src/features/checkout/checkout.ts localRuleBlock, ketoanPriced).
     */
    public static function relax(array $res, array $draft)
    {
        $lp = [];
        foreach ((array) ($draft['lines'] ?? []) as $l) if (self::loyalty_gift($l)) $lp[(string) $l['lineId']] = true;
        $issues = array_values(array_filter((array) $res['issues'], static function ($i) use ($lp) {
            if (in_array($i['code'], self::KETOAN_PRICED, true)) return false;
            return !($i['code'] === 'GIFT_WITHOUT_POLICY' && isset($lp[(string) ($i['lineId'] ?? '')]));
        }));
        $res['issues'] = $issues;
        $res['ok'] = !$issues;
        return $res;
    }

    /** Phần thu không dùng được cùng voucher / điểm ở shop local: phần QR chờ tiền, ghi nợ. '' = được. */
    public static function payment_block(array $draft, array $res)
    {
        $p = (array) ($draft['payment'] ?? []);
        $mode = (string) ($p['mode'] ?? '');
        if ($mode === 'qr' || (int) ($res['qrAmount'] ?? 0) > 0) return self::MSG_PAYMENT;
        if (($mode === 'cash' || $mode === 'split') && (float) ($p['debt'] ?? 0) > 0) return self::MSG_PAYMENT;
        if ($mode !== 'cash' && $mode !== 'split') return self::MSG_PAYMENT;
        return '';
    }

    /**
     * Gửi đơn sang kế toán qua cầu nối. @param array $body thân như dòng hộp thư đi (số WP, chi nhánh, ca, offlineCreatedAt, codeSource wp)
     * @return array ['ok' => true, 'order' => array, 'receipt' => array] | ['ok' => false, 'unreachable' => bool, 'status' => int, 'code', 'message', 'reason', 'details']
     */
    /** Cầu nối gửi được đơn ngay không (đã nối kế toán, không tạm dừng). Không → chặn voucher / điểm trước khi giữ số phiếu. */
    public static function ready($blog = 0)
    {
        return (bool) apply_filters(self::READY, false, (int) ($blog ?: get_current_blog_id()));
    }

    public static function send(array $body, $user_id)
    {
        $r = apply_filters(self::FILTER, null, $body, (int) $user_id);
        if (!is_array($r)) return ['ok' => false, 'unreachable' => true, 'status' => 0, 'code' => 'KETOAN_NOT_CONNECTED', 'message' => self::MSG_DOWN, 'reason' => '', 'details' => null];
        if (!empty($r['ok'])) {
            $o = is_array($r['order'] ?? null) ? $r['order'] : [];
            if ((string) ($o['id'] ?? '') !== (string) ($body['id'] ?? '') || empty($o['lines']) && empty($o['zBill']['lines'])) {
                return ['ok' => false, 'unreachable' => true, 'status' => 502, 'code' => 'KETOAN_BAD_RESPONSE', 'message' => self::MSG_DOWN, 'reason' => '', 'details' => null];
            }
            return ['ok' => true, 'order' => $o, 'receipt' => is_array($r['receipt'] ?? null) ? $r['receipt'] : []];
        }
        return ['ok' => false, 'unreachable' => !empty($r['unreachable']), 'status' => (int) ($r['status'] ?? 0), 'code' => (string) ($r['code'] ?? 'KETOAN_ERROR'),
            'message' => (string) ($r['message'] ?? ''), 'reason' => (string) ($r['reason'] ?? ''), 'details' => $r['details'] ?? null];
    }

    /** Phần voucher hãng kế toán đã trừ (voucherUses kind payment): [mã hình thức => tiền]. */
    public static function brand_parts(array $order)
    {
        $out = [];
        foreach ((array) ($order['voucherUses'] ?? []) as $u) {
            if (!is_array($u) || ($u['kind'] ?? '') !== 'payment' || (string) ($u['methodCode'] ?? '') === '') continue;
            $out[(string) $u['methodCode']] = ($out[(string) $u['methodCode']] ?? 0) + (int) round((float) ($u['amount'] ?? 0));
        }
        return array_filter($out, static function ($v) { return $v > 0; });
    }

    /**
     * Đơn WP (build_order) + đơn kế toán trả: tiền dòng / tổng / tiền thối / voucher / điểm theo kế toán (nguồn duy nhất), còn lại giữ của WP
     * (số WP, ca WP, thu ngân, kho, bill Z). Dòng khớp theo lineId. `ketoanReview` ghi khi dòng hai bên không khớp (để đối chiếu).
     */
    public static function merge(array $wp, array $kt)
    {
        $by = [];
        foreach (array_merge((array) ($kt['lines'] ?? []), (array) ($kt['zBill']['lines'] ?? [])) as $l) {
            if (is_array($l) && isset($l['lineId'])) $by[(string) $l['lineId']] = $l;
        }
        $miss = [];
        $fix = static function (array $lines) use ($by, &$miss) {
            foreach ($lines as $i => $l) {
                $k = $by[(string) $l['lineId']] ?? null;
                if (!$k || (float) ($k['unitQty'] ?? -1) !== (float) $l['unitQty'] || (string) ($k['sku'] ?? '') !== (string) $l['sku']) { $miss[] = (string) $l['lineId']; continue; }
                $lines[$i]['amount'] = (int) round((float) ($k['amount'] ?? $l['amount']));
                $lines[$i]['taxAmount'] = (int) round((float) ($k['taxAmount'] ?? $l['taxAmount']));
                foreach (['voucherDiscount', 'pointVoucherNet'] as $f) if (isset($k[$f])) $lines[$i][$f] = $k[$f];
            }
            return $lines;
        };
        $wp['lines'] = $fix((array) $wp['lines']);
        if (!empty($wp['zBill']['lines'])) $wp['zBill']['lines'] = $fix((array) $wp['zBill']['lines']);
        foreach (['subtotal', 'taxTotal', 'total'] as $f) if (isset($kt[$f]) && is_numeric($kt[$f])) $wp[$f] = (int) round((float) $kt[$f]);
        if (($wp['payment']['mode'] ?? '') === 'cash' && isset($kt['payment']['change']) && is_numeric($kt['payment']['change'])) $wp['payment']['change'] = (int) $kt['payment']['change'];
        foreach (['voucherUses', 'usedVouchers', 'issuedVouchers', 'loyalty'] as $f) if (!empty($kt[$f])) $wp[$f] = $kt[$f];
        if (!empty($kt['customer']['id']) && is_array($wp['customer'] ?? null)) $wp['customer']['id'] = (string) $kt['customer']['id'];
        if ($miss || count($by) !== count($wp['lines']) + count((array) ($wp['zBill']['lines'] ?? []))) $wp['ketoanReview'] = ['lines' => array_values($miss), 'ketoanLines' => count($by)];
        return $wp;
    }

    /** Câu kế toán (bỏ phần chi tiết JSON cầu nối nối sau " — {…}"). */
    public static function message($m)
    {
        $m = (string) $m;
        $p = strpos($m, ' — {');
        if ($p === false) $p = strpos($m, ' — [');
        return trim($p === false ? $m : substr($m, 0, $p));
    }
}

TGS_POS_Local_Voucher::init();
