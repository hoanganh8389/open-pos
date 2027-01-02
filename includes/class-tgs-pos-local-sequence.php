<?php
// [2026-12-24 Võ Hoàng] G5 — WP cấp số phiếu bán cho shop nguồn `local`: bộ đếm theo shop, dải 200 số / máy, hết hạn 7 ngày (đóng góp)
/**
 * SỐ PHIẾU BÁN DO WORDPRESS CẤP (kế hoạch KE-HOACH-DOC-LAP-KE-TOAN §4.3 "Số phiếu", ADR G0 §5; quyết định anh Hoàng 24/12 ý 1).
 *
 *   POST /wp-json/tgs-pos/v1/pos/sequences/reserve   { kind: 'sale', businessDate?, deviceId? }  → { codes: string[], expiresAt }
 *
 * Cùng đường dẫn / khuôn với module pos của kế toán (máy bán chỉ đổi gốc API khi shop ở nguồn `local`).
 *
 * Luật:
 *  - Dạng mã GIỮ NGUYÊN `codeFormat` hiện có: shop (mã chi nhánh 1–5 chữ hoa / số) → {shop}BT{5 số} chia dải BT…ZZ như module pos kế toán
 *    và chế độ 'bt' của WP (TGS_POS_Sale_Code); mã chi nhánh khác → HD{yyMM}{6 số}.
 *  - Dạng shop {shop}BT{5 số}: MỘT bộ đếm chạy mãi theo shop × loại (bảng tgs_pos_counters, kỳ = 'all'), KHÔNG BAO GIỜ đặt lại theo năm
 *    (chốt anh Hoàng 24/12 ý 1: mã không có năm, đặt lại sẽ cấp trùng mã đã bán). Dòng kỳ năm ('2026') của bản G5 đầu (nếu đã có) chỉ còn
 *    làm sàn khi dựng dòng 'all' — số vẫn nối tiếp. Dạng HD{yyMM}{6 số} có năm trong mã nên vẫn đếm theo năm (không trùng).
 *  - Đổi shop ketoan → local (chốt 24/12 ý 2): bộ đếm WP bắt đầu từ số cuối 'bt' của shop ở website (website_last) — số website đã giao
 *    hoặc kế toán đã báo về (NT-BH-027) không bị cấp lại. Chiều ngược: kế toán nhận đơn WP qua hộp thư đi (mang reservedCode) thì nâng
 *    sàn bộ đếm của nó lên ≥ số đó (việc ở open-ketoan / cầu nối), nên shop quay về ketoan không trùng số WP đã dùng.
 *  - Mỗi máy giữ 200 số (một dải), dải hết hạn sau 7 ngày. Máy xin lại khi còn < 20 số chưa dùng; còn đủ thì trả lại chính các số đó
 *    (không cấp thừa). Một máy tối đa MAX_LIVE_RANGES dải còn hạn.
 *  - Số không bao giờ cấp lại: bộ đếm chỉ tăng, khoá dòng bộ đếm (SELECT … FOR UPDATE) trong giao dịch.
 *  - Không trùng với số kế toán: sàn của bộ đếm = max(số cuối WP, số cuối 'bt' của shop ở website); sau khi cấp, nâng số 'bt' lên hết dải
 *    (TGS_POS_Sale_Code::raise_bt_from_code) → shop quay về nguồn `ketoan`, kế toán nâng bộ đếm theo số website báo (NT-BH-027) nên không
 *    cấp lại số WP đã giao cho máy.
 *  - Đơn dùng số: claim() — đúng máy, dải còn hạn, chưa dùng. Không thoả (hết dải, dải hết hạn, máy khác, số lạ, số đã dùng) thì đơn
 *    KHÔNG bị chặn: issue_one() cấp số mới ngay trong giao dịch ghi đơn (P-0: không dừng bán vì số).
 */

if (!defined('ABSPATH')) {
    exit;
}

final class TGS_POS_Local_Sequence
{
    const RANGE_SIZE = 200;
    const RANGE_TTL = 7 * 86400;
    const POOL_LOW = 20;
    const MAX_LIVE_RANGES = 3;
    const SHOP_SALE_FIRST = 10000;
    const SHOP_SERIES_SIZE = 99999;
    const LEGACY_MAX = 999999;
    /** Kỳ của bộ đếm dạng shop: một dòng duy nhất, không theo năm (chốt 24/12 ý 1). */
    const SHOP_PERIOD = 'all';

