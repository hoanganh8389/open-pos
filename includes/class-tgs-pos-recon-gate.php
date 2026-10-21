<?php
/**
 * Class TGS_POS_Recon_Gate
 *
 * CHẶN BÁN HÀNG KHI CHƯA GIẢI TRÌNH CHÊNH LỆCH TỒN KHO.
 *
 * Luồng:
 *  1. Quản trị nhập file Excel từ phần mềm cũ -> hệ thống lưu nhiều bản đối
 *     chiếu, gate này luôn lấy BẢN MỚI NHẤT.
 *  2. Nhân viên shop mở trang POS trong khung giờ bán hàng: hệ thống lấy tồn
 *     Excel (đã đóng băng) đem so với tồn hệ thống TÍNH REALTIME ngay lúc đó.
 *  3. Còn lệch -> chặn bán, hiện bảng chênh lệch để shop giải trình từng dòng
 *     (được phép bỏ trống), rồi bấm "Tạo phiếu cân hàng" nhận trách nhiệm.
 *  4. Phiếu cân hàng đưa tồn hệ thống về đúng tồn Excel -> hết lệch. Lưu dấu
 *     "shop này đã giải trình cho bản đối chiếu X" -> mở khoá bán hàng.
 *
 * Khung giờ kiểm tra: 06:30 - 20:00. Ngoài khung này không chặn, vì 20h trở đi
 * là lúc quản trị kéo dữ liệu phần mềm cũ, chặn nữa thì shop không chốt được ca.
 *
 * NGUYÊN TẮC AN TOÀN: mọi lỗi/thiếu dữ liệu đều CHO QUA. Chặn nhầm là shop
 * không bán được hàng, thiệt hại lớn hơn nhiều so với việc bỏ sót một lần kiểm.
 */

if (!defined('ABSPATH')) {
    exit;
}

class TGS_POS_Recon_Gate
{
    const NONCE          = 'tgs_pos_recon_gate';
    const DB_VERSION     = '1.1.0';
    const OPTION_DB_VER  = 'tgs_pos_recon_gate_db';
    const DIR_NAME       = 'tgs_so_sanh_htsoft';

    /**
     * Cấu hình chặn bán hàng, lưu ở option MẠNG nên mọi site đọc chung.
     *
     * Trang cấu hình nằm ở plugin tgs_htsoft_reconciliation (nút "Cấu hình chặn
     * bán hàng" trên trang nhập Excel). Hai plugin chỉ gặp nhau qua đúng tên
     * option này, không gọi class của nhau.
     *
     * Cấu trúc:
     *   enabled     0|1   Công tắc tổng
     *   scope       all|selected
     *                     all      = chặn mọi shop, TRỪ các shop trong `sites`
     *                     selected = CHỈ chặn các shop trong `sites`
     *   sites       [blog_id,...]
     *   force_hours 0|1   Bỏ qua khung giờ 06:30-20:00 (dùng khi cần test)
     */
    const OPTION_CONFIG = 'tgs_pos_recon_gate_config';

    /** Khung giờ bắt buộc giải trình, tính theo giờ của site. */
    const WINDOW_START = '06:30';
    const WINDOW_END   = '20:00';


    /** Lệch nhỏ hơn ngưỡng này coi như khớp (tránh sai số thập phân). */
    const EPSILON = 0.01;

    private static $evaluation = null;

    public static function init()
    {
        add_action('admin_init', array(__CLASS__, 'maybe_install'));
        add_action('template_redirect', array(__CLASS__, 'check_gate'), 2);

        add_action('wp_ajax_tgs_pos_recon_state', array(__CLASS__, 'ajax_state'));
        add_action('wp_ajax_tgs_pos_recon_save_note', array(__CLASS__, 'ajax_save_note'));
        add_action('wp_ajax_tgs_pos_recon_settle', array(__CLASS__, 'ajax_settle'));
    }

    /* =================================================================
     * Bảng lưu dấu đã giải trình
     * ============================================================== */

    public static function table()
    {
        global $wpdb;
        return $wpdb->base_prefix . 'tgs_pos_recon_clearance';
    }

