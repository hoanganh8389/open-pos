<?php

/**
 * MÃ PHIẾU BÁN — theo đúng cách đặt của phần mềm cũ (HTsoft).
 *
 * ── QUY LUẬT ĐỌC ĐƯỢC TỪ DỮ LIỆU CŨ ────────────────────────────────────────
 *
 *     29001 AA 06404
 *     └─┬─┘ └┬┘ └─┬─┘
 *       │    │    └── số chạy 5 chữ số, đệm 0
 *       │    └─────── nhóm 2 chữ cái, hết số thì sang nhóm kế (AA→AB→…)
 *       └──────────── mã shop, lấy từ wp_blogs.tgs_site_code
 *
 * Số chạy là SỐ TUẦN TỰ, không phải ngày tháng. Cả 16 phiếu mẫu đều lập ngày
 * 19/08/2026 mà mã chạy liền 06400…06430 — theo ngày thì phần đó đã giống nhau.
 *
 * Phiếu tách hàng khuyến mãi vẫn nối thêm "Z" ở cuối (29001AA06430Z), do
 * TGS_POS_Order_Handler::promo_split_code_suffix() lo. Mã sinh ở đây LUÔN kết
 * thúc bằng chữ số nên không đời nào tự nó đội lốt phiếu tách — đây là lý do
 * bản cũ phải bỏ chữ Z khỏi bảng chữ cái ngẫu nhiên.
 *
 * ── KHÔNG ĐƯỢC TRÙNG MÃ ────────────────────────────────────────────────────
 *
 * Số chạy lấy qua một phép cộng NGUYÊN TỬ trong MySQL (compare-and-swap), chứ
 * không phải đọc-cộng-ghi ở PHP. Hai máy bán cùng lúc mà đọc-cộng-ghi thì cả
 * hai cùng thấy 6404, cùng ghi 6405, và cùng cấp ra 29001AA06405.
 *
 * @package tgs_pos
 */

defined('ABSPATH') || exit;

class TGS_POS_Sale_Code
{
    /** Dùng khi website chưa khai wp_blogs.tgs_site_code. */
    const FALLBACK_SITE_PREFIX = 'CNTEST';

    /** Nhóm chữ cái đầu tiên, hết 99999 số thì sang AB, AC… */
    const FIRST_SERIES = 'AA';

    const DIGITS = 5;

    /** Tên option chứa số chạy. Mỗi site một bản (option là của từng blog). */
    const SEQ_OPTION = 'tgs_pos_sale_code_seq';

    /**
     * Mã shop đứng đầu mã phiếu.
     *
     * Site chưa khai mã (hoặc bảng blogs chưa có cột) thì dùng CNTEST — vẫn bán
     * được, và nhìn mã là biết ngay site đó còn thiếu khai báo.
     */
    public static function site_prefix($blog_id = null)
    {
        global $wpdb;

        $blog_id = $blog_id === null ? get_current_blog_id() : intval($blog_id);
        if ($blog_id <= 0) {
            return self::FALLBACK_SITE_PREFIX;
        }

        static $cache = [];
        if (isset($cache[$blog_id])) {
            return $cache[$blog_id];
        }

        $table = $wpdb->base_prefix . 'blogs';

        static $has_column = null;
        if ($has_column === null) {
            $has_column = (bool) $wpdb->get_var(
                "SHOW COLUMNS FROM {$table} LIKE 'tgs_site_code'"
            );
        }

        $code = '';
        if ($has_column) {
            $code = (string) $wpdb->get_var($wpdb->prepare(
                "SELECT tgs_site_code FROM {$table} WHERE blog_id = %d",
                $blog_id
            ));
        }

        $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', trim($code)));
        $cache[$blog_id] = $code !== '' ? $code : self::FALLBACK_SITE_PREFIX;

        return $cache[$blog_id];
    }