    public static function init()
    {
        add_action('rest_api_init', [__CLASS__, 'routes']);
    }

    public static function routes()
    {
        register_rest_route(TGS_POS_Local_Api::NS, '/pos/sequences/reserve', [
            'methods' => 'POST',
            'callback' => [__CLASS__, 'rest_reserve'],
            'permission_callback' => ['TGS_POS_Local_Api', 'can_sell'],
        ]);
    }

    /* ------------------------------------------------------------------ */
    /* Dạng mã                                                             */
    /* ------------------------------------------------------------------ */

    /** @return array{mode:string, shop?:string} */
    public static function scheme($branch)
    {
        $b = strtoupper(trim((string) $branch));
        return preg_match('/^[A-Z0-9]{1,5}$/', $b) ? ['mode' => 'shop', 'shop' => $b] : ['mode' => 'legacy'];
    }

    private static function letters_index($s)
    {
        return preg_match('/^[A-Z]{2}$/', $s) ? (ord($s[0]) - 65) * 26 + (ord($s[1]) - 65) : -1;
    }

    private static function index_letters($i)
    {
        return chr(65 + intdiv($i, 26)) . chr(65 + ($i % 26));
    }

    /** Bộ đếm → mã phiếu bán dạng shop (module pos kế toán shopSaleCode): (08022, 100000) → 08022BU00001. */
    public static function shop_sale_code($shop, $no)
    {
        $first = self::letters_index('BT');
        $series = intdiv($no - 1, self::SHOP_SERIES_SIZE);
        $n = (($no - 1) % self::SHOP_SERIES_SIZE) + 1;
        if ($first + $series > 675) {
            $series = 675 - $first;
            $n = $no - $series * self::SHOP_SERIES_SIZE;
        }
        return $shop . self::index_letters($first + $series) . str_pad((string) $n, 5, '0', STR_PAD_LEFT);
    }

    /** Mã phiếu bán dạng shop → bộ đếm (shopSaleSeq); khác dãy → null. */
    public static function shop_sale_no($shop, $code)
    {
        if (!preg_match('/^' . preg_quote($shop, '/') . '([A-Z]{2})(\d+)$/', strtoupper(trim((string) $code)), $m)) return null;
        $first = self::letters_index('BT');
        $idx = self::letters_index($m[1]);
        $n = (int) $m[2];
        if ($idx < $first || $idx > 675 || $n <= 0) return null;
        if ($idx > $first && $idx < 675 && $n > self::SHOP_SERIES_SIZE) return null;
        return ($idx - $first) * self::SHOP_SERIES_SIZE + $n;
    }

    public static function format_code(array $scheme, $no, $business_date)
    {
        if ($scheme['mode'] === 'shop') return self::shop_sale_code($scheme['shop'], (int) $no);
        return 'HD' . substr(str_replace('-', '', $business_date), 2, 4) . str_pad((string) $no, 6, '0', STR_PAD_LEFT);
    }

    /** Mã → [kỳ, số] theo dạng của shop; không thuộc dãy → null. */
    public static function parse_code(array $scheme, $code)
    {
        $code = strtoupper(trim((string) $code));
        if ($scheme['mode'] === 'shop') {
            $no = self::shop_sale_no($scheme['shop'], $code);
            return $no === null ? null : ['period' => null, 'no' => $no];
        }
        if (!preg_match('/^HD(\d{2})(\d{2})(\d{6})$/', $code, $m) || (int) $m[3] <= 0) return null;
        return ['period' => '20' . $m[1], 'no' => (int) $m[3]];
    }

    /** Kỳ của bộ đếm: dạng shop luôn SHOP_PERIOD (không đặt lại theo năm); dạng HD theo năm của ngày bán. */
    public static function period_of($business_date, array $scheme = ['mode' => 'legacy'])
    {
        return $scheme['mode'] === 'shop' ? self::SHOP_PERIOD : substr((string) $business_date, 0, 4);
    }

    /* ------------------------------------------------------------------ */
    /* Bộ đếm                                                              */
    /* ------------------------------------------------------------------ */

    /** Số cuối 'bt' (bán) của website nếu mã shop website trùng mã chi nhánh; không có → 0. */
    private static function website_last(array $scheme)
    {
        if ($scheme['mode'] !== 'shop' || !class_exists('TGS_POS_Sale_Code') || !method_exists('TGS_POS_Sale_Code', 'bt_last_numbers')) return 0;
        $bt = TGS_POS_Sale_Code::bt_last_numbers();
        return strtoupper((string) ($bt['shop'] ?? '')) === $scheme['shop'] ? (int) ($bt['sale'] ?? 0) : 0;
    }