    /**
     * Gate chạy trên mọi lần mở trang POS: metadata bảng đọc qua tầng cache
     * (không SHOW TABLES mỗi request).
     */
    private static function table_exists($table)
    {
        return TGS_POS_Cache::table_exists($table);
    }

    public static function maybe_install()
    {
        if (get_site_option(self::OPTION_DB_VER) === self::DB_VERSION) {
            return;
        }
        self::install();
    }

    public static function install()
    {
        global $wpdb;

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $table = self::table();
        $charset_collate = $wpdb->get_charset_collate();

        dbDelta("CREATE TABLE {$table} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            blog_id BIGINT UNSIGNED NOT NULL,
            site_code VARCHAR(50) NOT NULL DEFAULT '',
            snapshot_code VARCHAR(60) NOT NULL COMMENT 'Bản đối chiếu mà shop đã giải trình',
            snapshot_scanned_at DATETIME NULL,
            method VARCHAR(20) NOT NULL DEFAULT 'manual' COMMENT 'manual = shop bấm cân hàng, auto_no_diff = vốn đã khớp',
            diff_items INT UNSIGNED NOT NULL DEFAULT 0,
            ledger_id BIGINT UNSIGNED NULL COMMENT 'Phiếu cân hàng đã tạo',
            ledger_code VARCHAR(60) NOT NULL DEFAULT '',
            general_note TEXT NULL COMMENT 'Giải trình chung cho cả đợt cân hàng',
            lines_json LONGTEXT NULL COMMENT 'Giải trình từng dòng tại thời điểm cân',
            cleared_by BIGINT UNSIGNED NULL,
            cleared_by_name VARCHAR(190) NOT NULL DEFAULT '',
            cleared_at DATETIME NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uk_blog_snapshot (blog_id, snapshot_code),
            KEY idx_blog (blog_id),
            KEY idx_cleared_at (cleared_at)
        ) {$charset_collate};");

        do_action('tgs_cache_schema_changed');
        update_site_option(self::OPTION_DB_VER, self::DB_VERSION);
    }

    /* =================================================================
     * Điều kiện kiểm tra
     * ============================================================== */

    /** Cấu hình hiện tại, luôn trả về đủ khoá với giá trị mặc định an toàn. */
    public static function get_config()
    {
        $saved = get_site_option(self::OPTION_CONFIG, array());
        if (!is_array($saved)) {
            $saved = array();
        }

        $config = array_merge(array(
            'enabled'     => 1,
            'scope'       => 'all',
            'sites'       => array(),
            'force_hours' => 0,
            'updated_at'  => '',
            'updated_by'  => '',
        ), $saved);

        $config['enabled']     = (int) $config['enabled'];
        $config['force_hours'] = (int) $config['force_hours'];
        $config['scope']       = $config['scope'] === 'selected' ? 'selected' : 'all';
        $config['sites']       = array_map('intval', (array) $config['sites']);

        return $config;
    }

    /**
     * Shop hiện tại có bị chặn hay không, theo cấu hình mạng.
     *
     * scope = all      -> chặn mọi shop, trừ shop nằm trong danh sách (tạm tha
     *                     để ưu tiên bán hàng, quản trị tự cân giúp sau)
     * scope = selected -> chỉ chặn đúng những shop được chọn
     */
    public static function is_enabled()
    {
        $config = self::get_config();
        $blog_id = get_current_blog_id();

        if (!$config['enabled']) {
            $enabled = false;
        } elseif ($config['scope'] === 'selected') {
            $enabled = in_array($blog_id, $config['sites'], true);
        } else {
            $enabled = !in_array($blog_id, $config['sites'], true);
        }

        return (bool) apply_filters('tgs_pos_recon_gate_enabled', $enabled, $blog_id);
    }

    /**
     * Có đang bỏ qua khung giờ 06:30-20:00 không.
     * Bật/tắt ở modal "Cấu hình chặn bán hàng" trên trang nhập file Excel.
     */
    public static function is_forced()
    {
        $config = self::get_config();
        return !empty($config['force_hours']);
    }

