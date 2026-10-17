<?php
/**
 * TGS_POS_Cash_Fund_Service — SỔ QUỸ TIỀN MẶT CỦA SHOP.
 *
 * ── VẤN ĐỀ THẬT NGOÀI QUẦY ──────────────────────────────────────────────────
 *
 * Cuối ngày nhân viên gom tiền mặt bán được đem nộp ngân hàng công ty. Nhưng
 * không phải hôm nào cũng đi được: có hôm dồn hai ba ngày, tiền nằm lại trong
 * két, rồi hôm sau mới đếm và gom lại. Cộng thêm khoản quỹ công ty cấp riêng
 * cho shop để có tiền lẻ thối khách. Từ đó không ai biết chắc "trong két đang
 * phải có bao nhiêu" — đến lúc đếm lệch thì không tìm ra lệch từ hôm nào.
 *
 * Sổ này trả lời đúng một câu: NGAY BÂY GIỜ TRONG KÉT PHẢI CÓ BAO NHIÊU TIỀN
 * MẶT. Không quản tiền chuyển khoản — tiền chuyển khoản đã nằm ở ngân hàng,
 * không ai cầm được nó.
 *
 * ── CÔNG THỨC ───────────────────────────────────────────────────────────────
 *
 *   Số dư quỹ = Σ bút toán VÀO  − Σ bút toán RA
 *
 * trong đó bút toán chia làm hai loại, và ĐÂY LÀ CHỖ QUAN TRỌNG NHẤT:
 *
 *   • TỰ ĐỘNG (không ai gõ tay, không sửa được)
 *       + Doanh thu tiền mặt   ← phiếu thu tiền mặt của các đơn bán
 *       − Hoàn tiền mặt cho khách ← phiếu chi của phiếu hoàn
 *       − Phiếu chuyển quỹ tiền mặt ← shop tạo ở màn "Chuyển quỹ" để nộp NH
 *
 *   • GHI TAY (shop tự nhập)
 *       + Công ty cấp quỹ, tiền bán các ngày trước còn tồn trong két, thu khác
 *       − Nộp ngân hàng không qua phiếu, chi khác
 *
 * Bút toán tự động CHỈ được tính TỪ NGÀY MỞ SỔ trở đi. Nếu tính cả quá khứ thì
 * doanh thu tiền mặt của hàng trăm ngày trước — số tiền đã nộp ngân hàng từ
 * đời nào — sẽ cộng dồn vào quỹ và ra một con số vô nghĩa. Ngày mở sổ được
 * chốt ở lần đầu shop mở trang, và số tiền đang có lúc đó thì shop tự đếm rồi
 * ghi tay vào ("tiền bán hàng tồn trong két").
 *
 * ── BẢNG NẰM Ở ĐÂU ──────────────────────────────────────────────────────────
 *
 * Bảng LOCAL ($wpdb->prefix, không phải base_prefix): quỹ két là chuyện riêng
 * của từng shop, shop này không có lý do gì đọc được két của shop kia. Bảng tự
 * tạo khi shop mở trang lần đầu, không cần ai chạy migration tay cho 650 site.
 *
 * @package tgs_pos
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * ─── CÔNG TẮC BẬT/TẮT TOÀN BỘ TÍNH NĂNG QUẢN LÝ QUỸ ─────────────────────────
 *
 * Bản triển khai này chỉ quan tâm TIỀN BÁN: thu đúng số tiền trên bill, không
 * nợ, không thối, nên shop không còn phải giữ két. Sổ quỹ vì thế tạm ẩn đi —
 * ẩn chứ KHÔNG xoá: dữ liệu, bảng và toàn bộ mã nguồn vẫn nguyên vẹn, bật lại
 * là chạy tiếp từ đúng chỗ đang dở.
 *
 * Chỉ "Chuyển quỹ" được giữ lại, vì đó là nghiệp vụ nộp tiền cuối ngày, không
 * phụ thuộc vào việc có theo dõi két hay không.
 *
 * BẬT LẠI bằng một trong hai cách:
 *     update_option('tgs_pos_cash_fund_enabled', 1);              // bật cho 1 shop
 *     add_filter('tgs_pos_cash_fund_enabled', '__return_true');   // bật cả hệ thống
 *
 * Mọi nơi cần biết trạng thái đều phải hỏi qua hàm này, đừng tự đọc option —
 * để sau này chỉ có một chỗ duy nhất phải sửa.
 */
if (!function_exists('tgs_pos_cash_fund_enabled')) {
    function tgs_pos_cash_fund_enabled()
    {
        return (bool) apply_filters(
            'tgs_pos_cash_fund_enabled',
            (int) get_option('tgs_pos_cash_fund_enabled', 0) === 1
        );
    }
}

class TGS_POS_Cash_Fund_Service
{
    /** Tăng số này khi đổi cấu trúc bảng thì site sẽ tự chạy lại dbDelta. */
    const DB_VERSION = '1.0.0';

    const OPTION_DB_VERSION   = 'tgs_pos_cash_fund_db';
    const OPTION_OPEN_DATE    = 'tgs_pos_cash_fund_open_date';
    const OPTION_ALERT_AMOUNT = 'tgs_pos_cash_fund_alert_amount';
    const OPTION_ALERT_DAYS   = 'tgs_pos_cash_fund_alert_days';