    /**
     * Cấp một mã phiếu bán mới.
     *
     * Vẫn kiểm tra lại trong sổ trước khi trả về: dữ liệu nhập từ phần mềm cũ
     * có thể đã chiếm sẵn vài số mà bộ đếm chưa biết. Trùng thì lấy số kế tiếp.
     */
    public static function generate($blog_id = null)
    {
        global $wpdb;

        $prefix = self::site_prefix($blog_id);
        $ledger_table = defined('TGS_TABLE_LOCAL_LEDGER')
            ? TGS_TABLE_LOCAL_LEDGER
            : ($wpdb->prefix . 'local_ledger');

        for ($attempt = 0; $attempt < 50; $attempt++) {
            $seq = self::next_sequence($prefix);
            if ($seq <= 0) {
                break;
            }

            $code = self::format($prefix, $seq);

            $exists = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$ledger_table} WHERE local_ledger_code = %s",
                $code
            ));

            if ($exists === 0) {
                return $code;
            }
        }

        /*
         * Không lấy được số sạch sau 50 lần: thà cấp mã có phần đuôi thời gian
         * còn hơn chặn không cho bán. Vẫn đúng dạng (kết thúc bằng chữ số).
         */
        return $prefix . self::FIRST_SERIES . substr((string) time(), -self::DIGITS);
    }

    /** Ghép mã từ số chạy: 6404 → 29001AA06404, 100000 → 29001AB00001. */
    public static function format($prefix, $sequence)
    {
        $sequence = max(1, intval($sequence));
        /*
         * Mỗi nhóm chữ chứa 99999 số: 00001…99999. KHÔNG phải 100000 số — số
         * 00000 không dùng, và lấy 10^5 làm sức chứa thì số thứ 100000 ra
         * "AA100000", tức 6 chữ số, dài hơn mọi mã khác.
         */
        $per_series = (int) pow(10, self::DIGITS) - 1;      // 99999
        $series_index = intdiv($sequence - 1, $per_series);  // 0 = AA
        $number = ($sequence - 1) % $per_series + 1;

        return $prefix
            . self::series_label($series_index)
            . str_pad((string) $number, self::DIGITS, '0', STR_PAD_LEFT);
    }

    /** 0 → AA, 1 → AB, 26 → BA … */
    public static function series_label($index)
    {
        $index = max(0, intval($index));
        $letters = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';
        $first = intdiv($index, 26) % 26;
        $second = $index % 26;

        return $letters[$first] . $letters[$second];
    }

    /**
     * Lấy số kế tiếp bằng phép cộng nguyên tử.
     *
     * Đọc rồi ghi ở PHP là hai máy cùng cấp ra một số. Ở đây dùng
     * compare-and-swap: chỉ máy nào UPDATE trúng giá trị cũ mới nhận số đó,
     * máy còn lại thấy 0 dòng bị đổi và quay lại đọc số mới.
     *
     * KHÔNG dùng get_option(): nó đọc từ cache, mà cache thì không thấy được
     * số vừa bị máy khác đổi.
     */
    private static function next_sequence($prefix)
    {
        global $wpdb;

        for ($attempt = 0; $attempt < 50; $attempt++) {
            $current_raw = $wpdb->get_var($wpdb->prepare(
                "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s",
                self::SEQ_OPTION
            ));

            // Chưa có dòng đếm: dựng từ mã cao nhất đang có trong sổ, để không
            // giẫm lên dữ liệu nhập từ phần mềm cũ.
            if ($current_raw === null) {
                $seed = self::highest_existing_sequence($prefix);
                $inserted = $wpdb->query($wpdb->prepare(
                    "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload)
                     VALUES (%s, %s, 'no')",
                    self::SEQ_OPTION,
                    (string) $seed
                ));

                if ($inserted) {
                    wp_cache_delete(self::SEQ_OPTION, 'options');
                }
                continue;
            }

            $current = (int) $current_raw;
            $next = $current + 1;

            $changed = $wpdb->query($wpdb->prepare(
                "UPDATE {$wpdb->options} SET option_value = %s
                  WHERE option_name = %s AND option_value = %s",
                (string) $next,
                self::SEQ_OPTION,
                (string) $current_raw
            ));

            if ($changed === 1) {
                wp_cache_delete(self::SEQ_OPTION, 'options');
                return $next;
            }
            // 0 dòng đổi = máy khác vừa lấy số đó. Đọc lại rồi thử tiếp.
        }

        return 0;
    }

    /**
     * Số chạy lớn nhất đang có trong sổ cho site này.
     *
     * Chỉ chạy đúng một lần cho mỗi site (lúc dựng dòng đếm). Bỏ qua phiếu tách
     * đuôi Z vì nó dùng lại số của phiếu cha, không phải một số riêng.
     */
    private static function highest_existing_sequence($prefix)
    {
        global $wpdb;

        $ledger_table = defined('TGS_TABLE_LOCAL_LEDGER')
            ? TGS_TABLE_LOCAL_LEDGER
            : ($wpdb->prefix . 'local_ledger');

        $pattern = $wpdb->esc_like($prefix) . '__' . str_repeat('_', self::DIGITS);

        $codes = $wpdb->get_col($wpdb->prepare(
            "SELECT local_ledger_code FROM {$ledger_table}
              WHERE local_ledger_code LIKE %s",
            $pattern
        ));

        $highest = 0;
        $prefix_len = strlen($prefix);

        foreach ((array) $codes as $code) {
            $code = strtoupper(trim((string) $code));
            $tail = substr($code, $prefix_len);

            if (!preg_match('/^([A-Z])([A-Z])(\d{' . self::DIGITS . '})$/', $tail, $m)) {
                continue;
            }

            $series_index = (ord($m[1]) - 65) * 26 + (ord($m[2]) - 65);
            $sequence = $series_index * ((int) pow(10, self::DIGITS) - 1) + (int) $m[3];

            if ($sequence > $highest) {
                $highest = $sequence;
            }
        }

        return $highest;
    }

    /**
     * Mã có đúng dạng không — chấp nhận CẢ dạng cũ.
     *
     * Sổ đang có hàng nghìn phiếu mã HD1_A4K9Q. Chỉ nhận dạng mới là mọi chỗ
     * kiểm tra sẽ coi đơn cũ là mã hỏng: mở lại bill, hoàn hàng, gửi thuế đều
     * hỏng theo.
     */
    public static function is_valid($sale_code)
    {
        $sale_code = strtoupper(trim((string) $sale_code));
        if ($sale_code === '') {
            return false;
        }

        // Dạng mới: {mã shop}{2 chữ cái}{5 số}, có thể kèm đuôi Z của phiếu tách
        if (preg_match('/^[A-Z0-9]+[A-Z]{2}\d{' . self::DIGITS . '}Z?$/', $sale_code)) {
            return true;
        }

        // Dạng cũ: HD{blog_id}_{chuỗi}
        return (bool) preg_match('/^HD\d+_[A-Z0-9]+$/', $sale_code);
    }
}