    /** Sàn khi dựng dòng bộ đếm của kỳ mới. */
    private static function seed(array $scheme, $period)
    {
        global $wpdb;
        $t = TGS_POS_Local_Api::table('counters');
        if ($scheme['mode'] === 'shop') {
            // Mọi dòng bán đã có (kể cả dòng kỳ năm của bản G5 đầu) làm sàn: số nối tiếp, không về 10000.
            $max = (int) $wpdb->get_var($wpdb->prepare("SELECT MAX(last_no) FROM {$t} WHERE kind = %s", 'sale'));
            return max(self::SHOP_SALE_FIRST - 1, $max, self::website_last($scheme));
        }
        // HD: số cao nhất của năm đó đã có trong sổ (đơn ghi trước khi có bộ đếm).
        $ledger = $wpdb->prefix . 'local_ledger';
        $like = $wpdb->esc_like('HD' . substr($period, 2, 2)) . '%';
        $codes = (array) $wpdb->get_col($wpdb->prepare("SELECT local_ledger_code FROM {$ledger} WHERE local_ledger_type = 10 AND local_ledger_code LIKE %s", $like));
        $max = 0;
        foreach ($codes as $c) {
            $p = self::parse_code($scheme, $c);
            if ($p && $p['period'] === $period) $max = max($max, $p['no']);
        }
        return $max;
    }

    /**
     * Lấy $n số kế tiếp của kỳ (GỌI TRONG GIAO DỊCH): khoá dòng bộ đếm, nâng theo sàn website, ghi số mới.
     * @return array{from:int, to:int}|WP_Error
     */
    private static function take(array $scheme, $period, $n)
    {
        global $wpdb;
        $t = TGS_POS_Local_Api::table('counters');
        $now = current_time('mysql');
        $row = $wpdb->get_var($wpdb->prepare("SELECT last_no FROM {$t} WHERE kind = 'sale' AND period = %s FOR UPDATE", $period));
        if ($row === null) {
            $wpdb->query($wpdb->prepare("INSERT IGNORE INTO {$t} (kind, period, last_no, updated_at) VALUES ('sale', %s, %d, %s)", $period, self::seed($scheme, $period), $now));
            $row = $wpdb->get_var($wpdb->prepare("SELECT last_no FROM {$t} WHERE kind = 'sale' AND period = %s FOR UPDATE", $period));
        }
        if ($row === null || $wpdb->last_error) {
            return new WP_Error('POS_SEQUENCE_DB', 'Không đọc được bộ đếm số phiếu.', ['status' => 500]);
        }
        $last = max((int) $row, self::website_last($scheme));
        $from = $last + 1;
        $to = $last + $n;
        if ($scheme['mode'] === 'legacy' && $to > self::LEGACY_MAX) {
            return new WP_Error('POS_SEQUENCE_FULL', 'Hết số phiếu HD của năm.', ['status' => 409]);
        }
        if ($wpdb->update($t, ['last_no' => $to, 'updated_at' => $now], ['kind' => 'sale', 'period' => $period]) === false) {
            return new WP_Error('POS_SEQUENCE_DB', 'Không ghi được bộ đếm số phiếu.', ['status' => 500]);
        }
        return ['from' => $from, 'to' => $to];
    }

    /* ------------------------------------------------------------------ */
    /* Dải theo máy                                                         */
    /* ------------------------------------------------------------------ */

