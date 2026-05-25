<?php

/**
 * TGS POS - HTSoft Import AJAX Handler
 *
 * Xử lý các AJAX request liên quan đến tính năng Import hóa đơn từ HTSoft:
 * - tgs_pos_htsoft_map_skus: Map mã SKU từ HTSoft sang sản phẩm nội bộ
 *
 * @package tgs_pos
 */

if (!defined('ABSPATH')) {
    exit;
}

class TGS_POS_Ajax_HTSoft
{
    /**
     * Đăng ký AJAX actions
     */
    public static function register()
    {
        add_action('wp_ajax_tgs_pos_htsoft_map_skus',         [self::class, 'map_skus']);
        add_action('wp_ajax_tgs_pos_get_converter_configs',   [self::class, 'get_converter_configs']);
    }

    /**
     * Lấy cấu hình quy đổi đơn vị từ bảng wp_global_htsoft_stock_convert
     *
     * Input POST:
     *   nonce  — tgs_pos_nonce
     *   skus   — JSON array of internal product SKUs (mapped_sku)
     *
     * Output JSON:
     *   { "configs": { "<sku>": [ { "unit": "Hộp", "ratio": 6, "unit_price": 120000 }, ... ] } }
     *   Mảng mỗi SKU được sắp xếp theo ratio ASC (đơn vị nhỏ nhất trước).
     */
    public static function get_converter_configs()
    {
        check_ajax_referer('tgs_pos_nonce', 'nonce');

        if (!is_user_logged_in()) {
            wp_send_json_error(['message' => 'Chưa đăng nhập.']);
        }

        $raw  = isset($_POST['skus']) ? wp_unslash($_POST['skus']) : '[]';
        $skus = json_decode($raw, true);

        if (!is_array($skus) || empty($skus)) {
            wp_send_json_success(['configs' => (object) []]);
        }

        $skus = array_values(array_unique(array_filter(array_map('sanitize_text_field', $skus))));

        if (empty($skus)) {
            wp_send_json_success(['configs' => (object) []]);
        }

        global $wpdb;
        $converter_table = $wpdb->base_prefix . 'global_htsoft_stock_convert';

        $placeholders = implode(',', array_fill(0, count($skus), '%s'));

        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT global_product_sku, convert_unit, convert_to_htsoft, unit_price
                 FROM {$converter_table}
                 WHERE global_product_sku IN ({$placeholders})
                   AND (is_deleted = 0 OR is_deleted IS NULL)
                 ORDER BY global_product_sku, convert_to_htsoft ASC",
                ...$skus
            ),
            ARRAY_A
        );

        $configs = [];
        foreach ($rows as $row) {
            $sku = $row['global_product_sku'];
            if (!isset($configs[$sku])) {
                $configs[$sku] = [];
            }
            $configs[$sku][] = [
                'unit'       => $row['convert_unit'],
                'ratio'      => (float) $row['convert_to_htsoft'],
                'unit_price' => $row['unit_price'] !== null ? (float) $row['unit_price'] : null,
            ];
        }

        wp_send_json_success(['configs' => $configs]);
    }


    /**
     * Map danh sách SKU từ HTSoft sang sản phẩm trong hệ thống
     *
     * Input POST:
     *   nonce  — tgs_pos_nonce
     *   skus   — JSON array of HTSoft SKU strings
     *
     * Output JSON array:
     * [
     *   {
     *     "htsoft_sku": "100861014B",
     *     "mapped_sku": "100861014",
     *     "product_id": 123,
     *     "product_name": "Bimbosan 4 Junior milk 900g B",
     *     "is_tracking": 1,
     *     "found": true,
     *     "is_gift_type": 0,     // 1 nếu mã kết thúc Z
     *     "is_z_sku": false,
     *     "note": "Từ mã 100861014B → quy về 100861014 (sản phẩm có theo dõi)"
     *   },
     *   ...
     * ]
     */
    public static function map_skus()
    {
        check_ajax_referer('tgs_pos_nonce', 'nonce');

        if (!is_user_logged_in()) {
            wp_send_json_error(['message' => 'Chưa đăng nhập.']);
        }

        $items = self::extract_items_from_request();

        if (empty($items)) {
            wp_send_json_success(['results' => []]);
        }

        global $wpdb;
        $product_table = $wpdb->prefix . 'local_product_name';
        $lot_table     = defined('TGS_TABLE_GLOBAL_PRODUCT_LOTS') ? TGS_TABLE_GLOBAL_PRODUCT_LOTS : 'wp_global_product_lots';
        $blog_id       = get_current_blog_id();

        $results = [];

        foreach ($items as $item) {
            $result = self::map_single_item($item, $product_table, $wpdb, $lot_table, $blog_id);
            $results[] = $result;
        }

        wp_send_json_success(['results' => $results]);
    }

    /**
     * Map 1 dòng sản phẩm AI sang sản phẩm nội bộ.
     * Ưu tiên:
     * 1) exact SKU
    * 2) fuzzy theo SKU/name với ngưỡng >= 0.70
     * 3) nếu có nhiều kết quả gần nhau thì trả về ambiguous để user chọn
     */
    private static function map_single_item($item, $table, $wpdb, $lot_table, $blog_id)
    {
        $htsoft_sku = sanitize_text_field(trim($item['sku'] ?? ''));
        $ai_name = sanitize_text_field(trim($item['name'] ?? ''));
        $ai_index = intval($item['index'] ?? 0);

        $active_status = defined('TGS_PRODUCT_LOT_ACTIVE') ? TGS_PRODUCT_LOT_ACTIVE : 1;
        $default_image = defined('TMDPOS_PLUGIN_URL') ? TMDPOS_PLUGIN_URL . 'assets/images/default.png' : '';

        $base_result = [
            'ai_index'        => $ai_index,
            'ai_name'         => $ai_name,
            'htsoft_sku'      => $htsoft_sku,
            'mapped_sku'      => $htsoft_sku,
            'product_id'      => null,
            'product_name'    => '',
            'unit'            => '',
            'is_tracking'     => 0,
            'stock_qty'       => 0,
            'thumbnail'       => '',
            'found'           => false,
            'is_gift_type'    => preg_match('/Z$/i', $htsoft_sku) ? 1 : 0,
            'suffix_stripped' => false,
            'ambiguous'       => false,
            'candidates'      => [],
            'is_fuzzy_warning' => false,
            'confidence'      => 0,
            'match_type'      => 'none',
            'note'            => '',
        ];

        if ($htsoft_sku === '' && $ai_name === '') {
            $base_result['note'] = 'Dòng AI không có SKU/tên hợp lệ.';
            return $base_result;
        }

        // ── Mã kết thúc B: bỏ B rồi so khớp ───────────────────────
        if ($htsoft_sku !== '' && preg_match('/B$/i', $htsoft_sku)) {
            $base_sku = preg_replace('/B$/i', '', $htsoft_sku);
            $row = self::find_product($base_sku, $table, $wpdb);
            if ($row) {
                $base_result['suffix_stripped'] = true;
                $base_result['match_type'] = 'exact_sku_strip_b';
                $base_result['confidence'] = 1;
                $base_result['note'] = 'Đuôi B đã bỏ: ' . $htsoft_sku . ' → ' . $base_sku;
                return self::fill_result($base_result, $row, $lot_table, $wpdb, $blog_id, $active_status, $default_image);
            }
        }

        // ── Tất cả mã khác: so khớp chính xác tuyệt đối ────────────
        $row = $htsoft_sku !== '' ? self::find_product($htsoft_sku, $table, $wpdb) : null;
        if (!$row && $ai_name !== '') {
            $row = self::find_product_by_name($ai_name, $table, $wpdb);
        }

        if ($row) {
            $base_result['match_type'] = $row['local_product_sku'] === $htsoft_sku ? 'exact_sku' : 'exact_name';
            $base_result['confidence'] = 1;
            return self::fill_result($base_result, $row, $lot_table, $wpdb, $blog_id, $active_status, $default_image);
        }

        // ── Fuzzy fallback (SKU/name) ───────────────────────────────
        $fuzzy = self::find_fuzzy_candidates($htsoft_sku, $ai_name, $table, $wpdb, 0.70);

        if (!empty($fuzzy['best']) && empty($fuzzy['ambiguous'])) {
            $best = $fuzzy['best'];
            $base_result['match_type'] = $best['match_type'];
            $base_result['confidence'] = $best['confidence'];
            $base_result['is_fuzzy_warning'] = true;
            $base_result['note'] = sprintf(
                'Khớp gần đúng (%s %.1f%%). Vui lòng kiểm tra lại trước khi fill.',
                $best['match_type'] === 'fuzzy_name' ? 'theo tên' : 'theo SKU',
                $best['confidence'] * 100
            );
            return self::fill_result($base_result, $best['row'], $lot_table, $wpdb, $blog_id, $active_status, $default_image);
        }

        if (!empty($fuzzy['ambiguous'])) {
            $base_result['ambiguous'] = true;
            $base_result['is_fuzzy_warning'] = true;
            $base_result['match_type'] = 'ambiguous';
            $base_result['candidates'] = [];

            foreach ($fuzzy['ambiguous'] as $candidate) {
                $candidate_payload = self::fill_result([
                    'htsoft_sku' => $htsoft_sku,
                    'mapped_sku' => $candidate['row']['local_product_sku'],
                    'product_id' => null,
                    'product_name' => '',
                    'unit' => '',
                    'is_tracking' => 0,
                    'stock_qty' => 0,
                    'thumbnail' => '',
                    'found' => false,
                    'is_gift_type' => $base_result['is_gift_type'],
                    'suffix_stripped' => false,
                    'note' => '',
                ], $candidate['row'], $lot_table, $wpdb, $blog_id, $active_status, $default_image);

                $base_result['candidates'][] = [
                    'product_id' => $candidate_payload['product_id'],
                    'mapped_sku' => $candidate_payload['mapped_sku'],
                    'product_name' => $candidate_payload['product_name'],
                    'unit' => $candidate_payload['unit'],
                    'is_tracking' => $candidate_payload['is_tracking'],
                    'stock_qty' => $candidate_payload['stock_qty'],
                    'thumbnail' => $candidate_payload['thumbnail'],
                    'db_price_after_tax' => $candidate_payload['db_price_after_tax'] ?? null,
                    'confidence' => $candidate['confidence'],
                    'match_type' => $candidate['match_type'],
                ];
            }

            $base_result['note'] = 'Có nhiều kết quả gần đúng. Nhân viên cần chọn đúng sản phẩm.';
            return $base_result;
        }

        // Nếu không có match nào trên 70%, lấy top 3 tổng điểm sku+name cao nhất
        $top3 = self::find_top3_fuzzy_candidates($htsoft_sku, $ai_name, $table, $wpdb);
        if (!empty($top3)) {
            $base_result['ambiguous'] = true;
            $base_result['is_fuzzy_warning'] = true;
            $base_result['match_type'] = 'top3_fuzzy';
            $base_result['candidates'] = [];
            foreach ($top3 as $candidate) {
                $candidate_payload = self::fill_result([
                    'htsoft_sku' => $htsoft_sku,
                    'mapped_sku' => $candidate['row']['local_product_sku'],
                    'product_id' => null,
                    'product_name' => '',
                    'unit' => '',
                    'is_tracking' => 0,
                    'stock_qty' => 0,
                    'thumbnail' => '',
                    'found' => false,
                    'is_gift_type' => $base_result['is_gift_type'],
                    'suffix_stripped' => false,
                    'note' => '',
                ], $candidate['row'], $lot_table, $wpdb, $blog_id, $active_status, $default_image);
                $base_result['candidates'][] = [
                    'product_id' => $candidate_payload['product_id'],
                    'mapped_sku' => $candidate_payload['mapped_sku'],
                    'product_name' => $candidate_payload['product_name'],
                    'unit' => $candidate_payload['unit'],
                    'is_tracking' => $candidate_payload['is_tracking'],
                    'stock_qty' => $candidate_payload['stock_qty'],
                    'thumbnail' => $candidate_payload['thumbnail'],
                    'db_price_after_tax' => $candidate_payload['db_price_after_tax'] ?? null,
                    'confidence' => $candidate['total_score'],
                    'match_type' => 'top3_fuzzy',
                ];
            }
            $base_result['note'] = 'Không có sản phẩm nào match >70%. Hiển thị 3 sản phẩm có tổng điểm fuzzy cao nhất.';
            return $base_result;
        }

        $base_result['note'] = 'Không tìm thấy SKU/tên phù hợp (kể cả fuzzy) — cần can thiệp thủ công.';
        return $base_result;
    }
    // Lấy top 3 sản phẩm có tổng điểm fuzzy sku+name cao nhất
    private static function find_top3_fuzzy_candidates($htsoft_sku, $ai_name, $table, $wpdb)
    {
        $candidates = self::load_candidate_rows($htsoft_sku, $ai_name, $table, $wpdb, 40);
        if (empty($candidates)) {
            return [];
        }
        $ai_name_norm = self::normalize_name($ai_name);
        $ai_sku_norm = self::normalize_sku($htsoft_sku);
        $scored = [];
        foreach ($candidates as $row) {
            $db_name = (string) ($row['local_product_name'] ?? '');
            $db_sku = (string) ($row['local_product_sku'] ?? '');
            $name_score = 0;
            if ($ai_name_norm !== '') {
                $name_score = self::similarity_score($ai_name_norm, self::normalize_name($db_name));
            }
            $sku_score = 0;
            if ($ai_sku_norm !== '') {
                $sku_score = self::similarity_score($ai_sku_norm, self::normalize_sku($db_sku));
            }
            $total_score = $name_score + $sku_score;
            $scored[] = [
                'row' => $row,
                'name_score' => $name_score,
                'sku_score' => $sku_score,
                'total_score' => $total_score,
            ];
        }
        usort($scored, function ($a, $b) {
            if ($a['total_score'] === $b['total_score']) {
                return 0;
            }
            return ($a['total_score'] < $b['total_score']) ? 1 : -1;
        });
        return array_slice($scored, 0, 3);
    }
    /** Query 1 row từ bảng sản phẩm theo SKU */
    private static function find_product($sku, $table, $wpdb)
    {
        return $wpdb->get_row(
            $wpdb->prepare(
                "SELECT local_product_name_id, local_product_name, local_product_sku,
                        local_product_unit, local_product_is_tracking,
                        local_product_quantity_no_tracking, local_product_thumbnail,
                        local_product_price_after_tax
                 FROM {$table}
                 WHERE local_product_sku = %s
                   AND (is_deleted IS NULL OR is_deleted != 1)
                 LIMIT 1",
                $sku
            ),
            ARRAY_A
        );
    }

    /** Query 1 row từ bảng sản phẩm theo tên */
    private static function find_product_by_name($name, $table, $wpdb)
    {
        return $wpdb->get_row(
            $wpdb->prepare(
                "SELECT local_product_name_id, local_product_name, local_product_sku,
                        local_product_unit, local_product_is_tracking,
                        local_product_quantity_no_tracking, local_product_thumbnail
                 FROM {$table}
                 WHERE TRIM(LOWER(local_product_name)) = TRIM(LOWER(%s))
                   AND (is_deleted IS NULL OR is_deleted != 1)
                 LIMIT 1",
                $name
            ),
            ARRAY_A
        );
    }

    /** Fill $base_result với dữ liệu từ $row tìm được */
    private static function fill_result($base, $row, $lot_table, $wpdb, $blog_id, $active_status, $default_image)
    {
        $base['product_id']       = (int) $row['local_product_name_id'];
        $base['mapped_sku']       = $row['local_product_sku'];
        $base['product_name']     = $row['local_product_name'];
        $base['unit']             = $row['local_product_unit'] ?? '';
        $base['is_tracking']      = (int) $row['local_product_is_tracking'];
        $base['thumbnail']        = !empty($row['local_product_thumbnail']) ? $row['local_product_thumbnail'] : $default_image;
        $base['stock_qty']        = self::get_stock($row, $lot_table, $wpdb, $blog_id, $active_status);
        $base['db_price_after_tax'] = isset($row['local_product_price_after_tax']) ? (float) $row['local_product_price_after_tax'] : null;
        $base['found']            = true;
        return $base;
    }

    private static function extract_items_from_request()
    {
        $items = [];

        $items_raw = isset($_POST['items']) ? wp_unslash($_POST['items']) : '';
        if ($items_raw !== '') {
            $decoded = json_decode($items_raw, true);
            if (is_array($decoded)) {
                foreach ($decoded as $idx => $row) {
                    if (!is_array($row)) {
                        continue;
                    }
                    $sku = sanitize_text_field(trim($row['sku'] ?? ''));
                    $name = sanitize_text_field(trim($row['name'] ?? ''));
                    if ($sku === '' && $name === '') {
                        continue;
                    }
                    $items[] = [
                        'index' => isset($row['index']) ? intval($row['index']) : intval($idx),
                        'sku' => $sku,
                        'name' => $name,
                    ];
                }
            }
        }

        if (!empty($items)) {
            return $items;
        }

        $skus_raw = isset($_POST['skus']) ? wp_unslash($_POST['skus']) : '[]';
        $skus = json_decode($skus_raw, true);
        if (!is_array($skus)) {
            return [];
        }

        $skus = array_map('sanitize_text_field', $skus);
        $skus = array_values(array_filter($skus));
        foreach ($skus as $idx => $sku) {
            $items[] = ['index' => $idx, 'sku' => $sku, 'name' => ''];
        }

        return $items;
    }

    private static function find_fuzzy_candidates($htsoft_sku, $ai_name, $table, $wpdb, $threshold)
    {
        $candidates = self::load_candidate_rows($htsoft_sku, $ai_name, $table, $wpdb, 40);
        if (empty($candidates)) {
            return ['best' => null, 'ambiguous' => []];
        }

        $ai_name_norm = self::normalize_name($ai_name);
        $ai_sku_norm = self::normalize_sku($htsoft_sku);

        $scored = [];
        foreach ($candidates as $row) {
            $db_name = (string) ($row['local_product_name'] ?? '');
            $db_sku = (string) ($row['local_product_sku'] ?? '');

            $name_score = 0;
            if ($ai_name_norm !== '') {
                $name_score = self::similarity_score($ai_name_norm, self::normalize_name($db_name));
            }

            $sku_score = 0;
            if ($ai_sku_norm !== '') {
                $sku_score = self::similarity_score($ai_sku_norm, self::normalize_sku($db_sku));
            }

            $confidence = max($name_score, $sku_score);
            if ($confidence < 0.70) {
                continue;
            }

            $scored[] = [
                'row' => $row,
                'confidence' => $confidence,
                'match_type' => ($name_score >= $sku_score) ? 'fuzzy_name' : 'fuzzy_sku',
            ];
        }

        if (empty($scored)) {
            return ['best' => null, 'ambiguous' => []];
        }

        usort($scored, function ($a, $b) {
            if ($a['confidence'] === $b['confidence']) {
                return 0;
            }
            return ($a['confidence'] < $b['confidence']) ? 1 : -1;
        });

        $best = $scored[0];
        if ($best['confidence'] < $threshold) {
            return ['best' => null, 'ambiguous' => []];
        }

        $ambiguous = [];
        foreach ($scored as $candidate) {
            if ($candidate['confidence'] < $threshold) {
                continue;
            }
            if (($best['confidence'] - $candidate['confidence']) <= 0.03) {
                $ambiguous[] = $candidate;
            }
            if (count($ambiguous) >= 3) {
                break;
            }
        }

        if (count($ambiguous) > 1) {
            return ['best' => null, 'ambiguous' => $ambiguous];
        }

        return ['best' => $best, 'ambiguous' => []];
    }

    private static function load_candidate_rows($htsoft_sku, $ai_name, $table, $wpdb, $limit = 40)
    {
        $where_parts = [];
        $where_params = [];
        $rank_parts = [];
        $rank_params = [];

        $sku_norm = self::normalize_sku($htsoft_sku);
        if ($sku_norm !== '') {
            $prefix = substr($sku_norm, 0, min(strlen($sku_norm), 5));
            if ($prefix !== '') {
                $prefix_like = $wpdb->esc_like($prefix) . '%';
                $where_parts[] = 'local_product_sku LIKE %s';
                $where_params[] = $prefix_like;
                $rank_parts[] = 'CASE WHEN local_product_sku LIKE %s THEN 3 ELSE 0 END';
                $rank_params[] = $prefix_like;
            }
        }

        $name_norm = self::normalize_name($ai_name);
        if ($name_norm !== '') {
            $tokens = self::extract_significant_tokens($name_norm);
            // Keep more tokens so OCR typo in early words does not hide relevant rows.
            $tokens = array_slice($tokens, 0, 5);
            foreach ($tokens as $token) {
                $token_like = '%' . $wpdb->esc_like($token) . '%';
                $where_parts[] = 'LOWER(local_product_name) LIKE %s';
                $where_params[] = $token_like;
                $rank_parts[] = 'CASE WHEN LOWER(local_product_name) LIKE %s THEN 1 ELSE 0 END';
                $rank_params[] = $token_like;
            }
        }

        if (empty($where_parts)) {
            return [];
        }

        $rank_sql = !empty($rank_parts) ? implode(' + ', $rank_parts) : '0';

        $sql = "SELECT
                    local_product_name_id,
                    local_product_name,
                    local_product_sku,
                    local_product_unit,
                    local_product_is_tracking,
                    local_product_quantity_no_tracking,
                        local_product_thumbnail,
                        local_product_price_after_tax,
                    ({$rank_sql}) AS match_rank
                FROM {$table}
                WHERE (" . implode(' OR ', $where_parts) . ")
                  AND (is_deleted IS NULL OR is_deleted != 1)
                ORDER BY match_rank DESC, local_product_name_id DESC
                LIMIT " . intval($limit);

        $prepared = $wpdb->prepare($sql, ...array_merge($rank_params, $where_params));
        return $wpdb->get_results($prepared, ARRAY_A);
    }

    private static function similarity_score($left, $right)
    {
        $left = trim((string) $left);
        $right = trim((string) $right);
        if ($left === '' || $right === '') {
            return 0;
        }

        if ($left === $right) {
            return 1;
        }

        $max_len = max(strlen($left), strlen($right));
        if ($max_len === 0) {
            return 0;
        }

        $lev = levenshtein($left, $right);
        $lev_ratio = max(0, 1 - ($lev / $max_len));

        $left_tokens = self::extract_significant_tokens($left);
        $right_tokens = self::extract_significant_tokens($right);
        $token_score = self::token_overlap_score($left_tokens, $right_tokens);
        $tail_bonus = self::tail_token_bonus($left_tokens, $right_tokens);

        $length_gap = abs(strlen($left) - strlen($right));
        $length_score = max(0, 1 - ($length_gap / $max_len));

        $contain_bonus = 0;
        if (strpos($left, $right) !== false || strpos($right, $left) !== false) {
            $contain_bonus = 0.05;
        }

        $score = (0.50 * $lev_ratio) + (0.30 * $token_score) + (0.20 * $length_score) + $contain_bonus + $tail_bonus;
        return min(1, max(0, $score));
    }

    private static function token_overlap_score($left_tokens, $right_tokens)
    {
        if (empty($left_tokens) || empty($right_tokens)) {
            return 0;
        }

        $left_unique = array_values(array_unique($left_tokens));
        $right_unique = array_values(array_unique($right_tokens));
        $intersect = array_intersect($left_unique, $right_unique);
        $union_count = count(array_unique(array_merge($left_unique, $right_unique)));

        if ($union_count === 0) {
            return 0;
        }

        return count($intersect) / $union_count;
    }

    private static function tail_token_bonus($left_tokens, $right_tokens)
    {
        if (empty($left_tokens) || empty($right_tokens)) {
            return 0;
        }

        $left_last = end($left_tokens);
        $right_last = end($right_tokens);

        if ($left_last !== $right_last) {
            return 0;
        }

        // Prioritize candidates that preserve the ending flavor/variant token.
        $bonus = 0.08;

        $left_count = count($left_tokens);
        $right_count = count($right_tokens);
        if ($left_count >= 2 && $right_count >= 2) {
            $left_prev = $left_tokens[$left_count - 2];
            $right_prev = $right_tokens[$right_count - 2];
            if ($left_prev === $right_prev) {
                $bonus += 0.04;
            }
        }

        return $bonus;
    }

    private static function normalize_name($value)
    {
        $value = self::normalize_unicode($value);
        $value = trim((string) $value);
        if ($value === '') {
            return '';
        }

        if (function_exists('mb_strtolower')) {
            $value = mb_strtolower($value, 'UTF-8');
        } else {
            $value = strtolower($value);
        }

        $value = self::strip_vietnamese_accents($value);
        $value = preg_replace('/[^a-z0-9\s]/', ' ', $value);
        $value = preg_replace('/\s+/u', ' ', $value);
        $value = trim($value);

        $tokens = self::extract_significant_tokens($value);
        return implode(' ', $tokens);
    }

    private static function normalize_sku($value)
    {
        $value = trim((string) $value);
        if ($value === '') {
            return '';
        }

        $value = strtoupper($value);
        $value = preg_replace('/[^A-Z0-9]/', '', $value);

        // Correct common OCR confusions for fuzzy SKU matching.
        // Convert O/D to 0 when adjacent to digits (e.g. VTTB01O09, VTTBD1009).
        $value = preg_replace('/(?<=\d)[OD]|[OD](?=\d)/', '0', $value);

        // Convert I/L to 1 when adjacent to digits.
        $value = preg_replace_callback('/(?<=\d)[IL](?=\d)/', function ($match) {
            return '1';
        }, $value);

        return $value;
    }

    private static function extract_significant_tokens($text)
    {
        $text = trim((string) $text);
        if ($text === '') {
            return [];
        }

        $noise = [
            'chai', 'hop', 'lo', 'lon', 'goi', 'bich', 'thung', 'cay', 'bo', 'vien', 'cai', 'vi',
            'ml', 'l', 'g', 'gr', 'kg'
        ];

        $tokens = preg_split('/\s+/u', $text);
        $result = [];
        foreach ($tokens as $token) {
            $token = trim($token);
            if ($token === '') {
                continue;
            }
            if (in_array($token, $noise, true)) {
                continue;
            }
            if (preg_match('/^\d+(ml|l|g|gr|kg)$/', $token)) {
                continue;
            }
            if (strlen($token) <= 1) {
                continue;
            }
            $result[] = $token;
        }

        return $result;
    }

    private static function normalize_unicode($value)
    {
        $value = (string) $value;
        if (class_exists('Normalizer')) {
            return \Normalizer::normalize($value, \Normalizer::FORM_C);
        }
        return $value;
    }

    private static function strip_vietnamese_accents($value)
    {
        $map = [
            'a' => 'áàảãạăắằẳẵặâấầẩẫậ',
            'd' => 'đ',
            'e' => 'éèẻẽẹêếềểễệ',
            'i' => 'íìỉĩị',
            'o' => 'óòỏõọôốồổỗộơớờởỡợ',
            'u' => 'úùủũụưứừửữự',
            'y' => 'ýỳỷỹỵ',
        ];

        foreach ($map as $ascii => $accented_chars) {
            $chars = preg_split('//u', $accented_chars, -1, PREG_SPLIT_NO_EMPTY);
            $value = str_replace($chars, $ascii, $value);
        }

        return $value;
    }

    /**
     * Lấy tồn kho:
     * - Không theo dõi: local_product_quantity_no_tracking
     * - Có theo dõi: COUNT lot active trong wp_global_product_lots
     */
    private static function get_stock(array $row, $lot_table, $wpdb, $blog_id, $active_status)
    {
        $is_tracking = (int) ($row['local_product_is_tracking'] ?? 0);

        if ($is_tracking !== 1) {
            return (int) ($row['local_product_quantity_no_tracking'] ?? 0);
        }

        // Tracking: đếm lot active
        $product_id = (int) ($row['local_product_name_id'] ?? 0);
        if ($product_id <= 0) return 0;

        $count = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*)
             FROM {$lot_table}
             WHERE local_product_name_id = %d
               AND to_blog_id = %d
               AND local_product_lot_is_active = %d
               AND (is_deleted IS NULL OR is_deleted = 0)",
            $product_id,
            $blog_id,
            $active_status
        ));

        return (int) $count;
    }
}