    /** Chiều của bút toán. */
    const DIR_IN  = 1;
    const DIR_OUT = 2;

    /** Giữ quá ngần này tiền mặt trong két là nên đi nộp ngân hàng. */
    const DEFAULT_ALERT_AMOUNT = 20000000;

    /** Bao nhiêu ngày không nộp ngân hàng thì nhắc. */
    const DEFAULT_ALERT_DAYS = 3;

    /** Tờ tiền nhỏ nhất còn lưu hành — mọi số tiền mặt phải chia hết cho nó. */
    const CASH_STEP = 1000;

    /** Nhớ trong request, tránh SHOW TABLES lặp lại. */
    private static $table_ready = null;

    /**
     * Nhớ kết quả tổng hợp theo ngày trong ĐÚNG request này.
     *
     * Một lần vẽ màn hình đụng tới cùng một khoảng ngày nhiều lần: số dư hiện
     * tại, số dư đầu kỳ, sổ theo ngày, tình trạng quỹ. Không nhớ lại thì mỗi
     * lần đều quét lại bảng phiếu thu — mà trang còn tự làm mới mỗi phút.
     */
    private static $daily_cache = [];

    /* =====================================================================
     * BẢNG
     * ================================================================== */

    public static function table()
    {
        global $wpdb;

        return $wpdb->prefix . 'local_cash_fund_entry';
    }

    /**
     * Tạo bảng nếu chưa có. Gọi được ở mọi nơi, chỉ tốn một lần đọc option.
     */
    public static function ensure_table()
    {
        if (self::$table_ready !== null) {
            return self::$table_ready;
        }

        if (get_option(self::OPTION_DB_VERSION) === self::DB_VERSION) {
            self::$table_ready = true;
            return true;
        }

        global $wpdb;

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $table = self::table();
        $charset_collate = $wpdb->get_charset_collate();

        dbDelta("CREATE TABLE {$table} (
            entry_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            entry_code VARCHAR(40) NOT NULL DEFAULT '',
            entry_type VARCHAR(30) NOT NULL DEFAULT 'other_in',
            direction TINYINT NOT NULL DEFAULT 1 COMMENT '1 vào quỹ, 2 ra quỹ',
            amount DECIMAL(18,2) NOT NULL DEFAULT 0,
            entry_date DATE NOT NULL,
            note TEXT NULL,
            ref_type VARCHAR(30) NOT NULL DEFAULT '' COMMENT 'Nguồn gốc nếu gắn với phiếu khác',
            ref_id BIGINT UNSIGNED NULL,
            ref_code VARCHAR(60) NOT NULL DEFAULT '',
            user_id BIGINT UNSIGNED NULL,
            user_name VARCHAR(190) NOT NULL DEFAULT '',
            is_deleted TINYINT NULL DEFAULT 0,
            deleted_at DATETIME NULL,
            deleted_by BIGINT UNSIGNED NULL,
            created_at DATETIME NULL,
            updated_at DATETIME NULL,
            PRIMARY KEY (entry_id),
            KEY idx_entry_date (entry_date),
            KEY idx_entry_type (entry_type),
            KEY idx_entry_deleted (is_deleted),
            KEY idx_entry_ref (ref_type, ref_id)
        ) {$charset_collate};");

        update_option(self::OPTION_DB_VERSION, self::DB_VERSION, false);
        self::$table_ready = true;

        return true;
    }

    /* =====================================================================
     * DANH MỤC LOẠI BÚT TOÁN
     * ================================================================== */

    /**
     * Loại bút toán GHI TAY. Bút toán tự động không nằm ở đây vì shop không
     * được phép tạo chúng bằng tay — chúng sinh ra từ đơn bán, phiếu hoàn,
     * phiếu chuyển quỹ.
     */
    public static function entry_types()
    {
        return [
            'company_float' => [
                'label'     => 'Công ty cấp quỹ',
                'direction' => self::DIR_IN,
                'hint'      => 'Tiền mặt công ty giao cho shop giữ để thối khách.',
            ],
            'opening_cash' => [
                'label'     => 'Tiền bán hàng còn tồn trong két',
                'direction' => self::DIR_IN,
                'hint'      => 'Tiền bán các NGÀY TRƯỚC chưa nộp, đang nằm trong két. Đừng nhập doanh thu hôm nay — hệ thống tự cộng.',
            ],
            'other_in' => [
                'label'     => 'Thu khác',
                'direction' => self::DIR_IN,
                'hint'      => 'Khoản tiền mặt khác đưa vào két.',
            ],
            'bank_deposit' => [
                'label'     => 'Nộp ngân hàng',
                'direction' => self::DIR_OUT,
                'hint'      => 'Chỉ nhập tay khi KHÔNG tạo phiếu Chuyển quỹ. Có phiếu rồi thì hệ thống đã tự trừ.',
            ],
            'other_out' => [
                'label'     => 'Chi khác',
                'direction' => self::DIR_OUT,
                'hint'      => 'Khoản tiền mặt lấy ra khỏi két vì việc khác.',
            ],
        ];
    }

    public static function entry_type_label($type)
    {
        $types = self::entry_types();

        return $types[$type]['label'] ?? (string) $type;
    }