    /** Dải còn hạn của máy (mới nhất trước). */
    private static function live_ranges($device, $now_utc)
    {
        global $wpdb;
        $t = TGS_POS_Local_Api::table('code_ranges');
        return (array) $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$t} WHERE device_id = %s AND kind = 'sale' AND expires_at > %s ORDER BY range_id",
            $device, $now_utc
        ), ARRAY_A);
    }

    /** Mã của một dải chưa dùng. */
    private static function unused_codes(array $range, array $scheme)
    {
        global $wpdb;
        $codes = [];
        for ($no = (int) $range['no_from']; $no <= (int) $range['no_to']; $no++) {
            $codes[] = self::format_code($scheme, $no, $range['business_date']);
        }
        $u = TGS_POS_Local_Api::table('code_uses');
        $used = [];
        foreach (array_chunk($codes, 500) as $chunk) {
            $ph = implode(',', array_fill(0, count($chunk), '%s'));
            foreach ((array) $wpdb->get_col($wpdb->prepare("SELECT code FROM {$u} WHERE code IN ({$ph})", $chunk)) as $c) $used[$c] = true;
        }
        return array_values(array_filter($codes, static function ($c) use ($used) { return !isset($used[$c]); }));
    }

    /**
     * Giữ số cho máy: còn ≥ POOL_LOW số chưa dùng trong các dải còn hạn → trả lại chính chúng; không thì cấp thêm một dải RANGE_SIZE số.
     * @return array{codes:string[], expiresAt:string, rangeId:int|null}|WP_Error
     */
    public static function reserve($device, $user_id, $business_date)
    {
        global $wpdb;
        $branch = TGS_POS_Local_Api::branch_code();
        if ($branch === '') return new WP_Error('POS-WP-BRANCH_MISSING', 'Cửa hàng chưa có mã chi nhánh.', ['status' => 503]);
        if ($device === '') return new WP_Error('VALIDATION_ERROR', 'Thiếu mã máy bán (deviceId).', ['status' => 422]);
        TGS_POS_Local_Api::ensure_schema();
        $scheme = self::scheme($branch);
        $period = self::period_of($business_date, $scheme);
        $now_utc = gmdate('Y-m-d H:i:s');
        $new_range = null;

        $wpdb->query('START TRANSACTION');
        // Khoá theo máy: hai lần xin cùng lúc của một máy không cùng thấy "thiếu số" rồi cấp hai dải.
        $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 5)', 'tgs_pos_seq_' . get_current_blog_id() . '_' . md5($device)));
        $live = self::live_ranges($device, $now_utc);
        $codes = [];
        $expires = [];
        foreach ($live as $r) {
            $left = self::unused_codes($r, $scheme);
            if ($left) {
                $codes = array_merge($codes, $left);
                $expires[] = $r['expires_at'];
            }
        }
        if (count($codes) < self::POOL_LOW) {
            if (count($live) >= self::MAX_LIVE_RANGES) {
                $wpdb->query('ROLLBACK');
                $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', 'tgs_pos_seq_' . get_current_blog_id() . '_' . md5($device)));
                return new WP_Error('POS_SEQUENCE_LIMIT', 'Máy này đã giữ đủ ' . self::MAX_LIVE_RANGES . ' dải số còn hạn; dùng hết số đang giữ trước.', ['status' => 409]);
            }
            $taken = self::take($scheme, $period, self::RANGE_SIZE);
            if (is_wp_error($taken)) {
                $wpdb->query('ROLLBACK');
                $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', 'tgs_pos_seq_' . get_current_blog_id() . '_' . md5($device)));
                return $taken;
            }
            $exp = gmdate('Y-m-d H:i:s', time() + self::RANGE_TTL);
            $row = [
                'kind' => 'sale', 'period' => $period, 'device_id' => $device, 'user_id' => (int) $user_id,
                'no_from' => $taken['from'], 'no_to' => $taken['to'],
                'code_from' => self::format_code($scheme, $taken['from'], $business_date),
                'code_to' => self::format_code($scheme, $taken['to'], $business_date),
                'business_date' => $business_date, 'issued_at' => $now_utc, 'expires_at' => $exp,
            ];
            if (!$wpdb->insert(TGS_POS_Local_Api::table('code_ranges'), $row)) {
                $wpdb->query('ROLLBACK');
                $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', 'tgs_pos_seq_' . get_current_blog_id() . '_' . md5($device)));
                return new WP_Error('POS_SEQUENCE_DB', 'Không ghi được dải số.', ['status' => 500]);
            }
            $row['range_id'] = (int) $wpdb->insert_id;
            $new_range = $row;
            for ($no = $taken['from']; $no <= $taken['to']; $no++) $codes[] = self::format_code($scheme, $no, $business_date);
            $expires[] = $exp;
        }
        $wpdb->query('COMMIT');
        $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', 'tgs_pos_seq_' . get_current_blog_id() . '_' . md5($device)));
        if ($new_range) self::raise_website($new_range['code_to']);
        sort($expires);
        return ['codes' => array_values(array_unique($codes)), 'expiresAt' => TGS_POS_Local_Api::iso_utc($expires[0]), 'rangeId' => $new_range ? $new_range['range_id'] : null];
    }

    /** Nâng số cuối 'bt' của website lên ≥ mã (để kế toán không cấp lại số WP đã giao, NT-BH-027). Lớp không có → bỏ qua. */
    private static function raise_website($code)
    {
        if (class_exists('TGS_POS_Sale_Code') && method_exists('TGS_POS_Sale_Code', 'raise_bt_from_code')) {
            TGS_POS_Sale_Code::raise_bt_from_code($code);
        }
    }

    /**
     * Đơn dùng số máy gửi (GỌI TRONG GIAO DỊCH GHI ĐƠN): đúng dãy của shop, thuộc dải còn hạn của CHÍNH máy này, chưa dùng → ghi đã dùng.
     * [2026-12-26 Võ Hoàng] G9a: $sold_at (UTC 'Y-m-d H:i:s') = giờ bán của đơn bán lúc máy mất mạng — dải còn hạn LÚC BÁN thì số vẫn của đơn
     * (bill đã in số đó), kể cả khi dải hết hạn trước lúc gửi bù. Đơn thường ('') như cũ. (đóng góp)
     * @return array{ok:bool, reason?:string, rangeId?:int}
     */
    public static function claim($code, $device, $order_id, $sold_at = '')
    {
        global $wpdb;
        $code = strtoupper(trim((string) $code));
        $scheme = self::scheme(TGS_POS_Local_Api::branch_code());
        $p = $code === '' ? null : self::parse_code($scheme, $code);
        if (!$p) return ['ok' => false, 'reason' => $code === '' ? 'no_code' : 'not_series'];
        $r = TGS_POS_Local_Api::table('code_ranges');
        $where = $p['period'] === null ? '' : $wpdb->prepare(' AND period = %s', $p['period']);
        $range = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$r} WHERE kind = 'sale' AND no_from <= %d AND no_to >= %d{$where} ORDER BY range_id DESC LIMIT 1", $p['no'], $p['no']), ARRAY_A);
        if (!$range || self::format_code($scheme, $p['no'], $range['business_date']) !== $code) return ['ok' => false, 'reason' => 'not_issued'];
        if ((string) $range['device_id'] !== (string) $device) return ['ok' => false, 'reason' => 'other_device'];
        // Cùng đơn gửi lại (lần trước ghi số rồi mới lỗi): số vẫn của đơn đó.
        $u = TGS_POS_Local_Api::table('code_uses');
        $owner = $wpdb->get_var($wpdb->prepare("SELECT order_id FROM {$u} WHERE code = %s", $code));
        if ($owner !== null) return (string) $owner === (string) $order_id ? ['ok' => true, 'rangeId' => (int) $range['range_id'], 'again' => true] : ['ok' => false, 'reason' => 'used'];
        if (strcmp((string) $range['expires_at'], gmdate('Y-m-d H:i:s')) <= 0
            && ($sold_at === '' || strcmp((string) $range['expires_at'], (string) $sold_at) <= 0 || strcmp((string) $range['issued_at'], (string) $sold_at) > 0)) {
            return ['ok' => false, 'reason' => 'expired'];
        }
        if (!self::mark_used($code, $order_id, $device, (int) $range['range_id'])) return ['ok' => false, 'reason' => 'used'];
        return ['ok' => true, 'rangeId' => (int) $range['range_id']];
    }

    /**
     * Cấp một số mới cho đơn (GỌI TRONG GIAO DỊCH GHI ĐƠN): máy hết dải / dải hết hạn / số không hợp lệ.
     * @return string|WP_Error
     */
    public static function issue_one($order_id, $device, $business_date)
    {
        $scheme = self::scheme(TGS_POS_Local_Api::branch_code());
        $taken = self::take($scheme, self::period_of($business_date, $scheme), 1);
        if (is_wp_error($taken)) return $taken;
        $code = self::format_code($scheme, $taken['from'], $business_date);
        if (!self::mark_used($code, $order_id, $device, 0)) {
            return new WP_Error('POS_CODE_TAKEN', 'Số phiếu ' . $code . ' vừa được dùng — gửi lại đơn.', ['status' => 409]);
        }
        return $code;
    }

    /** Số đã ghi cho đơn (lần gửi trước) hoặc null. */
    public static function code_of_order($order_id)
    {
        global $wpdb;
        $c = $wpdb->get_var($wpdb->prepare('SELECT code FROM ' . TGS_POS_Local_Api::table('code_uses') . ' WHERE order_id = %s LIMIT 1', (string) $order_id));
        return $c === null ? null : (string) $c;
    }

    /**
     * [2027-01-02 Võ Hoàng] G10 — trả lại số máy vừa giữ cho đơn chưa ghi (kế toán từ chối hẳn đơn voucher / điểm): số lại là "chưa dùng"
     * trong dải của máy, đơn sau dùng được. Chỉ xoá đúng cặp số + id đơn, và chỉ khi đơn chưa có dòng đơn WP (đóng góp)
     */
    public static function release($code, $order_id)
    {
        global $wpdb;
        if (TGS_POS_Local_Api::has_table('local_orders')
            && $wpdb->get_var($wpdb->prepare('SELECT 1 FROM ' . TGS_POS_Local_Api::table('local_orders') . ' WHERE order_id = %s', (string) $order_id))) return false;
        return (bool) $wpdb->delete(TGS_POS_Local_Api::table('code_uses'), ['code' => (string) $code, 'order_id' => (string) $order_id]);
    }

    /** Số chưa dùng trong các dải còn hạn của máy (bootstrap.reservedCodes, nextReservedCodes) — không cấp dải mới. */
    public static function unused_for_device($device)
    {
        if ($device === '' || !TGS_POS_Local_Api::has_table('code_ranges')) return [];
        $scheme = self::scheme(TGS_POS_Local_Api::branch_code());
        $codes = [];
        foreach (self::live_ranges($device, gmdate('Y-m-d H:i:s')) as $r) $codes = array_merge($codes, self::unused_codes($r, $scheme));
        return array_values(array_unique($codes));
    }

    /** Sau khi giao dịch ghi đơn chốt: nâng số website theo số vừa dùng. */
    public static function after_commit($code)
    {
        self::raise_website($code);
    }

    private static function mark_used($code, $order_id, $device, $range_id)
    {
        global $wpdb;
        $ok = $wpdb->query($wpdb->prepare(
            'INSERT IGNORE INTO ' . TGS_POS_Local_Api::table('code_uses') . ' (code, kind, order_id, device_id, range_id, used_at) VALUES (%s, %s, %s, %s, %d, %s)',
            $code, 'sale', (string) $order_id, (string) $device, (int) $range_id, current_time('mysql')
        ));
        return $ok === 1;
    }

    /**
     * Số đã cấp cho máy mà chưa đơn nào dùng (báo cáo "Số bill bị thiếu", đối soát G6): dải đã hết hạn → 'range_expired', còn hạn → 'reserved_unused'.
     * @return array<int, array{code:string, reason:string, deviceId:string, expiresAt:string}>
     */
    public static function missing($limit = 500)
    {
        global $wpdb;
        TGS_POS_Local_Api::ensure_schema();
        $scheme = self::scheme(TGS_POS_Local_Api::branch_code());
        $t = TGS_POS_Local_Api::table('code_ranges');
        $now = gmdate('Y-m-d H:i:s');
        $out = [];
        foreach ((array) $wpdb->get_results("SELECT * FROM {$t} WHERE kind = 'sale' ORDER BY range_id", ARRAY_A) as $r) {
            foreach (self::unused_codes($r, $scheme) as $c) {
                $out[] = ['code' => $c, 'reason' => strcmp($r['expires_at'], $now) <= 0 ? 'range_expired' : 'reserved_unused', 'deviceId' => (string) $r['device_id'], 'expiresAt' => TGS_POS_Local_Api::iso_utc($r['expires_at'])];
                if (count($out) >= $limit) return $out;
            }
        }
        return $out;
    }

    /** @param WP_REST_Request $req */
    public static function rest_reserve($req)
    {
        $body = TGS_POS_Local_Api::body($req) ?? [];
        $kind = isset($body['kind']) ? (string) $body['kind'] : 'sale';
        if ($kind !== 'sale') {
            return TGS_POS_Local_Api::fail('VALIDATION_ERROR', 'Chế độ bán độc lập chưa cấp số phiếu hoàn (làm ở G8).', 422, ['field' => 'kind']);
        }
        $date = TGS_POS_Local_Api::date_or_empty($body['businessDate'] ?? '') ?: TGS_POS_Local_Api::today();
        $res = self::reserve(TGS_POS_Local_Api::device_id($req, $body), get_current_user_id(), $date);
        if (is_wp_error($res)) {
            $d = $res->get_error_data();
            return TGS_POS_Local_Api::fail($res->get_error_code(), $res->get_error_message(), is_array($d) && isset($d['status']) ? (int) $d['status'] : 422);
        }
        return TGS_POS_Local_Api::ok(['kind' => 'sale', 'codes' => $res['codes'], 'expiresAt' => $res['expiresAt']]);
    }
}

TGS_POS_Local_Sequence::init();
