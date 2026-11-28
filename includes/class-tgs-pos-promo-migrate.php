<?php
/**
 * Chuyển chương trình khuyến mại cũ (plugin tgs_selling_policy) sang khuôn khuyến mại `sale.promo.*` của kế toán — chạy một lần
 * (NT-BH-025). Kế toán chỉ tạo BẢN NHÁP; người có quyền duyệt ở màn Khuyến mại kế toán rồi mới áp.
 *
 *   wp tgs-pos promo-migrate [--dry-run]
 *
 * Nguồn: bảng toàn mạng `wp_global_selling_policy` (cùng tên bảng engine tgs_selling_policy đọc) — dòng `is_deleted = 0`,
 * `selling_policy_status = 1`, chưa hết hạn (`selling_policy_end_date` trống hoặc ≥ bây giờ; gồm cả chương trình chưa tới ngày).
 * Đích: `POST /api/v1/m/pos/promo/drafts/import` (client Cổng kế toán của site chạy lệnh — `--url=<site>`, header Idempotency-Key),
 * từng lô ≤ 200 mục; chạy lại an toàn (kế toán bỏ qua sourceRef đã chuyển).
 *
 * Ánh xạ (map_policy — hàm thuần, không gọi WP, test ở tests/test-promo-migrate.php) bám đúng cách engine cũ tính:
 *   1  Giá cố định          → sale.promo.tiered@1 (mỗi mã một mục, bậc số lượng, unitPrice)
 *   5  Giảm % / tiền        → sale.promo.tiered@1 (mỗi mã một mục, bậc số lượng, pct | amountPerUnit)
 *   13 Combo nhóm (chỉ bậc số lượng, không có % combo) → sale.promo.tiered@1 (mỗi mã một mục)
 *   2  Mua X tặng Y (một quà, không lọc HSD, không điều kiện) → sale.promo.buy_x_get_y@1 (mỗi mã mua một mục)
 *   15 Mua bất kỳ tặng món rẻ nhất → sale.promo.cheapest_free@1
 *   10 Voucher              → sale.promo.order_discount@1 + conditions.couponCodes = [mã voucher]
 *   Còn lại (4 giá theo lô, 7 VIP, 14 quà theo tổng đơn — cũ nhân quà theo bội số ngưỡng, loại tuỳ biến…) → "không chuyển được".
 * Cái gì engine cũ có mà khuôn mới không diễn tả được (lọc lô / HSD, nhóm hàng HCL, loại đơn, ĐVT quy đổi, trần giảm theo dòng…)
 * thì KHÔNG đoán — đưa chương trình vào danh sách không chuyển được kèm lý do.
 */

if (!defined('ABSPATH')) {
    exit;
}

class TGS_POS_Promo_Migrate
{
    const PATH = '/api/v1/m/pos/promo/drafts/import';
    const SOURCE = 'tgs_selling_policy';
    const TABLE = 'wp_global_selling_policy';
    const BATCH = 200;
    const KEY_RE = '/^[A-Za-z0-9][A-Za-z0-9._-]{1,63}$/';
    const TZ = 'Asia/Ho_Chi_Minh';

    const TYPE_NAMES = [
        1 => 'Giá cố định', 2 => 'Mua X tặng Y', 4 => 'Giá theo lô', 5 => 'Giảm % / tiền', 7 => 'VIP (cũ)', 10 => 'Voucher',
        12 => 'Tuỳ biến', 13 => 'Combo nhóm', 14 => 'Quà theo tổng đơn', 15 => 'Mua bất kỳ tặng món rẻ nhất',
    ];

    public static function init()
    {
        if (defined('WP_CLI') && WP_CLI) {
            WP_CLI::add_command('tgs-pos promo-migrate', [__CLASS__, 'cli']);
        }
    }

    // ── Lệnh WP-CLI ─────────────────────────────────────────────────────────────────────────────────────────────────

