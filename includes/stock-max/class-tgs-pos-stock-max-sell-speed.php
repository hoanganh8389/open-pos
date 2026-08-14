<?php
/**
 * TGS POS Stock Max - Sell Speed Calculator
 * Tính tốc độ bán cho việc đăng ký Max (độc lập với cấu hình tgs_purchase_management)
 * Sử dụng cấu hình window_days từ wp_global_sku_sell_speed_config nếu có
 */

if (!defined('ABSPATH')) {
    exit;
}

class TGS_POS_Stock_Max_Sell_Speed
{
    const DEFAULT_WINDOW_DAYS = 7;

    /**
     * Init AJAX handlers
     */
    public static function init()
    {
        add_action('wp_ajax_tgs_pos_smr_sell_speed', [__CLASS__, 'get_sell_speed']);
        add_action('wp_ajax_tgs_pos_smr_sell_speed_detail', [__CLASS__, 'get_sell_speed_detail']);
    }

    /**
     * Verify nonce
     */
    private static function verify()
    {
        $nonce = sanitize_text_field($_POST['nonce'] ?? '');
        if (!wp_verify_nonce($nonce, 'tmd_pos_nonce')) {
            wp_send_json_error(['message' => 'Phiên làm việc không hợp lệ.'], 403);
        }
    }