    /* =====================================================================
     * CẤU HÌNH SỔ
     * ================================================================== */

    /**
     * Ngày mở sổ. Lần đầu vào trang thì chốt luôn ngày hôm nay: từ mốc này trở
     * đi doanh thu tiền mặt mới được cộng tự động vào quỹ.
     */
    public static function get_open_date()
    {
        $saved = (string) get_option(self::OPTION_OPEN_DATE, '');
        if (self::is_valid_date($saved)) {
            return $saved;
        }

        $today = current_time('Y-m-d');
        update_option(self::OPTION_OPEN_DATE, $today, false);

        return $today;
    }

    public static function set_open_date($date)
    {
        if (!self::is_valid_date($date)) {
            return new WP_Error('invalid_date', 'Ngày mở sổ không hợp lệ.');
        }

        if ($date > current_time('Y-m-d')) {
            return new WP_Error('future_date', 'Ngày mở sổ không được ở tương lai.');
        }

        update_option(self::OPTION_OPEN_DATE, $date, false);

        return $date;
    }

    public static function get_alert_amount()
    {
        $value = (float) get_option(self::OPTION_ALERT_AMOUNT, self::DEFAULT_ALERT_AMOUNT);

        return $value > 0 ? $value : self::DEFAULT_ALERT_AMOUNT;
    }

    public static function get_alert_days()
    {
        $value = (int) get_option(self::OPTION_ALERT_DAYS, self::DEFAULT_ALERT_DAYS);

        return $value > 0 ? $value : self::DEFAULT_ALERT_DAYS;
    }

    public static function save_settings($alert_amount, $alert_days)
    {
        $alert_amount = (float) $alert_amount;
        $alert_days = (int) $alert_days;

        if ($alert_amount > 0) {
            update_option(self::OPTION_ALERT_AMOUNT, $alert_amount, false);
        }
        if ($alert_days > 0) {
            update_option(self::OPTION_ALERT_DAYS, min(60, $alert_days), false);
        }

        return true;
    }

    /* =====================================================================
     * BÚT TOÁN GHI TAY
     * ================================================================== */

    /**
     * Thêm một bút toán tay.
     *
     * @param array $data entry_type, amount, entry_date, note, ref_*
     * @return array|WP_Error Bút toán vừa tạo.
     */
    public static function add_entry($data)
    {
        global $wpdb;

        self::ensure_table();

        $type = sanitize_key($data['entry_type'] ?? '');
        $types = self::entry_types();
        if (!isset($types[$type])) {
            return new WP_Error('invalid_type', 'Loại bút toán không hợp lệ.');
        }

        // Tiền quỹ đếm bằng tờ, không có số lẻ. Làm tròn về đồng ngay từ đầu
        // để sổ không bao giờ lệch vài xu rồi không ai đối chiếu nổi.
        $amount = round((float) ($data['amount'] ?? 0));
        if ($amount <= 0) {
            return new WP_Error('invalid_amount', 'Số tiền phải lớn hơn 0.');
        }

        // Tờ tiền nhỏ nhất còn lưu hành là 1.000đ, nên mọi số tiền mặt đếm
        // được trong két đều chia hết cho 1.000. Số lẻ hơn nghĩa là gõ nhầm —
        // cùng quy tắc đang áp ở modal thu tiền của màn bán hàng.
        if (fmod($amount, self::CASH_STEP) != 0) {
            return new WP_Error(
                'invalid_step',
                'Tiền mặt phải chia hết cho 1.000 (không còn tờ nhỏ hơn). Kiểm tra lại số '
                    . number_format($amount, 0, ',', '.') . 'đ.'
            );
        }

        $entry_date = (string) ($data['entry_date'] ?? '');
        if (!self::is_valid_date($entry_date)) {
            $entry_date = current_time('Y-m-d');
        }
        if ($entry_date > current_time('Y-m-d')) {
            return new WP_Error('future_date', 'Không ghi sổ cho ngày ở tương lai.');
        }

        $user_id = get_current_user_id();
        $user = $user_id ? get_userdata($user_id) : null;
        $now = current_time('mysql');

        $row = [
            'entry_code'  => self::generate_entry_code(),
            'entry_type'  => $type,
            'direction'   => (int) $types[$type]['direction'],
            'amount'      => $amount,
            'entry_date'  => $entry_date,
            'note'        => sanitize_textarea_field((string) ($data['note'] ?? '')),
            'ref_type'    => sanitize_key($data['ref_type'] ?? ''),
            'ref_id'      => isset($data['ref_id']) ? (int) $data['ref_id'] : null,
            'ref_code'    => sanitize_text_field((string) ($data['ref_code'] ?? '')),
            'user_id'     => $user_id ?: null,
            'user_name'   => $user ? ($user->display_name ?: $user->user_login) : '',
            'is_deleted'  => 0,
            'created_at'  => $now,
            'updated_at'  => $now,
        ];

        $inserted = $wpdb->insert(self::table(), $row);
        if (!$inserted) {
            return new WP_Error('insert_failed', 'Không ghi được bút toán vào sổ quỹ.');
        }

        $row['entry_id'] = (int) $wpdb->insert_id;

        return $row;
    }