    /**
     * Đang trong khung giờ bắt buộc giải trình hay không.
     * Dùng current_time để bám theo múi giờ cấu hình của site.
     */
    public static function is_enforcement_window()
    {
        if (self::is_forced()) {
            return true;
        }

        $now = current_time('H:i');
        return $now >= self::WINDOW_START && $now < self::WINDOW_END;
    }

    /** Danh sách trang POS, khớp với TGS_POS_Site_Permission. */
    private static function is_pos_page()
    {
        global $post;
        if (!$post) {
            return false;
        }

        $pos_pages = array(
            'Pos', 'Pos Expiring', 'Pos Customers', 'Pos Orders',
            'Pos Selling Policies', 'Pos Dashboard', 'Pos Settings',
            'Pos Viettel Tax', 'Pos Transfer Request', 'Pos Transfer Request Create',
            'Pos Internal Transfers', 'Pos Return History',
            'Pos Stock Max Existing', 'Pos Stock Max New', 'Pos Training',
        );

        return in_array($post->post_title, $pos_pages, true);
    }

    /* =================================================================
     * Đọc bản đối chiếu mới nhất
     * ============================================================== */

    /**
     * Bản đối chiếu mới nhất đã chốt. Đọc thẳng bảng global nên không phụ
     * thuộc plugin đối chiếu có được kích hoạt hay không.
     */
    public static function get_latest_snapshot()
    {
        /*
         * Cache nhóm `global.recon` (toàn mạng). Làm mới khi tgs_htsoft_reconciliation
         * chốt xong / xoá một bản: do_action('tgs_cache_table_changed',
         * 'global_htsoft_recon_snapshot'). Lỗi SQL không được nhớ thành "chưa có bản".
         */
        $row = TGS_POS_Cache::remember('global.recon', 'latest_done', function () {
            global $wpdb;

            $table = $wpdb->base_prefix . 'global_htsoft_recon_snapshot';
            if (!self::table_exists($table)) {
                return null;
            }

            $row = $wpdb->get_row(
                "SELECT snapshot_id, snapshot_code, label, scan_date, htsoft_export_at, scanned_at
                 FROM {$table}
                 WHERE is_deleted = 0 AND status = 'done'
                 ORDER BY scanned_at DESC
                 LIMIT 1",
                ARRAY_A
            );
            if ($wpdb->last_error !== '') {
                return new WP_Error('tgs_pos_recon_gate', $wpdb->last_error);
            }

            return $row ?: null;
        });

        return is_array($row) ? $row : null;
    }