    /**
     * Lấy cấu hình window_days từ wp_global_sku_sell_speed_config
     * Trả về map: [sku => window_days]
     */
    private static function get_window_config_map($blog_id)
    {
        global $wpdb;
        $table = $wpdb->base_prefix . 'global_sku_sell_speed_config';

        // Check nếu bảng tồn tại
        $exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table));
        if ($exists !== $table) {
            return [];
        }

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT sku, min_window_days, max_window_days
             FROM {$table}
             WHERE blog_id = %d AND is_default = 0",
            $blog_id
        ), ARRAY_A);

        $map = [];
        foreach (($rows ?: []) as $r) {
            $sku = trim((string) $r['sku']);
            if ($sku === '') continue;
            // Ưu tiên max_window_days (tốc độ bán dài hạn)
            $map[$sku] = max(1, (int) ($r['max_window_days'] ?: $r['min_window_days'] ?: self::DEFAULT_WINDOW_DAYS));
        }

        return $map;
    }

    /**
     * Tính tốc độ bán cho nhiều SKU
     * POST: skus_json = JSON string of SKU array (để tránh max_input_vars limit)
     * Response: { sku => { avg, window_days, total, days_with_sales, has_sales } }
     */
    public static function get_sell_speed()
    {
        self::verify();
        global $wpdb;

        $blog_id = get_current_blog_id();

        // Nhận SKU từ JSON string để tránh max_input_vars limit
        $skus_json = isset($_POST['skus_json']) ? stripslashes($_POST['skus_json']) : '';
        $skus = $skus_json ? json_decode($skus_json, true) : [];

        // Fallback: nếu không có skus_json thì dùng skus[] cũ
        if (empty($skus) && isset($_POST['skus'])) {
            $skus = (array) $_POST['skus'];
        }

        $skus = array_values(array_unique(array_filter(array_map('sanitize_text_field', $skus))));

        if (empty($skus)) {
            wp_send_json_success(['sell_speed' => []]);
        }

        // Lấy cấu hình window_days
        $window_map = self::get_window_config_map($blog_id);

        // Tính max window cần query
        $max_window = self::DEFAULT_WINDOW_DAYS;
        foreach ($window_map as $w) {
            if ($w > $max_window) $max_window = $w;
        }

        // Tính ngày bắt đầu/kết thúc
        $tz = wp_timezone();
        $today = new DateTime('now', $tz);
        $today->setTime(0, 0, 0);
        $start = (clone $today)->modify('-' . ($max_window - 1) . ' days');
        $date_from = $start->format('Y-m-d');
        $date_to = $today->format('Y-m-d');

        // Query dữ liệu bán hàng từ local_ledger_item
        $prefix = $wpdb->get_blog_prefix($blog_id);
        $li_table = $prefix . 'local_ledger_item';
        $l_table = $prefix . 'local_ledger';

        $li_exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $li_table));
        $l_exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $l_table));

        if ($li_exists !== $li_table || $l_exists !== $l_table) {
            wp_send_json_success(['sell_speed' => []]);
        }

        /*
         * Màn "Tham khảo toàn bộ sản phẩm" hỏi tốc độ bán cho cả ~19.500 mã.
         * Nhồi từng ấy mã vào IN (...) là câu SQL dài vài trăm KB, prepare()
         * phải ghép 19.500 tham số, dễ đụng max_allowed_packet và rất chậm.
         *
         * Khi hỏi nhiều mã thì bỏ hẳn IN đi: chỉ lấy toàn bộ dòng bán trong
         * khoảng ngày rồi lọc bằng PHP. Số hoá đơn của một shop trong một tuần
         * ít hơn hẳn 19.500 mã, nên cách này vừa nhẹ vừa chạy trên index ngày.
         */
        $bulk = count($skus) > 500;
        $wanted = $bulk ? array_flip($skus) : [];

        if ($bulk) {
            $sql = $wpdb->prepare(
                "SELECT li.local_product_sku AS sku,
                        DATE(l.created_at) AS day,
                        SUM(li.quantity) AS qty
                 FROM {$li_table} li
                 INNER JOIN {$l_table} l ON l.local_ledger_id = li.local_ledger_id
                 WHERE (li.is_deleted = 0 OR li.is_deleted IS NULL)
                   AND (l.is_deleted = 0 OR l.is_deleted IS NULL)
                   AND l.local_ledger_type = 2
                   AND li.local_product_sku IS NOT NULL
                   AND li.quantity > 0
                   AND DATE(l.created_at) BETWEEN %s AND %s
                 GROUP BY li.local_product_sku, DATE(l.created_at)",
                $date_from,
                $date_to
            );
        } else {
            $ph = implode(',', array_fill(0, count($skus), '%s'));
            $sql = $wpdb->prepare(
                "SELECT li.local_product_sku AS sku,
                        DATE(l.created_at) AS day,
                        SUM(li.quantity) AS qty
                 FROM {$li_table} li
                 INNER JOIN {$l_table} l ON l.local_ledger_id = li.local_ledger_id
                 WHERE (li.is_deleted = 0 OR li.is_deleted IS NULL)
                   AND (l.is_deleted = 0 OR l.is_deleted IS NULL)
                   AND l.local_ledger_type = 2
                   AND li.local_product_sku IN ({$ph})
                   AND li.quantity > 0
                   AND DATE(l.created_at) BETWEEN %s AND %s
                 GROUP BY li.local_product_sku, DATE(l.created_at)",
                array_merge($skus, [$date_from, $date_to])
            );
        }

        $rows = $wpdb->get_results($sql, ARRAY_A);

        // Group theo SKU
        $by_sku = [];
        foreach (($rows ?: []) as $r) {
            $sku = (string) $r['sku'];
            $q = (float) $r['qty'];
            $day = (string) $r['day'];
            if ($sku === '' || $q <= 0) continue;
            if ($bulk && !isset($wanted[$sku])) continue;
            if (!isset($by_sku[$sku])) $by_sku[$sku] = [];
            $by_sku[$sku][$day] = $q;
        }

        /*
         * Chỉ trả về mã CÓ dữ liệu đáng nói: có bán trong kỳ, hoặc có cài số
         * ngày đo riêng khác mặc định. Bản cũ trả đủ 19.500 mã, phần lớn là
         * số 0 — gói JSON vài MB chỉ để nói "mã này không bán gì".
         *
         * Giao diện mặc định coi mã không có trong danh sách là chưa bán, số
         * ngày đo = mặc định, nên bỏ đi vẫn hiển thị đúng.
         */
        $result = [];
        foreach ($skus as $sku) {
            $window = isset($window_map[$sku]) ? (int) $window_map[$sku] : self::DEFAULT_WINDOW_DAYS;
            $has_sales = !empty($by_sku[$sku]);

            if (!$has_sales && $window === self::DEFAULT_WINDOW_DAYS) {
                continue;
            }

            $cutoff = (clone $today)->modify('-' . ($window - 1) . ' days')->format('Y-m-d');
            $total = 0.0;
            $days_with_sales = 0;

            if ($has_sales) {
                foreach ($by_sku[$sku] as $day => $qty) {
                    if ($day >= $cutoff) {
                        $total += $qty;
                        $days_with_sales++;
                    }
                }
            }

            $result[$sku] = [
                'avg' => round($total / $window, 4),
                'window_days' => $window,
                'total' => (float) $total,
                'days_with_sales' => (int) $days_with_sales,
                'has_sales' => $has_sales && $total > 0,
            ];
        }

        wp_send_json_success([
            'sell_speed' => $result,
            'default_window_days' => self::DEFAULT_WINDOW_DAYS,
        ]);
    }

    /**
     * Chi tiết bán hàng theo ngày cho 1 SKU (modal)
     * POST: product_sku, window_days (optional, default from config or 7)
     * Response: { days: [{date, qty}], total, avg, window_days }
     */
    public static function get_sell_speed_detail()
    {
        self::verify();
        global $wpdb;

        $blog_id = get_current_blog_id();
        $sku = sanitize_text_field($_POST['product_sku'] ?? '');

        if ($sku === '') {
            wp_send_json_error('Thiếu product_sku.');
        }

        // Lấy window_days từ POST hoặc config
        $window_map = self::get_window_config_map($blog_id);
        $window = isset($window_map[$sku]) ? $window_map[$sku] : self::DEFAULT_WINDOW_DAYS;

        // Tính ngày
        $tz = wp_timezone();
        $today = new DateTime('now', $tz);
        $today->setTime(0, 0, 0);
        $start = (clone $today)->modify('-' . ($window - 1) . ' days');
        $date_from = $start->format('Y-m-d');
        $date_to = $today->format('Y-m-d');

        // Query
        $prefix = $wpdb->get_blog_prefix($blog_id);
        $li_table = $prefix . 'local_ledger_item';
        $l_table = $prefix . 'local_ledger';

        $li_exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $li_table));
        $l_exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $l_table));

        if ($li_exists !== $li_table || $l_exists !== $l_table) {
            wp_send_json_success(['days' => [], 'total' => 0, 'avg' => 0, 'window_days' => $window]);
        }

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT DATE(l.created_at) AS day, SUM(li.quantity) AS qty
             FROM {$li_table} li
             INNER JOIN {$l_table} l ON l.local_ledger_id = li.local_ledger_id
             WHERE (li.is_deleted = 0 OR li.is_deleted IS NULL)
               AND (l.is_deleted = 0 OR l.is_deleted IS NULL)
               AND l.local_ledger_type = 2
               AND li.local_product_sku = %s
               AND li.quantity > 0
               AND DATE(l.created_at) BETWEEN %s AND %s
             GROUP BY DATE(l.created_at)",
            $sku, $date_from, $date_to
        ), ARRAY_A);

        $data_map = [];
        foreach (($rows ?: []) as $r) {
            $data_map[$r['day']] = (float) $r['qty'];
        }

        // Fill đủ các ngày
        $days = [];
        $total = 0.0;
        $cursor = clone $start;
        while ($cursor <= $today) {
            $d = $cursor->format('Y-m-d');
            $q = isset($data_map[$d]) ? $data_map[$d] : 0;
            $total += $q;
            $days[] = ['date' => $d, 'qty' => $q];
            $cursor->modify('+1 day');
        }

        wp_send_json_success([
            'days' => $days,
            'total' => $total,
            'avg' => round($total / $window, 4),
            'window_days' => $window,
            'sku' => $sku,
        ]);
    }
}