    /**
     * Xoá mềm: sổ quỹ là chứng từ, xoá cứng thì mất dấu vết ai đã ghi gì.
     */
    public static function delete_entry($entry_id)
    {
        global $wpdb;

        self::ensure_table();

        $entry_id = (int) $entry_id;
        if ($entry_id <= 0) {
            return new WP_Error('invalid_entry', 'Không tìm thấy bút toán.');
        }

        $updated = $wpdb->update(
            self::table(),
            [
                'is_deleted' => 1,
                'deleted_at' => current_time('mysql'),
                'deleted_by' => get_current_user_id() ?: null,
                'updated_at' => current_time('mysql'),
            ],
            ['entry_id' => $entry_id, 'is_deleted' => 0]
        );

        if (!$updated) {
            return new WP_Error('delete_failed', 'Bút toán không tồn tại hoặc đã được xoá.');
        }

        return true;
    }

    /**
     * Bút toán tay trong khoảng ngày, đã chuẩn hoá để hiển thị.
     */
    public static function get_manual_entries($from, $to)
    {
        global $wpdb;

        self::ensure_table();

        $rows = $wpdb->get_results($wpdb->prepare(
            'SELECT * FROM ' . self::table() . '
             WHERE (is_deleted = 0 OR is_deleted IS NULL)
               AND entry_date BETWEEN %s AND %s
             ORDER BY entry_date ASC, entry_id ASC',
            $from,
            $to
        ), ARRAY_A) ?: [];

        return self::format_entries($rows);
    }

    /**
     * Bút toán tay ghi cho ngày TRƯỚC kỳ đang xem.
     *
     * Những dòng này không hiện trong sổ theo ngày nhưng lại nằm gọn trong ô
     * "Tồn đầu ngày" của dòng đầu tiên. Không bày ra thì nhân viên thấy một
     * con số từ trên trời rơi xuống mà không tra được nó từ đâu — đúng chỗ đã
     * gây khó hiểu khi mới dùng.
     */
    public static function get_entries_before($from, $limit = 50)
    {
        global $wpdb;

        self::ensure_table();

        $rows = $wpdb->get_results($wpdb->prepare(
            'SELECT * FROM ' . self::table() . '
             WHERE (is_deleted = 0 OR is_deleted IS NULL)
               AND entry_date < %s
             ORDER BY entry_date DESC, entry_id DESC
             LIMIT %d',
            $from,
            max(1, (int) $limit)
        ), ARRAY_A) ?: [];

        return self::format_entries($rows);
    }

    private static function format_entries($rows)
    {
        return array_map(static function ($row) {
            return [
                'entry_id'   => (int) $row['entry_id'],
                'entry_code' => (string) $row['entry_code'],
                'entry_type' => (string) $row['entry_type'],
                'type_label' => self::entry_type_label($row['entry_type']),
                'direction'  => (int) $row['direction'],
                'amount'     => (float) $row['amount'],
                'entry_date' => (string) $row['entry_date'],
                'note'       => (string) $row['note'],
                'ref_code'   => (string) $row['ref_code'],
                'user_name'  => (string) $row['user_name'],
                'created_at' => (string) $row['created_at'],
                'is_auto'    => 0,
            ];
        }, $rows);
    }

    /**
     * Tổng vào/ra của bút toán tay theo từng ngày.
     *
     * Khoản nộp ngân hàng ghi tay được tách riêng khỏi "chi tay": trong sổ nó
     * phải nằm chung cột "Nộp ngân hàng" với phiếu chuyển quỹ, không thì cột
     * nộp ngân hàng của sổ lại lệch với thẻ thống kê ở trên.
     */
    private static function manual_daily($from, $to)
    {
        global $wpdb;

        self::ensure_table();

        $rows = $wpdb->get_results($wpdb->prepare(
            'SELECT entry_date, direction, entry_type, SUM(amount) AS total
             FROM ' . self::table() . '
             WHERE (is_deleted = 0 OR is_deleted IS NULL)
               AND entry_date BETWEEN %s AND %s
             GROUP BY entry_date, direction, entry_type',
            $from,
            $to
        ), ARRAY_A) ?: [];

        $daily = [];
        foreach ($rows as $row) {
            $date = (string) $row['entry_date'];
            if (!isset($daily[$date])) {
                $daily[$date] = ['in' => 0.0, 'out' => 0.0, 'deposit' => 0.0];
            }

            if ((string) $row['entry_type'] === 'bank_deposit') {
                $key = 'deposit';
            } else {
                $key = (int) $row['direction'] === self::DIR_OUT ? 'out' : 'in';
            }

            $daily[$date][$key] += (float) $row['total'];
        }

        return $daily;
    }

    /* =====================================================================
     * BÚT TOÁN TỰ ĐỘNG — TIỀN MẶT TỪ SỔ CÁI
     * ================================================================== */

