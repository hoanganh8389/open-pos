<?php
// [2026-12-25 Võ Hoàng] G7 — bảng mạng của khuyến mãi tại chỗ: chương trình BH18 đã kéo về + sổ hạn mức (tổng mọi shop + từng shop) (đóng góp)
/**
 * KHUYẾN MÃI TẠI CHỖ — KHO CHƯƠNG TRÌNH + SỔ HẠN MỨC (kế hoạch KE-HOACH-DOC-LAP-KE-TOAN G7; quyết định anh Hoàng 25/12).
 *
 * Bảng MẠNG (base_prefix — mọi shop của multisite dùng chung, nên giữ được hạn mức tổng), tgs_pos sở hữu và dựng:
 *  - tgs_pos_promo_defs    : bản chương trình đã phát hành ở kế toán (một dòng / mã × bản): khuôn luật, tham số, phạm vi, hiệu lực, băm.
 *                            Cầu nối kéo 5 phút / lần và ghi qua tgs_pos_promo_store_defs(). Chỉ kiểm KHUÔN (rule contract) rồi nhận
 *                            thẳng (quyết định 3: không duyệt theo ngưỡng); không đạt khuôn → bỏ + nhật ký. Bản không còn thấy ở kế toán
 *                            chỉ bị đánh dấu gỡ khi CẢ lần kéo thành công trọn vẹn (complete) — kế toán sập thì chương trình đã có chạy
 *                            tới ngày kết thúc của chính nó (quyết định 2).
 *  - tgs_pos_promo_limits  : mức hạn mức số lượng NT-BH-088 (cột branch_code: '@tong' = tổng, '*' = mỗi shop, hoặc mã shop) và hạn mức
 *                            chương trình bán BH12 theo shop (program_quota, program_active).
 *  - tgs_pos_promo_used    : số đã dùng theo mã × loại (gift / discountQty / program) × shop. WP trừ trong giao dịch nhận đơn
 *                            (consume) và khi quét phiếu BH10 (cầu nối, G6b); mỗi lần kéo: used = max(WP, kế toán) (quyết định 4).
 *                            Tổng mọi shop = SUM các shop.
 *  - tgs_pos_promo_uses    : lượt dùng theo chứng từ (một chứng từ × mã một dòng) — chống trừ hai lần, đối soát đêm.
 *  - tgs_pos_promo_log     : nhật ký nhận / bỏ / gỡ / sửa định nghĩa, đồng bộ hạn mức, trừ hạn mức vượt.
 *  - tgs_pos_promo_quota   : [2026-12-30] hạn mức LƯỢT NT-BH-025 theo mã × shop (số đã quy về shop: dòng riêng, không thì dòng '*' — như
 *                            quotaFor của Core) + số lượt kế toán đếm lúc kéo (ketoan_used, ketoan_at). Cầu nối kéo GET /api/v1/m/pos/promo/quota
 *                            cho từng shop `local` rồi ghi qua tgs_pos_promo_store_quotas(). Lượt đã dùng ở WP = số dòng tgs_pos_promo_uses
 *                            của mã × shop (đơn WP + phiếu BH10 quét về, chưa trả); dùng = max(WP, kế toán + đơn WP ghi sau lần kéo).
 *
 * Luật tính (còn lại = min(tổng còn, shop còn), không âm; quà đếm theo ĐVT nhỏ nhất…) chép từ Core
 * modules/pos/api/domain/promo-limits.ts @ 87b8bc1b2 (maxOf / remainingOf / qtyUsesOf / limitShorts). Hạn mức chương trình bán BH12:
 * như programAvailability (apps/api/src/modules/sale-programs/policy-bridge.ts) — chưa giao / hết / ngừng → bỏ qua kèm lý do.
 * Chỉ shop nguồn `local` đọc các bảng này; shop `ketoan` vẫn đi Core evaluate như trước.
 */

if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/class-tgs-pos-promo-core.php';

final class TGS_POS_Promo_Store
{
    const SCHEMA_VERSION = '2026-12-30.2';
    const SCHEMA_OPTION = 'tgs_pos_promo_schema';
    /** Lần kéo gần nhất (tuỳ chọn mạng): thời điểm, số bản, kết quả. */
    const SYNC_OPTION = 'tgs_pos_promo_sync';
    const TOTAL = '@tong';
    const EACH = '*';
    const KINDS = ['gift', 'discountQty'];
    const LOG_KEEP = 5000;
    const KEY_RE = '/^[A-Za-z0-9._:\-]{1,64}$/';

    public static function table($name)
    {
        global $wpdb;
        return $wpdb->base_prefix . 'tgs_pos_promo_' . $name;
    }