    /**
     * Tồn theo phần mềm cũ của shop trong bản đối chiếu, đọc từ file JSONL đã
     * lưu vết. Đây là số ĐÃ ĐÓNG BĂNG, không tính lại.
     */
    public static function get_snapshot_items($snapshot)
    {
        $upload = wp_upload_dir();
        if (empty($upload['basedir'])) {
            return array();
        }

        $scan_date = isset($snapshot['scan_date']) ? $snapshot['scan_date'] : '';
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $scan_date)) {
            return array();
        }

        $path = trailingslashit($upload['basedir']) . self::DIR_NAME . '/' . $scan_date . '.jsonl';
        if (!file_exists($path)) {
            return array();
        }

        $handle = @fopen($path, 'r');
        if (!$handle) {
            return array();
        }

        $code = $snapshot['snapshot_code'];
        $items = array();

        while (($line = fgets($handle)) !== false) {
            $line = trim($line);
            if ($line === '' || strpos($line, $code) === false) {
                continue;
            }

            $row = json_decode($line, true);
            if (is_array($row) && isset($row['snapshot_code']) && $row['snapshot_code'] === $code) {
                $items = isset($row['items']) && is_array($row['items']) ? $row['items'] : array();
                break;
            }
        }

        fclose($handle);

        return $items;
    }

    /**
     * Tồn REALTIME của site hiện tại theo danh sách SKU.
     * Chia lô để mệnh đề IN không quá dài khi shop có vài nghìn mã.
     */
    public static function get_realtime_stock(array $skus)
    {
        global $wpdb;

        $stock = array();
        $skus = array_values(array_unique(array_filter($skus, 'strlen')));

        foreach (array_chunk($skus, 400) as $chunk) {
            $placeholders = implode(',', array_fill(0, count($chunk), '%s'));

            // Công thức phải TRÙNG KHỚP TGS_Inventory_Helper của tgs_shop_management,
            // nếu không gate sẽ báo lệch mà trang tồn kho của shop lại không thấy:
            //   - Chỉ 4 loại dòng ảnh hưởng tồn: nhập(1) xuất(2) hoàn(3) điều chỉnh(21).
            //     Loại 9 (phiếu mua) và 10 (phiếu bán) chỉ là đơn đặt, chúng sinh ra
            //     phiếu nhập/xuất ngầm — tính thêm là đếm gấp đôi.
            //   - ABS cho 1/2/3 vì đây là các loại luôn mang nghĩa một chiều; chỉ
            //     phiếu điều chỉnh mới lấy nguyên dấu để cộng/trừ được.
            //   - Bỏ phiếu và dòng đã xoá mềm.
            $sql = "
                SELECT li.local_product_sku AS sku,
                       SUM(
                           CASE
                               WHEN li.local_ledger_item_type = 1  THEN ABS(li.quantity)
                               WHEN li.local_ledger_item_type = 2  THEN -ABS(li.quantity)
                               WHEN li.local_ledger_item_type = 3  THEN ABS(li.quantity)
                               WHEN li.local_ledger_item_type = 21 THEN li.quantity
                               ELSE 0
                           END
                       ) AS qty
                FROM {$wpdb->prefix}local_ledger_item li
                INNER JOIN {$wpdb->prefix}local_ledger l ON li.local_ledger_id = l.local_ledger_id
                WHERE li.local_product_sku IN ({$placeholders})
                  AND l.local_ledger_approver_status = 1
                  AND li.local_ledger_item_type IN (1, 2, 3, 21)
                  AND (li.is_deleted = 0 OR li.is_deleted IS NULL)
                  AND (l.is_deleted = 0 OR l.is_deleted IS NULL)
                GROUP BY li.local_product_sku
            ";

            $rows = $wpdb->get_results($wpdb->prepare($sql, ...$chunk));
            foreach ((array) $rows as $row) {
                $stock[$row->sku] = floatval($row->qty);
            }

            // Cộng chuyển kho global (phiếu chuyển kho mới không ghi local_ledger)
            if (class_exists('TGS_Global_Transfer')) {
                foreach (TGS_Global_Transfer::net(get_current_blog_id(), $chunk) as $sku => $qty) {
                    $stock[$sku] = ($stock[$sku] ?? 0.0) + (float) $qty;
                }
            }
        }

        // SKU chưa có dòng sổ nào thì tồn = 0, phải điền đủ để so sánh đúng.
        foreach ($skus as $sku) {
            if (!isset($stock[$sku])) {
                $stock[$sku] = 0.0;
            }
        }

        return $stock;
    }

    /* =================================================================
     * Đánh giá tình trạng của shop
     * ============================================================== */

    /**
     * @param bool $force Bỏ qua cache (bắt buộc khi tạo phiếu cân hàng).
     * @return array{blocked:bool, reason:string, snapshot:?array, lines:array}
     */
    public static function evaluate($force = false)
    {
        if (!$force && self::$evaluation !== null) {
            return self::$evaluation;
        }

        $result = array('blocked' => false, 'reason' => '', 'snapshot' => null, 'lines' => array());

        try {
            if (!self::is_enabled()) {
                $result['reason'] = 'disabled';
                return self::$evaluation = $result;
            }

            $snapshot = self::get_latest_snapshot();
            if (!$snapshot) {
                $result['reason'] = 'no_snapshot';
                return self::$evaluation = $result;
            }

            $result['snapshot'] = $snapshot;
            $blog_id = get_current_blog_id();

            // Đã giải trình cho đúng bản đối chiếu này -> khỏi tính lại.
            if (self::get_clearance($blog_id, $snapshot['snapshot_code'])) {
                $result['reason'] = 'cleared';
                return self::$evaluation = $result;
            }

            $items = self::get_snapshot_items($snapshot);
            if (empty($items)) {
                // Shop không nằm trong file Excel lần này -> không có gì để đối chiếu.
                $result['reason'] = 'no_data_for_shop';
                return self::$evaluation = $result;
            }

            // KHÔNG cache kết quả: shop vừa duyệt phiếu nhập bên quản trị rồi F5
            // là phải thấy tồn đổi ngay. Trước đây cache 60 giây khiến số đứng im
            // vài lần tải trang rồi mới nhảy, gây mất tin tưởng vào con số.
            // Query đã có index idx_local_product_sku, và đường đi nặng này chỉ
            // xảy ra khi shop đang bị chặn — cân xong là chỉ còn 1 truy vấn.
            $skus = array();
            foreach ($items as $item) {
                if (!empty($item['sku'])) {
                    $skus[] = (string) $item['sku'];
                }
            }

            $stock = self::get_realtime_stock($skus);

            $lines = array();
            foreach ($items as $item) {
                $sku = isset($item['sku']) ? (string) $item['sku'] : '';
                if ($sku === '') {
                    continue;
                }

                $excel_qty  = isset($item['htsoft_qty']) ? floatval($item['htsoft_qty']) : 0;
                $system_qty = isset($stock[$sku]) ? $stock[$sku] : 0;
                $diff = $system_qty - $excel_qty;

                if (abs($diff) < self::EPSILON) {
                    continue;
                }

                $lines[] = array(
                    'sku'        => $sku,
                    'name'       => isset($item['name']) ? (string) $item['name'] : '',
                    'excel_qty'  => $excel_qty,
                    'system_qty' => $system_qty,
                    'diff'       => $diff,
                );
            }

            // Lệch lớn nhất lên đầu để shop rà cái đáng ngờ trước.
            usort($lines, function ($a, $b) {
                return abs($b['diff']) <=> abs($a['diff']);
            });

            $result['lines'] = $lines;
            $result['blocked'] = !empty($lines);
            $result['reason'] = $result['blocked'] ? 'diff' : 'matched';

            // Vốn đã khớp sẵn: ghi nhận luôn để lần sau khỏi quét lại cả sổ.
            if (empty($lines)) {
                self::mark_cleared($snapshot, array(), 'auto_no_diff', 0, '');
            }

            return self::$evaluation = $result;

        } catch (Exception $e) {
            // Fail-open: có sự cố thì vẫn cho bán hàng.
            error_log('TGS_POS_Recon_Gate error: ' . $e->getMessage());
            return self::$evaluation = array(
                'blocked' => false, 'reason' => 'error', 'snapshot' => null, 'lines' => array(),
            );
        }
    }

    /* =================================================================
     * Dấu đã giải trình
     * ============================================================== */

    public static function get_clearance($blog_id, $snapshot_code)
    {
        global $wpdb;

        $table = self::table();
        if (!self::table_exists($table)) {
            return null;
        }

        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$table} WHERE blog_id = %d AND snapshot_code = %s",
            $blog_id,
            $snapshot_code
        ), ARRAY_A);
    }

    private static function mark_cleared($snapshot, array $lines, $method, $ledger_id, $ledger_code, $general_note = '')
    {
        global $wpdb;

        $user = wp_get_current_user();
        $blog_id = get_current_blog_id();

        $wpdb->replace(self::table(), array(
            'blog_id'             => $blog_id,
            'site_code'           => (string) self::get_site_code($blog_id),
            'snapshot_code'       => $snapshot['snapshot_code'],
            'snapshot_scanned_at' => isset($snapshot['scanned_at']) ? $snapshot['scanned_at'] : null,
            'method'              => $method,
            'diff_items'          => count($lines),
            'ledger_id'           => $ledger_id ?: null,
            'ledger_code'         => (string) $ledger_code,
            'general_note'        => $general_note !== '' ? $general_note : null,
            'lines_json'          => $lines ? wp_json_encode($lines, JSON_UNESCAPED_UNICODE) : null,
            'cleared_by'          => get_current_user_id() ?: null,
            'cleared_by_name'     => $user && $user->exists() ? $user->display_name : '',
            'cleared_at'          => current_time('mysql'),
        ));

        self::$evaluation = null;
    }

    private static function get_site_code($blog_id)
    {
        global $wpdb;

        if (!is_multisite()) {
            return '';
        }

        $has = $wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM `{$wpdb->blogs}` LIKE %s", 'tgs_site_code'));
        if (!$has) {
            return '';
        }

        return (string) $wpdb->get_var($wpdb->prepare(
            "SELECT tgs_site_code FROM {$wpdb->blogs} WHERE blog_id = %d",
            $blog_id
        ));
    }

    /** Giải trình đang gõ dở, lưu theo từng bản đối chiếu của site. */
    private static function draft_option_key($snapshot_code)
    {
        return 'tgs_pos_recon_notes_' . substr(md5($snapshot_code), 0, 20);
    }

    /**
     * Khoá dành riêng cho ghi chú chung, nằm chung mảng với ghi chú từng dòng.
     * Dùng tiền tố không hợp lệ với mã hàng để chắc chắn không đụng SKU thật.
     */
    const GENERAL_KEY = '__chung__';

    public static function get_draft_notes($snapshot_code)
    {
        $notes = get_option(self::draft_option_key($snapshot_code), array());
        return is_array($notes) ? $notes : array();
    }

    public static function get_general_note($snapshot_code)
    {
        $notes = self::get_draft_notes($snapshot_code);
        return isset($notes[self::GENERAL_KEY]) ? (string) $notes[self::GENERAL_KEY] : '';
    }

    /* =================================================================
     * Chặn trang POS
     * ============================================================== */

    public static function check_gate()
    {
        if (!self::is_pos_page() || !is_user_logged_in()) {
            return;
        }

        // Gate chạy ở front-end, không đi qua admin_init. Nếu chờ ai đó vào
        // wp-admin mới nâng cấp bảng thì mark_cleared() sẽ lỗi NGAY SAU KHI đã
        // tạo phiếu cân hàng — tồn đã sửa mà shop vẫn bị chặn.
        self::maybe_install();

        if (!self::is_enforcement_window()) {
            return;
        }

        $eval = self::evaluate();
        if (empty($eval['blocked'])) {
            return;
        }

        self::render_gate_page($eval);
        exit;
    }

    private static function render_gate_page($eval)
    {
        $snapshot   = $eval['snapshot'];
        $lines      = $eval['lines'];
        $draft      = self::get_draft_notes($snapshot['snapshot_code']);
        $general    = self::get_general_note($snapshot['snapshot_code']);
        $store_name = get_bloginfo('name');
        $site_code  = self::get_site_code(get_current_blog_id());
        $ajax_url   = admin_url('admin-ajax.php');
        $nonce      = wp_create_nonce(self::NONCE);

        // Chỉ hiện cảnh báo khi đang chặn NGOÀI khung giờ quy định — tức là
        // đang chạy nhờ cờ test chứ không phải theo quy trình thật.
        $now = current_time('H:i');
        $in_real_window = $now >= self::WINDOW_START && $now < self::WINDOW_END;
        $test_mode = self::is_forced() && !$in_real_window;

        include TMDPOS_PLUGIN_PATH . 'templates/front/pos-recon-gate.php';
    }

    /* =================================================================
     * AJAX
     * ============================================================== */

    private static function guard()
    {
        check_ajax_referer(self::NONCE, 'nonce');
        if (!is_user_logged_in()) {
            wp_send_json_error(array('message' => 'Bạn cần đăng nhập'));
        }

        // admin-ajax.php không chạy admin_init cho request của khách vãng lai,
        // nên đảm bảo bảng đã đúng cấu trúc trước khi ghi.
        self::maybe_install();
    }

    /** Tính lại tình trạng hiện tại (nút "Kiểm tra lại"). */
    public static function ajax_state()
    {
        self::guard();

        $eval = self::evaluate(true);

        wp_send_json_success(array(
            'blocked'    => (bool) $eval['blocked'],
            'reason'     => $eval['reason'],
            'diff_count' => count($eval['lines']),
            'lines'      => $eval['lines'],
        ));
    }

    /** Lưu giải trình đang gõ để shop không mất khi tải lại trang. */
    public static function ajax_save_note()
    {
        self::guard();

        $snapshot = self::get_latest_snapshot();
        if (!$snapshot) {
            wp_send_json_error(array('message' => 'Không tìm thấy bản đối chiếu'));
        }

        $scope = isset($_POST['scope']) && $_POST['scope'] === 'general' ? 'general' : 'item';
        $note  = isset($_POST['note']) ? sanitize_textarea_field(wp_unslash($_POST['note'])) : '';

        if ($scope === 'general') {
            $sku = self::GENERAL_KEY;
        } else {
            $sku = isset($_POST['sku']) ? sanitize_text_field(wp_unslash($_POST['sku'])) : '';
            if ($sku === '') {
                wp_send_json_error(array('message' => 'Thiếu mã hàng'));
            }
        }

        $key = self::draft_option_key($snapshot['snapshot_code']);
        $notes = self::get_draft_notes($snapshot['snapshot_code']);

        if ($note === '') {
            unset($notes[$sku]);
        } else {
            $notes[$sku] = $note;
        }

        update_option($key, $notes, false);

        wp_send_json_success(array('sku' => $sku, 'saved' => true));
    }

    /**
     * Tạo phiếu cân hàng cho TOÀN BỘ dòng đang lệch rồi mở khoá bán hàng.
     *
     * Luôn tính lại tồn realtime ngay tại đây: từ lúc shop mở trang tới lúc bấm
     * nút có thể đã có phiếu nhập/xuất khác, cân theo số cũ sẽ sai.
     */
    public static function ajax_settle()
    {
        self::guard();

        try {
            $eval = self::evaluate(true);

            if (empty($eval['snapshot'])) {
                throw new Exception('Không tìm thấy bản đối chiếu để cân hàng');
            }

            $snapshot = $eval['snapshot'];

            if (empty($eval['lines'])) {
                // Ai đó vừa cân xong, hoặc tồn đã tự khớp lại.
                self::mark_cleared($snapshot, array(), 'auto_no_diff', 0, '');
                wp_send_json_success(array(
                    'ledger_id'  => 0,
                    'line_count' => 0,
                    'message'    => 'Tồn kho đã khớp, bạn có thể bán hàng tiếp.',
                ));
            }

            $drafts = self::get_draft_notes($snapshot['snapshot_code']);
            $general_note = self::get_general_note($snapshot['snapshot_code']);

            $lines = array();
            foreach ($eval['lines'] as $line) {
                $line['note'] = isset($drafts[$line['sku']]) ? $drafts[$line['sku']] : '';
                $lines[] = $line;
            }

            require_once TMDPOS_PLUGIN_PATH . 'includes/class-tgs-pos-recon-adjustment.php';

            $ticket_note = sprintf(
                'Cân hàng theo đối chiếu %s (phần mềm cũ chốt %s). Shop tự nhận trách nhiệm về chênh lệch.',
                $snapshot['snapshot_code'],
                !empty($snapshot['htsoft_export_at']) ? $snapshot['htsoft_export_at'] : $snapshot['scanned_at']
            );

            // Ghi chú chung đi vào ghi chú phiếu để người duyệt đọc được ngay,
            // không phải mở từng dòng ra xem.
            if ($general_note !== '') {
                $ticket_note .= ' | Giải trình chung: ' . $general_note;
            }

            $created = TGS_POS_Recon_Adjustment::create($lines, $ticket_note);

            self::mark_cleared($snapshot, $lines, 'manual', $created['ledger_id'], $created['code'], $general_note);
            delete_option(self::draft_option_key($snapshot['snapshot_code']));

            wp_send_json_success(array(
                'ledger_id'   => $created['ledger_id'],
                'ledger_code' => $created['code'],
                'line_count'  => $created['line_count'],
                'message'     => 'Đã tạo phiếu cân hàng. Bạn có thể bán hàng tiếp.',
            ));

        } catch (Exception $e) {
            wp_send_json_error(array('message' => $e->getMessage()));
        }
    }
}