    /**
     * Tổng tiền mặt theo ngày của một loại phiếu trong local_ledger.
     *
     * ── NHẬN DIỆN TIỀN MẶT: LOẠI TRỪ, KHÔNG PHẢI LIỆT KÊ ────────────────────
     *
     * Bản trước đòi meta phải khớp CHÍNH XÁC chuỗi `"receipt_method":"cash"`,
     * còn lại loại hết. Trên máy chạy thử (UAT) màn Tổng quan hiện "tiền mặt
     * thực thu 450.000" mà sổ quỹ vẫn 0đ — vì chuỗi JSON ở đó không khớp từng
     * ký tự: json_encode có chỗ sinh ra `"receipt_method": "cash"` (có dấu
     * cách), có phiếu chỉ lưu `payment_method`, có phiếu để rỗng.
     *
     * Nay đảo lại cho khớp đúng luật mà mọi nơi khác đang dùng
     * (is_cash_method / normalize_list_order_payment_method): CHỈ LOẠI những
     * phương thức chắc chắn không phải tiền mặt — chuyển khoản, thẻ, cổng QR.
     * Không đọc ra được phương thức thì tính là tiền mặt, y như màn Tổng quan.
     *
     * REPLACE(..., ' ', '') để bỏ khoảng trắng trước khi so, nhờ vậy chuỗi
     * JSON có xuống dòng/thụt lề vẫn khớp.
     *
     * @param int $ledger_type 7 = phiếu thu, 8 = phiếu chi
     */
    private static function ledger_cash_daily($ledger_type, $from, $to)
    {
        global $wpdb;

        $cache_key = 'ledger:' . (int) $ledger_type . ':' . $from . ':' . $to;
        if (isset(self::$daily_cache[$cache_key])) {
            return self::$daily_cache[$cache_key];
        }

        $ledger_table = $wpdb->prefix . 'local_ledger';
        $meta_table = $wpdb->prefix . 'local_ledger_meta';

        /*
         * Phương thức được lưu dưới hai tên khoá khác nhau tuỳ luồng tạo phiếu
         * (`receipt_method` ở luồng bán, `payment_method` ở luồng cũ / đồng bộ
         * QR) — nơi khác cũng đọc cả hai, xem collect_order_payments().
         */
        /*
         * Danh sách này quyết định tiền nào được tính là TIỀN MẶT (đếm bằng
         * cách loại trừ). Thiếu một khoá là khoản đó bị coi là tiền mặt —
         * voucher từng dính đúng lỗi này: két thiếu đúng bằng số voucher nhận
         * được mà không có dòng nào giải thích.
         *
         * Nên lấy thẳng từ danh mục chung, đừng chép tay lại.
         */
        $non_cash_methods = class_exists('TGS_POS_Payment_Method')
            ? TGS_POS_Payment_Method::non_cash_keys()
            : ['bank_transfer', 'transfer', 'card', 'qr', 'voucher', 'voucher_20k', 'voucher_37k'];
        $patterns = [];
        foreach (['receipt_method', 'payment_method'] as $key) {
            foreach ($non_cash_methods as $method) {
                $patterns[] = '%"' . $key . '":"' . $method . '"%';
            }
            // Cổng thanh toán online: ttck_up_<mã ngân hàng>
            $patterns[] = '%"' . $key . '":"ttck_up_%';
        }

        $conditions = implode(
            " AND ",
            array_fill(0, count($patterns), "REPLACE(m.local_ledger_meta_value, ' ', '') NOT LIKE %s")
        );

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT DATE(l.created_at) AS ngay, SUM(l.local_ledger_total_amount) AS total
             FROM {$ledger_table} l
             LEFT JOIN {$meta_table} m ON m.local_ledger_meta_id = l.local_ledger_meta_id
             WHERE l.local_ledger_type = %d
               AND (l.is_deleted = 0 OR l.is_deleted IS NULL)
               AND l.created_at >= %s
               AND l.created_at <= %s
               AND (m.local_ledger_meta_value IS NULL OR ({$conditions}))
             GROUP BY DATE(l.created_at)",
            array_merge(
                [$ledger_type, $from . ' 00:00:00', $to . ' 23:59:59'],
                $patterns
            )
        ), ARRAY_A) ?: [];

        $daily = [];
        foreach ($rows as $row) {
            $daily[(string) $row['ngay']] = (float) $row['total'];
        }

        self::$daily_cache[$cache_key] = $daily;

        return $daily;
    }

    /** Doanh thu tiền mặt theo ngày (phiếu thu). */
    public static function cash_sale_daily($from, $to)
    {
        $type_receipt = defined('TGS_LEDGER_TYPE_RECEIPT') ? (int) TGS_LEDGER_TYPE_RECEIPT : 7;

        return self::ledger_cash_daily($type_receipt, $from, $to);
    }

    /** Hoàn tiền mặt cho khách theo ngày (phiếu chi của phiếu hoàn). */
    public static function cash_refund_daily($from, $to)
    {
        $type_payment = defined('TGS_LEDGER_TYPE_PAYMENT') ? (int) TGS_LEDGER_TYPE_PAYMENT : 8;

        return self::ledger_cash_daily($type_payment, $from, $to);
    }

    /* =====================================================================
     * BÚT TOÁN TỰ ĐỘNG — PHIẾU CHUYỂN QUỸ ĐI NGÂN HÀNG
     * ================================================================== */

    /**
     * Phiếu chuyển quỹ TIỀN MẶT do shop này phát hành.
     *
     * Shop đã có màn "Chuyển quỹ" để tạo phiếu nộp tiền lên ngân hàng công ty.
     * Bắt shop nhập lại khoản đó vào sổ quỹ là vừa mất công vừa dễ ghi hai lần,
     * nên sổ đọc thẳng phiếu đó và tự trừ.
     *
     * Trả về mảng phiếu; module Chuyển quỹ chưa từng dùng (chưa có bảng) thì
     * trả mảng rỗng chứ không được làm vỡ trang.
     */
    public static function bank_transfer_vouchers($from, $to)
    {
        global $wpdb;

        $cache_key = 'voucher:' . $from . ':' . $to;
        if (isset(self::$daily_cache[$cache_key])) {
            return self::$daily_cache[$cache_key];
        }

        // Nguồn MỚI: bảng chuyển quỹ (wp_global_cash_transfer), mã chi nhánh theo danh mục phần mềm kế toán.
        if (!class_exists('TGS_POS_Cash_Transfer_Service')) {
            self::$daily_cache[$cache_key] = [];
            return [];
        }

        $table = TGS_POS_Cash_Transfer_Service::table();
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
            self::$daily_cache[$cache_key] = [];
            return [];
        }

        $my_code = TGS_POS_Cash_Transfer_Service::current_branch_code();
        if (!$my_code) {
            self::$daily_cache[$cache_key] = [];
            return [];
        }

        // Chỉ tính phiếu shop này LÀ BÊN GỬI (mã chi nhánh gửi = mã chi nhánh site) và NGUỒN LÀ TIỀN MẶT KÉT —
        // tức KHÔNG chọn ngân hàng gửi (nh_code_from rỗng) -> tiền ra thẳng từ két.
        // Có chọn NH gửi = rút từ tài khoản, không đụng két.
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT ct_id, ct_code, amount, transfer_date, status, description
             FROM {$table}
             WHERE is_deleted = 0
               AND branch_from_code = %s
               AND (nh_code_from IS NULL OR nh_code_from = '')
               AND transfer_date BETWEEN %s AND %s
             ORDER BY transfer_date ASC, ct_id ASC",
            $my_code,
            $from,
            $to
        ), ARRAY_A) ?: [];

        $vouchers = array_map(static function ($row) {
            return [
                'voucher_id' => (int) $row['ct_id'],
                'code'       => (string) $row['ct_code'],
                'amount'     => (float) $row['amount'],
                'date'       => (string) $row['transfer_date'],
                'status'     => (int) $row['status'],
                'note'       => (string) $row['description'],
            ];
        }, $rows);

        self::$daily_cache[$cache_key] = $vouchers;

        return $vouchers;
    }

    /** Tổng tiền nộp ngân hàng theo ngày, lấy từ phiếu chuyển quỹ. */
    private static function voucher_daily($from, $to)
    {
        $daily = [];

        foreach (self::bank_transfer_vouchers($from, $to) as $voucher) {
            $date = $voucher['date'];
            if (!isset($daily[$date])) {
                $daily[$date] = 0.0;
            }
            $daily[$date] += $voucher['amount'];
        }

        return $daily;
    }

    /* =====================================================================
     * TÍNH SỐ DƯ
     * ================================================================== */

    /**
     * Số dư quỹ TRƯỚC ngày $date (chưa tính gì của chính ngày đó).
     *
     * Bút toán tay tính từ đầu (kể cả ghi lùi trước ngày mở sổ); bút toán tự
     * động chỉ tính từ ngày mở sổ — xem phần đầu file.
     */
    public static function balance_before($date)
    {
        global $wpdb;

        self::ensure_table();

        if (!self::is_valid_date($date)) {
            return 0.0;
        }

        $day_before = gmdate('Y-m-d', strtotime($date . ' -1 day'));
        $open_date = self::get_open_date();

        $manual = $wpdb->get_row($wpdb->prepare(
            'SELECT
                SUM(CASE WHEN direction = %d THEN amount ELSE 0 END) AS tong_vao,
                SUM(CASE WHEN direction = %d THEN amount ELSE 0 END) AS tong_ra
             FROM ' . self::table() . '
             WHERE (is_deleted = 0 OR is_deleted IS NULL)
               AND entry_date <= %s',
            self::DIR_IN,
            self::DIR_OUT,
            $day_before
        ), ARRAY_A);

        $balance = (float) ($manual['tong_vao'] ?? 0) - (float) ($manual['tong_ra'] ?? 0);

        if ($day_before >= $open_date) {
            $balance += array_sum(self::cash_sale_daily($open_date, $day_before));
            $balance -= array_sum(self::cash_refund_daily($open_date, $day_before));
            $balance -= array_sum(self::voucher_daily($open_date, $day_before));
        }

        return $balance;
    }

    /**
     * Ngày sớm nhất mà số liệu tự động được phép tính: không bao giờ sớm hơn
     * ngày mở sổ, dù người xem có kéo khoảng ngày lùi tới đâu.
     */
    private static function auto_from($from)
    {
        $open_date = self::get_open_date();

        return $from > $open_date ? $from : $open_date;
    }

    /** Số dư quỹ ngay lúc này. */
    public static function current_balance()
    {
        $today = current_time('Y-m-d');
        $balance = self::balance_before($today);

        $balance += array_sum(self::cash_sale_daily($today, $today));
        $balance -= array_sum(self::cash_refund_daily($today, $today));
        $balance -= array_sum(self::voucher_daily($today, $today));

        $daily = self::manual_daily($today, $today);
        $balance += (float) ($daily[$today]['in'] ?? 0);
        $balance -= (float) ($daily[$today]['out'] ?? 0);
        $balance -= (float) ($daily[$today]['deposit'] ?? 0);

        return $balance;
    }

    /* =====================================================================
     * SỔ THEO NGÀY + TÌNH TRẠNG QUỸ
     * ================================================================== */

    /**
     * Sổ quỹ dạng sổ sách: mỗi ngày một dòng, đầu ngày → phát sinh → cuối ngày.
     */
    public static function daily_book($from, $to)
    {
        $manual = self::manual_daily($from, $to);

        /*
         * Xem lùi về trước ngày mở sổ thì những ngày đó CHỈ có bút toán ghi tay.
         * Doanh thu tiền mặt của quãng đó không được cộng vào (tiền ấy đã nộp
         * ngân hàng từ đời nào) — đúng như cách tính số dư, nếu ở đây cộng vào
         * thì sổ và số dư sẽ đá nhau.
         */
        $auto_from = self::auto_from($from);
        $has_auto = $auto_from <= $to;

        $sales = $has_auto ? self::cash_sale_daily($auto_from, $to) : [];
        $refunds = $has_auto ? self::cash_refund_daily($auto_from, $to) : [];
        $vouchers = $has_auto ? self::voucher_daily($auto_from, $to) : [];

        $balance = self::balance_before($from);
        $rows = [];

        $cursor = strtotime($from);
        $limit = strtotime($to);

        while ($cursor <= $limit) {
            $date = gmdate('Y-m-d', $cursor);

            $cash_sale = (float) ($sales[$date] ?? 0);
            $cash_refund = (float) ($refunds[$date] ?? 0);
            $deposit = (float) ($vouchers[$date] ?? 0) + (float) ($manual[$date]['deposit'] ?? 0);
            $manual_in = (float) ($manual[$date]['in'] ?? 0);
            $manual_out = (float) ($manual[$date]['out'] ?? 0);

            $opening = $balance;
            $balance = $opening + $cash_sale + $manual_in - $cash_refund - $deposit - $manual_out;

            // Ngày không có gì xảy ra thì không cần một dòng trống trong sổ
            $has_movement = ($cash_sale + $cash_refund + $deposit + $manual_in + $manual_out) > 0;
            if ($has_movement) {
                $rows[] = [
                    'date'        => $date,
                    'opening'     => $opening,
                    'cash_sale'   => $cash_sale,
                    'manual_in'   => $manual_in,
                    'cash_refund' => $cash_refund,
                    'deposit'     => $deposit,
                    'manual_out'  => $manual_out,
                    'closing'     => $balance,
                ];
            }

            $cursor = strtotime('+1 day', $cursor);
        }

        return array_reverse($rows);
    }

    /**
     * Ngày nộp ngân hàng gần nhất — dùng để nhắc shop khi tiền nằm lâu trong két.
     */
    public static function last_deposit_date()
    {
        global $wpdb;

        self::ensure_table();

        $manual = $wpdb->get_var($wpdb->prepare(
            'SELECT MAX(entry_date) FROM ' . self::table() . '
             WHERE (is_deleted = 0 OR is_deleted IS NULL) AND entry_type = %s',
            'bank_deposit'
        ));

        $today = current_time('Y-m-d');
        $open_date = self::get_open_date();
        $vouchers = self::voucher_daily($open_date, $today);
        $voucher_date = !empty($vouchers) ? max(array_keys($vouchers)) : '';

        $dates = array_filter([(string) $manual, (string) $voucher_date]);

        return !empty($dates) ? max($dates) : '';
    }

    /**
     * Tình trạng quỹ, để nhân viên nhìn phát biết ngay phải làm gì.
     */
    public static function fund_status($balance)
    {
        $alert_amount = self::get_alert_amount();
        $alert_days = self::get_alert_days();
        $last_deposit = self::last_deposit_date();

        if ($balance < 0) {
            return [
                'code'  => 'negative',
                'label' => 'Quỹ đang âm — kiểm tra lại sổ',
                'note'  => 'Số dư âm nghĩa là có khoản đã chi nhưng chưa ghi nguồn tiền vào. Xem lại các bút toán gần đây.',
                'tone'  => 'danger',
            ];
        }

        if ($balance >= $alert_amount) {
            return [
                'code'  => 'too_much',
                'label' => 'Giữ nhiều tiền mặt — nên nộp ngân hàng',
                'note'  => 'Trong két đang trên ' . number_format($alert_amount, 0, ',', '.') . 'đ. Gom lại và tạo phiếu chuyển quỹ cho an toàn.',
                'tone'  => 'warning',
            ];
        }

        if ($last_deposit !== '') {
            $days = (int) floor((strtotime(current_time('Y-m-d')) - strtotime($last_deposit)) / DAY_IN_SECONDS);
            if ($days >= $alert_days) {
                return [
                    'code'  => 'stale',
                    'label' => 'Đã ' . $days . ' ngày chưa nộp ngân hàng',
                    'note'  => 'Lần nộp gần nhất: ' . date_i18n('d/m/Y', strtotime($last_deposit)) . '. Nên đi nộp để tiền không dồn trong két.',
                    'tone'  => 'warning',
                ];
            }
        }

        return [
            'code'  => 'good',
            'label' => 'Quỹ đang ở trạng thái tốt',
            'note'  => 'Số dư khớp sổ và tiền mặt không bị dồn quá lâu trong két.',
            'tone'  => 'good',
        ];
    }

    /* =====================================================================
     * DỮ LIỆU CHO MÀN HÌNH
     * ================================================================== */

    /**
     * Toàn bộ số liệu một màn hình cần, gói trong một lần gọi.
     */
    public static function get_state($from = '', $to = '')
    {
        self::ensure_table();

        $today = current_time('Y-m-d');
        $open_date = self::get_open_date();

        if (!self::is_valid_date($to) || $to > $today) {
            $to = $today;
        }
        if (!self::is_valid_date($from)) {
            $from = gmdate('Y-m-d', strtotime($to . ' -29 days'));
        }
        if ($from > $to) {
            $from = $to;
        }

        /*
         * KHÔNG kéo $from về ngày mở sổ.
         *
         * Trước đây có kẹp như vậy, hậu quả: shop vừa mở sổ hôm nay thì chọn
         * khoảng ngày nào cũng bị nhảy về đúng hôm nay — nhìn như bộ lọc hỏng.
         * Mà bút toán ghi tay hoàn toàn có thể mang ngày cũ (tiền tồn két từ
         * tháng trước), người ta có quyền xem lại. Ngày trước mở sổ chỉ khác ở
         * chỗ không có số liệu tự động, và đã có auto_from() lo việc đó.
         */

        $balance = self::current_balance();
        $manual_entries = self::get_manual_entries($from, $to);
        $vouchers = self::bank_transfer_vouchers($from, $to);

        // Số tự động chỉ tính từ ngày mở sổ, y hệt sổ theo ngày
        $auto_from = self::auto_from($from);
        $has_auto = $auto_from <= $to;

        $range_sales = $has_auto ? array_sum(self::cash_sale_daily($auto_from, $to)) : 0.0;
        $range_refunds = $has_auto ? array_sum(self::cash_refund_daily($auto_from, $to)) : 0.0;
        $range_deposits = $has_auto ? array_sum(self::voucher_daily($auto_from, $to)) : 0.0;

        $manual_in = 0.0;
        $manual_out = 0.0;
        $company_float = 0.0;
        foreach ($manual_entries as $entry) {
            // Nộp ngân hàng ghi tay đã nằm ở deposit_range, không gộp vào chi tay
            if ($entry['entry_type'] === 'bank_deposit') {
                continue;
            }

            if ($entry['direction'] === self::DIR_OUT) {
                $manual_out += $entry['amount'];
            } else {
                $manual_in += $entry['amount'];
            }
            if ($entry['entry_type'] === 'company_float') {
                $company_float += $entry['amount'];
            }
        }

        return [
            'from'       => $from,
            'to'         => $to,
            'today'      => $today,
            'open_date'  => $open_date,
            'balance'    => $balance,
            'status'     => self::fund_status($balance),
            'settings'   => [
                'alert_amount' => self::get_alert_amount(),
                'alert_days'   => self::get_alert_days(),
            ],
            'entry_types' => self::entry_types(),
            'summary'    => [
                'cash_sale_today' => array_sum(self::cash_sale_daily($today, $today)),
                'cash_sale_range' => $range_sales,
                'refund_range'    => $range_refunds,
                'deposit_range'   => $range_deposits + self::sum_manual_deposits($from, $to),
                'manual_in'       => $manual_in,
                'manual_out'      => $manual_out,
                'company_float'   => $company_float,
            ],
            'book'          => self::daily_book($from, $to),
            'entries'       => array_reverse($manual_entries),
            'entries_before' => self::get_entries_before($from),
            'opening_balance' => self::balance_before($from),
            // Kỳ xem chạm vào quãng trước ngày mở sổ -> màn hình phải nói rõ
            // vì sao mấy ngày đó không có doanh thu tiền mặt
            'before_open'    => $from < $open_date ? 1 : 0,
            'vouchers'      => array_reverse($vouchers),
            'create_voucher_url' => home_url('pos-money-transfer-create'),
            'voucher_list_url'   => home_url('pos-money-transfer'),
        ];
    }

    /** Tổng khoản nộp ngân hàng ghi tay trong khoảng ngày. */
    private static function sum_manual_deposits($from, $to)
    {
        global $wpdb;

        self::ensure_table();

        return (float) $wpdb->get_var($wpdb->prepare(
            'SELECT COALESCE(SUM(amount), 0) FROM ' . self::table() . '
             WHERE (is_deleted = 0 OR is_deleted IS NULL)
               AND entry_type = %s
               AND entry_date BETWEEN %s AND %s',
            'bank_deposit',
            $from,
            $to
        ));
    }

    /* =====================================================================
     * TIỆN ÍCH
     * ================================================================== */

    private static function is_valid_date($value)
    {
        $value = (string) $value;

        return (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) && strtotime($value) !== false;
    }

    private static function generate_entry_code()
    {
        return 'QUY' . current_time('Ymd') . '-' . str_pad((string) wp_rand(0, 9999), 4, '0', STR_PAD_LEFT);
    }
}