    /**
     * Chuyển chương trình khuyến mại còn hiệu lực của tgs_selling_policy sang bản nháp khuyến mại kế toán.
     *
     * [--dry-run]
     * : Không gọi kế toán, chỉ in bảng sẽ chuyển và danh sách không chuyển được.
     */
    public static function cli($args, $assoc)
    {
        $dry = !empty($assoc['dry-run']);
        global $wpdb;
        $T = self::TABLE;
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $T)) !== $T) {
            WP_CLI::error("Không thấy bảng {$T} (plugin tgs_selling_policy chưa cài?)");
        }
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM `{$T}` WHERE is_deleted = 0 AND selling_policy_status = 1
               AND (selling_policy_end_date IS NULL OR selling_policy_end_date = 0 OR selling_policy_end_date >= %d)
             ORDER BY selling_policy_id",
            time()
        ), ARRAY_A);

        $today = (new DateTime('now', new DateTimeZone(self::TZ)))->format('Y-m-d');
        $branch_of = self::branch_map((array) $rows);
        $items = [];
        $failed = [];
        $display = [];
        $used_keys = [];
        foreach ((array) $rows as $row) {
            $r = self::map_policy($row, ['today' => $today, 'branch_of' => $branch_of]);
            $id = (int) $row['selling_policy_id'];
            $name = (string) $row['selling_policy_title'];
            if ($r['reason'] !== null) {
                $failed[] = ['id' => $id, 'ten' => $name, 'ly_do' => $r['reason']];
                continue;
            }
            foreach ($r['items'] as $it) {
                // Mã trùng giữa hai chương trình (mã cũ trùng nhau) → dùng mã dựng từ id cho mục sau.
                if (isset($used_keys[strtolower($it['key'])])) {
                    $it['key'] = self::fallback_key($id, count($r['items']) > 1 ? $it['_n'] : 0);
                }
                $used_keys[strtolower($it['key'])] = true;
                $p = $it['params'];
                $display[] = [
                    'id' => $id,
                    'ten' => $name,
                    'loai_cu' => $it['_type'],
                    'khuon' => $it['ruleContract'],
                    'key' => $it['key'],
                    'cua_hang' => !empty($it['branchCodes']) ? implode(',', $it['branchCodes']) : '(mọi cửa hàng)',
                    'hieu_luc' => ($p['validFrom'] ?? '…') . ' → ' . ($p['validTo'] ?? '…') . ' (áp từ ' . $it['effectiveFrom'] . ')',
                    'canh_bao' => implode('; ', $r['warnings']),
                ];
                unset($it['_n'], $it['_type']);
                $items[] = $it;
            }
        }

        if ($display) {
            WP_CLI\Utils\format_items('table', $display, ['id', 'ten', 'loai_cu', 'khuon', 'key', 'cua_hang', 'hieu_luc', 'canh_bao']);
        } else {
            WP_CLI::line('Không có chương trình nào chuyển được.');
        }

        $created = 0;
        $skipped = 0;
        $errors = 0;
        if (!$dry && $items) {
            if (!class_exists('TGS_Acc_Api_Client')) {
                WP_CLI::error('Chưa bật Cổng kế toán');
            }
            foreach (array_chunk($items, self::BATCH) as $i => $chunk) {
                $res = self::send($chunk);
                if (is_wp_error($res)) {
                    $errors += count($chunk);
                    WP_CLI::warning('Lô ' . ($i + 1) . ' (' . count($chunk) . ' mục) lỗi: ' . $res->get_error_message());
                    continue;
                }
                foreach ((array) ($res['created'] ?? []) as $c) {
                    $created++;
                    WP_CLI::line('  tạo nháp ' . ($c['key'] ?? '') . ' ← ' . ($c['sourceRef'] ?? '') . ' (id ' . ($c['id'] ?? '') . ')');
                }
                foreach ((array) ($res['skipped'] ?? []) as $s) {
                    $skipped++;
                    WP_CLI::line('  bỏ qua ' . ($s['key'] ?? '') . ' ← ' . ($s['sourceRef'] ?? '') . ': ' . ($s['reason'] ?? 'đã chuyển trước đó'));
                }
            }
        }

        if ($failed) {
            WP_CLI::line('');
            WP_CLI::line('Không chuyển được:');
            WP_CLI\Utils\format_items('table', $failed, ['id', 'ten', 'ly_do']);
        }
        WP_CLI::line('');
        if ($dry) {
            WP_CLI::line(sprintf('[dry-run] Sẽ gửi %d mục (từ %d chương trình) · không chuyển được: %d', count($items), count($rows) - count($failed), count($failed)));
        } else {
            WP_CLI::line(sprintf('Tạo mới: %d · bỏ qua: %d · lỗi gửi: %d · không chuyển được: %d', $created, $skipped, $errors, count($failed)));
        }
        if ($errors) {
            WP_CLI::halt(1);
        }
    }

    /** blog_id → mã chi nhánh kế toán (cùng quy đổi Cổng kế toán dùng khi đẩy chứng từ / chính sách tích điểm). */
    private static function branch_map(array $rows)
    {
        $map = [];
        if (!class_exists('TGS_Acc_Source')) {
            return $map;
        }
        foreach ($rows as $row) {
            foreach (self::json_list($row['apply_to_blog_ids'] ?? '') as $bid) {
                $bid = (int) $bid;
                if ($bid > 0 && !isset($map[$bid])) {
                    $map[$bid] = (string) TGS_Acc_Source::branch_of_blog($bid);
                }
            }
        }
        return $map;
    }

    /**
     * Gửi một lô sang kế toán. @return array|WP_Error `data` của phản hồi
     * [2026-11-26 Võ Hoàng] Cổng kế toán mới: blog nối bằng khoá cài đặt chung (chain) cần header X-OKT-Blog để kế toán biết tenant —
     * gọi thẳng wp_remote_request với Config::url()/key() sẽ thiếu header đó. Nay đi client của blog đang chạy lệnh
     * (for_blog()->with_headers(Idempotency-Key)->post_json). Cổng cũ không có for_blog / with_headers → gọi thẳng như trước.
     */
    private static function send(array $items)
    {
        $payload = ['source' => self::SOURCE, 'items' => array_values($items)];
        $idem = 'promo-migrate-' . substr(hash('sha256', wp_json_encode($payload, JSON_UNESCAPED_UNICODE)), 0, 40);
        if (method_exists('TGS_Acc_Api_Client', 'for_blog') && method_exists('TGS_Acc_Api_Client', 'with_headers')) {
            $client = TGS_Acc_Api_Client::for_blog(get_current_blog_id());
            if (!$client->ready()) {
                return new WP_Error('ketoan_not_configured', 'Site chưa nối phần mềm kế toán (Quản trị → Cổng kế toán → Cài đặt)');
            }
            return $client->with_headers(['Idempotency-Key' => $idem])->post_json(self::PATH, $payload);
        }
        return self::send_raw($payload, $idem);
    }

    /** Đường lùi cho cổng cũ (không có for_blog / with_headers): địa chỉ + khoá của TGS_Acc_Config, gọi thẳng. */
    private static function send_raw(array $payload, $idem)
    {
        if (!class_exists('TGS_Acc_Config')) {
            return new WP_Error('ketoan_not_configured', 'Chưa bật Cổng kế toán');
        }
        $base = rtrim((string) TGS_Acc_Config::url(), '/');
        $key = (string) TGS_Acc_Config::key();
        if ($base === '' || $key === '') {
            return new WP_Error('ketoan_not_configured', 'Chưa khai địa chỉ / khoá API kế toán (Quản trị → Cổng kế toán → Cài đặt)');
        }
        $body = wp_json_encode($payload, JSON_UNESCAPED_UNICODE);
        $resp = wp_remote_request($base . self::PATH, [
            'method' => 'POST',
            'timeout' => max(60, (int) TGS_Acc_Config::get('timeout')),
            'headers' => [
                'X-Api-Key' => $key,
                'Accept' => 'application/json',
                'Content-Type' => 'application/json',
                'Idempotency-Key' => $idem,
            ],
            'body' => $body,
        ]);
        if (is_wp_error($resp)) {
            return $resp;
        }
        $code = (int) wp_remote_retrieve_response_code($resp);
        $json = json_decode((string) wp_remote_retrieve_body($resp), true);
        if (!is_array($json)) {
            return new WP_Error('ketoan_bad_response', "Kế toán trả về không phải JSON (HTTP {$code})");
        }
        if (empty($json['ok'])) {
            $err = (array) ($json['error'] ?? []);
            $msg = (string) ($err['code'] ?? 'ketoan_error') . ': ' . (string) ($err['message'] ?? "HTTP {$code}");
            if (!empty($err['details'])) {
                $msg .= ' — ' . wp_json_encode($err['details'], JSON_UNESCAPED_UNICODE);
            }
            return new WP_Error((string) ($err['code'] ?? 'ketoan_error'), $msg, ['status' => $code]);
        }
        return (array) ($json['data'] ?? []);
    }

    // ── Ánh xạ (thuần) ───────────────────────────────────────────────────────────────────────────────────────────────

    /**
     * Một dòng wp_global_selling_policy → các mục gửi kế toán.
     * @param array $row  cột của bảng (selling_rules / selling_policy_meta / apply_to_* là chuỗi JSON hoặc mảng)
     * @param array $opts today (YYYY-MM-DD giờ VN), branch_of (blog_id → mã chi nhánh kế toán, '' = chưa nối)
     * @return array{items: array[], reason: ?string, warnings: string[]}
     */
    public static function map_policy(array $row, array $opts)
    {
        $out = ['items' => [], 'reason' => null, 'warnings' => []];
        $fail = static function ($why) use (&$out) {
            $out['items'] = [];
            $out['reason'] = $why;
            return $out;
        };
        $id = (int) ($row['selling_policy_id'] ?? 0);
        $type = (int) ($row['selling_policy_type'] ?? 0);
        $title = trim((string) ($row['selling_policy_title'] ?? ''));
        $code = trim((string) ($row['selling_policy_code'] ?? ''));
        $today = (string) ($opts['today'] ?? gmdate('Y-m-d'));
        $branch_of = (array) ($opts['branch_of'] ?? []);
        $rules = self::json_arr($row['selling_rules'] ?? '');
        $meta = self::json_arr($row['selling_policy_meta'] ?? '');

        if (!in_array($type, [1, 2, 5, 10, 13, 15], true)) {
            $why = [
                4 => 'giá theo lô hàng (lô của website) — khai lại ở BH18 loại "Theo lô hàng" bằng số lô của kế toán (NT-BH-064)',
                7 => 'chính sách VIP cũ — đã chuyển sang tích điểm, engine cũ không còn tự áp',
                14 => 'quà theo tổng đơn — chương trình cũ nhân quà theo bội số ngưỡng / cho chọn quà, khuôn order_gift chỉ tặng một bộ cố định',
            ];
            return $fail($why[$type] ?? ('loại ' . $type . ' (' . (self::TYPE_NAMES[$type] ?? 'không rõ') . ') chưa có khuôn tương ứng'));
        }
        if (!$rules) {
            return $fail('không có luật (selling_rules rỗng)');
        }
        if (self::json_list($row['apply_to_batch_ids'] ?? '')) {
            return $fail('giới hạn theo lô hàng (apply_to_batch_ids) — khuôn mới không lọc theo lô');
        }

        // Lọc trước theo mã: product_skus + phạm vi (meta.scope) — giỏ phải có ít nhất một mã trong tập này.
        $prefilters = [];
        $psk = array_values(array_filter(array_map('trim', array_map('strval', self::json_list($row['product_skus'] ?? '')))));
        if ($psk) {
            $prefilters[] = $psk;
        }
        $scope = is_array($meta['scope'] ?? null) ? $meta['scope'] : [];
        $sel = array_values(array_filter(array_map('trim', array_map('strval', (array) ($scope['selected_skus'] ?? [])))));
        if (!(!empty($scope['lock_to_selected_skus']) && $sel) && ($scope['mode'] ?? '') === 'hcl_group' && (int) ($scope['hcl_id'] ?? 0) > 0) {
            return $fail('phạm vi theo nhóm hàng HCL — khuôn mới chỉ nhận danh sách mã');
        }
        if ($sel) {
            $prefilters[] = $sel;
        }
        // Mã kích hoạt của một mục phải nằm trong mọi tập lọc trước thì điều kiện lọc mới tự thoả.
        $covered = static function (array $trigger) use ($prefilters) {
            foreach ($prefilters as $set) {
                if (array_diff($trigger, $set)) {
                    return false;
                }
            }
            return true;
        };

        // Điều kiện đầu chương trình.
        $cond = [];
        $sch = is_array($meta['schedule'] ?? null) ? $meta['schedule'] : [];
        if (!empty($sch['weekdays_enabled'])) {
            $days = array_values(array_unique(array_filter(array_map('intval', (array) ($sch['weekdays'] ?? [])), static function ($d) {
                return $d >= 1 && $d <= 7;
            })));
            sort($days);
            if ($days && count($days) < 7) {
                $cond['weekdays'] = $days;
            }
        }
        if (!empty($sch['time_range_enabled'])) {
            $tf = self::hhmm($sch['time_start'] ?? '');
            $tt = self::hhmm($sch['time_end'] ?? '');
            if ($tf !== '' && $tt !== '') {
                if ($tt < $tf) {
                    return $fail("khung giờ qua đêm ({$tf}–{$tt}) — khuôn mới cần giờ kết thúc sau giờ bắt đầu");
                }
                $cond['timeFrom'] = $tf;
                $cond['timeTo'] = $tt;
            }
        }
        $mc = is_array($meta['conditions'] ?? null) ? $meta['conditions'] : [];
        $ot = is_array($mc['order_types'] ?? null) ? $mc['order_types'] : [];
        $on = array_filter([!empty($ot['retail']), !empty($ot['wholesale']), !empty($ot['so'])]);
        if ($on && count($on) < 3) {
            return $fail('giới hạn theo loại đơn (lẻ / sỉ / SO) — khuôn mới không có điều kiện này');
        }
        $min_order = max(0.0, (float) ($mc['min_order_total'] ?? 0));
        if ($min_order > 0) {
            $cond['minOrderAmount'] = $min_order;
        }
        $bmode = (string) (($meta['customer_scope']['birthday_mode'] ?? null) ?: 'all');
        if ($bmode === 'month') {
            $cond['birthdayMonth'] = true;
        } elseif ($bmode !== 'all') {
            return $fail('sinh nhật theo ' . ($bmode === 'day' ? 'ngày' : ($bmode === 'week' ? 'tuần' : $bmode)) . ' — khuôn mới chỉ có tháng sinh nhật');
        }
        $auto = !isset($row['auto_apply']) || (int) $row['auto_apply'] === 1;
        if ($type === 10 || !$auto) {
            if ($code === '' || strlen($code) > 64) {
                return $fail('chỉ áp bằng mã nhưng mã chương trình trống hoặc dài quá 64 ký tự');
            }
            $cond['couponCodes'] = [$code];
        }

        // Thời gian.
        $vf = self::vn_day($row['selling_policy_start_date'] ?? null);
        $vt = self::vn_day($row['selling_policy_end_date'] ?? null);
        if ($vt !== '' && $vt < $today) {
            return $fail("đã hết hạn ({$vt})");
        }
        $dates = array_filter(['validFrom' => $vf, 'validTo' => $vt]);
        $effective = ($vf !== '' && $vf > $today) ? $vf : $today;

        // Cửa hàng.
        $blogs = array_values(array_unique(array_filter(array_map('intval', self::json_list($row['apply_to_blog_ids'] ?? '')))));
        $branches = [];
        if ($blogs) {
            $missing = [];
            foreach ($blogs as $b) {
                $c = trim((string) ($branch_of[$b] ?? ''));
                if ($c === '') {
                    $missing[] = $b;
                } else {
                    $branches[] = $c;
                }
            }
            $branches = array_values(array_unique($branches));
            if ($missing) {
                $out['warnings'][] = 'site ' . implode(',', $missing) . ' chưa nối chi nhánh kế toán → để trống cửa hàng (= mọi cửa hàng), sửa lại khi duyệt';
                $branches = [];
            }
        }

        // Hạn mức lượt: cũ đếm chung toàn chương trình; chỉ đổi sang quota.perBranch khi chương trình đúng một cửa hàng.
        $limit = max(0, (int) ($mc['max_usage_count'] ?? 0));
        $vr = null;
        if ($type === 10) {
            foreach ($rules as $r) {
                if (is_array($r) && ($r['type'] ?? '') === 'voucher') {
                    $vr = $r;
                    break;
                }
            }
            $total_qty = max(0, (int) ($vr['total_qty'] ?? 0));
            if ($total_qty > 0) {
                $left = max(0, $total_qty - max(0, (int) ($meta['total_used'] ?? 0)));
                $limit = $limit > 0 ? min($limit, $left) : $left;
                if ($left === 0) {
                    return $fail("voucher đã dùng hết {$total_qty} lượt");
                }
            }
            if ((int) ($vr['per_customer'] ?? 1) > 0) {
                $out['warnings'][] = 'giới hạn ' . (int) ($vr['per_customer'] ?? 1) . ' lượt / khách không chuyển được (khuôn mới chưa có)';
            }
        }
        $quota = null;
        if ($limit > 0) {
            if (count($blogs) === 1 && count($branches) === 1) {
                $quota = ['perBranch' => $limit];
            } else {
                $out['warnings'][] = "hạn mức {$limit} lượt đếm chung nhiều cửa hàng — không chuyển (quota chỉ theo từng cửa hàng)";
            }
        }

        $priority = max(-1000, min(1000, -(int) ($row['selling_policy_priority'] ?? 0)));
        $stack = is_array($meta['stacking'] ?? null) ? $meta['stacking'] : [];
        $common = ['priority' => $priority, 'exclusive' => empty($stack['allow_with_other_policies'])] + ($cond ? ['conditions' => $cond] : []);

        // Luật riêng từng loại → [ [trigger skus, contract, own params, sku hậu tố], … ] hoặc lý do.
        $built = self::build_own($type, $rules, $vr);
        if (is_string($built)) {
            return $fail($built);
        }
        if ($type === 2 && $cond) {
            return $fail('mua X tặng Y có điều kiện (' . implode(', ', array_keys($cond)) . ') — khuôn buy_x_get_y không có điều kiện');
        }
        if ($type === 10 && $prefilters) {
            return $fail('voucher chỉ áp khi giỏ có mã hàng nhất định — khuôn order_discount không có điều kiện này');
        }
        foreach ($built as $b) {
            if (!$covered($b[0])) {
                return $fail('chương trình lọc theo danh sách mã (product_skus / phạm vi) khác mã trong luật — không ánh xạ chắc chắn');
            }
        }

        $n = count($built);
        $base_key = preg_match(self::KEY_RE, $code) ? $code : '';
        foreach ($built as $i => $b) {
            list(, $contract, $own, $suffix) = $b;
            $key = $base_key;
            if ($n > 1) {
                $key = ($base_key !== '' && strlen($base_key) + 1 + strlen((string) ($i + 1)) <= 64) ? $base_key . '-' . ($i + 1) : '';
            }
            if ($key === '') {
                $key = self::fallback_key($id, $n > 1 ? $i + 1 : 0);
            }
            $params = $contract === 'sale.promo.buy_x_get_y@1' ? $own + $dates : $common + $own + $dates;
            $item = [
                'sourceRef' => self::SOURCE . ':' . $id . ($n > 1 ? ':' . $suffix : ''),
                'key' => $key,
                'ruleContract' => $contract,
                'params' => $params,
                'effectiveFrom' => $effective,
            ];
            if ($branches) {
                $item['branchCodes'] = $branches;
            }
            if ($title !== '') {
                $item['reason'] = function_exists('mb_substr') ? mb_substr($title, 0, 250) : substr($title, 0, 250);
            }
            if ($quota) {
                $item['quota'] = $quota;
            }
            $item['_n'] = $i + 1;
            $item['_type'] = $type . ' ' . (self::TYPE_NAMES[$type] ?? '');
            $out['items'][] = $item;
        }
        return $out;
    }

    /** @return array|string danh sách [trigger skus, contract, own params, hậu tố sourceRef] hoặc lý do không chuyển */
    private static function build_own($type, array $rules, $voucher_rule)
    {
        $T = 'sale.promo.tiered@1';
        $lf = []; // NT-BH-064: lọc HSD theo mã (hsd_filter cũ) → lotFilter của price_lines@2
        switch ($type) {
            case 1: { // Giá cố định: mỗi rule một mã; đủ min_qty thì cả dòng về giá mới.
                $by = [];
                foreach ($rules as $r) {
                    if (!is_array($r) || ($r['type'] ?? '') !== 'fixed_price') {
                        continue;
                    }
                    $sku = trim((string) ($r['sku'] ?? ''));
                    $price = (float) ($r['price'] ?? 0);
                    if ($sku === '' || $price <= 0) {
                        continue;
                    }
                    if (($w = self::unit_issue($r)) !== '') {
                        return "mã {$sku}: {$w}";
                    }
                    if (isset($by[$sku])) {
                        return "mã {$sku} có nhiều dòng giá cố định (engine cũ cộng dồn) — không ánh xạ chắc chắn";
                    }
                    $by[$sku] = [['min' => max(1, (int) ($r['min_qty'] ?? 1)), 'unitPrice' => $price]];
                    if (is_string($w = self::lot_of($r, $sku, $lf))) {
                        return $w;
                    }
                }
                return self::per_sku($by, $T, $lf);
            }
            case 5: { // Giảm % / tiền: mỗi mã chọn bậc min_qty lớn nhất đã đạt.
                $best = [];
                foreach ($rules as $r) {
                    if (!is_array($r) || ($r['type'] ?? '') !== 'percent_discount') {
                        continue;
                    }
                    $sku = trim((string) ($r['sku'] ?? ''));
                    $pct = (float) ($r['discount_percent'] ?? 0);
                    $fix = (float) ($r['fixed_discount_amount'] ?? 0);
                    if ($sku === '' || ($pct <= 0 && $fix <= 0)) {
                        continue;
                    }
                    if (($w = self::unit_issue($r)) !== '') {
                        return "mã {$sku}: {$w}";
                    }
                    if ($fix <= 0 && (float) ($r['max_discount'] ?? 0) > 0) {
                        return "mã {$sku}: giảm % có trần tiền / dòng — khuôn tiered không có trần";
                    }
                    if ($fix <= 0 && $pct > 100) {
                        return "mã {$sku}: giảm {$pct}% > 100%";
                    }
                    if (is_string($w = self::lot_of($r, $sku, $lf))) {
                        return $w;
                    }
                    $min = max(1, (int) ($r['min_qty'] ?? 1));
                    $val = $fix > 0 ? $fix : $pct;
                    if (!isset($best[$sku][$min]) || $val > $best[$sku][$min]['v']) {
                        $best[$sku][$min] = ['v' => $val, 't' => $fix > 0 ? ['min' => $min, 'amountPerUnit' => $fix] : ['min' => $min, 'pct' => $pct]];
                    }
                }
                $by = [];
                foreach ($best as $sku => $tiers) {
                    ksort($tiers);
                    $by[$sku] = array_values(array_map(static function ($x) {
                        return $x['t'];
                    }, $tiers));
                }
                return self::per_sku($by, $T, $lf);
            }
            case 13: { // Combo nhóm: chỉ nhận khi không có % combo — còn lại là bậc số lượng theo từng mã.
                $by = [];
                foreach ($rules as $r) {
                    if (!is_array($r) || ($r['type'] ?? '') !== 'pool_combo_discount') {
                        continue;
                    }
                    if ((float) (($r['combo_rule']['pct'] ?? 0)) > 0) {
                        return 'combo nhóm có % khi mua đủ số mã khác nhau — khuôn combo cần bộ mã / số lượng cố định';
                    }
                    $tiers = [];
                    foreach ((array) ($r['qty_tiers'] ?? []) as $t) {
                        $pct = (float) ($t['pct'] ?? 0);
                        $min = max(1, (int) ($t['min_qty'] ?? 1));
                        if ($pct <= 0) {
                            continue;
                        }
                        if ($pct > 100) {
                            return "bậc giảm {$pct}% > 100%";
                        }
                        $tiers[$min] = max($tiers[$min] ?? 0, $pct);
                    }
                    ksort($tiers);
                    $prev = 0;
                    foreach ($tiers as $pct) {
                        if ($pct < $prev) {
                            return 'bậc combo nhóm: % không tăng theo số lượng (engine cũ chọn % lớn nhất) — không ánh xạ chắc chắn';
                        }
                        $prev = $pct;
                    }
                    if (!$tiers) {
                        continue;
                    }
                    $list = [];
                    foreach ($tiers as $min => $pct) {
                        $list[] = ['min' => $min, 'pct' => $pct];
                    }
                    foreach ((array) ($r['pool_skus'] ?? []) as $s) {
                        $s = trim((string) $s);
                        if ($s === '') {
                            continue;
                        }
                        if (isset($by[$s])) {
                            return "mã {$s} nằm trong nhiều nhóm combo — engine cũ cộng dồn";
                        }
                        $by[$s] = $list;
                    }
                }
                return self::per_sku($by, $T);
            }
            case 2: { // Mua X tặng Y: mỗi mã mua tính riêng, lặp theo bội số; chỉ một quà.
                $out = [];
                $seen = [];
                foreach ($rules as $r) {
                    if (!is_array($r) || ($r['type'] ?? '') !== 'buy_x_get_y') {
                        continue;
                    }
                    $pairs = [];
                    if (!empty($r['buy_items']) || !empty($r['buy_skus'])) {
                        $opts = array_values(array_filter((array) ($r['gift_options'] ?? []), static function ($g) {
                            return is_array($g) && trim((string) ($g['sku'] ?? '')) !== '';
                        }));
                        if (count($opts) !== 1) {
                            return count($opts) > 1 ? 'mua X tặng Y cho khách chọn một trong nhiều quà — khuôn buy_x_get_y chỉ một quà' : 'mua X tặng Y không có quà';
                        }
                        $g = $opts[0];
                        if (!empty($g['hsd_filter'])) {
                            return 'quà lọc theo hạn sử dụng — khuôn mới không lọc HSD';
                        }
                        if (($w = self::unit_issue($g)) !== '') {
                            return 'quà ' . $g['sku'] . ": {$w}";
                        }
                        $get = ['sku' => trim((string) $g['sku']), 'qty' => (float) max(1, (int) ($g['qty'] ?? 1))];
                        if (!empty($r['buy_items'])) {
                            $once = []; // engine cũ: mã khai trùng trong cùng luật chỉ tính một lần (giữ dòng đầu)
                            foreach ((array) $r['buy_items'] as $b) {
                                $s = trim((string) ($b['sku'] ?? ''));
                                if ($s === '' || isset($once[$s])) {
                                    continue;
                                }
                                $once[$s] = true;
                                if (!empty($b['hsd_filter'])) {
                                    return "hàng mua {$s} lọc theo hạn sử dụng — khuôn mới không lọc HSD";
                                }
                                if (($w = self::unit_issue($b)) !== '') {
                                    return "hàng mua {$s}: {$w}";
                                }
                                $q = (float) ($b['qty'] ?? 0);
                                $pairs[] = [$s, $q > 0 ? $q : 1.0, $get];
                            }
                        } else {
                            if (($w = self::unit_issue($r)) !== '') {
                                return "luật mua: {$w}";
                            }
                            $q = (float) ($r['buy_qty'] ?? 0);
                            foreach ((array) $r['buy_skus'] as $s) {
                                $s = trim((string) $s);
                                if ($s !== '') {
                                    $pairs[] = [$s, $q > 0 ? $q : 1.0, $get];
                                }
                            }
                        }
                    } else {
                        $b = (array) ($r['buy'] ?? []);
                        $g = (array) ($r['get'] ?? []);
                        $s = trim((string) ($b['sku'] ?? ''));
                        $gs = trim((string) ($g['sku'] ?? ''));
                        if ($s === '' || $gs === '') {
                            continue;
                        }
                        if (isset($g['discount_percent']) && (float) $g['discount_percent'] < 100) {
                            return 'quà giảm ' . (float) $g['discount_percent'] . '% (không tặng hẳn) — khuôn buy_x_get_y chỉ tặng';
                        }
                        if (($w = self::unit_issue($b)) !== '' || ($w = self::unit_issue($g)) !== '') {
                            return "mã {$s}/{$gs}: {$w}";
                        }
                        $q = (float) ($b['qty'] ?? 0);
                        $pairs[] = [$s, $q > 0 ? $q : 1.0, ['sku' => $gs, 'qty' => (float) max(1, (int) ($g['qty'] ?? 1))]];
                    }
                    foreach ($pairs as $p) {
                        if (isset($seen[$p[0]])) {
                            return "mã mua {$p[0]} nằm trong nhiều luật — engine cũ cộng dồn quà";
                        }
                        $seen[$p[0]] = true;
                        if (strlen($p[0]) > 64 || strlen($p[2]['sku']) > 64) {
                            return 'mã hàng dài quá 64 ký tự';
                        }
                        $out[] = [[$p[0]], 'sale.promo.buy_x_get_y@1', ['buy' => ['sku' => $p[0], 'qty' => $p[1]], 'get' => $p[2], 'repeat' => true], $p[0]];
                    }
                }
                return $out ?: 'không có luật mua X tặng Y hợp lệ';
            }
            case 15: { // Mua bất kỳ trong nhóm, tặng món rẻ nhất.
                $list = array_values(array_filter($rules, static function ($r) {
                    return is_array($r) && ($r['type'] ?? '') === 'buy_any_lowest_gift';
                }));
                if (count($list) !== 1) {
                    return $list ? 'nhiều luật món rẻ nhất trong một chương trình — engine cũ lấy luật đầu tiên đạt' : 'không có luật món rẻ nhất';
                }
                $r = $list[0];
                $skus = [];
                foreach ((array) ($r['eligible_skus'] ?? []) as $e) {
                    $s = trim((string) (is_array($e) ? ($e['sku'] ?? '') : $e));
                    if ($s !== '') {
                        $skus[$s] = true;
                    }
                }
                $skus = array_keys($skus);
                $buy = max(1, (int) ($r['required_quantity'] ?? 0));
                $free = max(1, (int) ($r['gift_quantity'] ?? 0));
                if (!$skus) {
                    return 'nhóm hàng trống';
                }
                if (count($skus) > 500) {
                    return 'nhóm hàng quá 500 mã';
                }
                if ($buy < 2 || $buy > 100 || $free > 100) {
                    return "mua {$buy} tặng {$free} — khuôn cheapest_free cần mua 2..100, tặng 1..100";
                }
                return [[$skus, 'sale.promo.cheapest_free@1', ['skus' => $skus, 'buyQty' => $buy, 'freeQty' => $free, 'repeat' => true], 'all']];
            }
            case 10: { // Voucher: giảm trên cả đơn khi nhập mã.
                if (!$voucher_rule) {
                    return 'voucher không có luật giảm';
                }
                $v = (float) ($voucher_rule['discount_value'] ?? 0);
                $min = max(0.0, (float) ($voucher_rule['min_order_amount'] ?? 0));
                $max = (float) ($voucher_rule['max_discount'] ?? 0);
                if ($v <= 0) {
                    return 'voucher giảm 0';
                }
                if (($voucher_rule['discount_type'] ?? 'fixed') === 'percent') {
                    if ($v > 100) {
                        return "voucher giảm {$v}% > 100%";
                    }
                    $tier = ['minOrder' => $min, 'pct' => $v] + ($max > 0 ? ['maxDiscount' => $max] : []);
                } else {
                    $tier = ['minOrder' => $min, 'amount' => $v];
                }
                return [[[], 'sale.promo.order_discount@1', ['tiers' => [$tier]], 'all']];
            }
        }
        return 'loại chưa hỗ trợ';
    }

    /** Mỗi mã một mục tiered (bậc số lượng): khuôn tiered cộng số lượng cả nhóm, còn engine cũ tính riêng từng mã. */
    private static function per_sku(array $by, $contract, array $lf = [])
    {
        if (!$by) {
            return 'không có luật hợp lệ';
        }
        $out = [];
        foreach ($by as $sku => $tiers) {
            $sku = (string) $sku;
            if (strlen($sku) > 64) {
                return "mã {$sku} dài quá 64 ký tự";
            }
            if (count($tiers) > 20) {
                return "mã {$sku} có quá 20 bậc";
            }
            // [2026-11-29 02:30 AM Võ Hoàng] NGHIEM-THU — NT-BH-064: mã có lọc HSD (hsd_filter cũ) → price_lines@2 + lotFilter (khuôn tiered không lọc lô);
            // trước đây lọc HSD bị bỏ qua — chương trình cận date chuyển sang thành áp mọi lô (đóng góp)
            if (isset($lf[$sku])) {
                $out[] = [[$sku], 'sale.promo.price_lines@2', ['basis' => 'qty', 'lines' => [['sku' => $sku, 'tiers' => array_values($tiers), 'lotFilter' => $lf[$sku]]]], $sku];
                continue;
            }
            $out[] = [[$sku], $contract, ['skus' => [$sku], 'basis' => 'qty', 'tiers' => array_values($tiers)], $sku];
        }
        return $out;
    }

    /**
     * NT-BH-064: hsd_filter của một luật → lotFilter (year → expYear, month_year → expMonth; all / trống → không lọc), ghi vào $lf[$sku].
     * Các luật của cùng một mã phải cùng bộ lọc (engine cũ lọc theo từng luật — khuôn mới lọc theo mã). Trả chuỗi lỗi nếu không ánh xạ chắc chắn.
     */
    private static function lot_of(array $r, $sku, array &$lf)
    {
        $h = is_array($r['hsd_filter'] ?? null) ? $r['hsd_filter'] : [];
        $mode = (string) ($h['mode'] ?? '');
        $f = null;
        if ($mode === 'year' && (int) ($h['year'] ?? 0) > 0) {
            $f = ['expYear' => sprintf('%04d', (int) $h['year'])];
        } elseif ($mode === 'month_year' && (int) ($h['year'] ?? 0) > 0 && (int) ($h['month'] ?? 0) >= 1 && (int) ($h['month'] ?? 0) <= 12) {
            $f = ['expMonth' => sprintf('%04d-%02d', (int) $h['year'], (int) $h['month'])];
        } elseif ($mode !== '' && $mode !== 'all') {
            return "mã {$sku}: lọc hạn sử dụng kiểu '{$mode}' chưa ánh xạ được";
        }
        $key = json_encode($f);
        if (isset($lf["__seen__"][$sku]) && $lf["__seen__"][$sku] !== $key) {
            return "mã {$sku}: các luật lọc hạn sử dụng khác nhau — khuôn mới lọc theo mã";
        }
        $lf["__seen__"][$sku] = $key;
        if ($f !== null) {
            $lf[$sku] = $f;
        }
        return null;
    }

    /** ĐVT quy đổi khác 1 (hoặc có tên ĐVT mà không ghi tỉ lệ — engine cũ tra bảng ĐVT) → không đổi chắc chắn sang đơn vị nhỏ nhất. */
    private static function unit_issue(array $r)
    {
        $ratio = $r['unit_ratio'] ?? ($r['qty_ratio'] ?? null);
        $unit = trim((string) ($r['unit_name'] ?? ''));
        if ($ratio !== null && $ratio !== '' && (float) $ratio > 0 && abs((float) $ratio - 1) > 1e-9) {
            return 'khai theo ĐVT quy đổi (tỉ lệ ' . (float) $ratio . ($unit !== '' ? ', ' . $unit : '') . ') — không chuyển chắc chắn sang đơn vị nhỏ nhất';
        }
        if (($ratio === null || $ratio === '' || (float) $ratio <= 0) && $unit !== '') {
            return "khai theo ĐVT {$unit} không ghi tỉ lệ — không chuyển chắc chắn sang đơn vị nhỏ nhất";
        }
        return '';
    }

    public static function fallback_key($id, $n = 0)
    {
        return 'TSP-' . (int) $id . ($n > 0 ? '-' . (int) $n : '');
    }

    private static function vn_day($ts)
    {
        $ts = (int) $ts;
        if ($ts <= 0) {
            return '';
        }
        return (new DateTime('@' . $ts))->setTimezone(new DateTimeZone(self::TZ))->format('Y-m-d');
    }

    private static function hhmm($v)
    {
        return preg_match('/^(\d{1,2}):(\d{2})/', trim((string) $v), $m) && (int) $m[1] < 24 && (int) $m[2] < 60
            ? sprintf('%02d:%02d', (int) $m[1], (int) $m[2]) : '';
    }

    private static function json_arr($v)
    {
        if (is_array($v)) {
            return $v;
        }
        $d = json_decode((string) $v, true);
        return is_array($d) ? $d : [];
    }

    private static function json_list($v)
    {
        return array_values(self::json_arr($v));
    }
}

TGS_POS_Promo_Migrate::init();