    /** Dựng / nâng bảng mạng (ngoài giao dịch: CREATE TABLE ngầm commit). */
    public static function ensure_schema()
    {
        if (get_site_option(self::SCHEMA_OPTION) === self::SCHEMA_VERSION) return;
        global $wpdb;
        $c = $wpdb->get_charset_collate();
        $t = static function ($n) { return self::table($n); };
        $sql = [
            "CREATE TABLE {$t('defs')} (
                def_id bigint unsigned NOT NULL AUTO_INCREMENT,
                policy_key varchar(64) NOT NULL,
                version int unsigned NOT NULL,
                rule_contract varchar(64) NOT NULL,
                owner_module varchar(32) NOT NULL DEFAULT '',
                store varchar(16) NOT NULL DEFAULT 'inline',
                policy_id varchar(128) NOT NULL DEFAULT '',
                scope longtext NOT NULL,
                effective_from date NULL,
                effective_to date NULL,
                content_hash varchar(128) NOT NULL DEFAULT '',
                params longtext NOT NULL,
                source varchar(32) NOT NULL DEFAULT '',
                first_seen datetime NOT NULL,
                last_seen datetime NOT NULL,
                removed_at datetime NULL,
                PRIMARY KEY  (def_id),
                UNIQUE KEY key_version (policy_key, version),
                KEY live (removed_at, effective_to)
            ) {$c};",
            "CREATE TABLE {$t('limits')} (
                policy_key varchar(64) NOT NULL,
                branch_code varchar(32) NOT NULL,
                gift_max decimal(20,4) NULL,
                discount_qty_max decimal(20,4) NULL,
                program_quota decimal(20,4) NULL,
                program_active tinyint unsigned NULL,
                updated_at datetime NOT NULL,
                PRIMARY KEY  (policy_key, branch_code)
            ) {$c};",
            "CREATE TABLE {$t('used')} (
                policy_key varchar(64) NOT NULL,
                kind varchar(16) NOT NULL,
                branch_code varchar(32) NOT NULL,
                used decimal(20,4) NOT NULL DEFAULT 0,
                ketoan_used decimal(20,4) NULL,
                ketoan_at datetime NULL,
                updated_at datetime NOT NULL,
                PRIMARY KEY  (policy_key, kind, branch_code)
            ) {$c};",
            "CREATE TABLE {$t('uses')} (
                ref_id varchar(100) NOT NULL,
                policy_key varchar(64) NOT NULL,
                branch_code varchar(32) NOT NULL,
                source varchar(16) NOT NULL DEFAULT 'pos',
                gift decimal(20,4) NOT NULL DEFAULT 0,
                discount_qty decimal(20,4) NOT NULL DEFAULT 0,
                program_qty decimal(20,4) NOT NULL DEFAULT 0,
                created_at datetime NOT NULL,
                customer_ref varchar(32) NOT NULL DEFAULT '',
                PRIMARY KEY  (ref_id, policy_key),
                KEY key_branch (policy_key, branch_code),
                KEY key_customer (customer_ref, policy_key)
            ) {$c};",
            "CREATE TABLE {$t('log')} (
                log_id bigint unsigned NOT NULL AUTO_INCREMENT,
                at datetime NOT NULL,
                event varchar(24) NOT NULL,
                policy_key varchar(64) NOT NULL DEFAULT '',
                version int unsigned NOT NULL DEFAULT 0,
                branch_code varchar(32) NOT NULL DEFAULT '',
                detail text NULL,
                PRIMARY KEY  (log_id),
                KEY policy_key (policy_key),
                KEY at (at)
            ) {$c};",
            "CREATE TABLE {$t('quota')} (
                policy_key varchar(64) NOT NULL,
                branch_code varchar(32) NOT NULL,
                quota int unsigned NOT NULL,
                ketoan_used int unsigned NULL,
                ketoan_at datetime NULL,
                updated_at datetime NOT NULL,
                PRIMARY KEY  (policy_key, branch_code)
            ) {$c};",
            "CREATE TABLE {$t('cust_def')} (
                policy_key varchar(64) NOT NULL,
                quota int unsigned NOT NULL,
                updated_at datetime NOT NULL,
                PRIMARY KEY  (policy_key)
            ) {$c};",
            "CREATE TABLE {$t('cust_quota')} (
                phone varchar(32) NOT NULL,
                policy_key varchar(64) NOT NULL,
                quota int unsigned NOT NULL,
                ketoan_used int unsigned NOT NULL DEFAULT 0,
                ketoan_at datetime NOT NULL,
                customer_code varchar(64) NOT NULL DEFAULT '',
                updated_at datetime NOT NULL,
                PRIMARY KEY  (phone, policy_key)
            ) {$c};",
            "CREATE TABLE {$t('cls_group')} (
                code varchar(64) NOT NULL,
                parent_code varchar(64) NULL,
                name varchar(255) NOT NULL DEFAULT '',
                is_active tinyint unsigned NOT NULL DEFAULT 1,
                PRIMARY KEY  (code)
            ) {$c};",
            "CREATE TABLE {$t('cls_item')} (
                sku varchar(64) NOT NULL,
                group_code varchar(64) NULL,
                brand_code varchar(64) NULL,
                PRIMARY KEY  (sku),
                KEY group_code (group_code),
                KEY brand_code (brand_code)
            ) {$c};",
            "CREATE TABLE {$t('lots')} (
                branch_code varchar(32) NOT NULL,
                seq int unsigned NOT NULL,
                sku varchar(64) NOT NULL,
                lot_no varchar(64) NOT NULL DEFAULT '',
                exp_date date NULL,
                qty decimal(20,4) NOT NULL DEFAULT 0,
                warehouse_code varchar(32) NOT NULL DEFAULT '',
                PRIMARY KEY  (branch_code, seq),
                KEY branch_sku (branch_code, sku)
            ) {$c};",
        ];
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        foreach ($sql as $q) dbDelta($q);
        update_site_option(self::SCHEMA_OPTION, self::SCHEMA_VERSION);
    }

    /** Đã dựng bảng (bản nào cũng được — bản cũ vẫn đọc được chương trình / hạn mức số lượng tới khi ensure_schema nâng). */
    public static function has_schema()
    {
        return (string) get_site_option(self::SCHEMA_OPTION, '') !== '';
    }

    /** Bảng hạn mức lượt đã có (bản 2026-12-30.1 trở lên). */
    public static function quota_ready()
    {
        return strcmp((string) get_site_option(self::SCHEMA_OPTION, ''), '2026-12-30.1') >= 0;
    }

    /** [2026-12-30] Bảng lượt theo khách + nhóm / nhãn / lô đã có (bản 2026-12-30.2 trở lên). */
    public static function context_ready()
    {
        return strcmp((string) get_site_option(self::SCHEMA_OPTION, ''), '2026-12-30.2') >= 0;
    }

    private static function now()
    {
        return current_time('mysql', true);
    }

    private static function r4($n)
    {
        return TGS_POS_Promo_Js::r4((float) $n);
    }

    /** Ghi nhật ký (không chặn việc chính khi ghi lỗi). */
    public static function log($event, $key = '', $version = 0, $detail = null, $branch = '')
    {
        global $wpdb;
        $wpdb->insert(self::table('log'), [
            'at' => self::now(), 'event' => substr((string) $event, 0, 24), 'policy_key' => substr((string) $key, 0, 64),
            'version' => max(0, (int) $version), 'branch_code' => substr((string) $branch, 0, 32),
            'detail' => $detail === null ? null : (is_string($detail) ? $detail : wp_json_encode($detail, JSON_UNESCAPED_UNICODE)),
        ]);
    }

    private static function prune_log()
    {
        global $wpdb;
        $t = self::table('log');
        $cut = (int) $wpdb->get_var("SELECT log_id FROM {$t} ORDER BY log_id DESC LIMIT 1 OFFSET " . self::LOG_KEEP);
        if ($cut > 0) $wpdb->query($wpdb->prepare("DELETE FROM {$t} WHERE log_id <= %d", $cut));
    }

    // ── Định nghĩa chương trình ────────────────────────────────────────────────────────────────────────────────────────

    private static function day_or_null($v)
    {
        if ($v === null) return [true, null];
        if (!is_string($v) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) || !checkdate((int) substr($v, 5, 2), (int) substr($v, 8, 2), (int) substr($v, 0, 4))) return [false, null];
        return [true, $v];
    }

    /**
     * Kiểm khuôn một bản lấy từ GET /api/v1/policies (khung nhìn listPolicies của Core). Chỉ khuôn — không duyệt theo ngưỡng.
     * @param array|object $raw
     * @return array{0: array|null, 1: string} [bản đã chuẩn hoá | null, lý do bỏ]
     */
    public static function check_def($raw)
    {
        if (is_object($raw)) $raw = get_object_vars($raw);
        if (!is_array($raw)) return [null, 'không phải đối tượng'];
        $key = $raw['policyKey'] ?? null;
        if (!is_string($key) || !preg_match(self::KEY_RE, $key)) return [null, 'policyKey sai khuôn'];
        $ver = $raw['version'] ?? null;
        if (!is_int($ver) || $ver < 1 || $ver > 4294967295) return [null, 'version phải là số nguyên dương'];
        $rc = $raw['ruleContract'] ?? null;
        if (!TGS_POS_Promo_Core::has_contract($rc)) return [null, 'khuôn luật không có ở máy bán: ' . (is_string($rc) ? substr($rc, 0, 64) : '?')];
        if (!empty($raw['problem'])) return [null, 'kế toán báo: ' . substr((string) $raw['problem'], 0, 200)];
        [$okf, $from] = self::day_or_null($raw['effectiveFrom'] ?? null);
        [$okt, $to] = self::day_or_null($raw['effectiveTo'] ?? null);
        if (!$okf || !$okt) return [null, 'effectiveFrom / effectiveTo sai khuôn YYYY-MM-DD'];
        $hash = $raw['contentHash'] ?? '';
        if (!is_string($hash) || $hash === '' || strlen($hash) > 128) return [null, 'thiếu contentHash'];
        $scope = $raw['scope'] ?? new stdClass();
        if (is_array($scope) && $scope === []) $scope = new stdClass();
        if (!is_array($scope) && !is_object($scope)) return [null, 'scope sai khuôn'];
        $store = isset($raw['store']) && is_string($raw['store']) ? $raw['store'] : 'inline';
        if (!in_array($store, ['inline', 'module'], true)) return [null, 'store sai khuôn'];
        $params = $raw['params'] ?? null;
        if ($params === null) return [null, 'bản không có nội dung'];
        // Giữ {} / [] đúng như JSON để khuôn zod (bản PHP) phân biệt được.
        $json = wp_json_encode($params, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
        $obj = json_decode((string) $json);
        if (!TGS_POS_Promo_Core::parse($rc, $obj)['ok']) return [null, 'nội dung không đúng khuôn của Rule Contract ' . $rc];
        $owner = isset($raw['ownerModule']) && is_string($raw['ownerModule']) ? substr($raw['ownerModule'], 0, 32) : '';
        $pid = isset($raw['policyId']) && is_string($raw['policyId']) ? substr($raw['policyId'], 0, 128) : '';
        return [[
            'policy_key' => $key, 'version' => $ver, 'rule_contract' => $rc, 'owner_module' => $owner, 'store' => $store, 'policy_id' => $pid,
            'scope' => (string) wp_json_encode($scope, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'effective_from' => $from, 'effective_to' => $to,
            'content_hash' => $hash, 'params' => (string) $json,
        ], ''];
    }

    /**
     * Ghi các bản kéo về. $opts: complete (bool — lần kéo trọn vẹn, được gỡ bản không còn thấy), source (chuỗi ngắn).
     * @return array{stored:int,changed:int,unchanged:int,rejected:int,removed:int,restored:int}
     */
    public static function store_defs(array $items, array $opts = [])
    {
        self::ensure_schema();
        global $wpdb;
        $t = self::table('defs');
        $now = self::now();
        $source = substr((string) ($opts['source'] ?? 'bridge'), 0, 32);
        $out = ['stored' => 0, 'changed' => 0, 'unchanged' => 0, 'rejected' => 0, 'removed' => 0, 'restored' => 0];
        $seen = [];
        foreach ($items as $raw) {
            [$d, $why] = self::check_def($raw);
            if ($d === null) {
                $out['rejected']++;
                $arr = is_object($raw) ? get_object_vars($raw) : (is_array($raw) ? $raw : []);
                self::log('reject', is_string($arr['policyKey'] ?? null) ? $arr['policyKey'] : '', is_int($arr['version'] ?? null) ? $arr['version'] : 0, ['reason' => $why, 'source' => $source]);
                continue;
            }
            $seen[$d['policy_key'] . '|' . $d['version']] = true;
            $row = $wpdb->get_row($wpdb->prepare("SELECT def_id, content_hash, params, scope, effective_from, effective_to, removed_at FROM {$t} WHERE policy_key = %s AND version = %d", $d['policy_key'], $d['version']), ARRAY_A);
            if (!$row) {
                $wpdb->insert($t, $d + ['source' => $source, 'first_seen' => $now, 'last_seen' => $now, 'removed_at' => null]);
                $out['stored']++;
                self::log('store', $d['policy_key'], $d['version'], ['hash' => $d['content_hash'], 'rule' => $d['rule_contract'], 'from' => $d['effective_from'], 'to' => $d['effective_to']]);
                continue;
            }
            $same = $row['content_hash'] === $d['content_hash'] && $row['params'] === $d['params'] && $row['scope'] === $d['scope']
                && (string) $row['effective_from'] === (string) $d['effective_from'] && (string) $row['effective_to'] === (string) $d['effective_to'];
            $upd = ['last_seen' => $now];
            if (!$same) {
                $upd += $d + ['source' => $source];
                $out['changed']++;
                self::log('change', $d['policy_key'], $d['version'], ['hashBefore' => $row['content_hash'], 'hash' => $d['content_hash'], 'from' => $d['effective_from'], 'to' => $d['effective_to']]);
            } else {
                $out['unchanged']++;
            }
            if ($row['removed_at'] !== null) {
                $upd['removed_at'] = null;
                $out['restored']++;
                self::log('restore', $d['policy_key'], $d['version']);
            }
            $wpdb->update($t, $upd, ['def_id' => (int) $row['def_id']]);
        }
        if (!empty($opts['complete'])) {
            $live = $wpdb->get_results("SELECT def_id, policy_key, version FROM {$t} WHERE removed_at IS NULL", ARRAY_A);
            foreach ($live as $r) {
                if (isset($seen[$r['policy_key'] . '|' . $r['version']])) continue;
                $wpdb->update($t, ['removed_at' => $now], ['def_id' => (int) $r['def_id']]);
                $out['removed']++;
                self::log('remove', $r['policy_key'], (int) $r['version'], ['reason' => 'kế toán không còn trả bản này ở lần kéo trọn vẹn']);
            }
        }
        $prev = get_site_option(self::SYNC_OPTION, []);
        update_site_option(self::SYNC_OPTION, array_merge(is_array($prev) ? $prev : [], [
            'defsAt' => gmdate('Y-m-d\TH:i:s\Z'), 'defs' => $out, 'complete' => !empty($opts['complete']),
        ]));
        self::prune_log();
        return $out;
    }

    /**
     * Bản còn chạy được từ hôm nay ($today, giờ site) trở đi: chưa gỡ, chưa hết hiệu lực. Khuôn LocalPolicyDef của pos-core
     * (params / scope giữ đối tượng JSON). Chọn bản phủ ngày, cửa sổ chiến dịch, chi nhánh / kênh do luật (evaluate) làm.
     */
    public static function live_defs($today = null)
    {
        if (!self::has_schema()) return [];
        global $wpdb;
        $t = self::table('defs');
        $today = $today ?: current_time('Y-m-d');
        $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$t} WHERE removed_at IS NULL AND (effective_to IS NULL OR effective_to >= %s) ORDER BY policy_key, version", $today), ARRAY_A);
        $out = [];
        foreach ($rows ?: [] as $r) {
            $out[] = [
                'policyKey' => $r['policy_key'], 'policyId' => $r['policy_id'], 'version' => (int) $r['version'], 'ruleContract' => $r['rule_contract'],
                'ownerModule' => $r['owner_module'], 'store' => $r['store'], 'scope' => json_decode($r['scope']) ?: new stdClass(),
                'effectiveFrom' => $r['effective_from'], 'effectiveTo' => $r['effective_to'], 'contentHash' => $r['content_hash'],
                'params' => json_decode($r['params']),
            ];
        }
        return $out;
    }

    /** Phiên bản bộ chương trình (promotionsVersion của /pos/bootstrap, ETag của /pos/promotions). */
    public static function version($today = null)
    {
        $parts = [];
        foreach (self::live_defs($today) as $d) $parts[] = $d['policyKey'] . '@' . $d['version'] . '#' . $d['contentHash'] . '|' . $d['effectiveTo'];
        return $parts ? 'g7-' . substr(hash('sha256', implode("\n", $parts)), 0, 16) : '';
    }

    // ── Hạn mức ────────────────────────────────────────────────────────────────────────────────────────────────────────

    private static function num_or_null($v)
    {
        if ($v === null || $v === '') return null;
        if (!is_numeric($v)) return false;
        $n = (float) $v;
        return ($n < 0 || $n > 1e9) ? false : self::r4($n);
    }

    private static function bump_used($key, $kind, $branch, $ketoan, $now)
    {
        global $wpdb;
        $t = self::table('used');
        $wpdb->query($wpdb->prepare(
            "INSERT INTO {$t} (policy_key, kind, branch_code, used, ketoan_used, ketoan_at, updated_at) VALUES (%s, %s, %s, %f, %f, %s, %s)
             ON DUPLICATE KEY UPDATE used = GREATEST(used, VALUES(ketoan_used)), ketoan_used = VALUES(ketoan_used), ketoan_at = VALUES(ketoan_at), updated_at = VALUES(updated_at)",
            $key, $kind, $branch, $ketoan, $ketoan, $now, $now
        ));
    }

    /**
     * Hạn mức số lượng NT-BH-088 từ GET /api/v1/m/pos/promo/limits/log (items: { key, limits: { gift|discountQty: { total, perShop, shops } },
     * used: { total, shops: [{ branch, gift, discountQty }] } }). Mức: thay hết dòng của mã. Đã dùng: max(WP, kế toán) từng shop.
     * $opts['complete'] = lần kéo trọn vẹn → mã không còn hạn mức ở kế toán thì bỏ mức (số đã dùng giữ để đối soát).
     */
    public static function store_limits(array $items, array $opts = [])
    {
        self::ensure_schema();
        global $wpdb;
        $lt = self::table('limits');
        $now = self::now();
        $out = ['keys' => 0, 'rejected' => 0, 'cleared' => 0];
        $seen = [];
        foreach ($items as $it) {
            $it = TGS_POS_Promo_Core::to_array($it);
            $key = is_array($it) ? ($it['key'] ?? null) : null;
            if (!is_string($key) || !preg_match(self::KEY_RE, $key)) { $out['rejected']++; self::log('limit-reject', '', 0, ['reason' => 'key sai khuôn']); continue; }
            $rows = [];
            $bad = false;
            foreach (self::KINDS as $kind) {
                $p = $it['limits'][$kind] ?? null;
                if ($p === null) continue;
                if (!is_array($p)) { $bad = true; break; }
                $col = $kind === 'gift' ? 'gift_max' : 'discount_qty_max';
                $put = static function ($b, $v) use (&$rows, &$bad, $col) {
                    $n = self::num_or_null($v);
                    if ($n === false || !is_string($b) || $b === '' || strlen($b) > 32) { $bad = true; return; }
                    if ($n === null) return;
                    $rows[$b][$col] = $n;
                };
                if (array_key_exists('total', $p)) $put(self::TOTAL, $p['total']);
                if (array_key_exists('perShop', $p)) $put(self::EACH, $p['perShop']);
                foreach ((is_array($p['shops'] ?? null) ? $p['shops'] : []) as $b => $v) $put((string) $b, $v);
            }
            $shops = $it['used']['shops'] ?? [];
            if ($bad || !is_array($shops)) { $out['rejected']++; self::log('limit-reject', $key, 0, ['reason' => 'mức / số đã dùng sai khuôn']); continue; }
            $seen[$key] = true;
            $out['keys']++;
            $wpdb->query($wpdb->prepare("UPDATE {$lt} SET gift_max = NULL, discount_qty_max = NULL, updated_at = %s WHERE policy_key = %s", $now, $key));
            foreach ($rows as $b => $cols) {
                $wpdb->query($wpdb->prepare(
                    "INSERT INTO {$lt} (policy_key, branch_code, gift_max, discount_qty_max, updated_at) VALUES (%s, %s, " . (isset($cols['gift_max']) ? '%f' : 'NULL') . ', ' . (isset($cols['discount_qty_max']) ? '%f' : 'NULL') . ", %s)
                     ON DUPLICATE KEY UPDATE gift_max = VALUES(gift_max), discount_qty_max = VALUES(discount_qty_max), updated_at = VALUES(updated_at)",
                    array_values(array_filter([$key, (string) $b, $cols['gift_max'] ?? null, $cols['discount_qty_max'] ?? null, $now], static function ($x) { return $x !== null; }))
                ));
            }
            foreach ($shops as $s) {
                $b = is_array($s) ? ($s['branch'] ?? null) : null;
                if (!is_string($b) || $b === '' || strlen($b) > 32) continue;
                foreach (self::KINDS as $kind) {
                    $n = self::num_or_null($s[$kind] ?? 0);
                    if ($n === false || $n === null) continue;
                    self::bump_used($key, $kind, $b, $n, $now);
                }
            }
        }
        if (!empty($opts['complete'])) {
            foreach ($wpdb->get_col("SELECT DISTINCT policy_key FROM {$lt} WHERE gift_max IS NOT NULL OR discount_qty_max IS NOT NULL") as $k) {
                if (isset($seen[$k])) continue;
                $wpdb->query($wpdb->prepare("UPDATE {$lt} SET gift_max = NULL, discount_qty_max = NULL, updated_at = %s WHERE policy_key = %s", $now, $k));
                $out['cleared']++;
                self::log('limit-clear', $k, 0, ['reason' => 'kế toán không còn hạn mức số lượng cho mã này']);
            }
        }
        $wpdb->query("DELETE FROM {$lt} WHERE gift_max IS NULL AND discount_qty_max IS NULL AND program_quota IS NULL");
        $prev = get_site_option(self::SYNC_OPTION, []);
        update_site_option(self::SYNC_OPTION, array_merge(is_array($prev) ? $prev : [], ['limitsAt' => gmdate('Y-m-d\TH:i:s\Z'), 'limits' => $out]));
        return $out;
    }

    /**
     * Hạn mức chương trình bán BH12 theo shop (GET /api/v1/sale-programs): dòng { program_code, branch_code, quota_qty, used_qty, active }.
     * $opts['complete'] → chương trình / shop không còn trong lần kéo trọn vẹn thì bỏ hạn mức (chương trình đó bị bỏ qua như Core).
     */
    public static function store_programs(array $rows, array $opts = [])
    {
        self::ensure_schema();
        global $wpdb;
        $lt = self::table('limits');
        $now = self::now();
        $out = ['rows' => 0, 'rejected' => 0, 'cleared' => 0];
        $seen = [];
        foreach ($rows as $r) {
            $r = TGS_POS_Promo_Core::to_array($r);
            $code = is_array($r) ? ($r['program_code'] ?? null) : null;
            $b = is_array($r) ? ($r['branch_code'] ?? null) : null;
            $q = self::num_or_null($r['quota_qty'] ?? null);
            $u = self::num_or_null($r['used_qty'] ?? 0);
            if (!is_string($code) || !preg_match(self::KEY_RE, $code) || !is_string($b) || $b === '' || strlen($b) > 32 || $b === self::TOTAL || $b === self::EACH || $q === false || $q === null || $u === false) {
                $out['rejected']++;
                continue;
            }
            $seen[$code . '|' . $b] = true;
            $out['rows']++;
            $wpdb->query($wpdb->prepare(
                "INSERT INTO {$lt} (policy_key, branch_code, program_quota, program_active, updated_at) VALUES (%s, %s, %f, %d, %s)
                 ON DUPLICATE KEY UPDATE program_quota = VALUES(program_quota), program_active = VALUES(program_active), updated_at = VALUES(updated_at)",
                $code, $b, $q, empty($r['active']) ? 0 : 1, $now
            ));
            self::bump_used($code, 'program', $b, (float) ($u ?? 0), $now);
        }
        if (!empty($opts['complete'])) {
            foreach ($wpdb->get_results("SELECT policy_key, branch_code FROM {$lt} WHERE program_quota IS NOT NULL", ARRAY_A) as $x) {
                if (isset($seen[$x['policy_key'] . '|' . $x['branch_code']])) continue;
                $wpdb->query($wpdb->prepare("UPDATE {$lt} SET program_quota = NULL, program_active = NULL, updated_at = %s WHERE policy_key = %s AND branch_code = %s", $now, $x['policy_key'], $x['branch_code']));
                $out['cleared']++;
            }
            $wpdb->query("DELETE FROM {$lt} WHERE gift_max IS NULL AND discount_qty_max IS NULL AND program_quota IS NULL");
        }
        $prev = get_site_option(self::SYNC_OPTION, []);
        update_site_option(self::SYNC_OPTION, array_merge(is_array($prev) ? $prev : [], ['programsAt' => gmdate('Y-m-d\TH:i:s\Z'), 'programs' => $out]));
        return $out;
    }

    /** Dòng mức của các mã (null = mọi mã có mức số lượng). @return array<string, array<int, array>> */
    private static function limit_rows(?array $keys = null, $for_update = false)
    {
        global $wpdb;
        if (!self::has_schema() || ($keys !== null && !$keys)) return [];
        $lt = self::table('limits');
        $where = 'WHERE (gift_max IS NOT NULL OR discount_qty_max IS NOT NULL)';
        $args = [];
        if ($keys !== null) {
            $where .= ' AND policy_key IN (' . implode(',', array_fill(0, count($keys), '%s')) . ')';
            $args = array_values($keys);
        }
        $q = "SELECT policy_key, branch_code, gift_max, discount_qty_max FROM {$lt} {$where} ORDER BY policy_key, branch_code" . ($for_update ? ' FOR UPDATE' : '');
        $rows = $wpdb->get_results($args ? $wpdb->prepare($q, $args) : $q, ARRAY_A);
        $m = [];
        foreach ($rows ?: [] as $r) {
            $m[$r['policy_key']][] = ['branch' => $r['branch_code'], 'gift' => $r['gift_max'] === null ? null : (float) $r['gift_max'], 'discountQty' => $r['discount_qty_max'] === null ? null : (float) $r['discount_qty_max']];
        }
        return $m;
    }

    /** maxOf của Core: mức tổng và mức của shop (dòng riêng, không thì dòng mặc định); null = không giới hạn. */
    public static function max_of(array $rows, $branch, $kind)
    {
        $total = null; $own = null; $each = null;
        foreach ($rows as $r) {
            if ($r['branch'] === self::TOTAL && $total === null) $total = $r[$kind];
            elseif ($r['branch'] === self::EACH && $each === null) $each = $r[$kind];
            elseif ($r['branch'] === $branch && $own === null) $own = $r[$kind];
        }
        return ['total' => $total, 'shop' => $own ?? $each];
    }

    /** remainingOf của Core: min(tổng còn, shop còn), không âm; null = không giới hạn. */
    public static function remaining_of(array $max, $used_total, $used_shop)
    {
        $parts = [];
        if ($max['total'] !== null) $parts[] = $max['total'] - $used_total;
        if ($max['shop'] !== null) $parts[] = $max['shop'] - $used_shop;
        return $parts ? self::r4(max(0, min($parts))) : null;
    }

    /** Đã dùng: [mã][loại] => ['total' => SUM mọi shop, 'shop' => của $branch]. */
    private static function used_of(array $keys, $branch, $for_update = false)
    {
        global $wpdb;
        if (!$keys) return [];
        $ut = self::table('used');
        $q = $wpdb->prepare("SELECT policy_key, kind, branch_code, used FROM {$ut} WHERE policy_key IN (" . implode(',', array_fill(0, count($keys), '%s')) . ')' . ($for_update ? ' FOR UPDATE' : ''), array_values($keys));
        $m = [];
        foreach ($wpdb->get_results($q, ARRAY_A) ?: [] as $r) {
            $k = $r['policy_key']; $kind = $r['kind'];
            if (!isset($m[$k][$kind])) $m[$k][$kind] = ['total' => 0.0, 'shop' => 0.0];
            $m[$k][$kind]['total'] = self::r4($m[$k][$kind]['total'] + (float) $r['used']);
            if ($r['branch_code'] === $branch) $m[$k][$kind]['shop'] = self::r4($m[$k][$kind]['shop'] + (float) $r['used']);
        }
        return $m;
    }

    /** Trạng thái hạn mức các mã ở một shop (như limitState của Core). */
    private static function states($branch, ?array $keys = null, $for_update = false)
    {
        $rows_by = self::limit_rows($keys, $for_update);
        $list = array_keys($rows_by);
        sort($list, SORT_STRING);
        $used = self::used_of($list, $branch, $for_update);
        $out = [];
        foreach ($list as $k) {
            $s = ['key' => $k];
            foreach (self::KINDS as $kind) {
                $max = self::max_of($rows_by[$k], $branch, $kind);
                $u = $used[$k][$kind] ?? ['total' => 0.0, 'shop' => 0.0];
                $s[$kind] = ['max' => $max, 'usedTotal' => $u['total'], 'usedShop' => $u['shop'], 'remaining' => self::remaining_of($max, $u['total'], $u['shop'])];
            }
            $out[] = $s;
        }
        return $out;
    }

    /** GET /pos/promo/limits như Core posLimits: [{ policyKey, gift: { remaining }, discountQty: { remaining } }]. */
    public static function limits_for($branch)
    {
        return array_map(static function ($s) {
            return ['policyKey' => $s['key'], 'gift' => ['remaining' => $s['gift']['remaining']], 'discountQty' => ['remaining' => $s['discountQty']['remaining']]];
        }, self::states((string) $branch));
    }

    /**
     * Áp được của chương trình bán BH12 ở shop (như programAvailability của Core). Chỉ bản store = module của ban-hang có hạn mức theo shop.
     * @return array<string, array> mã → [] | ['skip' => lý do] | ['info' => ['quota' => …]]
     */
    public static function availability_for($branch, ?array $defs = null)
    {
        global $wpdb;
        $branch = (string) $branch;
        $defs = $defs ?? self::live_defs();
        $codes = [];
        foreach ($defs as $d) {
            $d = (array) $d;
            if (($d['store'] ?? '') === 'module' && ($d['ownerModule'] ?? '') === 'ban-hang') $codes[$d['policyKey']] = true;
        }
        if (!$codes) return [];
        $rows = [];
        if (self::has_schema()) {
            $lt = self::table('limits');
            $keys = array_keys($codes);
            $q = $wpdb->prepare("SELECT policy_key, branch_code, program_quota, program_active FROM {$lt} WHERE program_quota IS NOT NULL AND policy_key IN (" . implode(',', array_fill(0, count($keys), '%s')) . ')', $keys);
            foreach ($wpdb->get_results($q, ARRAY_A) ?: [] as $r) $rows[$r['policy_key']][$r['branch_code']] = $r;
        }
        $used = self::used_of(array_keys($codes), $branch);
        $out = [];
        foreach (array_keys($codes) as $code) {
            $code = (string) $code;
            if (empty($rows[$code])) { $out[$code] = ['skip' => 'chương trình bán không còn trong BH12']; continue; }
            $any = reset($rows[$code]);
            if ((int) $any['program_active'] !== 1) { $out[$code] = ['skip' => "chương trình {$code} đã ngừng"]; continue; }
            if ($branch === '') { $out[$code] = ['skip' => 'chương trình bán có hạn mức theo cửa hàng — cần branchCode']; continue; }
            $q = $rows[$code][$branch] ?? null;
            if (!$q) { $out[$code] = ['skip' => "cửa hàng {$branch} không được giao hạn mức của chương trình {$code}"]; continue; }
            $quota = (float) $q['program_quota'];
            $u = (float) ($used[$code]['program']['shop'] ?? 0);
            if ($u >= $quota) { $out[$code] = ['skip' => "cửa hàng {$branch} đã hết hạn mức chương trình {$code} (đã dùng " . TGS_POS_Promo_Js::str($u) . ' / ' . TGS_POS_Promo_Js::str($quota) . ')']; continue; }
            $out[$code] = ['info' => ['quota' => ['branchCode' => $branch, 'quotaQty' => $quota, 'usedQty' => $u, 'remaining' => $quota - $u]]];
        }
        return $out;
    }

    // ── Trừ hạn mức ────────────────────────────────────────────────────────────────────────────────────────────────────

    /**
     * qtyUsesOf của Core (+ số lượng chương trình bán BH12): theo mã — quà = SL dòng quà quy ĐVT nhỏ nhất; hàng được giảm = promoQty
     * hoặc cả dòng (dòng có tiền giảm theo chương trình); program = SL mọi dòng mang mã (như reconcileSaleUsage).
     * Dòng: { policyRef: { key }, isGift, unitQty, unitRatio?, promoDiscount?, promoQty? } (đơn máy bán) hoặc { qty } (phiếu BH10, ĐVT nhỏ nhất).
     * @return array<string, array{gift: float, discountQty: float, program: float}>
     */
    public static function qty_uses(array $lines)
    {
        $m = [];
        foreach ($lines as $l) {
            $l = TGS_POS_Promo_Core::to_array($l);
            $key = is_array($l) ? ($l['policyRef']['key'] ?? null) : null;
            if (!is_string($key) || $key === '') continue;
            $base = isset($l['unitQty']) ? self::r4((float) $l['unitQty'] * (float) ($l['unitRatio'] ?? 1)) : self::r4((float) ($l['qty'] ?? 0));
            if (!isset($m[$key])) $m[$key] = ['gift' => 0.0, 'discountQty' => 0.0, 'program' => 0.0];
            if (!empty($l['isGift'])) $m[$key]['gift'] = self::r4($m[$key]['gift'] + $base);
            elseif ((float) ($l['promoDiscount'] ?? $l['discount'] ?? 0) > 0) $m[$key]['discountQty'] = self::r4($m[$key]['discountQty'] + (isset($l['promoQty']) ? (float) $l['promoQty'] : $base));
            if ($base > 0) $m[$key]['program'] = self::r4($m[$key]['program'] + $base);
        }
        ksort($m, SORT_STRING);
        return $m;
    }

    /**
     * Trừ hạn mức của một chứng từ. PHẢI gọi trong giao dịch MySQL của người gọi (khoá dòng mức FOR UPDATE tới hết giao dịch) trừ khi
     * $opts['own_tx'] = true. Đã trừ chứng từ này rồi → không trừ lại (already).
     * $opts: source ('pos' | 'bh10'), force (bool — phiếu đã bán thật ở kế toán: không chặn, chỉ ghi + nhật ký phần vượt), own_tx,
     * quotaKeys (mã của mọi dòng mang chương trình — hạn mức lượt NT-BH-025; mã không có trong $lines vẫn ghi một dòng lượt),
     * customer [2026-12-30] (SĐT khách của đơn — hạn mức lượt mỗi khách `@khach`; ghi vào dòng lượt để đếm).
     * @return array{ok: bool, already?: bool, shorts: array, uses: array, quota?: array, customer?: array} — quota / customer = hết lượt (không force → ok false)
     */
    public static function consume($branch, array $lines, $ref, array $opts = [])
    {
        global $wpdb;
        $branch = (string) $branch;
        $ref = substr((string) $ref, 0, 100);
        $need = self::qty_uses($lines);
        foreach ((array) ($opts['quotaKeys'] ?? []) as $qk) {
            if (is_string($qk) && $qk !== '' && !isset($need[$qk])) $need[$qk] = ['gift' => 0.0, 'discountQty' => 0.0, 'program' => 0.0];
        }
        ksort($need, SORT_STRING);
        if (!$need || $ref === '' || $branch === '') return ['ok' => true, 'shorts' => [], 'uses' => $need];
        $own = !empty($opts['own_tx']);
        // Trong giao dịch của người gọi: không nâng bảng (CREATE / ALTER ngầm commit) — create_locked đã nâng trước khi mở giao dịch.
        if ($own || !self::has_schema()) self::ensure_schema();
        if ($own) $wpdb->query('START TRANSACTION');
        $ust = self::table('uses');
        $keys = array_keys($need);
        $done = $wpdb->get_col($wpdb->prepare("SELECT policy_key FROM {$ust} WHERE ref_id = %s", $ref));
        if ($done) {
            if ($own) $wpdb->query('COMMIT');
            return ['ok' => true, 'already' => true, 'shorts' => [], 'uses' => $need];
        }
        // Hạn mức lượt (như checkQuota): khoá dòng mức lượt của shop × mã rồi đếm bằng đọc khoá — đơn tranh lượt cuối chạy nối tiếp.
        $quota = self::quota_shorts($branch, $keys, $ref, true);
        if ($quota && empty($opts['force'])) {
            if ($own) $wpdb->query('ROLLBACK');
            return ['ok' => false, 'shorts' => [], 'quota' => $quota, 'uses' => $need];
        }
        // [2026-12-30] Lượt theo khách (hạn mức `@khach`, như checkCustomerQuota): khoá mức theo mã rồi đếm bằng đọc khoá.
        $customer = self::phone_of($opts['customer'] ?? '');
        $cust = $customer !== '' ? self::customer_shorts($customer, $keys, $ref, true) : [];
        if ($cust && empty($opts['force'])) {
            if ($own) $wpdb->query('ROLLBACK');
            return ['ok' => false, 'shorts' => [], 'customer' => $cust, 'uses' => $need];
        }
        // Khoá mức của các mã (thứ tự mã cố định) → hai đơn cùng mã ở hai shop chạy nối tiếp, số tổng không vượt.
        $shorts = self::shorts_of(self::states($branch, $keys, true), $need);
        if ($shorts && empty($opts['force'])) {
            if ($own) $wpdb->query('ROLLBACK');
            return ['ok' => false, 'shorts' => $shorts, 'uses' => $need];
        }
        $now = self::now();
        $src = substr((string) ($opts['source'] ?? 'pos'), 0, 16);
        $ut = self::table('used');
        $programs = self::program_keys($keys);
        foreach ($need as $k => $u) {
            $prog = isset($programs[$k]) ? $u['program'] : 0.0;
            $wpdb->insert($ust, ['ref_id' => $ref, 'policy_key' => $k, 'branch_code' => $branch, 'source' => $src, 'gift' => $u['gift'], 'discount_qty' => $u['discountQty'], 'program_qty' => $prog, 'created_at' => $now]
                + ($customer !== '' && self::context_ready() ? ['customer_ref' => $customer] : []));
            foreach (['gift' => $u['gift'], 'discountQty' => $u['discountQty'], 'program' => $prog] as $kind => $n) {
                if ($n <= 0) continue;
                $wpdb->query($wpdb->prepare(
                    "INSERT INTO {$ut} (policy_key, kind, branch_code, used, updated_at) VALUES (%s, %s, %s, %f, %s) ON DUPLICATE KEY UPDATE used = used + VALUES(used), updated_at = VALUES(updated_at)",
                    $k, $kind, $branch, $n, $now
                ));
            }
        }
        if ($shorts) self::log('over', '', 0, ['ref' => $ref, 'source' => $src, 'shorts' => $shorts], $branch);
        if ($quota) self::log('quota-over', '', 0, ['ref' => $ref, 'source' => $src, 'quota' => $quota], $branch);
        if ($cust) self::log('customer-over', '', 0, ['ref' => $ref, 'source' => $src, 'customer' => $cust], $branch);
        if ($own) $wpdb->query('COMMIT');
        return ['ok' => true, 'shorts' => $shorts, 'uses' => $need] + ($quota ? ['quota' => $quota] : []) + ($cust ? ['customer' => $cust] : []);
    }

    // [2026-12-25 Võ Hoàng] G8 — huỷ đơn chờ QR của shop local trả lượt hạn mức như releaseUses của Core khi huỷ đơn (đóng góp)
    /**
     * Trả lượt hạn mức đã trừ cho $ref (đơn huỷ). Gọi trong giao dịch của người gọi. Gọi lại → không trả hai lần.
     * @return int số mã đã trả
     */
    public static function release($ref)
    {
        global $wpdb;
        $ref = substr((string) $ref, 0, 100);
        if ($ref === '' || !self::has_schema()) return 0;
        $ust = self::table('uses');
        $ut = self::table('used');
        $rows = (array) $wpdb->get_results($wpdb->prepare("SELECT policy_key, branch_code, gift, discount_qty, program_qty FROM {$ust} WHERE ref_id = %s", $ref), ARRAY_A);
        $now = self::now();
        foreach ($rows as $r) {
            foreach (['gift' => $r['gift'], 'discountQty' => $r['discount_qty'], 'program' => $r['program_qty']] as $kind => $n) {
                if ((float) $n <= 0) continue;
                $wpdb->query($wpdb->prepare("UPDATE {$ut} SET used = GREATEST(0, used - %f), updated_at = %s WHERE policy_key = %s AND kind = %s AND branch_code = %s",
                    (float) $n, $now, $r['policy_key'], $kind, $r['branch_code']));
            }
        }
        if ($rows) {
            $wpdb->query($wpdb->prepare("DELETE FROM {$ust} WHERE ref_id = %s", $ref));
            self::log('release', '', 0, ['ref' => $ref, 'keys' => array_column($rows, 'policy_key')], (string) $rows[0]['branch_code']);
        }
        return count($rows);
    }

    /** limitShorts của Core: phần vượt phần còn lại. */
    private static function shorts_of(array $states, array $need)
    {
        $shorts = [];
        foreach ($states as $s) {
            foreach (self::KINDS as $kind) {
                $k = $s[$kind];
                $n = $need[$s['key']][$kind] ?? 0;
                if ($k['remaining'] === null || $n <= 0 || $n <= $k['remaining'] + 1e-9) continue;
                $shorts[] = ['policyKey' => $s['key'], 'kind' => $kind, 'remaining' => $k['remaining'], 'need' => $n, 'total' => $k['max']['total'], 'shop' => $k['max']['shop'], 'usedTotal' => $k['usedTotal'], 'usedShop' => $k['usedShop']];
            }
        }
        usort($shorts, static function ($a, $b) { return TGS_POS_Promo_Js::locale_compare($a['policyKey'], $b['policyKey']) ?: TGS_POS_Promo_Js::locale_compare($a['kind'], $b['kind']); });
        return $shorts;
    }

    /** Kiểm trước (không khoá) phần vượt hạn mức của đơn — để từ chối sớm, trước khi cấp số phiếu. Số chốt vẫn do consume() trong giao dịch. */
    public static function shorts_for($branch, array $lines)
    {
        $need = self::qty_uses($lines);
        if (!$need || !self::has_schema()) return [];
        return self::shorts_of(self::states((string) $branch, array_keys($need)), $need);
    }

    /** Mã là chương trình bán BH12 (có hạn mức theo shop đã kéo về). */
    private static function program_keys(array $keys)
    {
        global $wpdb;
        if (!$keys) return [];
        $lt = self::table('limits');
        $q = $wpdb->prepare("SELECT DISTINCT policy_key FROM {$lt} WHERE program_quota IS NOT NULL AND policy_key IN (" . implode(',', array_fill(0, count($keys), '%s')) . ')', array_values($keys));
        return array_fill_keys($wpdb->get_col($q) ?: [], true);
    }

    /** Câu báo như limitMessage của Core. */
    public static function short_message(array $shorts, $branch)
    {
        $label = ['gift' => 'SL quà tặng', 'discountQty' => 'SL hàng được giảm'];
        $parts = array_map(static function ($s) use ($label) {
            return $s['policyKey'] . ' — ' . $label[$s['kind']] . ' còn ' . TGS_POS_Promo_Js::vnd($s['remaining']) . ', đơn ' . TGS_POS_Promo_Js::vnd($s['need']);
        }, $shorts);
        return 'Chương trình khuyến mại hết hạn mức số lượng ở ' . $branch . ': ' . implode('; ', $parts) . ' — tặng / giảm tới phần còn lại (hoặc bỏ khuyến mại đó) rồi thanh toán lại';
    }

    // ── Hạn mức lượt (NT-BH-025) ───────────────────────────────────────────────────────────────────────────────────────

    // [2026-12-30 Võ Hoàng] G7 — hạn mức lượt theo shop như kế toán (quotaState / checkQuota): kéo mức + số kế toán đếm, WP đếm lượt của mình (đóng góp)
    /**
     * Ghi hạn mức lượt của MỘT shop từ GET /api/v1/m/pos/promo/quota?branch=&keys= (items: [{ key, quota, used, left }] — Core chỉ trả mã có hạn
     * mức ở shop). $opts['keys'] = các mã đã hỏi: mã đã hỏi mà kế toán không trả → shop không còn hạn mức lượt mã đó (xoá dòng).
     * @return array{keys: int, rejected: int, cleared: int}
     */
    public static function store_quotas($branch, array $items, array $opts = [])
    {
        self::ensure_schema();
        global $wpdb;
        $branch = (string) $branch;
        $out = ['keys' => 0, 'rejected' => 0, 'cleared' => 0];
        if ($branch === '' || strlen($branch) > 32 || $branch === self::EACH) { $out['rejected'] = count($items); return $out; }
        $qt = self::table('quota');
        $now = self::now();
        $seen = [];
        foreach ($items as $it) {
            $it = TGS_POS_Promo_Core::to_array($it);
            $key = is_array($it) ? ($it['key'] ?? null) : null;
            $quota = is_array($it) ? ($it['quota'] ?? null) : null;
            $used = is_array($it) ? ($it['used'] ?? 0) : null;
            if (!is_string($key) || !preg_match(self::KEY_RE, $key) || !is_numeric($quota) || (float) $quota < 0 || (float) $quota > 1e9 || floor((float) $quota) != (float) $quota
                || !is_numeric($used) || (float) $used < 0 || (float) $used > 1e9) {
                $out['rejected']++;
                self::log('quota-reject', is_string($key) ? substr($key, 0, 64) : '', 0, ['reason' => 'hạn mức lượt sai khuôn'], $branch);
                continue;
            }
            $seen[$key] = true;
            $out['keys']++;
            $wpdb->query($wpdb->prepare(
                "INSERT INTO {$qt} (policy_key, branch_code, quota, ketoan_used, ketoan_at, updated_at) VALUES (%s, %s, %d, %d, %s, %s)
                 ON DUPLICATE KEY UPDATE quota = VALUES(quota), ketoan_used = VALUES(ketoan_used), ketoan_at = VALUES(ketoan_at), updated_at = VALUES(updated_at)",
                $key, $branch, (int) $quota, (int) $used, $now, $now
            ));
        }
        foreach ((array) ($opts['keys'] ?? []) as $k) {
            if (!is_string($k) || isset($seen[$k]) || !preg_match(self::KEY_RE, $k)) continue;
            if ($wpdb->query($wpdb->prepare("DELETE FROM {$qt} WHERE policy_key = %s AND branch_code = %s", $k, $branch))) {
                $out['cleared']++;
                self::log('quota-clear', $k, 0, ['reason' => 'kế toán không còn hạn mức lượt của mã này ở shop'], $branch);
            }
        }
        $prev = get_site_option(self::SYNC_OPTION, []);
        update_site_option(self::SYNC_OPTION, array_merge(is_array($prev) ? $prev : [], ['quotaAt' => gmdate('Y-m-d\TH:i:s\Z'), 'quota' => $out]));
        return $out;
    }

    /**
     * quotaState của Core cho shop: [{ key, quota, used, left }] — chỉ mã có hạn mức lượt. Dùng = max(số dòng lượt WP của mã × shop,
     * số kế toán đếm lúc kéo + dòng lượt đơn WP ghi sau lần kéo). $exclude: bỏ lượt của chính chứng từ. $for_update: khoá dòng mức (thứ tự
     * mã cố định) rồi đếm bằng đọc khoá — hai đơn tranh lượt cuối chạy nối tiếp, đơn sau thấy lượt của đơn trước (như checkQuota).
     */
    public static function quota_state($branch, array $keys, $exclude = '', $for_update = false)
    {
        global $wpdb;
        $branch = (string) $branch;
        $list = array_values(array_unique(array_filter(array_map('strval', $keys), static function ($k) { return $k !== ''; })));
        sort($list, SORT_STRING);
        if (!$list || $branch === '' || !self::quota_ready()) return [];
        $qt = self::table('quota');
        $ust = self::table('uses');
        $rows = (array) $wpdb->get_results($wpdb->prepare(
            "SELECT policy_key, quota, ketoan_used, ketoan_at FROM {$qt} WHERE branch_code = %s AND policy_key IN (" . implode(',', array_fill(0, count($list), '%s')) . ') ORDER BY policy_key' . ($for_update ? ' FOR UPDATE' : ''),
            array_merge([$branch], $list)
        ), ARRAY_A);
        $lock = $for_update ? ' FOR UPDATE' : '';
        $out = [];
        foreach ($rows as $r) {
            $mine = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$ust} WHERE policy_key = %s AND branch_code = %s AND ref_id <> %s{$lock}", $r['policy_key'], $branch, (string) $exclude));
            $used = $mine;
            if ($r['ketoan_used'] !== null) {
                $after = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$ust} WHERE policy_key = %s AND branch_code = %s AND ref_id <> %s AND source = 'pos' AND created_at > %s{$lock}",
                    $r['policy_key'], $branch, (string) $exclude, (string) $r['ketoan_at']));
                $used = max($mine, (int) $r['ketoan_used'] + $after);
            }
            $quota = (int) $r['quota'];
            $out[] = ['key' => (string) $r['policy_key'], 'quota' => $quota, 'used' => $used, 'left' => max(0, $quota - $used)];
        }
        return $out;
    }

    /** Chương trình đã hết lượt ở shop (checkQuota của Core): [{ key, quota, used }]. */
    public static function quota_shorts($branch, array $keys, $exclude = '', $for_update = false)
    {
        $out = [];
        foreach (self::quota_state($branch, $keys, $exclude, $for_update) as $s) {
            if ($s['used'] >= $s['quota']) $out[] = ['key' => $s['key'], 'quota' => $s['quota'], 'used' => $s['used']];
        }
        return $out;
    }

    /** Câu báo hết lượt như quotaMessage của Core. */
    public static function quota_message(array $shorts, $branch)
    {
        return 'Chương trình khuyến mại hết lượt ở ' . $branch . ': ' . implode('; ', array_map(static function ($s) {
            return $s['key'] . ' (đã dùng ' . (int) $s['used'] . '/' . (int) $s['quota'] . ')';
        }, $shorts)) . ' — bỏ khuyến mại đó khỏi đơn rồi thanh toán lại';
    }

    // ── Lượt theo khách (hạn mức `@khach`, NT-BH-049 K6) ───────────────────────────────────────────────────────────────────

    // [2026-12-30 Võ Hoàng] G7 — lượt khuyến mại theo khách cho shop local như kế toán checkCustomerQuota: mức + số kế toán đếm (mọi shop,
    // máy bán + BH10) kéo theo SĐT, WP cộng đơn của mình ghi sau lần kéo; kế toán không trả lời → chỉ đếm đơn WP (đóng góp)
    /** SĐT chuẩn (chỉ chữ số); dưới 9 số → '' (như kế toán: khách lẻ / SĐT sai không xét lượt theo khách). */
    public static function phone_of($v)
    {
        $d = preg_replace('/\D+/', '', is_scalar($v) ? (string) $v : '');
        return strlen($d) >= 9 && strlen($d) <= 32 ? $d : '';
    }

    /**
     * Ghi lượt theo khách kéo từ GET /api/v1/m/pos/promo/quota?phone=&keys= (khoá `customer`: { phone, code, partners, items }).
     * $opts['keys'] = các mã đã hỏi (rỗng = mọi chương trình có hạn mức theo khách): mã đã hỏi mà kế toán không trả → không còn hạn mức theo
     * khách (xoá dòng của SĐT, và mức chung khi hỏi trọn bộ $opts['complete']). Mức (quota) ghi luôn vào bảng mức chung cust_def.
     * @return array{keys: int, rejected: int, cleared: int}
     */
    public static function store_customer_quota(array $customer, array $opts = [])
    {
        self::ensure_schema();
        global $wpdb;
        $out = ['keys' => 0, 'rejected' => 0, 'cleared' => 0];
        $phone = self::phone_of($customer['phone'] ?? '');
        $code = is_string($customer['code'] ?? null) ? substr(trim($customer['code']), 0, 64) : '';
        $items = is_array($customer['items'] ?? null) ? $customer['items'] : [];
        $ct = self::table('cust_quota');
        $dt = self::table('cust_def');
        $now = self::now();
        $seen = [];
        foreach ($items as $it) {
            $it = TGS_POS_Promo_Core::to_array($it);
            $key = is_array($it) ? ($it['key'] ?? null) : null;
            $quota = is_array($it) ? ($it['quota'] ?? null) : null;
            $used = is_array($it) ? ($it['used'] ?? 0) : null;
            if (!is_string($key) || !preg_match(self::KEY_RE, $key) || !is_numeric($quota) || (float) $quota < 0 || (float) $quota > 1e9 || floor((float) $quota) != (float) $quota
                || !is_numeric($used) || (float) $used < 0 || (float) $used > 1e9) {
                $out['rejected']++;
                self::log('cust-reject', is_string($key) ? substr($key, 0, 64) : '', 0, ['reason' => 'lượt theo khách sai khuôn']);
                continue;
            }
            $seen[$key] = true;
            $out['keys']++;
            $wpdb->query($wpdb->prepare("INSERT INTO {$dt} (policy_key, quota, updated_at) VALUES (%s, %d, %s) ON DUPLICATE KEY UPDATE quota = VALUES(quota), updated_at = VALUES(updated_at)", $key, (int) $quota, $now));
            if ($phone === '') continue;
            $wpdb->query($wpdb->prepare(
                "INSERT INTO {$ct} (phone, policy_key, quota, ketoan_used, ketoan_at, customer_code, updated_at) VALUES (%s, %s, %d, %d, %s, %s, %s)
                 ON DUPLICATE KEY UPDATE quota = VALUES(quota), ketoan_used = VALUES(ketoan_used), ketoan_at = VALUES(ketoan_at), customer_code = VALUES(customer_code), updated_at = VALUES(updated_at)",
                $phone, $key, (int) $quota, (int) $used, $now, $code, $now
            ));
        }
        $asked = array_values(array_filter((array) ($opts['keys'] ?? []), static function ($k) { return is_string($k) && preg_match(self::KEY_RE, $k); }));
        if (!$asked) {
            // Hỏi mọi chương trình: mã không còn trong danh sách = không còn hạn mức theo khách.
            $asked = array_map('strval', (array) $wpdb->get_col("SELECT policy_key FROM {$dt}"));
            if ($phone !== '') $asked = array_merge($asked, array_map('strval', (array) $wpdb->get_col($wpdb->prepare("SELECT policy_key FROM {$ct} WHERE phone = %s", $phone))));
        }
        foreach (array_unique($asked) as $k) {
            if (isset($seen[$k])) continue;
            $n = $phone !== '' ? (int) $wpdb->query($wpdb->prepare("DELETE FROM {$ct} WHERE phone = %s AND policy_key = %s", $phone, $k)) : 0;
            if (!empty($opts['complete'])) {
                $n += (int) $wpdb->query($wpdb->prepare("DELETE FROM {$dt} WHERE policy_key = %s", $k));
                $wpdb->query($wpdb->prepare("DELETE FROM {$ct} WHERE policy_key = %s", $k));
            }
            if ($n) { $out['cleared']++; self::log('cust-clear', $k, 0, ['reason' => 'kế toán không còn hạn mức lượt theo khách của mã này']); }
        }
        if (!empty($opts['complete'])) {
            $prev = get_site_option(self::SYNC_OPTION, []);
            update_site_option(self::SYNC_OPTION, array_merge(is_array($prev) ? $prev : [], ['custDefAt' => gmdate('Y-m-d\TH:i:s\Z'), 'custDef' => $out]));
        }
        return $out;
    }

    /** Mã có hạn mức lượt theo khách (bảng mức chung) trong $keys. */
    public static function customer_keys(array $keys)
    {
        global $wpdb;
        $list = array_values(array_unique(array_filter(array_map('strval', $keys), static function ($k) { return $k !== ''; })));
        if (!$list || !self::context_ready()) return [];
        $dt = self::table('cust_def');
        $got = (array) $wpdb->get_col($wpdb->prepare("SELECT policy_key FROM {$dt} WHERE policy_key IN (" . implode(',', array_fill(0, count($list), '%s')) . ')', $list));
        sort($got, SORT_STRING);
        return $got;
    }

    /**
     * customerQuotaState của kế toán cho SĐT: [{ key, quota, used, left, customer }] — chỉ mã có hạn mức theo khách. Mức = số kéo theo SĐT, không có
     * thì mức chung. Dùng = max(số dòng lượt WP của SĐT × mã, số kế toán đếm lúc kéo + dòng lượt đơn WP ghi sau lần kéo); chưa kéo theo SĐT này
     * (kế toán không trả lời) → chỉ đếm dòng lượt WP. customer = mã khách kế toán (khách chính) nếu biết, không thì SĐT.
     * $for_update: khoá dòng mức chung (thứ tự mã cố định) rồi đếm bằng đọc khoá — hai đơn của cùng khách chạy nối tiếp.
     */
    public static function customer_state($phone, array $keys, $exclude = '', $for_update = false)
    {
        global $wpdb;
        $phone = self::phone_of($phone);
        $list = array_values(array_unique(array_filter(array_map('strval', $keys), static function ($k) { return $k !== ''; })));
        sort($list, SORT_STRING);
        if ($phone === '' || !$list || !self::context_ready()) return [];
        $dt = self::table('cust_def');
        $ct = self::table('cust_quota');
        $ust = self::table('uses');
        $in = implode(',', array_fill(0, count($list), '%s'));
        $lock = $for_update ? ' FOR UPDATE' : '';
        $defs = (array) $wpdb->get_results($wpdb->prepare("SELECT policy_key, quota FROM {$dt} WHERE policy_key IN ({$in}) ORDER BY policy_key{$lock}", $list), ARRAY_A);
        $mine_rows = (array) $wpdb->get_results($wpdb->prepare("SELECT policy_key, quota, ketoan_used, ketoan_at, customer_code FROM {$ct} WHERE phone = %s AND policy_key IN ({$in}) ORDER BY policy_key{$lock}", array_merge([$phone], $list)), ARRAY_A);
        $pulled = [];
        foreach ($mine_rows as $r) $pulled[(string) $r['policy_key']] = $r;
        $quotas = [];
        foreach ($defs as $r) $quotas[(string) $r['policy_key']] = (int) $r['quota'];
        foreach ($pulled as $k => $r) $quotas[$k] = (int) $r['quota'];
        ksort($quotas, SORT_STRING);
        $out = [];
        foreach ($quotas as $k => $quota) {
            $mine = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$ust} WHERE policy_key = %s AND customer_ref = %s AND ref_id <> %s{$lock}", $k, $phone, (string) $exclude));
            $used = $mine;
            $who = $phone;
            if (isset($pulled[$k])) {
                $after = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$ust} WHERE policy_key = %s AND customer_ref = %s AND ref_id <> %s AND source = 'pos' AND created_at >= %s{$lock}",
                    $k, $phone, (string) $exclude, (string) $pulled[$k]['ketoan_at']));
                // >= (không phải >): lần hỏi kế toán chạy ngay trước khi ghi đơn — đơn ghi cùng giây với lần hỏi chưa có trong số kế toán.
                $used = max($mine, (int) $pulled[$k]['ketoan_used'] + $after);
                if ((string) $pulled[$k]['customer_code'] !== '') $who = (string) $pulled[$k]['customer_code'];
            }
            $out[] = ['key' => (string) $k, 'quota' => $quota, 'used' => $used, 'left' => max(0, $quota - $used), 'customer' => $who, 'pulled' => isset($pulled[$k])];
        }
        return $out;
    }

    /** Chương trình khách đã hết lượt (checkCustomerQuota): [{ key, quota, used, customer }]. */
    public static function customer_shorts($phone, array $keys, $exclude = '', $for_update = false)
    {
        $out = [];
        foreach (self::customer_state($phone, $keys, $exclude, $for_update) as $s) {
            if ($s['used'] >= $s['quota']) $out[] = ['key' => $s['key'], 'quota' => $s['quota'], 'used' => $s['used'], 'customer' => $s['customer']];
        }
        return $out;
    }

    /** Câu báo như máy chủ kế toán khi khách hết lượt (order-service NT-BH-049). */
    public static function customer_message(array $shorts)
    {
        return 'Khách ' . (string) ($shorts[0]['customer'] ?? '') . ' đã dùng hết lượt khuyến mại: ' . implode('; ', array_map(static function ($s) {
            return $s['key'] . ' (đã dùng ' . (int) $s['used'] . '/' . (int) $s['quota'] . ')';
        }, $shorts)) . ' — bỏ khuyến mại đó khỏi đơn rồi thanh toán lại';
    }

    // ── Nhóm / nhãn / lô cho chương trình phạm vi nhóm, nhãn, lọc lô / HSD ─────────────────────────────────────────────────

    // [2026-12-30 Võ Hoàng] G7 — nhóm hàng (cây), mã → nhóm / nhãn, lô còn tồn theo shop: cầu nối kéo về để luật Core điền dòng như withClasses / withLots (đóng góp)
    const CLASSES_FRESH = 7 * 86400;
    const LOTS_FRESH = 86400;

    /**
     * Ghi trọn bộ nhóm hàng + mã → nhóm / nhãn (thay toàn bộ). $groups: [{ code, parentCode, name, isActive }] (GET /api/v1/item-classes/group);
     * $items: [{ sku, groupCode, brandCode }] (GET /api/v1/products). Bộ thiếu (kéo lỗi giữa chừng) thì người gọi không gọi hàm này.
     * @return array{groups: int, items: int, rejected: int}
     */
    public static function store_classes(array $groups, array $items, array $opts = [])
    {
        self::ensure_schema();
        global $wpdb;
        $out = ['groups' => 0, 'items' => 0, 'rejected' => 0];
        $g = [];
        foreach ($groups as $r) {
            $r = TGS_POS_Promo_Core::to_array($r);
            $code = is_array($r) && is_string($r['code'] ?? null) ? trim($r['code']) : '';
            if ($code === '' || strlen($code) > 64) { $out['rejected']++; continue; }
            $par = is_string($r['parentCode'] ?? null) && trim($r['parentCode']) !== '' && strlen(trim($r['parentCode'])) <= 64 ? trim($r['parentCode']) : null;
            $g[$code] = [$code, $par, substr((string) ($r['name'] ?? ''), 0, 255), (!isset($r['isActive']) || $r['isActive']) ? 1 : 0];
        }
        $it = [];
        foreach ($items as $r) {
            $r = TGS_POS_Promo_Core::to_array($r);
            $sku = is_array($r) && is_string($r['sku'] ?? null) ? trim($r['sku']) : '';
            if ($sku === '' || strlen($sku) > 64) { $out['rejected']++; continue; }
            $gc = is_string($r['groupCode'] ?? null) && $r['groupCode'] !== '' && strlen($r['groupCode']) <= 64 ? $r['groupCode'] : null;
            $bc = is_string($r['brandCode'] ?? null) && $r['brandCode'] !== '' && strlen($r['brandCode']) <= 64 ? $r['brandCode'] : null;
            $it[$sku] = [$sku, $gc, $bc];
        }
        $gt = self::table('cls_group');
        $itt = self::table('cls_item');
        $wpdb->query('START TRANSACTION');
        $wpdb->query("DELETE FROM {$gt}");
        $wpdb->query("DELETE FROM {$itt}");
        foreach (array_chunk(array_values($g), 300) as $chunk) {
            $vals = [];
            foreach ($chunk as $row) $vals[] = $row[1] === null ? $wpdb->prepare('(%s, NULL, %s, %d)', $row[0], $row[2], $row[3]) : $wpdb->prepare('(%s, %s, %s, %d)', $row[0], $row[1], $row[2], $row[3]);
            $wpdb->query("INSERT INTO {$gt} (code, parent_code, name, is_active) VALUES " . implode(',', $vals));
        }
        foreach (array_chunk(array_values($it), 500) as $chunk) {
            $vals = [];
            foreach ($chunk as $row) {
                $vals[] = '(' . $wpdb->prepare('%s', $row[0]) . ',' . ($row[1] === null ? 'NULL' : $wpdb->prepare('%s', $row[1])) . ',' . ($row[2] === null ? 'NULL' : $wpdb->prepare('%s', $row[2])) . ')';
            }
            $wpdb->query("INSERT INTO {$itt} (sku, group_code, brand_code) VALUES " . implode(',', $vals));
        }
        $wpdb->query('COMMIT');
        $out['groups'] = count($g);
        $out['items'] = count($it);
        $prev = get_site_option(self::SYNC_OPTION, []);
        update_site_option(self::SYNC_OPTION, array_merge(is_array($prev) ? $prev : [], ['classesAt' => gmdate('Y-m-d\TH:i:s\Z'), 'classes' => $out]));
        return $out;
    }

    /**
     * Ghi lô còn tồn của một shop (thay toàn bộ lô của shop) từ GET /api/v1/m/pos/promo/quota?branch=&lots=1 (khoá `lots`: { warehouseCode, items }).
     * Giữ nguyên thứ tự kế toán trả (mã → hạn sớm trước → không hạn cuối → số lô).
     * @return array{lots: int, rejected: int}
     */
    public static function store_lots($branch, array $lots, array $opts = [])
    {
        self::ensure_schema();
        global $wpdb;
        $branch = (string) $branch;
        $out = ['lots' => 0, 'rejected' => 0];
        $items = is_array($lots['items'] ?? null) ? array_values($lots['items']) : [];
        if ($branch === '' || strlen($branch) > 32 || $branch === self::EACH) { $out['rejected'] = count($items); return $out; }
        $wh = is_string($lots['warehouseCode'] ?? null) ? substr($lots['warehouseCode'], 0, 32) : '';
        $lt = self::table('lots');
        $rows = [];
        $seq = 0;
        foreach ($items as $r) {
            $r = TGS_POS_Promo_Core::to_array($r);
            $sku = is_array($r) && is_string($r['sku'] ?? null) ? $r['sku'] : '';
            $exp = is_array($r) ? ($r['expDate'] ?? null) : null;
            $qty = is_array($r) ? ($r['qty'] ?? null) : null;
            if ($sku === '' || strlen($sku) > 64 || !is_numeric($qty) || (float) $qty <= 0 || ($exp !== null && (!is_string($exp) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $exp)))
                || !is_string($r['lotNo'] ?? '') || strlen((string) ($r['lotNo'] ?? '')) > 64) { $out['rejected']++; continue; }
            $seq++;
            $rows[] = '(' . $wpdb->prepare('%s, %d, %s, %s, ', $branch, $seq, $sku, (string) ($r['lotNo'] ?? '')) . ($exp === null ? 'NULL' : $wpdb->prepare('%s', $exp)) . ', ' . $wpdb->prepare('%f, %s', self::r4((float) $qty), $wh) . ')';
        }
        $wpdb->query('START TRANSACTION');
        $wpdb->query($wpdb->prepare("DELETE FROM {$lt} WHERE branch_code = %s", $branch));
        foreach (array_chunk($rows, 500) as $chunk) $wpdb->query("INSERT INTO {$lt} (branch_code, seq, sku, lot_no, exp_date, qty, warehouse_code) VALUES " . implode(',', $chunk));
        $wpdb->query('COMMIT');
        $out['lots'] = count($rows);
        $prev = get_site_option(self::SYNC_OPTION, []);
        $prev = is_array($prev) ? $prev : [];
        $at = is_array($prev['lotsAt'] ?? null) ? $prev['lotsAt'] : [];
        $at[$branch] = gmdate('Y-m-d\TH:i:s\Z');
        update_site_option(self::SYNC_OPTION, array_merge($prev, ['lotsAt' => $at]));
        return $out;
    }

    private static function fresh($iso, $max)
    {
        $t = is_string($iso) ? strtotime($iso) : false;
        return $t !== false && time() - $t <= $max;
    }

    /**
     * Ngữ cảnh luật cho bộ chương trình ở shop: ['classes' => bảng tra mã → { g, b } | null, 'lots' => [ { sku, lotNo, expDate, qty } ] | null].
     * null = không cần (không chương trình nào dùng) hoặc chưa kéo / quá cũ → luật để "không kết luận" (bỏ qua chương trình đó) như trước.
     * Bảng tra chỉ gồm mã có nhóm (kèm cha) giao nhóm của phạm vi hoặc nhãn thuộc nhãn của phạm vi — mã khác điền [] / null cho kết quả như nhau.
     * $skus: chỉ các mã này (WP kiểm đơn); null = mọi mã (máy bán tải về). Máy bán và WP dùng chung hàm này nên cùng dữ liệu.
     */
    public static function context_for($branch, array $defs, ?array $skus = null)
    {
        global $wpdb;
        $out = ['classes' => null, 'lots' => null];
        if (!self::context_ready() || !$defs) return $out;
        $need = TGS_POS_Promo_Core::context_needs($defs);
        $sync = get_site_option(self::SYNC_OPTION, []);
        $sync = is_array($sync) ? $sync : [];
        $sku_list = $skus === null ? null : array_values(array_unique(array_filter(array_map('strval', $skus), static function ($x) { return $x !== ''; })));
        if ($need['classes'] && self::fresh($sync['classesAt'] ?? null, self::CLASSES_FRESH)) {
            $parent = [];
            foreach ((array) $wpdb->get_results('SELECT code, parent_code FROM ' . self::table('cls_group'), ARRAY_A) as $r) $parent[(string) $r['code']] = $r['parent_code'] === null ? null : (string) $r['parent_code'];
            $want = array_fill_keys($need['groups'], true);
            $hit = [];
            foreach (array_keys($parent) as $code) {
                foreach (TGS_POS_Promo_Core::class_chain($code, $parent) as $c) if (isset($want[$c])) { $hit[] = (string) $code; break; }
            }
            foreach ($need['groups'] as $gcode) if (!isset($parent[$gcode])) $hit[] = $gcode;
            $hit = array_values(array_unique($hit));
            $conds = [];
            $args = [];
            if ($hit) { $conds[] = 'group_code IN (' . implode(',', array_fill(0, count($hit), '%s')) . ')'; $args = array_merge($args, $hit); }
            if ($need['brands']) { $conds[] = 'brand_code IN (' . implode(',', array_fill(0, count($need['brands']), '%s')) . ')'; $args = array_merge($args, $need['brands']); }
            $group_of = [];
            $brand_of = [];
            if ($conds && ($sku_list === null || $sku_list)) {
                $q = 'SELECT sku, group_code, brand_code FROM ' . self::table('cls_item') . ' WHERE (' . implode(' OR ', $conds) . ')';
                if ($sku_list) { $q .= ' AND sku IN (' . implode(',', array_fill(0, count($sku_list), '%s')) . ')'; $args = array_merge($args, $sku_list); }
                foreach ((array) $wpdb->get_results($wpdb->prepare($q, $args), ARRAY_A) as $r) {
                    $group_of[(string) $r['sku']] = $r['group_code'] === null ? null : (string) $r['group_code'];
                    $brand_of[(string) $r['sku']] = $r['brand_code'] === null ? null : (string) $r['brand_code'];
                }
            }
            $out['classes'] = TGS_POS_Promo_Core::class_lookup($group_of, $brand_of, $parent);
        }
        $branch = (string) $branch;
        $lots_at = is_array($sync['lotsAt'] ?? null) ? $sync['lotsAt'] : [];
        if ($need['lots'] && $branch !== '' && self::fresh($lots_at[$branch] ?? null, self::LOTS_FRESH)) {
            $q = 'SELECT sku, lot_no, exp_date, qty FROM ' . self::table('lots') . ' WHERE branch_code = %s';
            $args = [$branch];
            if ($sku_list !== null) {
                if (!$sku_list) { $out['lots'] = []; return $out; }
                $q .= ' AND sku IN (' . implode(',', array_fill(0, count($sku_list), '%s')) . ')';
                $args = array_merge($args, $sku_list);
            }
            $pool = [];
            foreach ((array) $wpdb->get_results($wpdb->prepare($q . ' ORDER BY seq', $args), ARRAY_A) as $r) {
                $pool[] = ['sku' => (string) $r['sku'], 'lotNo' => (string) $r['lot_no'], 'expDate' => $r['exp_date'] === null ? null : (string) $r['exp_date'], 'qty' => (float) $r['qty']];
            }
            $out['lots'] = $pool;
        }
        return $out;
    }

    /** Tuỳ chọn with_classes / with_lots cho TGS_POS_Promo_Core::evaluate_policies từ context_for (thiếu dữ liệu → không có khoá). */
    public static function context_opts($branch, array $ctx)
    {
        $o = [];
        if (is_array($ctx['classes'] ?? null)) {
            $lookup = $ctx['classes'];
            $o['with_classes'] = static function (array $lines) use ($lookup) { return TGS_POS_Promo_Core::fill_classes($lines, $lookup); };
        }
        if (is_array($ctx['lots'] ?? null)) {
            $pool = $ctx['lots'];
            $b = (string) $branch;
            $o['with_lots'] = static function (array $lines) use ($pool, $b) { return TGS_POS_Promo_Core::fill_lots($lines, $b, $pool); };
        }
        return $o;
    }

    /**
     * Đối soát đêm (G7) cho một shop — chỉ đọc. $orders: id đơn gốc WP → ['code', 'lines'] (đơn có dòng khuyến mại theo chương trình).
     * [2026-12-30] + promo_quota_gap (lượt WP đếm ≠ kế toán đếm lúc kéo, chỉ khi không có đơn WP ghi sau lần kéo) và promo_quota_over (lượt
     * đã dùng vượt hạn mức — đơn mất mạng gửi bù / phiếu BH10).
     * [2026-12-30] + promo_customer_over (khách đã dùng vượt lượt theo khách) và promo_customer_unchecked (lượt theo khách chỉ đếm đơn WP — chưa
     * hỏi được kế toán theo SĐT đó).
     * @return array{promo_limit_gap: array, promo_limit_over: array, promo_use_missing: array, promo_quota_gap: array, promo_quota_over: array, promo_customer_over: array, promo_customer_unchecked: array}
     */
    public static function reconcile($branch, array $orders = [])
    {
        global $wpdb;
        $out = ['promo_limit_gap' => [], 'promo_limit_over' => [], 'promo_use_missing' => [], 'promo_quota_gap' => [], 'promo_quota_over' => [], 'promo_customer_over' => [], 'promo_customer_unchecked' => []];
        if (!self::has_schema() || (string) $branch === '') return $out;
        $ut = self::table('used');
        foreach ((array) $wpdb->get_results($wpdb->prepare("SELECT policy_key, kind, used, ketoan_used, ketoan_at FROM {$ut} WHERE branch_code = %s AND ketoan_used IS NOT NULL AND ABS(used - ketoan_used) > 0.00001 ORDER BY policy_key, kind", $branch), ARRAY_A) as $r) {
            $out['promo_limit_gap'][] = ['policyKey' => $r['policy_key'], 'kind' => $r['kind'], 'wpUsed' => (float) $r['used'], 'ketoanUsed' => (float) $r['ketoan_used'], 'ketoanAt' => (string) $r['ketoan_at']];
        }
        foreach (self::states((string) $branch) as $s) {
            foreach (self::KINDS as $kind) {
                $k = $s[$kind];
                $over_shop = $k['max']['shop'] !== null && $k['usedShop'] > $k['max']['shop'] + 1e-9;
                $over_total = $k['max']['total'] !== null && $k['usedTotal'] > $k['max']['total'] + 1e-9;
                if ($over_shop || $over_total) $out['promo_limit_over'][] = ['policyKey' => $s['key'], 'kind' => $kind, 'usedShop' => $k['usedShop'], 'shopMax' => $k['max']['shop'], 'usedTotal' => $k['usedTotal'], 'totalMax' => $k['max']['total']];
            }
        }
        if (self::quota_ready()) {
            $qt = self::table('quota');
            $ust = self::table('uses');
            foreach ((array) $wpdb->get_results($wpdb->prepare("SELECT policy_key, quota, ketoan_used, ketoan_at FROM {$qt} WHERE branch_code = %s ORDER BY policy_key", (string) $branch), ARRAY_A) as $r) {
                $mine = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$ust} WHERE policy_key = %s AND branch_code = %s", $r['policy_key'], (string) $branch));
                if ($r['ketoan_used'] !== null) {
                    $after = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$ust} WHERE policy_key = %s AND branch_code = %s AND source = 'pos' AND created_at > %s", $r['policy_key'], (string) $branch, (string) $r['ketoan_at']));
                    if ($after === 0 && $mine !== (int) $r['ketoan_used']) $out['promo_quota_gap'][] = ['policyKey' => $r['policy_key'], 'wpUsed' => $mine, 'ketoanUsed' => (int) $r['ketoan_used'], 'ketoanAt' => (string) $r['ketoan_at']];
                }
            }
            foreach (self::quota_state((string) $branch, (array) $wpdb->get_col($wpdb->prepare("SELECT policy_key FROM {$qt} WHERE branch_code = %s", (string) $branch))) as $s) {
                if ($s['used'] > $s['quota']) $out['promo_quota_over'][] = ['policyKey' => $s['key'], 'used' => $s['used'], 'quota' => $s['quota']];
            }
        }
        // [2026-12-30] Lượt theo khách: khách đã dùng vượt mức (đơn mất mạng gửi bù), khách chỉ đếm được đơn WP (chưa hỏi được kế toán).
        if (self::context_ready()) {
            $pairs = (array) $wpdb->get_results($wpdb->prepare('SELECT DISTINCT u.customer_ref, u.policy_key FROM ' . self::table('uses') . ' u JOIN ' . self::table('cust_def')
                . " d ON d.policy_key = u.policy_key WHERE u.branch_code = %s AND u.customer_ref <> '' ORDER BY u.customer_ref, u.policy_key LIMIT 500", (string) $branch), ARRAY_A);
            foreach ($pairs as $p) {
                foreach (self::customer_state((string) $p['customer_ref'], [(string) $p['policy_key']]) as $s) {
                    if ($s['used'] > $s['quota']) $out['promo_customer_over'][] = ['policyKey' => $s['key'], 'phone' => (string) $p['customer_ref'], 'customer' => $s['customer'], 'used' => $s['used'], 'quota' => $s['quota']];
                    if (!$s['pulled']) $out['promo_customer_unchecked'][] = ['policyKey' => $s['key'], 'phone' => (string) $p['customer_ref'], 'wpUsed' => $s['used'], 'quota' => $s['quota']];
                }
            }
        }
        if ($orders) {
            $refs = array_map(static function ($id) { return 'pos:' . $id; }, array_keys($orders));
            $have = array_flip((array) $wpdb->get_col($wpdb->prepare('SELECT DISTINCT ref_id FROM ' . self::table('uses') . ' WHERE ref_id IN (' . implode(',', array_fill(0, count($refs), '%s')) . ')', $refs)));
            foreach ($orders as $id => $o) {
                if (!isset($have['pos:' . $id])) $out['promo_use_missing'][] = ['orderId' => (string) $id, 'code' => $o['code'], 'keys' => array_values(array_unique(array_map(static function ($l) { return (string) $l['policyRef']['key']; }, $o['lines'])))];
            }
        }
        return $out;
    }

    /** Trạng thái cho quản trị mạng: lần kéo gần nhất, số bản, nhật ký mới nhất. */
    public static function status($log_limit = 50)
    {
        global $wpdb;
        $sync = get_site_option(self::SYNC_OPTION, []);
        if (!self::has_schema()) return ['schema' => false, 'sync' => $sync, 'live' => 0, 'log' => []];
        $t = self::table('log');
        return [
            'schema' => true, 'sync' => $sync, 'live' => count(self::live_defs()), 'version' => self::version(),
            'log' => $wpdb->get_results($wpdb->prepare("SELECT at, event, policy_key AS policyKey, version, branch_code AS branch, detail FROM {$t} ORDER BY log_id DESC LIMIT %d", max(1, min(500, (int) $log_limit))), ARRAY_A) ?: [],
        ];
    }
}
